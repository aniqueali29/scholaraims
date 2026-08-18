<?php
/**
 * ScholarAIMS - Registration Portal Form Configuration API
 * Refactored Orchestrator Controller (Step 108)
 */

header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate'); // HTTP 1.1.
header('Pragma: no-cache'); // HTTP 1.0.
header('Expires: 0'); // Proxies.

require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/registration_context.php');
require_once('../../includes/RegistrationPortalService.php');

$inst = resolveRegistrationInstitution($conn);
if (!$inst) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Registration portal not found']);
    exit;
}

$institutionId = (int)$inst['id'];
$_SESSION['institution_id'] = $institutionId;

// Fetch active session or specific session if provided
$requestedSessionId = isset($_GET['session_id']) ? (int)$_GET['session_id'] : null;

$config = RegistrationPortalService::getPortalConfig($conn, $inst, $requestedSessionId);

echo json_encode($config);
