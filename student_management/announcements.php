<?php
/**
 * ScholarAIMS - Campus Announcements & Multi-Channel Notice Board Controller
 * Refactored Orchestrator Controller (Step 90)
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/AnnouncementService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        exit(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin management page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

$institution    = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];

if (!checkPermission('announcements')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    $_SESSION['error_message'] = "Access Denied.";
    header("Location: index.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_email = $_SESSION['email'] ?? 'System';
$message = '';
$messageType = '';

$page = max(1, intval($_GET['page'] ?? 1));
$perPage = max(5, min(100, intval($_GET['per_page'] ?? 25)));

// Pre-fetch Data via Service Layer
$ann_data      = AnnouncementService::getAnnouncementsData($conn, $institution_id, $page, $perPage);
$sms_settings  = $ann_data['sms_settings'];
$classes       = $ann_data['classes'];
$announcements = $ann_data['announcements'];
$pagination    = $ann_data['pagination'] ?? ['total' => count($announcements), 'page' => $page, 'per_page' => $perPage, 'total_pages' => 1];

// Handle POST actions via Service Layer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Invalid CSRF token.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];
        if ($action === 'add_announcement') {
            $resp = AnnouncementService::addAnnouncement($conn, $institution_id, $_POST, $_FILES['attachment'] ?? null, $sms_settings, $institution, $user_email);
            $message = $resp['message'];
            $messageType = $resp['status'];
            // Refresh list
            $ann_data = AnnouncementService::getAnnouncementsData($conn, $institution_id, $page, $perPage);
            $announcements = $ann_data['announcements'];
            $pagination = $ann_data['pagination'] ?? $pagination;
        } elseif ($action === 'delete_announcement') {
            $id = (int)($_POST['id'] ?? 0);
            $resp = AnnouncementService::deleteAnnouncement($conn, $institution_id, $id, $user_email);
            $message = $resp['message'];
            $messageType = $resp['status'];
            // Refresh list
            $ann_data = AnnouncementService::getAnnouncementsData($conn, $institution_id, $page, $perPage);
            $announcements = $ann_data['announcements'];
            $pagination = $ann_data['pagination'] ?? $pagination;
        }
    }
}

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/announcements/announcements_layout.php');
