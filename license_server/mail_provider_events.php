<?php
if (!defined('LICENSE_MAIL_NO_BOOTSTRAP')) {
    require_once __DIR__ . '/config.php';
}
require_once __DIR__ . '/mail_policy.php';

final class LicenseMailProviderEvents
{
    public static function authenticateBearer(?string $header): bool
    {
        return license_mail_authenticate_bearer(license_server_env_value('BREVO_WEBHOOK_TOKEN'), $header);
    }

    public static function ingestBrevo(mysqli $conn, array $payload, string $rawBody): array
    {
        $custom = (string)($payload['X-Mailin-custom'] ?? $payload['x-mailin-custom'] ?? '');
        $messageId = license_mail_message_id_from_custom($custom);
        if ($messageId === null) {
            return ['status' => 'invalid'];
        }
        $recipient = strtolower(trim((string)($payload['email'] ?? '')));
        $eventType = strtolower(trim((string)($payload['event'] ?? '')));
        $providerEventId = substr((string)($payload['id'] ?? ''), 0, 100);
        if ($providerEventId === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL) || $eventType === '') {
            return ['status' => 'invalid'];
        }

        $stmt = $conn->prepare('SELECT id, recipient, status FROM license_email_outbox WHERE message_id = ? LIMIT 1');
        $stmt->bind_param('s', $messageId);
        $stmt->execute();
        $message = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$message || !hash_equals(strtolower((string)$message['recipient']), $recipient)) {
            return ['status' => 'invalid'];
        }

        $state = self::stateFor($eventType);
        $providerMessageId = substr((string)($payload['message-id'] ?? ''), 0, 255);
        $payloadHash = hash('sha256', $rawBody);
        $timestamp = (int)($payload['ts_event'] ?? $payload['ts'] ?? time());
        $occurredAt = date('Y-m-d H:i:s', max(1, $timestamp));

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare(
                "INSERT IGNORE INTO license_email_provider_events
                    (provider, provider_event_id, message_id, event_type, recipient,
                     provider_message_id, payload_hash, occurred_at)
                 VALUES ('brevo', ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param('sssssss', $providerEventId, $messageId, $eventType, $recipient, $providerMessageId, $payloadHash, $occurredAt);
            $stmt->execute();
            $inserted = $stmt->affected_rows === 1;
            $stmt->close();
            if (!$inserted) {
                $conn->rollback();
                return ['status' => 'duplicate'];
            }

            if ($state !== null) {
                if (license_mail_should_apply_state((string)$message['status'], $state)) {
                    $stmt = $conn->prepare(
                        "UPDATE license_email_outbox
                         SET status = ?, provider_message_id = COALESCE(NULLIF(?, ''), provider_message_id),
                             delivered_at = IF(? = 'delivered', ?, delivered_at),
                             bounced_at = IF(? IN ('bounced', 'blocked', 'complained'), ?, bounced_at)
                         WHERE id = ?"
                    );
                    $messageRowId = (int)$message['id'];
                    $stmt->bind_param('ssssssi', $state, $providerMessageId, $state, $occurredAt, $state, $occurredAt, $messageRowId);
                    $stmt->execute();
                    $stmt->close();
                }
            }
            $conn->commit();
            return ['status' => 'recorded', 'message_id' => $messageId];
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    private static function stateFor(string $eventType): ?string
    {
        return match ($eventType) {
            'request', 'sent' => 'provider_accepted',
            'delivered' => 'delivered',
            'deferred', 'soft_bounce' => 'deferred',
            'hard_bounce', 'bounce', 'invalid_email' => 'bounced',
            'blocked' => 'blocked',
            'spam', 'complaint' => 'complained',
            default => null,
        };
    }
}
