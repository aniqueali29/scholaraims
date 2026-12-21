<?php
/**
 * ScholarAIMS - Online Registration Form Submission API Controller
 * Centralized Global API Endpoint
 */

header('Content-Type: application/json');
require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/email_service.php');
require_once(__DIR__ . '/../includes/registration_context.php');
require_once(__DIR__ . '/../includes/database_rate_limiter.php');
require_once(__DIR__ . '/../includes/RegistrationPortalService.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$limiter = new DatabaseRateLimiter($conn);
$ipIdentifier = 'ip_' . md5($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
$registrationLimit = $limiter->check($ipIdentifier, 'registration_submit', 5, 3600);
if (!$registrationLimit['allowed']) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many registration attempts. Please try again later.']);
    exit;
}

// CSRF Protection
if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security token mismatch. Please refresh the page and try again.']);
    exit;
}

// Delegate Form Processing to RegistrationPortalService
$result = RegistrationPortalService::submitRegistrationForm($conn, $_POST, $_FILES);

if (isset($result['status_code'])) {
    http_response_code($result['status_code']);
}
echo json_encode($result['response']);
