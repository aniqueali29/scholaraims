<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

if (!isset($_SESSION['user_id'])) {
    header("location: ../auth/login.php?redirect=" . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

$institution = requireInstitutionApproval($conn, 'index.php');

// Ensure logo_small_path column exists
$conn->query("ALTER TABLE institutions ADD COLUMN IF NOT EXISTS logo_small_path VARCHAR(255) DEFAULT NULL AFTER logo_path");

// Get enabled modules for feature flagging
$enabled_modules = explode(',', $institution['enabled_modules'] ?? '');
$enabled_modules = array_map('trim', $enabled_modules);

// ACCESS CONTROL: Authorized staff with 'institution_profile' permission
if (!checkPermission('institution_profile')) {
    echo "<script>if(typeof showToast === 'function') showToast('Access Denied: You do not have permission to access the Institution Profile.', 'danger'); window.location.href='index.php';</script>";
    exit;
}

// ── AJAX: Instant logo / favicon upload ──────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_brand_upload'])) {
    header('Content-Type: application/json');
    $type    = $_POST['ajax_brand_upload']; // 'logo' or 'favicon'
    $inst_id = (int) $institution['id'];
    $result  = ['success' => false, 'message' => 'Upload failed.'];

    if ($type === 'logo' && isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = '../uploads/institutions/logos/';
        if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
        $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
            $fname = uniqid() . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $upload_dir . $fname)) {
                $path = 'uploads/institutions/logos/' . $fname;
                $s = $conn->prepare("UPDATE institutions SET logo_path=? WHERE id=?");
                $s->bind_param('si', $path, $inst_id);
                $s->execute(); $s->close();
                if (isset($_SESSION['institution_cache'])) unset($_SESSION['institution_cache']);
                
                logAdminAction($conn, $inst_id, $_SESSION['email'], "BRANDING_LOGO_UPDATE", "Updated institution branding logo");
                $result = ['success' => true, 'message' => 'Logo updated!', 'path' => '../' . $path];
            }
        } else {
            $result['message'] = 'Invalid file type. Use JPG, PNG, GIF or WebP.';
        }
    } elseif ($type === 'logo_small' && isset($_FILES['logo_small']) && $_FILES['logo_small']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = '../uploads/institutions/logos/';
        if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
        $ext = strtolower(pathinfo($_FILES['logo_small']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
            $fname = 'small_' . uniqid() . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['logo_small']['tmp_name'], $upload_dir . $fname)) {
                $path = 'uploads/institutions/logos/' . $fname;
                $s = $conn->prepare("UPDATE institutions SET logo_small_path=? WHERE id=?");
                $s->bind_param('si', $path, $inst_id);
                $s->execute(); $s->close();
                if (isset($_SESSION['institution_cache'])) unset($_SESSION['institution_cache']);
                
                logAdminAction($conn, $inst_id, $_SESSION['email'], "BRANDING_SMALL_LOGO_UPDATE", "Updated institution small branding logo");
                $result = ['success' => true, 'message' => 'Small Logo updated!', 'path' => '../' . $path];
            }
        } else {
            $result['message'] = 'Invalid file type. Use JPG, PNG, GIF or WebP.';
        }
    } elseif ($type === 'favicon' && isset($_FILES['favicon']) && $_FILES['favicon']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = '../uploads/institutions/favicons/';
        if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
        $ext = strtolower(pathinfo($_FILES['favicon']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['ico','png','jpg','jpeg','gif','webp'])) {
            $fname = 'favicon_' . uniqid() . '.' . $ext;
            if (move_uploaded_file($_FILES['favicon']['tmp_name'], $upload_dir . $fname)) {
                $path = 'uploads/institutions/favicons/' . $fname;
                $s = $conn->prepare("UPDATE institutions SET favicon_path=? WHERE id=?");
                $s->bind_param('si', $path, $inst_id);
                $s->execute(); $s->close();
                if (isset($_SESSION['institution_cache'])) unset($_SESSION['institution_cache']);
                
                logAdminAction($conn, $inst_id, $_SESSION['email'], "BRANDING_FAVICON_UPDATE", "Updated browser favicon for the institution");
                $result = ['success' => true, 'message' => 'Favicon updated!', 'path' => '../' . $path];
            }
        } else {
            $result['message'] = 'Invalid type. Use ICO, PNG, JPG, GIF or WebP.';
        }
    } elseif ($type === 'logo_small' && isset($_FILES['logo_small']) && $_FILES['logo_small']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = '../uploads/institutions/logos/';
        if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
        $ext = strtolower(pathinfo($_FILES['logo_small']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
            $fname = 'small_' . uniqid() . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['logo_small']['tmp_name'], $upload_dir . $fname)) {
                $path = 'uploads/institutions/logos/' . $fname;
                $s = $conn->prepare("UPDATE institutions SET logo_small_path=? WHERE id=?");
                $s->bind_param('si', $path, $inst_id);
                $s->execute(); $s->close();
                if (isset($_SESSION['institution_cache'])) unset($_SESSION['institution_cache']);
                
                logAdminAction($conn, $inst_id, $_SESSION['email'], "BRANDING_SMALL_LOGO_UPDATE", "Updated institution small branding logo");
                $result = ['success' => true, 'message' => 'Small Logo updated!', 'path' => '../' . $path];
            }
        } else {
            $result['message'] = 'Invalid file type. Use JPG, PNG, GIF or WebP.';
        }
    }
    echo json_encode($result);
    exit;
}

// ─────────────────────────────────────────────────────────────

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_institution'])) {
    if (!verifyCSRFToken()) {
        $message = "Invalid or expired security token. Please refresh.";
        $messageType = 'error';
    } else {
        $institution_id = $institution['id'];
        $institution_name = trim($_POST['institution_name']);
        $phone = trim($_POST['phone']);
        $website = trim($_POST['website']);
        $address = trim($_POST['address']);
        $city = trim($_POST['city']);
        $state = trim($_POST['state']);
        $postal_code = trim($_POST['postal_code']);
        $principal_name = trim($_POST['principal_name'] ?? '');
        $principal_phone = trim($_POST['principal_phone'] ?? '');

        // Use proper fallback — variable names prefixed to avoid intl extension constant collision
        $INST_CURRENCY_SYMBOL = trim($_POST['currency_symbol'] ?? '') ?: 'Rs.';
        $INST_CURRENCY_CODE   = trim($_POST['currency_code'] ?? '') ?: 'PKR';
        $INST_CURRENCY_NAME   = trim($_POST['currency_name'] ?? '') ?: 'Rupees';

        $logo_path = $institution['logo_path'];


        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = '../uploads/institutions/logos/';
            if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
            $file_tmp = $_FILES['logo']['tmp_name'];
            $file_ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            if (in_array($file_ext, ['jpg','jpeg','png','gif','webp'])) {
                $file_name = uniqid() . '_' . time() . '.' . $file_ext;
                if (move_uploaded_file($file_tmp, $upload_dir . $file_name)) {
                    $logo_path = 'uploads/institutions/logos/' . $file_name;
                }
            }
        }

        $favicon_path = $institution['favicon_path'] ?? null;
        if (isset($_FILES['favicon']) && $_FILES['favicon']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = '../uploads/institutions/favicons/';
            if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
            $file_tmp = $_FILES['favicon']['tmp_name'];
            $file_ext = strtolower(pathinfo($_FILES['favicon']['name'], PATHINFO_EXTENSION));
            if (in_array($file_ext, ['ico','png','png','jpg','jpeg','gif','webp'])) {
                $file_name = 'favicon_' . uniqid() . '.' . $file_ext;
                if (move_uploaded_file($file_tmp, $upload_dir . $file_name)) {
                    $favicon_path = 'uploads/institutions/favicons/' . $file_name;
                }
            }
        }

        $stmt = $conn->prepare("UPDATE institutions SET institution_name=?,phone=?,website=?,address=?,city=?,state=?,postal_code=?,principal_name=?,principal_phone=?,logo_path=?,logo_small_path=?,favicon_path=?,currency_symbol=?,currency_code=?,currency_name=? WHERE id=?");
        $stmt->bind_param("sssssssssssssssi", $institution_name,$phone,$website,$address,$city,$state,$postal_code,$principal_name,$principal_phone,$logo_path,$logo_small_path,$favicon_path,$INST_CURRENCY_SYMBOL,$INST_CURRENCY_CODE,$INST_CURRENCY_NAME,$institution_id);


        if ($stmt->execute()) {
            // SUCCESS - Explicitly refresh the session cache (Fix #44)
            if (session_status() !== PHP_SESSION_NONE) {
                unset($_SESSION['institution_cache']);
            }
            
            // Detailed Change Tracking
            $changes = [];
            if (($institution['institution_name'] ?? '') !== $institution_name) $changes[] = "Name: '{$institution['institution_name']}' -> '$institution_name'";
            if (($institution['phone'] ?? '') !== $phone) $changes[] = "Phone updated";
            if (($institution['website'] ?? '') !== $website) $changes[] = "Website updated";
            if (($institution['currency_code'] ?? '') !== $INST_CURRENCY_CODE) $changes[] = "Currency: '{$institution['currency_code']}' -> '$INST_CURRENCY_CODE'";
            if (($institution['principal_name'] ?? '') !== $principal_name) $changes[] = "Principal: '$principal_name'";
            
            $change_str = !empty($changes) ? " Changes: " . implode(", ", $changes) : " No field changes detected (likely re-saved)";
            
            // Re-fetch to confirm and update local variable context
            $institution = requireInstitutionApproval($conn);
            $message = "Profile updated successfully!";
            $messageType = "success";
            logAdminAction($conn, $institution_id, $_SESSION['email'], "INSTITUTION_PROFILE_UPDATE", "Updated profile details for: $institution_name." . $change_str);
        } else {
            $message = "Database Error: Failed to update profile. " . $stmt->error;
            $messageType = "error";
        }
        $stmt->close();
    }
}

