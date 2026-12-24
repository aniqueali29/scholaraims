<?php

require_once __DIR__ . '/MailSecureIntent.php';
require_once __DIR__ . '/MailSuppression.php';
require_once dirname(__DIR__) . '/audit_helpers.php';

class MailQueue
{
    private const WORKER_KEY = 'email_queue';
    // Named locks are server-wide. Each installation owns a separate queue.
    private const WORKER_LOCK_SQL = "CONCAT('sa_mail_', LEFT(SHA2(DATABASE(), 256), 56))";
    private const EXPIRING_TEMPLATES = ['admission_approved', 'admission_confirmed'];
    private const MAX_BODY_BYTES = 1048576;
    private const BUSINESS_TYPES = [
        'snapshot', 'fee_invoice', 'fee_invoice_bundle', 'payment_confirmation',
        'admission_form_voucher', 'provisional_admission', 'student_admission',
        'library_transaction', 'library_reservation', 'registration_submission',
        'user_password_reset', 'staff_password_change', 'staff_password_token',
        'email_verification', 'secure_auth_verification', 'secure_staff_setup',
        'secure_staff_reset', 'secure_admission_approval', 'secure_admission_confirmation',
        'announcement', 'fee_exemption_approval', 'fee_exemption_decision',
        'fee_payment_override_otp',
    ];

    public static function supportsBusinessType(string $businessType): bool
    {
        return in_array($businessType, self::BUSINESS_TYPES, true);
    }

    public static function enqueue(?mysqli $conn, array $message): bool
    {
        return !empty(self::enqueueResult($conn, $message)['accepted']);
    }

    public static function enqueueResult(?mysqli $conn, array $message): array
    {
        if (!$conn || $conn->connect_error) {
            return ['accepted' => false, 'status' => 'failed', 'message_id' => null];
        }

        $institutionId = (int)($message['institution_id'] ?? 0);
        if ($institutionId <= 0 || !self::isActiveInstitution($conn, $institutionId)) {
            return ['accepted' => false, 'status' => 'failed', 'message_id' => null];
        }

        $stmt = $conn->prepare(
            "INSERT INTO email_queue
                (message_id, institution_id, recipient, subject, template_key, channel, policy_version,
                 business_type, business_id, recipient_owner_type, recipient_owner_id, idempotency_key,
                 body_html, priority, status, scheduled_at, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW(), ?)"
        );
        if (!$stmt) {
            return ['accepted' => false, 'status' => 'failed', 'message_id' => null];
        }

        $recipient = (string)$message['recipient'];
        $messageId = (string)($message['message_id'] ?? MailLogger::newMessageId());
        $subject = (string)$message['subject'];
        $templateKey = (string)$message['template_key'];
        $bodyHtml = (string)$message['body_html'];
        $priority = (string)($message['priority'] ?? 'normal');
        $channel = strtoupper(trim((string)($message['channel'] ?? 'GENERAL')));
        $policyVersion = trim((string)($message['policy_version'] ?? 'v1'));
        $businessType = self::nullableToken($message['business_type'] ?? null, 64);
        $businessId = self::nullableText($message['business_id'] ?? null, 100);
        $ownerType = self::nullableToken($message['recipient_owner_type'] ?? null, 32);
        $ownerId = isset($message['recipient_owner_id']) && (int)$message['recipient_owner_id'] > 0
            ? (int)$message['recipient_owner_id'] : null;
        $idempotencyKey = self::nullableText($message['idempotency_key'] ?? null, 128);
        $expiresAt = self::nullableDateTime($message['expires_at'] ?? null);

        if (!self::validMessage($messageId, $recipient, $subject, $templateKey, $bodyHtml, $priority)
            || $businessType === null || !self::supportsBusinessType($businessType)
            || !preg_match('/^[A-Z0-9_]{1,30}$/', $channel)
            || !preg_match('/^[a-zA-Z0-9._-]{1,20}$/', $policyVersion)) {
            $stmt->close();
            return ['accepted' => false, 'status' => 'failed', 'message_id' => $messageId];
        }

        $stmt->bind_param(
            'sissssssssissss',
            $messageId, $institutionId, $recipient, $subject, $templateKey, $channel, $policyVersion,
            $businessType, $businessId, $ownerType, $ownerId, $idempotencyKey,
            $bodyHtml, $priority, $expiresAt
        );
        $ok = $stmt->execute();
        $duplicate = !$ok && $stmt->errno === 1062 && $idempotencyKey !== null;
        $stmt->close();
        if ($duplicate) {
            $existing = $conn->prepare(
                "SELECT message_id, status FROM email_queue
                 WHERE institution_id = ? AND idempotency_key = ? LIMIT 1"
            );
            if ($existing) {
                $existing->bind_param('is', $institutionId, $idempotencyKey);
                $existing->execute();
                $row = $existing->get_result()->fetch_assoc();
                $existing->close();
                if ($row) {
                    return ['accepted' => true, 'status' => (string)$row['status'], 'message_id' => (string)$row['message_id'], 'duplicate' => true];
                }
            }
        }
        return ['accepted' => $ok, 'status' => $ok ? 'queued' : 'failed', 'message_id' => $messageId];
    }

