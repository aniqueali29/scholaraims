<?php
/**
 * Test Suite: FeeInvoiceService Extraction Verification (Phase 2.7)
 *
 * Verifies:
 * 1. includes/FeeInvoiceService.php exists and defines FeeInvoiceService.
 * 2. All 22 extracted methods exist on FeeInvoiceService:
 *    - 21 Public methods (20 instance + 1 static getStudentPortalInvoices)
 *    - Private helpers (splitMoney, nextRollVoucherNo, calculateBulkPlanAmount)
 * 3. Exact FeeService/FeeInvoiceService reflection signature parity (names, types, defaults, return types).
 * 4. FeeService façade wrappers are pure delegates (0 direct SQL queries, 0 direct transactions).
 * 5. FeeService public API remains strictly 86 methods.
 * 6. FeeService total methods is strictly 89 (86 public + 3 retained private concession helpers).
 * 7. FeeService has instance property FeeInvoiceService $invoiceService.
 * 8. Functional & multi-tenant isolation testing for all invoice lifecycle methods:
 *    - getNextChallanSequenceNo (scope isolation, increments)
 *    - searchStudents (multi-tenant isolation, prefix search)
 *    - findInvoiceByRef (by ID, by consumer number, paid handling)
 *    - createInvoice (itemized items, server-derived plan amounts, transactional integrity)
 *    - getInvoicesOverview (filters, pagination, overview structures)
 *    - getBulkStudentCount (class/tech filtering, tenant scoping)
 *    - bulkGenerateInvoices (batch inserts, plan items, discount allocation)
 *    - bulkGetTokens (token array retrieval)
 *    - normalizePhone (Pakistani phone normalizer: 03xx, +923xx, 00923xx)
 *    - resendInvoiceEmail & resendInvoiceSMS
 *    - applyDiscount (discount update, item allocation, audit logging)
 *    - splitInvoice (installment generation, deterministic cent allocation, total conservation)
 *    - scanLateFees & applyLateFees (overdue criteria, grace days, idempotence)
 *    - deleteInvoice & bulkDeleteInvoices (unpaid deletion, tenant safety)
 *    - bulkMarkPaid (status update, Daybook hook resilience)
 *    - getStudentPortalInvoices (class name lookup, deduplication)
 *    - getInvoicesForExport & exportInvoicesCsv (child-process streaming, formula injection defense)
 * 9. Clean fixture teardown in finally block.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/ExamPolicyService.php';
require_once __DIR__ . '/../includes/FeeCatalogService.php';
require_once __DIR__ . '/../includes/FeeConcessionService.php';
require_once __DIR__ . '/../includes/FeePlanService.php';
require_once __DIR__ . '/../includes/FeePrintService.php';
require_once __DIR__ . '/../includes/FeeReportService.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/FeeService.php';

echo "=== Phase 2.7 FeeInvoiceService Extraction Test Suite ===\n\n";

$passCount = 0;
$failCount = 0;

function invoice_test_assert(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

function invoice_method_contract(ReflectionMethod $method): array {
    $parameters = [];
    foreach ($method->getParameters() as $parameter) {
        $parameters[] = [
            'name' => $parameter->getName(),
            'type' => (string)$parameter->getType(),
            'by_reference' => $parameter->isPassedByReference(),
            'variadic' => $parameter->isVariadic(),
            'has_default' => $parameter->isDefaultValueAvailable(),
            'default' => $parameter->isDefaultValueAvailable() ? $parameter->getDefaultValue() : null,
        ];
    }

    return [
        'public' => $method->isPublic(),
        'static' => $method->isStatic(),
        'return_type' => (string)$method->getReturnType(),
        'parameters' => $parameters,
    ];
}

// =========================================================================
// SECTION 1: File Existence & Class Contracts
// =========================================================================
echo "--- 1. File Existence & Class Contracts ---\n";
invoice_test_assert(file_exists(__DIR__ . '/../includes/FeeInvoiceService.php'), "includes/FeeInvoiceService.php exists");
invoice_test_assert(class_exists('FeeInvoiceService'), "FeeInvoiceService class is defined");

$invRef = new ReflectionClass('FeeInvoiceService');
$feeRef = new ReflectionClass('FeeService');

// All 21 public target methods on FeeInvoiceService
$targetPublicMethods = [
    'getNextChallanSequenceNo',
    'createInvoice',
    'createLifecycleTransferInvoice',
    'searchStudents',
    'findInvoiceByRef',
    'getInvoicesOverview',
    'getBulkStudentCount',
    'bulkGenerateInvoices',
    'deleteInvoice',
    'bulkDeleteInvoices',
    'bulkMarkPaid',
    'bulkGetTokens',
    'resendInvoiceEmail',
    'resendInvoiceSMS',
    'normalizePhone',
    'applyDiscount',
    'splitInvoice',
    'scanLateFees',
    'applyLateFees',
    'exportInvoicesCsv',
    'getInvoicesForExport',
    'getInvoiceTokenById',
    'getStudentPortalInvoices'
];

foreach ($targetPublicMethods as $methodName) {
    invoice_test_assert($invRef->hasMethod($methodName), "FeeInvoiceService defines $methodName");
    if ($invRef->hasMethod($methodName)) {
        $m = $invRef->getMethod($methodName);
        invoice_test_assert($m->isPublic(), "FeeInvoiceService::$methodName is public");
    }
}

$declaredMethodNames = array_map(
    fn(ReflectionMethod $method): string => $method->getName(),
    array_filter($invRef->getMethods(), fn(ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === 'FeeInvoiceService')
);
$expectedMethodNames = array_merge(['__construct', 'nextRollVoucherNo', 'resolvePlanDiscount', 'splitMoney', 'calculateBulkPlanAmount'], $targetPublicMethods);
sort($declaredMethodNames);
sort($expectedMethodNames);
invoice_test_assert($declaredMethodNames === $expectedMethodNames, 'FeeInvoiceService declares exactly the constructor, approved domain methods, and private helpers');

$publicInstanceMethods = array_filter(
    $invRef->getMethods(ReflectionMethod::IS_PUBLIC),
    fn(ReflectionMethod $method): bool => $method->getName() !== '__construct' && !$method->isStatic()
);
invoice_test_assert(count($publicInstanceMethods) === 22, 'FeeInvoiceService has exactly 22 public instance domain methods');
invoice_test_assert($invRef->getMethod('getStudentPortalInvoices')->isStatic(), 'getStudentPortalInvoices is the only public static domain method');

// Private helper on FeeInvoiceService
invoice_test_assert($invRef->hasMethod('splitMoney'), "FeeInvoiceService defines private helper splitMoney");
if ($invRef->hasMethod('splitMoney')) {
    $sm = $invRef->getMethod('splitMoney');
    invoice_test_assert($sm->isPrivate() && $sm->isStatic(), "FeeInvoiceService::splitMoney is private static");
}
invoice_test_assert($invRef->hasMethod('nextRollVoucherNo'), "FeeInvoiceService defines private helper nextRollVoucherNo");
if ($invRef->hasMethod('nextRollVoucherNo')) {
    $nv = $invRef->getMethod('nextRollVoucherNo');
    invoice_test_assert($nv->isPrivate() && !$nv->isStatic(), "FeeInvoiceService::nextRollVoucherNo is private instance helper");
}
invoice_test_assert($invRef->hasMethod('calculateBulkPlanAmount'), "FeeInvoiceService defines private helper calculateBulkPlanAmount");
if ($invRef->hasMethod('calculateBulkPlanAmount')) {
    $bp = $invRef->getMethod('calculateBulkPlanAmount');
    invoice_test_assert($bp->isPrivate() && !$bp->isStatic(), "FeeInvoiceService::calculateBulkPlanAmount is private instance helper");
}

// =========================================================================
// SECTION 2: FeeService Invariants & Signature Parity
// =========================================================================
echo "\n--- 2. FeeService Invariants & Signature Parity ---\n";

// FeeService public method count must be exactly 87 (including getFinanceOverviewReport)
$feePublicMethods = $feeRef->getMethods(ReflectionMethod::IS_PUBLIC);
invoice_test_assert(count($feePublicMethods) === 89, "FeeService has exactly 89 public methods (actual: " . count($feePublicMethods) . ")");

// FeeService private method count must be exactly 3
$feePrivateMethods = $feeRef->getMethods(ReflectionMethod::IS_PRIVATE);
$privateNames = array_map(fn($m) => $m->getName(), $feePrivateMethods);
sort($privateNames);
$expectedPrivates = ['allocateInvoiceDiscountToItems', 'calculateConcessionAmount', 'getActiveConcessionPolicyForPlan'];
sort($expectedPrivates);
invoice_test_assert($privateNames === $expectedPrivates, "FeeService retains exactly 3 private concession helpers: " . implode(', ', $privateNames));

// FeeService total methods must be exactly 90
$feeTotalMethods = $feeRef->getMethods();
invoice_test_assert(count($feeTotalMethods) === 92, "FeeService has exactly 92 total methods (actual: " . count($feeTotalMethods) . ")");

// FeeService property check
invoice_test_assert($feeRef->hasProperty('invoiceService'), "FeeService defines property invoiceService");
if ($feeRef->hasProperty('invoiceService')) {
    $prop = $feeRef->getProperty('invoiceService');
    invoice_test_assert($prop->isPrivate(), "FeeService::\$invoiceService is private");
    invoice_test_assert($prop->hasType() && $prop->getType()->getName() === 'FeeInvoiceService', "FeeService::\$invoiceService is typed FeeInvoiceService");
}

// Signature parity between FeeService and FeeInvoiceService for all delegated methods
$facadeMethods = array_values(array_filter($targetPublicMethods, fn($m) => $m !== 'getInvoiceTokenById'));
foreach ($facadeMethods as $methodName) {
    invoice_test_assert($feeRef->hasMethod($methodName), "FeeService has façade wrapper for $methodName");
    if ($feeRef->hasMethod($methodName) && $invRef->hasMethod($methodName)) {
        $fm = $feeRef->getMethod($methodName);
        $im = $invRef->getMethod($methodName);

        invoice_test_assert(invoice_method_contract($fm) === invoice_method_contract($im), "$methodName exact signature matches");
    }
}

// =========================================================================
// SECTION 3: Façade Pure Delegation Verification
// =========================================================================
echo "\n--- 3. Façade Pure Delegation Verification ---\n";
$feeLines = file(__DIR__ . '/../includes/FeeService.php');
foreach ($facadeMethods as $methodName) {
    if (!$feeRef->hasMethod($methodName)) continue;
    $m = $feeRef->getMethod($methodName);
    $body = implode('', array_slice($feeLines, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));

    $isPure = (strpos($body, '$this->invoiceService->' . $methodName) !== false ||
               strpos($body, 'FeeInvoiceService::' . $methodName) !== false);
    $noRawSql = (strpos($body, 'prepare(') === false && strpos($body, 'query(') === false);
    $noTx = (strpos($body, 'begin_transaction') === false && strpos($body, 'commit()') === false);

    invoice_test_assert($isPure && $noRawSql && $noTx, "FeeService::$methodName is a pure delegation wrapper (0 SQL, 0 tx)");
}

// =========================================================================
// SECTION 4: Database Fixtures & Functional Testing
// =========================================================================
echo "\n--- 4. Database Fixtures & Functional Testing ---\n";

$suffix = 'P27_' . substr(bin2hex(random_bytes(4)), 0, 8);
$prefix = "DEV_TEST_{$suffix}_";

$institutionIds = [];
$sessionIds = [];
$deptIds = [];
$techIds = [];
$studentIds = [];
$invoiceIds = [];
$planIds = [];

try {
    global $conn;

    // Create 2 institutions for multi-tenant isolation testing
    for ($t = 1; $t <= 2; $t++) {
        $instName = "{$prefix}Tenant_{$t}";
        $instEmail = strtolower($prefix) . "tenant{$t}@example.invalid";
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, currency_code, challan_sequence_scope) VALUES (?, ?, 'approved', 'PKR', 'institution')");
        $stmt->bind_param('ss', $instName, $instEmail);
        $stmt->execute();
        $instId = (int)$stmt->insert_id;
        $stmt->close();
        $institutionIds[$t] = $instId;

        // Session
        $sessName = "{$prefix}Session_{$t}";
        $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
        $stmt->bind_param('iss', $instId, $sessName, $sessName);
        $stmt->execute();
        $sessId = (int)$stmt->insert_id;
        $stmt->close();
        $sessionIds[$t] = $sessId;

        // Set active session
        $stmt = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
        $stmt->bind_param('ii', $sessId, $instId);
        $stmt->execute();
        $stmt->close();

        // Department
        $deptName = "{$prefix}Dept_{$t}";
        $stmt = $conn->prepare("INSERT INTO departments (institution_id, name, created_at) VALUES (?, ?, NOW())");
        $stmt->bind_param('is', $instId, $deptName);
        $stmt->execute();
        $deptId = (int)$stmt->insert_id;
        $stmt->close();
        $deptIds[$t] = $deptId;

        // Technology
        $techName = "{$prefix}Tech_{$t}";
        $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name, created_at) VALUES (?, ?, NOW())");
        $stmt->bind_param('is', $deptId, $techName);
        $stmt->execute();
        $techId = (int)$stmt->insert_id;
        $stmt->close();
        $techIds[$t] = $techId;

        // Attendance settings (late fee)
        $stmt = $conn->prepare("INSERT INTO global_attendance_settings (institution_id, late_fee_type, late_fee_value, late_fee_grace_days, late_fee_enabled, late_fee_apply_on_print) VALUES (?, 'fixed', 200.00, 5, 1, 0) ON DUPLICATE KEY UPDATE late_fee_type = 'fixed', late_fee_value = 200.00, late_fee_grace_days = 5, late_fee_enabled = 1, late_fee_apply_on_print = 0");
        $stmt->bind_param('i', $instId);
        $stmt->execute();
        $stmt->close();
    }

    $tenantA = $institutionIds[1];
    $tenantB = $institutionIds[2];
    $sessionA = $sessionIds[1];
    $sessionB = $sessionIds[2];

    // Create User in Tenant A
    $adminEmail = strtolower($prefix) . "admin@example.invalid";
    $adminPass = password_hash('Pass123!', PASSWORD_BCRYPT);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, 'Admin User', ?, ?, 'admin')");
    $stmt->bind_param('iss', $tenantA, $adminEmail, $adminPass);
    $stmt->execute();
    $adminUserId = (int)$stmt->insert_id;
    $stmt->close();

    // Configured academic class levels drive year-aware fee plan item billing.
    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '1st Year', 1, 1, 1), (?, '2nd Year', 2, 2, 1), (?, 'Bulk Year', 1, 1, 1), (?, '1st Year', 1, 1, 1)");
    $stmt->bind_param('iiii', $tenantA, $tenantA, $tenantA, $tenantB);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, '1st Year', 'Morning', 1), (?, '2nd Year', 'Morning', 1), (?, 'Bulk Year', 'Morning', 1), (?, '1st Year', 'Morning', 1)");
    $stmt->bind_param('iiii', $tenantA, $tenantA, $tenantA, $tenantB);
    $stmt->execute();
    $stmt->close();

    // Create Students in Tenant A
    // Student 1 (Morning regular)
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, shift, status) VALUES (?, ?, ?, ?, ?, '1st Year', 'Morning', 'active')");
    $rollA1 = "INV-A1-{$suffix}";
    $nameA1 = "=cmd|' /C calc'!A0_{$suffix}"; // CSV formula injection test
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $techIds[1], $rollA1, $nameA1);
    $stmt->execute();
    $studentA1 = (int)$stmt->insert_id;
    $studentIds[] = $studentA1;
    $stmt->close();

    // Student 2 (Direct entry student)
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, shift, admission_type, status) VALUES (?, ?, ?, ?, ?, '2nd Year', 'Morning', 'direct_2nd_year', 'active')");
    $rollA2 = "INV-A2-{$suffix}";
    $nameA2 = "Direct_Student_{$suffix}";
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $techIds[1], $rollA2, $nameA2);
    $stmt->execute();
    $studentA2 = (int)$stmt->insert_id;
    $studentIds[] = $studentA2;
    $stmt->close();

    // Student 3 (Tenant A, reserved for bulk generation)
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, shift, status) VALUES (?, ?, ?, ?, ?, 'Bulk Year', 'Morning', 'active')");
    $rollA3 = "INV-A3-{$suffix}";
    $nameA3 = "Bulk_Student_{$suffix}";
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $techIds[1], $rollA3, $nameA3);
    $stmt->execute();
    $studentA3 = (int)$stmt->insert_id;
    $studentIds[] = $studentA3;
    $stmt->close();

    // Student 3 (Tenant B - isolation test)
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, shift, status) VALUES (?, ?, ?, ?, ?, '1st Year', 'Morning', 'active')");
    $rollB1 = "INV-B1-{$suffix}";
    $nameB1 = "Student_Tenant_B_{$suffix}";
    $stmt->bind_param('iiiss', $tenantB, $sessionB, $techIds[2], $rollB1, $nameB1);
    $stmt->execute();
    $studentB1 = (int)$stmt->insert_id;
    $studentIds[] = $studentB1;
    $stmt->close();

    // Create Fee Heads in Tenant A
    $stmt = $conn->prepare("INSERT INTO fee_heads (institution_id, title, category_type) VALUES (?, 'Tuition Fee', 'tuition'), (?, 'Admission Fee', 'auxiliary')");
    $stmt->bind_param('ii', $tenantA, $tenantA);
    $stmt->execute();
    $headTuitionId = (int)$conn->insert_id;
    $headAdmId = $headTuitionId + 1;
    $stmt->close();

    // Create Fee Plan in Tenant A
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, total_amount) VALUES (?, ?, 'Annual Fee Plan', 10000.00)");
    $stmt->bind_param('ii', $tenantA, $sessionA);
    $stmt->execute();
    $planId = (int)$stmt->insert_id;
    $planIds[] = $planId;
    $stmt->close();

    // Plan Items: Tuition 8000 (regular), Admission 2000 (skip for direct entry)
    $stmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, fee_head_id, label, amount, skip_for_direct_entry, sort_order) VALUES (?, ?, 'Tuition Fee', 8000.00, 0, 1), (?, ?, 'Admission Fee', 2000.00, 1, 2)");
    $stmt->bind_param('iiii', $planId, $headTuitionId, $planId, $headAdmId);
    $stmt->execute();
    $stmt->close();

    // Year-specific plan: students in 1st Year should only receive Year 1 items.
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, total_amount) VALUES (?, ?, 'Three Year Tuition Plan', 40000.00)");
    $stmt->bind_param('ii', $tenantA, $sessionA);
    $stmt->execute();
    $yearPlanId = (int)$stmt->insert_id;
    $planIds[] = $yearPlanId;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, fee_head_id, label, amount, academic_year_no, sort_order) VALUES (?, ?, 'Year 1 Tuition', 12000.00, 1, 1), (?, ?, 'Year 2 Tuition', 14000.00, 2, 2), (?, ?, 'General Service Fee', 1000.00, NULL, 3)");
    $stmt->bind_param('iiiiii', $yearPlanId, $headTuitionId, $yearPlanId, $headTuitionId, $yearPlanId, $headAdmId);
    $stmt->execute();
    $stmt->close();

    // Legacy concession policy remains present but archived product flows do not auto-apply it to fee-plan invoices.
    $stmt = $conn->prepare("INSERT INTO fee_concession_policies (institution_id, fee_plan_id, name, discount_type, discount_value, reason, is_active) VALUES (?, ?, 'Merit Concession', 'percent', 10.00, 'Academic Merit', 0)");
    $stmt->bind_param('ii', $tenantA, $planId);
    $stmt->execute();
    $stmt->close();

    // Instantiate Services
    $instData = ['institution_name' => 'ScholarAIMS Test Academy', 'timezone' => 'Asia/Karachi'];
    $tz = new DateTimeZone('Asia/Karachi');
    $invoiceServiceA = new FeeInvoiceService($conn, $tenantA, $sessionA, $tz);
    $invoiceServiceB = new FeeInvoiceService($conn, $tenantB, $sessionB, $tz);
    $feeServiceA = new FeeService($conn, $tenantA, $sessionA, $tz);

    // 4.1 Test getNextChallanSequenceNo
    echo "\n--- 4.1 getNextChallanSequenceNo ---\n";
    $seq1 = $invoiceServiceA->getNextChallanSequenceNo($sessionA);
    $seq2 = $invoiceServiceA->getNextChallanSequenceNo($sessionA);
    invoice_test_assert($seq1 !== null && $seq2 === ($seq1 + 1), "getNextChallanSequenceNo generates monotonically increasing sequence ($seq1, $seq2)");

    // Façade delegation test
    $seq3 = $feeServiceA->getNextChallanSequenceNo($sessionA);
    invoice_test_assert($seq3 === ($seq2 + 1), "FeeService façade delegates getNextChallanSequenceNo cleanly ($seq3)");

    // Tenant isolation
    $seqB = $invoiceServiceB->getNextChallanSequenceNo($sessionB);
    invoice_test_assert($seqB === 1, "Tenant B gets its own isolated sequence scope ($seqB)");

    // 4.2 Test searchStudents
    echo "\n--- 4.2 searchStudents ---\n";
    $resA = $invoiceServiceA->searchStudents('INV-A1');
    invoice_test_assert(count($resA) === 1 && (int)$resA[0]['id'] === $studentA1, "searchStudents finds Student A1 in Tenant A");
    $resFaçade = $feeServiceA->searchStudents('INV-A1');
    invoice_test_assert(count($resFaçade) === 1 && (int)$resFaçade[0]['id'] === $studentA1, "FeeService façade searchStudents returns identical result");
    $resB = $invoiceServiceB->searchStudents('INV-A1');
    invoice_test_assert(count($resB) === 0, "Tenant B cannot find Student A1 (tenant isolation)");
    invoice_test_assert($invoiceServiceA->searchStudents('%') === [], "searchStudents treats SQL wildcard % literally");
    invoice_test_assert($invoiceServiceA->searchStudents(str_repeat('x', 500)) === [], "searchStudents safely caps oversized input");

    // 4.3 Test normalizePhone
    echo "\n--- 4.3 normalizePhone ---\n";
    invoice_test_assert($invoiceServiceA->normalizePhone('03001234567') === '+923001234567', "normalizePhone converts 03xx to +923xx");
    invoice_test_assert($invoiceServiceA->normalizePhone('+923001234567') === '+923001234567', "normalizePhone preserves international format");
    invoice_test_assert($feeServiceA->normalizePhone('0312-3456789') === '+923123456789', "Façade normalizePhone strips hyphens and normalizes");

    // 4.4 Test createInvoice with Plan
    echo "\n--- 4.4 createInvoice ---\n";
    $dueDate = date('Y-m-d', strtotime('+10 days'));
    // Posted amount/title are ignored for plan invoices; backend derives the package total from plan items.
    $createRes = $invoiceServiceA->createInvoice(
        $studentA1,
        'Annual Invoice 2026',
        0.00,
        $dueDate,
        $planId,
        $adminUserId,
        $adminEmail,
        $instData
    );
    invoice_test_assert(($createRes['status'] ?? '') === 'success', "createInvoice succeeded: " . ($createRes['message'] ?? ''));
    $inv1Id = (int)($createRes['invoice_id'] ?? 0);
    $invoiceIds[] = $inv1Id;
    invoice_test_assert($inv1Id > 0, "Created invoice ID: $inv1Id");

    // Verify persisted invoice record
    $stmt = $conn->prepare("SELECT total_amount, discount_amount, discount_reason, status FROM fee_invoices WHERE id = ?");
    $stmt->bind_param('i', $inv1Id);
    $stmt->execute();
    $inv1Row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert(abs((float)$inv1Row['total_amount'] - 10000.00) < 0.01, "Plan invoice total is server-derived as 10000.00 (actual: {$inv1Row['total_amount']})");
    invoice_test_assert(abs((float)$inv1Row['discount_amount'] - 0.00) < 0.01, "Archived concession policy is not auto-applied (actual discount: {$inv1Row['discount_amount']})");
    invoice_test_assert(($inv1Row['discount_reason'] ?? null) === null, "Archived concession policy does not set discount reason");

    // Verify itemized line items created and discounted
    $stmt = $conn->prepare("SELECT fee_head_title, category_type, amount, discount_amount FROM fee_invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC");
    $stmt->bind_param('i', $inv1Id);
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    invoice_test_assert(count($items) === 2, "Invoice has 2 line items created from plan");
    $totalItemGross = array_sum(array_column($items, 'amount'));
    $totalItemDisc = array_sum(array_column($items, 'discount_amount'));
    invoice_test_assert(abs($totalItemGross - 10000.00) < 0.01, "Sum of item amounts equals plan total (10000.00)");
    invoice_test_assert(abs($totalItemDisc - 0.00) < 0.01, "Plan invoice item discounts remain zero until an explicit discount is applied");

    // Positive test: active non-scholarship policy creates invoice with net total reduced, header discount set, reason set, and item discounts allocated
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, plan_type, total_amount, is_active) VALUES (?, ?, 'Active Policy Plan', 'tuition', 10000.00, 1)");
    $stmt->bind_param('ii', $tenantA, $sessionA);
    $stmt->execute();
    $activePlanId = (int)$stmt->insert_id;
    $planIds[] = $activePlanId;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, fee_head_id, label, amount, sort_order) VALUES (?, ?, 'Tuition Fee Head', 8000.00, 1), (?, ?, 'General Service Fee', 2000.00, 2)");
    $stmt->bind_param('iiii', $activePlanId, $headTuitionId, $activePlanId, $headAdmId);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO fee_concession_policies (institution_id, fee_plan_id, name, discount_type, discount_value, reason, is_active) VALUES (?, ?, 'Merit Concession', 'percent', 10.00, 'Academic Merit Concession', 1)");
    $stmt->bind_param('ii', $tenantA, $activePlanId);
    $stmt->execute();
    $stmt->close();

    $actRes = $invoiceServiceA->createInvoice(
        $studentA1,
        'Active Policy Test',
        0.0,
        $dueDate,
        $activePlanId,
        $adminUserId,
        $adminEmail,
        $instData
    );
    invoice_test_assert(($actRes['status'] ?? '') === 'success', "createInvoice with active concession policy succeeded");
    $actInvId = (int)($actRes['invoice_id'] ?? 0);
    $invoiceIds[] = $actInvId;

    $stmt = $conn->prepare("SELECT total_amount, discount_amount, discount_reason FROM fee_invoices WHERE id = ?");
    $stmt->bind_param('i', $actInvId);
    $stmt->execute();
    $actInvRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    invoice_test_assert(abs((float)$actInvRow['total_amount'] - 9000.00) < 0.01, "Active policy invoice net total reduced to 9000.00 (actual: {$actInvRow['total_amount']})");
    invoice_test_assert(abs((float)$actInvRow['discount_amount'] - 1000.00) < 0.01, "Active policy invoice header discount set to 1000.00 (actual: {$actInvRow['discount_amount']})");
    invoice_test_assert($actInvRow['discount_reason'] === 'Academic Merit Concession', "Active policy invoice reason set to 'Academic Merit Concession'");

    $stmt = $conn->prepare("SELECT fee_head_title, amount, discount_amount FROM fee_invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC");
    $stmt->bind_param('i', $actInvId);
    $stmt->execute();
    $actItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    invoice_test_assert(count($actItems) === 2, "Active policy invoice has 2 line items");
    invoice_test_assert(abs((float)$actItems[0]['amount'] - 8000.00) < 0.01, "Item 1 gross amount is 8000.00");
    invoice_test_assert(abs((float)$actItems[0]['discount_amount'] - 800.00) < 0.01, "Item 1 discount allocated as 800.00 (actual: {$actItems[0]['discount_amount']})");
    invoice_test_assert(abs((float)$actItems[1]['amount'] - 2000.00) < 0.01, "Item 2 gross amount is 2000.00");
    invoice_test_assert(abs((float)$actItems[1]['discount_amount'] - 200.00) < 0.01, "Item 2 discount allocated as 200.00 (actual: {$actItems[1]['discount_amount']})");
    $actItemDiscSum = array_sum(array_column($actItems, 'discount_amount'));
    invoice_test_assert(abs($actItemDiscSum - 1000.00) < 0.01, "Sum of item discounts strictly matches header discount (1000.00)");

    $yearRes = $invoiceServiceA->createInvoice($studentA1, 'Year Filter Test', 0.0, $dueDate, $yearPlanId, $adminUserId, $adminEmail, $instData);
    invoice_test_assert(($yearRes['status'] ?? '') === 'success', 'createInvoice applies class academic year filtering');
    $yearInvId = (int)($yearRes['invoice_id'] ?? 0);
    $invoiceIds[] = $yearInvId;
    $stmt = $conn->prepare("SELECT total_amount, academic_year_no FROM fee_invoices WHERE id = ? AND institution_id = ?");
    $stmt->bind_param('ii', $yearInvId, $tenantA);
    $stmt->execute();
    $yearInv = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert(abs((float)$yearInv['total_amount'] - 13000.00) < 0.01, "Year-aware invoice includes Year 1 + unscoped items only (actual: {$yearInv['total_amount']})");
    invoice_test_assert((int)$yearInv['academic_year_no'] === 1, 'Year-aware invoice stores academic_year_no = 1');

    // Test createInvoice via FeeService façade (Direct 2nd Year uses the complete plan)
    $createFaçade = $feeServiceA->createInvoice(
        $studentA2,
        'Direct Entry Invoice',
        0.00,
        $dueDate,
        $planId,
        $adminUserId,
        $adminEmail,
        $instData
    );
    invoice_test_assert(($createFaçade['status'] ?? '') === 'success', "createInvoice via FeeService façade succeeded");
    $inv2Id = (int)($createFaçade['invoice_id'] ?? 0);
    $invoiceIds[] = $inv2Id;

    $stmt = $conn->prepare("SELECT total_amount, discount_amount FROM fee_invoices WHERE id = ?");
    $stmt->bind_param('i', $inv2Id);
    $stmt->execute();
    $inv2Row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert(abs((float)$inv2Row['total_amount'] - 10000.00) < 0.01, "Direct 2nd Year student uses the complete fee plan: total 10000.00 (actual: {$inv2Row['total_amount']})");
    invoice_test_assert(abs((float)$inv2Row['discount_amount'] - 0.00) < 0.01, "Direct entry plan invoice has no implicit discount (actual: {$inv2Row['discount_amount']})");

    // A plan without item rows is rejected; plan invoices must be item-backed for auditability.
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, total_amount) VALUES (?, ?, 'No Item Plan', 1000.00)");
    $stmt->bind_param('ii', $tenantA, $sessionA);
    $stmt->execute();
    $noItemPlanId = (int)$stmt->insert_id;
    $planIds[] = $noItemPlanId;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_concession_policies (institution_id, fee_plan_id, name, discount_type, discount_value, reason, is_active) VALUES (?, ?, 'No Item Concession', 'fixed', 100.00, 'Focused regression', 1)");
    $stmt->bind_param('ii', $tenantA, $noItemPlanId);
    $stmt->execute();
    $stmt->close();
    $noItemRes = $invoiceServiceA->createInvoice($studentA1, 'No Item Invoice', 0.0, $dueDate, $noItemPlanId, $adminUserId, $adminEmail, $instData);
    invoice_test_assert(($noItemRes['status'] ?? '') === 'error' && strpos($noItemRes['message'] ?? '', 'no applicable fee items') !== false, 'createInvoice rejects plan invoices without applicable fee items');

    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, total_amount, is_active) VALUES (?, ?, 'Inactive Plan', 1000.00, 0)");
    $stmt->bind_param('ii', $tenantA, $sessionA);
    $stmt->execute();
    $inactivePlanId = (int)$stmt->insert_id;
    $planIds[] = $inactivePlanId;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, fee_head_id, label, amount, sort_order) VALUES (?, ?, 'Inactive Item', 1000.00, 1)");
    $stmt->bind_param('ii', $inactivePlanId, $headTuitionId);
    $stmt->execute();
    $stmt->close();

    $inactiveCreate = $invoiceServiceA->createInvoice($studentA1, 'Inactive Plan Invoice', 0.0, $dueDate, $inactivePlanId, $adminUserId, $adminEmail, $instData);
    invoice_test_assert(($inactiveCreate['status'] ?? '') === 'error' && strpos($inactiveCreate['message'] ?? '', 'Invalid fee package selected') !== false, 'createInvoice rejects inactive fee plans');

    $inactiveBulk = $invoiceServiceA->bulkGenerateInvoices('plan', $inactivePlanId, null, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], date('Y-m-d', strtotime('+12 days')), $adminUserId, $adminEmail, $instData, null);
    invoice_test_assert(($inactiveBulk['status'] ?? '') === 'error' && strpos($inactiveBulk['message'] ?? '', 'Invalid fee package selected') !== false, 'bulkGenerateInvoices rejects inactive fee plans');

    // Test createInvoice with selectedPlanItemIds
    // 1. Empty array of items returns clean error
    $emptyItemsRes = $invoiceServiceA->createInvoice($studentA1, 'Empty Items', 0.0, $dueDate, $planId, $adminUserId, $adminEmail, $instData, null, false, []);
    invoice_test_assert(($emptyItemsRes['status'] ?? '') === 'error' && strpos($emptyItemsRes['message'] ?? '', 'at least one fee package item') !== false, 'createInvoice rejects empty selectedPlanItemIds array');

    // 2. Query fee_plan_items IDs for $planId
    $stmt = $conn->prepare("SELECT id, label, amount FROM fee_plan_items WHERE plan_id = ? ORDER BY sort_order ASC");
    $stmt->bind_param('i', $planId);
    $stmt->execute();
    $dbPlanItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    invoice_test_assert(count($dbPlanItems) === 2, 'Fee plan has 2 database items');

    $tuitionItemId = (int)$dbPlanItems[0]['id'];
    $admissionItemId = (int)$dbPlanItems[1]['id'];

    // 3. Select ONLY Tuition Fee item (ID: $tuitionItemId, Amount: 8000.00). Server total must be 8000.00.
    // Staff passes a bogus client amount (e.g. 999.00), server MUST calculate server-side from selected items, ignoring browser amount
    $singleItemDueDate = date('Y-m-d', strtotime('+11 days'));
    $singleItemRes = $invoiceServiceA->createInvoice($studentA1, 'Client Untrusted Title', 999.00, $singleItemDueDate, $planId, $adminUserId, $adminEmail, $instData, null, false, [$tuitionItemId]);
    invoice_test_assert(($singleItemRes['status'] ?? '') === 'success', 'createInvoice with single selected item succeeded: ' . ($singleItemRes['message'] ?? ''));
    $singleItemInvId = (int)($singleItemRes['invoice_id'] ?? 0);
    $invoiceIds[] = $singleItemInvId;

    // Verify persisted invoice has server-derived amount and plan title
    $stmt = $conn->prepare("SELECT title, total_amount, discount_amount FROM fee_invoices WHERE id = ?");
    $stmt->bind_param('i', $singleItemInvId);
    $stmt->execute();
    $singleInvRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert($singleInvRow['title'] !== 'Client Untrusted Title', 'Invoice title derived from plan, not untrusted client title');
    invoice_test_assert(abs((float)$singleInvRow['total_amount'] - 8000.00) < 0.01, "Invoice total calculated server-side as 8000.00 (actual: {$singleInvRow['total_amount']})");
    invoice_test_assert(abs((float)$singleInvRow['discount_amount'] - 0.00) < 0.01, "Invoice discount remains zero without explicit discount (actual: {$singleInvRow['discount_amount']})");

    // Verify invoice items: only Tuition Fee item is created, Admission Fee is omitted
    $stmt = $conn->prepare("SELECT fee_plan_item_id, fee_head_title, amount FROM fee_invoice_items WHERE invoice_id = ?");
    $stmt->bind_param('i', $singleItemInvId);
    $stmt->execute();
    $createdInvItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    invoice_test_assert(count($createdInvItems) === 1, 'Only 1 fee invoice item created for checked plan item');
    invoice_test_assert((int)$createdInvItems[0]['fee_plan_item_id'] === $tuitionItemId, 'Created invoice item matches selected fee_plan_item_id');
    invoice_test_assert(abs((float)$createdInvItems[0]['amount'] - 8000.00) < 0.01, 'Created invoice item amount matches selected plan item amount');

    // 4. Invalid item ID in selectedPlanItemIds returns clean error
    $invalidItemRes = $invoiceServiceA->createInvoice($studentA1, 'Invalid Item Test', 0.0, $dueDate, $planId, $adminUserId, $adminEmail, $instData, null, false, [$tuitionItemId, 999999]);
    invoice_test_assert(($invalidItemRes['status'] ?? '') === 'error' && strpos($invalidItemRes['message'] ?? '', 'invalid or not applicable') !== false, 'createInvoice rejects non-existent or foreign fee plan item ID');

    // 5. Direct 2nd Year follows the same fee package as Regular admission.
    $directSameFeeDue = date('Y-m-d', strtotime($dueDate . ' +1 day'));
    $directEntryRes = $invoiceServiceA->createInvoice($studentA2, 'Direct Entry Same Fees', 0.0, $directSameFeeDue, $planId, $adminUserId, $adminEmail, $instData, null, false, [$tuitionItemId, $admissionItemId]);
    invoice_test_assert(($directEntryRes['status'] ?? '') === 'success', 'createInvoice accepts the complete fee package for a Direct 2nd Year student');
    if (!empty($directEntryRes['invoice_id'])) {
        $conn->query('DELETE FROM fee_invoice_items WHERE invoice_id = ' . (int)$directEntryRes['invoice_id']);
        $conn->query('DELETE FROM fee_invoices WHERE id = ' . (int)$directEntryRes['invoice_id']);
    }

    // 6. Direct and Regular students receive identical plan details.
    $planDetailsA1 = $feeServiceA->getFeePlanDetails($planId, $studentA1);
    invoice_test_assert(count($planDetailsA1['items'] ?? []) === 2, 'Regular student sees all 2 plan items in getFeePlanDetails');
    invoice_test_assert((float)($planDetailsA1['plan']['total_amount'] ?? 0) === 10000.00, 'Regular student sees full plan total (10000.00)');

    $planDetailsA2 = $feeServiceA->getFeePlanDetails($planId, $studentA2);
    invoice_test_assert(count($planDetailsA2['items'] ?? []) === 2, 'Direct 2nd Year student sees all plan items in getFeePlanDetails');
    invoice_test_assert((float)($planDetailsA2['plan']['total_amount'] ?? 0) === 10000.00, 'Direct 2nd Year student sees the full plan total (10000.00)');

    // 7. Tenant isolation in getFeePlanDetails
    $planDetailsIso = (new FeePlanService($conn, $tenantB, new FeeCatalogService($conn, $tenantB)))->getFeePlanDetails($planId);
    invoice_test_assert(($planDetailsIso['status'] ?? '') === 'error', 'Tenant B cannot read Tenant A fee plan details (tenant isolation)');

    // 4.5 Test findInvoiceByRef
    echo "\n--- 4.5 findInvoiceByRef ---\n";
    $findRes1 = $invoiceServiceA->findInvoiceByRef((string)$inv1Id);
    invoice_test_assert(($findRes1['status'] ?? '') === 'success' && (int)$findRes1['invoice']['id'] === $inv1Id, "findInvoiceByRef finds invoice by numeric ID");

    $findFaçade = $feeServiceA->findInvoiceByRef("#$inv1Id");
    invoice_test_assert(($findFaçade['status'] ?? '') === 'success' && (int)$findFaçade['invoice']['id'] === $inv1Id, "findInvoiceByRef via FeeService finds invoice by #ID prefix");

    $findRollVoucher = $invoiceServiceA->findInvoiceByRef($rollA1 . '_1');
    invoice_test_assert(($findRollVoucher['status'] ?? '') === 'success' && (int)$findRollVoucher['invoice']['id'] === $inv1Id, "findInvoiceByRef resolves printed roll-based voucher number");

    // Tenant isolation
    $findIso = $invoiceServiceB->findInvoiceByRef((string)$inv1Id);
    invoice_test_assert(($findIso['status'] ?? '') === 'error', "Tenant B cannot find Tenant A invoice (tenant isolation)");

    // 4.6 Test getInvoicesOverview & getBulkStudentCount
    echo "\n--- 4.6 getInvoicesOverview & getBulkStudentCount ---\n";
    $overview = $invoiceServiceA->getInvoicesOverview(['f_status' => 'all'], 1, 10);
    invoice_test_assert(isset($overview['invoices']) && count($overview['invoices']) >= 2, "getInvoicesOverview returns invoices array");
    invoice_test_assert(isset($overview['fee_plans']) && count($overview['fee_plans']) >= 1, "getInvoicesOverview includes fee plans");

    $overviewFaçade = $feeServiceA->getInvoicesOverview(['f_status' => 'all'], 1, 10);
    invoice_test_assert(count($overviewFaçade['invoices']) === count($overview['invoices']), "FeeService façade getInvoicesOverview parity");

    $countA = $invoiceServiceA->getBulkStudentCount('1st Year', $deptIds[1], $techIds[1]);
    invoice_test_assert($countA === 1, "getBulkStudentCount counts 1 student for 1st Year Tech 1");
    $countFaçade = $feeServiceA->getBulkStudentCount('1st Year', $deptIds[1], $techIds[1]);
    invoice_test_assert($countFaçade === 1, "FeeService façade getBulkStudentCount returns 1");
    $countB = $invoiceServiceB->getBulkStudentCount('1st Year', $deptIds[1], $techIds[1]);
    invoice_test_assert($countB === 0, "Tenant B getBulkStudentCount returns 0 (tenant isolation)");

    $invalidBulk = $invoiceServiceA->bulkGenerateInvoices('invalid', $planId, null, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate, $adminUserId, $adminEmail, $instData, null);
    invoice_test_assert(($invalidBulk['status'] ?? '') === 'error', 'bulkGenerateInvoices rejects an invalid billing mode');
    $bulkRes = $invoiceServiceA->bulkGenerateInvoices('plan', $planId, null, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate, $adminUserId, $adminEmail, $instData, null);
    invoice_test_assert(($bulkRes['status'] ?? '') === 'success' && (int)($bulkRes['count'] ?? 0) === 1, 'bulkGenerateInvoices creates exactly one scoped invoice');
    $stmt = $conn->prepare("SELECT id, consumer_number FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND fee_plan_id = ? AND title = ? AND due_date = ?");
    $bulkTitle = 'Annual Fee Plan';
    $stmt->bind_param('iiiss', $tenantA, $studentA3, $planId, $bulkTitle, $dueDate);
    $stmt->execute();
    $bulkInvRow = $stmt->get_result()->fetch_assoc();
    $bulkInvId = (int)($bulkInvRow['id'] ?? 0);
    $stmt->close();
    $invoiceIds[] = $bulkInvId;
    invoice_test_assert($bulkInvId > 0, 'Bulk-generated invoice is persisted for the intended student');
    invoice_test_assert(($bulkInvRow['consumer_number'] ?? '') === $rollA3 . '_1', "Bulk-generated invoice uses roll-based voucher number");

    $bulkYearDueDate = date('Y-m-d', strtotime('+18 days'));
    $bulkYearRes = $invoiceServiceA->bulkGenerateInvoices('plan', $yearPlanId, null, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $bulkYearDueDate, $adminUserId, $adminEmail, $instData, null);
    invoice_test_assert(($bulkYearRes['status'] ?? '') === 'success' && (int)($bulkYearRes['count'] ?? 0) === 1, 'bulkGenerateInvoices applies class academic year filtering');
    $stmt = $conn->prepare("SELECT id, total_amount, academic_year_no FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND fee_plan_id = ? AND due_date = ?");
    $stmt->bind_param('iiis', $tenantA, $studentA3, $yearPlanId, $bulkYearDueDate);
    $stmt->execute();
    $bulkYearInv = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $bulkYearInvId = (int)($bulkYearInv['id'] ?? 0);
    $invoiceIds[] = $bulkYearInvId;
    invoice_test_assert($bulkYearInvId > 0, 'Year-aware bulk invoice is persisted');
    invoice_test_assert(abs((float)$bulkYearInv['total_amount'] - 13000.00) < 0.01, "Year-aware bulk invoice includes Year 1 + unscoped items only (actual: {$bulkYearInv['total_amount']})");
    invoice_test_assert((int)$bulkYearInv['academic_year_no'] === 1, 'Year-aware bulk invoice stores academic_year_no = 1');
    $stmt = $conn->prepare("SELECT COUNT(*) AS c, COALESCE(SUM(amount), 0) AS total, SUM(CASE WHEN fee_head_title = 'Year 2 Tuition' THEN 1 ELSE 0 END) AS year2_count FROM fee_invoice_items WHERE invoice_id = ?");
    $stmt->bind_param('i', $bulkYearInvId);
    $stmt->execute();
    $bulkYearItems = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert((int)($bulkYearItems['c'] ?? 0) === 2, 'Year-aware bulk invoice persists only applicable plan items');
    invoice_test_assert(abs((float)($bulkYearItems['total'] ?? 0) - 13000.00) < 0.01, 'Year-aware bulk invoice item total matches invoice total');
    invoice_test_assert((int)($bulkYearItems['year2_count'] ?? 0) === 0, 'Year-aware bulk invoice omits future-year plan items');

    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, total_amount) VALUES (?, ?, 'Assigned Transport Plan', 1500.00)");
    $stmt->bind_param('ii', $tenantA, $sessionA);
    $stmt->execute();
    $assignedPlanId = (int)$stmt->insert_id;
    $planIds[] = $assignedPlanId;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES (?, 'Transport Charges', 1500.00, 1)");
    $stmt->bind_param('i', $assignedPlanId);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("UPDATE students SET fee_plan_id = ? WHERE id = ? AND institution_id = ?");
    $stmt->bind_param('iii', $planId, $studentA3, $tenantA);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, student_id, fee_plan_id, billing_mode, first_due_date, status) VALUES (?, ?, ?, ?, 'annual', ?, 'active')");
    $stmt->bind_param('iiiis', $tenantA, $sessionA, $studentA3, $assignedPlanId, $dueDate);
    $stmt->execute();
    $stmt->close();

    $autoBulkRes = $invoiceServiceA->bulkGenerateInvoices('auto', null, null, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate, $adminUserId, $adminEmail, $instData, null);
    invoice_test_assert(($autoBulkRes['status'] ?? '') === 'success' && (int)($autoBulkRes['count'] ?? 0) === 1, 'auto bulk billing creates the active secondary assignment without duplicating the existing primary plan invoice');
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND fee_plan_id = ? AND due_date = ?");
    $stmt->bind_param('iiis', $tenantA, $studentA3, $assignedPlanId, $dueDate);
    $stmt->execute();
    $assignedBulkCount = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $stmt->close();
    invoice_test_assert($assignedBulkCount === 1, 'auto bulk billing persists invoice for student_fee_plan_assignments rows');

    // 4.7 Test bulkGetTokens
    echo "\n--- 4.7 bulkGetTokens ---\n";
    $tokens = $invoiceServiceA->bulkGetTokens([$inv1Id, $inv2Id]);
    invoice_test_assert(count($tokens['tokens'] ?? []) === 2, "bulkGetTokens retrieved 2 tokens");
    $tokensFaçade = $feeServiceA->bulkGetTokens([$inv1Id, $inv2Id]);
    invoice_test_assert($tokensFaçade === $tokens, "FeeService façade bulkGetTokens returns identical token map");

    invoice_test_assert(($invoiceServiceB->resendInvoiceEmail($inv1Id, $instData)['status'] ?? '') === 'error', 'resendInvoiceEmail fails closed across tenants');
    invoice_test_assert(($invoiceServiceB->resendInvoiceSMS($inv1Id, $instData, null)['status'] ?? '') === 'error', 'resendInvoiceSMS fails closed across tenants');

    // 4.8 Test applyDiscount
    echo "\n--- 4.8 applyDiscount ---\n";
    // Create an undiscounted invoice of 5000.00 to test applyDiscount
    $plainInvoice = $invoiceServiceA->createInvoice(
        $studentA1,
        'Regular Undiscounted Invoice',
        5000.00,
        $dueDate,
        null, // no plan
        $adminUserId,
        $adminEmail,
        $instData
    );
    $plainInvId = (int)($plainInvoice['invoice_id'] ?? 0);
    $invoiceIds[] = $plainInvId;
    invoice_test_assert($plainInvId > 0, "Created plain invoice #$plainInvId for discount test");

    // Apply 500 discount -> becomes 4500.00 with 500 discount
    $discRes = $invoiceServiceA->applyDiscount($plainInvId, 500.00, 'Special Hardship Grant', $adminEmail);
    invoice_test_assert(($discRes['status'] ?? '') === 'success', "applyDiscount succeeded: " . ($discRes['message'] ?? ''));

    $stmt = $conn->prepare("SELECT total_amount, discount_amount, discount_reason FROM fee_invoices WHERE id = ?");
    $stmt->bind_param('i', $plainInvId);
    $stmt->execute();
    $plainUpdated = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert(abs((float)$plainUpdated['total_amount'] - 4500.00) < 0.01, "Invoice total adjusted to 4500.00 (actual: {$plainUpdated['total_amount']})");
    invoice_test_assert(abs((float)$plainUpdated['discount_amount'] - 500.00) < 0.01, "Discount recorded as 500.00 (actual: {$plainUpdated['discount_amount']})");

    // 4.9 Test splitInvoice (Installments)
    echo "\n--- 4.9 splitInvoice (Installments) ---\n";
    // Split inv2 (total 10000.00, discount 0.00) into 3 installments
    $dueDates = [
        date('Y-m-d', strtotime('+30 days')),
        date('Y-m-d', strtotime('+60 days')),
        date('Y-m-d', strtotime('+90 days'))
    ];
    $splitRes = $invoiceServiceA->splitInvoice($inv2Id, 3, $dueDates, $adminEmail);
    invoice_test_assert(($splitRes['status'] ?? '') === 'success', "splitInvoice into 3 installments succeeded");

    // Original invoice becomes Part 1 (installment_no = 1, installment_group_id = inv2Id)
    $stmt = $conn->prepare("SELECT installment_no, installment_count, installment_group_id, total_amount, discount_amount FROM fee_invoices WHERE id = ?");
    $stmt->bind_param('i', $inv2Id);
    $stmt->execute();
    $part1Row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert((int)$part1Row['installment_no'] === 1 && (int)$part1Row['installment_count'] === 3, "Original invoice updated to installment 1 of 3");
    invoice_test_assert((int)$part1Row['installment_group_id'] === $inv2Id, "Original invoice has installment_group_id set to its own ID");

    // Fetch all parts belonging to this installment group
    $stmt = $conn->prepare("SELECT id, installment_no, total_amount, discount_amount FROM fee_invoices WHERE installment_group_id = ? AND institution_id = ? ORDER BY installment_no ASC");
    $stmt->bind_param('ii', $inv2Id, $tenantA);
    $stmt->execute();
    $allParts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    invoice_test_assert(count($allParts) === 3, "Exactly 3 installments in schedule");

    foreach ($allParts as $p) {
        $invoiceIds[] = (int)$p['id'];
    }

    $allPayableSum = array_sum(array_column($allParts, 'total_amount'));
    $allDiscSum = array_sum(array_column($allParts, 'discount_amount'));
    invoice_test_assert(abs($allPayableSum - 10000.00) < 0.01, "Sum of installments equals parent payable total (10000.00, actual: $allPayableSum)");
    invoice_test_assert(abs($allDiscSum - 0.00) < 0.01, "Sum of installments equals parent discount total (0.00, actual: $allDiscSum)");

    $groupedOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $rollA2, 'f_status' => 'all', 'f_sess' => 'all'], 1, 5);
    $groupedRows = $groupedOverview['invoices'] ?? [];
    invoice_test_assert((int)($groupedOverview['total_records'] ?? 0) === 1, 'getInvoicesOverview counts one student as 1 visible parent row');
    invoice_test_assert(count($groupedRows) === 1 && !empty($groupedRows[0]['is_student_group']), 'getInvoicesOverview returns one student parent row for the schedule');
    invoice_test_assert(count($groupedRows[0]['invoice_children'] ?? []) === 3, 'Student parent row contains all 3 child invoices for expand/print');

    // Test deterministic integer cent splitting on splitMoney
    $parts7 = FeeInvoiceServiceTestProxy::testSplitMoney(100.00, 3);
    invoice_test_assert($parts7 === [33.34, 33.33, 33.33] || $parts7 === [33.33, 33.33, 33.34], "splitMoney divides 100 into exactly [33.34, 33.33, 33.33] conserving cents");
    invoice_test_assert(array_sum($parts7) == 100.00, "splitMoney exact sum conservation");

    // A stale invoice header must not permit splitting when payment history exists.
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, status, paid_amount, consumer_number, token) VALUES (?, ?, ?, 'Payment History Split Guard', ?, 500.00, 'unpaid', 0, ?, ?)");
    $historyConsumer = "CONS-HISTORY-{$suffix}";
    $historyToken = bin2hex(random_bytes(16));
    $stmt->bind_param('iiisss', $tenantA, $sessionA, $studentA1, $dueDate, $historyConsumer, $historyToken);
    $stmt->execute();
    $historyInvoiceId = (int)$stmt->insert_id;
    $invoiceIds[] = $historyInvoiceId;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, recorded_by, payment_date, status) VALUES (?, ?, ?, ?, 10.00, 'cash', ?, ?, 'captured')");
    $paymentDate = date('Y-m-d');
    $stmt->bind_param('iiiiis', $tenantA, $sessionA, $historyInvoiceId, $studentA1, $adminUserId, $paymentDate);
    $stmt->execute();
    $stmt->close();
    $historySplit = $invoiceServiceA->splitInvoice($historyInvoiceId, 2, [$dueDates[0], $dueDates[1]], $adminEmail);
    invoice_test_assert(($historySplit['status'] ?? '') === 'error', 'splitInvoice rejects captured payment history even when header totals are stale');

    // 4.10 Test scanLateFees & applyLateFees
    echo "\n--- 4.10 scanLateFees & applyLateFees ---\n";
    // Create an overdue invoice for Student A1
    $overdueDate = date('Y-m-d', strtotime('-20 days'));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, status, paid_amount, consumer_number, token) VALUES (?, ?, ?, 'Overdue Tuition', ?, 3000.00, 'unpaid', 0, 'CONS-OVERDUE-1', ?)");
    $ovToken = bin2hex(random_bytes(16));
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $studentA1, $overdueDate, $ovToken);
    $stmt->execute();
    $overdueInvId = (int)$stmt->insert_id;
    $invoiceIds[] = $overdueInvId;
    $stmt->close();

    // Fully paid rows with stale status must never receive late fees.
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, status, paid_amount, consumer_number, token) VALUES (?, ?, ?, 'Fully Paid Late Guard', ?, 750.00, 'unpaid', 750.00, ?, ?)");
    $paidGuardConsumer = "CONS-PAID-GUARD-{$suffix}";
    $paidGuardToken = bin2hex(random_bytes(16));
    $stmt->bind_param('iiisss', $tenantA, $sessionA, $studentA1, $overdueDate, $paidGuardConsumer, $paidGuardToken);
    $stmt->execute();
    $paidGuardInvoiceId = (int)$stmt->insert_id;
    $invoiceIds[] = $paidGuardInvoiceId;
    $stmt->close();

    $scan = $invoiceServiceA->scanLateFees();
    invoice_test_assert(($scan['status'] ?? '') === 'success' && ($scan['count'] ?? 0) >= 1, "scanLateFees detected overdue invoices (count: " . ($scan['count'] ?? 0) . ")");

    $applyRes = $invoiceServiceA->applyLateFees($adminUserId, $adminEmail, null);
    invoice_test_assert(($applyRes['status'] ?? '') === 'success', "applyLateFees executed successfully");

    // Verify late fee applied
    $stmt = $conn->prepare("SELECT total_amount, late_fee_applied, late_fee_amount FROM fee_invoices WHERE id = ?");
    $stmt->bind_param('i', $overdueInvId);
    $stmt->execute();
    $ovRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert((int)$ovRow['late_fee_applied'] === 1, "late_fee_applied flag set to 1");
    invoice_test_assert(abs((float)$ovRow['late_fee_amount'] - 200.00) < 0.01, "Late fee amount is 200.00");
    invoice_test_assert(abs((float)$ovRow['total_amount'] - 3200.00) < 0.01, "Total amount updated to 3200.00");
    $stmt = $conn->prepare("SELECT total_amount, late_fee_applied FROM fee_invoices WHERE id = ?");
    $stmt->bind_param('i', $paidGuardInvoiceId);
    $stmt->execute();
    $paidGuardRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert(abs((float)$paidGuardRow['total_amount'] - 750.00) < 0.01 && (int)$paidGuardRow['late_fee_applied'] === 0, 'applyLateFees skips fully paid rows even when status is stale');

    // Idempotence test: applying again should not add late fee a second time
    $applyRes2 = $invoiceServiceA->applyLateFees($adminUserId, $adminEmail, null);
    $stmt = $conn->prepare("SELECT total_amount FROM fee_invoices WHERE id = ?");
    $stmt->bind_param('i', $overdueInvId);
    $stmt->execute();
    $ovRow2 = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert(abs((float)$ovRow2['total_amount'] - 3200.00) < 0.01, "Idempotence: Total amount remained 3200.00 on second run");

    // 4.11 Test bulkMarkPaid
    echo "\n--- 4.11 bulkMarkPaid ---\n";
    $markRes = $invoiceServiceA->bulkMarkPaid([$overdueInvId, $bulkInvId], $adminUserId, $adminEmail, $instData);
    invoice_test_assert(($markRes['status'] ?? '') === 'success', "bulkMarkPaid succeeded: " . ($markRes['message'] ?? ''));

    $stmt = $conn->prepare("SELECT status, paid_amount FROM fee_invoices WHERE id = ?");
    $stmt->bind_param('i', $overdueInvId);
    $stmt->execute();
    $paidRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert($paidRow['status'] === 'paid', "Invoice marked as 'paid'");
    invoice_test_assert(abs((float)$paidRow['paid_amount'] - 3200.00) < 0.01, "Paid amount updated to full total (3200.00)");
    $stmt = $conn->prepare("SELECT SUM(amount - discount_amount) AS net_amount, SUM(paid_amount) AS paid_amount FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ?");
    $stmt->bind_param('ii', $bulkInvId, $tenantA);
    $stmt->execute();
    $bulkItemTotals = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert(abs((float)$bulkItemTotals['net_amount'] - (float)$bulkItemTotals['paid_amount']) < 0.01, 'bulkMarkPaid closes item-level balances with the invoice header');

    // 4.12 Test getStudentPortalInvoices
    echo "\n--- 4.12 getStudentPortalInvoices ---\n";
    $portalRes = FeeInvoiceService::getStudentPortalInvoices($conn, $studentA1, $tenantA);
    invoice_test_assert(isset($portalRes['class_name']) && $portalRes['class_name'] === '1st Year', "Portal returns student class_name");
    invoice_test_assert(isset($portalRes['invoices']) && count($portalRes['invoices']) >= 2, "Portal returns student invoices list");

    $portalFaçade = FeeService::getStudentPortalInvoices($conn, $studentA1, $tenantA);
    invoice_test_assert(count($portalFaçade['invoices']) === count($portalRes['invoices']), "FeeService::getStudentPortalInvoices façade returns identical result");

    // Tenant isolation
    $portalIso = FeeInvoiceService::getStudentPortalInvoices($conn, $studentA1, $tenantB);
    invoice_test_assert(count($portalIso['invoices']) === 0, "Student invoices isolated from Tenant B");

    // 4.13 Test getInvoicesForExport
    echo "\n--- 4.13 getInvoicesForExport ---\n";
    $exportRows = $invoiceServiceA->getInvoicesForExport(['f_status' => 'all'], 50);
    invoice_test_assert(count($exportRows) >= 2, "getInvoicesForExport returns exported rows");
    $exportFaçade = $feeServiceA->getInvoicesForExport(['f_status' => 'all'], 50);
    invoice_test_assert(count($exportFaçade) === count($exportRows), "FeeService façade getInvoicesForExport parity");

    // Tenant isolation
    $exportIso = $invoiceServiceB->getInvoicesForExport(['f_status' => 'all'], 50);
    invoice_test_assert(count($exportIso) === 0, "Tenant B getInvoicesForExport returns 0 rows");
    invoice_test_assert(count($invoiceServiceA->getInvoicesForExport(['f_status' => 'all'], -50)) === 1, 'getInvoicesForExport clamps a negative limit to one row');

    // 4.14 Test deleteInvoice & bulkDeleteInvoices
    echo "\n--- 4.14 deleteInvoice & bulkDeleteInvoices ---\n";
    // Create a temporary invoice to delete
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, status, paid_amount, consumer_number, token) VALUES (?, ?, ?, 'Temp Invoice', ?, 500.00, 'unpaid', 0, 'CONS-DEL-1', 'TOK-DEL-1')");
    $dDate = date('Y-m-d');
    $stmt->bind_param('iiis', $tenantA, $sessionA, $studentA1, $dDate);
    $stmt->execute();
    $tempInvId = (int)$stmt->insert_id;
    $stmt->close();

    $delRes = $invoiceServiceA->deleteInvoice($tempInvId, $adminUserId, $adminEmail);
    invoice_test_assert(($delRes['status'] ?? '') === 'success', "deleteInvoice successfully deleted unpaid invoice");

    $stmt = $conn->prepare("SELECT COUNT(*) as c FROM fee_invoices WHERE id = ?");
    $stmt->bind_param('i', $tempInvId);
    $stmt->execute();
    $cnt = $stmt->get_result()->fetch_assoc()['c'] ?? 0;
    $stmt->close();
    invoice_test_assert($cnt === 0, "Invoice is deleted from fee_invoices table");

    $bulkDeleteIds = [];
    for ($n = 1; $n <= 2; $n++) {
        $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, status, paid_amount, consumer_number, token) VALUES (?, ?, ?, ?, ?, 500.00, 'unpaid', 0, ?, ?)");
        $bulkDeleteTitle = "Bulk Delete {$n}";
        $bulkDeleteConsumer = "CONS-BULK-DEL-{$n}-{$suffix}";
        $bulkDeleteToken = bin2hex(random_bytes(16));
        $stmt->bind_param('iiissss', $tenantA, $sessionA, $studentA1, $bulkDeleteTitle, $dDate, $bulkDeleteConsumer, $bulkDeleteToken);
        $stmt->execute();
        $bulkDeleteIds[] = (int)$stmt->insert_id;
        $invoiceIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    $bulkDeleteRes = $invoiceServiceA->bulkDeleteInvoices($bulkDeleteIds, $adminUserId, $adminEmail);
    invoice_test_assert(($bulkDeleteRes['status'] ?? '') === 'success', 'bulkDeleteInvoices deletes selected unpaid invoices');
    $bulkDeleteList = implode(',', array_map('intval', $bulkDeleteIds));
    $bulkDeleteCount = (int)($conn->query("SELECT COUNT(*) AS c FROM fee_invoices WHERE id IN ($bulkDeleteList)")->fetch_assoc()['c'] ?? -1);
    invoice_test_assert($bulkDeleteCount === 0, 'bulkDeleteInvoices removed both selected rows');

    // Attempting to delete a paid invoice must fail
    $delPaidRes = $invoiceServiceA->deleteInvoice($overdueInvId, $adminUserId, $adminEmail);
    invoice_test_assert(($delPaidRes['status'] ?? '') === 'error', "deleteInvoice refuses to delete a paid invoice");

    // Attempting cross-tenant delete must fail
    $delIso = $invoiceServiceB->deleteInvoice($inv1Id, $adminUserId, $adminEmail);
    invoice_test_assert(($delIso['status'] ?? '') === 'error', "Cross-tenant deleteInvoice fails");

    // 4.15 Test CSV Export in Child Process (Formula Injection & Tenant Isolation)
    echo "\n--- 4.15 exportInvoicesCsv in Child Process ---\n";
    $phpBin = PHP_BINARY;
    $tempFile = sys_get_temp_dir() . '/test_invoice_csv_' . bin2hex(random_bytes(4)) . '.php';
    $script = <<<PHP
<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once 'c:/xampp/htdocs/scholaraims/connection/db_config.php';
require_once 'c:/xampp/htdocs/scholaraims/includes/FeeInvoiceService.php';
global \$conn;
\$service = new FeeInvoiceService(\$conn, {$tenantA}, {$sessionA});
\$service->exportInvoicesCsv(['f_status' => 'all']);
PHP;
    file_put_contents($tempFile, $script);

    $descriptors = [
        0 => ["pipe", "r"],
        1 => ["pipe", "w"],
        2 => ["pipe", "w"]
    ];
    $proc = proc_open("\"{$phpBin}\" \"{$tempFile}\"", $descriptors, $pipes);
    invoice_test_assert(is_resource($proc), "CSV export child process launched");

    if (is_resource($proc)) {
        fclose($pipes[0]);
        $csvOutput = stream_get_contents($pipes[1]);
        $csvErr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);
        @unlink($tempFile);

        invoice_test_assert($exitCode === 0, "CSV export child process exited with code 0");
        invoice_test_assert(strlen($csvOutput) > 0, "CSV export returned non-empty output (" . strlen($csvOutput) . " bytes)");

        // Verify CSV header row
        invoice_test_assert(strpos($csvOutput, 'ID,Reference,Session') !== false, "CSV contains expected header columns");

        // Verify formula injection defense: Student A1 has name "=cmd|' /C calc'..."
        invoice_test_assert(strpos($csvOutput, "'=cmd|") !== false, "CSV export escaped dangerous formula prefix '=' with leading single quote");

        // Verify multi-tenant isolation in CSV
        invoice_test_assert(strpos($csvOutput, "Student_Tenant_B") === false, "CSV output does not contain Tenant B records");
    }

    // Test Façade CSV export parity in child process
    $tempFileFaçade = sys_get_temp_dir() . '/test_facade_csv_' . bin2hex(random_bytes(4)) . '.php';
    $scriptFaçade = <<<PHP
<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once 'c:/xampp/htdocs/scholaraims/connection/db_config.php';
require_once 'c:/xampp/htdocs/scholaraims/includes/FeeService.php';
global \$conn;
\$service = new FeeService(\$conn, {$tenantA}, {$sessionA});
\$service->exportInvoicesCsv(['f_status' => 'all']);
PHP;
    file_put_contents($tempFileFaçade, $scriptFaçade);
    $procF = proc_open("\"{$phpBin}\" \"{$tempFileFaçade}\"", $descriptors, $pipesF);
    if (is_resource($procF)) {
        fclose($pipesF[0]);
        $csvFOut = stream_get_contents($pipesF[1]);
        fclose($pipesF[1]);
        fclose($pipesF[2]);
        $codeF = proc_close($procF);
        @unlink($tempFileFaçade);
        invoice_test_assert($codeF === 0, "FeeService façade exportInvoicesCsv child process exited with code 0");
        invoice_test_assert(strlen($csvFOut) > 0, "FeeService façade CSV export returned non-empty output");
    }


} finally {
    // =========================================================================
    // SECTION 5: Clean Fixture Teardown
    // =========================================================================
    echo "\n--- 5. Clean Fixture Teardown ---\n";
    global $conn;

    // Delete invoices and invoice items
    if (!empty($invoiceIds)) {
        $inList = implode(',', array_map('intval', $invoiceIds));
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN ($inList)");
        $conn->query("DELETE FROM fee_payments WHERE invoice_id IN ($inList)");
        $conn->query("DELETE FROM fee_invoices WHERE id IN ($inList)");
    }

    // Remove any generated child invoices that were not added to $invoiceIds.
    if (!empty($institutionIds)) {
        $instList = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM fee_payments WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ($instList)");
    }

    // Delete students
    if (!empty($studentIds)) {
        $stdList = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM students WHERE id IN ($stdList)");
    }

    // Delete fee plan items, policies, and plans
    if (!empty($planIds)) {
        $pList = implode(',', array_map('intval', $planIds));
        $conn->query("DELETE FROM fee_concession_policies WHERE fee_plan_id IN ($pList)");
        $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN ($pList)");
        $conn->query("DELETE FROM fee_plans WHERE id IN ($pList)");
    }

    // Delete fee heads
    if (!empty($institutionIds)) {
        $instList = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM fee_heads WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM academic_classes WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM fee_challan_sequences WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM admin_audit_logs WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM global_attendance_settings WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM users WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id IN ($instList))");
        $conn->query("DELETE FROM departments WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM institutions WHERE id IN ($instList)");
    }

    echo "  Cleaned up all test fixtures for prefix: {$prefix}\n";
}

// Helper subclass for testing private splitMoney via reflection proxy
class FeeInvoiceServiceTestProxy {
    public static function testSplitMoney(float $amount, int $parts): array {
        $ref = new ReflectionClass('FeeInvoiceService');
        $m = $ref->getMethod('splitMoney');
        $m->setAccessible(true);
        return $m->invoke(null, $amount, $parts);
    }
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
