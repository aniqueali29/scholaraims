<?php
/**
 * ScholarAIMS - Add Staff Modal Partial
 * Modern SaaS UI with pinned tab navigation, compact profile upload,
 * and clear separation of Account, Personal/Payroll, and Permissions.
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Add Staff Modal -->
<div class="modal fade" id="addStaffModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="addStaffModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form id="addStaffForm" data-staff-submit="add-staff" class="modal-content shadow-lg">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

            <!-- Modal Header -->
            <div class="modal-header-clean d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="rounded-3 bg-primary bg-opacity-10 text-primary p-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                        <i class="ti ti-user-plus fs-5"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-slate-800" id="addStaffModalLabel" style="font-size: 1.05rem;">Add Staff Member</h5>
                        <div class="text-muted" style="font-size: 0.75rem;">Create personnel profile, configure access roles, and assign programs</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- Pinned Tabs Navigation -->
            <div class="modal-nav-bar">
                <ul class="nav nav-pills staff-modal-nav-pills d-flex w-100" role="tablist">
                    <li class="nav-item flex-fill text-center" role="presentation">
                        <button class="nav-link active w-100 py-2 px-3 fw-semibold small" id="add-details-tab-btn" data-bs-toggle="pill" data-bs-target="#add-details-tab" type="button" role="tab" aria-controls="add-details-tab" aria-selected="true">
                            <i class="ti ti-user me-1"></i>Account & Role
                        </button>
                    </li>
                    <li class="nav-item flex-fill text-center" role="presentation">
                        <button class="nav-link w-100 py-2 px-3 fw-semibold small" id="add-personal-tab-btn" data-bs-toggle="pill" data-bs-target="#add-personal-tab" type="button" role="tab" aria-controls="add-personal-tab" aria-selected="false">
                            <i class="ti ti-id me-1"></i>Personal & Payroll
                        </button>
                    </li>
                    <li class="nav-item flex-fill text-center" role="presentation">
                        <button class="nav-link w-100 py-2 px-3 fw-semibold small" id="add-permissions-tab-btn" data-bs-toggle="pill" data-bs-target="#add-permissions-tab" type="button" role="tab" aria-controls="add-permissions-tab" aria-selected="false">
                            <i class="ti ti-shield-lock me-1"></i>Access Permissions
                        </button>
                    </li>
                </ul>
            </div>

            <!-- Modal Body with Scrollable Tab Panes -->
            <div class="modal-body-clean modal-body">
                <div class="tab-content" id="addStaffTabContent">

                    <!-- TAB 1: Account, Role & Assignment -->
                    <div class="tab-pane fade show active" id="add-details-tab" role="tabpanel" aria-labelledby="add-details-tab-btn">
                        <!-- Compact Photo Upload Strip -->
                        <div class="staff-compact-photo-card d-flex align-items-center gap-3 mb-3">
                            <label for="add_staff_photo_input" class="staff-compact-avatar position-relative mb-0" id="add_staff_photo_preview" title="Click to upload photograph">
                                <i class="ti ti-camera fs-5 text-muted"></i>
                            </label>
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <label for="add_staff_photo_input" class="btn btn-sm btn-outline-secondary py-0.5 px-2.5 rounded-pill mb-0" style="font-size: 0.75rem; cursor: pointer;">
                                        <i class="ti ti-upload me-1"></i>Upload Photo
                                    </label>
                                    <span class="text-muted small" style="font-size: 0.72rem;">JPG, PNG, or WEBP (Max 2MB)</span>
                                </div>
                                <div class="text-muted" style="font-size: 0.72rem;">Optional profile photograph shown in staff directories and ID cards.</div>
                            </div>
                            <input type="file" id="add_staff_photo_input" name="profile_photo" class="d-none" accept="image/jpeg,image/png,image/webp" data-staff-change="preview-avatar" data-preview="add_staff_photo_preview">
                        </div>

                        <!-- Core Identity Details -->
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-control rounded-3" placeholder="e.g. John Doe" required>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Email Address <span class="text-danger">*</span></label>
                                <input type="email" name="email" id="add_email" class="form-control rounded-3" placeholder="name@example.com" autocomplete="off" required>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Login Username <span class="text-danger">*</span></label>
                                <input type="text" name="username" id="add_username" class="form-control rounded-3" placeholder="e.g. habib.rehman" autocomplete="off" minlength="3" maxlength="50" pattern="[A-Za-z0-9._\-]{3,50}" required>
                                <div class="form-text text-muted small">Used to sign in and included in the account email.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Phone Number <span class="text-danger">*</span></label>
                                <input type="tel" name="phone" id="add_staff_phone" class="form-control rounded-3" placeholder="0300 1234567" required>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Employment Type</label>
                                <select name="employment_type" id="add_employment_type" class="form-select rounded-3">
                                    <option value="">-- Select Employment Type --</option>
                                    <option value="full_time">Full Time</option>
                                    <option value="part_time">Part Time</option>
                                    <option value="contract">Contract</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Staff Status <span class="text-danger">*</span></label>
                                <select name="staff_status" id="add_staff_status" class="form-select rounded-3" required>
                                    <option value="active" selected>Active (Working &amp; Login Allowed)</option>
                                    <option value="inactive">Inactive (Temporary Hold — Login Disabled)</option>
                                    <option value="left">Left (Departed — Login Disabled)</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <div class="alert alert-info py-2 px-3 mb-0 small d-flex align-items-center gap-2 rounded-3 border-0" style="background: #eff6ff; color: #1e40af;">
                                    <i class="ti ti-mail-fast fs-5 flex-shrink-0 text-primary"></i>
                                    <span>A secure one-time password setup link will be emailed to this staff member. No password is sent by email.</span>
                                </div>
                            </div>

                            <!-- Role & Official Designation Section -->
                            <div class="col-12">
                                <div class="staff-field-divider"><span>Role & Designation Configuration</span></div>
                            </div>

                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Account Role <span class="text-danger">*</span></label>
                                <select name="role" id="add_role" class="form-select rounded-3" required>
                                    <?php foreach($dynamic_roles as $slug => $name):
                                        if (in_array($slug, ['super_admin'])) continue;
                                    ?>
                                        <option value="<?= htmlspecialchars($slug) ?>" <?= $slug == 'teacher' ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text text-muted small mt-1"><i class="ti ti-lock me-1"></i>Controls permissions and module access.</div>
                                <div id="add_role_rec_hint" class="form-text text-primary small mt-1 d-none">
                                    <i class="ti ti-bulb me-1"></i>Suggested role for title: <button type="button" id="add_role_rec_apply" class="btn btn-link p-0 align-baseline fw-bold text-decoration-underline"></button>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Designation</label>
                                <select name="designation" id="add_designation" class="form-select rounded-3">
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
                                <select name="staff_department_id" id="add_staff_department_id" class="form-select rounded-3" required>
                                    <option value="">-- Select Department --</option>
                                    <?php foreach($staff_departments as $department): ?>
                                        <option value="<?= (int)$department['id'] ?>"><?= htmlspecialchars($department['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text text-muted small mt-1">The operational unit responsible for this staff member.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Academic Program <span class="text-muted fw-normal">(optional)</span></label>
                                <select name="department_tech" id="add_department_tech" class="form-select rounded-3" data-staff-change="filter-tech" data-target="add_tech_select">
                                    <option value="">-- No Academic Program --</option>
                                    <?php foreach($departments_tree as $d): ?>
                                        <option value="<?= $d['id'] ?>|0"><?= htmlspecialchars($d['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Technology / Specialization <span class="text-muted fw-normal">(optional)</span></label>
                                <select name="technology_ids[]" id="add_tech_select" class="form-select rounded-3 tech-select2" multiple="multiple">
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
                    <div class="tab-pane fade" id="add-personal-tab" role="tabpanel" aria-labelledby="add-personal-tab-btn">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Base Salary</label>
                                <div class="staff-money-input">
                                    <span class="staff-money-prefix">PKR</span>
                                    <input type="number" name="base_salary" class="form-control staff-money-control" placeholder="e.g. 50000">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Joining Date</label>
                                <input type="date" name="joining_date" class="form-control rounded-3" value="<?= date('Y-m-d') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">CNIC / National ID</label>
                                <input type="text" name="cnic" class="form-control rounded-3" placeholder="XXXXX-XXXXXXX-X">
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Bank Account / IBAN</label>
                                <input type="text" name="bank_account" class="form-control rounded-3" placeholder="Account No or IBAN">
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Date of Birth</label>
                                <input type="date" name="dob" class="form-control rounded-3">
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Gender</label>
                                <select name="gender" id="add_gender" class="form-select rounded-3">
                                    <option value="">-- Select Gender --</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="small fw-bold text-slate-700 mb-1">Emergency Contact</label>
                                <input type="text" name="emergency_contact" class="form-control rounded-3" placeholder="Name / Phone">
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Qualifications</label>
                                <input type="text" name="qualifications" class="form-control rounded-3" placeholder="e.g. MS Computer Science">
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-slate-700 mb-1">Subjects / Skills</label>
                                <input type="text" name="subjects" class="form-control rounded-3" placeholder="e.g. Physics, Calculus">
                            </div>
                            <div class="col-md-12">
                                <label class="small fw-bold text-slate-700 mb-1">Residential Address</label>
                                <textarea name="address" class="form-control rounded-3" placeholder="Full residential street address" rows="2"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: Access Permissions Matrix -->
                    <div class="tab-pane fade" id="add-permissions-tab" role="tabpanel" aria-labelledby="add-permissions-tab-btn">
                        <div class="staff-permission-note bg-light border rounded-3 mb-3 small text-muted d-flex align-items-center gap-2">
                            <i class="ti ti-info-circle fs-5 text-primary flex-shrink-0"></i>
                            <span>Permissions are pre-selected based on the chosen <strong>Account Role</strong>. You can customize them below for this staff member.</span>
                        </div>
                        <div class="staff-permission-jump-shell">
                            <button type="button" class="staff-permission-scroll-cue is-left" data-staff-action="scroll-permission-categories" data-direction="left" aria-label="Scroll permission categories left"><i class="ti ti-chevron-left" aria-hidden="true"></i></button>
                            <nav class="staff-permission-jumpbar" aria-label="Permission categories">
                                <?php foreach($permission_categories as $category => $permissionKeys): $categoryId = 'add_category_' . md5($category); ?>
                                <button type="button" class="staff-permission-jump" data-staff-action="jump-permission-category" data-target="<?= $categoryId ?>" aria-controls="<?= $categoryId ?>"><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></button>
                                <?php endforeach; ?>
                            </nav>
                            <button type="button" class="staff-permission-scroll-cue is-right" data-staff-action="scroll-permission-categories" data-direction="right" aria-label="Scroll permission categories right"><i class="ti ti-chevron-right" aria-hidden="true"></i></button>
                        </div>
                        <div class="staff-permission-categories">
                            <?php foreach($permission_categories as $category => $permissionKeys): ?>
                            <section class="staff-permission-category" aria-labelledby="add_category_<?= md5($category) ?>">
                                <h6 class="staff-permission-category-title" id="add_category_<?= md5($category) ?>"><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></h6>
                                <div class="row staff-permission-grid">
                                    <?php foreach($permissionKeys as $key): $label = $full_modules_list[$key]; ?>
                                    <div class="col-md-6">
                                        <label class="p-3 bg-white rounded-3 border d-block w-100 staff-perm-card staff-clickable" for="add_p_<?= $key ?>">
                                            <div class="form-check m-0 d-flex align-items-center">
                                                <input class="form-check-input access-perm staff-clickable me-2" type="checkbox" name="permissions[]" value="<?= $key ?>" id="add_p_<?= $key ?>">
                                                <span class="form-check-label small fw-bold text-slate-700 staff-clickable"><?= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') ?></span>
                                            </div>
                                        </label>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </section>
                            <?php endforeach; ?>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Modal Footer -->
            <div class="modal-footer d-flex justify-content-between align-items-center">
                <div class="text-muted small">
                    <span class="text-danger fw-bold">*</span> Required fields
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-light rounded-pill px-4 border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm">
                        <i class="ti ti-check me-1"></i>Create Personnel Account
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
