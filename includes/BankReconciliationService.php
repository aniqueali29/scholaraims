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

final class BankReconciliationService
{
    private const MAX_UPLOAD_BYTES = 10485760;
    private const MAX_ROWS = 5000;
    private const STATUSES = ['matched', 'partial', 'duplicate', 'unmatched', 'invalid', 'posted'];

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
            [$referenceIndex, $amountIndex, $dateIndex] = $this->mapHeaders($headers);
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
        $date = trim((string)($entry['date'] ?? ''));
        $rows = [[
            'reference' => (string)($entry['reference'] ?? ''),
            'amount' => (string)($entry['amount'] ?? ''),
            'date' => $date,
            'raw' => $entry,
        ]];
        $hash = hash('sha256', (string)json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $this->stageTransactions($rows, $uploadedBy, $actorEmail, $bankName, $this->validDate($date) ? $date : null, 'Manual entry', $hash);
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
        [$referenceIndex, $amountIndex, $dateIndex] = $this->mapHeaders($parsed[0]);
        if ($referenceIndex !== null && $amountIndex !== null) {
            array_shift($parsed);
        } else {
            [$referenceIndex, $amountIndex, $dateIndex] = [0, 1, 2];
        }
        $rows = array_map(static fn(array $row): array => [
            'reference' => (string)($row[$referenceIndex] ?? ''),
            'amount' => (string)($row[$amountIndex] ?? ''),
            'date' => (string)($row[$dateIndex] ?? ''),
            'raw' => $row,
        ], $parsed);
        $statementDate = $this->validDate($statementDate) ? $statementDate : null;
        $hash = hash('sha256', (string)json_encode([$rows, $statementDate], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $this->stageTransactions($rows, $uploadedBy, $actorEmail, $bankName, $statementDate, 'Pasted statement', $hash);
    }

    public function listBatches(int $limit = 20, int $offset = 0): array
    {
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $count = $this->conn->prepare('SELECT COUNT(*) AS total FROM fee_bank_scroll_batches WHERE institution_id = ?');
        $count->bind_param('i', $this->institutionId);
        $count->execute();
        $total = (int)($count->get_result()->fetch_assoc()['total'] ?? 0);
        $count->close();

        $stmt = $this->conn->prepare(
            'SELECT b.*, u.username AS uploader_name, u.email AS uploader_email
             FROM fee_bank_scroll_batches b
             LEFT JOIN users u ON u.id = b.uploaded_by AND u.institution_id = b.institution_id
             WHERE b.institution_id = ? ORDER BY b.id DESC LIMIT ? OFFSET ?'
        );
        $stmt->bind_param('iii', $this->institutionId, $limit, $offset);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return ['total' => $total, 'limit' => $limit, 'offset' => $offset, 'batches' => $rows];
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

    public function post(int $batchId, array $rowIds, int $userId, string $userEmail, array $institution): array
    {
        if (!$this->getBatch($batchId)) {
            return ['status' => 'error', 'message' => 'Statement batch not found or access denied.'];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $rowIds), static fn(int $id): bool => $id > 0)));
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
        if (!$rows) {
            return ['status' => 'error', 'message' => 'No eligible unposted rows were found.'];
        }

        $posted = $failed = 0;
        $errors = [];
        foreach ($rows as $row) {
            $rowId = (int)$row['id'];
            $transactionRef = 'BANKSCROLL-' . $batchId . '-' . $rowId . '-' . substr(hash('sha256', (string)$row['reference_no']), 0, 12);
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
                $transactionRef
            );
            $paymentId = ($result['status'] ?? '') === 'success' ? (int)($result['payment_id'] ?? 0) : 0;
            if ($paymentId <= 0) {
                $paymentId = $this->recoverPayment($transactionRef, (int)$row['matched_invoice_id'], (float)$row['paid_amount']);
            }

            if ($paymentId > 0) {
                $mark = $this->conn->prepare(
                    "UPDATE fee_bank_scroll_rows SET match_status = 'posted', posted_payment_id = ?, exception_reason = NULL
                     WHERE id = ? AND batch_id = ? AND institution_id = ? AND posted_payment_id IS NULL"
                );
                $mark->bind_param('iiii', $paymentId, $rowId, $batchId, $this->institutionId);
                $mark->execute();
                $marked = $mark->affected_rows === 1;
                $mark->close();
                if ($marked || $this->rowHasPayment($rowId, $paymentId)) {
                    $posted++;
                    continue;
                }
            }

            $failed++;
            $safeMessage = mb_substr((string)($result['message'] ?? 'Payment could not be posted.'), 0, 255);
            $errors[] = "Row #{$row['row_number']}: {$safeMessage}";
            $failure = $this->conn->prepare('UPDATE fee_bank_scroll_rows SET exception_reason = ? WHERE id = ? AND batch_id = ? AND institution_id = ?');
            $failure->bind_param('siii', $safeMessage, $rowId, $batchId, $this->institutionId);
            $failure->execute();
            $failure->close();
        }

