<?php
/**
 * ScholarAIMS - Staff Library Portal Controller
 * Refactored Orchestrator Controller (Step 103)
 */

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/LibraryService.php');

// Ensure staff session context
requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied. User authorization required.');
if (($_SESSION['role'] ?? '') === 'student') {
    http_response_code(403);
    die("Access Denied. Staff authorization required.");
}

$user_id = (int)$_SESSION['user_id'];
$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];

if (!checkPermission('staff_library') && !checkPermission('library')) {
    http_response_code(403);
    die('Access Denied. Library permission is required.');
}

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// Fetch Library Data via Service Layer
$filters = [
    'search'   => trim($_GET['search'] ?? ''),
    'category' => trim($_GET['category'] ?? '')
];

$overviewData = LibraryService::getStaffLibraryOverview($conn, $user_id, $inst_id, $filters);

$total_borrowed  = $overviewData['total_borrowed'];
$currently_held  = $overviewData['currently_held'];
$total_fines     = $overviewData['total_fines'];
$books           = $overviewData['books'];
$categories      = $overviewData['categories'];
$history         = $overviewData['history'];
$search          = $overviewData['search'];
$category_filter = $overviewData['category_filter'];

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/staff_library/staff_library_layout.php');
