<?php
/**
 * Test Suite: Program Seat Capacity Enforcement & Controlled Override Architecture
 * ScholarAIMS v4.3.0
 *
 * Scenarios Tested:
 * 1.  Capacity 0 permits registration (unlimited).
 * 2.  Registration below capacity succeeds.
 * 3.  Registration at capacity fails with atomic rollback (no partial user/student records).
 * 4.  Approved applications reserve seats against program quota.
 * 5.  Converting an approved application does not double-count its reservation.
 * 6.  Direct Add Student cannot bypass program quota.
 * 7.  Authorized override succeeds and records required audit log entry.
 * 8.  Unauthorized override fails and creates nothing.
 * 9.  Cross-tenant program and session attempts fail closed.
 * 10. Concurrent registration/approval attempts cannot exceed capacity (FOR UPDATE row locking).
 * 11. Editing a program preserves and updates capacity correctly (null preserves, explicit updates).
 */
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/DepartmentService.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/AdmissionsService.php';
require_once __DIR__ . '/../includes/ProgramCapacityService.php';

$institutionId = 1;
$tz = new DateTimeZone('Asia/Karachi');
$runId = time() . rand(100, 999);
$adminEmail = "dev_test_admin_{$runId}@test.invalid";
$staffEmail = "dev_test_staff_{$runId}@test.invalid";

echo "=== Starting Program Seat Capacity Enforcement Test Suite ===\n";

$createdDeptIds = [];
$createdTechIds = [];
$createdSessionIds = [];
$createdStudentIds = [];
$createdUserIds = [];
$createdSubIds = [];
$createdInst2Id = 0;
$createdInst2DeptId = 0;
$createdInst2TechId = 0;
$createdInst2SessId = 0;

