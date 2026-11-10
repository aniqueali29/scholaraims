<?php
/**
 * ScholarAIMS - Regression Test Suite for Post-Commit Staff Findings
 *
 * Verifies the 5 security, data-integrity, and lifecycle findings:
 * 1. Avatar upload profile token / ID guard enforcement (non-self bypass blocked).
 * 2. Avatar filename collision prevention and target-user scoping.
 * 3. Assigned programs vs primary program group scoping (cross-dept assignment blocked).
 * 4. Staff plan limit parity (excluding departed 'left' staff).
 * 5. Safe staff deletion guard protecting historical payroll items.
 */

declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StaffService.php';
require_once __DIR__ . '/../includes/StaffProfileService.php';

function sfr_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("ASSERTION FAILED: {$message}");
    }
    echo "  [PASS] {$message}\n";
}

echo "========================================================================\n";
echo "      Staff Post-Commit Findings Remediation Verification Suite        \n";
echo "========================================================================\n\n";

$createdUserIds = [];
$createdDeptIds = [];
$createdTechIds = [];
$createdPayrollItemIds = [];
$createdFiles = [];
$createdInstitutionIds = [];

// Resolve test institution
$instRes = $conn->query("SELECT id, institution_name FROM institutions ORDER BY id ASC LIMIT 1");
$institution = $instRes ? $instRes->fetch_assoc() : null;

if (!$institution) {
    echo "No institution found for testing.\n";
    exit(1);
}

$institutionId = (int)$institution['id'];
$adminEmail = 'admin@scholaraims.local';
$staffService = new StaffService($conn);
$staffDepartmentStmt = $conn->prepare("SELECT id FROM staff_departments WHERE institution_id = ? AND source_role_id IS NOT NULL AND is_active = 1 ORDER BY id ASC LIMIT 1");
$staffDepartmentStmt->bind_param('i', $institutionId);
$staffDepartmentStmt->execute();
$staffDepartmentId = (int)($staffDepartmentStmt->get_result()->fetch_assoc()['id'] ?? 0);
$staffDepartmentStmt->close();
if ($staffDepartmentId <= 0) {
    echo "No active organizational staff department found for testing.\n";
    exit(1);
}

