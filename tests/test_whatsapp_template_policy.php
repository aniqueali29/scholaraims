<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/MessagingQueueService.php';
require_once __DIR__ . '/../includes/sms_helper.php';

function whatsapp_policy_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 1;
$createdId = 0;
$settings = $conn->query("SELECT enable_sms,messaging_mode,sms_require_consent,twilio_whatsapp_content_sid FROM global_attendance_settings WHERE institution_id={$institutionId}")->fetch_assoc();

try {
    $conn->query("UPDATE global_attendance_settings SET enable_sms=1,messaging_mode='whatsapp',sms_require_consent=0,twilio_whatsapp_content_sid=NULL WHERE institution_id={$institutionId}");
    MessagingQueueService::clearSettingsCache();
    $missing = MessagingQueueService::enqueue($conn, $institutionId, null, '+923991118888', 'Template test', 'whatsapp', 'custom', ['idempotency_key' => uniqid('wa_missing_', true)]);
    whatsapp_policy_assert(($missing['error_code'] ?? '') === 'WHATSAPP_TEMPLATE_REQUIRED', 'WhatsApp enqueue fails without an approved content template');

    $contentSid = 'HX' . str_repeat('a', 32);
    $conn->query("UPDATE global_attendance_settings SET twilio_whatsapp_content_sid='{$contentSid}' WHERE institution_id={$institutionId}");
    MessagingQueueService::clearSettingsCache();
    $queued = MessagingQueueService::enqueue($conn, $institutionId, null, '+923991118888', 'Template test', 'whatsapp', 'custom', ['idempotency_key' => uniqid('wa_valid_', true)]);
    whatsapp_policy_assert(!empty($queued['queued']), 'WhatsApp message queues with an approved content template');
    $uuid = $conn->real_escape_string((string)$queued['message_uuid']);
    $row = $conn->query("SELECT id,provider_template_id FROM sms_queue WHERE message_uuid='{$uuid}'")->fetch_assoc();
    $createdId = (int)$row['id'];
    whatsapp_policy_assert($row['provider_template_id'] === $contentSid, 'queue row freezes the provider template identity');

    $invalidSend = sendTwilioSMS('AC' . str_repeat('a', 32), 'token', '+14155238886', '+923991118888', 'Message', true, '');
    whatsapp_policy_assert(($invalidSend['error_code'] ?? '') === 'WHATSAPP_TEMPLATE_REQUIRED', 'Twilio adapter refuses free-form WhatsApp delivery');
} finally {
    if ($createdId > 0) $conn->query("DELETE FROM sms_queue WHERE id={$createdId}");
    if ($settings) {
        $sid = $settings['twilio_whatsapp_content_sid'];
        $stmt = $conn->prepare('UPDATE global_attendance_settings SET enable_sms=?,messaging_mode=?,sms_require_consent=?,twilio_whatsapp_content_sid=? WHERE institution_id=?');
        $stmt->bind_param('isisi', $settings['enable_sms'], $settings['messaging_mode'], $settings['sms_require_consent'], $sid, $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    MessagingQueueService::clearSettingsCache();
}

echo "WhatsApp template policy checks passed.\n";