// ── SMS/WHATSAPP CONFIGURATION HANDLER ──────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_sms'])) {
    if (!verifyCSRFToken()) {
        $message = "Invalid or expired security token.";
        $messageType = 'error';
    } else {
        $m_service = $_POST['messaging_service'] ?? 'twilio';
        if (!in_array($m_service, ['twilio', 'aisms', 'telerivet', 'smsgate_cloud', 'smsgate_local'])) $m_service = 'twilio';
        
        // Prevent bypassing the premium addon lock
        if (in_array($m_service, ['aisms', 'telerivet', 'smsgate_cloud', 'smsgate_local']) && empty($institution['has_pro_sms_addon'])) {
            $m_service = 'twilio';
            $message = "Please purchase the Pro SMS Addon to use this gateway.";
            $messageType = 'error';
        }

        $sms_en = isset($_POST['sms_enabled']) ? 1 : 0;
        $m_mode = $_POST['messaging_mode'] ?? 'sms';
        $t_sid = $_POST['twilio_sid'] ?? '';
        $t_token = $_POST['twilio_token'] ?? '';
        $t_phone = $_POST['twilio_phone'] ?? '';
        $t_in = $_POST['sms_template_checkin'] ?? '';
        $t_out = $_POST['sms_template_checkout'] ?? '';
        $t_absent = $_POST['sms_template_absent'] ?? '';

        $a_secret = $_POST['aisms_secret'] ?? null;
        $a_mode = $_POST['aisms_mode'] ?? 'devices';
        $a_device = $_POST['aisms_device'] ?? null;
        $a_whatsapp_acc = $_POST['aisms_whatsapp_account'] ?? null;

        $tr_key = isset($_POST['telerivet_api_key']) ? trim($_POST['telerivet_api_key']) : null;
        $tr_project = isset($_POST['telerivet_project_id']) ? trim($_POST['telerivet_project_id']) : null;
        $tr_phone = isset($_POST['telerivet_phone_id']) ? trim($_POST['telerivet_phone_id']) : null;
        $sg_username = $_POST['smsgate_cloud_username'] ?? $_POST['smsgate_local_username'] ?? '';
        $sg_password = $_POST['smsgate_cloud_password'] ?? $_POST['smsgate_local_password'] ?? '';
        $sg_device_id = $_POST['smsgate_cloud_device_id'] ?? $_POST['smsgate_local_device_id'] ?? '';
        $sg_cloud_url = $_POST['smsgate_cloud_url'] ?? 'api.sms-gate.app:443';
        
        if ($m_service === 'smsgate_cloud') {
            $sg_username = $_POST['smsgate_cloud_username'] ?? '';
            $sg_password = $_POST['smsgate_cloud_password'] ?? '';
            $sg_device_id = $_POST['smsgate_cloud_device_id'] ?? '';
        } elseif ($m_service === 'smsgate_local') {
            $sg_username = $_POST['smsgate_local_username'] ?? '';
            $sg_password = $_POST['smsgate_local_password'] ?? '';
            $sg_device_id = $_POST['smsgate_local_device_id'] ?? '';
        }
        
        $sg_local_ip = $_POST['smsgate_local_ip'] ?? '';
        $sg_local_port = $_POST['smsgate_local_port'] ?? '8080';
        
        $sms_batch_size = isset($_POST['sms_batch_size']) ? (int)$_POST['sms_batch_size'] : 10;
        $sms_batch_delay = isset($_POST['sms_batch_delay']) ? (int)$_POST['sms_batch_delay'] : 1500;

        $inst_id = $institution['id'];
        
        // Safely ensure row exists
        $stmt_init = $conn->prepare("INSERT IGNORE INTO global_attendance_settings (institution_id, enable_scanning, checkin_start, checkin_end, checkout_start, checkout_end) VALUES (?, 1, '07:00:00', '10:00:00', '13:00:00', '18:00:00')");
        $stmt_init->bind_param("i", $inst_id);
        $stmt_init->execute();
        $stmt_init->close();

        $stmt_curr = $conn->prepare("SELECT twilio_token, aisms_secret, telerivet_api_key, smsgate_password FROM global_attendance_settings WHERE institution_id = ?");
        $stmt_curr->bind_param("i", $inst_id);
        $stmt_curr->execute();
        $res = $stmt_curr->get_result();
        $row = $res->fetch_assoc();
        $existing_twilio_token = $row ? ($row['twilio_token'] ?? '') : '';
        $existing_aisms_secret = $row ? ($row['aisms_secret'] ?? '') : '';
        $existing_tr_key = $row ? ($row['telerivet_api_key'] ?? '') : '';
        $existing_smsgate_password = $row ? ($row['smsgate_password'] ?? '') : '';
        $stmt_curr->close();

        // Handle Masking for Twilio
        if (preg_match('/^[•·*]{8,32}$/u', $t_token)) {
            $t_token = $existing_twilio_token;
        } else {
            $t_token = SecurityHelper::encrypt(trim($t_token));
        }

        // Handle Masking for AiSMS
        if (preg_match('/^[•·*]{8,32}$/u', $a_secret)) {
            $a_secret = $existing_aisms_secret;
        } else {
            $a_secret = SecurityHelper::encrypt(trim($a_secret));
        }

        // Handle Masking for Telerivet
        if (preg_match('/^[•·*]{8,32}$/u', $tr_key)) {
            $tr_key = $existing_tr_key;
        } else {
            $tr_key = SecurityHelper::encrypt(trim($tr_key));
        }

        // Handle Masking for SMS Gate
        if (preg_match('/^[•·*]{8,32}$/u', $sg_password)) {
            $sg_password = $existing_smsgate_password;
        } else {
            $sg_password = SecurityHelper::encrypt(trim($sg_password));
        }

        $st_in = isset($_POST['enable_sms_checkin']) ? 1 : 0;
        $st_out = isset($_POST['enable_sms_checkout']) ? 1 : 0;
        $st_absent = isset($_POST['enable_sms_absent']) ? 1 : 0;
        $st_ann = isset($_POST['enable_sms_announcement']) ? 1 : 0;
        $st_fees = isset($_POST['enable_sms_fees']) ? 1 : 0;
        $t_ann = $_POST['sms_template_announcement'] ?? '';
        $t_fees = $_POST['sms_template_fees'] ?? '';

        $stmt = $conn->prepare("UPDATE global_attendance_settings SET 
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
            $inst_id
        );

        if ($stmt->execute()) {
            $message = "SMS & WhatsApp API settings updated!";
            $messageType = 'success';

            // Detailed changes for SMS
            $sms_changes = [];
            $sms_changes[] = "Gateway: " . strtoupper($m_service);
            $sms_changes[] = "Mode: " . strtoupper($m_mode);
            $sms_changes[] = "Service: " . ($sms_en ? 'ENABLED' : 'DISABLED');
            
            logAdminAction($conn, $institution_id, $_SESSION['email'], "SMS_CONFIG_UPDATE", "Updated messaging gateway settings. " . implode(" | ", $sms_changes));
        } else {
            $message = "Failed to update SMS settings.";
            $messageType = 'error';
        }
        $stmt->close();

    }
}

// ── SMTP CONFIGURATION HANDLER ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_smtp'])) {
    if (!verifyCSRFToken()) {
        $message = "Invalid or expired security token.";
        $messageType = 'error';
    } else {
        $smtp_data = [
            'SMTP_ENABLED' => isset($_POST['smtp_enabled']) ? 'true' : 'false',
            'SMTP_AUTH_SEC' => isset($_POST['smtp_auth_sec']) ? 'true' : 'false',
            'SMTP_ENROLLMENT' => isset($_POST['smtp_enrollment']) ? 'true' : 'false',
            'SMTP_FINANCE' => isset($_POST['smtp_finance']) ? 'true' : 'false',
            'SMTP_STAFF_MGMT' => isset($_POST['smtp_staff_mgmt']) ? 'true' : 'false',
            'MAIL_HOST' => trim($_POST['mail_host']),
            'MAIL_PORT' => trim($_POST['mail_port']),
            'MAIL_USER' => trim($_POST['mail_user']),
            'MAIL_PASS' => trim($_POST['mail_pass']), // Admin can enter new pass
            'MAIL_FROM' => trim($_POST['mail_from']),
            'MAIL_FROM_NAME' => trim($_POST['mail_from_name']),
        ];

        $envPath = '../.env';
        if (file_exists($envPath)) {
            $envContent = file_get_contents($envPath);
            foreach ($smtp_data as $key => $value) {
                // If value is empty and it's password, we might want to keep old one?
                // But usually in settings forms, empty means keep current.
                // However, .env values are plain text here.
                if ($key === 'MAIL_PASS' && empty($value)) continue;

                $pattern = "/^" . preg_quote($key, '/') . "=.*/m";
                if (preg_match($pattern, $envContent)) {
                    $envContent = preg_replace($pattern, $key . "=" . $value, $envContent);
                } else {
                    $envContent .= "\n" . $key . "=" . $value;
                }
            }
            if (file_put_contents($envPath, $envContent) !== false) {
                $message = "SMTP settings updated successfully!";
                $messageType = 'success';
                
                $smtp_status = isset($_POST['smtp_enabled']) ? 'ENABLED' : 'DISABLED';
                $smtp_host = trim($_POST['mail_host']);
                logAdminAction($conn, $institution_id, $_SESSION['email'], "SMTP_CONFIG_UPDATE", "Updated global SMTP settings. Host: $smtp_host | Status: $smtp_status");

                // Update $_ENV for current execution
                foreach ($smtp_data as $k => $v) {
                    if ($k === 'MAIL_PASS' && empty($v)) continue;
                    $_ENV[$k] = $v;
                }
            } else {
                $message = "Failed to update .env file. Check permissions.";
                $messageType = 'error';
            }
        }
    }
}
// ─────────────────────────────────────────────────────────────

$displayLogo    = getInstitutionLogo($institution);
$displayFavicon = getInstitutionFavicon($institution);

// Fetch Current SMS Settings
$stmt = $conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
$stmt->bind_param("i", $institution['id']);
$stmt->execute();
$sms_settings = $stmt->get_result()->fetch_assoc();
$stmt->close();
?>
<style>
/* ── Google Font ── */
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');

/* ── Reset inside module ── */
.iprofile-wrap, .iprofile-wrap * { box-sizing: border-box; }
.iprofile-wrap { 
    font-family: 'Inter', system-ui, sans-serif; 
    overflow-x: hidden !important; 
    width: 100% !important;
    max-width: 100% !important;
    position: relative;
    margin: 0; padding: 0;
}

.iprofile-wrap .iph-panel, 
.iprofile-wrap .smtp-panel {
    width: 100% !important;
    max-width: 100% !important;
    overflow-x: hidden !important;
}

/* ══════════════════════════════════════════
   HERO CARD
══════════════════════════════════════════ */
.iph-hero {
    background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 60%, #60a5fa 100%);
    border-radius: 20px;
    padding: 32px 36px;
    position: relative;
    overflow: hidden;
    margin-bottom: 24px;
    box-shadow: 0 12px 40px rgba(37,99,235,0.30);
    isolation: isolate;
}
.iph-hero::before {
    content:'';
    position:absolute; top:-80px; right:-80px;
    width:280px; height:280px;
    background: radial-gradient(circle, rgba(255,255,255,0.14) 0%, transparent 70%);
    border-radius:50%;
}
.iph-hero::after {
    content:'';
    position:absolute; bottom:-60px; left:30%;
    width:200px; height:200px;
    background: rgba(255,255,255,0.05);
    border-radius:50%;
}
.iph-hero-inner {
    position: relative; z-index: 2;
    display: flex; align-items: center; gap: 24px; flex-wrap: nowrap;
    overflow: hidden;
}
@media (max-width: 640px) {
    .iph-hero { padding: 22px 18px; }
    .iph-hero-inner {
        flex-direction: column;
        align-items: flex-start;
        gap: 16px;
        overflow: visible;
    }
    .iph-save-btn {
        width: 100%;
        justify-content: center;
    }
    .iph-name { font-size: 1.3rem; }
    .iph-panel-body { padding: 18px; }
    .smtp-header, .smtp-body { padding: 16px 18px; }
}

