<?php
/**
 * ScholarAIMS - Admission Reports Presentation Shell
 * Clean, lightweight layout aligned with admission_form_vouchers.php
 */
defined('APP_SECURE') or define('APP_SECURE', true);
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
    <style nonce="<?php echo htmlspecialchars(CSP_NONCE, ENT_QUOTES, 'UTF-8'); ?>">
        @media (max-width: 767.98px) {
            .sa-mix-col-border {
                border-right: none !important;
                border-bottom: 1px solid #e9ecef;
            }
        }
    </style>
</head>
<body class="bg-light">
<?php include __DIR__ . '/../../../includes/layout/nav.php'; ?>
<?php endif; ?>

<div class="sa-module-page finance-container">
    <!-- Page Header (Matches admission_form_vouchers.php) -->
    <div class="d-md-flex align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                <i class="fas fa-chart-line text-primary"></i>
                <span>Admission Reports</span>
            </h4>
            <div class="text-muted small">Track form sales, confirmed admissions, program split, and same-period comparison.</div>
        </div>
        <div class="page-actions d-flex flex-wrap gap-2 mt-3 mt-md-0">
            <a href="admission_form_vouchers.php" data-module="admission_form_vouchers.php" class="btn btn-outline-primary rounded-pill px-4">
                <i class="fas fa-file-signature me-1"></i> Form Vouchers
            </a>
            <a href="students.php" data-module="students.php" class="btn btn-primary rounded-pill px-4">
                <i class="fas fa-users me-1"></i> Admissions
            </a>
        </div>
    </div>

    <!-- Filter Card (Matches admission_form_vouchers.php style & fully responsive) -->
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-4">
            <form method="get" action="admission_reports.php" class="row g-3 align-items-end">
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small fw-bold text-muted">Date From</label>
                    <input type="date" name="date_from" value="<?php echo $e($date_from); ?>" class="form-control rounded-pill">
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small fw-bold text-muted">Date To</label>
                    <input type="date" name="date_to" value="<?php echo $e($date_to); ?>" class="form-control rounded-pill">
                </div>
                <div class="col-12 col-md-4 col-xl-3">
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
                        <?php foreach ($validStatuses as $statusOption): ?>
                            <option value="<?php echo $e($statusOption); ?>" <?php echo $status_filter === $statusOption ? 'selected' : ''; ?>>
                                <?php echo $statusOption === 'all' ? 'All Status' : ucwords(str_replace('_', ' ', $statusOption)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-1 d-grid">
                    <button type="submit" class="btn btn-primary rounded-pill fw-semibold">Apply</button>
                </div>
            </form>
            <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
                <a class="btn btn-sm btn-outline-secondary rounded-pill px-3" href="admission_reports.php?date_from=<?php echo $e($today); ?>&date_to=<?php echo $e($today); ?>&session_id=<?php echo (int)$session_filter; ?>&technology_id=<?php echo (int)$technology_filter; ?>&status=<?php echo $e($status_filter); ?>">Today</a>
                <a class="btn btn-sm btn-outline-secondary rounded-pill px-3" href="admission_reports.php?date_from=<?php echo $e($week_from); ?>&date_to=<?php echo $e($today); ?>&session_id=<?php echo (int)$session_filter; ?>&technology_id=<?php echo (int)$technology_filter; ?>&status=<?php echo $e($status_filter); ?>">This Week</a>
                <a class="btn btn-sm btn-outline-secondary rounded-pill px-3" href="admission_reports.php?date_from=<?php echo $e($month_from); ?>&date_to=<?php echo $e($today); ?>&session_id=<?php echo (int)$session_filter; ?>&technology_id=<?php echo (int)$technology_filter; ?>&status=<?php echo $e($status_filter); ?>">This Month</a>
            </div>
        </div>
    </div>

    <!-- KPI Summary Row 1 -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 p-md-4">
                    <div class="text-muted small fw-bold text-uppercase">Confirmed Admissions</div>
                    <div class="display-6 fw-bold text-dark my-1"><?php echo $fmtInt($totalAdmissions); ?></div>
                    <div class="small text-muted">Active: <?php echo $fmtInt($admissionTotals['active_admissions'] ?? 0); ?> · Pending: <?php echo $fmtInt($admissionTotals['pending_admissions'] ?? 0); ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 p-md-4">
                    <div class="text-muted small fw-bold text-uppercase">Today</div>
                    <div class="display-6 fw-bold text-primary my-1"><?php echo $fmtInt($todayAdmissions); ?></div>
                    <div class="small text-muted"><?php echo $e(date('d M Y', strtotime($today))); ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 p-md-4">
                    <div class="text-muted small fw-bold text-uppercase">Same Period Last Year</div>
                    <div class="display-6 fw-bold <?php echo $difference >= 0 ? 'text-success' : 'text-danger'; ?> my-1">
                        <?php echo $difference >= 0 ? '+' : ''; ?><?php echo $fmtInt($difference); ?>
                    </div>
                    <div class="small text-muted"><?php echo $fmtInt($previousAdmissions); ?> admissions from <?php echo $e(date('d M', strtotime($previous_from))); ?> to <?php echo $e(date('d M Y', strtotime($previous_to))); ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 p-md-4">
                    <div class="text-muted small fw-bold text-uppercase">Form Voucher Funnel</div>
                    <div class="display-6 fw-bold text-dark my-1"><?php echo $conversionRate; ?>%</div>
                    <div class="small text-muted"><?php echo $fmtInt($convertedVouchers); ?> converted of <?php echo $fmtInt($paidVouchers); ?> paid · <?php echo $e($currency); ?> <?php echo $fmtMoney($voucherTotals['paid_amount'] ?? 0); ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- KPI Summary Row 2 -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 p-md-4">
                    <div class="text-muted small fw-bold text-uppercase">This Week</div>
                    <div class="display-6 fw-bold text-dark my-1"><?php echo $fmtInt($weekAdmissions); ?></div>
                    <div class="small text-muted"><?php echo $e(date('d M', strtotime($week_from))); ?> to <?php echo $e(date('d M Y', strtotime($today))); ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 p-md-4">
                    <div class="text-muted small fw-bold text-uppercase">This Month</div>
                    <div class="display-6 fw-bold text-primary my-1"><?php echo $fmtInt($monthAdmissions); ?></div>
                    <div class="small text-muted">Projected month end: <?php echo $fmtInt($monthProjection); ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 p-md-4">
                    <div class="text-muted small fw-bold text-uppercase">Daily Average</div>
                    <div class="display-6 fw-bold text-dark my-1"><?php echo $avgDailyAdmissions; ?></div>
                    <div class="small text-muted"><?php echo $fmtInt($daysInRange); ?> selected days</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 p-md-4">
                    <div class="text-muted small fw-bold text-uppercase">Admission Fee</div>
                    <div class="display-6 fw-bold text-success my-1"><?php echo $e($currency); ?> <?php echo $fmtMoney($admissionFeeSummary['paid_amount'] ?? 0); ?></div>
                    <div class="small text-muted">Invoiced <?php echo $e($currency); ?> <?php echo $fmtMoney($admissionFeeSummary['invoiced_amount'] ?? 0); ?> · Pending <?php echo $e($currency); ?> <?php echo $fmtMoney($admissionFeeSummary['pending_amount'] ?? 0); ?></div>
                </div>
            </div>
        </div>
    </div>


    <!-- Analytics & Breakdown Section (Clean standard cards matching admission_form_vouchers.php) -->
    <div class="row g-4 mb-4">
        <!-- Daily Admissions -->
        <div class="col-12 col-xl-7">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header bg-white border-0 p-4 pb-2">
                    <h6 class="fw-bold mb-1">Daily Admissions</h6>
                    <div class="text-muted small">Recent admission count by enrollment date.</div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th class="text-end">Admissions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($dailyAdmissions)): ?>
                                <tr><td colspan="2" class="text-center text-muted py-4">No admissions found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($dailyAdmissions as $row): ?>
                                <tr>
                                    <td><?php echo $e(date('d M Y', strtotime((string)$row['admission_date']))); ?></td>
                                    <td class="text-end fw-bold"><?php echo $fmtInt($row['total']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Form Voucher Status -->
        <div class="col-12 col-xl-5">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header bg-white border-0 p-4 pb-2">
                    <h6 class="fw-bold mb-1">Form Voucher Status</h6>
                    <div class="text-muted small">Admission form fee vouchers created in selected period.</div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Status</th>
                                <th class="text-end">Count</th>
                                <th class="text-end">Paid</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($voucherStatusRows)): ?>
                                <tr><td colspan="3" class="text-center text-muted py-4">No vouchers found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($voucherStatusRows as $row): ?>
                                <tr>
                                    <td>
                                        <span class="badge rounded-pill <?php echo $statusBadge($row['status']); ?>">
                                            <?php echo $e($pretty($row['status'])); ?>
                                        </span>
                                    </td>
                                    <td class="text-end fw-bold"><?php echo $fmtInt($row['total']); ?></td>
                                    <td class="text-end"><?php echo $e($currency); ?> <?php echo $fmtMoney($row['paid_amount']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Program Wise Admissions -->
        <div class="col-12 col-xl-6">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header bg-white border-0 p-4 pb-2">
                    <h6 class="fw-bold mb-1">Program Wise Admissions</h6>
                    <div class="text-muted small">Which technology/program is receiving admissions.</div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Program</th>
                                <th class="text-end">Admissions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($programAdmissions)): ?>
                                <tr><td colspan="2" class="text-center text-muted py-4">No program data found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($programAdmissions as $row): ?>
                                <tr>
                                    <td><?php echo $e($row['program_name']); ?></td>
                                    <td class="text-end fw-bold"><?php echo $fmtInt($row['total']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Class / Section Wise Admissions -->
        <div class="col-12 col-xl-6">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header bg-white border-0 p-4 pb-2">
                    <h6 class="fw-bold mb-1">Class / Section Wise Admissions</h6>
                    <div class="text-muted small">Useful for section load and seat planning.</div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Class</th>
                                <th>Section</th>
                                <th class="text-end">Admissions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($sectionAdmissions)): ?>
                                <tr><td colspan="3" class="text-center text-muted py-4">No section data found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($sectionAdmissions as $row): ?>
                                <tr>
                                    <td><?php echo $e($row['class_name']); ?></td>
                                    <td><?php echo $e($row['section_name']); ?></td>
                                    <td class="text-end fw-bold"><?php echo $fmtInt($row['total']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Admission Status Breakdown -->
        <div class="col-12 col-xl-5">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header bg-white border-0 p-4 pb-2">
                    <h6 class="fw-bold mb-1">Admission Status Breakdown</h6>
                    <div class="text-muted small">Pipeline health for selected filters.</div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Status</th>
                                <th class="text-end">Admissions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($statusAdmissions)): ?>
                                <tr><td colspan="2" class="text-center text-muted py-4">No status data found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($statusAdmissions as $row): ?>
                                <tr>
                                    <td>
                                        <span class="badge rounded-pill <?php echo $statusBadge($row['status']); ?>">
                                            <?php echo $e($pretty($row['status'] ?: 'N/A')); ?>
                                        </span>
                                    </td>
                                    <td class="text-end fw-bold"><?php echo $fmtInt($row['total']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Monthly Trend -->
        <div class="col-12 col-xl-7">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header bg-white border-0 p-4 pb-2">
                    <h6 class="fw-bold mb-1">Monthly Trend</h6>
                    <div class="text-muted small">Last 12 months from the selected end date.</div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Month</th>
                                <th class="text-end">Admissions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($monthlyTrend)): ?>
                                <tr><td colspan="2" class="text-center text-muted py-4">No monthly trend found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($monthlyTrend as $row): ?>
                                <tr>
                                    <td><?php echo $e(date('M Y', strtotime((string)$row['month_key'] . '-01'))); ?></td>
                                    <td class="text-end fw-bold"><?php echo $fmtInt($row['total']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Student Mix (Gender, Type, Shift) -->
        <div class="col-12 col-xl-6">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header bg-white border-0 p-4 pb-2">
                    <h6 class="fw-bold mb-1">Student Mix</h6>
                    <div class="text-muted small">Gender, admission type, and shift split.</div>
                </div>
                <div class="row g-0">
                    <div class="col-md-4 border-end sa-mix-col-border">
                        <div class="px-4 py-2 fw-semibold small text-muted text-uppercase">Gender</div>
                        <table class="table table-sm align-middle mb-0">
                            <tbody>
                                <?php if (empty($genderAdmissions)): ?><tr><td class="text-muted py-3 px-4">No data</td></tr><?php endif; ?>
                                <?php foreach ($genderAdmissions as $row): ?>
                                    <tr><td class="px-4"><?php echo $e($pretty($row['gender'])); ?></td><td class="text-end fw-bold px-4"><?php echo $fmtInt($row['total']); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="col-md-4 border-end sa-mix-col-border">
                        <div class="px-4 py-2 fw-semibold small text-muted text-uppercase">Type</div>
                        <table class="table table-sm align-middle mb-0">
                            <tbody>
                                <?php if (empty($typeAdmissions)): ?><tr><td class="text-muted py-3 px-4">No data</td></tr><?php endif; ?>
                                <?php foreach ($typeAdmissions as $row): ?>
                                    <tr><td class="px-4"><?php echo $e($pretty($row['admission_type'])); ?></td><td class="text-end fw-bold px-4"><?php echo $fmtInt($row['total']); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="col-md-4">
                        <div class="px-4 py-2 fw-semibold small text-muted text-uppercase">Shift</div>
                        <table class="table table-sm align-middle mb-0">
                            <tbody>
                                <?php if (empty($shiftAdmissions)): ?><tr><td class="text-muted py-3 px-4">No data</td></tr><?php endif; ?>
                                <?php foreach ($shiftAdmissions as $row): ?>
                                    <tr><td class="px-4"><?php echo $e($pretty($row['shift_name'])); ?></td><td class="text-end fw-bold px-4"><?php echo $fmtInt($row['total']); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Admissions -->
        <div class="col-12 col-xl-6">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header bg-white border-0 p-4 pb-2">
                    <h6 class="fw-bold mb-1">Recent Admissions</h6>
                    <div class="text-muted small">Latest students matching the current filters.</div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Student</th>
                                <th>Program</th>
                                <th class="text-end">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentAdmissions)): ?>
                                <tr><td colspan="4" class="text-center text-muted py-4">No recent admissions found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($recentAdmissions as $row): ?>
                                <tr>
                                    <td><?php echo $e(date('d M Y', strtotime((string)$row['admission_date']))); ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?php echo $e($row['name']); ?></div>
                                        <div class="small text-muted"><?php echo $e($row['roll_no'] ?: 'Pending Roll'); ?> · <?php echo $e($row['class_name'] ?: 'No Class'); ?> <?php echo $e($row['section'] ?: ''); ?></div>
                                    </td>
                                    <td><?php echo $e($row['program_name']); ?></td>
                                    <td class="text-end">
                                        <span class="badge rounded-pill <?php echo $statusBadge($row['status']); ?>">
                                            <?php echo $e($pretty($row['status'] ?: 'N/A')); ?>
                                        </span>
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

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
