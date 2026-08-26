<?php

class MailConfig
{
    public static function value(string $key, string $default = ''): string
    {
        $value = $_ENV[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return (string)$value;
    }

    public static function mode(): string
    {
        $mode = strtolower(trim(self::value('MAIL_MODE', 'sync')));
        return in_array($mode, ['sync', 'queue', 'log'], true) ? $mode : 'sync';
    }

    public static function isEnabled(?string $channel = null): bool
    {
        if (strtolower(self::value('SMTP_ENABLED', 'true')) === 'false') {
            return false;
        }

        if ($channel) {
            $flag = 'SMTP_' . strtoupper($channel);
            if (strtolower(self::value($flag, 'true')) === 'false') {
                return false;
            }
        }

        return true;
    }

    public static function smtp(): array
    {
        return [
            'host' => self::value('MAIL_HOST', 'smtp.gmail.com'),
            'port' => (int)self::value('MAIL_PORT', '587'),
            'user' => self::value('MAIL_USER'),
            'pass' => str_replace(' ', '', self::value('MAIL_PASS')),
            'from' => self::value('MAIL_FROM', 'noreply@scholaraims.com'),
            'from_name' => self::value('MAIL_FROM_NAME', 'ScholarAIMS'),
        ];
    }
}
