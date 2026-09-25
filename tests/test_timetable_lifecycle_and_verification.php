<?php
/**
 * ScholarAIMS - Comprehensive Timetable Lifecycle & Conflict Engines Verification Suite
 * Phase 4.4 Track 4.4.2: Timetable Lifecycle, Conflict Engines & Verification
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';
require_once __DIR__ . '/../includes/TimetableService.php';

function tt_test_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("FAIL: " . $message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$prefix = 'DEV_TEST_TT_' . $suffix;
$emailA = 'dev_tt_a_' . strtolower($suffix) . '@example.invalid';
$emailB = 'dev_tt_b_' . strtolower($suffix) . '@example.invalid';

$tenantA = 0;
$tenantB = 0;
$sessA = 0;
$sessA2 = 0;
$sessB = 0;
$adminUserA = 0;
$teacherA1 = 0;
$teacherA2 = 0;
$teacherB1 = 0;
$subjA1 = 0;
$subjA2 = 0;
$subjB1 = 0;
$exitCode = 0;

echo "=== Running Phase 4.4 Track 4.4.2 Timetable Lifecycle & Conflict Engines Suite ===\n";

try {
    // 1. Create Isolated Tenant A
    $nameA = 'Timetable Institute A ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $nameA, $emailA);
    $stmt->execute();
    $tenantA = (int)$conn->insert_id;
    $stmt->close();

    // 2. Create Isolated Tenant B
    $nameB = 'Timetable Institute B ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $nameB, $emailB);
    $stmt->execute();
    $tenantB = (int)$conn->insert_id;
    $stmt->close();

    // Sessions
    $sessNameA = 'Session A ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $tenantA, $sessNameA, $sessNameA);
    $stmt->execute();
    $sessA = (int)$conn->insert_id;
    $stmt->close();

    $sessNameA2 = 'Session A Previous ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
    $stmt->bind_param('iss', $tenantA, $sessNameA2, $sessNameA2);
    $stmt->execute();
    $sessA2 = (int)$conn->insert_id;
    $stmt->close();

    $sessNameB = 'Session B ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $tenantB, $sessNameB, $sessNameB);
    $stmt->execute();
    $sessB = (int)$conn->insert_id;
    $stmt->close();

    $conn->query("UPDATE institutions SET active_session_id = {$sessA} WHERE id = {$tenantA}");
    $conn->query("UPDATE institutions SET active_session_id = {$sessB} WHERE id = {$tenantB}");

    // Users: Admin & Teachers for Tenant A
    $stmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role, name, blocked) VALUES (?, ?, ?, 'hash', ?, ?, 0)");

    $uNameA = 'admin_tt_' . strtolower($suffix);
    $rAdmin = 'institution_admin'; $nameAdmin = 'Admin User A';
    $stmt->bind_param('issss', $tenantA, $uNameA, $emailA, $rAdmin, $nameAdmin);
    $stmt->execute(); $adminUserA = (int)$conn->insert_id;

    $tEmailA1 = 't1_tt_' . strtolower($suffix) . '@example.invalid';
    $tNameA1 = 'teacher1_tt_' . strtolower($suffix);
    $rTeach = 'teacher'; $nameT1 = 'Teacher One ' . $suffix;
    $stmt->bind_param('issss', $tenantA, $tNameA1, $tEmailA1, $rTeach, $nameT1);
    $stmt->execute(); $teacherA1 = (int)$conn->insert_id;

    $tEmailA2 = 't2_tt_' . strtolower($suffix) . '@example.invalid';
    $tNameA2 = 'teacher2_tt_' . strtolower($suffix);
    $nameT2 = 'Teacher Two ' . $suffix;
    $stmt->bind_param('issss', $tenantA, $tNameA2, $tEmailA2, $rTeach, $nameT2);
    $stmt->execute(); $teacherA2 = (int)$conn->insert_id;

    // Teacher for Tenant B
    $tEmailB1 = 't1_b_' . strtolower($suffix) . '@example.invalid';
    $tNameB1 = 'teacher1_b_' . strtolower($suffix);
    $nameTB1 = 'Foreign Teacher ' . $suffix;
    $stmt->bind_param('issss', $tenantB, $tNameB1, $tEmailB1, $rTeach, $nameTB1);
    $stmt->execute(); $teacherB1 = (int)$conn->insert_id;
    $stmt->close();

    // Classes & Active Student Records (needed for class existence validation in saveSlot)
    $class10 = 'Class-10';
    $class11 = 'Class-11';
    $class12 = 'Class-12';
    $class13 = 'Class-13';
    $sectionA = 'A';

    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
    $r10 = 'R10-' . $suffix; $n10 = 'Student Ten';
    $stmt->bind_param('iissss', $tenantA, $sessA, $r10, $n10, $class10, $sectionA);
    $stmt->execute();
    $r11 = 'R11-' . $suffix; $n11 = 'Student Eleven';
    $stmt->bind_param('iissss', $tenantA, $sessA, $r11, $n11, $class11, $sectionA);
    $stmt->execute();
    $r12 = 'R12-' . $suffix; $n12 = 'Student Twelve';
    $stmt->bind_param('iissss', $tenantA, $sessA, $r12, $n12, $class12, $sectionA);
    $stmt->execute();
    $r13 = 'R13-' . $suffix; $n13 = 'Student Thirteen';
    $stmt->bind_param('iissss', $tenantA, $sessA, $r13, $n13, $class13, $sectionA);
    $stmt->execute();
    $stmt->close();

    // Subjects in Tenant A
    $subjNameA1 = 'Mathematics ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section, teacher_id) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('isssi', $tenantA, $subjNameA1, $class10, $sectionA, $teacherA1);
    $stmt->execute(); $subjA1 = (int)$conn->insert_id;

    $subjNameA2 = 'English ' . $suffix;
    $stmt->bind_param('isssi', $tenantA, $subjNameA2, $class10, $sectionA, $teacherA2);
    $stmt->execute(); $subjA2 = (int)$conn->insert_id;

    // Same-named subject in Class-11 for timetable copy mapping test
    $stmt->bind_param('isssi', $tenantA, $subjNameA1, $class11, $sectionA, $teacherA1);
    $stmt->execute(); $subjA1_c11 = (int)$conn->insert_id;

    // Subjects for Class-12 & Class-13 for clean timetable copy test
    $subjNameA3 = 'Art ' . $suffix;
    $noTeacher = null;
    $stmt->bind_param('isssi', $tenantA, $subjNameA3, $class12, $sectionA, $noTeacher);
    $stmt->execute(); $subjA3_c12 = (int)$conn->insert_id;

    $stmt->bind_param('isssi', $tenantA, $subjNameA3, $class13, $sectionA, $noTeacher);
    $stmt->execute(); $subjA3_c13 = (int)$conn->insert_id;
    $stmt->close();

    // Foreign Subject in Tenant B
    $subjNameB1 = 'Physics ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section, teacher_id) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('isssi', $tenantB, $subjNameB1, $class10, $sectionA, $teacherB1);
    $stmt->execute(); $subjB1 = (int)$conn->insert_id;
    $stmt->close();

    // Instantiate Services
    $serviceA = new TimetableService($conn, $tenantA, $sessA);
    $serviceB = new TimetableService($conn, $tenantB, $sessB);

    // -----------------------------------------------------------------
    // CASE 1: Slot Creation & Three-Way Conflict Detection
    // -----------------------------------------------------------------
    echo "--- Case 1: Slot Creation & Three-Way Conflict Detection ---\n";
    $room101 = 'Room-101';
    $slot1Data = [
        'class_name'   => $class10,
        'section'      => $sectionA,
        'subject_id'   => $subjA1,
        'staff_id'     => $teacherA1,
        'day'          => 'Monday',
        'start_time'   => '09:00:00',
        'end_time'     => '10:00:00',
        'room_number'  => $room101,
        'color_code'   => '#3b82f6'
    ];

    $saveRes1 = $serviceA->saveSlot($adminUserA, $emailA, $slot1Data);
    tt_test_assert(($saveRes1['status'] ?? '') === 'success', "Slot 1 creation failed: " . ($saveRes1['message'] ?? ''));

    // Retrieve created slot ID
    $slot1Stmt = $conn->prepare("SELECT id FROM timetables WHERE institution_id = ? AND class_name = ? AND day_of_week = 'Monday' AND start_time = '09:00:00'");
    $slot1Stmt->bind_param('is', $tenantA, $class10);
    $slot1Stmt->execute();
    $slot1Id = (int)$slot1Stmt->get_result()->fetch_assoc()['id'];
    $slot1Stmt->close();
    tt_test_assert($slot1Id > 0, "Slot 1 was not persisted in timetables table.");

    // 1.1 Class Conflict Detection
    $classConflict = $serviceA->checkSlotConflicts([
        'class_name'   => $class10,
        'section'      => $sectionA,
        'day'          => 'Monday',
        'start_time'   => '09:30:00',
        'end_time'     => '10:30:00',
        'staff_id'     => $teacherA2,
        'room_number'  => 'Room-999'
    ]);
    tt_test_assert(!empty($classConflict['conflicts']), "checkSlotConflicts failed to detect class overlap conflict.");
    tt_test_assert(strpos($classConflict['conflicts'][0] ?? '', 'Class already has a slot') !== false, "Unexpected class conflict message.");

    // Attempt save with class conflict
    $saveClassConf = $serviceA->saveSlot($adminUserA, $emailA, [
        'class_name'   => $class10,
        'section'      => $sectionA,
        'subject_id'   => $subjA2,
        'staff_id'     => $teacherA2,
        'day'          => 'Monday',
        'start_time'   => '09:30:00',
        'end_time'     => '10:30:00',
        'room_number'  => 'Room-999'
    ]);
    tt_test_assert(($saveClassConf['status'] ?? '') === 'error', "saveSlot allowed overlapping class slot.");

    // 1.2 Teacher Conflict Detection (Different class, same teacher)
    $teachConflict = $serviceA->checkSlotConflicts([
        'class_name'   => $class11,
        'section'      => $sectionA,
        'day'          => 'Monday',
        'start_time'   => '09:30:00',
        'end_time'     => '10:30:00',
        'staff_id'     => $teacherA1,
        'room_number'  => 'Room-999'
    ]);
    tt_test_assert(!empty($teachConflict['conflicts']), "checkSlotConflicts failed to detect teacher overlap conflict.");
    tt_test_assert(strpos($teachConflict['conflicts'][0] ?? '', 'Teacher is already busy') !== false, "Unexpected teacher conflict message.");

    $saveTeachConf = $serviceA->saveSlot($adminUserA, $emailA, [
        'class_name'   => $class11,
        'section'      => $sectionA,
        'subject_id'   => $subjA1_c11,
        'staff_id'     => $teacherA1,
        'day'          => 'Monday',
        'start_time'   => '09:30:00',
        'end_time'     => '10:30:00',
        'room_number'  => 'Room-999'
    ]);
    tt_test_assert(($saveTeachConf['status'] ?? '') === 'error', "saveSlot allowed overlapping teacher assignment.");

    // 1.3 Room Conflict Detection (Different class, different teacher, same room)
    $roomConflict = $serviceA->checkSlotConflicts([
        'class_name'   => $class11,
        'section'      => $sectionA,
        'day'          => 'Monday',
        'start_time'   => '09:30:00',
        'end_time'     => '10:30:00',
        'staff_id'     => $teacherA2,
        'room_number'  => $room101
    ]);
    tt_test_assert(!empty($roomConflict['conflicts']), "checkSlotConflicts failed to detect room overlap conflict.");
    tt_test_assert(strpos($roomConflict['conflicts'][0] ?? '', 'Room') !== false, "Unexpected room conflict message.");

    $saveRoomConf = $serviceA->saveSlot($adminUserA, $emailA, [
        'class_name'   => $class11,
        'section'      => $sectionA,
        'subject_id'   => $subjA1_c11,
        'staff_id'     => $teacherA2,
        'day'          => 'Monday',
        'start_time'   => '09:30:00',
        'end_time'     => '10:30:00',
        'room_number'  => $room101
    ]);
    tt_test_assert(($saveRoomConf['status'] ?? '') === 'error', "saveSlot allowed overlapping room assignment.");
    echo "  [PASS] Slot created and three-way conflicts (class, teacher, room) detected and rejected\n";

    // -----------------------------------------------------------------
    // CASE 2: Repeated Days Slot Generation
    // -----------------------------------------------------------------
    echo "--- Case 2: Repeated Days Slot Generation ---\n";
    $repeatData = [
        'class_name'   => $class10,
        'section'      => $sectionA,
        'subject_id'   => $subjA2,
        'staff_id'     => $teacherA2,
        'day'          => 'Tuesday',
        'start_time'   => '11:00:00',
        'end_time'     => '12:00:00',
        'room_number'  => 'Room-102',
        'color_code'   => '#10b981',
        'repeat_days'  => ['Wednesday', 'Thursday']
    ];

    $repRes = $serviceA->saveSlot($adminUserA, $emailA, $repeatData);
    tt_test_assert(($repRes['status'] ?? '') === 'success', "Repeated slot creation failed: " . ($repRes['message'] ?? ''));

    // Verify 3 distinct rows exist for Tuesday, Wednesday, and Thursday
    $repStmt = $conn->prepare("SELECT day_of_week FROM timetables WHERE institution_id = ? AND class_name = ? AND start_time = '11:00:00'");
    $repStmt->bind_param('is', $tenantA, $class10);
    $repStmt->execute();
    $repDays = array_column($repStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'day_of_week');
    $repStmt->close();

    tt_test_assert(count($repDays) === 3, "Expected 3 repeated slots, found " . count($repDays));
    tt_test_assert(in_array('Tuesday', $repDays, true), "Tuesday slot missing");
    tt_test_assert(in_array('Wednesday', $repDays, true), "Wednesday slot missing");
    tt_test_assert(in_array('Thursday', $repDays, true), "Thursday slot missing");
    echo "  [PASS] Multi-day batch scheduling generated slots across all 3 days simultaneously\n";

    // -----------------------------------------------------------------
    // CASE 3: Slot Editing & Break Conversion
    // -----------------------------------------------------------------
    echo "--- Case 3: Slot Editing & Break Conversion ---\n";
    // Convert Tuesday slot into a Break
    $tueStmt = $conn->prepare("SELECT id FROM timetables WHERE institution_id = ? AND class_name = ? AND day_of_week = 'Tuesday' AND start_time = '11:00:00'");
    $tueStmt->bind_param('is', $tenantA, $class10);
    $tueStmt->execute();
    $tueSlotId = (int)$tueStmt->get_result()->fetch_assoc()['id'];
    $tueStmt->close();
    tt_test_assert($tueSlotId > 0, "Could not find Tuesday slot ID for edit.");

    $breakEdit = [
        'slot_id'     => $tueSlotId,
        'class_name'  => $class10,
        'section'     => $sectionA,
        'is_break'    => 1,
        'break_label' => 'Recess & Snacks',
        'day'         => 'Tuesday',
        'start_time'  => '11:00:00',
        'end_time'    => '11:30:00',
        'room_number' => ''
    ];

    $editRes = $serviceA->saveSlot($adminUserA, $emailA, $breakEdit);
    tt_test_assert(($editRes['status'] ?? '') === 'success', "Slot edit/break conversion failed: " . ($editRes['message'] ?? ''));

    // Assert DB record
    $chkBreak = $conn->prepare("SELECT is_break, break_label, subject_id, staff_id, end_time FROM timetables WHERE id = ? AND institution_id = ?");
    $chkBreak->bind_param('ii', $tueSlotId, $tenantA);
    $chkBreak->execute();
    $breakRow = $chkBreak->get_result()->fetch_assoc();
    $chkBreak->close();

    tt_test_assert((int)$breakRow['is_break'] === 1, "Slot is_break was not updated to 1.");
    tt_test_assert($breakRow['break_label'] === 'Recess & Snacks', "Break label mismatch.");
    tt_test_assert($breakRow['subject_id'] === null, "Break slot should have NULL subject_id.");
    tt_test_assert($breakRow['staff_id'] === null, "Break slot should have NULL staff_id.");
    tt_test_assert($breakRow['end_time'] === '11:30:00', "Slot end_time was not updated.");
    echo "  [PASS] Slot edited and converted to break with nullified subject/teacher and updated times\n";

    // -----------------------------------------------------------------
    // CASE 4: Drag & Drop Day Relocation (updateSlotDayOnDrop)
    // -----------------------------------------------------------------
    echo "--- Case 4: Drag & Drop Day Relocation ---\n";
    // Get Thursday slot (11:00 - 12:00, Teacher 2)
    $thuStmt = $conn->prepare("SELECT id FROM timetables WHERE institution_id = ? AND class_name = ? AND day_of_week = 'Thursday' AND start_time = '11:00:00'");
    $thuStmt->bind_param('is', $tenantA, $class10);
    $thuStmt->execute();
    $thuSlotId = (int)$thuStmt->get_result()->fetch_assoc()['id'];
    $thuStmt->close();
    tt_test_assert($thuSlotId > 0, "Could not find Thursday slot ID.");

    // Relocate to Friday
    $dropRes = $serviceA->updateSlotDayOnDrop($thuSlotId, 'Friday', $emailA);
    tt_test_assert(($dropRes['status'] ?? '') === 'success', "updateSlotDayOnDrop failed: " . ($dropRes['message'] ?? ''));

    $chkDrop = $conn->prepare("SELECT day_of_week FROM timetables WHERE id = ? AND institution_id = ?");
    $chkDrop->bind_param('ii', $thuSlotId, $tenantA);
    $chkDrop->execute();
    $dropDay = $chkDrop->get_result()->fetch_assoc()['day_of_week'] ?? '';
    $chkDrop->close();
    tt_test_assert($dropDay === 'Friday', "Slot day was not updated to Friday.");

    // Attempt dropping on Monday (where Teacher 1 / Class 10 has a slot from 09:00 - 10:00, but let's test conflict on Friday by creating another slot)
    // Create a conflict on Saturday for Class 10 at 11:00 - 12:00
    $satData = [
        'class_name'   => $class10,
        'section'      => $sectionA,
        'subject_id'   => $subjA1,
        'staff_id'     => $teacherA1,
        'day'          => 'Saturday',
        'start_time'   => '11:00:00',
        'end_time'     => '12:00:00',
        'room_number'  => 'Room-105'
    ];
    $serviceA->saveSlot($adminUserA, $emailA, $satData);

    // Attempt to drop the Friday slot (11:00 - 12:00) onto Saturday (which now has a slot at 11:00 - 12:00)
    $confDrop = $serviceA->updateSlotDayOnDrop($thuSlotId, 'Saturday', $emailA);
    tt_test_assert(($confDrop['status'] ?? '') === 'error', "updateSlotDayOnDrop allowed conflicting drop.");
    tt_test_assert(strpos($confDrop['message'] ?? '', 'Conflict') !== false, "Conflict message expected on conflicting drop.");
    echo "  [PASS] Drag & drop updated slot day and strictly prevented conflicting drop\n";

    // -----------------------------------------------------------------
    // CASE 5: Timetable Copy Across Classes & Sections
    // -----------------------------------------------------------------
    echo "--- Case 5: Timetable Copy Across Classes & Sections ---\n";
    // Setup a clean source slot in Class-12 on Monday 15:00 - 16:00 (no room, no teacher)
    $cleanSrcSlot = [
        'class_name'   => $class12,
        'section'      => $sectionA,
        'subject_id'   => $subjA3_c12,
        'day'          => 'Monday',
        'start_time'   => '15:00:00',
        'end_time'     => '16:00:00',
        'room_number'  => '',
        'color_code'   => '#ec4899'
    ];
    $serviceA->saveSlot($adminUserA, $emailA, $cleanSrcSlot);

    // 5.1 Clean Copy from Class-12 to Class-13 (100% success)
    $copyCleanRes = $serviceA->copyTimetable($emailA, [
        'from_class'       => $class12,
        'from_section'     => $sectionA,
        'to_class'         => $class13,
        'to_section'       => $sectionA,
        'replace_existing' => '1'
    ]);
    tt_test_assert(($copyCleanRes['status'] ?? '') === 'success', "Clean copyTimetable failed: " . ($copyCleanRes['message'] ?? ''));

    // Verify Class-13 received the copied slot
    $c13Stmt = $conn->prepare("SELECT id, subject_id, start_time, end_time FROM timetables WHERE institution_id = ? AND class_name = ?");
    $c13Stmt->bind_param('is', $tenantA, $class13);
    $c13Stmt->execute();
    $c13Slot = $c13Stmt->get_result()->fetch_assoc();
    $c13Stmt->close();
    tt_test_assert($c13Slot !== null, "No slot copied into Class-13.");
    tt_test_assert((int)$c13Slot['subject_id'] === $subjA3_c13, "Copied slot subject was not mapped to target class subject ID.");

    // 5.2 Copy with Scheduling Conflicts (Class-10 to Class-11)
    $copyConfRes = $serviceA->copyTimetable($emailA, [
        'from_class'       => $class10,
        'from_section'     => $sectionA,
        'to_class'         => $class11,
        'to_section'       => $sectionA,
        'replace_existing' => '1'
    ]);
    tt_test_assert(in_array($copyConfRes['status'] ?? '', ['success', 'warning'], true), "Copy with conflicts should return success or warning.");
    tt_test_assert(strpos($copyConfRes['message'] ?? '', 'skipped due to scheduling conflicts') !== false, "Expected conflict skip notice in copy message.");

    // 5.3 Copy the same class and section into a different academic session.
    $copySessionRes = $serviceA->copyTimetable($emailA, [
        'from_session_id'  => $sessA,
        'from_class'       => $class12,
        'from_section'     => $sectionA,
        'to_session_id'    => $sessA2,
        'to_class'         => $class12,
        'to_section'       => $sectionA,
        'replace_existing' => '1'
    ]);
    tt_test_assert(($copySessionRes['status'] ?? '') === 'success', "Cross-session copy failed: " . ($copySessionRes['message'] ?? ''));

    $crossSessionStmt = $conn->prepare("SELECT COUNT(*) AS total FROM timetables WHERE institution_id = ? AND session_id = ? AND class_name = ? AND section = ?");
    $crossSessionStmt->bind_param('iiss', $tenantA, $sessA2, $class12, $sectionA);
    $crossSessionStmt->execute();
    $crossSessionCount = (int)$crossSessionStmt->get_result()->fetch_assoc()['total'];
    $crossSessionStmt->close();
    tt_test_assert($crossSessionCount === 1, "Cross-session copy did not write the slot into the selected target session.");

    $foreignSessionCopy = $serviceA->copyTimetable($emailA, [
        'from_session_id' => $sessA,
        'from_class'      => $class12,
        'from_section'    => $sectionA,
        'to_session_id'   => $sessB,
        'to_class'        => $class12,
        'to_section'      => $sectionA
    ]);
    tt_test_assert(($foreignSessionCopy['status'] ?? '') === 'error', "Cross-tenant target session was accepted.");
    echo "  [PASS] Timetable copied across classes and sessions, conflicts were skipped, and foreign sessions were rejected\n";

    // -----------------------------------------------------------------
    // CASE 6: Duplicate Slot (Unassigned Draft)
    // -----------------------------------------------------------------
    echo "--- Case 6: Duplicate Slot (Unassigned Draft) ---\n";
    $dupRes = $serviceA->duplicateSlot($slot1Id, $emailA);
    tt_test_assert(($dupRes['status'] ?? '') === 'success', "duplicateSlot failed: " . ($dupRes['message'] ?? ''));

    // Find the duplicated draft slot
    $draftStmt = $conn->prepare("SELECT id, start_time, end_time, staff_id FROM timetables WHERE institution_id = ? AND class_name = ? AND start_time = '00:00:00' AND staff_id IS NULL");
    $draftStmt->bind_param('is', $tenantA, $class10);
    $draftStmt->execute();
    $draftRow = $draftStmt->get_result()->fetch_assoc();
    $draftStmt->close();

    tt_test_assert($draftRow !== null, "Draft duplicated slot not found.");
    tt_test_assert($draftRow['start_time'] === '00:00:00', "Draft slot should have 00:00:00 start time.");
    tt_test_assert($draftRow['staff_id'] === null, "Draft slot should have NULL staff_id.");
    echo "  [PASS] duplicateSlot created unassigned draft with reset time and staff\n";

    // -----------------------------------------------------------------
    // CASE 7: Slot Deletion with Audit Logging
    // -----------------------------------------------------------------
    echo "--- Case 7: Slot Deletion with Audit Logging ---\n";
    $draftId = (int)$draftRow['id'];
    $delRes = $serviceA->deleteSlot($draftId, $emailA);
    tt_test_assert(($delRes['status'] ?? '') === 'success', "deleteSlot failed: " . ($delRes['message'] ?? ''));

    // Verify deleted from timetables
    $chkDel = $conn->prepare("SELECT id FROM timetables WHERE id = ?");
    $chkDel->bind_param('i', $draftId);
    $chkDel->execute();
    $delCount = $chkDel->get_result()->num_rows;
    $chkDel->close();
    tt_test_assert($delCount === 0, "Slot still exists in timetables table after deletion.");

    // Verify admin audit log entry exists
    $logStmt = $conn->prepare("SELECT id FROM admin_logs WHERE institution_id = ? AND action = 'TIMETABLE_DELETE' ORDER BY id DESC LIMIT 1");
    $logStmt->bind_param('i', $tenantA);
    $logStmt->execute();
    $logId = (int)($logStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $logStmt->close();
    tt_test_assert($logId > 0, "Admin audit log entry missing for TIMETABLE_DELETE.");
    echo "  [PASS] Slot deleted cleanly and TIMETABLE_DELETE recorded in audit logs\n";

    // -----------------------------------------------------------------
    // CASE 8: Multi-Tenant & Restricted Program Scoping
    // -----------------------------------------------------------------
    echo "--- Case 8: Multi-Tenant & Restricted Program Scoping ---\n";
    // Tenant B attempts to delete Tenant A's slot
    $foreignDel = $serviceB->deleteSlot($slot1Id, $emailB);
    tt_test_assert(($foreignDel['status'] ?? '') === 'error', "Tenant B was able to delete Tenant A's slot.");

    // Tenant B attempts to move Tenant A's slot
    $foreignDrop = $serviceB->updateSlotDayOnDrop($slot1Id, 'Friday', $emailB);
    tt_test_assert(($foreignDrop['status'] ?? '') === 'error', "Tenant B was able to move Tenant A's slot.");

    // Tenant A attempts to create slot with Tenant B's foreign subject
    $foreignSubjSave = $serviceA->saveSlot($adminUserA, $emailA, [
        'class_name'   => $class10,
        'section'      => $sectionA,
        'subject_id'   => $subjB1,
        'staff_id'     => $teacherA1,
        'day'          => 'Friday',
        'start_time'   => '15:00:00',
        'end_time'     => '16:00:00',
        'room_number'  => 'Room-106'
    ]);
    tt_test_assert(($foreignSubjSave['status'] ?? '') === 'error', "Tenant A saveSlot accepted Tenant B's subject ID.");

    // Tenant A attempts to create slot with Tenant B's foreign teacher
    $foreignTeachSave = $serviceA->saveSlot($adminUserA, $emailA, [
        'class_name'   => $class10,
        'section'      => $sectionA,
        'subject_id'   => $subjA1,
        'staff_id'     => $teacherB1,
        'day'          => 'Friday',
        'start_time'   => '15:00:00',
        'end_time'     => '16:00:00',
        'room_number'  => 'Room-106'
    ]);
    tt_test_assert(($foreignTeachSave['status'] ?? '') === 'error', "Tenant A saveSlot accepted Tenant B's teacher ID.");
    echo "  [PASS] Cross-tenant mutations and foreign entity assignments strictly rejected fail-closed\n";

    // -----------------------------------------------------------------
    // CASE 9: Print Timetable Data Pipeline
    // -----------------------------------------------------------------
    echo "--- Case 9: Print Timetable Data Pipeline ---\n";
    $instRowA = [
        'id'                  => $tenantA,
        'name'                => $nameA,
        'institution_name'    => $nameA,
        'active_session_id'   => $sessA,
        'active_session_name' => $sessNameA
    ];

    $printData = $serviceA->getPrintTimetableData([
        'view_mode'  => 'class',
        'class_name' => $class10,
        'section'    => $sectionA
    ], $instRowA, $adminUserA, 'institution_admin');

    tt_test_assert(($printData['view_mode'] ?? '') === 'class', "Print view_mode mismatch.");
    tt_test_assert(!empty($printData['slots_by_day']), "Print slots_by_day is empty.");
    tt_test_assert(!empty($printData['slots_by_day']['Monday']), "Monday slots missing in print data.");

    $monCard = $printData['slots_by_day']['Monday'][0] ?? [];
    tt_test_assert(($monCard['room_number'] ?? '') === $room101, "Print slot room number mismatch.");
    echo "  [PASS] getPrintTimetableData successfully assembled structured print view with correct days, periods, and rooms\n";

    echo "\n🎉 ALL 9 TIMETABLE LIFECYCLE & CONFLICT ENGINE CASES PASSED SUCCESSFULLY!\n";

} catch (Throwable $e) {
    echo "\nTEST EXCEPTION: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo $e->getTraceAsString() . "\n";
    $exitCode = 1;
} finally {
    // Guaranteed teardown
    if ($tenantA > 0) {
        $conn->query("DELETE FROM timetables WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM subjects WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM students WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM admin_logs WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM users WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM institutions WHERE id = {$tenantA}");
    }
    if ($tenantB > 0) {
        $conn->query("DELETE FROM timetables WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM subjects WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM students WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM users WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM institutions WHERE id = {$tenantB}");
    }
}

exit($exitCode);
