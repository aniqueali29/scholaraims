<?php
/**
 * ScholarAIMS - Daybook Daily Cash & Bank Reconciliation Panel
 * View Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
?>
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h5 class="fw-bold mb-1 text-dark">
                    <i class="ti ti-calendar-event me-2 text-primary"></i>Daily Cashbook &amp; Bankbook Reconciliation
                </h5>
                <p class="text-muted small mb-0">Opening balances, verified receipts, approved disbursements, and closing funds</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <label for="daybookDateInput" class="small fw-semibold text-muted mb-0">Reconciliation Date:</label>
                <input type="date" id="daybookDateInput" class="form-control form-control-sm rounded-pill px-3 shadow-none border daybook-date-filter" 
                       value="<?= htmlspecialchars($filter_date, ENT_QUOTES, 'UTF-8') ?>" data-tour="daybook-date-filter">
                <button type="button" id="btnTodayShortcut" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold" data-tour="daybook-today-shortcut">
                    Today
                </button>
            </div>
        </div>

        <div class="row g-4">
            <!-- Cashbook Summary Column -->
            <div class="col-lg-6" data-tour="daybook-cashbook-summary">
                <div class="p-3 rounded-4 border bg-light h-100">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="badge rounded-pill bg-success-subtle text-success fw-bold px-3 py-2 fs-7">
                            <i class="ti ti-cash me-1"></i>Cash in Hand (Counter)
                        </span>
                        <span class="small text-muted fw-semibold">Affects Cashbook</span>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="text-muted small">Opening Balance</span>
                            <span class="fw-bold text-dark" id="dispCashOpening">
                                <?= $currency ?> <?= number_format((float)($summary['cash_opening'] ?? 0), 2) ?>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="text-success small"><i class="ti ti-arrow-down-left me-1"></i>Total Cash Receipts (+)</span>
                            <span class="fw-bold text-success" id="dispCashReceipts">
                                + <?= $currency ?> <?= number_format((float)($summary['cash_receipts'] ?? 0), 2) ?>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="text-danger small"><i class="ti ti-arrow-up-right me-1"></i>Total Cash Payments (-)</span>
                            <span class="fw-bold text-danger" id="dispCashPayments">
                                - <?= $currency ?> <?= number_format((float)($summary['cash_payments'] ?? 0), 2) ?>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-2">
                            <span class="fw-bold text-dark">Closing Cash in Hand</span>
                            <span class="fw-bold fs-5 text-primary" id="dispCashClosing">
                                <?= $currency ?> <?= number_format((float)($summary['cash_closing'] ?? 0), 2) ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bankbook Summary Column -->
            <div class="col-lg-6" data-tour="daybook-bankbook-summary">
                <div class="p-3 rounded-4 border bg-light h-100">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="badge rounded-pill bg-info-subtle text-info fw-bold px-3 py-2 fs-7">
                            <i class="ti ti-building-bank me-1"></i>Bank Accounts
                        </span>
                        <span class="small text-muted fw-semibold">Affects Bankbook</span>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="text-muted small">Opening Balance</span>
                            <span class="fw-bold text-dark" id="dispBankOpening">
                                <?= $currency ?> <?= number_format((float)($summary['bank_opening'] ?? 0), 2) ?>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="text-success small"><i class="ti ti-arrow-down-left me-1"></i>Total Bank Receipts (+)</span>
                            <span class="fw-bold text-success" id="dispBankReceipts">
                                + <?= $currency ?> <?= number_format((float)($summary['bank_receipts'] ?? 0), 2) ?>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="text-danger small"><i class="ti ti-arrow-up-right me-1"></i>Total Bank Payments (-)</span>
                            <span class="fw-bold text-danger" id="dispBankPayments">
                                - <?= $currency ?> <?= number_format((float)($summary['bank_payments'] ?? 0), 2) ?>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-2">
                            <span class="fw-bold text-dark">Closing Bank Balance</span>
                            <span class="fw-bold fs-5 text-primary" id="dispBankClosing">
                                <?= $currency ?> <?= number_format((float)($summary['bank_closing'] ?? 0), 2) ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
