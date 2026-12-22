<header class="backup-heading">
    <div>
        <h2>System backups</h2>
        <p>Schedule daily backups, manage cloud storage and recover your data.</p>
    </div>
<div class="backup-header-actions">
    <div class="dropdown backup-tools-dropdown">
        <button type="button" class="btn btn-outline-primary text-nowrap dropdown-toggle" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
            <i class="ti ti-tool me-2"></i>Backup tools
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
    <button type="button" class="btn btn-primary text-nowrap js-trigger-backup backup-primary-btn backup-run-btn">
        <i class="ti ti-player-play me-2" id="backup-icon"></i>
        <span id="backup-btn-text">Back up now</span>
    </button>
</div>
</header>
