<?php
/**
 * ScholarAIMS - Add Staff Designation Modal View Partial
 */
?>
<div class="modal fade" id="addDesignationModal" tabindex="-1" aria-labelledby="addDesignationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="addDesignationForm" data-designation-submit="add-designation" class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-0 p-4 pb-0">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="rounded-3 bg-primary bg-opacity-10 text-primary p-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                        <i class="fas fa-id-badge fs-5"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-slate-800" id="addDesignationModalLabel" style="font-size: 1.05rem;">Add Staff Designation</h5>
                        <div class="text-muted" style="font-size: 0.75rem;">Create a standardized college job title and link a recommended access role</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-slate-700">Official Designation Title <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="add_designation_name" class="form-control rounded-3" placeholder="e.g. Senior Instructor, Lab Assistant, Driver" required autocomplete="off">
                    <div class="form-text text-muted small">Public employment title shown across staff records, ID cards, rosters, and payslips.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-slate-700">Recommended System Role</label>
                    <select name="recommended_role" id="add_designation_recommended_role" class="form-select rounded-3">
                        <option value="">-- No Specific Role (Staff) --</option>
                        <option value="staff">Staff (Support / General / Operations)</option>
                        <option value="teacher">Teacher (Teaching Faculty / Instructors)</option>
                        <option value="hod">HOD (Head of Department)</option>
                        <option value="coordinator">Coordinator (Academic / Program Coordinator)</option>
                        <option value="accountant">Accountant (Finance & Fee Accounts)</option>
                        <option value="operator">Operator (Data Entry / Admission Records)</option>
                        <option value="admission_officer">Admissions Officer</option>
                        <option value="admissions_hod">Head of Admissions</option>
                        <option value="finance_hod">Head of Finance</option>
                        <option value="admin">Admin (Institutional Administrator)</option>
                        <option value="principal">Principal (Executive Head)</option>
                        <?php if (!empty($roles)): ?>
                            <?php foreach ($roles as $r): ?>
                                <?php if ((int)($r['is_system'] ?? 0) === 0): ?>
                                    <option value="<?= htmlspecialchars((string)$r['role_slug']) ?>">Custom: <?= htmlspecialchars((string)$r['role_name']) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    <div class="form-text text-muted small"><i class="fas fa-lightbulb me-1 text-warning"></i>When creating staff with this title, the system will suggest this role. Admins can always override it.</div>
                </div>
                <div class="alert alert-light border py-2.5 px-3 small text-muted mb-0 rounded-3 d-flex align-items-start gap-2">
                    <i class="fas fa-info-circle text-primary fs-5 mt-0.5 flex-shrink-0"></i>
                    <div>
                        <strong class="text-slate-800">Role vs Designation Separation:</strong>
                        <div class="mt-0.5">Job titles (e.g. Driver, Electrician, Lab Assistant) do <em>not</em> create system access roles. System permissions are strictly governed by Account Roles.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 p-4 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4">Create Designation</button>
            </div>
        </form>
    </div>
</div>
