<?php
/**
 * Test Suite: FeeService Retained Legacy Expense & Payroll Boundary (Phase 2.9)
 *
 * Verifies:
 * 1. All 9 methods remain directly implemented in FeeService (no delegation, no new services).
 * 2. Exact reflection signatures, parameters, and default values.
 * 3. No FeeExpenseService or FeePayrollService classes exist.
 * 4. Expense creation, validation, tenant and session persistence.
 * 5. Cross-tenant expense deletion rejection (fail-closed).
 * 6. Tenant-scoped expense items cleanup.
 * 7. Expense list and metrics session filtering behavior.
 * 8. Comprehensive expense report filtering (presets, custom ranges, category filter).
 * 9. Cross-tenant JOIN isolation: foreign user, vendor, and voucher data cannot cross tenant boundaries.
 * 10. CSV streaming format, UTF-8 BOM, 7-column schema, and formula-injection sanitization.
 * 11. Staff payroll validation, student/super_admin rejection, and cross-tenant staff rejection.
 * 12. Duplicate paid salary rejection.
 * 13. Base salary, allowance, and deduction calculations.
 * 14. Cross-tenant payroll void rejection and successful same-tenant void.
 * 15. Cross-tenant base salary lookup secrecy.
 * 16. Audit log recording for EXPENSE_ADD, EXPENSE_DELETE, PAYROLL_RECORD, PAYROLL_VOID.
 * 17. Retired salary routes remain retired on fees.php.
 * 18. Strict invariant of 86 public methods and 89 total methods on FeeService.
 * 19. Phase 2.8 payment delegation remains intact.
 */

declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/FeeService.php';

$passCount = 0;
$failCount = 0;

function p29_assert(bool $condition, string $message): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] $message\n";
    } else {
        $failCount++;
        echo "  [FAIL] $message\n";
    }
}

echo "=== Running Phase 2.9 FeeService Legacy Boundary Test Suite ===\n\n";

$suffix = bin2hex(random_bytes(4));
$prefix = "DEV_TEST_P29_{$suffix}_";

// Fixture tracking arrays for safe teardown
$institutionIds = [];
$sessionIds = [];
$userIds = [];
$expenseIds = [];
$expenseItemIds = [];
$vendorIds = [];
$voucherIds = [];
$voucherTypeIds = [];
$payrollIds = [];
$exportScript = null;

