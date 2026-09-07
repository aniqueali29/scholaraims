<?php
/**
 * views/fee_reports/filter_form.php
 * Fee Reports quick-filter form and custom date range inputs.
 * Requires: $filter (string), $start_date (string), $end_date (string)
 */
?>
<!-- Filters Section -->
<div class="fee-report-controls mb-4">
    <div class="fee-report-controls-body">
        <form id="reportFilterForm" method="POST" data-ajax-self="true" class="fee-report-filter-bar" data-fee-reports-submit="filter">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

            <div class="fee-report-filter-label">
                <i class="fas fa-calendar-range"></i>
                <span>Reporting period</span>
            </div>
            <div class="fee-report-quick-filters" aria-label="Quick reporting periods" data-tour="reports-quick-filters">
                <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn sa-btn <?php echo $filter == 'this_week' ? 'active' : ''; ?>" data-fee-reports-filter="this_week">This Week</button>
                <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn sa-btn <?php echo $filter == 'this_month' ? 'active' : ''; ?>" data-fee-reports-filter="this_month">This Month</button>
                <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn sa-btn <?php echo $filter == 'this_year' ? 'active' : ''; ?>" data-fee-reports-filter="this_year">This Year</button>
                <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn sa-btn <?php echo $filter == 'custom' ? 'active' : ''; ?>" data-fee-reports-filter="custom">Custom Range</button>
                <input type="hidden" name="filter" id="filterType" value="<?php echo htmlspecialchars($filter); ?>">
            </div>

            <!-- Custom Date Range Inputs -->
            <div id="customDateRange" class="fee-report-custom-dates <?php echo $filter == 'custom' ? '' : 'd-none'; ?>" data-tour="reports-custom-dates">
                <div class="d-flex align-items-center gap-1">
                    <span class="small fw-semibold text-muted text-nowrap fee-report-date-label">From:</span>
                    <input type="date" name="start_date" id="startDate" class="form-control form-control-sm rounded-pill date-input" value="<?php echo htmlspecialchars($start_date); ?>">
                </div>
                <div class="d-flex align-items-center gap-1">
                    <span class="small fw-semibold text-muted text-nowrap fee-report-date-label">To:</span>
                    <input type="date" name="end_date" id="endDate" class="form-control form-control-sm rounded-pill date-input" value="<?php echo htmlspecialchars($end_date); ?>">
                </div>
            </div>

            <div class="fee-report-submit-wrap">
                <button type="submit" class="btn btn-primary rounded-pill shadow-sm fw-bold fee-report-gen-btn sa-btn-primary" data-tour="reports-btn-generate">
                    <i class="fas fa-sync-alt me-1"></i><span>Generate</span>
                </button>
            </div>

        </form>
    </div>
</div>
