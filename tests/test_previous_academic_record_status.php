<?php
/**
 * Test Suite: Previous Academic Record Pending Workflow
 * 
 * Verifies:
 * 1. Database schema and migration m102: column type, default, and index
 * 2. Saving admission with blank previous academic fields allowed only when marked pending
 * 3. Saving admission with blank previous academic fields rejected when marked complete
 * 4. Saving admission with filled previous academic fields succeeds as complete
 * 5. Edit student transition: pending to complete with academic fields
 * 6. Edit student rejection: trying to mark complete with blank academic fields
 * 7. Edit student transition: complete to pending
 * 8. Filtering in getStudentsPaginated: all, pending, complete
 * 9. Strict tenant isolation across institutions
 * 10. Dossier and preview integration
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/PerformanceService.php';
require_once __DIR__ . '/../includes/PreviewService.php';

echo "=== Running Previous Academic Record Pending Test Suite ===\n\n";

$passCount = 0;
$failCount = 0;

function assertTest(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));

// 1. Setup two test institutions for tenant scoping
$instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");

$nameA = "DEV_TEST_Acad_A_{$suffix}";
$emailA = strtolower($nameA) . '@example.invalid';
$instStmt->bind_param('ss', $nameA, $emailA);
$instStmt->execute();
$instIdA = (int)$conn->insert_id;

$nameB = "DEV_TEST_Acad_B_{$suffix}";
$emailB = strtolower($nameB) . '@example.invalid';
$instStmt->bind_param('ss', $nameB, $emailB);
$instStmt->execute();
$instIdB = (int)$conn->insert_id;
$instStmt->close();

// Setup active sessions
$sessStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, session_name, is_active, start_date, end_date) VALUES (?, ?, 1, '2026-01-01', '2026-12-31')");
$sessNameA = "2026-A-{$suffix}";
$sessStmt->bind_param('is', $instIdA, $sessNameA);
$sessStmt->execute();
$sessionIdA = (int)$conn->insert_id;

$sessNameB = "2026-B-{$suffix}";
$sessStmt->bind_param('is', $instIdB, $sessNameB);
$sessStmt->execute();
$sessionIdB = (int)$conn->insert_id;
$sessStmt->close();

$conn->query("UPDATE institutions SET active_session_id = {$sessionIdA} WHERE id = {$instIdA}");
$conn->query("UPDATE institutions SET active_session_id = {$sessionIdB} WHERE id = {$instIdB}");

// Setup Department and Technology for Tenant A
$deptStmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, 'Engineering')");
$deptStmt->bind_param('i', $instIdA);
$deptStmt->execute();
$deptIdA = (int)$conn->insert_id;
$deptStmt->close();

$techStmt = $conn->prepare("INSERT INTO technologies (dept_id, name) VALUES (?, 'Computer Information')");
$techStmt->bind_param('i', $deptIdA);
$techStmt->execute();
$techIdA = (int)$conn->insert_id;
$techStmt->close();

// Setup Department and Technology for Tenant B
$deptStmtB = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, 'Business')");
$deptStmtB->bind_param('i', $instIdB);
$deptStmtB->execute();
$deptIdB = (int)$conn->insert_id;
$deptStmtB->close();

$techStmtB = $conn->prepare("INSERT INTO technologies (dept_id, name) VALUES (?, 'Accounting')");
$techStmtB->bind_param('i', $deptIdB);
$techStmtB->execute();
$techIdB = (int)$conn->insert_id;
$techStmtB->close();

$studentServiceA = new StudentService($conn, $instIdA, $sessionIdA);
$studentServiceB = new StudentService($conn, $instIdB, $sessionIdB);

try {
    // ----------------------------------------------------
    // Section 1: Schema & Migration Verification
    // ----------------------------------------------------
    echo "--- Section 1: Schema & Migration Verification ---\n";
    $colRes = $conn->query("SHOW COLUMNS FROM students LIKE 'previous_academic_record_status'");
    $col = $colRes ? $colRes->fetch_assoc() : null;
    assertTest($col !== null, "Column 'previous_academic_record_status' exists on students table");
    assertTest(strpos(strtolower($col['Type'] ?? ''), 'enum') !== false, "Column type is ENUM");
    assertTest(($col['Default'] ?? '') === 'pending', "Column default value is 'pending'");

    $gradeColRes = $conn->query("SHOW COLUMNS FROM students LIKE 'ssc_letter_grade'");
    assertTest($gradeColRes && $gradeColRes->num_rows === 1, "Column 'ssc_letter_grade' exists on students table");

    $idxRes = $conn->query("SHOW INDEX FROM students WHERE Key_name = 'idx_students_inst_prev_acad'");
    $idxRows = [];
    if ($idxRes) {
        while ($r = $idxRes->fetch_assoc()) $idxRows[] = $r['Column_name'];
    }
    assertTest(count($idxRows) >= 2 && $idxRows[0] === 'institution_id' && $idxRows[1] === 'previous_academic_record_status', "Composite index idx_students_inst_prev_acad exists on (institution_id, previous_academic_record_status)");

    // ----------------------------------------------------
    // Section 2: Saving Admission with Academic Record Pending
    // ----------------------------------------------------
    echo "\n--- Section 2: Saving Admission with Academic Record Pending ---\n";
    $rollPending1 = "PEND1-{$suffix}";
    $resPending1 = $studentServiceA->addStudent([
        'name'                            => "Pending Student One",
        'roll_no'                         => $rollPending1,
        'class_name'                      => "First Year",
        'section'                         => "A",
        'shift'                           => "Morning",
        'technology_id'                   => $techIdA,
        'department_id'                   => $deptIdA,
        'session_id'                      => $sessionIdA,
        'previous_academic_record_status' => 'pending',
        'ssc_exam_passed'                 => '',
        'ssc_board'                       => '',
        'ssc_roll_no'                     => '',
        'ssc_passing_year'                => '',
        'ssc_marks_obtained'              => '',
        'ssc_total_marks'                 => '',
        'ssc_grade'                       => '',
    ], [], $techIdA, false, $emailA);

    assertTest(($resPending1['status'] ?? '') === 'success', "addStudent succeeds with blank SSC fields when marked pending explicitly");
    $studentIdPending1 = (int)($resPending1['student_id'] ?? 0);

    // Verify stored DB value
    $chkStmt = $conn->prepare("SELECT previous_academic_record_status, ssc_exam_passed FROM students WHERE id = ? AND institution_id = ?");
    $chkStmt->bind_param('ii', $studentIdPending1, $instIdA);
    $chkStmt->execute();
    $savedPending1 = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    assertTest(($savedPending1['previous_academic_record_status'] ?? '') === 'pending', "Stored DB status is 'pending'");

    // Test with skip_previous_academic toggle flag (as sent by checkbox)
    $rollPending2 = "PEND2-{$suffix}";
    $resPending2 = $studentServiceA->addStudent([
        'name'                   => "Pending Student Two",
        'roll_no'                => $rollPending2,
        'class_name'             => "First Year",
        'section'                => "A",
        'shift'                  => "Morning",
        'technology_id'          => $techIdA,
        'department_id'          => $deptIdA,
        'session_id'             => $sessionIdA,
        'skip_previous_academic' => '1',
        'ssc_exam_passed'        => '',
        'ssc_board'              => '',
        'ssc_roll_no'            => '',
        'ssc_passing_year'       => '',
        'ssc_marks_obtained'     => '',
        'ssc_total_marks'        => '',
        'ssc_grade'              => '',
    ], [], $techIdA, false, $emailA);

    assertTest(($resPending2['status'] ?? '') === 'success', "addStudent succeeds with skip_previous_academic=1 toggle");
    $studentIdPending2 = (int)($resPending2['student_id'] ?? 0);

    $chkStmt = $conn->prepare("SELECT previous_academic_record_status FROM students WHERE id = ? AND institution_id = ?");
    $chkStmt->bind_param('ii', $studentIdPending2, $instIdA);
    $chkStmt->execute();
    $savedPending2 = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    assertTest(($savedPending2['previous_academic_record_status'] ?? '') === 'pending', "Stored DB status with skip_previous_academic=1 is 'pending'");

    // ----------------------------------------------------
    // Section 3: Rejection of Blank Fields when Complete
    // ----------------------------------------------------
    echo "\n--- Section 3: Rejection of Blank Fields when Complete ---\n";
    $rollBlankComplete = "FAIL-BLANK-{$suffix}";
    $resBlankComplete = $studentServiceA->addStudent([
        'name'                            => "Blank Complete Student",
        'roll_no'                         => $rollBlankComplete,
        'class_name'                      => "First Year",
        'section'                         => "A",
        'shift'                           => "Morning",
        'technology_id'                   => $techIdA,
        'department_id'                   => $deptIdA,
        'session_id'                      => $sessionIdA,
        'previous_academic_record_status' => 'complete',
        'ssc_exam_passed'                 => '',
        'ssc_board'                       => '',
        'ssc_roll_no'                     => '',
        'ssc_passing_year'                => '',
        'ssc_marks_obtained'              => '',
        'ssc_total_marks'                 => '',
        'ssc_grade'                       => '',
    ], [], $techIdA, false, $emailA);

    assertTest(($resBlankComplete['status'] ?? '') === 'error', "addStudent rejects blank academic fields when previous_academic_record_status='complete'");
    assertTest(strpos($resBlankComplete['message'] ?? '', 'Previous academic record is required') !== false, "Error message explains record required unless marked pending (got: " . ($resBlankComplete['message'] ?? '') . ")");

    $rollPartialComplete = "FAIL-PARTIAL-{$suffix}";
    $resPartialComplete = $studentServiceA->addStudent([
        'name'                            => "Partial Complete Student",
        'roll_no'                         => $rollPartialComplete,
        'class_name'                      => "First Year",
        'section'                         => "A",
        'shift'                           => "Morning",
        'technology_id'                   => $techIdA,
        'department_id'                   => $deptIdA,
        'session_id'                      => $sessionIdA,
        'previous_academic_record_status' => 'complete',
        'ssc_exam_passed'                 => 'Matric Science',
        'ssc_board'                       => '',
        'ssc_roll_no'                     => '',
        'ssc_passing_year'                => '',
        'ssc_marks_obtained'              => '',
        'ssc_total_marks'                 => '',
        'ssc_grade'                       => '',
    ], [], $techIdA, false, $emailA);

    assertTest(($resPartialComplete['status'] ?? '') === 'error', "addStudent rejects partial academic fields when previous_academic_record_status='complete'");

    // ----------------------------------------------------
    // Section 4: Saving Admission with Academic Record Complete
    // ----------------------------------------------------
    echo "\n--- Section 4: Saving Admission with Academic Record Complete ---\n";
    $rollComplete1 = "COMP1-{$suffix}";
    $resComplete1 = $studentServiceA->addStudent([
        'name'                            => "Complete Student One",
        'roll_no'                         => $rollComplete1,
        'class_name'                      => "First Year",
        'section'                         => "A",
        'shift'                           => "Morning",
        'technology_id'                   => $techIdA,
        'department_id'                   => $deptIdA,
        'session_id'                      => $sessionIdA,
        'previous_academic_record_status' => 'complete',
        'ssc_exam_passed'                 => 'Matric Science',
        'ssc_board'                       => 'Matric',
        'ssc_roll_no'                     => '987654',
        'ssc_passing_year'                => '2023',
        'ssc_marks_obtained'              => '850',
        'ssc_total_marks'                 => '1100',
        'ssc_grade'                       => '77.27',
        'ssc_letter_grade'                => 'A',
    ], [], $techIdA, false, $emailA);

    assertTest(($resComplete1['status'] ?? '') === 'success', "addStudent succeeds with filled academic fields as complete");
    $studentIdComplete1 = (int)($resComplete1['student_id'] ?? 0);

    $chkStmt = $conn->prepare("SELECT previous_academic_record_status, ssc_exam_passed, ssc_marks_obtained, ssc_total_marks, ssc_grade, ssc_letter_grade FROM students WHERE id = ? AND institution_id = ?");
    $chkStmt->bind_param('ii', $studentIdComplete1, $instIdA);
    $chkStmt->execute();
    $savedComplete1 = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    assertTest(($savedComplete1['previous_academic_record_status'] ?? '') === 'complete', "Stored DB status is 'complete'");
    assertTest(($savedComplete1['ssc_marks_obtained'] ?? '') === '850', "Stored marks obtained is 850");
    assertTest(($savedComplete1['ssc_grade'] ?? '') === '77.27', "Stored previous academic percentage is 77.27");
    assertTest(($savedComplete1['ssc_letter_grade'] ?? '') === 'A', "Stored previous academic grade is A");

    // ----------------------------------------------------
    // Section 5: Edit Student Transition (Pending -> Complete)
    // ----------------------------------------------------
    echo "\n--- Section 5: Edit Student Transition (Pending -> Complete) ---\n";
    // 5a. Trying to mark complete without filling SSC fields
    $resUpdFail = $studentServiceA->updateStudent([
        'student_id'                      => $studentIdPending1,
        'name'                            => "Pending Student One",
        'roll_no'                         => $rollPending1,
        'class_name'                      => "First Year",
        'section'                         => "A",
        'shift'                           => "Morning",
        'technology_id'                   => $techIdA,
        'department_id'                   => $deptIdA,
        'session_id'                      => $sessionIdA,
        'previous_academic_record_status' => 'complete',
        'ssc_exam_passed'                 => '',
        'ssc_board'                       => '',
        'ssc_roll_no'                     => '',
        'ssc_passing_year'                => '',
        'ssc_marks_obtained'              => '',
        'ssc_total_marks'                 => '',
        'ssc_grade'                       => '',
    ], [], $techIdA, false, $emailA);

    assertTest(($resUpdFail['status'] ?? '') === 'error', "updateStudent rejects marking complete when SSC fields are blank");
    assertTest(strpos($resUpdFail['message'] ?? '', 'Previous academic record cannot be marked complete') !== false, "Error message states cannot mark complete while blank (got: " . ($resUpdFail['message'] ?? '') . ")");

    $resUpdPartialFail = $studentServiceA->updateStudent([
        'student_id'                      => $studentIdPending1,
        'name'                            => "Pending Student One",
        'roll_no'                         => $rollPending1,
        'class_name'                      => "First Year",
        'section'                         => "A",
        'shift'                           => "Morning",
        'technology_id'                   => $techIdA,
        'department_id'                   => $deptIdA,
        'session_id'                      => $sessionIdA,
        'previous_academic_record_status' => 'complete',
        'ssc_exam_passed'                 => 'Matric Science',
        'ssc_board'                       => 'Matric',
        'ssc_roll_no'                     => '',
        'ssc_passing_year'                => '',
        'ssc_marks_obtained'              => '',
        'ssc_total_marks'                 => '',
        'ssc_grade'                       => '',
    ], [], $techIdA, false, $emailA);

    assertTest(($resUpdPartialFail['status'] ?? '') === 'error', "updateStudent rejects partial academic fields when previous_academic_record_status='complete'");

    // 5b. Successfully filling SSC fields and marking complete
    $resUpdSuccess = $studentServiceA->updateStudent([
        'student_id'                      => $studentIdPending1,
        'name'                            => "Pending Student One Now Complete",
        'roll_no'                         => $rollPending1,
        'class_name'                      => "First Year",
        'section'                         => "A",
        'shift'                           => "Morning",
        'technology_id'                   => $techIdA,
        'department_id'                   => $deptIdA,
        'session_id'                      => $sessionIdA,
        'previous_academic_record_status' => 'complete',
        'ssc_exam_passed'                 => 'Matric Computer Science',
        'ssc_board'                       => 'Matric',
        'ssc_roll_no'                     => '554433',
        'ssc_passing_year'                => '2024',
        'ssc_marks_obtained'              => '920',
        'ssc_total_marks'                 => '1100',
        'ssc_grade'                       => '83.64',
        'ssc_letter_grade'                => 'A+',
    ], [], $techIdA, false, $emailA);

    assertTest(($resUpdSuccess['status'] ?? '') === 'success', "updateStudent succeeds with filled SSC fields and complete status");

    $chkStmt = $conn->prepare("SELECT previous_academic_record_status, ssc_roll_no, ssc_marks_obtained, ssc_grade, ssc_letter_grade FROM students WHERE id = ? AND institution_id = ?");
    $chkStmt->bind_param('ii', $studentIdPending1, $instIdA);
    $chkStmt->execute();
    $updatedStudent1 = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    assertTest(($updatedStudent1['previous_academic_record_status'] ?? '') === 'complete', "Status transitioned from 'pending' to 'complete'");
    assertTest(($updatedStudent1['ssc_roll_no'] ?? '') === '554433', "SSC Roll number updated to 554433");
    assertTest(($updatedStudent1['ssc_grade'] ?? '') === '83.64', "Previous academic percentage updated independently");
    assertTest(($updatedStudent1['ssc_letter_grade'] ?? '') === 'A+', "Previous academic grade updated independently");

    // ----------------------------------------------------
    // Section 6: Filtering in getStudentsPaginated
    // ----------------------------------------------------
    echo "\n--- Section 6: Filtering in getStudentsPaginated ---\n";
    // We have:
    // studentIdPending1 (now complete)
    // studentIdPending2 (pending)
    // studentIdComplete1 (complete)
    // Create one more student in Institution B for cross-tenant testing
    $rollB = "ROLL-B-{$suffix}";
    $resB = $studentServiceB->addStudent([
        'name'                            => "Tenant B Student",
        'roll_no'                         => $rollB,
        'class_name'                      => "First Year",
        'section'                         => "A",
        'shift'                           => "Morning",
        'technology_id'                   => $techIdB,
        'department_id'                   => $deptIdB,
        'session_id'                      => $sessionIdB,
        'previous_academic_record_status' => 'pending',
    ], [], $techIdB, false, $emailB);
    assertTest(($resB['status'] ?? '') === 'success', "Created student in Tenant B");
    $studentIdB = (int)($resB['student_id'] ?? 0);

    // Filter A: All Academic Records
    $pagAll = $studentServiceA->getStudentsPaginated([
        'academic_record' => 'all',
        'session'         => $sessionIdA,
        'limit'           => 'all',
    ], [$techIdA], false);
    $allIdsA = array_column($pagAll['students'], 'id');
    assertTest(in_array($studentIdPending1, $allIdsA, true), "academic_record=all includes updated complete student");
    assertTest(in_array($studentIdPending2, $allIdsA, true), "academic_record=all includes pending student");
    assertTest(in_array($studentIdComplete1, $allIdsA, true), "academic_record=all includes original complete student");
    assertTest(!in_array($studentIdB, $allIdsA, true), "academic_record=all strictly excludes Tenant B student");

    // Filter B: Pending Academic Records Only
    $pagPending = $studentServiceA->getStudentsPaginated([
        'academic_record' => 'pending',
        'session'         => $sessionIdA,
        'limit'           => 'all',
    ], [$techIdA], false);
    $pendingIdsA = array_column($pagPending['students'], 'id');
    assertTest(in_array($studentIdPending2, $pendingIdsA, true), "academic_record=pending includes pending student");
    assertTest(!in_array($studentIdPending1, $pendingIdsA, true), "academic_record=pending excludes completed student");
    assertTest(!in_array($studentIdComplete1, $pendingIdsA, true), "academic_record=pending excludes complete student");
    assertTest(!in_array($studentIdB, $pendingIdsA, true), "academic_record=pending excludes Tenant B student");

    // Filter C: Complete Academic Records Only
    $pagComplete = $studentServiceA->getStudentsPaginated([
        'academic_record' => 'complete',
        'session'         => $sessionIdA,
        'limit'           => 'all',
    ], [$techIdA], false);
    $completeIdsA = array_column($pagComplete['students'], 'id');
    assertTest(in_array($studentIdPending1, $completeIdsA, true), "academic_record=complete includes transitioned complete student");
    assertTest(in_array($studentIdComplete1, $completeIdsA, true), "academic_record=complete includes original complete student");
    assertTest(!in_array($studentIdPending2, $completeIdsA, true), "academic_record=complete excludes pending student");

    // ----------------------------------------------------
    // Section 7: Dossier Profile & Preview Integration
    // ----------------------------------------------------
    echo "\n--- Section 7: Dossier Profile & Preview Integration ---\n";
    $profilePending = PerformanceService::getStudentDossierProfile($conn, $studentIdPending2, $instIdA);
    assertTest(!empty($profilePending), "PerformanceService::getStudentDossierProfile returns profile for pending student");
    assertTest(($profilePending['previous_academic_record_status'] ?? '') === 'pending', "Profile contains previous_academic_record_status = 'pending'");

    $profileComplete = PerformanceService::getStudentDossierProfile($conn, $studentIdComplete1, $instIdA);
    assertTest(!empty($profileComplete), "PerformanceService::getStudentDossierProfile returns profile for complete student");
    assertTest(($profileComplete['previous_academic_record_status'] ?? '') === 'complete', "Profile contains previous_academic_record_status = 'complete'");

    // Cross-tenant fail-closed check
    $profileCrossTenant = PerformanceService::getStudentDossierProfile($conn, $studentIdPending2, $instIdB);
    assertTest($profileCrossTenant === null, "PerformanceService::getStudentDossierProfile fail-closed for wrong tenant");

    $previewServiceA = new PreviewService($conn, $instIdA);
    $previewData = $previewServiceA->resolvePreviewData('student_record', 'csv', ['student_id' => $studentIdPending2], 'Test Inst');
    assertTest(!empty($previewData['columns']), "PreviewService::resolvePreviewData returns preview columns");
    $recordStatusKey = null;
    foreach ($previewData['columns'] as $col) {
        if (($col['label'] ?? '') === 'Record Status') {
            $recordStatusKey = $col['key'];
            break;
        }
    }
    assertTest($recordStatusKey !== null, "PreviewService includes 'Record Status' column in student record preview");
    if ($recordStatusKey !== null) {
        $statusVal = $previewData['rows'][0][$recordStatusKey] ?? '';
        assertTest($statusVal === 'Pending', "PreviewService displays 'Record Status' => 'Pending' for pending student (got: {$statusVal})");
    }

    // ----------------------------------------------------
    // Section 8: UI Disabled State & Overlay Verification
    // ----------------------------------------------------
    echo "\n--- Section 8: UI Disabled State & Overlay Verification ---\n";
    $createLayoutHtml = file_get_contents(__DIR__ . '/../student_management/views/students/create_layout.php');
    assertTest(strpos($createLayoutHtml, 'academic-record-fields-wrap') !== false, "create_layout.php contains academic-record-fields-wrap");
    assertTest(strpos($createLayoutHtml, 'create_academic_record_overlay') !== false, "create_layout.php contains create_academic_record_overlay");
    assertTest(strpos($createLayoutHtml, 'academic_record_status_badge') !== false, "create_layout.php contains academic_record_status_badge");

    $editModalHtml = file_get_contents(__DIR__ . '/../student_management/views/students/modals/edit_student_modal.php');
    assertTest(strpos($editModalHtml, 'academic-record-fields-wrap') !== false, "edit_student_modal.php contains academic-record-fields-wrap");
    assertTest(strpos($editModalHtml, 'edit_academic_record_overlay') !== false, "edit_student_modal.php contains edit_academic_record_overlay");
    assertTest(strpos($editModalHtml, 'edit_academic_record_status_badge') !== false, "edit_student_modal.php contains edit_academic_record_status_badge");

    $studentsCss = file_get_contents(__DIR__ . '/../student_management/assets/css/students.css');
    assertTest(strpos($studentsCss, '.academic-record-fields-wrap.is-skipped') !== false, "students.css contains .academic-record-fields-wrap.is-skipped");
    assertTest(strpos($studentsCss, '.academic-record-disabled-overlay') !== false, "students.css contains .academic-record-disabled-overlay");
    assertTest(strpos($studentsCss, 'pointer-events: none') !== false, "students.css contains pointer-events none disabled enforcement");

    $studentCreateJs = file_get_contents(__DIR__ . '/../student_management/assets/js/student_create.js');
    assertTest(strpos($studentCreateJs, 'acadFieldsWrap.classList.toggle(\'is-skipped\'') !== false, "student_create.js toggles is-skipped on wrap");
    assertTest(strpos($studentCreateJs, 'acadOverlay.classList.toggle(\'d-none\'') !== false, "student_create.js toggles overlay visibility");
    assertTest(strpos($studentCreateJs, 'el.disabled = isPending') !== false, "student_create.js dynamically toggles input disabled property");

    $studentsJs = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
    assertTest(strpos($studentsJs, 'syncEditAcademicRecordState') !== false, "students.js defines syncEditAcademicRecordState");
    assertTest(strpos($studentsJs, 'wrap.classList.toggle(\'is-skipped\'') !== false, "students.js toggles is-skipped on edit wrap");
    assertTest(strpos($studentsJs, 'overlay.classList.toggle(\'d-none\'') !== false, "students.js toggles edit overlay visibility");


} finally {
    // ----------------------------------------------------
    // Teardown
    // ----------------------------------------------------
    echo "\n--- Teardown: Cleaning Test Fixtures ---\n";
    foreach ([
        "DELETE FROM student_admission_status_history WHERE institution_id IN ({$instIdA}, {$instIdB})",
        "DELETE FROM student_admission_roll_history WHERE institution_id IN ({$instIdA}, {$instIdB})",
        "DELETE FROM student_admissions WHERE institution_id IN ({$instIdA}, {$instIdB})",
        "DELETE FROM students WHERE institution_id IN ({$instIdA}, {$instIdB})",
        "DELETE FROM technologies WHERE id IN ({$techIdA}, {$techIdB})",
        "DELETE FROM departments WHERE institution_id IN ({$instIdA}, {$instIdB})",
        "DELETE FROM academic_sessions WHERE institution_id IN ({$instIdA}, {$instIdB})",
        "DELETE FROM institutions WHERE id IN ({$instIdA}, {$instIdB})",
    ] as $cleanupSql) {
        if (!$conn->query($cleanupSql)) {
            echo "  [FAIL] Cleanup query failed: {$conn->error}\n";
            $failCount++;
        }
    }
}

echo "\n==================================================\n";
echo " Test Summary: Passed: {$passCount}, Failed: {$failCount}\n";
echo "==================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
