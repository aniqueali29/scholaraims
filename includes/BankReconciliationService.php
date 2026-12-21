<?php
/**
 * Staged bank statement reconciliation.
 *
 * CSV uploads never mutate invoices. Eligible rows are posted later through the
 * authoritative FeePaymentService so invoice, receipt and daybook invariants stay intact.
 */

declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/FeePaymentService.php';
require_once __DIR__ . '/FinancePeriodService.php';
require_once __DIR__ . '/AdmissionFormVoucherService.php';

final class BankReconciliationService
{
    private const MAX_UPLOAD_BYTES = 10485760;
    private const MAX_ROWS = 5000;
    private const STATUSES = ['matched', 'partial', 'duplicate', 'unmatched', 'invalid', 'posted', 'resolved'];

    private FeePaymentService $payments;

    public function __construct(
        private mysqli $conn,
        private int $institutionId,
        private ?int $activeSessionId = null,
        private ?DateTimeZone $timezone = null
    ) {
        if ($institutionId <= 0) {
            throw new InvalidArgumentException('A valid institution scope is required.');
        }
        $this->timezone ??= new DateTimeZone('Asia/Karachi');
        $this->payments = new FeePaymentService($conn, $institutionId, $activeSessionId, $this->timezone);
    }

    public function upload(array $file, int $uploadedBy, string $actorEmail, ?string $bankName, ?string $statementDate): array
    {
        $validation = validateUploadedFile($file, ['csv'], self::MAX_UPLOAD_BYTES);
        if (!($validation['valid'] ?? false)) {
            return ['status' => 'error', 'message' => (string)($validation['error'] ?? 'Invalid CSV upload.')];
        }

        $statementDate = $this->validDate($statementDate) ? $statementDate : null;
        $bankName = mb_substr(trim((string)$bankName), 0, 100);
        $originalName = mb_substr(basename((string)($file['name'] ?? 'bank-scroll.csv')), 0, 255);
        $sourceHash = hash_file('sha256', (string)$file['tmp_name']);
        if (!is_string($sourceHash) || strlen($sourceHash) !== 64) {
            return ['status' => 'error', 'message' => 'The statement fingerprint could not be calculated.'];
        }

        $handle = @fopen((string)$file['tmp_name'], 'rb');
        if (!is_resource($handle)) {
            return ['status' => 'error', 'message' => 'The uploaded statement could not be read.'];
        }

        try {
            $headers = fgetcsv($handle);
            if (!is_array($headers) || count($headers) < 2) {
                throw new DomainException('The CSV is empty or does not contain a valid header row.');
            }
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
            [$referenceIndex, $amountIndex, $dateIndex, $transactionIndex] = $this->mapHeaders($headers);
            if ($referenceIndex === null || $amountIndex === null) {
                throw new DomainException('CSV headers must include a reference/consumer number and an amount column.');
            }

            $rows = [];
            while (($csvRow = fgetcsv($handle)) !== false) {
                if (!array_filter($csvRow, static fn($value): bool => trim((string)$value) !== '')) {
                    continue;
                }
                if (count($rows) >= self::MAX_ROWS) {
                    throw new DomainException('A statement may contain at most ' . self::MAX_ROWS . ' transaction rows.');
                }
                $rows[] = [
                    'reference' => (string)($csvRow[$referenceIndex] ?? ''),
                    'amount' => (string)($csvRow[$amountIndex] ?? ''),
                    'date' => $dateIndex !== null ? (string)($csvRow[$dateIndex] ?? '') : '',
                    'transaction_id' => $transactionIndex !== null ? (string)($csvRow[$transactionIndex] ?? '') : '',
                    'raw' => $csvRow,
                ];
            }
            return $this->stageTransactions($rows, $uploadedBy, $actorEmail, $bankName, $statementDate, $originalName, $sourceHash);
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            error_log('[BankReconciliationService::upload] ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The statement could not be processed. No payments were posted.'];
        } finally {
            fclose($handle);
        }
    }

    public function stageManual(array $entry, int $uploadedBy, string $actorEmail, ?string $bankName): array
    {
        if (trim((string)$bankName) === '') {
            return ['status' => 'error', 'message' => 'Bank name is required for manual daily reconciliation.'];
        }
        $date = trim((string)($entry['date'] ?? ''));
        $groupDate = $this->validDate($date) ? $date : $this->businessDate();
        $normalizedBank = mb_strtolower((string)preg_replace('/[^\p{L}\p{N}]+/u', '', trim((string)$bankName)));
        $normalizedBank = $normalizedBank !== '' ? $normalizedBank : 'unspecifiedbank';
        $openGroupKey = hash('sha256', $this->institutionId . '|' . $normalizedBank . '|' . $groupDate);
        $rows = [[
            'reference' => (string)($entry['reference'] ?? ''),
            'amount' => (string)($entry['amount'] ?? ''),
            'date' => $date,
            'transaction_id' => (string)($entry['transaction_id'] ?? ''),
            'raw' => $entry,
        ]];
        $hash = hash('sha256', $openGroupKey . '|' . bin2hex(random_bytes(16)));
        return $this->stageTransactions($rows, $uploadedBy, $actorEmail, $bankName, $groupDate, 'Manual daily batch', $hash, 'manual_daily', $openGroupKey, false);
    }

