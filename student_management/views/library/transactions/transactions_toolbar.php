<?php
/**
 * View Partial: Library Transactions Toolbar & Status Filter
 */
require_once __DIR__ . '/../../layout/responsive_filter_drawer.php';
$transactionActiveFilterCount = (int)(trim((string)$active_status) !== '')
    + (int)(trim((string)$active_search) !== '')
    + (int)((int)$per_page !== 10);
ob_start();
?>
<div class="card border-0 shadow-sm rounded-4 mb-4 lib-filter-card lib-transactions-filter-card">
    <div class="card-body p-3 p-md-3.5">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            
            <!-- Status Filter Dropdown -->
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <div class="position-relative" style="min-width: 200px;">
                    <select id="txStatusSelect" class="form-select rounded-pill lib-filter-select" data-transaction-filter-default="">
                        <option value="" <?= empty($active_status) ? 'selected' : '' ?>>All Transactions (<?= (int)$total_records ?>)</option>
                        <option value="issued" <?= ($active_status === 'issued') ? 'selected' : '' ?>>Active Loans</option>
                        <option value="overdue" <?= ($active_status === 'overdue') ? 'selected' : '' ?>>Overdue</option>
                        <option value="returned" <?= ($active_status === 'returned') ? 'selected' : '' ?>>Returned</option>
                        <option value="lost" <?= ($active_status === 'lost') ? 'selected' : '' ?>>Lost</option>
                    </select>
                </div>
            </div>

            <!-- Search & Controls: Anchored to Right Side -->
            <div class="lib-toolbar-controls d-flex align-items-center gap-2.5 ms-auto justify-content-end">
                <div class="search-input-wrapper position-relative" style="min-width: 260px; max-width: 380px; width: 100%;">
                    <i class="ti ti-search position-absolute start-0 top-50 translate-middle-y ms-3 text-muted" style="pointer-events: none; z-index: 5; font-size: 0.95rem;"></i>
                    <input type="text" id="txSearchInput" class="form-control rounded-pill search-input-clearable lib-search-control" placeholder="Search borrower, book..." value="<?= htmlspecialchars($active_search) ?>" data-transaction-filter-default="">
                    <?php if (!empty($active_search)): ?>
                        <button type="button" class="btn btn-sm btn-link text-muted position-absolute end-0 top-50 translate-middle-y me-2 p-0 text-decoration-none" id="clearTxSearchBtn" style="z-index: 10;"><i class="ti ti-x"></i></button>
                    <?php endif; ?>
                </div>

                <select id="txPerPageSelect" class="form-select rounded-pill lib-per-page-select" style="width: auto; min-width: 125px;" data-transaction-filter-default="10">
                    <option value="10" <?= $per_page == 10 ? 'selected' : '' ?>>10 / page</option>
                    <option value="25" <?= $per_page == 25 ? 'selected' : '' ?>>25 / page</option>
                    <option value="50" <?= $per_page == 50 ? 'selected' : '' ?>>50 / page</option>
                    <option value="100" <?= $per_page == 100 ? 'selected' : '' ?>>100 / page</option>
                </select>
                <button type="button" class="btn btn-outline-secondary d-lg-none sa-filter-drawer-reset" data-library-action="reset-transaction-filters">
                    <i class="fas fa-rotate-left me-2"></i>Reset filters
                </button>
            </div>

        </div>
    </div>
</div>
<?php
$transactionFilterControls = ob_get_clean();
renderResponsiveFilterDrawer([
    'id' => 'libraryTransactionFilterDrawer',
    'title' => 'Filter library transactions',
    'content' => $transactionFilterControls,
    'active_count' => $transactionActiveFilterCount,
]);
