<?php
/**
 * SMS Background Worker & Central Processor
 */

// 1. AJAX/CLI Detection & Header Preparation
$is_cli = (php_sapi_name() === 'cli');
$is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_POST['ajax']) && $_POST['ajax'] == '1') || (isset($_POST['action']) && $_POST['action'] === 'process_sms_queue');

if ($is_ajax) {
    ob_start();
    header('Content-Type: application/json');
}

// 2. Dependency Loading
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/sms_helper.php';
require_once __DIR__ . '/../includes/SecurityHelper.php';

// Authentication & Authorization Check
if (!$is_cli && !isset($_SESSION['user_id'])) {
    if ($is_ajax) {
        if (ob_get_level()) ob_clean();
        http_response_code(401);
        die(json_encode(['success' => false, 'message' => 'Unauthorized Access']));
    }
    header('Location: ../auth/login.php');
    exit;
}

$action = $is_cli ? ($argv[1] ?? 'process_sms_queue') : ($_POST['action'] ?? '');


// 2. GLOBAL CSRF VALIDATION
if (!$is_cli && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        // Log CSRF failure if needed, but sms_log is removed
        header('Content-Type: application/json');
        http_response_code(403);
        die(json_encode(['success' => false, 'message' => 'CSRF validation failed']));
    }
}

// 3. Fetch Institution Context (Robust)
try {
    if ($is_cli) {
        $institution_id = 1; // Hardcoded for CLI testing
        
    } else {
        $institution = requireInstitutionApproval($conn, 'index.php');
        $institution_id = (int)$institution['id'];
        
    }
} catch (Exception $e) {
    if ($is_cli) {
        $institution_id = 1;
    } else {
        
        header('Content-Type: application/json');
        http_response_code(403);
        die(json_encode(['success' => false, 'message' => 'Institution check failed']));
    }
}

if (!$is_cli && !checkPermission('sms_monitoring') && !checkPermission('attendance')) {
    if ($is_ajax) {
        sendJsonResponse(['success' => false, 'message' => 'Forbidden'], 403);
    }
    http_response_code(403);
    die('Forbidden');
}

// 4. FETCH INSTITUTION SETTINGS
$stmt_s = $conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
$stmt_s->bind_param("i", $institution_id);
$stmt_s->execute();
$settings = $stmt_s->get_result()->fetch_assoc();

if (!$settings) {
    
    header('Content-Type: application/json');
    die(json_encode(['success' => false, 'message' => 'SMS Settings not found']));
}

