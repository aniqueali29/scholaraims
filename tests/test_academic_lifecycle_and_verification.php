<?php
/**
 * ScholarAIMS - Phase 4.4 Track 4.4.3
 * Comprehensive Academic Lifecycle & Verification Suite
 *
 * Covers:
 * 1. Grading Scheme & Weighted Categories Setup (Draft status, 100% weight activation validation)
 * 2. Assessment Event Scheduling & Subject Archiving Boundary (Active vs archived and foreign checks)
 * 3. Performance Entry & Bulk Marks Recording (cohort & max_marks validation, update handling)
 * 4. Student Performance Calculation & Dossier Assembly
 * 5. Homework Assignment Lifecycle (creation, active subject check, student submission, teacher grading)
 * 6. Online Class Scheduling Lifecycle (future dates, duration constraints, cancellations)
 * 7. Quiz Management & Question Banking (ACID question sync, option verification)
 * 8. Quiz Exam Room Attempt & Anti-Cheat Engine (autosave, proctor violations, auto-disqualification, auto-grading)
 * 9. Historical Archived-Subject Visibility (homework, classes, quizzes, performance records retain archived subject names)
 * 10. Multi-Tenant & Restricted Program Isolation (fail-closed boundaries)
 */

declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/GradingSetupService.php';
require_once __DIR__ . '/../includes/GradingEngine.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/PerformanceService.php';
require_once __DIR__ . '/../includes/HomeworkService.php';
require_once __DIR__ . '/../includes/OnlineClassService.php';
require_once __DIR__ . '/../includes/QuizService.php';