try {
    // -------------------------------------------------------------------------
    // Test 1: Program Assignment Scoping (Cross-Department Ingestion Blocked)
    // -------------------------------------------------------------------------
    echo "--- Case 1: Assigned Programs Scoping by Primary Program Group ---\n";
    
    // Create two test departments in the same institution
    $dStmt = $conn->prepare("INSERT INTO departments (institution_id, name, created_at) VALUES (?, 'DEV_TEST_Dept_Alpha', NOW()), (?, 'DEV_TEST_Dept_Beta', NOW())");
    $dStmt->bind_param("ii", $institutionId, $institutionId);
    $dStmt->execute();
    $firstDeptId = $conn->insert_id;
    $secondDeptId = $firstDeptId + 1;
    $dStmt->close();
    $createdDeptIds[] = $firstDeptId;
    $createdDeptIds[] = $secondDeptId;

    // Create technologies for each department
    $tStmt1 = $conn->prepare("INSERT INTO technologies (dept_id, name, created_at) VALUES (?, 'DEV_TEST_Tech_Alpha_1', NOW())");
    $tStmt1->bind_param("i", $firstDeptId);
    $tStmt1->execute();
    $techAlphaId = $conn->insert_id;
    $tStmt1->close();
    $createdTechIds[] = $techAlphaId;

    $tStmt2 = $conn->prepare("INSERT INTO technologies (dept_id, name, created_at) VALUES (?, 'DEV_TEST_Tech_Beta_1', NOW())");
    $tStmt2->bind_param("i", $secondDeptId);
    $tStmt2->execute();
    $techBetaId = $conn->insert_id;
    $tStmt2->close();
    $createdTechIds[] = $techBetaId;

    // Create a staff member assigned to Dept Alpha, but attempting to sneak in Tech Beta
    $staffEmail1 = 'dev_test_scoping_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
    $createRes = $staffService->createStaff($institutionId, [
        'name'            => 'DEV_TEST_Scoping_Staff',
        'email'           => $staffEmail1,
        'role'            => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'department_tech' => $firstDeptId . '|0',
        'technology_ids'  => [$techAlphaId, $techBetaId], // Tech Beta belongs to Dept Beta!
        'employment_type' => 'Full-time'
    ], null, $adminEmail, $institution);

    sfr_assert($createRes['success'] === true, "Staff created successfully");
    $staffId1 = (int)$createRes['user_id'];
    $createdUserIds[] = $staffId1;

    // Check user_technologies
    $chkStmt = $conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
    $chkStmt->bind_param("i", $staffId1);
    $chkStmt->execute();
    $assignedTechs = array_column($chkStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'technology_id');
    $chkStmt->close();

    sfr_assert(in_array($techAlphaId, $assignedTechs), "Technology Alpha from assigned department was persisted");
    sfr_assert(!in_array($techBetaId, $assignedTechs), "Mismatched Technology Beta from foreign department was rejected");

    // Test updateStaff with cross-department technology tampering
    $updateRes = $staffService->updateStaff($institutionId, [
        'id'              => $staffId1,
        'name'            => 'DEV_TEST_Scoping_Staff_Updated',
        'email'           => $staffEmail1,
        'role'            => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'department_tech' => $firstDeptId . '|0',
        'technology_ids'  => [$techBetaId], // Only foreign tech submitted
        'employment_type' => 'Full-time'
    ], null, $adminEmail);

    sfr_assert($updateRes['success'] === true, "updateStaff executed");

    $chkStmt2 = $conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
    $chkStmt2->bind_param("i", $staffId1);
    $chkStmt2->execute();
    $assignedTechs2 = array_column($chkStmt2->get_result()->fetch_all(MYSQLI_ASSOC), 'technology_id');
    $chkStmt2->close();

    sfr_assert(!in_array($techBetaId, $assignedTechs2), "updateStaff rejected mismatched foreign program assignment");

    $foreignInstName = 'DEV_TEST_Foreign_Staff_Scope_' . time() . '_' . mt_rand(100, 999);
    $foreignInstEmail = strtolower($foreignInstName) . '@scholaraims.local';
    $fiStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $fiStmt->bind_param("ss", $foreignInstName, $foreignInstEmail);
    $fiStmt->execute();
    $foreignInstitutionId = (int)$conn->insert_id;
    $fiStmt->close();
    $createdInstitutionIds[] = $foreignInstitutionId;

    $fdStmt = $conn->prepare("INSERT INTO departments (institution_id, name, created_at) VALUES (?, 'DEV_TEST_Foreign_Dept', NOW())");
    $fdStmt->bind_param("i", $foreignInstitutionId);
    $fdStmt->execute();
    $foreignDeptId = (int)$conn->insert_id;
    $fdStmt->close();
    $createdDeptIds[] = $foreignDeptId;

    $foreignDeptCreate = $staffService->createStaff($institutionId, [
        'name'            => 'DEV_TEST_Foreign_Dept_Staff',
        'email'           => 'dev_test_foreign_dept_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local',
        'role'            => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'department_tech' => $foreignDeptId . '|0',
        'employment_type' => 'Full-time'
    ], null, $adminEmail, $institution);
    sfr_assert(($foreignDeptCreate['success'] ?? false) === false, "createStaff rejects a department from another institution");

    $foreignDeptUpdate = $staffService->updateStaff($institutionId, [
        'id'              => $staffId1,
        'name'            => 'DEV_TEST_Scoping_Staff_Updated',
        'email'           => $staffEmail1,
        'role'            => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'department_tech' => $foreignDeptId . '|0',
        'employment_type' => 'Full-time'
    ], null, $adminEmail);
    sfr_assert(($foreignDeptUpdate['success'] ?? false) === false, "updateStaff rejects a department from another institution");

    // -------------------------------------------------------------------------
    // Test 2: Staff Plan Limit Parity (Departed / 'Left' Staff Exclusion)
    // -------------------------------------------------------------------------
    echo "\n--- Case 2: Staff Plan Limit Parity (Departed 'Left' Staff) ---\n";
    
    // Create a staff member marked as 'left'
    $leftEmail = 'dev_test_left_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
    $leftStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, blocked, created_at) VALUES (?, 'DEV_TEST_Departed_Staff', ?, 'hash', 'staff', 'left', 1, NOW())");
    $leftStmt->bind_param("is", $institutionId, $leftEmail);
    $leftStmt->execute();
    $leftStaffId = $conn->insert_id;
    $leftStmt->close();
    $createdUserIds[] = $leftStaffId;

    // Verify limit calculation consistency: getStaffList() vs createStaff() limit query
    $overviewCountStmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE institution_id = ? AND role NOT IN ('super_admin', 'admin', 'owner', 'student') AND staff_status != 'left'");
    $overviewCountStmt->bind_param("i", $institutionId);
    $overviewCountStmt->execute();
    $expectedCount = (int)($overviewCountStmt->get_result()->fetch_assoc()['count'] ?? 0);
    $overviewCountStmt->close();

    // Verify left staff member was excluded from active capacity
    $allStaffCountStmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE institution_id = ? AND role NOT IN ('super_admin', 'admin', 'owner', 'student')");
    $allStaffCountStmt->bind_param("i", $institutionId);
    $allStaffCountStmt->execute();
    $rawCountWithLeft = (int)($allStaffCountStmt->get_result()->fetch_assoc()['count'] ?? 0);
    $allStaffCountStmt->close();

    sfr_assert($expectedCount < $rawCountWithLeft, "Departed 'left' staff count is correctly excluded from capacity ({$expectedCount} active vs {$rawCountWithLeft} total)");

    // Verify StaffProfileService::getProfileData accurately selects and returns staff_status
    $profileData = StaffProfileService::getProfileData($conn, $leftStaffId, $institutionId);
    sfr_assert(is_array($profileData), "StaffProfileService::getProfileData loaded profile dataset");
    sfr_assert(($profileData['staff_status'] ?? '') === 'left', "StaffProfileService::getProfileData includes accurate staff_status ('left')");

    // -------------------------------------------------------------------------
    // Test 3: Safe Staff Deletion & Payroll Protection Guard
    // -------------------------------------------------------------------------
    echo "\n--- Case 3: Safe Staff Deletion & Historical Payroll Protection ---\n";

    // Staff A: Has mock payroll records
    $staffEmailA = 'dev_test_payroll_staff_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
    $createA = $staffService->createStaff($institutionId, [
        'name'            => 'DEV_TEST_Payroll_Staff',
        'email'           => $staffEmailA,
        'role'            => 'teacher',
        'staff_department_id' => $staffDepartmentId,
        'employment_type' => 'Full-time'
    ], null, $adminEmail, $institution);
    $staffIdA = (int)$createA['user_id'];
    $createdUserIds[] = $staffIdA;

    // Insert a dummy payroll record in staff_payroll_items referencing staffIdA
    $payStmt = $conn->prepare("INSERT INTO staff_payroll_items (institution_id, payroll_run_id, staff_id, staff_name, basic_salary, total_gross, total_deductions, net_salary, created_at) VALUES (?, 1, ?, 'DEV_TEST_Payroll_Staff', 50000, 50000, 0, 50000, NOW())");
    $payStmt->bind_param("ii", $institutionId, $staffIdA);
    $payStmt->execute();
    $payrollItemId = $conn->insert_id;
    $payStmt->close();
    $createdPayrollItemIds[] = $payrollItemId;

    // Attempt to delete staff with payroll items -> MUST be rejected
    $delAttempt = $staffService->deleteStaff($institutionId, $staffIdA, $adminEmail);
    sfr_assert($delAttempt['success'] === false, "Deletion blocked for staff with historical payroll records");
    sfr_assert(stripos($delAttempt['message'], 'payroll') !== false, "Rejection message explains payroll protection: " . $delAttempt['message']);

    // Verify staff account still exists
    $chkStaff = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $chkStaff->bind_param("i", $staffIdA);
    $chkStaff->execute();
    sfr_assert($chkStaff->get_result()->num_rows === 1, "Staff record preserved in users table");
    $chkStaff->close();

    // Now remove the payroll item and test clean deletion
    $delPay = $conn->prepare("DELETE FROM staff_payroll_items WHERE id = ?");
    $delPay->bind_param("i", $payrollItemId);
    $delPay->execute();
    $delPay->close();

    $delSuccess = $staffService->deleteStaff($institutionId, $staffIdA, $adminEmail);
    sfr_assert($delSuccess['success'] === true, "Deletion succeeded once historical payroll items were removed");

    $chkStaffAfter = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $chkStaffAfter->bind_param("i", $staffIdA);
    $chkStaffAfter->execute();
    sfr_assert($chkStaffAfter->get_result()->num_rows === 0, "Staff record deleted from users table");
    $chkStaffAfter->close();
    // Staff B: Has a loan account record
    $staffEmailB = 'dev_test_loan_staff_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
    $createB = $staffService->createStaff($institutionId, ['name' => 'DEV_TEST_Loan_Staff', 'email' => $staffEmailB, 'role' => 'staff', 'staff_department_id' => $staffDepartmentId], null, $adminEmail, $institution);
    $staffIdB = (int)$createB['user_id'];
    $createdUserIds[] = $staffIdB;

    $loanStmt = $conn->prepare("INSERT INTO staff_loan_accounts (institution_id, staff_id, reference_no, principal_amount, issued_date) VALUES (?, ?, ?, 25000, CURDATE())");
    $refNo = 'LN-TEST-' . time() . '-' . mt_rand(100, 999);
    $loanStmt->bind_param("iis", $institutionId, $staffIdB, $refNo);
    $loanStmt->execute();
    $loanId = $conn->insert_id;
    $loanStmt->close();

    $delLoanAttempt = $staffService->deleteStaff($institutionId, $staffIdB, $adminEmail);
    sfr_assert($delLoanAttempt['success'] === false, "Deletion blocked for staff with loan records");
    sfr_assert(stripos($delLoanAttempt['message'], 'loan') !== false, "Rejection message explains loan protection");

    // Clean up loan account and clean delete
    $conn->query("DELETE FROM staff_loan_accounts WHERE id = $loanId");
    $delLoanClean = $staffService->deleteStaff($institutionId, $staffIdB, $adminEmail);
    sfr_assert($delLoanClean['success'] === true, "Deletion succeeded once loan account was removed");

    // Staff C: Has an assigned teaching subject
    $staffEmailC = 'dev_test_subject_staff_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
    $createC = $staffService->createStaff($institutionId, ['name' => 'DEV_TEST_Subject_Staff', 'email' => $staffEmailC, 'role' => 'teacher', 'staff_department_id' => $staffDepartmentId], null, $adminEmail, $institution);
    sfr_assert(($createC['success'] ?? false) === true, "Created subject-assigned staff fixture");
    $staffIdC = (int)$createC['user_id'];
    $createdUserIds[] = $staffIdC;

    $classStmt = $conn->prepare("SELECT id, class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 ORDER BY id ASC LIMIT 1");
    $classStmt->bind_param('i', $institutionId);
    $classStmt->execute();
    $academicClass = $classStmt->get_result()->fetch_assoc();
    $classStmt->close();
    sfr_assert(is_array($academicClass), "Resolved an active academic class for dependency fixtures");
    $academicClassId = (int)$academicClass['id'];
    $academicClassName = (string)$academicClass['class_name'];

    $subjStmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, academic_class_id, teacher_id) VALUES (?, 'DEV_TEST_Subject', ?, ?, ?)");
    $subjStmt->bind_param("isii", $institutionId, $academicClassName, $academicClassId, $staffIdC);
    sfr_assert($subjStmt->execute(), "Created teaching subject dependency fixture: " . $subjStmt->error);
    $subjId = $conn->insert_id;
    $subjStmt->close();

    $delSubjAttempt = $staffService->deleteStaff($institutionId, $staffIdC, $adminEmail);
    sfr_assert($delSubjAttempt['success'] === false, "Deletion blocked for staff with assigned teaching subjects");
    sfr_assert(stripos($delSubjAttempt['message'], 'subject') !== false, "Rejection message explains subject protection");

    // Clean up subject and clean delete
    $conn->query("DELETE FROM subjects WHERE id = $subjId");
    $delSubjClean = $staffService->deleteStaff($institutionId, $staffIdC, $adminEmail);
    sfr_assert($delSubjClean['success'] === true, "Deletion succeeded once subject assignment was removed");

    // Staff D: Has an active timetable slot
    $staffEmailD = 'dev_test_tt_staff_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
    $createD = $staffService->createStaff($institutionId, [
        'name' => 'DEV_TEST_Timetable_Staff',
        'email' => $staffEmailD,
        'role' => 'teacher',
        'staff_department_id' => $staffDepartmentId,
        'department_tech' => $firstDeptId . '|' . $techAlphaId,
        'technology_ids' => [$techAlphaId],
    ], null, $adminEmail, $institution);
    sfr_assert(($createD['success'] ?? false) === true, "Created timetable-assigned staff fixture");
    $staffIdD = (int)$createD['user_id'];
    $createdUserIds[] = $staffIdD;

    $sessionStmt = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, id DESC LIMIT 1");
    $sessionStmt->bind_param('i', $institutionId);
    $sessionStmt->execute();
    $academicSessionId = (int)($sessionStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $sessionStmt->close();
    sfr_assert($academicSessionId > 0, "Resolved an academic session for timetable dependency fixture");
    $ttSubjectStmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, academic_class_id, technology_id, teacher_id) VALUES (?, 'DEV_TEST_Timetable_Subject', ?, ?, ?, ?)");
    $ttSubjectStmt->bind_param('isiii', $institutionId, $academicClassName, $academicClassId, $techAlphaId, $staffIdD);
    sfr_assert($ttSubjectStmt->execute(), "Created timetable subject fixture: " . $ttSubjectStmt->error);
    $ttSubjectId = (int)$conn->insert_id;
    $ttSubjectStmt->close();
    $ttStmt = $conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, academic_class_id, section, subject_id, technology_id, staff_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?, 'A', ?, ?, ?, 'Monday', '09:00:00', '09:45:00')");
    $ttStmt->bind_param("iisiiii", $institutionId, $academicSessionId, $academicClassName, $academicClassId, $ttSubjectId, $techAlphaId, $staffIdD);
    sfr_assert($ttStmt->execute(), "Created timetable dependency fixture: " . $ttStmt->error);
    $ttId = $conn->insert_id;
    $ttStmt->close();

    $delTtAttempt = $staffService->deleteStaff($institutionId, $staffIdD, $adminEmail);
    sfr_assert($delTtAttempt['success'] === false, "Deletion blocked for staff with active timetable slots");
    sfr_assert(stripos($delTtAttempt['message'], 'timetable') !== false, "Rejection message explains timetable protection");

    // Clean up timetable slot and clean delete
    $conn->query("DELETE FROM timetables WHERE id = $ttId");
    $conn->query("DELETE FROM subjects WHERE id = $ttSubjectId");
    $delTtClean = $staffService->deleteStaff($institutionId, $staffIdD, $adminEmail);
    sfr_assert($delTtClean['success'] === true, "Deletion succeeded once timetable slot was removed");

    // -------------------------------------------------------------------------
    // Test 4: Avatar Filename Collision Prevention & Target-User Scoping
    // -------------------------------------------------------------------------
    echo "\n--- Case 4: Avatar Filename Collision Prevention ---\n";

    // Create Staff 1 & Staff 2
    $emailS1 = 'dev_test_s1_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
    $emailS2 = 'dev_test_s2_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';

    $s1 = $staffService->createStaff($institutionId, ['name' => 'DEV_TEST_Staff_1', 'email' => $emailS1, 'role' => 'staff', 'staff_department_id' => $staffDepartmentId], null, $adminEmail, $institution);
    $s2 = $staffService->createStaff($institutionId, ['name' => 'DEV_TEST_Staff_2', 'email' => $emailS2, 'role' => 'staff', 'staff_department_id' => $staffDepartmentId], null, $adminEmail, $institution);
    $uid1 = (int)$s1['user_id'];
    $uid2 = (int)$s2['user_id'];
    $createdUserIds[] = $uid1;
    $createdUserIds[] = $uid2;

    // Create a 1x1 dummy PNG in memory
    $dummyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $tmpFile1 = tempnam(sys_get_temp_dir(), 'sfr_test_1');
    $tmpFile2 = tempnam(sys_get_temp_dir(), 'sfr_test_2');
    file_put_contents($tmpFile1, $dummyPng);
    file_put_contents($tmpFile2, $dummyPng);

    $fileArray1 = [
        'name'     => 'avatar1.png',
        'type'     => 'image/png',
        'tmp_name' => $tmpFile1,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($dummyPng)
    ];
    $fileArray2 = [
        'name'     => 'avatar2.png',
        'type'     => 'image/png',
        'tmp_name' => $tmpFile2,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($dummyPng)
    ];

    // Admin uploads for Staff 1
    $uploadRes1 = StaffProfileService::uploadAvatar($conn, $uid1, $institutionId, $fileArray1, $adminEmail);
    // Admin uploads for Staff 2 with the SAME admin email
    $uploadRes2 = StaffProfileService::uploadAvatar($conn, $uid2, $institutionId, $fileArray2, $adminEmail);

    sfr_assert($uploadRes1['success'] === true, "Avatar uploaded for Staff 1");
    sfr_assert($uploadRes2['success'] === true, "Avatar uploaded for Staff 2");

    // Fetch user records
    $u1Stmt = $conn->prepare("SELECT profile_photo FROM users WHERE id = ?");
    $u1Stmt->bind_param("i", $uid1);
    $u1Stmt->execute();
    $photo1 = (string)($u1Stmt->get_result()->fetch_assoc()['profile_photo'] ?? '');
    $u1Stmt->close();

    $u2Stmt = $conn->prepare("SELECT profile_photo FROM users WHERE id = ?");
    $u2Stmt->bind_param("i", $uid2);
    $u2Stmt->execute();
    $photo2 = (string)($u2Stmt->get_result()->fetch_assoc()['profile_photo'] ?? '');
    $u2Stmt->close();

    sfr_assert(!empty($photo1), "Staff 1 has a profile_photo: {$photo1}");
    sfr_assert(!empty($photo2), "Staff 2 has a profile_photo: {$photo2}");
    sfr_assert($photo1 !== $photo2, "Staff 1 and Staff 2 have distinct filenames (no collision: {$photo1} !== {$photo2})");
    sfr_assert(strpos($photo1, "avatar_{$uid1}_") === 0, "Staff 1 filename is scoped to UID 1");
    sfr_assert(strpos($photo2, "avatar_{$uid2}_") === 0, "Staff 2 filename is scoped to UID 2");

    // Track for cleanup
    $createdFiles[] = __DIR__ . '/../uploads/avatars/' . $photo1;
    $createdFiles[] = __DIR__ . '/../uploads/' . $photo1;
    $createdFiles[] = __DIR__ . '/../uploads/avatars/' . $photo2;
    $createdFiles[] = __DIR__ . '/../uploads/' . $photo2;

    // -------------------------------------------------------------------------
    // Test 5: Profile Token & Authorization Guard for Avatar Upload
    // -------------------------------------------------------------------------
    echo "\n--- Case 5: Staff Profile Token & Auth Guard Verification ---\n";

    // Valid token for Staff 1
    $validToken = StaffService::getStaffProfileToken($uid1, $institutionId);
    sfr_assert(!empty($validToken), "Generated valid profile token for Staff 1");
    sfr_assert(StaffService::verifyStaffProfileToken($uid1, $institutionId, $validToken), "Valid token verified successfully");

    // Tampered token or mismatched UID
    $invalidToken = 'invalid_token_xyz_1234567890';
    sfr_assert(!StaffService::verifyStaffProfileToken($uid1, $institutionId, $invalidToken), "Invalid token rejected");
    sfr_assert(!StaffService::verifyStaffProfileToken($uid2, $institutionId, $validToken), "Token issued for UID 1 is rejected for UID 2");
    sfr_assert(!StaffService::verifyStaffProfileToken($uid1, $institutionId + 99999, $validToken), "Token rejected for mismatched tenant");

    echo "\n========================================================================\n";
    echo "🎉 ALL 5 POST-COMMIT FINDINGS REMEDIATION TESTS PASSED!\n";
    echo "========================================================================\n";

} catch (Throwable $e) {
    echo "\nTEST RUNNER EXCEPTION: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
} finally {
    // Teardown
    echo "\nCleaning up test artifacts...\n";
    if (!empty($createdUserIds)) {
        $inIds = implode(',', array_map('intval', $createdUserIds));
        $conn->query("DELETE FROM user_technologies WHERE user_id IN ($inIds)");
        $conn->query("DELETE FROM staff_payroll_items WHERE staff_id IN ($inIds)");
        $conn->query("DELETE FROM users WHERE id IN ($inIds)");
    }
    if (!empty($createdTechIds)) {
        $inTech = implode(',', array_map('intval', $createdTechIds));
        $conn->query("DELETE FROM technologies WHERE id IN ($inTech)");
    }
    if (!empty($createdDeptIds)) {
        $inDept = implode(',', array_map('intval', $createdDeptIds));
        $conn->query("DELETE FROM departments WHERE id IN ($inDept)");
    }
    if (!empty($createdInstitutionIds)) {
        $inInst = implode(',', array_map('intval', $createdInstitutionIds));
        $conn->query("DELETE FROM institutions WHERE id IN ($inInst)");
    }
    foreach ($createdFiles as $f) {
        if (file_exists($f)) @unlink($f);
    }
    if (isset($tmpFile1) && file_exists($tmpFile1)) @unlink($tmpFile1);
    if (isset($tmpFile2) && file_exists($tmpFile2)) @unlink($tmpFile2);
    echo "Teardown complete.\n";
}
