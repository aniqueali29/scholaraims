<?php
/**
 * View Partial: System Backups Console Table (Archives + Audit Logs)
 */
$activeTab = in_array(($activeTab ?? 'archives'), ['archives', 'audit'], true) ? $activeTab : 'archives';
$archiveLastId = (int)($archiveLastId ?? 0);
$archiveLastJobId = (int)($archiveLastJobId ?? 0);
$archiveHasNext = !empty($archiveHasNext);
$auditLastId = (int)($auditLastId ?? 0);
$auditLastJobId = (int)($auditLastJobId ?? 0);
$auditHasNext = !empty($auditHasNext);
$perPage = (int)($perPage ?? 50);
$search = trim((string)($search ?? ''));
$searchQuery = $search !== '' ? '&search=' . rawurlencode($search) : '';
?>
<div class="card border-0 shadow-sm backup-console-card">
    <div class="card-header bg-white py-3 px-4 backup-console-header">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div class="d-flex align-items-center gap-3 flex-wrap backup-console-nav">
                <span class="fw-bold text-dark backup-section-title">Backup Console</span>
                <ul class="nav p-1 rounded-pill gap-1 backup-tabs" id="backupConsoleTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?= $activeTab === 'archives' ? 'active' : '' ?> rounded-pill fw-semibold text-nowrap backup-tab-btn" id="tab-archives" data-bs-toggle="pill" data-bs-target="#pane-archives" type="button" role="tab" aria-selected="<?= $activeTab === 'archives' ? 'true' : 'false' ?>">
                            <i class="ti ti-archive me-1"></i>Backup Archives
                            <span class="badge rounded-pill ms-1 backup-tab-badge-active"><?= count($archiveJobs) ?></span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?= $activeTab === 'audit' ? 'active' : '' ?> rounded-pill fw-semibold text-nowrap backup-tab-btn" id="tab-audit" data-bs-toggle="pill" data-bs-target="#pane-audit" type="button" role="tab" aria-selected="<?= $activeTab === 'audit' ? 'true' : 'false' ?>">
                            <i class="ti ti-history me-1"></i>Audit Logs
                            <span class="badge rounded-pill ms-1 backup-tab-badge-muted"><?= count($auditJobs) ?></span>
                        </button>
                    </li>
                </ul>
            </div>
            <div class="d-flex align-items-center gap-2 backup-console-tools">
                <div class="d-flex align-items-center backup-log-search position-relative">
                    <i class="ti ti-search text-muted me-2 backup-search-icon"></i>
                    <input type="search" id="logSearchInput" class="border-0 bg-transparent shadow-none w-100 js-filter-backup-logs backup-search-input" value="<?= htmlspecialchars($search, ENT_QUOTES) ?>" placeholder="Search archives &amp; logs..." aria-label="Search archives and logs" autocomplete="off" data-search-enhancer="false">
                </div>
                <button type="button" class="btn btn-light border js-refresh-backups backup-refresh-btn">
                    <i class="ti ti-refresh me-1"></i>Refresh
                </button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="tab-content" id="backupConsoleTabContent">
            
            <!-- TAB 1: BACKUP ARCHIVES -->
            <div class="tab-pane fade <?= $activeTab === 'archives' ? 'show active' : '' ?>" id="pane-archives" role="tabpanel">
                <div class="table-responsive w-100 backup-table-wrap">
                    <table class="table table-hover align-middle mb-0 backup-table">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-4 py-3 text-muted text-uppercase text-nowrap backup-th">Archive Container</th>
                                <th class="py-3 text-muted text-uppercase text-nowrap backup-th">Stage / Status</th>
                                <th class="py-3 text-muted text-uppercase text-nowrap backup-th">File Size</th>
                                <th class="py-3 text-muted text-uppercase text-nowrap backup-th">SHA-256 Checksum</th>
                                <th class="py-3 text-muted text-uppercase text-nowrap backup-th">Cloud Status</th>
                                <th class="py-3 text-muted text-uppercase text-nowrap backup-th">Timestamp</th>
                                <th class="text-end pe-4 py-3 text-muted text-uppercase text-nowrap backup-th">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($archiveJobs)): ?>
                                <tr class="backup-empty-row">
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        <i class="ti ti-box fs-1 mb-3 text-secondary opacity-50"></i>
                                        <p class="mb-0 fw-semibold">No backup archives available.</p>
                                        <small>Click "Backup Now" above to create an encrypted backup snapshot.</small>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($archiveJobs as $j): ?>
                                    <tr>
                                        <td class="ps-4 py-3 text-nowrap" data-label="Archive">
                                            <div class="d-flex align-items-center">
                                                <div class="me-2 fs-4 text-primary">
                                                    <i class="ti ti-shield-lock"></i>
                                                </div>
                                                <div class="backup-min-cell">
                                                    <div class="fw-bold text-dark font-monospace text-truncate backup-file-name" title="<?= htmlspecialchars($j['file_path']) ?>">
                                                        <?= htmlspecialchars(basename($j['file_path'])) ?>
                                                    </div>
                                                    <small class="text-muted backup-file-type">Type: <?= htmlspecialchars(strtoupper($j['type'] ?? '')) ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-3 text-nowrap" data-label="Status">
                                            <?php if ($j['status'] === 'completed'): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill backup-status-badge"><i class="ti ti-circle-check me-1"></i> Completed</span>
                                            <?php elseif ($j['status'] === 'running'): ?>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill backup-status-badge"><i class="ti ti-loader icon-spin me-1"></i> <?= htmlspecialchars($j['current_stage']) ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-danger-subtle text-danger rounded-pill backup-status-badge">Failed</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3 fw-semibold text-dark text-nowrap backup-body-small" data-label="File size">
                                            <?= $j['file_size'] > 0 ? BackupHelper::formatBytes($j['file_size']) : '—' ?>
                                        </td>
                                        <td class="py-3 font-monospace small text-muted text-nowrap backup-meta-text" data-label="Checksum">
                                            <?php if (!empty($j['checksum_sha256'])): ?>
                                                <span title="<?= htmlspecialchars($j['checksum_sha256']) ?>" class="js-copy-checksum backup-clickable" data-checksum="<?= htmlspecialchars($j['checksum_sha256'], ENT_QUOTES) ?>">
                                                    <?= htmlspecialchars(substr($j['checksum_sha256'], 0, 14)) ?>...
                                                    <i class="ti ti-copy ms-1 text-primary"></i>
                                                </span>
                                            <?php else: ?>
                                                —
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3 text-nowrap" data-label="Cloud">
                                            <?php if (!empty($j['drive_file_id'])): ?>
                                                <span class="badge bg-success-subtle text-success rounded-pill backup-status-badge"><i class="ti ti-brand-google-drive me-1"></i> Mirrored</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-muted border rounded-pill backup-status-badge">Local Only</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3 text-muted small text-nowrap backup-meta-text" data-label="Created">
                                            <?= date('d M Y, h:i A', strtotime($j['created_at'])) ?>
                                        </td>
                                        <td class="text-end pe-4 py-3 text-nowrap backup-actions-cell" data-label="Actions">
                                            <?php if (!empty($j['file_path'])): ?>
                                                <?php $downloadToken = hash('sha256', basename($j['file_path']) . $csrfToken . SecurityHelper::getEncryptionKey()); ?>
                                                <div class="dropdown d-inline-block">
                                                    <button class="btn btn-sm btn-light border-0 rounded-circle p-0 backup-action-dot" 
                                                            type="button" 
                                                            data-bs-toggle="dropdown" 
                                                            data-bs-popper-config='{"strategy":"fixed"}'
                                                            aria-expanded="false" 
                                                            title="Actions">
                                                        <i class="ti ti-dots-vertical text-secondary fs-5 backup-valign-middle"></i>
                                                    </button>
                                                    <ul class="dropdown-menu dropdown-menu-end shadow border-0 py-2 backup-action-menu">
                                                        <li>
                                                            <button class="dropdown-item py-2 px-3 fw-medium text-dark d-flex align-items-center js-restore-backup"
                                                                    data-file="<?= htmlspecialchars($j['file_path'], ENT_QUOTES) ?>">
                                                                <i class="ti ti-rotate-clockwise text-success me-2 fs-5"></i>
                                                                Restore Snapshot
                                                            </button>
                                                        </li>
                                                        <li>
                                                            <form method="POST" action="system_backups.php?action=download" target="backupArchiveDownloadFrame" class="m-0">
                                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
                                                                <input type="hidden" name="file" value="<?= htmlspecialchars($j['file_path'], ENT_QUOTES) ?>">
                                                                <input type="hidden" name="token" value="<?= htmlspecialchars($downloadToken, ENT_QUOTES) ?>">
                                                                <button type="submit" class="dropdown-item py-2 px-3 fw-medium text-dark d-flex align-items-center">
                                                                    <i class="ti ti-download text-primary me-2 fs-5"></i>
                                                                    Download Archive
                                                                </button>
                                                            </form>
                                                        </li>
                                                        <li><hr class="dropdown-divider my-1 text-muted opacity-25"></li>
                                                        <li>
                                                            <button class="dropdown-item py-2 px-3 fw-medium text-danger d-flex align-items-center js-delete-backup"
                                                                    data-file="<?= htmlspecialchars($j['file_path'], ENT_QUOTES) ?>">
                                                                <i class="ti ti-trash text-danger me-2 fs-5"></i>
                                                                Delete Archive
                                                            </button>
                                                        </li>
                                                    </ul>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <!-- Archives Pagination Footer -->
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center px-4 py-3 gap-2 backup-card-footerline">
                    <span class="text-muted backup-meta-text" id="archives-pagination-info">
                        Showing <strong><?= count($archiveJobs) ?></strong> archive entries<?php if ($archiveLastId > 0): ?> <span class="backup-muted-light">(after ID #<?= (int)$archiveLastId ?>)</span><?php endif; ?>
                    </span>
                    <div class="d-flex align-items-center gap-2">
                        <?php if ($archiveLastId > 0): ?>
                            <button type="button" class="btn btn-sm btn-light border backup-small-btn js-backup-page" data-backup-url="system-backups?tab=archives&per_page=<?= $perPage ?><?= $searchQuery ?>">
                                <i class="ti ti-arrow-left me-1"></i>First Page
                            </button>
                        <?php endif; ?>
                        <?php if ($archiveHasNext && $archiveLastJobId > 0): ?>
                            <button type="button" class="btn btn-sm backup-small-btn backup-primary-btn js-backup-page" data-backup-url="system-backups?tab=archives&archive_last_id=<?= $archiveLastJobId ?>&per_page=<?= $perPage ?><?= $searchQuery ?>">
                                Next Page <i class="ti ti-arrow-right ms-1"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- TAB 2: EXECUTION AUDIT LOGS -->
            <div class="tab-pane fade <?= $activeTab === 'audit' ? 'show active' : '' ?>" id="pane-audit" role="tabpanel">
                <div class="table-responsive w-100 backup-table-wrap">
                    <table class="table table-hover align-middle mb-0 backup-table">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-4 py-3 text-muted text-uppercase text-nowrap backup-th">Job Token / Event</th>
                                <th class="py-3 text-muted text-uppercase text-nowrap backup-th">Trigger Type</th>
                                <th class="py-3 text-muted text-uppercase text-nowrap backup-th">Current Stage</th>
                                <th class="py-3 text-muted text-uppercase text-nowrap backup-th">Progress</th>
                                <th class="py-3 text-muted text-uppercase text-nowrap backup-th">Status</th>
                                <th class="py-3 text-muted text-uppercase text-nowrap backup-th">Timestamp</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($auditJobs)): ?>
                                <tr class="backup-empty-row">
                                    <td colspan="6" class="text-center py-5 text-muted">
                                        <i class="ti ti-history fs-1 mb-3 text-secondary opacity-50"></i>
                                        <p class="mb-0 fw-semibold">No audit logs available.</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($auditJobs as $a): ?>
                                    <tr>
                                        <td class="ps-4 py-3 text-nowrap" data-label="Job">
                                            <div class="d-flex align-items-center">
                                                <div class="me-2 fs-5 text-secondary">
                                                    <i class="ti ti-activity"></i>
                                                </div>
                                                <div>
                                                    <div class="fw-bold text-dark small font-monospace">
                                                        <?= htmlspecialchars($a['job_token'] ?? 'SYSTEM_EVENT') ?>
                                                    </div>
                                                    <small class="text-muted backup-audit-file">
                                                        <?= !empty($a['file_path']) ? htmlspecialchars(basename($a['file_path'])) : 'System Snapshot Pipeline' ?>
                                                    </small>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-3 text-nowrap" data-label="Trigger">
                                            <span class="badge bg-light text-dark border rounded-pill backup-status-badge backup-audit-badge">
                                                <i class="ti ti-bolt me-1 text-warning"></i><?= strtoupper(htmlspecialchars($a['type'] ?? 'daily')) ?>
                                            </span>
                                        </td>
                                        <td class="py-3 text-nowrap" data-label="Stage">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill backup-status-badge backup-audit-badge">
                                                <?= htmlspecialchars($a['current_stage'] ?? 'completed') ?>
                                            </span>
                                        </td>
                                        <td class="py-3 text-nowrap backup-progress-cell" data-label="Progress">
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="progress flex-grow-1 backup-progress-mini">
                                                    <div class="progress-bar bg-success backup-pct-<?= max(0, min(100, (int)round($a['progress'] ?? 100))) ?>"></div>
                                                </div>
                                                <small class="fw-bold text-muted backup-progress-label"><?= intval($a['progress'] ?? 100) ?>%</small>
                                            </div>
                                        </td>
                                        <td class="py-3 text-nowrap" data-label="Status">
                                            <?php if (($a['status'] ?? '') === 'completed'): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill backup-status-badge backup-audit-badge">
                                                    <i class="ti ti-check me-1"></i>Completed
                                                </span>
                                            <?php elseif (($a['status'] ?? '') === 'failed'): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill backup-status-badge backup-audit-badge">
                                                    <i class="ti ti-alert-triangle me-1"></i>Failed
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill backup-status-badge backup-audit-badge">
                                                    <i class="ti ti-loader icon-spin me-1"></i>In Progress
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3 text-muted small text-nowrap backup-file-type" data-label="Created">
                                            <?= date('d M Y, h:i A', strtotime($a['created_at'])) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <!-- Audit Logs Pagination Footer -->
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center p-3 border-top bg-light-subtle gap-2">
                    <div class="small text-muted" id="audit-pagination-info">
                        Showing <strong><?= count($auditJobs) ?></strong> audit log entries <?= $auditLastId > 0 ? "(after ID #{$auditLastId})" : "" ?>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <?php if ($auditLastId > 0): ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 backup-small-btn js-backup-page" data-backup-url="system-backups?tab=audit&per_page=<?= $perPage ?><?= $searchQuery ?>">
                                <i class="ti ti-arrow-left me-1"></i> First Page
                            </button>
                        <?php endif; ?>
                        <?php if ($auditHasNext && $auditLastJobId > 0): ?>
                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 backup-small-btn backup-primary-btn js-backup-page" data-backup-url="system-backups?tab=audit&audit_last_id=<?= $auditLastJobId ?>&per_page=<?= $perPage ?><?= $searchQuery ?>">
                                Next Page <i class="ti ti-arrow-right ms-1"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
<iframe name="backupArchiveDownloadFrame" class="d-none" title="Backup archive download"></iframe>
