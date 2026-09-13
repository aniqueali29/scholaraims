<?php
/**
 * ScholarAIMS - Fee Heads & Other Fees Itemization Tab View Partial
 * Phase 3 Finance Reports & Analytics
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$summary = $fee_heads_summary ?? [
    'total_categories'   => 0,
    'total_invoices'     => 0,
    'total_billed'       => 0.0,
    'total_discount'     => 0.0,
    'net_billed'         => 0.0,
    'total_paid'         => 0.0,
    'total_balance'      => 0.0,
    'collection_rate'    => 0.0,
    'tuition_billed'     => 0.0,
    'other_billed'       => 0.0,
    'sbte_billed'        => 0.0,
    'is_line_itemized'   => false,
];

$titles = $invoice_titles ?? [];
$boardLabel = $board_label ?? 'Board';
?>

<div class="card border-0 shadow-sm rounded-4 fee-report-main-card">
    <div class="card-body p-4">
        <!-- Tab Section Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center">
                    <i class="fas fa-layer-group text-primary me-2"></i>Fee Heads & Category Analytics
                </h5>
                <p class="text-muted font-size-13 mb-0">
                    Aggregate billing, concessions, lifetime settlements, and outstanding balances organized by invoice fee head.
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-secondary border px-3 py-2 rounded-pill font-size-12">
                    <i class="fas fa-calendar-alt me-1 text-primary"></i> Date Basis: Invoice Issue Date (<code>i.created_at</code>)
                </span>
                <span class="badge bg-light text-dark border px-3 py-2 rounded-pill font-size-12">
                    <i class="fas fa-tags me-1 text-primary"></i> <?= (int)$summary['total_categories'] ?> Heads Billed
                </span>
                <span class="badge bg-light text-dark border px-3 py-2 rounded-pill font-size-12">
                    <i class="fas fa-file-invoice me-1 text-info"></i> <?= (int)$summary['total_invoices'] ?> Invoices
                </span>
                <div class="dropdown">
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-bold dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-file-export me-1"></i> Export Heads
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-3">
                        <li>
                            <button type="button" class="dropdown-item py-2" data-fee-heads-export="pdf">
                                <i class="fas fa-file-pdf me-2 text-danger"></i>Export PDF
                            </button>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <button type="button" class="dropdown-item py-2" data-fee-heads-export="csv">
                                <i class="fas fa-file-csv me-2 text-success"></i>Export CSV
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Informative Basis & Itemization Notice Banner -->
        <?php
        $isLineItemizedVal = $summary['is_line_itemized'] ?? false;
        $isMixedVal = ($isLineItemizedVal === 'mixed');
        $isItemizedVal = ($isLineItemizedVal === true || $isLineItemizedVal === 1 || $isLineItemizedVal === '1');
        ?>
        <div class="alert alert-info border-info-subtle bg-info-subtle text-dark rounded-3 d-flex align-items-start gap-3 p-3 mb-4">
            <div class="font-size-20 text-info mt-1">
                <i class="fas <?= $isItemizedVal ? 'fa-check-circle text-success' : ($isMixedVal ? 'fa-balance-scale text-warning' : 'fa-info-circle text-info') ?>"></i>
            </div>
            <div class="font-size-13 flex-grow-1">
                <div class="fw-bold mb-1 d-flex flex-wrap align-items-center gap-2">
                    <span>Reporting Basis &amp; Fee-Head Itemization Scope:</span>
                    <?php if ($isItemizedVal): ?>
                        <span class="badge bg-success text-white font-size-11 px-2.5 py-1 rounded-pill">
                            <i class="fas fa-check-double me-1"></i>Relational Ledger (Itemized)
                        </span>
                    <?php elseif ($isMixedVal): ?>
                        <span class="badge bg-warning text-dark font-size-11 px-2.5 py-1 rounded-pill">
                            <i class="fas fa-layer-group me-1"></i>Mixed Basis (Items &amp; Titles)
                        </span>
                    <?php else: ?>
                        <span class="badge bg-light text-dark border font-size-11 px-2.5 py-1 rounded-pill">
                            <i class="fas fa-tag me-1 text-info"></i>Invoice-Title Fallback
                        </span>
                    <?php endif; ?>
                </div>
                <div class="text-secondary mb-1">
                    <strong>Billing Basis:</strong> Summarizes invoices created between <strong><?= htmlspecialchars(date('M d, Y', strtotime($start_date)), ENT_QUOTES, 'UTF-8') ?></strong> and <strong><?= htmlspecialchars(date('M d, Y', strtotime($end_date)), ENT_QUOTES, 'UTF-8') ?></strong>. Paid amounts reflect lifetime captured payments received to date against these period invoices.
                </div>
                <div class="text-muted font-size-12">
                    <?php if ($isItemizedVal): ?>
                        <i class="fas fa-shield-alt me-1 text-success"></i> Categorization is sourced from normalized line-item ledger records (<code>fee_invoice_items</code>), with graceful fallback to <code>fee_invoices.title</code> when items are not present.
                    <?php elseif ($isMixedVal): ?>
                        <i class="fas fa-shield-alt me-1 text-warning"></i> Report includes both itemized ledger vouchers (<code>fee_invoice_items</code>) and historical legacy vouchers classified via invoice titles (<code>fee_invoices.title</code>).
                    <?php else: ?>
                        <i class="fas fa-shield-alt me-1 text-info"></i> Categorization is currently structured on invoice-level fee heads (<code>fee_invoices.title</code>). Line-item relational ledger itemization per voucher (<code>fee_invoice_items</code>) is active for itemized invoices.
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- 4 KPI Summary Cards for Fee Heads -->
        <div class="row g-3 mb-4">
            <!-- Card 1: Categories & Volume -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="p-3 rounded-3 border bg-white shadow-none h-100 fee-head-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Fee Heads Active</span>
                        <div class="fee-recon-stat-icon bg-primary-subtle text-primary">
                            <i class="fas fa-tags"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-dark mb-1 font-size-22">
                        <?= (int)$summary['total_categories'] ?> <span class="font-size-13 text-muted fw-normal">Categories</span>
                    </h4>
                    <span class="font-size-12 text-muted">
                        <?= (int)$summary['total_invoices'] ?> total invoices issued
                    </span>
                </div>
            </div>

            <!-- Card 2: Billed & Net Billed -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="p-3 rounded-3 border bg-white shadow-none h-100 fee-head-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Total Net Billed</span>
                        <div class="fee-recon-stat-icon bg-info-subtle text-info">
                            <i class="fas fa-file-invoice-dollar"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-dark mb-1 font-size-22">
                        Rs. <?= number_format($summary['net_billed'], 2) ?>
                    </h4>
                    <span class="font-size-12 text-muted">
                        Gross: Rs. <?= number_format($summary['total_billed'], 2) ?> | Disc: Rs. <?= number_format($summary['total_discount'], 2) ?>
                    </span>
                </div>
            </div>

            <!-- Card 3: Paid to Date -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="p-3 rounded-3 border bg-white shadow-none h-100 fee-head-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Paid to Date</span>
                        <div class="fee-recon-stat-icon bg-success-subtle text-success">
                            <i class="fas fa-hand-holding-usd"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-success mb-1 font-size-22">
                        Rs. <?= number_format($summary['total_paid'], 2) ?>
                    </h4>
                    <span class="font-size-12 text-muted">
                        Settled against period billing
                    </span>
                </div>
            </div>

            <!-- Card 4: Outstanding & Recovery Rate -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="p-3 rounded-3 border bg-white shadow-none h-100 fee-head-stat-box <?= $summary['total_balance'] > 0.005 ? 'border-danger-subtle' : 'border-success' ?>">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Outstanding Balance</span>
                        <div class="fee-recon-stat-icon <?= $summary['total_balance'] > 0.005 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success' ?>">
                            <i class="fas <?= $summary['total_balance'] > 0.005 ? 'fa-exclamation-circle' : 'fa-check-circle' ?>"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold <?= $summary['total_balance'] > 0.005 ? 'text-danger' : 'text-success' ?> mb-1 font-size-22">
                        Rs. <?= number_format($summary['total_balance'], 2) ?>
                    </h4>
                    <span class="font-size-12 <?= $summary['total_balance'] > 0.005 ? 'text-danger fw-semibold' : 'text-success' ?>">
                        Recovery Rate: <?= number_format($summary['collection_rate'], 1) ?>%
                    </span>
                </div>
            </div>
        </div>

        <!-- Quick Classification Filter Pills -->
        <div class="p-3 rounded-3 bg-light border mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="fw-bold text-dark font-size-12 me-2 text-uppercase tracking-wider">
                    <i class="fas fa-filter me-1 text-muted"></i>Classification:
                </span>
                <button type="button" class="btn btn-sm btn-white border px-3 py-1 rounded-pill active fee-head-filter-btn" data-filter="all" data-filter-type="all">
                    All Categories <span class="badge bg-secondary-subtle text-secondary rounded-pill ms-1"><?= count($titles) ?></span>
                </button>
                <button type="button" class="btn btn-sm btn-white border px-3 py-1 rounded-pill fee-head-filter-btn" data-filter="tuition_academic" data-filter-type="tuition_academic">
                    <i class="fas fa-graduation-cap text-primary me-1"></i> <?= htmlspecialchars(FeeService::getCategoryLabel('tuition_academic'), ENT_QUOTES, 'UTF-8') ?>
                </button>
                <button type="button" class="btn btn-sm btn-white border px-3 py-1 rounded-pill fee-head-filter-btn" data-filter="other_auxiliary" data-filter-type="other_auxiliary">
                    <i class="fas fa-puzzle-piece text-warning me-1"></i> <?= htmlspecialchars(FeeService::getCategoryLabel('other_auxiliary'), ENT_QUOTES, 'UTF-8') ?>
                </button>
                <button type="button" class="btn btn-sm btn-white border px-3 py-1 rounded-pill fee-head-filter-btn" data-filter="sbte_board" data-filter-type="sbte_board">
                    <i class="fas fa-user-graduate text-info me-1"></i> <?= htmlspecialchars(FeeService::getCategoryLabel('sbte_board', $boardLabel), ENT_QUOTES, 'UTF-8') ?>
                </button>
            </div>
            <div class="font-size-12 text-muted" id="feeHeadsShowingText">
                Showing <?= count($titles) ?> fee heads
            </div>
        </div>

        <!-- Detailed Fee Heads & Categories Table -->
        <div class="table-responsive">
            <table class="table align-middle table-hover mb-0 fee-report-table" id="feeHeadsTable" style="width: 100%;">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 fee-head-title-col" style="width: 18%;">FEE HEAD / INVOICE TITLE</th>
                        <th class="text-center" style="width: 12%;">TYPE</th>
                        <th class="text-center" style="width: 7%;">INVOICES</th>
                        <th class="text-end" style="width: 11%;">GROSS BILLED <span class="d-block font-size-10 text-muted fw-normal">(PKR)</span></th>
                        <th class="text-end" style="width: 9%;">DISCOUNTS <span class="d-block font-size-10 text-muted fw-normal">(PKR)</span></th>
                        <th class="text-end" style="width: 11%;">NET BILLED <span class="d-block font-size-10 text-muted fw-normal">(PKR)</span></th>
                        <th class="text-end" style="width: 11%;">PAID TO DATE <span class="d-block font-size-10 text-muted fw-normal">(PKR)</span></th>
                        <th class="text-end" style="width: 11%;">OUTSTANDING <span class="d-block font-size-10 text-muted fw-normal">(PKR)</span></th>
                        <th class="text-center" style="width: 5%;">COLLECTION RATE</th>
                        <th class="text-center pe-3" style="width: 5%;">STATUS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($titles)): ?>
                        <tr class="fee-heads-empty-row">
                            <td colspan="10" class="text-center py-5 border-0">
                                <div class="sa-table-empty-state">
                                    <div class="sa-table-empty-icon icon-warning">
                                        <i class="fas fa-layer-group"></i>
                                    </div>
                                    <div class="sa-table-empty-title">No Fee Head Records Found</div>
                                    <p class="sa-table-empty-desc">
                                        No invoices or fee categories were generated in the selected period (<strong><?= htmlspecialchars(date('M d, Y', strtotime($start_date)), ENT_QUOTES, 'UTF-8') ?></strong> &ndash; <strong><?= htmlspecialchars(date('M d, Y', strtotime($end_date)), ENT_QUOTES, 'UTF-8') ?></strong>). Select a different reporting period to analyze fee heads.
                                    </p>
                                    <div class="sa-table-empty-actions">
                                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold" data-empty-filter="this_year">
                                            <i class="fas fa-calendar-alt me-1"></i> View Full Year
                                        </button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($titles as $it):
                            $isSettled = ($it['balance'] <= 0.005);
                            $badgeClass = 'bg-primary-subtle text-primary border border-primary-subtle';
                            if ($it['category_type'] === 'sbte_board') {
                                $badgeClass = 'bg-info-subtle text-info border border-info-subtle';
                            } elseif ($it['category_type'] === 'other_auxiliary') {
                                $badgeClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                            }
                        ?>
                            <tr data-category-type="<?= htmlspecialchars($it['category_type'], ENT_QUOTES, 'UTF-8') ?>">
                                <td class="ps-3 py-3">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="fee-recon-stat-icon bg-light text-secondary border flex-shrink-0" style="width: 32px; height: 32px; font-size: 0.85rem;">
                                            <i class="fas fa-<?= htmlspecialchars($it['category_icon'] ?? 'tag', ENT_QUOTES, 'UTF-8') ?>"></i>
                                        </div>
                                        <div class="fee-head-title-col">
                                            <span class="fw-bold text-dark font-size-13 d-block text-wrap">
                                                <?= htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                            <span class="font-size-11 <?= !empty($it['is_itemized']) ? 'text-success' : 'text-muted' ?>">
                                                <?php if (!empty($it['is_itemized'])): ?>
                                                    <i class="fas fa-check-circle text-success me-1"></i>Stored Itemized Head
                                                <?php else: ?>
                                                    <i class="fas fa-info-circle text-secondary me-1"></i>Approximate (Legacy Title Fallback)
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-center py-3">
                                    <span class="badge rounded-pill font-size-11 px-2 py-1 <?= $badgeClass ?>">
                                        <?= htmlspecialchars($it['category_label'] ?? FeeService::getCategoryLabel($it['category_type'] ?? '', $boardLabel), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td class="text-center py-3">
                                    <span class="badge bg-light text-dark border rounded-pill font-size-12 px-2 py-1">
                                        <?= (int)$it['count'] ?>
                                    </span>
                                </td>
                                <td class="text-end py-3 text-muted fw-semibold">
                                    Rs. <?= number_format($it['total_billed'], 2) ?>
                                </td>
                                <td class="text-end py-3 text-muted">
                                    <?= $it['total_discount'] > 0.001 ? ('Rs. ' . number_format($it['total_discount'], 2)) : '—' ?>
                                </td>
                                <td class="text-end py-3 fw-bold text-dark">
                                    Rs. <?= number_format($it['net_billed'], 2) ?>
                                </td>
                                <td class="text-end py-3 text-success fw-bold">
                                    Rs. <?= number_format($it['total_paid'], 2) ?>
                                </td>
                                <td class="text-end py-3">
                                    <?php if ($isSettled): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill font-size-11 px-2 py-1">
                                            <i class="fas fa-check me-1"></i>Settled
                                        </span>
                                    <?php else: ?>
                                        <span class="text-danger fw-bold">
                                            Rs. <?= number_format($it['balance'], 2) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center py-3">
                                    <div class="d-flex align-items-center justify-content-center gap-1">
                                        <div class="progress flex-grow-1" style="height: 5px; background-color: #f1f5f9; border-radius: 3px; max-width: 45px;">
                                            <div class="progress-bar <?= $it['collection_rate'] >= 100 ? 'bg-success' : 'bg-primary' ?>" role="progressbar" style="width: <?= min(100, max(0, $it['collection_rate'])) ?>%;" aria-valuenow="<?= round($it['collection_rate']) ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                        <span class="font-size-11 fw-semibold text-dark">
                                            <?= number_format($it['collection_rate'], 1) ?>%
                                        </span>
                                    </div>
                                </td>
                                <td class="text-center pe-3 py-3">
                                    <?php if ($isSettled): ?>
                                        <span class="badge bg-success text-white rounded-pill font-size-11 px-3 py-1">
                                            Fully Paid
                                        </span>
                                    <?php elseif ($it['total_paid'] > 0.001): ?>
                                        <span class="badge bg-warning text-dark rounded-pill font-size-11 px-3 py-1">
                                            Partial (<?= number_format($it['collection_rate'], 0) ?>%)
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill font-size-11 px-3 py-1">
                                            Unpaid
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Filter Empty State Card (Shown when classification filter yields 0 matches) -->
        <div id="feeHeadsFilterEmptyCard" class="sa-table-empty-screen-wrap border rounded-3 bg-white mt-3" style="display: none;">
            <div class="sa-table-empty-state py-5">
                <div class="sa-table-empty-icon icon-primary">
                    <i class="fas fa-tags"></i>
                </div>
                <div class="sa-table-empty-title">No Fee Heads in Selected Category</div>
                <p class="sa-table-empty-desc mb-3">
                    No billed invoice fee heads match the <strong id="feeHeadsEmptyCategoryName" class="text-dark">selected</strong> classification for this reporting period.
                </p>
                <div class="sa-table-empty-actions">
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3.5 py-1.5 fw-semibold" id="feeHeadsResetFilterBtn">
                        <i class="fas fa-undo me-1"></i> Show All Categories
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
