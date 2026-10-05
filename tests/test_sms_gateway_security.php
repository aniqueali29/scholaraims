<?php
putenv('APP_KEY=sms-gateway-security-test-key');
require_once __DIR__ . '/../includes/SmsService.php';

$authFailure = classifyMessagingProviderFailure('smsgate', 401, false);
sms_gateway_assert(($authFailure['error_code'] ?? '') === 'SMSGATE_AUTH_REJECTED' && empty($authFailure['retryable']), 'SMS Gate authentication failures are permanent and safely classified');
$rateFailure = classifyMessagingProviderFailure('smsgate', 429, false);
sms_gateway_assert(($rateFailure['error_code'] ?? '') === 'SMSGATE_HTTP_429' && !empty($rateFailure['retryable']), 'SMS Gate rate limits are retryable');
$serverFailure = classifyMessagingProviderFailure('twilio', 503, false);
sms_gateway_assert(($serverFailure['error_code'] ?? '') === 'TWILIO_HTTP_503' && !empty($serverFailure['retryable']), 'Twilio server failures are retryable');
$transportFailure = classifyMessagingProviderFailure('twilio', 0, true);
sms_gateway_assert(($transportFailure['status'] ?? '') === 'uncertain' && empty($transportFailure['retryable']), 'ambiguous transport failures are quarantined instead of blind-retried');

$validCipher = SecurityHelper::encrypt('cloud-password');
$validCredentials = SmsService::credentialHealthFromSettings([
    'messaging_mode' => 'sms',
    'messaging_service' => 'smsgate_cloud',
    'smsgate_username' => 'cloud-user',
    'smsgate_password' => $validCipher,
]);
sms_gateway_assert(!empty($validCredentials['configured']), 'decryptable SMS Gate credentials report ready');
$invalidCredentials = SmsService::credentialHealthFromSettings([
    'messaging_mode' => 'sms',
    'messaging_service' => 'smsgate_cloud',
    'smsgate_username' => 'cloud-user',
    'smsgate_password' => substr($validCipher, 0, -2) . 'xx',
]);
sms_gateway_assert(
    empty($invalidCredentials['configured']) && ($invalidCredentials['code'] ?? '') === 'SMSGATE_SECRET_UNREADABLE',
    'unreadable SMS Gate password is reported as requiring re-entry'
);

function sms_gateway_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    echo "[PASS] {$message}\n";
}

$cloud = resolveSmsGateEndpoint('https://api.sms-gate.app:443');
sms_gateway_assert(!empty($cloud['success']) && $cloud['mode'] === 'cloud', 'official SMS Gate Cloud endpoint is accepted');
sms_gateway_assert($cloud['send_url'] === 'https://api.sms-gate.app/3rdparty/v1/messages', 'cloud send path is canonical HTTPS');
sms_gateway_assert($cloud['token_url'] === 'https://api.sms-gate.app/3rdparty/v1/auth/token', 'cloud JWT token path is canonical HTTPS');

$local = resolveSmsGateEndpoint('192.168.10.25:8080');
sms_gateway_assert(!empty($local['success']) && $local['mode'] === 'local', 'RFC1918 SMS Gate device is accepted');
sms_gateway_assert($local['send_url'] === 'http://192.168.10.25:8080/message', 'local device uses its documented message endpoint');

$rejectedLocalSend = sendSmsGateApp('192.168.10.25:8080', 'user', 'secret', '+923001234567', 'test');
sms_gateway_assert(
    ($rejectedLocalSend['error_code'] ?? '') === 'SMSGATE_INSECURE_LAN_NOT_ALLOWED',
    'local HTTP transport is fail-closed without explicit trusted-LAN opt-in'
);

foreach (['127.0.0.1:8080', '169.254.169.254:80', '8.8.8.8:443', 'evil.example:443', 'https://api.sms-gate.app.evil.test'] as $blocked) {
    sms_gateway_assert(empty(resolveSmsGateEndpoint($blocked)['success']), "blocked unsafe gateway target {$blocked}");
}

$serviceSource = file_get_contents(__DIR__ . '/../includes/InstitutionService.php');
$workerSource = file_get_contents(__DIR__ . '/../includes/SmsService.php');
$helperSource = file_get_contents(__DIR__ . '/../includes/sms_helper.php');
sms_gateway_assert(str_contains((string)$serviceSource, "max(1, min(100"), 'batch size is clamped server-side');
sms_gateway_assert(str_contains((string)$serviceSource, "max(100, min(30000"), 'batch delay is clamped server-side');
sms_gateway_assert(str_contains((string)$serviceSource, 'smsgate_allow_insecure_lan'), 'trusted-LAN opt-in is validated and persisted server-side');
sms_gateway_assert(str_contains((string)$workerSource, 'usleep($batchDelayMs * 1000)'), 'worker enforces server-side tenant pacing');
sms_gateway_assert(str_contains((string)$workerSource, "!empty(\$providerSnapshot['allow_insecure_lan'])"), 'worker passes the immutable trusted-LAN policy snapshot to the provider adapter');
sms_gateway_assert(str_contains((string)$helperSource, '"withDeliveryReport" => true'), 'SMS Gate cloud requests ask for final delivery reports');
sms_gateway_assert(str_contains((string)$helperSource, '"ttl" => 86400'), 'SMS Gate cloud requests expire after 24 hours');
sms_gateway_assert(
    str_contains((string)$helperSource, "['messages:send']")
        && str_contains((string)$helperSource, "['messages:read']")
        && str_contains((string)$helperSource, "'Authorization: Bearer ' . \$cloudToken"),
    'SMS Gate Cloud message and status APIs use scoped JWT Bearer authentication'
);
sms_gateway_assert(str_contains((string)$workerSource, "(string)(\$msg['message_uuid'] ?? '')"), 'SMS Gate receives the stable outbox UUID for provider-side deduplication');

$controllerSource = file_get_contents(__DIR__ . '/../student_management/institution_profile.php');
$settingsViewSource = file_get_contents(__DIR__ . '/../student_management/views/settings/institution_profile/tab_sms.php');
sms_gateway_assert(str_contains((string)$controllerSource, "=== 'provider_accepted'"), 'live test reports provider acceptance truthfully');
sms_gateway_assert(str_contains((string)$workerSource, 'SMSGATE_SECRET_UNREADABLE'), 'live test distinguishes an unreadable encrypted password');
sms_gateway_assert(str_contains((string)$settingsViewSource, '$credential_label'), 'settings summary uses verified credential health');
sms_gateway_assert(str_contains((string)$settingsViewSource, 'Re-enter password') || str_contains((string)$workerSource, 'Re-enter password'), 'settings provide an actionable password re-entry state');
sms_gateway_assert(!str_contains((string)$workerSource, "'api_result' =>"), 'live test never returns a raw provider payload');
sms_gateway_assert(!preg_match("/'response'\s*=>\s*\$respData/", (string)$helperSource), 'provider adapters do not expose raw success responses');

echo "SMS gateway security checks passed.\n";
