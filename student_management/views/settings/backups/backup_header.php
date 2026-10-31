<?php
/**
 * View Partial: System Backups Header
 */
require_once __DIR__ . '/../../layout/page_header.php';

ob_start();
?>
<div class="d-flex flex-wrap flex-md-nowrap gap-2 align-items-center backup-header-actions">
    <div class="dropdown">
        <button type="button" class="btn btn-outline-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm dropdown-toggle" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" style="min-width: 140px;">
            <i class="ti ti-tool me-2"></i>Backup Tools
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm backup-tools-menu">
            <li>
                <button type="button" class="dropdown-item js-open-cron-modal">
                    <i class="ti ti-clock me-2"></i>Smart Scheduler
                </button>
            </li>
            <li>
                <button type="button" class="dropdown-item js-upload-backup-trigger">
                    <i class="ti ti-upload me-2"></i>Upload Restore
                </button>
            </li>
            <li><hr class="dropdown-divider"></li>
            <li>
                <form method="POST" action="system_backups.php?action=download_recovery_key" class="m-0" data-ajax-self>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES) ?>">
                    <button type="submit" class="dropdown-item">
                        <i class="ti ti-key me-2"></i>Recovery Key
                    </button>
                </form>
            </li>
        </ul>
    </div>
    <input type="file" class="d-none js-upload-backup-input" accept=".slbackup">
    <button type="button" class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm js-trigger-backup backup-primary-btn backup-run-btn" style="min-width: 120px;">
        <i class="ti ti-player-play me-2" id="backup-icon"></i>
        <span id="backup-btn-text">Backup Now</span>
    </button>
</div>
<?php
$backupHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'ti ti-database-export',
    'title' => 'System Backups & Recovery',
    'subtitle' => 'Automated database snapshots, media archives, and cloud disaster recovery',
    'actions' => $backupHeaderActions,
]);
