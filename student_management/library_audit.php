<?php
/**
 * ScholarAIMS - Library Physical Stock-Take & Shelf Audit Controller (Milestone 5)
 * Orchestrator Controller for Shelf Audit Sessions & Discrepancy Reconciliation
 */

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/version.php');
require_once('../includes/LibraryService.php');

$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

function libraryAuditJson($payload, $code = 200) {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

requireLogin(
    $_SERVER['REQUEST_URI'] ?? null,
    $isAjax || $_SERVER['REQUEST_METHOD'] === 'POST',
    ['success' => false, 'message' => 'Authentication required.']
);

if (!checkPermission('library_audit') && !checkPermission('library')) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        libraryAuditJson(['success' => false, 'message' => 'Access denied.'], 403);
    }
    echo "<div class='alert alert-danger m-4'>Access denied. You do not have permission to access Library Stock Audits.</div>";
    exit;
}

if (!$isAjax && !defined('APP_SHELL_LOADED')) {
    $queryString = $_SERVER['QUERY_STRING'] ?? '';
    $redirModule = 'library_audit.php' . ($queryString !== '' ? '?' . $queryString : '');
    header("Location: index.php?module=" . urlencode($redirModule));
    exit;
}

$admin_email = $_SESSION['email'] ?? 'Unknown Staff';

// 1. AJAX POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        libraryAuditJson(['success' => false, 'message' => 'Security token expired or invalid.'], 403);
    }

    $action = $_POST['action'];

    if ($action === 'create_session') {
        $result = LibraryService::createAuditSession($conn, $inst_id, $_POST, $admin_email);
        libraryAuditJson($result, 200);
    }

    if ($action === 'scan_item') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $code = trim((string)($_POST['code'] ?? ''));
        $condition = trim((string)($_POST['condition'] ?? 'good'));
        $result = LibraryService::scanAuditItem($conn, $inst_id, $sessionId, $code, $condition, $admin_email);
        libraryAuditJson($result, 200);
    }

    if ($action === 'get_session_details') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $filter = (string)($_POST['filter'] ?? 'all');
        $result = LibraryService::getAuditSessionDetails($conn, $inst_id, $sessionId, $filter);
        libraryAuditJson($result, 200);
    }

    if ($action === 'reconcile_session') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $actions = json_decode((string)($_POST['actions_json'] ?? '{}'), true) ?: [];
        $reason = trim((string)($_POST['reason'] ?? 'Physical stock audit reconciliation'));
        $result = LibraryService::reconcileAuditDiscrepancies($conn, $inst_id, $sessionId, $actions, $reason, $admin_email);
        libraryAuditJson($result, 200);
    }

    if ($action === 'cancel_session') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $reason = trim((string)($_POST['reason'] ?? ''));
        $result = LibraryService::cancelAuditSession($conn, $inst_id, $sessionId, $reason, $admin_email);
        libraryAuditJson($result, $result['success'] ? 200 : 400);
    }

    libraryAuditJson(['success' => false, 'message' => 'Invalid action specified.'], 200);
}

// 2. Data for View Presentation
$active_session_id = isset($_GET['session_id']) ? (int)$_GET['session_id'] : 0;
$categories = LibraryService::getCategories($conn, $inst_id);
$racks = LibraryService::getRacks($conn, $inst_id);

if ($active_session_id > 0) {
    $activeFilter = trim((string)($_GET['filter'] ?? 'all'));
    $sessionDetails = LibraryService::getAuditSessionDetails($conn, $inst_id, $active_session_id, $activeFilter);
    if (!$sessionDetails['success']) {
        $active_session_id = 0; // Fallback to list
    }
}

if ($active_session_id === 0) {
    $current_page = max(1, (int)($_GET['page'] ?? 1));
    $rawPerPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
    $per_page = in_array($rawPerPage, [10, 25, 50, 100], true) ? $rawPerPage : 10;
    $sessionsData = LibraryService::getAuditSessionsList($conn, $inst_id, $current_page, $per_page);
    $sessions = $sessionsData['sessions'];
    $total_records = $sessionsData['total_records'];
    $total_pages = $sessionsData['total_pages'];
}

// Render Master Layout Shell
require_once(__DIR__ . '/views/library/audit/audit_layout.php');
