<?php
if (empty($other_fee_report)) return;

$otherFeeData = $other_fee_report;
$otherFeeRows = $otherFeeData['rows'] ?? [];
$otherFeeFilters = $otherFeeData['filters'] ?? [];
$currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currencyCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';
$otherFeeExportQuery = http_build_query([
    'action' => 'export_other_fee_csv',
    'other_fee_start_date' => $otherFeeFilters['start_date'] ?? '',
    'other_fee_end_date' => $otherFeeFilters['end_date'] ?? '',
    'other_fee_category' => $otherFeeFilters['category'] ?? 'all',
    'other_fee_balance_status' => $otherFeeFilters['balance_status'] ?? 'all',
    'other_fee_technology_id' => $otherFeeFilters['technology_id'] ?? 0,
    'other_fee_shift' => $otherFeeFilters['shift'] ?? 'all',
    'other_fee_academic_year' => $otherFeeFilters['academic_year'] ?? 'all',
    'other_fee_search' => $otherFeeFilters['search'] ?? '',
]);
?>

<div class="fee-report-section" id="otherFeeRegisterReport">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
        <div>
            <h5 class="mb-1 fw-bold text-dark">Other Fee Register</h5>
            <p class="mb-0 text-muted font-size-13">Auxiliary and <?= htmlspecialchars(FeeService::getCategoryLabel('sbte_board', $board_label ?? null), ENT_QUOTES, 'UTF-8') ?> charges</p>
        </div>
        <a id="exportOtherFeeRegisterBtn" class="btn btn-outline-success" href="fee_reports.php?<?= htmlspecialchars($otherFeeExportQuery, ENT_QUOTES, 'UTF-8') ?>">
            <i class="fas fa-file-csv me-2"></i>Export CSV
        </a>
    </div>

    <div class="alert alert-info py-2 font-size-13 mb-3">
        <strong>Date Basis:</strong> Invoice Issue Date (<code>i.created_at</code>). Stored item allocations are authoritative; older itemized invoices without allocations use a proportional header fallback, and invoices without item rows use approximate title classification. Receipt and cashier audit remains in Daily Collection because a payment is not attributable to one fee item when an invoice contains multiple heads.
    </div>

    <form id="otherFeeFilterForm" method="get" action="fee_reports.php" class="border-top border-bottom py-3 mb-3">
        <input type="hidden" name="tab" value="other_fees">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="otherFeeStartDate">From</label>
                <input class="form-control" type="date" id="otherFeeStartDate" name="other_fee_start_date" value="<?= htmlspecialchars($otherFeeFilters['start_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="otherFeeEndDate">To</label>
                <input class="form-control" type="date" id="otherFeeEndDate" name="other_fee_end_date" value="<?= htmlspecialchars($otherFeeFilters['end_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="otherFeeCategory">Category</label>
                <select class="form-select" id="otherFeeCategory" name="other_fee_category">
                    <?php foreach (['all' => 'All other fees', 'other_auxiliary' => 'Other & Auxiliary', 'sbte_board' => FeeService::getCategoryLabel('sbte_board', $board_label ?? null)] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= ($otherFeeFilters['category'] ?? 'all') === $value ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="otherFeeBalanceStatus">Status</label>
                <select class="form-select" id="otherFeeBalanceStatus" name="other_fee_balance_status">
                    <?php foreach (['all' => 'All statuses', 'paid' => 'Paid', 'partial' => 'Partial', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= ($otherFeeFilters['balance_status'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="otherFeeTechnology">Program</label>
                <select class="form-select" id="otherFeeTechnology" name="other_fee_technology_id">
                    <option value="0">All programs</option>
                    <?php foreach (($otherFeeData['technologies'] ?? []) as $technology): ?>
                        <option value="<?= (int)$technology['id'] ?>" <?= (int)($otherFeeFilters['technology_id'] ?? 0) === (int)$technology['id'] ? 'selected' : '' ?>><?= htmlspecialchars($technology['name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label font-size-12 fw-semibold" for="otherFeeAcademicYear">Year</label>
                <select class="form-select" id="otherFeeAcademicYear" name="other_fee_academic_year">
                    <option value="all" <?= ($otherFeeFilters['academic_year'] ?? 'all') === 'all' ? 'selected' : '' ?>>All</option>
                    <option value="1" <?= ($otherFeeFilters['academic_year'] ?? '') === '1' ? 'selected' : '' ?>>1st</option>
                    <option value="2" <?= ($otherFeeFilters['academic_year'] ?? '') === '2' ? 'selected' : '' ?>>2nd</option>
                    <option value="3" <?= ($otherFeeFilters['academic_year'] ?? '') === '3' ? 'selected' : '' ?>>3rd</option>
                </select>
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label font-size-12 fw-semibold" for="otherFeeShift">Shift</label>
                <select class="form-select" id="otherFeeShift" name="other_fee_shift">
                    <?php foreach (['all' => 'All', 'Morning' => 'Morning', 'Evening' => 'Evening', 'Weekend' => 'Weekend'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= ($otherFeeFilters['shift'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-8">
                <label class="form-label font-size-12 fw-semibold" for="otherFeeSearch">Search</label>
                <input class="form-control" id="otherFeeSearch" name="other_fee_search" maxlength="100" placeholder="Student, roll, consumer, invoice, or fee head" value="<?= htmlspecialchars($otherFeeFilters['search'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="col-6 col-md-2 d-grid"><button class="btn btn-primary" type="submit"><i class="fas fa-filter me-2"></i>Apply</button></div>
            <div class="col-6 col-md-2 d-grid"><a id="otherFeeResetBtn" class="btn btn-outline-secondary" href="fee_reports.php?tab=other_fees"><i class="fas fa-rotate-left me-2"></i>Reset</a></div>
        </div>
    </form>

    <div class="row g-3 mb-3">
        <?php foreach ([
            ['Charges', (int)$otherFeeData['total_charges'], 'tags', 'primary'],
            ['Gross Billed', $currencySymbol . ' ' . number_format((float)$otherFeeData['gross_amount'], 2), 'file-invoice-dollar', 'dark'],
            ['Collected', $currencySymbol . ' ' . number_format((float)$otherFeeData['paid_amount'], 2), 'circle-check', 'success'],
            ['Outstanding', $currencySymbol . ' ' . number_format((float)$otherFeeData['outstanding_amount'], 2), 'clock', 'danger'],
        ] as [$label, $value, $icon, $color]): ?>
            <div class="col-6 col-xl-3"><div class="p-3 border bg-white h-100 fee-recon-stat-box"><div class="d-flex justify-content-between gap-2"><span class="text-uppercase text-muted font-size-11 fw-bold"><?= $label ?></span><i class="fas fa-<?= $icon ?> text-<?= $color ?>"></i></div><h4 class="mt-2 mb-0 fw-bold text-<?= $color ?> font-size-22"><?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?></h4></div></div>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($otherFeeData['is_truncated'])): ?><div class="alert alert-warning py-2 font-size-13">Showing the newest 1,000 matching charges. Export CSV for the larger result set.</div><?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="otherFeeRegisterTable">
            <thead class="table-light"><tr><th>Invoice / Date</th><th>Student</th><th>Program</th><th>Category</th><th>Fee Head</th><th>Source</th><th class="text-end">Gross</th><th class="text-end">Discount</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th></tr></thead>
            <tbody>
            <?php if (!$otherFeeRows): ?>
                <tr><td colspan="11" class="text-center text-muted py-5"><i class="fas fa-tags d-block fs-3 mb-2"></i>No matching auxiliary or board/exam charges.</td></tr>
            <?php else: foreach ($otherFeeRows as $row):
                $status = $row['balance_status'];
                $statusColor = match ($status) { 'paid' => 'success', 'partial' => 'warning', 'overdue' => 'danger', default => 'secondary' };
                $sourceLabel = match ($row['source']) { 'stored_item' => 'Stored itemized charge', 'proportional_header' => 'Proportional header allocation', default => 'Legacy title fallback' };
                $sourceColor = $row['source'] === 'stored_item' ? 'success' : 'warning';
            ?>
                <tr class="other-fee-register-row">
                    <td><div class="fw-semibold">#<?= (int)$row['invoice_id'] ?></div><small class="text-muted"><?= htmlspecialchars(date('M d, Y', strtotime($row['issue_date'])), ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td><div class="fw-semibold"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['roll_no'] ?: 'No roll number', ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td><div><?= htmlspecialchars($row['program_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars(($row['class_name'] ?? '') . ' | ' . ($row['shift'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td><span class="badge bg-<?= $row['category_type'] === 'sbte_board' ? 'info' : 'warning' ?>-subtle text-dark border"><?= htmlspecialchars(FeeService::getCategoryLabel($row['category_type'], $board_label ?? null), ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td><div class="fw-semibold"><?= htmlspecialchars($row['fee_head_title'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['fee_head_code'] ?: 'No head code', ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td><span class="badge bg-<?= $sourceColor ?>-subtle text-<?= $sourceColor ?> border"><?= $sourceLabel ?></span></td>
                    <td class="text-end fw-semibold"><?= number_format((float)$row['gross_amount'], 2) ?></td>
                    <td class="text-end"><?= number_format((float)$row['discount_amount'], 2) ?></td>
                    <td class="text-end text-success"><?= number_format((float)$row['paid_amount'], 2) ?></td>
                    <td class="text-end fw-bold <?= (float)$row['balance'] > 0 ? 'text-danger' : 'text-success' ?>"><?= number_format((float)$row['balance'], 2) ?></td>
                    <td><span class="badge bg-<?= $statusColor ?>-subtle text-<?= $statusColor ?> border text-uppercase"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <div class="d-flex flex-wrap justify-content-between gap-2 mt-3 font-size-12 text-muted"><span><?= (int)$otherFeeData['unique_students'] ?> student(s) | <?= (int)($otherFeeData['category_counts']['other_auxiliary'] ?? 0) ?> auxiliary | <?= (int)($otherFeeData['category_counts']['sbte_board'] ?? 0) ?> board/exam</span><span>Discounts: <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$otherFeeData['discount_amount'], 2) ?> | Currency: <?= htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') ?></span></div>
</div>
