<?php
/**
 * ScholarAIMS - Library Bulk Operations Controller
 * Refactored Orchestrator Controller (Step 75)
 */

require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/LibraryService.php');

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Access Denied.']);

if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'admin' && !checkPermission('library_books') && !checkPermission('library'))) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access Denied.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

$action = $_POST['action'] ?? '';
$raw    = $_POST['ids']    ?? '';

// Validate and sanitize IDs
$ids = array_values(array_filter(array_map('intval', explode(',', $raw)), fn($id) => $id > 0));

// Delegate Bulk Action Execution to Service Layer
$libraryService = new LibraryService($conn);
$libraryService->handleBulkAction(
    $inst_id,
    $action,
    $ids,
    (string)($_SESSION['email'] ?? 'Unknown Staff'),
    (string)($institution['institution_name'] ?? 'ScholarAIMS Library')
);
