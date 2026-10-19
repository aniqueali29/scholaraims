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
require_once(__DIR__ . '/RolePermissionCatalog.php');
require_once(__DIR__ . '/InstitutionService.php');

class AuthService {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Privileged and financially sensitive accounts must use two-factor authentication.
     */
    public static function requiresMandatory2FA(string $role, array|string|null $permissions): bool {
        $role = strtolower(trim($role));
        if (in_array($role, ['super_admin', 'owner', 'admin'], true)) {
            return true;
        }

        if (is_string($permissions)) {
            $permissions = array_values(array_filter(array_map('trim', explode(',', $permissions))));
        }
        $permissions = is_array($permissions) ? $permissions : [];
        if (in_array('all', $permissions, true)) {
            return true;
        }

        $sensitive = array_merge(
            RolePermissionCatalog::CATEGORIES['Finance & Payroll'],
            RolePermissionCatalog::CATEGORIES['Administration & Security']
        );
        return (bool)array_intersect($permissions, $sensitive);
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
        $ip = getUserIP();
        $recordAuth = static function(string $outcome, string $reasonCode, array $context = []) use ($security, $ip, $email): void {
            $context['identifier'] = $context['identifier'] ?? $email;
            $context['ip_address'] = $ip;
            $context['event_type'] = $context['event_type'] ?? 'login_attempt';
            $context['authentication_stage'] = $context['authentication_stage'] ?? 'password';
            $context['outcome'] = $outcome;
            $context['reason_code'] = $reasonCode;
            $security->logAuthenticationEvent($context);
        };

        // CAPTCHA Verification
        $captchaError = $this->verifyCaptcha($captcha_input);
        if ($captchaError !== '') {
            $recordAuth('failure', 'captcha_failed', ['authentication_stage' => 'captcha']);
            return ['success' => false, 'error' => $captchaError];
        }

        if (!$security->checkLoginThrottle($ip, $email, 10, 60)) {
            $recordAuth('blocked', 'rate_limited');
            return ['success' => false, 'error' => "Too many failed login attempts. Please wait 1 minute before trying again."];
        }

        if (empty($email)) {
            $error_message .= "Please enter your email or username.<br>";
        }
        if (empty($password)) {
            $error_message .= "Please enter your password.<br>";
        }
        if (!empty($error_message)) {
            $recordAuth('failure', 'missing_credentials');
            return ['success' => false, 'error' => $error_message];
        }

        $sql = "SELECT id, name, email, username, password, blocked, is_verified, institution_id, role, suspension_reason, two_factor_enabled, permissions, technology_id, department_id, force_password_change, staff_status FROM users WHERE email=? OR username=?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            $recordAuth('failure', 'authentication_unavailable');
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
                    $staff_status = 'active';
                    goto auth_verified_account;
                } elseif (count($verifiedCandidates) > 1) {
                    error_log("Tenant isolation guard blocked duplicate roll match across multiple institutions with matching password.");
                    $recordAuth('blocked', 'ambiguous_identifier', ['actor_category' => 'student']);
                    return ['success' => false, 'error' => "Multiple accounts match this login. Please log in using your Username or Email."];
                }
            }

            $recordAuth('failure', 'invalid_credentials');
            return ['success' => false, 'error' => "Invalid credentials."];
        }

        if ($stmt->num_rows > 1) {
            $stmt->close();
            error_log("Tenant isolation guard blocked ambiguous login identifier.");
            $recordAuth('blocked', 'ambiguous_identifier');
            return ['success' => false, 'error' => "Multiple accounts match this login. Please contact support."];
        }

        $id = $name = $db_email = $db_username = $hashed_password = $blocked = $is_verified = $institution_id = $db_role = $suspension_reason = $two_factor_enabled = $permissions = $db_tech_id = $db_dept_id = $staff_status = null;
        $stmt->bind_result($id, $name, $db_email, $db_username, $hashed_password, $blocked, $is_verified, $institution_id, $db_role, $suspension_reason, $two_factor_enabled, $permissions, $db_tech_id, $db_dept_id, $force_password_change, $staff_status);
        $stmt->fetch();
        $stmt->close();

        auth_verified_account:

        $resolvedAuthContext = static function(?int $studentId = null) use ($id, $institution_id, $db_role, $db_email): array {
            $role = (string)($db_role ?? 'staff');
            return [
                'institution_id' => (int)$institution_id,
                'actor_category' => $role === 'student' || $studentId ? 'student' : 'user_admin',
                'user_id' => (int)$id,
                'student_id' => $studentId,
                'role_snapshot' => $role,
                'identifier' => (string)$db_email,
            ];
        };

        if (!password_verify($password, $hashed_password)) {
            $recordAuth('failure', 'invalid_credentials', $resolvedAuthContext());
            return ['success' => false, 'error' => "Invalid credentials."];
        }

        // Staff Lifecycle Guard: Inactive or Left staff cannot log in (evaluated after password to prevent status enumeration)
        if (!in_array($db_role, ['super_admin', 'admin', 'owner', 'student'], true) && in_array($staff_status, ['inactive', 'left'], true)) {
            $recordAuth('blocked', 'staff_inactive', $resolvedAuthContext());
            return ['success' => false, 'error' => "Your staff account is not active. Please contact administration."];
        }

        if ($blocked == 1) {
            $reason_msg = !empty($suspension_reason) ? "<br><strong>Reason:</strong> " . htmlspecialchars($suspension_reason) : "";
            $recordAuth('blocked', 'account_suspended', $resolvedAuthContext());
            return ['success' => false, 'error' => "Your account has been suspended. Please contact your School/Institute Admin.$reason_msg<br>"];
        }

        if ($is_verified != 1 && !InstitutionService::isLoginVerificationBypassActive($this->conn, (int)$institution_id)) {
            $recordAuth('blocked', 'account_unverified', $resolvedAuthContext());
            return ['success' => false, 'error' => "Account not verified. Please check your email."];
        }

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
                        $recordAuth('blocked', 'student_pending_payment', $resolvedAuthContext((int)$stu_row['id']));
                        return ['success' => false, 'error' => 'Admission is pending the admission fee and tuition installment #1.'];
                    }
                    if (($stu_row['status'] ?? '') === 'pending_confirmation') {
                        $recordAuth('blocked', 'student_pending_confirmation', $resolvedAuthContext((int)$stu_row['id']));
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
                        $recordAuth('blocked', 'student_pending_payment', $resolvedAuthContext((int)$stu_row['id']));
                        return ['success' => false, 'error' => 'Admission is pending the admission fee and tuition installment #1.'];
                    }
                    if (($stu_row['status'] ?? '') === 'pending_confirmation') {
                        $recordAuth('blocked', 'student_pending_confirmation', $resolvedAuthContext((int)$stu_row['id']));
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
        if (in_array($final_role, ['super_admin', 'owner', 'admin'], true)) {
            $parsed_permissions = ['all'];
        } elseif ($permissions !== null) {
            // NULL means inherit from the role. An empty string is an explicit
            // user-level deny-all override saved by Module Authorization Control.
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
                $parsed_permissions = RolePermissionCatalog::permissionsForRole($final_role);
            }
        }

        $two_factor_is_active = (int)($two_factor_enabled ?? 0) === 1;
        $requires_two_factor = $two_factor_is_active;
        $force_two_factor_setup = self::requiresMandatory2FA($final_role, $parsed_permissions)
            && !$two_factor_is_active;

        $finalAuthContext = $resolvedAuthContext($resolved_student_id ? (int)$resolved_student_id : null);
        $finalAuthContext['role_snapshot'] = $final_role;
        if ($requires_two_factor) {
            $finalAuthContext['event_type'] = 'login_challenge';
            $recordAuth('success', 'two_factor_required', $finalAuthContext);
        }

        return [
            'success'             => true,
            'require_2fa'         => $requires_two_factor,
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
            'force_2fa_setup'     => $force_two_factor_setup,
            'force_password_change' => (bool)$force_password_change
        ];
    }

    /**
     * Get 2FA secret and status for user
     */
    public function get2FAStatus(int $userId, int $institutionId): array {
        $stmt = $this->conn->prepare("SELECT two_factor_enabled, two_factor_secret FROM users WHERE id = ? AND institution_id = ?");
        if (!$stmt) return ['enabled' => 0, 'secret' => ''];
        $stmt->bind_param("ii", $userId, $institutionId);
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
    public function save2FASecret(int $userId, string $secret, int $institutionId): bool {
        $upd = $this->conn->prepare("UPDATE users SET two_factor_secret = ? WHERE id = ? AND institution_id = ?");
        if (!$upd) return false;
        $upd->bind_param("sii", $secret, $userId, $institutionId);
        $res = $upd->execute();
        $upd->close();
        return $res;
    }

    /**
     * Toggle 2FA state (enable/disable)
     */
    public function toggle2FA(int $userId, bool $enable, int $institutionId): bool {
        if ($enable) {
            $upd = $this->conn->prepare("UPDATE users SET two_factor_enabled = 1 WHERE id = ? AND institution_id = ?");
            if (!$upd) return false;
            $upd->bind_param("ii", $userId, $institutionId);
        } else {
            $upd = $this->conn->prepare("UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL WHERE id = ? AND institution_id = ?");
            if (!$upd) return false;
            $upd->bind_param("ii", $userId, $institutionId);
        }
        $res = $upd->execute();
        $upd->close();
        return $res;
    }

    public function enable2FA(int $userId, string $secret, int $institutionId): bool {
        if ($secret === '') return false;
        $upd = $this->conn->prepare(
            'UPDATE users SET two_factor_secret = ?, two_factor_enabled = 1 WHERE id = ? AND institution_id = ? AND blocked = 0'
        );
        if (!$upd) return false;
        $upd->bind_param('sii', $secret, $userId, $institutionId);
        $ok = $upd->execute() && $upd->affected_rows === 1;
        $upd->close();
        return $ok;
    }

    public function verifyCurrentPassword(int $userId, int $institutionId, string $password): bool {
        $stmt = $this->conn->prepare("SELECT password FROM users WHERE id = ? AND institution_id = ? AND blocked = 0 LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param('ii', $userId, $institutionId);
        $stmt->execute();
        $hash = (string)($stmt->get_result()->fetch_assoc()['password'] ?? '');
        $stmt->close();
        return $hash !== '' && password_verify($password, $hash);
    }

    /**
     * Request password reset OTP
     */
    public function requestPasswordResetOTP(string $email): bool {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->recordRecoveryEvent(null, $email, 'password_reset_request', 'failure', 'invalid_identifier');
            return true;
        }

        $security = new SecurityHelper($this->conn);
        $ip = getUserIP();
        $emailAllowed = $security->checkRateLimit('password_reset_email', $email, 3, 900);
        $ipAllowed = $security->checkRateLimit('password_reset_ip', $ip, 10, 900);
        if (!$emailAllowed || !$ipAllowed) {
            $this->recordRecoveryEvent(null, $email, 'password_reset_request', 'blocked', 'rate_limited');
            return true;
        }

        $account = $this->resolveUniqueAccountByEmail($email);

        if (!$account) {
            $this->recordRecoveryEvent(null, $email, 'password_reset_request', 'success', 'request_accepted');
            return true;
        }

        $otp = (string)random_int(100000, 999999);
        $delivery = EmailService::sendPasswordResetOTPResult($email, $otp, (int)$account['institution_id'], [
            'business_type' => 'user_password_reset',
            'business_id' => (string)$account['id'],
            'recipient_owner_type' => 'user',
            'recipient_owner_id' => (string)$account['id'],
        ]);
        if (!empty($delivery['accepted'])) {
            $_SESSION['reset_otp'] = $otp;
            $_SESSION['reset_otp_time'] = time();
            $_SESSION['reset_email'] = $email;
            $_SESSION['reset_otp_attempts'] = 0;
            $_SESSION['reset_user_id'] = (int)$account['id'];
            $_SESSION['reset_institution_id'] = (int)$account['institution_id'];
            $_SESSION['reset_role'] = (string)($account['role'] ?? '');
            $_SESSION['reset_student_id'] = (int)($account['student_id'] ?? 0);
            unset($_SESSION['otp_verified'], $_SESSION['reset_verified_time']);
        }
        $this->recordRecoveryEvent(
            $account,
            $email,
            'password_reset_request',
            !empty($delivery['accepted']) ? 'success' : 'failure',
            !empty($delivery['accepted']) ? 'reset_code_issued' : 'delivery_staging_failed'
        );
        return !empty($delivery['accepted']);
    }

    /**
     * Verify the reset code stored for the current browser session.
     */
    public function verifyPasswordResetOTP(string $otp): string {
        $account = $this->passwordResetSessionContext();
        $identifier = (string)($_SESSION['reset_email'] ?? 'unknown');
        if (!isset($_SESSION['reset_otp'], $_SESSION['reset_otp_time'])) {
            $this->recordRecoveryEvent($account, $identifier, 'password_reset_code', 'failure', 'challenge_missing');
            return 'missing';
        }

        if ((time() - (int)$_SESSION['reset_otp_time']) > 300) {
            $this->recordRecoveryEvent($account, $identifier, 'password_reset_code', 'expired', 'challenge_expired');
            $this->clearPasswordResetState();
            return 'expired';
        }

        $attempts = (int)($_SESSION['reset_otp_attempts'] ?? 0);
        if ($attempts >= 5) {
            $this->recordRecoveryEvent($account, $identifier, 'password_reset_code', 'blocked', 'attempts_exceeded');
            $this->clearPasswordResetState();
            return 'attempts_exceeded';
        }

        if (!preg_match('/^\\d{6}$/', $otp) || !hash_equals((string)$_SESSION['reset_otp'], $otp)) {
            $_SESSION['reset_otp_attempts'] = $attempts + 1;
            if ($_SESSION['reset_otp_attempts'] >= 5) {
                $this->recordRecoveryEvent($account, $identifier, 'password_reset_code', 'blocked', 'attempts_exceeded');
                $this->clearPasswordResetState();
                return 'attempts_exceeded';
            }
            $this->recordRecoveryEvent($account, $identifier, 'password_reset_code', 'failure', 'invalid_code');
            return 'invalid';
        }

        $_SESSION['otp_verified'] = true;
        $_SESSION['reset_verified_time'] = time();
        unset($_SESSION['reset_otp'], $_SESSION['reset_otp_time'], $_SESSION['reset_otp_attempts']);
        $this->recordRecoveryEvent($account, $identifier, 'password_reset_code', 'success', 'challenge_verified');
        return 'valid';
    }

    public function clearPasswordResetState(): void {
        unset(
            $_SESSION['reset_email'],
            $_SESSION['reset_user_id'],
            $_SESSION['reset_institution_id'],
            $_SESSION['reset_role'],
            $_SESSION['reset_student_id'],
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
        $userId = (int)($_SESSION['reset_user_id'] ?? 0);
        $institutionId = (int)($_SESSION['reset_institution_id'] ?? 0);
        $email = strtolower(trim($email));
        if ($userId <= 0 || $institutionId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        try {
            $this->conn->begin_transaction();
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $update_query = $this->conn->prepare("UPDATE users SET password = ? WHERE id = ? AND institution_id = ? AND email = ?");
            if (!$update_query) throw new RuntimeException('Unable to prepare password update.');
            $update_query->bind_param("siis", $hashed_password, $userId, $institutionId, $email);
            $res = $update_query->execute() && $update_query->affected_rows === 1;
            $update_query->close();
            if (!$res) {
                $this->conn->rollback();
                return false;
            }
            $delivery = EmailService::sendPasswordChangedResult($email, $institutionId, [
                'business_type' => 'user_password_reset',
                'business_id' => (string)$userId,
                'recipient_owner_type' => 'user',
                'recipient_owner_id' => (string)$userId,
                'transactional_outbox' => true,
            ]);
            if (($delivery['status'] ?? '') === 'failed') {
                throw new RuntimeException('Password change notice could not be staged for delivery.');
            }
            if (!$this->recordRecoveryEvent($this->passwordResetSessionContext(), $email, 'password_reset_completed', 'success', 'password_updated')) {
                throw new RuntimeException('Password reset security event could not be recorded.');
            }
            $this->conn->commit();
            try {
                EmailService::dispatchStagedResult($institutionId, $delivery);
            } catch (Throwable $e) {
                error_log('Password change notice dispatch failed after commit: ' . $e->getMessage());
            }
            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            $this->recordRecoveryEvent($this->passwordResetSessionContext(), $email, 'password_reset_completed', 'failure', 'password_update_failed');
            error_log('Password reset completion failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Resend account verification email link
     */
    public function resendVerificationLink(string $email): array {
        $neutral = [
            'success' => true,
            'message' => 'If an unverified account matches that address, a new verification link will be sent.',
            'type' => 'info',
        ];
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $neutral;
        }

        $security = new SecurityHelper($this->conn);
        $ip = getUserIP();
        if (!$security->checkRateLimit('verification_resend_email', $email, 3, 900)
            || !$security->checkRateLimit('verification_resend_ip', $ip, 10, 900)) {
            return $neutral;
        }

        $account = $this->resolveUniqueAccountByEmail($email);
        if (!$account || (int)$account['is_verified'] === 1) {
            return $neutral;
        }

        $id = (int)$account['id'];
        $institutionId = (int)$account['institution_id'];
        try {
            $delivery = MailService::stageSecureIntentResult($institutionId, $email, 'auth_verify', $id);
            MailService::dispatchStagedResult($institutionId, $delivery);
        } catch (Throwable $e) {
            error_log('Verification resend failed: ' . $e->getMessage());
        }

        return $neutral;
    }

    public function verifyEmailToken(string $token): bool {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            $this->recordRecoveryEvent(null, 'email-verification', 'email_verification', 'failure', 'invalid_token');
            return false;
        }
        $tokenHash = hash('sha256', $token);
        $stmt = $this->conn->prepare(
            "SELECT u.id, u.institution_id, u.email, u.name, u.role,
                    (SELECT MIN(s.id) FROM students s WHERE s.institution_id = u.institution_id
                     AND (s.email = u.email OR (u.username IS NOT NULL AND s.username = u.username))) AS student_id,
                    t.id AS secure_token_id
             FROM staff_password_tokens t
             JOIN users u ON u.id = t.user_id AND u.institution_id = t.institution_id
             WHERE t.token_hash = ? AND t.purpose = 'verify' AND t.used_at IS NULL
               AND t.expires_at > NOW() AND u.is_verified = 0 LIMIT 2"
        );
        if (!$stmt) return false;
        $stmt->bind_param('s', $tokenHash);
        $stmt->execute();
        $result = $stmt->get_result();
        $secureToken = $result->num_rows === 1;
        $account = $secureToken ? $result->fetch_assoc() : null;
        $stmt->close();
        if (!$account) {
            $stmt = $this->conn->prepare(
                "SELECT u.id, u.institution_id, u.email, u.name, u.role,
                        (SELECT MIN(s.id) FROM students s WHERE s.institution_id = u.institution_id
                         AND (s.email = u.email OR (u.username IS NOT NULL AND s.username = u.username))) AS student_id
                 FROM users u WHERE u.verification_token = ? AND u.is_verified = 0 LIMIT 2"
            );
            if (!$stmt) return false;
            $stmt->bind_param('s', $token);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows !== 1) {
                $stmt->close();
                $this->recordRecoveryEvent(null, 'email-verification', 'email_verification', 'failure', 'invalid_or_expired_token');
                return false;
            }
            $account = $result->fetch_assoc();
            $stmt->close();
        }

        $id = (int)$account['id'];
        $institutionId = (int)$account['institution_id'];
        try {
            $this->conn->begin_transaction();
            $updateSql = $secureToken
                ? 'UPDATE users SET is_verified = 1, verification_token = NULL WHERE id = ? AND institution_id = ? AND is_verified = 0'
                : 'UPDATE users SET is_verified = 1, verification_token = NULL WHERE id = ? AND institution_id = ? AND verification_token = ?';
            $update = $this->conn->prepare($updateSql);
            if (!$update) throw new RuntimeException('Unable to prepare email verification.');
            if ($secureToken) {
                $update->bind_param('ii', $id, $institutionId);
            } else {
                $update->bind_param('iis', $id, $institutionId, $token);
            }
            $verified = $update->execute() && $update->affected_rows === 1;
            $update->close();
            if (!$verified) {
                $this->conn->rollback();
                return false;
            }
            if ($secureToken) {
                $secureTokenId = (int)$account['secure_token_id'];
                $consume = $this->conn->prepare(
                    "UPDATE staff_password_tokens SET used_at = NOW()
                     WHERE id = ? AND institution_id = ? AND user_id = ? AND purpose = 'verify' AND used_at IS NULL"
                );
                if (!$consume) throw new RuntimeException('Unable to consume verification token.');
                $consume->bind_param('iii', $secureTokenId, $institutionId, $id);
                $consumed = $consume->execute() && $consume->affected_rows === 1;
                $consume->close();
                if (!$consumed) throw new RuntimeException('Verification token was already consumed.');
            }
            $delivery = EmailService::sendWelcomeEmailResult(
                (string)$account['email'],
                (string)$account['name'],
                $institutionId,
                [
                    'business_type' => 'email_verification',
                    'business_id' => (string)$id,
                    'recipient_owner_type' => 'user',
                    'recipient_owner_id' => (string)$id,
                    'transactional_outbox' => true,
                ]
            );
            if (($delivery['status'] ?? '') === 'failed') {
                throw new RuntimeException('Welcome email could not be staged for delivery.');
            }
            $verifiedAccount = [
                'id' => $id,
                'institution_id' => $institutionId,
                'role' => (string)($account['role'] ?? ''),
                'student_id' => (int)($account['student_id'] ?? 0),
            ];
            if (!$this->recordRecoveryEvent($verifiedAccount, (string)$account['email'], 'email_verification', 'success', 'email_verified')) {
                throw new RuntimeException('Email verification security event could not be recorded.');
            }
            $this->conn->commit();
            try {
                EmailService::dispatchStagedResult($institutionId, $delivery);
            } catch (Throwable $e) {
                error_log('Welcome email dispatch failed after commit: ' . $e->getMessage());
            }
            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            $this->recordRecoveryEvent([
                'id' => $id,
                'institution_id' => $institutionId,
                'role' => (string)($account['role'] ?? ''),
                'student_id' => (int)($account['student_id'] ?? 0),
            ], (string)$account['email'], 'email_verification', 'failure', 'verification_failed');
            error_log('Email verification failed: ' . $e->getMessage());
            return false;
        }
    }

    private function resolveUniqueAccountByEmail(string $email): ?array {
        $stmt = $this->conn->prepare(
            "SELECT u.id, u.institution_id, u.is_verified, u.role,
                    (SELECT MIN(s.id) FROM students s WHERE s.institution_id = u.institution_id
                     AND (s.email = u.email OR (u.username IS NOT NULL AND s.username = u.username))) AS student_id
             FROM users u WHERE u.email = ? LIMIT 2"
        );
        if (!$stmt) return null;
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $account = $result->num_rows === 1 ? $result->fetch_assoc() : null;
        $stmt->close();
        return $account ?: null;
    }

    private function passwordResetSessionContext(): ?array {
        $userId = (int)($_SESSION['reset_user_id'] ?? 0);
        $institutionId = (int)($_SESSION['reset_institution_id'] ?? 0);
        if ($userId <= 0 || $institutionId <= 0) return null;
        return [
            'id' => $userId,
            'institution_id' => $institutionId,
            'role' => (string)($_SESSION['reset_role'] ?? ''),
            'student_id' => (int)($_SESSION['reset_student_id'] ?? 0),
        ];
    }

    private function recordRecoveryEvent(?array $account, string $identifier, string $eventType, string $outcome, string $reason): bool {
        $role = strtolower((string)($account['role'] ?? ''));
        $studentId = (int)($account['student_id'] ?? 0);
        return (new AuthenticationEventService($this->conn))->record([
            'institution_id' => (int)($account['institution_id'] ?? 0),
            'actor_category' => ($role === 'student' || $studentId > 0) ? 'student' : ($account ? 'user_admin' : 'unknown'),
            'user_id' => (int)($account['id'] ?? 0),
            'student_id' => $studentId,
            'role_snapshot' => $role ?: null,
            'identifier' => $identifier,
            'event_type' => $eventType,
            'authentication_stage' => 'recovery',
            'outcome' => $outcome,
            'reason_code' => $reason,
        ]);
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
            'remoteip' => getUserIP(),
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
