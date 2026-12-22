<?php
/**
 * ScholarAIMS - Institution Profile & Configuration Service
 * Encapsulates institution metadata, visual branding, SMTP mail delivery,
 * and encrypted SMS / WhatsApp messaging gateway settings.
 */

if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}

require_once(__DIR__ . '/security.php');
require_once(__DIR__ . '/email_service.php');
require_once(__DIR__ . '/audit_helpers.php');
require_once(__DIR__ . '/sms_helper.php');

class InstitutionService {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Retrieve complete profile metadata, branding, academic context, and gateway settings
     */
    public function getProfileData(int $institutionId, ?string $requestedTab = null): array {
        // Fetch Institution Info
        $stmt = $this->conn->prepare("SELECT * FROM institutions WHERE id = ?");
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $institution = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$institution) {
            return ['success' => false, 'message' => 'Institution not found.'];
        }

        // Active Session
        $global_active_session_id = (int)($institution['active_session_id'] ?? 0);

        // Enabled Modules
        $enabled_modules = explode(',', $institution['enabled_modules'] ?? '');
        $enabled_modules = array_map('trim', $enabled_modules);

        // Academic Sessions
        $academic_sessions = [];
        $sess_stmt = $this->conn->prepare("SELECT * FROM academic_sessions WHERE institution_id = ? ORDER BY start_date DESC");
        $sess_stmt->bind_param("i", $institutionId);
        $sess_stmt->execute();
        $sess_res = $sess_stmt->get_result();
        while ($sr = $sess_res->fetch_assoc()) {
            $academic_sessions[] = $sr;
        }
        $sess_stmt->close();

        // Departments Count
        $dept_stmt = $this->conn->prepare("SELECT COUNT(*) as cnt FROM departments WHERE institution_id = ?");
        $dept_stmt->bind_param("i", $institutionId);
        $dept_stmt->execute();
        $dept_count = (int)($dept_stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $dept_stmt->close();

        // Classes Count
        $class_stmt = $this->conn->prepare("SELECT COUNT(DISTINCT class_name) as cnt FROM students WHERE institution_id = ? AND class_name != ''");
        $class_stmt->bind_param("i", $institutionId);
        $class_stmt->execute();
        $class_count = (int)($class_stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $class_stmt->close();

        // Students Count
        $stu_stmt = $this->conn->prepare("SELECT COUNT(*) as cnt FROM students WHERE institution_id = ?");
        $stu_stmt->bind_param("i", $institutionId);
        $stu_stmt->execute();
        $student_count = (int)($stu_stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stu_stmt->close();

        // SMS / WhatsApp Settings
        $sms_stmt = $this->conn->prepare("SELECT
            enable_sms, messaging_mode, messaging_service,
            twilio_sid, twilio_phone, twilio_whatsapp_sid, twilio_whatsapp_phone, twilio_whatsapp_content_sid,
            (twilio_token IS NOT NULL AND twilio_token <> '') AS twilio_token_configured,
            (twilio_whatsapp_token IS NOT NULL AND twilio_whatsapp_token <> '') AS twilio_whatsapp_token_configured,
            smsgate_username, smsgate_local_ip, smsgate_local_port, smsgate_allow_insecure_lan,
            smsgate_device_id, smsgate_cloud_url,
            (smsgate_password IS NOT NULL AND smsgate_password <> '') AS smsgate_password_configured,
            sms_batch_size, sms_batch_delay, sms_require_consent, sms_daily_segment_limit, sms_max_segments_per_message,
            sms_default_country_calling_code, sms_timezone, sms_quiet_hours_enabled, sms_quiet_start, sms_quiet_end,
            enable_sms_checkin, enable_sms_checkout, enable_sms_absent, enable_sms_announcement, enable_sms_fees,
            sms_template_checkin, sms_template_checkout, sms_template_absent, sms_template_announcement, sms_template_fees
            FROM global_attendance_settings WHERE institution_id = ?");
        $sms_stmt->bind_param("i", $institutionId);
        $sms_stmt->execute();
        $sms_settings = $sms_stmt->get_result()->fetch_assoc() ?: [];
        $sms_stmt->close();

        $captcha_settings = $this->getCaptchaSettings();

        // Tab Persistence
        $allowed_tabs = ['tab-branding', 'tab-leadership', 'tab-academic', 'tab-smtp', 'tab-sms', 'tab-captcha', 'tab-security-testing'];
        $active_tab = ($requestedTab && in_array($requestedTab, $allowed_tabs)) ? $requestedTab : 'tab-branding';

        return [
            'success'                  => true,
            'institution'              => $institution,
            'institution_id'           => $institutionId,
            'global_active_session_id' => $global_active_session_id,
            'enabled_modules'          => $enabled_modules,
            'academic_sessions'        => $academic_sessions,
            'dept_count'               => $dept_count,
            'class_count'              => $class_count,
            'student_count'            => $student_count,
            'sms_settings'             => $sms_settings,
            'captcha_settings'         => $captcha_settings,
            'active_tab'               => $active_tab,
            'displayLogo'              => getInstitutionLogo($institution),
            'displaySmallLogo'         => getInstitutionSmallLogo($institution),
            'displayFavicon'           => getInstitutionFavicon($institution)
        ];
    }

    public function getCaptchaSettings(): array {
        $settings = [
            'captcha_provider' => 'math',
            'turnstile_site_key' => '',
            'turnstile_secret_key' => '',
        ];

        $stmt = $this->conn->prepare("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)");
        if ($stmt) {
            foreach ($settings as $key => $value) {
                $stmt->bind_param("ss", $key, $value);
                $stmt->execute();
            }
            $stmt->close();
        }

        $res = $this->conn->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('captcha_provider', 'turnstile_site_key', 'turnstile_secret_key')");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $key = $row['setting_key'];
                if (isset($settings[$key])) {
                    $settings[$key] = (string)($row['setting_value'] ?? '');
                }
            }
        }

        return $settings;
    }

    public function updateCaptchaSettings(int $institutionId, array $data, string $userEmail): array {
        $provider = strtolower(trim((string)($data['captcha_provider'] ?? 'math')));
        if (!in_array($provider, ['math', 'turnstile'], true)) {
            return ['success' => false, 'message' => 'Invalid CAPTCHA provider selected.'];
        }

        $siteKey = trim((string)($data['turnstile_site_key'] ?? ''));
        $secretReplacement = trim((string)($data['turnstile_secret_key'] ?? ''));
        $secretKey = $secretReplacement !== ''
            ? $secretReplacement
            : trim((string)($this->getCaptchaSettings()['turnstile_secret_key'] ?? ''));
        if ($provider === 'turnstile' && ($siteKey === '' || $secretKey === '')) {
            return ['success' => false, 'message' => 'Turnstile site key and secret key are required.'];
        }

        $settings = [
            'captcha_provider' => $provider,
            'turnstile_site_key' => $siteKey,
            'turnstile_secret_key' => $secretKey,
        ];

        $stmt = $this->conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Could not prepare CAPTCHA settings update.'];
        }

        foreach ($settings as $key => $value) {
            $stmt->bind_param("ss", $key, $value);
            if (!$stmt->execute()) {
                $stmt->close();
                return ['success' => false, 'message' => 'Could not save CAPTCHA settings.'];
            }
        }
        $stmt->close();

        logAdminAction($this->conn, $institutionId, $userEmail, 'CAPTCHA_SETTINGS_UPDATE', 'Updated login CAPTCHA provider to ' . $provider . '.');
        return ['success' => true, 'message' => 'CAPTCHA settings saved successfully.'];
    }