try {
    $operatorPassword = password_hash('DEV_TEST_Only_123!', PASSWORD_DEFAULT);
    $operatorStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, is_verified) VALUES (?, ?, ?, ?, ?, 1)");
    foreach ([
        ['DEV_TEST Capacity Admin', $adminEmail, 'admin'],
        ['DEV_TEST Capacity Staff', $staffEmail, 'staff'],
    ] as [$operatorName, $operatorEmail, $operatorRole]) {
        $operatorStmt->bind_param('issss', $institutionId, $operatorName, $operatorEmail, $operatorPassword, $operatorRole);
        assert($operatorStmt->execute(), "Failed to create {$operatorRole} operator fixture");
        $createdUserIds[] = (int)$conn->insert_id;
    }
    $operatorStmt->close();

    // -------------------------------------------------------------
    // Setup Primary Test Academic Session
    // -------------------------------------------------------------
    $sessName = "DEV_TEST_CAP_SESS_{$runId}";
    $conn->query("INSERT INTO academic_sessions (institution_id, name, start_date, end_date, is_active) VALUES ($institutionId, '$sessName', '2026-01-01', '2026-12-31', 1)");
    $sessionId = (int)$conn->insert_id;
    assert($sessionId > 0, "Failed to create test session");
    $createdSessionIds[] = $sessionId;

    // Create Test Department
    $deptName = "DEV_TEST_CAP_DEPT_{$runId}";
    $deptRes = DepartmentService::addDepartment($conn, $institutionId, $deptName, null, 'Capacity Test Dept', $adminEmail);
    assert(($deptRes['status'] ?? '') === 'success' && !empty($deptRes['id']), "Failed to create department: " . ($deptRes['message'] ?? ''));
    $deptId = (int)$deptRes['id'];
    $createdDeptIds[] = $deptId;

    $archiveCode = 'DEV_TEST_' . substr(md5($runId . 'archive'), 0, 8);
    $record = DepartmentService::addTechnology($conn, $institutionId, $deptId, "DEV_TEST_ARCHIVE_{$runId}", null, '', $adminEmail, 7, $archiveCode);
    assert($record['status'] === 'success');
    $archiveId = $record['id'];
    $createdTechIds[] = $archiveId;
    $transition = static function (bool $group, bool $archive) use ($conn, $institutionId, $deptId, $archiveId, $adminEmail) {
        return DepartmentService::changeArchiveState($conn, $institutionId, $group ? $deptId : $archiveId, $group, $archive, $adminEmail)['status'];
    };
    $tree = static fn() => DepartmentService::getDepartmentProgramsTree($conn, $institutionId);
    assert(count($tree()[$deptId]['programs']) === 1);
    assert($transition(true, true) === 'error', 'Group has an active program');
    assert(DepartmentService::changeArchiveState($conn, -1, $archiveId, false, true, $adminEmail)['status'] === 'error');
    assert($transition(false, true) === 'success');
    assert($transition(false, true) === 'error');
    assert(!$tree()[$deptId]['programs']);
    assert(DepartmentService::deleteTechnology($conn, $institutionId, $archiveId, $adminEmail)['status'] === 'error');
    assert($transition(true, true) === 'success');
    assert(!isset($tree()[$deptId]));
    assert($transition(false, false) === 'error');
    assert($transition(true, false) === 'success');
    assert(!$tree()[$deptId]['programs']);
    assert($transition(false, false) === 'success');
    assert((int)$tree()[$deptId]['programs'][0]['id'] === $archiveId);
    $restored = $conn->prepare('SELECT t.code, t.seat_capacity FROM technologies t JOIN departments d ON d.id=t.dept_id WHERE d.institution_id=? AND t.id=?');
    $restored->execute([$institutionId, $archiveId]);
    $savedProgram = $restored->get_result()->fetch_assoc();
    assert($savedProgram['code'] === strtoupper($archiveCode) && (int)$savedProgram['seat_capacity'] === 7);
    echo "[PASS] Archive, restore, cache invalidation and group ordering\n";

    $studentService = new StudentService($conn, $institutionId, $sessionId, $tz);
    $admissionsService = new AdmissionsService($conn, $institutionId, $sessionId);
    $capacityService = new ProgramCapacityService($conn, $institutionId, $sessionId);

    // =============================================================
    // Test 1: Capacity 0 Permits Registration (Unlimited)
    // =============================================================
    echo "\n--- Test 1: Capacity 0 Permits Registration (Unlimited) ---\n";
    $tech0Res = DepartmentService::addTechnology($conn, $institutionId, $deptId, "DEV_TEST_UNLIMITED_{$runId}", null, 'Unlimited Tech', $adminEmail, 0);
    assert(($tech0Res['status'] ?? '') === 'success' && !empty($tech0Res['id']), "Failed to create unlimited tech");
    $tech0Id = (int)$tech0Res['id'];
    $createdTechIds[] = $tech0Id;

    $capInfo0 = $capacityService->getProgramCapacity($tech0Id, $sessionId);
    assert($capInfo0['is_unlimited'] === true, "Expected is_unlimited = true for capacity 0");
    assert($capInfo0['seat_capacity'] === 0, "Expected seat_capacity = 0");
    assert($capInfo0['can_register'] === true, "Expected can_register = true");

    $stud0Email = "dev_test_unlimited_{$runId}@test.com";
    $add0Res = $studentService->addStudent([
        'name'          => 'Dev Test Unlimited Student',
        'email'         => $stud0Email,
        'roll_no'       => "R0-{$runId}",
        'department_id' => $deptId,
        'technology_id' => $tech0Id,
        'session_id'    => $sessionId,
        'class_name'    => '1st Year',
        'section'       => 'A',
        'shift'         => 'Morning',
        'gender'        => 'Male'
    ], [], 0, false, $adminEmail);

    assert(($add0Res['status'] ?? '') === 'success', "Direct student addition failed for unlimited program: " . ($add0Res['message'] ?? ''));
    $createdStudentIds[] = (int)$add0Res['student_id'];
    $user0Row = $conn->query("SELECT id FROM users WHERE email = '$stud0Email'")->fetch_assoc();
    if ($user0Row) $createdUserIds[] = (int)$user0Row['id'];
    echo "[PASS] Capacity 0 permits registration without limitation\n";

    // =============================================================
    // Test 2: Registration Below Capacity Succeeds
    // =============================================================
    echo "\n--- Test 2: Registration Below Capacity Succeeds ---\n";
    $techCap2Res = DepartmentService::addTechnology($conn, $institutionId, $deptId, "DEV_TEST_CAP2_{$runId}", null, 'Cap 2 Tech', $adminEmail, 2);
    assert(($techCap2Res['status'] ?? '') === 'success' && !empty($techCap2Res['id']), "Failed to create capacity 2 tech");
    $techCap2Id = (int)$techCap2Res['id'];
    $createdTechIds[] = $techCap2Id;

    $stud1Email = "dev_test_cap2_s1_{$runId}@test.com";
    $add1Res = $studentService->addStudent([
        'name'          => 'Dev Test Student One',
        'email'         => $stud1Email,
        'roll_no'       => "R1-{$runId}",
        'department_id' => $deptId,
        'technology_id' => $techCap2Id,
        'session_id'    => $sessionId,
        'class_name'    => '1st Year',
        'section'       => 'A',
        'shift'         => 'Morning',
        'gender'        => 'Male'
    ], [], 0, false, $adminEmail);

    assert(($add1Res['status'] ?? '') === 'success', "Registration below capacity failed: " . ($add1Res['message'] ?? ''));
    $createdStudentIds[] = (int)$add1Res['student_id'];
    $user1Row = $conn->query("SELECT id FROM users WHERE email = '$stud1Email'")->fetch_assoc();
    if ($user1Row) $createdUserIds[] = (int)$user1Row['id'];

    $capInfo1 = $capacityService->getProgramCapacity($techCap2Id, $sessionId);
    assert($capInfo1['occupancy'] === 1, "Expected occupancy = 1 after first student, got " . $capInfo1['occupancy']);
    assert($capInfo1['available_seats'] === 1, "Expected available_seats = 1");
    assert($capInfo1['is_full'] === false, "Program should not be full yet");
    echo "[PASS] Registration below capacity succeeded (1/2 seats occupied)\n";

    // =============================================================
    // Test 3: Registration at Capacity Fails with No Partial Records
    // =============================================================
    echo "\n--- Test 3: Registration at Capacity Fails with Atomic Rollback ---\n";
    // Fill 2nd seat
    $stud2Email = "dev_test_cap2_s2_{$runId}@test.com";
    $add2Res = $studentService->addStudent([
        'name'          => 'Dev Test Student Two',
        'email'         => $stud2Email,
        'roll_no'       => "R2-{$runId}",
        'department_id' => $deptId,
        'technology_id' => $techCap2Id,
        'session_id'    => $sessionId,
        'class_name'    => '1st Year',
        'section'       => 'A',
        'shift'         => 'Morning',
        'gender'        => 'Female'
    ], [], 0, false, $adminEmail);

    assert(($add2Res['status'] ?? '') === 'success', "Filling capacity failed: " . ($add2Res['message'] ?? ''));
    $createdStudentIds[] = (int)$add2Res['student_id'];
    $user2Row = $conn->query("SELECT id FROM users WHERE email = '$stud2Email'")->fetch_assoc();
    if ($user2Row) $createdUserIds[] = (int)$user2Row['id'];

    $capInfoFull = $capacityService->getProgramCapacity($techCap2Id, $sessionId);
    assert($capInfoFull['occupancy'] === 2, "Expected occupancy = 2, got " . $capInfoFull['occupancy']);
    assert($capInfoFull['available_seats'] === 0, "Expected available_seats = 0");
    assert($capInfoFull['is_full'] === true, "Program should be full");

    // A full annual intake must not block upper-year movement. Roll back these temporary placements.
    $conn->begin_transaction();
    try {
        $capacityService->assertAndLockSeat($techCap2Id, $sessionId, targetClass: '2nd Year');
        $changeYear = $conn->prepare("UPDATE student_admissions SET academic_class_id=NULL, class_name=?
            WHERE institution_id=? AND academic_session_id=? AND technology_id=? AND student_id=?");
        $changeYear->execute(['2nd Year', $institutionId, $sessionId, $techCap2Id, $add2Res['student_id']]);
        $yearInfo = $capacityService->getProgramCapacity($techCap2Id, $sessionId);
        assert($yearInfo['year_enrollment'] === [1=>1, 2=>1, 3=>0]);
        assert($yearInfo['total_enrolled'] === 2 && $yearInfo['available_seats'] === 1);
        $changeYear->execute(['3rd Year', $institutionId, $sessionId, $techCap2Id, $add1Res['student_id']]);
        $rows = array_column($capacityService->getProgramSeatQuotas($sessionId), null, 'technology_id');
        assert($rows[$techCap2Id]['year_enrollment'] === [1=>0, 2=>1, 3=>1]);
        assert($rows[$techCap2Id]['allocated_seats'] === 0 && $rows[$techCap2Id]['available_seats'] === 2);
        $archive = DepartmentService::changeArchiveState($conn, $institutionId, $techCap2Id, false, true, $adminEmail);
        assert($archive['status'] === 'error', 'Upper-year enrollments must still protect the program from archiving');
        echo "[PASS] Annual intake, year totals and upper-year archive protection\n";
    } finally {
        $conn->rollback();
    }

    // Attempt to register 3rd student without override (MUST FAIL)
    $stud3Email = "dev_test_cap2_s3_BLOCKED_{$runId}@test.com";
    $stud3Roll = "R3-{$runId}";
    $add3Res = $studentService->addStudent([
        'name'          => 'Dev Test Student Three',
        'email'         => $stud3Email,
        'roll_no'       => $stud3Roll,
        'department_id' => $deptId,
        'technology_id' => $techCap2Id,
        'session_id'    => $sessionId,
        'class_name'    => '1st Year',
        'section'       => 'A',
        'shift'         => 'Morning',
        'gender'        => 'Male'
    ], [], 0, false, $adminEmail);

    assert(($add3Res['status'] ?? '') === 'error', "Expected registration at capacity to fail, got: " . json_encode($add3Res));
    assert(stripos($add3Res['message'] ?? '', 'seat capacity') !== false, "Expected error message to mention seat capacity: " . ($add3Res['message'] ?? ''));

    // Verify atomic rollback: zero partial records in users or students tables
    $orphanUser = $conn->query("SELECT id FROM users WHERE email = '$stud3Email'")->fetch_assoc();
    assert($orphanUser === null, "FATAL: Partial user record created despite capacity failure!");

    $orphanStudent = $conn->query("SELECT id FROM students WHERE email = '$stud3Email'")->fetch_assoc();
    assert($orphanStudent === null, "FATAL: Partial student record created despite capacity failure!");
    echo "[PASS] Registration at capacity strictly blocked and zero partial user/student records exist\n";

    // CSV imports must use the same quota guard as interactive registration.
    $csvRoll = "CSV-CAP-{$runId}";
    $csvPath = tempnam(sys_get_temp_dir(), 'seat-capacity-import-');
    $csvHandle = fopen($csvPath, 'w');
    fputcsv($csvHandle, ['Roll No', 'Name', 'Class', 'Section', 'Technology']);
    fputcsv($csvHandle, [$csvRoll, 'DEV_TEST CSV Capacity Bypass', '1st Year', 'A', "DEV_TEST_CAP2_{$runId}"]);
    fclose($csvHandle);
    $csvResult = $studentService->importCsv([
        'name' => 'students.csv',
        'type' => 'text/csv',
        'tmp_name' => $csvPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($csvPath),
    ], null, false, $adminEmail, [[
        'id' => $techCap2Id,
        'tech_name' => "DEV_TEST_CAP2_{$runId}",
    ]], []);
    @unlink($csvPath);
    assert((int)($csvResult['imported'] ?? 0) === 0, 'CSV import bypassed program seat capacity');
    assert(stripos(implode(' ', $csvResult['details'] ?? []), 'seat capacity') !== false, 'CSV import did not report the capacity rejection');
    assert($conn->query("SELECT id FROM students WHERE institution_id = {$institutionId} AND roll_no = '{$csvRoll}'")->fetch_assoc() === null, 'CSV capacity rejection created a student');
    echo "[PASS] CSV import cannot bypass program seat capacity\n";

    // =============================================================
    // Test 4: Approved Applications Reserve Seats
    // =============================================================
    echo "\n--- Test 4: Approved Applications Reserve Seats ---\n";
    $techReserveRes = DepartmentService::addTechnology($conn, $institutionId, $deptId, "DEV_TEST_RES_{$runId}", null, 'Reserve Tech', $adminEmail, 2);
    assert(($techReserveRes['status'] ?? '') === 'success' && !empty($techReserveRes['id']), "Failed to create reserve tech");
    $techReserveId = (int)$techReserveRes['id'];
    $createdTechIds[] = $techReserveId;

    // Create admission submission and approve it
    $subRef = "SUB_RES_{$runId}";
    $conn->query("INSERT INTO reg_submissions (session_id, reference_id, status, document_status, technology_id, created_at) VALUES ($sessionId, '$subRef', 'under_review', 'verified', $techReserveId, CURRENT_TIMESTAMP)");
    $subId1 = (int)$conn->insert_id;
    $createdSubIds[] = $subId1;

    $apprRes1 = $admissionsService->updateStatus($subId1, 'approved', null, $adminEmail, null, false);
    assert(($apprRes1['success'] ?? false) === true, "Failed to approve application: " . ($apprRes1['message'] ?? ''));

    // Check capacity: reserved count must be 1, available must be 1
    $capReserveCheck = $capacityService->getProgramCapacity($techReserveId, $sessionId);
    assert($capReserveCheck['reserved_count'] === 1, "Expected reserved_count = 1, got " . $capReserveCheck['reserved_count']);
    assert($capReserveCheck['enrolled_count'] === 0, "Expected enrolled_count = 0");
    assert($capReserveCheck['occupancy'] === 1, "Expected occupancy = 1");
    assert($capReserveCheck['available_seats'] === 1, "Expected available_seats = 1");

    // Add 1 direct student to consume the remaining open seat
    $studResEmail = "dev_test_res_direct1_{$runId}@test.com";
    $addDirRes = $studentService->addStudent([
        'name'          => 'Dev Test Direct Student Under Reservation',
        'email'         => $studResEmail,
        'roll_no'       => "R-RES-{$runId}",
        'department_id' => $deptId,
        'technology_id' => $techReserveId,
        'session_id'    => $sessionId,
        'class_name'    => '1st Year',
        'section'       => 'A',
        'shift'         => 'Morning',
        'gender'        => 'Male'
    ], [], 0, false, $adminEmail);

    assert(($addDirRes['status'] ?? '') === 'success', "Direct student addition failed: " . ($addDirRes['message'] ?? ''));
    $createdStudentIds[] = (int)$addDirRes['student_id'];
    $userResRow = $conn->query("SELECT id FROM users WHERE email = '$studResEmail'")->fetch_assoc();
    if ($userResRow) $createdUserIds[] = (int)$userResRow['id'];

    $capReserveFull = $capacityService->getProgramCapacity($techReserveId, $sessionId);
    assert($capReserveFull['enrolled_count'] === 1, "Expected enrolled = 1");
    assert($capReserveFull['reserved_count'] === 1, "Expected reserved = 1");
    assert($capReserveFull['occupancy'] === 2, "Expected total occupancy = 2");
    assert($capReserveFull['is_full'] === true, "Program should now be at full capacity due to reserved + enrolled");
    echo "[PASS] Approved applications successfully reserve seats against total capacity\n";

    $unused = DepartmentService::addTechnology($conn, $institutionId, $deptId, "DEV_TEST_UNUSED_{$runId}", null, '', $adminEmail);
    assert($unused['status'] === 'success');
    $removed = DepartmentService::deleteTechnology($conn, $institutionId, $unused['id'], $adminEmail);
    assert($removed['status'] === 'success', $removed['message']);
    assert(DepartmentService::changeArchiveState($conn, $institutionId, $techReserveId, false, true, $adminEmail)['status'] === 'error');
    $programName = "DEV_TEST_RES_{$runId}";
    $code = 'DEV_TEST_' . substr(md5($runId), 0, 8);
    $edit = DepartmentService::editTechnology($conn, $institutionId, $techReserveId, $programName, null, '', $adminEmail, 1);
    assert($edit['status'] === 'error' && str_contains($edit['message'], 'occupied'), 'Capacity must include reserved seats');
    $edit = DepartmentService::editTechnology($conn, $institutionId, $techReserveId, $programName, null, '', $adminEmail, 2, $code);
    assert($edit['status'] === 'success', 'Valid program code rejected');
    $duplicate = DepartmentService::editTechnology($conn, $institutionId, $techCap2Id, "DEV_TEST_CAP2_{$runId}", null, '', $adminEmail, 2, strtolower($code));
    assert($duplicate['status'] === 'error' && str_contains($duplicate['message'], 'conflicts'), 'Duplicate code accepted');
    $invalid = DepartmentService::editTechnology($conn, $institutionId, $techReserveId, $programName, -1, '', $adminEmail);
    assert($invalid['status'] === 'error' && str_contains($invalid['message'], 'coordinator'), 'Invalid coordinator accepted');
    assert(DepartmentService::deleteTechnology($conn, $institutionId, $techReserveId, $adminEmail)['status'] === 'error', 'Linked program removed');
    assert(DepartmentService::deleteDepartment($conn, $institutionId, $deptId, $adminEmail)['status'] === 'error', 'Linked group removed');
    echo "[PASS] Capacity reduction, program codes, leadership and linked record checks\n";

    // An approved reservation for another program must not unlock this full program.
    $foreignSubRef = "SUB_FOREIGN_RES_{$runId}";
    $conn->query("INSERT INTO reg_submissions (session_id, reference_id, status, document_status, technology_id, created_at) VALUES ($sessionId, '$foreignSubRef', 'approved', 'verified', $techCap2Id, CURRENT_TIMESTAMP)");
    $foreignSubId = (int)$conn->insert_id;
    $createdSubIds[] = $foreignSubId;
    $foreignReservationBlocked = false;
    try {
        $capacityService->assertAndLockSeat($techReserveId, $sessionId, $foreignSubId, false, null, $adminEmail);
    } catch (DomainException $e) {
        $foreignReservationBlocked = str_contains($e->getMessage(), 'seat capacity');
    }
    assert($foreignReservationBlocked, 'Approved application from another program bypassed the target program quota');
    echo "[PASS] Approved reservation cannot be reused across programs\n";

    // =============================================================
    // Test 5: Converting an Approved Application Does Not Double-Count
    // =============================================================
    echo "\n--- Test 5: Converting an Approved Application Does Not Double-Count ---\n";
    // At this point, techReserveId has: Enrolled = 1, Reserved = 1 (subId1), Capacity = 2 (Full).
    // Converting subId1 into an enrolled student must succeed without double-counting!
    $enrollData = [
        'submission_id' => $subId1,
        'full_name'     => 'DEV_TEST Converted Student',
        'roll_no'       => '',
        'session_id'    => $sessionId,
        'department_id' => $deptId,
        'technology_id' => $techReserveId,
        'class_name'    => '1st Year',
        'section'       => 'A',
        'gender'        => 'male',
        'email'         => "dev_test_conv_{$runId}@test.com"
    ];
    $convRes = $admissionsService->completeEnrollment($enrollData, $adminEmail, ['name' => 'ScholarAIMS Test', 'short_name' => 'SA']);
    assert(($convRes['success'] ?? false) === true, "completeEnrollment failed (double-counting bug?): " . ($convRes['message'] ?? ''));
    $createdStudentIds[] = (int)$convRes['student_id'];
    $createdUserIds[] = (int)$convRes['user_id'];

    // Verify occupancy after conversion: enrolled = 2, reserved = 0, occupancy = 2
    $capAfterConv = $capacityService->getProgramCapacity($techReserveId, $sessionId);
    assert($capAfterConv['enrolled_count'] === 2, "Expected enrolled_count = 2, got " . $capAfterConv['enrolled_count']);
    assert($capAfterConv['reserved_count'] === 0, "Expected reserved_count = 0, got " . $capAfterConv['reserved_count']);
    assert($capAfterConv['occupancy'] === 2, "Expected occupancy = 2");
    assert($capAfterConv['is_full'] === true, "Program should remain full at 2/2");
    echo "[PASS] Converting approved application into student does not double-count its reservation\n";

    // =============================================================
    // Test 6: Direct Add Student Cannot Bypass Quota
    // =============================================================
    echo "\n--- Test 6: Direct Add Student Cannot Bypass Quota ---\n";
    // techReserveId is currently 2/2 full. Direct Add Student without override must be rejected.
    $bypassEmail = "dev_test_bypass_{$runId}@test.com";
    $bypassRes = $studentService->addStudent([
        'name'          => 'Dev Test Bypass Attempt',
        'email'         => $bypassEmail,
        'roll_no'       => "R-BYP-{$runId}",
        'department_id' => $deptId,
        'technology_id' => $techReserveId,
        'session_id'    => $sessionId,
        'class_name'    => '1st Year',
        'section'       => 'A',
        'shift'         => 'Morning',
        'gender'        => 'Male'
    ], [], 0, false, $adminEmail);

    assert(($bypassRes['status'] ?? '') === 'error', "Direct Add Student bypassed program seat capacity!");
    assert(stripos($bypassRes['message'] ?? '', 'seat capacity') !== false, "Expected seat capacity error message");
    echo "[PASS] Direct Add Student strictly blocked when quota reached\n";

    // =============================================================
    // Test 7: Authorized Override Succeeds and is Audited
    // =============================================================
    echo "\n--- Test 7: Authorized Override Succeeds and is Audited ---\n";
    $overrideEmail = "dev_test_overridden_{$runId}@test.com";
    $overrideReason = "Special Academic Council approval ref #AC-{$runId}";

    // Execute direct Add Student with override as authorized admin
    $overrideRes = $studentService->addStudent([
        'name'                  => 'Dev Test Overridden Student',
        'email'                 => $overrideEmail,
        'roll_no'               => "R-OVR-{$runId}",
        'department_id'         => $deptId,
        'technology_id'         => $techReserveId,
        'session_id'            => $sessionId,
        'class_name'            => '1st Year',
        'section'               => 'A',
        'shift'                 => 'Morning',
        'gender'                => 'Male',
        'override_quota'        => 1,
        'override_quota_reason' => $overrideReason
    ], [], 0, false, $adminEmail);

    assert(($overrideRes['status'] ?? '') === 'success', "Authorized override failed: " . ($overrideRes['message'] ?? ''));
    $createdStudentIds[] = (int)$overrideRes['student_id'];
    $ovUserRow = $conn->query("SELECT id FROM users WHERE email = '$overrideEmail'")->fetch_assoc();
    if ($ovUserRow) $createdUserIds[] = (int)$ovUserRow['id'];

    // Verify audit log entry in admin_logs
    $auditStmt = $conn->prepare("
        SELECT id, action, details
        FROM admin_logs
        WHERE institution_id = ? AND action = 'PROGRAM_CAPACITY_OVERRIDE'
        ORDER BY id DESC
        LIMIT 1
    ");
    $auditStmt->bind_param("i", $institutionId);
    $auditStmt->execute();
    $auditRow = $auditStmt->get_result()->fetch_assoc();
    $auditStmt->close();

    assert($auditRow !== null, "Audit log entry for PROGRAM_CAPACITY_OVERRIDE was not found!");
    $auditDetails = (string)$auditRow['details'];
    assert(strpos($auditDetails, (string)$techReserveId) !== false, "Audit log missing technology ID");
    assert(strpos($auditDetails, (string)$sessionId) !== false, "Audit log missing session ID");
    assert(strpos($auditDetails, $overrideReason) !== false, "Audit log missing override reason");
    assert(strpos($auditDetails, $adminEmail) !== false, "Audit log missing operator email");
    assert(strpos($auditDetails, "Seat Capacity: 2") !== false, "Audit log missing seat capacity");
    echo "[PASS] Authorized override succeeded and wrote complete audit log entry\n";

    // =============================================================
    // Test 8: Unauthorized Override Fails
    // =============================================================
    echo "\n--- Test 8: Unauthorized Override Fails ---\n";
    // Attempt override with staff credentials / non-admin user context
    $unauthEmail = "dev_test_unauth_over_{$runId}@test.com";
    $unauthRes = $studentService->addStudent([
        'name'                  => 'Dev Test Unauthorized Override Student',
        'email'                 => $unauthEmail,
        'roll_no'               => "R-UNA-{$runId}",
        'department_id'         => $deptId,
        'technology_id'         => $techReserveId,
        'session_id'            => $sessionId,
        'class_name'            => '1st Year',
        'section'               => 'A',
        'shift'                 => 'Morning',
        'gender'                => 'Male',
        'override_quota'        => 1,
        'override_quota_reason' => 'Unauthorized bypass attempt'
    ], [], 0, false, $staffEmail);

    assert(($unauthRes['status'] ?? '') === 'error', "Unauthorized user was able to override seat capacity!");
    assert(stripos($unauthRes['message'] ?? '', 'authority') !== false || stripos($unauthRes['message'] ?? '', 'Denied') !== false || stripos($unauthRes['message'] ?? '', 'capacity') !== false, "Expected permission/access denied error: " . ($unauthRes['message'] ?? ''));

    // Verify zero records created
    $unauthStudent = $conn->query("SELECT id FROM students WHERE email = '$unauthEmail'")->fetch_assoc();
    assert($unauthStudent === null, "Student record created for unauthorized override attempt!");
    echo "[PASS] Unauthorized override strictly denied and blocked\n";

    $forgedContextEmail = "dev_test_forged_context_{$runId}@test.com";
    $forgedContextRes = $studentService->addStudent([
        'name'                  => 'Dev Test Forged Context Student',
        'email'                 => $forgedContextEmail,
        'roll_no'               => "R-FORGE-{$runId}",
        'department_id'         => $deptId,
        'technology_id'         => $techReserveId,
        'session_id'            => $sessionId,
        'class_name'            => '1st Year',
        'section'               => 'A',
        'shift'                 => 'Morning',
        'gender'                => 'Male',
        'override_quota'        => 1,
        'override_quota_reason' => 'Forged request context',
        'user_context'          => ['role' => 'admin', 'permissions' => ['all']],
    ], [], 0, false, $staffEmail);
    assert(($forgedContextRes['status'] ?? '') === 'error', 'Request-supplied user_context bypassed override authorization');
    assert($conn->query("SELECT id FROM students WHERE institution_id = {$institutionId} AND email = '{$forgedContextEmail}'")->fetch_assoc() === null, 'Forged context created a student');
    echo "[PASS] Request-supplied authorization context is ignored\n";

    // =============================================================
    // Test 9: Cross-Tenant Program & Session Attempts Fail Closed
    // =============================================================
    echo "\n--- Test 9: Cross-Tenant Program & Session Attempts Fail Closed ---\n";
    // Create Institution 2 and its foreign department, technology, session
    $inst2Code = "TENANT2_{$runId}";
    $conn->query("INSERT INTO institutions (institution_name, email, approval_status) VALUES ('$inst2Code', 'tenant2_{$runId}@test.com', 'approved')");
    $createdInst2Id = (int)$conn->insert_id;
    assert($createdInst2Id > 0, "Failed to create second institution");

    $conn->query("INSERT INTO academic_sessions (institution_id, name, start_date, end_date, is_active) VALUES ($createdInst2Id, 'TENANT2_SESS_{$runId}', '2026-01-01', '2026-12-31', 1)");
    $createdInst2SessId = (int)$conn->insert_id;

    $conn->query("INSERT INTO departments (institution_id, name) VALUES ($createdInst2Id, 'TENANT2_DEPT_{$runId}')");
    $createdInst2DeptId = (int)$conn->insert_id;

    $conn->query("INSERT INTO technologies (dept_id, name, seat_capacity) VALUES ($createdInst2DeptId, 'TENANT2_TECH_{$runId}', 5)");
    $createdInst2TechId = (int)$conn->insert_id;

    // Institution 1 trying to query or register into Institution 2's program must fail
    $crossFailed = false;
    try {
        $capacityService->getProgramCapacity($createdInst2TechId, $sessionId);
    } catch (DomainException $e) {
        $crossFailed = true;
    }
    assert($crossFailed === true, "Cross-tenant technology query did not fail closed!");

    // Institution 1 trying to register into its own technology with Institution 2's session must fail
    $crossSessFailed = false;
    try {
        $capacityService->getProgramCapacity($techReserveId, $createdInst2SessId);
    } catch (DomainException $e) {
        $crossSessFailed = true;
    }
    assert($crossSessFailed === true, "Cross-tenant session query did not fail closed!");
    echo "[PASS] Cross-tenant program and session queries fail closed\n";

    // =============================================================
    // Test 10: Concurrent Attempts Cannot Exceed Capacity
    // =============================================================
    echo "\n--- Test 10: Concurrent Attempts Cannot Exceed Capacity (Row Locking) ---\n";
    // Create single-capacity program
    $techConcRes = DepartmentService::addTechnology($conn, $institutionId, $deptId, "DEV_TEST_CONC_{$runId}", null, 'Conc Tech', $adminEmail, 1);
    assert(($techConcRes['status'] ?? '') === 'success' && !empty($techConcRes['id']), "Failed to create conc tech");
    $techConcId = (int)$techConcRes['id'];
    $createdTechIds[] = $techConcId;

    // Create 2 separate database connections to simulate concurrent staff/applicants
    $conn2 = new mysqli($servername, $username, $password, $dbname);
    assert(!$conn2->connect_error, "Failed to connect client 2: " . $conn2->connect_error);
    $conn2->query("SET SESSION innodb_lock_wait_timeout = 1");

    // Client 1 begins transaction and acquires exclusive FOR UPDATE lock on the program
    $conn->begin_transaction();
    $capSvc1 = new ProgramCapacityService($conn, $institutionId, $sessionId);
    $lockInfo = $capSvc1->assertAndLockSeat($techConcId, $sessionId, null, false, '', $adminEmail);
    assert($lockInfo['occupancy'] === 0, "Expected initial occupancy = 0");

    // Client 2 attempts to register while Client 1 holds lock (must be blocked by lock wait timeout)
    $capSvc2 = new ProgramCapacityService($conn2, $institutionId, $sessionId);
    $conn2Blocked = false;
    try {
        $capSvc2->assertAndLockSeat($techConcId, $sessionId, null, false, '', $adminEmail);
    } catch (DomainException $e) {
        if (stripos($e->getMessage(), 'Lock wait') !== false || stripos($e->getMessage(), 'timeout') !== false) {
            $conn2Blocked = true;
        }
    }
    assert($conn2Blocked === true, "Connection 2 was not blocked by connection 1's FOR UPDATE row lock!");

    // Connection 1 inserts the student taking seat 1/1 and commits
    $concStudEmail = "dev_test_conc1_{$runId}@test.com";
    $addConcRes = $studentService->addStudent([
        'name'          => 'Dev Test Concurrent Student One',
        'email'         => $concStudEmail,
        'roll_no'       => "R-CONC-{$runId}",
        'department_id' => $deptId,
        'technology_id' => $techConcId,
        'session_id'    => $sessionId,
        'class_name'    => '1st Year',
        'section'       => 'A',
        'shift'         => 'Morning',
        'gender'        => 'Male'
    ], [], 0, false, $adminEmail);
    $conn->commit();

    assert(($addConcRes['status'] ?? '') === 'success', "Connection 1 student creation failed: " . ($addConcRes['message'] ?? ''));
    $createdStudentIds[] = (int)$addConcRes['student_id'];
    $concUserRow = $conn->query("SELECT id FROM users WHERE email = '$concStudEmail'")->fetch_assoc();
    if ($concUserRow) $createdUserIds[] = (int)$concUserRow['id'];

    // Now Connection 2 attempts: lock is available, but program is evaluated as full (1/1)
    $conn2OverCapacity = false;
    try {
        $capSvc2->assertAndLockSeat($techConcId, $sessionId, null, false, '', $adminEmail);
    } catch (DomainException $e) {
        if (stripos($e->getMessage(), 'seat capacity') !== false) {
            $conn2OverCapacity = true;
        }
    }
    $conn2->close();
    assert($conn2OverCapacity === true, "Connection 2 was not rejected by seat capacity after connection 1 committed!");
    echo "[PASS] FOR UPDATE row locking serializes concurrent registrations and prevents oversubscription\n";

    // =============================================================
    // Test 11: Editing a Program Preserves and Updates Capacity Correctly
    // =============================================================
    echo "\n--- Test 11: Program Edit Preserves and Updates Capacity Correctly ---\n";
    // 11a: Set capacity to 50 explicitly
    $editRes1 = DepartmentService::editTechnology($conn, $institutionId, $techConcId, "DEV_TEST_CONC_{$runId}", null, 'Updated desc', $adminEmail, 50);
    assert(($editRes1['status'] ?? '') === 'success', "editTechnology failed: " . ($editRes1['message'] ?? ''));

    $techCheck1 = $conn->query("SELECT seat_capacity FROM technologies WHERE id = $techConcId")->fetch_assoc();
    assert((int)$techCheck1['seat_capacity'] === 50, "Expected seat_capacity = 50, got " . $techCheck1['seat_capacity']);

    // 11b: Call editTechnology with seat_capacity = null (omitted in POST). Must NOT reset to 0!
    $editResNull = DepartmentService::editTechnology($conn, $institutionId, $techConcId, "DEV_TEST_CONC_{$runId}_EDITED", null, 'Updated desc without cap', $adminEmail, null);
    assert(($editResNull['status'] ?? '') === 'success', "editTechnology with null capacity failed: " . ($editResNull['message'] ?? ''));

    $techCheckPreserved = $conn->query("SELECT seat_capacity FROM technologies WHERE id = $techConcId")->fetch_assoc();
    assert((int)$techCheckPreserved['seat_capacity'] === 50, "CRITICAL: Omitted seat_capacity reset existing capacity to " . $techCheckPreserved['seat_capacity']);

    // 11c: Set capacity to 0 explicitly (unlimited)
    $editRes0 = DepartmentService::editTechnology($conn, $institutionId, $techConcId, "DEV_TEST_CONC_{$runId}_UNLIMITED", null, 'Unlimited now', $adminEmail, 0);
    assert(($editRes0['status'] ?? '') === 'success', "editTechnology with 0 capacity failed: " . ($editRes0['message'] ?? ''));

    $techCheck0 = $conn->query("SELECT seat_capacity FROM technologies WHERE id = $techConcId")->fetch_assoc();
    assert((int)$techCheck0['seat_capacity'] === 0, "Expected seat_capacity = 0, got " . $techCheck0['seat_capacity']);
    echo "[PASS] Program edit correctly updates, preserves on omitted value, and updates to unlimited\n";

    echo "\n>>> ALL 11 SEAT CAPACITY & OVERRIDE TESTS PASSED (11/11) <<<\n";

} catch (Throwable $e) {
    $failed = true;
    echo "\n[FAIL] Exception: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
} finally {
    echo "\nCleaning up test artifacts...\n";
    if (!empty($createdStudentIds)) {
        $sIdList = implode(',', $createdStudentIds);
        $conn->query("DELETE FROM student_attendance WHERE student_id IN ($sIdList)");
        $conn->query("DELETE FROM student_fee_discounts WHERE student_id IN ($sIdList)");
        $conn->query("DELETE FROM student_fee_packages WHERE student_id IN ($sIdList)");
        $conn->query("DELETE FROM students WHERE id IN ($sIdList)");
    }
    if (!empty($createdUserIds)) {
        $uIdList = implode(',', $createdUserIds);
        $conn->query("DELETE FROM users WHERE id IN ($uIdList)");
    }
    if (!empty($createdSubIds)) {
        $subIdList = implode(',', $createdSubIds);
        $conn->query("DELETE FROM reg_submission_data WHERE submission_id IN ($subIdList)");
        $conn->query("DELETE FROM reg_submissions WHERE id IN ($subIdList)");
    }
    if (!empty($createdTechIds)) {
        $tIdList = implode(',', $createdTechIds);
        $conn->query("DELETE FROM technologies WHERE id IN ($tIdList)");
    }
    if (!empty($createdDeptIds)) {
        $dIdList = implode(',', $createdDeptIds);
        $conn->query("DELETE FROM departments WHERE id IN ($dIdList)");
    }
    if (!empty($createdSessionIds)) {
        $sessIdList = implode(',', $createdSessionIds);
        $conn->query("DELETE FROM academic_sessions WHERE id IN ($sessIdList)");
    }
    if ($createdInst2TechId > 0) $conn->query("DELETE FROM technologies WHERE id = $createdInst2TechId");
    if ($createdInst2DeptId > 0) $conn->query("DELETE FROM departments WHERE id = $createdInst2DeptId");
    if ($createdInst2SessId > 0) $conn->query("DELETE FROM academic_sessions WHERE id = $createdInst2SessId");
    if ($createdInst2Id > 0) $conn->query("DELETE FROM institutions WHERE id = $createdInst2Id");

    // Clean audit logs generated by tests
    $conn->query("DELETE FROM admin_logs WHERE institution_id = $institutionId AND details LIKE '%{$runId}%'");

    echo "Teardown complete.\n";
}

if (!empty($failed)) exit(1);
