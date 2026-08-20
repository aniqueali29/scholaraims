<?php
/**
 * ScholarAIMS - Institutional Timetable Printout Presentation Layout Shell
 * Extracted View Partial (Step 99)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($doc_title . ' - ' . $target_value); ?> | ScholarAIMS</title>
    <base href="<?php echo htmlspecialchars($portalBaseUrl); ?>">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/print_timetable.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php
    include(__DIR__ . '/print_toolbar.php');
    include(__DIR__ . '/print_sheet.php');
    ?>
    <script src="assets/js/print_timetable.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>"></script>
</body>
</html>
