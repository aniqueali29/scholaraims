<?php
/**
 * Edit Student Profile Modal View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<!-- Edit Student Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-pro modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-user-edit me-2 text-primary"></i>Edit Student</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form method="POST" id="editStudentForm" enctype="multipart/form-data">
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
                            <div class="form-text small">Must match a paid Form Voucher if provided.</div>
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
                            <label class="form-label-pro">Residential Location</label>
                            <input type="text" class="form-control-pro js-location-picker" data-location-group="residential" id="edit_residential_location_display" placeholder="Click to select province, city, and area" readonly>
                            <input type="hidden" name="residential_province" id="edit_residential_province">
                            <input type="hidden" name="residential_city" id="edit_residential_city">
                            <input type="hidden" name="residential_area" id="edit_residential_area">
                        </div>
                        <div class="col-12">
                            <label class="form-label-pro">Permanent Address</label>
                            <input type="text" class="form-control-pro" name="permanent_address" id="edit_permanent_address">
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
                                    <div>
                                        <span class="fee-plan-summary-label">Regular Total</span>
                                        <strong id="editFeePlansGrossAmount">Rs. 0</strong>
                                    </div>
                                    <div>
                                        <span class="fee-plan-summary-label">Concession</span>
                                        <strong id="editFeePlansConcessionAmount">Rs. 0</strong>
                                    </div>
                                    <div>
                                        <span class="fee-plan-summary-label">Net Payable</span>
                                        <strong id="editFeePlansTotalAmount">Rs. 0</strong>
                                    </div>
                                    <div>
                                        <span class="fee-plan-summary-label">First Invoice</span>
                                        <strong id="editFeePlansFirstInvoiceAmount">Rs. 0</strong>
                                    </div>
                                    <div>
                                        <span class="fee-plan-summary-label">Installments</span>
                                        <strong id="editFeePlansInstallmentSummary">None</strong>
                                    </div>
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
