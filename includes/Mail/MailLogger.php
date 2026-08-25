<?php

class MailLogger
{
    public static function log(?mysqli $conn, array $entry): void
    {
        if (!$conn || $conn->connect_error) {
            return;
        }

        $tableStmt = $conn->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'email_logs' LIMIT 1");
        if (!$tableStmt) {
            return;
        }
        $tableStmt->execute();
        $table = $tableStmt->get_result();
        if (!$table || $table->num_rows === 0) {
            $tableStmt->close();
            return;
        }
        $tableStmt->close();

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
