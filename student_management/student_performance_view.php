<?php
/**
 * ScholarAIMS - Student Performance View Orchestrator Controller
 * Refactored Controller (Step 58)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/PerformanceService.php');
require_once('../includes/AttachmentService.php');

$isAjax = isset($_GET['ajax']);

// 1. Require Login
if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5"><i class="fas fa-lock fa-4x mb-3 opacity-25"></i><h5>Session Expired</h5><p class="small">Please <a href="../auth/login.php">log in</a> again.</p></div>';
        exit();
    }
    header("Location: ../auth/login.php");
    exit();
}

// 2. Require Institution Approval & Performance Permission
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];

if (!checkPermission('performance')) {
    if ($isAjax) {
        echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5"><i class="fas fa-ban fa-4x mb-3 opacity-25"></i><h5>Access Denied</h5><p class="small">You do not have permission to view performance data.</p></div>';
        exit();
    }
    header("Location: ../index.php"); 
    exit();
}

// 3. Resolve Target Student ID via Service Layer
$token = $_GET['student_token'] ?? null;
$sid = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$student_id = PerformanceService::resolveStudentId($conn, $institution_id, $token, $sid);

if ($student_id <= 0) {
    if ($isAjax) {
        echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5"><i class="fas fa-user-slash fa-4x mb-3 opacity-25"></i><h5>Student Not Found</h5><p class="small">The requested student could not be located.</p></div>';
        exit;
    }
    echo '<div class="container py-5 text-center"><div class="alert alert-danger shadow-sm">Access Denied: Student not found or invalid token.</div></div>';
    exit;
}

// 4. Fetch Comprehensive Dossier
$dossier = PerformanceService::getStudentPerformanceDossier($conn, $student_id, $institution_id);
if (!$dossier) {
    if ($isAjax) {
        echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5"><i class="fas fa-user-slash fa-4x mb-3 opacity-25"></i><h5>Student Record Error</h5></div>';
        exit;
    }
    die("Student record error.");
}

// 5. Resolve Return Context
$back_module = 'students.php';
$back_label  = 'Back to List';
$back_url    = 'students.php';

$raw_from = trim($_GET['from'] ?? '');
if ($raw_from === 'performance' || $raw_from === 'performance.php') {
    $back_module = 'performance.php';
    $back_label  = 'Back to Performance';
    $back_url    = 'performance.php';
} elseif ($raw_from === 'sms_report' || $raw_from === 'sms_report.php') {
    $back_module = 'sms_report.php';
    $back_label  = 'Back to Communication Logs';
    $back_url    = 'sms_report.php';
} elseif ($raw_from === 'students' || $raw_from === 'students.php') {
    $back_module = 'students.php';
    $back_label  = 'Back to Students';
    $back_url    = 'students.php';
}

// 6. Resolve Student Avatar
$avatar = 'assets/img/student_default.png';
if (!empty($dossier['student']['student_image']) && $dossier['student']['student_image'] !== 'placeholder.png') {
    if (AttachmentService::resolveFilePath(basename($dossier['student']['student_image']))) {
        $avatar = '../api/view_attachment.php?file=' . urlencode($dossier['student']['student_image']);
    }
}

// 7. Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_performance_view/student_performance_layout.php');
