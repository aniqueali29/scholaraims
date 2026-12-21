<?php
/**
 * ScholarAIMS - Student Performance Portal Controller
 * Modular Controller Layer delegating to PerformanceService
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/PerformanceService.php');
require_once __DIR__.'/../includes/ExamPublicationReader.php';

// Identify Student robustly
$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}
$institution = requireInstitutionApproval($conn);
requireStudentPortalModuleEnabled('performance', $institution);
$institution_id = (int)$institution['id'];
if ($institution_id <= 0) {
    die('<div class="alert alert-danger">Access Denied: Institution Not Found.</div>');
}

// Fetch Performance Summary via PerformanceService
$summary = PerformanceService::getStudentPerformanceOverview($conn, $student_id, $institution_id);
$released = [];
$transcriptUnavailable = false;
if (empty($_SESSION['is_demo']) && empty($_SESSION['impersonation']) && ($_SESSION['role'] ?? '')==='student'
    && (int)($_SESSION['institution_id'] ?? 0)===$institution_id && in_array('exam_results',ModuleService::getEnabledModules($institution),true)) {
    try {
        $released = ExamPublicationReader::transcript($conn,$institution_id,(int)$student_id);
    } catch (Throwable $e) {
        $transcriptUnavailable = true;
        error_log('Student published results unavailable.');
    }
}

$class_name     = $summary['class_name'];
$exams          = $summary['exams'];
$chart_data     = $summary['chart_data'];
$exam_avg       = $summary['exam_avg'];
$quiz_avg       = $summary['quiz_avg'];
$hw_avg         = $summary['hw_avg'];
$weighted_index = $summary['weighted_index'];

include(__DIR__ . '/views/performance/student_performance_layout.php');
