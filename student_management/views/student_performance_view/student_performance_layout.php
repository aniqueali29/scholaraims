<?php
/**
 * ScholarAIMS - Student Performance View Document Layout Shell
 * Extracted View Partial (Step 58)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
$studentsCssFile = __DIR__ . '/../../assets/css/students.css';
$studentsCssVersion = getAssetVersion() . '_' . (file_exists($studentsCssFile) ? filemtime($studentsCssFile) : '1');
$studentsJsFile = __DIR__ . '/../../assets/js/students.js';
$studentsJsVersion = getAssetVersion() . '_' . (file_exists($studentsJsFile) ? filemtime($studentsJsFile) : '1');
$studentPerformanceViewJsFile = __DIR__ . '/../../assets/js/student_performance_view.js';
$studentPerformanceViewJsVersion = getAssetVersion() . '_' . (file_exists($studentPerformanceViewJsFile) ? filemtime($studentPerformanceViewJsFile) : '1');
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($dossier['student']['name']); ?> - Student Dossier</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/vendors/intl-tel-input/css/intlTelInput.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/students.css?v=<?php echo $studentsCssVersion; ?>">
    <link rel="stylesheet" href="assets/css/student_performance_view.css?v=<?php echo getAssetVersion(); ?>">
    <script src="assets/vendors/chart.js/chart.umd.js"></script>
</head>
<body class="bg-light">
    <?php include(__DIR__ . '/../../../includes/layout/nav.php'); ?>
<?php endif; ?>

<?php if ($isAjax): ?>
<!-- External Module Stylesheets -->
<link rel="stylesheet" href="assets/vendors/intl-tel-input/css/intlTelInput.css">
<link rel="stylesheet" href="assets/css/students.css?v=<?php echo $studentsCssVersion; ?>">
<link rel="stylesheet" href="assets/css/student_performance_view.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page student-performance-view-page" id="performanceViewContainer" data-csrf-token="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES); ?>" data-export-end-date="<?php echo date('Y-m-d'); ?>">
    <!-- Header Demographic Dossier Card -->
    <?php include __DIR__ . '/header_card.php'; ?>

    <!-- Student Admission & Physical Record Details -->
    <?php include __DIR__ . '/student_record_details.php'; ?>

    <!-- 4 Overview KPI Cards -->
    <?php include __DIR__ . '/kpis.php'; ?>

    <!-- Interactive Charts (Subject Mastery Bar & Attendance Doughnut) -->
    <?php include __DIR__ . '/charts.php'; ?>

    <!-- Academic Subject Breakdown & Timeline Trend -->
    <?php include __DIR__ . '/academic_summary.php'; ?>

    <!-- Contextual Widgets: Fee Account, Homework, Quizzes -->
    <?php include __DIR__ . '/widgets.php'; ?>

    <!-- Document Attachments Grid -->
    <?php include __DIR__ . '/attachments.php'; ?>
</div>

<?php
include __DIR__ . '/../students/modals/edit_student_modal.php';
if (!empty($lifecycleAvailable)) {
    include __DIR__ . '/../students/modals/admission_lifecycle_modal.php';
}
?>

<?php if (!$isAjax): ?>
      <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>
<script src="assets/vendors/intl-tel-input/js/intlTelInput.min.js"></script>
<script nonce="<?php echo CSP_NONCE; ?>">
    window.currentCsrfToken = "<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>";
    window.USER_TECH_ID = "<?php echo !empty($is_restricted_role) ? (int)$user_tech_id : ''; ?>";
    window.SAStudentsPostUrl = "<?php echo htmlspecialchars(getAppBaseUrl() . 'student_management/students.php', ENT_QUOTES, 'UTF-8'); ?>";
    <?php if (!empty($_SESSION['toast_message'])): ?>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof showToast === 'function') {
            showToast(<?php echo json_encode($_SESSION['toast_message']); ?>, <?php echo json_encode($_SESSION['toast_type'] ?? 'info'); ?>);
        }
    });
    <?php unset($_SESSION['toast_message'], $_SESSION['toast_type']); endif; ?>
</script>
<script src="assets/js/students.js?v=<?php echo $studentsJsVersion; ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
<script src="assets/js/student_performance_view.js?v=<?php echo $studentPerformanceViewJsVersion; ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
