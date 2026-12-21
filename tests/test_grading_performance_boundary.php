<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/GradingSetupService.php';
require_once __DIR__ . '/../includes/StudentService.php';

function grading_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$sessionIds = [];
$academicClassIds = [];
$subjectIds = [];
$studentIds = [];
$schemeId = 0;
$categoryId = 0;
$eventId = 0;
$exitCode = 0;

try {
    foreach (['one', 'two'] as $label) {
        $name = 'E2E_TEST Grading ' . $label . ' ' . $suffix;
        $email = 'e2e-grading-' . $label . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $name, $email);
        grading_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    foreach ($institutionIds as $index => $institutionId) {
        $name = 'E2E Grade Session ' . $index . ' ' . $suffix;
        $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
        $stmt->bind_param('iss', $institutionId, $name, $name);
        grading_assert($stmt->execute(), 'Could not create test session.');
        $sessionIds[] = (int)$stmt->insert_id;
        $stmt->close();

        $className = 'E2E Grade';
        $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
        $stmt->bind_param('is', $institutionId, $className);
        grading_assert($stmt->execute(), 'Could not create test academic class: ' . $stmt->error);
        $academicClassId = (int)$stmt->insert_id;
        $academicClassIds[] = $academicClassId;
        $stmt->close();

        $subjectName = 'E2E Grade Subject ' . $index . ' ' . $suffix;
        $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, academic_class_id, section) VALUES (?, ?, 'E2E Grade', ?, 'A')");
        $stmt->bind_param('isi', $institutionId, $subjectName, $academicClassId);
        grading_assert($stmt->execute(), 'Could not create test subject: ' . $stmt->error);
        $subjectIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    [$firstInstitutionId, $secondInstitutionId] = $institutionIds;
    [$firstSessionId, $secondSessionId] = $sessionIds;
    [$firstSubjectId, $secondSubjectId] = $subjectIds;

    $actorEmail='e2e-actor-'.strtolower($suffix).'@example.invalid';
    $actorName='E2E_TEST_Officer_'.$suffix;
    $stmt=$conn->prepare("INSERT INTO users(institution_id,name,email,password,role) VALUES (?,?,?,'!','admin')");
    $stmt->bind_param('iss',$firstInstitutionId,$actorName,$actorEmail);
    grading_assert($stmt->execute(),'Missing grading actor');
    $actorId=(int)$stmt->insert_id;
    $stmt->close();

    $schemeName = 'E2E Grade Scheme ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO grading_schemes (institution_id, name, status) VALUES (?, ?, 'Active')");
    $stmt->bind_param('is', $firstInstitutionId, $schemeName);
    grading_assert($stmt->execute(), 'Could not create test grading scheme.');
    $schemeId = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO grading_categories (scheme_id, name, weight_percentage, aggregation_method) VALUES (?, 'E2E Category', 100, 'Simple Average')");
    $stmt->bind_param('i', $schemeId);
    grading_assert($stmt->execute(), 'Could not create test grading category.');
    $categoryId = (int)$stmt->insert_id;
    $stmt->close();

    $foreignSubject = GradingSetupService::createAssessmentEvent($conn, $firstInstitutionId, $categoryId, 'E2E Foreign Subject', $firstSessionId, $secondSubjectId, 100, '2026-08-30', $actorId);
    grading_assert(($foreignSubject['status'] ?? '') === 'error', 'Foreign subject was accepted for an assessment event.');

    $foreignSession = GradingSetupService::createAssessmentEvent($conn, $firstInstitutionId, $categoryId, 'E2E Foreign Session', $secondSessionId, $firstSubjectId, 100, '2026-08-30', $actorId);
    grading_assert(($foreignSession['status'] ?? '') === 'error', 'Foreign session was accepted for an assessment event.');

    $failedTitle='E2E_TEST_Unattributed_'.$suffix;
    $failure=GradingSetupService::createAssessmentEvent($conn,$firstInstitutionId,$categoryId,$failedTitle,$firstSessionId,$firstSubjectId,100,'2026-08-30',2147483647);
    grading_assert($failure['status']==='error','Unaudited assessment was accepted');
    $stmt=$conn->prepare('SELECT COUNT(*) FROM assessment_events WHERE institution_id=? AND title=?');
    $stmt->bind_param('is',$firstInstitutionId,$failedTitle);
    $stmt->execute();
    grading_assert((int)$stmt->get_result()->fetch_row()[0]===0,'Unaudited event survived rollback');
    $stmt->close();
    $created = GradingSetupService::createAssessmentEvent($conn, $firstInstitutionId, $categoryId, 'E2E Assessment ' . $suffix, $firstSessionId, $firstSubjectId, 100, '2026-08-30', $actorId);
    grading_assert(($created['status'] ?? '') === 'success', 'Valid assessment event was not created.');
    $stmt = $conn->prepare('SELECT id FROM assessment_events WHERE institution_id = ? AND title = ?');
    $eventTitle = 'E2E Assessment ' . $suffix;
    $stmt->bind_param('is', $firstInstitutionId, $eventTitle);
    $stmt->execute();
    $eventId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
    $stmt->close();
    grading_assert($eventId > 0, 'Created assessment event could not be found.');

    foreach ([[$firstInstitutionId, $firstSessionId, $academicClassIds[0], 'local'], [$secondInstitutionId, $secondSessionId, $academicClassIds[1], 'foreign']] as [$institutionId, $sessionId, $academicClassId, $label]) {
        $rollNo = 'E2E-GRADE-' . $label . '-' . $suffix;
        $studentName = 'E2E Grade Student ' . $label;
        $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, academic_class_id, section, status) VALUES (?, ?, ?, ?, 'E2E Grade', ?, 'A', 'active')");
        $stmt->bind_param('iissi', $institutionId, $sessionId, $rollNo, $studentName, $academicClassId);
        grading_assert($stmt->execute(), 'Could not create test student: ' . $stmt->error);
        $studentIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $studentService = new StudentService($conn, $firstInstitutionId, $firstSessionId);
    $saved = $studentService->saveBulkPerformanceConfigurable($eventId, [$studentIds[0] => 75, $studentIds[1] => 80], $actorEmail);
    grading_assert(($saved['status'] ?? '') === 'success', 'Saving valid marks failed.');

    $invalidSave=$studentService->saveBulkPerformanceConfigurable($eventId,[$studentIds[0]=>25],'E2E_TEST_missing_'.$suffix.'@example.invalid');
    grading_assert($invalidSave['status']==='error','Unaudited mark update was accepted');
    $stmt=$conn->prepare("SELECT marks FROM performance WHERE institution_id=? AND assessment_event_id=? AND student_id=?");
    $stmt->bind_param('iii',$firstInstitutionId,$eventId,$studentIds[0]);
    $stmt->execute();
    grading_assert((float)$stmt->get_result()->fetch_row()[0]===75.0,'Mark changed despite rejected audit');
    $stmt->close();
    $stmt=$conn->prepare("SELECT action_code FROM audit_events WHERE institution_id=? AND actor_user_id=? AND actor_category='admin'
        AND action_code IN ('ASSESSMENT_EVENT_CREATED','ASSESSMENT_MARKS_SAVED') ORDER BY action_code");
    $stmt->bind_param('ii',$firstInstitutionId,$actorId);
    $stmt->execute();
    grading_assert(array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC),'action_code')===
        ['ASSESSMENT_EVENT_CREATED','ASSESSMENT_MARKS_SAVED'],'Expected one attributed event and mark audit');
    $stmt->close();

    $stmt = $conn->prepare('SELECT student_id FROM performance WHERE assessment_event_id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $eventId, $firstInstitutionId);
    $stmt->execute();
    $savedStudentIds = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'student_id'));
    $stmt->close();
    grading_assert($savedStudentIds === [$studentIds[0]], 'Bulk marks accepted a student outside the event institution.');

    echo "Grading and performance boundary checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($eventId > 0) {
        $stmt = $conn->prepare('DELETE FROM performance WHERE assessment_event_id = ?');
        $stmt->bind_param('i', $eventId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM assessment_events WHERE id = ?');
        $stmt->bind_param('i', $eventId);
        $stmt->execute();
        $stmt->close();
    }
    if ($categoryId > 0) {
        $stmt = $conn->prepare('DELETE FROM grading_categories WHERE id = ?');
        $stmt->bind_param('i', $categoryId);
        $stmt->execute();
        $stmt->close();
    }
    if ($schemeId > 0) {
        $stmt = $conn->prepare('DELETE FROM grading_schemes WHERE id = ?');
        $stmt->bind_param('i', $schemeId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($studentIds as $studentId) {
        $stmt = $conn->prepare('DELETE FROM students WHERE id = ?');
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($subjectIds as $subjectId) {
        $stmt = $conn->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->bind_param('i', $subjectId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($academicClassIds as $academicClassId) {
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE id = ?');
        $stmt->bind_param('i', $academicClassId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($sessionIds as $sessionId) {
        $stmt = $conn->prepare('DELETE FROM academic_sessions WHERE id = ?');
        $stmt->bind_param('i', $sessionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($institutionIds as $institutionId) {
        foreach (['audit_events','admin_logs','users'] as $table) {
            $stmt=$conn->prepare("DELETE FROM $table WHERE institution_id=?");
            $stmt->bind_param('i',$institutionId);
            $stmt->execute();
            $stmt->close();
        }
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
