<?php
/**
 * ScholarAIMS - Edit Staff Modal Partial
 * Modern SaaS UI with pinned tab navigation, compact profile upload,
 * and clear separation of Account and Personal/Payroll.
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Edit Staff Modal -->
<div class="modal fade" id="editStaffModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="editStaffModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form id="editStaffForm" data-staff-submit="edit-staff" class="modal-content shadow-lg">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="id" id="edit_staff_id">

            <!-- Modal Header -->
            <div class="modal-header-clean d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-3 staff-modal-title staff-edit-modal-title">
                    <div class="rounded-3 bg-primary bg-opacity-10 text-primary p-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                        <i class="ti ti-edit fs-5"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-slate-800" id="editStaffModalLabel" style="font-size: 1.05rem;">Update Staff Profile</h5>
                        <div class="text-muted" style="font-size: 0.75rem;">Update credentials, assignments, and designation</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- Pinned Tabs Navigation -->
            <div class="modal-nav-bar">
                <ul class="nav nav-pills staff-modal-nav-pills d-flex w-100" role="tablist">
                    <li class="nav-item flex-fill text-center" role="presentation">
                        <button class="nav-link active w-100 py-2 px-3 fw-semibold small" id="edit-details-tab-btn" data-bs-toggle="pill" data-bs-target="#edit-details-tab" type="button" role="tab" aria-controls="edit-details-tab" aria-selected="true">
                            <i class="ti ti-user me-1"></i>Account & Role
                        </button>
                    </li>
                    <li class="nav-item flex-fill text-center" role="presentation">
                        <button class="nav-link w-100 py-2 px-3 fw-semibold small" id="edit-personal-tab-btn" data-bs-toggle="pill" data-bs-target="#edit-personal-tab" type="button" role="tab" aria-controls="edit-personal-tab" aria-selected="false">
                            <i class="ti ti-id me-1"></i>Personal & Payroll
                        </button>
                    </li>
                </ul>
            </div>

            <!-- Modal Body with Scrollable Tab Panes -->
            <div class="modal-body-clean modal-body">
                <div class="tab-content" id="editStaffTabContent">

                    <!-- TAB 1: Account, Role & Assignment -->
                    <div class="tab-pane fade show active" id="edit-details-tab" role="tabpanel" aria-labelledby="edit-details-tab-btn">
                        <!-- Compact Photo Upload Strip -->
                        <div class="staff-compact-photo-card d-flex align-items-center gap-3 mb-3">
                            <label for="edit_staff_photo_input" class="staff-compact-avatar position-relative mb-0" id="edit_staff_photo_preview" title="Click to update photograph">
                                <i class="ti ti-camera fs-5 text-muted"></i>
                            </label>
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <label for="edit_staff_photo_input" class="btn btn-sm btn-outline-secondary py-0.5 px-2.5 rounded-pill mb-0" style="font-size: 0.75rem; cursor: pointer;">
                                        <i class="ti ti-upload me-1"></i>Change Photo
                                    </label>
                                    <span class="text-muted small" style="font-size: 0.72rem;">JPG, PNG or WEBP · Max 2 MB</span>
                                </div>
                                <div class="text-muted" style="font-size: 0.72rem;">Used in staff lists and official documents.</div>
                            </div>
                            <input type="file" id="edit_staff_photo_input" name="profile_photo" class="d-none" accept="image/jpeg,image/png,image/webp" data-staff-change="preview-avatar" data-preview="edit_staff_photo_preview">
                        </div>

                        <!-- Core Identity Details -->
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" id="edit_name" class="form-control rounded-3" placeholder="e.g. John Doe" required>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Email Address <span class="text-danger">*</span></label>
                                <input type="email" name="email" id="edit_email" class="form-control rounded-3" placeholder="name@example.com" autocomplete="off" required>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Login Username <span class="text-danger">*</span></label>
                                <input type="text" name="username" id="edit_username" class="form-control rounded-3" placeholder="e.g. habib.rehman" autocomplete="off" minlength="3" maxlength="50" pattern="[A-Za-z0-9._\-]{3,50}" required>
                                <div class="form-text text-muted small">Used to sign in and included in account emails.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Phone Number <span class="text-danger">*</span></label>
                                <input type="tel" name="phone" id="edit_staff_phone" class="form-control rounded-3" placeholder="0300 1234567" required>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Employment Type</label>
                                <select name="employment_type" id="edit_employment_type" class="form-select rounded-3">
                                    <option value="">-- Select Employment Type --</option>
                                    <option value="full_time">Full Time</option>
                                    <option value="part_time">Part Time</option>
                                    <option value="contract">Contract</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Lifecycle Status <span class="text-danger">*</span></label>
                                <select name="staff_status" id="edit_staff_status" class="form-select rounded-3" required>
                                    <option value="active">Active (Working &amp; Login Allowed)</option>
                                    <option value="inactive">Inactive (Temporary Hold — Login Disabled)</option>
                                    <option value="left">Left (Departed — Login Disabled)</option>
                                </select>
                            </div>

                            <!-- Role & Official Designation Section -->
                            <div class="col-12">
                                <div class="staff-field-divider"><span>Role & Designation Configuration</span></div>
                            </div>

                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Account Role <span class="text-danger">*</span></label>
                                <select name="role" id="edit_role" class="form-select rounded-3" required>
                                    <option value="">-- Select Role --</option>
                                    <?php foreach($dynamic_roles as $slug => $name):
                                        if (in_array($slug, ['super_admin'])) continue;
                                    ?>
                                        <option value="<?= htmlspecialchars($slug) ?>"><?= htmlspecialchars($name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text text-muted small mt-1"><i class="ti ti-lock me-1"></i>Controls permissions and module access.</div>
                                <div id="edit_role_rec_hint" class="form-text text-primary small mt-1 d-none">
                                    <i class="ti ti-bulb me-1"></i>Suggested role for title: <button type="button" id="edit_role_rec_apply" class="btn btn-link p-0 align-baseline fw-bold text-decoration-underline"></button>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Designation</label>
                                <select name="designation" id="edit_designation" class="form-select rounded-3">
                                    <option value="">-- Select Designation --</option>
                                    <?php if (!empty($designation_master_list)): ?>
                                        <?php foreach($designation_master_list as $dm): ?>
                                            <option value="<?= htmlspecialchars($dm['name']) ?>" data-recommended-role="<?= htmlspecialchars((string)($dm['recommended_role'] ?? '')) ?>"><?= htmlspecialchars($dm['name']) ?></option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <?php foreach($available_designations as $desig): ?>
                                            <option value="<?= htmlspecialchars($desig) ?>"><?= htmlspecialchars($desig) ?></option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                                <div class="form-text text-muted small mt-1"><i class="ti ti-badge me-1"></i>Official job title shown in staff records & rosters.</div>
                            </div>

                            <!-- Organizational department and optional academic assignment -->
                            <div class="col-12">
                                <div class="staff-field-divider"><span>Organizational Assignment</span></div>
                            </div>

                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Organizational Department <span class="text-danger">*</span></label>
                                <select name="staff_department_id" id="edit_staff_department_id" class="form-select rounded-3" required>
                                    <option value="">-- Select Department --</option>
                                    <?php foreach($staff_departments as $department): ?>
                                        <option value="<?= (int)$department['id'] ?>"><?= htmlspecialchars($department['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text text-muted small mt-1">The operational unit responsible for this staff member.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Academic Program <span class="text-muted fw-normal">(optional)</span></label>
                                <select name="department_tech" id="edit_department_tech" class="form-select rounded-3" data-staff-change="filter-tech" data-target="edit_tech_select">
                                    <option value="">-- No Academic Program --</option>
                                    <?php foreach($departments_tree as $d): ?>
                                        <option value="<?= $d['id'] ?>|0"><?= htmlspecialchars($d['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Technology / Specialization <span class="text-muted fw-normal">(optional)</span></label>
                                <select name="technology_ids[]" id="edit_tech_select" class="form-select rounded-3 tech-select2" multiple="multiple">
                                    <?php foreach($departments_tree as $d): ?>
                                        <optgroup label="<?= htmlspecialchars($d['name']) ?>" data-dept-id="<?= $d['id'] ?>">
                                            <?php foreach($d['technologies'] as $tech): ?>
                                                <option value="<?= $tech['id'] ?>"><?= htmlspecialchars($tech['name']) ?></option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text text-muted small mt-1">Use only for teaching staff assigned to an academic program.</div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: Personal, Financial & Qualifications -->
                    <div class="tab-pane fade" id="edit-personal-tab" role="tabpanel" aria-labelledby="edit-personal-tab-btn">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Base Salary</label>
                                <div class="staff-money-input">
                                    <span class="staff-money-prefix">PKR</span>
                                    <input type="number" name="base_salary" id="edit_base_salary" class="form-control staff-money-control" placeholder="e.g. 50000">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Joining Date</label>
                                <input type="date" name="joining_date" id="edit_joining_date" class="form-control rounded-3">
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">CNIC / National ID</label>
                                <input type="text" name="cnic" id="edit_cnic" class="form-control rounded-3" placeholder="XXXXX-XXXXXXX-X">
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Bank Account / IBAN</label>
                                <input type="text" name="bank_account" id="edit_bank_account" class="form-control rounded-3" placeholder="Account No or IBAN">
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Date of Birth</label>
                                <input type="date" name="dob" id="edit_dob" class="form-control rounded-3">
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Gender</label>
                                <select name="gender" id="edit_gender" class="form-select rounded-3">
                                    <option value="">-- Select Gender --</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Emergency Contact</label>
                                <input type="text" name="emergency_contact" id="edit_emergency_contact" class="form-control rounded-3" placeholder="Name / Phone">
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Qualifications</label>
                                <input type="text" name="qualifications" id="edit_qualifications" class="form-control rounded-3" placeholder="e.g. MS Computer Science">
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Subjects / Skills</label>
                                <input type="text" name="subjects" id="edit_subjects" class="form-control rounded-3" placeholder="e.g. Physics, Calculus">
                            </div>
                            <div class="col-md-12">
                                <label class="small fw-bold text-slate-700 mb-1">Residential Address</label>
                                <textarea name="address" id="edit_address" class="form-control rounded-3" placeholder="Full residential street address" rows="2"></textarea>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Modal Footer -->
            <div class="modal-footer d-flex justify-content-between align-items-center">
                <div class="text-muted small staff-required-note">
                    <span class="text-danger fw-bold">*</span> Required fields
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-light rounded-pill px-4 border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm">
                        <i class="ti ti-check me-1"></i>Update
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
