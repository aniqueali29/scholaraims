<?php
/**
 * View Partial: Manual Mode Attendance Register
 * Namespace: views/attendance/subject/manual_mode.php
 */
?>
<div class="tab-pane fade <?php echo $active_tab === 'manual-mode' ? 'show active' : ''; ?>" id="manual-mode">
    <!-- Single-Row Responsive Filters & Quick Actions -->
    <div class="attendance-filter-bar">
        <!-- Technology Filter -->
        <div class="attendance-filter-group">
            <select id="manualTech" class="attendance-filter-select" data-attendance-change="filter-attendance" title="Program / Group">
                <?php if (!$attendanceService->hasRestrictedTechnologyScope() || count($all_technologies) > 1): ?><option value="0"><?= $attendanceService->hasRestrictedTechnologyScope() ? 'All Assigned Technologies' : 'All Technologies' ?></option><?php endif; ?>
                <?php foreach ($all_technologies as $tech): ?>
                    <option value="<?php echo $tech['id']; ?>" <?php echo $technology_filter == $tech['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Class Filter -->
        <div class="attendance-filter-group">
            <select id="manualClass" class="attendance-filter-select" data-attendance-change="filter-attendance" title="Select Class">
                <option value="">Select Class</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>>
                        Class <?php echo htmlspecialchars($c); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Section Filter -->
        <div class="attendance-filter-group">
            <select id="manualSection" class="attendance-filter-select" data-attendance-change="filter-attendance" title="Filter Section">
                <option value="">All Sections</option>
                <?php foreach ($sections as $s): ?>
                    <option value="<?php echo htmlspecialchars($s); ?>" <?php echo $section_filter === $s ? 'selected' : ''; ?>>
                        Sec <?php echo htmlspecialchars($s); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Subject Filter -->
        <div class="attendance-filter-group">
            <select id="manualShift" class="attendance-filter-select" data-attendance-change="filter-attendance" aria-label="Shift">
                <option value="">All shifts</option>
                <?php foreach (AcademicShiftService::names($conn, (int)$institution['id']) as $period): ?>
                    <option <?= $period === $shift ? 'selected' : '' ?>><?= $period ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="attendance-filter-group" style="<?php echo empty($class_filter) ? 'opacity:0.6;pointer-events:none;' : ''; ?>">
            <select id="manualSubjectDropdown" class="attendance-filter-select" data-attendance-change="manual-subject" title="Select Subject">
                <option value="0">Select subject</option>
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?php echo (int)$sub['id']; ?>" <?php echo $subject_filter == $sub['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($sub['subject_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <label class="attendance-filter-group small">Lecture start
            <input type="time" id="manualLecture" class="attendance-filter-select" data-attendance-change="manual-subject" value="<?= htmlspecialchars($lecture) ?>">
        </label>
        <?php if ($lecture === ''): ?><small class="text-muted">Viewing daily records. Select a start time to mark a lecture.</small><?php endif; ?>
        <!-- Quick Bulk Actions -->
        <?php if (!empty($students)): ?>
        <div class="w-100">
            <label for="manualRosterSearch" class="visually-hidden">Search by student name or roll number</label>
            <div class="position-relative w-100">
                <input type="text" role="searchbox" enterkeyhint="search" id="manualRosterSearch"
                       class="form-control rounded-pill ps-3 pe-5" autocomplete="off"
                       placeholder="Search by name or roll number" aria-controls="attendanceForm">
            </div>
            <div id="manualRosterCount" class="small text-muted mt-2 text-center" role="status"><?= count($students) ?> students</div>
        </div>
        <div class="attendance-filter-group w-100 d-flex justify-content-center my-1">
            <div class="btn-group shadow-sm rounded-pill overflow-hidden border">
                <button type="button" class="btn btn-white fw-bold px-3 text-success hover-bg-light border-end" data-attendance-action="mark-all" data-status="present" title="Mark All Present">
                    <i class="fas fa-check-circle me-1"></i> <span>All Present</span>
                </button>
                <button type="button" class="btn btn-white fw-bold px-3 text-danger hover-bg-light" data-attendance-action="mark-all" data-status="absent" title="Mark All Absent">
                    <i class="fas fa-times me-1"></i> <span>All Absent</span>
                </button>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Students List -->
    <?php if (empty($students)): ?>
        <?php if (empty($class_filter)): ?>
        <div class="text-center py-5">
            <div class="mb-3 text-muted opacity-25">
                <i class="fas fa-filter fa-4x"></i>
            </div>
            <h5 class="text-muted fw-bold">Please Select a Class</h5>
            <p class="text-secondary small">Choose a class from the toolbar above to load student records.</p>
        </div>
        <?php else: ?>
        <div class="text-center py-5">
            <div class="mb-3 text-muted opacity-25">
                <i class="fas fa-clipboard-user fa-4x"></i>
            </div>
            <h5 class="text-muted fw-bold">No Students Found</h5>
            <p class="text-secondary small">Try changing the section or technology filters.</p>
        </div>
        <?php endif; ?>
    <?php else: ?>
        <form method="POST" id="attendanceForm">
            <input type="hidden" name="action" value="mark_attendance">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="attendance_date" value="<?php echo htmlspecialchars($selected_date, ENT_QUOTES, 'UTF-8'); ?>">
            
            <div class="d-flex flex-column gap-2">
                <?php 
                $current_class_header = "";
                foreach ($students as $student): 
                    $this_class = $student['class_name'] . ' - ' . $student['section'];
                    if ($this_class !== $current_class_header):
                        echo "<div data-register-heading class='badge bg-light text-dark border p-2 px-3 align-self-start mt-2 mb-1'><i class='fas fa-graduation-cap me-2 text-primary'></i>" . htmlspecialchars($this_class) . "</div>";
                        $current_class_header = $this_class;
                    endif;
                ?>
                <div data-name="<?= htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8') ?>"
                     data-roll="<?= htmlspecialchars($student['roll_no'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                     class="student-row p-4 border rounded-4 bg-white mb-2 shadow-sm">
                    <div class="row align-items-center g-3">
                        <div class="col-lg-5 col-md-12">
                            <div class="d-flex align-items-center">
                                <div class="avatar-small">
                                    <span><?php echo htmlspecialchars(substr($student['name'], 0, 1)); ?></span>
                                </div>
                                <div>
                                    <h6 class="mb-1 fw-bold text-dark fs-6"><?php echo htmlspecialchars($student['name']); ?></h6>
                                    <?php if (!empty($student['late_requested_at'])): ?>
                                        <label class="badge bg-warning text-dark" for="l_<?= (int)$student['id'] ?>">
                                            QR scan <?= htmlspecialchars(substr($student['late_requested_at'], 11, 5)) ?> · Select Late and save to approve
                                        </label>
                                    <?php endif; ?>
                                    <div class="small text-muted fw-medium font-monospace">Roll No: <?php echo htmlspecialchars($student['roll_no']); ?></div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-lg-7 col-md-12">
                            <div class="d-flex align-items-center justify-content-lg-end justify-content-between flex-wrap gap-3">
                                <!-- Attendance Options -->
                                <div data-pending="<?= empty($student['late_requested_at']) ? 0 : 1 ?>" class="attendance-options bg-light rounded-pill p-1 d-inline-flex">
                                    <div class="attendance-option opt-present" title="Present">
                                        <input type="radio" name="attendance[<?php echo $student['id']; ?>]" id="p_<?php echo $student['id']; ?>" value="present" <?php echo ($student['attendance_status'] === 'present') ? 'checked' : ''; ?>>
                                        <label for="p_<?php echo $student['id']; ?>" class="rounded-circle d-flex align-items-center justify-content-center"><i class="fas fa-check"></i></label>
                                    </div>
                                    <div class="attendance-option opt-absent" title="Absent">
                                        <input type="radio" name="attendance[<?php echo $student['id']; ?>]" id="a_<?php echo $student['id']; ?>" value="absent" <?php echo ($student['attendance_status'] === 'absent') ? 'checked' : ''; ?>>
                                        <label for="a_<?php echo $student['id']; ?>" class="rounded-circle d-flex align-items-center justify-content-center"><i class="fas fa-times"></i></label>
                                    </div>
                                    <div class="attendance-option opt-late" title="Late">
                                        <input type="radio" name="attendance[<?php echo $student['id']; ?>]" id="l_<?php echo $student['id']; ?>" value="late" <?php echo ($student['attendance_status'] === 'late') ? 'checked' : ''; ?>>
                                        <label for="l_<?php echo $student['id']; ?>" class="rounded-circle d-flex align-items-center justify-content-center"><i class="fas fa-clock"></i></label>
                                    </div>
                                    <div class="attendance-option opt-excused" title="Excused">
                                        <input type="radio" name="attendance[<?php echo $student['id']; ?>]" id="e_<?php echo $student['id']; ?>" value="excused" <?php echo ($student['attendance_status'] === 'excused') ? 'checked' : ''; ?>>
                                        <label for="e_<?php echo $student['id']; ?>" class="rounded-circle d-flex align-items-center justify-content-center"><i class="fas fa-file-medical"></i></label>
                                    </div>
                                </div>

                                <!-- Remarks Input -->
                                <div class="d-flex align-items-center bg-light rounded-pill px-3 py-2 flex-grow-1" style="min-width: 150px; max-width: 250px;">
                                    <i class="fas fa-pencil-alt text-muted small me-2"></i>
                                    <input type="text" name="remarks[<?php echo $student['id']; ?>]" 
                                           class="remark-input bg-transparent border-0 p-0 text-dark" 
                                           placeholder="Note..."
                                           value="<?php echo htmlspecialchars($student['remarks'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <div class="d-none d-lg-block mt-4 text-end">
                <button type="button" class="btn btn-primary rounded-pill px-5 shadow-sm fw-bold" data-attendance-action="save-manual">
                    <i class="fas fa-save me-2"></i>Save Attendance
                </button>
            </div>
        </form>
    <?php endif; ?>
</div>
