<?php
/**
 * ScholarAIMS - Add / Edit Account Modal
 * View Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="modal fade" id="accountModal" tabindex="-1" aria-labelledby="accountModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom px-4 py-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-primary-subtle text-primary rounded-3 p-2">
                        <i class="ti ti-receipt-2 fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="accountModalLabel">Configure Account Head</h5>
                        <p class="text-muted small mb-0">Define ledger accounts, types, and classification</p>
                    </div>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="accountForm" method="POST" data-ajax-self="true">
                <input type="hidden" name="action" value="save_account">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="account_id" id="acc_id" value="0">

                <div class="modal-body p-4">
                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label for="acc_code" class="form-label small fw-bold text-muted">ACCOUNT CODE <span class="text-danger">*</span></label>
                            <input type="text" class="form-control rounded-3 shadow-none text-uppercase font-monospace" id="acc_code" name="account_code" 
                                   placeholder="e.g. CASH_COUNTER, BANK_HBL, FEE_INCOME" required>
                            <div class="form-text small">Unique institutional alphanumeric identifier.</div>
                        </div>
                        <div class="col-md-5">
                            <label for="acc_opening_balance" class="form-label small fw-bold text-muted">OPENING BALANCE</label>
                            <input type="number" step="0.01" class="form-control rounded-3 shadow-none font-monospace" id="acc_opening_balance" name="opening_balance" 
                                   value="0.00" placeholder="0.00">
                            <div class="form-text small">Initial balance before first transaction.</div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="acc_name" class="form-label small fw-bold text-muted">ACCOUNT TITLE / NAME <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3 shadow-none" id="acc_name" name="account_name" 
                               placeholder="e.g. Main Cash Office, HBL Tuition Account" required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="acc_type" class="form-label small fw-bold text-muted">ACCOUNT TYPE <span class="text-danger">*</span></label>
                            <select class="form-select rounded-3 shadow-none" id="acc_type" name="account_type" required>
                                <option value="asset">Asset</option>
                                <option value="liability">Liability</option>
                                <option value="equity">Equity</option>
                                <option value="income">Income</option>
                                <option value="expense">Expense</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="acc_normal_balance" class="form-label small fw-bold text-muted">NORMAL BALANCE</label>
                            <select class="form-select rounded-3 shadow-none" id="acc_normal_balance" name="normal_balance">
                                <option value="debit">Debit</option>
                                <option value="credit">Credit</option>
                            </select>
                        </div>
                    </div>


                    <div class="p-3 rounded-3 border bg-light">
                        <div class="fw-semibold small text-dark mb-2">Daybook Classification Flags:</div>
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="acc_is_cash" name="is_cash_account" value="1">
                            <label class="form-check-label small fw-semibold" for="acc_is_cash">
                                <i class="ti ti-cash text-success me-1"></i>Is Physical Cash Counter Account
                            </label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="acc_is_bank" name="is_bank_account" value="1">
                            <label class="form-check-label small fw-semibold" for="acc_is_bank">
                                <i class="ti ti-building-bank text-info me-1"></i>Is Bank Account
                            </label>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top px-4 py-3 bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm" id="btnSaveAccount">
                        <i class="ti ti-device-floppy me-1"></i>Save Account
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
