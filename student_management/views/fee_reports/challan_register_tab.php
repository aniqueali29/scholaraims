<?php
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$challanData = $challan_register ?? [
    'total_challans' => 0, 'paid_count' => 0, 'open_count' => 0,
    'issued_value' => 0.0, 'discount_value' => 0.0, 'paid_value' => 0.0,
    'outstanding_value' => 0.0, 'is_truncated' => false, 'rows' => [],
    'filters' => ['start_date' => date('Y-m-01'), 'end_date' => date('Y-m-t'), 'status' => 'all', 'search' => ''],
];
$challanFilters = $challanData['filters'];
$challanRows = $challanData['rows'];
$technologies = $challanData['available_technologies'] ?? [];
$currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currencyCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';
$exportUrl = 'fee_reports.php?' . http_build_query([
    'action'                => 'export_challan_register_csv',
    'challan_start_date'    => $challanFilters['start_date'],
    'challan_end_date'      => $challanFilters['end_date'],
    'challan_status'        => $challanFilters['status'],
    'challan_technology_id' => $challanFilters['technology_id'] ?? 0,
    'challan_shift'         => $challanFilters['shift'] ?? 'all',
    'challan_academic_year' => $challanFilters['academic_year'] ?? 'all',
    'challan_search'        => $challanFilters['search'],
]);
$printUrl = 'print_fee_report.php?' . http_build_query([
    'type'                  => 'challans',
    'challan_start_date'    => $challanFilters['start_date'],
    'challan_end_date'      => $challanFilters['end_date'],
    'challan_status'        => $challanFilters['status'],
    'challan_technology_id' => $challanFilters['technology_id'] ?? 0,
    'challan_shift'         => $challanFilters['shift'] ?? 'all',
    'challan_academic_year' => $challanFilters['academic_year'] ?? 'all',
    'challan_search'        => $challanFilters['search'],
]);
?>

