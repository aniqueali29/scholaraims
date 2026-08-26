<?php
/**
 * ScholarAIMS - Student Overview Dashboard (Phase 8)
 * Role-specific personal academic workstation for authenticated students.
 */
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/app_context.php');
require_once('../includes/StudentPortalService.php');

$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    die('<div class="alert alert-danger">Institution Not Available</div>');
}
$institution = $check['institution'];
$institution_id = (int)$institution['id'];

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$portalService = new StudentPortalService($conn, $institution_id, (int)($institution['active_session_id'] ?? -1), (int)$student_id);
$student = $portalService->getStudentProfile((int)$student_id);
if (!$student) {
    die('<div class="alert alert-danger">Student Profile Not Found</div>');
}

$overview = $portalService->getStudentOverviewData((int)$student_id, $student);
?>

<div class="student-overview-page">
    <!-- Welcome Header Banner -->
    <?php include __DIR__ . '/views/student_overview/welcome_banner.php'; ?>

    <!-- 4-Column Top KPI Cards -->
    <?php include __DIR__ . '/views/student_overview/quick_stats.php'; ?>

    <!-- Row 1: Today's Classes & Timetable (Left) & Student Quick Actions (Right) - EQUAL HEIGHT -->
    <div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
        <div style="height: 100%;">
            <?php include __DIR__ . '/views/student_overview/schedule_card.php'; ?>
        </div>
        <div style="height: 100%;">
            <?php include __DIR__ . '/views/student_overview/student_quick_actions.php'; ?>
        </div>
    </div>

    <!-- Row 2: Homework Queue (Left) & Active & Upcoming Quizzes (Right) - EQUAL HEIGHT -->
    <div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
        <div style="height: 100%;">
            <?php include __DIR__ . '/views/student_overview/pending_homework_card.php'; ?>
        </div>
        <div style="height: 100%;">
            <?php include __DIR__ . '/views/student_overview/upcoming_quizzes_card.php'; ?>
        </div>
    </div>

    <!-- Row 3: Personal Fee Summary (Left) & Campus Notices (Right) - EQUAL HEIGHT -->
    <div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
        <div style="height: 100%;">
            <?php include __DIR__ . '/views/student_overview/fee_summary_card.php'; ?>
        </div>
        <div style="height: 100%;">
            <?php include __DIR__ . '/views/student_overview/notices_card.php'; ?>
        </div>
    </div>
</div>
