<?php
/**
 * Add / Edit Vendor Modal Partial
 * FoxPro Parity Phase 6.5 — Advanced Vendor/Supplier Expense Management
 */
?>
<div class="modal fade" id="vendorModal" tabindex="-1" aria-labelledby="vendorModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 bg-light py-3">
                <h5 class="modal-title fw-bold text-dark" id="vendorModalTitle">
                    <i class="fas fa-building me-2 text-primary"></i>
                    <span id="vendorModalActionLabel">Add New Vendor</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form id="vendorForm" method="POST" data-ajax-self="true" data-fees-submit="save-vendor">
                    <input type="hidden" name="action" value="save_vendor">
                    <input type="hidden" name="id" id="vendorIdInput" value="0">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

                    <div class="mb-3">
                        <label for="vendorNameInput" class="form-label small fw-bold">Vendor / Supplier Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3" id="vendorNameInput" name="vendor_name" placeholder="e.g. Al-Madina Stationers & Printers" required maxlength="150">
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label for="vendorContactInput" class="form-label small fw-bold">Contact Person</label>
                            <input type="text" class="form-control rounded-3" id="vendorContactInput" name="contact_person" placeholder="e.g. Mr. Tariq" maxlength="100">
                        </div>
                        <div class="col-6">
                            <label for="vendorPhoneInput" class="form-label small fw-bold">Phone Number</label>
                            <input type="text" class="form-control rounded-3" id="vendorPhoneInput" name="phone" placeholder="e.g. 0300-1234567" maxlength="50">
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label for="vendorEmailInput" class="form-label small fw-bold">Email Address</label>
                            <input type="email" class="form-control rounded-3" id="vendorEmailInput" name="email" placeholder="vendor@example.com" maxlength="100">
                        </div>
                        <div class="col-6">
                            <label for="vendorNtnInput" class="form-label small fw-bold">NTN / Tax Number</label>
                            <input type="text" class="form-control rounded-3 font-monospace" id="vendorNtnInput" name="ntn_tax_number" placeholder="e.g. 1234567-8" maxlength="50">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="vendorAddressInput" class="form-label small fw-bold">Business Address</label>
                        <textarea class="form-control rounded-3" id="vendorAddressInput" name="address" rows="2" placeholder="Street address, market, or office location"></textarea>
                    </div>

                    <div class="mb-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="vendorActiveSwitch" name="is_active" value="1" checked>
                            <label class="form-check-label small fw-bold text-dark" for="vendorActiveSwitch">Active Supplier</label>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm" id="saveVendorSubmitBtn">Save Vendor</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
