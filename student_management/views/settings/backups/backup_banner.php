<?php
/**
 * View Partial: System Backups Health & Protection Status Banner
 */
?>
<div class="card border-0 shadow-sm mb-4 backup-card">
    <div class="card-body px-4 py-3">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-3 flex-shrink-0 d-flex align-items-center justify-content-center backup-status-icon <?= $isProtected ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?>">
                    <i class="ti <?= $isProtected ? 'ti-shield-check' : 'ti-alert-triangle' ?> backup-status-glyph"></i>
                </div>
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                        <span class="fw-bold text-dark backup-section-title"><?= $isProtected ? 'System Protection Active' : 'System Protection Alert' ?></span>
                        <span class="badge rounded-pill px-3 py-1 backup-small-badge <?= $isProtected ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?>">
                            <?= $isProtected ? '● All Systems &amp; Media Protected' : '● Action Required' ?>
                        </span>
                    </div>
                    <p class="text-muted mb-0 backup-helper-text">Smart Backup Engine &nbsp;·&nbsp; AES-256 Encryption &nbsp;·&nbsp; SHA-256 Verification &nbsp;·&nbsp; Google Drive Sync</p>
                </div>
            </div>
            <div class="text-md-end">
                <div class="text-muted text-uppercase fw-semibold mb-1 backup-kicker">Last Successful Run</div>
                <div class="fw-bold text-dark backup-last-run"><?= $lastBackupTime ?></div>
            </div>
        </div>
    </div>
</div>
