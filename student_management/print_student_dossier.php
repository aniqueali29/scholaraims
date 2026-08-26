<?php
/**
 * ScholarAIMS - Student Academic Dossier & Performance Report Print Controller
 * Produces an official institutional print / PDF view of a student's 360° academic record.
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/PerformanceService.php');
require_once('../includes/AttachmentService.php');

// 1. Require Login
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

// 2. Require Institution Approval & Performance Permission
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];

if (!checkPermission('performance')) {
    header("Location: ../index.php");
    exit();
}

// 3. Resolve Target Student ID
$token = $_GET['student_token'] ?? null;
$sid   = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$student_id = PerformanceService::resolveStudentId($conn, $institution_id, $token, $sid);

if ($student_id <= 0) {
    echo '<div class="container py-5 text-center"><div class="alert alert-danger shadow-sm">Access Denied: Student record not found or invalid token.</div></div>';
    exit;
}

// 4. Fetch Comprehensive Dossier
$dossier = PerformanceService::getStudentPerformanceDossier($conn, $student_id, $institution_id);
if (!$dossier) {
    die("Student record error.");
}

// 5. Compute Portal & App Base URLs for asset resolution
$appRootUrl = getAppBaseUrl();
$portalBaseUrl = $appRootUrl . 'student_management/';

// 6. Resolve Student Avatar
$avatar = $portalBaseUrl . 'assets/img/student_default.png';
if (!empty($dossier['student']['student_image']) && $dossier['student']['student_image'] !== 'placeholder.png') {
    if (AttachmentService::resolveFilePath(basename($dossier['student']['student_image']))) {
        $avatar = $appRootUrl . 'api/view_attachment.php?file=' . urlencode($dossier['student']['student_image']);
    }
}

// 7. Institution Details & Logos
$inst_name    = !empty($institution['institution_name']) ? $institution['institution_name'] : (!empty($institution['name']) ? $institution['name'] : 'ScholarAIMS Educational Institution');
$inst_address = $institution['address'] ?? '';
$inst_phone   = $institution['phone'] ?? '';
$inst_email   = $institution['email'] ?? '';

$logo_large = !empty($institution['logo_path']) ? $appRootUrl . ltrim($institution['logo_path'], '/') : '';
$logo_small = !empty($institution['logo_small_path']) ? $appRootUrl . ltrim($institution['logo_small_path'], '/') : '';

// Resolve initial active logo
$logo_type = $_GET['logo_type'] ?? 'large';
if ($logo_type === 'small' && !empty($logo_small)) {
    $active_logo = $logo_small;
} elseif (!empty($logo_large)) {
    $active_logo = $logo_large;
} elseif (!empty($logo_small)) {
    $active_logo = $logo_small;
} else {
    $active_logo = '';
}

// 8. Calculate Academic GPA / Standing
$avg_pct = (float)($dossier['perf_stats']['avg_percentage'] ?? 0);
$has_exams = !empty($dossier['subject_perf']);
$gpa = '0.0';
$standing = 'Pending Evaluation';
$standing_badge = 'secondary';

if ($has_exams && $avg_pct > 0) {
    if ($avg_pct >= 90) {
        $gpa = '4.0';
        $standing = 'Outstanding (A+)';
        $standing_badge = 'success';
    } elseif ($avg_pct >= 80) {
        $gpa = '3.7';
        $standing = 'Excellent (A)';
        $standing_badge = 'success';
    } elseif ($avg_pct >= 70) {
        $gpa = '3.0';
        $standing = 'Very Good (B)';
        $standing_badge = 'primary';
    } elseif ($avg_pct >= 60) {
        $gpa = '2.0';
        $standing = 'Good (C)';
        $standing_badge = 'info';
    } elseif ($avg_pct >= 50) {
        $gpa = '1.0';
        $standing = 'Satisfactory (D)';
        $standing_badge = 'warning';
    } else {
        $gpa = '0.0';
        $standing = 'Academic Warning (F)';
        $standing_badge = 'danger';
    }
}

// 8. Render Print Layout
require_once(__DIR__ . '/views/student_performance_view/print_dossier_layout.php');
