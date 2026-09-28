<?php
/**
 * Edit Student Profile Modal View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<!-- Edit Student Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-pro modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-user-edit me-2 text-primary"></i>Edit Student</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form method="POST" id="editStudentForm" enctype="multipart/form-data" data-ajax-self="1">
                    <input type="hidden" name="action" value="update_student">
                    <input type="hidden" name="student_id" id="edit_student_id">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="row g-3">
                        <div class="col-12 mb-2">
                            <div class="student-photo-upload-box d-flex align-items-center gap-3 p-2 rounded-3 border bg-light">
                                <div class="position-relative flex-shrink-0">
                                    <img id="edit_img_preview" src="assets/img/student_default.png" class="rounded-circle border shadow-sm student-photo-preview" alt="Student Photo">
                                    <label for="edit_image_input" class="btn btn-primary position-absolute bottom-0 end-0 rounded-circle p-0 d-flex align-items-center justify-content-center student-photo-btn" title="Update Photo">
                                        <i class="fas fa-camera"></i>
                                    </label>
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <label class="form-label-pro mb-1 d-block text-truncate">Update Photograph</label>
                                    <input type="file" name="student_image" id="edit_image_input" class="d-none" accept="image/*">
                                    <div class="form-text x-small text-muted mt-1">
                                        Click the <i class="fas fa-camera text-primary mx-1"></i> icon to select a new photo.<br>
                                        JPG/PNG/WEBP • Max 2MB
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Roll Number</label>
                            <input type="text" class="form-control-pro" name="roll_no" id="edit_roll_no" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Student Name</label>
                            <input type="text" class="form-control-pro" name="name" id="edit_name" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Father Name</label>
                            <input type="text" class="form-control-pro" name="father_name" id="edit_father_name">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Father CNIC</label>
                            <input type="text" class="form-control-pro" name="father_cnic" id="edit_father_cnic">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Father Profession</label>
                            <input type="text" class="form-control-pro" name="father_profession" id="edit_father_profession">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label-pro">Class</label>
                            <input type="text" class="form-control-pro" name="class_name" id="edit_class_name">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Section</label>
                            <input type="text" class="form-control-pro" name="section" id="edit_section" placeholder="e.g. A">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Shift</label>
                            <select class="form-select rounded-3" name="shift" id="edit_shift">
                                <option value="Morning">Morning</option>
                                <option value="Evening">Evening</option>
                                <option value="Weekend">Weekend</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Gender</label>
                            <select class="form-select rounded-3" name="gender" id="edit_gender">
                                <option value="">Select...</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label-pro">Date of Birth</label>
                            <input type="date" class="form-control-pro" name="dob" id="edit_dob">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Nationality</label>
                            <input type="text" class="form-control-pro" name="nationality" id="edit_nationality" placeholder="e.g. Pakistani">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Place of Birth</label>
                            <input type="text" class="form-control-pro" name="place_of_birth" id="edit_place_of_birth" placeholder="City / town">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">CNIC / ID Card</label>
                            <input type="text" class="form-control-pro" name="cnic" id="edit_cnic">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Religion</label>
                            <select class="form-control-pro" name="religion" id="edit_religion">
                                <option value="">Select Religion...</option>
                                <option value="Islam">Islam</option>
                                <option value="Christianity">Christianity</option>
                                <option value="Hinduism">Hinduism</option>
                                <option value="Sikhism">Sikhism</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Admission / Form No</label>
                            <input type="text" class="form-control-pro" name="admission_form_no" id="edit_admission_form_no" placeholder="Paid Form Voucher No">
                            <div class="form-text small">Changing this must match a paid Form Voucher.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Academic Session</label>
                            <select class="form-select rounded-3" name="session_id" id="edit_session_id">
                                <?php foreach ($sessions as $s): ?>
                                    <option value="<?php echo (int)$s['id']; ?>">
                                        <?php echo htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8'); ?><?php echo !empty($s['is_active']) ? ' (Active)' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Email Address</label>
                            <input type="email" class="form-control-pro" name="email" id="edit_email">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label-pro">Student Phone</label>
                            <input type="tel" class="form-control-pro phone-input" name="phone" id="edit_phone">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Parent Phone</label>
                            <input type="tel" class="form-control-pro phone-input" name="parent_phone" id="edit_parent_phone">
                        </div>
                        <div class="col-md-4<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>">
                            <label class="form-label-pro">Program Group</label>
                            <select class="form-select rounded-3" name="department_id" id="edit_department_id" <?php if ($is_restricted_role) echo 'disabled'; ?>>
                                <option value="">-- Select Dept --</option>
                                <?php foreach ($all_departments as $dept): ?>
                                    <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-8<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>">
                            <label class="form-label-pro">Technology / Program</label>
                            <select class="form-select rounded-3" name="technology_id" id="edit_technology_id" <?php if ($is_restricted_role) echo 'disabled'; ?>>
                                <option value="">-- Select Technology --</option>
                                <?php foreach ($all_technologies as $tech): ?>
                                    <option value="<?php echo $tech['id']; ?>" data-dept="<?php echo $tech['dept_id']; ?>"><?php echo htmlspecialchars($tech['tech_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($is_restricted_role): ?>
                            <input type="hidden" name="department_id" id="edit_department_id_hidden">
                            <input type="hidden" name="technology_id" id="edit_technology_id_hidden">
                        <?php endif; ?>
                        <div class="col-md-4">
                            <label class="form-label-pro">Enrollment Date</label>
                            <input type="date" class="form-control-pro" name="enrollment_date" id="edit_enrollment_date">
                        </div>
                        <div class="col-12">
                            <label class="form-label-pro">Residential Address</label>
                            <input type="text" class="form-control-pro" name="address" id="edit_address">
                        </div>
                        <div class="col-12">
                            <label class="form-label-pro">Domicile Location</label>
                            <input type="text" class="form-control-pro js-location-picker" data-location-group="domicile" id="edit_domicile_location_display" placeholder="Click to select province, district/city, and area/town" readonly>
                            <input type="hidden" name="domicile_province" id="edit_domicile_province">
                            <input type="hidden" name="domicile_district" id="edit_domicile_district">
                            <input type="hidden" name="domicile_town" id="edit_domicile_town">
                        </div>
                        <div class="col-12">
                            <label class="form-label-pro">Permanent Address</label>
                            <input type="text" class="form-control-pro" name="permanent_address" id="edit_permanent_address">
                        </div>
                        <div class="col-12">
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 pt-2 pb-1 border-top">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="fas fa-certificate text-info"></i>
                                    <span class="fw-bold text-dark">Previous Academic Record</span>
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
                            <label class="form-label-pro">Exam Passed</label>
                            <input type="text" class="form-control-pro" name="ssc_exam_passed" id="edit_ssc_exam_passed" placeholder="SSC / TSC">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Exam Level</label>
                            <select class="form-select rounded-3" name="ssc_board" id="edit_ssc_board">
                                <option value="">Select Exam Level...</option>
                                <option value="Matric">Matric</option>
                                <option value="Intermediate">Intermediate</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Roll / Seat No</label>
                            <input type="text" class="form-control-pro" name="ssc_roll_no" id="edit_ssc_roll_no" placeholder="Roll or seat no">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Passing Year</label>
                            <input type="text" class="form-control-pro" name="ssc_passing_year" id="edit_ssc_passing_year" placeholder="e.g. 2026">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Marks Obtained</label>
                            <input type="text" class="form-control-pro" name="ssc_marks_obtained" id="edit_ssc_marks_obtained" placeholder="Obtained">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Total Marks</label>
                            <input type="text" class="form-control-pro" name="ssc_total_marks" id="edit_ssc_total_marks" placeholder="Total">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-pro">Grade / Division / %</label>
                            <input type="text" class="form-control-pro" name="ssc_grade" id="edit_ssc_grade" placeholder="Grade, division, or percentage">
                        </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="d-flex align-items-center gap-2 pt-2 pb-1 border-top">
                                <i class="fas fa-clipboard-check text-warning"></i>
                                <span class="fw-bold text-dark">Documents Submitted</span>
                            </div>
                            <div class="row g-2 align-items-stretch">
                                <?php
                                $editDocChecks = [
                                    'docs_provisional_certificate' => 'Provisional certificate',
                                    'docs_marks_sheet' => 'Marks sheet',
                                    'docs_photographs' => 'Photographs',
                                    'docs_cnic_bform' => 'Student CNIC / Form-B / birth certificate / parent CNIC',
                                    'docs_migration_certificate' => 'Migration certificate',
                                ];
                                foreach ($editDocChecks as $field => $label):
                                    $docColClass = ($field === 'docs_cnic_bform') ? 'col-12 col-lg-6' : 'col-12 col-md-6 col-lg-3';
                                ?>
                                    <div class="<?php echo $docColClass; ?>">
                                        <div class="form-check rounded-3 border bg-light bg-opacity-50 px-3 py-2 h-100 d-flex align-items-center gap-2">
                                            <input class="form-check-input flex-shrink-0 mt-0 ms-0" type="checkbox" name="<?php echo htmlspecialchars($field, ENT_QUOTES, 'UTF-8'); ?>" value="1" id="edit_<?php echo htmlspecialchars($field, ENT_QUOTES, 'UTF-8'); ?>">
                                            <label class="form-check-label small lh-sm" for="edit_<?php echo htmlspecialchars($field, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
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
                        <div class="col-12">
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
                                            <option value="Re-Adm">Re-Admission (Re-Adm)</option>
                                            <option value="Custom/Legacy">Custom / Legacy Reduction</option>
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
                <button type="submit" form="editStudentForm" class="btn-modal-save">Update Student</button>
            </div>
        </div>
    </div>
</div>
<script nonce="<?php echo CSP_NONCE; ?>">
    window.INST_CURRENCY_SYMBOL = <?php echo json_encode(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'); ?>;
    window.allFeePlansData = <?php echo json_encode($all_fee_plans ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