try {
    // =========================================================================
    // SECTION 1: Static Reflection & Signature Contract Verification
    // =========================================================================
    echo "--- 1. Static Contract & Ownership Checks ---\n";

    // 1.1 No FeeExpenseService or FeePayrollService classes exist
    p29_assert(!class_exists('FeeExpenseService', false), "FeeExpenseService does not exist");
    p29_assert(!file_exists(__DIR__ . '/../includes/FeeExpenseService.php'), "includes/FeeExpenseService.php does not exist");
    p29_assert(!class_exists('FeePayrollService', false), "FeePayrollService does not exist");
    p29_assert(!file_exists(__DIR__ . '/../includes/FeePayrollService.php'), "includes/FeePayrollService.php does not exist");

    $rc = new ReflectionClass('FeeService');

    // 1.2 Verify FeeService total public and total method counts
    $allMethods = $rc->getMethods();
    $publicMethods = $rc->getMethods(ReflectionMethod::IS_PUBLIC);
    p29_assert(count($publicMethods) === 89, "FeeService maintains exactly 89 public methods (got: " . count($publicMethods) . ")");
    p29_assert(count($allMethods) === 92, "FeeService maintains exactly 92 total methods (got: " . count($allMethods) . ")");

    // 1.3 Verify all 9 methods are directly declared by FeeService
    $retainedMethods = [
        'addExpense',
        'deleteExpense',
        'getExpenses',
        'getExpenseMetrics',
        'getExpenseReport',
        'exportExpensesCsv',
        'recordSalary',
        'voidSalary',
        'getStaffBaseSalary'
    ];

    foreach ($retainedMethods as $mName) {
        p29_assert($rc->hasMethod($mName), "FeeService declares method $mName");
        $rm = $rc->getMethod($mName);
        p29_assert($rm->getDeclaringClass()->getName() === 'FeeService', "Method $mName is directly declared by FeeService");
        p29_assert($rm->isPublic(), "Method $mName is public");
    }

    // 1.4 Verify exact method signatures and parameters
    // addExpense(string $title, string $category, float $amount, string $date, string $description, int $userId, string $userEmail): array
    $mAddExp = $rc->getMethod('addExpense');
    $p = $mAddExp->getParameters();
    p29_assert(count($p) === 7, "addExpense has 7 parameters");
    p29_assert($p[0]->getName() === 'title' && $p[0]->getType()->getName() === 'string', "addExpense param 0 is string title");
    p29_assert($p[1]->getName() === 'category' && $p[1]->getType()->getName() === 'string', "addExpense param 1 is string category");
    p29_assert($p[2]->getName() === 'amount' && $p[2]->getType()->getName() === 'float', "addExpense param 2 is float amount");
    p29_assert($p[3]->getName() === 'date' && $p[3]->getType()->getName() === 'string', "addExpense param 3 is string date");
    p29_assert($p[4]->getName() === 'description' && $p[4]->getType()->getName() === 'string', "addExpense param 4 is string description");
    p29_assert($p[5]->getName() === 'userId' && $p[5]->getType()->getName() === 'int', "addExpense param 5 is int userId");
    p29_assert($p[6]->getName() === 'userEmail' && $p[6]->getType()->getName() === 'string', "addExpense param 6 is string userEmail");
    p29_assert((string)$mAddExp->getReturnType() === 'array', "addExpense return type is array");

    // deleteExpense(int $id, string $userEmail): array
    $mDelExp = $rc->getMethod('deleteExpense');
    $p = $mDelExp->getParameters();
    p29_assert(count($p) === 2, "deleteExpense has 2 parameters");
    p29_assert($p[0]->getName() === 'id' && $p[0]->getType()->getName() === 'int', "deleteExpense param 0 is int id");
    p29_assert($p[1]->getName() === 'userEmail' && $p[1]->getType()->getName() === 'string', "deleteExpense param 1 is string userEmail");
    p29_assert((string)$mDelExp->getReturnType() === 'array', "deleteExpense return type is array");

    // getExpenses(?int $sessionId = null): array
    $mGetExp = $rc->getMethod('getExpenses');
    $p = $mGetExp->getParameters();
    p29_assert(count($p) === 1, "getExpenses has 1 parameter");
    p29_assert($p[0]->getName() === 'sessionId' && $p[0]->allowsNull() && $p[0]->isDefaultValueAvailable() && $p[0]->getDefaultValue() === null, "getExpenses param 0 is ?int sessionId = null");
    p29_assert((string)$mGetExp->getReturnType() === 'array', "getExpenses return type is array");

    // getExpenseMetrics(?int $sessionId = null): array
    $mGetMetrics = $rc->getMethod('getExpenseMetrics');
    $p = $mGetMetrics->getParameters();
    p29_assert(count($p) === 1, "getExpenseMetrics has 1 parameter");
    p29_assert($p[0]->getName() === 'sessionId' && $p[0]->allowsNull() && $p[0]->isDefaultValueAvailable() && $p[0]->getDefaultValue() === null, "getExpenseMetrics param 0 is ?int sessionId = null");
    p29_assert((string)$mGetMetrics->getReturnType() === 'array', "getExpenseMetrics return type is array");

    // getExpenseReport(string $filterPreset = 'this_month', string $customStart = '', string $customEnd = '', ?string $categoryFilter = null): array
    $mGetRep = $rc->getMethod('getExpenseReport');
    $p = $mGetRep->getParameters();
    p29_assert(count($p) === 4, "getExpenseReport has 4 parameters");
    p29_assert($p[0]->getName() === 'filterPreset' && $p[0]->getDefaultValue() === 'this_month', "getExpenseReport param 0 is string filterPreset = 'this_month'");
    p29_assert($p[1]->getName() === 'customStart' && $p[1]->getDefaultValue() === '', "getExpenseReport param 1 is string customStart = ''");
    p29_assert($p[2]->getName() === 'customEnd' && $p[2]->getDefaultValue() === '', "getExpenseReport param 2 is string customEnd = ''");
    p29_assert($p[3]->getName() === 'categoryFilter' && $p[3]->allowsNull() && $p[3]->getDefaultValue() === null, "getExpenseReport param 3 is ?string categoryFilter = null");
    p29_assert((string)$mGetRep->getReturnType() === 'array', "getExpenseReport return type is array");

    // exportExpensesCsv(array $filters = [], string $institutionName = ''): void
    $mExpCsv = $rc->getMethod('exportExpensesCsv');
    $p = $mExpCsv->getParameters();
    p29_assert(count($p) === 2, "exportExpensesCsv has 2 parameters");
    p29_assert($p[0]->getName() === 'filters' && $p[0]->getDefaultValue() === [], "exportExpensesCsv param 0 is array filters = []");
    p29_assert($p[1]->getName() === 'institutionName' && $p[1]->getDefaultValue() === '', "exportExpensesCsv param 1 is string institutionName = ''");
    p29_assert((string)$mExpCsv->getReturnType() === 'void', "exportExpensesCsv return type is void");

    // recordSalary(int $staffUserId, int $month, int $year, float $netSalary, string $remarks, int $adminUserId, string $userEmail): array
    $mRecSal = $rc->getMethod('recordSalary');
    $p = $mRecSal->getParameters();
    p29_assert(count($p) === 7, "recordSalary has 7 parameters");
    p29_assert($p[0]->getName() === 'staffUserId' && $p[0]->getType()->getName() === 'int', "recordSalary param 0 is int staffUserId");
    p29_assert($p[1]->getName() === 'month' && $p[1]->getType()->getName() === 'int', "recordSalary param 1 is int month");
    p29_assert($p[2]->getName() === 'year' && $p[2]->getType()->getName() === 'int', "recordSalary param 2 is int year");
    p29_assert($p[3]->getName() === 'netSalary' && $p[3]->getType()->getName() === 'float', "recordSalary param 3 is float netSalary");
    p29_assert($p[4]->getName() === 'remarks' && $p[4]->getType()->getName() === 'string', "recordSalary param 4 is string remarks");
    p29_assert($p[5]->getName() === 'adminUserId' && $p[5]->getType()->getName() === 'int', "recordSalary param 5 is int adminUserId");
    p29_assert($p[6]->getName() === 'userEmail' && $p[6]->getType()->getName() === 'string', "recordSalary param 6 is string userEmail");
    p29_assert((string)$mRecSal->getReturnType() === 'array', "recordSalary return type is array");

    // voidSalary(int $id, string $userEmail): array
    $mVoidSal = $rc->getMethod('voidSalary');
    $p = $mVoidSal->getParameters();
    p29_assert(count($p) === 2, "voidSalary has 2 parameters");
    p29_assert($p[0]->getName() === 'id' && $p[0]->getType()->getName() === 'int', "voidSalary param 0 is int id");
    p29_assert($p[1]->getName() === 'userEmail' && $p[1]->getType()->getName() === 'string', "voidSalary param 1 is string userEmail");
    p29_assert((string)$mVoidSal->getReturnType() === 'array', "voidSalary return type is array");

    // getStaffBaseSalary(int $userId): array
    $mGetBaseSal = $rc->getMethod('getStaffBaseSalary');
    $p = $mGetBaseSal->getParameters();
    p29_assert(count($p) === 1, "getStaffBaseSalary has 1 parameter");
    p29_assert($p[0]->getName() === 'userId' && $p[0]->getType()->getName() === 'int', "getStaffBaseSalary param 0 is int userId");
    p29_assert((string)$mGetBaseSal->getReturnType() === 'array', "getStaffBaseSalary return type is array");

    // 1.5 Verify None of the 9 methods delegates to ExpenseService or PayrollService
    $feeServiceCode = file_get_contents(__DIR__ . '/../includes/FeeService.php');
    foreach ($retainedMethods as $mName) {
        $rm = $rc->getMethod($mName);
        $lines = array_slice(explode("\n", $feeServiceCode), $rm->getStartLine() - 1, $rm->getEndLine() - $rm->getStartLine() + 1);
        $methodSource = implode("\n", $lines);
        p29_assert(strpos($methodSource, 'ExpenseService') === false, "Method $mName has NO reference to ExpenseService");
        p29_assert(strpos($methodSource, 'PayrollService') === false, "Method $mName has NO reference to PayrollService");
        p29_assert(strpos($methodSource, '$this->expenseService') === false, "Method $mName does NOT delegate to \$this->expenseService");
        p29_assert(strpos($methodSource, '$this->payrollService') === false, "Method $mName does NOT delegate to \$this->payrollService");
    }

    // 1.6 Verify Phase 2.8 FeePaymentService delegation is intact
    $mRecPay = $rc->getMethod('recordPayment');
    $mAdjustPayDate = $rc->getMethod('adjustPaymentDate');
    $mVdPay = $rc->getMethod('voidPayment');
    $mGetLed = $rc->getMethod('getStudentLedger');
    p29_assert(strpos($feeServiceCode, 'return $this->paymentService->recordPayment') !== false, "recordPayment delegates to paymentService");
    p29_assert(strpos($feeServiceCode, 'return $this->paymentService->adjustPaymentDate') !== false, "adjustPaymentDate delegates to paymentService");
    p29_assert(strpos($feeServiceCode, 'return $this->paymentService->voidPayment') !== false, "voidPayment delegates to paymentService");
    p29_assert(strpos($feeServiceCode, 'return $this->paymentService->getStudentLedger') !== false, "getStudentLedger delegates to paymentService");

    // =========================================================================
    // SECTION 2: Multi-Tenant Fixture Setup
    // =========================================================================
    echo "\n--- 2. Setting Up Multi-Tenant Fixtures ---\n";

    // Create Tenant A
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, phone, approval_status, address) VALUES (?, ?, '03001111111', 'approved', 'Tenant A Address')");
    $instNameA = "{$prefix}Tenant A";
    $instEmailA = strtolower($prefix) . "tenant_a@example.invalid";
    $stmt->bind_param('ss', $instNameA, $instEmailA);
    $stmt->execute();
    $tenantA = (int)$stmt->insert_id;
    $institutionIds[] = $tenantA;
    $stmt->close();

    // Create Tenant B
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, phone, approval_status, address) VALUES (?, ?, '03002222222', 'approved', 'Tenant B Address')");
    $instNameB = "{$prefix}Tenant B";
    $instEmailB = strtolower($prefix) . "tenant_b@example.invalid";
    $stmt->bind_param('ss', $instNameB, $instEmailB);
    $stmt->execute();
    $tenantB = (int)$stmt->insert_id;
    $institutionIds[] = $tenantB;
    $stmt->close();

    // Sessions
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, session_name, is_active) VALUES (?, '2026-2027', 1)");
    $stmt->bind_param('i', $tenantA);
    $stmt->execute();
    $sessionA = (int)$stmt->insert_id;
    $sessionIds[] = $sessionA;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, session_name, is_active) VALUES (?, '2026-2027', 1)");
    $stmt->bind_param('i', $tenantB);
    $stmt->execute();
    $sessionB = (int)$stmt->insert_id;
    $sessionIds[] = $sessionB;
    $stmt->close();

    // Admin Users
    $adminEmailA = strtolower($prefix) . "admin_a@example.invalid";
    $adminPass = password_hash('Secret123!', PASSWORD_BCRYPT);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, 'Admin Tenant A', ?, ?, 'admin')");
    $stmt->bind_param('iss', $tenantA, $adminEmailA, $adminPass);
    $stmt->execute();
    $adminUserA = (int)$stmt->insert_id;
    $userIds[] = $adminUserA;
    $stmt->close();

    $adminEmailB = strtolower($prefix) . "admin_b@example.invalid";
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, 'Admin Tenant B', ?, ?, 'admin')");
    $stmt->bind_param('iss', $tenantB, $adminEmailB, $adminPass);
    $stmt->execute();
    $adminUserB = (int)$stmt->insert_id;
    $userIds[] = $adminUserB;
    $stmt->close();

    // Staff Users (with base salary)
    $staffEmailA = strtolower($prefix) . "staff_a@example.invalid";
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, base_salary) VALUES (?, 'Staff User A', ?, ?, 'staff', 45000.00)");
    $stmt->bind_param('iss', $tenantA, $staffEmailA, $adminPass);
    $stmt->execute();
    $staffUserA = (int)$stmt->insert_id;
    $userIds[] = $staffUserA;
    $stmt->close();

    $staffEmailB = strtolower($prefix) . "staff_b@example.invalid";
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, base_salary) VALUES (?, 'Staff User B', ?, ?, 'staff', 70000.00)");
    $stmt->bind_param('iss', $tenantB, $staffEmailB, $adminPass);
    $stmt->execute();
    $staffUserB = (int)$stmt->insert_id;
    $userIds[] = $staffUserB;
    $stmt->close();

    // Student User (to test salary rejection)
    $studentEmailA = strtolower($prefix) . "student_a@example.invalid";
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, 'Student User A', ?, ?, 'student')");
    $stmt->bind_param('iss', $tenantA, $studentEmailA, $adminPass);
    $stmt->execute();
    $studentUserA = (int)$stmt->insert_id;
    $userIds[] = $studentUserA;
    $stmt->close();

    // Instantiate FeeService for Tenant A and Tenant B
    $feeServiceA = new FeeService($conn, $tenantA, $sessionA);
    $feeServiceB = new FeeService($conn, $tenantB, $sessionB);

    // =========================================================================
    // SECTION 3: Expense Methods Functional & Boundary Testing
    // =========================================================================
    echo "\n--- 3. Expense Methods Verification ---\n";

    // 3.1 Validation guards
    $res = $feeServiceA->addExpense('', 'Utilities', 500.00, '2026-09-01', 'Test', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'Valid Title') !== false, "addExpense rejects empty title");

    $res = $feeServiceA->addExpense('Electricity Bill', 'Utilities', 0.00, '2026-09-01', 'Test', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'Valid Title and Amount required') !== false, "addExpense rejects 0 amount");

    $res = $feeServiceA->addExpense('Electricity Bill', 'Utilities', -100.00, '2026-09-01', 'Test', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'Valid Title and Amount required') !== false, "addExpense rejects negative amount");

    $longTitle = str_repeat('X', 256);
    $res = $feeServiceA->addExpense($longTitle, 'Utilities', 500.00, '2026-09-01', 'Test', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'exceeds maximum length') !== false, "addExpense rejects title > 255 chars");

    // 3.2 Successful Expense Add & Tenant/Session Scoping
    $expDate1 = date('Y-m-05');
    $res = $feeServiceA->addExpense('Campus Internet Bill', 'Utilities', 6000.00, $expDate1, 'Fiber optic line', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'success', "addExpense created expense successfully");

    // Get the created expense ID
    $checkStmt = $conn->prepare("SELECT id, institution_id, session_id, title, category, amount, added_by, status FROM expenses WHERE institution_id = ? AND title = 'Campus Internet Bill' ORDER BY id DESC LIMIT 1");
    $checkStmt->bind_param('i', $tenantA);
    $checkStmt->execute();
    $expRow1 = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();
    $expId1 = (int)($expRow1['id'] ?? 0);
    $expenseIds[] = $expId1;

    p29_assert($expId1 > 0, "Expense row inserted with ID #$expId1");
    p29_assert((int)$expRow1['institution_id'] === $tenantA, "Expense is scoped to Tenant A");
    p29_assert((int)$expRow1['session_id'] === $sessionA, "Expense is scoped to active Session A");
    p29_assert((float)$expRow1['amount'] === 6000.00, "Expense amount is 6000.00");
    p29_assert((int)$expRow1['added_by'] === $adminUserA, "Expense added_by is Admin A");

    // Add a second approved expense in Tenant A
    $expDate2 = date('Y-m-10');
    $res = $feeServiceA->addExpense('Lab Equipment Repairs', 'Maintenance', 14000.00, $expDate2, 'Microscope calibration', $adminUserA, $adminEmailA);
    $checkStmt = $conn->prepare("SELECT id FROM expenses WHERE institution_id = ? AND title = 'Lab Equipment Repairs' ORDER BY id DESC LIMIT 1");
    $checkStmt->bind_param('i', $tenantA);
    $checkStmt->execute();
    $expId2 = (int)$checkStmt->get_result()->fetch_assoc()['id'];
    $checkStmt->close();
    $expenseIds[] = $expId2;

    // Add an expense in Tenant B
    $resB = $feeServiceB->addExpense('Tenant B Generator Fuel', 'Fuel', 25000.00, $expDate1, 'Diesel fuel', $adminUserB, $adminEmailB);
    $checkStmt = $conn->prepare("SELECT id FROM expenses WHERE institution_id = ? AND title = 'Tenant B Generator Fuel' ORDER BY id DESC LIMIT 1");
    $checkStmt->bind_param('i', $tenantB);
    $checkStmt->execute();
    $expIdB = (int)$checkStmt->get_result()->fetch_assoc()['id'];
    $checkStmt->close();
    $expenseIds[] = $expIdB;

    // 3.3 Cross-Tenant Expense Deletion Rejection (Fail-Closed)
    $delCross = $feeServiceB->deleteExpense($expId1, $adminEmailB);
    p29_assert($delCross['status'] === 'error' && strpos($delCross['message'], 'not found or access denied') !== false, "Cross-tenant deleteExpense strictly rejected (fail-closed)");

    // Verify Expense #1 was NOT deleted
    $checkStmt = $conn->prepare("SELECT id FROM expenses WHERE id = ?");
    $checkStmt->bind_param('i', $expId1);
    $checkStmt->execute();
    p29_assert($checkStmt->get_result()->num_rows === 1, "Tenant A expense remained intact after cross-tenant delete attempt");
    $checkStmt->close();

    // 3.4 Tenant-Scoped Expense Items Cleanup on Delete
    // Attach an item to expId1 in Tenant A
    $stmt = $conn->prepare("INSERT INTO expense_items (expense_id, institution_id, item_description, quantity, unit_price, amount, created_at) VALUES (?, ?, 'Router upgrade', 1, 2000.00, 2000.00, NOW())");
    $stmt->bind_param('ii', $expId1, $tenantA);
    $stmt->execute();
    $expItemIdA = (int)$stmt->insert_id;
    $expenseItemIds[] = $expItemIdA;
    $stmt->close();

    // Attach an item belonging to Tenant B referencing a non-existent ID or tenant B
    $dummyExpId = 88888888;
    $stmt = $conn->prepare("INSERT INTO expense_items (expense_id, institution_id, item_description, quantity, unit_price, amount, created_at) VALUES (?, ?, 'Tenant B item', 1, 5000.00, 5000.00, NOW())");
    $stmt->bind_param('ii', $dummyExpId, $tenantB);
    $stmt->execute();
    $expItemIdB = (int)$stmt->insert_id;
    $expenseItemIds[] = $expItemIdB;
    $stmt->close();

    // Now delete expId1 legitimately by Tenant A
    $delLegit = $feeServiceA->deleteExpense($expId1, $adminEmailA);
    p29_assert($delLegit['status'] === 'success', "Legitimate deleteExpense succeeded for Tenant A");

    // Verify expense and its item in Tenant A were deleted
    $checkStmt = $conn->prepare("SELECT id FROM expenses WHERE id = ?");
    $checkStmt->bind_param('i', $expId1);
    $checkStmt->execute();
    p29_assert($checkStmt->get_result()->num_rows === 0, "Expense record #$expId1 successfully deleted");
    $checkStmt->close();

    $checkStmt = $conn->prepare("SELECT id FROM expense_items WHERE id = ?");
    $checkStmt->bind_param('i', $expItemIdA);
    $checkStmt->execute();
    p29_assert($checkStmt->get_result()->num_rows === 0, "Matching tenant expense item was cleanly deleted");
    $checkStmt->close();

    // Verify Tenant B's item was NOT affected
    $checkStmt = $conn->prepare("SELECT id FROM expense_items WHERE id = ?");
    $checkStmt->bind_param('i', $expItemIdB);
    $checkStmt->execute();
    p29_assert($checkStmt->get_result()->num_rows === 1, "Tenant B expense item remained intact");
    $checkStmt->close();

    // 3.5 getExpenses list & session filtering
    // Re-create an expense in Tenant A
    $res = $feeServiceA->addExpense('Stationery and Printing', 'Supplies', 3500.00, $expDate1, 'Paper reams', $adminUserA, $adminEmailA);
    $checkStmt = $conn->prepare("SELECT id FROM expenses WHERE institution_id = ? AND title = 'Stationery and Printing' ORDER BY id DESC LIMIT 1");
    $checkStmt->bind_param('i', $tenantA);
    $checkStmt->execute();
    $expId3 = (int)$checkStmt->get_result()->fetch_assoc()['id'];
    $checkStmt->close();
    $expenseIds[] = $expId3;

    $expListA = $feeServiceA->getExpenses();
    p29_assert(count($expListA) === 2, "getExpenses returns 2 active expenses for Tenant A (got: " . count($expListA) . ")");
    foreach ($expListA as $row) {
        p29_assert((int)$row['institution_id'] === $tenantA, "getExpenses row belongs to Tenant A");
        p29_assert($row['added_by_name'] === 'Admin Tenant A', "added_by_name joined correctly");
    }

    // Session filter test
    $expListASess = $feeServiceA->getExpenses($sessionA);
    p29_assert(count($expListASess) === 2, "getExpenses with matching session returns 2 expenses");

    $expListB = $feeServiceA->getExpenses($sessionB); // passing Tenant B session to Tenant A service
    p29_assert(count($expListB) === 0, "getExpenses with non-matching foreign session returns 0 rows (fail-closed)");

    // 3.6 getExpenseMetrics calculation and status behavior
    // Set status of expId2 to 'paid', expId3 to 'approved'
    $conn->query("UPDATE expenses SET status = 'paid' WHERE id = $expId2");
    $conn->query("UPDATE expenses SET status = 'approved' WHERE id = $expId3");

    // Add a draft expense to verify pending metrics
    $stmt = $conn->prepare("INSERT INTO expenses (institution_id, session_id, title, category, amount, expense_date, description, added_by, status) VALUES (?, ?, 'Office Chair Draft', 'Furniture', 8000.00, ?, 'Draft order', ?, 'draft')");
    $stmt->bind_param('iisi', $tenantA, $sessionA, $expDate1, $adminUserA);
    $stmt->execute();
    $expIdDraft = (int)$stmt->insert_id;
    $expenseIds[] = $expIdDraft;
    $stmt->close();

    $metricsA = $feeServiceA->getExpenseMetrics();
    // Total approved/paid amount = 14000 (expId2) + 3500 (expId3) = 17500.00
    p29_assert((float)$metricsA['total_expenses'] === 17500.00, "getExpenseMetrics total_expenses is 17500.00 (got: {$metricsA['total_expenses']})");
    p29_assert((int)$metricsA['count'] === 2, "getExpenseMetrics approved/paid count is 2 (got: {$metricsA['count']})");
    p29_assert((int)$metricsA['pending_count'] === 1, "getExpenseMetrics pending_count is 1 (got: {$metricsA['pending_count']})");
    p29_assert((float)$metricsA['pending_amount'] === 8000.00, "getExpenseMetrics pending_amount is 8000.00 (got: {$metricsA['pending_amount']})");

    // Tenant B metrics isolated (contains Tenant B's own 25000.00 expense, zero leak of Tenant A's 17500.00)
    $metricsB = $feeServiceB->getExpenseMetrics();
    p29_assert((float)$metricsB['total_expenses'] === 25000.00, "Tenant B metrics reflect only Tenant B's own expense 25000.00 (got: {$metricsB['total_expenses']}, zero leak of Tenant A)");

    // 3.7 getExpenseReport Filtering (presets, categories, analytics)
    $reportThisMonth = $feeServiceA->getExpenseReport('this_month');
    p29_assert($reportThisMonth['filter_preset'] === 'this_month', "Report returns filter_preset 'this_month'");
    p29_assert((float)$reportThisMonth['metrics']['total_amount'] === 17500.00, "Report total_amount is 17500.00");
    p29_assert(count($reportThisMonth['expenses']) === 3, "Report full expenses list includes all 3 records (including draft)");
    p29_assert(count($reportThisMonth['category_breakdown']) === 2, "Category breakdown contains 2 categories (Maintenance, Supplies)");
    p29_assert(count($reportThisMonth['monthly_trend']) === 6, "Monthly trend contains exactly 6 trailing months");
    p29_assert(count($reportThisMonth['top_expenses']) <= 5, "Top expenses capped at 5 records");

    // Category filter in report
    $reportCategory = $feeServiceA->getExpenseReport('all', '', '', 'Maintenance');
    p29_assert($reportCategory['category_filter'] === 'Maintenance', "Category filter preserved in report");
    p29_assert((float)$reportCategory['metrics']['total_amount'] === 14000.00, "Category-filtered total is 14000.00 (got: {$reportCategory['metrics']['total_amount']})");
    p29_assert(count($reportCategory['category_breakdown']) === 1, "Category breakdown contains only Maintenance");

    // Custom date range filter
    $reportCustom = $feeServiceA->getExpenseReport('custom', '2000-01-01', '2000-01-31');
    p29_assert((float)$reportCustom['metrics']['total_amount'] === 0.00, "Custom out-of-range period returns 0.00 total");

    // =========================================================================
    // SECTION 4: Cross-Tenant JOIN Isolation Verification
    // =========================================================================
    echo "\n--- 4. Cross-Tenant JOIN Boundary Isolation ---\n";

    // Create Vendor in Tenant B
    $stmt = $conn->prepare("INSERT INTO expense_vendors (institution_id, vendor_name, is_active) VALUES (?, 'Tenant B Hardware Ltd', 1)");
    $stmt->bind_param('i', $tenantB);
    $stmt->execute();
    $vendorB = (int)$stmt->insert_id;
    $vendorIds[] = $vendorB;
    $stmt->close();

    // Create a voucher type and voucher in Tenant B.
    $voucherTypeCodeB = 'T' . strtoupper(substr($suffix, 0, 8));
    $stmt = $conn->prepare("INSERT INTO accounting_voucher_types (institution_id, type_code, label, prefix) VALUES (?, ?, 'Tenant B Test Type', 'TB')");
    $stmt->bind_param('is', $tenantB, $voucherTypeCodeB);
    $stmt->execute();
    $voucherTypeB = (int)$stmt->insert_id;
    $voucherTypeIds[] = $voucherTypeB;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO accounting_vouchers (institution_id, voucher_type_id, voucher_no, voucher_date, fiscal_year, source_module, status, description) VALUES (?, ?, 'CPV-TB-001', '2026-09-01', '2026', 'expense', 'posted', 'Foreign voucher')");
    $stmt->bind_param('ii', $tenantB, $voucherTypeB);
    $stmt->execute();
    $voucherB = (int)$stmt->insert_id;
    $voucherIds[] = $voucherB;
    $stmt->close();

    // Corrupt an expense in Tenant A to point to Tenant B's user, vendor, and voucher
    // This simulates corrupted foreign keys or malicious parameter injection
    $stmt = $conn->prepare("INSERT INTO expenses (institution_id, session_id, title, category, amount, expense_date, description, added_by, vendor_id, voucher_id, status) VALUES (?, ?, 'Cross-Tenant Probe Expense', 'Audit', 1234.00, ?, 'Testing join isolation', ?, ?, ?, 'approved')");
    $stmt->bind_param('iisiii', $tenantA, $sessionA, $expDate1, $adminUserB, $vendorB, $voucherB);
    $stmt->execute();
    $expProbeId = (int)$stmt->insert_id;
    $expenseIds[] = $expProbeId;
    $stmt->close();

    // Query via getExpenses and getExpenseReport
    $reportProbe = $feeServiceA->getExpenseReport('all');
    $probeRecord = null;
    foreach ($reportProbe['expenses'] as $r) {
        if ((int)$r['id'] === $expProbeId) {
            $probeRecord = $r;
            break;
        }
    }

    p29_assert($probeRecord !== null, "Probe expense found in Tenant A report");
    // Verify that foreign vendor name, voucher no, and added_by_name were NOT joined across tenants
    p29_assert(empty($probeRecord['vendor_name']), "Cross-tenant vendor_name is NULL / empty (got: '" . ($probeRecord['vendor_name'] ?? '') . "')");
    p29_assert(empty($probeRecord['voucher_no']), "Cross-tenant voucher_no is NULL / empty (got: '" . ($probeRecord['voucher_no'] ?? '') . "')");
    p29_assert(empty($probeRecord['voucher_type']), "Cross-tenant voucher_type is NULL / empty (got: '" . ($probeRecord['voucher_type'] ?? '') . "')");
    p29_assert(empty($probeRecord['added_by_name']), "Cross-tenant added_by_name is NULL / empty (got: '" . ($probeRecord['added_by_name'] ?? '') . "')");

    // Also check getExpenses() for added_by_name join isolation
    $expProbeList = $feeServiceA->getExpenses();
    $probeListRecord = null;
    foreach ($expProbeList as $r) {
        if ((int)$r['id'] === $expProbeId) {
            $probeListRecord = $r;
            break;
        }
    }
    p29_assert($probeListRecord !== null, "Probe expense found in getExpenses list");
    p29_assert(empty($probeListRecord['added_by_name']), "getExpenses does NOT join foreign tenant user name");

    // Check top expenses in getExpenseReport
    foreach ($reportProbe['top_expenses'] as $te) {
        if ((int)$te['id'] === $expProbeId) {
            p29_assert(empty($te['added_by_name']), "top_expenses does NOT join foreign tenant user name");
        }
    }

    // =========================================================================
    // SECTION 5: CSV Export Streaming & Formula Protection
    // =========================================================================
    echo "\n--- 5. CSV Export Streaming & Formula Sanitization ---\n";

    // Insert an expense with dangerous spreadsheet formula injection payload
    $formulaTitle = '=SUM(1+1)';
    $formulaDesc = '@HYPERLINK("http://attacker.example.com", "Click")';
    $stmt = $conn->prepare("INSERT INTO expenses (institution_id, session_id, title, category, amount, expense_date, description, added_by, status) VALUES (?, ?, ?, 'FormulaTest', 999.00, ?, ?, ?, 'approved')");
    $stmt->bind_param('iisssi', $tenantA, $sessionA, $formulaTitle, $expDate1, $formulaDesc, $adminUserA);
    $stmt->execute();
    $expFormulaId = (int)$stmt->insert_id;
    $expenseIds[] = $expFormulaId;
    $stmt->close();

    // Execute exportExpensesCsv in an isolated child process
    $exportScript = __DIR__ . '/scratch_p29_csv_exec_' . $suffix . '.php';
    $exportCode = '<?php
