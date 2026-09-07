<?php
/**
 * Modals Partial for Fees & Finance Management
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>

<!-- 1. PAYMENT MODAL -->
<div class="modal fade" id="payModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
            <div class="modal-header border-0 bg-light py-3">
                <h5 class="modal-title fw-bold text-dark"><i class="fas fa-cash-register me-2 text-primary"></i>Collect Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <form method="POST" data-ajax-self="true" data-fees-submit="submit-payment">
                    <input type="hidden" name="action" value="record_payment">
                    <input type="hidden" name="invoice_id" id="payInvId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                    <!-- Student Info Banner -->
                    <div class="p-4 bg-white border-bottom">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center fees-icon-50">
                                <i class="fas fa-user-graduate shadow-sm"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold mb-0 text-dark fees-payment-student" id="payStudentName">—</h6>
                                <div class="small text-muted" id="payStudentMeta">—</div>
                            </div>
                        </div>

                        <div class="row g-2">
                             <div class="col-6 d-flex">
                                <div class="p-3 rounded-4 border bg-light bg-opacity-50 w-100 flex-grow-1">
                                    <small class="text-secondary d-block mb-1 text-uppercase fw-bold fees-field-kicker">Voucher Ref</small>
                                    <span class="fw-bold text-dark d-block fees-break-ref" id="payInvRef">#000</span>
                                </div>
                             </div>
                             <div class="col-6 d-flex">
                                <div class="p-3 rounded-4 border bg-light bg-opacity-50 w-100 flex-grow-1">
                                    <small class="text-secondary d-block mb-1 text-uppercase fw-bold fees-field-kicker">Amount Paid</small>
                                    <span class="fw-bold text-success d-block" id="payAlreadyPaid"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</span>
                                </div>
                             </div>
                        </div>
                    </div>

                    <!-- Payment Inputs -->
                    <div class="p-4 bg-light">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-bold small text-secondary">PAYMENT AMOUNT <span class="text-danger">*</span></label>
                                <div class="input-group input-group-lg shadow-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted fees-pay-prefix"><?php echo INST_CURRENCY_SYMBOL; ?></span>
                                    <input type="number" step="0.01" name="amount" id="payAmount" class="form-control border-start-0 fw-bold fees-pay-input" placeholder="0.00" required>
                                </div>
                                <div class="d-flex justify-content-between mt-2 px-1">
                                    <small class="text-muted">Remaining Balance:</small>
                                    <small class="fw-bold text-danger" id="payOutstanding"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</small>
                                </div>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-bold small text-secondary mb-3">SELECT PAYMENT METHOD</label>
                                <input type="hidden" name="method" id="selectedMethod" value="cash">
                                <div class="method-grid">
                                    <div class="method-card active" data-fees-action="select-method" data-method="cash">
                                        <i class="fas fa-money-bill-wave"></i>
                                        <span>Cash</span>
                                    </div>
                                    <div class="method-card" data-fees-action="select-method" data-method="bank_transfer">
                                        <i class="fas fa-university"></i>
                                        <span>Bank Transfer</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-4">
                        <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 fw-bold shadow-lg fees-submit-wide">
                            <i class="fas fa-check-circle me-2"></i>CONFIRM &amp; RECORD PAYMENT
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- 2. ADD FEE STRUCTURE MODAL -->
<div class="modal fade" id="structModal">
    <div class="modal-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4">
                <h5 class="fw-bold mb-4">Add Fee Structure</h5>
                <form id="structForm" method="POST" data-ajax-self="true">
                    <input type="hidden" name="action" value="save_structure">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                    <div class="mb-3">
                        <label class="form-label">Fee Title</label>
                        <input type="text" name="title" id="structTitle" class="form-control" placeholder="e.g. Monthly Tuition">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount</label>
                        <input type="number" step="0.01" name="amount" id="structAmount" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Frequency</label>
                        <select name="frequency" class="form-select">
                            <option value="monthly">Monthly</option>
                            <option value="yearly">Yearly</option>
                            <option value="one_time">One-Time</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Assign to Department / Program</label>
                        <select name="department_technology" class="form-select">
                            <option value="">All Departments &amp; Programs</option>
                            <?php foreach ($departments as $dept): ?>
                                <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                    <option value="<?php echo $dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                    <?php foreach (($dept['programs'] ?? []) as $prog): ?>
                                        <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>">
                                            <?php echo htmlspecialchars($prog['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Defaults to all students if left empty.</div>
                    </div>
                    <button type="button" data-fees-action="submit-structure-manual" class="btn btn-primary w-100 rounded-pill">Save Structure</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- 3. EDIT FEE STRUCTURE MODAL -->
<div class="modal fade" id="editStructModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="fas fa-pen me-2 text-primary"></i>Edit Fee Type</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form id="editStructForm" method="POST" data-ajax-self="true">
                    <input type="hidden" name="action" value="update_structure">
                    <input type="hidden" name="id" id="editStructId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-bold small text-secondary">FEE TITLE <span class="text-danger">*</span></label>
                            <input type="text" name="title" id="editStructTitle" class="form-control rounded-3 border-0 bg-light fw-bold" maxlength="255">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold small text-secondary">AMOUNT <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" name="amount" id="editStructAmount" class="form-control rounded-3 border-0 bg-light fw-bold">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold small text-secondary">FREQUENCY</label>
                            <select name="frequency" id="editStructFreq" class="form-select rounded-3 border-0 bg-light fw-bold">
                                <option value="monthly">Monthly</option>
                                <option value="yearly">Yearly</option>
                                <option value="one_time">One-Time</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold small text-secondary">CATEGORY</label>
                            <input type="text" name="category" id="editStructCategory" class="form-control rounded-3 border-0 bg-light" placeholder="e.g. Tuition, Admission" maxlength="100">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold small text-secondary">ASSIGN TO</label>
                            <select name="department_technology" id="editStructDeptTech" class="form-select rounded-3 border-0 bg-light">
                                <option value="">All Depts &amp; Programs</option>
                                <?php foreach ($departments as $dept): ?>
                                    <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                        <option value="<?php echo $dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                        <?php foreach (($dept['programs'] ?? []) as $prog): ?>
                                            <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>"><?php echo htmlspecialchars($prog['name']); ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold small text-secondary">DESCRIPTION (Optional)</label>
                            <input type="text" name="description" id="editStructDesc" class="form-control rounded-3 border-0 bg-light" placeholder="Short note for admin reference" maxlength="500">
                        </div>
                    </div>
                    <button type="button" data-fees-action="submit-edit-structure" class="btn btn-primary w-100 rounded-pill mt-4 py-2 fw-bold">
                        <i class="fas fa-save me-2"></i>Save Changes
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- 4. FEE PLAN MODAL -->
<div class="modal fade" id="planModal">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 bg-light py-3">
                <h5 class="modal-title fw-bold" id="planModalTitle"><i class="fas fa-layer-group me-2 text-primary"></i>Create Fee Plan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form id="planForm" method="POST" data-ajax-self="true">
                    <input type="hidden" name="action" value="save_plan">
                    <input type="hidden" name="plan_id" id="planId" value="0">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                    <div class="row g-3 mb-4">
                        <div class="col-md-7">
                            <label class="form-label fw-bold small text-secondary">PLAN NAME <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="planName" class="form-control rounded-3 border-0 bg-light fw-bold" placeholder="e.g. Regular Admissions 2026, Monthly Fee - CS" required maxlength="255">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-bold small text-secondary">PLAN TYPE</label>
                            <select name="plan_type" id="planType" class="form-select rounded-3 border-0 bg-light fw-bold">
                                <option value="admission">🚪 Admission</option>
                                <option value="tuition">🎓 Tuition</option>
                                <option value="monthly">📅 Monthly</option>
                                <option value="scholarship">⭐ Scholarship</option>
                                <option value="supplementary">📄 Supplementary Exam</option>
                                <option value="custom">🏷️ Custom</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-secondary">ASSIGN TO DEPT / PROGRAM</label>
                            <select name="department_technology" id="planDeptTech" class="form-select rounded-3 border-0 bg-light">
                                <option value="">All Departments &amp; Programs</option>
                                <?php foreach ($departments as $dept): ?>
                                    <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                        <option value="<?php echo $dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                        <?php foreach (($dept['programs'] ?? []) as $prog): ?>
                                            <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>"><?php echo htmlspecialchars($prog['name']); ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-secondary">APPLIES TO CLASS (Optional)</label>
                            <select name="applies_to_class" id="planClass" class="form-select rounded-3 border-0 bg-light">
                                <option value="">All Classes</option>
                                <?php foreach ($class_list as $cls): ?>
                                    <option value="<?php echo htmlspecialchars($cls); ?>"><?php echo htmlspecialchars($cls); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold small text-secondary">DESCRIPTION (Optional)</label>
                            <input type="text" name="description" id="planDesc" class="form-control rounded-3 border-0 bg-light" placeholder="Short description for admin reference" maxlength="500">
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="fw-bold text-dark mb-0">Fee Line Items <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-fees-action="add-plan-item">
                            <i class="fas fa-plus me-1"></i>Add Item
                        </button>
                    </div>

                    <div class="rounded-4 overflow-hidden border fees-plan-editor-box">
                        <div class="d-flex align-items-center px-3 py-2 fw-bold small text-uppercase text-muted fees-plan-editor-head">
                            <div class="plan-item-label-cell">Fee Item Label</div>
                            <div class="plan-item-amount-cell">Amount (<?php echo INST_CURRENCY_CODE; ?>)</div>
                            <div class="plan-item-notes-cell">Schedule</div>
                            <div class="plan-item-notes-cell">Notes</div>
                            <div class="plan-item-required-cell">Required</div>
                            <div class="plan-item-remove-cell"></div>
                        </div>
                        <div id="planItemsContainer"></div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top">
                        <span class="fw-bold text-dark">Total: <span id="planTotal" class="text-primary"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</span></span>
                        <button type="button" data-fees-action="submit-plan-form" class="btn btn-primary rounded-pill px-5 fw-bold">
                            <i class="fas fa-save me-2"></i>Save Plan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- 5. BULK GENERATE INVOICES MODAL -->
<div class="modal fade" id="bulkModal">
    <div class="modal-dialog">
        <div class="modal-content border-0 rounded-4">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Bulk Generate Invoices</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="bulkForm" method="POST" data-ajax-self="true" data-fees-submit="submit-bulk-gen">
                    <input type="hidden" name="action" value="bulk_generate">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div class="mb-3">
                        <label class="form-label">Fee Structure</label>
                        <select class="form-select" name="structure_id" required>
                            <option value="">Select Fee Type...</option>
                            <?php foreach ($structures as $st): ?>
                                <option value="<?php echo $st['id']; ?>" data-amount="<?php echo $st['amount']; ?>">
                                    <?php echo htmlspecialchars($st['title']); ?> (<?php echo INST_CURRENCY_SYMBOL; ?> <?php echo $st['amount']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Target Class</label>
                        <select class="form-select" name="target_class" required>
                            <option value="All">All Classes</option>
                            <?php foreach ($class_list as $cls): ?>
                                <option value="<?php echo htmlspecialchars($cls); ?>"><?php echo htmlspecialchars($cls); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Target Department / Program</label>
                        <select name="target_dept_tech" class="form-select">
                            <option value="">All Departments &amp; Programs</option>
                            <?php foreach ($departments as $dept): ?>
                                <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                    <option value="<?php echo $dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                    <?php foreach (($dept['programs'] ?? []) as $prog): ?>
                                        <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>">
                                            <?php echo htmlspecialchars($prog['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Due Date</label>
                        <input type="date" class="form-control" name="due_date" required value="<?php echo date('Y-m-d', strtotime('+10 days')); ?>">
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill">Generate Invoices</button>
                    <div id="bulkMsg" class="mt-2 text-center small"></div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- 6. CREATE SINGLE INVOICE MODAL -->
<div class="modal fade" id="createInvoiceModal">
    <div class="modal-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Create Single Invoice</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form method="POST" data-ajax-self="true" data-fees-submit="submit-create-invoice">
                    <input type="hidden" name="action" value="create_invoice">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                    <div class="mb-3">
                        <label class="form-label">Select Student</label>
                        <div class="position-relative">
                            <input type="text" id="stdSearchInput" class="form-control" placeholder="Type Student Name or Roll No..." autocomplete="off">
                            <input type="hidden" name="student_id" id="hiddenStudentId" required>

                            <div id="stdDropdown" class="card position-absolute w-100 shadow-lg border-0 mt-1 d-none fees-student-dropdown">
                                <ul class="list-group list-group-flush small" id="stdMatchList"></ul>
                            </div>
                        </div>
                        <div class="form-text">Type to search active students.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Fee Type (Optional)</label>
                        <select class="form-select" id="feeTypeSelect">
                            <option value="">-- Manual Entry --</option>
                            <?php foreach ($structures as $st): ?>
                                <option value="<?php echo $st['id']; ?>"
                                        data-title="<?php echo htmlspecialchars($st['title']); ?>"
                                        data-amount="<?php echo $st['amount']; ?>">
                                    <?php echo htmlspecialchars($st['title']); ?> (<?php echo INST_CURRENCY_SYMBOL; ?> <?php echo $st['amount']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Title</label>
                        <input type="text" name="title" class="form-control" placeholder="e.g. Fine, Late Fee, Lab Charge" required data-fees-input="reset-fee-dropdown">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label">Amount (<?php echo INST_CURRENCY_CODE; ?>)</label>
                            <input type="number" step="0.01" name="amount" placeholder="1000" class="form-control" required data-fees-input="reset-fee-dropdown">
                        </div>
                        <div class="col-6">
                            <label class="form-label">Due Date</label>
                            <input type="date" name="due_date" class="form-control" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill">Create Invoice</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- 7. VOUCHER REF LOOKUP MODAL -->
<div class="modal fade" id="voucherRefModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Collect by Voucher ID</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-secondary small mb-4">Enter the Voucher ID (e.g. #210) or Consumer Number to record a payment.</p>
                <form method="POST" data-ajax-self="true" data-fees-submit="find-invoice-by-ref">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Voucher ID / Consumer #</label>
                        <input type="text" id="voucherRefInput" class="form-control form-control-lg rounded-pill px-4" placeholder="Enter here..." required>
                    </div>
                    <button type="submit" class="btn btn-success w-100 rounded-pill py-2 fw-bold" id="findVoucherBtn">
                        Find &amp; Collect
                    </button>
                    <div id="voucherLookupMsg" class="mt-3 text-center small fw-bold"></div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- 8. CLONE PLAN MODAL -->
<div class="modal fade" id="clonePlanModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center me-2 fees-icon-40"><i class="fas fa-copy"></i></div>
                <h5 class="modal-title fw-bold">Clone Fee Plan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-secondary small mb-4">Create a version of this plan for a different session. All line items will be copied.</p>
                <form id="clonePlanForm" method="POST" data-ajax-self="true" data-fees-submit="submit-clone-plan">
                    <input type="hidden" name="action" value="clone_fee_plan">
                    <input type="hidden" name="source_id" id="cloneSourceId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Source Plan</label>
                        <input type="text" id="cloneSourceName" class="form-control bg-light" readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-primary">New Plan Name (Cohort Specific)</label>
                        <input type="text" name="new_name" id="cloneNewName" class="form-control" placeholder="e.g. D.A.E - Cohort 2026" required>
                        <div class="form-text small">Recommendation: Include the target year/session in the name.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label small fw-bold">Target Academic Session</label>
                        <select name="target_session_id" class="form-select fw-bold" required>
                            <option value="">-- Select Session --</option>
                            <?php foreach ($sessions as $s): ?>
                                <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 fw-bold shadow-sm">Confirm &amp; Clone Plan</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- 9. SPLIT INVOICE MODAL -->
<div class="modal fade" id="splitModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4 text-center">
                <div class="bg-info bg-opacity-10 text-info rounded-circle d-inline-flex align-items-center justify-content-center mb-3 fees-icon-60">
                    <i class="fas fa-calendar-alt fs-4"></i>
                </div>
                <h5 class="fw-bold mb-2">Split Invoice</h5>
                <p class="text-muted small mb-3">Customize the due date for each installment.</p>

                <form id="splitForm" method="POST" data-ajax-self="true" data-fees-submit="submit-split">
                    <input type="hidden" name="action" value="split_invoice">
                    <input type="hidden" name="invoice_id" id="splitInvId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                    <div class="row g-2 mb-3">
                        <div class="col-8">
                             <label class="form-label small fw-bold text-muted text-start d-block">Number of Installments</label>
                             <select name="parts" id="splitParts" class="form-select fw-bold">
                                <option value="2">2 Installments</option>
                                <option value="3">3 Installments</option>
                                <option value="4">4 Installments</option>
                                <option value="5">5 Installments</option>
                                <option value="6">6 Installments</option>
                                <option value="7">7 Installments</option>
                                <option value="8">8 Installments</option>
                                <option value="9">9 Installments</option>
                                <option value="10">10 Installments</option>
                                <option value="11">11 Installments</option>
                                <option value="12">12 Installments</option>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-bold text-muted text-start d-block">Total</label>
                            <div class="form-control bg-light fw-bold text-dark border-0" id="splitTotalDisplay">0</div>
                        </div>
                    </div>

                    <div class="text-start mb-2">
                         <label class="form-label small fw-bold text-secondary">Installment Schedule</label>
                    </div>

                    <div id="datesContainer" class="bg-light rounded-3 p-3 mb-4 fees-dates-container"></div>

                    <button type="submit" class="btn btn-info w-100 rounded-pill text-white fw-bold">Confirm &amp; Split</button>
                    <button type="button" class="btn btn-light w-100 rounded-pill mt-2 text-muted" data-bs-dismiss="modal">Cancel</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- 10. DISCOUNT MODAL -->
<div class="modal fade" id="discountModal">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 rounded-4 shadow-lg">
             <div class="modal-body p-4 text-center">
                <div class="bg-warning bg-opacity-10 text-warning rounded-circle d-inline-flex align-items-center justify-content-center mb-3 fees-icon-60">
                    <i class="fas fa-percent fs-4"></i>
                </div>
                <h5 class="fw-bold mb-2">Apply Discount</h5>
                <p class="text-muted small mb-3">Reduce the invoice amount. This cannot be reversed easily.</p>

                <form method="POST" data-ajax-self="true" data-fees-submit="submit-discount">
                    <input type="hidden" name="action" value="apply_discount">
                    <input type="hidden" name="invoice_id" id="discInvId">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-start d-block">Discount Amount (<?php echo INST_CURRENCY_CODE; ?>)</label>
                        <input type="number" step="0.01" name="discount_amount" class="form-control fw-bold text-center" placeholder="e.g. 500" required>
                    </div>
                     <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-start d-block">Reason</label>
                        <input type="text" name="discount_reason" class="form-control" placeholder="e.g. Scholarship, Staff Child" required>
                    </div>

                    <button type="submit" class="btn btn-warning w-100 rounded-pill text-dark fw-bold">Apply Discount</button>
                    <button type="button" class="btn btn-light w-100 rounded-pill mt-2 text-muted" data-bs-dismiss="modal">Cancel</button>
                </form>
             </div>
        </div>
    </div>
</div>

<!-- 11. LATE FEE SCANNER MODAL -->
<div class="modal fade" id="scannerModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4">
                <div class="text-center mb-4">
                    <div class="bg-dark bg-opacity-10 text-dark rounded-circle d-inline-flex align-items-center justify-content-center mb-3 fees-icon-60">
                        <i class="fas fa-clock fa-2x"></i>
                    </div>
                    <h5 class="fw-bold">Late Fee Scanner</h5>
                    <p class="text-muted small">Find overdue invoices and apply a one-time penalty.</p>
                </div>

                <div id="scanResult" class="d-none">
                    <div class="alert alert-warning border-0 d-flex align-items-center gap-3">
                        <i class="fas fa-exclamation-triangle fs-4"></i>
                        <div>
                            <h6 class="fw-bold mb-0"><span id="lateCount">0</span> Invoices Overdue</h6>
                            <small>Total Pending Volume: <?php echo INST_CURRENCY_SYMBOL; ?> <span id="lateVol">0</span></small>
                        </div>
                    </div>

                    <div class="card bg-light border-0 rounded-4 mb-4">
                        <div class="card-body p-3">
                            <h6 class="fw-bold small mb-2 text-uppercase text-secondary">Policy Applied:</h6>
                            <div class="d-flex justify-content-between">
                                <span class="small">Penalty Rate:</span>
                                <span class="fw-bold small"><?php echo ($sms_settings['late_fee_type'] === 'percentage' ? ($sms_settings['late_fee_value'] ?? 0).'%' : INST_CURRENCY_SYMBOL.' '.($sms_settings['late_fee_value'] ?? 0)); ?></span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="small">Grace Period:</span>
                                <span class="fw-bold small"><?php echo intval($sms_settings['late_fee_grace_days'] ?? 0); ?> Days</span>
                            </div>
                        </div>
                    </div>

                    <form method="POST" data-ajax-self="true" data-fees-submit="submit-late-fee">
                        <input type="hidden" name="action" value="apply_late_fees">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <button type="submit" class="btn btn-dark w-100 rounded-pill py-3 fw-bold shadow-sm">Process Automatic Late Fees</button>
                        <div class="text-center mt-2">
                           <small class="text-muted fees-small-note">System will apply penalties to all overdue invoices listed above.</small>
                        </div>
                    </form>
                </div>

                <div id="scanLoading" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-2 small text-muted">Scanning records...</p>
                </div>

                <div id="scanZero" class="d-none text-center py-3">
                    <i class="fas fa-check-circle text-success fa-3x mb-3"></i>
                    <h6 class="fw-bold">All Good!</h6>
                    <p class="text-muted small">No overdue invoices found requiring action.</p>
                    <button class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 12. STUDENT LEDGER MODAL -->
<div class="modal fade" id="ledgerModal">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
             <div class="modal-header bg-white border-bottom py-4 px-4">
                 <div class="d-flex align-items-center gap-3">
                     <div class="bg-light rounded-circle d-flex align-items-center justify-content-center fees-icon-50">
                         <i class="fas fa-user-graduate text-secondary fs-4"></i>
                     </div>
                     <div>
                         <h5 class="modal-title fw-bold mb-0 text-dark" id="ledgerStudentName">Account Statement</h5>
                         <span class="small text-muted" id="ledgerStudentMeta">Student Financial Ledger</span>
                     </div>
                 </div>
                 <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
             </div>
             <div class="modal-body p-0">
                 <div class="p-4 border-bottom bg-white">
                     <div class="row g-4">
                         <div class="col-md-4">
                             <div class="ps-3 border-start border-3 border-secondary">
                                 <div class="small text-muted fw-bold text-uppercase mb-1 fees-summary-kicker">Total Billed</div>
                                 <div class="h4 fw-bold mb-0 text-dark" id="lgTotalBilled"><?php echo INST_CURRENCY_CODE; ?> 0</div>
                             </div>
                         </div>
                         <div class="col-md-4">
                             <div class="ps-3 border-start border-3 border-success">
                                 <div class="small text-muted fw-bold text-uppercase mb-1 fees-summary-kicker">Paid Amount</div>
                                 <div class="h4 fw-bold text-success mb-0" id="lgTotalPaid"><?php echo INST_CURRENCY_CODE; ?> 0</div>
                             </div>
                         </div>
                         <div class="col-md-4">
                             <div class="ps-3 border-start border-3 border-danger">
                                 <div class="small text-muted fw-bold text-uppercase mb-1 fees-summary-kicker">Balance Due</div>
                                 <div class="h4 fw-bold text-danger mb-0" id="lgBalance"><?php echo INST_CURRENCY_CODE; ?> 0</div>
                             </div>
                         </div>
                     </div>
                 </div>

                  <div class="px-4 border-bottom bg-light">
                      <ul class="nav nav-pills nav-justified gap-2 py-3" id="ledgerTabs" role="tablist">
                          <li class="nav-item"><button class="nav-link active rounded-pill small fw-bold text-uppercase" data-bs-toggle="tab" data-bs-target="#tab-invoices" role="tab">All Invoices</button></li>
                          <li class="nav-item"><button class="nav-link rounded-pill small fw-bold text-uppercase" data-bs-toggle="tab" data-bs-target="#tab-payments" role="tab">Payment History</button></li>
                      </ul>
                  </div>

                  <div class="tab-content" id="ledgerTabContent">
                      <div class="tab-pane fade show active" id="tab-invoices" role="tabpanel">
                          <div class="p-4 bg-white">
                              <div class="table-responsive">
                                  <table class="table table-sm table-hover align-middle border-0">
                                      <thead class="text-secondary small fw-bold text-uppercase fees-table-head">
                                          <tr>
                                              <th class="py-3 ps-3">Date</th>
                                              <th class="py-3">Title</th>
                                              <th class="py-3 text-end">Billed</th>
                                              <th class="py-3 text-end">Discount</th>
                                              <th class="py-3 text-end">Paid</th>
                                              <th class="py-3 text-center pe-3">Status</th>
                                          </tr>
                                      </thead>
                                      <tbody id="ledgerTableBody"></tbody>
                                  </table>
                              </div>
                          </div>
                      </div>

                      <div class="tab-pane fade" id="tab-payments" role="tabpanel">
                          <div class="p-4 bg-white">
                              <div class="table-responsive">
                                  <table class="table table-sm table-hover align-middle border-0">
                                      <thead class="text-secondary small fw-bold text-uppercase fees-table-head">
                                          <tr>
                                              <th class="py-3 ps-3">Date/Time</th>
                                              <th class="py-3">Invoice Ref</th>
                                              <th class="py-3">Method</th>
                                              <th class="py-3 text-end pe-3">Amount</th>
                                          </tr>
                                      </thead>
                                      <tbody id="ledgerPaymentBody"></tbody>
                                  </table>
                              </div>
                          </div>
                      </div>
                  </div>
             </div>
             <div class="modal-footer bg-white border-top py-3">
                 <button class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                 <button type="button" class="btn btn-primary rounded-pill px-4" data-fees-action="print-ledger">
                    <i class="fas fa-print me-2"></i>Print Ledger
                 </button>
             </div>
        </div>
    </div>
</div>

<!-- 13. RECORD EXPENSE MODAL -->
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
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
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
                        <label class="form-label small fw-bold">Amount (<?php echo INST_CURRENCY_SYMBOL; ?>)</label>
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

<!-- 14. BATCH EMAIL PROGRESS MODAL -->
<div class="modal fade" id="emailProgressModal" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4 text-center">
                <div class="mb-3">
                    <i class="fas fa-paper-plane text-primary fa-3x animate-bounce"></i>
                </div>
                <h5 class="fw-bold">Sending Notifications</h5>
                <p class="text-muted small mb-4">Please keep this window open while we notify students in batches.</p>

                <div class="progress rounded-pill mb-3 fees-email-progress-track">
                    <div id="emailProgressBar" class="progress-bar progress-bar-striped progress-bar-animated fees-email-progress-bar" data-progress="0"></div>
                </div>

                <div class="d-flex justify-content-between small fw-bold text-muted mb-4">
                    <span>Processed: <span id="emailSentCount">0</span>/<span id="emailTotalCount">0</span></span>
                    <span id="emailPercent">0%</span>
                </div>

                <button id="closeEmailBtn" type="button" class="btn btn-light w-100 rounded-pill d-none" data-bs-dismiss="modal" data-fees-action="load-module" data-module="fees.php">Done &amp; Close</button>
            </div>
        </div>
    </div>
</div>

<!-- 15. BANK SCROLL UPLOAD MODAL -->
<div class="modal fade" id="uploadBankScrollModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 pb-0 px-4 pt-4">
                <div class="d-flex align-items-center gap-2">
                    <div class="p-2 rounded-circle bg-primary bg-opacity-10 text-primary">
                        <i class="fas fa-file-csv fa-lg"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0">Upload Bank Statement Scroll</h5>
                        <p class="text-muted small mb-0">Staged scan against student fee invoices without premature mutation</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form id="bankScrollUploadForm" method="POST" enctype="multipart/form-data" data-ajax-self="true" data-fees-submit="upload-bank-scroll">
                    <input type="hidden" name="action" value="upload_bank_scroll">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Bank Name (Optional)</label>
                        <input type="text" class="form-control rounded-3" name="bank_name" placeholder="e.g. HBL, Meezan Bank, Main Campus Bank">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Statement / Deposit Date (Optional)</label>
                        <input type="date" class="form-control rounded-3" name="statement_date" value="<?= date('Y-m-d') ?>">
                        <div class="form-text small">Used as fallback if individual rows do not contain a date column.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label small fw-bold">Bank Scroll File (CSV) <span class="text-danger">*</span></label>
                        <input type="file" class="form-control rounded-3" name="scroll_file" accept=".csv" required>
                        <div class="form-text small">Standard comma-separated file (.csv). Max 10MB.</div>
                    </div>

                    <div class="p-3 bg-light rounded-3 mb-4">
                        <div class="fw-bold small mb-1"><i class="fas fa-info-circle text-primary me-1"></i>Supported Header Aliases</div>
                        <ul class="small text-muted mb-0 ps-3">
                            <li><strong>Reference:</strong> <code>consumer_number</code>, <code>challan_no</code>, <code>reference_no</code>, <code>voucher_no</code>, <code>ref</code></li>
                            <li><strong>Amount:</strong> <code>amount</code>, <code>paid_amount</code>, <code>trans_amount</code>, <code>deposit_amount</code></li>
                            <li><strong>Date:</strong> <code>date</code>, <code>paid_date</code>, <code>transaction_date</code>, <code>value_date</code></li>
                        </ul>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4" id="btnSubmitBankScroll">
                            <i class="fas fa-cloud-upload-alt me-1"></i>Upload &amp; Scan Scroll
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
