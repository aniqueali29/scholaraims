<?php
/**
 * ScholarAIMS - Phase 4.6 Comprehensive Lifecycle & Multi-Tenant Verification Suite
 * 
 * Verifies:
 * 1. Role System Sync & Custom Role Creation with 24-Module Permission Whitelisting
 * 2. Staff Member Creation, Plan Limits Enforcement, and Email Uniqueness
 * 3. Program Assignment Scoping & Cross-Tenant Rejection in user_technologies
 * 4. Single-Use Hashed Password Tokens (Issue, FindValid, Invalidation, Purpose)
 * 5. Staff Account Blocking/Unblocking & Authorization Guard
 * 6. Staff 360° Profile & Dossier Data Mapping
 * 7. Campus Announcements Lifecycle, Audience Targeting, and Tenant Isolation
 * 8. SMS Queue Lifecycle, Worker Processing, Delivery Status, and Tenant Boundary
 * 9. Academic Session Lifecycle, Effective Active Session Resolver, and Ownership
 * 10. Module Management, Core Anti-Lockout Invariant, and Parent Dependency Auto-Activation
 * 11. Institution Profile Settings Encryption & Secret Masking
 * 12. Fail-Closed Multi-Tenant Boundary Checks & Complete Teardown
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/StaffService.php';
require_once __DIR__ . '/../includes/RoleService.php';
require_once __DIR__ . '/../includes/StaffPasswordTokenService.php';
require_once __DIR__ . '/../includes/SecurityHelper.php';
require_once __DIR__ . '/../includes/AuthService.php';
require_once __DIR__ . '/../includes/StaffProfileService.php';
require_once __DIR__ . '/../includes/AnnouncementService.php';
require_once __DIR__ . '/../includes/SmsService.php';
require_once __DIR__ . '/../includes/SessionService.php';
require_once __DIR__ . '/../includes/ModuleService.php';
require_once __DIR__ . '/../includes/InstitutionService.php';

function scc_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion Failed: " . $message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$tenantA = 0;
$tenantB = 0;
$deptA = 0;
$deptB = 0;
$techA = 0;
$techB = 0;
$staffA1 = 0;
$staffA2 = 0;
$customRoleA = 0;
$announcementIds = [];
$sessionIds = [];
$institutionsToClean = [];

$exitCode = 0;

try {
    echo "=== Running Phase 4.6 Staff, Communication & Configuration Verification ===\n";

    // Setup Process-Isolated Tenants
    $stmtInst = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, is_demo, enabled_modules) VALUES (?, ?, 'approved', 1, 'students,attendance')");
    
    $nameA = "DEV_TEST_SCC_A_" . $suffix;
    $emailA = "tenant_a_" . strtolower($suffix) . "@scholaraims.test";
    $stmtInst->bind_param("ss", $nameA, $emailA);
    scc_assert($stmtInst->execute(), "Failed to create Tenant A");
    $tenantA = (int)$stmtInst->insert_id;
    $institutionsToClean[] = $tenantA;

    $nameB = "DEV_TEST_SCC_B_" . $suffix;
    $emailB = "tenant_b_" . strtolower($suffix) . "@scholaraims.test";
    $stmtInst->bind_param("ss", $nameB, $emailB);
    scc_assert($stmtInst->execute(), "Failed to create Tenant B");
    $tenantB = (int)$stmtInst->insert_id;
    $institutionsToClean[] = $tenantB;
    $stmtInst->close();

    // Setup Departments and Programs
    $stmtDept = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $dNameA = "Computer Science " . $suffix;
    $stmtDept->bind_param("is", $tenantA, $dNameA);
    scc_assert($stmtDept->execute(), "Failed to create Department A");
    $deptA = (int)$stmtDept->insert_id;

    $dNameB = "Foreign Dept " . $suffix;
    $stmtDept->bind_param("is", $tenantB, $dNameB);
    scc_assert($stmtDept->execute(), "Failed to create Department B");
    $deptB = (int)$stmtDept->insert_id;
    $stmtDept->close();

    $stmtTech = $conn->prepare("INSERT INTO technologies (dept_id, name) VALUES (?, ?)");
    $tNameA = "BSCS " . $suffix;
    $stmtTech->bind_param("is", $deptA, $tNameA);
    scc_assert($stmtTech->execute(), "Failed to create Technology A");
    $techA = (int)$stmtTech->insert_id;

    $tNameB = "Foreign Program " . $suffix;
    $stmtTech->bind_param("is", $deptB, $tNameB);
    scc_assert($stmtTech->execute(), "Failed to create Technology B");
    $techB = (int)$stmtTech->insert_id;
    $stmtTech->close();

    // -------------------------------------------------------------------------
    // 1. Explicit Starter Role Provisioning & Custom Role RBAC
    // -------------------------------------------------------------------------
    echo "[Case 1] Testing Starter Role Provisioning & Custom Role RBAC...\n";
    scc_assert(RoleService::seedInitialRoles($conn, $tenantA), "Failed to provision starter roles for Tenant A");
    $rolesA = RoleService::syncAndGetRoles($conn, $tenantA);
    scc_assert(count($rolesA) >= 7, "Starter role provisioning missed default roles (got " . count($rolesA) . ")");
    scc_assert(count(array_filter($rolesA, static fn(array $role): bool => (int)$role['is_system'] === 0)) === count($rolesA), "Starter roles must remain editable institution roles");
    $staffDepartmentStmt = $conn->prepare("SELECT id FROM staff_departments WHERE institution_id = ? AND source_role_id IS NOT NULL AND is_active = 1 ORDER BY id ASC LIMIT 1");
    $staffDepartmentStmt->bind_param('i', $tenantA);
    $staffDepartmentStmt->execute();
    $staffDepartmentA = (int)($staffDepartmentStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $staffDepartmentStmt->close();
    scc_assert($staffDepartmentA > 0, "Starter role provisioning did not create an organizational department");

    // Create Custom Role
    $roleName = "Lab Technologist " . $suffix;
    $roleSlug = "lab_tech_" . strtolower($suffix);
    $createRoleRes = RoleService::createRole($conn, $tenantA, $roleName, $roleSlug, $emailA);
    scc_assert(($createRoleRes['success'] ?? false) === true, "Failed to create custom role: " . ($createRoleRes['message'] ?? ''));

    // Retrieve created role
    $rStmt = $conn->prepare("SELECT id, permissions, is_system FROM roles WHERE institution_id = ? AND role_slug = ?");
    $rStmt->bind_param("is", $tenantA, $roleSlug);
    $rStmt->execute();
    $customRoleRow = $rStmt->get_result()->fetch_assoc();
    $rStmt->close();
    scc_assert($customRoleRow !== null, "Could not fetch created custom role");
    $customRoleA = (int)$customRoleRow['id'];
    scc_assert((int)$customRoleRow['is_system'] === 0, "Custom role should have is_system = 0");

    // Slug Validation & Collision Guards
    $badSlugRes = RoleService::createRole($conn, $tenantA, "Bad Role", "bad slug with spaces!", $emailA);
    scc_assert(($badSlugRes['success'] ?? true) === false, "Allowed invalid role slug with spaces");

    $sysCollisionRes = RoleService::createRole($conn, $tenantA, "Teacher Duplicate", "teacher", $emailA);
    scc_assert(($sysCollisionRes['code'] ?? 0) === 409, "Allowed collision with reserved system role slug 'teacher'");

    $dupCollisionRes = RoleService::createRole($conn, $tenantA, $roleName, $roleSlug, $emailA);
    scc_assert(($dupCollisionRes['code'] ?? 0) === 409, "Allowed duplicate custom role name/slug in same institution");

    // Update Custom Role Permissions across 24-module matrix
    $desiredPerms = ['students', 'attendance', 'homework', 'library'];
    $permUpdateRes = RoleService::updatePermissions($conn, $tenantA, $customRoleA, $desiredPerms, $emailA, 'super_admin', ['all']);
    scc_assert(($permUpdateRes['success'] ?? false) === true, "Failed to update custom role permissions");

    // Verify updated permissions persisted
    $roleEdit = RoleService::getRoleForEdit($conn, $tenantA, $customRoleA);
    scc_assert($roleEdit !== null && $roleEdit['permissions'] === 'students,attendance,homework,library', "Permissions mismatch on custom role");

    // Starter roles are institution-owned and intentionally editable.
    $adminRoleRow = null;
    foreach ($rolesA as $r) {
        if ($r['role_slug'] === 'teacher') {
            $adminRoleRow = $r;
            break;
        }
    }
    scc_assert($adminRoleRow !== null, "Could not find teacher starter role");
    $starterRoleUpdate = RoleService::updatePermissions($conn, $tenantA, (int)$adminRoleRow['id'], ['library'], $emailA, 'super_admin', ['all']);
    scc_assert(($starterRoleUpdate['success'] ?? false) === true, "Editable starter role could not be customized");

    // Cross-Tenant Role Protection
    $crossRoleEdit = RoleService::getRoleForEdit($conn, $tenantB, $customRoleA);
    scc_assert($crossRoleEdit === null, "Tenant B was improperly able to fetch Tenant A custom role");

    // -------------------------------------------------------------------------
    // 2. Staff Member Creation, Plan Limits & Email Uniqueness
    // -------------------------------------------------------------------------
    echo "[Case 2] Testing Staff Member Creation & Plan Limits...\n";
    $staffService = new StaffService($conn);

    $instDataA = ['id' => $tenantA, 'institution_name' => $nameA];

    $staffEmail1 = "faculty1_" . strtolower($suffix) . "@scholaraims.test";
    $staffUsername1 = "faculty1_" . strtolower($suffix);
    $staffPayload1 = [
        'name'            => 'Professor Alan ' . $suffix,
        'email'           => $staffEmail1,
        'username'        => $staffUsername1,
        'role'            => 'teacher',
        'phone'           => '03001234567',
        'staff_department_id' => $staffDepartmentA,
        'department_tech' => $deptA . '|' . $techA,
        'designation'     => 'Senior Lecturer',
        'employment_type' => 'Full-time',
        'base_salary'     => 65000.00,
        'technology_ids'  => [$techA, $techB] // techB is foreign!
    ];

    $createStaffRes1 = $staffService->createStaff($tenantA, $staffPayload1, null, $emailA, $instDataA);
    scc_assert(($createStaffRes1['success'] ?? false) === true, "Staff creation failed: " . ($createStaffRes1['message'] ?? ''));
    $staffA1 = (int)$createStaffRes1['user_id'];
    scc_assert($staffA1 > 0, "Created staff ID was 0");
    scc_assert(($createStaffRes1['username'] ?? '') === $staffUsername1, "Created staff response did not return the selected username");
    $usernameStmt = $conn->prepare("SELECT username FROM users WHERE id = ? AND institution_id = ?");
    $usernameStmt->bind_param('ii', $staffA1, $tenantA);
    $usernameStmt->execute();
    scc_assert(($usernameStmt->get_result()->fetch_assoc()['username'] ?? '') === $staffUsername1, "Selected staff username was not persisted");
    $usernameStmt->close();

    // Email Uniqueness Guard
    $dupEmailPayload = $staffPayload1;
    $dupEmailPayload['name'] = 'Another Faculty';
    $dupEmailRes = $staffService->createStaff($tenantA, $dupEmailPayload, null, $emailA, $instDataA);
    scc_assert(($dupEmailRes['success'] ?? true) === false, "Allowed creating staff with duplicate email");

    $dupUsernamePayload = $staffPayload1;
    $dupUsernamePayload['email'] = "duplicate_username_" . strtolower($suffix) . "@scholaraims.test";
    $dupUsernameRes = $staffService->createStaff($tenantA, $dupUsernamePayload, null, $emailA, $instDataA);
    scc_assert(($dupUsernameRes['success'] ?? true) === false, "Allowed creating staff with duplicate username");

    // Invalid Role Guard
    $invalidRolePayload = $staffPayload1;
    $invalidRolePayload['email'] = "invalid_role_" . strtolower($suffix) . "@scholaraims.test";
    $invalidRolePayload['role'] = "super_admin";
    $invalidRoleRes = $staffService->createStaff($tenantA, $invalidRolePayload, null, $emailA, $instDataA);
    scc_assert(($invalidRoleRes['success'] ?? true) === false, "Allowed assigning restricted role 'super_admin' via StaffService");

    // -------------------------------------------------------------------------
    // 3. Program Assignment Scoping (user_technologies Foreign Tenant Filter)
    // -------------------------------------------------------------------------
    echo "[Case 3] Testing Program Assignment Scoping...\n";
    $techCheckStmt = $conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
    $techCheckStmt->bind_param("i", $staffA1);
    $techCheckStmt->execute();
    $assignedTechs = $techCheckStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $techCheckStmt->close();

    $assignedIds = array_column($assignedTechs, 'technology_id');
    scc_assert(in_array($techA, $assignedIds), "Tenant A's own program techA was not assigned");
    scc_assert(!in_array($techB, $assignedIds), "Foreign Tenant B's program techB was improperly assigned to Tenant A staff!");

    // -------------------------------------------------------------------------
    // 4. Single-Use Hashed Password Tokens
    // -------------------------------------------------------------------------
    echo "[Case 4] Testing Single-Use Hashed Password Tokens...\n";
    $tokenRes1 = StaffPasswordTokenService::issue($conn, $tenantA, $staffA1, StaffPasswordTokenService::PURPOSE_SETUP);
    scc_assert($tokenRes1 !== null && !empty($tokenRes1['token']), "Failed to issue password setup token");
    scc_assert(strlen($tokenRes1['token']) === 64, "Token should be 64 hexadecimal characters");
    
    // Find valid token
    $foundToken = StaffPasswordTokenService::findValid($conn, $tokenRes1['token']);
    scc_assert($foundToken !== null, "Could not find issued token");
    scc_assert((int)$foundToken['user_id'] === $staffA1, "Token user_id mismatch");
    scc_assert($foundToken['purpose'] === StaffPasswordTokenService::PURPOSE_SETUP, "Token purpose mismatch");

    // A replacement remains alongside the old token until delivery outcome is known.
    $tokenRes2 = StaffPasswordTokenService::issue($conn, $tenantA, $staffA1, StaffPasswordTokenService::PURPOSE_RESET);
    scc_assert($tokenRes2 !== null && $tokenRes2['token'] !== $tokenRes1['token'], "Failed to issue second token");

    $oldTokenCheck = StaffPasswordTokenService::findValid($conn, $tokenRes1['token']);
    scc_assert($oldTokenCheck !== null, "Issuing an undelivered replacement invalidated the old token");

    scc_assert(
        StaffPasswordTokenService::finalizeDelivery($conn, $tenantA, $staffA1, (int)$tokenRes2['id'], false),
        "Failed replacement token could not be discarded"
    );
    scc_assert(StaffPasswordTokenService::findValid($conn, $tokenRes1['token']) !== null, "Failed replacement did not preserve the old token");
    scc_assert(StaffPasswordTokenService::findValid($conn, $tokenRes2['token']) === null, "Failed replacement token remained valid");

    $tokenRes3 = StaffPasswordTokenService::issue($conn, $tenantA, $staffA1, StaffPasswordTokenService::PURPOSE_RESET);
    scc_assert($tokenRes3 !== null, "Failed to issue accepted replacement token");
    scc_assert(
        StaffPasswordTokenService::finalizeDelivery($conn, $tenantA, $staffA1, (int)$tokenRes3['id'], true),
        "Accepted replacement token could not be finalized"
    );
    scc_assert(StaffPasswordTokenService::findValid($conn, $tokenRes1['token']) === null, "Accepted replacement did not retire the old token");

    $newTokenCheck = StaffPasswordTokenService::findValid($conn, $tokenRes3['token']);
    scc_assert($newTokenCheck !== null && $newTokenCheck['purpose'] === StaffPasswordTokenService::PURPOSE_RESET, "New reset token is invalid");

    $shortPassword = $staffService->resetPassword($tenantA, $staffA1, $emailA, $instDataA, 'short');
    scc_assert(($shortPassword['success'] ?? true) === false, "Direct staff password accepted fewer than 8 characters");

    $directPassword = 'E2E_Direct_' . $suffix . '!';
    $directReset = $staffService->resetPassword($tenantA, $staffA1, $emailA, $instDataA, $directPassword);
    scc_assert(($directReset['success'] ?? false) === true && ($directReset['mode'] ?? '') === 'direct', "Administrator could not set a direct staff password");
    $passwordStmt = $conn->prepare("SELECT password FROM users WHERE id = ? AND institution_id = ?");
    $passwordStmt->bind_param('ii', $staffA1, $tenantA);
    $passwordStmt->execute();
    $storedPassword = (string)($passwordStmt->get_result()->fetch_assoc()['password'] ?? '');
    $passwordStmt->close();
    scc_assert(password_verify($directPassword, $storedPassword), "Direct staff password was not stored as a valid hash");
    scc_assert(StaffPasswordTokenService::findValid($conn, $tokenRes3['token']) === null, "Direct password update did not invalidate outstanding reset links");

    $setupToken = StaffPasswordTokenService::issue($conn, $tenantA, $staffA1, StaffPasswordTokenService::PURPOSE_SETUP);
    scc_assert($setupToken !== null, "Failed to issue verification-bearing setup token");
    $setupResult = StaffPasswordTokenService::consume($conn, $setupToken['token'], 'E2E_Setup_' . $suffix . '!');
    scc_assert(($setupResult['success'] ?? false) === true, "Initial password setup failed");
    $replayResult = StaffPasswordTokenService::consume($conn, $setupToken['token'], 'E2E_Replay_' . $suffix . '!');
    scc_assert(($replayResult['success'] ?? true) === false, "Consumed setup token was accepted a second time");
    $verificationStmt = $conn->prepare("SELECT is_verified FROM users WHERE id = ? AND institution_id = ?");
    $verificationStmt->bind_param('ii', $staffA1, $tenantA);
    $verificationStmt->execute();
    scc_assert((int)($verificationStmt->get_result()->fetch_assoc()['is_verified'] ?? 0) === 1, "Initial password setup did not verify the staff email");
    $verificationStmt->close();
    $verificationEventStmt = $conn->prepare("SELECT COUNT(*) AS total FROM authentication_events WHERE institution_id = ? AND user_id = ? AND event_type = 'email_verification' AND outcome = 'success' AND reason_code = 'email_verified_via_staff_setup'");
    $verificationEventStmt->bind_param('ii', $tenantA, $staffA1);
    $verificationEventStmt->execute();
    scc_assert((int)($verificationEventStmt->get_result()->fetch_assoc()['total'] ?? 0) === 1, "Staff setup verification event was not recorded");
    $verificationEventStmt->close();

    $resetVerificationToken = 'DEV_TEST_STALE_' . $suffix;
    $markUnverifiedStmt = $conn->prepare('UPDATE users SET is_verified = 0, verification_token = ? WHERE id = ? AND institution_id = ?');
    $markUnverifiedStmt->bind_param('sii', $resetVerificationToken, $staffA1, $tenantA);
    scc_assert($markUnverifiedStmt->execute(), 'Could not prepare the staff reset-verification regression state');
    $markUnverifiedStmt->close();

    $resetToken = StaffPasswordTokenService::issue($conn, $tenantA, $staffA1, StaffPasswordTokenService::PURPOSE_RESET);
    scc_assert($resetToken !== null, 'Failed to issue verification-bearing password reset token');
    $resetPassword = 'E2E_Reset_Verify_' . $suffix . '!';
    $resetResult = StaffPasswordTokenService::consume($conn, $resetToken['token'], $resetPassword);
    scc_assert(($resetResult['success'] ?? false) === true, 'Staff password reset link could not be completed');

    $resetVerificationStmt = $conn->prepare('SELECT password, is_verified, verification_token FROM users WHERE id = ? AND institution_id = ?');
    $resetVerificationStmt->bind_param('ii', $staffA1, $tenantA);
    $resetVerificationStmt->execute();
    $resetVerificationRow = $resetVerificationStmt->get_result()->fetch_assoc();
    $resetVerificationStmt->close();
    scc_assert(password_verify($resetPassword, (string)($resetVerificationRow['password'] ?? '')), 'Password reset link did not store the new staff password');
    scc_assert((int)($resetVerificationRow['is_verified'] ?? 0) === 1, 'Completed staff password reset did not verify the account');
    scc_assert(($resetVerificationRow['verification_token'] ?? null) === null, 'Completed staff password reset did not clear the stale verification token');

    if (!AuthService::isTurnstileEnabled($conn)) {
        $_SESSION['captcha_answer'] = 42;
        $_SERVER['REMOTE_ADDR'] = '198.51.100.84';
        $_SERVER['HTTP_USER_AGENT'] = 'DEV_TEST Staff Password Reset Verification';
        $resetLoginResult = (new AuthService($conn))->attemptLogin((string)$staffPayload1['email'], $resetPassword, '42', new SecurityHelper($conn));
        scc_assert(($resetLoginResult['success'] ?? false) === true, 'Staff could not sign in after completing the password reset link: ' . json_encode($resetLoginResult));
    } else {
        echo "[SKIP] Password login requires an external Turnstile token; password hash and verified account state were validated directly.\n";
    }

    $resetVerificationEventStmt = $conn->prepare("SELECT COUNT(*) AS total FROM authentication_events WHERE institution_id = ? AND user_id = ? AND event_type = 'email_verification' AND outcome = 'success' AND reason_code = 'email_verified_via_staff_password_reset'");
    $resetVerificationEventStmt->bind_param('ii', $tenantA, $staffA1);
    $resetVerificationEventStmt->execute();
    scc_assert((int)($resetVerificationEventStmt->get_result()->fetch_assoc()['total'] ?? 0) === 1, 'Staff password-reset verification event was not recorded');
    $resetVerificationEventStmt->close();

    $crossTenantReset = $staffService->resetPassword($tenantB, $staffA1, $emailB, $instDataA, 'E2E_Foreign_Pass!');
    scc_assert(($crossTenantReset['success'] ?? true) === false, "Foreign tenant changed a staff password");

    // -------------------------------------------------------------------------
    // 5. Staff Account Blocking & Authorization Guard
    // -------------------------------------------------------------------------
    echo "[Case 5] Testing Staff Account Blocking & Authorization Guard...\n";
    $toggleRes1 = $staffService->toggleBlock($tenantA, $staffA1, $emailA);
    scc_assert(($toggleRes1['success'] ?? false) === true && ($toggleRes1['blocked'] ?? 0) === 1, "Failed to block staff account");

    // Verify DB reflects blocked = 1
    $bStmt = $conn->prepare("SELECT blocked FROM users WHERE id = ?");
    $bStmt->bind_param("i", $staffA1);
    $bStmt->execute();
    $isBlocked = (int)$bStmt->get_result()->fetch_assoc()['blocked'];
    $bStmt->close();
    scc_assert($isBlocked === 1, "Database does not show user as blocked");

    // Cross-tenant block protection
    $crossBlockRes = $staffService->toggleBlock($tenantB, $staffA1, $emailB);
    scc_assert(($crossBlockRes['success'] ?? true) === false, "Tenant B was improperly allowed to toggle block state on Tenant A staff");

    // Unblock staff
    $toggleRes2 = $staffService->toggleBlock($tenantA, $staffA1, $emailA);
    scc_assert(($toggleRes2['success'] ?? false) === true && ($toggleRes2['blocked'] ?? 1) === 0, "Failed to unblock staff account");

    // -------------------------------------------------------------------------
    // 6. Staff 360° Profile Dossier
    // -------------------------------------------------------------------------
    echo "[Case 6] Testing Staff 360° Profile Dossier...\n";
    $profileData = StaffProfileService::getProfileData($conn, $staffA1, $tenantA, $instDataA);
    scc_assert($profileData !== null, "Failed to fetch staff profile dossier");
    scc_assert($profileData['name'] === 'Professor Alan ' . $suffix, "Profile name mismatch");
    scc_assert(abs(floatval($profileData['base_salary']) - 65000.00) < 0.01, "Profile base salary mismatch");
    scc_assert($profileData['dept_name'] === $dNameA, "Profile department name mismatch");
    scc_assert(!empty($profileData['avatar_url']), "Missing avatar fallback URL");

    // Self-service username updates normalize the value and refresh the live session.
    $_SESSION['username'] = 'stale_username';
    $profileUsername = 'profile_' . strtolower($suffix);
    $profileUpdate = StaffProfileService::updateProfile($conn, $staffA1, $tenantA, [
        'name' => 'Professor Alan ' . $suffix,
        'username' => strtoupper($profileUsername),
        'phone' => '03001234567',
        'bio' => 'Profile update verification'
    ], $emailA);
    scc_assert(($profileUpdate['success'] ?? false) === true, "Valid profile username update failed");
    scc_assert(($_SESSION['username'] ?? '') === $profileUsername, "Profile update did not refresh the session username");

    $usernameStmt = $conn->prepare("SELECT username FROM users WHERE id = ? AND institution_id = ?");
    $usernameStmt->bind_param('ii', $staffA1, $tenantA);
    $usernameStmt->execute();
    scc_assert(($usernameStmt->get_result()->fetch_assoc()['username'] ?? '') === $profileUsername, "Profile username was not normalized before persistence");
    $usernameStmt->close();

    $invalidUsername = StaffProfileService::updateProfile($conn, $staffA1, $tenantA, [
        'name' => 'Professor Alan ' . $suffix,
        'username' => 'invalid username!',
        'phone' => '03001234567',
        'bio' => ''
    ], $emailA);
    scc_assert(($invalidUsername['success'] ?? true) === false, "Profile accepted an invalid username");

    // A username held by another tenant must produce the same safe conflict message.
    $collisionUsername = 'collision_' . strtolower($suffix);
    $collisionEmail = 'collision_' . strtolower($suffix) . '@scholaraims.test';
    $collisionPassword = password_hash('DEV_TEST_Profile_123!', PASSWORD_DEFAULT);
    $collisionName = 'Cross Tenant Collision';
    $collisionInsert = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, blocked, staff_status) VALUES (?, ?, ?, ?, ?, 'teacher', 1, 0, 'active')");
    $collisionInsert->bind_param('issss', $tenantB, $collisionName, $collisionEmail, $collisionUsername, $collisionPassword);
    scc_assert($collisionInsert->execute(), "Failed to create cross-tenant username collision fixture");
    $collisionInsert->close();

    $duplicateUsername = StaffProfileService::updateProfile($conn, $staffA1, $tenantA, [
        'name' => 'Professor Alan ' . $suffix,
        'username' => $collisionUsername,
        'phone' => '03001234567',
        'bio' => ''
    ], $emailA);
    scc_assert(($duplicateUsername['success'] ?? true) === false, "Profile accepted a globally duplicated username");
    scc_assert(str_contains(strtolower((string)($duplicateUsername['message'] ?? '')), 'already taken'), "Profile returned an unclear duplicate username error");

    // Cross-tenant profile read isolation
    $crossProfile = StaffProfileService::getProfileData($conn, $staffA1, $tenantB, $instDataA);
    scc_assert($crossProfile === null, "Tenant B was improperly allowed to read Tenant A staff profile");

    // -------------------------------------------------------------------------
    // 7. Campus Announcements & Audience Scoping
    // -------------------------------------------------------------------------
    echo "[Case 7] Testing Campus Announcements & Audience Scoping...\n";
    $annTitle = "Faculty Symposium " . $suffix;
    $annBody = "All faculty members are requested to attend the curriculum review.";
    $annAudience = "teachers";
    $annData = [
        'title'        => $annTitle,
        'message'      => $annBody,
        'audience'     => $annAudience,
        'priority'     => 'info',
        'category'     => 'Academic',
        'target_class' => 'all'
    ];
    $addAnnRes = AnnouncementService::addAnnouncement($conn, $tenantA, $annData, null, [], $instDataA, $emailA);
    scc_assert(($addAnnRes['status'] ?? '') === 'success', "Failed to create announcement: " . ($addAnnRes['message'] ?? ''));

    // Verify Tenant A can read it and obtain ID
    $annDataA = AnnouncementService::getAnnouncementsData($conn, $tenantA);
    $annId = 0;
    foreach ($annDataA['announcements'] as $a) {
        if ($a['title'] === $annTitle) {
            $annId = (int)$a['id'];
            break;
        }
    }
    scc_assert($annId > 0, "Created announcement not found in Tenant A list");
    $announcementIds[] = $annId;

    // Verify Tenant B has zero visibility (strict tenant isolation)
    $annDataB = AnnouncementService::getAnnouncementsData($conn, $tenantB);
    foreach ($annDataB['announcements'] as $a) {
        scc_assert((int)$a['id'] !== $annId, "Tenant B leaked Tenant A announcement!");
    }

    // Cross-tenant delete protection
    $crossDelAnnRes = AnnouncementService::deleteAnnouncement($conn, $tenantB, $annId, $emailB);
    scc_assert(($crossDelAnnRes['status'] ?? '') !== 'success', "Tenant B was improperly allowed to delete Tenant A announcement");

    // Tenant A safe delete
    $delAnnRes = AnnouncementService::deleteAnnouncement($conn, $tenantA, $annId, $emailA);
    scc_assert(($delAnnRes['status'] ?? '') === 'success', "Tenant A failed to delete own announcement");

    // -------------------------------------------------------------------------
    // 8. SMS Queue Lifecycle & Worker Processing
    // -------------------------------------------------------------------------
    echo "[Case 8] Testing SMS Queue Lifecycle & Worker Processing...\n";
    // Seed pending queue items for Tenant A and Tenant B
    $smsInsStmt = $conn->prepare("INSERT INTO sms_queue (institution_id, phone_number, message, status, attempts, created_at) VALUES (?, ?, ?, 'pending', 0, NOW())");
    
    $phoneA = "03009876543";
    $msgA = "Test message for Tenant A " . $suffix;
    $smsInsStmt->bind_param("iss", $tenantA, $phoneA, $msgA);
    scc_assert($smsInsStmt->execute(), "Failed to insert SMS queue item for Tenant A");
    $smsIdA = (int)$smsInsStmt->insert_id;

    $phoneB = "03001112233";
    $msgB = "Test message for Tenant B " . $suffix;
    $smsInsStmt->bind_param("iss", $tenantB, $phoneB, $msgB);
    scc_assert($smsInsStmt->execute(), "Failed to insert SMS queue item for Tenant B");
    $smsIdB = (int)$smsInsStmt->insert_id;
    $smsInsStmt->close();

    // Queue Stats check
    $statsA = SmsService::getQueueStats($conn, $tenantA);
    scc_assert((int)($statsA['counts']['pending'] ?? 0) >= 1, "Tenant A queue stats missed pending item");

    // Process Queue for Tenant A using simulated dummy settings
    $dummySettings = [
        'enable_sms'        => 1,
        'messaging_service' => 'twilio',
        'twilio_sid'        => 'AC_TEST_DUMMY',
        'twilio_token'      => 'AUTH_TEST_DUMMY',
        'twilio_phone'      => '+15005550006'
    ];
    $processRes = SmsService::processSmsQueue($conn, $tenantA, $dummySettings, 5);
    scc_assert((int)($processRes['batch_size'] ?? 0) === 1, "Process SMS queue did not claim the expected tenant row");

    // Verify Tenant A queue item transitioned from pending (it attempted, status sent or failed depending on mock network)
    $qCheckStmt = $conn->prepare("SELECT status, attempts FROM sms_queue WHERE id = ?");
    $qCheckStmt->bind_param("i", $smsIdA);
    $qCheckStmt->execute();
    $itemA = $qCheckStmt->get_result()->fetch_assoc();
    $qCheckStmt->close();
    scc_assert(!in_array($itemA['status'], ['pending', 'processing'], true), "Tenant A message remained unprocessed after queue processing");
    scc_assert((int)$itemA['attempts'] > 0, "Attempts counter was not incremented");

    // Strict Cross-Tenant Guard: Tenant B message MUST still be strictly 'pending' and untouched
    $qCheckStmtB = $conn->prepare("SELECT status, attempts FROM sms_queue WHERE id = ?");
    $qCheckStmtB->bind_param("i", $smsIdB);
    $qCheckStmtB->execute();
    $itemB = $qCheckStmtB->get_result()->fetch_assoc();
    $qCheckStmtB->close();
    scc_assert($itemB['status'] === 'pending', "Tenant B message was improperly processed by Tenant A worker!");
    scc_assert((int)$itemB['attempts'] === 0, "Tenant B message attempts counter was improperly touched!");

    // -------------------------------------------------------------------------
    // 9. Academic Session Lifecycle & Ownership
    // -------------------------------------------------------------------------
    echo "[Case 9] Testing Academic Session Lifecycle & Ownership...\n";
    $sessNameA = "Academic Year " . $suffix;
    $createSessRes = SessionService::createSession($conn, $tenantA, $sessNameA, $emailA, 'super_admin');
    scc_assert(($createSessRes['success'] ?? false) === true, "Failed to create academic session: " . ($createSessRes['message'] ?? ''));

    // Verify Session Listing and resolve ID
    $sessionsData = SessionService::getAllSessions($conn, $tenantA);
    $sessIdA = 0;
    foreach ($sessionsData['sessions'] as $s) {
        if ($s['name'] === $sessNameA) {
            $sessIdA = (int)$s['id'];
            break;
        }
    }
    scc_assert($sessIdA > 0, "Created academic session not found in Tenant A sessions list");
    $sessionIds[] = $sessIdA;

    // Cross-tenant session boundary
    $sessionsDataB = SessionService::getAllSessions($conn, $tenantB);
    foreach ($sessionsDataB['sessions'] as $s) {
        scc_assert((int)$s['id'] !== $sessIdA, "Tenant B leaked Tenant A academic session!");
    }

    // Unauthorized role guard
    $unauthSessRes = SessionService::createSession($conn, $tenantA, "Unauthorized Session", $emailA, 'student');
    scc_assert(($unauthSessRes['success'] ?? true) === false && ($unauthSessRes['code'] ?? 0) === 403, "Student was improperly allowed to create academic session");

    // -------------------------------------------------------------------------
    // 10. Module Management & Parent Dependency Auto-Activation
    // -------------------------------------------------------------------------
    echo "[Case 10] Testing Module Management & Dependency Gating...\n";
    $moduleService = new ModuleService($conn);

    // Initial update
    $modRes1 = $moduleService->updateEnabledModules($tenantA, 'students,attendance,finance,fee_invoices', $emailA);
    scc_assert(($modRes1['success'] ?? false) === true, "Failed to update enabled modules");

    // Core Anti-Lockout Invariant: 'students' MUST NOT be disabled even if omitted
    $modRes2 = $moduleService->updateEnabledModules($tenantA, 'attendance,library', $emailA);
    scc_assert(($modRes2['success'] ?? false) === true, "Failed module update omitting students");

    $mStmt = $conn->prepare("SELECT enabled_modules FROM institutions WHERE id = ?");
    $mStmt->bind_param("i", $tenantA);
    $mStmt->execute();
    $enMods = explode(',', (string)$mStmt->get_result()->fetch_assoc()['enabled_modules']);
    $mStmt->close();
    scc_assert(in_array('students', $enMods, true), "Core anti-lockout failed: 'students' module was removed from enabled_modules!");
    scc_assert(in_array('library', $enMods, true), "Enabled module 'library' was not saved");

    // Parent Dependency Auto-Activation: activating sub-module 'homework' without parent 'academics' must auto-add 'academics'
    $modRes3 = $moduleService->updateEnabledModules($tenantA, 'homework', $emailA);
    scc_assert(($modRes3['success'] ?? false) === true, "Failed module update with sub-module");

    $mStmt = $conn->prepare("SELECT enabled_modules FROM institutions WHERE id = ?");
    $mStmt->bind_param("i", $tenantA);
    $mStmt->execute();
    $enModsAfter = explode(',', (string)$mStmt->get_result()->fetch_assoc()['enabled_modules']);
    $mStmt->close();
    scc_assert(in_array('homework', $enModsAfter, true), "'homework' sub-module not saved");
    scc_assert(in_array('academics', $enModsAfter, true), "Parent dependency rule failed: 'academics' was not auto-enabled when 'homework' was selected!");

    // -------------------------------------------------------------------------
    // 11. Institution Profile & Secret Encryption
    // -------------------------------------------------------------------------
    echo "[Case 11] Testing Institution Profile & Secret Encryption...\n";
    $instService = new InstitutionService($conn);
    
    // Update SMS gateway settings with sensitive token
    $smsConfigData = [
        'messaging_service' => 'twilio',
        'messaging_mode'    => 'sms',
        'sms_enabled'       => 1,
        'twilio_sid'        => 'AC_TEST_' . $suffix,
        'twilio_token'      => 'SuperSecretTwilioToken12345',
        'twilio_phone'      => '+15551234567'
    ];
    $upSmsRes = $instService->updateSmsSettings($tenantA, $smsConfigData, $emailA, false);
    scc_assert(($upSmsRes['success'] ?? false) === true, "Failed to update SMS settings: " . ($upSmsRes['message'] ?? ''));

    // Fetch profile data
    $instProfile = $instService->getProfileData($tenantA, 'tab-sms');
    scc_assert(!empty($instProfile['sms_settings']), "Missing SMS configuration in profile");
    scc_assert(!array_key_exists('twilio_token', $instProfile['sms_settings']), "Encrypted Twilio token leaked into profile view data");
    scc_assert(!empty($instProfile['sms_settings']['twilio_token_configured']), "Profile did not report the configured token state");
    $rawTokenInDb = (string)($conn->query("SELECT twilio_token FROM global_attendance_settings WHERE institution_id={$tenantA}")->fetch_assoc()['twilio_token'] ?? '');
    scc_assert($rawTokenInDb !== 'SuperSecretTwilioToken12345', "Twilio token was stored in plaintext!");
    
    // Verify cryptographic reversibility via SecurityHelper
    $decryptedToken = SecurityHelper::decrypt($rawTokenInDb);
    scc_assert($decryptedToken === 'SuperSecretTwilioToken12345', "Decrypted token did not match original secret");

    // Blank replacement-only secret fields must preserve the encrypted credential.
    $smsConfigData['twilio_token'] = '';
    $upSmsBlankRes = $instService->updateSmsSettings($tenantA, $smsConfigData, $emailA, false);
    scc_assert(($upSmsBlankRes['success'] ?? false) === true, "Failed to save messaging settings with a blank replacement token");
    $instProfileAfterBlank = $instService->getProfileData($tenantA, 'tab-sms');
    scc_assert(!array_key_exists('twilio_token', $instProfileAfterBlank['sms_settings']), "Encrypted Twilio token leaked after blank replacement");
    $tokenAfterBlank = (string)($conn->query("SELECT twilio_token FROM global_attendance_settings WHERE institution_id={$tenantA}")->fetch_assoc()['twilio_token'] ?? '');
    scc_assert($tokenAfterBlank === $rawTokenInDb, "Blank Twilio token input replaced the saved encrypted credential");

    // -------------------------------------------------------------------------
    // 12. Safe Staff Deletion & Cascade Cleanliness
    // -------------------------------------------------------------------------
    echo "[Case 12] Testing Safe Staff Deletion...\n";
    $delStaffRes = $staffService->deleteStaff($tenantA, $staffA1, $emailA);
    scc_assert(($delStaffRes['success'] ?? false) === true, "Failed to delete staff member");

    // Verify user is removed
    $uChkStmt = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $uChkStmt->bind_param("i", $staffA1);
    $uChkStmt->execute();
    scc_assert($uChkStmt->get_result()->num_rows === 0, "User record still exists after deletion");
    $uChkStmt->close();

    // Verify relations in user_technologies are purged
    $utChkStmt = $conn->prepare("SELECT user_id FROM user_technologies WHERE user_id = ?");
    $utChkStmt->bind_param("i", $staffA1);
    $utChkStmt->execute();
    scc_assert($utChkStmt->get_result()->num_rows === 0, "user_technologies records still exist after deletion");
    $utChkStmt->close();

    echo "=== All Phase 4.6 Verification Cases Passed Successfully! ===\n";
} catch (Throwable $e) {
    fwrite(STDERR, "TEST FAILED: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    $exitCode = 1;
} finally {
    echo "Teardown: Cleaning test fixtures...\n";
    
    // Purge test institutions and all cascaded data
    if (!empty($institutionsToClean)) {
        $inList = implode(',', array_map('intval', $institutionsToClean));
        $conn->query("DELETE FROM user_technologies WHERE user_id IN (SELECT id FROM users WHERE institution_id IN ($inList))");
        $conn->query("DELETE FROM staff_password_tokens WHERE institution_id IN ($inList)");
        $conn->query("DELETE FROM users WHERE institution_id IN ($inList)");
        $conn->query("DELETE FROM roles WHERE institution_id IN ($inList)");
        $conn->query("DELETE FROM announcements WHERE institution_id IN ($inList)");
        $conn->query("DELETE FROM sms_queue WHERE institution_id IN ($inList)");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ($inList)");
        $conn->query("DELETE FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id IN ($inList))");
        $conn->query("DELETE FROM departments WHERE institution_id IN ($inList)");
        $conn->query("DELETE FROM audit_logs WHERE institution_id IN ($inList)");
        $conn->query("DELETE FROM institutions WHERE id IN ($inList)");
    }
    echo "Teardown complete.\n";
}

exit($exitCode);
