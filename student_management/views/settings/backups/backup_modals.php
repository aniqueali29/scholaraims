<?php
/**
 * View Partial: System Backups Modals
 */
?>

<!-- 1. Google Drive API Credentials Modal -->
<div class="modal fade" id="gdriveApiModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow backup-modal-card">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-dark"><i class="ti ti-key text-primary me-2"></i>Google Drive API Credentials</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="system_backups.php?action=save_gdrive_credentials" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <div class="modal-body py-3">
                    <p class="text-muted small mb-3">If hosting ScholarAIMS on a custom domain, enter your institution's Google OAuth Client ID & Secret from Google Cloud Console.</p>
                    <div class="backup-oauth-box mb-3">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <span class="backup-oauth-label">Authorized redirect URI</span>
                            <button type="button" class="btn btn-sm btn-light border backup-copy-uri-btn js-copy-oauth-uri" data-uri="<?= htmlspecialchars($gdriveRedirectUri ?? '') ?>">
                                <i class="ti ti-copy me-1"></i>Copy
                            </button>
                        </div>
                        <code class="backup-oauth-uri"><?= htmlspecialchars($gdriveRedirectUri ?? '') ?></code>
                        <div class="backup-oauth-help">Paste this exact value into the OAuth client in Google Cloud Console.</div>
                    </div>
                    <div class="mb-3">
                        <label for="gdriveClientIdInput" class="form-label small fw-bold text-dark">Google Client ID</label>
                        <input id="gdriveClientIdInput" type="text" name="gdrive_client_id" class="form-control rounded-3" placeholder="xxxxxx.apps.googleusercontent.com" value="<?= htmlspecialchars($settings['gdrive_client_id'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label for="gdriveClientSecretInput" class="form-label small fw-bold text-dark">Google Client Secret</label>
                        <input id="gdriveClientSecretInput" type="password" name="gdrive_client_secret" class="form-control rounded-3" placeholder="Enter Client Secret" value="">
                        <small class="text-muted backup-progress-label">Leave empty to keep existing encrypted secret.</small>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 backup-primary-btn">Save API Keys</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 2. Enterprise System Restore Progress Modal -->
<div class="modal fade" id="restoreProgressModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg backup-progress-modal-card">
            <div class="modal-header border-0 bg-light py-3 px-4">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center mb-0">
                    <i class="ti ti-rotate-clockwise text-primary me-2 fs-4"></i>
                    <span>System Recovery Console</span>
                </h5>
            </div>
            <div class="modal-body p-4">
                <div class="text-center mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center mb-3 bg-primary-subtle text-primary rounded-circle backup-modal-icon-wrap">
                        <i class="ti ti-rotate-clockwise icon-spin fa-2x text-primary" id="restore-main-icon"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1">Restoring System Snapshot</h6>
                    <small class="text-muted font-monospace" id="restore-target-file">scholaraims-backup.slbackup</small>
                </div>

                <!-- Progress Bar Container -->
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-dark small" id="restore-stage-label">Initializing System Recovery...</span>
                        <span class="fw-bold text-primary small" id="restore-stage-percent">15%</span>
                    </div>
                    <div class="progress backup-progress-track">
                        <div id="restore-progress-bar" 
                             class="progress-bar progress-bar-striped progress-bar-animated bg-primary backup-progress-bar" 
                             role="progressbar" style="width: 15%;">
                        </div>
                    </div>
                </div>

                <!-- Modern Step Checklist -->
                <div class="bg-light rounded-3 p-3 backup-step-box">
                    <div class="d-flex align-items-center mb-2" id="step-row-archive">
                        <i class="ti ti-circle-dot me-2 fs-5 text-primary icon-spin" id="step-icon-archive"></i>
                        <span class="small fw-bold text-dark" id="step-text-archive">Checking archive & cloud mirror</span>
                    </div>
                    <div class="d-flex align-items-center mb-2" id="step-row-decrypt">
                        <i class="ti ti-circle-dashed me-2 fs-5 text-muted" id="step-icon-decrypt"></i>
                        <span class="small text-muted" id="step-text-decrypt">Authenticating HMAC & decrypting container</span>
                    </div>
                    <div class="d-flex align-items-center mb-2" id="step-row-db">
                        <i class="ti ti-circle-dashed me-2 fs-5 text-muted" id="step-icon-db"></i>
                        <span class="small text-muted" id="step-text-db">Restoring database & schema tables</span>
                    </div>
                    <div class="d-flex align-items-center" id="step-row-files">
                        <i class="ti ti-circle-dashed me-2 fs-5 text-muted" id="step-icon-files"></i>
                        <span class="small text-muted" id="step-text-files">Restoring uploads & system state</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 bg-light py-3 px-4 d-flex justify-content-between align-items-center">
                <small class="text-muted"><i class="ti ti-lock me-1"></i>Do not refresh or close browser</small>
                <button type="button" class="btn btn-secondary rounded-pill px-4" id="restore-modal-close-btn" data-bs-dismiss="modal" disabled>Processing...</button>
            </div>
        </div>
    </div>
