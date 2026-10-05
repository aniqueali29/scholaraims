<?php
/**
 * ScholarAIMS Global Real-time Search API Endpoint
 * Centralized Global API Endpoint
 */

ob_start();

include(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/GlobalSearchService.php');
require_once(__DIR__ . '/../includes/database_rate_limiter.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['error' => 'Unauthorized']);

if (($_SESSION['role'] ?? '') === 'student') {
    ob_end_clean();
    header('Content-Type: application/json');
    exit(json_encode(['error' => 'Forbidden']));
}

$rawQuery = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
if (mb_strlen($rawQuery) < 2) {
    ob_end_clean();
    header('Content-Type: application/json');
    exit(json_encode([]));
}

$check = checkInstitutionApproval($conn);
$institution = $check['institution'] ?? [];
$institution_id = (int)($institution['id'] ?? 0);
$active_session_id = getEffectiveSessionId($conn, $institution_id);

$userId = (int)$_SESSION['user_id'];
$role = (string)($_SESSION['role'] ?? 'staff');
$rateLimit = (new DatabaseRateLimiter($conn))->check($institution_id . ':' . $userId, 'global_search', 60, 60);
if (empty($rateLimit['allowed'])) {
    ob_end_clean();
    http_response_code(429);
    header('Content-Type: application/json');
    exit(json_encode(['error' => 'Too many searches. Please wait a moment and try again.']));
}
$results = GlobalSearchService::search($conn, $institution_id, $userId, $role, $active_session_id, $rawQuery, $institution);

ob_end_clean();
header('Content-Type: application/json');
echo json_encode($results);
