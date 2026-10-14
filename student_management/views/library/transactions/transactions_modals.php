<?php
/**
 * View Partial: Library Transactions Modals (Issue, Return, Lost)
 */
?>

<!-- 1. ISSUE BOOK MODAL -->
<div class="modal fade" id="issueBookModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="ti ti-book-upload text-primary"></i> Issue / Checkout Book
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="issueBookForm" method="POST" data-ajax-self>
                <input type="hidden" name="action" value="issue_book">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark">Select Book to Issue *</label>
                            <select name="book_id" id="issue_book_id" class="form-select js-select2-library" data-placeholder="Type to search book by title, author, rack..." required>
                                <option value=""></option>
                                <?php foreach ($available_books as $bk): ?>
                                    <option value="<?= $bk['id'] ?>" <?= ($bk['available_qty'] <= 0) ? 'disabled' : '' ?>>
                                        <?= htmlspecialchars($bk['title'] ?? '') ?> (<?= htmlspecialchars($bk['author'] ?: 'Unknown Author') ?>) - <?= $bk['available_qty'] ?> in stock <?= !empty($bk['location_rack']) ? '[' . htmlspecialchars($bk['location_rack']) . ']' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Borrower Type *</label>
                            <select name="borrower_type" id="issue_borrower_type" class="form-select" required>
                                <option value="student">Student</option>
                                <option value="staff">Staff / Faculty</option>
                            </select>
                        </div>

                        <!-- Student Selector -->
                        <div class="col-md-8 js-borrower-student-box">
                            <label class="form-label small fw-bold text-dark">Select Student *</label>
                            <select name="student_id" id="issue_student_id" class="form-select js-select2-library" data-placeholder="Type to search student by name, roll no, department...">
                                <option value=""></option>
                                <?php foreach ($borrowers['students'] as $st): ?>
                                    <option value="<?= $st['id'] ?>">
                                        <?= htmlspecialchars($st['name'] ?? '') ?> (Roll: <?= htmlspecialchars($st['roll_no'] ?? '') ?>) <?= !empty($st['dept_name']) ? ' - ' . htmlspecialchars($st['dept_name']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Staff Selector -->
                        <div class="col-md-8 js-borrower-staff-box" style="display: none;">
                            <label class="form-label small fw-bold text-dark">Select Staff Member *</label>
                            <select name="staff_id" id="issue_staff_id" class="form-select js-select2-library" data-placeholder="Type to search staff by name, role, email...">
                                <option value=""></option>
                                <?php foreach ($borrowers['staff'] as $sf): ?>
                                    <option value="<?= $sf['id'] ?>">
                                        <?= htmlspecialchars($sf['name'] ?? '') ?> (<?= htmlspecialchars(ucfirst($sf['role'] ?? 'staff')) ?>) - <?= htmlspecialchars($sf['email'] ?? '') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Issue Date</label>
                            <input type="date" name="issue_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Return Due Date *</label>
                            <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required>
                            <div class="form-text text-muted small">Default loan period is 14 days.</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-bold px-4" id="saveIssueBookBtn">
                        <i class="ti ti-check me-1"></i> Confirm Checkout
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 2. RETURN BOOK MODAL -->
<div class="modal fade" id="returnBookModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="ti ti-check text-success"></i> Return Book & Fine Settlement
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="returnBookForm" method="POST" data-ajax-self>
                <input type="hidden" name="action" value="return_book">
                <input type="hidden" name="id" id="return_tx_id">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                
                <div class="modal-body p-4">
                    <div class="p-3 bg-light rounded-3 mb-3">
                        <div class="fw-bold text-dark fs-6 mb-1" id="return_book_title"></div>
                        <div class="text-muted small">Borrower: <strong id="return_borrower_name" class="text-dark"></strong></div>
                        <div class="text-muted small">Due Date: <span id="return_due_date" class="fw-semibold"></span></div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Return Date</label>
                            <input type="date" name="return_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Late Fine (PKR)</label>
                            <input type="number" step="0.01" name="fine_amount" id="return_fine_amount" class="form-control" value="0.00">
                        </div>
                    </div>

                    <div id="overdueWarningBox" class="alert alert-warning py-2 px-3 small mt-3 mb-0" style="display: none;">
                        <i class="ti ti-alert-triangle me-1"></i> <span id="overdueWarningText"></span>
                    </div>
                    <div class="form-text extra-small text-muted mt-2">
                        <i class="ti ti-receipt me-1 text-primary"></i> For student borrowers, late fines are automatically billed to an unpaid fee invoice in Finance.
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light fw-bold rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success fw-bold rounded-pill px-4" id="saveReturnBookBtn">
                        <i class="ti ti-check me-1"></i> Process Return
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 3. MARK LOST / REPORT DAMAGE MODAL -->
<div class="modal fade" id="markLostModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold text-danger d-flex align-items-center gap-2">
                    <i class="ti ti-ban"></i> Report Book Lost / Damaged
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="markLostForm" method="POST" data-ajax-self>
                <input type="hidden" name="action" id="lost_form_action" value="mark_lost">
                <input type="hidden" name="id" id="lost_tx_id">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                <div class="modal-body p-4">
                    <div class="p-3 bg-light rounded-3 mb-3 border">
                        <div class="fw-bold text-dark fs-6 mb-1" id="lost_book_title">—</div>
                        <div class="text-muted small">Borrower: <strong id="lost_borrower_name" class="text-dark">—</strong></div>
                        <div class="text-muted small" id="lost_catalog_price_line" style="display: none;">Catalog Unit Price: <strong id="lost_catalog_price_val" class="text-dark">Rs. 0.00</strong></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Condition / Reason</label>
                        <select name="condition_mode" id="lost_condition_mode" class="form-select rounded-3">
                            <option value="irreparable" selected>Lost by Patron (Write-off catalog copy & bill replacement)</option>
                            <option value="irreparable">Damaged Beyond Repair (Write-off copy & bill replacement)</option>
                            <option value="repairable">Minor / Repairable Damage (Return copy to stock & bill damage fine)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark d-flex justify-content-between align-items-center">
                            <span>Penalty / Replacement Fee (PKR)</span>
                            <span class="text-muted extra-small" id="lost_suggested_price_badge"></span>
                        </label>
                        <input type="number" step="0.01" name="lost_penalty_fee" id="lost_penalty_fee_input" class="form-control rounded-3" placeholder="e.g. 1500.00" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Incident / Damage Notes</label>
                        <textarea name="notes" id="lost_notes_input" class="form-control rounded-3" rows="2" placeholder="Describe damage condition or loss circumstance (optional)..."></textarea>
                    </div>

                    <div class="alert alert-info py-2 px-3 small mb-0 rounded-3" id="lost_invoice_alert">
                        <i class="ti ti-file-invoice me-1"></i>
                        <span id="lost_invoice_notice">For student borrowers, an official receivable fee invoice will be automatically generated.</span>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light fw-bold rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger fw-bold rounded-pill px-4" id="saveMarkLostBtn">
                        <i class="ti ti-ban me-1"></i> Confirm & Bill
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 3. RENEW BOOK MODAL -->
<div class="modal fade" id="renewBookModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="ti ti-refresh text-primary"></i> Renew Book Loan
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="renewBookForm" method="POST" data-ajax-self>
                <input type="hidden" name="action" value="renew_book">
                <input type="hidden" name="id" id="renew_tx_id">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                <div class="modal-body p-4">
                    <div class="p-3 bg-light rounded-3 mb-3">
                        <div class="fw-bold text-dark fs-6 mb-1" id="renew_book_title"></div>
                        <div class="text-muted small">Borrower: <strong id="renew_borrower_name" class="text-dark"></strong></div>
                        <div class="text-muted small">Current Due Date: <span id="renew_current_due_date" class="fw-semibold text-primary"></span></div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark">Extend Loan Period *</label>
                            <select name="extension_days" id="renew_extension_days" class="form-select" required>
                                <option value="7">+7 Days</option>
                                <option value="14" selected>+14 Days (Standard)</option>
                                <option value="21">+21 Days</option>
                                <option value="30">+30 Days (One Month)</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark">Renewal Note (Optional)</label>
                            <textarea name="notes" id="renew_notes" class="form-control rounded-3" rows="2" placeholder="Reason for extension..."></textarea>
                        </div>
                    </div>

                    <div id="renewOverdueWarningBox" class="alert alert-warning py-2 px-3 small mt-3 mb-0" style="display: none;">
                        <i class="ti ti-alert-triangle me-1"></i> <span id="renewOverdueWarningText"></span>
                    </div>

                    <div class="col-12 mt-3" id="renewFineInputRow" style="display: none;">
                        <label class="form-label small fw-bold text-dark">Accrued Overdue Late Fine (PKR)</label>
                        <input type="number" step="0.01" name="fine_amount" id="renew_fine_amount" class="form-control" value="0.00">
                        <div class="form-text extra-small text-muted">
                            <i class="ti ti-receipt me-1 text-primary"></i> For student borrowers, overdue late fines are billed to an official fee invoice upon renewal.
                        </div>
                    </div>

                    <div class="alert alert-info py-2 px-3 small mt-3 mb-0 rounded-3">
                        <i class="ti ti-info-circle me-1"></i>
                        Renewals will extend the due date and verify no other borrower has reserved this book.
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-bold px-4" id="saveRenewBookBtn">
                        <i class="ti ti-refresh me-1"></i> Confirm Renewal
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 4. SCANNER WORKSTATION MODAL -->
<?php require_once __DIR__ . '/scanner_desk_modal.php'; ?>

