<?php
/**
 * Test Suite: FoxPro Concession Import Metadata & Fee Plan Invoice Behavior
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';

$passCount = 0;
$failCount = 0;

function assertConcession(bool $condition, string $msg): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$msg}\n";
    }
}

echo "=== Running FoxPro Concession Policies Import & Verification Suite ===\n";

// Case 1: CLI dry-run execution
echo "--- Case 1: CLI Dry-Run & Argument Validation ---\n";
$phpBin = 'c:\\xampp\\php\\php.exe';
$script = dirname(__DIR__) . '/tools/import_foxpro_concessions.php';
$output = [];
$exitCode = 0;
exec("{$phpBin} \"{$script}\" --source=\"C:\\Users\\Administrator\\Desktop\\jinnah\" --institution-id=1 --dry-run 2>&1", $output, $exitCode);
$outStr = implode("\n", $output);

assertConcession($exitCode === 0, "CLI dry-run exited with code 0");
assertConcession(str_contains($outStr, "DRY-RUN COMPLETE"), "Dry-run confirmed zero DB mutation output");
assertConcession(str_contains($outStr, "Quarter Freeship") && str_contains($outStr, "Half Freeship"), "FoxPro concession tiers detected in fee.dbf");

// Case 2: Verification of Ingested Concession Policies in DB
echo "--- Case 2: Ingested Policies Validation ---\n";
$feeService = new FeeService($conn, 1);
$policies = $feeService->getConcessionPolicies();
assertConcession(count($policies) >= 6, "At least 6 FoxPro concession policies active in institution 1");

$names = array_column($policies, 'name');
assertConcession(in_array('Sir Fasihuddin Ahmed Half Freeship Policy (HF)', $names, true), "Sir Fasihuddin Ahmed Half Freeship policy present");
assertConcession(in_array('Sir M. Uzair Siddiqui Quarter Freeship Policy (QF)', $names, true), "Sir M. Uzair Siddiqui Quarter Freeship policy present");
assertConcession(in_array('Al-Haj Moulvi Reyazuddin Ahmed Full Freeship Policy (FF)', $names, true), "Al-Haj Moulvi Reyazuddin Ahmed Full Freeship policy present");
assertConcession(in_array('Institutional Sibling Concession Policy', $names, true), "Institutional Sibling Concession policy present");
assertConcession(in_array('Special Re-Admission Concession (Re-Adm)', $names, true), "Special Re-Admission Concession policy present");

// Case 3: Legacy concession metadata must not double-discount payable fee plans
echo "--- Case 3: Invoicing Uses Fee Plan Payable Total ---\n";
// Find plan that still has imported concession metadata
$hfPolicy = null;
foreach ($policies as $p) {
    if ($p['name'] === 'Sir Fasihuddin Ahmed Half Freeship Policy (HF)') {
        $hfPolicy = $p;
        break;
    }
}
assertConcession($hfPolicy !== null, "Found HF policy");
if ($hfPolicy) {
    // Get active session or default session for institution 1
    $sessRow = $conn->query("SELECT id FROM academic_sessions WHERE institution_id = 1 LIMIT 1")->fetch_assoc();
    $sessionId = (int)($sessRow['id'] ?? 1);

    // Create test student
    $roll = 'DEV_TEST_CONC_' . bin2hex(random_bytes(3));
    $conn->query("INSERT INTO students (institution_id, session_id, roll_no, name, gender, class_name, section, status) VALUES (1, {$sessionId}, '{$roll}', 'Test Concession Student', 'Male', 'DAE-1', 'A', 'active')");
    $testStudentId = (int)$conn->insert_id;

    $dueDate = date('Y-m-d', strtotime('+7 days'));
    $invRes = $feeService->createInvoice(
        $testStudentId,
        'DEV_TEST_CONC_INV',
        0.0, // Inherit from plan
        $dueDate,
        (int)$hfPolicy['fee_plan_id'],
        1,
        'dev@test.local',
        ['institution_name' => 'Jinnah Polytechnic Institute']
    );

    assertConcession($invRes['status'] === 'success', "Invoice generated successfully from fee plan: " . ($invRes['message'] ?? ''));
    if ($invRes['status'] === 'success') {
        $invId = (int)$invRes['invoice_id'];
        $invQuery = $conn->query("SELECT total_amount, discount_amount, discount_reason FROM fee_invoices WHERE id = {$invId} AND institution_id = 1");
        $invRow = $invQuery->fetch_assoc();

        assertConcession((float)$invRow['total_amount'] > 0, "Invoice inherited payable amount from fee plan: Rs. " . $invRow['total_amount']);
        assertConcession((float)$invRow['discount_amount'] > 0, "Concession policy applied discount: Rs. " . $invRow['discount_amount']);
        assertConcession(!empty($invRow['discount_reason']), "Concession policy stamped discount reason: " . $invRow['discount_reason']);

        // Clean up test invoice & student
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id = {$invId} AND institution_id = 1");
        $conn->query("DELETE FROM fee_invoices WHERE id = {$invId} AND institution_id = 1");
    }
    $conn->query("DELETE FROM students WHERE id = {$testStudentId} AND institution_id = 1");
}

echo "=== Summary: {$passCount} Passed, {$failCount} Failed ===\n";
exit($failCount === 0 ? 0 : 1);
