<?php
/**
 * View Partial: Individual Mode Attendance (Search & Multi-Roll Instant Mark)
 * Namespace: views/attendance/subject/individual_mode.php
 */
?>
<div class="tab-pane fade <?php echo $active_tab === 'individual-mode' ? 'show active' : ''; ?>" id="individual-mode">
    <div class="text-center py-4" id="search-container">
        <h4 class="mb-2 fw-bold text-dark">Individual Attendance</h4>
        <p class="text-muted mb-4">Search by student name or roll number, or enter comma-separated rolls for batch check-in.</p>
        
        <!-- Filter Controls & Unified Search Wrapper -->
        <div class="mx-auto" style="max-width: 580px;">
            <div class="row g-2 mb-2">
                <div class="col-md-4">
                    <select class="form-select rounded-pill shadow-sm border" id="indvTech" data-attendance-change="individual-filter" style="font-size: 0.85rem; height: 42px;">
                        <option value="0">All Technologies</option>
                        <?php foreach ($all_technologies as $tech): ?>
                            <option value="<?php echo $tech['id']; ?>"><?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <select class="form-select rounded-pill shadow-sm border" id="indvClass" data-attendance-change="individual-filter" style="font-size: 0.85rem; height: 42px;">
                        <option value="">All Classes</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <select class="form-select rounded-pill shadow-sm border" id="indvSection" data-attendance-change="individual-filter" style="font-size: 0.85rem; height: 42px;">
                        <option value="">All Sections</option>
                        <?php foreach ($sections as $s): ?>
                            <option value="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <select class="form-select rounded-pill shadow-sm border" id="indvSubject" data-attendance-change="trigger-search" style="font-size: 0.85rem; height: 42px;">
                        <option value="0">General Attendance</option>
                    </select>
                </div>
            </div>
            
            <!-- Clean Search & Multi-Roll Input -->
            <div class="position-relative mt-3 mb-3">
                <i class="fas fa-search position-absolute text-muted" style="left: 18px; top: 50%; transform: translateY(-50%); font-size: 0.95rem; z-index: 5; pointer-events: none;"></i>
                <input type="text" class="form-control form-control-lg bg-white shadow-sm border search-input-clearable" id="studentSearch" placeholder="Enter Name or Roll No (e.g. 101, 102)..." autocomplete="off" style="padding-left: 48px; padding-right: 42px; border-radius: 50px; font-size: 0.92rem; height: 48px; width: 100%;">
                
                <!-- Live Results Dropdown Container -->
                <div id="searchResults" class="position-absolute w-100 bg-white rounded-4 shadow-lg border mt-2 overflow-hidden" style="display:none; z-index: 1000; text-align: left; max-height: 400px; overflow-y: auto;">
                </div>
            </div>

            <!-- Mark Remaining Button for Individual Mode -->
            <div>
                <button type="button" class="btn btn-absent-action rounded-pill shadow-sm py-2 px-4 mb-2" data-attendance-action="mark-remaining" data-mode="individual" id="indvMarkRemainingBtn" style="display: none;">
                    <i class="fas fa-user-xmark me-2"></i> Mark Remaining Absent
                </button>
            </div>
        </div>
    </div>
</div>