<?php
/**
 * View Partial: Homework Add/Edit & View Students Modals
 */
?>
<!-- Add/Edit Homework Modal -->
<div class="modal fade" id="addHomeworkModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" enctype="multipart/form-data" class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <input type="hidden" name="action" value="add_homework">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            
            <div class="modal-header border-bottom py-3 px-4 bg-white">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-0">
                    <i class="fas fa-plus-circle text-primary"></i> Assign Homework
                </h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
                
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark mb-1">Class *</label>
                            <select name="class_name" class="form-select rounded-3 shadow-none border" required id="classInput">
                                <option value="">Select Class</option>
                                <?php foreach ($classes as $c): 
                                    $display = (stripos($c, 'Class') === 0) ? $c : "Class $c";
                                ?>
                                    <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($display); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'style="display:none;"' : ''; ?>>
                            <label class="form-label small fw-bold text-dark mb-1">Department / Program *</label>
                            <select name="dept_tech" id="deptTechInput" class="form-select rounded-3 shadow-none border" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? '' : 'required'; ?>>
                                <option value="">Select Dept/Prog</option>
                                <?php foreach ($departments as $dept): 
                                    if ($is_restricted_role) {
                                        $has_prog = false;
                                        foreach ($dept['programs'] as $prog) {
                                            if (in_array($prog['id'], $user_tech_ids)) { $has_prog = true; break; }
                                        }
                                        if (!$has_prog) continue;
                                    }
                                ?>
                                    <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                        <?php if (!$is_restricted_role): ?>
                                            <option value="<?php echo $dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                        <?php endif; ?>
                                        <?php foreach ($dept['programs'] as $prog): 
                                            if ($is_restricted_role && !in_array($prog['id'], $user_tech_ids)) continue;
                                        ?>
                                            <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>">
                                                <?php echo htmlspecialchars($prog['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($is_restricted_role && count($user_tech_ids) <= 1): ?>
                            <input type="hidden" name="dept_tech" id="deptTechInput" value="<?php echo ($_SESSION['department_id'] ?? '') . '_' . ($user_tech_ids[0] ?? 0); ?>">
                        <?php endif; ?>

                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark mb-1">Section</label>
                            <select name="section" id="sectionSelectHW" class="form-select rounded-3 shadow-none border">
                                <option value="">All Sections</option>
                            </select>
                        </div>

                        <div class="col-md-8">
                            <label class="form-label small fw-bold text-dark mb-1">Homework Title *</label>
                            <input type="text" name="title" class="form-control rounded-3 shadow-none border" required placeholder="e.g. Chapter 3 Exercises & Notes">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark mb-1">Subject *</label>
                            <select name="subject_id" class="form-select rounded-3 shadow-none border" id="subjectSelect" required>
                                <option value="">Select Class First</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark mb-1">Due Date *</label>
                            <input type="date" name="due_date" class="form-control rounded-3 shadow-none border" required min="<?php echo date('Y-m-d'); ?>">
                        </div>

                        <div class="col-md-8">
                            <label class="form-label small fw-bold text-dark mb-1">Attachment File</label>
                            <input type="file" name="homework_file" class="form-control rounded-3 shadow-none border" accept=".pdf,.doc,.docx,.txt,.zip,image/*">
                            <div id="currentAttachmentInfo" class="mt-2" style="display: none;">
                                <small class="text-muted d-flex align-items-center gap-2">
                                    <i class="fas fa-paperclip text-primary"></i> Current: 
                                    <a id="currentAttachmentLink" target="_blank" rel="noopener noreferrer" class="text-primary text-decoration-none fw-bold">View Current File</a>
                                </small>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark mb-1">Instructions / Description</label>
                            <textarea name="description" class="form-control rounded-3 shadow-none border" rows="2" placeholder="Write clear instructions for students..."></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light py-3 px-4 d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-light rounded-pill px-4 fw-semibold border shadow-none" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold shadow-sm">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

<!-- View Assigned Students Modal -->
<div class="modal fade" id="viewStudentsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: 540px;">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom py-3 px-4 bg-white align-items-start">
                <div class="flex-grow-1 min-width-0 pe-2">
                    <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-2 text-truncate" style="font-size: 1.15rem;">
                        <i class="fas fa-users text-primary"></i>
                        <span id="viewStudentsTitle" class="text-truncate">Homework Title</span>
                    </h5>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge px-3 py-1 rounded-pill fw-semibold bg-light text-secondary border" id="viewStudentsSection">All Sections</span>
                        <span class="badge px-3 py-1 rounded-pill fw-semibold bg-primary bg-opacity-10 text-primary border border-primary-subtle">
                            <i class="fas fa-user-graduate me-1"></i>
                            <span id="viewStudentsCount" class="fw-bold">0</span> Students Assigned
                        </span>
                    </div>
                </div>
                <button type="button" class="btn-close shadow-none mt-1" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0 bg-light">
                <div id="assignedStudentsList">
                    <!-- Dynamic Student Cards and Search Input injected by JS -->
                </div>
            </div>
            <div class="modal-footer border-top bg-white py-2.5 px-4 d-flex justify-content-end">
                <button type="button" class="btn btn-light rounded-pill px-4 fw-semibold border shadow-none" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
