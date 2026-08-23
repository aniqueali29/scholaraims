<?php
/**
 * ScholarAIMS - Email Center Domain Service
 */

require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/Mail/MailTemplate.php';

class EmailCenterService
{
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId)
    {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    public function overview(): array
    {
        return [
            'logs' => $this->countByStatus('email_logs'),
            'queue' => $this->countByStatus('email_queue'),
        ];
    }

    private function countByStatus(string $table): array
    {
        $allowed = ['email_logs', 'email_queue'];
        if (!in_array($table, $allowed, true)) {
            return [];
        }

        $sql = "SELECT status, COUNT(*) AS total FROM {$table} WHERE institution_id = ? GROUP BY status";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $counts = [];
        while ($row = $res->fetch_assoc()) {
            $counts[$row['status']] = (int)$row['total'];
        }
        $stmt->close();
        return $counts;
    }

    public function logs(array $filters = []): array
    {
        $status = trim((string)($filters['status'] ?? ''));
        $search = trim((string)($filters['q'] ?? ''));
        $limit = max(10, min(100, (int)($filters['limit'] ?? 30)));

        $where = ['institution_id = ?'];
        $types = 'i';
        $params = [$this->institutionId];

        if ($status !== '' && in_array($status, ['sent', 'failed', 'queued', 'skipped'], true)) {
            $where[] = 'status = ?';
            $types .= 's';
            $params[] = $status;
        }

        if ($search !== '') {
            $where[] = '(recipient LIKE ? OR subject LIKE ? OR template_key LIKE ?)';
            $like = '%' . $search . '%';
            $types .= 'sss';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql = "SELECT recipient, subject, template_key, status, error_message, sent_at, created_at
                FROM email_logs
                WHERE " . implode(' AND ', $where) . "
                ORDER BY created_at DESC
                LIMIT ?";
        $types .= 'i';
        $params[] = $limit;

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Email logs table is not available.', 'logs' => []];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return ['success' => true, 'logs' => $logs];
    }

    public function queue(array $filters = []): array
    {
        $status = trim((string)($filters['status'] ?? ''));
        $search = trim((string)($filters['q'] ?? ''));
        $limit = max(10, min(100, (int)($filters['limit'] ?? 30)));

        $where = ['institution_id = ?'];
        $types = 'i';
        $params = [$this->institutionId];

        if ($status !== '' && in_array($status, ['pending', 'processing', 'sent', 'failed', 'canceled'], true)) {
            $where[] = 'status = ?';
            $types .= 's';
            $params[] = $status;
        }

        if ($search !== '') {
            $where[] = '(recipient LIKE ? OR subject LIKE ? OR template_key LIKE ?)';
            $like = '%' . $search . '%';
            $types .= 'sss';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql = "SELECT id, recipient, subject, template_key, priority, status, attempts, last_error, scheduled_at, sent_at, created_at
                FROM email_queue
                WHERE " . implode(' AND ', $where) . "
                ORDER BY FIELD(priority, 'high', 'normal', 'low'), scheduled_at DESC, id DESC
                LIMIT ?";
        $types .= 'i';
        $params[] = $limit;

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Email queue table is not available.', 'queue' => []];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $queue = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return ['success' => true, 'queue' => $queue];
    }

    public function processQueue(int $limit = 50): array
    {
        return ['success' => true] + EmailService::processQueue($this->conn, $limit, $this->institutionId);
    }

    public function retryQueued(int $id): array
    {
        $stmt = $this->conn->prepare("UPDATE email_queue SET status = 'pending', last_error = NULL, scheduled_at = NOW() WHERE id = ? AND institution_id = ? AND status = 'failed'");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Unable to retry queued email.'];
        }
        $stmt->bind_param('ii', $id, $this->institutionId);
        $stmt->execute();
        $changed = $stmt->affected_rows;
        $stmt->close();
        return ['success' => $changed > 0, 'message' => $changed > 0 ? 'Email queued for retry.' : 'Only failed emails can be retried.'];
    }

    public function cancelQueued(int $id): array
    {
        $stmt = $this->conn->prepare("UPDATE email_queue SET status = 'canceled', last_error = NULL WHERE id = ? AND institution_id = ? AND status = 'pending'");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Unable to cancel queued email.'];
        }
        $stmt->bind_param('ii', $id, $this->institutionId);
        $stmt->execute();
        $changed = $stmt->affected_rows;
        $stmt->close();
        return ['success' => $changed > 0, 'message' => $changed > 0 ? 'Queued email canceled.' : 'Only pending emails can be canceled.'];
    }

    public function templates(): array
    {
        $templates = [];
        foreach (glob(__DIR__ . '/Mail/templates/*.php') ?: [] as $file) {
            $key = basename($file, '.php');
            $template = require $file;
            $templates[] = [
                'key' => $key,
                'title' => $template['title'] ?? $key,
                'subject' => $template['subject'] ?? '',
            ];
        }
        return ['success' => true, 'templates' => $templates];
    }
}
