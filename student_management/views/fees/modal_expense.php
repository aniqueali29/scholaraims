<?php
/**
 * Record Expense Modal Partial
 * Part of ScholarAIMS Finance & Expense Management
 */
?>
<!-- RECORD EXPENSE MODAL -->
<div class="modal fade" id="expenseModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 bg-light py-3">
                <h5 class="modal-title fw-bold text-dark"><i class="fas fa-receipt me-2 text-primary"></i>Record New Expense</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form method="POST" data-ajax-self="true" data-fees-submit="record-expense">
                    <input type="hidden" name="action" value="add_expense">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Expense Title</label>
                        <input type="text" class="form-control rounded-3" name="title" placeholder="e.g. Electricity Bill" required>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Category</label>
                            <select class="form-select rounded-3" name="category">
                                <option value="Utility">Utility</option>
                                <option value="Rent">Rent</option>
                                <option value="Maintenance">Maintenance</option>
                                <option value="Office Supplies">Office Supplies</option>
                                <option value="Marketing">Marketing</option>
                                <option value="Other" selected>Other</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Date</label>
                            <input type="date" class="form-control rounded-3" name="expense_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Amount (<?php echo defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'; ?>)</label>
                        <input type="number" step="0.01" class="form-control rounded-3 fw-bold" name="amount" placeholder="0.00" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-bold">Description (Optional)</label>
                        <textarea class="form-control rounded-3" name="description" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm">Save Expense Record</button>
                </form>
            </div>
        </div>
    </div>
</div>
