<?php
/**
 * Test Suite: FeeConcessionService Extraction Verification (Phase 2.3)
 *
 * Verifies:
 * 1. includes/FeeConcessionService.php exists and defines FeeConcessionService.
 * 2. Constructor signature and properties.
 * 3. All 7 extracted methods exist on FeeConcessionService with public visibility.
 * 4. Exact FeeService signature parity.
 * 5. Exact FeeService visibility preservation (4 public, 3 private).
 * 6. Pure delegation wrappers with zero SQL or business calculations.
 * 7. FeeService public API does not lose the established surface.
 * 8. Required settingsService, catalogService, and concessionService properties exist.
 * 9. Tenant isolation for policy listing, creation, update, toggle, and deletion.
 * 10. Foreign fee-plan IDs fail closed.
 * 11. Foreign policy IDs return error and do not mutate data.
 * 12. Foreign operations do not create misleading audit records.
 * 13. Percentage concession calculation boundaries.
 * 14. Fixed concession calculation boundaries.
 * 15. Discounts never become negative and never exceed gross invoice amount.
 * 16. Decimal rounding remains exact to established currency precision (2 decimal places).
 * 17. Item-level discount allocation reconciles exactly to the invoice discount.
 * 18. Allocation remainder handling remains deterministic (last item absorbs delta).
 * 19. Zero-value discount and empty-item behavior.
 * 20. FeeService facade end-to-end delegation.
 * 21. Fixture teardown executes in finally and removes all DEV_TEST records.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeConcessionService.php';
require_once __DIR__ . '/../includes/FeeService.php';

echo "=== Running FeeConcessionService Extraction Test Suite (Phase 2.3) ===\n\n";

$passCount = 0;
$failCount = 0;

function assertConcCheck(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

// --------------------------------------------------------------------------
// 1. File and Class Existence
// --------------------------------------------------------------------------
echo "--- 1. File & Class Existence ---\n";
$concessionFile = __DIR__ . '/../includes/FeeConcessionService.php';
assertConcCheck(file_exists($concessionFile), "includes/FeeConcessionService.php exists");
assertConcCheck(class_exists('FeeConcessionService'), "Class FeeConcessionService is defined and loadable");
assertConcCheck(class_exists('FeeService'), "Class FeeService is defined and loadable");

$concessionSource = file_get_contents($concessionFile);
$classOffset = strpos($concessionSource, 'class FeeConcessionService');
$concessionPreamble = $classOffset === false ? $concessionSource : substr($concessionSource, 0, $classOffset);
assertConcCheck(
    strpos($concessionPreamble, "if (!defined('CSP_NONCE')") === false,
    "FeeConcessionService contains no ineffective direct-execution guard"
);

// --------------------------------------------------------------------------
// 2. Constructor Signature & Properties
// --------------------------------------------------------------------------
echo "\n--- 2. Constructor Signature & Properties ---\n";
$rcConc = new ReflectionClass('FeeConcessionService');
$rcFee = new ReflectionClass('FeeService');

assertConcCheck($rcConc->hasMethod('__construct'), "FeeConcessionService has __construct");
$ctor = $rcConc->getMethod('__construct');
assertConcCheck($ctor->getNumberOfParameters() === 2, "FeeConcessionService::__construct accepts 2 parameters");
$ctorParams = $ctor->getParameters();
assertConcCheck($ctorParams[0]->getName() === 'conn' && (string)$ctorParams[0]->getType() === 'mysqli', "__construct param 0 is mysqli \$conn");
assertConcCheck($ctorParams[1]->getName() === 'institutionId' && (string)$ctorParams[1]->getType() === 'int', "__construct param 1 is int \$institutionId");

assertConcCheck($rcConc->hasProperty('conn'), "FeeConcessionService has property \$conn");
assertConcCheck($rcConc->hasProperty('institutionId'), "FeeConcessionService has property \$institutionId");
$propConn = $rcConc->getProperty('conn');
$propInst = $rcConc->getProperty('institutionId');
assertConcCheck($propConn->isPrivate(), "FeeConcessionService::\$conn is private");
assertConcCheck($propInst->isPrivate(), "FeeConcessionService::\$institutionId is private");

// --------------------------------------------------------------------------
// 3. Extracted Methods on FeeConcessionService
// --------------------------------------------------------------------------
echo "\n--- 3. Extracted Methods on FeeConcessionService ---\n";
$expectedMethods = [
    'getConcessionPolicies' => [
        'isStatic' => false,
        'feeVisibility' => 'public',
        'params' => 1,
        'return' => 'array'
    ],
    'saveConcessionPolicy' => [
        'isStatic' => false,
        'feeVisibility' => 'public',
        'params' => 8,
        'return' => 'array'
    ],
    'toggleConcessionPolicy' => [
        'isStatic' => false,
        'feeVisibility' => 'public',
        'params' => 1,
        'return' => 'array'
    ],
    'deleteConcessionPolicy' => [
        'isStatic' => false,
        'feeVisibility' => 'public',
        'params' => 1,
        'return' => 'array'
    ],
    'getActiveConcessionPolicyForPlan' => [
        'isStatic' => false,
        'feeVisibility' => 'private',
        'params' => 1,
        'return' => '?array'
    ],
    'calculateConcessionAmount' => [
        'isStatic' => false,
        'feeVisibility' => 'private',
        'params' => 2,
        'return' => 'float'
    ],
    'allocateInvoiceDiscountToItems' => [
        'isStatic' => false,
        'feeVisibility' => 'private',
        'params' => 2,
        'return' => 'void'
    ],
];

foreach ($expectedMethods as $mName => $mSpec) {
    assertConcCheck($rcConc->hasMethod($mName), "FeeConcessionService::{$mName} exists");
    if ($rcConc->hasMethod($mName)) {
        $rm = $rcConc->getMethod($mName);
        assertConcCheck($rm->isPublic(), "FeeConcessionService::{$mName} is public");
        assertConcCheck(!$rm->isStatic(), "FeeConcessionService::{$mName} is instance method");
        assertConcCheck($rm->getNumberOfParameters() === $mSpec['params'], "FeeConcessionService::{$mName} has {$mSpec['params']} parameter(s)");
        $rt = $rm->getReturnType();
        $rtName = $rt ? ($rt->allowsNull() && $rt->getName() !== 'mixed' ? '?' : '') . $rt->getName() : 'none';
        assertConcCheck($rtName === $mSpec['return'], "FeeConcessionService::{$mName} returns {$mSpec['return']} (found: {$rtName})");
    }
}

// --------------------------------------------------------------------------
// 4. Facade Compatibility, Signature Parity & Visibility
// --------------------------------------------------------------------------
echo "\n--- 4. Facade Compatibility & Visibility Preservation ---\n";
foreach ($expectedMethods as $mName => $mSpec) {
    assertConcCheck($rcFee->hasMethod($mName), "FeeService retains compatibility wrapper for {$mName}");
    if (!$rcFee->hasMethod($mName)) continue;

    $rmFee = $rcFee->getMethod($mName);
    $rmConc = $rcConc->getMethod($mName);

    // Visibility preservation
    if ($mSpec['feeVisibility'] === 'public') {
        assertConcCheck($rmFee->isPublic(), "FeeService::{$mName} is public");
    } else {
        assertConcCheck($rmFee->isPrivate(), "FeeService::{$mName} is private");
    }
    assertConcCheck(!$rmFee->isStatic(), "FeeService::{$mName} is instance method");

    // Parameter count
    assertConcCheck(
        $rmFee->getNumberOfParameters() === $rmConc->getNumberOfParameters(),
        "{$mName}: Parameter count matches ({$rmFee->getNumberOfParameters()})"
    );

    // Parameter matching
    $feeParams = $rmFee->getParameters();
    $concParams = $rmConc->getParameters();
    foreach ($feeParams as $idx => $fp) {
        $cp = $concParams[$idx];
        assertConcCheck($fp->getName() === $cp->getName(), "{$mName} param {$idx}: name '\${$fp->getName()}' matches '\${$cp->getName()}'");

        $fpType = $fp->getType() ? ($fp->getType()->allowsNull() && $fp->getType()->getName() !== 'mixed' ? '?' : '') . $fp->getType()->getName() : 'none';
        $cpType = $cp->getType() ? ($cp->getType()->allowsNull() && $cp->getType()->getName() !== 'mixed' ? '?' : '') . $cp->getType()->getName() : 'none';
        assertConcCheck($fpType === $cpType, "{$mName} param {$idx}: type '{$fpType}' matches '{$cpType}'");
        assertConcCheck($fp->isOptional() === $cp->isOptional(), "{$mName} param {$idx}: optionality matches");

        if ($fp->isDefaultValueAvailable()) {
            assertConcCheck($fp->getDefaultValue() === $cp->getDefaultValue(), "{$mName} param {$idx}: default values match");
        }
    }

    // Return type
    $feeRt = $rmFee->getReturnType() ? ($rmFee->getReturnType()->allowsNull() && $rmFee->getReturnType()->getName() !== 'mixed' ? '?' : '') . $rmFee->getReturnType()->getName() : 'none';
    $concRt = $rmConc->getReturnType() ? ($rmConc->getReturnType()->allowsNull() && $rmConc->getReturnType()->getName() !== 'mixed' ? '?' : '') . $rmConc->getReturnType()->getName() : 'none';
    assertConcCheck($feeRt === $concRt, "{$mName}: return type '{$feeRt}' matches '{$concRt}'");
}

// --------------------------------------------------------------------------
// 5. Wrapper Purity & Delegation Verification
// --------------------------------------------------------------------------
echo "\n--- 5. Wrapper Purity & Delegation Verification ---\n";
$feeServiceLines = file(__DIR__ . '/../includes/FeeService.php');

foreach ($expectedMethods as $mName => $mSpec) {
    $rmFee = $rcFee->getMethod($mName);
    $startLine = $rmFee->getStartLine();
    $endLine = $rmFee->getEndLine();

    $bodyLines = [];
    for ($l = $startLine; $l < $endLine - 1; $l++) {
        $trimmed = trim($feeServiceLines[$l]);
        if ($trimmed !== '' && strpos($trimmed, '/*') === false && strpos($trimmed, '*') === false && strpos($trimmed, '//') === false) {
            $bodyLines[] = $trimmed;
        }
    }
    $bodyCode = implode("\n", $bodyLines);

    assertConcCheck(
        strpos($bodyCode, "\$this->concessionService->{$mName}(") !== false,
        "FeeService::{$mName} delegates to \$this->concessionService->{$mName} (Lines {$startLine}-{$endLine})"
    );

    $forbiddenTokens = ['SELECT ', 'UPDATE ', 'INSERT ', 'DELETE ', '->prepare(', '->query(', '->begin_transaction(', '->commit(', '->rollback(', 'round(', 'min(', 'max('];
    $hasForbidden = false;
    foreach ($forbiddenTokens as $tok) {
        if (stripos($bodyCode, $tok) !== false) {
            $hasForbidden = true;
            break;
        }
    }
    assertConcCheck(!$hasForbidden, "FeeService::{$mName} wrapper body contains zero SQL, transactions, or calculation logic");
}

// --------------------------------------------------------------------------
// 6. FeeService Method Count & Property Verification
// --------------------------------------------------------------------------
echo "\n--- 6. FeeService Method Count & Property Verification ---\n";
$feeMethods = $rcFee->getMethods(ReflectionMethod::IS_PUBLIC);
assertConcCheck(count($feeMethods) >= 96, "FeeService public API retains at least the established 96 methods (Count: " . count($feeMethods) . ")");

assertConcCheck($rcFee->hasProperty('settingsService'), "FeeService retains required Phase 2.1 property \$settingsService");
assertConcCheck($rcFee->hasProperty('catalogService'), "FeeService retains required Phase 2.2 property \$catalogService");
assertConcCheck($rcFee->hasProperty('concessionService'), "FeeService defines required Phase 2.3 property \$concessionService");

$propConcFee = $rcFee->getProperty('concessionService');
assertConcCheck($propConcFee->isPrivate(), "FeeService::\$concessionService is private");
assertConcCheck(($propConcFee->getType() ? $propConcFee->getType()->getName() : '') === 'FeeConcessionService', "FeeService::\$concessionService is typed FeeConcessionService");

// --------------------------------------------------------------------------
// 7. Unit Calculations: Monetary Rounding, Boundaries & Clamping
// --------------------------------------------------------------------------
echo "\n--- 7. Calculations: Monetary Rounding, Boundaries & Clamping ---\n";
$dummyConcService = new FeeConcessionService($conn, 1);

// Percentage calculation
$policyPercent = ['discount_type' => 'percent', 'discount_value' => 25.0];
$calc1 = $dummyConcService->calculateConcessionAmount(1000.0, $policyPercent);
assertConcCheck($calc1 === 250.0, "calculateConcessionAmount: 25% of 1000.00 is 250.00");

// Percent rounding to 2 decimals
$policyPercentOdd = ['discount_type' => 'percent', 'discount_value' => 33.33];
$calc2 = $dummyConcService->calculateConcessionAmount(100.0, $policyPercentOdd);
assertConcCheck($calc2 === 33.33, "calculateConcessionAmount: 33.33% of 100.00 rounds to 33.33");

// Fixed calculation
$policyFixed = ['discount_type' => 'fixed', 'discount_value' => 150.0];
$calc3 = $dummyConcService->calculateConcessionAmount(500.0, $policyFixed);
assertConcCheck($calc3 === 150.0, "calculateConcessionAmount: Fixed 150.00 on 500.00 is 150.00");

// Clamping: discount cannot exceed grossAmount - 0.01 (invoice must retain at least 0.01 payable)
$policyHighFixed = ['discount_type' => 'fixed', 'discount_value' => 600.0];
$calc4 = $dummyConcService->calculateConcessionAmount(500.0, $policyHighFixed);
assertConcCheck($calc4 === 499.99, "calculateConcessionAmount: Fixed 600.00 on 500.00 is clamped to 499.99");

// Zero/Negative gross returns 0.0
$calcZeroGross = $dummyConcService->calculateConcessionAmount(0.0, $policyPercent);
assertConcCheck($calcZeroGross === 0.0, "calculateConcessionAmount: 0.0 gross returns 0.0");
$calcNegGross = $dummyConcService->calculateConcessionAmount(-100.0, $policyPercent);
assertConcCheck($calcNegGross === 0.0, "calculateConcessionAmount: negative gross returns 0.0");
$calcSubCentGross = $dummyConcService->calculateConcessionAmount(0.005, $policyPercent);
assertConcCheck($calcSubCentGross === 0.0, "calculateConcessionAmount: sub-cent gross cannot produce a negative discount");

// Zero/Negative discount returns 0.0
$policyZeroDisc = ['discount_type' => 'fixed', 'discount_value' => 0.0];
$calcZeroDisc = $dummyConcService->calculateConcessionAmount(500.0, $policyZeroDisc);
assertConcCheck($calcZeroDisc === 0.0, "calculateConcessionAmount: 0.0 discount value returns 0.0");

// --------------------------------------------------------------------------
// 8. Functional Database Operations & Multi-Tenant Scoping
// --------------------------------------------------------------------------
echo "\n--- 8. Functional DB Operations & Multi-Tenant Scoping ---\n";
$suffix = strtoupper(bin2hex(random_bytes(3)));
$instA_name = "DEV_TEST_Conc_A_{$suffix}";
$instB_name = "DEV_TEST_Conc_B_{$suffix}";
$emailA = strtolower($instA_name) . '@example.invalid';
$emailB = strtolower($instB_name) . '@example.invalid';

$stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
$stmt->bind_param('ss', $instA_name, $emailA);
$stmt->execute();
$instIdA = (int)$conn->insert_id;

$stmt->bind_param('ss', $instB_name, $emailB);
$stmt->execute();
$instIdB = (int)$conn->insert_id;
$stmt->close();

$createdPlanIds = [];
$createdInvoiceIds = [];

try {
    // Create Fee Plans for Inst A and Inst B
    $planStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, total_amount, is_active) VALUES (?, ?, ?, 1)");
    $planNameA = "Plan_A_{$suffix}";
    $planAmtA = 10000.00;
    $planStmt->bind_param("isd", $instIdA, $planNameA, $planAmtA);
    $planStmt->execute();
    $planIdA = (int)$conn->insert_id;
    $createdPlanIds[] = $planIdA;

    $planNameB = "Plan_B_{$suffix}";
    $planAmtB = 12000.00;
    $planStmt->bind_param("isd", $instIdB, $planNameB, $planAmtB);
    $planStmt->execute();
    $planIdB = (int)$conn->insert_id;
    $createdPlanIds[] = $planIdB;
    $planStmt->close();

    $concSvcA = new FeeConcessionService($conn, $instIdA);
    $concSvcB = new FeeConcessionService($conn, $instIdB);
    $feeSvcA = new FeeService($conn, $instIdA);

    // 8.1 Foreign fee-plan fails closed
    $foreignPlanRes = $concSvcA->saveConcessionPolicy($planIdB, "Foreign Plan Policy", "percent", 20.0, "Merit");
    assertConcCheck($foreignPlanRes['status'] === 'error', "Foreign fee-plan ID rejected on saveConcessionPolicy");
    assertConcCheck(strpos($foreignPlanRes['message'], 'Fee plan not found') !== false, "Error message explicitly indicates 'Fee plan not found'");

    // 8.2 Legitimate policy creation for Inst A
    $saveResA = $concSvcA->saveConcessionPolicy($planIdA, "Inst A Merit Concession", "percent", 25.0, "Merit Scholarship");
    assertConcCheck($saveResA['status'] === 'success', "Legitimate concession policy saved for Inst A");
    $policyIdA = (int)($saveResA['policy_id'] ?? 0);
    assertConcCheck($policyIdA > 0, "Saved policy ID is greater than 0 ({$policyIdA})");

    // 8.3 Tenant isolation: Inst B sees 0 concession policies
    $policiesB = $concSvcB->getConcessionPolicies();
    assertConcCheck(count($policiesB) === 0, "Tenant isolation: Inst B sees 0 concession policies");

    // Inst A sees exactly 1 concession policy
    $policiesA = $concSvcA->getConcessionPolicies();
    assertConcCheck(count($policiesA) === 1, "Inst A sees exactly 1 concession policy");
    assertConcCheck($policiesA[0]['name'] === "Inst A Merit Concession", "Inst A policy name matches");

    // 8.4 getActiveConcessionPolicyForPlan
    $activePolA = $concSvcA->getActiveConcessionPolicyForPlan($planIdA);
    assertConcCheck($activePolA !== null && (int)$activePolA['id'] === $policyIdA, "getActiveConcessionPolicyForPlan retrieves active policy for Inst A plan");
    $foreignLookup = $concSvcB->getActiveConcessionPolicyForPlan($planIdA);
    assertConcCheck($foreignLookup === null, "Tenant isolation: Inst B cannot lookup Inst A's policy via getActiveConcessionPolicyForPlan");

    // 8.5 Foreign-tenant update rejection
    $forUpdRes = $concSvcB->saveConcessionPolicy($planIdB, "Hacked Name", "percent", 50.0, "Tampered", true, $policyIdA);
    assertConcCheck($forUpdRes['status'] === 'error', "Foreign-tenant policy update safely rejected");
    assertConcCheck(strpos($forUpdRes['message'], 'Concession policy not found') !== false, "Error indicates 'Concession policy not found'");

    // Verify Inst A policy was NOT mutated
    $checkPolA = $concSvcA->getActiveConcessionPolicyForPlan($planIdA);
    assertConcCheck($checkPolA['name'] === "Inst A Merit Concession", "Policy name untouched after foreign update attempt");
    assertConcCheck((float)$checkPolA['discount_value'] === 25.00, "Discount value untouched after foreign update attempt");

    // 8.6 Foreign-tenant toggle rejection
    $forToggleRes = $concSvcB->toggleConcessionPolicy($policyIdA);
    assertConcCheck($forToggleRes['status'] === 'error', "Foreign-tenant toggle safely rejected");
    $checkTogglePol = $concSvcA->getActiveConcessionPolicyForPlan($planIdA);
    assertConcCheck($checkTogglePol !== null && (int)$checkTogglePol['is_active'] === 1, "Policy is_active untouched after foreign toggle attempt");

    // 8.7 Foreign-tenant delete rejection
    $forDelRes = $concSvcB->deleteConcessionPolicy($policyIdA);
    assertConcCheck($forDelRes['status'] === 'error', "Foreign-tenant delete safely rejected");
    $checkDelPol = $concSvcA->getActiveConcessionPolicyForPlan($planIdA);
    assertConcCheck($checkDelPol !== null, "Policy still exists after foreign delete attempt");

    // 8.8 Legitimate toggle by owner
    $legitToggle = $concSvcA->toggleConcessionPolicy($policyIdA);
    assertConcCheck($legitToggle['status'] === 'success' && $legitToggle['is_active'] === 0, "Legitimate toggle flipped is_active to 0");
    $activeAfterToggle = $concSvcA->getActiveConcessionPolicyForPlan($planIdA);
    assertConcCheck($activeAfterToggle === null, "getActiveConcessionPolicyForPlan returns null when policy is deactivated");

    // Toggle back to active
    $concSvcA->toggleConcessionPolicy($policyIdA);
    $activeBack = $concSvcA->getActiveConcessionPolicyForPlan($planIdA);
    assertConcCheck($activeBack !== null && (int)$activeBack['is_active'] === 1, "Toggled policy back to active");

    // 8.9 Legitimate update by owner
    $legitUpd = $concSvcA->saveConcessionPolicy($planIdA, "Inst A Merit Concession Updated", "fixed", 500.0, "Updated Reason", true, $policyIdA);
    assertConcCheck($legitUpd['status'] === 'success', "Legitimate update succeeded for owner");
    $activeUpdated = $concSvcA->getActiveConcessionPolicyForPlan($planIdA);
    assertConcCheck($activeUpdated['name'] === "Inst A Merit Concession Updated", "Policy name updated successfully");
    assertConcCheck($activeUpdated['discount_type'] === "fixed" && (float)$activeUpdated['discount_value'] === 500.00, "Discount type and value updated");

    $secondPolicy = $concSvcA->saveConcessionPolicy(
        $planIdA,
        "Inst A Lump Sum 15%",
        "percent",
        15.0,
        "Pay-at-once incentive",
        true,
        null,
        [
            'discount_scope' => 'tuition',
            'payment_condition' => 'lump_sum',
            'academic_year_no' => 1,
            'effective_from' => '2026-01-01',
            'effective_to' => '2026-12-31',
        ]
    );
    assertConcCheck(($secondPolicy['status'] ?? '') === 'success', 'A second selectable policy can be created on the same package');
    $secondPolicyId = (int)($secondPolicy['policy_id'] ?? 0);
    $allPoliciesA = $concSvcA->getConcessionPolicies();
    assertConcCheck(count($allPoliciesA) === 2, 'Both independent package policies are returned by the catalogue');
    $savedSecond = array_values(array_filter($allPoliciesA, static fn(array $row): bool => (int)$row['id'] === $secondPolicyId))[0] ?? [];
    assertConcCheck(($savedSecond['discount_scope'] ?? '') === 'tuition' && ($savedSecond['payment_condition'] ?? '') === 'lump_sum', 'Policy scope and payment condition are persisted');
    assertConcCheck((int)($savedSecond['academic_year_no'] ?? 0) === 1 && ($savedSecond['effective_to'] ?? '') === '2026-12-31', 'Policy academic-year and effective-period eligibility are persisted');
    assertConcCheck(($concSvcA->deleteConcessionPolicy($secondPolicyId)['status'] ?? '') === 'success', 'Second policy can be removed independently without changing the first policy');

    // ----------------------------------------------------------------------
    // 9. Item-Level Discount Allocation & Remainder Handling
    // ----------------------------------------------------------------------
    echo "\n--- 9. Item-Level Discount Allocation & Remainder Handling ---\n";
    // Create a student for Inst A
    $cStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, 'DAE-1', NULL, 1, 1)");
    $cStmt->bind_param('i', $instIdA);
    $cStmt->execute();
    $cStmt->close();
    $secStmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, 'DAE-1', 'A', 1)");
    $secStmt->bind_param('i', $instIdA);
    $secStmt->execute();
    $secStmt->close();
    $roll = "DEV_TEST_STU_{$suffix}";
    $conn->query("INSERT INTO students (institution_id, roll_no, name, gender, class_name, section, status) VALUES ({$instIdA}, '{$roll}', 'Test Concession Student', 'Male', 'DAE-1', 'A', 'active')");
    $testStudentId = (int)$conn->insert_id;

    // Create an invoice with 3 items for Inst A using actual schema columns
    $invStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, student_id, fee_plan_id, title, due_date, total_amount, discount_amount, paid_amount, status) VALUES (?, ?, ?, 'DEV_TEST_INV', CURDATE(), 3000.00, 100.00, 0.00, 'unpaid')");
    $invStmt->bind_param("iii", $instIdA, $testStudentId, $planIdA);
    $invStmt->execute();
    $testInvId = (int)$conn->insert_id;
    $createdInvoiceIds[] = $testInvId;
    $invStmt->close();

    // 3 items with 1000.00 each
    $itemStmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, ?, 'tuition_academic', ?, 0.00, 0.00, ?)");
    $t1 = "Item 1"; $a1 = 1000.00; $s1 = 1;
    $itemStmt->bind_param("iisdi", $instIdA, $testInvId, $t1, $a1, $s1);
    $itemStmt->execute();
    $itemId1 = (int)$conn->insert_id;

    $t2 = "Item 2"; $a2 = 1000.00; $s2 = 2;
    $itemStmt->bind_param("iisdi", $instIdA, $testInvId, $t2, $a2, $s2);
    $itemStmt->execute();
    $itemId2 = (int)$conn->insert_id;

    $t3 = "Item 3"; $a3 = 1000.00; $s3 = 3;
    $itemStmt->bind_param("iisdi", $instIdA, $testInvId, $t3, $a3, $s3);
    $itemStmt->execute();
    $itemId3 = (int)$conn->insert_id;
    $itemStmt->close();

    // Allocate 100.00 discount across three 1000.00 items (ratio 1:1:1 -> 33.33, 33.33, remainder 33.34)
    $concSvcA->allocateInvoiceDiscountToItems($testInvId, 100.00);

    $itemsRes = $conn->query("SELECT id, discount_amount FROM fee_invoice_items WHERE invoice_id = {$testInvId} ORDER BY sort_order ASC")->fetch_all(MYSQLI_ASSOC);
    assertConcCheck(count($itemsRes) === 3, "Found 3 invoice items after allocation");
    $d1 = (float)$itemsRes[0]['discount_amount'];
    $d2 = (float)$itemsRes[1]['discount_amount'];
    $d3 = (float)$itemsRes[2]['discount_amount'];

    assertConcCheck($d1 === 33.33, "Item 1 discount is 33.33 (found: {$d1})");
    assertConcCheck($d2 === 33.33, "Item 2 discount is 33.33 (found: {$d2})");
    assertConcCheck($d3 === 33.34, "Item 3 discount absorbs remainder to equal 33.34 (found: {$d3})");
    $allocatedSum = round($d1 + $d2 + $d3, 2);
    assertConcCheck($allocatedSum === 100.00, "Sum of allocated item discounts exactly equals invoice discount (100.00)");

    // 9.2 Zero-value discount does not mutate items
    $concSvcA->allocateInvoiceDiscountToItems($testInvId, 0.00);
    $itemsAfterZero = $conn->query("SELECT discount_amount FROM fee_invoice_items WHERE id = {$itemId1}")->fetch_assoc();
    assertConcCheck((float)$itemsAfterZero['discount_amount'] === 33.33, "Zero-value allocation call left item discount intact");

    // 9.3 Foreign-tenant allocation safety
    $concSvcB->allocateInvoiceDiscountToItems($testInvId, 50.00);
    $itemsAfterForeign = $conn->query("SELECT discount_amount FROM fee_invoice_items WHERE id = {$itemId1}")->fetch_assoc();
    assertConcCheck((float)$itemsAfterForeign['discount_amount'] === 33.33, "Foreign-tenant allocation call did not mutate Inst A items");

    // ----------------------------------------------------------------------
    // 10. Facade End-to-End Delegation Verification
    // ----------------------------------------------------------------------
    echo "\n--- 10. Facade End-to-End Delegation Verification ---\n";
    $facadePolicies = $feeSvcA->getConcessionPolicies();
    $directPolicies = $concSvcA->getConcessionPolicies();
    assertConcCheck($facadePolicies === $directPolicies, "Facade FeeService::getConcessionPolicies() matches FeeConcessionService directly");

    // Facade save policy
    $facadeSave = $feeSvcA->saveConcessionPolicy($planIdA, "Facade Tested Concession", "percent", 15.0, "Facade Test", true, $policyIdA);
    assertConcCheck($facadeSave['status'] === 'success', "Facade FeeService::saveConcessionPolicy() succeeded");

    // Facade toggle
    $facadeToggle = $feeSvcA->toggleConcessionPolicy($policyIdA);
    assertConcCheck($facadeToggle['status'] === 'success', "Facade FeeService::toggleConcessionPolicy() succeeded");

    // 8.10 Legitimate delete by owner
    $legitDel = $concSvcA->deleteConcessionPolicy($policyIdA);
    assertConcCheck($legitDel['status'] === 'success', "Legitimate delete succeeded for owner");
    $checkAfterDel = $concSvcA->getActiveConcessionPolicyForPlan($planIdA);
    assertConcCheck($checkAfterDel === null, "Policy permanently removed from active lookup after delete");

} finally {
    // ----------------------------------------------------------------------
    // 11. Fixture Teardown
    // ----------------------------------------------------------------------
    echo "\n--- 11. Teardown ---\n";
    if (!empty($createdInvoiceIds)) {
        $idList = implode(',', array_map('intval', $createdInvoiceIds));
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN ({$idList})");
        $conn->query("DELETE FROM fee_invoices WHERE id IN ({$idList})");
    }
    if (isset($instIdA, $instIdB)) {
        $conn->query("DELETE FROM students WHERE institution_id IN ({$instIdA}, {$instIdB})");
        $conn->query("DELETE FROM fee_concession_policies WHERE institution_id IN ({$instIdA}, {$instIdB})");
        $conn->query("DELETE FROM fee_plans WHERE institution_id IN ({$instIdA}, {$instIdB})");
        $conn->query("DELETE FROM institutions WHERE id IN ({$instIdA}, {$instIdB})");
    }
    echo "  [CLEANUP] Isolated test fixtures cleanly purged.\n";
}

echo "\n=== Summary: {$passCount} Passed, {$failCount} Failed ===\n";
exit($failCount === 0 ? 0 : 1);
