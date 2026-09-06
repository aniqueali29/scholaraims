<?php
/**
 * Academic Performance - Enterprise Student Roster Partial
 */
?>
<div class="perf-table-container">
    <div class="perf-table-header">
        <h3 class="perf-section-title mb-0">
            <i class="fas fa-users text-primary"></i>
            Student Roster
        </h3>
        <div class="position-relative">
            <input type="text" id="rosterSearch" class="perf-search-input" placeholder="Search by name or roll no...">
        </div>
    </div>
    
    <div class="table-responsive">
        <table class="perf-table" id="performanceTable">
            <thead>
                <tr>
                    <th>Student Details</th>
                    <th>Class (Sec)</th>
                    <th>Average</th>
                    <th>Coverage</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="performanceTableBody">
                <!-- Data will be loaded via AJAX -->
                <tr>
                    <td colspan="6" class="text-center py-5">
                        <div class="spinner-border text-primary mb-3" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="text-muted fw-bold mb-0">Analyzing Performance Data...</p>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="perf-table-footer d-none" id="performancePager">
        <div class="perf-page-summary" id="performancePageSummary">Showing 0 of 0 students</div>
        <div class="perf-page-actions" aria-label="Student roster pagination">
            <button type="button" class="perf-page-btn" id="performancePrevPage" aria-label="Previous page">
                <i class="fas fa-chevron-left"></i>
            </button>
            <div class="perf-page-numbers" id="performancePageNumbers"></div>
            <button type="button" class="perf-page-btn" id="performanceNextPage" aria-label="Next page">
                <i class="fas fa-chevron-right"></i>
            </button>
        </div>
    </div>
</div>
