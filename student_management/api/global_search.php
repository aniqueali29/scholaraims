<?php
/**
 * ScholarAIMS Global Real-time Search API Endpoint
 * Thin controller managing buffer, authentication, authorization, and GlobalSearchService delegation.
 */

ob_start();

include(__DIR__ . '/../../connection/db_config.php');
require_once(__DIR__ . '/../../includes/session_config.php');
require_once(__DIR__ . '/../../includes/app_context.php');
require_once(__DIR__ . '/../../includes/GlobalSearchService.php');

if (!isset($_SESSION['user_id'])) {
    ob_end_clean();
    header('Content-Type: application/json');
    exit(json_encode(['error' => 'Unauthorized']));
}

if (($_SESSION['role'] ?? '') === 'student') {
    ob_end_clean();
    header('Content-Type: application/json');
    exit(json_encode(['error' => 'Forbidden']));
}

$rawQuery = trim($_GET['q'] ?? '');
if (strlen($rawQuery) < 2) {
    ob_end_clean();
    header('Content-Type: application/json');
    exit(json_encode([]));
}

$check = checkInstitutionApproval($conn);
$institution = $check['institution'] ?? [];
$institution_id = (int)($institution['id'] ?? 0);
$active_session_id = (int)($_SESSION['active_session_id'] ?? ($institution['active_session_id'] ?? 0));

$userId = (int)$_SESSION['user_id'];
$role = (string)($_SESSION['role'] ?? 'staff');
$results = GlobalSearchService::search($conn, $institution_id, $userId, $role, $active_session_id, $rawQuery, $institution);


ob_end_clean();
header('Content-Type: application/json');
echo json_encode($results);
