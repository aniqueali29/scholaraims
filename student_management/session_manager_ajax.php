<?php
/**
 * ScholarAIMS - Academic Session Manager AJAX Controller
 * Thin controller managing authentication, authorization, CSRF, and domain service delegation.
 */
ob_start();
error_reporting(E_ALL & ~E_NOTICE); 
ini_set('display_errors', 0);

require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/SessionService.php');

function sendJsonResponse(array $data, int $code = 200): void {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        sendJsonResponse(['success' => false, 'message' => 'CSRF validation failed'], 403);
    }
}

if (empty($_SESSION['user_id']) || empty($_SESSION['email'])) {
    sendJsonResponse(['success' => false, 'message' => 'Session expired. Please log in again.'], 401);
}

$user_role  = $_SESSION['role'] ?? '';
$user_email = $_SESSION['email'] ?? '';

if ($user_role === 'student') {
    if (empty($_SESSION['student_id'])) {
        sendJsonResponse(['success' => false, 'message' => 'Forbidden: Profile missing'], 403);
    }
} elseif (empty($user_role)) {
    sendJsonResponse(['success' => false, 'message' => 'Forbidden: Access denied'], 403);
}

$institution_id = 0;
if (isset($conn) && !$conn->connect_error) {
    $u_id = (int) $_SESSION['user_id'];
    $u_chk = $conn->prepare("SELECT institution_id FROM users WHERE id = ?");
    if ($u_chk) {
        $u_chk->bind_param("i", $u_id);
        $u_chk->execute();
        $u_res = $u_chk->get_result();
        if ($row = $u_res->fetch_assoc()) {
            $institution_id = (int)$row['institution_id'];
        }
        $u_chk->close();
    }
}

if ($institution_id === 0) {
    sendJsonResponse(['success' => false, 'message' => 'Institution not found'], 404);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$session_id = intval($_POST['session_id'] ?? 0);

switch ($action) {
    case 'get_all_sessions':
        $res = SessionService::getAllSessions($conn, $institution_id);
        sendJsonResponse($res);
        break;
    case 'create_session':
        $name = trim($_POST['name'] ?? '');
        $res  = SessionService::createSession($conn, $institution_id, $name, $user_email, $user_role);
        sendJsonResponse($res, $res['code'] ?? 200);
        break;
    case 'switch_session':
        $res = SessionService::switchSession($conn, $institution_id, $session_id);
        sendJsonResponse($res, $res['code'] ?? 200);
        break;
    case 'activate_session':
        $res = SessionService::activateSession($conn, $institution_id, $session_id, $user_email, $user_role);
        sendJsonResponse($res, $res['code'] ?? 200);
        break;
    case 'send_delete_otp':
        $res = SessionService::sendDeleteOtp($conn, $institution_id, $session_id, $user_email, $user_role);
        sendJsonResponse($res, $res['code'] ?? 200);
        break;
    case 'delete_session':
        $otp_input = trim($_POST['otp'] ?? '');
        $res       = SessionService::deleteSession($conn, $institution_id, $session_id, $otp_input, $user_email, $user_role);
        sendJsonResponse($res, $res['code'] ?? 200);
        break;
    default:
        sendJsonResponse(['success' => false, 'message' => 'Invalid action'], 400);
        break;
}
