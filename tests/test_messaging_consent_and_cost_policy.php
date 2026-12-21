<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/MessagingQueueService.php';

function messaging_policy_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 1;
$actorEmail = 'DEV_TEST_consent_' . bin2hex(random_bytes(6)) . '@example.invalid';
$phones = ['+923991110001', '+923991110002', '+923991110003'];
$createdIds = [];
$settings = $conn->query("SELECT enable_sms,messaging_mode,sms_require_consent,sms_daily_segment_limit,sms_max_segments_per_message FROM global_attendance_settings WHERE institution_id={$institutionId}")->fetch_assoc();
$usage = $conn->query("SELECT channel,segments_used FROM messaging_daily_usage WHERE institution_id={$institutionId} AND usage_date=CURDATE()")?->fetch_all(MYSQLI_ASSOC) ?? [];

try {
    $actor = $conn->prepare("INSERT INTO users (institution_id,name,email,username,password,role,is_verified) VALUES (?, 'DEV_TEST Consent', ?, ?, ?, 'staff', 1)");
    $actor->execute([$institutionId, $actorEmail, $actorEmail, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);
    $conn->query("DELETE FROM messaging_daily_usage WHERE institution_id={$institutionId} AND usage_date=CURDATE()");
    foreach ($phones as $phone) {
        $escaped = $conn->real_escape_string($phone);
        $conn->query("DELETE FROM messaging_consents WHERE institution_id={$institutionId} AND phone_number='{$escaped}'");
        $conn->query("DELETE FROM messaging_suppressions WHERE institution_id={$institutionId} AND phone_number='{$escaped}'");
    }
    $conn->query("UPDATE global_attendance_settings SET enable_sms=1,messaging_mode='sms',sms_require_consent=1,sms_daily_segment_limit=20,sms_max_segments_per_message=2 WHERE institution_id={$institutionId}");
    MessagingQueueService::clearSettingsCache();

    messaging_policy_assert(MessagingQueueService::calculateSegments(str_repeat('A', 160))['segments'] === 1, '160 GSM-7 characters use one segment');
    messaging_policy_assert(MessagingQueueService::calculateSegments(str_repeat('A', 161))['segments'] === 2, '161 GSM-7 characters use two segments');
    messaging_policy_assert(MessagingQueueService::calculateSegments(str_repeat("\u{0627}", 70))['segments'] === 1, '70 Unicode characters use one UCS-2 segment');
    messaging_policy_assert(MessagingQueueService::calculateSegments(str_repeat("\u{0627}", 71))['segments'] === 2, '71 Unicode characters use two UCS-2 segments');

    $withoutConsent = MessagingQueueService::enqueue($conn, $institutionId, null, $phones[0], 'Consent required', 'sms', 'custom', ['idempotency_key' => uniqid('consent_', true)]);
    messaging_policy_assert(($withoutConsent['error_code'] ?? '') === 'CONSENT_REQUIRED', 'strict policy rejects a recipient without consent');

    messaging_policy_assert(!empty(MessagingQueueService::setConsent($conn, $institutionId, $phones[0], 'sms', 'granted', 'test', $actorEmail)['success']), 'recipient consent can be granted');
    $withConsent = MessagingQueueService::enqueue($conn, $institutionId, null, $phones[0], 'Consent granted', 'sms', 'custom', ['idempotency_key' => uniqid('granted_', true)]);
    messaging_policy_assert(!empty($withConsent['queued']), 'granted recipient can be queued');
    $createdIds[] = (int)$conn->query("SELECT id FROM sms_queue WHERE message_uuid='" . $conn->real_escape_string($withConsent['message_uuid']) . "'")->fetch_assoc()['id'];

    messaging_policy_assert(!empty(MessagingQueueService::suppressRecipient($conn, $institutionId, $phones[0], 'sms', 'STOP', 'test', $actorEmail)['success']), 'recipient can be suppressed');
    $suppressed = MessagingQueueService::enqueue($conn, $institutionId, null, $phones[0], 'Must not queue', 'sms', 'custom', ['idempotency_key' => uniqid('suppressed_', true)]);
    messaging_policy_assert(($suppressed['error_code'] ?? '') === 'RECIPIENT_SUPPRESSED', 'suppression blocks enqueue');
    $dispatch = MessagingQueueService::canDispatch($conn, $institutionId, $phones[0], 'sms', 'consent');
    messaging_policy_assert(($dispatch['error_code'] ?? '') === 'RECIPIENT_SUPPRESSED', 'suppression is rechecked before dispatch');
    $policies = MessagingQueueService::listRecipientPolicies($conn, $institutionId);
    messaging_policy_assert(count(array_filter($policies, static fn(array $row): bool => $row['phone_number'] === $phones[0] && $row['suppression_reason'] === 'STOP')) === 1, 'tenant policy list includes the active suppression');
    messaging_policy_assert(!empty(MessagingQueueService::clearSuppression($conn, $institutionId, $phones[0], 'sms', $actorEmail)['success']), 'recipient suppression can be cleared');
    messaging_policy_assert(!empty(MessagingQueueService::canDispatch($conn, $institutionId, $phones[0], 'sms', 'consent')['success']), 'cleared suppression restores consent-based dispatch');

    $conn->query("UPDATE global_attendance_settings SET sms_require_consent=0,sms_max_segments_per_message=1 WHERE institution_id={$institutionId}");
    MessagingQueueService::clearSettingsCache();
    $tooManySegments = MessagingQueueService::enqueue($conn, $institutionId, null, $phones[1], str_repeat('A', 161), 'sms', 'custom', ['idempotency_key' => uniqid('segments_', true)]);
    messaging_policy_assert(($tooManySegments['error_code'] ?? '') === 'SEGMENT_LIMIT_EXCEEDED', 'per-message segment cap is enforced');

    $conn->query("UPDATE global_attendance_settings SET sms_daily_segment_limit=1,sms_max_segments_per_message=2 WHERE institution_id={$institutionId}");
    $conn->query("DELETE FROM messaging_daily_usage WHERE institution_id={$institutionId} AND usage_date=CURDATE()");
    MessagingQueueService::clearSettingsCache();
    $quotaFirst = MessagingQueueService::enqueue($conn, $institutionId, null, $phones[1], 'First quota segment', 'sms', 'custom', ['idempotency_key' => uniqid('quota1_', true)]);
    messaging_policy_assert(!empty($quotaFirst['queued']), 'first segment reserves daily quota');
    $createdIds[] = (int)$conn->query("SELECT id FROM sms_queue WHERE message_uuid='" . $conn->real_escape_string($quotaFirst['message_uuid']) . "'")->fetch_assoc()['id'];
    $quotaSecond = MessagingQueueService::enqueue($conn, $institutionId, null, $phones[2], 'Second quota segment', 'sms', 'custom', ['idempotency_key' => uniqid('quota2_', true)]);
    messaging_policy_assert(($quotaSecond['error_code'] ?? '') === 'DAILY_QUOTA_EXCEEDED', 'daily segment quota fails closed');
} finally {
    $conn->prepare("DELETE FROM users WHERE institution_id=? AND email=?")->execute([$institutionId, $actorEmail]);
    if ($createdIds) $conn->query('DELETE FROM sms_queue WHERE id IN (' . implode(',', array_map('intval', $createdIds)) . ')');
    foreach ($phones as $phone) {
        $escaped = $conn->real_escape_string($phone);
        $conn->query("DELETE FROM messaging_consents WHERE institution_id={$institutionId} AND phone_number='{$escaped}'");
        $conn->query("DELETE FROM messaging_suppressions WHERE institution_id={$institutionId} AND phone_number='{$escaped}'");
    }
    $conn->query("DELETE FROM messaging_daily_usage WHERE institution_id={$institutionId} AND usage_date=CURDATE()");
    foreach ($usage as $row) {
        $channel = $conn->real_escape_string((string)$row['channel']);
        $segments = (int)$row['segments_used'];
        $conn->query("INSERT INTO messaging_daily_usage (institution_id,usage_date,channel,segments_used) VALUES ({$institutionId},CURDATE(),'{$channel}',{$segments})");
    }
    if ($settings) {
        $stmt = $conn->prepare("UPDATE global_attendance_settings SET enable_sms=?,messaging_mode=?,sms_require_consent=?,sms_daily_segment_limit=?,sms_max_segments_per_message=? WHERE institution_id=?");
        $stmt->bind_param('isiiii', $settings['enable_sms'], $settings['messaging_mode'], $settings['sms_require_consent'], $settings['sms_daily_segment_limit'], $settings['sms_max_segments_per_message'], $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    MessagingQueueService::clearSettingsCache();
}

echo "Messaging consent and cost policy checks passed.\n";
