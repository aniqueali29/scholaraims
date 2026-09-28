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
require_once(__DIR__ . '/EnvLoader.php');

class AuthService {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Resolve institution logo path for auth pages.
     * Guards against leaking tenant branding in multi-tenant installations by
     * only displaying institutional branding when safely resolved (by ID, session,
     * or dedicated single-tenant database).
     */
    public static function getAuthLogoPath(mysqli $conn, string $relativePrefix = '../', ?int $institutionId = null): string {
        $defaultLogo = 'student_management/assets/img/scholaraims_logo.png';
        $displayLogo = $relativePrefix . $defaultLogo;

        $targetId = $institutionId;
        if (($targetId === null || $targetId <= 0) && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['institution_id'])) {
            $targetId = (int)$_SESSION['institution_id'];
        }

        // If not explicitly identified, only resolve if this is a single-tenant database
        if ($targetId === null || $targetId <= 0) {
            $countRes = $conn->query("SELECT COUNT(*) AS total FROM institutions");
            $total = 0;
            if ($countRes && ($row = $countRes->fetch_assoc())) {
                $total = (int)($row['total'] ?? 0);
            }
            if ($total === 1) {
                $singleRes = $conn->query("SELECT id FROM institutions LIMIT 1");
                if ($singleRes && ($sRow = $singleRes->fetch_assoc())) {
                    $targetId = (int)($sRow['id'] ?? 0);
                }
            }
        }

