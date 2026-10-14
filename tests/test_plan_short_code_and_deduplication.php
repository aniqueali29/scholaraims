<?php
/**
 * ScholarAIMS - Unit and Integration Tests for Fee Plan Short Code Derivation & Plan Deduplication
 * Verifies fixes for [P1] generic parenthetical prevention & [P2] multi-policy plan deduplication.
 * 
 * Multi-tenant isolation: Creates dedicated temporary test institution and tears it down
 * under both success and failure paths using try/finally and register_shutdown_function.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';

$passCount = 0;
$failCount = 0;

function test_assert(bool $condition, string $message): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$message}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$message}\n";
        throw new RuntimeException("Assertion failed: {$message}");
    }
}

echo "=== Running Plan Short Code & Deduplication Test Suite ===\n";

// -------------------------------------------------------------
// [P1] Test Case 1: Generic Parentheticals Must NOT Become Short Code (Pure Unit)
// -------------------------------------------------------------
echo "\n--- Case 1: Generic Parenthetical Guardrails ---\n";

$monthlyPlan = ['name' => 'Tuition (Monthly)', 'plan_type' => 'monthly', 'concession_name' => ''];
test_assert(StudentService::derivePlanShortCode($monthlyPlan) === 'MON', "Tuition (Monthly) yields 'MON', not 'Monthly'");

$perYearPlan = ['name' => 'Annual Tuition (Per Year)', 'plan_type' => 'tuition', 'concession_name' => ''];
test_assert(StudentService::derivePlanShortCode($perYearPlan) === 'REG', "Annual Tuition (Per Year) yields 'REG', not 'Per Year'");

$meritPlan = ['name' => 'Scholarship Scheme', 'plan_type' => 'scholarship', 'concession_name' => 'Need Based (Merit)'];
test_assert(StudentService::derivePlanShortCode($meritPlan) === 'SCHOL', "Need Based (Merit) yields 'SCHOL', not 'Merit'");

$sbtePlan = ['name' => 'Supplementary Exam (SBTE Registered)', 'plan_type' => 'supplementary', 'concession_name' => ''];
test_assert(StudentService::derivePlanShortCode($sbtePlan) === 'SUPP', "Supplementary Exam (SBTE Registered) yields 'SUPP', not 'SBTE Registered'");

// -------------------------------------------------------------
// [P1] Test Case 2: Canonical Concession Codes Resolved Reliably (Pure Unit)
// -------------------------------------------------------------
echo "\n--- Case 2: Canonical Concession Code Matching ---\n";

$hfPlan = ['name' => 'Sir Fasihuddin Ahmed Scholarship Half Freeship (HF)', 'plan_type' => 'scholarship', 'concession_name' => 'Half Freeship Policy (HF)'];
test_assert(StudentService::derivePlanShortCode($hfPlan) === 'HF', "Half Freeship resolves to 'HF'");

$qfPlan = ['name' => 'Sir M. Uzair Siddiqui Scholarship Quarter Freeship (QF)', 'plan_type' => 'scholarship', 'concession_name' => 'Quarter Freeship Policy (QF)'];
test_assert(StudentService::derivePlanShortCode($qfPlan) === 'QF', "Quarter Freeship resolves to 'QF'");

$ffPlan = ['name' => 'Al-Haj Moulvi Reyazuddin Ahmed Scholarship Full Freeship (FF)', 'plan_type' => 'scholarship', 'concession_name' => 'Full Freeship Policy (FF)'];
test_assert(StudentService::derivePlanShortCode($ffPlan) === 'FF', "Full Freeship resolves to 'FF'");

$reAdmPlan = ['name' => 'Special Re-Admission Fee Package', 'plan_type' => 'custom', 'concession_name' => 'Special Re-Admission Concession (Re-Adm)'];
test_assert(StudentService::derivePlanShortCode($reAdmPlan) === 'Re-Adm', "Re-Admission resolves to 'Re-Adm'");

$siblingPlan = ['name' => 'Annual Tuition Fee', 'plan_type' => 'tuition', 'concession_name' => 'Institutional Sibling Concession Policy'];
test_assert(StudentService::derivePlanShortCode($siblingPlan) === 'Sibling', "Sibling concession resolves to 'Sibling'");

$staffPlan = ['name' => 'Regular Admissions Package', 'plan_type' => 'admission', 'concession_name' => 'Institutional Staff Ward Admission Concession'];
test_assert(StudentService::derivePlanShortCode($staffPlan) === 'Staff', "Staff concession resolves to 'Staff'");

$explicitPlan = ['name' => 'Custom Package', 'plan_type' => 'custom', 'short_code' => 'CUSTOM99'];
test_assert(StudentService::derivePlanShortCode($explicitPlan) === 'CUSTOM99', "Explicit short_code property takes top precedence");

// -------------------------------------------------------------
// [P2] Test Case 3: DB Constraint & Service-Layer Deduplication Guarantee
// -------------------------------------------------------------
echo "\n--- Case 3: Fee Plan Dropdown Deduplication & DB Unique Constraint ---\n";

$testInstId = null;
$cleanupRun = false;

// Pre-test safety cleanup of any stale DEV_TEST_PlanDedup records
$conn->query("DELETE FROM fee_concession_policies WHERE institution_id IN (SELECT id FROM institutions WHERE institution_name LIKE 'DEV_TEST_PlanDedup_%')");
$conn->query("DELETE FROM fee_plans WHERE institution_id IN (SELECT id FROM institutions WHERE institution_name LIKE 'DEV_TEST_PlanDedup_%')");
$conn->query("DELETE FROM institutions WHERE institution_name LIKE 'DEV_TEST_PlanDedup_%'");

$cleanupFixture = function() use ($conn, &$testInstId, &$cleanupRun) {
    if ($cleanupRun || empty($testInstId)) {
        return;
    }
    $cleanupRun = true;
    try {
        $conn->query("DELETE FROM fee_concession_policies WHERE institution_id = {$testInstId}");
        $conn->query("DELETE FROM fee_plans WHERE institution_id = {$testInstId}");
        $conn->query("DELETE FROM institutions WHERE id = {$testInstId}");
    } catch (Throwable $e) {
        // Suppress errors during emergency shutdown
    }
};

// Guarantee cleanup even on unexpected script termination or fatal errors
register_shutdown_function($cleanupFixture);

try {
    // 1. Create dedicated isolated test institution (Zero pollution of real tenants)
    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $instName = "DEV_TEST_PlanDedup_{$suffix}";
    $instEmail = strtolower($instName) . '@example.invalid';

    $instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $instStmt->bind_param('ss', $instName, $instEmail);
    $instStmt->execute();
    $testInstId = (int)$conn->insert_id;
    $instStmt->close();

    test_assert($testInstId > 0, "Created isolated test institution (ID: {$testInstId})");

    $testPlanName = "DEV_TEST_DEDUP_PLAN_{$suffix}";

    // 2. Insert a single test fee plan
    $pStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, short_code, plan_type, total_amount, is_active) VALUES (?, ?, 'HF', 'scholarship', 50000.00, 1)");
    $pStmt->bind_param("is", $testInstId, $testPlanName);
    $pStmt->execute();
    $testPlanId = (int)$pStmt->insert_id;
    $pStmt->close();

    // 3. Insert primary active concession policy for this plan
    $c1Stmt = $conn->prepare("INSERT INTO fee_concession_policies (institution_id, fee_plan_id, name, discount_type, discount_value, reason, is_active) VALUES (?, ?, 'DEV_TEST Half Freeship Policy (HF)', 'percent', 50.00, 'Primary rule', 1)");
    $c1Stmt->bind_param("ii", $testInstId, $testPlanId);
    $c1Stmt->execute();
    $policy1Id = (int)$c1Stmt->insert_id;
    $c1Stmt->close();

    // 4. Multiple named policies may belong to the same package; policy identity
    // remains independent while the package itself stays deduplicated.
    $c2Stmt = $conn->prepare("INSERT INTO fee_concession_policies (institution_id, fee_plan_id, name, discount_type, discount_value, reason, is_active) VALUES (?, ?, 'DEV_TEST Duplicate Policy', 'percent', 25.00, 'Conflict rule', 1)");
    $c2Stmt->bind_param("ii", $testInstId, $testPlanId);
    $insertedSecondPolicy = false;
    try {
        $insertedSecondPolicy = $c2Stmt->execute();
    } catch (mysqli_sql_exception $e) {
        $insertedSecondPolicy = false;
    }
    $c2Stmt->close();
    test_assert($insertedSecondPolicy, "Database permits multiple independently named concession policies on one package");

    // 5. Query through StudentService and assert 1:1 plan guarantee
    $service = new StudentService($conn, $testInstId);
    if (session_status() !== PHP_SESSION_NONE) {
        unset($_SESSION['filter_cache']);
    }
    $filterOptions = $service->getFilterOptions([], false);

    // Find matches for the test plan ID
    $matchedPlans = array_values(array_filter($filterOptions['fee_plans'], fn($p) => (int)$p['id'] === $testPlanId));

    test_assert(count($matchedPlans) === 1, "Fee plan appears EXACTLY ONCE in dropdown options");
    test_assert(($matchedPlans[0]['plan_type'] ?? '') === 'scholarship', "Active scholarship package remains eligible in the student catalogue");
    test_assert(count($matchedPlans[0]['discount_policies'] ?? []) === 2, "Both selectable policies are attached to the single package option");
    test_assert(!isset($matchedPlans[0]['concession_id']), "Student fee plan dropdown does not expose archived concession metadata");
    test_assert($matchedPlans[0]['short_code'] === 'HF', "Short code on plan resolved correctly to 'HF'");
    test_assert(str_starts_with($matchedPlans[0]['formatted_label'], '[HF] - '), "Formatted label starts with '[HF] - '");

} catch (Throwable $e) {
    echo "  [ERROR] Exception encountered during test execution: " . $e->getMessage() . "\n";
    $failCount++;
} finally {
    $cleanupFixture();
    echo "  [CLEANUP] Isolated test fixture teardown completed.\n";
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

if ($failCount > 0) {
    exit(1);
}

echo "\n🎉 All P1 and P2 regression assertions PASSED successfully!\n";
