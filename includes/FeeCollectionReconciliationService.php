<?php

require_once __DIR__ . '/AuditEventService.php';

/**
 * Records the real paper-voucher sources behind an already-posted student-credit allocation.
 * Invoice payments and accounting vouchers remain immutable; this is collection evidence only.
 */
final class FeeCollectionReconciliationService
{
    public function __construct(
        private mysqli $conn,
        private int $institutionId,
        private int $actorUserId = 0,
        private ?DateTimeZone $timezone = null
    ) {
        $this->timezone ??= new DateTimeZone('Asia/Karachi');
    }

    public function recordForCredit(int $creditId, array $sources, string $reason): array
    {
        $reason = mb_substr(trim($reason), 0, 500);
        if (mb_strlen($reason) < 10) {
            return $this->error('Enter a clear correction reason of at least 10 characters.');
        }
        if (count($sources) < 2 || count($sources) > 10) {
            return $this->error('Enter between two and ten real voucher sources.');
        }

        $today = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
        $normalized = [];
        $seenReferences = [];
        foreach ($sources as $index => $source) {
            $reference = mb_substr(trim((string)($source['reference_no'] ?? '')), 0, 100);
            $amount = round((float)($source['amount'] ?? 0), 2);
            $receivedDate = trim((string)($source['received_date'] ?? ''));
            $kind = (string)($source['source_kind'] ?? ($index === 0 ? 'emergency_voucher' : 'local_voucher'));
            if ($reference === '' || $amount <= 0) return $this->error('Every source needs a voucher number and a positive amount.');
            if (!in_array($kind, ['emergency_voucher', 'local_voucher'], true)) return $this->error('Invalid voucher source type.');
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $receivedDate, $this->timezone);
            if (!$date || $date->format('Y-m-d') !== $receivedDate || $receivedDate > $today) return $this->error('Enter a valid received date that is not in the future.');
            $key = mb_strtolower($reference);
            if (isset($seenReferences[$key])) return $this->error('Voucher numbers must be unique within the correction.');
            $seenReferences[$key] = true;
            $normalized[] = ['source_kind'=>$kind, 'reference_no'=>$reference, 'amount'=>$amount, 'received_date'=>$receivedDate];
        }

