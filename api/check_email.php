<?php
/**
 * ScholarAIMS - Registration Email Availability Check API
 * Centralized Global API Endpoint
 */

header('Content-Type: application/json');
require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/database_rate_limiter.php');
require_once(__DIR__ . '/../includes/registration_context.php');
require_once(__DIR__ . '/../includes/RegistrationPortalService.php');

$limiter = new DatabaseRateLimiter($conn);
$ipIdentifier = 'ip_' . md5($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
$limit = $limiter->check($ipIdentifier, 'registration_check_email', 30, 300);
if (!$limit['allowed']) {
    http_response_code(429);
    echo json_encode(['success' => false, 'available' => true, 'message' => 'Too many checks. Please try again later.']);
    exit;
}

if (!isset($_GET['email'])) {
    echo json_encode(['success' => false, 'message' => 'Email missing']);
    exit;
}

$email = trim($_GET['email']);
$inst = resolveOnlineAdmissionInstitution($conn);
if (!$inst) {
    http_response_code(404);
    exit(json_encode(['success' => false, 'message' => 'Registration portal not found.']));
}
$resolvedInstId = (int)$inst['id'];
$sessionId = $resolvedInstId > 0 ? getRegistrationActiveSessionId($conn, $resolvedInstId) : 0;

$isAvailable = RegistrationPortalService::checkEmailAvailability($conn, $email, $resolvedInstId, $sessionId);

echo json_encode($isAvailable ? ['available' => true] : ['available' => false, 'message' => 'Email already registered']);
