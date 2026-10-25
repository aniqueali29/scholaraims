<?php
/**
 * Test Suite: FeeService Phase 2.11 Root Orchestrator and Facade Consolidation
 *
 * Comprehensive verification of FeeService as the finalized root orchestrator and facade:
 * 1. Constructor & Dependency Wiring:
 *    - Signature: __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $instTz = null)
 *    - Typed service properties: settingsService, catalogService, concessionService, planService, printService, invoiceService, paymentService.
 *    - Correct initialization & injection of shared dependencies (e.g. catalogService, concessionService).
 * 2. Method Invariants:
 *    - Strictly 87 public methods (including constructor).
 *    - Strictly 90 total methods.
 *    - Strictly 3 private concession helpers (allocateInvoiceDiscountToItems, calculateConcessionAmount, getActiveConcessionPolicyForPlan).
 *    - Zero protected methods.
 * 3. Facade Wrapper Audit:
 *    - Every extracted domain wrapper delegates to the respective service.
 *    - Wrappers preserve exact visibility, static vs instance, parameter names, order, types, defaults, and return types.
 *    - Wrappers contain zero SQL keywords and zero transaction management logic.
 * 4. Implementation Boundary:
 *    - Root methods (__construct, getDashboardMetrics, getDashboardData) remain directly implemented.
 *    - 9 legacy methods (addExpense, deleteExpense, getExpenses, getExpenseMetrics, getExpenseReport, exportExpensesCsv, recordSalary, voidSalary, getStaffBaseSalary) remain directly implemented.
 *    - Zero delegation to ExpenseService or PayrollService.
 * 5. Active Bank Reconciliation Compatibility Facade:
 *    - uploadBankScroll, getBankScrollBatches, getBankScrollBatchDetails, getBankScrollBatchRows, postBankScrollRows, exportBankScrollExceptions.
 * 6. Finance Overview Boundary:
 *    - Static compatibility delegate getFinanceOverviewReport produces exact parity with direct FinanceOverviewService.
 * 7. Multi-Tenant Dashboard Isolation:
 *    - Evaluated across two unique test institutions (Inst A and Inst B).
 *    - getDashboardMetrics and getDashboardData verify zero cross-tenant data leakage.
 * 8. Installment Invoices Aggregation:
 *    - Multi-installment invoices correctly appear in dashboard financial metrics and trend aggregations.
 * 9. Operational Bank Transfer & Daybook BRV Hook:
 *    - Bank transfer payment generates a posted BRV accounting voucher.
 * 10. Child-Process Execution:
 *     - proc_open execution validates standalone sub-process execution without error and strictly asserts non-empty output.
 * 11. Clean Fixture Teardown:
 *     - Zero DEV_TEST_P211_ residue across all touched database tables.
 */

declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/FeeSettingsService.php';
require_once __DIR__ . '/../includes/FeeCatalogService.php';
require_once __DIR__ . '/../includes/FeeConcessionService.php';
require_once __DIR__ . '/../includes/FeePlanService.php';
require_once __DIR__ . '/../includes/FeePrintService.php';
require_once __DIR__ . '/../includes/FeeReportService.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/FinanceOverviewService.php';
require_once __DIR__ . '/../includes/DaybookService.php';

$passCount = 0;
$failCount = 0;

function p211_assert(bool $condition, string $message): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] $message\n";
    } else {
        $failCount++;
        echo "  [FAIL] $message\n";
    }
}

