<?php
/**
 * View Partial: System Backups Main Cards (Google Drive + Auto Scheduler)
 */
?>
<div class="backup-settings-grid mb-4">

    <!-- Google Drive Card -->
    <div class="backup-settings-panel">
        <div class="card border-0 shadow-sm h-100 backup-card">
            <div class="card-body p-4 d-flex flex-column">
                <!-- Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="d-flex align-items-center gap-2">
                        <div class="rounded-3 d-flex align-items-center justify-content-center backup-drive-icon-wrap">
                            <i class="ti ti-brand-google-drive backup-drive-icon"></i>
                        </div>
                        <span class="fw-bold text-dark backup-section-title">Google Drive</span>
                    </div>
                    <?php if (!empty($settings['gdrive_connected'])): ?>
                        <span class="badge rounded-pill px-3 py-1 backup-drive-connected">Connected</span>
                    <?php else: ?>
                        <span class="badge rounded-pill px-3 py-1 backup-drive-disconnected">Disconnected</span>
                    <?php endif; ?>
                </div>

                <!-- Body -->
                <div class="flex-grow-1">
                    <?php if (!empty($settings['gdrive_connected'])): ?>
                        <div class="p-3 rounded-3 mb-3 backup-drive-account">
                            <div class="fw-semibold text-dark mb-2 backup-body-small"><?= htmlspecialchars($settings['gdrive_email']) ?></div>
                            <?php if ($quotaTotal > 0): ?>
                            <div class="d-flex justify-content-between align-items-center mb-2 backup-muted-row">
                                <span><?= $availableFormatted ?> available of <?= $totalFormatted ?></span>
                                <span><?= $quotaPercent ?>% used</span>
                            </div>
                            <div class="rounded-pill overflow-hidden backup-quota-track">
                                <div class="rounded-pill backup-quota-fill <?= backupPctClass($quotaPercent) ?> <?= $quotaPercent > 90 ? 'backup-quota-danger' : 'backup-quota-ok' ?>"></div>
                            </div>
                            <?php if ($quotaUsed >= $quotaTotal): ?>
                                <p class="text-danger mt-2 mb-0 fw-semibold">Drive storage is full. Free up space before the next upload.</p>
                            <?php endif; ?>
                            <?php else: ?>
                                <p class="text-muted mb-0">Drive storage information is unavailable.</p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted mb-3 backup-copy">Connect Google Drive to store a cloud copy of your encrypted backups.</p>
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
                    <div class="d-flex justify-content-between align-items-center pt-3 backup-card-footerline backup-drive-footer">
                        <span class="text-muted backup-meta-text"><i class="ti ti-lock me-1 backup-primary-text"></i>Access scope · <code>drive.file</code></span>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-light border px-3 js-open-api-config backup-small-btn">
                                <i class="ti ti-key me-1"></i><span>API Keys</span>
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
                            <i class="ti ti-brand-google"></i> Connect Google Drive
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
    <div class="backup-settings-panel">
        <div class="card border-0 shadow-sm h-100 backup-card">
            <div class="card-body p-4 d-flex flex-column">
                <form data-ajax-self id="backupScheduleForm" action="system_backups.php?action=save_settings" method="POST" class="d-flex flex-column h-100">
                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

                    <!-- Header -->
                    <div class="d-flex justify-content-between align-items-center mb-4 backup-scheduler-header">
                        <div class="d-flex align-items-center gap-2">
                            <div class="rounded-3 d-flex align-items-center justify-content-center backup-settings-icon-wrap">
                                <i class="ti ti-settings backup-settings-icon"></i>
                            </div>
                            <span class="fw-bold text-dark backup-section-title">Daily schedule</span>
                        </div>
                        <span class="badge rounded-pill px-3 py-1 <?= !empty($settings['enabled']) ? 'backup-smart-badge' : 'backup-drive-disconnected' ?>">
                            <?= !empty($settings['enabled']) ? 'Enabled' : 'Paused' ?>
                        </span>
                    </div>

                    <!-- Fields -->
                    <div class="row g-3 mb-3 flex-grow-1">
                        <div class="col-12 col-sm-6">
                            <label for="preferredTimeInput" class="form-label fw-medium backup-form-label">Run time</label>
                            <input id="preferredTimeInput" name="preferred_time" type="time" class="form-control shadow-none backup-select backup-time-input"
                                value="<?= htmlspecialchars(preg_match('/^\d{2}:\d{2}$/', (string)($settings['preferred_time'] ?? '')) ? (string)$settings['preferred_time'] : '02:00') ?>"
                                step="60" required>
                            <div class="backup-time-help">Daily after this time on the database server.</div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="retentionSelect" class="form-label fw-medium backup-form-label">Retention</label>
                            <select id="retentionSelect" name="retention_daily" class="form-select shadow-none backup-select">
                                <option value="7" <?= ($settings['retention_daily'] ?? 7) == 7 ? 'selected' : '' ?>>Keep last 7 backups</option>
                                <option value="14" <?= ($settings['retention_daily'] ?? 7) == 14 ? 'selected' : '' ?>>Keep last 14 backups</option>
                                <option value="30" <?= ($settings['retention_daily'] ?? 7) == 30 ? 'selected' : '' ?>>Keep last 30 backups</option>
                                <option value="60" <?= ($settings['retention_daily'] ?? 7) == 60 ? 'selected' : '' ?>>Keep last 60 backups</option>
                                <option value="90" <?= ($settings['retention_daily'] ?? 7) == 90 ? 'selected' : '' ?>>Keep last 90 backups</option>
                            </select>
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="d-flex justify-content-between align-items-center pt-3 backup-card-footerline backup-scheduler-footer">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" name="enabled" value="1" id="autoBackupSwitch" <?= !empty($settings['enabled']) ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold text-dark backup-switch-label" for="autoBackupSwitch">Enable schedule</label>
                        </div>
                        <button type="submit" class="btn px-4 backup-save-btn">
                            Save schedule
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
