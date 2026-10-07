<?php
/**
 * Edit Student Profile Modal View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
$admissionEditDisabled = empty($can_access_admission_form) ? 'disabled' : '';
$admissionEditReadOnly = empty($can_access_admission_form) ? 'readonly' : '';
?>
<!-- Edit Student Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-pro modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editStudentModalTitle"><i class="fas fa-user-edit me-2 text-primary"></i>Edit Student</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form method="POST" id="editStudentForm" enctype="multipart/form-data" data-ajax-self="1">
                    <input type="hidden" name="action" value="update_student">
                    <input type="hidden" name="student_id" id="edit_student_id">
                    <input type="hidden" name="admission_id" id="edit_admission_id">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="row g-3 admission-details-form">
                        <div class="col-12"><div class="admission-details-section-title"><i class="fas fa-id-card text-success"></i><div><strong>Personal Details</strong><span>Student identity, contact, address, and photograph</span></div></div></div>
                        <div class="col-12 col-lg-4">
                            <div class="student-photo-upload-box admission-photo-box">
                                <button type="button" id="btnPreviewEditStudentPhoto" class="student-photo-preview-button" aria-label="Preview student photo" title="Preview photo">
                                    <img id="edit_img_preview" src="assets/img/student_default.png" class="student-photo-preview" alt="Student Photo">
                                    <span class="student-photo-preview-icon" aria-hidden="true"><i class="fas fa-expand"></i></span>
                                </button>
                                <input type="file" name="student_image" id="edit_image_input" class="d-none" accept="image/jpeg,image/png,image/webp">
                                <div class="d-grid gap-2 w-100">
                                    <label for="edit_image_input" class="btn btn-outline-primary btn-sm"><i class="fas fa-upload me-1"></i>Upload Photo</label>
                                    <button type="button" id="btnOpenEditStudentCamera" class="btn btn-primary btn-sm"><i class="fas fa-video me-1"></i>Live Photo</button>
                                </div>
                                <small class="text-muted">JPG, PNG or WEBP. Maximum 2 MB.</small>
                            </div>
                        </div>
                        <div class="col-12 col-lg-8">
                            <div class="row g-3">
                                <div class="col-md-6"><label class="form-label-pro">Student Name <span class="text-danger">*</span></label><input type="text" class="form-control-pro" name="name" id="edit_name" required></div>
                                <div class="col-md-6"><label class="form-label-pro">Gender <span class="text-danger">*</span></label><select class="form-select rounded-3" name="gender" id="edit_gender"><option value="">Select...</option><option value="Male">Male</option><option value="Female">Female</option><option value="Other">Other</option></select></div>
                                <div class="col-md-6"><label class="form-label-pro">Date of Birth <span class="text-danger">*</span></label><input type="date" class="form-control-pro" name="dob" id="edit_dob"></div>
                                <div class="col-md-6"><label class="form-label-pro">CNIC / B-Form <span class="text-danger">*</span></label><input type="text" class="form-control-pro" name="cnic" id="edit_cnic"></div>
                                <div class="col-md-6"><label class="form-label-pro">Religion</label><select class="form-select rounded-3" name="religion" id="edit_religion"><option value="">Select Religion...</option><option value="Islam">Islam</option><option value="Christianity">Christianity</option><option value="Hinduism">Hinduism</option><option value="Sikhism">Sikhism</option><option value="Other">Other</option></select></div>
                                <?php if (!empty($can_access_admission_form)): ?>
                                <div class="col-md-6"><label class="form-label-pro">Nationality <span class="text-danger">*</span></label><input type="text" class="form-control-pro" name="nationality" id="edit_nationality" placeholder="e.g. Pakistani"></div>
                                <div class="col-md-6"><label class="form-label-pro">Place of Birth <span class="text-danger">*</span></label><input type="text" class="form-control-pro" name="place_of_birth" id="edit_place_of_birth" placeholder="City / town"></div>
                                <?php endif; ?>
                                <div class="col-md-6">
                                    <label class="form-label-pro" for="edit_email">Email Address</label>
                                    <input type="email" class="form-control-pro" name="email" id="edit_email" aria-describedby="edit_email_availability">
                                    <div id="edit_email_availability" class="form-text small" role="status" aria-live="polite"></div>
                                </div>
                                <div class="col-md-6"><label class="form-label-pro">Student Phone <span class="text-danger">*</span></label><input type="tel" class="form-control-pro phone-input" name="phone" id="edit_phone"></div>
                                <?php if (!empty($can_access_admission_form)): ?>
                                <div class="col-md-6">
                                    <label class="form-label-pro">Domicile Location</label>
                                    <input type="text" class="form-control-pro js-location-picker" data-location-group="domicile" id="edit_domicile_location_display" placeholder="Click to select province, city, district, and area/town" readonly>
                                    <input type="hidden" name="domicile_province" id="edit_domicile_province">
                                    <input type="hidden" name="domicile_city" id="edit_domicile_city">
                                    <input type="hidden" name="domicile_district" id="edit_domicile_district">
                                    <input type="hidden" name="domicile_town" id="edit_domicile_town">
                                    <div class="form-text"><a href="admission-locations">Add more locations from here</a></div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-12"><label class="form-label-pro">Residential Address</label><input type="text" class="form-control-pro" name="address" id="edit_address"></div>
                        <?php if (!empty($can_access_admission_form)): ?>
                        <div class="col-12"><label class="form-label-pro">Permanent Address <span class="text-danger">*</span></label><input type="text" class="form-control-pro" name="permanent_address" id="edit_permanent_address"></div>
                        <?php endif; ?>

                        <div class="col-12"><div class="admission-details-section-title"><i class="fas fa-user-shield text-primary"></i><div><strong>Father / Guardian Details</strong><span>Guardian identity and contact information</span></div></div></div>
                        <div class="col-md-6"><label class="form-label-pro">Father / Guardian Name <span class="text-danger">*</span></label><input type="text" class="form-control-pro" name="father_name" id="edit_father_name"></div>
                        <div class="col-md-6"><label class="form-label-pro">Father CNIC</label><input type="text" class="form-control-pro" name="father_cnic" id="edit_father_cnic"></div>
                        <div class="col-md-6"><label class="form-label-pro">Father Profession</label><input type="text" class="form-control-pro" name="father_profession" id="edit_father_profession"></div>
                        <div class="col-md-6"><label class="form-label-pro">Parent / Guardian Phone <span class="text-danger">*</span></label><input type="tel" class="form-control-pro phone-input" name="parent_phone" id="edit_parent_phone"></div>

                        <div class="col-12"><div class="admission-details-section-title"><i class="fas fa-graduation-cap text-primary"></i><div><strong>Academic Placement &amp; Enrollment</strong><span>Complete placement in order; the roll number is generated last</span></div></div></div>
                        <?php if (!empty($can_access_admission_form)): ?><div class="col-md-6 col-lg-3"><label class="form-label-pro">Admission / Form No <span class="text-danger">*</span></label><input type="text" class="form-control-pro" name="admission_form_no" id="edit_admission_form_no" placeholder="Paid Form Voucher No"><div class="form-text small">Must match the paid Form Voucher.</div></div><?php endif; ?>
                        <div class="col-md-6 col-lg-3"><label class="form-label-pro">Academic Session <span class="text-danger">*</span></label><select class="form-select rounded-3" name="session_id" id="edit_session_id" <?php echo $admissionEditDisabled; ?>><?php foreach ($sessions as $s): ?><option value="<?php echo (int)$s['id']; ?>"><?php echo htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8'); ?><?php echo !empty($s['is_active']) ? ' (Active)' : ''; ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6 col-lg-3<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>"><label class="form-label-pro">Program Group</label><select class="form-select rounded-3" name="department_id" id="edit_department_id" <?php if ($is_restricted_role || empty($can_access_admission_form)) echo 'disabled'; ?>><option value="">-- Select Dept --</option><?php foreach ($all_departments as $dept): ?><option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6 col-lg-3<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>"><label class="form-label-pro">Technology / Program <span class="text-danger">*</span></label><select class="form-select rounded-3" name="technology_id" id="edit_technology_id" <?php if ($is_restricted_role || empty($can_access_admission_form)) echo 'disabled'; ?>><option value="">-- Select Technology --</option><?php foreach ($all_technologies as $tech): ?><option value="<?php echo $tech['id']; ?>" data-dept="<?php echo $tech['dept_id']; ?>"><?php echo htmlspecialchars($tech['tech_name']); ?></option><?php endforeach; ?></select></div>
                        <?php if ($is_restricted_role): ?><input type="hidden" name="department_id" id="edit_department_id_hidden"><input type="hidden" name="technology_id" id="edit_technology_id_hidden"><?php endif; ?>
                        <div class="col-md-3"><label class="form-label-pro">Class <span class="text-danger">*</span></label><input type="text" class="form-control-pro" name="class_name" id="edit_class_name" <?php echo $admissionEditReadOnly; ?>></div>
                        <div class="col-md-3"><label class="form-label-pro">Section <span class="text-danger">*</span></label><select class="form-select rounded-3" name="section" id="edit_section" <?php echo $admissionEditDisabled; ?>><option value="">-- Select Section --</option></select></div>
                        <div class="col-md-3"><label class="form-label-pro">Shift <span class="text-danger">*</span></label><select class="form-select rounded-3" name="shift" id="edit_shift" <?php echo $admissionEditDisabled; ?>><option value="Morning">Morning</option><option value="Evening">Evening</option><option value="Weekend">Weekend</option></select></div>
                        <div class="col-md-3"><label class="form-label-pro">Enrollment Date <span class="text-danger">*</span></label><input type="date" class="form-control-pro" name="enrollment_date" id="edit_enrollment_date" <?php echo $admissionEditDisabled; ?>></div>
                        <div class="col-12"><label class="form-label-pro">Roll Number <span class="text-danger">*</span></label><input type="text" class="form-control-pro" name="roll_no" id="edit_roll_no" required readonly data-base-readonly="<?php echo empty($can_access_admission_form) ? '1' : '0'; ?>"><div class="form-text small" id="edit_roll_number_hint">Generated from the final session, technology, class, section, and shift selection.</div></div>
                        <?php if (!empty($can_access_admission_form)): ?>
                        <div class="col-12<?php echo empty($can_access_admission_form) ? ' d-none' : ''; ?>">
                            <div class="admission-details-section-title justify-content-between flex-wrap">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="fas fa-certificate text-info"></i>
                                    <div><strong>Previous Academic Record</strong><span>Qualifying examination and marks information</span></div>
                                    <span id="edit_academic_record_status_badge" class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-0 small d-none">
                                        <i class="fas fa-clock me-1"></i>Pending
                                    </span>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
                                        <input class="form-check-input cursor-pointer" type="checkbox" role="switch" id="edit_skip_previous_academic" name="skip_previous_academic" value="1">
                                        <label class="form-check-label small fw-semibold text-muted user-select-none cursor-pointer" for="edit_skip_previous_academic">
                                            Mark Pending (Documents Awaited)
                                        </label>
                                    </div>
                                    <input type="hidden" name="previous_academic_record_status" id="edit_previous_academic_record_status" value="complete">
                                </div>
                            </div>
                        </div>
                        <div class="col-12" id="edit_academic_record_pending_note" style="display: none;">
                            <div class="alert alert-warning py-1 px-3 mb-0 small rounded-3">
                                <i class="fas fa-clock me-1 text-warning"></i><strong>Record Pending:</strong> Academic record documents are currently awaited. Enter matric/marksheet details and uncheck "Mark Pending" to complete the record.
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="academic-record-fields-wrap" id="edit_academic_record_fields_wrap">
                                <div class="academic-record-disabled-overlay d-none" id="edit_academic_record_overlay" title="Record marked pending. Uncheck 'Mark Pending' to enter details.">
                                    <div class="academic-record-disabled-badge">
                                        <i class="fas fa-lock text-warning"></i> Section Disabled &mdash; Record Pending
                                    </div>
                                </div>
                                <div class="row g-2" id="edit_academic_record_fields">
                                    <div class="col-md-3">
                            <label class="form-label-pro">Exam Passed <span class="text-danger">*</span></label>
                            <input type="hidden" name="ssc_exam_passed" id="edit_ssc_exam_passed">
                            <select class="form-select rounded-3 js-ssc-exam-passed-choice" id="edit_ssc_exam_passed_choice" data-target="edit_ssc_exam_passed" data-other="edit_ssc_exam_passed_other">
                                <option value="">Select Exam Passed...</option>
                                <option value="SSC/KHI">SSC/KHI</option>
                                <option value="TSC">TSC</option>
                                <option value="Ziauddin Board">Ziauddin Board</option>
                                <option value="Federal Board">Federal Board</option>
                                <option value="O Level">O Level</option>
                                <option value="Aga Khan Board">Aga Khan Board</option>
                                <option value="Other">Other</option>
                            </select>
                            <input type="text" class="form-control-pro mt-2 d-none" id="edit_ssc_exam_passed_other" placeholder="Enter exam passed">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Exam Level <span class="text-danger">*</span></label>
                            <select class="form-select rounded-3" name="ssc_board" id="edit_ssc_board">
                                <option value="">Select Exam Level...</option>
                                <option value="Matric">Matric</option>
                                <option value="Intermediate">Intermediate</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Roll / Seat No <span class="text-danger">*</span></label>
                            <input type="text" class="form-control-pro" name="ssc_roll_no" id="edit_ssc_roll_no" placeholder="Roll or seat no">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Passing Year <span class="text-danger">*</span></label>
                            <input type="text" class="form-control-pro" name="ssc_passing_year" id="edit_ssc_passing_year" placeholder="e.g. 2026">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Marks Obtained <span class="text-danger">*</span></label>
                            <input type="text" class="form-control-pro" name="ssc_marks_obtained" id="edit_ssc_marks_obtained" placeholder="Obtained">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Total Marks <span class="text-danger">*</span></label>
                            <input type="text" class="form-control-pro" name="ssc_total_marks" id="edit_ssc_total_marks" placeholder="Total">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Percentage <span class="text-danger">*</span></label>
                            <input type="text" class="form-control-pro" name="ssc_grade" id="edit_ssc_grade" placeholder="Percentage">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Grade <span class="text-danger">*</span></label>
                            <select class="form-select rounded-3" name="ssc_letter_grade" id="edit_ssc_letter_grade">
                                <option value="">Select Grade...</option>
                                <?php foreach (['A++', 'A+', 'A', 'B+', 'B', 'C+', 'C', 'D+', 'D', 'E', 'F', 'U'] as $gradeOption): ?>
                                    <option value="<?php echo $gradeOption; ?>"><?php echo $gradeOption; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 admission-documents-section">
                            <div class="admission-details-section-title">
                                <i class="fas fa-clipboard-check text-warning"></i>
                                <div><strong>Documents Submitted</strong><span>Mark each document received by the admission office</span></div>
                            </div>
                            <div class="row g-2 align-items-stretch">
                                <?php
                                $editDocChecks = [
                                    'docs_provisional_certificate' => 'Provisional certificate',
                                    'docs_marks_sheet' => 'Marks sheet',
                                    'docs_photographs' => '4 x Photographs',
                                    'docs_cnic_bform' => 'Student CNIC / Form-B / birth certificate / parent CNIC',
                                    'docs_migration_certificate' => 'Migration certificate',
                                ];
                                foreach ($editDocChecks as $field => $label):
                                    $docColClass = 'col-12 col-md-6 col-xl';
                                ?>
                                    <div class="<?php echo $docColClass; ?>">
                                        <div class="form-check rounded-3 border bg-light bg-opacity-50 px-3 py-2 h-100 d-flex align-items-center gap-2">
                                            <input class="form-check-input flex-shrink-0 mt-0 ms-0" type="checkbox" name="<?php echo htmlspecialchars($field, ENT_QUOTES, 'UTF-8'); ?>" value="1" id="edit_<?php echo htmlspecialchars($field, ENT_QUOTES, 'UTF-8'); ?>">
                                            <label class="form-check-label small lh-sm" for="edit_<?php echo htmlspecialchars($field, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?><?php if (in_array($field, ['docs_marks_sheet', 'docs_cnic_bform'], true)): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        <div class="col-12">
                            <div class="admission-details-section-title">
                                <i class="fas fa-clock-rotate-left text-secondary"></i>
                                <div><strong>Record Information</strong><span>System timestamps for this student profile</span></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label-pro">Created At</label>
                            <input type="text" class="form-control-pro" id="edit_created_at" readonly disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label-pro">Last Updated</label>
                            <input type="text" class="form-control-pro" id="edit_updated_at" readonly disabled>
                        </div>
                        <div class="col-12" id="editStudentFeePlansSection">
                            <div class="fee-plans-builder-card mb-3">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom border-light-subtle">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="fee-plans-header-icon">
                                            <i class="fas fa-file-invoice-dollar"></i>
                                        </div>
                                        <div>
                                            <label class="form-label small text-dark fw-bold mb-0" style="font-size: 0.925rem;">Assigned Fee Packages</label>
                                            <div class="text-muted" style="font-size: 0.775rem;">Use admission package plus one tuition package. Apply scholarship/concession from the concession field above.</div>
                                        </div>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 py-1.5 shadow-xs d-inline-flex align-items-center gap-1.5" id="btnEditAddFeePlanRow">
                                        <span>Add Package</span>
                                    </button>
                                </div>

                                <div class="row g-2 align-items-end mb-3">
                                    <div class="col-md-5">
                                        <label class="form-label small text-dark fw-bold mb-1" for="edit_concession_type">
                                            <i class="fas fa-tag me-1 text-warning"></i>Concession / Scholarship Policy
                                        </label>
                                        <select class="form-select rounded-3" name="concession_type" id="edit_concession_type">
                                            <option value="None">None (Full Fee)</option>
                                            <option value="Half">Half Freeship (50% off tuition)</option>
                                            <option value="Quarter">Quarter Freeship (25% off tuition)</option>
                                            <option value="Full">Full Freeship (100% tuition waiver)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-7">
                                        <div class="small text-muted rounded-3 border bg-white px-3 py-2">
                                            This policy belongs to the assigned package setup and helps explain why tuition differs from the regular package.
                                        </div>
                                    </div>
                                </div>

                                <div id="editFeePlansRowsContainer" class="d-flex flex-column gap-2 mt-2">
                                    <!-- Dynamic rows will be inserted here -->
                                </div>
                                <div id="editFeePlansEmptyNotice" class="fee-plan-empty-box">
                                    <i class="fas fa-tags fa-2x text-muted mb-2 d-block opacity-50"></i>
                                    <div class="fw-semibold text-dark mb-1">No fee packages assigned yet</div>
                                    <div class="small text-muted">Click <strong>"Add Package"</strong> above to assign admission and one tuition package.</div>
                                </div>
                                <div id="editFeePlansPayableSummary" class="fee-plan-total-summary d-none" aria-live="polite">
                                    <div class="fee-plan-summary-row fee-plan-summary-head">
                                        <span>Package</span>
                                        <span>Regular</span>
                                        <span>Concession</span>
                                        <span>Net Payable</span>
                                        <span>First Invoice</span>
                                        <span>Installments</span>
                                    </div>
                                    <div id="editFeePlansSummaryRows"></div>
                                </div>
                                <input type="hidden" name="fee_plan_id" id="edit_fee_plan_id">
                            </div>
                        </div>

                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="editStudentForm" class="btn-modal-save" id="editStudentSubmitButton">Update Student</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="studentPhotoPreviewModal" tabindex="-1" aria-labelledby="studentPhotoPreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content student-photo-preview-modal">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="studentPhotoPreviewModalLabel"><i class="fas fa-image me-2 text-primary"></i>Student Photo</h5>
                    <div id="studentPhotoPreviewRoll" class="small text-muted"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body student-photo-preview-modal-body">
                <img id="studentPhotoPreviewImage" src="" alt="Full student photo preview">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal">Close</button>
                <button type="button" id="btnDownloadStudentPhoto" class="btn btn-primary rounded-pill"><i class="fas fa-download me-1"></i>Download Photo</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editStudentCameraModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="editStudentCameraModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content student-camera-modal">
            <div class="modal-header">
                <h5 class="modal-title" id="editStudentCameraModalLabel"><i class="fas fa-camera me-2 text-primary"></i>Take Student Photo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="editStudentCameraError" class="alert alert-warning d-none mb-3"></div>
                <div class="student-photo-controls mb-2">
                    <div class="student-photo-control-row">
                        <label for="editStudentPhotoRatio" class="small fw-semibold text-muted mb-0">Photo frame</label>
                        <select id="editStudentPhotoRatio" class="form-select form-select-sm student-photo-ratio-select" aria-label="Student photo frame ratio">
                            <option value="1" data-frame="1-1" data-label="1:1 Square" selected>1:1 — Square (1.00)</option>
                            <option value="1.3333333333" data-frame="4-3" data-label="4:3 Standard">4:3 — Standard (1.33)</option>
                            <option value="1.5" data-frame="3-2" data-label="3:2 Classic">3:2 — Classic (1.50)</option>
                        </select>
                    </div>
                    <div class="student-photo-control-row student-photo-brightness-row">
                        <label for="editStudentPhotoBrightness" class="small fw-semibold text-muted mb-0">Brightness <output id="editStudentPhotoBrightnessValue">Auto</output></label>
                        <input id="editStudentPhotoBrightness" class="form-range" type="range" min="-20" max="65" step="5" value="0" aria-label="Photo brightness adjustment">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="editStudentPhotoBrightnessAuto" checked>
                            <label class="form-check-label small" for="editStudentPhotoBrightnessAuto">Auto</label>
                        </div>
                        <button type="button" id="btnSaveStudentPhotoBrightnessDefault" class="btn btn-sm btn-outline-secondary text-nowrap">Set default</button>
                    </div>
                </div>
                <div class="student-camera-quality student-camera-quality-neutral mb-2" aria-live="polite">
                    <span class="student-camera-quality-title">Position face inside frame</span>
                    <span class="student-camera-quality-detail">Keep the face centered with clear light.</span>
                </div>
                <div id="editStudentCameraStage" class="student-camera-stage">
                    <video id="editStudentCameraVideo" class="student-camera-video" autoplay playsinline muted></video>
                    <img id="editStudentCameraCropImage" class="student-camera-crop d-none" alt="Captured student photo">
                    <div class="student-camera-ratio-badge" aria-hidden="true">1:1 Square</div>
                    <div class="student-camera-enhanced-badge" aria-hidden="true"><i class="fas fa-wand-magic-sparkles me-1"></i>Enhanced preview</div>
                    <div class="student-camera-guide" aria-hidden="true"></div>
                </div>
            </div>
            <div class="modal-footer d-flex flex-wrap justify-content-between gap-2">
                <button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal">Cancel</button>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" id="btnRetakeEditStudentPhoto" class="btn btn-outline-primary rounded-pill d-none"><i class="fas fa-rotate-left me-1"></i>Retake</button>
                    <button type="button" id="btnCaptureEditStudentPhoto" class="btn btn-primary rounded-pill"><i class="fas fa-camera me-1"></i>Capture</button>
                    <button type="button" id="btnUseEditStudentPhoto" class="btn btn-success rounded-pill d-none"><i class="fas fa-check me-1"></i>Save Photo</button>
                </div>
            </div>
        </div>
    </div>
</div>
<script nonce="<?php echo CSP_NONCE; ?>">
    window.INST_CURRENCY_SYMBOL = <?php echo json_encode(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'); ?>;
    window.allFeePlansData = <?php echo json_encode($all_fee_plans ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
