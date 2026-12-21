<?php
/**
 * ScholarAIMS - Online Registration Portal Gateway Controller
 * Refactored Orchestrator Controller (Step 69)
 */

require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/version.php');
require_once('../includes/registration_context.php');
require_once('../includes/RegistrationPortalService.php');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Fetch Context Data via Service Layer
$regService = new RegistrationPortalService($conn);
$context    = $regService->getPortalContext();

$instData        = $context['instData'];
if (empty($instData['id'])) {
    http_response_code(404);
    exit('Registration portal not found.');
}
$supportLink     = $context['supportLink'];
$isRegActive     = $context['isRegActive'];
$institutionName = $context['institutionName'];
$logoPath        = $context['logoPath'];

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/registration_index_layout.php');
