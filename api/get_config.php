<?php
/**
 * ScholarAIMS - Registration Portal Form Configuration API
 * Centralized Global API Endpoint
 */

header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate'); // HTTP 1.1.
header('Pragma: no-cache'); // HTTP 1.0.
header('Expires: 0'); // Proxies.

require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/registration_context.php');
require_once(__DIR__ . '/../includes/RegistrationPortalService.php');

$inst = resolveOnlineAdmissionInstitution($conn);
if (!$inst) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Registration portal not found']);
    exit;
}

$institutionId = (int)$inst['id'];
$_SESSION['registration_institution_id'] = $institutionId;

// Fetch active session or specific session if provided
$requestedSessionId = isset($_GET['session_id']) ? (int)$_GET['session_id'] : null;

$config = RegistrationPortalService::getPortalConfig($conn, $inst, $requestedSessionId);

echo json_encode($config);
