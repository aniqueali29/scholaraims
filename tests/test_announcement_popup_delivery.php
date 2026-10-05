<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AnnouncementService.php';
require_once __DIR__ . '/../includes/AnnouncementPopupService.php';

function popup_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtolower(bin2hex(random_bytes(4)));
$institutionIds = [];
$userIds = [];
$studentIds = [];
$announcementIds = [];
$exitCode = 0;

try {
    foreach (['primary', 'foreign'] as $label) {
        $name = 'E2E_TEST Popup ' . $label . ' ' . $suffix;
        $email = "e2e-popup-{$label}-{$suffix}@example.invalid";
        $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
        $stmt->bind_param('ss', $name, $email);
        popup_assert($stmt->execute(), 'Could not create popup test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    [$institutionId, $foreignInstitutionId] = $institutionIds;

    $createUser = static function(int $tenantId, string $role, string $name) use ($conn, $suffix, &$userIds): int {
        $email = strtolower(str_replace(' ', '-', $name)) . '-' . $suffix . '@example.invalid';
        $username = strtolower(str_replace(' ', '_', $name)) . '_' . $suffix;
        $password = password_hash('E2E_TEST_password', PASSWORD_DEFAULT);
        $stmt = $conn->prepare('INSERT INTO users (name, email, institution_id, password, username, role, is_verified, staff_status) VALUES (?, ?, ?, ?, ?, ?, 1, \'active\')');
        $stmt->bind_param('ssisss', $name, $email, $tenantId, $password, $username, $role);
        popup_assert($stmt->execute(), 'Could not create popup test user.');
        $id = (int)$stmt->insert_id;
        $stmt->close();
        $userIds[] = $id;
        return $id;
    };

    $staffUserId = $createUser($institutionId, 'staff', 'E2E_TEST Popup Staff');
    $studentUserId = $createUser($institutionId, 'student', 'E2E_TEST Popup Student');
    $foreignUserId = $createUser($foreignInstitutionId, 'staff', 'E2E_TEST Popup Foreign');
    $studentUsername = 'e2e_test_popup_student_' . $suffix;
    $roll = 'E2E_POP_' . strtoupper($suffix);
    $studentName = 'E2E_TEST Popup Student';
    $class = 'E2E Popup Class';
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, status, username) VALUES (?, 0, ?, ?, ?, 'active', ?)");
    $stmt->bind_param('issss', $institutionId, $roll, $studentName, $class, $studentUsername);
    popup_assert($stmt->execute(), 'Could not create popup test student.');
    $studentId = (int)$stmt->insert_id;
    $studentIds[] = $studentId;
    $stmt->close();
    $otherRoll = 'E2E_POP_OTHER_' . strtoupper($suffix);
    $otherUsername = 'e2e_test_popup_other_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, status, username) VALUES (?, 0, ?, 'E2E_TEST Other Student', ?, 'active', ?)");
    $stmt->bind_param('isss', $institutionId, $otherRoll, $class, $otherUsername);
    popup_assert($stmt->execute(), 'Could not create second popup test student.');
    $otherStudentId = (int)$stmt->insert_id;
    $studentIds[] = $otherStudentId;
    $stmt->close();

    $institution = ['institution_name' => 'E2E_TEST Popup'];
    $title = 'E2E_TEST Student Popup ' . $suffix;
    $created = AnnouncementService::addAnnouncement($conn, $institutionId, [
        'title' => $title,
        'message' => 'Mandatory student popup message.',
        'audience' => 'students',
        'priority' => 'urgent',
        'category' => 'Academic',
        'target_class' => $class,
        'show_login_popup' => '1',
    ], null, [], $institution, 'E2E_TEST');
    popup_assert(($created['status'] ?? '') === 'success', 'Popup announcement could not be created.');

    $stmt = $conn->prepare('SELECT id, show_login_popup, popup_delay_seconds FROM announcements WHERE institution_id=? AND title=? LIMIT 1');
    $stmt->bind_param('is', $institutionId, $title);
    $stmt->execute();
    $stored = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $announcementId = (int)($stored['id'] ?? 0);
    $announcementIds[] = $announcementId;
    popup_assert($announcementId > 0 && (int)$stored['show_login_popup'] === 1, 'Popup selection was not persisted.');
    popup_assert((int)$stored['popup_delay_seconds'] === 5, 'Mandatory popup delay is not five seconds.');

    $loginHashA = hash('sha256', 'E2E_TEST_popup_login_a_' . $suffix);
    $loginHashB = hash('sha256', 'E2E_TEST_popup_login_b_' . $suffix);
    $staffLoginHash = hash('sha256', 'E2E_TEST_popup_staff_' . $suffix);
    $foreignLoginHash = hash('sha256', 'E2E_TEST_popup_foreign_' . $suffix);

    $studentPopup = AnnouncementPopupService::next($conn, $institutionId, $studentUserId, 'student', $studentId, 0, $loginHashA);
    popup_assert((int)($studentPopup['id'] ?? 0) === $announcementId, 'Eligible student did not receive the popup.');
    $mismatchedStudentRejected = false;
    try {
        AnnouncementPopupService::next($conn, $institutionId, $studentUserId, 'student', $otherStudentId, 0, $loginHashA);
    } catch (RuntimeException $e) {
        $mismatchedStudentRejected = true;
    }
    popup_assert($mismatchedStudentRejected, 'A student account could use another student profile for popup targeting.');
    popup_assert(AnnouncementPopupService::next($conn, $institutionId, $staffUserId, 'staff', null, 0, $staffLoginHash) === null, 'Staff received a student-only popup.');
    popup_assert(AnnouncementPopupService::next($conn, $foreignInstitutionId, $foreignUserId, 'staff', null, 0, $foreignLoginHash) === null, 'Foreign tenant received the popup.');

    $early = AnnouncementPopupService::acknowledge($conn, $institutionId, $studentUserId, 'student', $studentId, 0, $announcementId, $loginHashA);
    popup_assert(empty($early['acknowledged']) && (int)($early['remaining_seconds'] ?? 0) > 0, 'Server accepted an early popup acknowledgement.');
    $stmt = $conn->prepare('UPDATE announcement_popup_acknowledgements SET first_presented_at=DATE_SUB(NOW(), INTERVAL 6 SECOND) WHERE announcement_id=? AND user_id=? AND login_session_hash=?');
    $stmt->bind_param('iis', $announcementId, $studentUserId, $loginHashA);
    $stmt->execute();
    $stmt->close();
    $ack = AnnouncementPopupService::acknowledge($conn, $institutionId, $studentUserId, 'student', $studentId, 0, $announcementId, $loginHashA);
    popup_assert(!empty($ack['acknowledged']), 'Valid popup acknowledgement failed.');
    popup_assert(AnnouncementPopupService::next($conn, $institutionId, $studentUserId, 'student', $studentId, 0, $loginHashA) === null, 'Acknowledged popup was shown again in the same login.');
    $repeat = AnnouncementPopupService::acknowledge($conn, $institutionId, $studentUserId, 'student', $studentId, 0, $announcementId, $loginHashA);
    popup_assert(!empty($repeat['acknowledged']), 'Repeated acknowledgement was not idempotent.');
    $newLoginPopup = AnnouncementPopupService::next($conn, $institutionId, $studentUserId, 'student', $studentId, 0, $loginHashB);
    popup_assert((int)($newLoginPopup['id'] ?? 0) === $announcementId, 'A fresh login did not receive the active popup again.');
    popup_assert(AnnouncementPopupService::next($conn, $institutionId, $studentUserId, 'student', $studentId, 0, $loginHashB) !== null, 'Refreshing the same login lost its pending popup.');

    $deleted = AnnouncementService::deleteAnnouncement($conn, $institutionId, $announcementId, 'E2E_TEST');
    popup_assert(($deleted['status'] ?? '') === 'success', 'Popup announcement deletion failed.');
    $announcementIds = array_values(array_diff($announcementIds, [$announcementId]));
    $remainingAcks = (int)$conn->query('SELECT COUNT(*) FROM announcement_popup_acknowledgements WHERE announcement_id=' . $announcementId)->fetch_row()[0];
    popup_assert($remainingAcks === 0, 'Deleting an announcement left popup acknowledgement records behind.');

    $modal = file_get_contents(__DIR__ . '/../student_management/views/shared/announcement_popup.php');
    $script = file_get_contents(__DIR__ . '/../student_management/assets/js/announcement_popup.js');
    $css = file_get_contents(__DIR__ . '/../student_management/assets/css/announcement_popup.css');
    $composer = file_get_contents(__DIR__ . '/../student_management/views/announcements/create_modal.php');
    popup_assert(str_contains($composer, 'name="show_login_popup"'), 'Composer is missing the in-portal popup channel.');
    popup_assert(!str_contains($modal, 'btn-close'), 'Mandatory popup exposes an early close button.');
    popup_assert(str_contains($script, "backdrop: 'static'") && str_contains($script, 'keyboard: false'), 'Popup can be dismissed through backdrop or Escape.');
    popup_assert(str_contains($css, '100dvh') && str_contains($css, 'overflow-y: auto'), 'Popup is not viewport bounded with internal scrolling.');
    popup_assert(str_contains($script, "classList.add('announcement-popup-open')") && str_contains($css, '.announcement-popup-open .modal-backdrop.show') && str_contains($css, 'backdrop-filter: blur(14px)'), 'Popup backdrop does not obscure page content.');
    popup_assert(str_contains($script, 'textContent = item.message'), 'Popup message is not rendered through a safe text sink.');

    echo "Announcement popup delivery checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    foreach ($announcementIds as $id) {
        $conn->query('DELETE FROM announcement_popup_acknowledgements WHERE announcement_id=' . (int)$id);
        $conn->query('DELETE FROM student_notifications WHERE source_type=\'announcement\' AND source_id=' . (int)$id);
        $conn->query('DELETE FROM announcements WHERE id=' . (int)$id);
    }
    foreach ($studentIds as $id) $conn->query('DELETE FROM students WHERE id=' . (int)$id);
    foreach ($userIds as $id) $conn->query('DELETE FROM users WHERE id=' . (int)$id);
    foreach ($institutionIds as $id) $conn->query('DELETE FROM institutions WHERE id=' . (int)$id);
}

exit($exitCode);
