<?php
/**
 * View Partial: Academic Programs & Technology Modal Dialogs
 *
 * Variables expected:
 * - $staff_users: array
 */
?>
<!-- Add Program Group Modal -->
<div class="modal fade" id="addDeptModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5><i class="fas fa-plus-circle me-2" style="color:#6366f1;"></i>New Program Group</h5>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <form data-ajax-self data-action="add_department" data-modal-id="addDeptModal">
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="add_department">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-3">
                        <label class="form-label-sm">Program Group Name <span class="text-danger">*</span></label>
                        <input type="text" name="dept_name" class="form-control-clean" placeholder="e.g. Computer Science" required maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm">Program Head</label>
                        <select name="hod_id" class="form-select-clean">
                            <option value="">— Select Program Head (optional) —</option>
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
                    <button type="submit" class="btn-modal-primary" id="addDeptSubmit">Create Program Group</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Program Group Modal -->
<div class="modal fade" id="editDeptModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5><i class="fas fa-pen me-2" style="color:#6366f1;"></i>Edit Program Group</h5>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <form data-ajax-self data-action="edit_department" data-modal-id="editDeptModal">
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="edit_department">
                    <input type="hidden" name="dept_id" id="editDeptId">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-3">
                        <label class="form-label-sm">Program Group Name <span class="text-danger">*</span></label>
                        <input type="text" name="dept_name" id="editDeptName" class="form-control-clean" required maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm">Program Head</label>
                        <select name="hod_id" id="editDeptHod" class="form-select-clean">
                            <option value="">— Select Program Head (optional) —</option>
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
                        <label class="form-label fw-semibold" for="addProgramCode">Program code</label>
                        <input class="form-control-clean" id="addProgramCode" name="program_code" required maxlength="20" placeholder="e.g. CIT" aria-describedby="addCodeHelp">
                        <div id="addCodeHelp" class="form-text">Use this unique code in subject imports and exports.</div>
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
                        <label class="form-label-sm" for="addTechSeatCapacity">Annual intake capacity</label>
                        <div class="input-group input-group-sm mb-3 seat-capacity-group">
                            <input type="number" name="seat_capacity" id="addTechSeatCapacity" class="form-control-clean" min="0" value="0" placeholder="0">
                            <span class="input-group-text bg-light text-muted small seat-capacity-unit">seats</span>
                        </div>
                        <div class="form-text text-muted mb-3" style="font-size: 0.76rem; margin-top: -8px;">
                            <i class="fas fa-info-circle me-1 text-primary"></i>Enter <strong>0</strong> for unlimited capacity. The annual limit includes Year 1 enrollment and reservations. Later years are shown separately.
                        </div>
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
                        <label class="form-label fw-semibold" for="editProgramCode">Program code</label>
                        <input class="form-control-clean" id="editProgramCode" name="program_code" required maxlength="20" placeholder="e.g. CIT" aria-describedby="editCodeHelp">
                        <div id="editCodeHelp" class="form-text">Use this unique code in subject imports and exports.</div>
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
                        <label class="form-label-sm" for="editTechSeatCapacity">Annual intake capacity</label>
                        <div class="input-group input-group-sm mb-3 seat-capacity-group">
                            <input type="number" name="seat_capacity" id="editTechSeatCapacity" class="form-control-clean" min="0" value="0" placeholder="0">
                            <span class="input-group-text bg-light text-muted small seat-capacity-unit">seats</span>
                        </div>
                        <div class="form-text text-muted mb-3" style="font-size: 0.76rem; margin-top: -8px;">
                            <i class="fas fa-info-circle me-1 text-primary"></i>Enter <strong>0</strong> for unlimited capacity. The annual limit includes Year 1 enrollment and reservations. Later years are shown separately.
                        </div>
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

<!-- Program Staff Roster Modal -->
<div class="modal fade" id="departmentRosterModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content modal-card shadow-lg border-0">
            <div class="modal-header-clean bg-white p-4 d-flex justify-content-between align-items-center flex-shrink-0 border-bottom">
                <div>
                    <h5 class="fw-bold mb-0 text-slate-800"><i class="fas fa-chalkboard-teacher me-2 text-primary"></i><span id="deptRosterTitle">Program Staff Roster</span></h5>
                    <p class="text-muted small mb-0 mt-1" id="deptRosterSubtitle">Staff members assigned to this program group</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body-clean modal-body p-0" id="deptRosterContent"></div>
            <div class="modal-footer-clean p-3 bg-light border-top flex-shrink-0 d-flex justify-content-end">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
