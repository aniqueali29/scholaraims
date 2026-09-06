<?php
/**
 * ScholarAIMS - View Voucher Details Modal
 * View Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
?>
<div class="modal fade" id="viewVoucherModal" tabindex="-1" aria-labelledby="viewVoucherModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom px-4 py-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-primary-subtle text-primary rounded-3 p-2">
                        <i class="ti ti-receipt fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="viewVoucherModalLabel">Voucher Details</h5>
                        <p class="text-muted small mb-0 font-monospace" id="vvVoucherNo">—</p>
                    </div>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-4">
                <!-- Meta Details Header -->
                <div class="row g-3 p-3 rounded-4 bg-light mb-4">
                    <div class="col-sm-4">
                        <span class="text-muted small text-uppercase">Voucher Type</span>
                        <div class="fw-bold text-dark" id="vvVoucherType">—</div>
                    </div>
                    <div class="col-sm-4">
                        <span class="text-muted small text-uppercase">Transaction Date</span>
                        <div class="fw-bold text-dark" id="vvVoucherDate">—</div>
                    </div>
                    <div class="col-sm-4">
                        <span class="text-muted small text-uppercase">Status</span>
                        <div><span class="badge rounded-pill bg-success-subtle text-success fw-bold px-3 py-1" id="vvStatus">Posted</span></div>
                    </div>
                    <div class="col-12 mt-2 pt-2 border-top">
                        <span class="text-muted small text-uppercase">Narration / Memo:</span>
                        <div class="fw-semibold text-dark small" id="vvDescription">—</div>
                    </div>
                </div>

                <!-- Entries Table -->
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr class="small text-muted">
                                <th>Account</th>
                                <th>Line Memo</th>
                                <th class="text-end vv-col-amount">Debit (<?= $currency ?>)</th>
                                <th class="text-end vv-col-amount">Credit (<?= $currency ?>)</th>
                            </tr>
                        </thead>
                        <tbody id="vvEntriesTbody">
                            <!-- Populated dynamically via JS -->
                        </tbody>
                        <tfoot class="border-top fw-bold">
                            <tr>
                                <td colspan="2" class="text-end text-uppercase small text-muted">Total:</td>
                                <td class="text-end font-monospace text-primary" id="vvTotalDebit">0.00</td>
                                <td class="text-end font-monospace text-primary" id="vvTotalCredit">0.00</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <div class="modal-footer border-top px-4 py-3 bg-light rounded-bottom-4">
                <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
