<?php
/**
 * ScholarAIMS - Permission Access Matrix & Module Authorization Test Suite
 * 
 * Verifies:
 * 1. Catalog parity between RoleService and StaffService.
 * 2. System role default permission profiles.
 * 3. Runtime checkPermission() behavior across all individual permissions.
 * 4. Administrator and Principal 'all' access enforcement.
 * 5. Fail-closed security for student and unauthorized roles.
 * 6. Multi-tenant custom role database-backed permission resolution.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/RoleService.php';
require_once __DIR__ . '/../includes/StaffService.php';
require_once __DIR__ . '/../includes/app_context.php';

function matrix_assert(bool $condition, string $message): void {
    if (!$condition) {
        echo "  [FAIL] $message\n";
        exit(1);
    }
    echo "  [PASS] $message\n";
}

echo "=== Running Permission Access Matrix Verification Suite ===\n";

// --- Case 1: Catalog Parity Verification ---
echo "--- Case 1: Module Catalog & Parity Verification ---\n";
$roleCatalog = RoleService::getModuleCatalog();
$staffCatalog = StaffService::FULL_MODULES_LIST;

matrix_assert(count($roleCatalog) > 0, "RoleService exposes a non-empty canonical permission catalog (found: " . count($roleCatalog) . ")");
matrix_assert(count($staffCatalog) === count($roleCatalog), "StaffService exposes the same number of canonical permissions (found: " . count($staffCatalog) . ")");
matrix_assert(isset($roleCatalog['override_seat_capacity']), "Seat-capacity override is assignable through the role catalog");
matrix_assert(isset($roleCatalog['admission_lifecycle']), "Admission lifecycle is assignable through the role catalog");
matrix_assert(isset($roleCatalog['admission_students']), "Admission Students is independently assignable");
matrix_assert(isset($roleCatalog['admission_intake']), "Admission Intake is independently assignable");
matrix_assert(isset($roleCatalog['issue_admission_form_voucher']), "Admission form voucher issuance is independently assignable");
matrix_assert(isset($roleCatalog['delete_admission_form_voucher']), "Admission form voucher deletion is independently assignable");
matrix_assert(isset($roleCatalog['student_permanent_delete']), "OTP-protected permanent student deletion is independently assignable");
matrix_assert(isset($roleCatalog['admission_collect_fees']), "Admission Collect Fees is independently assignable");
matrix_assert(isset($roleCatalog['admission_reports']), "Admission Reports is independently assignable");
matrix_assert(isset($roleCatalog['admission_locations']), "Admission Locations is independently assignable");
matrix_assert(isset($roleCatalog['exam_students']), "Registration & Examination Students is independently assignable");
matrix_assert(isset($roleCatalog['sbte_correction_request'], $roleCatalog['sbte_correction_review']), "Dispatch request and approval are independently assignable");
matrix_assert(isset($roleCatalog['exam_students_manage']), "Registration & Examination Students write access is independently assignable");
matrix_assert(isset($roleCatalog['student_payment_lifecycle_view']), "Student Payment Lifecycle view access is independently assignable");
matrix_assert(isset($roleCatalog['approve_fee_exemption']), "Fee concession approval is independently assignable");
matrix_assert(strpos(file_get_contents(__DIR__ . '/../includes/app_context.php'), "'approve_fee_exemption'") !== false, "Fee concession approval action is not blocked by global module enablement");
foreach ([
    'attendance_records', 'attendance_scanning', 'attendance_scan_records',
    'fee_management', 'expense_management', 'fee_reports', 'accounting_daybook', 'finance_settings', 'finance_help',
    'library_analytics', 'library_books', 'library_transactions', 'library_audit', 'staff_library',
    'communication_logs', 'roll_number_settings', 'exam_students', 'exam_students_manage', 'exam_results',
] as $pagePermission) {
    matrix_assert(isset($roleCatalog[$pagePermission]), "Page permission '$pagePermission' is independently assignable");
}
matrix_assert(isset($roleCatalog['dashboard_admissions']), "Admissions Dashboard is independently assignable");
matrix_assert(isset($roleCatalog['dashboard_finance']), "Finance Dashboard is independently assignable");
matrix_assert(isset($roleCatalog['dashboard_examinations']), "Examination Dashboard is independently assignable");
matrix_assert(isset($roleCatalog['grading']), "Assessment Setup is independently assignable");
matrix_assert(isset($roleCatalog['payroll']), "Payroll is independently assignable");
matrix_assert(isset($roleCatalog['timetable_manage']), "Timetable management is independently assignable");
matrix_assert(isset($roleCatalog['promotion_management']), "Promotion Management is independently assignable");
matrix_assert(isset($roleCatalog['qr_generator']), "Bulk QR Generator is independently assignable");
matrix_assert(isset($roleCatalog['transfer_student']), "Student transfer actions are independently assignable");
matrix_assert($roleCatalog === $staffCatalog, "Role and staff authorization screens use the same canonical catalog");

foreach ($roleCatalog as $key => $label) {
    matrix_assert(isset($staffCatalog[$key]), "StaffService includes permission key '$key'");
    matrix_assert($staffCatalog[$key] === $label, "Label matches for key '$key' ('$label')");
}

// --- Case 2: Editable Starter Role Permission Templates ---
echo "--- Case 2: Editable Starter Role Permission Profiles ---\n";
$systemRoles = RoleService::getSystemRolesMap();
matrix_assert(count($systemRoles) === 12, "Exactly 12 starter roles defined (found: " . count($systemRoles) . ")");

$expectedSystemPerms = [
    'super_admin' => 'all',
    'admin'       => 'all',
    'principal'   => 'all',
    'teacher'     => 'dashboard_faculty,students,attendance,homework,performance,online_classes,quizzes',
    'staff'       => 'dashboard_faculty,students,attendance',
    'hod'         => 'dashboard_faculty,students,attendance,attendance_records,performance,manage_classes,subjects,timetable',
    'coordinator' => 'dashboard_faculty,students,attendance,timetable,timetable_manage,subjects',
    'accountant'  => 'dashboard_finance,finance,fee_management,expense_management,fee_invoices,fee_invoice_view,fee_invoice_issue,fee_payment_collect,emergency_receipts,emergency_receipt_issue,emergency_receipt_reconcile,fee_invoice_notify,fee_invoice_export,fee_reports,fee_report_export,bank_reconciliation_view,bank_reconciliation_upload,bank_reconciliation_export,accounting_daybook,finance_help,payroll',
    'finance_hod' => 'dashboard_finance,finance,fee_management,expense_management,fee_invoices,fee_invoice_view,fee_invoice_issue,fee_payment_collect,emergency_receipts,emergency_receipt_issue,emergency_receipt_reconcile,fee_invoice_notify,fee_invoice_export,fee_reports,fee_report_export,bank_reconciliation_view,bank_reconciliation_upload,bank_reconciliation_export,accounting_daybook,finance_help,payroll,finance_settings,fee_payment_reverse,fee_payment_date_adjust,admission_form_payment_date_adjust,fee_invoice_discount,fee_invoice_adjust,fee_invoice_delete,fee_plan_configure,approve_fee_exemption,bank_reconciliation_post',
    'operator'    => 'dashboard_admissions,admission_students,registration_records',
    'admission_officer' => 'dashboard_admissions,admission_students,registration_records,admission_intake,issue_admission_form_voucher,admission_collect_fees,admission_reports,admission_locations,admission_lifecycle,admission_installment_terms,view_lifecycle_history',
    'admissions_hod' => 'dashboard_admissions,admission_students,registration_records,admission_intake,issue_admission_form_voucher,admission_collect_fees,admission_reports,admission_locations,admission_lifecycle,admission_installment_terms,view_lifecycle_history,delete_admission_form_voucher,override_seat_capacity,freeze_admission,resume_admission,cancel_admission,dropout_student,readmit_student,transfer_student,issue_refund'
];

foreach ($expectedSystemPerms as $slug => $expected) {
    matrix_assert(isset($systemRoles[$slug]), "System role '$slug' exists in role map");
    matrix_assert($systemRoles[$slug]['perms'] === $expected, "System role '$slug' has expected permissions: '$expected'");
}

// --- Case 3: Runtime checkPermission() Across All Permissions ---
echo "--- Case 3: Runtime checkPermission() Evaluation ---\n";

// A. Test 'all' permission (used by Admin & Principal)
$_SESSION['role'] = 'principal';
$_SESSION['permissions'] = ['all'];
$_SESSION['institution_id'] = 99999;
$_SESSION['perms_refresh_time'] = time() + 3600;

foreach (array_keys($roleCatalog) as $permKey) {
    matrix_assert(checkPermission($permKey) === true, "Principal ('all') has access to module '$permKey'");
}

// B. Test Granular Permission Evaluation (Teacher profile)
$_SESSION['role'] = 'teacher';
$_SESSION['permissions'] = explode(',', $systemRoles['teacher']['perms']);

$teacherPerms = $_SESSION['permissions'];
foreach (array_keys($roleCatalog) as $permKey) {
    $expected = in_array($permKey, $teacherPerms, true);
    $actual = checkPermission($permKey);
    matrix_assert($actual === $expected, "Teacher permission for '$permKey' correctly evaluates to " . ($expected ? 'true' : 'false'));
}

// C. Test Special Actions (e.g. edit_past_attendance)
$_SESSION['role'] = 'teacher';
$_SESSION['permissions'] = ['attendance']; // has attendance, but NOT edit_past_attendance
matrix_assert(checkPermission('attendance') === true, "Staff with attendance has access to attendance");
matrix_assert(checkPermission('edit_past_attendance') === false, "Staff without edit_past_attendance is blocked from editing past records");

$_SESSION['permissions'][] = 'edit_past_attendance';
matrix_assert(checkPermission('edit_past_attendance') === true, "Staff with explicit edit_past_attendance is granted access");

$_SESSION['permissions'] = ['delete_admission_form_voucher'];
matrix_assert(checkPermission('delete_admission_form_voucher') === true, "Staff with explicit voucher-delete permission is granted access");

// Action permissions are authorized independently from institution feature modules.
// Only the parent `timetable` feature is module-configurable.
$_SESSION['role'] = 'coordinator';
$_SESSION['permissions'] = ['timetable', 'timetable_manage'];
matrix_assert(checkPermission('timetable_manage') === true, "Coordinator with explicit timetable_manage can perform timetable actions");

// E. Test Student Role Fail-Closed
$_SESSION['role'] = 'student';
$_SESSION['permissions'] = ['all']; // even if malformed with 'all'
foreach (array_keys($roleCatalog) as $permKey) {
    matrix_assert(checkPermission($permKey) === false, "Student role strictly blocked from module '$permKey' (fails closed)");
}

// --- Case 4: Multi-Tenant Custom Role Permissions in Database ---
echo "--- Case 4: Database-Backed Custom Role Permission Resolution ---\n";

$prefix = 'DEV_TEST_PERM_' . time() . '_';
$conn->query("INSERT INTO institutions (institution_name, email, approval_status, plan_type, currency_symbol) VALUES ('{$prefix}Inst', '{$prefix}@test.com', 'approved', 'pro', 'Rs.')");
$testTenantId = (int)$conn->insert_id;
matrix_assert($testTenantId > 0, "Created temporary test institution (ID: $testTenantId)");
matrix_assert(RoleService::seedInitialRoles($conn, $testTenantId), 'Provisioned editable starter roles for the temporary institution');
$staffService = new StaffService($conn);
matrix_assert($staffService->getRolePermissions($testTenantId, 'admin') === array_keys($staffCatalog), "Admin role defaults expand all canonical permissions for account creation");

$adminEmail = $prefix . 'admin@example.invalid';
$adminHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
$admin = $conn->prepare("INSERT INTO users(institution_id,name,email,role,password) VALUES (?, 'DEV_TEST_Admin', ?, 'super_admin', ?)");
$admin->bind_param('iss', $testTenantId, $adminEmail, $adminHash);
matrix_assert($admin->execute(), 'Seed tenant administrator for role audit events');
$admin->close();
$customSlug = 'academic_reg';
$customRoleRes = RoleService::createRole($conn, $testTenantId, 'Academic Registrar', $customSlug, $adminEmail, 'Registrar Officer');
matrix_assert(($customRoleRes['success'] ?? false) === true, "Created custom role 'Academic Registrar'");

// Fetch role id
$rStmt = $conn->prepare("SELECT id FROM roles WHERE institution_id = ? AND role_slug = ?");
$rStmt->bind_param("is", $testTenantId, $customSlug);
$rStmt->execute();
$roleId = (int)($rStmt->get_result()->fetch_assoc()['id'] ?? 0);
$rStmt->close();
matrix_assert($roleId > 0, "Retrieved custom role ID: $roleId");

// Configure permissions on this custom role
$permsToAssign = ['registration_form', 'registration_records', 'admit_card_builder', 'id_card_builder', 'students'];
$updRes = RoleService::updatePermissions($conn, $testTenantId, $roleId, $permsToAssign, $adminEmail, 'super_admin', ['all'], 'Senior Registrar');
matrix_assert(($updRes['success'] ?? false) === true, "Updated permissions for custom role");

// A NULL user override inherits the role and the access modal must display
// those effective permissions instead of misleadingly showing every box empty.
$inheritEmail = strtolower($prefix) . 'inherit@test.local';
$inheritPassword = password_hash('DEV_TEST_password', PASSWORD_DEFAULT);
$uStmt = $conn->prepare("INSERT INTO users (name, email, password, role, institution_id, permissions, is_verified) VALUES ('Inherited Permission Test', ?, ?, ?, ?, NULL, 1)");
$uStmt->bind_param('sssi', $inheritEmail, $inheritPassword, $customSlug, $testTenantId);
$uStmt->execute();
$inheritUserId = (int)$conn->insert_id;
$uStmt->close();

$inheritDetails = $staffService->getStaffDetails($testTenantId, $inheritUserId);
matrix_assert(($inheritDetails['success'] ?? false) === true, "Inherited-permission staff account can be loaded");
matrix_assert(($inheritDetails['data']['permissions_inherited'] ?? false) === true, "Access modal marks role-derived permissions as inherited");
matrix_assert(in_array('students', $inheritDetails['data']['permissions'] ?? [], true), "Access modal displays inherited role permissions as checked");

// An empty user-specific permission value must deny all instead of inheriting
// the permissions assigned to the user's role.
$denyEmail = strtolower($prefix) . 'deny@test.local';
$denyPassword = password_hash('DEV_TEST_password', PASSWORD_DEFAULT);
$emptyPermissions = '';
$uStmt = $conn->prepare("INSERT INTO users (name, email, password, role, institution_id, permissions, is_verified) VALUES ('Explicit Deny Test', ?, ?, ?, ?, ?, 1)");
$uStmt->bind_param('sssis', $denyEmail, $denyPassword, $customSlug, $testTenantId, $emptyPermissions);
$uStmt->execute();
$denyUserId = (int)$conn->insert_id;
$uStmt->close();

$_SESSION['user_id'] = $denyUserId;
$_SESSION['institution_id'] = $testTenantId;
$_SESSION['role'] = $customSlug;
$_SESSION['permissions'] = ['students'];
$_SESSION['perms_refresh_time'] = time() + 3600;
unset($GLOBALS['request_perms_refreshed']);
matrix_assert(checkPermission('students') === false, "Explicit deny-all replaces stale active-session access on the next request");

$instStmt = $conn->prepare("SELECT * FROM institutions WHERE id = ?");
$instStmt->bind_param('i', $testTenantId);
$instStmt->execute();
$institution = $instStmt->get_result()->fetch_assoc();
$instStmt->close();
$userData = ['name' => 'Explicit Deny Test', 'role' => $customSlug];
$profilePicView = '';
ob_start();
include __DIR__ . '/../student_management/views/layout/sidebar.php';
$denySidebar = ob_get_clean();
matrix_assert(!str_contains($denySidebar, 'data-module="dashboard_home.php"'), "Deny-all account has no dashboard navigation entry");
matrix_assert(!str_contains($denySidebar, 'data-module="students.php?context=academic"'), "Deny-all account has no Students navigation entry");
matrix_assert(!str_contains($denySidebar, 'data-group="academic"'), "Deny-all account has no empty Academic module group");

// Verify in DB
$rStmt = $conn->prepare("SELECT permissions, default_designation FROM roles WHERE id = ? AND institution_id = ?");
$rStmt->bind_param("ii", $roleId, $testTenantId);
$rStmt->execute();
$roleRow = $rStmt->get_result()->fetch_assoc();
$rStmt->close();

$savedPerms = $roleRow['permissions'] ?? '';
$savedList = explode(',', $savedPerms);
matrix_assert(in_array('registration_form', $savedList, true), "Custom role contains registration_form");
matrix_assert(in_array('registration_records', $savedList, true), "Custom role contains registration_records");
matrix_assert(in_array('admit_card_builder', $savedList, true), "Custom role contains admit_card_builder");
matrix_assert(in_array('id_card_builder', $savedList, true), "Custom role contains id_card_builder");
matrix_assert(in_array('students', $savedList, true), "Custom role contains students");
matrix_assert(!in_array('finance', $savedList, true), "Custom role correctly omits finance");
matrix_assert(!in_array('audit_logs', $savedList, true), "Custom role correctly omits audit_logs");
matrix_assert($roleRow['default_designation'] === 'Senior Registrar', "Custom role default designation updated to 'Senior Registrar'");

// Simulate runtime checkPermission with dynamic custom role
$_SESSION['role'] = $customSlug;
$_SESSION['permissions'] = $savedList;
$_SESSION['institution_id'] = $testTenantId;
$_SESSION['perms_refresh_time'] = time() + 3600;

matrix_assert(checkPermission('registration_form') === true, "Custom role has access to registration_form");
matrix_assert(checkPermission('registration_records') === true, "Custom role has access to registration_records");
matrix_assert(checkPermission('admit_card_builder') === true, "Custom role has access to admit_card_builder");
matrix_assert(checkPermission('id_card_builder') === true, "Custom role has access to id_card_builder");
matrix_assert(checkPermission('students') === true, "Custom role has access to students");
matrix_assert(checkPermission('finance') === false, "Custom role is denied access to finance");
matrix_assert(checkPermission('audit_logs') === false, "Custom role is denied access to audit_logs");
matrix_assert(checkPermission('module_management') === false, "Custom role is denied access to module_management");

// A stale session must lose its cached grants if the tenant lookup no longer matches.
foreach ([0, $testTenantId + 1] as $missingTenant) {
    unset($GLOBALS['request_perms_refreshed']);
    $_SESSION['institution_id'] = $missingTenant;
    $_SESSION['user_id'] = $inheritUserId;
    $_SESSION['permissions'] = ['all'];
    unset($GLOBALS['institution']);
    matrix_assert(!checkPermission('students') && $_SESSION['permissions'] === [],
        'Missing or mismatched tenant cannot reuse session grants');
}

// --- Teardown ---
echo "--- Teardown: Cleaning Test Fixtures ---\n";
$conn->query("DELETE FROM audit_events WHERE institution_id = $testTenantId");
$conn->query("DELETE FROM users WHERE institution_id = $testTenantId");
$conn->query("DELETE FROM staff_departments WHERE institution_id = $testTenantId");
$conn->query("DELETE FROM roles WHERE institution_id = $testTenantId");
$conn->query("DELETE FROM institutions WHERE id = $testTenantId");
echo "  [CLEAN] Removed test institution $testTenantId.\n";

echo "\n🎉 ALL PERMISSION ACCESS MATRIX TESTS PASSED!\n";
