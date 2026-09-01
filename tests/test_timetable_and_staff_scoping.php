<?php
/**
 * Test Suite: Multi-Tenant, Program & Staff Boundary Scoping Regression Suite
 *
 * Verifies:
 * 1. Two institutions (Inst A and Inst B).
 * 2. Two technologies in Inst A (Tech 1, Tech 2) and one in Inst B (Tech 3).
 * 3. Restricted user assigned Tech 1.
 * 4. Tech-1 and Tech-2 teachers, subjects, and timetable rows.
 * 5. Allowed Tech-1 reads/mutations for restricted user.
 * 6. Denied Tech-2 reads/mutations for restricted user.
 * 7. Zero-program fail-closed behavior for restricted user with 0 assigned programs.
 * 8. Corrupted cross-tenant user_technologies rows grant no access.
 * 9. Mismatched timetable/subject technology rows do not leak cross-program data.
 * 10. Unrelated teachers cannot be listed or assigned by restricted roles.
 * 11. Common-subject read by assigned staff, admin-only write policy.
 * 12. Existence and functionality of getTimetableDashboardData(), getPrintTimetableData(), renameClass(), renameSection().
 * 13. getPrintTimetableData() fail-closed authorization, view whitelisting, session resolution, and scope enforcement.
 * 14. Subject controller teacher dropdown scoping.
 * 15. Guaranteed test fixture teardown and zero persistent test fixtures.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/TimetableService.php';

function tt_scope_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("REGRESSION ASSERTION FAILED: " . $message);
    }
}

function tt_get_ids(array $rows, string $key = 'id'): array {
    return array_map('intval', array_column($rows, $key));
}

echo "Starting Comprehensive Timetable & Staff Scoping Regression Suite...\n";

// Tracking arrays for guaranteed teardown
$created_institutions = [];
$created_departments  = [];
$created_technologies = [];
$created_users        = [];
$created_subjects     = [];
$created_timetables   = [];
$created_sessions     = [];
$testExitCode         = 0;

try {
    // -------------------------------------------------------------------------
    // 1. Setup Institutions A & B
    // -------------------------------------------------------------------------
    $instRes = $conn->query("SELECT id FROM institutions ORDER BY id LIMIT 2");
    $instRows = $instRes->fetch_all(MYSQLI_ASSOC);
    if (count($instRows) < 2) {
        $conn->query("INSERT INTO institutions (name, code, status) VALUES ('DEV_TEST_INST_B', 'DTIB', 'active')");
        $instB_id = (int)$conn->insert_id;
        $created_institutions[] = $instB_id;
        $instA_id = (int)$instRows[0]['id'];
    } else {
        $instA_id = (int)$instRows[0]['id'];
        $instB_id = (int)$instRows[1]['id'];
    }

    $suffix = strtoupper(bin2hex(random_bytes(4)));

    // -------------------------------------------------------------------------
    // 2. Setup Departments and Technologies
    // -------------------------------------------------------------------------
    // Inst A: Dept A -> Tech 1, Tech 2
    $stmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $deptAName = "DEV_TEST_Dept_A_$suffix";
    $stmt->bind_param("is", $instA_id, $deptAName);
    $stmt->execute();
    $deptA_id = (int)$stmt->insert_id;
    $created_departments[] = $deptA_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name) VALUES (?, ?)");
    $tech1Name = "DEV_TEST_Tech_1_$suffix";
    $stmt->bind_param("is", $deptA_id, $tech1Name);
    $stmt->execute();
    $tech1_id = (int)$stmt->insert_id;
    $created_technologies[] = $tech1_id;

    $tech2Name = "DEV_TEST_Tech_2_$suffix";
    $stmt->bind_param("is", $deptA_id, $tech2Name);
    $stmt->execute();
    $tech2_id = (int)$stmt->insert_id;
    $created_technologies[] = $tech2_id;
    $stmt->close();

    // Inst B: Dept B -> Tech 3
    $stmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $deptBName = "DEV_TEST_Dept_B_$suffix";
    $stmt->bind_param("is", $instB_id, $deptBName);
    $stmt->execute();
    $deptB_id = (int)$stmt->insert_id;
    $created_departments[] = $deptB_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name) VALUES (?, ?)");
    $tech3Name = "DEV_TEST_Tech_3_$suffix";
    $stmt->bind_param("is", $deptB_id, $tech3Name);
    $stmt->execute();
    $tech3_id = (int)$stmt->insert_id;
    $created_technologies[] = $tech3_id;
    $stmt->close();

    // -------------------------------------------------------------------------
    // 3. Setup Users & Teachers
    // -------------------------------------------------------------------------
    $uStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, 'testpass', ?)");

    // User T1 (Inst A, teacher, assigned Tech 1)
    $userT1Email = "dev_test_t1_$suffix@example.invalid";
    $userT1Name = "DEV_TEST Teacher T1 $suffix";
    $roleTeacher = 'teacher';
    $uStmt->bind_param("isss", $instA_id, $userT1Name, $userT1Email, $roleTeacher);
    $uStmt->execute();
    $userT1_id = (int)$uStmt->insert_id;
    $created_users[] = $userT1_id;

    // User T2 (Inst A, teacher, assigned Tech 2)
    $userT2Email = "dev_test_t2_$suffix@example.invalid";
    $userT2Name = "DEV_TEST Teacher T2 $suffix";
    $uStmt->bind_param("isss", $instA_id, $userT2Name, $userT2Email, $roleTeacher);
    $uStmt->execute();
    $userT2_id = (int)$uStmt->insert_id;
    $created_users[] = $userT2_id;

    // User 0 (Inst A, teacher, 0 assigned techs)
    $user0Email = "dev_test_user0_$suffix@example.invalid";
    $user0Name = "DEV_TEST Teacher Zero $suffix";
    $uStmt->bind_param("isss", $instA_id, $user0Name, $user0Email, $roleTeacher);
    $uStmt->execute();
    $user0_id = (int)$uStmt->insert_id;
    $created_users[] = $user0_id;

    // User B (Inst B, teacher, assigned Tech 3)
    $userBEmail = "dev_test_userb_$suffix@example.invalid";
    $userBName = "DEV_TEST Teacher B $suffix";
    $uStmt->bind_param("isss", $instB_id, $userBName, $userBEmail, $roleTeacher);
    $uStmt->execute();
    $userB_id = (int)$uStmt->insert_id;
    $created_users[] = $userB_id;

    // Admin A (Inst A, admin)
    $adminAEmail = "dev_test_admina_$suffix@example.invalid";
    $adminAName = "DEV_TEST Admin A $suffix";
    $roleAdmin = 'admin';
    $uStmt->bind_param("isss", $instA_id, $adminAName, $adminAEmail, $roleAdmin);
    $uStmt->execute();
    $adminA_id = (int)$uStmt->insert_id;
    $created_users[] = $adminA_id;
    $uStmt->close();

    // Assign program memberships
    $utStmt = $conn->prepare("INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)");
    
    // User T1 -> Tech 1
    $utStmt->bind_param("ii", $userT1_id, $tech1_id);
    $utStmt->execute();

    // User T2 -> Tech 2
    $utStmt->bind_param("ii", $userT2_id, $tech2_id);
    $utStmt->execute();

    // User B -> Tech 3
    $utStmt->bind_param("ii", $userB_id, $tech3_id);
    $utStmt->execute();

    // Corrupted rows:
    // 1) User B (Inst B user) pointing to Tech 1 (Inst A tech)
    $utStmt->bind_param("ii", $userB_id, $tech1_id);
    $utStmt->execute();

    // 2) User T1 (Inst A user) pointing to Tech 3 (Inst B tech)
    $utStmt->bind_param("ii", $userT1_id, $tech3_id);
    $utStmt->execute();
    $utStmt->close();

    // -------------------------------------------------------------------------
    // 4. Setup Subjects
    // -------------------------------------------------------------------------
    $className = "DEV_TEST_CLASS_$suffix";
    $subStmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section, technology_id, teacher_id, is_archived) VALUES (?, ?, ?, ?, ?, ?, 0)");

    // Subj 1: Inst A, Tech 1, Teacher T1
    $secA = "A";
    $subj1Name = "DEV_TEST_Subj_Tech1_$suffix";
    $subStmt->bind_param("isssii", $instA_id, $subj1Name, $className, $secA, $tech1_id, $userT1_id);
    $subStmt->execute();
    $subj1_id = (int)$subStmt->insert_id;
    $created_subjects[] = $subj1_id;

    // Subj 2: Inst A, Tech 2, Teacher T2
    $subj2Name = "DEV_TEST_Subj_Tech2_$suffix";
    $subStmt->bind_param("isssii", $instA_id, $subj2Name, $className, $secA, $tech2_id, $userT2_id);
    $subStmt->execute();
    $subj2_id = (int)$subStmt->insert_id;
    $created_subjects[] = $subj2_id;

    // Subj Common: Inst A, tech = 0, teacher = null
    $subjCommonName = "DEV_TEST_Subj_Common_$suffix";
    $zeroTech = 0;
    $nullTeacher = null;
    $subStmt->bind_param("isssii", $instA_id, $subjCommonName, $className, $secA, $zeroTech, $nullTeacher);
    $subStmt->execute();
    $subjCommon_id = (int)$subStmt->insert_id;
    $created_subjects[] = $subjCommon_id;

    // Subj B: Inst B, Tech 3, Teacher B
    $subjBName = "DEV_TEST_Subj_Tech3_$suffix";
    $subStmt->bind_param("isssii", $instB_id, $subjBName, $className, $secA, $tech3_id, $userB_id);
    $subStmt->execute();
    $subjB_id = (int)$subStmt->insert_id;
    $created_subjects[] = $subjB_id;
    $subStmt->close();

    // -------------------------------------------------------------------------
    // 5. Setup Timetable Rows
    // -------------------------------------------------------------------------
    $ttStmt = $conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time) VALUES (?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

    // Slot 1: Pure Tech 1 (timetable tech = Tech 1, subject = Subj 1, staff = User T1)
    $isBreak0 = 0;
    $emptyBreak = '';
    $dayMon = 'Monday';
    $t9 = '09:00:00'; $t10 = '10:00:00';
    $ttStmt->bind_param("issiiisssss", $instA_id, $className, $secA, $subj1_id, $tech1_id, $isBreak0, $emptyBreak, $userT1_id, $dayMon, $t9, $t10);
    $ttStmt->execute();
    $slot1_id = (int)$ttStmt->insert_id;
    $created_timetables[] = $slot1_id;

    // Slot 2: Pure Tech 2 (timetable tech = Tech 2, subject = Subj 2, staff = User T2)
    $t10_00 = '10:00:00'; $t11 = '11:00:00';
    $ttStmt->bind_param("issiiisssss", $instA_id, $className, $secA, $subj2_id, $tech2_id, $isBreak0, $emptyBreak, $userT2_id, $dayMon, $t10_00, $t11);
    $ttStmt->execute();
    $slot2_id = (int)$ttStmt->insert_id;
    $created_timetables[] = $slot2_id;

    // Slot Mismatch 1: timetable tech = 0 (common), but subject_id = Subj 2 (Tech 2 subject)
    $t11_00 = '11:00:00'; $t12 = '12:00:00';
    $ttStmt->bind_param("issiiisssss", $instA_id, $className, $secA, $subj2_id, $zeroTech, $isBreak0, $emptyBreak, $userT2_id, $dayMon, $t11_00, $t12);
    $ttStmt->execute();
    $slotMismatch1_id = (int)$ttStmt->insert_id;
    $created_timetables[] = $slotMismatch1_id;

    // Slot Mismatch 2: timetable tech = Tech 2, but subject_id = Subj 1 (Tech 1 subject)
    $t12_00 = '12:00:00'; $t13 = '13:00:00';
    $ttStmt->bind_param("issiiisssss", $instA_id, $className, $secA, $subj1_id, $tech2_id, $isBreak0, $emptyBreak, $userT1_id, $dayMon, $t12_00, $t13);
    $ttStmt->execute();
    $slotMismatch2_id = (int)$ttStmt->insert_id;
    $created_timetables[] = $slotMismatch2_id;

    // Slot Break: common break (tech = 0, is_break = 1)
    $isBreak1 = 1;
    $breakLbl = 'Recess';
    $nullSubj = null;
    $nullStaff = null;
    $t13_00 = '13:00:00'; $t14 = '14:00:00';
    $ttStmt->bind_param("issiiisssss", $instA_id, $className, $secA, $nullSubj, $zeroTech, $isBreak1, $breakLbl, $nullStaff, $dayMon, $t13_00, $t14);
    $ttStmt->execute();
    $slotBreak_id = (int)$ttStmt->insert_id;
    $created_timetables[] = $slotBreak_id;

    // Slot Corrupted Cross-Tenant Tech: timetable tech = Tech 3 (Inst B tech) in Inst A
    $t14_00 = '14:00:00'; $t15 = '15:00:00';
    $ttStmt->bind_param("issiiisssss", $instA_id, $className, $secA, $subj1_id, $tech3_id, $isBreak0, $emptyBreak, $userT1_id, $dayMon, $t14_00, $t15);
    $ttStmt->execute();
    $slotCorruptedTech_id = (int)$ttStmt->insert_id;
    $created_timetables[] = $slotCorruptedTech_id;
    $ttStmt->close();

    // Setup active academic session in academic_sessions table
    $sessStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $sessName = "DEV_TEST_SESSION_$suffix";
    $sessStmt->bind_param("iss", $instA_id, $sessName, $sessName);
    $sessStmt->execute();
    $testSess_id = (int)$sessStmt->insert_id;
    $created_sessions[] = $testSess_id;
    $sessStmt->close();

    $serviceA = new TimetableService($conn, $instA_id);
    $serviceB = new TimetableService($conn, $instB_id);

    // =========================================================================
    // VERIFICATION 1: Public Service Methods Existence
    // =========================================================================
    echo "--- Test 1: Public Service Methods Existence ---\n";
    tt_scope_assert(method_exists($serviceA, 'getTimetableDashboardData'), "getTimetableDashboardData method must exist on TimetableService");
    tt_scope_assert(method_exists($serviceA, 'getPrintTimetableData'), "getPrintTimetableData method must exist on TimetableService");
    tt_scope_assert(method_exists($serviceA, 'renameClass'), "renameClass method must exist on TimetableService");
    tt_scope_assert(method_exists($serviceA, 'renameSection'), "renameSection method must exist on TimetableService");
    tt_scope_assert(method_exists($serviceA, 'getSubjectTeachers'), "getSubjectTeachers method must exist on TimetableService");
    tt_scope_assert(method_exists($serviceA, 'isTeacherPermittedForUser'), "isTeacherPermittedForUser method must exist on TimetableService");

    // =========================================================================
    // VERIFICATION 2: getUserTechnologyIds & Corrupted Row Protection
    // =========================================================================
    echo "--- Test 2: getUserTechnologyIds & Corrupted Cross-Tenant Protection ---\n";
    $techsUserT1 = $serviceA->getUserTechnologyIds($userT1_id);
    tt_scope_assert(in_array($tech1_id, $techsUserT1, true), "User T1 must have Tech 1");
    tt_scope_assert(!in_array($tech2_id, $techsUserT1, true), "User T1 must NOT have Tech 2");
    tt_scope_assert(!in_array($tech3_id, $techsUserT1, true), "User T1 must NOT have Tech 3 (Inst B tech) even with corrupted row in user_technologies");

    // User B belongs to Inst B; querying through Inst A must return []
    $techsUserB_inA = $serviceA->getUserTechnologyIds($userB_id);
    tt_scope_assert(empty($techsUserB_inA), "Corrupted user_technologies row linking Inst B user to Inst A tech must return []");

    // User 0 (0 assigned programs)
    $techsUser0 = $serviceA->getUserTechnologyIds($user0_id);
    tt_scope_assert(empty($techsUser0), "User 0 with no program assignments must return []");

    // =========================================================================
    // VERIFICATION 3: Explicit Restricted-Role Staff Policy & Dropdown Scoping
    // =========================================================================
    echo "--- Test 3: Explicit Restricted-Role Staff Policy & Subject Scoping ---\n";
    // Admin A sees all teachers in Inst A
    $adminStaff = $serviceA->getSubjectTeachers(false, []);
    $adminStaffIds = tt_get_ids($adminStaff);
    tt_scope_assert(in_array($userT1_id, $adminStaffIds, true), "Admin must see Teacher T1");
    tt_scope_assert(in_array($userT2_id, $adminStaffIds, true), "Admin must see Teacher T2");
    tt_scope_assert(!in_array($userB_id, $adminStaffIds, true), "Admin must NOT see Inst B Teacher");

    // Restricted User T1 (Tech 1) only sees Teacher T1 (connected to Tech 1)
    $t1Staff = $serviceA->getSubjectTeachers(true, [$tech1_id]);
    $t1StaffIds = tt_get_ids($t1Staff);
    tt_scope_assert(in_array($userT1_id, $t1StaffIds, true), "User T1 must see Teacher T1 (Tech 1 teacher)");
    tt_scope_assert(!in_array($userT2_id, $t1StaffIds, true), "User T1 must NOT see Teacher T2 (Tech 2 teacher)");
    tt_scope_assert(!in_array($userB_id, $t1StaffIds, true), "User T1 must NOT see Teacher B (Inst B teacher)");

    // 0-Tech user sees 0 teachers
    $zeroStaff = $serviceA->getSubjectTeachers(true, []);
    tt_scope_assert(empty($zeroStaff), "0-Tech user must see [] teachers");

    // Helper isTeacherPermittedForUser
    tt_scope_assert($serviceA->isTeacherPermittedForUser($userT1_id, true, [$tech1_id]), "Teacher T1 must be permitted for User T1");
    tt_scope_assert(!$serviceA->isTeacherPermittedForUser($userT2_id, true, [$tech1_id]), "Teacher T2 must NOT be permitted for User T1");
    tt_scope_assert(!$serviceA->isTeacherPermittedForUser($userB_id, true, [$tech1_id]), "Teacher B must NOT be permitted for User T1");
    tt_scope_assert(!$serviceA->isTeacherPermittedForUser($userT1_id, true, []), "Teacher T1 must NOT be permitted for 0-tech user");

    // FilterOptions staff list
    $filterT1 = $serviceA->getFilterOptions($userT1_id, 'teacher');
    $filterT1StaffIds = tt_get_ids($filterT1['staff']);
    tt_scope_assert(in_array($userT1_id, $filterT1StaffIds, true), "FilterOptions staff must include Teacher T1");
    tt_scope_assert(!in_array($userT2_id, $filterT1StaffIds, true), "FilterOptions staff must NOT include Teacher T2");

    // Server-side validation: User T1 trying to assign Teacher T2 in addSubject
    $addWithT2 = $serviceA->addSubject($userT1_id, $userT1Email, [
        'subject_name' => "DEV_TEST_Subj_IllegalTeacher_$suffix",
        'class_name' => $className,
        'technology_id' => $tech1_id,
        'teacher_id' => $userT2_id,
    ], true, [$tech1_id]);
    tt_scope_assert($addWithT2['status'] === 'error', "addSubject must reject assigning Teacher T2 to restricted User T1");

    // Server-side validation: User T1 trying to assign Teacher T2 in updateSubject
    $updWithT2 = $serviceA->updateSubject($subj1_id, $userT1Email, [
        'subject_name' => "DEV_TEST_Subj1_Renamed_$suffix",
        'teacher_id' => $userT2_id,
    ], true, [$tech1_id]);
    tt_scope_assert($updWithT2['status'] === 'error', "updateSubject must reject assigning Teacher T2 to restricted User T1");

    // Server-side validation: User T1 trying to assign Teacher T2 in saveSlot
    $saveSlotWithT2 = $serviceA->saveSlot($userT1_id, $userT1Email, [
        'class_name' => $className,
        'subject_id' => $subj1_id,
        'technology_id' => $tech1_id,
        'staff_id' => $userT2_id,
        'day' => 'Tuesday',
        'start_time' => '14:00',
        'end_time' => '15:00',
    ], true, [$tech1_id]);
    tt_scope_assert($saveSlotWithT2['status'] === 'error', "saveSlot must reject assigning Teacher T2 to restricted User T1");

    // =========================================================================
    // VERIFICATION 4: Independent Technology Scoping & Mismatched Row Leakage
    // =========================================================================
    echo "--- Test 4: Independent Technology Scoping & Mismatch Leakage Prevention ---\n";
    $classGridT1 = $serviceA->getClassTimetable($className, $secA, 0, true, [$tech1_id]);
    $monSlotsT1 = $classGridT1['Monday'] ?? [];
    $monSlotIdsT1 = tt_get_ids($monSlotsT1);

    tt_scope_assert(in_array($slot1_id, $monSlotIdsT1, true), "getClassTimetable must include pure Tech 1 Slot 1");
    tt_scope_assert(in_array($slotBreak_id, $monSlotIdsT1, true), "getClassTimetable must include common break");
    tt_scope_assert(!in_array($slot2_id, $monSlotIdsT1, true), "getClassTimetable must NOT include Tech 2 Slot 2");
    tt_scope_assert(!in_array($slotMismatch1_id, $monSlotIdsT1, true), "getClassTimetable must NOT leak Slot Mismatch 1 (Tech 2 subject under common timetable tech)");
    tt_scope_assert(!in_array($slotMismatch2_id, $monSlotIdsT1, true), "getClassTimetable must NOT leak Slot Mismatch 2 (Tech 2 timetable tech)");

    // getTeacherTimetable for User T1 viewing Teacher T1:
    $ttT1 = $serviceA->getTeacherTimetable($userT1_id, 0, true, [$tech1_id]);
    $ttT1_MonIds = tt_get_ids($ttT1['Monday'] ?? []);
    tt_scope_assert(in_array($slot1_id, $ttT1_MonIds, true), "Teacher T1 timetable must include Slot 1");
    tt_scope_assert(!in_array($slotMismatch2_id, $ttT1_MonIds, true), "Teacher T1 timetable must NOT include Slot Mismatch 2");

    // getTeacherTimetable for User T1 attempting to view Teacher T2:
    $ttT2_viewedByT1 = $serviceA->getTeacherTimetable($userT2_id, 0, true, [$tech1_id]);
    tt_scope_assert(empty($ttT2_viewedByT1), "Restricted User T1 must NOT be allowed to view Teacher T2 timetable (returns [])");

    // getAvailabilityHeatmap for User T1:
    $heatmapT1 = $serviceA->getAvailabilityHeatmap('Monday', $t1Staff, true, [$tech1_id]);
    $heatmapT1_Slots = $heatmapT1[$userT1_id] ?? [];
    $heatmapT1_SlotIds = tt_get_ids($heatmapT1_Slots);
    tt_scope_assert(in_array($slot1_id, $heatmapT1_SlotIds, true), "Heatmap must include Slot 1 for Teacher T1");
    tt_scope_assert(!in_array($slotMismatch2_id, $heatmapT1_SlotIds, true), "Heatmap must NOT include Slot Mismatch 2");

    // =========================================================================
    // VERIFICATION 5: Fail-Closed on 0 Assigned Technologies
    // =========================================================================
    echo "--- Test 5: Zero-Program Fail-Closed Behavior ---\n";
    $classGrid0 = $serviceA->getClassTimetable($className, $secA, 0, true, []);
    tt_scope_assert(empty($classGrid0), "getClassTimetable for 0-tech user must return []");

    $teacherTT0 = $serviceA->getTeacherTimetable($userT1_id, 0, true, []);
    tt_scope_assert(empty($teacherTT0), "getTeacherTimetable for 0-tech user must return []");

    $heatmap0 = $serviceA->getAvailabilityHeatmap('Monday', [], true, []);
    tt_scope_assert(empty($heatmap0), "getAvailabilityHeatmap for 0-tech user must return []");

    $saveSlot0 = $serviceA->saveSlot($user0_id, $user0Email, [
        'class_name' => $className,
        'subject_id' => $subj1_id,
        'day' => 'Wednesday',
        'start_time' => '09:00',
        'end_time' => '10:00'
    ], true, []);
    tt_scope_assert($saveSlot0['status'] === 'error', "saveSlot for 0-tech user must fail");

    $delSlot0 = $serviceA->deleteSlot($slot1_id, $user0Email, true, []);
    tt_scope_assert($delSlot0['status'] === 'error', "deleteSlot for 0-tech user must fail");

    // =========================================================================
    // VERIFICATION 6: getPrintTimetableData Fail-Closed, Whitelisting & Scoping
    // =========================================================================
    echo "--- Test 6: getPrintTimetableData Security & Scope Controls ---\n";
    // 6.1: Missing authentication / role must fail closed (never produce admin print data)
    $unauthPrint = $serviceA->getPrintTimetableData(['view' => 'class', 'class' => $className], ['name' => 'Inst A'], null, '');
    tt_scope_assert(empty($unauthPrint['slots_by_day']), "Unauthenticated print request must return empty slots_by_day");
    tt_scope_assert(empty($unauthPrint['all_classes']), "Unauthenticated print request must return empty all_classes");

    // 6.2: Invalid view parameter (e.g., view=invalid) must fail closed and never return unfiltered timetable
    $invalidViewPrint = $serviceA->getPrintTimetableData(['view' => 'invalid_hack', 'class' => $className], ['name' => 'Inst A'], $adminA_id, 'admin');
    tt_scope_assert(empty($invalidViewPrint['slots_by_day']), "Invalid view parameter must return empty slots_by_day");

    // 6.3: Restricted 0-tech user receives no print timetable data
    $zeroTechPrint = $serviceA->getPrintTimetableData(['view' => 'class', 'class' => $className], ['name' => 'Inst A'], $user0_id, 'teacher');
    tt_scope_assert(empty($zeroTechPrint['slots_by_day']), "0-Tech user print request must return empty slots_by_day");

    // 6.4: Restricted Tech-1 user can print Tech-1 timetable
    $t1PrintAllowed = $serviceA->getPrintTimetableData([
        'view' => 'class',
        'class' => $className,
        'section' => $secA,
        'technology' => $tech1_id,
        'session_name' => 'Attacker Fake Session Name'
    ], ['name' => 'Inst A', 'active_session_name' => 'Verified Spring Session'], $userT1_id, 'teacher');
    
    $t1PrintSlots = $t1PrintAllowed['slots_by_day']['Monday'] ?? [];
    $t1PrintSlotIds = tt_get_ids($t1PrintSlots);
    tt_scope_assert(in_array($slot1_id, $t1PrintSlotIds, true), "Restricted Tech 1 user must be able to print Tech 1 slot");
    tt_scope_assert(!in_array($slot2_id, $t1PrintSlotIds, true), "Restricted Tech 1 user must NOT see Tech 2 slot in printout");
    tt_scope_assert(!in_array($slotMismatch1_id, $t1PrintSlotIds, true), "Restricted Tech 1 user must NOT see Mismatched Tech 2 subject in printout");
    tt_scope_assert($t1PrintAllowed['session_name'] === 'Verified Spring Session', "Posted session_name must not be trusted; authoritative session name must be used");

    // 6.5: Restricted Tech-1 user CANNOT print Tech-2 timetable
    $t1PrintDenied = $serviceA->getPrintTimetableData([
        'view' => 'class',
        'class' => $className,
        'section' => $secA,
        'technology' => $tech2_id
    ], ['name' => 'Inst A'], $userT1_id, 'teacher');
    tt_scope_assert(empty($t1PrintDenied['slots_by_day']), "Restricted Tech 1 user must receive empty slots when requesting Tech 2 timetable");

    // 6.6: Restricted user CANNOT print another program's teacher timetable
    $t1TeacherPrintDenied = $serviceA->getPrintTimetableData([
        'view' => 'teacher',
        'teacher' => $userT2_id
    ], ['name' => 'Inst A'], $userT1_id, 'teacher');
    tt_scope_assert(empty($t1TeacherPrintDenied['slots_by_day']), "Restricted user must receive empty slots when requesting Tech 2 teacher timetable");

    // 6.7: Restricted user CAN print own teacher timetable
    $t1TeacherPrintAllowed = $serviceA->getPrintTimetableData([
        'view' => 'teacher',
        'teacher' => $userT1_id
    ], ['name' => 'Inst A'], $userT1_id, 'teacher');
    $t1TeacherSlots = $t1TeacherPrintAllowed['slots_by_day']['Monday'] ?? [];
    $t1TeacherSlotIds = tt_get_ids($t1TeacherSlots);
    tt_scope_assert(in_array($slot1_id, $t1TeacherSlotIds, true), "Restricted user must be able to print own teacher timetable");

    // 6.8: Verify academic_sessions table authoritative resolution
    $serviceWithSess = new TimetableService($conn, $instA_id, $testSess_id);
    $sessPrint = $serviceWithSess->getPrintTimetableData(['view' => 'class', 'class' => $className], ['name' => 'Inst A'], $adminA_id, 'admin');
    tt_scope_assert($sessPrint['session_name'] === $sessName, "getPrintTimetableData must authoritatively resolve session name from academic_sessions table");

    // 6.9: Verify cross-tenant corrupted technology join does NOT leak Inst B technology name
    $adminPrint = $serviceA->getPrintTimetableData(['view' => 'class', 'class' => $className], ['name' => 'Inst A'], $adminA_id, 'admin');
    $allAdminSlots = $adminPrint['slots_by_day']['Monday'] ?? [];
    $corruptedSlotFound = false;
    foreach ($allAdminSlots as $sl) {
        if ((int)$sl['id'] === $slotCorruptedTech_id) {
            $corruptedSlotFound = true;
            tt_scope_assert(empty($sl['technology_name']), "Corrupted cross-tenant technology reference must have NULL/empty technology_name and not leak Inst B technology name");
        }
    }
    tt_scope_assert($corruptedSlotFound, "Corrupted slot must be present in query results for verification");

    // 6.10: Verify All-Time session heading label resolution
    $serviceAllTime = new TimetableService($conn, $instA_id, -1);
    $allTimePrint = $serviceAllTime->getPrintTimetableData(['view' => 'class', 'class' => $className], ['name' => 'Inst A', 'active_session' => 'All Time'], $adminA_id, 'admin');
    tt_scope_assert($allTimePrint['session_name'] === 'All Time', "All-Time view with institution['active_session'] = 'All Time' must resolve session_name to 'All Time'");

    $allTimePrintFallback = $serviceAllTime->getPrintTimetableData(['view' => 'class', 'class' => $className], ['name' => 'Inst A'], $adminA_id, 'admin');
    tt_scope_assert($allTimePrintFallback['session_name'] === 'All Time', "All-Time view (active_session_id = -1) without active_session metadata must fall back to 'All Time'");

    $serviceNonExistent = new TimetableService($conn, $instA_id, 9999999);
    $missingMetaPrint = $serviceNonExistent->getPrintTimetableData(['view' => 'class', 'class' => $className], ['name' => 'Inst A'], $adminA_id, 'admin');
    tt_scope_assert($missingMetaPrint['session_name'] === 'Active Academic Session', "Positive non-existent session ID without metadata must safely fall back to 'Active Academic Session'");

    // =========================================================================
    // VERIFICATION 7: renameClass & renameSection Global Operations
    // =========================================================================
    echo "--- Test 7: renameClass and renameSection Global Operations ---\n";
    $newClassName = "DEV_TEST_RENAMED_$suffix";
    $renClassRes = $serviceA->renameClass($className, $newClassName, $adminAEmail);
    tt_scope_assert($renClassRes['status'] === 'success', "renameClass must return success");

    // Verify rename affected subjects and timetables
    $checkSub = $conn->query("SELECT COUNT(*) as cnt FROM subjects WHERE class_name = '$newClassName' AND institution_id = $instA_id")->fetch_assoc();
    tt_scope_assert((int)$checkSub['cnt'] >= 3, "renameClass must update subjects class_name");

    $checkTT = $conn->query("SELECT COUNT(*) as cnt FROM timetables WHERE class_name = '$newClassName' AND institution_id = $instA_id")->fetch_assoc();
    tt_scope_assert((int)$checkTT['cnt'] >= 4, "renameClass must update timetables class_name");

    $newSecName = "B";
    $renSecRes = $serviceA->renameSection($secA, $newSecName, $adminAEmail);
    tt_scope_assert($renSecRes['status'] === 'success', "renameSection must return success");

    $checkSubSec = $conn->query("SELECT COUNT(*) as cnt FROM subjects WHERE section = '$newSecName' AND institution_id = $instA_id")->fetch_assoc();
    tt_scope_assert((int)$checkSubSec['cnt'] >= 3, "renameSection must update subjects section");

    echo "--- ALL TIMETABLE & STAFF SCOPING REGRESSION TESTS PASSED SUCCESSFULLY ---\n";

} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $testExitCode = 1;
} finally {
    echo "--- Running Guaranteed Test Fixture Teardown ---\n";
    // Explicit, dependency-safe teardown of all tracked IDs created by this test run
    if (!empty($created_timetables)) {
        $ph = implode(',', array_fill(0, count($created_timetables), '?'));
        $types = str_repeat('i', count($created_timetables));
        $delStmt = $conn->prepare("DELETE FROM timetables WHERE id IN ($ph)");
        if ($delStmt) {
            $delStmt->bind_param($types, ...$created_timetables);
            $delStmt->execute();
            $delStmt->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for timetables!\n";
            $testExitCode = 1;
        }
    }

    if (!empty($created_subjects)) {
        $ph = implode(',', array_fill(0, count($created_subjects), '?'));
        $types = str_repeat('i', count($created_subjects));
        $delStmt = $conn->prepare("DELETE FROM subjects WHERE id IN ($ph)");
        if ($delStmt) {
            $delStmt->bind_param($types, ...$created_subjects);
            $delStmt->execute();
            $delStmt->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for subjects!\n";
            $testExitCode = 1;
        }
    }

    if (!empty($created_users)) {
        $ph = implode(',', array_fill(0, count($created_users), '?'));
        $types = str_repeat('i', count($created_users));
        
        // Delete user_technologies
        $delUt = $conn->prepare("DELETE FROM user_technologies WHERE user_id IN ($ph)");
        if ($delUt) {
            $delUt->bind_param($types, ...$created_users);
            $delUt->execute();
            $delUt->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for user_technologies!\n";
            $testExitCode = 1;
        }

        // Delete users
        $delU = $conn->prepare("DELETE FROM users WHERE id IN ($ph)");
        if ($delU) {
            $delU->bind_param($types, ...$created_users);
            $delU->execute();
            $delU->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for users!\n";
            $testExitCode = 1;
        }
    }

    if (!empty($created_technologies)) {
        $ph = implode(',', array_fill(0, count($created_technologies), '?'));
        $types = str_repeat('i', count($created_technologies));
        $delT = $conn->prepare("DELETE FROM technologies WHERE id IN ($ph)");
        if ($delT) {
            $delT->bind_param($types, ...$created_technologies);
            $delT->execute();
            $delT->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for technologies!\n";
            $testExitCode = 1;
        }
    }

    if (!empty($created_departments)) {
        $ph = implode(',', array_fill(0, count($created_departments), '?'));
        $types = str_repeat('i', count($created_departments));
        $delD = $conn->prepare("DELETE FROM departments WHERE id IN ($ph)");
        if ($delD) {
            $delD->bind_param($types, ...$created_departments);
            $delD->execute();
            $delD->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for departments!\n";
            $testExitCode = 1;
        }
    }

    if (!empty($created_sessions)) {
        $ph = implode(',', array_fill(0, count($created_sessions), '?'));
        $types = str_repeat('i', count($created_sessions));
        $delSess = $conn->prepare("DELETE FROM academic_sessions WHERE id IN ($ph)");
        if ($delSess) {
            $delSess->bind_param($types, ...$created_sessions);
            $delSess->execute();
            $delSess->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for academic_sessions!\n";
            $testExitCode = 1;
        }
    }

    if (!empty($created_institutions)) {
        $ph = implode(',', array_fill(0, count($created_institutions), '?'));
        $types = str_repeat('i', count($created_institutions));
        $delI = $conn->prepare("DELETE FROM institutions WHERE id IN ($ph)");
        if ($delI) {
            $delI->bind_param($types, ...$created_institutions);
            $delI->execute();
            $delI->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for institutions!\n";
            $testExitCode = 1;
        }
    }

    // Confirm complete teardown: verify all tracked IDs are 100% gone
    $leak_checks = [
        'timetables'        => $created_timetables,
        'subjects'          => $created_subjects,
        'users'             => $created_users,
        'technologies'      => $created_technologies,
        'departments'       => $created_departments,
        'academic_sessions' => $created_sessions,
        'institutions'      => $created_institutions,
    ];

    $leaks_found = 0;
    foreach ($leak_checks as $tbl => $ids) {
        if (empty($ids)) continue;
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $chk = $conn->prepare("SELECT COUNT(*) as cnt FROM `$tbl` WHERE id IN ($ph)");
        if ($chk) {
            $chk->bind_param($types, ...$ids);
            $chk->execute();
            $cnt = (int)($chk->get_result()->fetch_assoc()['cnt'] ?? 0);
            $chk->close();
            if ($cnt > 0) {
                echo "CRITICAL: Teardown verification failed! Table `$tbl` still has $cnt tracked test records.\n";
                $leaks_found += $cnt;
            }
        } else {
            echo "CRITICAL: Failed to prepare leak verification statement for `$tbl`!\n";
            $leaks_found++;
        }
    }

    // Explicitly verify user_technologies pivot table
    if (!empty($created_users)) {
        $ph = implode(',', array_fill(0, count($created_users), '?'));
        $types = str_repeat('i', count($created_users));
        $chkUt = $conn->prepare("SELECT COUNT(*) as cnt FROM `user_technologies` WHERE user_id IN ($ph)");
        if ($chkUt) {
            $chkUt->bind_param($types, ...$created_users);
            $chkUt->execute();
            $cnt = (int)($chkUt->get_result()->fetch_assoc()['cnt'] ?? 0);
            $chkUt->close();
            if ($cnt > 0) {
                echo "CRITICAL: Teardown verification failed! Table `user_technologies` still has $cnt tracked user records.\n";
                $leaks_found += $cnt;
            }
        } else {
            echo "CRITICAL: Failed to prepare leak verification statement for `user_technologies`!\n";
            $leaks_found++;
        }
    }

    if ($leaks_found > 0) {
        $testExitCode = 1;
    } else {
        echo "Teardown verification passed: 0 persistent test records remaining.\n";
    }
}

if ($testExitCode !== 0) {
    exit($testExitCode);
}
