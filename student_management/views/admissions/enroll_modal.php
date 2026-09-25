<?php
/**
 * ScholarAIMS - Finalize Enrollment Conversion Modal Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Enrollment Modal -->
<div id="enrollModal" class="details-overlay">
    <div class="details-modal enroll-modal-dialog">
        <div class="details-header enroll-modal-header">
            <div>
                <h5 class="fw-600 mb-0 enroll-modal-title">Finalize Enrollment</h5>
                <p class="enroll-modal-subtitle">Convert approved submission to a student record</p>
            </div>
            <button data-admissions-action="close-enroll" class="admissions-modal-close">&times;</button>
        </div>
        <div class="details-body">
            <form id="enrollForm">
                <input type="hidden" name="submission_id" id="enrollSubId">
                <div class="enroll-form-grid">
                    <div class="enroll-input-group">
                        <label class="enroll-label">Full Name</label>
                        <input type="text" name="full_name" id="ef_name" class="enroll-input" required>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Roll Number</label>
                        <input type="text" name="roll_no" id="ef_roll" class="enroll-input" placeholder="Leave blank to auto-generate">
                        <small class="text-muted">Leave blank when this institution uses automatic roll numbering.</small>
                    </div>
                </div>
                <div class="enroll-form-grid mt-4">
                    <div class="enroll-input-group">
                        <label class="enroll-label">Academic Session</label>
                        <select name="session_id" id="ef_session" class="enroll-input" required></select>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Class Name</label>
                        <select name="class_name" id="ef_class" class="enroll-input" required></select>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Admission Type</label>
                        <select name="admission_type" id="ef_admission_type" class="enroll-input">
                            <option value="regular">Regular</option>
                            <option value="direct_2nd_year">Direct 2nd Year / Lateral</option>
                            <option value="transfer">Transfer</option>
                            <option value="readmission">Readmission</option>
                        </select>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Shift</label>
                        <select name="shift" id="ef_shift" class="enroll-input">
                            <option value="Morning">Morning</option>
                            <option value="Evening">Evening</option>
                            <option value="Weekend">Weekend</option>
                        </select>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Program Group</label>
                        <select name="department_id" id="ef_dept" class="enroll-input" required></select>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Technology/Course</label>
                        <select name="technology_id" id="ef_tech" class="enroll-input" required></select>
                        <div class="enroll-quota-feedback mt-1 is-hidden" id="enrollSeatQuotaNotice">
                            <span class="badge bg-light text-dark border px-2 py-1 enroll-quota-badge" id="enrollSeatQuotaBadge">
                                <i class="fas fa-chart-pie text-primary me-1"></i><span id="enrollSeatQuotaText">Seats: Available</span>
                            </span>
                        </div>
                        <div class="mt-1 is-hidden" id="enrollSeatQuotaOverrideWrap">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="override_quota" id="ef_override_quota" value="1">
                                <label class="form-check-label text-danger small fw-bold enroll-quota-override-label" for="ef_override_quota">
                                    Override seat quota limit
                                </label>
                            </div>
                            <input type="text" name="override_quota_reason" id="ef_override_quota_reason" class="enroll-input mt-2" maxlength="255" placeholder="Required override reason">
                        </div>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Phone Number</label>
                        <input type="text" name="phone" id="ef_phone" class="enroll-input">
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Email Address</label>
                        <input type="email" name="email" id="ef_email" class="enroll-input">
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Section</label>
                        <input type="text" name="section" value="A" class="enroll-input">
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Gender</label>
                        <select name="gender" id="ef_gender" class="enroll-input">
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label"><i class="fas fa-tag me-1 text-warning"></i>Concession / Scholarship</label>
                        <select name="concession_type" id="ef_concession_type" class="enroll-input">
                            <option value="None">None (Full Fee)</option>
                            <option value="Half">Half Freeship (50% off)</option>
                            <option value="Quarter">Quarter Freeship (25% off)</option>
                            <option value="Full">Full Freeship (100% waiver)</option>
                            <option value="Re-Adm">Re-Admission (Re-Adm)</option>
                            <option value="Custom/Legacy">Custom / Legacy</option>
                        </select>
                    </div>
                </div>

                <div id="dynamicFieldsContainer" class="enroll-form-grid mt-4 enroll-dynamic-container">
                    <!-- Auto-generated extra fields will appear here -->
                </div>
                
                <div class="mt-4 p-3 rounded-4 enroll-info-box">
                    <div class="d-flex gap-3">
                        <i class="fas fa-shield-halved text-success mt-1"></i>
                        <div>
                            <p class="mb-1 fw-800 text-success small uppercase">Automated Account Creation</p>
                            <p class="mb-0 text-dark small fw-600 enroll-info-text">The system will automatically generate a unique username and a temporary password for this student to access the portal.</p>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        <div class="details-footer">
            <button class="btn-status-action reject" data-admissions-action="close-enroll">Cancel</button>
            <button class="btn-convert" id="btnSubmitEnroll" data-admissions-action="submit-enrollment">
                <i class="fas fa-check-circle"></i> Confirm &amp; Enroll Student
            </button>
        </div>
    </div>
</div>
