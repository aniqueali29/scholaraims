<?php
/**
 * ScholarAIMS - Custom SMS & Multi-Channel Dispatch API Controller
 * Centralized Global API Endpoint
 */

include(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../includes/sms_helper.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/SmsService.php');
require_once(__DIR__ . '/../includes/database_rate_limiter.php');

header('Content-Type: application/json');

requireLogin(null, true, ['status' => 'error', 'message' => 'Unauthorized access']);

if (($_SESSION['role'] ?? '') === 'student') {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Unauthorized access']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit(json_encode(['status' => 'error', 'message' => 'Invalid request method']));
}

if (!verifyCSRFToken()) {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Invalid security token']));
}

$institutionCheck = checkInstitutionApproval($conn);
if (!$institutionCheck['approved']) {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => $institutionCheck['message'] ?? 'Institution unavailable']));
}
$institution = $institutionCheck['institution'];
$GLOBALS['institution'] = $institution;

if (!checkPermission('announcements') || !checkPermission('announcement_write')) {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Announcement sending permission required']));
}

$institution_id = (int)($institution['id'] ?? ($_SESSION['institution_id'] ?? 0));

$rateLimit = (new DatabaseRateLimiter($conn))->check(
    $institution_id . ':' . (int)($_SESSION['user_id'] ?? 0),
    'custom_communication_send',
    20,
    300
);
if (empty($rateLimit['allowed'])) {
    http_response_code(429);
    exit(json_encode([
        'status' => 'error',
        'message' => 'Too many communication requests. Please wait before trying again.',
        'retry_after' => (int)($rateLimit['reset_in'] ?? 300),
    ]));
}

// Delegate Tag Parsing, Email/SMS Dispatch to Service Layer
$result = SmsService::sendCustomMessage($conn, $institution_id, $_POST);

if ($result['status'] === 'error') {
    http_response_code(400);
}
echo json_encode($result);
