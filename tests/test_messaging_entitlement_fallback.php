<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/MessagingQueueService.php';

$institutionId = 1;
$conn->begin_transaction();

try {
    $conn->query("UPDATE institutions SET has_pro_sms_addon = 0 WHERE id = {$institutionId}");
    $conn->query("UPDATE global_attendance_settings
                  SET enable_sms = 1, messaging_mode = 'sms', messaging_service = 'smsgate_cloud',
                      sms_require_consent = 0, sms_quiet_hours_enabled = 0
                  WHERE institution_id = {$institutionId}");
    MessagingQueueService::clearSettingsCache();

    $key = 'DEV_TEST_ENTITLEMENT_FALLBACK_' . bin2hex(random_bytes(6));
    $queued = MessagingQueueService::enqueue(
        $conn,
        $institutionId,
        null,
        '+923001234567',
        'DEV_TEST entitlement fallback',
        'sms',
        'diagnostic',
        [
            'business_type' => 'gateway_diagnostic',
            'business_id' => $key,
            'idempotency_key' => $key,
            'legal_basis' => 'legitimate_interest',
            'priority' => 9,
        ]
    );
    if (empty($queued['success']) || empty($queued['message_uuid'])) {
        throw new RuntimeException('Fallback diagnostic was not queued.');
    }

    $uuid = $conn->real_escape_string((string)$queued['message_uuid']);
    $provider = (string)($conn->query("SELECT provider FROM sms_queue WHERE message_uuid = '{$uuid}' LIMIT 1")->fetch_assoc()['provider'] ?? '');
    if ($provider !== 'twilio') {
        throw new RuntimeException("Expected Twilio fallback, got {$provider}.");
    }

    echo "[PASS] unavailable SMS Pro entitlement queues new messages through the displayed Twilio fallback\n";
} finally {
    $conn->rollback();
    MessagingQueueService::clearSettingsCache();
}
