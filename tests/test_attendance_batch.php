<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AttendanceService.php';

function attendance_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$email = 'E2E_TEST_attendance_' . strtolower($suffix) . '@example.invalid';
$institutionId = 0;
$otherInstitutionId = 0;
$sessionId = 0;
$otherSessionId = 0;
$subjectId = 0;
$foreignSubjectId = 0;
$studentId = 0;
$otherStudentId = 0;
$exitCode = 0;

try {
    $insertInstitution = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $name = 'E2E_TEST Attendance ' . $suffix;
    $insertInstitution->bind_param('ss', $name, $email);
    $insertInstitution->execute();
    $institutionId = (int)$conn->insert_id;
    $insertInstitution->close();

    $otherEmail = 'E2E_TEST_attendance_other_' . strtolower($suffix) . '@example.invalid';
    $otherName = 'E2E_TEST Attendance Other ' . $suffix;
    $insertOther = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $insertOther->bind_param('ss', $otherName, $otherEmail);
    $insertOther->execute();
    $otherInstitutionId = (int)$conn->insert_id;
    $insertOther->close();

    $sessionName = 'E2E-' . $suffix;
    $session = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $session->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $session->execute();
    $sessionId = (int)$conn->insert_id;
    $session->close();

    $otherSessionName = 'E2E-OTHER-' . $suffix;
    $otherSession = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)');
    $otherSession->bind_param('iss', $institutionId, $otherSessionName, $otherSessionName);
    $otherSession->execute();
    $otherSessionId = (int)$conn->insert_id;
    $otherSession->close();

    $subjectName = 'E2E Attendance ' . $suffix;
    $subject = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section) VALUES (?, ?, 'E2E Test', 'A')");
    $subject->bind_param('is', $institutionId, $subjectName);
    $subject->execute();
    $subjectId = (int)$conn->insert_id;
    $subject->close();

    $foreignSubjectName = 'E2E Foreign ' . $suffix;
    $foreignSubject = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section) VALUES (?, ?, 'E2E Test', 'A')");
    $foreignSubject->bind_param('is', $otherInstitutionId, $foreignSubjectName);
    $foreignSubject->execute();
    $foreignSubjectId = (int)$conn->insert_id;
    $foreignSubject->close();

    $rollNo = 'E2E-ATT-' . $suffix;
    $student = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, 'Test Attendance Student', 'E2E Test', 'A', 'active')");
    $student->bind_param('iis', $institutionId, $sessionId, $rollNo);
    $student->execute();
    $studentId = (int)$conn->insert_id;
    $student->close();

    $otherRollNo = 'E2E-ATT-OTHER-' . $suffix;
    $otherStudent = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, 'Other Session Student', 'E2E Test', 'A', 'active')");
    $otherStudent->bind_param('iis', $institutionId, $otherSessionId, $otherRollNo);
    $otherStudent->execute();
    $otherStudentId = (int)$conn->insert_id;
    $otherStudent->close();

    $service = new AttendanceService($conn, $institutionId, $sessionId, 0);
    $date = date('Y-m-d');
    $first = $service->markAttendanceBatch($date, $subjectId, [$studentId => 'present'], [$studentId => 'E2E test']);
    attendance_assert(($first['success'] ?? false) === true && (int)($first['marked'] ?? 0) === 1, 'Initial attendance mark failed.');

    $second = $service->markAttendanceBatch($date, $subjectId, [$studentId => 'late']);
    attendance_assert(($second['success'] ?? false) === true, 'Attendance update failed.');
    $record = $conn->prepare('SELECT status FROM attendance WHERE institution_id = ? AND student_id = ? AND subject_id = ? AND date = ?');
    $record->bind_param('iiis', $institutionId, $studentId, $subjectId, $date);
    $record->execute();
    $status = $record->get_result()->fetch_assoc()['status'] ?? '';
    $record->close();
    attendance_assert($status === 'late', 'Duplicate attendance did not update the existing record.');

    $foreignSubject = $service->markAttendanceBatch($date, $foreignSubjectId, [$studentId => 'present']);
    attendance_assert(($foreignSubject['success'] ?? true) === false, 'A foreign institution subject was accepted.');

    $wrongSession = $service->markAttendanceBatch($date, $subjectId, [$otherStudentId => 'present']);
    attendance_assert(($wrongSession['success'] ?? true) === false, 'A student from another session was accepted.');

    echo "Attendance batch check passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    foreach ([[$institutionId, $subjectId], [$otherInstitutionId, $foreignSubjectId]] as [$instId, $subId]) {
        if ($subId > 0) {
            $deleteSubject = $conn->prepare('DELETE FROM subjects WHERE id = ? AND institution_id = ?');
            $deleteSubject->bind_param('ii', $subId, $instId);
            $deleteSubject->execute();
            $deleteSubject->close();
        }
    }
    foreach ([$institutionId, $otherInstitutionId] as $instId) {
        if ($instId > 0) {
            $deleteInstitution = $conn->prepare('DELETE FROM institutions WHERE id = ?');
            $deleteInstitution->bind_param('i', $instId);
            $deleteInstitution->execute();
            $deleteInstitution->close();
        }
    }
}

exit($exitCode);
