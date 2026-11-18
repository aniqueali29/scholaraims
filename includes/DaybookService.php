<?php
/**
 * ScholarAIMS - Accounting Daybook Service
 *
 * Posts balanced accounting vouchers and summarizes cash/bank movement per
 * institution without hard-coded account names or voucher prefixes.
 */

require_once __DIR__ . '/AuditEventService.php';
require_once __DIR__ . '/FinancePeriodService.php';

class DaybookService {
    private mysqli $conn;
    private int $institutionId;
    private int $actorUserId;
    private array $openingBalancesCache = [];
    private ?AuditEventWriterInterface $auditService = null;

    public function __construct(mysqli $conn, int $institutionId, int $actorUserId = 0, ?AuditEventWriterInterface $auditService = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->actorUserId = $actorUserId;
        $this->auditService = $auditService;
    }

    private function recordAudit(
        string $actionCode,
        string $targetType,
        int|string|null $targetId,
        string $summary,
        array $changes = [],
        array $metadata = [],
        ?int $actorUserId = null
    ): bool {
        $actorId = $actorUserId ?: $this->actorUserId;
        $event = [
            'institution_id' => $this->institutionId,
            'action_code' => $actionCode,
            'module' => 'finance',
            'target_type' => $targetType,
            'target_id' => $targetId,
            'summary' => $summary,
            'details' => $summary,
            'changes' => $changes,
            'metadata' => $metadata,
            'outcome' => 'success',
            'severity' => 'warning',
            'retention_class' => 'critical',
        ];
        if ($actorId > 0) {
            $event['actor_user_id'] = $actorId;
        } else {
            $event['system_identity'] = 'accounting-service';
        }
        return ($this->auditService ?: new AuditEventService($this->conn))->record($event);
    }

