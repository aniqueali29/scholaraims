<?php
/**
 * View Partial: Attendance Records Session Details Modal (Compact Enterprise Inspector)
 */
?>
<div class="modal fade" id="recordDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-session-inspector">
        <div class="modal-content border-0 shadow-lg modal-inspector-content overflow-hidden">
            <!-- 1. Compact Modal Header -->
            <div class="modal-header border-bottom py-2.5 px-3 px-md-4 bg-white flex-shrink-0">
                <div>
                    <div class="d-flex align-items-center gap-2">
                        <h5 class="modal-title fw-bold text-dark mb-0 fs-5" id="detail-title">Session Details</h5>
                        <span class="session-status-badge status-incomplete" id="detail-completion-badge">Incomplete</span>
                    </div>
                    <p class="text-muted small mb-0 mt-0.5" id="detail-subtitle" style="font-size: 0.8rem;">--</p>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- 2. Fixed Controls Area (KPI Strip + Filter Bar) -->
            <div class="modal-inspector-controls flex-shrink-0">
                <!-- Unified KPI Summary Bar -->
                <div class="session-kpi-bar">
                    <button type="button" class="kpi-segment active js-modal-kpi-filter" data-filter-status="" title="Show all eligible enrolled students">
                        <span class="kpi-label">TOTAL</span>
                        <span class="kpi-val text-dark" id="detail-total">0</span>
                    </button>
                    <div class="kpi-divider"></div>
                    <button type="button" class="kpi-segment js-modal-kpi-filter" data-filter-status="present" title="Filter Present students">
                        <span class="kpi-label">PRESENT</span>
                        <span class="kpi-val text-success" id="detail-present">0</span>
                    </button>
                    <div class="kpi-divider"></div>
                    <button type="button" class="kpi-segment js-modal-kpi-filter" data-filter-status="late" title="Filter Late students">
                        <span class="kpi-label">LATE</span>
                        <span class="kpi-val text-warning" id="detail-late">0</span>
                    </button>
                    <div class="kpi-divider"></div>
                    <button type="button" class="kpi-segment js-modal-kpi-filter" data-filter-status="absent" title="Filter Absent students">
                        <span class="kpi-label">ABSENT</span>
                        <span class="kpi-val text-danger" id="detail-absent">0</span>
                    </button>
                    <div class="kpi-divider"></div>
                    <button type="button" class="kpi-segment js-modal-kpi-filter" data-filter-status="excused">
                        <span class="kpi-label">Excused</span>
                        <span class="kpi-val" data-other-count>0</span>
                    </button>
                    <button type="button" class="kpi-segment js-modal-kpi-filter" data-filter-status="unmarked" title="Filter Unmarked eligible students">
                        <span class="kpi-label">UNMARKED</span>
                        <span class="kpi-val text-amber" id="detail-unmarked">0</span>
                    </button>
                    <div class="kpi-divider"></div>
                    <div class="kpi-segment kpi-segment-static" title="Turnout Rate = (Present + Late) / Eligible × 100">
                        <span class="kpi-label">TURNOUT RATE</span>
                        <span class="kpi-val text-primary fw-bold" id="detail-rate">0%</span>
                    </div>
                </div>
                
                <!-- 2. Refined Filter Toolbar Strip -->
                <div class="session-filter-strip">
                    <div class="session-filter-search">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" id="modal-search" class="session-filter-input js-filter-modal-table search-input-clearable" placeholder="Search student name or roll no...">
                    </div>
                    <div class="session-filter-selects">
                        <select id="modal-filter-status" class="form-select session-filter-select js-filter-modal-table">
                            <option value="">All Status</option>
                            <option value="present">Present</option>
                            <option value="late">Late</option>
                            <option value="absent">Absent</option>
                            <option value="unmarked">Unmarked</option>
                            <option value="excused">Excused</option>
                        </select>
                        <select id="modal-filter-technology" class="form-select session-filter-select js-filter-modal-table">
                            <?php if (!$attendanceService->hasRestrictedTechnologyScope() || count($technologies) > 1): ?><option value="0"><?= $attendanceService->hasRestrictedTechnologyScope() ? 'All Assigned Technologies' : 'All Technologies' ?></option><?php endif; ?>
                            <?php foreach($technologies as $tech): ?>
                                <option value="<?php echo $tech['id']; ?>">
                                    <?php echo htmlspecialchars($tech['tech_name'] ?? $tech['name'] ?? ''); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <select id="modal-filter-subject" class="form-select session-filter-select js-filter-modal-table">
                            <option value="">All Subjects</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- 3. Scrollable Table Area (Independent Scroll Container) -->
            <div class="modal-inspector-table-wrap">
                <table class="table table-hover align-middle mb-0 inspector-table" id="detail-table">
                    <thead class="sticky-top bg-light">
                        <tr class="text-uppercase text-muted">
                            <th class="ps-3 ps-md-4" style="width: 32%;">Student Name</th>
                            <th style="width: 14%;">Roll No</th>
                            <th style="width: 26%;">Subject / Program</th>
                            <th style="width: 14%;">Check-in</th>
                            <th class="text-end pe-3 pe-md-4" style="width: 14%;">Status</th>
                        </tr>
                    </thead>
                    <tbody id="detail-body">
                        <!-- Populated dynamically via JS -->
                    </tbody>
                </table>
            </div>

            <!-- 4. Fixed Footer -->
            <div class="modal-footer border-top bg-white py-2 px-3 px-md-4 d-flex justify-content-between align-items-center flex-shrink-0">
                <div class="text-muted small fw-medium" style="font-size: 0.8rem;">
                    Showing <b id="detail-showing-count" class="text-dark">0</b> of <b id="detail-total-count" class="text-dark">0</b> students
                    <span id="detail-filter-label" class="badge bg-light text-secondary border ms-1.5 px-2 py-0.5" style="display:none; font-size: 0.72rem;"></span>
                </div>
                <div class="small text-warning-emphasis" role="status" data-roster-note></div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <select class="form-select form-select-sm w-auto" aria-label="Print and export scope" data-report-scope>
                        <option value="all">Full register</option>
                        <option value="shown">Filtered rows</option>
                    </select>
                    <button type="button" class="btn btn-outline-primary btn-inspector-action shadow-none js-print-modal-session" title="Print session register">
                        <i class="fas fa-print"></i>
                        <span>Print Sheet</span>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-inspector-action shadow-none js-export-modal-session-csv" title="Export session roster CSV">
                        <i class="fas fa-file-csv"></i>
                        <span>Export CSV</span>
                    </button>
                    <button type="button" class="btn btn-secondary btn-inspector-action px-3.5 shadow-none" data-bs-dismiss="modal">
                        <span>Close</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
