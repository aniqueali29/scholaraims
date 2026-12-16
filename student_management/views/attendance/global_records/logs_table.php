<?php
/**
 * View Partial: Global Gate Logs 2-Column Responsive Layout
 * (Embedded Sidebar on Desktop, Slide-Out Offcanvas Drawer on Mobile/Tablet)
 */
?>
<div class="row g-4">
    <!-- Responsive Filters Sidebar (Offcanvas on Mobile/Tablet, Inline on Desktop) -->
    <div class="col-xl-3 col-lg-4">
        <div class="offcanvas-lg offcanvas-start h-100 filter-sidebar-offcanvas" tabindex="-1" id="globalFilterSidebar" aria-labelledby="globalFilterSidebarLabel">
            <div class="glass-panel h-100 p-4 w-100">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="fw-bold mb-0" id="globalFilterSidebarLabel">
                        <i class="fas fa-filter me-2 text-primary"></i>Filters
                    </h5>
                    <!-- Close button for Mobile Offcanvas -->
                    <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#globalFilterSidebar" aria-label="Close"></button>
                </div>
                
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark">Date Range</label>
                    <div class="filter-date-input-wrap mb-2">
                        <i class="fas fa-calendar-alt filter-date-icon"></i>
                        <input type="date" id="g-filter-start" class="filter-date-input" value="<?php echo date('Y-m-d', strtotime('-30 days')); ?>" data-global-attendance-filter-default="<?php echo date('Y-m-d', strtotime('-30 days')); ?>">
                    </div>
                    <div class="text-center my-1.5 small text-muted fw-semibold" style="font-size: 0.78rem;">to</div>
                    <div class="filter-date-input-wrap">
                        <i class="fas fa-calendar-check filter-date-icon"></i>
                        <input type="date" id="g-filter-end" class="filter-date-input" value="<?php echo date('Y-m-d'); ?>" data-global-attendance-filter-default="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark">Technology / Program</label>
                    <select id="g-filter-tech" class="filter-select-input" data-global-attendance-filter-default="0">
                        <?php if (!$attendanceService->hasRestrictedTechnologyScope() || count($technologies) > 1): ?><option value="0"><?= $attendanceService->hasRestrictedTechnologyScope() ? 'All Assigned Technologies' : 'All Technologies' ?></option><?php endif; ?>
                        <?php foreach($technologies as $tech): ?>
                            <option value="<?php echo $tech['id']; ?>"><?php echo htmlspecialchars($tech['tech_name'] ?? $tech['name'] ?? ''); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark">Class</label>
                    <select id="g-filter-class" class="filter-select-input" data-global-attendance-filter-default="">
                        <option value="">All Classes</option>
                        <?php foreach($classes as $cls): ?>
                            <option value="<?php echo htmlspecialchars($cls); ?>">Class <?php echo htmlspecialchars($cls); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark">Section</label>
                    <select id="g-filter-section" class="filter-select-input" data-global-attendance-filter-default="">
                        <option value="">All Sections</option>
                        <?php foreach($sections as $sec): ?>
                            <option value="<?php echo htmlspecialchars($sec); ?>">Section <?php echo htmlspecialchars($sec); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark">Student</label>
                    <select id="g-filter-student" class="filter-select-input select2-student-filter" data-global-attendance-filter-default="">
                        <option value="">All Students</option>
                        <?php foreach(($all_students ?? []) as $st): ?>
                            <option value="<?php echo $st['id']; ?>" <?php echo ((isset($_GET['q_student_id']) && $_GET['q_student_id'] == $st['id']) ? 'selected' : ''); ?>>
                                <?php echo htmlspecialchars($st['name']); ?> (<?php echo htmlspecialchars($st['roll_no'] ?? ''); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-bold text-dark">Registers containing this mark (table only)</label>
                    <select id="g-filter-status" class="filter-select-input" data-global-attendance-filter-default="">
                        <option value="">All registers</option>
                        <option value="present">Present</option>
                        <option value="absent">Absent</option>
                        <option value="late">Late</option>
                        <option value="leave">Leave</option>
                    </select>
                </div>

                <button class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm" data-global-records-action="refresh">
                    Apply Filters
                </button>
                <button type="button" class="btn btn-outline-secondary w-100 rounded-pill mt-2" data-global-records-action="reset-filters">
                    <i class="fas fa-rotate-left me-2"></i>Reset filters
                </button>
            </div>
        </div>
    </div>

    <!-- Main Table -->
    <div class="col-xl-9 col-lg-8">
        <div class="glass-panel p-0 overflow-hidden">
            <div class="p-3 p-md-4 border-bottom d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <h5 class="fw-bold mb-0 text-dark text-nowrap">Daily Attendance Log</h5>
                <div class="position-relative d-flex align-items-center w-100 w-md-auto" style="min-width: 220px; max-width: 300px;">
                    <i class="fas fa-search position-absolute text-muted" style="left: 14px; top: 50%; transform: translateY(-50%); font-size: 0.85rem; z-index: 5; pointer-events: none;"></i>
                    <input type="text" id="g-table-search" class="form-control bg-white shadow-none search-input-clearable" data-global-records-input="filter" placeholder="Search sessions..." style="padding-left: 36px; padding-right: 34px; height: 38px; border-radius: 50px; font-size: 0.82rem; border: 1px solid #d1d5db; width: 100%;">
                    <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
                </div>
            </div>
            <div class="table-responsive attendance-history-table-wrap">
                <table class="table table-hover align-middle mb-0" id="globalAttendanceTable">
                    <thead class="bg-light sticky-top">
                        <tr>
                            <th class="ps-3 ps-md-4" data-global-records-action="sort" data-column="0" style="min-width: 120px; cursor: pointer;">Date &amp; Time <i class="fas fa-sort sort-icon ms-1"></i></th>
                            <th data-global-records-action="sort" data-column="1" style="cursor: pointer;">Class/Section <i class="fas fa-sort sort-icon ms-1"></i></th>
                            <th class="d-none d-lg-table-cell" data-global-records-action="sort" data-column="2" style="cursor: pointer;">Attendance Mix <i class="fas fa-sort sort-icon ms-1"></i></th>
                            <th class="text-center" data-global-records-action="sort" data-column="3" style="cursor: pointer;">Attendance Rate <i class="fas fa-sort sort-icon ms-1"></i></th>
                            <th class="text-end pe-3 pe-md-4">Action</th>
                        </tr>
                    </thead>
                    <tbody id="global-history-body">
                        <!-- Dynamically populated via JS -->
                        <tr>
                            <td colspan="5" class="text-center py-5">
                                <div class="spinner-border text-primary" role="status"></div>
                                <p class="mt-2 text-muted small">Fetching records...</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Slice Pagination Controls -->
            <div class="px-3 px-md-4 py-3 border-top bg-light d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2" id="gPaginationControls">
                <div class="text-muted small">
                    Showing <b id="gPageShowingStart">0</b> to <b id="gPageShowingEnd">0</b> of <b id="gPageTotalRecords">0</b> entries
                </div>
                <div class="d-flex align-items-center gap-3">
                    <select id="gPageSizeSelect" class="form-select form-select-sm rounded-pill border bg-white shadow-none page-size-select">
                        <option value="25">25 per page</option>
                        <option value="50" selected>50 per page</option>
                        <option value="100">100 per page</option>
                    </select>
                    <nav>
                        <ul class="pagination pagination-sm mb-0 gap-1" id="gPaginationNav">
                            <!-- Rendered by global_attendance_records.js -->
                        </ul>
                    </nav>
                </div>
            </div>
        </div>
    </div>
</div>
