<?php
/**
 * ScholarAIMS - Role vs Designation Separation Verification Suite
 *
 * Verifies:
 * 1. Roles table default_designation column & one-time starter-role provisioning.
 * 2. Custom role creation and update with default_designation.
 * 3. Staff member creation with empty designation defaulting to role default_designation.
 * 4. Staff member creation with custom designation preserving official job title.
 * 5. Staff update designation fallback behavior.
 * 6. Permissions strictly governed by Account Role, never by Designation.
 * 7. Department staff roster returning both role and designation.
 * 8. Multi-tenant isolation and complete fixture teardown.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/RoleService.php';
require_once __DIR__ . '/../includes/StaffService.php';
require_once __DIR__ . '/../includes/DepartmentService.php';
require_once __DIR__ . '/../includes/AuthService.php';
require_once __DIR__ . '/../includes/SecurityHelper.php';

echo "=== Running Role vs Designation Separation Verification Suite ===" . PHP_EOL;

$prefix = 'DEV_TEST_ROLEDESIG_' . bin2hex(random_bytes(3)) . '_';
$errors = [];
$captchaProviderRow = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'captcha_provider' LIMIT 1")->fetch_assoc();
$captchaProviderExisted = $captchaProviderRow !== null;
$captchaProviderBefore = (string)($captchaProviderRow['setting_value'] ?? '');
$conn->query("INSERT INTO app_settings (setting_key, setting_value) VALUES ('captcha_provider', 'math') ON DUPLICATE KEY UPDATE setting_value = 'math'");

$conn->query("DELETE FROM users WHERE institution_id = 0 AND email LIKE 'DEV_TEST_ROLEDESIG_%'");
$conn->query("DELETE FROM roles WHERE institution_id = 0 AND role_slug LIKE 'lab_officer_%'");
$conn->query("DELETE FROM departments WHERE institution_id = 0");

function assertTest(bool $condition, string $message): void {
    global $errors;
    if (!$condition) {
        $errors[] = $message;
        echo "  [FAIL] $message" . PHP_EOL;
    } else {
        echo "  [PASS] $message" . PHP_EOL;
    }
}

try {
    // -------------------------------------------------------------------------
    // Setup Test Institutions
    // -------------------------------------------------------------------------
    $instAName = $prefix . "Institute_A";
    $instBName = $prefix . "Institute_B";

    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, plan_type, currency_symbol) VALUES ('$instAName', '{$prefix}inst_a@test.com', 'approved', 'pro', 'Rs.')");
    $instAId = (int)$conn->insert_id;
    if ($instAId <= 0) {
        throw new RuntimeException("Failed to create test institution A: " . $conn->error);
    }

    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, plan_type, currency_symbol) VALUES ('$instBName', '{$prefix}inst_b@test.com', 'approved', 'pro', 'Rs.')");
    $instBId = (int)$conn->insert_id;
    if ($instBId <= 0) {
        throw new RuntimeException("Failed to create test institution B: " . $conn->error);
    }

    $adminAEmail = strtolower($prefix . "admin_a@test.com");
    $adminBEmail = strtolower($prefix . "admin_b@test.com");

    $conn->query("INSERT INTO users (institution_id, name, email, password, role, blocked) VALUES ($instAId, 'Admin A', '$adminAEmail', 'hash', 'super_admin', 0)");
    $adminAId = (int)$conn->insert_id;

    $conn->query("INSERT INTO users (institution_id, name, email, password, role, blocked) VALUES ($instBId, 'Admin B', '$adminBEmail', 'hash', 'super_admin', 0)");
    $adminBId = (int)$conn->insert_id;
    RoleService::seedInitialRoles($conn, $instAId);
    RoleService::seedInitialRoles($conn, $instBId);
    $staffDepartmentAId = (int)($conn->query("SELECT id FROM staff_departments WHERE institution_id = $instAId ORDER BY id LIMIT 1")->fetch_assoc()['id'] ?? 0);
    $staffDepartmentBId = (int)($conn->query("SELECT id FROM staff_departments WHERE institution_id = $instBId ORDER BY id LIMIT 1")->fetch_assoc()['id'] ?? 0);
    assertTest($staffDepartmentAId > 0 && $staffDepartmentBId > 0, 'Starter head roles provide organizational departments for both tenants');

    // -------------------------------------------------------------------------
    // Case 1: Starter Role Provisioning & Default Designation Integrity
    // -------------------------------------------------------------------------
    echo "--- Case 1: Editable Starter Roles with Default Designations ---" . PHP_EOL;

    $rolesA = RoleService::syncAndGetRoles($conn, $instAId);
    assertTest(!empty($rolesA), "syncAndGetRoles returns roles for Tenant A");

    $systemRoleMap = [];
    foreach ($rolesA as $r) {
        $systemRoleMap[$r['role_slug']] = $r;
    }

    $expectedDefaults = [
        'admin'       => 'Administrator',
        'principal'   => 'Principal',
        'teacher'     => 'Teacher / Lecturer',
        'staff'       => 'Office Staff',
        'hod'         => 'Head of Department',
        'coordinator' => 'Program Coordinator',
        'accountant'  => 'Accountant',
        'operator'    => 'Data Entry Operator'
    ];

    foreach ($expectedDefaults as $slug => $expectedDesig) {
        $foundRole = $systemRoleMap[$slug] ?? null;
        assertTest(
            $foundRole !== null && ($foundRole['default_designation'] ?? '') === $expectedDesig,
            "System role '$slug' has default_designation '$expectedDesig' (found: '" . ($foundRole['default_designation'] ?? 'NULL') . "')"
        );
    }

    // Verify starter role permissions and designation are both editable
    $teacherRoleId = null;
    foreach ($rolesA as $r) {
        if ($r['role_slug'] === 'teacher') {
            $teacherRoleId = (int)$r['id'];
            break;
        }
    }
    if ($teacherRoleId) {
        $sysUpdateRes = RoleService::updatePermissions($conn, $instAId, $teacherRoleId, ['all'], $adminAEmail, 'super_admin', ['all'], 'Faculty Member');
        assertTest(($sysUpdateRes['success'] ?? false) === true, "Starter role can be customized on Role Configuration");
        $tRole = RoleService::getRole($conn, $instAId, $teacherRoleId);
        assertTest(($tRole['default_designation'] ?? '') === 'Faculty Member', "System role default_designation updated to 'Faculty Member'");
        assertTest(($tRole['permissions'] ?? '') === 'all', "Starter role permissions are editable");
        // Revert to Teacher / Lecturer for downstream tests
        RoleService::updatePermissions($conn, $instAId, $teacherRoleId, [], $adminAEmail, 'super_admin', ['all'], 'Teacher / Lecturer');
    }

    // -------------------------------------------------------------------------
    // Case 2: Custom Role Lifecycle with Default Designation
    // -------------------------------------------------------------------------
    echo "--- Case 2: Custom Role Lifecycle with Default Designation ---" . PHP_EOL;

    $customRoleName = "Lab Officer";
    $customRoleSlug = "lab_officer_" . strtolower(bin2hex(random_bytes(2)));
    $customDefaultDesig = "Laboratory In-Charge";

    $createRes = RoleService::createRole($conn, $instAId, $customRoleName, $customRoleSlug, $adminAEmail, $customDefaultDesig);
    assertTest(($createRes['success'] ?? false) === true, "Custom role created successfully with default_designation");

    // Retrieve role
    $stmtC = $conn->prepare("SELECT id, role_name, default_designation, is_system FROM roles WHERE institution_id = ? AND role_slug = ?");
    $stmtC->bind_param("is", $instAId, $customRoleSlug);
    $stmtC->execute();
    $customRoleData = $stmtC->get_result()->fetch_assoc();
    $stmtC->close();

    assertTest($customRoleData !== null, "Fetched created custom role");
    $customRoleId = (int)$customRoleData['id'];
    assertTest(($customRoleData['default_designation'] ?? '') === $customDefaultDesig, "Custom role default_designation matches input");

    // Update custom role default designation and permissions
    $updatedDesig = "Senior Laboratory Officer";
    $updateRes = RoleService::updatePermissions($conn, $instAId, $customRoleId, ['students', 'attendance', 'library'], $adminAEmail, 'super_admin', ['all'], $updatedDesig);
    assertTest(($updateRes['success'] ?? false) === true, "Custom role permissions and default designation updated");

    $roleForEdit = RoleService::getRole($conn, $instAId, $customRoleId);
    assertTest(($roleForEdit['default_designation'] ?? '') === $updatedDesig, "RoleService::getRole reflects updated default_designation");

    $desigRoleStmt = $conn->prepare("SELECT recommended_role FROM staff_designations WHERE institution_id = ? AND normalized_name = ?");
    $updatedDesigKey = DesignationService::getNormalizedKey($updatedDesig);
    $desigRoleStmt->bind_param("is", $instAId, $updatedDesigKey);
    $desigRoleStmt->execute();
    $updatedDesigMaster = $desigRoleStmt->get_result()->fetch_assoc();
    $desigRoleStmt->close();
    assertTest(($updatedDesigMaster['recommended_role'] ?? '') === $customRoleSlug, "Updated custom role default designation keeps recommended_role '$customRoleSlug'");

    // Render HTML check
    $renderedHtml = RoleService::renderRoleEditHtml(
        $roleForEdit,
        DesignationService::getDesignations($conn, $instAId)
    );
    assertTest(
        strpos($renderedHtml, "<select name='default_designation'") !== false
            && strpos($renderedHtml, "value='$updatedDesig' selected") !== false,
        'RoleService::renderRoleEditHtml selects the role title from Designation Master'
    );

    // -------------------------------------------------------------------------
    // Case 3: Staff Creation — Empty Designation Fallback
    // -------------------------------------------------------------------------
    echo "--- Case 3: Staff Creation — Empty Designation Auto-Fallback ---" . PHP_EOL;

    $staffService = new StaffService($conn);
    $instDataA = ['id' => $instAId, 'institution_name' => $instAName, 'plan_type' => 'pro'];

    $staff1Data = [
        'name'            => 'Teacher Empty Desig',
        'email'           => strtolower($prefix . "teacher_empty@test.com"),
        'role'            => 'teacher',
        'staff_department_id' => $staffDepartmentAId,
        'designation'     => '', // Left blank intentionally
        'phone'           => '03001234567',
        'employment_type' => 'Full-time'
    ];

    $createStaff1Res = $staffService->createStaff($instAId, $staff1Data, null, $adminAEmail, $instDataA);
    assertTest(($createStaff1Res['success'] ?? false) === true, "Created staff member with empty designation");
    $staff1Id = (int)($createStaff1Res['user_id'] ?? 0);

    // Verify DB stored the role's default designation
    $uStmt1 = $conn->prepare("SELECT role, designation FROM users WHERE id = ? AND institution_id = ?");
    $uStmt1->bind_param("ii", $staff1Id, $instAId);
    $uStmt1->execute();
    $uData1 = $uStmt1->get_result()->fetch_assoc();
    $uStmt1->close();

    assertTest($uData1['role'] === 'teacher', "Staff 1 account role is 'teacher'");
    assertTest($uData1['designation'] === 'Teacher / Lecturer', "Staff 1 empty designation fell back to 'Teacher / Lecturer'");

    // -------------------------------------------------------------------------
    // Case 4: Staff Creation — Distinct Custom Designation Preserved
    // -------------------------------------------------------------------------
    echo "--- Case 4: Staff Creation — Custom Designation Separation ---" . PHP_EOL;

    $staff2Data = [
        'name'            => 'Teacher IT Officer',
        'email'           => strtolower($prefix . "teacher_it@test.com"),
        'role'            => 'teacher',
        'staff_department_id' => $staffDepartmentAId,
        'designation'     => 'IT Officer', // Role is Teacher, Designation is IT Officer
        'phone'           => '03009876543',
        'employment_type' => 'Full-time'
    ];

    $createStaff2Res = $staffService->createStaff($instAId, $staff2Data, null, $adminAEmail, $instDataA);
    assertTest(($createStaff2Res['success'] ?? false) === true, "Created staff member with distinct Account Role and Designation");
    $staff2Id = (int)($createStaff2Res['user_id'] ?? 0);

    $uStmt2 = $conn->prepare("SELECT role, designation FROM users WHERE id = ? AND institution_id = ?");
    $uStmt2->bind_param("ii", $staff2Id, $instAId);
    $uStmt2->execute();
    $uData2 = $uStmt2->get_result()->fetch_assoc();
    $uStmt2->close();

    assertTest($uData2['role'] === 'teacher', "Staff 2 account role remains 'teacher'");
    assertTest($uData2['designation'] === 'IT Officer', "Staff 2 designation strictly preserved as 'IT Officer'");

    // -------------------------------------------------------------------------
    // Case 5: Staff Update — Fallback & Custom Designation Handling
    // -------------------------------------------------------------------------
    echo "--- Case 5: Staff Update Designation Handling ---" . PHP_EOL;

    // Update staff 2 designation to empty string -> should fallback to Teacher / Lecturer
    $updateData1 = [
        'id'          => $staff2Id,
        'name'        => 'Teacher IT Officer',
        'email'       => strtolower($prefix . "teacher_it@test.com"),
        'role'        => 'teacher',
        'designation' => ''
    ];
    $updRes1 = $staffService->updateStaff($instAId, $updateData1, null, $adminAEmail);
    assertTest(($updRes1['success'] ?? false) === true, "Updated staff 2 with empty designation");

    $uStmt2b = $conn->prepare("SELECT role, designation FROM users WHERE id = ? AND institution_id = ?");
    $uStmt2b->bind_param("ii", $staff2Id, $instAId);
    $uStmt2b->execute();
    $uData2b = $uStmt2b->get_result()->fetch_assoc();
    $uStmt2b->close();
    assertTest($uData2b['designation'] === 'Teacher / Lecturer', "Updated staff 2 empty designation fell back to 'Teacher / Lecturer'");

    // Update staff 2 to coordinator role with empty designation -> should fallback to coordinator default title
    $updateData2 = [
        'id'          => $staff2Id,
        'name'        => 'Teacher IT Officer',
        'email'       => strtolower($prefix . "teacher_it@test.com"),
        'role'        => 'coordinator',
        'designation' => ''
    ];
    // The service checks the signed-in actor separately from the email used for auditing.
    $previousSession = $_SESSION ?? [];
    $_SESSION = ['role' => 'staff', 'permissions' => ['staff_edit'], 'institution_id' => $instAId];
    $denied = $staffService->updateStaff($instAId, $updateData2, null, $adminAEmail);
    assertTest(empty($denied['success']) && str_contains($denied['message'], 'Assign staff roles'), 'Editing a profile alone does not allow role changes');
    $_SESSION = ['role' => 'super_admin', 'user_id' => $adminAId, 'institution_id' => $instAId, 'permissions' => ['all']];
    $updRes2 = $staffService->updateStaff($instAId, $updateData2, null, $adminAEmail);
    assertTest(($updRes2['success'] ?? false) === true, "Updated staff 2 to coordinator role with empty designation");

    $uStmt2c = $conn->prepare("SELECT role, designation FROM users WHERE id = ? AND institution_id = ?");
    $uStmt2c->bind_param("ii", $staff2Id, $instAId);
    $uStmt2c->execute();
    $uData2c = $uStmt2c->get_result()->fetch_assoc();
    $uStmt2c->close();
    assertTest($uData2c['role'] === 'coordinator', "Staff 2 role updated to 'coordinator'");
    assertTest($uData2c['designation'] === 'Program Coordinator', "Staff 2 designation fell back to role default title 'Program Coordinator'");

    // Update staff 2 with an explicit custom designation
    $customDesigUpdate = 'Senior Operations Lead';
    $updateData3 = [
        'id'          => $staff2Id,
        'name'        => 'Teacher IT Officer',
        'email'       => strtolower($prefix . "teacher_it@test.com"),
        'role'        => 'coordinator',
        'designation' => $customDesigUpdate
    ];
    $updRes3 = $staffService->updateStaff($instAId, $updateData3, null, $adminAEmail);
    assertTest(($updRes3['success'] ?? false) === true, "Updated staff 2 with explicit custom designation");

    $uStmt2d = $conn->prepare("SELECT role, designation FROM users WHERE id = ? AND institution_id = ?");
    $uStmt2d->bind_param("ii", $staff2Id, $instAId);
    $uStmt2d->execute();
    $uData2d = $uStmt2d->get_result()->fetch_assoc();
    $uStmt2d->close();
    assertTest($uData2d['role'] === 'coordinator', "Staff 2 role preserved as 'coordinator'");
    assertTest($uData2d['designation'] === $customDesigUpdate, "Staff 2 custom designation preserved as '$customDesigUpdate'");

    // Update staff 2 to custom role with empty designation -> should fallback to custom role default title
    $updateDataCustom1 = [
        'id'          => $staff2Id,
        'name'        => 'Teacher IT Officer',
        'email'       => strtolower($prefix . "teacher_it@test.com"),
        'role'        => $customRoleSlug,
        'designation' => ''
    ];
    $updResCust1 = $staffService->updateStaff($instAId, $updateDataCustom1, null, $adminAEmail);
    assertTest(($updResCust1['success'] ?? false) === true, "Assigned custom role '$customRoleSlug' to staff 2 with empty designation");

    $uStmtCust1 = $conn->prepare("SELECT role, designation FROM users WHERE id = ? AND institution_id = ?");
    $uStmtCust1->bind_param("ii", $staff2Id, $instAId);
    $uStmtCust1->execute();
    $uDataCust1 = $uStmtCust1->get_result()->fetch_assoc();
    $uStmtCust1->close();
    assertTest($uDataCust1['role'] === $customRoleSlug, "Staff 2 role correctly stored custom role slug '$customRoleSlug' in users.role");
    assertTest($uDataCust1['designation'] === $updatedDesig, "Staff 2 designation fell back to custom role default title '$updatedDesig'");

    // Update staff 2 with custom role and an explicit distinct custom designation
    $customStaffDesig = 'Chief Laboratory Inspector';
    $updateDataCustom2 = [
        'id'          => $staff2Id,
        'name'        => 'Teacher IT Officer',
        'email'       => strtolower($prefix . "teacher_it@test.com"),
        'role'        => $customRoleSlug,
        'designation' => $customStaffDesig
    ];
    $updResCust2 = $staffService->updateStaff($instAId, $updateDataCustom2, null, $adminAEmail);
    assertTest(($updResCust2['success'] ?? false) === true, "Updated staff 2 with custom role and distinct custom designation");

    $_SESSION = $previousSession;
    $uStmtCust2 = $conn->prepare("SELECT role, designation FROM users WHERE id = ? AND institution_id = ?");
    $uStmtCust2->bind_param("ii", $staff2Id, $instAId);
    $uStmtCust2->execute();
    $uDataCust2 = $uStmtCust2->get_result()->fetch_assoc();
    $uStmtCust2->close();
    assertTest($uDataCust2['role'] === $customRoleSlug, "Staff 2 role preserved as custom slug '$customRoleSlug'");
    assertTest($uDataCust2['designation'] === $customStaffDesig, "Staff 2 custom designation preserved as '$customStaffDesig'");

    // -------------------------------------------------------------------------
    // Case 6: RBAC Independence — Designation Never Dictates Permissions
    // -------------------------------------------------------------------------
    echo "--- Case 6: RBAC Independence Verification ---" . PHP_EOL;

    // Verify staff member with role 'staff' and designation 'Principal' does NOT have all permissions
    $staff3Data = [
        'name'            => 'General Staff with Big Title',
        'email'           => strtolower($prefix . "staff_bigtitle@test.com"),
        'role'            => 'staff',
        'staff_department_id' => $staffDepartmentAId,
        'designation'     => 'Principal / Vice Chancellor',
        'phone'           => '03001112233',
        'employment_type' => 'Full-time'
    ];
    $createStaff3Res = $staffService->createStaff($instAId, $staff3Data, null, $adminAEmail, $instDataA);
    assertTest(($createStaff3Res['success'] ?? false) === true, "Created staff 3 with role=staff and designation=Principal");
    $staff3Id = (int)($createStaff3Res['user_id'] ?? 0);

    // Verify role permissions for 'staff' are students,attendance
    $staffPerms = $staffService->getRolePermissions($instAId, 'staff');
    assertTest(
        in_array('students', $staffPerms) && !in_array('finance', $staffPerms),
        "Account Role 'staff' has limited permissions regardless of 'Principal' designation title"
    );

    // -------------------------------------------------------------------------
    // Case 6b: Runtime Authentication & Session Permissions Resolution
    // -------------------------------------------------------------------------
    echo "--- Case 6b: Runtime Auth & Session Permissions Resolution ---" . PHP_EOL;

    $authService = new AuthService($conn);
    $secHelper = new SecurityHelper($conn);
    $staff2Pass = 'StaffAuthPass2026!';
    $staff2Hash = password_hash($staff2Pass, PASSWORD_DEFAULT);
    $conn->query("UPDATE users SET password = '$staff2Hash', is_verified = 1 WHERE id = $staff2Id");

    // Staff 2 has custom role $customRoleSlug ('lab_officer_...'), designation 'Chief Laboratory Inspector'
    // and empty users.permissions. Permissions MUST come from roles.permissions: ['students', 'attendance', 'library']
    $staff2Email = strtolower($prefix . "teacher_it@test.com");
    $_SESSION['captcha_answer'] = 42;
    $loginRes = $authService->attemptLogin($staff2Email, $staff2Pass, '42', $secHelper);
    assertTest(
        ($loginRes['success'] ?? false) === true,
        "Custom role staff member authenticated successfully (result: " . json_encode($loginRes) . ")"
    );
    assertTest(($loginRes['role'] ?? '') === $customRoleSlug, "Runtime auth session role is '$customRoleSlug' (not coerced or demoted)");
    assertTest(
        ($loginRes['permissions'] ?? []) === ['students', 'attendance', 'library'],
        "Runtime auth permissions strictly loaded from roles.permissions table (found: " . json_encode($loginRes['permissions'] ?? []) . ")"
    );
    assertTest(!in_array('all', $loginRes['permissions'] ?? []), "Custom role user does NOT receive 'all' permissions");

    // Student overlap test: If staff member's email exists in students table, do NOT demote them to 'student'
    $conn->query("INSERT INTO students (institution_id, roll_no, name, email, status) VALUES ($instAId, 'STU_OVERLAP_1', 'Overlap Stu', '$staff2Email', 'active')");
    $_SESSION['captcha_answer'] = 42;
    $loginResOverlap = $authService->attemptLogin($staff2Email, $staff2Pass, '42', $secHelper);
    assertTest(($loginResOverlap['role'] ?? '') === $customRoleSlug, "Custom role staff member is NOT demoted to 'student' when overlapping student record exists");

    // Fail-closed test: If custom role has NO permissions defined in roles table, they receive empty array, NEVER 'all'
    $emptyRoleSlug = 'empty_role_' . strtolower(bin2hex(random_bytes(2)));
    RoleService::createRole($conn, $instAId, "Empty Perms Role", $emptyRoleSlug, $adminAEmail, "Empty Officer");
    $staffEmptyData = [
        'name'            => 'Empty Role Staff',
        'email'           => strtolower($prefix . "staff_empty_perms@test.com"),
        'role'            => $emptyRoleSlug,
        'staff_department_id' => $staffDepartmentAId,
        'designation'     => 'Empty Officer',
        'phone'           => '03007778899',
        'employment_type' => 'Full-time'
    ];
    $createEmptyRes = $staffService->createStaff($instAId, $staffEmptyData, null, $adminAEmail, $instDataA);
    $staffEmptyId = (int)($createEmptyRes['user_id'] ?? 0);
    $conn->query("UPDATE users SET password = '$staff2Hash', is_verified = 1 WHERE id = $staffEmptyId");
    $_SESSION['captcha_answer'] = 42;
    $loginResEmpty = $authService->attemptLogin($staffEmptyData['email'], $staff2Pass, '42', $secHelper);
    assertTest(($loginResEmpty['permissions'] ?? ['not_empty']) === [], "Unconfigured custom role fails closed with empty permissions, NEVER receiving 'all'");

    // -------------------------------------------------------------------------
    // Case 7: Department Staff Roster Contains Role and Designation
    // -------------------------------------------------------------------------
    echo "--- Case 7: Department Staff Roster Resolution ---" . PHP_EOL;

    // Create a department
    $conn->query("INSERT INTO departments (institution_id, name) VALUES ($instAId, '{$prefix}Science')");
    $deptId = (int)$conn->insert_id;

    // Assign staff1 and staff2 to department
    $aff = $conn->query("UPDATE users SET department_id = $deptId WHERE id IN ($staff1Id, $staff2Id)");

    $roster = DepartmentService::getDepartmentStaffRoster($conn, $instAId, $deptId);
    assertTest(count($roster) === 2, "Department roster returned both assigned staff members (found: " . count($roster) . ")");

    $rosterById = [];
    foreach ($roster as $m) {
        $rosterById[(int)$m['id']] = $m;
    }

    $r1 = $rosterById[$staff1Id] ?? null;
    $r2 = $rosterById[$staff2Id] ?? null;

    assertTest($r1 !== null && !empty($r1['designation']) && !empty($r1['role']), "Roster member 1 contains both designation and role");
    assertTest($r2 !== null && !empty($r2['designation']) && !empty($r2['role']), "Roster member 2 contains both designation and role");

    // -------------------------------------------------------------------------
    // Case 7b: Available Designations Aggregation Verification
    // -------------------------------------------------------------------------
    echo "--- Case 7b: Available Designations Aggregation Verification ---" . PHP_EOL;

    $availDesigs = $staffService->getAvailableDesignations($instAId);
    assertTest(in_array('Teacher / Lecturer', $availDesigs), "Available designations includes starter role default 'Teacher / Lecturer'");
    assertTest(in_array('Chief Laboratory Inspector', $availDesigs), "Available designations includes custom title assigned to staff 2 ('Chief Laboratory Inspector')");

    // -------------------------------------------------------------------------
    // Case 8: Multi-Tenant Boundary Protection
    // -------------------------------------------------------------------------
    echo "--- Case 8: Multi-Tenant Isolation ---" . PHP_EOL;

    // Tenant B attempts to read Tenant A's custom role
    $foreignRole = RoleService::getRole($conn, $instBId, $customRoleId);
    assertTest($foreignRole === null, "Tenant B cannot read Tenant A custom role (fails closed)");

    // Tenant B attempts to update Tenant A's custom role
    $hackRes = RoleService::updatePermissions($conn, $instBId, $customRoleId, ['all'], $adminBEmail, 'super_admin', ['all'], 'Hacked Title');
    assertTest(($hackRes['success'] ?? true) === false, "Tenant B cannot mutate Tenant A custom role");

    // Tenant B attempts to read Tenant A's department roster
    $foreignRoster = DepartmentService::getDepartmentStaffRoster($conn, $instBId, $deptId);
    assertTest(empty($foreignRoster), "Tenant B receives empty roster for Tenant A department");

    // Tenant B attempts to assign Tenant A's custom role to a Tenant B staff member
    $hackStaffData = [
        'name'            => 'Tenant B Staff with Foreign Role',
        'email'           => strtolower($prefix . "tenant_b_hack@test.com"),
        'role'            => $customRoleSlug,
        'staff_department_id' => $staffDepartmentBId,
        'designation'     => 'Hacker',
        'phone'           => '03009998877',
        'employment_type' => 'Full-time'
    ];
    $instDataB = ['id' => $instBId, 'institution_name' => $instBName, 'plan_type' => 'pro'];
    $hackStaffRes = $staffService->createStaff($instBId, $hackStaffData, null, $adminBEmail, $instDataB);
    assertTest(($hackStaffRes['success'] ?? true) === false, "Tenant B cannot assign Tenant A's custom role (isAssignableStaffRole fails closed)");

} catch (Throwable $t) {
    echo "EXCEPTION in test: " . $t->getMessage() . " at " . $t->getFile() . ":" . $t->getLine() . PHP_EOL;
    $errors[] = "Exception: " . $t->getMessage();
} finally {
    // -------------------------------------------------------------------------
    // Teardown
    // -------------------------------------------------------------------------
    echo "--- Teardown: Cleaning Test Fixtures ---" . PHP_EOL;
    if (isset($instAId, $instBId)) {
        $conn->query("DELETE FROM users WHERE institution_id IN ($instAId, $instBId)");
        $conn->query("DELETE FROM staff_departments WHERE institution_id IN ($instAId, $instBId)");
        $conn->query("DELETE FROM roles WHERE institution_id IN ($instAId, $instBId)");
        $conn->query("DELETE FROM departments WHERE institution_id IN ($instAId, $instBId)");
        $conn->query("DELETE FROM institutions WHERE id IN ($instAId, $instBId)");
        echo "  [CLEAN] Removed test institutions $instAId and $instBId." . PHP_EOL;
    }
    if ($captchaProviderExisted) {
        $restoreCaptcha = $conn->prepare("UPDATE app_settings SET setting_value = ? WHERE setting_key = 'captcha_provider'");
        $restoreCaptcha->bind_param('s', $captchaProviderBefore);
        $restoreCaptcha->execute();
        $restoreCaptcha->close();
    } else {
        $conn->query("DELETE FROM app_settings WHERE setting_key = 'captcha_provider'");
    }
}

if (!empty($errors)) {
    echo PHP_EOL . "❌ " . count($errors) . " TEST(S) FAILED:" . PHP_EOL;
    foreach ($errors as $e) {
        echo "  - $e" . PHP_EOL;
    }
    exit(1);
}

echo PHP_EOL . "🎉 ALL 8 ROLE VS DESIGNATION VERIFICATION CASES PASSED!" . PHP_EOL;
exit(0);
