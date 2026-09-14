<?php
/**
 * views/fee_reports/challan_register_tab.php
 * ScholarAIMS - Challan Register & Receivables View Partial
 * Standardized Phase 2 Layout
 * Requires: $challan_register (array|null)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$challanData = $challan_register ?? [
    'total_challans'    => 0,
    'paid_count'        => 0,
    'open_count'        => 0,
    'issued_value'      => 0.0,
    'discount_value'    => 0.0,
    'paid_value'        => 0.0,
    'outstanding_value' => 0.0,
    'is_truncated'      => false,
    'rows'              => [],
    'filters'           => [
        'start_date'     => date('Y-m-01'),
        'end_date'       => date('Y-m-t'),
        'status'         => 'all',
        'technology_id'  => 0,
        'shift'          => 'all',
        'academic_year'  => 'all',
        'search'         => '',
    ],
];

$challanFilters = $challanData['filters'] ?? [];
$challanRows = $challanData['rows'] ?? [];
$technologies = $challanData['available_technologies'] ?? [];
$currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currencyCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';

$startDateDisplay = !empty($challanFilters['start_date']) ? date('M d, Y', strtotime($challanFilters['start_date'])) : date('M 01, Y');
$endDateDisplay = !empty($challanFilters['end_date']) ? date('M d, Y', strtotime($challanFilters['end_date'])) : date('M t, Y');

// -------------------------------------------------------------
// 1. Report Context Row
// -------------------------------------------------------------
$context_items = [
    [
        'icon'       => 'fas fa-calendar-check',
        'icon_color' => 'text-success',
        'label'      => 'Date Basis',
        'value_html' => 'Challan Issue Date (<code>i.created_at</code>)',
        'class'      => 'bg-light text-secondary border',
    ],
    [
        'icon'       => 'fas fa-calendar-alt',
        'icon_color' => 'text-primary',
        'label'      => 'Issue Period',
        'value'      => htmlspecialchars($startDateDisplay . ' – ' . $endDateDisplay, ENT_QUOTES, 'UTF-8'),
        'class'      => 'bg-light text-dark border',
    ],
];
$context_session = $institution['active_session_name'] ?? $institution['active_session'] ?? $institution['session_name'] ?? '';
$context_note_html = 'FoxPro <code>voucher.scx</code> &amp; <code>voucher1.frx</code> lineage';

include __DIR__ . '/components/report_context.php';

// -------------------------------------------------------------
// 2. Filter Panel
// Preserved Form ID: id="challanRegisterFilterForm"
// -------------------------------------------------------------
$filter_form_id = 'challanRegisterFilterForm'; // id="challanRegisterFilterForm"
$filter_form_action = 'fee_reports.php';
$filter_form_method = 'GET';
$filter_hidden_fields = [
    'report' => 'challan-register',
    'tab'    => 'challans',
];
$filter_reset_url = 'fee_reports.php?report=challan-register';
$filter_reset_id = 'challanRegisterResetBtn';
$filter_reset_title = 'Reset filters';
$filter_submit_title = 'Apply filters';
$filter_submit_text = 'Filter';
$filter_submit_id = 'challanFilterSubmitBtn';

ob_start();
?>
<div class="col-12 col-sm-6 col-lg-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanStartDate">
        <i class="fas fa-calendar-day me-1 text-primary"></i>Issued From
    </label>
    <input class="form-control form-control-sm rounded-2" type="date" id="challanStartDate" name="challan_start_date" value="<?= htmlspecialchars($challanFilters['start_date'] ?? date('Y-m-01'), ENT_QUOTES, 'UTF-8') ?>">
</div>
<div class="col-12 col-sm-6 col-lg-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanEndDate">
        <i class="fas fa-calendar-day me-1 text-primary"></i>Issued To
    </label>
    <input class="form-control form-control-sm rounded-2" type="date" id="challanEndDate" name="challan_end_date" value="<?= htmlspecialchars($challanFilters['end_date'] ?? date('Y-m-t'), ENT_QUOTES, 'UTF-8') ?>">
</div>
<div class="col-12 col-sm-6 col-lg-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanTechnology">
        <i class="fas fa-graduation-cap me-1 text-primary"></i>Program
    </label>
    <select class="form-select form-select-sm rounded-2" id="challanTechnology" name="challan_technology_id">
        <option value="0">All Programs</option>
        <?php foreach ($technologies as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= ((int)($challanFilters['technology_id'] ?? 0) === (int)$t['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>
<div class="col-12 col-sm-6 col-lg-1">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanAcademicYear">
        <i class="fas fa-layer-group me-1 text-info"></i>Year
    </label>
    <select class="form-select form-select-sm rounded-2" id="challanAcademicYear" name="challan_academic_year">
        <option value="all" <?= ($challanFilters['academic_year'] ?? 'all') === 'all' ? 'selected' : '' ?>>All</option>
        <option value="1" <?= ($challanFilters['academic_year'] ?? '') === '1' ? 'selected' : '' ?>>1st</option>
        <option value="2" <?= ($challanFilters['academic_year'] ?? '') === '2' ? 'selected' : '' ?>>2nd</option>
        <option value="3" <?= ($challanFilters['academic_year'] ?? '') === '3' ? 'selected' : '' ?>>3rd</option>
    </select>
</div>
<div class="col-12 col-sm-6 col-lg-1">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanShift">
        <i class="fas fa-clock me-1 text-warning"></i>Shift
    </label>
    <select class="form-select form-select-sm rounded-2" id="challanShift" name="challan_shift">
        <option value="all" <?= ($challanFilters['shift'] ?? 'all') === 'all' ? 'selected' : '' ?>>All</option>
        <option value="Morning" <?= ($challanFilters['shift'] ?? '') === 'Morning' ? 'selected' : '' ?>>Morning</option>
        <option value="Evening" <?= ($challanFilters['shift'] ?? '') === 'Evening' ? 'selected' : '' ?>>Evening</option>
        <option value="Weekend" <?= ($challanFilters['shift'] ?? '') === 'Weekend' ? 'selected' : '' ?>>Weekend</option>
    </select>
</div>
<div class="col-12 col-sm-6 col-lg-1">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanStatus">
        <i class="fas fa-tasks me-1 text-secondary"></i>Status
    </label>
    <select class="form-select form-select-sm rounded-2" id="challanStatus" name="challan_status">
        <?php foreach (['all' => 'All', 'unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid', 'overdue' => 'Overdue'] as $val => $lbl): ?>
            <option value="<?= $val ?>" <?= ($challanFilters['status'] ?? 'all') === $val ? 'selected' : '' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="col-12 col-sm-12 col-lg-3">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanSearch">
        <i class="fas fa-search me-1 text-muted"></i>Student / Challan #
    </label>
    <input class="form-control form-control-sm rounded-2" type="search" id="challanSearch" name="challan_search" maxlength="100" value="<?= htmlspecialchars($challanFilters['search'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Search student or roll #">
</div>
<?php
$filter_fields_html = ob_get_clean();

include __DIR__ . '/components/report_filter_shell.php';

// -------------------------------------------------------------
// 3. KPI Strip
// -------------------------------------------------------------
$report_kpis = [
    [
        'title'      => 'Issued Challans',
        'value'      => (int)$challanData['total_challans'],
        'subtitle'   => (int)$challanData['paid_count'] . ' paid • ' . (int)$challanData['open_count'] . ' open',
        'color'      => 'primary',
        'icon'       => 'fas fa-file-invoice',
    ],
    [
        'title'      => 'Net Issued Value',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$challanData['issued_value'], 2),
        'subtitle'   => 'Invoice value after concessions',
        'color'      => 'dark',
        'icon'       => 'fas fa-coins',
    ],
    [
        'title'      => 'Paid Collections',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$challanData['paid_value'], 2),
        'subtitle'   => 'Realized voucher settlements',
        'color'      => 'success',
        'icon'       => 'fas fa-circle-check',
    ],
    [
        'title'      => 'Outstanding Balance',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$challanData['outstanding_value'], 2),
        'subtitle'   => 'Unpaid and partial dues',
        'color'      => 'danger',
        'icon'       => 'fas fa-clock',
    ],
];
$kpi_col_class = 'col-12 col-sm-6 col-xl-3';

include __DIR__ . '/components/report_kpi_grid.php';

// -------------------------------------------------------------
// 4. Primary Table & Content Shell
// -------------------------------------------------------------
ob_start();
?>
<table class="table align-middle table-hover mb-0 fee-report-table <?= empty($challanRows) ? 'has-empty-state' : '' ?>" id="challanRegisterTable" style="width: 100%;">
    <thead class="table-light">
        <tr>
            <th class="ps-3" style="width: 14%;">CHALLAN / CONSUMER #</th>
            <th style="width: 18%;">STUDENT DETAILS</th>
            <th style="width: 10%;">ISSUED</th>
            <th style="width: 10%;">DUE</th>
            <th style="width: 14%;">FEE HEADS</th>
            <th class="text-end" style="width: 10%;">TOTAL (<?= htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') ?>)</th>
            <th class="text-end" style="width: 8%;">PAID</th>
            <th class="text-end" style="width: 8%;">BALANCE</th>
            <th style="width: 8%;">STATUS</th>
            <th class="text-center pe-3" style="width: 6%;">PRINT</th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($challanRows)): ?>
            <tr class="challan-register-empty-row report-empty-row">
                <td colspan="10" class="text-center py-5 border-0">
                    <?php
                    $empty_icon = 'fas fa-file-invoice';
                    $empty_icon_color = 'icon-primary';
                    $empty_title = 'No challans match these filters';
                    $empty_desc = 'No fee vouchers were found matching the selected dates, program, academic year, shift, or status.';
                    $empty_actions_html = '<a href="fee_reports.php?report=challan-register" data-fee-report-reset class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold"><i class="fas fa-redo me-1"></i> Reset Filters</a>';
                    include __DIR__ . '/components/report_empty_state.php';
                    ?>
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($challanRows as $row):
                $status = strtolower((string)($row['status'] ?? 'unpaid'));
                $badge = match ($status) {
                    'paid'    => 'success',
                    'partial' => 'warning',
                    'overdue' => 'danger',
                    default   => 'secondary',
                };
            ?>
                <tr class="challan-register-row">
                    <td class="ps-3">
                        <div class="fw-bold text-dark font-monospace"><?= htmlspecialchars($row['challan_number'], ENT_QUOTES, 'UTF-8') ?></div>
                        <small class="text-muted"><?= htmlspecialchars($row['consumer_number'] ?: 'No consumer number', ENT_QUOTES, 'UTF-8') ?></small>
                    </td>
                    <td>
                        <div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                        <small class="text-muted"><?= htmlspecialchars($row['roll_no'] . ' | ' . ($row['class_name'] ?? '') . ' | ' . ($row['shift'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                    </td>
                    <td data-order="<?= htmlspecialchars($row['issue_date'], ENT_QUOTES, 'UTF-8') ?>">
                        <span class="small text-muted text-nowrap"><?= htmlspecialchars(date('M d, Y', strtotime($row['issue_date'])), ENT_QUOTES, 'UTF-8') ?></span>
                    </td>
                    <td>
                        <span class="small text-muted text-nowrap"><?= htmlspecialchars(date('M d, Y', strtotime($row['due_date'])), ENT_QUOTES, 'UTF-8') ?></span>
                    </td>
                    <td>
                        <div class="fw-semibold text-dark text-truncate" style="max-width: 150px;" title="<?= htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8') ?></div>
                        <small class="text-muted text-truncate d-block" style="max-width: 150px;" title="<?= htmlspecialchars($row['fee_heads'] ?: 'Legacy title fallback', ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($row['fee_heads'] ?: 'Legacy title fallback', ENT_QUOTES, 'UTF-8') ?></small>
                    </td>
                    <td class="text-end fw-semibold font-monospace">
                        <?= number_format((float)$row['total_amount'], 2) ?>
                    </td>
                    <td class="text-end text-success font-monospace">
                        <?= number_format((float)$row['paid_amount'], 2) ?>
                    </td>
                    <td class="text-end fw-bold text-danger font-monospace">
                        <?= number_format((float)$row['balance'], 2) ?>
                    </td>
                    <td>
                        <span class="badge bg-<?= $badge ?>-subtle text-<?= $badge ?> border border-<?= $badge ?>-subtle text-uppercase font-size-11 px-2 py-1 rounded-pill">
                            <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </td>
                    <td class="text-center pe-3">
                        <?php if (!empty($row['token'])): ?>
                            <a class="btn btn-sm btn-outline-secondary rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 28px; height: 28px;" href="print_challan.php?token=<?= urlencode($row['token']) ?>" target="_blank" rel="noopener" title="Print challan">
                                <i class="fas fa-print font-size-11"></i>
                            </a>
                        <?php else: ?>
                            <span class="text-muted">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
    <?php if (!empty($challanRows)): ?>
        <tfoot class="table-light">
            <tr class="fw-bold font-size-12 text-dark">
                <td colspan="5" class="ps-3">
                    TOTAL MATCHING CHALLANS: <?= (int)$challanData['total_challans'] ?> (<?= (int)$challanData['paid_count'] ?> PAID &bull; <?= (int)$challanData['open_count'] ?> OPEN)
                    <?php if ((float)$challanData['discount_value'] > 0): ?>
                        &bull; <span class="text-muted fw-normal">Total Concessions: <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$challanData['discount_value'], 2) ?></span>
                    <?php endif; ?>
                </td>
                <td class="text-end font-monospace"><?= number_format((float)$challanData['issued_value'], 2) ?></td>
                <td class="text-end font-monospace text-success"><?= number_format((float)$challanData['paid_value'], 2) ?></td>
                <td class="text-end font-monospace text-danger"><?= number_format((float)$challanData['outstanding_value'], 2) ?></td>
                <td colspan="2"></td>
            </tr>
        </tfoot>
    <?php endif; ?>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_class = 'fee-report-table-card';
$content_shell_id = '';
$content_shell_header_html = '';

include __DIR__ . '/components/report_content_shell.php';

// -------------------------------------------------------------
// 5. Audit & Source Disclosures
// -------------------------------------------------------------
$report_disclosures = [
    '<strong>Issue Date Basis:</strong> Records are indexed by challan generation timestamp (<code>i.created_at</code>) and track the complete fee invoice lifecycle across all stages (unpaid, partial, paid, overdue).',
    '<strong>FoxPro Compatibility:</strong> Serial generation conforms to legacy <code>voucher.scx</code> and <code>voucher1.frx</code> (<code>voucher_mas.dbf</code>) numbering templates: <code>YEAR - PADL(cno, 6, "0")</code>.',
    '<strong>Tenant Isolation:</strong> Strictly scoped to this institution and active academic session. Invoices and tokens belong exclusively to this tenant.',
];
$report_warnings = [];
if (!empty($challanData['is_truncated'])) {
    $report_warnings[] = 'Showing the newest 1,000 matching challans. Narrow the date range or filters, or use <strong>Export CSV</strong> to download up to 10,000 matching records.';
}

include __DIR__ . '/components/report_disclosure.php';
