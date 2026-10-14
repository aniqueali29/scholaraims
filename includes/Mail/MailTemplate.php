<?php

class MailTemplate
{
    public static function loadDefault(string $templateKey): ?array
    {
        $templatePath = __DIR__ . '/templates/' . basename($templateKey) . '.php';
        if (!is_file($templatePath)) {
            return null;
        }

        $template = require $templatePath;
        return is_array($template) ? $template : null;
    }

    public static function overrides(mysqli $conn, int $institutionId): array
    {
        if ($institutionId <= 0) {
            return [];
        }

        $overrides = [];
        $stmt = $conn->prepare("SELECT template_key, subject, intro, note, button_text, button_url FROM email_template_overrides WHERE institution_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $overrides[$row['template_key']] = $row;
                }
            }
            $stmt->close();
        }
        return $overrides;
    }

    public static function render(string $templateKey, array $data, ?array $override = null): array
    {
        $template = self::loadDefault($templateKey);
        if (!$template) {
            throw new InvalidArgumentException("Mail template not found: {$templateKey}");
        }

        if (is_array($override)) {
            foreach (['subject', 'intro', 'note', 'button_text', 'button_url'] as $field) {
                if (isset($override[$field]) && $override[$field] !== '') {
                    $template[$field] = in_array($field, ['intro', 'note'], true)
                        ? self::e($override[$field])
                        : $override[$field];
                    if ($field === 'intro') {
                        $template['intro_html'] = false;
                    }
                }
            }
        }

        $subject = self::subject((string)($template['subject'] ?? ''), $data);
        $introIsTrustedHtml = !empty($template['intro_html']);
        $intro = $introIsTrustedHtml
            ? self::fillTrustedHtml((string)($template['intro'] ?? ''), $data)
            : self::fill((string)($template['intro'] ?? ''), $data);
        if (!$introIsTrustedHtml && !empty($template['intro_multiline'])) {
            $intro = nl2br($intro);
        }

        $html = self::layout([
            'institution_name' => (string)($data['institution_name'] ?? 'ScholarAIMS'),
            'eyebrow' => self::fillRaw((string)($template['eyebrow'] ?? '{{institution_name}}'), $data),
            'title' => self::fillRaw((string)($template['title'] ?? $subject), $data),
            'intro' => $intro,
            'rows' => self::rows($template['rows'] ?? [], $data),
            'button_url' => self::buttonUrl(self::fillRaw((string)($template['button_url'] ?? ''), $data)),
            'button_text' => self::fillRaw((string)($template['button_text'] ?? ''), $data),
            'note' => self::fill((string)($template['note'] ?? ''), $data),
        ]);

        return ['subject' => $subject, 'html' => $html];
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

    private static function fillRaw(string $text, array $data): string
    {
        return (string)preg_replace_callback('/{{\s*([a-zA-Z0-9_]+)\s*}}/', static function ($match) use ($data) {
            return (string)($data[$match[1]] ?? '');
        }, $text);
    }

    private static function buttonUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $url)) {
            throw new InvalidArgumentException('Mail template button URL contains control characters.');
        }
        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            throw new InvalidArgumentException('Mail template button URL must be an absolute HTTP or HTTPS URL.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Mail template button URL must not contain credentials.');
        }
        return $url;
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
