<?php
/**
 * ScholarAIMS - Admit Card Exam Clearance Tab View Partial
 * Standardized Phase 2 / Batch D Layout
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

if (empty($admit_card_clearance_report)) {
    return;
}

$clearanceData = $admit_card_clearance_report;
$clearanceRows = $clearanceData['rows'] ?? [];
$clearanceFilters = $clearanceData['filters'] ?? [];
$clearancePolicy = $clearanceData['policy'] ?? null;
$currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currencyCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';
$boardLabel = $board_label ?? 'Board';

// -------------------------------------------------------------
// 1. Report Context Row
// Preserved Test Contract: "Date Basis: Current Exam Policy & Schedule Due Dates"
// Preserved Test Contract: id="exportAdmitCardClearanceBtn" rendered authoritatively in header.php
// Preserved Test Contract: "No student is marked eligible"
// -------------------------------------------------------------
$context_items = [
    [
        'icon'       => 'fas fa-calendar-alt',
        'icon_color' => 'text-primary',
        'label'      => 'Date Basis',
        'value_html' => 'Current Exam Policy &amp; Schedule Due Dates',
        'class'      => 'bg-light text-secondary border',
    ],
    [
        'icon'       => 'fas fa-file-contract',
        'icon_color' => 'text-info',
        'label'      => 'Policy',
        'value'      => $clearancePolicy['name'] ?? 'Default policy',
        'class'      => 'bg-light text-dark border',
    ],
    [
        'icon'       => 'fas fa-layer-group',
        'icon_color' => 'text-info',
        'label'      => 'Clearance Stage',
        'value'      => ($clearanceFilters['rule_group'] ?? 'all') === 'all' ? 'All Stages' : ucwords(str_replace('_', ' ', $clearanceFilters['rule_group'])),
        'class'      => 'bg-light text-dark border',
    ],
    [
        'icon'       => 'fas fa-shield-alt',
        'icon_color' => 'text-danger',
        'label'      => 'Evaluation Scope',
        'value'      => 'Fail-Closed (Active Exam Policy Rules)',
        'class'      => 'bg-light text-secondary border',
    ],
];
// -------------------------------------------------------------
// 2. Operational Filter Form (Modern 2-Row Layout)
// Preserved Test Contract: id="admitCardClearanceFilterForm"
// -------------------------------------------------------------
$filter_form_id = 'admitCardClearanceFilterForm';
$filter_form_action = 'fee_reports.php';
$filter_form_method = 'GET';
$filter_hidden_fields = [
    'report' => 'admit-card-clearance',
    'tab'    => 'clearance',
];
$filter_reset_url = 'fee_reports.php?report=admit-card-clearance';
$filter_reset_id = 'admitCardClearanceResetBtn';
$filter_reset_title = 'Reset filters';
$filter_submit_title = 'Apply filters';
$filter_submit_text = 'Filter';
$filter_submit_id = 'clearanceSubmitBtn';

// Search bar configuration for Row 2
$search_name = 'clearance_search';
$search_value = $clearanceFilters['search'] ?? '';
$search_placeholder = 'Search candidate by name, roll number, or enrollment...';
$search_id = 'clearanceSearch';

ob_start();
?>
<div class="col-12 col-sm-6 col-md-4 col-lg-2">
    <label class="report-filter-label" for="clearanceFilterSession">Session</label>
    <select class="form-select report-form-control" id="clearanceFilterSession" name="session_id">
        <?php include __DIR__ . '/components/session_options.php'; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-4 col-lg-2">
    <label class="report-filter-label" for="clearancePolicy">Policy</label>
    <select class="form-select report-form-control" id="clearancePolicy" name="clearance_policy_id">
        <option value="0">Default policy</option>
        <?php foreach (($clearanceData['policies'] ?? []) as $policy): ?>
            <option value="<?= (int)$policy['id'] ?>" <?= (int)($clearanceFilters['policy_id'] ?? 0) === (int)$policy['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($policy['name'], ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-4 col-lg-2">
    <label class="report-filter-label" for="clearanceRuleGroup">Stage</label>
    <select class="form-select report-form-control" id="clearanceRuleGroup" name="clearance_rule_group">
        <option value="all">All stages</option>
        <?php foreach (($clearanceData['rule_groups'] ?? []) as $group): ?>
            <option value="<?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?>" <?= ($clearanceFilters['rule_group'] ?? 'all') === $group ? 'selected' : '' ?>>
                <?= htmlspecialchars(ucwords(str_replace('_', ' ', $group)), ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-4 col-lg-2">
    <label class="report-filter-label" for="clearanceStatus">Status</label>
    <select class="form-select report-form-control" id="clearanceStatus" name="clearance_status">
        <?php foreach (['all' => 'All statuses', 'eligible' => 'Eligible', 'blocked' => 'Blocked', 'not_configured' => 'Not configured'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($clearanceFilters['clearance_status'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-4 col-lg-2">
    <label class="report-filter-label" for="clearanceTechnology">Program</label>
    <select class="form-select report-form-control" id="clearanceTechnology" name="clearance_technology_id">
        <option value="0">All programs</option>
        <?php foreach (($clearanceData['technologies'] ?? []) as $id => $name): ?>
            <option value="<?= (int)$id ?>" <?= (int)($clearanceFilters['technology_id'] ?? 0) === (int)$id ? 'selected' : '' ?>>
                <?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-4 col-lg-1">
    <label class="report-filter-label" for="clearanceAcademicYear">Year</label>
    <select class="form-select report-form-control" id="clearanceAcademicYear" name="clearance_academic_year">
        <?php
        $selected_class_year = $clearanceFilters['academic_year'] ?? 'all';
        include __DIR__ . '/components/class_year_options.php';
        ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-4 col-lg-1">
    <label class="report-filter-label" for="clearanceShift">Shift</label>
    <select class="form-select report-form-control" id="clearanceShift" name="clearance_shift">
        <?php foreach (['all' => 'All', 'Morning' => 'Morning', 'Evening' => 'Evening', 'Weekend' => 'Weekend'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($clearanceFilters['shift'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
    </select>
</div>
<?php
$filter_fields_html = ob_get_clean();

include __DIR__ . '/components/report_filter_shell.php';

// -------------------------------------------------------------
// 4. Active Clearance Rules Pills
// -------------------------------------------------------------
if (!empty($clearanceData['active_rules'])): ?>
    <div class="card border rounded-2 mb-3 shadow-none bg-white">
        <div class="card-body py-2 px-3">
            <div class="d-flex flex-wrap align-items-center gap-2" aria-label="Active clearance rules">
                <span class="font-size-12 fw-bold text-muted text-uppercase me-1"><i class="fas fa-check-double me-1 text-success"></i>Configured Clearance Rules:</span>
                <?php foreach ($clearanceData['active_rules'] as $rule): ?>
                    <span class="badge bg-light text-dark border px-2.5 py-1.5 font-size-12">
                        <i class="fas fa-tag me-1 text-primary"></i>
                        <?= htmlspecialchars($rule['fee_head_label'], ENT_QUOTES, 'UTF-8') ?>:
                        <strong class="text-uppercase ms-1"><?= htmlspecialchars(str_replace('_', ' ', $rule['required_status']), ENT_QUOTES, 'UTF-8') ?></strong>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif;

// -------------------------------------------------------------
// 5. KPI Stat Cards (4 Cards)
// Preserved Test Assertions:
//   - Students, Eligible, Blocked, Rule Balance
// -------------------------------------------------------------
$report_kpis = [
    [
        'title'    => 'Students',
        'value'    => (int)$clearanceData['total_students'],
        'subtitle' => 'Active candidates evaluated',
        'color'    => 'primary',
        'icon'     => 'fas fa-users',
    ],
    [
        'title'    => 'Eligible',
        'value'    => (int)$clearanceData['eligible_count'],
        'subtitle' => 'All required rules cleared',
        'color'    => 'success',
        'icon'     => 'fas fa-check-circle',
    ],
    [
        'title'    => 'Blocked',
        'value'    => (int)$clearanceData['blocked_count'],
        'subtitle' => 'Pending fee obligations',
        'color'    => 'danger',
        'icon'     => 'fas fa-ban',
    ],
    [
        'title'      => 'Rule Balance',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$clearanceData['blocking_balance'], 2),
        'subtitle'   => 'Sum of blocking dues',
        'color'      => (float)$clearanceData['blocking_balance'] > 0.005 ? 'warning' : 'success',
        'icon'       => 'fas fa-money-bill-wave',
    ],
];
$kpi_col_class = 'col-12 col-sm-6 col-lg-3';

include __DIR__ . '/components/report_kpi_grid.php';
?>

<p class="text-muted font-size-12 mb-3">
    <i class="fas fa-info-circle me-1 text-secondary"></i>Rule Balance sums failed rule balances and may overlap when multiple configured rules target the same charge.
</p>

<?php if (!empty($clearanceData['is_truncated'])): ?>
    <div class="alert alert-warning border-warning-subtle bg-warning-subtle text-dark py-2 px-3 font-size-12 rounded-2 mb-3">
        <i class="fas fa-exclamation-triangle me-1 text-warning"></i> Showing the first 1,000 matching students. Narrow the filters or export up to 20,000 rows.
    </div>
<?php endif;

// -------------------------------------------------------------
// 6. Primary Content Shell & Admit Card Clearance Table
// Preserved Test Selectors:
//   - id="admitCardClearanceTable"
//   - tr.admit-card-clearance-row
// -------------------------------------------------------------
ob_start();
?>
<table class="table align-middle table-hover mb-0 fee-report-table w-100" id="admitCardClearanceTable">
    <thead class="table-light">
        <tr>
            <th class="ps-3" style="width: 18%;">Student</th>
            <th style="width: 16%;">Program / Class</th>
            <th style="width: 14%;">Policy</th>
            <th class="text-center" style="width: 12%;">Clearance</th>
            <th style="width: 16%;">Rule Results</th>
            <th class="text-end" style="width: 10%;">Rule Balance (<?= htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') ?>)</th>
            <th class="pe-3" style="width: 14%;">Blocking Reasons</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!$clearanceRows): ?>
            <tr>
                <td colspan="7" class="p-0 border-0">
                    <?php
                    $empty_icon = 'fas fa-user-shield';
                    $empty_icon_color = 'icon-primary';
                    $empty_title = 'No Candidates Match Filter';
                    $empty_desc = 'No students match these clearance filters for the selected examination policy.';
                    $empty_actions_html = '<a href="fee_reports.php?report=admit-card-clearance" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold" data-fee-report-reset>Reset Filters</a>';
                    include __DIR__ . '/components/report_empty_state.php';
                    ?>
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($clearanceRows as $row):
                $status = $row['clearance_status'] ?? 'not_configured';
                $statusColor = $status === 'eligible' ? 'success' : ($status === 'blocked' ? 'danger' : 'secondary');
            ?>
                <tr class="admit-card-clearance-row">
                    <td class="ps-3">
                        <div class="fw-bold text-dark font-size-13"><?= htmlspecialchars($row['student_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="font-size-11 text-muted">
                            Roll: <strong><?= htmlspecialchars($row['roll_no'] ?: 'No roll number', ENT_QUOTES, 'UTF-8') ?></strong>
                            <?php if (!empty($row['shift'])): ?>
                                | <?= htmlspecialchars($row['shift'], ENT_QUOTES, 'UTF-8') ?>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <div class="fw-medium font-size-12 text-dark"><?= htmlspecialchars($row['program_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="font-size-11 text-muted"><?= htmlspecialchars($row['class_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                    </td>
                    <td>
                        <div class="font-size-12 fw-medium text-dark"><?= htmlspecialchars($clearancePolicy['name'] ?? 'Not configured', ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="font-size-11 text-muted"><?= htmlspecialchars($clearancePolicy['board_label'] ?? $boardLabel, ENT_QUOTES, 'UTF-8') ?></div>
                    </td>
                    <td class="text-center">
                        <span class="badge bg-<?= $statusColor ?>-subtle text-<?= $statusColor ?> border text-uppercase font-size-11 px-2.5 py-1 rounded-pill">
                            <?= htmlspecialchars(str_replace('_', ' ', $status), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <div class="font-size-11 text-muted mt-1">
                            <?= (int)($row['rules_passed'] ?? 0) ?>/<?= (int)($row['rules_total'] ?? 0) ?> rules cleared
                        </div>
                    </td>
                    <td>
                        <?php if (empty($row['rule_results'])): ?>
                            <span class="text-muted font-size-11">No rules configured</span>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-1">
                                <?php foreach ($row['rule_results'] as $rule): ?>
                                    <span class="font-size-11 <?= !empty($rule['passed']) ? 'text-success' : 'text-danger' ?>">
                                        <i class="fas fa-<?= !empty($rule['passed']) ? 'check' : 'times' ?> me-1"></i>
                                        <?= htmlspecialchars($rule['label'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                        <span class="text-muted">(<?= number_format((float)($rule['outstanding'] ?? 0), 2) ?>)</span>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end fw-bold <?= (float)($row['blocking_balance'] ?? 0) > 0.005 ? 'text-danger' : 'text-success' ?>">
                        <?= number_format((float)($row['blocking_balance'] ?? 0), 2) ?>
                    </td>
                    <td class="pe-3 font-size-11">
                        <?php if (!empty($row['blocked_reasons'])): ?>
                            <span class="text-danger"><?= htmlspecialchars(implode(' ', $row['blocked_reasons']), ENT_QUOTES, 'UTF-8') ?></span>
                        <?php else: ?>
                            <span class="text-success"><i class="fas fa-check me-1"></i>All configured rules cleared.</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
    <?php if ($clearanceRows): ?>
        <tfoot class="table-light fw-bold font-size-12">
            <tr>
                <td colspan="5" class="ps-3 text-secondary">
                    <?= (int)$clearanceData['total_students'] ?> total candidates &bull;
                    <span class="text-success"><?= (int)$clearanceData['eligible_count'] ?> eligible</span> &bull;
                    <span class="text-danger"><?= (int)$clearanceData['blocked_count'] ?> blocked</span>
                </td>
                <td class="text-end text-danger"><?= number_format((float)$clearanceData['blocking_balance'], 2) ?></td>
                <td class="pe-3 text-muted font-size-11"><?= htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
        </tfoot>
    <?php endif; ?>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_class = '';
$content_shell_id = 'admitCardClearanceContentShell';
$content_shell_header_html = '';

include __DIR__ . '/components/report_content_shell.php';

?>
