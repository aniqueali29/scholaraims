<?php
require_once __DIR__ . '/../includes/sms_helper.php';

function sms_reconcile_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    echo "[PASS] {$message}\n";
}

$cases = [
    ['twilio', 'queued', 'provider_accepted'],
    ['twilio', 'sent', 'provider_accepted'],
    ['twilio', 'delivered', 'delivered'],
    ['twilio', 'read', 'delivered'],
    ['twilio', 'undelivered', 'failed'],
    ['twilio', 'failed', 'failed'],
    ['twilio', 'canceled', 'canceled'],
    ['smsgate', 'Pending', 'provider_accepted'],
    ['smsgate', 'Processed', 'provider_accepted'],
    ['smsgate', 'Sent', 'provider_accepted'],
    ['smsgate', 'Delivered', 'delivered'],
    ['smsgate', 'Failed', 'failed'],
    ['smsgate', 'Cancelled', 'canceled'],
];
foreach ($cases as [$provider, $input, $expected]) {
    $mapped = mapMessagingProviderState($provider, $input);
    sms_reconcile_assert(($mapped['status'] ?? '') === $expected, "{$provider} {$input} maps to {$expected}");
}

$unknown = mapMessagingProviderState('twilio', 'future_status');
sms_reconcile_assert($unknown['status'] === 'unknown', 'unknown provider states fail closed');

$service = file_get_contents(__DIR__ . '/../includes/SmsService.php');
$runner = file_get_contents(__DIR__ . '/../tools/run_sms_queue_worker.php');
sms_reconcile_assert(str_contains((string)$service, "status = 'provider_accepted'"), 'reconciler selects provider-accepted work');
sms_reconcile_assert(str_contains((string)$service, 'provider_message_id, messaging_mode'), 'reconciler loads the original queued channel');
sms_reconcile_assert(str_contains((string)$service, 'provider_config_ciphertext, provider_config_fingerprint'), 'reconciler loads immutable provider identity');
sms_reconcile_assert(str_contains((string)$service, 'MessagingQueueService::decodeProviderSnapshot'), 'reconciler decrypts the send-time provider snapshot');
sms_reconcile_assert(str_contains((string)$service, "\$providerSnapshot['account_sid']"), 'Twilio reconciliation uses the snapshotted account');
sms_reconcile_assert(!str_contains((string)$service, "\$tokenEnc = (\$settings['messaging_mode'] ?? 'sms') === 'whatsapp'"), 'Twilio reconciliation no longer uses the mutable global mode');
sms_reconcile_assert(str_contains((string)$service, 'recordDeliveryEvent'), 'delivery transitions append an event');
sms_reconcile_assert(str_contains((string)$runner, 'reconcileProviderStatuses'), 'autonomous worker runs reconciliation');

echo "SMS provider reconciliation checks passed.\n";
