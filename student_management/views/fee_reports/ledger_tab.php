<?php
/**
 * ScholarAIMS - General Ledger & Daybook Analytics Tab Partial
 * FoxPro Finance Reports Phase 5
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$ledger = $ledger_analytics ?? [];
$trialBalance = $ledger['trial_balance'] ?? [
    'accounts'             => [],
    'total_debit'          => 0.0,
    'total_credit'         => 0.0,
    'difference'           => 0.0,
    'is_balanced'          => true,
    'total_closing_debit'  => 0.0,
    'total_closing_credit' => 0.0,
    'total_accounts'       => 0,
];

$cashBook = $ledger['cash_book'] ?? [
    'opening_balance'   => 0.0,
    'total_receipts'    => 0.0,
    'total_payments'    => 0.0,
    'closing_balance'   => 0.0,
    'transaction_count' => 0,
    'entries'           => [],
];

$bankBook = $ledger['bank_book'] ?? [
    'opening_balance'   => 0.0,
    'total_receipts'    => 0.0,
    'total_payments'    => 0.0,
    'closing_balance'   => 0.0,
    'transaction_count' => 0,
    'entries'           => [],
];

$voucherSummary = $ledger['voucher_summary'] ?? [
    'total_vouchers' => 0,
    'total_debit'    => 0.0,
    'total_credit'   => 0.0,
    'types'          => [],
];

$feeRecon = $ledger['fee_reconciliation'] ?? [
    'total_payments_count'  => 0,
    'total_payments_amount' => 0.0,
    'total_vouchers_amount' => 0.0,
    'reconciled_count'      => 0,
    'reconciled_amount'     => 0.0,
    'missing_count'         => 0,
    'missing_amount'        => 0.0,
    'duplicate_count'       => 0,
    'mismatch_count'        => 0,
    'reconciliation_rate'   => 100.0,
    'rows'                  => [],
];

$aging = $ledger['receivable_aging'] ?? [
    'total_receivables' => 0.0,
    'total_invoices'    => 0,
    'buckets'           => [],
    'invoices'          => [],
];
// -------------------------------------------------------------
// 1. Filter Panel (Standard 2-Row Filter Card Shell)
// -------------------------------------------------------------
$filter_form_id = 'studentLedgerFilterForm';
$filter_form_action = 'fee_reports.php';
$filter_form_method = 'GET';
$filter_hidden_fields = [
    'report' => 'student-ledger',
    'tab'    => 'ledger',
];
$filter_reset_url = 'fee_reports.php?report=student-ledger';
$filter_reset_id = 'studentLedgerResetBtn';
$filter_reset_title = 'Reset Filters';
$filter_submit_title = 'Apply Filters';
$filter_submit_text = 'Filter';
$filter_submit_id = 'ledgerFilterSubmitBtn';

// Search bar configuration for Row 2
$search_name = 'ledger_search';
$search_value = $_GET['ledger_search'] ?? $_GET['search'] ?? '';
$search_placeholder = 'Search ledger accounts, voucher references, or ledger entries...';
$search_id = 'ledgerFilterSearch';

ob_start();
?>
<div class="col-12 col-sm-6 col-md-3 col-lg-3">
    <label for="ledgerFilterStartDate" class="report-filter-label">From Date</label>
    <input type="date" class="form-control report-form-control" id="ledgerFilterStartDate" name="start_date" value="<?= htmlspecialchars($start_date ?? date('Y-m-01'), ENT_QUOTES, 'UTF-8') ?>">
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-3">
    <label for="ledgerFilterEndDate" class="report-filter-label">To Date</label>
    <input type="date" class="form-control report-form-control" id="ledgerFilterEndDate" name="end_date" value="<?= htmlspecialchars($end_date ?? date('Y-m-t'), ENT_QUOTES, 'UTF-8') ?>">
</div>

<div class="col-12 col-sm-6 col-md-6 col-lg-6">
    <label for="ledgerFilterSession" class="report-filter-label">Academic Session</label>
    <select class="form-select report-form-control" id="ledgerFilterSession" name="session_id">
        <?php include __DIR__ . '/components/session_options.php'; ?>
    </select>
</div>
<?php
$filter_fields_html = ob_get_clean();

include __DIR__ . '/components/report_filter_shell.php';
?>

<div class="card border-0 shadow-sm rounded-3 fee-report-main-card">
    <div class="card-body p-4">
        <!-- Tab Section Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-3">
            <div>
                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center">
                    <i class="fas fa-book-open text-success me-2"></i>General Ledger &amp; Daybook Analytics
                </h5>
                <p class="text-muted font-size-13 mb-0">
                    Audit bridge linking student fee payments to double-entry accounting vouchers, plus fee receivable aging.
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if (!empty($trialBalance['is_balanced'])): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill font-size-12">
                        <i class="fas fa-check-double me-1"></i> Double-Entry Reconciled
                    </span>
                <?php else: ?>
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 rounded-pill font-size-12">
                        <i class="fas fa-exclamation-triangle me-1"></i> Trial Balance Variance (PKR <?= number_format(abs($trialBalance['difference']), 2) ?>)
                    </span>
                <?php endif; ?>

                <div class="dropdown">
                    <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 py-1.5 fw-bold dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-file-export me-1"></i> Export Ledger
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-3">
                        <li><h6 class="dropdown-header text-uppercase font-size-11 fw-bold text-muted">Trial Balance</h6></li>
                        <li>
                            <button type="button" class="dropdown-item py-1.5 font-size-13" data-ledger-export="trial_balance" data-doc-type="pdf">
                                <i class="fas fa-file-pdf me-2 text-danger"></i>Trial Balance (PDF)
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item py-1.5 font-size-13" data-ledger-export="trial_balance" data-doc-type="csv">
                                <i class="fas fa-file-csv me-2 text-success"></i>Trial Balance (CSV)
                            </button>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li><h6 class="dropdown-header text-uppercase font-size-11 fw-bold text-muted">Cash & Bank Books</h6></li>
                        <li>
                            <button type="button" class="dropdown-item py-1.5 font-size-13" data-ledger-export="cash_book" data-doc-type="csv">
                                <i class="fas fa-money-bill-wave me-2 text-success"></i>Cash Book (CSV)
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item py-1.5 font-size-13" data-ledger-export="bank_book" data-doc-type="csv">
                                <i class="fas fa-university me-2 text-info"></i>Bank Book (CSV)
                            </button>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li><h6 class="dropdown-header text-uppercase font-size-11 fw-bold text-muted">Analytics & Aging</h6></li>
                        <li>
                            <button type="button" class="dropdown-item py-1.5 font-size-13" data-ledger-export="fee_reconciliation" data-doc-type="csv">
                                <i class="fas fa-balance-scale me-2 text-warning"></i>Fee Reconciliation (CSV)
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item py-1.5 font-size-13" data-ledger-export="receivable_aging" data-doc-type="csv">
                                <i class="fas fa-history me-2 text-danger"></i>Receivable Aging (CSV)
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </div>



        <!-- Accounting Domain Separation Notice -->
        <div class="alert alert-light border border-secondary-subtle rounded-3 p-3 mb-4 shadow-sm">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; min-width: 44px;">
                        <i class="fas fa-scale-balanced fa-lg"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark font-size-14">
                            Accounting Domain Separation Notice
                        </div>
                        <div class="text-muted font-size-12">
                            Student fee reporting does not serve as the authoritative double-entry General Ledger. Authoritative accounting vouchers (CRV, BRV, CPV, BPV, JV), Chart of Accounts, Cash Book, and Bank Book reside in the <strong>Accounting Daybook</strong> module.
                        </div>
                    </div>
                </div>
                <div>
                    <a href="daybook.php?tab=reports" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold">
                        <i class="fas fa-arrow-up-right-from-square me-1"></i> Open Accounting Daybook &amp; Financial Reports
                    </a>
                </div>
            </div>
        </div>

        <!-- Ledger Subtabs Navigation -->
        <div class="ledger-subtabs-wrap mb-4">
            <ul class="nav nav-pills gap-2 flex-wrap" id="ledgerSubTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active ledger-subtab-btn rounded-pill px-3 py-2 font-size-13 fw-semibold" id="subtab-fee-recon-btn" data-bs-toggle="pill" data-bs-target="#subtab-fee-recon" type="button" role="tab" aria-selected="true">
                        <i class="fas fa-link me-1.5 text-warning"></i>Fee-to-Voucher Audit
                        <?php if ($feeRecon['missing_count'] > 0 || $feeRecon['mismatch_count'] > 0): ?>
                            <span class="badge bg-danger rounded-pill ms-1"><?= $feeRecon['missing_count'] + $feeRecon['mismatch_count'] ?></span>
                        <?php endif; ?>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link ledger-subtab-btn rounded-pill px-3 py-2 font-size-13 fw-semibold" id="subtab-aging-btn" data-bs-toggle="pill" data-bs-target="#subtab-aging" type="button" role="tab" aria-selected="false">
                        <i class="fas fa-clock-rotate-left me-1.5 text-danger"></i>Receivable Aging
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link ledger-subtab-btn rounded-pill px-3 py-2 font-size-13 fw-semibold" id="subtab-trial-balance-btn" data-bs-toggle="pill" data-bs-target="#subtab-trial-balance" type="button" role="tab" aria-selected="false">
                        <i class="fas fa-scale-balanced me-1.5 text-primary"></i>Trial Balance <span class="badge bg-light text-muted border ms-1 font-size-10">Mirror</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link ledger-subtab-btn rounded-pill px-3 py-2 font-size-13 fw-semibold" id="subtab-cash-book-btn" data-bs-toggle="pill" data-bs-target="#subtab-cash-book" type="button" role="tab" aria-selected="false">
                        <i class="fas fa-wallet me-1.5 text-success"></i>Cash Book <span class="badge bg-light text-muted border ms-1 font-size-10">Mirror</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link ledger-subtab-btn rounded-pill px-3 py-2 font-size-13 fw-semibold" id="subtab-bank-book-btn" data-bs-toggle="pill" data-bs-target="#subtab-bank-book" type="button" role="tab" aria-selected="false">
                        <i class="fas fa-landmark me-1.5 text-info"></i>Bank Book <span class="badge bg-light text-muted border ms-1 font-size-10">Mirror</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link ledger-subtab-btn rounded-pill px-3 py-2 font-size-13 fw-semibold" id="subtab-voucher-summary-btn" data-bs-toggle="pill" data-bs-target="#subtab-voucher-summary" type="button" role="tab" aria-selected="false">
                        <i class="fas fa-receipt me-1.5 text-secondary"></i>Voucher Breakdown <span class="badge bg-light text-muted border ms-1 font-size-10">Mirror</span>
                    </button>
                </li>
            </ul>
        </div>

        <!-- Ledger Subtab Panes -->
        <div class="tab-content" id="ledgerSubTabContent">

            <!-- 1. TRIAL BALANCE SUBTAB -->
            <div class="tab-pane fade" id="subtab-trial-balance" role="tabpanel" aria-labelledby="subtab-trial-balance-btn">
                <div class="alert <?= $trialBalance['is_balanced'] ? 'alert-success border-success-subtle bg-success-subtle' : 'alert-danger border-danger-subtle bg-danger-subtle' ?> d-flex align-items-center justify-content-between p-3 rounded-2 mb-3">
                    <div class="d-flex align-items-center">
                        <i class="fas <?= $trialBalance['is_balanced'] ? 'fa-check-circle text-success' : 'fa-triangle-exclamation text-danger' ?> fa-lg me-3"></i>
                        <div>
                            <span class="fw-bold <?= $trialBalance['is_balanced'] ? 'text-success-emphasis' : 'text-danger-emphasis' ?>">
                                <?= $trialBalance['is_balanced'] ? 'Double-Entry Integrity Confirmed' : 'Trial Balance Out of Balance' ?>
                            </span>
                            <div class="font-size-12 <?= $trialBalance['is_balanced'] ? 'text-success' : 'text-danger' ?>">
                                <?= $trialBalance['is_balanced'] 
                                    ? 'All posted vouchers are balanced. Total Debits strictly equal Total Credits.' 
                                    : 'A variance of PKR ' . number_format(abs($trialBalance['difference']), 2) . ' exists between debits and credits.' ?>
                            </div>
                        </div>
                    </div>
                    <div class="text-end">
                        <span class="font-size-12 text-muted me-2">Debit: <strong class="text-dark">PKR <?= number_format($trialBalance['total_debit'], 2) ?></strong></span>
                        <span class="font-size-12 text-muted">Credit: <strong class="text-dark">PKR <?= number_format($trialBalance['total_credit'], 2) ?></strong></span>
                    </div>
                </div>

                <div class="table-responsive rounded-2 border">
                    <table class="table table-hover align-middle mb-0 font-size-13 fee-report-table" id="trialBalanceTable">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Account Code</th>
                                <th>Account Name</th>
                                <th>Type</th>
                                <th class="text-end">Opening</th>
                                <th class="text-end text-primary">Period Debit</th>
                                <th class="text-end text-info">Period Credit</th>
                                <th class="text-end pe-3">Closing Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($trialBalance['accounts'])): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        <i class="fas fa-inbox fa-2x mb-2 d-block text-muted opacity-50"></i>
                                        No account activity found for the selected period.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($trialBalance['accounts'] as $acc): ?>
                                    <tr>
                                        <td class="ps-3 fw-bold text-dark"><?= htmlspecialchars($acc['account_code']) ?></td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($acc['account_name']) ?></div>
                                            <span class="font-size-11 text-muted">Normal: <?= ucfirst($acc['normal_balance']) ?></span>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-secondary border font-size-11 text-uppercase">
                                                <?= htmlspecialchars($acc['account_type']) ?>
                                            </span>
                                        </td>
                                        <td class="text-end text-muted">
                                            <?= number_format($acc['starting_balance'], 2) ?>
                                        </td>
                                        <td class="text-end fw-semibold text-primary">
                                            <?= $acc['debit'] > 0 ? number_format($acc['debit'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end fw-semibold text-info">
                                            <?= $acc['credit'] > 0 ? number_format($acc['credit'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end pe-3 fw-bold <?= $acc['closing_balance'] < 0 ? 'text-danger' : 'text-dark' ?>">
                                            <?= number_format($acc['closing_balance'], 2) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="4" class="ps-3 text-end text-uppercase font-size-12">Grand Totals:</td>
                                <td class="text-end text-primary">PKR <?= number_format($trialBalance['total_debit'], 2) ?></td>
                                <td class="text-end text-info">PKR <?= number_format($trialBalance['total_credit'], 2) ?></td>
                                <td class="text-end pe-3 <?= $trialBalance['is_balanced'] ? 'text-success' : 'text-danger' ?>">
                                    <?= $trialBalance['is_balanced'] ? 'Balanced' : 'Var: ' . number_format($trialBalance['difference'], 2) ?>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- 2. CASH BOOK SUBTAB -->
            <div class="tab-pane fade" id="subtab-cash-book" role="tabpanel" aria-labelledby="subtab-cash-book-btn">
                <div class="row g-3 mb-4">
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-muted font-size-12 fw-semibold">Opening Balance</span>
                            <h5 class="fw-bold text-dark mt-1 mb-0">PKR <?= number_format($cashBook['opening_balance'], 2) ?></h5>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-success font-size-12 fw-semibold">Cash Receipts (Dr)</span>
                            <h5 class="fw-bold text-success mt-1 mb-0">+ PKR <?= number_format($cashBook['total_receipts'], 2) ?></h5>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-danger font-size-12 fw-semibold">Cash Payments (Cr)</span>
                            <h5 class="fw-bold text-danger mt-1 mb-0">- PKR <?= number_format($cashBook['total_payments'], 2) ?></h5>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border border-primary-subtle bg-primary-subtle rounded-2 p-3">
                            <span class="text-primary font-size-12 fw-semibold">Closing Balance</span>
                            <h5 class="fw-bold text-primary mt-1 mb-0">PKR <?= number_format($cashBook['closing_balance'], 2) ?></h5>
                        </div>
                    </div>
                </div>

                <div class="table-responsive rounded-2 border">
                    <table class="table table-hover align-middle mb-0 font-size-13 fee-report-table" id="cashBookTable">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Date</th>
                                <th>Voucher #</th>
                                <th>Type</th>
                                <th>Particulars / Counter Account</th>
                                <th class="text-end text-success">Receipt (Dr)</th>
                                <th class="text-end text-danger">Payment (Cr)</th>
                                <th class="text-end pe-3">Running Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($cashBook['entries'])): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        No cash transactions found for the selected period.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($cashBook['entries'] as $entry): ?>
                                    <tr>
                                        <td class="ps-3 text-nowrap"><?= htmlspecialchars($entry['entry_date']) ?></td>
                                        <td class="fw-semibold text-dark"><?= htmlspecialchars($entry['voucher_no']) ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($entry['voucher_type_code']) ?></span></td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($entry['counter_account']) ?></div>
                                            <div class="font-size-11 text-muted"><?= htmlspecialchars($entry['description']) ?></div>
                                        </td>
                                        <td class="text-end fw-bold text-success">
                                            <?= $entry['receipt_amount'] > 0 ? number_format($entry['receipt_amount'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end fw-bold text-danger">
                                            <?= $entry['payment_amount'] > 0 ? number_format($entry['payment_amount'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end pe-3 fw-bold text-dark">
                                            PKR <?= number_format($entry['running_balance'], 2) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 3. BANK BOOK SUBTAB -->
            <div class="tab-pane fade" id="subtab-bank-book" role="tabpanel" aria-labelledby="subtab-bank-book-btn">
                <div class="row g-3 mb-4">
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-muted font-size-12 fw-semibold">Opening Balance</span>
                            <h5 class="fw-bold text-dark mt-1 mb-0">PKR <?= number_format($bankBook['opening_balance'], 2) ?></h5>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-info font-size-12 fw-semibold">Bank Receipts (Dr)</span>
                            <h5 class="fw-bold text-info mt-1 mb-0">+ PKR <?= number_format($bankBook['total_receipts'], 2) ?></h5>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-danger font-size-12 fw-semibold">Bank Payments (Cr)</span>
                            <h5 class="fw-bold text-danger mt-1 mb-0">- PKR <?= number_format($bankBook['total_payments'], 2) ?></h5>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border border-info-subtle bg-info-subtle rounded-2 p-3">
                            <span class="text-info-emphasis font-size-12 fw-semibold">Closing Balance</span>
                            <h5 class="fw-bold text-info-emphasis mt-1 mb-0">PKR <?= number_format($bankBook['closing_balance'], 2) ?></h5>
                        </div>
                    </div>
                </div>

                <div class="table-responsive rounded-2 border">
                    <table class="table table-hover align-middle mb-0 font-size-13 fee-report-table" id="bankBookTable">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Date</th>
                                <th>Voucher #</th>
                                <th>Type</th>
                                <th>Particulars / Counter Account</th>
                                <th class="text-end text-info">Receipt (Dr)</th>
                                <th class="text-end text-danger">Payment (Cr)</th>
                                <th class="text-end pe-3">Running Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($bankBook['entries'])): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        No bank transactions found for the selected period.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($bankBook['entries'] as $entry): ?>
                                    <tr>
                                        <td class="ps-3 text-nowrap"><?= htmlspecialchars($entry['entry_date']) ?></td>
                                        <td class="fw-semibold text-dark"><?= htmlspecialchars($entry['voucher_no']) ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($entry['voucher_type_code']) ?></span></td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($entry['counter_account']) ?></div>
                                            <div class="font-size-11 text-muted"><?= htmlspecialchars($entry['description']) ?></div>
                                        </td>
                                        <td class="text-end fw-bold text-info">
                                            <?= $entry['receipt_amount'] > 0 ? number_format($entry['receipt_amount'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end fw-bold text-danger">
                                            <?= $entry['payment_amount'] > 0 ? number_format($entry['payment_amount'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end pe-3 fw-bold text-dark">
                                            PKR <?= number_format($entry['running_balance'], 2) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 4. VOUCHER SUMMARY SUBTAB -->
            <div class="tab-pane fade" id="subtab-voucher-summary" role="tabpanel" aria-labelledby="subtab-voucher-summary-btn">
                <div class="row g-3 mb-4">
                    <div class="col-sm-6 col-lg-4">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-muted font-size-12 fw-semibold">Total Vouchers Posted</span>
                            <h5 class="fw-bold text-dark mt-1 mb-0"><?= number_format($voucherSummary['total_vouchers']) ?></h5>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-4">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-primary font-size-12 fw-semibold">Total Debits</span>
                            <h5 class="fw-bold text-primary mt-1 mb-0">PKR <?= number_format($voucherSummary['total_debit'], 2) ?></h5>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-4">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-info font-size-12 fw-semibold">Total Credits</span>
                            <h5 class="fw-bold text-info mt-1 mb-0">PKR <?= number_format($voucherSummary['total_credit'], 2) ?></h5>
                        </div>
                    </div>
                </div>

                <div class="table-responsive rounded-2 border">
                    <table class="table table-hover align-middle mb-0 font-size-13 fee-report-table" id="voucherSummaryTable">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Type Code</th>
                                <th>Voucher Label</th>
                                <th>Impact</th>
                                <th class="text-center">Count</th>
                                <th class="text-end text-primary">Debits Posted</th>
                                <th class="text-end text-info">Credits Posted</th>
                                <th class="text-end pe-3">Net Movement</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($voucherSummary['types'])): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        No voucher types configured.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($voucherSummary['types'] as $vt): ?>
                                    <tr>
                                        <td class="ps-3 fw-bold text-dark">
                                            <span class="badge bg-secondary-subtle text-secondary border px-2 py-1"><?= htmlspecialchars($vt['type_code']) ?></span>
                                        </td>
                                        <td class="fw-semibold text-dark"><?= htmlspecialchars($vt['label']) ?></td>
                                        <td>
                                            <?php if ($vt['affects_cashbook']): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">Cashbook</span>
                                            <?php elseif ($vt['affects_bankbook']): ?>
                                                <span class="badge bg-info-subtle text-info border border-info-subtle">Bankbook</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-muted border">General Ledger</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center fw-bold text-dark"><?= number_format($vt['voucher_count']) ?></td>
                                        <td class="text-end fw-semibold text-primary">PKR <?= number_format($vt['total_debit'], 2) ?></td>
                                        <td class="text-end fw-semibold text-info">PKR <?= number_format($vt['total_credit'], 2) ?></td>
                                        <td class="text-end pe-3 fw-bold <?= $vt['net_movement'] >= 0 ? 'text-dark' : 'text-danger' ?>">
                                            PKR <?= number_format($vt['net_movement'], 2) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 5. FEE COLLECTION RECONCILIATION SUBTAB -->
            <div class="tab-pane fade show active" id="subtab-fee-recon" role="tabpanel" aria-labelledby="subtab-fee-recon-btn">
                <div class="row g-3 mb-4">
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-muted font-size-12 fw-semibold">Captured Collections</span>
                            <h5 class="fw-bold text-dark mt-1 mb-0">PKR <?= number_format($feeRecon['total_payments_amount'], 2) ?></h5>
                            <span class="font-size-11 text-muted"><?= number_format($feeRecon['total_payments_count']) ?> payment(s)</span>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-muted font-size-12 fw-semibold">Daybook Vouchers</span>
                            <h5 class="fw-bold text-dark mt-1 mb-0">PKR <?= number_format($feeRecon['total_vouchers_amount'], 2) ?></h5>
                            <span class="font-size-11 text-muted">Posted from fee hooks</span>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border border-success-subtle bg-success-subtle rounded-2 p-3">
                            <span class="text-success font-size-12 fw-semibold">Reconciliation Rate</span>
                            <h5 class="fw-bold text-success mt-1 mb-0"><?= number_format($feeRecon['reconciliation_rate'], 1) ?>%</h5>
                            <span class="font-size-11 text-success"><?= number_format($feeRecon['reconciled_count']) ?> reconciled</span>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border <?= ($feeRecon['missing_count'] > 0 || $feeRecon['mismatch_count'] > 0) ? 'border-danger-subtle bg-danger-subtle' : 'border bg-white shadow-none' ?> rounded-2 p-3">
                            <span class="<?= ($feeRecon['missing_count'] > 0 || $feeRecon['mismatch_count'] > 0) ? 'text-danger' : 'text-muted' ?> font-size-12 fw-semibold">Discrepancies</span>
                            <h5 class="fw-bold <?= ($feeRecon['missing_count'] > 0 || $feeRecon['mismatch_count'] > 0) ? 'text-danger' : 'text-dark' ?> mt-1 mb-0">
                                <?= number_format($feeRecon['missing_count'] + $feeRecon['mismatch_count']) ?>
                            </h5>
                            <span class="font-size-11 text-muted"><?= number_format($feeRecon['missing_count']) ?> missing, <?= number_format($feeRecon['mismatch_count']) ?> mismatched</span>
                        </div>
                    </div>
                </div>

                <div class="table-responsive rounded-2 border">
                    <table class="table table-hover align-middle mb-0 font-size-13 fee-report-table" id="feeReconTable">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Payment Date</th>
                                <th>Student / Roll</th>
                                <th>Invoice / Challan</th>
                                <th>Method</th>
                                <th class="text-end">Payment Amt</th>
                                <th>Daybook Voucher</th>
                                <th class="text-end">Voucher Amt</th>
                                <th class="text-center">Status</th>
                                <th class="text-end pe-3">Variance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($feeRecon['rows'])): ?>
                                <tr>
                                    <td colspan="9" class="text-center py-4 text-muted">
                                        No fee payment records found for reconciliation in the selected period.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($feeRecon['rows'] as $r): ?>
                                    <tr>
                                        <td class="ps-3 text-nowrap"><?= htmlspecialchars($r['payment_date']) ?></td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($r['student_name']) ?></div>
                                            <span class="font-size-11 text-muted"><?= htmlspecialchars($r['student_roll_no'] ?: 'No Roll') ?></span>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($r['consumer_number']) ?></div>
                                            <span class="font-size-11 text-muted"><?= htmlspecialchars($r['invoice_title']) ?></span>
                                        </td>
                                        <td><span class="badge bg-light text-dark border text-capitalize"><?= htmlspecialchars($r['payment_method']) ?></span></td>
                                        <td class="text-end fw-bold text-dark">PKR <?= number_format($r['payment_amount'], 2) ?></td>
                                        <td>
                                            <?php if ($r['voucher_no']): ?>
                                                <span class="fw-semibold text-primary"><?= htmlspecialchars($r['voucher_no']) ?></span>
                                                <div class="font-size-11 text-muted"><?= htmlspecialchars($r['voucher_date']) ?></div>
                                            <?php else: ?>
                                                <span class="text-muted fst-italic">None</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end fw-semibold text-dark">
                                            <?= $r['voucher_amount'] > 0 ? 'PKR ' . number_format($r['voucher_amount'], 2) : '—' ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-<?= $r['status_badge'] ?>-subtle text-<?= $r['status_badge'] ?> border border-<?= $r['status_badge'] ?>-subtle px-2 py-1">
                                                <?= htmlspecialchars($r['status_label']) ?>
                                            </span>
                                        </td>
                                        <td class="text-end pe-3 fw-bold <?= $r['variance'] != 0 ? 'text-danger' : 'text-muted' ?>">
                                            <?= $r['variance'] != 0 ? 'PKR ' . number_format($r['variance'], 2) : '0.00' ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 6. RECEIVABLE AGING SUBTAB -->
            <div class="tab-pane fade" id="subtab-aging" role="tabpanel" aria-labelledby="subtab-aging-btn">
                <div class="row g-3 mb-4">
                    <div class="col-sm-6 col-lg-4">
                        <div class="card border border-danger-subtle bg-danger-subtle rounded-2 p-3">
                            <span class="text-danger font-size-12 fw-semibold">Total Open Receivables</span>
                            <h5 class="fw-bold text-danger mt-1 mb-0">PKR <?= number_format($aging['total_receivables'], 2) ?></h5>
                            <span class="font-size-11 text-muted"><?= number_format($aging['total_invoices']) ?> unpaid / partial invoices</span>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-8">
                        <div class="card border bg-white shadow-none rounded-2 p-3">
                            <span class="text-muted font-size-12 fw-semibold mb-2 d-block">Aging Portfolio Distribution</span>
                            <div class="progress" style="height: 14px;">
                                <?php foreach ($aging['buckets'] as $b): ?>
                                    <?php if ($b['percentage'] > 0): ?>
                                        <div class="progress-bar bg-<?= $b['badge'] ?>" role="progressbar" style="width: <?= $b['percentage'] ?>%;" title="<?= htmlspecialchars($b['label']) ?>: <?= $b['percentage'] ?>%"></div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                            <div class="d-flex flex-wrap justify-content-between font-size-11 text-muted mt-2 gap-2">
                                <?php foreach ($aging['buckets'] as $b): ?>
                                    <span>
                                        <span class="badge bg-<?= $b['badge'] ?> p-1 rounded-circle d-inline-block me-1" style="width: 8px; height: 8px;"></span>
                                        <?= htmlspecialchars($b['label']) ?> (<?= $b['percentage'] ?>%)
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Aging Buckets Breakdown -->
                <div class="row g-3 mb-4">
                    <?php foreach ($aging['buckets'] as $b): ?>
                        <div class="col-sm-6 col-md-4 col-lg">
                            <div class="card border border-<?= $b['badge'] ?>-subtle rounded-2 p-3 text-center">
                                <span class="badge bg-<?= $b['badge'] ?>-subtle text-<?= $b['badge'] ?> border border-<?= $b['badge'] ?>-subtle mb-2">
                                    <?= htmlspecialchars($b['label']) ?>
                                </span>
                                <h6 class="fw-bold text-dark mb-1">PKR <?= number_format($b['total_balance'], 2) ?></h6>
                                <span class="font-size-11 text-muted"><?= number_format($b['invoice_count']) ?> invoice(s)</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Aged Receivables Detail Table -->
                <div class="table-responsive rounded-2 border">
                    <table class="table table-hover align-middle mb-0 font-size-13 fee-report-table" id="receivableAgingTable">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Student</th>
                                <th>Roll #</th>
                                <th>Class / Session</th>
                                <th>Challan / Invoice</th>
                                <th>Due Date</th>
                                <th class="text-center">Overdue Days</th>
                                <th class="text-center">Bucket</th>
                                <th class="text-end pe-3">Outstanding Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($aging['invoices'])): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-4 text-muted">
                                        <i class="fas fa-check-circle text-success fa-2x mb-2 d-block"></i>
                                        No outstanding fee receivables found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($aging['invoices'] as $inv): ?>
                                    <tr>
                                        <td class="ps-3 fw-semibold text-dark"><?= htmlspecialchars($inv['student_name']) ?></td>
                                        <td class="text-muted"><?= htmlspecialchars($inv['roll_no'] ?: '—') ?></td>
                                        <td>
                                            <span class="text-dark"><?= htmlspecialchars($inv['class_name'] ?: '—') ?></span>
                                            <?php if (!empty($inv['session_name'])): ?>
                                                <span class="font-size-11 text-muted d-block"><?= htmlspecialchars($inv['session_name']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($inv['consumer_number'] ?: ('INV-' . $inv['invoice_id'])) ?></div>
                                            <div class="font-size-11 text-muted"><?= htmlspecialchars($inv['invoice_title']) ?></div>
                                        </td>
                                        <td class="text-nowrap"><?= htmlspecialchars($inv['due_date']) ?></td>
                                        <td class="text-center fw-bold <?= $inv['days_overdue'] > 0 ? 'text-danger' : 'text-success' ?>">
                                            <?= $inv['days_overdue'] > 0 ? $inv['days_overdue'] . ' d' : 'Current' ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-<?= $inv['bucket_badge'] ?>-subtle text-<?= $inv['bucket_badge'] ?> border border-<?= $inv['bucket_badge'] ?>-subtle px-2 py-1">
                                                <?= htmlspecialchars($inv['bucket_label']) ?>
                                            </span>
                                        </td>
                                        <td class="text-end pe-3 fw-bold text-danger">
                                            PKR <?= number_format($inv['balance'], 2) ?>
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
</div>