// 5. ACTION HANDLER: PROCESS QUEUE
if ($action === 'process_sms_queue') {
    set_time_limit(120); // Allow time for API calls
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json');
    
    $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 15;
    if ($limit > 100) $limit = 100;
    if ($limit < 1) $limit = 1;

    $source_filter = $_POST['source'] ?? '';
    
    // Fetch pending messages (Central Queue) with optional source filtering
    $sql = "SELECT * FROM sms_queue WHERE institution_id = ? AND status = 'pending'";
    if (!empty($source_filter)) {
        $sql .= " AND source = ?";
        $stmt = $conn->prepare($sql . " ORDER BY created_at ASC LIMIT ?");
        $stmt->bind_param("isi", $institution_id, $source_filter, $limit);
    } else {
        $stmt = $conn->prepare($sql . " ORDER BY created_at ASC LIMIT ?");
        $stmt->bind_param("ii", $institution_id, $limit);
    }
    
    $stmt->execute();
    $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (empty($messages)) {
        echo json_encode([
            'success' => true, 
            'processed' => 0, 
            'remaining' => 0,
            'counts' => [
                'sent' => 0,
                'pending' => 0,
                'failed' => 0
            ]
        ]);
        exit;
    }

    // Prepare Update Statements
    $stmt_update_sent = $conn->prepare("UPDATE sms_queue SET status = 'sent', processed_at = NOW(), attempts = attempts + 1 WHERE id = ?");
    $stmt_update_failed = $conn->prepare("UPDATE sms_queue SET status = 'failed', error_message = ?, attempts = attempts + 1 WHERE id = ?");
    
    // Performance: Log table check (Optional, but kept for compatibility with attendance reporting)
    // Removed redundant CREATE TABLE on every call - should be in migration
    
    $stmt_log = $conn->prepare("INSERT INTO global_attendance_sms_logs (institution_id, student_id, check_type, sent_at, phone_number, status) VALUES (?, ?, ?, NOW(), ?, 'sent')");

    $processed = 0;
    $failed = 0;

    foreach ($messages as $msg) {
        $result = ['status' => 'failed', 'error' => 'Unknown error'];
        $m_service = $settings['messaging_service'] ?? 'twilio';
        $isWhatsApp = ($msg['messaging_mode'] === 'whatsapp');

        // Execute API Call based on configured service
        try {
            if ($m_service === 'twilio') {
                // ISSUE: Twilio token is stored plain-text in settings to match dashboard UI
                $token = $settings['twilio_token'] ?? '';
                $result = sendTwilioSMS($settings['twilio_sid'], $token, $settings['twilio_phone'], $msg['phone_number'], $msg['message'], $isWhatsApp);
            } else if ($m_service === 'aisms') {
                $decrypted_secret = !empty($settings['aisms_secret']) ? SecurityHelper::decrypt($settings['aisms_secret']) : '';
                $config = [
                    'mode' => $settings['aisms_mode'] ?? 'devices', 
                    'device' => $settings['aisms_device'] ?? '', 
                    'sim' => 1, 
                    'account' => $settings['aisms_whatsapp_account'] ?? ''
                ];
                $result = sendAiSMS($decrypted_secret, $msg['phone_number'], $msg['message'], $msg['messaging_mode'], $config);
            } else if ($m_service === 'telerivet') {
                $decrypted_key = !empty($settings['telerivet_api_key']) ? SecurityHelper::decrypt($settings['telerivet_api_key']) : '';
                $result = sendTelerivetSMS($decrypted_key, $settings['telerivet_project_id'], $msg['phone_number'], $msg['message'], $settings['telerivet_phone_id']);
            } else if ($m_service === 'smsgate_cloud' || $m_service === 'smsgate_local') {
                $decrypted_pass = !empty($settings['smsgate_password']) ? SecurityHelper::decrypt($settings['smsgate_password']) : '';
                $url = ($m_service === 'smsgate_cloud') ? ($settings['smsgate_cloud_url'] ?? 'api.sms-gate.app:443') : (($settings['smsgate_local_ip'] ?? '') . ':' . ($settings['smsgate_local_port'] ?? '8080'));
                $result = sendSmsGateApp($url, $settings['smsgate_username'] ?? '', $decrypted_pass, $msg['phone_number'], $msg['message'], $settings['smsgate_device_id'] ?? '');
            }
        } catch (Exception $e) {
            $result = ['status' => 'failed', 'error' => $e->getMessage()];
        }

        if ($result['status'] === 'sent') {
            $processed++;
            $stmt_update_sent->bind_param("i", $msg['id']);
            $stmt_update_sent->execute();
            
            // Log for reporting
            $check_type = strpos($msg['message'], 'Attendance') !== false ? 'attendance' : 'notification';
            $sid = !empty($msg['student_id']) ? intval($msg['student_id']) : 0;
            $stmt_log->bind_param("iiss", $institution_id, $sid, $check_type, $msg['phone_number']);
            $stmt_log->execute();
        } else {
            $failed++;
            $err_msg = substr($result['error'] ?? 'API Error', 0, 250);
            $stmt_update_failed->bind_param("si", $err_msg, $msg['id']);
            $stmt_update_failed->execute();
        }
    }

    // Get remaining count
    $stmt_rem = $conn->prepare("SELECT COUNT(*) FROM sms_queue WHERE institution_id = ? AND status = 'pending'");
    $stmt_rem->bind_param("i", $institution_id);
    $stmt_rem->execute();
    $remaining = $stmt_rem->get_result()->fetch_row()[0];

    echo json_encode([
        'success' => true, 
        'processed' => $processed, 
        'failed' => $failed, 
        'batch_size' => count($messages),
        'remaining' => $remaining,
        'counts' => [
            'sent' => $processed, 
            'pending' => $remaining,
            'failed' => $failed
        ]
    ]);
    exit;
}


// 4. ACTION HANDLER: SYSTEM STATS (For SMS Monitoring Console)
if ($action === 'get_sms_stats') {
    header('Content-Type: application/json');
    $stmt = $conn->prepare("SELECT 
        SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
        FROM sms_queue WHERE institution_id = ?");
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    
    echo json_encode([
        'success' => true,
        'counts' => [
            'sent' => $row['sent'] ?? 0,
            'pending' => $row['pending'] ?? 0,
            'failed' => $row['failed'] ?? 0
        ]
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
