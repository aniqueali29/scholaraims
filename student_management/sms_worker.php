<?php
/**
 * SMS Background Worker & Central Processor
 * Modular Controller Layer delegating to SmsService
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
require_once __DIR__ . '/../includes/SmsService.php';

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

// GLOBAL CSRF VALIDATION
if (!$is_cli && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        header('Content-Type: application/json');
        http_response_code(403);
        die(json_encode(['success' => false, 'message' => 'CSRF validation failed']));
    }
}

// Fetch Institution Context
try {
    if ($is_cli) {
        $institution_id = 1; // Default for CLI testing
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

// FETCH INSTITUTION SETTINGS VIA SERVICE
$settings = SmsService::getInstitutionSettings($conn, $institution_id);
if (!$settings) {
    header('Content-Type: application/json');
    die(json_encode(['success' => false, 'message' => 'SMS Settings not found']));
}

// ACTION HANDLER: PROCESS QUEUE
if ($action === 'process_sms_queue') {
    set_time_limit(120);
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json');

    $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 15;
    $source_filter = $_POST['source'] ?? '';

    $response = SmsService::processSmsQueue($conn, $institution_id, $settings, $limit, $source_filter);
    echo json_encode($response);
    exit;
}

// ACTION HANDLER: SYSTEM STATS
if ($action === 'get_sms_stats') {
    header('Content-Type: application/json');
    $response = SmsService::getQueueStats($conn, $institution_id);
    echo json_encode($response);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
