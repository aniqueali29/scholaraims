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
