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
require_once('../includes/database_rate_limiter.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax);

// Prevent student accounts from accessing this admin management page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

$institution    = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];

if (!isModuleEnabled('announcements', $institution) || !checkPermission('announcements')) {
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
$sessionId = getEffectiveSessionId($conn, $institution_id);

$page = max(1, intval($_GET['page'] ?? 1));
$perPage = max(5, min(100, intval($_GET['per_page'] ?? 25)));
$searchQuery = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);

$loadAnnouncementData = static function() use ($conn, $institution_id, $page, $perPage, $sessionId, $searchQuery): array {
    try {
        return AnnouncementService::getAnnouncementsData($conn, $institution_id, $page, $perPage, $sessionId, $searchQuery);
    } catch (Throwable $e) {
        error_log('[ANNOUNCEMENT_LIST] ' . $e->getMessage());
        return [
            'sms_settings' => [],
            'classes' => [],
            'announcements' => [],
            'pagination' => ['total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1],
            'error' => 'Announcements are temporarily unavailable.',
        ];
    }
};

// Pre-fetch Data via Service Layer
$ann_data      = $loadAnnouncementData();
$sms_settings  = $ann_data['sms_settings'];
$classes       = $ann_data['classes'];
$announcements = $ann_data['announcements'];
$pagination    = $ann_data['pagination'] ?? ['total' => count($announcements), 'page' => $page, 'per_page' => $perPage, 'total_pages' => 1];
if (!empty($ann_data['error'])) {
    $message = $ann_data['error'];
    $messageType = 'error';
}

// Handle POST actions via Service Layer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Invalid CSRF token.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];
        requirePageAction('announcements', $action);
        if ($action === 'add_announcement') {
            $rateLimit = (new DatabaseRateLimiter($conn))->check(
                $institution_id . ':' . (int)($_SESSION['user_id'] ?? 0),
                'announcement_create',
                5,
                300
            );
            try {
                $resp = empty($rateLimit['allowed'])
                    ? ['status' => 'error', 'message' => 'Too many announcement requests. Please wait before trying again.']
                    : AnnouncementService::addAnnouncement($conn, $institution_id, $_POST, $_FILES['attachment'] ?? null, $sms_settings, $institution, $user_email, $sessionId);
            } catch (Throwable $e) {
                error_log('[ANNOUNCEMENT_CREATE] ' . $e->getMessage());
                $resp = ['status' => 'error', 'message' => 'Unable to save the announcement.'];
            }
            $message = $resp['message'];
            $messageType = $resp['status'];
            // Refresh list
            $ann_data = $loadAnnouncementData();
            $announcements = $ann_data['announcements'];
            $pagination = $ann_data['pagination'] ?? $pagination;
            if (!empty($ann_data['error'])) {
                $message = $ann_data['error'];
                $messageType = 'error';
            }
        } elseif ($action === 'delete_announcement') {
            $id = (int)($_POST['id'] ?? 0);
            try {
                $resp = AnnouncementService::deleteAnnouncement($conn, $institution_id, $id, $user_email);
            } catch (Throwable $e) {
                error_log('[ANNOUNCEMENT_DELETE] ' . $e->getMessage());
                $resp = ['status' => 'error', 'message' => 'Unable to delete the announcement.'];
            }
            $message = $resp['message'];
            $messageType = $resp['status'];
            // Refresh list
            $ann_data = $loadAnnouncementData();
            $announcements = $ann_data['announcements'];
            $pagination = $ann_data['pagination'] ?? $pagination;
            if (!empty($ann_data['error'])) {
                $message = $ann_data['error'];
                $messageType = 'error';
            }
        }
    }
}

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/announcements/announcements_layout.php');
