<?php

require_once __DIR__ . '/../SmtpClient.php';
require_once __DIR__ . '/../url_helpers.php';
require_once __DIR__ . '/MailConfig.php';
require_once __DIR__ . '/MailLogger.php';
require_once __DIR__ . '/MailQueue.php';
require_once __DIR__ . '/MailTemplate.php';
require_once __DIR__ . '/MailSuppression.php';

class MailService
{
    private const MAX_RENDERED_BODY_BYTES = 1048576;
    private static function db(): ?mysqli
    {
        global $conn;
        return ($conn instanceof mysqli && !$conn->connect_error) ? $conn : null;
    }

    private static function institutionId(?int $institutionId = null): ?int
    {
        if ($institutionId !== null && $institutionId > 0) {
            return $institutionId;
        }
        if (session_status() !== PHP_SESSION_NONE && !empty($_SESSION['institution_id'])) {
            return (int)$_SESSION['institution_id'];
        }
        return null;
    }

    private static function institutionName(?int $institutionId = null): string
    {
        $sessionInstitutionId = session_status() !== PHP_SESSION_NONE
            ? (int)($_SESSION['institution_id'] ?? 0)
            : 0;
        if (($institutionId === null || $institutionId === $sessionInstitutionId)
            && isset($_SESSION['institution_cache']['institution_name'])) {
            return (string)$_SESSION['institution_cache']['institution_name'];
        }

        $conn = self::db();
        $institutionId = self::institutionId($institutionId);
        if ($conn && $institutionId) {
            $stmt = $conn->prepare("SELECT institution_name FROM institutions WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('i', $institutionId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!empty($row['institution_name'])) {
                    return $row['institution_name'];
                }
            }
        }

