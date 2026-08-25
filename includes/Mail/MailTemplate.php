<?php

class MailTemplate
{
    public static function defaultKeys(): array
    {
        return [
            'auth_verify',
            'welcome',
            'password_reset_otp',
            'password_changed',
            'session_delete_otp',
            'backup_restore_otp',
            'registration_received',
            'admission_approved',
            'admission_rejected',
            'fee_invoice',
            'payment_confirmation',
            'staff_credentials',
            'staff_password_reset',
            'custom_notification',
        ];
    }

    public static function loadDefault(string $templateKey): array
    {
        $templatePath = __DIR__ . '/templates/' . basename($templateKey) . '.php';
        if (!is_file($templatePath)) {
            throw new InvalidArgumentException("Mail template not found: {$templateKey}");
        }

        $template = require $templatePath;
        if (!is_array($template)) {
            throw new RuntimeException("Mail template must return an array: {$templateKey}");
        }

        return $template;
    }

    public static function ensureOverridesTable(?mysqli $conn): bool
    {
        if (!$conn || $conn->connect_error) {
            return false;
        }

        $created = (bool)$conn->query("CREATE TABLE IF NOT EXISTS email_template_overrides (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            institution_id INT NOT NULL,
            template_key VARCHAR(100) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            intro TEXT NOT NULL,
            note TEXT NULL,
            button_text VARCHAR(100) NULL,
            button_url TEXT NULL,
            updated_by VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_email_template_institution_key (institution_id, template_key),
            INDEX idx_email_template_institution (institution_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        return $created
            && self::ensureColumn($conn, 'button_text', "ALTER TABLE email_template_overrides ADD COLUMN button_text VARCHAR(100) NULL AFTER note")
            && self::ensureColumn($conn, 'button_url', "ALTER TABLE email_template_overrides ADD COLUMN button_url TEXT NULL AFTER button_text");
    }

    private static function ensureColumn(mysqli $conn, string $column, string $ddl): bool
    {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_template_overrides' AND COLUMN_NAME = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('s', $column);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $stmt->close();
            return true;
        }
        $stmt->close();

        return (bool)$conn->query($ddl);
    }

    public static function overrides(mysqli $conn, int $institutionId): array
    {
        if (!self::ensureOverridesTable($conn)) {
            return [];
        }

        $stmt = $conn->prepare("SELECT template_key, subject, intro, note, button_text, button_url FROM email_template_overrides WHERE institution_id = ?");
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $overrides = [];
        while ($row = $res->fetch_assoc()) {
            $overrides[$row['template_key']] = $row;
        }
        $stmt->close();

        return $overrides;
    }

    public static function saveOverrides(mysqli $conn, int $institutionId, array $templates, string $updatedBy): bool
    {
        if (!self::ensureOverridesTable($conn)) {
            return false;
        }

        $allowed = array_flip(self::defaultKeys());
        $deleteStmt = $conn->prepare("DELETE FROM email_template_overrides WHERE institution_id = ? AND template_key = ?");
        $stmt = $conn->prepare("INSERT INTO email_template_overrides
            (institution_id, template_key, subject, intro, note, button_text, button_url, updated_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                subject = VALUES(subject),
                intro = VALUES(intro),
                note = VALUES(note),
                button_text = VALUES(button_text),
                button_url = VALUES(button_url),
                updated_by = VALUES(updated_by)");
        if (!$stmt || !$deleteStmt) {
            return false;
        }

        foreach ($templates as $key => $row) {
            if (!isset($allowed[$key]) || !is_array($row)) {
                continue;
            }

            $subject = trim((string)($row['subject'] ?? ''));
            $intro = trim((string)($row['intro'] ?? ''));
            $note = trim((string)($row['note'] ?? ''));
            $buttonText = trim((string)($row['button_text'] ?? ''));
            $buttonUrl = trim((string)($row['button_url'] ?? ''));
            if ($subject === '' || $intro === '') {
                continue;
            }

            $default = self::loadDefault($key);
            $defaultSubject = trim((string)($default['subject'] ?? $key));
            $defaultIntro = trim(strip_tags((string)($default['intro'] ?? '')));
            $defaultNote = trim(strip_tags((string)($default['note'] ?? '')));
            $defaultButtonText = trim((string)($default['button_text'] ?? ''));
            $defaultButtonUrl = trim((string)($default['button_url'] ?? ''));
            if (
                $subject === $defaultSubject
                && $intro === $defaultIntro
                && $note === $defaultNote
                && $buttonText === $defaultButtonText
                && $buttonUrl === $defaultButtonUrl
            ) {
                $deleteStmt->bind_param('is', $institutionId, $key);
                if (!$deleteStmt->execute()) {
                    $deleteStmt->close();
                    $stmt->close();
                    return false;
                }
                continue;
            }

            $stmt->bind_param('isssssss', $institutionId, $key, $subject, $intro, $note, $buttonText, $buttonUrl, $updatedBy);
            if (!$stmt->execute()) {
                $deleteStmt->close();
                $stmt->close();
                return false;
            }
        }

        $deleteStmt->close();
        $stmt->close();
        return true;
    }

    public static function resetOverride(mysqli $conn, int $institutionId, string $templateKey): bool
    {
        if (!in_array($templateKey, self::defaultKeys(), true) || !self::ensureOverridesTable($conn)) {
            return false;
        }

        $stmt = $conn->prepare("DELETE FROM email_template_overrides WHERE institution_id = ? AND template_key = ?");
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('is', $institutionId, $templateKey);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public static function render(string $templateKey, array $data): array
    {
        $template = self::loadDefault($templateKey);
        $template = self::applyOverride($templateKey, $template, $data);

        $subject = self::subject((string)($template['subject'] ?? ''), $data);
        $intro = !empty($template['intro_html'])
            ? self::fillTrustedHtml((string)($template['intro'] ?? ''), $data)
            : self::fill((string)($template['intro'] ?? ''), $data);

        $html = self::layout([
            'institution_name' => (string)($data['institution_name'] ?? 'ScholarAIMS'),
            'eyebrow' => self::fill((string)($template['eyebrow'] ?? '{{institution_name}}'), $data),
            'title' => self::fill((string)($template['title'] ?? $subject), $data),
            'intro' => $intro,
            'rows' => self::rows($template['rows'] ?? [], $data),
            'button_url' => self::fill((string)($template['button_url'] ?? ''), $data),
            'button_text' => self::fill((string)($template['button_text'] ?? ''), $data),
            'note' => self::fill((string)($template['note'] ?? ''), $data),
        ]);

        return ['subject' => $subject, 'html' => $html];
    }

    private static function applyOverride(string $templateKey, array $template, array $data): array
    {
        global $conn;

        $institutionId = (int)($data['institution_id'] ?? 0);
        if ($institutionId <= 0 && session_status() !== PHP_SESSION_NONE && !empty($_SESSION['institution_id'])) {
            $institutionId = (int)$_SESSION['institution_id'];
        }

        if (!$institutionId || !($conn instanceof mysqli) || $conn->connect_error) {
            return $template;
        }

        $stmt = $conn->prepare("SELECT subject, intro, note, button_text, button_url FROM email_template_overrides WHERE institution_id = ? AND template_key = ? LIMIT 1");
        if (!$stmt) {
            return $template;
        }

        $stmt->bind_param('is', $institutionId, $templateKey);
        $stmt->execute();
        $override = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$override) {
            return $template;
        }

        foreach (['subject', 'intro'] as $field) {
            if (isset($override[$field]) && trim((string)$override[$field]) !== '') {
                $template[$field] = (string)$override[$field];
            }
        }
        if (array_key_exists('note', $override)) {
            $template['note'] = (string)$override['note'];
        }
        foreach (['button_text', 'button_url'] as $field) {
            if (array_key_exists($field, $override)) {
                $template[$field] = (string)$override[$field];
            }
        }
        unset($template['intro_html']);

        return $template;
    }

    public static function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    public static function fill(string $text, array $data): string
    {
        return preg_replace_callback('/{{\s*([a-zA-Z0-9_]+)\s*}}/', function ($match) use ($data) {
            return self::e($data[$match[1]] ?? '');
        }, $text);
    }

    public static function subject(string $text, array $data): string
    {
        $subject = preg_replace_callback('/{{\s*([a-zA-Z0-9_]+)\s*}}/', function ($match) use ($data) {
            return (string)($data[$match[1]] ?? '');
        }, $text);
        return trim(str_replace(["\r", "\n"], ' ', (string)$subject));
    }

    private static function fillTrustedHtml(string $text, array $data): string
    {
        return preg_replace_callback('/{{\s*([a-zA-Z0-9_]+)\s*}}/', function ($match) use ($data) {
            return (string)($data[$match[1]] ?? '');
        }, $text);
    }

    private static function rows(array $rows, array $data): string
    {
        $html = '';
        foreach ($rows as $label => $value) {
            $html .= '<tr>'
                . '<td style="padding:9px 0;color:#6b7280;font-size:13px;vertical-align:top;">' . self::e($label) . '</td>'
                . '<td style="padding:9px 0;color:#111827;font-size:13px;font-weight:600;text-align:right;vertical-align:top;">' . self::fill((string)$value, $data) . '</td>'
                . '</tr>';
        }
        return $html;
    }

    private static function layout(array $data): string
    {
        $rows = $data['rows'] !== ''
            ? '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;background:#f9fafb;border:1px solid #edf0f3;border-radius:10px;margin:0 0 22px;"><tr><td style="padding:8px 16px;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;">' . $data['rows'] . '</table></td></tr></table>'
            : '';

        $button = ($data['button_url'] !== '' && $data['button_text'] !== '')
            ? '<p style="margin:0 0 22px;"><a href="' . self::e($data['button_url']) . '" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:11px 18px;border-radius:8px;">' . self::e($data['button_text']) . '</a></p>'
            : '';

        $note = $data['note'] !== ''
            ? '<p style="margin:0;font-size:13px;line-height:1.55;color:#6b7280;">' . $data['note'] . '</p>'
            : '';

        return '<!doctype html><html><body style="margin:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#111827;">'
            . '<div style="max-width:600px;margin:0 auto;padding:28px 16px;">'
            . '<div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;">'
            . '<div style="height:4px;background:#2563eb;"></div>'
            . '<div style="padding:28px;">'
            . '<p style="margin:0 0 8px;color:#6b7280;font-size:13px;">' . self::e($data['eyebrow']) . '</p>'
            . '<h1 style="margin:0 0 14px;font-size:21px;line-height:1.3;color:#111827;">' . self::e($data['title']) . '</h1>'
            . '<p style="margin:0 0 22px;font-size:15px;line-height:1.6;color:#374151;">' . $data['intro'] . '</p>'
            . $rows . $button . $note
            . '</div></div>'
            . '<p style="margin:14px 4px 0;text-align:center;font-size:12px;color:#9ca3af;">Sent by ' . self::e($data['institution_name']) . ' via ScholarAIMS.</p>'
            . '</div></body></html>';
    }
}
