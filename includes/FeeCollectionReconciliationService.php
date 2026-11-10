<?php

require_once __DIR__ . '/AuditEventService.php';
require_once __DIR__ . '/FinancePeriodService.php';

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

    public function recordForCredit(int $creditId, array $sources, string $reason, bool $manageTransaction = true): array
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
            if ($manageTransaction) $this->conn->begin_transaction();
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
            $period = new FinancePeriodService($this->conn, $this->institutionId);
            foreach ($normalized as $source) $period->assertDateOpen((string)$source['received_date']);
            if (strcasecmp($normalized[0]['reference_no'], (string)$credit['receipt_code']) !== 0
                || $normalized[0]['source_kind'] !== 'emergency_voucher') {
                throw new DomainException('The first source must preserve the original controlled emergency voucher number.');
            }
            $existing = $this->conn->prepare("SELECT id FROM fee_collection_reconciliations
                WHERE institution_id=? AND student_credit_id=? AND status='active' LIMIT 1 FOR UPDATE");
            if (!$existing) throw new RuntimeException('Unable to verify existing collection-source corrections.');
            $existing->bind_param('ii', $this->institutionId, $creditId);
            $existing->execute();
            $alreadyCorrected = $existing->get_result()->num_rows > 0;
            $existing->close();
            if ($alreadyCorrected) throw new DomainException('This emergency collection already has an active audited source correction.');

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

            $this->insertSourceLines($reconciliationId, $normalized);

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

            if ($manageTransaction) $this->conn->commit();
            return ['status'=>'success','message'=>'Collection sources corrected. Invoice allocations and the active admission were not changed.','reconciliation_id'=>$reconciliationId];
        } catch (Throwable $e) {
            if ($manageTransaction) $this->conn->rollback();
            return $this->error($e->getMessage());
        }
    }

    public function paymentCorrectionOptions(int $paymentId): array
    {
        try {
            $payments = $this->loadPaymentGroup($paymentId, false);
            return [
                'status'=>'success',
                'payment_id'=>$paymentId,
                'payment_ids'=>array_map(static fn(array $row): int => (int)$row['id'], $payments),
                'amount'=>round(array_sum(array_column($payments, 'amount')), 2),
                'received_date'=>(string)$payments[0]['payment_date'],
                'student_name'=>(string)$payments[0]['student_name'],
                'invoice_count'=>count($payments),
            ];
        } catch (Throwable $e) {
            return $this->error($e->getMessage());
        }
    }

    /** Record an old local voucher behind one captured collection, including its automatic invoice splits. */
    public function recordForPayment(int $paymentId, array $sources, string $reason): array
    {
        return $this->recordForPayments([$paymentId], $sources, $reason);
    }

    /** Record one physical voucher behind one or more system payment allocations. */
    private function recordForPayments(array $selectedPaymentIds, array $sources, string $reason, bool $manageTransaction = true): array
    {
        $selectedPaymentIds = array_values(array_unique(array_filter(array_map('intval', $selectedPaymentIds), static fn(int $id): bool => $id > 0)));
        sort($selectedPaymentIds, SORT_NUMERIC);
        if (!$selectedPaymentIds || count($selectedPaymentIds) > 50) return $this->error('Select between one and fifty payment allocations.');
        $reason = mb_substr(trim($reason), 0, 500);
        if (mb_strlen($reason) < 10) return $this->error('Enter a clear correction reason of at least 10 characters.');
        if (count($sources) < 1 || count($sources) > 10) return $this->error('Enter between one and ten real voucher sources.');

        $normalized = $this->normalizeSources($sources, false);
        if (($normalized['status'] ?? '') === 'error') return $normalized;
        $normalized = $normalized['sources'];

        try {
            if ($manageTransaction) $this->conn->begin_transaction();
            $paymentsById = [];
            foreach ($selectedPaymentIds as $selectedPaymentId) {
                foreach ($this->loadPaymentGroup($selectedPaymentId, true) as $payment) {
                    $paymentsById[(int)$payment['id']] = $payment;
                }
            }
            $payments = array_values($paymentsById);
            $anchor = $payments[0];
            foreach ($payments as $payment) {
                if ((int)$payment['student_id'] !== (int)$anchor['student_id']
                    || (int)$payment['session_id'] !== (int)$anchor['session_id']) {
                    throw new DomainException('One paper voucher can only consolidate allocations for the same student and session.');
                }
            }
            $paymentIds = array_map(static fn(array $row): int => (int)$row['id'], $payments);
            $originalAmount = round(array_sum(array_column($payments, 'amount')), 2);
            $sourceTotal = round(array_sum(array_column($normalized, 'amount')), 2);
            if (abs($sourceTotal - $originalAmount) > 0.009) {
                throw new DomainException('Source vouchers must total exactly Rs. ' . number_format($originalAmount, 2) . '.');
            }
            $period = new FinancePeriodService($this->conn, $this->institutionId);
            foreach ($normalized as $source) $period->assertDateOpen((string)$source['received_date']);

            $placeholders = implode(',', array_fill(0, count($paymentIds), '?'));
            $duplicate = $this->conn->prepare("SELECT 1 FROM fee_collection_reconciliation_payments WHERE institution_id=? AND released_at IS NULL AND fee_payment_id IN ({$placeholders}) LIMIT 1");
            if (!$duplicate) throw new RuntimeException('Unable to verify existing collection-source corrections.');
            $duplicateParams = array_merge([$this->institutionId], $paymentIds);
            $duplicate->bind_param(str_repeat('i', count($duplicateParams)), ...$duplicateParams);
            $duplicate->execute();
            $alreadyCorrected = $duplicate->get_result()->num_rows > 0;
            $duplicate->close();
            if ($alreadyCorrected) throw new DomainException('This collection already has an audited source correction.');

            $studentId = (int)$payments[0]['student_id'];
            $sessionId = (int)$payments[0]['session_id'];
            $stmt = $this->conn->prepare("INSERT INTO fee_collection_reconciliations
                (institution_id,student_id,session_id,original_amount,reason,created_by)
                VALUES (?,?,?,?,?,?)");
            if (!$stmt) throw new RuntimeException('Unable to prepare the collection correction.');
            $stmt->bind_param('iiidsi', $this->institutionId, $studentId, $sessionId, $originalAmount, $reason, $this->actorUserId);
            if (!$stmt->execute()) throw new RuntimeException('Unable to save the collection correction.');
            $reconciliationId = (int)$this->conn->insert_id;
            $stmt->close();

            $paymentLink = $this->conn->prepare("INSERT INTO fee_collection_reconciliation_payments
                (institution_id,reconciliation_id,fee_payment_id) VALUES (?,?,?)");
            if (!$paymentLink) throw new RuntimeException('Unable to prepare the collection payment links.');
            foreach ($paymentIds as $linkedPaymentId) {
                $paymentLink->bind_param('iii', $this->institutionId, $reconciliationId, $linkedPaymentId);
                if (!$paymentLink->execute()) throw new RuntimeException('Unable to link the corrected collection payment.');
            }
            $paymentLink->close();

            $this->insertSourceLines($reconciliationId, $normalized);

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
                'metadata'=>['payment_ids'=>$paymentIds,'original_amount'=>$originalAmount,'sources'=>$normalized],
                'severity'=>'warning',
                'retention_class'=>'critical',
            ])) throw new RuntimeException('The correction was not saved because audit evidence was unavailable.');

            if ($manageTransaction) $this->conn->commit();
            return ['status'=>'success','message'=>'Legacy voucher source recorded. Invoice allocations and balances were not changed.','reconciliation_id'=>$reconciliationId];
        } catch (Throwable $e) {
            if ($manageTransaction) $this->conn->rollback();
            return $this->error($e->getMessage());
        }
    }

    /** Save independent source corrections from the student's payment-history workspace. */
    public function recordBatch(array $corrections, string $reason): array
    {
        if (!$corrections || count($corrections) > 50) return $this->error('Enter between one and fifty collection corrections.');
        $reason = mb_substr(trim($reason), 0, 500);
        if (mb_strlen($reason) < 10) return $this->error('Enter a clear correction reason of at least 10 characters.');

        $seen = [];
        foreach ($corrections as $correction) {
            $kind = (string)($correction['kind'] ?? '');
            $targetId = (int)($kind === 'emergency' ? ($correction['student_credit_id'] ?? 0) : ($correction['payment_id'] ?? 0));
            if (!in_array($kind, ['local', 'emergency'], true) || $targetId <= 0) return $this->error('The correction list contains an invalid collection.');
            $key = $kind . ':' . $targetId;
            if (isset($seen[$key])) return $this->error('The same collection cannot be corrected twice in one request.');
            $seen[$key] = true;
        }

        $work = [];
        foreach ($corrections as $index => $correction) {
            if ((string)$correction['kind'] === 'emergency') {
                $work[] = ['kind'=>'emergency','correction'=>$correction,'rows'=>[$index + 1]];
                continue;
            }
            $reference = trim((string)($correction['voucher_no'] ?? ''));
            $receivedDate = trim((string)($correction['received_date'] ?? ''));
            $groupKey = 'local:' . mb_strtolower($reference) . ':' . $receivedDate;
            if (!isset($work[$groupKey])) {
                $work[$groupKey] = ['kind'=>'local','payment_ids'=>[],'reference_no'=>$reference,'amount'=>0.0,'received_date'=>$receivedDate,'rows'=>[]];
            }
            $work[$groupKey]['payment_ids'][] = (int)$correction['payment_id'];
            $work[$groupKey]['amount'] = round((float)$work[$groupKey]['amount'] + (float)($correction['amount'] ?? 0), 2);
            $work[$groupKey]['rows'][] = $index + 1;
        }

        try {
            $this->conn->begin_transaction();
            $saved = 0;
            foreach ($work as $item) {
                if ((string)$item['kind'] === 'emergency') {
                    $correction = $item['correction'];
                    $result = $this->recordForCredit((int)$correction['student_credit_id'], [
                        ['source_kind'=>'emergency_voucher','reference_no'=>(string)($correction['source_1_reference'] ?? ''),'amount'=>(float)($correction['source_1_amount'] ?? 0),'received_date'=>(string)($correction['source_1_date'] ?? '')],
                        ['source_kind'=>'local_voucher','reference_no'=>(string)($correction['source_2_reference'] ?? ''),'amount'=>(float)($correction['source_2_amount'] ?? 0),'received_date'=>(string)($correction['source_2_date'] ?? '')],
                    ], $reason, false);
                } else {
                    $result = $this->recordForPayments($item['payment_ids'], [[
                        'source_kind'=>'local_voucher',
                        'reference_no'=>(string)$item['reference_no'],
                        'amount'=>(float)$item['amount'],
                        'received_date'=>(string)$item['received_date'],
                    ]], $reason, false);
                }
                if (($result['status'] ?? '') !== 'success') {
                    throw new DomainException('Row(s) ' . implode(', ', $item['rows']) . ': ' . (string)($result['message'] ?? 'Unable to save this correction.'));
                }
                $saved++;
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the collection-source corrections.');
            return ['status'=>'success','message'=>"{$saved} physical voucher source(s) saved. Matching system allocations were consolidated without changing invoice balances.",'saved'=>$saved];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return $this->error('No corrections were saved. ' . $e->getMessage());
        }
    }

    public function amendmentOptions(int $reconciliationId): array
    {
        try {
            $stmt = $this->conn->prepare("SELECT r.id,r.student_credit_id,r.emergency_receipt_id,r.student_id,r.session_id,r.original_amount,r.reason,
                    s.name student_name,e.receipt_code
                FROM fee_collection_reconciliations r
                JOIN students s ON s.id=r.student_id AND s.institution_id=r.institution_id
                LEFT JOIN emergency_receipts e ON e.id=r.emergency_receipt_id AND e.institution_id=r.institution_id
                WHERE r.id=? AND r.institution_id=? AND r.status='active' LIMIT 1");
            if (!$stmt) throw new RuntimeException('Unable to load the source correction.');
            $stmt->bind_param('ii', $reconciliationId, $this->institutionId);
            $stmt->execute();
            $reconciliation = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$reconciliation) throw new DomainException('The active source correction was not found.');
            $lineStmt = $this->conn->prepare("SELECT source_kind,reference_no,amount,received_date,sort_order
                FROM fee_collection_reconciliation_lines WHERE institution_id=? AND reconciliation_id=? ORDER BY sort_order,id");
            $lineStmt->bind_param('ii', $this->institutionId, $reconciliationId);
            $lineStmt->execute();
            $sources = $lineStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $lineStmt->close();
            if (!$sources) throw new RuntimeException('The correction has no preserved source evidence.');
            return [
                'status'=>'success',
                'reconciliation_id'=>$reconciliationId,
                'kind'=>!empty($reconciliation['student_credit_id']) ? 'emergency' : 'local',
                'student_name'=>(string)$reconciliation['student_name'],
                'amount'=>(float)$reconciliation['original_amount'],
                'receipt_code'=>(string)($reconciliation['receipt_code'] ?? ''),
                'sources'=>$sources,
            ];
        } catch (Throwable $e) {
            return $this->error($e->getMessage());
        }
    }

    public function amendCorrection(int $reconciliationId, array $sources, string $reason): array
    {
        $reason = mb_substr(trim($reason), 0, 500);
        if (mb_strlen($reason) < 10) return $this->error('Enter a clear amendment reason of at least 10 characters.');
        try {
            $this->conn->begin_transaction();
            $stmt = $this->conn->prepare("SELECT id,student_credit_id,student_id,session_id,status
                FROM fee_collection_reconciliations WHERE id=? AND institution_id=? LIMIT 1 FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Unable to lock the source correction.');
            $stmt->bind_param('ii', $reconciliationId, $this->institutionId);
            $stmt->execute();
            $old = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$old || (string)$old['status'] !== 'active') throw new DomainException('Only an active source correction can be amended.');

            $lineStmt = $this->conn->prepare("SELECT id,received_date FROM fee_collection_reconciliation_lines
                WHERE institution_id=? AND reconciliation_id=? ORDER BY id FOR UPDATE");
            $lineStmt->bind_param('ii', $this->institutionId, $reconciliationId);
            $lineStmt->execute();
            $oldLines = $lineStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $lineStmt->close();
            $period = new FinancePeriodService($this->conn, $this->institutionId);
            foreach ($oldLines as $line) $period->assertDateOpen((string)$line['received_date']);

            $paymentIds = [];
            if (empty($old['student_credit_id'])) {
                $paymentStmt = $this->conn->prepare("SELECT fee_payment_id FROM fee_collection_reconciliation_payments
                    WHERE institution_id=? AND reconciliation_id=? AND released_at IS NULL ORDER BY fee_payment_id FOR UPDATE");
                $paymentStmt->bind_param('ii', $this->institutionId, $reconciliationId);
                $paymentStmt->execute();
                $paymentIds = array_map('intval', array_column($paymentStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'fee_payment_id'));
                $paymentStmt->close();
                if (!$paymentIds) throw new RuntimeException('The correction has no active payment-allocation links.');
            }

            $releaseLinks = $this->conn->prepare('UPDATE fee_collection_reconciliation_payments SET released_at=NOW(),released_by=? WHERE institution_id=? AND reconciliation_id=? AND released_at IS NULL');
            $releaseLinks->bind_param('iii', $this->actorUserId, $this->institutionId, $reconciliationId);
            if (!$releaseLinks->execute()) throw new RuntimeException('Unable to release the old payment links.');
            if ($paymentIds && $releaseLinks->affected_rows !== count($paymentIds)) throw new RuntimeException('The active payment links changed during amendment.');
            $releaseLinks->close();
            $releaseClaims = $this->conn->prepare("DELETE c FROM fee_collection_source_claims c
                JOIN fee_collection_reconciliation_lines l ON l.id=c.reconciliation_line_id AND l.institution_id=c.institution_id
                WHERE c.institution_id=? AND l.reconciliation_id=?");
            $releaseClaims->bind_param('ii', $this->institutionId, $reconciliationId);
            if (!$releaseClaims->execute()) throw new RuntimeException('Unable to release the old voucher identities.');
            if ($releaseClaims->affected_rows !== count($oldLines)) throw new RuntimeException('The active physical-voucher claims are incomplete.');
            $releaseClaims->close();
            $reverse = $this->conn->prepare("UPDATE fee_collection_reconciliations
                SET status='reversed',reversed_at=NOW(),reversed_by=?,reversal_reason=?
                WHERE id=? AND institution_id=? AND status='active'");
            $reverse->bind_param('isii', $this->actorUserId, $reason, $reconciliationId, $this->institutionId);
            if (!$reverse->execute() || $reverse->affected_rows !== 1) throw new RuntimeException('Unable to supersede the old source correction.');
            $reverse->close();

            $result = !empty($old['student_credit_id'])
                ? $this->recordForCredit((int)$old['student_credit_id'], $sources, $reason, false)
                : $this->recordForPayments($paymentIds, $sources, $reason, false);
            if (($result['status'] ?? '') !== 'success') throw new DomainException((string)($result['message'] ?? 'Unable to save the amended sources.'));
            $newId = (int)$result['reconciliation_id'];
            $linkOld = $this->conn->prepare('UPDATE fee_collection_reconciliations SET superseded_by_id=? WHERE id=? AND institution_id=?');
            if (!$linkOld) throw new RuntimeException('Unable to prepare the amendment history link.');
            $linkOld->bind_param('iii', $newId, $reconciliationId, $this->institutionId);
            if (!$linkOld->execute() || $linkOld->affected_rows !== 1) throw new RuntimeException('Unable to link the superseded correction.');
            $linkOld->close();
            $linkNew = $this->conn->prepare('UPDATE fee_collection_reconciliations SET supersedes_id=? WHERE id=? AND institution_id=?');
            if (!$linkNew) throw new RuntimeException('Unable to prepare the replacement history link.');
            $linkNew->bind_param('iii', $reconciliationId, $newId, $this->institutionId);
            if (!$linkNew->execute() || $linkNew->affected_rows !== 1) throw new RuntimeException('Unable to link the replacement correction.');
            $linkNew->close();

            $audit = new AuditEventService($this->conn);
            if (!$audit->record([
                'institution_id'=>$this->institutionId,'actor_user_id'=>$this->actorUserId,
                'action_code'=>'FEE_COLLECTION_SOURCE_CORRECTION_REVERSED','module'=>'finance',
                'target_type'=>'fee_collection_reconciliation','target_id'=>$reconciliationId,
                'summary'=>'Collection-source correction superseded by an audited amendment.',
                'details'=>$reason,'metadata'=>['superseded_by_id'=>$newId],
                'severity'=>'warning','retention_class'=>'critical',
            ])) throw new RuntimeException('The amendment was not saved because reversal audit evidence was unavailable.');
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the collection-source amendment.');
            return ['status'=>'success','message'=>'Collection sources amended. The original correction remains preserved in audit history.','reconciliation_id'=>$newId];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return $this->error($e->getMessage());
        }
    }

    public function applyToLedgerPayments(int $studentId, ?int $sessionId, array $payments): array
    {
        $sql = "SELECT r.id reconciliation_id,r.student_credit_id,r.original_amount,r.reason,e.receipt_code,
                       l.id line_id,l.source_kind,l.reference_no,l.amount,l.received_date,l.sort_order,
                       GROUP_CONCAT(DISTINCT COALESCE(rp.fee_payment_id,a.fee_payment_id) ORDER BY COALESCE(rp.fee_payment_id,a.fee_payment_id)) payment_ids
                FROM fee_collection_reconciliations r
                LEFT JOIN emergency_receipts e ON e.id=r.emergency_receipt_id AND e.institution_id=r.institution_id
                JOIN fee_collection_reconciliation_lines l ON l.reconciliation_id=r.id AND l.institution_id=r.institution_id
                LEFT JOIN fee_collection_reconciliation_payments rp ON rp.reconciliation_id=r.id AND rp.institution_id=r.institution_id AND rp.released_at IS NULL
                LEFT JOIN student_fee_credit_applications a ON a.credit_id=r.student_credit_id AND a.institution_id=r.institution_id AND a.reversed_at IS NULL
                WHERE r.institution_id=? AND r.student_id=? AND r.status='active'" . ($sessionId !== null ? " AND r.session_id=?" : '') . "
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
                'reconciliation_id'=>(int)$line['reconciliation_id'],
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
                LEFT JOIN emergency_receipts e ON e.id=r.emergency_receipt_id AND e.institution_id=r.institution_id
                JOIN fee_collection_reconciliation_lines l ON l.reconciliation_id=r.id AND l.institution_id=r.institution_id
                WHERE r.institution_id=? AND r.student_id IN ({$placeholders}) AND r.status='active'" . ($sessionId !== null ? ' AND r.session_id=?' : '') . "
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

    private function loadPaymentGroup(int $paymentId, bool $forUpdate): array
    {
        if ($paymentId <= 0) throw new DomainException('Select a valid captured payment.');
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $stmt = $this->conn->prepare("SELECT p.id,p.student_id,p.session_id,p.amount,p.payment_date,p.payment_method,p.request_key,p.status,s.name student_name
            FROM fee_payments p
            JOIN students s ON s.id=p.student_id AND s.institution_id=p.institution_id
            WHERE p.id=? AND p.institution_id=?{$lock}");
        if (!$stmt) throw new RuntimeException('Unable to verify the selected payment.');
        $stmt->bind_param('ii', $paymentId, $this->institutionId);
        $stmt->execute();
        $anchor = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$anchor || (string)$anchor['status'] !== 'captured') throw new DomainException('Only a captured payment can have its source corrected.');
        if ((string)$anchor['payment_method'] === 'student_credit') throw new DomainException('Use Emergency Receipts to correct a controlled emergency-voucher collection.');

        $requestKey = trim((string)($anchor['request_key'] ?? ''));
        if ($requestKey === '') return [$anchor];
        $baseKey = preg_replace('/#\d+$/', '', $requestKey);
        $group = $this->conn->prepare("SELECT p.id,p.student_id,p.session_id,p.amount,p.payment_date,p.payment_method,p.request_key,p.status,s.name student_name
            FROM fee_payments p
            JOIN students s ON s.id=p.student_id AND s.institution_id=p.institution_id
            WHERE p.institution_id=? AND (p.request_key=? OR LEFT(p.request_key,LENGTH(?)+1)=CONCAT(?,'#'))
            ORDER BY p.id{$lock}");
        if (!$group) throw new RuntimeException('Unable to verify the original collection group.');
        $group->bind_param('isss', $this->institutionId, $baseKey, $baseKey, $baseKey);
        $group->execute();
        $payments = $group->get_result()->fetch_all(MYSQLI_ASSOC);
        $group->close();
        foreach ($payments as $payment) {
            if ((string)$payment['status'] !== 'captured'
                || (int)$payment['student_id'] !== (int)$anchor['student_id']
                || (int)$payment['session_id'] !== (int)$anchor['session_id']
                || (string)$payment['payment_date'] !== (string)$anchor['payment_date']
                || (string)$payment['payment_method'] !== (string)$anchor['payment_method']) {
                throw new DomainException('The original collection group is incomplete or no longer eligible for source correction.');
            }
        }
        return $payments ?: [$anchor];
    }

    private function normalizeSources(array $sources, bool $allowEmergency): array
    {
        $today = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
        $normalized = [];
        $seenReferences = [];
        foreach ($sources as $source) {
            $reference = mb_substr(trim((string)($source['reference_no'] ?? '')), 0, 100);
            $amount = round((float)($source['amount'] ?? 0), 2);
            $receivedDate = trim((string)($source['received_date'] ?? ''));
            $kind = (string)($source['source_kind'] ?? 'local_voucher');
            if ($reference === '' || $amount <= 0) return $this->error('Every source needs a voucher number and a positive amount.');
            if ($kind !== 'local_voucher' && (!$allowEmergency || $kind !== 'emergency_voucher')) return $this->error('Invalid voucher source type.');
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $receivedDate, $this->timezone);
            if (!$date || $date->format('Y-m-d') !== $receivedDate || $receivedDate > $today) return $this->error('Enter a valid received date that is not in the future.');
            $key = mb_strtolower($reference);
            if (isset($seenReferences[$key])) return $this->error('Voucher numbers must be unique within the correction.');
            $seenReferences[$key] = true;
            $normalized[] = ['source_kind'=>$kind,'reference_no'=>$reference,'amount'=>$amount,'received_date'=>$receivedDate];
        }
        return ['status'=>'success','sources'=>$normalized];
    }

    private function insertSourceLines(int $reconciliationId, array $sources): void
    {
        $lineStmt = $this->conn->prepare("INSERT INTO fee_collection_reconciliation_lines
            (institution_id,reconciliation_id,source_kind,reference_no,amount,received_date,sort_order)
            VALUES (?,?,?,?,?,?,?)");
        $claimStmt = $this->conn->prepare("INSERT INTO fee_collection_source_claims
            (institution_id,reconciliation_line_id,source_kind,reference_no,received_date) VALUES (?,?,?,?,?)");
        if (!$lineStmt || !$claimStmt) throw new RuntimeException('Unable to prepare the collection sources.');
        foreach ($sources as $index => $source) {
            $sortOrder = $index + 1;
            $lineStmt->bind_param('iissdsi', $this->institutionId, $reconciliationId, $source['source_kind'], $source['reference_no'], $source['amount'], $source['received_date'], $sortOrder);
            if (!$lineStmt->execute()) throw new RuntimeException('Unable to save a collection source.');
            $lineId = (int)$this->conn->insert_id;
            $claimStmt->bind_param('iisss', $this->institutionId, $lineId, $source['source_kind'], $source['reference_no'], $source['received_date']);
            if (!$claimStmt->execute()) {
                if ((int)$claimStmt->errno === 1062) throw new DomainException('This physical voucher number and received date already have an active audited source correction.');
                throw new RuntimeException('Unable to reserve the physical voucher identity.');
            }
        }
        $lineStmt->close();
        $claimStmt->close();
    }

    private function error(string $message): array
    {
        return ['status'=>'error','message'=>$message];
    }
}
