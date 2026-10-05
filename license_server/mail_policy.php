<?php

function license_mail_uuid_v4(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function license_mail_mask_recipient(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    if ($domain === '') {
        return '[invalid]';
    }
    return substr($local, 0, 1) . '***@' . $domain;
}

function license_mail_safe_error(string $message): string
{
    $message = preg_replace('/\b(xkeysib-[A-Za-z0-9_-]+)\b/i', '[redacted-api-key]', $message) ?? '';
    $message = preg_replace('/\b(ACT-[A-F0-9-]+)\b/i', '[redacted-activation-secret]', $message) ?? '';
    return substr(trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message) ?? ''), 0, 500);
}

function license_mail_authenticate_bearer(string $expected, ?string $header): bool
{
    if (strlen($expected) < 32 || preg_match('/[\s\x00-\x1F\x7F]/', $expected)) {
        return false;
    }
    if (!is_string($header) || !preg_match('/^Bearer ([^\s]+)$/', $header, $match)) {
        return false;
    }
    return hash_equals($expected, $match[1]);
}

function license_mail_message_id_from_custom(string $custom): ?string
{
    if (!preg_match('/(?:^|\|)license_message_id:([0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})(?:\||$)/i', $custom, $match)) {
        return null;
    }
    return strtolower($match[1]);
}

function license_mail_should_apply_state(string $current, string $new): bool
{
    if ($new === 'provider_accepted') {
        return !in_array($current, ['delivered', 'bounced', 'blocked', 'complained'], true);
    }
    if ($new === 'deferred') {
        return !in_array($current, ['delivered', 'bounced', 'blocked', 'complained'], true);
    }
    if ($new === 'delivered') {
        return !in_array($current, ['bounced', 'blocked', 'complained'], true);
    }
    return in_array($new, ['bounced', 'blocked', 'complained'], true);
}

function license_mail_due_threshold(int $daysRemaining, array $thresholds = [30, 14, 3]): ?int
{
    if ($daysRemaining < 0) {
        return null;
    }
    sort($thresholds, SORT_NUMERIC);
    foreach ($thresholds as $threshold) {
        if ($daysRemaining <= $threshold) {
            return (int)$threshold;
        }
    }
    return null;
}

function license_mail_encrypt_payload(array $payload, string $secret): string
{
    $iv = random_bytes(12);
    $tag = '';
    $plaintext = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', hash('sha256', $secret, true), OPENSSL_RAW_DATA, $iv, $tag);
    if ($ciphertext === false) {
        throw new RuntimeException('Unable to protect license email payload.');
    }
    return 'LMAIL1.' . base64_encode($iv . $tag . $ciphertext);
}

function license_mail_decrypt_payload(string $encrypted, string $secret): array
{
    if (!str_starts_with($encrypted, 'LMAIL1.')) {
        return [];
    }
    $raw = base64_decode(substr($encrypted, 7), true);
    if ($raw === false || strlen($raw) < 29) {
        return [];
    }
    $plaintext = openssl_decrypt(
        substr($raw, 28),
        'aes-256-gcm',
        hash('sha256', $secret, true),
        OPENSSL_RAW_DATA,
        substr($raw, 0, 12),
        substr($raw, 12, 16)
    );
    if (!is_string($plaintext)) {
        return [];
    }
    try {
        $payload = json_decode($plaintext, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        return [];
    }
    return is_array($payload) ? $payload : [];
}