        $this->refreshBatch($batchId);
        logAdminAction($this->conn, $this->institutionId, $userEmail, 'BANK_RECONCILIATION_POSTED', "Posted {$posted} bank statement row(s) from batch #{$batchId}; {$failed} failed");
        return [
            'status' => $posted > 0 ? 'success' : 'error',
            'message' => "Reconciliation finished: {$posted} posted, {$failed} failed.",
            'posted_count' => $posted,
            'failed_count' => $failed,
            'errors' => array_slice($errors, 0, 20),
        ];
    }

    public function exportExceptions(int $batchId, string $actorEmail): ?string
    {
        if (!$this->getBatch($batchId)) {
            return null;
        }
        $stmt = $this->conn->prepare(
            "SELECT `row_number`, reference_no, paid_amount, paid_date, match_status, exception_reason
             FROM fee_bank_scroll_rows
             WHERE institution_id = ? AND batch_id = ? AND match_status IN ('unmatched','duplicate','invalid')
             ORDER BY `row_number`"
        );
        $stmt->bind_param('ii', $this->institutionId, $batchId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, ['Row Number', 'Reference Number', 'Paid Amount', 'Paid Date', 'Status', 'Exception Reason']);
        foreach ($rows as $row) {
            fputcsv($stream, [
                $row['row_number'],
                $this->safeCsvCell($row['reference_no']),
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
        string $sourceHash
    ): array {
        if ($rows === []) {
            return ['status' => 'error', 'message' => 'No transaction rows were found.'];
        }
        $bankName = mb_substr(trim((string)$bankName), 0, 100);
        $sourceName = mb_substr(trim($sourceName), 0, 255);

        $duplicate = $this->conn->prepare('SELECT id FROM fee_bank_scroll_batches WHERE institution_id = ? AND source_sha256 = ? LIMIT 1');
        $duplicate->bind_param('is', $this->institutionId, $sourceHash);
        $duplicate->execute();
        $duplicateId = (int)($duplicate->get_result()->fetch_assoc()['id'] ?? 0);
        $duplicate->close();
        if ($duplicateId > 0) {
            return ['status' => 'error', 'message' => "These exact transactions already exist in batch #{$duplicateId}.", 'batch_id' => $duplicateId];
        }

        try {
            $this->conn->begin_transaction();
            $batch = $this->conn->prepare(
                "INSERT INTO fee_bank_scroll_batches
                 (institution_id, uploaded_by, original_filename, source_sha256, bank_name, statement_date, status)
                 VALUES (?, ?, ?, ?, NULLIF(?, ''), ?, 'uploaded')"
            );
            $batch->bind_param('iissss', $this->institutionId, $uploadedBy, $sourceName, $sourceHash, $bankName, $statementDate);
            if (!$batch->execute()) {
                throw new RuntimeException('The reconciliation batch could not be created.');
            }
            $batchId = (int)$this->conn->insert_id;
            $batch->close();

            $insert = $this->conn->prepare(
                'INSERT INTO fee_bank_scroll_rows
                 (institution_id, batch_id, `row_number`, reference_no, paid_amount, paid_date, raw_payload,
                  matched_invoice_id, match_status, exception_reason)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $postedDuplicate = $this->conn->prepare(
                "SELECT batch_id FROM fee_bank_scroll_rows
                 WHERE institution_id = ? AND reference_no = ? AND paid_amount = ?
                   AND paid_date <=> ? AND match_status = 'posted' LIMIT 1"
            );

            $total = $eligible = $exceptions = 0;
            $seen = [];
            foreach ($rows as $row) {
                if (++$total > self::MAX_ROWS) {
                    throw new DomainException('A statement may contain at most ' . self::MAX_ROWS . ' transaction rows.');
                }
                $reference = mb_substr(trim((string)($row['reference'] ?? '')), 0, 100);
                $amountText = trim((string)($row['amount'] ?? ''));
                $rawDate = trim((string)($row['date'] ?? ''));
                $rawPayload = json_encode($row['raw'] ?? $row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $rawPayload = is_string($rawPayload) ? $rawPayload : '[]';

                $status = 'unmatched';
                $reason = null;
                $invoiceId = null;
                $amount = $this->parseAmount($amountText);
                $paidDate = $rawDate !== '' ? $this->parseDate($rawDate) : $statementDate;
                $paidDate ??= (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d');

                if ($reference === '') {
                    $status = 'invalid';
                    $reason = 'Missing consumer or challan reference number.';
                } elseif ($amount === null || $amount <= 0) {
                    $status = 'invalid';
                    $reason = 'Amount must be a positive number.';
                    $amount = 0.0;
                } elseif ($rawDate !== '' && $this->parseDate($rawDate) === null) {
                    $status = 'invalid';
                    $reason = 'Transaction date is invalid.';
                }

                if ($status !== 'invalid') {
                    $key = mb_strtolower($reference) . '|' . number_format($amount, 2, '.', '') . '|' . $paidDate;
                    if (isset($seen[$key])) {
                        $status = 'duplicate';
                        $reason = 'Duplicate transaction in this batch.';
                    } else {
                        $seen[$key] = true;
                        $postedDuplicate->bind_param('isds', $this->institutionId, $reference, $amount, $paidDate);
                        $postedDuplicate->execute();
                        $priorBatch = (int)($postedDuplicate->get_result()->fetch_assoc()['batch_id'] ?? 0);
                        if ($priorBatch > 0) {
                            $status = 'duplicate';
                            $reason = "This transaction was already posted from batch #{$priorBatch}.";
                        }
                    }
                }

                if (!in_array($status, ['invalid', 'duplicate'], true)) {
                    $match = $this->matchInvoice($reference);
                    if (($match['ambiguous'] ?? false) === true) {
                        $status = 'unmatched';
                        $reason = 'Reference matches more than one invoice and requires manual review.';
                    } elseif (empty($match['invoice'])) {
                        $status = 'unmatched';
                        $reason = 'No matching invoice was found.';
                    } else {
                        $invoice = $match['invoice'];
                        $invoiceId = (int)$invoice['id'];
                        require_once __DIR__ . '/FeeCarryForwardService.php';
                        $priorOpen = FeeCarryForwardService::priorOpen($this->conn, $this->institutionId, $invoice);
                        $outstanding = round((float)$invoice['total_amount'] - (float)$invoice['paid_amount']
                            + array_sum(array_column($priorOpen, 'balance_amount')), 2);
                        if ($outstanding <= 0 || (string)$invoice['status'] === 'paid') {
                            $status = 'duplicate';
                            $reason = "Invoice #{$invoiceId} is already fully paid.";
                        } elseif ($amount > $outstanding + 0.004) {
                            $status = 'invalid';
                            $reason = 'Amount exceeds the invoice outstanding balance.';
                        } elseif (abs($amount - $outstanding) < 0.005) {
                            $status = 'matched';
                        } else {
                            $status = 'partial';
                            $reason = 'Partial payment; the remaining invoice balance will stay outstanding.';
                        }
                    }
                }

                in_array($status, ['matched', 'partial'], true) ? $eligible++ : $exceptions++;
                $insert->bind_param(
                    'iiisdssiss',
                    $this->institutionId,
                    $batchId,
                    $total,
                    $reference,
                    $amount,
                    $paidDate,
                    $rawPayload,
                    $invoiceId,
                    $status,
                    $reason
                );
                if (!$insert->execute()) {
                    throw new RuntimeException('A transaction row could not be staged.');
                }
            }
            $insert->close();
            $postedDuplicate->close();

            $update = $this->conn->prepare(
                "UPDATE fee_bank_scroll_batches
                 SET total_rows = ?, matched_rows = ?, exception_rows = ?, status = 'reviewed'
                 WHERE id = ? AND institution_id = ?"
            );
            $update->bind_param('iiiii', $total, $eligible, $exceptions, $batchId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                throw new RuntimeException('The reconciliation summary could not be finalized.');
            }
            $update->close();

            if (!logAdminAction($this->conn, $this->institutionId, $actorEmail, 'BANK_RECONCILIATION_UPLOADED', "Staged reconciliation batch #{$batchId} with {$total} rows")) {
                throw new RuntimeException('The required audit event could not be recorded.');
            }
            $this->conn->commit();
            return [
                'status' => 'success',
                'message' => "Transactions staged: {$eligible} eligible row(s), {$exceptions} review item(s). No payment was posted yet.",
                'batch_id' => $batchId,
                'total_rows' => $total,
                'matched_rows' => $eligible,
                'exception_rows' => $exceptions,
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
               AND (consumer_number = ? OR id = ? OR challan_sequence_no = ?)
             ORDER BY id LIMIT 3"
        );
        $stmt->bind_param('isii', $this->institutionId, $reference, $numeric, $numeric);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return ['ambiguous' => count($rows) > 1, 'invoice' => count($rows) === 1 ? $rows[0] : null];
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

    private function rowHasPayment(int $rowId, int $paymentId): bool
    {
        $stmt = $this->conn->prepare('SELECT id FROM fee_bank_scroll_rows WHERE id = ? AND institution_id = ? AND posted_payment_id = ? LIMIT 1');
        $stmt->bind_param('iii', $rowId, $this->institutionId, $paymentId);
        $stmt->execute();
        $found = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $found;
    }

    private function refreshBatch(int $batchId): void
    {
        $stats = $this->conn->prepare(
            "SELECT
                SUM(match_status = 'posted') AS posted_rows,
                SUM(match_status IN ('matched','partial')) AS eligible_rows,
                SUM(match_status IN ('duplicate','unmatched','invalid')) AS exception_rows
             FROM fee_bank_scroll_rows WHERE institution_id = ? AND batch_id = ?"
        );
        $stats->bind_param('ii', $this->institutionId, $batchId);
        $stats->execute();
        $row = $stats->get_result()->fetch_assoc() ?: [];
        $stats->close();
        $posted = (int)($row['posted_rows'] ?? 0);
        $eligible = (int)($row['eligible_rows'] ?? 0);
        $exceptions = (int)($row['exception_rows'] ?? 0);
        $status = $eligible === 0 && $posted > 0 ? 'posted' : 'reviewed';
        $update = $this->conn->prepare(
            'UPDATE fee_bank_scroll_batches SET posted_rows = ?, matched_rows = ?, exception_rows = ?, status = ? WHERE id = ? AND institution_id = ?'
        );
        $update->bind_param('iiisii', $posted, $eligible, $exceptions, $status, $batchId, $this->institutionId);
        $update->execute();
        $update->close();
    }

    private function rowSelectSql(): string
    {
        return "SELECT r.*, i.title AS invoice_title, i.total_amount AS invoice_total,
                       i.paid_amount AS invoice_paid, i.status AS invoice_status,
                       s.name AS student_name, s.roll_no AS student_roll_no, s.class_name AS student_class
                FROM fee_bank_scroll_rows r
                LEFT JOIN fee_invoices i ON i.id = r.matched_invoice_id AND i.institution_id = r.institution_id
                LEFT JOIN students s ON s.id = i.student_id AND s.institution_id = r.institution_id
                WHERE r.institution_id = ? AND r.batch_id = ?";
    }

    private function mapHeaders(array $headers): array
    {
        $reference = $amount = $date = null;
        foreach ($headers as $index => $header) {
            $normalized = strtolower((string)preg_replace('/[^a-zA-Z0-9]/', '', (string)$header));
            if ($reference === null && in_array($normalized, ['consumernumber', 'consumerno', 'challanno', 'challannumber', 'referenceno', 'reference', 'voucherno', 'billreference', 'refno', 'ref', 'invoiceid', 'challan', 'challansequence', 'challanseq'], true)) {
                $reference = $index;
            } elseif ($amount === null && in_array($normalized, ['amount', 'paidamount', 'transamount', 'receivedamount', 'paymentamount', 'depositamount', 'totalamount', 'netamount', 'paid'], true)) {
                $amount = $index;
            } elseif ($date === null && in_array($normalized, ['date', 'paiddate', 'transactiondate', 'valuedate', 'paymentdate', 'depositdate', 'txndate'], true)) {
                $date = $index;
            }
        }
        return [$reference, $amount, $date];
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
