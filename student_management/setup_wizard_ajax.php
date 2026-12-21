<?php
/**
 * ScholarAIMS - Setup Wizard AJAX Backend Controller
 * Refactored Orchestrator Controller (Step 82)
 */

require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/InstitutionService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Your session has expired. Please refresh the page and login again.']);

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCSRFToken()) {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'CSRF validation failed']));
}

$user_role = $_SESSION['role'] ?? '';
$institution_id = (int)($_SESSION['institution_id'] ?? 0);

$is_privileged = in_array($user_role, ['admin', 'super_admin', 'owner'], true);

if (!$is_privileged || empty($institution_id)) {
    http_response_code(403);
    die(json_encode([
        'success' => false, 
        'message' => 'Forbidden: You do not have permission to initialize this institution. Role: ' . $user_role
    ]));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit(json_encode(['success' => false, 'message' => 'Use POST to initialize a session.']));
}
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$result = InstitutionService::handleSetupWizardAction($conn, $institution_id, $action, $_POST);

if (!$result['success']) {
    http_response_code(400);
}
echo json_encode($result);
