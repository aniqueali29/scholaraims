<?php
/**
 * test_department_staff_and_attendance_aggregates.php
 *
 * Phase 8.1 Integration Test Suite:
 * - Department Staff Roster & Workload Resolution
 * - Department Attendance Aggregates Math & Per-Technology Breakdown
 * - Multi-Tenant Boundary Isolation (Fail-Closed)
 * - Empty Department Edge Cases
 */

declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/DepartmentService.php';

echo "=== Running Phase 8.1 Department Staff Roster & Attendance Aggregates Suite ===" . PHP_EOL;

function failTest(string $msg): void {
    echo "  [FAIL] " . $msg . PHP_EOL;
    exit(1);
}

function passTest(string $msg): void {
    echo "  [PASS] " . $msg . PHP_EOL;
}

// -----------------------------------------------------------------------------
// Teardown Helper
// -----------------------------------------------------------------------------
function cleanTestEntities(mysqli $conn, string $prefix): void {
    // Delete attendance records
    $conn->query("DELETE a FROM attendance a JOIN institutions i ON a.institution_id = i.id WHERE i.institution_name LIKE '{$prefix}%'");
    // Delete timetables
    $conn->query("DELETE tt FROM timetables tt JOIN institutions i ON tt.institution_id = i.id WHERE i.institution_name LIKE '{$prefix}%'");
    // Delete subjects
    $conn->query("DELETE s FROM subjects s JOIN institutions i ON s.institution_id = i.id WHERE i.institution_name LIKE '{$prefix}%'");
    // Delete students
    $conn->query("DELETE s FROM students s JOIN institutions i ON s.institution_id = i.id WHERE i.institution_name LIKE '{$prefix}%'");
    // Delete user_technologies
    $conn->query("DELETE ut FROM user_technologies ut JOIN users u ON ut.user_id = u.id JOIN institutions i ON u.institution_id = i.id WHERE i.institution_name LIKE '{$prefix}%'");
    // Delete technologies
    $conn->query("DELETE t FROM technologies t JOIN departments d ON t.dept_id = d.id JOIN institutions i ON d.institution_id = i.id WHERE i.institution_name LIKE '{$prefix}%'");
    // Delete departments
    $conn->query("DELETE d FROM departments d JOIN institutions i ON d.institution_id = i.id WHERE i.institution_name LIKE '{$prefix}%'");
    // Delete users
    $conn->query("DELETE u FROM users u JOIN institutions i ON u.institution_id = i.id WHERE i.institution_name LIKE '{$prefix}%'");
    foreach (['academic_class_sections', 'academic_classes'] as $table) {
        $conn->prepare("DELETE c FROM $table c JOIN institutions i ON c.institution_id=i.id WHERE i.institution_name LIKE ?")->execute([$prefix.'%']);
    }
    // Delete sessions
    $conn->query("DELETE s FROM academic_sessions s JOIN institutions i ON s.institution_id = i.id WHERE i.institution_name LIKE '{$prefix}%'");
    // Delete institutions
    $conn->query("DELETE FROM institutions WHERE institution_name LIKE '{$prefix}%'");
}

$prefix = 'DEV_TEST_ROSTER_';
cleanTestEntities($conn, $prefix);

