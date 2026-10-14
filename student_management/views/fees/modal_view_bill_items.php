<?php
/**
 * View Bill Details & Line Items Modal Partial
 * FoxPro Parity Phase 6.5 — Advanced Vendor/Supplier Expense Management
 */
?>
<div class="modal fade" id="viewBillModal" tabindex="-1" aria-labelledby="viewBillModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 bg-light py-3">
                <div>
                    <h5 class="modal-title fw-bold text-dark" id="viewBillModalTitle">
                        <i class="fas fa-file-invoice-dollar me-2 text-primary"></i>
                        <span id="billDetailTitle">Expense Bill Details</span>
                    </h5>
                    <small class="text-muted" id="billDetailSubtitle">Line items and voucher breakdown</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <!-- Header Information Cards -->
                <div class="row g-3 mb-4">
                    <div class="col-sm-6 col-md-3">
                        <div class="p-3 bg-light rounded-3">
                            <small class="text-muted text-uppercase fw-bold d-block mb-1">Expense Date</small>
                            <span class="fw-bold text-dark" id="billDetailDate">—</span>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="p-3 bg-light rounded-3">
                            <small class="text-muted text-uppercase fw-bold d-block mb-1">Status</small>
                            <span id="billDetailStatusBadge">—</span>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="p-3 bg-light rounded-3">
                            <small class="text-muted text-uppercase fw-bold d-block mb-1">Payment Method</small>
                            <span class="fw-bold text-dark text-uppercase" id="billDetailMethod">—</span>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="p-3 bg-light rounded-3">
                            <small class="text-muted text-uppercase fw-bold d-block mb-1">Total Amount</small>
                            <span class="fw-bold text-dark fs-6" id="billDetailAmount">—</span>
                        </div>
                    </div>
                </div>

                <!-- Vendor & Bill Meta Info -->
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="p-3 border rounded-3 h-100">
                            <h6 class="fw-bold text-dark mb-2"><i class="fas fa-building me-2 text-muted"></i>Vendor / Supplier</h6>
                            <div class="fw-bold text-dark" id="billDetailVendorName">—</div>
                            <div class="small text-muted" id="billDetailVendorContact"></div>
                            <div class="small text-muted" id="billDetailVendorNtn"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 border rounded-3 h-100">
                            <h6 class="fw-bold text-dark mb-2"><i class="fas fa-book me-2 text-muted"></i>Daybook Accounting</h6>
                            <div id="billDetailVoucherInfo">
                                <span class="text-muted small">No Daybook voucher posted yet.</span>
                            </div>
                            <div class="small text-muted mt-2" id="billDetailBillNo"></div>
                        </div>
                    </div>
                </div>

                <!-- Line Items Table -->
                <h6 class="fw-bold text-dark mb-2"><i class="fas fa-list-ol me-2 text-muted"></i>Bill Line Items</h6>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered align-middle bill-items-table mb-0" id="billItemsTable">
                        <thead class="table-light">
                            <tr>
                                <th class="w-5 text-center">#</th>
                                <th>Item Description</th>
                                <th>Category</th>
                                <th class="text-center w-10">Qty</th>
                                <th class="text-end w-15">Unit Price</th>
                                <th class="text-end w-20">Amount</th>
                            </tr>
                        </thead>
                        <tbody id="billItemsTableBody">
                            <tr><td colspan="6" class="text-center py-3 text-muted">No line items recorded.</td></tr>
                        </tbody>
                        <tfoot class="table-light fw-bold" id="billItemsTableFoot">
                            <tr>
                                <td colspan="5" class="text-end">Items Total:</td>
                                <td class="text-end text-dark" id="billItemsSumTotal">—</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Description / Notes -->
                <div class="p-3 bg-light rounded-3 mb-3 d-none" id="billDetailNotesWrap">
                    <small class="text-muted text-uppercase fw-bold d-block mb-1">Notes & Remarks</small>
                    <div class="small text-dark font-monospace" id="billDetailNotes"></div>
                </div>
            </div>
            <div class="modal-footer border-0 bg-light py-2 d-flex justify-content-between">
                <div class="d-flex gap-2" id="billDetailActionButtons">
                    <!-- Dynamic action buttons (Approve, Reject, Post to Daybook) injected via JS -->
                </div>
                <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
