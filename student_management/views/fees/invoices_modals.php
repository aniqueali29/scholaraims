<?php
/**
 * ScholarAIMS - Invoices Modals Partial
 */
if (!defined('CSP_NONCE')) exit;
$defaultPaymentMethod = array_key_first($paymentMethods ?? []) ?: 'cash';
$defaultPaymentMethodIsBank = PaymentMethodService::isBankMethod($defaultPaymentMethod);
$invoiceExportColumns = [
    'Reference & Student' => [
        'id' => 'Reference ID',
        'consumer_number' => 'Consumer / Voucher #',
        'student_name' => 'Student Name',
        'roll_no' => 'Roll No',
        'session_name' => 'Session',
        'class_name' => 'Class',
        'section' => 'Section',
        'prog_name' => 'Technology / Department',
    ],
    'Invoice & Amounts' => [
        'title' => 'Fee Title',
        'contract_gross_amount' => 'Package Gross',
        'total_amount' => 'Total Amount',
        'contract_discount_amount' => 'Package Concession / Discount',
        'concession_rate' => 'Concession / Discount Rate',
        'concession_policy' => 'Concession / Discount Policy',
        'discount_amount' => 'Concession / Discount',
        'discount_reason' => 'Concession Reason',
        'paid_amount' => 'Paid Amount',
        'balance_amount' => 'Balance',
    ],
    'Status & Dates' => [
        'account_status' => 'Account Status',
        'status' => 'Invoice Status',
        'due_date' => 'Due Date',
        'created_at' => 'Created Date',
    ],
];
$invoiceExportDefaultColumns = [
    'id',
    'consumer_number',
    'student_name',
    'roll_no',
    'title',
    'contract_gross_amount',
    'total_amount',
    'contract_discount_amount',
    'concession_rate',
    'concession_policy',
    'discount_amount',
    'discount_reason',
    'paid_amount',
    'balance_amount',
    'status',
    'due_date',
];
$invoiceExportColumnCount = array_sum(array_map('count', $invoiceExportColumns));
$invoiceExportDefaultColumnCount = count($invoiceExportDefaultColumns);
?>
<!-- Invoice Export Modal -->
<div class="modal fade" id="invoiceExportModal" tabindex="-1" aria-labelledby="invoiceExportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 rounded-4 shadow-lg export-modal-content">
            <div class="modal-header border-bottom px-4 py-3">
                <div>
                    <h5 class="modal-title fw-bold" id="invoiceExportModalLabel"><i class="fas fa-file-export me-2 text-primary"></i>Export Invoices</h5>
                    <div class="small text-muted mt-1">Choose what to export. Recommended columns are already selected.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="invoiceExportForm" method="POST" action="<?php echo htmlspecialchars(getAppBaseUrl() . 'preview', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" data-fee-submit="submit-invoice-export">
                <input type="hidden" name="source" value="invoices">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="q_inv" value="">
                <input type="hidden" name="f_sess" value="">
                <input type="hidden" name="filter_dt" value="">
                <input type="hidden" name="f_status" value="all">
                <div class="modal-body p-4">
                    <fieldset class="mb-3">
                        <legend class="export-section-title">Export format</legend>
                        <div class="export-format-grid">
                            <label class="export-format-card">
                                <input class="form-check-input" type="radio" name="doc_type" value="pdf" checked>
                                <span class="export-format-icon export-format-pdf"><i class="fas fa-file-pdf" aria-hidden="true"></i></span>
                                <span><strong>PDF</strong><small>Print-ready report</small></span>
                            </label>
                            <label class="export-format-card">
                                <input class="form-check-input" type="radio" name="doc_type" value="csv">
                                <span class="export-format-icon export-format-csv"><i class="fas fa-file-csv" aria-hidden="true"></i></span>
                                <span><strong>CSV</strong><small>Spreadsheet data</small></span>
                            </label>
                        </div>
                    </fieldset>

                    <div class="export-record-filter mb-3">
                        <label class="export-section-title mb-2" for="invoiceExportRecordType">Records to export</label>
                        <select class="form-select" id="invoiceExportRecordType" name="export_record_type">
                            <option value="all" <?php echo ($f_type ?? 'all') === 'all' ? 'selected' : ''; ?>>Invoice rows and admission forms</option>
                            <option value="student_invoices" <?php echo ($f_type ?? 'all') === 'student_invoices' ? 'selected' : ''; ?>>Student invoice rows only</option>
                            <option value="admission_forms" <?php echo ($f_type ?? 'all') === 'admission_forms' ? 'selected' : ''; ?>>Admission form records only</option>
                            <?php foreach (($readmission_filters ?? []) as $readmissionFilter): ?>
                                <option value="<?php echo htmlspecialchars((string)$readmissionFilter['value'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($f_type ?? 'all') === $readmissionFilter['value'] ? 'selected' : ''; ?>><?php echo htmlspecialchars((string)$readmissionFilter['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                            <option value="transfer" <?php echo ($f_type ?? 'all') === 'transfer' ? 'selected' : ''; ?>>All issued transfer-fee invoices</option>
                            <option value="shift_transfer" <?php echo ($f_type ?? 'all') === 'shift_transfer' ? 'selected' : ''; ?>>Issued shift-transfer invoices only</option>
                            <option value="technology_transfer" <?php echo ($f_type ?? 'all') === 'technology_transfer' ? 'selected' : ''; ?>>Issued technology-transfer invoices only</option>
                        </select>
                        <div class="small text-muted mt-2">Transfer options include issued invoices only. Configured fee templates do not create export records.</div>
                        <label class="export-section-title mt-3 mb-2" for="invoiceExportFeeHead">Fee head</label>
                        <select class="form-select" id="invoiceExportFeeHead" name="fee_head_id">
                            <option value="">All fee heads</option>
                            <option value="admission_tuition">Admission + Tuition</option>
                            <?php foreach ($fee_heads as $head): ?>
                                <option value="<?php echo (int)$head['id']; ?>"><?php echo htmlspecialchars($head['title']); ?> (<?php echo htmlspecialchars($head['head_code']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <div class="small text-muted mt-2">Includes the combined Admission + Tuition filter and active, priced One-off Templates.</div>
                        <div class="form-check mt-3">
                            <input class="form-check-input" type="checkbox" name="include_cancelled" value="1" id="invoiceExportIncludeCancelled">
                            <label class="form-check-label fw-semibold" for="invoiceExportIncludeCancelled">Include cancelled or superseded invoice history</label>
                            <div class="small text-muted">Off by default so the export contains current financial records.</div>
                        </div>
                    </div>

                    <details class="export-column-customizer">
                        <summary>
                            <span>
                                <strong>Customize columns</strong>
                                <small><span id="invoiceExportSelectedCount"><?php echo $invoiceExportDefaultColumnCount; ?></span> of <?php echo $invoiceExportColumnCount; ?> selected</small>
                            </span>
                            <i class="fas fa-chevron-down export-column-customizer-chevron" aria-hidden="true"></i>
                        </summary>
                        <div class="export-column-customizer-body">
                            <div class="d-flex justify-content-end mb-3">
                                <div class="btn-group btn-group-sm" role="group" aria-label="Column selection controls">
                                    <button type="button" class="btn btn-outline-primary" data-fee-action="select-all-export-columns">Select all</button>
                                    <button type="button" class="btn btn-outline-secondary" data-fee-action="clear-export-columns">Clear</button>
                                </div>
                            </div>
                            <div class="export-column-groups">
                                <?php foreach ($invoiceExportColumns as $groupLabel => $groupColumns): ?>
                                    <fieldset class="export-column-group">
                                        <legend><?php echo htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8'); ?></legend>
                                        <div class="export-column-grid">
                                            <?php foreach ($groupColumns as $columnKey => $columnLabel): ?>
                                                <label class="export-column-option">
                                                    <input class="form-check-input invoice-export-column" type="checkbox" name="export_columns[]" value="<?php echo htmlspecialchars($columnKey, ENT_QUOTES, 'UTF-8'); ?>" <?php echo in_array($columnKey, $invoiceExportDefaultColumns, true) ? 'checked' : ''; ?>>
                                                    <span><?php echo htmlspecialchars($columnLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </fieldset>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </details>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">
                        <i class="fas fa-eye me-2"></i>Open Export Preview
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (!empty($can_correct_collection_sources)): ?>
<div class="modal fade" id="legacyCollectionSourceModal" tabindex="-1" aria-labelledby="legacyCollectionSourceTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow">
            <form data-fee-submit="submit-legacy-collection-source">
                <div class="modal-header border-0">
                    <div><h5 class="modal-title fw-bold" id="legacyCollectionSourceTitle">Correct Collection Source</h5><div class="small text-muted">Documents the old paper voucher without changing invoice allocations.</div></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-0">
                    <input type="hidden" name="action" value="correct_payment_collection_source">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="payment_id">
                    <div class="alert alert-light border small" id="legacyCollectionSourceSummary">Loading collection…</div>
                    <div class="mb-3"><label class="form-label fw-bold">Old local voucher number</label><input class="form-control" name="voucher_no" maxlength="100" autocomplete="off" required></div>
                    <div class="row g-3 mb-3">
                        <div class="col-sm-6"><label class="form-label fw-bold">Amount received</label><input class="form-control" type="number" name="amount" min="0.01" step="0.01" readonly required></div>
                        <div class="col-sm-6"><label class="form-label fw-bold">Received date</label><input class="form-control" type="date" name="received_date" max="<?php echo htmlspecialchars($businessDate, ENT_QUOTES, 'UTF-8'); ?>" required></div>
                    </div>
                    <div><label class="form-label fw-bold">Correction reason</label><textarea class="form-control" name="reason" rows="2" minlength="10" maxlength="500" required>Record the original old college voucher used for this collection</textarea></div>
                </div>
                <div class="modal-footer border-0"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-warning fw-bold">Save Audited Source</button></div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="emergencyCollectionSourceModal" tabindex="-1" aria-labelledby="emergencyCollectionSourceTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 rounded-4 shadow">
            <form data-fee-submit="submit-emergency-collection-source">
                <div class="modal-header border-0">
                    <div><h5 class="modal-title fw-bold" id="emergencyCollectionSourceTitle">Correct Emergency Voucher Sources</h5><div class="small text-muted">Documents the real paper vouchers without changing invoice allocations.</div></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-0">
                    <input type="hidden" name="action" value="correct_emergency_collection_source">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="student_credit_id">
                    <div class="alert alert-warning py-2" id="emergencyCollectionSourceSummary"></div>
                    <div class="row g-3">
                        <div class="col-12"><h6 class="mb-0">Controlled emergency voucher</h6></div>
                        <div class="col-md-4"><label class="form-label">Voucher number</label><input class="form-control" name="source_1_reference" readonly required></div>
                        <div class="col-md-4"><label class="form-label">Amount</label><input class="form-control" type="number" name="source_1_amount" min="0.01" step="0.01" required></div>
                        <div class="col-md-4"><label class="form-label">Received date</label><input class="form-control" type="date" name="source_1_date" max="<?php echo htmlspecialchars($businessDate, ENT_QUOTES, 'UTF-8'); ?>" required></div>
                        <div class="col-12"><h6 class="mb-0 mt-2">Old local voucher</h6></div>
                        <div class="col-md-4"><label class="form-label">Voucher number</label><input class="form-control" name="source_2_reference" maxlength="100" required></div>
                        <div class="col-md-4"><label class="form-label">Amount</label><input class="form-control" type="number" name="source_2_amount" min="0.01" step="0.01" required></div>
                        <div class="col-md-4"><label class="form-label">Received date</label><input class="form-control" type="date" name="source_2_date" max="<?php echo htmlspecialchars($businessDate, ENT_QUOTES, 'UTF-8'); ?>" required></div>
                        <div class="col-12"><label class="form-label">Correction reason</label><input class="form-control" name="reason" minlength="10" maxlength="500" value="Match portal allocations with the original paper vouchers" required></div>
                    </div>
                </div>
                <div class="modal-footer border-0"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-warning fw-bold">Save Audited Sources</button></div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="batchCollectionSourceModal" tabindex="-1" aria-labelledby="batchCollectionSourceTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content collection-correction-modal">
            <form data-fee-submit="submit-collection-sources-batch">
                <div class="modal-header collection-correction-header">
                    <div class="collection-correction-identity">
                        <span class="collection-correction-icon"><i class="fas fa-scale-balanced" aria-hidden="true"></i></span>
                        <div><span class="collection-correction-eyebrow">Audited financial correction</span><h5 class="modal-title" id="batchCollectionSourceTitle">Correct Physical Collection Source</h5><div>Link system allocations to the original paper voucher.</div></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body collection-correction-body">
                    <input type="hidden" name="action" value="correct_collection_sources_batch">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="collection-correction-notice"><i class="fas fa-shield-halved" aria-hidden="true"></i><div><strong id="batchCollectionSourceSummary">Select the system allocations covered by one paper voucher.</strong><span>Invoice rows are allocation evidence only; the saved history and reports will show one physical voucher.</span></div></div>
                    <div id="batchCollectionSourceRows" class="d-grid gap-3"></div>
                    <section id="batchPhysicalVoucherSource" class="collection-physical-voucher d-none" aria-labelledby="batchPhysicalVoucherTitle">
                        <div class="collection-physical-voucher-title"><span><i class="fas fa-receipt" aria-hidden="true"></i></span><div><strong id="batchPhysicalVoucherTitle">Actual physical voucher</strong><small>One voucher will cover every selected local allocation above.</small></div></div>
                        <div class="row g-3"><div class="col-md-5"><label class="form-label" for="batchPhysicalVoucherNumber">Original voucher number</label><input class="form-control" id="batchPhysicalVoucherNumber" maxlength="100" placeholder="Enter paper voucher number" disabled></div><div class="col-md-3"><label class="form-label" for="batchPhysicalVoucherAmount">Total collected amount</label><input class="form-control" id="batchPhysicalVoucherAmount" type="number" step="0.01" readonly disabled></div><div class="col-md-4"><label class="form-label" for="batchPhysicalVoucherDate">Received date</label><input class="form-control" id="batchPhysicalVoucherDate" type="date" disabled></div></div>
                    </section>
                    <div class="collection-correction-reason"><label class="form-label"><i class="fas fa-pen-to-square me-2" aria-hidden="true"></i>Correction reason</label><textarea class="form-control" name="reason" rows="2" minlength="10" maxlength="500" required>Match the system allocations with the original paper vouchers</textarea></div>
                </div>
                <div class="modal-footer collection-correction-footer"><span><i class="fas fa-lock me-2" aria-hidden="true"></i>Each correction is permanently audited</span><div><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-warning fw-bold" disabled><i class="fas fa-floppy-disk me-2" aria-hidden="true"></i>Save Selected Sources</button></div></div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="collectionSourceAmendmentModal" tabindex="-1" aria-labelledby="collectionSourceAmendmentTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content collection-correction-modal">
            <form data-fee-submit="submit-collection-source-amendment">
                <div class="modal-header collection-correction-header">
                    <div class="collection-correction-identity">
                        <span class="collection-correction-icon"><i class="fas fa-file-pen" aria-hidden="true"></i></span>
                        <div><span class="collection-correction-eyebrow">Audited amendment</span><h5 class="modal-title" id="collectionSourceAmendmentTitle">Amend Collection Sources</h5><div>The old correction remains preserved and is superseded atomically.</div></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body collection-correction-body">
                    <input type="hidden" name="action" value="amend_collection_sources">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="reconciliation_id">
                    <div class="collection-correction-notice"><i class="fas fa-shield-halved" aria-hidden="true"></i><div><strong id="collectionSourceAmendmentSummary">Loading audited correction…</strong><span>Invoice allocations and balances will remain unchanged.</span></div></div>
                    <div id="collectionSourceAmendmentRows" class="d-grid gap-3"></div>
                    <div class="collection-correction-reason"><label class="form-label"><i class="fas fa-pen-to-square me-2" aria-hidden="true"></i>Amendment reason</label><textarea class="form-control" name="reason" rows="2" minlength="10" maxlength="500" required placeholder="Explain why the audited source evidence must be replaced"></textarea></div>
                </div>
                <div class="modal-footer collection-correction-footer"><span><i class="fas fa-clock-rotate-left me-2" aria-hidden="true"></i>Original evidence remains in audit history</span><div><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-warning fw-bold"><i class="fas fa-file-circle-check me-2" aria-hidden="true"></i>Save Audited Amendment</button></div></div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($can_collect_payments)): ?>
<div class="modal fade" id="bulkPaymentModal" tabindex="-1" aria-labelledby="bulkPaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form id="bulkPaymentForm">
                <div class="modal-header"><h5 class="modal-title" id="bulkPaymentModalLabel">Collect Selected Vouchers</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <div class="alert alert-info py-2">Selected vouchers must belong to one student and academic session. Bulk collection is cash-only. Voucher and bank deposits must be submitted individually<?php echo !empty($bankReconciliationRequired) ? ' and remain pending until bank verification' : ' through Direct Staff Confirmation'; ?>.</div>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Payment method</label><select class="form-select" name="method" id="bulkPaymentMethod" required><?php foreach (($paymentMethods ?? []) as $methodKey => $methodMeta): ?><?php if (!PaymentMethodService::isBankMethod((string)$methodKey)): ?><option value="<?= htmlspecialchars($methodKey, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($methodMeta['label'], ENT_QUOTES, 'UTF-8') ?></option><?php endif; ?><?php endforeach; ?></select></div>
                        <div class="col-md-6"><label class="form-label">Received date</label><input type="date" class="form-control" name="payment_date" value="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required></div>
                        <div class="col-12"><label class="form-label">Transaction / deposit reference</label><input class="form-control" name="transaction_ref" maxlength="75" placeholder="Required for voucher, deposit slip, cheque, and bank transfer"></div>
                        <div class="col-md-7"><label class="form-label">Payer / depositor name</label><input class="form-control" name="payer_name" maxlength="150" required></div>
                        <div class="col-md-5"><label class="form-label">Relationship</label><select class="form-select" name="payer_relationship" required><option value="">Select</option><option value="student">Student</option><option value="father">Father</option><option value="mother">Mother</option><option value="guardian">Guardian</option><option value="sponsor">Sponsor</option><option value="other">Other</option></select></div>
                        <div class="col-md-6"><label class="form-label">CNIC / ID</label><input class="form-control" name="payer_cnic" maxlength="25"></div>
                        <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="payer_phone" maxlength="30"></div>
                        <div class="col-12"><label class="form-label">Signature / paper reference</label><input class="form-control" name="payer_signature_ref" maxlength="120"></div>
                        <div class="col-12"><label class="form-label">Payment remarks</label><textarea class="form-control" name="notes" maxlength="500" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success"><i class="fas fa-check-circle me-1"></i>Confirm Collection</button></div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Payment Modal -->
<div class="modal fade" id="payModal" tabindex="-1" aria-hidden="true" data-tour="inv-modal-pay">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable payment-modal-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden payment-modal">
            <div class="modal-header border-0 payment-modal-header">
                <h5 class="modal-title fw-bold text-dark"><i class="fas fa-cash-register me-2 text-primary"></i>Collect Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" data-tour="inv-modal-pay-close"></button>
            </div>
            <form id="recordPaymentForm" class="payment-modal-form" method="POST" data-ajax-self="true" data-fee-submit="submit-payment">
                <input type="hidden" name="action" value="record_payment">
                <input type="hidden" name="invoice_id" id="payInvId">
                <input type="hidden" name="payment_request_key" value="<?php echo bin2hex(random_bytes(16)); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <div class="modal-body p-0 payment-modal-body">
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
                                <div class="alert alert-warning border-0 rounded-3 mt-3 mb-0 d-none" id="paymentOverridePanel">
                                    <div class="small fw-semibold text-dark mb-2">This amount exceeds the selected voucher balance.</div>
                                    <div class="small text-muted mb-2">The extra amount can be applied to the student's next outstanding installment(s) without changing the fixed fee plan.</div>
                                    <div class="form-check rounded-3 bg-white border p-3 ps-5 mb-2">
                                        <input class="form-check-input" type="checkbox" value="1" id="documentedMultiInvoice" name="documented_multi_invoice">
                                        <label class="form-check-label small fw-semibold" for="documentedMultiInvoice">This is one real paper/local voucher covering multiple portal invoices</label>
                                    </div>
                                    <div class="small text-muted mb-2" id="documentedCollectionHint">Select this only when the full amount, received date, and unique reference match the physical voucher.</div>
                                    <div id="paymentOverrideOtpWrap">
                                        <div class="input-group">
                                            <input type="text" class="form-control rounded-end-0" id="paymentOverrideOtp" name="payment_override_otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="6-digit code">
                                            <button type="button" class="btn btn-outline-primary rounded-start-0 border-start-0" id="paymentOverrideSendOtp" data-fee-action="request-payment-override-otp" <?php echo empty($feePaymentOverrideAvailability['available']) ? 'disabled' : ''; ?>>Send code</button>
                                        </div>
                                        <div class="form-text" id="paymentOverrideHint"><?php echo !empty($feePaymentOverrideAvailability['available']) ? 'Otherwise, verify the excess amount with a code sent to ' . htmlspecialchars((string)$feePaymentOverrideAvailability['otp_email'], ENT_QUOTES, 'UTF-8') . '.' : 'Your staff account email is unavailable.'; ?></div>
                                    </div>
                                </div>
                                <div class="alert <?php echo !empty($bankReconciliationRequired) ? 'alert-warning' : 'alert-info'; ?> border-0 rounded-3 mt-3 mb-0 small<?php echo $defaultPaymentMethodIsBank ? '' : ' d-none'; ?>" id="bankClaimNotice">
                                    <?php if (!empty($bankReconciliationRequired)): ?>
                                        Voucher and bank submissions are saved as <strong>Verification Pending</strong>. They do not mark the invoice paid until bank reconciliation confirms the money.
                                    <?php else: ?>
                                        <strong>Direct Staff Confirmation is active.</strong> This voucher or bank payment will mark the invoice paid immediately after you confirm it.
                                    <?php endif; ?>
                                </div>
                        </div>
                        <div class="payment-form-block" id="paymentReferenceBlock">
                            <label class="form-label fw-bold small text-secondary" for="paymentTransactionRef">TRANSACTION / DEPOSIT REFERENCE <span id="paymentReferenceRequired" class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="paymentTransactionRef" name="transaction_ref" maxlength="90" autocomplete="off" placeholder="Bank transaction, voucher, or deposit slip number">
                            <div class="form-text">Required for voucher, deposit slip, and bank/online payments. Cash may be left blank.</div>
                        </div>
                        <div class="payment-form-block">
                            <label class="form-label fw-bold small text-secondary" for="paymentDate">RECEIVED DATE <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="paymentDate" name="payment_date" required value="<?php echo htmlspecialchars((new DateTimeImmutable('today', $inst_tz))->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>" max="<?php echo htmlspecialchars((new DateTimeImmutable('today', $inst_tz))->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="form-text">The actual date the institution received this payment. Future dates are not allowed.</div>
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
                        <div class="payment-form-block">
                            <label class="form-label fw-bold small text-secondary" for="paymentNotes">PAYMENT REMARKS <span class="text-muted fw-normal">(OPTIONAL)</span></label>
                            <textarea class="form-control" id="paymentNotes" name="payment_notes" rows="2" maxlength="500" placeholder="Example: Received against deposit slip #1234"></textarea>
                            <div class="form-text">Shown in payment history, reports, and the payment receipt.</div>
                        </div>
                    </div>
                </div>
                <div class="payment-modal-footer">
                    <button type="button" class="btn btn-light border rounded-pill fw-semibold payment-cancel-btn" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary rounded-pill fw-bold payment-submit-btn" id="paymentSubmitButton">
                        <i class="fas fa-check-circle me-2"></i>CONFIRM &amp; RECORD PAYMENT
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Correct Received Date Modal -->
<div class="modal fade" id="paymentDateCorrectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered voucher-ref-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div>
                    <div class="small text-uppercase fw-bold text-primary mb-1">Controlled accounting correction</div>
                    <h5 class="modal-title fw-bold"><i class="fas fa-calendar-check me-2 text-primary"></i>Correct Received Date</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="paymentDateCorrectionForm" data-fee-submit="submit-payment-date-correction">
                <div class="modal-body">
                    <input type="hidden" name="action" value="adjust_payment_date">
                    <input type="hidden" name="payment_id" id="paymentDateCorrectionId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="alert alert-warning border-0 small">
                        This changes the payment business date and its linked accounting voucher. The original system-recorded timestamp remains unchanged and the correction is audited.
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="correctedPaymentDate">Received Date</label>
                        <input type="date" class="form-control" id="correctedPaymentDate" name="payment_date" required max="<?php echo htmlspecialchars((new DateTimeImmutable('today', $inst_tz))->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div>
                        <label class="form-label fw-bold" for="paymentDateCorrectionReason">Correction Reason</label>
                        <textarea class="form-control" id="paymentDateCorrectionReason" name="reason" rows="3" minlength="5" maxlength="500" required placeholder="Explain why the historical received date is being corrected"></textarea>
                        <div class="form-text">Required for the financial audit trail.</div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-check me-2"></i>Save Correction</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (!empty($can_adjust_invoices)): ?>
<!-- Correct Invoice Issue Date Modal -->
<div class="modal fade" id="invoiceIssueDateCorrectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered voucher-ref-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div>
                    <div class="small text-uppercase fw-bold text-primary mb-1">Controlled invoice correction</div>
                    <h5 class="modal-title fw-bold"><i class="fas fa-calendar-check me-2 text-primary"></i>Correct Issue Date</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="invoiceIssueDateCorrectionForm" data-fee-submit="submit-invoice-issue-date-correction">
                <div class="modal-body">
                    <input type="hidden" name="action" value="adjust_invoice_issue_date">
                    <input type="hidden" name="invoice_id" id="invoiceIssueDateCorrectionId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="alert alert-warning border-0 small">The corrected issue date cannot be after the due date or the first received date. Every correction is audited.</div>
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="correctedInvoiceIssueDate">Issue Date</label>
                        <input type="date" class="form-control" id="correctedInvoiceIssueDate" name="issue_date" required max="<?php echo htmlspecialchars((new DateTimeImmutable('today', $inst_tz))->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div>
                        <label class="form-label fw-bold" for="invoiceIssueDateCorrectionReason">Correction Reason</label>
                        <textarea class="form-control" id="invoiceIssueDateCorrectionReason" name="reason" rows="3" minlength="5" maxlength="500" required placeholder="Explain why the invoice issue date is being corrected"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-check me-2"></i>Save Correction</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($can_adjust_admission_form_payment_dates)): ?>
<!-- Admission Form Payment Received Date Correction Modal -->
<div class="modal fade" id="admissionFormPaymentDateCorrectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div>
                    <div class="small text-uppercase fw-bold text-primary mb-1">Admission form payment</div>
                    <h5 class="modal-title fw-bold"><i class="fas fa-calendar-check me-2 text-primary"></i>Correct Payment Received Date</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="admissionFormPaymentDateCorrectionForm" data-fee-submit="submit-admission-form-payment-date-correction">
                <div class="modal-body">
                    <input type="hidden" name="action" value="adjust_admission_form_payment_date">
                    <input type="hidden" name="voucher_id" id="admissionFormPaymentDateCorrectionId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="alert alert-warning border-0 small">Only the payment received date will change. The linked Daybook date will be synchronized and the correction will be audited.</div>
                    <div class="small text-muted mb-3">Voucher: <strong id="admissionFormPaymentDateCorrectionVoucher">—</strong></div>
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="correctedAdmissionFormPaymentDate">Payment Received Date</label>
                        <input type="date" class="form-control" id="correctedAdmissionFormPaymentDate" name="payment_date" required max="<?php echo htmlspecialchars((new DateTimeImmutable('today', $inst_tz))->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div>
                        <label class="form-label fw-bold" for="admissionFormPaymentDateCorrectionReason">Correction Reason</label>
                        <textarea class="form-control" id="admissionFormPaymentDateCorrectionReason" name="reason" rows="3" minlength="5" maxlength="500" required placeholder="Explain why the received date is being corrected"></textarea>
                        <div class="form-text">Required for the financial audit trail.</div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-check me-2"></i>Save Received Date</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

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
                <div id="emergencyVoucherCollectBox" class="d-none mt-4 emergency-voucher-step">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                        <div><div class="emergency-step-label">Step 2 of 3</div><div class="fw-bold text-dark">Match the student</div></div>
                        <span class="emergency-voucher-code" id="emergencyVoucherNumber">—</span>
                    </div>
                    <div id="emergencyRollLookup">
                        <label class="form-label fw-bold" for="emergencyVoucherVerificationCode">Security Code on Voucher</label>
                        <input type="text" class="form-control text-uppercase mb-3" id="emergencyVoucherVerificationCode" placeholder="Example: 7K9M4Q2X" maxlength="12" autocomplete="off">
                        <label class="form-label fw-bold" for="emergencyVoucherRollNo">Student / Admission Reference</label>
                        <div class="emergency-roll-row">
                            <input type="text" class="form-control form-control-lg text-uppercase" id="emergencyVoucherRollNo" placeholder="Roll, PA reference, form no., or system voucher no." maxlength="64" autocomplete="off">
                            <button type="button" class="btn btn-primary px-4" id="findEmergencyStudentBtn" data-fee-action="find-emergency-student"><i class="fas fa-user-check me-1"></i> Find Student</button>
                        </div>
                        <div class="form-text mt-2">For a new admission, use its PA reference, admission form number, or system-generated voucher number.</div>
                    </div>
                    <div id="emergencyStudentMatch" class="d-none mt-3">
                        <div class="p-3 rounded-3 bg-white border mb-3">
                            <div class="fw-bold text-dark" id="emergencyStudentName">—</div>
                            <div class="small text-muted" id="emergencyStudentMeta">—</div>
                        </div>
                        <div class="row g-3">
                            <div class="col-sm-5"><label class="form-label fw-bold" for="emergencyVoucherPurpose">Fee Purposes</label><select class="form-select" id="emergencyVoucherPurpose" multiple><option value="admission">Admission</option><option value="tuition">Tuition</option><option value="examination">Examination</option><option value="transport">Transport</option><option value="library">Library</option><option value="other">Other</option></select></div>
                            <div class="col-sm-7"><label class="form-label fw-bold" for="emergencyVoucherFeeDescription">Written Fee Description</label><input class="form-control" id="emergencyVoucherFeeDescription" maxlength="255" placeholder="Example: October tuition fee"></div>
                            <div class="col-12"><label class="form-label fw-bold" for="emergencyVoucherFeeTarget">Fee to Pay</label><select class="form-select" id="emergencyVoucherFeeTarget" disabled><option value="">Find the student first</option></select></div>
                            <div class="col-12"><label class="form-label fw-bold" for="emergencyVoucherAmountMode">How Much Is Being Collected?</label><select class="form-select" id="emergencyVoucherAmountMode"><option value="due">Pay raised invoice or next installment</option><option value="full">Pay full balance for selected fee</option><option value="custom">Enter a custom amount</option></select><div class="form-text" id="emergencyVoucherAmountHint">Select a fee above to see the amount due.</div></div>
                            <div class="col-sm-6">
                                <label class="form-label fw-bold" for="emergencyVoucherAmount">Amount Received</label>
                                <input type="number" class="form-control" id="emergencyVoucherAmount" min="0.01" max="999999999.99" step="0.01" placeholder="Choose a fee first" disabled>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-bold" for="emergencyVoucherDate">Received Date</label>
                                <input type="date" class="form-control" id="emergencyVoucherDate" value="<?= htmlspecialchars($businessDate, ENT_QUOTES, 'UTF-8') ?>" max="<?= htmlspecialchars($businessDate, ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-bold" for="emergencyVoucherNotes">Remarks <span class="fw-normal text-muted">(optional)</span></label>
                                <textarea class="form-control" id="emergencyVoucherNotes" rows="2" maxlength="500" placeholder="Details written on the paper voucher"></textarea>
                            </div>
                        </div>
                        <button type="button" class="btn btn-success w-100 rounded-pill fw-bold mt-3" id="collectEmergencyVoucherBtn" data-fee-action="collect-emergency-voucher">
                            <i class="fas fa-check-circle me-1"></i> Record Emergency Payment
                        </button>
                        <div class="small text-muted text-center mt-2">The amount is applied only against approved student fees. Any excess remains as student credit.</div>
                    </div>
                </div>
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
                            <?php if (PaymentMethodService::isBankMethod((string)$methodKey)) continue; ?>
                            <option value="<?php echo htmlspecialchars($methodKey, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($methodMeta['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="form-label small fw-bold text-muted" for="admissionVoucherPaymentNotes">Payment Remarks <span class="fw-normal">(optional)</span></label>
                    <textarea class="form-control mb-3" id="admissionVoucherPaymentNotes" rows="2" maxlength="500" placeholder="Example: Form fee received at counter"></textarea>
                    <button type="button" class="btn btn-success w-100 rounded-pill fw-bold" id="collectAdmissionVoucherBtn" data-fee-action="collect-admission-voucher">
                        <i class="fas fa-check-circle me-1"></i> Collect Form Fee
                    </button>
                    <div class="small text-muted text-center mt-2">This quick collection box accepts cash only. Use Admission &gt; Collect Fees for voucher or bank payments.</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Scheduled Billing Run Modal -->
<div class="modal fade" id="scheduledBillingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable billing-run-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg bg-white billing-run-modal">
            <div class="modal-header border-bottom px-4 py-3 billing-run-header">
                <div>
                    <h5 class="modal-title fw-bold">Bulk Scheduled Challans</h5>
                    <div class="small text-muted">Preview and issue one controlled billing run without creating future challans in advance.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 billing-run-body">
                <form id="scheduledBillingForm" method="POST"
                      data-final-settlement-month="<?php echo (int)($sms_settings['billing_final_settlement_month'] ?? 4); ?>"
                      data-final-settlement-enabled="<?php echo !empty($sms_settings['billing_final_settlement_enabled']) && checkPermission('fee_invoice_adjust') ? '1' : '0'; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="preview_key" id="scheduledBillingPreviewKey" value="">
                    <input type="hidden" name="student_id" id="scheduledBillingStudentId" value="">
                    <div id="scheduledBillingStudentScope" class="alert alert-primary py-2 d-none"></div>
                    <div class="row g-3" id="scheduledBillingControls">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Run Type</label>
                            <select class="form-select" name="run_type" required>
                                <option value="monthly_installments">Monthly installments</option>
                                <option value="promised_balances">Promised balances due</option>
                                <option value="final_settlement" <?php echo empty($sms_settings['billing_final_settlement_enabled']) || !checkPermission('fee_invoice_adjust') ? 'disabled' : ''; ?>>Closing-month final settlement</option>
                            </select>
                            <div class="form-text">Final settlement follows the closing month configured in Finance Settings.</div>
                        </div>
                        <div class="col-md-6" id="scheduledBillingMonthField">
                            <label class="form-label fw-bold">Billing Month</label>
                            <input type="month" class="form-control" name="billing_month" value="<?php echo date('Y-m'); ?>" required>
                        </div>
                        <div class="col-md-6 d-none" id="scheduledSettlementMonthNote">
                            <label class="form-label fw-bold">Settlement Period</label>
                            <div class="form-control bg-light" id="scheduledSettlementMonthText" aria-live="polite"></div>
                            <div class="form-text">Automatically derived from the active academic session and Finance Settings.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Target Class</label>
                            <select class="form-select" name="target_class">
                                <option value="All">All Classes</option>
                                <?php foreach ($class_list as $cls): ?>
                                    <option value="<?php echo htmlspecialchars($cls, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($cls); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Program Group / Program</label>
                            <select name="target_dept_tech" class="form-select">
                                <option value="">All Programs</option>
                                <?php foreach ($departments as $dept): ?>
                                    <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                        <option value="<?php echo (int)$dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                        <?php foreach (($dept['programs'] ?? []) as $prog): ?>
                                            <option value="<?php echo (int)$dept['id'] . '_' . (int)$prog['id']; ?>"><?php echo htmlspecialchars($prog['name']); ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <?php if (checkPermission('fee_invoice_adjust')): ?>
                        <div id="scheduledPromiseSetup" class="border rounded-3 p-3 mt-3 d-none">
                            <div id="promiseManagerIntro" class="d-flex flex-column flex-lg-row justify-content-between gap-2">
                                <div>
                                    <div class="fw-bold">Promise dates</div>
                                    <div class="small text-muted">Manage dates for deferred balances, then preview their challans here.</div>
                                </div>
                                <button type="button" class="btn btn-outline-primary btn-sm align-self-lg-start" data-fee-action="load-promise-candidates">
                                    <i class="fas fa-calendar-check me-1"></i> Manage promise dates
                                </button>
                            </div>
                            <div id="promiseManagerContent" class="d-none">
                                <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-3">
                                    <div>
                                        <div class="fw-bold fs-5">Manage promise dates</div>
                                        <div class="small text-muted">Select deferred balances and assign the date they should become due.</div>
                                    </div>
                                    <button type="button" class="btn btn-light btn-sm align-self-sm-start" data-fee-action="close-promise-manager">
                                        <i class="fas fa-arrow-left me-1"></i> Back to billing
                                    </button>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-bold" for="bulkPromiseDueDate">Promise / due date</label>
                                        <input type="date" class="form-control" id="bulkPromiseDueDate">
                                    </div>
                                    <div class="col-md-8">
                                        <label class="form-label fw-bold" for="bulkPromiseReason">Reason</label>
                                        <input type="text" class="form-control" id="bulkPromiseReason" minlength="5" maxlength="500" placeholder="Example: Parent committed to pay on this date">
                                    </div>
                                    <div class="col-12">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="bulkPromiseOverride">
                                            <label class="form-check-label" for="bulkPromiseOverride">Override existing promise dates</label>
                                        </div>
                                    </div>
                                </div>
                                <div id="promiseCandidateArea" class="d-none mt-3">
                                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-2">
                                        <div class="small text-muted" id="promiseCandidateSummary"></div>
                                        <button type="button" class="btn btn-primary btn-sm" id="assignPromiseDatesBtn" data-fee-action="assign-promise-dates" disabled>
                                            Assign date to selected
                                        </button>
                                    </div>
                                    <div class="table-responsive border rounded-3 promise-candidate-table">
                                        <table class="table table-sm align-middle mb-0">
                                            <thead class="table-light"><tr><th><input type="checkbox" class="form-check-input" id="selectAllPromiseCandidates" aria-label="Select all eligible promise candidates"></th><th>Student</th><th>Package</th><th class="text-end">Unbilled</th><th>Current date</th></tr></thead>
                                            <tbody id="promiseCandidateRows"></tbody>
                                        </table>
                                    </div>
                                </div>
                                <div id="promiseManagerMsg" class="mt-3"></div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="alert alert-light border mt-3 mb-0 small scheduled-billing-main-only">
                        Examination, transfer, ID-card, project, and other one-off charges belong in
                        <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-fee-action="show-bulk-modal">Bulk One-off Fees</button>.
                    </div>
                    <div class="border rounded-3 p-3 mt-3 scheduled-billing-main-only">
                        <div class="fw-bold mb-2">Student notifications</div>
                        <div class="d-flex flex-column flex-sm-row gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="notify_email" value="1" id="scheduledNotifyEmail">
                                <label class="form-check-label" for="scheduledNotifyEmail">Queue email challan</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="notify_phone" value="1" id="scheduledNotifyPhone">
                                <label class="form-check-label" for="scheduledNotifyPhone">Queue SMS / WhatsApp notice</label>
                            </div>
                        </div>
                        <div class="small text-muted mt-2">Only the newly issued challans are notified. Missing, disabled, or suppressed contacts are safely skipped and reported.</div>
                    </div>
                </form>

                <div id="scheduledBillingEmpty" class="text-center text-muted border rounded-3 p-4 mt-4">
                    Choose the month and filters, then preview the run. No invoice amounts are changed by previewing.
                </div>
                <div id="scheduledBillingPreview" class="d-none mt-4">
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6 col-lg-3"><div class="border rounded-3 p-3"><div class="small text-muted" id="scheduledBillingCountLabel">Due records</div><div class="fw-bold fs-5" id="scheduledBillingCount">0</div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="border rounded-3 p-3"><div class="small text-muted">Ready to issue</div><div class="fw-bold fs-5 text-primary" id="scheduledBillingUnissued">0</div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="border rounded-3 p-3"><div class="small text-muted">New challans total</div><div class="fw-bold fs-5" id="scheduledBillingTotal">0</div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="border rounded-3 p-3"><div class="small text-muted">Account outstanding</div><div class="fw-bold fs-5 text-danger" id="scheduledBillingAccountTotal">0</div></div></div>
                    </div>
                    <div class="table-responsive border rounded-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th><input type="checkbox" class="form-check-input" id="selectAllScheduledBilling" aria-label="Select all scheduled challans"></th><th>Student</th><th>Arrangement</th><th>Due date</th><th class="text-end">Existing open</th><th class="text-end">Unbilled</th><th class="text-end">New challan</th><th>Status</th></tr></thead>
                            <tbody id="scheduledBillingRows"></tbody>
                        </table>
                    </div>
                </div>
                <div id="scheduledBillingMsg" class="mt-3"></div>
            </div>
            <div class="modal-footer border-top px-4 py-3 billing-run-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-outline-primary" data-fee-action="preview-scheduled-billing">
                    <i class="fas fa-search me-1"></i> Preview
                </button>
                <?php if (checkPermission('fee_invoice_export')): ?>
                    <button type="button" class="btn btn-outline-success" id="exportScheduledBillingBtn" data-fee-action="export-scheduled-billing-preview" disabled>
                        <i class="fas fa-file-csv me-1"></i> Export Preview
                    </button>
                <?php endif; ?>
                <button type="button" class="btn btn-primary" id="issueScheduledBillingBtn" data-fee-action="issue-scheduled-billing" disabled>
                    <i class="fas fa-print me-1"></i> Issue, Notify &amp; Print
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Bulk One-off Fee Modal -->
<div class="modal fade" id="bulkModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable billing-run-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg bg-white billing-run-modal">
            <div class="modal-header border-bottom px-4 py-3 billing-run-header">
                <div>
                    <h5 class="modal-title fw-bold">Bulk One-off Fees</h5>
                    <div class="small text-muted">Apply one configured Fee Management template to matching active students.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 billing-run-body">
                <form id="bulkForm" method="POST" data-ajax-self="true" data-fee-submit="submit-bulk-gen">
                    <input type="hidden" name="action" value="bulk_generate">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="billing_mode" id="bulkBillingMode" value="fixed">
                    <input type="hidden" name="preview_key" id="bulkOneOffPreviewKey" value="">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-primary">Fee Template / Head</label>
                        <select class="form-select border-primary" name="structure_id" id="bulkStructureSelect" required>
                            <option value="">-- Select an active priced template --</option>
                            <?php foreach ($structures as $st): ?>
                                <option value="<?php echo (int)$st['id']; ?>"
                                        data-amount="<?php echo htmlspecialchars((string)$st['amount'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-head="<?php echo htmlspecialchars((string)($st['fee_head_title'] ?? $st['title']), ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo !empty($st['fee_head_code']) ? '[' . htmlspecialchars($st['fee_head_code']) . '] ' : ''; ?><?php echo htmlspecialchars($st['title']); ?> (<?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format((float)$st['amount'], 2); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Prices and availability come directly from Fee Management. Existing installments and package balances are not changed.</div>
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
                        <input type="date" class="form-control" name="due_date" required value="<?php echo htmlspecialchars($due_date_defaults['bulk_invoice_due_date'] ?? date('Y-m-d', strtotime('+10 days')), ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="form-text small"><?php echo (int)($due_period_defaults['invoice_due_days'] ?? 10); ?> days after issue, from Finance Settings &rsaquo; Due Dates &rsaquo; Invoice payments.</div>
                    </div>

                    <div class="border rounded-3 p-3 mb-3">
                        <div class="fw-bold mb-2">Student notifications</div>
                        <?php if (!empty($can_notify_invoices)): ?>
                            <div class="d-flex flex-column flex-sm-row gap-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="notify_email" value="1" id="bulkNotifyEmail" <?php echo empty($is_email_enabled) ? 'disabled' : ''; ?>>
                                    <label class="form-check-label" for="bulkNotifyEmail">Queue email challan</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="notify_phone" value="1" id="bulkNotifyPhone" <?php echo empty($is_sms_enabled) ? 'disabled' : ''; ?>>
                                    <label class="form-check-label" for="bulkNotifyPhone">Queue SMS / WhatsApp notice</label>
                                </div>
                            </div>
                            <div class="small text-muted mt-2">Only newly issued invoices are notified. Missing, disabled, or suppressed contacts are safely skipped and reported.</div>
                            <?php if (empty($is_email_enabled) || empty($is_sms_enabled)): ?>
                                <div class="small text-warning mt-1">
                                    <?php echo empty($is_email_enabled) ? 'Finance email is disabled. ' : ''; ?>
                                    <?php echo empty($is_sms_enabled) ? 'Fee SMS/WhatsApp notifications are disabled.' : ''; ?>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="small text-muted">You can issue invoices, but your role does not have permission to notify recipients.</div>
                        <?php endif; ?>
                    </div>

                    <div class="row g-2 mb-4">
                        <div class="col-md-4"><div class="border rounded-3 p-3 h-100"><div class="small text-muted">Fee head</div><div class="fw-bold" id="bulkSelectedHead">Not selected</div></div></div>
                        <div class="col-md-4"><div class="border rounded-3 p-3 h-100"><div class="small text-muted">Selected students</div><div class="fw-bold fs-5" id="bulkStudentCount">0</div><div class="small text-muted" id="bulkEligibleCount"></div></div></div>
                        <div class="col-md-4"><div class="border rounded-3 p-3 h-100"><div class="small text-muted">Projected total</div><div class="fw-bold fs-5" id="bulkProjectedTotal"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</div></div></div>
                    </div>

                    <div id="bulkOneOffStudentPreview" class="table-responsive border rounded-3 d-none mb-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th><input type="checkbox" class="form-check-input" id="selectAllBulkOneOff" aria-label="Select all one-off fee students"></th><th>Student</th><th>Class</th><th>Program</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
                            <tbody id="bulkOneOffStudentRows"></tbody>
                        </table>
                    </div>

                    <div class="alert alert-warning py-2 small mb-0">The server will enforce the template's own class/program scope and skip duplicate invoices for the same student, title, and due date.</div>
                    <div id="bulkMsg" class="mt-2 text-center small"></div>
                </form>
            </div>
            <div class="modal-footer border-top px-4 py-3 billing-run-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-outline-primary" data-fee-action="preview-bulk-one-off">
                    <i class="fas fa-search me-1"></i> Preview
                </button>
                <?php if (checkPermission('fee_invoice_export')): ?>
                    <button type="button" id="exportBulkOneOffBtn" class="btn btn-outline-success" data-fee-action="export-bulk-one-off-preview" disabled>
                        <i class="fas fa-file-csv me-1"></i> Export Preview
                    </button>
                <?php endif; ?>
                <button type="submit" form="bulkForm" id="bulkStandaloneBtn" class="btn btn-primary" disabled>
                    <i class="fas fa-file-invoice-dollar me-1"></i> Issue Bulk One-off Invoices
                </button>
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

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark mb-1">2. Invoice Type</label>
                        <select class="form-select" id="singleInvoiceScope" name="invoice_scope">
                            <option value="standalone">Other / Standalone Charge</option>
                            <option value="package">Assigned Fee Package</option>
                        </select>
                        <div class="form-text">Package charges reduce the assigned contract. Other charges stay separate in the ledger.</div>
                    </div>

                    <div id="singlePackageSection" class="d-none p-3 rounded-4 bg-primary bg-opacity-10 border border-primary mb-3">
                        <label class="form-label fw-bold text-primary">Assigned Package</label>
                        <select class="form-select mb-2" name="fee_assignment_id" id="singleAssignmentSelect" disabled>
                            <option value="">Select a student first</option>
                        </select>
                        <div id="singleAssignmentSummary" class="small text-muted mb-3"></div>
                        <label class="form-label fw-bold">Charge Amount</label>
                        <select class="form-select mb-2" name="package_amount_mode" id="singlePackageAmountMode" disabled>
                            <option value="scheduled">Configured next installment</option>
                            <option value="fixed">Custom amount</option>
                            <option value="remaining">Full unbilled balance</option>
                        </select>
                        <div id="singlePackageFixedWrap" class="d-none">
                            <label class="form-label small fw-bold">Custom amount (<?php echo INST_CURRENCY_CODE; ?>)</label>
                            <input type="number" step="0.01" min="0.01" name="package_fixed_amount" id="singlePackageFixedAmount" class="form-control" disabled>
                        </div>
                        <label class="form-label small fw-bold mt-3">Due Date</label>
                        <input type="date" name="due_date" id="singlePackageDueDate" class="form-control" value="<?php echo htmlspecialchars($due_date_defaults['one_off_invoice_due_date'] ?? date('Y-m-d', strtotime('+7 days')), ENT_QUOTES, 'UTF-8'); ?>" disabled>
                        <div class="form-text small"><?php echo (int)($due_period_defaults['invoice_due_days'] ?? 10); ?> days after issue, from Finance Settings &rsaquo; Due Dates &rsaquo; Invoice payments.</div>
                    </div>

                    <div id="singleStandaloneSection">
                    <div id="quickPlanSection" class="d-none p-3 rounded-4 bg-primary bg-opacity-10 border border-primary mb-3">
                        <label class="form-label fw-bold text-primary mb-1">Standalone Fee Template</label>
                        <select class="form-select rounded-pill border-primary fw-bold text-primary" name="fee_plan_id" id="feePlanSelect" disabled>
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

                    <div id="manualFields">
                        <div class="row g-2 mb-2">
                            <div class="col-sm-7">
                                <label class="form-label text-muted small fw-bold">One-off Template</label>
                                <select class="form-select form-select-sm" id="feeTypeSelect" name="structure_id">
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
                                <input type="date" name="due_date" class="form-control" value="<?php echo htmlspecialchars($due_date_defaults['one_off_invoice_due_date'] ?? date('Y-m-d', strtotime('+7 days')), ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="form-text small"><?php echo (int)($due_period_defaults['invoice_due_days'] ?? 10); ?> days after issue, from Finance Settings &rsaquo; Due Dates &rsaquo; Invoice payments.</div>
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

<!-- Individual Voucher Reissue Modal -->
<div class="modal fade" id="voucherReissueModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 px-4 pt-4 pb-2">
                <div>
                    <h5 class="modal-title fw-bold"><i class="fas fa-calendar-plus text-primary me-2"></i>Reissue / Extend Voucher</h5>
                    <p class="text-muted small mb-0" id="voucherReissueSummary"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" data-ajax-self="true" data-fee-submit="submit-voucher-reissue">
                <div class="modal-body px-4">
                    <input type="hidden" name="action" value="reissue_invoice_voucher">
                    <input type="hidden" name="invoice_id" id="voucherReissueInvoiceId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="alert alert-warning small">
                        This creates a new voucher number and print token. The old voucher becomes invalid; invoice amount and ledger stay unchanged.
                    </div>
                    <label class="form-label small fw-bold text-secondary" for="voucherReissueDueDate">New due date</label>
                    <input type="date" class="form-control mb-3" id="voucherReissueDueDate" name="due_date" required>
                    <label class="form-label small fw-bold text-secondary" for="voucherReissueReason">Reason</label>
                    <textarea class="form-control" id="voucherReissueReason" name="reason" rows="2" minlength="5" maxlength="500" placeholder="Example: Bank declined expired voucher" required></textarea>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Issue Replacement</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bulk Voucher Reissue Modal -->
<div class="modal fade" id="bulkVoucherReissueModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 px-4 pt-4 pb-2">
                <div>
                    <h5 class="modal-title fw-bold"><i class="fas fa-calendar-plus text-primary me-2"></i>Extend Selected Vouchers</h5>
                    <p class="text-muted small mb-0"><span id="bulkVoucherReissueCount">0</span> selected invoices</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" data-ajax-self="true" data-fee-submit="submit-bulk-voucher-reissue">
                <div class="modal-body px-4">
                    <input type="hidden" name="action" value="bulk_reissue_invoice_vouchers">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div id="bulkVoucherReissueIds"></div>
                    <div class="alert alert-warning small">Every selected invoice must be unpaid or overdue, untouched, and free of late-fee adjustments. The whole batch rolls back if one invoice is ineligible.</div>
                    <label class="form-label small fw-bold text-secondary" for="bulkVoucherReissueDueDate">Common replacement due date</label>
                    <input type="date" class="form-control mb-3" id="bulkVoucherReissueDueDate" name="due_date" required>
                    <label class="form-label small fw-bold text-secondary" for="bulkVoucherReissueReason">Reason</label>
                    <textarea class="form-control" id="bulkVoucherReissueReason" name="reason" rows="2" minlength="5" maxlength="500" placeholder="Example: Management-approved extension after bank rejection" required></textarea>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Issue Replacements</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Package Due-Date Reschedule Modal -->
<div class="modal fade" id="packageRescheduleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 px-4 pt-4 pb-2">
                <div>
                    <h5 class="modal-title fw-bold"><i class="fas fa-calendar-alt text-primary me-2"></i>Reschedule Package Due Dates</h5>
                    <p class="text-muted small mb-0" id="packageRescheduleStudent"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" data-ajax-self="true" data-fee-submit="submit-package-reschedule">
                <div class="modal-body px-4">
                    <input type="hidden" name="action" value="reschedule_package_invoices">
                    <input type="hidden" name="student_id" id="packageRescheduleStudentId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="alert alert-light border small mb-3">
                        Only unpaid, future package invoices are listed. Paid, partial, overdue, and other-charge invoices stay locked.
                    </div>
                    <div id="packageRescheduleRows" class="d-grid gap-2 mb-3"></div>
                    <label class="form-label small fw-bold text-secondary" for="packageRescheduleReason">Reason for change</label>
                    <textarea class="form-control" id="packageRescheduleReason" name="reason" rows="2" maxlength="500" minlength="5" placeholder="Example: Student requested revised monthly due dates" required></textarea>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Save Due Dates</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Future Payment Arrangement Modal -->
<div class="modal fade" id="futureArrangementModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl future-arrangement-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg future-arrangement-content">
            <div class="modal-header border-0 px-4 pt-4 pb-2">
                <div>
                    <h5 class="modal-title fw-bold"><i class="fas fa-calendar-check text-primary me-2"></i>Edit Future Payment Arrangement</h5>
                    <p class="text-muted small mb-0" id="futureArrangementStudent"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" data-ajax-self="true" data-fee-submit="submit-future-arrangement">
                <div class="modal-body px-4">
                    <input type="hidden" name="action" value="update_future_fee_arrangement">
                    <input type="hidden" name="student_id" id="futureArrangementStudentId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="alert alert-light border small mb-3">
                        This changes only future billing terms. Package value, discounts, issued challans, and recorded payments remain unchanged.
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary" for="futureArrangementAssignment">Assigned fee package</label>
                        <select class="form-select" id="futureArrangementAssignment" name="assignment_id" required>
                            <option value="">Loading arrangements...</option>
                        </select>
                        <div class="form-text" id="futureArrangementBalance"></div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary" for="futureArrangementMode">Future billing mode</label>
                            <select class="form-select" id="futureArrangementMode" name="billing_mode" required>
                                <option value="installments">Monthly installments</option>
                                <option value="deferred">Promised balance</option>
                            </select>
                        </div>
                        <div class="col-md-6 future-arrangement-installment-field">
                            <label class="form-label small fw-bold text-secondary" for="futureArrangementCount">Total installment count</label>
                            <input type="number" class="form-control" id="futureArrangementCount" name="installment_count" min="2" max="14" required>
                        </div>
                        <div class="col-md-6 future-arrangement-installment-field">
                            <label class="form-label small fw-bold text-secondary" for="futureArrangementAmount">Future installment amount</label>
                            <input type="number" class="form-control" id="futureArrangementAmount" name="recurring_amount" min="0.01" step="0.01" required>
                        </div>
                        <div class="col-md-6 future-arrangement-installment-field">
                            <label class="form-label small fw-bold text-secondary" for="futureArrangementInterval">Repeat every</label>
                            <select class="form-select" id="futureArrangementInterval" name="interval_months" required>
                                <?php for ($monthInterval = 1; $monthInterval <= 12; $monthInterval++): ?>
                                    <option value="<?php echo $monthInterval; ?>"><?php echo $monthInterval; ?> month<?php echo $monthInterval === 1 ? '' : 's'; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-6 future-arrangement-installment-field">
                            <label class="form-label small fw-bold text-secondary" for="futureArrangementNextDate">Next installment date</label>
                            <input type="date" class="form-control" id="futureArrangementNextDate" name="next_due_date" required>
                        </div>
                        <div class="col-md-6 future-arrangement-promise-field d-none">
                            <label class="form-label small fw-bold text-secondary" for="futureArrangementPromiseDate">Promised balance date</label>
                            <input type="date" class="form-control" id="futureArrangementPromiseDate" name="promise_due_date">
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label small fw-bold text-secondary" for="futureArrangementReason">Reason for change</label>
                        <textarea class="form-control" id="futureArrangementReason" name="arrangement_notes" rows="3" minlength="5" maxlength="500" placeholder="Example: Revised schedule approved by Accounts on student request" required></textarea>
                        <div class="form-text">Required for the financial audit trail.</div>
                    </div>
                    <div class="mt-4 pt-3 border-top">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h6 class="fw-bold mb-0">Arrangement change history</h6>
                            <span class="small text-muted">Latest 50 changes</span>
                        </div>
                        <div class="table-responsive border rounded-3">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light"><tr><th>Date</th><th>Changed by</th><th>Change</th></tr></thead>
                                <tbody id="futureArrangementHistory"><tr><td colspan="3" class="text-center text-muted py-3">Loading history...</td></tr></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Save Future Terms</button>
                </div>
            </form>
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
                    <li class="nav-item" role="presentation"><button type="button" class="nav-link" id="ledgerArrangementsTab" data-bs-toggle="tab" data-bs-target="#tab-arrangements" role="tab" aria-controls="tab-arrangements" aria-selected="false"><i class="fas fa-calendar-check" aria-hidden="true"></i>Payment arrangements</button></li>
                    <li class="nav-item" role="presentation"><button type="button" class="nav-link active" id="ledgerInvoicesTab" data-bs-toggle="tab" data-bs-target="#tab-invoices" role="tab" aria-controls="tab-invoices" aria-selected="true"><i class="fas fa-receipt" aria-hidden="true"></i>Invoices</button></li>
                    <li class="nav-item" role="presentation"><button type="button" class="nav-link" id="ledgerPaymentsTab" data-bs-toggle="tab" data-bs-target="#tab-payments" role="tab" aria-controls="tab-payments" aria-selected="false"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i>Payment history</button></li>
                </ul>

                <div class="tab-content ledger-tab-content" id="ledgerTabContent">
                    <div class="tab-pane fade" id="tab-arrangements" role="tabpanel" aria-labelledby="ledgerArrangementsTab" tabindex="0">
                        <div class="table-responsive ledger-table-wrap"><table class="table ledger-table align-middle"><thead><tr><th>Package / Terms</th><th class="text-end">Contract</th><th class="text-end">Paid</th><th class="text-end">Issued</th><th class="text-end">Unbilled</th><th>Next payment</th></tr></thead><tbody id="ledgerArrangementBody"></tbody></table></div>
                    </div>
                    <div class="tab-pane fade show active" id="tab-invoices" role="tabpanel" aria-labelledby="ledgerInvoicesTab" tabindex="0">
                        <div class="table-responsive ledger-table-wrap"><table id="ledgerTable" class="table ledger-table align-middle"><thead><tr><th>Academic Year</th><th>Issue Date</th><th>Due Date</th><th>Last Received</th><th>Invoice title</th><th class="text-end">Billed</th><th class="text-end">Discount</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th class="text-center">Status</th></tr></thead><tbody id="ledgerTableBody"></tbody></table></div>
                    </div>
                    <div class="tab-pane fade" id="tab-payments" role="tabpanel" aria-labelledby="ledgerPaymentsTab" tabindex="0">
                        <?php if (!empty($can_correct_collection_sources)): ?>
                        <div id="ledgerCollectionSourceToolbar" class="d-none ledger-source-toolbar">
                            <div class="ledger-source-heading">
                                <span class="ledger-source-icon"><i class="fas fa-scale-balanced" aria-hidden="true"></i></span>
                                <div><label>Correct collection sources</label><span>Review every eligible original collection together.</span></div>
                            </div>
                            <div class="ledger-source-controls">
                                <span class="small text-muted" id="ledgerCollectionSourceCount"></span>
                                <button type="button" class="btn btn-warning btn-sm text-nowrap" data-fee-action="open-collection-source-workspace">Review all</button>
                            </div>
                        </div>
                        <?php endif; ?>
                        <div class="table-responsive ledger-table-wrap"><table id="ledgerPaymentTable" class="table ledger-table align-middle"><thead><tr><th>Academic Year</th><th>Issue Date</th><th>Due Date</th><th>Received Date</th><th>Invoice reference</th><th>Source / Remarks</th><th>Method</th><th class="text-end">Amount</th></tr></thead><tbody id="ledgerPaymentBody"></tbody></table></div>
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
