<?php
/**
 * SMS Monitoring Console
 */
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/SecurityHelper.php');
require_once('../connection/db_config.php');
require_once('../includes/sms_helper.php');
require_once('../includes/app_context.php');

// 0. Prevent Caching of sensitive monitoring data
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// SECURITY: Authorized staff with 'sms_monitoring' permission (Monitoring)
$csrf_token = generateCSRFToken(); // Seed token
if (!isset($_SESSION['user_id']) || !checkPermission('sms_monitoring')) {
  die("Access Denied: You do not have permission to monitor SMS logs.");
}

$institution = requireInstitutionApproval($conn, 'index.php');
$institution_id = (int)$institution['id'];

// 1. Data Minimization (Explicit Columns)
$stmt = $conn->prepare("SELECT 
    messaging_service, messaging_mode, aisms_mode, aisms_device, aisms_secret, aisms_whatsapp_account, 
    telerivet_api_key, telerivet_project_id, telerivet_phone_id, 
    smsgate_password, smsgate_cloud_url, smsgate_local_ip, smsgate_local_port, smsgate_username, smsgate_device_id,
    twilio_sid, twilio_token, twilio_phone,
    sms_batch_size, sms_batch_delay, auto_send_sms, enable_sms
FROM global_attendance_settings WHERE institution_id = ?");
$stmt->bind_param("i", $institution_id);
$stmt->execute();
$settings = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$settings) {
  die("ERROR: No SMS configuration found for this institution. Please configure settings first.");
}

// Pro SMS Addon Fallback
if ($settings && in_array($settings['messaging_service'], ['aisms', 'telerivet', 'smsgate_cloud', 'smsgate_local']) && empty($institution['has_pro_sms_addon'])) {
    $settings['messaging_service'] = 'twilio';
}

// Decrypt secrets into local variables (DO NOT overwrite $settings to prevent exposure)
$aisms_secret_raw = '';
if (!empty($settings['aisms_secret'])) {
  $aisms_secret_raw = SecurityHelper::decrypt($settings['aisms_secret']);
}

$telerivet_key_raw = '';
if (!empty($settings['telerivet_api_key'])) {
  $telerivet_key_raw = SecurityHelper::decrypt($settings['telerivet_api_key']);
}

// Handle Actions (Strictly POST-only for state changes)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  $is_ajax = isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest');
  
  // Validate CSRF
  if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
    $msg = "Security Error: Invalid or expired CSRF token. Please refresh the page.";
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $msg]);
        exit;
    }
    die('<div class="alert alert-danger">' . $msg . '</div>');
  }

  $act = $_POST['action'];
  
  if ($act === 'toggle_auto_send') {
    $current = (int)($settings['auto_send_sms'] ?? 0);
    $new = $current ? 0 : 1;
    $stmt = $conn->prepare("UPDATE global_attendance_settings SET auto_send_sms = ? WHERE institution_id = ?");
    $stmt->bind_param("ii", $new, $institution_id);
    $res = $stmt->execute();
    $stmt->close();
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => $res, 'message' => 'Auto-send is now ' . ($new ? 'ON' : 'OFF')]);
        exit;
    }
  } elseif ($act === 'requeue' && isset($_POST['id'])) {
    $rid = intval($_POST['id']);
    $stmt = $conn->prepare("UPDATE sms_queue SET status='pending', error_message=NULL WHERE id=? AND institution_id=?");
    $stmt->bind_param("ii", $rid, $institution_id);
    $stmt->execute();
    $stmt->close();
  } elseif ($act === 'requeue_all_failed') {
    $stmt = $conn->prepare("UPDATE sms_queue SET status='pending', error_message=NULL WHERE status='failed' AND institution_id=?");
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $stmt->close();
  } elseif ($act === 'clear_history') {
    $stmt = $conn->prepare("DELETE FROM sms_queue WHERE (status='sent' OR status='failed') AND institution_id=?");
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $stmt->close();
  } elseif ($act === 'remove_all_pending') {
    $stmt = $conn->prepare("DELETE FROM sms_queue WHERE status='pending' AND institution_id=?");
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $stmt->close();
  } elseif ($act === 'remove_selected') {
    $ids = $_POST['ids'] ?? [];
    if (!empty($ids) && is_array($ids)) {
      // ISSUE 3: Upper bound on bulk operations
      if (count($ids) > 500) {
        $error_msg = "Security Error: Max 500 IDs permitted per operation.";
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $error_msg]);
            exit;
        }
        die($error_msg);
      }
      
      // nosemgrep: php.lang.security.injection.tainted-sql-string -- $placeholders contains only '?' chars; IDs cast via intval on line 125
      $placeholders = implode(',', array_fill(0, count($ids), '?'));
      $types = str_repeat('i', count($ids)) . 'i';
      $params = array_values(array_map('intval', (array)$ids));
      $params[] = $institution_id;
      
      $stmt = $conn->prepare("DELETE FROM sms_queue WHERE id IN ($placeholders) AND institution_id=?"); // nosemgrep
      $stmt->bind_param($types, ...$params);
      $stmt->execute();
      $stmt->close();
    }
  }

  if ($is_ajax && $act !== 'run_live_test') {
      header('Content-Type: application/json');
      echo json_encode(['success' => true, 'message' => 'Action completed successfully']);
      exit;
  } else if (!$is_ajax) {
      // Non-AJAX redirect to refresh data and prevent re-submission (Issue 7)
      header("Location: sms_debug.php");
      exit;
  }
}

// Pagination
$per_page = 100;
$page = max(1, intval($_GET['page'] ?? 1));
$offset = ($page - 1) * $per_page;

// Total count for pagination (Prepared Statement)
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM sms_queue WHERE institution_id=?");
$stmt->bind_param("i", $institution_id);
$stmt->execute();
$total_count = $stmt->get_result()->fetch_assoc()['total'] ?? 0;
$stmt->close();

$total_pages = max(1, ceil($total_count / $per_page));

