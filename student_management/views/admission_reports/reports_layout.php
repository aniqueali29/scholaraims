<?php
/**
 * ScholarAIMS - Admission Reports Presentation Shell
 * Admission voucher reporting layout aligned with admission_form_vouchers.php
 */
defined('APP_SECURE') or define('APP_SECURE', true);
$isPaymentBasis = ($date_basis ?? 'issue') === 'payment';
$basisIssuedLabel = $isPaymentBasis ? 'Paid Voucher Rows' : 'Forms Issued';
$basisSoldSubtext = $isPaymentBasis ? 'Paid in selected period' : 'Paid vouchers';
$basisRevenueSubtext = $isPaymentBasis ? 'Collected in selected period' : 'From form sales';
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admission Reports - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/admission_reports.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body class="bg-light">
<?php include __DIR__ . '/../../../includes/layout/nav.php'; ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/admission_reports.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page finance-container">
    <!-- Page Header (Matches admission_form_vouchers.php) -->
    <div class="d-md-flex align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                <i class="fas fa-chart-line text-primary"></i>
                <span>Admission Reports</span>
            </h4>
            <div class="text-muted small">Review admission form activity and compare actual student intake by session.</div>
        </div>
        <div class="page-actions d-flex flex-wrap gap-2 mt-3 mt-md-0">
            <a href="admission_form_vouchers.php" data-module="admission_form_vouchers.php" class="btn btn-outline-primary rounded-pill px-4">
                <i class="fas fa-clipboard-list me-1"></i> Admission Intake
            </a>
            <a href="students.php" data-module="students.php" class="btn btn-primary rounded-pill px-4">
                <i class="fas fa-users me-1"></i> Admissions
            </a>
            <?php if ($reportView === 'funnel'): ?>
            <?php
            $previewParams = [
                'source' => 'admission_reports',
                'date_from' => $date_from,
                'date_to' => $date_to,
                'session_id' => $session_filter,
                'technology_id' => $technology_filter,
                'status' => $status_filter,
                'range' => $range_filter,
                'date_basis' => $date_basis,
            ];
            ?>
            <div class="dropdown">
                <button class="btn btn-outline-success rounded-pill px-4 dropdown-toggle" type="button" id="btnAdmissionReportExport" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-file-export me-1"></i> Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="btnAdmissionReportExport">
                    <li>
                        <a href="preview?<?php echo $e(http_build_query($previewParams + ['doc_type' => 'pdf'])); ?>" target="scholaraims_admission_report_preview" class="dropdown-item">
                            <i class="fas fa-file-pdf me-2 text-danger"></i> PDF Preview
                        </a>
                    </li>
                    <li>
                        <a href="preview?<?php echo $e(http_build_query($previewParams + ['doc_type' => 'csv'])); ?>" target="scholaraims_admission_report_preview" class="dropdown-item">
                            <i class="fas fa-file-csv me-2 text-success"></i> CSV Preview
                        </a>
                    </li>
                </ul>
            </div>
            <?php elseif ($reportView === 'comparison' && !empty($comparisonData['metadata'])): ?>
            <?php
            $comparisonPreviewParams = array_merge($comparisonData['filters'] ?? [], [
                'source' => 'admissions_comparison',
                'report_mode' => $confirmedReportMode,
            ]);
            ?>
            <div class="dropdown">
                <button class="btn btn-outline-success rounded-pill px-4 dropdown-toggle" type="button" id="btnConfirmedAdmissionsExport" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-file-export me-1"></i> Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="btnConfirmedAdmissionsExport">
                    <li>
                        <a href="preview?<?php echo $e(http_build_query($comparisonPreviewParams + ['doc_type' => 'pdf'])); ?>" target="scholaraims_admissions_comparison_preview" class="dropdown-item">
                            <i class="fas fa-file-pdf me-2 text-danger"></i> PDF Preview
                        </a>
                    </li>
                    <li>
                        <a href="preview?<?php echo $e(http_build_query($comparisonPreviewParams + ['doc_type' => 'csv'])); ?>" target="scholaraims_admissions_comparison_preview" class="dropdown-item">
                            <i class="fas fa-file-csv me-2 text-success"></i> CSV Preview
                        </a>
                    </li>
                </ul>
            </div>
            <?php elseif ($reportView === 'workflow' && !empty($workflowData)): ?>
            <?php
            $workflowFilters = $workflowData['filters'] ?? [];
            $workflowPreviewParams = [
                'source' => 'admission_workflow',
                'session_id' => $workflowFilters['session_id'] ?? 0,
                'technology_id' => $workflowFilters['technology_id'] ?? 0,
                'stage' => $workflowFilters['stage'] ?? 'all',
                'hold_state' => $workflowFilters['hold_state'] ?? 'all',
                'shift' => $workflowFilters['shift'] ?? 'all',
                'admission_type' => $workflowFilters['admission_type'] ?? 'all',
                'search' => $workflowFilters['search'] ?? '',
            ];
            ?>
            <div class="dropdown">
                <button class="btn btn-outline-success rounded-pill px-4 dropdown-toggle" type="button" id="btnAdmissionWorkflowExport" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-file-export me-1"></i> Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="btnAdmissionWorkflowExport">
                    <li>
                        <a href="preview?<?php echo $e(http_build_query($workflowPreviewParams + ['doc_type' => 'pdf'])); ?>" target="scholaraims_admission_workflow_preview" class="dropdown-item">
                            <i class="fas fa-file-pdf me-2 text-danger"></i> PDF Preview
                        </a>
                    </li>
                    <li>
                        <a href="preview?<?php echo $e(http_build_query($workflowPreviewParams + ['doc_type' => 'csv'])); ?>" target="scholaraims_admission_workflow_preview" class="dropdown-item">
                            <i class="fas fa-file-csv me-2 text-success"></i> CSV Preview
                        </a>
                    </li>
                </ul>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <nav class="admission-report-tabs" aria-label="Admission report views">
        <a href="admission_reports.php?report_view=funnel"
           data-module="admission_reports.php?report_view=funnel"
           class="admission-report-tab <?php echo $reportView === 'funnel' ? 'active' : ''; ?>"
           <?php echo $reportView === 'funnel' ? 'aria-current="page"' : ''; ?>>
            <i class="fas fa-filter-circle-dollar" aria-hidden="true"></i>
            <span>Form Vouchers</span>
        </a>
        <a href="admission_reports.php?report_view=comparison"
           data-module="admission_reports.php?report_view=comparison"
           class="admission-report-tab <?php echo $reportView === 'comparison' ? 'active' : ''; ?>"
           <?php echo $reportView === 'comparison' ? 'aria-current="page"' : ''; ?>>
            <i class="fas fa-chart-column" aria-hidden="true"></i>
            <span>Confirmed Admissions</span>
        </a>
        <a href="admission_reports.php?report_view=workflow"
           data-module="admission_reports.php?report_view=workflow"
           class="admission-report-tab <?php echo $reportView === 'workflow' ? 'active' : ''; ?>"
           <?php echo $reportView === 'workflow' ? 'aria-current="page"' : ''; ?>>
            <i class="fas fa-list-check" aria-hidden="true"></i>
            <span>Admission Workflow</span>
        </a>
    </nav>

    <?php if ($reportView === 'funnel'): ?>
    <section class="comparison-context funnel-context" aria-label="Form voucher scope">
        <div>
            <span>Reporting period</span>
            <strong><?php echo $e($dateRangeLabel); ?></strong>
            <small>Inclusive date range</small>
        </div>
        <div>
            <span>Date basis</span>
            <strong><?php echo $date_basis === 'payment' ? 'Voucher payment date' : 'Voucher issue date'; ?></strong>
            <small>Controls which activity falls in the period</small>
        </div>
        <div>
            <span>Report scope</span>
            <strong>Form voucher activity</strong>
            <small>Voucher activity, not total institutional admissions</small>
        </div>
    </section>

    <?php if (!empty($reportValidationError)): ?>
        <div class="alert alert-danger shadow-sm" role="alert">
            <i class="fas fa-circle-exclamation me-2"></i><?php echo $e($reportValidationError); ?>
        </div>
    <?php endif; ?>

    <section class="comparison-filter-panel funnel-filter-panel" aria-labelledby="funnelFilterHeading">
        <div class="comparison-section-heading">
            <div>
                <h5 id="funnelFilterHeading">Form Voucher Filters</h5>
                <p>Review issued forms, payments, conversions, and pending follow-up.</p>
            </div>
            <span class="comparison-scope-tag"><i class="fas fa-receipt" aria-hidden="true"></i> Form activity</span>
        </div>
            <form method="get" action="admission_reports.php" class="funnel-filter-grid" id="admissionReportFilters" data-default-from="<?php echo $e($month_from); ?>" data-default-to="<?php echo $e($today); ?>">
                <input type="hidden" name="range" value="<?php echo $e($range_filter); ?>">
                <div class="comparison-field">
                    <label><?php echo $date_basis === 'payment' ? 'Payment Date From' : 'Issue Date From'; ?></label>
                    <input type="date" name="date_from" value="<?php echo $e($date_from); ?>" class="form-control">
                </div>
                <div class="comparison-field">
                    <label><?php echo $date_basis === 'payment' ? 'Payment Date To' : 'Issue Date To'; ?></label>
                    <input type="date" name="date_to" value="<?php echo $e($date_to); ?>" class="form-control">
                </div>
                <div class="comparison-field">
                    <label>Session</label>
                    <select name="session_id" class="form-select">
                        <option value="0">All Sessions</option>
                        <?php foreach ($sessions as $session): ?>
                            <option value="<?php echo (int)$session['id']; ?>" <?php echo $session_filter === (int)$session['id'] ? 'selected' : ''; ?>>
                                <?php echo $e($session['session_name']); ?><?php echo !empty($session['is_active']) ? ' (Active)' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="comparison-field">
                    <label>Program</label>
                    <select name="technology_id" class="form-select">
                        <option value="0">All Programs</option>
                        <?php foreach ($technologies as $technology): ?>
                            <option value="<?php echo (int)$technology['id']; ?>" <?php echo $technology_filter === (int)$technology['id'] ? 'selected' : ''; ?>>
                                <?php echo $e($technology['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="comparison-field">
                    <label>Status</label>
                    <select name="status" class="form-select">
                        <?php 
                        $statusOptions = [
                            'all' => 'All Status',
                            'pending_admission' => 'Form Sold - Pending Admission',
                            'admitted' => 'Converted to Admission',
                            'unpaid' => 'Unpaid',
                            'cancelled' => 'Cancelled',
                        ];
                        foreach ($statusOptions as $val => $label): ?>
                            <option value="<?php echo $e($val); ?>" <?php echo $status_filter === $val ? 'selected' : ''; ?>>
                                <?php echo $e($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="comparison-field">
                    <label>Date Basis</label>
                    <select name="date_basis" class="form-select">
                        <option value="issue" <?php echo $date_basis === 'issue' ? 'selected' : ''; ?>>Issue Date</option>
                        <option value="payment" <?php echo $date_basis === 'payment' ? 'selected' : ''; ?>>Payment Date</option>
                    </select>
                </div>
                <div class="comparison-filter-action">
                    <button type="submit" class="btn btn-primary" data-report-submit><i class="fas fa-filter" aria-hidden="true"></i><span>Apply</span></button>
                </div>
            </form>
            <div class="funnel-quick-ranges" aria-label="Quick reporting periods">
                <span>Quick range</span>
                <a class="btn btn-sm <?php echo $range_filter === 'today' ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="admission_reports.php?date_from=<?php echo $e($today); ?>&date_to=<?php echo $e($today); ?>&session_id=<?php echo (int)$session_filter; ?>&technology_id=<?php echo (int)$technology_filter; ?>&status=<?php echo $e($status_filter); ?>&date_basis=<?php echo $e($date_basis); ?>&range=today" data-admission-report-range="today" data-date-from="<?php echo $e($today); ?>" data-date-to="<?php echo $e($today); ?>">Today</a>
                <a class="btn btn-sm <?php echo $range_filter === 'week' ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="admission_reports.php?date_from=<?php echo $e($week_from); ?>&date_to=<?php echo $e($today); ?>&session_id=<?php echo (int)$session_filter; ?>&technology_id=<?php echo (int)$technology_filter; ?>&status=<?php echo $e($status_filter); ?>&date_basis=<?php echo $e($date_basis); ?>&range=week" data-admission-report-range="week" data-date-from="<?php echo $e($week_from); ?>" data-date-to="<?php echo $e($today); ?>">This Week</a>
                <a class="btn btn-sm <?php echo $range_filter === 'month' ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="admission_reports.php?date_from=<?php echo $e($month_from); ?>&date_to=<?php echo $e($today); ?>&session_id=<?php echo (int)$session_filter; ?>&technology_id=<?php echo (int)$technology_filter; ?>&status=<?php echo $e($status_filter); ?>&date_basis=<?php echo $e($date_basis); ?>&range=month" data-admission-report-range="month" data-date-from="<?php echo $e($month_from); ?>" data-date-to="<?php echo $e($today); ?>">This Month</a>
            </div>
    </section>

    <section class="comparison-summary funnel-summary" aria-label="Form voucher summary">
        <div class="comparison-summary-item">
            <span><?php echo $e($basisIssuedLabel); ?></span>
            <strong><?php echo $fmtInt($funnelKPIs['forms_issued']); ?></strong>
            <small>
                <?php if ($status_filter === 'all'): ?>
                    Unpaid: <?php echo $fmtInt($funnelKPIs['unpaid_ghosted']); ?><?php echo ($funnelKPIs['unpaid_overdue'] ?? 0) > 0 ? ' · Overdue: ' . $fmtInt($funnelKPIs['unpaid_overdue']) : ''; ?><?php echo $funnelKPIs['cancelled_vouchers'] > 0 ? ' · Cancelled: ' . $fmtInt($funnelKPIs['cancelled_vouchers']) : ''; ?>
                <?php else: ?>
                    Filtered: <?php echo $e($statusLabel($status_filter)); ?>
                <?php endif; ?>
            </small>
        </div>
        <div class="comparison-summary-item">
            <span>Forms sold</span>
            <strong><?php echo $fmtInt($funnelKPIs['forms_sold']); ?></strong>
            <small><?php echo $e($basisSoldSubtext); ?></small>
        </div>
        <div class="comparison-summary-item positive">
            <span>Form revenue</span>
            <strong><?php echo $e($currency); ?> <?php echo $fmtMoney($funnelKPIs['form_revenue']); ?></strong>
            <small><?php echo $e($basisRevenueSubtext); ?></small>
        </div>
        <div class="comparison-summary-item current">
            <span>Forms converted</span>
            <strong><?php echo $fmtInt($funnelKPIs['admissions_confirmed']); ?></strong>
            <small>Linked in the same session</small>
        </div>
        <div class="comparison-summary-item">
            <span>Conversion rate</span>
            <strong><?php echo $funnelKPIs['conversion_rate']; ?>%</strong>
            <small><?php echo $status_filter === 'all' ? 'Converted from sold forms' : 'Overall period rate'; ?></small>
        </div>
        <div class="comparison-summary-item attention">
            <span>Pending follow-up</span>
            <strong><?php echo $fmtInt($funnelKPIs['pending_followup']); ?></strong>
            <small>Paid, not admitted</small>
        </div>
    </section>

    <?php if (!empty($reservationAlerts)): ?>
    <section class="comparison-table-panel funnel-table-panel">
        <div class="comparison-table-heading">
            <div>
                <h6 class="fw-bold mb-1">Reservation Attention</h6>
                <div class="text-muted small">Provisional seats expiring within 24 hours and records requiring follow-up.</div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <span class="badge text-bg-warning rounded-pill px-3"><?php echo $fmtInt($reservationCounts['expiring']); ?> expiring</span>
                <span class="badge text-bg-danger rounded-pill px-3"><?php echo $fmtInt($reservationCounts['expired']); ?> expired</span>
                <span class="badge text-bg-info rounded-pill px-3"><?php echo $fmtInt($reservationCounts['manual_review']); ?> manual review</span>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0 sa-report-table comparison-table funnel-table">
                <thead class="table-light">
                    <tr>
                        <th>Candidate</th>
                        <th>Reference</th>
                        <th>Program</th>
                        <th>Reservation</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reservationAlerts as $alert): ?>
                        <?php
                            $reservationState = (string)$alert['reservation_state'];
                            $reservationLabel = match ($reservationState) {
                                'manual_review' => 'Manual Review',
                                'expiring' => 'Expiring',
                                default => 'Expired',
                            };
                            $reservationBadge = match ($reservationState) {
                                'manual_review' => 'text-bg-info',
                                'expiring' => 'text-bg-warning',
                                default => 'text-bg-danger',
                            };
                            $reviewModule = 'students.php?context=admission&search=' . rawurlencode((string)$alert['provisional_reference']);
                        ?>
                        <tr>
                            <td class="fw-semibold"><?php echo $e($alert['candidate_name']); ?></td>
                            <td>
                                <div class="font-monospace fw-bold"><?php echo $e($alert['provisional_reference']); ?></div>
                                <div class="small text-muted"><?php echo $e($alert['voucher_no']); ?></div>
                            </td>
                            <td><?php echo $e($alert['program_name']); ?></td>
                            <td>
                                <span class="badge rounded-pill <?php echo $reservationBadge; ?>"><?php echo $reservationLabel; ?></span>
                                <?php if (!empty($alert['seat_reserved_until'])): ?>
                                    <div class="small text-muted mt-1"><?php echo $e(date('d M Y h:i A', strtotime((string)$alert['seat_reserved_until']))); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-primary rounded-pill px-3" href="<?php echo $e($reviewModule); ?>" data-module="<?php echo $e($reviewModule); ?>">Review</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <!-- Voucher report tables -->
    <div class="funnel-report-tables">
        <!-- 1. Form Sales & Funnel Summary -->
        <div class="funnel-report-section">
            <section class="comparison-table-panel funnel-table-panel">
                <div class="comparison-table-heading">
                    <div>
                        <h5>Form Voucher Status Summary</h5>
                        <p>Status breakdown and form fee collection.</p>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 sa-report-table comparison-table voucher-status-table">
                        <thead>
                            <tr>
                                <th>Status</th>
                                <th class="text-end">Count</th>
                                <th class="text-end">Form Fee Collection</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($status_filter === 'all' || $status_filter === 'pending_admission'): ?>
                            <tr>
                                <td>
                                    <span class="badge rounded-pill text-bg-warning px-3 py-1">Form Sold - Pending Admission</span>
                                </td>
                                <td class="text-end fw-bold"><?php echo $fmtInt($funnelKPIs['pending_followup']); ?></td>
                                <td class="text-end"><?php echo $e($currency); ?> <?php echo $fmtMoney($funnelKPIs['pending_revenue']); ?></td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($status_filter === 'all' || $status_filter === 'admitted'): ?>
                            <tr>
                                <td>
                                    <span class="badge rounded-pill text-bg-success px-3 py-1">Admitted</span>
                                </td>
                                <td class="text-end fw-bold"><?php echo $fmtInt($funnelKPIs['admissions_confirmed']); ?></td>
                                <td class="text-end"><?php echo $e($currency); ?> <?php echo $fmtMoney($funnelKPIs['admitted_revenue']); ?></td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($status_filter === 'all' || $status_filter === 'unpaid'): ?>
                            <tr>
                                <td>
                                    <span class="badge rounded-pill text-bg-secondary px-3 py-1">Unpaid</span>
                                    <?php if (($funnelKPIs['unpaid_overdue'] ?? 0) > 0): ?>
                                        <div class="small text-muted mt-1">Overdue: <?php echo $fmtInt($funnelKPIs['unpaid_overdue']); ?> · Due: <?php echo $fmtInt($funnelKPIs['unpaid_due'] ?? 0); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-bold"><?php echo $fmtInt($funnelKPIs['unpaid_ghosted']); ?></td>
                                <td class="text-end"><?php echo $e($currency); ?> 0.00</td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($status_filter === 'all' || $status_filter === 'cancelled'): ?>
                            <tr>
                                <td>
                                    <span class="badge rounded-pill text-bg-light text-muted border px-3 py-1">Cancelled</span>
                                </td>
                                <td class="text-end fw-bold"><?php echo $fmtInt($funnelKPIs['cancelled_vouchers']); ?></td>
                                <td class="text-end"><?php echo $e($currency); ?> 0.00</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="table-light fw-bold border-top">
                            <tr>
                                <th><?php echo $status_filter === 'all' ? 'Total Active Forms' : 'Filtered Total'; ?></th>
                                <th class="text-end"><?php echo $fmtInt($funnelKPIs['forms_issued']); ?></th>
                                <th class="text-end text-success"><?php echo $e($currency); ?> <?php echo $fmtMoney($funnelKPIs['form_revenue']); ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>
        </div>

        <!-- 2. Program-wise Form Sales vs Admissions -->
        <div class="funnel-report-section">
            <section class="comparison-table-panel funnel-table-panel">
                <div class="comparison-table-heading">
                    <div>
                        <h5>Form Sales by Program</h5>
                        <p>Forms issued, sold, unpaid, converted, and collected by program.</p>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 sa-report-table comparison-table program-funnel-table">
                        <thead>
                            <tr>
                                <th>Program</th>
                                <th class="text-end"><?php echo $e($basisIssuedLabel); ?></th>
                                <th class="text-end">Forms Sold</th>
                                <th class="text-end">Unpaid</th>
                                <th class="text-end">Pending Admission</th>
                                <th class="text-end">Admissions Confirmed</th>
                                <th class="text-end">Revenue</th>
                                <th class="text-end">Conversion Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($programFunnel)): ?>
                                <tr><td colspan="8" class="text-center text-muted py-4">No program data found for selected filters. Try All Sessions if the voucher belongs to another intake.</td></tr>
                            <?php endif; ?>
                            <?php 
                            $progIssuedSum = 0;
                            $progSoldSum = 0;
                            $progUnpaidSum = 0;
                            $progPendingSum = 0;
                            $progAdmittedSum = 0;
                            $progRevenueSum = 0.0;
                            foreach ($programFunnel as $row): 
                                $progIssuedSum += (int)$row['forms_issued'];
                                $progSoldSum += (int)$row['forms_sold'];
                                $progUnpaidSum += (int)$row['unpaid_ghosted'];
                                $progPendingSum += (int)$row['pending_admission'];
                                $progAdmittedSum += (int)$row['admissions_confirmed'];
                                $progRevenueSum += (float)$row['program_revenue'];
                                $progSold = (int)$row['forms_sold'];
                                $progAdmitted = (int)$row['admissions_confirmed'];
                                $progRate = $progSold > 0 ? round(($progAdmitted / $progSold) * 100, 1) : 0;
                            ?>
                                <tr>
                                    <td class="fw-semibold text-dark"><?php echo $e($row['program_name']); ?></td>
                                    <td class="text-end"><?php echo $fmtInt($row['forms_issued']); ?></td>
                                    <td class="text-end fw-semibold"><?php echo $fmtInt($row['forms_sold']); ?></td>
                                    <td class="text-end text-muted">
                                        <?php echo $fmtInt($row['unpaid_ghosted']); ?>
                                        <?php if (((int)($row['unpaid_overdue'] ?? 0)) > 0): ?>
                                            <div class="small text-danger"><?php echo $fmtInt($row['unpaid_overdue']); ?> overdue</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end text-warning fw-semibold"><?php echo $fmtInt($row['pending_admission']); ?></td>
                                    <td class="text-end text-success fw-semibold"><?php echo $fmtInt($row['admissions_confirmed']); ?></td>
                                    <td class="text-end fw-semibold"><?php echo $e($currency); ?> <?php echo $fmtMoney($row['program_revenue']); ?></td>
                                    <td class="text-end fw-bold"><?php echo $progRate; ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if (!empty($programFunnel)): 
                            $totalProgRate = $progSoldSum > 0 ? round(($progAdmittedSum / $progSoldSum) * 100, 1) : 0;
                        ?>
                            <tfoot class="table-light fw-bold border-top">
                                <tr>
                                    <th>Total</th>
                                    <th class="text-end"><?php echo $fmtInt($progIssuedSum); ?></th>
                                    <th class="text-end"><?php echo $fmtInt($progSoldSum); ?></th>
                                    <th class="text-end text-muted"><?php echo $fmtInt($progUnpaidSum); ?></th>
                                    <th class="text-end text-warning"><?php echo $fmtInt($progPendingSum); ?></th>
                                    <th class="text-end text-success"><?php echo $fmtInt($progAdmittedSum); ?></th>
                                    <th class="text-end"><?php echo $e($currency); ?> <?php echo $fmtMoney($progRevenueSum); ?></th>
                                    <th class="text-end"><?php echo $totalProgRate; ?>%</th>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </section>
        </div>

        <!-- Actionable Leads List -->
        <div class="funnel-report-section">
            <section class="comparison-table-panel actionable-leads-panel" aria-labelledby="actionableLeadsTitle">
                <div class="comparison-table-heading">
                    <div>
                        <h5 id="actionableLeadsTitle">Actionable Admission Form Leads</h5>
                        <p>Sorted with pending admission follow-ups first for immediate administrative action.</p>
                    </div>
                    <div class="comparison-table-actions">
                        <span>
                        <?php if ($actionableTotal > count($actionableLeads)): ?>
                            First <?php echo $fmtInt(count($actionableLeads)); ?> of <?php echo $fmtInt($actionableTotal); ?> rows
                        <?php else: ?>
                            <?php echo $fmtInt(count($actionableLeads)); ?> rows
                        <?php endif; ?>
                        </span>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 comparison-table actionable-leads-table">
                        <thead>
                            <tr>
                                <th>Candidate</th>
                                <th>Contact</th>
                                <th>Program</th>
                                <th>Voucher No</th>
                                <th>Status</th>
                                <th class="text-end">Amount</th>
                                <th class="text-end">Dates</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($actionableLeads)): ?>
                                <tr><td colspan="8" class="text-center text-muted py-5">No admission form vouchers found for selected filters. Try All Sessions if the voucher belongs to another intake.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($actionableLeads as $lead): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-dark"><?php echo $e($lead['candidate_name']); ?></div>
                                        <div class="small text-muted">Father: <?php echo $e($lead['father_name'] ?: 'N/A'); ?></div>
                                    </td>
                                    <td>
                                        <div><?php echo $e($lead['phone'] ?: 'N/A'); ?></div>
                                        <?php if (!empty($lead['email'])): ?>
                                            <div class="small text-muted"><?php echo $e($lead['email']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?php echo $e($lead['program_name'] ?: 'General'); ?></div>
                                        <?php if (!empty($lead['class_name']) || !empty($lead['section'])): ?>
                                            <div class="small text-muted"><?php echo $e(trim((string)($lead['class_name'] ?? '') . ' ' . (string)($lead['section'] ?? ''))); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border font-monospace px-2 py-1">
                                            <?php echo $e($lead['voucher_no'] ?: ('ID #' . $lead['id'])); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge rounded-pill <?php echo $statusBadge($lead['funnel_status']); ?>">
                                            <?php echo $e($statusLabel($lead['funnel_status'])); ?>
                                        </span>
                                        <?php if (!empty($lead['linked_roll_no'])): ?>
                                            <div class="small text-muted mt-1">Roll: <?php echo $e($lead['linked_roll_no']); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($lead['admission_status']) && $lead['funnel_status'] !== 'admitted'): ?>
                                            <div class="small text-muted mt-1">Admission: <?php echo $e(ucwords(str_replace('_', ' ', (string)$lead['admission_status']))); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="fw-semibold"><?php echo $e($currency); ?> <?php echo $fmtMoney($lead['amount'] ?? 0); ?></div>
                                        <div class="small text-success"><?php echo $e($currency); ?> <?php echo $fmtMoney($lead['paid_amount'] ?? 0); ?> paid</div>
                                    </td>
                                    <td class="text-end text-muted small">
                                        <div>Issue: <?php echo $e(date('d M Y', strtotime((string)$lead['issue_date']))); ?></div>
                                        <?php if (!empty($lead['due_date'])): ?>
                                            <div>Due: <?php echo $e(date('d M Y', strtotime((string)$lead['due_date']))); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($lead['paid_at'])): ?>
                                            <div>Paid: <?php echo $e(date('d M Y h:i A', strtotime((string)$lead['paid_at']))); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                            <?php
                                                $voucherRef = (string)($lead['voucher_no'] ?: $lead['id']);
                                                $collectUrl = 'admission_collect_fees.php?ref=' . rawurlencode($voucherRef);
                                                $admitUrl = 'student_create.php?admission_form_no=' . rawurlencode((string)$lead['voucher_no']);
                                                $printUrl = !empty($lead['token']) ? getAppBaseUrl() . 'print-admission-form-voucher?token=' . rawurlencode((string)$lead['token']) : '';
                                                $studentUrl = !empty($lead['linked_username']) ? 'student-performance-view?student_token=' . rawurlencode((string)$lead['linked_username']) . '&from=students.php' : '';
                                            ?>
                                            <?php if (in_array((string)$lead['funnel_status'], ['unpaid', 'unpaid_due', 'unpaid_overdue'], true)): ?>
                                                <a class="btn btn-sm btn-outline-success rounded-pill px-2" href="<?php echo $e($collectUrl); ?>" data-module="<?php echo $e($collectUrl); ?>">Collect</a>
                                            <?php elseif ($lead['funnel_status'] === 'pending_admission' && !empty($lead['voucher_no']) && !empty($canManageAdmissions)): ?>
                                                <a class="btn btn-sm btn-outline-primary rounded-pill px-2" href="<?php echo $e($admitUrl); ?>" data-module="<?php echo $e($admitUrl); ?>">Admit</a>
                                            <?php elseif ($lead['funnel_status'] === 'admitted' && $studentUrl !== ''): ?>
                                                <a class="btn btn-sm btn-outline-primary rounded-pill px-2" href="<?php echo $e($studentUrl); ?>" data-module="<?php echo $e($studentUrl); ?>">Student</a>
                                            <?php endif; ?>
                                            <?php if ($printUrl !== ''): ?>
                                                <a class="btn btn-sm btn-outline-secondary rounded-pill px-2" href="<?php echo $e($printUrl); ?>" target="_blank" rel="noopener">Print</a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
    <?php elseif ($reportView === 'comparison'): ?>
        <?php require __DIR__ . '/comparison.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/workflow.php'; ?>
    <?php endif; ?>
