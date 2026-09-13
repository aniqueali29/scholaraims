<?php
if (empty($installment_balance_report)) {
    return;
}

$installmentData = $installment_balance_report ?? [
    'rows' => [], 'technologies' => [], 'filters' => [], 'status_counts' => [],
    'total_installments' => 0, 'unique_students' => 0, 'gross_amount' => 0,
    'discount_amount' => 0, 'paid_amount' => 0, 'outstanding_amount' => 0,
    'unmapped_invoice_count' => 0, 'is_truncated' => false,
    'legacy_year_rows' => [], 'legacy_installment_rows' => [],
    'legacy_balance_total' => 0, 'legacy_retained_total' => 0,
];
$installmentRows = $installmentData['rows'] ?? [];
$legacyYearRows = $installmentData['legacy_year_rows'] ?? [];
$legacyInstallmentRows = $installmentData['legacy_installment_rows'] ?? [];
$installmentFilters = $installmentData['filters'] ?? [];
$currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currencyCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';
$installmentExportQuery = http_build_query([
    'action' => 'export_student_installment_balances_csv',
    'installment_academic_year' => $installmentFilters['academic_year'] ?? 'all',
    'installment_no' => $installmentFilters['installment_no'] ?? 'all',
    'installment_balance_status' => $installmentFilters['balance_status'] ?? 'all',
    'installment_technology_id' => $installmentFilters['technology_id'] ?? 0,
    'installment_shift' => $installmentFilters['shift'] ?? 'all',
    'installment_search' => $installmentFilters['search'] ?? '',
]);
?>