    public function stagePasted(string $text, int $uploadedBy, string $actorEmail, ?string $bankName, ?string $statementDate): array
    {
        $text = trim($text);
        if ($text === '' || strlen($text) > self::MAX_UPLOAD_BYTES) {
            return ['status' => 'error', 'message' => 'Paste one or more transaction rows (maximum 10MB).'];
        }
        $lines = preg_split('/\R/u', $text) ?: [];
        if (count($lines) > self::MAX_ROWS + 1) {
            return ['status' => 'error', 'message' => 'A statement may contain at most ' . self::MAX_ROWS . ' transaction rows.'];
        }
        $delimiter = str_contains($lines[0] ?? '', "\t") ? "\t" : (str_contains($lines[0] ?? '', ';') ? ';' : ',');
        $parsed = array_values(array_filter(array_map(
            static fn(string $line): array => str_getcsv($line, $delimiter),
            $lines
        ), static fn(array $row): bool => (bool)array_filter($row, static fn($value): bool => trim((string)$value) !== '')));
        if ($parsed === []) {
            return ['status' => 'error', 'message' => 'No transaction rows were found.'];
        }
        [$referenceIndex, $amountIndex, $dateIndex, $transactionIndex] = $this->mapHeaders($parsed[0]);
        if ($referenceIndex !== null && $amountIndex !== null) {
            array_shift($parsed);
        } else {
            [$referenceIndex, $amountIndex, $dateIndex, $transactionIndex] = [0, 1, 2, 3];
        }
        $rows = array_map(static fn(array $row): array => [
            'reference' => (string)($row[$referenceIndex] ?? ''),
            'amount' => (string)($row[$amountIndex] ?? ''),
            'date' => (string)($row[$dateIndex] ?? ''),
            'transaction_id' => (string)($row[$transactionIndex] ?? ''),
            'raw' => $row,
        ], $parsed);
        $statementDate = $this->validDate($statementDate) ? $statementDate : null;
        $hash = hash('sha256', (string)json_encode([$rows, $statementDate], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $this->stageTransactions($rows, $uploadedBy, $actorEmail, $bankName, $statementDate, 'Pasted statement', $hash);
    }

    public function listBatches(int $limit = 20, int $offset = 0, ?string $search = null, ?string $status = null): array
    {
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $search = mb_substr(trim((string)$search), 0, 100);
        $status = in_array($status, ['uploaded', 'reviewed', 'posted'], true) ? $status : null;
        $where = ' WHERE b.institution_id = ?';
        $types = 'i';
        $params = [$this->institutionId];
        if ($status !== null) {
            $where .= ' AND b.status = ?';
            $types .= 's';
            $params[] = $status;
        }
        if ($search !== '') {
            $where .= ' AND (b.bank_name LIKE ? OR b.original_filename LIKE ? OR CAST(b.id AS CHAR) LIKE ?)';
            $like = '%' . $search . '%';
            $types .= 'sss';
            array_push($params, $like, $like, $like);
        }
        $count = $this->conn->prepare('SELECT COUNT(*) AS total FROM fee_bank_scroll_batches b' . $where);
        $count->bind_param($types, ...$params);
        $count->execute();
        $total = (int)($count->get_result()->fetch_assoc()['total'] ?? 0);
        $count->close();

        $summary = $this->conn->prepare(
            'SELECT COUNT(*) AS total_batches, COALESCE(SUM(total_rows),0) AS total_rows,
                    COALESCE(SUM(posted_rows),0) AS posted_rows, COALESCE(SUM(exception_rows),0) AS exception_rows
             FROM fee_bank_scroll_batches WHERE institution_id = ?'
        );
        $summary->bind_param('i', $this->institutionId);
        $summary->execute();
        $totals = $summary->get_result()->fetch_assoc() ?: [];
        $summary->close();

        $stmt = $this->conn->prepare(
            'SELECT b.*, u.username AS uploader_name, u.email AS uploader_email
             FROM fee_bank_scroll_batches b
             LEFT JOIN users u ON u.id = b.uploaded_by AND u.institution_id = b.institution_id
             ' . $where . ' ORDER BY b.id DESC LIMIT ? OFFSET ?'
        );
        $queryTypes = $types . 'ii';
        $queryParams = array_merge($params, [$limit, $offset]);
        $stmt->bind_param($queryTypes, ...$queryParams);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return ['total' => $total, 'limit' => $limit, 'offset' => $offset, 'batches' => $rows, 'summary' => $totals];
    }

    public function getBatch(int $batchId): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT b.*, u.username AS uploader_name, u.email AS uploader_email
             FROM fee_bank_scroll_batches b
             LEFT JOIN users u ON u.id = b.uploaded_by AND u.institution_id = b.institution_id
             WHERE b.id = ? AND b.institution_id = ? LIMIT 1'
        );
        $stmt->bind_param('ii', $batchId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    public function getRows(int $batchId, ?string $status = null): array
    {
        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $sql = $this->rowSelectSql() . ' AND r.match_status = ? ORDER BY r.`row_number`';
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param('iis', $this->institutionId, $batchId, $status);
        } else {
            $sql = $this->rowSelectSql() . ' ORDER BY r.`row_number`';
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param('ii', $this->institutionId, $batchId);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public function listSuspense(?string $status = null, int $limit = 25, int $offset = 0, ?string $search = null): array
    {
        $allowed = ['pending', 'applied', 'credited', 'refunded', 'rejected'];
        $status = in_array($status, $allowed, true) ? $status : null;
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $search = mb_substr(trim((string)$search), 0, 100);
        $fromSql = ' FROM fee_payment_suspense sp
                     JOIN fee_bank_scroll_rows r ON r.id=sp.bank_scroll_row_id AND r.institution_id=sp.institution_id
                     JOIN fee_bank_scroll_batches b ON b.id=r.batch_id AND b.institution_id=r.institution_id
                     LEFT JOIN students ts ON ts.id=sp.target_student_id AND ts.institution_id=sp.institution_id
                     LEFT JOIN student_fee_credits c ON c.id=sp.student_credit_id AND c.institution_id=sp.institution_id
                     LEFT JOIN students cs ON cs.id=c.student_id AND cs.institution_id=c.institution_id';
        $whereSql = ' WHERE sp.institution_id=?';
        $types = 'i';
        $params = [$this->institutionId];
        if ($status !== null) {
            $whereSql .= ' AND sp.status=?';
            $types .= 's';
            $params[] = $status;
        }
        if ($search !== '') {
            $whereSql .= ' AND (sp.external_reference LIKE ? OR r.bank_transaction_id LIKE ? OR b.bank_name LIKE ? OR b.original_filename LIKE ? OR COALESCE(ts.name,cs.name) LIKE ? OR COALESCE(ts.roll_no,cs.roll_no) LIKE ?)';
            $like = '%' . $search . '%';
            $types .= 'ssssss';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        $countSql = 'SELECT COUNT(*)' . $fromSql . $whereSql;
        $count = $this->conn->prepare($countSql);
        if (!$count) throw new RuntimeException('Unable to count the suspense register.');
        $count->bind_param($types, ...$params);
        $count->execute();
        $total = (int)$count->get_result()->fetch_column();
        $count->close();
        $sql = "SELECT sp.id,sp.external_reference,sp.amount,sp.original_paid_date,sp.status,sp.resolution_type,sp.posted_payment_id,
                       sp.ledger_posting_date,sp.resolution_date,sp.resolution_method,sp.resolution_reference,
                       sp.resolution_reason,sp.student_credit_id,sp.created_at,sp.resolved_at,
                       c.available_amount AS credit_available_amount,c.status AS credit_status,
                       r.batch_id,r.row_number,r.bank_transaction_id,b.bank_name,b.original_filename,
                       COALESCE(ts.name,cs.name) AS target_student_name,
                       COALESCE(ts.roll_no,cs.roll_no) AS target_student_roll_no
                " . $fromSql . $whereSql;
        $sql .= ' ORDER BY (sp.status=\'pending\') DESC,sp.created_at DESC,sp.id DESC LIMIT ? OFFSET ?';
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare the suspense register.');
        $queryTypes = $types . 'ii';
        $queryParams = array_merge($params, [$limit, $offset]);
        $stmt->bind_param($queryTypes, ...$queryParams);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return ['rows' => $rows, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function approveStatement(int $batchId, int $actor, string $email): array
    {
        if ($actor <= 0) throw new DomainException('Sign in to approve a statement.');
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("UPDATE fee_bank_scroll_batches SET approved_by=?, approved_at=UTC_TIMESTAMP()
                WHERE institution_id=? AND id=? AND uploaded_by<>? AND batch_kind='statement'
                AND approved_by IS NULL AND total_rows > posted_rows + resolved_rows");
            $stmt->bind_param('iiii', $actor, $this->institutionId, $batchId, $actor);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) throw new DomainException('Select an unapproved statement uploaded by another staff member.');
            if (!logAdminAction($this->conn, $this->institutionId, $email, 'BANK_RECONCILIATION_APPROVED', "Approved statement #$batchId for independent posting.")) {
                throw new RuntimeException('Unable to record approval.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit approval.');
            return ['status'=>'success', 'message'=>'Statement approved. A different staff member must post it.'];
        } catch (Throwable $e) {
            $this->safeRollback();
            throw $e;
        }
    }

    private function postingRestriction(array $batch, int $actor): ?string
    {
        if (($batch['batch_kind'] ?? '') === 'manual_daily') return null;
        if (empty($batch['approved_by'])) return 'Independent statement approval is required before posting.';
        if ($actor <= 0 || in_array($actor, [(int)$batch['approved_by'], (int)$batch['uploaded_by']], true)) {
            return 'Posting requires a different staff member from the uploader and approver.';
        }
        return null;
    }

    public function reverseStatementRow(int $batchId, int $rowId, int $actor, string $email, string $reason): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) throw new DomainException('Provide a bank return reference and reason (10–500 characters).');
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT r.*, b.uploaded_by, b.approved_by, b.batch_kind, p.recorded_by, p.transaction_ref
                FROM fee_bank_scroll_batches b
                JOIN fee_bank_scroll_rows r ON r.institution_id=b.institution_id AND r.batch_id=b.id
                JOIN fee_payments p ON p.institution_id=r.institution_id AND p.id=r.posted_payment_id
                    AND p.invoice_id=r.matched_invoice_id AND p.amount=r.paid_amount AND p.payment_method='bank_transfer'
                WHERE b.institution_id=? AND b.id=? AND r.id=? AND b.batch_kind='statement'
                    AND r.match_status='posted' AND r.reversed_by IS NULL AND p.status='captured'
                    AND NOT EXISTS (SELECT 1 FROM fee_payment_suspense s WHERE s.institution_id=r.institution_id AND s.bank_scroll_row_id=r.id)
                    AND NOT EXISTS (SELECT 1 FROM fee_bank_deposit_claims c WHERE c.institution_id=r.institution_id AND c.bank_scroll_row_id=r.id)
                FOR UPDATE");
            $stmt->bind_param('iii', $this->institutionId, $batchId, $rowId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            if (!$row || $row['transaction_ref'] !== $this->statementReference($row)) {
                throw new DomainException('Only directly posted statement payments without claims or suspense can be reversed here.');
            }
            if ($this->postingRestriction($row, $actor) || $actor === (int)$row['recorded_by']) {
                throw new DomainException('Reversal requires a fourth independent staff member.');
            }
            $paymentId = (int)$row['posted_payment_id'];
            // Release just this source under lock for the normal void checks. Restore the link before commit.
            $release = $this->conn->prepare("UPDATE fee_bank_scroll_rows SET posted_payment_id=NULL WHERE institution_id=? AND id=? AND posted_payment_id=?");
            $release->bind_param('iii', $this->institutionId, $rowId, $paymentId);
            $release->execute();
            if ($release->affected_rows !== 1) throw new RuntimeException('Payment link changed.');
            $result = $this->payments->voidPayment($paymentId, $email, $actor, $reason, true);
            if ($result['status'] !== 'success') throw new DomainException($result['message']);
            $finish = $this->conn->prepare("UPDATE fee_bank_scroll_rows SET posted_payment_id=?, match_status='resolved',
                reversed_by=?, reversed_at=UTC_TIMESTAMP(), reversal_reason=?, exception_reason='Bank payment reversed'
                WHERE institution_id=? AND id=? AND posted_payment_id IS NULL");
            $finish->bind_param('iisii', $paymentId, $actor, $reason, $this->institutionId, $rowId);
            $finish->execute();
            if ($finish->affected_rows !== 1) throw new RuntimeException('Unable to preserve the reversal link.');
            $this->refreshBatch($batchId);
            if (!logAdminAction($this->conn, $this->institutionId, $email, 'BANK_RECONCILIATION_REVERSED', "Statement #$batchId row #$rowId payment #$paymentId reversed. $reason")) {
                throw new RuntimeException('Unable to record reversal.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit reversal.');
            return $result;
        } catch (Throwable $e) {
            $this->safeRollback();
            throw $e;
        }
    }

    private function statementReference(array $row): string
    {
        return 'BANKSCROLL-' . $row['batch_id'] . '-' . $row['id'] . '-' . substr(hash('sha256', (string)$row['reference_no']), 0, 12);
    }

    public function post(int $batchId, array $rowIds, int $userId, string $userEmail, array $institution, bool $canCorrectReceivedDates = false): array
    {
        $batch = $this->getBatch($batchId);
        if (!$batch) {
            return ['status' => 'error', 'message' => 'Statement batch not found or access denied.'];
        }
        if ($error = $this->postingRestriction($batch, $userId)) return ['status'=>'error', 'message'=>$error];
        foreach ($rowIds as $id) {
            if ((!is_string($id) && !is_int($id)) || !filter_var($id, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) {
                return ['status'=>'error', 'message'=>'Invalid statement row selection.'];
            }
        }
        $ids = array_values(array_unique(array_map('intval', $rowIds)));
        if (count($ids) > 500) {
            return ['status' => 'error', 'message' => 'Post at most 500 selected rows at one time.'];
        }

        $sql = "SELECT * FROM fee_bank_scroll_rows
                WHERE institution_id = ? AND batch_id = ? AND match_status IN ('matched','partial') AND posted_payment_id IS NULL";
        $params = [$this->institutionId, $batchId];
        $types = 'ii';
        if ($ids) {
            $sql .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, $ids);
            $types .= str_repeat('i', count($ids));
        }
        $sql .= ' ORDER BY `row_number`';
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if ($ids && count($rows) !== count($ids)) return ['status'=>'error', 'message'=>'The selected rows are no longer eligible. Refresh the statement.'];
        if (!$rows) {
            return ['status' => 'error', 'message' => 'No eligible unposted rows were found.'];
        }

        require_once __DIR__ . '/DaybookService.php';
        (new DaybookService($this->conn, $this->institutionId, $userId))->ensureDefaultVoucherTypes();
        $posted = $failed = 0;
        $errors = [];
        foreach ($rows as $row) {
            $rowId = (int)$row['id'];
            if ((int)($row['matched_admission_form_voucher_id'] ?? 0) > 0) {
                $formResult = $this->postAdmissionFormRow($row, $batchId, $userId, $userEmail);
                if (($formResult['status'] ?? '') === 'success') {
                    $posted++;
                    continue;
                }
                $failed++;
                $errors[] = "Row #{$row['row_number']}: " . (string)($formResult['message'] ?? 'Admission form payment could not be posted.');
                continue;
            }
            $this->conn->begin_transaction();
            try {
                $lock = $this->conn->prepare("SELECT id FROM fee_bank_scroll_rows
                    WHERE institution_id=? AND batch_id=? AND id=? AND match_status IN ('matched','partial')
                    AND posted_payment_id IS NULL FOR UPDATE");
                $lock->bind_param('iii', $this->institutionId, $batchId, $rowId);
                $lock->execute();
                if (!$lock->get_result()->fetch_assoc()) throw new DomainException('This row has already been processed.');
                $transactionRef = $this->statementReference($row);
                // Recover a pre-migration interrupted posting before attempting a new collection.
                $paymentId = $this->recoverPayment($transactionRef, (int)$row['matched_invoice_id'], (float)$row['paid_amount']);
                $result = [];
                if (!$paymentId) {
                    $result = $this->payments->recordPayment(
                        (int)$row['matched_invoice_id'],
                        (float)$row['paid_amount'],
                        'bank_transfer',
                        $userId,
                        $userEmail,
                        $institution,
                        (string)$row['paid_date'],
                        "Bank reconciliation batch #{$batchId}, row #{$row['row_number']}",
                        false,
                        $transactionRef,
                        null,
                        [],
                        [
                            'outer_transaction' => true,
                            'external_reference' => (string)$row['reference_no'],
                            'verified_external_evidence' => true,
                            'allow_payment_before_issue_date' => $canCorrectReceivedDates,
                        ]
                    );
                    $paymentId = ($result['status'] ?? '') === 'success' ? (int)($result['payment_id'] ?? 0) : 0;
                    if (!$paymentId) throw new DomainException($result['message'] ?? 'Payment could not be posted.');
                }
                $mark = $this->conn->prepare(
                    "UPDATE fee_bank_scroll_rows SET match_status = 'posted', posted_payment_id = ?, exception_reason = NULL
                     WHERE id = ? AND batch_id = ? AND institution_id = ? AND posted_payment_id IS NULL"
                );
                $mark->bind_param('iiii', $paymentId, $rowId, $batchId, $this->institutionId);
                $mark->execute();
                $marked = $mark->affected_rows === 1;
                $mark->close();
                if (!$marked) throw new RuntimeException('Unable to mark the bank payment.');
                $this->recordBankAllocation($rowId, 'payment', (float)$row['paid_amount'], $paymentId, null, $userId, 'Verified bank payment');
                $this->finalizeDepositClaim($rowId, $paymentId, (float)$row['paid_amount'], $userId);
                if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'BANK_RECONCILIATION_POSTED', "Posted batch #$batchId row #$rowId as payment #$paymentId.")) {
                    throw new RuntimeException('Unable to record the posting.');
                }
                if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the bank payment.');
            } catch (Throwable $e) {
                $this->safeRollback();
                $failed++;
                if (!$e instanceof DomainException) error_log('[BankReconciliationService::post] ' . $e->getMessage());
                $safeMessage = $e instanceof DomainException ? mb_substr($e->getMessage(), 0, 255) : 'Payment could not be posted.';
                $errors[] = "Row #{$row['row_number']}: {$safeMessage}";
                $failure = $this->conn->prepare('UPDATE fee_bank_scroll_rows SET exception_reason = ? WHERE id = ? AND batch_id = ? AND institution_id = ? AND posted_payment_id IS NULL');
                $failure->bind_param('siii', $safeMessage, $rowId, $batchId, $this->institutionId);
                $failure->execute();
                $failure->close();
                continue;
            }
            $posted++;
            foreach ($result['staged_email_deliveries'] ?? [] as $delivery) {
                EmailService::dispatchStagedResult($this->institutionId, $delivery);
            }
        }

        $this->refreshBatch($batchId);

        return [
            'status' => $posted > 0 ? 'success' : 'error',
            'message' => "Reconciliation finished: {$posted} posted, {$failed} failed.",
            'posted_count' => $posted,
            'failed_count' => $failed,
            'errors' => array_slice($errors, 0, 20),
        ];
    }

    public function closeManualDailyBatch(int $batchId, int $userId, string $userEmail): array
    {
        if ($batchId <= 0 || $userId <= 0) {
            return ['status' => 'error', 'message' => 'Select a valid daily reconciliation batch.'];
        }
        try {
            $this->conn->begin_transaction();
            $lock = $this->conn->prepare(
                'SELECT id, batch_kind, closed_at FROM fee_bank_scroll_batches
                 WHERE id=? AND institution_id=? FOR UPDATE'
            );
            $lock->bind_param('ii', $batchId, $this->institutionId);
            $lock->execute();
            $batch = $lock->get_result()->fetch_assoc();
            $lock->close();
            if (!$batch) throw new DomainException('Daily batch not found or access denied.');
            if ((string)$batch['batch_kind'] !== 'manual_daily') throw new DomainException('Only a manual daily batch can be closed here.');
            if (!empty($batch['closed_at'])) {
                $this->conn->commit();
                return ['status' => 'success', 'message' => "Daily batch #{$batchId} is already closed."];
            }

            $pending = $this->conn->prepare(
                "SELECT COUNT(*) FROM fee_bank_scroll_rows
                 WHERE institution_id=? AND batch_id=? AND match_status IN ('matched','partial')"
            );
            $pending->bind_param('ii', $this->institutionId, $batchId);
            $pending->execute();
            $pendingCount = (int)$pending->get_result()->fetch_column();
            $pending->close();
            if ($pendingCount > 0) {
                throw new DomainException("Post the {$pendingCount} verified row(s) before closing this day. Exceptions may remain in Suspense.");
            }

            $close = $this->conn->prepare(
                "UPDATE fee_bank_scroll_batches
                 SET closed_at=NOW(), closed_by=?, open_group_key=NULL
                 WHERE id=? AND institution_id=? AND closed_at IS NULL"
            );
            $close->bind_param('iii', $userId, $batchId, $this->institutionId);
            if (!$close->execute() || $close->affected_rows !== 1) {
                throw new RuntimeException('The daily reconciliation batch could not be closed.');
            }
            $close->close();
            $this->refreshBatch($batchId);
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'BANK_RECONCILIATION_DAILY_CLOSED', "Closed manual daily reconciliation batch #{$batchId}")) {
                throw new RuntimeException('The required close audit event could not be recorded.');
            }
            $this->conn->commit();
            return ['status' => 'success', 'message' => "Daily batch #{$batchId} closed. Verified payments remain posted; exceptions remain in Suspense."];
        } catch (DomainException $e) {
            $this->safeRollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->safeRollback();
            error_log('[BankReconciliationService::closeManualDailyBatch] ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The daily reconciliation batch could not be closed.'];
        }
    }

    public function resolveSuspenseToInvoice(
        int $suspenseId,
        string $targetReference,
        string $ledgerPostingDate,
        string $reason,
        int $userId,
        string $userEmail,
        array $institution
    ): array {
        $targetReference = trim($targetReference);
        $reason = trim($reason);
        if ($suspenseId <= 0 || $targetReference === '') {
            return ['status' => 'error', 'message' => 'Select a valid suspense item and target consumer/challan reference.'];
        }
        if (!$this->validDate($ledgerPostingDate)) {
            return ['status' => 'error', 'message' => 'Select a valid ledger posting date.'];
        }
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a resolution reason between 10 and 500 characters.'];
        }

        $this->conn->begin_transaction();
        try {
            $suspense = $this->lockPendingSuspense($suspenseId, $userId);

            $match = $this->matchInvoice($targetReference);
            if (($match['ambiguous'] ?? false) === true) throw new DomainException('The target reference matches more than one invoice.');
            if (empty($match['invoice'])) throw new DomainException('No open invoice matches the target consumer/challan reference.');
            $invoiceId = (int)$match['invoice']['id'];
            $transactionRef = 'SUSPENSE-' . $this->institutionId . '-' . $suspenseId;
            $payment = $this->payments->recordPayment(
                $invoiceId,
                (float)$suspense['amount'],
                'bank_transfer',
                $userId,
                $userEmail,
                $institution,
                $ledgerPostingDate,
                'Resolved bank suspense #' . $suspenseId . ': ' . $reason,
                false,
                $transactionRef,
                null,
                [],
                [
                    'outer_transaction' => true,
                    'idempotency_key' => 'BANK_SUSPENSE_' . $this->institutionId . '_' . $suspenseId,
                    'external_reference' => (string)$suspense['external_reference'],
                    'verified_external_evidence' => true,
                ]
            );
            $paymentId = ($payment['status'] ?? '') === 'success' ? (int)($payment['payment_id'] ?? 0) : 0;
            if ($paymentId <= 0) {
                $paymentMessage = (string)($payment['message'] ?? 'The suspense payment could not be posted.');
                if ($paymentMessage === 'Payment amount exceeds outstanding balance') {
                    $paymentMessage = 'This bank credit exceeds the selected invoice balance. Choose “Keep as the child’s unapplied credit”, then apply only the required amount to the invoice.';
                }
                throw new DomainException($paymentMessage);
            }

            $updateSuspense = $this->conn->prepare("UPDATE fee_payment_suspense
                SET status = 'applied', resolution_type = 'invoice', target_invoice_id = ?, posted_payment_id = ?, ledger_posting_date = ?,
                    resolution_reason = ?, resolved_by = ?, resolved_at = NOW()
                WHERE id = ? AND institution_id = ? AND status = 'pending'");
            $updateSuspense->bind_param('iissiii', $invoiceId, $paymentId, $ledgerPostingDate, $reason, $userId, $suspenseId, $this->institutionId);
            if (!$updateSuspense->execute() || $updateSuspense->affected_rows !== 1) {
                $updateSuspense->close();
                throw new RuntimeException('Unable to finalize the suspense resolution.');
            }
            $updateSuspense->close();

            $rowId = (int)$suspense['bank_scroll_row_id'];
            $updateRow = $this->conn->prepare("UPDATE fee_bank_scroll_rows
                SET matched_invoice_id = ?, match_status = 'posted', posted_payment_id = ?, exception_reason = NULL
                WHERE id = ? AND institution_id = ? AND posted_payment_id IS NULL");
            $updateRow->bind_param('iiii', $invoiceId, $paymentId, $rowId, $this->institutionId);
            if (!$updateRow->execute() || $updateRow->affected_rows !== 1) {
                $updateRow->close();
                throw new RuntimeException('Unable to link the resolved suspense payment.');
            }
            $updateRow->close();
            $this->recordBankAllocation($rowId, 'payment', (float)$suspense['amount'], $paymentId, null, $userId, 'Suspense applied to invoice');

            $batchId = (int)$suspense['batch_id'];
            $this->refreshBatch($batchId);
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'BANK_SUSPENSE_APPLIED', "Applied suspense #{$suspenseId} to invoice #{$invoiceId} as payment #{$paymentId}; original bank date {$suspense['original_paid_date']}, ledger date {$ledgerPostingDate}. Reason: {$reason}")) {
                throw new RuntimeException('The suspense resolution audit could not be recorded.');
            }
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Suspense payment posted to the selected invoice.', 'payment_id' => $paymentId];
        } catch (DomainException $e) {
            $this->safeRollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->safeRollback();
            error_log('[BankReconciliationService::resolveSuspenseToInvoice] ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The suspense item could not be resolved.'];
        }
    }

    public function existingPaymentOptionsForSuspense(int $suspenseId): array
    {
        if ($suspenseId <= 0) {
            return ['status' => 'error', 'message' => 'Select a valid suspense item.'];
        }
        $suspenseStmt = $this->conn->prepare("SELECT sp.amount,sp.original_paid_date,r.matched_invoice_id
            FROM fee_payment_suspense sp
            JOIN fee_bank_scroll_rows r ON r.id=sp.bank_scroll_row_id AND r.institution_id=sp.institution_id
            WHERE sp.id=? AND sp.institution_id=? AND sp.status='pending' LIMIT 1");
        $suspenseStmt->bind_param('ii', $suspenseId, $this->institutionId);
        $suspenseStmt->execute();
        $suspense = $suspenseStmt->get_result()->fetch_assoc();
        $suspenseStmt->close();
        if (!$suspense) {
            return ['status' => 'error', 'message' => 'Pending suspense item not found or access denied.'];
        }
        $invoiceId = (int)($suspense['matched_invoice_id'] ?? 0);
        if ($invoiceId <= 0) {
            return ['status' => 'success', 'payments' => []];
        }
        $amount = (float)$suspense['amount'];
        $date = (string)$suspense['original_paid_date'];
        $stmt = $this->conn->prepare("SELECT p.id,p.payment_date,p.amount,p.payment_method,p.transaction_ref,p.external_reference,p.created_at
            FROM fee_payments p
            LEFT JOIN fee_bank_scroll_rows linked ON linked.institution_id=p.institution_id AND linked.posted_payment_id=p.id
            WHERE p.institution_id=? AND p.invoice_id=? AND p.status='captured'
              AND ABS(p.amount-?) < 0.005 AND p.payment_date=? AND linked.id IS NULL
            ORDER BY p.id DESC LIMIT 20");
        $stmt->bind_param('iids', $this->institutionId, $invoiceId, $amount, $date);
        $stmt->execute();
        $payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return ['status' => 'success', 'payments' => $payments];
    }

    public function resolveSuspenseToExistingPayment(
        int $suspenseId,
        int $paymentId,
        string $reason,
        int $userId,
        string $userEmail
    ): array {
        $reason = trim($reason);
        if ($suspenseId <= 0 || $paymentId <= 0) {
            return ['status' => 'error', 'message' => 'Select a valid suspense item and existing payment.'];
        }
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a resolution reason between 10 and 500 characters.'];
        }
        $this->conn->begin_transaction();
        try {
            $suspense = $this->lockPendingSuspense($suspenseId, $userId);
            $invoiceId = (int)($suspense['matched_invoice_id'] ?? 0);
            if ($invoiceId <= 0) throw new DomainException('This bank row has no verified invoice match.');
            $paymentStmt = $this->conn->prepare("SELECT p.* FROM fee_payments p
                WHERE p.id=? AND p.institution_id=? AND p.status='captured' FOR UPDATE");
            $paymentStmt->bind_param('ii', $paymentId, $this->institutionId);
            $paymentStmt->execute();
            $payment = $paymentStmt->get_result()->fetch_assoc();
            $paymentStmt->close();
            if (!$payment) throw new DomainException('The selected captured payment was not found.');
            if ((int)$payment['invoice_id'] !== $invoiceId) throw new DomainException('The selected payment belongs to a different invoice.');
            if (abs((float)$payment['amount'] - (float)$suspense['amount']) >= 0.005) throw new DomainException('The selected payment amount does not match the bank credit.');
            if ((string)$payment['payment_date'] !== (string)$suspense['original_paid_date']) throw new DomainException('The selected payment date does not match the original bank date.');

            $linked = $this->conn->prepare('SELECT id FROM fee_bank_scroll_rows WHERE institution_id=? AND posted_payment_id=? LIMIT 1 FOR UPDATE');
            $linked->bind_param('ii', $this->institutionId, $paymentId);
            $linked->execute();
            $linkedRow = $linked->get_result()->fetch_assoc();
            $linked->close();
            if ($linkedRow) throw new DomainException('This payment is already linked to another bank transaction.');

            $paymentDate = (string)$payment['payment_date'];
            $updateSuspense = $this->conn->prepare("UPDATE fee_payment_suspense
                SET status='applied',resolution_type='existing_payment',target_invoice_id=?,posted_payment_id=?,ledger_posting_date=?,
                    resolution_reason=?,resolved_by=?,resolved_at=NOW()
                WHERE id=? AND institution_id=? AND status='pending'");
            $updateSuspense->bind_param('iissiii', $invoiceId, $paymentId, $paymentDate, $reason, $userId, $suspenseId, $this->institutionId);
            if (!$updateSuspense->execute() || $updateSuspense->affected_rows !== 1) {
                $updateSuspense->close();
                throw new RuntimeException('Unable to finalize the existing-payment link.');
            }
            $updateSuspense->close();
            $rowId = (int)$suspense['bank_scroll_row_id'];
            $updateRow = $this->conn->prepare("UPDATE fee_bank_scroll_rows
                SET match_status='posted',posted_payment_id=?,exception_reason=NULL
                WHERE id=? AND institution_id=? AND posted_payment_id IS NULL");
            $updateRow->bind_param('iii', $paymentId, $rowId, $this->institutionId);
            if (!$updateRow->execute() || $updateRow->affected_rows !== 1) {
                $updateRow->close();
                throw new RuntimeException('Unable to link the bank row to the existing payment.');
            }
            $updateRow->close();
            $this->recordBankAllocation($rowId, 'payment', (float)$suspense['amount'], $paymentId, null, $userId, 'Linked to existing payment');
            $this->refreshBatch((int)$suspense['batch_id']);
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'BANK_SUSPENSE_LINKED_EXISTING_PAYMENT', "Linked suspense #{$suspenseId} and bank row #{$rowId} to existing payment #{$paymentId}. Reason: {$reason}")) {
                throw new RuntimeException('The existing-payment link audit could not be recorded.');
            }
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Bank credit linked to the existing payment. No second payment or receipt was created.', 'payment_id' => $paymentId];
        } catch (DomainException $e) {
            $this->safeRollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->safeRollback();
            error_log('[BankReconciliationService::resolveSuspenseToExistingPayment] ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The existing payment could not be linked.'];
        }
    }

    public function resolveSuspenseToStudentCredit(
        int $suspenseId,
        string $targetReference,
        string $reason,
        int $userId,
        string $userEmail
    ): array {
        $targetReference = trim($targetReference);
        $reason = trim($reason);
        if ($suspenseId <= 0 || $targetReference === '') {
            return ['status' => 'error', 'message' => 'Select a suspense item and an official consumer/challan reference for the child.'];
        }
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a resolution reason between 10 and 500 characters.'];
        }

        $this->conn->begin_transaction();
        try {
            $suspense = $this->lockPendingSuspense($suspenseId, $userId);
            $match = $this->matchInvoice($targetReference);
            if (($match['ambiguous'] ?? false) === true) throw new DomainException('The child reference matches more than one invoice.');
            if (empty($match['invoice'])) throw new DomainException('No official invoice matches that consumer/challan reference.');
            $studentId = (int)$match['invoice']['student_id'];
            $sessionId = (int)$match['invoice']['session_id'];
            $sourceReference = 'BANK-CREDIT-' . $this->institutionId . '-' . $suspenseId;
            $sourceType = 'bank_suspense';
            $amount = (float)$suspense['amount'];
            $insert = $this->conn->prepare("INSERT INTO student_fee_credits
                (institution_id,session_id,student_id,emergency_receipt_id,source_type,source_id,source_reference,
                 original_amount,available_amount,status,allocation_state,allocation_message,created_by)
                VALUES (?,?,?,NULL,?,?,?,?,?,'open','pending',?,?)");
            if (!$insert) throw new RuntimeException('Unable to prepare the student credit.');
            $message = 'Bank suspense retained for future fee allocation. ' . $reason;
            $insert->bind_param('iiisisddsi', $this->institutionId, $sessionId, $studentId, $sourceType, $suspenseId, $sourceReference, $amount, $amount, $message, $userId);
            if (!$insert->execute() || $insert->affected_rows !== 1) {
                $error = $insert->error;
                $insert->close();
                throw new RuntimeException('Unable to create the student credit. ' . $error);
            }
            $creditId = (int)$this->conn->insert_id;
            $insert->close();

            $update = $this->conn->prepare("UPDATE fee_payment_suspense
                SET status='credited', resolution_type='student_credit', target_student_id=?, student_credit_id=?,
                    resolution_reason=?, resolved_by=?, resolved_at=NOW()
                WHERE id=? AND institution_id=? AND status='pending'");
            $update->bind_param('iisiii', $studentId, $creditId, $reason, $userId, $suspenseId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                $update->close();
                throw new RuntimeException('Unable to finalize the student-credit resolution.');
            }
            $update->close();
            $this->markSuspenseRowResolved($suspense, "Resolved as student credit #{$creditId}.");
            $this->recordBankAllocation((int)$suspense['bank_scroll_row_id'], 'student_credit', $amount, null, $creditId, $userId, 'Bank suspense retained as student credit');
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'BANK_SUSPENSE_CREDITED', "Converted suspense #{$suspenseId} to student credit #{$creditId} for student #{$studentId}. Reason: {$reason}")) {
                throw new RuntimeException('The suspense credit audit could not be recorded.');
            }
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'The bank amount is now an unapplied student credit.', 'student_credit_id' => $creditId];
        } catch (DomainException $e) {
            $this->safeRollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->safeRollback();
            error_log('[BankReconciliationService::resolveSuspenseToStudentCredit] ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The suspense item could not be converted to student credit.'];
        }
    }

    public function resolveSuspenseSplit(
        int $suspenseId,
        string $targetReference,
        string $ledgerPostingDate,
        string $reason,
        int $userId,
        string $userEmail,
        array $institution
    ): array {
        $targetReference=trim($targetReference); $reason=trim($reason);
        if($suspenseId<=0 || $targetReference==='') return ['status'=>'error','message'=>'Select a valid suspense item and target invoice.'];
        if(!$this->validDate($ledgerPostingDate)) return ['status'=>'error','message'=>'Select a valid ledger posting date.'];
        if(mb_strlen($reason)<10 || mb_strlen($reason)>500) return ['status'=>'error','message'=>'Enter a resolution reason between 10 and 500 characters.'];
        $this->conn->begin_transaction();
        try {
            $suspense=$this->lockPendingSuspense($suspenseId, $userId);
            $match=$this->matchInvoice($targetReference);
            if(($match['ambiguous']??false)===true || empty($match['invoice'])) throw new DomainException('No single invoice matches that consumer/challan reference.');
            $invoice=$match['invoice']; $invoiceId=(int)$invoice['id'];
            require_once __DIR__ . '/FeeCarryForwardService.php';
            $priorOpen = FeeCarryForwardService::priorOpen($this->conn, $this->institutionId, $invoice);
            $outstanding = round(FeeCarryForwardService::payableAmount($invoice, $priorOpen), 2);
            $bankAmount=round((float)$suspense['amount'],2);
            if($outstanding<=0.004) throw new DomainException('The selected invoice has no outstanding balance.');
            if($bankAmount<=$outstanding+0.004) throw new DomainException('This bank credit does not contain an excess amount and does not require splitting.');
            $creditAmount=round($bankAmount-$outstanding,2);
            $payment=$this->payments->recordPayment($invoiceId,$outstanding,'bank_transfer',$userId,$userEmail,$institution,$ledgerPostingDate,'Split bank suspense #'.$suspenseId.': '.$reason,false,'SUSPENSE-SPLIT-'.$this->institutionId.'-'.$suspenseId,null,[],[
                'outer_transaction'=>true,'idempotency_key'=>'BANK_SUSPENSE_SPLIT_'.$this->institutionId.'_'.$suspenseId,'external_reference'=>(string)$suspense['external_reference'],'verified_external_evidence'=>true,
            ]);
            $paymentId=($payment['status']??'')==='success'?(int)($payment['payment_id']??0):0;
            if($paymentId<=0) throw new DomainException((string)($payment['message']??'The invoice portion could not be posted.'));
            $studentId=(int)$invoice['student_id']; $sessionId=(int)$invoice['session_id'];
            $sourceType='bank_suspense'; $sourceReference='BANK-SPLIT-CREDIT-'.$this->institutionId.'-'.$suspenseId; $message='Excess from split bank credit. '.$reason;
            $insert=$this->conn->prepare("INSERT INTO student_fee_credits (institution_id,session_id,student_id,emergency_receipt_id,source_type,source_id,source_reference,original_amount,available_amount,status,allocation_state,allocation_message,created_by) VALUES (?,?,?,NULL,?,?,?,?,?,'open','pending',?,?)");
            $insert->bind_param('iiisisddsi',$this->institutionId,$sessionId,$studentId,$sourceType,$suspenseId,$sourceReference,$creditAmount,$creditAmount,$message,$userId);
            if(!$insert->execute()) throw new RuntimeException('Unable to create the excess student credit.');
            $creditId=(int)$this->conn->insert_id; $insert->close();
            $update=$this->conn->prepare("UPDATE fee_payment_suspense SET status='credited',resolution_type='split',target_invoice_id=?,target_student_id=?,student_credit_id=?,posted_payment_id=?,ledger_posting_date=?,resolution_reason=?,resolved_by=?,resolved_at=NOW() WHERE id=? AND institution_id=? AND status='pending'");
            $update->bind_param('iiiissiii',$invoiceId,$studentId,$creditId,$paymentId,$ledgerPostingDate,$reason,$userId,$suspenseId,$this->institutionId);
            if(!$update->execute() || $update->affected_rows!==1) throw new RuntimeException('Unable to finalize the split resolution.'); $update->close();
            $rowId=(int)$suspense['bank_scroll_row_id'];
            $rowUpdate=$this->conn->prepare("UPDATE fee_bank_scroll_rows SET matched_invoice_id=?,match_status='resolved',posted_payment_id=?,exception_reason=? WHERE id=? AND institution_id=? AND posted_payment_id IS NULL");
            $rowReason="Split: {$outstanding} posted to invoice; {$creditAmount} retained as student credit #{$creditId}.";
            $rowUpdate->bind_param('iisii',$invoiceId,$paymentId,$rowReason,$rowId,$this->institutionId);
            if(!$rowUpdate->execute() || $rowUpdate->affected_rows!==1) throw new RuntimeException('Unable to link the split bank row.'); $rowUpdate->close();
            $this->recordBankAllocation($rowId,'payment',$outstanding,$paymentId,null,$userId,'Invoice portion of split bank credit');
            $this->recordBankAllocation($rowId,'student_credit',$creditAmount,null,$creditId,$userId,'Excess portion of split bank credit');
            $claim=$this->conn->prepare("UPDATE fee_bank_deposit_claims SET posted_payment_id=?,resolved_by=?,resolved_at=NOW(),resolution_reason=? WHERE institution_id=? AND bank_scroll_row_id=? AND status='excess'");
            if($claim){$claim->bind_param('iisii',$paymentId,$userId,$reason,$this->institutionId,$rowId);$claim->execute();$claim->close();}
            $this->refreshBatch((int)$suspense['batch_id']);
            if(!logAdminAction($this->conn,$this->institutionId,$userEmail,'BANK_SUSPENSE_SPLIT',"Split suspense #{$suspenseId}: {$outstanding} to payment #{$paymentId}; {$creditAmount} to credit #{$creditId}. Reason: {$reason}")) throw new RuntimeException('The split audit could not be recorded.');
            $this->conn->commit();
            return ['status'=>'success','message'=>'Bank credit split successfully: invoice paid and excess retained as student credit.','payment_id'=>$paymentId,'student_credit_id'=>$creditId,'applied_amount'=>$outstanding,'credit_amount'=>$creditAmount];
        } catch(DomainException $e){$this->safeRollback();return ['status'=>'error','message'=>$e->getMessage()];}
        catch(Throwable $e){$this->safeRollback();error_log('[BankReconciliationService::resolveSuspenseSplit] '.$e->getMessage());return ['status'=>'error','message'=>'The bank credit could not be split.'];}
    }

    public function resolveSuspenseExternally(
        int $suspenseId,
        string $disposition,
        string $resolutionDate,
        string $method,
        string $reference,
        string $reason,
        int $userId,
        string $userEmail
    ): array {
        $disposition = trim($disposition);
        $method = trim($method);
        $reference = trim($reference);
        $reason = trim($reason);
        if (!in_array($disposition, ['refund', 'rejected'], true)) {
            return ['status' => 'error', 'message' => 'Select a valid external resolution.'];
        }
        if (!$this->validDate($resolutionDate) || $resolutionDate > $this->businessDate()) {
            return ['status' => 'error', 'message' => 'Resolution date must be a valid date that is not in the future.'];
        }
        if ($method === '' || mb_strlen($method) > 40 || $reference === '' || mb_strlen($reference) > 150) {
            return ['status' => 'error', 'message' => 'Enter the bank method/evidence and external resolution reference.'];
        }
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a resolution reason between 10 and 500 characters.'];
        }

        $this->conn->begin_transaction();
        try {
            $suspense = $this->lockPendingSuspense($suspenseId, $userId);
            $status = $disposition === 'refund' ? 'refunded' : 'rejected';
            $update = $this->conn->prepare("UPDATE fee_payment_suspense
                SET status=?, resolution_type=?, resolution_date=?, resolution_method=?, resolution_reference=?,
                    resolution_reason=?, resolved_by=?, resolved_at=NOW()
                WHERE id=? AND institution_id=? AND status='pending'");
            $update->bind_param('ssssssiii', $status, $disposition, $resolutionDate, $method, $reference, $reason, $userId, $suspenseId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                $update->close();
                throw new RuntimeException('Unable to finalize the external suspense resolution.');
            }
            $update->close();
            $label = $disposition === 'refund'
                ? 'External bank return recorded from evidence only; no ScholarAIMS ledger refund was created'
                : 'Rejected with bank confirmation';
            $this->markSuspenseRowResolved($suspense, "{$label}: {$reference}.");
            $action = $disposition === 'refund' ? 'BANK_SUSPENSE_REFUNDED' : 'BANK_SUSPENSE_REJECTED';
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, $action, "Resolved suspense #{$suspenseId} as {$disposition}; date {$resolutionDate}; method {$method}; reference {$reference}. Reason: {$reason}")) {
                throw new RuntimeException('The external suspense resolution audit could not be recorded.');
            }
            $this->conn->commit();
            return ['status' => 'success', 'message' => $disposition === 'refund'
                ? 'External bank-return evidence was recorded. No fee payment or accounting refund was created.'
                : 'The bank-confirmed rejection is recorded.'];
        } catch (DomainException $e) {
            $this->safeRollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->safeRollback();
            error_log('[BankReconciliationService::resolveSuspenseExternally] ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The external suspense resolution could not be recorded.'];
        }
    }

