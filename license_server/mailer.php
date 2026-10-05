<?php
if (!defined('LICENSE_MAIL_NO_BOOTSTRAP')) {
    require_once __DIR__ . '/config.php';
}
require_once __DIR__ . '/mail_policy.php';

final class LicenseBrevoTransport
{
    public static function send(string $messageId, string $recipient, string $subject, array $content): array
    {
        if (strtolower(license_server_env_value('LICENSE_MAIL_ENABLED', 'false')) !== 'true') {
            return ['status' => 'dead_letter', 'error' => 'License email delivery is disabled.'];
        }

        $apiKey = license_server_env_value('BREVO_API_KEY');
        $from = license_server_env_value('BREVO_FROM_EMAIL', APP_MAIL_FROM);
        $fromName = license_server_env_value('BREVO_FROM_NAME', APP_NAME);
        if ($apiKey === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)
            || preg_match('/[\r\n]/', $from . $fromName . $subject)) {
            return ['status' => 'dead_letter', 'error' => 'License email provider configuration is invalid.'];
        }
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL) || $subject === '' || strlen($subject) > 255) {
            return ['status' => 'dead_letter', 'error' => 'License email recipient or subject is invalid.'];
        }

        $html = (string)($content['html'] ?? '');
        if ($html === '' || strlen($html) > 1048576) {
            return ['status' => 'dead_letter', 'error' => 'License email content is invalid.'];
        }
        $payload = json_encode([
            'sender' => ['email' => $from, 'name' => $fromName],
            'to' => [['email' => $recipient]],
            'subject' => $subject,
            'htmlContent' => $html,
            'replyTo' => ['email' => APP_MAIL_SUPPORT],
            'headers' => ['X-Mailin-custom' => 'license_message_id:' . $messageId],
            'tags' => ['license-server'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $curl = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'accept: application/json',
                'content-type: application/json',
                'api-key: ' . $apiKey,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($curl);
        $errorNumber = curl_errno($curl);
        $error = curl_error($curl);
        $httpCode = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        if ($errorNumber !== 0) {
            $safeError = license_mail_safe_error($error ?: 'Provider connection failed.');
            $retryable = in_array($errorNumber, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT], true);
            return ['status' => $retryable ? 'failed' : 'uncertain', 'error' => $safeError];
        }

        $decoded = is_string($body) ? json_decode($body, true) : null;
        if ($httpCode === 201 && is_array($decoded) && !empty($decoded['messageId'])) {
            return ['status' => 'provider_accepted', 'provider_message_id' => substr((string)$decoded['messageId'], 0, 255)];
        }

        $providerError = is_array($decoded) ? (string)($decoded['message'] ?? '') : '';
        $safeError = license_mail_safe_error($providerError !== '' ? $providerError : "Provider returned HTTP {$httpCode}.");
        return [
            'status' => $httpCode === 429 ? 'failed' : ($httpCode >= 500 ? 'uncertain' : 'dead_letter'),
            'error' => $safeError,
        ];
    }
}

final class LicenseMailService
{
    private const MAX_ATTEMPTS = 3;