    public function getLoginSecuritySettings(int $institutionId): array {
        $untilKey = 'verification_bypass_until_' . $institutionId;
        $reasonKey = 'verification_bypass_reason_' . $institutionId;
        $settings = [
            $untilKey => '0',
            $reasonKey => '',
        ];
        $stmt = $this->conn->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN (?, ?)");
        if ($stmt) {
            $stmt->bind_param('ss', $untilKey, $reasonKey);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                if (array_key_exists($row['setting_key'], $settings)) {
                    $settings[$row['setting_key']] = (string)($row['setting_value'] ?? '');
                }
            }
            $stmt->close();
        }

        $until = max(0, (int)$settings[$untilKey]);
        return [
            'active' => $until > time(),
            'until' => $until,
            'reason' => $settings[$reasonKey],
        ];
    }

    public static function isLoginVerificationBypassActive(mysqli $conn, int $institutionId): bool {
        if ($institutionId <= 0) return false;
        $key = 'verification_bypass_until_' . $institutionId;
        $stmt = $conn->prepare("SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1");
        if ($stmt) $stmt->bind_param('s', $key);
        if (!$stmt || !$stmt->execute()) {
            if ($stmt) $stmt->close();
            return false;
        }
        $value = (int)($stmt->get_result()->fetch_assoc()['setting_value'] ?? 0);
        $stmt->close();
        return $value > time();
    }

    public function updateLoginSecuritySettings(int $institutionId, array $data, string $userEmail, bool $canManage): array {
        if (!$canManage) {
            return ['success' => false, 'message' => 'Only an Super Admin can change login verification testing controls.'];
        }

        $enabled = isset($data['verification_bypass_enabled']) && $data['verification_bypass_enabled'] === '1';
        $duration = (int)($data['verification_bypass_duration'] ?? 15);
        if (!in_array($duration, [15, 60, 240], true)) {
            return ['success' => false, 'message' => 'Invalid bypass duration selected.'];
        }
        $reason = mb_substr(trim((string)($data['verification_bypass_reason'] ?? '')), 0, 200);
        if ($enabled && $reason === '') {
            return ['success' => false, 'message' => 'Enter a testing reason before enabling the bypass.'];
        }

        $until = $enabled ? time() + ($duration * 60) : 0;
        $settings = [
            'verification_bypass_until_' . $institutionId => (string)$until,
            'verification_bypass_reason_' . $institutionId => $enabled ? $reason : '',
        ];
        $stmt = $this->conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Could not prepare login security settings update.'];
        }
        foreach ($settings as $key => $value) {
            $stmt->bind_param('ss', $key, $value);
            if (!$stmt->execute()) {
                $stmt->close();
                return ['success' => false, 'message' => 'Could not save login security settings.'];
            }
        }
        $stmt->close();

        $details = $enabled
            ? 'Temporarily bypassed account verification until ' . date('Y-m-d H:i:s T', $until) . '. Reason: ' . $reason
            : 'Disabled the temporary account verification bypass.';
        logAdminAction($this->conn, $institutionId, $userEmail, 'LOGIN_VERIFICATION_BYPASS_UPDATE', $details);

        return [
            'success' => true,
            'message' => $enabled
                ? 'Verification bypass enabled temporarily. It will turn off automatically.'
                : 'Verification bypass disabled.',
        ];
    }

    /** Only columns owned by this form may be written, even with concurrent editors. */
    public function saveProfileSection(int $institutionId, array $data, string $userEmail): array {
        $sections = [
            'details' => ['institution_name', 'phone', 'website'],
            'address' => ['address', 'city', 'state', 'postal_code'],
            'leadership' => ['principal_name', 'principal_phone'],
            'currency' => ['currency_symbol', 'currency_code', 'currency_name'],
        ];
        $section = $data['profile_section'] ?? null;
        if ($institutionId <= 0 || !is_string($section) || !isset($sections[$section])) {
            return ['success' => false, 'message' => 'Invalid profile section.'];
        }

        $values = [];
        foreach ($sections[$section] as $column) {
            if (!is_string($data[$column] ?? null)) {
                return ['success' => false, 'message' => 'Incomplete section. Refresh and try again.'];
            }
            $values[$column] = trim($data[$column]);
        }
        if ($section === 'details' && $values['institution_name'] === '') {
            return ['success' => false, 'message' => 'Enter the institution name.'];
        }
        if ($section === 'currency' && in_array('', $values, true)) {
            return ['success' => false, 'message' => 'Enter the currency symbol, code and name.'];
        }

        $assignments = implode(' = ?, ', $sections[$section]) . ' = ?';
        $stmt = $this->conn->prepare("UPDATE institutions SET $assignments WHERE id = ?");
        $params = array_values($values);
        $params[] = $institutionId;
        $stmt->bind_param(str_repeat('s', count($values)) . 'i', ...$params);
        $saved = $stmt->execute();
        $stmt->close();
        if (!$saved) {
            return ['success' => false, 'message' => 'Could not save this section.'];
        }
        unset($_SESSION['institution_cache']);
        logAdminAction($this->conn, $institutionId, $userEmail, 'INSTITUTION_PROFILE_UPDATE', "Saved institution profile section: $section");
        return ['success' => true, 'message' => 'Section saved.'];
    }

    /**
     * Update general institution profile details, currencies, and branding
     */
    public function updateGeneralProfile(int $institutionId, array $data, ?array $files, string $userEmail): array {
        // Fetch current institution
        $stmt_curr = $this->conn->prepare("SELECT * FROM institutions WHERE id = ?");
        $stmt_curr->bind_param("i", $institutionId);
        $stmt_curr->execute();
        $institution = $stmt_curr->get_result()->fetch_assoc();
        $stmt_curr->close();

        if (!$institution) {
            return ['success' => false, 'message' => 'Institution not found.'];
        }

        $institution_name = trim($data['institution_name'] ?? '');
        $phone            = trim($data['phone'] ?? '');
        $website          = trim($data['website'] ?? '');
        $address          = trim($data['address'] ?? '');
        $city             = trim($data['city'] ?? '');
        $state            = trim($data['state'] ?? '');
        $postal_code      = trim($data['postal_code'] ?? '');
        $principal_name   = trim($data['principal_name'] ?? '');
        $principal_phone  = trim($data['principal_phone'] ?? '');

        $INST_CURRENCY_SYMBOL = trim($data['currency_symbol'] ?? '') ?: 'Rs.';
        $INST_CURRENCY_CODE   = trim($data['currency_code'] ?? '') ?: 'PKR';
        $INST_CURRENCY_NAME   = trim($data['currency_name'] ?? '') ?: 'Rupees';

        $logo_path        = $institution['logo_path'];
        $logo_small_path  = $institution['logo_small_path'] ?? null;
        $favicon_path     = $institution['favicon_path'] ?? null;

        // Handle File Uploads (if sent via standard POST form)
        if ($files && isset($files['logo']) && ($files['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $validation = validateUploadedFile($files['logo'], ['image'], 5 * 1024 * 1024);
            if (!$validation['valid']) {
                return ['success' => false, 'message' => 'Logo validation failed: ' . $validation['error']];
            }
            $upload_dir = '../uploads/institutions/logos/';
            if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
            $file_name = uniqid() . '_' . time() . '.' . $validation['ext'];
            if (move_uploaded_file($files['logo']['tmp_name'], $upload_dir . $file_name)) {
                $logo_path = 'uploads/institutions/logos/' . $file_name;
            } else {
                return ['success' => false, 'message' => 'Failed to save institution logo file to disk.'];
            }
        }

        if ($files && isset($files['favicon']) && ($files['favicon']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $validation = validateUploadedFile($files['favicon'], ['image'], 2 * 1024 * 1024);
            if (!$validation['valid']) {
                return ['success' => false, 'message' => 'Favicon validation failed: ' . $validation['error']];
            }
            $upload_dir = '../uploads/institutions/favicons/';
            if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
            $file_name = 'favicon_' . uniqid() . '.' . $validation['ext'];
            if (move_uploaded_file($files['favicon']['tmp_name'], $upload_dir . $file_name)) {
                $favicon_path = 'uploads/institutions/favicons/' . $file_name;
            } else {
                return ['success' => false, 'message' => 'Failed to save institution favicon file to disk.'];
            }
        }

        $stmt = $this->conn->prepare("UPDATE institutions SET institution_name=?, phone=?, website=?, address=?, city=?, state=?, postal_code=?, principal_name=?, principal_phone=?, logo_path=?, logo_small_path=?, favicon_path=?, currency_symbol=?, currency_code=?, currency_name=? WHERE id=?");
        $stmt->bind_param("sssssssssssssssi", $institution_name, $phone, $website, $address, $city, $state, $postal_code, $principal_name, $principal_phone, $logo_path, $logo_small_path, $favicon_path, $INST_CURRENCY_SYMBOL, $INST_CURRENCY_CODE, $INST_CURRENCY_NAME, $institutionId);

        if ($stmt->execute()) {
            if (session_status() !== PHP_SESSION_NONE) {
                unset($_SESSION['institution_cache']);
                if (isset($_SESSION['user_default_session_id']) && $_SESSION['user_default_session_id'] === null) {
                    unset($_SESSION['user_default_session_id']);
                }
            }

            $changes = [];
            if (($institution['institution_name'] ?? '') !== $institution_name) $changes[] = "Name: '{$institution['institution_name']}' -> '$institution_name'";
            if (($institution['phone'] ?? '') !== $phone) $changes[] = "Phone updated";
            if (($institution['website'] ?? '') !== $website) $changes[] = "Website updated";
            if (($institution['currency_code'] ?? '') !== $INST_CURRENCY_CODE) $changes[] = "Currency: '{$institution['currency_code']}' -> '$INST_CURRENCY_CODE'";
            if (($institution['principal_name'] ?? '') !== $principal_name) $changes[] = "Principal: '$principal_name'";

            $change_str = !empty($changes) ? " Changes: " . implode(", ", $changes) : " No field changes detected";
            logAdminAction($this->conn, $institutionId, $userEmail, "INSTITUTION_PROFILE_UPDATE", "Updated profile details for: $institution_name." . $change_str);
            $stmt->close();
            return ['success' => true, 'message' => 'Profile updated successfully!'];
        } else {
            $err = $stmt->error;
            $stmt->close();
            return ['success' => false, 'message' => "Database Error: Failed to update profile. " . $err];
        }
    }

    /**
     * Handle instant AJAX file uploads for Logo, Small Logo, and Favicon
     */
    public function handleBrandUpload(int $institutionId, string $type, array $file, string $userEmail): array {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'File upload error code: ' . $file['error']];
        }

        if ($type === 'logo') {
            $validation = validateUploadedFile($file, ['image'], 5 * 1024 * 1024);
            if (!$validation['valid']) return ['success' => false, 'message' => $validation['error']];
            $ext = $validation['ext'];
            $upload_dir = '../uploads/institutions/logos/';
            if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
            $fname = uniqid() . '_' . time() . '.' . $ext;
            if (move_uploaded_file($file['tmp_name'], $upload_dir . $fname)) {
                $path = 'uploads/institutions/logos/' . $fname;
                $s = $this->conn->prepare("UPDATE institutions SET logo_path=? WHERE id=?");
                $s->bind_param('si', $path, $institutionId);
                $s->execute();
                $s->close();
                if (isset($_SESSION['institution_cache'])) unset($_SESSION['institution_cache']);
                logAdminAction($this->conn, $institutionId, $userEmail, "BRANDING_LOGO_UPDATE", "Updated institution branding logo");
                return ['success' => true, 'message' => 'Logo updated!', 'path' => '../' . $path];
            }
            return ['success' => false, 'message' => 'Failed to save logo file to disk.'];
        } elseif ($type === 'logo_small') {
            $validation = validateUploadedFile($file, ['image'], 5 * 1024 * 1024);
            if (!$validation['valid']) return ['success' => false, 'message' => $validation['error']];
            $ext = $validation['ext'];
            $upload_dir = '../uploads/institutions/logos/';
            if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
            $fname = 'small_' . uniqid() . '_' . time() . '.' . $ext;
            if (move_uploaded_file($file['tmp_name'], $upload_dir . $fname)) {
                $path = 'uploads/institutions/logos/' . $fname;
                $s = $this->conn->prepare("UPDATE institutions SET logo_small_path=? WHERE id=?");
                $s->bind_param('si', $path, $institutionId);
                $s->execute();
                $s->close();
                if (isset($_SESSION['institution_cache'])) unset($_SESSION['institution_cache']);
                logAdminAction($this->conn, $institutionId, $userEmail, "BRANDING_SMALL_LOGO_UPDATE", "Updated institution small branding logo");
                return ['success' => true, 'message' => 'Small Logo updated!', 'path' => '../' . $path];
            }
            return ['success' => false, 'message' => 'Failed to save small logo file to disk.'];
        } elseif ($type === 'favicon') {
            $validation = validateUploadedFile($file, ['image'], 2 * 1024 * 1024);
            if (!$validation['valid']) return ['success' => false, 'message' => $validation['error']];
            $ext = $validation['ext'];
            $upload_dir = '../uploads/institutions/favicons/';
            if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
            $fname = 'favicon_' . uniqid() . '.' . $ext;
            if (move_uploaded_file($file['tmp_name'], $upload_dir . $fname)) {
                $path = 'uploads/institutions/favicons/' . $fname;
                $s = $this->conn->prepare("UPDATE institutions SET favicon_path=? WHERE id=?");
                $s->bind_param('si', $path, $institutionId);
                $s->execute();
                $s->close();
                if (isset($_SESSION['institution_cache'])) unset($_SESSION['institution_cache']);
                logAdminAction($this->conn, $institutionId, $userEmail, "BRANDING_FAVICON_UPDATE", "Updated browser favicon for the institution");
                return ['success' => true, 'message' => 'Favicon updated!', 'path' => '../' . $path];
            }
            return ['success' => false, 'message' => 'Failed to save favicon file to disk.'];
        }

        return ['success' => false, 'message' => 'Invalid upload type specified.'];
    }

    /**
     * Clear a custom branding path so the shared ScholarAIMS fallback is used.
     */
    public function removeBrandAsset(int $institutionId, string $type, string $userEmail): array {
        $assets = [
            'logo'       => ['query' => 'UPDATE institutions SET logo_path = NULL WHERE id = ?', 'label' => 'Institution logo', 'event' => 'BRANDING_LOGO_RESET'],
            'logo_small' => ['query' => 'UPDATE institutions SET logo_small_path = NULL WHERE id = ?', 'label' => 'Small logo', 'event' => 'BRANDING_SMALL_LOGO_RESET'],
            'favicon'    => ['query' => 'UPDATE institutions SET favicon_path = NULL WHERE id = ?', 'label' => 'Favicon', 'event' => 'BRANDING_FAVICON_RESET'],
        ];
        if (!isset($assets[$type])) {
            return ['success' => false, 'message' => 'Invalid branding type specified.'];
        }

        $asset = $assets[$type];
        $stmt = $this->conn->prepare($asset['query']);
        $stmt->bind_param('i', $institutionId);
        $success = $stmt->execute();
        $stmt->close();

        if (!$success) {
            return ['success' => false, 'message' => 'Unable to restore the default branding.'];
        }

        unset($_SESSION['institution_cache']);
        logAdminAction($this->conn, $institutionId, $userEmail, $asset['event'], "Restored {$asset['label']} to the ScholarAIMS default");

        return ['success' => true, 'message' => "{$asset['label']} restored to the ScholarAIMS default."];
    }

    /**
     * Update SMS / WhatsApp gateway settings and encrypted credentials
     */
    public function updateSmsSettings(int $institutionId, array $data, string $userEmail, bool $hasProAddon, bool $allowTransport = true): array {
        if (!$allowTransport) {
            $smsEnabled = isset($data['sms_enabled']) ? 1 : 0;
            $checkin = isset($data['enable_sms_checkin']) ? 1 : 0;
            $checkout = isset($data['enable_sms_checkout']) ? 1 : 0;
            $absent = isset($data['enable_sms_absent']) ? 1 : 0;
            $announcement = isset($data['enable_sms_announcement']) ? 1 : 0;
            $fees = isset($data['enable_sms_fees']) ? 1 : 0;
            $templates = [
                (string)($data['sms_template_checkin'] ?? ''),
                (string)($data['sms_template_checkout'] ?? ''),
                (string)($data['sms_template_absent'] ?? ''),
                (string)($data['sms_template_announcement'] ?? ''),
                (string)($data['sms_template_fees'] ?? ''),
            ];
            $stmt = $this->conn->prepare(
                "UPDATE global_attendance_settings SET enable_sms=?, enable_sms_checkin=?, enable_sms_checkout=?,
                    enable_sms_absent=?, enable_sms_announcement=?, enable_sms_fees=?, sms_template_checkin=?,
                    sms_template_checkout=?, sms_template_absent=?, sms_template_announcement=?, sms_template_fees=?
                 WHERE institution_id=?"
            );
            if (!$stmt) return ['success' => false, 'message' => 'Unable to prepare message template settings.'];
            $stmt->bind_param('iiiiiisssssi', $smsEnabled, $checkin, $checkout, $absent, $announcement, $fees,
                $templates[0], $templates[1], $templates[2], $templates[3], $templates[4], $institutionId);
            $ok = $stmt->execute();
            $stmt->close();
            if (!$ok) return ['success' => false, 'message' => 'Unable to save message templates.'];
            MessagingQueueService::clearSettingsCache();
            logAdminAction($this->conn, $institutionId, $userEmail, 'MESSAGE_TEMPLATE_UPDATE', 'Updated messaging status and templates. Gateway credentials were unchanged.');
            return ['success' => true, 'message' => 'Messaging status and templates updated. Gateway credentials were unchanged.'];
        }
        $m_service = $data['messaging_service'] ?? 'twilio';
        if (!in_array($m_service, ['twilio', 'smsgate_cloud', 'smsgate_local'])) $m_service = 'twilio';

        $m_mode = $data['messaging_mode'] ?? 'sms';
        if (!in_array($m_mode, ['sms', 'whatsapp'])) $m_mode = 'sms';

        // For WhatsApp messaging mode, Twilio is the exclusive supported gateway
        if ($m_mode === 'whatsapp') {
            $m_service = 'twilio';
        }

        if (in_array($m_service, ['smsgate_cloud', 'smsgate_local']) && empty($hasProAddon)) {
            $m_service = 'twilio';
            return ['success' => false, 'message' => "Please purchase the Pro SMS Addon to use this gateway."];
        }

        $sms_en   = isset($data['sms_enabled']) ? 1 : 0;
        $m_mode   = $data['messaging_mode'] ?? 'sms';
        $t_sid    = $data['twilio_sid'] ?? '';
        $t_token  = $data['twilio_token'] ?? '';
        $t_phone  = $data['twilio_phone'] ?? '';

        $t_wa_sid   = $data['twilio_whatsapp_sid'] ?? '';
        $t_wa_token = $data['twilio_whatsapp_token'] ?? '';
        $t_wa_phone = $data['twilio_whatsapp_phone'] ?? '';
        $t_wa_content_sid = trim((string)($data['twilio_whatsapp_content_sid'] ?? ''));
        if ($m_mode === 'whatsapp' && !preg_match('/^HX[0-9a-f]{32}$/i', $t_wa_content_sid)) {
            return ['success' => false, 'message' => 'Enter an approved Twilio WhatsApp Content Template SID beginning with HX.'];
        }

        $t_in     = $data['sms_template_checkin'] ?? '';
        $t_out    = $data['sms_template_checkout'] ?? '';
        $t_absent = $data['sms_template_absent'] ?? '';

        $sg_username  = $data['smsgate_cloud_username'] ?? $data['smsgate_local_username'] ?? '';
        $sg_password  = $data['smsgate_cloud_password'] ?? $data['smsgate_local_password'] ?? '';
        $sg_device_id = $data['smsgate_cloud_device_id'] ?? $data['smsgate_local_device_id'] ?? '';
        // The cloud gateway is a fixed vendor endpoint, never administrator-controlled.
        $sg_cloud_url = 'api.sms-gate.app:443';

        if ($m_service === 'smsgate_cloud') {
            $sg_username  = $data['smsgate_cloud_username'] ?? '';
            $sg_password  = $data['smsgate_cloud_password'] ?? '';
            $sg_device_id = $data['smsgate_cloud_device_id'] ?? '';
        } elseif ($m_service === 'smsgate_local') {
            $sg_username  = $data['smsgate_local_username'] ?? '';
            $sg_password  = $data['smsgate_local_password'] ?? '';
            $sg_device_id = $data['smsgate_local_device_id'] ?? '';
        }

        $sg_local_ip   = trim((string)($data['smsgate_local_ip'] ?? ''));
        $sg_local_port = (string)max(1, min(65535, (int)($data['smsgate_local_port'] ?? 8080)));
        $sg_allow_insecure_lan = isset($data['smsgate_allow_insecure_lan']) ? 1 : 0;
        if ($m_service === 'smsgate_local') {
            if (!$sg_allow_insecure_lan) {
                return ['success' => false, 'message' => 'Confirm the trusted private-LAN warning before enabling the local SMS Gate server.'];
            }
            $endpoint = resolveSmsGateEndpoint($sg_local_ip . ':' . $sg_local_port);
            if (empty($endpoint['success']) || ($endpoint['mode'] ?? '') !== 'local') {
                return ['success' => false, 'message' => $endpoint['error'] ?? 'Enter a valid private-network SMS Gate address.'];
            }
        }

        $sms_batch_size  = max(1, min(100, (int)($data['sms_batch_size'] ?? 10)));
        $sms_batch_delay = max(100, min(30000, (int)($data['sms_batch_delay'] ?? 1500)));
        $sms_require_consent = isset($data['sms_require_consent']) ? 1 : 0;
        $sms_daily_segment_limit = max(1, min(1000000, (int)($data['sms_daily_segment_limit'] ?? 10000)));
        $sms_max_segments = max(1, min(20, (int)($data['sms_max_segments_per_message'] ?? 6)));
        $sms_country_code = preg_replace('/\D/', '', (string)($data['sms_default_country_calling_code'] ?? '92')) ?? '';
        if ($sms_country_code === '' || strlen($sms_country_code) > 4 || str_starts_with($sms_country_code, '0')) {
            return ['success' => false, 'message' => 'Enter a valid default country calling code without + or leading zero.'];
        }
        $sms_timezone = trim((string)($data['sms_timezone'] ?? 'Asia/Karachi'));
        try {
            new DateTimeZone($sms_timezone);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'Select a valid messaging timezone.'];
        }
        $sms_quiet_enabled = isset($data['sms_quiet_hours_enabled']) ? 1 : 0;
        $sms_quiet_start = trim((string)($data['sms_quiet_start'] ?? '21:00'));
        $sms_quiet_end = trim((string)($data['sms_quiet_end'] ?? '07:00'));
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $sms_quiet_start)
            || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $sms_quiet_end)
            || substr($sms_quiet_start, 0, 5) === substr($sms_quiet_end, 0, 5)) {
            return ['success' => false, 'message' => 'Quiet-hour start and end must be valid and different.'];
        }

        // Ensure row exists
        $stmt_init = $this->conn->prepare("INSERT IGNORE INTO global_attendance_settings (institution_id, enable_scanning, checkin_start, checkin_end, checkout_start, checkout_end) VALUES (?, 1, '07:00:00', '10:00:00', '13:00:00', '18:00:00')");
        $stmt_init->bind_param("i", $institutionId);
        $stmt_init->execute();
        $stmt_init->close();

        $stmt_curr = $this->conn->prepare("SELECT twilio_token, twilio_whatsapp_token, smsgate_password FROM global_attendance_settings WHERE institution_id = ?");
        $stmt_curr->bind_param("i", $institutionId);
        $stmt_curr->execute();
        $curr_row = $stmt_curr->get_result()->fetch_assoc() ?: [];
        $stmt_curr->close();

        // Secret inputs are replacement-only: blank or legacy mask preserves the stored value.
        $protectSecret = static function ($submitted, string $current): string {
            $value = trim((string)$submitted);
            if ($value === '' || preg_match('/^[•·*]{8,32}$/u', $value)) return $current;
            return SecurityHelper::encrypt($value);
        };
        $t_token = $protectSecret($t_token, (string)($curr_row['twilio_token'] ?? ''));
        $t_wa_token = $protectSecret($t_wa_token, (string)($curr_row['twilio_whatsapp_token'] ?? ''));
        $sg_password = $protectSecret($sg_password, (string)($curr_row['smsgate_password'] ?? ''));

        $st_in    = isset($data['enable_sms_checkin']) ? 1 : 0;
        $st_out   = isset($data['enable_sms_checkout']) ? 1 : 0;
        $st_absent= isset($data['enable_sms_absent']) ? 1 : 0;
        $st_ann   = isset($data['enable_sms_announcement']) ? 1 : 0;
        $st_fees  = isset($data['enable_sms_fees']) ? 1 : 0;
        $t_ann    = $data['sms_template_announcement'] ?? '';
        $t_fees   = $data['sms_template_fees'] ?? '';

        $stmt = $this->conn->prepare("UPDATE global_attendance_settings SET 
            enable_sms=?, twilio_sid=?, twilio_token=?, twilio_phone=?, 
            twilio_whatsapp_sid=?, twilio_whatsapp_token=?, twilio_whatsapp_phone=?, twilio_whatsapp_content_sid=NULLIF(?, ''),
            sms_template_checkin=?, sms_template_checkout=?, sms_template_absent=?, messaging_mode=?,
            messaging_service=?,
            smsgate_username=?, smsgate_password=?, smsgate_local_ip=?, smsgate_local_port=?, smsgate_device_id=?,
            smsgate_cloud_url=?, smsgate_allow_insecure_lan=?,
            enable_sms_checkin=?, enable_sms_checkout=?, enable_sms_absent=?, 
            sms_template_announcement=?, enable_sms_announcement=?, 
            sms_template_fees=?, enable_sms_fees=?,
            sms_batch_size=?, sms_batch_delay=?,
            sms_require_consent=?, sms_daily_segment_limit=?, sms_max_segments_per_message=?,
            sms_default_country_calling_code=?, sms_timezone=?, sms_quiet_hours_enabled=?,
            sms_quiet_start=?, sms_quiet_end=?
            WHERE institution_id=?");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Unable to prepare messaging settings.'];
        }

        $stmt->bind_param("issssssssssssssssssiiiisisiiiiiississi",
            $sms_en, $t_sid, $t_token, $t_phone, 
            $t_wa_sid, $t_wa_token, $t_wa_phone, $t_wa_content_sid,
            $t_in, $t_out, $t_absent, $m_mode, 
            $m_service,
            $sg_username, $sg_password, $sg_local_ip, $sg_local_port, $sg_device_id,
            $sg_cloud_url,
            $sg_allow_insecure_lan,
            $st_in, $st_out, $st_absent, 
            $t_ann, $st_ann, 
            $t_fees, $st_fees,
            $sms_batch_size, $sms_batch_delay,
            $sms_require_consent,
            $sms_daily_segment_limit,
            $sms_max_segments,
            $sms_country_code,
            $sms_timezone,
            $sms_quiet_enabled,
            $sms_quiet_start,
            $sms_quiet_end,
            $institutionId
        );

        if ($stmt->execute()) {
            $stmt->close();
            MessagingQueueService::clearSettingsCache();
            $sms_changes = ["Gateway: " . strtoupper($m_service), "Mode: " . strtoupper($m_mode), "Service: " . ($sms_en ? 'ENABLED' : 'DISABLED')];
            logAdminAction($this->conn, $institutionId, $userEmail, "SMS_CONFIG_UPDATE", "Updated messaging gateway settings. " . implode(" | ", $sms_changes));
            return ['success' => true, 'message' => 'SMS & WhatsApp API settings updated!'];
        } else {
            $err = $stmt->error;
            $stmt->close();
            return ['success' => false, 'message' => 'Failed to update SMS settings: ' . $err];
        }
    }

    /**
     * Persist tenant templates and, for the installation owner, the global
     * transport settings. Transport secrets are encrypted in app_settings.
     */
    public function updateSmtpSettings(int $institutionId, array $data, string $userEmail, bool $allowGlobalTransport = false): array {
        $transport = null;
        if ($allowGlobalTransport) {
            if (MailConfig::isEnvironmentLocked()) {
                return ['success' => false, 'message' => 'System email settings are locked by the server administrator.'];
            }

            $transport = $this->validatedMailTransport($data);
            if (isset($transport['error'])) {
                return ['success' => false, 'message' => $transport['error']];
            }
        }

        $this->conn->begin_transaction();
        try {
            $result = $this->saveEmailTemplateOverrides(
                $institutionId,
                $data['email_templates'] ?? [],
                $userEmail,
                false
            );
            if (empty($result['success'])) {
                throw new RuntimeException((string)($result['message'] ?? 'Failed to save email templates.'));
            }

            if ($transport !== null) {
                require_once __DIR__ . '/SecurityHelper.php';
                $password = (string)$transport['MAIL_PASS'];
                $transport['MAIL_PASS'] = SecurityHelper::encrypt($password);

                $stmt = $this->conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
                if (!$stmt) throw new RuntimeException('System email settings storage is unavailable.');
                foreach ($transport as $key => $value) {
                    $stmt->bind_param('ss', $key, $value);
                    if (!$stmt->execute()) {
                        $stmt->close();
                        throw new RuntimeException('Failed to save system email settings.');
                    }
                }
                $stmt->close();
            }
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
        if ($transport !== null) MailConfig::bootstrap($this->conn);

        logAdminAction(
            $this->conn,
            $institutionId,
            $userEmail,
            $transport !== null ? 'SYSTEM_EMAIL_CONFIG_UPDATE' : 'EMAIL_TEMPLATE_UPDATE',
            $transport !== null
                ? 'Updated installation email transport and institution email templates. No credentials were recorded in the audit log.'
                : 'Updated institution email templates. Installation email transport was unchanged.'
        );

        return [
            'success' => true,
            'message' => $transport !== null
                ? 'System email settings and templates updated successfully.'
                : 'Institution email templates updated.',
            'saved' => (int)($result['saved'] ?? 0),
        ];
    }

    private function validatedMailTransport(array $data): array {
        $mode = strtolower(trim((string)($data['mail_mode'] ?? 'log')));
        $host = trim((string)($data['mail_host'] ?? ''));
        $port = (int)($data['mail_port'] ?? 0);
        $user = trim((string)($data['mail_user'] ?? ''));
        $from = trim((string)($data['mail_from'] ?? ''));
        $fromName = trim((string)($data['mail_from_name'] ?? 'ScholarAIMS'));
        $password = array_key_exists('smtp_password_replacement', $data)
            ? (string)$data['smtp_password_replacement']
            : (string)($data['mail_pass'] ?? '');
        $enabled = isset($data['smtp_enabled']);

        if ($password === '') {
            $password = (string)(MailConfig::smtp()['pass'] ?? '');
        }
        foreach ([$host, $user, $from, $fromName, $password] as $value) {
            if (preg_match('/[\r\n\x00]/', $value)) {
                return ['error' => 'Email settings cannot contain line breaks or control characters.'];
            }
        }
        if (!in_array($mode, ['sync', 'queue', 'log'], true)) {
            return ['error' => 'Select a valid delivery mode.'];
        }
        if (($host !== '' && (!preg_match('/^[a-zA-Z0-9.-]+$/', $host) || strlen($host) > 255))
            || ($port !== 0 && !in_array($port, [465, 587, 2525], true))) {
            return ['error' => 'Enter a valid SMTP host and a supported TLS port (465, 587, or 2525).'];
        }
        if (($from !== '' && (!filter_var($from, FILTER_VALIDATE_EMAIL) || strlen($from) > 254))
            || strlen($user) > 255 || strlen($fromName) > 150 || strlen($password) > 4096) {
            return ['error' => 'One or more email settings are invalid or too long.'];
        }
        if ($enabled && ($host === '' || $port === 0 || $user === '' || $password === '' || $from === '')) {
            return ['error' => 'Complete the SMTP host, port, username, password, and sender email before enabling email.'];
        }

        return [
            'SMTP_ENABLED' => $enabled ? 'true' : 'false',
            'SMTP_AUTH_SEC' => isset($data['smtp_auth_sec']) ? 'true' : 'false',
            'SMTP_ENROLLMENT' => isset($data['smtp_enrollment']) ? 'true' : 'false',
            'SMTP_ADMISSIONS' => isset($data['smtp_admissions']) ? 'true' : 'false',
            'SMTP_FINANCE' => isset($data['smtp_finance']) ? 'true' : 'false',
            'SMTP_LIBRARY' => isset($data['smtp_library']) ? 'true' : 'false',
            'SMTP_STAFF_MGMT' => isset($data['smtp_staff_mgmt']) ? 'true' : 'false',
            'SECURITY_ALERT_EMAILS_ENABLED' => isset($data['security_alert_emails_enabled']) ? 'true' : 'false',
            'SECURITY_ALERT_NEW_DEVICE' => isset($data['security_alert_new_device']) ? 'true' : 'false',
            'SECURITY_ALERT_NEW_NETWORK' => isset($data['security_alert_new_network']) ? 'true' : 'false',
            'SECURITY_ALERT_REPEATED_LOGIN_FAILURE' => isset($data['security_alert_repeated_login_failure']) ? 'true' : 'false',
            'SECURITY_ALERT_MASS_EXPORT' => isset($data['security_alert_mass_export']) ? 'true' : 'false',
            'SECURITY_ALERT_PERMISSION_CHANGE' => isset($data['security_alert_permission_change']) ? 'true' : 'false',
            'MAIL_MODE' => $mode,
            'MAIL_HOST' => $host,
            'MAIL_PORT' => (string)$port,
            'MAIL_USER' => $user,
            'MAIL_PASS' => $password,
            'MAIL_FROM' => $from,
            'MAIL_FROM_NAME' => $fromName,
        ];
    }

    public function getSecurityEmailSummary(int $institutionId): array {
        $summary = ['detected' => 0, 'attempted' => 0, 'delivered' => 0, 'attention' => 0];
        $tables = $this->conn->query(
            "SELECT COUNT(*) AS total FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name IN ('security_alerts','security_alert_deliveries')"
        );
        if (!$tables || (int)($tables->fetch_assoc()['total'] ?? 0) !== 2) return $summary;
        $alerts = $this->conn->prepare(
            "SELECT COUNT(*) AS total FROM security_alerts
             WHERE institution_id = ? AND last_detected_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY"
        );
        if (!$alerts) return $summary;
        $alerts->bind_param('i', $institutionId);
        $alerts->execute();
        $summary['detected'] = (int)($alerts->get_result()->fetch_assoc()['total'] ?? 0);
        $alerts->close();

        $deliveries = $this->conn->prepare(
            "SELECT COUNT(*) AS attempted,
                    COALESCE(SUM(delivery_state = 'delivered'), 0) AS delivered,
                    COALESCE(SUM(delivery_state IN ('failed','dead_letter','bounced','uncertain','suppressed')), 0) AS attention
             FROM security_alert_deliveries
             WHERE institution_id = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY"
        );
        if (!$deliveries) return $summary;
        $deliveries->bind_param('i', $institutionId);
        $deliveries->execute();
        $row = $deliveries->get_result()->fetch_assoc() ?: [];
        $deliveries->close();
        $summary['attempted'] = (int)($row['attempted'] ?? 0);
        $summary['delivered'] = (int)($row['delivered'] ?? 0);
        $summary['attention'] = (int)($row['attention'] ?? 0);
        return $summary;
    }

    private function saveEmailTemplateOverrides(int $institutionId, array $templates, string $userEmail, bool $ownTransaction = true): array {
        if ($institutionId <= 0) {
            return ['success' => false, 'message' => 'A valid institution is required.'];
        }
        if (empty($templates)) {
            return ['success' => true, 'saved' => 0];
        }

        $stmt = $this->conn->prepare("
            INSERT INTO email_template_overrides
                (institution_id, template_key, subject, intro, note, button_text, button_url, updated_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                subject = VALUES(subject),
                intro = VALUES(intro),
                note = VALUES(note),
                button_text = VALUES(button_text),
                button_url = VALUES(button_url),
                updated_by = VALUES(updated_by)
        ");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Email template storage is unavailable.'];
        }

        $saved = 0;
        if ($ownTransaction) $this->conn->begin_transaction();
        foreach ($templates as $key => $tpl) {
            $key = basename((string)$key);
            if (!MailTemplate::loadDefault($key)) {
                if ($ownTransaction) $this->conn->rollback();
                $stmt->close();
                return ['success' => false, 'message' => 'Unknown email template: ' . $key];
            }
            $subject = trim((string)($tpl['subject'] ?? ''));
            $intro = trim((string)($tpl['intro'] ?? ''));
            $note = trim((string)($tpl['note'] ?? ''));
            $buttonText = trim((string)($tpl['button_text'] ?? ''));
            $buttonUrl = trim((string)($tpl['button_url'] ?? ''));
            if ($subject === '' || $intro === '' || strlen($subject) > 255 || strlen($intro) > 10000
                || strlen($note) > 10000 || strlen($buttonText) > 100 || strlen($buttonUrl) > 2048
                || preg_match('/[\r\n]/', $subject)
                || !$this->isAllowedEmailButtonUrl($buttonUrl)) {
                if ($ownTransaction) $this->conn->rollback();
                $stmt->close();
                return ['success' => false, 'message' => 'Invalid content for email template: ' . $key];
            }
            $stmt->bind_param('isssssss', $institutionId, $key, $subject, $intro, $note, $buttonText, $buttonUrl, $userEmail);
            if (!$stmt->execute()) {
                if ($ownTransaction) $this->conn->rollback();
                $stmt->close();
                return ['success' => false, 'message' => 'Failed to save email template: ' . $key];
            }
            $saved++;
        }
        $stmt->close();
        if ($ownTransaction) $this->conn->commit();
        return ['success' => true, 'saved' => $saved];
    }

    private function isAllowedEmailButtonUrl(string $url): bool {
        if ($url === '' || preg_match('/^{{\s*[a-zA-Z0-9_]+\s*}}$/', $url)) {
            return true;
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return false;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!in_array($scheme, EnvLoader::isLocalDevelopment() ? ['http', 'https'] : ['https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $appUrl = MailConfig::value('APP_URL', MailConfig::value('PUBLIC_APP_URL'));
        $appParts = $appUrl !== '' ? parse_url($appUrl) : false;
        return is_array($appParts)
            && strtolower((string)($appParts['host'] ?? '')) === strtolower((string)$parts['host'])
            && (int)($appParts['port'] ?? 0) === (int)($parts['port'] ?? 0);
    }

    /**
     * Send an immediate SMTP test email using the centralized mail templates.
     */
    public function sendSmtpTest(int $institutionId, string $toEmail, string $userEmail): array {
        $toEmail = trim($toEmail);
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Enter a valid test recipient email address.'];
        }
        if (MailConfig::isEnvironmentLocked()) {
            return ['success' => false, 'message' => 'System email settings are locked by the server administrator.'];
        }

        $delivery = MailService::sendTransportDiagnostic($institutionId, $toEmail);
        $success = !empty($delivery['accepted']) && !empty($delivery['audit_recorded']);
        $result = [
            'success' => $success,
            'message' => $success
                ? 'SMTP diagnostic accepted by the provider for ' . $toEmail . '.'
                : (string)($delivery['message'] ?? 'SMTP diagnostic failed.'),
            'message_id' => $delivery['message_id'] ?? null,
        ];
        logAdminAction(
            $this->conn,
            $institutionId,
            $userEmail,
            'SYSTEM_EMAIL_TEST',
            !empty($result['success']) ? 'SMTP test accepted by the provider.' : 'SMTP test failed.'
        );
        return $result;
    }

    public function connectBrevoWebhook(int $institutionId, string $apiKey, string $publicAppUrl, string $userEmail): array {
        $apiKey = trim($apiKey);
        $publicAppUrl = rtrim(trim($publicAppUrl), '/');
        if (MailConfig::isEnvironmentLocked()) {
            return ['success' => false, 'message' => 'System email settings are locked by the server administrator.'];
        }
        if (strlen($apiKey) < 20 || strlen($apiKey) > 512 || preg_match('/[\s\x00-\x1F\x7F]/', $apiKey)) {
            return ['success' => false, 'message' => 'Enter a valid Brevo API key.'];
        }

        $appParts = parse_url($publicAppUrl);
        if (!is_array($appParts) || strtolower((string)($appParts['scheme'] ?? '')) !== 'https'
            || empty($appParts['host']) || isset($appParts['user']) || isset($appParts['pass'])
            || strlen($publicAppUrl) > 2048 || preg_match('/[\x00-\x20\x7f]/', $publicAppUrl)) {
            return ['success' => false, 'message' => 'Enter the public HTTPS URL where this ScholarAIMS portal is installed.'];
        }
        $webhookUrl = $publicAppUrl . '/api/email_provider_webhook.php';
        $parts = parse_url($webhookUrl);
        $host = strtolower((string)($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
            return ['success' => false, 'message' => 'Brevo delivery tracking requires a public HTTPS portal URL. Localhost cannot receive provider updates.'];
        }

        $previousUrl = rtrim(MailConfig::value('APP_URL', MailConfig::value('PUBLIC_APP_URL')), '/');
        $previousToken = MailConfig::value('BREVO_WEBHOOK_TOKEN');
        $token = bin2hex(random_bytes(32));
        $payload = [
            'description' => 'ScholarAIMS delivery tracking',
            'url' => $webhookUrl,
            'events' => ['request', 'delivered', 'hardBounce', 'softBounce', 'blocked', 'spam', 'invalid', 'deferred', 'unsubscribed'],
            'type' => 'transactional',
            'channel' => 'email',
            'batched' => false,
            'auth' => ['type' => 'bearer', 'token' => $token],
            'headers' => [['key' => 'X-ScholarAIMS-Webhook-Token', 'value' => $token]],
        ];

        $webhookId = trim(MailConfig::value('BREVO_WEBHOOK_ID'));
        $createdRemote = $webhookId === '';
        $endpoint = 'https://api.brevo.com/v3/webhooks' . ($webhookId !== '' ? '/' . rawurlencode($webhookId) : '');
        $response = $this->brevoWebhookRequest($webhookId !== '' ? 'PUT' : 'POST', $endpoint, $apiKey, $payload);
        if (($response['status'] ?? 0) === 404 && $webhookId !== '') {
            $createdRemote = true;
            $response = $this->brevoWebhookRequest('POST', 'https://api.brevo.com/v3/webhooks', $apiKey, $payload);
        }
        if (empty($response['success'])) {
            return ['success' => false, 'message' => $response['message'] ?? 'Brevo rejected the webhook setup request.'];
        }
        $createdId = (string)($response['body']['id'] ?? $webhookId);
        if ($createdId === '' || !ctype_digit($createdId)) {
            return ['success' => false, 'message' => 'Brevo connected, but did not return a valid webhook ID.'];
        }

        require_once __DIR__ . '/SecurityHelper.php';
        $settings = [
            'APP_URL' => $publicAppUrl,
            'BREVO_WEBHOOK_TOKEN' => SecurityHelper::encrypt($token),
            'BREVO_WEBHOOK_ID' => $createdId,
        ];
        $stmt = $this->conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        if (!$stmt) {
            return $this->brevoPersistenceFailure(
                $institutionId, $userEmail, $apiKey, $createdId, $createdRemote,
                $webhookId, $previousUrl, $previousToken
            );
        }
        $this->conn->begin_transaction();
        foreach ($settings as $key => $value) {
            $stmt->bind_param('ss', $key, $value);
            if (!$stmt->execute()) {
                $this->conn->rollback();
                $stmt->close();
                return $this->brevoPersistenceFailure(
                    $institutionId, $userEmail, $apiKey, $createdId, $createdRemote,
                    $webhookId, $previousUrl, $previousToken
                );
            }
        }
        $stmt->close();
        if (!$this->conn->commit()) {
            $this->conn->rollback();
            return $this->brevoPersistenceFailure(
                $institutionId, $userEmail, $apiKey, $createdId, $createdRemote,
                $webhookId, $previousUrl, $previousToken
            );
        }
        MailConfig::bootstrap($this->conn);
        logAdminAction($this->conn, $institutionId, $userEmail, 'BREVO_WEBHOOK_CONNECTED', 'Connected authenticated Brevo delivery tracking. No API key or webhook secret was logged.');

        return ['success' => true, 'message' => 'Brevo delivery tracking connected successfully. The API key was not stored.'];
    }

    private function brevoPersistenceFailure(
        int $institutionId,
        string $userEmail,
        string $apiKey,
        string $createdId,
        bool $createdRemote,
        string $previousId,
        string $previousUrl,
        string $previousToken
    ): array {
        $compensated = false;
        if ($createdRemote) {
            $compensated = !empty($this->brevoWebhookRequest(
                'DELETE',
                'https://api.brevo.com/v3/webhooks/' . rawurlencode($createdId),
                $apiKey,
                []
            )['success']);
        } elseif ($previousId !== '' && $previousUrl !== '' && strlen($previousToken) >= 32) {
            $compensated = !empty($this->brevoWebhookRequest(
                'PUT',
                'https://api.brevo.com/v3/webhooks/' . rawurlencode($previousId),
                $apiKey,
                [
                    'description' => 'ScholarAIMS delivery tracking',
                    'url' => $previousUrl . '/api/email_provider_webhook.php',
                    'events' => ['request', 'delivered', 'hardBounce', 'softBounce', 'blocked', 'spam', 'invalid', 'deferred', 'unsubscribed'],
                    'type' => 'transactional',
                    'channel' => 'email',
                    'batched' => false,
                    'auth' => ['type' => 'bearer', 'token' => $previousToken],
                    'headers' => [['key' => 'X-ScholarAIMS-Webhook-Token', 'value' => $previousToken]],
                ]
            )['success']);
        }
        logAdminAction(
            $this->conn,
            $institutionId,
            $userEmail,
            $compensated ? 'BREVO_WEBHOOK_SETUP_ROLLED_BACK' : 'BREVO_WEBHOOK_SETUP_REQUIRES_REVIEW',
            $compensated
                ? 'Local persistence failed; the remote Brevo webhook change was reverted.'
                : 'Local persistence failed and the remote Brevo webhook state could not be restored. No credentials were logged.'
        );
        return [
            'success' => false,
            'message' => $compensated
                ? 'ScholarAIMS could not store the tracking settings, so the Brevo change was rolled back.'
                : 'ScholarAIMS could not store the tracking settings or confirm remote cleanup. Review Brevo webhooks before retrying.',
        ];
    }

    private function brevoWebhookRequest(string $method, string $url, string $apiKey, array $payload): array {
        if (!function_exists('curl_init')) {
            return ['success' => false, 'message' => 'The PHP cURL extension is required to connect Brevo.'];
        }
        $handle = curl_init($url);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'api-key: ' . $apiKey],
        ];
        if ($method !== 'DELETE' || $payload !== []) {
            $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
        curl_setopt_array($handle, $options);
        $raw = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $curlError = curl_errno($handle) !== 0;
        curl_close($handle);
        $body = is_string($raw) ? json_decode($raw, true) : null;
        if ($curlError || $status < 200 || $status >= 300) {
            $providerMessage = is_array($body) ? trim((string)($body['message'] ?? '')) : '';
            return [
                'success' => false,
                'status' => $status,
                'message' => $providerMessage !== '' && strlen($providerMessage) <= 300
                    ? 'Brevo webhook setup failed: ' . $providerMessage
                    : 'Brevo webhook setup failed. Check the API key and Brevo account permissions.',
            ];
        }
        return ['success' => true, 'status' => $status, 'body' => is_array($body) ? $body : []];
    }

    /**
     * Handle initial institution setup wizard actions
     */
    public static function handleSetupWizardAction(mysqli $conn, int $institution_id, string $action, array $post): array {
        if ($action === 'create_initial_session') {
            $session_name = trim($post['session_name'] ?? '');

            if (empty($session_name) || strlen($session_name) > 100 || !preg_match('/^[a-zA-Z0-9\s\-_()\.\/]+$/', $session_name)) {
                return ['success' => false, 'message' => 'Invalid session name. Only letters, numbers, spaces, and basic symbols ( ) - _ ./ are allowed (max 100 chars).'];
            }

            $start_date = null;
            $end_date = null;

            if (isset($post['start_date']) && !empty($post['start_date']) && !isset($post['auto_dates'])) {
                $start_date = $post['start_date'];
            }

            if (isset($post['end_date']) && !empty($post['end_date']) && !isset($post['auto_dates'])) {
                $end_date = $post['end_date'];
            }

            $conn->begin_transaction();
            try {
                $check_stmt = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND name = ?");
                if (!$check_stmt) throw new Exception("Database error preparing query.");
                $check_stmt->bind_param("is", $institution_id, $session_name);
                $check_stmt->execute();
                $check_stmt->store_result();

                if ($check_stmt->num_rows > 0) {
                    $check_stmt->close();
                    throw new Exception("An academic session with this name already exists.");
                }
                $check_stmt->close();

                $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, ?, ?, 1)");
                if (!$stmt) throw new Exception("Database error creating session.");

                $stmt->bind_param("issss", $institution_id, $session_name, $session_name, $start_date, $end_date);
                if (!$stmt->execute()) {
                    $stmt->close();
                    throw new Exception("Failed to insert session record: " . $conn->error);
                }

                $new_session_id = $stmt->insert_id;
                $stmt->close();

                $reset_stmt = $conn->prepare("UPDATE academic_sessions SET is_active = 0 WHERE institution_id = ? AND id != ?");
                if ($reset_stmt) {
                    $reset_stmt->bind_param("ii", $institution_id, $new_session_id);
                    $reset_stmt->execute();
                    $reset_stmt->close();
                }

                $inst_stmt = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
                if (!$inst_stmt) throw new Exception("Database error updating active session.");

                $inst_stmt->bind_param("ii", $new_session_id, $institution_id);
                if (!$inst_stmt->execute()) {
                    $inst_stmt->close();
                    throw new Exception("Failed to update active session.");
                }
                $inst_stmt->close();

                $conn->commit();
                $_SESSION['active_session_id'] = $new_session_id;

                return [
                    'success' => true,
                    'message' => 'Academic session created successfully!',
                    'session_id' => $new_session_id,
                    'session_name' => $session_name
                ];
            } catch (Exception $e) {
                $conn->rollback();
                return ['success' => false, 'message' => $e->getMessage()];
            }
        }

        return ['success' => false, 'message' => 'Invalid action specified.'];
    }
}
