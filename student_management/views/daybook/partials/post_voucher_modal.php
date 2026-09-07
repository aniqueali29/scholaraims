<?php
/**
 * ScholarAIMS - Post Voucher Modal
 * View Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
?>
<div class="modal fade" id="postVoucherModal" tabindex="-1" aria-labelledby="postVoucherModalLabel" aria-hidden="true" data-tour="daybook-modal-post">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom px-4 py-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-primary-subtle text-primary rounded-3 p-2">
                        <i class="ti ti-file-plus fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="postVoucherModalLabel">Post Accounting Voucher</h5>
                        <p class="text-muted small mb-0">Record balanced multi-entry ledger transaction</p>
                    </div>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close" data-tour="daybook-modal-post-close"></button>
            </div>

            <form id="postVoucherForm" method="POST" data-ajax-self="true">
                <input type="hidden" name="action" value="post_voucher">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">

                <div class="modal-body p-4">
                    <!-- Top Details -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="pv_voucher_type" class="form-label small fw-bold text-muted">VOUCHER TYPE <span class="text-danger">*</span></label>
                            <select class="form-select rounded-3 shadow-none" id="pv_voucher_type" name="type_code" required data-tour="daybook-post-type">
                                <option value="">-- Select Voucher Type --</option>
                                <?php foreach ($voucher_types as $vt): ?>
                                    <option value="<?= htmlspecialchars($vt['type_code'], ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($vt['type_code'] . ' — ' . $vt['label'] . ' (' . $vt['prefix'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="pv_voucher_date" class="form-label small fw-bold text-muted">TRANSACTION DATE <span class="text-danger">*</span></label>
                            <input type="date" class="form-control rounded-3 shadow-none" id="pv_voucher_date" name="voucher_date" 
                                   value="<?= date('Y-m-d') ?>" required data-tour="daybook-post-date">
                        </div>
                        <div class="col-md-4">
                            <label for="pv_description" class="form-label small fw-bold text-muted">NARRATION / SUMMARY</label>
                            <input type="text" class="form-control rounded-3 shadow-none" id="pv_description" name="description" 
                                   placeholder="e.g. Monthly electricity bill payment / Cash fee deposit" data-tour="daybook-post-desc">
                        </div>
                    </div>

                    <!-- Dynamic Ledger Entries Table -->
                    <div class="border rounded-4 p-3 bg-light mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="fw-bold mb-0 text-dark">
                                <i class="ti ti-list-details me-1 text-primary"></i>Ledger Entries
                            </h6>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold" id="btnAddEntryRow" data-tour="daybook-post-add-entry">
                                <i class="ti ti-plus me-1"></i>Add Entry Row
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-borderless align-middle mb-0" id="pvEntriesTable">
                                <thead>
                                    <tr class="text-muted small border-bottom">
                                        <th class="pv-col-account">Account Head <span class="text-danger">*</span></th>
                                        <th class="pv-col-memo">Line Narration / Memo</th>
                                        <th class="pv-col-amount text-end">Debit (<?= $currency ?>)</th>
                                        <th class="pv-col-amount text-end">Credit (<?= $currency ?>)</th>
                                        <th class="pv-col-action"></th>
                                    </tr>
                                </thead>
                                <tbody id="pvEntriesTbody">
                                    <!-- Dynamic Rows Rendered Here by JS -->
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Balancing Summary Card -->
                    <div class="p-3 rounded-4 border bg-white shadow-sm">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div class="d-flex align-items-center gap-2">
                                <div id="pvBalanceBadge" class="badge rounded-pill bg-danger-subtle text-danger px-3 py-2 fw-bold fs-7">
                                    <i class="ti ti-alert-circle me-1"></i>Unbalanced
                                </div>
                                <span class="small text-muted" id="pvBalanceText">Enter balanced debit and credit values.</span>
                            </div>
                            <div class="d-flex align-items-center gap-4">
                                <div class="text-end">
                                    <div class="text-muted small text-uppercase">Total Debit</div>
                                    <div class="fw-bold text-dark font-monospace fs-6" id="pvTotalDebit">0.00</div>
                                </div>
                                <div class="text-end">
                                    <div class="text-muted small text-uppercase">Total Credit</div>
                                    <div class="fw-bold text-dark font-monospace fs-6" id="pvTotalCredit">0.00</div>
                                </div>
                                <div class="text-end border-start ps-3">
                                    <div class="text-muted small text-uppercase">Difference</div>
                                    <div class="fw-bold text-danger font-monospace fs-6" id="pvDifference">0.00</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top px-4 py-3 bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm" id="btnSubmitVoucher" disabled>
                        <i class="ti ti-check me-1"></i>Post Voucher
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
