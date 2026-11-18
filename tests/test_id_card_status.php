<?php
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/IdCardService.php';

$row = $conn->query('SELECT s.institution_id, s.id AS session_id FROM academic_sessions s WHERE s.institution_id > 0 LIMIT 1')->fetch_assoc();
if (!$row) {
    echo "SKIP: no academic session available\n";
    exit(0);
}
$instId = (int)$row['institution_id'];
$sessionId = (int)$row['session_id'];
$conn->begin_transaction();
try {
    $roll = 'DEV_TEST_ID_CARD_' . bin2hex(random_bytes(5));
    $insert = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, status) VALUES (?, ?, ?, 'DEV_TEST_ID_CARD', 'active')");
    $insert->bind_param('iis', $instId, $sessionId, $roll);
    $insert->execute();
    $studentId = (int)$conn->insert_id;
    $insert->close();

    $unmarked = IdCardService::countStudents($conn, $instId, 0, 0, $sessionId, '', '', 'unmarked');
    $printed = IdCardService::countStudents($conn, $instId, 0, 0, $sessionId, '', '', 'printed');
    if (!$unmarked['success'] || !$printed['success']) throw new RuntimeException('Could not count card statuses.');
    $mark = $conn->prepare("INSERT INTO student_id_card_status (institution_id, student_id, session_id, status, updated_by) VALUES (?, ?, ?, 'printed', 'DEV_TEST_ID_CARD')");
    $mark->bind_param('iii', $instId, $studentId, $sessionId);
    $mark->execute();
    $mark->close();
    $after = IdCardService::countStudents($conn, $instId, 0, 0, $sessionId, '', '', 'printed');
    $unmarkedAfter = IdCardService::countStudents($conn, $instId, 0, 0, $sessionId, '', '', 'unmarked');
    if (!$after['success'] || $after['count'] !== $printed['count'] + 1 || $unmarkedAfter['count'] !== $unmarked['count'] - 1) {
        throw new RuntimeException('Printed filter did not include the marked student.');
    }
    $roster = IdCardService::loadStudents($conn, $instId, [], 0, 0, $sessionId, '', '', '', 'printed');
    if (!$roster['success'] || !str_contains($roster['html'], $roll) || !str_contains($roster['html'], 'Printed')) {
        throw new RuntimeException('Printed roster did not show the marked student.');
    }
    $deliver = $conn->prepare("UPDATE student_id_card_status SET status = 'delivered' WHERE institution_id = ? AND student_id = ?");
    $deliver->bind_param('ii', $instId, $studentId);
    $deliver->execute();
    $deliver->close();
    $printedAndDelivered = IdCardService::countStudents($conn, $instId, 0, 0, $sessionId, '', '', 'printed');
    $deliveredRoster = IdCardService::loadStudents($conn, $instId, [], 0, 0, $sessionId, '', '', '', 'delivered');
    if ($printedAndDelivered['count'] !== $after['count'] || !$deliveredRoster['success'] || !str_contains($deliveredRoster['html'], $roll)) {
        throw new RuntimeException('Delivered card should remain in printed results.');
    }
    $otherTenant = IdCardService::countStudents($conn, $instId + 1000000, 0, 0, $sessionId, '', '', 'printed');
    if (!$otherTenant['success'] || $otherTenant['count'] !== 0) {
        throw new RuntimeException('ID card status leaked across tenants.');
    }
    echo "PASS: unmarked, printed and delivered roster, tenant scope\n";
} finally {
    $conn->rollback();
}
