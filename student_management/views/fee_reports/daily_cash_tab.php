<?php
/**
 * views/fee_reports/daily_cash_tab.php
 * ScholarAIMS - Daily Cash Collection Register & Cashier Audit Tab View Partial
 * Initial report slice informed by the FoxPro fee_daily workflow.
 * Requires: $daily_cash_report (array|null)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$dailyData = $daily_cash_report ?? [
    'target_date'        => date('Y-m-d'),
    'is_range'           => false,
    'total_collected'    => 0.0,
    'cash_total'         => 0.0,
    'bank_total'         => 0.0,
    'transaction_count'  => 0,
    'unique_students'    => 0,
    'cashier_breakdown'  => [],
    'available_cashiers' => [],
    'rows'               => [],
    'filters'            => [
        'date'           => date('Y-m-d'),
        'start_date'     => '',
        'end_date'       => '',
        'payment_method' => 'all',
        'cashier_id'     => '',
        'search'         => '',
    ]
];

$activeFilters = $dailyData['filters'] ?? [];
$rows = $dailyData['rows'] ?? [];
$cashiers = $dailyData['available_cashiers'] ?? [];
$breakdowns = $dailyData['cashier_breakdown'] ?? [];
$technologies = $dailyData['available_technologies'] ?? [];
$yearBreakdowns = $dailyData['year_breakdown'] ?? [];
$targetDateDisplay = !empty($dailyData['target_date']) ? date('M d, Y', strtotime($dailyData['target_date'])) : date('M d, Y');

$currSymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';

// Build CSV Export URL with active filters
$exportParams = [
    'action'              => 'export_daily_cash_csv',
    'daily_date'          => $activeFilters['date'] ?? '',
    'daily_start_date'    => $activeFilters['start_date'] ?? '',
    'daily_end_date'      => $activeFilters['end_date'] ?? '',
    'payment_method'      => $activeFilters['payment_method'] ?? 'all',
    'cashier_id'          => $activeFilters['cashier_id'] ?? '',
    'daily_technology_id' => $activeFilters['technology_id'] ?? 0,
    'daily_shift'         => $activeFilters['shift'] ?? 'all',
    'daily_academic_year' => $activeFilters['academic_year'] ?? 'all',
    'search'              => $activeFilters['search'] ?? '',
];
$exportUrl = 'fee_reports.php?' . http_build_query($exportParams);

// Build Print Register URL with active filters
$printParams = [
    'type'                => 'daily_cash',
    'daily_date'          => $activeFilters['date'] ?? '',
    'daily_start_date'    => $activeFilters['start_date'] ?? '',
    'daily_end_date'      => $activeFilters['end_date'] ?? '',
    'payment_method'      => $activeFilters['payment_method'] ?? 'all',
    'cashier_id'          => $activeFilters['cashier_id'] ?? '',
    'daily_technology_id' => $activeFilters['technology_id'] ?? 0,
    'daily_shift'         => $activeFilters['shift'] ?? 'all',
    'daily_academic_year' => $activeFilters['academic_year'] ?? 'all',
    'search'              => $activeFilters['search'] ?? '',
];
$printUrl = 'print_fee_report.php?' . http_build_query($printParams);
?>

<div class="card border-0 shadow-sm rounded-4 fee-report-main-card">
    <div class="card-body p-4">
        <!-- Section Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center">
                    <i class="fas fa-cash-register text-success me-2"></i>Daily Cash Collection Register &amp; Cashier Audit
                </h5>
                <p class="text-muted font-size-13 mb-0">
                    Transaction collection register with operator/cashier audit tracking and academic-year grouping, informed by the legacy FoxPro <code>fee_daily</code> workflow.
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-secondary border px-3 py-2 rounded-pill font-size-12">
                    <i class="fas fa-calendar-check me-1 text-success"></i> Date Basis: Payment Captured Date (<code>p.payment_date</code>)
                </span>
                <a href="<?= htmlspecialchars($printUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-dark rounded-pill px-3 py-1.5 fw-bold" id="printDailyCashBtn">
                    <i class="fas fa-print me-1"></i> Print Register
                </a>
                <a href="<?= htmlspecialchars($exportUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-success rounded-pill px-3 py-1.5 fw-bold" id="exportDailyCashBtn">
                    <i class="fas fa-file-csv me-1"></i> Export Daily CSV
                </a>
            </div>
        </div>

        <!-- Daily Collection Filter Form -->
        <div class="p-3 rounded-3 bg-light border mb-4">
            <form method="GET" action="fee_reports.php" class="row g-2 align-items-end" id="dailyCashFilterForm">
                <input type="hidden" name="tab" value="daily_cash">

                <div class="col-12 col-sm-6 col-md-2">
                    <label for="dailyFilterDate" class="form-label font-size-12 fw-bold text-secondary mb-1">
                        <i class="fas fa-calendar-day me-1 text-primary"></i>Collection Date
                    </label>
                    <input type="date" class="form-control form-control-sm rounded-3" id="dailyFilterDate" name="daily_date" value="<?= htmlspecialchars($activeFilters['date'] ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="col-12 col-sm-6 col-md-2">
                    <label for="dailyFilterTechnology" class="form-label font-size-12 fw-bold text-secondary mb-1">
                        <i class="fas fa-graduation-cap me-1 text-primary"></i>Program / Tech
                    </label>
                    <select class="form-select form-select-sm rounded-3" id="dailyFilterTechnology" name="daily_technology_id">
                        <option value="0">All Programs</option>
                        <?php foreach ($technologies as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= ((int)($activeFilters['technology_id'] ?? 0) === (int)$t['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-2">
                    <label for="dailyFilterAcademicYear" class="form-label font-size-12 fw-bold text-secondary mb-1">
                        <i class="fas fa-layer-group me-1 text-info"></i>Academic Year
                    </label>
                    <select class="form-select form-select-sm rounded-3" id="dailyFilterAcademicYear" name="daily_academic_year">
                        <option value="all" <?= ($activeFilters['academic_year'] ?? 'all') === 'all' ? 'selected' : '' ?>>All Years</option>
                        <option value="1" <?= ($activeFilters['academic_year'] ?? '') === '1' ? 'selected' : '' ?>>1st Year</option>
                        <option value="2" <?= ($activeFilters['academic_year'] ?? '') === '2' ? 'selected' : '' ?>>2nd Year</option>
                        <option value="3" <?= ($activeFilters['academic_year'] ?? '') === '3' ? 'selected' : '' ?>>3rd Year</option>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-1">
                    <label for="dailyFilterShift" class="form-label font-size-12 fw-bold text-secondary mb-1">
                        <i class="fas fa-clock me-1 text-secondary"></i>Shift
                    </label>
                    <select class="form-select form-select-sm rounded-3" id="dailyFilterShift" name="daily_shift">
                        <option value="all" <?= ($activeFilters['shift'] ?? 'all') === 'all' ? 'selected' : '' ?>>All</option>
                        <option value="Morning" <?= ($activeFilters['shift'] ?? '') === 'Morning' ? 'selected' : '' ?>>Morning</option>
                        <option value="Evening" <?= ($activeFilters['shift'] ?? '') === 'Evening' ? 'selected' : '' ?>>Evening</option>
                        <option value="Weekend" <?= ($activeFilters['shift'] ?? '') === 'Weekend' ? 'selected' : '' ?>>Weekend</option>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-2">
                    <label for="dailyFilterMethod" class="form-label font-size-12 fw-bold text-secondary mb-1">
                        <i class="fas fa-wallet me-1 text-warning"></i>Method
                    </label>
                    <select class="form-select form-select-sm rounded-3" id="dailyFilterMethod" name="payment_method">
                        <option value="all" <?= ($activeFilters['payment_method'] ?? 'all') === 'all' ? 'selected' : '' ?>>All Methods</option>
                        <option value="cash" <?= ($activeFilters['payment_method'] ?? '') === 'cash' ? 'selected' : '' ?>>Cash Only</option>
                        <option value="bank" <?= ($activeFilters['payment_method'] ?? '') === 'bank' ? 'selected' : '' ?>>Bank Deposit</option>
                        <option value="bank_transfer" <?= ($activeFilters['payment_method'] ?? '') === 'bank_transfer' ? 'selected' : '' ?>>Bank Transfer</option>
                        <option value="online" <?= ($activeFilters['payment_method'] ?? '') === 'online' ? 'selected' : '' ?>>Online Payment</option>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-2">
                    <label for="dailyFilterCashier" class="form-label font-size-12 fw-bold text-secondary mb-1">
                        <i class="fas fa-user-check me-1 text-info"></i>Operator
                    </label>
                    <select class="form-select form-select-sm rounded-3" id="dailyFilterCashier" name="cashier_id">
                        <option value="">All Operators</option>
                        <?php foreach ($cashiers as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= ((string)($activeFilters['cashier_id'] ?? '') === (string)$c['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-sm-8 col-md-3">
                    <label for="dailyFilterSearch" class="form-label font-size-12 fw-bold text-secondary mb-1">
                        <i class="fas fa-search me-1 text-muted"></i>Search Student / Challan
                    </label>
                    <input type="text" class="form-control form-control-sm rounded-3" id="dailyFilterSearch" name="search" placeholder="Name, Roll #, Challan #" value="<?= htmlspecialchars($activeFilters['search'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="col-12 col-sm-4 col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-sm btn-primary rounded-3 w-100 fw-semibold" title="Apply Filters">
                        <i class="fas fa-filter"></i>
                    </button>
                    <a href="fee_reports.php?tab=daily_cash" class="btn btn-sm btn-outline-secondary rounded-3" id="dailyCashResetBtn" title="Reset Today">
                        <i class="fas fa-redo"></i>
                    </a>
                </div>
            </form>
        </div>

        <!-- Summary Stat Cards -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="p-3 rounded-3 border bg-white shadow-none h-100 fee-recon-stat-box border-success-subtle">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Total Daily Collections</span>
                        <div class="fee-recon-stat-icon bg-success-subtle text-success">
                            <i class="fas fa-coins"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-success mb-1 font-size-22">
                        <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$dailyData['total_collected'], 2) ?>
                    </h4>
                    <span class="font-size-12 text-muted">
                        <?= (int)$dailyData['transaction_count'] ?> receipts on <?= htmlspecialchars($targetDateDisplay, ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="p-3 rounded-3 border bg-white shadow-none h-100 fee-recon-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Cash Register Total</span>
                        <div class="fee-recon-stat-icon bg-primary-subtle text-primary">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-primary mb-1 font-size-22">
                        <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$dailyData['cash_total'], 2) ?>
                    </h4>
                    <span class="font-size-12 text-muted">
                        Counter physical cash in hand
                    </span>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="p-3 rounded-3 border bg-white shadow-none h-100 fee-recon-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Bank &amp; Digital Collections</span>
                        <div class="fee-recon-stat-icon bg-info-subtle text-info">
                            <i class="fas fa-university"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-info mb-1 font-size-22">
                        <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$dailyData['bank_total'], 2) ?>
                    </h4>
                    <span class="font-size-12 text-muted">
                        Bank transfers &amp; online deposits
                    </span>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="p-3 rounded-3 border bg-white shadow-none h-100 fee-recon-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Unique Students Settled</span>
                        <div class="fee-recon-stat-icon bg-dark-subtle text-dark">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-dark mb-1 font-size-22">
                        <?= (int)$dailyData['unique_students'] ?>
                    </h4>
                    <span class="font-size-12 text-muted">
                        Across <?= (int)$dailyData['transaction_count'] ?> voucher receipts
                    </span>
                </div>
            </div>
        </div>

        <!-- Cashier Breakdown Bar (if multiple operators) -->
        <?php if (!empty($breakdowns)): ?>
            <div class="p-3 rounded-3 bg-light border mb-3 d-flex flex-wrap align-items-center gap-2">
                <span class="fw-bold text-dark font-size-12 me-2 text-uppercase tracking-wider">
                    <i class="fas fa-id-badge me-1 text-muted"></i>Operator Breakdown:
                </span>
                <?php foreach ($breakdowns as $cb): ?>
                    <span class="badge bg-white text-dark border px-3 py-2 rounded-pill font-size-12">
                        <i class="fas fa-user-circle text-primary me-1"></i>
                        <strong><?= htmlspecialchars($cb['cashier_name'], ENT_QUOTES, 'UTF-8') ?></strong>:
                        <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$cb['total_amount'], 2) ?>
                        <span class="text-muted ms-1">(<?= (int)$cb['count'] ?> txns)</span>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Academic Year Subtotals Bar (FoxPro fee_daily_yearwise parity) -->
        <?php if (!empty($yearBreakdowns)): ?>
            <div class="p-3 rounded-3 bg-light border mb-4 d-flex flex-wrap align-items-center gap-2">
                <span class="fw-bold text-dark font-size-12 me-2 text-uppercase tracking-wider">
                    <i class="fas fa-layer-group me-1 text-primary"></i>Academic Year Subtotals:
                </span>
                <?php foreach ($yearBreakdowns as $yb): ?>
                    <span class="badge bg-white text-dark border px-3 py-2 rounded-pill font-size-12">
                        <i class="fas fa-graduation-cap text-info me-1"></i>
                        <strong><?= htmlspecialchars($yb['year_label'], ENT_QUOTES, 'UTF-8') ?></strong>:
                        <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$yb['total_amount'], 2) ?>
                        <span class="text-muted ms-1">(<?= (int)$yb['count'] ?> txns)</span>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Daily Cash Transactions Table -->
        <div class="table-responsive">
            <table class="table align-middle table-hover mb-0 fee-report-table" id="dailyCashTable" style="width: 100%;">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3" style="width: 9%;">RECEIPT #</th>
                        <th style="width: 12%;">CAPTURED AT</th>
                        <th style="width: 13%;">CHALLAN / CONSUMER</th>
                        <th style="width: 18%;">STUDENT DETAILS</th>
                        <th style="width: 14%;">PROGRAM / YEAR / SHIFT</th>
                        <th style="width: 12%;">METHOD / REF</th>
                        <th style="width: 12%;">CASHIER / OPERATOR</th>
                        <th class="text-end pe-3" style="width: 10%;">AMOUNT (<?= htmlspecialchars($currCode, ENT_QUOTES, 'UTF-8') ?>)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr class="daily-cash-empty-row">
                            <td colspan="8" class="text-center py-5 border-0">
                                <div class="sa-table-empty-state">
                                    <div class="sa-table-empty-icon icon-success">
                                        <i class="fas fa-cash-register"></i>
                                    </div>
                                    <div class="sa-table-empty-title">No cash or bank collections recorded</div>
                                    <p class="sa-table-empty-desc mb-3">
                                        No fee payment transactions were captured for <strong><?= htmlspecialchars($targetDateDisplay, ENT_QUOTES, 'UTF-8') ?></strong> with the selected filters.
                                    </p>
                                    <div class="sa-table-empty-actions">
                                        <a href="fee_reports.php?tab=collections" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold">
                                            <i class="fas fa-calendar-alt me-1"></i> View Full Month Collections
                                        </a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r):
                            $method = strtolower($r['payment_method'] ?? 'cash');
                            $methodBadge = match($method) {
                                'cash' => 'bg-success-subtle text-success border border-success-subtle',
                                'bank', 'bank_transfer' => 'bg-info-subtle text-info border border-info-subtle',
                                default => 'bg-primary-subtle text-primary border border-primary-subtle'
                            };
                            $methodIcon = match($method) {
                                'cash' => 'fa-money-bill-wave',
                                'bank', 'bank_transfer' => 'fa-university',
                                default => 'fa-credit-card'
                            };
                        ?>
                            <tr class="daily-cash-row">
                                <td class="ps-3" data-label="Receipt #">
                                    <span class="badge bg-light text-primary border font-size-12 px-2 py-1 font-monospace">
                                        RCPT-#<?= (int)$r['receipt_id'] ?>
                                    </span>
                                </td>
                                <td data-label="Captured At">
                                    <div class="fw-semibold text-dark font-size-13">
                                        <?= date('M d, Y', strtotime($r['payment_date'])) ?>
                                    </div>
                                    <?php if (!empty($r['recorded_at'])): ?>
                                        <span class="font-size-11 text-muted">
                                            <?= date('h:i A', strtotime($r['recorded_at'])) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Challan / Consumer">
                                    <div class="fw-bold text-dark font-size-13 font-monospace">
                                        <?= htmlspecialchars($r['challan_number'] ?? $r['consumer_number'] ?? ('INV-' . $r['invoice_id']), ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                    <span class="font-size-11 text-muted d-block text-truncate" style="max-width: 140px;" title="<?= htmlspecialchars($r['invoice_title'] ?? '') ?>">
                                        <?= htmlspecialchars($r['invoice_title'] ?? 'Fee Invoice') ?>
                                    </span>
                                </td>
                                <td data-label="Student Details">
                                    <div class="fw-bold text-dark font-size-13">
                                        <?= htmlspecialchars($r['student_name'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                    <span class="font-size-11 text-muted d-block font-monospace">
                                        Roll: <?= htmlspecialchars($r['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td data-label="Program / Year / Shift">
                                    <?php if (!empty($r['program_name']) && $r['program_name'] !== 'N/A'): ?>
                                        <div class="fw-semibold text-primary font-size-12 mb-0.5">
                                            <?= htmlspecialchars($r['program_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                    <?php endif; ?>
                                    <span class="badge bg-light text-dark border font-size-11 px-2 py-0.5">
                                        <?= htmlspecialchars($r['academic_year_label'] ?? $r['class_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <?php if (!empty($r['shift'])): ?>
                                        <span class="badge bg-secondary-subtle text-secondary font-size-10 px-1.5 py-0.5 ms-1">
                                            <?= htmlspecialchars($r['shift'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Method / Ref">
                                    <span class="badge rounded-pill px-2 py-1 font-size-11 <?= $methodBadge ?>">
                                        <i class="fas <?= $methodIcon ?> me-1"></i><?= ucfirst(str_replace('_', ' ', $method)) ?>
                                    </span>
                                    <?php if (!empty($r['transaction_ref'])): ?>
                                        <span class="font-size-10 text-muted d-block font-monospace mt-0.5" title="<?= htmlspecialchars($r['transaction_ref'], ENT_QUOTES, 'UTF-8') ?>">
                                            Ref: <?= htmlspecialchars($r['transaction_ref'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Cashier / Operator">
                                    <div class="d-flex align-items-center gap-1.5">
                                        <i class="fas fa-user-tie text-secondary font-size-12"></i>
                                        <span class="font-size-12 fw-semibold text-dark">
                                            <?= htmlspecialchars($r['cashier_name'] ?? 'System Administrator', ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </div>
                                </td>
                                <td class="text-end pe-3" data-label="Amount">
                                    <span class="font-size-14 fw-bold text-success font-monospace">
                                        <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$r['amount'], 2) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot class="table-light">
                        <tr class="fw-bold font-size-13 text-dark">
                            <td colspan="5" class="ps-3">
                                DAILY REGISTER TOTALS (<?= count($rows) ?> TRANSACTIONS):
                            </td>
                            <td colspan="2" class="text-end text-muted font-size-12">
                                Cash: <strong class="text-primary font-monospace"><?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$dailyData['cash_total'], 2) ?></strong>
                                &bull; Bank: <strong class="text-info font-monospace"><?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$dailyData['bank_total'], 2) ?></strong>
                            </td>
                            <td class="text-end pe-3 font-monospace text-success font-size-14">
                                <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$dailyData['total_collected'], 2) ?>
                            </td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>