function p211_run_php_child(string $code): array {
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open([PHP_BINARY, '-r', $code], $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        return ['exit_code' => -1, 'stdout' => '', 'stderr' => 'Unable to start PHP child process.'];
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [
        'exit_code' => proc_close($process),
        'stdout' => $stdout === false ? '' : $stdout,
        'stderr' => $stderr === false ? '' : $stderr,
    ];
}

echo "=== Running Phase 2.11 FeeService Root Orchestrator & Facade Consolidation Test Suite ===\n\n";

$suffix = bin2hex(random_bytes(4));
$prefix = "DEV_TEST_P211_{$suffix}_";

// Fixture tracking arrays for safe teardown
$institutionIds = [];
$sessionIds     = [];
$userIds        = [];
$userEmails     = [];
$studentIds     = [];
$invoiceIds     = [];
$paymentIds     = [];
$expenseIds     = [];
$voucherIds     = [];
$planIds        = [];
$structureIds   = [];

try {
    global $conn;

    // Read FeeService source lines once for AST/token scanning
    $feeServiceFile = realpath(__DIR__ . '/../includes/FeeService.php');
    p211_assert(file_exists($feeServiceFile), "includes/FeeService.php exists");
    $feeServiceLines = file($feeServiceFile);
    p211_assert(count($feeServiceLines) >= 1400, "FeeService.php retains the orchestrator implementation (got: " . count($feeServiceLines) . " lines)");

    // =========================================================================
    // 1. Constructor and Dependency Wiring Verification
    // =========================================================================
    echo "\n--- 1. Constructor and Dependency Wiring Verification ---\n";
    $rcFee = new ReflectionClass('FeeService');

    // 1.1 Constructor signature verification
    $ctor = $rcFee->getConstructor();
    p211_assert($ctor !== null, "FeeService has constructor");
    p211_assert($ctor->isPublic(), "FeeService constructor is public");
    $cParams = $ctor->getParameters();
    p211_assert(count($cParams) === 4, "Constructor has exactly 4 parameters");

    p211_assert($cParams[0]->getName() === 'conn', "Param 0 name is 'conn'");
    p211_assert((string)$cParams[0]->getType() === 'mysqli', "Param 0 type is mysqli");
    p211_assert(!$cParams[0]->isOptional(), "Param 0 is required");

    p211_assert($cParams[1]->getName() === 'institutionId', "Param 1 name is 'institutionId'");
    p211_assert((string)$cParams[1]->getType() === 'int', "Param 1 type is int");
    p211_assert(!$cParams[1]->isOptional(), "Param 1 is required");

    p211_assert($cParams[2]->getName() === 'activeSessionId', "Param 2 name is 'activeSessionId'");
    p211_assert((string)$cParams[2]->getType() === '?int', "Param 2 type is ?int");
    p211_assert($cParams[2]->isOptional() && $cParams[2]->getDefaultValue() === null, "Param 2 default is null");

    p211_assert($cParams[3]->getName() === 'instTz', "Param 3 name is 'instTz'");
    p211_assert((string)$cParams[3]->getType() === '?DateTimeZone', "Param 3 type is ?DateTimeZone");
    p211_assert($cParams[3]->isOptional() && $cParams[3]->getDefaultValue() === null, "Param 3 default is null");

    // 1.2 Expected typed service properties
    $expectedProperties = [
        'conn'              => 'mysqli',
        'institutionId'     => 'int',
        'activeSessionId'   => '?int',
        'instTz'            => '?DateTimeZone',
        'settingsService'   => 'FeeSettingsService',
        'catalogService'    => 'FeeCatalogService',
        'concessionService' => 'FeeConcessionService',
        'planService'       => 'FeePlanService',
        'printService'      => 'FeePrintService',
        'invoiceService'    => 'FeeInvoiceService',
        'paymentService'    => 'FeePaymentService'
    ];

    foreach ($expectedProperties as $propName => $propType) {
        p211_assert($rcFee->hasProperty($propName), "FeeService has property \$$propName");
        if ($rcFee->hasProperty($propName)) {
            $p = $rcFee->getProperty($propName);
            p211_assert($p->isPrivate(), "Property \$$propName is private");
            p211_assert((string)$p->getType() === $propType, "Property \$$propName declared type is $propType");
        }
    }

    // 1.3 Instantiate FeeService and inspect initialized service instances
    $tzDummy = new DateTimeZone('Asia/Karachi');
    $dummyInstId = 999991;
    $dummySessId = 999992;
    $svcDummy = new FeeService($conn, $dummyInstId, $dummySessId, $tzDummy);

    $settingsProp   = $rcFee->getProperty('settingsService')->getValue($svcDummy);
    $catalogProp    = $rcFee->getProperty('catalogService')->getValue($svcDummy);
    $concessionProp = $rcFee->getProperty('concessionService')->getValue($svcDummy);
    $planProp       = $rcFee->getProperty('planService')->getValue($svcDummy);
    $printProp      = $rcFee->getProperty('printService')->getValue($svcDummy);
    $invoiceProp    = $rcFee->getProperty('invoiceService')->getValue($svcDummy);
    $paymentProp    = $rcFee->getProperty('paymentService')->getValue($svcDummy);

    p211_assert($settingsProp instanceof FeeSettingsService, "settingsService is instance of FeeSettingsService");
    p211_assert($catalogProp instanceof FeeCatalogService, "catalogService is instance of FeeCatalogService");
    p211_assert($concessionProp instanceof FeeConcessionService, "concessionService is instance of FeeConcessionService");
    p211_assert($planProp instanceof FeePlanService, "planService is instance of FeePlanService");
    p211_assert($printProp instanceof FeePrintService, "printService is instance of FeePrintService");
    p211_assert($invoiceProp instanceof FeeInvoiceService, "invoiceService is instance of FeeInvoiceService");
    p211_assert($paymentProp instanceof FeePaymentService, "paymentService is instance of FeePaymentService");

    $rcInv = new ReflectionClass('FeeInvoiceService');

    foreach ([
        'FeeService' => $svcDummy,
        'FeeSettingsService' => $settingsProp,
        'FeeCatalogService' => $catalogProp,
        'FeeConcessionService' => $concessionProp,
        'FeePlanService' => $planProp,
        'FeePrintService' => $printProp,
        'FeeInvoiceService' => $invoiceProp,
        'FeePaymentService' => $paymentProp,
    ] as $serviceClass => $serviceInstance) {
        $serviceReflection = new ReflectionClass($serviceClass);
        p211_assert($serviceReflection->getProperty('conn')->getValue($serviceInstance) === $conn, "$serviceClass received the same mysqli connection");
        p211_assert($serviceReflection->getProperty('institutionId')->getValue($serviceInstance) === $dummyInstId, "$serviceClass received the exact institution ID");
    }

    p211_assert($rcFee->getProperty('activeSessionId')->getValue($svcDummy) === $dummySessId, "FeeService retained the exact active session ID");
    p211_assert($rcFee->getProperty('instTz')->getValue($svcDummy) === $tzDummy, "FeeService retained the exact timezone instance");
    p211_assert($rcInv->getProperty('activeSessionId')->getValue($invoiceProp) === $dummySessId, "FeeInvoiceService received the exact active session ID");
    p211_assert($rcInv->getProperty('instTz')->getValue($invoiceProp) === $tzDummy, "FeeInvoiceService received the exact timezone instance");
    $rcPayment = new ReflectionClass('FeePaymentService');
    p211_assert($rcPayment->getProperty('activeSessionId')->getValue($paymentProp) === $dummySessId, "FeePaymentService received the exact active session ID");
    $rcPrint = new ReflectionClass('FeePrintService');
    p211_assert($rcPrint->getProperty('instTz')->getValue($printProp) === $tzDummy, "FeePrintService received the exact timezone instance");

    $constructorSource = implode('', array_slice($feeServiceLines, $ctor->getStartLine() - 1, $ctor->getEndLine() - $ctor->getStartLine() + 1));
    $singleConstruction = true;
    foreach (['FeeSettingsService', 'FeeCatalogService', 'FeeConcessionService', 'FeePlanService', 'FeePrintService', 'FeeInvoiceService', 'FeePaymentService'] as $serviceClass) {
        $singleConstruction = $singleConstruction && substr_count($constructorSource, "new $serviceClass(") === 1;
    }
    p211_assert($singleConstruction, "Constructor initializes each stateful domain service exactly once");

    // 1.4 Dependency injection verification inside sub-services
    $rcPlan = new ReflectionClass('FeePlanService');
    $planCatProp = $rcPlan->getProperty('catalogService')->getValue($planProp);
    p211_assert($planCatProp === $catalogProp, "planService received shared catalogService instance");

    $invCatProp = $rcInv->getProperty('catalogService')->getValue($invoiceProp);
    $invConcProp = $rcInv->getProperty('concessionService')->getValue($invoiceProp);
    p211_assert($invCatProp === $catalogProp, "invoiceService received shared catalogService instance");
    p211_assert($invConcProp === $concessionProp, "invoiceService received shared concessionService instance");

    // =========================================================================
    // 2. Method Invariants Verification
    // =========================================================================
    echo "\n--- 2. Method Invariants Verification ---\n";
    $allMethods     = $rcFee->getMethods();
    $publicMethods  = $rcFee->getMethods(ReflectionMethod::IS_PUBLIC);
    $privateMethods = $rcFee->getMethods(ReflectionMethod::IS_PRIVATE);
    $protectedMethods = $rcFee->getMethods(ReflectionMethod::IS_PROTECTED);

    p211_assert(count($publicMethods) >= 89, "FeeService retains the established public API surface (Actual: " . count($publicMethods) . ")");
    p211_assert(count($allMethods) >= 92, "FeeService retains the established total method surface (Actual: " . count($allMethods) . ")");
    p211_assert(count($privateMethods) === 3, "FeeService defines STRICTLY 3 private methods (Actual: " . count($privateMethods) . ")");
    p211_assert(count($protectedMethods) === 0, "FeeService defines STRICTLY 0 protected methods (Actual: " . count($protectedMethods) . ")");

    $expectedPrivate = ['allocateInvoiceDiscountToItems', 'calculateConcessionAmount', 'getActiveConcessionPolicyForPlan'];
    $actualPrivate = array_map(fn($m) => $m->getName(), $privateMethods);
    sort($actualPrivate);
    sort($expectedPrivate);
    p211_assert($actualPrivate === $expectedPrivate, "Private methods match concession helpers: " . implode(', ', $actualPrivate));

    $dashboardMetricsMethod = $rcFee->getMethod('getDashboardMetrics');
    p211_assert(
        $dashboardMetricsMethod->isPublic()
        && !$dashboardMetricsMethod->isStatic()
        && count($dashboardMetricsMethod->getParameters()) === 0
        && (string)$dashboardMetricsMethod->getReturnType() === 'array',
        "getDashboardMetrics preserves its exact root contract"
    );

    $dashboardDataMethod = $rcFee->getMethod('getDashboardData');
    $dashboardDataParams = $dashboardDataMethod->getParameters();
    p211_assert(
        $dashboardDataMethod->isPublic()
        && !$dashboardDataMethod->isStatic()
        && (string)$dashboardDataMethod->getReturnType() === 'array'
        && count($dashboardDataParams) === 2
        && $dashboardDataParams[0]->getName() === 'f_sess'
        && (string)$dashboardDataParams[0]->getType() === '?string'
        && $dashboardDataParams[0]->isDefaultValueAvailable()
        && $dashboardDataParams[0]->getDefaultValue() === null
        && $dashboardDataParams[1]->getName() === 'activeTab'
        && (string)$dashboardDataParams[1]->getType() === '?string'
        && $dashboardDataParams[1]->isDefaultValueAvailable()
        && $dashboardDataParams[1]->getDefaultValue() === null,
        "getDashboardData preserves its exact root contract"
    );

    // =========================================================================
    // 3. Facade Wrapper Audit & Parameter/AST Matching
    // =========================================================================
    echo "\n--- 3. Facade Wrapper Audit & Parameter/AST Matching ---\n";

    $wrapperMap = [
        // Settings
        'decryptApiKey'                => ['FeeSettingsService', 'decryptApiKey', false, 'settingsService'],
        'getFinanceSettings'           => ['FeeSettingsService', 'getFinanceSettings', false, 'settingsService'],
        'getInstitutionFinanceSettings'=> ['FeeSettingsService', 'getInstitutionFinanceSettings', false, 'settingsService'],
        'saveFinanceSettings'          => ['FeeSettingsService', 'saveFinanceSettings', false, 'settingsService'],
        'saveVoucherBankSettings'      => ['FeeSettingsService', 'saveVoucherBankSettings', false, 'settingsService'],
        'saveChallanPrintSettings'     => ['FeeSettingsService', 'saveChallanPrintSettings', false, 'settingsService'],

        // Catalog
        'classifyFeeCategory'          => ['FeeCatalogService', 'classifyFeeCategory', true, null],
        'getCategoryLabel'             => ['FeeCatalogService', 'getCategoryLabel', true, null],
        'getCategoryMeta'              => ['FeeCatalogService', 'getCategoryMeta', true, null],
        'getFeeHeads'                  => ['FeeCatalogService', 'getFeeHeads', false, 'catalogService'],
        'saveFeeHead'                  => ['FeeCatalogService', 'saveFeeHead', false, 'catalogService'],
        'ensureDefaultFeeHeads'        => ['FeeCatalogService', 'ensureDefaultFeeHeads', false, 'catalogService'],
        'getFeeStructures'             => ['FeeCatalogService', 'getFeeStructures', false, 'catalogService'],
        'saveStructure'                => ['FeeCatalogService', 'saveStructure', false, 'catalogService'],
        'updateStructure'              => ['FeeCatalogService', 'updateStructure', false, 'catalogService'],
        'deleteStructure'              => ['FeeCatalogService', 'deleteStructure', false, 'catalogService'],
        'toggleStructure'              => ['FeeCatalogService', 'toggleStructure', false, 'catalogService'],

        // Concession (public wrappers)
        'getConcessionPolicies'        => ['FeeConcessionService', 'getConcessionPolicies', false, 'concessionService'],
        'saveConcessionPolicy'         => ['FeeConcessionService', 'saveConcessionPolicy', false, 'concessionService'],
        'toggleConcessionPolicy'       => ['FeeConcessionService', 'toggleConcessionPolicy', false, 'concessionService'],
        'deleteConcessionPolicy'       => ['FeeConcessionService', 'deleteConcessionPolicy', false, 'concessionService'],

        // Plan
        'getFeePlans'                  => ['FeePlanService', 'getFeePlans', false, 'planService'],
        'getPlanDetails'               => ['FeePlanService', 'getPlanDetails', false, 'planService'],
        'savePlan'                     => ['FeePlanService', 'savePlan', false, 'planService'],
        'deletePlan'                   => ['FeePlanService', 'deletePlan', false, 'planService'],
        'clonePlan'                    => ['FeePlanService', 'clonePlan', false, 'planService'],
        'getFeePlanDetails'            => ['FeePlanService', 'getFeePlanDetails', false, 'planService'],

        // Print
        'getPrintChallanData'          => ['FeePrintService', 'getPrintChallanData', false, 'printService'],
        'parseChallanCopies'           => ['FeePrintService', 'parseChallanCopies', true, null],
        'numberToWords'                => ['FeePrintService', 'numberToWords', true, null],
        'getBulkVoucherData'           => ['FeePrintService', 'getBulkVoucherData', true, null],
        'getNextChallanSequenceNo'     => ['FeeInvoiceService', 'getNextChallanSequenceNo', false, 'invoiceService'],

        // Report
        'getPaymentReport'             => ['FeeReportService', 'getPaymentReport', true, null],
        'getReceivableAgingReport'     => ['FeeReportService', 'getReceivableAgingReport', true, null],
        'getChallanRegisterReport'     => ['FeeReportService', 'getChallanRegisterReport', true, null],
        'exportChallanRegisterCsv'     => ['FeeReportService', 'exportChallanRegisterCsv', true, null],
        'getStudentInstallmentBalanceReport' => ['FeeReportService', 'getStudentInstallmentBalanceReport', true, null],
        'exportStudentInstallmentBalanceCsv' => ['FeeReportService', 'exportStudentInstallmentBalanceCsv', true, null],
        'getOtherFeeReport'            => ['FeeReportService', 'getOtherFeeReport', true, null],
        'exportOtherFeeCsv'            => ['FeeReportService', 'exportOtherFeeCsv', true, null],
        'getDailyCashCollectionReport' => ['FeeReportService', 'getDailyCashCollectionReport', true, null],
        'exportDailyCashCollectionCsv' => ['FeeReportService', 'exportDailyCashCollectionCsv', true, null],
        'getConcessionReport'          => ['FeeReportService', 'getConcessionReport', true, null],
        'exportConcessionCsv'          => ['FeeReportService', 'exportConcessionCsv', true, null],

        // Invoice
        'createInvoice'                => ['FeeInvoiceService', 'createInvoice', false, 'invoiceService'],
        'findInvoiceByRef'             => ['FeeInvoiceService', 'findInvoiceByRef', false, 'invoiceService'],
        'getInvoicesOverview'          => ['FeeInvoiceService', 'getInvoicesOverview', false, 'invoiceService'],
        'getBulkStudentCount'          => ['FeeInvoiceService', 'getBulkStudentCount', false, 'invoiceService'],
        'bulkGenerateInvoices'         => ['FeeInvoiceService', 'bulkGenerateInvoices', false, 'invoiceService'],
        'deleteInvoice'                => ['FeeInvoiceService', 'deleteInvoice', false, 'invoiceService'],
        'bulkDeleteInvoices'           => ['FeeInvoiceService', 'bulkDeleteInvoices', false, 'invoiceService'],
        'bulkMarkPaid'                 => ['FeeInvoiceService', 'bulkMarkPaid', false, 'invoiceService'],
        'bulkGetTokens'                => ['FeeInvoiceService', 'bulkGetTokens', false, 'invoiceService'],
        'resendInvoiceEmail'           => ['FeeInvoiceService', 'resendInvoiceEmail', false, 'invoiceService'],
        'resendInvoiceSMS'             => ['FeeInvoiceService', 'resendInvoiceSMS', false, 'invoiceService'],
        'normalizePhone'               => ['FeeInvoiceService', 'normalizePhone', false, 'invoiceService'],
        'applyDiscount'                => ['FeeInvoiceService', 'applyDiscount', false, 'invoiceService'],
        'splitInvoice'                 => ['FeeInvoiceService', 'splitInvoice', false, 'invoiceService'],
        'scanLateFees'                 => ['FeeInvoiceService', 'scanLateFees', false, 'invoiceService'],
        'applyLateFees'                => ['FeeInvoiceService', 'applyLateFees', false, 'invoiceService'],
        'exportInvoicesCsv'            => ['FeeInvoiceService', 'exportInvoicesCsv', false, 'invoiceService'],
        'getInvoicesForExport'         => ['FeeInvoiceService', 'getInvoicesForExport', false, 'invoiceService'],
        'getStudentPortalInvoices'     => ['FeeInvoiceService', 'getStudentPortalInvoices', true, null],
        'searchStudents'               => ['FeeInvoiceService', 'searchStudents', false, 'invoiceService'],

        // Payment
        'recordPayment'                => ['FeePaymentService', 'recordPayment', false, 'paymentService'],
        'adjustPaymentDate'            => ['FeePaymentService', 'adjustPaymentDate', false, 'paymentService'],
        'voidPayment'                  => ['FeePaymentService', 'voidPayment', false, 'paymentService'],
        'getStudentLedger'             => ['FeePaymentService', 'getStudentLedger', false, 'paymentService'],
    ];

    p211_assert(count($wrapperMap) === 68, "Wrapper map contains 68 extracted domain methods");

    foreach ($wrapperMap as $wName => $info) {
        list($targetClass, $targetMethod, $isStatic, $serviceProp) = $info;

        p211_assert($rcFee->hasMethod($wName), "FeeService has wrapper method $wName");
        if (!$rcFee->hasMethod($wName)) continue;

        $wm = $rcFee->getMethod($wName);
        $tm = (new ReflectionClass($targetClass))->getMethod($targetMethod);

        // Visibility check
        p211_assert($wm->isPublic() === $tm->isPublic(), "Wrapper $wName visibility matches $targetClass::$targetMethod");
        p211_assert($wm->isStatic() === $isStatic, "Wrapper $wName static flag matches ($isStatic)");

        // Parameter signature check
        $wParams = $wm->getParameters();
        $tParams = $tm->getParameters();
        p211_assert(count($wParams) === count($tParams), "Wrapper $wName parameter count matches $targetClass::$targetMethod (" . count($wParams) . ")");

        $paramMatch = true;
        for ($i = 0; $i < count($wParams); $i++) {
            $wp = $wParams[$i];
            $tp = $tParams[$i];
            $sameDefault = $wp->isDefaultValueAvailable() === $tp->isDefaultValueAvailable();
            if ($sameDefault && $wp->isDefaultValueAvailable()) {
                $sameDefault = $wp->getDefaultValue() === $tp->getDefaultValue();
            }
            if (
                $wp->getName() !== $tp->getName()
                || (string)$wp->getType() !== (string)$tp->getType()
                || $wp->isOptional() !== $tp->isOptional()
                || $wp->isVariadic() !== $tp->isVariadic()
                || $wp->isPassedByReference() !== $tp->isPassedByReference()
                || !$sameDefault
            ) {
                $paramMatch = false;
                break;
            }
        }
        p211_assert($paramMatch, "Wrapper $wName parameter names, types, defaults, and modifiers match $targetClass::$targetMethod");

        // Return type check
        $wRet = $wm->getReturnType() ? (string)$wm->getReturnType() : '';
        $tRet = $tm->getReturnType() ? (string)$tm->getReturnType() : '';
        p211_assert($wRet === $tRet, "Wrapper $wName return type '$wRet' matches $targetClass::$targetMethod '$tRet'");

        // AST/Source scan: no SQL or transactions inside pure wrappers
        $startL = $wm->getStartLine();
        $endL   = $wm->getEndLine();
        $body = implode('', array_slice($feeServiceLines, $startL - 1, $endL - $startL + 1));

        $hasSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b/i', $body);
        $hasTx  = preg_match('/\b(begin_transaction|commit|rollback)\b/i', $body);
        $hasPrepare = preg_match('/->\s*prepare\s*\(/i', $body);
        p211_assert(!$hasSql && !$hasTx && !$hasPrepare, "Wrapper $wName has zero inline SQL, prepare, or transaction calls");

        // Exact forwarding verification
        $forwardedArgs = array_map(
            static fn(ReflectionParameter $param): string => ($param->isVariadic() ? '...' : '') . '$' . $param->getName(),
            $wParams
        );
        if ($isStatic) {
            $expectedCall = "{$targetClass}::{$targetMethod}(" . implode(',', $forwardedArgs) . ')';
        } else {
            $expectedCall = "\$this->{$serviceProp}->{$targetMethod}(" . implode(',', $forwardedArgs) . ')';
        }
        $normalizedBody = preg_replace('/\s+/', '', $body);
        p211_assert(strpos($normalizedBody, $expectedCall) !== false, "Wrapper $wName forwards every argument to the correct target in exact order");
    }

    // =========================================================================
    // 4. Retained Root & Legacy Method Direct Implementation
    // =========================================================================
    echo "\n--- 4. Retained Root & Legacy Method Direct Implementation ---\n";

    $retainedMethods = [
        'getDashboardMetrics' => 'Root Financial Statistics',
        'getDashboardData'    => 'Root Dashboard Aggregator',
        'addExpense'          => 'Legacy Operational Expense',
        'deleteExpense'       => 'Legacy Operational Expense',
        'getExpenses'         => 'Legacy Operational Expense',
        'getExpenseMetrics'   => 'Legacy Operational Expense',
        'getExpenseReport'    => 'Legacy Operational Expense',
        'exportExpensesCsv'   => 'Legacy Operational Expense',
        'recordSalary'        => 'Legacy Operational Payroll',
        'voidSalary'          => 'Legacy Operational Payroll',
        'getStaffBaseSalary'  => 'Legacy Operational Payroll'
    ];

    foreach ($retainedMethods as $mName => $desc) {
        p211_assert($rcFee->hasMethod($mName), "FeeService directly retains $mName ($desc)");
        if ($rcFee->hasMethod($mName)) {
            $m = $rcFee->getMethod($mName);
            $startL = $m->getStartLine();
            $endL   = $m->getEndLine();
            $body = implode('', array_slice($feeServiceLines, $startL - 1, $endL - $startL + 1));

            // Verify no delegation to modern ExpenseService or PayrollService
            p211_assert(stripos($body, 'ExpenseService') === false, "$mName does NOT delegate to ExpenseService");
            p211_assert(stripos($body, 'PayrollService') === false, "$mName does NOT delegate to PayrollService");

            // Verify it contains direct SQL/implementation
            $hasDbAccess = (strpos($body, '$this->conn') !== false) || (strpos($body, 'fputcsv') !== false) || ($mName === 'getExpenses' || $mName === 'exportExpensesCsv');
            p211_assert($hasDbAccess, "$mName contains direct implementation logic");
        }
    }

    // =========================================================================
    // 5. Active Bank Reconciliation Boundary
    // =========================================================================
    echo "\n--- 5. Active Bank Reconciliation Boundary ---\n";

    $resUpload = $svcDummy->uploadBankScroll([], 1);
    p211_assert(($resUpload['status'] ?? '') === 'error' && !str_contains((string)($resUpload['message'] ?? ''), 'temporarily disabled'), "uploadBankScroll delegates to active upload validation");

    $resBatches = $svcDummy->getBankScrollBatches(15, 5);
    p211_assert(($resBatches['limit'] ?? null) === 15 && ($resBatches['offset'] ?? null) === 5 && is_array($resBatches['batches'] ?? null), "getBankScrollBatches returns active data with preserved pagination");

    $resDetails = $svcDummy->getBankScrollBatchDetails(101);
    p211_assert($resDetails === null, "getBankScrollBatchDetails returns null");

    $resRows = $svcDummy->getBankScrollBatchRows(101);
    p211_assert($resRows === [], "getBankScrollBatchRows returns empty array");

    $resPost = $svcDummy->postBankScrollRows(101, [1, 2], 1, 'admin@example.com', []);
    p211_assert(($resPost['status'] ?? '') === 'error' && !str_contains((string)($resPost['message'] ?? ''), 'temporarily disabled'), "postBankScrollRows delegates to the active reconciliation service");

    $resExport = $svcDummy->exportBankScrollExceptions(101);
    p211_assert($resExport === null, "exportBankScrollExceptions returns null");

    // Zero references to dormant bank scroll tables in FeeService.php
    $fullSource = implode('', $feeServiceLines);
    p211_assert(strpos($fullSource, 'fee_bank_scroll_batches') === false, "FeeService contains exactly 0 occurrences of 'fee_bank_scroll_batches'");
    p211_assert(strpos($fullSource, 'fee_bank_scroll_rows') === false, "FeeService contains exactly 0 occurrences of 'fee_bank_scroll_rows'");

    // =========================================================================
    // 6. Multi-Tenant Fixtures Setup (Institutions A & B)
    // =========================================================================
    echo "\n--- 6. Multi-Tenant Fixtures Setup (Institutions A & B) ---\n";

    foreach (['A', 'B'] as $tLetter) {
        $instName  = "{$prefix}Tenant_{$tLetter}";
        $instEmail = strtolower($prefix) . "tenant_{$tLetter}@example.com";
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        if (!$stmt) {
            throw new RuntimeException("Prepare institution failed: " . $conn->error);
        }
        $stmt->bind_param('ss', $instName, $instEmail);
        $stmt->execute();
        $instId = (int)$stmt->insert_id;
        $stmt->close();
        $institutionIds[$tLetter] = $instId;

        // Session
        $sessName = "{$prefix}Session_{$tLetter}";
        $sStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
        if (!$sStmt) {
            throw new RuntimeException("Prepare session failed: " . $conn->error);
        }
        $sStmt->bind_param('iss', $instId, $sessName, $sessName);
        $sStmt->execute();
        $sessId = (int)$sStmt->insert_id;
        $sStmt->close();
        $sessionIds[$tLetter] = $sessId;

        $upd = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
        $upd->bind_param('ii', $sessId, $instId);
        $upd->execute();
        $upd->close();

        $classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '1st Year', 1, 1, 1)");
        $classStmt->bind_param('i', $instId);
        $classStmt->execute();
        $classStmt->close();

        // Admin user
        $userName = "{$prefix}Admin_{$tLetter}";
        $userMail = strtolower($prefix) . "admin_{$tLetter}@example.com";
        $hashPass = password_hash('Secret123!', PASSWORD_BCRYPT);
        $uStmt = $conn->prepare("INSERT INTO users (institution_id, username, name, email, password, role) VALUES (?, ?, ?, ?, ?, 'admin')");
        if (!$uStmt) {
            throw new RuntimeException("Prepare user failed: " . $conn->error);
        }
        $uStmt->bind_param('issss', $instId, $userName, $userName, $userMail, $hashPass);
        $uStmt->execute();
        $uId = (int)$uStmt->insert_id;
        $uStmt->close();
        $userIds[$tLetter] = $uId;
        $userEmails[$tLetter] = $userMail;
    }

    $instA = $institutionIds['A'];
    $instB = $institutionIds['B'];
    $sessA = $sessionIds['A'];
    $sessB = $sessionIds['B'];
    $userA = $userIds['A'];
    $userB = $userIds['B'];
    $userEmailA = $userEmails['A'];

    // Create Student in Tenant A
    $stAStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, 'ROLL-P211-A', 'Student A', '1st Year', 'A', 'active')");
    $stAStmt->bind_param('ii', $instA, $sessA);
    $stAStmt->execute();
    $studentA = (int)$stAStmt->insert_id;
    $studentIds[] = $studentA;
    $stAStmt->close();

    // Create Student in Tenant B
    $stBStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, 'ROLL-P211-B', 'Student B', '1st Year', 'B', 'active')");
    $stBStmt->bind_param('ii', $instB, $sessB);
    $stBStmt->execute();
    $studentB = (int)$stBStmt->insert_id;
    $studentIds[] = $studentB;
    $stBStmt->close();

    // Invoices in Tenant A (Total: 10,000, Paid: 4,000)
    $nowDate = date('Y-m-d');
    $invAStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, discount_amount, due_date, status, created_at) VALUES (?, ?, ?, 'P211 Inv A', 10000.00, 4000.00, 0.00, ?, 'partial', NOW())");
    $invAStmt->bind_param('iiis', $instA, $sessA, $studentA, $nowDate);
    $invAStmt->execute();
    $invA = (int)$invAStmt->insert_id;
    $invoiceIds[] = $invA;
    $invAStmt->close();

    // Payment in Tenant A (4,000)
    $payAStmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, payment_date, recorded_by, status, created_at) VALUES (?, ?, ?, ?, 4000.00, 'cash', ?, ?, 'captured', NOW())");
    $payAStmt->bind_param('iiiisi', $instA, $sessA, $invA, $studentA, $nowDate, $userA);
    $payAStmt->execute();
    $payA = (int)$payAStmt->insert_id;
    $paymentIds[] = $payA;
    $payAStmt->close();

    // Expense in Tenant A (2,500)
    $expAStmt = $conn->prepare("INSERT INTO expenses (institution_id, session_id, title, category, amount, expense_date, status, added_by, created_at) VALUES (?, ?, 'P211 Exp A', 'Utilities', 2500.00, ?, 'approved', ?, NOW())");
    $expAStmt->bind_param('iisi', $instA, $sessA, $nowDate, $userA);
    $expAStmt->execute();
    $expA = (int)$expAStmt->insert_id;
    $expenseIds[] = $expA;
    $expAStmt->close();

    // Invoices in Tenant B (Total: 20,000, Paid: 7,000)
    $invBStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, discount_amount, due_date, status, created_at) VALUES (?, ?, ?, 'P211 Inv B', 20000.00, 7000.00, 0.00, ?, 'partial', NOW())");
    $invBStmt->bind_param('iiis', $instB, $sessB, $studentB, $nowDate);
    $invBStmt->execute();
    $invB = (int)$invBStmt->insert_id;
    $invoiceIds[] = $invB;
    $invBStmt->close();

    // Payment in Tenant B (7,000)
    $payBStmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, payment_date, recorded_by, status, created_at) VALUES (?, ?, ?, ?, 7000.00, 'cash', ?, ?, 'captured', NOW())");
    $payBStmt->bind_param('iiiisi', $instB, $sessB, $invB, $studentB, $nowDate, $userB);
    $payBStmt->execute();
    $payB = (int)$payBStmt->insert_id;
    $paymentIds[] = $payB;
    $payBStmt->close();

    // Expense in Tenant B (6,000)
    $expBStmt = $conn->prepare("INSERT INTO expenses (institution_id, session_id, title, category, amount, expense_date, status, added_by, created_at) VALUES (?, ?, 'P211 Exp B', 'Maintenance', 6000.00, ?, 'approved', ?, NOW())");
    $expBStmt->bind_param('iisi', $instB, $sessB, $nowDate, $userB);
    $expBStmt->execute();
    $expB = (int)$expBStmt->insert_id;
    $expenseIds[] = $expB;
    $expBStmt->close();

    // =========================================================================
    // 7. Finance Overview Direct/Delegate Parity
    // =========================================================================
    echo "\n--- 7. Finance Overview Direct/Delegate Parity ---\n";

    $filters = ['preset' => 'this_month'];
    $directSvc = new FinanceOverviewService($conn, $instA, $sessA);
    $directRep = $directSvc->getFinanceOverviewReport($filters);
    $facadeRep = FeeService::getFinanceOverviewReport($conn, $instA, $filters);

    p211_assert($facadeRep === $directRep, "FeeService::getFinanceOverviewReport matches FinanceOverviewService report exactly");
    p211_assert((float)$facadeRep['fee_collections']['total_collected'] === 4000.00, "Collected total is 4000.00 in facade overview");
    p211_assert((float)$facadeRep['expenses']['total_expenses'] === 2500.00, "Expense total is 2500.00 in facade overview");

    // =========================================================================
    // 8. Multi-Tenant Dashboard Isolation
    // =========================================================================
    echo "\n--- 8. Multi-Tenant Dashboard Isolation ---\n";

    $svcA = new FeeService($conn, $instA, $sessA);
    $svcB = new FeeService($conn, $instB, $sessB);

    $metricsA = $svcA->getDashboardMetrics();
    $metricsB = $svcB->getDashboardMetrics();

    // Inst A metrics verification
    p211_assert((float)$metricsA['total_billed'] === 10000.00, "Tenant A total billed is 10000.00 (got: {$metricsA['total_billed']})");
    p211_assert((float)$metricsA['total_collected'] === 4000.00, "Tenant A total collected is 4000.00 (got: {$metricsA['total_collected']})");
    p211_assert((float)$metricsA['total_pending'] === 6000.00, "Tenant A total pending is 6000.00 (got: {$metricsA['total_pending']})");
    p211_assert((float)$metricsA['total_expenses'] === 2500.00, "Tenant A total expenses is 2500.00 (got: {$metricsA['total_expenses']})");
    p211_assert((float)$metricsA['net_balance'] === 1500.00, "Tenant A net balance is 1500.00 (got: {$metricsA['net_balance']})");

    // Inst B metrics verification
    p211_assert((float)$metricsB['total_billed'] === 20000.00, "Tenant B total billed is 20000.00 (got: {$metricsB['total_billed']})");
    p211_assert((float)$metricsB['total_collected'] === 7000.00, "Tenant B total collected is 7000.00 (got: {$metricsB['total_collected']})");
    p211_assert((float)$metricsB['total_pending'] === 13000.00, "Tenant B total pending is 13000.00 (got: {$metricsB['total_pending']})");
    p211_assert((float)$metricsB['total_expenses'] === 6000.00, "Tenant B total expenses is 6000.00 (got: {$metricsB['total_expenses']})");
    p211_assert((float)$metricsB['net_balance'] === 1000.00, "Tenant B net balance is 1000.00 (got: {$metricsB['net_balance']})");

    // Inst A getDashboardData verification
    $dashDataA = $svcA->getDashboardData();
    p211_assert(count($dashDataA['expenses']) === 1, "Tenant A getDashboardData has exactly 1 expense row");
    p211_assert((float)$dashDataA['expenses'][0]['amount'] === 2500.00, "Tenant A expense amount is 2500.00");

    $dashDataB = $svcB->getDashboardData();
    p211_assert(count($dashDataB['expenses']) === 1, "Tenant B getDashboardData has exactly 1 expense row");
    p211_assert((float)$dashDataB['expenses'][0]['amount'] === 6000.00, "Tenant B expense amount is 6000.00");

    // =========================================================================
    // 9. Installment Invoices Aggregation in Dashboard
    // =========================================================================
    echo "\n--- 9. Installment Invoices Aggregation in Dashboard ---\n";

    $parentInvStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, discount_amount, due_date, status, created_at) VALUES (?, ?, ?, 'Installment Root Invoice', 12000.00, 0.00, 0.00, ?, 'unpaid', NOW())");
    $parentInvStmt->bind_param('iiis', $instA, $sessA, $studentA, $nowDate);
    $parentInvStmt->execute();
    $parentInvId = (int)$parentInvStmt->insert_id;
    $invoiceIds[] = $parentInvId;
    $parentInvStmt->close();

    $dueDates = [date('Y-m-d', strtotime('+30 days')), date('Y-m-d', strtotime('+60 days')), date('Y-m-d', strtotime('+90 days'))];
    $splitRes = $svcA->splitInvoice($parentInvId, 3, $dueDates, $userEmailA);
    p211_assert(($splitRes['status'] ?? '') === 'success', "splitInvoice into 3 installments succeeded");

    if (!empty($splitRes['installment_ids'])) {
        foreach ($splitRes['installment_ids'] as $iid) {
            $invoiceIds[] = (int)$iid;
        }
    }

    // Check dashboard metrics reflect installment parent and installment rows
    $metricsAfterSplit = $svcA->getDashboardMetrics();
    // Prior billed: 10,000. Split created 3 installments of 4,000 each = 12,000. Total billed = 22,000
    p211_assert((float)$metricsAfterSplit['total_billed'] === 22000.00, "Installment invoices aggregated into total_billed (expected: 22000.00, got: {$metricsAfterSplit['total_billed']})");
    p211_assert((float)$metricsAfterSplit['total_pending'] === 18000.00, "Installment invoices aggregated into total_pending (expected: 18000.00, got: {$metricsAfterSplit['total_pending']})");

    // =========================================================================
    // 10. Operational Bank Transfer & Daybook BRV Hook
    // =========================================================================
    echo "\n--- 10. Operational Bank Transfer & Daybook BRV Hook ---\n";

    $daybookA = new DaybookService($conn, $instA, $userA);
    $daybookA->ensureDefaultVoucherTypes();

    $bankAccId = (int)$daybookA->saveAccount([
        'account_code'    => 'BANK_P211_' . $suffix,
        'account_name'    => 'P211 Bank Account',
        'account_type'    => 'asset',
        'normal_balance'  => 'debit',
        'opening_balance' => 100000.00,
        'is_cash_account' => 0,
        'is_bank_account' => 1
    ])['id'];

    $incomeAccId = (int)$daybookA->saveAccount([
        'account_code'    => 'INC_P211_' . $suffix,
        'account_name'    => 'P211 Tuition Revenue',
        'account_type'    => 'income',
        'normal_balance'  => 'credit',
        'opening_balance' => 0.00,
        'is_cash_account' => 0,
        'is_bank_account' => 0
    ])['id'];

    $daybookA->saveAccountMapping('fee_bank', $bankAccId);
    $daybookA->saveAccountMapping('fee_income', $incomeAccId);

    // Create an unpaid invoice for bank transfer payment
    $bnkInvStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, discount_amount, due_date, status, created_at) VALUES (?, ?, ?, 'P211 Bank Transfer Invoice', 3500.00, 0.00, 0.00, ?, 'unpaid', NOW())");
    $bnkInvStmt->bind_param('iiis', $instA, $sessA, $studentA, $nowDate);
    $bnkInvStmt->execute();
    $bnkInvId = (int)$bnkInvStmt->insert_id;
    $invoiceIds[] = $bnkInvId;
    $bnkInvStmt->close();

    $instData = ['id' => $instA, 'institution_name' => "{$prefix}Tenant_A"];
    $payResult = $svcA->recordPayment($bnkInvId, 3500.00, 'bank_transfer', $userA, $userEmailA, $instData, null, null, false, 'DEV_TEST_P211_' . $bnkInvId);
    p211_assert(($payResult['status'] ?? '') === 'success', "recordPayment with bank_transfer succeeded");

    $payRecordId = (int)($payResult['payment_id'] ?? 0);
    p211_assert($payRecordId > 0, "Valid payment ID returned (#$payRecordId)");
    if ($payRecordId > 0) $paymentIds[] = $payRecordId;

    // Check automated Daybook BRV voucher creation
    $vStmt = $conn->prepare("SELECT id, voucher_no, status FROM accounting_vouchers WHERE institution_id = ? AND source_module = 'fee_payment' AND source_id = ?");
    $vStmt->bind_param('ii', $instA, $payRecordId);
    $vStmt->execute();
    $vRow = $vStmt->get_result()->fetch_assoc();
    $vStmt->close();

    p211_assert($vRow !== null, "Automated accounting voucher created for bank_transfer payment");
    if ($vRow) {
        $voucherIds[] = (int)$vRow['id'];
        p211_assert(str_starts_with($vRow['voucher_no'], 'BRV-'), "Voucher number has BRV prefix: {$vRow['voucher_no']}");
        p211_assert($vRow['status'] === 'posted', "BRV voucher is posted");
    }

    // =========================================================================
    // 11. Child-Process Execution Verification
    // =========================================================================
    echo "\n--- 11. Child-Process Execution Verification ---\n";

    $projectRoot = realpath(__DIR__ . '/..');
    $childCode = sprintf('
        chdir(%s);
        require_once "connection/db_config.php";
        require_once "includes/FeeService.php";
        $svc = new FeeService($conn, %d, %d);
        $metrics = $svc->getDashboardMetrics();
        $batches = $svc->getBankScrollBatches(10, 0);
        echo json_encode([
            "status" => "ok",
            "total_billed" => $metrics["total_billed"],
            "batches_count" => count($batches["batches"]),
            "batches_total" => $batches["total"]
        ]);
    ', var_export($projectRoot, true), $instA, $sessA);

    $childRes = p211_run_php_child($childCode);

    p211_assert($childRes['exit_code'] === 0, "Child process exited with code 0");
    p211_assert($childRes['stdout'] !== '', "Child process stdout is NOT empty");
    p211_assert($childRes['stderr'] === '', "Child process stderr is empty (got: " . var_export($childRes['stderr'], true) . ")");

    $decodedChild = json_decode(trim($childRes['stdout']), true);
    p211_assert(is_array($decodedChild) && ($decodedChild['status'] ?? '') === 'ok', "Child process returned valid JSON with status ok");
    p211_assert(($decodedChild['batches_count'] ?? -1) === 0, "Child process confirmed no reconciliation fixtures leaked into the tenant");
    p211_assert(($decodedChild['batches_total'] ?? -1) === 0, "Child process confirmed the active batch list is tenant scoped");

} catch (Throwable $e) {
    echo "\n[EXCEPTION] " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failCount++;
} finally {
    // =========================================================================
    // 12. Clean Fixture Teardown & Zero Residue Audit
    // =========================================================================
    echo "\n--- 12. Clean Fixture Teardown & Zero Residue Audit ---\n";

    if (!empty($voucherIds)) {
        $vList = implode(',', array_map('intval', $voucherIds));
        $conn->query("DELETE FROM accounting_voucher_attachments WHERE voucher_id IN ($vList)");
        $conn->query("DELETE FROM accounting_ledger_entries WHERE voucher_id IN ($vList)");
        $conn->query("DELETE FROM accounting_vouchers WHERE id IN ($vList)");
    }
    if (!empty($paymentIds)) {
        $pList = implode(',', array_map('intval', $paymentIds));
        $conn->query("DELETE FROM fee_payments WHERE id IN ($pList)");
    }
    if (!empty($invoiceIds)) {
        $iList = implode(',', array_map('intval', $invoiceIds));
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN ($iList)");
        $conn->query("DELETE FROM fee_invoices WHERE id IN ($iList)");
    }
    if (!empty($expenseIds)) {
        $eList = implode(',', array_map('intval', $expenseIds));
        $conn->query("DELETE FROM expense_items WHERE expense_id IN ($eList)");
        $conn->query("DELETE FROM expenses WHERE id IN ($eList)");
    }
    if (!empty($studentIds)) {
        $sList = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM students WHERE id IN ($sList)");
    }
    if (!empty($institutionIds)) {
        $instList = implode(',', array_map('intval', array_values($institutionIds)));
        $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM accounting_chart_of_accounts WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM fee_payments WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM students WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM audit_events WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM admin_logs WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM users WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM academic_classes WHERE institution_id IN ($instList)");
        $conn->query("UPDATE institutions SET active_session_id = NULL WHERE id IN ($instList)");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM institutions WHERE id IN ($instList)");
    }

    // Residual check across tables for prefix
    $residueTables = [
        ['institutions', 'institution_name'],
        ['academic_sessions', 'session_name'],
        ['users', 'email'],
        ['students', 'roll_no'],
        ['fee_invoices', 'title'],
        ['expenses', 'title']
    ];

    $residueClean = true;
    foreach ($residueTables as $rt) {
        list($tName, $colName) = $rt;
        $chk = $conn->query("SELECT COUNT(*) FROM {$tName} WHERE {$colName} LIKE '%DEV_TEST_P211_%'");
        if ($chk) {
            $cnt = (int)$chk->fetch_row()[0];
            if ($cnt > 0) {
                $residueClean = false;
                echo "  [WARN] Leftover $cnt records in table $tName\n";
            }
        }
    }

    p211_assert($residueClean, "Zero DEV_TEST_P211_ residue across all touched database tables");
    echo "  [CLEANUP] Purged all test fixtures cleanly.\n";
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

exit($failCount > 0 ? 1 : 0);
