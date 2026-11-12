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
    'monthly_summary'   => [],
    'is_truncated'      => false,
    'rows'              => [],
    'filters'           => [
        'start_date'     => date('Y-m-01'),
        'end_date'       => date('Y-m-t'),
        'months'         => [],
        'status'         => 'all',
        'source'         => 'all',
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

$startDateDisplay = formatDisplayDate($challanFilters['start_date'] ?? date('Y-m-01'));
$endDateDisplay = formatDisplayDate($challanFilters['end_date'] ?? date('Y-m-t'));

// -------------------------------------------------------------
// 1. Filter Panel (Modern 2-Row Layout)
// Preserved Form ID: id="challanRegisterFilterForm"
// -------------------------------------------------------------
$filter_form_id = 'challanRegisterFilterForm';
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

// Search bar configuration for Row 2
$search_name = 'challan_search';
$search_value = $challanFilters['search'] ?? '';
$search_placeholder = 'Search student name, roll number, or challan number...';
$search_id = 'challanSearch';

ob_start();
?>
<div class="col-12 col-sm-6 col-md-4 col-lg-2">
    <label class="report-filter-label" for="challanStartDate">Issued From</label>
    <input class="form-control report-form-control" type="date" id="challanStartDate" name="challan_start_date" value="<?= htmlspecialchars($challanFilters['start_date'] ?? date('Y-m-01'), ENT_QUOTES, 'UTF-8') ?>">
</div>
<div class="col-12 col-sm-6 col-md-4 col-lg-2">
    <label class="report-filter-label" for="challanEndDate">Issued To</label>
    <input class="form-control report-form-control" type="date" id="challanEndDate" name="challan_end_date" value="<?= htmlspecialchars($challanFilters['end_date'] ?? date('Y-m-t'), ENT_QUOTES, 'UTF-8') ?>">
</div>
<div class="col-12 col-sm-6 col-md-4 col-lg-2">
    <label class="report-filter-label" for="challanFilterSession">Session</label>
    <select class="form-select report-form-control" id="challanFilterSession" name="session_id">
        <?php include __DIR__ . '/components/session_options.php'; ?>
    </select>
</div>
<div class="col-12 col-sm-6 col-md-4 col-lg-2">
    <label class="report-filter-label" for="challanTechnology">Program</label>
    <select class="form-select report-form-control" id="challanTechnology" name="challan_technology_id">
        <option value="0">All Programs</option>
        <?php foreach ($technologies as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= ((int)($challanFilters['technology_id'] ?? 0) === (int)$t['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>
<div class="col-12 col-sm-6 col-md-4 col-lg-2">
    <label class="report-filter-label" for="challanAcademicYear">Year</label>
    <select class="form-select report-form-control" id="challanAcademicYear" name="challan_academic_year">
        <?php
        $selected_class_year = $challanFilters['academic_year'] ?? 'all';
        include __DIR__ . '/components/class_year_options.php';
        ?>
    </select>
</div>
<div class="col-12 col-sm-6 col-md-4 col-lg-1">
    <label class="report-filter-label" for="challanShift">Shift</label>
    <select class="form-select report-form-control" id="challanShift" name="challan_shift">
        <option value="all" <?= ($challanFilters['shift'] ?? 'all') === 'all' ? 'selected' : '' ?>>All</option>
        <option value="Morning" <?= ($challanFilters['shift'] ?? '') === 'Morning' ? 'selected' : '' ?>>Morning</option>
        <option value="Evening" <?= ($challanFilters['shift'] ?? '') === 'Evening' ? 'selected' : '' ?>>Evening</option>
        <option value="Weekend" <?= ($challanFilters['shift'] ?? '') === 'Weekend' ? 'selected' : '' ?>>Weekend</option>
    </select>
</div>
<div class="col-12 col-sm-6 col-md-4 col-lg-1">
    <label class="report-filter-label" for="challanStatus">Status</label>
    <select class="form-select report-form-control" id="challanStatus" name="challan_status">
        <?php foreach (['all' => 'All', 'unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid', 'overdue' => 'Overdue'] as $val => $lbl): ?>
            <option value="<?= $val ?>" <?= ($challanFilters['status'] ?? 'all') === $val ? 'selected' : '' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="col-12 col-sm-6 col-md-4 col-lg-2">
    <label class="report-filter-label" for="challanSource">Source</label>
    <select class="form-select report-form-control" id="challanSource" name="challan_source">
        <?php foreach (['all' => 'All', 'invoices' => 'Non-admission invoices', 'admissions' => 'Admissions only'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($challanFilters['source'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="col-12 mt-3 pt-3 border-top">
    <label class="report-filter-label" for="challanMonthPicker">Issue months (optional)</label>
    <div class="small text-muted mb-2">Choose up to three months. Selected months appear below and replace the date range above.</div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <input class="form-control report-form-control" type="month" id="challanMonthPicker" style="width: 210px; max-width: 100%;" value="<?= htmlspecialchars($challanFilters['months'] ? end($challanFilters['months']) : '', ENT_QUOTES, 'UTF-8') ?>" aria-label="Select issue month">
        <div class="d-flex flex-wrap gap-2 align-items-center" data-challan-selected-months aria-live="polite">
            <?php foreach (($challanFilters['months'] ?? []) as $selectedMonth): ?>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle d-inline-flex align-items-center" data-challan-month="<?= htmlspecialchars($selectedMonth, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars(DateTimeImmutable::createFromFormat('!Y-m', $selectedMonth)->format('F Y'), ENT_QUOTES, 'UTF-8') ?>
                    <input type="hidden" name="challan_months[]" value="<?= htmlspecialchars($selectedMonth, ENT_QUOTES, 'UTF-8') ?>">
                    <button type="button" class="btn p-0 ms-2 text-primary border-0" data-remove-challan-month aria-label="Remove <?= htmlspecialchars($selectedMonth, ENT_QUOTES, 'UTF-8') ?>">&times;</button>
                </span>
            <?php endforeach; ?>
        </div>
    </div>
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
        'subtitle'   => 'Charges after concessions',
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

if (!empty($challanData['monthly_summary'])): ?>
<div class="mb-3">
    <h3 class="h6 mb-1">Charges by issue month</h3>
    <p class="small text-muted mb-3">Payment and balance figures include all recorded payments through today.</p>
    <div class="row g-3">
        <?php foreach ($challanData['monthly_summary'] as $monthRow):
            $issued = (float)$monthRow['issued_value'];
            $paid = (float)$monthRow['paid_value'];
            $outstanding = (float)$monthRow['outstanding_value'];
            $collectionRate = $issued > 0 ? min(100, max(0, 100 * $paid / $issued)) : 0;
            $paymentState = $issued <= 0 ? 'No balance' : ($outstanding <= 0 ? 'Paid in full' : ($paid > 0 ? 'Partially paid' : 'Unpaid'));
            $stateColor = $outstanding <= 0 ? 'success' : ($paid > 0 ? 'warning' : 'danger');
        ?>
        <div class="col-12">
            <div class="card h-100 border shadow-sm rounded-3">
                <div class="card-body">
                    <div class="row g-3 align-items-center">
                        <div class="col-12 col-md-3">
                            <div class="small text-muted">ISSUE MONTH</div>
                            <h4 class="h6 fw-bold mb-1"><?= htmlspecialchars(DateTimeImmutable::createFromFormat('!Y-m', $monthRow['issue_month'])->format('F Y'), ENT_QUOTES, 'UTF-8') ?></h4>
                            <div class="small text-muted"><?= (int)$monthRow['invoice_count'] ?> charges · <?= (int)$monthRow['paid_count'] ?> paid in full</div>
                            <span class="badge bg-<?= $stateColor ?>-subtle text-<?= $stateColor ?> border border-<?= $stateColor ?>-subtle rounded-pill mt-2"><?= $paymentState ?></span>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="small text-muted">Outstanding</div>
                            <div class="fs-5 fw-bold text-<?= $outstanding > 0 ? 'danger' : 'success' ?>"><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format($outstanding, 2) ?></div>
                        </div>
                        <div class="col-6 col-md-2">
                            <div class="small text-muted">Issued</div>
                            <div class="fw-semibold"><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format($issued, 2) ?></div>
                        </div>
                        <div class="col-6 col-md-2">
                            <div class="small text-muted">Paid</div>
                            <div class="fw-semibold text-success"><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format($paid, 2) ?></div>
                        </div>
                        <div class="col-6 col-md-2">
                            <div class="small text-muted mb-1">Collection</div>
                            <div class="progress" role="progressbar" aria-label="Collection rate" aria-valuenow="<?= (int)round($collectionRate) ?>" aria-valuemin="0" aria-valuemax="100" style="height: 6px;">
                                <div class="progress-bar bg-success" style="width: <?= round($collectionRate, 1) ?>%;"></div>
                            </div>
                            <div class="small text-muted mt-1"><?= number_format($collectionRate, 1) ?>% collected</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif;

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
            <th style="width: 16%;">DATES</th>
            <th style="width: 18%;">FEE HEADS</th>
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
                <td colspan="9" class="text-center py-5 border-0">
                    <?php
                    $empty_icon = 'fas fa-file-invoice';
                    $empty_icon_color = 'icon-primary';
                    $empty_title = 'No challans match these filters';
                    $empty_desc = 'No fee vouchers were found matching the selected dates, program, academic year, shift, or status.';
                    $empty_actions_html = '<a href="fee_reports.php?report=challan-register" data-fee-report-reset class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold">Reset Filters</a>';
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
                        <small class="d-block text-primary"><?= htmlspecialchars($row['source_label'] ?? 'Raised invoice', ENT_QUOTES, 'UTF-8') ?></small>
                    </td>
                    <td>
                        <div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                        <small class="text-muted"><?= htmlspecialchars($row['roll_no'] . ' | ' . ($row['class_name'] ?? '') . ' | ' . ($row['shift'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                    </td>
                    <td data-order="<?= htmlspecialchars($row['issue_date'], ENT_QUOTES, 'UTF-8') ?>">
                        <div class="small text-nowrap"><span class="text-muted">Issue:</span> <?= htmlspecialchars(formatDisplayDate($row['issue_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="small text-nowrap" title="Latest recorded payment date"><span class="text-muted">Received:</span> <?= !empty($row['last_payment_date']) ? htmlspecialchars(formatDisplayDate($row['last_payment_date']), ENT_QUOTES, 'UTF-8') : '—' ?></div>
                        <div class="small text-nowrap"><span class="text-muted">Due:</span> <?= htmlspecialchars(formatDisplayDate($row['due_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></div>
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
                            <a class="btn btn-sm btn-outline-secondary rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 28px; height: 28px;" href="<?= htmlspecialchars(getAppBaseUrl() . (($row['source_type'] ?? '') === 'admission_form' ? 'print-admission-form-voucher?token=' : 'print-challan?token=') . rawurlencode($row['token']), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" title="Print challan">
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
                <td colspan="4" class="ps-3">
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
?>

<?php if (($challanData['page_size'] ?? 0) > 0 && ($challanData['total_challans'] ?? 0) > 0):
    $challanPage = (int)$challanData['page'];
    $challanPageSize = (int)$challanData['page_size'];
    $challanTotalPages = (int)$challanData['total_pages'];
    $challanPageUrl = static function (int $targetPage): string {
        $params = $_GET;
        unset($params['action']);
        $params['report'] = 'challan-register';
        $params['challan_page'] = $targetPage;
        return 'fee_reports.php?' . http_build_query($params);
    };
?>
<nav class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3" aria-label="Invoice payments pages">
    <span class="small text-muted">Showing <?= (($challanPage - 1) * $challanPageSize) + 1 ?>–<?= min($challanPage * $challanPageSize, (int)$challanData['total_challans']) ?> of <?= (int)$challanData['total_challans'] ?> charges</span>
    <?php if ($challanTotalPages > 1): ?>
    <div class="d-flex flex-wrap gap-1">
        <?php if ($challanPage > 1):
            $previousUrl = $challanPageUrl($challanPage - 1);
        ?>
            <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars($previousUrl, ENT_QUOTES, 'UTF-8') ?>" data-module="<?= htmlspecialchars($previousUrl, ENT_QUOTES, 'UTF-8') ?>">Previous</a>
        <?php endif; ?>
        <?php foreach (range(max(1, $challanPage - 2), min($challanTotalPages, $challanPage + 2)) as $targetPage):
            $pageUrl = $challanPageUrl($targetPage);
        ?>
            <a class="btn btn-sm <?= $targetPage === $challanPage ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8') ?>" data-module="<?= htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8') ?>" <?= $targetPage === $challanPage ? 'aria-current="page"' : '' ?>><?= $targetPage ?></a>
        <?php endforeach; ?>
        <?php if ($challanPage < $challanTotalPages):
            $nextUrl = $challanPageUrl($challanPage + 1);
        ?>
            <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars($nextUrl, ENT_QUOTES, 'UTF-8') ?>" data-module="<?= htmlspecialchars($nextUrl, ENT_QUOTES, 'UTF-8') ?>">Next</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</nav>
<?php endif; ?>

<?php if (!empty($challanData['is_truncated'])): ?>
    <div class="alert alert-warning py-2 px-3 font-size-12 rounded-2 mt-3 d-flex align-items-center gap-2">
        <i class="fas fa-exclamation-triangle flex-shrink-0 text-warning"></i>
        <span>Showing the newest 1,000 matching challans. Narrow the date range or filters, or use <strong>Export CSV</strong> to download up to 10,000 matching records.</span>
    </div>
<?php endif; ?>
