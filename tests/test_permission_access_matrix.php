<?php
/**
 * ScholarAIMS - Permission Access Matrix & Module Authorization Test Suite
 * 
 * Verifies:
 * 1. Catalog parity between RoleService and StaffService (26 permissions).
 * 2. 8 System Roles default permission profiles.
 * 3. Runtime checkPermission() behavior across all 26 individual permissions.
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

matrix_assert(count($roleCatalog) === 26, "RoleService contains exactly 26 module permissions (found: " . count($roleCatalog) . ")");
matrix_assert(count($staffCatalog) === 26, "StaffService contains exactly 26 module permissions (found: " . count($staffCatalog) . ")");
matrix_assert(isset($roleCatalog['override_seat_capacity']), "Seat-capacity override is assignable through the role catalog");

foreach ($roleCatalog as $key => $label) {
    matrix_assert(isset($staffCatalog[$key]), "StaffService includes permission key '$key'");
    matrix_assert($staffCatalog[$key] === $label, "Label matches for key '$key' ('$label')");
}

// --- Case 2: System Roles Default Permissions ---
echo "--- Case 2: System Roles Default Permissions Profiles ---\n";
$systemRoles = RoleService::getSystemRolesMap();
matrix_assert(count($systemRoles) === 8, "Exactly 8 system roles defined (found: " . count($systemRoles) . ")");

$expectedSystemPerms = [
    'admin'       => 'all',
    'principal'   => 'all',
    'teacher'     => 'students,attendance,homework,performance,online_classes,quizzes',
    'staff'       => 'students,attendance',
    'hod'         => 'students,attendance,manage_classes,subjects',
    'coordinator' => 'students,attendance,timetable,subjects',
    'accountant'  => 'finance,fee_invoices,audit_logs',
    'operator'    => 'students,attendance,registration_records'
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

// D. Test Student Role Fail-Closed
$_SESSION['role'] = 'student';
$_SESSION['permissions'] = ['all']; // even if malformed with 'all'
foreach (array_keys($roleCatalog) as $permKey) {
    matrix_assert(checkPermission($permKey) === false, "Student role strictly blocked from module '$permKey' (fails closed)");
}

// --- Case 4: Multi-Tenant Custom Role Permissions in Database ---
echo "--- Case 4: Database-Backed Custom Role Permission Resolution ---\n";

$prefix = 'PERM_TEST_' . time() . '_';
$conn->query("INSERT INTO institutions (institution_name, email, approval_status, plan_type, currency_symbol) VALUES ('{$prefix}Inst', '{$prefix}@test.com', 'approved', 'pro', 'Rs.')");
$testTenantId = (int)$conn->insert_id;
matrix_assert($testTenantId > 0, "Created temporary test institution (ID: $testTenantId)");

$customSlug = 'academic_reg';
$customRoleRes = RoleService::createRole($conn, $testTenantId, 'Academic Registrar', $customSlug, 'admin@test.com', 'Registrar Officer');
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
$updRes = RoleService::updatePermissions($conn, $testTenantId, $roleId, $permsToAssign, 'admin@test.com', 'Senior Registrar');
matrix_assert(($updRes['success'] ?? false) === true, "Updated permissions for custom role");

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

// --- Teardown ---
echo "--- Teardown: Cleaning Test Fixtures ---\n";
$conn->query("DELETE FROM roles WHERE institution_id = $testTenantId");
$conn->query("DELETE FROM users WHERE institution_id = $testTenantId");
$conn->query("DELETE FROM institutions WHERE id = $testTenantId");
echo "  [CLEAN] Removed test institution $testTenantId.\n";

echo "\n🎉 ALL PERMISSION ACCESS MATRIX TESTS PASSED!\n";