        return MailConfig::value('MAIL_FROM_NAME', 'ScholarAIMS');
    }

    private static function mailer(): SmtpClient
    {
        $smtp = MailConfig::smtp();
        $mailer = new SmtpClient($smtp['host'], $smtp['port'], $smtp['user'], $smtp['pass'], $smtp['timeout']);
        $mailer->setFrom($smtp['from'], $smtp['from_name']);
        return $mailer;
    }

    public static function getAppBaseUrl(string $path = ''): string
    {
        $configured = MailConfig::value('APP_URL', MailConfig::value('PUBLIC_APP_URL'));
        return getAbsoluteAppBaseUrl($path, $configured);
    }

    public static function sendTemplate(?int $institutionId, string $to, string $templateKey, array $data = [], ?string $channel = null, string $priority = 'normal', array $context = []): bool
    {
        return !empty(self::sendTemplateResult($institutionId, $to, $templateKey, $data, $channel, $priority, $context)['accepted']);
    }

    public static function sendTemplateResult(?int $institutionId, string $to, string $templateKey, array $data = [], ?string $channel = null, string $priority = 'normal', array $context = []): array
    {
        $institutionId = self::institutionId($institutionId);
        $data['institution_name'] = $data['institution_name'] ?? self::institutionName($institutionId);
        $subject = $data['subject'] ?? $templateKey;
        $html = '';
        $messageId = MailLogger::newMessageId();
        $startedAudit = false;
        $attemptId = 0;
        $transactionalOutbox = !empty($context['transactional_outbox']);
        $idempotentSync = !$transactionalOutbox
            && MailConfig::mode() === 'sync'
            && trim((string)($context['idempotency_key'] ?? '')) !== '';

        try {
            if (!$institutionId) {
                throw new InvalidArgumentException('Institution ownership is required for application email.');
            }
            if (self::requiresSecureIntent($templateKey)) {
                throw new InvalidArgumentException('This security email must use a delivery-time secure intent.');
            }
            $override = null;
            $conn = self::db();
            if ($conn && $institutionId) {
                $override = MailTemplate::overrides($conn, $institutionId)[$templateKey] ?? null;
            }
            $rendered = MailTemplate::render($templateKey, $data, $override);
            $subject = $rendered['subject'];
            $html = $rendered['html'];

            if ($subject === '' || strlen($subject) > 255 || preg_match('/[\r\n]/', $subject)) {
                throw new InvalidArgumentException('Rendered email subject is invalid or exceeds 255 bytes.');
            }
            if ($html === '' || strlen($html) > self::MAX_RENDERED_BODY_BYTES) {
                throw new InvalidArgumentException('Rendered email body exceeds the 1 MiB delivery limit.');
            }
            if (!preg_match('/^[a-z0-9_]{1,100}$/', $templateKey)) {
                throw new InvalidArgumentException('Email template key is invalid.');
            }

            if (!filter_var($to, FILTER_VALIDATE_EMAIL) || strlen($to) > 254) {
                throw new InvalidArgumentException('Invalid recipient email.');
            }

            if (!MailConfig::isEnabled($channel)) {
                $audit = MailLogger::log(self::db(), [
                    'message_id' => $messageId,
                    'institution_id' => $institutionId,
                    'recipient' => $to,
                    'subject' => $subject,
                    'template_key' => $templateKey,
                    'status' => 'skipped',
                    'error_message' => 'SMTP disabled for ' . ($channel ?: 'global'),
                ]);
                return self::deliveryResult('skipped', false, 'SMTP disabled for ' . ($channel ?: 'global'), $messageId, $audit, $channel);
            }

            if (MailConfig::mode() === 'log') {
                $audit = MailLogger::log(self::db(), [
                    'message_id' => $messageId,
                    'institution_id' => $institutionId,
                    'recipient' => $to,
                    'subject' => $subject,
                    'template_key' => $templateKey,
                    'status' => 'simulated',
                    'error_message' => 'MAIL_MODE=log',
                ]);
                return self::deliveryResult('simulated', false, 'MAIL_MODE=log', $messageId, $audit, $channel);
            }

            $configurationErrors = MailConfig::smtpValidationErrors();
            if ($configurationErrors) {
                throw new RuntimeException('SMTP transport configuration is incomplete or invalid: ' . implode(', ', $configurationErrors));
            }

            if ($transactionalOutbox && self::requiresImmediateDelivery($templateKey)) {
                throw new RuntimeException('Expiring security email cannot be staged with a rendered transactional payload.');
            }

            $suppression = MailSuppression::check($conn, $institutionId, $to, self::requiresImmediateDelivery($templateKey));
            if (empty($suppression['available'])) {
                throw new RuntimeException('Email suppression policy could not be verified.');
            }
            if (!empty($suppression['suppressed'])) {
                $audit = MailLogger::log($conn, [
                    'message_id' => $messageId,
                    'institution_id' => $institutionId,
                    'recipient' => $to,
                    'subject' => $subject,
                    'template_key' => $templateKey,
                    'status' => 'skipped',
                    'error_message' => 'Recipient is suppressed from this email category.',
                ]);
                return self::deliveryResult('suppressed', false, 'Recipient is suppressed from this email category.', $messageId, $audit, $channel);
            }

            if ((MailConfig::mode() === 'queue' || ($transactionalOutbox && MailConfig::mode() === 'sync') || $idempotentSync)
                && !self::requiresImmediateDelivery($templateKey)) {
                $context = self::normalizeQueueContext(self::db(), $institutionId, $to, $messageId, $context);
                $queueResult = MailQueue::enqueueResult(self::db(), [
                    'message_id' => $messageId,
                    'institution_id' => $institutionId,
                    'recipient' => $to,
                    'subject' => $subject,
                    'template_key' => $templateKey,
                    'body_html' => $html,
                    'priority' => $priority,
                    'channel' => $channel ?: 'GENERAL',
                    'policy_version' => 'v1',
                    'business_type' => $context['business_type'] ?? null,
                    'business_id' => $context['business_id'] ?? null,
                    'recipient_owner_type' => $context['recipient_owner_type'] ?? null,
                    'recipient_owner_id' => $context['recipient_owner_id'] ?? null,
                    'idempotency_key' => $context['idempotency_key'] ?? null,
                    'expires_at' => $context['expires_at'] ?? null,
                ]);
                $queued = !empty($queueResult['accepted']);
                $messageId = (string)($queueResult['message_id'] ?? $messageId);

                $audit = MailLogger::log(self::db(), [
                    'message_id' => $messageId,
                    'institution_id' => $institutionId,
                    'recipient' => $to,
                    'subject' => $subject,
                    'template_key' => $templateKey,
                    'status' => $queued ? 'queued' : 'failed',
                    'error_message' => $queued ? null : 'email_queue table unavailable',
                ]);

                if ($queued && !$transactionalOutbox && !$idempotentSync) {
                    self::triggerQueueWorker();
                }

                $queueStatus = $queued ? (string)($queueResult['status'] ?? 'queued') : 'failed';
                $delivery = self::deliveryResult($queueStatus, $queued, $queued ? null : 'email_queue table unavailable', $messageId, $queued || $audit, $channel);
                return $idempotentSync && $queued
                    ? self::dispatchStagedResult($institutionId, $delivery)
                    : $delivery;
            }

            $startedAudit = MailLogger::log(self::db(), [
                'message_id' => $messageId,
                'institution_id' => $institutionId,
                'recipient' => $to,
                'subject' => $subject,
                'template_key' => $templateKey,
                'status' => 'processing',
                'error_message' => null,
            ]);
            if (!$startedAudit) {
                return self::deliveryResult('failed', false, 'Email audit persistence is unavailable; delivery was not attempted.', $messageId, false, $channel);
            }

            $attemptId = MailLogger::startAttempt(self::db(), $messageId, $institutionId, 1);
            if ($attemptId <= 0) {
                MailLogger::transition(self::db(), $messageId, $institutionId, 'failed', 'Email attempt persistence is unavailable.');
                return self::deliveryResult('failed', false, 'Email attempt persistence is unavailable; delivery was not attempted.', $messageId, false, $channel);
            }

            $result = self::mailer()->send($to, $subject, $html, true, $messageId);
            $success = !empty($result['success']);
            $acceptedStatus = MailConfig::deliveryTrackingMode() === 'webhook' ? 'provider_accepted' : 'sent';
            $result['tracking_mode'] = MailConfig::deliveryTrackingMode();
            $error = $success ? null : MailLogger::safeErrorMessage($result['message'] ?? 'SMTP send failed');
            MailLogger::finishAttempt(self::db(), $attemptId, $success ? $acceptedStatus : 'failed', $result, $error);
            if ($success && !empty($context['business_type'])) {
                MailQueue::recordBusinessAccepted(self::db(), [
                    'institution_id' => $institutionId,
                    'business_type' => $context['business_type'],
                    'business_id' => $context['business_id'] ?? null,
                ]);
            }

            $audit = MailLogger::transition(
                self::db(),
                $messageId,
                $institutionId,
                $success ? $acceptedStatus : 'failed',
                $error,
                $result
            );

            if ($success && !$audit) {
                return self::deliveryResult('provider_accepted_unlogged', true, 'Provider accepted the message but audit persistence failed.', $messageId, false, $channel, $result['provider_message_id'] ?? null);
            }
            return self::deliveryResult($success ? $acceptedStatus : 'failed', $success, $error, $messageId, $audit, $channel, $result['provider_message_id'] ?? null);
        } catch (Throwable $e) {
            $terminalStatus = $e instanceof SmtpDeliveryUncertainException ? 'uncertain' : 'failed';
            $failureTransport = $e instanceof SmtpCommandException && $e->responseCode() !== null
                ? ['response_code' => $e->responseCode()]
                : [];
            if ($attemptId > 0) {
                MailLogger::finishAttempt(self::db(), $attemptId, $terminalStatus, $failureTransport, $e->getMessage());
            }
            $audit = $startedAudit
                ? MailLogger::transition(self::db(), $messageId, (int)$institutionId, $terminalStatus, $e->getMessage())
                : MailLogger::log(self::db(), [
                    'message_id' => $messageId,
                    'institution_id' => $institutionId,
                    'recipient' => $to,
                    'subject' => $subject,
                    'template_key' => $templateKey,
                    'status' => $terminalStatus,
                    'error_message' => MailLogger::safeErrorMessage($e->getMessage()),
                ]);
            $safeError = MailLogger::safeErrorMessage($e->getMessage()) ?? 'Mail delivery failed.';
            error_log('MailService Error: ' . $safeError);
            return self::deliveryResult($terminalStatus, false, $safeError, $messageId, $audit, $channel);
        }
    }

    public static function stageSecureIntentResult(int $institutionId, string $to, string $intentType, int $userId): array
    {
        $templateKey = MailSecureIntent::templateKey($intentType);
        $messageId = MailLogger::newMessageId();
        $businessTypes = [
            'auth_verify' => 'secure_auth_verification',
            'staff_credentials' => 'secure_staff_setup',
            'staff_password_reset' => 'secure_staff_reset',
            'admission_approved' => 'secure_admission_approval',
            'admission_confirmed' => 'secure_admission_confirmation',
        ];
        if ($institutionId <= 0 || $userId <= 0 || $templateKey === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return self::deliveryResult('failed', false, 'Secure email intent is invalid.', $messageId, false, 'AUTH_SEC');
        }
        if (!MailConfig::isEnabled('AUTH_SEC')) {
            $audit = MailLogger::log(self::db(), [
                'message_id' => $messageId,
                'institution_id' => $institutionId,
                'recipient' => $to,
                'subject' => 'Secure account notification',
                'template_key' => $templateKey,
                'status' => 'skipped',
                'error_message' => 'SMTP disabled for AUTH_SEC',
            ]);
            return self::deliveryResult('skipped', false, 'SMTP disabled for AUTH_SEC', $messageId, $audit, 'AUTH_SEC');
        }
        if (MailConfig::mode() === 'log') {
            $audit = MailLogger::log(self::db(), [
                'message_id' => $messageId,
                'institution_id' => $institutionId,
                'recipient' => $to,
                'subject' => 'Secure account notification',
                'template_key' => $templateKey,
                'status' => 'simulated',
                'error_message' => 'MAIL_MODE=log',
            ]);
            return self::deliveryResult('simulated', false, 'MAIL_MODE=log', $messageId, $audit, 'AUTH_SEC');
        }
        $configurationErrors = MailConfig::smtpValidationErrors();
        if ($configurationErrors) {
            return self::deliveryResult('failed', false, 'SMTP transport configuration is incomplete or invalid: ' . implode(', ', $configurationErrors), $messageId, false, 'AUTH_SEC');
        }

        $suppression = MailSuppression::check(self::db(), $institutionId, $to, true);
        if (empty($suppression['available']) || !empty($suppression['suppressed'])) {
            return self::deliveryResult('suppressed', false, 'Recipient is suppressed from essential email.', $messageId, false, 'AUTH_SEC');
        }

        $queue = MailQueue::enqueueResult(self::db(), [
            'message_id' => $messageId,
            'institution_id' => $institutionId,
            'recipient' => strtolower(trim($to)),
            'subject' => 'Secure account notification',
            'template_key' => $templateKey,
            'body_html' => '[secure delivery intent; token generated at delivery time]',
            'priority' => 'high',
            'channel' => 'AUTH_SEC',
            'policy_version' => 'secure-intent-v1',
            'business_type' => $businessTypes[$intentType],
            'business_id' => (string)$userId,
            'recipient_owner_type' => 'user',
            'recipient_owner_id' => $userId,
            'expires_at' => gmdate('Y-m-d H:i:s', time() + 86400),
        ]);
        $queued = !empty($queue['accepted']);
        $audit = MailLogger::log(self::db(), [
            'message_id' => $messageId,
            'institution_id' => $institutionId,
            'recipient' => $to,
            'subject' => 'Secure account notification',
            'template_key' => $templateKey,
            'status' => $queued ? 'queued' : 'failed',
            'error_message' => $queued ? null : 'Secure email intent could not be persisted.',
        ]);
        return self::deliveryResult($queued ? 'queued' : 'failed', $queued, $queued ? null : 'Secure email intent could not be persisted.', $messageId, $queued || $audit, 'AUTH_SEC');
    }

    private static function deliveryResult(
        string $status,
        bool $accepted,
        ?string $message = null,
        ?string $messageId = null,
        bool $auditRecorded = false,
        ?string $channel = null,
        ?string $providerMessageId = null
    ): array
    {
        $retryable = !$accepted && MailQueue::isRetryableFailure($message);
        $errorCode = match ($status) {
            'provider_accepted_unlogged' => 'audit_persistence_failed',
            'uncertain' => 'delivery_uncertain',
            'skipped' => 'delivery_disabled',
            'failed' => $retryable ? 'transient_transport_failure' : 'delivery_failed',
            default => null,
        };

        return [
            'status' => $status,
            'accepted' => $accepted,
            'mode' => MailConfig::mode(),
            'channel' => strtoupper($channel ?: 'GENERAL'),
            'retryable' => $retryable,
            'message' => $message,
            'message_id' => $messageId,
            'provider_message_id' => $providerMessageId,
            'error_code' => $errorCode,
            'audit_recorded' => $auditRecorded,
        ];
    }

    private static function requiresImmediateDelivery(string $templateKey): bool
    {
        return in_array($templateKey, [
            'auth_verify',
            'session_delete_otp',
            'backup_restore_otp',
            'student_permanent_delete_otp',
            'lifecycle_transfer_fee_override_otp',
            'fee_payment_override_otp',
            'student_email_change_otp',
            'admission_approved',
            'admission_confirmed',
            'staff_credentials',
            'staff_password_reset',
        ], true);
    }

    private static function databaseExpiry(int $seconds): string
    {
        $conn = self::db();
        if (!$conn) {
            throw new RuntimeException('Database clock is unavailable for expiring email.');
        }
        $stmt = $conn->prepare(
            "SELECT DATE_FORMAT(DATE_ADD(NOW(), INTERVAL ? SECOND), '%Y-%m-%d %H:%i:%s') AS expires_at"
        );
        if (!$stmt) {
            throw new RuntimeException('Database clock query could not be prepared.');
        }
        $stmt->bind_param('i', $seconds);
        $stmt->execute();
        $expiresAt = (string)($stmt->get_result()->fetch_assoc()['expires_at'] ?? '');
        $stmt->close();
        if ($expiresAt === '') {
            throw new RuntimeException('Database clock query returned no expiry.');
        }
        return $expiresAt;
    }

    private static function requiresSecureIntent(string $templateKey): bool
    {
        return in_array($templateKey, [
            'auth_verify',
            'admission_approved',
            'admission_confirmed',
            'staff_credentials',
            'staff_password_reset',
        ], true);
    }

    private static function secureIntentForRecipient(?int $institutionId, string $email, string $intentType): array
    {
        $institutionId = self::institutionId($institutionId);
        $conn = self::db();
        if (!$conn || !$institutionId || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return self::deliveryResult('failed', false, 'Secure email recipient ownership is invalid.', null, false, 'AUTH_SEC');
        }
        $stmt = $conn->prepare(
            'SELECT id FROM users WHERE institution_id = ? AND LOWER(email) = LOWER(?) AND blocked = 0 LIMIT 2'
        );
        if (!$stmt) {
            return self::deliveryResult('failed', false, 'Secure email recipient lookup is unavailable.', null, false, 'AUTH_SEC');
        }
        $stmt->bind_param('is', $institutionId, $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $userId = $result->num_rows === 1 ? (int)($result->fetch_assoc()['id'] ?? 0) : 0;
        $stmt->close();
        if ($userId <= 0) {
            return self::deliveryResult('failed', false, 'Secure email recipient is unavailable.', null, false, 'AUTH_SEC');
        }
        return self::dispatchStagedResult(
            $institutionId,
            self::stageSecureIntentResult($institutionId, $email, $intentType, $userId)
        );
    }

    private static function normalizeQueueContext(?mysqli $conn, int $institutionId, string $recipient, string $messageId, array $context): array
    {
        if (empty($context['business_type'])) {
            $context['business_type'] = 'snapshot';
            $context['business_id'] = $messageId;
        }
        if (!empty($context['recipient_owner_type'])) {
            return $context;
        }

        $matches = [];
        if ($conn && !$conn->connect_error) {
            $stmt = $conn->prepare(
                "SELECT id FROM users
                 WHERE institution_id = ? AND LOWER(email) = LOWER(?)
                   AND blocked = 0 AND (role = 'student' OR staff_status = 'active')
                 ORDER BY id LIMIT 2"
            );
            if ($stmt) {
                $stmt->bind_param('is', $institutionId, $recipient);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) $matches[] = ['type' => 'user', 'id' => (int)$row['id']];
                $stmt->close();
            }
            if (!$matches) {
                $stmt = $conn->prepare(
                    "SELECT id FROM students
                     WHERE institution_id = ? AND LOWER(email) = LOWER(?)
                       AND status NOT IN ('inactive', 'suspended', 'graduated')
                     ORDER BY id LIMIT 2"
                );
                if ($stmt) {
                    $stmt->bind_param('is', $institutionId, $recipient);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) $matches[] = ['type' => 'student', 'id' => (int)$row['id']];
                    $stmt->close();
                }
            }
            if (!$matches) {
                $stmt = $conn->prepare(
                    "SELECT id FROM students
                     WHERE institution_id = ? AND LOWER(parent_email) = LOWER(?)
                       AND status NOT IN ('inactive', 'suspended', 'graduated')
                     ORDER BY id LIMIT 2"
                );
                if ($stmt) {
                    $stmt->bind_param('is', $institutionId, $recipient);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) $matches[] = ['type' => 'student_guardian', 'id' => (int)$row['id']];
                    $stmt->close();
                }
            }
        }

        if (count($matches) === 1) {
            $context['recipient_owner_type'] = $matches[0]['type'];
            $context['recipient_owner_id'] = $matches[0]['id'];
        } elseif (count($matches) > 1) {
            $context['recipient_owner_type'] = 'ambiguous';
        } else {
            $context['recipient_owner_type'] = 'external';
        }
        return $context;
    }

    /**
     * Explicit transport diagnostic. This intentionally tests SMTP directly,
     * regardless of queue mode, while retaining tenant ownership and audit.
     */
    public static function sendTransportDiagnostic(int $institutionId, string $to): array
    {
        $messageId = MailLogger::newMessageId();
        $subject = 'ScholarAIMS SMTP transport diagnostic - ' . date('Y-m-d H:i');
        $error = null;
        $success = false;
        $startedAudit = false;
        $attemptId = 0;
        $terminalStatus = 'failed';
        $result = [];

        try {
            if ($institutionId <= 0 || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('A valid institution and diagnostic recipient are required.');
            }
            if (!MailConfig::isEnabled()) {
                throw new RuntimeException('SMTP is disabled in settings.');
            }
            if (MailConfig::smtpValidationErrors()) {
                throw new RuntimeException('SMTP transport configuration is incomplete or invalid.');
            }
            $startedAudit = MailLogger::log(self::db(), [
                'message_id' => $messageId,
                'institution_id' => $institutionId,
                'recipient' => $to,
                'subject' => $subject,
                'template_key' => 'smtp_transport_diagnostic',
                'status' => 'processing',
                'error_message' => null,
            ]);
            if (!$startedAudit) {
                throw new RuntimeException('Email audit persistence is unavailable; diagnostic was not attempted.');
            }
            $attemptId = MailLogger::startAttempt(self::db(), $messageId, $institutionId, 1);
            if ($attemptId <= 0) {
                throw new RuntimeException('Email attempt persistence is unavailable; diagnostic was not attempted.');
            }
            $result = self::mailer()->send(
                $to,
                $subject,
                '<p>This is a ScholarAIMS SMTP transport diagnostic.</p>',
                true,
                $messageId
            );
            $success = !empty($result['success']);
            $error = $success ? null : MailLogger::safeErrorMessage($result['message'] ?? 'SMTP diagnostic failed.');
            MailLogger::finishAttempt(self::db(), $attemptId, $success ? 'provider_accepted' : 'failed', $result, $error);
        } catch (Throwable $e) {
            $terminalStatus = $e instanceof SmtpDeliveryUncertainException ? 'uncertain' : 'failed';
            $error = MailLogger::safeErrorMessage($e->getMessage()) ?? 'SMTP diagnostic failed.';
            if ($attemptId > 0) {
                $failureTransport = $e instanceof SmtpCommandException && $e->responseCode() !== null
                    ? ['response_code' => $e->responseCode()]
                    : [];
                MailLogger::finishAttempt(self::db(), $attemptId, $terminalStatus, $failureTransport, $error);
            }
        }

        $audit = $startedAudit
            ? MailLogger::transition(
                self::db(),
                $messageId,
                $institutionId,
                $success ? 'provider_accepted' : $terminalStatus,
                $error,
                $result
            )
            : MailLogger::log(self::db(), [
                'message_id' => $messageId,
                'institution_id' => $institutionId,
                'recipient' => $to,
                'subject' => $subject,
                'template_key' => 'smtp_transport_diagnostic',
                'status' => $success ? 'provider_accepted' : $terminalStatus,
                'error_message' => $error,
                'provider_status' => $success ? 'provider_accepted' : null,
                'provider_message_id' => $result['provider_message_id'] ?? null,
            ]);

        if ($success && !$audit) {
            return self::deliveryResult('provider_accepted_unlogged', true, 'Provider accepted the diagnostic but its audit record could not be saved.', $messageId, false, 'DIAGNOSTIC', $result['provider_message_id'] ?? null);
        }
        return self::deliveryResult($success ? 'provider_accepted' : $terminalStatus, $success, $error, $messageId, $audit, 'DIAGNOSTIC', $result['provider_message_id'] ?? null);
    }

    public static function queueTemplate(?int $institutionId, string $to, string $templateKey, array $data = [], ?string $channel = null, string $priority = 'high', array $context = []): bool
    {
        return !empty(self::sendTemplateResult($institutionId, $to, $templateKey, $data, $channel, $priority, $context)['accepted']);
    }

    public static function dispatchStagedResult(int $institutionId, array $delivery): array
    {
        if (empty($delivery['message_id'])) {
            return $delivery;
        }
        $deliveryStatus = (string)($delivery['status'] ?? '');
        if ($deliveryStatus !== 'queued') {
            return $delivery;
        }
        $messageId = (string)$delivery['message_id'];
        try {
            if (MailConfig::mode() === 'queue') {
                self::triggerQueueWorker();
                return $delivery;
            }
            if (MailConfig::mode() !== 'sync') {
                return $delivery;
            }

            $conn = self::db();
            if (!$conn) {
                return self::deliveryResult('failed', false, 'Database connection is unavailable.', $messageId, false, $delivery['channel'] ?? null);
            }
            MailQueue::processPending($conn, 1, $institutionId, $messageId, true);
            $stmt = $conn->prepare(
                'SELECT status, channel, provider_message_id, last_error FROM email_queue WHERE institution_id = ? AND message_id = ? LIMIT 1'
            );
            if (!$stmt) {
                return self::deliveryResult('failed', false, 'Staged delivery state could not be loaded.', $messageId, false, $delivery['channel'] ?? null);
            }
            $stmt->bind_param('is', $institutionId, $messageId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc() ?: [];
            $stmt->close();
            $status = (string)($row['status'] ?? 'failed');
            return self::deliveryResult(
                $status,
                in_array($status, ['queued', 'provider_accepted', 'sent', 'delivered'], true),
                $row['last_error'] ?? null,
                $messageId,
                true,
                $row['channel'] ?? ($delivery['channel'] ?? null),
                $row['provider_message_id'] ?? null
            );
        } catch (Throwable $e) {
            error_log('Staged email dispatch failed after business commit for message ' . $messageId . '; durable queue state retained.');
            return $delivery;
        }
    }

    private static function triggerQueueWorker(): bool
    {
        $conn = self::db();
        if (!$conn) return false;
        if (!function_exists('exec')) {
            error_log('Email queue on-demand wake is unavailable because PHP exec() is disabled; the scheduled worker will process pending mail.');
            return false;
        }
        if (!MailQueue::requestWorkerWake($conn)) return true;

        $worker = realpath(__DIR__ . '/../../tools/run_email_queue_worker.php');
        if (!$worker) {
            error_log('Email queue worker script is unavailable.');
            return false;
        }

        $php = PHP_BINARY;
        if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
            $output = [];
            $exitCode = 0;
            @exec('schtasks /Run /TN "ScholarAIMS Email Queue Worker"', $output, $exitCode);
            if ($exitCode !== 0) {
                error_log('Email queue worker scheduled-task wake failed with exit code ' . $exitCode . '.');
            }
            return $exitCode === 0;
        }

        $output = [];
        $exitCode = 0;
        @exec(escapeshellarg($php) . ' ' . escapeshellarg($worker) . ' 50 --daemon > /dev/null 2>&1 &', $output, $exitCode);
        if ($exitCode !== 0) {
            error_log('Email queue worker launch failed with exit code ' . $exitCode . '.');
        }
        return $exitCode === 0;
    }

    public static function wakeQueueWorker(): bool
    {
        if (MailConfig::isEnabled() && MailConfig::mode() === 'queue') {
            return self::triggerQueueWorker();
        }
        return false;
    }

    public static function sendVerificationLink($email, $token, ?int $institutionId = null): bool
    {
        return !empty(self::secureIntentForRecipient($institutionId, (string)$email, 'auth_verify')['accepted']);
    }

    public static function sendWelcomeEmail($email, $name, ?int $institutionId = null): bool
    {
        return !empty(self::sendWelcomeEmailResult($email, $name, $institutionId)['accepted']);
    }

    public static function sendWelcomeEmailResult($email, $name, ?int $institutionId = null, array $context = []): array
    {
        if (!$institutionId) return self::deliveryResult('failed', false, 'Institution ownership is required for application email.', null, false, 'AUTH_SEC');
        return self::sendTemplateResult($institutionId, $email, 'welcome', [
            'name' => $name,
            'login_url' => self::getAppBaseUrl('auth/login.php'),
        ], 'AUTH_SEC', 'normal', $context);
    }

    public static function sendPasswordResetOTP($email, $otp, ?int $institutionId = null): bool
    {
        return !empty(self::sendPasswordResetOTPResult($email, $otp, $institutionId)['accepted']);
    }

    public static function sendPasswordResetOTPResult($email, $otp, ?int $institutionId = null, array $context = []): array
    {
        if (!$institutionId) return self::deliveryResult('failed', false, 'Institution ownership is required for application email.', null, false, 'AUTH_SEC');
        $context['expires_at'] = $context['expires_at'] ?? self::databaseExpiry(300);
        return self::sendTemplateResult($institutionId, $email, 'password_reset_otp', [
            'otp' => $otp,
            'expires_in' => '5 minutes',
        ], 'AUTH_SEC', 'high', $context);
    }

    public static function queuePasswordResetOTP($email, $otp, ?int $institutionId = null): bool
    {
        return self::sendPasswordResetOTP($email, $otp, $institutionId);
    }

    public static function sendSessionDeleteOTP($to, $otp, ?int $institutionId = null): bool
    {
        return !empty(self::sendSessionDeleteOTPResult($to, $otp, $institutionId)['accepted']);
    }

    public static function sendSessionDeleteOTPResult($to, $otp, ?int $institutionId = null): array
    {
        if (!$institutionId) return self::deliveryResult('failed', false, 'Institution ownership is required for application email.', null, false, 'AUTH_SEC');
        return self::sendTemplateResult($institutionId, $to, 'session_delete_otp', [
            'otp' => $otp,
            'expires_in' => '5 minutes',
        ], 'AUTH_SEC', 'high');
    }

    public static function sendPasswordChanged($email, ?int $institutionId = null): bool
    {
        return !empty(self::sendPasswordChangedResult($email, $institutionId)['accepted']);
    }

    public static function sendStudentEmailChangeOtpResult(string $email, string $otp, ?int $institutionId = null, array $context = []): array
    {
        if (!$institutionId) {
            return self::deliveryResult('failed', false, 'Institution ownership is required for application email.', null, false, 'AUTH_SEC');
        }
        return self::sendTemplateResult($institutionId, $email, 'student_email_change_otp', [
            'otp' => $otp,
            'expires_in' => '10 minutes',
        ], 'AUTH_SEC', 'high', $context);
    }

    public static function sendPasswordChangedResult($email, ?int $institutionId = null, array $context = []): array
    {
        if (!$institutionId) return self::deliveryResult('failed', false, 'Institution ownership is required for application email.', null, false, 'AUTH_SEC');
        return self::sendTemplateResult($institutionId, $email, 'password_changed', [
            'login_url' => self::getAppBaseUrl('auth/login.php'),
        ], 'AUTH_SEC', 'high', $context);
    }

    public static function sendStaffCredentials($email, $name, $username, $role = 'Staff', string $setupUrl = '', string $expiresIn = '30 minutes', ?int $institutionId = null): bool
    {
        return !empty(self::sendStaffCredentialsResult($email, $name, $username, $role, $setupUrl, $expiresIn, $institutionId)['accepted']);
    }

    public static function sendStaffCredentialsResult($email, $name, $username, $role = 'Staff', string $setupUrl = '', string $expiresIn = '30 minutes', ?int $institutionId = null): array
    {
        return self::secureIntentForRecipient($institutionId, (string)$email, 'staff_credentials');
    }

    public static function sendStaffPasswordReset($email, $staffName, $adminName = 'Administrator', string $resetUrl = '', string $expiresIn = '30 minutes', ?int $institutionId = null): bool
    {
        return !empty(self::sendStaffPasswordResetResult($email, $staffName, $adminName, $resetUrl, $expiresIn, $institutionId)['accepted']);
    }

    public static function sendStaffPasswordResetResult($email, $staffName, $adminName = 'Administrator', string $resetUrl = '', string $expiresIn = '30 minutes', ?int $institutionId = null): array
    {
        return self::secureIntentForRecipient($institutionId, (string)$email, 'staff_password_reset');
    }

    public static function queueStaffPasswordReset($email, $staffName, $adminName = 'Administrator', string $resetUrl = '', string $expiresIn = '30 minutes', ?int $institutionId = null): bool
    {
        return !empty(self::sendStaffPasswordResetResult($email, $staffName, $adminName, $resetUrl, $expiresIn, $institutionId)['accepted']);
    }

    public static function sendRegistrationConfirmation(int $institutionId, string $email, string $name, string $trackingId, string $programTitle, array $context = []): array
    {
        return self::sendTemplateResult($institutionId, $email, 'registration_received', [
            'name' => $name,
            'tracking_id' => $trackingId,
            'program_title' => $programTitle,
            'track_url' => self::getAppBaseUrl('registration-portal/index.php?track=' . urlencode($trackingId)),
        ], 'ENROLLMENT', 'normal', $context);
    }

    public static function sendApplicationApproved(int $institutionId, string $email, string $name, string $username, string $setupUrl, string $expiresIn = '30 minutes'): array
    {
        return self::secureIntentForRecipient($institutionId, $email, 'admission_approved');
    }

    public static function sendApplicationRejected(int $institutionId, string $email, string $name, string $reason = 'Not specified', array $context = []): array
    {
        return self::sendTemplateResult($institutionId, $email, 'admission_rejected', [
            'name' => $name,
            'reason' => $reason,
        ], 'ENROLLMENT', 'normal', $context);
    }

    public static function sendFeeInvoice(int $institutionId, string $email, string $studentName, string $invoiceTitle, float $amount, string $dueDate, $invoiceId, ?string $institutionName = null, string $rollNo = 'N/A', ?string $invoiceUrl = null, array $context = [], ?float $originalAmount = null, ?float $paidAmount = null): array
    {
        $originalAmount ??= $amount;
        $paidAmount ??= max(0, $originalAmount - $amount);
        return self::sendTemplateResult($institutionId, $email, 'fee_invoice', [
            'institution_name' => $institutionName ?: self::institutionName($institutionId),
            'student_name' => $studentName,
            'roll_no' => $rollNo,
            'invoice_id' => $invoiceId,
            'invoice_title' => $invoiceTitle,
            'amount' => 'PKR ' . number_format((float)$amount, 2),
            'original_amount' => 'PKR ' . number_format($originalAmount, 2),
            'paid_amount' => 'PKR ' . number_format($paidAmount, 2),
            'balance_amount' => 'PKR ' . number_format((float)$amount, 2),
            'due_date' => date('F j, Y', strtotime((string)$dueDate)),
            'login_url' => $invoiceUrl ?: self::getAppBaseUrl('auth/login.php'),
        ], 'FINANCE', 'high', $context);
    }

    public static function sendPaymentConfirmation(int $institutionId, string $email, string $studentName, string $invoiceTitle, float $amountPaid, string $newStatus, $invoiceId, ?string $institutionName = null, ?string $invoiceUrl = null, array $context = []): array
    {
        return self::sendTemplateResult($institutionId, $email, 'payment_confirmation', [
            'institution_name' => $institutionName ?: self::institutionName($institutionId),
            'student_name' => $studentName,
            'invoice_id' => $invoiceId,
            'invoice_title' => $invoiceTitle,
            'amount_paid' => 'PKR ' . number_format((float)$amountPaid, 2),
            'status' => ucfirst((string)$newStatus),
            'payment_date' => date('F j, Y'),
            'login_url' => $invoiceUrl ?: self::getAppBaseUrl('auth/login.php'),
        ], 'FINANCE', 'high', $context);
    }

    public static function sendProvisionalReserved(int $institutionId, string $email, array $data, array $context = []): array
    {
        return self::sendTemplateResult($institutionId, $email, 'provisional_reserved', $data, 'ADMISSIONS', 'high', $context);
    }

    public static function sendFeeExemptionApprovalRequest(int $institutionId, string $email, array $data, array $context = []): array
    {
        return self::sendTemplateResult($institutionId, $email, 'fee_exemption_approval_request', $data, 'FINANCE', 'high', $context);
    }

    public static function sendAdmissionConfirmed(int $institutionId, string $email, array $data): array
    {
        return self::secureIntentForRecipient($institutionId, $email, 'admission_confirmed');
    }

    public static function sendCustomEmail($to, $subject, $messageContent, $institutionName = null, ?int $institutionId = null): bool
    {
        return !empty(self::sendCustomEmailResult($to, $subject, $messageContent, $institutionName, $institutionId)['accepted']);
    }

    public static function sendCustomEmailResult($to, $subject, $messageContent, $institutionName = null, ?int $institutionId = null, array $context = []): array
    {
        if (!$institutionId) return self::deliveryResult('failed', false, 'Institution ownership is required for application email.', null, false, 'GENERAL');
        return self::sendTemplateResult($institutionId, $to, 'custom_notification', [
            'institution_name' => $institutionName ?: self::institutionName($institutionId),
            'subject' => $subject,
            'message_html' => $messageContent,
        ], null, 'normal', $context);
    }

    public static function processQueue(mysqli $conn, int $limit = 50, ?int $institutionId = null): array
    {
        return MailQueue::processPending($conn, $limit, $institutionId);
    }
}
