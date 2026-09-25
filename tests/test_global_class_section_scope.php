<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/TimetableService.php';
require_once __DIR__ . '/../includes/StudentService.php';

function global_scope_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$institutionId = 0;
$sessionIds = [];
$exitCode = 0;
$suffix = strtoupper(bin2hex(random_bytes(4)));
$className = 'E2E_TEST Global Class ' . $suffix;
$sectionName = 'A';

try {
    $email = 'global-class-' . strtolower($suffix) . '@example.invalid';
    $name = 'E2E_TEST Global Class Institute ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $name, $email);
    global_scope_assert($stmt->execute(), 'Could not create test institution.');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    foreach (['Previous', 'Current'] as $index => $label) {
        $sessionName = "E2E_TEST $label $suffix";
        $active = $index === 1 ? 1 : 0;
        $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('issi', $institutionId, $sessionName, $sessionName, $active);
        global_scope_assert($stmt->execute(), 'Could not create academic session.');
        $sessionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    foreach ($sessionIds as $index => $sessionId) {
        $roll = 'GLOBAL-' . $suffix . '-' . $index;
        $studentName = 'E2E_TEST Global Student ' . $index;
        $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, '', 'active')");
        $stmt->bind_param('iisss', $institutionId, $sessionId, $roll, $studentName, $className);
        global_scope_assert($stmt->execute(), 'Could not create cross-session student fixture.');
        $stmt->close();
    }

    $service = new TimetableService($conn, $institutionId, $sessionIds[1]);
    $created = $service->createClassSection($className, $sectionName, 1);
    global_scope_assert(($created['status'] ?? '') === 'success', 'Global class/section creation failed.');
    global_scope_assert((int)($created['assigned_students'] ?? 0) === 2, 'First global section did not assign unsectioned students across sessions.');

    foreach ($sessionIds as $sessionId) {
        $studentOptions = (new StudentService($conn, $institutionId, $sessionId))->getFilterOptions([], false);
        global_scope_assert(in_array($className, $studentOptions['classes'], true), 'Configured class missing from a session student dropdown.');
        global_scope_assert(in_array($sectionName, $studentOptions['class_sections'][$className] ?? [], true), 'Configured section missing from a session student dropdown.');

        $sessionService = new TimetableService($conn, $institutionId, $sessionId);
        global_scope_assert(in_array($className, $sessionService->getFilterOptions()['classes'], true), 'Configured class missing from a session timetable dropdown.');
        global_scope_assert(in_array($sectionName, $sessionService->getSectionsForClass($className, false, [], 0, $sessionId), true), 'Configured section missing from a session timetable dropdown.');
        $subjectOptions = $sessionService->getSubjectDropdownData(null, 'institution_admin');
        global_scope_assert(in_array($className, $subjectOptions['all_classes'], true), 'Configured class missing from a session subject dropdown.');
        global_scope_assert(in_array($sectionName, $subjectOptions['all_sections'], true), 'Configured section missing from a session subject dropdown.');
    }

    global_scope_assert(($service->removeClassSectionSetup($className, $sectionName)['status'] ?? '') === 'error', 'Global section removal ignored students in another session.');
    echo "Global class and section scope checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    if ($institutionId > 0) {
        foreach (['students', 'academic_class_sections', 'academic_classes', 'academic_sessions', 'institutions'] as $table) {
            $column = $table === 'institutions' ? 'id' : 'institution_id';
            $stmt = $conn->prepare("DELETE FROM `$table` WHERE `$column` = ?");
            $stmt->bind_param('i', $institutionId);
            $stmt->execute();
            $stmt->close();
        }
    }
}

exit($exitCode);
