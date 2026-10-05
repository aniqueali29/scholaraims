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
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/SmsService.php';

// Authentication & Authorization Check
if (!$is_cli) {
    if ($is_ajax && ob_get_level()) {
        ob_clean();
    }
    requireLogin(
        $_SERVER['REQUEST_URI'] ?? null,
        $is_ajax,
        ['success' => false, 'message' => 'Unauthorized Access']
    );
}

$action = $_POST['action'] ?? '';
$cliInstitutionId = 0;
$cliLimit = 15;
if ($is_cli) {
    $action = 'process_sms_queue';
    foreach (array_slice($argv, 1) as $argument) {
        if (str_starts_with($argument, '--institution=')) {
            $cliInstitutionId = (int)substr($argument, strlen('--institution='));
        } elseif (str_starts_with($argument, '--limit=')) {
            $cliLimit = (int)substr($argument, strlen('--limit='));
        } elseif (!str_starts_with($argument, '--')) {
            $action = $argument;
        }
    }
}

// GLOBAL CSRF VALIDATION
if (!$is_cli && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        header('Content-Type: application/json');
        http_response_code(403);
        die(json_encode([
            'success' => false,
            'message' => 'CSRF validation failed',
            // Lets the background worker recover from a token rotated by another AJAX request.
            'new_csrf' => $_SESSION['csrf_token'],
        ]));
    }
}

// Fetch Institution Context
try {
    if ($is_cli) {
        if ($cliInstitutionId <= 0) {
            fwrite(STDERR, "Usage: php sms_worker.php process_sms_queue --institution=<id> [--limit=15]\n");
            exit(64);
        }
        if (!SmsService::isApprovedInstitution($conn, $cliInstitutionId)) {
            fwrite(STDERR, "The requested institution is not approved or does not exist.\n");
            exit(64);
        }
        $institution_id = $cliInstitutionId;
    } else {
        $institution = requireInstitutionApproval($conn, 'index.php');
        $institution_id = (int)$institution['id'];
    }
} catch (Exception $e) {
    if ($is_cli) {
        fwrite(STDERR, "Institution check failed: {$e->getMessage()}\n");
        exit(1);
    } else {
        header('Content-Type: application/json');
        http_response_code(403);
        die(json_encode(['success' => false, 'message' => 'Institution check failed']));
    }
}

if (!$is_cli && !checkPermission('sms_monitoring')) {
    if ($is_ajax) {
        if (ob_get_level()) ob_clean();
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Forbidden']);
        exit;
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
    if (!$is_cli) {
        if (ob_get_level()) ob_clean();
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Queue delivery is handled by the system scheduler.']);
        exit;
    }
    set_time_limit(120);
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json');

    $limit = $is_cli ? $cliLimit : (isset($_POST['limit']) ? intval($_POST['limit']) : 15);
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
