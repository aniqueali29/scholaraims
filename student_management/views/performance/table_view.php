<?php
/**
 * Academic Performance - Student Reports Table Partial
 */
?>
<div class="filter-sidebar p-0 overflow-hidden">
    <div class="p-3 border-bottom d-flex align-items-center justify-content-between">
        <h6 class="fw-bold mb-0">Student Reports</h6>
        <div class="position-relative d-flex align-items-center" style="min-width: 180px; max-width: 240px;">
            <i class="fas fa-search position-absolute text-muted" style="left: 12px; top: 50%; transform: translateY(-50%); font-size: 0.8rem; z-index: 5; pointer-events: none;"></i>
            <input type="text" id="tableSearch" class="form-control form-control-sm bg-light border-0 shadow-none search-input-clearable" placeholder="Search students..." style="padding-left: 32px; padding-right: 32px; height: 34px; border-radius: 50px; font-size: 0.82rem; width: 100%;">
            <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search">
                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>
        </div>
    </div>
    <div class="table-responsive perf-table-wrap">
        <table class="table table-hover align-middle mb-0" id="perfTable">
            <thead class="bg-light sticky-top text-secondary small fw-bold">
                <tr>
                    <th class="ps-4">Student</th>
                    <th>Class</th>
                    <th class="text-center">Exam %</th>
                    <th class="text-center">Quiz %</th>
                    <th class="text-center">HW %</th>
                    <th class="text-center">Weighted Index</th>
                    <th class="text-end pe-4">Action</th>
                </tr>
            </thead>
            <tbody id="perf-body">
                <!-- Dynamically loaded via performance.js -->
                <tr><td colspan="7" class="text-center py-5 text-muted">Initialize loading...</td></tr>
            </tbody>
        </table>
    </div>
    <div id="perf-pagination"></div>
</div>
