<?php
/**
 * ScholarAIMS - Add / Edit Voucher Type Modal
 * View Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="modal fade" id="voucherTypeModal" tabindex="-1" aria-labelledby="voucherTypeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom px-4 py-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-primary-subtle text-primary rounded-3 p-2">
                        <i class="ti ti-tags fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="voucherTypeModalLabel">Configure Voucher Type</h5>
                        <p class="text-muted small mb-0">Define voucher prefix and daybook ledger behavior</p>
                    </div>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="voucherTypeForm" method="POST" data-ajax-self="true">
                <input type="hidden" name="action" value="save_voucher_type">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="voucher_type_id" id="vt_id" value="0">

                <div class="modal-body p-4">
                    <div class="row g-3 mb-3">
                        <div class="col-md-5">
                            <label for="vt_type_code" class="form-label small fw-bold text-muted">TYPE CODE <span class="text-danger">*</span></label>
                            <input type="text" class="form-control rounded-3 shadow-none text-uppercase font-monospace" id="vt_type_code" name="type_code" 
                                   placeholder="e.g. CRV, CPV, BRV" required maxlength="10">
                            <div class="form-text small">Short unique institutional code.</div>
                        </div>
                        <div class="col-md-7">
                            <label for="vt_prefix" class="form-label small fw-bold text-muted">VOUCHER SERIAL PREFIX <span class="text-danger">*</span></label>
                            <input type="text" class="form-control rounded-3 shadow-none text-uppercase font-monospace" id="vt_prefix" name="prefix" 
                                   placeholder="e.g. CRV, CPV, BRV" required maxlength="20">
                            <div class="form-text small">Used for generated numbers (e.g. CRV-2026-00001).</div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="vt_label" class="form-label small fw-bold text-muted">DISPLAY LABEL <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3 shadow-none" id="vt_label" name="label" 
                               placeholder="e.g. Cash Receipt Voucher, Bank Payment Voucher" required>
                    </div>

                    <div class="p-3 rounded-3 border bg-light">
                        <div class="fw-semibold small text-dark mb-2">Reconciliation Impact:</div>
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="vt_affects_cash" name="affects_cashbook" value="1">
                            <label class="form-check-label small fw-semibold" for="vt_affects_cash">
                                <i class="ti ti-cash text-success me-1"></i>Affects Daily Cashbook In-Hand
                            </label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="vt_affects_bank" name="affects_bankbook" value="1">
                            <label class="form-check-label small fw-semibold" for="vt_affects_bank">
                                <i class="ti ti-building-bank text-info me-1"></i>Affects Daily Bankbook Balance
                            </label>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top px-4 py-3 bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm" id="btnSaveVoucherType">
                        <i class="ti ti-device-floppy me-1"></i>Save Voucher Type
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
