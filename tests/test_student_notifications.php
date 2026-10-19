<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentNotificationService.php';

function notification_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$institutionId = 0;
$academicClassId = 0;
$sessionIds = [];
$studentIds = [];
$exitCode = 0;
$suffix = strtoupper(bin2hex(random_bytes(4)));

try {
    $name = 'E2E_TEST Notifications ' . $suffix;
    $email = 'e2e-notifications-' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
    $stmt->bind_param('ss', $name, $email);
    notification_assert($stmt->execute(), 'Could not create test institution.');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $class = 'E2E_TEST_CLASS_' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $stmt->bind_param('is', $institutionId, $class);
    notification_assert($stmt->execute(), 'Could not create notification test class: ' . $stmt->error);
    $academicClassId = (int)$stmt->insert_id;
    $stmt->close();

    foreach (['Older', 'Latest'] as $label) {
        $sessionName = 'E2E_TEST_' . $label . '_' . $suffix;
        $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
        $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
        notification_assert($stmt->execute(), 'Could not create notification test session: ' . $stmt->error);
        $sessionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    foreach ([['A', 'Target'], ['B', 'Other']] as [$section, $label]) {
        $roll = 'E2E_' . $section . '_' . $suffix;
        $studentName = 'E2E_TEST ' . $label . ' ' . $suffix;
        $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, 991, ?, ?, ?, ?, 'active')");
        $stmt->bind_param('issss', $institutionId, $roll, $studentName, $class, $section);
        notification_assert($stmt->execute(), 'Could not create test student: ' . $stmt->error);
        $studentIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $service = new StudentNotificationService($conn, $institutionId);
    $audience = ['class_name' => 'E2E_TEST_CLASS_' . $suffix, 'section' => 'A'];
    $service->notifyAudience('homework', 987654, 'E2E_TEST Homework', 'Due tomorrow', 'homework', $audience, 991);
    $service->notifyAudience('homework', 987654, 'E2E_TEST Homework Updated', 'Due tomorrow', 'homework', $audience, 991);

    $targetRows = $service->getForStudent($studentIds[0]);
    notification_assert(count($targetRows) === 1, 'Duplicate notification was created.');
    notification_assert($targetRows[0]['title'] === 'E2E_TEST Homework Updated', 'Duplicate publish did not update the existing notification.');
    notification_assert($service->getUnreadCount($studentIds[0]) === 1, 'Unread count is incorrect.');
    notification_assert($service->getForStudent($studentIds[1]) === [], 'Notification leaked outside its audience.');
    notification_assert(!$service->markRead((int)$targetRows[0]['id'], $studentIds[1]), 'Another student marked the notification read.');
    notification_assert($service->markRead((int)$targetRows[0]['id'], $studentIds[0]), 'Owner could not mark the notification read.');
    notification_assert($service->getUnreadCount($studentIds[0]) === 0, 'Read notification remains unread.');
    $replacementAudience = ['class_name' => 'E2E_TEST_CLASS_' . $suffix, 'section' => 'B'];
    $service->replaceAudience('homework', 987654, 'E2E_TEST Reassigned', 'Due next week', 'homework', $replacementAudience, 991);
    notification_assert($service->getForStudent($studentIds[0]) === [], 'Old audience retained a reassigned notification.');
    notification_assert(count($service->getForStudent($studentIds[1])) === 1, 'New audience did not receive the reassigned notification.');
    notification_assert($service->markAllRead($studentIds[1]) === 1, 'Mark all did not update the unread notification.');
    notification_assert($service->getUnreadCount($studentIds[1]) === 0, 'Mark all left an unread notification behind.');
    $notificationId = (int)$service->getForStudent($studentIds[1])[0]['id'];
    $stmt = $conn->prepare("UPDATE student_notifications SET read_at = DATE_SUB(NOW(), INTERVAL 91 DAY) WHERE id = ?");
    $stmt->bind_param('i', $notificationId);
    $stmt->execute();
    $stmt->close();
    notification_assert($service->countReadOlderThan(90) === 1, 'Retention preview did not find the old read notification.');
    notification_assert($service->deleteReadOlderThan(90) === 1, 'Retention cleanup did not delete the old read notification.');
    $service->notifyAudience('homework', 987654, 'E2E_TEST Unread', 'Still current', 'homework', $replacementAudience, 991);
    notification_assert($service->deleteReadOlderThan(90) === 0, 'Retention cleanup deleted an unread notification.');
    $service->deleteBySource('homework', 987654);
    notification_assert($service->getForStudent($studentIds[1]) === [], 'Source cleanup left notifications behind.');
    $service->notifyAudience('announcement', 456789, 'E2E_TEST Announcement', 'Class notice', 'announcements', ['class_name' => 'E2E_TEST_CLASS_' . $suffix]);
    notification_assert(count($service->getForStudent($studentIds[0])) === 1, 'Class announcement did not reach its student audience.');
    notification_assert(count($service->getForStudent($studentIds[1])) === 1, 'Class announcement did not reach the other section in its class.');
    notification_assert($service->getUnreadCountBySource($studentIds[0], 'announcement') === 1, 'Announcement unread count is incorrect.');
    $service->notifyAudience('homework', 987655, 'E2E_TEST Other Notice', 'Can be bulk-read', 'homework', ['class_name' => 'E2E_TEST_CLASS_' . $suffix, 'section' => 'A']);
    notification_assert($service->markAllRead($studentIds[0], 'announcement') === 1, 'Bulk read did not update the non-announcement notification.');
    notification_assert($service->getUnreadCountBySource($studentIds[0], 'announcement') === 1, 'Bulk read incorrectly cleared a mandatory announcement acknowledgement.');
    $service->deleteBySource('homework', 987655);
    $announcementRows = $service->getForStudent($studentIds[0]);
    notification_assert($service->markRead((int)$announcementRows[0]['id'], $studentIds[0]), 'Student could not mark an announcement notification read.');
    notification_assert($service->getUnreadCountBySource($studentIds[0], 'announcement') === 0, 'Announcement badge remains after reading announcements.');
    notification_assert($service->getUnreadCountBySource($studentIds[1], 'announcement') === 1, 'One student changed another student\'s announcement count.');
    $service->deleteBySource('announcement', 456789);

    $olderAdmissionKey = 'E2E_TEST_NOTIFY_OLD_' . $suffix;
    $latestAdmissionKey = 'E2E_TEST_NOTIFY_NEW_' . $suffix;
    $olderRoll = 'E2E_NOTIFY_OLD_' . $suffix;
    $latestRoll = 'E2E_NOTIFY_NEW_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, academic_class_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key) VALUES (?, ?, ?, ?, 0, ?, ?, ?, 'regular', 'Morning', 'active', CURDATE(), ?)");
    $section = 'A';
    $stmt->bind_param('iisiisss', $institutionId, $studentIds[0], $olderRoll, $sessionIds[0], $academicClassId, $class, $section, $olderAdmissionKey);
    notification_assert($stmt->execute(), 'Could not create older notification admission: ' . $stmt->error);
    $section = 'B';
    $stmt->bind_param('iisiisss', $institutionId, $studentIds[0], $latestRoll, $sessionIds[1], $academicClassId, $class, $section, $latestAdmissionKey);
    notification_assert($stmt->execute(), 'Could not create latest notification admission: ' . $stmt->error);
    $stmt->close();
    $notifiedStudents = $service->notifyAcademicAudience('quiz', 765432, 'E2E_TEST Quiz', 'Canonical audience only', 'quizzes', ['class_name' => $class, 'section' => 'A'], $sessionIds[0]);
    notification_assert($notifiedStudents === 0, 'Empty canonical academic audience reported notification writes.');
    $canonicalCount = (int)$conn->query("SELECT COUNT(*) FROM student_notifications WHERE institution_id = {$institutionId} AND student_id = {$studentIds[0]} AND source_type = 'quiz' AND source_id = 765432")->fetch_row()[0];
    notification_assert($canonicalCount === 0, 'Academic notification used an older session-matching admission instead of the latest active admission.');

    echo "Student notification checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($institutionId > 0) {
        $stmt = $conn->prepare('DELETE FROM student_notifications WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM student_admissions WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM students WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        if ($academicClassId > 0) {
            $stmt = $conn->prepare('DELETE FROM academic_classes WHERE id = ? AND institution_id = ?');
            $stmt->bind_param('ii', $academicClassId, $institutionId);
            $stmt->execute();
            $stmt->close();
        }
        $stmt = $conn->prepare('DELETE FROM academic_sessions WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
