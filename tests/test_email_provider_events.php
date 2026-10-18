<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/email_service.php';
require_once __DIR__ . '/../includes/Mail/MailProviderEventService.php';
require_once __DIR__ . '/../includes/EmailCenterService.php';

function assertProviderEvent(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$institution = $conn->query("SELECT id FROM institutions WHERE approval_status = 'approved' ORDER BY id LIMIT 1")->fetch_assoc();
$institutionId = (int)($institution['id'] ?? 0);
assertProviderEvent($institutionId > 0, 'An approved institution is required.');

$suffix = bin2hex(random_bytes(6));
$recipient = "e2e_provider_{$suffix}@example.invalid";
$messageId = MailLogger::newMessageId();
$logOnlyMessageId = MailLogger::newMessageId();
$ambiguousMessageId = MailLogger::newMessageId();
$queueId = 0;
$healthKey = 'BREVO_WEBHOOK_HEALTH';
$healthKeyEscaped = $conn->real_escape_string($healthKey);
$previousHealthRow = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = '{$healthKeyEscaped}' LIMIT 1")->fetch_assoc();

try {
    $webhookToken = str_repeat('a', 32);
    assertProviderEvent(MailProviderEventService::requestAuthorization(['HTTP_AUTHORIZATION' => 'Bearer direct']) === 'Bearer direct', 'Direct Authorization header was not resolved.');
    assertProviderEvent(MailProviderEventService::requestAuthorization(['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer redirected']) === 'Bearer redirected', 'Redirected FastCGI Authorization header was not resolved.');
    assertProviderEvent(MailProviderEventService::requestAuthorization([], ['authorization' => 'Bearer fallback']) === 'Bearer fallback', 'Case-insensitive request-header fallback was not resolved.');
    assertProviderEvent(MailProviderEventService::requestAuthorization(['HTTP_X_SCHOLARAIMS_WEBHOOK_TOKEN' => 'custom-direct']) === 'Bearer custom-direct', 'Direct custom webhook token header was not resolved.');
    assertProviderEvent(MailProviderEventService::requestAuthorization([], ['x-scholaraims-webhook-token' => 'custom-fallback']) === 'Bearer custom-fallback', 'Case-insensitive custom webhook token header was not resolved.');
    assertProviderEvent(MailProviderEventService::authenticateBearer('Bearer ' . $webhookToken, $webhookToken), 'Valid bearer token was rejected.');
    assertProviderEvent(!MailProviderEventService::authenticateBearer('Bearer wrong', $webhookToken), 'Invalid bearer token was accepted.');
    assertProviderEvent(!MailProviderEventService::authenticateBearer('Bearer short-secret', 'short-secret'), 'Weak webhook secret was accepted.');
    assertProviderEvent(!MailProviderEventService::authenticateBearer('', ''), 'Missing webhook secret failed open.');
    MailProviderEventService::recordHealth($conn, 'authenticated');
    $health = MailProviderEventService::health($conn);
    assertProviderEvent(($health['status'] ?? '') === 'authenticated' && !empty($health['received_at_utc']), 'Authenticated webhook health was not recorded safely.');

    $queued = MailQueue::enqueueResult($conn, [
        'message_id' => $messageId,
        'institution_id' => $institutionId,
        'recipient' => $recipient,
        'subject' => 'E2E provider event ' . $suffix,
        'template_key' => 'custom_notification',
        'body_html' => '<p>E2E provider event</p>',
        'channel' => 'GENERAL',
        'business_type' => 'snapshot',
        'business_id' => $suffix,
        'idempotency_key' => 'E2E_TEST_PROVIDER_' . $suffix,
    ]);
    assertProviderEvent(!empty($queued['accepted']) && ($queued['message_id'] ?? '') === $messageId, 'Lifecycle queue fixture was not created.');
    $queueId = (int)$conn->insert_id;

    $duplicate = MailQueue::enqueueResult($conn, [
        'message_id' => MailLogger::newMessageId(),
        'institution_id' => $institutionId,
        'recipient' => $recipient,
        'subject' => 'E2E duplicate provider event ' . $suffix,
        'template_key' => 'custom_notification',
        'body_html' => '<p>E2E duplicate</p>',
        'business_type' => 'snapshot',
        'business_id' => $suffix,
        'idempotency_key' => 'E2E_TEST_PROVIDER_' . $suffix,
    ]);
    assertProviderEvent(!empty($duplicate['accepted']) && !empty($duplicate['duplicate']) && ($duplicate['message_id'] ?? '') === $messageId, 'Idempotent enqueue did not resolve the existing message.');

    $conn->query("UPDATE email_queue SET status = 'provider_accepted', sent_at = DATE_SUB(created_at, INTERVAL 5 HOUR), accepted_at = DATE_SUB(created_at, INTERVAL 5 HOUR) WHERE id = {$queueId}");
    $activity = (new EmailCenterService($conn, $institutionId))->activity(['q' => $recipient, 'per_page' => 10]);
    $activityRow = $activity['activity'][0] ?? [];
    assertProviderEvent(
        !empty($activityRow['processed_at'])
        && strtotime((string)$activityRow['processed_at']) >= strtotime((string)$activityRow['created_at']),
        'Email Center displayed a processed timestamp before its creation timestamp.'
    );
    $webhookId = 'E2E_WEBHOOK_' . $suffix;
    $payload = [
        'id' => $webhookId,
        'event' => 'request',
        'email' => $recipient,
        'subject' => 'E2E provider event ' . $suffix,
        'message-id' => '<20261002.123456789@smtp-relay.brevo.com>',
        'x-mailin-custom' => "scholaraims_message_id:{$messageId}",
        'ts_event' => time(),
    ];
    $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
    $recorded = MailProviderEventService::ingestBrevo($conn, $payload, $raw);
    assertProviderEvent(($recorded['status'] ?? '') === 'recorded', 'Initial provider request event was not recorded.');
    $replay = MailProviderEventService::ingestBrevo($conn, $payload, $raw);
    assertProviderEvent(($replay['status'] ?? '') === 'duplicate', 'Webhook replay was not idempotent.');

    $delivered = $payload;
    $delivered['event'] = 'delivered';
    unset($delivered['x-mailin-custom']);
    $delivered['ts_event']++;
    $deliveredRaw = json_encode($delivered, JSON_UNESCAPED_SLASHES);
    $deliveredResult = MailProviderEventService::ingestBrevo($conn, $delivered, $deliveredRaw);
    assertProviderEvent(($deliveredResult['status'] ?? '') === 'recorded', 'Delivered event sharing the Brevo webhook ID was discarded.');
    $deliveredReplay = MailProviderEventService::ingestBrevo($conn, $delivered, $deliveredRaw);
    assertProviderEvent(($deliveredReplay['status'] ?? '') === 'duplicate', 'Delivered webhook replay was not idempotent.');

    $row = $conn->query("SELECT status, provider_message_id, delivered_at FROM email_queue WHERE id = {$queueId}")->fetch_assoc();
    assertProviderEvent(($row['status'] ?? '') === 'delivered' && !empty($row['delivered_at']), 'Delivered lifecycle state was not applied.');
    assertProviderEvent(($row['provider_message_id'] ?? '') === '20261002.123456789@smtp-relay.brevo.com', 'Provider message identity was not persisted.');

    assertProviderEvent(MailLogger::log($conn, [
        'message_id' => $logOnlyMessageId,
        'institution_id' => $institutionId,
        'recipient' => $recipient,
        'subject' => 'E2E direct diagnostic ' . $suffix,
        'template_key' => 'smtp_transport_diagnostic',
        'status' => 'provider_accepted',
        'provider_status' => 'provider_accepted',
        'tracking_mode' => 'webhook',
    ]), 'Direct diagnostic log fixture was not created.');
    $logOnlyPayload = $delivered;
    $logOnlyPayload['id'] = 'E2E_EVENT_LOG_ONLY_' . $suffix;
    $logOnlyPayload['subject'] = 'E2E direct diagnostic ' . $suffix;
    $logOnlyPayload['message-id'] = '<direct-diagnostic-' . $suffix . '@smtp-relay.brevo.com>';
    $logOnlyPayload['X-Mailin-custom'] = 'scholaraims_message_id:' . $logOnlyMessageId;
    $logOnlyPayload['ts_event']++;
    $logOnlyRaw = json_encode($logOnlyPayload, JSON_UNESCAPED_SLASHES);
    assertProviderEvent(
        (MailProviderEventService::ingestBrevo($conn, $logOnlyPayload, $logOnlyRaw)['status'] ?? '') === 'recorded',
        'Direct diagnostic delivery event was not recorded.'
    );
    $logOnly = $conn->query("SELECT status, provider_status, delivered_at FROM email_logs WHERE message_id = '" . $conn->real_escape_string($logOnlyMessageId) . "' AND institution_id = {$institutionId}")->fetch_assoc();
    assertProviderEvent(
        ($logOnly['status'] ?? '') === 'delivered'
        && ($logOnly['provider_status'] ?? '') === 'delivered'
        && !empty($logOnly['delivered_at']),
        'Direct diagnostic canonical status did not transition to delivered.'
    );

    assertProviderEvent(MailLogger::log($conn, [
        'message_id' => $ambiguousMessageId,
        'institution_id' => $institutionId,
        'recipient' => $recipient,
        'subject' => 'E2E ambiguous provider identity ' . $suffix,
        'template_key' => 'custom_notification',
        'status' => 'provider_accepted',
        'provider_status' => 'provider_accepted',
        'provider_message_id' => '20261002.123456789@smtp-relay.brevo.com',
        'tracking_mode' => 'webhook',
    ]), 'Ambiguous provider identity fixture was not created.');
    $ambiguous = $delivered;
    $ambiguous['id'] = 'E2E_EVENT_AMBIGUOUS_' . $suffix;
    $ambiguous['ts_event']++;
    $ambiguousRaw = json_encode($ambiguous, JSON_UNESCAPED_SLASHES);
    $ambiguousResult = MailProviderEventService::ingestBrevo($conn, $ambiguous, $ambiguousRaw);
    assertProviderEvent(
        ($ambiguousResult['status'] ?? '') === 'unknown_message',
        'Ambiguous provider identity was allowed to update a message lifecycle: ' . json_encode($ambiguousResult)
    );
    $ambiguousEscaped = $conn->real_escape_string($ambiguousMessageId);
    $conn->query("DELETE FROM email_logs WHERE message_id = '{$ambiguousEscaped}' AND institution_id = {$institutionId}");

    $temporal = $delivered;
    $temporal['id'] = 'E2E_EVENT_TEMPORAL_' . $suffix;
    $temporal['message-id'] = '<unknown-temporal-provider@smtp-relay.brevo.com>';
    $temporal['ts_event'] = time();
    $temporalRaw = json_encode($temporal, JSON_UNESCAPED_SLASHES);
    assertProviderEvent(
        (MailProviderEventService::ingestBrevo($conn, $temporal, $temporalRaw)['status'] ?? '') === 'recorded',
        'Unique recipient, subject, and event-time fallback did not resolve the message.'
    );

    assertProviderEvent(MailLogger::log($conn, [
        'message_id' => $ambiguousMessageId,
        'institution_id' => $institutionId,
        'recipient' => $recipient,
        'subject' => 'E2E provider event ' . $suffix,
        'template_key' => 'custom_notification',
        'status' => 'provider_accepted',
        'provider_status' => 'provider_accepted',
        'provider_message_id' => 'different-provider-message',
        'tracking_mode' => 'webhook',
    ]), 'Ambiguous event-time fixture was not created.');
    $ambiguousTemporal = $temporal;
    $ambiguousTemporal['id'] = 'E2E_EVENT_AMBIGUOUS_TEMPORAL_' . $suffix;
    $ambiguousTemporal['message-id'] = '<another-unknown-provider@smtp-relay.brevo.com>';
    $ambiguousTemporal['ts_event'] = time();
    $ambiguousTemporalRaw = json_encode($ambiguousTemporal, JSON_UNESCAPED_SLASHES);
    assertProviderEvent(
        (MailProviderEventService::ingestBrevo($conn, $ambiguousTemporal, $ambiguousTemporalRaw)['status'] ?? '') === 'unknown_message',
        'Ambiguous event-time identity was allowed to update a message lifecycle.'
    );
    $conn->query("DELETE FROM email_logs WHERE message_id = '{$ambiguousEscaped}' AND institution_id = {$institutionId}");

    $lateSent = $delivered;
    $lateSent['event'] = 'sent';
    $lateSent['ts_event']++;
    $lateRaw = json_encode($lateSent, JSON_UNESCAPED_SLASHES);
    assertProviderEvent(!empty(MailProviderEventService::ingestBrevo($conn, $lateSent, $lateRaw)['success']), 'Late provider event was rejected.');
    $state = $conn->query("SELECT status FROM email_queue WHERE id = {$queueId}")->fetch_assoc()['status'] ?? '';
    assertProviderEvent($state === 'delivered', 'Out-of-order sent event regressed delivered state.');

    $unsubscribe = $lateSent;
    $unsubscribe['event'] = 'unsubscribed';
    $unsubscribe['ts_event']++;
    $unsubscribeRaw = json_encode($unsubscribe, JSON_UNESCAPED_SLASHES);
    assertProviderEvent(!empty(MailProviderEventService::ingestBrevo($conn, $unsubscribe, $unsubscribeRaw)['success']), 'Unsubscribe event was rejected.');
    $state = $conn->query("SELECT status, compliance_status FROM email_queue WHERE id = {$queueId}")->fetch_assoc();
    assertProviderEvent(($state['status'] ?? '') === 'delivered', 'Unsubscribe corrupted historical delivery state.');
    assertProviderEvent(($state['compliance_status'] ?? '') === 'unsubscribed', 'Unsubscribe compliance state was not recorded.');
    assertProviderEvent(!empty(MailSuppression::check($conn, $institutionId, $recipient, false)['suppressed']), 'Unsubscribed recipient remained eligible for normal email.');
    assertProviderEvent(empty(MailSuppression::check($conn, $institutionId, $recipient, true)['suppressed']), 'Unsubscribe incorrectly blocked essential security email.');

    $complaint = $unsubscribe;
    $complaint['event'] = 'spam';
    $complaint['ts_event']++;
    $complaintRaw = json_encode($complaint, JSON_UNESCAPED_SLASHES);
    assertProviderEvent(!empty(MailProviderEventService::ingestBrevo($conn, $complaint, $complaintRaw)['success']), 'Spam complaint event was rejected.');
    $state = $conn->query("SELECT status, compliance_status FROM email_queue WHERE id = {$queueId}")->fetch_assoc();
    assertProviderEvent(($state['status'] ?? '') === 'delivered', 'Spam complaint corrupted historical delivery state.');
    assertProviderEvent(($state['compliance_status'] ?? '') === 'complained', 'Spam complaint compliance state was not recorded.');
    assertProviderEvent(!empty(MailSuppression::check($conn, $institutionId, $recipient, true)['suppressed']), 'Complaint did not block essential email.');

    $wrongRecipient = $payload;
    $wrongRecipient['id'] = 'E2E_EVENT_WRONG_' . $suffix;
    $wrongRecipient['email'] = 'wrong_' . $recipient;
    $wrongRaw = json_encode($wrongRecipient, JSON_UNESCAPED_SLASHES);
    $unknown = MailProviderEventService::ingestBrevo($conn, $wrongRecipient, $wrongRaw);
    assertProviderEvent(($unknown['status'] ?? '') === 'unknown_message', 'Recipient mismatch was allowed to update a message lifecycle.');

    $malformed = $payload;
    $malformed['id'] = 'E2E_EVENT_MALFORMED_' . $suffix;
    unset($malformed['x-mailin-custom']);
    $malformed['X-Mailin-custom'] = 'scholaraims_message_id:not-a-uuid';
    $malformed['message-id'] = '<unknown-provider-message@smtp-relay.brevo.com>';
    $malformedRaw = json_encode($malformed, JSON_UNESCAPED_SLASHES);
    $invalid = MailProviderEventService::ingestBrevo($conn, $malformed, $malformedRaw);
    assertProviderEvent(($invalid['status'] ?? '') === 'unknown_message', 'Malformed custom correlation data was accepted.');

    $legacy = $payload;
    $legacy['id'] = 'E2E_EVENT_LEGACY_' . $suffix;
    unset($legacy['x-mailin-custom']);
    $legacy['message-id'] = "<{$messageId}@smtp.example.test>";
    $legacyRaw = json_encode($legacy, JSON_UNESCAPED_SLASHES);
    assertProviderEvent(!empty(MailProviderEventService::ingestBrevo($conn, $legacy, $legacyRaw)['success']), 'Legacy RFC Message-ID correlation stopped working.');

    echo "Email provider event checks passed.\n";
} finally {
    $escaped = $conn->real_escape_string($messageId);
    $escapedLogOnly = $conn->real_escape_string($logOnlyMessageId);
    $escapedAmbiguous = $conn->real_escape_string($ambiguousMessageId);
    $escapedRecipient = $conn->real_escape_string($recipient);
    $conn->query("DELETE FROM email_provider_events WHERE message_id = '{$escaped}' AND institution_id = {$institutionId}");
    $conn->query("DELETE FROM email_provider_events WHERE message_id = '{$escapedLogOnly}' AND institution_id = {$institutionId}");
    $conn->query("DELETE FROM email_suppressions WHERE institution_id = {$institutionId} AND recipient = '{$escapedRecipient}'");
    if ($queueId > 0) $conn->query("DELETE FROM email_queue WHERE id = {$queueId}");
    $conn->query("DELETE FROM email_logs WHERE message_id = '{$escapedLogOnly}' AND institution_id = {$institutionId}");
    $conn->query("DELETE FROM email_logs WHERE message_id = '{$escapedAmbiguous}' AND institution_id = {$institutionId}");
    if ($previousHealthRow) {
        $previousHealth = $conn->real_escape_string((string)$previousHealthRow['setting_value']);
        $conn->query("INSERT INTO app_settings (setting_key, setting_value) VALUES ('{$healthKeyEscaped}', '{$previousHealth}') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    } else {
        $conn->query("DELETE FROM app_settings WHERE setting_key = '{$healthKeyEscaped}'");
    }
}
