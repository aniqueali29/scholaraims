<?php
/**
 * ScholarAIMS - Financial Accounting Reports Partial (Accounting Domain)
 * Authoritative home for Double-Entry General Ledger, Trial Balance, Cash Book, Bank Book, and Voucher Journal.
 */
defined('APP_SECURE') or define('APP_SECURE', true);

$tb = $trial_balance ?? [
    'accounts'             => [],
    'total_debit'          => 0.0,
    'total_credit'         => 0.0,
    'difference'           => 0.0,
    'is_balanced'          => true,
    'total_closing_debit'  => 0.0,
    'total_closing_credit' => 0.0,
    'total_accounts'       => 0,
];

$cb = $cash_book ?? [
    'opening_balance'   => 0.0,
    'total_receipts'    => 0.0,
    'total_payments'    => 0.0,
    'closing_balance'   => 0.0,
    'transaction_count' => 0,
    'entries'           => [],
];

$bb = $bank_book ?? [
    'opening_balance'   => 0.0,
    'total_receipts'    => 0.0,
    'total_payments'    => 0.0,
    'closing_balance'   => 0.0,
    'transaction_count' => 0,
    'entries'           => [],
];

$vs = $voucher_summary ?? [
    'total_vouchers' => 0,
    'total_debit'    => 0.0,
    'total_credit'   => 0.0,
    'types'          => [],
];

$startDateVal = htmlspecialchars($report_start_date ?? date('Y-m-01'));
$endDateVal = htmlspecialchars($report_end_date ?? date('Y-m-t'));
?>

