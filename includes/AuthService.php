<?php
/**
 * AuthService - Centralized Authentication, Security & Account Operations Service Layer
 * ScholarAIMS ERP Architectural Modularization
 */

if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__));
}

require_once(__DIR__ . '/SecurityHelper.php');
require_once(__DIR__ . '/email_service.php');

class AuthService {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Resolve institution logo path for auth pages
     */
    public static function getAuthLogoPath(mysqli $conn, string $relativePrefix = '../'): string {
        $displayLogo = $relativePrefix . 'assets/img/logo.png';
        $l_res = $conn->query("SELECT logo_path FROM institutions LIMIT 1");
        if ($l_res && $l_row = $l_res->fetch_assoc()) {
            if (!empty($l_row['logo_path'])) {
                $l_candidate = $relativePrefix . ltrim($l_row['logo_path'], '/');
                if (file_exists($l_candidate)) {
                    $displayLogo = $l_candidate;
                }
            }
        }
        return $displayLogo;
    }

    /**
     * Process user login request and return authentication outcome
     */
    public function attemptLogin(string $email, string $password, string $captcha_input, SecurityHelper $security): array {
        $error_message = "";

        // CAPTCHA Verification
        if (empty($captcha_input) || !isset($_SESSION['captcha_answer']) || (int)$captcha_input !== $_SESSION['captcha_answer']) {
            return ['success' => false, 'error' => "Incorrect CAPTCHA answer. Please try again."];
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        if (!$security->checkLoginThrottle($ip, $email)) {
            return ['success' => false, 'error' => "Too many login attempts. Please wait 1 minute before trying again."];
        }

        if (empty($email)) {
            $error_message .= "Please enter your email or username.<br>";
        }
        if (empty($password)) {
            $error_message .= "Please enter your password.<br>";
        }
        if (!empty($error_message)) {
            return ['success' => false, 'error' => $error_message];
        }

        $sql = "SELECT id, name, email, username, password, blocked, is_verified, institution_id, role, suspension_reason, two_factor_enabled, permissions, technology_id, department_id FROM users WHERE email=? OR username=?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return ['success' => false, 'error' => "System error. Please try again."];
        }

        $stmt->bind_param("ss", $email, $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows < 1) {
            $stmt->close();
            return ['success' => false, 'error' => "Invalid credentials."];
        }

        $id = $name = $db_email = $db_username = $hashed_password = $blocked = $is_verified = $institution_id = $db_role = $suspension_reason = $two_factor_enabled = $permissions = $db_tech_id = $db_dept_id = null;
        $stmt->bind_result($id, $name, $db_email, $db_username, $hashed_password, $blocked, $is_verified, $institution_id, $db_role, $suspension_reason, $two_factor_enabled, $permissions, $db_tech_id, $db_dept_id);
        $stmt->fetch();
        $stmt->close();

        if ($blocked == 1) {
            $reason_msg = !empty($suspension_reason) ? "<br><strong>Reason:</strong> " . htmlspecialchars($suspension_reason) : "";
            return ['success' => false, 'error' => "Your account has been suspended. Please contact your School/Institute Admin.$reason_msg<br>"];
        }

        if (!password_verify($password, $hashed_password)) {
            return ['success' => false, 'error' => "Invalid credentials."];
        }

        if ($is_verified != 1) {
            return ['success' => false, 'error' => "Account not verified. Please check your email."];
        }

        // 2FA Check
        $two_factor_is_active = $two_factor_enabled ?? 0;
        if (in_array($db_role, ['admin', 'institution_admin', 'super_admin', 'teacher']) && $two_factor_is_active == 1) {
            return [
                'success' => true,
                'require_2fa' => true,
                'user_id' => $id
            ];
        }

        $security->logActivity($id, $db_email, 'Login', 'User logged in successfully.');

        // Student Role Resolution
        $is_student = false;
        $resolved_student_id = null;
        if (!empty($db_username)) {
            $stu_q = $this->conn->prepare("SELECT id FROM students WHERE username = ?");
            if ($stu_q) {
                $stu_q->bind_param("s", $db_username);
                $stu_q->execute();
                $stu_res = $stu_q->get_result();
                if ($stu_row = $stu_res->fetch_assoc()) {
                    $resolved_student_id = $stu_row['id'];
                    $is_student = true;
                }
                $stu_q->close();
            }
        }

        if (!$is_student && !empty($db_email)) {
            $stu_q = $this->conn->prepare("SELECT id FROM students WHERE email = ?");
            if ($stu_q) {
                $stu_q->bind_param("s", $db_email);
                $stu_q->execute();
                $stu_res = $stu_q->get_result();
                if ($stu_row = $stu_res->fetch_assoc()) {
                    $resolved_student_id = $stu_row['id'];
                    $is_student = true;
                }
                $stu_q->close();
            }
        }

        $final_role = !empty($db_role) ? $db_role : 'admin';
        if ($is_student) {
            $privileged_roles = ['admin', 'institution_admin', 'super_admin', 'teacher', 'staff'];
            if (!in_array($db_role, $privileged_roles)) {
                $final_role = 'student';
            }
        }

        // Permissions Resolution
        $parsed_permissions = [];
        if ($permissions !== null && $permissions !== '') {
            $parsed_permissions = explode(',', $permissions);
        } else {
            if ($db_role == 'staff' || $db_role == 'teacher') {
                $parsed_permissions = ['students', 'attendance', 'performance', 'subjects', 'homework', 'quizzes', 'fees', 'announcements'];
            } else {
                $parsed_permissions = ['all'];
            }
        }

        // Log Login History
        try {
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $browser = "Unknown Browser";
            $platform = "Unknown OS";

            if (preg_match('/MSIE|Trident/i', $user_agent)) $browser = 'Internet Explorer';
            elseif (preg_match('/Firefox/i', $user_agent)) $browser = 'Firefox';
            elseif (preg_match('/Chrome/i', $user_agent)) $browser = 'Chrome';
            elseif (preg_match('/Safari/i', $user_agent)) $browser = 'Safari';
            elseif (preg_match('/Opera|OPR/i', $user_agent)) $browser = 'Opera';
            elseif (preg_match('/Edge/i', $user_agent)) $browser = 'Edge';

            if (preg_match('/linux/i', $user_agent)) $platform = 'Linux';
            elseif (preg_match('/macintosh|mac os x/i', $user_agent)) $platform = 'Mac OS';
            elseif (preg_match('/windows|win32/i', $user_agent)) $platform = 'Windows';

            $log_stmt = $this->conn->prepare("INSERT INTO user_logins (user_id, ip_address, browser, os, login_status) VALUES (?, ?, ?, ?, 'success')");
            if ($log_stmt) {
                $log_stmt->bind_param("isss", $id, $ip_address, $browser, $platform);
                $log_stmt->execute();
                $log_stmt->close();
            }
        } catch (Throwable $e) {
            error_log("Failed to log user login history: " . $e->getMessage());
        }

        return [
            'success'             => true,
            'require_2fa'         => false,
            'user_id'             => $id,
            'email'               => $db_email,
            'username'            => $db_username,
            'name'                => $name,
            'institution_id'      => $institution_id,
            'technology_id'       => $db_tech_id,
            'department_id'       => $db_dept_id,
            'role'                => $final_role,
            'is_student'          => $is_student,
            'student_id'          => $resolved_student_id,
            'permissions'         => $parsed_permissions
        ];
    }

