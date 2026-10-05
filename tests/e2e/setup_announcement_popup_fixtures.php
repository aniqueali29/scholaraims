<?php

require_once __DIR__ . '/../../connection/db_config.php';

$options = getopt('', ['action:', 'admin-email:', 'student-email:']);
$action = $options['action'] ?? '';
$email = trim((string)($options['admin-email'] ?? ''));
$studentEmail = trim((string)($options['student-email'] ?? ''));
$prefix = 'E2E_TEST Announcement Popup Browser';

if ($action === 'cleanup') {
    $stmt = $conn->prepare('SELECT id FROM announcements WHERE title LIKE ?');
    $like = $prefix . '%';
    $stmt->bind_param('s', $like);
    $stmt->execute();
    $ids = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id');
    $stmt->close();
    foreach ($ids as $id) {
        $id = (int)$id;
        $conn->query("DELETE FROM announcement_popup_acknowledgements WHERE announcement_id={$id}");
        $conn->query("DELETE FROM announcements WHERE id={$id}");
    }
    echo json_encode(['cleaned' => count($ids)]);
    exit;
}

if ($action !== 'seed' || $email === '') throw new RuntimeException('Seed requires an admin email.');
$cleanup = $conn->prepare('DELETE x FROM announcement_popup_acknowledgements x JOIN announcements a ON a.id=x.announcement_id WHERE a.title LIKE ?');
$like = $prefix . '%';
$cleanup->bind_param('s', $like);
$cleanup->execute();
$cleanup->close();
$cleanup = $conn->prepare('DELETE FROM announcements WHERE title LIKE ?');
$cleanup->bind_param('s', $like);
$cleanup->execute();
$cleanup->close();

$user = $conn->prepare('SELECT institution_id FROM users WHERE email=? LIMIT 1');
$user->bind_param('s', $email);
$user->execute();
$institutionId = (int)($user->get_result()->fetch_assoc()['institution_id'] ?? 0);
$user->close();
if ($institutionId <= 0) throw new RuntimeException('Admin test account was not found.');

$ids = [];
foreach ([['Urgent browser check', 'urgent'], ['Second browser check', 'warning']] as [$suffix, $priority]) {
    $title = $prefix . ' ' . $suffix;
    $message = str_repeat('This verifies the announcement remains readable inside the viewport. ', 18);
    $stmt = $conn->prepare("INSERT INTO announcements (institution_id, session_id, title, message, audience, target_class, priority, category, show_login_popup, popup_delay_seconds) VALUES (?, NULL, ?, ?, 'teachers', 'all', ?, 'General', 1, 5)");
    $stmt->bind_param('isss', $institutionId, $title, $message, $priority);
    if (!$stmt->execute()) throw new RuntimeException('Could not seed popup fixture.');
    $ids[] = (int)$stmt->insert_id;
    $stmt->close();
}

if ($studentEmail !== '') {
    $studentUser = $conn->prepare("SELECT institution_id FROM users WHERE email=? AND role='student' LIMIT 1");
    $studentUser->bind_param('s', $studentEmail);
    $studentUser->execute();
    $studentInstitutionId = (int)($studentUser->get_result()->fetch_assoc()['institution_id'] ?? 0);
    $studentUser->close();
    if ($studentInstitutionId <= 0) throw new RuntimeException('Student test account was not found.');
    $title = $prefix . ' Student browser check';
    $message = 'This popup is scoped to an active student account.';
    $stmt = $conn->prepare("INSERT INTO announcements (institution_id, session_id, title, message, audience, target_class, priority, category, show_login_popup, popup_delay_seconds) VALUES (?, NULL, ?, ?, 'students', 'all', 'info', 'General', 1, 5)");
    $stmt->bind_param('iss', $studentInstitutionId, $title, $message);
    if (!$stmt->execute()) throw new RuntimeException('Could not seed student popup fixture.');
    $ids[] = (int)$stmt->insert_id;
    $stmt->close();
}

echo json_encode(['institution_id' => $institutionId, 'ids' => $ids]);
