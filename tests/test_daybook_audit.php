<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/DaybookService.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

function daybookAuditExpect(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: {$message}");
    }
    echo "  [PASS] {$message}\n";
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIdA = 0;
$institutionIdB = 0;
$actorUserId = 0;
$exitCode = 0;

echo "=== Running Daybook & Accounting Audit Verification Suite ===\n";

try {
    // 1. Setup isolated institutions and users
    $instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $nameA = "DEV_TEST Daybook Audit A {$suffix}";
    $emailA = "daybook_audit_a_{$suffix}@example.invalid";
    $instStmt->bind_param('ss', $nameA, $emailA);
    $instStmt->execute();
    $institutionIdA = (int)$instStmt->insert_id;

    $nameB = "DEV_TEST Daybook Audit B {$suffix}";
    $emailB = "daybook_audit_b_{$suffix}@example.invalid";
    $instStmt->bind_param('ss', $nameB, $emailB);
    $instStmt->execute();
    $institutionIdB = (int)$instStmt->insert_id;
    $instStmt->close();

    $uStmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role) VALUES (?, ?, ?, 'hash', 'accountant')");
    $uName = "acct_{$suffix}";
    $uEmail = "acct_{$suffix}@example.invalid";
    $uStmt->bind_param('iss', $institutionIdA, $uName, $uEmail);
    $uStmt->execute();
    $actorUserId = (int)$uStmt->insert_id;
    $uStmt->close();

    $serviceA = new DaybookService($conn, $institutionIdA, $actorUserId);
    $serviceB = new DaybookService($conn, $institutionIdB, 0);

    // 2. Test Account Creation and Update Auditing
    echo "--- Test 1: Account Creation and Update Audit Events ---\n";
    $accRes = $serviceA->saveAccount([
        'account_code' => "CASH_{$suffix}",
        'account_name' => 'Main Cash Drawer',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'opening_balance' => 1500.00,
        'is_cash_account' => 1,
    ]);
    daybookAuditExpect(!empty($accRes['success']), 'Account created successfully');
    $cashAccountId = (int)$accRes['id'];

    $auditStmt = $conn->prepare("
        SELECT action_code, module, actor_category, actor_user_id, target_type, target_id,
               retention_class, severity, changes_json, metadata_json
        FROM audit_events
        WHERE institution_id = ? AND target_type = 'accounting_account' AND target_id = ?
        ORDER BY id DESC LIMIT 1
    ");
    $targetIdStr = (string)$cashAccountId;
    $auditStmt->bind_param('is', $institutionIdA, $targetIdStr);
    $auditStmt->execute();
    $accCreatedAudit = $auditStmt->get_result()->fetch_assoc();
    $auditStmt->close();

    daybookAuditExpect($accCreatedAudit !== null, 'Audit record exists for account creation');
    daybookAuditExpect($accCreatedAudit['action_code'] === 'ACCOUNTING_ACCOUNT_CREATED', 'Action code is ACCOUNTING_ACCOUNT_CREATED');
    daybookAuditExpect($accCreatedAudit['module'] === 'finance', 'Module is finance');
    daybookAuditExpect((int)$accCreatedAudit['actor_user_id'] === $actorUserId, 'Actor user ID correctly attributed');
    daybookAuditExpect($accCreatedAudit['retention_class'] === 'critical', 'Retention class is critical');

    // Update account name
    $updRes = $serviceA->saveAccount([
        'account_id' => $cashAccountId,
        'account_code' => "CASH_{$suffix}",
        'account_name' => 'Petty Cash Drawer',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'opening_balance' => 1500.00,
        'is_cash_account' => 1,
    ]);
    daybookAuditExpect(!empty($updRes['success']), 'Account updated successfully');

    $auditStmt = $conn->prepare("
        SELECT action_code, changes_json FROM audit_events
        WHERE institution_id = ? AND target_type = 'accounting_account' AND target_id = ?
        ORDER BY id DESC LIMIT 1
    ");
    $auditStmt->bind_param('is', $institutionIdA, $targetIdStr);
    $auditStmt->execute();
    $accUpdatedAudit = $auditStmt->get_result()->fetch_assoc();
    $auditStmt->close();

    daybookAuditExpect($accUpdatedAudit['action_code'] === 'ACCOUNTING_ACCOUNT_UPDATED', 'Action code is ACCOUNTING_ACCOUNT_UPDATED');
    $changes = json_decode($accUpdatedAudit['changes_json'], true);
    daybookAuditExpect(($changes['before']['account_name'] ?? '') === 'Main Cash Drawer', 'Safe before state recorded');
    daybookAuditExpect(($changes['after']['account_name'] ?? '') === 'Petty Cash Drawer', 'Safe after state recorded');

    // Create Income account for balanced vouchers
    $incRes = $serviceA->saveAccount([
        'account_code' => "FEE_INC_{$suffix}",
        'account_name' => 'General Fee Income',
        'account_type' => 'income',
        'normal_balance' => 'credit',
        'opening_balance' => 0.00,
    ]);
    daybookAuditExpect(!empty($incRes['success']), 'Income account created');
    $incomeAccountId = (int)$incRes['id'];

    // 3. Test Voucher Type Creation and Update Auditing
    echo "--- Test 2: Voucher Type Creation and Update Audit Events ---\n";
    $typeCode = "CRV" . substr($suffix, 0, 4);
    $vtRes = $serviceA->saveVoucherType([
        'type_code' => $typeCode,
        'label' => 'Cash Receipt Voucher',
        'prefix' => "CRV-{$suffix}",
        'affects_cashbook' => 1,
        'affects_bankbook' => 0,
    ]);
    daybookAuditExpect(!empty($vtRes['success']), 'Voucher type created successfully');
    $voucherTypeId = (int)$vtRes['id'];

    $targetVtId = (string)$voucherTypeId;
    $vtAudit = $conn->query("
        SELECT action_code, target_type, target_id, retention_class, metadata_json
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND target_type = 'accounting_voucher_type' AND target_id = '{$targetVtId}'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    daybookAuditExpect($vtAudit['action_code'] === 'ACCOUNTING_VOUCHER_TYPE_CREATED', 'Action code is ACCOUNTING_VOUCHER_TYPE_CREATED');
    daybookAuditExpect($vtAudit['retention_class'] === 'critical', 'Voucher type retention is critical');

    // Update voucher type label
    $vtUpd = $serviceA->saveVoucherType([
        'voucher_type_id' => $voucherTypeId,
        'type_code' => $typeCode,
        'label' => 'Cash Receipt Voucher Updated',
        'prefix' => "CRV-{$suffix}",
        'affects_cashbook' => 1,
        'affects_bankbook' => 0,
    ]);
    daybookAuditExpect(!empty($vtUpd['success']), 'Voucher type updated successfully: ' . ($vtUpd['message'] ?? ''));
    $vtUpdAudit = $conn->query("
        SELECT action_code, changes_json FROM audit_events
        WHERE institution_id = {$institutionIdA} AND target_type = 'accounting_voucher_type' AND target_id = '{$targetVtId}'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    daybookAuditExpect($vtUpdAudit['action_code'] === 'ACCOUNTING_VOUCHER_TYPE_UPDATED', 'Action code is ACCOUNTING_VOUCHER_TYPE_UPDATED');
    $vtChanges = json_decode($vtUpdAudit['changes_json'], true);
    daybookAuditExpect(($vtChanges['before']['label'] ?? '') === 'Cash Receipt Voucher', 'Before label recorded');
    daybookAuditExpect(($vtChanges['after']['label'] ?? '') === 'Cash Receipt Voucher Updated', 'After label recorded');

    // 4. Test Account Mapping Auditing (Create, Update, Remove)
    echo "--- Test 3: Account Mapping Create, Update, Remove Audit Events ---\n";
    $mapCreate = $serviceA->saveAccountMapping('fee_cash', $cashAccountId);
    daybookAuditExpect($mapCreate, 'Account mapping created');

    $mapAudit1 = $conn->query("
        SELECT action_code, target_type, target_id, changes_json, metadata_json
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND target_type = 'accounting_account_mapping' AND target_id = 'fee_cash'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    daybookAuditExpect($mapAudit1['action_code'] === 'ACCOUNTING_ACCOUNT_MAPPING_CREATED', 'Action code is ACCOUNTING_ACCOUNT_MAPPING_CREATED');

    // Update mapping to a different account (e.g. create a 2nd cash account)
    $cash2Res = $serviceA->saveAccount([
        'account_code' => "CASH2_{$suffix}",
        'account_name' => 'Secondary Cash',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'opening_balance' => 0.00,
        'is_cash_account' => 1,
    ]);
    $cash2Id = (int)$cash2Res['id'];
    $mapUpdate = $serviceA->saveAccountMapping('fee_cash', $cash2Id);
    daybookAuditExpect($mapUpdate, 'Account mapping updated');

    $mapAudit2 = $conn->query("
        SELECT action_code, changes_json FROM audit_events
        WHERE institution_id = {$institutionIdA} AND target_type = 'accounting_account_mapping' AND target_id = 'fee_cash'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    daybookAuditExpect($mapAudit2['action_code'] === 'ACCOUNTING_ACCOUNT_MAPPING_UPDATED', 'Action code is ACCOUNTING_ACCOUNT_MAPPING_UPDATED');
    $mapChanges = json_decode($mapAudit2['changes_json'], true);
    daybookAuditExpect((int)$mapChanges['account_id']['before'] === $cashAccountId, 'Previous account ID in changes');
    daybookAuditExpect((int)$mapChanges['account_id']['after'] === $cash2Id, 'New account ID in changes');

    // Remove mapping
    $mapRemove = $serviceA->saveAccountMapping('fee_cash', null);
    daybookAuditExpect($mapRemove, 'Account mapping removed');
    $mapAudit3 = $conn->query("
        SELECT action_code, changes_json FROM audit_events
        WHERE institution_id = {$institutionIdA} AND target_type = 'accounting_account_mapping' AND target_id = 'fee_cash'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    daybookAuditExpect($mapAudit3['action_code'] === 'ACCOUNTING_ACCOUNT_MAPPING_REMOVED', 'Action code is ACCOUNTING_ACCOUNT_MAPPING_REMOVED');

    // Restore mapping for fee_cash and fee_income
    $serviceA->saveAccountMapping('fee_cash', $cashAccountId);
    $serviceA->saveAccountMapping('fee_income', $incomeAccountId);

    // 5. Test Voucher Posting Auditing
    echo "--- Test 4: Voucher Posting Audit Event ---\n";
    $postDate = date('Y-m-d');
    $entries = [
        ['account_id' => $cashAccountId, 'debit' => 2500.00, 'credit' => 0.00, 'description' => 'Collected fees'],
        ['account_id' => $incomeAccountId, 'debit' => 0.00, 'credit' => 2500.00, 'description' => 'Tuition income'],
    ];
    $postRes = $serviceA->postVoucher($typeCode, $postDate, $entries, 'Manual Fee Receipt Voucher', $actorUserId);
    daybookAuditExpect(!empty($postRes['success']), 'Voucher posted successfully');
    $voucherId = (int)$postRes['voucher_id'];

    $vAudit = $conn->query("
        SELECT action_code, target_type, target_id, retention_class, metadata_json, summary
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND target_type = 'accounting_voucher' AND target_id = '{$voucherId}'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    daybookAuditExpect($vAudit['action_code'] === 'ACCOUNTING_VOUCHER_POSTED', 'Action code is ACCOUNTING_VOUCHER_POSTED');
    daybookAuditExpect($vAudit['retention_class'] === 'critical', 'Voucher posting retention is critical');
    $vMeta = json_decode($vAudit['metadata_json'], true);
    daybookAuditExpect((int)$vMeta['entry_count'] === 2, 'Entry count recorded in metadata');
    daybookAuditExpect(abs((float)$vMeta['balanced_total'] - 2500.00) < 0.01, 'Balanced total recorded in metadata');

    // 6. Test Admission Form Voucher Voiding Auditing
    echo "--- Test 5: Admission Form Voucher Void Audit Event ---\n";
    // Post an admission form voucher first
    $afvPost = $serviceA->postVoucher($typeCode, $postDate, $entries, 'Admission form collection', $actorUserId, 'admission_form_voucher', 99881);
    daybookAuditExpect(!empty($afvPost['success']), 'Admission form collection voucher posted');
    $afvVoucherId = (int)$afvPost['voucher_id'];

    // Now void it with manageTransaction = true
    $afvVoid = $serviceA->voidAdmissionFormCollectionVoucher(99881, 'Mistaken collection entry', true, $actorUserId);
    daybookAuditExpect(!empty($afvVoid['success']), 'Admission form voucher voided');
    daybookAuditExpect(($afvVoid['action'] ?? '') === 'voided', 'Action reported as voided');

    $afvVoidAudit = $conn->query("
        SELECT action_code, target_type, target_id, changes_json, metadata_json
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND target_type = 'accounting_voucher' AND target_id = '{$afvVoucherId}'
          AND action_code = 'ACCOUNTING_VOUCHER_VOIDED'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    daybookAuditExpect($afvVoidAudit !== null, 'Audit record exists for admission form voucher void');
    daybookAuditExpect($afvVoidAudit['action_code'] === 'ACCOUNTING_VOUCHER_VOIDED', 'Action code is ACCOUNTING_VOUCHER_VOIDED');
    $afvChanges = json_decode($afvVoidAudit['changes_json'], true);
    daybookAuditExpect(($afvChanges['status']['before'] ?? '') === 'posted', 'Status transition before: posted');
    daybookAuditExpect(($afvChanges['status']['after'] ?? '') === 'void', 'Status transition after: void');

    // 7. Test Fee Payment Voucher Voiding Auditing with manageTransaction = false (Nested Transaction)
    echo "--- Test 6: Fee Payment Voucher Void Audit Event (Nested Transaction) ---\n";
    $payPost = $serviceA->postVoucher($typeCode, $postDate, $entries, 'Fee collection payment', $actorUserId, 'fee_payment', 77661);
    daybookAuditExpect(!empty($payPost['success']), 'Fee collection voucher posted');
    $payVoucherId = (int)$payPost['voucher_id'];

    // Outer transaction simulator
    $conn->begin_transaction();
    $nestedVoid = $serviceA->voidFeePaymentVoucher(77661, 'Payment reversed by admin', false, $actorUserId);
    daybookAuditExpect(!empty($nestedVoid['success']), 'Nested fee payment voucher void returned success');
    $conn->commit();

    $payVoidAudit = $conn->query("
        SELECT action_code, target_type, target_id, changes_json, metadata_json
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND target_type = 'accounting_voucher' AND target_id = '{$payVoucherId}'
          AND action_code = 'ACCOUNTING_VOUCHER_VOIDED'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    daybookAuditExpect($payVoidAudit !== null, 'Audit record exists for fee payment voucher void');
    daybookAuditExpect($payVoidAudit['action_code'] === 'ACCOUNTING_VOUCHER_VOIDED', 'Action code is ACCOUNTING_VOUCHER_VOIDED');

    // 8. Test Rollback on Audit Failure
    echo "--- Test 7: Mutation Rollback on Audit Writer Failure ---\n";
    $failingAuditService = new class implements AuditEventWriterInterface {
        public function record(array $event): bool {
            return false; // simulate audit writer failure
        }
    };
    $failingDaybookService = new DaybookService($conn, $institutionIdA, $actorUserId, $failingAuditService);

    // Attempt to save an account with failing audit
    $failAccCode = "FAIL_" . substr($suffix, 0, 4);
    $failAccRes = $failingDaybookService->saveAccount([
        'account_code' => $failAccCode,
        'account_name' => 'Failing Account',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'opening_balance' => 100.00,
    ]);
    daybookAuditExpect(empty($failAccRes['success']), 'Account save rejected when audit write fails');
    $uncommittedAcc = $conn->query("SELECT id FROM accounting_accounts WHERE institution_id = {$institutionIdA} AND account_code = '{$failAccCode}'")->fetch_assoc();
    daybookAuditExpect($uncommittedAcc === null, 'Account mutation rolled back cleanly upon audit failure');

    // Attempt to post a voucher with failing audit
    $failVoucherRes = $failingDaybookService->postVoucher($typeCode, $postDate, $entries, 'Should fail voucher', $actorUserId, 'dev_test', 99999);
    daybookAuditExpect(empty($failVoucherRes['success']), 'Voucher posting rejected when audit write fails');
    $uncommittedVoucher = $conn->query("SELECT id FROM accounting_vouchers WHERE institution_id = {$institutionIdA} AND source_module = 'dev_test' AND source_id = 99999")->fetch_assoc();
    daybookAuditExpect($uncommittedVoucher === null, 'Voucher posting rolled back cleanly upon audit failure');

    // 9. Multi-Tenant Isolation of Audit Records
    echo "--- Test 8: Multi-Tenant Boundary Isolation ---\n";
    $tenantBAuditCount = (int)$conn->query("
        SELECT COUNT(*) as cnt FROM audit_events WHERE institution_id = {$institutionIdB}
    ")->fetch_assoc()['cnt'];
    daybookAuditExpect($tenantBAuditCount === 0, 'Zero audit events leaked to Tenant B');

    echo "\n>>> ALL DAYBOOK & ACCOUNTING AUDIT TESTS PASSED <<<\n";
} catch (Throwable $e) {
    echo "\n[FAIL] Exception: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    $exitCode = 1;
} finally {
    // Teardown
    foreach ([$institutionIdA, $institutionIdB] as $tId) {
        if ($tId > 0) {
            $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_accounts WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM audit_events WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM users WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM institutions WHERE id = {$tId}");
        }
    }
    echo "Teardown complete.\n";
}

exit($exitCode);
