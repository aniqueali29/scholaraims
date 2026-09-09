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

header('Content-Type: application/json');

requireLogin(null, true, ['status' => 'error', 'message' => 'Unauthorized access']);

if (($_SESSION['role'] ?? '') === 'student') {
    exit(json_encode(['status' => 'error', 'message' => 'Unauthorized access']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    exit(json_encode(['status' => 'error', 'message' => 'Invalid request method']));
}

if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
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

if (!checkPermission('announcements') && !checkPermission('sms_monitoring')) {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Messaging permission required']));
}

$institution_id = (int)($institution['id'] ?? ($_SESSION['institution_id'] ?? 0));

// Delegate Tag Parsing, Email/SMS Dispatch to Service Layer
$result = SmsService::sendCustomMessage($conn, $institution_id, $_POST);

if ($result['status'] === 'error') {
    http_response_code(400);
}
echo json_encode($result);
