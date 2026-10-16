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
requireStudentPortalModuleEnabled('overview', $institution);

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
    <!-- Welcome Banner -->
    <?php include __DIR__ . '/views/student_overview/welcome_banner.php'; ?>

    <!-- Quick Stats -->
    <?php include __DIR__ . '/views/student_overview/quick_stats.php'; ?>

    <div class="row g-4 mb-4">
        <?php if (isStudentPortalModuleEnabled('fees', $institution)): ?>
        <div class="col-xl-7">
            <?php include __DIR__ . '/views/student_overview/fee_summary_card.php'; ?>
        </div>
        <?php endif; ?>
        <div class="col-xl-5">
            <?php include __DIR__ . '/views/student_overview/student_quick_actions.php'; ?>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <?php if (isStudentPortalModuleEnabled('timetable', $institution)): ?>
            <?php include __DIR__ . '/views/student_overview/schedule_card.php'; ?>
            <?php endif; ?>
            <?php if (isStudentPortalModuleEnabled('announcements', $institution)): ?>
            <?php include __DIR__ . '/views/student_overview/notices_card.php'; ?>
            <?php endif; ?>
        </div>
        <div class="col-lg-4">
            <?php if (isStudentPortalModuleEnabled('online_classes', $institution)): ?>
            <?php include __DIR__ . '/views/student_overview/live_classes_card.php'; ?>
            <?php endif; ?>
            <?php if (isStudentPortalModuleEnabled('homework', $institution)): ?>
            <?php include __DIR__ . '/views/student_overview/pending_homework_card.php'; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
