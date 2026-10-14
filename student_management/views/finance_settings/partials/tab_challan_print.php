<?php
/**
 * Finance Settings - Challan & Invoice Printing Tab Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="tab-pane fade <?= $active_tab === 'challan_print' ? 'show active' : '' ?>" id="tab-challan-print" role="tabpanel">
    <div class="card finance-settings-card border-0 shadow-sm rounded-4 p-4">
        <div class="d-flex align-items-center gap-3 mb-4">
            <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fs-card-icon-amber">
                <i class="fas fa-print fs-5"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-0 text-dark">Challan &amp; Invoice Print Settings</h5>
                <p class="text-muted small mb-0">Customize voucher copy names, numbering serial patterns, print padding, and late penalty automation</p>
            </div>
        </div>

        <form id="challanPrintForm" method="POST">
            <input type="hidden" name="action" value="save_challan_print">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

            <!-- Challan Instructions -->
            <div class="mb-4">
                <label class="form-label fw-bold small text-uppercase mb-2 text-muted">CHALLAN FOOTER INSTRUCTIONS</label>
                <textarea class="form-control border-0 bg-light" name="challan_notes" rows="2" placeholder="Note: Please deposit fee by 10th of every month."><?= htmlspecialchars($institution['challan_instructions'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                <div class="form-text small text-muted">Printed at the bottom of student fee receipts and bank deposit slips.</div>
            </div>

            <!-- Copy Labels & Line Padding -->
            <div class="row g-3 mb-4">
                <div class="col-md-8">
                    <label class="form-label fw-bold small text-uppercase mb-2 text-muted">CHALLAN COPY LABELS</label>
                    <textarea class="form-control border-0 bg-light" name="challan_copy_labels" rows="4" placeholder="Bank Copy&#10;Office Copy&#10;Student/Cust File Copy&#10;Student/Customer Copy"><?= htmlspecialchars($institution['challan_copy_labels'] ?? "Bank Copy\nOffice Copy\nStudent/Cust File Copy\nStudent/Customer Copy", ENT_QUOTES, 'UTF-8') ?></textarea>
                    <div class="form-text small text-muted">Specify one copy label per line. Challans print four voucher slips.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold small text-uppercase mb-2 text-muted">MINIMUM FEE LINES</label>
                    <input type="number" min="0" max="20" class="form-control border-0 bg-light fw-semibold" name="challan_line_padding" value="<?= (int)($institution['challan_line_padding'] ?? 1) ?>">
                    <div class="form-text small text-muted">Controls vertical height padding on printed slips for legacy physical voucher layouts.</div>
                </div>
            </div>

            <!-- Serial Pattern & Sequence Scope -->
            <div class="row g-3 mb-4">
                <div class="col-md-7">
                    <label class="form-label fw-bold small text-uppercase mb-2 text-muted">CHALLAN SERIAL NUMBER PATTERN</label>
                    <input type="text" class="form-control border-0 bg-light fw-semibold font-monospace" name="challan_serial_pattern" placeholder="{YEAR_4} - {SEQ_PAD6}" value="<?= htmlspecialchars($institution['challan_serial_pattern'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <div class="form-text small text-muted">Available tokens: <code>{YEAR_4}</code>, <code>{YEAR_2}</code>, <code>{MONTH}</code>, <code>{INVOICE_ID}</code>, <code>{STUDENT_ID}</code>, <code>{SEQ_PAD6}</code>, <code>{CONSUMER_NUMBER}</code>.</div>
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-bold small text-uppercase mb-2 text-muted">SEQUENCE SCOPE</label>
                    <?php $challanScope = $institution['challan_sequence_scope'] ?? 'invoice'; ?>
                    <select class="form-select border-0 bg-light fw-semibold" name="challan_sequence_scope">
                        <option value="invoice" <?= $challanScope === 'invoice' ? 'selected' : '' ?>>Direct Invoice ID (Legacy Default)</option>
                        <option value="institution" <?= $challanScope === 'institution' ? 'selected' : '' ?>>Institution-wide Continuous Sequence</option>
                        <option value="year" <?= $challanScope === 'year' ? 'selected' : '' ?>>Reset Numbering Every Calendar Year</option>
                        <option value="session" <?= $challanScope === 'session' ? 'selected' : '' ?>>Reset Numbering Every Academic Session</option>
                    </select>
                </div>
            </div>

            <hr class="my-4">

            <div class="d-flex align-items-center gap-2 mb-3">
                <i class="fas fa-user-shield text-primary"></i>
                <h6 class="fw-bold mb-0 text-dark">Admission Desk Collection Access</h6>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">Provisional Admission Workflow</label>
                    <div class="form-check form-switch bg-light rounded-3 px-3 py-2 d-flex align-items-center gap-2">
                        <input class="form-check-input ms-0" type="checkbox" role="switch" id="provisionalAdmissionEnabled" name="provisional_admission_enabled" value="1" <?= !empty($sms_settings['provisional_admission_enabled']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="provisionalAdmissionEnabled">Enable paid-form provisional admissions</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1" for="provisionalSeatHoldHours">Provisional Seat Hold</label>
                    <div class="input-group">
                        <input type="number" min="1" max="720" class="form-control border-0 bg-light fw-semibold" id="provisionalSeatHoldHours" name="provisional_seat_hold_hours" value="<?= (int)($sms_settings['provisional_seat_hold_hours'] ?? 72) ?>" required>
                        <span class="input-group-text border-0 bg-light text-muted">hours</span>
                    </div>
                    <div class="form-text small text-muted">Unpaid provisional seats expire after this period.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">Form Voucher Access</label>
                    <div class="form-check form-switch bg-light rounded-3 px-3 py-2 d-flex align-items-center gap-2">
                        <input class="form-check-input ms-0" type="checkbox" role="switch" id="admissionCollectFormVouchers" name="admission_collect_form_vouchers_enabled" value="1" <?= !empty($sms_settings['admission_collect_form_vouchers_enabled']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="admissionCollectFormVouchers">Allow admission form voucher collection</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">Transfer Challan Access</label>
                    <div class="form-check form-switch bg-light rounded-3 px-3 py-2 d-flex align-items-center gap-2">
                        <input class="form-check-input ms-0" type="checkbox" role="switch" id="admissionCollectShiftTransfer" name="admission_collect_shift_transfer_enabled" value="1" <?= !empty($sms_settings['admission_collect_shift_transfer_enabled']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="admissionCollectShiftTransfer">Allow transfer challan collection</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">Student Invoice Access</label>
                    <div class="form-check form-switch bg-light rounded-3 px-3 py-2 d-flex align-items-center gap-2">
                        <input class="form-check-input ms-0" type="checkbox" role="switch" id="admissionCollectStudentInvoices" name="admission_collect_student_invoices_enabled" value="1" <?= !empty($sms_settings['admission_collect_student_invoices_enabled']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="admissionCollectStudentInvoices">Allow student invoice collection</label>
                    </div>
                </div>
                <div class="col-12">
                    <div class="alert alert-light border small text-muted mb-0">
                        Student invoice collection also requires the operator's <strong>Fee Invoices - Collect Payments</strong> role permission.
                    </div>
                </div>
            </div>

            <hr class="my-4">

            <div class="d-flex align-items-center gap-2 mb-3">
                <i class="fas fa-calendar-alt text-primary"></i>
                <h6 class="fw-bold mb-0 text-dark">Incremental Billing Cycle</h6>
            </div>

            <?php
            $monthNames = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            $billingStartMonth = (int)($sms_settings['billing_cycle_start_month'] ?? 7);
            $billingFinalMonth = (int)($sms_settings['billing_final_settlement_month'] ?? 4);
            $billingCatchUp = (string)($sms_settings['billing_catch_up_policy'] ?? 'one_current_charge');
            ?>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1" for="billingCycleStartMonth">Cycle Start Month</label>
                    <select class="form-select border-0 bg-light fw-semibold" id="billingCycleStartMonth" name="billing_cycle_start_month" required>
                        <?php foreach ($monthNames as $number => $label): ?>
                            <option value="<?= $number ?>" <?= $billingStartMonth === $number ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1" for="billingFinalSettlementMonth">Final Settlement Month</label>
                    <select class="form-select border-0 bg-light fw-semibold" id="billingFinalSettlementMonth" name="billing_final_settlement_month" required>
                        <?php foreach ($monthNames as $number => $label): ?>
                            <option value="<?= $number ?>" <?= $billingFinalMonth === $number ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1" for="billingCatchUpPolicy">Missed-Month Policy</label>
                    <select class="form-select border-0 bg-light fw-semibold" id="billingCatchUpPolicy" name="billing_catch_up_policy" required>
                        <option value="one_current_charge" <?= $billingCatchUp === 'one_current_charge' ? 'selected' : '' ?>>One current charge</option>
                        <option value="all_due_charges" <?= $billingCatchUp === 'all_due_charges' ? 'selected' : '' ?>>All missed charges</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small text-muted mb-1">Closing-Month Settlement</label>
                    <div class="form-check form-switch bg-light rounded-3 px-3 py-2 d-flex align-items-center gap-2">
                        <input class="form-check-input ms-0" type="checkbox" role="switch" id="billingFinalSettlementEnabled" name="billing_final_settlement_enabled" value="1" <?= !empty($sms_settings['billing_final_settlement_enabled']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="billingFinalSettlementEnabled">Enable final settlement in the closing month</label>
                    </div>
                </div>
                <div class="col-12">
                    <div class="alert alert-light border small text-muted mb-0">
                        Installment amounts come from each student's assigned fee package. These settings control timing only.
                    </div>
                </div>
            </div>

            <hr class="my-4">

            <!-- Late Fee Automation Section -->
            <div class="d-flex align-items-center gap-2 mb-3">
                <i class="fas fa-clock text-warning"></i>
                <h6 class="fw-bold mb-0 text-dark">Overdue &amp; Late Fee Automation Policy</h6>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">Penalty Status</label>
                    <div class="form-check form-switch bg-light rounded-3 px-3 py-2 d-flex align-items-center gap-2">
                        <input class="form-check-input ms-0" type="checkbox" role="switch" id="lateFeeEnabled" name="late_fee_enabled" value="1" <?= !empty($sms_settings['late_fee_enabled']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="lateFeeEnabled">Enable late fees</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">Penalty Type</label>
                    <select id="lateFeeType" class="form-select border-0 bg-light fw-semibold" name="late_fee_type">
                        <option value="fixed" <?= ($sms_settings['late_fee_type'] ?? 'fixed') === 'fixed' ? 'selected' : '' ?>>Fixed Fine</option>
                        <option value="percentage" <?= ($sms_settings['late_fee_type'] ?? '') === 'percentage' ? 'selected' : '' ?>>% Percentage of Total</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">Fine Amount</label>
                    <div class="input-group">
                        <span class="input-group-text border-0 bg-light text-muted fw-semibold" id="lateFeeUnit"><?= (($sms_settings['late_fee_type'] ?? 'fixed') === 'percentage' ? '%' : (defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.')) ?></span>
                        <input type="number" step="0.01" class="form-control border-0 bg-light fw-semibold" name="late_fee_value" value="<?= floatval($sms_settings['late_fee_value'] ?? 0) ?>">
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">Grace Days Before Fine</label>
                    <input type="number" min="0" class="form-control border-0 bg-light fw-semibold" name="late_fee_grace" value="<?= (int)($sms_settings['late_fee_grace_days'] ?? 0) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">Print Behavior</label>
                    <div class="form-check form-switch bg-light rounded-3 px-3 py-2 d-flex align-items-center gap-2">
                        <input class="form-check-input ms-0" type="checkbox" role="switch" id="lateFeeApplyOnPrint" name="late_fee_apply_on_print" value="1" <?= !empty($sms_settings['late_fee_apply_on_print']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="lateFeeApplyOnPrint">Apply while printing</label>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary rounded-pill px-4 py-2.5 fw-bold shadow-sm">
                    <i class="fas fa-save me-2"></i>Save Challan &amp; Billing Settings
                </button>
            </div>
        </form>
    </div>
</div>
