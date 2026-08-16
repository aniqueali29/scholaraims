<?php
/**
 * ScholarAIMS - Add Staff Modal Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Add Staff Modal -->
<div class="modal fade" id="addStaffModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form id="addStaffForm" data-staff-submit="add-staff" class="modal-content modal-card shadow-lg border-0">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <div class="modal-header-clean bg-white p-4 d-flex justify-content-between align-items-center flex-shrink-0">
                <h5 class="fw-bold mb-0 text-slate-800"><i class="ti ti-user-plus me-2 text-primary"></i>Add Staff Member</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body-clean modal-body p-4 pt-2">
                <label class="avatar-upload-container staff-avatar-upload mb-4 mx-auto d-block" for="add_staff_photo_input">
                    <div class="avatar-upload-preview staff-avatar-preview border rounded-circle d-flex align-items-center justify-content-center overflow-hidden" id="add_staff_photo_preview">
                        <i class="ti ti-camera fs-6 text-slate-300"></i>
                    </div>
                    <input type="file" id="add_staff_photo_input" name="profile_photo" class="d-none" accept="image/*" data-staff-change="preview-avatar" data-preview="add_staff_photo_preview">
                </label>
                
                <div class="row g-3">
                    <div class="col-md-6"><label class="small fw-bold">Full Name *</label><input type="text" name="name" class="form-control rounded-3" placeholder="e.g. John Doe" required></div>
                    <div class="col-md-6"><label class="small fw-bold">Email Address *</label><input type="email" name="email" class="form-control rounded-3" placeholder="name@example.com" autocomplete="off" required></div>
                    <div class="col-md-6"><label class="small fw-bold">Password</label><input type="password" name="password" class="form-control rounded-3" placeholder="Leave blank to auto-generate" minlength="8"></div>
                    <div class="col-md-6"><label class="small fw-bold">Phone Number *</label><input type="tel" name="phone" id="add_staff_phone" class="form-control rounded-3" required></div>
                    <div class="col-md-4">
                        <label class="small fw-bold">Account Role *</label>
                        <select name="role" id="add_role" class="form-select rounded-3" required>
                            <?php foreach($dynamic_roles as $slug => $name): 
                                if (in_array($slug, ['super_admin', 'institution_admin'])) continue;
                            ?>
                                <option value="<?= htmlspecialchars($slug) ?>" <?= $slug == 'teacher' ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="small fw-bold">Designation</label><input type="text" name="designation" class="form-control rounded-3" placeholder="e.g. Senior Teacher"></div>
                    <div class="col-md-4"><label class="small fw-bold">Employment Type</label><select name="employment_type" class="form-select rounded-3"><option value="Full-time">Full Time</option><option value="Part-time">Part Time</option><option value="Contract">Contract</option><option value="Intern">Intern</option></select></div>
                    <div class="col-md-6"><label class="small fw-bold">Base Salary</label><input type="number" name="base_salary" class="form-control rounded-3" placeholder="e.g. 50000"></div>
                    <div class="col-md-6"><label class="small fw-bold">Joining Date</label><input type="date" name="joining_date" class="form-control rounded-3" value="<?= date('Y-m-d') ?>"></div>
                    <div class="col-md-6"><label class="small fw-bold">CNIC</label><input type="text" name="cnic" class="form-control rounded-3" placeholder="XXXXX-XXXXXXX-X"></div>
                    <div class="col-md-3"><label class="small fw-bold">Date of Birth</label><input type="date" name="dob" class="form-control rounded-3"></div>
                    <div class="col-md-3"><label class="small fw-bold">Gender</label><select name="gender" class="form-select rounded-3"><option value="Male">Male</option><option value="Female">Female</option><option value="Other">Other</option></select></div>
                    <div class="col-md-6"><label class="small fw-bold">Bank Account</label><input type="text" name="bank_account" class="form-control rounded-3" placeholder="Account No or IBAN"></div>
                    <div class="col-md-6">
                        <label class="small fw-bold">Primary Department *</label>
                        <select name="department_tech" id="add_department_tech" class="form-select rounded-3" required data-staff-change="filter-tech" data-target="add_tech_select">
                            <option value="">-- Select Department --</option>
                            <?php foreach($departments_tree as $d): ?>
                                <option value="<?= $d['id'] ?>|0"><?= htmlspecialchars($d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="small fw-bold">Assigned Technologies</label>
                        <select name="technology_ids[]" id="add_tech_select" class="form-select rounded-3 tech-select2" multiple="multiple">
                            <?php foreach($departments_tree as $d): ?>
                                <optgroup label="<?= htmlspecialchars($d['name']) ?>" data-dept-id="<?= $d['id'] ?>">
                                    <?php foreach($d['technologies'] as $tech): ?>
                                        <option value="<?= $tech['id'] ?>"><?= htmlspecialchars($tech['name']) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6"><label class="small fw-bold">Emergency Contact</label><input type="text" name="emergency_contact" class="form-control rounded-3" placeholder="Name or Relation (Optional)"></div>
                    <div class="col-6"><label class="small fw-bold">Qualifications</label><input type="text" name="qualifications" class="form-control rounded-3" placeholder="e.g. MS Computer Science"></div>
                    <div class="col-6"><label class="small fw-bold">Subjects/Skills</label><input type="text" name="subjects" class="form-control rounded-3" placeholder="e.g. Physics, Math"></div>
                    <div class="col-md-12"><label class="small fw-bold">Address</label><textarea name="address" class="form-control rounded-3" placeholder="Full residential address" rows="2"></textarea></div>
                </div>
                <hr>
                <p class="text-muted small mb-3 fw-bold">Access Permissions</p>
                <div class="row g-2">
                    <?php foreach($full_modules_list as $key => $label): ?>
                    <div class="col-6">
                        <label class="p-3 bg-light rounded-3 border d-block w-100 staff-clickable" for="add_p_<?= $key ?>">
                            <div class="form-check m-0">
                                <input class="form-check-input access-perm staff-clickable" type="checkbox" name="permissions[]" value="<?= $key ?>" id="add_p_<?= $key ?>">
                                <span class="form-check-label small fw-bold ms-1 staff-clickable"><?= $label ?></span>
                            </div>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer bg-light p-4 pt-3 flex-shrink-0 d-flex justify-content-end gap-2 border-top-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Create Personnel Account</button>
            </div>
        </form>
    </div>
</div>
