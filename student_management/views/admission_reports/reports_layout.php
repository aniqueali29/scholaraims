<?php
/**
 * ScholarAIMS - Admission Reports Presentation Shell
 * Admission Conversion Funnel layout aligned with admission_form_vouchers.php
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
    <title>Admission Form Reports - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
    <style nonce="<?php echo htmlspecialchars(CSP_NONCE, ENT_QUOTES, 'UTF-8'); ?>">
        .sa-report-table th,
        .sa-report-table td {
            padding-top: 0.85rem !important;
            padding-bottom: 0.85rem !important;
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }
        .sa-report-table th:first-child,
        .sa-report-table td:first-child {
            padding-left: 1.5rem !important;
        }
        .sa-report-table th:last-child,
        .sa-report-table td:last-child {
            padding-right: 1.5rem !important;
        }
        .sa-kpi-subtext {
            font-size: 0.72rem;
            line-height: 1.2;
        }
        .sa-kpi-value {
            font-size: 1.15rem;
            line-height: 1.15;
        }
    </style>
</head>
<body class="bg-light">
<?php include __DIR__ . '/../../../includes/layout/nav.php'; ?>
<?php else: ?>
    <style nonce="<?php echo htmlspecialchars(CSP_NONCE, ENT_QUOTES, 'UTF-8'); ?>">
        .sa-report-table th,
        .sa-report-table td {
            padding-top: 0.85rem !important;
            padding-bottom: 0.85rem !important;
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }
        .sa-report-table th:first-child,
        .sa-report-table td:first-child {
            padding-left: 1.5rem !important;
        }
        .sa-report-table th:last-child,
        .sa-report-table td:last-child {
            padding-right: 1.5rem !important;
        }
        .sa-kpi-subtext {
            font-size: 0.72rem;
            line-height: 1.2;
        }
        .sa-kpi-value {
            font-size: 1.15rem;
            line-height: 1.15;
        }
    </style>
<?php endif; ?>

<div class="sa-module-page finance-container">
    <!-- Page Header (Matches admission_form_vouchers.php) -->
    <div class="d-md-flex align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                <i class="fas fa-chart-line text-primary"></i>
                <span>Admission Form Reports</span>
            </h4>
            <div class="text-muted small">Form voucher conversion funnel: track form sales, revenue, real admissions, and pending follow-ups.</div>
        </div>
        <div class="page-actions d-flex flex-wrap gap-2 mt-3 mt-md-0">
            <a href="admission_form_vouchers.php" data-module="admission_form_vouchers.php" class="btn btn-outline-primary rounded-pill px-4">
                <i class="fas fa-file-signature me-1"></i> Form Vouchers
            </a>
            <a href="students.php" data-module="students.php" class="btn btn-primary rounded-pill px-4">
                <i class="fas fa-users me-1"></i> Admissions
            </a>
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
        </div>
    </div>

    <!-- Filter Card (Matches admission_form_vouchers.php style & fully responsive) -->
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-4">
            <form method="get" action="admission_reports.php" class="row g-3 align-items-end" id="admissionReportFilters" data-default-from="<?php echo $e($month_from); ?>" data-default-to="<?php echo $e($today); ?>">
                <input type="hidden" name="range" value="<?php echo $e($range_filter); ?>">
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small fw-bold text-muted"><?php echo $date_basis === 'payment' ? 'Payment Date From' : 'Issue Date From'; ?></label>
                    <input type="date" name="date_from" value="<?php echo $e($date_from); ?>" class="form-control rounded-pill">
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small fw-bold text-muted"><?php echo $date_basis === 'payment' ? 'Payment Date To' : 'Issue Date To'; ?></label>
                    <input type="date" name="date_to" value="<?php echo $e($date_to); ?>" class="form-control rounded-pill">
                </div>
                <div class="col-12 col-md-4 col-xl-2">
                    <label class="form-label small fw-bold text-muted">Session</label>
                    <select name="session_id" class="form-select rounded-pill">
                        <option value="0">All Sessions</option>
                        <?php foreach ($sessions as $session): ?>
                            <option value="<?php echo (int)$session['id']; ?>" <?php echo $session_filter === (int)$session['id'] ? 'selected' : ''; ?>>
                                <?php echo $e($session['session_name']); ?><?php echo !empty($session['is_active']) ? ' (Active)' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-6 col-xl-2">
                    <label class="form-label small fw-bold text-muted">Program</label>
                    <select name="technology_id" class="form-select rounded-pill">
                        <option value="0">All Programs</option>
                        <?php foreach ($technologies as $technology): ?>
                            <option value="<?php echo (int)$technology['id']; ?>" <?php echo $technology_filter === (int)$technology['id'] ? 'selected' : ''; ?>>
                                <?php echo $e($technology['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small fw-bold text-muted">Status</label>
                    <select name="status" class="form-select rounded-pill">
                        <?php 
                        $statusOptions = [
                            'all' => 'All Status',
                            'pending_admission' => 'Form Sold - Pending Admission',
                            'admitted' => 'Admitted',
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
                <div class="col-6 col-md-3 col-xl-1">
                    <label class="form-label small fw-bold text-muted">Date Basis</label>
                    <select name="date_basis" class="form-select rounded-pill">
                        <option value="issue" <?php echo $date_basis === 'issue' ? 'selected' : ''; ?>>Issue Date</option>
                        <option value="payment" <?php echo $date_basis === 'payment' ? 'selected' : ''; ?>>Payment Date</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-1 d-grid">
                    <button type="submit" class="btn btn-primary rounded-pill fw-semibold">Apply</button>
                </div>
            </form>
            <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
                <a class="btn btn-sm <?php echo $range_filter === 'today' ? 'btn-primary' : 'btn-outline-secondary'; ?> rounded-pill px-3" href="admission_reports.php?date_from=<?php echo $e($today); ?>&date_to=<?php echo $e($today); ?>&session_id=<?php echo (int)$session_filter; ?>&technology_id=<?php echo (int)$technology_filter; ?>&status=<?php echo $e($status_filter); ?>&date_basis=<?php echo $e($date_basis); ?>&range=today" data-admission-report-range="today" data-date-from="<?php echo $e($today); ?>" data-date-to="<?php echo $e($today); ?>">Today</a>
                <a class="btn btn-sm <?php echo $range_filter === 'week' ? 'btn-primary' : 'btn-outline-secondary'; ?> rounded-pill px-3" href="admission_reports.php?date_from=<?php echo $e($week_from); ?>&date_to=<?php echo $e($today); ?>&session_id=<?php echo (int)$session_filter; ?>&technology_id=<?php echo (int)$technology_filter; ?>&status=<?php echo $e($status_filter); ?>&date_basis=<?php echo $e($date_basis); ?>&range=week" data-admission-report-range="week" data-date-from="<?php echo $e($week_from); ?>" data-date-to="<?php echo $e($today); ?>">This Week</a>
                <a class="btn btn-sm <?php echo $range_filter === 'month' ? 'btn-primary' : 'btn-outline-secondary'; ?> rounded-pill px-3" href="admission_reports.php?date_from=<?php echo $e($month_from); ?>&date_to=<?php echo $e($today); ?>&session_id=<?php echo (int)$session_filter; ?>&technology_id=<?php echo (int)$technology_filter; ?>&status=<?php echo $e($status_filter); ?>&date_basis=<?php echo $e($date_basis); ?>&range=month" data-admission-report-range="month" data-date-from="<?php echo $e($month_from); ?>" data-date-to="<?php echo $e($today); ?>">This Month</a>
            </div>
        </div>
    </div>

    <!-- 6 Normal, Compact KPI Cards in a Single Row on Desktop -->
    <div class="row g-3 mb-4">
        <!-- 1: Forms Issued / Paid Voucher Rows -->
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3">
                    <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.68rem; letter-spacing: 0.03em;"><?php echo $e($basisIssuedLabel); ?></div>
                    <div class="sa-kpi-value fw-bold text-dark my-1"><?php echo $fmtInt($funnelKPIs['forms_issued']); ?></div>
                    <div class="text-muted text-truncate sa-kpi-subtext">
                        <?php if ($status_filter === 'all'): ?>
                            Unpaid: <?php echo $fmtInt($funnelKPIs['unpaid_ghosted']); ?><?php echo ($funnelKPIs['unpaid_overdue'] ?? 0) > 0 ? ' · Overdue: ' . $fmtInt($funnelKPIs['unpaid_overdue']) : ''; ?><?php echo $funnelKPIs['cancelled_vouchers'] > 0 ? ' · Cancelled: ' . $fmtInt($funnelKPIs['cancelled_vouchers']) : ''; ?>
                        <?php else: ?>
                            Filtered: <?php echo $e($statusLabel($status_filter)); ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2: Forms Sold -->
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3">
                    <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.68rem; letter-spacing: 0.03em;">Forms Sold</div>
                    <div class="sa-kpi-value fw-bold text-dark my-1"><?php echo $fmtInt($funnelKPIs['forms_sold']); ?></div>
                    <div class="text-muted text-truncate sa-kpi-subtext"><?php echo $e($basisSoldSubtext); ?></div>
                </div>
            </div>
        </div>

        <!-- 3: Form Revenue -->
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3">
                    <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.68rem; letter-spacing: 0.03em;">Form Revenue</div>
                    <div class="sa-kpi-value fw-bold text-success my-1"><?php echo $e($currency); ?> <?php echo $fmtMoney($funnelKPIs['form_revenue']); ?></div>
                    <div class="text-muted text-truncate sa-kpi-subtext"><?php echo $e($basisRevenueSubtext); ?></div>
                </div>
            </div>
        </div>

        <!-- 4: Admissions Confirmed -->
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3">
                    <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.68rem; letter-spacing: 0.03em;">Admissions Confirmed</div>
                    <div class="sa-kpi-value fw-bold text-primary my-1"><?php echo $fmtInt($funnelKPIs['admissions_confirmed']); ?></div>
                    <div class="text-muted text-truncate sa-kpi-subtext">Enrolled students</div>
                </div>
            </div>
        </div>

        <!-- 5: Conversion Rate -->
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3">
                    <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.68rem; letter-spacing: 0.03em;">Conversion Rate</div>
                    <div class="sa-kpi-value fw-bold text-dark my-1"><?php echo $funnelKPIs['conversion_rate']; ?>%</div>
                    <div class="text-muted text-truncate sa-kpi-subtext"><?php echo $status_filter === 'all' ? 'Admitted from sold forms' : 'Overall period rate'; ?></div>
                </div>
            </div>
        </div>

        <!-- 6: Pending Follow-up -->
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3">
                    <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.68rem; letter-spacing: 0.03em;">Pending Follow-up</div>
                    <div class="sa-kpi-value fw-bold text-warning my-1"><?php echo $fmtInt($funnelKPIs['pending_followup']); ?></div>
                    <div class="text-muted text-truncate sa-kpi-subtext">Paid, not admitted</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Essential, Relevant Tables (Clean with padded row sides) -->
    <div class="row g-4 mb-4">
        <!-- 1. Form Sales & Funnel Summary -->
        <div class="col-12 col-xl-5">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header bg-white border-0 px-4 pt-4 pb-2">
                    <h6 class="fw-bold mb-1">Form Sales &amp; Funnel Summary</h6>
                    <div class="text-muted small">Status breakdown and form fee collection.</div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 sa-report-table">
                        <thead class="table-light">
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
            </div>
        </div>

        <!-- 2. Program-wise Form Sales vs Admissions -->
        <div class="col-12 col-xl-7">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header bg-white border-0 px-4 pt-4 pb-2">
                    <h6 class="fw-bold mb-1">Form Sales by Program</h6>
                    <div class="text-muted small">Use this for answers like: Today, Artificial Intelligence forms issued, sold, revenue, and admissions.</div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 sa-report-table">
                        <thead class="table-light">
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
                                <tr><td colspan="8" class="text-center text-muted py-4">No program data found for selected filters.</td></tr>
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
            </div>
        </div>

        <!-- 3. Actionable Leads / Recent Vouchers (Full Width) -->
        <div class="col-12">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header bg-white border-0 px-4 pt-4 pb-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <h6 class="fw-bold mb-1">Actionable Leads / Recent Vouchers</h6>
                        <div class="text-muted small">Sorted with pending admission follow-ups first for immediate administrative action.</div>
                    </div>
                    <div class="text-muted small">
                        <?php if ($actionableTotal > count($actionableLeads)): ?>
                            Showing first <?php echo $fmtInt(count($actionableLeads)); ?> of <?php echo $fmtInt($actionableTotal); ?> records
                        <?php else: ?>
                            Showing <?php echo $fmtInt(count($actionableLeads)); ?> records
                        <?php endif; ?>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 sa-report-table">
                        <thead class="table-light">
                            <tr>
                                <th>Candidate Name</th>
                                <th>Phone</th>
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
                                <tr><td colspan="8" class="text-center text-muted py-5">No admission form vouchers found for selected filters.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($actionableLeads as $lead): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-dark"><?php echo $e($lead['candidate_name']); ?></div>
                                        <?php if (!empty($lead['father_name'])): ?>
                                            <div class="small text-muted">S/O <?php echo $e($lead['father_name']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($lead['phone'])): ?>
                                            <a href="tel:<?php echo $e(preg_replace('/[^0-9+]/', '', (string)$lead['phone'])); ?>" class="text-decoration-none text-dark fw-medium d-inline-flex align-items-center gap-1">
                                                <i class="fas fa-phone text-primary small"></i>
                                                <span><?php echo $e($lead['phone']); ?></span>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border"><?php echo $e($lead['program_name']); ?></span>
                                    </td>
                                    <td>
                                        <span class="font-monospace fw-bold text-secondary"><?php echo $e($lead['voucher_no'] ?: '#' . $lead['id']); ?></span>
                                    </td>
                                    <td>
                                        <span class="badge rounded-pill <?php echo $statusBadge($lead['funnel_status']); ?> px-3 py-1">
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
                                            <?php elseif ($lead['funnel_status'] === 'pending_admission' && !empty($lead['voucher_no'])): ?>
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
            </div>
        </div>
    </div>
</div>

<script nonce="<?php echo htmlspecialchars(CSP_NONCE, ENT_QUOTES, 'UTF-8'); ?>">
(function () {
    const form = document.getElementById('admissionReportFilters');
    if (!form) return;

    const openReport = function () {
        const params = new URLSearchParams(new FormData(form));
        const url = 'admission_reports.php?' + params.toString();
        if (typeof window.loadModule === 'function') {
            window.loadModule(url);
        } else {
            window.location.href = url;
        }
    };

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        event.stopPropagation();
        openReport();
    });

    form.querySelectorAll('input[name="date_from"], input[name="date_to"]').forEach(function (input) {
        input.addEventListener('change', function () {
            if (form.elements.range) {
                form.elements.range.value = '';
            }
        });
    });

    document.querySelectorAll('[data-admission-report-range]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            const selectedRange = button.dataset.admissionReportRange || '';
            const currentRange = form.elements.range ? form.elements.range.value : '';
            const isUnselecting = currentRange === selectedRange;
            form.elements.date_from.value = isUnselecting ? (form.dataset.defaultFrom || form.elements.date_from.value) : (button.dataset.dateFrom || form.elements.date_from.value);
            form.elements.date_to.value = isUnselecting ? (form.dataset.defaultTo || form.elements.date_to.value) : (button.dataset.dateTo || form.elements.date_to.value);
            if (form.elements.range) {
                form.elements.range.value = isUnselecting ? '' : selectedRange;
            }
            openReport();
        });
    });
})();
</script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
