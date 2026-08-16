<?php
/**
 * View Partial: System Backups Header
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold text-dark mb-1">
            <i class="ti ti-database-export me-2 backup-primary-text"></i>System Backups &amp; Recovery
        </h3>
        <p class="text-muted small mb-0">Automated database snapshots, media archives, and cloud disaster recovery</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <button type="button" class="btn btn-light border d-flex align-items-center gap-2 px-4 js-open-cron-modal backup-toolbar-btn">
            <i class="ti ti-clock"></i> Smart Scheduler
        </button>
        <button type="button" class="btn d-flex align-items-center gap-2 px-4 shadow-sm js-trigger-backup backup-toolbar-btn backup-primary-btn backup-run-btn">
            <i class="ti ti-player-play" id="backup-icon"></i>
            <span id="backup-btn-text">Backup Now</span>
        </button>
    </div>
</div>
