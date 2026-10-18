<?php

require_once __DIR__ . '/MailLogger.php';
require_once __DIR__ . '/MailQueue.php';
require_once __DIR__ . '/MailSuppression.php';

class MailProviderEventService
{
    private const HEALTH_KEY = 'BREVO_WEBHOOK_HEALTH';

    public static function requestAuthorization(array $server, ?array $headers = null): string
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            $value = trim((string)($server[$key] ?? ''));
            if ($value !== '') return $value;
        }
        $customToken = trim((string)($server['HTTP_X_SCHOLARAIMS_WEBHOOK_TOKEN'] ?? ''));
        if ($customToken !== '') return 'Bearer ' . $customToken;
        if ($headers === null && function_exists('getallheaders')) {
            $headers = getallheaders();
        }
        foreach (is_array($headers) ? $headers : [] as $name => $value) {
            if (strcasecmp((string)$name, 'Authorization') === 0) {
                return trim((string)$value);
            }
            if (strcasecmp((string)$name, 'X-ScholarAIMS-Webhook-Token') === 0) {
                return 'Bearer ' . trim((string)$value);
            }
        }
        return '';
    }

    public static function authenticateBearer(string $authorization, string $configuredToken): bool
    {
        if (strlen($configuredToken) < 32
            || preg_match('/[\x00-\x20\x7f]/', $configuredToken)
            || !preg_match('/^Bearer\s+([^\s]+)$/i', trim($authorization), $matches)) {
            return false;
        }
        return hash_equals($configuredToken, trim($matches[1]));
    }

    public static function recordHealth(mysqli $conn, string $status): void
    {
        $allowed = ['authenticated', 'invalid_payload', 'invalid', 'unknown_message', 'storage_error', 'duplicate', 'recorded'];
        if (!in_array($status, $allowed, true)) return;
        $value = json_encode([
            'status' => $status,
            'received_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        ], JSON_UNESCAPED_SLASHES);
        if (!is_string($value)) return;
        $key = self::HEALTH_KEY;
        $stmt = $conn->prepare(
            'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        if (!$stmt) return;
        $stmt->bind_param('ss', $key, $value);
        $stmt->execute();
        $stmt->close();
    }

    public static function health(mysqli $conn): array
    {
        $key = self::HEALTH_KEY;
        $stmt = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
        if (!$stmt) return [];
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $health = json_decode((string)($row['setting_value'] ?? ''), true);
        return is_array($health) ? $health : [];
    }

    public static function ingestBrevo(mysqli $conn, array $payload, string $rawPayload): array
    {
        $webhookId = trim((string)($payload['id'] ?? ''));
        $eventType = strtolower(trim((string)($payload['event'] ?? '')));
        $recipient = strtolower(trim((string)($payload['email'] ?? '')));
        $subject = trim((string)self::payloadValue($payload, 'subject'));
        $customHeader = (string)self::payloadValue($payload, 'X-Mailin-custom');
        $eventTimestamp = self::eventTimestamp($payload);
        $providerMessageId = self::providerMessageId((string)self::payloadValue($payload, 'message-id'));
        $messageId = self::applicationMessageId($customHeader, $providerMessageId);
        $allowed = ['request', 'sent', 'delivered', 'hard_bounce', 'soft_bounce', 'blocked', 'spam', 'invalid_email', 'deferred', 'error', 'unsubscribed', 'opened', 'unique_opened', 'click'];

        if ($webhookId === '' || strlen($webhookId) > 100 || (!$messageId && $providerMessageId === '')
            || !in_array($eventType, $allowed, true)
            || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'status' => 'invalid'];
        }

        if ($messageId) {
            $owner = self::resolveOwner($conn, $messageId, $recipient);
        } else {
            $owner = self::resolveProviderOwner($conn, $providerMessageId, $recipient);
            if ($owner === null && $customHeader === '') {
                $owner = self::resolveTemporalOwner($conn, $recipient, $subject, $eventTimestamp);
            }
        }
        if (!$owner) {
            return ['success' => false, 'status' => 'unknown_message'];
        }
        $messageId = (string)$owner['message_id'];

        $occurredAt = gmdate('Y-m-d H:i:s', $eventTimestamp);
        $reason = MailLogger::safeErrorMessage($payload['reason'] ?? $payload['description'] ?? null);
        $payloadHash = hash('sha256', $rawPayload);
        $eventId = self::providerEventId($webhookId, $messageId, $eventType, $recipient, $payload);
        $stmt = $conn->prepare(
            "INSERT IGNORE INTO email_provider_events
                (provider, provider_event_id, message_id, institution_id, event_type, recipient, reason, payload_hash, occurred_at)
             VALUES ('brevo', ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) return ['success' => false, 'status' => 'storage_error'];
        $institutionId = (int)$owner['institution_id'];
        $stmt->bind_param('ssisssss', $eventId, $messageId, $institutionId, $eventType, $recipient, $reason, $payloadHash, $occurredAt);
        $stmt->execute();
        $inserted = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$inserted) {
            return ['success' => true, 'status' => 'duplicate'];
        }

        self::applyLifecycle(
            $conn,
            $messageId,
            $institutionId,
            $eventType,
            $occurredAt,
            $reason,
            $providerMessageId
        );
        if (in_array($eventType, ['hard_bounce', 'blocked', 'spam', 'invalid_email', 'unsubscribed'], true)) {
            MailSuppression::record(
                $conn,
                $institutionId,
                $recipient,
                $eventType,
                'brevo_webhook',
                $eventType === 'unsubscribed',
                $reason
            );
        }
        if (in_array($eventType, ['hard_bounce', 'blocked', 'invalid_email', 'error'], true)) {
            $business = $conn->prepare(
                "SELECT institution_id, business_type, business_id, status
                 FROM email_queue WHERE message_id = ? AND institution_id = ? LIMIT 1"
            );
            if ($business) {
                $business->bind_param('si', $messageId, $institutionId);
                $business->execute();
                $row = $business->get_result()->fetch_assoc();
                $business->close();
                if ($row && in_array((string)$row['status'], ['bounced', 'failed'], true)) {
                    MailQueue::recordBusinessFailure($conn, $row);
                }
            }
        }
        return ['success' => true, 'status' => 'recorded', 'message_id' => $messageId];
    }

    private static function providerEventId(string $webhookId, string $messageId, string $eventType, string $recipient, array $payload): string
    {
        return hash('sha256', implode("\0", [
            $webhookId,
            $messageId,
            $eventType,
            $recipient,
            (string)($payload['ts_epoch'] ?? $payload['ts_event'] ?? $payload['ts'] ?? ''),
            self::providerMessageId(self::payloadValue($payload, 'message-id')),
            (string)($payload['link'] ?? ''),
        ]));
    }

    private static function applicationMessageId(string $customHeader, string $providerMessageId): ?string
    {
        if (strlen($customHeader) <= 512
            && preg_match('/(?:^|\|)scholaraims_message_id:([a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})(?:\||$)/i', $customHeader, $matches)) {
            return strtolower($matches[1]);
        }
        return preg_match('/<?([a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})@/i', $providerMessageId, $matches)
            ? strtolower($matches[1])
            : null;
    }

    private static function payloadValue(array $payload, string $expectedKey): string
    {
        foreach ($payload as $key => $value) {
            if (strcasecmp((string)$key, $expectedKey) === 0 && is_scalar($value)) {
                return trim((string)$value);
            }
        }
        return '';
    }

    private static function providerMessageId(string $value): string
    {
        return substr(trim(trim($value), '<>'), 0, 255);
    }

    private static function resolveOwner(mysqli $conn, string $messageId, string $recipient): ?array
    {
        $stmt = $conn->prepare(
            "SELECT institution_id FROM email_queue WHERE message_id = ? AND LOWER(recipient) = ?
             UNION ALL
             SELECT institution_id FROM email_logs WHERE message_id = ? AND LOWER(recipient) = ?
             LIMIT 2"
        );
        if (!$stmt) return null;
        $stmt->bind_param('ssss', $messageId, $recipient, $messageId, $recipient);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $owners = array_values(array_unique(array_map(static fn(array $row): int => (int)$row['institution_id'], $rows)));
        return count($owners) === 1 ? ['institution_id' => $owners[0], 'message_id' => $messageId] : null;
    }

    private static function resolveProviderOwner(mysqli $conn, string $providerMessageId, string $recipient): array|false|null
    {
        if ($providerMessageId === '') return null;
        $wrappedProviderMessageId = '<' . $providerMessageId . '>';
        $stmt = $conn->prepare(
            "SELECT message_id, institution_id FROM email_queue
             WHERE provider_message_id IN (?, ?) AND LOWER(recipient) = ?
             UNION
             SELECT message_id, institution_id FROM email_logs
             WHERE provider_message_id IN (?, ?) AND LOWER(recipient) = ?
             LIMIT 2"
        );
        if (!$stmt) return null;
        $stmt->bind_param(
            'ssssss',
            $providerMessageId,
            $wrappedProviderMessageId,
            $recipient,
            $providerMessageId,
            $wrappedProviderMessageId,
            $recipient
        );
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return count($rows) === 1 ? $rows[0] : (count($rows) > 1 ? false : null);
    }

    private static function resolveTemporalOwner(mysqli $conn, string $recipient, string $subject, int $eventTimestamp): ?array
    {
        if ($subject === '' || strlen($subject) > 255) return null;
        $stmt = $conn->prepare(
            "SELECT message_id, institution_id FROM email_queue
             WHERE LOWER(recipient) = ? AND subject = ?
               AND status IN ('processing','provider_accepted','sent','deferred','delivered')
               AND created_at BETWEEN FROM_UNIXTIME(? - 30) AND FROM_UNIXTIME(? + 30)
             UNION
             SELECT message_id, institution_id FROM email_logs
             WHERE LOWER(recipient) = ? AND subject = ?
               AND status IN ('processing','provider_accepted','sent','deferred','delivered')
               AND created_at BETWEEN FROM_UNIXTIME(? - 30) AND FROM_UNIXTIME(? + 30)
             LIMIT 2"
        );
        if (!$stmt) return null;
        $stmt->bind_param(
            'ssiissii',
            $recipient,
            $subject,
            $eventTimestamp,
            $eventTimestamp,
            $recipient,
            $subject,
            $eventTimestamp,
            $eventTimestamp
        );
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return count($rows) === 1 ? $rows[0] : null;
    }

    private static function eventTimestamp(array $payload): int
    {
        $timestamp = (int)($payload['ts_event'] ?? $payload['ts'] ?? 0);
        if ($timestamp <= 0 || $timestamp > time() + 86400) {
            $timestamp = time();
        }
        return $timestamp;
    }

    private static function applyLifecycle(mysqli $conn, string $messageId, int $institutionId, string $eventType, string $occurredAt, ?string $reason, string $providerMessageId): void
    {
        if (in_array($eventType, ['spam', 'unsubscribed'], true)) {
            $complianceStatus = $eventType === 'spam' ? 'complained' : 'unsubscribed';
            foreach (['email_queue', 'email_logs'] as $table) {
                $stmt = $conn->prepare(
                    "UPDATE {$table}
                     SET compliance_status = ?, compliance_at = ?
                     WHERE message_id = ? AND institution_id = ?"
                );
                if ($stmt) {
                    $stmt->bind_param('sssi', $complianceStatus, $occurredAt, $messageId, $institutionId);
                    $stmt->execute();
                    $stmt->close();
                }
            }
            return;
        }

        $status = match ($eventType) {
            'request', 'sent' => 'provider_accepted',
            'delivered' => 'delivered',
            'soft_bounce', 'deferred' => 'deferred',
            'hard_bounce', 'blocked', 'invalid_email', 'error' => 'bounced',
            default => null,
        };
        if ($status === null) return;

        $deliveredAt = $status === 'delivered' ? $occurredAt : null;
        $bouncedAt = $status === 'bounced' ? $occurredAt : null;
        $queue = $conn->prepare(
            "UPDATE email_queue
             SET status = CASE
                    WHEN status = 'bounced' THEN status
                    WHEN status = 'delivered' THEN status
                    WHEN status = 'deferred' AND ? = 'provider_accepted' THEN status
                    ELSE ? END,
                 provider_message_id = COALESCE(NULLIF(?, ''), provider_message_id),
                 tracking_mode = 'webhook',
                 delivered_at = COALESCE(?, delivered_at), bounced_at = COALESCE(?, bounced_at),
                 dead_letter_reason = COALESCE(?, dead_letter_reason), final_confirmation_due_at = NULL
             WHERE message_id = ? AND institution_id = ?"
        );
        if ($queue) {
            $queue->bind_param('sssssssi', $status, $status, $providerMessageId, $deliveredAt, $bouncedAt, $reason, $messageId, $institutionId);
            $queue->execute();
            $queue->close();
        }
        $log = $conn->prepare(
            "UPDATE email_logs
             SET status = CASE
                    WHEN status = 'bounced' THEN status
                    WHEN status = 'delivered' THEN status
                    WHEN status = 'deferred' AND ? = 'provider_accepted' THEN status
                    ELSE ? END,
                 provider_status = CASE
                    WHEN provider_status = 'bounced' THEN provider_status
                    WHEN provider_status = 'delivered' THEN provider_status
                    WHEN provider_status = 'deferred' AND ? = 'provider_accepted' THEN provider_status
                    ELSE ? END,
                 provider_message_id = COALESCE(NULLIF(?, ''), provider_message_id),
                 tracking_mode = 'webhook',
                 delivered_at = COALESCE(?, delivered_at), bounced_at = COALESCE(?, bounced_at)
             WHERE message_id = ? AND institution_id = ?"
        );
        if ($log) {
            $log->bind_param('ssssssssi', $status, $status, $status, $status, $providerMessageId, $deliveredAt, $bouncedAt, $messageId, $institutionId);
            $log->execute();
            $log->close();
        }
    }
}
