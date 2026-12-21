<?php
/**
 * View Partial: Individual Mode Attendance (Search & Multi-Roll Instant Mark)
 * Namespace: views/attendance/subject/individual_mode.php
 */
?>
<div class="tab-pane fade <?php echo $active_tab === 'individual-mode' ? 'show active' : ''; ?>" id="individual-mode">
    <div class="text-center py-2" id="search-container">
        <h3 class="individual-mode-title text-center">Individual Attendance</h3>
        <p class="individual-mode-subtitle text-center">Search by name or filter by class to mark quickly.</p>
        
        <!-- Filter Controls & Unified Search Wrapper -->
        <div class="mx-auto" style="max-width: 580px;">
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <select class="form-select individual-mode-select" id="indvTech" data-attendance-change="individual-filter">
                        <?php if (!$attendanceService->hasRestrictedTechnologyScope() || count($all_technologies) > 1): ?><option value="0"><?= $attendanceService->hasRestrictedTechnologyScope() ? 'All Assigned Technologies' : 'All Technologies' ?></option><?php endif; ?>
                        <?php foreach ($all_technologies as $tech): ?>
                            <option value="<?php echo $tech['id']; ?>"><?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <select class="form-select individual-mode-select" id="indvClass" data-attendance-change="individual-filter">
                        <option value="">All Classes</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <select class="form-select individual-mode-select" id="indvSection" data-attendance-change="individual-filter">
                        <option value="">All Sections</option>
                        <?php foreach ($sections as $s): ?>
                            <option value="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <select class="form-select individual-mode-select mb-2" id="indvShift" data-attendance-change="individual-filter" aria-label="Shift">
                        <option value="">All shifts</option><?php foreach (AcademicShiftService::names($conn, (int)$institution['id']) as $period): ?><option value="<?= htmlspecialchars($period) ?>"><?= htmlspecialchars($period) ?></option><?php endforeach; ?>
                    </select>
                    <select class="form-select individual-mode-select" id="indvSubject" data-attendance-change="trigger-search">
                        <option value="0">Select subject</option>
                    </select>
                <label class="small mt-2 w-100">Lecture start
                    <input type="time" class="form-control rounded-pill" id="indvLecture" data-attendance-change="trigger-search">
                    <span class="text-muted">Use the same start time for everyone in this lecture.</span>
                </label>
                </div>
            </div>
            
            <!-- Clean Search & Multi-Roll Input Pill (Image 2 style) -->
            <div class="individual-mode-search-wrap">
                <i class="fas fa-search individual-mode-search-icon"></i>
                <input type="text" class="form-control individual-mode-search-input search-input-clearable" id="studentSearch" placeholder="Enter Name or Roll No..." autocomplete="off">
                
                <!-- Live Results Dropdown Container -->
                <div id="searchResults" class="position-absolute w-100 bg-white rounded-4 shadow-lg border mt-2 overflow-hidden" style="display:none; z-index: 1000; text-align: left; max-height: 400px; overflow-y: auto;">
                </div>
            </div>

            <!-- Mark Remaining Button for Individual Mode -->
            <div class="mt-3">
                <button type="button" class="btn btn-absent-action rounded-pill shadow-sm py-2 px-4 mb-2" data-attendance-action="mark-remaining" data-mode="individual" id="indvMarkRemainingBtn" style="display: none;">
                    <i class="fas fa-user-xmark me-2"></i> Mark Remaining Absent
                </button>
            </div>
        </div>
    </div>
</div>