function acad_test_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("ASSERTION FAILED: " . $message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$tenantA = 0;
$tenantB = 0;
$exitCode = 0;

echo "=== Running Phase 4.4 Track 4.4.3 Academic Operations & Performance Lifecycle Suite ===\n";

try {
    // ─────────────────────────────────────────────────────────────────────────
    // SETUP: Isolated Tenants, Sessions, Departments, Programs, Users, Cohorts
    // ─────────────────────────────────────────────────────────────────────────
    $emailA = 'tenant_a_' . strtolower($suffix) . '@example.invalid';
    $nameA = 'DEV_TEST_ACAD_INST_A_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $nameA, $emailA);
    $stmt->execute();
    $tenantA = (int)$conn->insert_id;
    $stmt->close();

    $emailB = 'tenant_b_' . strtolower($suffix) . '@example.invalid';
    $nameB = 'DEV_TEST_ACAD_INST_B_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $nameB, $emailB);
    $stmt->execute();
    $tenantB = (int)$conn->insert_id;
    $stmt->close();

    // Academic Sessions
    $sessNameA = 'DEV_TEST_ACAD_SESS_A_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $tenantA, $sessNameA, $sessNameA);
    $stmt->execute();
    $sessA = (int)$conn->insert_id;
    $stmt->close();

    $sessNameB = 'DEV_TEST_ACAD_SESS_B_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $tenantB, $sessNameB, $sessNameB);
    $stmt->execute();
    $sessB = (int)$conn->insert_id;
    $stmt->close();

    $conn->query("UPDATE institutions SET active_session_id = {$sessA} WHERE id = {$tenantA}");
    $conn->query("UPDATE institutions SET active_session_id = {$sessB} WHERE id = {$tenantB}");

    // Department & Technology
    $deptNameA = 'Dept A ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $stmt->bind_param('is', $tenantA, $deptNameA);
    $stmt->execute();
    $deptA = (int)$conn->insert_id;
    $stmt->close();

    $techNameA = 'Tech A ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name) VALUES (?, ?)");
    $stmt->bind_param('is', $deptA, $techNameA);
    $stmt->execute();
    $techA = (int)$conn->insert_id;
    $stmt->close();

    // Users: Admin & Teacher
    $uNameA = 'acad_admin_' . strtolower($suffix);
    $rAdmin = 'super_admin'; $nameAdmin = 'Admin User ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role, name, blocked) VALUES (?, ?, ?, 'hash', ?, ?, 0)");
    $stmt->bind_param('issss', $tenantA, $uNameA, $emailA, $rAdmin, $nameAdmin);
    $stmt->execute();
    $adminUserA = (int)$conn->insert_id;
    $stmt->close();

    $tEmailA = 'teacher_a_' . strtolower($suffix) . '@example.invalid';
    $tNameA = 'teacher_a_' . strtolower($suffix);
    $rTeach = 'teacher'; $nameTeacher = 'Teacher User ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role, name, blocked) VALUES (?, ?, ?, 'hash', ?, ?, 0)");
    $stmt->bind_param('issss', $tenantA, $tNameA, $tEmailA, $rTeach, $nameTeacher);
    $stmt->execute();
    $teacherUserA = (int)$conn->insert_id;
    $stmt->close();

    // Students in Tenant A
    $classA = 'Class-A-' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_classes(institution_id,class_name,academic_year_no,sequence_no,is_active) VALUES (?,?,1,1,1)');
    foreach ([$tenantA,$tenantB] as $fixtureTenant) {
        $stmt->bind_param('is',$fixtureTenant,$classA);
        $stmt->execute();
    }
    $stmt->close();
    $secA = 'A';
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, department_id, technology_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')");
    $r1 = 'R1-' . $suffix; $n1 = 'Student One ' . $suffix;
    $stmt->bind_param('iiiissss', $tenantA, $sessA, $deptA, $techA, $r1, $n1, $classA, $secA);
    $stmt->execute();
    $stdA1 = (int)$conn->insert_id;

    $r2 = 'R2-' . $suffix; $n2 = 'Student Two ' . $suffix;
    $stmt->bind_param('iiiissss', $tenantA, $sessA, $deptA, $techA, $r2, $n2, $classA, $secA);
    $stmt->execute();
    $stdA2 = (int)$conn->insert_id;
    $stmt->close();

    // Student in Tenant B (Foreign)
    $rB = 'RB-' . $suffix; $nB = 'Student Foreign ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param('iissss', $tenantB, $sessB, $rB, $nB, $classA, $secA);
    $stmt->execute();
    $stdB = (int)$conn->insert_id;
    $stmt->close();

    // Subjects in Tenant A: Active Science and Archived History
    $subjNameActive = 'Science ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, technology_id, subject_name, class_name, section, teacher_id, is_archived) VALUES (?, ?, ?, ?, ?, ?, 0)");
    $stmt->bind_param('iisssi', $tenantA, $techA, $subjNameActive, $classA, $secA, $teacherUserA);
    $stmt->execute();
    $activeSubjId = (int)$conn->insert_id;
    $stmt->close();

    $subjNameArchived = 'History ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, technology_id, subject_name, class_name, section, teacher_id, is_archived, archived_at) VALUES (?, ?, ?, ?, ?, ?, 1, NOW())");
    $stmt->bind_param('iisssi', $tenantA, $techA, $subjNameArchived, $classA, $secA, $teacherUserA);
    $stmt->execute();
    $archivedSubjId = (int)$conn->insert_id;
    $stmt->close();

    // Subject in Tenant B (Foreign)
    $subjNameForeign = 'Foreign Math ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section, is_archived) VALUES (?, ?, ?, ?, 0)");
    $stmt->bind_param('isss', $tenantB, $subjNameForeign, $classA, $secA);
    $stmt->execute();
    $foreignSubjId = (int)$conn->insert_id;
    $stmt->close();

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 1: Grading Scheme & Weighted Categories Setup
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 1: Grading Scheme & Weighted Categories Setup ---\n";
    $schemeRes = GradingSetupService::createGradingScheme($conn, $tenantA, 'Standard High School ' . $suffix, $adminUserA);
    acad_test_assert(($schemeRes['status'] ?? '') === 'success', "Failed to create grading scheme.");
    $schemeId = (int)($schemeRes['id'] ?? 0);
    acad_test_assert($schemeId > 0, "Scheme ID must be positive.");

    // Add Categories: Midterm (30%), Final Exam (50%)
    $cat1 = GradingSetupService::addCategory($conn, $tenantA, $schemeId, 'Midterm Exam', 30.0, 'Simple Average', $adminUserA);
    acad_test_assert(($cat1['status'] ?? '') === 'success', "Failed to add category 1.");

    $cat2 = GradingSetupService::addCategory($conn, $tenantA, $schemeId, 'Final Exam', 50.0, 'Simple Average', $adminUserA);
    acad_test_assert(($cat2['status'] ?? '') === 'success', "Failed to add category 2.");

    // Attempt to activate with partial weight (80%) -> must be rejected
    $partialAct = GradingSetupService::updateGradingSchemeStatus($conn, $tenantA, $schemeId, 'Active', $adminUserA);
    acad_test_assert(($partialAct['status'] ?? '') === 'error', "Scheme with 80% total weight must not be activatable.");

    // Add remaining 20% Category
    $cat3 = GradingSetupService::addCategory($conn, $tenantA, $schemeId, 'Homework & Quizzes', 20.0, 'Simple Average', $adminUserA);
    acad_test_assert(($cat3['status'] ?? '') === 'success', "Failed to add category 3.");

    // Activate with 100% total weight -> must succeed
    $fullAct = GradingSetupService::updateGradingSchemeStatus($conn, $tenantA, $schemeId, 'Active', $adminUserA);
    acad_test_assert(($fullAct['status'] ?? '') === 'success', "Scheme with 100% total weight must activate cleanly.");

    $cats = GradingSetupService::getCategories($conn, $tenantA, $schemeId);
    acad_test_assert(count($cats) === 3, "Expected 3 categories.");
    $midtermCatId = (int)$cats[0]['id'];

    $schemesWithCats = GradingSetupService::getGradingSchemesWithCategories($conn, $tenantA);
    $currentScheme = null;
    foreach ($schemesWithCats as $s) {
        if ((int)$s['id'] === $schemeId) { $currentScheme = $s; break; }
    }
    acad_test_assert($currentScheme !== null, "Grading scheme not found in schemes list.");
    // Verify Scoped Grading Scheme Resolution (Class & Technology Precision)
    $scheme2Res = GradingSetupService::createGradingScheme($conn, $tenantA, 'Vocational Track ' . $suffix, $adminUserA);
    $schemeId2 = (int)($scheme2Res['id'] ?? 0);
    GradingSetupService::addCategory($conn, $tenantA, $schemeId2, 'Practical Exam', 100.0, 'Simple Average', $adminUserA);
    GradingSetupService::updateGradingSchemeStatus($conn, $tenantA, $schemeId2, 'Active', $adminUserA);

    $auditCheck = $conn->prepare("SELECT COUNT(*) FROM audit_events WHERE institution_id=? AND actor_user_id=?
        AND actor_category='admin' AND action_code IN ('GRADING_CATEGORY_CREATED','GRADING_SCHEME_STATUS_UPDATED')");
    $auditCheck->bind_param('ii', $tenantA, $adminUserA);
    $auditCheck->execute();
    acad_test_assert((int)$auditCheck->get_result()->fetch_row()[0] === 6, 'Expected four category and two status records attributed to the admin.');
    $auditCheck->close();

    // Create Student 3 in Tenant A, same class, NO technology
    $rA3 = 'RA3-' . $suffix; $nA3 = 'Student General ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param('iissss', $tenantA, $sessA, $rA3, $nA3, $classA, $secA);
    $stmt->execute();
    $stdA3 = (int)$conn->insert_id;
    $stmt->close();

    // Map Scheme 1 to (classA + techA) and Scheme 2 to (classA with no tech)
    $stmt = $conn->prepare("INSERT INTO grading_scheme_assignments (scheme_id, academic_session_id, class_name, technology_id) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('iisi', $schemeId, $sessA, $classA, $techA);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO grading_scheme_assignments (scheme_id, academic_session_id, class_name, technology_id) VALUES (?, ?, ?, NULL)");
    $stmt->bind_param('iis', $schemeId2, $sessA, $classA);
    $stmt->execute();
    $stmt->close();

    // stdA1 (classA + techA) must resolve to Scheme 1 (priority 4)
    $resolved1 = GradingEngine::resolveScheme($conn, $stdA1, $tenantA, $sessA);
    acad_test_assert($resolved1 === $schemeId, "Student with matching class and technology must resolve Scheme 1.");

    // stdA3 (classA with no tech) must resolve to Scheme 2 (priority 3)
    $resolved2 = GradingEngine::resolveScheme($conn, $stdA3, $tenantA, $sessA);
    acad_test_assert($resolved2 === $schemeId2, "Student with matching class and no technology must resolve Scheme 2.");

    $previous = 'DEV_TEST_previous_' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id,name,session_name) VALUES (?,?,?)');
    $stmt->bind_param('iss', $tenantA, $previous, $previous);
    $stmt->execute();
    $previousSession = (int)$stmt->insert_id;
    $stmt->close();
    acad_test_assert(GradingEngine::resolveAudienceScheme($conn, $tenantA, $previousSession, $classA, $techA) === null,
        'A different session supplied a fallback scheme.');
    $old = GradingSetupService::createGradingScheme($conn, $tenantA, $previous, $adminUserA, $previousSession);
    acad_test_assert($old['status'] === 'success', 'Session scheme creation failed.');
    $oldId = (int)$old['id'];
    GradingSetupService::addCategory($conn, $tenantA, $oldId, 'Assignments', 100, 'Simple Average', $adminUserA);
    GradingSetupService::updateGradingSchemeStatus($conn, $tenantA, $oldId, 'Active', $adminUserA);
    acad_test_assert(GradingEngine::resolveAudienceScheme($conn, $tenantA, $previousSession, $classA, $techA) === $oldId,
        'Previous session scheme was lost.');
    acad_test_assert(!in_array($oldId, array_column(GradingSetupService::getGradingSchemes($conn, $tenantA, $sessA), 'id')),
        'Previous session displayed in current schemes.');
    acad_test_assert(!GradingSetupService::inWorkspace($conn, $tenantA, $sessA, 'update_status', ['scheme_id'=>$oldId]),
        'Current session allowed a change to another session.');
    acad_test_assert(GradingSetupService::createGradingScheme($conn, $tenantA, $previous, $adminUserA, $sessB)['status'] === 'error',
        'Foreign session scheme was accepted.');

    // Mixed cohort bulk computation: stdA1 under Scheme 1 (3 categories), stdA3 under Scheme 2 (1 category)
    $mixedBulk = GradingEngine::computeBulkAcademicMetrics($conn, [$stdA1, $stdA3], $tenantA, $sessA);
    acad_test_assert(isset($mixedBulk[$stdA1]) && isset($mixedBulk[$stdA3]), "Bulk metrics must compute both students in mixed cohort.");
    acad_test_assert(count($mixedBulk[$stdA1]['categories']) === 3, "Student A1 must compute under Scheme 1 with 3 categories.");
    acad_test_assert(count($mixedBulk[$stdA3]['categories']) === 1, "Student A3 must compute under Scheme 2 with 1 category.");

    echo "  [PASS] Grading scheme and 3 weighted categories created; partial activation blocked, 100% total weight verified, class/tech scoped resolution and mixed cohort confirmed\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 2: Assessment Event Scheduling & Subject Archiving Boundary
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 2: Assessment Event Scheduling & Subject Archiving Boundary ---\n";
    // 1. Valid Active Subject Event
    $evDate = date('Y-m-d');
    $evRes = GradingSetupService::createAssessmentEvent($conn, $tenantA, $midtermCatId, 'Midterm Science Exam', $sessA, $activeSubjId, 100.0, $evDate, $adminUserA);
    acad_test_assert(($evRes['status'] ?? '') === 'success', "Failed to create valid assessment event.");

    $stmt = $conn->prepare("SELECT id FROM assessment_events WHERE institution_id = ? AND title = 'Midterm Science Exam' LIMIT 1");
    $stmt->bind_param('i', $tenantA);
    $stmt->execute();
    $eventId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
    $stmt->close();
    acad_test_assert($eventId > 0, "Assessment event ID not found.");

    // 2. Reject Archived Subject for Assessment Event
    $archivedEvRes = GradingSetupService::createAssessmentEvent($conn, $tenantA, $midtermCatId, 'History Midterm', $sessA, $archivedSubjId, 100.0, $evDate, $adminUserA);
    acad_test_assert(($archivedEvRes['status'] ?? '') === 'error', "Archived subject must be rejected for new assessment events.");

    // 3. Reject Foreign Subject / Foreign Session
    $foreignSubjEv = GradingSetupService::createAssessmentEvent($conn, $tenantA, $midtermCatId, 'Foreign Subj Exam', $sessA, $foreignSubjId, 100.0, $evDate, $adminUserA);
    acad_test_assert(($foreignSubjEv['status'] ?? '') === 'error', "Foreign subject must be rejected for assessment events.");

    $foreignSessEv = GradingSetupService::createAssessmentEvent($conn, $tenantA, $midtermCatId, 'Foreign Sess Exam', $sessB, $activeSubjId, 100.0, $evDate, $adminUserA);
    acad_test_assert(($foreignSessEv['status'] ?? '') === 'error', "Foreign session must be rejected for assessment events.");
    echo "  [PASS] Assessment event created for active subject; archived and foreign subjects strictly rejected\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 3: Performance Entry & Bulk Marks Recording
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 3: Performance Entry & Bulk Marks Recording ---\n";
    $roster = PerformanceService::getEventRoster($conn, $tenantA, $sessA, $eventId, [$techA], true);
    acad_test_assert(count($roster) === 2, "Expected 2 students in event roster.");

    $studentServiceA = new StudentService($conn, $tenantA, $sessA);

    // Save marks: stdA1 = 85.0, stdA2 = 92.5, foreign stdB = 99.0 (should be skipped fail-closed)
    $saveMarks = $studentServiceA->saveBulkPerformanceConfigurable($eventId, [
        $stdA1 => 85.0,
        $stdA2 => 92.5,
        $stdB  => 99.0
    ], $emailA);
    acad_test_assert(($saveMarks['status'] ?? '') === 'success', "Bulk performance marks saving failed.");

    // Verify DB records
    $stmt = $conn->prepare("SELECT student_id, marks, percentage FROM performance WHERE assessment_event_id = ? AND institution_id = ? ORDER BY student_id");
    $stmt->bind_param('ii', $eventId, $tenantA);
    $stmt->execute();
    $perfRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    acad_test_assert(count($perfRows) === 2, "Expected exactly 2 recorded performance rows for Tenant A.");
    acad_test_assert((int)$perfRows[0]['student_id'] === $stdA1 && abs((float)$perfRows[0]['marks'] - 85.0) < 0.01, "Student 1 marks mismatch.");
    acad_test_assert((int)$perfRows[1]['student_id'] === $stdA2 && abs((float)$perfRows[1]['marks'] - 92.5) < 0.01, "Student 2 marks mismatch.");

    foreach ([150.0, -1, 'bad', '1.234', false, [], INF, NAN] as $invalid) {
        $batch = $studentServiceA->saveBulkPerformanceConfigurable($eventId, [$stdA1 => 12, $stdA2 => $invalid], $emailA);
        acad_test_assert($batch['status'] === 'error', 'Invalid mixed batch was accepted.');
    }
    $chkStmt = $conn->prepare("SELECT marks FROM performance WHERE assessment_event_id = ? AND student_id = ?");
    $chkStmt->bind_param('ii', $eventId, $stdA1);
    $chkStmt->execute();
    $currentMarks = (float)$chkStmt->get_result()->fetch_assoc()['marks'];
    $chkStmt->close();
    acad_test_assert(abs($currentMarks - 85.0) < 0.01, "Invalid batch changed the first student's score.");
    $zero = $studentServiceA->saveBulkPerformanceConfigurable($eventId, [$stdA1 => '0', $stdA2 => ' '], $emailA);
    acad_test_assert($zero['status'] === 'success', 'A zero mark should be accepted.');
    $check = $conn->prepare("SELECT marks FROM performance WHERE institution_id=? AND assessment_event_id=? AND student_id IN (?,?) ORDER BY student_id");
    $check->bind_param('iiii', $tenantA, $eventId, $stdA1, $stdA2);
    $check->execute();
    acad_test_assert(array_map('floatval', array_column($check->get_result()->fetch_all(MYSQLI_ASSOC), 'marks')) === [0.0, 92.5], 'Zero or blank handling failed.');
    $check->close();

    // Test Score Overwrite (Update)
    $studentServiceA->saveBulkPerformanceConfigurable($eventId, [$stdA1 => 88.0], $emailA);
    $chkStmt = $conn->prepare("SELECT marks, percentage FROM performance WHERE assessment_event_id = ? AND student_id = ?");
    $chkStmt->bind_param('ii', $eventId, $stdA1);
    $chkStmt->execute();
    $updRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    acad_test_assert(abs((float)$updRow['marks'] - 88.0) < 0.01, "Updated score must be 88.0.");
    acad_test_assert(abs((float)$updRow['percentage'] - 88.0) < 0.01, "Updated percentage must be 88.0%.");
    echo "  [PASS] Bulk marks entered, foreign student filtered, out-of-range score rejected, and update verified\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 4: Student Performance Calculation & Dossier Assembly
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 4: Student Performance Calculation & Dossier Assembly ---\n";
    $dossier = PerformanceService::getStudentPerformanceDossier($conn, $stdA1, $tenantA);
    acad_test_assert($dossier !== null, "Failed to retrieve student performance dossier.");
    acad_test_assert(!empty($dossier['student']['name']), "Dossier student name missing.");
    acad_test_assert(isset($dossier['perf_stats']['avg_percentage']), "Dossier average percentage missing.");

    // Verify Subject Breakdown contains Science
    $foundSubject = false;
    foreach ($dossier['subject_perf'] as $sp) {
        if (($sp['subject_name'] ?? '') === $subjNameActive) {
            $foundSubject = true;
            acad_test_assert(abs((float)$sp['avg_percentage'] - 88.0) < 0.01, "Subject average percentage mismatch in dossier.");
        }
    }
    acad_test_assert($foundSubject, "Active Science subject not present in student dossier breakdown.");

    // Verify Student Portal View & Overview
    $portalPerf = PerformanceService::getStudentPortalPerformance($conn, $stdA1);
    acad_test_assert(!empty($portalPerf['exams']), "Portal exam history must not be empty.");
    acad_test_assert(($portalPerf['exams'][0]['subject_name'] ?? '') === $subjNameActive, "Portal exam subject name mismatch.");

    $overview = PerformanceService::getStudentPerformanceOverview($conn, $stdA1, $tenantA);
    acad_test_assert(!empty($overview['exams']), "Performance overview exam list must not be empty.");
    echo "  [PASS] Student dossier, portal performance, and academic metrics assembled cleanly\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 5: Homework Assignment Lifecycle
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 5: Homework Assignment Lifecycle ---\n";
    $hwService = new HomeworkService($conn, $tenantA, $sessA, $adminUserA);

    // 1. Create Homework for Active Subject
    $dueDate = date('Y-m-d', strtotime('+7 days'));
    $hwRes = $hwService->addHomework([
        'class_name' => $classA,
        'section'    => $secA,
        'subject_id' => $activeSubjId,
        'title'      => 'Science Term Project ' . $suffix,
        'description'=> 'Complete lab experiment report',
        'due_date'   => $dueDate,
        'tech_id'    => $techA,
        'dept_id'    => $deptA
    ]);
    acad_test_assert(($hwRes['success'] ?? false) === true, "Failed to create homework assignment: " . ($hwRes['message'] ?? ''));
    $hwId = (int)($hwRes['id'] ?? $hwRes['homework_id'] ?? 0);
    acad_test_assert($hwId > 0, "Homework ID must be positive.");

    // 2. Reject Homework for Archived Subject
    $archivedHwRes = $hwService->addHomework([
        'class_name' => $classA,
        'section'    => $secA,
        'subject_id' => $archivedSubjId,
        'title'      => 'History Paper ' . $suffix,
        'due_date'   => $dueDate
    ]);
    acad_test_assert(($archivedHwRes['success'] ?? false) === false, "Archived subject must be rejected for new homework.");

    // 3. Student Submission
    $subRes = $hwService->submitStudentAssignment(
        $stdA1,
        $tenantA,
        $hwId,
        'https://example.invalid/report.pdf',
        'My comprehensive research report is attached.',
        null
    );
    acad_test_assert(($subRes['success'] ?? false) === true, "Student assignment submission failed: " . ($subRes['message'] ?? ''));

    // Verify submission row
    $stmt = $conn->prepare("SELECT id, status, submission_link FROM homework_submissions WHERE homework_id = ? AND student_id = ?");
    $stmt->bind_param('ii', $hwId, $stdA1);
    $stmt->execute();
    $subRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    acad_test_assert($subRow !== null, "Submission record not found in database.");
    $subId = (int)$subRow['id'];
    acad_test_assert($subRow['status'] === 'submitted', "Initial submission status must be 'submitted'.");

    // 4. Teacher Grading
    acad_test_assert(!$hwService->updateSubmissionGrade($subId, $hwId, 'approved', 'A+', '')['success'], 'Non-numeric assignment grade accepted.');
    $gradeRes = $hwService->updateSubmissionGrade($subId, $hwId, 'approved', '95', 'Outstanding work and methodology.');
    acad_test_assert(($gradeRes['success'] ?? false) === true, "Submission grading failed.");

    $stmt = $conn->prepare("SELECT status, grade, feedback FROM homework_submissions WHERE id = ?");
    $stmt->bind_param('i', $subId);
    $stmt->execute();
    $gradedRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    acad_test_assert($gradedRow['status'] === 'approved', "Submission status must be updated to 'approved'.");
    acad_test_assert($gradedRow['grade'] === '95', "Submission grade must be 95.");
    echo "  [PASS] Homework created for active subject, student submission recorded, and teacher graded\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 6: Online Class Scheduling Lifecycle
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 6: Online Class Scheduling Lifecycle ---\n";
    $onlineService = new OnlineClassService($conn, $tenantA, $sessA, $adminUserA);

    $classDate = date('Y-m-d', strtotime('+2 days'));
    $startTime = '10:00:00';
    $duration = 45;

    // 1. Schedule Valid Live Class
    $livePayload = [
        'title'            => 'Science Live Lab Demonstration',
        'class_name'       => $classA,
        'section'          => $secA,
        'dept_tech'        => $deptA . '_' . $techA,
        'subject_id'       => $activeSubjId,
        'class_date'       => $classDate,
        'start_time'       => '10:00',
        'duration_minutes' => 45,
        'platform'         => 'gmeet',
        'meeting_url'      => 'https://meet.google.com/abc-defg-hij'
    ];
    $liveRes = $onlineService->scheduleOnlineClass($livePayload, [$techA], true);
    acad_test_assert(($liveRes['success'] ?? false) === true, "Failed to schedule live class: " . ($liveRes['message'] ?? ''));
    $liveClassId = (int)($liveRes['id'] ?? 0);
    acad_test_assert($liveClassId > 0, "Live class ID must be positive.");

    // 2. Reject Past Date
    $pastPayload = $livePayload;
    $pastPayload['class_date'] = '2020-01-01';
    $pastRes = $onlineService->scheduleOnlineClass($pastPayload, [$techA], true);
    acad_test_assert(($pastRes['success'] ?? false) === false, "Past date must be rejected for online class.");

    // 3. Reject Out-of-Bounds Duration (< 5m or > 480m)
    $shortPayload = $livePayload;
    $shortPayload['duration_minutes'] = 3;
    $shortRes = $onlineService->scheduleOnlineClass($shortPayload, [$techA], true);
    acad_test_assert(($shortRes['success'] ?? false) === false, "Duration < 5m must be rejected.");

    // 4. Reject Archived Subject
    $archivedPayload = $livePayload;
    $archivedPayload['subject_id'] = $archivedSubjId;
    $archivedLiveRes = $onlineService->scheduleOnlineClass($archivedPayload, [$techA], true);
    acad_test_assert(($archivedLiveRes['success'] ?? false) === false, "Archived subject must be rejected for online classes.");

    // 5. Test Overlapping Schedule Rejection
    $overlapRes = $onlineService->scheduleOnlineClass($livePayload, [$techA], true);
    acad_test_assert(($overlapRes['success'] ?? false) === false, "Overlapping online class must be rejected.");

    // 6. Test Delete Online Class
    $tempPayload = $livePayload;
    $tempPayload['start_time'] = '14:00';
    $tempRes = $onlineService->scheduleOnlineClass($tempPayload, [$techA], true);
    acad_test_assert(($tempRes['success'] ?? false) === true, "Failed to schedule temp online class.");
    $tempId = (int)$tempRes['id'];
    $delRes = $onlineService->deleteOnlineClass($tempId);
    acad_test_assert(($delRes['success'] ?? false) === true, "Failed to delete online class.");

    $chkDel = $conn->query("SELECT id FROM online_classes WHERE id = {$tempId}");
    acad_test_assert($chkDel->num_rows === 0, "Online class row must be deleted from database.");
    echo "  [PASS] Online class scheduled, duration/past date/archived/overlap guards enforced, and deleted\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 7: Quiz Management & Question Banking
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 7: Quiz Management & Question Banking ---\n";
    $quizService = new QuizService($conn, $tenantA, $sessA, $adminUserA);

    $conn->query("SET time_zone = '" . date('P') . "'");
    $qStart = new DateTimeImmutable('+5 minutes');
    $qEnd = new DateTimeImmutable('+2 hours');

    $quizData = [
        'title'              => 'Science MCQ Assessment ' . $suffix,
        'description'        => 'Weekly chapter test',
        'class_name'         => $classA,
        'section'            => $secA,
        'subject_id'         => $activeSubjId,
        'technology_id'      => $techA,
        'department_id'      => $deptA,
        'start_time'         => $qStart->format('Y-m-d H:i:s'),
        'end_time'           => $qEnd->format('Y-m-d H:i:s'),
        'duration_minutes'   => 30,
        'passing_percentage' => 50,
        'total_marks'        => 20.0,
        'shuffle_questions'  => 1,
        'shuffle_options'    => 1,
        'violation_limit'    => 2
    ];

    $questions = [
        [
            'question_text' => 'What is the chemical symbol for water?',
            'option_a'      => 'H2O',
            'option_b'      => 'CO2',
            'option_c'      => 'NaCl',
            'option_d'      => 'O2',
            'correct_option'=> 'A',
            'marks'         => 10.0
        ],
        [
            'question_text' => 'Which planet is closest to the sun?',
            'option_a'      => 'Venus',
            'option_b'      => 'Mercury',
            'option_c'      => 'Mars',
            'option_d'      => 'Jupiter',
            'correct_option'=> 'B',
            'marks'         => 10.0
        ]
    ];

    // Test past start time rejection
    $pastQuiz = $quizData;
    $pastQuiz['start_time'] = date('Y-m-d H:i:s', strtotime('-10 minutes'));
    $pastRejected = false;
    try {
        $quizService->saveQuiz($pastQuiz, $questions);
    } catch (Exception $e) {
        $pastRejected = true;
    }
    acad_test_assert($pastRejected, "Quiz with past start time must be rejected.");

    $quizId = $quizService->saveQuiz($quizData, $questions);
    acad_test_assert($quizId > 0, "Failed to create quiz with question bank.");

    // Activate quiz window for attempt testing using PHP's current timestamp
    $activeStart = date('Y-m-d H:i:s', strtotime('-10 minutes'));
    $conn->query("UPDATE quizzes SET start_time = '{$activeStart}' WHERE id = {$quizId}");

    // Verify Questions
    $savedQuestions = $quizService->getQuizQuestions($quizId);
    acad_test_assert(count($savedQuestions) === 2, "Expected 2 saved questions.");
    acad_test_assert($savedQuestions[0]['correct_option'] === 'A', "Q1 correct option mismatch.");
    acad_test_assert($savedQuestions[1]['correct_option'] === 'B', "Q2 correct option mismatch.");

    // Reject Quiz with Archived Subject
    $archivedQuizData = $quizData;
    $archivedQuizData['subject_id'] = $archivedSubjId;
    $archivedQuizData['title'] = 'History Quiz ' . $suffix;
    $archivedRejected = false;
    try {
        $quizService->saveQuiz($archivedQuizData, $questions);
    } catch (Exception $e) {
        $archivedRejected = true;
    }
    acad_test_assert($archivedRejected, "Archived subject must be rejected when creating quizzes.");
    echo "  [PASS] Quiz created with 2 questions synchronized in ACID transaction; archived subject rejected\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 8: Quiz Exam Room Attempt & Anti-Cheat Engine
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 8: Quiz Exam Room Attempt & Anti-Cheat Engine ---\n";
    // 1. Attempt 1 for Student 1: Test Autosave and Proctor Violations
    $attempt1 = $quizService->startOrResumeAttempt($quizId, $stdA1);
    $att1Id = (int)($attempt1['attempt']['id'] ?? 0);
    acad_test_assert($att1Id > 0, "Failed to start quiz attempt for Student 1: " . json_encode($attempt1));

    $q1Id = (int)$savedQuestions[0]['id'];
    $q2Id = (int)$savedQuestions[1]['id'];

    // Autosave answer Q1 = 'A'
    $ansRes = $quizService->saveQuestionAnswer($att1Id, $stdA1, $q1Id, 'A');
    acad_test_assert(($ansRes['status'] ?? '') === 'success', "Failed to autosave question answer.");

    // Anti-Cheat: Record 2 Tab-Switch Violations (schema limit = 2)
    $v1 = $quizService->recordViolation($att1Id, $stdA1);
    acad_test_assert((int)$v1['violations_count'] === 1 && $v1['disqualified'] === false, "Violation 1 mismatch.");

    $v2 = $quizService->recordViolation($att1Id, $stdA1);
    acad_test_assert((int)$v2['violations_count'] === 2 && $v2['disqualified'] === true, "Violation 2 must trigger disqualification.");

    // Check DB status for Attempt 1
    $stmt = $conn->prepare("SELECT status, completion_reason FROM quiz_attempts WHERE id = ?");
    $stmt->bind_param('i', $att1Id);
    $stmt->execute();
    $att1Row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    acad_test_assert(($att1Row['status'] ?? '') === 'completed', "Attempt 1 status must be 'completed' after violation threshold.");
    acad_test_assert(($att1Row['completion_reason'] ?? '') === 'disqualified', "Attempt 1 must retain the disqualification completion reason.");

    // 2. Attempt 2 for Student 2: Test Auto-Grading & Review
    $attempt2 = $quizService->startOrResumeAttempt($quizId, $stdA2);
    $att2Id = (int)($attempt2['attempt']['id'] ?? 0);
    acad_test_assert($att2Id > 0, "Failed to start quiz attempt for Student 2.");

    // Q1 = 'A' (correct, 10 marks), Q2 = 'A' (incorrect, 0 marks)
    $quizService->saveQuestionAnswer($att2Id, $stdA2, $q1Id, 'A');
    $quizService->saveQuestionAnswer($att2Id, $stdA2, $q2Id, 'A');

    $submitRes = $quizService->submitQuizAttempt($att2Id, $stdA2);
    acad_test_assert(($submitRes['status'] ?? '') === 'success', "Failed to submit quiz attempt.");
    acad_test_assert(abs((float)$submitRes['score'] - 10.0) < 0.01, "Auto-graded score must be 10.0.");

    // Verify Review Object
    $review = $quizService->getStudentAttemptReview($att2Id, $stdA2);
    acad_test_assert($review !== null, "Failed to retrieve student attempt review.");
    acad_test_assert(($review['subject_name'] ?? '') === $subjNameActive, "Review subject name mismatch.");
    acad_test_assert(abs((float)$review['score'] - 10.0) < 0.01, "Review score mismatch.");
    echo "  [PASS] Proctor violations tracked, disqualification triggered, and auto-grading verified\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 9: Historical Archived-Subject Visibility
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 9: Historical Archived-Subject Visibility ---\n";
    // Now archive the Science subject
    $archiveStmt = $conn->prepare("UPDATE subjects SET is_archived = 1, archived_at = NOW() WHERE id = ? AND institution_id = ?");
    $archiveStmt->bind_param('ii', $activeSubjId, $tenantA);
    $archiveStmt->execute();
    $archiveStmt->close();

    // 1. Homework List retains subject name
    $hwList = $hwService->getHomeworkList(1, 20, $classA);
    $foundHw = false;
    foreach (($hwList['items'] ?? []) as $h) {
        if ((int)$h['id'] === $hwId) {
            $foundHw = true;
            acad_test_assert(($h['subject_name'] ?? '') === $subjNameActive, "Archived subject name must remain visible in homework list.");
        }
    }
    acad_test_assert($foundHw, "Historical homework assignment not found in homework list.");

    // 2. Online Class List retains subject name
    $classList = $onlineService->getOnlineClassesList(1, 20, $classA);
    $foundClass = false;
    foreach (($classList['items'] ?? []) as $c) {
        if ((int)$c['id'] === $liveClassId) {
            $foundClass = true;
            acad_test_assert(($c['subject_name'] ?? '') === $subjNameActive, "Archived subject name must remain visible in live classes list.");
        }
    }
    acad_test_assert($foundClass, "Historical live class not found in online classes list.");

    // 3. Quiz List retains subject name
    $quizzesList = $quizService->getQuizzesList(['class_name' => $classA]);
    $foundQuiz = false;
    foreach (($quizzesList['quizzes'] ?? []) as $q) {
        if ((int)$q['id'] === $quizId) {
            $foundQuiz = true;
            acad_test_assert(($q['subject_name'] ?? '') === $subjNameActive, "Archived subject name must remain visible in quiz list.");
        }
    }
    acad_test_assert($foundQuiz, "Historical quiz not found in quiz list.");

    // 4. Student Performance Dossier retains archived subject and grades
    $histDossier = PerformanceService::getStudentPerformanceDossier($conn, $stdA1, $tenantA);
    acad_test_assert($histDossier !== null, "Failed to retrieve historical dossier.");
    $foundHistSubj = false;
    foreach ($histDossier['subject_perf'] as $sp) {
        if (($sp['subject_name'] ?? '') === $subjNameActive) {
            $foundHistSubj = true;
            acad_test_assert(abs((float)$sp['avg_percentage'] - 88.0) < 0.01, "Archived subject grade preserved.");
        }
    }
    acad_test_assert($foundHistSubj, "Archived subject must remain visible in student performance dossier.");

    // 5. Performance History & Portal retains archived subject
    $perfOverview = PerformanceService::getStudentPerformanceOverview($conn, $stdA1, $tenantA);
    acad_test_assert(!empty($perfOverview['exams']), "Performance overview exam list must not be empty.");
    acad_test_assert(($perfOverview['exams'][0]['subject_name'] ?? '') === $subjNameActive, "Performance overview must preserve archived subject name.");
    acad_test_assert(abs((float)$perfOverview['exams'][0]['marks'] - 88.0) < 0.01, "Performance overview marks mismatch.");

    $portalOverview = PerformanceService::getStudentPortalPerformance($conn, $stdA1);
    acad_test_assert(!empty($portalOverview['exams']), "Student portal exam history must not be empty.");
    acad_test_assert(($portalOverview['exams'][0]['subject_name'] ?? '') === $subjNameActive, "Student portal must preserve archived subject name.");

    $exportData = PerformanceService::getPerformanceExportData($conn, $tenantA, [
        'session_id' => $sessA,
        'class_name' => $classA
    ]);
    acad_test_assert(($exportData['success'] ?? false) === true, "Export data retrieval failed.");
    $foundExportRow = false;
    foreach (($exportData['rows'] ?? []) as $row) {
        if ((int)($row['id'] ?? 0) === $stdA1) {
            $foundExportRow = true;
            acad_test_assert((int)($row['exams_taken'] ?? 0) >= 1, "Export data must record exams taken.");
        }
    }
    acad_test_assert($foundExportRow, "Student record missing from performance export.");

    $examHistory = PerformanceService::getStudentExamHistory($conn, $tenantA, $stdA1);
    acad_test_assert(!empty($examHistory), "Exam history must not be empty.");
    acad_test_assert(($examHistory[0]['subject_name'] ?? '') === $subjNameActive, "Exam history must preserve archived subject name.");
    echo "  [PASS] Archived subject remains fully visible across homework, online classes, quizzes, dossiers, and exports\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 10: Multi-Tenant & Restricted Program Isolation
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 10: Multi-Tenant & Restricted Program Isolation ---\n";
    // 1. Cross-Tenant Homework Submission
    $crossHw = $hwService->submitStudentAssignment($stdB, $tenantA, $hwId, 'https://evil.invalid', 'Cross-tenant breach', null);
    acad_test_assert(($crossHw['success'] ?? true) === false, "Cross-tenant student must be rejected from submitting homework.");

    // 2. Cross-Tenant Quiz Attempt
    $crossAttempt = $quizService->startOrResumeAttempt($quizId, $stdB);
    acad_test_assert(($crossAttempt['status'] ?? '') === 'error', "Cross-tenant student must be rejected from taking tenant A quiz: " . ($crossAttempt['message'] ?? ''));

    // 3. Cross-Tenant Performance Marks Entry
    $crossMarks = $studentServiceA->saveBulkPerformanceConfigurable($eventId, [$stdB => 95.0], $emailA);
    $chkStmt = $conn->prepare("SELECT id FROM performance WHERE assessment_event_id = ? AND student_id = ?");
    $chkStmt->bind_param('ii', $eventId, $stdB);
    $chkStmt->execute();
    $bRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    acad_test_assert($bRow === null, "Cross-tenant student score must never be inserted into performance.");

    // 4. Foreign Event Roster
    $foreignRoster = PerformanceService::getEventRoster($conn, $tenantB, $sessB, $eventId, [], true);
    acad_test_assert(empty($foreignRoster), "Foreign tenant must receive empty roster for Tenant A event.");

    // 5. Cross-Tenant Scheme Resolution (Fail-Closed)
    $crossScheme = GradingEngine::resolveScheme($conn, $stdB, $tenantA, $sessA);
    acad_test_assert($crossScheme === null, "Foreign tenant student must return null scheme in tenant A (fail-closed).");

    echo "  [PASS] Cross-tenant mutations and foreign entity queries strictly rejected fail-closed\n";

    echo "\n🎉 ALL 10 ACADEMIC OPERATIONS & PERFORMANCE LIFECYCLE CASES PASSED SUCCESSFULLY!\n";

} catch (Throwable $e) {
    echo "\nTEST EXCEPTION: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo $e->getTraceAsString() . "\n";
    $exitCode = 1;
} finally {
    // ─────────────────────────────────────────────────────────────────────────
    // GUARANTEED TEARDOWN
    // ─────────────────────────────────────────────────────────────────────────
    if ($tenantA > 0) {
        $conn->query("DELETE FROM quiz_answers WHERE attempt_id IN (SELECT id FROM quiz_attempts WHERE quiz_id IN (SELECT id FROM quizzes WHERE institution_id = {$tenantA}))");
        $conn->query("DELETE FROM quiz_attempts WHERE quiz_id IN (SELECT id FROM quizzes WHERE institution_id = {$tenantA})");
        $conn->query("DELETE FROM quiz_questions WHERE quiz_id IN (SELECT id FROM quizzes WHERE institution_id = {$tenantA})");
        $conn->query("DELETE FROM quizzes WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM online_classes WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM homework_submissions WHERE homework_id IN (SELECT id FROM homework WHERE institution_id = {$tenantA})");
        $conn->query("DELETE FROM homework WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM performance WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM assessment_events WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM grading_categories WHERE scheme_id IN (SELECT id FROM grading_schemes WHERE institution_id = {$tenantA})");
        $conn->query("DELETE FROM grading_schemes WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM subjects WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM students WHERE institution_id = {$tenantA}");
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE institution_id=?');
        $stmt->bind_param('i',$tenantA);
        $stmt->execute();
        $stmt->close();
        $conn->query("DELETE FROM users WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = {$tenantA})");
        $conn->query("DELETE FROM departments WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM institutions WHERE id = {$tenantA}");
    }
    if ($tenantB > 0) {
        $conn->query("DELETE FROM subjects WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM students WHERE institution_id = {$tenantB}");
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE institution_id=?');
        $stmt->bind_param('i',$tenantB);
        $stmt->execute();
        $stmt->close();
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM institutions WHERE id = {$tenantB}");
    }
}

exit($exitCode);
