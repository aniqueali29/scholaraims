<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/SmsService.php';

function sms_lifecycle_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 1;
$ids = [];

try {
    $insert = $conn->prepare(
        "INSERT INTO sms_queue (message_uuid,idempotency_key,institution_id,phone_number,message,status,attempts,created_at)
         VALUES (UUID(),SHA2(UUID(),256),?,'+923991119999',?,?,?,?)"
    );
    foreach ([
        ['Blocked lifecycle test', 'blocked', 0, date('Y-m-d H:i:s')],
        ['Failed lifecycle test', 'failed', 3, date('Y-m-d H:i:s')],
        ['Old delivered lifecycle test', 'delivered', 1, date('Y-m-d H:i:s', strtotime('-400 days'))],
    ] as [$message, $status, $attempts, $createdAt]) {
        $insert->bind_param('issis', $institutionId, $message, $status, $attempts, $createdAt);
        $insert->execute();
        $ids[] = $insert->insert_id;
    }
    $insert->close();

    $conn->query("UPDATE sms_queue SET safe_error_code='ADDON_ENTITLEMENT_UNAVAILABLE', messaging_mode='sms', segment_count=1 WHERE id={$ids[0]}");
    $conn->query("INSERT INTO messaging_daily_usage (institution_id,usage_date,channel,segments_used) VALUES ({$institutionId},CURDATE(),'sms',1) ON DUPLICATE KEY UPDATE segments_used=segments_used+1");
    $usageBeforeCancel = (int)$conn->query("SELECT segments_used FROM messaging_daily_usage WHERE institution_id={$institutionId} AND usage_date=CURDATE() AND channel='sms'")->fetch_row()[0];

    $cancel = SmsService::cancelPendingMessages($conn, $institutionId, $ids[0]);
    sms_lifecycle_assert($cancel['canceled'] === 1, 'entitlement-blocked message can be canceled');
    $row = $conn->query("SELECT status,canceled_at,safe_error_code FROM sms_queue WHERE id={$ids[0]}")->fetch_assoc();
    sms_lifecycle_assert($row['status'] === 'canceled' && !empty($row['canceled_at']), 'cancellation uses a terminal canceled state');
    sms_lifecycle_assert($row['safe_error_code'] === 'CANCELED_BY_ADMIN', 'cancellation stores a safe reason code');
    $usageAfterCancel = (int)$conn->query("SELECT segments_used FROM messaging_daily_usage WHERE institution_id={$institutionId} AND usage_date=CURDATE() AND channel='sms'")->fetch_row()[0];
    sms_lifecycle_assert($usageAfterCancel === $usageBeforeCancel - 1, 'cancellation releases the reserved daily segment');
    $events = (int)$conn->query("SELECT COUNT(*) FROM sms_delivery_events WHERE sms_queue_id={$ids[0]} AND event_type='canceled'")->fetch_row()[0];
    sms_lifecycle_assert($events === 1, 'cancellation appends delivery evidence');
    sms_lifecycle_assert(SmsService::retryFailedMessages($conn, $institutionId, $ids[0])['retried'] === 0, 'canceled message cannot be retried');

    $retry = SmsService::retryFailedMessages($conn, $institutionId, $ids[1]);
    sms_lifecycle_assert($retry['retried'] === 1, 'failed message can be explicitly retried');
    $row = $conn->query("SELECT status,attempts FROM sms_queue WHERE id={$ids[1]}")->fetch_assoc();
    sms_lifecycle_assert($row['status'] === 'retry', 'manual retry uses the retry state');
    sms_lifecycle_assert((int)$row['attempts'] === 3, 'manual retry preserves attempt history');

    sms_lifecycle_assert(SmsService::applyRetention($conn, $institutionId, 365) === 1, 'retention redacts old terminal content');
    $row = $conn->query("SELECT phone_number,message,content_redacted_at FROM sms_queue WHERE id={$ids[2]}")->fetch_assoc();
    sms_lifecycle_assert($row !== null, 'retention preserves the delivery record');
    sms_lifecycle_assert($row['phone_number'] === '[redacted]' && $row['message'] === '[redacted]' && !empty($row['content_redacted_at']), 'retention removes sensitive recipient and body data');

    $source = file_get_contents(__DIR__ . '/../includes/SmsService.php');
    sms_lifecycle_assert(str_contains($source, 's.enable_sms = 1 AND s.auto_send_sms = 1'), 'background claims respect the Auto-Send switch');
    sms_lifecycle_assert(!str_contains($source, 'DELETE FROM sms_queue'), 'admin lifecycle no longer deletes queue evidence');
} finally {
    if ($ids) {
        $list = implode(',', array_map('intval', $ids));
        $conn->query("DELETE FROM sms_delivery_events WHERE sms_queue_id IN ({$list})");
        $conn->query("DELETE FROM sms_queue WHERE id IN ({$list})");
    }
}

echo "SMS queue admin lifecycle checks passed.\n";
