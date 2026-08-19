<?php
/**
 * Staff Profile & HR Dossier Presentation Shell Partial - Step 51 Refactored
 * 
 * ScholarAIMS Enterprise Architecture
 * Preserves dual-mode view layout (Personal Profile Studio vs HR Dossier), conditional
 * document head/body wrappers, stylesheet links, feedback alerts, sub-partial imports,
 * back-to-staff navigation handlers, CSP nonces, and assets/js/staff_profile.js imports.
 */
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($user['name']) ?> - <?= $isSelf ? 'My Profile' : 'HR Dossier' ?> - ScholarAims</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/staff_profile.css?v=<?= getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/audit_logs.css?v=<?= getAssetVersion(); ?>">
</head>
<body>
<?php endif; ?>

<?php if ($isAjax): ?>
<link rel="stylesheet" href="assets/css/staff_profile.css?v=<?= getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/audit_logs.css?v=<?= getAssetVersion(); ?>">
<?php endif; ?>

<div class="sp-container">
    <?php if ($isSelf): ?>
        <!-- ================= PERSONAL PROFILE MODE ================= -->
        <?php if ($feedback): ?>
            <script nonce="<?= CSP_NONCE; ?>">
                if (typeof showToast === 'function') {
                    showToast("<?= addslashes($feedback['message']); ?>", "<?= $feedback['type']; ?>");
                }
            </script>
            <div class="alert alert-<?= $feedback['type'] === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show mb-4" role="alert">
                <?= htmlspecialchars($feedback['message']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Hero Banner Partial -->
        <?php include(__DIR__ . '/profile/hero_banner.php'); ?>

        <!-- 3-Column Studio Grid -->
        <div class="sp-studio-grid">
            <div class="sp-col">
                <?php include(__DIR__ . '/profile/overview_card.php'); ?>
            </div>
            <div class="sp-col">
                <?php include(__DIR__ . '/profile/edit_profile_form.php'); ?>
            </div>
            <div class="sp-col">
                <?php include(__DIR__ . '/profile/security_card.php'); ?>
                <?php include(__DIR__ . '/profile/permissions_card.php'); ?>
            </div>
        </div>

    <?php else: ?>
        <!-- ================= HR DOSSIER MODE ================= -->
        <!-- Top Back & Export Actions Partial -->
        <?php include(__DIR__ . '/dossier/header_actions.php'); ?>

        <!-- Hero Dossier Banner Partial -->
        <?php include(__DIR__ . '/dossier/hero_dossier.php'); ?>

        <!-- KPI Summary Cards Partial -->
        <?php include(__DIR__ . '/dossier/kpi_dossier.php'); ?>

        <!-- Details Grid Partial -->
        <?php include(__DIR__ . '/dossier/details_grid.php'); ?>

        <script nonce="<?= CSP_NONCE; ?>">
        document.getElementById('btnBackToStaffList')?.addEventListener('click', (e) => {
            e.preventDefault();
            if (typeof loadModule === 'function') loadModule('settings/staff_management.php', null);
            else window.location.href = 'staff-management';
        });
        </script>
    <?php endif; ?>
</div>

<script nonce="<?= CSP_NONCE; ?>" src="assets/js/staff_profile.js?v=<?= getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
