<?php

require_once __DIR__ . '/AuditEventService.php';

final class AdmissionCreditTransferService {
    public function __construct(private mysqli $conn, private int $institutionId, private DateTimeZone $instTz) {}

    public function isAvailable(): bool {
        $stmt = $this->conn->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_admission_credit_transfers' LIMIT 1");
        if (!$stmt) return false;
        $stmt->execute();
        $available = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $available;
    }

    public function getOptions(int $studentId, int $targetAdmissionId): array {
        if (!$this->isAvailable() || $studentId <= 0 || $targetAdmissionId <= 0) return ['available' => false, 'source_invoices' => [], 'target_invoices' => []];
        $admissionStmt = $this->conn->prepare("SELECT previous_admission_id FROM student_admissions WHERE id=? AND student_id=? AND institution_id=? AND admission_type='readmission' LIMIT 1");
        $admissionStmt->bind_param('iii', $targetAdmissionId, $studentId, $this->institutionId);
        $admissionStmt->execute();
        $sourceAdmissionId = (int)($admissionStmt->get_result()->fetch_assoc()['previous_admission_id'] ?? 0);
        $admissionStmt->close();
        if ($sourceAdmissionId <= 0) return ['available' => true, 'source_invoices' => [], 'target_invoices' => []];

        $sourceInvoices = $this->invoiceOptions($studentId, $sourceAdmissionId, true);
        $targetInvoices = $this->invoiceOptions($studentId, $targetAdmissionId, false);
        return [
            'available' => true,
            'source_admission_id' => $sourceAdmissionId,
            'target_admission_id' => $targetAdmissionId,
            'source_invoices' => $sourceInvoices,
            'target_invoices' => $targetInvoices,
        ];
    }

