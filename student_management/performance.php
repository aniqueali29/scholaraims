<?php
/**
 * ScholarAIMS - Academic Performance & Gradebook Controller
 * Refactored Orchestrator Controller (Step 96)
 */

ob_start();

require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/PerformanceService.php';

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

// Require Staff Login
if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        exit(json_encode(['success' => false, 'message' => 'Unauthorized']));
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];

if (!checkPermission('performance')) {
    http_response_code(403);
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
    exit;
}

// Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Pre-fetch Filter Dropdown Data via Service Layer
$filterData    = PerformanceService::getPerformanceFilterData($conn, $institution_id, $institution);
$sessions_list = $filterData['sessions_list'];
$technologies  = $filterData['technologies'];
$exam_types    = $filterData['exam_types'];
$classes       = $filterData['classes'];
$sections      = $filterData['sections'];
$all_students  = $filterData['all_students'];

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/performance/performance_layout.php');
