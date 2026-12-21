<?php
/**
 * ScholarAIMS - Operational Advances & Staff Loan Balances View Partial
 * Parity: FoxPro loan_bal.frx, loan_rep.frx, and staff operational advances
 *
 * Variables expected:
 * @var array $loan_balance_report Data from PayrollService::getLoanBalanceReport()
 * @var array $expense_advances Data from PayrollService::getExpenseAdvances()
 * @var array $staff_users
 * @var int $institution_id
 */

$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$accounts = $loan_balance_report['accounts'] ?? [];
$totPrincipal = $loan_balance_report['total_principal'] ?? 0.0;
$totRecovered = $loan_balance_report['total_recovered'] ?? 0.0;
$totBalance = $loan_balance_report['total_balance'] ?? 0.0;
$totInstallment = $loan_balance_report['total_installment'] ?? 0.0;

// Advances metrics
$totalAdvGiven = 0.0;
$totalAdvSettled = 0.0;
$totalAdvPending = 0.0;
foreach ($expense_advances as $ea) {
    $amt = (float)($ea['advance_amount'] ?? 0.0);
    $set = (float)($ea['expense_amount'] ?? 0.0) + (float)($ea['refund_amount'] ?? 0.0);
    $totalAdvGiven += $amt;
    $totalAdvSettled += $set;
    if (($ea['status'] ?? '') !== 'settled' && ($ea['status'] ?? '') !== 'cancelled') {
        $totalAdvPending += max(0.0, $amt - $set);
    }
}
?>

