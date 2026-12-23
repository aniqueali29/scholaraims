<?php
defined('APP_SECURE') or define('APP_SECURE', true);
$isCreated = ($result['status'] ?? '') === 'success' && !empty($result['student_id']);
$challanTokens = $result['challan_tokens'] ?? [];
$printUrl = $challanTokens && empty($result['fee_exemption_pending'])
    ? 'print-bulk-challans?' . http_build_query(['tokens' => implode(',', $challanTokens)])
    : '';
$isModal = !empty($_GET['modal']);
$resultStatus = (string)($notice['status'] ?? '');
$studentsCssFile = __DIR__ . '/../../assets/css/students.css';
$studentsCssVersion = getAssetVersion() . '_' . (file_exists($studentsCssFile) ? filemtime($studentsCssFile) : '1');
?>
<?php if ($isModal): ?>
<link rel="stylesheet" href="assets/css/students.css?v=<?= htmlspecialchars($studentsCssVersion, ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>
<div class="<?= $isModal ? '' : 'sa-module-page finance-container' ?>" data-provisional-admission data-result-status="<?= htmlspecialchars($resultStatus, ENT_QUOTES, 'UTF-8') ?>" data-class-sections="<?= htmlspecialchars(json_encode($classSections), ENT_QUOTES, 'UTF-8') ?>" data-capacity-url="<?= htmlspecialchars('provisional_admission.php?action=capacity&ajax=1&voucher_ref=' . rawurlencode((string)($voucher['voucher_no'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" data-roll-preview-url="<?= htmlspecialchars('provisional_admission.php?action=roll_preview&ajax=1&voucher_ref=' . rawurlencode((string)($voucher['voucher_no'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" data-plans-url="<?= htmlspecialchars('provisional_admission.php?action=eligible_plans&ajax=1&voucher_ref=' . rawurlencode((string)($voucher['voucher_no'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" data-session-id="<?= (int)($voucher['session_id'] ?? 0) ?>" data-currency-symbol="<?= htmlspecialchars(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.', ENT_QUOTES, 'UTF-8') ?>">
    <?php if (!$isModal): ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                <i class="fas fa-user-clock text-primary"></i>
                <span>Reserve Seat &amp; Generate Fee Challans</span>
            </h4>
            <div class="text-muted small">Reserve a seat and generate admission challans from a paid form.</div>
        </div>
        <a href="admission_form_vouchers.php" data-module="admission_form_vouchers.php" class="btn btn-outline-secondary rounded-pill px-4">
            <i class="fas fa-arrow-left me-1"></i> Admission Intake
        </a>
    </div>
    <?php endif; ?>

    <?php if ($notice): ?>
        <div class="alert <?= ($notice['status'] ?? '') === 'success' ? 'alert-success' : 'alert-danger' ?> border-0 shadow-sm" role="alert">
            <?= htmlspecialchars((string)($notice['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <?php if (empty($workflowEnabled)): ?>
        <div class="alert alert-warning border-0 shadow-sm">The provisional admission workflow is disabled in Finance Settings.</div>
    <?php elseif ($isCreated): ?>
        <section class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <div class="small text-muted text-uppercase fw-bold">Temporary Admission Reference</div>
                    <div class="fs-4 fw-bold font-monospace text-dark"><?= htmlspecialchars((string)$result['provisional_reference'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="small text-muted">Seat Reserved - Payment Pending. Held until <?= htmlspecialchars((string)($result['seat_reserved_until_display'] ?? $result['seat_reserved_until']), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <?php if ($printUrl !== ''): ?>
                        <a href="<?= htmlspecialchars($printUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-primary rounded-pill px-4">
                            <i class="fas fa-print me-1"></i> Print Challans
                        </a>
                    <?php endif; ?>
                    <a href="students?context=admission&amp;admission_queue=awaiting_payment" data-module="students.php?context=admission&amp;admission_queue=awaiting_payment" class="btn btn-outline-primary rounded-pill px-4">
                        <i class="fas fa-list-check me-1"></i> Admission Queue
                    </a>
                </div>
            </div>
        </section>
    <?php elseif ($voucher): ?>
        <section class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4">
                <div class="row g-3 align-items-center">
                    <div class="col-md-3">
                        <div class="small text-muted">Paid Form</div>
                        <div class="fw-bold font-monospace"><?= htmlspecialchars((string)$voucher['voucher_no'], ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="col-md-3">
                        <div class="small text-muted">Candidate</div>
                        <div class="fw-bold"><?= htmlspecialchars((string)$voucher['candidate_name'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="small text-muted"><?= htmlspecialchars((string)($voucher['father_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="col-md-3">
                        <div class="small text-muted">Technology</div>
                        <div class="fw-bold" id="provisionalCapacityTechnology"><?= htmlspecialchars((string)($voucher['technology_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="small text-muted"><?= htmlspecialchars((string)($voucher['session_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="col-md-3">
                        <div class="small text-muted">Year 1 seat availability</div>
                        <?php if (!empty($capacity['is_unlimited'])): ?>
                            <div class="fw-bold text-success" id="provisionalCapacityValue">Available</div>
                        <?php else: ?>
                            <div class="fw-bold <?= !empty($capacity['is_full']) ? 'text-danger' : 'text-success' ?>" id="provisionalCapacityValue">
                                <?= (int)($capacity['available_seats'] ?? 0) ?> of <?= (int)($capacity['seat_capacity'] ?? 0) ?> available
                            </div>
                        <?php endif; ?>
                        <div class="small text-muted"><?= (int)$seatHoldHours ?>-hour provisional hold</div>
                        <div class="small text-muted">If reserved now: until <?= htmlspecialchars($provisionalDeadlineLabel, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                </div>
            </div>
        </section>

        <?php if (!empty($voucher['student_id'])): ?>
            <?php $existingAdmissionUrl = 'students.php?' . http_build_query(['context' => 'admission', 'status' => 'all', 'search_roll' => (string)($voucher['linked_roll_no'] ?? '')]); ?>
            <div class="alert alert-info border-0 shadow-sm d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span>This form is already linked to an admission for <strong><?= htmlspecialchars((string)($voucher['linked_student_name'] ?? $voucher['candidate_name']), ENT_QUOTES, 'UTF-8') ?></strong>.</span>
                <a class="btn btn-sm btn-outline-primary rounded-pill" href="<?= htmlspecialchars($existingAdmissionUrl, ENT_QUOTES, 'UTF-8') ?>" data-module="<?= htmlspecialchars($existingAdmissionUrl, ENT_QUOTES, 'UTF-8') ?>">
                    <i class="fas fa-arrow-up-right-from-square me-1"></i> Open Admission
                </a>
            </div>
        <?php elseif (($voucher['status'] ?? '') !== 'paid'): ?>
            <div class="alert alert-warning border-0 shadow-sm">This form is not available for a new provisional admission.</div>
        <?php else: ?>
            <?php if (!empty($capacity['is_full'])): ?>
                <form method="post" action="provisional_admission.php" class="card border-0 shadow-sm rounded-4 mb-4 js-provisional-admission-form">
                    <div class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="join_waitlist">
                        <input type="hidden" name="voucher_ref" value="<?= htmlspecialchars((string)$voucher['voucher_no'], ENT_QUOTES, 'UTF-8') ?>">
                        <div>
                            <h6 class="fw-bold text-dark mb-1">First-year intake is full</h6>
                            <div class="small text-muted">Join the queue for this technology, or choose an available alternate below.</div>
                        </div>
                        <button type="submit" class="btn btn-outline-primary rounded-pill px-4">
                            <i class="fas fa-list-ol me-1"></i> Join Waitlist
                        </button>
                    </div>
                </form>
            <?php endif; ?>
            <form method="post" action="provisional_admission.php" class="card border-0 shadow-sm rounded-4 js-provisional-admission-form">
                <div class="card-body p-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="voucher_ref" value="<?= htmlspecialchars((string)$voucher['voucher_no'], ENT_QUOTES, 'UTF-8') ?>">

                    <h6 class="fw-bold text-dark mb-3">Placement and Fee Plan</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted" for="provisionalTechnology">Technology / Program</label>
                            <select class="form-select" name="technology_id" id="provisionalTechnology" required>
                                <?php foreach ($technologies as $technology): ?>
                                    <option value="<?= (int)$technology['id'] ?>" data-department-id="<?= (int)$technology['dept_id'] ?>" <?= (int)$technology['id'] === (int)$voucher['technology_id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars((string)$technology['tech_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Changing this selection records an alternate placement.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted" for="provisionalClass">Class / Grade</label>
                            <select class="form-select" name="class_name" id="provisionalClass" required>
                                <option value="">Select class</option>
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?= htmlspecialchars((string)$class, ENT_QUOTES, 'UTF-8') ?>" data-academic-year="<?= (int)($classYears[(string)$class] ?? 0) ?>"><?= htmlspecialchars((string)$class, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted" for="provisionalSection">Section</label>
                            <select class="form-select" name="section" id="provisionalSection" required disabled>
                                <option value="">Select class first</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted" for="provisionalShift">Shift</label>
                            <select class="form-select" name="shift" id="provisionalShift" required>
                                <?php foreach (AcademicShiftService::names($conn, (int)$institution['id']) as $period): ?><option value="<?= htmlspecialchars($period) ?>"><?= htmlspecialchars($period) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted" for="provisionalAdmissionType">Admission Type</label>
                            <select class="form-select" name="admission_type" id="provisionalAdmissionType">
                                <option value="regular">Regular</option>
                                <option value="direct_2nd_year">Direct 2nd Year</option>
                            </select>
                            <div class="form-text" id="provisionalAdmissionTypeHelp">Regular starts in the selected class. Direct entry must start in an academic Year 2 class.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted" for="provisionalEnrollmentDate">Enrollment Date</label>
                            <input type="date" class="form-control" name="enrollment_date" id="provisionalEnrollmentDate" value="<?= htmlspecialchars($today, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="col-12">
                            <div class="rounded-3 border bg-light px-3 py-3 d-flex flex-wrap align-items-center justify-content-between gap-2" aria-live="polite">
                                <div>
                                    <div class="small fw-bold text-muted text-uppercase">Expected Roll Number</div>
                                    <div class="small text-muted">Assigned only after the admission process is completed. Until then, it remains available in the roll-number pool.</div>
                                </div>
                                <div class="fs-5 fw-bold font-monospace text-primary" id="provisionalRollPreview">Select class and section</div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="fee-plans-builder-card provisional-fee-plans-builder">
                                <div class="provisional-fee-header">
                                    <div class="provisional-fee-heading">
                                        <div class="fee-plans-header-icon"><i class="fas fa-file-invoice-dollar"></i></div>
                                        <div>
                                            <div class="small text-dark fw-bold">Assigned Fee Packages</div>
                                            <div class="provisional-fee-heading-copy">Package values come from Fee Management. Admission and the amount due now are invoiced; future tuition charges are issued gradually.</div>
                                        </div>
                                    </div>
                                    <div class="provisional-fee-concession">
                                        <label class="fee-plan-label" for="provisionalConcession">Concession</label>
                                        <select class="form-select fee-plan-control" name="concession_type" id="provisionalConcession">
                                            <?php foreach (['None', 'Quarter', 'Half', 'Full', 'Exempted'] as $concession): ?>
                                                <option value="<?= htmlspecialchars($concession, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($concession, ENT_QUOTES, 'UTF-8') ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="provisional-approval-fields d-none" id="provisionalExemptionFields">
                                    <div class="provisional-exemption-scope d-none" id="provisionalExemptionScopeFields">
                                        <div>
                                            <label class="fee-plan-label provisional-field-label" for="provisionalExemptionScope"><span>What should be exempted? <span class="text-danger">*</span></span></label>
                                            <select class="form-select fee-plan-control" name="exemption_scope" id="provisionalExemptionScope" disabled>
                                                <option value="">Select exemption scope</option>
                                                <option value="admission">Admission fee only</option>
                                                <option value="tuition">Tuition fee package only</option>
                                                <option value="both">Admission and tuition fee packages</option>
                                            </select>
                                        </div>
                                        <div class="provisional-exemption-scope-note"><i class="fas fa-circle-info" aria-hidden="true"></i><span>The approval request and final decision will apply only to this selected fee scope.</span></div>
                                    </div>
                                    <div class="provisional-approval-reason">
                                        <label class="fee-plan-label provisional-field-label" for="provisionalExemptionReason"><span>Concession reason <span class="text-danger">*</span></span></label>
                                        <textarea class="form-control fee-plan-control" name="exemption_reason" id="provisionalExemptionReason" maxlength="500" rows="2" placeholder="Why should this concession be approved?"></textarea>
                                    </div>
                                    <div class="provisional-approval-reference">
                                        <label class="fee-plan-label provisional-field-label" for="provisionalExemptionReference"><span>External office-order reference</span><span class="provisional-optional-label">Optional</span></label>
                                        <input class="form-control fee-plan-control" name="exemption_external_reference" id="provisionalExemptionReference" maxlength="150" placeholder="Only if a written order already exists">
                                        <div class="form-text">ScholarAIMS generates the request number automatically. The selected concession is applied only after authorized approval.</div>
                                    </div>
                                    <div class="provisional-approval-approvers" id="provisionalApproverContainer">
                                        <label class="fee-plan-label provisional-field-label" for="provisionalApproverSearch"><span>Assign approval to <span class="text-danger">*</span></span></label>
                                        <?php if (empty($eligibleApprovers)): ?>
                                            <div class="alert alert-warning py-2 px-3 small border-0 mb-0">
                                                <i class="fas fa-triangle-exclamation me-1"></i> No other active staff members with Concession Approval permission were found. An administrator must grant 'Approve Fee Concessions' to an authorized staff account before submitting this request.
                                            </div>
                                        <?php else: ?>
                                            <div class="provisional-approver-box" id="provisionalApproverBox">
                                                <div class="provisional-approver-search">
                                                    <i class="fas fa-search" aria-hidden="true"></i>
                                                    <input type="text" id="provisionalApproverSearch" placeholder="Search eligible approvers by name or designation..." autocomplete="off" aria-label="Search eligible approvers">
                                                </div>
                                                <div class="provisional-approvers-list" role="group" aria-label="Assign eligible approvers">
                                                    <?php foreach ($eligibleApprovers as $approver): ?>
                                                        <div class="form-check approver-item" data-approver-name="<?= htmlspecialchars(strtolower((string)$approver['name'] . ' ' . (string)($approver['designation'] ?? '') . ' ' . (string)($approver['role'] ?? '')), ENT_QUOTES, 'UTF-8') ?>">
                                                            <input class="form-check-input js-approver-checkbox" type="checkbox" name="approver_user_ids[]" value="<?= (int)$approver['id'] ?>" id="approver_<?= (int)$approver['id'] ?>">
                                                            <label class="form-check-label w-100 cursor-pointer d-flex justify-content-between align-items-center" for="approver_<?= (int)$approver['id'] ?>">
                                                                <span class="fw-medium text-dark"><?= htmlspecialchars((string)$approver['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                                                <span class="provisional-approver-role"><?= htmlspecialchars(!empty($approver['designation']) ? (string)$approver['designation'] : ucwords(str_replace('_', ' ', (string)$approver['role'])), ENT_QUOTES, 'UTF-8') ?></span>
                                                            </label>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                                <div class="provisional-approver-summary">
                                                    <span id="provisionalApproverSelectedCount">0 approvers selected</span>
                                                    <span>First decision wins atomically</span>
                                                </div>
                                            </div>
                                            <div class="form-text">Selected staff receive the request in My Approvals. An email notification is also sent when they have a deliverable address.</div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="fee-plan-row admission-fee-plan-row" data-provisional-fee-row data-billing-mode="one_time">
                                    <div class="fee-plan-row-inner">
                                        <div class="fee-plan-col-plan">
                                            <div class="fee-plan-label"><span>Admission Package <span class="text-danger">*</span></span><span class="fee-plan-meta-badge plan-badge d-none"></span></div>
                                            <select class="form-select fee-plan-control provisional-fee-plan-select" name="admission_plan_id" id="provisionalAdmissionPlan" required>
                                                <option value="">Select admission package</option>
                                                <?php foreach ($admissionPlans as $plan): ?>
                                                    <option value="<?= (int)$plan['id'] ?>" data-type="<?= htmlspecialchars((string)$plan['plan_type'], ENT_QUOTES, 'UTF-8') ?>" data-amount="<?= htmlspecialchars((string)$plan['total_amount'], ENT_QUOTES, 'UTF-8') ?>" data-tuition-amount="<?= htmlspecialchars((string)($plan['tuition_amount'] ?? 0), ENT_QUOTES, 'UTF-8') ?>" data-discount-policies="<?= htmlspecialchars(json_encode($plan['discount_policies'] ?? []), ENT_QUOTES, 'UTF-8') ?>" data-session-id="<?= (int)($plan['session_id'] ?? 0) ?>" data-department-id="<?= (int)($plan['department_id'] ?? 0) ?>" data-technology-id="<?= (int)($plan['technology_id'] ?? 0) ?>" data-class-name="<?= htmlspecialchars((string)($plan['applies_to_class'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$plan['formatted_label'], ENT_QUOTES, 'UTF-8') ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="fee-plan-col-mode">
                                            <div class="fee-plan-label">Billing Mode</div>
                                            <select class="form-select fee-plan-control" name="admission_billing_mode" id="provisionalAdmissionBillingMode">
                                                <option value="one_time">Pay at Once</option>
                                                <?php if ($canSetAdmissionInstallmentTerms): ?><option value="installments">Admission Installments</option><?php endif; ?>
                                            </select>
                                        </div>
                                        <div class="fee-plan-col-installments">
                                            <div class="fee-plan-label">Installments</div>
                                            <input type="number" class="form-control fee-plan-control d-none" name="admission_installment_count" id="provisionalAdmissionInstallments" min="2" max="14" value="4" disabled>
                                            <input type="text" class="form-control fee-plan-control" value="N/A" aria-label="Installments not used for pay at once" data-admission-one-time-placeholder disabled>
                                        </div>
                                        <div class="fee-plan-col-installments">
                                            <div class="fee-plan-label">First Billing Count</div>
                                            <input type="number" class="form-control fee-plan-control text-center d-none" name="admission_initial_installment_count" id="provisionalAdmissionInitialInstallments" min="1" max="3" value="1" disabled>
                                            <input type="text" class="form-control fee-plan-control" value="N/A" aria-label="First billing count not used for pay at once" data-admission-one-time-placeholder disabled>
                                        </div>
                                        <div class="fee-plan-col-due">
                                            <div class="fee-plan-label">Due Date</div>
                                            <input type="date" class="form-control fee-plan-control" name="admission_due_date" value="<?= htmlspecialchars($admissionPackageDueDate, ENT_QUOTES, 'UTF-8') ?>" required aria-label="Admission package due date">
                                        </div>
                                    </div>
                                    <div class="fee-plan-row-inner d-none" id="provisionalAdmissionInstallmentFields">
                                        <div class="fee-plan-col-installments">
                                            <div class="fee-plan-label">Pay Now</div>
                                            <input type="number" class="form-control fee-plan-control" name="admission_first_amount" id="provisionalAdmissionFirstAmount" min="0.01" step="0.01" placeholder="e.g. 5000" disabled>
                                        </div>
                                        <div class="fee-plan-col-installments">
                                            <div class="fee-plan-label">Later Payment</div>
                                            <input type="text" class="form-control fee-plan-control" id="provisionalAdmissionLaterAmount" value="" readonly aria-label="Amount of each later admission installment">
                                        </div>
                                        <div class="fee-plan-col-installments">
                                            <div class="fee-plan-label">Every (months)</div>
                                            <input type="number" class="form-control fee-plan-control" name="admission_interval_months" id="provisionalAdmissionIntervalMonths" min="1" max="12" value="1" disabled>
                                        </div>
                                        <div class="fee-plan-col-plan">
                                            <div class="fee-plan-label">Management-Approved Terms (Optional)</div>
                                            <input type="text" class="form-control fee-plan-control" name="admission_arrangement_notes" id="provisionalAdmissionArrangementNotes" maxlength="500" placeholder="Optional payment arrangement notes" disabled>
                                        </div>
                                    </div>
                                    <div class="form-text mt-1 d-none" id="provisionalAdmissionInstallmentHelp">First Billing Count groups that many admission installments into the Pay Now challan. The full package remains payable; tuition billing starts no earlier than the month after the admission balance is fully paid.</div>
                                </div>

                                <div class="fee-plan-row tuition-terms" data-provisional-fee-row data-billing-mode="installments">
                                    <div class="fee-plan-row-inner">
                                        <div class="fee-plan-col-plan">
                                            <div class="fee-plan-label"><span>Tuition Package <span class="text-danger">*</span></span><span class="fee-plan-meta-badge plan-badge d-none"></span></div>
                                            <select class="form-select fee-plan-control provisional-fee-plan-select" name="tuition_plan_id" id="provisionalTuitionPlan" required>
                                                <option value="">Select tuition package</option>
                                                <?php foreach ($tuitionPlans as $plan): ?>
                                                    <option value="<?= (int)$plan['id'] ?>" data-type="<?= htmlspecialchars((string)$plan['plan_type'], ENT_QUOTES, 'UTF-8') ?>" data-amount="<?= htmlspecialchars((string)$plan['total_amount'], ENT_QUOTES, 'UTF-8') ?>" data-tuition-amount="<?= htmlspecialchars((string)($plan['tuition_amount'] ?? 0), ENT_QUOTES, 'UTF-8') ?>" data-discount-policies="<?= htmlspecialchars(json_encode($plan['discount_policies'] ?? []), ENT_QUOTES, 'UTF-8') ?>" data-session-id="<?= (int)($plan['session_id'] ?? 0) ?>" data-department-id="<?= (int)($plan['department_id'] ?? 0) ?>" data-technology-id="<?= (int)($plan['technology_id'] ?? 0) ?>" data-class-name="<?= htmlspecialchars((string)($plan['applies_to_class'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$plan['formatted_label'], ENT_QUOTES, 'UTF-8') ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="fee-plan-col-plan">
                                            <div class="fee-plan-label">Payment Discount</div>
                                            <select class="form-select fee-plan-control" name="tuition_discount_policy_id" id="provisionalTuitionDiscountPolicy"
                                                aria-label="Tuition payment discount" data-rates="<?= json_encode($canSetAdmissionInstallmentTerms ? ProvisionalAdmissionService::INSTALLMENT_DISCOUNTS : []) ?>">
                                                <option value="">No payment discount</option>
                                            </select>
                                        </div>
                                        <div class="fee-plan-col-mode">
                                            <div class="fee-plan-label">Billing Mode</div>
                                            <select class="form-select fee-plan-control" name="tuition_billing_mode" id="provisionalTuitionBillingMode">
                                                <option value="installments">Installments</option>
                                                <option value="one_time">Pay at Once</option>
                                                <option value="deferred">Promise / Deferred Balance</option>
                                            </select>
                                        </div>
                                        <div class="fee-plan-col-installments">
                                            <div class="fee-plan-label">Installments</div>
                                            <input type="number" class="form-control fee-plan-control text-center" name="installment_count" id="provisionalInstallments" min="2" max="14" value="8" required>
                                        </div>
                                        <div class="fee-plan-col-installments" data-monthly-field>
                                            <div class="fee-plan-label" id="provisionalTuitionCountLabel">Due Now</div>
                                            <input type="number" class="form-control fee-plan-control text-center" name="initial_installment_count" id="provisionalInitialInstallments" min="0" max="13" value="1" required title="Set 0 to collect admission only now and start tuition next month">
                                        </div>
                                        <div class="fee-plan-col-installments" data-installment-field>
                                            <div class="fee-plan-label" id="provisionalTuitionFirstLabel">First Tuition Amount</div>
                                            <input type="number" class="form-control fee-plan-control" name="first_installment_amount" id="provisionalFirstAmount" min="0.01" step="0.01" placeholder="Auto split">
                                        </div>
                                        <div class="fee-plan-col-installments" data-monthly-field>
                                            <div class="fee-plan-label">Regular amount</div>
                                            <input type="number" class="form-control fee-plan-control" name="recurring_amount" id="provisionalRecurringAmount" min="0.01" step="0.01" placeholder="Auto split">
                                            <input type="hidden" name="second_installment_amount" id="provisionalSecondAmount">
                                        </div>
                                        <div class="fee-plan-col-installments" data-monthly-field>
                                            <div class="fee-plan-label">Every (months)</div>
                                            <input type="number" class="form-control fee-plan-control text-center" name="interval_months" id="provisionalIntervalMonths" min="1" max="12" value="1">
                                        </div>
                                        <div class="fee-plan-col-due">
                                            <div class="fee-plan-label" id="provisionalTuitionDateLabel">First Due Date</div>
                                            <input type="date" class="form-control fee-plan-control" name="first_due_date" id="provisionalDueDate" value="<?= htmlspecialchars($tuitionFirstDueDate, ENT_QUOTES, 'UTF-8') ?>" aria-describedby="provisionalTuitionDateHelp" required>
                                        </div>
                                        <div class="fee-plan-col-due d-none" data-promise-field>
                                            <div class="fee-plan-label">Promise Due Date</div>
                                            <input type="date" class="form-control fee-plan-control" name="promise_due_date" id="provisionalPromiseDueDate" min="<?= htmlspecialchars($provisionalDueDate, ENT_QUOTES, 'UTF-8') ?>">
                                        </div>
                                        <div class="fee-plan-col-plan d-none" data-arrangement-notes>
                                            <div class="fee-plan-label">Approved Terms / Notes</div>
                                            <input type="text" class="form-control fee-plan-control" name="arrangement_notes" id="provisionalArrangementNotes" maxlength="500" placeholder="Optional management-approved terms">
                                        </div>
                                    </div>
                                    <div class="form-text mt-1 d-none" id="provisionalTuitionDateHelp">This date is the earliest allowed tuition date, not a scheduled bill. Tuition billing starts in the month after the admission balance is fully paid, or on this date if later.</div>
                                    <div class="form-text mt-1" id="provisionalTuitionScheduleHelp" aria-live="polite"></div>
                                </div>

                                <div id="provisionalFeePlansPayableSummary" class="fee-plan-total-summary d-none" aria-live="polite">
                                    <div class="fee-plan-summary-row fee-plan-summary-head">
                                        <span>Package</span><span>Regular</span><span>Discount / concession</span><span>Net Payable</span><span>Initial Challans</span><span>Installments</span>
                                    </div>
                                    <div id="provisionalFeePlansSummaryRows"></div>
                                </div>
                                <div id="provisionalAdmissionDepositNote" class="alert alert-info py-2 px-3 small mt-2 mb-0 d-none" aria-live="polite"></div>
                                <div class="form-text mt-2">These are billing due dates from Finance Settings and can be changed for this admission. The seat reservation expires separately: <?= htmlspecialchars($provisionalDeadlineLabel, ENT_QUOTES, 'UTF-8') ?>.</div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 border-top mt-4 pt-4">
                        <div class="small text-muted">The displayed roll number is a preview. The official roll number and student login are created only after payment, details, and final confirmation.</div>
                        <button type="submit" class="btn btn-primary rounded-pill px-4">
                            <i class="fas fa-file-invoice-dollar me-1"></i> Reserve Seat &amp; Generate Fee Challans
                        </button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php if (!$isModal): ?>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/provisional_admission.js?v=<?= filemtime(__DIR__ . '/../../assets/js/provisional_admission.js') ?>"></script>
<?php endif; ?>
