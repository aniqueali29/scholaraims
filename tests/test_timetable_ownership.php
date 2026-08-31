<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/TimetableService.php';

function timetable_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$sessionId = 0;
$subjectIds = [];
$staffIds = [];
$exitCode = 0;

try {
    foreach (['one', 'two'] as $index) {
        $name = 'E2E_TEST Timetable ' . $index . ' ' . $suffix;
        $email = 'e2e-timetable-' . $index . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
        $stmt->bind_param('ss', $name, $email);
        timetable_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    [$firstInstitutionId, $secondInstitutionId] = $institutionIds;

    $sessionName = 'E2E_TEST_TIMETABLE_' . $suffix;
    $sessionStmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $sessionStmt->bind_param('iss', $firstInstitutionId, $sessionName, $sessionName);
    timetable_assert($sessionStmt->execute(), 'Could not create test session.');
    $sessionId = (int)$sessionStmt->insert_id;
    $sessionStmt->close();

    $className = 'E2E Class ' . $suffix;
    foreach ([$firstInstitutionId, $secondInstitutionId] as $institutionId) {
        $subjectName = 'E2E Subject ' . $institutionId;
        $subjectStmt = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name) VALUES (?, ?, ?)');
        $subjectStmt->bind_param('iss', $institutionId, $subjectName, $className);
        timetable_assert($subjectStmt->execute(), 'Could not create test subject.');
        $subjectIds[] = (int)$subjectStmt->insert_id;
        $subjectStmt->close();

        $staffName = 'E2E Staff ' . $institutionId;
        $staffEmail = 'e2e-timetable-staff-' . $institutionId . '-' . strtolower($suffix) . '@example.invalid';
        $password = password_hash('E2E_TEST_not_used', PASSWORD_DEFAULT);
        $role = 'staff';
        $staffStmt = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)');
        $staffStmt->bind_param('issss', $institutionId, $staffName, $staffEmail, $password, $role);
        timetable_assert($staffStmt->execute(), 'Could not create test staff member.');
        $staffIds[] = (int)$staffStmt->insert_id;
        $staffStmt->close();
    }

    $service = new TimetableService($conn, $firstInstitutionId, $sessionId);
    $base = [
        'class_name' => $className,
        'day' => 'Monday',
        'start_time' => '09:00',
        'end_time' => '10:00',
    ];

    $foreignSubject = $service->saveSlot(0, 'E2E_TEST', $base + ['subject_id' => $subjectIds[1], 'staff_id' => $staffIds[0]]);
    timetable_assert(($foreignSubject['status'] ?? '') === 'error', 'Foreign subject was accepted into timetable.');

    $foreignStaff = $service->saveSlot(0, 'E2E_TEST', $base + ['subject_id' => $subjectIds[0], 'staff_id' => $staffIds[1]]);
    timetable_assert(($foreignStaff['status'] ?? '') === 'error', 'Foreign staff member was accepted into timetable.');

    $valid = $service->saveSlot(0, 'E2E_TEST', $base + ['subject_id' => $subjectIds[0], 'staff_id' => $staffIds[0]]);
    timetable_assert(($valid['status'] ?? '') === 'success', 'Valid timetable slot failed: ' . ($valid['message'] ?? 'Unknown error'));

    echo "Timetable ownership checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($institutionIds) {
        $placeholders = implode(',', array_fill(0, count($institutionIds), '?'));
        $types = str_repeat('i', count($institutionIds));
        $deleteTimetables = $conn->prepare("DELETE FROM timetables WHERE institution_id IN ($placeholders)");
        $deleteTimetables->bind_param($types, ...$institutionIds);
        $deleteTimetables->execute();
        $deleteTimetables->close();
    }
    foreach ($staffIds as $staffId) {
        $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
        $stmt->bind_param('i', $staffId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($subjectIds as $subjectId) {
        $stmt = $conn->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->bind_param('i', $subjectId);
        $stmt->execute();
        $stmt->close();
    }
    if ($sessionId > 0) {
        $stmt = $conn->prepare('DELETE FROM academic_sessions WHERE id = ?');
        $stmt->bind_param('i', $sessionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
