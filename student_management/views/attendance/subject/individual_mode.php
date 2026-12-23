<?php
/**
 * View Partial: Individual Mode Attendance (Search & Multi-Roll Instant Mark)
 * Namespace: views/attendance/subject/individual_mode.php
 */
?>
<div class="tab-pane fade <?php echo $active_tab === 'individual-mode' ? 'show active' : ''; ?>" id="individual-mode">
    <div id="search-container">
        <h3 class="lecture-title">Lecture details</h3>
        <p class="lecture-description">Select a subject and use the same start time for everyone in this lecture.</p>
        <div class="lecture-fields">
            <div>
                <label for="indvTech">Technology</label>
                <select class="form-select individual-mode-select" id="indvTech" data-attendance-change="individual-filter">
                    <?php if (!$attendanceService->hasRestrictedTechnologyScope() || count($all_technologies) > 1): ?><option value="0"><?= $attendanceService->hasRestrictedTechnologyScope() ? 'All Assigned Technologies' : 'All Technologies' ?></option><?php endif; ?>
                    <?php foreach ($all_technologies as $tech): ?>
                        <option value="<?php echo $tech['id']; ?>"><?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="indvClass">Class</label>
                <select class="form-select individual-mode-select" id="indvClass" data-attendance-change="individual-filter">
                    <option value="">All Classes</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="indvSection">Section</label>
                <select class="form-select individual-mode-select" id="indvSection" data-attendance-change="individual-filter">
                    <option value="">All Sections</option>
                    <?php foreach ($sections as $s): ?>
                        <option value="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="indvShift">Shift</label>
                <select class="form-select individual-mode-select" id="indvShift" data-attendance-change="individual-filter">
                    <option value="">All shifts</option><?php foreach (AcademicShiftService::names($conn, (int)$institution['id']) as $period): ?><option value="<?= htmlspecialchars($period) ?>"><?= htmlspecialchars($period) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="indvSubject">Subject</label>
                <select class="form-select individual-mode-select" id="indvSubject" data-attendance-change="trigger-search">
                    <option value="0">Select subject</option>
                </select>
            </div>
            <div>
                <label for="indvLecture">Lecture start</label>
                <input type="time" class="form-control" id="indvLecture" data-attendance-change="trigger-search">
            </div>
        </div>
        <div class="individual-search">
            <label for="studentSearch">Find a student</label>
            <div class="individual-mode-search-wrap">
                <i class="fas fa-search individual-mode-search-icon" aria-hidden="true"></i>
                <input type="text" class="form-control individual-mode-search-input search-input-clearable" id="studentSearch" placeholder="Search by name or roll number" autocomplete="off">
                <div id="attendanceSearchResults" class="position-absolute w-100 bg-white rounded-3 shadow-sm border mt-2" style="display:none;" aria-live="polite"></div>
            </div>
        </div>
        <button type="button" class="btn btn-absent-action rounded-pill shadow-sm py-2 px-4 mt-3" data-attendance-action="mark-remaining" data-mode="individual" id="indvMarkRemainingBtn" style="display: none;">
            <i class="fas fa-user-xmark me-2"></i> Mark Remaining Absent
        </button>
    </div>
</div>