    /**
     * Get 2FA secret and status for user
     */
    public function get2FAStatus(int $userId): array {
        $stmt = $this->conn->prepare("SELECT two_factor_enabled, two_factor_secret FROM users WHERE id = ?");
        if (!$stmt) return ['enabled' => 0, 'secret' => ''];
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return [
            'enabled' => (int)($res['two_factor_enabled'] ?? 0),
            'secret'  => $res['two_factor_secret'] ?? ''
        ];
    }

    /**
     * Save 2FA secret
     */
    public function save2FASecret(int $userId, string $secret): bool {
        $upd = $this->conn->prepare("UPDATE users SET two_factor_secret = ? WHERE id = ?");
        if (!$upd) return false;
        $upd->bind_param("si", $secret, $userId);
        $res = $upd->execute();
        $upd->close();
        return $res;
    }

    /**
     * Toggle 2FA state (enable/disable)
     */
    public function toggle2FA(int $userId, bool $enable): bool {
        if ($enable) {
            $upd = $this->conn->prepare("UPDATE users SET two_factor_enabled = 1 WHERE id = ?");
            if (!$upd) return false;
            $upd->bind_param("i", $userId);
        } else {
            $upd = $this->conn->prepare("UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL WHERE id = ?");
            if (!$upd) return false;
            $upd->bind_param("i", $userId);
        }
        $res = $upd->execute();
        $upd->close();
        return $res;
    }

