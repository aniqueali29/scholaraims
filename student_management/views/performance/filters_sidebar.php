<?php
/**
 * Academic Performance - Filters Sidebar Partial
 * 
 * Variables expected:
 * - $sessions_list: array
 * - $technologies: array
 * - $exam_types: array
 * - $classes: array
 * - $sections: array
 * - $all_students: array
 * - $institution: array
 */
?>
<div class="filter-sidebar shadow-sm">
    <div class="filter-header">
        <i class="fas fa-filter text-primary"></i>
        <h5 class="mb-0 fw-bold">Analysis Filters</h5>
    </div>

    <div class="filter-section-title">Session &amp; Dates</div>
    
    <div class="mb-3">
        <label class="filter-label">Academic Session</label>
        <select id="filter-session" class="form-select filter-control">
            <option value="-1">All Sessions</option>
            <?php foreach($sessions_list as $s): ?>
                <option value="<?php echo $s['id']; ?>" <?php echo ($s['is_active'] ? 'selected' : ''); ?>>
                    <?php echo htmlspecialchars($s['session_name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="mb-3">
        <label class="filter-label">Exam Date Range</label>
        <div class="row g-2">
            <div class="col-12 mb-2">
                <input type="date" id="filter-date-start" class="form-control filter-control" 
                       value="<?php echo !empty($institution['active_session_start']) ? $institution['active_session_start'] : date('Y-m-01'); ?>"
                       title="Start Date">
                <small class="text-muted ps-1">Start Date</small>
            </div>
            <div class="col-12">
                <input type="date" id="filter-date-end" class="form-control filter-control" 
                       value="<?php echo !empty($institution['active_session_end']) ? $institution['active_session_end'] : date('Y-12-31'); ?>"
                       title="End Date">
                <small class="text-muted ps-1">End Date</small>
            </div>
        </div>
    </div>

    <div class="filter-section-title">Performance Filters</div>

    <div class="mb-3">
        <label class="filter-label">Exam Type</label>
        <select id="filter-exam-type" class="form-select filter-control">
            <option value="">All Types</option>
            <?php foreach($exam_types as $type): ?>
                <option value="<?php echo htmlspecialchars($type); ?>"><?php echo htmlspecialchars($type); ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="mb-3">
        <label class="filter-label">Academic Program / Technology</label>
        <select id="filter-technology" class="form-select filter-control">
            <option value="0">All Programs</option>
            <?php foreach($technologies as $tech): ?>
                <option value="<?php echo $tech['id']; ?>">
                    <?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="mb-3">
        <label class="filter-label">Class</label>
        <select id="filter-class" class="form-select filter-control">
            <option value="">All Classes</option>
            <?php foreach($classes as $c): ?>
                <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="mb-3">
        <label class="filter-label">Section</label>
        <select id="filter-section" class="form-select filter-control">
            <option value="">All Sections</option>
            <?php foreach($sections as $sec): ?>
                <option value="<?php echo htmlspecialchars($sec); ?>"><?php echo htmlspecialchars($sec); ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="filter-section-title">Specific Report</div>

    <div class="mb-3">
        <label class="filter-label">Individual Student</label>
        <select id="filter-student" class="form-select filter-control">
            <option value="0">All Students</option>
            <?php foreach($all_students as $st): ?>
                <option value="<?php echo $st['id']; ?>">
                    <?php echo htmlspecialchars($st['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <button type="button" class="apply-btn" id="btnApplyPerfFilters">
        <i class="fas fa-sync-alt me-2"></i> Apply Filters
    </button>
    
    <a href="#" class="reset-link" id="btnResetPerfFilters">
        <i class="fas fa-undo me-1"></i> Reset to Defaults
    </a>
</div>
