<?php
/**
 * ScholarAIMS - Library Analytical Report & Export Controller
 * Thin controller managing authentication, authorization, CSRF, and LibraryService report delegation.
 */

require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/LibraryService.php');

$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];

requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied.');

if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'Admin' && !checkPermission('library_analytics') && !checkPermission('library_books') && !checkPermission('library_transactions') && !checkPermission('library'))) {
    http_response_code(403);
    exit("Access Denied.");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Method not allowed.");
}

if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    exit("Invalid security token.");
}

$reportData = LibraryService::getAnalyticalReportData($conn, $inst_id);
extract($reportData);

include(__DIR__ . '/views/library/report_print_layout.php');
