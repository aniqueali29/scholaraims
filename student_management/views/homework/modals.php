<?php
/**
 * View Partial: Homework Add/Edit & View Students Modals
 */
?>
<!-- Add/Edit Homework Modal -->
<div class="modal fade" id="addHomeworkModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" enctype="multipart/form-data" id="homeworkAssignmentForm" class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <input type="hidden" name="action" value="add_homework">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            
            <div class="modal-header border-bottom py-3 px-4 bg-white">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-0">
                    <i class="fas fa-plus-circle text-primary"></i> Create Assignment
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
                            <label class="form-label small fw-bold text-dark mb-1">Program Group / Program *</label>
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
                            <label class="form-label small fw-bold text-dark mb-1">Assignment Title *</label>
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
                            <input type="date" name="due_date" class="form-control rounded-3 shadow-none border" required min="<?= date('Y-m-d') ?>" data-today="<?= date('Y-m-d') ?>">
                        </div>

                        <div class="col-md-3">
                            <label for="hwTotalMarks" class="form-label small fw-bold text-dark mb-1">Total marks *</label>
                            <input type="number" id="hwTotalMarks" name="total_marks" class="form-control rounded-3 shadow-none border"
                                   required min="0.01" max="9999.99" step="0.01" value="100" inputmode="decimal">
                        </div>

                        <div class="col-md-5">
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

                        <div class="col-12">
                            <div id="homeworkAudiencePreview" class="homework-audience-preview" role="status" aria-live="polite">
                                <i class="fas fa-users" aria-hidden="true"></i>
                                <span>Select a class and program to check recipients.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light py-3 px-4 d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-light rounded-pill px-4 fw-semibold border shadow-none" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="homeworkSubmitButton" class="btn btn-primary rounded-pill px-4 fw-semibold shadow-sm">Create Assignment</button>
                </div>
            </form>
        </div>
    </div>
