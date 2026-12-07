<?php

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/StudentExitAuthorizationService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institutionId = (int)$institution['id'];
$sessionId = (int)($institution['active_session_id'] ?? -1);
$actorId = (int)($_SESSION['user_id'] ?? 0);
$actorEmail = (string)($_SESSION['email'] ?? 'Unknown User');
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

$canView = checkPermission('student_exit_authorizations_view');
$canCreate = checkPermission('student_exit_authorizations_create');
$canRevoke = checkPermission('student_exit_authorizations_revoke');
$canRecurring = checkPermission('student_exit_authorizations_recurring');
if (!$canView && !$canCreate && !$canRevoke) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    } else {
        header('Location: index.php?error=unauthorized');
    }
    exit;
}

generateCSRFToken();
$csrfToken = $_SESSION['csrf_token'];
$service = new StudentExitAuthorizationService($conn, $institutionId, $sessionId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $submittedToken = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($submittedToken === '' || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
        exit;
    }

    $action = (string)($_POST['action'] ?? '');
    if ($action === 'search_students') {
        if (!$canCreate) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You cannot create exit authorizations.']);
            exit;
        }
        echo json_encode(['success' => true, 'students' => $service->searchStudents((string)($_POST['query'] ?? ''))]);
        exit;
    }
    if ($action === 'create') {
        if (!$canCreate) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You cannot create exit authorizations.']);
            exit;
        }
        echo json_encode($service->create($_POST, $actorId, $actorEmail, $canRecurring));
        exit;
    }
    if ($action === 'revoke') {
        if (!$canRevoke) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You cannot revoke exit authorizations.']);
            exit;
        }
        echo json_encode($service->revoke((int)($_POST['authorization_id'] ?? 0), (string)($_POST['reason'] ?? ''), $actorId, $actorEmail));
        exit;
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit;
}

if (!$isAjax) {
    $queryString = !empty($_SERVER['QUERY_STRING']) ? '&' . $_SERVER['QUERY_STRING'] : '';
    header('Location: index.php?module=student_exit_authorizations.php' . $queryString);
    exit;
}

$filters = [
    'status' => (string)($_GET['status'] ?? 'active'),
    'search' => (string)($_GET['search'] ?? ''),
];
$exitPage = max(1, (int)($_GET['page'] ?? 1));
$exitTotal = 0;
$exitLimit = 25;
$canReadRegister = $canView || $canRevoke;
$authorizations = $canReadRegister ? $service->list($filters, $exitPage, $exitLimit, $exitTotal, $canView) : [];
$exitTotalPages = max(1, (int)ceil($exitTotal / $exitLimit));
if ($canReadRegister && $exitPage > $exitTotalPages) {
    $exitPage = $exitTotalPages;
    $authorizations = $service->list($filters, $exitPage, $exitLimit, $exitTotal, $canView);
}
$stats = $canReadRegister ? $service->stats() : ['active' => 0, 'emergency' => 0, 'recurring' => 0, 'used' => 0];
require __DIR__ . '/views/attendance/exit_authorizations/layout.php';
