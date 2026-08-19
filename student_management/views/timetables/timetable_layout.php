<?php
/**
 * Institutional Timetable Layout Partial
 * Rendered by student_management/timetables.php
 */
defined('SCHOLARAIMS_ROOT') || define('SCHOLARAIMS_ROOT', dirname(dirname(__DIR__)));
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Institutional Timetable - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/timetables.css?v=<?php echo getAssetVersion(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
    <?php include(__DIR__ . '/../../../includes/layout/nav.php'); ?>
<?php endif; ?>

<?php if ($isAjax): ?>
<!-- External Module Stylesheets -->
<link rel="stylesheet" href="assets/css/timetables.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<?php
// Include View Partials
include(__DIR__ . '/filters.php');
if ($view_mode === 'availability') {
    include(__DIR__ . '/availability_view.php');
} else {
    include(__DIR__ . '/grid_view.php');
}
include(__DIR__ . '/modals.php');
?>

<!-- Module JavaScript & Config -->
<script nonce="<?php echo CSP_NONCE; ?>">
    window.TIMETABLE_CONFIG = {
        csrfToken: "<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>",
        viewMode: "<?php echo htmlspecialchars($view_mode, ENT_QUOTES, 'UTF-8'); ?>",
        selectedClass: <?php echo json_encode($selected_class); ?>,
        selectedSection: <?php echo json_encode($selected_section); ?>,
        selectedTechnology: <?php echo (int)$selected_technology; ?>,
        selectedTeacher: <?php echo (int)$selected_teacher; ?>,
        availabilityDay: <?php echo json_encode($availability_day); ?>,
        canEdit: <?php echo $can_edit ? 'true' : 'false'; ?>,
        institutionId: <?php echo $institution_id; ?>
    };
</script>
<script src="assets/js/timetables.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
