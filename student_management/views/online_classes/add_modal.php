<?php
/**
 * View Partial: Schedule Online Class Modal (Fixed Sticky Footer & Smooth Scroll)
 */
$defaultClassStart = (new DateTimeImmutable('now'))->modify('+15 minutes');
?>
<div class="modal fade" id="addClassModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form action="online_classes.php?ajax=1" method="POST" id="addOnlineClassForm" data-ajax-self="true" class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <input type="hidden" name="action" value="add_online_class">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token ?? ($_SESSION['csrf_token'] ?? '')); ?>">
            
            <div class="modal-header border-bottom py-3 px-4 bg-white">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-0">
                    <i class="fas fa-video text-primary"></i> Schedule Online Class
                </h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-4 <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'd-none' : ''; ?>">
                        <label class="form-label small fw-bold text-dark mb-1">Program Group / Program</label>
                        <select name="dept_tech" id="deptTechSelectOnline" class="form-select rounded-3 shadow-none border">
                            <option value="">All Program Groups</option>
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
                                    <?php foreach ($dept['programs'] as $p): 
                                        if ($is_restricted_role && !in_array($p['id'], $user_tech_ids)) continue;
                                    ?>
                                        <option value="<?php echo $dept['id'] . '_' . $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($is_restricted_role && count($user_tech_ids) <= 1): ?>
                        <input type="hidden" name="dept_tech" value="<?php echo ($_SESSION['department_id'] ?? '') . '_' . ($user_tech_ids[0] ?? 0); ?>">
                    <?php endif; ?>

                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">Target Class *</label>
                        <select name="class_name" id="classSelectOnline" class="form-select rounded-3 shadow-none border" required>
                            <option value="All">All Classes</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?php echo htmlspecialchars($c); ?>">Class <?php echo htmlspecialchars($c); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">Section</label>
                        <select name="section" id="sectionSelect" class="form-select rounded-3 shadow-none border">
                            <option value="">All Sections</option>
                        </select>
                    </div>

                    <div class="col-md-8">
                        <label class="form-label small fw-bold text-dark mb-1">Class Title *</label>
                        <input type="text" name="title" class="form-control rounded-3 shadow-none border" required placeholder="e.g. Advanced Physics Session">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">Subject</label>
                        <select name="subject_id" id="subjectSelectOnline" class="form-select rounded-3 shadow-none border">
                            <option value="">Select a program and class first</option>
                        </select>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">Platform *</label>
                        <select name="platform" class="form-select rounded-3 shadow-none border">
                            <option value="zoom">Zoom</option>
                            <option value="gmeet">Google Meet</option>
                            <option value="teams">MS Teams</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-bold text-dark mb-1">Meeting URL *</label>
                        <input type="url" name="meeting_url" class="form-control rounded-3 shadow-none border" required placeholder="https://zoom.us/j/...">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">Date *</label>
                        <input type="date" name="class_date" class="form-control rounded-3 shadow-none border" required min="<?php echo date('Y-m-d'); ?>" value="<?php echo $defaultClassStart->format('Y-m-d'); ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">Start Time *</label>
                        <input type="time" name="start_time" class="form-control rounded-3 shadow-none border" required value="<?php echo $defaultClassStart->format('H:i'); ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">Duration (mins)</label>
                        <input type="number" name="duration_minutes" class="form-control rounded-3 shadow-none border" value="60" min="5" max="480">
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-bold text-dark mb-1">Description / Instructions</label>
                        <textarea name="description" class="form-control rounded-3 shadow-none border" rows="2" placeholder="Notes for students before joining..."></textarea>
                    </div>

                    <div class="col-12">
                        <div id="onlineClassAudiencePreview" class="online-class-audience-preview" role="status" aria-live="polite">
                            <i class="fas fa-users" aria-hidden="true"></i>
                            <span>Checking selected audience...</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-top bg-light py-3 px-4 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-light rounded-pill px-4 fw-semibold border shadow-none" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" id="scheduleOnlineClassButton" class="btn btn-primary rounded-pill px-4 fw-semibold shadow-sm">Schedule Class</button>
            </div>
        </form>
    </div>
</div>
