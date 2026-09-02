<?php
/**
 * View Partial: Library Stock Audit Workbench / Terminal (Milestone 5)
 */
$s = $sessionDetails['session'];
$items = $sessionDetails['items'];
$progressPct = $sessionDetails['progress_pct'];
$activeFilter = $sessionDetails['filter'];
$isCompleted = ($s['status'] === 'completed');
?>
<div class="mb-4" id="auditWorkbenchContainer" data-session-id="<?= (int)$s['id'] ?>">

    <!-- Top Session Info & Progress Banner -->
    <div class="card border-0 shadow-sm rounded-4 p-4 mb-4 bg-white">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <h5 class="fw-bold text-dark mb-0"><?= htmlspecialchars($s['session_name']) ?></h5>
                    <?php if ($isCompleted): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 rounded-pill">
                            <i class="fas fa-check-circle me-1"></i> Completed & Reconciled
                        </span>
                    <?php else: ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1 rounded-pill">
                            <i class="fas fa-circle-dot me-1"></i> Live Audit Session Active
                        </span>
                    <?php endif; ?>
                </div>
                <div class="text-muted small">
                    Target Scope: 
                    <strong class="text-dark">
                        <?= !empty($s['target_rack']) ? 'Rack: ' . htmlspecialchars($s['target_rack']) : 'All Racks' ?>
                        <?= !empty($s['target_category']) ? ' • Category: ' . htmlspecialchars($s['target_category']) : '' ?>
                    </strong>
                    • Created by <?= htmlspecialchars($s['created_by']) ?> on <?= date('d M Y H:i', strtotime($s['created_at'])) ?>
                </div>
            </div>
            
            <?php if (!$isCompleted): ?>
                <button type="button" class="btn btn-success fw-bold px-4 py-2 rounded-pill shadow-xs" id="btnOpenReconcileModal" data-bs-toggle="modal" data-bs-target="#reconcileModal">
                    <i class="fas fa-check-double me-1.5"></i> Review &amp; Reconcile Live Stock
                </button>
            <?php endif; ?>
        </div>

        <!-- Progress Bar -->
        <div class="mb-3">
            <div class="d-flex justify-content-between align-items-center small mb-1">
                <span class="fw-bold text-dark">Audit Progress</span>
                <span class="text-primary fw-bold" id="auditProgressText"><?= $progressPct ?>% Completed (<?= (int)$s['total_matched_titles'] ?> / <?= (int)$s['total_expected_books'] ?> Titles Matched)</span>
            </div>
            <div class="progress" style="height: 10px; border-radius: 6px;">
                <div class="progress-bar bg-primary progress-bar-striped progress-bar-animated" id="auditProgressBar" style="width: <?= $progressPct ?>%;"></div>
            </div>
        </div>

        <!-- KPI Summary Cards -->
        <div class="row g-2.5">
            <div class="col-6 col-md-2.4 col-lg">
                <div class="card border rounded-3 p-2.5 text-center bg-light">
                    <span class="text-muted small fw-semibold">Expected Titles</span>
                    <span class="fs-5 fw-bold text-dark" id="kpiExpTitles"><?= (int)$s['total_expected_books'] ?></span>
                </div>
            </div>
            <div class="col-6 col-md-2.4 col-lg">
                <div class="card border border-primary-subtle bg-primary-subtle rounded-3 p-2.5 text-center">
                    <span class="text-primary small fw-semibold">Scanned Copies</span>
                    <span class="fs-5 fw-bold text-primary" id="kpiScannedCopies"><?= (int)$s['total_scanned_copies'] ?></span>
                </div>
            </div>
            <div class="col-6 col-md-2.4 col-lg">
                <div class="card border border-success-subtle bg-success-subtle rounded-3 p-2.5 text-center">
                    <span class="text-success small fw-semibold">Matched Titles</span>
                    <span class="fs-5 fw-bold text-success" id="kpiMatchedTitles"><?= (int)$s['total_matched_titles'] ?></span>
                </div>
            </div>
            <div class="col-6 col-md-2.4 col-lg">
                <div class="card border border-danger-subtle bg-danger-subtle rounded-3 p-2.5 text-center">
                    <span class="text-danger small fw-semibold">Missing Titles</span>
                    <span class="fs-5 fw-bold text-danger" id="kpiMissingTitles"><?= (int)$s['total_missing_titles'] ?></span>
                </div>
            </div>
            <div class="col-6 col-md-2.4 col-lg">
                <div class="card border border-warning-subtle bg-warning-subtle rounded-3 p-2.5 text-center">
                    <span class="text-warning-emphasis small fw-semibold">Discrepancies</span>
                    <span class="fs-5 fw-bold text-warning-emphasis" id="kpiDiscrepancies"><?= (int)$s['total_discrepancies'] ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Live Scanner Terminal (Only when In Progress) -->
    <?php if (!$isCompleted): ?>
        <div class="card border-0 shadow-sm rounded-4 p-3.5 mb-4 bg-light border border-primary-subtle">
            <div class="row g-3 align-items-center">
                <div class="col-md-7">
                    <label class="form-label small fw-bold text-dark mb-1 d-flex align-items-center gap-1.5">
                        <i class="fas fa-barcode text-primary"></i> Live USB Barcode Scanner Terminal
                    </label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-barcode"></i></span>
                        <input type="text" id="auditScanBarcodeInput" class="form-control border-start-0 ps-0 shadow-none font-monospace fs-6" placeholder="Scan Book ISBN / Barcode..." autocomplete="off">
                        <button type="button" class="btn btn-primary px-4 fw-bold" id="btnSubmitAuditScan">
                            <i class="fas fa-arrow-down me-1"></i> Scan
                        </button>
                    </div>
                    <div class="form-text small text-muted">Point handheld USB scanner and trigger, or press <strong>Enter</strong> after typing.</div>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold text-dark mb-1">Copy Physical Condition</label>
                    <select id="auditScanConditionSelect" class="form-select rounded-pill">
                        <option value="good" selected>Good Condition (Normal)</option>
                        <option value="damaged">Damaged / Worn Copy</option>
                    </select>
                </div>
            </div>
            <div id="auditLastScanFeedback" class="mt-2 text-success small fw-bold" style="display: none;">
                <i class="fas fa-check-circle me-1"></i> <span id="auditLastScanFeedbackText"></span>
            </div>
        </div>
    <?php endif; ?>

    <!-- Category Filter Tabs -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-header bg-white border-bottom p-3">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                <ul class="nav nav-pills gap-1" id="auditFilterPills">
                    <li class="nav-item">
                        <button class="nav-link rounded-pill py-1.5 px-3 small fw-bold <?= ($activeFilter === 'all') ? 'active' : '' ?>" data-filter="all">
                            All Items
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link rounded-pill py-1.5 px-3 small fw-bold <?= ($activeFilter === 'missing') ? 'active' : '' ?>" data-filter="missing">
                            Missing (<span id="tabMissingCount"><?= (int)$s['total_missing_titles'] ?></span>)
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link rounded-pill py-1.5 px-3 small fw-bold <?= ($activeFilter === 'matched') ? 'active' : '' ?>" data-filter="matched">
                            Matched (<span id="tabMatchedCount"><?= (int)$s['total_matched_titles'] ?></span>)
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link rounded-pill py-1.5 px-3 small fw-bold <?= ($activeFilter === 'surplus') ? 'active' : '' ?>" data-filter="surplus">
                            Surplus Copies
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link rounded-pill py-1.5 px-3 small fw-bold <?= ($activeFilter === 'unexpected') ? 'active' : '' ?>" data-filter="unexpected">
                            Unexpected Barcodes
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link rounded-pill py-1.5 px-3 small fw-bold <?= ($activeFilter === 'damaged') ? 'active' : '' ?>" data-filter="damaged">
                            Damaged
                        </button>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Audit Items Table -->
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 font-monospace small">
                <thead class="table-light sticky-top">
                    <tr>
                        <th>#</th>
                        <th>Book Title</th>
                        <th>ISBN / Code</th>
                        <th class="text-center">Expected Qty</th>
                        <th class="text-center">Scanned Qty</th>
                        <th class="text-center">Discrepancy</th>
                        <th>Status</th>
                        <th>Reconciliation Action</th>
                    </tr>
                </thead>
                <tbody id="auditItemsTableBody">
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">
                                No items found matching active tab filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $rowNum = 1; foreach ($items as $it): 
                            $statusBadge = 'bg-light text-dark';
                            if ($it['item_status'] === 'matched') {
                                $statusBadge = 'bg-success-subtle text-success border border-success-subtle';
                            } elseif ($it['item_status'] === 'missing') {
                                $statusBadge = 'bg-danger-subtle text-danger border border-danger-subtle';
                            } elseif ($it['item_status'] === 'surplus') {
                                $statusBadge = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                            } elseif ($it['item_status'] === 'unexpected') {
                                $statusBadge = 'bg-info-subtle text-info border border-info-subtle';
                            } elseif ($it['item_status'] === 'damaged') {
                                $statusBadge = 'bg-dark-subtle text-dark border';
                            }

                            $diff = (int)$it['discrepancy_qty'];
                            $diffText = ($diff > 0) ? "+$diff" : ($diff < 0 ? "$diff" : "0");
                            $diffClass = ($diff > 0) ? 'text-warning-emphasis fw-bold' : ($diff < 0 ? 'text-danger fw-bold' : 'text-success fw-bold');
                        ?>
                            <tr class="audit-item-row" data-item-id="<?= (int)$it['id'] ?>" data-status="<?= htmlspecialchars($it['item_status']) ?>">
                                <td class="text-muted small"><?= $rowNum++ ?></td>
                                <td>
                                    <strong class="text-dark d-block"><?= htmlspecialchars($it['scanned_title'] ?: 'Unknown Title') ?></strong>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($it['scanned_isbn']) ?></span></td>
                                <td class="text-center fw-bold text-dark"><?= (int)$it['expected_qty'] ?></td>
                                <td class="text-center fw-bold text-primary"><?= (int)$it['scanned_qty'] ?></td>
                                <td class="text-center <?= $diffClass ?>"><?= $diffText ?></td>
                                <td><span class="badge <?= $statusBadge ?> px-2 py-1 text-uppercase"><?= htmlspecialchars($it['item_status']) ?></span></td>
                                <td>
                                    <?php if ($isCompleted): ?>
                                        <span class="badge bg-light text-dark border"><?= htmlspecialchars(ucfirst($it['reconciliation_status'])) ?></span>
                                    <?php else: ?>
                                        <select class="form-select form-select-sm js-recon-action-select" data-item-id="<?= (int)$it['id'] ?>" style="min-width: 170px;">
                                            <option value="accept_scan" <?= ($it['reconciliation_status'] === 'reconciled' || $it['reconciliation_status'] === 'pending') ? 'selected' : '' ?>>
                                                Accept Scanned (<?= (int)$it['scanned_qty'] ?>)
                                            </option>
                                            <option value="ignore" <?= ($it['reconciliation_status'] === 'ignored') ? 'selected' : '' ?>>
                                                Keep Catalog Expected (<?= (int)$it['expected_qty'] ?>)
                                            </option>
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
