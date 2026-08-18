<?php
/**
 * View Partial: System Backups Header
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="ti ti-database-export text-primary page-title-icon"></i>
            System Backups &amp; Recovery
        </h2>
        <p class="text-secondary mb-0">Automated database snapshots, media archives, and cloud disaster recovery</p>
    </div>
    <div class="d-flex flex-wrap flex-md-nowrap gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
        <button type="button" class="btn btn-outline-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm js-open-cron-modal" style="min-width: 120px;">
            <i class="ti ti-clock me-2"></i>Smart Scheduler
        </button>
        <button type="button" class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm js-trigger-backup backup-primary-btn backup-run-btn" style="min-width: 120px;">
            <i class="ti ti-player-play me-2" id="backup-icon"></i>
            <span id="backup-btn-text">Backup Now</span>
        </button>
    </div>
</div>