    public function exportExceptions(int $batchId, string $actorEmail): ?string
    {
        if (!$this->getBatch($batchId)) {
            return null;
        }
        $stmt = $this->conn->prepare(
            "SELECT `row_number`, reference_no, bank_transaction_id, paid_amount, paid_date, match_status, exception_reason
             FROM fee_bank_scroll_rows
             WHERE institution_id = ? AND batch_id = ? AND match_status IN ('unmatched','duplicate','invalid')
             ORDER BY `row_number`"
        );
        $stmt->bind_param('ii', $this->institutionId, $batchId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, ['Row Number', 'Reference Number', 'Bank Transaction ID', 'Paid Amount', 'Paid Date', 'Status', 'Exception Reason']);
        foreach ($rows as $row) {
            fputcsv($stream, [
                $row['row_number'],
                $this->safeCsvCell($row['reference_no']),
                $this->safeCsvCell($row['bank_transaction_id']),
                number_format((float)$row['paid_amount'], 2, '.', ''),
                $row['paid_date'] ?: '',
                strtoupper((string)$row['match_status']),
                $this->safeCsvCell($row['exception_reason']),
            ]);
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        logAdminAction($this->conn, $this->institutionId, $actorEmail, 'BANK_RECONCILIATION_EXPORTED', "Exported exceptions for bank statement batch #{$batchId}");
        return is_string($csv) ? $csv : null;
    }

    private function stageTransactions(
        array $rows,
        int $uploadedBy,
        string $actorEmail,
        ?string $bankName,
        ?string $statementDate,
        string $sourceName,
        string $sourceHash,
        string $batchKind = 'statement',
        ?string $openGroupKey = null,
        bool $useStatementDateForRows = true
    ): array {
        if ($rows === []) {
            return ['status' => 'error', 'message' => 'No transaction rows were found.'];
        }
        $bankName = mb_substr(trim((string)$bankName), 0, 100);
        $sourceName = mb_substr(trim($sourceName), 0, 255);

        if ($openGroupKey === null) {
            $duplicate = $this->conn->prepare('SELECT id FROM fee_bank_scroll_batches WHERE institution_id = ? AND source_sha256 = ? LIMIT 1');
            $duplicate->bind_param('is', $this->institutionId, $sourceHash);
            $duplicate->execute();
            $duplicateId = (int)($duplicate->get_result()->fetch_assoc()['id'] ?? 0);
            $duplicate->close();
            if ($duplicateId > 0) {
                return ['status' => 'error', 'message' => "These exact transactions already exist in batch #{$duplicateId}.", 'batch_id' => $duplicateId];
            }
        }

        try {
            $this->conn->begin_transaction();
            $batchSql = "INSERT INTO fee_bank_scroll_batches
                 (institution_id, uploaded_by, original_filename, source_sha256, bank_name, statement_date, batch_kind, open_group_key, status)
                 VALUES (?, ?, ?, ?, NULLIF(?, ''), ?, ?, ?, 'uploaded')";
            if ($openGroupKey !== null) {
                $batchSql .= ' ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)';
            }
            $batch = $this->conn->prepare($batchSql);
            $batch->bind_param('iissssss', $this->institutionId, $uploadedBy, $sourceName, $sourceHash, $bankName, $statementDate, $batchKind, $openGroupKey);
            if (!$batch->execute()) {
                throw new RuntimeException('The reconciliation batch could not be created.');
            }
            $batchId = (int)$this->conn->insert_id;
            $batch->close();

            $rowNumber = 0;
            if ($openGroupKey !== null) {
                $rowCounter = $this->conn->prepare('SELECT COALESCE(MAX(`row_number`),0) FROM fee_bank_scroll_rows WHERE institution_id=? AND batch_id=? FOR UPDATE');
                $rowCounter->bind_param('ii', $this->institutionId, $batchId);
                $rowCounter->execute();
                $rowNumber = (int)$rowCounter->get_result()->fetch_column();
                $rowCounter->close();
            }

            $insert = $this->conn->prepare(
                'INSERT INTO fee_bank_scroll_rows
                 (institution_id, batch_id, `row_number`, reference_no, paid_amount, paid_date, raw_payload,
                  reference_key, bank_transaction_id, bank_transaction_key, matched_invoice_id, matched_admission_form_voucher_id, match_status, exception_reason)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $transactionDuplicate = $this->conn->prepare(
                "SELECT batch_id FROM fee_bank_scroll_rows
                 WHERE institution_id = ? AND (reference_key = ? OR (reference_key IS NULL AND reference_no = ?)) AND paid_amount = ?
                   AND paid_date <=> ? LIMIT 1"
            );
            $idDuplicate = $this->conn->prepare('SELECT batch_id FROM fee_bank_scroll_rows WHERE institution_id=? AND bank_transaction_key=? LIMIT 1');
            $insertSuspense = $this->conn->prepare("INSERT INTO fee_payment_suspense
                (institution_id, bank_scroll_row_id, external_reference, amount, original_paid_date, created_by)
                VALUES (?, ?, ?, ?, ?, ?)");
            if (!$insertSuspense) throw new RuntimeException('Unable to prepare the bank suspense record.');

            $added = $eligible = $exceptions = 0;
            $lastRowId = 0;
            $seen = [];
            $periodControl = (new FinancePeriodService($this->conn, $this->institutionId))->getControl();
            $closedThrough = (string)($periodControl['closed_through_date'] ?? '');
            foreach ($rows as $row) {
                $added++;
                if (++$rowNumber > self::MAX_ROWS) {
                    throw new DomainException('A statement may contain at most ' . self::MAX_ROWS . ' transaction rows.');
                }
                $reference = mb_substr(trim((string)($row['reference'] ?? '')), 0, 100);
                $referenceKey = mb_substr(mb_strtolower((string)preg_replace('/[^A-Za-z0-9]/u', '', $reference)), 0, 100);
                $transactionId = mb_substr(trim((string)($row['transaction_id'] ?? '')), 0, 150);
                $bankIdentity = mb_strtolower((string)preg_replace('/[^A-Za-z0-9]/u', '', $bankName));
                $transactionIdentity = mb_strtolower((string)preg_replace('/\s+/u', '', $transactionId));
                $transactionKey = $transactionId === '' ? null : hash('sha256', $bankIdentity . '|' . $transactionIdentity);
                $amountText = trim((string)($row['amount'] ?? ''));
                $rawDate = trim((string)($row['date'] ?? ''));
                $rawPayload = json_encode($row['raw'] ?? $row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $rawPayload = is_string($rawPayload) ? $rawPayload : '[]';

                $status = 'unmatched';
                $reason = null;
                $invoiceId = null;
                $formVoucherId = null;
                $outstanding = null;
                $weakCollision = false;
                $amount = $this->parseAmount($amountText);
                $paidDate = $rawDate !== '' ? $this->parseDate($rawDate) : ($useStatementDateForRows ? $statementDate : null);

                if ($amount === null || $amount <= 0) {
                    $status = 'invalid';
                    $reason = 'Amount must be a positive number.';
                    $amount = 0.0;
                } elseif ($rawDate !== '' && $paidDate === null) {
                    $status = 'invalid';
                    $reason = 'Transaction date is invalid.';
                } elseif ($paidDate === null) {
                    $status = 'invalid';
                    $reason = 'Transaction date is required when no statement date is supplied.';
                }

                if ($status !== 'invalid' && $reference === '') {
                    $status = 'unmatched';
                    $reason = 'Bank credit has no consumer or challan reference and requires manual identification.';
                }

                if ($status !== 'invalid') {
                    $key = $transactionKey !== null
                        ? 'bank-id|' . $transactionKey
                        : ($referenceKey !== '' ? 'fallback|' . $referenceKey . '|' . number_format($amount, 2, '.', '') . '|' . $paidDate : null);
                    if ($key !== null && isset($seen[$key])) {
                        if ($transactionKey === null) {
                            $status = 'unmatched';
                            $weakCollision = true;
                            $reason = 'Possible duplicate: the bank supplied no transaction ID. This credit is held in suspense for review.';
                        } else {
                            $status = 'duplicate';
                            $reason = 'Duplicate transaction in this batch.';
                        }
                    } else {
                        if ($key !== null) $seen[$key] = true;
                        $priorBatch = 0;
                        if ($transactionKey !== null) {
                            $idDuplicate->bind_param('is', $this->institutionId, $transactionKey);
                            $idDuplicate->execute();
                            $priorBatch = (int)($idDuplicate->get_result()->fetch_assoc()['batch_id'] ?? 0);
                        } elseif ($referenceKey !== '') {
                            $transactionDuplicate->bind_param('issds', $this->institutionId, $referenceKey, $reference, $amount, $paidDate);
                            $transactionDuplicate->execute();
                            $priorBatch = (int)($transactionDuplicate->get_result()->fetch_assoc()['batch_id'] ?? 0);
                        }
                        if ($priorBatch > 0) {
                            if ($transactionKey === null) {
                                $status = 'unmatched';
                                $weakCollision = true;
                                $reason = "Possible duplicate of batch #{$priorBatch}: the bank supplied no transaction ID. This credit is held in suspense for review.";
                            } else {
                                $status = 'duplicate';
                                $reason = "This transaction already exists in batch #{$priorBatch}.";
                            }
                        }
                    }
                }

                if (!$weakCollision && !in_array($status, ['invalid', 'duplicate'], true) && $reference !== '') {
                    $match = $this->matchInvoice($reference);
                    if (($match['ambiguous'] ?? false) === true) {
                        $status = 'unmatched';
                        $reason = 'Reference matches more than one invoice and requires manual review.';
                    } elseif (empty($match['invoice'])) {
                        $formMatch = $this->matchAdmissionFormVoucher($reference);
                        if (($formMatch['ambiguous'] ?? false) === true) {
                            $status = 'unmatched';
                            $reason = 'Reference matches more than one admission form voucher and requires review.';
                        } elseif (empty($formMatch['voucher'])) {
                            $status = 'unmatched';
                            $reason = 'No matching invoice or admission form voucher was found.';
                        } else {
                            $form = $formMatch['voucher'];
                            $formVoucherId = (int)$form['id'];
                            $outstanding = round((float)$form['amount'] - (float)$form['paid_amount'], 2);
                            if ($outstanding <= 0 || (string)$form['status'] === 'paid') {
                                $status = 'unmatched';
                                $reason = 'Admission form voucher is already fully paid. The bank credit is held in suspense for review.';
                            } elseif (abs($amount - $outstanding) < 0.005) {
                                $status = 'matched';
                            } else {
                                $status = 'unmatched';
                                $reason = 'Admission form bank amount does not equal the outstanding form fee and requires review.';
                            }
                        }
                    } else {
                        $invoice = $match['invoice'];
                        $invoiceId = (int)$invoice['id'];
                        require_once __DIR__ . '/FeeCarryForwardService.php';
                        $priorOpen = FeeCarryForwardService::priorOpen($this->conn, $this->institutionId, $invoice);
                        $outstanding = FeeCarryForwardService::payableAmount($invoice, $priorOpen);
                        if ($outstanding <= 0 || (string)$invoice['status'] === 'paid') {
                            $status = 'unmatched';
                            $reason = "Invoice #{$invoiceId} is already fully paid. The bank credit is held in suspense for review.";
                        } elseif ($amount > $outstanding + 0.004) {
                            $status = 'unmatched';
                            $reason = 'Amount exceeds the invoice outstanding balance. The bank credit is held in suspense for review.';
                        } elseif (abs($amount - $outstanding) < 0.005) {
                            $status = 'matched';
                        } else {
                            $status = 'partial';
                            $reason = 'Partial payment; the remaining invoice balance will stay outstanding.';
                        }
                    }
                }

                if (in_array($status, ['matched', 'partial'], true)
                    && $closedThrough !== '' && $paidDate !== null && $paidDate <= $closedThrough) {
                    $status = 'unmatched';
                    $reason = "The bank date is inside the accounting period closed through {$closedThrough}. The credit is held in suspense until an authorized user selects an open ledger date.";
                }

                in_array($status, ['matched', 'partial'], true) ? $eligible++ : $exceptions++;
                $storedTransactionKey = $status === 'duplicate' ? null : $transactionKey;
                $insert->bind_param(
                    'iiisdsssssiiss',
                    $this->institutionId,
                    $batchId,
                    $rowNumber,
                    $reference,
                    $amount,
                    $paidDate,
                    $rawPayload,
                    $referenceKey,
                    $transactionId,
                    $storedTransactionKey,
                    $invoiceId,
                    $formVoucherId,
                    $status,
                    $reason
                );
                if (!$insert->execute()) {
                    throw new RuntimeException('A transaction row could not be staged.');
                }
                $rowId = (int)$this->conn->insert_id;
                $lastRowId = $rowId;
                if ($invoiceId !== null && !$weakCollision && !in_array($status, ['invalid', 'duplicate'], true)) {
                    $this->attachDepositClaimEvidence($rowId, $invoiceId, $referenceKey, (string)$paidDate, $amount, $outstanding);
                }
                if ($formVoucherId !== null && $status === 'matched') {
                    $this->attachAdmissionFormClaimEvidence($rowId, $formVoucherId, $referenceKey, $transactionId, (string)$paidDate, $amount);
                }
                if ($status === 'unmatched' && $amount > 0 && $paidDate !== null) {
                    $externalReference = $reference !== '' ? $reference : 'UNIDENTIFIED-BANK-ROW-' . $rowId;
                    $insertSuspense->bind_param('iisdsi', $this->institutionId, $rowId, $externalReference, $amount, $paidDate, $uploadedBy);
                    if (!$insertSuspense->execute()) {
                        throw new RuntimeException('An unmatched bank credit could not be placed in suspense.');
                    }
                }
            }
            $insert->close();
            $transactionDuplicate->close();
            $idDuplicate->close();
            $insertSuspense->close();

            $update = $this->conn->prepare(
                "UPDATE fee_bank_scroll_batches b SET
                    total_rows=(SELECT COUNT(*) FROM fee_bank_scroll_rows r WHERE r.institution_id=b.institution_id AND r.batch_id=b.id),
                    matched_rows=(SELECT COUNT(*) FROM fee_bank_scroll_rows r WHERE r.institution_id=b.institution_id AND r.batch_id=b.id AND r.match_status IN ('matched','partial')),
                    exception_rows=(SELECT COUNT(*) FROM fee_bank_scroll_rows r WHERE r.institution_id=b.institution_id AND r.batch_id=b.id AND r.match_status IN ('duplicate','unmatched','invalid')),
                    status='reviewed'
                 WHERE b.id = ? AND b.institution_id = ?"
            );
            $update->bind_param('ii', $batchId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                throw new RuntimeException('The reconciliation summary could not be finalized.');
            }
            $update->close();

            if (!logAdminAction($this->conn, $this->institutionId, $actorEmail, 'BANK_RECONCILIATION_UPLOADED', "Staged {$added} reconciliation row(s) in batch #{$batchId}")) {
                throw new RuntimeException('The required audit event could not be recorded.');
            }
            $this->conn->commit();
            return [
                'status' => 'success',
                'message' => ($batchKind === 'statement' ? 'Staged statement' : 'Added to daily batch') . " #{$batchId}: {$eligible} eligible row(s), {$exceptions} review item(s). No payment was posted yet.",
                'batch_id' => $batchId,
                'total_rows' => $added,
                'matched_rows' => $eligible,
                'exception_rows' => $exceptions,
                'row_id' => $lastRowId,
                'row_number' => $rowNumber,
            ];
        } catch (DomainException $e) {
            $this->safeRollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->safeRollback();
            error_log('[BankReconciliationService::stageTransactions] ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The transactions could not be processed. No payments were posted.'];
        }
    }

    private function matchInvoice(string $reference): array
    {
        $clean = ltrim(trim($reference), '#');
        $numeric = ctype_digit($clean) ? (int)$clean : -1;
        $stmt = $this->conn->prepare(
            "SELECT id, student_id, session_id, fee_assignment_id, installment_no, billing_period_key, billing_run_key,
                    total_amount, paid_amount, status
             FROM fee_invoices
             WHERE institution_id = ? AND status <> 'cancelled'
               AND (consumer_number = ? OR challan_sequence_no = ?)
             ORDER BY id LIMIT 3"
        );
        $stmt->bind_param('isi', $this->institutionId, $reference, $numeric);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return ['ambiguous' => count($rows) > 1, 'invoice' => count($rows) === 1 ? $rows[0] : null];
    }

    private function matchAdmissionFormVoucher(string $reference): array
    {
        $stmt = $this->conn->prepare("SELECT id,amount,paid_amount,status,session_id FROM admission_form_vouchers
            WHERE institution_id=? AND voucher_no=? AND status<>'cancelled' AND is_historical=0 ORDER BY id LIMIT 3");
        $stmt->bind_param('is', $this->institutionId, $reference);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return ['ambiguous' => count($rows) > 1, 'voucher' => count($rows) === 1 ? $rows[0] : null];
    }

    private function attachAdmissionFormClaimEvidence(int $rowId, int $voucherId, string $referenceKey, string $transactionId, string $paidDate, float $amount): void
    {
        $transactionReferenceKey = mb_substr(mb_strtolower((string)preg_replace('/[^A-Za-z0-9]/u', '', $transactionId)), 0, 100);
        $stmt = $this->conn->prepare("UPDATE admission_form_bank_claims SET bank_scroll_row_id=?
            WHERE institution_id=? AND voucher_id=? AND (reference_key=? OR (?<>'' AND reference_key=?)) AND claim_date=?
              AND ABS(claimed_amount-?)<0.005 AND status='pending' AND bank_scroll_row_id IS NULL
            ORDER BY id LIMIT 1");
        $stmt->bind_param('iiissssd', $rowId, $this->institutionId, $voucherId, $referenceKey, $transactionReferenceKey, $transactionReferenceKey, $paidDate, $amount);
        $stmt->execute();
        $stmt->close();
    }

    private function postAdmissionFormRow(array $row, int $batchId, int $userId, string $userEmail): array
    {
        $rowId = (int)$row['id'];
        $voucherId = (int)$row['matched_admission_form_voucher_id'];
        $note = "Verified bank reconciliation batch #{$batchId}, row #{$row['row_number']}";
        $service = new AdmissionFormVoucherService($this->conn, $this->institutionId, null, $this->timezone);
        $this->conn->begin_transaction();
        try {
            $result = $service->markPaid(
                $voucherId,
                $userEmail,
                'bank_transfer',
                $note,
                (string)$row['paid_date'],
                null,
                true,
                [
                    'outer_transaction' => true,
                    'payment_reference' => (string)($row['bank_transaction_id'] ?: $row['reference_no']),
                ]
            );
            if (($result['status'] ?? '') !== 'success') {
                throw new DomainException((string)($result['message'] ?? 'Admission form payment could not be posted.'));
            }
            $mark = $this->conn->prepare("UPDATE fee_bank_scroll_rows SET match_status='posted',exception_reason=NULL
                WHERE id=? AND batch_id=? AND institution_id=? AND matched_admission_form_voucher_id=? AND match_status='matched'");
            $mark->bind_param('iiii', $rowId, $batchId, $this->institutionId, $voucherId);
            if (!$mark->execute() || $mark->affected_rows !== 1) throw new RuntimeException('Unable to finalize the admission-form bank row.');
            $mark->close();
            $claim = $this->conn->prepare("UPDATE admission_form_bank_claims SET status='verified',resolved_by=?,resolved_at=NOW()
                WHERE institution_id=? AND voucher_id=? AND bank_scroll_row_id=? AND status='pending'");
            $claim->bind_param('iiii', $userId, $this->institutionId, $voucherId, $rowId);
            if (!$claim->execute()) throw new RuntimeException('Unable to finalize the admission-form bank claim.');
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'BANK_RECONCILIATION_POSTED', "Posted batch #$batchId row #$rowId as admission voucher #$voucherId.")) {
                throw new RuntimeException('Unable to record the admission payment.');
            }
            $claim->close();
            $this->conn->commit();
            return ['status' => 'success'];
        } catch (DomainException $e) {
            $this->safeRollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->safeRollback();
            error_log('[BankReconciliationService::postAdmissionFormRow] ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The admission-form bank payment could not be posted. No payment or evidence was committed.'];
        }
    }

    private function recoverPayment(string $reference, int $invoiceId, float $amount): int
    {
        $stmt = $this->conn->prepare(
            "SELECT MIN(id) AS id, SUM(amount) AS total FROM fee_payments
             WHERE institution_id = ? AND (transaction_ref = ? OR LEFT(transaction_ref,LENGTH(?)+1)=CONCAT(?,'#'))
               AND status = 'captured'"
        );
        $stmt->bind_param('isss', $this->institutionId, $reference, $reference, $reference);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $id = abs((float)($row['total'] ?? 0) - $amount) < 0.005 ? (int)($row['id'] ?? 0) : 0;
        $stmt->close();
        return $id;
    }



    private function attachDepositClaimEvidence(int $rowId, int $invoiceId, string $referenceKey, string $paidDate, float $bankAmount, float $invoiceOutstanding): void
    {
        $stmt = $this->conn->prepare("SELECT id,claimed_amount FROM fee_bank_deposit_claims
            WHERE institution_id=? AND invoice_id=? AND status='pending' AND bank_scroll_row_id IS NULL
              AND reference_key=? ORDER BY id DESC LIMIT 2 FOR UPDATE");
        if (!$stmt) return; // Upgrade migration may not have run yet; statement staging remains available.
        $stmt->bind_param('iis', $this->institutionId, $invoiceId, $referenceKey);
        if (!$stmt->execute()) { $stmt->close(); return; }
        $matches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if ($matches === []) {
            $stmt=$this->conn->prepare("SELECT id,claimed_amount FROM fee_bank_deposit_claims WHERE institution_id=? AND invoice_id=? AND status='pending' AND bank_scroll_row_id IS NULL AND claim_date=? ORDER BY id DESC LIMIT 2 FOR UPDATE");
            if(!$stmt)return;
            $stmt->bind_param('iis',$this->institutionId,$invoiceId,$paidDate);$stmt->execute();$matches=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
        }
        if (count($matches) !== 1) return;
        $claim=$matches[0];
        // Reconciliation status follows real invoice debt. The presented slip amount
        // remains separately visible as claimed_amount for evidence comparison.
        $difference = round($bankAmount - $invoiceOutstanding, 2);
        $status = $difference > 0.004 ? 'excess' : ($difference < -0.004 ? 'short' : 'pending');
        $update = $this->conn->prepare('UPDATE fee_bank_deposit_claims SET bank_scroll_row_id=?,verified_amount=?,difference_amount=?,status=? WHERE id=? AND institution_id=? AND bank_scroll_row_id IS NULL');
        $claimId = (int)$claim['id'];
        $update->bind_param('iddsii', $rowId, $bankAmount, $difference, $status, $claimId, $this->institutionId);
        $update->execute();
        $update->close();
    }

    private function finalizeDepositClaim(int $rowId, int $paymentId, float $bankAmount, int $actorId): void
    {
        $stmt = $this->conn->prepare("UPDATE fee_bank_deposit_claims c
            JOIN fee_invoices i ON i.id=c.invoice_id AND i.institution_id=c.institution_id
            SET c.status=CASE WHEN i.status='paid' THEN 'verified' ELSE 'short' END,
                c.verified_amount=?,c.posted_payment_id=?,c.resolved_by=?,c.resolved_at=NOW()
            WHERE c.institution_id=? AND c.bank_scroll_row_id=? AND c.status IN ('pending','short')");
        if (!$stmt) return;
        $stmt->bind_param('diiii', $bankAmount, $paymentId, $actorId, $this->institutionId, $rowId);
        $stmt->execute();
        $stmt->close();
    }

    private function recordBankAllocation(int $rowId, string $type, float $amount, ?int $paymentId, ?int $creditId, int $actorId, string $notes): void
    {
        $stmt=$this->conn->prepare("INSERT INTO fee_bank_scroll_allocations (institution_id,bank_scroll_row_id,allocation_type,amount,payment_id,student_credit_id,notes,created_by) VALUES (?,?,?,?,NULLIF(?,0),NULLIF(?,0),?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount),notes=VALUES(notes)");
        if(!$stmt) throw new RuntimeException('Unable to prepare the bank allocation record.');
        $paymentId=(int)($paymentId??0); $creditId=(int)($creditId??0); $notes=mb_substr($notes,0,500);
        $stmt->bind_param('iisdiisi',$this->institutionId,$rowId,$type,$amount,$paymentId,$creditId,$notes,$actorId);
        if(!$stmt->execute()) {$error=$stmt->error;$stmt->close();throw new RuntimeException('Unable to record the bank allocation. '.$error);} $stmt->close();
    }

    private function refreshBatch(int $batchId): void
    {
        $stats = $this->conn->prepare(
            "SELECT
                COUNT(*) AS total_rows,
                SUM(match_status = 'posted') AS posted_rows,
                SUM(match_status = 'resolved') AS resolved_rows,
                SUM(match_status IN ('matched','partial')) AS eligible_rows,
                SUM(match_status IN ('duplicate','unmatched','invalid')) AS exception_rows
             FROM fee_bank_scroll_rows WHERE institution_id = ? AND batch_id = ?"
        );
        $stats->bind_param('ii', $this->institutionId, $batchId);
        $stats->execute();
        $row = $stats->get_result()->fetch_assoc() ?: [];
        $stats->close();
        $total = (int)($row['total_rows'] ?? 0);
        $posted = (int)($row['posted_rows'] ?? 0);
        $resolved = (int)($row['resolved_rows'] ?? 0);
        $eligible = (int)($row['eligible_rows'] ?? 0);
        $exceptions = (int)($row['exception_rows'] ?? 0);
        $batchState = $this->conn->prepare('SELECT batch_kind, closed_at FROM fee_bank_scroll_batches WHERE id=? AND institution_id=?');
        $batchState->bind_param('ii', $batchId, $this->institutionId);
        $batchState->execute();
        $batch = $batchState->get_result()->fetch_assoc() ?: [];
        $batchState->close();
        $isOpenDaily = ($batch['batch_kind'] ?? '') === 'manual_daily' && empty($batch['closed_at']);
        $status = !$isOpenDaily && $eligible === 0 && $posted > 0 ? 'posted' : 'reviewed';
        $update = $this->conn->prepare(
            'UPDATE fee_bank_scroll_batches SET total_rows=?, posted_rows = ?, resolved_rows = ?, matched_rows = ?, exception_rows = ?, status = ? WHERE id = ? AND institution_id = ?'
        );
        $update->bind_param('iiiiisii', $total, $posted, $resolved, $eligible, $exceptions, $status, $batchId, $this->institutionId);
        $update->execute();
        $update->close();
    }

    private function rowSelectSql(): string
    {
        return "SELECT r.*, sp.id AS suspense_id, sp.status AS suspense_status,
                       p.recorded_by, (p.status='captured' AND p.transaction_ref LIKE 'BANKSCROLL-%'
                         AND NOT EXISTS (SELECT 1 FROM fee_bank_deposit_claims c WHERE c.institution_id=r.institution_id AND c.bank_scroll_row_id=r.id)) AS direct_payment,
                       sp.ledger_posting_date AS suspense_posting_date,
                       sp.resolution_type AS suspense_resolution_type,
                       sp.resolution_date AS suspense_resolution_date,
                       sp.resolution_method AS suspense_resolution_method,
                       sp.resolution_reference AS suspense_resolution_reference,
                       sp.student_credit_id AS suspense_student_credit_id,
                       i.title AS invoice_title, i.total_amount AS invoice_total,
                       i.paid_amount AS invoice_paid, i.status AS invoice_status,
                       s.name AS student_name, s.roll_no AS student_roll_no, s.class_name AS student_class
                FROM fee_bank_scroll_rows r
                LEFT JOIN fee_payments p ON p.id=r.posted_payment_id AND p.institution_id=r.institution_id
                LEFT JOIN fee_payment_suspense sp ON sp.bank_scroll_row_id = r.id AND sp.institution_id = r.institution_id
                LEFT JOIN fee_invoices i ON i.id = r.matched_invoice_id AND i.institution_id = r.institution_id
                LEFT JOIN students s ON s.id = i.student_id AND s.institution_id = r.institution_id
                WHERE r.institution_id = ? AND r.batch_id = ?";
    }

    private function lockPendingSuspense(int $suspenseId, int $actor): array
    {
        $stmt = $this->conn->prepare("SELECT sp.*, r.batch_id, r.reference_no, r.matched_invoice_id
            FROM fee_payment_suspense sp
            JOIN fee_bank_scroll_rows r ON r.id=sp.bank_scroll_row_id AND r.institution_id=sp.institution_id
            WHERE sp.id=? AND sp.institution_id=? FOR UPDATE");
        if (!$stmt) throw new RuntimeException('Unable to prepare the suspense resolution.');
        $stmt->bind_param('ii', $suspenseId, $this->institutionId);
        $stmt->execute();
        $suspense = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$suspense) throw new DomainException('Suspense item not found or access denied.');
        if ((string)$suspense['status'] !== 'pending') throw new DomainException('This suspense item has already been resolved.');
        $batch = $this->getBatch((int)$suspense['batch_id']);
        if (!$batch) throw new DomainException('Statement not found.');
        if ($error = $this->postingRestriction($batch, $actor)) throw new DomainException($error);
        return $suspense;
    }

    private function markSuspenseRowResolved(array $suspense, string $message): void
    {
        $rowId = (int)$suspense['bank_scroll_row_id'];
        $stmt = $this->conn->prepare("UPDATE fee_bank_scroll_rows
            SET match_status='resolved', exception_reason=?
            WHERE id=? AND institution_id=? AND posted_payment_id IS NULL");
        if (!$stmt) throw new RuntimeException('Unable to prepare the bank-row resolution.');
        $stmt->bind_param('sii', $message, $rowId, $this->institutionId);
        if (!$stmt->execute() || $stmt->affected_rows !== 1) {
            $stmt->close();
            throw new RuntimeException('Unable to mark the bank row resolved.');
        }
        $stmt->close();
        $this->refreshBatch((int)$suspense['batch_id']);
    }

    private function businessDate(): string
    {
        return (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
    }

    private function mapHeaders(array $headers): array
    {
        $reference = $amount = $date = $transaction = null;
        foreach ($headers as $index => $header) {
            $normalized = strtolower((string)preg_replace('/[^a-zA-Z0-9]/', '', (string)$header));
            if ($reference === null && in_array($normalized, ['consumernumber', 'consumerno', 'challanno', 'challannumber', 'referenceno', 'reference', 'voucherno', 'billreference', 'refno', 'ref', 'invoiceid', 'challan', 'challansequence', 'challanseq'], true)) {
                $reference = $index;
            } elseif ($amount === null && in_array($normalized, ['amount', 'paidamount', 'transamount', 'receivedamount', 'paymentamount', 'depositamount', 'totalamount', 'netamount', 'paid'], true)) {
                $amount = $index;
            } elseif ($date === null && in_array($normalized, ['date', 'paiddate', 'transactiondate', 'valuedate', 'paymentdate', 'depositdate', 'txndate'], true)) {
                $date = $index;
            } elseif ($transaction === null && in_array($normalized, ['transactionid', 'transactionno', 'transactionnumber', 'banktransactionid', 'providertransactionid', 'rrn', 'stan', 'traceid', 'txnid'], true)) {
                $transaction = $index;
            }
        }
        return [$reference, $amount, $date, $transaction];
    }

    private function parseAmount(string $value): ?float
    {
        $clean = preg_replace('/(?:PKR|Rs\.?|[,\s$])/i', '', $value);
        return is_string($clean) && is_numeric($clean) ? round((float)$clean, 2) : null;
    }

    private function parseDate(string $value): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'Y/m/d'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $this->timezone);
            if ($date && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }
        return null;
    }

    private function validDate(?string $value): bool
    {
        return $value !== null && $this->parseDate($value) === $value;
    }

    private function safeCsvCell(mixed $value): string
    {
        $text = (string)$value;
        return preg_match('/^[=+\-@\t\r]/', $text) ? "'{$text}" : $text;
    }

    private function safeRollback(): void
    {
        try {
            $this->conn->rollback();
        } catch (Throwable) {
        }
    }
}