<div class="card payroll-card p-4 mb-4">
    <!-- Header & Action Toolbar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h5 class="fw-bold mb-1 text-dark d-flex align-items-center">
                <i class="fas fa-wallet me-2 text-warning"></i>Operational Advances &amp; Loan Balances Ledger
            </h5>
            <p class="text-muted small mb-0">Outstanding loan balances &amp; staff petty operational expense advances</p>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#newAdvanceModal">
                <i class="fas fa-plus me-1"></i>Issue Expense Advance
            </button>
            <?php if ($canExportPayroll): ?>
                <a href="payroll.php?action=export_loan_balance_csv" class="btn btn-sm btn-outline-success rounded-pill px-3 shadow-sm">
                    <i class="fas fa-file-csv me-1"></i>Export Loans CSV
                </a>
                <a href="print_loan_report.php" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3 shadow-sm">
                    <i class="fas fa-print me-1"></i>Print Loan Balances
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Metrics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Total Loan Principal</div>
                <div class="fs-4 fw-bold text-primary mb-1">
                    <?= $currency ?> <?= number_format($totPrincipal, 2) ?>
                </div>
                <div class="small text-muted"><i class="fas fa-hand-holding-dollar me-1 text-primary"></i> <?= count($accounts) ?> total loan accounts</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Loan Recoveries to Date</div>
                <div class="fs-4 fw-bold text-success mb-1">
                    <?= $currency ?> <?= number_format($totRecovered, 2) ?>
                </div>
                <div class="small text-muted"><i class="fas fa-arrow-down me-1 text-success"></i> Recovered via payroll &amp; cash</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Outstanding Loan Balance</div>
                <div class="fs-4 fw-bold text-danger mb-1">
                    <?= $currency ?> <?= number_format($totBalance, 2) ?>
                </div>
                <div class="small text-muted"><i class="fas fa-clock me-1 text-danger"></i> Monthly installments: <?= $currency ?> <?= number_format($totInstallment, 2) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Pending Expense Advances</div>
                <div class="fs-4 fw-bold text-warning mb-1">
                    <?= $currency ?> <?= number_format($totalAdvPending, 2) ?>
                </div>
                <div class="small text-muted"><i class="fas fa-hourglass-half me-1 text-warning"></i> Operational petty cash advances</div>
            </div>
        </div>
    </div>

    <!-- Sub-Tabs for Loans vs Operational Advances -->
    <ul class="nav nav-pills mb-4 gap-2" id="advancesSubTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active rounded-pill px-3" id="subtab-loans-btn" data-bs-toggle="pill" data-bs-target="#subtab-loans-pane" type="button">
                <i class="fas fa-hand-holding-dollar me-1"></i>Staff Loans Outstanding Register (loan_bal.frx)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link rounded-pill px-3" id="subtab-advances-btn" data-bs-toggle="pill" data-bs-target="#subtab-advances-pane" type="button">
                <i class="fas fa-wallet me-1"></i>Staff Operational Expense Advances Ledger
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- PANE 1: Staff Loans Outstanding Register -->
        <div class="tab-pane fade show active" id="subtab-loans-pane">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="py-3 px-3">REF #</th>
                            <th class="py-3 px-3">STAFF MEMBER</th>
                            <th class="py-3 px-3">DEPARTMENT</th>
                            <th class="py-3 px-3">ISSUED DATE</th>
                            <th class="py-3 px-3 text-end">PRINCIPAL</th>
                            <th class="py-3 px-3 text-end">MONTHLY INST.</th>
                            <th class="py-3 px-3 text-end">RECOVERED</th>
                            <th class="py-3 px-3 text-end">BALANCE</th>
                            <th class="py-3 px-3 text-center">STATUS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($accounts)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    <i class="fas fa-hand-holding-dollar fs-1 d-block mb-3 opacity-25"></i>
                                    No staff loan accounts found.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($accounts as $acc): ?>
                                <tr>
                                    <td class="px-3 fw-bold text-dark"><?= htmlspecialchars((string)($acc['reference_no'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="px-3">
                                        <div class="fw-bold"><?= htmlspecialchars((string)($acc['staff_name'] ?? 'Staff Member'), ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="small text-muted">Code: <?= htmlspecialchars((string)($acc['employee_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td class="px-3 text-muted"><?= htmlspecialchars((string)($acc['department_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="px-3"><?= htmlspecialchars(formatDisplayDate($acc['issued_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="px-3 text-end fw-bold"><?= $currency ?> <?= number_format($acc['principal_amount'], 2) ?></td>
                                    <td class="px-3 text-end text-primary fw-bold"><?= $currency ?> <?= number_format($acc['monthly_installment'], 2) ?></td>
                                    <td class="px-3 text-end text-success fw-bold"><?= $currency ?> <?= number_format($acc['recovered_amount'], 2) ?></td>
                                    <td class="px-3 text-end text-danger fw-bold"><?= $currency ?> <?= number_format($acc['balance_amount'], 2) ?></td>
                                    <td class="px-3 text-center">
                                        <span class="badge rounded-pill <?= $acc['status'] === 'active' ? 'bg-success' : ($acc['status'] === 'settled' ? 'bg-secondary' : 'bg-warning') ?> px-2 py-1">
                                            <?= ucfirst($acc['status']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- PANE 2: Operational Advances Ledger -->
        <div class="tab-pane fade" id="subtab-advances-pane">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="py-3 px-3">DATE</th>
                            <th class="py-3 px-3">STAFF MEMBER</th>
                            <th class="py-3 px-3">PURPOSE / EVENT</th>
                            <th class="py-3 px-3 text-end">AMOUNT</th>
                            <th class="py-3 px-3 text-end">SETTLED</th>
                            <th class="py-3 px-3 text-end">BALANCE</th>
                            <th class="py-3 px-3 text-center">STATUS</th>
                            <th class="py-3 px-3 text-end">ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($expense_advances)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="fas fa-wallet fs-1 d-block mb-3 opacity-25"></i>
                                    No operational advances recorded. Click "Issue Expense Advance" above to issue petty or event expense cash to staff.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($expense_advances as $ea):
                                $amount = (float)($ea['advance_amount'] ?? 0.0);
                                $settled = (float)($ea['expense_amount'] ?? 0.0) + (float)($ea['refund_amount'] ?? 0.0);
                                $bal = max(0.0, (float)($ea['balance_amount'] ?? ($amount - $settled)));
                                $status = (string)($ea['status'] ?? 'open');
                                $staffName = (string)($ea['staff_name'] ?? $ea['recipient_name'] ?? 'Staff Member');
                                $departmentName = (string)($ea['department_name'] ?? $ea['department'] ?? '');
                            ?>
                                <tr>
                                    <td class="px-3"><?= htmlspecialchars(formatDisplayDate($ea['advance_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="px-3">
                                        <div class="fw-bold"><?= htmlspecialchars($staffName, ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="small text-muted"><?= htmlspecialchars($departmentName, ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td class="px-3">
                                        <div><?= htmlspecialchars((string)($ea['purpose'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php if (!empty($ea['notes'])): ?>
                                            <div class="small text-muted"><?= htmlspecialchars((string)$ea['notes'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-3 text-end fw-bold"><?= $currency ?> <?= number_format($amount, 2) ?></td>
                                    <td class="px-3 text-end text-success fw-bold"><?= $currency ?> <?= number_format($settled, 2) ?></td>
                                    <td class="px-3 text-end text-danger fw-bold"><?= $currency ?> <?= number_format($bal, 2) ?></td>
                                    <td class="px-3 text-center">
                                        <span class="badge rounded-pill <?= $status === 'settled' ? 'bg-success' : ($status === 'adjusted' ? 'bg-info' : 'bg-warning') ?> px-2 py-1">
                                            <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $status)), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td class="px-3 text-end">
                                        <?php if ($status !== 'settled' && $status !== 'cancelled'): ?>
                                            <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 btn-settle-advance"
                                                    data-id="<?= (int)$ea['id'] ?>"
                                                    data-staff="<?= htmlspecialchars($staffName, ENT_QUOTES, 'UTF-8') ?>"
                                                    data-balance="<?= $bal ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#settleAdvanceModal">
                                                <i class="fas fa-check me-1"></i>Settle
                                            </button>
                                        <?php else: ?>
                                            <span class="small text-muted"><i class="fas fa-check-double text-success me-1"></i>Settled</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Issue New Expense Advance -->
<div class="modal fade" id="newAdvanceModal" tabindex="-1" aria-labelledby="newAdvanceModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content rounded-4 border-0 shadow" id="newAdvanceForm">
            <input type="hidden" name="action" value="save_expense_advance">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

            <div class="modal-header border-bottom pb-3">
                <h5 class="modal-title fw-bold" id="newAdvanceModalLabel">
                    <i class="fas fa-wallet me-2 text-warning"></i>Issue Staff Operational Advance
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body py-4">
                <div class="mb-3">
                    <label class="form-label fw-bold small">Staff Member <span class="text-danger">*</span></label>
                    <select name="staff_id" class="form-select rounded-3" required>
                        <option value="">Select staff member...</option>
                        <?php foreach ($staff_users as $su): ?>
                            <option value="<?= (int)$su['id'] ?>">
                                <?= htmlspecialchars($su['name']) ?> (<?= htmlspecialchars($su['designation'] ?: $su['role']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold small">Advance Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control rounded-3" name="advance_date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold small">Amount (PKR) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="1" class="form-control rounded-3" name="amount" placeholder="e.g. 5000" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small">Purpose / Official Reason <span class="text-danger">*</span></label>
                    <input type="text" class="form-control rounded-3" name="purpose" placeholder="e.g. Science Fair Supplies Purchase" required>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small">Notes / Documentation</label>
                    <textarea class="form-control rounded-3" name="notes" rows="2" placeholder="Requisition approval reference..."></textarea>
                </div>
            </div>

            <div class="modal-footer border-top pt-3">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning rounded-pill px-4 shadow-sm" id="btnSubmitNewAdvance">
                    <i class="fas fa-check me-1"></i>Issue Advance
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Settle Expense Advance -->
<div class="modal fade" id="settleAdvanceModal" tabindex="-1" aria-labelledby="settleAdvanceModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content rounded-4 border-0 shadow" id="settleAdvanceForm">
            <input type="hidden" name="action" value="settle_expense_advance">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
            <input type="hidden" name="advance_id" id="settleAdvId">

            <div class="modal-header border-bottom pb-3">
                <h5 class="modal-title fw-bold" id="settleAdvanceModalLabel">
                    <i class="fas fa-check-circle me-2 text-success"></i>Settle Operational Advance
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body py-4">
                <div class="alert alert-light border rounded-3 p-3 mb-3">
                    <div class="small text-muted">Staff Member: <strong class="text-dark" id="settleAdvStaffName"></strong></div>
                    <div class="small text-muted">Remaining Balance: <strong class="text-danger" id="settleAdvBalance"></strong></div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold small">Settlement Amount (PKR) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0.01" class="form-control rounded-3" name="settle_amount" id="settleAdvAmountInput" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold small">Settlement Mode <span class="text-danger">*</span></label>
                        <select name="settle_type" class="form-select rounded-3" required>
                            <option value="cash">Cash Return (Refund)</option>
                            <option value="expense_claim">Expense Bills / Receipts</option>
                            <option value="payroll_deduction">Payroll Salary Deduction</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small">Receipt / Expense Bill No</label>
                    <input type="text" class="form-control rounded-3" name="receipt_no" placeholder="e.g. BILL-9821 or CPV-001">
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small">Settlement Notes</label>
                    <textarea class="form-control rounded-3" name="notes" rows="2" placeholder="Verified receipts against event expenditure..."></textarea>
                </div>
            </div>

            <div class="modal-footer border-top pt-3">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success rounded-pill px-4 shadow-sm" id="btnSubmitSettleAdvance">
                    <i class="fas fa-check me-1"></i>Confirm Settlement
                </button>
            </div>
        </form>
    </div>
</div>
