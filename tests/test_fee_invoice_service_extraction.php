<?php
/**
 * Test Suite: FeeInvoiceService Extraction Verification (Phase 2.7)
 *
 * Verifies:
 * 1. includes/FeeInvoiceService.php exists and defines FeeInvoiceService.
 * 2. All extracted methods exist on FeeInvoiceService.
 *    - Private helpers (splitMoney, nextRollVoucherNo, calculateBulkPlanAmount)
 * 3. Exact FeeService/FeeInvoiceService reflection signature parity (names, types, defaults, return types).
 * 4. FeeService façade wrappers are pure delegates (0 direct SQL queries, 0 direct transactions).
 * 5. FeeService public API remains aligned with the approved service façade.
 * 6. FeeService retains only the three approved private concession helpers.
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
 *    - reschedulePackageInvoices (due-date-only mutation with package/payment guards)
 *    - syncOverdueStatuses (date-derived status maintenance without monetary mutation)
 *    - scanLateFees & applyLateFees (overdue criteria, grace days, idempotence)
 *    - deleteInvoice & bulkDeleteInvoices (unpaid deletion, tenant safety)
 *    - bulkMarkPaid (status update, Daybook hook resilience)
 *    - getStudentPortalInvoices (class name lookup, deduplication)
 *    - getStudentAccountSummary (contract-aware portal totals, tenant/session isolation)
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
require_once __DIR__ . '/../includes/AdmissionFormVoucherService.php';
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
    'getBulkOneOffRunPreview',
    'buildBulkOneOffPreviewCsv',
    'buildScheduledBillingPreviewCsv',
    'createAssignmentCharge',
    'getPackageBalanceRunPreview',
    'issuePackageBalanceRun',
    'getScheduledBillingRunPreview',
    'issueScheduledBillingRun',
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
    'adjustIssueDate',
    'reissueInvoiceVoucher',
    'bulkReissueInvoiceVouchers',
    'reschedulePackageInvoices',
    'syncOverdueStatuses',
    'scanLateFees',
    'applyLateFees',
    'exportInvoicesCsv',
    'getInvoicesForExport',
    'getInvoiceTokenById',
    'getStudentAccountSummary',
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
$expectedMethodNames = array_merge(['__construct', 'nextRollVoucherNo', 'nextConsumerNumber', 'resolvePlanDiscount', 'isValidNewDueDate', 'splitMoney', 'splitMoneyByWeights', 'calculateBulkPlanAmount', 'projectAssignmentCharge', 'resolveFinalSettlementBillingMonth', 'normalizeSelectedIds', 'renderAuditCsv', 'getReadmissionInvoiceFilters', 'notificationWindowKey', 'appendVoucherLink', 'recordNotificationAudit', 'stageInvoiceNotifications', 'dispatchStagedInvoiceEmails', 'formatInvoiceNotificationSummary'], $targetPublicMethods);
sort($declaredMethodNames);
sort($expectedMethodNames);
invoice_test_assert($declaredMethodNames === $expectedMethodNames, 'FeeInvoiceService declares exactly the constructor, approved domain methods, and private helpers');

$publicInstanceMethods = array_filter(
    $invRef->getMethods(ReflectionMethod::IS_PUBLIC),
    fn(ReflectionMethod $method): bool => $method->getName() !== '__construct' && !$method->isStatic()
);
invoice_test_assert(count($publicInstanceMethods) === 35, 'FeeInvoiceService has exactly 35 public instance domain methods');
invoice_test_assert(
    $invRef->getMethod('getStudentPortalInvoices')->isStatic()
    && $invRef->getMethod('getStudentAccountSummary')->isStatic(),
    'Student portal invoice and account summary methods are public static domain methods'
);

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
invoice_test_assert($invRef->hasMethod('projectAssignmentCharge'), "FeeInvoiceService defines private helper projectAssignmentCharge");
if ($invRef->hasMethod('projectAssignmentCharge')) {
    $projection = $invRef->getMethod('projectAssignmentCharge');
    invoice_test_assert($projection->isPrivate() && $projection->isStatic(), "FeeInvoiceService::projectAssignmentCharge is private static");
}

// =========================================================================
// SECTION 2: FeeService Invariants & Signature Parity
// =========================================================================
echo "\n--- 2. FeeService Invariants & Signature Parity ---\n";

// FeeService private method count must be exactly 3
$feePrivateMethods = $feeRef->getMethods(ReflectionMethod::IS_PRIVATE);
$privateNames = array_map(fn($m) => $m->getName(), $feePrivateMethods);
sort($privateNames);
$expectedPrivates = ['allocateInvoiceDiscountToItems', 'calculateConcessionAmount', 'getActiveConcessionPolicyForPlan'];
sort($expectedPrivates);
invoice_test_assert($privateNames === $expectedPrivates, "FeeService retains exactly 3 private concession helpers: " . implode(', ', $privateNames));

// FeeService property check
invoice_test_assert($feeRef->hasProperty('invoiceService'), "FeeService defines property invoiceService");
if ($feeRef->hasProperty('invoiceService')) {
    $prop = $feeRef->getProperty('invoiceService');
    invoice_test_assert($prop->isPrivate(), "FeeService::\$invoiceService is private");
    invoice_test_assert($prop->hasType() && $prop->getType()->getName() === 'FeeInvoiceService', "FeeService::\$invoiceService is typed FeeInvoiceService");
}

// Signature parity between FeeService and FeeInvoiceService for all delegated methods
$facadeMethods = array_values(array_filter(
    $targetPublicMethods,
    fn($m) => !in_array($m, ['getInvoiceTokenById', 'getStudentAccountSummary', 'adjustIssueDate'], true)
));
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

    // Invoice creation is lifecycle-aware: every billable student must have an
    // admission in the invoice session, not only a legacy students row.
    $admissionFixtures = [
        [$tenantA, $studentA1, $rollA1, $sessionA, $deptIds[1], $techIds[1], '1st Year', 'regular'],
        [$tenantA, $studentA2, $rollA2, $sessionA, $deptIds[1], $techIds[1], '2nd Year', 'direct_2nd_year'],
        [$tenantA, $studentA3, $rollA3, $sessionA, $deptIds[1], $techIds[1], 'Bulk Year', 'regular'],
        [$tenantB, $studentB1, $rollB1, $sessionB, $deptIds[2], $techIds[2], '1st Year', 'regular'],
    ];
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, admission_type, shift, status, admission_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Morning', 'active', CURDATE())");
    foreach ($admissionFixtures as $fixture) {
        [$fixtureInstitutionId, $fixtureStudentId, $fixtureRollNo, $fixtureSessionId, $fixtureDepartmentId, $fixtureTechnologyId, $fixtureClassName, $fixtureAdmissionType] = $fixture;
        $stmt->bind_param('iisiiiss', $fixtureInstitutionId, $fixtureStudentId, $fixtureRollNo, $fixtureSessionId, $fixtureDepartmentId, $fixtureTechnologyId, $fixtureClassName, $fixtureAdmissionType);
        $stmt->execute();
    }
    $stmt->close();

    // Create Fee Heads in Tenant A
    $stmt = $conn->prepare("INSERT INTO fee_heads (institution_id, head_code, title, category_type) VALUES (?, 'TUT-Y1-INS1', 'Admission + Tuition', 'tuition'), (?, 'ADMISSION', 'Admission Fee', 'auxiliary')");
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
    $admissionVoucherServiceA = new AdmissionFormVoucherService($conn, $tenantA, $sessionA, $tz);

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
    $canonicalRollA1 = "CANON-A1-{$suffix}";
    $stmt = $conn->prepare("UPDATE student_admissions SET roll_number = ? WHERE institution_id = ? AND student_id = ? AND academic_session_id = ?");
    $stmt->bind_param('siii', $canonicalRollA1, $tenantA, $studentA1, $sessionA);
    $stmt->execute();
    $stmt->close();
    $resCanonical = $invoiceServiceA->searchStudents($canonicalRollA1);
    invoice_test_assert(
        count($resCanonical) === 1
        && (int)$resCanonical[0]['id'] === $studentA1
        && ($resCanonical[0]['roll_number'] ?? '') === $canonicalRollA1,
        "searchStudents finds and returns the lifecycle-authoritative admission roll number"
    );
    $conn->query("UPDATE student_admissions SET status = 'pending_confirmation' WHERE institution_id = {$tenantA} AND student_id = {$studentA1} AND academic_session_id = {$sessionA}");
    $resUnconfirmed = $invoiceServiceA->searchStudents($canonicalRollA1);
    invoice_test_assert(
        count($resUnconfirmed) === 1 && (int)$resUnconfirmed[0]['id'] === $studentA1,
        "searchStudents includes students whose admission is awaiting confirmation"
    );
    $conn->query("UPDATE student_admissions SET status = 'active' WHERE institution_id = {$tenantA} AND student_id = {$studentA1} AND academic_session_id = {$sessionA}");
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

    $pastDueDate = date('Y-m-d', strtotime('-1 day'));
    $pastCreate = $invoiceServiceA->createInvoice($studentA1, 'DEV_TEST Past Package', 0.00, $pastDueDate, $planId, $adminUserId, $adminEmail, $instData);
    invoice_test_assert(($pastCreate['status'] ?? '') === 'error', 'createInvoice rejects a past due date');
    $duplicatePackage = $invoiceServiceA->createInvoice($studentA1, 'DEV_TEST Duplicate Package', 0.00, $dueDate, $planId, $adminUserId, $adminEmail, $instData);
    invoice_test_assert(($duplicatePackage['status'] ?? '') === 'error' && strpos((string)($duplicatePackage['message'] ?? ''), 'remaining contract amount') !== false, 'createInvoice rejects package billing beyond the student contract');
    $pastTransfer = $invoiceServiceA->createLifecycleTransferInvoice($studentA1, $sessionA, 'Shift Transfer Fee', 500.00, $adminUserId, $adminEmail, false, $pastDueDate);
    invoice_test_assert(($pastTransfer['status'] ?? '') === 'error', 'createLifecycleTransferInvoice rejects a past due date');
    $transferDueDate = date('Y-m-d', strtotime('+11 days'));
    $transferInvoice = $invoiceServiceA->createLifecycleTransferInvoice($studentA1, $sessionA, 'DEV_TEST Transfer Retry', 500.00, $adminUserId, $adminEmail, false, $transferDueDate);
    invoice_test_assert(($transferInvoice['status'] ?? '') === 'success', 'createLifecycleTransferInvoice creates the first transfer invoice');
    $invoiceIds[] = (int)($transferInvoice['invoice_id'] ?? 0);
    $duplicateTransfer = $invoiceServiceA->createLifecycleTransferInvoice($studentA1, $sessionA, 'DEV_TEST Transfer Retry', 500.00, $adminUserId, $adminEmail, false, $transferDueDate);
    invoice_test_assert(($duplicateTransfer['status'] ?? '') === 'error' && str_contains((string)($duplicateTransfer['message'] ?? ''), 'Duplicate Entry'), 'createLifecycleTransferInvoice safely rejects a repeated request');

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

    // Active catalogue policies are selectable terms, not automatic discounts.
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

    invoice_test_assert(abs((float)$actInvRow['total_amount'] - 10000.00) < 0.01, "Active catalogue policy is not applied without explicit contract selection (actual: {$actInvRow['total_amount']})");
    invoice_test_assert(abs((float)$actInvRow['discount_amount']) < 0.01, "Active catalogue policy leaves the invoice header discount at zero (actual: {$actInvRow['discount_amount']})");
    invoice_test_assert(($actInvRow['discount_reason'] ?? null) === null, "Active catalogue policy does not create an implicit discount reason");

    $stmt = $conn->prepare("SELECT fee_head_title, amount, discount_amount FROM fee_invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC");
    $stmt->bind_param('i', $actInvId);
    $stmt->execute();
    $actItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    invoice_test_assert(count($actItems) === 2, "Active policy invoice has 2 line items");
    invoice_test_assert(abs((float)$actItems[0]['amount'] - 8000.00) < 0.01, "Item 1 gross amount is 8000.00");
    invoice_test_assert(abs((float)$actItems[0]['discount_amount']) < 0.01, "Item 1 has no implicit discount (actual: {$actItems[0]['discount_amount']})");
    invoice_test_assert(abs((float)$actItems[1]['amount'] - 2000.00) < 0.01, "Item 2 gross amount is 2000.00");
    invoice_test_assert(abs((float)$actItems[1]['discount_amount']) < 0.01, "Item 2 has no implicit discount (actual: {$actItems[1]['discount_amount']})");
    $actItemDiscSum = array_sum(array_column($actItems, 'discount_amount'));
    invoice_test_assert(abs($actItemDiscSum) < 0.01, "Item discounts remain zero without an explicitly selected contract policy");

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
    invoice_test_assert(($inactiveBulk['status'] ?? '') === 'error' && strpos($inactiveBulk['message'] ?? '', 'assigned student contracts') !== false, 'bulkGenerateInvoices rejects direct package rebilling');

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

    // 3. A second selective charge cannot exceed the already fully invoiced contract.
    $singleItemDueDate = date('Y-m-d', strtotime('+11 days'));
    $singleItemRes = $invoiceServiceA->createInvoice($studentA1, 'Client Untrusted Title', 999.00, $singleItemDueDate, $planId, $adminUserId, $adminEmail, $instData, null, false, [$tuitionItemId]);
    invoice_test_assert(
        ($singleItemRes['status'] ?? '') === 'error'
        && strpos((string)($singleItemRes['message'] ?? ''), 'remaining contract amount') !== false,
        'createInvoice blocks a selective item charge after the contract is fully invoiced'
    );

    // 4. Invalid item ID in selectedPlanItemIds returns clean error
    $invalidItemRes = $invoiceServiceA->createInvoice($studentA1, 'Invalid Item Test', 0.0, $dueDate, $planId, $adminUserId, $adminEmail, $instData, null, false, [$tuitionItemId, 999999]);
    invoice_test_assert(($invalidItemRes['status'] ?? '') === 'error' && strpos($invalidItemRes['message'] ?? '', 'invalid or not applicable') !== false, 'createInvoice rejects non-existent or foreign fee plan item ID');

    // 5. Direct 2nd Year follows the same contract cap as Regular admission.
    $directSameFeeDue = date('Y-m-d', strtotime($dueDate . ' +1 day'));
    $directEntryRes = $invoiceServiceA->createInvoice($studentA2, 'Direct Entry Same Fees', 0.0, $directSameFeeDue, $planId, $adminUserId, $adminEmail, $instData, null, false, [$tuitionItemId, $admissionItemId]);
    invoice_test_assert(
        ($directEntryRes['status'] ?? '') === 'error'
        && strpos((string)($directEntryRes['message'] ?? ''), 'remaining contract amount') !== false,
        'createInvoice blocks a second full fee package after the Direct 2nd Year contract is fully invoiced'
    );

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
    $standaloneDueDate = date('Y-m-d', strtotime('+19 days'));
    $standaloneRes = $invoiceServiceA->createInvoice($studentA1, 'DEV_TEST Standalone Library Charge', 375.00, $standaloneDueDate, null, $adminUserId, $adminEmail, $instData, null, false);
    invoice_test_assert(($standaloneRes['status'] ?? '') === 'success', 'Standalone student charge is created through the centralized invoice service');
    $invoiceIds[] = (int)($standaloneRes['invoice_id'] ?? 0);
    $standaloneId = (int)($standaloneRes['invoice_id'] ?? 0);
    $stmt = $conn->prepare("UPDATE fee_invoices SET due_date = ?, status = 'unpaid' WHERE id = ? AND institution_id = ?");
    $stmt->bind_param('sii', $pastDueDate, $standaloneId, $tenantA);
    $stmt->execute();
    $stmt->close();
    $synced = $feeServiceA->syncOverdueStatuses();
    invoice_test_assert($synced >= 1, 'syncOverdueStatuses classifies expired untouched invoices');
    $stmt = $conn->prepare('SELECT status, total_amount, paid_amount, due_date, consumer_number, token FROM fee_invoices WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $standaloneId, $tenantA);
    $stmt->execute();
    $syncedInvoice = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert(($syncedInvoice['status'] ?? '') === 'overdue', 'expired untouched invoice persists as overdue');
    invoice_test_assert(abs((float)$syncedInvoice['total_amount'] - 375.00) < 0.01 && abs((float)$syncedInvoice['paid_amount']) < 0.01, 'overdue synchronization does not change invoice money');

    $replacementDueDate = date('Y-m-d', strtotime('+25 days'));
    $reissueResult = $feeServiceA->reissueInvoiceVoucher($standaloneId, $replacementDueDate, 'DEV_TEST bank declined expired voucher', $adminUserId, $adminEmail);
    invoice_test_assert(($reissueResult['status'] ?? '') === 'success', 'reissueInvoiceVoucher creates a replacement through FeeService');
    $stmt = $conn->prepare('SELECT status, total_amount, paid_amount, due_date, consumer_number, token FROM fee_invoices WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $standaloneId, $tenantA);
    $stmt->execute();
    $reissuedInvoice = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert(($reissuedInvoice['status'] ?? '') === 'unpaid' && ($reissuedInvoice['due_date'] ?? '') === $replacementDueDate, 'replacement voucher activates the later due date');
    invoice_test_assert(abs((float)$reissuedInvoice['total_amount'] - 375.00) < 0.01 && abs((float)$reissuedInvoice['paid_amount']) < 0.01, 'voucher reissue preserves invoice money');
    invoice_test_assert(($reissuedInvoice['consumer_number'] ?? '') !== ($syncedInvoice['consumer_number'] ?? '') && ($reissuedInvoice['token'] ?? '') !== ($syncedInvoice['token'] ?? ''), 'voucher reissue rotates the bank reference and print token');
    $oldVoucherLookup = $invoiceServiceA->findInvoiceByRef((string)$syncedInvoice['consumer_number']);
    invoice_test_assert(($oldVoucherLookup['status'] ?? '') === 'error' && ($oldVoucherLookup['replacement_consumer_number'] ?? '') === ($reissuedInvoice['consumer_number'] ?? ''), 'superseded voucher reference points staff to the replacement');
    $oldTokenCount = (int)($conn->query("SELECT COUNT(*) AS c FROM fee_invoices WHERE token = '" . $conn->real_escape_string((string)$syncedInvoice['token']) . "'")->fetch_assoc()['c'] ?? 0);
    invoice_test_assert($oldTokenCount === 0, 'superseded print token is no longer active');
    $historyCount = (int)($conn->query("SELECT COUNT(*) AS c FROM fee_voucher_reissues WHERE invoice_id = {$standaloneId} AND institution_id = {$tenantA}")->fetch_assoc()['c'] ?? 0);
    invoice_test_assert($historyCount === 1, 'voucher reissue preserves one immutable history row');
    $tenantReissue = $invoiceServiceB->reissueInvoiceVoucher($standaloneId, date('Y-m-d', strtotime('+30 days')), 'DEV_TEST cross tenant reissue', $adminUserId, $adminEmail);
    invoice_test_assert(($tenantReissue['status'] ?? '') === 'error', 'voucher reissue fails closed across tenants');

    $statusSyncRes = $invoiceServiceA->createInvoice($studentA1, 'DEV_TEST Status Reconciliation', 500.00, $standaloneDueDate, null, $adminUserId, $adminEmail, $instData, null, false);
    invoice_test_assert(($statusSyncRes['status'] ?? '') === 'success', 'status-reconciliation fixture is created');
    $statusSyncId = (int)($statusSyncRes['invoice_id'] ?? 0);
    $invoiceIds[] = $statusSyncId;
    $conn->query("UPDATE fee_invoices SET paid_amount = 125.00, status = 'unpaid' WHERE id = {$statusSyncId} AND institution_id = {$tenantA}");
    $feeServiceA->syncOverdueStatuses();
    $statusSyncRow = $conn->query("SELECT total_amount, paid_amount, status FROM fee_invoices WHERE id = {$statusSyncId} AND institution_id = {$tenantA}")->fetch_assoc();
    invoice_test_assert(($statusSyncRow['status'] ?? '') === 'partial', 'status synchronization repairs a stale unpaid status from authoritative invoice amounts');
    invoice_test_assert(abs((float)($statusSyncRow['total_amount'] ?? 0) - 500.00) < 0.01 && abs((float)($statusSyncRow['paid_amount'] ?? 0) - 125.00) < 0.01, 'status synchronization repairs only status and preserves money');

    $conn->query("UPDATE fee_invoices SET paid_amount = total_amount, status = 'partial' WHERE id = {$statusSyncId} AND institution_id = {$tenantA}");
    $feeServiceA->syncOverdueStatuses();
    $paidStatus = $conn->query("SELECT status FROM fee_invoices WHERE id = {$statusSyncId} AND institution_id = {$tenantA}")->fetch_assoc()['status'] ?? '';
    invoice_test_assert($paidStatus === 'paid', 'status synchronization repairs a stale partial status when balance reaches zero');

    $conn->query("UPDATE fee_invoices SET total_amount = 0, paid_amount = 0, status = 'exempted' WHERE id = {$statusSyncId} AND institution_id = {$tenantA}");
    $feeServiceA->syncOverdueStatuses();
    $exemptStatus = $conn->query("SELECT status FROM fee_invoices WHERE id = {$statusSyncId} AND institution_id = {$tenantA}")->fetch_assoc()['status'] ?? '';
    invoice_test_assert($exemptStatus === 'exempted', 'status synchronization preserves the terminal exempted state');

    // Read paths must derive a partially-paid past-due invoice as overdue
    // without rewriting its persisted payment state.
    $partialRoll = "INV-PARTIAL-{$suffix}";
    $partialName = "Partial Overdue {$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, shift, status) VALUES (?, ?, ?, ?, ?, '1st Year', 'Morning', 'active')");
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $techIds[1], $partialRoll, $partialName);
    $stmt->execute();
    $partialStudentId = (int)$stmt->insert_id;
    $studentIds[] = $partialStudentId;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, admission_type, shift, status, admission_date) VALUES (?, ?, ?, ?, ?, ?, '1st Year', 'regular', 'Morning', 'active', CURDATE())");
    $stmt->bind_param('iisiii', $tenantA, $partialStudentId, $partialRoll, $sessionA, $deptIds[1], $techIds[1]);
    $stmt->execute();
    $stmt->close();
    $partialToken = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, token) VALUES (?, ?, ?, 'Partial Past Due', ?, 500.00, 125.00, 'partial', ?)");
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $partialStudentId, $pastDueDate, $partialToken);
    $stmt->execute();
    $partialInvoiceId = (int)$stmt->insert_id;
    $invoiceIds[] = $partialInvoiceId;
    $stmt->close();
    $partialOldRoll = "INV-EXCEL-{$suffix}";
    $stmt = $conn->prepare("UPDATE students SET old_roll_no = ? WHERE id = ? AND institution_id = ?");
    $stmt->bind_param('sii', $partialOldRoll, $partialStudentId, $tenantA);
    $stmt->execute();
    $stmt->close();
    $partialOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $partialRoll, 'f_status' => 'overdue', 'f_sess' => $sessionA], 1, 10);
    $partialGroup = $partialOverview['invoices'][0] ?? [];
    $partialChild = $partialGroup['invoice_children'][0] ?? [];
    $partialPersisted = $conn->query("SELECT status, total_amount, paid_amount FROM fee_invoices WHERE id = {$partialInvoiceId} AND institution_id = {$tenantA}")->fetch_assoc();
    invoice_test_assert((int)($partialOverview['total_records'] ?? 0) === 1 && ($partialGroup['status'] ?? '') === 'overdue' && ($partialChild['status'] ?? '') === 'overdue', 'Partially-paid past-due invoice appears in the Overdue filter');
    invoice_test_assert(($partialPersisted['status'] ?? '') === 'partial' && abs((float)$partialPersisted['total_amount'] - 500.00) < 0.01 && abs((float)$partialPersisted['paid_amount'] - 125.00) < 0.01, 'Invoice overview derives overdue state without mutating stored status or money');
    $legacyRollOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $partialOldRoll, 'f_status' => 'overdue', 'f_sess' => $sessionA], 1, 10);
    $legacyRollGroup = $legacyRollOverview['invoices'][0] ?? [];
    invoice_test_assert((int)($legacyRollOverview['total_records'] ?? 0) === 1 && ($legacyRollGroup['old_roll_no'] ?? '') === $partialOldRoll, 'Invoice search finds and displays the management workbook roll number');

    $invoiceServiceSource = file_get_contents(__DIR__ . '/../includes/FeeInvoiceService.php');
    invoice_test_assert($invoiceServiceSource !== false
        && !str_contains($invoiceServiceSource, "return ['status' => 'error', 'message' => 'Database error: ' . \$e->getMessage()];")
        && !str_contains($invoiceServiceSource, "return ['status' => 'error', 'message' => 'Bulk generation failed: ' . \$e->getMessage()];")
        && !str_contains($invoiceServiceSource, "return ['status' => 'error', 'message' => 'Failed to delete invoice: ' . \$e->getMessage()];")
        && !str_contains($invoiceServiceSource, "return ['status' => 'error', 'message' => 'Bulk deletion failed: ' . \$e->getMessage()];")
        && !str_contains($invoiceServiceSource, "return ['status' => 'error', 'message' => 'Bulk mark paid failed: ' . \$e->getMessage()];")
        && !str_contains($invoiceServiceSource, "return ['status' => 'error', 'message' => 'Failed to apply late fees: ' . \$e->getMessage()];"),
        'Unexpected invoice failures are logged server-side without exposing database details');
    invoice_test_assert($invoiceServiceSource !== false
        && !str_contains($invoiceServiceSource, "OR MAX(contract_status.contract_next_due) < CURDATE() THEN 'overdue'")
        && !str_contains($invoiceServiceSource, '$hasOverdue = $hasOverdue || ($nextDue !== null'),
        'Unbilled contract schedule dates do not masquerade as issued overdue invoices');
    $invoiceModalSource = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_modals.php');
    $previewControllerSource = file_get_contents(__DIR__ . '/../student_management/preview.php');
    invoice_test_assert($invoiceModalSource !== false
        && str_contains($invoiceModalSource, 'id="invoiceExportForm"')
        && str_contains($invoiceModalSource, 'target="_blank"')
        && str_contains($invoiceModalSource, 'name="export_record_type"')
        && str_contains($invoiceModalSource, '<option value="admission_tuition">Admission + Tuition</option>')
        && !str_contains($invoiceModalSource, 'id="invoiceExportRecordType" name="f_type"')
        && $previewControllerSource !== false
        && str_contains($previewControllerSource, "\$params['f_type'] = (string)\$params['export_record_type'];"),
        'Invoice export controls are namespaced and cannot mutate the main invoice-list URL or record filter');

    $cancelledHistoryRes = $invoiceServiceA->createInvoice($partialStudentId, 'DEV_TEST Cancelled History', 100.00, $dueDate, null, $adminUserId, $adminEmail, $instData, null, false);
    invoice_test_assert(($cancelledHistoryRes['status'] ?? '') === 'success', 'Cancelled-history fixture is created');
    $cancelledHistoryId = (int)($cancelledHistoryRes['invoice_id'] ?? 0);
    $invoiceIds[] = $cancelledHistoryId;
    $conn->query("UPDATE fee_invoices SET status = 'cancelled' WHERE id = {$cancelledHistoryId} AND institution_id = {$tenantA}");
    $normalHistoryOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $partialRoll, 'f_status' => 'all', 'f_sess' => $sessionA], 1, 10);
    $normalHistoryIds = array_map('intval', array_column($normalHistoryOverview['invoices'][0]['invoice_children'] ?? [], 'id'));
    invoice_test_assert(!in_array($cancelledHistoryId, $normalHistoryIds, true), 'Normal invoice overview excludes cancelled audit-history rows');
    $cancelledHistoryOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $partialRoll, 'f_status' => 'cancelled', 'f_sess' => $sessionA], 1, 10);
    $cancelledHistoryIds = array_map('intval', array_column($cancelledHistoryOverview['invoices'][0]['invoice_children'] ?? [], 'id'));
    invoice_test_assert(in_array($cancelledHistoryId, $cancelledHistoryIds, true), 'Cancelled filter retains access to cancelled audit-history rows');

    // Contract totals must obey the selected invoice session even when the
    // same student has another active package in a different session.
    $otherSessionName = "{$prefix}Cross_Session";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $tenantA, $otherSessionName, $otherSessionName);
    $stmt->execute();
    $otherSessionId = (int)$stmt->insert_id;
    $sessionIds[] = $otherSessionId;
    $stmt->close();
    $contractRoll = "INV-CONTRACT-{$suffix}";
    $contractName = "Contract Session {$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, shift, status) VALUES (?, ?, ?, ?, ?, '1st Year', 'Morning', 'active')");
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $techIds[1], $contractRoll, $contractName);
    $stmt->execute();
    $contractStudentId = (int)$stmt->insert_id;
    $studentIds[] = $contractStudentId;
    $stmt->close();
    $currentContractPlanId = 0;
    $currentContractAssignmentId = 0;
    foreach ([[$sessionA, 'Current Contract', 1000.00], [$otherSessionId, 'Other Contract', 9000.00]] as [$contractSession, $contractPlanName, $contractNet]) {
        $fullPlanName = "{$prefix}{$contractPlanName}";
        $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, plan_type, total_amount, is_active) VALUES (?, ?, ?, 'tuition', ?, 1)");
        $stmt->bind_param('iisd', $tenantA, $contractSession, $fullPlanName, $contractNet);
        $stmt->execute();
        $contractPlanId = (int)$stmt->insert_id;
        if ($contractSession === $sessionA) $currentContractPlanId = $contractPlanId;
        $planIds[] = $contractPlanId;
        $stmt->close();
        $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, student_id, fee_plan_id, billing_mode, status, contract_gross_amount, contract_discount_amount, contract_net_amount) VALUES (?, ?, ?, ?, 'annual', 'active', ?, 0.00, ?)");
        $stmt->bind_param('iiiidd', $tenantA, $contractSession, $contractStudentId, $contractPlanId, $contractNet, $contractNet);
        $stmt->execute();
        if ($contractSession === $sessionA) $currentContractAssignmentId = (int)$stmt->insert_id;
        $stmt->close();
    }
    $contractToken = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, token) VALUES (?, ?, ?, 'Session Standalone', ?, 100.00, 0.00, 'unpaid', ?)");
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $contractStudentId, $dueDate, $contractToken);
    $stmt->execute();
    $contractInvoiceId = (int)$stmt->insert_id;
    $invoiceIds[] = $contractInvoiceId;
    $stmt->close();
    $paidContractToken = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, title, due_date, total_amount, paid_amount, status, token) VALUES (?, ?, ?, ?, 'Legacy Package Payment', ?, 250.00, 250.00, 'paid', ?)");
    $stmt->bind_param('iiiiss', $tenantA, $sessionA, $contractStudentId, $currentContractPlanId, $dueDate, $paidContractToken);
    $stmt->execute();
    $paidContractInvoiceId = (int)$stmt->insert_id;
    $invoiceIds[] = $paidContractInvoiceId;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_assignment_id, fee_head_code, fee_head_title, category_type, amount, paid_amount, sort_order) VALUES (?, ?, ?, 'TUITION-LEGACY', 'Legacy package allocation', 'tuition_academic', 250.00, 250.00, 1)");
    $stmt->bind_param('iii', $tenantA, $paidContractInvoiceId, $currentContractAssignmentId);
    $stmt->execute();
    $stmt->close();
    $oldPlanName = "{$prefix}Replaced Contract";
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, plan_type, total_amount, is_active) VALUES (?, ?, ?, 'tuition', 400.00, 0)");
    $stmt->bind_param('iis', $tenantA, $sessionA, $oldPlanName);
    $stmt->execute();
    $oldPlanId = (int)$stmt->insert_id;
    $planIds[] = $oldPlanId;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, student_id, fee_plan_id, billing_mode, status, contract_gross_amount, contract_discount_amount, contract_net_amount) VALUES (?, ?, ?, ?, 'annual', 'replaced', 400.00, 0.00, 400.00)");
    $stmt->bind_param('iiii', $tenantA, $sessionA, $contractStudentId, $oldPlanId);
    $stmt->execute();
    $oldAssignmentId = (int)$stmt->insert_id;
    $stmt->close();
    $unlinkedLegacyToken = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, fee_assignment_id, title, due_date, total_amount, paid_amount, status, token) VALUES (?, ?, ?, ?, ?, '1st Year - Fee Package', ?, 400.00, 400.00, 'paid', ?)");
    $stmt->bind_param('iiiiiss', $tenantA, $sessionA, $contractStudentId, $oldPlanId, $oldAssignmentId, $dueDate, $unlinkedLegacyToken);
    $stmt->execute();
    $unlinkedLegacyInvoiceId = (int)$stmt->insert_id;
    $invoiceIds[] = $unlinkedLegacyInvoiceId;
    $stmt->close();
    $sessionOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $contractRoll, 'f_status' => 'all', 'f_sess' => $sessionA], 1, 10);
    $sessionGroup = $sessionOverview['invoices'][0] ?? [];
    invoice_test_assert(abs((float)($sessionGroup['ledger_sections']['package']['total_amount'] ?? 0) - 1000.00) < 0.01
        && abs((float)($sessionGroup['ledger_sections']['package']['gross_amount'] ?? 0) - 1000.00) < 0.01
        && abs((float)($sessionGroup['ledger_sections']['package']['issued_total_amount'] ?? 0) - 650.00) < 0.01
        && abs((float)($sessionGroup['ledger_sections']['package']['unbilled_amount'] ?? 0) - 350.00) < 0.01
        && abs((float)($sessionGroup['ledger_sections']['package']['paid_amount'] ?? 0) - 650.00) < 0.01
        && abs((float)($sessionGroup['ledger_sections']['package']['balance'] ?? 0) - 350.00) < 0.01,
        'Expandable package header separates the contract, issued vouchers, unbilled balance, and reconciled payments');
    invoice_test_assert(abs((float)($sessionGroup['total_amount'] ?? 0) - 1100.00) < 0.01, 'Parent total includes the active package contract and returned standalone charges');
    invoice_test_assert(abs((float)($sessionGroup['paid_amount'] ?? 0) - 650.00) < 0.01
        && abs((float)($sessionGroup['balance_amount'] ?? 0) - 450.00) < 0.01
        && ($sessionGroup['status'] ?? '') === 'partial',
        'Historical package receipts reduce the contract balance without inflating the account total');
    $previousSessionToken = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, token) VALUES (?, ?, ?, '1st Year - Admission & Tuition', ?, 500.00, 500.00, 'paid', ?)");
    $stmt->bind_param('iiiss', $tenantA, $sessionB, $contractStudentId, $dueDate, $previousSessionToken);
    $stmt->execute();
    $previousSessionInvoiceId = (int)$stmt->insert_id;
    $invoiceIds[] = $previousSessionInvoiceId;
    $stmt->close();
    $selectedSessionHistoryOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $contractRoll, 'f_status' => 'all', 'f_sess' => $sessionA], 1, 10);
    $selectedSessionHistoryGroup = $selectedSessionHistoryOverview['invoices'][0] ?? [];
    invoice_test_assert((int)($selectedSessionHistoryGroup['ledger_sections']['historical']['count'] ?? 0) === 1
        && abs((float)($selectedSessionHistoryGroup['ledger_sections']['historical']['paid_amount'] ?? 0) - 500.00) < 0.01,
        'Selected-session invoice rows retain the student previous-session history');
    $allSessionOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $contractRoll, 'f_status' => 'all', 'f_sess' => 'all'], 1, 10);
    $allSessionGroup = $allSessionOverview['invoices'][0] ?? [];
    invoice_test_assert(abs((float)($allSessionGroup['ledger_sections']['package']['paid_amount'] ?? 0) - 650.00) < 0.01,
        'A previous-session receipt does not silently pay the active contract');
    invoice_test_assert((int)($allSessionGroup['ledger_sections']['historical']['count'] ?? 0) === 1
        && abs((float)($allSessionGroup['ledger_sections']['historical']['paid_amount'] ?? 0) - 500.00) < 0.01,
        'All-session invoice view separates previous-session package history');
    $reconciledFormNo = "{$prefix}FORM-DUP";
    $reconciledFormToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO admission_form_vouchers (institution_id,session_id,student_id,voucher_no,token,candidate_name,amount,paid_amount,status,workflow_status,issue_date,due_date,is_historical,fee_verified,superseded_fee_invoice_id) VALUES (?,?,?,?,?, ?,500.00,500.00,'paid','converted',?,?,1,1,?)");
    $stmt->bind_param('iiisssssi', $tenantA, $sessionB, $contractStudentId, $reconciledFormNo, $reconciledFormToken, $contractName, $dueDate, $dueDate, $previousSessionInvoiceId);
    $stmt->execute();
    $stmt->close();
    $reconciledOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $contractRoll, 'f_status' => 'all', 'f_sess' => 'all'], 1, 10);
    $reconciledGroup = $reconciledOverview['invoices'][0] ?? [];
    invoice_test_assert((int)($reconciledGroup['ledger_sections']['historical']['count'] ?? 0) === 0,
        'An explicitly reconciled legacy invoice is hidden while its authoritative admission-form voucher remains available');
    $partialContractOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $contractRoll, 'f_status' => 'partial', 'f_sess' => $sessionA], 1, 10);
    invoice_test_assert((int)($partialContractOverview['total_records'] ?? 0) === 1,
        'Status filtering uses the same reconciled historical package payments as the visible account summary');
    $unpaidContractOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $contractRoll, 'f_status' => 'unpaid', 'f_sess' => $sessionA], 1, 10);
    $unpaidContractChildren = $unpaidContractOverview['invoices'][0]['invoice_children'] ?? [];
    invoice_test_assert((int)($unpaidContractOverview['total_records'] ?? 0) === 1
        && count($unpaidContractChildren) === 1
        && (int)($unpaidContractChildren[0]['id'] ?? 0) === $contractInvoiceId,
        'Unpaid filter includes an unpaid challan even when earlier package payments make the student account partial');
    invoice_test_assert(abs((float)($sessionGroup['account_contract_summary']['total_amount'] ?? 0) - 1000.00) < 0.01, 'Selected-session contract summary is exposed separately from filtered invoice totals');
    $portalAccountSummary = FeeInvoiceService::getStudentAccountSummary($conn, $contractStudentId, $tenantA, $sessionA);
    invoice_test_assert(
        abs((float)($portalAccountSummary['total_amount'] ?? 0) - 1100.00) < 0.01
        && abs((float)($portalAccountSummary['paid_amount'] ?? 0) - 650.00) < 0.01
        && abs((float)($portalAccountSummary['balance'] ?? 0) - 450.00) < 0.01,
        'Student portal account summary matches the session-scoped invoice management contract balance'
    );

    $cancelledExactGroup = $cancelledHistoryOverview['invoices'][0] ?? [];
    $cancelledExactChildren = $cancelledExactGroup['invoice_children'] ?? [];
    invoice_test_assert(($cancelledExactGroup['status'] ?? '') === 'cancelled', 'Cancelled filter parent retains the filtered terminal status');
    invoice_test_assert(count($cancelledExactChildren) === 1
        && abs((float)($cancelledExactGroup['total_amount'] ?? 0)) < 0.01
        && abs((float)($cancelledExactGroup['paid_amount'] ?? 0)) < 0.01
        && abs((float)($cancelledExactGroup['balance_amount'] ?? 0)) < 0.01,
        'Cancelled filter parent totals exactly match its terminal child contribution');

    $deleteOverdue = $invoiceServiceA->deleteInvoice($standaloneId, $adminUserId, $adminEmail);
    invoice_test_assert(($deleteOverdue['status'] ?? '') === 'error', 'expired invoices cannot be deleted and regenerated');
    $legacyPackageRes = $invoiceServiceA->createInvoice($studentA1, '1st Year - Outstanding Package Balance', 625.00, $standaloneDueDate, null, $adminUserId, $adminEmail, $instData, null, false);
    invoice_test_assert(($legacyPackageRes['status'] ?? '') === 'success', 'Legacy package invoice fixture is created through the centralized invoice service');
    $invoiceIds[] = (int)($legacyPackageRes['invoice_id'] ?? 0);

    $overview = $invoiceServiceA->getInvoicesOverview(['f_status' => 'all'], 1, 10);
    invoice_test_assert(isset($overview['invoices']) && count($overview['invoices']) >= 2, "getInvoicesOverview returns invoices array");
    invoice_test_assert(isset($overview['fee_plans']) && count($overview['fee_plans']) >= 1, "getInvoicesOverview includes fee plans");
    $studentA1Groups = array_values(array_filter($overview['invoices'], fn(array $row): bool => (int)($row['student_id'] ?? 0) === $studentA1));
    $studentA1Group = $studentA1Groups[0] ?? [];
    invoice_test_assert(!empty($studentA1Group['issue_date']), 'Invoice parent row exposes its latest issue date');
    invoice_test_assert(!empty(($studentA1Group['invoice_children'][0] ?? [])['issue_date']), 'Invoice child rows expose their exact issue date');
    invoice_test_assert(!empty($studentA1Group['ledger_sections']['package']['count']), 'Student ledger exposes package invoices as a separate section');
    invoice_test_assert(!empty($studentA1Group['ledger_sections']['standalone']['count']), 'Student ledger exposes standalone charges as a separate section');
    $legacyPackageChild = current(array_filter($studentA1Group['invoice_children'] ?? [], fn(array $row): bool => (int)($row['id'] ?? 0) === (int)($legacyPackageRes['invoice_id'] ?? 0)));
    invoice_test_assert(($legacyPackageChild['ledger_section'] ?? '') === 'package', 'Historical package titles remain in the package ledger even without fee_plan_id');
    $sectionTotal = (float)$studentA1Group['ledger_sections']['package']['total_amount'] + (float)$studentA1Group['ledger_sections']['standalone']['total_amount'];
    $studentA1Contract = $studentA1Group['account_contract_summary'] ?? null;
    $expectedStudentA1Total = $studentA1Contract
        ? (float)$studentA1Contract['total_amount'] + (float)$studentA1Group['ledger_sections']['standalone']['total_amount']
        : $sectionTotal;
    invoice_test_assert(abs($expectedStudentA1Total - (float)$studentA1Group['total_amount']) < 0.01, 'Parent total reconciles the active package contract with standalone charges');

    $overviewFaçade = $feeServiceA->getInvoicesOverview(['f_status' => 'all'], 1, 10);
    invoice_test_assert(count($overviewFaçade['invoices']) === count($overview['invoices']), "FeeService façade getInvoicesOverview parity");

    $lastPageOverview = $invoiceServiceA->getInvoicesOverview(['f_status' => 'all'], 999999, 10);
    invoice_test_assert(
        (int)$lastPageOverview['page'] === (int)$lastPageOverview['total_pages']
        && (int)$lastPageOverview['offset'] === max(0, ((int)$lastPageOverview['total_pages'] - 1) * 10)
        && !empty($lastPageOverview['invoices']),
        'Out-of-range invoice pages clamp to the populated last page'
    );
    $invoiceControllerSource = file_get_contents(__DIR__ . '/../student_management/fee_invoices.php');
    invoice_test_assert(
        str_contains($invoiceControllerSource, '$page = min($requestedPage, $total_pages);')
        && str_contains($invoiceControllerSource, 'if ($globalOffset >= $invoiceRecordCount)')
        && str_contains($invoiceControllerSource, '$active_session_id > 0 ? $active_session_id')
        && str_contains($invoiceControllerSource, '$offset = $globalOffset;'),
        'Combined pagination keeps one page, offset, and active-session scope for invoices and admission vouchers'
    );
    $invoiceClientSource = file_get_contents(__DIR__ . '/../student_management/assets/js/fee_invoices.js');
    invoice_test_assert(
        str_contains($invoiceControllerSource, '$isListFragment = $isAjax')
        && str_contains($invoiceControllerSource, 'fragment')
        && str_contains($invoiceControllerSource, 'id="invoice-list-fragment"')
        && str_contains($invoiceControllerSource, 'if (!$isListFragment):')
        && str_contains($invoiceClientSource, 'fragment=invoice-list')
        && str_contains($invoiceClientSource, 'currentFragment.replaceWith(nextFragment)'),
        'Invoice filtering replaces only the list fragment while the modal and asset shell remains mounted once'
    );

    $countA = $invoiceServiceA->getBulkStudentCount('1st Year', $deptIds[1], $techIds[1]);
    invoice_test_assert($countA === 3, "getBulkStudentCount counts all 3 scoped students for 1st Year Tech 1");
    $countFaçade = $feeServiceA->getBulkStudentCount('1st Year', $deptIds[1], $techIds[1]);
    invoice_test_assert($countFaçade === 3, "FeeService façade getBulkStudentCount returns 3");
    $countB = $invoiceServiceB->getBulkStudentCount('1st Year', $deptIds[1], $techIds[1]);
    invoice_test_assert($countB === 0, "Tenant B getBulkStudentCount returns 0 (tenant isolation)");

    $invalidBulk = $invoiceServiceA->bulkGenerateInvoices('invalid', $planId, null, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate, $adminUserId, $adminEmail, $instData, null);
    invoice_test_assert(($invalidBulk['status'] ?? '') === 'error', 'bulkGenerateInvoices rejects an invalid billing mode');
    $pastBulk = $invoiceServiceA->bulkGenerateInvoices('plan', $planId, null, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $pastDueDate, $adminUserId, $adminEmail, $instData, null);
    invoice_test_assert(($pastBulk['status'] ?? '') === 'error', 'bulkGenerateInvoices rejects a past due date');
    $packageBulk = $invoiceServiceA->bulkGenerateInvoices('plan', $planId, null, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate, $adminUserId, $adminEmail, $instData, null);
    invoice_test_assert(($packageBulk['status'] ?? '') === 'error' && str_contains((string)($packageBulk['message'] ?? ''), 'assigned student contracts'), 'bulkGenerateInvoices refuses package totals outside student contracts');
    $autoBulk = $invoiceServiceA->bulkGenerateInvoices('auto', null, null, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate, $adminUserId, $adminEmail, $instData, null);
    invoice_test_assert(($autoBulk['status'] ?? '') === 'error' && str_contains((string)($autoBulk['message'] ?? ''), 'disabled'), 'bulkGenerateInvoices refuses unsafe automatic package rebilling');

    $bulkTitle = $prefix . 'Fixed_Charge';
    $bulkHeadCode = $prefix . 'FIXED';
    $stmt = $conn->prepare("INSERT INTO fee_heads (institution_id, head_code, title, category_type, default_amount, is_active) VALUES (?, ?, ?, 'other_auxiliary', 1250.00, 1)");
    $stmt->bind_param('iss', $tenantA, $bulkHeadCode, $bulkTitle);
    $stmt->execute();
    $bulkHeadId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_structures (institution_id, fee_head_id, title, amount, frequency, class_name, department_id, technology_id, category, description, is_active) VALUES (?, ?, ?, 1250.00, 'one-time', 'Bulk Year', ?, ?, 'other', 'DEV_TEST fixed bulk charge', 1)");
    $stmt->bind_param('iisii', $tenantA, $bulkHeadId, $bulkTitle, $deptIds[1], $techIds[1]);
    $stmt->execute();
    $bulkStructureId = (int)$stmt->insert_id;
    $stmt->close();

    $scopedBulkCount = $invoiceServiceA->getBulkStudentCount('Bulk Year', $deptIds[1], $techIds[1], $bulkStructureId, $dueDate);
    invoice_test_assert($scopedBulkCount === 1, 'One-off bulk preview count respects the template and target scope');
    $bulkPreview = $invoiceServiceA->getBulkOneOffRunPreview($bulkStructureId, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate);
    invoice_test_assert(($bulkPreview['status'] ?? '') === 'success' && (int)($bulkPreview['count'] ?? 0) === 1, 'One-off bulk preview returns the exact auditable candidate set');
    $bulkCsv = $invoiceServiceA->buildBulkOneOffPreviewCsv($bulkStructureId, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate, (string)($bulkPreview['preview_key'] ?? ''), 'Tenant A');
    invoice_test_assert(($bulkCsv['status'] ?? '') === 'success' && str_contains((string)($bulkCsv['content'] ?? ''), $rollA3), 'One-off preview CSV contains the reviewed student and roll number');
    $staleBulk = $invoiceServiceA->bulkGenerateInvoices('fixed', null, $bulkStructureId, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate, $adminUserId, $adminEmail, $instData, null, str_repeat('0', 64));
    invoice_test_assert(($staleBulk['status'] ?? '') === 'error', 'One-off issuance rejects a stale preview fingerprint');
    $emptyBulkSelection = $invoiceServiceA->bulkGenerateInvoices('fixed', null, $bulkStructureId, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate, $adminUserId, $adminEmail, $instData, null, (string)($bulkPreview['preview_key'] ?? ''), false, false, []);
    invoice_test_assert(($emptyBulkSelection['status'] ?? '') === 'error', 'One-off issuance requires at least one explicitly selected student');
    $selectedBulkStudentId = (int)($bulkPreview['rows'][0]['student_id'] ?? 0);
    $bulkRes = $invoiceServiceA->bulkGenerateInvoices('fixed', null, $bulkStructureId, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate, $adminUserId, $adminEmail, $instData, null, (string)($bulkPreview['preview_key'] ?? ''), false, false, [$selectedBulkStudentId]);
    invoice_test_assert(($bulkRes['status'] ?? '') === 'success' && (int)($bulkRes['count'] ?? 0) === 1, 'bulkGenerateInvoices creates exactly one scoped standalone charge: ' . (string)($bulkRes['message'] ?? 'no message'));
    $postIssueBulkCount = $invoiceServiceA->getBulkStudentCount('Bulk Year', $deptIds[1], $techIds[1], $bulkStructureId, $dueDate);
    invoice_test_assert($postIssueBulkCount === 0, 'One-off bulk preview count excludes duplicate student/title/due-date invoices');
    $retryPreview = $invoiceServiceA->getBulkOneOffRunPreview($bulkStructureId, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate);
    $bulkRetry = $invoiceServiceA->bulkGenerateInvoices('fixed', null, $bulkStructureId, 0.0, 'Bulk Year', $deptIds[1], $techIds[1], $dueDate, $adminUserId, $adminEmail, $instData, null, (string)($retryPreview['preview_key'] ?? ''));
    invoice_test_assert(($bulkRetry['status'] ?? '') === 'success' && (int)($bulkRetry['count'] ?? -1) === 0, 'bulkGenerateInvoices is idempotent when the same standalone batch is retried: ' . (string)($bulkRetry['message'] ?? 'no message'));
    $stmt = $conn->prepare("SELECT id, consumer_number, total_amount, fee_plan_id FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND title = ? AND due_date = ?");
    $stmt->bind_param('iiss', $tenantA, $studentA3, $bulkTitle, $dueDate);
    $stmt->execute();
    $bulkInvRow = $stmt->get_result()->fetch_assoc() ?: [];
    $bulkInvId = (int)($bulkInvRow['id'] ?? 0);
    $stmt->close();
    $invoiceIds[] = $bulkInvId;
    invoice_test_assert($bulkInvId > 0, 'Bulk-generated standalone charge is persisted for the intended student');
    invoice_test_assert(($bulkInvRow['consumer_number'] ?? '') === $rollA3 . '_1', 'Bulk-generated standalone charge uses a roll-based voucher number');
    invoice_test_assert(abs((float)($bulkInvRow['total_amount'] ?? 0) - 1250.00) < 0.01 && empty($bulkInvRow['fee_plan_id']), 'Bulk standalone charge uses the server-side fee structure amount and no package identity');

    $secureTitle = $prefix . 'Secure_Template';
    $stmt = $conn->prepare("INSERT INTO fee_structures (institution_id, fee_head_id, title, amount, frequency, category, description, is_active) VALUES (?, ?, ?, 777.00, 'one-time', 'other', 'DEV_TEST secure template', 1)");
    $stmt->bind_param('iis', $tenantA, $bulkHeadId, $secureTitle);
    $stmt->execute();
    $secureStructureId = (int)$stmt->insert_id;
    $stmt->close();
    $secureDueDate = date('Y-m-d', strtotime('+12 days'));
    $secureInvoice = $invoiceServiceA->createInvoice($studentA1, 'UNTRUSTED TITLE', 1.00, $secureDueDate, null, $adminUserId, $adminEmail, $instData, null, false, null, null, 0.0, null, null, $secureStructureId);
    $secureInvoiceId = (int)($secureInvoice['invoice_id'] ?? 0);
    $invoiceIds[] = $secureInvoiceId;
    invoice_test_assert(($secureInvoice['status'] ?? '') === 'success', 'Single one-off invoice accepts a valid tenant template');
    $stmt = $conn->prepare('SELECT i.title, i.total_amount, fii.fee_head_id, fii.fee_head_code FROM fee_invoices i JOIN fee_invoice_items fii ON fii.invoice_id = i.id AND fii.institution_id = i.institution_id WHERE i.id = ? AND i.institution_id = ?');
    $stmt->bind_param('ii', $secureInvoiceId, $tenantA);
    $stmt->execute();
    $secureRow = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    invoice_test_assert(($secureRow['title'] ?? '') === $secureTitle && abs((float)($secureRow['total_amount'] ?? 0) - 777.00) < 0.01, 'Single one-off invoice derives title and amount server-side from the template');
    invoice_test_assert((int)($secureRow['fee_head_id'] ?? 0) === $bulkHeadId && ($secureRow['fee_head_code'] ?? '') === $bulkHeadCode, 'Single one-off invoice persists the canonical fee-head identity');
    $foreignTemplate = $invoiceServiceB->createInvoice($studentB1, 'UNTRUSTED', 1.00, $secureDueDate, null, $adminUserId, $adminEmail, $instData, null, false, null, null, 0.0, null, null, $secureStructureId);
    invoice_test_assert(($foreignTemplate['status'] ?? '') === 'error', 'Single one-off invoice rejects a template from another tenant');

    $headExport = $invoiceServiceA->getInvoicesForExport(['f_sess' => $sessionA, 'f_type' => 'student_invoices', 'f_status' => 'all', 'fee_head_id' => $bulkHeadId], 100);
    invoice_test_assert(count($headExport) >= 2, 'Fee-head export filter returns matching individual and bulk invoices');
    $headExportValid = true;
    foreach ($headExport as $exportRow) {
        $exportInvoiceId = (int)($exportRow['id'] ?? 0);
        $stmt = $conn->prepare('SELECT 1 FROM fee_invoice_items WHERE institution_id = ? AND invoice_id = ? AND fee_head_id = ? LIMIT 1');
        $stmt->bind_param('iii', $tenantA, $exportInvoiceId, $bulkHeadId);
        $stmt->execute();
        $headExportValid = $headExportValid && $stmt->get_result()->num_rows === 1;
        $stmt->close();
    }
    invoice_test_assert($headExportValid, 'Fee-head export filter does not leak invoices from other heads');

    $admissionTuitionExport = $invoiceServiceA->getInvoicesForExport(['f_sess' => $sessionA, 'f_type' => 'student_invoices', 'f_status' => 'all', 'fee_head_id' => 'admission_tuition'], 100);
    $admissionTuitionExportValid = !empty($admissionTuitionExport);
    foreach ($admissionTuitionExport as $exportRow) {
        $exportInvoiceId = (int)($exportRow['id'] ?? 0);
        $stmt = $conn->prepare("SELECT 1 FROM fee_invoice_items fii LEFT JOIN fee_heads fh ON fh.id = fii.fee_head_id AND fh.institution_id = fii.institution_id WHERE fii.institution_id = ? AND fii.invoice_id = ? AND COALESCE(NULLIF(fii.fee_head_code, ''), fh.head_code) = 'TUT-Y1-INS1' LIMIT 1");
        $stmt->bind_param('ii', $tenantA, $exportInvoiceId);
        $stmt->execute();
        $admissionTuitionExportValid = $admissionTuitionExportValid && $stmt->get_result()->num_rows === 1;
        $stmt->close();
    }
    invoice_test_assert($admissionTuitionExportValid, 'Admission + Tuition export filter returns only matching invoices');
    invoice_test_assert($invoiceServiceA->getInvoicesForExport(['fee_head_id' => 'unknown_group'], 100) === [], 'Unknown composite fee-head filters fail closed');

    // 4.7 Test bulkGetTokens
    echo "\n--- 4.7 bulkGetTokens ---\n";
    $tokens = $invoiceServiceA->bulkGetTokens([$inv1Id, $inv2Id]);
    invoice_test_assert(count($tokens['tokens'] ?? []) === 2, "bulkGetTokens retrieved 2 tokens");
    $tokensFaçade = $feeServiceA->bulkGetTokens([$inv1Id, $inv2Id]);
    invoice_test_assert($tokensFaçade === $tokens, "FeeService façade bulkGetTokens returns identical token map");
    $mixedTokenBatch = $invoiceServiceA->bulkGetTokens([$inv1Id, 2147483647]);
    invoice_test_assert(($mixedTokenBatch['status'] ?? '') === 'error' && empty($mixedTokenBatch['tokens']), 'bulkGetTokens rejects the entire batch when one invoice is missing');
    $foreignToken = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, token) VALUES (?, ?, ?, 'Foreign Token Guard', ?, 100.00, 0.00, 'unpaid', ?)");
    $stmt->bind_param('iiiss', $tenantB, $sessionB, $studentB1, $dueDate, $foreignToken);
    $stmt->execute();
    $foreignInvoiceId = (int)$stmt->insert_id;
    $invoiceIds[] = $foreignInvoiceId;
    $stmt->close();
    $foreignTokenBatch = $invoiceServiceA->bulkGetTokens([$inv1Id, $foreignInvoiceId]);
    invoice_test_assert(($foreignTokenBatch['status'] ?? '') === 'error' && empty($foreignTokenBatch['tokens']), 'bulkGetTokens rejects the entire batch when one invoice belongs to another tenant');

    $bulkReissueOne = $invoiceServiceA->createInvoice($studentA1, 'DEV_TEST Bulk Reissue One', 700.00, date('Y-m-d', strtotime('+8 days')), null, $adminUserId, $adminEmail, $instData);
    $bulkReissueTwo = $invoiceServiceA->createInvoice($studentA1, 'DEV_TEST Bulk Reissue Two', 800.00, date('Y-m-d', strtotime('+9 days')), null, $adminUserId, $adminEmail, $instData);
    $bulkReissueIds = [(int)($bulkReissueOne['invoice_id'] ?? 0), (int)($bulkReissueTwo['invoice_id'] ?? 0)];
    $invoiceIds = array_merge($invoiceIds, $bulkReissueIds);
    invoice_test_assert(min($bulkReissueIds) > 0, 'Created two invoices for atomic bulk voucher reissue');
    $beforeBulkReissue = [];
    foreach ($bulkReissueIds as $bulkReissueId) {
        $beforeBulkReissue[$bulkReissueId] = $conn->query("SELECT consumer_number, token, due_date, total_amount, paid_amount FROM fee_invoices WHERE id = {$bulkReissueId}")->fetch_assoc();
    }
    $rejectedMixedReissue = $feeServiceA->bulkReissueInvoiceVouchers([$bulkReissueIds[0], $foreignInvoiceId], date('Y-m-d', strtotime('+30 days')), 'DEV_TEST mixed tenant batch', $adminUserId, $adminEmail);
    $unchangedAfterReject = $conn->query("SELECT consumer_number FROM fee_invoices WHERE id = {$bulkReissueIds[0]}")->fetch_assoc();
    invoice_test_assert(($rejectedMixedReissue['status'] ?? '') === 'error' && ($unchangedAfterReject['consumer_number'] ?? '') === ($beforeBulkReissue[$bulkReissueIds[0]]['consumer_number'] ?? ''), 'Bulk voucher reissue rejects a cross-tenant batch with zero mutation');
    $bulkReplacementDate = date('Y-m-d', strtotime('+30 days'));
    $bulkReissueResult = $feeServiceA->bulkReissueInvoiceVouchers($bulkReissueIds, $bulkReplacementDate, 'DEV_TEST approved batch extension', $adminUserId, $adminEmail);
    invoice_test_assert(($bulkReissueResult['status'] ?? '') === 'success' && (int)($bulkReissueResult['count'] ?? 0) === 2 && count($bulkReissueResult['tokens'] ?? []) === 2, 'Bulk voucher reissue atomically creates both replacements');
    $bulkReissueValid = true;
    foreach ($bulkReissueIds as $bulkReissueId) {
        $after = $conn->query("SELECT consumer_number, token, due_date, total_amount, paid_amount FROM fee_invoices WHERE id = {$bulkReissueId}")->fetch_assoc();
        $before = $beforeBulkReissue[$bulkReissueId];
        $bulkReissueValid = $bulkReissueValid
            && ($after['consumer_number'] ?? '') !== ($before['consumer_number'] ?? '')
            && ($after['token'] ?? '') !== ($before['token'] ?? '')
            && ($after['due_date'] ?? '') === $bulkReplacementDate
            && (float)$after['total_amount'] === (float)$before['total_amount']
            && (float)$after['paid_amount'] === (float)$before['paid_amount'];
    }
    invoice_test_assert($bulkReissueValid, 'Bulk voucher reissue rotates identities while preserving every invoice balance');
    $bulkHistoryCount = (int)($conn->query("SELECT COUNT(*) AS c FROM fee_voucher_reissues WHERE invoice_id IN (" . implode(',', $bulkReissueIds) . ")")->fetch_assoc()['c'] ?? 0);
    invoice_test_assert($bulkHistoryCount === 2, 'Bulk voucher reissue preserves one history row per selected invoice');

    $oversizedBatch = range(1, 201);
    $oversizedStateBefore = (int)$conn->query("SELECT COUNT(*) AS total FROM fee_invoices WHERE institution_id = {$tenantA}")->fetch_assoc()['total'];
    $oversizedDelete = $invoiceServiceA->bulkDeleteInvoices($oversizedBatch, $adminUserId, $adminEmail);
    $oversizedPaid = $invoiceServiceA->bulkMarkPaid($oversizedBatch, $adminUserId, $adminEmail, $instData);
    $oversizedTokens = $invoiceServiceA->bulkGetTokens($oversizedBatch);
    $oversizedReissue = $invoiceServiceA->bulkReissueInvoiceVouchers($oversizedBatch, date('Y-m-d', strtotime('+40 days')), 'DEV_TEST oversized batch', $adminUserId, $adminEmail);
    $oversizedStateAfter = (int)$conn->query("SELECT COUNT(*) AS total FROM fee_invoices WHERE institution_id = {$tenantA}")->fetch_assoc()['total'];
    invoice_test_assert(($oversizedDelete['status'] ?? '') === 'error' && str_contains((string)($oversizedDelete['message'] ?? ''), '200'), 'bulkDeleteInvoices rejects maximum-plus-one before SQL mutation');
    invoice_test_assert(($oversizedPaid['status'] ?? '') === 'error' && str_contains((string)($oversizedPaid['message'] ?? ''), '200'), 'bulkMarkPaid rejects maximum-plus-one before SQL mutation');
    invoice_test_assert(($oversizedTokens['status'] ?? '') === 'error' && str_contains((string)($oversizedTokens['message'] ?? ''), '200'), 'bulkGetTokens rejects maximum-plus-one before placeholder allocation');
    invoice_test_assert(($oversizedReissue['status'] ?? '') === 'error' && str_contains((string)($oversizedReissue['message'] ?? ''), '200'), 'bulkReissueInvoiceVouchers rejects maximum-plus-one before SQL mutation');
    invoice_test_assert($oversizedStateAfter === $oversizedStateBefore, 'Oversized bulk requests cause zero invoice mutation');
    $invoiceUiSource = file_get_contents(__DIR__ . '/../student_management/assets/js/fee_invoices.js');
    invoice_test_assert($invoiceUiSource !== false && str_contains($invoiceUiSource, 'MAX_BULK_INVOICE_ACTIONS = 200'), 'Invoice UI mirrors the documented 200-record bulk action ceiling');
    $invoiceUiIifePosition = (int)strpos($invoiceUiSource, '(function(fm)');
    $bulkLimitPosition = (int)strpos($invoiceUiSource, 'const MAX_BULK_INVOICE_ACTIONS = 200');
    invoice_test_assert($invoiceUiIifePosition > 0 && $bulkLimitPosition > $invoiceUiIifePosition, 'Invoice bulk limit is scoped inside the reload-safe SPA module');
    $searchEnhancerSource = file_get_contents(__DIR__ . '/../student_management/assets/js/search-box-enhancer.js');
    invoice_test_assert($searchEnhancerSource !== false
        && str_contains($searchEnhancerSource, "typeof window.searchInvoices === 'function'")
        && str_contains($searchEnhancerSource, 'window.searchInvoices(null, 1);'),
        'Invoice search clear resets the server-side filter and URL on page one');

    invoice_test_assert(($invoiceServiceB->resendInvoiceEmail($inv1Id, $instData, $adminUserId, $adminEmail)['status'] ?? '') === 'error', 'resendInvoiceEmail fails closed across tenants');
    invoice_test_assert(($invoiceServiceB->resendInvoiceSMS($inv1Id, $instData, null, $adminUserId, $adminEmail)['status'] ?? '') === 'error', 'resendInvoiceSMS fails closed across tenants');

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
    $duplicatePlain = $invoiceServiceA->createInvoice($studentA1, 'Regular Undiscounted Invoice', 5000.00, $dueDate, null, $adminUserId, $adminEmail, $instData);
    invoice_test_assert(($duplicatePlain['status'] ?? '') === 'error' && str_contains((string)($duplicatePlain['message'] ?? ''), 'Duplicate Entry'), 'createInvoice safely rejects a repeated standalone invoice request');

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
    $pastSplit = $invoiceServiceA->splitInvoice($plainInvId, 2, [$pastDueDate, $dueDate], $adminEmail);
    invoice_test_assert(($pastSplit['status'] ?? '') === 'error', 'splitInvoice rejects past installment due dates');

    // 4.9 Test splitInvoice (Installments)
    echo "\n--- 4.9 splitInvoice (Installments) ---\n";
    // Split inv2 (total 10000.00, discount 0.00) into 3 installments
    $dueDates = [
        date('Y-m-d', strtotime('+30 days')),
        date('Y-m-d', strtotime('+60 days')),
        date('Y-m-d', strtotime('+90 days'))
    ];
    $splitStateBeforeInvalidDates = $conn->query("SELECT title, due_date, installment_group_id FROM fee_invoices WHERE id = {$inv2Id} AND institution_id = {$tenantA}")->fetch_assoc();
    $duplicateSplitDates = $invoiceServiceA->splitInvoice($inv2Id, 3, [$dueDates[0], $dueDates[0], $dueDates[2]], $adminEmail);
    $descendingSplitDates = $invoiceServiceA->splitInvoice($inv2Id, 3, [$dueDates[1], $dueDates[0], $dueDates[2]], $adminEmail);
    $splitStateAfterInvalidDates = $conn->query("SELECT title, due_date, installment_group_id FROM fee_invoices WHERE id = {$inv2Id} AND institution_id = {$tenantA}")->fetch_assoc();
    invoice_test_assert(($duplicateSplitDates['status'] ?? '') === 'error' && str_contains((string)($duplicateSplitDates['message'] ?? ''), 'ascending'), 'splitInvoice rejects duplicate installment due dates');
    invoice_test_assert(($descendingSplitDates['status'] ?? '') === 'error' && str_contains((string)($descendingSplitDates['message'] ?? ''), 'ascending'), 'splitInvoice rejects descending installment due dates');
    invoice_test_assert($splitStateAfterInvalidDates === $splitStateBeforeInvalidDates, 'Invalid split schedules cause zero invoice mutation');
    $splitRes = $invoiceServiceA->splitInvoice($inv2Id, 3, $dueDates, $adminEmail);
    invoice_test_assert(($splitRes['status'] ?? '') === 'success', "splitInvoice into 3 installments succeeded");
    $splitRetry = $invoiceServiceA->splitInvoice($inv2Id, 3, $dueDates, $adminEmail);
    invoice_test_assert(($splitRetry['status'] ?? '') === 'error' && str_contains((string)($splitRetry['message'] ?? ''), 'already part'), 'splitInvoice safely rejects a repeated split request');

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

    // Only invoices backed by the student's active package assignment may be rescheduled.
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, student_id, fee_plan_id, billing_mode, first_due_date, status) VALUES (?, ?, ?, ?, 'installments', ?, 'active')");
    $stmt->bind_param('iiiis', $tenantA, $sessionA, $studentA2, $planId, $dueDates[0]);
    $stmt->execute();
    $activeRescheduleAssignmentId = (int)$stmt->insert_id;
    $stmt->close();
    $rescheduleOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $rollA2, 'f_status' => 'all', 'f_sess' => 'all'], 1, 5);
    $rescheduleGroup = $rescheduleOverview['invoices'][0] ?? [];
    invoice_test_assert(count($rescheduleGroup['reschedulable_package_invoices'] ?? []) === 3, 'Invoice overview exposes only the three eligible package invoices to the reschedule UI');
    $partIds = array_map(static fn(array $row): int => (int)$row['id'], $allParts);
    $revisedDates = array_map(static fn(string $date): string => date('Y-m-d', strtotime($date . ' +2 days')), $dueDates);
    $beforeTotal = array_sum(array_column($allParts, 'total_amount'));
    $duplicateReschedule = $feeServiceA->reschedulePackageInvoices($studentA2, $partIds, [$revisedDates[0], $revisedDates[0], $revisedDates[2]], 'DEV_TEST duplicate payment dates', $adminEmail);
    $descendingReschedule = $feeServiceA->reschedulePackageInvoices($studentA2, $partIds, [$revisedDates[1], $revisedDates[0], $revisedDates[2]], 'DEV_TEST descending payment dates', $adminEmail);
    $invalidScheduleDates = $conn->query("SELECT due_date FROM fee_invoices WHERE installment_group_id = {$inv2Id} AND institution_id = {$tenantA} ORDER BY installment_no ASC")->fetch_all(MYSQLI_ASSOC);
    invoice_test_assert(($duplicateReschedule['status'] ?? '') === 'error' && str_contains((string)($duplicateReschedule['message'] ?? ''), 'ascending'), 'reschedulePackageInvoices rejects duplicate due dates');
    invoice_test_assert(($descendingReschedule['status'] ?? '') === 'error' && str_contains((string)($descendingReschedule['message'] ?? ''), 'ascending'), 'reschedulePackageInvoices rejects descending due dates');
    invoice_test_assert(array_column($invalidScheduleDates, 'due_date') === $dueDates, 'Invalid reschedule dates cause zero invoice mutation');
    $reschedule = $feeServiceA->reschedulePackageInvoices($studentA2, $partIds, $revisedDates, 'DEV_TEST revised payment dates', $adminEmail);
    invoice_test_assert(($reschedule['status'] ?? '') === 'success' && (int)($reschedule['updated_count'] ?? 0) === 3, 'reschedulePackageInvoices updates the active package schedule through FeeService');
    $stmt = $conn->prepare("SELECT due_date, total_amount, paid_amount FROM fee_invoices WHERE installment_group_id = ? AND institution_id = ? ORDER BY installment_no ASC");
    $stmt->bind_param('ii', $inv2Id, $tenantA);
    $stmt->execute();
    $rescheduledParts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    invoice_test_assert(array_column($rescheduledParts, 'due_date') === $revisedDates, 'reschedulePackageInvoices persists only the requested future due dates');
    invoice_test_assert(abs(array_sum(array_column($rescheduledParts, 'total_amount')) - $beforeTotal) < 0.01, 'rescheduling preserves the exact package total');
    invoice_test_assert(abs(array_sum(array_column($rescheduledParts, 'paid_amount'))) < 0.01, 'rescheduling preserves payment totals');
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, student_id, fee_plan_id, billing_mode, first_due_date, status) VALUES (?, ?, ?, ?, 'installments', ?, 'cancelled')");
    $stmt->bind_param('iiiis', $tenantA, $sessionA, $studentA2, $planId, $revisedDates[0]);
    $stmt->execute();
    $inactiveAssignmentId = (int)$stmt->insert_id;
    $stmt->close();
    $assignmentGuardInvoiceId = $partIds[1];
    $conn->query("UPDATE fee_invoices SET fee_assignment_id = {$inactiveAssignmentId} WHERE id = {$assignmentGuardInvoiceId} AND institution_id = {$tenantA}");
    $assignmentGuardOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $rollA2, 'f_status' => 'all', 'f_sess' => 'all'], 1, 5);
    $assignmentGuardEligibleIds = array_map(static fn(array $row): int => (int)$row['id'], $assignmentGuardOverview['invoices'][0]['reschedulable_package_invoices'] ?? []);
    $assignmentGuardBeforeDate = (string)$conn->query("SELECT due_date FROM fee_invoices WHERE id = {$assignmentGuardInvoiceId} AND institution_id = {$tenantA}")->fetch_assoc()['due_date'];
    $assignmentGuardResult = $invoiceServiceA->reschedulePackageInvoices($studentA2, [$assignmentGuardInvoiceId], [date('Y-m-d', strtotime('+120 days'))], 'DEV_TEST inactive exact assignment', $adminEmail);
    $assignmentGuardAfterDate = (string)$conn->query("SELECT due_date FROM fee_invoices WHERE id = {$assignmentGuardInvoiceId} AND institution_id = {$tenantA}")->fetch_assoc()['due_date'];
    invoice_test_assert(!in_array($assignmentGuardInvoiceId, $assignmentGuardEligibleIds, true), 'Overview excludes an invoice tied to an inactive exact assignment despite another active plan assignment');
    invoice_test_assert(($assignmentGuardResult['status'] ?? '') === 'error' && $assignmentGuardAfterDate === $assignmentGuardBeforeDate, 'Reschedule rejects an inactive exact assignment with zero mutation');
    $conn->query("UPDATE fee_invoices SET fee_assignment_id = NULL WHERE id = {$assignmentGuardInvoiceId} AND institution_id = {$tenantA}");
    $expiredPartId = $partIds[0];
    $expiredDate = date('Y-m-d', strtotime('-2 days'));
    $stmt = $conn->prepare("UPDATE fee_invoices SET due_date = ?, status = 'overdue' WHERE id = ? AND institution_id = ?");
    $stmt->bind_param('sii', $expiredDate, $expiredPartId, $tenantA);
    $stmt->execute();
    $stmt->close();
    $expiredOverview = $invoiceServiceA->getInvoicesOverview(['q_inv' => $rollA2, 'f_status' => 'all', 'f_sess' => 'all'], 1, 5);
    $expiredEligibleIds = array_map(static fn(array $row): int => (int)$row['id'], $expiredOverview['invoices'][0]['reschedulable_package_invoices'] ?? []);
    invoice_test_assert(in_array($expiredPartId, $expiredEligibleIds, true), 'Invoice overview offers an expired untouched package invoice for safe rescheduling');
    $recoveredDate = date('Y-m-d', strtotime('+45 days'));
    $expiredReschedule = $invoiceServiceA->reschedulePackageInvoices($studentA2, [$expiredPartId], [$recoveredDate], 'DEV_TEST recover expired due date', $adminEmail);
    invoice_test_assert(($expiredReschedule['status'] ?? '') === 'success', 'reschedulePackageInvoices recovers an expired untouched package invoice without regeneration');
    $recoveredInvoice = $conn->query("SELECT due_date, total_amount, paid_amount, status FROM fee_invoices WHERE id = {$expiredPartId} AND institution_id = {$tenantA}")->fetch_assoc();
    invoice_test_assert(($recoveredInvoice['due_date'] ?? '') === $recoveredDate && ($recoveredInvoice['status'] ?? '') === 'unpaid', 'expired package invoice keeps its identity and returns to unpaid after a future reschedule');
    invoice_test_assert(abs((float)($recoveredInvoice['total_amount'] ?? 0) - (float)$allParts[0]['total_amount']) < 0.01 && (float)($recoveredInvoice['paid_amount'] ?? 0) === 0.0, 'expired invoice rescheduling preserves its exact money values');
    $standaloneReschedule = $invoiceServiceA->reschedulePackageInvoices($studentA1, [(int)$standaloneRes['invoice_id']], [date('Y-m-d', strtotime('+20 days'))], 'DEV_TEST invalid standalone move', $adminEmail);
    invoice_test_assert(($standaloneReschedule['status'] ?? '') === 'error', 'reschedulePackageInvoices rejects standalone charges');
    $tenantReschedule = $invoiceServiceB->reschedulePackageInvoices($studentA2, $partIds, $revisedDates, 'DEV_TEST cross tenant attempt', $adminEmail);
    invoice_test_assert(($tenantReschedule['status'] ?? '') === 'error', 'reschedulePackageInvoices fails closed across tenants');

    // Test deterministic integer cent splitting on splitMoney
    $parts7 = FeeInvoiceServiceTestProxy::testSplitMoney(100.00, 3);
    invoice_test_assert($parts7 === [33.34, 33.33, 33.33] || $parts7 === [33.33, 33.33, 33.34], "splitMoney divides 100 into exactly [33.34, 33.33, 33.33] conserving cents");
    invoice_test_assert(array_sum($parts7) == 100.00, "splitMoney exact sum conservation");
    $weightedCents = FeeInvoiceServiceTestProxy::testSplitMoneyByWeights(0.07, array_fill(0, 14, 1.0));
    invoice_test_assert(abs(array_sum($weightedCents) - 0.07) < 0.001, 'weighted split preserves the exact cent total');
    invoice_test_assert(min($weightedCents) >= 0.0, 'weighted split never creates a negative final allocation');

    // A stale invoice header must not permit splitting when payment history exists.
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, status, paid_amount, consumer_number, token) VALUES (?, ?, ?, 'Payment History Split Guard', ?, 500.00, 'unpaid', 0, ?, ?)");
    $historyConsumer = "CONS-HISTORY-{$suffix}";
    $historyToken = bin2hex(random_bytes(16));
    $stmt->bind_param('iiisss', $tenantA, $sessionA, $studentA1, $dueDate, $historyConsumer, $historyToken);
    $stmt->execute();
    $historyInvoiceId = (int)$stmt->insert_id;
    $invoiceIds[] = $historyInvoiceId;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, recorded_by, payment_date, status, transaction_ref) VALUES (?, ?, ?, ?, ?, 'cash', ?, ?, 'captured', ?)");
    $paymentDate = date('Y-m-d');
    foreach ([[10.00, 'ADM-P-99991-INS1-TEST'], [15.00, 'ADM-P-99991-INS2-TEST']] as [$historyAmount, $historyRef]) {
        $stmt->bind_param('iiiidiss', $tenantA, $sessionA, $historyInvoiceId, $studentA1, $historyAmount, $adminUserId, $paymentDate, $historyRef);
        $stmt->execute();
    }
    $stmt->close();
    $historicalInstallments = $invoiceServiceA->getInvoicesOverview(['q_inv' => $rollA1, 'f_status' => 'installments', 'f_sess' => 'all'], 1, 5);
    $historicalGroup = $historicalInstallments['invoices'][0] ?? [];
    invoice_test_assert((int)($historicalInstallments['total_records'] ?? 0) === 1, 'Installments filter includes verified legacy multi-payment history');
    invoice_test_assert(!empty($historicalGroup['is_historical_installments']) && empty($historicalGroup['is_installment_schedule']) && (int)($historicalGroup['installment_display_count'] ?? 0) === 2, 'Legacy multi-payment history stays distinct from a future installment schedule');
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
    $lateItemStmt = $conn->prepare("SELECT COUNT(*) AS item_count, SUM(amount - discount_amount) AS item_total FROM fee_invoice_items WHERE institution_id = ? AND invoice_id = ? AND fee_head_code = 'LATE_FEE'");
    $lateItemStmt->bind_param('ii', $tenantA, $overdueInvId);
    $lateItemStmt->execute();
    $lateItem = $lateItemStmt->get_result()->fetch_assoc();
    $lateItemStmt->close();
    invoice_test_assert((int)($lateItem['item_count'] ?? 0) === 1 && abs((float)($lateItem['item_total'] ?? 0) - 200.00) < 0.01, 'Late fee creates exactly one matching invoice line item');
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
    $beforeRejectedBulk = $conn->query("SELECT status, paid_amount FROM fee_invoices WHERE id = {$overdueInvId} AND institution_id = {$tenantA}")->fetch_assoc();
    $rejectedBulk = $invoiceServiceA->bulkMarkPaid([$overdueInvId, 2147483647], $adminUserId, $adminEmail, $instData);
    $afterRejectedBulk = $conn->query("SELECT status, paid_amount FROM fee_invoices WHERE id = {$overdueInvId} AND institution_id = {$tenantA}")->fetch_assoc();
    invoice_test_assert(($rejectedBulk['status'] ?? '') === 'error', 'bulkMarkPaid rejects a mixed valid/missing batch');
    invoice_test_assert($afterRejectedBulk === $beforeRejectedBulk, 'Rejected bulkMarkPaid batch changes zero invoice state');
    $mixedStudentBulk = $invoiceServiceA->bulkMarkPaid([$overdueInvId, $bulkInvId], $adminUserId, $adminEmail, $instData);
    invoice_test_assert(
        ($mixedStudentBulk['status'] ?? '') === 'error'
        && strpos((string)($mixedStudentBulk['message'] ?? ''), 'same student') !== false,
        'bulkMarkPaid rejects a batch whose shared payer identity would span multiple students'
    );
    $bulkPayer = [
        'name' => 'DEV_TEST Counter Payer',
        'relationship' => 'guardian',
        'cnic' => '42101-1234567-1',
        'phone' => '03001234567',
        'signature_ref' => 'DEV_TEST_SIGN_001',
    ];
    $bulkNotes = 'DEV_TEST bulk standard workflow';
    $markRes = $invoiceServiceA->bulkMarkPaid([$overdueInvId], $adminUserId, $adminEmail, $instData, 'cash', date('Y-m-d'), $bulkNotes, null, $bulkPayer);
    $markResSecond = $invoiceServiceA->bulkMarkPaid([$bulkInvId], $adminUserId, $adminEmail, $instData, 'cash', date('Y-m-d'), $bulkNotes, null, $bulkPayer);
    invoice_test_assert(($markRes['status'] ?? '') === 'success' && ($markResSecond['status'] ?? '') === 'success', 'bulkMarkPaid records each same-student batch through the standard payment workflow');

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
    $stmt = $conn->prepare("SELECT notes, payer_name, payer_relationship, payer_cnic, payer_phone, payer_signature_ref FROM fee_payments WHERE institution_id = ? AND invoice_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('ii', $tenantA, $bulkInvId);
    $stmt->execute();
    $bulkPaymentRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    invoice_test_assert(
        ($bulkPaymentRow['notes'] ?? '') === $bulkNotes
        && ($bulkPaymentRow['payer_name'] ?? '') === $bulkPayer['name']
        && ($bulkPaymentRow['payer_relationship'] ?? '') === $bulkPayer['relationship']
        && ($bulkPaymentRow['payer_cnic'] ?? '') === $bulkPayer['cnic']
        && ($bulkPaymentRow['payer_phone'] ?? '') === $bulkPayer['phone']
        && ($bulkPaymentRow['payer_signature_ref'] ?? '') === $bulkPayer['signature_ref'],
        'bulkMarkPaid persists remarks and complete payer identity through FeePaymentService'
    );

    // 4.12 Test getStudentPortalInvoices
    echo "\n--- 4.12 getStudentPortalInvoices ---\n";
    $portalRes = FeeInvoiceService::getStudentPortalInvoices($conn, $studentA1, $tenantA);
    invoice_test_assert(isset($portalRes['class_name']) && $portalRes['class_name'] === '1st Year', "Portal returns student class_name");
    invoice_test_assert(isset($portalRes['invoices']) && count($portalRes['invoices']) >= 2, "Portal returns student invoices list");

    $portalFaçade = FeeService::getStudentPortalInvoices($conn, $studentA1, $tenantA);
    invoice_test_assert(count($portalFaçade['invoices']) === count($portalRes['invoices']), "FeeService::getStudentPortalInvoices façade returns identical result");
    $contractPortal = FeeInvoiceService::getStudentPortalInvoices($conn, $contractStudentId, $tenantA);
    invoice_test_assert(
        abs((float)($contractPortal['account_summary']['total_amount'] ?? 0) - 1100.00) < 0.01
        && abs((float)($contractPortal['account_summary']['paid_amount'] ?? 0) - 650.00) < 0.01
        && abs((float)($contractPortal['account_summary']['balance'] ?? 0) - 450.00) < 0.01,
        'Student fee page exposes the same session-scoped contract balance as invoice management'
    );

    // Tenant isolation
    $portalIso = FeeInvoiceService::getStudentPortalInvoices($conn, $studentA1, $tenantB);
    invoice_test_assert(count($portalIso['invoices']) === 0, "Student invoices isolated from Tenant B");

    // 4.13 Test getInvoicesForExport
    echo "\n--- 4.13 getInvoicesForExport ---\n";
    $cancelledVoucherNo = "{$prefix}FORM-CANCELLED";
    $cancelledVoucherToken = bin2hex(random_bytes(16));
    $cancelledCandidate = "{$prefix}Cancelled Candidate";
    $voucherDate = date('Y-m-d');
    $stmt = $conn->prepare("INSERT INTO admission_form_vouchers (institution_id, session_id, technology_id, voucher_no, token, candidate_name, amount, paid_amount, status, workflow_status, issue_date, due_date) VALUES (?, ?, ?, ?, ?, ?, 1000.00, 0.00, 'cancelled', 'cancelled', ?, ?)");
    $stmt->bind_param('iiisssss', $tenantA, $sessionA, $techIds[1], $cancelledVoucherNo, $cancelledVoucherToken, $cancelledCandidate, $voucherDate, $voucherDate);
    $stmt->execute();
    $cancelledVoucherId = (int)$stmt->insert_id;
    $stmt->close();

    $cancelledVoucherFilters = ['status' => 'cancelled', 'session_id' => $sessionA];
    $cancelledVoucherList = $admissionVoucherServiceA->list($cancelledVoucherFilters, 1, 50);
    invoice_test_assert(
        $admissionVoucherServiceA->count($cancelledVoucherFilters) === 1
            && count(array_filter($cancelledVoucherList, fn(array $row): bool => (int)$row['id'] === $cancelledVoucherId)) === 1,
        'Cancelled admission-form voucher is counted and listed by the page data service'
    );

    $cancelledVoucherExport = $invoiceServiceA->getInvoicesForExport([
        'f_sess' => $sessionA,
        'f_type' => 'admission_forms',
        'f_status' => 'cancelled',
    ], 50);
    invoice_test_assert(
        count($cancelledVoucherExport) === 1
            && ($cancelledVoucherExport[0]['id'] ?? '') === 'F-' . $cancelledVoucherId
            && ($cancelledVoucherExport[0]['status'] ?? '') === 'cancelled'
            && (float)($cancelledVoucherExport[0]['balance_amount'] ?? -1) === 0.0,
        'Cancelled admission-form voucher is included in the matching export record type and status'
    );
    $paidVoucherExport = $invoiceServiceA->getInvoicesForExport([
        'f_sess' => $sessionA,
        'f_type' => 'admission_forms',
        'f_status' => 'paid',
    ], 50);
    invoice_test_assert(
        count(array_filter($paidVoucherExport, fn(array $row): bool => ($row['id'] ?? '') === 'F-' . $cancelledVoucherId)) === 0,
        'Cancelled admission-form voucher does not leak into a paid export filter'
    );

    $exportRows = $invoiceServiceA->getInvoicesForExport(['f_status' => 'all'], 50);
    invoice_test_assert(count($exportRows) >= 2, "getInvoicesForExport returns exported rows");
    foreach ($exportRows as $exportRow) {
        $expectedBalance = ($exportRow['status'] ?? '') === 'cancelled'
            ? 0.0 : round(max(0, (float)$exportRow['total_amount'] - (float)$exportRow['paid_amount']), 2);
        invoice_test_assert((float)$exportRow['balance_amount'] === $expectedBalance, "Export balance matches total minus paid for invoice {$exportRow['id']}");
    }
    $exportFaçade = $feeServiceA->getInvoicesForExport(['f_status' => 'all'], 50);
    invoice_test_assert(count($exportFaçade) === count($exportRows), "FeeService façade getInvoicesForExport parity");

    // Tenant isolation
    $exportIso = $invoiceServiceB->getInvoicesForExport(['f_status' => 'all'], 50);
    invoice_test_assert(count($exportIso) === 1 && (int)$exportIso[0]['id'] === $foreignInvoiceId, "Tenant B export returns only its own fixture invoice");
    invoice_test_assert(count($invoiceServiceA->getInvoicesForExport(['f_status' => 'all'], -50)) === 1, 'getInvoicesForExport clamps a negative limit to one row');

    // 4.14 Test deleteInvoice & bulkDeleteInvoices
    echo "\n--- 4.14 deleteInvoice & bulkDeleteInvoices ---\n";
    // Create a temporary invoice to delete
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, status, paid_amount, consumer_number, token) VALUES (?, ?, ?, 'Temp Invoice', ?, 500.00, 'unpaid', 0, 'CONS-DEL-1', 'TOK-DEL-1')");
    $dDate = date('Y-m-d', strtotime('+1 day'));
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

    $guardedBulkIds = [];
    foreach ([['Bulk Delete Future Guard', date('Y-m-d', strtotime('+2 days'))], ['Bulk Delete Expired Guard', date('Y-m-d', strtotime('-2 days'))]] as [$guardTitle, $guardDate]) {
        $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, status, paid_amount, consumer_number, token) VALUES (?, ?, ?, ?, ?, 500.00, 'unpaid', 0, ?, ?)");
        $guardConsumer = 'CONS-' . bin2hex(random_bytes(6));
        $guardToken = bin2hex(random_bytes(16));
        $stmt->bind_param('iiissss', $tenantA, $sessionA, $studentA1, $guardTitle, $guardDate, $guardConsumer, $guardToken);
        $stmt->execute();
        $guardedBulkIds[] = (int)$stmt->insert_id;
        $invoiceIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    $guardedBulkDelete = $invoiceServiceA->bulkDeleteInvoices($guardedBulkIds, $adminUserId, $adminEmail);
    invoice_test_assert(($guardedBulkDelete['status'] ?? '') === 'error', 'bulkDeleteInvoices rejects a batch containing an expired invoice');
    $guardedBulkList = implode(',', array_map('intval', $guardedBulkIds));
    $guardedBulkCount = (int)($conn->query("SELECT COUNT(*) AS c FROM fee_invoices WHERE id IN ($guardedBulkList)")->fetch_assoc()['c'] ?? 0);
    invoice_test_assert($guardedBulkCount === 2, 'bulk deletion rolls back the entire batch when one invoice is protected');

    $reissuedSingleDelete = $invoiceServiceA->deleteInvoice($bulkReissueIds[0], $adminUserId, $adminEmail);
    invoice_test_assert(
        ($reissuedSingleDelete['status'] ?? '') === 'error',
        'deleteInvoice retains an unpaid invoice with immutable voucher-reissue history'
    );
    $reissuedBulkDelete = $invoiceServiceA->bulkDeleteInvoices([$bulkReissueIds[1]], $adminUserId, $adminEmail);
    $reissuedBulkInvoiceCount = (int)($conn->query("SELECT COUNT(*) AS c FROM fee_invoices WHERE id = {$bulkReissueIds[1]}")->fetch_assoc()['c'] ?? 0);
    $reissuedBulkHistoryCount = (int)($conn->query("SELECT COUNT(*) AS c FROM fee_voucher_reissues WHERE invoice_id = {$bulkReissueIds[1]} AND institution_id = {$tenantA}")->fetch_assoc()['c'] ?? 0);
    invoice_test_assert(
        ($reissuedBulkDelete['status'] ?? '') === 'error'
            && $reissuedBulkInvoiceCount === 1
            && $reissuedBulkHistoryCount === 1,
        'bulkDeleteInvoices retains both invoice and audit row after voucher reissue'
    );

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
        $csvHeader = str_getcsv(strtok($csvOutput, "\r\n"));
        invoice_test_assert(in_array('Balance', $csvHeader, true), "CSV contains the authoritative Balance column");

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
        $conn->query("DELETE FROM fee_voucher_reissues WHERE invoice_id IN ($inList)");
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN ($inList)");
        $conn->query("DELETE FROM fee_payments WHERE invoice_id IN ($inList)");
        $conn->query("DELETE FROM fee_invoices WHERE id IN ($inList)");
    }

    // Remove any generated child invoices that were not added to $invoiceIds.
    if (!empty($institutionIds)) {
        $instList = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM admission_form_voucher_reissues WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM admission_form_vouchers WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM fee_voucher_reissues WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM fee_payments WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ($instList)");
    }

    // Delete students
    if (!empty($studentIds)) {
        $stdList = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM student_admissions WHERE student_id IN ($stdList)");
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
        $conn->query("DELETE FROM fee_structures WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM academic_classes WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM fee_challan_sequences WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM audit_events WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM admin_audit_logs WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM global_attendance_settings WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM users WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id IN ($instList))");
        $conn->query("DELETE FROM departments WHERE institution_id IN ($instList)");
        $conn->query("UPDATE institutions SET active_session_id = NULL WHERE id IN ($instList)");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM institutions WHERE id IN ($instList)");
        $remainingFixtures = (int)($conn->query("SELECT COUNT(*) AS c FROM institutions WHERE id IN ($instList)")->fetch_assoc()['c'] ?? -1);
        invoice_test_assert($remainingFixtures === 0, 'Fixture institutions are fully removed');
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

    public static function testSplitMoneyByWeights(float $amount, array $weights): array {
        $ref = new ReflectionClass('FeeInvoiceService');
        $m = $ref->getMethod('splitMoneyByWeights');
        $m->setAccessible(true);
        return $m->invoke(null, $amount, $weights);
    }
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