@media (max-width: 480px) {
    .iph-panel-body { padding: 14px; }
    .smtp-header, .smtp-body { padding: 12px 14px; }
    .iph-grid { gap: 15px; }
}
.iph-logo-wrap { position:relative; flex-shrink:0; }
.iph-logo {
    width:94px; height:94px;
    background:white; border-radius:18px;
    padding:8px; object-fit:contain;
    border:3px solid rgba(255,255,255,0.35);
    box-shadow:0 8px 30px rgba(0,0,0,0.18);
    display:block;
}
.iph-cam-btn {
    position:absolute; bottom:-5px; right:-5px;
    width:30px; height:30px; border-radius:50%;
    background:white; border:none;
    color:#2563eb; font-size:0.75rem;
    display:flex; align-items:center; justify-content:center;
    cursor:pointer;
    box-shadow:0 3px 10px rgba(0,0,0,0.2);
    transition:all .2s ease;
}
.iph-cam-btn:hover { background:#2563eb; color:white; transform:scale(1.1); }

.iph-meta { flex:1; min-width:0; }
.iph-name {
    font-size:1.75rem; font-weight:800; color:#fff;
    letter-spacing:-0.5px; margin:0 0 10px; line-height:1.2;
}
.iph-chips { display:flex; flex-wrap:wrap; gap:8px; }
.iph-chip {
    display:inline-flex; align-items:center; gap:6px;
    background:rgba(255,255,255,0.15);
    backdrop-filter:blur(10px);
    border:1px solid rgba(255,255,255,0.28);
    color:#fff; border-radius:100px;
    padding:5px 14px; font-size:0.75rem; font-weight:600;
}
.iph-chip i { font-size:0.8rem; }

.iph-save-btn {
    display:inline-flex; align-items:center; gap:9px;
    background:#fff; color:#1e40af;
    border:none; border-radius:12px;
    padding:13px 26px; font-weight:700; font-size:0.88rem;
    cursor:pointer; font-family:'Inter',sans-serif;
    box-shadow:0 6px 20px rgba(0,0,0,0.15);
    transition:all .25s ease;
    flex-shrink:0;
}
.iph-save-btn:hover {
    background:#1e40af; color:#fff;
    transform:translateY(-2px);
    box-shadow:0 10px 28px rgba(30,64,175,0.35);
}
.iph-save-btn.disabled-btn { opacity:.7; pointer-events:none; }

/* ══════════════════════════════════════════
   GRID
══════════════════════════════════════════ */
.iph-grid {
    display:grid;
    grid-template-columns:1fr 320px;
    gap:22px;
    align-items:start;
}
@media(max-width:992px){ .iph-grid{ grid-template-columns:1fr; } }

/* ══════════════════════════════════════════
   PANEL
══════════════════════════════════════════ */
.iph-panel {
    background:#fff;
    border-radius:18px;
    border:1px solid #e8ecf4;
    box-shadow:0 2px 12px rgba(0,0,0,0.05);
    overflow:hidden;
}
.iph-panel-header {
    display:flex; align-items:center;
    padding:18px 26px;
    border-bottom:1px solid #e8ecf4;
    gap:10px;
}
.iph-panel-icon {
    width:38px; height:38px; border-radius:10px;
    background:#eff4ff; color:#2563eb;
    display:flex; align-items:center; justify-content:center;
    font-size:0.95rem; flex-shrink:0;
}
.iph-panel-title {
    font-size:0.82rem; font-weight:800;
    text-transform:uppercase; letter-spacing:0.8px;
    color:#374151; margin:0;
}
.iph-panel-body { padding:26px; }

/* Section Divider */
.iph-divider {
    display:flex; align-items:center; gap:12px;
    margin:26px 0 20px;
}
.iph-divider-line { flex:1; height:1px; background:#e8ecf4; }
.iph-divider-label {
    font-size:0.68rem; font-weight:800;
    text-transform:uppercase; letter-spacing:1.5px;
    color:#9ca3af; white-space:nowrap;
    display:flex; align-items:center; gap:6px;
}
.iph-divider-label i { color:#2563eb; font-size:0.72rem; }

/* ══════════════════════════════════════════
   FORM FIELDS
══════════════════════════════════════════ */
.iph-field { margin-bottom:20px; }
.iph-field:last-child { margin-bottom:0; }
.iph-label {
    display:block;
    font-size:0.76rem; font-weight:700;
    text-transform:uppercase; letter-spacing:0.6px;
    color:#6b7280; margin-bottom:7px;
}
.iph-input, .iph-textarea {
    width:100%;
    border:1.5px solid #dee3ed;
    border-radius:10px;
    padding:11px 15px;
    font-size:0.92rem; font-family:'Inter',sans-serif;
    color:#111827; background:#fff;
    outline:none; transition:all .2s ease;
}
.iph-input:focus, .iph-textarea:focus {
    border-color:#2563eb;
    box-shadow:0 0 0 4px rgba(37,99,235,0.09);
}
.iph-input.iph-readonly {
    background:#f9fafb; color:#9ca3af; cursor:not-allowed;
}
.iph-textarea { resize:vertical; min-height:88px; line-height:1.6; }
.iph-hint {
    font-size:0.73rem; color:#9ca3af;
    margin-top:5px; display:flex; align-items:center; gap:5px;
}
.iph-hint i { color:#2563eb; font-size:0.68rem; }
.iph-row-2 { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
.iph-row-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:16px; }
@media(max-width:640px){
    .iph-row-2,.iph-row-3 { grid-template-columns:1fr; }
    .iph-hero { padding:22px 18px; }
    .iph-name { font-size:1.3rem; }
    .iph-panel-body { padding:18px; }
    .mode-selector-grid { display: flex; flex-direction: column; gap: 10px; width: 100%; }
    .mode-label { width: 100%; min-width: 0; }
}

@media(min-width: 641px) {
    .mode-selector-grid { display: flex; gap: 12px; width: 100%; }
    .mode-label { flex: 1; min-width: 0; }
}

/* ══════════════════════════════════════════
   SIDEBAR
══════════════════════════════════════════ */
.iph-side-stack { display:flex; flex-direction:column; gap:18px; }

/* Info Rows */
.iph-info-row {
    display:flex; align-items:center; justify-content:space-between;
    padding:10px 0; border-bottom:1px solid #f3f4f8;
}
.iph-info-row:last-child { border-bottom:none; padding-bottom:0; }
.iph-info-key {
    font-size:0.73rem; font-weight:700;
    text-transform:uppercase; letter-spacing:0.5px; color:#9ca3af;
}
.iph-info-val {
    font-size:0.82rem; font-weight:700;
    color:#111827; text-align:right; max-width:58%; word-break:break-all;
}
.iph-status-active {
    display:inline-flex; align-items:center; gap:5px;
    color:#059669; font-size:0.82rem; font-weight:700;
}
.iph-status-active::before {
    content:''; width:7px; height:7px; border-radius:50%;
    background:#10b981;
    box-shadow:0 0 0 3px rgba(16,185,129,.15);
}

/* Avatar block */
.iph-avatar-box {
    text-align:center; padding:20px 16px;
    background:#f8faff; border-radius:12px;
    border:1.5px dashed #c7d2fe;
    margin-bottom:20px;
}
.iph-avatar-icon {
    width:72px; height:72px; border-radius:16px;
    background:linear-gradient(135deg,#eff4ff,#dbeafe);
    color:#2563eb; font-size:1.9rem;
    display:flex; align-items:center; justify-content:center;
    margin:0 auto 10px;
}
.iph-avatar-label {
    font-size:0.73rem; font-weight:700;
    text-transform:uppercase; letter-spacing:0.5px; color:#9ca3af;
}

/* Security card */
.iph-security-note {
    font-size:0.77rem; color:#6b7280; line-height:1.6;
    margin-bottom:14px;
}
.iph-outline-btn {
    display:flex; align-items:center; justify-content:center; gap:8px;
    width:100%; padding:11px 16px;
    border:1.5px solid #2563eb; color:#2563eb;
    background:none; font-family:'Inter',sans-serif;
    font-weight:600; font-size:0.82rem;
    border-radius:10px; cursor:pointer;
    transition:all .2s ease;
}
.iph-outline-btn:hover { background:#2563eb; color:#fff; }
.iph-outline-btn.btn-teal { border-color: #10b981; color: #10b981; }
.iph-outline-btn.btn-teal:hover { background: #10b981; color: #fff; }

/* Stat Mini Cards (inside left panel) */
.iph-stat-row {
    display:grid; grid-template-columns:repeat(3,1fr); gap:12px;
    margin-bottom:24px;
}
.iph-stat-card {
    background:#f8faff; border-radius:12px;
    border:1px solid #e0e8ff;
    padding:14px 12px; text-align:center;
}
.iph-stat-num {
    font-size:1.4rem; font-weight:800; color:#1e3a8a;
    line-height:1.1;
}
.iph-stat-label {
    font-size:0.67rem; font-weight:700;
    text-transform:uppercase; letter-spacing:0.7px;
    color:#6b7280; margin-top:4px;
}
.iph-stat-icon {
    font-size:1.3rem; margin-bottom:6px;
}

/* ══════════════════════════════════════════
   VISUAL BRANDING (NEW)
══════════════════════════════════════════ */
.iph-brand-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 20px;
}
.iph-brand-card {
    background: #f8faff;
    border-radius: 16px;
    border: 1px dashed #c7d2fe;
    padding: 24px;
    transition: all 0.3s ease;
}
.iph-brand-card:hover {
    border-color: #4361ee;
    background: #ffffff;
    box-shadow: 0 10px 25px rgba(67, 97, 238, 0.08);
}
.iph-brand-title {
    font-size: 0.72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: #4b5563;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.iph-brand-title i { color: #4361ee; }

.iph-brand-flex {
    display: flex;
    align-items: center;
    gap: 20px;
}
.iph-brand-preview {
    width: 64px;
    height: 64px;
    background: white;
    border-radius: 12px;
    padding: 8px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border: 1px solid #e5e7eb;
}
.iph-brand-preview img {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
}
.iph-brand-details { flex: 1; }
.iph-brand-hint {
    font-size: 0.72rem;
    color: #9ca3af;
    margin-top: 6px;
    line-height: 1.4;
}

.iph-upload-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #ffffff;
    border: 1.5px solid #dee3ed;
    padding: 8px 16px;
    border-radius: 10px;
    font-size: 0.78rem;
    font-weight: 700;
    color: #374151;
    cursor: pointer;
    transition: all 0.2s ease;
}
.iph-upload-btn:hover {
    background: #4361ee;
    color: #fff;
    border-color: #4361ee;
}

/* ══════════════════════════════════════════
   SMTP PANEL (NO HOVER)
   ══════════════════════════════════════════ */
.smtp-panel {
    border: 1.5px solid #e2e8f0 !important;
    background: #ffffff !important;
    box-shadow: none !important;
    transition: none !important;
    border-radius: 18px;
    overflow: hidden;
    margin-top: 20px;
    width: 95%;
}
.smtp-panel:hover {
    transform: none !important;
    box-shadow: none !important;
    border-color: #e2e8f0 !important;
}
.smtp-header {
    background: #f8fafc;
    padding: 18px 26px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    gap: 12px;
}
.smtp-icon {
    width: 40px;
    height: 40px;
    background: #f1f5f9;
    color: #475569;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
}
.smtp-title {
    font-size: 0.85rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: #1e293b;
    margin: 0;
}
.smtp-body {
    padding: 26px;
    display: none; /* Hidden by default */
}
.smtp-body.active {
    display: block;
}
.smtp-btn-save {
    background: #1e293b;
    color: white;
    border: none;
    padding: 12px 24px;
    border-radius: 10px;
    font-weight: 700;
    font-size: 0.85rem;
    cursor: pointer;
    width: 100%;
    margin-top: 15px;
    transition: none !important;
}
.smtp-btn-save:hover {
    background: #0f172a;
    transform: none !important;
}
.smtp-toggle-btn {
    margin-left: auto;
    background: none;
    border: 1px solid #cbd5e1;
    color: #64748b;
    padding: 6px 14px;
    border-radius: 8px;
    font-size: 0.72rem;
    font-weight: 700;
    cursor: pointer;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* ══════════════════════════════════════════
   GLOBAL TOGGLE SWITCH
   ══════════════════════════════════════════ */
.global-toggle-switch {
  position: relative;
  display: inline-block;
  width: 48px;
  height: 24px;
}
.global-toggle-switch input { 
  opacity: 0;
  width: 0;
  height: 0;
}
.global-toggle-slider {
  position: absolute;
  cursor: pointer;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background-color: #cbd5e1;
  transition: .3s;
  border-radius: 34px;
}
.global-toggle-slider:before {
  position: absolute;
  content: "";
  height: 18px;
  width: 18px;
  left: 3px;
  bottom: 3px;
  background-color: white;
  transition: .3s;
  border-radius: 50%;
  box-shadow: 0 2px 4px rgba(0,0,0,0.15);
}
.global-toggle-switch input:checked + .global-toggle-slider { background-color: #10b981; }
.global-toggle-switch input:checked + .global-toggle-slider:before { transform: translateX(24px); }
</style>

<div class="iprofile-wrap" style="padding:32px 0 40px;">

    <?php if ($message): ?>
        <script>
            (function() {
                const triggerToast = () => {
                    if (typeof window.showToast === 'function') {
                        window.showToast("<?php echo addslashes($message); ?>", "<?php echo $messageType; ?>");
                    }
                };
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', triggerToast);
                } else {
                    triggerToast();
                }
            })();
        </script>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" id="ipForm">
        <?php echo getCSRFTokenField(); ?>

        <!-- ═══ HERO ═══ -->
        <div class="iph-hero">
            <div class="iph-hero-inner">

                <!-- Logo -->
                <div class="iph-logo-wrap">
                    <img src="<?php echo htmlspecialchars($displayLogo); ?>" alt="Logo" class="iph-logo" id="ipLogoPreview">
                </div>

                <!-- Name & Chips -->
                <div class="iph-meta">
                    <h1 class="iph-name"><?php echo htmlspecialchars($institution['institution_name']); ?></h1>
                    <div class="iph-chips">
                        <span class="iph-chip"><i class="fas fa-certificate" style="color:#fbbf24;"></i> <?php echo htmlspecialchars($institution['institution_code']); ?></span>
                    </div>
                </div>

                <button type="submit" name="update_institution" value="1" class="iph-save-btn" id="ipSaveBtn">
                    <i class="fas fa-save"></i> Save Profile
                </button>

            </div>
        </div>

        <!-- ═══ TWO COLUMN GRID ═══ -->
        <div class="iph-grid">

            <!-- ════ LEFT: MAIN FORM ════ -->
            <div style="display:flex;flex-direction:column;gap:20px;">

                <!-- ─ Visual Branding Panel ─ -->
                <div class="iph-panel">
                    <div class="iph-panel-header">
                        <div class="iph-panel-icon" style="background:#eef2ff;color:#4361ee;"><i class="fas fa-magic"></i></div>
                        <h5 class="iph-panel-title">Visual Branding</h5>
                    </div>
                    <div class="iph-panel-body">
                        <div class="iph-brand-grid">
                            
                            <!-- Logo Card -->
                            <div class="iph-brand-card">
                                <h6 class="iph-brand-title"><i class="fas fa-building"></i> Institution Logo</h6>
                                <div class="iph-brand-flex">
                                    <div class="iph-brand-preview">
                                        <img src="<?php echo htmlspecialchars($displayLogo); ?>" id="ipLogoPanelPreview" alt="Logo">
                                    </div>
                                    <div class="iph-brand-details">
                                        <label for="ipLogoInput" class="iph-upload-btn">
                                            <i class="fas fa-cloud-upload-alt"></i> Choose Logo
                                        </label>
                                        <input type="file" name="logo" id="ipLogoInput" style="display:none;" accept="image/*" onchange="ipPreviewLogo(this)">
                                        <p class="iph-brand-hint">Used in headers and reports. PNG/JPG recommended.</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Small Logo Card -->
                            <div class="iph-brand-card">
                                <h6 class="iph-brand-title"><i class="fas fa-image"></i> Small / Compact Logo</h6>
                                <div class="iph-brand-flex">
                                    <div class="iph-brand-preview">
                                        <img src="<?php echo !empty($institution['logo_small_path']) ? '../' . htmlspecialchars($institution['logo_small_path']) : htmlspecialchars($displayLogo); ?>" id="ipLogoSmallPanelPreview" alt="Small Logo">
                                    </div>
                                    <div class="iph-brand-details">
                                        <label for="ipLogoSmallInput" class="iph-upload-btn">
                                            <i class="fas fa-cloud-upload-alt"></i> Choose Small Logo
                                        </label>
                                        <input type="file" name="logo_small" id="ipLogoSmallInput" style="display:none;" accept="image/*" onchange="ipPreviewSmallLogo(this)">
                                        <p class="iph-brand-hint">Used for sidebar icons, compact cards, or ID cards. Square/Circular recommended.</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Favicon Card -->
                            <div class="iph-brand-card">
                                <h6 class="iph-brand-title"><i class="fas fa-window-maximize"></i> Browser Favicon</h6>
                                <div class="iph-brand-flex">
                                    <div class="iph-brand-preview" id="ipFaviconBox" style="width:56px;height:56px;border-radius:12px;background:linear-gradient(135deg,#eef2ff,#dbeafe);border:1.5px dashed #a5b4fc;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                        <?php if (!empty($institution['favicon_path'])): ?>
                                            <img src="<?php echo htmlspecialchars($displayFavicon); ?>" id="ipFaviconPreview" alt="Favicon" style="max-width:38px;max-height:38px;object-fit:contain;border-radius:6px;">
                                        <?php else: ?>
                                            <!-- SVG placeholder shown when no favicon uploaded -->
                                            <span id="ipFaviconPlaceholder" style="display:flex;flex-direction:column;align-items:center;gap:2px;">
                                                <svg width="28" height="28" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                    <rect width="28" height="28" rx="6" fill="#e0e7ff"/>
                                                    <rect x="3" y="3" width="22" height="5" rx="2" fill="#818cf8"/>
                                                    <circle cx="5.5" cy="5.5" r="1.2" fill="#fff"/>
                                                    <circle cx="9" cy="5.5" r="1.2" fill="#fff"/>
                                                    <circle cx="12.5" cy="5.5" r="1.2" fill="#fff"/>
                                                    <rect x="3" y="10" width="22" height="15" rx="2" fill="#c7d2fe"/>
                                                    <text x="14" y="21" text-anchor="middle" font-size="8" font-weight="bold" fill="#4f46e5" font-family="sans-serif">ICO</text>
                                                </svg>
                                            </span>
                                            <img src="" id="ipFaviconPreview" alt="Favicon" style="display:none;max-width:38px;max-height:38px;object-fit:contain;border-radius:6px;">
                                        <?php endif; ?>
                                    </div>
                                    <div class="iph-brand-details">
                                        <label for="ipFaviconInput" class="iph-upload-btn">
                                            <i class="fas fa-image"></i> <?php echo empty($institution['favicon_path']) ? 'Upload Favicon' : 'Change Icon'; ?>
                                        </label>
                                        <input type="file" name="favicon" id="ipFaviconInput" style="display:none;" accept="image/*" onchange="ipPreviewFavicon(this)">
                                        <p class="iph-brand-hint">Tab icon. Ideal size: 32x32px or 64x64px.</p>
                                        <?php if (empty($institution['favicon_path'])): ?>
                                            <p class="iph-brand-hint" style="color:#818cf8;font-weight:600;margin-top:2px;"><i class="fas fa-info-circle"></i> No favicon uploaded yet</p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

                <!-- ─ Regional & Currency Panel ─ -->
                <div class="iph-panel">
                    <div class="iph-panel-header">
                        <div class="iph-panel-icon" style="background:#fff7ed;color:#ea580c;"><i class="fas fa-globe"></i></div>
                        <h5 class="iph-panel-title">Regional & Currency</h5>
                    </div>
                    <div class="iph-panel-body">
                        <div class="iph-row-2">
                            <div class="iph-field">
                                <label class="iph-label">Currency Symbol</label>
                                <div style="display:flex;gap:10px;">
                                    <select class="iph-input" style="width:100px;" onchange="document.getElementById('curr_sym').value = this.value; document.getElementById('curr_code').value = this.options[this.selectedIndex].getAttribute('data-code'); document.getElementById('curr_name').value = this.options[this.selectedIndex].getAttribute('data-name');">
                                        <option value="">Select...</option>
                                        <option value="Rs." data-code="PKR" data-name="Rupees" <?php echo ($institution['currency_symbol'] == 'Rs.') ? 'selected' : ''; ?>>PKR (Rs.)</option>
                                        <option value="$" data-code="USD" data-name="Dollars" <?php echo ($institution['currency_symbol'] == '$' && $institution['currency_code'] == 'USD') ? 'selected' : ''; ?>>USD ($)</option>
                                        <option value="£" data-code="GBP" data-name="Pounds" <?php echo ($institution['currency_symbol'] == '£') ? 'selected' : ''; ?>>GBP (£)</option>
                                        <option value="€" data-code="EUR" data-name="Euros" <?php echo ($institution['currency_symbol'] == '€') ? 'selected' : ''; ?>>EUR (€)</option>
                                        <option value="₹" data-code="INR" data-name="Rupees" <?php echo ($institution['currency_symbol'] == '₹') ? 'selected' : ''; ?>>INR (₹)</option>
                                        <option value="د.إ" data-code="AED" data-name="Dirhams" <?php echo ($institution['currency_symbol'] == 'د.إ') ? 'selected' : ''; ?>>AED (د.إ)</option>
                                        <option value="SR" data-code="SAR" data-name="Riyals" <?php echo ($institution['currency_symbol'] == 'SR') ? 'selected' : ''; ?>>SAR (SR)</option>
                                        <option value="$" data-code="CAD" data-name="Dollars" <?php echo ($institution['currency_symbol'] == '$' && $institution['currency_code'] == 'CAD') ? 'selected' : ''; ?>>CAD ($)</option>
                                    </select>
                                    <input type="text" name="currency_symbol" id="curr_sym" class="iph-input" 
                                        value="<?php echo htmlspecialchars($institution['currency_symbol'] ?? 'Rs.'); ?>" 
                                        placeholder="e.g. $">
                                </div>
                                <p class="iph-hint">Symbol shown next to prices.</p>
                            </div>
                            <div class="iph-field">
                                <label class="iph-label">Currency Code (ISO)</label>
                                <input type="text" name="currency_code" id="curr_code" class="iph-input" 
                                    value="<?php echo htmlspecialchars($institution['currency_code'] ?? 'PKR'); ?>" 
                                    placeholder="e.g. USD">
                                <p class="iph-hint">Used for internal processing.</p>
                            </div>
                            <div class="iph-field">
                                <label class="iph-label">Currency Name (Long)</label>
                                <input type="text" name="currency_name" id="curr_name" class="iph-input" 
                                    value="<?php echo htmlspecialchars($institution['currency_name'] ?? 'Rupees'); ?>" 
                                    placeholder="e.g. Dollars">
                                <p class="iph-hint">Usage: "<?php echo htmlspecialchars($institution['currency_name'] ?? 'Rupees'); ?> One Thousand Only"</p>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- ─ Basic Info Panel ─ -->

                <div class="iph-panel">
                    <div class="iph-panel-header">
                        <div class="iph-panel-icon"><i class="fas fa-id-card-alt"></i></div>
                        <h5 class="iph-panel-title">Basic Identification</h5>
                    </div>
                    <div class="iph-panel-body">

                        <div class="iph-field">
                            <label class="iph-label">Full Institution Name</label>
                            <input type="text" name="institution_name" class="iph-input"
                                value="<?php echo htmlspecialchars($institution['institution_name']); ?>" required
                                placeholder="Enter your institution's full legal name">
                        </div>

                        <div class="iph-row-2">
                            <div class="iph-field">
                                <label class="iph-label">Contact Email</label>
                                <input type="email" class="iph-input iph-readonly"
                                    value="<?php echo htmlspecialchars($institution['email']); ?>" readonly disabled>
                                <p class="iph-hint"><i class="fas fa-lock"></i> Linked to license — cannot be changed.</p>
                            </div>
                            <div class="iph-field">
                                <label class="iph-label">Primary Phone</label>
                                <input type="text" name="phone" class="iph-input"
                                    value="<?php echo htmlspecialchars($institution['phone'] ?? ''); ?>"
                                    placeholder="+1 234 567 890">
                            </div>
                        </div>

                        <div class="iph-field">
                            <label class="iph-label">Official Website</label>
                            <input type="url" name="website" class="iph-input"
                                value="<?php echo htmlspecialchars($institution['website'] ?? ''); ?>"
                                placeholder="https://yourschool.edu">
                        </div>

                    </div>
                </div>

                <!-- ─ Location Panel ─ -->
                <div class="iph-panel">
                    <div class="iph-panel-header">
                        <div class="iph-panel-icon" style="background:#fff0f0;color:#ef4444;"><i class="fas fa-map-marker-alt"></i></div>
                        <h5 class="iph-panel-title">Location Details</h5>
                    </div>
                    <div class="iph-panel-body">
                        <div class="iph-field">
                            <label class="iph-label">Street Address</label>
                            <textarea name="address" class="iph-textarea" placeholder="Enter full street address..."><?php echo htmlspecialchars($institution['address'] ?? ''); ?></textarea>
                        </div>
                        <div class="iph-row-3">
                            <div class="iph-field">
                                <label class="iph-label">City</label>
                                <input type="text" name="city" class="iph-input" value="<?php echo htmlspecialchars($institution['city'] ?? ''); ?>" placeholder="City">
                            </div>
                            <div class="iph-field">
                                <label class="iph-label">State / Province</label>
                                <input type="text" name="state" class="iph-input" value="<?php echo htmlspecialchars($institution['state'] ?? ''); ?>" placeholder="State">
                            </div>
                            <div class="iph-field">
                                <label class="iph-label">Postal Code</label>
                                <input type="text" name="postal_code" class="iph-input" value="<?php echo htmlspecialchars($institution['postal_code'] ?? ''); ?>" placeholder="00000">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ─ SMTP (Email) Settings Panel ─ -->
                <div class="smtp-panel">
                    <div class="smtp-header">
                        <div class="smtp-icon" style="background:#eff6ff; color:#2563eb;"><i class="fas fa-envelope-open-text"></i></div>
                        <div>
                            <h5 class="smtp-title">SMTP (Email) Configuration</h5>
                            <p style="font-size: 0.7rem; color: #64748b; margin: 2px 0 0;">Manage outgoing mail server settings</p>
                        </div>
                        <button type="button" class="smtp-toggle-btn" onclick="toggleSmtpPanel(this)">
                            Configure
                        </button>
                    </div>
                    <div class="smtp-body" id="smtpSettingsBody">
                            <input type="hidden" name="update_smtp" value="1">
                            
                            <!-- Master Service Toggle -->
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px dashed #e2e8f0;">
                                <div>
                                    <h6 style="margin: 0; font-size: 0.88rem; font-weight: 800; color: #1e293b;"><i class="fas fa-power-off text-primary" style="margin-right:8px;"></i> Email Service Status</h6>
                                    <p class="iph-hint" style="margin: 4px 0 0;">Turn this OFF to instantly pause all outgoing system emails globally (Invoices, OTPs, Notices).</p>
                                </div>
                                <label class="global-toggle-switch">
                                    <input type="checkbox" name="smtp_enabled" id="smtp_enabled" value="true" <?php echo (($_ENV['SMTP_ENABLED'] ?? 'true') === 'true') ? 'checked' : ''; ?>>
                                    <span class="global-toggle-slider"></span>
                                </label>
                            </div>

                            <!-- Granular Service Toggles -->
                            <div style="margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px dashed #e2e8f0;">
                                <h6 style="font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 16px;"><i class="fas fa-sliders-h" style="margin-right:6px;"></i> Module-Specific Toggles</h6>
                                
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                                    <!-- Auth & Security -->
                                    <div style="display: flex; align-items: center; justify-content: space-between; background: #fafafa; padding: 10px 14px; border-radius: 8px; border: 1px solid #f1f5f9;">
                                        <div>
                                            <div style="font-size: 0.8rem; font-weight: 700; color: #1e293b;">Auth & Security</div>
                                            <div style="font-size: 0.65rem; color: #64748b; margin-top: 2px;">OTPs, PW Resets, Verifications</div>
                                        </div>
                                        <label class="global-toggle-switch" style="transform: scale(0.85); transform-origin: right;">
                                            <input type="checkbox" name="smtp_auth_sec" value="true" <?php echo (($_ENV['SMTP_AUTH_SEC'] ?? 'true') === 'true') ? 'checked' : ''; ?>>
                                            <span class="global-toggle-slider"></span>
                                        </label>
                                    </div>
                                    
                                    <!-- Enrollment -->
                                    <div style="display: flex; align-items: center; justify-content: space-between; background: #fafafa; padding: 10px 14px; border-radius: 8px; border: 1px solid #f1f5f9;">
                                        <div>
                                            <div style="font-size: 0.8rem; font-weight: 700; color: #1e293b;">Online Admissions</div>
                                            <div style="font-size: 0.65rem; color: #64748b; margin-top: 2px;">Registration receipts, Approvals</div>
                                        </div>
                                        <label class="global-toggle-switch" style="transform: scale(0.85); transform-origin: right;">
                                            <input type="checkbox" name="smtp_enrollment" value="true" <?php echo (($_ENV['SMTP_ENROLLMENT'] ?? 'true') === 'true') ? 'checked' : ''; ?>>
                                            <span class="global-toggle-slider"></span>
                                        </label>
                                    </div>

                                    <!-- Finance -->
                                    <div style="display: flex; align-items: center; justify-content: space-between; background: #fafafa; padding: 10px 14px; border-radius: 8px; border: 1px solid #f1f5f9;">
                                        <div>
                                            <div style="font-size: 0.8rem; font-weight: 700; color: #1e293b;">Fee & Finance</div>
                                            <div style="font-size: 0.65rem; color: #64748b; margin-top: 2px;">Fee Invoices, Payment Receipts</div>
                                        </div>
                                        <label class="global-toggle-switch" style="transform: scale(0.85); transform-origin: right;">
                                            <input type="checkbox" name="smtp_finance" value="true" <?php echo (($_ENV['SMTP_FINANCE'] ?? 'true') === 'true') ? 'checked' : ''; ?>>
                                            <span class="global-toggle-slider"></span>
                                        </label>
                                    </div>

                                    <!-- Staff Management -->
                                    <div style="display: flex; align-items: center; justify-content: space-between; background: #fafafa; padding: 10px 14px; border-radius: 8px; border: 1px solid #f1f5f9;">
                                        <div>
                                            <div style="font-size: 0.8rem; font-weight: 700; color: #1e293b;">Staff Management</div>
                                            <div style="font-size: 0.65rem; color: #64748b; margin-top: 2px;">Credentials, Onboarding details</div>
                                        </div>
                                        <label class="global-toggle-switch" style="transform: scale(0.85); transform-origin: right;">
                                            <input type="checkbox" name="smtp_staff_mgmt" value="true" <?php echo (($_ENV['SMTP_STAFF_MGMT'] ?? 'true') === 'true') ? 'checked' : ''; ?>>
                                            <span class="global-toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div class="iph-field">
                                <label class="iph-label">SMTP Host</label>
                                <input type="text" name="mail_host" class="iph-input" 
                                    value="<?php echo htmlspecialchars($_ENV['MAIL_HOST'] ?? 'smtp.gmail.com'); ?>" 
                                    placeholder="e.g. smtp.gmail.com">
                            </div>

                            <div class="iph-row-2">
                                <div class="iph-field">
                                    <label class="iph-label">SMTP Port</label>
                                    <input type="number" name="mail_port" class="iph-input" 
                                        value="<?php echo htmlspecialchars($_ENV['MAIL_PORT'] ?? '587'); ?>" 
                                        placeholder="587 or 465">
                                </div>
                                <div class="iph-field">
                                    <label class="iph-label">Sender Email (From)</label>
                                    <input type="email" name="mail_from" class="iph-input" 
                                        value="<?php echo htmlspecialchars($_ENV['MAIL_FROM'] ?? ''); ?>" 
                                        placeholder="noreply@yourdomain.com">
                                </div>
                            </div>

                            <div class="iph-field">
                                <label class="iph-label">Sender Name</label>
                                <input type="text" name="mail_from_name" class="iph-input" 
                                    value="<?php echo htmlspecialchars($_ENV['MAIL_FROM_NAME'] ?? ''); ?>" 
                                    placeholder="e.g. ScholarAims Academy">
                            </div>

                            <div class="iph-field">
                                <label class="iph-label">SMTP Username</label>
                                <input type="text" name="mail_user" class="iph-input" 
                                    value="<?php echo htmlspecialchars($_ENV['MAIL_USER'] ?? ''); ?>" 
                                    placeholder="your_email@gmail.com">
                            </div>

                            <div class="iph-field">
                                <label class="iph-label">SMTP Password</label>
                                <div style="position:relative;">
                                    <input type="password" name="mail_pass" id="mail_pass" class="iph-input" 
                                        placeholder="••••••••••••" value="<?php echo htmlspecialchars($_ENV['MAIL_PASS'] ?? ''); ?>">
                                    <i class="fas fa-eye" id="toggleSmtpPass" style="position:absolute; right:15px; top:50%; transform:translateY(-50%); cursor:pointer; color:#94a3b8; font-size:0.9rem;"></i>
                                </div>
                                <p class="iph-hint" style="color:#ef4444;"><i class="fas fa-exclamation-triangle"></i> For Gmail, use an <strong>App Password</strong>, not your regular password.</p>
                            </div>

                            <button type="submit" class="smtp-btn-save">
                                <i class="fas fa-paper-plane" style="margin-right: 8px;"></i> Save SMTP Configuration
                            </button>
                    </div>
                </div>

                <!-- ─ SMS & WhatsApp API Configuration ─ -->
                <div class="smtp-panel" style="margin-top: 24px;">
                    <div class="smtp-header" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 12px; flex: 1; min-width: 0;">
                            <div class="smtp-icon" style="background:#f0fdf4; color:#10b981; flex-shrink: 0;"><i class="fab fa-whatsapp"></i></div>
                            <div style="min-width: 0;">
                                <h5 class="smtp-title" style="white-space: normal; overflow-wrap: break-word; font-size: 0.82rem;">SMS & WhatsApp API Setup</h5>
                                <p style="font-size: 0.65rem; color: #64748b; margin: 2px 0 0; line-height: 1.3;">Twilio & Multi-Gateway Integration</p>
                            </div>
                        </div>
                        <button type="button" class="smtp-toggle-btn" onclick="toggleSmsPanel(this)" style="white-space: nowrap;">
                            Configure
                        </button>
                    </div>
                    <div class="smtp-body" id="smsSettingsBody">
                            <input type="hidden" name="update_sms" value="1">

                            <div class="smtp-status-row" style="margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px dashed #e2e8f0; overflow: hidden; width: 100%;">
                                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 15px; width: 100%; flex-wrap: wrap;">
                                    <div style="flex: 1; min-width: 180px;">
                                        <h6 style="margin: 0; font-size: 1rem; font-weight: 800; color: #1e293b; display: flex; align-items: center; gap: 8px;">
                                            <i class="fas fa-tower-broadcast text-primary" style="font-size: 0.95rem;"></i> Messaging Service Status
                                        </h6>
                                        <p class="iph-hint" style="margin: 6px 0 0; line-height: 1.5; display: block;">Automated SMS/WhatsApp alerts.</p>
                                    </div>
                                    <label class="global-toggle-switch" style="flex-shrink: 0; margin-top: 4px;">
                                        <input type="checkbox" name="sms_enabled" id="sms_enabled" value="true" <?php echo (($sms_settings['enable_sms'] ?? 0)) ? 'checked' : ''; ?>>
                                        <span class="global-toggle-slider"></span>
                                    </label>
                                </div>
                            </div>

                            <div class="iph-field">
                                <label class="iph-label">Messaging Mode</label>
                                <div class="mode-selector-grid">
                                    <label class="mode-label">
                                        <input type="radio" name="messaging_mode" value="sms" style="display:none;" 
                                               <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'sms') ? 'checked' : ''; ?>
                                               onchange="updateMessagingModeUI(this)">
                                        <div class="mode-selector-card <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'sms') ? 'active-sms' : ''; ?>" style="border: 2px solid <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'sms') ? '#2563eb' : '#e2e8f0'; ?>; padding: 15px 12px; border-radius: 12px; text-align: center; transition: all 0.3s; background: <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'sms') ? '#f0f7ff' : '#fff'; ?>;">
                                            <div style="width: 38px; height: 38px; background: <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'sms') ? '#2563eb' : '#f1f5f9'; ?>; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 10px; transition: all 0.3s;">
                                                <i class="fas fa-sms" style="font-size: 1.15rem; color: <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'sms') ? '#fff' : '#64748b'; ?>;"></i>
                                            </div>
                                            <span style="font-size: 0.8rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'sms') ? '#1e40af' : '#64748b'; ?>;">Direct SMS</span>
                                        </div>
                                    </label>
                                    <label class="mode-label">
                                        <input type="radio" name="messaging_mode" value="whatsapp" style="display:none;" 
                                               <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'whatsapp') ? 'checked' : ''; ?>
                                               onchange="updateMessagingModeUI(this)">
                                        <div class="mode-selector-card <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'whatsapp') ? 'active-whatsapp' : ''; ?>" style="border: 2px solid <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'whatsapp') ? '#10b981' : '#e2e8f0'; ?>; padding: 15px 12px; border-radius: 12px; text-align: center; transition: all 0.3s; background: <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'whatsapp') ? '#f0fdf4' : '#fff'; ?>;">
                                            <div style="width: 38px; height: 38px; background: <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'whatsapp') ? '#10b981' : '#f1f5f9'; ?>; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 10px; transition: all 0.3s;">
                                                <i class="fab fa-whatsapp" style="font-size: 1.15rem; color: <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'whatsapp') ? '#fff' : '#64748b'; ?>;"></i>
                                            </div>
                                            <span style="font-size: 0.8rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'whatsapp') ? '#065f46' : '#64748b'; ?>;">WhatsApp</span>
                                        </div>
                                    </label>
                                </div>
                            </div>

<?php 
// Fallback logic for frontend visual state
// NEW: Check if addon is BOTH installed AND enabled
$is_addon_active = !empty($institution['has_pro_sms_addon']) && in_array('sms_pro', $enabled_modules);
$effective_service = $sms_settings['messaging_service'] ?? 'twilio';
if (!$is_addon_active && $effective_service !== 'twilio') {
    $effective_service = 'twilio';
}
?>
                             <div class="iph-field">
                                <label class="iph-label">Select Primary Gateway</label>
                                <select name="messaging_service" id="messaging_service" class="iph-input" onchange="toggleGatewayFields(this.value)">
                                    <option value="twilio" <?php echo ($effective_service == 'twilio') ? 'selected' : ''; ?>>Twilio (International) - Default</option>
                                    
                                    <?php if ($is_addon_active): ?>
                                        <option value="telerivet" <?php echo ($effective_service == 'telerivet') ? 'selected' : ''; ?>>Telerivet (Standard)</option>
                                        <option value="aisms" <?php echo ($effective_service == 'aisms') ? 'selected' : ''; ?>>AiSMS.pk (Pakistan / Android)</option>
                                        <option value="smsgate_cloud" <?php echo ($effective_service == 'smsgate_cloud') ? 'selected' : ''; ?>>SMS Gate App - Cloud Server</option>
                                        <option value="smsgate_local" <?php echo ($effective_service == 'smsgate_local') ? 'selected' : ''; ?>>SMS Gate App - Local Server</option>
                                    <?php else: ?>
                                        <optgroup label="👑 Premium SMS Addon Required">
                                            <option value="telerivet" disabled>Telerivet (Standard) 🔒</option>
                                            <option value="aisms" disabled>AiSMS.pk (Pakistan / Android) 🔒</option>
                                            <option value="smsgate_cloud" disabled>SMS Gate App - Cloud Server 🔒</option>
                                            <option value="smsgate_local" disabled>SMS Gate App - Local Server 🔒</option>
                                        </optgroup>
                                    <?php endif; ?>
                                </select>
                                <?php if (!$is_addon_active): ?>
                                    <div style="margin-top: 10px;">
                                        <a href="http://localhost/scholaraims/student_management/index.php?module=settings%2Fmodule_management.php" style="display:inline-flex; align-items:center; gap:8px; padding: 8px 16px; background:linear-gradient(135deg, #f59e0b, #d97706); color:white; border-radius:8px; font-weight:700; text-decoration:none; font-size:0.8rem; box-shadow:0 4px 12px rgba(217, 119, 6, 0.3);">
                                            <i class="fas fa-rocket"></i> <?php echo !empty($institution['has_pro_sms_addon']) ? 'Activate Pro SMS' : 'Upgrade to Pro SMS'; ?>
                                        </a>
                                    </div>
                                <?php endif; ?>
                             </div>

                             <!-- Twilio Specific Fields -->
                             <div id="twilio_fields" <?php echo ($effective_service !== 'twilio') ? 'style="display:none;"' : ''; ?>>
                                <div class="iph-field">
                                    <label class="iph-label">Twilio Account SID</label>
                                    <input type="text" name="twilio_sid" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_sid'] ?? ''); ?>" placeholder="ACXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX">
                                </div>

                                <div class="iph-row-2">
                                    <div class="iph-field">
                                        <label class="iph-label">Auth Token</label>
                                        <div style="position:relative;">
                                            <input type="password" name="twilio_token" id="twilio_token" class="iph-input" placeholder="Enter Twilio Token" value="<?php echo !empty($sms_settings['twilio_token']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['twilio_token'])) : ''; ?>">
                                            <i class="fas fa-eye" id="toggleSmsToken" style="position:absolute; right:15px; top:50%; transform:translateY(-50%); cursor:pointer; color:#94a3b8; font-size:0.9rem;"></i>
                                        </div>
                                    </div>
                                    <div class="iph-field">
                                        <label class="iph-label">Twilio Phone / Number</label>
                                        <input type="text" name="twilio_phone" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_phone'] ?? ''); ?>" placeholder="+1234567890">
                                    </div>
                                </div>
                             </div>

                             <!-- AiSMS Specific Fields -->
                             <div id="aisms_fields" <?php echo ($effective_service !== 'aisms') ? 'style="display:none;"' : ''; ?>>
                                <div class="iph-field">
                                    <label class="iph-label">AiSMS API Secret</label>
                                    <div style="position:relative;">
                                        <input type="password" name="aisms_secret" id="aisms_secret" class="iph-input" placeholder="Enter AiSMS Secret" value="<?php echo !empty($sms_settings['aisms_secret']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['aisms_secret'])) : ''; ?>">
                                        <i class="fas fa-eye" id="toggleAiSmsSecret" style="position:absolute; right:15px; top:50%; transform:translateY(-50%); cursor:pointer; color:#94a3b8; font-size:0.9rem;"></i>
                                    </div>
                                    <p class="iph-hint">Get this from (Tools -> API Keys) page on AiSMS.pk panel.</p>
                                </div>

                                <div class="iph-row-2" id="aisms_sms_logic" <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'whatsapp') ? 'style="display:none;"' : ''; ?>>
                                    <div class="iph-field">
                                        <label class="iph-label">AiSMS Mode</label>
                                        <select name="aisms_mode" class="iph-input" onchange="toggleAiSmsMode(this.value)">
                                            <option value="devices" <?php echo (($sms_settings['aisms_mode'] ?? 'devices') == 'devices') ? 'selected' : ''; ?>>Android Devices</option>
                                            <option value="credits" <?php echo (($sms_settings['aisms_mode'] ?? 'devices') == 'credits') ? 'selected' : ''; ?>>Credit Gateways</option>
                                        </select>
                                    </div>
                                    <div class="iph-field" id="aisms_device_field" <?php echo (($sms_settings['aisms_mode'] ?? 'devices') !== 'devices') ? 'style="display:none;"' : ''; ?>>
                                        <label class="iph-label">Device ID</label>
                                        <input type="text" name="aisms_device" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['aisms_device'] ?? ''); ?>" placeholder="e.g. 123">
                                    </div>
                                </div>

                                <div class="iph-field" id="aisms_whatsapp_logic" <?php echo (($sms_settings['messaging_mode'] ?? 'sms') !== 'whatsapp') ? 'style="display:none;"' : ''; ?>>
                                    <label class="iph-label">WhatsApp Account ID</label>
                                    <input type="text" name="aisms_whatsapp_account" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['aisms_whatsapp_account'] ?? ''); ?>" placeholder="e.g. 50">
                                    <p class="iph-hint">The unique ID of your WhatsApp account on AiSMS panel.</p>
                                </div>
                             </div>

                             <!-- Telerivet Specific Fields -->
                             <div id="telerivet_fields" <?php echo ($effective_service !== 'telerivet') ? 'style="display:none;"' : ''; ?>>
                                <div class="iph-field">
                                    <label class="iph-label">Telerivet API Key</label>
                                    <div style="position:relative;">
                                        <input type="password" name="telerivet_api_key" id="telerivet_api_key" class="iph-input" placeholder="Enter Telerivet API Key" value="<?php echo !empty($sms_settings['telerivet_api_key']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['telerivet_api_key'])) : ''; ?>">
                                        <i class="fas fa-eye" id="toggleTelerivetKey" style="position:absolute; right:15px; top:50%; transform:translateY(-50%); cursor:pointer; color:#94a3b8; font-size:0.9rem;"></i>
                                    </div>
                                    <p class="iph-hint">Get this from (API Keys) in your Telerivet dashboard.</p>
                                </div>

                                <div class="iph-row-2">
                                    <div class="iph-field">
                                        <label class="iph-label">Project ID</label>
                                        <input type="text" name="telerivet_project_id" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['telerivet_project_id'] ?? ''); ?>" placeholder="PJxxxxxxxxxxxx">
                                    </div>
                                    <div class="iph-field">
                                        <label class="iph-label">Phone ID (Optional)</label>
                                        <input type="text" name="telerivet_phone_id" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['telerivet_phone_id'] ?? ''); ?>" placeholder="PHxxxxxxxxxxxx">
                                    </div>
                                </div>
                             </div>

                             <!-- SMS Gate (Cloud Server) Specific Fields -->
                             <div id="smsgate_cloud_fields" <?php echo ($effective_service !== 'smsgate_cloud') ? 'style="display:none;"' : ''; ?>>
                                <div class="iph-row-2">
                                    <div class="iph-field">
                                        <label class="iph-label">Username</label>
                                        <input type="text" name="smsgate_cloud_username" class="iph-input smsgate-username" value="<?php echo htmlspecialchars($sms_settings['smsgate_username'] ?? ''); ?>" placeholder="Auto-generated username">
                                        <p class="iph-hint">From Cloud Server section in the app.</p>
                                    </div>
                                    <div class="iph-field">
                                        <label class="iph-label">Password</label>
                                        <div style="position:relative;">
                                            <input type="password" name="smsgate_cloud_password" class="iph-input smsgate-password" placeholder="Enter Password" value="<?php echo !empty($sms_settings['smsgate_password']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['smsgate_password'])) : ''; ?>">
                                            <i class="fas fa-eye toggleSmsgatePass" style="position:absolute; right:15px; top:50%; transform:translateY(-50%); cursor:pointer; color:#94a3b8; font-size:0.9rem;"></i>
                                        </div>
                                    </div>
                                </div>
                                <div class="iph-row-2">
                                    <div class="iph-field">
                                        <label class="iph-label">Server Address</label>
                                        <input type="text" name="smsgate_cloud_url" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_cloud_url'] ?? 'api.sms-gate.app:443'); ?>" placeholder="e.g. api.sms-gate.app:443">
                                        <p class="iph-hint">Typically api.sms-gate.app:443</p>
                                    </div>
                                    <div class="iph-field">
                                        <label class="iph-label">Device ID</label>
                                        <input type="text" name="smsgate_cloud_device_id" class="iph-input smsgate-device-id" value="<?php echo htmlspecialchars($sms_settings['smsgate_device_id'] ?? ''); ?>" placeholder="e.g. IQYylbSCdn9qeNRC2f5Ne">
                                    </div>
                                </div>
                             </div>

                             <!-- SMS Gate (Local Server) Specific Fields -->
                             <div id="smsgate_local_fields" <?php echo (($sms_settings['messaging_service'] ?? 'twilio') !== 'smsgate_local') ? 'style="display:none;"' : ''; ?>>
                                <div class="iph-row-2">
                                    <div class="iph-field">
                                        <label class="iph-label">Local Server Username</label>
                                        <input type="text" name="smsgate_local_username" class="iph-input smsgate-username-local" value="<?php echo htmlspecialchars($sms_settings['smsgate_username'] ?? ''); ?>" placeholder="Username">
                                        <p class="iph-hint">Configured in app settings.</p>
                                    </div>
                                    <div class="iph-field">
                                        <label class="iph-label">Local Server Password</label>
                                        <div style="position:relative;">
                                            <input type="password" name="smsgate_local_password" class="iph-input smsgate-password-local" placeholder="Enter Password" value="<?php echo !empty($sms_settings['smsgate_password']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['smsgate_password'])) : ''; ?>">
                                            <i class="fas fa-eye toggleSmsgatePass" style="position:absolute; right:15px; top:50%; transform:translateY(-50%); cursor:pointer; color:#94a3b8; font-size:0.9rem;"></i>
                                        </div>
                                    </div>
                                </div>
                                <div class="iph-row-2">
                                    <div class="iph-field">
                                        <label class="iph-label">Device Local IP</label>
                                        <input type="text" name="smsgate_local_ip" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_local_ip'] ?? ''); ?>" placeholder="e.g. 192.168.1.100">
                                    </div>
                                    <div class="iph-field">
                                        <label class="iph-label">Server Port</label>
                                        <input type="number" name="smsgate_local_port" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_local_port'] ?? '8080'); ?>" placeholder="8080">
                                    </div>
                                </div>
                                <div class="iph-field" style="margin-top: 5px;">
                                    <label class="iph-label">Device ID</label>
                                    <input type="text" name="smsgate_local_device_id" class="iph-input smsgate-device-id-local" value="<?php echo htmlspecialchars($sms_settings['smsgate_device_id'] ?? ''); ?>" placeholder="e.g. fffffffffffffffffffffffb9507e5100">
                                </div>
                             </div>


                            <div class="iph-divider">
                                <div class="iph-divider-line"></div>
                                <span class="iph-divider-label"><i class="fas fa-comment-dots"></i> Message Templates</span>
                                <div class="iph-divider-line"></div>
                            </div>

                            <div class="iph-field">
                                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                                    <label class="iph-label" style="margin-bottom:0;">Check-in Template</label>
                                    <label class="global-toggle-switch" style="transform: scale(0.75);">
                                        <input type="checkbox" name="enable_sms_checkin" value="1" <?php echo (($sms_settings['enable_sms_checkin'] ?? 1)) ? 'checked' : ''; ?>>
                                        <span class="global-toggle-slider"></span>
                                    </label>
                                </div>
                                <textarea name="sms_template_checkin" class="iph-textarea" placeholder="Hello [Student Name], you checked in at [Time]."><?php echo htmlspecialchars($sms_settings['sms_template_checkin'] ?? ''); ?></textarea>
                            </div>

                            <div class="iph-field">
                                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                                    <label class="iph-label" style="margin-bottom:0;">Check-out Template</label>
                                    <label class="global-toggle-switch" style="transform: scale(0.75);">
                                        <input type="checkbox" name="enable_sms_checkout" value="1" <?php echo (($sms_settings['enable_sms_checkout'] ?? 1)) ? 'checked' : ''; ?>>
                                        <span class="global-toggle-slider"></span>
                                    </label>
                                </div>
                                <textarea name="sms_template_checkout" class="iph-textarea" placeholder="Hello [Student Name], you checked out at [Time]."><?php echo htmlspecialchars($sms_settings['sms_template_checkout'] ?? ''); ?></textarea>
                            </div>

                            <div class="iph-field">
                                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                                    <label class="iph-label" style="margin-bottom:0;">Absence Alert Template</label>
                                    <label class="global-toggle-switch" style="transform: scale(0.75);">
                                        <input type="checkbox" name="enable_sms_absent" value="1" <?php echo (($sms_settings['enable_sms_absent'] ?? 1)) ? 'checked' : ''; ?>>
                                        <span class="global-toggle-slider"></span>
                                    </label>
                                </div>
                                <textarea name="sms_template_absent" class="iph-textarea" placeholder="Dear Parent, [Student Name] is absent today [Date]."><?php echo htmlspecialchars($sms_settings['sms_template_absent'] ?? ''); ?></textarea>
                            </div>

                            <div class="iph-field">
                                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                                    <label class="iph-label" style="margin-bottom:0;">General Announcements</label>
                                    <label class="global-toggle-switch" style="transform: scale(0.75);">
                                        <input type="checkbox" name="enable_sms_announcement" value="1" <?php echo (($sms_settings['enable_sms_announcement'] ?? 1)) ? 'checked' : ''; ?>>
                                        <span class="global-toggle-slider"></span>
                                    </label>
                                </div>
                                <textarea name="sms_template_announcement" class="iph-textarea" placeholder="Important Notice: [Message] Date: [Date] Time: [Time]"><?php echo htmlspecialchars($sms_settings['sms_template_announcement'] ?? ''); ?></textarea>
                            </div>

                            <div class="iph-field">
                                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                                    <label class="iph-label" style="margin-bottom:0;">Fees & Invoices</label>
                                    <label class="global-toggle-switch" style="transform: scale(0.75);">
                                        <input type="checkbox" name="enable_sms_fees" value="1" <?php echo (($sms_settings['enable_sms_fees'] ?? 1)) ? 'checked' : ''; ?>>
                                        <span class="global-toggle-slider"></span>
                                    </label>
                                </div>
                                <textarea name="sms_template_fees" class="iph-textarea" placeholder="Fee Alert: [Student Name], your invoice for [Month] of [Amount] is due. Date: [Date] Time: [Time]"><?php echo htmlspecialchars($sms_settings['sms_template_fees'] ?? ''); ?></textarea>
                            </div>

                            <div class="iph-hint" style="margin-bottom: 20px;">
                                <i class="fas fa-info-circle"></i> Dynamic Tags: <strong>[Student Name]</strong>, <strong>[Student Class/Year]</strong>, <strong>[Roll No]</strong>, <strong>[Time]</strong>, <strong>[Date]</strong>
                            </div>

                            <div style="margin-bottom: 24px; padding-top: 20px; border-top: 1px dashed #e2e8f0;">
                                <h6 style="margin: 0 0 16px 0; font-size: 0.88rem; font-weight: 800; color: #1e293b;">
                                    <i class="fas fa-shield-alt text-primary" style="margin-right:8px;"></i> Queue Processing Speed (Anti-Spam)
                                </h6>
                                <p class="iph-hint" style="margin-top: -10px; margin-bottom: 16px;">
                                    Control how fast the background SMS queue processes messages. This helps prevent Android/Telecom bans.
                                </p>
                                <div class="iph-row-2">
                                    <div class="iph-field">
                                        <label class="iph-label">Batch Size (Messages / chunk)</label>
                                        <input type="number" name="sms_batch_size" class="iph-input" min="1" max="100"
                                            value="<?php echo htmlspecialchars($sms_settings['sms_batch_size'] ?? '10'); ?>">
                                    </div>
                                    <div class="iph-field">
                                        <label class="iph-label">Batch Delay (Milliseconds)</label>
                                        <input type="number" name="sms_batch_delay" class="iph-input" min="0" max="30000" step="100"
                                            value="<?php echo htmlspecialchars($sms_settings['sms_batch_delay'] ?? '1500'); ?>">
                                    </div>
                                </div>
                            </div>

                            <button type="submit" class="smtp-btn-save" style="background:#0369a1;">
                                <i class="fas fa-save" style="margin-right: 8px;"></i> Save Messaging Configuration
                            </button>
                    </div>
                </div>

            </div><!-- /left -->

            <!-- ════ RIGHT SIDEBAR ════ -->
            <div class="iph-side-stack">

                <!-- ─ Head of Institution ─ -->
                <div class="iph-panel">
                    <div class="iph-panel-header">
                        <div class="iph-panel-icon" style="background:#f0fdf4;color:#059669;"><i class="fas fa-user-tie"></i></div>
                        <h5 class="iph-panel-title">Head of Institution</h5>
                    </div>
                    <div class="iph-panel-body">
                        <div class="iph-field">
                            <label class="iph-label">Principal / Admin Name</label>
                            <input type="text" name="principal_name" class="iph-input"
                                value="<?php echo htmlspecialchars($institution['principal_name'] ?? ''); ?>"
                                placeholder="Full Name">
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Direct Contact Number</label>
                            <input type="text" name="principal_phone" class="iph-input"
                                value="<?php echo htmlspecialchars($institution['principal_phone'] ?? ''); ?>"
                                placeholder="+1 234 567 890">
                        </div>
                    </div>
                </div>

                <!-- ─ Institution Details ─ -->
                <div class="iph-panel">
                    <div class="iph-panel-header">
                        <div class="iph-panel-icon" style="background:#fefce8;color:#d97706;"><i class="fas fa-id-card"></i></div>
                        <h5 class="iph-panel-title">Institution Details</h5>
                    </div>
                    <div class="iph-panel-body">
                        <div class="iph-info-row">
                            <span class="iph-info-key">ID Code</span>
                            <span class="iph-info-val" style="font-family:monospace;font-size:.75rem;"><?php echo htmlspecialchars($institution['institution_code']); ?></span>
                        </div>
                        <div class="iph-info-row">
                            <span class="iph-info-key">Status</span>
                            <span class="iph-info-val iph-status-active">Active</span>
                        </div>
                        <div class="iph-info-row">
                            <span class="iph-info-key">Portal</span>
                            <span class="iph-info-val">Verified</span>
                        </div>
                        <div class="iph-info-row">
                            <span class="iph-info-key">Email</span>
                            <span class="iph-info-val" style="font-size:.72rem;"><?php echo htmlspecialchars($institution['email']); ?></span>
                        </div>
                    </div>
                </div>



                <!-- ─ Portal Security ─ -->
                <div class="iph-panel">
                    <div class="iph-panel-header">
                        <div class="iph-panel-icon" style="background:#fff1f2;color:#e11d48;"><i class="fas fa-shield-alt"></i></div>
                        <h5 class="iph-panel-title">Portal Security</h5>
                    </div>
                    <div class="iph-panel-body">
                        <p class="iph-security-note">
                            Ensure institution details are accurate for document generation, reports, and compliance.
                        </p>
                        <button type="button" onclick="loadModule('settings/staff_management.php')" class="iph-outline-btn">
                            <i class="fas fa-users-cog"></i> Manage Staff Access
                        </button>
                    </div>
                </div>

                <!-- ─ Two Way Security ─ -->
                <div class="iph-panel">
                    <div class="iph-panel-header">
                        <div class="iph-panel-icon" style="background:#ecfdf5;color:#10b981;"><i class="fas fa-shield-halved"></i></div>
                        <h5 class="iph-panel-title">Two Way Security</h5>
                    </div>
                    <div class="iph-panel-body">
                        <p class="iph-security-note">
                            Add an extra layer of protection to your account by enabling Two-Factor Authentication.
                        </p>
                        <button type="button" onclick="window.location.href='../auth/setup_2fa.php'" class="iph-outline-btn btn-teal">
                            <i class="fas fa-lock"></i> Setup 2FA
                        </button>
                    </div>
                </div>

            </div><!-- /sidebar -->
        </div><!-- /grid -->
    </form>
</div>

<script>
// ── SMTP (Email) Settings Helpers ──────────────────────────────
// ── SMTP (Email) Settings Helpers ──────────────────────────────
function toggleSmtpPanel(btn) {
    const body = document.getElementById('smtpSettingsBody');
    body.classList.toggle('active');
    btn.textContent = body.classList.contains('active') ? 'Hide Settings' : 'Configure';
}

function toggleSmsPanel(btn) {
    const body = document.getElementById('smsSettingsBody');
    body.classList.toggle('active');
    btn.textContent = body.classList.contains('active') ? 'Hide Settings' : 'Configure';
}

// Toggle Passwords/Tokens Visibility
(function() {
    // SMTP Pass
    const passInput = document.getElementById('mail_pass');
    const passToggle = document.getElementById('toggleSmtpPass');
    if (passToggle && passInput) {
        passToggle.onclick = function() {
            const type = passInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passInput.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        };
    }
    
    // Twilio Token
    const tokenInput = document.getElementById('twilio_token');
    const tokenToggle = document.getElementById('toggleSmsToken');
    if (tokenToggle && tokenInput) {
        tokenToggle.onclick = function() {
            const type = tokenInput.getAttribute('type') === 'password' ? 'text' : 'password';
            tokenInput.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        };
    }
    // AiSMS Secret
    const asecretInput = document.getElementById('aisms_secret');
    const asecretToggle = document.getElementById('toggleAiSmsSecret');
    if (asecretToggle && asecretInput) {
        asecretToggle.onclick = function() {
            const type = asecretInput.getAttribute('type') === 'password' ? 'text' : 'password';
            asecretInput.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        };
    }
    // Telerivet Key
    const tkeyInput = document.getElementById('telerivet_api_key');
    const tkeyToggle = document.getElementById('toggleTelerivetKey');
    if (tkeyToggle && tkeyInput) {
        tkeyToggle.onclick = function() {
            const type = tkeyInput.getAttribute('type') === 'password' ? 'text' : 'password';
            tkeyInput.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        };
    }
    
    // SMS Gate Password toggles
    document.querySelectorAll('.toggleSmsgatePass').forEach(function(toggleObj) {
        toggleObj.onclick = function() {
            const inputObj = this.previousElementSibling;
            if(inputObj) {
                const type = inputObj.getAttribute('type') === 'password' ? 'text' : 'password';
                inputObj.setAttribute('type', type);
                this.classList.toggle('fa-eye');
                this.classList.toggle('fa-eye-slash');
            }
        };
    });
})();

function toggleGatewayFields(val) {
    document.getElementById('twilio_fields').style.display = (val === 'twilio') ? 'block' : 'none';
    document.getElementById('aisms_fields').style.display = (val === 'aisms') ? 'block' : 'none';
    document.getElementById('telerivet_fields').style.display = (val === 'telerivet') ? 'block' : 'none';
    document.getElementById('smsgate_cloud_fields').style.display = (val === 'smsgate_cloud') ? 'block' : 'none';
    document.getElementById('smsgate_local_fields').style.display = (val === 'smsgate_local') ? 'block' : 'none';
}


function toggleAiSmsMode(val) {
    document.getElementById('aisms_device_field').style.display = (val === 'devices') ? 'block' : 'none';
}

function updateMessagingModeUI(radio) {
    const allCards = document.querySelectorAll('.mode-selector-card');
    allCards.forEach(card => {
        card.style.borderColor = '#e2e8f0';
        card.style.background = '#fff';
        const iconContainer = card.querySelector('div');
        iconContainer.style.background = '#f1f5f9';
        const icon = iconContainer.querySelector('i');
        icon.style.color = '#64748b';
        const label = card.querySelector('span');
        label.style.color = '#64748b';
    });

    const activeCard = radio.nextElementSibling;
    const isSms = radio.value === 'sms';
    const primaryColor = isSms ? '#2563eb' : '#10b981';
    const bgColor = isSms ? '#f0f7ff' : '#f0fdf4';
    const textColor = isSms ? '#1e40af' : '#065f46';

    activeCard.style.borderColor = primaryColor;
    activeCard.style.background = bgColor;
    const activeIconContainer = activeCard.querySelector('div');
    activeIconContainer.style.background = primaryColor;
    const activeIcon = activeIconContainer.querySelector('i');
    activeIcon.style.color = '#fff';
    const activeLabel = activeCard.querySelector('span');
    activeLabel.style.color = textColor;

    // Trigger sub-logic for AiSMS
    if (document.getElementById('messaging_service').value === 'aisms') {
        document.getElementById('aisms_sms_logic').style.display = (radio.value === 'sms') ? 'flex' : 'none';
        document.getElementById('aisms_whatsapp_logic').style.display = (radio.value === 'whatsapp') ? 'block' : 'none';
    }
}


// ── Auto-upload helpers ───────────────────────────────────────
function ipAutoUpload(type, fileInput, btnEl) {
    if (!fileInput.files || !fileInput.files[0]) return;

    // Show loading state on button
    var origHTML = btnEl.innerHTML;
    btnEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading...';
    btnEl.style.pointerEvents = 'none';

    var fd = new FormData();
    fd.append('ajax_brand_upload', type);
    fd.append(type, fileInput.files[0]);

    fetch('institution_profile.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            btnEl.innerHTML = origHTML;
            btnEl.style.pointerEvents = '';
            if (data.success) {
                if (typeof showToast === 'function') showToast(data.message, 'success');
                setTimeout(function() { location.reload(); }, 1200);
            } else {
                if (typeof showToast === 'function') showToast(data.message, 'error');
            }
        })
        .catch(() => {
            btnEl.innerHTML = origHTML;
            btnEl.style.pointerEvents = '';
            if (typeof showToast === 'function') showToast('Upload failed. Please try again.', 'error');
        });
}