<div class="fee-report-section" id="installmentBalanceReport">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
        <div>
            <h5 class="mb-1 fw-bold text-dark">Student Installment Balance Report</h5>
            <p class="mb-0 text-muted font-size-13">Configured fee-plan schedules, structured invoice installments, and FoxPro audit snapshots</p>
        </div>
        <a id="exportInstallmentBalancesBtn" class="btn btn-outline-success" href="fee_reports.php?<?= htmlspecialchars($installmentExportQuery, ENT_QUOTES, 'UTF-8') ?>">
            <i class="fas fa-file-csv me-2"></i>Export CSV
        </a>
    </div>

    <div class="alert alert-info py-2 font-size-13 mb-3">
        <strong>Source contract:</strong> Configured fee-plan rows and structured invoice installments are authoritative for live billing. Rows marked <strong>Split title fallback</strong> predate structured metadata and remain approximate. FoxPro snapshots are historical audit evidence and are excluded from live invoice and collection totals.
    </div>

    <?php if ((int)($installmentData['unmapped_invoice_count'] ?? 0) > 0): ?>
        <div class="alert alert-warning py-2 font-size-13 mb-3">
            <strong><?= (int)$installmentData['unmapped_invoice_count'] ?> invoice(s) excluded:</strong> no configured installment allocation or recognized split-invoice title was available.
        </div>
    <?php endif; ?>

    <form id="installmentBalanceFilterForm" method="get" action="fee_reports.php" class="border-top border-bottom py-3 mb-3">
        <input type="hidden" name="tab" value="installments">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="installmentAcademicYear">Academic Year</label>
                <select class="form-select" id="installmentAcademicYear" name="installment_academic_year">
                    <option value="all">All years</option>
                    <?php for ($year = 1; $year <= 3; $year++): ?>
                        <option value="<?= $year ?>" <?= (string)($installmentFilters['academic_year'] ?? 'all') === (string)$year ? 'selected' : '' ?>>Year <?= $year ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="installmentNumber">Installment</label>
                <select class="form-select" id="installmentNumber" name="installment_no">
                    <option value="all">All installments</option>
                    <?php for ($number = 1; $number <= 14; $number++): ?>
                        <option value="<?= $number ?>" <?= (string)($installmentFilters['installment_no'] ?? 'all') === (string)$number ? 'selected' : '' ?>>Installment <?= $number ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="installmentBalanceStatus">Balance Status</label>
                <select class="form-select" id="installmentBalanceStatus" name="installment_balance_status">
                    <?php foreach (['all' => 'All statuses', 'paid' => 'Paid', 'partial' => 'Partial', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= ($installmentFilters['balance_status'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="installmentTechnology">Program</label>
                <select class="form-select" id="installmentTechnology" name="installment_technology_id">
                    <option value="0">All programs</option>
                    <?php foreach (($installmentData['technologies'] ?? []) as $technology): ?>
                        <option value="<?= (int)$technology['id'] ?>" <?= (int)($installmentFilters['technology_id'] ?? 0) === (int)$technology['id'] ? 'selected' : '' ?>><?= htmlspecialchars($technology['name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="installmentShift">Shift</label>
                <select class="form-select" id="installmentShift" name="installment_shift">
                    <?php foreach (['all' => 'All shifts', 'Morning' => 'Morning', 'Evening' => 'Evening', 'Weekend' => 'Weekend'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= ($installmentFilters['shift'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="installmentSearch">Search</label>
                <input class="form-control" id="installmentSearch" name="installment_search" maxlength="100" value="<?= htmlspecialchars($installmentFilters['search'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Student or roll">
            </div>
            <div class="col-12 d-flex justify-content-end gap-2 mt-3">
                <a id="installmentBalanceResetBtn" class="btn btn-light border" href="fee_reports.php?tab=installments"><i class="fas fa-rotate-left me-2"></i>Reset</a>
                <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-2"></i>Apply Filters</button>
            </div>
        </div>
    </form>

    <div class="row g-3 mb-3">
        <?php
        $installmentKpis = [
            ['Students', (int)$installmentData['unique_students'], 'fa-user-graduate', 'primary'],
            ['Installments', (int)$installmentData['total_installments'], 'fa-list-ol', 'info'],
            ['Paid', $currencySymbol . ' ' . number_format((float)$installmentData['paid_amount'], 2), 'fa-circle-check', 'success'],
            ['Outstanding', $currencySymbol . ' ' . number_format((float)$installmentData['outstanding_amount'], 2), 'fa-hourglass-half', 'danger'],
        ];
        foreach ($installmentKpis as [$label, $value, $icon, $color]): ?>
            <div class="col-6 col-lg-3">
                <div class="fee-report-kpi-card h-100">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <div><div class="fee-report-stat-label"><?= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') ?></div><div class="fw-bold text-dark mt-1"><?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?></div></div>
                        <i class="fas <?= $icon ?> text-<?= $color ?>"></i>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($installmentData['is_truncated'])): ?>
        <div class="alert alert-warning py-2 font-size-13">Showing the first 1,000 matching installment rows. Narrow the filters or export up to 20,000 rows.</div>
    <?php endif; ?>

    <div class="table-responsive border rounded-3">
        <table class="table table-hover align-middle mb-0 fee-report-table" id="installmentBalanceTable">
            <thead class="bg-light"><tr>
                <th>Student</th><th>Program / Shift</th><th>Year</th><th>Installment</th><th>Source</th><th>Due</th><th>Fee Heads</th>
                <th class="text-end">Payable (<?= htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') ?>)</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th>
            </tr></thead>
            <tbody>
            <?php if (!$installmentRows): ?>
                <tr><td colspan="11" class="text-center text-muted py-5"><i class="fas fa-list-ol fa-2x mb-2 d-block opacity-50"></i>No installment balances match these filters.</td></tr>
            <?php else: foreach ($installmentRows as $row):
                $status = $row['balance_status'];
                $statusColor = match ($status) { 'paid' => 'success', 'partial' => 'warning', 'overdue' => 'danger', default => 'secondary' };
                $sourceLabel = match ($row['source']) {
                    'configured_schedule' => 'Configured schedule',
                    'invoice_installment' => 'Invoice installment',
                    default => 'Split title fallback',
                };
                $isAuthoritative = $row['source'] !== 'split_title_fallback';
            ?>
                <tr class="installment-balance-row">
                    <td><div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['roll_no'] ?: 'No roll number', ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td><div><?= htmlspecialchars($row['program_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars(($row['class_name'] ?? '') . ' | ' . ($row['shift'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td><?= $row['academic_year_no'] === null ? '<span class="text-muted">Unverified</span>' : 'Year ' . (int)$row['academic_year_no'] ?></td>
                    <td data-order="<?= (int)$row['installment_no'] ?>" class="fw-semibold">#<?= (int)$row['installment_no'] ?></td>
                    <td><span class="badge <?= $isAuthoritative ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?> border"><?= $sourceLabel ?></span></td>
                    <td><?= htmlspecialchars(date('M d, Y', strtotime($row['due_date'])), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><span class="font-size-13"><?= htmlspecialchars($row['fee_heads'] ?: 'Unspecified', ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td class="text-end fw-semibold"><?= number_format((float)$row['payable_amount'], 2) ?></td>
                    <td class="text-end text-success"><?= number_format((float)$row['paid_amount'], 2) ?></td>
                    <td class="text-end fw-bold <?= (float)$row['balance'] > 0 ? 'text-danger' : 'text-success' ?>"><?= number_format((float)$row['balance'], 2) ?></td>
                    <td><span class="badge bg-<?= $statusColor ?>-subtle text-<?= $statusColor ?> border text-uppercase"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <div class="d-flex flex-wrap justify-content-between gap-2 mt-3 font-size-12 text-muted">
        <span>Gross: <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$installmentData['gross_amount'], 2) ?> | Discounts: <?= number_format((float)$installmentData['discount_amount'], 2) ?></span>
        <span><?= (int)($installmentData['status_counts']['paid'] ?? 0) ?> paid / <?= (int)($installmentData['status_counts']['partial'] ?? 0) ?> partial / <?= (int)($installmentData['status_counts']['overdue'] ?? 0) ?> overdue</span>
    </div>

    <div class="border-top mt-4 pt-4" id="foxproInstallmentSnapshot">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
            <div>
                <h6 class="mb-1 fw-bold text-dark">FoxPro Historical Snapshot</h6>
                <p class="mb-0 text-muted font-size-13">Preserved annual balance formula and all 14 legacy installment audit slots</p>
            </div>
            <div class="text-end font-size-12 text-muted">
                <div>Retained credit: <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)($installmentData['legacy_retained_total'] ?? 0), 2) ?></div>
                <div>Signed legacy balance: <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)($installmentData['legacy_balance_total'] ?? 0), 2) ?></div>
            </div>
        </div>
        <div class="alert alert-secondary py-2 font-size-13 mb-3">
            Annual balance is preserved as <strong>annual ceiling - recorded installment amounts - retained credit</strong>. Legacy dates and paid flags are shown as stored; they do not create or settle ScholarAIMS invoices.
        </div>

        <div class="table-responsive border rounded-3 mb-3">
            <table class="table table-hover align-middle mb-0 fee-report-table" id="foxproYearBalanceTable">
                <thead class="bg-light"><tr><th>Student</th><th>Program / Shift</th><th>Year</th><th class="text-end">Annual Ceiling</th><th class="text-end">Recorded</th><th class="text-end">Retained</th><th class="text-end">Signed Balance</th><th>Status</th></tr></thead>
                <tbody>
                <?php if (!$legacyYearRows): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No imported FoxPro annual balances match these filters.</td></tr>
                <?php else: foreach ($legacyYearRows as $row):
                    $legacyStatus = $row['balance_status'];
                    $legacyColor = $legacyStatus === 'paid' ? 'success' : ($legacyStatus === 'partial' ? 'warning' : 'secondary');
                ?>
                    <tr>
                        <td><div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['roll_no'] ?: $row['legacy_roll_no'], ENT_QUOTES, 'UTF-8') ?></small></td>
                        <td><div><?= htmlspecialchars($row['program_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars(($row['class_name'] ?? '') . ' | ' . ($row['shift'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                        <td>Year <?= (int)$row['academic_year_no'] ?></td>
                        <td class="text-end"><?= number_format((float)$row['annual_ceiling'], 2) ?></td>
                        <td class="text-end text-success"><?= number_format((float)$row['recorded_paid'], 2) ?></td>
                        <td class="text-end"><?= number_format((float)$row['retained_credit'], 2) ?></td>
                        <td class="text-end fw-bold <?= (float)$row['balance_amount'] > 0 ? 'text-danger' : 'text-success' ?>"><?= number_format((float)$row['balance_amount'], 2) ?></td>
                        <td><span class="badge bg-<?= $legacyColor ?>-subtle text-<?= $legacyColor ?> border text-uppercase"><?= htmlspecialchars($legacyStatus, ENT_QUOTES, 'UTF-8') ?></span></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <div class="table-responsive border rounded-3">
            <table class="table table-hover align-middle mb-0 fee-report-table" id="foxproInstallmentAuditTable">
                <thead class="bg-light"><tr><th>Student</th><th>Year</th><th>Installment</th><th>Legacy Date</th><th>Challan</th><th>Paid Flag</th><th class="text-end">Recorded Amount</th><th>Payment Audit</th></tr></thead>
                <tbody>
                <?php if (!$legacyInstallmentRows): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No imported FoxPro installment slots match these filters.</td></tr>
                <?php else: foreach ($legacyInstallmentRows as $row): ?>
                    <tr>
                        <td><div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['roll_no'] ?: $row['legacy_roll_no'], ENT_QUOTES, 'UTF-8') ?></small></td>
                        <td>Year <?= (int)$row['academic_year_no'] ?></td>
                        <td class="fw-semibold">#<?= (int)$row['installment_no'] ?></td>
                        <td><?= htmlspecialchars($row['legacy_date'] ?: 'Not recorded', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($row['challan_number'] ?: 'Not recorded', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><span class="badge <?= $row['paid_flag'] ? 'bg-success-subtle text-success' : 'bg-light text-secondary' ?> border"><?= $row['paid_flag'] ? 'Paid' : 'Not marked' ?></span></td>
                        <td class="text-end <?= (float)$row['paid_amount'] > 0 ? 'text-success' : 'text-muted' ?>"><?= number_format((float)$row['paid_amount'], 2) ?></td>
                        <td class="font-size-12"><?= htmlspecialchars((trim(implode(' ', array_filter([$row['payment_date'], $row['payment_time'], $row['cashier_code']]))) ?: 'Not recorded'), ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
