<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AnnouncementService.php';

function announcement_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$announcementId = 0;
$broadcastAnnouncementId = 0;
$exitCode = 0;

try {
    foreach (['one', 'two'] as $index) {
        $name = 'E2E_TEST Announcement ' . $index . ' ' . $suffix;
        $email = 'e2e-announcement-' . $index . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
        $stmt->bind_param('ss', $name, $email);
        announcement_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    [$firstInstitutionId, $secondInstitutionId] = $institutionIds;
    $institution = ['institution_name' => 'E2E_TEST Announcement'];

    $invalid = AnnouncementService::addAnnouncement($conn, $firstInstitutionId, [
        'title' => 'E2E Test', 'message' => 'Message', 'audience' => 'everyone',
    ], null, [], $institution, 'E2E_TEST');
    announcement_assert(($invalid['status'] ?? '') === 'error', 'Invalid announcement audience was accepted.');

    $created = AnnouncementService::addAnnouncement($conn, $firstInstitutionId, [
        'title' => 'E2E Test ' . $suffix,
        'message' => 'E2E Test announcement message.',
        'audience' => 'students',
        'priority' => 'info',
        'category' => 'General',
        'target_class' => 'all',
    ], null, [], $institution, 'E2E_TEST');
    announcement_assert(($created['status'] ?? '') === 'success', 'Valid announcement failed.');

    $idStmt = $conn->prepare("SELECT id FROM announcements WHERE institution_id = ? AND title = ? LIMIT 1");
    $title = 'E2E Test ' . $suffix;
    $idStmt->bind_param('is', $firstInstitutionId, $title);
    $idStmt->execute();
    $announcementId = (int)($idStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $idStmt->close();
    announcement_assert($announcementId > 0, 'Announcement record was not created.');

    $foreignDelete = AnnouncementService::deleteAnnouncement($conn, $secondInstitutionId, $announcementId, 'E2E_TEST');
    announcement_assert(($foreignDelete['status'] ?? '') === 'error', 'Foreign institution received a false deletion success.');

    $existsStmt = $conn->prepare('SELECT id FROM announcements WHERE id = ? AND institution_id = ?');
    $existsStmt->bind_param('ii', $announcementId, $firstInstitutionId);
    $existsStmt->execute();
    announcement_assert((bool)$existsStmt->get_result()->fetch_assoc(), 'Foreign delete removed the announcement.');
    $existsStmt->close();

    $broadcastTitle = 'E2E Test Broadcast ' . $suffix;
    $broadcast = AnnouncementService::addAnnouncement($conn, $firstInstitutionId, [
        'title' => $broadcastTitle,
        'message' => 'E2E Test background broadcast.',
        'audience' => 'teachers',
        'priority' => 'info',
        'category' => 'General',
        'target_class' => 'all',
        'send_email_broadcast' => '1',
        'send_broadcast_alert' => '1',
        'alert_mode' => 'sms',
    ], null, ['enable_sms' => 1, 'enable_sms_announcement' => 1, 'messaging_mode' => 'sms'], $institution, 'E2E_TEST');
    announcement_assert(($broadcast['status'] ?? '') === 'success', 'Background announcement broadcast was not staged.');
    $idStmt = $conn->prepare('SELECT id FROM announcements WHERE institution_id=? AND title=? LIMIT 1');
    $idStmt->bind_param('is', $firstInstitutionId, $broadcastTitle);
    $idStmt->execute();
    $broadcastAnnouncementId = (int)($idStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $idStmt->close();
    announcement_assert($broadcastAnnouncementId > 0, 'Broadcast announcement was not created.');
    $job = $conn->query('SELECT status, messaging_mode, send_email FROM announcement_broadcast_jobs WHERE institution_id=' . $firstInstitutionId . ' AND announcement_id=' . $broadcastAnnouncementId)->fetch_assoc();
    announcement_assert(($job['status'] ?? '') === 'pending', 'Broadcast was not staged as a durable background job.');
    announcement_assert(($job['messaging_mode'] ?? '') === 'sms', 'Selected phone channel was not preserved.');
    announcement_assert((int)($job['send_email'] ?? 0) === 1, 'Email was not preserved as an independent broadcast channel.');
    $queuedNow = (int)$conn->query("SELECT COUNT(*) FROM sms_queue WHERE institution_id={$firstInstitutionId} AND business_type='announcement' AND business_id='" . $broadcastAnnouncementId . "'")->fetch_row()[0];
    announcement_assert($queuedNow === 0, 'Announcement recipients were expanded synchronously in the browser transaction.');
    $deletedBroadcast = AnnouncementService::deleteAnnouncement($conn, $firstInstitutionId, $broadcastAnnouncementId, 'E2E_TEST');
    announcement_assert(($deletedBroadcast['status'] ?? '') === 'success', 'Broadcast announcement could not be deleted.');
    $job = $conn->query('SELECT status FROM announcement_broadcast_jobs WHERE institution_id=' . $firstInstitutionId . ' AND announcement_id=' . $broadcastAnnouncementId)->fetch_assoc();
    announcement_assert(($job['status'] ?? '') === 'canceled', 'Deleting an announcement did not cancel its background broadcast job.');

    $modal = file_get_contents(__DIR__ . '/../student_management/views/announcements/create_modal.php');
    $css = file_get_contents(__DIR__ . '/../student_management/assets/css/announcements.css');
    announcement_assert(str_contains($modal, 'name="send_email_broadcast"'), 'Announcement composer does not expose Email delivery.');
    announcement_assert(str_contains($modal, 'name="show_login_popup"'), 'Announcement composer does not expose in-portal popup delivery.');
    announcement_assert(str_contains($modal, 'name="alert_mode"') && str_contains($modal, 'value="sms"') && str_contains($modal, 'value="whatsapp"'), 'Phone delivery does not preserve the SMS/WhatsApp choice.');
    $composerJs = file_get_contents(__DIR__ . '/../student_management/assets/js/announcements.js');
    announcement_assert(str_contains($composerJs, "audience.value === 'teachers'") && str_contains($composerJs, 'targetClass.disabled = staffOnly'), 'Staff-only announcements can still retain a student class target in the composer.');
    $deliveryPanel = explode('</fieldset>', explode('<fieldset class="announcement-delivery-panel">', $modal, 2)[1] ?? '', 2)[0] ?? '';
    announcement_assert(!str_contains($deliveryPanel, '<i '), 'Delivery channel section must not display icons.');
    announcement_assert(str_contains($css, '#newAnnouncementModal .modal-body') && str_contains($css, 'overflow-y: auto'), 'Announcement modal does not own its overflow.');
    announcement_assert(str_contains($css, '100dvh'), 'Announcement modal is not bounded to the viewport.');

    echo "Announcement tenant boundary checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($announcementId > 0) {
        $stmt = $conn->prepare('DELETE FROM announcements WHERE id = ?');
        $stmt->bind_param('i', $announcementId);
        $stmt->execute();
        $stmt->close();
    }
    if ($broadcastAnnouncementId > 0) {
        $conn->query('DELETE FROM announcement_broadcast_jobs WHERE announcement_id=' . (int)$broadcastAnnouncementId);
        $conn->query('DELETE FROM announcements WHERE id=' . (int)$broadcastAnnouncementId);
    }
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
