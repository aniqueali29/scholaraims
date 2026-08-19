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
<div class="offcanvas-lg offcanvas-start h-100 filter-sidebar-offcanvas" tabindex="-1" id="perfFilterSidebar" aria-labelledby="perfFilterSidebarLabel">
    <div class="glass-panel h-100 p-4 w-100">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h5 class="fw-bold mb-0" id="perfFilterSidebarLabel">
                <i class="fas fa-filter me-2 text-primary"></i>Filters
            </h5>
            <!-- Close button for Mobile Offcanvas -->
            <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#perfFilterSidebar" aria-label="Close"></button>
        </div>

        <div class="mb-3">
            <label class="form-label small fw-bold text-dark">Academic Session</label>
            <select id="filter-session" class="filter-select-input">
                <option value="-1">All Sessions</option>
                <?php foreach($sessions_list as $s): ?>
                    <option value="<?php echo $s['id']; ?>" <?php echo ($s['is_active'] ? 'selected' : ''); ?>>
                        <?php echo htmlspecialchars($s['session_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label small fw-bold text-dark">Exam Date Range</label>
            <div class="filter-date-input-wrap mb-2">
                <i class="fas fa-calendar-alt filter-date-icon"></i>
                <input type="date" id="filter-date-start" class="filter-date-input" 
                       value="<?php echo !empty($institution['active_session_start']) ? $institution['active_session_start'] : date('Y-m-01'); ?>"
                       title="Start Date">
            </div>
            <div class="text-center my-1.5 small text-muted fw-semibold" style="font-size: 0.78rem;">to</div>
            <div class="filter-date-input-wrap">
                <i class="fas fa-calendar-check filter-date-icon"></i>
                <input type="date" id="filter-date-end" class="filter-date-input" 
                       value="<?php echo !empty($institution['active_session_end']) ? $institution['active_session_end'] : date('Y-12-31'); ?>"
                       title="End Date">
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label small fw-bold text-dark">Exam Type</label>
            <select id="filter-exam-type" class="filter-select-input">
                <option value="">All Types</option>
                <?php foreach($exam_types as $type): ?>
                    <option value="<?php echo htmlspecialchars($type); ?>"><?php echo htmlspecialchars($type); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label small fw-bold text-dark">Academic Program / Technology</label>
            <select id="filter-technology" class="filter-select-input">
                <option value="0">All Programs</option>
                <?php foreach($technologies as $tech): ?>
                    <option value="<?php echo $tech['id']; ?>">
                        <?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label small fw-bold text-dark">Class</label>
            <select id="filter-class" class="filter-select-input">
                <option value="">All Classes</option>
                <?php foreach($classes as $c): ?>
                    <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label small fw-bold text-dark">Section</label>
            <select id="filter-section" class="filter-select-input">
                <option value="">All Sections</option>
                <?php foreach($sections as $sec): ?>
                    <option value="<?php echo htmlspecialchars($sec); ?>"><?php echo htmlspecialchars($sec); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="mb-4">
            <label class="form-label small fw-bold text-dark">Individual Student</label>
            <select id="filter-student" class="filter-select-input select2-student-filter">
                <option value="0">All Students</option>
                <?php foreach($all_students as $st): ?>
                    <option value="<?php echo $st['id']; ?>">
                        <?php echo htmlspecialchars($st['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="button" class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm" id="btnApplyPerfFilters">
            Apply Filters
        </button>
        
        <button type="button" class="btn btn-link text-muted w-100 text-decoration-none small mt-2 fw-medium" id="btnResetPerfFilters">
            <i class="fas fa-undo me-1"></i> Reset to Defaults
        </button>
    </div>
</div>