<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-4">
        <!-- Header & Domain Clarification -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center">
                    <i class="fas fa-scale-balanced text-primary me-2"></i>Authoritative Financial Accounting Reports
                </h5>
                <p class="text-muted font-size-13 mb-0">
                    Double-entry General Ledger audit records, Trial Balance, Cash Book, Bank Book, and Voucher Journal.
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if (!empty($tb['is_balanced'])): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill font-size-12">
                        <i class="fas fa-check-double me-1"></i> Double-Entry Reconciled
                    </span>
                <?php else: ?>
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 rounded-pill font-size-12">
                        <i class="fas fa-exclamation-triangle me-1"></i> Trial Balance Variance (<?= $currency ?> <?= number_format(abs($tb['difference']), 2) ?>)
                    </span>
                <?php endif; ?>

                <div class="dropdown">
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-bold dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-file-export me-1"></i> Export Financial Reports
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
                        <li><h6 class="dropdown-header text-uppercase font-size-11 fw-bold text-muted">Books of Original Entry</h6></li>
                        <li>
                            <button type="button" class="dropdown-item py-1.5 font-size-13" data-ledger-export="cash_book" data-doc-type="csv">
                                <i class="fas fa-wallet me-2 text-success"></i>Cash Book (CSV)
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item py-1.5 font-size-13" data-ledger-export="bank_book" data-doc-type="csv">
                                <i class="fas fa-building-columns me-2 text-info"></i>Bank Book (CSV)
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item py-1.5 font-size-13" data-ledger-export="voucher_summary" data-doc-type="csv">
                                <i class="fas fa-receipt me-2 text-secondary"></i>Voucher Journal (CSV)
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Date Range Filter Form -->
        <form id="accountingReportForm" method="GET" action="daybook.php" class="bg-light p-3 rounded-3 mb-4 border">
            <input type="hidden" name="tab" value="reports">
            <div class="row g-2 align-items-end">
                <div class="col-sm-6 col-md-3">
                    <label class="form-label font-size-12 fw-bold text-muted mb-1">From Date</label>
                    <input type="date" name="start_date" class="form-control form-control-sm" value="<?= $startDateVal ?>" required>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="form-label font-size-12 fw-bold text-muted mb-1">To Date</label>
                    <input type="date" name="end_date" class="form-control form-control-sm" value="<?= $endDateVal ?>" required>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="form-label font-size-12 fw-bold text-muted mb-1">Quick Range</label>
                    <div class="btn-group btn-group-sm w-100" role="group">
                        <a href="daybook.php?tab=reports&start_date=<?= date('Y-m-d') ?>&end_date=<?= date('Y-m-d') ?>" class="btn btn-outline-secondary font-size-11">Today</a>
                        <a href="daybook.php?tab=reports&start_date=<?= date('Y-m-01') ?>&end_date=<?= date('Y-m-t') ?>" class="btn btn-outline-secondary font-size-11">Month</a>
                        <a href="daybook.php?tab=reports&start_date=<?= date('Y-01-01') ?>&end_date=<?= date('Y-12-31') ?>" class="btn btn-outline-secondary font-size-11">Year</a>
                    </div>
                </div>
                <div class="col-sm-6 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary w-100 fw-bold">
                        <i class="fas fa-filter me-1"></i> Apply Filter
                    </button>
                    <a href="daybook.php?tab=reports" class="btn btn-sm btn-outline-secondary" title="Reset Filters">
                        <i class="fas fa-rotate-left"></i>
                    </a>
                </div>
            </div>
        </form>

        <!-- KPI Cards -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-lg-3">
                <div class="card border-0 bg-light-subtle rounded-3 p-3">
                    <span class="text-muted font-size-12 fw-semibold">Period Debits Posted</span>
                    <h5 class="fw-bold text-primary mt-1 mb-0"><?= $currency ?> <?= number_format($tb['total_debit'], 2) ?></h5>
                    <span class="font-size-11 text-muted"><?= number_format($tb['total_accounts']) ?> active accounts</span>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card border-0 bg-light-subtle rounded-3 p-3">
                    <span class="text-muted font-size-12 fw-semibold">Period Credits Posted</span>
                    <h5 class="fw-bold text-info mt-1 mb-0"><?= $currency ?> <?= number_format($tb['total_credit'], 2) ?></h5>
                    <span class="font-size-11 <?= $tb['is_balanced'] ? 'text-success' : 'text-danger' ?>">
                        <?= $tb['is_balanced'] ? 'Balanced with Debits' : 'Variance: ' . number_format(abs($tb['difference']), 2) ?>
                    </span>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card border-0 bg-light-subtle rounded-3 p-3">
                    <span class="text-muted font-size-12 fw-semibold">Cash Book Balance</span>
                    <h5 class="fw-bold text-success mt-1 mb-0"><?= $currency ?> <?= number_format($cb['closing_balance'], 2) ?></h5>
                    <span class="font-size-11 text-muted"><?= number_format($cb['transaction_count']) ?> cash movement(s)</span>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card border-0 bg-light-subtle rounded-3 p-3">
                    <span class="text-muted font-size-12 fw-semibold">Bank Book Balance</span>
                    <h5 class="fw-bold text-info-emphasis mt-1 mb-0"><?= $currency ?> <?= number_format($bb['closing_balance'], 2) ?></h5>
                    <span class="font-size-11 text-muted"><?= number_format($bb['transaction_count']) ?> bank movement(s)</span>
                </div>
            </div>
        </div>

        <!-- Subtabs Navigation -->
        <ul class="nav nav-pills gap-2 mb-4" id="accountingReportSubTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active rounded-pill px-3 py-2 font-size-13 fw-semibold" id="subtab-ar-tb-btn" data-bs-toggle="pill" data-bs-target="#subtab-ar-tb" type="button" role="tab">
                    <i class="fas fa-scale-balanced me-1.5 text-primary"></i>Trial Balance
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-pill px-3 py-2 font-size-13 fw-semibold" id="subtab-ar-cb-btn" data-bs-toggle="pill" data-bs-target="#subtab-ar-cb" type="button" role="tab">
                    <i class="fas fa-wallet me-1.5 text-success"></i>Cash Book
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-pill px-3 py-2 font-size-13 fw-semibold" id="subtab-ar-bb-btn" data-bs-toggle="pill" data-bs-target="#subtab-ar-bb" type="button" role="tab">
                    <i class="fas fa-building-columns me-1.5 text-info"></i>Bank Book
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-pill px-3 py-2 font-size-13 fw-semibold" id="subtab-ar-vj-btn" data-bs-toggle="pill" data-bs-target="#subtab-ar-vj" type="button" role="tab">
                    <i class="fas fa-receipt me-1.5 text-secondary"></i>Voucher Journal
                </button>
            </li>
        </ul>

        <!-- Subtabs Content -->
        <div class="tab-content" id="accountingReportSubTabContent">

            <!-- 1. TRIAL BALANCE -->
            <div class="tab-pane fade show active" id="subtab-ar-tb" role="tabpanel">
                <div class="table-responsive rounded-3 border">
                    <table class="table table-hover align-middle mb-0 font-size-13">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Account Code</th>
                                <th>Account Name</th>
                                <th>Type</th>
                                <th class="text-end">Opening Balance</th>
                                <th class="text-end text-primary">Period Debit</th>
                                <th class="text-end text-info">Period Credit</th>
                                <th class="text-end pe-3">Closing Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($tb['accounts'])): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        No account activity found for the selected period.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($tb['accounts'] as $acc): ?>
                                    <tr>
                                        <td class="ps-3 fw-bold text-dark font-monospace"><?= htmlspecialchars($acc['account_code']) ?></td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($acc['account_name']) ?></div>
                                            <span class="font-size-11 text-muted">Normal: <?= ucfirst($acc['normal_balance']) ?></span>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-secondary border font-size-11 text-uppercase">
                                                <?= htmlspecialchars($acc['account_type']) ?>
                                            </span>
                                        </td>
                                        <td class="text-end text-muted font-monospace">
                                            <?= number_format($acc['starting_balance'], 2) ?>
                                        </td>
                                        <td class="text-end fw-semibold text-primary font-monospace">
                                            <?= $acc['debit'] > 0 ? number_format($acc['debit'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end fw-semibold text-info font-monospace">
                                            <?= $acc['credit'] > 0 ? number_format($acc['credit'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end pe-3 fw-bold font-monospace <?= $acc['closing_balance'] < 0 ? 'text-danger' : 'text-dark' ?>">
                                            <?= number_format($acc['closing_balance'], 2) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="4" class="ps-3 text-end text-uppercase font-size-12">Grand Totals:</td>
                                <td class="text-end text-primary font-monospace"><?= $currency ?> <?= number_format($tb['total_debit'], 2) ?></td>
                                <td class="text-end text-info font-monospace"><?= $currency ?> <?= number_format($tb['total_credit'], 2) ?></td>
                                <td class="text-end pe-3 font-monospace <?= $tb['is_balanced'] ? 'text-success' : 'text-danger' ?>">
                                    <?= $tb['is_balanced'] ? 'Balanced' : 'Var: ' . number_format($tb['difference'], 2) ?>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- 2. CASH BOOK -->
            <div class="tab-pane fade" id="subtab-ar-cb" role="tabpanel">
                <div class="table-responsive rounded-3 border">
                    <table class="table table-hover align-middle mb-0 font-size-13">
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
                            <?php if (empty($cb['entries'])): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        No cash transactions found for the selected period.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($cb['entries'] as $entry): ?>
                                    <tr>
                                        <td class="ps-3 text-nowrap"><?= htmlspecialchars($entry['entry_date']) ?></td>
                                        <td class="fw-semibold text-dark font-monospace"><?= htmlspecialchars($entry['voucher_no']) ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($entry['voucher_type_code']) ?></span></td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($entry['counter_account']) ?></div>
                                            <div class="font-size-11 text-muted"><?= htmlspecialchars($entry['description']) ?></div>
                                        </td>
                                        <td class="text-end fw-bold text-success font-monospace">
                                            <?= $entry['receipt_amount'] > 0 ? number_format($entry['receipt_amount'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end fw-bold text-danger font-monospace">
                                            <?= $entry['payment_amount'] > 0 ? number_format($entry['payment_amount'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end pe-3 fw-bold text-dark font-monospace">
                                            <?= $currency ?> <?= number_format($entry['running_balance'], 2) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 3. BANK BOOK -->
            <div class="tab-pane fade" id="subtab-ar-bb" role="tabpanel">
                <div class="table-responsive rounded-3 border">
                    <table class="table table-hover align-middle mb-0 font-size-13">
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
                            <?php if (empty($bb['entries'])): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        No bank transactions found for the selected period.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($bb['entries'] as $entry): ?>
                                    <tr>
                                        <td class="ps-3 text-nowrap"><?= htmlspecialchars($entry['entry_date']) ?></td>
                                        <td class="fw-semibold text-dark font-monospace"><?= htmlspecialchars($entry['voucher_no']) ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($entry['voucher_type_code']) ?></span></td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($entry['counter_account']) ?></div>
                                            <div class="font-size-11 text-muted"><?= htmlspecialchars($entry['description']) ?></div>
                                        </td>
                                        <td class="text-end fw-bold text-info font-monospace">
                                            <?= $entry['receipt_amount'] > 0 ? number_format($entry['receipt_amount'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end fw-bold text-danger font-monospace">
                                            <?= $entry['payment_amount'] > 0 ? number_format($entry['payment_amount'], 2) : '—' ?>
                                        </td>
                                        <td class="text-end pe-3 fw-bold text-dark font-monospace">
                                            <?= $currency ?> <?= number_format($entry['running_balance'], 2) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 4. VOUCHER JOURNAL & SUMMARY -->
            <div class="tab-pane fade" id="subtab-ar-vj" role="tabpanel">
                <div class="table-responsive rounded-3 border mb-4">
                    <table class="table table-hover align-middle mb-0 font-size-13">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Type Code</th>
                                <th>Voucher Label</th>
                                <th>Impact Domain</th>
                                <th class="text-center">Count</th>
                                <th class="text-end text-primary">Debits Posted</th>
                                <th class="text-end text-info">Credits Posted</th>
                                <th class="text-end pe-3">Net Movement</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($vs['types'])): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        No voucher types configured.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($vs['types'] as $vt): ?>
                                    <tr>
                                        <td class="ps-3 fw-bold text-dark">
                                            <span class="badge bg-secondary-subtle text-secondary border px-2 py-1 font-monospace"><?= htmlspecialchars($vt['type_code']) ?></span>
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
                                        <td class="text-end fw-semibold text-primary font-monospace"><?= $currency ?> <?= number_format($vt['total_debit'], 2) ?></td>
                                        <td class="text-end fw-semibold text-info font-monospace"><?= $currency ?> <?= number_format($vt['total_credit'], 2) ?></td>
                                        <td class="text-end pe-3 fw-bold font-monospace <?= $vt['net_movement'] >= 0 ? 'text-dark' : 'text-danger' ?>">
                                            <?= $currency ?> <?= number_format($vt['net_movement'], 2) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Live vs Historical Audit Disclosure -->
                <div class="alert alert-light border rounded-3 p-3">
                    <div class="d-flex align-items-start gap-2">
                        <i class="fas fa-circle-info text-primary mt-1"></i>
                        <div class="font-size-12 text-muted">
                            <strong class="text-dark">Historical vs Modern Audit Separation:</strong>
                            Vouchers originated from modern fee collection receipts carry <code>source_module = 'fee_payment'</code>, linking directly to customer receipts. Historical FoxPro records carry <code>source_module = 'foxpro_etl'</code>; when imported as posted vouchers, their entries are included in these accounting balances while retaining distinct source provenance.
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