try {
    // -------------------------------------------------------------------------
    // Setup Primary Test Tenant (Institution A)
    // -------------------------------------------------------------------------
    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, currency_symbol)
                  VALUES ('{$prefix}Inst_A', '{$prefix}inst_a@test.com', 'approved', 'Rs.')");
    $instAId = (int)$conn->insert_id;

    $conn->query("INSERT INTO academic_sessions (institution_id, name, session_name, is_active, start_date, end_date)
                  VALUES ($instAId, '{$prefix}Session_2026', '{$prefix}Session_2026', 1, '2026-01-01', '2026-12-31')");
    $sessAId = (int)$conn->insert_id;
    $conn->query("UPDATE institutions SET active_session_id = $sessAId WHERE id = $instAId");

    // Seed HOD user
    $conn->query("INSERT INTO users (institution_id, name, email, password, role, designation, blocked)
                  VALUES ($instAId, '{$prefix}Dr. Alan Turing', '{$prefix}hod@test.com', 'dummy_hash', 'hod', 'Head of Department', 0)");
    $hodId = (int)$conn->insert_id;

    // Seed Department
    $conn->query("INSERT INTO departments (institution_id, name, hod_id, description)
                  VALUES ($instAId, '{$prefix}Computer Science', $hodId, 'Department of CS & SE')");
    $deptId = (int)$conn->insert_id;

    // Seed 2 Technologies / Programs
    $conn->query("INSERT INTO technologies (dept_id, name, description, seat_capacity)
                  VALUES ($deptId, '{$prefix}BSCS', 'BS Computer Science', 50)");
    $techBscsId = (int)$conn->insert_id;

    $conn->query("INSERT INTO technologies (dept_id, name, description, seat_capacity)
                  VALUES ($deptId, '{$prefix}BSSE', 'BS Software Engineering', 40)");
    $techBsseId = (int)$conn->insert_id;

    // Seed Teacher 1 (assigned to BSCS via user_technologies)
    $conn->query("INSERT INTO users (institution_id, name, email, password, role, designation, blocked, phone)
                  VALUES ($instAId, '{$prefix}Ada Lovelace', '{$prefix}ada@test.com', 'dummy_hash', 'teacher', 'Assistant Professor', 0, '03001234567')");
    $teacher1Id = (int)$conn->insert_id;
    $conn->query("INSERT INTO user_technologies (user_id, technology_id) VALUES ($teacher1Id, $techBscsId)");

    // Seed Teacher 2 (assigned directly to department via department_id)
    $conn->query("INSERT INTO users (institution_id, name, email, password, role, designation, blocked, department_id, phone)
                  VALUES ($instAId, '{$prefix}Grace Hopper', '{$prefix}grace@test.com', 'dummy_hash', 'teacher', 'Senior Lecturer', 0, $deptId, '03007654321')");
    $teacher2Id = (int)$conn->insert_id;
    $conn->query("INSERT INTO user_technologies (user_id, technology_id) VALUES ($teacher2Id, $techBsseId)");

    $newClass = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $newSection = $conn->prepare('INSERT INTO academic_class_sections (institution_id, class_name, section) VALUES (?, ?, ?)');
    foreach (['Class_A' => ['A','B'], 'Class_B' => ['A']] as $class => $sections) {
        $newClass->execute([$instAId, $prefix.$class]);
        foreach ($sections as $section) $newSection->execute([$instAId, $prefix.$class, $section]);
    }

    // Assign Subjects:
    // Teacher 1: 2 active subjects in BSCS
    $conn->query("INSERT INTO subjects (institution_id, subject_name, class_name, section, technology_id, teacher_id, is_archived)
                  VALUES ($instAId, '{$prefix}Algorithms', '{$prefix}Class_A', 'A', $techBscsId, $teacher1Id, 0)");
    $algorithmsSubjectId = (int)$conn->insert_id;
    $conn->query("INSERT INTO subjects (institution_id, subject_name, class_name, section, technology_id, teacher_id, is_archived)
                  VALUES ($instAId, '{$prefix}Data Structures', '{$prefix}Class_A', 'B', $techBscsId, $teacher1Id, 0)");
    $dataStructuresSubjectId = (int)$conn->insert_id;

    // Teacher 2: 1 active subject in BSSE
    $conn->query("INSERT INTO subjects (institution_id, subject_name, class_name, section, technology_id, teacher_id, is_archived)
                  VALUES ($instAId, '{$prefix}Compilers', '{$prefix}Class_B', 'A', $techBsseId, $teacher2Id, 0)");
    $compilersSubjectId = (int)$conn->insert_id;

    // Assign Timetable Slots:
    // Teacher 1: 3 periods
    $conn->query("INSERT INTO timetables (institution_id, class_name, section, subject_id, technology_id, staff_id, day_of_week, start_time, end_time, session_id, is_break)
                  VALUES ($instAId, '{$prefix}Class_A', 'A', $algorithmsSubjectId, $techBscsId, $teacher1Id, 'Monday', '09:00:00', '10:00:00', $sessAId, 0)");
    $conn->query("INSERT INTO timetables (institution_id, class_name, section, subject_id, technology_id, staff_id, day_of_week, start_time, end_time, session_id, is_break)
                  VALUES ($instAId, '{$prefix}Class_A', 'A', $algorithmsSubjectId, $techBscsId, $teacher1Id, 'Tuesday', '09:00:00', '10:00:00', $sessAId, 0)");
    $conn->query("INSERT INTO timetables (institution_id, class_name, section, subject_id, technology_id, staff_id, day_of_week, start_time, end_time, session_id, is_break)
                  VALUES ($instAId, '{$prefix}Class_A', 'B', $dataStructuresSubjectId, $techBscsId, $teacher1Id, 'Wednesday', '10:00:00', '11:00:00', $sessAId, 0)");

    // Teacher 2: 2 periods
    $conn->query("INSERT INTO timetables (institution_id, class_name, section, subject_id, technology_id, staff_id, day_of_week, start_time, end_time, session_id, is_break)
                  VALUES ($instAId, '{$prefix}Class_B', 'A', $compilersSubjectId, $techBsseId, $teacher2Id, 'Thursday', '11:00:00', '12:00:00', $sessAId, 0)");
    $conn->query("INSERT INTO timetables (institution_id, class_name, section, subject_id, technology_id, staff_id, day_of_week, start_time, end_time, session_id, is_break)
                  VALUES ($instAId, '{$prefix}Class_B', 'A', $compilersSubjectId, $techBsseId, $teacher2Id, 'Friday', '11:00:00', '12:00:00', $sessAId, 0)");

    // -------------------------------------------------------------------------
    // Case 1: Department Staff Roster Resolution
    // -------------------------------------------------------------------------
    echo "--- Case 1: Department Staff Roster Resolution ---" . PHP_EOL;

    $roster = DepartmentService::getDepartmentStaffRoster($conn, $instAId, $deptId);
    if (count($roster) !== 3) {
        failTest("Expected exactly 3 faculty members in roster (HOD, Teacher 1, Teacher 2), found " . count($roster));
    }

    // Verify HOD is first
    if ((int)$roster[0]['id'] !== $hodId) {
        failTest("Expected HOD to be ordered first in roster, found id " . $roster[0]['id']);
    }

    // Map roster by id
    $rosterById = [];
    foreach ($roster as $r) {
        $rosterById[(int)$r['id']] = $r;
    }

    // Verify Teacher 1 metrics
    $t1 = $rosterById[$teacher1Id] ?? null;
    if (!$t1) {
        failTest("Teacher 1 not found in department staff roster");
    }
    if ((int)$t1['subjects_count'] !== 2) {
        failTest("Teacher 1 expected 2 subjects, found " . $t1['subjects_count']);
    }
    if ((int)$t1['weekly_periods'] !== 3) {
        failTest("Teacher 1 expected 3 weekly periods, found " . $t1['weekly_periods']);
    }
    if (strpos($t1['assigned_programs'], "{$prefix}BSCS") === false) {
        failTest("Teacher 1 assigned_programs missing BSCS: " . $t1['assigned_programs']);
    }

    // Verify Teacher 2 metrics
    $t2 = $rosterById[$teacher2Id] ?? null;
    if (!$t2) {
        failTest("Teacher 2 not found in department staff roster");
    }
    if ((int)$t2['subjects_count'] !== 1) {
        failTest("Teacher 2 expected 1 subject, found " . $t2['subjects_count']);
    }
    if ((int)$t2['weekly_periods'] !== 2) {
        failTest("Teacher 2 expected 2 weekly periods, found " . $t2['weekly_periods']);
    }

    passTest("Staff roster correctly resolved 3 faculty members with workloads (Teacher 1: 2 subjects/3 periods, Teacher 2: 1 subject/2 periods)");

    // -------------------------------------------------------------------------
    // Case 2: Department Attendance Aggregates Math
    // -------------------------------------------------------------------------
    echo "--- Case 2: Department Attendance Aggregation Math ---" . PHP_EOL;

    // Seed 2 students in BSCS (short roll numbers to fit VARCHAR(20))
    $conn->query("INSERT INTO students (institution_id, name, roll_no, class_name, section, technology_id, session_id, status)
                  VALUES ($instAId, '{$prefix}Student_1', 'R01', '{$prefix}Class_A', 'A', $techBscsId, $sessAId, 'active')");
    $stud1Id = (int)$conn->insert_id;

    $conn->query("INSERT INTO students (institution_id, name, roll_no, class_name, section, technology_id, session_id, status)
                  VALUES ($instAId, '{$prefix}Student_2', 'R02', '{$prefix}Class_A', 'B', $techBscsId, $sessAId, 'active')");
    $stud2Id = (int)$conn->insert_id;

    // Seed 2 students in BSSE
    $conn->query("INSERT INTO students (institution_id, name, roll_no, class_name, section, technology_id, session_id, status)
                  VALUES ($instAId, '{$prefix}Student_3', 'R03', '{$prefix}Class_B', 'A', $techBsseId, $sessAId, 'active')");
    $stud3Id = (int)$conn->insert_id;

    $conn->query("INSERT INTO students (institution_id, name, roll_no, class_name, section, technology_id, session_id, status)
                  VALUES ($instAId, '{$prefix}Student_4', 'R04', '{$prefix}Class_B', 'A', $techBsseId, $sessAId, 'active')");
    $stud4Id = (int)$conn->insert_id;

    // Attendance for BSCS: 10 records (8 present, 1 late, 1 absent) -> 9/10 = 90.0%
    for ($i = 1; $i <= 8; $i++) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $conn->query("INSERT INTO attendance (institution_id, student_id, class_name, section, date, status, session_id)
                      VALUES ($instAId, $stud1Id, '{$prefix}Class_A', 'A', '$d', 'present', $sessAId)");
    }
    $dLate = date('Y-m-d', strtotime("-9 days"));
    $dAbsent = date('Y-m-d', strtotime("-10 days"));
    $conn->query("INSERT INTO attendance (institution_id, student_id, class_name, section, date, status, session_id)
                  VALUES ($instAId, $stud2Id, '{$prefix}Class_A', 'B', '$dLate', 'late', $sessAId)");
    $conn->query("INSERT INTO attendance (institution_id, student_id, class_name, section, date, status, session_id)
                  VALUES ($instAId, $stud2Id, '{$prefix}Class_A', 'B', '$dAbsent', 'absent', $sessAId)");

    // Attendance for BSSE: 10 records (7 present, 0 late, 3 absent) -> 7/10 = 70.0%
    for ($i = 1; $i <= 7; $i++) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $conn->query("INSERT INTO attendance (institution_id, student_id, class_name, section, date, status, session_id)
                      VALUES ($instAId, $stud3Id, '{$prefix}Class_B', 'A', '$d', 'present', $sessAId)");
    }
    for ($i = 1; $i <= 3; $i++) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $conn->query("INSERT INTO attendance (institution_id, student_id, class_name, section, date, status, session_id)
                      VALUES ($instAId, $stud4Id, '{$prefix}Class_B', 'A', '$d', 'absent', $sessAId)");
    }

    $attAgg = DepartmentService::getDepartmentAttendanceAggregates($conn, $instAId, $deptId, $sessAId);

    if ($attAgg['total_records'] !== 20) {
        failTest("Expected total_records 20, found " . $attAgg['total_records']);
    }
    if ($attAgg['present_records'] !== 15) {
        failTest("Expected present_records 15, found " . $attAgg['present_records']);
    }
    if ($attAgg['late_records'] !== 1) {
        failTest("Expected late_records 1, found " . $attAgg['late_records']);
    }
    if ($attAgg['absent_records'] !== 4) {
        failTest("Expected absent_records 4, found " . $attAgg['absent_records']);
    }
    // Overall rate: (15 present + 1 late) / 20 = 16/20 = 80.0%
    if (abs($attAgg['overall_rate'] - 80.0) > 0.01) {
        failTest("Expected overall_rate 80.0%, found " . $attAgg['overall_rate']);
    }
    if ($attAgg['total_students'] !== 4) {
        failTest("Expected total_students 4, found " . $attAgg['total_students']);
    }

    // Check per-program breakdown
    $progMap = [];
    foreach ($attAgg['programs'] as $p) {
        $progMap[$p['tech_name']] = $p;
    }
    $pBscs = $progMap["{$prefix}BSCS"] ?? null;
    $pBsse = $progMap["{$prefix}BSSE"] ?? null;

    if (!$pBscs || abs($pBscs['attendance_rate'] - 90.0) > 0.01) {
        failTest("BSCS expected 90.0% attendance rate, found " . json_encode($pBscs));
    }
    if (!$pBsse || abs($pBsse['attendance_rate'] - 70.0) > 0.01) {
        failTest("BSSE expected 70.0% attendance rate, found " . json_encode($pBsse));
    }

    passTest("Department attendance math verified: overall 80.0% (16/20), BSCS 90.0%, BSSE 70.0%");

    // -------------------------------------------------------------------------
    // Case 3: Overview getDepartmentsData Integration
    // -------------------------------------------------------------------------
    echo "--- Case 3: getDepartmentsData Overview Verification ---" . PHP_EOL;

    // Assigned inactive staff must not inflate department or program card counts.
    $conn->query("INSERT INTO users (institution_id, name, email, password, role, designation, staff_status, blocked, department_id)
                  VALUES ($instAId, '{$prefix}Inactive Teacher', '{$prefix}inactive@test.com', 'dummy_hash', 'teacher', 'Former Lecturer', 'inactive', 0, $deptId)");
    $inactiveTeacherId = (int)$conn->insert_id;
    $conn->query("INSERT INTO user_technologies (user_id, technology_id) VALUES ($inactiveTeacherId, $techBscsId)");

    $activeRoster = DepartmentService::getDepartmentStaffRoster($conn, $instAId, $deptId);
    if (in_array($inactiveTeacherId, array_map('intval', array_column($activeRoster, 'id')), true)) {
        failTest("Inactive staff member was included in the faculty roster");
    }

    $overview = DepartmentService::getDepartmentsData($conn, $instAId, ['active_session_id' => $sessAId]);
    $foundDept = null;
    foreach ($overview['departments'] as $d) {
        if ((int)$d['id'] === $deptId) {
            $foundDept = $d;
            break;
        }
    }
    if (!$foundDept) {
        failTest("Department not returned in getDepartmentsData");
    }
    if ($foundDept['faculty_count'] !== 3) {
        failTest("Department card expected faculty_count 3, found " . $foundDept['faculty_count']);
    }
    if (abs($foundDept['attendance_rate'] - 80.0) > 0.01) {
        failTest("Department card expected attendance_rate 80.0, found " . $foundDept['attendance_rate']);
    }
    if (abs($overview['dept_attendance_avg'] - 80.0) > 0.01) {
        failTest("Overview expected dept_attendance_avg 80.0, found " . $overview['dept_attendance_avg']);
    }

    $bscsTech = null;
    foreach ($foundDept['technologies'] as $tech) {
        if ((int)$tech['id'] === $techBscsId) {
            $bscsTech = $tech;
            break;
        }
    }
    if (!$bscsTech || !isset($bscsTech['staff_count']) || (int)$bscsTech['staff_count'] !== 1) {
        failTest("Expected BSCS technology staff_count 1, found: " . json_encode($bscsTech));
    }

    passTest("getDepartmentsData counts active faculty only and preserves attendance_rate (80.0%)");

    // -------------------------------------------------------------------------
    // Case 4: Multi-Tenant Boundary Protection (Fail-Closed)
    // -------------------------------------------------------------------------
    echo "--- Case 4: Multi-Tenant Boundary Protection ---" . PHP_EOL;

    $conn->query("INSERT INTO institutions (institution_name, email, approval_status)
                  VALUES ('{$prefix}Inst_B', '{$prefix}inst_b@test.com', 'approved')");
    $instBId = (int)$conn->insert_id;

    // Tenant B attempts to read Tenant A's department roster
    $foreignRoster = DepartmentService::getDepartmentStaffRoster($conn, $instBId, $deptId);
    if (!empty($foreignRoster)) {
        failTest("Tenant B successfully read Tenant A's department roster! Leak detected: " . json_encode($foreignRoster));
    }

    // Seed user in Tenant B with department_id set to Tenant A's department
    $conn->query("INSERT INTO users (institution_id, name, email, password, role, designation, blocked, department_id)
                  VALUES ($instBId, '{$prefix}Tenant B Teacher', '{$prefix}b_teacher@test.com', 'dummy_hash', 'teacher', 'Lecturer', 0, $deptId)");

    // Querying with Tenant B context and Tenant A's deptId must still return [] because Inst B does not own deptId!
    $staleRoster = DepartmentService::getDepartmentStaffRoster($conn, $instBId, $deptId);
    if (!empty($staleRoster)) {
        failTest("Tenant B returned user with foreign department_id! Guard failed: " . json_encode($staleRoster));
    }

    // Tenant B attempts to aggregate Tenant A's attendance
    $foreignAtt = DepartmentService::getDepartmentAttendanceAggregates($conn, $instBId, $deptId);
    if ($foreignAtt['total_records'] !== 0 || $foreignAtt['overall_rate'] !== 0.0) {
        failTest("Tenant B successfully aggregated Tenant A's department attendance! Leak detected: " . json_encode($foreignAtt));
    }

    passTest("Multi-tenant isolation verified: foreign institution queries fail closed with empty/zero returns");

    // -------------------------------------------------------------------------
    // Case 5: Empty Department Edge Case
    // -------------------------------------------------------------------------
    echo "--- Case 5: Empty Department Edge Case ---" . PHP_EOL;

    $conn->query("INSERT INTO departments (institution_id, name, description)
                  VALUES ($instAId, '{$prefix}Empty_Dept', 'No programs yet')");
    $emptyDeptId = $conn->insert_id;

    $emptyRoster = DepartmentService::getDepartmentStaffRoster($conn, $instAId, $emptyDeptId);
    if (!empty($emptyRoster)) {
        failTest("Expected empty roster for newly created department, found " . count($emptyRoster));
    }

    $emptyAtt = DepartmentService::getDepartmentAttendanceAggregates($conn, $instAId, $emptyDeptId);
    if ($emptyAtt['total_records'] !== 0 || $emptyAtt['overall_rate'] !== null) {
        failTest("Expected 0 records and no rate for empty department, found " . json_encode($emptyAtt));
    }

    passTest("Empty department edge case handled cleanly with 0 records and zero division avoided");

    // -------------------------------------------------------------------------
    // Case 6: Avatar Resolution & Cross-Tenant HOD/Coordinator Isolation
    // -------------------------------------------------------------------------
    echo "--- Case 6: Avatar Resolution & Cross-Tenant Scoping Verification ---" . PHP_EOL;

    // 6a. Verify default placeholder when no photo exists
    $placeholderRoster = DepartmentService::getDepartmentStaffRoster($conn, $instAId, $deptId);
    foreach ($placeholderRoster as $m) {
        if ($m['avatar_url'] !== 'assets/img/user-placeholder.png') {
            failTest("Expected default placeholder 'assets/img/user-placeholder.png' for user {$m['id']}, found: {$m['avatar_url']}");
        }
    }

    // 6b. Verify real uploaded avatar resolution
    $avatarDir = __DIR__ . '/../uploads/avatars/';
    if (!file_exists($avatarDir)) {
        mkdir($avatarDir, 0755, true);
    }
    $testAvatarFile = $avatarDir . "avatar_{$prefix}_test.png";
    file_put_contents($testAvatarFile, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

    // Update teacher 1 profile_photo with relative upload path
    $conn->query("UPDATE users SET profile_photo = 'uploads/avatars/avatar_{$prefix}_test.png' WHERE id = $teacher1Id");

    $uploadedRoster = DepartmentService::getDepartmentStaffRoster($conn, $instAId, $deptId);
    $t1Updated = null;
    foreach ($uploadedRoster as $m) {
        if ((int)$m['id'] === $teacher1Id) {
            $t1Updated = $m;
            break;
        }
    }
    if (!$t1Updated) {
        failTest("Teacher 1 not found in roster after photo update");
    }
    if (strpos($t1Updated['avatar_url'], "api/view_avatar.php?user_id={$teacher1Id}") === false) {
        failTest("Expected avatar_url pointing to api/view_avatar.php?user_id={$teacher1Id}, found: {$t1Updated['avatar_url']}");
    }

    // Clean up test avatar file
    if (file_exists($testAvatarFile)) {
        @unlink($testAvatarFile);
    }

    // 6c. Verify cross-tenant HOD and Coordinator scoping (fail-closed)
    // Create foreign user in Tenant B
    $conn->query("INSERT INTO users (institution_id, name, email, password, role, designation)
                  VALUES ($instBId, '{$prefix}Foreign HOD', '{$prefix}foreign_hod@test.com', 'dummy', 'teacher', 'Foreign Head')");
    $foreignUserId = (int)$conn->insert_id;

    // Tamper Tenant A's department hod_id and technology coordinator_id to point to Tenant B's user
    $conn->query("UPDATE departments SET hod_id = $foreignUserId WHERE id = $deptId");
    $conn->query("UPDATE technologies SET coordinator_id = $foreignUserId WHERE id = $techBscsId");

    // Fetch Tenant A's departments: hod_name and coord_name MUST be null
    $scopedData = DepartmentService::getDepartmentsData($conn, $instAId);
    $scopedDept = null;
    foreach ($scopedData['departments'] as $sd) {
        if ((int)$sd['id'] === $deptId) {
            $scopedDept = $sd;
            break;
        }
    }
    if (!$scopedDept) {
        failTest("Scoped department not found in getDepartmentsData");
    }
    if ($scopedDept['hod_name'] !== null) {
        failTest("Cross-tenant HOD leak detected! Expected null, found: " . $scopedDept['hod_name']);
    }
    $scopedTech = null;
    foreach ($scopedDept['technologies'] as $st) {
        if ((int)$st['id'] === $techBscsId) {
            $scopedTech = $st;
            break;
        }
    }
    if (!$scopedTech || $scopedTech['coord_name'] !== null) {
        failTest("Cross-tenant coordinator leak detected! Expected null, found: " . ($scopedTech['coord_name'] ?? 'missing'));
    }

    passTest("Avatar resolution and fail-closed tenant scoping for HOD/Coordinator verified successfully");

    echo PHP_EOL . "🎉 ALL 6 DEPARTMENT STAFF ROSTER & ATTENDANCE AGGREGATES CASES PASSED!" . PHP_EOL;

} finally {
    // -------------------------------------------------------------------------
    // Clean Teardown
    // -------------------------------------------------------------------------
    cleanTestEntities($conn, $prefix);
}