</div>

<!-- 3. Instant Backup Progress Modal -->
<div class="modal fade" id="instantBackupProgressModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg backup-progress-modal-card">
            <div class="modal-header border-0 bg-light py-3 px-4">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center mb-0">
                    <i class="ti ti-shield-lock text-primary me-2 fs-4"></i>
                    <span>Backup Pipeline Console</span>
                </h5>
            </div>
            <div class="modal-body p-4 text-center">
                <div class="d-inline-flex align-items-center justify-content-center mb-3 bg-primary-subtle text-primary rounded-circle backup-modal-icon-wrap">
                    <i class="ti ti-player-play icon-spin fa-2x text-primary" id="backup-main-icon"></i>
                </div>
                <h6 class="fw-bold text-dark mb-1">Creating Encrypted System Snapshot</h6>
                <small class="text-muted font-monospace mb-4 d-block">Generating AES-256 HMAC Encrypted Archive</small>

                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-dark small" id="backup-stage-label">Dumping Database Schema & Records...</span>
                        <span class="fw-bold text-primary small" id="backup-stage-percent">15%</span>
                    </div>
                    <div class="progress backup-progress-track">
                        <div id="backup-progress-bar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary backup-progress-bar" role="progressbar" style="width: 15%;"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 bg-light py-3 px-4 d-flex justify-content-between align-items-center">
                <small class="text-muted"><i class="ti ti-shield-check me-1"></i>SHA-256 Verification Enforced</small>
                <button type="button" class="btn btn-secondary rounded-pill px-4" id="backup-modal-close-btn" data-bs-dismiss="modal" disabled>Processing...</button>
            </div>
        </div>
    </div>
</div>

<!-- 4. Smart Scheduler Info Modal -->
<div class="modal fade" id="smartSchedulerInfoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg backup-progress-modal-card">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-dark"><i class="ti ti-clock text-primary me-2"></i>Smart Trigger Engine Configuration</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3">
                <div class="p-3 bg-light rounded-3 mb-3 border">
                    <h6 class="fw-bold text-dark mb-1"><i class="ti ti-bolt text-warning me-2"></i>Automated Backup Triggering</h6>
                    <p class="text-muted small mb-0">ScholarAIMS checks the scheduler during admin portal activity and creates one daily backup after your Preferred Run Time. For unattended servers, run <code>php cron/backup_scheduler.php</code> every 15-30 minutes.</p>
                </div>
                <ul class="list-group list-group-flush border-0 small">
                    <li class="list-group-item border-0 px-0 d-flex align-items-center"><i class="ti ti-check text-success me-2 fs-5"></i>Automated Retention Policy Enforcement</li>
                    <li class="list-group-item border-0 px-0 d-flex align-items-center"><i class="ti ti-check text-success me-2 fs-5"></i>Google Drive Auto-Mirroring on Connection</li>
                    <li class="list-group-item border-0 px-0 d-flex align-items-center"><i class="ti ti-check text-success me-2 fs-5"></i>HMAC-SHA256 Encrypted Container Verification</li>
                </ul>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-dismiss="modal">Got It</button>
            </div>
        </div>
    </div>
</div>