    public static function latestState(mysqli $conn, string $licenseType, int $licenseId, bool $activationOnly = false): ?string
    {
        if (!in_array($licenseType, ['portal', 'addon'], true) || $licenseId < 1) {
            return null;
        }

        $messageFilter = $activationOnly
            ? " AND message_type IN ('license_issued', 'license_reissued')"
            : '';
        $stmt = $conn->prepare(
            "SELECT status FROM license_email_outbox
             WHERE license_type = ? AND license_id = ?{$messageFilter}
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->bind_param('si', $licenseType, $licenseId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (string)$row['status'] : null;
    }

    public static function blocksSecretReissue(?string $state): bool
    {
        return in_array($state, ['pending', 'processing', 'provider_accepted', 'deferred', 'uncertain'], true);
    }

    public static function applyRetention(mysqli $conn): array
    {
        $conn->query("DELETE FROM license_email_provider_events WHERE created_at < DATE_SUB(NOW(), INTERVAL 365 DAY)");
        $eventsDeleted = $conn->affected_rows;
        $conn->query(
            "DELETE FROM license_email_outbox
             WHERE status IN ('delivered', 'bounced', 'blocked', 'complained', 'dead_letter')
               AND updated_at < DATE_SUB(NOW(), INTERVAL 365 DAY)"
        );
        return ['events_deleted' => $eventsDeleted, 'messages_deleted' => $conn->affected_rows];
    }

    public static function stage(
        mysqli $conn,
        string $messageType,
        string $licenseType,
        int $licenseId,
        string $recipient,
        string $subject,
        string $html,
        string $idempotencyKey,
        ?int $reminderDays = null,
        ?string $expiryDate = null
    ): array {
        if (!in_array($messageType, ['license_issued', 'license_reissued', 'expiry_reminder'], true)
            || !in_array($licenseType, ['portal', 'addon'], true)
            || $licenseId < 1 || !filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || $subject === '' || strlen($subject) > 255 || $html === '' || strlen($html) > 1048576
            || $idempotencyKey === '' || strlen($idempotencyKey) > 191) {
            throw new InvalidArgumentException('Invalid license email request.');
        }

        $messageId = license_mail_uuid_v4();
        $ciphertext = license_mail_encrypt_payload(['html' => $html], L_SECRET_KEY);
        $stmt = $conn->prepare(
            'INSERT IGNORE INTO license_email_outbox
                (message_id, message_type, license_type, license_id, reminder_days, expiry_date,
                 recipient, subject, payload_ciphertext, idempotency_key, status, scheduled_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\', NOW())'
        );
        $stmt->bind_param(
            'sssiisssss',
            $messageId,
            $messageType,
            $licenseType,
            $licenseId,
            $reminderDays,
            $expiryDate,
            $recipient,
            $subject,
            $ciphertext,
            $idempotencyKey
        );
        $stmt->execute();
        $inserted = $stmt->affected_rows === 1;
        $stmt->close();

        if (!$inserted) {
            $stmt = $conn->prepare('SELECT message_id, status FROM license_email_outbox WHERE idempotency_key = ? LIMIT 1');
            $stmt->bind_param('s', $idempotencyKey);
            $stmt->execute();
            $existing = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$existing) {
                throw new RuntimeException('License email outbox rejected the request.');
            }
            return ['accepted' => true, 'duplicate' => true, 'message_id' => $existing['message_id'], 'status' => $existing['status']];
        }

        return ['accepted' => true, 'duplicate' => false, 'message_id' => $messageId, 'status' => 'pending'];
    }

    public static function processPending(mysqli $conn, int $limit = 25, ?callable $transport = null): array
    {
        $limit = max(1, min($limit, 100));
        $conn->query(
            "UPDATE license_email_outbox
             SET status = IF(delivery_started_at IS NULL, 'failed', 'uncertain'),
                 payload_ciphertext = IF(delivery_started_at IS NULL, payload_ciphertext, '[redacted]'),
                 scheduled_at = IF(delivery_started_at IS NULL, NOW(), scheduled_at),
                 claim_token = NULL, lease_expires_at = NULL,
                 last_error = IF(delivery_started_at IS NULL,
                    'Worker lease expired before provider submission.',
                    'Worker lease expired after delivery may have started.')
             WHERE status = 'processing' AND lease_expires_at < NOW()"
        );

        $summary = ['processed' => 0, 'provider_accepted' => 0, 'failed' => 0, 'dead_letter' => 0, 'uncertain' => 0];
        for ($i = 0; $i < $limit; $i++) {
            $row = self::claimNext($conn);
            if (!$row) {
                break;
            }
            $summary['processed']++;
            $payload = license_mail_decrypt_payload((string)$row['payload_ciphertext'], L_SECRET_KEY);
            if (!$payload) {
                $result = ['status' => 'dead_letter', 'error' => 'Protected email payload is unavailable.'];
            } elseif (!self::markDeliveryStarted($conn, $row)) {
                $result = ['status' => 'uncertain', 'error' => 'Delivery claim was lost before provider submission.'];
            } else {
                try {
                    $result = $transport
                        ? $transport($row['message_id'], $row['recipient'], $row['subject'], $payload)
                        : LicenseBrevoTransport::send($row['message_id'], $row['recipient'], $row['subject'], $payload);
                } catch (Throwable $e) {
                    $result = ['status' => 'uncertain', 'error' => license_mail_safe_error($e->getMessage())];
                }
            }
            $state = self::finish($conn, $row, $result);
            $summary[$state] = ($summary[$state] ?? 0) + 1;
        }
        return $summary;
    }

    private static function claimNext(mysqli $conn): ?array
    {
        $candidate = $conn->query(
            "SELECT id FROM license_email_outbox
             WHERE status IN ('pending', 'failed') AND scheduled_at <= NOW()
               AND attempts < " . self::MAX_ATTEMPTS . "
             ORDER BY scheduled_at ASC, id ASC LIMIT 1"
        )->fetch_assoc();
        if (!$candidate) {
            return null;
        }

        $id = (int)$candidate['id'];
        $claimToken = bin2hex(random_bytes(32));
        $stmt = $conn->prepare(
            "UPDATE license_email_outbox
             SET status = 'processing', attempts = attempts + 1, claim_token = ?,
                 lease_expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE), last_error = NULL
             WHERE id = ? AND status IN ('pending', 'failed') AND scheduled_at <= NOW()"
        );
        $stmt->bind_param('si', $claimToken, $id);
        $stmt->execute();
        $claimed = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$claimed) {
            return null;
        }

        $stmt = $conn->prepare('SELECT * FROM license_email_outbox WHERE id = ? AND claim_token = ? LIMIT 1');
        $stmt->bind_param('is', $id, $claimToken);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    private static function markDeliveryStarted(mysqli $conn, array $row): bool
    {
        $stmt = $conn->prepare(
            "UPDATE license_email_outbox SET delivery_started_at = NOW()
             WHERE id = ? AND status = 'processing' AND claim_token = ? AND delivery_started_at IS NULL"
        );
        $id = (int)$row['id'];
        $claimToken = (string)$row['claim_token'];
        $stmt->bind_param('is', $id, $claimToken);
        $stmt->execute();
        $updated = $stmt->affected_rows === 1;
        $stmt->close();
        return $updated;
    }

    private static function finish(mysqli $conn, array $row, array $result): string
    {
        $state = (string)($result['status'] ?? 'uncertain');
        $attempts = (int)$row['attempts'];
        if ($state === 'failed' && $attempts >= self::MAX_ATTEMPTS) {
            $state = 'dead_letter';
        }
        if (!in_array($state, ['provider_accepted', 'failed', 'dead_letter', 'uncertain'], true)) {
            $state = 'uncertain';
        }
        $providerId = isset($result['provider_message_id']) ? substr((string)$result['provider_message_id'], 0, 255) : null;
        $safeError = isset($result['error']) ? license_mail_safe_error((string)$result['error']) : null;
        $redact = in_array($state, ['provider_accepted', 'dead_letter', 'uncertain'], true) ? 1 : 0;
        $delayMinutes = min(60, 2 ** max(1, $attempts));

        $stmt = $conn->prepare(
            "UPDATE license_email_outbox
             SET status = ?, provider_message_id = ?, last_error = ?,
                 payload_ciphertext = IF(?, '[redacted]', payload_ciphertext),
                 accepted_at = IF(? = 'provider_accepted', NOW(), accepted_at),
                 scheduled_at = IF(? = 'failed', DATE_ADD(NOW(), INTERVAL ? MINUTE), scheduled_at),
                 delivery_started_at = IF(? = 'failed', NULL, delivery_started_at),
                 claim_token = NULL, lease_expires_at = NULL
             WHERE id = ? AND status = 'processing' AND claim_token = ?"
        );
        $rowId = (int)$row['id'];
        $claimToken = (string)$row['claim_token'];
        $stmt->bind_param('sssissisis', $state, $providerId, $safeError, $redact, $state, $state, $delayMinutes, $state, $rowId, $claimToken);
        $stmt->execute();
        $updated = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$updated) {
            return 'uncertain';
        }

        if ($state === 'provider_accepted' && $row['message_type'] === 'expiry_reminder') {
            $stmt = $conn->prepare(
                'INSERT IGNORE INTO license_reminders (license_type, license_id, reminder_days, expiry_date, sent_at)
                 VALUES (?, ?, ?, ?, NOW())'
            );
            $licenseId = (int)$row['license_id'];
            $reminderDays = (int)$row['reminder_days'];
            $stmt->bind_param('siis', $row['license_type'], $licenseId, $reminderDays, $row['expiry_date']);
            $stmt->execute();
            $stmt->close();
        }

        log_admin_activity(
            $conn,
            'license_email_' . $state,
            'Outbox id ' . $rowId . ' for ' . $row['license_type'] . ' license id ' . (int)$row['license_id']
        );
        return $state;
    }
}
