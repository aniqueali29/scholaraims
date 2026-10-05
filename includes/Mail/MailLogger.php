<?php

class MailLogger
{
    public static function safeErrorMessage($message): ?string
    {
        if ($message === null || $message === '') {
            return null;
        }

        $safe = (string)$message;
        $safe = preg_replace('/SMTP Error for command \[[^\]]*\]/i', 'SMTP command failed [redacted]', $safe);
        $safe = preg_replace('/\bAUTH\s+(?:LOGIN|PLAIN)\b[^\r\n]*/i', 'SMTP authentication failed [redacted]', $safe);
        $safe = preg_replace('/\b(password|passwd|secret|api[-_ ]?key|token)\s*[:=]\s*[^\s,;]+/i', '$1=[redacted]', $safe);
        $safe = preg_replace('/[\r\n]+/', ' ', (string)$safe);
        return trim(substr((string)$safe, 0, 1000));
    }

    public static function log(?mysqli $conn, array $entry): bool
    {
        if (!$conn || $conn->connect_error) {
            return false;
        }

        $stmt = $conn->prepare(
            "INSERT INTO email_logs
                (message_id, institution_id, recipient, subject, template_key, status, error_message,
                 provider_status, provider_message_id, tracking_mode, sent_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, IF(? IN ('sent', 'provider_accepted'), NOW(), NULL))
             ON DUPLICATE KEY UPDATE
                recipient = VALUES(recipient), subject = VALUES(subject),
                template_key = VALUES(template_key), status = VALUES(status),
                error_message = VALUES(error_message),
                provider_status = COALESCE(VALUES(provider_status), provider_status),
                provider_message_id = COALESCE(VALUES(provider_message_id), provider_message_id),
                tracking_mode = VALUES(tracking_mode),
                sent_at = COALESCE(VALUES(sent_at), sent_at)"
        );
        if (!$stmt) {
            error_log('Email audit insert prepare failed.');
            self::recordFailure($conn);
            return false;
        }

        $institutionId = (int)($entry['institution_id'] ?? 0);
        if ($institutionId <= 0) {
            $stmt->close();
            error_log('Email audit rejected missing institution ownership.');
            self::recordFailure($conn);
            return false;
        }
        $messageId = (string)($entry['message_id'] ?? self::newMessageId());
        $recipient = (string)($entry['recipient'] ?? '');
        $subject = (string)($entry['subject'] ?? '');
        $templateKey = (string)($entry['template_key'] ?? '');
        $status = (string)($entry['status'] ?? 'failed');
        $error = self::safeErrorMessage($entry['error_message'] ?? null);
        $providerStatus = isset($entry['provider_status']) ? (string)$entry['provider_status'] : null;
        $providerMessageId = substr((string)($entry['provider_message_id'] ?? ''), 0, 255) ?: null;
        $trackingMode = (string)($entry['tracking_mode'] ?? 'unknown');
        $stmt->bind_param('sisssssssss', $messageId, $institutionId, $recipient, $subject, $templateKey, $status, $error, $providerStatus, $providerMessageId, $trackingMode, $status);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) {
            error_log('Email audit insert failed.');
            self::recordFailure($conn);
        }
        return $ok;
    }

    public static function transition(?mysqli $conn, string $messageId, int $institutionId, string $status, ?string $error = null, array $transport = []): bool
    {
        if (!$conn || $conn->connect_error || $institutionId <= 0 || $messageId === '') {
            return false;
        }
        $safeError = self::safeErrorMessage($error);
        $providerStatus = isset($transport['provider_status'])
            ? (string)$transport['provider_status']
            : ($status === 'provider_accepted' ? 'provider_accepted' : null);
        $providerMessageId = substr((string)($transport['provider_message_id'] ?? ''), 0, 255) ?: null;
        $trackingMode = isset($transport['tracking_mode']) ? (string)$transport['tracking_mode'] : null;
        $stmt = $conn->prepare(
            "UPDATE email_logs
             SET status = ?, error_message = ?,
                 provider_status = COALESCE(?, provider_status),
                 provider_message_id = COALESCE(?, provider_message_id),
                 tracking_mode = COALESCE(?, tracking_mode),
                 sent_at = IF(? IN ('sent', 'provider_accepted'), NOW(), NULL)
             WHERE message_id = ? AND institution_id = ? AND status = 'processing'"
        );
        if (!$stmt) {
            self::recordFailure($conn);
            return false;
        }
        $stmt->bind_param('sssssssi', $status, $safeError, $providerStatus, $providerMessageId, $trackingMode, $status, $messageId, $institutionId);
        $stmt->execute();
        $ok = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$ok) {
            self::recordFailure($conn);
        }
        return $ok;
    }

    public static function startAttempt(?mysqli $conn, string $messageId, int $institutionId, int $attemptNo): int
    {
        if (!$conn || $conn->connect_error || $institutionId <= 0 || $attemptNo <= 0) return 0;
        $stmt = $conn->prepare(
            "INSERT INTO email_delivery_attempts
                (message_id, institution_id, attempt_no, state, started_at)
             VALUES (?, ?, ?, 'processing', NOW())"
        );
        if (!$stmt) {
            self::recordFailure($conn);
            return 0;
        }
        $stmt->bind_param('sii', $messageId, $institutionId, $attemptNo);
        $ok = $stmt->execute();
        $id = $ok ? (int)$conn->insert_id : 0;
        $stmt->close();
        if (!$ok) self::recordFailure($conn);
        return $id;
    }

    public static function finishAttempt(?mysqli $conn, int $attemptId, string $state, array $transport = [], ?string $error = null): bool
    {
        if (!$conn || $conn->connect_error || $attemptId <= 0) return false;
        $responseCode = substr((string)($transport['response_code'] ?? ''), 0, 20) ?: null;
        $providerMessageId = substr((string)($transport['provider_message_id'] ?? ''), 0, 255) ?: null;
        $safeError = self::safeErrorMessage($error);
        $stmt = $conn->prepare(
            "UPDATE email_delivery_attempts
             SET state = ?, response_code = ?, provider_message_id = ?, safe_error = ?, completed_at = NOW()
             WHERE id = ? AND state = 'processing'"
        );
        if (!$stmt) {
            self::recordFailure($conn);
            return false;
        }
        $stmt->bind_param('ssssi', $state, $responseCode, $providerMessageId, $safeError, $attemptId);
        $stmt->execute();
        $ok = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$ok) self::recordFailure($conn);
        return $ok;
    }

    private static function recordFailure(mysqli $conn): void
    {
        $stmt = $conn->prepare(
            "UPDATE email_worker_heartbeats
             SET last_audit_failure_at = NOW(), audit_failures_total = audit_failures_total + 1
             WHERE worker_key = 'email_queue'"
        );
        if ($stmt) {
            $stmt->execute();
            $stmt->close();
        }
    }

    public static function newMessageId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