</div>

<script nonce="<?php echo htmlspecialchars(CSP_NONCE, ENT_QUOTES, 'UTF-8'); ?>">
(function () {
    const openReport = function (form) {
        const params = new URLSearchParams(new FormData(form));
        const url = 'admission_reports.php?' + params.toString();
        form.setAttribute('aria-busy', 'true');
        const submitButton = form.querySelector('[data-report-submit], button[type="submit"]');
        if (submitButton) {
            submitButton.disabled = true;
            const icon = submitButton.querySelector('i');
            if (icon) icon.className = 'fas fa-spinner fa-spin';
        }
        if (typeof window.loadModule === 'function') {
            window.loadModule(url);
        } else {
            window.location.href = url;
        }
    };

    const funnelForm = document.getElementById('admissionReportFilters');
    if (funnelForm) {
        funnelForm.addEventListener('submit', function (event) {
            event.preventDefault();
            event.stopPropagation();
            openReport(funnelForm);
        });

        funnelForm.querySelectorAll('input[name="date_from"], input[name="date_to"]').forEach(function (input) {
            input.addEventListener('change', function () {
                if (funnelForm.elements.range) {
                    funnelForm.elements.range.value = '';
                }
            });
        });

        document.querySelectorAll('[data-admission-report-range]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                const selectedRange = button.dataset.admissionReportRange || '';
                const currentRange = funnelForm.elements.range ? funnelForm.elements.range.value : '';
                const isUnselecting = currentRange === selectedRange;
                funnelForm.elements.date_from.value = isUnselecting ? (funnelForm.dataset.defaultFrom || funnelForm.elements.date_from.value) : (button.dataset.dateFrom || funnelForm.elements.date_from.value);
                funnelForm.elements.date_to.value = isUnselecting ? (funnelForm.dataset.defaultTo || funnelForm.elements.date_to.value) : (button.dataset.dateTo || funnelForm.elements.date_to.value);
                if (funnelForm.elements.range) {
                    funnelForm.elements.range.value = isUnselecting ? '' : selectedRange;
                }
                openReport(funnelForm);
            });
        });
    }

    const comparisonForm = document.getElementById('admissionsComparisonFilters');
    if (comparisonForm) {
        const mode = comparisonForm.elements.mode;
        const asOf = comparisonForm.elements.as_of_date;
        const syncMode = function () {
            if (!mode || !asOf) return;
            const isFullSession = mode.value === 'full_session';
            asOf.disabled = isFullSession;
            document.getElementById('comparisonAsOfField')?.classList.toggle('opacity-50', isFullSession);
        };
        if (mode) mode.addEventListener('change', syncMode);
        syncMode();
        comparisonForm.addEventListener('submit', function (event) {
            event.preventDefault();
            event.stopPropagation();
            openReport(comparisonForm);
        });
    }

    const workflowForm = document.getElementById('admissionWorkflowFilters');
    if (workflowForm) {
        workflowForm.addEventListener('submit', function (event) {
            event.preventDefault();
            event.stopPropagation();
            openReport(workflowForm);
        });
    }
})();
</script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
