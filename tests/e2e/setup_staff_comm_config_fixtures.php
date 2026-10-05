<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../../connection/db_config.php';
require_once __DIR__ . '/../../includes/app_context.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix): void {
    $like = $prefix . '%';

    // Remove email lifecycle rows before the test users they reference disappear.
    foreach (['email_delivery_attempts', 'email_provider_events'] as $table) {
        $stmt = $conn->prepare("
            DELETE FROM {$table}
            WHERE institution_id = ? AND message_id IN (
                SELECT message_id FROM email_queue
                WHERE institution_id = ? AND recipient LIKE ?
            )
        ");
        $stmt->bind_param('iis', $institutionId, $institutionId, $like);
        $stmt->execute();
        $stmt->close();
    }

    foreach (['email_queue', 'email_logs'] as $table) {
        $stmt = $conn->prepare("DELETE FROM {$table} WHERE institution_id = ? AND recipient LIKE ?");
        $stmt->bind_param('is', $institutionId, $like);
        $stmt->execute();
        $stmt->close();
    }

    // Delete test staff salary structures
    $stmt = $conn->prepare("
        DELETE s FROM staff_salary_structures s
        JOIN users u ON s.staff_id = u.id AND u.institution_id = s.institution_id
        WHERE s.institution_id = ? AND u.name LIKE ?
    ");
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // Delete test compiled payroll records
    $stmt = $conn->prepare("
        DELETE pi FROM staff_payroll_items pi
        JOIN users u ON pi.staff_id = u.id AND u.institution_id = pi.institution_id
        WHERE pi.institution_id = ? AND u.name LIKE ?
    ");
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("
        DELETE pr FROM staff_payroll_runs pr
        LEFT JOIN users u ON pr.created_by = u.id AND u.institution_id = pr.institution_id
        WHERE pr.institution_id = ? AND (u.name LIKE ? OR (pr.payroll_month = 'September' AND pr.payroll_year = 2026))
    ");
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // Delete test payroll records
    $stmt = $conn->prepare("
        DELETE p FROM staff_payroll p
        JOIN users u ON p.user_id = u.id
        WHERE p.institution_id = ? AND u.name LIKE ?
    ");
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // Delete test user technologies
    $stmt = $conn->prepare("
        DELETE ut FROM user_technologies ut
        JOIN users u ON ut.user_id = u.id
        WHERE u.institution_id = ? AND u.name LIKE ?
    ");
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // Delete test users
    $stmt = $conn->prepare("DELETE FROM users WHERE institution_id = ? AND (name LIKE ? OR email LIKE ?)");
    $stmt->bind_param('iss', $institutionId, $like, $like);
    $stmt->execute();
    $stmt->close();

    // Delete test announcements
    $stmt = $conn->prepare("DELETE FROM announcements WHERE institution_id = ? AND title LIKE ?");
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // Delete test custom roles
    $stmt = $conn->prepare("DELETE FROM roles WHERE institution_id = ? AND is_system = 0 AND (role_name LIKE ? OR role_slug LIKE ?)");
    $roleSlugLike = strtolower($prefix) . '%';
    $stmt->bind_param('iss', $institutionId, $like, $roleSlugLike);
    $stmt->execute();
    $stmt->close();

    // Delete test technologies & departments
    $stmt = $conn->prepare("
        DELETE t FROM technologies t
        JOIN departments d ON t.dept_id = d.id
        WHERE d.institution_id = ? AND (t.name LIKE ? OR d.name LIKE ?)
    ");
    $stmt->bind_param('iss', $institutionId, $like, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM departments WHERE institution_id = ? AND name LIKE ?");
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    foreach (['email_queue', 'email_logs'] as $table) {
        $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM {$table} WHERE institution_id = ? AND recipient LIKE ?");
        $stmt->bind_param('is', $institutionId, $like);
        $stmt->execute();
        $remaining = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        if ($remaining !== 0) {
            fail("Cleanup left {$remaining} {$table} row(s) for {$prefix}.");
        }
    }
}

$action = 'seed';
$adminEmail = trim((string)(getenv('E2E_ADMIN_EMAIL') ?: ''));
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--action=')) {
        $action = substr($arg, 9);
    } elseif (str_starts_with($arg, '--admin-email=')) {
        $adminEmail = trim(substr($arg, 14));
    }
}

if (empty($adminEmail)) {
    fail("Admin email required: pass --admin-email=<email> or set E2E_ADMIN_EMAIL environment variable.");
}

$uStmt = $conn->prepare("SELECT institution_id FROM users WHERE email = ? LIMIT 1");
$uStmt->bind_param("s", $adminEmail);
$uStmt->execute();
$uRow = $uStmt->get_result()->fetch_assoc();
$uStmt->close();

if (!$uRow || empty($uRow['institution_id'])) {
    fail("Could not resolve institution_id for admin email: '{$adminEmail}'. User does not exist or has no institution assigned.");
}

$institutionId = (int)$uRow['institution_id'];

$prefix = 'E2E_SCC_';

cleanup($conn, $institutionId, $prefix);

if ($action === 'cleanup') {
    echo "Cleaned up E2E Staff, Communication & Configuration fixtures.\n";
    exit(0);
}

// 1. Create Department
$stmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
$deptName = $prefix . 'Department';
$stmt->bind_param('is', $institutionId, $deptName);
if (!$stmt->execute()) {
    fail("Failed to create test department: " . $stmt->error);
}
$deptId = (int)$stmt->insert_id;
$stmt->close();

// 2. Create Technology
$stmt = $conn->prepare("INSERT INTO technologies (dept_id, name) VALUES (?, ?)");
$techName = $prefix . 'Software_Engineering';
$stmt->bind_param('is', $deptId, $techName);
if (!$stmt->execute()) {
    fail("Failed to create test technology: " . $stmt->error);
}
$techId = (int)$stmt->insert_id;
$stmt->close();

// 3. Create Custom Role
$roleName = $prefix . 'Lab_Manager';
$roleSlug = 'e2e_scc_lab_mgr';
$rolePerms = 'students,attendance,homework,announcements';
$stmt = $conn->prepare("INSERT INTO roles (institution_id, role_name, role_slug, permissions, is_system) VALUES (?, ?, ?, ?, 0)");
$stmt->bind_param('isss', $institutionId, $roleName, $roleSlug, $rolePerms);
if (!$stmt->execute()) {
    fail("Failed to create test custom role: " . $stmt->error);
}
$roleId = (int)$stmt->insert_id;
$stmt->close();

// 4. Create Active Staff Member
$passHash = password_hash('TestPass123!', PASSWORD_DEFAULT);
$activeStaffName = $prefix . 'Active_Teacher';
$activeStaffEmail = strtolower($prefix) . 'active@scholaraims.test';
$stmt = $conn->prepare("
    INSERT INTO users (institution_id, name, email, password, role, phone, department_id, designation, base_salary, blocked, created_at)
    VALUES (?, ?, ?, ?, 'teacher', '03009988771', ?, 'Lead Faculty', 75000.00, 0, NOW())
");
$stmt->bind_param('isssi', $institutionId, $activeStaffName, $activeStaffEmail, $passHash, $deptId);
if (!$stmt->execute()) {
    fail("Failed to create active staff: " . $stmt->error);
}
$activeStaffId = (int)$stmt->insert_id;
$stmt->close();

// Link Technology to Staff Member
$stmt = $conn->prepare("INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)");
$stmt->bind_param('ii', $activeStaffId, $techId);
$stmt->execute();
$stmt->close();

// 5. Create Blocked Staff Member
$blockedStaffName = $prefix . 'Blocked_Staff';
$blockedStaffEmail = strtolower($prefix) . 'blocked@scholaraims.test';
$stmt = $conn->prepare("
    INSERT INTO users (institution_id, name, email, password, role, phone, department_id, designation, base_salary, blocked, created_at)
    VALUES (?, ?, ?, ?, 'staff', '03009988772', ?, 'Assistant', 35000.00, 1, NOW())
");
$stmt->bind_param('isssi', $institutionId, $blockedStaffName, $blockedStaffEmail, $passHash, $deptId);
if (!$stmt->execute()) {
    fail("Failed to create blocked staff: " . $stmt->error);
}
$blockedStaffId = (int)$stmt->insert_id;
$stmt->close();

// 6. Create Announcement
$annTitle = $prefix . 'Notice: Examination Guidelines';
$annMsg = 'All faculty and students are informed that midterm exams will begin next week.';
$stmt = $conn->prepare("
    INSERT INTO announcements (institution_id, title, message, audience, target_class, priority, category, created_at)
    VALUES (?, ?, ?, 'all', 'all', 'info', 'Academic', NOW())
");
$stmt->bind_param('iss', $institutionId, $annTitle, $annMsg);
if (!$stmt->execute()) {
    fail("Failed to create test announcement: " . $stmt->error);
}
$annId = (int)$stmt->insert_id;
$stmt->close();

// 7. Create Staff Salary Structure & Payroll Records
$structStmt = $conn->prepare("
    INSERT INTO staff_salary_structures (institution_id, staff_id, employee_code, gross_salary, basic_salary, house_rent, medical_allowance, conveyance_allowance, utility_allowance, disbursement_mode, bank_name, bank_account_no, status)
    VALUES (?, ?, 'EMP-E2E-01', 75000.00, 47250.00, 12750.00, 7500.00, 3750.00, 3750.00, 'Bank', 'Meezan Bank', 'PK99MEZN000123456789', 'active')
    ON DUPLICATE KEY UPDATE gross_salary = VALUES(gross_salary)
");
$structStmt->bind_param('ii', $institutionId, $activeStaffId);
if (!$structStmt->execute()) {
    fail("Failed to create test salary structure: " . $structStmt->error);
}
$structStmt->close();

$payStmt = $conn->prepare("
    INSERT INTO staff_payroll (institution_id, user_id, month, year, base_salary, allowances, deductions, net_salary, status, payment_date, remarks)
    VALUES (?, ?, 9, 2026, 75000.00, 0.00, 5000.00, 70000.00, 'paid', NOW(), 'E2E test salary')
");
$payStmt->bind_param('ii', $institutionId, $activeStaffId);
if (!$payStmt->execute()) {
    fail("Failed to create test payroll record: " . $payStmt->error);
}
$payrollId = (int)$payStmt->insert_id;
$payStmt->close();

$runStmt = $conn->prepare("
    INSERT INTO staff_payroll_runs (institution_id, payroll_month, payroll_year, month_number, run_date, total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable, total_eobi_employee, total_eobi_employer, status, created_by)
    VALUES (?, 'September', 2026, 9, '2026-09-28', 1, 75000.00, 5000.00, 70000.00, 0.00, 0.00, 'draft', ?)
");
$runStmt->bind_param('ii', $institutionId, $activeStaffId);
if (!$runStmt->execute()) {
    fail("Failed to create compiled payroll run: " . $runStmt->error);
}
$payrollRunId = (int)$runStmt->insert_id;
$runStmt->close();

$itemStmt = $conn->prepare("
    INSERT INTO staff_payroll_items (institution_id, payroll_run_id, staff_id, employee_code, staff_name, basic_salary, total_gross, total_deductions, net_salary, disbursement_mode, bank_account_no)
    VALUES (?, ?, ?, 'EMP-E2E-01', ?, 47250.00, 75000.00, 5000.00, 70000.00, 'Bank', 'PK99MEZN000123456789')
");
$itemStmt->bind_param('iiis', $institutionId, $payrollRunId, $activeStaffId, $activeStaffName);
if (!$itemStmt->execute()) {
    fail("Failed to create compiled payroll item: " . $itemStmt->error);
}
$payrollItemId = (int)$itemStmt->insert_id;
$itemStmt->close();

echo json_encode([
    'success'         => true,
    'department_id'   => $deptId,
    'technology_id'   => $techId,
    'custom_role_id'  => $roleId,
    'active_staff_id' => $activeStaffId,
    'blocked_staff_id'=> $blockedStaffId,
    'announcement_id' => $annId,
    'payroll_id'      => $payrollId,
    'payroll_run_id'  => $payrollRunId,
    'payroll_item_id' => $payrollItemId,
    'prefix'          => $prefix
], JSON_PRETTY_PRINT) . PHP_EOL;

exit(0);
