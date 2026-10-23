<?php

class MailConfig
{
    private const DATABASE_KEYS = [
        'SMTP_ENABLED',
        'SMTP_AUTH_SEC',
        'SMTP_ENROLLMENT',
        'SMTP_ADMISSIONS',
        'SMTP_FINANCE',
        'SMTP_LIBRARY',
        'SMTP_STAFF_MGMT',
        'SECURITY_ALERT_EMAILS_ENABLED',
        'SECURITY_ALERT_NEW_DEVICE',
        'SECURITY_ALERT_NEW_NETWORK',
        'SECURITY_ALERT_REPEATED_LOGIN_FAILURE',
        'SECURITY_ALERT_MASS_EXPORT',
        'SECURITY_ALERT_PERMISSION_CHANGE',
        'MAIL_MODE',
        'MAIL_HOST',
        'MAIL_PORT',
        'MAIL_USER',
        'MAIL_PASS',
        'MAIL_FROM',
        'MAIL_FROM_NAME',
        'APP_URL',
        'BREVO_WEBHOOK_TOKEN',
        'BREVO_WEBHOOK_ID',
    ];

    private static array $databaseValues = [];

    private const CHANNEL_FLAGS = [
        'AUTH_SEC' => 'SMTP_AUTH_SEC',
        'ENROLLMENT' => 'SMTP_ENROLLMENT',
        'ADMISSIONS' => 'SMTP_ADMISSIONS',
        'FINANCE' => 'SMTP_FINANCE',
        'LIBRARY' => 'SMTP_LIBRARY',
        'STAFF_MGMT' => 'SMTP_STAFF_MGMT',
    ];

    public static function isEnvironmentLocked(): bool
    {
        $value = $_ENV['MAIL_CONFIG_LOCKED'] ?? getenv('MAIL_CONFIG_LOCKED');
        return strtolower(trim((string)$value)) === 'true';
    }

    /**
     * Load installation-owned GUI settings. Explicitly locked deployments remain
     * environment-only; otherwise saved GUI values override environment fallbacks.
     */
    public static function bootstrap(mysqli $conn): void
    {
        self::$databaseValues = [];
        if (self::isEnvironmentLocked()) {
            return;
        }

        $quoted = implode(',', array_map(static fn(string $key): string => "'" . $key . "'", self::DATABASE_KEYS));
        $result = $conn->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ($quoted)");
        if (!$result) {
            return;
        }

        while ($row = $result->fetch_assoc()) {
            $key = (string)$row['setting_key'];
            $value = (string)($row['setting_value'] ?? '');
            if (in_array($key, ['MAIL_PASS', 'BREVO_WEBHOOK_TOKEN'], true) && $value !== '') {
                require_once dirname(__DIR__) . '/SecurityHelper.php';
                $value = SecurityHelper::decrypt($value);
            }
            self::$databaseValues[$key] = $value;
        }
    }

    public static function isDatabaseManaged(): bool
    {
        return !self::isEnvironmentLocked() && self::$databaseValues !== [];
    }

    public static function value(string $key, string $default = ''): string
    {
        if (!self::isEnvironmentLocked() && array_key_exists($key, self::$databaseValues)) {
            return self::$databaseValues[$key];
        }
        $value = $_ENV[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return (string)$value;
    }

    public static function mode(): string
    {
        $mode = strtolower(trim(self::value('MAIL_MODE')));
        return in_array($mode, ['sync', 'queue', 'log'], true) ? $mode : 'log';
    }

    public static function isEnabled(?string $channel = null): bool
    {
        if (strtolower(self::value('SMTP_ENABLED', 'false')) !== 'true') {
            return false;
        }

        if ($channel) {
            $channel = strtoupper(trim($channel));
            if (!isset(self::CHANNEL_FLAGS[$channel])) {
                return false;
            }

            $flag = self::CHANNEL_FLAGS[$channel];
            $enabled = self::value($flag);
            if ($enabled === '' && $channel === 'ADMISSIONS') {
                $enabled = self::value('SMTP_ENROLLMENT');
            }
            if (strtolower($enabled) !== 'true') {
                return false;
            }
        }

        return true;
    }

    public static function isSecurityAlertEmailEnabled(string $alertType): bool
    {
        $flags = [
            'new_device' => 'SECURITY_ALERT_NEW_DEVICE',
            'new_network' => 'SECURITY_ALERT_NEW_NETWORK',
            'repeated_login_failure' => 'SECURITY_ALERT_REPEATED_LOGIN_FAILURE',
            'mass_export' => 'SECURITY_ALERT_MASS_EXPORT',
            'permission_change' => 'SECURITY_ALERT_PERMISSION_CHANGE',
        ];
        if (!isset($flags[$alertType])) {
            return false;
        }
        return strtolower(self::value('SECURITY_ALERT_EMAILS_ENABLED', 'true')) === 'true'
            && strtolower(self::value($flags[$alertType], 'true')) === 'true';
    }

    public static function smtp(): array
    {
        return [
            'host' => trim(self::value('MAIL_HOST')),
            'port' => (int)self::value('MAIL_PORT', '0'),
            'user' => self::value('MAIL_USER'),
            'pass' => self::value('MAIL_PASS'),
            'from' => trim(self::value('MAIL_FROM')),
            'from_name' => trim(self::value('MAIL_FROM_NAME', 'ScholarAIMS')),
            'timeout' => max(5, min(10, (int)self::value('MAIL_TIMEOUT_SECONDS', '10'))),
        ];
    }

    public static function smtpValidationErrors(): array
    {
        $smtp = self::smtp();
        $errors = [];
        if ($smtp['host'] === '' || !preg_match('/^[a-zA-Z0-9.-]+$/', $smtp['host'])) {
            $errors[] = 'MAIL_HOST';
        }
        if (!in_array($smtp['port'], [465, 587, 2525], true)) {
            $errors[] = 'MAIL_PORT';
        }
        if (!filter_var($smtp['from'], FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $smtp['from'])) {
            $errors[] = 'MAIL_FROM';
        }
        if ($smtp['user'] === '' || preg_match('/[\r\n]/', $smtp['user'])) {
            $errors[] = 'MAIL_USER';
        }
        if ($smtp['pass'] === '') {
            $errors[] = 'MAIL_PASS';
        }
        if (preg_match('/[\r\n]/', $smtp['from_name'])) {
            $errors[] = 'MAIL_FROM_NAME';
        }
        return $errors;
    }

    public static function deliveryTrackingMode(): string
    {
        $host = strtolower(trim(self::smtp()['host']));
        $isBrevo = $host === 'smtp-relay.brevo.com'
            || str_ends_with($host, '.brevo.com')
            || str_ends_with($host, '.mailin.fr');
        return $isBrevo
            && self::value('BREVO_WEBHOOK_ID') !== ''
            && strlen(self::value('BREVO_WEBHOOK_TOKEN')) >= 32
            ? 'webhook'
            : 'untracked';
    }
}
