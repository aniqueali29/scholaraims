<?php

class MailLogger
{
    public static function log(?mysqli $conn, array $entry): void
    {
        if (!$conn || $conn->connect_error) {
            return;
        }

        $table = $conn->query("SHOW TABLES LIKE 'email_logs'");
        if (!$table || $table->num_rows === 0) {
            return;
        }

        $stmt = $conn->prepare(
            "INSERT INTO email_logs
                (institution_id, recipient, subject, template_key, status, error_message, sent_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            return;
        }

        $institutionId = isset($entry['institution_id']) ? (int)$entry['institution_id'] : null;
        $recipient = (string)($entry['recipient'] ?? '');
        $subject = (string)($entry['subject'] ?? '');
        $templateKey = (string)($entry['template_key'] ?? '');
        $status = (string)($entry['status'] ?? 'failed');
        $error = $entry['error_message'] ?? null;
        $sentAt = $status === 'sent' ? date('Y-m-d H:i:s') : null;

        $stmt->bind_param('issssss', $institutionId, $recipient, $subject, $templateKey, $status, $error, $sentAt);
        $stmt->execute();
        $stmt->close();
    }
}
