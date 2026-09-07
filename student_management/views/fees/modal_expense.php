<?php
/**
 * Record Expense / Supplier Bill Modal Partial
 * FoxPro Parity Phase 6.5 — Advanced Vendor/Supplier Expense Management
 */
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
?>
<!-- RECORD EXPENSE MODAL -->
<div class="modal fade" id="expenseModal" tabindex="-1" aria-labelledby="expenseModalTitle" aria-hidden="true" data-tour="expense-modal-record">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 bg-light py-3">
                <h5 class="modal-title fw-bold text-dark" id="expenseModalTitle">
                    <i class="fas fa-file-invoice-dollar me-2 text-primary"></i>Record Expense / Supplier Bill
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" data-tour="expense-modal-record-close"></button>
            </div>
            <div class="modal-body p-4">
                <form id="recordExpenseForm" method="POST" data-ajax-self="true" data-fees-submit="record-expense">
                    <input type="hidden" name="action" value="add_expense">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">

                    <!-- Row 1: Title & Vendor -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label class="form-label small fw-bold">Expense Title / Description <span class="text-danger">*</span></label>
                            <input type="text" class="form-control rounded-3" name="title" id="expenseTitleInput" placeholder="e.g. Science Laboratory Equipment Bill" required maxlength="255" data-tour="expense-input-title">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold">Vendor / Supplier</label>
                            <select class="form-select rounded-3" name="vendor_id" id="expenseVendorSelect" data-tour="expense-select-vendor">
                                <option value="">None (Direct / Internal Expense)</option>
                                <?php if (!empty($vendors)): ?>
                                    <?php foreach ($vendors as $ven): ?>
                                        <option value="<?php echo (int)$ven['id']; ?>">
                                            <?php echo htmlspecialchars($ven['vendor_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Row 2: Category, Date, Bill Number -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Category</label>
                            <select class="form-select rounded-3" name="category" id="expenseCategorySelect" data-tour="expense-select-category">
                                <option value="Utilities">Utilities</option>
                                <option value="Rent">Rent</option>
                                <option value="Maintenance">Maintenance</option>
                                <option value="Office Supplies">Office Supplies</option>
                                <option value="Marketing">Marketing</option>
                                <option value="General" selected>General</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Expense Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control rounded-3" name="expense_date" id="expenseDateInput" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Bill / Invoice #</label>
                            <input type="text" class="form-control rounded-3 font-monospace" name="bill_number" id="expenseBillNoInput" placeholder="e.g. INV-2026-089">
                        </div>
                    </div>

                    <!-- Row 3: Payment Method, Workflow Status, Header Amount -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Payment Method</label>
                            <select class="form-select rounded-3" name="payment_method" id="expensePaymentMethodSelect">
                                <option value="cash" selected>Cash (CPV Voucher)</option>
                                <option value="bank">Bank Transfer (BPV Voucher)</option>
                                <option value="cheque">Cheque (BPV Voucher)</option>
                                <option value="online">Online / Card (BPV Voucher)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Approval Status</label>
                            <select class="form-select rounded-3" name="status" id="expenseStatusSelect">
                                <option value="paid" selected>Paid (Immediate Outflow)</option>
                                <option value="approved">Approved (Awaiting Disbursement)</option>
                                <option value="submitted">Submitted (Pending Approval)</option>
                                <option value="draft">Draft</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Header Amount (<?php echo $currency; ?>) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0.01" class="form-control rounded-3 fw-bold text-end" name="amount" id="expenseAmountInput" placeholder="0.00" required data-tour="expense-input-amount">
                            <small class="text-muted d-block text-end" id="amountSyncNotice"></small>
                        </div>
                    </div>

                    <!-- Multi-Item Line Builder (Collapsible / Dynamic) -->
                    <div class="card border rounded-3 mb-3 bg-light-subtle">
                        <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
                            <div class="small fw-bold text-dark">
                                <i class="fas fa-list me-1 text-primary"></i> Multi-Item Bill Breakdown (Optional)
                            </div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1" id="btnAddExpenseLineItem">
                                    <i class="fas fa-plus me-1"></i> Add Item Row
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-1 d-none" id="btnClearLineItems">
                                    Clear Items
                                </button>
                            </div>
                        </div>
                        <div class="card-body p-2 d-none" id="expenseLineItemsContainer">
                            <div class="table-responsive">
                                <table class="table table-sm table-borderless align-middle mb-0" id="expenseLineItemsTable">
                                    <thead>
                                        <tr class="small text-muted text-uppercase">
                                            <th>Item Description <span class="text-danger">*</span></th>
                                            <th class="w-20">Category</th>
                                            <th class="w-15 text-center">Qty</th>
                                            <th class="w-20 text-end">Unit Price</th>
                                            <th class="w-20 text-end">Line Total</th>
                                            <th class="w-5 text-center"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="expenseLineItemsBody">
                                        <!-- Dynamic item rows inserted here -->
                                    </tbody>
                                    <tfoot>
                                        <tr class="border-top fw-bold">
                                            <td colspan="4" class="text-end small">Items Sum:</td>
                                            <td class="text-end text-primary" id="lineItemsSumDisplay"><?php echo $currency; ?> 0.00</td>
                                            <td></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Description & Notes -->
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Notes / Description (Optional)</label>
                        <textarea class="form-control rounded-3" name="description" id="expenseDescInput" rows="2" placeholder="Purchase purpose, receipt notes, or remarks"></textarea>
                    </div>

                    <!-- Auto Post Voucher Toggle -->
                    <div class="mb-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="autoPostVoucherCheck" name="auto_post_voucher" value="1" checked>
                            <label class="form-check-label small fw-bold text-dark" for="autoPostVoucherCheck">
                                Automatically post accounting Daybook voucher (CPV/BPV)
                            </label>
                            <small class="text-muted d-block">Generates balanced accounting ledger entries for this transaction immediately upon saving.</small>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm" id="saveExpenseSubmitBtn">Save Expense Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
