<?php
/**
 * System Backups & Recovery Controller
 * ScholarAIMS Enterprise Management (Modularized - optimized.md Architecture)
 */

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/BackupService.php');

$backupAllowedRoles = ['super_admin'];
requireLogin($_SERVER['REQUEST_URI'] ?? null);

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $backupAllowedRoles, true)) {
    http_response_code(403);
    echo "<div class='container-fluid py-5 text-center'>
            <i class='ti ti-lock fs-1 text-danger mb-3'></i>
            <h3>Access Denied</h3>
            <p class='text-muted'>Only System Administrators can manage database and system backups.</p>
          </div>";
    exit;
}

BackupService::assertSingleInstitutionInstallation($conn);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

function backupPctClass($value) {
    return BackupService::backupPctClass($value);
}

if (isset($_GET['action'])) {
    $userContext = [
        'csrf_token'     => $csrfToken,
        'institution_id' => (int)($_SESSION['institution_id'] ?? 0),
        'email'          => (string)($_SESSION['email'] ?? '')
    ];
    BackupService::handleAction($conn, (string)$_GET['action'], array_merge($_GET, $_POST), $userContext);
}

$overviewData = BackupService::getBackupOverviewData($conn, $_GET);
extract($overviewData);
?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
<link rel="stylesheet" href="assets/css/system_backups.css?v=<?= getAssetVersion() . '_' . filemtime(__DIR__ . '/assets/css/system_backups.css') ?>">

<script nonce="<?= CSP_NONCE ?>">
    window.BACKUP_CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
</script>

<div class="sa-module-page backup-page">
    <?php include('views/settings/backups/backup_header.php'); ?>
    <?php include('views/settings/backups/backup_banner.php'); ?>
    <?php include('views/settings/backups/backup_cards.php'); ?>
    <?php include('views/settings/backups/backup_table.php'); ?>
    <?php include('views/settings/backups/backup_modals.php'); ?>
</div>

<script src="assets/js/system_backups.js?v=<?= getAssetVersion() . '_' . filemtime(__DIR__ . '/assets/js/system_backups.js') ?>" nonce="<?= CSP_NONCE ?>"></script>