<div class="card border-0 shadow-sm rounded-4 fee-report-main-card">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h5 class="fw-bold text-dark mb-1"><i class="fas fa-file-invoice-dollar text-primary me-2"></i>Challan Register</h5>
                <p class="text-muted font-size-13 mb-0">Issued challans, student references, fee heads, due dates, and payment lifecycle.</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge bg-light text-secondary border px-3 py-2 rounded-pill font-size-12">
                    <i class="fas fa-calendar-check text-primary me-1"></i>Date Basis: Challan Issue Date (<code>i.created_at</code>)
                </span>
                <a href="<?= htmlspecialchars($printUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-dark fw-semibold" id="printChallanRegisterBtn">
                    <i class="fas fa-print me-1"></i>Print Register
                </a>
                <a href="<?= htmlspecialchars($exportUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-primary fw-semibold" id="exportChallanRegisterBtn">
                    <i class="fas fa-file-csv me-1"></i>Export CSV
                </a>
            </div>
        </div>

        <div class="p-3 rounded-3 bg-light border mb-4">
            <form method="GET" action="fee_reports.php" class="row g-2 align-items-end" id="challanRegisterFilterForm">
                <input type="hidden" name="tab" value="challans">
                <div class="col-12 col-sm-6 col-lg-2">
                    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanStartDate">Issued From</label>
                    <input class="form-control form-control-sm" type="date" id="challanStartDate" name="challan_start_date" value="<?= htmlspecialchars($challanFilters['start_date'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-12 col-sm-6 col-lg-2">
                    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanEndDate">Issued To</label>
                    <input class="form-control form-control-sm" type="date" id="challanEndDate" name="challan_end_date" value="<?= htmlspecialchars($challanFilters['end_date'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-12 col-sm-6 col-lg-2">
                    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanTechnology">Program</label>
                    <select class="form-select form-select-sm" id="challanTechnology" name="challan_technology_id">
                        <option value="0">All Programs</option>
                        <?php foreach ($technologies as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= ((int)($challanFilters['technology_id'] ?? 0) === (int)$t['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-lg-2">
                    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanAcademicYear">Academic Year</label>
                    <select class="form-select form-select-sm" id="challanAcademicYear" name="challan_academic_year">
                        <option value="all" <?= ($challanFilters['academic_year'] ?? 'all') === 'all' ? 'selected' : '' ?>>All Years</option>
                        <option value="1" <?= ($challanFilters['academic_year'] ?? '') === '1' ? 'selected' : '' ?>>1st Year</option>
                        <option value="2" <?= ($challanFilters['academic_year'] ?? '') === '2' ? 'selected' : '' ?>>2nd Year</option>
                        <option value="3" <?= ($challanFilters['academic_year'] ?? '') === '3' ? 'selected' : '' ?>>3rd Year</option>
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-lg-1">
                    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanShift">Shift</label>
                    <select class="form-select form-select-sm" id="challanShift" name="challan_shift">
                        <option value="all" <?= ($challanFilters['shift'] ?? 'all') === 'all' ? 'selected' : '' ?>>All</option>
                        <option value="Morning" <?= ($challanFilters['shift'] ?? '') === 'Morning' ? 'selected' : '' ?>>Morning</option>
                        <option value="Evening" <?= ($challanFilters['shift'] ?? '') === 'Evening' ? 'selected' : '' ?>>Evening</option>
                        <option value="Weekend" <?= ($challanFilters['shift'] ?? '') === 'Weekend' ? 'selected' : '' ?>>Weekend</option>
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-lg-1">
                    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanStatus">Status</label>
                    <select class="form-select form-select-sm" id="challanStatus" name="challan_status">
                        <?php foreach (['all' => 'All', 'unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid', 'overdue' => 'Overdue'] as $value => $label): ?>
                            <option value="<?= $value ?>" <?= $challanFilters['status'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-sm-8 col-lg-2">
                    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="challanSearch">Student / Challan #</label>
                    <input class="form-control form-control-sm" type="search" id="challanSearch" name="challan_search" maxlength="100" value="<?= htmlspecialchars($challanFilters['search'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Search register">
                </div>
                <div class="col-12 col-sm-4 col-lg-1 d-flex gap-1">
                    <button class="btn btn-sm btn-primary flex-grow-1" type="submit" title="Apply filters"><i class="fas fa-filter"></i></button>
                    <a href="fee_reports.php?tab=challans" class="btn btn-sm btn-outline-secondary" id="challanRegisterResetBtn" title="Reset filters"><i class="fas fa-redo"></i></a>
                </div>
            </form>
        </div>

        <div class="row g-3 mb-4">
            <?php foreach ([
                ['Issued Challans', (int)$challanData['total_challans'], 'fa-file-invoice', 'primary'],
                ['Issued Value', $currencySymbol . ' ' . number_format((float)$challanData['issued_value'], 2), 'fa-coins', 'dark'],
                ['Paid', $currencySymbol . ' ' . number_format((float)$challanData['paid_value'], 2), 'fa-circle-check', 'success'],
                ['Outstanding', $currencySymbol . ' ' . number_format((float)$challanData['outstanding_value'], 2), 'fa-clock', 'danger'],
            ] as [$label, $value, $icon, $color]): ?>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="p-3 rounded-3 border bg-white h-100 fee-recon-stat-box">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <div><div class="text-uppercase text-muted font-size-11 fw-bold"><?= $label ?></div><div class="fw-bold text-<?= $color ?> font-size-20 mt-1"><?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?></div></div>
                            <i class="fas <?= $icon ?> text-<?= $color ?>"></i>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($challanData['is_truncated'])): ?>
            <div class="alert alert-warning py-2 font-size-13">Showing the newest 1,000 matching challans. Narrow the filters or export up to 10,000 matching records.</div>
        <?php endif; ?>

        <div class="table-responsive border rounded-3">
            <table class="table table-hover align-middle mb-0 fee-report-table" id="challanRegisterTable">
                <thead class="bg-light">
                    <tr>
                        <th>Challan / Consumer #</th><th>Student</th><th>Issued</th><th>Due</th><th>Fee Heads</th>
                        <th class="text-end">Total (<?= htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') ?>)</th>
                        <th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th><th class="text-center">Print</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$challanRows): ?>
                        <tr><td colspan="10" class="text-center text-muted py-5"><i class="fas fa-file-invoice fa-2x mb-2 d-block opacity-50"></i>No challans match these filters.</td></tr>
                    <?php else: foreach ($challanRows as $row):
                        $status = strtolower((string)$row['status']);
                        $badge = match ($status) { 'paid' => 'success', 'partial' => 'warning', 'overdue' => 'danger', default => 'secondary' };
                    ?>
                        <tr class="challan-register-row">
                            <td><div class="fw-bold text-dark font-monospace"><?= htmlspecialchars($row['challan_number'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['consumer_number'] ?: 'No consumer number', ENT_QUOTES, 'UTF-8') ?></small></td>
                            <td><div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['roll_no'] . ' | ' . ($row['class_name'] ?? '') . ' | ' . ($row['shift'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                            <td data-order="<?= htmlspecialchars($row['issue_date'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(date('M d, Y', strtotime($row['issue_date'])), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(date('M d, Y', strtotime($row['due_date'])), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><div class="fw-semibold text-dark"><?= htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['fee_heads'] ?: 'Legacy title fallback', ENT_QUOTES, 'UTF-8') ?></small></td>
                            <td class="text-end fw-semibold"><?= number_format((float)$row['total_amount'], 2) ?></td>
                            <td class="text-end text-success"><?= number_format((float)$row['paid_amount'], 2) ?></td>
                            <td class="text-end fw-bold text-danger"><?= number_format((float)$row['balance'], 2) ?></td>
                            <td><span class="badge bg-<?= $badge ?>-subtle text-<?= $badge ?> border border-<?= $badge ?>-subtle text-uppercase"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td class="text-center">
                                <?php if (!empty($row['token'])): ?>
                                    <a class="btn btn-sm btn-outline-secondary" href="print_challan.php?token=<?= urlencode($row['token']) ?>" target="_blank" rel="noopener" title="Print challan"><i class="fas fa-print"></i></a>
                                <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <div class="d-flex flex-wrap justify-content-between gap-2 mt-3 font-size-12 text-muted">
            <span><?= (int)$challanData['paid_count'] ?> paid / <?= (int)$challanData['open_count'] ?> open</span>
            <span>Discounts: <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$challanData['discount_value'], 2) ?></span>
        </div>
    </div>
</div>
