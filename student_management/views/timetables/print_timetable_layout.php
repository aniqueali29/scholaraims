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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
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
