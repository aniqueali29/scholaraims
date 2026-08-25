<?php

require_once __DIR__ . '/../SmtpClient.php';
require_once __DIR__ . '/MailConfig.php';
require_once __DIR__ . '/MailLogger.php';
require_once __DIR__ . '/MailQueue.php';
require_once __DIR__ . '/MailTemplate.php';

class MailService
{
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

    private static function institutionName(): string
    {
        if (session_status() !== PHP_SESSION_NONE && isset($_SESSION['institution_cache']['institution_name'])) {
            return (string)$_SESSION['institution_cache']['institution_name'];
        }

        $conn = self::db();
        $institutionId = self::institutionId();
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
        $mailer = new SmtpClient($smtp['host'], $smtp['port'], $smtp['user'], $smtp['pass']);
        $mailer->setFrom($smtp['from'], $smtp['from_name']);
        return $mailer;
    }

    public static function getAppBaseUrl(string $path = ''): string
    {
        $configured = MailConfig::value('APP_URL', MailConfig::value('PUBLIC_APP_URL'));
        if ($configured !== '') {
            $base = rtrim($configured, '/');
        } else {
            $isHttps = (
                (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ||
                (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ||
                (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') ||
                (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
            );
            $scheme = $isHttps ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
            $base = "{$scheme}://{$host}/scholaraims";
        }

        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }

    public static function sendTemplate(?int $institutionId, string $to, string $templateKey, array $data = [], ?string $channel = null, string $priority = 'normal'): bool
    {
        $institutionId = self::institutionId($institutionId);
        $data['institution_name'] = $data['institution_name'] ?? self::institutionName();
        $data['institution_id'] = $data['institution_id'] ?? $institutionId;

        try {
            $rendered = MailTemplate::render($templateKey, $data);
            $subject = $rendered['subject'];
            $html = $rendered['html'];

            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Invalid recipient email.');
            }

            if (!MailConfig::isEnabled($channel)) {
                MailLogger::log(self::db(), [
                    'institution_id' => $institutionId,
                    'recipient' => $to,
                    'subject' => $subject,
                    'template_key' => $templateKey,
                    'status' => 'skipped',
                    'error_message' => 'SMTP disabled for ' . ($channel ?: 'global'),
                ]);
                return true;
            }

            if (MailConfig::mode() === 'log') {
                MailLogger::log(self::db(), [
                    'institution_id' => $institutionId,
                    'recipient' => $to,
                    'subject' => $subject,
                    'template_key' => $templateKey,
                    'status' => 'queued',
                    'error_message' => 'MAIL_MODE=log',
                ]);
                return true;
            }

            if (MailConfig::mode() === 'queue' && $priority !== 'high') {
                $queued = MailQueue::enqueue(self::db(), [
                    'institution_id' => $institutionId,
                    'recipient' => $to,
                    'subject' => $subject,
                    'template_key' => $templateKey,
                    'body_html' => $html,
                    'priority' => $priority,
                ]);

                MailLogger::log(self::db(), [
                    'institution_id' => $institutionId,
                    'recipient' => $to,
                    'subject' => $subject,
                    'template_key' => $templateKey,
                    'status' => $queued ? 'queued' : 'failed',
                    'error_message' => $queued ? null : 'email_queue table unavailable',
                ]);

                return $queued;
            }

            $result = self::mailer()->send($to, $subject, $html, true);
            $success = !empty($result['success']);

            MailLogger::log(self::db(), [
                'institution_id' => $institutionId,
                'recipient' => $to,
                'subject' => $subject,
                'template_key' => $templateKey,
                'status' => $success ? 'sent' : 'failed',
                'error_message' => $success ? null : ($result['message'] ?? 'SMTP send failed'),
            ]);

            return $success;
        } catch (Throwable $e) {
            MailLogger::log(self::db(), [
                'institution_id' => $institutionId,
                'recipient' => $to,
                'subject' => $data['subject'] ?? $templateKey,
                'template_key' => $templateKey,
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            error_log('MailService Error: ' . $e->getMessage());
            return false;
        }
    }

    public static function sendVerificationLink($email, $token): bool
    {
        return self::sendTemplate(null, $email, 'auth_verify', [
            'verify_url' => self::getAppBaseUrl('auth/verify_email.php?token=' . urlencode($token)),
        ], 'AUTH_SEC', 'high');
    }

    public static function sendWelcomeEmail($email, $name): bool
    {
        return self::sendTemplate(null, $email, 'welcome', [
            'name' => $name,
            'login_url' => self::getAppBaseUrl('auth/login.php'),
        ], 'AUTH_SEC');
    }

    public static function sendPasswordResetOTP($email, $otp): bool
    {
        return self::sendTemplate(null, $email, 'password_reset_otp', [
            'otp' => $otp,
            'expires_in' => '10 minutes',
        ], 'AUTH_SEC', 'high');
    }

    public static function sendSessionDeleteOTP($to, $otp): bool
    {
        return self::sendTemplate(null, $to, 'session_delete_otp', [
            'otp' => $otp,
            'expires_in' => '5 minutes',
        ], 'AUTH_SEC', 'high');
    }

    public static function sendPasswordChanged($email): bool
    {
        return self::sendTemplate(null, $email, 'password_changed', [
            'login_url' => self::getAppBaseUrl('auth/login.php'),
        ], 'AUTH_SEC', 'high');
    }

    public static function sendStaffCredentials($email, $name, $username, $role = 'Staff', string $setupUrl = '', string $expiresIn = '30 minutes'): bool
    {
        return self::sendTemplate(null, $email, 'staff_credentials', [
            'name' => $name,
            'role' => $role,
            'username' => $username,
            'email' => $email,
            'setup_url' => $setupUrl,
            'expires_in' => $expiresIn,
        ], 'STAFF_MGMT', 'high');
    }

    public static function sendStaffPasswordReset($email, $staffName, $adminName = 'Administrator', string $resetUrl = '', string $expiresIn = '30 minutes'): bool
    {
        return self::sendTemplate(null, $email, 'staff_password_reset', [
            'name' => $staffName,
            'admin_name' => $adminName,
            'email' => $email,
            'reset_url' => $resetUrl,
            'expires_in' => $expiresIn,
        ], 'STAFF_MGMT', 'high');
    }

    public static function sendRegistrationConfirmation($email, $name, $trackingId, $programTitle): bool
    {
        return self::sendTemplate(null, $email, 'registration_received', [
            'name' => $name,
            'tracking_id' => $trackingId,
            'program_title' => $programTitle,
            'track_url' => self::getAppBaseUrl('registration-portal/index.php?track=' . urlencode($trackingId)),
        ], 'ENROLLMENT');
    }

    public static function sendApplicationApproved($email, $name, $username, string $setupUrl, string $expiresIn = '30 minutes'): bool
    {
        return self::sendTemplate(null, $email, 'admission_approved', [
            'name' => $name,
            'username' => $username,
            'setup_url' => $setupUrl,
            'expires_in' => $expiresIn,
        ], 'ENROLLMENT');
    }

    public static function sendApplicationRejected($email, $name, $reason = 'Not specified'): bool
    {
        return self::sendTemplate(null, $email, 'admission_rejected', [
            'name' => $name,
            'reason' => $reason,
        ], 'ENROLLMENT');
    }

    public static function sendFeeInvoice($email, $studentName, $invoiceTitle, $amount, $dueDate, $invoiceId, $institutionName = null, $rollNo = 'N/A'): bool
    {
        return self::sendTemplate(null, $email, 'fee_invoice', [
            'institution_name' => $institutionName ?: self::institutionName(),
            'student_name' => $studentName,
            'roll_no' => $rollNo,
            'invoice_id' => $invoiceId,
            'invoice_title' => $invoiceTitle,
            'amount' => 'PKR ' . number_format((float)$amount, 2),
            'due_date' => date('F j, Y', strtotime((string)$dueDate)),
            'login_url' => self::getAppBaseUrl('auth/login.php'),
        ], 'FINANCE');
    }

    public static function sendPaymentConfirmation($email, $studentName, $invoiceTitle, $amountPaid, $newStatus, $invoiceId, $institutionName = null): bool
    {
        return self::sendTemplate(null, $email, 'payment_confirmation', [
            'institution_name' => $institutionName ?: self::institutionName(),
            'student_name' => $studentName,
            'invoice_id' => $invoiceId,
            'invoice_title' => $invoiceTitle,
            'amount_paid' => 'PKR ' . number_format((float)$amountPaid, 2),
            'status' => ucfirst((string)$newStatus),
            'payment_date' => date('F j, Y'),
        ], 'FINANCE');
    }

    public static function sendCustomEmail($to, $subject, $messageContent, $institutionName = null): bool
    {
        return self::sendTemplate(null, $to, 'custom_notification', [
            'institution_name' => $institutionName ?: self::institutionName(),
            'subject' => $subject,
            'message_html' => nl2br(MailTemplate::e($messageContent)),
        ]);
    }

    public static function processQueue(mysqli $conn, int $limit = 50, ?int $institutionId = null): array
    {
        return MailQueue::processPending($conn, $limit, $institutionId);
    }
}
