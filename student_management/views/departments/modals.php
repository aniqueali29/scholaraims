<?php
/**
 * View Partial: Academic Departments & Technology Modal Dialogs
 *
 * Variables expected:
 * - $staff_users: array
 */
?>
<!-- ── Add Department Modal ─────────────────────── -->
<div class="modal fade" id="addDeptModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5><i class="fas fa-plus-circle me-2" style="color:#6366f1;"></i>New Department</h5>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <form data-ajax-self data-action="add_department" data-modal-id="addDeptModal">
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="add_department">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-3">
                        <label class="form-label-sm">Department Name <span class="text-danger">*</span></label>
                        <input type="text" name="dept_name" class="form-control-clean" placeholder="e.g. Computer Science" required maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm">Head of Department (HoD)</label>
                        <select name="hod_id" class="form-select-clean">
                            <option value="">— Select HoD (optional) —</option>
                            <?php foreach ($staff_users as $u): ?>
                            <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['name']); ?> · <?php echo ucfirst($u['role']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm">Description</label>
                        <textarea name="description" class="form-control-clean" rows="2" placeholder="Optional..."></textarea>
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary" id="addDeptSubmit">Create Department</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ── Edit Department Modal ────────────────────── -->
<div class="modal fade" id="editDeptModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5><i class="fas fa-pen me-2" style="color:#6366f1;"></i>Edit Department</h5>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <form data-ajax-self data-action="edit_department" data-modal-id="editDeptModal">
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="edit_department">
                    <input type="hidden" name="dept_id" id="editDeptId">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-3">
                        <label class="form-label-sm">Department Name <span class="text-danger">*</span></label>
                        <input type="text" name="dept_name" id="editDeptName" class="form-control-clean" required maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm">Head of Department (HoD)</label>
                        <select name="hod_id" id="editDeptHod" class="form-select-clean">
                            <option value="">— Select HoD (optional) —</option>
                            <?php foreach ($staff_users as $u): ?>
                            <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['name']); ?> · <?php echo ucfirst($u['role']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm">Description</label>
                        <textarea name="description" id="editDeptDesc" class="form-control-clean" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ── Add Technology Modal ──────────────────────── -->
<div class="modal fade" id="addTechModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <div>
                    <h5><i class="fas fa-microchip me-2" style="color:#10b981;"></i>Add Technology</h5>
                    <p style="font-size:.8rem;color:#94a3b8;margin:4px 0 0;">Adding to: <strong id="targetDeptNameDisplay" style="color:#0f172a;"></strong></p>
                </div>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <form data-ajax-self id="addTechModalForm" data-action="add_technology" data-modal-id="addTechModal">
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="add_technology">
                    <input type="hidden" name="dept_id" id="techDeptIdInput">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-3">
                        <label class="form-label-sm">Technology / Program Name <span class="text-danger">*</span></label>
                        <input type="text" name="tech_name" class="form-control-clean" placeholder="e.g. Diploma in Software Engineering" required maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm">Program Coordinator</label>
                        <select name="coordinator_id" class="form-select-clean">
                            <option value="">— Select Coordinator (optional) —</option>
                            <?php foreach ($staff_users as $u): ?>
                            <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['name']); ?> · <?php echo ucfirst($u['role']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm">Description</label>
                        <textarea name="description" class="form-control-clean" rows="2" placeholder="Optional..."></textarea>
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary green">Add Technology</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ── Edit Technology Modal ─────────────────────── -->
<div class="modal fade" id="editTechModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5><i class="fas fa-pen me-2" style="color:#6366f1;"></i>Edit Technology</h5>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <form data-ajax-self id="editTechModalForm" data-action="edit_technology" data-modal-id="editTechModal">
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="edit_technology">
                    <input type="hidden" name="tech_id" id="editTechId">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-3">
                        <label class="form-label-sm">Technology / Program Name <span class="text-danger">*</span></label>
                        <input type="text" name="tech_name" id="editTechName" class="form-control-clean" required maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm">Program Coordinator</label>
                        <select name="coordinator_id" id="editTechCoord" class="form-select-clean">
                            <option value="">— Select Coordinator (optional) —</option>
                            <?php foreach ($staff_users as $u): ?>
                            <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['name']); ?> · <?php echo ucfirst($u['role']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm">Description</label>
                        <textarea name="description" id="editTechDesc" class="form-control-clean" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Department Staff Roster & Workload -->
<div class="modal fade modal-clean" id="departmentRosterModal" tabindex="-1" aria-labelledby="departmentRosterModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header-clean d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="modal-title-clean mb-1" id="departmentRosterModalLabel">
                        <i class="fas fa-users-cog text-primary me-2"></i>Department Faculty Roster
                    </h5>
                    <p class="text-muted small mb-0" id="rosterDeptSubheading">Faculty members, program assignments, and teaching workloads</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body-clean p-4">
                <!-- Roster KPI Quick Strip -->
                <div class="row g-3 mb-4" id="rosterKpiStrip">
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border d-flex align-items-center gap-3">
                            <div class="rounded-circle p-2 bg-primary-subtle text-primary fs-5">
                                <i class="fas fa-chalkboard-teacher"></i>
                            </div>
                            <div>
                                <small class="text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Assigned Faculty</small>
                                <h4 class="mb-0 fw-bold" id="rosterTotalFaculty">0</h4>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border d-flex align-items-center gap-3">
                            <div class="rounded-circle p-2 bg-success-subtle text-success fs-5">
                                <i class="fas fa-book-open"></i>
                            </div>
                            <div>
                                <small class="text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Curriculum Subjects</small>
                                <h4 class="mb-0 fw-bold" id="rosterTotalSubjects">0</h4>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border d-flex align-items-center gap-3">
                            <div class="rounded-circle p-2 bg-info-subtle text-info fs-5">
                                <i class="fas fa-calendar-alt"></i>
                            </div>
                            <div>
                                <small class="text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Weekly Periods</small>
                                <h4 class="mb-0 fw-bold" id="rosterTotalPeriods">0</h4>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Roster Table Container -->
                <div class="table-responsive" id="rosterTableWrapper">
                    <table class="table table-hover align-middle mb-0" id="rosterTable">
                        <thead class="table-light">
                            <tr>
                                <th>Faculty Member</th>
                                <th>Role / Designation</th>
                                <th>Assigned Programs</th>
                                <th class="text-center">Active Subjects</th>
                                <th class="text-center">Weekly Periods</th>
                                <th>Contact</th>
                            </tr>
                        </thead>
                        <tbody id="rosterTableBody">
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                                    Loading department faculty roster...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Empty State Container -->
                <div class="d-none text-center py-5" id="rosterEmptyState">
                    <i class="fas fa-user-friends fa-3x text-muted mb-3 opacity-50"></i>
                    <h5 class="fw-bold text-muted">No Faculty Members Found</h5>
                    <p class="text-muted small mb-0">No teachers or staff have been assigned to this department or its programs yet.</p>
                </div>
            </div>
            <div class="modal-footer-clean">
                <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
