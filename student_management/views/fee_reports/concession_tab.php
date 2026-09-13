<?php
if (empty($concession_report)) return;

$concessionData = $concession_report;
$concessionRows = $concessionData['rows'] ?? [];
$concessionFilters = $concessionData['filters'] ?? [];
$currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currencyCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';
$concessionExportQuery = http_build_query([
    'action'                   => 'export_concession_csv',
    'concession_technology_id' => $concessionFilters['technology_id'] ?? 0,
    'concession_shift'         => $concessionFilters['shift'] ?? 'all',
    'concession_academic_year' => $concessionFilters['academic_year'] ?? 'all',
    'concession_category'      => $concessionFilters['concession_category'] ?? 'all',
    'concession_status'        => $concessionFilters['status'] ?? 'all',
    'concession_search'        => $concessionFilters['search'] ?? '',
]);
?>

<div class="fee-report-section" id="concessionRegisterReport">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
        <div>
            <h5 class="mb-1 fw-bold text-dark">Concession / Freeship Register</h5>
            <p class="mb-0 text-muted font-size-13">Student fee concessions, freeship policy tiers, and legacy discount audit</p>
        </div>
        <a id="exportConcessionRegisterBtn" class="btn btn-outline-success" href="fee_reports.php?<?= htmlspecialchars($concessionExportQuery, ENT_QUOTES, 'UTF-8') ?>">
            <i class="fas fa-file-csv me-2"></i>Export CSV
        </a>
    </div>

    <div class="alert alert-info py-2 font-size-13 mb-3">
        <strong>Date Basis:</strong> Invoice Billing Date (<code>i.created_at</code>). Stored itemized discount allocations (<code>fee_invoice_items.discount_amount</code>) are 100% authoritative and prevent double-counting. Non-itemized invoices use invoice-header discounts flagged as <code>Approximate (Legacy Fallback)</code>. Concession tiers are evaluated dynamically against active institution policies and standard verified brackets.
    </div>

    <!-- Filter Form -->
    <form id="concessionFilterForm" method="get" action="fee_reports.php" class="border-top border-bottom py-3 mb-3">
        <input type="hidden" name="tab" value="concessions">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="concessionCategory">Category / Tier</label>
                <select class="form-select" id="concessionCategory" name="concession_category">
                    <?php foreach ($concessionData['available_categories'] as $cat): ?>
                        <option value="<?= htmlspecialchars($cat['key'], ENT_QUOTES, 'UTF-8') ?>" <?= ($concessionFilters['concession_category'] ?? 'all') === $cat['key'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cat['label'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="concessionTechnology">Program / Technology</label>
                <select class="form-select" id="concessionTechnology" name="concession_technology_id">
                    <option value="0">All Programs</option>
                    <?php foreach (($concessionData['available_technologies'] ?? []) as $tech): ?>
                        <option value="<?= (int)$tech['id'] ?>" <?= (int)($concessionFilters['technology_id'] ?? 0) === (int)$tech['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="concessionAcademicYear">Academic Year</label>
                <select class="form-select" id="concessionAcademicYear" name="concession_academic_year">
                    <option value="all" <?= ($concessionFilters['academic_year'] ?? 'all') === 'all' ? 'selected' : '' ?>>All Years</option>
                    <option value="1" <?= ($concessionFilters['academic_year'] ?? '') === '1' ? 'selected' : '' ?>>1st Year</option>
                    <option value="2" <?= ($concessionFilters['academic_year'] ?? '') === '2' ? 'selected' : '' ?>>2nd Year</option>
                    <option value="3" <?= ($concessionFilters['academic_year'] ?? '') === '3' ? 'selected' : '' ?>>3rd Year</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="concessionShift">Shift</label>
                <select class="form-select" id="concessionShift" name="concession_shift">
                    <?php foreach (['all' => 'All Shifts', 'Morning' => 'Morning', 'Evening' => 'Evening', 'Weekend' => 'Weekend'] as $shiftVal => $shiftLabel): ?>
                        <option value="<?= $shiftVal ?>" <?= ($concessionFilters['shift'] ?? 'all') === $shiftVal ? 'selected' : '' ?>>
                            <?= $shiftLabel ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label font-size-12 fw-semibold" for="concessionStatus">Invoice Status</label>
                <select class="form-select" id="concessionStatus" name="concession_status">
                    <?php foreach (['all' => 'All Statuses', 'paid' => 'Paid', 'partial' => 'Partial', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue'] as $statusVal => $statusLabel): ?>
                        <option value="<?= $statusVal ?>" <?= ($concessionFilters['status'] ?? 'all') === $statusVal ? 'selected' : '' ?>>
                            <?= $statusLabel ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label font-size-12 fw-semibold" for="concessionSearch">Search</label>
                <input class="form-control" id="concessionSearch" name="concession_search" maxlength="100" placeholder="Student name, roll no, consumer #, reason..." value="<?= htmlspecialchars($concessionFilters['search'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="col-6 col-md-2 d-grid">
                <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-2"></i>Apply</button>
            </div>
            <div class="col-6 col-md-2 d-grid">
                <a id="concessionResetBtn" class="btn btn-outline-secondary" href="fee_reports.php?tab=concessions"><i class="fas fa-rotate-left me-2"></i>Reset</a>
            </div>
        </div>
    </form>

    <!-- KPI Stat Cards -->
    <div class="row g-3 mb-3">
        <?php foreach ([
            ['Students on Concession', (int)$concessionData['total_students'], 'users', 'primary'],
            ['Gross Billed', $currencySymbol . ' ' . number_format((float)$concessionData['total_gross'], 2), 'file-invoice-dollar', 'dark'],
            ['Concessions Granted', $currencySymbol . ' ' . number_format((float)$concessionData['total_discount'], 2), 'hand-holding-usd', 'warning'],
            ['Net Payable', $currencySymbol . ' ' . number_format((float)$concessionData['total_net_payable'], 2), 'receipt', 'info'],
            ['Total Collected', $currencySymbol . ' ' . number_format((float)$concessionData['total_paid'], 2), 'circle-check', 'success'],
            ['Outstanding Balance', $currencySymbol . ' ' . number_format((float)$concessionData['total_balance'], 2), 'clock', 'danger'],
        ] as [$label, $value, $icon, $color]): ?>
            <div class="col-6 col-md-4 col-xl-2">
                <div class="p-3 border bg-white h-100 fee-recon-stat-box rounded shadow-sm">
                    <div class="d-flex justify-content-between gap-2">
                        <span class="text-uppercase text-muted font-size-11 fw-bold"><?= $label ?></span>
                        <i class="fas fa-<?= $icon ?> text-<?= $color ?>"></i>
                    </div>
                    <h4 class="mt-2 mb-0 fw-bold text-<?= $color ?> font-size-18"><?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?></h4>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Tier & Year Distribution Pills -->
    <div class="card border mb-3">
        <div class="card-body py-2 px-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="font-size-12 fw-bold text-muted text-uppercase me-1"><i class="fas fa-tags me-1"></i>Tier Breakdown:</span>
                    <?php foreach ($concessionData['tier_breakdown'] as $tier): ?>
                        <?php if ($tier['count'] > 0): ?>
                            <span class="badge bg-<?= $tier['badge'] ?>-subtle text-dark border px-2 py-1 font-size-12">
                                <?= htmlspecialchars($tier['label'], ENT_QUOTES, 'UTF-8') ?>:
                                <strong><?= $tier['count'] ?></strong> (<?= $currencySymbol ?> <?= number_format($tier['discount'], 2) ?>)
                            </span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="font-size-12 fw-bold text-muted text-uppercase me-1"><i class="fas fa-graduation-cap me-1"></i>By Year:</span>
                    <?php foreach ($concessionData['year_breakdown'] as $yb): ?>
                        <?php if ($yb['count'] > 0): ?>
                            <span class="badge bg-light text-dark border px-2 py-1 font-size-12">
                                <?= htmlspecialchars($yb['label'], ENT_QUOTES, 'UTF-8') ?>:
                                <strong><?= $yb['count'] ?></strong>
                            </span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Concession Register Data Table -->
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="concessionRegisterTable">
            <thead class="table-light">
                <tr>
                    <th style="width: 50px;">S.No.</th>
                    <th>Student / Roll No</th>
                    <th>Program &amp; Shift</th>
                    <th>Year</th>
                    <th>Concession Tier / Reason</th>
                    <th>Allocation Authority</th>
                    <th class="text-end">Gross Billed</th>
                    <th class="text-end">Discount Granted</th>
                    <th class="text-end">Net Payable</th>
                    <th class="text-end">Paid Amount</th>
                    <th class="text-end">Balance</th>
                    <th>Challan / Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$concessionRows): ?>
                <tr>
                    <td colspan="12" class="text-center text-muted py-5">
                        <i class="fas fa-hand-holding-usd d-block fs-3 mb-2"></i>
                        No concession or freeship records found matching the specified filters.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($concessionRows as $idx => $row):
                    $status = $row['status'];
                    $statusBadgeColor = match ($status) {
                        'paid'    => 'success',
                        'partial' => 'warning',
                        'overdue' => 'danger',
                        default   => 'secondary'
                    };
                ?>
                    <tr class="concession-register-row">
                        <td class="text-muted font-size-12"><?= $idx + 1 ?></td>
                        <td>
                            <div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                            <small class="text-muted">
                                Roll: <?= htmlspecialchars($row['student_roll_no'] ?: 'N/A', ENT_QUOTES, 'UTF-8') ?>
                                <?php if (!empty($row['father_name'])): ?>
                                    | S/O <?= htmlspecialchars($row['father_name'], ENT_QUOTES, 'UTF-8') ?>
                                <?php endif; ?>
                            </small>
                        </td>
                        <td>
                            <div><?= htmlspecialchars($row['program_name'], ENT_QUOTES, 'UTF-8') ?></div>
                            <small class="text-muted">
                                <?= htmlspecialchars(($row['class_name'] ?? '') . ' | ' . ($row['shift'] ?? 'Morning'), ENT_QUOTES, 'UTF-8') ?>
                            </small>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border">
                                <?= htmlspecialchars($row['academic_year_label'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </td>
                        <td>
                            <div>
                                <span class="badge bg-<?= $row['tier_badge'] ?>-subtle text-dark border font-size-11">
                                    <?= htmlspecialchars($row['tier_label'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </div>
                            <?php if (!empty($row['discount_reason'])): ?>
                                <small class="text-muted font-italic"><?= htmlspecialchars($row['discount_reason'], ENT_QUOTES, 'UTF-8') ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge bg-<?= $row['authority_badge'] ?>-subtle text-<?= $row['authority_badge'] ?> border font-size-11">
                                <i class="fas fa-<?= $row['authority'] === 'stored_item' ? 'check-circle' : 'exclamation-circle' ?> me-1"></i>
                                <?= htmlspecialchars($row['authority_label'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <?php if (!empty($row['fee_heads_list'])): ?>
                                <div class="font-size-11 text-muted text-truncate" style="max-width: 200px;" title="<?= htmlspecialchars($row['fee_heads_list'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($row['fee_heads_list'], ENT_QUOTES, 'UTF-8') ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end fw-semibold">
                            <?= number_format((float)$row['gross_amount'], 2) ?>
                        </td>
                        <td class="text-end text-warning fw-semibold">
                            <?= number_format((float)$row['discount_amount'], 2) ?>
                            <?php if ($row['discount_ratio'] > 0): ?>
                                <small class="d-block font-size-11 text-muted">(<?= round($row['discount_ratio'] * 100, 1) ?>%)</small>
                            <?php endif; ?>
                        </td>
                        <td class="text-end fw-semibold text-dark">
                            <?= number_format((float)$row['net_payable'], 2) ?>
                        </td>
                        <td class="text-end text-success">
                            <?= number_format((float)$row['paid_amount'], 2) ?>
                        </td>
                        <td class="text-end fw-bold <?= (float)$row['balance'] > 0 ? 'text-danger' : 'text-success' ?>">
                            <?= number_format((float)$row['balance'], 2) ?>
                        </td>
                        <td>
                            <div class="fw-semibold font-size-12"><?= htmlspecialchars($row['consumer_number'] ?: ('#' . $row['invoice_id']), ENT_QUOTES, 'UTF-8') ?></div>
                            <span class="badge bg-<?= $statusBadgeColor ?>-subtle text-<?= $statusBadgeColor ?> border text-uppercase font-size-10">
                                <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if (!empty($concessionData['rows_truncated'])): ?>
        <div class="alert alert-info border py-2 px-3 font-size-12" role="status">
            Showing the first <?= number_format(count($rows)) ?> matching invoices. Summary totals cover <?= number_format((int)$concessionData['total_invoices']) ?> matches.
        </div>
    <?php endif; ?>

    <!-- Historical FoxPro Retained Credits Reference (if any exist) -->
    <?php if (!empty($concessionData['historical_concessions'])): ?>
        <div class="card border-warning border mt-4" id="foxproHistoricalConcessions">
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
                                <th>Student</th>
                                <th>Roll No</th>
                                <th>Class &amp; Shift</th>
                                <th>Year</th>
                                <th class="text-end">Annual Ceiling</th>
                                <th class="text-end">Recorded Total</th>
                                <th class="text-end">Retained Credit (Waiver)</th>
                                <th class="text-end">Formula Balance</th>
                                <th>Source DBF</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($concessionData['historical_concessions'] as $h): ?>
                                <tr>
                                    <td class="fw-semibold"><?= htmlspecialchars($h['student_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($h['student_roll_no'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars(($h['class_name'] ?? '') . ' | ' . ($h['shift'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= (int)$h['academic_year_no'] ?></td>
                                    <td class="text-end"><?= number_format((float)$h['annual_ceiling'], 2) ?></td>
                                    <td class="text-end"><?= number_format((float)$h['recorded_total'], 2) ?></td>
                                    <td class="text-end text-success fw-bold"><?= number_format((float)$h['retained_credit'], 2) ?></td>
                                    <td class="text-end fw-bold"><?= number_format((float)$h['formula_balance'], 2) ?></td>
                                    <td><code class="font-size-11"><?= htmlspecialchars($h['source_file'] ?? 'fee.dbf', ENT_QUOTES, 'UTF-8') ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Summary Footer Details -->
    <div class="d-flex flex-wrap justify-content-between gap-2 mt-3 font-size-12 text-muted">
        <span>
            <strong><?= (int)$concessionData['total_students'] ?></strong> unique student(s) on concession |
            <strong><?= count($concessionRows) ?></strong> active invoice discount(s)
        </span>
        <span>
            Total Granted: <strong><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$concessionData['total_discount'], 2) ?></strong> |
            Currency: <strong><?= htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') ?></strong>
        </span>
    </div>
</div>
