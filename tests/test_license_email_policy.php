<?php
define('LICENSE_MAIL_NO_BOOTSTRAP', true);
define('L_SECRET_KEY', str_repeat('k', 64));
define('APP_MAIL_FROM', 'noreply@scholaraims.test');
define('APP_MAIL_SUPPORT', 'support@scholaraims.test');
define('APP_NAME', 'Scholar Aims Test');
$licenseMailTestEnv = ['LICENSE_MAIL_ENABLED' => 'false'];
function license_server_env_value(string $key, string $default = ''): string
{
    global $licenseMailTestEnv;
    return (string)($licenseMailTestEnv[$key] ?? $default);
}
function log_admin_activity($conn, $action, $details = ''): void {}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../license_server/mailer.php';
require_once __DIR__ . '/../license_server/mail_provider_events.php';

function assertLicenseMail(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$uuid = license_mail_uuid_v4();
assertLicenseMail((bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid), 'Message identity is not UUID v4.');

$secret = bin2hex(random_bytes(32));
$payload = ['html' => '<p>License ACT-TEST-SECRET</p>'];
$encrypted = license_mail_encrypt_payload($payload, $secret);
assertLicenseMail(!str_contains($encrypted, 'ACT-TEST-SECRET'), 'Protected outbox payload exposes its secret.');
assertLicenseMail(license_mail_decrypt_payload($encrypted, $secret) === $payload, 'Protected outbox payload does not round-trip.');
assertLicenseMail(license_mail_decrypt_payload($encrypted, str_repeat('x', 64)) === [], 'Wrong encryption key decrypted the outbox payload.');

assertLicenseMail(license_mail_due_threshold(30) === 30, '30-day reminder threshold failed.');
assertLicenseMail(license_mail_due_threshold(20) === 30, 'Missed 30-day reminder was not caught up.');
assertLicenseMail(license_mail_due_threshold(10) === 14, 'Missed 14-day reminder was not caught up.');
assertLicenseMail(license_mail_due_threshold(2) === 3, 'Missed 3-day reminder was not caught up.');
assertLicenseMail(license_mail_due_threshold(-1) === null, 'Expired license was scheduled for a reminder.');

$webhookToken = bin2hex(random_bytes(32));
assertLicenseMail(license_mail_authenticate_bearer($webhookToken, 'Bearer ' . $webhookToken), 'Valid webhook token was rejected.');
assertLicenseMail(!license_mail_authenticate_bearer('short', 'Bearer short'), 'Weak webhook token was accepted.');
assertLicenseMail(!license_mail_authenticate_bearer($webhookToken, 'Bearer wrong'), 'Wrong webhook token was accepted.');
assertLicenseMail(license_mail_message_id_from_custom('foo:bar|license_message_id:' . $uuid) === $uuid, 'Brevo custom correlation failed.');
assertLicenseMail(license_mail_message_id_from_custom('license_message_id:not-a-uuid') === null, 'Malformed correlation was accepted.');

assertLicenseMail(!license_mail_should_apply_state('delivered', 'provider_accepted'), 'Late sent event regressed delivery.');
assertLicenseMail(license_mail_should_apply_state('deferred', 'delivered'), 'Delivery did not advance a deferred message.');
assertLicenseMail(license_mail_should_apply_state('delivered', 'complained'), 'Complaint could not override prior delivery.');
assertLicenseMail(!license_mail_should_apply_state('complained', 'delivered'), 'Late delivery erased a complaint.');

$licenseRoot = realpath(__DIR__ . '/../license_server');
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($licenseRoot, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $source = file_get_contents($file->getPathname());
    assertLicenseMail(!preg_match('/\bmail\s*\(/', $source), $file->getFilename() . ' uses native mail().');
    assertLicenseMail(!str_contains($source, 'SmtpClient'), $file->getFilename() . ' imports the portal SMTP client.');
    assertLicenseMail(!preg_match('#\.\./includes/(?:Mail|email_service)#i', $source), $file->getFilename() . ' imports portal mail infrastructure.');
}

$migration = file_get_contents($licenseRoot . '/migrations/13_license_email_outbox.sql');
assertLicenseMail(str_contains($migration, 'uniq_license_mail_idempotency'), 'License outbox lacks a unique idempotency key.');
assertLicenseMail(str_contains($migration, 'uniq_license_provider_event'), 'License provider events lack replay protection.');

$licenseController = file_get_contents($licenseRoot . '/licenses.php');
assertLicenseMail(str_contains($licenseController, 'begin_transaction()') && str_contains($licenseController, 'LicenseMailService::stage'), 'License creation does not stage mail transactionally.');
assertLicenseMail(!str_contains($licenseController, 'Activation Secret: " . htmlspecialchars($raw_activation_token)'), 'Generated activation secret is exposed in the admin flash message.');
assertLicenseMail(str_contains($licenseController, "case 'correct_email':"), 'License Manager lacks a controlled customer-email correction action.');
assertLicenseMail(str_contains($licenseController, "status = 'canceled'") && str_contains($licenseController, "payload_ciphertext = '[redacted]'"), 'Email correction does not cancel and redact superseded pending credentials.');
assertLicenseMail(str_contains($licenseController, 'license-email-corrected:'), 'Email correction does not issue fresh activation credentials idempotently.');
$transportSource = file_get_contents($licenseRoot . '/mailer.php');
assertLicenseMail(str_contains($transportSource, "\$httpCode === 429 ? 'failed' : (\$httpCode >= 500 ? 'uncertain'"), 'Ambiguous provider 5xx responses are retried blindly.');

$conn->query('DROP TEMPORARY TABLE IF EXISTS license_email_provider_events');
$conn->query('DROP TEMPORARY TABLE IF EXISTS license_email_outbox');
$conn->query('DROP TEMPORARY TABLE IF EXISTS license_reminders');
$conn->query("CREATE TEMPORARY TABLE license_email_outbox (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_id CHAR(36) NOT NULL UNIQUE,
    message_type VARCHAR(48) NOT NULL,
    license_type ENUM('portal', 'addon') NOT NULL,
    license_id INT UNSIGNED NOT NULL,
    reminder_days INT NULL,
    expiry_date DATE NULL,
    recipient VARCHAR(191) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    payload_ciphertext MEDIUMTEXT NOT NULL,
    idempotency_key VARCHAR(191) NOT NULL UNIQUE,
    status VARCHAR(24) NOT NULL DEFAULT 'pending',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    scheduled_at DATETIME NOT NULL,
    claim_token CHAR(64) NULL,
    lease_expires_at DATETIME NULL,
    delivery_started_at DATETIME NULL,
    provider_message_id VARCHAR(255) NULL,
    last_error VARCHAR(500) NULL,
    accepted_at DATETIME NULL,
    delivered_at DATETIME NULL,
    bounced_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$conn->query("CREATE TEMPORARY TABLE license_reminders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    license_type ENUM('portal', 'addon') NOT NULL,
    license_id INT UNSIGNED NOT NULL,
    reminder_days INT NOT NULL,
    expiry_date DATE NOT NULL,
    sent_at DATETIME NOT NULL,
    UNIQUE KEY uniq_reminder (license_type, license_id, reminder_days, expiry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$conn->query("CREATE TEMPORARY TABLE license_email_provider_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(24) NOT NULL,
    provider_event_id VARCHAR(100) NOT NULL,
    message_id CHAR(36) NOT NULL,
    event_type VARCHAR(32) NOT NULL,
    recipient VARCHAR(191) NOT NULL,
    provider_message_id VARCHAR(255) NULL,
    payload_hash CHAR(64) NOT NULL,
    occurred_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_license_provider_event (provider, provider_event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$recipient = 'license_mail_test@example.invalid';
$staged = LicenseMailService::stage($conn, 'license_issued', 'portal', 101, $recipient, 'License issued', '<p>secret</p>', 'license-test:101');
$duplicate = LicenseMailService::stage($conn, 'license_issued', 'portal', 101, $recipient, 'License issued', '<p>secret</p>', 'license-test:101');
assertLicenseMail(!empty($staged['accepted']) && empty($staged['duplicate']), 'License email was not staged.');
assertLicenseMail(!empty($duplicate['duplicate']) && $duplicate['message_id'] === $staged['message_id'], 'Outbox idempotency failed.');
assertLicenseMail((int)$conn->query("SELECT COUNT(*) c FROM license_email_outbox WHERE idempotency_key = 'license-test:101'")->fetch_assoc()['c'] === 1, 'Duplicate outbox row was created.');
assertLicenseMail(LicenseMailService::latestState($conn, 'portal', 101, true) === 'pending', 'Latest activation-email state was not found.');
assertLicenseMail(LicenseMailService::blocksSecretReissue('pending'), 'Pending activation email did not block secret replacement.');
assertLicenseMail(LicenseMailService::blocksSecretReissue('uncertain'), 'Uncertain activation email did not block secret replacement.');
assertLicenseMail(!LicenseMailService::blocksSecretReissue('dead_letter'), 'Dead-letter activation email incorrectly blocked controlled replacement.');

$transportCalls = 0;
$fakeTransport = static function () use (&$transportCalls): array {
    $transportCalls++;
    return ['status' => 'provider_accepted', 'provider_message_id' => 'brevo-test-' . $transportCalls];
};
$summary = LicenseMailService::processPending($conn, 10, $fakeTransport);
assertLicenseMail($summary['provider_accepted'] === 1 && $transportCalls === 1, 'Worker did not submit the durable message exactly once.');
$accepted = $conn->query("SELECT status, payload_ciphertext FROM license_email_outbox WHERE idempotency_key = 'license-test:101'")->fetch_assoc();
assertLicenseMail($accepted['status'] === 'provider_accepted' && $accepted['payload_ciphertext'] === '[redacted]', 'Provider acceptance was not stored and redacted.');
LicenseMailService::processPending($conn, 10, $fakeTransport);
assertLicenseMail($transportCalls === 1, 'Terminal license email was submitted twice.');

$preSubmit = LicenseMailService::stage($conn, 'license_issued', 'portal', 102, $recipient, 'Pre-submit crash', '<p>retry</p>', 'license-test:102');
$safePre = $conn->real_escape_string($preSubmit['message_id']);
$conn->query("UPDATE license_email_outbox SET status='processing', attempts=1, claim_token='lost', lease_expires_at=DATE_SUB(NOW(), INTERVAL 1 MINUTE), delivery_started_at=NULL WHERE message_id='{$safePre}'");
LicenseMailService::processPending($conn, 10, $fakeTransport);
$preSubmitState = $conn->query("SELECT status FROM license_email_outbox WHERE message_id='{$safePre}'")->fetch_assoc()['status'];
assertLicenseMail($preSubmitState === 'provider_accepted', 'Pre-submission crash was not retried safely.');

$postSubmit = LicenseMailService::stage($conn, 'license_issued', 'portal', 103, $recipient, 'Post-submit crash', '<p>quarantine</p>', 'license-test:103');
$safePost = $conn->real_escape_string($postSubmit['message_id']);
$conn->query("UPDATE license_email_outbox SET status='processing', attempts=1, claim_token='lost', lease_expires_at=DATE_SUB(NOW(), INTERVAL 1 MINUTE), delivery_started_at=NOW() WHERE message_id='{$safePost}'");
LicenseMailService::processPending($conn, 10, $fakeTransport);
$postSubmitState = $conn->query("SELECT status, payload_ciphertext FROM license_email_outbox WHERE message_id='{$safePost}'")->fetch_assoc();
assertLicenseMail($postSubmitState['status'] === 'uncertain' && $postSubmitState['payload_ciphertext'] === '[redacted]', 'Post-submission crash was not quarantined.');

$deliveryPayload = [
    'id' => 'license-event-1',
    'event' => 'delivered',
    'email' => $recipient,
    'message-id' => 'brevo-internal-1',
    'X-Mailin-custom' => 'license_message_id:' . $staged['message_id'],
    'ts_event' => time(),
];
$raw = json_encode($deliveryPayload, JSON_UNESCAPED_SLASHES);
assertLicenseMail(LicenseMailProviderEvents::ingestBrevo($conn, $deliveryPayload, $raw)['status'] === 'recorded', 'Delivery event was not recorded.');
assertLicenseMail(LicenseMailProviderEvents::ingestBrevo($conn, $deliveryPayload, $raw)['status'] === 'duplicate', 'Provider replay was not idempotent.');
assertLicenseMail($conn->query("SELECT status FROM license_email_outbox WHERE message_id='{$staged['message_id']}'")->fetch_assoc()['status'] === 'delivered', 'Delivery state was not applied.');

$lateSent = $deliveryPayload;
$lateSent['id'] = 'license-event-2';
$lateSent['event'] = 'sent';
LicenseMailProviderEvents::ingestBrevo($conn, $lateSent, json_encode($lateSent));
assertLicenseMail($conn->query("SELECT status FROM license_email_outbox WHERE message_id='{$staged['message_id']}'")->fetch_assoc()['status'] === 'delivered', 'Late sent event regressed delivery.');

$complaint = $deliveryPayload;
$complaint['id'] = 'license-event-3';
$complaint['event'] = 'spam';
LicenseMailProviderEvents::ingestBrevo($conn, $complaint, json_encode($complaint));
assertLicenseMail($conn->query("SELECT status FROM license_email_outbox WHERE message_id='{$staged['message_id']}'")->fetch_assoc()['status'] === 'complained', 'Complaint did not override delivery.');

$conn->query("UPDATE license_email_provider_events SET created_at = DATE_SUB(NOW(), INTERVAL 366 DAY)");
$conn->query("UPDATE license_email_outbox SET updated_at = DATE_SUB(NOW(), INTERVAL 366 DAY) WHERE message_id='{$safePost}'");
$retention = LicenseMailService::applyRetention($conn);
assertLicenseMail($retention['events_deleted'] === 3, 'Expired license provider events were not deleted.');
assertLicenseMail($retention['messages_deleted'] === 0, 'Uncertain message was deleted before reconciliation.');
$conn->query("UPDATE license_email_outbox SET updated_at = DATE_SUB(NOW(), INTERVAL 366 DAY) WHERE message_id='{$staged['message_id']}'");
$retention = LicenseMailService::applyRetention($conn);
assertLicenseMail($retention['messages_deleted'] === 1, 'Expired terminal license email was not deleted.');

echo "License email policy checks passed.\n";