    public static function processPending(mysqli $conn, int $limit = 50, ?int $institutionId = null, ?string $messageId = null, bool $allowSync = false, ?SmtpClient $transport = null): array
    {
        $limit = max(1, min(500, $limit));
        $processed = 0;
        $sent = 0;
        $failed = 0;
        $canceled = 0;
        $auditFailed = 0;

        if (!MailConfig::isEnabled()) {
            return [
                'processed' => 0,
                'sent' => 0,
                'failed' => 0,
                'error' => 'Email delivery is disabled.',
                'status' => 'disabled',
            ];
        }
        if (MailConfig::mode() === 'log') {
            return [
                'processed' => 0,
                'sent' => 0,
                'failed' => 0,
                'error' => 'Email delivery is in log-only mode.',
                'status' => 'simulated',
            ];
        }
        if (MailConfig::mode() !== 'queue' && !($allowSync && MailConfig::mode() === 'sync' && $messageId !== null)) {
            return [
                'processed' => 0,
                'sent' => 0,
                'failed' => 0,
                'error' => 'Email queue worker requires MAIL_MODE=queue.',
                'status' => 'inactive',
            ];
        }

        $rows = self::claimPending($conn, $limit, $institutionId, $messageId);
        if (isset($rows['error'])) {
            return ['processed' => 0, 'sent' => 0, 'failed' => 0, 'error' => $rows['error']];
        }

        $smtp = MailConfig::smtp();
        $trackingMode = MailConfig::deliveryTrackingMode();
        $acceptedStatus = $trackingMode === 'webhook' ? 'provider_accepted' : 'sent';
        $mailer = $transport ?: new SmtpClient($smtp['host'], $smtp['port'], $smtp['user'], $smtp['pass'], $smtp['timeout']);
        $mailer->setFrom($smtp['from'], $smtp['from_name']);
        $mailer->setPersistent(true);

        foreach ($rows as $row) {
            $processed++;
            $id = (int)$row['id'];
            $claimToken = (string)$row['claim_token'];
            $rowInstId = isset($row['institution_id']) && $row['institution_id'] !== null && (int)$row['institution_id'] > 0
                ? (int)$row['institution_id']
                : null;

            $policy = self::validateClaimForDelivery($conn, $row);
            if (empty($policy['valid'])) {
                $reason = MailLogger::safeErrorMessage($policy['reason'] ?? 'Queued message is no longer eligible for delivery.');
                $stmt = $conn->prepare(
                    "UPDATE email_queue
                     SET status = 'canceled', last_error = ?, body_html = '[redacted canceled by delivery policy]',
                         claim_token = NULL, lease_expires_at = NULL, delivery_started_at = NULL
                     WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?"
                );
                $committed = false;
                if ($stmt) {
                    $stmt->bind_param('siis', $reason, $id, $rowInstId, $claimToken);
                    $stmt->execute();
                    $committed = $stmt->affected_rows === 1;
                    $stmt->close();
                }
                if ($committed) {
                    self::recordBusinessFailure($conn, $row);
                    $canceled++;
                    if (!MailLogger::log($conn, [
                        'message_id' => $row['message_id'],
                        'institution_id' => $rowInstId,
                        'recipient' => $row['recipient'],
                        'subject' => $row['subject'],
                        'template_key' => $row['template_key'],
                        'status' => 'canceled',
                        'error_message' => $reason,
                    ])) {
                        $auditFailed++;
                    }
                } else {
                    $failed++;
                }
                continue;
            }

            $ok = false;
            $error = null;
            $uncertain = false;
            $deliveryStarted = $conn->prepare(
                "UPDATE email_queue SET delivery_started_at = NOW()
                 WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?"
            );
            if (!$deliveryStarted) {
                $failed++;
                continue;
            }
            $deliveryStarted->bind_param('iis', $id, $rowInstId, $claimToken);
            $deliveryStarted->execute();
            $canSend = $deliveryStarted->affected_rows === 1;
            $deliveryStarted->close();
            if (!$canSend) {
                $failed++;
                continue;
            }
            $attemptId = MailLogger::startAttempt($conn, (string)$row['message_id'], $rowInstId, (int)$row['attempts']);
            if ($attemptId <= 0) {
                $error = 'Email attempt persistence is unavailable; delivery was not attempted.';
                $stmt = $conn->prepare("UPDATE email_queue SET status = 'failed', last_error = ?, claim_token = NULL, lease_expires_at = NULL, delivery_started_at = NULL WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?");
                if ($stmt) {
                    $stmt->bind_param('siis', $error, $id, $rowInstId, $claimToken);
                    $stmt->execute();
                    $stmt->close();
                }
                $failed++;
                continue;
            }
            $result = [];
            $secureIntent = null;
            try {
                if (MailSecureIntent::isIntent((string)$row['template_key'])) {
                    $secureIntent = MailSecureIntent::prepare($conn, $row);
                    $row['recipient'] = $secureIntent['recipient'];
                    $row['subject'] = $secureIntent['subject'];
                    $row['body_html'] = $secureIntent['body_html'];
                }
                $result = $mailer->send($row['recipient'], $row['subject'], $row['body_html'], true, $row['message_id']);
                $ok = !empty($result['success']);
                $error = $ok ? null : MailLogger::safeErrorMessage($result['message'] ?? 'SMTP send failed');
            } catch (Throwable $e) {
                $uncertain = $e instanceof SmtpDeliveryUncertainException;
                if ($e instanceof SmtpCommandException && $e->responseCode() !== null) {
                    $result['response_code'] = $e->responseCode();
                }
                $error = MailLogger::safeErrorMessage($e->getMessage()) ?? 'SMTP send failed.';
            }
            if ($secureIntent) {
                MailSecureIntent::finalize(
                    $conn,
                    (int)$rowInstId,
                    (int)$secureIntent['user_id'],
                    (int)$secureIntent['token_id'],
                    $ok,
                    (string)$secureIntent['purpose']
                );
            }
            MailLogger::finishAttempt($conn, $attemptId, $ok ? $acceptedStatus : ($uncertain ? 'uncertain' : 'failed'), $result, $error);

            if ($ok) {
                $committed = false;
                $providerMessageId = substr((string)($result['provider_message_id'] ?? ''), 0, 255) ?: null;
                $stmt = $conn->prepare("UPDATE email_queue SET status = ?, tracking_mode = ?,
                    final_confirmation_due_at = IF(? = 'webhook', DATE_ADD(NOW(), INTERVAL 72 HOUR), NULL),
                    sent_at = NOW(), accepted_at = NOW(), provider_message_id = ?, last_error = NULL,
                    body_html = '[redacted after delivery]', claim_token = NULL, lease_expires_at = NULL
                    WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?");
                if ($stmt) {
                    $stmt->bind_param('ssssiis', $acceptedStatus, $trackingMode, $trackingMode, $providerMessageId, $id, $rowInstId, $claimToken);
                    $stmt->execute();
                    $committed = $stmt->affected_rows === 1;
                    $stmt->close();
                }
                if ($committed) {
                    self::recordBusinessAccepted($conn, $row);
                    $sent++;
                } else {
                    $ok = false;
                    $uncertain = true;
                    $failed++;
                    $error = 'Provider accepted message but queue completion could not be recorded.';
                }
            } else {
                $failed++;
                if ($uncertain) {
                    $stmt = $conn->prepare("UPDATE email_queue SET status = 'uncertain', last_error = ?, body_html = '[redacted uncertain delivery]', claim_token = NULL, lease_expires_at = NULL WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?");
                    if ($stmt) {
                        $stmt->bind_param('siis', $error, $id, $rowInstId, $claimToken);
                        $stmt->execute();
                        $stmt->close();
                    }
                } else {
                    $attempts = (int)$row['attempts'];
                    $failureState = self::failureState($error, $attempts);
                    if ($failureState === 'failed') {
                        $delayMinutes = self::retryDelayMinutes($attempts);
                        $stmt = $conn->prepare("UPDATE email_queue SET status = 'failed', last_error = ?, dead_letter_reason = NULL, scheduled_at = DATE_ADD(NOW(), INTERVAL ? MINUTE), claim_token = NULL, lease_expires_at = NULL WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?");
                        if ($stmt) {
                            $stmt->bind_param('siiis', $error, $delayMinutes, $id, $rowInstId, $claimToken);
                            $stmt->execute();
                            $stmt->close();
                        }
                    } else {
                        $stmt = $conn->prepare("UPDATE email_queue SET status = 'dead_letter', last_error = ?, dead_letter_reason = ?, claim_token = NULL, lease_expires_at = NULL WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?");
                        if ($stmt) {
                            $stmt->bind_param('ssiis', $error, $error, $id, $rowInstId, $claimToken);
                            $stmt->execute();
                            $stmt->close();
                        }
                        self::recordBusinessFailure($conn, $row);
                    }
                }
            }

            $auditRecorded = MailLogger::log($conn, [
                'message_id' => $row['message_id'],
                'institution_id' => $row['institution_id'] ? (int)$row['institution_id'] : null,
                'recipient' => $row['recipient'],
                'subject' => $row['subject'],
                'template_key' => $row['template_key'],
                'status' => $ok ? $acceptedStatus : ($uncertain ? 'uncertain' : self::failureState($error, (int)$row['attempts'])),
                'error_message' => $error,
                'provider_status' => $ok ? 'provider_accepted' : null,
                'provider_message_id' => $result['provider_message_id'] ?? null,
                'tracking_mode' => $ok ? $trackingMode : 'unknown',
            ]);
            if (!$auditRecorded) {
                $auditFailed++;
            }
        }

        $mailer->disconnect(true);

        return ['processed' => $processed, 'sent' => $sent, 'failed' => $failed, 'canceled' => $canceled, 'audit_failed' => $auditFailed];
    }

    /**
     * Atomically claims eligible rows. The conditional update is the lock: a
     * second worker that selected the same candidate receives affected_rows=0.
     */
    public static function claimPending(mysqli $conn, int $limit = 50, ?int $institutionId = null, ?string $messageId = null): array
    {
        $limit = max(1, min(500, $limit));
        $scopeSql = $institutionId !== null && $institutionId > 0
            ? ' AND institution_id = ' . (int)$institutionId
            : '';
        if ($messageId !== null) {
            if (!preg_match('/^[a-f0-9-]{36}$/i', $messageId)) {
                return ['error' => 'Invalid message identity.'];
            }
            $scopeSql .= " AND message_id = '" . $conn->real_escape_string($messageId) . "'";
        }
        $attemptScopeSql = $institutionId !== null && $institutionId > 0
            ? ' AND q.institution_id = ' . (int)$institutionId
            : '';
        if ($messageId !== null) {
            $attemptScopeSql .= " AND q.message_id = '" . $conn->real_escape_string($messageId) . "'";
        }

        $conn->query(
            "UPDATE email_queue q
             LEFT JOIN email_logs l
               ON l.institution_id = q.institution_id AND l.message_id = q.message_id
             SET q.status = 'uncertain',
                 q.last_error = 'Final provider delivery event was not received before the tracking deadline',
                 q.final_confirmation_due_at = NULL,
                 l.status = 'uncertain',
                 l.error_message = 'Final provider delivery event was not received before the tracking deadline'
             WHERE q.status = 'provider_accepted' AND q.tracking_mode IN ('webhook', 'legacy')
               AND q.final_confirmation_due_at IS NOT NULL
               AND q.final_confirmation_due_at <= NOW() {$attemptScopeSql}"
        );

        $conn->query(
            "UPDATE email_delivery_attempts a
             INNER JOIN email_queue q
                ON q.message_id = a.message_id AND q.institution_id = a.institution_id
             SET a.state = IF(q.delivery_started_at IS NULL, 'failed', 'uncertain'),
                 a.safe_error = IF(q.delivery_started_at IS NULL,
                    'Processing lease expired before delivery started',
                    'Delivery outcome unknown after worker interruption'),
                 a.completed_at = NOW()
             WHERE a.state = 'processing' AND q.status = 'processing'
               AND q.lease_expires_at < NOW() {$attemptScopeSql}"
        );

        $conn->query(
            "UPDATE email_queue
             SET status = 'uncertain', body_html = '[redacted uncertain delivery]',
                 last_error = 'Delivery outcome unknown after worker interruption',
                 claim_token = NULL, lease_expires_at = NULL
             WHERE status = 'processing'
               AND delivery_started_at IS NOT NULL
               AND lease_expires_at < NOW()
               {$scopeSql}"
        );

        $conn->query(
            "UPDATE email_queue
             SET status = 'failed', last_error = 'Processing lease expired', scheduled_at = NOW(),
                 claim_token = NULL, lease_expires_at = NULL
             WHERE status = 'processing'
               AND delivery_started_at IS NULL
               AND lease_expires_at < NOW()
               {$scopeSql}"
        );

        $conn->query(
            "UPDATE email_queue q
             SET q.status = 'canceled', q.body_html = '[redacted orphaned tenant email]',
                 q.last_error = 'Owning institution is missing or inactive'
             WHERE q.status IN ('pending', 'failed')
               AND (q.institution_id IS NULL OR NOT EXISTS (
                   SELECT 1 FROM institutions i
                   WHERE i.id = q.institution_id AND i.approval_status = 'approved'
               ))
               {$scopeSql}"
        );

        $expiring = "'" . implode("','", self::EXPIRING_TEMPLATES) . "'";
        $conn->query(
            "UPDATE email_queue
             SET status = 'canceled', body_html = '[redacted expired secure-link email]',
                 last_error = 'Secure-link email must be rebuilt before retry'
             WHERE status IN ('pending', 'failed')
               AND template_key IN ({$expiring})
               {$scopeSql}"
        );

        $sql = "SELECT * FROM (
                SELECT id, message_id, institution_id, recipient, subject, template_key, body_html, attempts,
                       business_type, business_id, recipient_owner_type, recipient_owner_id, expires_at,
                       scheduled_at, priority,
                       (expires_at IS NOT NULL AND expires_at <= NOW()) AS is_expired,
                       ROW_NUMBER() OVER (
                           PARTITION BY institution_id
                           ORDER BY scheduled_at ASC, FIELD(priority, 'high', 'normal', 'low'), id ASC
                       ) AS tenant_rank
                FROM email_queue
                WHERE (status = 'pending' OR (status = 'failed' AND (
                    last_error REGEXP '[[:<:]]4[0-9][0-9][[:>:]]|[[:<:]]4\\.[0-9]\\.[0-9][[:>:]]'
                    OR LOWER(last_error) REGEXP 'timeout|timed out|temporar|try again|connection (failed|closed|reset|refused)|network|socket|processing lease expired'
                )))
                  AND attempts < 3
                  AND scheduled_at <= NOW()
                  AND institution_id IS NOT NULL
                  AND EXISTS (
                      SELECT 1 FROM institutions i
                      WHERE i.id = email_queue.institution_id AND i.approval_status = 'approved'
                  )
                  {$scopeSql}
                ) ranked
                ORDER BY tenant_rank ASC, scheduled_at ASC, FIELD(priority, 'high', 'normal', 'low'), id ASC
                LIMIT {$limit}";
        $res = $conn->query($sql);
        if (!$res) {
            return ['error' => $conn->error];
        }

        $candidates = [];
        while ($row = $res->fetch_assoc()) $candidates[] = $row;

        $claimed = [];
        foreach (self::fairCandidateOrder($candidates, $limit) as $row) {
            $id = (int)$row['id'];
            $claimToken = bin2hex(random_bytes(32));
            $stmt = $conn->prepare(
                "UPDATE email_queue
                 SET status = 'processing', attempts = attempts + 1,
                     claim_token = ?, lease_expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE),
                     delivery_started_at = NULL
                 WHERE id = ?
                   AND institution_id = ?
                   AND (status = 'pending' OR (status = 'failed' AND (
                       last_error REGEXP '[[:<:]]4[0-9][0-9][[:>:]]|[[:<:]]4\\.[0-9]\\.[0-9][[:>:]]'
                       OR LOWER(last_error) REGEXP 'timeout|timed out|temporar|try again|connection (failed|closed|reset|refused)|network|socket|processing lease expired'
                   )))
                   AND attempts < 3
                   AND scheduled_at <= NOW()"
            );
            if (!$stmt) {
                continue;
            }
            $rowInstitutionId = (int)$row['institution_id'];
            $stmt->bind_param('sii', $claimToken, $id, $rowInstitutionId);
            $stmt->execute();
            $won = $stmt->affected_rows === 1;
            $stmt->close();
            if ($won) {
                $row['attempts'] = (int)$row['attempts'] + 1;
                $row['claim_token'] = $claimToken;
                $claimed[] = $row;
            }
        }

