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
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
