<?php
header('Content-Type: application/json');
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/database_rate_limiter.php');
require_once('../../includes/registration_context.php');
require_once('../../includes/RegistrationPortalService.php');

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
$inst = resolveRegistrationInstitution($conn);
$resolvedInstId = $inst ? (int)$inst['id'] : 0;
$sessionId = $resolvedInstId > 0 ? getRegistrationActiveSessionId($conn, $resolvedInstId) : 0;

$isAvailable = RegistrationPortalService::checkEmailAvailability($conn, $email, $resolvedInstId, $sessionId);

echo json_encode($isAvailable ? ['available' => true] : ['available' => false, 'message' => 'Email already registered']);