    private function invoiceOptions(int $studentId, int $admissionId, bool $source): array {
        $balanceCondition = $source
            ? "invoice.paid_amount > 0.009 AND invoice.status <> 'cancelled'"
            : "invoice.total_amount - invoice.paid_amount > 0.009 AND invoice.status NOT IN ('cancelled','exempted')";
        $stmt = $this->conn->prepare("SELECT DISTINCT invoice.id,invoice.consumer_number,invoice.title,invoice.total_amount,invoice.paid_amount,invoice.status,invoice.session_id
            FROM fee_invoices invoice
            JOIN student_fee_plan_assignments assignment
              ON assignment.institution_id=invoice.institution_id
             AND assignment.student_id=invoice.student_id
             AND assignment.admission_id=?
             AND assignment.financial_purpose='admission'
             AND (assignment.id=invoice.fee_assignment_id OR EXISTS (
                 SELECT 1 FROM fee_invoice_items item
                 WHERE item.institution_id=invoice.institution_id AND item.invoice_id=invoice.id AND item.fee_assignment_id=assignment.id
             ))
            WHERE invoice.institution_id=? AND invoice.student_id=? AND {$balanceCondition}
            ORDER BY invoice.id DESC");
        if (!$stmt) return [];
        $stmt->bind_param('iii', $admissionId, $this->institutionId, $studentId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows ?: [];
    }

    public function transfer(int $studentId, int $sourceInvoiceId, int $targetInvoiceId, string $transferDate, string $reason, string $requestKey, int $userId): array {
        if (!$this->isAvailable()) return ['success' => false, 'error' => 'MIGRATION_REQUIRED', 'message' => 'Admission credit transfer is not installed yet.'];
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $transferDate, $this->instTz);
        if (!$parsed || $parsed->format('Y-m-d') !== $transferDate) return ['success' => false, 'error' => 'INVALID_DATE', 'message' => 'Transfer date is invalid.'];
        if (mb_strlen(trim($reason)) < 10) return ['success' => false, 'error' => 'REASON_REQUIRED', 'message' => 'Enter a clear transfer reason of at least 10 characters.'];
        if (!preg_match('/^[A-Za-z0-9._:-]{16,96}$/', $requestKey)) return ['success' => false, 'error' => 'REQUEST_KEY_REQUIRED', 'message' => 'Refresh the form and try again.'];
        if ($studentId <= 0 || $sourceInvoiceId <= 0 || $targetInvoiceId <= 0 || $sourceInvoiceId === $targetInvoiceId) return ['success' => false, 'error' => 'INVALID_SCOPE', 'message' => 'Select different source and target admission invoices.'];

        $this->conn->begin_transaction();
        try {
            $replay = $this->conn->prepare('SELECT id,amount,target_invoice_id FROM student_admission_credit_transfers WHERE institution_id=? AND request_key=? LIMIT 1 FOR UPDATE');
            $replay->bind_param('is', $this->institutionId, $requestKey);
            $replay->execute();
            $existing = $replay->get_result()->fetch_assoc() ?: null;
            $replay->close();
            if ($existing) {
                $this->conn->commit();
                return ['success' => true, 'transfer_id' => (int)$existing['id'], 'amount' => (float)$existing['amount'], 'target_invoice_id' => (int)$existing['target_invoice_id'], 'message' => 'Admission credit was already transferred.'];
            }

            $admissionStmt = $this->conn->prepare("SELECT target.id AS target_admission_id,target.previous_admission_id AS source_admission_id
                FROM student_admissions target
                JOIN student_admissions source ON source.id=target.previous_admission_id AND source.institution_id=target.institution_id AND source.student_id=target.student_id
                WHERE target.institution_id=? AND target.student_id=? AND target.status='active' AND target.admission_type='readmission'
                ORDER BY target.id DESC LIMIT 1 FOR UPDATE");
            $admissionStmt->bind_param('ii', $this->institutionId, $studentId);
            $admissionStmt->execute();
            $admission = $admissionStmt->get_result()->fetch_assoc() ?: null;
            $admissionStmt->close();
            if (!$admission) throw new DomainException('The student does not have a current linked readmission.');
            $sourceAdmissionId = (int)$admission['source_admission_id'];
            $targetAdmissionId = (int)$admission['target_admission_id'];

            $invoiceIds = [$sourceInvoiceId, $targetInvoiceId];
            sort($invoiceIds);
            $invoiceStmt = $this->conn->prepare('SELECT * FROM fee_invoices WHERE institution_id=? AND student_id=? AND id IN (?,?) ORDER BY id FOR UPDATE');
            $invoiceStmt->bind_param('iiii', $this->institutionId, $studentId, $invoiceIds[0], $invoiceIds[1]);
            $invoiceStmt->execute();
            $invoiceRows = $invoiceStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $invoiceStmt->close();
            $invoices = [];
            foreach ($invoiceRows as $row) $invoices[(int)$row['id']] = $row;
            $sourceInvoice = $invoices[$sourceInvoiceId] ?? null;
            $targetInvoice = $invoices[$targetInvoiceId] ?? null;
            if (!$sourceInvoice || !$targetInvoice) throw new DomainException('An invoice does not belong to this student or institution.');
            if (!$this->invoiceMatchesAdmission($sourceInvoiceId, $sourceAdmissionId) || !$this->invoiceMatchesAdmission($targetInvoiceId, $targetAdmissionId)) {
                throw new DomainException('The selected invoices do not belong to the linked source and target admissions.');
            }

            $amount = round((float)$sourceInvoice['paid_amount'], 2);
            $targetOutstanding = round((float)$targetInvoice['total_amount'] - (float)$targetInvoice['paid_amount'], 2);
            if ($amount <= 0.009) throw new DomainException('The historical admission invoice has no paid credit available.');
            if ($amount > $targetOutstanding + 0.009) throw new DomainException('Historical paid credit exceeds the target admission invoice balance.');

            $cancelSource = $this->conn->prepare("UPDATE fee_invoices SET status='cancelled' WHERE id=? AND institution_id=?");
            $cancelSource->bind_param('ii', $sourceInvoiceId, $this->institutionId);
            if (!$cancelSource->execute() || $cancelSource->affected_rows !== 1) throw new RuntimeException('Unable to retire the historical source invoice.');
            $cancelSource->close();

            $newTargetPaid = round((float)$targetInvoice['paid_amount'] + $amount, 2);
            $targetStatus = $newTargetPaid + 0.009 >= (float)$targetInvoice['total_amount'] ? 'paid' : 'partial';
            $updateTarget = $this->conn->prepare('UPDATE fee_invoices SET paid_amount=?,status=? WHERE id=? AND institution_id=?');
            $updateTarget->bind_param('dsii', $newTargetPaid, $targetStatus, $targetInvoiceId, $this->institutionId);
            if (!$updateTarget->execute() || $updateTarget->affected_rows !== 1) throw new RuntimeException('Unable to apply credit to the target admission invoice.');
            $updateTarget->close();
            $this->allocateTargetItems($targetInvoiceId, $amount);

            $insert = $this->conn->prepare('INSERT INTO student_admission_credit_transfers (institution_id,student_id,source_admission_id,target_admission_id,source_invoice_id,target_invoice_id,amount,transfer_date,reason,request_key,created_by_user_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            $insert->bind_param('iiiiiidsssi', $this->institutionId, $studentId, $sourceAdmissionId, $targetAdmissionId, $sourceInvoiceId, $targetInvoiceId, $amount, $transferDate, $reason, $requestKey, $userId);
            if (!$insert->execute()) throw new RuntimeException('Unable to preserve admission credit transfer evidence.');
            $transferId = (int)$insert->insert_id;
            $insert->close();

            $history = $this->conn->prepare("INSERT INTO student_admission_status_history (institution_id,student_id,admission_id,action_type,status_before,status_after,effective_date,reason,remarks,changed_by_user_id) VALUES (?,?,?,'credit_transfer','active','active',?,?,?,?)");
            $historyRemarks = 'Applied Rs. ' . number_format($amount, 2, '.', '') . " from invoice #{$sourceInvoiceId} to invoice #{$targetInvoiceId}.";
            $history->bind_param('iiisssi', $this->institutionId, $studentId, $targetAdmissionId, $transferDate, $reason, $historyRemarks, $userId);
            if (!$history->execute()) throw new RuntimeException('Unable to record admission credit lifecycle history.');
            $history->close();

            $audit = (new AuditEventService($this->conn))->record([
                'institution_id' => $this->institutionId,
                'actor_user_id' => $userId,
                'action_code' => 'ADMISSION_CREDIT_TRANSFERRED',
                'module' => 'admission',
                'target_type' => 'admission_credit_transfer',
                'target_id' => (string)$transferId,
                'target_label' => 'Student ID ' . $studentId,
                'severity' => 'warning',
                'summary' => 'Historical admission credit transferred.',
                'details' => $historyRemarks,
                'changes' => ['amount' => ['before' => 0, 'after' => $amount]],
                'metadata' => ['source_invoice_id' => $sourceInvoiceId, 'target_invoice_id' => $targetInvoiceId],
                'idempotency_key' => 'admission-credit-transfer:' . $transferId,
            ]);
            if (!$audit) throw new RuntimeException('Unable to record the required admission credit audit event.');

            $this->conn->commit();
            return ['success' => true, 'transfer_id' => $transferId, 'amount' => $amount, 'target_invoice_id' => $targetInvoiceId, 'message' => 'Previous admission credit applied without recording new cash.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'CREDIT_TRANSFER_FAILED', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to transfer admission credit. No changes were saved.'];
        }
    }

    private function invoiceMatchesAdmission(int $invoiceId, int $admissionId): bool {
        $stmt = $this->conn->prepare("SELECT 1 FROM student_fee_plan_assignments assignment
            WHERE assignment.institution_id=? AND assignment.admission_id=? AND assignment.financial_purpose='admission'
              AND (EXISTS (SELECT 1 FROM fee_invoices invoice WHERE invoice.id=? AND invoice.institution_id=assignment.institution_id AND invoice.fee_assignment_id=assignment.id)
                   OR EXISTS (SELECT 1 FROM fee_invoice_items item WHERE item.invoice_id=? AND item.institution_id=assignment.institution_id AND item.fee_assignment_id=assignment.id)) LIMIT 1");
        $stmt->bind_param('iiii', $this->institutionId, $admissionId, $invoiceId, $invoiceId);
        $stmt->execute();
        $matches = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $matches;
    }

    private function allocateTargetItems(int $invoiceId, float $amount): void {
        $select = $this->conn->prepare('SELECT id,amount,discount_amount,paid_amount FROM fee_invoice_items WHERE invoice_id=? AND institution_id=? ORDER BY sort_order,id FOR UPDATE');
        $select->bind_param('ii', $invoiceId, $this->institutionId);
        $select->execute();
        $items = $select->get_result()->fetch_all(MYSQLI_ASSOC);
        $select->close();
        if (!$items) return;
        $remaining = $amount;
        $update = $this->conn->prepare('UPDATE fee_invoice_items SET paid_amount=? WHERE id=? AND institution_id=?');
        foreach ($items as $item) {
            if ($remaining <= 0.009) break;
            $balance = round((float)$item['amount'] - (float)$item['discount_amount'] - (float)$item['paid_amount'], 2);
            if ($balance <= 0) continue;
            $applied = min($remaining, $balance);
            $paid = round((float)$item['paid_amount'] + $applied, 2);
            $itemId = (int)$item['id'];
            $update->bind_param('dii', $paid, $itemId, $this->institutionId);
            if (!$update->execute()) throw new RuntimeException('Unable to allocate admission credit to invoice items.');
            $remaining = round($remaining - $applied, 2);
        }
        $update->close();
        if ($remaining > 0.009) throw new RuntimeException('Admission credit exceeds target invoice item balances.');
    }
}
