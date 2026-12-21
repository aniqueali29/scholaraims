<?php
/**
 * ScholarAIMS - Email Center Controller
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/EmailCenterService.php');
require_once('../includes/database_rate_limiter.php');

$isModuleRequest = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
$isApiRequest = isset($_GET['action']) || isset($_POST['action']);

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isApiRequest || $isModuleRequest, ['success' => false, 'message' => 'Unauthorized']);

if (!checkPermission('email_administration')) {
    if ($isApiRequest || $isModuleRequest) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Access denied.']));
    }
    http_response_code(403);
    die("<div class='alert alert-danger m-4'>Error 403: You do not have permission to view Email Center.</div>");
}

$institution = requireInstitutionApproval($conn, 'index.php');
$institution_id = (int)$institution['id'];

if (!isModuleEnabled('email_center', $institution)) {
    if ($isApiRequest || $isModuleRequest) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Email Center is disabled for this institution.']));
    }
    http_response_code(403);
    die("<div class='alert alert-danger m-4'>Email Center is disabled for this institution.</div>");
}

$service = new EmailCenterService($conn, $institution_id);

if ($isApiRequest) {
    header('Content-Type: application/json');
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    requirePageAction('email_center', $action);

    $mutationActions = ['process_queue', 'retry', 'retry_log', 'retry_failed', 'cancel'];
    if (in_array($action, $mutationActions, true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit(json_encode(['success' => false, 'message' => 'POST is required for email administration changes.']));
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCSRFToken()) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Invalid or expired security token.']));
    }

    $operationLimits = [
        'process_queue' => [6, 60],
        'retry_failed' => [3, 300],
        'retry' => [20, 60],
        'retry_log' => [20, 60],
        'cancel' => [20, 60],
    ];
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($operationLimits[$action])) {
        [$maxAttempts, $windowSeconds] = $operationLimits[$action];
        $identifier = $institution_id . ':' . (int)($_SESSION['user_id'] ?? 0);
        $limit = (new DatabaseRateLimiter($conn))->check(
            $identifier,
            'email_center_' . $action,
            $maxAttempts,
            $windowSeconds
        );
        if (empty($limit['allowed'])) {
            http_response_code(429);
            exit(json_encode([
                'success' => false,
                'message' => 'Too many email administration requests. Please wait before trying again.',
                'retry_after' => (int)($limit['reset_in'] ?? $windowSeconds),
            ]));
        }
    }

    switch ($action) {
        case 'overview':
            echo json_encode(['success' => true] + $service->overview());
            break;
        case 'logs':
            echo json_encode($service->logs($_GET));
            break;
        case 'queue':
            echo json_encode($service->queue($_GET));
            break;
        case 'activity':
            echo json_encode($service->activity($_GET));
            break;
        case 'templates':
            echo json_encode($service->templates());
            break;
        case 'process_queue':
            echo json_encode($service->dispatchQueue());
            break;
        case 'retry':
            echo json_encode($service->retryQueued((int)($_POST['id'] ?? 0)));
            break;
        case 'retry_log':
            echo json_encode($service->retryMatchingFailedLog((int)($_POST['id'] ?? 0)));
            break;
        case 'retry_failed':
            echo json_encode($service->retryFailedQueued());
            break;
        case 'cancel':
            echo json_encode($service->cancelQueued((int)($_POST['id'] ?? 0)));
            break;
        default:
            echo json_encode(['success' => false, 'message' => 'Unknown email center action.']);
    }
    exit;
}

$overview = $service->overview();
require_once(__DIR__ . '/views/email_center/email_center_layout.php');
