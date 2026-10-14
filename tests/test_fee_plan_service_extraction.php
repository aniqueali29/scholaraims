<?php
/**
 * Test Suite: FeePlanService Extraction Verification (Phase 2.4)
 *
 * Verifies:
 * 1. includes/FeePlanService.php exists and defines FeePlanService.
 * 2. Constructor signature and injected FeeCatalogService.
 * 3. All 6 extracted methods exist on FeePlanService with public instance visibility.
 * 4. Exact FeeService/FeePlanService signature parity.
 * 5. savePlan variadic signature preservation (...$extraArgs).
 * 6. Pure FeeService delegation wrappers (no SQL, transactions, loops).
 * 7. FeeService public API remains exactly 87 methods.
 * 8. Required Phase 2.1 through 2.4 service properties exist.
 * 9. Tenant-isolated plan listing and detail retrieval.
 * 10. Tenant-isolated fee-plan item retrieval.
 * 11. Modern savePlan argument layout (8 variadic args).
 * 12. Legacy savePlan argument layout (3 variadic args).
 * 13. Explicit short_code precedence.
 * 14. StudentService-derived short-code fallback.
 * 15. Plan item total rollup.
 * 16. Item ordering (sort_order ASC).
 * 17. Installment number persistence (1..14).
 * 18. Academic-year persistence (1..3).
 * 19. Direct-entry skip persistence.
 * 20. Notes and mandatory-flag persistence.
 * 21. Valid same-tenant fee-head linking.
 * 22. Foreign fee-head rejection.
 * 23. Foreign plan update rejection.
 * 24. Foreign plan deletion behavior (security audit).
 * 25. Clone into a valid same-tenant session.
 * 26. Foreign source-plan rejection on clonePlan.
 * 27. Foreign target-session behavior on clonePlan (security audit).
 * 28. Clone item-field parity.
 * 29. Transaction rollback with no partial records on savePlan failure.
 * 30. No misleading audit records for failed operations.
 * 31. Facade delegation through FeeService.
 * 32. Fixture teardown in finally using actual schema table names.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeCatalogService.php';
require_once __DIR__ . '/../includes/FeePlanService.php';
require_once __DIR__ . '/../includes/FeeService.php';

echo "=== Running FeePlanService Extraction Test Suite (Phase 2.4) ===\n\n";

$passCount = 0;
$failCount = 0;

function assertPlanCheck(bool $condition, string $label): void {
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
$planFile = __DIR__ . '/../includes/FeePlanService.php';
assertPlanCheck(file_exists($planFile), "includes/FeePlanService.php exists");
assertPlanCheck(class_exists('FeePlanService'), "Class FeePlanService is defined and loadable");
assertPlanCheck(class_exists('FeeService'), "Class FeeService is defined and loadable");

$planSource = file_get_contents($planFile);
$classOffset = strpos($planSource, 'class FeePlanService');
$planPreamble = $classOffset === false ? $planSource : substr($planSource, 0, $classOffset);
assertPlanCheck(
    strpos($planPreamble, "if (!defined('CSP_NONCE')") === false,
    "FeePlanService contains no ineffective direct-execution guard"
);

// --------------------------------------------------------------------------
// 2. Constructor Signature & Injected FeeCatalogService
// --------------------------------------------------------------------------
echo "\n--- 2. Constructor Signature & Dependency Injection ---\n";
$rcPlan = new ReflectionClass('FeePlanService');
$rcFee = new ReflectionClass('FeeService');

assertPlanCheck($rcPlan->hasMethod('__construct'), "FeePlanService has __construct");
$ctor = $rcPlan->getMethod('__construct');
assertPlanCheck($ctor->getNumberOfParameters() === 3, "FeePlanService::__construct accepts 3 parameters");
$ctorParams = $ctor->getParameters();
assertPlanCheck($ctorParams[0]->getName() === 'conn' && (string)$ctorParams[0]->getType() === 'mysqli', "__construct param 0 is mysqli \$conn");
assertPlanCheck($ctorParams[1]->getName() === 'institutionId' && (string)$ctorParams[1]->getType() === 'int', "__construct param 1 is int \$institutionId");
assertPlanCheck($ctorParams[2]->getName() === 'catalogService' && (string)$ctorParams[2]->getType() === 'FeeCatalogService', "__construct param 2 is FeeCatalogService \$catalogService");

assertPlanCheck($rcPlan->hasProperty('conn'), "FeePlanService has property \$conn");
assertPlanCheck($rcPlan->hasProperty('institutionId'), "FeePlanService has property \$institutionId");
assertPlanCheck($rcPlan->hasProperty('catalogService'), "FeePlanService has property \$catalogService");
assertPlanCheck($rcPlan->getProperty('conn')->isPrivate(), "FeePlanService::\$conn is private");
assertPlanCheck($rcPlan->getProperty('institutionId')->isPrivate(), "FeePlanService::\$institutionId is private");
assertPlanCheck($rcPlan->getProperty('catalogService')->isPrivate(), "FeePlanService::\$catalogService is private");

// --------------------------------------------------------------------------
// 3. Extracted Methods on FeePlanService
// --------------------------------------------------------------------------
echo "\n--- 3. Extracted Methods on FeePlanService ---\n";
$expectedMethods = [
    'getFeePlans' => [
        'isStatic' => false,
        'params' => 0,
        'return' => 'array',
        'isVariadic' => false,
    ],
    'getPlanDetails' => [
        'isStatic' => false,
        'params' => 1,
        'return' => 'array',
        'isVariadic' => false,
    ],
    'savePlan' => [
        'isStatic' => false,
        'params' => 11,
        'return' => 'array',
        'isVariadic' => true,
    ],
    'deletePlan' => [
        'isStatic' => false,
        'params' => 2,
        'return' => 'array',
        'isVariadic' => false,
    ],
    'clonePlan' => [
        'isStatic' => false,
        'params' => 4,
        'return' => 'array',
        'isVariadic' => false,
    ],
    'getFeePlanDetails' => [
        'isStatic' => false,
        'params' => 2,
        'return' => 'array',
        'isVariadic' => false,
    ],
];

foreach ($expectedMethods as $mName => $mSpec) {
    assertPlanCheck($rcPlan->hasMethod($mName), "FeePlanService::{$mName} exists");
    if ($rcPlan->hasMethod($mName)) {
        $rm = $rcPlan->getMethod($mName);
        assertPlanCheck($rm->isPublic(), "FeePlanService::{$mName} is public");
        assertPlanCheck(!$rm->isStatic(), "FeePlanService::{$mName} is instance method");
        assertPlanCheck($rm->getNumberOfParameters() === $mSpec['params'], "FeePlanService::{$mName} parameter count is {$mSpec['params']}");
        $rt = $rm->getReturnType();
        $rtName = $rt ? $rt->getName() : 'none';
        assertPlanCheck($rtName === $mSpec['return'], "FeePlanService::{$mName} returns {$mSpec['return']} (found: {$rtName})");
        assertPlanCheck($rm->isVariadic() === $mSpec['isVariadic'], "FeePlanService::{$mName} isVariadic is " . ($mSpec['isVariadic'] ? 'true' : 'false'));
    }
}

// --------------------------------------------------------------------------
// 4. Facade Compatibility & Signature Parity
// --------------------------------------------------------------------------
echo "\n--- 4. Facade Compatibility & Signature Parity ---\n";
foreach ($expectedMethods as $mName => $mSpec) {
    assertPlanCheck($rcFee->hasMethod($mName), "FeeService retains compatibility wrapper for {$mName}");
    if (!$rcFee->hasMethod($mName)) continue;

    $rmFee = $rcFee->getMethod($mName);
    $rmPlan = $rcPlan->getMethod($mName);

    assertPlanCheck($rmFee->isPublic(), "FeeService::{$mName} is public");
    assertPlanCheck(!$rmFee->isStatic(), "FeeService::{$mName} is instance method");
    assertPlanCheck(
        $rmFee->getNumberOfParameters() === $rmPlan->getNumberOfParameters(),
        "{$mName}: Parameter count matches ({$rmFee->getNumberOfParameters()})"
    );
    assertPlanCheck($rmFee->isVariadic() === $rmPlan->isVariadic(), "{$mName}: isVariadic matches");

    $feeParams = $rmFee->getParameters();
    $planParams = $rmPlan->getParameters();
    foreach ($feeParams as $idx => $fp) {
        $pp = $planParams[$idx];
        assertPlanCheck($fp->getName() === $pp->getName(), "{$mName} param {$idx}: name '\${$fp->getName()}' matches '\${$pp->getName()}'");

        $fpType = $fp->getType() ? ($fp->getType()->allowsNull() && $fp->getType()->getName() !== 'mixed' ? '?' : '') . $fp->getType()->getName() : 'none';
        $ppType = $pp->getType() ? ($pp->getType()->allowsNull() && $pp->getType()->getName() !== 'mixed' ? '?' : '') . $pp->getType()->getName() : 'none';
        assertPlanCheck($fpType === $ppType, "{$mName} param {$idx}: type '{$fpType}' matches '{$ppType}'");
        assertPlanCheck($fp->isOptional() === $pp->isOptional(), "{$mName} param {$idx}: optionality matches");

        if ($fp->isDefaultValueAvailable()) {
            assertPlanCheck($fp->getDefaultValue() === $pp->getDefaultValue(), "{$mName} param {$idx}: default values match");
        }
    }

    $feeRt = $rmFee->getReturnType() ? $rmFee->getReturnType()->getName() : 'none';
    $planRt = $rmPlan->getReturnType() ? $rmPlan->getReturnType()->getName() : 'none';
    assertPlanCheck($feeRt === $planRt, "{$mName}: return type '{$feeRt}' matches '{$planRt}'");
}

// --------------------------------------------------------------------------
// 5. Wrapper Purity & One-Line Delegation Verification
// --------------------------------------------------------------------------
echo "\n--- 5. Wrapper Purity & One-Line Delegation Verification ---\n";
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

    assertPlanCheck(
        strpos($bodyCode, "\$this->planService->{$mName}(") !== false,
        "FeeService::{$mName} delegates to \$this->planService->{$mName} (Lines {$startLine}-{$endLine})"
    );

    $forbiddenSql = ['SELECT ', 'UPDATE ', 'INSERT ', 'DELETE ', '->prepare(', '->query(', '->begin_transaction(', '->commit(', '->rollback('];
    $hasSql = false;
    foreach ($forbiddenSql as $sqlToken) {
        if (stripos($bodyCode, $sqlToken) !== false) {
            $hasSql = true;
            break;
        }
    }
    assertPlanCheck(!$hasSql, "FeeService::{$mName} wrapper body contains zero SQL or transaction statements");
}

// --------------------------------------------------------------------------
// 6. FeeService Method Count & Property Verification
// --------------------------------------------------------------------------
echo "\n--- 6. FeeService Method Count & Property Verification ---\n";
$feeMethods = $rcFee->getMethods(ReflectionMethod::IS_PUBLIC);
assertPlanCheck(count($feeMethods) === 105, "FeeService public API remains exactly 105 methods (Count: " . count($feeMethods) . ")");

assertPlanCheck($rcFee->hasProperty('settingsService'), "FeeService retains required Phase 2.1 property \$settingsService");
assertPlanCheck($rcFee->hasProperty('catalogService'), "FeeService retains required Phase 2.2 property \$catalogService");
assertPlanCheck($rcFee->hasProperty('concessionService'), "FeeService retains required Phase 2.3 property \$concessionService");
assertPlanCheck($rcFee->hasProperty('planService'), "FeeService defines required Phase 2.4 property \$planService");

$propPlanFee = $rcFee->getProperty('planService');
assertPlanCheck($propPlanFee->isPrivate(), "FeeService::\$planService is private");
assertPlanCheck(($propPlanFee->getType() ? $propPlanFee->getType()->getName() : '') === 'FeePlanService', "FeeService::\$planService is typed FeePlanService");

// --------------------------------------------------------------------------
// 7. Functional Operations & Multi-Tenant Isolation
// --------------------------------------------------------------------------
echo "\n--- 7. Functional Operations & Multi-Tenant Isolation ---\n";
$suffix = strtoupper(bin2hex(random_bytes(3)));
$instA_name = "DEV_TEST_Plan_A_{$suffix}";
$instB_name = "DEV_TEST_Plan_B_{$suffix}";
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
$createdHeadIds = [];
$createdSessionIds = [];
$createdDepartmentIds = [];
$createdTechnologyIds = [];

try {
    // Create academic sessions for Inst A and Inst B
    $sessStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, is_active) VALUES (?, ?, 1)");
    $sessNameA = "Session_A_{$suffix}";
    $sessStmt->bind_param("is", $instIdA, $sessNameA);
    $sessStmt->execute();
    $sessIdA = (int)$conn->insert_id;
    $createdSessionIds[] = $sessIdA;

    $sessNameB = "Session_B_{$suffix}";
    $sessStmt->bind_param("is", $instIdB, $sessNameB);
    $sessStmt->execute();
    $sessIdB = (int)$conn->insert_id;
    $createdSessionIds[] = $sessIdB;
    $sessStmt->close();

    $classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, 'DAE-1', 1, 1, 1)");
    $classStmt->bind_param('i', $instIdA);
    $classStmt->execute();
    $classStmt->bind_param('i', $instIdB);
    $classStmt->execute();
    $classStmt->close();

    $deptStmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $deptNameA = "Department_A_{$suffix}";
    $deptStmt->bind_param("is", $instIdA, $deptNameA);
    $deptStmt->execute();
    $deptIdA = (int)$conn->insert_id;
    $createdDepartmentIds[] = $deptIdA;

    $deptNameB = "Department_B_{$suffix}";
    $deptStmt->bind_param("is", $instIdB, $deptNameB);
    $deptStmt->execute();
    $deptIdB = (int)$conn->insert_id;
    $createdDepartmentIds[] = $deptIdB;
    $deptStmt->close();

    $techStmt = $conn->prepare("INSERT INTO technologies (dept_id, name) VALUES (?, ?)");
    $techNameA = "Technology_A_{$suffix}";
    $techStmt->bind_param("is", $deptIdA, $techNameA);
    $techStmt->execute();
    $techIdA = (int)$conn->insert_id;
    $createdTechnologyIds[] = $techIdA;

    $techNameB = "Technology_B_{$suffix}";
    $techStmt->bind_param("is", $deptIdB, $techNameB);
    $techStmt->execute();
    $techIdB = (int)$conn->insert_id;
    $createdTechnologyIds[] = $techIdB;
    $techStmt->close();

    // Create FeeCatalogService instances
    $catSvcA = new FeeCatalogService($conn, $instIdA);
    $catSvcB = new FeeCatalogService($conn, $instIdB);

    // Create FeePlanService instances
    $planSvcA = new FeePlanService($conn, $instIdA, $catSvcA);
    $planSvcB = new FeePlanService($conn, $instIdB, $catSvcB);
    $feeSvcA = new FeeService($conn, $instIdA);

    // Create fee heads for Inst A and Inst B
    $headResA = $catSvcA->saveFeeHead("Tuition Fee {$suffix}", "tuition_academic", 5000.00, "TF_{$suffix}");
    $headIdA = (int)($headResA['head_id'] ?? 0);
    $createdHeadIds[] = $headIdA;

    $headResB = $catSvcB->saveFeeHead("Foreign Fee Head {$suffix}", "tuition_academic", 6000.00, "FFH_{$suffix}");
    $headIdB = (int)($headResB['head_id'] ?? 0);
    $createdHeadIds[] = $headIdB;

    // 7.1 Modern savePlan argument layout
    // Arguments: planId, name, planType, description, appliesClass, deptId, techId, planSessionId, itemLabels, itemAmounts,
    // extraArgs: [installmentNos, academicYearNos, skipForDirectEntry, itemNotes, itemMandatory, userEmail, feeHeadIds, shortCode]
    $saveResA = $planSvcA->savePlan(
        0,
        "Engineering DAE Tuition {$suffix}",
        "tuition",
        "Standard Diploma Plan",
        "DAE-1",
        $deptIdA,
        $techIdA,
        $sessIdA,
        ["Tuition Semester 1", "Lab & Workshop", "Library Charges"],
        [3000.00, 1500.00, 500.00],
        [1, 2, 3],                  // installmentNos (1..14)
        [1, 1, 1],                  // academicYearNos (1..3)
        [0, 1, 0],                  // skipForDirectEntry
        ["Regular", "Shop", "Lib"], // notes
        [1, 1, 0],                  // itemMandatory
        $emailA,                    // userEmail
        [$headIdA, null, null],     // feeHeadIds
        "DAE-T"                     // explicit shortCode
    );

    assertPlanCheck($saveResA['status'] === 'success', "Modern savePlan succeeded for Inst A");
    // Retrieve created plan ID
    $plansA = $planSvcA->getFeePlans();
    assertPlanCheck(count($plansA) === 1, "Inst A has exactly 1 fee plan after creation");
    $planIdA = (int)$plansA[0]['id'];
    $createdPlanIds[] = $planIdA;

    // 7.2 Total Rollup and Explicit Short Code
    assertPlanCheck((float)$plansA[0]['total_amount'] === 5000.00, "Plan item total rolled up to 5000.00 (3000 + 1500 + 500)");
    assertPlanCheck($plansA[0]['short_code'] === "DAE-T", "Explicit short code 'DAE-T' preserved in uppercase");
    assertPlanCheck((int)$plansA[0]['department_id'] === $deptIdA, "Same-tenant department linked to plan");
    assertPlanCheck((int)$plansA[0]['technology_id'] === $techIdA, "Same-tenant technology linked to plan");

    $dupCodeSave = $planSvcA->savePlan(
        0,
        "Duplicate Code Plan {$suffix}",
        "tuition",
        "Short code uniqueness guard",
        "DAE-1",
        $deptIdA,
        $techIdA,
        $sessIdA,
        ["Duplicate Code Item"],
        [1000.00],
        [1],
        [1],
        [0],
        [""],
        [1],
        $emailA,
        [$headIdA],
        "DAE-T"
    );
    assertPlanCheck($dupCodeSave['status'] === 'error' && strpos($dupCodeSave['message'], 'short code already exists') !== false, "savePlan rejects duplicate short_code in the same institution");

    // 7.3 Multi-tenant plan listing isolation
    $plansB = $planSvcB->getFeePlans();
    assertPlanCheck(count($plansB) === 0, "Tenant isolation: Inst B sees 0 fee plans from Inst A");

    // 7.4 Plan Details & Item Fields
    $detailsA = $planSvcA->getPlanDetails($planIdA);
    assertPlanCheck($detailsA['status'] === 'success', "getPlanDetails succeeded for Inst A");
    assertPlanCheck(count($detailsA['items']) === 3, "getPlanDetails returned exactly 3 items");
    assertPlanCheck(!empty($detailsA['fee_heads']), "getPlanDetails includes active fee heads catalog");

    // Verify item fields persistence: installment_no, academic_year_no, skip_for_direct_entry, notes, is_mandatory, fee_head_id
    $item1 = $detailsA['items'][0];
    $item2 = $detailsA['items'][1];
    $item3 = $detailsA['items'][2];
    assertPlanCheck((int)$item1['installment_no'] === 1, "Item 1 installment_no is 1");
    assertPlanCheck((int)$item1['academic_year_no'] === 1, "Item 1 academic_year_no is 1");
    assertPlanCheck((int)$item1['skip_for_direct_entry'] === 0, "Item 1 skip_for_direct_entry is 0");
    assertPlanCheck($item1['notes'] === "Regular", "Item 1 notes is 'Regular'");
    assertPlanCheck((int)$item1['is_mandatory'] === 1, "Item 1 is_mandatory is 1");
    assertPlanCheck((int)$item1['fee_head_id'] === $headIdA, "Item 1 linked to same-tenant fee_head_id ({$headIdA})");
    assertPlanCheck((int)$item2['skip_for_direct_entry'] === 0, "Legacy direct-entry skip input is normalized to 0");

    // Item ordering check
    assertPlanCheck((int)$item1['sort_order'] <= (int)$item2['sort_order'] && (int)$item2['sort_order'] <= (int)$item3['sort_order'], "Items ordered by sort_order ASC");

    // 7.5 Foreign fee plan detail retrieval isolation
    $foreignDetails = $planSvcB->getPlanDetails($planIdA);
    assertPlanCheck($foreignDetails['status'] === 'error', "Foreign getPlanDetails safely rejected");
    $foreignDetails2 = $planSvcB->getFeePlanDetails($planIdA);
    assertPlanCheck($foreignDetails2['status'] === 'error', "Foreign getFeePlanDetails safely rejected");

    // 7.6 Foreign fee-head ID rejection in savePlan
    $foreignHeadSave = $planSvcA->savePlan(
        0,
        "Illegal Head Plan",
        "tuition",
        "Testing foreign head rejection",
        null,
        null,
        null,
        $sessIdA,
        ["Invalid Head Item"],
        [1000.00],
        [1],
        [1],
        [0],
        ["Note"],
        [1],
        $emailA,
        [$headIdB] // Fee head belonging to Inst B!
    );
    assertPlanCheck($foreignHeadSave['status'] === 'error', "Foreign fee head ID rejected in savePlan");
    assertPlanCheck(strpos($foreignHeadSave['message'], 'does not belong to this institution') !== false, "Error message states fee head does not belong to institution");

    $foreignSessionSave = $planSvcA->savePlan(
        0, "Illegal Session Plan", "tuition", "Foreign session", null, null, null, $sessIdB,
        ["Item"], [100.00], ["Note"], [1], $emailA
    );
    assertPlanCheck($foreignSessionSave['status'] === 'error', "Foreign academic session rejected in savePlan");

    $foreignDepartmentSave = $planSvcA->savePlan(
        0, "Illegal Department Plan", "tuition", "Foreign department", null, $deptIdB, null, $sessIdA,
        ["Item"], [100.00], ["Note"], [1], $emailA
    );
    assertPlanCheck($foreignDepartmentSave['status'] === 'error', "Foreign department rejected in savePlan");

    $foreignTechnologySave = $planSvcA->savePlan(
        0, "Illegal Technology Plan", "tuition", "Foreign technology", null, null, $techIdB, $sessIdA,
        ["Item"], [100.00], ["Note"], [1], $emailA
    );
    assertPlanCheck($foreignTechnologySave['status'] === 'error', "Foreign technology rejected in savePlan");

    $invalidAmountSave = $planSvcA->savePlan(
        0, "Invalid Amount Plan", "scholarship", "Invalid amount guard", null, null, null, $sessIdA,
        ["Zero Scholarship Item"], [0.00], ["Note"], [1], $emailA
    );
    assertPlanCheck($invalidAmountSave['status'] === 'error', "savePlan rejects zero or negative item amounts");

    // 7.7 Foreign plan update rejection
    $foreignUpd = $planSvcB->savePlan(
        $planIdA, // Plan belonging to Inst A!
        "Hacked Plan Name",
        "tuition",
        "Tampering",
        null,
        null,
        null,
        $sessIdB,
        ["Item"],
        [1000.00],
        ["Note"],
        [1],
        $emailB
    );
    assertPlanCheck($foreignUpd['status'] === 'error', "Foreign plan update safely rejected");
    assertPlanCheck(strpos($foreignUpd['message'], 'Fee plan not found or access denied') !== false, "Error states plan not found or access denied");

    // Verify Inst A plan was not modified
    $plansAAfter = $planSvcA->getFeePlans();
    assertPlanCheck($plansAAfter[0]['name'] === "Engineering DAE Tuition {$suffix}", "Plan name unchanged after foreign update attempt");

    // 7.8 Legacy savePlan argument layout (< 6 extra args)
    // Extra args: [itemNotes, itemMandatory, userEmail]
    $legacySave = $planSvcA->savePlan(
        0,
        "Legacy Simple Plan {$suffix}",
        "monthly",
        "Legacy Layout Plan",
        null,
        null,
        null,
        $sessIdA,
        ["Monthly Fee"],
        [1200.00],
        ["Legacy Note"], // extraArgs[0]: itemNotes
        [1],             // extraArgs[1]: itemMandatory
        $emailA          // extraArgs[2]: userEmail
    );
    assertPlanCheck($legacySave['status'] === 'success', "Legacy savePlan layout (< 6 extraArgs) succeeded");
    $plansA2 = $planSvcA->getFeePlans();
    assertPlanCheck(count($plansA2) === 2, "Inst A now has 2 plans");
    $legacyPlan = null;
    foreach ($plansA2 as $p) {
        if ($p['name'] === "Legacy Simple Plan {$suffix}") {
            $legacyPlan = $p;
            break;
        }
    }
    assertPlanCheck($legacyPlan !== null, "Found created legacy plan");
    if ($legacyPlan) {
        $createdPlanIds[] = (int)$legacyPlan['id'];
        assertPlanCheck((float)$legacyPlan['total_amount'] === 1200.00, "Legacy plan total amount is 1200.00");
    }

    // 7.9 Transaction rollback on validation/database error in savePlan
    $countBefore = count($planSvcA->getFeePlans());
    $failSave = $planSvcA->savePlan(
        0,
        "Plan With Foreign Head",
        "tuition",
        "Fails on item insert",
        null,
        null,
        null,
        $sessIdA,
        ["Good Item", "Bad Item"],
        [1000.00, 2000.00],
        [1, 2],
        [1, 1],
        [0, 0],
        ["", ""],
        [1, 1],
        $emailA,
        [$headIdA, $headIdB] // Second item has foreign head ID!
    );
    assertPlanCheck($failSave['status'] === 'error', "Batch savePlan failed due to foreign head on second item");
    $countAfter = count($planSvcA->getFeePlans());
    assertPlanCheck($countBefore === $countAfter, "Transaction rollback left no partial plan or orphaned items");

    // ----------------------------------------------------------------------
    // 8. Clone Plan Operations & Security Audit
    // ----------------------------------------------------------------------
    echo "\n--- 8. Clone Plan Operations & Security Audit ---\n";
    // 8.1 Foreign source-plan clone rejection
    $forClone = $planSvcB->clonePlan($planIdA, $sessIdB, "Illegal Clone", $emailB);
    assertPlanCheck($forClone['status'] === 'error', "Foreign source plan clone rejected");
    assertPlanCheck(strpos($forClone['message'], 'Source plan not found') !== false, "Error message states 'Source plan not found'");

    // 8.2 Clone within same institution to target session
    $cloneRes = $planSvcA->clonePlan($planIdA, $sessIdA, "Cloned Engineering Plan {$suffix}", $emailA);
    assertPlanCheck($cloneRes['status'] === 'success', "clonePlan succeeded for legitimate owner");
    $clonedPlanId = (int)($cloneRes['new_plan_id'] ?? 0);
    assertPlanCheck($clonedPlanId > 0, "Cloned plan ID is valid ({$clonedPlanId})");
    $createdPlanIds[] = $clonedPlanId;

    // 8.3 Clone item-field parity
    $clonedDetails = $planSvcA->getPlanDetails($clonedPlanId);
    assertPlanCheck(count($clonedDetails['items']) === 3, "Cloned plan has exactly 3 items");
    assertPlanCheck((float)$clonedDetails['plan']['total_amount'] === 5000.00, "Cloned plan total_amount matches source (5000.00)");
    assertPlanCheck($clonedDetails['plan']['short_code'] === 'DAE-T', "Cloned plan preserves source short_code");
    assertPlanCheck($clonedDetails['plan']['description'] === 'Standard Diploma Plan', "Cloned plan preserves description without bind_param coercion");
    assertPlanCheck((int)$clonedDetails['plan']['department_id'] === $deptIdA, "Cloned plan preserves department_id");
    assertPlanCheck((int)$clonedDetails['plan']['technology_id'] === $techIdA, "Cloned plan preserves technology_id");
    $cItem1 = $clonedDetails['items'][0];
    assertPlanCheck($cItem1['label'] === "Tuition Semester 1", "Cloned Item 1 label matches source");
    assertPlanCheck((int)$cItem1['installment_no'] === 1, "Cloned Item 1 installment_no matches source");
    assertPlanCheck((int)$cItem1['fee_head_id'] === $headIdA, "Cloned Item 1 fee_head_id matches source");

    // 8.4 Foreign target-session rejection
    $conn->query("DELETE FROM admin_logs WHERE institution_id = {$instIdA}");
    $foreignSessClone = $planSvcA->clonePlan($planIdA, $sessIdB, "Foreign Target Session Clone {$suffix}", $emailA);
    assertPlanCheck($foreignSessClone['status'] === 'error', "Foreign target session rejected by clonePlan");
    assertPlanCheck(strpos($foreignSessClone['message'], 'Target session not found or access denied') !== false, "Foreign target session returns an explicit access error");

    // ----------------------------------------------------------------------
    // 9. Delete Plan Operations & Security Audit
    // ----------------------------------------------------------------------
    echo "\n--- 9. Delete Plan Operations & Security Audit ---\n";
    // 9.1 Foreign plan deletion rejection
    $conn->query("DELETE FROM admin_logs WHERE institution_id = {$instIdB}");
    $forDelRes = $planSvcB->deletePlan($planIdA, $emailB);

    // Verify Inst A plan was NOT actually deleted from the database
    $stillExists = $conn->query("SELECT id FROM fee_plans WHERE id = {$planIdA}")->num_rows > 0;
    assertPlanCheck($stillExists, "Foreign plan was not deleted from database");

    assertPlanCheck($forDelRes['status'] === 'error', "deletePlan returned error for foreign plan");
    $foreignDeleteLogs = (int)$conn->query("SELECT COUNT(*) FROM admin_logs WHERE institution_id = {$instIdB}")->fetch_row()[0];
    assertPlanCheck($foreignDeleteLogs === 0, "Foreign delete created no misleading audit record");

    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, 'Plan Guard Student', 'DAE-1', 'A', 'active')");
    $usedRoll = "DEV_PLAN_GUARD_{$suffix}";
    $studentStmt->bind_param("iiis", $instIdA, $sessIdA, $techIdA, $usedRoll);
    $studentStmt->execute();
    $studentIdA = (int)$conn->insert_id;
    $studentStmt->close();

    $assignmentTable = $conn->query("SHOW TABLES LIKE 'student_fee_plan_assignments'");
    if ($assignmentTable && $assignmentTable->num_rows > 0) {
        $asgnStmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, student_id, fee_plan_id, billing_mode, status) VALUES (?, ?, ?, ?, 'annual', 'active')");
        $asgnStmt->bind_param("iiii", $instIdA, $sessIdA, $studentIdA, $planIdA);
        $asgnStmt->execute();
        $asgnStmt->close();

        $unchangedAssignedUpdate = $planSvcA->savePlan(
            $planIdA,
            "Engineering DAE Tuition {$suffix}",
            "tuition",
            "Standard Diploma Plan",
            "DAE-1",
            $deptIdA,
            $techIdA,
            $sessIdA,
            ["Tuition Semester 1", "Lab & Workshop", "Library Charges"],
            [3000.00, 1500.00, 500.00],
            [1, 2, 3],
            [1, 1, 1],
            [0, 1, 0],
            ["Regular", "Shop", "Lib"],
            [1, 1, 0],
            $emailA,
            [$headIdA, null, null],
            "DAE-T"
        );
        assertPlanCheck(
            ($unchangedAssignedUpdate['status'] ?? '') === 'success' && !empty($unchangedAssignedUpdate['unchanged']),
            "savePlan accepts an unchanged package with active student assignments"
        );

        $scopeOnlyUpdate = $planSvcA->savePlan(
            $planIdA,
            "Engineering DAE Tuition {$suffix}",
            "tuition",
            "Standard Diploma Plan",
            null,
            $deptIdA,
            $techIdA,
            $sessIdA,
            ["Tuition Semester 1", "Lab & Workshop", "Library Charges"],
            [3000.00, 1500.00, 500.00],
            [1, 2, 3],
            [1, 1, 1],
            [0, 1, 0],
            ["Regular", "Shop", "Lib"],
            [1, 1, 0],
            $emailA,
            [$headIdA, null, null],
            "DAE-T"
        );
        $scopeOnlyDetails = $planSvcA->getPlanDetails($planIdA);
        assertPlanCheck(
            ($scopeOnlyUpdate['status'] ?? '') === 'success'
                && ($scopeOnlyDetails['plan']['applies_to_class'] ?? null) === null
                && count($scopeOnlyDetails['items'] ?? []) === 3,
            "savePlan permits scope-only changes without rewriting assigned fee items"
        );

        $assignedUpdate = $planSvcA->savePlan(
            $planIdA,
            "Blocked Assigned Plan Edit {$suffix}",
            "tuition",
            "Should not rewrite assigned plan items",
            "DAE-1",
            $deptIdA,
            $techIdA,
            $sessIdA,
            ["Changed Item"],
            [999.00],
            [1],
            [1],
            [0],
            [""],
            [1],
            $emailA,
            [$headIdA],
            "DAE-A"
        );
        assertPlanCheck($assignedUpdate['status'] === 'error' && strpos($assignedUpdate['message'], 'active student assignments') !== false, "savePlan blocks item rewrites for plans with active student assignments");

        $asgnDel = $conn->prepare("DELETE FROM student_fee_plan_assignments WHERE institution_id = ? AND student_id = ? AND fee_plan_id = ?");
        $asgnDel->bind_param("iii", $instIdA, $studentIdA, $planIdA);
        $asgnDel->execute();
        $asgnDel->close();
    }

    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, title, due_date, total_amount, status, consumer_number) VALUES (?, ?, ?, ?, 'Used Plan Invoice', CURDATE(), 5000.00, 'unpaid', ?)");
    $usedConsumer = "DEV_USED_{$suffix}";
    $stmt->bind_param("iiiis", $instIdA, $sessIdA, $studentIdA, $planIdA, $usedConsumer);
    $stmt->execute();
    $usedInvoiceId = (int)$conn->insert_id;
    $stmt->close();
    $usedDelete = $planSvcA->deletePlan($planIdA, $emailA);
    assertPlanCheck($usedDelete['status'] === 'error' && strpos($usedDelete['message'], 'already used') !== false, "deletePlan blocks plans linked to invoices");
    $usedUpdate = $planSvcA->savePlan(
        $planIdA,
        "Blocked Used Plan Edit {$suffix}",
        "tuition",
        "Should not rewrite used plan items",
        "DAE-1",
        $deptIdA,
        $techIdA,
        $sessIdA,
        ["Changed Item"],
        [999.00],
        [1],
        [1],
        [0],
        [""],
        [1],
        $emailA,
        [$headIdA],
        "DAE-X"
    );
    assertPlanCheck(
        $usedUpdate['status'] === 'error'
            && strpos($usedUpdate['message'], 'already has invoices') !== false
            && !empty($usedUpdate['requires_force_overwrite']),
        "savePlan requires explicit confirmation before rewriting plans linked to invoices"
    );

    $snapshotItem = $conn->query("SELECT id, fee_head_id, label, amount FROM fee_plan_items WHERE plan_id = {$planIdA} ORDER BY sort_order, id LIMIT 1")->fetch_assoc();
    $snapshotTitle = (string)$snapshotItem['label'];
    $snapshotAmount = (float)$snapshotItem['amount'];
    $snapshotPlanItemId = (int)$snapshotItem['id'];
    $snapshotHeadId = !empty($snapshotItem['fee_head_id']) ? (int)$snapshotItem['fee_head_id'] : null;
    $snapshotInsert = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_plan_item_id, fee_head_id, fee_head_title, category_type, amount, sort_order) VALUES (?, ?, ?, ?, ?, 'tuition_academic', ?, 0)");
    $snapshotInsert->bind_param('iiiisd', $instIdA, $usedInvoiceId, $snapshotPlanItemId, $snapshotHeadId, $snapshotTitle, $snapshotAmount);
    $snapshotInsert->execute();
    $snapshotInsert->close();

    if ($assignmentTable && $assignmentTable->num_rows > 0) {
        $activeAssignment = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, student_id, fee_plan_id, billing_mode, status) VALUES (?, ?, ?, ?, 'annual', 'active')");
        $activeAssignment->bind_param('iiii', $instIdA, $sessIdA, $studentIdA, $planIdA);
        $activeAssignment->execute();
        $activeAssignment->close();
    }

    $forceUpdate = $planSvcA->savePlan(
        $planIdA,
        "Overwritten Used Plan {$suffix}",
        "tuition",
        "Explicitly overwritten plan items",
        "DAE-1",
        $deptIdA,
        $techIdA,
        $sessIdA,
        ["Replacement Fee Head"],
        [7250.00],
        [1],
        [1],
        [0],
        ["Replacement"],
        [1],
        $emailA,
        [$headIdA],
        "DAE-X",
        true
    );
    $forceDetails = $planSvcA->getPlanDetails($planIdA);
    $preservedInvoiceItem = $conn->query("SELECT fee_head_title, amount FROM fee_invoice_items WHERE institution_id = {$instIdA} AND invoice_id = {$usedInvoiceId} LIMIT 1")->fetch_assoc();
    $preservedAssignmentCount = ($assignmentTable && $assignmentTable->num_rows > 0)
        ? (int)$conn->query("SELECT COUNT(*) FROM student_fee_plan_assignments WHERE institution_id = {$instIdA} AND student_id = {$studentIdA} AND fee_plan_id = {$planIdA} AND status = 'active'")->fetch_row()[0]
        : 0;
    assertPlanCheck(($forceUpdate['status'] ?? '') === 'success', "savePlan accepts an explicitly confirmed force overwrite");
    assertPlanCheck(
        count($forceDetails['items'] ?? []) === 1
            && ($forceDetails['items'][0]['label'] ?? '') === 'Replacement Fee Head'
            && (float)($forceDetails['plan']['total_amount'] ?? 0) === 7250.00,
        "force overwrite replaces live items on the same fee package ID"
    );
    assertPlanCheck(
        ($preservedInvoiceItem['fee_head_title'] ?? '') === $snapshotTitle
            && (float)($preservedInvoiceItem['amount'] ?? 0) === $snapshotAmount,
        "force overwrite preserves the issued invoice fee-head snapshot"
    );
    if ($assignmentTable && $assignmentTable->num_rows > 0) {
        assertPlanCheck($preservedAssignmentCount === 1, "force overwrite keeps the student's active assignment on the same package ID");
    }

    // 9.2 Legitimate deletion by owner
    $legitDel = $planSvcA->deletePlan($clonedPlanId, $emailA);
    assertPlanCheck($legitDel['status'] === 'success', "Legitimate deletePlan succeeded for owner");
    $clonedChk = $conn->query("SELECT id FROM fee_plans WHERE id = {$clonedPlanId}")->num_rows === 0;
    assertPlanCheck($clonedChk, "Cloned plan permanently removed from database");

    // ----------------------------------------------------------------------
    // 10. Facade End-to-End Delegation Verification
    // ----------------------------------------------------------------------
    echo "\n--- 10. Facade End-to-End Delegation Verification ---\n";
    $facadePlans = $feeSvcA->getFeePlans();
    $directPlans = $planSvcA->getFeePlans();
    assertPlanCheck(count($facadePlans) === count($directPlans), "Facade \$feeService->getFeePlans() count matches FeePlanService directly");

    $facadeDetails = $feeSvcA->getPlanDetails($planIdA);
    assertPlanCheck($facadeDetails['status'] === 'success', "Facade \$feeService->getPlanDetails() succeeded");

    $facadeFeePlanDetails = $feeSvcA->getFeePlanDetails($planIdA);
    assertPlanCheck($facadeFeePlanDetails['status'] === 'success', "Facade \$feeService->getFeePlanDetails() succeeded");

} finally {
    // ----------------------------------------------------------------------
    // 11. Fixture Teardown
    // ----------------------------------------------------------------------
    echo "\n--- 11. Teardown ---\n";
    if (!empty($createdPlanIds)) {
        $planList = implode(',', array_map('intval', $createdPlanIds));
        $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN ({$planList})");
        $conn->query("DELETE FROM fee_plans WHERE id IN ({$planList})");
    }
    if (isset($instIdA, $instIdB)) {
        $assignmentTable = $conn->query("SHOW TABLES LIKE 'student_fee_plan_assignments'");
        if ($assignmentTable && $assignmentTable->num_rows > 0) {
            $conn->query("DELETE FROM student_fee_plan_assignments WHERE institution_id IN ({$instIdA}, {$instIdB})");
        }
        $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN (SELECT id FROM fee_plans WHERE institution_id IN ({$instIdA}, {$instIdB}))");
        $conn->query("DELETE FROM fee_plans WHERE institution_id IN ({$instIdA}, {$instIdB})");
        $conn->query("DELETE FROM fee_heads WHERE institution_id IN ({$instIdA}, {$instIdB})");
        $conn->query("DELETE FROM academic_classes WHERE institution_id IN ({$instIdA}, {$instIdB})");
        if (!empty($createdTechnologyIds)) {
            $technologyList = implode(',', array_map('intval', $createdTechnologyIds));
            $conn->query("DELETE FROM technologies WHERE id IN ({$technologyList})");
        }
        if (!empty($createdDepartmentIds)) {
            $departmentList = implode(',', array_map('intval', $createdDepartmentIds));
            $conn->query("DELETE FROM departments WHERE id IN ({$departmentList})");
        }
        $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ({$instIdA}, {$instIdB})");
        $conn->query("DELETE FROM admin_logs WHERE institution_id IN ({$instIdA}, {$instIdB})");
        $conn->query("DELETE FROM institutions WHERE id IN ({$instIdA}, {$instIdB})");
    }
    echo "  [CLEANUP] Isolated test fixtures cleanly purged.\n";
}

echo "\n=== Summary: {$passCount} Passed, {$failCount} Failed ===\n";
exit($failCount === 0 ? 0 : 1);
