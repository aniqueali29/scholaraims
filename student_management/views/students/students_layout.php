<?php
/**
 * Student Directory Presentation Shell Partial - Step 50 Refactored
 * 
 * ScholarAIMS Enterprise Architecture
 * Preserves conditional HTML document wrapper, module CSS links, partial inclusions
 * (filters.php, student_table.php, modals.php), script tags, window CSRF & tech ID variables,
 * toast notification scripts, CSV auto-download scripts, and students.js import.
 */
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Directory - ScholarAIMS</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/css/intlTelInput.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/students.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body class="bg-light">
<?php endif; ?>

<!-- External Module Stylesheets (Loaded for both Full Page & AJAX) -->
<link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/students.css?v=<?php echo getAssetVersion(); ?>">

<?php
// Include View Partials
include(__DIR__ . '/filters.php');
include(__DIR__ . '/student_table.php');
include(__DIR__ . '/modals.php');
?>

<!-- Dependencies & Module JavaScript -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/js/intlTelInput.min.js"></script>
<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>

<script nonce="<?php echo CSP_NONCE; ?>">
    window.currentCsrfToken = "<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>";
    window.USER_TECH_ID = "<?php echo $is_restricted_role ? (int)$user_tech_id : ''; ?>";
    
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
        document.body.removeChild(link);
    })();
    <?php endif; ?>
</script>
<script src="assets/js/students.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
