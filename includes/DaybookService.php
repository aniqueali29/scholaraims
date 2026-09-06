<?php
/**
 * ScholarAIMS - Accounting Daybook Service
 *
 * Posts balanced accounting vouchers and summarizes cash/bank movement per
 * institution without hard-coded account names or voucher prefixes.
 */

class DaybookService {
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    public function saveAccount(array $data): array {
        $accountId = (int)($data['account_id'] ?? 0);
        $code = strtoupper(trim((string)($data['account_code'] ?? '')));
        $name = trim((string)($data['account_name'] ?? ''));
        $type = (string)($data['account_type'] ?? 'asset');
        $normal = (string)($data['normal_balance'] ?? ($type === 'income' || $type === 'liability' || $type === 'equity' ? 'credit' : 'debit'));
        $opening = (float)($data['opening_balance'] ?? 0);
        $isCash = !empty($data['is_cash_account']) ? 1 : 0;
        $isBank = !empty($data['is_bank_account']) ? 1 : 0;

        if ($isCash && $isBank) {
            return ['success' => false, 'message' => 'An account cannot be both cash and bank.'];
        }

        if ($code === '' || $name === '') {
            return ['success' => false, 'message' => 'Account code and name are required.'];
        }
        if (!in_array($type, ['asset', 'liability', 'equity', 'income', 'expense'], true)) {
            return ['success' => false, 'message' => 'Invalid account type.'];
        }
        if (!in_array($normal, ['debit', 'credit'], true)) {
            return ['success' => false, 'message' => 'Invalid normal balance.'];
        }

        $existing = $accountId > 0 ? $this->getAccountById($accountId) : $this->getAccountByCode($code);
        if ($accountId > 0 && !$existing) {
            return ['success' => false, 'message' => 'Account not found or access denied.'];
        }
        if ($existing && (int)$existing['id'] !== $accountId && $this->getAccountByCode($code)) {
            return ['success' => false, 'message' => 'Account code already exists.'];
        }
        if ($existing && $accountId > 0 && strtoupper((string)$existing['account_code']) !== $code) {
            return ['success' => false, 'message' => 'Account code cannot be changed after creation.'];
        }
        if ($existing && $this->accountHasEntries((int)$existing['id'])) {
            $classificationChanged = (int)$existing['is_cash_account'] !== $isCash
                || (int)$existing['is_bank_account'] !== $isBank
                || abs((float)$existing['opening_balance'] - $opening) > 0.005;
            if ($classificationChanged) {
                return ['success' => false, 'message' => 'Posted ledger accounts cannot change opening balance or cash/bank classification.'];
            }
        }

        if ($accountId > 0) {
            $stmt = $this->conn->prepare("
            UPDATE accounting_accounts
            SET account_name = ?, account_type = ?, normal_balance = ?, opening_balance = ?, is_cash_account = ?, is_bank_account = ?, is_active = 1
            WHERE id = ? AND institution_id = ? AND account_code = ?
        ");
            $stmt->bind_param('sssdiiiis', $name, $type, $normal, $opening, $isCash, $isBank, $accountId, $this->institutionId, $code);
        } else {
            $stmt = $this->conn->prepare("
            INSERT INTO accounting_accounts
                (institution_id, account_code, account_name, account_type, normal_balance, opening_balance, is_cash_account, is_bank_account)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                account_name = VALUES(account_name),
                account_type = VALUES(account_type),
                normal_balance = VALUES(normal_balance),
                opening_balance = VALUES(opening_balance),
                is_cash_account = VALUES(is_cash_account),
                is_bank_account = VALUES(is_bank_account),
                is_active = 1
        ");
            $stmt->bind_param('issssdii', $this->institutionId, $code, $name, $type, $normal, $opening, $isCash, $isBank);
        }
        $ok = $stmt->execute();
        $id = $accountId > 0 ? $accountId : (int)($this->conn->insert_id ?: $this->getAccountId($code));
        $err = $stmt->error;
        $stmt->close();

        return $ok ? ['success' => true, 'id' => $id] : ['success' => false, 'message' => $err];
    }

    public function saveVoucherType(array $data): array {
        $voucherTypeId = (int)($data['voucher_type_id'] ?? 0);
        $typeCode = strtoupper(trim((string)($data['type_code'] ?? '')));
        $label = trim((string)($data['label'] ?? $typeCode));
        $prefix = strtoupper(trim((string)($data['prefix'] ?? $typeCode)));
        $cashbook = !empty($data['affects_cashbook']) ? 1 : 0;
        $bankbook = !empty($data['affects_bankbook']) ? 1 : 0;

        if ($cashbook && $bankbook) {
            return ['success' => false, 'message' => 'A voucher type cannot affect both cashbook and bankbook.'];
        }

        if ($typeCode === '' || $label === '' || $prefix === '') {
            return ['success' => false, 'message' => 'Voucher type, label, and prefix are required.'];
        }

        $existing = $voucherTypeId > 0 ? $this->getVoucherTypeById($voucherTypeId) : $this->getVoucherTypeByCode($typeCode);
        if ($voucherTypeId > 0 && !$existing) {
            return ['success' => false, 'message' => 'Voucher type not found or access denied.'];
        }
        if ($existing && (int)$existing['id'] !== $voucherTypeId && $this->getVoucherTypeByCode($typeCode)) {
            return ['success' => false, 'message' => 'Voucher type code already exists.'];
        }
        if ($existing && $voucherTypeId > 0 && strtoupper((string)$existing['type_code']) !== $typeCode) {
            return ['success' => false, 'message' => 'Voucher type code cannot be changed after creation.'];
        }
        if ($existing && $this->voucherTypeHasVouchers((int)$existing['id'])) {
            $bookFlagsChanged = (int)$existing['affects_cashbook'] !== $cashbook
                || (int)$existing['affects_bankbook'] !== $bankbook;
            if ($bookFlagsChanged) {
                return ['success' => false, 'message' => 'Voucher types with posted vouchers cannot change cashbook or bankbook impact.'];
            }
        }

        if ($voucherTypeId > 0) {
            $stmt = $this->conn->prepare("
            UPDATE accounting_voucher_types
            SET label = ?, prefix = ?, affects_cashbook = ?, affects_bankbook = ?, is_active = 1
            WHERE id = ? AND institution_id = ? AND type_code = ?
        ");
            $stmt->bind_param('ssiiiis', $label, $prefix, $cashbook, $bankbook, $voucherTypeId, $this->institutionId, $typeCode);
        } else {
            $stmt = $this->conn->prepare("
            INSERT INTO accounting_voucher_types
                (institution_id, type_code, label, prefix, affects_cashbook, affects_bankbook)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                label = VALUES(label),
                prefix = VALUES(prefix),
                affects_cashbook = VALUES(affects_cashbook),
                affects_bankbook = VALUES(affects_bankbook),
                is_active = 1
        ");
            $stmt->bind_param('isssii', $this->institutionId, $typeCode, $label, $prefix, $cashbook, $bankbook);
        }
        $ok = $stmt->execute();
        $id = $voucherTypeId > 0 ? $voucherTypeId : (int)($this->conn->insert_id ?: $this->getVoucherTypeId($typeCode));
        $err = $stmt->error;
        $stmt->close();

        return $ok ? ['success' => true, 'id' => $id] : ['success' => false, 'message' => $err];
    }

    public function postVoucher(
        string $typeCode,
        string $date,
        array $entries,
        string $description = '',
        ?int $createdBy = null,
        ?string $sourceModule = null,
        ?int $sourceId = null
    ): array {
        $typeCode = strtoupper(trim($typeCode));
        $dateObj = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
            return ['success' => false, 'message' => 'Invalid voucher date.'];
        }
        if (count($entries) < 2) {
            return ['success' => false, 'message' => 'A voucher requires at least two ledger entries.'];
        }
        if (count($entries) > 100) {
            return ['success' => false, 'message' => 'A voucher cannot contain more than 100 ledger entries.'];
        }

        $debitTotal = 0.0;
        $creditTotal = 0.0;
        foreach ($entries as $entry) {
            $debitTotal += round((float)($entry['debit'] ?? 0), 2);
            $creditTotal += round((float)($entry['credit'] ?? 0), 2);
        }
        if (abs($debitTotal - $creditTotal) > 0.01 || $debitTotal <= 0) {
            return ['success' => false, 'message' => 'Voucher debit and credit totals must balance.'];
        }

        try {
            $this->conn->begin_transaction();

            // Atomic duplicate prevention check with FOR UPDATE lock if source is specified
            if ($sourceModule !== null && $sourceId !== null) {
                $checkStmt = $this->conn->prepare("
                    SELECT id, voucher_no FROM accounting_vouchers 
                    WHERE institution_id = ? AND source_module = ? AND source_id = ? AND status = 'posted'
                    LIMIT 1 FOR UPDATE
                ");
                $checkStmt->bind_param('isi', $this->institutionId, $sourceModule, $sourceId);
                $checkStmt->execute();
                $existing = $checkStmt->get_result()->fetch_assoc();
                $checkStmt->close();
                if ($existing) {
                    $this->conn->rollback();
                    return [
                        'success'        => false,
                        'already_posted' => true,
                        'voucher_id'     => (int)$existing['id'],
                        'voucher_no'     => $existing['voucher_no'],
                        'message'        => "A voucher ({$existing['voucher_no']}) has already been posted for {$sourceModule} #{$sourceId}."
                    ];
                }
            }

            $voucherType = $this->getVoucherType($typeCode, true);
            if (!$voucherType) {
                throw new RuntimeException('Voucher type is not configured for this institution.');
            }

            $accountIds = [];
            foreach ($entries as $entry) {
                $accountId = (int)($entry['account_id'] ?? 0);
                if ($accountId <= 0 || !$this->accountBelongsToInstitution($accountId)) {
                    throw new RuntimeException('Every ledger entry must use an institution account.');
                }
                $accountIds[] = $accountId;
            }

            $fiscalYear = $dateObj->format('Y');
            $seq = $this->nextVoucherSequence($typeCode, $fiscalYear);
            $voucherNo = $voucherType['prefix'] . '-' . $fiscalYear . '-' . str_pad((string)$seq, 5, '0', STR_PAD_LEFT);

            $stmt = $this->conn->prepare("
                INSERT INTO accounting_vouchers
                    (institution_id, voucher_type_id, voucher_no, voucher_date, fiscal_year, description, created_by, source_module, source_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $createdByValue = $createdBy ?: null;
            $stmt->bind_param('iissssisi', $this->institutionId, $voucherType['id'], $voucherNo, $date, $fiscalYear, $description, $createdByValue, $sourceModule, $sourceId);
            if (!$stmt->execute()) {
                $errCode = $this->conn->errno;
                $errMsg = $this->conn->error;
                $stmt->close();
                if ($errCode === 1062 && $sourceModule !== null && $sourceId !== null) {
                    $this->conn->rollback();
                    $dupLookup = $this->conn->prepare("
                        SELECT id, voucher_no FROM accounting_vouchers 
                        WHERE institution_id = ? AND source_module = ? AND source_id = ? 
                        LIMIT 1
                    ");
                    $dupLookup->bind_param('isi', $this->institutionId, $sourceModule, $sourceId);
                    $dupLookup->execute();
                    $dupRow = $dupLookup->get_result()->fetch_assoc();
                    $dupLookup->close();
                    if ($dupRow) {
                        return [
                            'success'        => false,
                            'already_posted' => true,
                            'voucher_id'     => (int)$dupRow['id'],
                            'voucher_no'     => $dupRow['voucher_no'],
                            'message'        => "A voucher ({$dupRow['voucher_no']}) has already been posted for {$sourceModule} #{$sourceId}."
                        ];
                    }
                }
                throw new RuntimeException("Failed to insert voucher: " . $errMsg);
            }
            $voucherId = (int)$this->conn->insert_id;
            $stmt->close();

            $stmt = $this->conn->prepare("
                INSERT INTO accounting_ledger_entries
                    (institution_id, voucher_id, account_id, entry_date, description, debit, credit)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($entries as $idx => $entry) {
                $accountId = $accountIds[$idx];
                $entryDescription = trim((string)($entry['description'] ?? $description));
                $debit = round((float)($entry['debit'] ?? 0), 2);
                $credit = round((float)($entry['credit'] ?? 0), 2);
                if (($debit <= 0 && $credit <= 0) || ($debit > 0 && $credit > 0)) {
                    throw new RuntimeException('Each ledger entry must contain either debit or credit.');
                }
                $stmt->bind_param('iiissdd', $this->institutionId, $voucherId, $accountId, $date, $entryDescription, $debit, $credit);
                $stmt->execute();
            }
            $stmt->close();

            $this->conn->commit();
            return ['success' => true, 'voucher_id' => $voucherId, 'voucher_no' => $voucherNo];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getDaybookSummary(string $date): array {
        $stmt = $this->conn->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN a.is_cash_account = 1 AND e.debit > 0 THEN e.debit ELSE 0 END), 0) AS cash_receipts,
                COALESCE(SUM(CASE WHEN a.is_cash_account = 1 AND e.credit > 0 THEN e.credit ELSE 0 END), 0) AS cash_payments,
                COALESCE(SUM(CASE WHEN a.is_bank_account = 1 AND e.debit > 0 THEN e.debit ELSE 0 END), 0) AS bank_receipts,
                COALESCE(SUM(CASE WHEN a.is_bank_account = 1 AND e.credit > 0 THEN e.credit ELSE 0 END), 0) AS bank_payments
            FROM accounting_ledger_entries e
            INNER JOIN accounting_accounts a ON a.id = e.account_id AND a.institution_id = e.institution_id
            INNER JOIN accounting_vouchers v ON v.id = e.voucher_id AND v.institution_id = e.institution_id
            WHERE e.institution_id = ? AND e.entry_date = ? AND v.status = 'posted'
        ");
        $stmt->bind_param('is', $this->institutionId, $date);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $opening = $this->getOpeningBalances($date);
        $cashReceipts = (float)($row['cash_receipts'] ?? 0);
        $cashPayments = (float)($row['cash_payments'] ?? 0);
        $bankReceipts = (float)($row['bank_receipts'] ?? 0);
        $bankPayments = (float)($row['bank_payments'] ?? 0);

        return [
            'cash_opening' => round($opening['cash'], 2),
            'cash_receipts' => round($cashReceipts, 2),
            'cash_payments' => round($cashPayments, 2),
            'cash_closing' => round($opening['cash'] + $cashReceipts - $cashPayments, 2),
            'bank_opening' => round($opening['bank'], 2),
            'bank_receipts' => round($bankReceipts, 2),
            'bank_payments' => round($bankPayments, 2),
            'bank_closing' => round($opening['bank'] + $bankReceipts - $bankPayments, 2),
        ];
    }

    private function getVoucherType(string $typeCode, bool $lock = false): ?array {
        $sql = "SELECT * FROM accounting_voucher_types WHERE institution_id = ? AND type_code = ? AND is_active = 1 LIMIT 1";
        if ($lock) {
            $sql .= " FOR UPDATE";
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('is', $this->institutionId, $typeCode);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    private function nextVoucherSequence(string $typeCode, string $fiscalYear): int {
        $stmt = $this->conn->prepare("INSERT IGNORE INTO accounting_voucher_sequences (institution_id, type_code, fiscal_year, next_seq) VALUES (?, ?, ?, 1)");
        $stmt->bind_param('iss', $this->institutionId, $typeCode, $fiscalYear);
        $stmt->execute();
        $stmt->close();

        $stmt = $this->conn->prepare("SELECT next_seq FROM accounting_voucher_sequences WHERE institution_id = ? AND type_code = ? AND fiscal_year = ? FOR UPDATE");
        $stmt->bind_param('iss', $this->institutionId, $typeCode, $fiscalYear);
        $stmt->execute();
        $seq = (int)($stmt->get_result()->fetch_assoc()['next_seq'] ?? 1);
        $stmt->close();

        $next = $seq + 1;
        $stmt = $this->conn->prepare("UPDATE accounting_voucher_sequences SET next_seq = ? WHERE institution_id = ? AND type_code = ? AND fiscal_year = ?");
        $stmt->bind_param('iiss', $next, $this->institutionId, $typeCode, $fiscalYear);
        $stmt->execute();
        $stmt->close();

        return $seq;
    }

    private function accountBelongsToInstitution(int $accountId): bool {
        $stmt = $this->conn->prepare("SELECT id FROM accounting_accounts WHERE id = ? AND institution_id = ? AND is_active = 1 LIMIT 1");
        $stmt->bind_param('ii', $accountId, $this->institutionId);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $exists;
    }

    private function getAccountById(int $accountId): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM accounting_accounts WHERE id = ? AND institution_id = ? LIMIT 1");
        $stmt->bind_param('ii', $accountId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    private function getAccountByCode(string $code): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM accounting_accounts WHERE institution_id = ? AND account_code = ? LIMIT 1");
        $stmt->bind_param('is', $this->institutionId, $code);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    private function accountHasEntries(int $accountId): bool {
        $stmt = $this->conn->prepare("SELECT id FROM accounting_ledger_entries WHERE institution_id = ? AND account_id = ? LIMIT 1");
        $stmt->bind_param('ii', $this->institutionId, $accountId);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $exists;
    }

    private function getAccountId(string $code): int {
        $stmt = $this->conn->prepare("SELECT id FROM accounting_accounts WHERE institution_id = ? AND account_code = ? LIMIT 1");
        $stmt->bind_param('is', $this->institutionId, $code);
        $stmt->execute();
        $id = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
        $stmt->close();
        return $id;
    }

    private function getVoucherTypeById(int $voucherTypeId): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM accounting_voucher_types WHERE id = ? AND institution_id = ? LIMIT 1");
        $stmt->bind_param('ii', $voucherTypeId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    private function getVoucherTypeByCode(string $typeCode): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM accounting_voucher_types WHERE institution_id = ? AND type_code = ? LIMIT 1");
        $stmt->bind_param('is', $this->institutionId, $typeCode);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    private function voucherTypeHasVouchers(int $voucherTypeId): bool {
        $stmt = $this->conn->prepare("SELECT id FROM accounting_vouchers WHERE institution_id = ? AND voucher_type_id = ? LIMIT 1");
        $stmt->bind_param('ii', $this->institutionId, $voucherTypeId);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $exists;
    }

    private function getVoucherTypeId(string $typeCode): int {
        $stmt = $this->conn->prepare("SELECT id FROM accounting_voucher_types WHERE institution_id = ? AND type_code = ? LIMIT 1");
        $stmt->bind_param('is', $this->institutionId, $typeCode);
        $stmt->execute();
        $id = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
        $stmt->close();
        return $id;
    }

    public function getOpeningBalances(?string $beforeDate = null): array {
        $stmt = $this->conn->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN is_cash_account = 1 THEN opening_balance ELSE 0 END), 0) AS cash_opening,
                COALESCE(SUM(CASE WHEN is_bank_account = 1 THEN opening_balance ELSE 0 END), 0) AS bank_opening
            FROM accounting_accounts
            WHERE institution_id = ? AND (? = '' OR DATE(created_at) <= ?)
        ");
        $dateScope = (string)($beforeDate ?? '');
        $stmt->bind_param('iss', $this->institutionId, $dateScope, $dateScope);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $cashOpening = (float)($row['cash_opening'] ?? 0);
        $bankOpening = (float)($row['bank_opening'] ?? 0);

        if ($beforeDate !== null && $beforeDate !== '') {
            $stmt = $this->conn->prepare("
                SELECT
                    COALESCE(SUM(CASE WHEN a.is_cash_account = 1 THEN (e.debit - e.credit) ELSE 0 END), 0) AS prior_cash_net,
                    COALESCE(SUM(CASE WHEN a.is_bank_account = 1 THEN (e.debit - e.credit) ELSE 0 END), 0) AS prior_bank_net
                FROM accounting_ledger_entries e
                INNER JOIN accounting_accounts a ON a.id = e.account_id AND a.institution_id = e.institution_id
                INNER JOIN accounting_vouchers v ON v.id = e.voucher_id AND v.institution_id = e.institution_id
                WHERE e.institution_id = ? AND e.entry_date < ? AND v.status = 'posted'
            ");
            $stmt->bind_param('is', $this->institutionId, $beforeDate);
            $stmt->execute();
            $priorRow = $stmt->get_result()->fetch_assoc() ?: [];
            $stmt->close();

            $cashOpening += (float)($priorRow['prior_cash_net'] ?? 0);
            $bankOpening += (float)($priorRow['prior_bank_net'] ?? 0);
        }

        return [
            'cash' => round($cashOpening, 2),
            'bank' => round($bankOpening, 2),
        ];
    }

    public function getAccounts(?string $accountType = null): array {
        $sql = "SELECT * FROM accounting_accounts WHERE institution_id = ? AND is_active = 1";
        $params = [$this->institutionId];
        $types = 'i';
        if ($accountType !== null && $accountType !== '') {
            $sql .= " AND account_type = ?";
            $params[] = $accountType;
            $types .= 's';
        }
        $sql .= " ORDER BY account_code ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res;
    }

    public function getVoucherTypes(): array {
        $stmt = $this->conn->prepare("SELECT * FROM accounting_voucher_types WHERE institution_id = ? AND is_active = 1 ORDER BY type_code ASC");
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res;
    }

    public function getRecentVouchers(int $limit = 50, ?string $date = null): array {
        $limit = max(1, min(200, $limit));
        $sql = "SELECT v.*, vt.label AS voucher_type_label, vt.prefix,
                       COALESCE(SUM(e.debit), 0) AS total_amount
                FROM accounting_vouchers v
                JOIN accounting_voucher_types vt ON vt.id = v.voucher_type_id AND vt.institution_id = v.institution_id
                LEFT JOIN accounting_ledger_entries e ON e.voucher_id = v.id AND e.institution_id = v.institution_id
                WHERE v.institution_id = ?";
        $params = [$this->institutionId];
        $types = 'i';
        if ($date !== null && $date !== '') {
            $sql .= " AND v.voucher_date = ?";
            $params[] = $date;
            $types .= 's';
        }
        $sql .= " GROUP BY v.id ORDER BY v.voucher_date DESC, v.id DESC LIMIT ?";
        $params[] = $limit;
        $types .= 'i';
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $vouchers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $vouchers;
    }

    public function getVoucherDetails(int $voucherId): ?array {
        $stmt = $this->conn->prepare("
            SELECT v.*, vt.label AS voucher_type_label, vt.prefix
            FROM accounting_vouchers v
            JOIN accounting_voucher_types vt ON vt.id = v.voucher_type_id AND vt.institution_id = v.institution_id
            WHERE v.id = ? AND v.institution_id = ?
            LIMIT 1
        ");
        $stmt->bind_param('ii', $voucherId, $this->institutionId);
        $stmt->execute();
        $voucher = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$voucher) return null;

        $stmt = $this->conn->prepare("
            SELECT e.*, a.account_code, a.account_name, a.account_type
            FROM accounting_ledger_entries e
            JOIN accounting_accounts a ON a.id = e.account_id AND a.institution_id = e.institution_id
            WHERE e.voucher_id = ? AND e.institution_id = ?
            ORDER BY e.id ASC
        ");
        $stmt->bind_param('ii', $voucherId, $this->institutionId);
        $stmt->execute();
        $voucher['entries'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $voucher;
    }

    public function ensureDefaultVoucherTypes(): void {
        $existing = $this->getVoucherTypes();
        if (!empty($existing)) {
            return;
        }
        $defaults = [
            ['type_code' => 'CRV', 'label' => 'Cash Receipt Voucher', 'prefix' => 'CRV', 'affects_cashbook' => 1, 'affects_bankbook' => 0],
            ['type_code' => 'CPV', 'label' => 'Cash Payment Voucher', 'prefix' => 'CPV', 'affects_cashbook' => 1, 'affects_bankbook' => 0],
            ['type_code' => 'BRV', 'label' => 'Bank Receipt Voucher', 'prefix' => 'BRV', 'affects_cashbook' => 0, 'affects_bankbook' => 1],
            ['type_code' => 'BPV', 'label' => 'Bank Payment Voucher', 'prefix' => 'BPV', 'affects_cashbook' => 0, 'affects_bankbook' => 1],
            ['type_code' => 'JV',  'label' => 'Journal Voucher',      'prefix' => 'JV',  'affects_cashbook' => 0, 'affects_bankbook' => 0],
        ];
        foreach ($defaults as $type) {
            $this->saveVoucherType($type);
        }
    }

    public function resolveSystemAccount(string $purpose): ?array {
        $purpose = strtolower(trim($purpose));

        // 1. Check explicit mapping table
        $stmt = $this->conn->prepare("
            SELECT a.* FROM accounting_accounts a
            JOIN accounting_account_mappings m ON m.account_id = a.id AND m.institution_id = a.institution_id
            WHERE m.institution_id = ? AND m.mapping_key = ? AND a.is_active = 1
            LIMIT 1
        ");
        $stmt->bind_param('is', $this->institutionId, $purpose);
        $stmt->execute();
        $mapped = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($mapped) {
            return $mapped;
        }

        // 2. Dynamic discovery fallback
        if (in_array($purpose, ['cash', 'fee_cash', 'payroll_cash'], true)) {
            $stmt = $this->conn->prepare("
                SELECT * FROM accounting_accounts 
                WHERE institution_id = ? AND is_cash_account = 1 AND is_active = 1 
                ORDER BY id ASC LIMIT 1
            ");
            $stmt->bind_param('i', $this->institutionId);
            $stmt->execute();
            $acc = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return $acc ?: null;
        }

        if (in_array($purpose, ['bank', 'fee_bank', 'payroll_bank'], true)) {
            $stmt = $this->conn->prepare("
                SELECT * FROM accounting_accounts 
                WHERE institution_id = ? AND is_bank_account = 1 AND is_active = 1 
                ORDER BY id ASC LIMIT 1
            ");
            $stmt->bind_param('i', $this->institutionId);
            $stmt->execute();
            $acc = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return $acc ?: null;
        }

        if (in_array($purpose, ['fee_income', 'income'], true)) {
            $stmt = $this->conn->prepare("
                SELECT * FROM accounting_accounts 
                WHERE institution_id = ? AND account_type = 'income' AND is_active = 1
                ORDER BY (account_code LIKE '%FEE%' OR account_name LIKE '%Fee%' OR account_name LIKE '%Tuition%') DESC, id ASC
                LIMIT 1
            ");
            $stmt->bind_param('i', $this->institutionId);
            $stmt->execute();
            $acc = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return $acc ?: null;
        }

        if (in_array($purpose, ['payroll_expense', 'payroll_expense', 'expense'], true)) {
            $stmt = $this->conn->prepare("
                SELECT * FROM accounting_accounts 
                WHERE institution_id = ? AND account_type = 'expense' AND is_active = 1
                ORDER BY (account_code LIKE '%SALARY%' OR account_name LIKE '%Salary%' OR account_code LIKE '%PAYROLL%' OR account_name LIKE '%Payroll%') DESC, id ASC
                LIMIT 1
            ");
            $stmt->bind_param('i', $this->institutionId);
            $stmt->execute();
            $acc = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return $acc ?: null;
        }

        return null;
    }

    private static function allowedMappingKeys(): array {
        return ['fee_cash', 'fee_bank', 'fee_income', 'fee_discount', 'payroll_cash', 'payroll_bank', 'payroll_expense', 'eobi_payable'];
    }

    public function saveAccountMapping(string $mappingKey, int $accountId): bool {
        $mappingKey = strtolower(trim($mappingKey));
        if (!in_array($mappingKey, self::allowedMappingKeys(), true)) {
            return false;
        }

        if ($accountId <= 0) {
            $stmt = $this->conn->prepare("DELETE FROM accounting_account_mappings WHERE institution_id = ? AND mapping_key = ?");
            if (!$stmt) return false;
            $stmt->bind_param('is', $this->institutionId, $mappingKey);
            $ok = $stmt->execute();
            $stmt->close();
            return $ok;
        }

        if (!$this->accountBelongsToInstitution($accountId)) {
            return false;
        }

        $stmt = $this->conn->prepare("
            INSERT INTO accounting_account_mappings (institution_id, mapping_key, account_id)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE account_id = VALUES(account_id)
        ");
        $stmt->bind_param('isi', $this->institutionId, $mappingKey, $accountId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function getAccountMappings(): array {
        $stmt = $this->conn->prepare("
            SELECT m.mapping_key, m.account_id, a.account_code, a.account_name, a.account_type
            FROM accounting_account_mappings m
            JOIN accounting_accounts a ON a.id = m.account_id AND a.institution_id = m.institution_id
            WHERE m.institution_id = ?
            ORDER BY m.mapping_key ASC
        ");
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res;
    }

    public function postFeeCollectionVoucher(int $paymentId, ?int $createdBy = null): array {
        if ($paymentId <= 0) {
            return ['success' => false, 'message' => 'Invalid payment ID for accounting voucher posting.'];
        }

        // 1. Duplicate prevention check
        $checkStmt = $this->conn->prepare("
            SELECT id, voucher_no FROM accounting_vouchers 
            WHERE institution_id = ? AND source_module = 'fee_payment' AND source_id = ? AND status = 'posted'
            LIMIT 1
        ");
        $checkStmt->bind_param('ii', $this->institutionId, $paymentId);
        $checkStmt->execute();
        $existing = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();
        if ($existing) {
            return [
                'success'        => false,
                'already_posted' => true,
                'voucher_id'     => (int)$existing['id'],
                'voucher_no'     => $existing['voucher_no'],
                'message'        => "Accounting voucher {$existing['voucher_no']} has already been posted for fee payment #{$paymentId}."
            ];
        }

        // 2. Fetch payment and invoice details
        $stmt = $this->conn->prepare("
            SELECT p.*, i.title AS invoice_title, i.consumer_number, s.name AS student_name, s.roll_no AS student_roll_no
            FROM fee_payments p
            JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id
            LEFT JOIN students s ON s.id = p.student_id AND s.institution_id = p.institution_id
            WHERE p.id = ? AND p.institution_id = ?
            LIMIT 1
        ");
        $stmt->bind_param('ii', $paymentId, $this->institutionId);
        $stmt->execute();
        $payment = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$payment) {
            return ['success' => false, 'message' => "Fee payment #{$paymentId} not found for this institution."];
        }

        $amount = round((float)($payment['amount'] ?? 0), 2);
        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Payment amount must be greater than zero.'];
        }

        $paymentDate = date('Y-m-d');
        if (!empty($payment['payment_date']) && $payment['payment_date'] !== '0000-00-00') {
            $parsedDate = DateTime::createFromFormat('Y-m-d', substr($payment['payment_date'], 0, 10));
            if ($parsedDate) {
                $paymentDate = $parsedDate->format('Y-m-d');
            }
        }
        $method = strtolower(trim((string)($payment['payment_method'] ?? 'cash')));
        $isBank = in_array($method, ['bank', 'online', 'cheque', 'bank_transfer'], true);

        // 3. Resolve accounts
        if ($isBank) {
            $debitAccount = $this->resolveSystemAccount('fee_bank') ?: $this->resolveSystemAccount('bank');
            $typeCode = 'BRV';
            if (!$debitAccount) {
                return [
                    'success'       => false,
                    'setup_missing' => true,
                    'message'       => 'Bank account not configured. Please add a bank account in Chart of Accounts.'
                ];
            }
        } else {
            $debitAccount = $this->resolveSystemAccount('fee_cash') ?: $this->resolveSystemAccount('cash');
            $typeCode = 'CRV';
            if (!$debitAccount) {
                return [
                    'success'       => false,
                    'setup_missing' => true,
                    'message'       => 'Cash account not configured. Please add a cash account in Chart of Accounts.'
                ];
            }
        }

        $creditAccount = $this->resolveSystemAccount('fee_income');
        if (!$creditAccount) {
            return [
                'success'       => false,
                'setup_missing' => true,
                'message'       => 'Fee income account not configured. Please add an income account in Chart of Accounts.'
            ];
        }

        // 4. Ensure voucher types exist
        $this->ensureDefaultVoucherTypes();

        // 5. Construct double-entry entries
        $studentLabel = trim(($payment['student_name'] ?? '') . ' ' . (!empty($payment['student_roll_no']) ? '(' . $payment['student_roll_no'] . ')' : ''));
        $narration = "Fee payment receipt (" . ucfirst($method) . ") for Invoice #{$payment['invoice_id']}" . ($studentLabel ? " - {$studentLabel}" : '');

        $entries = [
            [
                'account_id'  => (int)$debitAccount['id'],
                'debit'       => $amount,
                'credit'      => 0.00,
                'description' => "Fee collection (" . ucfirst($method) . ") - Inv #{$payment['invoice_id']}"
            ],
            [
                'account_id'  => (int)$creditAccount['id'],
                'debit'       => 0.00,
                'credit'      => $amount,
                'description' => "Fee revenue: " . ($payment['invoice_title'] ?: "Inv #{$payment['invoice_id']}")
            ]
        ];

        return $this->postVoucher($typeCode, $paymentDate, $entries, $narration, $createdBy, 'fee_payment', $paymentId);
    }

    public function voidFeePaymentVoucher(int $paymentId, ?string $reason = null): array {
        if ($paymentId <= 0) {
            return ['success' => false, 'message' => 'Invalid payment ID for voucher reversal.'];
        }

        $stmt = $this->conn->prepare("
            SELECT id, voucher_no, status, description 
            FROM accounting_vouchers 
            WHERE institution_id = ? AND source_module = 'fee_payment' AND source_id = ?
            LIMIT 1
        ");
        $stmt->bind_param('ii', $this->institutionId, $paymentId);
        $stmt->execute();
        $voucher = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$voucher) {
            return [
                'success' => true,
                'action'  => 'none',
                'message' => 'No accounting voucher found for this payment.'
            ];
        }

        if ($voucher['status'] === 'void') {
            return [
                'success'        => true,
                'already_voided' => true,
                'voucher_id'     => (int)$voucher['id'],
                'voucher_no'     => $voucher['voucher_no'],
                'message'        => "Accounting voucher {$voucher['voucher_no']} is already marked as void."
            ];
        }

        $auditNote = $reason ? " [VOIDED: " . trim($reason) . "]" : " [VOIDED]";
        $newDesc = trim(($voucher['description'] ?? '') . $auditNote);

        $upd = $this->conn->prepare("
            UPDATE accounting_vouchers 
            SET status = 'void', description = ?, updated_at = CURRENT_TIMESTAMP 
            WHERE id = ? AND institution_id = ?
        ");
        $vId = (int)$voucher['id'];
        $upd->bind_param('sii', $newDesc, $vId, $this->institutionId);
        $res = $upd->execute();
        $upd->close();

        if (!$res) {
            return [
                'success' => false,
                'message' => 'Failed to update voucher status to void.'
            ];
        }

        return [
            'success'    => true,
            'action'     => 'voided',
            'voucher_id' => $vId,
            'voucher_no' => $voucher['voucher_no'],
            'message'    => "Accounting voucher {$voucher['voucher_no']} marked as void."
        ];
    }

    public function postPayrollDisbursementVouchers(int $runId, ?int $createdBy = null): array {
        if ($runId <= 0) {
            return ['success' => false, 'message' => 'Invalid payroll run ID for accounting voucher posting.'];
        }

        // 1. Fetch payroll run
        $stmt = $this->conn->prepare("
            SELECT * FROM staff_payroll_runs 
            WHERE id = ? AND institution_id = ?
            LIMIT 1
        ");
        $stmt->bind_param('ii', $runId, $this->institutionId);
        $stmt->execute();
        $run = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$run) {
            return ['success' => false, 'message' => "Payroll run #{$runId} not found for this institution."];
        }

        // 2. Fetch summary grouped by disbursement mode
        $stmt = $this->conn->prepare("
            SELECT disbursement_mode, COUNT(*) as staff_count, SUM(net_salary) as total_net_salary
            FROM staff_payroll_items
            WHERE institution_id = ? AND payroll_run_id = ?
            GROUP BY disbursement_mode
        ");
        $stmt->bind_param('ii', $this->institutionId, $runId);
        $stmt->execute();
        $modeRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (empty($modeRows)) {
            return ['success' => false, 'message' => 'No disbursement records found in this payroll run.'];
        }

        // 3. Resolve accounts
        $expenseAccount = $this->resolveSystemAccount('payroll_expense');
        if (!$expenseAccount) {
            return [
                'success'       => false,
                'setup_missing' => true,
                'message'       => 'Salary expense account not configured. Please add an expense account in Chart of Accounts.'
            ];
        }

        $cashAccount = $this->resolveSystemAccount('payroll_cash') ?: $this->resolveSystemAccount('cash');
        $bankAccount = $this->resolveSystemAccount('payroll_bank') ?: $this->resolveSystemAccount('bank');

        $this->ensureDefaultVoucherTypes();

        $cashNeeded = false;
        $bankNeeded = false;
        foreach ($modeRows as $row) {
            $m = trim((string)($row['disbursement_mode'] ?? 'Cash'));
            $net = round((float)($row['total_net_salary'] ?? 0), 2);
            if ($net <= 0) continue;
            if (strcasecmp($m, 'Cash') === 0) {
                $cashNeeded = true;
            } else {
                $bankNeeded = true;
            }
        }

        if ($cashNeeded && !$cashAccount) {
            return [
                'success'       => false,
                'setup_missing' => true,
                'message'       => 'Cash account not configured for payroll cash disbursements.'
            ];
        }

        if ($bankNeeded && !$bankAccount) {
            return [
                'success'       => false,
                'setup_missing' => true,
                'message'       => 'Bank account not configured for payroll bank disbursements.'
            ];
        }

        $postedVouchers = [];
        $payrollDate = date('Y-m-d');
        $monthLabel = ($run['payroll_month'] ?? '') . ' ' . ($run['payroll_year'] ?? '');

        try {
            foreach ($modeRows as $row) {
                $mode = trim((string)($row['disbursement_mode'] ?? 'Cash'));
                $netSalary = round((float)($row['total_net_salary'] ?? 0), 2);
                $staffCount = (int)($row['staff_count'] ?? 0);

                if ($netSalary <= 0) continue;

                $isCash = (strcasecmp($mode, 'Cash') === 0);
                $isCheque = (strcasecmp($mode, 'Cheque') === 0);
                if ($isCash) {
                    $sourceModule = 'payroll_run_cash';
                    $typeCode = 'CPV';
                } elseif ($isCheque) {
                    $sourceModule = 'payroll_run_cheque';
                    $typeCode = 'BPV';
                } else {
                    $sourceModule = 'payroll_run_bank';
                    $typeCode = 'BPV';
                }

                // Check duplicate
                $checkStmt = $this->conn->prepare("
                    SELECT id, voucher_no FROM accounting_vouchers 
                    WHERE institution_id = ? AND source_module = ? AND source_id = ? AND status = 'posted'
                    LIMIT 1
                ");
                $checkStmt->bind_param('isi', $this->institutionId, $sourceModule, $runId);
                $checkStmt->execute();
                $existing = $checkStmt->get_result()->fetch_assoc();
                $checkStmt->close();
                if ($existing) {
                    $postedVouchers[] = [
                        'mode'           => $mode,
                        'already_posted' => true,
                        'voucher_id'     => (int)$existing['id'],
                        'voucher_no'     => $existing['voucher_no']
                    ];
                    continue;
                }

                $creditAccount = $isCash ? $cashAccount : $bankAccount;

                $narration = "Staff payroll disbursement ({$mode}) for {$monthLabel} (Run #{$runId}, {$staffCount} staff)";
                $entries = [
                    [
                        'account_id'  => (int)$expenseAccount['id'],
                        'debit'       => $netSalary,
                        'credit'      => 0.00,
                        'description' => "Salary expense - {$monthLabel} ({$mode})"
                    ],
                    [
                        'account_id'  => (int)$creditAccount['id'],
                        'debit'       => 0.00,
                        'credit'      => $netSalary,
                        'description' => "Salary disbursement ({$mode}) - Run #{$runId}"
                    ]
                ];

                $res = $this->postVoucher($typeCode, $payrollDate, $entries, $narration, $createdBy, $sourceModule, $runId);
                if ($res['success']) {
                    $postedVouchers[] = [
                        'mode'           => $mode,
                        'voucher_id'     => $res['voucher_id'],
                        'voucher_no'     => $res['voucher_no'],
                        'created_in_run' => true
                    ];
                } else {
                    // Roll back any vouchers created in this invocation to ensure atomicity
                    foreach ($postedVouchers as $pv) {
                        if (!empty($pv['created_in_run']) && !empty($pv['voucher_id'])) {
                            $vId = (int)$pv['voucher_id'];
                            $delEntries = $this->conn->prepare("DELETE FROM accounting_ledger_entries WHERE voucher_id = ? AND institution_id = ?");
                            if ($delEntries) {
                                $delEntries->bind_param('ii', $vId, $this->institutionId);
                                $delEntries->execute();
                                $delEntries->close();
                            }
                            $delV = $this->conn->prepare("DELETE FROM accounting_vouchers WHERE id = ? AND institution_id = ?");
                            if ($delV) {
                                $delV->bind_param('ii', $vId, $this->institutionId);
                                $delV->execute();
                                $delV->close();
                            }
                        }
                    }
                    return [
                        'success'          => false,
                        'message'          => "Failed posting {$typeCode} voucher for {$mode}: " . ($res['message'] ?? 'Unknown error'),
                        'partial_vouchers' => []
                    ];
                }
            }
        } catch (Throwable $e) {
            foreach ($postedVouchers as $pv) {
                if (!empty($pv['created_in_run']) && !empty($pv['voucher_id'])) {
                    $vId = (int)$pv['voucher_id'];
                    $delEntries = $this->conn->prepare("DELETE FROM accounting_ledger_entries WHERE voucher_id = ? AND institution_id = ?");
                    if ($delEntries) {
                        $delEntries->bind_param('ii', $vId, $this->institutionId);
                        $delEntries->execute();
                        $delEntries->close();
                    }
                    $delV = $this->conn->prepare("DELETE FROM accounting_vouchers WHERE id = ? AND institution_id = ?");
                    if ($delV) {
                        $delV->bind_param('ii', $vId, $this->institutionId);
                        $delV->execute();
                        $delV->close();
                    }
                }
            }
            return [
                'success'          => false,
                'message'          => 'Exception during payroll voucher posting: ' . $e->getMessage(),
                'partial_vouchers' => []
            ];
        }

        return [
            'success'  => true,
            'vouchers' => $postedVouchers,
            'message'  => 'Posted ' . count($postedVouchers) . ' payroll disbursement voucher(s).'
        ];
    }
}


