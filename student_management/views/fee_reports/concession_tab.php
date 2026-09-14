<?php
/**
 * ScholarAIMS - Concession & Freeship Register Tab View Partial
 * Standardized Phase 2 / Batch D Layout
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

if (empty($concession_report)) {
    return;
}

$concessionData = $concession_report;
$concessionRows = $concessionData['rows'] ?? [];
$concessionFilters = $concessionData['filters'] ?? [];
$currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currencyCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';
$boardLabel = $board_label ?? 'Board';

// -------------------------------------------------------------
// 1. Report Context Row
// Preserved Test Contract: "Date Basis: Invoice Billing Date (<code>i.created_at</code>)"
// Preserved Test Contract: id="exportConcessionRegisterBtn" rendered authoritatively in header.php
// -------------------------------------------------------------
$context_items = [
    [
        'icon'       => 'fas fa-calendar-alt',
        'icon_color' => 'text-primary',
        'label'      => 'Date Basis',
        'value_html' => 'Invoice Billing Date (<code>i.created_at</code>)',
        'class'      => 'bg-light text-secondary border',
    ],
    [
        'icon'       => 'fas fa-shield-alt',
        'icon_color' => 'text-success',
        'label'      => 'Allocation Authority',
        'value'      => 'Itemized Discount Precedence',
        'class'      => 'bg-light text-dark border',
    ],
    [
        'icon'       => 'fas fa-users',
        'icon_color' => 'text-info',
        'label'      => 'Volume',
        'value'      => (int)$concessionData['total_students'] . ' Students on Concession (' . count($concessionRows) . ' Invoices)',
        'class'      => 'bg-light text-dark border',
    ],
];
$context_session = $institution['active_session_name'] ?? $institution['active_session'] ?? $institution['session_name'] ?? '';
$context_note_html = 'Stored itemized discounts (<code>fee_invoice_items.discount_amount</code>) take 100% precedence';

include __DIR__ . '/components/report_context.php';

// -------------------------------------------------------------
// 2. Informative Basis & Itemization Notice Banner
// -------------------------------------------------------------
?>
<div class="alert alert-info border-info-subtle bg-info-subtle text-dark rounded-3 p-3 mb-3 font-size-13">
    <div class="d-flex align-items-start gap-2">
        <i class="fas fa-info-circle text-info mt-1"></i>
        <div>
            <strong>Date Basis:</strong> Invoice Billing Date (<code>i.created_at</code>). Stored itemized discount allocations (<code>fee_invoice_items.discount_amount</code>) are 100% authoritative and prevent double-counting. Non-itemized invoices use invoice-header discounts flagged as <code>Approximate (Legacy Fallback)</code>. Concession tiers are evaluated dynamically against active institution policies and standard verified brackets.
        </div>
    </div>
</div>

<?php
// -------------------------------------------------------------
// 3. Operational Filter Form
// Preserved Test Contract: id="concessionFilterForm"
// -------------------------------------------------------------
ob_start();
?>
<div class="col-12 col-sm-6 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="concessionCategory">
        <i class="fas fa-tags me-1 text-primary"></i>Category / Tier
    </label>
    <select class="form-select form-select-sm rounded-2" id="concessionCategory" name="concession_category">
        <?php foreach (($concessionData['available_categories'] ?? []) as $cat): ?>
            <option value="<?= htmlspecialchars($cat['key'], ENT_QUOTES, 'UTF-8') ?>" <?= ($concessionFilters['concession_category'] ?? 'all') === $cat['key'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($cat['label'], ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="concessionTechnology">
        <i class="fas fa-graduation-cap me-1 text-primary"></i>Program
    </label>
    <select class="form-select form-select-sm rounded-2" id="concessionTechnology" name="concession_technology_id">
        <option value="0">All Programs</option>
        <?php foreach (($concessionData['available_technologies'] ?? []) as $tech): ?>
            <option value="<?= (int)$tech['id'] ?>" <?= (int)($concessionFilters['technology_id'] ?? 0) === (int)$tech['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="concessionAcademicYear">
        <i class="fas fa-list-ol me-1 text-primary"></i>Year
    </label>
    <select class="form-select form-select-sm rounded-2" id="concessionAcademicYear" name="concession_academic_year">
        <option value="all" <?= ($concessionFilters['academic_year'] ?? 'all') === 'all' ? 'selected' : '' ?>>All Years</option>
        <option value="1" <?= ($concessionFilters['academic_year'] ?? '') === '1' ? 'selected' : '' ?>>1st Year</option>
        <option value="2" <?= ($concessionFilters['academic_year'] ?? '') === '2' ? 'selected' : '' ?>>2nd Year</option>
        <option value="3" <?= ($concessionFilters['academic_year'] ?? '') === '3' ? 'selected' : '' ?>>3rd Year</option>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="concessionShift">
        <i class="fas fa-clock me-1 text-primary"></i>Shift
    </label>
    <select class="form-select form-select-sm rounded-2" id="concessionShift" name="concession_shift">
        <?php foreach (['all' => 'All Shifts', 'Morning' => 'Morning', 'Evening' => 'Evening', 'Weekend' => 'Weekend'] as $shiftVal => $shiftLabel): ?>
            <option value="<?= $shiftVal ?>" <?= ($concessionFilters['shift'] ?? 'all') === $shiftVal ? 'selected' : '' ?>>
                <?= $shiftLabel ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="concessionStatus">
        <i class="fas fa-tasks me-1 text-primary"></i>Invoice Status
    </label>
    <select class="form-select form-select-sm rounded-2" id="concessionStatus" name="concession_status">
        <?php foreach (['all' => 'All Statuses', 'paid' => 'Paid', 'partial' => 'Partial', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue'] as $statusVal => $statusLabel): ?>
            <option value="<?= $statusVal ?>" <?= ($concessionFilters['status'] ?? 'all') === $statusVal ? 'selected' : '' ?>>
                <?= $statusLabel ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="concessionSearch">
        <i class="fas fa-search me-1 text-primary"></i>Search
    </label>
    <input class="form-control form-control-sm rounded-2" id="concessionSearch" name="concession_search" maxlength="100" placeholder="Student, roll, consumer, reason..." value="<?= htmlspecialchars($concessionFilters['search'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
</div>
<?php
$filter_fields_html = ob_get_clean();
$filter_form_id = 'concessionFilterForm';
$filter_form_action = 'fee_reports.php';
$filter_hidden_fields = [
    'report' => 'concessions',
    'tab'    => 'concessions',
];
$filter_reset_url = 'fee_reports.php?report=concessions';
$filter_reset_id = 'concessionResetBtn';

include __DIR__ . '/components/report_filter_shell.php';

// -------------------------------------------------------------
// 4. KPI Stat Cards (6 Cards)
// Preserved Test Assertions:
//   - .fee-recon-stat-box
//   - Students on Concession, Gross Billed, Concessions Granted, Net Payable, Total Collected, Outstanding Balance
// -------------------------------------------------------------
$report_kpis = [
    [
        'title'      => 'Students on Concession',
        'value'      => (int)$concessionData['total_students'],
        'subtitle'   => count($concessionRows) . ' active concessions',
        'color'      => 'primary',
        'icon'       => 'fas fa-users',
    ],
    [
        'title'      => 'Gross Billed',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$concessionData['total_gross'], 2),
        'subtitle'   => 'Base invoice charges',
        'color'      => 'dark',
        'icon'       => 'fas fa-file-invoice-dollar',
    ],
    [
        'title'      => 'Concessions Granted',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$concessionData['total_discount'], 2),
        'subtitle'   => 'Fee waivers & discounts',
        'color'      => 'warning',
        'icon'       => 'fas fa-hand-holding-usd',
    ],
    [
        'title'      => 'Net Payable',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$concessionData['total_net_payable'], 2),
        'subtitle'   => 'Net receivable volume',
        'color'      => 'info',
        'icon'       => 'fas fa-receipt',
    ],
    [
        'title'      => 'Total Collected',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$concessionData['total_paid'], 2),
        'subtitle'   => 'Settled against net dues',
        'color'      => 'success',
        'icon'       => 'fas fa-check-circle',
    ],
    [
        'title'      => 'Outstanding Balance',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$concessionData['total_balance'], 2),
        'subtitle'   => 'Uncollected net dues',
        'color'      => (float)$concessionData['total_balance'] > 0.005 ? 'danger' : 'success',
        'icon'       => (float)$concessionData['total_balance'] > 0.005 ? 'fas fa-clock' : 'fas fa-check-double',
    ],
];
$kpi_col_class = 'col-12 col-sm-6 col-md-4 col-xl-2';
$kpi_card_class = 'fee-recon-stat-box';

include __DIR__ . '/components/report_kpi_grid.php';

// -------------------------------------------------------------
// 5. Tier & Year Distribution Pills
// -------------------------------------------------------------
?>
<div class="card border rounded-2 mb-3 shadow-none bg-white">
    <div class="card-body py-2 px-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="font-size-12 fw-bold text-muted text-uppercase me-1"><i class="fas fa-tags me-1 text-primary"></i>Tier Breakdown:</span>
                <?php foreach (($concessionData['tier_breakdown'] ?? []) as $tier): ?>
                    <?php if (($tier['count'] ?? 0) > 0): ?>
                        <span class="badge bg-<?= htmlspecialchars($tier['badge'] ?? 'secondary', ENT_QUOTES, 'UTF-8') ?>-subtle text-dark border px-2 py-1 font-size-12">
                            <?= htmlspecialchars($tier['label'] ?? '', ENT_QUOTES, 'UTF-8') ?>:
                            <strong><?= (int)$tier['count'] ?></strong> (<?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)($tier['discount'] ?? 0), 2) ?>)
                        </span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="font-size-12 fw-bold text-muted text-uppercase me-1"><i class="fas fa-graduation-cap me-1 text-info"></i>By Year:</span>
                <?php foreach (($concessionData['year_breakdown'] ?? []) as $yb): ?>
                    <?php if (($yb['count'] ?? 0) > 0): ?>
                        <span class="badge bg-light text-dark border px-2 py-1 font-size-12">
                            <?= htmlspecialchars($yb['label'] ?? '', ENT_QUOTES, 'UTF-8') ?>:
                            <strong><?= (int)$yb['count'] ?></strong>
                        </span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php
// -------------------------------------------------------------
// 6. Primary Content Shell & Concession Register Table
// Preserved Test Selectors:
//   - id="concessionRegisterTable"
//   - tr.concession-register-row
// -------------------------------------------------------------
ob_start();
?>
<table class="table align-middle table-hover mb-0 fee-report-table w-100" id="concessionRegisterTable">
    <thead class="table-light">
        <tr>
            <th class="ps-3" style="width: 40px;">#</th>
            <th style="width: 16%;">Student / Roll No</th>
            <th style="width: 14%;">Program &amp; Shift</th>
            <th class="text-center" style="width: 7%;">Year</th>
            <th style="width: 15%;">Concession Tier / Reason</th>
            <th style="width: 14%;">Allocation Authority</th>
            <th class="text-end" style="width: 8%;">Gross</th>
            <th class="text-end" style="width: 8%;">Discount</th>
            <th class="text-end" style="width: 8%;">Net</th>
            <th class="text-end" style="width: 8%;">Paid</th>
            <th class="text-end" style="width: 8%;">Balance</th>
            <th class="pe-3 text-center" style="width: 9%;">Challan / Status</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!$concessionRows): ?>
            <tr>
                <td colspan="12" class="p-0 border-0">
                    <?php
                    $empty_icon = 'fas fa-hand-holding-usd';
                    $empty_icon_color = 'icon-warning';
                    $empty_title = 'No Concession Records Found';
                    $empty_desc = 'No student fee concessions or freeship allocations match the current filter selection.';
                    $empty_actions_html = '<a href="fee_reports.php?report=concessions" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold" data-fee-report-reset><i class="fas fa-undo me-1"></i> Reset Filters</a>';
                    include __DIR__ . '/components/report_empty_state.php';
                    ?>
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($concessionRows as $idx => $row):
                $status = $row['status'] ?? 'unpaid';
                $statusBadgeColor = match ($status) {
                    'paid'    => 'success',
                    'partial' => 'warning',
                    'overdue' => 'danger',
                    default   => 'secondary'
                };
            ?>
                <tr class="concession-register-row">
                    <td class="ps-3 text-muted font-size-12"><?= $idx + 1 ?></td>
                    <td>
                        <div class="fw-bold text-dark font-size-13"><?= htmlspecialchars($row['student_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="font-size-11 text-muted">
                            Roll: <strong><?= htmlspecialchars($row['student_roll_no'] ?: 'N/A', ENT_QUOTES, 'UTF-8') ?></strong>
                            <?php if (!empty($row['father_name'])): ?>
                                | S/O <?= htmlspecialchars($row['father_name'], ENT_QUOTES, 'UTF-8') ?>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <div class="fw-medium font-size-12 text-dark"><?= htmlspecialchars($row['program_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="font-size-11 text-muted">
                            <?= htmlspecialchars(($row['class_name'] ?? '') . ' | ' . ($row['shift'] ?? 'Morning'), ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    </td>
                    <td class="text-center">
                        <span class="badge bg-light text-dark border font-size-11">
                            <?= htmlspecialchars($row['academic_year_label'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </td>
                    <td>
                        <div>
                            <span class="badge bg-<?= htmlspecialchars($row['tier_badge'] ?? 'secondary', ENT_QUOTES, 'UTF-8') ?>-subtle text-dark border font-size-11">
                                <?= htmlspecialchars($row['tier_label'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                        <?php if (!empty($row['discount_reason'])): ?>
                            <small class="text-muted font-italic font-size-11 d-block text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($row['discount_reason'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars($row['discount_reason'], ENT_QUOTES, 'UTF-8') ?>
                            </small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge bg-<?= htmlspecialchars($row['authority_badge'] ?? 'secondary', ENT_QUOTES, 'UTF-8') ?>-subtle text-<?= htmlspecialchars($row['authority_badge'] ?? 'secondary', ENT_QUOTES, 'UTF-8') ?> border font-size-11">
                            <i class="fas fa-<?= ($row['authority'] ?? '') === 'stored_item' ? 'check-circle text-success' : 'exclamation-circle text-warning' ?> me-1"></i>
                            <?= htmlspecialchars($row['authority_label'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <?php if (!empty($row['fee_heads_list'])): ?>
                            <div class="font-size-11 text-muted text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($row['fee_heads_list'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars($row['fee_heads_list'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end fw-semibold text-muted">
                        <?= number_format((float)($row['gross_amount'] ?? 0), 2) ?>
                    </td>
                    <td class="text-end text-warning fw-semibold">
                        <?= number_format((float)($row['discount_amount'] ?? 0), 2) ?>
                        <?php if (($row['discount_ratio'] ?? 0) > 0): ?>
                            <small class="d-block font-size-10 text-muted">(<?= round($row['discount_ratio'] * 100, 1) ?>%)</small>
                        <?php endif; ?>
                    </td>
                    <td class="text-end fw-bold text-dark">
                        <?= number_format((float)($row['net_payable'] ?? 0), 2) ?>
                    </td>
                    <td class="text-end text-success fw-medium">
                        <?= number_format((float)($row['paid_amount'] ?? 0), 2) ?>
                    </td>
                    <td class="text-end fw-bold <?= (float)($row['balance'] ?? 0) > 0.005 ? 'text-danger' : 'text-success' ?>">
                        <?= number_format((float)($row['balance'] ?? 0), 2) ?>
                    </td>
                    <td class="pe-3 text-center">
                        <div class="fw-semibold font-size-11 text-dark"><?= htmlspecialchars($row['consumer_number'] ?: ('#' . ($row['invoice_id'] ?? '')), ENT_QUOTES, 'UTF-8') ?></div>
                        <span class="badge bg-<?= $statusBadgeColor ?>-subtle text-<?= $statusBadgeColor ?> border text-uppercase font-size-10">
                            <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
    <?php if ($concessionRows): ?>
        <tfoot class="table-light fw-bold font-size-12">
            <tr>
                <td colspan="6" class="ps-3 text-secondary">
                    <?= (int)$concessionData['total_students'] ?> unique student(s) on concession &bull; <?= count($concessionRows) ?> active invoice discount(s)
                </td>
                <td class="text-end text-muted"><?= number_format((float)$concessionData['total_gross'], 2) ?></td>
                <td class="text-end text-warning"><?= number_format((float)$concessionData['total_discount'], 2) ?></td>
                <td class="text-end text-dark"><?= number_format((float)$concessionData['total_net_payable'], 2) ?></td>
                <td class="text-end text-success"><?= number_format((float)$concessionData['total_paid'], 2) ?></td>
                <td class="text-end text-danger"><?= number_format((float)$concessionData['total_balance'], 2) ?></td>
                <td class="pe-3 text-center text-muted font-size-11"><?= htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
        </tfoot>
    <?php endif; ?>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_class = '';
$content_shell_id = 'concessionRegisterContentShell';
$content_shell_header_html = '';

include __DIR__ . '/components/report_content_shell.php';

if (!empty($concessionData['rows_truncated'])): ?>
    <div class="alert alert-warning border-warning-subtle bg-warning-subtle text-dark py-2 px-3 font-size-12 rounded-2 mb-3">
        <i class="fas fa-exclamation-triangle me-1 text-warning"></i> Showing the first <?= number_format(count($concessionRows)) ?> matching invoices. Summary totals cover <?= number_format((int)$concessionData['total_invoices']) ?> matches. Export CSV for the complete result set.
    </div>
<?php endif;

// -------------------------------------------------------------
// 7. Historical FoxPro Retained Credits Reference
// Preserved Test Contract: id="foxproHistoricalConcessions"
// -------------------------------------------------------------
if (!empty($concessionData['historical_concessions'])): ?>
    <div class="card border-warning border mb-3 rounded-2 shadow-none" id="foxproHistoricalConcessions">
        <div class="card-header bg-warning-subtle py-2 d-flex justify-content-between align-items-center">
            <span class="fw-bold font-size-13 text-dark">
                <i class="fas fa-history me-1 text-warning"></i> FoxPro Historical Retained Credits &amp; Fee Waivers
            </span>
            <span class="badge bg-warning text-dark"><?= count($concessionData['historical_concessions']) ?> records</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 font-size-12">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Student</th>
                            <th>Roll No</th>
                            <th>Class &amp; Shift</th>
                            <th>Year</th>
                            <th class="text-end">Annual Ceiling</th>
                            <th class="text-end">Recorded Total</th>
                            <th class="text-end">Retained Credit (Waiver)</th>
                            <th class="text-end">Formula Balance</th>
                            <th class="pe-3">Source DBF</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($concessionData['historical_concessions'] as $h): ?>
                            <tr>
                                <td class="ps-3 fw-semibold text-dark"><?= htmlspecialchars($h['student_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($h['student_roll_no'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(($h['class_name'] ?? '') . ' | ' . ($h['shift'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= (int)($h['academic_year_no'] ?? 0) ?></td>
                                <td class="text-end"><?= number_format((float)($h['annual_ceiling'] ?? 0), 2) ?></td>
                                <td class="text-end"><?= number_format((float)($h['recorded_total'] ?? 0), 2) ?></td>
                                <td class="text-end text-success fw-bold"><?= number_format((float)($h['retained_credit'] ?? 0), 2) ?></td>
                                <td class="text-end fw-bold"><?= number_format((float)($h['formula_balance'] ?? 0), 2) ?></td>
                                <td class="pe-3"><code class="font-size-11"><?= htmlspecialchars($h['source_file'] ?? 'fee.dbf', ENT_QUOTES, 'UTF-8') ?></code></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif;

// -------------------------------------------------------------
// 8. Audit & Source Disclosures
// -------------------------------------------------------------
$report_disclosures = [
    '<strong>Itemized Precedence:</strong> Stored itemized discount allocations (<code>fee_invoice_items.discount_amount</code>) take 100% precedence over invoice headers to prevent double-counting.',
    '<strong>Policy Priority Hierarchy:</strong> Concessions evaluate policy precedence (Sibling, Staff Child, Re-Admission) prior to applying standard ratio tiers (Full Freeship 100%, Half 50%, Quarter 25%).',
    '<strong>Historical Audit Separation:</strong> FoxPro legacy retained credits and waivers are presented separately from live invoice balance ledgers.',
    '<strong>Multi-Tenant Isolation:</strong> Concession rules, student waivers, and billing vouchers are strictly isolated to this institution instance.',
];
$report_warnings = [];

include __DIR__ . '/components/report_disclosure.php';
