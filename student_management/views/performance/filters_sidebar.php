<?php
/**
 * Academic Performance - Responsive Enterprise Filter Sidebar & Drawer Partial
 * (Inline Glass Panel on Desktop, Slide-Out Offcanvas Drawer on Mobile/Tablet)
 */
$def_start = !empty($institution['active_session_start']) ? $institution['active_session_start'] : date('Y-01-01');
$def_end = !empty($institution['active_session_end']) ? $institution['active_session_end'] : date('Y-12-31');
?>

<!-- Responsive Filters Container (Slide-out Offcanvas on Mobile, Inline Card on Desktop) -->
<div class="offcanvas-lg offcanvas-start filter-sidebar-offcanvas mb-4" tabindex="-1" id="filterSidebar" aria-labelledby="filterSidebarLabel">
    <div class="glass-panel p-4 w-100">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold mb-0 text-dark" id="filterSidebarLabel">
                <i class="fas fa-filter me-2 text-primary"></i>Filters
            </h5>
            <!-- Close button for Mobile Offcanvas -->
            <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#filterSidebar" aria-label="Close"></button>
        </div>

        <form id="performanceFilterForm" class="w-100" data-ajax-self="true" onsubmit="return false;">
            <div class="row g-3 align-items-end">
                
                <!-- Session -->
                <div class="col-12 col-md-6 col-lg-2">
                    <label class="form-label small fw-bold text-dark mb-1">Session</label>
                    <select id="filter-session" class="filter-select-input">
                        <option value="-1">All Sessions</option>
                        <?php foreach($sessions_list as $s): ?>
                            <option value="<?php echo (int)$s['id']; ?>" <?php echo !empty($s['is_active']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($s['session_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Program / Technology -->
                <div class="col-12 col-md-6 col-lg-2">
                    <label class="form-label small fw-bold text-dark mb-1">Technology / Program</label>
                    <select id="filter-technology" class="filter-select-input">
                        <option value="0">All Programs</option>
                        <?php foreach($technologies as $tech): ?>
                            <option value="<?php echo (int)$tech['id']; ?>">
                                <?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Class -->
                <div class="col-12 col-md-6 col-lg-2">
                    <label class="form-label small fw-bold text-dark mb-1">Class</label>
                    <select id="filter-class" class="filter-select-input">
                        <option value="">All Classes</option>
                        <?php foreach($classes as $c): ?>
                            <option value="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>">
                                Class <?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Section -->
                <div class="col-12 col-md-6 col-lg-1">
                    <label class="form-label small fw-bold text-dark mb-1">Section</label>
                    <select id="filter-section" class="filter-select-input">
                        <option value="">All</option>
                        <?php foreach($sections as $sec): ?>
                            <option value="<?php echo htmlspecialchars($sec, ENT_QUOTES, 'UTF-8'); ?>">
                                Section <?php echo htmlspecialchars($sec, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Category / Exam Type -->
                <div class="col-12 col-md-6 col-lg-2">
                    <label class="form-label small fw-bold text-dark mb-1">Category</label>
                    <select id="filter-exam-type" class="filter-select-input">
                        <option value="">All Categories</option>
                        <?php foreach($exam_types as $type): ?>
                            <option value="<?php echo htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Date Range -->
                <div class="col-12 col-md-12 col-lg-3">
                    <label class="form-label small fw-bold text-dark mb-1">Date Range</label>
                    <div class="d-flex flex-column flex-sm-row align-items-center gap-2">
                        <div class="filter-date-input-wrap w-100">
                            <i class="fas fa-calendar-alt filter-date-icon"></i>
                            <input type="date" id="filter-date-start" class="filter-date-input"
                                   value="<?php echo htmlspecialchars($def_start, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <span class="text-muted small fw-semibold d-none d-sm-inline">&rarr;</span>
                        <div class="text-center small text-muted d-sm-none">to</div>
                        <div class="filter-date-input-wrap w-100">
                            <i class="fas fa-calendar-check filter-date-icon"></i>
                            <input type="date" id="filter-date-end" class="filter-date-input"
                                   value="<?php echo htmlspecialchars($def_end, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="col-12 col-lg-auto ms-lg-auto d-flex align-items-center gap-2 mt-3 mt-lg-0 justify-content-end">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3 py-2" id="btnResetPerfFilters" title="Reset All Filters">
                        <i class="fas fa-rotate-left me-1"></i>Reset
                    </button>
                    <button type="button" class="btn btn-primary rounded-pill px-4 py-2 shadow-sm d-inline-flex align-items-center gap-2" id="btnApplyPerfFilters">
                        <i class="fas fa-filter"></i>
                        <span>Apply</span>
                    </button>
                </div>

            </div>

            <!-- Hidden Student Dropdown for backward compatibility -->
            <select id="filter-student" class="d-none">
                <option value="0">All Students</option>
                <?php foreach($all_students as $st): ?>
                    <option value="<?php echo (int)$st['id']; ?>">
                        <?php echo htmlspecialchars($st['name'], ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
</div>
