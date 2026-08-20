<?php
require_once(__DIR__ . '/SmtpClient.php');

/**
 * Enhanced Email Service
 * Uses standalone SmtpClient to avoid PHPMailer dependency.
 */
class EmailService
{

    private static function getInstitutionName()
    {
        // 1. Try Session Cache (Fastest) - Matches app_context.php pattern
        if (session_status() !== PHP_SESSION_NONE && isset($_SESSION['institution_cache']['institution_name'])) {
            return $_SESSION['institution_cache']['institution_name'];
        }

        // 2. Try Global $conn if available
        global $conn;
        if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
            $result = $conn->query("SELECT institution_name FROM institutions LIMIT 1");
            if ($result && $row = $result->fetch_assoc()) {
                if (!empty($row['institution_name'])) {
                    return $row['institution_name'];
                }
            }
        }

        // 3. Fallback to Env/Default
        return $_ENV['MAIL_FROM_NAME'] ?? 'ScholarAims';
    }

    private static function getMailer()
    {
        // Load settings from $_ENV (populated via EnvLoader in db_config.php)
        $host = $_ENV['MAIL_HOST'] ?? 'smtp.gmail.com';
        $port = $_ENV['MAIL_PORT'] ?? 587;
        $user = $_ENV['MAIL_USER'] ?? '';
        $pass = $_ENV['MAIL_PASS'] ?? '';

        // Strip spaces from App Passwords (e.g. Gmail adds spaces for readability)
        $pass = str_replace(' ', '', $pass);

        $from = $_ENV['MAIL_FROM'] ?? 'noreply@scholaraims.com';
        $name = self::getInstitutionName();

        $mailer = new SmtpClient($host, $port, $user, $pass);
        $mailer->setFrom($from, $name);
        return $mailer;
    }

    /**
     * Resolve canonical public application URL with HTTPS / proxy / env awareness.
     */
    public static function getAppBaseUrl(string $path = ''): string
    {
        $configured = $_ENV['APP_URL'] ?? getenv('APP_URL') ?: ($_ENV['PUBLIC_APP_URL'] ?? getenv('PUBLIC_APP_URL') ?: '');
        if (!empty($configured)) {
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

        if ($path === '') {
            return $base;
        }

        return $base . '/' . ltrim($path, '/');
    }

    /**
     * Internal helper to handle mail sending with exception safety.
     * Prevents application crashes during SMTP connection failures.
     */
    private static function sendMail($to, $subject, $message, $isHtml = true)
    {
        try {
            $result = self::getMailer()->send($to, $subject, $message, $isHtml);
            return $result['success'] ?? false;
        } catch (Exception $e) {
            error_log("EmailService Error: " . $e->getMessage());
            return false;
        }
    }

    public static function sendVerificationLink($email, $token)
    {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_AUTH_SEC']) && $_ENV['SMTP_AUTH_SEC'] === 'false')
            return true;

        $instName = self::getInstitutionName();
        $subject = "Verify Your Account - $instName";
        $url = self::getAppBaseUrl('auth/verify_email.php?token=' . urlencode($token));

        $message = "
            <html>
            <body style='font-family: Arial, sans-serif; line-height: 1.6;'>
                <h2 style='color: #0d6efd;'>Welcome to $instName!</h2>
                <p>Thank you for signing up. Please click the button below to verify your email address and activate your account:</p>
                <p style='margin: 30px 0;'>
                    <a href='$url' style='background-color: #0d6efd; color: white; padding: 12px 25px; text-decoration: none; border-radius: 5px; font-weight: bold;'>Verify Email Address</a>
                </p>
                <p>If the button doesn't work, copy and paste this link into your browser:</p>
                <p><a href='$url'>$url</a></p>
                <p>This link will expire in 2 hours.</p>
                <hr style='border: 0; border-top: 1px solid #eee; margin-top: 30px;'>
                <p style='font-size: 12px; color: #777;'>If you did not create an account, no further action is required.</p>
            </body>
            </html>";

        return self::sendMail($email, $subject, $message, true);
    }

    public static function sendWelcomeEmail($email, $name)
    {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_AUTH_SEC']) && $_ENV['SMTP_AUTH_SEC'] === 'false')
            return true;

        $instName = self::getInstitutionName();
        $subject = "Welcome to $instName!";
        $loginUrl = self::getAppBaseUrl('auth/login.php');
        $message = "
            <html>
            <body style='font-family: Arial, sans-serif;'>
                <h2>Hello $name!</h2>
                <p>Welcome to $instName. Your account has been successfully verified.</p>
                <p>You can now log in and explore our portal.</p>
                <p><a href='$loginUrl'>Login Here</a></p>
            </body>
            </html>";

        return self::sendMail($email, $subject, $message, true);
    }

    public static function sendPasswordResetOTP($email, $otp)
    {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_AUTH_SEC']) && $_ENV['SMTP_AUTH_SEC'] === 'false')
            return true;

        $subject = "Password Reset OTP - " . self::getInstitutionName();
        $message = "
            <html>
            <body style='font-family: Arial, sans-serif;'>
                <h2>Password Reset Request</h2>
                <p>Your One-Time Password (OTP) for resetting your password is:</p>
                <div style='background: #f8f9fa; padding: 15px; border-radius: 5px; text-align: center; font-size: 24px; font-weight: bold; letter-spacing: 5px; color: #0d6efd;'>
                    $otp
                </div>
                <p>This code is valid for 10 minutes. Do not share this code with anyone.</p>
                <p>If you did not request a password reset, please ignore this email.</p>
            </body>
            </html>";

        return self::sendMail($email, $subject, $message, true);
    }

    public static function sendSessionDeleteOTP($to, $otp)
    {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_AUTH_SEC']) && $_ENV['SMTP_AUTH_SEC'] === 'false')
            return true;

        $subject = "Session Deletion OTP";
        $message = "Your OTP for deleting the academic session is: <b>" . $otp . "</b><br><br>This OTP is valid for 5 minutes.";

        return self::sendMail($to, $subject, $message, true);
    }

    public static function sendPasswordChanged($email)
    {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_AUTH_SEC']) && $_ENV['SMTP_AUTH_SEC'] === 'false')
            return true;

        $instName = self::getInstitutionName();
        $subject = "Security Alert: Password Changed - $instName";
        $message = "
            <html>
            <body style='font-family: Arial, sans-serif;'>
                <h2>Your Password was Changed</h2>
                <p>Hello,</p>
                <p>This is a confirmation that the password for your $instName account has been successfully changed.</p>
                <p>If you did not perform this action, please contact our support team immediately.</p>
                <hr style='border: 0; border-top: 1px solid #eee; margin-top: 30px;'>
                <p style='font-size: 12px; color: #777;'>Secure your account by enabling 2FA if you haven't already.</p>
            </body>
            </html>";

        return self::sendMail($email, $subject, $message, true);
    }

    public static function sendStaffCredentials($email, $name, $username, $password)
    {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_STAFF_MGMT']) && $_ENV['SMTP_STAFF_MGMT'] === 'false')
            return true;

        $instName = self::getInstitutionName();
        $subject = "Your Staff Account Details - $instName";
        $url = self::getAppBaseUrl('auth/login.php');

        $message = "
            <html>
            <body style='font-family: Arial, sans-serif; line-height: 1.6;'>
                <h2 style='color: #4f46e5;'>Welcome to the Team, $name!</h2>
                <p>An administrator has created a staff account for you on the $instName portal.</p>
                
                <div style='background: #f8fafc; padding: 20px; border-radius: 8px; border: 1px solid #e2e8f0; margin: 25px 0;'>
                    <p style='margin-bottom: 5px;'><strong>Login Credentials:</strong></p>
                    <ul style='list-style: none; padding-left: 0; margin-top: 10px;'>
                        <li><b>URL:</b> <a href='$url'>$url</a></li>
                        <li><b>Username/Email:</b> $username <i>(or $email)</i></li>
                        <li><b>Temporary Password:</b> <span style='font-family: monospace; background: #e2e8f0; padding: 3px 6px; border-radius: 4px; font-weight: bold;'>$password</span></li>
                    </ul>
                </div>
                
                <p style='margin: 30px 0;'>
                    <a href='$url' style='background-color: #4f46e5; color: white; padding: 12px 25px; text-decoration: none; border-radius: 8px; font-weight: bold;'>Log In Now</a>
                </p>
                <p>We recommend changing your password after your first login.</p>
                <hr style='border: 0; border-top: 1px solid #eee; margin-top: 30px;'>
                <p style='font-size: 12px; color: #777;'>If you believe this was sent in error, please contact your administrator.</p>
            </body>
            </html>";

        return self::sendMail($email, $subject, $message, true);
    }

    public static function sendRegistrationConfirmation($email, $name, $tracking_id, $programTitle)
    {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_ENROLLMENT']) && $_ENV['SMTP_ENROLLMENT'] === 'false')
            return true;

        $instName = self::getInstitutionName();
        $subject = "Application Received - " . $tracking_id;
        $url = self::getAppBaseUrl('registration-portal/index.php?track=' . urlencode($tracking_id));

        $message = "
            <html>
            <body style='font-family: Arial, sans-serif; line-height: 1.6;'>
                <h2 style='color: #4f46e5;'>Application Received</h2>
                <p>Dear $name,</p>
                <p>Thank you for submitting your application to $instName.</p>
                <p>We have successfully received your registration details for: <strong>$programTitle</strong>.</p>
                
                <div style='background: #f8fafc; padding: 20px; border-radius: 8px; border: 1px solid #e2e8f0; margin: 25px 0;'>
                    <p style='margin-bottom: 10px;'><strong>Your Tracking Information:</strong></p>
                    <ul style='list-style: none; padding-left: 0; margin-top: 10px; margin-bottom: 20px;'>
                        <li><b>Tracking ID:</b> <span style='font-family: monospace; font-size: 16px; font-weight: bold;'>$tracking_id</span></li>
                    </ul>
                    <a href='$url' style='display: inline-block; background-color: #4f46e5; color: #ffffff; text-decoration: none; padding: 12px 24px; border-radius: 6px; font-weight: bold; font-size: 14px;'>Track My Application &rarr;</a>
                </div>
                
                <p>Our admissions team will review your application and documents. You can track your application status at any time by clicking the button above or using your Tracking ID on our portal.</p>
            </body>
            </html>";

        return self::sendMail($email, $subject, $message, true);
    }

    public static function sendApplicationApproved($email, $name, $username, $password, $loginUrl)
    {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_ENROLLMENT']) && $_ENV['SMTP_ENROLLMENT'] === 'false')
            return true;

        $subject = "Congratulations! Application Approved - " . self::getInstitutionName();

        $message = "
            <html>
            <body style='font-family: Arial, sans-serif; line-height: 1.6;'>
                <h2 style='color: #10b981;'>You're In, $name!</h2>
                <p>We are thrilled to inform you that your application has been <strong>approved</strong>.</p>
                <p>You are now officially a student. Please find your student portal login credentials below to access your courses, schedule, and resources.</p>
                
                <div style='background: #f0fdf4; padding: 20px; border-radius: 8px; border: 1px solid #bbf7d0; margin: 25px 0;'>
                    <p style='margin-bottom: 5px; color: #166534;'><strong>Student Portal Login:</strong></p>
                    <ul style='list-style: none; padding-left: 0; margin-top: 10px; color: #15803d;'>
                        <li><b>Portal URL:</b> <a href='$loginUrl' style='color: #15803d;'>$loginUrl</a></li>
                        <li><b>Username:</b> $username</li>
                        <li><b>Temporary Password:</b> <span style='font-family: monospace; background: #dcfce7; padding: 3px 6px; border-radius: 4px; font-weight: bold;'>$password</span></li>
                    </ul>
                </div>
                
                <p>Please log in and update your password immediately for security purposes. Welcome to " . self::getInstitutionName() . "!</p>
            </body>
            </html>";

        return self::sendMail($email, $subject, $message, true);
    }

    public static function sendApplicationRejected($email, $name, $reason = "Not specified")
    {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_ENROLLMENT']) && $_ENV['SMTP_ENROLLMENT'] === 'false')
            return true;

        $instName = self::getInstitutionName();
        $subject = "Application Status Update - $instName";

        $message = "
            <html>
            <body style='font-family: Arial, sans-serif; line-height: 1.6;'>
                <h2 style='color: #333;'>Application Status Update</h2>
                <p>Dear $name,</p>
                <p>We want to thank you for your interest in $instName.</p>
                <p>After careful consideration of your application, we regret to inform you that we cannot offer you admission at this time.</p>
                
                <div style='background: #fef2f2; padding: 20px; border-radius: 8px; border: 1px solid #fecaca; margin: 25px 0;'>
                    <p style='margin-bottom: 5px; color: #991b1b;'><strong>Reason for Rejection:</strong></p>
                    <p style='color: #b91c1c; font-weight: bold;'>$reason</p>
                </div>
                
                <p>Our admissions process is highly competitive, and decisions are based on a variety of factors.</p>
                <p>We appreciate the time you took to apply and wish you the best in your future academic endeavors.</p>
            </body>
            </html>";

        return self::sendMail($email, $subject, $message, true);
    }

    /**
     * Send a fee invoice notification to a student/parent.
     * Called when a new invoice is created.
     */
    public static function sendFeeInvoice($email, $studentName, $invoiceTitle, $amount, $dueDate, $invoiceId, $institutionName = null, $rollNo = 'N/A')
    {
        if ($institutionName === null || $institutionName === 'Your Institution') {
            $institutionName = self::getInstitutionName();
        }
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_FINANCE']) && $_ENV['SMTP_FINANCE'] === 'false')
            return true;

        $subject = "Fee Invoice #$invoiceId - $institutionName";
        $formattedAmount = number_format($amount, 2);
        $formattedDue = date('F j, Y', strtotime($dueDate));
        $loginUrl = self::getAppBaseUrl('auth/login.php');

        $message = "
            <html>
            <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto;'>
                <div style='background: linear-gradient(135deg, #4f46e5, #7c3aed); padding: 30px; border-radius: 12px 12px 0 0; text-align: center;'>
                    <h1 style='color: #fff; margin: 0; font-size: 1.5rem;'>📄 Fee Invoice</h1>
                    <p style='color: rgba(255,255,255,0.8); margin: 5px 0 0;'>$institutionName</p>
                </div>
                <div style='background: #fff; padding: 30px; border: 1px solid #e5e7eb; border-top: none; border-radius: 0 0 12px 12px;'>
                    <p>Dear <strong>$studentName</strong> (Roll: $rollNo),</p>
                    <p>A fee invoice has been generated for your account. Please review the details below:</p>

                    <div style='background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 20px; margin: 20px 0;'>
                        <table style='width: 100%; border-collapse: collapse;'>
                            <tr><td style='padding: 8px 0; color: #6b7280; font-size: 0.9rem;'>Invoice #</td><td style='padding: 8px 0; font-weight: bold; text-align: right;'>$invoiceId</td></tr>
                            <tr><td style='padding: 8px 0; color: #6b7280; font-size: 0.9rem;'>Description</td><td style='padding: 8px 0; font-weight: bold; text-align: right;'>$invoiceTitle</td></tr>
                            <tr><td style='padding: 8px 0; color: #6b7280; font-size: 0.9rem;'>Amount Due</td><td style='padding: 8px 0; font-weight: bold; text-align: right; font-size: 1.2rem; color: #4f46e5;'>PKR $formattedAmount</td></tr>
                            <tr style='border-top: 1px solid #e2e8f0;'><td style='padding: 8px 0; color: #6b7280; font-size: 0.9rem;'>Due Date</td><td style='padding: 8px 0; font-weight: bold; text-align: right; color: #dc2626;'>$formattedDue</td></tr>
                        </table>
                    </div>

                    <p style='margin: 20px 0;'>
                        <a href='$loginUrl' style='background-color: #4f46e5; color: white; padding: 12px 25px; text-decoration: none; border-radius: 8px; font-weight: bold; display: inline-block;'>View & Pay Now</a>
                    </p>

                    <p style='color: #6b7280; font-size: 0.85rem;'>Please ensure payment is made before the due date to avoid any late fees. If you have any queries, please contact the administration.</p>
                    <hr style='border: 0; border-top: 1px solid #eee; margin-top: 30px;'>
                    <p style='font-size: 11px; color: #aaa;'>This is an automated message from $institutionName via ScholarAims.</p>
                </div>
            </body>
            </html>";

        return self::sendMail($email, $subject, $message, true);
    }

    /**
     * Send a payment confirmation/receipt to a student.
     * Called when a payment is recorded against an invoice.
     */
    public static function sendPaymentConfirmation($email, $studentName, $invoiceTitle, $amountPaid, $newStatus, $invoiceId, $institutionName = null)
    {
        if ($institutionName === null || $institutionName === 'Your Institution') {
            $institutionName = self::getInstitutionName();
        }
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_FINANCE']) && $_ENV['SMTP_FINANCE'] === 'false')
            return true;

        $subject = "Payment Received - Invoice #$invoiceId | $institutionName";
        $formattedAmount = number_format($amountPaid, 2);
        $statusBadge = ($newStatus === 'paid') ? '✅ Paid' : '🔄 Partially Paid';

        $message = "
            <html>
            <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto;'>
                <div style='background: linear-gradient(135deg, #10b981, #059669); padding: 30px; border-radius: 12px 12px 0 0; text-align: center;'>
                    <h1 style='color: #fff; margin: 0; font-size: 1.5rem;'>✅ Payment Received</h1>
                    <p style='color: rgba(255,255,255,0.8); margin: 5px 0 0;'>$institutionName</p>
                </div>
                <div style='background: #fff; padding: 30px; border: 1px solid #e5e7eb; border-top: none; border-radius: 0 0 12px 12px;'>
                    <p>Dear <strong>$studentName</strong>,</p>
                    <p>Your payment has been successfully recorded. Here is your receipt:</p>

                    <div style='background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 20px; margin: 20px 0;'>
                        <table style='width: 100%; border-collapse: collapse;'>
                            <tr><td style='padding: 8px 0; color: #6b7280; font-size: 0.9rem;'>Invoice #</td><td style='padding: 8px 0; font-weight: bold; text-align: right;'>$invoiceId</td></tr>
                            <tr><td style='padding: 8px 0; color: #6b7280; font-size: 0.9rem;'>For</td><td style='padding: 8px 0; font-weight: bold; text-align: right;'>$invoiceTitle</td></tr>
                            <tr><td style='padding: 8px 0; color: #6b7280; font-size: 0.9rem;'>Amount Paid</td><td style='padding: 8px 0; font-weight: bold; text-align: right; font-size: 1.2rem; color: #059669;'>PKR $formattedAmount</td></tr>
                            <tr><td style='padding: 8px 0; color: #6b7280; font-size: 0.9rem;'>Date</td><td style='padding: 8px 0; font-weight: bold; text-align: right;'>" . date('F j, Y') . "</td></tr>
                            <tr style='border-top: 1px solid #bbf7d0;'><td style='padding: 8px 0; color: #6b7280; font-size: 0.9rem;'>Status</td><td style='padding: 8px 0; font-weight: bold; text-align: right;'>$statusBadge</td></tr>
                        </table>
                    </div>

                    <p>Please keep this email as your payment receipt. Thank you!</p>
                    <hr style='border: 0; border-top: 1px solid #eee; margin-top: 30px;'>
                    <p style='font-size: 11px; color: #aaa;'>This is an automated receipt from $institutionName via ScholarAims.</p>
                </div>
            </body>
            </html>";

        return self::sendMail($email, $subject, $message, true);
    }

    /**
     * Send a new password to a staff member (admin-initiated reset).
     */
    public static function sendStaffPasswordReset($email, $staffName, $newPassword, $adminName = 'Administrator')
    {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;
        if (isset($_ENV['SMTP_STAFF_MGMT']) && $_ENV['SMTP_STAFF_MGMT'] === 'false')
            return true;

        $instName = self::getInstitutionName();
        $subject = "Your Password Has Been Reset - $instName";
        $loginUrl = self::getAppBaseUrl('auth/login.php');

        $message = "
            <html>
            <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto;'>
                <div style='background: linear-gradient(135deg, #f59e0b, #d97706); padding: 30px; border-radius: 12px 12px 0 0; text-align: center;'>
                    <h1 style='color: #fff; margin: 0; font-size: 1.5rem;'>🔑 Password Reset</h1>
                </div>
                <div style='background: #fff; padding: 30px; border: 1px solid #e5e7eb; border-top: none; border-radius: 0 0 12px 12px;'>
                    <p>Dear <strong>$staffName</strong>,</p>
                    <p>Your password has been reset by <strong>$adminName</strong>. Please use the credentials below to log in:</p>

                    <div style='background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 20px; margin: 20px 0;'>
                        <p style='margin: 0 0 5px;'><b>Login URL:</b> <a href='$loginUrl' style='color: #d97706;'>$loginUrl</a></p>
                        <p style='margin: 0 0 5px;'><b>Email:</b> $email</p>
                        <p style='margin: 0;'><b>New Password:</b> <span style='font-family: monospace; background: #fef3c7; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 1.1rem; letter-spacing: 2px;'>$newPassword</span></p>
                    </div>

                    <p style='margin: 20px 0;'>
                        <a href='$loginUrl' style='background-color: #d97706; color: white; padding: 12px 25px; text-decoration: none; border-radius: 8px; font-weight: bold; display: inline-block;'>Log In Now</a>
                    </p>

                    <p style='color: #6b7280; font-size: 0.85rem;'>⚠️ Please change your password immediately after logging in. If you did not expect this, contact your administrator.</p>
                    <hr style='border: 0; border-top: 1px solid #eee; margin-top: 30px;'>
                    <p style='font-size: 11px; color: #aaa;'>This is an automated security email from $instName.</p>
                </div>
            </body>
            </html>";

        return self::sendMail($email, $subject, $message, true);
    }

    /**
     * Send a custom email message.
     */
    public static function sendCustomEmail($to, $subject, $messageContent, $institutionName = null)
    {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false')
            return true;

        if ($institutionName === null) {
            $institutionName = self::getInstitutionName();
        }

        $message = "
            <html>
            <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto;'>
                <div style='background: #4f46e5; padding: 20px; border-radius: 12px 12px 0 0; text-align: center; color: #fff;'>
                    <h2 style='margin: 0;'>$institutionName Notification</h2>
                </div>
                <div style='background: #fff; padding: 30px; border: 1px solid #e5e7eb; border-top: none; border-radius: 0 0 12px 12px;'>
                    <div style='font-size: 1.1rem; margin-bottom: 20px; white-space: pre-wrap;'>$messageContent</div>
                    <hr style='border: 0; border-top: 1px solid #eee; margin-top: 30px;'>
                    <p style='font-size: 11px; color: #aaa;'>This is a direct message sent via the $institutionName Portal. Please do not reply to this email if it was sent from a no-reply address.</p>
                </div>
            </body>
            </html>";

        return self::sendMail($to, $subject, $message, true);
    }
}