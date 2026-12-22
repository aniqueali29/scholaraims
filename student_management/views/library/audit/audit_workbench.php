<?php
/**
 * View Partial: Library Stock Audit Workbench / Terminal (Milestone 5)
 * Modernized Premium ScholarAIMS Design System
 */
$s = $sessionDetails['session'];
$items = $sessionDetails['items'];
$progressPct = $sessionDetails['progress_pct'];
$activeFilter = $sessionDetails['filter'];
$isScopedAudit = !empty($sessionDetails['is_scoped_audit']);
$isCompleted = ($s['status'] === 'completed');
$isCancelled = ($s['status'] === 'cancelled');
$isActive = ($s['status'] === 'in_progress');
?>
<div class="mb-4" id="auditWorkbenchContainer" data-initial-filter="<?= htmlspecialchars($activeFilter) ?>" data-session-id="<?= (int)$s['id'] ?>">

    <!-- Top Session Overview & Header Bar -->
    <div class="lib-filter-card p-4 mb-4">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <h4 class="fw-bold text-dark mb-0"><?= htmlspecialchars($s['session_name']) ?></h4>
                    <?php if ($isCompleted): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1 rounded-pill fw-bold">
                            <i class="ti ti-circle-check me-1"></i> Completed & Reconciled
                        </span>
                    <?php elseif ($isCancelled): ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-1 rounded-pill fw-bold">
                            <i class="ti ti-circle-x me-1"></i> Cancelled
                        </span>
                    <?php else: ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-1 rounded-pill fw-bold">
                            <i class="ti ti-activity me-1"></i> In progress
                        </span>
                    <?php endif; ?>
                </div>
                <div class="text-muted small">
                    <span class="me-3"><i class="ti ti-map-pin text-primary me-1"></i> <strong><?= !empty($s['target_rack']) ? htmlspecialchars($s['target_rack']) : 'All Racks' ?></strong></span>
                    <span class="me-3"><i class="ti ti-folder text-info me-1"></i> <strong><?= !empty($s['target_category']) ? htmlspecialchars($s['target_category']) : 'All Categories' ?></strong></span>
                    <span><i class="ti ti-user text-muted me-1"></i> <?= htmlspecialchars($s['created_by']) ?> &bull; <?= date('d M Y, h:i A', strtotime($s['created_at'])) ?></span>
                </div>
            </div>
            
            <?php if ($isActive): ?>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-danger fw-bold rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#cancelAuditModal">
                        <i class="ti ti-x"></i> Cancel Audit
                    </button>
                    <button type="button" class="btn btn-success fw-bold rounded-pill px-4 shadow-sm" data-bs-toggle="modal" data-bs-target="#reconcileModal">
                        <i class="ti ti-checks"></i> Review &amp; Reconcile Live Stock
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <!-- Progress Bar -->
        <div class="p-3 bg-light rounded-3 border mb-3">
            <div class="d-flex justify-content-between align-items-center small mb-1.5">
                <span class="fw-bold text-dark"><i class="ti ti-chart-arrows me-1 text-primary"></i> Verification progress</span>
                <span class="text-primary fw-bold" id="auditProgressText"><?= $progressPct ?>% Verified (<?= (int)$s['total_matched_titles'] ?> / <?= (int)$s['total_expected_books'] ?> Titles Matched)</span>
            </div>
            <div class="progress" style="height: 10px; border-radius: 50px; background: #e2e8f0;">
                <div class="progress-bar bg-primary progress-bar-striped progress-bar-animated" id="auditProgressBar" style="width: <?= $progressPct ?>%; border-radius: 50px;"></div>
            </div>
        </div>

        <!-- Unified KPI Cards -->
        <div class="perf-kpi-row mb-0">
            <!-- 1. Expected Titles -->
            <div class="perf-kpi-card">
                <div class="perf-kpi-header">
                    <span class="perf-kpi-title">Expected Titles</span>
                    <div class="perf-kpi-icon" style="background: rgba(79, 70, 229, 0.1); color: #4f46e5;">
                        <i class="ti ti-books"></i>
                    </div>
                </div>
                <div class="perf-kpi-value" id="kpiExpTitles"><?= (int)$s['total_expected_books'] ?></div>
                <div class="perf-kpi-context">In Target Snapshot</div>
            </div>

            <!-- 2. Scanned Copies -->
            <div class="perf-kpi-card">
                <div class="perf-kpi-header">
                    <span class="perf-kpi-title">Scanned Copies</span>
                    <div class="perf-kpi-icon" style="background: rgba(2, 132, 199, 0.1); color: #0284c7;">
                        <i class="ti ti-scan"></i>
                    </div>
                </div>
                <div class="perf-kpi-value text-primary" id="kpiScannedCopies"><?= (int)$s['total_scanned_copies'] ?></div>
                <div class="perf-kpi-context">Physical Copies Counted</div>
            </div>

            <!-- 3. Matched Titles -->
            <div class="perf-kpi-card">
                <div class="perf-kpi-header">
                    <span class="perf-kpi-title">Matched Titles</span>
                    <div class="perf-kpi-icon" style="background: rgba(5, 150, 105, 0.1); color: #059669;">
                        <i class="ti ti-circle-check"></i>
                    </div>
                </div>
                <div class="perf-kpi-value text-success" id="kpiMatchedTitles"><?= (int)$s['total_matched_titles'] ?></div>
                <div class="perf-kpi-context">Titles with matching counts</div>
            </div>

            <!-- 4. Discrepancies -->
            <div class="perf-kpi-card">
                <div class="perf-kpi-header">
                    <span class="perf-kpi-title">Discrepancies</span>
                    <div class="perf-kpi-icon" style="background: rgba(217, 119, 6, 0.1); color: #d97706;">
                        <i class="ti ti-scale"></i>
                    </div>
                </div>
                <div class="perf-kpi-value text-warning" id="kpiDiscrepancies"><?= (int)$s['total_discrepancies'] ?></div>
                <div class="perf-kpi-context text-warning"><i class="ti ti-alert-triangle"></i> Missing / Surplus / Damaged</div>
            </div>
        </div>
    </div>

    <!-- Live Scanner Terminal (Only when In Progress) -->
    <?php if ($isActive): ?>
        <div class="audit-scanner-box p-4 mb-4">
            <div class="row g-4 align-items-center">
                <div class="col-lg-8">
                    <label class="form-label small fw-bold text-dark mb-2 d-flex justify-content-between align-items-center">
                        <span class="d-flex align-items-center gap-1.5"><i class="ti ti-barcode text-primary fs-5"></i> <span>Barcode or ISBN</span></span>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 rounded-pill small fw-semibold d-inline-flex align-items-center gap-1.5">
                            <span class="scanner-live-dot"></span> Scanner ready
                        </span>
                    </label>
                    <div class="audit-input-group">
                        <i class="ti ti-scan position-absolute text-muted fs-5" style="left: 18px; z-index: 5; pointer-events: none;"></i>
                        <input type="text" id="auditScanBarcodeInput" class="form-control audit-scanner-input font-monospace" placeholder="Scan or enter ISBN" autocomplete="off">
                        <button type="button" class="btn btn-primary audit-scan-btn px-4 fw-bold" id="btnSubmitAuditScan">
                            <i class="ti ti-arrow-down-circle me-1.5"></i> Scan Copy
                        </button>
                    </div>
                    <div class="d-flex align-items-center gap-2 mt-2 text-muted small">
                        <i class="ti ti-info-circle text-primary"></i>
                        <span>Point handheld scanner and pull trigger, or type and press <kbd class="bg-light text-dark border px-1.5 py-0.5 rounded small">Enter ↵</kbd></span>
                    </div>
                </div>
                <div class="col-lg-4">
                    <label class="form-label small fw-bold text-dark mb-2 d-flex align-items-center gap-1.5">
                        <i class="ti ti-notes text-secondary fs-5"></i> <span>Physical Condition Tag</span>
                    </label>
                    <select id="auditScanConditionSelect" class="form-select audit-condition-select">
                        <option value="good" selected>Good Condition (Normal)</option>
                        <option value="damaged">Damaged / Worn Copy</option>
                    </select>
                    <div class="form-text small text-muted mt-2">Flagged copies are logged for library repair or write-off review.</div>
                </div>
            </div>
            <div id="auditLastScanFeedback" class="mt-3 alert alert-success py-2.5 px-3 small fw-bold rounded-3 shadow-xs d-none align-items-center gap-2">
                <i class="ti ti-circle-check fs-5"></i> <span id="auditLastScanFeedbackText"></span>
            </div>
        </div>
    <?php endif; ?>

    <!-- Category Filter Tabs & Items Table -->
    <div class="lib-table-card">
        <div class="lib-table-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="lib-category-pills" id="auditFilterPills">
                <button class="lib-cat-pill <?= ($activeFilter === 'all') ? 'active' : '' ?>" data-filter="all">
                    <i class="ti ti-layout-grid"></i> All Items
                </button>
                <button class="lib-cat-pill <?= ($activeFilter === 'missing') ? 'active' : '' ?>" data-filter="missing">
                    <i class="ti ti-circle-x text-danger"></i> Missing (<span id="tabMissingCount"><?= (int)$s['total_missing_titles'] ?></span>)
                </button>
                <button class="lib-cat-pill <?= ($activeFilter === 'matched') ? 'active' : '' ?>" data-filter="matched">
                    <i class="ti ti-circle-check text-success"></i> Matched (<span id="tabMatchedCount"><?= (int)$s['total_matched_titles'] ?></span>)
                </button>
                <button class="lib-cat-pill <?= ($activeFilter === 'surplus') ? 'active' : '' ?>" data-filter="surplus">
                    <i class="ti ti-plus text-warning"></i> Surplus Copies
                </button>
                <button class="lib-cat-pill <?= ($activeFilter === 'damaged') ? 'active' : '' ?>" data-filter="damaged">
                    <i class="ti ti-alert-triangle text-dark"></i> Damaged
                </button>
            </div>
        </div>

        <!-- Audit Items Table -->
        <div class="table-responsive">
            <table class="lib-table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Book Title</th>
                        <th>ISBN / Code</th>
                        <th class="text-center">Expected Qty</th>
                        <th class="text-center">Scanned Qty</th>
                        <th class="text-center">Discrepancy</th>
                        <th>Status</th>
                        <th class="text-end pe-4">Reconciliation Action</th>
                    </tr>
                </thead>
                <tbody id="auditItemsTableBody">
                        <tr id="auditNoMatches" class="<?= empty($items) ? '' : 'd-none' ?>">
                            <td colspan="8" class="text-center py-5 text-muted">
                                <div class="lib-empty-icon mb-2" style="width: 48px; height: 48px; font-size: 1.5rem;"><i class="ti ti-inbox"></i></div>
                                <h6 class="fw-bold text-dark mb-1">No matching items</h6>
                                <p class="small text-muted mb-0">No audit records match the selected category view.</p>
                            </td>
                        </tr>
                    <?php if (!empty($items)): ?>
                        <?php $rowNum = 1; foreach ($items as $it): 
                            $statusBadgeClass = 'status-pending';
                            if ($it['item_status'] === 'matched') $statusBadgeClass = 'status-in-stock';
                            elseif ($it['item_status'] === 'missing') $statusBadgeClass = 'status-out-of-stock';
                            elseif ($it['item_status'] === 'surplus') $statusBadgeClass = 'status-low-stock';
                            elseif ($it['item_status'] === 'unexpected') $statusBadgeClass = 'status-issued';
                            elseif ($it['item_status'] === 'damaged') $statusBadgeClass = 'status-lost';

                            $diff = (int)$it['discrepancy_qty'];
                            $diffText = ($diff > 0) ? "+$diff" : ($diff < 0 ? "$diff" : "0");
                            $diffBadge = ($diff > 0) ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : ($diff < 0 ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-success-subtle text-success border border-success-subtle');
                        ?>
                            <tr class="audit-item-row" data-item-id="<?= (int)$it['id'] ?>" data-status="<?= htmlspecialchars($it['item_status']) ?>">
                                <td data-label="No." class="text-muted small"><?= $rowNum++ ?></td>
                                <td data-label="">
                                    <strong class="text-dark d-block"><?= htmlspecialchars($it['scanned_title'] ?: 'Unknown Title') ?></strong>
                                </td>
                                <td data-label="ISBN"><span class="badge-rack font-monospace"><?= htmlspecialchars($it['scanned_isbn']) ?></span></td>
                                <td data-label="Expected" class="text-center fw-bold text-dark"><?= (int)$it['expected_qty'] ?></td>
                                <td data-label="Scanned" class="text-center fw-bold text-primary"><?= (int)$it['scanned_qty'] ?></td>
                                <td data-label="Difference" class="text-center">
                                    <span class="badge <?= $diffBadge ?> rounded-pill px-2.5 py-1 fw-bold"><?= $diffText ?></span>
                                </td>
                                <td data-label="Status">
                                    <span class="status-badge <?= $statusBadgeClass ?>">
                                        <?= htmlspecialchars($it['item_status']) ?>
                                    </span>
                                </td>
                                <td data-label="Reconciliation" class="text-end pe-4">
                                    <?php if (!$isActive): ?>
                                        <span class="badge bg-light text-dark border px-2.5 py-1 rounded-pill"><?= htmlspecialchars(ucfirst($it['reconciliation_status'])) ?></span>
                                    <?php else: ?>
                                        <select class="form-select form-select-sm rounded-pill js-recon-action-select d-inline-block" data-item-id="<?= (int)$it['id'] ?>" style="width: auto; min-width: 170px;">
                                            <?php if ((int)$it['expected_qty'] === 0 && $isScopedAudit): ?>
                                                <option value="accept_scan" <?= ($it['reconciliation_status'] === 'reconciled' || $it['reconciliation_status'] === 'pending') ? 'selected' : '' ?>>
                                                    Acknowledge Exception (<?= (int)$it['scanned_qty'] ?>)
                                                </option>
                                                <option value="ignore" <?= ($it['reconciliation_status'] === 'ignored') ? 'selected' : '' ?>>
                                                    Ignore Exception
                                                </option>
                                            <?php else: ?>
                                                <option value="accept_scan" <?= ($it['reconciliation_status'] === 'reconciled' || $it['reconciliation_status'] === 'pending') ? 'selected' : '' ?>>
                                                    Accept Scanned (<?= (int)$it['scanned_qty'] ?>)
                                                </option>
                                                <option value="ignore" <?= ($it['reconciliation_status'] === 'ignored') ? 'selected' : '' ?>>
                                                    Keep Catalog Expected (<?= (int)$it['expected_qty'] ?>)
                                                </option>
                                            <?php endif; ?>
                                        </select>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>

</div>
