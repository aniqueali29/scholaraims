<?php
/**
 * View Partial: System Backups Main Cards (Google Drive + Auto Scheduler)
 */
?>
<div class="row g-4 mb-4">

    <!-- Google Drive Backup Card -->
    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100 backup-card">
            <div class="card-body p-4 d-flex flex-column">
                <!-- Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="d-flex align-items-center gap-2">
                        <div class="rounded-3 d-flex align-items-center justify-content-center backup-drive-icon-wrap">
                            <i class="fab fa-google-drive backup-drive-icon"></i>
                        </div>
                        <span class="fw-bold text-dark backup-section-title">Google Drive Backup</span>
                    </div>
                    <?php if (!empty($settings['gdrive_connected'])): ?>
                        <span class="badge rounded-pill px-3 py-1 backup-drive-connected">● Connected</span>
                    <?php else: ?>
                        <span class="badge rounded-pill px-3 py-1 backup-drive-disconnected">Not Connected</span>
                    <?php endif; ?>
                </div>

                <!-- Body -->
                <div class="flex-grow-1">
                    <?php if (!empty($settings['gdrive_connected'])): ?>
                        <div class="p-3 rounded-3 mb-3 backup-drive-account">
                            <div class="fw-semibold text-dark mb-2 backup-body-small"><?= htmlspecialchars($settings['gdrive_email']) ?></div>
                            <div class="d-flex justify-content-between align-items-center mb-2 backup-muted-row">
                                <span><?= $availableFormatted ?> available of <?= $totalFormatted ?></span>
                                <span><?= $quotaPercent ?>% used</span>
                            </div>
                            <div class="rounded-pill overflow-hidden backup-quota-track">
                                <div class="rounded-pill backup-quota-fill <?= backupPctClass($quotaPercent) ?> <?= $quotaPercent > 90 ? 'backup-quota-danger' : 'backup-quota-ok' ?>"></div>
                            </div>
                        </div>
                    <?php else: ?>
                        <p class="text-muted mb-3 backup-copy">Connect your Google Drive account to automatically mirror encrypted backup archives to the cloud with 15 GB free storage.</p>
                        <div class="backup-oauth-box mb-3">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                <span class="backup-oauth-label">Authorized redirect URI</span>
                                <button type="button" class="btn btn-sm btn-light border backup-copy-uri-btn js-copy-oauth-uri" data-uri="<?= htmlspecialchars($gdriveRedirectUri ?? '') ?>">
                                    <i class="ti ti-copy me-1"></i>Copy
                                </button>
                            </div>
                            <code class="backup-oauth-uri"><?= htmlspecialchars($gdriveRedirectUri ?? '') ?></code>
                            <div class="backup-oauth-help">Add this exact URI in Google Cloud Console before connecting.</div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Footer -->
                <?php if (!empty($settings['gdrive_connected'])): ?>
                    <div class="d-flex justify-content-between align-items-center pt-3 backup-card-footerline">
                        <span class="text-muted backup-meta-text"><i class="ti ti-lock me-1 backup-primary-text"></i>Encrypted via <code>drive.file</code> scope</span>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-light border px-3 js-open-api-config backup-small-btn">
                                <i class="ti ti-key me-1"></i>API Keys
                            </button>
                            <form action="system_backups.php?action=disconnect_gdrive" method="POST" class="d-inline js-confirm-disconnect-gdrive" data-ajax-self>
                                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                <button type="submit" class="btn btn-sm btn-light border px-3 backup-small-btn backup-danger-text">Disconnect</button>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="d-flex gap-2 mt-auto pt-3 backup-card-footerline">
                        <a href="<?= htmlspecialchars($gdriveConnectUrl ?? 'system-backups?action=connect_gdrive') ?>" class="btn flex-grow-1 d-flex align-items-center justify-content-center gap-2 backup-connect-btn">
                            <i class="fab fa-google"></i> Connect Google Drive
                        </a>
                        <button type="button" class="btn btn-light border js-open-api-config backup-icon-btn" title="Configure API Credentials">
                            <i class="ti ti-key"></i>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Auto Backup Scheduler Card -->
    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100 backup-card">
            <div class="card-body p-4 d-flex flex-column">
                <form action="system_backups.php?action=save_settings" method="POST" class="d-flex flex-column h-100">
                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

                    <!-- Header -->
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div class="d-flex align-items-center gap-2">
                            <div class="rounded-3 d-flex align-items-center justify-content-center backup-settings-icon-wrap">
                                <i class="ti ti-settings backup-settings-icon"></i>
                            </div>
                            <span class="fw-bold text-dark backup-section-title">Automatic Configuration</span>
                        </div>
                        <span class="badge rounded-pill px-3 py-1 <?= !empty($settings['enabled']) ? 'backup-smart-badge' : 'backup-drive-disconnected' ?>">
                            <?= !empty($settings['enabled']) ? 'Smart Trigger Active' : 'Scheduler Paused' ?>
                        </span>
                    </div>

                    <!-- Fields -->
                    <div class="row g-3 mb-3 flex-grow-1">
                        <div class="col-12 col-sm-6">
                            <label for="preferredTimeSelect" class="form-label fw-medium backup-form-label">Preferred Run Time</label>
                            <select id="preferredTimeSelect" name="preferred_time" class="form-select shadow-none backup-select">
                                <option value="00:00" <?= ($settings['preferred_time'] ?? '') === '00:00' ? 'selected' : '' ?>>12:00 AM (Midnight)</option>
                                <option value="02:00" <?= ($settings['preferred_time'] ?? '') === '02:00' ? 'selected' : '' ?>>02:00 AM</option>
                                <option value="04:00" <?= ($settings['preferred_time'] ?? '') === '04:00' ? 'selected' : '' ?>>04:00 AM</option>
                                <option value="06:00" <?= ($settings['preferred_time'] ?? '') === '06:00' ? 'selected' : '' ?>>06:00 AM</option>
                                <option value="12:00" <?= ($settings['preferred_time'] ?? '') === '12:00' ? 'selected' : '' ?>>12:00 PM (Noon)</option>
                                <option value="18:00" <?= ($settings['preferred_time'] ?? '') === '18:00' ? 'selected' : '' ?>>06:00 PM (Evening)</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="retentionSelect" class="form-label fw-medium backup-form-label">Retention Policy</label>
                            <select id="retentionSelect" name="retention_daily" class="form-select shadow-none backup-select">
                                <option value="7" <?= ($settings['retention_daily'] ?? 7) == 7 ? 'selected' : '' ?>>Keep Last 7 Days</option>
                                <option value="14" <?= ($settings['retention_daily'] ?? 7) == 14 ? 'selected' : '' ?>>Keep Last 14 Days</option>
                                <option value="30" <?= ($settings['retention_daily'] ?? 7) == 30 ? 'selected' : '' ?>>Keep Last 30 Days</option>
                                <option value="60" <?= ($settings['retention_daily'] ?? 7) == 60 ? 'selected' : '' ?>>Keep Last 60 Days</option>
                                <option value="90" <?= ($settings['retention_daily'] ?? 7) == 90 ? 'selected' : '' ?>>Keep Last 90 Days</option>
                            </select>
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="d-flex justify-content-between align-items-center pt-3 backup-card-footerline">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" name="enabled" value="1" id="autoBackupSwitch" <?= !empty($settings['enabled']) ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold text-dark backup-switch-label" for="autoBackupSwitch">Enable Auto Scheduler</label>
                        </div>
                        <button type="submit" class="btn px-4 backup-save-btn">
                            Save Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
