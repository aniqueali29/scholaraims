<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeSettingsService.php';
require_once __DIR__ . '/../includes/FeeConcessionService.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

function feeSettingsAuditExpect(bool $condition, string $message): void {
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

echo "=== Running Fee Settings, Bank & Concession Audit Verification Suite ===\n";

try {
    // 1. Setup isolated institutions and users
    $instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, bank_name, account_title, account_number) VALUES (?, ?, 'approved', 'Old Bank', 'Old Title', '1111222233334444')");
    $nameA = "DEV_TEST Fee Audit A {$suffix}";
    $emailA = "fee_audit_a_{$suffix}@example.invalid";
    $instStmt->bind_param('ss', $nameA, $emailA);
    $instStmt->execute();
    $institutionIdA = (int)$instStmt->insert_id;

    $nameB = "DEV_TEST Fee Audit B {$suffix}";
    $emailB = "fee_audit_b_{$suffix}@example.invalid";
    $instStmt->bind_param('ss', $nameB, $emailB);
    $instStmt->execute();
    $institutionIdB = (int)$instStmt->insert_id;
    $instStmt->close();

    $uStmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role, name) VALUES (?, ?, ?, 'hash', 'admin', 'DEV_TEST Finance')");
    $uName = "fee_admin_{$suffix}";
    $uEmail = "fee_admin_{$suffix}@example.invalid";
    $uStmt->bind_param('iss', $institutionIdA, $uName, $uEmail);
    $uStmt->execute();
    $actorUserId = (int)$uStmt->insert_id;
    $uStmt->close();

    // Classes and fee plan for Inst A
    $cStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, 'Grade 10', NULL, 1, 1)");
    $cStmt->bind_param('i', $institutionIdA);
    $cStmt->execute();
    $cStmt->close();

    $secStmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, 'Grade 10', 'A', 1)");
    $secStmt->bind_param('i', $institutionIdA);
    $secStmt->execute();
    $secStmt->close();

    $planStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, total_amount, plan_type, is_active) VALUES (?, ?, 5000.00, 'tuition', 1)");
    $planName = "DEV_TEST Plan {$suffix}";
    $planStmt->bind_param('is', $institutionIdA, $planName);
    $planStmt->execute();
    $planIdA = (int)$planStmt->insert_id;
    $planStmt->close();

    $settingsSvcA = (new FeeSettingsService($conn, $institutionIdA))->setActorUserId($actorUserId);
    $concessionSvcA = (new FeeConcessionService($conn, $institutionIdA))->setActorUserId($actorUserId);

    // 2. Test Finance Settings Update Auditing
    echo "--- Test 1: saveFinanceSettings Audit Event ---\n";
    $finRes = $settingsSvcA->saveFinanceSettings([
        'enable_sms' => 1,
        'messaging_mode' => 'sms',
        'enable_sms_fees' => 1,
        'late_fee_type' => 'fixed',
        'late_fee_value' => 250.00,
        'late_fee_grace_days' => 5,
        'late_fee_enabled' => 1,
        'bank_name' => 'National Bank',
        'account_title' => 'Tuition Fees Collection',
        'account_number' => '1234567890123456',
        'registration_fee' => 1500.00,
        'actor_user_id' => $actorUserId,
    ]);
    feeSettingsAuditExpect($finRes['status'] === 'success', 'saveFinanceSettings completed successfully: ' . ($finRes['message'] ?? ''));

    $finAudit = $conn->query("
        SELECT action_code, module, actor_category, actor_user_id, target_type, target_id,
               retention_class, severity, changes_json, metadata_json
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND action_code = 'FINANCE_SETTINGS_UPDATED'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    feeSettingsAuditExpect($finAudit !== null, 'Audit record exists for FINANCE_SETTINGS_UPDATED');
    feeSettingsAuditExpect($finAudit['module'] === 'finance', 'Module is finance');
    feeSettingsAuditExpect((int)$finAudit['actor_user_id'] === $actorUserId, 'Actor user ID matches administrator');
    feeSettingsAuditExpect($finAudit['retention_class'] === 'critical', 'Retention class is critical');
    feeSettingsAuditExpect($finAudit['severity'] === 'warning', 'Severity is warning');

    $finChanges = json_decode($finAudit['changes_json'], true);
    feeSettingsAuditExpect(isset($finChanges['late_fee_enabled']), 'late_fee_enabled tracked in changes');
    feeSettingsAuditExpect(isset($finChanges['bank_name']), 'bank_name tracked in changes');
    feeSettingsAuditExpect(isset($finChanges['account_number']), 'account_number tracked in changes');
    // Verify bank account number masking
    feeSettingsAuditExpect(strpos($finChanges['account_number']['to'], '1234567890') === false, 'Full bank account number is not exposed in changes');
    feeSettingsAuditExpect(substr($finChanges['account_number']['to'], -4) === '3456', 'Bank account masked with trailing 4 digits');
    feeSettingsAuditExpect(str_starts_with($finChanges['account_number']['to'], '****'), 'Bank account masked with leading asterisks');

    // 3. Test Voucher Bank Settings Update Auditing
    echo "--- Test 2: saveVoucherBankSettings Audit Event ---\n";
    $bankRes = $settingsSvcA->saveVoucherBankSettings([
        'bank_name' => 'Meezan Bank Ltd',
        'account_title' => 'School General Fund',
        'account_number' => '9876543210987654',
        'actor_user_id' => $actorUserId,
    ]);
    feeSettingsAuditExpect($bankRes['status'] === 'success', 'saveVoucherBankSettings completed successfully');

    $bankAudit = $conn->query("
        SELECT action_code, module, actor_user_id, target_type, target_id,
               retention_class, severity, changes_json
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND action_code = 'FINANCE_BANK_SETTINGS_UPDATED'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    feeSettingsAuditExpect($bankAudit !== null, 'Audit record exists for FINANCE_BANK_SETTINGS_UPDATED');
    feeSettingsAuditExpect($bankAudit['target_type'] === 'institution_bank_settings', 'Target type is institution_bank_settings');
    $bankChanges = json_decode($bankAudit['changes_json'], true);
    feeSettingsAuditExpect($bankChanges['bank_name']['to'] === 'Meezan Bank Ltd', 'bank_name to value matches');
    feeSettingsAuditExpect(substr($bankChanges['account_number']['to'], -4) === '7654', 'Bank account number masked in voucher bank audit');

    // 4. Test Challan Print Settings Update Auditing
    echo "--- Test 3: saveChallanPrintSettings Audit Event ---\n";
    $printRes = $settingsSvcA->saveChallanPrintSettings([
        'challan_instructions' => 'Payment due by 10th of every month.',
        'challan_copy_labels' => "Bank Copy\nInstitute Copy\nStudent Copy",
        'challan_line_padding' => 2,
        'challan_serial_pattern' => 'CH-{YEAR}-{SEQ_PAD4}',
        'challan_sequence_scope' => 'institution',
        'late_fee_type' => 'fixed',
        'late_fee_value' => 300.00,
        'late_fee_grace_days' => 7,
        'late_fee_enabled' => 1,
        'late_fee_apply_on_print' => 1,
        'billing_cycle_start_month' => 8,
        'billing_final_settlement_month' => 5,
        'billing_default_due_days' => 17,
        'billing_final_settlement_enabled' => 0,
        'billing_catch_up_policy' => 'all_due_charges',
        'actor_user_id' => $actorUserId,
    ]);
    feeSettingsAuditExpect($printRes['status'] === 'success', 'saveChallanPrintSettings completed successfully');

    $printAudit = $conn->query("
        SELECT action_code, module, target_type, changes_json
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND action_code = 'CHALLAN_PRINT_SETTINGS_UPDATED'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    feeSettingsAuditExpect($printAudit !== null, 'Audit record exists for CHALLAN_PRINT_SETTINGS_UPDATED');
    feeSettingsAuditExpect($printAudit['target_type'] === 'challan_print_settings', 'Target type is challan_print_settings');
    $printChanges = json_decode($printAudit['changes_json'], true);
    feeSettingsAuditExpect(isset($printChanges['challan_instructions']), 'challan_instructions diff captured');
    feeSettingsAuditExpect(isset($printChanges['challan_serial_pattern']), 'challan_serial_pattern diff captured');
    feeSettingsAuditExpect((int)$printChanges['challan_line_padding']['to'] === 2, 'challan_line_padding updated to 2');
    feeSettingsAuditExpect((int)$printChanges['billing_cycle_start_month']['to'] === 8, 'billing cycle start month captured in audit');
    feeSettingsAuditExpect((int)$printChanges['billing_final_settlement_month']['to'] === 5, 'final settlement month captured in audit');
    feeSettingsAuditExpect((int)$printChanges['billing_default_due_days']['to'] === 17, 'default due period captured in audit');
    feeSettingsAuditExpect((int)$printChanges['billing_final_settlement_enabled']['to'] === 0, 'final settlement toggle captured in audit');
    feeSettingsAuditExpect($printChanges['billing_catch_up_policy']['to'] === 'all_due_charges', 'catch-up policy captured in audit');

    $savedBillingSettings = $settingsSvcA->getFinanceSettings();
    feeSettingsAuditExpect((int)$savedBillingSettings['billing_cycle_start_month'] === 8, 'billing cycle start month persisted');
    feeSettingsAuditExpect((int)$savedBillingSettings['billing_final_settlement_month'] === 5, 'final settlement month persisted');
    feeSettingsAuditExpect((int)$savedBillingSettings['billing_default_due_days'] === 17, 'default due period persisted');
    feeSettingsAuditExpect((int)$savedBillingSettings['billing_final_settlement_enabled'] === 0, 'final settlement toggle persisted');
    feeSettingsAuditExpect($savedBillingSettings['billing_catch_up_policy'] === 'all_due_charges', 'catch-up policy persisted');

    $invalidBilling = $settingsSvcA->saveChallanPrintSettings([
        'billing_cycle_start_month' => 13,
        'actor_user_id' => $actorUserId,
    ]);
    feeSettingsAuditExpect($invalidBilling['status'] === 'error', 'invalid billing month rejected');
    feeSettingsAuditExpect((int)$settingsSvcA->getFinanceSettings()['billing_cycle_start_month'] === 8, 'invalid billing settings did not mutate saved policy');

    $settingsSvcB = new FeeSettingsService($conn, $institutionIdB);
    $tenantBDefaults = $settingsSvcB->getFinanceSettings();
    feeSettingsAuditExpect((int)$tenantBDefaults['billing_cycle_start_month'] === 7, 'second tenant retains default billing start month');
    feeSettingsAuditExpect((int)$tenantBDefaults['billing_final_settlement_month'] === 4, 'second tenant retains default final settlement month');
    feeSettingsAuditExpect((int)$tenantBDefaults['billing_default_due_days'] === 15, 'second tenant retains default due period');

    // 5. Test Concession Policy Creation Auditing
    echo "--- Test 4: saveConcessionPolicy (Create) Audit Event ---\n";
    $policyName = "Merit Concession {$suffix}";
    $concCreateRes = $concessionSvcA->saveConcessionPolicy($planIdA, $policyName, 'percent', 25.0, 'Top 5% students', true);
    feeSettingsAuditExpect($concCreateRes['status'] === 'success', 'saveConcessionPolicy create completed successfully');
    $policyId = (int)$concCreateRes['policy_id'];
    feeSettingsAuditExpect($policyId > 0, 'Created policy ID > 0');

    $concCreateAudit = $conn->query("
        SELECT action_code, module, actor_user_id, target_type, target_id, target_label,
               retention_class, severity, changes_json
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND action_code = 'FEE_CONCESSION_POLICY_CREATED'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    feeSettingsAuditExpect($concCreateAudit !== null, 'Audit record exists for FEE_CONCESSION_POLICY_CREATED');
    feeSettingsAuditExpect($concCreateAudit['target_type'] === 'fee_concession_policy', 'Target type is fee_concession_policy');
    feeSettingsAuditExpect((int)$concCreateAudit['target_id'] === $policyId, 'Target ID matches created policy ID');
    feeSettingsAuditExpect($concCreateAudit['target_label'] === $policyName, 'Target label matches policy name');
    feeSettingsAuditExpect($concCreateAudit['severity'] === 'notice', 'Severity is notice');

    // 6. Test Concession Policy Update Auditing
    echo "--- Test 5: saveConcessionPolicy (Update) Audit Event ---\n";
    $updatedPolicyName = "Merit Concession Revised {$suffix}";
    $concUpdRes = $concessionSvcA->saveConcessionPolicy($planIdA, $updatedPolicyName, 'fixed', 600.0, 'Revised Criteria', true, $policyId);
    feeSettingsAuditExpect($concUpdRes['status'] === 'success', 'saveConcessionPolicy update completed successfully');

    $concUpdAudit = $conn->query("
        SELECT action_code, target_type, target_id, target_label, changes_json
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND action_code = 'FEE_CONCESSION_POLICY_UPDATED'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    feeSettingsAuditExpect($concUpdAudit !== null, 'Audit record exists for FEE_CONCESSION_POLICY_UPDATED');
    feeSettingsAuditExpect((int)$concUpdAudit['target_id'] === $policyId, 'Target ID matches updated policy ID');
    $concUpdChanges = json_decode($concUpdAudit['changes_json'], true);
    feeSettingsAuditExpect($concUpdChanges['discount_type']['from'] === 'percent', 'discount_type before: percent');
    feeSettingsAuditExpect($concUpdChanges['discount_type']['to'] === 'fixed', 'discount_type after: fixed');
    feeSettingsAuditExpect((float)$concUpdChanges['discount_value']['to'] === 600.0, 'discount_value after: 600.0');

    // 7. Test Concession Policy Toggle Auditing
    echo "--- Test 6: toggleConcessionPolicy Audit Event ---\n";
    $toggleRes = $concessionSvcA->toggleConcessionPolicy($policyId);
    feeSettingsAuditExpect($toggleRes['status'] === 'success' && $toggleRes['is_active'] === 0, 'toggleConcessionPolicy disabled policy');

    $toggleAudit = $conn->query("
        SELECT action_code, target_type, target_id, changes_json
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND action_code = 'FEE_CONCESSION_POLICY_TOGGLED'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    feeSettingsAuditExpect($toggleAudit !== null, 'Audit record exists for FEE_CONCESSION_POLICY_TOGGLED');
    $toggleChanges = json_decode($toggleAudit['changes_json'], true);
    feeSettingsAuditExpect((int)$toggleChanges['is_active']['from'] === 1, 'is_active before: 1');
    feeSettingsAuditExpect((int)$toggleChanges['is_active']['to'] === 0, 'is_active after: 0');

    // 8. Test Concession Policy Deletion Auditing
    echo "--- Test 7: deleteConcessionPolicy Audit Event ---\n";
    $deleteRes = $concessionSvcA->deleteConcessionPolicy($policyId);
    feeSettingsAuditExpect($deleteRes['status'] === 'success', 'deleteConcessionPolicy completed successfully');

    $deleteAudit = $conn->query("
        SELECT action_code, target_type, target_id, severity, changes_json
        FROM audit_events
        WHERE institution_id = {$institutionIdA} AND action_code = 'FEE_CONCESSION_POLICY_DELETED'
        ORDER BY id DESC LIMIT 1
    ")->fetch_assoc();
    feeSettingsAuditExpect($deleteAudit !== null, 'Audit record exists for FEE_CONCESSION_POLICY_DELETED');
    feeSettingsAuditExpect($deleteAudit['severity'] === 'warning', 'Severity is warning on deletion');
    $delChanges = json_decode($deleteAudit['changes_json'], true);
    feeSettingsAuditExpect(isset($delChanges['deleted_policy']), 'Deleted policy snapshot captured');

    // 9. Test Mutation Rollback on Audit Writer Failure
    echo "--- Test 8: Mutation Rollback on Audit Writer Failure ---\n";
    $failingAuditService = new class implements AuditEventWriterInterface {
        public function record(array $event): bool {
            return false; // simulate failure
        }
    };

    $failingSettingsSvc = (new FeeSettingsService($conn, $institutionIdA))->setAuditService($failingAuditService);
    $failingConcessionSvc = (new FeeConcessionService($conn, $institutionIdA))->setAuditService($failingAuditService);

    // 9.1 Fail saveFinanceSettings
    $failFinRes = $failingSettingsSvc->saveFinanceSettings([
        'late_fee_value' => 9999.00,
        'late_fee_enabled' => 1,
    ]);
    feeSettingsAuditExpect($failFinRes['status'] === 'error', 'saveFinanceSettings rejected when audit write fails');
    $gasRow = $conn->query("SELECT late_fee_value FROM global_attendance_settings WHERE institution_id = {$institutionIdA}")->fetch_assoc();
    feeSettingsAuditExpect((float)($gasRow['late_fee_value'] ?? 0) !== 9999.00, 'Finance settings mutation rolled back upon audit failure');

    // 9.2 Fail saveVoucherBankSettings
    $failBankRes = $failingSettingsSvc->saveVoucherBankSettings([
        'bank_name' => 'UNCOMMITTED_BANK',
        'account_title' => 'UNCOMMITTED_TITLE',
        'account_number' => '0000000000',
    ]);
    feeSettingsAuditExpect($failBankRes['status'] === 'error', 'saveVoucherBankSettings rejected when audit write fails');
    $instBankRow = $conn->query("SELECT bank_name FROM institutions WHERE id = {$institutionIdA}")->fetch_assoc();
    feeSettingsAuditExpect(($instBankRow['bank_name'] ?? '') !== 'UNCOMMITTED_BANK', 'Voucher bank mutation rolled back upon audit failure');

    // 9.3 Fail saveChallanPrintSettings
    $failPrintRes = $failingSettingsSvc->saveChallanPrintSettings([
        'challan_instructions' => 'UNCOMMITTED_INSTRUCTIONS',
    ]);
    feeSettingsAuditExpect($failPrintRes['status'] === 'error', 'saveChallanPrintSettings rejected when audit write fails');
    $instPrintRow = $conn->query("SELECT challan_instructions FROM institutions WHERE id = {$institutionIdA}")->fetch_assoc();
    feeSettingsAuditExpect(($instPrintRow['challan_instructions'] ?? '') !== 'UNCOMMITTED_INSTRUCTIONS', 'Challan print mutation rolled back upon audit failure');

    // 9.4 Fail saveConcessionPolicy (create)
    $failConcRes = $failingConcessionSvc->saveConcessionPolicy($planIdA, 'Uncommitted Policy', 'percent', 15.0, 'None');
    feeSettingsAuditExpect($failConcRes['status'] === 'error', 'saveConcessionPolicy rejected when audit write fails');
    $uncommittedPol = $conn->query("SELECT id FROM fee_concession_policies WHERE institution_id = {$institutionIdA} AND name = 'Uncommitted Policy'")->fetch_assoc();
    feeSettingsAuditExpect($uncommittedPol === null, 'Concession policy insert rolled back cleanly upon audit failure');

    // 10. Multi-Tenant Isolation
    echo "--- Test 9: Multi-Tenant Boundary Isolation ---\n";
    $tenantBAuditCount = (int)$conn->query("
        SELECT COUNT(*) as cnt FROM audit_events WHERE institution_id = {$institutionIdB}
    ")->fetch_assoc()['cnt'];
    feeSettingsAuditExpect($tenantBAuditCount === 0, 'Zero audit events leaked to Tenant B');

    echo "\n>>> ALL FEE SETTINGS, BANK & CONCESSION AUDIT TESTS PASSED <<<\n";
} catch (Throwable $e) {
    echo "\n[FAIL] Exception: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    $exitCode = 1;
} finally {
    // 11. Teardown
    echo "\n--- Teardown: Purging Test Fixtures ---\n";
    if ($institutionIdA > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id IN ({$institutionIdA}, {$institutionIdB})");
        $conn->query("DELETE FROM fee_concession_policies WHERE institution_id IN ({$institutionIdA}, {$institutionIdB})");
        $conn->query("DELETE FROM fee_plans WHERE institution_id IN ({$institutionIdA}, {$institutionIdB})");
        $conn->query("DELETE FROM global_attendance_settings WHERE institution_id IN ({$institutionIdA}, {$institutionIdB})");
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id IN ({$institutionIdA}, {$institutionIdB})");
        $conn->query("DELETE FROM academic_classes WHERE institution_id IN ({$institutionIdA}, {$institutionIdB})");
        $conn->query("DELETE FROM users WHERE institution_id IN ({$institutionIdA}, {$institutionIdB})");
        $conn->query("DELETE FROM institutions WHERE id IN ({$institutionIdA}, {$institutionIdB})");
    }
    echo "  [CLEANUP] Test fixtures cleanly purged.\n";
}

exit($exitCode);