// Load queue (Prepared Statement with Student Info)
$stmt = $conn->prepare("SELECT q.id, q.source, q.phone_number, q.message, q.messaging_mode, q.status, q.error_message, q.created_at, q.processed_at, s.name as student_name, s.email as student_email 
    FROM sms_queue q 
    LEFT JOIN students s ON q.student_id = s.id 
    WHERE q.institution_id=? ORDER BY q.id DESC LIMIT ? OFFSET ?");
$stmt->bind_param("iii", $institution_id, $per_page, $offset);
$stmt->execute();
$qres = $stmt->get_result();
$queue = [];
while ($row = $qres->fetch_assoc()) $queue[] = $row;
$stmt->close();

// Live API test
$api_result = null;
$test_msg = null;
$test_error = null;
$test_phone = '';

if (isset($_POST['run_live_test'])) {
  if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
    die('<div class="alert alert-danger">Security Error: Invalid or expired CSRF token. Please refresh and try again.</div>');
  }

  $test_phone = trim($_POST['test_phone'] ?? '');

  if (empty($test_phone)) {
    $test_error = "Error: Please provide a Test Phone Number (Your Own) to run a Live API Test.";
  } else {
    $last_test = $_SESSION['last_sms_test_time'] ?? 0;
    if (time() - $last_test < 5) {
       $test_error = "Rate Limit: Please wait " . (5 - (time() - $last_test)) . " seconds before retrying.";
    } else {
      $_SESSION['last_sms_test_time'] = time();

    if (!empty($test_phone)) {
        if (!preg_match('/^\+?[\d\s\-]{7,15}$/', $test_phone)) {
            $test_error = "Error: Invalid phone number format. Please provide a valid number with 7-15 digits (digits, spaces, dashes and starting '+' are allowed).";
        } else {
            $digits_only = preg_replace('/\D/', '', $test_phone);
            if (strlen($digits_only) < 7 || strlen($digits_only) > 15) {
                $test_error = "Error: Invalid phone number. Please provide a number with 7-15 digits.";
            } else {
                $test_phone = preg_replace('/[\s\-]/', '', $test_phone);
            }
        }
    }

    if (!$test_error) {
      $stmt = $conn->prepare("SELECT id, phone_number, message, messaging_mode, status FROM sms_queue WHERE institution_id=? AND (status='pending' OR status='failed') LIMIT 1");
      $stmt->bind_param("i", $institution_id);
      $stmt->execute();
      $test = $stmt->get_result();
      if ($test->num_rows === 0) {
        $stmt->close();
        $stmt = $conn->prepare("SELECT id, phone_number, message, messaging_mode, status FROM sms_queue WHERE institution_id=? ORDER BY id DESC LIMIT 1");
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $test = $stmt->get_result();
      }
      $test_msg = $test->fetch_assoc();
      $stmt->close();

      if (!$test_msg) {
          $test_msg = [
              'id' => null, // Marks as virtual
              'phone_number' => $test_phone,
              'message' => 'Simulated Test: High-Performance SMS Gateway Verification — ScholarAims. ' . date('h:i A'),
              'messaging_mode' => 'sms',
              'status' => 'test'
          ];
      }

      if ($test_msg) {
        $m_service = $settings['messaging_service'] ?? 'twilio';
        $target_phone = !empty($test_phone) ? $test_phone : $test_msg['phone_number'];
        
        // SMS Gateway Logic
        if ($m_service === 'aisms') {
          $config = [
            'mode' => $settings['aisms_mode'] ?? 'devices',
            'device' => $settings['aisms_device'] ?? '',
            'sim' => 1,
            'account' => $settings['aisms_whatsapp_account'] ?? ''
          ];
          $api_result = sendAiSMS($aisms_secret_raw, $target_phone, $test_msg['message'], $test_msg['messaging_mode'], $config);
        } elseif ($m_service === 'telerivet') {
          $api_result = sendTelerivetSMS(
            $telerivet_key_raw, 
            $settings['telerivet_project_id'], 
            $target_phone, 
            $test_msg['message'], 
            $settings['telerivet_phone_id']
          );
        } elseif ($m_service === 'smsgate_cloud' || $m_service === 'smsgate_local') {
          $smsgate_password_raw = !empty($settings['smsgate_password']) ? SecurityHelper::decrypt($settings['smsgate_password']) : '';
          $url = ($m_service === 'smsgate_cloud') ? 
              ($settings['smsgate_cloud_url'] ?? 'api.sms-gate.app:443') : 
              (($settings['smsgate_local_ip'] ?? '') . ':' . ($settings['smsgate_local_port'] ?? '8080'));
          
          $api_result = sendSmsGateApp(
              $url,
              $settings['smsgate_username'] ?? '',
              $smsgate_password_raw,
              $target_phone,
              $test_msg['message'],
              $settings['smsgate_device_id'] ?? ''
          );
        } else {
          $api_result = sendTwilioSMS($settings['twilio_sid'], $settings['twilio_token'], $settings['twilio_phone'], $target_phone, $test_msg['message']);
        }

        // DB Updates (Only for non-virtual messages)
        if ($test_msg && !empty($test_msg['id'])) {
            if (($api_result['status'] ?? 'failed') === 'sent') {
                $stmt = $conn->prepare("UPDATE sms_queue SET status='sent', error_message=NULL, processed_at=NOW() WHERE id=?");
                $stmt->bind_param("i", $test_msg['id']);
                $stmt->execute();
                $stmt->close();
            } elseif (($api_result['status'] ?? 'failed') === 'failed') {
                $err = $api_result['error'] ?? 'API Failure during live test';
                $stmt = $conn->prepare("UPDATE sms_queue SET status='failed', error_message=? WHERE id=?");
                $stmt->bind_param("si", $err, $test_msg['id']);
                $stmt->execute();
                $stmt->close();
            }
        }
      }
    }
  }
}
}

