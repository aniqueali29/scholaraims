<?php
/**
 * Academic Performance - Enterprise Charts & Category Breakdown Partial
 */
?>
<div class="perf-chart-row">
    <!-- Performance Trend -->
    <div class="perf-glass-card p-3 p-md-4">
        <h3 class="perf-section-title">
            <i class="fas fa-chart-area text-primary"></i>
            Performance Trend
        </h3>
        <div class="perf-chart-container">
            <canvas id="performanceTrendChart"></canvas>
            <div id="trendChartEmptyState" class="d-none position-absolute top-50 start-50 translate-middle text-center w-100">
                <i class="fas fa-chart-line text-muted mb-2 fs-1"></i>
                <p class="text-muted fw-bold mb-0">No trend data available</p>
                <small class="text-muted">Enter assessment marks to generate trends.</small>
            </div>
        </div>
    </div>

    <!-- Category Breakdown -->
    <div class="perf-glass-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 mb-md-4">
            <h3 class="perf-section-title mb-0">
                <i class="fas fa-layer-group text-primary"></i>
                Category Breakdown
            </h3>
        </div>
        
        <div class="perf-breakdown-list" id="categoryBreakdownContainer">
            <!-- Dynamic Content Injected Here by JS -->
            <div class="text-center py-5" id="categoryEmptyState">
                <i class="fas fa-box-open text-muted mb-2 fs-1"></i>
                <p class="text-muted fw-bold mb-0">No categories graded</p>
                <small class="text-muted">Assessments will appear here once graded.</small>
            </div>
        </div>
    </div>
</div>

<!-- Grade Distribution Widget (Chunk B) -->
<div class="perf-glass-card p-3 p-md-4 mb-4" id="gradeDistributionWidget">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <h3 class="perf-section-title mb-0">
                <i class="fas fa-chart-bar text-primary"></i>
                Grade Distribution
            </h3>
            <span class="text-muted small d-none d-sm-inline" id="gradeDistSubtitle">&bull; Academic Achievement Bands</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-light text-secondary border fw-normal small py-1 px-2" id="gradeDistAssessedBadge">
                Assessed: <strong class="text-dark" id="gradeDistAssessedCount">0</strong> / <span id="gradeDistTotalCount">0</span>
            </span>
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-0 small d-none" id="btnClearGradeFilter">
                <i class="fas fa-times me-1"></i>Reset Filter
            </button>
        </div>
    </div>

    <!-- Segmented Distribution Bar -->
    <div class="perf-grade-bar-wrapper mb-3">
        <div class="perf-grade-segmented-bar" id="gradeSegmentedBar">
            <!-- Dynamic segments injected via JS -->
        </div>
        <div class="perf-grade-empty text-center py-3 text-muted small d-none" id="gradeDistEmptyState">
            <i class="fas fa-chart-pie text-muted me-1"></i> No graded student data available for the current filter selection.
        </div>
    </div>

    <!-- Interactive Grade Cards Grid -->
    <div class="perf-grade-grid" id="gradePillGrid">
        <!-- Dynamic grade cards injected via JS: A+, A, B, C, D, F -->
    </div>
</div>
