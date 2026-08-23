<?php

class MailQueue
{
    public static function enqueue(?mysqli $conn, array $message): bool
    {
        if (!$conn || $conn->connect_error) {
            return false;
        }

        $table = $conn->query("SHOW TABLES LIKE 'email_queue'");
        if (!$table || $table->num_rows === 0) {
            return false;
        }

        $stmt = $conn->prepare(
            "INSERT INTO email_queue
                (institution_id, recipient, subject, template_key, body_html, priority, status, scheduled_at)
             VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())"
        );
        if (!$stmt) {
            return false;
        }

        $institutionId = $message['institution_id'] ?? null;
        $recipient = (string)$message['recipient'];
        $subject = (string)$message['subject'];
        $templateKey = (string)$message['template_key'];
        $bodyHtml = (string)$message['body_html'];
        $priority = (string)($message['priority'] ?? 'normal');

        $stmt->bind_param('isssss', $institutionId, $recipient, $subject, $templateKey, $bodyHtml, $priority);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public static function processPending(mysqli $conn, int $limit = 50, ?int $institutionId = null): array
    {
        $limit = max(1, min(500, $limit));
        $processed = 0;
        $sent = 0;
        $failed = 0;

        $scopeSql = $institutionId !== null && $institutionId > 0 ? " AND institution_id = " . (int)$institutionId : "";
        $sql = "SELECT id, institution_id, recipient, subject, template_key, body_html, attempts
                FROM email_queue
                WHERE status IN ('pending', 'failed')
                  AND attempts < 3
                  AND scheduled_at <= NOW()
                  {$scopeSql}
                ORDER BY FIELD(priority, 'high', 'normal', 'low'), scheduled_at ASC, id ASC
                LIMIT {$limit}";
        $res = $conn->query($sql);
        if (!$res) {
            return ['processed' => 0, 'sent' => 0, 'failed' => 0, 'error' => $conn->error];
        }

        while ($row = $res->fetch_assoc()) {
            $processed++;
            $id = (int)$row['id'];
            $conn->query("UPDATE email_queue SET status = 'processing', attempts = attempts + 1 WHERE id = {$id}");

            $ok = false;
            $error = null;
            try {
                $smtp = MailConfig::smtp();
                $mailer = new SmtpClient($smtp['host'], $smtp['port'], $smtp['user'], $smtp['pass']);
                $mailer->setFrom($smtp['from'], $smtp['from_name']);
                $result = $mailer->send($row['recipient'], $row['subject'], $row['body_html'], true);
                $ok = !empty($result['success']);
                $error = $ok ? null : ($result['message'] ?? 'SMTP send failed');
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }

            if ($ok) {
                $sent++;
                $stmt = $conn->prepare("UPDATE email_queue SET status = 'sent', sent_at = NOW(), last_error = NULL WHERE id = ?");
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
            } else {
                $failed++;
                $stmt = $conn->prepare("UPDATE email_queue SET status = 'failed', last_error = ? WHERE id = ?");
                $stmt->bind_param('si', $error, $id);
                $stmt->execute();
                $stmt->close();
            }

            MailLogger::log($conn, [
                'institution_id' => $row['institution_id'] ? (int)$row['institution_id'] : null,
                'recipient' => $row['recipient'],
                'subject' => $row['subject'],
                'template_key' => $row['template_key'],
                'status' => $ok ? 'sent' : 'failed',
                'error_message' => $error,
            ]);
        }

        return ['processed' => $processed, 'sent' => $sent, 'failed' => $failed];
    }
}
