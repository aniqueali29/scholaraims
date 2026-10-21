<?php
$sbteReadOnly = empty($can_manage_examination_students);
?>
<div class="modal fade" id="sbteRegistrationModal" tabindex="-1" data-bs-backdrop="static" aria-labelledby="sbteRegistrationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 rounded-4 shadow">
            <div class="modal-header px-4 py-3">
                <div>
                    <h5 class="modal-title fw-bold" id="sbteRegistrationModalLabel"><i class="fas fa-file-signature text-primary me-2"></i>SBTE Registration</h5>
                    <div class="small text-muted">Complete the registration record progressively; every field is optional.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="sbteRegistrationForm">
                <div class="modal-body p-4">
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
                        <span class="badge rounded-pill text-bg-primary" id="sbteProgress">0 of 6 recorded</span>
                    </div>
                    <div class="row g-3">
                        <?php
                        $sbteFields = [
                            ['registration_form_number', 'Registration Form Number', 'text', 'e.g. SBTE-REG-1024'],
                            ['form_issue_date', 'Form Issue Date', 'date', ''],
                            ['total_fees', 'SBTE REG Fees', 'number', '0.00'],
                            ['received_date', 'Submitted To Bank Date', 'date', ''],
                            ['challan_number', 'Challan Number', 'text', 'e.g. CH-1024'],
                            ['sbte_forward_date', 'SBTE Forward Date', 'date', ''],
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
                                <?php echo $type === 'number' ? 'min="0" max="10000000" step="0.01"' : ''; ?>
                                <?php echo $sbteReadOnly ? 'disabled' : ''; ?>>
                        </div>
                        <?php endforeach; ?>
                    </div>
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
