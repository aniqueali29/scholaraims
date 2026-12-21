<?php
$sbteReadOnly = empty($can_manage_examination_students);
?>
<div class="modal fade" id="sbteRegistrationModal" tabindex="-1" data-bs-backdrop="static" aria-labelledby="sbteRegistrationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 rounded-4 shadow">
            <div class="modal-header px-4 py-3">
                <div>
                    <h5 class="modal-title fw-bold" id="sbteRegistrationModalLabel"><i class="fas fa-file-signature text-primary me-2"></i>SBTE Registration</h5>
                    <div class="small text-muted">Complete steps 1 and 2 to unlock the remaining registration details.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="sbteRegistrationForm" class="d-flex flex-column overflow-hidden">
                <div class="modal-body p-4">
                    <div id="sbteLocked" hidden class="alert alert-info">
                        This dispatch is locked.
                        <?php if (!empty($can_request_dispatch)): ?>
                        <button type="button" class="btn btn-outline-primary rounded-pill ms-2" id="sbtePropose">Request correction</button>
                        <?php endif; ?>
                    </div>
                    <div id="sbteReasonBox" hidden class="mb-3">
                        <label class="form-label fw-semibold" for="sbteReason">Reason for correction</label>
                        <textarea class="form-control" id="sbteReason" name="note" maxlength="500" rows="2"></textarea>
                        <div class="form-text">Edit the record below. Turning off Sent proposes a reversal to Received. Another reviewer must approve any change.</div>
                    </div>
                    <fieldset id="sbteDetails" class="m-0 p-0 border-0">
                    <input type="hidden" id="sbteStudentId" name="student_id">
                    <input type="hidden" id="sbteSessionId" name="session_id">

                    <section class="rounded-4 border bg-light p-3 mb-4">
                        <div class="row g-3 small">
                            <div class="col-md-6"><span class="text-muted d-block">Student</span><strong id="sbteStudentName">—</strong></div>
                            <div class="col-md-3"><span class="text-muted d-block">Roll No.</span><strong id="sbteStudentRoll">—</strong></div>
                            <div class="col-md-3"><span class="text-muted d-block">CNIC</span><strong id="sbteStudentCnic">—</strong></div>
                            <div class="col-md-6"><span class="text-muted d-block">Father / Guardian</span><strong id="sbteStudentFather">—</strong></div>
                            <div class="col-md-3"><span class="text-muted d-block">Class / Section</span><strong id="sbteStudentClass">—</strong></div>
                            <div class="col-md-3"><span class="text-muted d-block">Session</span><strong id="sbteStudentSession">—</strong></div>
                        </div>
                    </section>

                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h6 class="fw-bold mb-0">Registration Progress</h6>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge rounded-pill text-bg-light border text-dark" id="sbteLifecycleStatus">Not Issued</span>
                            <span class="badge rounded-pill text-bg-primary" id="sbteProgress">0 of 7 core fields</span>
                        </div>
                    </div>
                    <div class="row g-3">
                        <?php
                        $sbteFields = [
                            ['registration_form_number', 'Registration Form Number', 'text', 'e.g. SBTE-REG-1024'],
                            ['form_issue_date', 'Form Issue Date', 'date', ''],
                        ];
                        foreach ($sbteFields as $index => [$name, $label, $type, $placeholder]):
                        ?>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="sbte_<?php echo $name; ?>">
                                <span class="badge rounded-circle text-bg-light border text-primary me-1"><?php echo $index + 1; ?></span>
                                <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                            </label>
                            <input type="<?php echo $type; ?>" class="form-control sbte-progress-field" id="sbte_<?php echo $name; ?>" name="<?php echo $name; ?>"
                                <?php echo $placeholder !== '' ? 'placeholder="' . htmlspecialchars($placeholder, ENT_QUOTES, 'UTF-8') . '"' : ''; ?>
                                <?php echo $sbteReadOnly ? 'disabled' : ''; ?>>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="border-top mt-4 pt-4">
                        <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
                            <div><h6 class="fw-bold mb-1">SBTE Fee &amp; Challan History</h6><div class="small text-muted" id="sbteProgressiveHelp">Complete steps 1 and 2 to unlock the registration fee.</div></div>
                            <?php if (!$sbteReadOnly): ?><button type="button" class="btn btn-sm btn-outline-primary rounded-pill" id="sbteAddLateFee" disabled><i class="fas fa-plus me-1"></i>Add Late Fee</button><?php endif; ?>
                        </div>
                        <div id="sbtePaymentEntries" data-max-payments="4">
                            <?php for ($paymentIndex = 0; $paymentIndex < 4; $paymentIndex++): $isLateFee = $paymentIndex > 0; ?>
                            <section class="sbte-payment-entry rounded-3 border p-3 mb-3<?php echo $isLateFee ? ' d-none' : ''; ?>" data-payment-index="<?php echo $paymentIndex; ?>">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <strong><?php echo $isLateFee ? 'Late Fee ' . $paymentIndex : 'Registration Fee'; ?></strong>
                                    <?php if ($isLateFee && !$sbteReadOnly): ?><button type="button" class="btn btn-sm btn-link text-danger text-decoration-none js-remove-sbte-payment" data-payment-index="<?php echo $paymentIndex; ?>"><i class="fas fa-times me-1"></i>Remove</button><?php endif; ?>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-4"><label class="form-label fw-semibold" for="sbte_payment_<?php echo $paymentIndex; ?>_amount"><?php echo $paymentIndex === 0 ? '<span class="badge rounded-circle text-bg-light border text-primary me-1">3</span>' : ''; ?>SBTE REG Fees</label><input type="number" min="0" max="10000000" step="0.01" class="form-control sbte-progress-field sbte-payment-field" id="sbte_payment_<?php echo $paymentIndex; ?>_amount" name="payments[<?php echo $paymentIndex; ?>][amount]" placeholder="0.00" data-sbte-requires-prerequisites="true" <?php echo $sbteReadOnly || $paymentIndex > 0 ? 'disabled' : ''; ?>></div>
                                    <div class="col-md-4"><label class="form-label fw-semibold" for="sbte_payment_<?php echo $paymentIndex; ?>_bank_submission_date"><?php echo $paymentIndex === 0 ? '<span class="badge rounded-circle text-bg-light border text-primary me-1">4</span>' : ''; ?>Submitted To Bank Date</label><input type="date" class="form-control sbte-progress-field sbte-payment-field" id="sbte_payment_<?php echo $paymentIndex; ?>_bank_submission_date" name="payments[<?php echo $paymentIndex; ?>][bank_submission_date]" data-sbte-requires-prerequisites="true" <?php echo $sbteReadOnly || $paymentIndex > 0 ? 'disabled' : ''; ?>></div>
                                    <div class="col-md-4"><label class="form-label fw-semibold" for="sbte_payment_<?php echo $paymentIndex; ?>_challan_number"><?php echo $paymentIndex === 0 ? '<span class="badge rounded-circle text-bg-light border text-primary me-1">5</span>' : ''; ?>Challan Number</label><input type="text" class="form-control sbte-progress-field sbte-payment-field" id="sbte_payment_<?php echo $paymentIndex; ?>_challan_number" name="payments[<?php echo $paymentIndex; ?>][challan_number]" placeholder="e.g. CH-1024" data-sbte-requires-prerequisites="true" <?php echo $sbteReadOnly || $paymentIndex > 0 ? 'disabled' : ''; ?>></div>
                                </div>
                            </section>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <div class="border-top mt-4 pt-4">
                        <h6 class="fw-bold mb-3">Registration Status</h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="form-check form-switch">
                                    <input class="form-check-input sbte-milestone-toggle" type="checkbox" role="switch" id="sbteFormReturnedToggle" <?php echo $sbteReadOnly ? 'disabled' : ''; ?>>
                                    <label class="form-check-label fw-semibold" for="sbteFormReturnedToggle">Form Returned by Student</label>
                                </div>
                                <div class="small text-muted mt-1" id="sbteFormReturnedHelp">Complete the first five fields to enable this status.</div>
                                <div class="mt-2 d-none" id="sbteFormReturnedDateWrap">
                                    <label class="form-label" for="sbte_form_returned_date">Return Received Date</label>
                                    <input type="date" class="form-control sbte-progress-field" id="sbte_form_returned_date" name="form_returned_date" <?php echo $sbteReadOnly ? 'disabled' : ''; ?>>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch">
                                    <input class="form-check-input sbte-milestone-toggle" type="checkbox" role="switch" id="sbteSentToggle" <?php echo $sbteReadOnly ? 'disabled' : ''; ?>>
                                    <label class="form-check-label fw-semibold" for="sbteSentToggle">Sent to SBTE</label>
                                </div>
                                <div class="small text-muted mt-1" id="sbteSentHelp">Mark the form as returned before sending it to SBTE.</div>
                                <div class="mt-2 d-none" id="sbteSentDateWrap">
                                    <label class="form-label" for="sbte_sbte_forward_date">Sent to SBTE Date</label>
                                    <input type="date" class="form-control sbte-progress-field" id="sbte_sbte_forward_date" name="sbte_forward_date" <?php echo $sbteReadOnly ? 'disabled' : ''; ?>>
                                </div>
                            </div>
                        </div>
                    </div>
                    </fieldset>
                    <?php if ($sbteReadOnly): ?>
                    <div class="alert alert-light border mt-4 mb-0"><i class="fas fa-eye me-2 text-primary"></i>This SBTE record is read-only for your account.</div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer px-4 py-3">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                    <?php if (!$sbteReadOnly): ?>
                    <button type="submit" class="btn btn-primary rounded-pill px-4" id="sbteRegistrationSave"><i class="fas fa-check me-1"></i>Save Progress</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>