    public function getUnpostedVoucherIds(): array {
        $stmt = $this->conn->prepare("SELECT id FROM accounting_vouchers WHERE institution_id = ? AND status != 'posted'");
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $ids = [];
        while ($row = $res->fetch_row()) {
            $ids[] = (int)$row[0];
        }
        $stmt->close();
        return $ids;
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

        try {
            $this->conn->begin_transaction();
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
            if (!$stmt->execute()) {
                throw new RuntimeException($stmt->error ?: 'Unable to save accounting account.');
            }
            $id = $accountId > 0 ? $accountId : (int)($this->conn->insert_id ?: $this->getAccountId($code));
            $stmt->close();
            $after = [
                'account_name' => $name,
                'account_type' => $type,
                'normal_balance' => $normal,
                'opening_balance' => $opening,
                'is_cash_account' => $isCash,
                'is_bank_account' => $isBank,
            ];
            $before = $existing ? array_intersect_key($existing, $after) : null;
            if (!$this->recordAudit(
                $existing ? 'ACCOUNTING_ACCOUNT_UPDATED' : 'ACCOUNTING_ACCOUNT_CREATED',
                'accounting_account',
                $id,
                $existing ? 'Accounting account updated.' : 'Accounting account created.',
                ['before' => $before, 'after' => $after],
                ['account_code' => $code]
            )) {
                throw new RuntimeException('Accounting account was not saved because audit evidence was unavailable.');
            }
            $this->conn->commit();
            return ['success' => true, 'id' => $id];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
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

        try {
            $this->conn->begin_transaction();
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
            if (!$stmt->execute()) {
                throw new RuntimeException($stmt->error ?: 'Unable to save accounting voucher type.');
            }
            $id = $voucherTypeId > 0 ? $voucherTypeId : (int)($this->conn->insert_id ?: $this->getVoucherTypeId($typeCode));
            $stmt->close();
            $after = [
                'label' => $label,
                'prefix' => $prefix,
                'affects_cashbook' => $cashbook,
                'affects_bankbook' => $bankbook,
            ];
            $before = $existing ? array_intersect_key($existing, $after) : null;
            if (!$this->recordAudit(
                $existing ? 'ACCOUNTING_VOUCHER_TYPE_UPDATED' : 'ACCOUNTING_VOUCHER_TYPE_CREATED',
                'accounting_voucher_type',
                $id,
                $existing ? 'Accounting voucher type updated.' : 'Accounting voucher type created.',
                ['before' => $before, 'after' => $after],
                ['type_code' => $typeCode]
            )) {
                throw new RuntimeException('Accounting voucher type was not saved because audit evidence was unavailable.');
            }
            $this->conn->commit();
            return ['success' => true, 'id' => $id];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function postVoucher(
        string $typeCode,
        string $date,
        array $entries,
        string $description = '',
        ?int $createdBy = null,
        ?string $sourceModule = null,
        ?int $sourceId = null,
        bool $manageTransaction = true
    ): array {
        $typeCode = strtoupper(trim($typeCode));
        $dateObj = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
            return ['success' => false, 'message' => 'Invalid voucher date.'];
        }
        try {
            (new FinancePeriodService($this->conn, $this->institutionId))->assertDateOpen($date);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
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
            if ($manageTransaction) {
                $this->conn->begin_transaction();
            }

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
                    if ($manageTransaction) {
                        $this->conn->rollback();
                    }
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
                    if ($manageTransaction) {
                        $this->conn->rollback();
                    }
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

            if (!$this->recordAudit(
                'ACCOUNTING_VOUCHER_POSTED',
                'accounting_voucher',
                $voucherId,
                'Balanced accounting voucher posted.',
                ['status' => ['before' => null, 'after' => 'posted']],
                [
                    'voucher_no' => $voucherNo,
                    'voucher_type' => $typeCode,
                    'voucher_date' => $date,
                    'entry_count' => count($entries),
                    'balanced_total' => round($debitTotal, 2),
                    'source_module' => $sourceModule,
                    'source_id' => $sourceId,
                ],
                $createdBy
            )) {
                throw new RuntimeException('Accounting voucher was not posted because audit evidence was unavailable.');
            }

            if ($manageTransaction) {
                $this->conn->commit();
            }
            return ['success' => true, 'voucher_id' => $voucherId, 'voucher_no' => $voucherNo];
        } catch (Throwable $e) {
            if ($manageTransaction) {
                $this->conn->rollback();
            }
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
        $cacheKey = (string)($beforeDate ?? '');
        if (isset($this->openingBalancesCache[$cacheKey])) {
            return $this->openingBalancesCache[$cacheKey];
        }

        $accStmt = $this->conn->prepare("
            SELECT id, opening_balance, is_cash_account, is_bank_account
            FROM accounting_accounts
            WHERE institution_id = ? AND (? = '' OR DATE(created_at) <= ?) AND (is_cash_account = 1 OR is_bank_account = 1)
        ");
        $dateScope = (string)($beforeDate ?? '');
        $accStmt->bind_param('iss', $this->institutionId, $dateScope, $dateScope);
        $accStmt->execute();
        $accRes = $accStmt->get_result();

        $cashOpening = 0.0;
        $bankOpening = 0.0;
        $cashAccIds = [];
        $bankAccIds = [];
        while ($acc = $accRes->fetch_assoc()) {
            if (!empty($acc['is_cash_account'])) {
                $cashOpening += (float)$acc['opening_balance'];
                $cashAccIds[] = (int)$acc['id'];
            }
            if (!empty($acc['is_bank_account'])) {
                $bankOpening += (float)$acc['opening_balance'];
                $bankAccIds[] = (int)$acc['id'];
            }
        }
        $accStmt->close();

        if ($beforeDate !== null && $beforeDate !== '') {
            $targetIds = array_unique(array_merge($cashAccIds, $bankAccIds));
            if (!empty($targetIds)) {
                $unpostedIds = $this->getUnpostedVoucherIds();
                $ph = implode(',', array_fill(0, count($targetIds), '?'));

                if (empty($unpostedIds)) {
                    $sql = "
                        SELECT account_id, COALESCE(SUM(debit - credit), 0) AS net_movement
                        FROM accounting_ledger_entries FORCE INDEX (idx_entries_inst_acc_date_cover)
                        WHERE institution_id = ? AND entry_date < ? AND account_id IN ($ph)
                        GROUP BY account_id
                    ";
                    $types = 'is' . str_repeat('i', count($targetIds));
                    $params = array_merge([$this->institutionId, $beforeDate], $targetIds);
                } elseif (count($unpostedIds) <= 100) {
                    $uph = implode(',', array_fill(0, count($unpostedIds), '?'));
                    $sql = "
                        SELECT account_id, COALESCE(SUM(debit - credit), 0) AS net_movement
                        FROM accounting_ledger_entries FORCE INDEX (idx_entries_inst_acc_date_cover)
                        WHERE institution_id = ? AND entry_date < ? AND account_id IN ($ph) AND voucher_id NOT IN ($uph)
                        GROUP BY account_id
                    ";
                    $types = 'is' . str_repeat('i', count($targetIds) + count($unpostedIds));
                    $params = array_merge([$this->institutionId, $beforeDate], $targetIds, $unpostedIds);
                } else {
                    $sql = "
                        SELECT e.account_id, COALESCE(SUM(e.debit - e.credit), 0) AS net_movement
                        FROM accounting_ledger_entries e
                        JOIN accounting_vouchers v ON v.id = e.voucher_id AND v.institution_id = e.institution_id
                        WHERE e.institution_id = ? AND e.entry_date < ? AND e.account_id IN ($ph) AND v.status = 'posted'
                        GROUP BY e.account_id
                    ";
                    $types = 'is' . str_repeat('i', count($targetIds));
                    $params = array_merge([$this->institutionId, $beforeDate], $targetIds);
                }

                $stmt = $this->conn->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param($types, ...$params);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($r = $res->fetch_assoc()) {
                        $aid = (int)$r['account_id'];
                        $net = (float)$r['net_movement'];
                        if (in_array($aid, $cashAccIds, true)) {
                            $cashOpening += $net;
                        }
                        if (in_array($aid, $bankAccIds, true)) {
                            $bankOpening += $net;
                        }
                    }
                    $stmt->close();
                }
            }
        }

        $result = [
            'cash' => round($cashOpening, 2),
            'bank' => round($bankOpening, 2),
        ];
        $this->openingBalancesCache[$cacheKey] = $result;
        return $result;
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
        $dateFilter = ($date !== null && $date !== '') ? ' AND voucher_date = ?' : '';
        $sql = "SELECT v.*, vt.label AS voucher_type_label, vt.prefix,
                       COALESCE((
                           SELECT SUM(e.debit)
                           FROM accounting_ledger_entries e
                           WHERE e.institution_id = v.institution_id
                             AND e.voucher_id = v.id
                       ), 0) AS total_amount
                FROM (
                    SELECT *
                    FROM accounting_vouchers
                    WHERE institution_id = ?{$dateFilter}
                    ORDER BY voucher_date DESC, id DESC
                    LIMIT ?
                ) v
                JOIN accounting_voucher_types vt ON vt.id = v.voucher_type_id AND vt.institution_id = v.institution_id
                ORDER BY v.voucher_date DESC, v.id DESC";
        $params = [$this->institutionId];
        $types = 'i';
        if ($date !== null && $date !== '') {
            $params[] = $date;
            $types .= 's';
        }
        $params[] = $limit;
        $types .= 'i';
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $vouchers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $vouchers;
    }

    /**
     * Return dashboard liquidity totals without materializing complete books.
     */
    public function getLiquiditySummary(): array {
        $opening = $this->getOpeningBalances();
        $stmt = $this->conn->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN a.is_cash_account = 1 THEN e.debit ELSE 0 END), 0) AS cash_receipts,
                COALESCE(SUM(CASE WHEN a.is_cash_account = 1 THEN e.credit ELSE 0 END), 0) AS cash_payments,
                COALESCE(SUM(CASE WHEN a.is_bank_account = 1 THEN e.debit ELSE 0 END), 0) AS bank_receipts,
                COALESCE(SUM(CASE WHEN a.is_bank_account = 1 THEN e.credit ELSE 0 END), 0) AS bank_payments
            FROM accounting_ledger_entries e
            JOIN accounting_accounts a
              ON a.id = e.account_id
             AND a.institution_id = e.institution_id
            JOIN accounting_vouchers v
              ON v.id = e.voucher_id
             AND v.institution_id = e.institution_id
             AND v.status = 'posted'
            WHERE e.institution_id = ?
              AND (a.is_cash_account = 1 OR a.is_bank_account = 1)
        ");
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $movement = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $cashReceipts = (float)($movement['cash_receipts'] ?? 0);
        $cashPayments = (float)($movement['cash_payments'] ?? 0);
        $bankReceipts = (float)($movement['bank_receipts'] ?? 0);
        $bankPayments = (float)($movement['bank_payments'] ?? 0);

        return [
            'cash_receipts' => round($cashReceipts, 2),
            'cash_payments' => round($cashPayments, 2),
            'cash_closing_balance' => round((float)($opening['cash'] ?? 0) + $cashReceipts - $cashPayments, 2),
            'bank_receipts' => round($bankReceipts, 2),
            'bank_payments' => round($bankPayments, 2),
            'bank_closing_balance' => round((float)($opening['bank'] ?? 0) + $bankReceipts - $bankPayments, 2),
        ];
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

        if ($purpose === 'student_advance') {
            $stmt = $this->conn->prepare("SELECT * FROM accounting_accounts WHERE institution_id = ? AND account_code = 'STUDENT-ADV' AND account_type = 'liability' AND is_active = 1 LIMIT 1");
            $stmt->bind_param('i', $this->institutionId);
            $stmt->execute();
            $account = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return $account ?: null;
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

    public function saveAccountMapping(string $mappingKey, ?int $accountId = 0): bool {
        $accountId = (int)($accountId ?? 0);
        $mappingKey = strtolower(trim($mappingKey));
        if (!in_array($mappingKey, self::allowedMappingKeys(), true)) {
            return false;
        }

        if ($accountId > 0 && !$this->accountBelongsToInstitution($accountId)) {
            return false;
        }

        try {
            $this->conn->begin_transaction();
            $lookup = $this->conn->prepare("SELECT account_id FROM accounting_account_mappings WHERE institution_id = ? AND mapping_key = ? FOR UPDATE");
            if (!$lookup) throw new RuntimeException('Unable to prepare account mapping lookup.');
            $lookup->bind_param('is', $this->institutionId, $mappingKey);
            $lookup->execute();
            $row = $lookup->get_result()->fetch_assoc();
            $lookup->close();
            $previousAccountId = $row ? (int)$row['account_id'] : null;

            if ($accountId <= 0) {
                if ($previousAccountId === null) {
                    $this->conn->commit();
                    return true;
                }
                $stmt = $this->conn->prepare("DELETE FROM accounting_account_mappings WHERE institution_id = ? AND mapping_key = ?");
                if (!$stmt) throw new RuntimeException('Unable to prepare account mapping removal.');
                $stmt->bind_param('is', $this->institutionId, $mappingKey);
                if (!$stmt->execute()) throw new RuntimeException($stmt->error ?: 'Unable to remove account mapping.');
                $stmt->close();
                $actionCode = 'ACCOUNTING_ACCOUNT_MAPPING_REMOVED';
                $summary = 'Accounting system-account mapping removed.';
                $targetId = $mappingKey;
            } else {
                $stmt = $this->conn->prepare("
                    INSERT INTO accounting_account_mappings (institution_id, mapping_key, account_id)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE account_id = VALUES(account_id)
                ");
                if (!$stmt) throw new RuntimeException('Unable to prepare account mapping save.');
                $stmt->bind_param('isi', $this->institutionId, $mappingKey, $accountId);
                if (!$stmt->execute()) throw new RuntimeException($stmt->error ?: 'Unable to save account mapping.');
                $stmt->close();
                $actionCode = $previousAccountId === null ? 'ACCOUNTING_ACCOUNT_MAPPING_CREATED' : 'ACCOUNTING_ACCOUNT_MAPPING_UPDATED';
                $summary = $previousAccountId === null
                    ? 'Accounting system-account mapping created.'
                    : 'Accounting system-account mapping updated.';
                $targetId = $mappingKey;
            }

            if (!$this->recordAudit(
                $actionCode,
                'accounting_account_mapping',
                $targetId,
                $summary,
                ['account_id' => ['before' => $previousAccountId, 'after' => $accountId > 0 ? $accountId : null]],
                ['mapping_key' => $mappingKey]
            )) {
                throw new RuntimeException('Account mapping was not saved because audit evidence was unavailable.');
            }
            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Accounting account mapping save failed: ' . $e->getMessage());
            return false;
        }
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

    public function postFeeCollectionVoucher(int $paymentId, ?int $createdBy = null, bool $manageTransaction = true): array {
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
        require_once __DIR__ . '/PaymentMethodService.php';
        $method = PaymentMethodService::normalize((string)($payment['payment_method'] ?? 'cash'));
        $isBank = PaymentMethodService::isBankMethod($method);

        // 3. Resolve accounts
        if ($method === 'student_credit') {
            $debitAccount = $this->resolveSystemAccount('student_advance');
            $typeCode = 'JV';
            if (!$debitAccount) {
                return ['success'=>false, 'setup_missing'=>true, 'message'=>'Student advance liability account is not configured.'];
            }
        } elseif ($isBank) {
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

        // 4. Do not start/commit a nested setup transaction while the caller owns
        // the payment transaction. Voucher types must already be configured.
        if ($manageTransaction) {
            $this->ensureDefaultVoucherTypes();
        } elseif (!$this->getVoucherType($typeCode, true)) {
            return [
                'success' => false,
                'setup_missing' => true,
                'message' => "{$typeCode} voucher type is not configured in the accounting daybook.",
            ];
        }

        // 5. Construct double-entry entries
        $studentLabel = trim(($payment['student_name'] ?? '') . ' ' . (!empty($payment['student_roll_no']) ? '(' . $payment['student_roll_no'] . ')' : ''));
        $methodLabel = PaymentMethodService::label($method);
        $narration = "Fee payment receipt ({$methodLabel}) for Invoice #{$payment['invoice_id']}" . ($studentLabel ? " - {$studentLabel}" : '');

        $entries = [
            [
                'account_id'  => (int)$debitAccount['id'],
                'debit'       => $amount,
                'credit'      => 0.00,
                'description' => "Fee collection ({$methodLabel}) - Inv #{$payment['invoice_id']}"
            ],
            [
                'account_id'  => (int)$creditAccount['id'],
                'debit'       => 0.00,
                'credit'      => $amount,
                'description' => "Fee revenue: " . ($payment['invoice_title'] ?: "Inv #{$payment['invoice_id']}")
            ]
        ];

        return $this->postVoucher($typeCode, $paymentDate, $entries, $narration, $createdBy, 'fee_payment', $paymentId, $manageTransaction);
    }

    public function postAdmissionFormCollectionVoucher(int $formVoucherId, ?int $createdBy = null, bool $manageTransaction = true, ?string $postingDate = null): array {
        if ($formVoucherId <= 0) {
            return ['success' => false, 'message' => 'Invalid admission form voucher ID.'];
        }

        $stmt = $this->conn->prepare("
            SELECT id, voucher_no, candidate_name, amount, paid_amount, payment_method, paid_at
            FROM admission_form_vouchers
            WHERE id = ? AND institution_id = ? AND status = 'paid'
            LIMIT 1
        ");
        $stmt->bind_param('ii', $formVoucherId, $this->institutionId);
        $stmt->execute();
        $formVoucher = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$formVoucher) {
            return ['success' => false, 'message' => 'Paid admission form voucher not found.'];
        }

        $amount = round((float)($formVoucher['paid_amount'] ?: $formVoucher['amount']), 2);
        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Admission form payment amount must be greater than zero.'];
        }

        require_once __DIR__ . '/PaymentMethodService.php';
        $method = PaymentMethodService::normalize((string)($formVoucher['payment_method'] ?? 'cash'));
        $isBank = PaymentMethodService::isBankMethod($method);
        $debitAccount = $isBank
            ? ($this->resolveSystemAccount('fee_bank') ?: $this->resolveSystemAccount('bank'))
            : ($this->resolveSystemAccount('fee_cash') ?: $this->resolveSystemAccount('cash'));
        if (!$debitAccount) {
            return [
                'success' => false,
                'setup_missing' => true,
                'message' => ($isBank ? 'Bank' : 'Cash') . ' account not configured in Chart of Accounts.',
            ];
        }

        $creditAccount = $this->resolveSystemAccount('fee_income');
        if (!$creditAccount) {
            return ['success' => false, 'setup_missing' => true, 'message' => 'Fee income account not configured in Chart of Accounts.'];
        }

        $this->ensureDefaultVoucherTypes();
        $typeCode = $isBank ? 'BRV' : 'CRV';
        $methodLabel = PaymentMethodService::label($method);
        $voucherNo = (string)$formVoucher['voucher_no'];
        $candidate = trim((string)$formVoucher['candidate_name']);
        $paidAt = substr((string)($formVoucher['paid_at'] ?? ''), 0, 10);
        $paymentDate = $postingDate ?? (DateTime::createFromFormat('Y-m-d', $paidAt) ? $paidAt : date('Y-m-d'));
        $entries = [
            [
                'account_id' => (int)$debitAccount['id'],
                'debit' => $amount,
                'credit' => 0.00,
                'description' => "Admission form collection ({$methodLabel}) - {$voucherNo}",
            ],
            [
                'account_id' => (int)$creditAccount['id'],
                'debit' => 0.00,
                'credit' => $amount,
                'description' => "Admission form fee revenue - {$voucherNo}",
            ],
        ];
        $narration = "Admission form fee received ({$methodLabel}) for {$voucherNo}" . ($candidate !== '' ? " - {$candidate}" : '');

        return $this->postVoucher($typeCode, $paymentDate, $entries, $narration, $createdBy, 'admission_form_voucher', $formVoucherId, $manageTransaction);
    }

    public function voidAdmissionFormCollectionVoucher(
        int $formVoucherId,
        ?string $reason = null,
        bool $manageTransaction = true,
        ?int $actorUserId = null
    ): array {
        if ($formVoucherId <= 0) {
            return ['success' => false, 'message' => 'Invalid admission form voucher ID.'];
        }

        $stmt = $this->conn->prepare("
            SELECT id, voucher_no, status, description
            FROM accounting_vouchers
            WHERE institution_id = ? AND source_module = 'admission_form_voucher' AND source_id = ?
            LIMIT 1
        ");
        $stmt->bind_param('ii', $this->institutionId, $formVoucherId);
        $stmt->execute();
        $voucher = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$voucher) {
            return ['success' => true, 'action' => 'none', 'message' => 'No accounting voucher was posted for this form collection.'];
        }
        if ($voucher['status'] === 'void') {
            return ['success' => true, 'already_voided' => true, 'voucher_no' => $voucher['voucher_no']];
        }

        try {
            if ($manageTransaction) {
                $this->conn->begin_transaction();
            }
            $auditNote = $reason ? ' [VOIDED: ' . trim($reason) . ']' : ' [VOIDED]';
            $description = trim((string)($voucher['description'] ?? '') . $auditNote);
            $voucherId = (int)$voucher['id'];
            $upd = $this->conn->prepare("UPDATE accounting_vouchers SET status = 'void', description = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ? AND status = 'posted'");
            $upd->bind_param('sii', $description, $voucherId, $this->institutionId);
            if (!$upd->execute() || $upd->affected_rows !== 1) {
                throw new RuntimeException('Failed to void the admission form accounting voucher.');
            }
            $upd->close();
            if (!$this->recordAudit(
                'ACCOUNTING_VOUCHER_VOIDED',
                'accounting_voucher',
                $voucherId,
                'Admission form accounting voucher voided.',
                ['status' => ['before' => 'posted', 'after' => 'void']],
                [
                    'voucher_no' => $voucher['voucher_no'],
                    'source_module' => 'admission_form_voucher',
                    'source_id' => $formVoucherId,
                    'reason_provided' => trim((string)$reason) !== '',
                ],
                $actorUserId
            )) {
                throw new RuntimeException('Accounting voucher was not voided because audit evidence was unavailable.');
            }
            if ($manageTransaction) {
                $this->conn->commit();
            }
            return ['success' => true, 'action' => 'voided', 'voucher_id' => $voucherId, 'voucher_no' => $voucher['voucher_no']];
        } catch (Throwable $e) {
            if ($manageTransaction) {
                $this->conn->rollback();
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function voidFeePaymentVoucher(
        int $paymentId,
        ?string $reason = null,
        bool $manageTransaction = true,
        ?int $actorUserId = null
    ): array {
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

        try {
            if ($manageTransaction) {
                $this->conn->begin_transaction();
            }
            $auditNote = $reason ? " [VOIDED: " . trim($reason) . "]" : " [VOIDED]";
            $newDesc = trim(($voucher['description'] ?? '') . $auditNote);
            $upd = $this->conn->prepare("
                UPDATE accounting_vouchers
                SET status = 'void', description = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND status = 'posted'
            ");
            $vId = (int)$voucher['id'];
            $upd->bind_param('sii', $newDesc, $vId, $this->institutionId);
            if (!$upd->execute() || $upd->affected_rows !== 1) {
                throw new RuntimeException('Failed to update voucher status to void.');
            }
            $upd->close();
            if (!$this->recordAudit(
                'ACCOUNTING_VOUCHER_VOIDED',
                'accounting_voucher',
                $vId,
                'Fee-payment accounting voucher voided.',
                ['status' => ['before' => 'posted', 'after' => 'void']],
                [
                    'voucher_no' => $voucher['voucher_no'],
                    'source_module' => 'fee_payment',
                    'source_id' => $paymentId,
                    'reason_provided' => trim((string)$reason) !== '',
                ],
                $actorUserId
            )) {
                throw new RuntimeException('Accounting voucher was not voided because audit evidence was unavailable.');
            }
            if ($manageTransaction) {
                $this->conn->commit();
            }
            return [
                'success' => true,
                'action' => 'voided',
                'voucher_id' => $vId,
                'voucher_no' => $voucher['voucher_no'],
                'message' => "Accounting voucher {$voucher['voucher_no']} marked as void."
            ];
        } catch (Throwable $e) {
            if ($manageTransaction) {
                $this->conn->rollback();
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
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

    /**
     * FoxPro Finance Reports Phase 5: Trial Balance Report
     *
     * Computes starting balance, period debits/credits, and closing balances grouped by account head.
     * Guarantees double-entry reconciliation (period debit total == period credit total).
     */
    public function getTrialBalance(?string $startDate = null, ?string $endDate = null): array {
        $startDate = !empty($startDate) ? trim($startDate) : null;
        $endDate = !empty($endDate) ? trim($endDate) : null;

        // 1. Fetch all accounts for this institution
        $accStmt = $this->conn->prepare("
            SELECT id, account_code, account_name, account_type, normal_balance, opening_balance, is_cash_account, is_bank_account, is_active
            FROM accounting_accounts
            WHERE institution_id = ?
            ORDER BY account_code ASC, account_name ASC
        ");
        if (!$accStmt) {
            return ['status' => 'error', 'message' => $this->conn->error, 'accounts' => [], 'total_debit' => 0.0, 'total_credit' => 0.0, 'is_balanced' => true];
        }
        $accStmt->bind_param('i', $this->institutionId);
        $accStmt->execute();
        $accounts = $accStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $accStmt->close();

        // 2. Fetch prior activity before $startDate if $startDate is provided
        $priorMap = [];
        $unpostedIds = $this->getUnpostedVoucherIds();
        if ($startDate !== null) {
            if (empty($unpostedIds)) {
                $priorStmt = $this->conn->prepare("
                    SELECT e.account_id,
                           COALESCE(SUM(e.debit), 0) AS prior_debit,
                           COALESCE(SUM(e.credit), 0) AS prior_credit
                    FROM accounting_ledger_entries e FORCE INDEX (idx_entries_inst_acc_date_cover)
                    WHERE e.institution_id = ?
                      AND e.entry_date < ?
                    GROUP BY e.account_id
                ");
                if ($priorStmt) {
                    $priorStmt->bind_param('is', $this->institutionId, $startDate);
                    $priorStmt->execute();
                    $pRes = $priorStmt->get_result();
                    while ($pRow = $pRes->fetch_assoc()) {
                        $priorMap[(int)$pRow['account_id']] = [
                            'debit'  => (float)$pRow['prior_debit'],
                            'credit' => (float)$pRow['prior_credit']
                        ];
                    }
                    $priorStmt->close();
                }
            } elseif (count($unpostedIds) <= 100) {
                $uph = implode(',', array_fill(0, count($unpostedIds), '?'));
                $priorStmt = $this->conn->prepare("
                    SELECT e.account_id,
                           COALESCE(SUM(e.debit), 0) AS prior_debit,
                           COALESCE(SUM(e.credit), 0) AS prior_credit
                    FROM accounting_ledger_entries e FORCE INDEX (idx_entries_inst_acc_date_cover)
                    WHERE e.institution_id = ?
                      AND e.entry_date < ?
                      AND e.voucher_id NOT IN ($uph)
                    GROUP BY e.account_id
                ");
                if ($priorStmt) {
                    $types = 'is' . str_repeat('i', count($unpostedIds));
                    $params = array_merge([$this->institutionId, $startDate], $unpostedIds);
                    $priorStmt->bind_param($types, ...$params);
                    $priorStmt->execute();
                    $pRes = $priorStmt->get_result();
                    while ($pRow = $pRes->fetch_assoc()) {
                        $priorMap[(int)$pRow['account_id']] = [
                            'debit'  => (float)$pRow['prior_debit'],
                            'credit' => (float)$pRow['prior_credit']
                        ];
                    }
                    $priorStmt->close();
                }
            } else {
                $priorStmt = $this->conn->prepare("
                    SELECT e.account_id,
                           COALESCE(SUM(e.debit), 0) AS prior_debit,
                           COALESCE(SUM(e.credit), 0) AS prior_credit
                    FROM accounting_ledger_entries e
                    JOIN accounting_vouchers v ON v.id = e.voucher_id AND v.institution_id = e.institution_id
                    WHERE e.institution_id = ?
                      AND v.status = 'posted'
                      AND e.entry_date < ?
                    GROUP BY e.account_id
                ");
                if ($priorStmt) {
                    $priorStmt->bind_param('is', $this->institutionId, $startDate);
                    $priorStmt->execute();
                    $pRes = $priorStmt->get_result();
                    while ($pRow = $pRes->fetch_assoc()) {
                        $priorMap[(int)$pRow['account_id']] = [
                            'debit'  => (float)$pRow['prior_debit'],
                            'credit' => (float)$pRow['prior_credit']
                        ];
                    }
                    $priorStmt->close();
                }
            }
        }

        // 3. Fetch period activity between $startDate and $endDate
        $periodMap = [];
        if (empty($unpostedIds)) {
            $pSql = "
                SELECT e.account_id,
                       COALESCE(SUM(e.debit), 0) AS period_debit,
                       COALESCE(SUM(e.credit), 0) AS period_credit
                FROM accounting_ledger_entries e FORCE INDEX (idx_entries_inst_acc_date_cover)
                WHERE e.institution_id = ?
            ";
            $pParams = [$this->institutionId];
            $pTypes = "i";
            if ($startDate !== null) {
                $pSql .= " AND e.entry_date >= ?";
                $pParams[] = $startDate;
                $pTypes .= "s";
            }
            if ($endDate !== null) {
                $pSql .= " AND e.entry_date <= ?";
                $pParams[] = $endDate;
                $pTypes .= "s";
            }
            $pSql .= " GROUP BY e.account_id";

            $pStmt = $this->conn->prepare($pSql);
            if ($pStmt) {
                $pStmt->bind_param($pTypes, ...$pParams);
                $pStmt->execute();
                $curRes = $pStmt->get_result();
                while ($cRow = $curRes->fetch_assoc()) {
                    $periodMap[(int)$cRow['account_id']] = [
                        'debit'  => (float)$cRow['period_debit'],
                        'credit' => (float)$cRow['period_credit']
                    ];
                }
                $pStmt->close();
            }
        } elseif (count($unpostedIds) <= 100) {
            $uph = implode(',', array_fill(0, count($unpostedIds), '?'));
            $pSql = "
                SELECT e.account_id,
                       COALESCE(SUM(e.debit), 0) AS period_debit,
                       COALESCE(SUM(e.credit), 0) AS period_credit
                FROM accounting_ledger_entries e FORCE INDEX (idx_entries_inst_acc_date_cover)
                WHERE e.institution_id = ?
            ";
            $pParams = [$this->institutionId];
            $pTypes = "i";
            if ($startDate !== null) {
                $pSql .= " AND e.entry_date >= ?";
                $pParams[] = $startDate;
                $pTypes .= "s";
            }
            if ($endDate !== null) {
                $pSql .= " AND e.entry_date <= ?";
                $pParams[] = $endDate;
                $pTypes .= "s";
            }
            $pSql .= " AND e.voucher_id NOT IN ($uph) GROUP BY e.account_id";
            $pParams = array_merge($pParams, $unpostedIds);
            $pTypes .= str_repeat('i', count($unpostedIds));

            $pStmt = $this->conn->prepare($pSql);
            if ($pStmt) {
                $pStmt->bind_param($pTypes, ...$pParams);
                $pStmt->execute();
                $curRes = $pStmt->get_result();
                while ($cRow = $curRes->fetch_assoc()) {
                    $periodMap[(int)$cRow['account_id']] = [
                        'debit'  => (float)$cRow['period_debit'],
                        'credit' => (float)$cRow['period_credit']
                    ];
                }
                $pStmt->close();
            }
        } else {
            $pSql = "
                SELECT e.account_id,
                       COALESCE(SUM(e.debit), 0) AS period_debit,
                       COALESCE(SUM(e.credit), 0) AS period_credit
                FROM accounting_ledger_entries e
                JOIN accounting_vouchers v ON v.id = e.voucher_id AND v.institution_id = e.institution_id
                WHERE e.institution_id = ?
                  AND v.status = 'posted'
            ";
            $pParams = [$this->institutionId];
            $pTypes = "i";
            if ($startDate !== null) {
                $pSql .= " AND e.entry_date >= ?";
                $pParams[] = $startDate;
                $pTypes .= "s";
            }
            if ($endDate !== null) {
                $pSql .= " AND e.entry_date <= ?";
                $pParams[] = $endDate;
                $pTypes .= "s";
            }
            $pSql .= " GROUP BY e.account_id";

            $pStmt = $this->conn->prepare($pSql);
            if ($pStmt) {
                $pStmt->bind_param($pTypes, ...$pParams);
                $pStmt->execute();
                $curRes = $pStmt->get_result();
                while ($cRow = $curRes->fetch_assoc()) {
                    $periodMap[(int)$cRow['account_id']] = [
                        'debit'  => (float)$cRow['period_debit'],
                        'credit' => (float)$cRow['period_credit']
                    ];
                }
                $pStmt->close();
            }
        }

        // 4. Calculate starting, period, and closing balances per account
        $rows = [];
        $totalPeriodDebit = 0.0;
        $totalPeriodCredit = 0.0;
        $totalClosingDebit = 0.0;
        $totalClosingCredit = 0.0;

        foreach ($accounts as $acc) {
            $accId = (int)$acc['id'];
            $norm = strtolower((string)($acc['normal_balance'] ?? 'debit'));
            $open = (float)($acc['opening_balance'] ?? 0);

            $priorD = $priorMap[$accId]['debit'] ?? 0.0;
            $priorC = $priorMap[$accId]['credit'] ?? 0.0;
            $periodD = $periodMap[$accId]['debit'] ?? 0.0;
            $periodC = $periodMap[$accId]['credit'] ?? 0.0;

            if ($norm === 'debit') {
                $priorNet = $priorD - $priorC;
                $startingBalance = $open + $priorNet;
                $closingBalance = $startingBalance + $periodD - $periodC;
            } else {
                $priorNet = $priorC - $priorD;
                $startingBalance = $open + $priorNet;
                $closingBalance = $startingBalance + $periodC - $periodD;
            }

            // Determine closing balance debit/credit columns
            if ($norm === 'debit') {
                $closingDebit = $closingBalance >= 0 ? $closingBalance : 0.0;
                $closingCredit = $closingBalance < 0 ? abs($closingBalance) : 0.0;
            } else {
                $closingCredit = $closingBalance >= 0 ? $closingBalance : 0.0;
                $closingDebit = $closingBalance < 0 ? abs($closingBalance) : 0.0;
            }

            $totalPeriodDebit += $periodD;
            $totalPeriodCredit += $periodC;
            $totalClosingDebit += $closingDebit;
            $totalClosingCredit += $closingCredit;

            $rows[] = [
                'account_id'       => $accId,
                'account_code'     => $acc['account_code'],
                'account_name'     => $acc['account_name'],
                'account_type'     => $acc['account_type'],
                'normal_balance'   => $norm,
                'is_cash_account'  => (int)$acc['is_cash_account'],
                'is_bank_account'  => (int)$acc['is_bank_account'],
                'is_active'        => (int)$acc['is_active'],
                'opening_balance'  => round($open, 2),
                'starting_balance' => round($startingBalance, 2),
                'debit'            => round($periodD, 2),
                'credit'           => round($periodC, 2),
                'closing_balance'  => round($closingBalance, 2),
                'closing_debit'    => round($closingDebit, 2),
                'closing_credit'   => round($closingCredit, 2),
            ];
        }

        $totalPeriodDebit = round($totalPeriodDebit, 2);
        $totalPeriodCredit = round($totalPeriodCredit, 2);
        $difference = round($totalPeriodDebit - $totalPeriodCredit, 2);
        $isBalanced = abs($difference) < 0.01;

        return [
            'start_date'           => $startDate,
            'end_date'             => $endDate,
            'accounts'             => $rows,
            'total_debit'          => $totalPeriodDebit,
            'total_credit'         => $totalPeriodCredit,
            'difference'           => $difference,
            'is_balanced'          => $isBalanced,
            'total_closing_debit'  => round($totalClosingDebit, 2),
            'total_closing_credit' => round($totalClosingCredit, 2),
            'total_accounts'       => count($rows),
        ];
    }

    /**
     * FoxPro Finance Reports Phase 5: Cash Book Report
     *
     * Computes opening cash balance, cash receipts, cash payments, running balances, and closing balance.
     */
    public function getCashBook(?string $startDate = null, ?string $endDate = null): array {
        $startDate = !empty($startDate) ? trim($startDate) : null;
        $endDate = !empty($endDate) ? trim($endDate) : null;

        $opening = $this->getOpeningBalances($startDate);
        $openingCash = (float)($opening['cash'] ?? 0);

        $sql = "
            SELECT e.id AS entry_id,
                   e.entry_date,
                   e.debit,
                   e.credit,
                   e.description AS entry_description,
                   v.id AS voucher_id,
                   v.voucher_no,
                   v.voucher_date,
                   v.description AS voucher_description,
                   vt.type_code AS voucher_type_code,
                   vt.label AS voucher_type_label,
                   a.id AS account_id,
                   a.account_code,
                   a.account_name
            FROM accounting_ledger_entries e
            JOIN accounting_accounts a ON a.id = e.account_id AND a.institution_id = e.institution_id
            JOIN accounting_vouchers v ON v.id = e.voucher_id AND v.institution_id = e.institution_id
            JOIN accounting_voucher_types vt ON vt.id = v.voucher_type_id AND vt.institution_id = v.institution_id
            WHERE e.institution_id = ?
              AND a.is_cash_account = 1
              AND v.status = 'posted'
        ";
        $params = [$this->institutionId];
        $types = "i";

        if ($startDate !== null) {
            $sql .= " AND e.entry_date >= ?";
            $params[] = $startDate;
            $types .= "s";
        }
        if ($endDate !== null) {
            $sql .= " AND e.entry_date <= ?";
            $params[] = $endDate;
            $types .= "s";
        }

        $sql .= " ORDER BY e.entry_date ASC, v.id ASC, e.id ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [
                'opening_balance'   => round($openingCash, 2),
                'total_receipts'    => 0.0,
                'total_payments'    => 0.0,
                'closing_balance'   => round($openingCash, 2),
                'transaction_count' => 0,
                'entries'           => []
            ];
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rawRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // Fetch counter-party offsetting account names for vouchers
        $voucherIds = array_unique(array_filter(array_column($rawRows, 'voucher_id')));
        $counterMap = [];
        if (!empty($voucherIds)) {
            $vPlaceholders = implode(',', array_fill(0, count($voucherIds), '?'));
            $vTypes = 'i' . str_repeat('i', count($voucherIds));
            $vParams = array_merge([$this->institutionId], array_values($voucherIds));
            $cStmt = $this->conn->prepare("
                SELECT e.voucher_id, GROUP_CONCAT(DISTINCT a.account_name SEPARATOR ', ') AS counter_accounts
                FROM accounting_ledger_entries e
                JOIN accounting_accounts a ON a.id = e.account_id AND a.institution_id = e.institution_id
                WHERE e.institution_id = ? AND a.is_cash_account = 0 AND e.voucher_id IN ($vPlaceholders)
                GROUP BY e.voucher_id
            ");
            if ($cStmt) {
                $cStmt->bind_param($vTypes, ...$vParams);
                $cStmt->execute();
                $cRes = $cStmt->get_result();
                while ($cRow = $cRes->fetch_assoc()) {
                    $counterMap[(int)$cRow['voucher_id']] = $cRow['counter_accounts'];
                }
                $cStmt->close();
            }
        }

        $running = $openingCash;
        $totalReceipts = 0.0;
        $totalPayments = 0.0;
        $processed = [];

        foreach ($rawRows as $r) {
            $debit = (float)$r['debit'];
            $credit = (float)$r['credit'];
            $totalReceipts += $debit;
            $totalPayments += $credit;
            $running += ($debit - $credit);

            $vId = (int)$r['voucher_id'];
            $narration = !empty($r['entry_description']) ? $r['entry_description'] : $r['voucher_description'];
            $counter = $counterMap[$vId] ?? 'General Ledger';

            $processed[] = [
                'entry_id'           => (int)$r['entry_id'],
                'entry_date'         => $r['entry_date'],
                'voucher_id'         => $vId,
                'voucher_no'         => $r['voucher_no'],
                'voucher_date'       => $r['voucher_date'],
                'voucher_type_code'  => $r['voucher_type_code'],
                'voucher_type_label' => $r['voucher_type_label'],
                'account_name'       => $r['account_name'],
                'counter_account'    => $counter,
                'description'        => $narration,
                'receipt_amount'     => round($debit, 2),
                'payment_amount'     => round($credit, 2),
                'running_balance'    => round($running, 2)
            ];
        }

        return [
            'start_date'        => $startDate,
            'end_date'          => $endDate,
            'opening_balance'   => round($openingCash, 2),
            'total_receipts'    => round($totalReceipts, 2),
            'total_payments'    => round($totalPayments, 2),
            'closing_balance'   => round($running, 2),
            'transaction_count' => count($processed),
            'entries'           => $processed
        ];
    }

    /**
     * FoxPro Finance Reports Phase 5: Bank Book Report
     *
     * Computes opening bank balance, bank receipts, bank payments, running balances, and closing balance.
     */
    public function getBankBook(?string $startDate = null, ?string $endDate = null): array {
        $startDate = !empty($startDate) ? trim($startDate) : null;
        $endDate = !empty($endDate) ? trim($endDate) : null;

        $opening = $this->getOpeningBalances($startDate);
        $openingBank = (float)($opening['bank'] ?? 0);

        $sql = "
            SELECT e.id AS entry_id,
                   e.entry_date,
                   e.debit,
                   e.credit,
                   e.description AS entry_description,
                   v.id AS voucher_id,
                   v.voucher_no,
                   v.voucher_date,
                   v.description AS voucher_description,
                   vt.type_code AS voucher_type_code,
                   vt.label AS voucher_type_label,
                   a.id AS account_id,
                   a.account_code,
                   a.account_name
            FROM accounting_ledger_entries e
            JOIN accounting_accounts a ON a.id = e.account_id AND a.institution_id = e.institution_id
            JOIN accounting_vouchers v ON v.id = e.voucher_id AND v.institution_id = e.institution_id
            JOIN accounting_voucher_types vt ON vt.id = v.voucher_type_id AND vt.institution_id = v.institution_id
            WHERE e.institution_id = ?
              AND a.is_bank_account = 1
              AND v.status = 'posted'
        ";
        $params = [$this->institutionId];
        $types = "i";

        if ($startDate !== null) {
            $sql .= " AND e.entry_date >= ?";
            $params[] = $startDate;
            $types .= "s";
        }
        if ($endDate !== null) {
            $sql .= " AND e.entry_date <= ?";
            $params[] = $endDate;
            $types .= "s";
        }

        $sql .= " ORDER BY e.entry_date ASC, v.id ASC, e.id ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [
                'opening_balance'   => round($openingBank, 2),
                'total_receipts'    => 0.0,
                'total_payments'    => 0.0,
                'closing_balance'   => round($openingBank, 2),
                'transaction_count' => 0,
                'entries'           => []
            ];
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rawRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // Fetch counter-party offsetting account names for vouchers
        $voucherIds = array_unique(array_filter(array_column($rawRows, 'voucher_id')));
        $counterMap = [];
        if (!empty($voucherIds)) {
            $vPlaceholders = implode(',', array_fill(0, count($voucherIds), '?'));
            $vTypes = 'i' . str_repeat('i', count($voucherIds));
            $vParams = array_merge([$this->institutionId], array_values($voucherIds));
            $cStmt = $this->conn->prepare("
                SELECT e.voucher_id, GROUP_CONCAT(DISTINCT a.account_name SEPARATOR ', ') AS counter_accounts
                FROM accounting_ledger_entries e
                JOIN accounting_accounts a ON a.id = e.account_id AND a.institution_id = e.institution_id
                WHERE e.institution_id = ? AND a.is_bank_account = 0 AND e.voucher_id IN ($vPlaceholders)
                GROUP BY e.voucher_id
            ");
            if ($cStmt) {
                $cStmt->bind_param($vTypes, ...$vParams);
                $cStmt->execute();
                $cRes = $cStmt->get_result();
                while ($cRow = $cRes->fetch_assoc()) {
                    $counterMap[(int)$cRow['voucher_id']] = $cRow['counter_accounts'];
                }
                $cStmt->close();
            }
        }

        $running = $openingBank;
        $totalReceipts = 0.0;
        $totalPayments = 0.0;
        $processed = [];

        foreach ($rawRows as $r) {
            $debit = (float)$r['debit'];
            $credit = (float)$r['credit'];
            $totalReceipts += $debit;
            $totalPayments += $credit;
            $running += ($debit - $credit);

            $vId = (int)$r['voucher_id'];
            $narration = !empty($r['entry_description']) ? $r['entry_description'] : $r['voucher_description'];
            $counter = $counterMap[$vId] ?? 'General Ledger';

            $processed[] = [
                'entry_id'           => (int)$r['entry_id'],
                'entry_date'         => $r['entry_date'],
                'voucher_id'         => $vId,
                'voucher_no'         => $r['voucher_no'],
                'voucher_date'       => $r['voucher_date'],
                'voucher_type_code'  => $r['voucher_type_code'],
                'voucher_type_label' => $r['voucher_type_label'],
                'account_name'       => $r['account_name'],
                'counter_account'    => $counter,
                'description'        => $narration,
                'receipt_amount'     => round($debit, 2),
                'payment_amount'     => round($credit, 2),
                'running_balance'    => round($running, 2)
            ];
        }

        return [
            'start_date'        => $startDate,
            'end_date'          => $endDate,
            'opening_balance'   => round($openingBank, 2),
            'total_receipts'    => round($totalReceipts, 2),
            'total_payments'    => round($totalPayments, 2),
            'closing_balance'   => round($running, 2),
            'transaction_count' => count($processed),
            'entries'           => $processed
        ];
    }

    /**
     * FoxPro Finance Reports Phase 5: Voucher Summary Report
     *
     * Groups vouchers by type (CRV, BRV, CPV, BPV, JV), showing count, debits, credits, and net movement.
     */
    public function getVoucherSummary(?string $startDate = null, ?string $endDate = null): array {
        $startDate = !empty($startDate) ? trim($startDate) : null;
        $endDate = !empty($endDate) ? trim($endDate) : null;

        $sql = "
            SELECT vt.id AS voucher_type_id,
                   vt.type_code,
                   vt.label,
                   vt.prefix,
                   vt.affects_cashbook,
                   vt.affects_bankbook,
                   COUNT(DISTINCT v.id) AS voucher_count,
                   COALESCE(SUM(e.debit), 0) AS total_debit,
                   COALESCE(SUM(e.credit), 0) AS total_credit
            FROM accounting_voucher_types vt
            LEFT JOIN accounting_vouchers v ON v.voucher_type_id = vt.id
                AND v.institution_id = vt.institution_id
                AND v.status = 'posted'
        ";
        $params = [];
        $types = "";

        if ($startDate !== null) {
            $sql .= " AND v.voucher_date >= ?";
            $params[] = $startDate;
            $types .= "s";
        }
        if ($endDate !== null) {
            $sql .= " AND v.voucher_date <= ?";
            $params[] = $endDate;
            $types .= "s";
        }

        $sql .= "
            LEFT JOIN accounting_ledger_entries e ON e.voucher_id = v.id AND e.institution_id = v.institution_id
            WHERE vt.institution_id = ? AND vt.is_active = 1
            GROUP BY vt.id, vt.type_code, vt.label, vt.prefix, vt.affects_cashbook, vt.affects_bankbook
            ORDER BY vt.id ASC
        ";
        $params[] = $this->institutionId;
        $types .= "i";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [
                'start_date'     => $startDate,
                'end_date'       => $endDate,
                'total_vouchers' => 0,
                'total_debit'    => 0.0,
                'total_credit'   => 0.0,
                'types'          => []
            ];
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $typesSummary = [];
        $totalVouchers = 0;
        $grandDebit = 0.0;
        $grandCredit = 0.0;

        while ($r = $res->fetch_assoc()) {
            $count = (int)$r['voucher_count'];
            $debit = round((float)$r['total_debit'], 2);
            $credit = round((float)$r['total_credit'], 2);
            $net = round($debit - $credit, 2);

            $totalVouchers += $count;
            $grandDebit += $debit;
            $grandCredit += $credit;

            $typesSummary[] = [
                'type_id'          => (int)$r['voucher_type_id'],
                'type_code'        => $r['type_code'],
                'label'            => $r['label'],
                'prefix'           => $r['prefix'],
                'affects_cashbook' => (int)$r['affects_cashbook'],
                'affects_bankbook' => (int)$r['affects_bankbook'],
                'voucher_count'    => $count,
                'total_debit'      => $debit,
                'total_credit'     => $credit,
                'net_movement'     => $net
            ];
        }
        $stmt->close();

        return [
            'start_date'     => $startDate,
            'end_date'       => $endDate,
            'total_vouchers' => $totalVouchers,
            'total_debit'    => round($grandDebit, 2),
            'total_credit'   => round($grandCredit, 2),
            'types'          => $typesSummary
        ];
    }

    /**
     * FoxPro Finance Reports Phase 5: Ledger-backed Fee Collection Reconciliation
     *
     * Compares captured fee payments to Daybook BRV/CRV vouchers posted from fee payment hooks.
     * Detects missing vouchers, duplicate vouchers, amount mismatches, and date mismatches.
     * Purely read-only; never mutates data.
     */
    public function getFeeCollectionReconciliation(?string $startDate = null, ?string $endDate = null, ?int $sessionId = null): array {
        $startDate = !empty($startDate) ? trim($startDate) : null;
        $endDate = !empty($endDate) ? trim($endDate) : null;

        // 1. Fetch captured payments in scope
        $pSql = "
            SELECT p.id AS payment_id,
                   p.invoice_id,
                   p.student_id,
                   p.amount AS payment_amount,
                   COALESCE(p.payment_date, DATE(p.created_at)) AS payment_date,
                   p.payment_method,
                   p.status AS payment_status,
                   p.transaction_ref,
                   i.title AS invoice_title,
                   i.consumer_number,
                   s.name AS student_name,
                   s.roll_no AS student_roll_no,
                   s.class_name AS student_class
            FROM fee_payments p
            JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id
            LEFT JOIN students s ON s.id = p.student_id AND s.institution_id = p.institution_id
            WHERE p.institution_id = ?
              AND p.status = 'captured'
        ";
        $pParams = [$this->institutionId];
        $pTypes = "i";

        if ($startDate !== null) {
            $pSql .= " AND COALESCE(p.payment_date, DATE(p.created_at)) >= ?";
            $pParams[] = $startDate;
            $pTypes .= "s";
        }
        if ($endDate !== null) {
            $pSql .= " AND COALESCE(p.payment_date, DATE(p.created_at)) <= ?";
            $pParams[] = $endDate;
            $pTypes .= "s";
        }
        if ($sessionId !== null && $sessionId > 0) {
            $pSql .= " AND i.session_id = ?";
            $pParams[] = $sessionId;
            $pTypes .= "i";
        }
        $pSql .= " ORDER BY p.id DESC";

        $stmt = $this->conn->prepare($pSql);
        if (!$stmt) {
            return [
                'total_payments_count'  => 0,
                'total_payments_amount' => 0.0,
                'total_vouchers_amount' => 0.0,
                'reconciled_count'      => 0,
                'reconciled_amount'     => 0.0,
                'missing_count'         => 0,
                'missing_amount'        => 0.0,
                'duplicate_count'       => 0,
                'mismatch_count'        => 0,
                'reconciliation_rate'   => 100.0,
                'rows'                  => []
            ];
        }

        $stmt->bind_param($pTypes, ...$pParams);
        $stmt->execute();
        $payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (empty($payments)) {
            return [
                'total_payments_count'  => 0,
                'total_payments_amount' => 0.0,
                'total_vouchers_amount' => 0.0,
                'reconciled_count'      => 0,
                'reconciled_amount'     => 0.0,
                'missing_count'         => 0,
                'missing_amount'        => 0.0,
                'duplicate_count'       => 0,
                'mismatch_count'        => 0,
                'reconciliation_rate'   => 100.0,
                'rows'                  => []
            ];
        }

        // 2. Fetch all vouchers linked to these payments
        $paymentIds = array_column($payments, 'payment_id');
        $placeholders = implode(',', array_fill(0, count($paymentIds), '?'));
        $vTypes = 'i' . str_repeat('i', count($paymentIds));
        $vParams = array_merge([$this->institutionId], $paymentIds);

        $vSql = "
            SELECT v.id AS voucher_id,
                   v.voucher_no,
                   v.voucher_date,
                   v.status AS voucher_status,
                   v.source_id AS payment_id,
                   vt.type_code AS voucher_type_code,
                   vt.label AS voucher_type_label,
                   COALESCE(SUM(e.debit), 0) AS voucher_amount
            FROM accounting_vouchers v
            JOIN accounting_voucher_types vt ON vt.id = v.voucher_type_id AND vt.institution_id = v.institution_id
            LEFT JOIN accounting_ledger_entries e ON e.voucher_id = v.id AND e.institution_id = v.institution_id
            WHERE v.institution_id = ?
              AND v.source_module = 'fee_payment'
              AND v.source_id IN ($placeholders)
            GROUP BY v.id, v.voucher_no, v.voucher_date, v.status, v.source_id, vt.type_code, vt.label
        ";
        $vStmt = $this->conn->prepare($vSql);
        $vouchersByPayment = [];
        if ($vStmt) {
            $vStmt->bind_param($vTypes, ...$vParams);
            $vStmt->execute();
            $vRes = $vStmt->get_result();
            while ($vRow = $vRes->fetch_assoc()) {
                $pid = (int)$vRow['payment_id'];
                $vouchersByPayment[$pid][] = $vRow;
            }
            $vStmt->close();
        }

        // 3. Process reconciliation status per payment
        $totalPaymentsCount = count($payments);
        $totalPaymentsAmount = 0.0;
        $totalVouchersAmount = 0.0;
        $reconciledCount = 0;
        $reconciledAmount = 0.0;
        $missingCount = 0;
        $missingAmount = 0.0;
        $duplicateCount = 0;
        $mismatchCount = 0;

        $rows = [];

        foreach ($payments as $p) {
            $pid = (int)$p['payment_id'];
            $payAmt = (float)$p['payment_amount'];
            $payDate = substr((string)$p['payment_date'], 0, 10);
            $totalPaymentsAmount += $payAmt;

            $linkedVouchers = $vouchersByPayment[$pid] ?? [];
            $vCount = count($linkedVouchers);

            if ($vCount === 0) {
                $status = 'missing_voucher';
                $statusLabel = 'Missing Voucher';
                $statusBadge = 'danger';
                $voucherNo = null;
                $voucherDate = null;
                $voucherAmt = 0.0;
                $voucherStatus = null;
                $voucherType = null;
                $variance = round(-$payAmt, 2);
                $missingCount++;
                $missingAmount += $payAmt;
            } elseif ($vCount > 1) {
                $status = 'duplicate_voucher';
                $statusLabel = 'Duplicate Vouchers (' . $vCount . ')';
                $statusBadge = 'warning';
                $vFirst = $linkedVouchers[0];
                $voucherNo = implode(', ', array_column($linkedVouchers, 'voucher_no'));
                $voucherDate = $vFirst['voucher_date'];
                $voucherAmt = (float)array_sum(array_column($linkedVouchers, 'voucher_amount'));
                $voucherStatus = $vFirst['voucher_status'];
                $voucherType = $vFirst['voucher_type_code'];
                $variance = round($payAmt - $voucherAmt, 2);
                $duplicateCount++;
                $totalVouchersAmount += $voucherAmt;
            } else {
                $v = $linkedVouchers[0];
                $voucherNo = $v['voucher_no'];
                $voucherDate = substr((string)$v['voucher_date'], 0, 10);
                $voucherAmt = (float)$v['voucher_amount'];
                $voucherStatus = $v['voucher_status'];
                $voucherType = $v['voucher_type_code'];
                $totalVouchersAmount += $voucherAmt;
                $variance = round($payAmt - $voucherAmt, 2);

                if ($voucherStatus === 'void') {
                    $status = 'voided_voucher';
                    $statusLabel = 'Voucher Voided';
                    $statusBadge = 'secondary';
                    $mismatchCount++;
                } elseif (abs($payAmt - $voucherAmt) > 0.01) {
                    $status = 'amount_mismatch';
                    $statusLabel = 'Amount Mismatch';
                    $statusBadge = 'warning';
                    $mismatchCount++;
                } elseif ($payDate !== $voucherDate) {
                    $status = 'date_mismatch';
                    $statusLabel = 'Date Mismatch';
                    $statusBadge = 'info';
                    $mismatchCount++;
                } else {
                    $status = 'reconciled';
                    $statusLabel = 'Reconciled';
                    $statusBadge = 'success';
                    $reconciledCount++;
                    $reconciledAmount += $payAmt;
                }
            }

            $rows[] = [
                'payment_id'         => $pid,
                'invoice_id'         => (int)$p['invoice_id'],
                'consumer_number'    => $p['consumer_number'] ?: ('INV-' . $p['invoice_id']),
                'invoice_title'      => $p['invoice_title'],
                'student_id'         => (int)($p['student_id'] ?? 0),
                'student_name'       => $p['student_name'] ?: 'Unknown Student',
                'student_roll_no'    => $p['student_roll_no'] ?: '',
                'student_class'      => $p['student_class'] ?: '',
                'payment_date'       => $payDate,
                'payment_method'     => $p['payment_method'],
                'payment_amount'     => round($payAmt, 2),
                'voucher_no'         => $voucherNo,
                'voucher_date'       => $voucherDate,
                'voucher_amount'     => round($voucherAmt, 2),
                'voucher_status'     => $voucherStatus,
                'voucher_type'       => $voucherType,
                'variance'           => $variance,
                'status'             => $status,
                'status_label'       => $statusLabel,
                'status_badge'       => $statusBadge,
            ];
        }

        $reconciliationRate = $totalPaymentsCount > 0 ? round(($reconciledCount / $totalPaymentsCount) * 100, 1) : 100.0;

        return [
            'start_date'            => $startDate,
            'end_date'              => $endDate,
            'total_payments_count'  => $totalPaymentsCount,
            'total_payments_amount' => round($totalPaymentsAmount, 2),
            'total_vouchers_amount' => round($totalVouchersAmount, 2),
            'reconciled_count'      => $reconciledCount,
            'reconciled_amount'     => round($reconciledAmount, 2),
            'missing_count'         => $missingCount,
            'missing_amount'        => round($missingAmount, 2),
            'duplicate_count'       => $duplicateCount,
            'mismatch_count'        => $mismatchCount,
            'reconciliation_rate'   => $reconciliationRate,
            'rows'                  => $rows
        ];
    }
}
