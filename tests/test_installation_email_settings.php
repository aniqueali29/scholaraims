<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/InstitutionService.php';
require_once __DIR__ . '/../includes/SecurityHelper.php';

function installation_mail_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$keys = [
    'SMTP_ENABLED', 'SMTP_AUTH_SEC', 'SMTP_ENROLLMENT', 'SMTP_ADMISSIONS',
    'SMTP_FINANCE', 'SMTP_LIBRARY', 'SMTP_STAFF_MGMT', 'MAIL_MODE',
    'MAIL_HOST', 'MAIL_PORT', 'MAIL_USER', 'MAIL_PASS', 'MAIL_FROM', 'MAIL_FROM_NAME',
    'APP_URL', 'BREVO_WEBHOOK_TOKEN', 'BREVO_WEBHOOK_ID',
];
$quoted = implode(',', array_map(static fn(string $key): string => "'" . $key . "'", $keys));
$original = [];
$result = $conn->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ($quoted)");
while ($result && $row = $result->fetch_assoc()) {
    $original[(string)$row['setting_key']] = (string)($row['setting_value'] ?? '');
}
$previousLock = $_ENV['MAIL_CONFIG_LOCKED'] ?? null;
$institutionId = 0;

try {
    unset($_ENV['MAIL_CONFIG_LOCKED']);
    MailConfig::bootstrap($conn);

    $suffix = bin2hex(random_bytes(4));
    $name = 'DEV_TEST Installation Mail ' . $suffix;
    $email = 'dev_test_install_mail_' . $suffix . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $name, $email);
    installation_mail_assert($stmt->execute(), 'Could not create test institution.');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $password = 'DEV_TEST smtp password with spaces';
    $save = (new InstitutionService($conn))->updateSmtpSettings($institutionId, [
        'smtp_enabled' => 'true',
        'smtp_auth_sec' => 'true',
        'smtp_admissions' => 'true',
        'mail_mode' => 'queue',
        'mail_host' => 'smtp.example.test',
        'mail_port' => '587',
        'mail_user' => 'dev-test@example.test',
        'smtp_password_replacement' => $password,
        'mail_from' => 'dev-test@example.test',
        'mail_from_name' => 'DEV TEST ScholarAIMS',
    ], 'DEV_TEST installation owner', true);

    installation_mail_assert(!empty($save['success']), 'Installation owner could not save SMTP settings.');
    installation_mail_assert(MailConfig::isDatabaseManaged(), 'Saved SMTP settings were not loaded from database storage.');
    installation_mail_assert(MailConfig::smtp()['pass'] === $password, 'Encrypted SMTP password did not round-trip.');

    $stmt = $conn->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'MAIL_PASS'");
    $stmt->execute();
    $stored = (string)($stmt->get_result()->fetch_assoc()['setting_value'] ?? '');
    $stmt->close();
    installation_mail_assert($stored !== '' && $stored !== $password, 'SMTP password was stored in plaintext.');
    installation_mail_assert(SecurityHelper::decrypt($stored) === $password, 'Stored SMTP password is not decryptable with APP_KEY.');

    $localWebhook = (new InstitutionService($conn))->connectBrevoWebhook(
        $institutionId,
        'xkeysib-DEV_TEST_API_KEY_NOT_STORED',
        'http://localhost/scholaraims',
        'DEV_TEST installation owner'
    );
    installation_mail_assert(empty($localWebhook['success']), 'Brevo webhook accepted a localhost callback URL.');
    $apiKeyLeak = $conn->query("SELECT COUNT(*) AS cnt FROM app_settings WHERE setting_value LIKE '%DEV_TEST_API_KEY_NOT_STORED%'");
    installation_mail_assert((int)($apiKeyLeak->fetch_assoc()['cnt'] ?? 0) === 0, 'Brevo API key was persisted in application settings.');

    $institutionServiceSource = file_get_contents(__DIR__ . '/../includes/InstitutionService.php');
    installation_mail_assert(
        $institutionServiceSource !== false
            && str_contains($institutionServiceSource, 'brevoPersistenceFailure(')
            && str_contains($institutionServiceSource, '$token = bin2hex(random_bytes(32));')
            && str_contains($institutionServiceSource, "'DELETE',")
            && str_contains($institutionServiceSource, "'BREVO_WEBHOOK_SETUP_ROLLED_BACK'")
            && str_contains($institutionServiceSource, "'BREVO_WEBHOOK_SETUP_REQUIRES_REVIEW'"),
        'Brevo setup compensates remote create/update changes when local persistence fails.'
    );

    $installer = file_get_contents(__DIR__ . '/../install/index.php');
    installation_mail_assert(
        is_string($installer)
        && str_contains($installer, 'name="app_url"')
        && str_contains($installer, 'APP_URL=$app_url'),
        'GUI installer does not capture and persist the public portal URL.'
    );

    $_ENV['MAIL_CONFIG_LOCKED'] = 'true';
    MailConfig::bootstrap($conn);
    installation_mail_assert(!MailConfig::isDatabaseManaged(), 'Environment lock did not disable database-managed mail settings.');
    $blocked = (new InstitutionService($conn))->updateSmtpSettings($institutionId, [
        'mail_mode' => 'log',
    ], 'DEV_TEST installation owner', true);
    installation_mail_assert(empty($blocked['success']), 'Environment-locked SMTP settings remained writable.');

    echo "Installation email settings tests passed.\n";
} finally {
    unset($_ENV['MAIL_CONFIG_LOCKED']);
    $conn->query("DELETE FROM app_settings WHERE setting_key IN ($quoted)");
    if ($original) {
        $stmt = $conn->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)');
        foreach ($original as $key => $value) {
            $stmt->bind_param('ss', $key, $value);
            $stmt->execute();
        }
        $stmt->close();
    }
    if ($institutionId > 0) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    if ($previousLock !== null) {
        $_ENV['MAIL_CONFIG_LOCKED'] = $previousLock;
    }
    MailConfig::bootstrap($conn);
}
