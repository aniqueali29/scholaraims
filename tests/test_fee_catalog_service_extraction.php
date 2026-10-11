<?php
/**
 * Test Suite: FeeCatalogService Extraction Verification (Phase 2.2)
 *
 * Verifies:
 * 1. includes/FeeCatalogService.php exists and defines FeeCatalogService.
 * 2. All eleven extracted methods exist on FeeCatalogService with exact signatures and static/instance status.
 * 3. FeeService retains all eleven public compatibility methods.
 * 4. Parameter names, types, defaults, and return types match between FeeService and FeeCatalogService.
 * 5. FeeService wrappers delegate to FeeCatalogService and contain no SQL/business logic.
 * 6. FeeService public API remains exactly 96 methods.
 * 7. Required Phase 2.1 (settingsService) and Phase 2.2 (catalogService) properties exist on FeeService.
 * 8. Static classification, category label resolution, and metadata behave correctly.
 * 9. Tenant isolation is enforced for fee heads and fee structures.
 * 10. Foreign-tenant update/delete/toggle actions are safely rejected.
 * 11. Default fee head creation is idempotent and deduplicated.
 * 12. Full facade delegation through FeeService functions end-to-end.
 * 13. Fixture teardown executes cleanly in all scenarios.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeCatalogService.php';
require_once __DIR__ . '/../includes/FeeService.php';

echo "=== Running FeeCatalogService Extraction Test Suite (Phase 2.2) ===\n\n";

$passCount = 0;
$failCount = 0;

function assertCatCheck(bool $condition, string $label): void {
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
$feesJs = file_get_contents(__DIR__ . '/../student_management/assets/js/fees.js');
assertCatCheck(str_contains($feesJs, "url.searchParams.set('subview', subview)"), 'Fee Management persists the selected subview in the URL');
assertCatCheck(substr_count($feesJs, 'fees.php?tab=structures&subview=catalog') >= 3, 'One-off template mutations reload the catalog subview');
$catalogFile = __DIR__ . '/../includes/FeeCatalogService.php';
assertCatCheck(file_exists($catalogFile), "includes/FeeCatalogService.php exists");
assertCatCheck(class_exists('FeeCatalogService'), "Class FeeCatalogService is defined and loadable");
assertCatCheck(class_exists('FeeService'), "Class FeeService is defined and loadable");

// --------------------------------------------------------------------------
// 2. FeeCatalogService Reflection & Method Status
// --------------------------------------------------------------------------
echo "\n--- 2. FeeCatalogService Reflection & Method Status ---\n";
$rcCatalog = new ReflectionClass('FeeCatalogService');
$rcFee = new ReflectionClass('FeeService');
$catalogSource = file_get_contents($catalogFile);
$classOffset = strpos($catalogSource, 'class FeeCatalogService');
$catalogPreamble = $classOffset === false ? $catalogSource : substr($catalogSource, 0, $classOffset);
assertCatCheck(
    strpos($catalogPreamble, "if (!defined('CSP_NONCE')") === false,
    "FeeCatalogService contains no ineffective direct-execution guard"
);

$expectedMethods = [
    'classifyFeeCategory'   => ['isStatic' => true,  'params' => 1, 'return' => 'string'],
    'getCategoryLabel'      => ['isStatic' => true,  'params' => 2, 'return' => 'string'],
    'getCategoryMeta'       => ['isStatic' => true,  'params' => 2, 'return' => 'array'],
    'getFeeHeads'           => ['isStatic' => false, 'params' => 2, 'return' => 'array'],
    'saveFeeHead'           => ['isStatic' => false, 'params' => 5, 'return' => 'array'],
    'ensureDefaultFeeHeads' => ['isStatic' => false, 'params' => 0, 'return' => 'void'],
    'getFeeStructures'      => ['isStatic' => false, 'params' => 0, 'return' => 'array'],
    'saveStructure'         => ['isStatic' => false, 'params' => 10, 'return' => 'array'],
    'updateStructure'       => ['isStatic' => false, 'params' => 11, 'return' => 'array'],
    'deleteStructure'       => ['isStatic' => false, 'params' => 2, 'return' => 'array'],
    'toggleStructure'       => ['isStatic' => false, 'params' => 1, 'return' => 'array'],
];

assertCatCheck($rcCatalog->hasMethod('__construct'), "FeeCatalogService has __construct");
$ctor = $rcCatalog->getMethod('__construct');
assertCatCheck($ctor->getNumberOfParameters() === 2, "FeeCatalogService::__construct accepts 2 parameters (mysqli \$conn, int \$institutionId)");

foreach ($expectedMethods as $mName => $mSpec) {
    assertCatCheck($rcCatalog->hasMethod($mName), "FeeCatalogService::{$mName} exists");
    if ($rcCatalog->hasMethod($mName)) {
        $rm = $rcCatalog->getMethod($mName);
        assertCatCheck($rm->isPublic(), "FeeCatalogService::{$mName} is public");
        assertCatCheck($rm->isStatic() === $mSpec['isStatic'], "FeeCatalogService::{$mName} is " . ($mSpec['isStatic'] ? "static" : "instance"));
        assertCatCheck($rm->getNumberOfParameters() === $mSpec['params'], "FeeCatalogService::{$mName} has {$mSpec['params']} parameter(s)");
        $rt = $rm->getReturnType();
        $rtName = $rt ? $rt->getName() : 'none';
        assertCatCheck($rtName === $mSpec['return'], "FeeCatalogService::{$mName} returns {$mSpec['return']} (found: {$rtName})");
    }
}

// --------------------------------------------------------------------------
// 3. Facade Compatibility & Signature Parity
// --------------------------------------------------------------------------
echo "\n--- 3. Facade Compatibility & Signature Parity ---\n";
foreach ($expectedMethods as $mName => $mSpec) {
    assertCatCheck($rcFee->hasMethod($mName), "FeeService retains compatibility wrapper for {$mName}");
    if ($rcFee->hasMethod($mName) && $rcCatalog->hasMethod($mName)) {
        $rmFee = $rcFee->getMethod($mName);
        $rmCat = $rcCatalog->getMethod($mName);

        assertCatCheck($rmFee->isPublic(), "FeeService::{$mName} is public");
        assertCatCheck($rmFee->isStatic() === $mSpec['isStatic'], "FeeService::{$mName} is " . ($mSpec['isStatic'] ? "static" : "instance"));

        // Parameter parity
        $feeParams = $rmFee->getParameters();
        $catParams = $rmCat->getParameters();
        assertCatCheck(count($feeParams) === count($catParams), "{$mName}: Parameter count matches (" . count($feeParams) . ")");

        for ($i = 0; $i < count($feeParams); $i++) {
            $fp = $feeParams[$i];
            $cp = $catParams[$i];
            assertCatCheck($fp->getName() === $cp->getName(), "{$mName} param {$i}: name '\${$fp->getName()}' matches '\${$cp->getName()}'");

            $fpType = $fp->getType() ? (string)$fp->getType() : 'none';
            $cpType = $cp->getType() ? (string)$cp->getType() : 'none';
            assertCatCheck($fpType === $cpType, "{$mName} param {$i}: type '{$fpType}' matches '{$cpType}'");

            assertCatCheck($fp->isOptional() === $cp->isOptional(), "{$mName} param {$i}: optionality matches");
            if ($fp->isDefaultValueAvailable()) {
                assertCatCheck($fp->getDefaultValue() === $cp->getDefaultValue(), "{$mName} param {$i}: default values match");
            }
        }

        // Return type parity
        $feeRt = $rmFee->getReturnType() ? (string)$rmFee->getReturnType() : 'none';
        $catRt = $rmCat->getReturnType() ? (string)$rmCat->getReturnType() : 'none';
        assertCatCheck($feeRt === $catRt, "{$mName}: return type '{$feeRt}' matches '{$catRt}'");
    }
}

// --------------------------------------------------------------------------
// 4. Wrapper Purity & One-Line Delegation Verification
// --------------------------------------------------------------------------
echo "\n--- 4. Wrapper Purity & One-Line Delegation Verification ---\n";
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

    if ($mSpec['isStatic']) {
        assertCatCheck(
            strpos($bodyCode, "FeeCatalogService::{$mName}(") !== false,
            "FeeService::{$mName} delegates statically to FeeCatalogService::{$mName} (Lines {$startLine}-{$endLine})"
        );
    } else {
        assertCatCheck(
            strpos($bodyCode, "\$this->catalogService->{$mName}(") !== false,
            "FeeService::{$mName} delegates to \$this->catalogService->{$mName} (Lines {$startLine}-{$endLine})"
        );
    }

    $forbiddenSql = ['SELECT ', 'UPDATE ', 'INSERT ', 'DELETE ', '->prepare(', '->query(', '->begin_transaction(', '->commit(', '->rollback('];
    $hasSql = false;
    foreach ($forbiddenSql as $sqlToken) {
        if (stripos($bodyCode, $sqlToken) !== false) {
            $hasSql = true;
            break;
        }
    }
    assertCatCheck(!$hasSql, "FeeService::{$mName} wrapper body contains zero SQL or transaction logic");
}

// --------------------------------------------------------------------------
// 5. FeeService Method Count & Property Verification
// --------------------------------------------------------------------------
echo "\n--- 5. FeeService Method Count & Property Verification ---\n";
$feeMethods = $rcFee->getMethods(ReflectionMethod::IS_PUBLIC);
assertCatCheck(count($feeMethods) === 96, "FeeService public API remains exactly 96 methods (Count: " . count($feeMethods) . ")");

// Verify required service properties exist on FeeService without asserting exact total property count
assertCatCheck($rcFee->hasProperty('settingsService'), "FeeService retains required Phase 2.1 property \$settingsService");
assertCatCheck($rcFee->hasProperty('catalogService'), "FeeService defines required Phase 2.2 property \$catalogService");

$propSettings = $rcFee->getProperty('settingsService');
assertCatCheck($propSettings->isPrivate(), "FeeService::\$settingsService is private");
assertCatCheck(($propSettings->getType() ? $propSettings->getType()->getName() : '') === 'FeeSettingsService', "FeeService::\$settingsService is typed FeeSettingsService");

$propCatalog = $rcFee->getProperty('catalogService');
assertCatCheck($propCatalog->isPrivate(), "FeeService::\$catalogService is private");
assertCatCheck(($propCatalog->getType() ? $propCatalog->getType()->getName() : '') === 'FeeCatalogService', "FeeService::\$catalogService is typed FeeCatalogService");

// --------------------------------------------------------------------------
// 6. Static Classification, Category Labels & Metadata
// --------------------------------------------------------------------------
echo "\n--- 6. Static Classification, Category Labels & Metadata ---\n";
// Classification tests
assertCatCheck(FeeCatalogService::classifyFeeCategory('Tuition Fee') === 'tuition_academic', "classifyFeeCategory('Tuition Fee') -> tuition_academic");
assertCatCheck(FeeCatalogService::classifyFeeCategory('Annual Academic Charges') === 'tuition_academic', "classifyFeeCategory('Annual Academic Charges') -> tuition_academic");
assertCatCheck(FeeCatalogService::classifyFeeCategory('Library & Lab Charges') === 'other_auxiliary', "classifyFeeCategory('Library & Lab Charges') -> other_auxiliary");
assertCatCheck(FeeCatalogService::classifyFeeCategory('Student ID Card') === 'other_auxiliary', "classifyFeeCategory('Student ID Card') -> other_auxiliary");
assertCatCheck(FeeCatalogService::classifyFeeCategory('SBTE Exam Fee') === 'sbte_board', "classifyFeeCategory('SBTE Exam Fee') -> sbte_board");
assertCatCheck(FeeCatalogService::classifyFeeCategory('Board Registration Surcharge') === 'sbte_board', "classifyFeeCategory('Board Registration Surcharge') -> sbte_board");

// Label tests
assertCatCheck(FeeCatalogService::getCategoryLabel('tuition_academic') === 'Tuition & Academic', "getCategoryLabel('tuition_academic') -> 'Tuition & Academic'");
assertCatCheck(FeeCatalogService::getCategoryLabel('other_auxiliary') === 'Other & Auxiliary Fees', "getCategoryLabel('other_auxiliary') -> 'Other & Auxiliary Fees'");
assertCatCheck(FeeCatalogService::getCategoryLabel('sbte_board', 'SBTE') === 'SBTE & Exam Fees', "getCategoryLabel('sbte_board', 'SBTE') -> 'SBTE & Exam Fees'");
assertCatCheck(FeeCatalogService::getCategoryLabel('sbte_board', 'Board') === 'Board & Exam Fees', "getCategoryLabel('sbte_board', 'Board') -> 'Board & Exam Fees'");
assertCatCheck(FeeCatalogService::getCategoryLabel('sbte_board', null) === 'Board & Exam Fees', "getCategoryLabel('sbte_board', null) -> 'Board & Exam Fees'");
assertCatCheck(FeeCatalogService::getCategoryLabel('sbte_board', '') === 'Board & Exam Fees', "getCategoryLabel('sbte_board', '') -> 'Board & Exam Fees'");
assertCatCheck(FeeCatalogService::getCategoryLabel('sbte_board', 'Federal Board') === 'Federal Board & Exam Fees', "getCategoryLabel('sbte_board', 'Federal Board') -> 'Federal Board & Exam Fees'");
assertCatCheck(FeeCatalogService::getCategoryLabel('sbte_board', 'Board & Exam Fees') === 'Board & Exam Fees', "getCategoryLabel('sbte_board', 'Board & Exam Fees') -> 'Board & Exam Fees'");

// Metadata tests
$metaTuition = FeeCatalogService::getCategoryMeta('tuition_academic');
assertCatCheck($metaTuition['label'] === 'Tuition & Academic' && $metaTuition['color'] === 'primary', "getCategoryMeta('tuition_academic') has correct label & color");
$metaBoard = FeeCatalogService::getCategoryMeta('sbte_board', 'KPK Board');
assertCatCheck($metaBoard['label'] === 'KPK Board & Exam Fees' && $metaBoard['color'] === 'info', "getCategoryMeta('sbte_board', 'KPK Board') incorporates custom board label");

// --------------------------------------------------------------------------
// 7. Functional Database Operations & Multi-Tenant Scoping
// --------------------------------------------------------------------------
echo "\n--- 7. Functional DB Operations & Multi-Tenant Scoping ---\n";
$suffix = strtoupper(bin2hex(random_bytes(3)));
$instA_name = "DEV_TEST_Cat_A_{$suffix}";
$instB_name = "DEV_TEST_Cat_B_{$suffix}";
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

try {
    $catSvcA = new FeeCatalogService($conn, $instIdA);
    $catSvcB = new FeeCatalogService($conn, $instIdB);
    $feeSvcA = new FeeService($conn, $instIdA);

    // 7.1 ensureDefaultFeeHeads idempotency
    $catSvcA->ensureDefaultFeeHeads();
    $headsA1 = $catSvcA->getFeeHeads();
    assertCatCheck(count($headsA1) === 10, "ensureDefaultFeeHeads seeded exactly 10 default heads for Inst A");

    $catSvcA->ensureDefaultFeeHeads();
    $headsA2 = $catSvcA->getFeeHeads();
    assertCatCheck(count($headsA2) === 10, "ensureDefaultFeeHeads is idempotent (count remained 10)");

    // Inst B should still have 0 heads
    $headsB = $catSvcB->getFeeHeads();
    assertCatCheck(count($headsB) === 0, "Tenant isolation: Inst B has 0 fee heads before seeding");

    // 7.2 Custom fee head creation & auto-categorization
    $saveHeadRes = $catSvcA->saveFeeHead('Computer Lab Maintenance', null, 750.00, 'LAB_MAINT_' . $suffix, 'IT lab maintenance');
    assertCatCheck($saveHeadRes['status'] === 'success', "saveFeeHead created custom fee head for Inst A");
    $customHeadId = (int)$saveHeadRes['head_id'];

    $labHeads = $catSvcA->getFeeHeads('other_auxiliary');
    $foundCustom = false;
    foreach ($labHeads as $lh) {
        if ((int)$lh['id'] === $customHeadId && $lh['category_type'] === 'other_auxiliary') {
            $foundCustom = true;
            break;
        }
    }
    assertCatCheck($foundCustom, "saveFeeHead auto-classified 'Computer Lab Maintenance' as 'other_auxiliary'");

    // Update fee head by title/code
    $updHeadRes = $catSvcA->saveFeeHead('Computer Lab Maintenance', 'other_auxiliary', 900.00, 'LAB_MAINT_' . $suffix, 'Updated IT lab');
    assertCatCheck($updHeadRes['status'] === 'success' && (int)$updHeadRes['head_id'] === $customHeadId, "saveFeeHead updated existing fee head without creating duplicate");

    // 7.3 Fee Structures CRUD & Tenant Scoping
    $saveStructRes = $catSvcA->saveStructure("DIT Semester Fee {$suffix}", 15000.00, 'one_time', null, null, null, $emailA, 'General', '', $customHeadId);
    assertCatCheck($saveStructRes['status'] === 'success', "saveStructure created fee structure for Inst A");

    $structsA = $catSvcA->getFeeStructures();
    assertCatCheck(count($structsA) >= 1, "getFeeStructures retrieved structures for Inst A");
    $structIdA = (int)$structsA[0]['id'];

    // Inst B should see 0 structures
    $structsB = $catSvcB->getFeeStructures();
    assertCatCheck(count($structsB) === 0, "Tenant isolation: Inst B sees 0 fee structures from Inst A");

    // Foreign-tenant update rejection (Inst B attempts to modify Inst A's structure)
    $foreignUpd = $catSvcB->updateStructure($structIdA, "Hacked Title", 1.00, 'monthly', 'tuition_academic', '', null, null, null, $emailB);
    assertCatCheck(($foreignUpd['status'] ?? '') === 'error', "Foreign-tenant update returns an error response");
    // Verify Inst A's structure was NOT modified
    $structsACheck = $catSvcA->getFeeStructures();
    assertCatCheck($structsACheck[0]['title'] === "DIT Semester Fee {$suffix}", "Foreign-tenant update safely rejected (Inst A title unchanged)");

    // Foreign-tenant toggle rejection (Inst B attempts to toggle Inst A's structure)
    $foreignToggle = $catSvcB->toggleStructure($structIdA);
    assertCatCheck(($foreignToggle['status'] ?? '') === 'error', "Foreign-tenant toggle returns an error response");
    $checkAAfterToggle = $conn->query("SELECT is_active FROM fee_structures WHERE id = {$structIdA}")->fetch_assoc();
    assertCatCheck((int)$checkAAfterToggle['is_active'] === 1, "Foreign-tenant toggle safely rejected (Inst A is_active unchanged)");

    // Foreign-tenant delete rejection (Inst B attempts to delete Inst A's structure)
    $foreignDel = $catSvcB->deleteStructure($structIdA, $emailB);
    assertCatCheck(($foreignDel['status'] ?? '') === 'error', "Foreign-tenant delete returns an error response");
    $checkAAfterDel = $conn->query("SELECT id FROM fee_structures WHERE id = {$structIdA}")->fetch_assoc();
    assertCatCheck(!empty($checkAAfterDel), "Foreign-tenant delete safely rejected (Inst A structure still exists)");

    $foreignAuditCount = (int)$conn->query("SELECT COUNT(*) FROM admin_logs WHERE institution_id = {$instIdB}")->fetch_row()[0];
    assertCatCheck($foreignAuditCount === 0, "Foreign-tenant mutations do not create misleading audit entries");

    // Legitimate update by Inst A
    $legitUpd = $catSvcA->updateStructure($structIdA, "DIT Updated Fee {$suffix}", 18000.00, 'one_time', 'tuition_academic', 'Updated desc', null, null, null, $emailA, $customHeadId);
    assertCatCheck($legitUpd['status'] === 'success', "Legitimate updateStructure by owner succeeded");

    // Legitimate toggle by Inst A
    $catSvcA->toggleStructure($structIdA);
    $toggledRow = $conn->query("SELECT is_active FROM fee_structures WHERE id = {$structIdA}")->fetch_assoc();
    assertCatCheck((int)$toggledRow['is_active'] === 0, "Legitimate toggleStructure flipped active status to 0");

    // Legitimate delete by Inst A
    $legitDel = $catSvcA->deleteStructure($structIdA, $emailA);
    assertCatCheck($legitDel['status'] === 'success', "Legitimate deleteStructure by owner succeeded");

    // ----------------------------------------------------------------------
    // 8. Facade End-to-End Delegation Verification
    // ----------------------------------------------------------------------
    echo "\n--- 8. Facade End-to-End Delegation Verification ---\n";
    assertCatCheck(FeeService::classifyFeeCategory('Tuition Fee') === 'tuition_academic', "Facade FeeService::classifyFeeCategory() delegates correctly");
    assertCatCheck(FeeService::getCategoryLabel('sbte_board', 'BISE') === 'BISE & Exam Fees', "Facade FeeService::getCategoryLabel() delegates correctly");

    $facadeMeta = FeeService::getCategoryMeta('tuition_academic');
    assertCatCheck(is_array($facadeMeta) && $facadeMeta['label'] === 'Tuition & Academic', "Facade FeeService::getCategoryMeta() delegates correctly");

    $facadeHeads = $feeSvcA->getFeeHeads();
    $catHeads = $catSvcA->getFeeHeads();
    assertCatCheck($facadeHeads === $catHeads, "Facade \$feeService->getFeeHeads() matches \$catalogService->getFeeHeads() identically");

    $facadeStructs = $feeSvcA->getFeeStructures();
    $catStructs = $catSvcA->getFeeStructures();
    assertCatCheck($facadeStructs === $catStructs, "Facade \$feeService->getFeeStructures() matches \$catalogService->getFeeStructures() identically");

} finally {
    // Teardown test data
    $conn->query("DELETE FROM fee_structures WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM fee_heads WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM admin_logs WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM institutions WHERE id IN ({$instIdA}, {$instIdB})");
}

echo "\n=== Summary: {$passCount} Passed, {$failCount} Failed ===\n";
exit($failCount === 0 ? 0 : 1);
