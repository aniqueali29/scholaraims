<?php
/**
 * Student Directory Presentation Shell Partial - Step 50 Refactored
 * 
 * ScholarAIMS Enterprise Architecture
 * Preserves conditional HTML document wrapper, module CSS links, partial inclusions
 * (filters.php, student_table.php, modals.php), script tags, window CSRF & tech ID variables,
 * toast notification scripts, CSV auto-download scripts, and students.js import.
 */
$studentsCssFile = __DIR__ . '/../../assets/css/students.css';
$studentsCssVersion = getAssetVersion() . '_' . (file_exists($studentsCssFile) ? filemtime($studentsCssFile) : '1');
$pageHeaderCssFile = __DIR__ . '/../../assets/css/page_header.css';
$pageHeaderCssVersion = getAssetVersion() . '_' . (file_exists($pageHeaderCssFile) ? filemtime($pageHeaderCssFile) : '1');
$studentsJsFile = __DIR__ . '/../../assets/js/students.js';
$studentsJsVersion = getAssetVersion() . '_' . (file_exists($studentsJsFile) ? filemtime($studentsJsFile) : '1');
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Directory - ScholarAIMS</title>
    
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/vendors/intl-tel-input/css/intlTelInput.css">
    <link rel="stylesheet" href="assets/vendors/cropperjs/cropper.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo $pageHeaderCssVersion; ?>">
    <link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/responsive_filter_drawer.css') ? filemtime(__DIR__ . '/../../assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/students.css?v=<?php echo $studentsCssVersion; ?>">
</head>
<body class="bg-light">
<?php endif; ?>

<?php if ($isAjax): ?>
<!-- External Module Stylesheets -->
<link rel="stylesheet" href="assets/vendors/intl-tel-input/css/intlTelInput.css">
<link rel="stylesheet" href="assets/vendors/cropperjs/cropper.min.css">
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo $pageHeaderCssVersion; ?>">
<link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/responsive_filter_drawer.css') ? filemtime(__DIR__ . '/../../assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/students.css?v=<?php echo $studentsCssVersion; ?>">
<?php endif; ?>

<?php
// Include View Partials
if (!empty($can_request_dispatch) || !empty($can_review_dispatch)) {
    require __DIR__.'/modals/sbte_corrections.php';
}
include(__DIR__ . '/filters.php');
if (!empty($import_details)) {
    echo '<div class="alert alert-light border rounded-4 shadow-sm mb-4">';
    echo '<div class="fw-bold text-dark mb-2">Import Results</div>';
    echo '<ul class="small text-muted mb-0 ps-3">';
    foreach (array_slice($import_details, 0, 50) as $detail) {
        echo '<li>' . htmlspecialchars((string)$detail, ENT_QUOTES, 'UTF-8') . '</li>';
    }
    echo '</ul></div>';
}
if (!empty($students_deferred)) {
    ?>
    <div id="studentsResultsRegion" class="students-loading-shell placeholder-glow" aria-live="polite" aria-busy="true">
        <div class="students-loading-toolbar"><span class="placeholder col-3"></span></div>
        <?php for ($i = 0; $i < 7; $i++): ?>
            <div class="students-loading-row">
                <span class="placeholder"></span><span class="placeholder"></span><span class="placeholder"></span>
                <span class="placeholder"></span><span class="placeholder"></span><span class="placeholder"></span>
            </div>
        <?php endfor; ?>
        <div class="small text-muted text-center py-2">Loading students…</div>
    </div>
    <?php
} else {
    include(__DIR__ . '/student_table.php');
}
echo '</form><!-- End Bulk Form --></div>';
include(__DIR__ . '/modals.php');
?>

<!-- Dependencies & Module JavaScript -->
<script src="assets/vendors/intl-tel-input/js/intlTelInput.min.js"></script>
<script src="assets/vendors/cropperjs/cropper.min.js"></script>
<?php if (!$isAjax): ?>
<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($is_examination_context)) require_once __DIR__.'/../../../includes/toast_notifications.php'; ?>
<?php endif; ?>

<script nonce="<?php echo CSP_NONCE; ?>">
    window.currentCsrfToken = "<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>";
    window.USER_TECH_ID = "<?php echo $is_restricted_role ? (int)$user_tech_id : ''; ?>";
    window.canManageSbteRegistration = <?php echo !empty($is_examination_context) && !empty($can_manage_examination_students) ? 'true' : 'false'; ?>;
    window.scholarStudentClassSections = <?php echo json_encode($class_sections ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    
    <?php if (!empty($message)): ?>
    (function() {
        const msg = <?php echo json_encode($message); ?>;
        const type = <?php echo json_encode($messageType === 'success' ? 'success' : 'error'); ?>;
        if (typeof showToast === 'function') {
            showToast(msg, type);
        } else {
            console.log(type + ": " + msg);
        }
    })();
    <?php endif; ?>

    <?php if (!empty($auto_download_csv)): ?>
    (function() {
        const csvContent = <?php echo json_encode($auto_download_csv); ?>;
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.setAttribute("href", url);
        link.setAttribute("download", "Imported_Credentials_<?php echo date('Y-m-d'); ?>.csv");
        document.body.appendChild(link);
        link.click();
        window.reportStaffTransfer?.('credentials');
        document.body.removeChild(link);
    })();
    <?php endif; ?>
</script>
<?php if (!empty($is_examination_context)) require __DIR__.'/../layout/exam_field_help.php'; ?>
<script src="assets/js/students.js?v=<?php echo $studentsJsVersion; ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
<?php if (!empty($can_view_payment_lifecycle)): ?>
<script src="assets/js/student_payment_lifecycle.js?v=<?php echo getAssetVersion() . '_' . filemtime(__DIR__ . '/../../assets/js/student_payment_lifecycle.js'); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
<?php endif; ?>
<script src="assets/js/student_photo_edit.js?v=<?php echo getAssetVersion() . '_' . (file_exists(__DIR__ . '/../../assets/js/student_photo_edit.js') ? filemtime(__DIR__ . '/../../assets/js/student_photo_edit.js') : '1'); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
