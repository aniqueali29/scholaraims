<?php
/**
 * Test Suite: FeeSettingsService Extraction Verification (Phase 2.1)
 *
 * Verifies:
 * 1. includes/FeeSettingsService.php exists and defines FeeSettingsService.
 * 2. All six extracted methods exist on FeeSettingsService with expected visibility and instance status.
 * 3. FeeService retains all six public compatibility methods.
 * 4. Parameter names, types, defaults, and return types match exactly between FeeService and FeeSettingsService.
 * 5. FeeService wrappers delegate to FeeSettingsService and contain no SQL/business logic.
 * 6. No financeSettingsCache reference remains anywhere in FeeService.php (property or tokens).
 * 7. The financeSettingsCache property exists, is static, and remains institution-keyed in FeeSettingsService.
 * 8. FeeService retains the public settings facade and its signatures.
 * 9. Functional delegation works end-to-end through the FeeService facade.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeSettingsService.php';
require_once __DIR__ . '/../includes/FeeService.php';

echo "=== Running FeeSettingsService Extraction Test Suite (Phase 2.1) ===\n\n";

$passCount = 0;
$failCount = 0;

function assertCheck(bool $condition, string $label): void {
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
$settingsFile = __DIR__ . '/../includes/FeeSettingsService.php';
assertCheck(file_exists($settingsFile), "includes/FeeSettingsService.php exists");
assertCheck(class_exists('FeeSettingsService'), "Class FeeSettingsService is defined and loadable");
assertCheck(class_exists('FeeService'), "Class FeeService is defined and loadable");

// --------------------------------------------------------------------------
// 2. FeeSettingsService Method Reflection
// --------------------------------------------------------------------------
echo "\n--- 2. FeeSettingsService Method Reflection ---\n";
$rcSettings = new ReflectionClass('FeeSettingsService');
$rcFee = new ReflectionClass('FeeService');
$settingsSource = file_get_contents($settingsFile);

$classOffset = strpos($settingsSource, 'class FeeSettingsService');
$settingsPreamble = $classOffset === false ? $settingsSource : substr($settingsSource, 0, $classOffset);
assertCheck(
    strpos($settingsPreamble, 'security.php') === false,
    "FeeSettingsService does not eagerly load security.php"
);
assertCheck(
    strpos($settingsSource, 'Exception in FeeService::decryptApiKey:') !== false,
    "decryptApiKey preserves the legacy exception log identifier"
);

$expectedMethods = [
    'decryptApiKey' => ['params' => 1, 'return' => 'string'],
    'getFinanceSettings' => ['params' => 0, 'return' => 'array'],
    'getInstitutionFinanceSettings' => ['params' => 0, 'return' => 'array'],
    'saveFinanceSettings' => ['params' => 2, 'return' => 'array'],
    'saveVoucherBankSettings' => ['params' => 2, 'return' => 'array'],
    'saveChallanPrintSettings' => ['params' => 1, 'return' => 'array'],
];

assertCheck($rcSettings->hasMethod('__construct'), "FeeSettingsService has __construct");
$ctor = $rcSettings->getMethod('__construct');
assertCheck($ctor->getNumberOfParameters() === 2, "FeeSettingsService::__construct accepts exactly 2 parameters (mysqli \$conn, int \$institutionId)");

foreach ($expectedMethods as $mName => $mSpec) {
    assertCheck($rcSettings->hasMethod($mName), "FeeSettingsService::{$mName} exists");
    if ($rcSettings->hasMethod($mName)) {
        $rm = $rcSettings->getMethod($mName);
        assertCheck($rm->isPublic(), "FeeSettingsService::{$mName} is public");
        assertCheck(!$rm->isStatic(), "FeeSettingsService::{$mName} is an instance method");
        assertCheck($rm->getNumberOfParameters() === $mSpec['params'], "FeeSettingsService::{$mName} has {$mSpec['params']} parameter(s)");
        $rt = $rm->getReturnType();
        $rtName = $rt ? $rt->getName() : 'none';
        assertCheck($rtName === $mSpec['return'], "FeeSettingsService::{$mName} returns {$mSpec['return']} (found: {$rtName})");
    }
}

// --------------------------------------------------------------------------
// 3. Facade Compatibility & Signature Matching
// --------------------------------------------------------------------------
echo "\n--- 3. Facade Compatibility & Signature Matching ---\n";
foreach ($expectedMethods as $mName => $mSpec) {
    assertCheck($rcFee->hasMethod($mName), "FeeService retains compatibility wrapper for {$mName}");
    if ($rcFee->hasMethod($mName) && $rcSettings->hasMethod($mName)) {
        $rmFee = $rcFee->getMethod($mName);
        $rmSet = $rcSettings->getMethod($mName);

        assertCheck($rmFee->isPublic(), "FeeService::{$mName} is public");
        assertCheck(!$rmFee->isStatic(), "FeeService::{$mName} is an instance method");

        // Parameter matching
        $feeParams = $rmFee->getParameters();
        $setParams = $rmSet->getParameters();
        assertCheck(count($feeParams) === count($setParams), "{$mName}: Parameter count matches between FeeService and FeeSettingsService (" . count($feeParams) . ")");

        for ($i = 0; $i < count($feeParams); $i++) {
            $fp = $feeParams[$i];
            $sp = $setParams[$i];
            assertCheck($fp->getName() === $sp->getName(), "{$mName} param {$i}: name '\${$fp->getName()}' matches '\${$sp->getName()}'");

            $fpType = $fp->getType() ? (string)$fp->getType() : 'none';
            $spType = $sp->getType() ? (string)$sp->getType() : 'none';
            assertCheck($fpType === $spType, "{$mName} param {$i}: type '{$fpType}' matches '{$spType}'");

            assertCheck($fp->isOptional() === $sp->isOptional(), "{$mName} param {$i}: optionality matches");
            if ($fp->isDefaultValueAvailable()) {
                assertCheck($fp->getDefaultValue() === $sp->getDefaultValue(), "{$mName} param {$i}: default values match");
            }
        }

        // Return type matching
        $feeRt = $rmFee->getReturnType() ? (string)$rmFee->getReturnType() : 'none';
        $setRt = $rmSet->getReturnType() ? (string)$rmSet->getReturnType() : 'none';
        assertCheck($feeRt === $setRt, "{$mName}: return type '{$feeRt}' matches '{$setRt}'");
    }
}

// --------------------------------------------------------------------------
// 4. Wrapper Implementation Purity (Delegation with No SQL / Business Logic)
// --------------------------------------------------------------------------
echo "\n--- 4. Wrapper Purity & One-Line Delegation Verification ---\n";
$feeServiceSource = file_get_contents(__DIR__ . '/../includes/FeeService.php');
$feeServiceLines = file(__DIR__ . '/../includes/FeeService.php');

foreach (array_keys($expectedMethods) as $mName) {
    $rmFee = $rcFee->getMethod($mName);
    $startLine = $rmFee->getStartLine();
    $endLine = $rmFee->getEndLine();

    // Extract executable lines inside the method body (excluding the function header line and closing brace)
    $bodyLines = [];
    for ($l = $startLine; $l < $endLine - 1; $l++) {
        $trimmed = trim($feeServiceLines[$l]);
        if ($trimmed !== '' && strpos($trimmed, '/*') === false && strpos($trimmed, '*') === false && strpos($trimmed, '//') === false) {
            $bodyLines[] = $trimmed;
        }
    }
    $bodyCode = implode("\n", $bodyLines);

    // Verify delegation to $this->settingsService->{mName}
    assertCheck(
        strpos($bodyCode, "\$this->settingsService->{$mName}(") !== false,
        "FeeService::{$mName} delegates to \$this->settingsService->{$mName} (Lines {$startLine}-{$endLine})"
    );

    // Verify NO direct SQL or transaction logic in method body
    $forbiddenSql = ['SELECT', 'UPDATE', 'INSERT', 'DELETE', '->prepare(', '->query(', '->begin_transaction(', '->commit(', '->rollback('];
    $hasSql = false;
    foreach ($forbiddenSql as $sqlToken) {
        if (stripos($bodyCode, $sqlToken) !== false) {
            $hasSql = true;
            break;
        }
    }
    assertCheck(!$hasSql, "FeeService::{$mName} body contains no direct SQL or transaction statements");
}

// --------------------------------------------------------------------------
// 5. Cache Ownership Migration
// --------------------------------------------------------------------------
echo "\n--- 5. Cache Ownership Migration Verification ---\n";
// FeeService must NOT have financeSettingsCache property
assertCheck(!$rcFee->hasProperty('financeSettingsCache'), "FeeService no longer has property \$financeSettingsCache");

// Token scan: ensure financeSettingsCache does not appear in FeeService.php tokens
$feeTokens = token_get_all($feeServiceSource);
$foundCacheTokenInFeeService = false;
foreach ($feeTokens as $token) {
    if (is_array($token) && $token[0] === T_VARIABLE && $token[1] === '$financeSettingsCache') {
        $foundCacheTokenInFeeService = true;
        break;
    }
    if (is_array($token) && $token[0] === T_STRING && $token[1] === 'financeSettingsCache') {
        $foundCacheTokenInFeeService = true;
        break;
    }
}
assertCheck(!$foundCacheTokenInFeeService, "FeeService.php contains zero variable or string tokens for financeSettingsCache");

// FeeSettingsService must have private static $financeSettingsCache
assertCheck($rcSettings->hasProperty('financeSettingsCache'), "FeeSettingsService owns property \$financeSettingsCache");
$propSettings = $rcSettings->getProperty('financeSettingsCache');
assertCheck($propSettings->isPrivate(), "FeeSettingsService::\$financeSettingsCache is private");
assertCheck($propSettings->isStatic(), "FeeSettingsService::\$financeSettingsCache is static");

// --------------------------------------------------------------------------
// 6. Static Institution-Keyed Cache Behavior
// --------------------------------------------------------------------------
echo "\n--- 6. Static Institution-Keyed Cache Behavior ---\n";
$propSettings->setAccessible(true);

// Clear initial cache for test
$propSettings->setValue(null, []);

// Create 2 test institutions
$suffix = strtoupper(bin2hex(random_bytes(3)));
$instA_name = "DEV_TEST_Ext_A_{$suffix}";
$instB_name = "DEV_TEST_Ext_B_{$suffix}";
$emailA = strtolower($instA_name) . '@example.invalid';
$emailB = strtolower($instB_name) . '@example.invalid';

$stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
$stmt->bind_param('ss', $instA_name, $emailA);
$stmt->execute();
$instIdA = (int)$conn->insert_id;

$stmt->bind_param('ss', $instB_name, $emailB);
$stmt->execute();
$instIdB = (int)$conn->insert_id;
$instIdMissing = $instIdB + 100000;
$stmt->close();

$conn->query("INSERT INTO global_attendance_settings (institution_id, scanner_class_name, enable_sms, messaging_mode) VALUES ({$instIdA}, '', 1, 'sms')");
$conn->query("INSERT INTO global_attendance_settings (institution_id, scanner_class_name, enable_sms, messaging_mode) VALUES ({$instIdB}, '', 0, 'whatsapp')");

try {
    // Instantiate two distinct instances for Inst A and Inst B
    $svcA1 = new FeeSettingsService($conn, $instIdA);
    $svcA2 = new FeeSettingsService($conn, $instIdA);
    $svcB = new FeeSettingsService($conn, $instIdB);
    $svcMissing = new FeeSettingsService($conn, $instIdMissing);

    // Call getFinanceSettings on svcA1
    $settingsA = $svcA1->getFinanceSettings();
    assertCheck((int)($settingsA['enable_sms'] ?? -1) === 1, "svcA1 retrieved enable_sms = 1 for Inst A");

    // Inspect static cache contents via reflection
    $cacheVal1 = $propSettings->getValue();
    assertCheck(isset($cacheVal1[$instIdA]), "Static cache is keyed by institutionId ({$instIdA})");
    assertCheck(!isset($cacheVal1[$instIdB]), "Static cache does not contain Inst B before query");

    // Query via second instance for Inst A (should hit static cache)
    $settingsA2 = $svcA2->getFinanceSettings();
    assertCheck($settingsA2 === $settingsA, "svcA2 retrieved identical settings from static cache");

    // Query Inst B
    $settingsB = $svcB->getFinanceSettings();
    assertCheck((int)($settingsB['enable_sms'] ?? -1) === 0, "svcB retrieved enable_sms = 0 for Inst B");

    $cacheVal2 = $propSettings->getValue();
    assertCheck(isset($cacheVal2[$instIdA]) && isset($cacheVal2[$instIdB]), "Static cache holds distinct entries for both Inst A and Inst B");

    $missingSettings = $svcMissing->getFinanceSettings();
    assertCheck(
        ($missingSettings['late_fee_type'] ?? null) === 'fixed'
            && (float)($missingSettings['late_fee_value'] ?? -1) === 0.0
            && (int)($missingSettings['late_fee_grace_days'] ?? -1) === 0
            && (int)($missingSettings['late_fee_enabled'] ?? -1) === 0
            && (int)($missingSettings['late_fee_apply_on_print'] ?? -1) === 0,
        'Missing settings row receives safe late-fee defaults'
    );

    // Test cache invalidation on saveFinanceSettings
    $svcA1->saveFinanceSettings(['enable_sms' => 0]);
    $cacheVal3 = $propSettings->getValue();
    assertCheck(!isset($cacheVal3[$instIdA]), "saveFinanceSettings correctly invalidated cache for Inst A");
    assertCheck(isset($cacheVal3[$instIdB]), "saveFinanceSettings left Inst B cache uninvalidated");

} finally {
    // Teardown
    $conn->query("DELETE FROM global_attendance_settings WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM institutions WHERE id IN ({$instIdA}, {$instIdB})");
}

// --------------------------------------------------------------------------
// 7. Method Count & Unrelated Signature Integrity
// --------------------------------------------------------------------------
echo "\n--- 7. FeeService Public Settings API ---\n";
$feeMethods = $rcFee->getMethods(ReflectionMethod::IS_PUBLIC);
$publicNames = array_map(static fn(ReflectionMethod $method): string => $method->getName(), $feeMethods);
assertCheck(!array_diff(array_keys($expectedMethods), $publicNames), 'All settings methods remain public on FeeService');

// Verify the Phase 2.1 properties without blocking later service extractions.
$feeProps = $rcFee->getProperties();
$feePropNames = array_map(static fn(ReflectionProperty $property): string => $property->getName(), $feeProps);
$requiredFeeProps = ['conn', 'institutionId', 'activeSessionId', 'instTz', 'settingsService'];
assertCheck(
    array_diff($requiredFeeProps, $feePropNames) === [],
    "FeeService retains all required Phase 2.1 properties"
);
assertCheck($rcFee->hasProperty('settingsService'), "FeeService has property \$settingsService");
$propSetSvc = $rcFee->getProperty('settingsService');
assertCheck($propSetSvc->isPrivate(), "FeeService::\$settingsService is private");
$propSetSvcType = $propSetSvc->getType() ? $propSetSvc->getType()->getName() : '';
assertCheck($propSetSvcType === 'FeeSettingsService', "FeeService::\$settingsService is typed FeeSettingsService");

// --------------------------------------------------------------------------
// 8. End-to-End Facade Delegation
// --------------------------------------------------------------------------
echo "\n--- 8. End-to-End Facade Delegation ---\n";
$feeSvcFixture = new FeeService($conn, 1);

// Test decryptApiKey empty pass-through
$emptyDec = $feeSvcFixture->decryptApiKey(null);
assertCheck($emptyDec === '', "FeeService::decryptApiKey(null) returns empty string via facade");

// Test decryptApiKey invalid length pass-through
$shortDec = $feeSvcFixture->decryptApiKey(base64_encode('short'));
assertCheck($shortDec === '', "FeeService::decryptApiKey('short') returns empty string via facade");

// Test getInstitutionFinanceSettings via facade
$instRow = $feeSvcFixture->getInstitutionFinanceSettings();
assertCheck(is_array($instRow), "FeeService::getInstitutionFinanceSettings() returns array via facade");

echo "\n=== Summary: {$passCount} Passed, {$failCount} Failed ===\n";
exit($failCount === 0 ? 0 : 1);
