<?php
/**
 * ScholarAIMS - Historical Salary DBF Archive View Partial
 * Parity: FoxPro salary.dbf, salary2.dbf, salary3.dbf, salary99.dbf
 *
 * Variables expected:
 * @var array $historical_summary Data from PayrollService::getHistoricalPayrollSummary()
 * @var int $institution_id
 */

$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$totalRecs = (int)($historical_summary['total_records'] ?? 0);
$yearsCount = (int)($historical_summary['years_count'] ?? 0);
$staffCount = (int)($historical_summary['unique_staff_count'] ?? 0);
$totGross = (float)($historical_summary['total_gross'] ?? 0.0);
$totNet = (float)($historical_summary['total_net'] ?? 0.0);
$earliestYear = $historical_summary['earliest_year'] ?? 'N/A';
$latestYear = $historical_summary['latest_year'] ?? 'N/A';
?>

<div class="card payroll-card p-4 mb-4">
    <!-- Header & Action Toolbar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h5 class="fw-bold mb-1 text-dark d-flex align-items-center">
                <i class="fas fa-box-archive me-2 text-secondary"></i>Historical Legacy Salary Archive (FoxPro DBF Parity)
            </h5>
            <p class="text-muted small mb-0">Read-only historical payroll archive queried seamlessly alongside live cycles</p>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge bg-light text-dark border px-3 py-2 rounded-pill">
                <i class="fas fa-database me-1 text-primary"></i>Archive Storage: <code>legacy_payroll_archive</code>
            </span>
        </div>
    </div>

    <!-- Summary Metrics -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Archived Records</div>
                <div class="fs-4 fw-bold text-primary mb-1">
                    <?= number_format($totalRecs) ?>
                </div>
                <div class="small text-muted"><i class="fas fa-receipt me-1 text-primary"></i> Historical monthly pay stubs</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Years Span</div>
                <div class="fs-4 fw-bold text-dark mb-1">
                    <?= $earliestYear ?> &ndash; <?= $latestYear ?>
                </div>
                <div class="small text-muted"><i class="fas fa-calendar-alt me-1 text-info"></i> <?= $yearsCount ?> distinct payroll years</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Staff Covered</div>
                <div class="fs-4 fw-bold text-success mb-1">
                    <?= number_format($staffCount) ?>
                </div>
                <div class="small text-muted"><i class="fas fa-users me-1 text-success"></i> Unique staff codes archived</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Total Archived Disbursed</div>
                <div class="fs-4 fw-bold text-warning mb-1">
                    <?= $currency ?> <?= number_format($totNet, 2) ?>
                </div>
                <div class="small text-muted"><i class="fas fa-coins me-1 text-warning"></i> Gross: <?= $currency ?> <?= number_format($totGross, 2) ?></div>
            </div>
        </div>
    </div>

    <!-- Search & Filter Form -->
    <form class="row g-3 mb-4 p-3 bg-light rounded-4 border" id="historicalSearchForm">
        <input type="hidden" name="action" value="search_historical_payroll">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
        <input type="hidden" name="page" id="histPageInput" value="1">

        <div class="col-md-2">
            <label class="form-label fw-bold small">Year</label>
            <input type="number" class="form-control form-control-sm rounded-3" name="year" placeholder="e.g. 2024">
        </div>
        <div class="col-md-2">
            <label class="form-label fw-bold small">Month</label>
            <input type="text" class="form-control form-control-sm rounded-3" name="month" placeholder="e.g. January">
        </div>
        <div class="col-md-2">
            <label class="form-label fw-bold small">Employee Code</label>
            <input type="text" class="form-control form-control-sm rounded-3" name="employee_code" placeholder="e.g. EMP-01">
        </div>
        <div class="col-md-3">
            <label class="form-label fw-bold small">Staff Name</label>
            <input type="text" class="form-control form-control-sm rounded-3" name="staff_name" placeholder="Search staff name...">
        </div>
        <div class="col-md-2">
            <label class="form-label fw-bold small">Department</label>
            <input type="text" class="form-control form-control-sm rounded-3" name="department" placeholder="e.g. Science">
        </div>
        <div class="col-md-1 d-flex align-items-end">
            <button type="submit" class="btn btn-sm btn-primary rounded-pill w-100 shadow-sm" id="btnSearchHistorical">
                <i class="fas fa-search"></i>
            </button>
        </div>
    </form>

    <!-- Results Table -->
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="historicalResultsTable">
            <thead class="bg-light">
                <tr>
                    <th class="py-3 px-3">PERIOD</th>
                    <th class="py-3 px-3">EMPLOYEE</th>
                    <th class="py-3 px-3">DESIGNATION &amp; DEPT</th>
                    <th class="py-3 px-3 text-end">BASIC</th>
                    <th class="py-3 px-3 text-end">GROSS</th>
                    <th class="py-3 px-3 text-end">EOBI</th>
                    <th class="py-3 px-3 text-end">TAX</th>
                    <th class="py-3 px-3 text-end">DEDUCTIONS</th>
                    <th class="py-3 px-3 text-end">NET SALARY</th>
                    <th class="py-3 px-3 text-center">SOURCE FILE</th>
                </tr>
            </thead>
            <tbody id="historicalTableBody">
                <?php if ($totalRecs === 0): ?>
                    <tr>
                        <td colspan="10" class="text-center py-5 text-muted">
                            <i class="fas fa-box-open fs-1 d-block mb-3 opacity-25"></i>
                            No historical records in archive. Use CLI import script <code>tools/import_legacy_salary_dbf.php</code> to stream FoxPro DBF data into this tenant.
                        </td>
                    </tr>
                <?php else: ?>
                    <tr>
                        <td colspan="10" class="text-center py-4 text-muted">
                            <i class="fas fa-search me-1"></i>Use filters above or click "Search" to view archived monthly records.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination Controls -->
    <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top" id="histPaginationControls" style="display: none !important;">
        <span class="small text-muted" id="histPaginationInfo">Showing 0 of 0 records</span>
        <div class="btn-group btn-group-sm" id="histPaginationButtons"></div>
    </div>
</div>