function ipPreviewLogo(input) {
    if (!input.files || !input.files[0]) return;

    // Preview instantly
    var r = new FileReader();
    r.onload = function(e) {
        document.getElementById('ipLogoPreview').src = e.target.result;
        var p = document.getElementById('ipLogoPanelPreview');
        if (p) p.src = e.target.result;
    };
    r.readAsDataURL(input.files[0]);

    // Auto-upload
    var btn = document.querySelector('label[for="ipLogoInput"].iph-upload-btn');
    if (btn) ipAutoUpload('logo', input, btn);
}

function ipPreviewFavicon(input) {
    if (!input.files || !input.files[0]) return;

    // Preview instantly
    var r2 = new FileReader();
    r2.onload = function(e) {
        var img = document.getElementById('ipFaviconPreview');
        var placeholder = document.getElementById('ipFaviconPlaceholder');
        if (placeholder) placeholder.style.display = 'none';
        if (img) { img.src = e.target.result; img.style.display = 'block'; }
    };
    r2.readAsDataURL(input.files[0]);

    // Auto-upload
    var btn2 = document.querySelector('label[for="ipFaviconInput"].iph-upload-btn');
    if (btn2) ipAutoUpload('favicon', input, btn2);
}

function ipPreviewSmallLogo(input) {
    if (!input.files || !input.files[0]) return;

    var r = new FileReader();
    r.onload = function(e) {
        var p = document.getElementById('ipLogoSmallPanelPreview');
        if (p) p.src = e.target.result;
    };
    r.readAsDataURL(input.files[0]);

    var btn = document.querySelector('label[for="ipLogoSmallInput"].iph-upload-btn');
    if (btn) ipAutoUpload('logo_small', input, btn);
}

document.getElementById('ipSaveBtn').addEventListener('click', function(){
    this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
    this.classList.add('disabled-btn');
});

</script>