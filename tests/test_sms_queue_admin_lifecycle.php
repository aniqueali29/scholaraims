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
        ['Pending lifecycle test', 'pending', 0, date('Y-m-d H:i:s')],
        ['Failed lifecycle test', 'failed', 3, date('Y-m-d H:i:s')],
        ['Old delivered lifecycle test', 'delivered', 1, date('Y-m-d H:i:s', strtotime('-400 days'))],
    ] as [$message, $status, $attempts, $createdAt]) {
        $insert->bind_param('issis', $institutionId, $message, $status, $attempts, $createdAt);
        $insert->execute();
        $ids[] = $insert->insert_id;
    }
    $insert->close();

    $cancel = SmsService::cancelPendingMessages($conn, $institutionId, $ids[0]);
    sms_lifecycle_assert($cancel['canceled'] === 1, 'pending message can be canceled');
    $row = $conn->query("SELECT status,canceled_at,safe_error_code FROM sms_queue WHERE id={$ids[0]}")->fetch_assoc();
    sms_lifecycle_assert($row['status'] === 'canceled' && !empty($row['canceled_at']), 'cancellation uses a terminal canceled state');
    sms_lifecycle_assert($row['safe_error_code'] === 'CANCELED_BY_ADMIN', 'cancellation stores a safe reason code');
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
