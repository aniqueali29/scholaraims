<?php
/**
 * views/fee_reports/filter_form.php
 * Fee Reports quick-filter form and custom date range inputs.
 * Requires: $filter (string), $start_date (string), $end_date (string)
 */
?>
<div class="fee-report-filter-panel fee-report-filter-card mb-4">
    <form id="reportFilterForm" method="POST" data-ajax-self="true" class="fee-report-filter-form" data-fee-reports-submit="filter">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="filter" id="filterType" value="<?php echo htmlspecialchars($filter); ?>">

        <div class="row g-3 align-items-end">
            <!-- 1. Reporting Period Segmented Control -->
            <div class="col-12 col-xl-auto">
                <label class="report-filter-label">Reporting Period</label>
                <div class="d-inline-flex p-1 rounded-2 border bg-light gap-1" style="background-color: #f8fafc; border-color: #e2e8f0;" data-tour="reports-quick-filters">
                    <button type="button" class="btn btn-sm filter-btn border-0 fw-semibold px-3 py-1 rounded-2 <?php echo $filter == 'this_week' ? 'active bg-primary text-white shadow-sm' : 'text-secondary'; ?>" data-fee-reports-filter="this_week" style="font-size: 0.8125rem;">This Week</button>
                    <button type="button" class="btn btn-sm filter-btn border-0 fw-semibold px-3 py-1 rounded-2 <?php echo $filter == 'this_month' ? 'active bg-primary text-white shadow-sm' : 'text-secondary'; ?>" data-fee-reports-filter="this_month" style="font-size: 0.8125rem;">This Month</button>
                    <button type="button" class="btn btn-sm filter-btn border-0 fw-semibold px-3 py-1 rounded-2 <?php echo $filter == 'this_year' ? 'active bg-primary text-white shadow-sm' : 'text-secondary'; ?>" data-fee-reports-filter="this_year" style="font-size: 0.8125rem;">This Year</button>
                    <button type="button" class="btn btn-sm filter-btn border-0 fw-semibold px-3 py-1 rounded-2 <?php echo $filter == 'custom' ? 'active bg-primary text-white shadow-sm' : 'text-secondary'; ?>" data-fee-reports-filter="custom" style="font-size: 0.8125rem;">Custom Range</button>
                </div>
            </div>

            <!-- 2. Custom Date Range Inputs -->
            <div id="customDateRange" class="col-12 col-md-auto d-flex align-items-end gap-2 <?php echo $filter == 'custom' ? '' : 'd-none'; ?>" data-tour="reports-custom-dates">
                <div>
                    <label for="startDate" class="report-filter-label">From Date</label>
                    <input type="date" name="start_date" id="startDate" class="form-control report-form-control date-input" value="<?php echo htmlspecialchars($start_date); ?>">
                </div>
                <div>
                    <label for="endDate" class="report-filter-label">To Date</label>
                    <input type="date" name="end_date" id="endDate" class="form-control report-form-control date-input" value="<?php echo htmlspecialchars($end_date); ?>">
                </div>
            </div>

            <!-- 3. Academic Session -->
            <div class="col-12 col-sm-6 col-md-4 col-xl-3">
                <label for="reportFilterSession" class="report-filter-label">Academic Session</label>
                <select name="session_id" id="reportFilterSession" class="form-select report-form-control">
                    <?php include __DIR__ . '/components/session_options.php'; ?>
                </select>
            </div>

            <!-- 4. Action Button -->
            <div class="col-12 col-sm-auto d-flex align-items-end gap-2 ms-auto mt-2 mt-sm-0">
                <button type="submit" class="btn report-btn-filter text-nowrap" data-tour="reports-btn-generate">
                    <i class="fas fa-sync-alt me-1.5 font-size-12"></i><span>Generate</span>
                </button>
            </div>
        </div>
    </form>
</div>
