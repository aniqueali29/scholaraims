<?php
/**
 * views/fee_reports/filter_form.php
 * Fee Reports quick-filter form and custom date range inputs.
 * Requires: $filter (string), $start_date (string), $end_date (string)
 */
?>
<!-- Filters Section -->
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-4">
        <form id="reportFilterForm" class="row g-3 align-items-end" data-fee-reports-submit="filter">
            <div class="col-12 col-md-auto">
                <label class="form-label small fw-bold text-muted mb-2">Quick Filters</label>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn <?php echo $filter == 'this_week' ? 'active' : ''; ?>" data-fee-reports-filter="this_week">This Week</button>
                    <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn <?php echo $filter == 'this_month' ? 'active' : ''; ?>" data-fee-reports-filter="this_month">This Month</button>
                    <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn <?php echo $filter == 'this_year' ? 'active' : ''; ?>" data-fee-reports-filter="this_year">This Year</button>
                    <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn <?php echo $filter == 'custom' ? 'active' : ''; ?>" data-fee-reports-filter="custom">Custom Range</button>
                </div>
                <input type="hidden" name="filter" id="filterType" value="<?php echo htmlspecialchars($filter); ?>">
            </div>

            <div id="customDateRange" class="col-12 col-md-auto d-flex gap-2 align-items-end <?php echo $filter == 'custom' ? '' : 'd-none'; ?>">
                <div>
                    <label class="form-label small fw-bold text-muted mb-2">Start Date</label>
                    <input type="date" name="start_date" id="startDate" class="form-control rounded-pill px-3" value="<?php echo htmlspecialchars($start_date); ?>">
                </div>
                <div>
                    <label class="form-label small fw-bold text-muted mb-2">End Date</label>
                    <input type="date" name="end_date" id="endDate" class="form-control rounded-pill px-3" value="<?php echo htmlspecialchars($end_date); ?>">
                </div>
            </div>

            <div class="col-12 col-md-auto ms-md-auto">
                <button type="submit" class="btn btn-primary rounded-pill shadow-sm px-4 py-2 fw-bold w-100">
                    <i class="fas fa-sync-alt me-2"></i>Generate Report
                </button>
            </div>
        </form>
    </div>
</div>