        try {
            $this->conn->begin_transaction();
            $stmt = $this->conn->prepare("SELECT c.id,c.student_id,c.session_id,c.emergency_receipt_id,c.original_amount,c.available_amount,c.status,
                    r.receipt_code,r.amount AS receipt_amount,
                    COALESCE(SUM(CASE WHEN a.reversed_at IS NULL THEN a.amount ELSE 0 END),0) AS applied_amount,
                    SUM(CASE WHEN a.reversed_at IS NULL THEN 1 ELSE 0 END) AS active_applications
                FROM student_fee_credits c
                JOIN emergency_receipts r ON r.id=c.emergency_receipt_id AND r.institution_id=c.institution_id
                LEFT JOIN student_fee_credit_applications a ON a.credit_id=c.id AND a.institution_id=c.institution_id
                WHERE c.id=? AND c.institution_id=?
                GROUP BY c.id,r.id FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Unable to verify the emergency collection.');
            $stmt->bind_param('ii', $creditId, $this->institutionId);
            $stmt->execute();
            $credit = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$credit) throw new DomainException('Emergency collection was not found.');
            $originalAmount = round((float)$credit['original_amount'], 2);
            if ((float)$credit['available_amount'] > 0.009 || (string)$credit['status'] !== 'allocated') {
                throw new DomainException('Resolve the emergency credit completely before correcting its source vouchers.');
            }
            if ((int)$credit['active_applications'] < 1 || abs((float)$credit['applied_amount'] - $originalAmount) > 0.009) {
                throw new DomainException('The posted allocation does not match the emergency collection total.');
            }
            if (abs((float)$credit['receipt_amount'] - $originalAmount) > 0.009) {
                throw new DomainException('The controlled voucher and student credit totals do not match.');
            }
            $sourceTotal = round(array_sum(array_column($normalized, 'amount')), 2);
            if (abs($sourceTotal - $originalAmount) > 0.009) {
                throw new DomainException('Source vouchers must total exactly Rs. ' . number_format($originalAmount, 2) . '.');
            }
            if (strcasecmp($normalized[0]['reference_no'], (string)$credit['receipt_code']) !== 0
                || $normalized[0]['source_kind'] !== 'emergency_voucher') {
                throw new DomainException('The first source must preserve the original controlled emergency voucher number.');
            }

            $stmt = $this->conn->prepare("INSERT INTO fee_collection_reconciliations
                (institution_id,student_credit_id,emergency_receipt_id,student_id,session_id,original_amount,reason,created_by)
                VALUES (?,?,?,?,?,?,?,?)");
            if (!$stmt) throw new RuntimeException('Unable to prepare the collection correction.');
            $studentId = (int)$credit['student_id'];
            $sessionId = !empty($credit['session_id']) ? (int)$credit['session_id'] : null;
            $emergencyReceiptId = (int)$credit['emergency_receipt_id'];
            $stmt->bind_param('iiiiidsi', $this->institutionId, $creditId, $emergencyReceiptId, $studentId, $sessionId, $originalAmount, $reason, $this->actorUserId);
            if (!$stmt->execute()) {
                if ((int)$stmt->errno === 1062) throw new DomainException('This emergency collection already has an audited source correction.');
                throw new RuntimeException('Unable to save the collection correction.');
            }
            $reconciliationId = (int)$this->conn->insert_id;
            $stmt->close();

            $lineStmt = $this->conn->prepare("INSERT INTO fee_collection_reconciliation_lines
                (institution_id,reconciliation_id,source_kind,reference_no,amount,received_date,sort_order)
                VALUES (?,?,?,?,?,?,?)");
            if (!$lineStmt) throw new RuntimeException('Unable to prepare the collection sources.');
            foreach ($normalized as $index => $source) {
                $sortOrder = $index + 1;
                $lineStmt->bind_param('iissdsi', $this->institutionId, $reconciliationId, $source['source_kind'], $source['reference_no'], $source['amount'], $source['received_date'], $sortOrder);
                if (!$lineStmt->execute()) throw new RuntimeException('Unable to save a collection source.');
            }
            $lineStmt->close();

            $audit = new AuditEventService($this->conn);
            if (!$audit->record([
                'institution_id'=>$this->institutionId,
                'actor_user_id'=>$this->actorUserId,
                'action_code'=>'FEE_COLLECTION_SOURCES_RECONCILED',
                'module'=>'finance',
                'target_type'=>'fee_collection_reconciliation',
                'target_id'=>$reconciliationId,
                'summary'=>'Real paper-voucher sources recorded without changing posted invoice allocations.',
                'details'=>$reason,
                'metadata'=>['student_credit_id'=>$creditId,'original_receipt'=>(string)$credit['receipt_code'],'original_amount'=>$originalAmount,'sources'=>$normalized],
                'severity'=>'warning',
                'retention_class'=>'critical',
            ])) throw new RuntimeException('The correction was not saved because audit evidence was unavailable.');

            $this->conn->commit();
            return ['status'=>'success','message'=>'Collection sources corrected. Invoice allocations and the active admission were not changed.','reconciliation_id'=>$reconciliationId];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return $this->error($e->getMessage());
        }
    }

    public function applyToLedgerPayments(int $studentId, ?int $sessionId, array $payments): array
    {
        $sql = "SELECT r.id reconciliation_id,r.student_credit_id,r.original_amount,r.reason,e.receipt_code,
                       l.id line_id,l.source_kind,l.reference_no,l.amount,l.received_date,l.sort_order,
                       GROUP_CONCAT(DISTINCT a.fee_payment_id ORDER BY a.fee_payment_id) payment_ids
                FROM fee_collection_reconciliations r
                JOIN emergency_receipts e ON e.id=r.emergency_receipt_id AND e.institution_id=r.institution_id
                JOIN fee_collection_reconciliation_lines l ON l.reconciliation_id=r.id AND l.institution_id=r.institution_id
                JOIN student_fee_credit_applications a ON a.credit_id=r.student_credit_id AND a.institution_id=r.institution_id AND a.reversed_at IS NULL
                WHERE r.institution_id=? AND r.student_id=?" . ($sessionId !== null ? " AND r.session_id=?" : '') . "
                GROUP BY r.id,l.id,e.receipt_code ORDER BY l.received_date DESC,l.sort_order DESC";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return $payments;
        if ($sessionId !== null) $stmt->bind_param('iii', $this->institutionId, $studentId, $sessionId);
        else $stmt->bind_param('ii', $this->institutionId, $studentId);
        if (!$stmt->execute()) { $stmt->close(); return $payments; }
        $lines = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (!$lines) return $payments;

        $covered = [];
        foreach ($lines as $line) {
            foreach (array_filter(array_map('intval', explode(',', (string)$line['payment_ids']))) as $paymentId) $covered[$paymentId] = true;
        }
        $result = array_values(array_filter($payments, static fn(array $payment): bool => !isset($covered[(int)($payment['id'] ?? 0)])));
        foreach ($lines as $line) {
            $paymentIds = array_values(array_filter(array_map('intval', explode(',', (string)$line['payment_ids']))));
            $result[] = [
                'id'=>null,
                'invoice_id'=>null,
                'amount'=>(float)$line['amount'],
                'payment_method'=>'voucher',
                'payment_date'=>(string)$line['received_date'],
                'invoice_issue_date'=>null,
                'invoice_due_date'=>null,
                'status'=>'captured',
                'transaction_ref'=>(string)$line['reference_no'],
                'notes'=>'Audited source correction for portal allocations #' . implode(', #', $paymentIds) . '. ' . (string)$line['reason'],
                'invoice_title'=>'Documented collection voucher ' . (string)$line['reference_no'],
                'payment_source'=>(string)$line['source_kind'] === 'emergency_voucher' ? 'Emergency voucher' : 'Old local voucher',
                'is_snapshot'=>true,
                'is_collection_correction'=>true,
            ];
        }
        usort($result, static fn(array $a, array $b): int => strcmp((string)($b['payment_date'] ?? ''), (string)($a['payment_date'] ?? '')));
        return $result;
    }

    public function getSourcesForStudents(array $studentIds, ?int $sessionId = null): array
    {
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn(int $id): bool => $id > 0)));
        if (!$studentIds) return [];

        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $sql = "SELECT r.student_id,r.original_amount,r.reason,e.receipt_code,
                       l.source_kind,l.reference_no,l.amount,l.received_date,l.sort_order
                FROM fee_collection_reconciliations r
                JOIN emergency_receipts e ON e.id=r.emergency_receipt_id AND e.institution_id=r.institution_id
                JOIN fee_collection_reconciliation_lines l ON l.reconciliation_id=r.id AND l.institution_id=r.institution_id
                WHERE r.institution_id=? AND r.student_id IN ({$placeholders})" . ($sessionId !== null ? ' AND r.session_id=?' : '') . "
                ORDER BY r.student_id,l.received_date,l.sort_order";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $params = array_merge([$this->institutionId], $studentIds, $sessionId !== null ? [$sessionId] : []);
        $stmt->bind_param('i' . str_repeat('i', count($params) - 1), ...$params);
        if (!$stmt->execute()) { $stmt->close(); return []; }
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $sources = [];
        foreach ($rows as $row) $sources[(int)$row['student_id']][] = $row;
        return $sources;
    }

    private function error(string $message): array
    {
        return ['status'=>'error','message'=>$message];
    }
}