// Count statuses from DB (Prepared Statement)
$counts = ['pending' => 0, 'sent' => 0, 'failed' => 0];
$stmt = $conn->prepare("SELECT status, COUNT(*) as c FROM sms_queue WHERE institution_id=? GROUP BY status");
$stmt->bind_param("i", $institution_id);
$stmt->execute();
$cnt_res = $stmt->get_result();
while ($cr = $cnt_res->fetch_assoc()) {
  if (isset($counts[$cr['status']])) $counts[$cr['status']] = (int)$cr['c'];
}
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SMS Monitoring Console — ScholarAims</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    *,
    *::before,
    *::after {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    :root {
      --bg: #f4f6f9;
      --surface: #ffffff;
      --border: #e2e8f0;
      --text: #1e293b;
      --muted: #64748b;
      --green: #16a34a;
      --red: #dc2626;
      --amber: #d97706;
      --blue: #2563eb;
      --radius: 12px;
      --shadow-sm: 0 1px 2px rgba(0, 0, 0, 0.05);
      --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1); /* Layered shadow (Issue 6) */
      --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -4px rgba(0, 0, 0, 0.1);
    }

    body {
      font-family: 'Inter', sans-serif;
      background: var(--bg);
      color: var(--text);
      font-size: 14px;
      line-height: 1.6;
      min-height: 100vh;
      padding: 24px 16px 60px;
    }
    
    @media (max-width: 480px) {
      body { padding: 16px 12px 60px; }
    }

    .page-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 28px;
      flex-wrap: wrap;
      gap: 20px;
    }

    .page-title {
      font-size: 1.35rem;
      font-weight: 700;
      color: var(--text);
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .page-title span.badge {
      font-size: 0.65rem;
      font-weight: 600;
      background: #fef3c7;
      color: #92400e;
      border: 1px solid #fde68a;
      padding: 2px 8px;
      border-radius: 20px;
      letter-spacing: 0.5px;
      text-transform: uppercase;
    }

    .page-sub {
      font-size: 0.8rem;
      color: var(--muted);
      margin-top: 2px;
    }

    .btn {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 9px 20px;
      border-radius: var(--radius);
      font-size: 0.8rem;
      font-weight: 600;
      cursor: pointer;
      border: none;
      text-decoration: none;
      letter-spacing: 0.3px;
      white-space: nowrap;
      transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .btn:hover {
      transform: translateY(-1px);
      filter: brightness(1.1);
      box-shadow: var(--shadow-sm);
    }

    .btn:active {
      transform: translateY(0);
    }

    .btn-primary {
      background: var(--blue);
      color: #fff;
    }

    .btn-danger {
      background: var(--red);
      color: #fff;
    }

    .btn-warning {
      background: var(--amber);
      color: #fff;
    }

    .btn-light {
      background: var(--surface);
      color: var(--text);
      border: 1px solid var(--border);
    }

    .btn-icon {
      padding: 5px 10px;
      border-radius: 6px;
      font-size: 0.75rem;
      margin: 2px 0;
    }

    /* Stats row */
    .stat-row {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 14px;
      margin-bottom: 24px;
    }

    @media (max-width: 768px) {
      .stat-row { grid-template-columns: repeat(2, 1fr); }
      .stat-card:last-child { grid-column: span 2; }
    }

    @media (max-width: 480px) {
      .stat-row { grid-template-columns: 1fr; }
      .stat-card:last-child { grid-column: span 1; }
      .test-input-group { width: 100% !important; flex-direction: column !important; align-items: stretch !important; padding: 8px 12px !important; gap: 4px; }
      .test-input-group input { border-bottom: 1px solid var(--border) !important; padding: 6px 0 !important; width: 100% !important; border-radius: 0; }
      .test-input-group .btn { width: 100%; justify-content: center; }
      .test-input-group span { font-size: 0.6rem; }
      .page-header { flex-direction: column; align-items: stretch; gap: 12px; }
      .page-header > div:last-child { width: 100%; flex-direction: column; gap: 8px; }
      .page-header .btn-light { width: 100%; justify-content: center; }
    }

    .stat-card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 14px 16px;
      box-shadow: var(--shadow);
    }
    
    @media (max-width: 480px) {
      .stat-card { padding: 10px 12px; }
      .stat-card .stat-value { font-size: 1.4rem; }
    }

    .stat-card .stat-label {
      font-size: 0.7rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.8px;
      color: var(--muted);
      margin-bottom: 6px;
    }

    .stat-card .stat-value {
      font-size: 1.9rem;
      font-weight: 700;
      line-height: 1;
    }

    .stat-card.green .stat-value {
      color: var(--green);
    }

    .stat-card.red .stat-value {
      color: var(--red);
    }

    .stat-card.amber .stat-value {
      color: var(--amber);
    }

    /* Panels */
    .panel {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      margin-bottom: 20px;
      overflow: hidden;
    }

    .panel-header {
      padding: 14px 20px;
      border-bottom: 1px solid var(--border);
      display: flex;
      align-items: center;
      justify-content: space-between;
      background: #f8fafc;
      flex-wrap: wrap;
      gap: 12px;
    }

    .panel-title {
      font-size: 0.82rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.8px;
      color: var(--muted);
    }

    .panel-body {
      padding: 20px;
    }
    
    @media (max-width: 768px) {
      .panel-header { flex-direction: column; align-items: stretch; }
      .panel-header > div:last-child { display: grid !important; grid-template-columns: repeat(2, 1fr); gap: 6px !important; }
      .panel-header .btn { width: 100%; justify-content: center; font-size: 0.68rem; padding: 6px 12px; height: auto; text-align: center; }
    }
    
    @media (max-width: 480px) {
      .panel-header > div:last-child { grid-template-columns: 1fr; }
    }

    /* Settings grid */
    .settings-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 12px;
    }

    @media (max-width: 576px) {
       .settings-grid { grid-template-columns: 1fr; }
    }

    .setting-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 10px 14px;
      background: #f8fafc;
      border: 1px solid var(--border);
      border-radius: 8px;
    }

    .setting-key {
      font-size: 0.75rem;
      font-weight: 600;
      color: var(--muted);
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .setting-val {
      font-size: 0.8rem;
      font-weight: 600;
      color: var(--text);
      font-family: 'Courier New', monospace;
    }

    /* Status pill */
    .pill {
      display: inline-block;
      padding: 2px 10px;
      border-radius: 20px;
      font-size: 0.68rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .pill-sent {
      background: #dcfce7;
      color: #15803d;
    }

    .pill-failed {
      background: #fee2e2;
      color: #b91c1c;
    }

    .pill-pending {
      background: #fef3c7;
      color: #b45309;
    }

    /* Table */
    table {
      width: 100%;
      border-collapse: collapse;
      min-width: 800px;
    }
    
    .table-responsive {
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
    }

    thead th {
      text-align: left;
      font-size: 0.7rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.8px;
      color: var(--muted);
      padding: 10px 14px;
      border-bottom: 1px solid var(--border);
      background: #f8fafc;
    }

    tbody td {
      padding: 11px 14px;
      border-bottom: 1px solid var(--border);
      font-size: 0.8rem;
      color: var(--text);
      vertical-align: middle;
    }

    tbody tr:last-child td {
      border-bottom: none;
    }

    .phone-cell {
      font-family: 'Courier New', monospace;
      font-weight: 600;
    }

    .error-cell {
      color: var(--red);
      font-size: 0.75rem;
      max-width: 260px;
    }

    .msg-preview {
      color: var(--muted);
      font-size: 0.75rem;
      max-width: 200px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    /* API Result */
    .result-box {
      border-radius: 8px;
      padding: 18px 20px;
      font-family: 'Courier New', monospace;
      font-size: 0.8rem;
      line-height: 1.7;
      border: 1px solid var(--border);
      white-space: pre-wrap;
      word-break: break-all;
    }

    .result-success {
      background: #f0fdf4;
      border-color: #bbf7d0;
      color: #14532d;
    }

    .result-fail {
      background: #fff1f2;
      border-color: #fecdd3;
      color: #881337;
    }

    .info-chip {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      color: var(--blue);
      border-radius: 6px;
      padding: 6px 12px;
      font-size: 0.75rem;
      font-weight: 600;
    }



    .empty-state {
      text-align: center;
      padding: 36px 20px;
      color: var(--muted);
    }

    .empty-state .icon {
      font-size: 2rem;
      margin-bottom: 10px;
    }

    .empty-state p {
      font-size: 0.82rem;
    }
  </style>
</head>

<body>

  <div class="page-header">
    <div>
      <div class="page-title">
        <i class="fas fa-satellite-dish me-2" style="color: var(--blue);"></i> SMS Monitoring Console
      </div>
      <div class="page-sub"><?= date('d M Y, h:i A') ?> <span style="opacity:0.8;">(Server Time)</span></div>
    </div>
    <div style="display:flex;gap:10px;align-items:center;">
      <div class="test-input-group" style="display:flex; background:#fff; border:1px solid var(--border); border-radius:var(--radius); padding:2px; padding-left:12px; align-items:center;">
        <span style="font-size:0.7rem; color:var(--muted); font-weight:600; text-transform:uppercase;">Test Phone:</span>
        <input type="text" id="test_phone" placeholder="Default" style="border:none; outline:none; padding:8px; font-size:0.8rem; width:130px; font-family:monospace;">
        <button id="btnRunLiveTest" class="btn btn-primary" style="border-radius:8px;">▶ Run Live API Test</button>
      </div>
      <a href="javascript:void(0)" id="btnRefreshSmsDebug" class="btn btn-light">↺
        Refresh</a>
    </div>
  </div>

  <!-- Stats Row -->
  <div class="stat-row">
    <div class="stat-card green">
      <div class="stat-label"><i class="fas fa-paper-plane"></i> Sent</div>
      <div class="stat-value"><?= (int)$counts['sent'] ?></div>
    </div>
    <div class="stat-card amber">
      <div class="stat-label"><i class="fas fa-clock"></i> Pending</div>
      <div class="stat-value"><?= (int)$counts['pending'] ?></div>
    </div>
    <div class="stat-card red">
      <div class="stat-label"><i class="fas fa-exclamation-triangle"></i> Failed</div>
      <div class="stat-value"><?= (int)$counts['failed'] ?></div>
    </div>
  </div>

  <!-- Queue Table -->
  <div class="panel">
    <div class="panel-header">
      <div class="panel-title"><i class="fas fa-inbox me-2" style="color: var(--blue);"></i> SMS Queue (<?= htmlspecialchars(number_format($total_count)) ?> total — Page <?= (int)$page ?>/<?= (int)$total_pages // nosemgrep ?>)</div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="javascript:void(0)" id="btnDeleteSelected"
          class="btn btn-danger btn-icon" style="display:none;background:#be123c;"><i class="fas fa-check-double"></i>
          Delete Selected (<span id="selectedCount">0</span>)</a>
        
        <button id="btnToggleAutoSend" class="btn <?= $settings['auto_send_sms'] ? 'btn-success' : 'btn-outline-secondary' ?> btn-icon">
          <i class="fas <?= $settings['auto_send_sms'] ? 'fa-toggle-on' : 'fa-toggle-off' ?>"></i> Auto-Send: <?= $settings['auto_send_sms'] ? 'ON' : 'OFF' ?>
        </button>

        <a href="javascript:void(0)" id="btnProcessPending" class="btn btn-primary btn-icon"><i class="fas fa-play"></i> Process Pending</a>
        
        <a href="javascript:void(0)" id="btnRequeueFailed"
          class="btn btn-warning btn-icon"><i class="fas fa-sync"></i> Re-queue Failed</a>

        <!-- Action Dropdown for cleaner UI (Issue 1 - Hick's Law) -->
        <div style="position:relative; display:inline-block;" id="moreActionsContainer">
            <button id="btnMoreActions" class="btn btn-light btn-icon" style="background:#f1f5f9;">More <i class="fas fa-chevron-down" style="font-size:0.6rem;"></i></button>
            <div id="moreActionsMenu" style="display:none; position:absolute; right:0; top:calc(100% + 5px); background:#fff; border:1px solid var(--border); border-radius:8px; box-shadow:var(--shadow-lg); z-index:100; min-width:180px; overflow:hidden;">
                <a href="javascript:void(0)" id="btnPurgePending"
                   style="display:block; padding:10px 14px; text-decoration:none; color:var(--red); font-size:0.75rem; font-weight:600; border-bottom:1px solid #f1f5f9;">
                   <i class="fas fa-times-circle"></i> Purge Pending
                </a>
                <a href="javascript:void(0)" id="btnClearHistory"
                   style="display:block; padding:10px 14px; text-decoration:none; color:var(--muted); font-size:0.75rem; font-weight:600;">
                   <i class="fas fa-trash"></i> Clear History
                </a>
            </div>
        </div>
      </div>

      <style>
        #moreActionsMenu.show { display: block !important; }
        #moreActionsMenu a:hover { background: #f8fafc; }
      </style>
      <script>
        // Close dropdown when clicking outside (scoped — does not overwrite window.onclick)
        document.addEventListener('click', function smsDebugDropdownClose(event) {
            if (!event.target.closest('#moreActionsContainer')) {
                var menu = document.getElementById('moreActionsMenu');
                if (menu) menu.classList.remove('show');
            }
        });
      </script>
    </div>

    <?php if (empty($queue)): ?>
      <div class="empty-state">
        <div class="icon" style="font-size: 2.8rem; color: #94a3b8; margin-bottom: 12px;"><i class="fas fa-inbox"></i></div>
        <p>No messages in queue. Scan a student to generate one.</p>
      </div>
    <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th style="width:40px;"><input type="checkbox" id="selectAllCols"></th>
            <th style="cursor: pointer;" class="js-sortable-th" data-col-index="1">ID <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
            <th style="cursor: pointer;" class="js-sortable-th" data-col-index="2">Recipient <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
            <th style="cursor: pointer;" class="js-sortable-th" data-col-index="3">Status <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
            <th style="cursor: pointer;" class="js-sortable-th" data-col-index="4">Source <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
            <th style="cursor: pointer;" class="js-sortable-th" data-col-index="5">Mode <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
            <th style="cursor: pointer;" class="js-sortable-th" data-col-index="6">Contact <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
            <th style="cursor: pointer;" class="js-sortable-th" data-col-index="7">Message Preview <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
            <th style="cursor: pointer;" class="js-sortable-th" data-col-index="8">Error / Action <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
            <th style="cursor: pointer;" class="js-sortable-th" data-col-index="9">Time <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($queue as $row): 
            $safe_id = (int)$row['id'];
            // ISSUE 12: Whitelist CSS classes
            $raw_st = $row['status'] ?? 'pending';
            $safe_status = in_array($raw_st, ['pending','sent','failed']) ? $raw_st : 'pending';
            // nosemgrep: php.lang.security.taint-unsafe-echo-tag -- $safe_id is (int); $safe_status is allowlist-validated; all other values use htmlspecialchars()
          ?>
            <tr class="sms-row" data-id="<?= $safe_id ?>">
              <td><input type="checkbox" class="sms-checkbox" value="<?= $safe_id ?>">
              </td>
              <td style="font-weight:700;color:var(--muted);">#<?= $safe_id ?></td>
              <td class="recipient-cell">
                <div style="font-weight:600; font-size:0.82rem; color:#1e293b;"><?= !empty($row['student_name']) ? htmlspecialchars($row['student_name']) : '<span style="opacity:0.6;">System Notification</span>' ?></div>
                <div style="font-size:0.65rem; color:var(--muted);"><?= !empty($row['student_email']) ? htmlspecialchars($row['student_email']) : '' ?></div>
              </td>
              <td><span class="pill pill-<?= $safe_status ?>"><?= $safe_status ?></span></td>
              <td style="text-transform:uppercase;font-size:0.72rem;font-weight:700;">
                <?php 
                    $src = $row['source'] ?? 'general';
                    $src_color = ($src === 'attendance') ? 'color:#2563eb; background:#eff6ff; border:1px solid #dbeafe;' : (($src === 'finance') ? 'color:#059669; background:#ecfdf5; border:1px solid #d1fae5;' : 'color:var(--muted); background:#f8fafc; border:1px solid var(--border);');
                    echo "<span style='padding:2px 6px; border-radius:4px; font-size:0.65rem; $src_color'>".htmlspecialchars(strtoupper($src))."</span>";
                ?>
              </td>
              <td style="text-transform:uppercase;font-size:0.72rem;font-weight:600;">
                <?= htmlspecialchars($row['messaging_mode']) ?></td>
              <td class="phone-cell"><?= (!empty($row['phone_number']) && $row['phone_number'] !== 'N/A') ? htmlspecialchars($row['phone_number']) : '<span style="opacity:0.4;">—</span>' ?></td>
              <td class="msg-preview" title="<?= htmlspecialchars($row['message']) ?>" style="cursor: help;"><?= htmlspecialchars($row['message']) ?></td>
              <td class="error-cell">
                <?php if ($row['status'] === 'sent'): ?>
                  <span style="color:var(--green); font-weight:600;"><i class="fas fa-check-circle"></i> Success</span>
                <?php elseif ($row['status'] === 'failed'): ?>
                  <div style="display:flex; flex-direction:column; gap:6px;">
                    <span
                      title="<?= htmlspecialchars($row['error_message']) ?>"><?= $row['error_message'] ? htmlspecialchars(substr($row['error_message'], 0, 40)) . (strlen($row['error_message']) > 40 ? '...' : '') : 'Unknown Error' ?></span>
                    <a href="javascript:void(0)"
                      class="btn btn-primary btn-icon js-requeue-single" data-id="<?= $safe_id ?>"
                      style="width:fit-content; padding:2px 8px; font-size:0.65rem;"><i
                        class="fas fa-redo"></i> Re-queue</a>
                  </div>
                <?php else: ?>
                  <span style="color:var(--muted);">— Waiting —</span>
                <?php endif; ?>
              </td>
              <td style="color:var(--muted);font-size:0.75rem;">
                <?php
                $displayTime = (!empty($row['processed_at']) && $row['status'] === 'sent') ? $row['processed_at'] : $row['created_at'];
                echo htmlspecialchars(date('h:i A', strtotime($displayTime)));
                ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <?php if ($total_pages > 1): ?>
    <!-- nosemgrep: php.lang.security.taint-unsafe-echo-tag -- $page/$total_pages are (int)-cast; number_format returns safe formatted string -->
    <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 20px;border-top:1px solid var(--border);background:#f8fafc;flex-wrap:wrap;gap:10px;">
      <div style="font-size:0.78rem;color:var(--muted);font-weight:600;">
        Showing <?= htmlspecialchars(number_format(($page - 1) * $per_page + 1)) ?>–<?= htmlspecialchars(number_format(min($page * $per_page, $total_count))) ?> of <?= htmlspecialchars(number_format($total_count)) ?> messages
      </div>
      <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
        <?php if ($page > 1): ?>
          <a href="javascript:void(0)" class="btn btn-light btn-icon js-page-link" data-page-url="sms_debug.php?page=<?= (int)$page - 1 ?>">‹ Prev</a>
        <?php endif; ?>

        <?php
          $start_pg = max(1, $page - 2);
          $end_pg = min($total_pages, $page + 2);
          if ($start_pg > 1) echo '<span style="color:var(--muted);padding:0 4px;">...</span>';
          for ($i = $start_pg; $i <= $end_pg; $i++):
            $active = ($i === $page) ? 'background:var(--blue);color:#fff;' : '';
        ?>
          <a href="javascript:void(0)" class="btn btn-light btn-icon js-page-link" data-page-url="sms_debug.php?page=<?= (int)$i ?>"
            style="min-width:34px;<?= htmlspecialchars($active, ENT_QUOTES, 'UTF-8') ?>"><?= (int)$i ?></a>
        <?php endfor;
          if ($end_pg < $total_pages) echo '<span style="color:var(--muted);padding:0 4px;">...</span>';
        ?>

        <?php if ($page < $total_pages): ?>
          <a href="javascript:void(0)" class="btn btn-light btn-icon js-page-link" data-page-url="sms_debug.php?page=<?= (int)$page + 1 ?>">Next ›</a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>


  <!-- Live API Test Result -->
  <?php if (isset($_POST['run_live_test'])): ?>
    <div class="panel" id="test-results">
      <div class="panel-header">
        <div class="panel-title"><i class="fas fa-flask me-2" style="color: var(--blue);"></i> Live API Test Result <?= !empty($test_phone) ? '<span style="color:var(--blue);">(Custom Number: ' . htmlspecialchars($test_phone) . ')</span>' : '' ?></div>
      </div>
      <div class="panel-body">
        <?php if ($test_error): ?>
          <div class="result-box result-fail" style="margin-bottom:0;">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($test_error) ?>
          </div>
        <?php elseif (!$test_msg): ?>
          <div class="empty-state">
            <div class="icon" style="font-size: 2.8rem; color: #ef4444; margin-bottom: 12px;"><i class="fas fa-exclamation-circle"></i></div>
            <p>No messages found in queue to test with.</p>
          </div>
        <?php else: ?>
          <div class="settings-grid" style="margin-bottom:16px;">
            <div class="setting-row">
              <span class="setting-key">Target Phone</span>
              <span class="setting-val"><?= htmlspecialchars(!empty($test_phone) ? $test_phone : $test_msg['phone_number']) ?></span>
            </div>
            <div class="setting-row">
              <span class="setting-key">Result Status</span>
              <?php
              $st = ($api_result['status'] ?? 'failed') === 'sent' ? 'sent' : 'failed';
              $safe_st = htmlspecialchars($st);
              echo '<span class="pill pill-' . $safe_st . '">' . $safe_st . '</span>';
              ?>
            </div>
          </div>
          <div style="margin-bottom:10px;font-size:0.78rem;color:var(--muted);font-weight:600;">Message Content:</div>
          <div
            style="background:#f8fafc;border:1px solid var(--border);border-radius:8px;padding:12px 14px;font-size:0.8rem;margin-bottom:16px;">
            <?= htmlspecialchars($test_msg['message']) ?>
          </div>
          <div class="result-box <?= ($api_result['status'] ?? 'failed') === 'sent' ? 'result-success' : 'result-fail' ?>">
            <?php 
                // ISSUE 13: selective redaction for output
                $sanitized_result = $api_result;
                $secrets = ['secret', 'token', 'pass', 'api_key', 'project_id'];
                array_walk_recursive($sanitized_result, function(&$val, $key) use ($secrets) {
                    if (in_array(strtolower($key), $secrets)) $val = '********';
                });
                echo htmlspecialchars(print_r($sanitized_result, true)); 
            ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <script>
    // ISSUE 5 & 6: Variable Scope Consolidation
    var autoSendActive = <?= (int)($settings['auto_send_sms'] ?? 0) ?>;
    if (typeof window.isSMSProcessing === 'undefined') { window.isSMSProcessing = false; }
    var CSRF_TOKEN = window.currentCsrfToken || $('meta[name="csrf-token"]').attr('content') || <?= json_encode($csrf_token) ?>;

    (function () {
      // Initialize autoSend from PHP settings
      // Removed const to allow reassignment in manual mode
      
      // Auto-check for pending messages if auto-send is on
      const pendingCountEl = document.querySelector('.stat-card.amber .stat-value');
      const pendingCount = parseInt(pendingCountEl ? pendingCountEl.innerText : '0');

      if (autoSendActive && pendingCount > 0) {
        startAutoProcessing();
      }

      // Start a loop for background checking
      if (autoSendActive) {
        setInterval(checkAndProcess, 15000);
      } else {
        // Even if autoSend is off, check every 30s while this page is open to help process
        setInterval(checkAndProcess, 30000);
      }

      const results = document.getElementById('test-results');
      if (results) {
        results.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (typeof showToast === 'function') {
          showToast("Live API test completed!", "info");
        }
      }
    })();

    // Helper for POST actions
    function sendAction(action, id = null) {
      const fd = new FormData();
      fd.append('action', action);
      fd.append('csrf_token', window.currentCsrfToken || CSRF_TOKEN);
      if (id) fd.append('id', id);
      fd.append('ajax', '1');

      $('#module-content').css('opacity', '0.6');
      $.ajax({
          url: 'sms_debug.php',
          type: 'POST',
          data: fd,
          processData: false,
          contentType: false,
          success: function(response) {
              $('#module-content').css('opacity', '1');
              
              // Handle JSON response
              if (typeof response === 'object' || (typeof response === 'string' && response.trim().startsWith('{'))) {
                  let data;
                  try {
                      data = typeof response === 'object' ? response : JSON.parse(response);
                  } catch (e) {
                      if (typeof showToast === 'function') showToast("Error parsing server response", "error");
                      return;
                  }
                  
                  if (data.success) {
                      if (typeof showToast === 'function') showToast(data.message || "Action completed", "success");
                      
                      // Update global worker state if toggling
                      if (action === 'toggle_auto_send') {
                          window.autoSendSmsEnabled = data.message.includes('ON');
                      }

                      // Refresh the module content to show changes
                      if (typeof loadModule === 'function') loadModule('sms_debug.php', null, false);
                      else window.location.reload();
                  } else {
                      if (typeof showToast === 'function') showToast(data.message || "Action failed", "error");
                  }
                  return;
              }

              // Strict fallback (Issue 4) - only handle redirects or log unexpected HTML
              if (typeof response === 'string' && (response.includes('id="sidebarnav"') || response.includes('navbar'))) {
                  window.location.reload();
              } else {
                  console.error("Unexpected server response:", response);
                  if (typeof showToast === 'function') showToast("Error: Received unexpected response from server", "error");
              }
          },
          error: function(xhr) {
              $('#module-content').css('opacity', '1');
              let errMsg = "Action failed";
              if (xhr.status === 403) errMsg = "Security Error (Invalid Token)";
              if (typeof showToast === 'function') showToast(errMsg, "error");
          }
      });
    }

    function runLiveTest(event) {
      const btn = event ? (event.currentTarget || event.target) : null;
      if (btn && btn.disabled) return;

      const phoneInput = document.getElementById('test_phone');
      const phone = phoneInput ? phoneInput.value : '';
      
      if (!phone) {
         if (typeof showToast === 'function') showToast("Please provide a test phone number", "warning");
         return;
      }

      const fd = new FormData();
      fd.append('run_live_test', '1');
      fd.append('action', 'run_live_test');
      fd.append('test_phone', phone);
      fd.append('csrf_token', window.currentCsrfToken || CSRF_TOKEN);
      fd.append('ajax', '1');

      let originalTxt = '▶ Run Live API Test';
      if (btn) {
          btn.disabled = true;
          originalTxt = btn.innerHTML;
          btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Running...';
      }

      $('#module-content').css('opacity', '0.6');
      
      $.ajax({
          url: 'sms_debug.php',
          type: 'POST',
          data: fd,
          processData: false,
          contentType: false,
          success: function(response) {
              $('#module-content').html(response);
              $('#module-content').css('opacity', '1');
              
              // Smooth scroll to results
              setTimeout(() => {
                const results = document.getElementById('test-results');
                if (results) results.scrollIntoView({ behavior: 'smooth', block: 'start' });
              }, 100);

              if (typeof showToast === 'function') showToast("Live test completed", "info");
              // Note: Button is re-rendered with the HTML response, so no need to re-enable it on the old reference.
          },
          error: function() {
              $('#module-content').css('opacity', '1');
              if (btn) {
                  btn.disabled = false;
                  btn.innerHTML = originalTxt;
              }
              if (typeof showToast === 'function') showToast("API Test failed (Network Error)", "error");
          }
      });
    }

    function checkAndProcess() {
      if (window.isSMSProcessing || !autoSendActive) return;

      const pendingCountEl = document.querySelector('.stat-card.amber .stat-value');
      const pendingCount = parseInt(pendingCountEl ? pendingCountEl.innerText : '0');

      if (pendingCount > 0) {
        startAutoProcessing();
      }
    }

    function startAutoProcessing() {
      if (window.isSMSProcessing) return;
      window.isSMSProcessing = true;
      const pendingLabel = document.querySelector('.stat-card.amber .stat-label');
      if (pendingLabel) pendingLabel.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';

      processBatch();
    }

    function processBatch() {
      const fd = new FormData();
      fd.append('action', 'process_sms_queue');
      const configBatchSize = <?= (int)($settings['sms_batch_size'] ?? 10) ?>;
      const safeBatchSize = Math.min(100, Math.max(1, configBatchSize));
      fd.append('limit', safeBatchSize); 
      fd.append('csrf_token', window.currentCsrfToken || CSRF_TOKEN);

      fetch('sms_worker.php', {
        method: 'POST',
        body: fd
      })
        .then(res => res.text().then(text => ({ ok: res.ok, text, status: res.status })))
        .then(res => {
          if (!res.ok) {
             showToast("HTTP Error " + res.status + ": " + res.text.substring(0, 100), "danger");
             throw new Error("HTTP " + res.status);
          }
          try {
            return JSON.parse(res.text);
          } catch(e) {
            showToast("Invalid JSON response from worker", "danger");
            console.error("Raw response:", res.text);
            throw e;
          }
        })
        .then(data => {
          if (data.success) {
            const pendingCountEl = document.querySelector('.stat-card.amber .stat-value');
            const sentCountEl = document.querySelector('.stat-card.green .stat-value');

            if (pendingCountEl) pendingCountEl.innerText = data.remaining;
            if (sentCountEl && data.processed > 0) {
              sentCountEl.innerText = parseInt(sentCountEl.innerText) + data.processed;
            }

            if (data.remaining > 0) {
              // Increased delay to 2000ms (Max Stability for Carrier Networks)
              const configDelay = <?= (int)($settings['sms_batch_delay'] ?? 2000) ?>;
              const safeDelay = Math.max(100, configDelay);
              setTimeout(processBatch, safeDelay);
            } else {
              window.isSMSProcessing = false;
              const pendingLabel = document.querySelector('.stat-card.amber .stat-label');
              if (pendingLabel) pendingLabel.innerHTML = '<i class="fas fa-clock"></i> Pending';

              setTimeout(() => {
                if (typeof loadModule === 'function') loadModule('sms_debug.php', null, false);
                else window.location.reload();
              }, 1000);
            }
          } else {
            window.isSMSProcessing = false;
            const pendingLabel = document.querySelector('.stat-card.amber .stat-label');
            if (pendingLabel) pendingLabel.innerHTML = '<i class="fas fa-exclamation-circle text-danger"></i> Failed Process';
          }
        })
        .catch(() => {
          window.isSMSProcessing = false;
          const pendingLabel = document.querySelector('.stat-card.amber .stat-label');
          if (pendingLabel) pendingLabel.innerHTML = '<i class="fas fa-clock"></i> Pending (Network Error)';
        });
    }

    function triggerManualProcess() {
      if (window.isSMSProcessing) return;
      autoSendActive = true;
      startAutoProcessing();
    }

    function toggleSelectAll(master) {
      document.querySelectorAll('.sms-checkbox').forEach(cb => cb.checked = master.checked);
      updateSelectedCount();
    }

    function updateSelectedCount() {
      const checked = document.querySelectorAll('.sms-checkbox:checked').length;
      const btn = document.getElementById('btnDeleteSelected');
      const countTxt = document.getElementById('selectedCount');

      if (checked > 0) {
        btn.style.display = 'inline-flex';
        countTxt.innerText = checked;
      } else {
        btn.style.display = 'none';
      }
    }

    function deleteSelectedSMS() {
      const checked = Array.from(document.querySelectorAll('.sms-checkbox:checked')).map(cb => cb.value);
      if (checked.length === 0) return;

      smartConfirm('Delete Selected', `Are you sure you want to delete ${checked.length} selected messages?`, function () {
        const fd = new FormData();
        fd.append('action', 'remove_selected');
        checked.forEach(id => fd.append('ids[]', id));
        fd.append('csrf_token', window.currentCsrfToken || CSRF_TOKEN);

        fetch('sms_debug.php', {
          method: 'POST',
          body: fd
        }).then(res => {
          if (!res.ok) throw new Error("Server error " + res.status);
          if (typeof loadModule === 'function') loadModule('sms_debug.php', null, false);
        }).catch(err => {
           if (typeof showToast === 'function') showToast("Delete failed: " + err.message, "danger");
        });
      });
    }

    window.sortTable = function(n, headerEl) {
        var table = headerEl.closest('table');
        var tbody = table.querySelector('tbody');
        
        var dir = headerEl.getAttribute('data-sort-dir') === 'asc' ? 'desc' : 'asc';
        headerEl.setAttribute('data-sort-dir', dir);
        
        var icons = table.querySelectorAll('th .sort-icon');
        icons.forEach(ico => {
            ico.className = 'fas fa-sort sort-icon ms-1';
            ico.style.color = '#cbd5e1';
        });
        
        var activeIcon = headerEl.querySelector('.sort-icon');
        var rows = Array.from(table.rows).slice(1);
        
        var sortableRows = [];
        var nonSortableRows = [];
        
        rows.forEach(r => {
            if(r.classList.contains('sms-row')) {
                sortableRows.push(r);
            } else {
                nonSortableRows.push(r);
            }
        });

        sortableRows.sort(function(a, b) {
            var x = a.getElementsByTagName("TD")[n];
            var y = b.getElementsByTagName("TD")[n];
            if(!x || !y) return 0;
            
            var xContent = x.innerText.toLowerCase().replace(/[^a-z0-9.]/gi, '');
            var yContent = y.innerText.toLowerCase().replace(/[^a-z0-9.]/gi, '');
            
            if (!isNaN(parseFloat(xContent)) && !isNaN(parseFloat(yContent))) {
                xContent = parseFloat(xContent);
                yContent = parseFloat(yContent);
            }

            if (xContent < yContent) return dir === 'asc' ? -1 : 1;
            if (xContent > yContent) return dir === 'asc' ? 1 : -1;
            return 0;
        });

        sortableRows.forEach(r => tbody.appendChild(r));
        nonSortableRows.forEach(r => tbody.appendChild(r));
        
        if(activeIcon) {
            activeIcon.className = dir === 'asc' ? 'fas fa-sort-up sort-icon ms-1 text-primary' : 'fas fa-sort-down sort-icon ms-1 text-primary';
        }
    };

    // CSP Event Listener Bindings for sms_debug.php
    document.getElementById('btnRunLiveTest')?.addEventListener('click', function(e) {
        if (typeof runLiveTest === 'function') runLiveTest(e);
    });
    document.getElementById('btnRefreshSmsDebug')?.addEventListener('click', function() {
        if (typeof loadModule === 'function') loadModule('sms_debug.php', null, false);
        else window.location.reload();
    });
    document.getElementById('btnDeleteSelected')?.addEventListener('click', function() {
        if (typeof deleteSelectedSMS === 'function') deleteSelectedSMS();
    });
    document.getElementById('btnToggleAutoSend')?.addEventListener('click', function() {
        if (typeof sendAction === 'function') sendAction('toggle_auto_send');
    });
    document.getElementById('btnProcessPending')?.addEventListener('click', function() {
        if (typeof triggerManualProcess === 'function') triggerManualProcess();
    });
    document.getElementById('btnRequeueFailed')?.addEventListener('click', function() {
        if (typeof smartConfirm === 'function') {
            smartConfirm('Re-queue All', 'Are you sure you want to re-queue all failed messages?', function() {
                if (typeof sendAction === 'function') sendAction('requeue_all_failed');
            });
        }
    });
    document.getElementById('btnMoreActions')?.addEventListener('click', function() {
        const menu = document.getElementById('moreActionsMenu');
        if (menu) menu.classList.toggle('show');
    });
    document.getElementById('btnPurgePending')?.addEventListener('click', function() {
        if (typeof smartConfirm === 'function') {
            smartConfirm('Remove All Pending', 'Are you sure?', function() {
                if (typeof sendAction === 'function') sendAction('remove_all_pending');
            });
        }
    });
    document.getElementById('btnClearHistory')?.addEventListener('click', function() {
        if (typeof smartConfirm === 'function') {
            smartConfirm('Clear History', 'Delete all logs?', function() {
                if (typeof sendAction === 'function') sendAction('clear_history');
            });
        }
    });
    document.getElementById('selectAllCols')?.addEventListener('click', function() {
        if (typeof toggleSelectAll === 'function') toggleSelectAll(this);
    });

    document.addEventListener('change', function(e) {
        if (e.target && e.target.classList.contains('sms-checkbox')) {
            if (typeof updateSelectedCount === 'function') updateSelectedCount();
        }
    });

    document.addEventListener('click', function(e) {
        const th = e.target.closest('.js-sortable-th');
        if (th) {
            const colIndex = parseInt(th.dataset.colIndex);
            if (typeof window.sortTable === 'function') window.sortTable(colIndex, th);
            return;
        }

        const requeueBtn = e.target.closest('.js-requeue-single');
        if (requeueBtn) {
            const id = requeueBtn.dataset.id;
            if (typeof sendAction === 'function') sendAction('requeue', id);
            return;
        }

        const pageLink = e.target.closest('.js-page-link');
        if (pageLink) {
            const pageUrl = pageLink.dataset.pageUrl;
            if (typeof loadModule === 'function') loadModule(pageUrl, null, false);
            else window.location.href = pageUrl;
            return;
        }
    });
  </script>
</body>
</html>
