<?php

require_once __DIR__ . '/AuditEventService.php';

final class AdmissionCreditTransferService {
    public function __construct(private mysqli $conn, private int $institutionId, private DateTimeZone $instTz) {}

    public function isAvailable(): bool {
        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('student_admission_credit_transfers','student_admission_credit_transfer_allocations')");
        if (!$stmt) return false;
        $stmt->execute();
        $available = (int)($stmt->get_result()->fetch_row()[0] ?? 0) === 2;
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
        if ($source) {
            $stmt = $this->conn->prepare("SELECT DISTINCT invoice.id,invoice.consumer_number,invoice.title,invoice.due_date,invoice.total_amount,invoice.paid_amount,invoice.status,invoice.session_id,COALESCE(assignment.financial_purpose,'admission') AS financial_purpose
                FROM fee_invoices invoice
                JOIN student_admissions admission
                  ON admission.id=? AND admission.institution_id=invoice.institution_id AND admission.student_id=invoice.student_id
                LEFT JOIN student_fee_plan_assignments assignment
                  ON assignment.institution_id=invoice.institution_id
                 AND assignment.student_id=invoice.student_id
                 AND assignment.admission_id=admission.id
                 AND (assignment.id=invoice.fee_assignment_id OR EXISTS (
                     SELECT 1 FROM fee_invoice_items item
                     WHERE item.institution_id=invoice.institution_id AND item.invoice_id=invoice.id AND item.fee_assignment_id=assignment.id
                 ))
                WHERE invoice.institution_id=? AND invoice.student_id=?
                  AND invoice.paid_amount > 0.009 AND invoice.status <> 'cancelled'
                  AND (
                      assignment.financial_purpose='admission'
                      OR (
                          invoice.session_id=admission.academic_session_id
                          AND invoice.title REGEXP '(^|[[:space:]-])(Admission([[:space:]]*&[[:space:]]*Tuition|[[:space:]]+Fee)|Readmission[[:space:]]+Fee)'
                      )
                  )
                  AND NOT EXISTS (
                      SELECT 1 FROM student_admission_credit_transfers transfer
                      WHERE transfer.institution_id=invoice.institution_id AND transfer.source_invoice_id=invoice.id
                  )
                ORDER BY invoice.id DESC");
            if (!$stmt) return [];
            $stmt->bind_param('iii', $admissionId, $this->institutionId, $studentId);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return $rows ?: [];
        }

        $balanceCondition = $source
            ? "invoice.paid_amount > 0.009 AND invoice.status <> 'cancelled'"
            : "invoice.total_amount - invoice.paid_amount > 0.009 AND invoice.status NOT IN ('cancelled','exempted')";
        $purposeCondition = $source ? "AND assignment.financial_purpose='admission'" : '';
        $order = $source ? 'invoice.id DESC' : 'invoice.due_date,invoice.id';
        $stmt = $this->conn->prepare("SELECT DISTINCT invoice.id,invoice.consumer_number,invoice.title,invoice.due_date,invoice.total_amount,invoice.paid_amount,invoice.status,invoice.session_id,assignment.financial_purpose
            FROM fee_invoices invoice
            JOIN student_fee_plan_assignments assignment
              ON assignment.institution_id=invoice.institution_id
             AND assignment.student_id=invoice.student_id
             AND assignment.admission_id=?
             {$purposeCondition}
             AND (assignment.id=invoice.fee_assignment_id OR EXISTS (
                 SELECT 1 FROM fee_invoice_items item
                 WHERE item.institution_id=invoice.institution_id AND item.invoice_id=invoice.id AND item.fee_assignment_id=assignment.id
             ))
            WHERE invoice.institution_id=? AND invoice.student_id=? AND {$balanceCondition}
            ORDER BY {$order}");
        if (!$stmt) return [];
        $stmt->bind_param('iii', $admissionId, $this->institutionId, $studentId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows ?: [];
    }

    public function transfer(int $studentId, int $sourceInvoiceId, array $allocations, string $transferDate, string $reason, string $requestKey, int $userId): array {
        if (!$this->isAvailable()) return ['success' => false, 'error' => 'MIGRATION_REQUIRED', 'message' => 'Admission credit transfer is not installed yet.'];
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $transferDate, $this->instTz);
        if (!$parsed || $parsed->format('Y-m-d') !== $transferDate) return ['success' => false, 'error' => 'INVALID_DATE', 'message' => 'Transfer date is invalid.'];
        if (mb_strlen(trim($reason)) < 10) return ['success' => false, 'error' => 'REASON_REQUIRED', 'message' => 'Enter a clear transfer reason of at least 10 characters.'];
        if (!preg_match('/^[A-Za-z0-9._:-]{16,96}$/', $requestKey)) return ['success' => false, 'error' => 'REQUEST_KEY_REQUIRED', 'message' => 'Refresh the form and try again.'];
        $allocations = $this->normalizeAllocations($allocations);
        if ($studentId <= 0 || $sourceInvoiceId <= 0 || !$allocations || isset($allocations[$sourceInvoiceId])) return ['success' => false, 'error' => 'INVALID_SCOPE', 'message' => 'Select valid current readmission invoices and allocation amounts.'];

        $this->conn->begin_transaction();
        try {
            $replay = $this->conn->prepare('SELECT id,amount,target_invoice_id FROM student_admission_credit_transfers WHERE institution_id=? AND request_key=? LIMIT 1 FOR UPDATE');
            $replay->bind_param('is', $this->institutionId, $requestKey);
            $replay->execute();
            $existing = $replay->get_result()->fetch_assoc() ?: null;
            $replay->close();
            if ($existing) {
                $this->conn->commit();
                return ['success' => true, 'transfer_id' => (int)$existing['id'], 'amount' => (float)$existing['amount'], 'allocations' => $this->loadAllocations((int)$existing['id']), 'message' => 'Admission credit was already transferred.'];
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

            $invoiceIds = array_merge([$sourceInvoiceId], array_keys($allocations));
            sort($invoiceIds);
            $idList = implode(',', array_map('intval', $invoiceIds));
            $invoiceStmt = $this->conn->prepare("SELECT * FROM fee_invoices WHERE institution_id=? AND student_id=? AND id IN ({$idList}) ORDER BY id FOR UPDATE");
            $invoiceStmt->bind_param('ii', $this->institutionId, $studentId);
            $invoiceStmt->execute();
            $invoiceRows = $invoiceStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $invoiceStmt->close();
            $invoices = [];
            foreach ($invoiceRows as $row) $invoices[(int)$row['id']] = $row;
            $sourceInvoice = $invoices[$sourceInvoiceId] ?? null;
            if (!$sourceInvoice || count($invoices) !== count($invoiceIds)) throw new DomainException('An invoice does not belong to this student or institution.');
            if (!$this->invoiceMatchesAdmission($sourceInvoiceId, $sourceAdmissionId, true)) throw new DomainException('The source invoice does not belong to the linked historical admission.');

            $amount = round((float)$sourceInvoice['paid_amount'], 2);
            if ($amount <= 0.009) throw new DomainException('The historical admission invoice has no paid credit available.');
            if (abs(array_sum($allocations) - $amount) > 0.009) throw new DomainException('Allocate the complete historical paid credit before confirming.');
            foreach ($allocations as $targetInvoiceId => $allocationAmount) {
                $targetInvoice = $invoices[$targetInvoiceId];
                if (!$this->invoiceMatchesAdmission($targetInvoiceId, $targetAdmissionId, false)) throw new DomainException('A target invoice does not belong to the linked readmission.');
                $targetOutstanding = round((float)$targetInvoice['total_amount'] - (float)$targetInvoice['paid_amount'], 2);
                if ($allocationAmount > $targetOutstanding + 0.009) throw new DomainException("Allocated credit exceeds invoice #{$targetInvoiceId} balance.");
            }

            $cancelSource = $this->conn->prepare("UPDATE fee_invoices SET status='cancelled' WHERE id=? AND institution_id=?");
            $cancelSource->bind_param('ii', $sourceInvoiceId, $this->institutionId);
            if (!$cancelSource->execute() || $cancelSource->affected_rows !== 1) throw new RuntimeException('Unable to retire the historical source invoice.');
            $cancelSource->close();

            $updateTarget = $this->conn->prepare('UPDATE fee_invoices SET paid_amount=?,status=? WHERE id=? AND institution_id=?');
            foreach ($allocations as $targetInvoiceId => $allocationAmount) {
                $targetInvoice = $invoices[$targetInvoiceId];
                $newTargetPaid = round((float)$targetInvoice['paid_amount'] + $allocationAmount, 2);
                $targetStatus = $newTargetPaid + 0.009 >= (float)$targetInvoice['total_amount'] ? 'paid' : 'partial';
                $updateTarget->bind_param('dsii', $newTargetPaid, $targetStatus, $targetInvoiceId, $this->institutionId);
                if (!$updateTarget->execute() || $updateTarget->affected_rows !== 1) throw new RuntimeException('Unable to apply credit to a target readmission invoice.');
                $this->allocateTargetItems($targetInvoiceId, $allocationAmount);
            }
            $updateTarget->close();

            $firstTargetInvoiceId = (int)array_key_first($allocations);
            $insert = $this->conn->prepare('INSERT INTO student_admission_credit_transfers (institution_id,student_id,source_admission_id,target_admission_id,source_invoice_id,target_invoice_id,amount,transfer_date,reason,request_key,created_by_user_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            $insert->bind_param('iiiiiidsssi', $this->institutionId, $studentId, $sourceAdmissionId, $targetAdmissionId, $sourceInvoiceId, $firstTargetInvoiceId, $amount, $transferDate, $reason, $requestKey, $userId);
            if (!$insert->execute()) throw new RuntimeException('Unable to preserve admission credit transfer evidence: ' . $insert->error);
            $transferId = (int)$insert->insert_id;
            $insert->close();
            $allocationInsert = $this->conn->prepare('INSERT INTO student_admission_credit_transfer_allocations (institution_id,transfer_id,target_invoice_id,amount) VALUES (?,?,?,?)');
            foreach ($allocations as $targetInvoiceId => $allocationAmount) {
                $allocationInsert->bind_param('iiid', $this->institutionId, $transferId, $targetInvoiceId, $allocationAmount);
                if (!$allocationInsert->execute()) throw new RuntimeException('Unable to preserve admission credit allocation evidence.');
            }
            $allocationInsert->close();

            $history = $this->conn->prepare("INSERT INTO student_admission_status_history (institution_id,student_id,admission_id,action_type,status_before,status_after,effective_date,reason,remarks,changed_by_user_id) VALUES (?,?,?,'credit_transfer','active','active',?,?,?,?)");
            $allocationSummary = implode(', ', array_map(static fn($invoiceId, $value) => "#{$invoiceId}: Rs. " . number_format($value, 2, '.', ''), array_keys($allocations), $allocations));
            $historyRemarks = 'Applied Rs. ' . number_format($amount, 2, '.', '') . " from invoice #{$sourceInvoiceId} across {$allocationSummary}.";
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
                'metadata' => ['source_invoice_id' => $sourceInvoiceId, 'allocations' => $allocations],
                'idempotency_key' => 'admission-credit-transfer:' . $transferId,
            ]);
            if (!$audit) throw new RuntimeException('Unable to record the required admission credit audit event.');

            $this->conn->commit();
            return ['success' => true, 'transfer_id' => $transferId, 'amount' => $amount, 'allocations' => $this->loadAllocations($transferId), 'message' => 'Previous admission credit allocated without recording new cash.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Admission credit transfer failed: ' . $e->getMessage());
            return ['success' => false, 'error' => 'CREDIT_TRANSFER_FAILED', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to transfer admission credit. No changes were saved.'];
        }
    }

    private function invoiceMatchesAdmission(int $invoiceId, int $admissionId, bool $admissionOnly): bool {
        $purposeCondition = $admissionOnly ? "AND assignment.financial_purpose='admission'" : '';
        $stmt = $this->conn->prepare("SELECT 1 FROM student_fee_plan_assignments assignment
            WHERE assignment.institution_id=? AND assignment.admission_id=? {$purposeCondition}
              AND (EXISTS (SELECT 1 FROM fee_invoices invoice WHERE invoice.id=? AND invoice.institution_id=assignment.institution_id AND invoice.fee_assignment_id=assignment.id)
                   OR EXISTS (SELECT 1 FROM fee_invoice_items item WHERE item.invoice_id=? AND item.institution_id=assignment.institution_id AND item.fee_assignment_id=assignment.id)) LIMIT 1");
        $stmt->bind_param('iiii', $this->institutionId, $admissionId, $invoiceId, $invoiceId);
        $stmt->execute();
        $matches = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        if (!$matches && $admissionOnly) {
            $legacy = $this->conn->prepare("SELECT 1
                FROM fee_invoices invoice
                JOIN student_admissions admission
                  ON admission.id=? AND admission.institution_id=invoice.institution_id AND admission.student_id=invoice.student_id
                WHERE invoice.id=? AND invoice.institution_id=?
                  AND invoice.session_id=admission.academic_session_id
                  AND invoice.paid_amount > 0.009 AND invoice.status <> 'cancelled'
                  AND invoice.title REGEXP '(^|[[:space:]-])(Admission([[:space:]]*&[[:space:]]*Tuition|[[:space:]]+Fee)|Readmission[[:space:]]+Fee)'
                LIMIT 1");
            $legacy->bind_param('iii', $admissionId, $invoiceId, $this->institutionId);
            $legacy->execute();
            $matches = (bool)$legacy->get_result()->fetch_row();
            $legacy->close();
        }
        return $matches;
    }

    private function normalizeAllocations(array $allocations): array {
        $normalized = [];
        foreach ($allocations as $allocation) {
            $invoiceId = (int)($allocation['target_invoice_id'] ?? 0);
            $amount = round((float)($allocation['amount'] ?? 0), 2);
            if ($amount >= -0.009 && $amount <= 0.009) continue;
            if ($invoiceId <= 0 || $amount < 0 || isset($normalized[$invoiceId])) return [];
            $normalized[$invoiceId] = $amount;
        }
        return $normalized;
    }

    private function loadAllocations(int $transferId): array {
        $stmt = $this->conn->prepare('SELECT target_invoice_id,amount FROM student_admission_credit_transfer_allocations WHERE institution_id=? AND transfer_id=? ORDER BY id');
        $stmt->bind_param('ii', $this->institutionId, $transferId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows ?: [];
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
