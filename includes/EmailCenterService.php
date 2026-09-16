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
        $limit = max(10, min(500, (int)($filters['limit'] ?? 30)));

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

        $sql = "SELECT id, recipient, subject, template_key, status, error_message, sent_at, created_at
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
        $limit = max(10, min(500, (int)($filters['limit'] ?? 30)));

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

    public function activity(array $filters = []): array
    {
        $limit = max(10, min(500, (int)($filters['limit'] ?? 250)));
        $rows = [];

        foreach ($this->logs(['limit' => $limit])['logs'] ?? [] as $row) {
            $row['source'] = 'log';
            $row['retryable'] = $row['status'] === 'failed';
            $row['error_message'] = $row['error_message'] ?? '';
            $row['display_at'] = $row['sent_at'] ?: $row['created_at'];
            $rows[] = $row;
        }

        foreach ($this->queue(['limit' => $limit])['queue'] ?? [] as $row) {
            $row['source'] = 'queue';
            $row['retryable'] = $row['status'] === 'failed';
            $row['error_message'] = $row['last_error'] ?? '';
            $row['display_at'] = $row['sent_at'] ?: ($row['scheduled_at'] ?: $row['created_at']);
            $rows[] = $row;
        }

        usort($rows, static function (array $a, array $b): int {
            return strcmp((string)($b['display_at'] ?? ''), (string)($a['display_at'] ?? ''));
        });

        $seen = [];
        $activity = [];
        foreach ($rows as $row) {
            $status = (string)($row['status'] ?? '');
            $key = implode('|', [
                strtolower((string)($row['recipient'] ?? '')),
                strtolower((string)($row['subject'] ?? '')),
                strtolower((string)($row['template_key'] ?? '')),
                $status,
                substr((string)($row['display_at'] ?? ''), 0, 16),
            ]);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $activity[] = $row;
        }

        return ['success' => true, 'activity' => array_slice($activity, 0, $limit)];
    }

    public function processQueue(int $limit = 50): array
    {
        return ['success' => true] + EmailService::processQueue($this->conn, $limit, $this->institutionId);
    }

    public function testSettings(): array
    {
        if (!MailConfig::isEnabled()) {
            return ['success' => false, 'message' => 'SMTP is disabled in settings.'];
        }

        $smtp = MailConfig::smtp();
        $to = $smtp['from'] ?: $smtp['user'];
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Set a valid MAIL_FROM or MAIL_USER email before testing.'];
        }

        $subject = 'ScholarAIMS email test - ' . date('Y-m-d H:i');
        $html = '<p>This is a test email from ScholarAIMS Email Center.</p>';

        try {
            $mailer = new SmtpClient($smtp['host'], $smtp['port'], $smtp['user'], $smtp['pass']);
            $mailer->setFrom($smtp['from'], $smtp['from_name']);
            $result = $mailer->send($to, $subject, $html, true);
            $ok = !empty($result['success']);
            $message = $ok ? 'Test email sent to ' . $to . '.' : ($result['message'] ?? 'SMTP test failed.');
        } catch (Throwable $e) {
            $ok = false;
            $message = $e->getMessage();
        }

        MailLogger::log($this->conn, [
            'institution_id' => $this->institutionId,
            'recipient' => $to,
            'subject' => $subject,
            'template_key' => 'smtp_test',
            'status' => $ok ? 'sent' : 'failed',
            'error_message' => $ok ? null : $message,
        ]);

        return ['success' => $ok, 'message' => $message];
    }

    public function retryQueued(int $id): array
    {
        $stmt = $this->conn->prepare("UPDATE email_queue SET status = 'pending', attempts = 0, last_error = NULL, scheduled_at = NOW() WHERE id = ? AND institution_id = ? AND status = 'failed'");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Unable to retry queued email.'];
        }
        $stmt->bind_param('ii', $id, $this->institutionId);
        $stmt->execute();
        $changed = $stmt->affected_rows;
        $stmt->close();
        return ['success' => $changed > 0, 'message' => $changed > 0 ? 'Email queued for retry.' : 'Only failed emails can be retried.'];
    }

    public function retryMatchingFailedLog(int $id): array
    {
        $stmt = $this->conn->prepare("SELECT recipient, subject, template_key, created_at FROM email_logs WHERE id = ? AND institution_id = ? AND status = 'failed' LIMIT 1");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Unable to load failed email log.'];
        }
        $stmt->bind_param('ii', $id, $this->institutionId);
        $stmt->execute();
        $log = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$log) {
            return ['success' => false, 'message' => 'Failed email log was not found.'];
        }

        $stmt = $this->conn->prepare(
            "UPDATE email_queue
             SET status = 'pending', attempts = 0, last_error = NULL, scheduled_at = NOW()
             WHERE institution_id = ?
               AND status = 'failed'
               AND recipient = ?
               AND subject = ?
               AND template_key = ?
             ORDER BY id DESC
             LIMIT 1"
        );
        if (!$stmt) {
            return ['success' => false, 'message' => 'Unable to retry matching queued email.'];
        }
        $stmt->bind_param('isss', $this->institutionId, $log['recipient'], $log['subject'], $log['template_key']);
        $stmt->execute();
        $changed = $stmt->affected_rows;
        $stmt->close();
        if ($changed > 0) {
            return ['success' => true, 'message' => 'Matching failed email queued for retry.'];
        }

        $stmt = $this->conn->prepare(
            "SELECT id
             FROM email_queue
             WHERE institution_id = ?
               AND status IN ('pending', 'processing')
               AND recipient = ?
               AND subject = ?
               AND template_key = ?
             LIMIT 1"
        );
        if ($stmt) {
            $stmt->bind_param('isss', $this->institutionId, $log['recipient'], $log['subject'], $log['template_key']);
            $stmt->execute();
            $pending = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($pending) {
                return ['success' => true, 'message' => 'Email is already queued for retry.'];
            }
        }

        if (($log['template_key'] ?? '') === 'fee_invoice') {
            return $this->queueInvoiceRetryFromLog($log);
        }

        return ['success' => false, 'message' => 'This old log has no retryable queue copy. Resend it once; future failures will be retryable here.'];
    }

    public function retryFailedQueued(): array
    {
        $rebuilt = 0;
        $logStmt = $this->conn->prepare(
            "SELECT id
             FROM email_logs
             WHERE institution_id = ?
               AND status = 'failed'
               AND template_key = 'fee_invoice'
             ORDER BY created_at DESC
             LIMIT 100"
        );
        if ($logStmt) {
            $logStmt->bind_param('i', $this->institutionId);
            $logStmt->execute();
            $logs = $logStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $logStmt->close();
            foreach ($logs as $log) {
                $retry = $this->retryMatchingFailedLog((int)$log['id']);
                if (!empty($retry['success'])) {
                    $rebuilt++;
                }
            }
        }

        $stmt = $this->conn->prepare("UPDATE email_queue SET status = 'pending', attempts = 0, last_error = NULL, scheduled_at = NOW() WHERE institution_id = ? AND status = 'failed'");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Unable to retry failed emails.'];
        }
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $changed = $stmt->affected_rows;
        $stmt->close();
        $total = $changed + $rebuilt;
        return [
            'success' => true,
            'retried' => $total,
            'message' => $total > 0 ? "Queued {$total} failed email(s) for retry." : 'No failed emails found to retry.'
        ];
    }

    private function queueInvoiceRetryFromLog(array $log): array
    {
        $stmt = $this->conn->prepare(
            "SELECT fi.id, fi.consumer_number, fi.title, fi.total_amount, fi.due_date, fi.token,
                    s.name, s.roll_no, COALESCE(NULLIF(u.email, ''), s.email) AS student_email,
                    inst.institution_name
             FROM fee_invoices fi
             JOIN students s ON s.id = fi.student_id AND s.institution_id = fi.institution_id
             JOIN institutions inst ON inst.id = fi.institution_id
             LEFT JOIN users u ON (s.username = u.username OR s.roll_no = u.username) AND u.institution_id = s.institution_id
             WHERE fi.institution_id = ?
               AND COALESCE(NULLIF(u.email, ''), s.email) = ?
               AND ABS(TIMESTAMPDIFF(MINUTE, fi.created_at, ?)) <= 15
               AND (fi.installment_no IS NULL OR fi.installment_no = 1)
             ORDER BY fi.due_date ASC, fi.id ASC"
        );
        if (!$stmt) {
            return ['success' => false, 'message' => 'Unable to rebuild invoice email for retry.'];
        }
        $stmt->bind_param('iss', $this->institutionId, $log['recipient'], $log['created_at']);
        $stmt->execute();
        $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (empty($invoices)) {
            return ['success' => false, 'message' => 'No matching invoice was found for this old failed log.'];
        }

        $total = 0.0;
        $ids = [];
        $titles = [];
        $tokens = [];
        foreach ($invoices as $invoice) {
            $total += (float)$invoice['total_amount'];
            $ids[] = (string)($invoice['consumer_number'] ?: $invoice['id']);
            $titles[] = (string)$invoice['title'];
            if (!empty($invoice['token'])) {
                $tokens[] = (string)$invoice['token'];
            }
        }

        $invoiceUrl = count($tokens) > 1
            ? EmailService::getAppBaseUrl('print-bulk-challans?tokens=' . rawurlencode(implode(',', $tokens)))
            : EmailService::getAppBaseUrl('print-challan?token=' . rawurlencode($tokens[0] ?? ''));

        $rendered = MailTemplate::render('fee_invoice', [
            'institution_name' => $invoices[0]['institution_name'] ?? 'Your Institution',
            'student_name' => $invoices[0]['name'] ?? '',
            'roll_no' => $invoices[0]['roll_no'] ?? 'N/A',
            'invoice_id' => implode(', ', $ids),
            'invoice_title' => implode(' + ', array_unique($titles)),
            'amount' => 'PKR ' . number_format($total, 2),
            'due_date' => date('F j, Y', strtotime((string)$invoices[0]['due_date'])),
            'login_url' => $invoiceUrl,
        ]);

        $queued = MailQueue::enqueue($this->conn, [
            'institution_id' => $this->institutionId,
            'recipient' => $log['recipient'],
            'subject' => $rendered['subject'],
            'template_key' => 'fee_invoice',
            'body_html' => $rendered['html'],
            'priority' => 'high',
        ]);

        return [
            'success' => $queued,
            'message' => $queued ? 'Invoice email rebuilt and queued for retry.' : 'Could not queue rebuilt invoice email.'
        ];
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
