<?php
if (empty($admit_card_clearance_report)) {
    return;
}

$clearanceData = $admit_card_clearance_report;
$clearanceRows = $clearanceData['rows'] ?? [];
$clearanceFilters = $clearanceData['filters'] ?? [];
$clearancePolicy = $clearanceData['policy'] ?? null;
$currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currencyCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';
$clearanceExportQuery = http_build_query([
    'action' => 'export_admit_card_clearance_csv',
    'clearance_policy_id' => $clearanceFilters['policy_id'] ?? 0,
    'clearance_rule_group' => $clearanceFilters['rule_group'] ?? 'all',
    'clearance_status' => $clearanceFilters['clearance_status'] ?? 'all',
    'clearance_technology_id' => $clearanceFilters['technology_id'] ?? 0,
    'clearance_class_name' => $clearanceFilters['class_name'] ?? '',
    'clearance_shift' => $clearanceFilters['shift'] ?? 'all',
    'clearance_academic_year' => $clearanceFilters['academic_year'] ?? 'all',
    'clearance_search' => $clearanceFilters['search'] ?? '',
]);
?>

<div class="fee-report-section" id="admitCardClearanceReport">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
        <div>
            <h5 class="mb-1 fw-bold text-dark">Exam / Admit-Card Clearance Report</h5>
            <p class="mb-0 text-muted font-size-13">Policy-driven financial clearance for active-session students</p>
        </div>
        <a id="exportAdmitCardClearanceBtn" class="btn btn-outline-success" href="fee_reports.php?<?= htmlspecialchars($clearanceExportQuery, ENT_QUOTES, 'UTF-8') ?>">
            <i class="fas fa-file-csv me-2"></i>Export CSV
        </a>
    </div>

    <?php if (($clearanceData['configuration_status'] ?? '') === 'no_policy'): ?>
        <div class="alert alert-danger py-2 font-size-13"><strong>Clearance unavailable:</strong> no active examination policy is configured. No student is marked eligible.</div>
    <?php elseif (($clearanceData['configuration_status'] ?? '') === 'no_rules'): ?>
        <div class="alert alert-warning py-2 font-size-13"><strong>Clearance rules required:</strong> the selected policy has no active admit-card clearance rules. No student is marked eligible.</div>
    <?php else: ?>
        <div class="alert alert-info py-2 font-size-13">
            <strong><?= htmlspecialchars($clearancePolicy['name'] ?? 'Exam policy', ENT_QUOTES, 'UTF-8') ?>:</strong>
            eligibility is evaluated from the configured fee rules below. Itemized charges use stored item balances; non-itemized legacy charges use invoice-title matching.
        </div>
    <?php endif; ?>

    <form id="admitCardClearanceFilterForm" method="get" action="fee_reports.php" class="border-top border-bottom py-3 mb-3">
        <input type="hidden" name="tab" value="clearance">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-lg-3">
                <label class="form-label font-size-12 fw-semibold" for="clearancePolicy">Policy</label>
                <select class="form-select" id="clearancePolicy" name="clearance_policy_id">
                    <option value="0">Default policy</option>
                    <?php foreach (($clearanceData['policies'] ?? []) as $policy): ?>
                        <option value="<?= (int)$policy['id'] ?>" <?= (int)($clearanceFilters['policy_id'] ?? 0) === (int)$policy['id'] ? 'selected' : '' ?>><?= htmlspecialchars($policy['name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label font-size-12 fw-semibold" for="clearanceRuleGroup">Clearance Stage</label>
                <select class="form-select" id="clearanceRuleGroup" name="clearance_rule_group">
                    <option value="all">All stages</option>
                    <?php foreach (($clearanceData['rule_groups'] ?? []) as $group): ?>
                        <option value="<?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?>" <?= ($clearanceFilters['rule_group'] ?? 'all') === $group ? 'selected' : '' ?>><?= htmlspecialchars(ucwords(str_replace('_', ' ', $group)), ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label font-size-12 fw-semibold" for="clearanceStatus">Status</label>
                <select class="form-select" id="clearanceStatus" name="clearance_status">
                    <?php foreach (['all' => 'All statuses', 'eligible' => 'Eligible', 'blocked' => 'Blocked', 'not_configured' => 'Not configured'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= ($clearanceFilters['clearance_status'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label font-size-12 fw-semibold" for="clearanceTechnology">Program</label>
                <select class="form-select" id="clearanceTechnology" name="clearance_technology_id">
                    <option value="0">All programs</option>
                    <?php foreach (($clearanceData['technologies'] ?? []) as $id => $name): ?>
                        <option value="<?= (int)$id ?>" <?= (int)($clearanceFilters['technology_id'] ?? 0) === (int)$id ? 'selected' : '' ?>><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label font-size-12 fw-semibold" for="clearanceAcademicYear">Academic Year</label>
                <select class="form-select" id="clearanceAcademicYear" name="clearance_academic_year">
                    <option value="all" <?= ($clearanceFilters['academic_year'] ?? 'all') === 'all' ? 'selected' : '' ?>>All years</option>
                    <option value="1" <?= ($clearanceFilters['academic_year'] ?? '') === '1' ? 'selected' : '' ?>>1st Year</option>
                    <option value="2" <?= ($clearanceFilters['academic_year'] ?? '') === '2' ? 'selected' : '' ?>>2nd Year</option>
                    <option value="3" <?= ($clearanceFilters['academic_year'] ?? '') === '3' ? 'selected' : '' ?>>3rd Year</option>
                </select>
            </div>
            <div class="col-6 col-lg-1">
                <label class="form-label font-size-12 fw-semibold" for="clearanceShift">Shift</label>
                <select class="form-select" id="clearanceShift" name="clearance_shift">
                    <?php foreach (['all' => 'All', 'Morning' => 'Morning', 'Evening' => 'Evening', 'Weekend' => 'Weekend'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= ($clearanceFilters['shift'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-5">
                <label class="form-label font-size-12 fw-semibold" for="clearanceSearch">Search</label>
                <input class="form-control" id="clearanceSearch" name="clearance_search" maxlength="100" value="<?= htmlspecialchars($clearanceFilters['search'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Student or roll number">
            </div>
            <div class="col-12 col-lg-4 d-flex justify-content-lg-end gap-2">
                <a id="admitCardClearanceResetBtn" class="btn btn-light border" href="fee_reports.php?tab=clearance"><i class="fas fa-rotate-left me-2"></i>Reset</a>
                <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-2"></i>Apply Filters</button>
            </div>
        </div>
    </form>

    <?php if (!empty($clearanceData['active_rules'])): ?>
        <div class="d-flex flex-wrap gap-2 mb-3" aria-label="Active clearance rules">
            <?php foreach ($clearanceData['active_rules'] as $rule): ?>
                <span class="badge bg-light text-dark border py-2 px-3"><?= htmlspecialchars($rule['fee_head_label'], ENT_QUOTES, 'UTF-8') ?>: <?= htmlspecialchars(str_replace('_', ' ', $rule['required_status']), ENT_QUOTES, 'UTF-8') ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-3">
        <?php foreach ([
            ['Students', (int)$clearanceData['total_students'], 'fa-users', 'primary'],
            ['Eligible', (int)$clearanceData['eligible_count'], 'fa-circle-check', 'success'],
            ['Blocked', (int)$clearanceData['blocked_count'], 'fa-ban', 'danger'],
            ['Rule Balance', $currencySymbol . ' ' . number_format((float)$clearanceData['blocking_balance'], 2), 'fa-money-bill-wave', 'warning'],
        ] as [$label, $value, $icon, $color]): ?>
            <div class="col-6 col-lg-3"><div class="fee-report-kpi-card h-100"><div class="d-flex align-items-center justify-content-between gap-2"><div><div class="fee-report-stat-label"><?= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') ?></div><div class="fw-bold text-dark mt-1"><?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?></div></div><i class="fas <?= $icon ?> text-<?= $color ?>"></i></div></div></div>
        <?php endforeach; ?>
    </div>

    <p class="text-muted font-size-12 mb-3">Rule Balance sums failed rule balances and may overlap when multiple configured rules target the same charge.</p>
    <?php if (!empty($clearanceData['is_truncated'])): ?><div class="alert alert-warning py-2 font-size-13">Showing the first 1,000 matching students. Narrow the filters or export up to 20,000 rows.</div><?php endif; ?>

    <div class="table-responsive border rounded-3">
        <table class="table table-hover align-middle mb-0 fee-report-table" id="admitCardClearanceTable">
            <thead class="bg-light"><tr><th>Student</th><th>Program / Class</th><th>Policy</th><th>Clearance</th><th>Rule Results</th><th class="text-end">Rule Balance (<?= htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') ?>)</th><th>Blocking Reasons</th></tr></thead>
            <tbody>
            <?php if (!$clearanceRows): ?>
                <tr><td colspan="7" class="text-center text-muted py-5"><i class="fas fa-user-shield fa-2x mb-2 d-block opacity-50"></i>No students match these clearance filters.</td></tr>
            <?php else: foreach ($clearanceRows as $row):
                $status = $row['clearance_status'];
                $statusColor = $status === 'eligible' ? 'success' : ($status === 'blocked' ? 'danger' : 'secondary');
            ?>
                <tr class="admit-card-clearance-row">
                    <td><div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['roll_no'] ?: 'No roll number', ENT_QUOTES, 'UTF-8') ?> | <?= htmlspecialchars($row['shift'] ?? '', ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td><div><?= htmlspecialchars($row['program_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['class_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td><div class="font-size-13"><?= htmlspecialchars($clearancePolicy['name'] ?? 'Not configured', ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($clearancePolicy['board_label'] ?? 'Board', ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td><span class="badge bg-<?= $statusColor ?>-subtle text-<?= $statusColor ?> border text-uppercase"><?= htmlspecialchars(str_replace('_', ' ', $status), ENT_QUOTES, 'UTF-8') ?></span><div class="font-size-12 text-muted mt-1"><?= (int)$row['rules_passed'] ?>/<?= (int)$row['rules_total'] ?> rules cleared</div></td>
                    <td><?php if (!$row['rule_results']): ?><span class="text-muted font-size-12">No rules configured</span><?php else: ?><div class="d-flex flex-column gap-1"><?php foreach ($row['rule_results'] as $rule): ?><span class="font-size-12 <?= $rule['passed'] ? 'text-success' : 'text-danger' ?>"><i class="fas <?= $rule['passed'] ? 'fa-check' : 'fa-xmark' ?> me-1"></i><?= htmlspecialchars($rule['label'], ENT_QUOTES, 'UTF-8') ?> (<?= number_format((float)$rule['outstanding'], 2) ?>)</span><?php endforeach; ?></div><?php endif; ?></td>
                    <td class="text-end fw-bold <?= (float)$row['blocking_balance'] > 0 ? 'text-danger' : 'text-success' ?>"><?= number_format((float)$row['blocking_balance'], 2) ?></td>
                    <td class="font-size-12"><?= $row['blocked_reasons'] ? htmlspecialchars(implode(' ', $row['blocked_reasons']), ENT_QUOTES, 'UTF-8') : '<span class="text-success">All configured rules cleared.</span>' ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