    /**
     * Request password reset OTP
     */
    public function requestPasswordResetOTP(string $email): bool {
        $check_query = $this->conn->prepare("SELECT id FROM users WHERE email = ?");
        if (!$check_query) return false;
        $check_query->bind_param("s", $email);
        $check_query->execute();
        $check_query->store_result();
        $exists = ($check_query->num_rows > 0);
        $check_query->close();

        $otp = rand(100000, 999999);
        $_SESSION['reset_otp'] = $otp;
        $_SESSION['reset_otp_time'] = time();
        $_SESSION['reset_email'] = $email;

        if ($exists) {
            return EmailService::sendPasswordResetOTP($email, $otp);
        }
        return true;
    }

    /**
     * Execute new password reset
     */
    public function resetPassword(string $email, string $new_password): bool {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $update_query = $this->conn->prepare("UPDATE users SET password = ? WHERE email = ?");
        if (!$update_query) return false;
        $update_query->bind_param("ss", $hashed_password, $email);
        $res = $update_query->execute();
        $update_query->close();

        if ($res) {
            EmailService::sendPasswordChanged($email);
        }
        return $res;
    }

    /**
     * Resend account verification email link
     */
    public function resendVerificationLink(string $email): array {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => "Invalid email format.", 'type' => "danger"];
        }

        $sql = "SELECT id, is_verified FROM users WHERE email = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return ['success' => false, 'message' => "Database error.", 'type' => "danger"];
        }

        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows != 1) {
            $stmt->close();
            return ['success' => false, 'message' => "No account found with that email address.", 'type' => "danger"];
        }

        $id = $is_verified = null;
        $stmt->bind_result($id, $is_verified);
        $stmt->fetch();
        $stmt->close();

        if ($is_verified == 1) {
            return ['success' => true, 'message' => "This account is already verified. Please <a href='login.php'>login</a>.", 'type' => "info"];
        }

        $new_token = bin2hex(random_bytes(32));
        $update_sql = "UPDATE users SET verification_token = ? WHERE id = ?";
        $update_stmt = $this->conn->prepare($update_sql);
        if (!$update_stmt) {
            return ['success' => false, 'message' => "Database error updating token.", 'type' => "danger"];
        }

        $update_stmt->bind_param("si", $new_token, $id);
        $exec_res = $update_stmt->execute();
        $update_stmt->close();

        if ($exec_res && EmailService::sendVerificationLink($email, $new_token)) {
            return ['success' => true, 'message' => "A new verification link has been sent to <strong>" . htmlspecialchars($email) . "</strong>. Please check your inbox (and spam folder).", 'type' => "success"];
        }

        return ['success' => false, 'message' => "Failed to send verification email. Please try again later or contact support.", 'type' => "danger"];
    }
}
