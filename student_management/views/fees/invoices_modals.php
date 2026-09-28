<?php
/**
 * ScholarAIMS - Invoices Modals Partial
 */
if (!defined('CSP_NONCE')) exit;
$defaultPaymentMethod = array_key_first($paymentMethods ?? []) ?: 'cash';
?>
<!-- Payment Modal -->
<div class="modal fade" id="payModal" tabindex="-1" aria-hidden="true" data-tour="inv-modal-pay">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable payment-modal-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden payment-modal">
            <div class="modal-header border-0 payment-modal-header">
                <h5 class="modal-title fw-bold text-dark"><i class="fas fa-cash-register me-2 text-primary"></i>Collect Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" data-tour="inv-modal-pay-close"></button>
            </div>
            <div class="modal-body p-0 payment-modal-body">
                <form id="recordPaymentForm" method="POST" data-ajax-self="true" data-fee-submit="submit-payment">
                    <input type="hidden" name="action" value="record_payment">
                    <input type="hidden" name="invoice_id" id="payInvId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="payment-modal-top">
                        <div class="payment-student-strip">
                            <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center pay-avatar-badge">
                                <i class="fas fa-user-graduate"></i>
                            </div>
                            <div class="payment-student-copy">
                                <h6 class="fw-bold mb-0 text-dark pay-student-name" id="payStudentName">—</h6>
                                <div class="small text-muted" id="payStudentMeta">—</div>
                            </div>
                        </div>
                        <div class="payment-summary-grid">
                            <div class="d-flex">
                                <div class="payment-summary-tile w-100">
                                    <small class="text-secondary d-block mb-1 text-uppercase fw-bold pay-meta-label">Voucher Ref</small>
                                    <span class="fw-bold text-dark d-block" id="payInvRef">#000</span>
                                </div>
                            </div>
                            <div class="d-flex">
                                <div class="payment-summary-tile w-100">
                                    <small class="text-secondary d-block mb-1 text-uppercase fw-bold pay-meta-label">Amount Paid</small>
                                    <span class="fw-bold text-success d-block" id="payAlreadyPaid"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="payment-modal-main">
                        <div class="payment-form-block">
                                <label class="form-label fw-bold small text-secondary">PAYMENT AMOUNT <span class="text-danger">*</span></label>
                                <div class="input-group input-group-lg payment-amount-group">
                                    <span class="input-group-text bg-white border-end-0 text-muted pay-input-addon"><?php echo INST_CURRENCY_SYMBOL; ?></span>
                                    <input type="number" step="0.01" name="amount" id="payAmount" class="form-control border-start-0 fw-bold pay-input-field" placeholder="0.00" required data-tour="inv-pay-input">
                                </div>
                                <div class="d-flex justify-content-between mt-2 px-1">
                                    <small class="text-muted">Remaining Balance:</small>
                                    <small class="fw-bold text-danger" id="payOutstanding"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</small>
                                </div>
                        </div>
                        <div class="payment-form-block">
                                <label class="form-label fw-bold small text-secondary mb-3">SELECT PAYMENT METHOD</label>
                                <input type="hidden" name="method" id="selectedMethod" value="<?php echo htmlspecialchars($defaultPaymentMethod, ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="method-grid" data-tour="inv-pay-methods">
                                    <?php foreach (($paymentMethods ?? []) as $methodKey => $methodMeta): ?>
                                        <div class="method-card <?php echo $methodKey === $defaultPaymentMethod ? 'active' : ''; ?>" data-fee-action="select-method" data-method="<?php echo htmlspecialchars($methodKey, ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="<?php echo htmlspecialchars($methodMeta['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i><span><?php echo htmlspecialchars($methodMeta['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                        </div>
                    </div>
                    <div class="payment-modal-footer">
                        <button type="submit" class="btn btn-primary w-100 rounded-pill fw-bold shadow-lg payment-submit-btn">
                            <i class="fas fa-check-circle me-2"></i>CONFIRM &amp; RECORD PAYMENT
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Collect by Voucher Ref Modal -->
<div class="modal fade" id="voucherRefModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Collect by Voucher ID</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-secondary small mb-4">Enter the Voucher ID or Voucher # to record a payment.</p>
                <form method="POST" data-ajax-self="true" data-fee-submit="find-invoice-by-ref">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Voucher ID / Voucher #</label>
                        <input type="text" id="voucherRefInput" class="form-control form-control-lg rounded-pill px-4" placeholder="Enter here..." required>
                    </div>
                    <button type="submit" class="btn btn-success w-100 rounded-pill py-2 fw-bold" id="findVoucherBtn">Find &amp; Collect</button>
                    <div id="voucherLookupMsg" class="mt-3 text-center small fw-bold"></div>
                </form>
                <div id="admissionVoucherCollectBox" class="d-none mt-4 p-3 rounded-4 border bg-light">
                    <div class="small text-muted fw-bold text-uppercase mb-1">Admission Form Voucher</div>
                    <div class="fw-bold text-dark" id="admissionVoucherCandidate">—</div>
                    <div class="small text-muted mb-3" id="admissionVoucherMeta">—</div>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="small text-muted">Amount</span>
                        <span class="fw-bold text-dark" id="admissionVoucherAmount"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</span>
                    </div>
                    <label class="form-label small fw-bold text-muted">Method</label>
                    <select class="form-select rounded-pill mb-3" id="admissionVoucherMethod">
                        <?php foreach (($paymentMethods ?? []) as $methodKey => $methodMeta): ?>
                            <option value="<?php echo htmlspecialchars($methodKey, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($methodMeta['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-success w-100 rounded-pill fw-bold" id="collectAdmissionVoucherBtn" data-fee-action="collect-admission-voucher">
                        <i class="fas fa-check-circle me-1"></i> Collect Form Fee
                    </button>
                    <div class="small text-muted text-center mt-2">This records payment on the Admission Form Voucher, not a student fee invoice.</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Create Admission Form Voucher Modal -->
<div class="modal fade" id="createAdmissionVoucherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="fas fa-file-signature me-2 text-primary"></i>Create Admission Voucher</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form id="createAdmissionVoucherForm" method="POST" data-ajax-self="true" data-fee-submit="submit-admission-voucher">
                    <input type="hidden" name="action" value="create_admission_form_voucher">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="issue_date" value="<?php echo htmlspecialchars($admission_voucher_today ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="mb-3">
                        <label class="form-label fw-bold">Candidate Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-pill px-4" name="candidate_name" maxlength="150" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Father Name</label>
                            <input type="text" class="form-control rounded-pill px-4" name="father_name" maxlength="150">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Phone</label>
                            <input type="text" class="form-control rounded-pill px-4" name="phone" maxlength="40">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Session</label>
                            <select class="form-select rounded-pill px-4" name="session_id">
                                <?php foreach (($admission_voucher_options['sessions'] ?? []) as $session): ?>
                                    <option value="<?php echo (int)$session['id']; ?>" <?php echo !empty($session['is_active']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string)$session['session_name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Technology <span class="text-danger">*</span></label>
                            <select class="form-select rounded-pill px-4" name="technology_id" required>
                                <option value="">Select technology/program</option>
                                <?php foreach (($admission_voucher_options['technologies'] ?? []) as $technology): ?>
                                    <option value="<?php echo (int)$technology['id']; ?>"><?php echo htmlspecialchars((string)$technology['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Amount</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?></span>
                                <input type="number" step="0.01" min="1" max="100000" class="form-control" value="<?php echo htmlspecialchars(number_format((float)($admission_form_fee_default ?? 1000.00), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>" readonly>
                            </div>
                            <div class="form-text small">Uses the configured admission form fee.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Due Date</label>
                            <input type="date" class="form-control" name="due_date" value="<?php echo htmlspecialchars($admission_voucher_today ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold">Notes</label>
                            <input type="text" class="form-control rounded-pill px-4" name="notes" maxlength="255" placeholder="Optional">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-2 fw-bold mt-4">
                        <i class="fas fa-save me-1"></i> Create Voucher
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Generate Modal -->
<div class="modal" id="bulkModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg bg-white">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Bulk Generate Invoices</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form id="bulkForm" method="POST" data-ajax-self="true" data-fee-submit="submit-bulk-gen">
                    <input type="hidden" name="action" value="bulk_generate">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="custom_amount" id="bulkCustomAmount" value="0">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-primary">Billing Method</label>
                        <select class="form-select border-primary fw-bold" name="billing_mode" id="bulkBillingMode" required>
                            <option value="auto" class="bulk-mode-auto-opt">[AUTO] Use Student's Assigned Fee Package</option>
                            <option value="plan">Use Specific Fee Package (Select below)</option>
                            <option value="fixed">Use One-off Template (Select below)</option>
                        </select>
                    </div>

                    <!-- Plan Selection (Hidden by default) -->
                    <div id="bulkPlanSection" class="mt-3 d-none">
                        <label class="form-label fw-bold text-primary small">Select Fee Package</label>
                        <select class="form-select border-primary" name="fee_plan_id" id="bulkPlanSelect">
                            <option value="">-- Select Plan --</option>
                            <?php foreach ($fee_plans as $plan): ?>
                                <option value="<?php echo $plan['id']; ?>"><?php echo htmlspecialchars($plan['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div id="bulkPlanBreakdown" class="mt-2 d-none">
                            <div id="bulkItemsList" class="bg-white rounded-3 p-2 border border-primary border-opacity-25 bulk-items-list-box">
                                <!-- Items populated by JS -->
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-2 px-2 py-2 bg-primary bg-opacity-10 rounded-3 border border-primary border-opacity-25">
                                <span class="small fw-bold text-primary text-uppercase letter-spacing-sm">Total Plan Amount</span>
                                <span class="fw-bolder text-primary h6 mb-0" id="bulkPlanTotalDisplay"><?php echo INST_CURRENCY_SYMBOL; ?> 0</span>
                            </div>
                        </div>
                    </div>

                    <!-- One-off template (Hidden by default) -->
                    <div id="bulkFixedSection" class="mt-3 d-none">
                        <label class="form-label fw-bold small text-secondary">Select One-off Template</label>
                        <select class="form-select" name="structure_id" id="bulkStructureSelect">
                            <option value="">-- Select Template --</option>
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
                        <label class="form-label">Target Program Group / Program</label>
                        <select name="target_dept_tech" class="form-select">
                            <option value="">All Program Groups &amp; Programs</option>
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
                    <div class="mb-3">
                        <label class="form-label">Due Date</label>
                        <input type="date" class="form-control" name="due_date" required value="<?php echo date('Y-m-d', strtotime('+10 days')); ?>">
                    </div>

                    <!-- Students Count Display -->
                    <div class="d-flex justify-content-between align-items-center mb-4 px-3 py-2 bg-light rounded-3 border border-dashed">
                        <span class="small fw-bold text-secondary text-uppercase letter-spacing-sm">Students to Invoice (Live)</span>
                        <span class="badge bg-dark rounded-pill fw-bold bulk-count-badge" id="bulkStudentCount">0</span>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill">Generate Invoices</button>
                    <div id="bulkMsg" class="mt-2 text-center small"></div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Create Single Invoice Modal -->
<div class="modal fade" id="createInvoiceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable create-invoice-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg create-invoice-modal">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold">Create Single Invoice</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 p-md-4 create-invoice-body">
                <form id="createInvoiceForm" method="POST" data-ajax-self="true" data-fee-submit="submit-create-invoice">
                    <input type="hidden" name="action" value="create_invoice">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark mb-1">1. Select Student</label>
                        <div class="position-relative">
                            <input type="text" id="stdSearchInput" class="form-control rounded-pill px-3 border-2" placeholder="Type Student Name or Roll No..." autocomplete="off">
                            <input type="hidden" name="student_id" id="hiddenStudentId" required>
                            <div id="stdDropdown" class="card position-absolute w-100 shadow-lg border-0 mt-1 d-none std-dropdown-menu">
                                <ul class="list-group list-group-flush small" id="stdMatchList"></ul>
                            </div>
                        </div>
                    </div>

                    <div id="quickPlanSection" class="p-3 rounded-4 bg-primary bg-opacity-10 border border-primary mb-3">
                        <label class="form-label fw-bold text-primary mb-1">2. Billing Plan</label>
                        <select class="form-select rounded-pill border-primary fw-bold text-primary" name="fee_plan_id" id="feePlanSelect">
                            <option value="">-- No Plan / Custom Invoice --</option>
                            <?php foreach ($fee_plans as $plan): ?>
                                <option value="<?php echo $plan['id']; ?>">
                                    <?php echo htmlspecialchars($plan['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small text-primary opacity-75 mt-1">Assigning a plan automates the Title and Amount.</div>
                        <div id="planItemsBreakdown" class="mt-2 d-none">
                            <label class="form-label small fw-bold text-primary mb-1">Plan Breakdown (Check items to include)</label>
                            <div id="itemsList" class="bg-white rounded-3 p-2 border border-primary border-opacity-25 plan-breakdown-list">
                                <!-- Items populated by JS -->
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 mb-2 cursor-pointer" data-fee-action="toggle-manual-fields">
                        <span class="text-muted small fw-bold text-uppercase">Review or Custom Options</span>
                        <i class="fas fa-chevron-down text-muted small"></i>
                    </div>

                    <div id="manualFields" class="d-none">
                        <div class="row g-2 mb-2">
                            <div class="col-sm-7">
                                <label class="form-label text-muted small fw-bold">One-off Template</label>
                                <select class="form-select form-select-sm" id="feeTypeSelect">
                                    <option value="">-- Manual Entry --</option>
                                    <?php foreach ($structures as $st): ?>
                                        <option value="<?php echo $st['id']; ?>" data-title="<?php echo htmlspecialchars($st['title']); ?>" data-amount="<?php echo $st['amount']; ?>">
                                            <?php echo htmlspecialchars($st['title']); ?> (<?php echo INST_CURRENCY_SYMBOL; ?> <?php echo $st['amount']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-5">
                                <label class="form-label small fw-bold">Due Date</label>
                                <input type="date" name="due_date" class="form-control" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>">
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-sm-7">
                                <label class="form-label small fw-bold">Title</label>
                                <input type="text" name="title" class="form-control" placeholder="Monthly Fee...">
                                <div id="planTitleHint" class="form-text small text-primary d-none"><i class="fas fa-lock me-1"></i>Derived automatically from selected fee package</div>
                            </div>
                            <div class="col-sm-5">
                                <label class="form-label small fw-bold">Amount (<?php echo INST_CURRENCY_CODE; ?>)</label>
                                <input type="number" step="0.01" name="amount" placeholder="0.00" class="form-control">
                                <div id="planAmountHint" class="form-text small text-primary d-none"><i class="fas fa-lock me-1"></i>Calculated from selected package items</div>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-2.5 fw-bold shadow-sm mt-2">
                        <i class="fas fa-check-circle me-2"></i>CREATE INVOICE NOW
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Split Modal -->
<div class="modal fade" id="splitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4 text-center">
                <div class="bg-info bg-opacity-10 text-info rounded-circle d-inline-flex align-items-center justify-content-center mb-3 modal-icon-badge"><i class="fas fa-calendar-alt fs-4"></i></div>
                <h5 class="fw-bold mb-2">Split Invoice</h5>
                <p class="text-muted small mb-3">Customize the due date for each installment.</p>
                <form id="splitForm" method="POST" data-ajax-self="true" data-fee-submit="submit-split">
                    <input type="hidden" name="action" value="split_invoice">
                    <input type="hidden" name="invoice_id" id="splitInvId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="row g-2 mb-3">
                        <div class="col-8">
                            <label class="form-label small fw-bold text-muted text-start d-block">Number of Installments</label>
                            <select name="parts" id="splitParts" class="form-select fw-bold">
                                <?php for ($i = 2; $i <= 14; $i++): ?><option value="<?php echo $i; ?>"><?php echo $i; ?> Installments</option><?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-bold text-muted text-start d-block">Total</label>
                            <div class="form-control bg-light fw-bold text-dark border-0" id="splitTotalDisplay">0</div>
                        </div>
                    </div>
                    <div class="text-start mb-2"><label class="form-label small fw-bold text-secondary">Installment Schedule</label></div>
                    <div id="datesContainer" class="bg-light rounded-3 p-3 mb-4 dates-container-box"></div>
                    <button type="submit" class="btn btn-info w-100 rounded-pill text-white fw-bold">Confirm &amp; Split</button>
                    <button type="button" class="btn btn-light w-100 rounded-pill mt-2 text-muted" data-bs-dismiss="modal">Cancel</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Discount Modal -->
<div class="modal fade" id="discountModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4 text-center">
                <div class="bg-warning bg-opacity-10 text-warning rounded-circle d-inline-flex align-items-center justify-content-center mb-3 modal-icon-badge"><i class="fas fa-percent fs-4"></i></div>
                <h5 class="fw-bold mb-2">Apply Discount</h5>
                <p class="text-muted small mb-3">Reduce the invoice amount. This cannot be reversed easily.</p>
                <form method="POST" data-ajax-self="true" data-fee-submit="submit-discount">
                    <input type="hidden" name="action" value="apply_discount">
                    <input type="hidden" name="invoice_id" id="discInvId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-start d-block">Discount Amount (<?php echo INST_CURRENCY_CODE; ?>)</label>
                        <input type="number" step="0.01" name="discount_amount" class="form-control fw-bold text-center" placeholder="e.g. 500" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-start d-block">Reason</label>
                        <input type="text" name="discount_reason" class="form-control" placeholder="e.g. Scholarship, Staff Child" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 rounded-pill text-white fw-bold">Apply Discount</button>
                    <button type="button" class="btn btn-outline-secondary w-100 rounded-pill mt-2 fw-bold" data-bs-dismiss="modal">Cancel</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Late Fee Scanner Modal -->
<div class="modal fade" id="scannerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4">
                <button type="button" class="btn-close position-absolute top-0 end-0 m-3" data-bs-dismiss="modal" aria-label="Close late fee scanner"></button>
                <div class="text-center mb-4">
                    <div class="bg-dark bg-opacity-10 text-dark rounded-circle d-inline-flex align-items-center justify-content-center mb-3 modal-icon-badge"><i class="fas fa-clock fa-2x"></i></div>
                    <h5 class="fw-bold">Late Fee Scanner</h5>
                    <p class="text-muted small">Find overdue invoices and apply a one-time penalty.</p>
                </div>
                <div id="scanInit" class="text-center py-4">
                    <button class="btn btn-primary rounded-pill px-4 fw-bold" data-fee-action="start-scanner-scan">
                        <i class="fas fa-search me-2"></i>Start Scanning Now
                    </button>
                    <p class="mt-2 small text-muted">Click to check for overdue invoices.</p>
                </div>
                <div id="scanLoading" class="text-center py-4 d-none">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-2 small text-muted">Scanning records...</p>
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
                                <span class="fw-bold small"><?php echo (!empty($sms_settings['late_fee_type']) && $sms_settings['late_fee_type'] === 'percentage' ? ($sms_settings['late_fee_value'] ?? 0).'%' : INST_CURRENCY_SYMBOL.' '.($sms_settings['late_fee_value'] ?? 0)); ?></span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="small">Grace Period:</span>
                                <span class="fw-bold small"><?php echo intval($sms_settings['late_fee_grace_days'] ?? 0); ?> Days</span>
                            </div>
                        </div>
                    </div>
                    <form method="POST" data-ajax-self="true" data-fee-submit="submit-late-fee">
                        <input type="hidden" name="action" value="apply_late_fees">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        <button type="submit" class="btn btn-dark w-100 rounded-pill py-3 fw-bold shadow-sm">Process Automatic Late Fees</button>
                    </form>
                </div>
                <div id="scanZero" class="d-none text-center py-3">
                    <i class="fas fa-check-circle text-success fa-3x mb-3"></i>
                    <h6 class="fw-bold">All Good!</h6>
                    <p class="text-muted small">No overdue invoices found.</p>
                    <button class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Student Ledger Modal -->
<div class="modal fade ledger-modal" id="ledgerModal" tabindex="-1" aria-labelledby="ledgerStudentName" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header ledger-modal-header">
                <div class="ledger-student-identity">
                    <div class="ledger-student-avatar"><i class="fas fa-user-graduate" aria-hidden="true"></i></div>
                    <div class="ledger-student-copy">
                        <span class="ledger-eyebrow">Student financial ledger</span>
                        <h5 class="modal-title" id="ledgerStudentName">Account Statement</h5>
                        <span id="ledgerStudentMeta">Student account details</span>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close ledger"></button>
            </div>
            <div class="modal-body">
                <section class="ledger-summary" aria-label="Account summary">
                    <div class="ledger-summary-card ledger-summary-billed">
                        <span class="ledger-summary-icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></span>
                        <div><span class="ledger-summary-label">Total billed</span><strong id="lgTotalBilled"><?php echo INST_CURRENCY_CODE; ?> 0</strong></div>
                    </div>
                    <div class="ledger-summary-card ledger-summary-paid">
                        <span class="ledger-summary-icon"><i class="fas fa-circle-check" aria-hidden="true"></i></span>
                        <div><span class="ledger-summary-label">Amount paid</span><strong id="lgTotalPaid"><?php echo INST_CURRENCY_CODE; ?> 0</strong></div>
                    </div>
                    <div class="ledger-summary-card ledger-summary-balance">
                        <span class="ledger-summary-icon"><i class="fas fa-wallet" aria-hidden="true"></i></span>
                        <div><span class="ledger-summary-label">Balance due</span><strong id="lgBalance"><?php echo INST_CURRENCY_CODE; ?> 0</strong></div>
                    </div>
                </section>

                <ul class="nav ledger-tabs" id="ledgerTabs" role="tablist">
                    <li class="nav-item" role="presentation"><button type="button" class="nav-link active" id="ledgerInvoicesTab" data-bs-toggle="tab" data-bs-target="#tab-invoices" role="tab" aria-controls="tab-invoices" aria-selected="true"><i class="fas fa-receipt" aria-hidden="true"></i>Invoices</button></li>
                    <li class="nav-item" role="presentation"><button type="button" class="nav-link" id="ledgerPaymentsTab" data-bs-toggle="tab" data-bs-target="#tab-payments" role="tab" aria-controls="tab-payments" aria-selected="false"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i>Payment history</button></li>
                </ul>

                <div class="tab-content ledger-tab-content" id="ledgerTabContent">
                    <div class="tab-pane fade show active" id="tab-invoices" role="tabpanel" aria-labelledby="ledgerInvoicesTab" tabindex="0">
                        <div class="table-responsive ledger-table-wrap"><table id="ledgerTable" class="table ledger-table align-middle"><thead><tr><th>Date</th><th>Invoice title</th><th class="text-end">Billed</th><th class="text-end">Discount</th><th class="text-end">Paid</th><th class="text-center">Status</th></tr></thead><tbody id="ledgerTableBody"></tbody></table></div>
                    </div>
                    <div class="tab-pane fade" id="tab-payments" role="tabpanel" aria-labelledby="ledgerPaymentsTab" tabindex="0">
                        <div class="table-responsive ledger-table-wrap"><table id="ledgerPaymentTable" class="table ledger-table align-middle"><thead><tr><th>Date</th><th>Invoice reference</th><th>Method</th><th class="text-end">Amount</th></tr></thead><tbody id="ledgerPaymentBody"></tbody></table></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer ledger-modal-footer">
                <span class="ledger-footer-note"><i class="fas fa-shield-halved" aria-hidden="true"></i>Institution-verified financial record</span>
                <div class="ledger-footer-actions">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" data-fee-action="print-ledger"><i class="fas fa-print" aria-hidden="true"></i>Print ledger</button>
                </div>
            </div>
        </div>
    </div>
</div>