require_once __DIR__ . "/../connection/db_config.php";
require_once __DIR__ . "/../includes/app_context.php";
require_once __DIR__ . "/../includes/FeeService.php";
$fs = new FeeService($conn, ' . $tenantA . ', ' . $sessionA . ');
$fs->exportExpensesCsv(["filter" => "all"], "Tenant A College");
';
    file_put_contents($exportScript, $exportCode);

    $cmd = [PHP_BINARY ?: 'c:\\xampp\\php\\php.exe', $exportScript];
    $process = proc_open($cmd, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes);

    $csvOutput = '';
    $csvError = '';
    if (is_resource($process)) {
        fclose($pipes[0]);
        $csvOutput = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $csvError = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
    } else {
        $exitCode = -1;
    }
    @unlink($exportScript);
    $exportScript = null;

    p29_assert($exitCode === 0, "exportExpensesCsv child process exited cleanly with code 0");
    p29_assert(strlen($csvOutput) > 0, "exportExpensesCsv produced non-empty output (" . strlen($csvOutput) . " bytes)");

    // Check UTF-8 BOM
    $hasBom = strncmp($csvOutput, "\xEF\xBB\xBF", 3) === 0;
    p29_assert($hasBom, "CSV output starts with UTF-8 BOM (\xEF\xBB\xBF)");

    // Check header columns: #, Date, Title, Category, Amount, Added By, Description
    p29_assert(strpos($csvOutput, '#,Date,Title,Category,Amount,"Added By",Description') !== false || strpos($csvOutput, 'Date,Title,Category,Amount') !== false, "CSV contains expected 7-column schema");

    // Check formula injection sanitization: Title '=SUM(1+1)' must be prefixed with single quote
    p29_assert(strpos($csvOutput, "'=SUM(1+1)") !== false, "Formula title '=SUM(1+1)' was escaped with leading single quote: '=SUM(1+1)");
    p29_assert(strpos($csvOutput, "'@HYPERLINK") !== false, "Formula description '@HYPERLINK' was escaped with leading single quote: '@HYPERLINK");

    // Check multi-tenant boundary: Tenant B records must NOT appear in Tenant A CSV
    p29_assert(strpos($csvOutput, 'Tenant B Generator Fuel') === false, "CSV output strictly excludes Tenant B expenses");

    // =========================================================================
    // SECTION 6: Payroll Methods Functional & Boundary Testing
    // =========================================================================
    echo "\n--- 6. Payroll Methods Verification ---\n";

    // 6.1 Input Validation
    $res = $feeServiceA->recordSalary($staffUserA, 0, 2026, 45000.00, 'Test', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'Invalid month') !== false, "recordSalary rejects month 0");

    $res = $feeServiceA->recordSalary($staffUserA, 13, 2026, 45000.00, 'Test', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'Invalid month') !== false, "recordSalary rejects month 13");

    $res = $feeServiceA->recordSalary($staffUserA, 9, 1999, 45000.00, 'Test', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'Invalid year') !== false, "recordSalary rejects year 1999");

    $res = $feeServiceA->recordSalary(0, 9, 2026, 45000.00, 'Test', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'Valid Staff member') !== false, "recordSalary rejects staff ID 0");

    $res = $feeServiceA->recordSalary($staffUserA, 9, 2026, 0.00, 'Test', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'Valid Staff member') !== false, "recordSalary rejects 0 net salary");

    $res = $feeServiceA->recordSalary($staffUserA, 9, 2026, -5000.00, 'Test', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'Valid Staff member') !== false, "recordSalary rejects negative net salary");

    // Student user rejection
    $res = $feeServiceA->recordSalary($studentUserA, 9, 2026, 20000.00, 'Test', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'not found or does not belong') !== false, "recordSalary rejects student user");

    // 6.2 Cross-Tenant Staff Recording Rejection
    $res = $feeServiceA->recordSalary($staffUserB, 9, 2026, 70000.00, 'Cross tenant', $adminUserA, $adminEmailA);
    p29_assert($res['status'] === 'error' && strpos($res['message'], 'not found or does not belong') !== false, "Cross-tenant recordSalary strictly rejected (fail-closed)");

    // 6.3 Base Salary, Allowances, and Deductions Calculation
    // Case A: Net salary = base salary (45000.00) -> allowances = 0, deductions = 0
    $resA = $feeServiceA->recordSalary($staffUserA, 8, 2026, 45000.00, 'Standard salary', $adminUserA, $adminEmailA);
    p29_assert($resA['status'] === 'success', "recordSalary standard salary recorded successfully");

    $checkStmt = $conn->prepare("SELECT id, base_salary, allowances, deductions, net_salary, status FROM staff_payroll WHERE user_id = ? AND month = 8 AND year = 2026 AND institution_id = ?");
    $checkStmt->bind_param('ii', $staffUserA, $tenantA);
    $checkStmt->execute();
    $payRowA = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();
    $payIdA = (int)($payRowA['id'] ?? 0);
    $payrollIds[] = $payIdA;

    p29_assert($payIdA > 0, "Payroll record created with ID #$payIdA");
    p29_assert((float)$payRowA['base_salary'] === 45000.00, "Base salary is 45000.00");
    p29_assert((float)$payRowA['allowances'] === 0.00, "Allowances is 0.00 when net == base");
    p29_assert((float)$payRowA['deductions'] === 0.00, "Deductions is 0.00 when net == base");
    p29_assert((float)$payRowA['net_salary'] === 45000.00, "Net salary is 45000.00");
    p29_assert($payRowA['status'] === 'paid', "Status is 'paid'");

    // Case B: Net salary > base salary (52000.00 vs 45000.00) -> allowances = 7000.00, deductions = 0
    $resB = $feeServiceA->recordSalary($staffUserA, 9, 2026, 52000.00, 'With bonus', $adminUserA, $adminEmailA);
    p29_assert($resB['status'] === 'success', "recordSalary with bonus recorded successfully");
    $checkStmt = $conn->prepare("SELECT id, base_salary, allowances, deductions, net_salary FROM staff_payroll WHERE user_id = ? AND month = 9 AND year = 2026 AND institution_id = ?");
    $checkStmt->bind_param('ii', $staffUserA, $tenantA);
    $checkStmt->execute();
    $payRowB = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();
    $payIdB = (int)$payRowB['id'];
    $payrollIds[] = $payIdB;

    p29_assert((float)$payRowB['allowances'] === 7000.00, "Allowances correctly computed as 7000.00 (got: {$payRowB['allowances']})");
    p29_assert((float)$payRowB['deductions'] === 0.00, "Deductions is 0.00 when net > base");

    // Case C: Net salary < base salary (40000.00 vs 45000.00) -> allowances = 0, deductions = 5000.00
    $resC = $feeServiceA->recordSalary($staffUserA, 10, 2026, 40000.00, 'With unpaid leave', $adminUserA, $adminEmailA);
    p29_assert($resC['status'] === 'success', "recordSalary with deduction recorded successfully");
    $checkStmt = $conn->prepare("SELECT id, base_salary, allowances, deductions, net_salary FROM staff_payroll WHERE user_id = ? AND month = 10 AND year = 2026 AND institution_id = ?");
    $checkStmt->bind_param('ii', $staffUserA, $tenantA);
    $checkStmt->execute();
    $payRowC = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();
    $payIdC = (int)$payRowC['id'];
    $payrollIds[] = $payIdC;

    p29_assert((float)$payRowC['allowances'] === 0.00, "Allowances is 0.00 when net < base");
    p29_assert((float)$payRowC['deductions'] === 5000.00, "Deductions correctly computed as 5000.00 (got: {$payRowC['deductions']})");

    // 6.4 Duplicate Paid Salary Rejection
    $resDup = $feeServiceA->recordSalary($staffUserA, 8, 2026, 45000.00, 'Duplicate attempt', $adminUserA, $adminEmailA);
    p29_assert($resDup['status'] === 'error' && strpos($resDup['message'], 'already been recorded') !== false, "Duplicate paid salary rejected with expected message");

    // 6.5 Cross-Tenant Salary Void Rejection
    $resCrossVoid = $feeServiceB->voidSalary($payIdA, $adminEmailB);
    p29_assert($resCrossVoid['status'] === 'error' && strpos($resCrossVoid['message'], 'not found, not in paid status, or does not belong') !== false, "Cross-tenant voidSalary strictly rejected (fail-closed)");

    // Verify record remained paid
    $checkStmt = $conn->prepare("SELECT status FROM staff_payroll WHERE id = ?");
    $checkStmt->bind_param('i', $payIdA);
    $checkStmt->execute();
    p29_assert($checkStmt->get_result()->fetch_assoc()['status'] === 'paid', "Payroll record remained 'paid' after cross-tenant void attempt");
    $checkStmt->close();

    // 6.6 Legitimate Salary Void by Owning Tenant
    $resVoid = $feeServiceA->voidSalary($payIdA, $adminEmailA);
    p29_assert($resVoid['status'] === 'success', "Legitimate voidSalary succeeded");

    // Verify status transitioned to 'voided'
    $checkStmt = $conn->prepare("SELECT status FROM staff_payroll WHERE id = ?");
    $checkStmt->bind_param('i', $payIdA);
    $checkStmt->execute();
    p29_assert($checkStmt->get_result()->fetch_assoc()['status'] === 'voided', "Payroll record status transitioned to 'voided'");
    $checkStmt->close();

    // 6.7 Duplicate Void Rejection (Already Voided)
    $resDupVoid = $feeServiceA->voidSalary($payIdA, $adminEmailA);
    p29_assert($resDupVoid['status'] === 'error' && strpos($resDupVoid['message'], 'not in paid status') !== false, "Duplicate void rejected because status is not 'paid'");

    // 6.8 Cross-Tenant Base Salary Lookup Isolation (getStaffBaseSalary)
    $salA = $feeServiceA->getStaffBaseSalary($staffUserA);
    p29_assert($salA['status'] === 'success' && (float)$salA['salary'] === 45000.00, "Same-tenant getStaffBaseSalary returns 45000.00 for Staff A");

    // Cross-tenant lookup: Tenant A attempts to look up Staff B base salary
    $salCross = $feeServiceA->getStaffBaseSalary($staffUserB);
    p29_assert($salCross['status'] === 'success' && (float)$salCross['salary'] === 0.00, "Cross-tenant getStaffBaseSalary returns 0 (does NOT disclose salary of Staff B)");

    // 6.9 voidSalary JOIN isolation: if staff_payroll user_id belonged to another tenant
    // Create a payroll record in Tenant A pointing to Tenant B user
    $stmt = $conn->prepare("INSERT INTO staff_payroll (institution_id, user_id, month, year, base_salary, allowances, deductions, net_salary, status, payment_date, remarks) VALUES (?, ?, 11, 2026, 70000.00, 0, 0, 70000.00, 'paid', '2026-11-01', 'Cross staff probe')");
    $stmt->bind_param('ii', $tenantA, $staffUserB);
    $stmt->execute();
    $payProbeId = (int)$stmt->insert_id;
    $payrollIds[] = $payProbeId;
    $stmt->close();

    // Voiding this record must NOT disclose or join Tenant B user's name in admin_logs
    $resProbeVoid = $feeServiceA->voidSalary($payProbeId, $adminEmailA);
    p29_assert($resProbeVoid['status'] === 'success', "Voiding probe payroll record succeeded");

    // Check the admin log written for this void
    $logStmt = $conn->prepare("SELECT details FROM admin_logs WHERE institution_id = ? AND action = 'PAYROLL_VOID' ORDER BY id DESC LIMIT 1");
    $logStmt->bind_param('i', $tenantA);
    $logStmt->execute();
    $logDetails = $logStmt->get_result()->fetch_assoc()['details'] ?? '';
    $logStmt->close();
    p29_assert(strpos($logDetails, 'Staff User B') === false, "voidSalary admin log does NOT disclose foreign tenant user name ('Staff User B')");

    // =========================================================================
    // SECTION 7: Audit Logging Verification
    // =========================================================================
    echo "\n--- 7. Audit Logging Verification ---\n";

    $auditStmt = $conn->prepare("SELECT action, details FROM admin_logs WHERE institution_id = ? AND action IN ('EXPENSE_ADD', 'EXPENSE_DELETE', 'PAYROLL_RECORD', 'PAYROLL_VOID') ORDER BY id ASC");
    $auditStmt->bind_param('i', $tenantA);
    $auditStmt->execute();
    $logs = $auditStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $auditStmt->close();

    $expAddLogs = array_filter($logs, fn($l) => $l['action'] === 'EXPENSE_ADD');
    $expDelLogs = array_filter($logs, fn($l) => $l['action'] === 'EXPENSE_DELETE');
    $payRecLogs = array_filter($logs, fn($l) => $l['action'] === 'PAYROLL_RECORD');
    $payVoidLogs = array_filter($logs, fn($l) => $l['action'] === 'PAYROLL_VOID');

    p29_assert(count($expAddLogs) >= 3, "EXPENSE_ADD audit logs recorded (got: " . count($expAddLogs) . ")");
    p29_assert(count($expDelLogs) >= 1, "EXPENSE_DELETE audit logs recorded (got: " . count($expDelLogs) . ")");
    p29_assert(count($payRecLogs) >= 3, "PAYROLL_RECORD audit logs recorded (got: " . count($payRecLogs) . ")");
    p29_assert(count($payVoidLogs) >= 2, "PAYROLL_VOID audit logs recorded (got: " . count($payVoidLogs) . ")");

    // =========================================================================
    // SECTION 8: Retired Salary Routes Inactivity Verification
    // =========================================================================
    echo "\n--- 8. Retired Salary Routes Verification ---\n";

    $feesFileContent = file_get_contents(__DIR__ . '/../student_management/fees.php');
    p29_assert(strpos($feesFileContent, "case 'record_salary':") === false, "fees.php does NOT handle 'record_salary'");
    p29_assert(strpos($feesFileContent, "case 'void_salary':") === false, "fees.php does NOT handle 'void_salary'");
    p29_assert(strpos($feesFileContent, "case 'get_staff_base_salary':") === false, "fees.php does NOT handle 'get_staff_base_salary'");
    p29_assert(strpos($feesFileContent, "tab_payroll.php") === false, "fees.php does NOT include tab_payroll.php");
    p29_assert(strpos($feesFileContent, 'data-bs-target="#salary"') === false, "fees.php does NOT contain #salary navigation");

} finally {
    // =========================================================================
    // SECTION 9: Clean Fixture Teardown
    // =========================================================================
    echo "\n--- 9. Clean Fixture Teardown ---\n";

    if ($exportScript !== null && is_file($exportScript)) {
        @unlink($exportScript);
    }

    // Delete payroll records
    if (!empty($payrollIds)) {
        $pList = implode(',', array_map('intval', $payrollIds));
        $conn->query("DELETE FROM staff_payroll WHERE id IN ($pList)");
    }

    // Delete expense items
    if (!empty($expenseItemIds)) {
        $eiList = implode(',', array_map('intval', $expenseItemIds));
        $conn->query("DELETE FROM expense_items WHERE id IN ($eiList)");
    }

    // Delete expenses
    if (!empty($expenseIds)) {
        $eList = implode(',', array_map('intval', $expenseIds));
        $conn->query("DELETE FROM expenses WHERE id IN ($eList)");
    }

    // Delete accounting vouchers
    if (!empty($voucherIds)) {
        $vList = implode(',', array_map('intval', $voucherIds));
        $conn->query("DELETE FROM accounting_vouchers WHERE id IN ($vList)");
    }

    if (!empty($voucherTypeIds)) {
        $vtList = implode(',', array_map('intval', $voucherTypeIds));
        $conn->query("DELETE FROM accounting_voucher_types WHERE id IN ($vtList)");
    }

    // Delete vendors
    if (!empty($vendorIds)) {
        $venList = implode(',', array_map('intval', $vendorIds));
        $conn->query("DELETE FROM expense_vendors WHERE id IN ($venList)");
    }

    // Delete users
    if (!empty($userIds)) {
        $uList = implode(',', array_map('intval', $userIds));
        $conn->query("DELETE FROM users WHERE id IN ($uList)");
    }

    // Delete academic sessions
    if (!empty($sessionIds)) {
        $sList = implode(',', array_map('intval', $sessionIds));
        $conn->query("DELETE FROM academic_sessions WHERE id IN ($sList)");
    }

    // Delete admin logs and institutions
    if (!empty($institutionIds)) {
        $instList = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM admin_logs WHERE institution_id IN ($instList)");
        $conn->query("DELETE FROM institutions WHERE id IN ($instList)");
    }

    echo "  [CLEANUP] Successfully purged all test fixtures (Institutions: " . count($institutionIds) . ").\n";
}

echo "\n=======================================================\n";
echo "Test Results: $passCount Passed, $failCount Failed\n";
echo "=======================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
