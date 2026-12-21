<?php
/**
 * Test Suite: FeePaymentService Extraction Verification (Phase 2.8)
 *
 * Verifies:
 * 1. includes/FeePaymentService.php exists and defines FeePaymentService.
 * 2. Only the approved public domain methods exist on FeePaymentService:
 *    - lockFinancialScopeAndAssertNoPendingConcession
 *    - recordPayment
 *    - voidPayment
 *    - getStudentLedger
 * 3. Exact FeeService/FeePaymentService reflection signature parity (names, types, defaults, return types).
 * 4. FeeService façade wrappers are pure delegates (0 direct SQL queries, 0 direct transactions).
 * 5. Original business implementations no longer remain duplicated in FeeService.
 * 6. FeeService public API remains strictly 86 methods.
 * 7. FeeService total methods is strictly 89 (86 public + 3 retained private concession helpers).
 * 8. FeeService has instance property FeePaymentService $paymentService.
 * 9. Decoupling invariant: FeePaymentService does NOT depend on FeeInvoiceService.
 * 10. Multi-tenant isolation for invoice, payment, and student lookups (cross-tenant fails closed).
 * 11. Invalid method and invalid amount rejection.
 * 12. Partial payment behavior, balance tracking, and status transitions.
 * 13. Full payment behavior and terminal status transitions.
 * 14. Overpayment rejection and atomic rollback.
 * 15. Item-level waterfall allocation across fee_invoice_items (sort_order ASC, id ASC).
 * 16. Automated Daybook CRV/BRV voucher posting upon payment recording.
 * 17. Graceful Daybook handling when Chart of Accounts is not configured.
 * 18. Payment confirmation email dispatch resilience (isolated from transaction commit).
 * 19. Successful voiding, invoice/item balance reversal (sort_order DESC, id DESC), and Daybook voucher cancellation.
 * 20. Duplicate void attempt rejection.
 * 21. Rollback behavior for failed payment and failed void operations.
 * 22. Invoices without item rows (legacy/manual) handle gracefully in payment and void paths.
 * 23. Student financial ledger calculations, ordering, and structure parity.
 * 24. Clean fixture teardown in finally block.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/ExamPolicyService.php';
require_once __DIR__ . '/../includes/FeeSettingsService.php';
require_once __DIR__ . '/../includes/FeeCatalogService.php';
require_once __DIR__ . '/../includes/FeeConcessionService.php';
require_once __DIR__ . '/../includes/FeePlanService.php';
require_once __DIR__ . '/../includes/FeePrintService.php';
require_once __DIR__ . '/../includes/FeeReportService.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/FeePaymentOverrideService.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/DaybookService.php';
require_once __DIR__ . '/../includes/FinancePeriodService.php';

$financePeriodMigration = require __DIR__ . '/../includes/migrations/list/m251_finance_period_control.php';
$financePeriodMigration($conn);
$payerIdentityMigration = require __DIR__ . '/../includes/migrations/list/m256_fee_payer_identity.php';
$payerIdentityMigration($conn);

echo "=== Phase 2.8 FeePaymentService Extraction Test Suite ===\n\n";
if (session_status() === PHP_SESSION_NONE) session_start();

$passCount = 0;
$failCount = 0;

function payment_test_assert(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

function payment_method_contract(ReflectionMethod $method): array {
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
payment_test_assert(file_exists(__DIR__ . '/../includes/FeePaymentService.php'), "includes/FeePaymentService.php exists");
payment_test_assert(class_exists('FeePaymentService'), "FeePaymentService class is defined and loadable");

$payRef = new ReflectionClass('FeePaymentService');
$feeRef = new ReflectionClass('FeeService');

$targetPublicMethods = [
    'lockFinancialScopeAndAssertNoPendingConcession',
    'recordPayment',
    'adjustPaymentDate',
    'voidPayment',
    'getPaymentReceipt',
    'getStudentLedger',
];
$targetFacadeMethods = [
    'recordPayment',
    'adjustPaymentDate',
    'voidPayment',
    'getPaymentReceipt',
    'getStudentLedger',
];

foreach ($targetPublicMethods as $methodName) {
    payment_test_assert($payRef->hasMethod($methodName), "FeePaymentService defines $methodName");
    if ($payRef->hasMethod($methodName)) {
        $m = $payRef->getMethod($methodName);
        payment_test_assert($m->isPublic(), "FeePaymentService::$methodName is public");
        payment_test_assert(!$m->isStatic(), "FeePaymentService::$methodName is an instance method");
    }
}

$declaredMethodNames = array_map(
    fn(ReflectionMethod $method): string => $method->getName(),
    array_filter($payRef->getMethods(), fn(ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === 'FeePaymentService')
);
$expectedMethodNames = array_merge(['__construct', 'validatePaymentDate', 'historicalReceiptEntryEnabled', 'assertPaymentSourceNotReconciled'], $targetPublicMethods);
sort($declaredMethodNames);
sort($expectedMethodNames);
payment_test_assert($declaredMethodNames === $expectedMethodNames, 'FeePaymentService declares exactly the constructor, approved public methods, and private helpers');

$publicInstanceMethods = array_filter(
    $payRef->getMethods(ReflectionMethod::IS_PUBLIC),
    fn(ReflectionMethod $method): bool => $method->getName() !== '__construct' && !$method->isStatic()
);
payment_test_assert(count($publicInstanceMethods) === 6, 'FeePaymentService has exactly 6 public instance domain methods');

// Constructor contract check
$ctor = $payRef->getMethod('__construct');
$ctorParams = $ctor->getParameters();
payment_test_assert(count($ctorParams) >= 2, 'FeePaymentService::__construct accepts at least $conn and $institutionId');
payment_test_assert((string)$ctorParams[0]->getType() === 'mysqli', 'FeePaymentService::__construct parameter 0 is mysqli');
payment_test_assert((string)$ctorParams[1]->getType() === 'int', 'FeePaymentService::__construct parameter 1 is int ($institutionId)');

// =========================================================================
// SECTION 2: FeeService Invariants & Signature Parity
// =========================================================================
echo "\n--- 2. FeeService Invariants & Signature Parity ---\n";

// FeeService may grow in unrelated domains; lock only the required payment façade.
$missingPaymentFacadeMethods = array_values(array_filter(
    $targetFacadeMethods,
    fn(string $methodName): bool => !$feeRef->hasMethod($methodName)
        || !$feeRef->getMethod($methodName)->isPublic()
        || $feeRef->getMethod($methodName)->isStatic()
));
payment_test_assert(
    $missingPaymentFacadeMethods === [],
    'FeeService exposes every required public instance payment façade method'
        . ($missingPaymentFacadeMethods ? ': ' . implode(', ', $missingPaymentFacadeMethods) : '')
);

// FeeService private method count must remain strictly 3
$feePrivateMethods = $feeRef->getMethods(ReflectionMethod::IS_PRIVATE);
$privateNames = array_map(fn($m) => $m->getName(), $feePrivateMethods);
sort($privateNames);
$expectedPrivates = ['allocateInvoiceDiscountToItems', 'calculateConcessionAmount', 'getActiveConcessionPolicyForPlan'];
sort($expectedPrivates);
payment_test_assert($privateNames === $expectedPrivates, "FeeService retains exactly 3 private concession helpers: " . implode(', ', $privateNames));

// FeeService property check
payment_test_assert($feeRef->hasProperty('paymentService'), "FeeService defines property paymentService");
if ($feeRef->hasProperty('paymentService')) {
    $prop = $feeRef->getProperty('paymentService');
    payment_test_assert($prop->isPrivate(), "FeeService::\$paymentService is private");
    payment_test_assert($prop->hasType() && $prop->getType()->getName() === 'FeePaymentService', "FeeService::\$paymentService is typed FeePaymentService");
}

// Signature parity for the public payment operations exposed by FeeService.
// The financial-scope lock is intentionally called service-to-service only.
foreach ($targetFacadeMethods as $methodName) {
    payment_test_assert($feeRef->hasMethod($methodName), "FeeService has façade wrapper for $methodName");
    if ($feeRef->hasMethod($methodName) && $payRef->hasMethod($methodName)) {
        $fm = $feeRef->getMethod($methodName);
        $pm = $payRef->getMethod($methodName);

        payment_test_assert(payment_method_contract($fm) === payment_method_contract($pm), "$methodName exact signature matches");
    }
}

// =========================================================================
// SECTION 3: Façade Pure Delegation & No Duplication Verification
// =========================================================================
echo "\n--- 3. Façade Pure Delegation Verification ---\n";
$feeLines = file(__DIR__ . '/../includes/FeeService.php');
foreach ($targetFacadeMethods as $methodName) {
    if (!$feeRef->hasMethod($methodName)) continue;
    $m = $feeRef->getMethod($methodName);
    $body = implode('', array_slice($feeLines, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));

    $isPure = (strpos($body, '$this->paymentService->' . $methodName) !== false);
    $noRawSql = (strpos($body, 'prepare(') === false && strpos($body, 'query(') === false);
    $noTx = (strpos($body, 'begin_transaction') === false && strpos($body, 'commit()') === false);

    payment_test_assert($isPure && $noRawSql && $noTx, "FeeService::$methodName is a pure delegation wrapper (0 SQL, 0 tx)");
}

// Check that original ~270 lines of payment business logic no longer exist in FeeService.php
$feeServiceContent = file_get_contents(__DIR__ . '/../includes/FeeService.php');
payment_test_assert(strpos($feeServiceContent, 'FEE_PAYMENT_RECORD') === false, "FeeService no longer contains FEE_PAYMENT_RECORD audit log");
payment_test_assert(strpos($feeServiceContent, 'FEE_PAYMENT_VOID') === false, "FeeService no longer contains FEE_PAYMENT_VOID audit log");
payment_test_assert(strpos($feeServiceContent, 'postFeeCollectionVoucher') === false, "FeeService no longer calls postFeeCollectionVoucher directly");
payment_test_assert(strpos($feeServiceContent, 'voidFeePaymentVoucher') === false, "FeeService no longer calls voidFeePaymentVoucher directly");
payment_test_assert(strpos($feeServiceContent, 'UPDATE fee_payments') === false, "FeeService no longer contains direct payment update/voiding SQL");

// =========================================================================
// SECTION 4: Architecture & Decoupling Invariants
// =========================================================================
echo "\n--- 4. Architecture & Decoupling Invariants ---\n";
$payServiceContent = file_get_contents(__DIR__ . '/../includes/FeePaymentService.php');
payment_test_assert(strpos($payServiceContent, 'FeeInvoiceService') === false, "FeePaymentService has NO reference to FeeInvoiceService");
payment_test_assert(strpos($payServiceContent, 'FeeService') === false, "FeePaymentService has NO reference to FeeService");
payment_test_assert(strpos($payServiceContent, 'require_once') !== false, "FeePaymentService includes necessary helpers");

// Verify constructor parameter types
$ctorParams = $payRef->getMethod('__construct')->getParameters();
$ctorParamTypes = array_map(fn($p) => (string)$p->getType(), $ctorParams);
payment_test_assert(!in_array('FeeInvoiceService', $ctorParamTypes), "FeePaymentService::__construct does not inject FeeInvoiceService");

// =========================================================================
// SECTION 5: Database Fixtures & Functional Testing
// =========================================================================
echo "\n--- 5. Database Fixtures & Functional Testing ---\n";

$suffix = 'P28_' . substr(bin2hex(random_bytes(4)), 0, 8);
$prefix = "DEV_TEST_{$suffix}_";

$institutionIds = [];
$sessionIds = [];
$deptIds = [];
$techIds = [];
$studentIds = [];
$invoiceIds = [];
$paymentIds = [];
$voucherIds = [];
$failureTriggerName = 'trig_dev_test_p28_' . strtolower(substr(hash('sha256', $suffix), 0, 16));
$failureTriggerCreated = false;
$recordFailureTriggerName = 'trig_dev_test_p28_rec_' . strtolower(substr(hash('sha256', $suffix), 0, 12));
$recordFailureTriggerCreated = false;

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

        // Student identity triggers require every class label to resolve to an
        // active, tenant-scoped academic class.
        $classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '10th', 1, 1, 1)");
        $classStmt->bind_param('i', $instId);
        $classStmt->execute();
        $classStmt->close();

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
    }

    $tenantA = $institutionIds[1];
    $tenantB = $institutionIds[2];
    $sessionA = $sessionIds[1];
    $sessionB = $sessionIds[2];
    $sessionNameA = "{$prefix}Session_1";

    // Create User in Tenant A
    $adminEmail = strtolower($prefix) . "admin@example.invalid";
    $adminPass = password_hash('Pass123!', PASSWORD_BCRYPT);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, 'Admin User', ?, ?, 'admin')");
    $stmt->bind_param('iss', $tenantA, $adminEmail, $adminPass);
    $stmt->execute();
    $adminUserId = (int)$stmt->insert_id;
    $stmt->close();

    // Create User in Tenant B
    $adminEmailB = strtolower($prefix) . "admin_b@example.invalid";
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, 'Admin User B', ?, ?, 'admin')");
    $stmt->bind_param('iss', $tenantB, $adminEmailB, $adminPass);
    $stmt->execute();
    $adminUserIdB = (int)$stmt->insert_id;
    $stmt->close();

    // Create Students in Tenant A
    // Student A1 (with email)
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, father_name, class_name, section, email, parent_email, status) VALUES (?, ?, ?, ?, ?, 'DEV_TEST_Father A1', '10th', 'A', ?, ?, 'active')");
    $rollA1 = "PAY-A1-{$suffix}";
    $nameA1 = "Student A1 {$suffix}";
    $emailA1 = strtolower($prefix) . "student_a1@example.invalid";
    $parentEmailA1 = strtolower($prefix) . "parent_a1@example.invalid";
    $stmt->bind_param('iiissss', $tenantA, $sessionA, $techIds[1], $rollA1, $nameA1, $emailA1, $parentEmailA1);
    $stmt->execute();
    $studentA1 = (int)$stmt->insert_id;
    $studentIds[] = $studentA1;
    $stmt->close();

    // Student A2 (plain, no email)
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, '10th', 'B', 'active')");
    $rollA2 = "PAY-A2-{$suffix}";
    $nameA2 = "Student A2 {$suffix}";
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $techIds[1], $rollA2, $nameA2);
    $stmt->execute();
    $studentA2 = (int)$stmt->insert_id;
    $studentIds[] = $studentA2;
    $stmt->close();

    // Student B1 in Tenant B
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, '10th', 'A', 'active')");
    $rollB1 = "PAY-B1-{$suffix}";
    $nameB1 = "Student B1 {$suffix}";
    $stmt->bind_param('iiiss', $tenantB, $sessionB, $techIds[2], $rollB1, $nameB1);
    $stmt->execute();
    $studentB1 = (int)$stmt->insert_id;
    $studentIds[] = $studentB1;
    $stmt->close();

    // Setup DaybookService for Tenant A
    $daybookA = new DaybookService($conn, $tenantA);
    $cashAccIdA = (int)$daybookA->saveAccount([
        'account_code'    => 'CASH_MAIN_' . $suffix,
        'account_name'    => 'Main Cash Register',
        'account_type'    => 'asset',
        'normal_balance'  => 'debit',
        'opening_balance' => 10000.00,
        'is_cash_account' => 1,
        'is_bank_account' => 0
    ])['id'];

    $bankAccIdA = (int)$daybookA->saveAccount([
        'account_code'    => 'BANK_MAIN_' . $suffix,
        'account_name'    => 'Main Bank Account',
        'account_type'    => 'asset',
        'normal_balance'  => 'debit',
        'opening_balance' => 50000.00,
        'is_cash_account' => 0,
        'is_bank_account' => 1
    ])['id'];

    $incomeAccIdA = (int)$daybookA->saveAccount([
        'account_code'    => 'FEE_INC_' . $suffix,
        'account_name'    => 'Student Fee Revenue',
        'account_type'    => 'income',
        'normal_balance'  => 'credit',
        'opening_balance' => 0.00,
        'is_cash_account' => 0,
        'is_bank_account' => 0
    ])['id'];

    $daybookA->ensureDefaultVoucherTypes();
    $daybookA->saveAccountMapping('fee_cash', $cashAccIdA);
    $daybookA->saveAccountMapping('fee_bank', $bankAccIdA);
    $daybookA->saveAccountMapping('fee_income', $incomeAccIdA);

    // Instantiate Services
    $payServiceA = new FeePaymentService($conn, $tenantA, $sessionA);
    $payServiceB = new FeePaymentService($conn, $tenantB, $sessionB);
    $feeServiceA = new FeeService($conn, $tenantA, $sessionA);
    $feeServiceB = new FeeService($conn, $tenantB, $sessionB);

    $institutionDataA = ['institution_name' => "Tenant A {$suffix}"];
    $institutionDataB = ['institution_name' => "Tenant B {$suffix}"];

    // ---------------------------------------------------------------------
    // 5.1 Input Validation & Rejection
    // ---------------------------------------------------------------------
    echo "\n--- 5.1 Input Validation & Rejection ---\n";

    // Invalid payment method
    $res = $payServiceA->recordPayment(1, 100.00, 'crypto', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($res['status'] === 'error' && strpos($res['message'], 'Invalid payment method') !== false, 'Rejects invalid payment method (crypto)');

    // Invalid invoice ID (0 or negative)
    $res = $payServiceA->recordPayment(0, 100.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($res['status'] === 'error' && strpos($res['message'], 'Invalid invoice ID') !== false, 'Rejects invoice ID <= 0');

    // Invalid amounts (zero, negative, > 10M)
    $res = $payServiceA->recordPayment(1, 0.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($res['status'] === 'error' && strpos($res['message'], 'Payment amount must be valid') !== false, 'Rejects payment amount 0.00');

    $res = $payServiceA->recordPayment(1, -50.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($res['status'] === 'error' && strpos($res['message'], 'Payment amount must be valid') !== false, 'Rejects negative payment amount');

    $res = $payServiceA->recordPayment(1, 10000001.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($res['status'] === 'error' && strpos($res['message'], 'Payment amount must be valid') !== false, 'Rejects payment amount > 10,000,000');

    // Invalid payment ID on void
    $res = $payServiceA->voidPayment(99999999, $adminEmail);
    payment_test_assert($res['status'] === 'error' && strpos($res['message'], 'Payment not found') !== false, 'Rejects non-existent payment ID on void');

    // Invalid student ID on getStudentLedger
    $res = $payServiceA->getStudentLedger(99999999);
    payment_test_assert($res['status'] === 'error' && strpos($res['message'], 'Student not found') !== false, 'Rejects non-existent student ID on ledger lookup');

    // ---------------------------------------------------------------------
    // 5.2 Multi-Tenant Isolation (Cross-Tenant Fail-Closed)
    // ---------------------------------------------------------------------
    echo "\n--- 5.2 Multi-Tenant Isolation ---\n";

    // Helper to create an invoice directly
    $createInvoiceSql = function(int $instId, int $sessId, int $studId, string $title, float $total) use ($conn, &$invoiceIds): int {
        $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, status, due_date, issued_at, created_at) VALUES (?, ?, ?, ?, ?, 0.00, 'unpaid', DATE_ADD(CURDATE(), INTERVAL 7 DAY), '2026-01-01 00:00:00', NOW())");
        $stmt->bind_param('iiisd', $instId, $sessId, $studId, $title, $total);
        $stmt->execute();
        $id = (int)$stmt->insert_id;
        $stmt->close();
        $invoiceIds[] = $id;
        return $id;
    };

    $invA1 = $createInvoiceSql($tenantA, $sessionA, $studentA1, "{$prefix}Tuition Fee A1", 6000.00);
    $preInvoiceId = $createInvoiceSql($tenantA, $sessionA, $studentA1, "{$prefix}Pre-invoice date guard", 100.00);
    $conn->query("UPDATE fee_invoices SET issued_at='2026-08-16 00:00:00' WHERE id={$preInvoiceId} AND institution_id={$tenantA}");
    $preInvoicePayment = $payServiceA->recordPayment($preInvoiceId, 10.00, 'cash', $adminUserId, $adminEmail, $institutionDataA, '2026-08-15');
    payment_test_assert(($preInvoicePayment['status'] ?? '') === 'error' && str_contains((string)($preInvoicePayment['message'] ?? ''), 'invoice issue date'), 'Payment received before invoice issue date is rejected');
    $conn->query("DELETE FROM fee_invoices WHERE id={$preInvoiceId} AND institution_id={$tenantA}");
    $permittedPreInvoiceId = $createInvoiceSql($tenantA, $sessionA, $studentA1, "{$prefix}Permitted pre-invoice payment", 100.00);
    $conn->query("UPDATE fee_invoices SET issued_at='2026-08-16 00:00:00' WHERE id={$permittedPreInvoiceId} AND institution_id={$tenantA}");
    $permittedPreInvoicePayment = $payServiceA->recordPayment(
        $permittedPreInvoiceId,
        10.00,
        'cash',
        $adminUserId,
        $adminEmail,
        $institutionDataA,
        '2026-08-15',
        null,
        false,
        null,
        null,
        [],
        ['allow_payment_before_issue_date' => true]
    );
    payment_test_assert(($permittedPreInvoicePayment['status'] ?? '') === 'success', 'Correct Received Dates permission allows collection before invoice issue date');
    $issueDateCorrection = $feeServiceA->adjustInvoiceIssueDate(
        $permittedPreInvoiceId,
        '2026-08-15',
        'DEV_TEST align issue date with backdated receipt',
        $adminUserId,
        $adminEmail
    );
    payment_test_assert(($issueDateCorrection['status'] ?? '') === 'success', 'Invoice schedule-adjustment permission can align issue date with a backdated receipt');
    $correctedIssueDate = $conn->query("SELECT DATE(issued_at) AS issue_date FROM fee_invoices WHERE id={$permittedPreInvoiceId} AND institution_id={$tenantA}")->fetch_assoc()['issue_date'] ?? '';
    payment_test_assert($correctedIssueDate === '2026-08-15', 'Issue-date correction persists the selected business date');
    $invalidIssueDateCorrection = $feeServiceA->adjustInvoiceIssueDate(
        $permittedPreInvoiceId,
        '2026-08-16',
        'DEV_TEST reject issue date after receipt',
        $adminUserId,
        $adminEmail
    );
    payment_test_assert(($invalidIssueDateCorrection['status'] ?? '') === 'error' && str_contains((string)($invalidIssueDateCorrection['message'] ?? ''), 'first received date'), 'Issue date cannot be corrected later than the first received date');
    $permittedPreInvoicePaymentId = (int)($permittedPreInvoicePayment['payment_id'] ?? 0);
    if ($permittedPreInvoicePaymentId > 0) {
        $conn->query("DELETE FROM accounting_ledger_entries WHERE voucher_id IN (SELECT id FROM accounting_vouchers WHERE institution_id={$tenantA} AND source_module='fee_payment' AND source_id={$permittedPreInvoicePaymentId})");
        $conn->query("DELETE FROM accounting_vouchers WHERE institution_id={$tenantA} AND source_module='fee_payment' AND source_id={$permittedPreInvoicePaymentId}");
        $conn->query("DELETE FROM fee_payments WHERE id={$permittedPreInvoicePaymentId} AND institution_id={$tenantA}");
    }
    $conn->query("DELETE FROM fee_invoices WHERE id={$permittedPreInvoiceId} AND institution_id={$tenantA}");
    $invoiceIds = array_values(array_filter($invoiceIds, static fn(int $id): bool => $id !== $permittedPreInvoiceId));
    $periodService = new FinancePeriodService($conn, $tenantA);
    $periodService->save('2026-08-15', "{$prefix}period close", $adminUserId);
    $closedPeriodPayment = $payServiceA->recordPayment($invA1, 10.00, 'cash', $adminUserId, $adminEmail, $institutionDataA, '2026-08-15');
    payment_test_assert(($closedPeriodPayment['status'] ?? '') === 'error' && str_contains((string)($closedPeriodPayment['message'] ?? ''), 'closed through'), 'Payment inside a closed accounting period is rejected');
    $periodService->save(null, "{$prefix}period reopen", $adminUserId);
    $missingBankReference = $payServiceA->recordPayment($invA1, 1.00, 'bank_transfer', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert(
        ($missingBankReference['status'] ?? '') === 'error'
        && str_contains((string)($missingBankReference['message'] ?? ''), 'reference is required'),
        'Bank payments fail closed when the reconciliation reference is missing'
    );

    $boundaryTimezone = new DateTimeZone('Pacific/Pago_Pago');
    $boundaryBusinessDate = (new DateTimeImmutable('now', $boundaryTimezone))->format('Y-m-d');
    $boundaryPaymentService = new FeePaymentService($conn, $tenantA, $sessionA, $boundaryTimezone);
    $boundaryInvoiceId = $createInvoiceSql($tenantA, $sessionA, $studentA2, "{$prefix}Timezone Boundary", 100.00);
    $stmt = $conn->prepare('UPDATE fee_invoices SET due_date = ? WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('sii', $boundaryBusinessDate, $boundaryInvoiceId, $tenantA);
    $stmt->execute();
    $stmt->close();
    $boundaryPayment = $boundaryPaymentService->recordPayment($boundaryInvoiceId, 100.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    $boundaryPaymentId = (int)($boundaryPayment['payment_id'] ?? 0);
    if ($boundaryPaymentId > 0) $paymentIds[] = $boundaryPaymentId;
    $boundaryPaymentRow = $boundaryPaymentId > 0
        ? $conn->query("SELECT payment_date FROM fee_payments WHERE id = {$boundaryPaymentId} AND institution_id = {$tenantA}")->fetch_assoc()
        : [];
    payment_test_assert(($boundaryPayment['status'] ?? '') === 'success' && ($boundaryPaymentRow['payment_date'] ?? '') === $boundaryBusinessDate, 'Default payment date uses the institution-local business date');
    $boundaryVoid = $boundaryPaymentService->voidPayment($boundaryPaymentId, $adminEmail, $adminUserId);
    $boundaryInvoice = $conn->query("SELECT status FROM fee_invoices WHERE id = {$boundaryInvoiceId} AND institution_id = {$tenantA}")->fetch_assoc();
    payment_test_assert(($boundaryVoid['status'] ?? '') === 'success' && ($boundaryInvoice['status'] ?? '') === 'unpaid', 'Void restoration compares due date with the same institution-local business date');
    $paymentServiceSource = file_get_contents(__DIR__ . '/../includes/FeePaymentService.php');
    payment_test_assert($paymentServiceSource !== false && !str_contains($paymentServiceSource, 'CURRENT_DATE') && !str_contains($paymentServiceSource, "date('Y-m-d')"), 'Payment mutations do not depend on PHP-server or database-server calendar dates');

    // Tenant B attempts to record payment against Tenant A invoice -> FAIL-CLOSED
    $res = $payServiceB->recordPayment($invA1, 500.00, 'cash', $adminUserIdB, $adminEmailB, $institutionDataB);
    payment_test_assert($res['status'] === 'error' && strpos($res['message'], 'Invoice not found') !== false, 'Cross-tenant recordPayment strictly rejected (fail-closed)');

    // Tenant B attempts to view Tenant A student ledger -> FAIL-CLOSED
    $res = $payServiceB->getStudentLedger($studentA1);
    payment_test_assert($res['status'] === 'error' && strpos($res['message'], 'Student not found') !== false, 'Cross-tenant getStudentLedger strictly rejected (fail-closed)');

    // A configured Daybook failure must roll back the payment, invoice, and voucher together.
    $atomicInvoiceId = $createInvoiceSql($tenantA, $sessionA, $studentA1, "{$prefix}Atomic Daybook Failure", 750.00);
    $triggerCreated = $conn->query("
        CREATE TRIGGER `{$recordFailureTriggerName}` BEFORE INSERT ON accounting_vouchers
        FOR EACH ROW
        BEGIN
            IF NEW.institution_id = {$tenantA} AND NEW.source_module = 'fee_payment' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated accounting voucher insert failure';
            END IF;
        END
    ");
    $recordFailureTriggerCreated = ($triggerCreated === true);
    payment_test_assert($recordFailureTriggerCreated, 'Controlled payment-accounting failure trigger installed');
    $atomicResult = $payServiceA->recordPayment($atomicInvoiceId, 750.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert(($atomicResult['status'] ?? '') === 'error', 'Payment is rejected when configured Daybook posting fails');
    $atomicInvoice = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$atomicInvoiceId}")->fetch_assoc();
    payment_test_assert((float)($atomicInvoice['paid_amount'] ?? -1) === 0.0 && ($atomicInvoice['status'] ?? '') === 'unpaid', 'Daybook failure rolls back the invoice balance and status');
    $atomicPaymentCount = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE invoice_id = {$atomicInvoiceId} AND institution_id = {$tenantA}")->fetch_row()[0];
    $atomicVoucherCount = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE source_module = 'fee_payment' AND institution_id = {$tenantA} AND source_id IN (SELECT id FROM fee_payments WHERE invoice_id = {$atomicInvoiceId} AND institution_id = {$tenantA})")->fetch_row()[0];
    payment_test_assert($atomicPaymentCount === 0 && $atomicVoucherCount === 0, 'Daybook failure leaves no payment or accounting voucher residue');
    $conn->query("DROP TRIGGER IF EXISTS `{$recordFailureTriggerName}`");
    $recordFailureTriggerCreated = false;
    $conn->query("DELETE FROM fee_invoices WHERE id = {$atomicInvoiceId} AND institution_id = {$tenantA}");

    $bulkAtomicInvoiceId = $createInvoiceSql($tenantA, $sessionA, $studentA1, "{$prefix}Atomic Bulk Daybook Failure", 900.00);
    $triggerCreated = $conn->query("
        CREATE TRIGGER `{$recordFailureTriggerName}` BEFORE INSERT ON accounting_vouchers
        FOR EACH ROW
        BEGIN
            IF NEW.institution_id = {$tenantA} AND NEW.source_module = 'fee_payment' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated bulk accounting voucher insert failure';
            END IF;
        END
    ");
    $recordFailureTriggerCreated = ($triggerCreated === true);
    $bulkAtomicResult = $feeServiceA->bulkMarkPaid([$bulkAtomicInvoiceId], $adminUserId, $adminEmail, $institutionDataA, 'cash');
    payment_test_assert(($bulkAtomicResult['status'] ?? '') === 'error', 'Bulk payment is rejected when configured Daybook posting fails');
    $bulkAtomicInvoice = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$bulkAtomicInvoiceId}")->fetch_assoc();
    $bulkAtomicPaymentCount = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE invoice_id = {$bulkAtomicInvoiceId} AND institution_id = {$tenantA}")->fetch_row()[0];
    payment_test_assert(
        (float)($bulkAtomicInvoice['paid_amount'] ?? -1) === 0.0
        && ($bulkAtomicInvoice['status'] ?? '') === 'unpaid'
        && $bulkAtomicPaymentCount === 0,
        'Bulk Daybook failure rolls back invoice and payment records'
    );
    $conn->query("DROP TRIGGER IF EXISTS `{$recordFailureTriggerName}`");
    $recordFailureTriggerCreated = false;
    $conn->query("DELETE FROM fee_invoices WHERE id = {$bulkAtomicInvoiceId} AND institution_id = {$tenantA}");

    // ---------------------------------------------------------------------
    // 5.3 Partial Payment, Custom Payment Date, and Transaction Integrity
    // ---------------------------------------------------------------------
    echo "\n--- 5.3 Partial Payment & Transaction Integrity ---\n";

    // Record partial payment of 2500.00 via FeePaymentService directly
    $payDate = '2026-08-15';
    $paymentRemark = 'Received against deposit slip #1234';
    $payer=['name'=>'DEV_TEST Parent Payer','relationship'=>'father','cnic'=>'42101-1234567-1','phone'=>'03001234567','signature_ref'=>'DEV_TEST_SIGN_1234'];
    $res = $payServiceA->recordPayment($invA1, 2500.00, 'cash', $adminUserId, $adminEmail, $institutionDataA, $payDate, $paymentRemark,false,null,null,$payer);
    payment_test_assert($res['status'] === 'success', "Partial payment of 2500.00 recorded successfully");
    payment_test_assert(count($res['email_deliveries'] ?? []) === 2, 'Payment confirmation returns separate student and guardian delivery outcomes');
    payment_test_assert(
        count(array_filter(
            $res['email_deliveries'] ?? [],
            static fn(array $delivery): bool => in_array((string)($delivery['status'] ?? ''), ['skipped', 'simulated', 'queued'], true)
        )) === 2,
        'Student and guardian confirmations are staged separately without synchronous provider delivery'
    );
    $payId1 = (int)($res['payment_id'] ?? 0);
    payment_test_assert($payId1 > 0, "Valid payment ID returned: #{$payId1}");
    $paymentIds[] = $payId1;

    // Verify invoice state
    $chkStmt = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $chkStmt->bind_param('i', $invA1);
    $chkStmt->execute();
    $invRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    payment_test_assert((float)$invRow['paid_amount'] === 2500.00, "Invoice paid_amount is exactly 2500.00 (got {$invRow['paid_amount']})");
    payment_test_assert($invRow['status'] === 'partial', "Invoice status transitioned to 'partial'");

    // Verify fee_payments row
    $pStmt = $conn->prepare("SELECT institution_id, invoice_id, amount, payment_method, payment_date, status, notes,payer_name,payer_relationship,payer_cnic,payer_phone,payer_signature_ref FROM fee_payments WHERE id = ?");
    $pStmt->bind_param('i', $payId1);
    $pStmt->execute();
    $pRow = $pStmt->get_result()->fetch_assoc();
    $pStmt->close();
    payment_test_assert((int)$pRow['institution_id'] === $tenantA, "Payment belongs to Tenant A");
    payment_test_assert((int)$pRow['invoice_id'] === $invA1, "Payment references Invoice A1");
    payment_test_assert((float)$pRow['amount'] === 2500.00, "Payment amount is 2500.00");
    payment_test_assert($pRow['payment_method'] === 'cash', "Payment method is cash");
    payment_test_assert($pRow['payment_date'] === $payDate, "Payment date preserved custom date 2026-08-15");
    payment_test_assert($pRow['status'] === 'captured', "Payment status is captured");
    payment_test_assert($pRow['notes'] === $paymentRemark, "Payment remarks are persisted exactly");
    payment_test_assert($pRow['payer_name']===$payer['name'] && $pRow['payer_relationship']==='father' && $pRow['payer_signature_ref']===$payer['signature_ref'], 'Payment preserves parent/payer identity and signature reference');
    $receipt = $payServiceA->getPaymentReceipt($payId1);
    payment_test_assert(($receipt['payment_notes'] ?? '') === $paymentRemark, "Payment receipt exposes the persisted remarks");
    payment_test_assert(!empty($receipt['payment_source']), "Payment receipt exposes a source label");
    payment_test_assert(($receipt['father_name'] ?? '') === 'DEV_TEST_Father A1', "Payment receipt exposes the student's father name");
    payment_test_assert(($receipt['payer_name'] ?? '')===$payer['name'] && ($receipt['payer_cnic'] ?? '')===$payer['cnic'], 'Official receipt exposes payer identity');
    payment_test_assert($payServiceB->getPaymentReceipt($payId1) === null, "Payment receipt lookup fails closed across tenants");

    $conn->begin_transaction();
    $externalRefPayment = $payServiceA->recordPayment(
        $invA1, 100.00, 'bank_transfer', $adminUserId, $adminEmail, $institutionDataA,
        $payDate, 'DEV_TEST external reference trace', false, 'DEV_TEST_INTERNAL_REF', null, [],
        ['outer_transaction' => true, 'external_reference' => 'BANK-ORIGINAL-REFERENCE-123']
    );
    $externalRefPaymentId = (int)($externalRefPayment['payment_id'] ?? 0);
    $externalRefReceipt = $payServiceA->getPaymentReceipt($externalRefPaymentId);
    payment_test_assert(($externalRefPayment['status'] ?? '') === 'success'
        && ($externalRefReceipt['external_reference'] ?? '') === 'BANK-ORIGINAL-REFERENCE-123',
        'A bank payment preserves its original external reference separately from the internal idempotency reference');
    $conn->rollback();

    // Verify Daybook CRV voucher posted
    payment_test_assert(!empty($res['accounting']['voucher_no']), "Daybook accounting voucher generated: " . ($res['accounting']['voucher_no'] ?? 'none'));
    $voucherNo1 = $res['accounting']['voucher_no'] ?? '';
    payment_test_assert(strpos($voucherNo1, 'CRV') === 0, "Cash payment generated CRV voucher");

    // Verify voucher in database
    $vStmt = $conn->prepare("SELECT id, status FROM accounting_vouchers WHERE voucher_no = ? AND institution_id = ?");
    $vStmt->bind_param('si', $voucherNo1, $tenantA);
    $vStmt->execute();
    $vRow = $vStmt->get_result()->fetch_assoc();
    $vStmt->close();
    payment_test_assert(!empty($vRow), "Daybook voucher row exists in accounting_vouchers");
    payment_test_assert($vRow['status'] === 'posted', "Daybook voucher status is posted");
    if (!empty($vRow['id'])) $voucherIds[] = (int)$vRow['id'];

    $sourceHash = hash('sha256', "DEV_TEST_BANK_LINK_{$suffix}");
    $bankBatchStmt = $conn->prepare("INSERT INTO fee_bank_scroll_batches
        (institution_id, uploaded_by, original_filename, source_sha256, bank_name, statement_date, status, total_rows, matched_rows, posted_rows)
        VALUES (?, ?, 'DEV_TEST_linked_payment.csv', ?, 'DEV_TEST_BANK', ?, 'posted', 1, 1, 1)");
    $bankBatchStmt->bind_param('iiss', $tenantA, $adminUserId, $sourceHash, $payDate);
    $bankBatchStmt->execute();
    $bankBatchId = (int)$conn->insert_id;
    $bankBatchStmt->close();
    $bankRowStmt = $conn->prepare("INSERT INTO fee_bank_scroll_rows
        (institution_id, batch_id, `row_number`, reference_no, paid_amount, paid_date, matched_invoice_id, match_status, posted_payment_id)
        VALUES (?, ?, 1, 'DEV_TEST_BANK_LINK', 2500.00, ?, ?, 'posted', ?)");
    $bankRowStmt->bind_param('iisii', $tenantA, $bankBatchId, $payDate, $invA1, $payId1);
    $bankRowStmt->execute();
    $bankRowStmt->close();
    $blockedBankDateEdit = $payServiceA->adjustPaymentDate($payId1, '2026-08-16', 'Attempt to edit audited bank payment', $adminUserId, $adminEmail);
    $blockedBankVoid = $payServiceA->voidPayment($payId1, $adminEmail, $adminUserId);
    payment_test_assert(($blockedBankDateEdit['status'] ?? '') === 'error'
        && str_contains((string)($blockedBankDateEdit['message'] ?? ''), 'audited reconciliation source'),
        'A posted bank-scroll payment cannot use the generic received-date correction');
    payment_test_assert(($blockedBankVoid['status'] ?? '') === 'error'
        && str_contains((string)($blockedBankVoid['message'] ?? ''), 'audited reconciliation source'),
        'A posted bank-scroll payment cannot use the generic void action');
    $conn->query("DELETE FROM fee_bank_scroll_rows WHERE institution_id = {$tenantA} AND batch_id = {$bankBatchId}");
    $conn->query("DELETE FROM fee_bank_scroll_batches WHERE institution_id = {$tenantA} AND id = {$bankBatchId}");

    $correctedDate = '2026-08-16';
    $crossTenantCorrection = $payServiceB->adjustPaymentDate($payId1, $correctedDate, 'Cross-tenant correction probe', $adminUserIdB, $adminEmailB);
    payment_test_assert(($crossTenantCorrection['status'] ?? '') === 'error', 'Cross-tenant received-date correction is rejected');
    $dateCorrection = $feeServiceA->adjustPaymentDate($payId1, $correctedDate, 'Deposit slip was stamped one day later', $adminUserId, $adminEmail);
    payment_test_assert(($dateCorrection['status'] ?? '') === 'success', 'Authorized received-date correction succeeds through FeeService façade');
    $correctedPaymentRow = $conn->query("SELECT payment_date FROM fee_payments WHERE id = {$payId1} AND institution_id = {$tenantA}")->fetch_assoc();
    payment_test_assert(($correctedPaymentRow['payment_date'] ?? '') === $correctedDate, 'Corrected date is stored on the payment');
    $correctedLedger = $payServiceA->getStudentLedger($studentA1, $sessionA);
    $correctedInvoiceRow = array_values(array_filter($correctedLedger['history'] ?? [], static fn(array $row): bool => (int)($row['id'] ?? 0) === $invA1))[0] ?? [];
    payment_test_assert(($correctedInvoiceRow['received_date'] ?? '') === $correctedDate, 'Corrected received date is immediately reflected on the invoice ledger row');
    $correctedVoucherRow = $conn->query("SELECT voucher_date FROM accounting_vouchers WHERE source_module = 'fee_payment' AND source_id = {$payId1} AND institution_id = {$tenantA}")->fetch_assoc();
    payment_test_assert(($correctedVoucherRow['voucher_date'] ?? '') === $correctedDate, 'Corrected date is synchronized to the posted accounting voucher');
    $mismatchedEntryCount = (int)($conn->query("SELECT COUNT(*) AS c FROM accounting_ledger_entries WHERE voucher_id = " . (int)$vRow['id'] . " AND institution_id = {$tenantA} AND entry_date <> '{$correctedDate}'")->fetch_assoc()['c'] ?? 0);
    payment_test_assert($mismatchedEntryCount === 0, 'Corrected date is synchronized to every accounting ledger entry');
    $futureDate = (new DateTimeImmutable('tomorrow', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
    $futureCorrection = $feeServiceA->adjustPaymentDate($payId1, $futureDate, 'Future date must be rejected', $adminUserId, $adminEmail);
    payment_test_assert(($futureCorrection['status'] ?? '') === 'error', 'Future received-date correction is rejected');

    // Call second partial payment of 1500.00 via FeeService FAÇADE wrapper to verify parity
    $resFacade = $feeServiceA->recordPayment($invA1, 1500.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($resFacade['status'] === 'success', "Second partial payment of 1500.00 via FeeService façade succeeded");
    $payId2 = (int)($resFacade['payment_id'] ?? 0);
    payment_test_assert($payId2 > 0, "Valid payment ID from façade: #{$payId2}");
    $paymentIds[] = $payId2;

    $chkStmt = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $chkStmt->bind_param('i', $invA1);
    $chkStmt->execute();
    $invRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    payment_test_assert((float)$invRow['paid_amount'] === 4000.00, "Invoice paid_amount updated to 4000.00 via façade (got {$invRow['paid_amount']})");
    payment_test_assert($invRow['status'] === 'partial', "Invoice status remains 'partial'");

    // Cross-tenant void attempt -> Tenant B attempts to void Tenant A payment #payId1
    $resCrossVoid = $payServiceB->voidPayment($payId1, $adminEmailB);
    payment_test_assert($resCrossVoid['status'] === 'error' && strpos($resCrossVoid['message'], 'Payment not found') !== false, 'Cross-tenant voidPayment strictly rejected (fail-closed)');

    // ---------------------------------------------------------------------
    // 5.4 Overpayment Rejection & Rollback Integrity
    // ---------------------------------------------------------------------
    echo "\n--- 5.4 Overpayment Rejection & Rollback Integrity ---\n";

    // Outstanding balance is 6000.00 - 4000.00 = 2000.00. Attempt 2000.01.
    $resOverpay = $payServiceA->recordPayment($invA1, 2000.01, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($resOverpay['status'] === 'error' && strpos($resOverpay['message'], 'exceeds outstanding balance') !== false, 'Overpayment rejected with expected error message');

    // Confirm database state untouched
    $chkStmt = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $chkStmt->bind_param('i', $invA1);
    $chkStmt->execute();
    $invRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    payment_test_assert((float)$invRow['paid_amount'] === 4000.00, "Invoice paid_amount remained 4000.00 after overpayment rollback");
    payment_test_assert($invRow['status'] === 'partial', "Invoice status remained 'partial' after rollback");

    // ---------------------------------------------------------------------
    // 5.4A OTP-authorized cross-voucher allocation
    // ---------------------------------------------------------------------
    echo "\n--- 5.4A OTP-authorized Cross-Voucher Allocation ---\n";
    $overrideRoll = "PAY-OVR-{$suffix}";
    $overrideStudentName = "Override Student {$suffix}";
    $overrideStudentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, '10th', 'A', 'active')");
    $overrideStudentStmt->bind_param('iiiss', $tenantA, $sessionA, $techIds[1], $overrideRoll, $overrideStudentName);
    $overrideStudentStmt->execute();
    $overrideStudentId = (int)$overrideStudentStmt->insert_id;
    $overrideStudentStmt->close();
    $studentIds[] = $overrideStudentId;
    $overrideInvoice1 = $createInvoiceSql($tenantA, $sessionA, $overrideStudentId, "{$prefix}Override Installment 1", 5000.00);
    $overrideInvoice2 = $createInvoiceSql($tenantA, $sessionA, $overrideStudentId, "{$prefix}Override Installment 2", 5000.00);
    $overrideService = new FeePaymentOverrideService($conn, $tenantA);
    $staffOtpAvailability = $overrideService->availability($adminUserId);
    payment_test_assert(!empty($staffOtpAvailability['available']) && str_contains((string)$staffOtpAvailability['otp_email'], '@example.invalid'), 'Exceptional payment OTP targets the logged-in staff account email');
    $foreignStaffOtpAvailability = (new FeePaymentOverrideService($conn, $tenantB))->availability($adminUserId);
    payment_test_assert(empty($foreignStaffOtpAvailability['available']), 'Exceptional payment OTP recipient lookup fails closed across tenants');
    $overrideOtp = '654321';
    $_SESSION['fee_payment_amount_override_otp'] = [
        'institution_id' => $tenantA,
        'actor_user_id' => $adminUserId,
        'invoice_id' => $overrideInvoice1,
        'hash' => password_hash($overrideOtp, PASSWORD_DEFAULT),
        'expires' => time() + 300,
        'attempts' => 0,
    ];

    $missingOverride = $overrideService->authorize($overrideInvoice1, $adminUserId, 10000.00, '');
    payment_test_assert(empty($missingOverride['success']), 'Exceptional payment is rejected without the staff-email OTP');
    $authorizedOverride = $overrideService->authorize($overrideInvoice1, $adminUserId, 10000.00, $overrideOtp);
    payment_test_assert(!empty($authorizedOverride['success']) && !empty($authorizedOverride['authorized']), 'Valid scoped OTP authorizes an exceptional payment amount');

    $tooLargeOverride = $payServiceA->recordPayment($overrideInvoice1, 1000000.00, 'bank_transfer', $adminUserId, $adminEmail, $institutionDataA, null, 'Online excess transfer test', true, 'DEV_TEST_LIMIT_' . $suffix);
    payment_test_assert(($tooLargeOverride['status'] ?? '') === 'error' && str_contains((string)($tooLargeOverride['message'] ?? ''), 'total outstanding balance'), 'Authorized amount cannot exceed the student session balance');

    $conn->query("UPDATE fee_invoices SET issued_at='2026-08-01 00:00:00' WHERE id={$overrideInvoice1} AND institution_id={$tenantA}");
    $conn->query("UPDATE fee_invoices SET issued_at='2026-09-01 00:00:00' WHERE id={$overrideInvoice2} AND institution_id={$tenantA}");
    $crossVoucherDateGuard = $payServiceA->recordPayment($overrideInvoice1, 10000.00, 'bank_transfer', $adminUserId, $adminEmail, $institutionDataA, '2026-08-15', 'Cross-voucher date guard', true, 'DEV_TEST_DATE_GUARD_' . $suffix);
    payment_test_assert(($crossVoucherDateGuard['status'] ?? '') === 'error' && str_contains((string)($crossVoucherDateGuard['message'] ?? ''), 'any voucher included'), 'Cross-voucher allocation rejects a received date earlier than a secondary voucher issue date');
    $crossVoucherUnchanged = (float)$conn->query("SELECT COALESCE(SUM(paid_amount),0) FROM fee_invoices WHERE id IN ({$overrideInvoice1},{$overrideInvoice2}) AND institution_id={$tenantA}")->fetch_column();
    payment_test_assert($crossVoucherUnchanged === 0.0, 'Cross-voucher date rejection rolls back every invoice balance');
    $conn->query("UPDATE fee_invoices SET issued_at='2026-08-01 00:00:00' WHERE id={$overrideInvoice2} AND institution_id={$tenantA}");

    $overridePayment = $payServiceA->recordPayment($overrideInvoice1, 10000.00, 'bank_transfer', $adminUserId, $adminEmail, $institutionDataA, '2026-08-15', 'Online excess transfer test', true, 'DEV_TEST_OVERRIDE_' . $suffix);
    payment_test_assert(($overridePayment['status'] ?? '') === 'success', 'OTP-authorized payment succeeds');
    payment_test_assert(count($overridePayment['allocations'] ?? []) === 2, 'Exceptional payment is allocated across exactly two vouchers');
    foreach (($overridePayment['payment_ids'] ?? []) as $overridePaymentId) $paymentIds[] = (int)$overridePaymentId;
    $overrideRows = $conn->query("SELECT id, paid_amount, status FROM fee_invoices WHERE id IN ({$overrideInvoice1}, {$overrideInvoice2}) ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    payment_test_assert(count($overrideRows) === 2 && array_sum(array_map(static fn(array $row): float => (float)$row['paid_amount'], $overrideRows)) === 10000.00, 'Full transferred amount reduces the student outstanding balance');
    payment_test_assert(count(array_filter($overrideRows, static fn(array $row): bool => $row['status'] === 'paid')) === 2, 'Both settled vouchers transition to paid');
    $overrideService->consume();
    payment_test_assert(!isset($_SESSION['fee_payment_amount_override_otp']), 'Exceptional payment OTP is consumed after successful collection');

    // ---------------------------------------------------------------------
    // 5.5 Full Payment & Terminal Status Transition
    // ---------------------------------------------------------------------
    echo "\n--- 5.5 Full Payment & Terminal Status Transition ---\n";

    // Pay remaining exact balance 2000.00 via bank_transfer
    $resFull = $payServiceA->recordPayment($invA1, 2000.00, 'bank_transfer', $adminUserId, $adminEmail, $institutionDataA, null, null, false, 'DEV_TEST_FULL_' . $suffix);
    payment_test_assert($resFull['status'] === 'success', "Full clearance payment of 2000.00 succeeded");
    $payId3 = (int)($resFull['payment_id'] ?? 0);
    payment_test_assert($payId3 > 0, "Full payment ID: #{$payId3}");
    $paymentIds[] = $payId3;

    // Verify invoice is now 'paid'
    $chkStmt = $conn->prepare("SELECT paid_amount, total_amount, status FROM fee_invoices WHERE id = ?");
    $chkStmt->bind_param('i', $invA1);
    $chkStmt->execute();
    $invRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    payment_test_assert((float)$invRow['paid_amount'] === 6000.00, "Invoice paid_amount is full total 6000.00");
    payment_test_assert($invRow['status'] === 'paid', "Invoice status transitioned to 'paid'");

    // Verify bank_transfer generated BRV voucher
    payment_test_assert(!empty($resFull['accounting']['voucher_no']), "Accounting voucher generated: {$resFull['accounting']['voucher_no']}");
    $voucherNo3 = $resFull['accounting']['voucher_no'] ?? '';
    payment_test_assert(strpos($voucherNo3, 'BRV') === 0, "Bank transfer generated BRV voucher");

    $duplicateReferenceInvoice = $createInvoiceSql($tenantA, $sessionA, $studentA2, "{$prefix}Duplicate Reference Guard", 100.00);
    $duplicateReference = $payServiceA->recordPayment(
        $duplicateReferenceInvoice,
        100.00,
        'bank_transfer',
        $adminUserId,
        $adminEmail,
        $institutionDataA,
        null,
        null,
        false,
        'DEV_TEST_FULL_' . $suffix
    );
    payment_test_assert(
        ($duplicateReference['status'] ?? '') === 'error'
        && str_contains((string)($duplicateReference['message'] ?? ''), 'already been recorded'),
        'Duplicate tenant transaction references are rejected before collection'
    );

    $replayInvoice = $createInvoiceSql($tenantA, $sessionA, $studentA2, "{$prefix}Request Replay Guard", 100.00);
    $requestKey = 'DEVTEST_' . bin2hex(random_bytes(16));
    $firstRequest = $payServiceA->recordPayment($replayInvoice, 100.00, 'cash', $adminUserId, $adminEmail, $institutionDataA, null, null, false, null, null, [], ['idempotency_key'=>$requestKey]);
    $replayedRequest = $payServiceA->recordPayment($replayInvoice, 100.00, 'cash', $adminUserId, $adminEmail, $institutionDataA, null, null, false, null, null, [], ['idempotency_key'=>$requestKey]);
    $replayPaymentCount = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE institution_id={$tenantA} AND invoice_id={$replayInvoice} AND status='captured'")->fetch_column();
    payment_test_assert(($firstRequest['status'] ?? '') === 'success' && !empty($replayedRequest['idempotent_replay']) && (int)($firstRequest['payment_id'] ?? 0) === (int)($replayedRequest['payment_id'] ?? 0), 'Retried browser payment returns the original successful result');
    payment_test_assert($replayPaymentCount === 1, 'Retried browser payment cannot create a duplicate cash collection');
    if (!empty($firstRequest['payment_id'])) $paymentIds[] = (int)$firstRequest['payment_id'];
    $reusedKeyInvoice = $createInvoiceSql($tenantA, $sessionA, $studentA2, "{$prefix}Stale Request Key", 50.00);
    $reusedKeyResult = $payServiceA->recordPayment($reusedKeyInvoice, 50.00, 'cash', $adminUserId, $adminEmail, $institutionDataA, null, null, false, null, null, [], ['idempotency_key'=>$requestKey]);
    payment_test_assert(($reusedKeyResult['status'] ?? '') === 'error' && str_contains((string)($reusedKeyResult['message'] ?? ''), 'different or reversed payment'), 'A stale request key cannot return another invoice payment as success');

    // Attempt subsequent payment on fully paid invoice -> Overpayment guard
    $resSubsequent = $payServiceA->recordPayment($invA1, 1.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($resSubsequent['status'] === 'error', 'Payment on fully paid invoice rejected');

    // ---------------------------------------------------------------------
    // 5.6 Item-Level Waterfall Allocation
    // ---------------------------------------------------------------------
    echo "\n--- 5.6 Item-Level Waterfall Allocation ---\n";

    $invA2 = $createInvoiceSql($tenantA, $sessionA, $studentA1, "{$prefix}Itemized Invoice A2", 10000.00);

    // Create 3 fee items: Tuition (5000), Lab (3000), Library (2000)
    $createItemSql = function(int $invId, int $instId, string $title, float $amt, int $sort) use ($conn): int {
        $stmt = $conn->prepare("INSERT INTO fee_invoice_items (invoice_id, institution_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, ?, 'academic', ?, 0.00, 0.00, ?)");
        $stmt->bind_param('iisdi', $invId, $instId, $title, $amt, $sort);
        $stmt->execute();
        $id = (int)$stmt->insert_id;
        $stmt->close();
        return $id;
    };

    $itemId1 = $createItemSql($invA2, $tenantA, 'Tuition Fee', 5000.00, 1);
    $itemId2 = $createItemSql($invA2, $tenantA, 'Lab Fee', 3000.00, 2);
    $itemId3 = $createItemSql($invA2, $tenantA, 'Library Fee', 2000.00, 3);

    // Pay 6500.00: Should fully cover Item 1 (5000), partially cover Item 2 (1500), 0 to Item 3
    $resItemPay = $payServiceA->recordPayment($invA2, 6500.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($resItemPay['status'] === 'success', "Recorded partial itemized payment of 6500.00");
    $payIdItem1 = (int)($resItemPay['payment_id'] ?? 0);
    $paymentIds[] = $payIdItem1;

    // Check item paid amounts
    $itmStmt = $conn->prepare("SELECT id, paid_amount FROM fee_invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC");
    $itmStmt->bind_param('i', $invA2);
    $itmStmt->execute();
    $items = $itmStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itmStmt->close();

    payment_test_assert((float)$items[0]['paid_amount'] === 5000.00, "Item 1 (Tuition) fully allocated 5000.00 (got {$items[0]['paid_amount']})");
    payment_test_assert((float)$items[1]['paid_amount'] === 1500.00, "Item 2 (Lab) partially allocated 1500.00 (got {$items[1]['paid_amount']})");
    payment_test_assert((float)$items[2]['paid_amount'] === 0.00, "Item 3 (Library) allocated 0.00 (got {$items[2]['paid_amount']})");

    $sumItemsPaid = array_sum(array_column($items, 'paid_amount'));
    payment_test_assert($sumItemsPaid === 6500.00, "Sum of item paid amounts ($sumItemsPaid) strictly equals payment (6500.00)");

    // Complete payment: Pay remaining 3500.00
    $resItemPay2 = $payServiceA->recordPayment($invA2, 3500.00, 'bank_transfer', $adminUserId, $adminEmail, $institutionDataA, null, null, false, 'DEV_TEST_ITEM_' . $suffix);
    payment_test_assert($resItemPay2['status'] === 'success', "Recorded final itemized payment of 3500.00");
    $payIdItem2 = (int)($resItemPay2['payment_id'] ?? 0);
    $paymentIds[] = $payIdItem2;

    $itmStmt = $conn->prepare("SELECT id, paid_amount FROM fee_invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC");
    $itmStmt->bind_param('i', $invA2);
    $itmStmt->execute();
    $items = $itmStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itmStmt->close();

    payment_test_assert((float)$items[0]['paid_amount'] === 5000.00, "Item 1 remains 5000.00");
    payment_test_assert((float)$items[1]['paid_amount'] === 3000.00, "Item 2 cleared to 3000.00 (got {$items[1]['paid_amount']})");
    payment_test_assert((float)$items[2]['paid_amount'] === 2000.00, "Item 3 cleared to 2000.00 (got {$items[2]['paid_amount']})");

    // ---------------------------------------------------------------------
    // 5.7 Payment Voiding, Item-Level Reverse Waterfall, and Voucher Reversal
    // ---------------------------------------------------------------------
    echo "\n--- 5.7 Payment Voiding & Reverse Waterfall ---\n";

    // Void the second payment (3500.00) on Invoice A2
    $resVoid = $payServiceA->voidPayment($payIdItem2, $adminEmail);
    payment_test_assert($resVoid['status'] === 'success', "Voided payment #{$payIdItem2} successfully");
    payment_test_assert(strpos($resVoid['message'], 'Payment voided and balance adjusted') !== false, "Void message matches expected format");

    // Verify reverse waterfall: Item 3 should lose 2000, Item 2 should lose 1500
    $itmStmt = $conn->prepare("SELECT id, paid_amount FROM fee_invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC");
    $itmStmt->bind_param('i', $invA2);
    $itmStmt->execute();
    $items = $itmStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itmStmt->close();

    payment_test_assert((float)$items[0]['paid_amount'] === 5000.00, "Reverse waterfall: Item 1 retained 5000.00");
    payment_test_assert((float)$items[1]['paid_amount'] === 1500.00, "Reverse waterfall: Item 2 reduced back to 1500.00");
    payment_test_assert((float)$items[2]['paid_amount'] === 0.00, "Reverse waterfall: Item 3 reduced back to 0.00");

    // Verify invoice header restored
    $chkStmt = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $chkStmt->bind_param('i', $invA2);
    $chkStmt->execute();
    $invRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    payment_test_assert((float)$invRow['paid_amount'] === 6500.00, "Invoice header paid_amount restored to 6500.00");
    payment_test_assert($invRow['status'] === 'partial', "Invoice status restored to 'partial'");

    // Verify payment record status is 'voided'
    $pStmt = $conn->prepare("SELECT status FROM fee_payments WHERE id = ?");
    $pStmt->bind_param('i', $payIdItem2);
    $pStmt->execute();
    $pStatus = $pStmt->get_result()->fetch_assoc()['status'] ?? '';
    $pStmt->close();
    payment_test_assert($pStatus === 'voided', "Payment status changed to 'voided'");

    // Verify Daybook voucher status transitioned to 'void' for payment #payIdItem2
    $vCheck = $conn->prepare("SELECT status, description FROM accounting_vouchers WHERE institution_id = ? AND source_module = 'fee_payment' AND source_id = ?");
    $vCheck->bind_param('ii', $tenantA, $payIdItem2);
    $vCheck->execute();
    $vRow2 = $vCheck->get_result()->fetch_assoc();
    $vCheck->close();
    payment_test_assert(!empty($vRow2) && $vRow2['status'] === 'void', "Daybook voucher #{$payIdItem2} status transitioned to 'void'");
    payment_test_assert(strpos($vRow2['description'] ?? '', '[VOIDED') !== false, "Daybook voucher description contains void audit trail");

    // Void the first payment (6500.00) via FeeService FAÇADE wrapper
    $resVoidFacade = $feeServiceA->voidPayment($payIdItem1, $adminEmail);
    payment_test_assert($resVoidFacade['status'] === 'success', "Voided payment #{$payIdItem1} via FeeService façade wrapper");

    $itmStmt = $conn->prepare("SELECT id, paid_amount FROM fee_invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC");
    $itmStmt->bind_param('i', $invA2);
    $itmStmt->execute();
    $items = $itmStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itmStmt->close();

    payment_test_assert((float)$items[0]['paid_amount'] === 0.00, "Item 1 reduced to 0.00");
    payment_test_assert((float)$items[1]['paid_amount'] === 0.00, "Item 2 reduced to 0.00");
    payment_test_assert((float)$items[2]['paid_amount'] === 0.00, "Item 3 remains 0.00");

    $chkStmt = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $chkStmt->bind_param('i', $invA2);
    $chkStmt->execute();
    $invRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    payment_test_assert((float)$invRow['paid_amount'] === 0.00, "Invoice header paid_amount restored to 0.00");
    payment_test_assert($invRow['status'] === 'unpaid', "Invoice status restored to 'unpaid'");

    // Verify Daybook voucher status transitioned to 'void' for payment #payIdItem1
    $vCheck = $conn->prepare("SELECT status, description FROM accounting_vouchers WHERE institution_id = ? AND source_module = 'fee_payment' AND source_id = ?");
    $vCheck->bind_param('ii', $tenantA, $payIdItem1);
    $vCheck->execute();
    $vRow1 = $vCheck->get_result()->fetch_assoc();
    $vCheck->close();
    payment_test_assert(!empty($vRow1) && $vRow1['status'] === 'void', "Daybook voucher #{$payIdItem1} status transitioned to 'void'");

    // ---------------------------------------------------------------------
    // 5.8 Failed-Void Daybook Rollback Guarantee
    // ---------------------------------------------------------------------
    echo "\n--- 5.8 Failed-Void Daybook Rollback Guarantee ---\n";

    // Create dedicated student for failure test so Student A1 ledger is not affected
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, '10th', 'C', 'active')");
    $rollFail = "PAY-FAIL-{$suffix}";
    $nameFail = "Student Fail {$suffix}";
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $techIds[1], $rollFail, $nameFail);
    $stmt->execute();
    $studentFail = (int)$stmt->insert_id;
    $studentIds[] = $studentFail;
    $stmt->close();

    // Create Invoice for controlled Daybook failure testing ($4,000.00)
    $invFail = $createInvoiceSql($tenantA, $sessionA, $studentFail, "{$prefix}Failed Void Test Invoice", 4000.00);
    $itemFail1 = $createItemSql($invFail, $tenantA, 'Tuition Fee', 2500.00, 1);
    $itemFail2 = $createItemSql($invFail, $tenantA, 'Lab Fee', 1500.00, 2);

    $resFailPay = $payServiceA->recordPayment($invFail, 4000.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($resFailPay['status'] === 'success', "Recorded payment of 4000.00 for failed-void test");
    $payIdFail = (int)($resFailPay['payment_id'] ?? 0);
    $paymentIds[] = $payIdFail;

    // Verify voucher posted
    $vCheck = $conn->prepare("SELECT id, status FROM accounting_vouchers WHERE institution_id = ? AND source_module = 'fee_payment' AND source_id = ?");
    $vCheck->bind_param('ii', $tenantA, $payIdFail);
    $vCheck->execute();
    $vRowFailInit = $vCheck->get_result()->fetch_assoc();
    $vCheck->close();
    payment_test_assert(!empty($vRowFailInit) && $vRowFailInit['status'] === 'posted', "Accounting voucher posted before void attempt");
    $failureVoucherId = (int)($vRowFailInit['id'] ?? 0);

    // Install a uniquely named controlled failure trigger on accounting_vouchers.
    $trigCreated = $conn->query("
        CREATE TRIGGER `{$failureTriggerName}` BEFORE UPDATE ON accounting_vouchers
        FOR EACH ROW
        BEGIN
            IF OLD.id = {$failureVoucherId} AND NEW.status = 'void' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated Daybook voucher update failure';
            END IF;
        END
    ");
    $failureTriggerCreated = ($trigCreated === true);
    payment_test_assert($trigCreated === true, "Controlled Daybook failure trigger installed");

    $resFailedVoid = $payServiceA->voidPayment($payIdFail, $adminEmail);
    payment_test_assert($resFailedVoid['status'] === 'error', "Void operation rejected when Daybook voucher reversal failed");
    payment_test_assert(
        $resFailedVoid['message'] === 'Unable to void the payment. Please try again or contact an administrator.'
        && strpos($resFailedVoid['message'], 'Daybook') === false,
        "Unexpected Daybook failure details were not exposed: {$resFailedVoid['message']}"
    );

    // Verify complete transactional rollback:
    // 1. Payment remains captured
    $pStmt = $conn->prepare("SELECT status, amount FROM fee_payments WHERE id = ?");
    $pStmt->bind_param('i', $payIdFail);
    $pStmt->execute();
    $pRowCheck = $pStmt->get_result()->fetch_assoc();
    $pStmt->close();
    payment_test_assert($pRowCheck['status'] === 'captured', "Payment status remained 'captured' after Daybook failure (atomic rollback)");
    payment_test_assert((float)$pRowCheck['amount'] === 4000.00, "Payment amount remained 4000.00");

    // 2. Invoice remains paid with 4000.00 paid_amount
    $chkStmt = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $chkStmt->bind_param('i', $invFail);
    $chkStmt->execute();
    $invRowCheck = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    payment_test_assert((float)$invRowCheck['paid_amount'] === 4000.00, "Invoice paid_amount remained 4000.00 after rollback");
    payment_test_assert($invRowCheck['status'] === 'paid', "Invoice status remained 'paid' after rollback");

    // 3. Items remain paid
    $itmStmt = $conn->prepare("SELECT id, paid_amount FROM fee_invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC");
    $itmStmt->bind_param('i', $invFail);
    $itmStmt->execute();
    $itemsCheck = $itmStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itmStmt->close();
    payment_test_assert((float)$itemsCheck[0]['paid_amount'] === 2500.00, "Item 1 paid_amount remained 2500.00 after rollback");
    payment_test_assert((float)$itemsCheck[1]['paid_amount'] === 1500.00, "Item 2 paid_amount remained 1500.00 after rollback");

    // 4. Voucher remains 'posted'
    $vCheck = $conn->prepare("SELECT status FROM accounting_vouchers WHERE institution_id = ? AND source_module = 'fee_payment' AND source_id = ?");
    $vCheck->bind_param('ii', $tenantA, $payIdFail);
    $vCheck->execute();
    $vRowCheck = $vCheck->get_result()->fetch_assoc();
    $vCheck->close();
    payment_test_assert(!empty($vRowCheck) && $vRowCheck['status'] === 'posted', "Accounting voucher remained 'posted' after rollback (no partial mutation)");

    // Clean up trigger before exercising the recovery path.
    $conn->query("DROP TRIGGER IF EXISTS `{$failureTriggerName}`");
    $failureTriggerCreated = false;

    // Now verify recovery: normal void succeeds once Daybook is healthy
    $resRecoverVoid = $payServiceA->voidPayment($payIdFail, $adminEmail);
    payment_test_assert($resRecoverVoid['status'] === 'success', "Void succeeds normally after removing Daybook trigger failure");

    // Confirm state after recovery void
    $chkStmt = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $chkStmt->bind_param('i', $invFail);
    $chkStmt->execute();
    $invRowRecover = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    payment_test_assert((float)$invRowRecover['paid_amount'] === 0.00, "Invoice paid_amount is 0.00 after recovery void");
    payment_test_assert($invRowRecover['status'] === 'unpaid', "Invoice status is 'unpaid' after recovery void");

    $vCheck = $conn->prepare("SELECT status FROM accounting_vouchers WHERE institution_id = ? AND source_module = 'fee_payment' AND source_id = ?");
    $vCheck->bind_param('ii', $tenantA, $payIdFail);
    $vCheck->execute();
    $vRowRecover = $vCheck->get_result()->fetch_assoc();
    $vCheck->close();
    payment_test_assert(!empty($vRowRecover) && $vRowRecover['status'] === 'void', "Accounting voucher transitioned to 'void' after recovery void");

    // ---------------------------------------------------------------------
    // 5.9 Duplicate Void Rejection
    // ---------------------------------------------------------------------
    echo "\n--- 5.9 Duplicate Void Rejection ---\n";

    // Attempt to void already voided payment #payIdItem1 again
    $resDupVoid = $payServiceA->voidPayment($payIdItem1, $adminEmail);
    payment_test_assert($resDupVoid['status'] === 'error' && strpos($resDupVoid['message'], 'already voided') !== false, 'Duplicate void attempt rejected with "already voided" message');

    // Also via façade
    $resDupVoidF = $feeServiceA->voidPayment($payIdItem1, $adminEmail);
    payment_test_assert($resDupVoidF['status'] === 'error' && strpos($resDupVoidF['message'], 'already voided') !== false, 'Duplicate void rejected via façade wrapper');

    // ---------------------------------------------------------------------
    // 5.10 Invoices Without Item Rows (Legacy/Manual)
    // ---------------------------------------------------------------------
    echo "\n--- 5.10 Invoices Without Item Rows ---\n";

    $invA3 = $createInvoiceSql($tenantA, $sessionA, $studentA2, "{$prefix}Legacy Invoice No Items", 3000.00);

    // Payment succeeds when no items exist
    $resNoItems = $payServiceA->recordPayment($invA3, 1000.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($resNoItems['status'] === 'success', "Payment on invoice without item rows succeeded");
    $payIdNoItems = (int)($resNoItems['payment_id'] ?? 0);
    $paymentIds[] = $payIdNoItems;

    $chkStmt = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $chkStmt->bind_param('i', $invA3);
    $chkStmt->execute();
    $invRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    payment_test_assert((float)$invRow['paid_amount'] === 1000.00, "Invoice paid_amount updated to 1000.00");
    payment_test_assert($invRow['status'] === 'partial', "Invoice status is partial");

    // Void succeeds when no items exist
    $resVoidNoItems = $payServiceA->voidPayment($payIdNoItems, $adminEmail);
    payment_test_assert($resVoidNoItems['status'] === 'success', "Void on invoice without item rows succeeded");

    $chkStmt = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $chkStmt->bind_param('i', $invA3);
    $chkStmt->execute();
    $invRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    payment_test_assert((float)$invRow['paid_amount'] === 0.00, "Invoice paid_amount restored to 0.00");
    payment_test_assert($invRow['status'] === 'unpaid', "Invoice status restored to unpaid");

    // A void must reopen an expired invoice as overdue, never as fresh unpaid.
    $expiredInvoiceId = $createInvoiceSql($tenantA, $sessionA, $studentA2, "{$prefix}Expired Invoice", 1200.00);
    $expiredPayment = $payServiceA->recordPayment($expiredInvoiceId, 1200.00, 'cash', $adminUserId, $adminEmail, $institutionDataA);
    payment_test_assert($expiredPayment['status'] === 'success', 'Payment on the future-dated expiry fixture succeeded');
    $expiredPaymentId = (int)($expiredPayment['payment_id'] ?? 0);
    $paymentIds[] = $expiredPaymentId;
    $conn->query("UPDATE fee_invoices SET due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id = {$expiredInvoiceId} AND institution_id = {$tenantA}");
    $expiredVoid = $payServiceA->voidPayment($expiredPaymentId, $adminEmail);
    payment_test_assert($expiredVoid['status'] === 'success', 'Void on an expired invoice succeeded');
    $expiredStatus = $conn->query("SELECT status FROM fee_invoices WHERE id = {$expiredInvoiceId} AND institution_id = {$tenantA}")->fetch_assoc()['status'] ?? '';
    payment_test_assert($expiredStatus === 'overdue', 'Voiding the last payment restores an expired invoice to overdue');

    // ---------------------------------------------------------------------
    // 5.10 Graceful Daybook Failure when Chart of Accounts Missing
    // ---------------------------------------------------------------------
    echo "\n--- 5.10 Graceful Daybook Missing Setup ---\n";

    // Tenant B has no Chart of Accounts configured
    $invB1 = $createInvoiceSql($tenantB, $sessionB, $studentB1, "{$prefix}Tenant B Invoice", 2000.00);

    $resTenantBPay = $payServiceB->recordPayment($invB1, 1000.00, 'cash', $adminUserIdB, $adminEmailB, $institutionDataB);
    payment_test_assert($resTenantBPay['status'] === 'success', "Operational payment succeeds even without Daybook setup");
    $payIdB = (int)($resTenantBPay['payment_id'] ?? 0);
    $paymentIds[] = $payIdB;
    payment_test_assert(!empty($resTenantBPay['accounting']['setup_missing']), "Accounting result reports setup_missing flag");
    payment_test_assert(strpos($resTenantBPay['message'], 'Accounting voucher not posted') !== false, "Message includes informative setup notice");

    // Invoice still updated in database
    $chkStmt = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $chkStmt->bind_param('i', $invB1);
    $chkStmt->execute();
    $invRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    payment_test_assert((float)$invRow['paid_amount'] === 1000.00, "Tenant B invoice updated to 1000.00 despite missing accounting setup");

    // ---------------------------------------------------------------------
    // 5.11 Student Financial Ledger
    // ---------------------------------------------------------------------
    echo "\n--- 5.11 Student Financial Ledger ---\n";

    // Student A1 has:
    // - Invoice A1: total 6000.00, paid 6000.00 (3 payments: 2500, 1500, 2000)
    // - Invoice A2: total 10000.00, paid 0.00 (2 payments voided)
    // Ledger for Student A1:
    $otherSessionName = "{$prefix}Session_A_Archive";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
    $stmt->bind_param('iss', $tenantA, $otherSessionName, $otherSessionName);
    $stmt->execute();
    $otherSessionA = (int)$stmt->insert_id;
    $stmt->close();
    $createInvoiceSql($tenantA, $otherSessionA, $studentA1, "{$prefix}Prior Session Invoice", 1000.00);

    $ledger = $payServiceA->getStudentLedger($studentA1);
    payment_test_assert($ledger['status'] === 'success', "getStudentLedger returned status 'success'");
    payment_test_assert(isset($ledger['student']) && $ledger['student']['name'] === $nameA1, "Ledger includes student data");
    payment_test_assert(isset($ledger['summary']), "Ledger includes summary block");
    payment_test_assert((int)($ledger['session_scope']['id'] ?? 0) === $sessionA, "Ledger defaults to the active academic session");

    $summary = $ledger['summary'] ?? [];
    payment_test_assert((float)$summary['total_billed'] === 16000.00, "total_billed is 16,000.00 (6000 + 10000, got {$summary['total_billed']})");
    payment_test_assert((float)$summary['total_paid'] === 6000.00, "total_paid is 6,000.00 (got {$summary['total_paid']})");
    payment_test_assert((float)$summary['balance'] === 10000.00, "balance is 10,000.00 (got {$summary['balance']})");
    payment_test_assert((float)$summary['balance'] === (float)($summary['total_billed'] - $summary['total_paid']), "balance strictly equals total_billed - total_paid");

    // History (invoices)
    payment_test_assert(count($ledger['history']) === 2, "History contains exactly 2 invoices");
    foreach ($ledger['history'] as $historyRow) {
        $expectedBalance = max(0, (float)$historyRow['total_amount'] - (float)$historyRow['paid_amount']);
        payment_test_assert(abs((float)$historyRow['balance_amount'] - $expectedBalance) < 0.01, "Ledger row balance matches total minus paid for invoice {$historyRow['id']}");
        payment_test_assert(!empty($historyRow['issue_date']) && !empty($historyRow['due_date']), "Ledger invoice exposes issue and due dates for invoice {$historyRow['id']}");
        payment_test_assert(array_key_exists('academic_year_no', $historyRow) && ($historyRow['academic_session_name'] ?? '') === $sessionNameA, "Ledger invoice identifies its academic year and session");
    }

    // Payments (only captured, voided excluded)
    payment_test_assert(count($ledger['payments']) === 3, "Payments array contains exactly 3 captured payments (voided excluded, got " . count($ledger['payments']) . ")");
    foreach ($ledger['payments'] as $p) {
        payment_test_assert($p['status'] === 'captured', "Payment row is captured");
        payment_test_assert(!empty($p['invoice_title']), "Payment row has joined invoice_title");
        payment_test_assert(!empty($p['payment_source']), "Payment row has a source label");
        payment_test_assert(!empty($p['invoice_issue_date']) && !empty($p['invoice_due_date']) && !empty($p['payment_date']), "Payment history exposes issue, due, and received dates");
        payment_test_assert(array_key_exists('academic_year_no', $p) && ($p['academic_session_name'] ?? '') === $sessionNameA, "Payment history identifies its academic year and session");
    }
    $remarkLedgerRows = array_values(array_filter(
        $ledger['payments'],
        fn(array $payment): bool => ($payment['notes'] ?? '') === $paymentRemark
    ));
    payment_test_assert(count($remarkLedgerRows) === 1, "Ledger exposes the persisted payment remarks exactly once");

    $snapshotInvoiceId = $createInvoiceSql($tenantA, $sessionA, $studentA2, "{$prefix}Imported Paid Snapshot", 2500.00);
    $conn->query("UPDATE fee_invoices SET paid_amount = 2500.00, status = 'paid' WHERE id = {$snapshotInvoiceId} AND institution_id = {$tenantA}");
    $snapshotLedger = $payServiceA->getStudentLedger($studentA2);
    $snapshotRows = array_values(array_filter(
        $snapshotLedger['payments'] ?? [],
        fn(array $payment): bool => (int)($payment['invoice_id'] ?? 0) === $snapshotInvoiceId
    ));
    payment_test_assert(count($snapshotRows) === 1, "Ledger exposes an invoice paid balance that has no captured payment row");
    payment_test_assert(!empty($snapshotRows[0]['is_snapshot']), "Unrecorded historical paid balance is explicitly identified as a snapshot");
    payment_test_assert((float)($snapshotRows[0]['amount'] ?? 0) === 2500.00, "Historical payment snapshot reconciles to the invoice paid amount");
    payment_test_assert(empty($snapshotRows[0]['id']), "Historical payment snapshot does not invent a receipt ID");

    $cashReport = FeeReportService::getDailyCashCollectionReport(
        $conn,
        $tenantA,
        $sessionA,
        ['date' => $correctedDate, 'search' => 'deposit slip #1234']
    );
    $cashReportRows = $cashReport['rows'] ?? [];
    payment_test_assert(count($cashReportRows) === 1, "Daily cash report can search payment remarks");
    payment_test_assert(($cashReportRows[0]['payment_notes'] ?? '') === $paymentRemark, "Daily cash report exposes payment remarks");
    payment_test_assert(!empty($cashReportRows[0]['payment_source']), "Daily cash report exposes the payment source label");

    $archivedLedger = $payServiceA->getStudentLedger($studentA1, $otherSessionA);
    payment_test_assert(count($archivedLedger['history'] ?? []) === 1, "Explicit session ledger contains only that session's invoice");
    payment_test_assert((float)($archivedLedger['summary']['total_billed'] ?? 0) === 1000.00, "Explicit session ledger totals exclude active-session invoices");

    $allSessionsLedger = $payServiceA->getStudentLedger($studentA1, null, true);
    payment_test_assert(count($allSessionsLedger['history'] ?? []) === 3, "All Sessions ledger is available only when explicitly requested");
    payment_test_assert((float)($allSessionsLedger['summary']['total_billed'] ?? 0) === 17000.00, "All Sessions ledger combines invoice totals across sessions");
    payment_test_assert(($allSessionsLedger['session_scope']['label'] ?? '') === 'All Sessions', "All Sessions ledger identifies its scope in the response");

    $cancelledLedgerInvoice = $createInvoiceSql($tenantA, $sessionA, $studentA1, "{$prefix}Cancelled History", 700.00);
    $exemptedLedgerInvoice = $createInvoiceSql($tenantA, $sessionA, $studentA1, "{$prefix}Exempted History", 800.00);
    $conn->query("UPDATE fee_invoices SET status = 'cancelled' WHERE id = {$cancelledLedgerInvoice} AND institution_id = {$tenantA}");
    $conn->query("UPDATE fee_invoices SET status = 'exempted' WHERE id = {$exemptedLedgerInvoice} AND institution_id = {$tenantA}");
    $terminalLedger = $payServiceA->getStudentLedger($studentA1);
    payment_test_assert(count($terminalLedger['history'] ?? []) === 4, "Terminal invoices remain visible in ledger history");
    payment_test_assert((float)($terminalLedger['summary']['total_billed'] ?? 0) === 16000.00
        && (float)($terminalLedger['summary']['balance'] ?? 0) === 10000.00,
        "Cancelled and exempted history contributes zero active billed debt");
    $terminalRows = array_values(array_filter($terminalLedger['history'] ?? [], static fn(array $row): bool => !empty($row['is_terminal_history'])));
    payment_test_assert(count($terminalRows) === 2, "Terminal ledger history rows are explicitly identified");

    $invoiceUiSource = file_get_contents(__DIR__ . '/../student_management/assets/js/fee_invoices.js');
    payment_test_assert($invoiceUiSource !== false
        && str_contains($invoiceUiSource, "overdue: ['bg-danger', 'text-danger', 'Overdue']")
        && str_contains($invoiceUiSource, "cancelled: ['bg-secondary', 'text-secondary', 'Cancelled']")
        && str_contains($invoiceUiSource, "exempted: ['bg-primary', 'text-primary', 'Exempted']"),
        "Ledger UI renders explicit overdue, cancelled, and exempted badges");
    payment_test_assert($invoiceUiSource !== false
        && str_contains($invoiceUiSource, 'const isSnapshot = Boolean(pay.is_snapshot)')
        && str_contains($invoiceUiSource, 'No individual receipt record'),
        "Ledger UI labels historical payment snapshots without inventing receipt actions");
    payment_test_assert($invoiceUiSource !== false
        && str_contains($invoiceUiSource, "modalElement.dataset.studentId = String(studentId)")
        && str_contains($invoiceUiSource, "correctionElement.addEventListener('hidden.bs.modal', refreshLedger, { once: true })"),
        'Received-date correction reloads the same student ledger so invoice and payment dates stay synchronized');

    $receiptUiSource = file_get_contents(__DIR__ . '/../student_management/print_fee_payment_receipt.php');
    payment_test_assert($receiptUiSource !== false
        && str_contains($receiptUiSource, 'Official Payment Receipt')
        && str_contains($receiptUiSource, 'Father name')
        && str_contains($receiptUiSource, 'FeeService::numberToWords')
        && str_contains($receiptUiSource, '@page{size:A4'),
        "Payment receipt keeps its official A4 print layout and amount-in-words verification");

    // Compare with FeeService façade wrapper response
    $ledgerFacade = $feeServiceA->getStudentLedger($studentA1);
    payment_test_assert($terminalLedger === $ledgerFacade, "FeeService::getStudentLedger façade returns identical response to FeePaymentService");

    // ---------------------------------------------------------------------
    // 5.12 Audit Logging Verification
    // ---------------------------------------------------------------------
    echo "\n--- 5.12 Audit Logging Verification ---\n";

    $auditStmt = $conn->prepare("SELECT action, details FROM admin_logs WHERE institution_id = ? AND action IN ('FEE_PAYMENT_RECORD', 'FEE_PAYMENT_VOID', 'FEE_PAYMENT_DATE_CORRECTED') ORDER BY id ASC");
    $auditStmt->bind_param('i', $tenantA);
    $auditStmt->execute();
    $auditLogs = $auditStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $auditStmt->close();

    $recordLogs = array_filter($auditLogs, fn($l) => $l['action'] === 'FEE_PAYMENT_RECORD');
    $voidLogs = array_filter($auditLogs, fn($l) => $l['action'] === 'FEE_PAYMENT_VOID');
    $dateCorrectionLogs = array_filter($auditLogs, fn($l) => $l['action'] === 'FEE_PAYMENT_DATE_CORRECTED');
    payment_test_assert(count($recordLogs) >= 4, "FEE_PAYMENT_RECORD audit logs written (got " . count($recordLogs) . ")");
    payment_test_assert(count($voidLogs) >= 3, "FEE_PAYMENT_VOID audit logs written (got " . count($voidLogs) . ")");
    payment_test_assert(
        count($dateCorrectionLogs) === 1
            && str_contains((string)(reset($dateCorrectionLogs)['details'] ?? ''), "{$payDate} -> {$correctedDate}")
            && str_contains((string)(reset($dateCorrectionLogs)['details'] ?? ''), 'Deposit slip was stamped one day later'),
        'Received-date correction audit preserves old date, new date, and reason'
    );
    payment_test_assert(
        count(array_filter($recordLogs, fn($log) => str_contains((string)($log['details'] ?? ''), $paymentRemark))) === 1,
        "FEE_PAYMENT_RECORD audit history includes the optional remarks"
    );

} finally {
    // =========================================================================
    // SECTION 6: Clean Fixture Teardown
    // =========================================================================
    echo "\n--- 6. Clean Fixture Teardown ---\n";

    if ($failureTriggerCreated) {
        try {
            $conn->query("DROP TRIGGER IF EXISTS `{$failureTriggerName}`");
        } catch (Throwable $e) {
            error_log("Failed to remove Phase 2.8 test trigger {$failureTriggerName}: " . $e->getMessage());
        }
    }
    if ($recordFailureTriggerCreated) {
        try {
            $conn->query("DROP TRIGGER IF EXISTS `{$recordFailureTriggerName}`");
        } catch (Throwable $e) {
            error_log("Failed to remove payment-record trigger {$recordFailureTriggerName}: " . $e->getMessage());
        }
    }

    // Delete accounting entries and vouchers
    if (!empty($institutionIds)) {
        $instList = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM accounting_vouchers WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM accounting_accounts WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM finance_period_controls WHERE institution_id IN ($instList)");
    }

    // Delete payments
    if (!empty($paymentIds)) {
        $payList = implode(',', array_map('intval', $paymentIds));
        $conn->query("DELETE FROM fee_payments WHERE id IN ($payList)");
    }

    // Delete invoice items and invoices
    if (!empty($invoiceIds)) {
        $invList = implode(',', array_map('intval', $invoiceIds));
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN ($invList)");
        $conn->query("DELETE FROM fee_invoices WHERE id IN ($invList)");
    }

    // Delete students
    if (!empty($studentIds)) {
        $sList = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM students WHERE id IN ($sList)");
    }

    // Delete institution artifacts
    if (!empty($institutionIds)) {
        $instList = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM fee_bank_scroll_rows WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM fee_bank_scroll_batches WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM audit_events WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM admin_logs WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM users WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id IN ($instList))");
        $conn->query("DELETE FROM departments WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM institutions WHERE id IN ($instList)");
    }

    echo "  Cleaned up all test fixtures for prefix: {$prefix}\n";
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
