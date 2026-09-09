<?php
/**
 * ScholarAIMS - Examination Results & Sessional Marks Controller
 * Module E orchestration controller connecting ExamResultService & ExamPolicyService to presentation views.
 */

ob_start();

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/security_headers.php');
include(__DIR__ . '/../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
        exit;
    }
    header("Location: ../auth/login.php");
    exit;
}

require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../includes/ExamPolicyService.php');
require_once(__DIR__ . '/../includes/ExamResultService.php');
require_once(__DIR__ . '/../includes/SessionService.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$user_role = $_SESSION['role'] ?? '';

// Permission check
$can_manage = checkPermission('grading') || checkPermission('performance') || checkPermission('student_management') || in_array($user_role, ['admin', 'institution_admin', 'super_admin', 'staff', 'teacher'], true);
if (!$can_manage) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Access Denied: Insufficient permissions for Examination Results.']);
        exit;
    }
    http_response_code(403);
    die("Access Denied: Insufficient permissions.");
}

$policyService = new ExamPolicyService($conn, $institution_id);
$resultService = new ExamResultService($conn, $institution_id);

// Ensure default policy exists for the institution
$defaultPolicy = $policyService->ensureDefaultPolicy();
$policies = $policyService->getAllPolicies();
$board_label = $policyService->getBoardLabel();

$filters = $resultService->getExamResultFilters();
$sessions = $filters['sessions'];
$active_session_id = $filters['active_session_id'];
$subjects = $filters['subjects'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Render View Layout
require_once(__DIR__ . '/views/exam_results/layout.php');
ob_end_flush();
