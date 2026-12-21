<?php
/**
 * ScholarAIMS - Registration Portal Applicant Status Checker API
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
$limit = $limiter->check($ipIdentifier, 'registration_check_status', 20, 300);
if (!$limit['allowed']) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many status checks. Please try again later.']);
    exit;
}

if (!is_string($_GET['ref_id'] ?? null) || trim($_GET['ref_id']) === '') {
    echo json_encode(['success' => false, 'message' => 'Reference ID is required']);
    exit;
}

$refId = trim($_GET['ref_id']);
$institution = resolveOnlineAdmissionInstitution($conn);
if (!$institution) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Registration portal not found.']);
    exit;
}

$result = RegistrationPortalService::checkApplicantStatus($conn, $refId, (int)$institution['id']);

echo json_encode($result);
