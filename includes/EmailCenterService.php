<?php
/**
 * ScholarAIMS - Email Center Domain Service
 */

require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/Mail/MailTemplate.php';
require_once __DIR__ . '/Mail/MailProviderEventService.php';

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
            'lifecycle' => $this->canonicalLifecycleCounts(),
            'worker' => MailQueue::workerHealth($this->conn),
            'backlog' => $this->queueBacklog(),
            'provider_webhook' => MailProviderEventService::health($this->conn),
        ];
    }

    private function canonicalLifecycleCounts(): array
    {
        $stmt = $this->conn->prepare(
            "SELECT lifecycle.status, COUNT(*) AS total
             FROM (
                 SELECT q.message_id, q.status
                 FROM email_queue q WHERE q.institution_id = ?
                 UNION ALL
                 SELECT l.message_id, l.status
                 FROM email_logs l
                 LEFT JOIN email_queue q
                   ON q.institution_id = l.institution_id AND q.message_id = l.message_id
                 WHERE l.institution_id = ? AND q.id IS NULL
             ) lifecycle
             GROUP BY lifecycle.status"
        );
        if (!$stmt) return [];
        $stmt->bind_param('ii', $this->institutionId, $this->institutionId);
        $stmt->execute();
        $counts = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $counts[$row['status']] = (int)$row['total'];
        }
        $stmt->close();
        return $counts;
    }

    private function queueBacklog(): array
    {
        $stmt = $this->conn->prepare(
            "SELECT
                SUM(status = 'pending' AND scheduled_at <= NOW()) AS due_count,
                SUM(status = 'processing') AS processing_count,
                SUM(status IN ('failed', 'dead_letter', 'bounced', 'uncertain')) AS failed_review_count,
                SUM(status = 'dead_letter') AS dead_letter_count,
                SUM(status = 'uncertain') AS uncertain_count,
                SUM(status = 'provider_accepted') AS accepted_unconfirmed,
                COALESCE(MAX(CASE WHEN status = 'pending' AND scheduled_at <= NOW()
                    THEN TIMESTAMPDIFF(SECOND, scheduled_at, NOW()) ELSE 0 END), 0) AS oldest_due_age_seconds,
                COALESCE(MAX(CASE WHEN status = 'provider_accepted'
                    THEN TIMESTAMPDIFF(SECOND, accepted_at, NOW()) ELSE 0 END), 0) AS oldest_accepted_age_seconds
             FROM email_queue WHERE institution_id = ?"
        );
        if (!$stmt) return ['healthy' => false, 'status' => 'unavailable'];
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        $due = (int)($row['due_count'] ?? 0);
        $age = (int)($row['oldest_due_age_seconds'] ?? 0);
        $accepted = (int)($row['accepted_unconfirmed'] ?? 0);
        $acceptedAge = (int)($row['oldest_accepted_age_seconds'] ?? 0);
        $deliveryAttention = ($accepted > 0 && $acceptedAge > 900)
            || (int)($row['uncertain_count'] ?? 0) > 0
            || (int)($row['dead_letter_count'] ?? 0) > 0;
        return [
            'due_count' => $due,
            'processing_count' => (int)($row['processing_count'] ?? 0),
            'failed_review_count' => (int)($row['failed_review_count'] ?? 0),
            'dead_letter_count' => (int)($row['dead_letter_count'] ?? 0),
            'uncertain_count' => (int)($row['uncertain_count'] ?? 0),
            'oldest_due_age_seconds' => $age,
            'accepted_unconfirmed' => $accepted,
            'oldest_accepted_age_seconds' => $acceptedAge,
            'accepted_stale' => $accepted > 0 && $acceptedAge > 900,
            'delivery_attention' => $deliveryAttention,
            'healthy' => $due < 100 && $age < 300 && !$deliveryAttention,
            'slo_seconds' => 300,
            'depth_warning' => 100,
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

        if ($status !== '' && in_array($status, ['sent', 'provider_accepted', 'delivered', 'bounced', 'failed', 'dead_letter', 'uncertain', 'queued', 'skipped', 'simulated'], true)) {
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

        $sql = "SELECT id, message_id, recipient, subject, template_key, status, error_message, sent_at,
                       COALESCE(delivered_at, bounced_at, sent_at, created_at) AS processed_at, created_at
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
        foreach ($logs as &$log) {
            $log['error_message'] = MailLogger::safeErrorMessage($log['error_message'] ?? null);
        }
        unset($log);
        $this->normalizeProcessedTimestamps($logs);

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

        if ($status !== '' && in_array($status, ['pending', 'processing', 'provider_accepted', 'delivered', 'deferred', 'bounced', 'failed', 'dead_letter', 'canceled', 'uncertain'], true)) {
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

        $sql = "SELECT id, message_id, recipient, subject, template_key, priority, status, attempts, last_error, scheduled_at, sent_at,
                       CASE WHEN status = 'pending' THEN NULL
                            ELSE COALESCE(delivered_at, bounced_at, accepted_at, sent_at, delivery_started_at, updated_at)
                       END AS processed_at,
                       created_at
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
        foreach ($queue as &$queued) {
            $queued['last_error'] = MailLogger::safeErrorMessage($queued['last_error'] ?? null);
            $queued['retryable'] = $queued['status'] === 'failed'
                && MailQueue::isRetryableFailure($queued['last_error']);
        }
        unset($queued);
        $this->normalizeProcessedTimestamps($queue);

        return ['success' => true, 'queue' => $queue];
    }

    public function activity(array $filters = []): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $perPage = max(10, min(100, (int)($filters['per_page'] ?? 10)));
        $offset = ($page - 1) * $perPage;
        $status = trim((string)($filters['status'] ?? ''));
        $search = mb_substr(trim((string)($filters['q'] ?? '')), 0, 100);
        $where = [];
        $types = 'ii';
        $params = [$this->institutionId, $this->institutionId];

        $statusGroups = [
            'sent' => ['sent', 'provider_accepted', 'delivered'],
            'failed' => ['failed', 'bounced', 'dead_letter', 'uncertain'],
            'pending' => ['pending', 'processing', 'queued'],
            'simulated' => ['simulated'],
        ];
        if (isset($statusGroups[$status])) {
            $placeholders = implode(',', array_fill(0, count($statusGroups[$status]), '?'));
            $where[] = "status IN ({$placeholders})";
            $types .= str_repeat('s', count($statusGroups[$status]));
            array_push($params, ...$statusGroups[$status]);
            if ($status === 'pending') $where[] = "source = 'queue'";
        }
        if ($search !== '') {
            $where[] = '(recipient LIKE ? OR subject LIKE ? OR template_key LIKE ? OR status LIKE ? OR error_message LIKE ?)';
            $like = '%' . $search . '%';
            $types .= 'sssss';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $filterSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $types .= 'ii';
        $params[] = $perPage;
        $params[] = $offset;

        $sql = "WITH activity AS (
                    SELECT q.id, q.message_id, q.recipient, q.subject, q.template_key,
                           q.priority, q.status, q.attempts, q.last_error AS error_message,
                           q.scheduled_at, q.sent_at,
                           CASE WHEN q.status = 'pending' THEN NULL
                                ELSE COALESCE(q.delivered_at, q.bounced_at, q.accepted_at,
                                              q.sent_at, q.delivery_started_at, q.updated_at)
                           END AS processed_at,
                           q.created_at,
                           COALESCE(q.sent_at, q.scheduled_at, q.created_at) AS display_at,
                           'queue' AS source
                    FROM email_queue q WHERE q.institution_id = ?
                    UNION ALL
                    SELECT l.id, l.message_id, l.recipient, l.subject, l.template_key,
                           NULL, l.status, NULL, l.error_message, NULL, l.sent_at,
                           COALESCE(l.delivered_at, l.bounced_at, l.sent_at, l.created_at),
                           l.created_at, COALESCE(l.sent_at, l.created_at), 'log'
                    FROM email_logs l
                    WHERE l.institution_id = ?
                      AND (l.message_id IS NULL OR l.message_id = '' OR NOT EXISTS (
                          SELECT 1 FROM email_queue q2
                          WHERE q2.institution_id = l.institution_id AND q2.message_id = l.message_id
                      ))
                ), filtered AS (
                    SELECT * FROM activity {$filterSql}
                )
                SELECT filtered.*, COUNT(*) OVER() AS total_count
                FROM filtered
                ORDER BY display_at DESC, id DESC
                LIMIT ? OFFSET ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Email activity is unavailable.', 'activity' => []];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $activity = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $total = (int)($activity[0]['total_count'] ?? 0);
        foreach ($activity as &$row) {
            unset($row['total_count']);
            $row['error_message'] = MailLogger::safeErrorMessage($row['error_message'] ?? null) ?? '';
            $row['retryable'] = $row['status'] === 'failed'
                && MailQueue::isRetryableFailure($row['error_message']);
        }
        unset($row);
        $this->normalizeProcessedTimestamps($activity);

        return [
            'success' => true,
            'activity' => $activity,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => max(1, (int)ceil($total / $perPage)),
            ],
        ];
    }

    private function normalizeProcessedTimestamps(array &$rows): void
    {
        $clock = $this->conn->query('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) AS utc_offset_seconds');
        $offset = (int)(($clock ? $clock->fetch_assoc() : [])['utc_offset_seconds'] ?? 0);
        if ($offset === 0) return;

        foreach ($rows as &$row) {
            $created = strtotime((string)($row['created_at'] ?? ''));
            $processed = strtotime((string)($row['processed_at'] ?? ''));
            if ($created === false || $processed === false || $processed >= $created) continue;
            $normalized = $processed + $offset;
            if ($normalized >= $created && $normalized <= time() + 86400) {
                $row['processed_at'] = date('Y-m-d H:i:s', $normalized);
            }
        }
        unset($row);
    }

    public function processQueue(int $limit = 50): array
    {
        $result = EmailService::processQueue($this->conn, $limit, $this->institutionId);
        return ['success' => empty($result['error'])] + $result;
    }

    public function dispatchQueue(): array
    {
        $queueEnabled = MailConfig::isEnabled() && MailConfig::mode() === 'queue';
        $workerNotified = $queueEnabled && EmailService::wakeQueueWorker();
        return [
            'success' => $workerNotified,
            'dispatched' => $workerNotified,
            'message' => !$queueEnabled
                ? 'Queue delivery requires SMTP enabled with MAIL_MODE=queue.'
                : ($workerNotified
                    ? 'The queue worker was notified. Pending delivery continues in the background.'
                    : 'Pending emails remain queued. This host blocks on-demand worker launch; configure the scheduled email worker.'),
        ];
    }

    public function retryQueued(int $id): array
    {
        $load = $this->conn->prepare(
            "SELECT recipient, template_key, last_error
             FROM email_queue
             WHERE id = ? AND institution_id = ? AND status = 'failed'
             LIMIT 1"
        );
        if (!$load) {
            return ['success' => false, 'message' => 'Unable to load queued email.'];
        }
        $load->bind_param('ii', $id, $this->institutionId);
        $load->execute();
        $queued = $load->get_result()->fetch_assoc();
        $load->close();
        if ($queued && $this->isLegacySecureSetupTemplate((string)$queued['template_key'])) {
            if (!MailQueue::isRetryableFailure($queued['last_error'] ?? null)) {
                return ['success' => false, 'message' => 'This is a permanent or unclassified failure. Correct the configuration or recipient before resending.'];
            }
            $cancel = $this->conn->prepare(
                "UPDATE email_queue
                 SET status = 'canceled', body_html = '[redacted expired secure-link email]',
                     last_error = 'Rebuilt with a fresh secure link'
                 WHERE id = ? AND institution_id = ? AND status = 'failed'"
            );
            if ($cancel) {
                $cancel->bind_param('ii', $id, $this->institutionId);
                $cancel->execute();
                $cancel->close();
            }
            return $this->sendFreshAdmissionSetup((string)$queued['recipient'], (string)$queued['template_key']);
        }

        if (!$queued || !MailQueue::isRetryableFailure($queued['last_error'] ?? null)) {
            return ['success' => false, 'message' => 'Only transient failed emails can be retried.'];
        }

        $stmt = $this->conn->prepare("UPDATE email_queue SET status = 'pending', last_error = NULL, scheduled_at = NOW() WHERE id = ? AND institution_id = ? AND status = 'failed' AND attempts < 3");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Unable to retry queued email.'];
        }
        $stmt->bind_param('ii', $id, $this->institutionId);
        $stmt->execute();
        $changed = $stmt->affected_rows;
        $stmt->close();
        if ($changed > 0) {
            EmailService::wakeQueueWorker();
        }
        return ['success' => $changed > 0, 'message' => $changed > 0 ? 'Email queued for retry.' : 'Only retryable failed emails can be retried.'];
    }

    public function retryMatchingFailedLog(int $id): array
    {
        $stmt = $this->conn->prepare("SELECT message_id, recipient, subject, template_key, created_at, error_message FROM email_logs WHERE id = ? AND institution_id = ? AND status = 'failed' LIMIT 1");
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

        if (!MailQueue::isRetryableFailure($log['error_message'] ?? null)) {
            return ['success' => false, 'message' => 'This is a permanent or unclassified failure. Correct the configuration or recipient before resending.'];
        }

        $stmt = $this->conn->prepare(
            "SELECT id, status
             FROM email_queue
             WHERE institution_id = ?
               AND message_id = ?
             LIMIT 1"
        );
        if ($stmt) {
            $stmt->bind_param('is', $this->institutionId, $log['message_id']);
            $stmt->execute();
            $queued = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($queued) {
                if (in_array($queued['status'], ['pending', 'processing'], true)) {
                    return ['success' => true, 'message' => 'Email is already queued for delivery.'];
                }
                return $this->retryQueued((int)$queued['id']);
            }
        }

        if ($this->isSecureSetupTemplate((string)$log['template_key'])) {
            return $this->sendFreshAdmissionSetup((string)$log['recipient'], (string)$log['template_key']);
        }

        return ['success' => false, 'message' => 'This legacy log has no correlated queue message. Resend it from its original workflow.'];
    }

    public function retryFailedQueued(): array
    {
        $rebuilt = 0;
        $logStmt = $this->conn->prepare(
            "SELECT MAX(id) AS id, MAX(created_at) AS latest_at
             FROM email_logs
             WHERE institution_id = ?
               AND status = 'failed'
               AND template_key IN ('fee_invoice', 'admission_approved', 'admission_confirmed')
             GROUP BY recipient, template_key
             ORDER BY latest_at DESC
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

        $changed = 0;
        $loadQueue = $this->conn->prepare(
            "SELECT id, last_error FROM email_queue
             WHERE institution_id = ? AND status = 'failed' AND attempts < 3
               AND template_key NOT IN ('admission_approved', 'admission_confirmed')
             ORDER BY id ASC LIMIT 100"
        );
        if (!$loadQueue) return ['success' => false, 'message' => 'Unable to load failed emails.'];
        $loadQueue->bind_param('i', $this->institutionId);
        $loadQueue->execute();
        $failedRows = $loadQueue->get_result()->fetch_all(MYSQLI_ASSOC);
        $loadQueue->close();
        $retry = $this->conn->prepare(
            "UPDATE email_queue SET status = 'pending', last_error = NULL, scheduled_at = NOW()
             WHERE id = ? AND institution_id = ? AND status = 'failed' AND attempts < 3"
        );
        if (!$retry) return ['success' => false, 'message' => 'Unable to retry failed emails.'];
        foreach ($failedRows as $failedRow) {
            if (!MailQueue::isRetryableFailure($failedRow['last_error'] ?? null)) continue;
            $queueId = (int)$failedRow['id'];
            $retry->bind_param('ii', $queueId, $this->institutionId);
            $retry->execute();
            $changed += $retry->affected_rows;
        }
        $retry->close();
        $total = $changed + $rebuilt;
        if ($changed > 0) {
            EmailService::wakeQueueWorker();
        }
        return [
            'success' => true,
            'retried' => $total,
            'message' => $total > 0 ? "Queued {$total} failed email(s) for retry." : 'No failed emails found to retry.'
        ];
    }

    private function isSecureSetupTemplate(string $templateKey): bool
    {
        return $this->secureIntentType($templateKey) !== null;
    }

    private function isLegacySecureSetupTemplate(string $templateKey): bool
    {
        return in_array($templateKey, ['admission_approved', 'admission_confirmed'], true);
    }

    private function secureIntentType(string $templateKey): ?string
    {
        return match ($templateKey) {
            'admission_approved', 'secure_intent_admission_approved' => 'admission_approved',
            'admission_confirmed', 'secure_intent_admission_confirmed' => 'admission_confirmed',
            default => null,
        };
    }

    private function sendFreshAdmissionSetup(string $recipient, string $templateKey): array
    {
        $stmt = $this->conn->prepare(
            "SELECT u.id AS user_id, u.name, u.username, s.roll_no, i.institution_name
             FROM users u
             LEFT JOIN students s
               ON s.institution_id = u.institution_id
              AND s.username = u.username
             JOIN institutions i ON i.id = u.institution_id
             WHERE u.institution_id = ?
               AND u.role = 'student'
               AND LOWER(TRIM(u.email)) = LOWER(TRIM(?))
             ORDER BY u.id DESC
             LIMIT 1"
        );
        if (!$stmt) {
            return ['success' => false, 'message' => 'Unable to rebuild the secure admission email.'];
        }
        $stmt->bind_param('is', $this->institutionId, $recipient);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$student) {
            return ['success' => false, 'message' => 'No matching student account was found for this email.'];
        }

        $intentType = $this->secureIntentType($templateKey);
        if ($intentType === null) {
            return ['success' => false, 'message' => 'Unsupported secure admission email type.'];
        }
        $delivery = MailService::stageSecureIntentResult(
            $this->institutionId,
            $recipient,
            $intentType,
            (int)$student['user_id']
        );
        $delivery = MailService::dispatchStagedResult($this->institutionId, $delivery);
        $accepted = !empty($delivery['accepted']);
        $status = (string)($delivery['status'] ?? 'failed');
        return [
            'success' => $accepted,
            'message' => $accepted
                ? ($status === 'queued' ? 'A fresh secure admission email was queued.' : 'A fresh secure admission email was accepted for delivery.')
                : 'The fresh secure email could not be delivered: ' . ($delivery['message'] ?? 'mail delivery failed.'),
            'delivery' => $delivery,
        ];
    }

    public function cancelQueued(int $id): array
    {
        $stmt = $this->conn->prepare("UPDATE email_queue SET status = 'canceled', body_html = '[redacted after cancellation]', last_error = NULL WHERE id = ? AND institution_id = ? AND status = 'pending'");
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
