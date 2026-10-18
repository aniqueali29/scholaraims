<?php
require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/ProvisionalAdmissionService.php';
require_once __DIR__ . '/../includes/AdmissionTransferService.php';

$lockName = 'scholaraims:provisional-expiry';
$lockStmt = $conn->prepare('SELECT GET_LOCK(?, 0)');
$lockStmt->bind_param('s', $lockName);
$lockStmt->execute();
$locked = (int)($lockStmt->get_result()->fetch_row()[0] ?? 0) === 1;
$lockStmt->close();
if (!$locked) {
    echo "Provisional expiry worker is already active.\n";
    exit(0);
}

$failed = false;
$expiredTotal = 0;
$manualReviewTotal = 0;
$cancelledTransferTotal = 0;
try {
    $institutions = $conn->query("SELECT id, active_session_id, timezone FROM institutions WHERE approval_status = 'approved' ORDER BY id");
    if (!$institutions) {
        throw new RuntimeException('Unable to load institutions for provisional expiry.');
    }

    while ($institution = $institutions->fetch_assoc()) {
        try {
            $timezone = new DateTimeZone((string)($institution['timezone'] ?: 'Asia/Karachi'));
        } catch (Throwable) {
            $timezone = new DateTimeZone('Asia/Karachi');
        }
        $institutionId = (int)$institution['id'];
        $sessionId = !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
        $result = (new ProvisionalAdmissionService($conn, $institutionId, $sessionId, $timezone))
            ->expireStaleReservations('worker', 0);
        if (($result['status'] ?? '') !== 'success') {
            $failed = true;
            fwrite(STDERR, "Institution {$institutionId}: " . ($result['message'] ?? 'expiry failed') . PHP_EOL);
            continue;
        }
        $expiredTotal += count($result['expired_student_ids'] ?? []);
        $manualReviewTotal += count($result['manual_review_student_ids'] ?? []);

        $transferResult = (new AdmissionTransferService($conn, $institutionId, $sessionId))
            ->expireOverdueTransferRequests();
        if (empty($transferResult['success'])) {
            $failed = true;
            fwrite(STDERR, "Institution {$institutionId}: " . ($transferResult['message'] ?? 'transfer expiry failed') . PHP_EOL);
            continue;
        }
        $cancelledTransferTotal += count($transferResult['cancelled_request_ids'] ?? []);
    }
} catch (Throwable $e) {
    $failed = true;
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
} finally {
    $release = $conn->prepare('SELECT RELEASE_LOCK(?)');
    $release->bind_param('s', $lockName);
    $release->execute();
    $release->close();
}

echo "Admission maintenance processed: provisional expired {$expiredTotal} | manual review {$manualReviewTotal} | transfer reservations cancelled {$cancelledTransferTotal}\n";
exit($failed ? 1 : 0);
