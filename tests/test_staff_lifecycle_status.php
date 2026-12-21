<?php
/**
 * Test: Staff Lifecycle Status (Active, Inactive, Left)
 *
 * Verifies:
 * 1. Database schema definition for users.staff_status.
 * 2. FoxPro ETL import mapping (STATUS = 'L' -> left, blocked = 1).
 * 3. Authentication gating via AuthService:
 *    - Wrong password receives generic "Invalid credentials." (anti-enumeration / no status leak).
 *    - Correct password on inactive/left staff is rejected with clear status notice.
 *    - Correct password on active staff succeeds.
 *    - Admin / non-staff login unaffected.
 * 4. StaffService overview filter scoping (default active excludes left/inactive).
 * 5. StaffService CRUD & Blocked State Synchronization:
 *    - Status transitions sync blocked flag.
 *    - toggleBlock operates ONLY on active <-> inactive.
 *    - toggleBlock rejects departed ('left') staff to prevent accidental resurrection.
 * 6. FoxPro Import Status Mapping & Matched Inactive Protection:
 *    - STATUS = 'L' maps to left.
 *    - Existing manually inactive staff are NOT reactivated by an active DBF sync.
 * 7. Migration backfill maps blocked staff to 'inactive' by default (not 'left').
 * 8. Historical payroll data retention (legacy_payroll_archive and linkages preserved).
 * 9. Strict cleanup of DEV_TEST_ fixtures in finally block.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/AuthService.php';
require_once __DIR__ . '/../includes/StaffService.php';
require_once __DIR__ . '/../includes/PayrollService.php';

function expectTrue(bool $condition, string $message): void {
    if (!$condition) {
        echo "  [FAIL] $message\n";
        throw new RuntimeException($message);
    }
    echo "  [PASS] $message\n";
}

echo "========================================================================\n";
echo "            Staff Lifecycle Status (Active / Inactive / Left)           \n";
echo "========================================================================\n\n";

// Never purge shared test accounts or imported staff. Teardown uses the IDs created below.
if (!preg_match('/^DEV_TEST_[a-z0-9_]+$/iD', (string)getenv('DB_NAME')) ||
    strcasecmp($conn->query('SELECT DATABASE()')->fetch_row()[0], getenv('DB_NAME')) !== 0 ||
    !in_array(getenv('DB_HOST'), ['127.0.0.1', 'localhost'], true)) {
    throw new RuntimeException('Use an isolated local DEV_TEST database.');
}
$instRes = $conn->query("SELECT id, institution_name AS name FROM institutions WHERE institution_name LIKE 'DEV_TEST%' ORDER BY id LIMIT 1");
$instRow = $instRes ? $instRes->fetch_assoc() : null;
if (!$instRow) throw new RuntimeException('Seed a DEV_TEST institution first.');
$institutionId = (int)$instRow['id'];
echo "Resolved Target Institution: ID $institutionId (" . ($instRow['name'] ?? 'Default') . ")\n\n";

$secHelper = new SecurityHelper($conn);
$_SESSION['captcha_answer'] = 42;

$authService = new AuthService($conn);
$staffService = new StaffService($conn);
$payrollService = new PayrollService($conn);

$createdUserIds = [];

try {
    // -------------------------------------------------------------
    // Test 1: Schema verification
    // -------------------------------------------------------------
    echo "1. Verifying Database Schema...\n";
    $colRes = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_status'");
    expectTrue($colRes && $colRes->num_rows === 1, "users.staff_status column exists");
    $colRow = $colRes->fetch_assoc();
    expectTrue(stripos($colRow['Type'], "enum('active','inactive','left')") !== false, "users.staff_status is ENUM('active','inactive','left')");
    expectTrue($colRow['Default'] === 'active', "users.staff_status defaults to 'active'");

    // -------------------------------------------------------------
    // Test 2: Fixture creation (Active, Inactive, Left, Admin)
    // -------------------------------------------------------------
    echo "\n2. Creating Isolated Fixtures...\n";
    $passwordPlain = 'TestPass123!@#';
    $passwordHash = password_hash($passwordPlain, PASSWORD_BCRYPT);

    // Active Staff
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, blocked, is_verified, created_at) VALUES (?, 'DEV_TEST_Staff_Active', 'dev_test_active@scholaraims.test', ?, 'teacher', 'active', 0, 1, NOW())");
    $stmt->bind_param("is", $institutionId, $passwordHash);
    $stmt->execute();
    $activeStaffId = (int)$stmt->insert_id;
    $stmt->close();
    $createdUserIds[] = $activeStaffId;
    expectTrue($activeStaffId > 0, "Created active staff fixture (ID: $activeStaffId)");

    // Inactive Staff
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, blocked, is_verified, created_at) VALUES (?, 'DEV_TEST_Staff_Inactive', 'dev_test_inactive@scholaraims.test', ?, 'teacher', 'inactive', 1, 1, NOW())");
    $stmt->bind_param("is", $institutionId, $passwordHash);
    $stmt->execute();
    $inactiveStaffId = (int)$stmt->insert_id;
    $stmt->close();
    $createdUserIds[] = $inactiveStaffId;
    expectTrue($inactiveStaffId > 0, "Created inactive staff fixture (ID: $inactiveStaffId)");

    // Left Staff
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, blocked, is_verified, created_at) VALUES (?, 'DEV_TEST_Staff_Left', 'dev_test_left@scholaraims.test', ?, 'teacher', 'left', 1, 1, NOW())");
    $stmt->bind_param("is", $institutionId, $passwordHash);
    $stmt->execute();
    $leftStaffId = (int)$stmt->insert_id;
    $stmt->close();
    $createdUserIds[] = $leftStaffId;
    expectTrue($leftStaffId > 0, "Created left staff fixture (ID: $leftStaffId)");

    // Admin User (Exempt from staff_status check)
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, blocked, is_verified, created_at) VALUES (?, 'DEV_TEST_Admin_User', 'dev_test_admin@scholaraims.test', ?, 'admin', 'active', 0, 1, NOW())");
    $stmt->bind_param("is", $institutionId, $passwordHash);
    $stmt->execute();
    $adminUserId = (int)$stmt->insert_id;
    $stmt->close();
    $createdUserIds[] = $adminUserId;
    expectTrue($adminUserId > 0, "Created admin user fixture (ID: $adminUserId)");

    // Owner User (Exempt from staff_status check)
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, blocked, is_verified, created_at) VALUES (?, 'DEV_TEST_Owner_User', 'dev_test_owner@scholaraims.test', ?, 'owner', 'active', 0, 1, NOW())");
    $stmt->bind_param("is", $institutionId, $passwordHash);
    $stmt->execute();
    $ownerUserId = (int)$stmt->insert_id;
    $stmt->close();
    $createdUserIds[] = $ownerUserId;
    expectTrue($ownerUserId > 0, "Created owner user fixture (ID: $ownerUserId)");

    // -------------------------------------------------------------
    // Test 3: Authentication gating & Anti-Enumeration Protection
    // -------------------------------------------------------------
    echo "\n3. Testing Authentication Gating & Anti-Enumeration...\n";

    // 3a. Wrong password test on inactive and left accounts (MUST return generic 'Invalid credentials.')
    $wrongInactiveRes = $authService->attemptLogin('dev_test_inactive@scholaraims.test', 'WrongPassword!999', '42', $secHelper);
    expectTrue($wrongInactiveRes['success'] === false, "Inactive staff with wrong password fails authentication");
    expectTrue(($wrongInactiveRes['error'] ?? '') === "Invalid credentials.", "Inactive staff with wrong password receives generic 'Invalid credentials.' (no status leak)");

    $wrongLeftRes = $authService->attemptLogin('dev_test_left@scholaraims.test', 'WrongPassword!999', '42', $secHelper);
    expectTrue($wrongLeftRes['success'] === false, "Left staff with wrong password fails authentication");
    expectTrue(($wrongLeftRes['error'] ?? '') === "Invalid credentials.", "Left staff with wrong password receives generic 'Invalid credentials.' (no status leak)");

    // 3b. Correct password tests
    $activeRes = $authService->attemptLogin('dev_test_active@scholaraims.test', $passwordPlain, '42', $secHelper);
    expectTrue($activeRes['success'] === true, "Active staff member can log in successfully");

    $inactiveRes = $authService->attemptLogin('dev_test_inactive@scholaraims.test', $passwordPlain, '42', $secHelper);
    expectTrue($inactiveRes['success'] === false, "Inactive staff member login is rejected with correct password");
    $inactiveMsg = $inactiveRes['error'] ?? ($inactiveRes['message'] ?? '');
    expectTrue(stripos($inactiveMsg, 'not active') !== false, "Inactive staff receives clear status notice: '{$inactiveMsg}'");

    $leftRes = $authService->attemptLogin('dev_test_left@scholaraims.test', $passwordPlain, '42', $secHelper);
    expectTrue($leftRes['success'] === false, "Left staff member login is rejected with correct password");
    $leftMsg = $leftRes['error'] ?? ($leftRes['message'] ?? '');
    expectTrue(stripos($leftMsg, 'not active') !== false, "Left staff receives clear status notice: '{$leftMsg}'");

    $adminRes = $authService->attemptLogin('dev_test_admin@scholaraims.test', $passwordPlain, '42', $secHelper);
    expectTrue($adminRes['success'] === true, "Admin user login succeeds and is unaffected by staff lifecycle rules");

    $ownerRes = $authService->attemptLogin('dev_test_owner@scholaraims.test', $passwordPlain, '42', $secHelper);
    expectTrue($ownerRes['success'] === true, "Owner user login succeeds and is unaffected by staff lifecycle rules");

    // -------------------------------------------------------------
    // Test 4: StaffService overview filter scoping
    // -------------------------------------------------------------
    echo "\n4. Testing Staff Overview Filter Scoping...\n";

    // Default filter: active only
    $defaultOverview = $staffService->getStaffOverview($institutionId, ['search' => 'DEV_TEST_Staff_'], 1, 20);
    $defaultIds = array_column($defaultOverview['staff_members'], 'id');
    expectTrue(in_array($activeStaffId, $defaultIds, true), "Default list includes active staff fixture");
    expectTrue(!in_array($inactiveStaffId, $defaultIds, true), "Default list excludes inactive staff fixture");
    expectTrue(!in_array($leftStaffId, $defaultIds, true), "Default list excludes left staff fixture");

    // Inactive filter
    $inactiveOverview = $staffService->getStaffOverview($institutionId, ['search' => 'DEV_TEST_Staff_', 'status' => 'inactive'], 1, 20);
    $inactiveIds = array_column($inactiveOverview['staff_members'], 'id');
    expectTrue(!in_array($activeStaffId, $inactiveIds, true), "Inactive filter excludes active staff");
    expectTrue(in_array($inactiveStaffId, $inactiveIds, true), "Inactive filter includes inactive staff fixture");
    expectTrue(!in_array($leftStaffId, $inactiveIds, true), "Inactive filter excludes left staff");

    // Left filter
    $leftOverview = $staffService->getStaffOverview($institutionId, ['search' => 'DEV_TEST_Staff_', 'status' => 'left'], 1, 20);
    $leftIds = array_column($leftOverview['staff_members'], 'id');
    expectTrue(!in_array($activeStaffId, $leftIds, true), "Left filter excludes active staff");
    expectTrue(!in_array($inactiveStaffId, $leftIds, true), "Left filter excludes inactive staff");
    expectTrue(in_array($leftStaffId, $leftIds, true), "Left filter includes left staff fixture");

    // All filter
    $allOverview = $staffService->getStaffOverview($institutionId, ['search' => 'DEV_TEST_Staff_', 'status' => 'all'], 1, 20);
    $allIds = array_column($allOverview['staff_members'], 'id');
    expectTrue(in_array($activeStaffId, $allIds, true), "All filter includes active staff");
    expectTrue(in_array($inactiveStaffId, $allIds, true), "All filter includes inactive staff");
    expectTrue(in_array($leftStaffId, $allIds, true), "All filter includes left staff");

    // -------------------------------------------------------------
    // Test 5: StaffService CRUD & Status Synchronization
    // -------------------------------------------------------------
    echo "\n5. Testing CRUD & Blocked State Synchronization...\n";

    $_SESSION['role'] = 'admin';
    $_SESSION['user_id'] = $adminUserId;
    $_SESSION['institution_id'] = $institutionId;
    // Update active staff to inactive
    $updateData = [
        'id' => $activeStaffId,
        'name' => 'DEV_TEST_Staff_Active_Renamed',
        'username' => 'dev_test_status_' . $activeStaffId,
        'staff_department_id' => (int)$conn->query("SELECT id FROM staff_departments WHERE institution_id = {$institutionId} AND is_active = 1 ORDER BY id LIMIT 1")->fetch_row()[0],
        'email' => 'dev_test_active@scholaraims.test',
        'role' => 'teacher',
        'staff_status' => 'inactive'
    ];
    $upRes = $staffService->updateStaff($institutionId, $updateData, null, 'dev_test_admin@scholaraims.test');
    expectTrue($upRes['success'] === true, "updateStaff successfully changed status to inactive" . ($upRes['success'] ? '' : $upRes['message']));

    $chkStmt = $conn->prepare("SELECT staff_status, blocked FROM users WHERE id = ?");
    $chkStmt->bind_param("i", $activeStaffId);
    $chkStmt->execute();
    $chkRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    expectTrue($chkRow['staff_status'] === 'inactive', "Database persisted staff_status = 'inactive'");
    expectTrue((int)$chkRow['blocked'] === 1, "Database synchronized blocked = 1 when changing to inactive");

    // Re-activate staff via updateStaff
    $updateData['staff_status'] = 'active';
    $upRes2 = $staffService->updateStaff($institutionId, $updateData, null, 'dev_test_admin@scholaraims.test');
    expectTrue($upRes2['success'] === true, "updateStaff successfully changed status back to active");

    $chkStmt = $conn->prepare("SELECT staff_status, blocked FROM users WHERE id = ?");
    $chkStmt->bind_param("i", $activeStaffId);
    $chkStmt->execute();
    $chkRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    expectTrue($chkRow['staff_status'] === 'active', "Database persisted staff_status = 'active'");
    expectTrue((int)$chkRow['blocked'] === 0, "Database synchronized blocked = 0 when changing to active");

    // Toggle block on active staff -> becomes inactive / blocked
    $toggleRes1 = $staffService->toggleBlock($institutionId, $activeStaffId, 'dev_test_admin@scholaraims.test');
    expectTrue($toggleRes1['success'] === true, "toggleBlock toggled active staff to blocked");

    $chkStmt = $conn->prepare("SELECT staff_status, blocked FROM users WHERE id = ?");
    $chkStmt->bind_param("i", $activeStaffId);
    $chkStmt->execute();
    $chkRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    expectTrue((int)$chkRow['blocked'] === 1, "toggleBlock set blocked = 1");
    expectTrue($chkRow['staff_status'] === 'inactive', "toggleBlock set staff_status = 'inactive'");

    // Toggle block back on inactive staff -> becomes active / unblocked
    $toggleRes2 = $staffService->toggleBlock($institutionId, $activeStaffId, 'dev_test_admin@scholaraims.test');
    expectTrue($toggleRes2['success'] === true, "toggleBlock unblocked staff");

    $chkStmt = $conn->prepare("SELECT staff_status, blocked FROM users WHERE id = ?");
    $chkStmt->bind_param("i", $activeStaffId);
    $chkStmt->execute();
    $chkRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    expectTrue((int)$chkRow['blocked'] === 0, "toggleBlock set blocked = 0");
    expectTrue($chkRow['staff_status'] === 'active', "toggleBlock set staff_status = 'active'");

    // 5b. Toggle block on departed ('left') staff MUST BE REJECTED
    $leftToggleRes = $staffService->toggleBlock($institutionId, $leftStaffId, 'dev_test_admin@scholaraims.test');
    expectTrue($leftToggleRes['success'] === false, "toggleBlock on departed ('left') staff is rejected");
    expectTrue(stripos($leftToggleRes['message'] ?? '', 'departed') !== false || stripos($leftToggleRes['message'] ?? '', 'left') !== false, "toggleBlock error explains that left staff cannot be unblocked via toggle");

    $chkStmt = $conn->prepare("SELECT staff_status, blocked FROM users WHERE id = ?");
    $chkStmt->bind_param("i", $leftStaffId);
    $chkStmt->execute();
    $leftChkRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    expectTrue($leftChkRow['staff_status'] === 'left', "Departed staff member remains 'left' (not revived)");
    expectTrue((int)$leftChkRow['blocked'] === 1, "Departed staff member remains blocked = 1");

    // -------------------------------------------------------------
    // Test 6: FoxPro Import Status Mapping, Inactive Protection, Admin & Owner Isolation
    // -------------------------------------------------------------
    echo "\n6. Testing FoxPro DBF Status Mapping, Inactive Protection & Admin/Owner Isolation...\n";

    // 6a. Create an existing staff member who is manually inactive in ScholarAIMS
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, cnic, staff_status, blocked, is_verified, created_at) VALUES (?, 'DEV_TEST_Manual_Inactive', 'dev_test_manual_inactive@scholaraims.test', ?, 'teacher', '42201-7777777-3', 'inactive', 1, 1, NOW())");
    $stmt->bind_param("is", $institutionId, $passwordHash);
    $stmt->execute();
    $manualInactiveId = (int)$stmt->insert_id;
    $stmt->close();
    $createdUserIds[] = $manualInactiveId;
    expectTrue($manualInactiveId > 0, "Created existing manually-inactive staff fixture (ID: $manualInactiveId)");

    // 6b. Create an existing ADMIN user with CNIC matching a FoxPro 'L' (left) record
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, cnic, staff_status, blocked, is_verified, base_salary, created_at) VALUES (?, 'DEV_TEST_Admin_Protection', 'dev_test_admin_protect@scholaraims.test', ?, 'admin', '42201-7777777-4', 'active', 0, 1, 0, NOW())");
    $stmt->bind_param("is", $institutionId, $passwordHash);
    $stmt->execute();
    $adminProtectId = (int)$stmt->insert_id;
    $stmt->close();
    $createdUserIds[] = $adminProtectId;
    expectTrue($adminProtectId > 0, "Created existing admin fixture to test import protection (ID: $adminProtectId)");

    // 6c. Create an existing OWNER user with CNIC matching a FoxPro 'L' (left) record
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, cnic, staff_status, blocked, is_verified, base_salary, created_at) VALUES (?, 'DEV_TEST_Owner_Protection', 'dev_test_owner_protect@scholaraims.test', ?, 'owner', '42201-7777777-5', 'active', 0, 1, 0, NOW())");
    $stmt->bind_param("is", $institutionId, $passwordHash);
    $stmt->execute();
    $ownerProtectId = (int)$stmt->insert_id;
    $stmt->close();
    $createdUserIds[] = $ownerProtectId;
    expectTrue($ownerProtectId > 0, "Created existing owner fixture to test import protection (ID: $ownerProtectId)");

    $syntheticDbfPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_emp_lifecycle_' . uniqid() . '.dbf';
    $synthFields = [
        ['name' => 'SUPCODE', 'type' => 'C', 'len' => 10, 'dec' => 0],
        ['name' => 'EMP_ID', 'type' => 'C', 'len' => 10, 'dec' => 0],
        ['name' => 'NAME', 'type' => 'C', 'len' => 30, 'dec' => 0],
        ['name' => 'CCNIC_NO', 'type' => 'C', 'len' => 20, 'dec' => 0],
        ['name' => 'CNIC_NO', 'type' => 'C', 'len' => 20, 'dec' => 0],
        ['name' => 'MOBILE_1', 'type' => 'C', 'len' => 15, 'dec' => 0],
        ['name' => 'DESIG', 'type' => 'C', 'len' => 20, 'dec' => 0],
        ['name' => 'DATE_J', 'type' => 'C', 'len' => 8, 'dec' => 0],
        ['name' => 'BASIC1', 'type' => 'N', 'len' => 10, 'dec' => 2],
        ['name' => 'TOTAL_SAL1', 'type' => 'N', 'len' => 10, 'dec' => 2],
        ['name' => 'STATUS', 'type' => 'C', 'len' => 1, 'dec' => 0],
    ];
    $synthRecords = [
        ['SUPCODE' => 'DEV_FP_01', 'EMP_ID' => 'EMP-D01', 'NAME' => 'DEV_TEST_FoxPro_Active', 'CCNIC_NO' => '42201-7777777-1', 'CNIC_NO' => '42201-7777777-1', 'MOBILE_1' => '03001234567', 'DESIG' => 'Senior Lecturer', 'DATE_J' => '20220101', 'BASIC1' => '50000.00', 'TOTAL_SAL1' => '50000.00', 'STATUS' => 'A'],
        ['SUPCODE' => 'DEV_FP_02', 'EMP_ID' => 'EMP-D02', 'NAME' => 'DEV_TEST_FoxPro_Left', 'CCNIC_NO' => '42201-7777777-2', 'CNIC_NO' => '42201-7777777-2', 'MOBILE_1' => '03001234568', 'DESIG' => 'Instructor', 'DATE_J' => '20200101', 'BASIC1' => '45000.00', 'TOTAL_SAL1' => '45000.00', 'STATUS' => 'L'],
        // Record 3 matches DEV_TEST_Manual_Inactive by CNIC, but FoxPro row says STATUS = 'A'
        ['SUPCODE' => 'DEV_FP_03', 'EMP_ID' => 'EMP-D03', 'NAME' => 'DEV_TEST_Manual_Inactive', 'CCNIC_NO' => '42201-7777777-3', 'CNIC_NO' => '42201-7777777-3', 'MOBILE_1' => '03001234569', 'DESIG' => 'Lecturer', 'DATE_J' => '20210101', 'BASIC1' => '48000.00', 'TOTAL_SAL1' => '48000.00', 'STATUS' => 'A'],
        // Record 4 matches DEV_TEST_Admin_Protection by CNIC, and FoxPro row says STATUS = 'L' (attempting to mark departed/blocked)
        ['SUPCODE' => 'DEV_FP_04', 'EMP_ID' => 'EMP-D04', 'NAME' => 'DEV_TEST_Admin_Protection', 'CCNIC_NO' => '42201-7777777-4', 'CNIC_NO' => '42201-7777777-4', 'MOBILE_1' => '03001234570', 'DESIG' => 'System Director', 'DATE_J' => '20210101', 'BASIC1' => '99000.00', 'TOTAL_SAL1' => '99000.00', 'STATUS' => 'L'],
        // Record 5 matches DEV_TEST_Owner_Protection by CNIC, and FoxPro row says STATUS = 'L' (attempting to mark departed/blocked)
        ['SUPCODE' => 'DEV_FP_05', 'EMP_ID' => 'EMP-D05', 'NAME' => 'DEV_TEST_Owner_Protection', 'CCNIC_NO' => '42201-7777777-5', 'CNIC_NO' => '42201-7777777-5', 'MOBILE_1' => '03001234571', 'DESIG' => 'School Owner', 'DATE_J' => '20210101', 'BASIC1' => '150000.00', 'TOTAL_SAL1' => '150000.00', 'STATUS' => 'L'],
        // Record 6 is in employee master but missing from the active salary roster, so it is treated as left.
        ['SUPCODE' => 'DEV_FP_06', 'EMP_ID' => 'EMP-D06', 'NAME' => 'DEV_TEST_FoxPro_Roster_Left', 'CCNIC_NO' => '42201-7777777-6', 'CNIC_NO' => '42201-7777777-6', 'MOBILE_1' => '03001234572', 'DESIG' => 'Lab Assistant', 'DATE_J' => '20190101', 'BASIC1' => '42000.00', 'TOTAL_SAL1' => '42000.00', 'STATUS' => 'A'],
    ];
    $hLen = 32 + (count($synthFields) * 32) + 1;
    $rLen = 1;
    foreach ($synthFields as $sf) $rLen += $sf['len'];
    $sFp = fopen($syntheticDbfPath, 'wb');
    fwrite($sFp, pack('CCCCVvv', 0x03, 24, 9, 18, count($synthRecords), $hLen, $rLen) . str_repeat("\x00", 20));
    foreach ($synthFields as $sf) {
        $fn = str_pad(substr($sf['name'], 0, 10), 11, "\x00");
        fwrite($sFp, $fn . $sf['type'] . pack('V', 0) . chr($sf['len']) . chr($sf['dec']) . str_repeat("\x00", 14));
    }
    fwrite($sFp, "\x0D");
    foreach ($synthRecords as $sr) {
        $line = ' ';
        foreach ($synthFields as $sf) $line .= str_pad(substr((string)($sr[$sf['name']] ?? ''), 0, $sf['len']), $sf['len'], ' ');
        fwrite($sFp, $line);
    }
    fwrite($sFp, "\x1A");
    fclose($sFp);

    $syntheticRosterPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_salary_roster_' . uniqid() . '.dbf';
    $sRoster = fopen($syntheticRosterPath, 'wb');
    fwrite($sRoster, pack('CCCCVvv', 0x03, 24, 9, 18, 1, $hLen, $rLen) . str_repeat("\x00", 20));
    foreach ($synthFields as $sf) {
        $fn = str_pad(substr($sf['name'], 0, 10), 11, "\x00");
        fwrite($sRoster, $fn . $sf['type'] . pack('V', 0) . chr($sf['len']) . chr($sf['dec']) . str_repeat("\x00", 14));
    }
    fwrite($sRoster, "\x0D");
    $line = ' ';
    foreach ($synthFields as $sf) $line .= str_pad(substr((string)($synthRecords[0][$sf['name']] ?? ''), 0, $sf['len']), $sf['len'], ' ');
    fwrite($sRoster, $line);
    fwrite($sRoster, "\x1A");
    fclose($sRoster);

    $parsedAnalysis = $payrollService->analyzeFoxProStaffImport($institutionId, $syntheticDbfPath, ['active_roster_path' => $syntheticRosterPath]);
    expectTrue($parsedAnalysis['active_staff_count'] === 1, "analyzeFoxProStaffImport counted exactly 1 active new staff");
    expectTrue($parsedAnalysis['left_staff_count'] === 4, "analyzeFoxProStaffImport counted 4 left new staff (STATUS='L' rows + missing-from-roster row)");

    // CRITICAL: Ensure admin and owner users were NOT loaded into matched_existing staff
    $matchedExistingUserIds = array_column($parsedAnalysis['matched_existing'], 'existing_user_id');
    expectTrue(!in_array($adminProtectId, $matchedExistingUserIds, true), "Admin user is strictly excluded from matched existing staff candidates");
    expectTrue(!in_array($ownerProtectId, $matchedExistingUserIds, true), "Owner user is strictly excluded from matched existing staff candidates");

    $fpImportResult = $payrollService->executeFoxProStaffImport($institutionId, $syntheticDbfPath, ['execute' => true, 'active_roster_path' => $syntheticRosterPath]);
    expectTrue($fpImportResult['executed'] === true, "executeFoxProStaffImport processed rows with executed = true");

    if (file_exists($syntheticDbfPath)) {
        unlink($syntheticDbfPath);
    }
    if (file_exists($syntheticRosterPath)) {
        unlink($syntheticRosterPath);
    }

    // Verify new staff imports in users table
    $fpStmt = $conn->prepare("SELECT id, staff_status, blocked FROM users WHERE institution_id = ? AND name = 'DEV_TEST_FoxPro_Active'");
    $fpStmt->bind_param("i", $institutionId);
    $fpStmt->execute();
    $fpActive = $fpStmt->get_result()->fetch_assoc();
    $fpStmt->close();
    if ($fpActive) $createdUserIds[] = (int)$fpActive['id'];

    $fpStmt2 = $conn->prepare("SELECT id, staff_status, blocked FROM users WHERE institution_id = ? AND name = 'DEV_TEST_FoxPro_Left'");
    $fpStmt2->bind_param("i", $institutionId);
    $fpStmt2->execute();
    $fpLeft = $fpStmt2->get_result()->fetch_assoc();
    $fpStmt2->close();
    if ($fpLeft) $createdUserIds[] = (int)$fpLeft['id'];

    $fpStmt3 = $conn->prepare("SELECT id, staff_status, blocked FROM users WHERE institution_id = ? AND name = 'DEV_TEST_FoxPro_Roster_Left'");
    $fpStmt3->bind_param("i", $institutionId);
    $fpStmt3->execute();
    $fpDeletedLeft = $fpStmt3->get_result()->fetch_assoc();
    $fpStmt3->close();
    if ($fpDeletedLeft) $createdUserIds[] = (int)$fpDeletedLeft['id'];

    expectTrue($fpActive && $fpActive['staff_status'] === 'active' && (int)$fpActive['blocked'] === 0, "FoxPro active row mapped to staff_status='active' and blocked=0");
    expectTrue($fpLeft && $fpLeft['staff_status'] === 'left' && (int)$fpLeft['blocked'] === 1, "FoxPro STATUS='L' row mapped to staff_status='left' and blocked=1");
    expectTrue($fpDeletedLeft && $fpDeletedLeft['staff_status'] === 'left' && (int)$fpDeletedLeft['blocked'] === 1, "FoxPro employee missing from active salary roster mapped to staff_status='left' and blocked=1");

    // Track any newly inserted users created for Records 4 & 5 so teardown cleans them
    $newStaffAdminFp = $conn->query("SELECT id FROM users WHERE institution_id = $institutionId AND name = 'DEV_TEST_Admin_Protection' AND id != $adminProtectId");
    if ($newStaffAdminFp && $row4 = $newStaffAdminFp->fetch_assoc()) {
        $createdUserIds[] = (int)$row4['id'];
    }
    $newStaffOwnerFp = $conn->query("SELECT id FROM users WHERE institution_id = $institutionId AND name = 'DEV_TEST_Owner_Protection' AND id != $ownerProtectId");
    if ($newStaffOwnerFp && $row5 = $newStaffOwnerFp->fetch_assoc()) {
        $createdUserIds[] = (int)$row5['id'];
    }

    // CRITICAL: Verify existing manually inactive staff was NOT reactivated
    $manChk = $conn->prepare("SELECT id, staff_status, blocked FROM users WHERE id = ?");
    $manChk->bind_param("i", $manualInactiveId);
    $manChk->execute();
    $manRow = $manChk->get_result()->fetch_assoc();
    $manChk->close();
    expectTrue($manRow['staff_status'] === 'inactive', "Existing inactive staff member preserved staff_status='inactive' (not overwritten by active DBF row)");
    expectTrue((int)$manRow['blocked'] === 1, "Existing inactive staff member preserved blocked=1");

    // CRITICAL: Verify admin user was NOT mutated by the FoxPro import
    $admChk = $conn->prepare("SELECT id, role, staff_status, blocked, base_salary, designation FROM users WHERE id = ?");
    $admChk->bind_param("i", $adminProtectId);
    $admChk->execute();
    $admRow = $admChk->get_result()->fetch_assoc();
    $admChk->close();
    expectTrue($admRow['role'] === 'admin', "Admin role remained strictly 'admin' (not mutated by FoxPro import)");
    expectTrue($admRow['staff_status'] === 'active', "Admin staff_status remained 'active' (not marked left)");
    expectTrue((int)$admRow['blocked'] === 0, "Admin account remained unblocked (blocked = 0)");
    expectTrue((float)$admRow['base_salary'] == 0.0, "Admin base_salary was not overwritten by FoxPro DBF salary");
    expectTrue(($admRow['designation'] ?? '') !== 'System Director', "Admin designation was not overwritten by FoxPro DBF designation");

    // CRITICAL: Verify owner user was NOT mutated by the FoxPro import
    $ownChk = $conn->prepare("SELECT id, role, staff_status, blocked, base_salary, designation FROM users WHERE id = ?");
    $ownChk->bind_param("i", $ownerProtectId);
    $ownChk->execute();
    $ownRow = $ownChk->get_result()->fetch_assoc();
    $ownChk->close();
    expectTrue($ownRow['role'] === 'owner', "Owner role remained strictly 'owner' (not mutated by FoxPro import)");
    expectTrue($ownRow['staff_status'] === 'active', "Owner staff_status remained 'active' (not marked left)");
    expectTrue((int)$ownRow['blocked'] === 0, "Owner account remained unblocked (blocked = 0)");
    expectTrue((float)$ownRow['base_salary'] == 0.0, "Owner base_salary was not overwritten by FoxPro DBF salary");
    expectTrue(($ownRow['designation'] ?? '') !== 'School Owner', "Owner designation was not overwritten by FoxPro DBF designation");

    // -------------------------------------------------------------
    // Test 7: Migration Backfill Logic (blocked=1 maps to inactive, not left)
    // -------------------------------------------------------------
    echo "\n7. Testing Migration Backfill Logic (Blocked -> Inactive & Non-Staff Exclusions)...\n";
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, blocked, is_verified, created_at) VALUES (?, 'DEV_TEST_Migr_Blocked', 'dev_test_migr_blocked@scholaraims.test', ?, 'teacher', 'active', 1, 1, NOW())");
    $stmt->bind_param("is", $institutionId, $passwordHash);
    $stmt->execute();
    $migrStaffId = (int)$stmt->insert_id;
    $stmt->close();
    $createdUserIds[] = $migrStaffId;

    // Blocked owner fixture to verify migration excludes owner
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, blocked, is_verified, created_at) VALUES (?, 'DEV_TEST_Migr_Blocked_Owner', 'dev_test_migr_owner@scholaraims.test', ?, 'owner', 'active', 1, 1, NOW())");
    $stmt->bind_param("is", $institutionId, $passwordHash);
    $stmt->execute();
    $migrOwnerId = (int)$stmt->insert_id;
    $stmt->close();
    $createdUserIds[] = $migrOwnerId;

    // Execute the m081 migration backfill query for blocked staff
    $backfillQuery = "UPDATE users SET staff_status = 'inactive' WHERE id = ? AND blocked = 1 AND role NOT IN ('super_admin', 'admin', 'owner', 'student')";
    $bStmt = $conn->prepare($backfillQuery);
    $bStmt->bind_param("i", $migrStaffId);
    $bStmt->execute();
    $bStmt->close();

    $migrChk = $conn->prepare("SELECT staff_status, blocked FROM users WHERE id = ?");
    $migrChk->bind_param("i", $migrStaffId);
    $migrChk->execute();
    $migrRow = $migrChk->get_result()->fetch_assoc();
    $migrChk->close();
    expectTrue($migrRow['staff_status'] === 'inactive', "Migration backfill maps blocked staff to 'inactive' by default (not 'left')");
    expectTrue((int)$migrRow['blocked'] === 1, "Migration backfill maintains blocked = 1 for inactive staff");

    // Execute backfill query on the blocked owner fixture
    $bStmt2 = $conn->prepare($backfillQuery);
    $bStmt2->bind_param("i", $migrOwnerId);
    $bStmt2->execute();
    $bStmt2->close();

    $migrOwnChk = $conn->prepare("SELECT staff_status, blocked FROM users WHERE id = ?");
    $migrOwnChk->bind_param("i", $migrOwnerId);
    $migrOwnChk->execute();
    $migrOwnRow = $migrOwnChk->get_result()->fetch_assoc();
    $migrOwnChk->close();
    expectTrue($migrOwnRow['staff_status'] === 'active', "Migration backfill strictly excludes 'owner' role (staff_status remains 'active')");

    // -------------------------------------------------------------
    // Test 8: Historical payroll data retention
    // -------------------------------------------------------------
    echo "\n8. Testing Historical Payroll Retention When Staff Departs...\n";
    // Insert archive row for active staff
    $archStmt = $conn->prepare("INSERT INTO legacy_payroll_archive (institution_id, staff_id, supcode, staff_name, payroll_month, payroll_year, basic_salary, net_salary) VALUES (?, ?, 'DEV_TEST_01', 'DEV_TEST_Staff_Active', 'January', 2024, 50000, 50000)");
    $archStmt->bind_param("ii", $institutionId, $activeStaffId);
    $archStmt->execute();
    $archiveId = (int)$archStmt->insert_id;
    $archStmt->close();
    expectTrue($archiveId > 0, "Inserted legacy payroll archive record");

    // Transition staff to 'left'
    $updateData['staff_status'] = 'left';
    $staffService->updateStaff($institutionId, $updateData, null, 'dev_test_admin@scholaraims.test');

    // Verify historical archive was NOT deleted or altered
    $archChk = $conn->prepare("SELECT id, staff_id, net_salary FROM legacy_payroll_archive WHERE id = ?");
    $archChk->bind_param("i", $archiveId);
    $archChk->execute();
    $archRow = $archChk->get_result()->fetch_assoc();
    $archChk->close();
    expectTrue($archRow !== null, "Historical legacy_payroll_archive remains intact when staff departs");
    expectTrue((int)$archRow['staff_id'] === $activeStaffId, "Archive staff_id linkage remains linked to the departed staff member");

    // Clean up archive fixture
    $delArch = $conn->prepare("DELETE FROM legacy_payroll_archive WHERE id = ?");
    $delArch->bind_param("i", $archiveId);
    $delArch->execute();
    $delArch->close();

    echo "\nAll Staff Lifecycle Status tests PASSED successfully!\n";

} finally {
    // Teardown test fixtures
    echo "\nCleaning up test fixtures...\n";
    if (!empty($createdUserIds)) {
        $inPlaceholders = implode(',', array_fill(0, count($createdUserIds), '?'));
        $types = str_repeat('i', count($createdUserIds));

        $delAuthEvents = $conn->prepare("DELETE FROM authentication_events WHERE user_id IN ($inPlaceholders)");
        if ($delAuthEvents) {
            $delAuthEvents->bind_param($types, ...$createdUserIds);
            $delAuthEvents->execute();
            $delAuthEvents->close();
        }

        // Delete salary structures
        $delSal = $conn->prepare("DELETE FROM staff_salary_structures WHERE staff_id IN ($inPlaceholders)");
        if ($delSal) {
            $delSal->bind_param($types, ...$createdUserIds);
            $delSal->execute();
            $delSal->close();
        }

        // Delete aliases
        $delAlias = $conn->prepare("DELETE FROM payroll_staff_legacy_aliases WHERE staff_id IN ($inPlaceholders)");
        if ($delAlias) {
            $delAlias->bind_param($types, ...$createdUserIds);
            $delAlias->execute();
            $delAlias->close();
        }

        // Delete user technologies
        $delUt = $conn->prepare("DELETE FROM user_technologies WHERE user_id IN ($inPlaceholders)");
        if ($delUt) {
            $delUt->bind_param($types, ...$createdUserIds);
            $delUt->execute();
            $delUt->close();
        }

        // Delete users
        $delUsers = $conn->prepare("DELETE FROM users WHERE id IN ($inPlaceholders)");
        if ($delUsers) {
            $delUsers->bind_param($types, ...$createdUserIds);
            $delUsers->execute();
            $delUsers->close();
        }

        echo "Cleaned up " . count($createdUserIds) . " test user fixtures.\n";
    }
}
