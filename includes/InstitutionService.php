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
        $sms_stmt = $this->conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
        $sms_stmt->bind_param("i", $institutionId);
        $sms_stmt->execute();
        $sms_settings = $sms_stmt->get_result()->fetch_assoc() ?: [];
        $sms_stmt->close();

        $captcha_settings = $this->getCaptchaSettings();

        // Tab Persistence
        $allowed_tabs = ['tab-branding', 'tab-leadership', 'tab-academic', 'tab-smtp', 'tab-sms', 'tab-captcha'];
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
        $secretKey = trim((string)($data['turnstile_secret_key'] ?? ''));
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
     * Update SMS / WhatsApp gateway settings and encrypted credentials
     */
    public function updateSmsSettings(int $institutionId, array $data, string $userEmail, bool $hasProAddon): array {
        $m_service = $data['messaging_service'] ?? 'twilio';
        if (!in_array($m_service, ['twilio', 'aisms', 'telerivet', 'smsgate_cloud', 'smsgate_local'])) $m_service = 'twilio';

        if (in_array($m_service, ['aisms', 'telerivet', 'smsgate_cloud', 'smsgate_local']) && empty($hasProAddon)) {
            $m_service = 'twilio';
            return ['success' => false, 'message' => "Please purchase the Pro SMS Addon to use this gateway."];
        }

        $sms_en   = isset($data['sms_enabled']) ? 1 : 0;
        $m_mode   = $data['messaging_mode'] ?? 'sms';
        $t_sid    = $data['twilio_sid'] ?? '';
        $t_token  = $data['twilio_token'] ?? '';
        $t_phone  = $data['twilio_phone'] ?? '';
        $t_in     = $data['sms_template_checkin'] ?? '';
        $t_out    = $data['sms_template_checkout'] ?? '';
        $t_absent = $data['sms_template_absent'] ?? '';

        $a_secret       = $data['aisms_secret'] ?? null;
        $a_mode         = $data['aisms_mode'] ?? 'devices';
        $a_device       = $data['aisms_device'] ?? null;
        $a_whatsapp_acc = $data['aisms_whatsapp_account'] ?? null;

        $tr_key     = isset($data['telerivet_api_key']) ? trim($data['telerivet_api_key']) : null;
        $tr_project = isset($data['telerivet_project_id']) ? trim($data['telerivet_project_id']) : null;
        $tr_phone   = isset($data['telerivet_phone_id']) ? trim($data['telerivet_phone_id']) : null;

        $sg_username  = $data['smsgate_cloud_username'] ?? $data['smsgate_local_username'] ?? '';
        $sg_password  = $data['smsgate_cloud_password'] ?? $data['smsgate_local_password'] ?? '';
        $sg_device_id = $data['smsgate_cloud_device_id'] ?? $data['smsgate_local_device_id'] ?? '';
        $sg_cloud_url = $data['smsgate_cloud_url'] ?? 'api.sms-gate.app:443';

        if ($m_service === 'smsgate_cloud') {
            $sg_username  = $data['smsgate_cloud_username'] ?? '';
            $sg_password  = $data['smsgate_cloud_password'] ?? '';
            $sg_device_id = $data['smsgate_cloud_device_id'] ?? '';
        } elseif ($m_service === 'smsgate_local') {
            $sg_username  = $data['smsgate_local_username'] ?? '';
            $sg_password  = $data['smsgate_local_password'] ?? '';
            $sg_device_id = $data['smsgate_local_device_id'] ?? '';
        }

        $sg_local_ip   = $data['smsgate_local_ip'] ?? '';
        $sg_local_port = $data['smsgate_local_port'] ?? '8080';

        $sms_batch_size  = isset($data['sms_batch_size']) ? (int)$data['sms_batch_size'] : 10;
        $sms_batch_delay = isset($data['sms_batch_delay']) ? (int)$data['sms_batch_delay'] : 1500;

        // Ensure row exists
        $stmt_init = $this->conn->prepare("INSERT IGNORE INTO global_attendance_settings (institution_id, enable_scanning, checkin_start, checkin_end, checkout_start, checkout_end) VALUES (?, 1, '07:00:00', '10:00:00', '13:00:00', '18:00:00')");
        $stmt_init->bind_param("i", $institutionId);
        $stmt_init->execute();
        $stmt_init->close();

        $stmt_curr = $this->conn->prepare("SELECT twilio_token, aisms_secret, telerivet_api_key, smsgate_password FROM global_attendance_settings WHERE institution_id = ?");
        $stmt_curr->bind_param("i", $institutionId);
        $stmt_curr->execute();
        $curr_row = $stmt_curr->get_result()->fetch_assoc() ?: [];
        $stmt_curr->close();

        // Password / Token Masking Preservation
        if (preg_match('/^[•·*]{8,32}$/u', $t_token)) {
            $t_token = $curr_row['twilio_token'] ?? '';
        } else {
            $t_token = SecurityHelper::encrypt(trim($t_token));
        }

        if (preg_match('/^[•·*]{8,32}$/u', $a_secret)) {
            $a_secret = $curr_row['aisms_secret'] ?? '';
        } else {
            $a_secret = SecurityHelper::encrypt(trim($a_secret));
        }

        if (preg_match('/^[•·*]{8,32}$/u', $tr_key)) {
            $tr_key = $curr_row['telerivet_api_key'] ?? '';
        } else {
            $tr_key = SecurityHelper::encrypt(trim($tr_key));
        }

        if (preg_match('/^[•·*]{8,32}$/u', $sg_password)) {
            $sg_password = $curr_row['smsgate_password'] ?? '';
        } else {
            $sg_password = SecurityHelper::encrypt(trim($sg_password));
        }

        $st_in    = isset($data['enable_sms_checkin']) ? 1 : 0;
        $st_out   = isset($data['enable_sms_checkout']) ? 1 : 0;
        $st_absent= isset($data['enable_sms_absent']) ? 1 : 0;
        $st_ann   = isset($data['enable_sms_announcement']) ? 1 : 0;
        $st_fees  = isset($data['enable_sms_fees']) ? 1 : 0;
        $t_ann    = $data['sms_template_announcement'] ?? '';
        $t_fees   = $data['sms_template_fees'] ?? '';

        $stmt = $this->conn->prepare("UPDATE global_attendance_settings SET 
            enable_sms=?, twilio_sid=?, twilio_token=?, twilio_phone=?, 
            sms_template_checkin=?, sms_template_checkout=?, sms_template_absent=?, messaging_mode=?,
            messaging_service=?, aisms_secret=?, aisms_mode=?, aisms_device=?, aisms_whatsapp_account=?,
            telerivet_api_key=?, telerivet_project_id=?, telerivet_phone_id=?,
            smsgate_username=?, smsgate_password=?, smsgate_local_ip=?, smsgate_local_port=?, smsgate_device_id=?,
            smsgate_cloud_url=?,
            enable_sms_checkin=?, enable_sms_checkout=?, enable_sms_absent=?, 
            sms_template_announcement=?, enable_sms_announcement=?, 
            sms_template_fees=?, enable_sms_fees=?,
            sms_batch_size=?, sms_batch_delay=?
            WHERE institution_id=?");

        $stmt->bind_param("issssssssssssssssssissiiisisiiii", 
            $sms_en, $t_sid, $t_token, $t_phone, 
            $t_in, $t_out, $t_absent, $m_mode, 
            $m_service, $a_secret, $a_mode, $a_device, $a_whatsapp_acc,
            $tr_key, $tr_project, $tr_phone,
            $sg_username, $sg_password, $sg_local_ip, $sg_local_port, $sg_device_id,
            $sg_cloud_url,
            $st_in, $st_out, $st_absent, 
            $t_ann, $st_ann, 
            $t_fees, $st_fees,
            $sms_batch_size, $sms_batch_delay,
            $institutionId
        );

        if ($stmt->execute()) {
            $stmt->close();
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
     * Update global SMTP mail configuration in .env
     */
    public function updateSmtpSettings(int $institutionId, array $data, string $userEmail): array {
        $smtp_data = [
            'SMTP_ENABLED'    => isset($data['smtp_enabled']) ? 'true' : 'false',
            'SMTP_AUTH_SEC'   => isset($data['smtp_auth_sec']) ? 'true' : 'false',
            'SMTP_ENROLLMENT' => isset($data['smtp_enrollment']) ? 'true' : 'false',
            'SMTP_FINANCE'    => isset($data['smtp_finance']) ? 'true' : 'false',
            'SMTP_STAFF_MGMT' => isset($data['smtp_staff_mgmt']) ? 'true' : 'false',
            'MAIL_MODE'       => in_array(($data['mail_mode'] ?? 'sync'), ['sync', 'queue', 'log'], true) ? $data['mail_mode'] : 'sync',
            'MAIL_HOST'       => trim($data['mail_host'] ?? ''),
            'MAIL_PORT'       => trim($data['mail_port'] ?? ''),
            'MAIL_USER'       => trim($data['mail_user'] ?? ''),
            'MAIL_PASS'       => trim($data['mail_pass'] ?? ''),
            'MAIL_FROM'       => trim($data['mail_from'] ?? ''),
            'MAIL_FROM_NAME'  => trim($data['mail_from_name'] ?? ''),
        ];

        $envPath = EnvLoader::getEnvPath('../.env') ?: '../.env';
        if (file_exists($envPath)) {
            $envContent = file_get_contents($envPath);
            foreach ($smtp_data as $key => $value) {
                if ($key === 'MAIL_PASS' && empty($value)) continue;

                $pattern = "/^" . preg_quote($key, '/') . "=.*/m";
                if (preg_match($pattern, $envContent)) {
                    $envContent = preg_replace($pattern, $key . "=" . $value, $envContent);
                } else {
                    $envContent .= "\n" . $key . "=" . $value;
                }
            }
            if (file_put_contents($envPath, $envContent) !== false) {
                $smtp_status = isset($data['smtp_enabled']) ? 'ENABLED' : 'DISABLED';
                $smtp_host = trim($data['mail_host'] ?? '');
                logAdminAction($this->conn, $institutionId, $userEmail, "SMTP_CONFIG_UPDATE", "Updated global SMTP settings. Host: $smtp_host | Status: $smtp_status");

                foreach ($smtp_data as $k => $v) {
                    if ($k === 'MAIL_PASS' && empty($v)) continue;
                    $_ENV[$k] = $v;
                }
                return ['success' => true, 'message' => 'SMTP settings updated successfully!'];
            } else {
                return ['success' => false, 'message' => 'Failed to update .env file. Check server write permissions.'];
            }
        }

        return ['success' => false, 'message' => '.env configuration file not found.'];
    }

    /**
     * Send an immediate SMTP test email using the centralized mail templates.
     */
    public function sendSmtpTest(int $institutionId, string $toEmail, string $userEmail): array {
        $toEmail = trim($toEmail);
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Enter a valid test recipient email.'];
        }

        if (strtolower($_ENV['SMTP_ENABLED'] ?? getenv('SMTP_ENABLED') ?: 'true') === 'false') {
            return ['success' => false, 'message' => 'SMTP is currently disabled. Enable Email Service Status first.'];
        }

        $ok = EmailService::sendTemplate($institutionId, $toEmail, 'custom_notification', [
            'subject' => 'ScholarAIMS SMTP test',
            'message_html' => 'Your SMTP configuration is working. This test email was sent from the Institution Profile settings.',
        ], null, 'high');

        logAdminAction($this->conn, $institutionId, $userEmail, 'SMTP_TEST_EMAIL', 'Sent SMTP test email to ' . $toEmail . ' with result: ' . ($ok ? 'success' : 'failed'));

        return [
            'success' => $ok,
            'message' => $ok ? 'Test email sent successfully.' : 'Test email failed. Check SMTP credentials and email logs.'
        ];
    }

    /**
     * Fetch recent institution-scoped email delivery logs for the SMTP settings panel.
     */
    public function getEmailLogs(int $institutionId, array $filters = []): array {
        $status = trim((string)($filters['status'] ?? ''));
        $search = trim((string)($filters['q'] ?? ''));
        $limit = max(5, min(50, (int)($filters['limit'] ?? 20)));

        $where = ['institution_id = ?'];
        $types = 'i';
        $params = [$institutionId];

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

        $sql = "SELECT recipient, subject, template_key, status, error_message, sent_at, created_at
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

                $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, start_date, end_date, is_active) VALUES (?, ?, ?, ?, 1)");
                if (!$stmt) throw new Exception("Database error creating session.");

                $stmt->bind_param("isss", $institution_id, $session_name, $start_date, $end_date);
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
