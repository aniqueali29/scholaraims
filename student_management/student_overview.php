<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/app_context.php');
require_once('../includes/StudentPortalService.php');

// Define global constants (e.g. INST_CURRENCY_SYMBOL)
checkInstitutionApproval($conn);

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied</div>');
}

$institution_id = (int)($_SESSION['institution_id'] ?? 0);
$portalService = new StudentPortalService($conn, $institution_id, -1, (int)$student_id);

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

    <!-- Main Content Grid -->
    <div class="row">
        <!-- Left Column: Schedule & Notices -->
        <div class="col-lg-8">
            <?php include __DIR__ . '/views/student_overview/schedule_card.php'; ?>
            <?php include __DIR__ . '/views/student_overview/notices_card.php'; ?>
        </div>

        <!-- Right Column: Live Classes & Pending Homework -->
        <div class="col-lg-4">
            <?php include __DIR__ . '/views/student_overview/live_classes_card.php'; ?>
            <?php include __DIR__ . '/views/student_overview/pending_homework_card.php'; ?>
        </div>
    </div>
</div>