        return $claimed;
    }

    public static function fairCandidateOrder(array $rows, int $limit): array
    {
        $limit = max(1, $limit);
        $buckets = [];
        $tenantOrder = [];
        foreach ($rows as $row) {
            $tenant = (int)($row['institution_id'] ?? 0);
            if (!isset($buckets[$tenant])) {
                $buckets[$tenant] = [];
                $tenantOrder[] = $tenant;
            }
            $buckets[$tenant][] = $row;
        }

        $ordered = [];
        do {
            $added = false;
            foreach ($tenantOrder as $tenant) {
                if (!$buckets[$tenant]) continue;
                $ordered[] = array_shift($buckets[$tenant]);
                $added = true;
                if (count($ordered) >= $limit) break 2;
            }
        } while ($added);
        return $ordered;
    }

    public static function retryDelayMinutes(int $attempts): int
    {
        return min(60, 2 ** max(1, $attempts));
    }

    public static function isRetryableFailure(?string $error): bool
    {
        $error = strtolower(trim((string)$error));
        if ($error === '') {
            return false;
        }
        if (preg_match('/\b4\d\d\b|\b4\.\d\.\d\b/', $error)) {
            return true;
        }
        return (bool)preg_match('/timeout|timed out|temporar|try again|connection (failed|closed|reset|refused)|network|socket|processing lease expired/', $error);
    }

    public static function failureState(?string $error, int $attempts): string
    {
        return $attempts < 3 && self::isRetryableFailure($error) ? 'failed' : 'dead_letter';
    }

    public static function reconcileUncertain(
        mysqli $conn,
        int $institutionId,
        string $messageId,
        string $outcome,
        ?string $providerMessageId,
        string $evidence,
        string $operatorEmail
    ): array {
        $allowed = ['provider_accepted', 'delivered', 'bounced', 'dead_letter'];
        $providerMessageId = substr(trim((string)$providerMessageId), 0, 255) ?: null;
        $safeEvidence = MailLogger::safeErrorMessage($evidence);
        if ($institutionId <= 0
            || !preg_match('/^[a-f0-9-]{36}$/i', $messageId)
            || !in_array($outcome, $allowed, true)
            || strlen((string)$safeEvidence) < 20
            || !filter_var($operatorEmail, FILTER_VALIDATE_EMAIL)
            || (in_array($outcome, ['provider_accepted', 'delivered', 'bounced'], true) && $providerMessageId === null)) {
            return ['success' => false, 'message' => 'Valid tenant, outcome, provider evidence, and operator identity are required.'];
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare(
                "SELECT * FROM email_queue
                 WHERE institution_id = ? AND message_id = ? AND status = 'uncertain'
                 LIMIT 1 FOR UPDATE"
            );
            if (!$stmt) throw new RuntimeException('Uncertain email could not be loaded.');
            $stmt->bind_param('is', $institutionId, $messageId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$row) throw new RuntimeException('The message is not an uncertain email owned by this institution.');

            $positive = in_array($outcome, ['provider_accepted', 'delivered'], true);
            $accepted = $positive ? 1 : 0;
            $delivered = $outcome === 'delivered' ? 1 : 0;
            $bounced = $outcome === 'bounced' ? 1 : 0;
            $error = $positive ? null : $safeEvidence;
            $deadLetterReason = $outcome === 'dead_letter' ? $safeEvidence : null;
            $stmt = $conn->prepare(
                "UPDATE email_queue
                 SET status = ?, provider_message_id = COALESCE(?, provider_message_id),
                     last_error = ?, dead_letter_reason = ?,
                     sent_at = IF(?, COALESCE(sent_at, NOW()), sent_at),
                     accepted_at = IF(?, COALESCE(accepted_at, NOW()), accepted_at),
                     delivered_at = IF(?, COALESCE(delivered_at, NOW()), delivered_at),
                     bounced_at = IF(?, COALESCE(bounced_at, NOW()), bounced_at),
                     claim_token = NULL, lease_expires_at = NULL
                 WHERE id = ? AND status = 'uncertain'"
            );
            $queueId = (int)$row['id'];
            $stmt->bind_param(
                'ssssiiiii',
                $outcome,
                $providerMessageId,
                $error,
                $deadLetterReason,
                $positive,
                $accepted,
                $delivered,
                $bounced,
                $queueId
            );
            $stmt->execute();
            if ($stmt->affected_rows !== 1) throw new RuntimeException('Uncertain email state changed before reconciliation.');
            $stmt->close();

            $providerStatus = $outcome;
            $stmt = $conn->prepare(
                "UPDATE email_logs
                 SET status = ?, provider_status = ?, provider_message_id = COALESCE(?, provider_message_id),
                     error_message = ?, sent_at = IF(?, COALESCE(sent_at, NOW()), sent_at),
                     delivered_at = IF(?, COALESCE(delivered_at, NOW()), delivered_at),
                     bounced_at = IF(?, COALESCE(bounced_at, NOW()), bounced_at)
                 WHERE institution_id = ? AND message_id = ?"
            );
            if (!$stmt) throw new RuntimeException('Email audit could not be reconciled.');
            $stmt->bind_param(
                'ssssiiiis',
                $outcome,
                $providerStatus,
                $providerMessageId,
                $error,
                $positive,
                $delivered,
                $bounced,
                $institutionId,
                $messageId
            );
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare(
                "UPDATE email_delivery_attempts
                 SET state = ?, provider_message_id = COALESCE(?, provider_message_id),
                     safe_error = ?, completed_at = NOW()
                 WHERE institution_id = ? AND message_id = ? AND state IN ('processing', 'uncertain')
                 ORDER BY id DESC LIMIT 1"
            );
            if (!$stmt) throw new RuntimeException('Delivery attempt could not be reconciled.');
            $stmt->bind_param('sssis', $outcome, $providerMessageId, $error, $institutionId, $messageId);
            $stmt->execute();
            $stmt->close();

            if ($positive) {
                self::recordBusinessAccepted($conn, $row);
            } else {
                self::recordBusinessFailure($conn, $row);
            }

            $details = "Message {$messageId} reconciled as {$outcome}; evidence: {$safeEvidence}";
            $action = 'EMAIL_UNCERTAIN_RECONCILED';
            if (!logAdminAction($conn, $institutionId, $operatorEmail, $action, $details)) {
                throw new RuntimeException('Reconciliation audit could not be written.');
            }

            $conn->commit();
            return ['success' => true, 'status' => $outcome, 'message_id' => $messageId];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => MailLogger::safeErrorMessage($e->getMessage())];
        }
    }

    public static function validateClaimForDelivery(mysqli $conn, array $row): array
    {
        $institutionId = (int)($row['institution_id'] ?? 0);
        $recipient = strtolower(trim((string)($row['recipient'] ?? '')));
        if ($institutionId <= 0 || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return ['valid' => false, 'reason' => 'Invalid tenant or recipient at delivery time.'];
        }
        if (!empty($row['is_expired'])) {
            return ['valid' => false, 'reason' => 'Queued message expired before delivery.'];
        }

        $suppression = MailSuppression::check(
            $conn,
            $institutionId,
            $recipient,
            MailSecureIntent::isIntent((string)($row['template_key'] ?? ''))
        );
        if (empty($suppression['available'])) {
            return ['valid' => false, 'reason' => 'Email suppression policy could not be verified.'];
        }
        if (!empty($suppression['suppressed'])) {
            return ['valid' => false, 'reason' => 'Recipient is suppressed from this email category.'];
        }

        $businessType = (string)($row['business_type'] ?? '');
        $ownerType = (string)($row['recipient_owner_type'] ?? '');
        $ownerId = (int)($row['recipient_owner_id'] ?? 0);
        if ($ownerType === 'user') {
            $eligibility = $businessType === 'secure_auth_verification'
                ? 'AND is_verified = 0'
                : "AND (role = 'student' OR staff_status = 'active')";
            $stmt = $conn->prepare(
                "SELECT 1 FROM users
                 WHERE id = ? AND institution_id = ? AND LOWER(email) = ? AND blocked = 0
                   {$eligibility} LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Recipient ownership could not be verified.'];
            $stmt->bind_param('iis', $ownerId, $institutionId, $recipient);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            if (!$valid) return ['valid' => false, 'reason' => 'Recipient address or account eligibility changed before delivery.'];
        } elseif ($ownerType === 'student') {
            $stmt = $conn->prepare(
                "SELECT 1 FROM students
                 WHERE id = ? AND institution_id = ? AND LOWER(email) = ?
                   AND status NOT IN ('inactive', 'suspended', 'graduated') LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Student recipient ownership could not be verified.'];
            $stmt->bind_param('iis', $ownerId, $institutionId, $recipient);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            if (!$valid) return ['valid' => false, 'reason' => 'Student address or eligibility changed before delivery.'];
        } elseif ($ownerType === 'student_guardian') {
            $stmt = $conn->prepare(
                "SELECT 1 FROM students
                 WHERE id = ? AND institution_id = ? AND LOWER(parent_email) = ?
                   AND status NOT IN ('inactive', 'suspended', 'graduated') LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Guardian recipient ownership could not be verified.'];
            $stmt->bind_param('iis', $ownerId, $institutionId, $recipient);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            if (!$valid) return ['valid' => false, 'reason' => 'Guardian address or student eligibility changed before delivery.'];
        } elseif ($ownerType !== 'external') {
            return ['valid' => false, 'reason' => 'Queued message lacks a recognized recipient owner policy.'];
        }

        $businessId = trim((string)($row['business_id'] ?? ''));
        if (($row['template_key'] ?? '') === 'scheduled_report_ready') {
            require_once __DIR__.'/../ScheduledReportService.php';
            if ($businessType !== 'snapshot' || $ownerType !== 'user' ||
                !preg_match('/^scheduled-report-([1-9][0-9]*)$/D', $businessId, $match) ||
                !ScheduledReportService::canDeliverNotice($conn, $institutionId, $ownerId, (int)$match[1])) {
                return ['valid'=>false,'reason'=>'Report access changed before delivery.'];
            }
        }
        if ($businessType === 'snapshot' && $businessId !== '') {
            return ['valid' => true];
        }
        if ($businessType === 'announcement' && ctype_digit($businessId)) {
            $announcementId = (int)$businessId;
            $stmt = $conn->prepare('SELECT 1 FROM announcements WHERE id = ? AND institution_id = ? LIMIT 1');
            if (!$stmt) return ['valid' => false, 'reason' => 'Announcement state could not be verified.'];
            $stmt->bind_param('ii', $announcementId, $institutionId);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            return $valid ? ['valid' => true] : ['valid' => false, 'reason' => 'Announcement was removed before email delivery.'];
        }
        if ($businessType === 'fee_exemption_approval' && ctype_digit($businessId) && $ownerType === 'user') {
            $exemptionId = (int)$businessId;
            $stmt = $conn->prepare("SELECT 1
                FROM fee_exemptions fe
                INNER JOIN fee_exemption_assignees fea
                    ON fea.exemption_id = fe.id AND fea.institution_id = fe.institution_id
                WHERE fe.id = ? AND fe.institution_id = ? AND fe.status = 'pending'
                  AND fea.approver_user_id = ? AND fea.assignment_status = 'pending'
                LIMIT 1");
            if (!$stmt) return ['valid' => false, 'reason' => 'Concession approval state could not be verified.'];
            $stmt->bind_param('iii', $exemptionId, $institutionId, $ownerId);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            return $valid ? ['valid' => true] : ['valid' => false, 'reason' => 'Concession approval assignment changed before delivery.'];
        }
        if ($businessType === 'fee_exemption_decision'
            && preg_match('/^(\d+):(approved|rejected)$/', $businessId, $matches)
            && in_array($ownerType, ['student', 'student_guardian'], true)) {
            $exemptionId = (int)$matches[1];
            $decision = $matches[2];
            $stmt = $conn->prepare(
                "SELECT 1 FROM fee_exemptions
                 WHERE id = ? AND institution_id = ? AND student_id = ? AND status = ? LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Concession decision could not be verified.'];
            $stmt->bind_param('iiis', $exemptionId, $institutionId, $ownerId, $decision);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            return $valid ? ['valid' => true] : ['valid' => false, 'reason' => 'Concession decision changed before delivery.'];
        }
        if ($businessType === 'fee_payment_override_otp'
            && preg_match('/^(\d+):(\d+):(\d+)$/', $businessId, $matches)
            && $ownerType === 'user') {
            $businessInstitutionId = (int)$matches[1];
            $actorUserId = (int)$matches[2];
            $invoiceId = (int)$matches[3];
            if ($businessInstitutionId !== $institutionId || $actorUserId !== $ownerId) {
                return ['valid' => false, 'reason' => 'Payment-override identity changed before delivery.'];
            }
            $stmt = $conn->prepare(
                "SELECT 1
                 FROM fee_invoices i
                 INNER JOIN users u ON u.id = ? AND u.institution_id = i.institution_id
                 WHERE i.id = ? AND i.institution_id = ?
                   AND i.status IN ('unpaid', 'partial', 'overdue')
                   AND i.total_amount > i.paid_amount
                   AND u.blocked = 0 AND u.staff_status = 'active'
                 LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Payment-override state could not be verified.'];
            $stmt->bind_param('iii', $ownerId, $invoiceId, $institutionId);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            return $valid ? ['valid' => true] : ['valid' => false, 'reason' => 'Payment-override eligibility changed before delivery.'];
        }
        if (in_array($businessType, ['fee_invoice', 'fee_invoice_bundle', 'payment_confirmation'], true)) {
            $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $businessId)), static fn(int $id): bool => $id > 0)));
            if (!$ids) return ['valid' => false, 'reason' => 'Invoice reference is missing or invalid.'];
            $idSql = implode(',', $ids);
            $condition = $businessType === 'payment_confirmation'
                ? "status <> 'cancelled' AND paid_amount > 0"
                : "status NOT IN ('paid', 'cancelled')";
            $result = $conn->query(
                "SELECT COUNT(*) AS total, SUM(CASE WHEN {$condition} THEN 1 ELSE 0 END) AS eligible
                 FROM fee_invoices WHERE institution_id = {$institutionId} AND id IN ({$idSql})"
            );
            $counts = $result ? $result->fetch_assoc() : [];
            if ((int)($counts['total'] ?? 0) !== count($ids) || (int)($counts['eligible'] ?? 0) !== count($ids)) {
                return ['valid' => false, 'reason' => 'Invoice state changed before email delivery.'];
            }
            return ['valid' => true];
        }
        if ($businessType === 'admission_form_voucher' && ctype_digit($businessId)) {
            $id = (int)$businessId;
            $stmt = $conn->prepare(
                "SELECT 1 FROM admission_form_vouchers
                 WHERE id = ? AND institution_id = ? AND status = 'paid' AND LOWER(email) = ? LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Voucher state could not be verified.'];
            $stmt->bind_param('iis', $id, $institutionId, $recipient);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            return $valid ? ['valid' => true] : ['valid' => false, 'reason' => 'Voucher or recipient state changed before delivery.'];
        }
        if (in_array($businessType, ['user_password_reset', 'staff_password_change'], true)
            && ctype_digit($businessId) && $ownerType === 'user' && $ownerId === (int)$businessId) {
            return ['valid' => true];
        }
        if ($businessType === 'email_verification'
            && ctype_digit($businessId) && $ownerType === 'user' && $ownerId === (int)$businessId) {
            $stmt = $conn->prepare(
                "SELECT 1 FROM users WHERE id = ? AND institution_id = ? AND is_verified = 1 LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Verified account state could not be checked.'];
            $stmt->bind_param('ii', $ownerId, $institutionId);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            return $valid ? ['valid' => true] : ['valid' => false, 'reason' => 'Account verification state changed before delivery.'];
        }
        if ($businessType === 'staff_password_token'
            && ctype_digit($businessId) && $ownerType === 'user' && $ownerId > 0) {
            $tokenId = (int)$businessId;
            $stmt = $conn->prepare(
                "SELECT 1 FROM staff_password_tokens
                 WHERE id = ? AND institution_id = ? AND user_id = ? AND used_at IS NOT NULL LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Password-token state could not be checked.'];
            $stmt->bind_param('iii', $tokenId, $institutionId, $ownerId);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            return $valid ? ['valid' => true] : ['valid' => false, 'reason' => 'Password-token ownership or state changed before delivery.'];
        }
        if ($businessType === 'registration_submission'
            && ctype_digit($businessId) && $ownerType === 'external') {
            $submissionId = (int)$businessId;
            $stmt = $conn->prepare(
                "SELECT 1
                 FROM reg_submissions s
                 JOIN academic_sessions sess ON sess.id = s.session_id AND sess.institution_id = ?
                 JOIN reg_submission_data d ON d.submission_id = s.id
                 WHERE s.id = ? AND s.status NOT IN ('rejected', 'withdrawn', 'duplicate')
                   AND LOWER(TRIM(d.field_value)) = ? LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Registration submission state could not be checked.'];
            $stmt->bind_param('iis', $institutionId, $submissionId, $recipient);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            return $valid ? ['valid' => true] : ['valid' => false, 'reason' => 'Registration submission or recipient changed before delivery.'];
        }
        if ($businessType === 'library_reservation' && preg_match('/^(\d+):(\d+)$/', $businessId, $matches)) {
            $id = (int)$matches[1];
            $ownerColumn = $ownerType === 'student' ? 'student_id' : ($ownerType === 'user' ? 'staff_id' : '');
            $borrowerType = $ownerType === 'student' ? 'student' : ($ownerType === 'user' ? 'staff' : '');
            if ($ownerColumn === '' || $ownerId <= 0) return ['valid' => false, 'reason' => 'Reservation recipient owner is invalid.'];
            $stmt = $conn->prepare(
                "SELECT 1 FROM library_reservations
                 WHERE id = ? AND institution_id = ?
                   AND (status = 'notifying' OR (status = 'notified' AND (expires_at IS NULL OR expires_at > NOW())))
                   AND borrower_type = ? AND {$ownerColumn} = ? LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Reservation state could not be verified.'];
            $stmt->bind_param('iisi', $id, $institutionId, $borrowerType, $ownerId);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            return $valid ? ['valid' => true] : ['valid' => false, 'reason' => 'Reservation is no longer available for this recipient.'];
        }
        if ($businessType === 'library_transaction' && ctype_digit($businessId)) {
            $id = (int)$businessId;
            $ownerColumn = $ownerType === 'student' ? 'student_id' : ($ownerType === 'user' ? 'staff_id' : '');
            $borrowerType = $ownerType === 'student' ? 'student' : ($ownerType === 'user' ? 'staff' : '');
            if ($ownerColumn === '' || $ownerId <= 0) return ['valid' => false, 'reason' => 'Library loan recipient owner is invalid.'];
            $stmt = $conn->prepare(
                "SELECT 1 FROM library_transactions
                 WHERE id = ? AND institution_id = ? AND status IN ('issued', 'overdue')
                   AND borrower_type = ? AND {$ownerColumn} = ? LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Library transaction could not be verified.'];
            $stmt->bind_param('iisi', $id, $institutionId, $borrowerType, $ownerId);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            return $valid ? ['valid' => true] : ['valid' => false, 'reason' => 'Library loan state changed before delivery.'];
        }
        if (in_array($businessType, ['student_admission', 'provisional_admission'], true) && ctype_digit($businessId)) {
            $id = (int)$businessId;
            $expectedStatus = $businessType === 'provisional_admission' ? 'pending_payment' : 'provisional';
            $stmt = $conn->prepare(
                "SELECT 1 FROM student_admissions
                 WHERE id = ? AND institution_id = ? AND status = ?
                   AND seat_reserved_until IS NOT NULL AND seat_reserved_until > NOW() LIMIT 1"
            );
            if (!$stmt) return ['valid' => false, 'reason' => 'Admission state could not be verified.'];
            $stmt->bind_param('iis', $id, $institutionId, $expectedStatus);
            $stmt->execute();
            $valid = $stmt->get_result()->num_rows === 1;
            $stmt->close();
            return $valid ? ['valid' => true] : ['valid' => false, 'reason' => 'Admission reservation changed or expired before delivery.'];
        }
        if (in_array($businessType, ['secure_auth_verification', 'secure_staff_setup', 'secure_staff_reset', 'secure_admission_approval', 'secure_admission_confirmation'], true)
            && ctype_digit($businessId) && $ownerType === 'user' && $ownerId === (int)$businessId) {
            return ['valid' => true];
        }

        return ['valid' => false, 'reason' => 'Queued message lacks a recognized business delivery policy.'];
    }

    public static function recordBusinessAccepted(?mysqli $conn, array $row): bool
    {
        if (!$conn || $conn->connect_error) return false;
        $institutionId = (int)($row['institution_id'] ?? 0);
        $type = (string)($row['business_type'] ?? '');
        $businessId = trim((string)($row['business_id'] ?? ''));
        if ($institutionId <= 0) return false;

        if (in_array($type, ['fee_invoice', 'fee_invoice_bundle', 'payment_confirmation'], true)) {
            $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $businessId)), static fn(int $id): bool => $id > 0)));
            if (!$ids) return false;
            $idSql = implode(',', $ids);
            return (bool)$conn->query("UPDATE fee_invoices SET email_sent = 1 WHERE institution_id = {$institutionId} AND id IN ({$idSql})");
        }
        if ($type === 'provisional_admission' && ctype_digit($businessId)) {
            $admissionId = (int)$businessId;
            $stmt = $conn->prepare(
                "UPDATE fee_invoices fi
                 JOIN student_admissions sa
                   ON sa.student_id = fi.student_id AND sa.institution_id = fi.institution_id
                 SET fi.email_sent = 1
                 WHERE sa.id = ? AND sa.institution_id = ? AND fi.status <> 'cancelled'"
            );
            if (!$stmt) return false;
            $stmt->bind_param('ii', $admissionId, $institutionId);
            $ok = $stmt->execute();
            $stmt->close();
            return $ok;
        }
        if ($type === 'library_transaction' && ctype_digit($businessId)) {
            $id = (int)$businessId;
            $stmt = $conn->prepare("UPDATE library_transactions SET last_reminder_sent = NOW() WHERE id = ? AND institution_id = ? AND status IN ('issued', 'overdue')");
            if (!$stmt) return false;
            $stmt->bind_param('ii', $id, $institutionId);
            $ok = $stmt->execute();
            $stmt->close();
            return $ok;
        }
        if ($type === 'library_reservation' && preg_match('/^(\d+):(\d+)$/', $businessId, $matches)) {
            $id = (int)$matches[1];
            $hours = max(1, min(720, (int)$matches[2]));
            $stateStmt = $conn->prepare("SELECT status, expires_at FROM library_reservations WHERE id = ? AND institution_id = ? LIMIT 1");
            if (!$stateStmt) return false;
            $stateStmt->bind_param('ii', $id, $institutionId);
            $stateStmt->execute();
            $state = $stateStmt->get_result()->fetch_assoc();
            $stateStmt->close();
            if (($state['status'] ?? '') === 'notified' && (empty($state['expires_at']) || strtotime((string)$state['expires_at']) > time())) {
                return true;
            }
            $stmt = $conn->prepare(
                "UPDATE library_reservations
                 SET status = 'notified', notified_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL ? HOUR)
                 WHERE id = ? AND institution_id = ? AND status = 'notifying'"
            );
            if (!$stmt) return false;
            $stmt->bind_param('iii', $hours, $id, $institutionId);
            $stmt->execute();
            $ok = $stmt->affected_rows === 1;
            $stmt->close();
            return $ok;
        }
        return in_array($type, [
            'snapshot', 'admission_form_voucher', 'student_admission',
            'user_password_reset', 'staff_password_change', 'staff_password_token',
            'email_verification', 'registration_submission',
            'fee_exemption_approval', 'fee_exemption_decision',
        ], true);
    }

    public static function recordBusinessFailure(?mysqli $conn, array $row): void
    {
        if (!$conn || $conn->connect_error) return;
        $institutionId = (int)($row['institution_id'] ?? 0);
        $type = (string)($row['business_type'] ?? '');
        $businessId = trim((string)($row['business_id'] ?? ''));
        if ($institutionId <= 0) return;
        if ($type === 'library_reservation' && preg_match('/^(\d+):\d+$/', $businessId, $matches)) {
            $id = (int)$matches[1];
            $stmt = $conn->prepare(
                "UPDATE library_reservations
                 SET status = 'waiting', notified_at = NULL, expires_at = NULL
                 WHERE id = ? AND institution_id = ? AND status = 'notifying'"
            );
            if ($stmt) {
                $stmt->bind_param('ii', $id, $institutionId);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    private static function workerLock(mysqli $conn, bool $acquire): bool
    {
        $key = self::WORKER_LOCK_SQL;
        $stmt = $conn->prepare($acquire ? "SELECT GET_LOCK($key, 0)" : "SELECT RELEASE_LOCK($key)");
        if (!$stmt) return false;
        try {
            return $stmt->execute() && (int)$stmt->get_result()->fetch_row()[0] === 1;
        } finally {
            $stmt->close();
        }
    }

    public static function acquireWorker(mysqli $conn, string $ownerToken): bool
    {
        if (!self::workerLock($conn, true)) return false;
        $stmt = $conn->prepare(
            "INSERT INTO email_worker_heartbeats
                (worker_key, owner_token, status, started_at, heartbeat_at, last_error)
             VALUES (?, ?, 'running', NOW(), NOW(), NULL)
             ON DUPLICATE KEY UPDATE owner_token = VALUES(owner_token), status = 'running',
                 started_at = NOW(), heartbeat_at = NOW(), last_error = NULL"
        );
        if (!$stmt) {
            self::workerLock($conn, false);
            return false;
        }
        $key = self::WORKER_KEY;
        $stmt->bind_param('ss', $key, $ownerToken);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) self::workerLock($conn, false);
        return $ok;
    }

    public static function requestWorkerWake(mysqli $conn, int $debounceSeconds = 5): bool
    {
        $debounceSeconds = max(1, min(60, $debounceSeconds));
        $key = self::WORKER_KEY;
        $stmt = $conn->prepare(
            "INSERT INTO email_worker_heartbeats (worker_key, status, heartbeat_at, last_wake_requested_at)
             VALUES (?, 'idle', NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                last_wake_requested_at = IF(
                    last_wake_requested_at IS NULL
                    OR last_wake_requested_at <= DATE_SUB(NOW(), INTERVAL ? SECOND),
                    NOW(), last_wake_requested_at
                )"
        );
        if (!$stmt) return false;
        $stmt->bind_param('si', $key, $debounceSeconds);
        $ok = $stmt->execute();
        $launch = $ok && $stmt->affected_rows > 0;
        $stmt->close();
        return $launch;
    }

    public static function heartbeatWorker(mysqli $conn, string $ownerToken, int $processed, ?string $error = null): void
    {
        $status = $error === null ? 'running' : 'error';
        $safeError = MailLogger::safeErrorMessage($error);
        $stmt = $conn->prepare(
            "UPDATE email_worker_heartbeats
             SET status = ?, heartbeat_at = NOW(), last_error = ?, processed_total = processed_total + ?
             WHERE worker_key = ? AND owner_token = ?"
        );
        if (!$stmt) return;
        $key = self::WORKER_KEY;
        $stmt->bind_param('ssiss', $status, $safeError, $processed, $key, $ownerToken);
        $stmt->execute();
        $stmt->close();
    }

    public static function releaseWorker(mysqli $conn, string $ownerToken, ?string $error = null): void
    {
        $status = $error === null ? 'idle' : 'error';
        $safeError = MailLogger::safeErrorMessage($error);
        $stmt = $conn->prepare(
            "UPDATE email_worker_heartbeats
             SET owner_token = NULL, status = ?, heartbeat_at = NOW(), last_finished_at = NOW(), last_error = ?
             WHERE worker_key = ? AND owner_token = ?"
        );
        if ($stmt) {
            $key = self::WORKER_KEY;
            $stmt->bind_param('ssss', $status, $safeError, $key, $ownerToken);
            $stmt->execute();
            $stmt->close();
        }
        self::workerLock($conn, false);
    }

    public static function workerHealth(mysqli $conn): array
    {
        $stmt = $conn->prepare(
            "SELECT status, started_at, heartbeat_at, last_finished_at, last_retention_at,
                    last_error, processed_total, retention_rows_total,
                    last_audit_failure_at, audit_failures_total,
                    TIMESTAMPDIFF(SECOND, heartbeat_at, NOW()) AS heartbeat_age_seconds,
                    TIMESTAMPDIFF(SECOND, last_audit_failure_at, NOW()) AS audit_failure_age_seconds
             FROM email_worker_heartbeats WHERE worker_key = ? LIMIT 1"
        );
        if (!$stmt) return ['status' => 'unavailable', 'healthy' => false];
        $key = self::WORKER_KEY;
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) return ['status' => 'never_run', 'healthy' => false];
        $age = (int)$row['heartbeat_age_seconds'];
        $auditHealthy = $row['last_audit_failure_at'] === null || (int)$row['audit_failure_age_seconds'] > 300;
        $row['last_error'] = MailLogger::safeErrorMessage($row['last_error'] ?? null);
        $row['audit_healthy'] = $auditHealthy;
        $row['healthy'] = $age <= 120 && $row['status'] !== 'error' && $auditHealthy;
        return $row;
    }

    public static function applyRetention(mysqli $conn): array
    {
        $counts = [
            'bodies_redacted' => 0,
            'queue_deleted' => 0,
            'logs_deleted' => 0,
            'attempts_deleted' => 0,
            'events_deleted' => 0,
            'tokens_deleted' => 0,
        ];
        $queries = [
            'bodies_redacted' => "UPDATE email_queue
                SET body_html = '[redacted by retention policy]'
                WHERE status = 'canceled'
                   OR (status = 'failed' AND attempts >= 3 AND updated_at < DATE_SUB(NOW(), INTERVAL 30 DAY))",
            'queue_deleted' => "DELETE FROM email_queue
                WHERE status IN ('sent', 'provider_accepted', 'delivered', 'bounced', 'canceled', 'failed', 'dead_letter', 'uncertain')
                  AND updated_at < DATE_SUB(NOW(), INTERVAL 90 DAY)",
            'logs_deleted' => "DELETE FROM email_logs
                WHERE created_at < DATE_SUB(NOW(), INTERVAL 365 DAY)",
            'attempts_deleted' => "DELETE FROM email_delivery_attempts
                WHERE started_at < DATE_SUB(NOW(), INTERVAL 365 DAY)",
            'events_deleted' => "DELETE FROM email_provider_events
                WHERE occurred_at < DATE_SUB(NOW(), INTERVAL 365 DAY)",
            'tokens_deleted' => "DELETE FROM staff_password_tokens
                WHERE expires_at < NOW()
                   OR (used_at IS NOT NULL AND used_at < DATE_SUB(NOW(), INTERVAL 30 DAY))",
        ];
        foreach ($queries as $key => $sql) {
            if (!$conn->query($sql)) {
                throw new RuntimeException('Email retention cleanup failed safely.');
            }
            $counts[$key] = max(0, $conn->affected_rows);
        }
        $total = array_sum($counts);
        $stmt = $conn->prepare(
            "UPDATE email_worker_heartbeats
             SET last_retention_at = NOW(), retention_rows_total = retention_rows_total + ?
             WHERE worker_key = ?"
        );
        if ($stmt) {
            $key = self::WORKER_KEY;
            $stmt->bind_param('is', $total, $key);
            $stmt->execute();
            $stmt->close();
        }
        return $counts;
    }

    private static function isActiveInstitution(mysqli $conn, int $institutionId): bool
    {
        $stmt = $conn->prepare("SELECT 1 FROM institutions WHERE id = ? AND approval_status = 'approved' LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $active = $stmt->get_result()->num_rows === 1;
        $stmt->close();
        return $active;
    }

    private static function validMessage(string $messageId, string $recipient, string $subject, string $templateKey, string $bodyHtml, string $priority): bool
    {
        return (bool)preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $messageId)
            && filter_var($recipient, FILTER_VALIDATE_EMAIL)
            && strlen($recipient) <= 254
            && $subject !== ''
            && strlen($subject) <= 255
            && !preg_match('/[\r\n]/', $subject)
            && (bool)preg_match('/^[a-z0-9_]{1,100}$/', $templateKey)
            && $bodyHtml !== ''
            && strlen($bodyHtml) <= self::MAX_BODY_BYTES
            && in_array($priority, ['high', 'normal', 'low'], true);
    }

    private static function nullableToken($value, int $max): ?string
    {
        $value = trim((string)$value);
        if ($value === '') return null;
        return strlen($value) <= $max && preg_match('/^[a-zA-Z0-9._-]+$/', $value) ? $value : null;
    }

    private static function nullableText($value, int $max): ?string
    {
        $value = trim((string)$value);
        return $value !== '' && strlen($value) <= $max && !preg_match('/[\r\n]/', $value) ? $value : null;
    }

    private static function nullableDateTime($value): ?string
    {
        $value = trim((string)$value);
        if ($value === '') return null;
        $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value);
        return $date && $date->format('Y-m-d H:i:s') === $value ? $value : null;
    }

}
