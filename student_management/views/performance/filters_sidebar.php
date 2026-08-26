<?php
/**
 * Academic Performance - Responsive Enterprise Filter Toolbar Partial
 */
?>
<!-- Mobile Filter Toggle Button -->
<div class="d-flex justify-content-between align-items-center mb-3 perf-mobile-filter-btn">
    <h5 class="fw-bold mb-0 text-dark">Filters</h5>
    <button class="btn btn-primary" type="button" data-bs-toggle="offcanvas" data-bs-target="#performanceFiltersOffcanvas" aria-controls="performanceFiltersOffcanvas">
        <i class="fas fa-sliders me-2"></i> Show Filters
    </button>
</div>

<!-- Responsive Filter Container (Toolbar on Desktop, Drawer on Mobile) -->
<div class="offcanvas-md offcanvas-end" tabindex="-1" id="performanceFiltersOffcanvas" aria-labelledby="performanceFiltersOffcanvasLabel">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title fw-bold" id="performanceFiltersOffcanvasLabel"><i class="fas fa-sliders text-primary me-2"></i>Filters &amp; Scope</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#performanceFiltersOffcanvas" aria-label="Close"></button>
    </div>
    
    <div class="offcanvas-body p-3 p-md-0">
        <div class="perf-filter-toolbar w-100 perf-header-sticky">
            <form id="performanceFilterForm" class="w-100 d-flex flex-column flex-md-row flex-wrap align-items-md-center gap-3" data-ajax-self="true" onsubmit="return false;">
                
                <div class="perf-filter-group">
                    <span class="perf-filter-label">Session</span>
                    <select id="filter-session" class="perf-filter-select w-100">
                        <option value="-1">All Sessions</option>
                        <?php foreach($sessions_list as $s): ?>
                            <option value="<?php echo (int)$s['id']; ?>" <?php echo !empty($s['is_active']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($s['session_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="perf-filter-group">
                    <span class="perf-filter-label">Program</span>
                    <select id="filter-technology" class="perf-filter-select w-100">
                        <option value="0">All Programs</option>
                        <?php foreach($technologies as $tech): ?>
                            <option value="<?php echo (int)$tech['id']; ?>">
                                <?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="perf-filter-group">
                    <span class="perf-filter-label">Class</span>
                    <select id="filter-class" class="perf-filter-select w-100">
                        <option value="">All Classes</option>
                        <?php foreach($classes as $c): ?>
                            <option value="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="perf-filter-group">
                    <span class="perf-filter-label">Sec</span>
                    <select id="filter-section" class="perf-filter-select w-100">
                        <option value="">All</option>
                        <?php foreach($sections as $sec): ?>
                            <option value="<?php echo htmlspecialchars($sec, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($sec, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="perf-filter-group">
                    <span class="perf-filter-label">Category</span>
                    <select id="filter-exam-type" class="perf-filter-select w-100">
                        <option value="">All Categories</option>
                        <?php foreach($exam_types as $type): ?>
                            <option value="<?php echo htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Date Range -->
                <div class="perf-filter-group ms-md-auto d-flex flex-column flex-md-row align-items-start align-items-md-center">
                    <span class="perf-filter-label d-none d-lg-inline">Date</span>
                    <div class="d-flex align-items-center gap-2 w-100">
                        <input type="date" id="filter-date-start" class="perf-filter-select flex-grow-1"
                               value="<?php echo htmlspecialchars(!empty($institution['active_session_start']) ? $institution['active_session_start'] : date('Y-m-01'), ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="text-muted fw-bold">&rarr;</span>
                        <input type="date" id="filter-date-end" class="perf-filter-select flex-grow-1"
                               value="<?php echo htmlspecialchars(!empty($institution['active_session_end']) ? $institution['active_session_end'] : date('Y-12-31'), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>

                <!-- Actions -->
                <div class="perf-filter-group d-flex justify-content-end mt-3 mt-md-0">
                    <button type="button" class="perf-export-btn" id="btnResetPerfFilters" title="Reset All Filters">
                        <i class="fas fa-rotate-left"></i>
                    </button>
                    <button type="button" class="perf-export-btn" id="btnApplyPerfFilters" style="background: var(--perf-primary); color: white; border: none;">
                        <i class="fas fa-filter"></i> Apply
                    </button>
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
</div>