        if ($targetId !== null && $targetId > 0) {
            $stmt = $conn->prepare("SELECT logo_path FROM institutions WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $targetId);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && ($l_row = $res->fetch_assoc())) {
                    if (!empty($l_row['logo_path'])) {
                        $logoPath = ltrim($l_row['logo_path'], '/');
                        $logoFile = SCHOLARAIMS_ROOT . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $logoPath);
                        if (file_exists($logoFile)) {
                            $displayLogo = $relativePrefix . $logoPath;
                        }
                    }
                }
                $stmt->close();
            }
        }

        return $displayLogo;
    }

    /**
     * Resolve institution brand name for auth pages.
     * Prevents tenant name leakage on unauthenticated / multi-tenant pages.
     */
    public static function getAuthBrandName(mysqli $conn, ?int $institutionId = null): string {
        $targetId = $institutionId;
        if (($targetId === null || $targetId <= 0) && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['institution_id'])) {
            $targetId = (int)$_SESSION['institution_id'];
        }

        // If not explicitly identified, only resolve if this is a single-tenant database
        if ($targetId === null || $targetId <= 0) {
            $countRes = $conn->query("SELECT COUNT(*) AS total FROM institutions");
            $total = 0;
            if ($countRes && ($row = $countRes->fetch_assoc())) {
                $total = (int)($row['total'] ?? 0);
            }
            if ($total === 1) {
                $singleRes = $conn->query("SELECT id FROM institutions LIMIT 1");
                if ($singleRes && ($sRow = $singleRes->fetch_assoc())) {
                    $targetId = (int)($sRow['id'] ?? 0);
                }
            }
        }

        if ($targetId !== null && $targetId > 0) {
            $stmt = $conn->prepare("SELECT institution_name FROM institutions WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $targetId);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && ($row = $res->fetch_assoc())) {
                    $name = trim((string)($row['institution_name'] ?? ''));
                    if ($name !== '') {
                        $stmt->close();
                        return $name;
                    }
                }
                $stmt->close();
            }
        }

        return 'ScholarAIMS';
    }

    /**
     * Determine if current execution context is local development
     */
    public static function isLocalDevelopment(): bool {
        if (class_exists('EnvLoader')) {
            return EnvLoader::isLocalDevelopment();
        }
        $env = strtolower(trim((string)(getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? ''))));
        if (in_array($env, ['development', 'dev', 'local', 'test', 'testing'], true)) {
            return true;
        }
        if (in_array($env, ['production', 'prod'], true)) {
            return false;
        }
        $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? ''))));
        $host = explode(':', $host)[0];
        return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    /**
     * Resolve effective CAPTCHA provider: Math in local development, configured provider in production
     */
    public static function getEffectiveCaptchaProvider(?mysqli $conn = null): string {
        if (self::isLocalDevelopment()) {
            return 'math';
        }
        $settings = self::getCaptchaSettings($conn);
        return $settings['provider'] === 'turnstile' ? 'turnstile' : 'math';
    }

    public static function getCaptchaSettings(?mysqli $conn = null): array {
        $settings = [
            'provider' => self::getEnvValue('CAPTCHA_PROVIDER', 'math'),
            'turnstile_site_key' => self::getEnvValue('TURNSTILE_SITE_KEY'),
            'turnstile_secret_key' => self::getEnvValue('TURNSTILE_SECRET_KEY'),
        ];

        if ($conn) {
            $stmt = $conn->prepare("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)");
            if ($stmt) {
                foreach ([
                    'captcha_provider' => 'math',
                    'turnstile_site_key' => '',
                    'turnstile_secret_key' => '',
                ] as $key => $value) {
                    $stmt->bind_param("ss", $key, $value);
                    $stmt->execute();
                }
                $stmt->close();
            }

            $res = $conn->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('captcha_provider', 'turnstile_site_key', 'turnstile_secret_key')");
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $value = trim((string)($row['setting_value'] ?? ''));
                    if ($value !== '') {
                        $settings[str_replace('captcha_provider', 'provider', $row['setting_key'])] = $value;
                    }
                }
            }
        }

        $settings['provider'] = strtolower(trim((string)$settings['provider']));
        $settings['effective_provider'] = self::isLocalDevelopment() ? 'math' : ($settings['provider'] === 'turnstile' ? 'turnstile' : 'math');
        return $settings;
    }

    public static function isTurnstileEnabled(?mysqli $conn = null): bool {
        if (self::isLocalDevelopment()) {
            return false;
        }
        $settings = self::getCaptchaSettings($conn);
        return $settings['provider'] === 'turnstile'
            && $settings['turnstile_site_key'] !== ''
            && $settings['turnstile_secret_key'] !== '';
    }

    public static function getTurnstileSiteKey(?mysqli $conn = null): string {
        return self::getCaptchaSettings($conn)['turnstile_site_key'];
    }

    /**
     * Process user login request and return authentication outcome
     */
    public function attemptLogin(string $email, string $password, string $captcha_input, SecurityHelper $security): array {
        $error_message = "";

        // CAPTCHA Verification
        $captchaError = $this->verifyCaptcha($captcha_input);
        if ($captchaError !== '') {
            return ['success' => false, 'error' => $captchaError];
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

        $sql = "SELECT id, name, email, username, password, blocked, is_verified, institution_id, role, suspension_reason, two_factor_enabled, permissions, technology_id, department_id, force_password_change, staff_status FROM users WHERE email=? OR username=?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return ['success' => false, 'error' => "System error. Please try again."];
        }

        $stmt->bind_param("ss", $email, $email);
        $stmt->execute();
        $stmt->store_result();

        $force_password_change = 0;

        if ($stmt->num_rows < 1) {
            $stmt->close();

            // Roll Number Direct Login Resolution for Students (Multi-Tenant Disambiguation)
            require_once(__DIR__ . '/StudentCredentialService.php');
            $compactRoll = preg_replace('/[^a-zA-Z0-9]/', '', $email);
            $r_check = $this->conn->prepare("
                SELECT DISTINCT s.institution_id
                FROM students s
                WHERE s.roll_no = ? OR REPLACE(REPLACE(s.roll_no, '-', ''), ' ', '') = ?
                LIMIT 25
            ");
            if ($r_check) {
                $r_check->bind_param("ss", $email, $compactRoll);
                $r_check->execute();
                $rcRes = $r_check->get_result();
                $verifiedCandidates = [];

                while ($instRow = $rcRes->fetch_assoc()) {
                    $candInstId = (int)$instRow['institution_id'];
                    $credSvc = new StudentCredentialService($this->conn, $candInstId);
                    $candUser = $credSvc->resolveUserByRollNo($email, $candInstId);
                    if ($candUser && !empty($candUser['password']) && password_verify($password, $candUser['password'])) {
                        $verifiedCandidates[] = $candUser;
                    }
                }
                $r_check->close();

                if (count($verifiedCandidates) === 1) {
                    $resolved = $verifiedCandidates[0];
                    $id = $resolved['user_id'];
                    $name = $resolved['name'];
                    $db_email = $resolved['email'];
                    $db_username = $resolved['username'];
                    $hashed_password = $resolved['password'];
                    $blocked = $resolved['blocked'];
                    $is_verified = $resolved['is_verified'];
                    $institution_id = $resolved['institution_id'];
                    $db_role = 'student';
                    $suspension_reason = $resolved['suspension_reason'];
                    $two_factor_enabled = 0;
                    $permissions = $resolved['permissions'] ?? '';
                    $db_tech_id = $resolved['technology_id'] ?? null;
                    $db_dept_id = $resolved['department_id'] ?? null;
                    $force_password_change = $resolved['force_password_change'] ?? 0;
                    goto auth_verified_account;
                } elseif (count($verifiedCandidates) > 1) {
                    error_log("Tenant isolation guard blocked duplicate roll match across multiple institutions with matching password.");
                    return ['success' => false, 'error' => "Multiple accounts match this login. Please log in using your Username or Email."];
                }
            }

            return ['success' => false, 'error' => "Invalid credentials."];
        }

        if ($stmt->num_rows > 1) {
            $stmt->close();
            error_log("Tenant isolation guard blocked ambiguous login identifier.");
            return ['success' => false, 'error' => "Multiple accounts match this login. Please contact support."];
        }

        $id = $name = $db_email = $db_username = $hashed_password = $blocked = $is_verified = $institution_id = $db_role = $suspension_reason = $two_factor_enabled = $permissions = $db_tech_id = $db_dept_id = $staff_status = null;
        $stmt->bind_result($id, $name, $db_email, $db_username, $hashed_password, $blocked, $is_verified, $institution_id, $db_role, $suspension_reason, $two_factor_enabled, $permissions, $db_tech_id, $db_dept_id, $force_password_change, $staff_status);
        $stmt->fetch();
        $stmt->close();

        auth_verified_account:

        if (!password_verify($password, $hashed_password)) {
            return ['success' => false, 'error' => "Invalid credentials."];
        }

        // Staff Lifecycle Guard: Inactive or Left staff cannot log in (evaluated after password to prevent status enumeration)
        if (!in_array($db_role, ['super_admin', 'institution_admin', 'admin', 'owner', 'student'], true) && in_array($staff_status, ['inactive', 'left'], true)) {
            return ['success' => false, 'error' => "Your staff account is not active. Please contact administration."];
        }

        if ($blocked == 1) {
            $reason_msg = !empty($suspension_reason) ? "<br><strong>Reason:</strong> " . htmlspecialchars($suspension_reason) : "";
            return ['success' => false, 'error' => "Your account has been suspended. Please contact your School/Institute Admin.$reason_msg<br>"];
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
            $stu_q = $this->conn->prepare("SELECT id, status FROM students WHERE username = ? AND institution_id = ?");
            if ($stu_q) {
                $stu_q->bind_param("si", $db_username, $institution_id);
                $stu_q->execute();
                $stu_res = $stu_q->get_result();
                if ($stu_row = $stu_res->fetch_assoc()) {
                    if (($stu_row['status'] ?? '') === 'pending_payment') {
                        return ['success' => false, 'error' => 'Admission is pending first fee payment. Please pay the generated invoice to activate portal access.'];
                    }
                    if (($stu_row['status'] ?? '') === 'pending_confirmation') {
                        return ['success' => false, 'error' => 'Admission payment is received. Portal access will open after final admission confirmation.'];
                    }
                    $resolved_student_id = $stu_row['id'];
                    $is_student = true;
                }
                $stu_q->close();
            }
        }

        if (!$is_student && !empty($db_email)) {
            $stu_q = $this->conn->prepare("SELECT id, status FROM students WHERE email = ? AND institution_id = ?");
            if ($stu_q) {
                $stu_q->bind_param("si", $db_email, $institution_id);
                $stu_q->execute();
                $stu_res = $stu_q->get_result();
                if ($stu_row = $stu_res->fetch_assoc()) {
                    if (($stu_row['status'] ?? '') === 'pending_payment') {
                        return ['success' => false, 'error' => 'Admission is pending first fee payment. Please pay the generated invoice to activate portal access.'];
                    }
                    if (($stu_row['status'] ?? '') === 'pending_confirmation') {
                        return ['success' => false, 'error' => 'Admission payment is received. Portal access will open after final admission confirmation.'];
                    }
                    $resolved_student_id = $stu_row['id'];
                    $is_student = true;
                }
                $stu_q->close();
            }
        }

        $final_role = !empty($db_role) ? $db_role : 'staff';
        if ($db_role === 'student' || ($is_student && empty($db_role))) {
            $final_role = 'student';
        }

        // Permissions Resolution (aligned with app_context.php)
        $parsed_permissions = [];
        if (in_array($final_role, ['super_admin', 'owner', 'institution_admin', 'admin'], true)) {
            $parsed_permissions = ['all'];
        } elseif ($permissions !== null && $permissions !== '') {
            $parsed_permissions = array_values(array_filter(array_map('trim', explode(',', $permissions))));
        } else {
            // Priority 2: Centralized Dynamic Roles Table (roles.permissions)
            $r_stmt = $this->conn->prepare("SELECT permissions FROM roles WHERE role_slug = ? AND institution_id = ? LIMIT 1");
            if ($r_stmt) {
                $r_stmt->bind_param("si", $final_role, $institution_id);
                $r_stmt->execute();
                $r_res = $r_stmt->get_result();
                if ($r_row = $r_res->fetch_assoc()) {
                    $raw_perms = trim((string)($r_row['permissions'] ?? ''));
                    if ($raw_perms !== '') {
                        $parsed_permissions = array_values(array_filter(array_map('trim', explode(',', $raw_perms))));
                    }
                }
                $r_stmt->close();
            }

            // Priority 3: Hardcoded Fallback Platform Defaults
            if (empty($parsed_permissions)) {
                if (in_array($final_role, ['staff', 'teacher', 'hod', 'coordinator'], true)) {
                    $parsed_permissions = ['students', 'attendance', 'performance', 'subjects', 'homework', 'quizzes', 'online_classes', 'announcements'];
                } elseif ($final_role === 'accountant') {
                    $parsed_permissions = ['finance', 'fee_invoices'];
                } elseif ($final_role === 'operator') {
                    $parsed_permissions = ['registration_form', 'registration_records', 'admit_card_builder', 'id_card_builder', 'announcements'];
                } else {
                    $parsed_permissions = []; // Fail-closed! Custom roles without configured permissions NEVER receive 'all'
                }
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
            'permissions'         => $parsed_permissions,
            'force_password_change' => (bool)$force_password_change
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
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return true;
        }

        $security = new SecurityHelper($this->conn);
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $emailAllowed = $security->checkRateLimit('password_reset_email', $email, 3, 900);
        $ipAllowed = $security->checkRateLimit('password_reset_ip', $ip, 10, 900);
        if (!$emailAllowed || !$ipAllowed) {
            return true;
        }

        $check_query = $this->conn->prepare("SELECT id FROM users WHERE email = ?");
        if (!$check_query) return false;
        $check_query->bind_param("s", $email);
        $check_query->execute();
        $check_query->store_result();
        $exists = ($check_query->num_rows > 0);
        $check_query->close();

        $otp = (string)random_int(100000, 999999);
        $_SESSION['reset_otp'] = $otp;
        $_SESSION['reset_otp_time'] = time();
        $_SESSION['reset_email'] = $email;
        $_SESSION['reset_otp_attempts'] = 0;
        unset($_SESSION['otp_verified'], $_SESSION['reset_verified_time']);

        if ($exists) {
            return EmailService::queuePasswordResetOTP($email, $otp);
        }
        return true;
    }

    /**
     * Verify the reset code stored for the current browser session.
     */
    public function verifyPasswordResetOTP(string $otp): string {
        if (!isset($_SESSION['reset_otp'], $_SESSION['reset_otp_time'])) {
            return 'missing';
        }

        if ((time() - (int)$_SESSION['reset_otp_time']) > 300) {
            $this->clearPasswordResetState();
            return 'expired';
        }

        $attempts = (int)($_SESSION['reset_otp_attempts'] ?? 0);
        if ($attempts >= 5) {
            $this->clearPasswordResetState();
            return 'attempts_exceeded';
        }

        if (!preg_match('/^\\d{6}$/', $otp) || !hash_equals((string)$_SESSION['reset_otp'], $otp)) {
            $_SESSION['reset_otp_attempts'] = $attempts + 1;
            if ($_SESSION['reset_otp_attempts'] >= 5) {
                $this->clearPasswordResetState();
                return 'attempts_exceeded';
            }
            return 'invalid';
        }

        $_SESSION['otp_verified'] = true;
        $_SESSION['reset_verified_time'] = time();
        unset($_SESSION['reset_otp'], $_SESSION['reset_otp_time'], $_SESSION['reset_otp_attempts']);
        return 'valid';
    }

    public function clearPasswordResetState(): void {
        unset(
            $_SESSION['reset_email'],
            $_SESSION['reset_otp'],
            $_SESSION['reset_otp_time'],
            $_SESSION['reset_otp_attempts'],
            $_SESSION['otp_verified'],
            $_SESSION['reset_verified_time']
        );
    }

    public static function isValidPassword(string $password): bool {
        return strlen($password) >= 8 && strlen($password) <= 1024;
    }

    /**
     * Execute new password reset
     */
    public function resetPassword(string $email, string $new_password): bool {
        if (!self::isValidPassword($new_password)) {
            return false;
        }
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

    private static function getEnvValue(string $key, string $default = ''): string {
        $value = getenv($key);
        if ($value === false && isset($_ENV[$key])) {
            $value = $_ENV[$key];
        }
        return trim((string)($value === false ? $default : $value));
    }

    private function verifyCaptcha(string $captchaInput): string {
        if (self::isTurnstileEnabled($this->conn)) {
            return $this->verifyTurnstile();
        }

        if (empty($captchaInput) || !isset($_SESSION['captcha_answer']) || (int)$captchaInput !== $_SESSION['captcha_answer']) {
            return "Incorrect CAPTCHA answer. Please try again.";
        }

        return '';
    }

    private function verifyTurnstile(): string {
        $token = trim((string)($_POST['cf-turnstile-response'] ?? ''));
        if ($token === '' || strlen($token) > 2048) {
            return "Please complete security verification.";
        }

        $payload = http_build_query([
            'secret' => self::getCaptchaSettings($this->conn)['turnstile_secret_key'],
            'response' => $token,
            'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
            'idempotency_key' => bin2hex(random_bytes(16)),
        ]);

        $raw = false;
        if (function_exists('curl_init')) {
            $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            ]);
            $raw = curl_exec($ch);
            curl_close($ch);
        } elseif (ini_get('allow_url_fopen')) {
            $raw = @file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false, stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                    'content' => $payload,
                    'timeout' => 5,
                ],
            ]));
        }

        $result = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($result) || empty($result['success']) || (($result['action'] ?? '') !== 'login')) {
            error_log('Turnstile verification failed for login.');
            return "Security verification failed. Please try again.";
        }

        return '';
    }
}
