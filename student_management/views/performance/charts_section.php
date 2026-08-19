<?php
/**
 * Academic Performance - Charts Section Partial (Strength Radar & Performance Trend)
 */
?>
<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="glass-panel p-4 h-100 d-flex flex-column">
            <h6 class="fw-bold mb-3"><i class="fas fa-bullseye me-2 text-danger"></i>Strength Radar</h6>
            <div class="flex-grow-1 position-relative" style="min-height: 260px; height: 260px;">
                <canvas id="radarChart"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="glass-panel p-4 h-100 d-flex flex-column">
            <h6 class="fw-bold mb-3"><i class="fas fa-chart-area me-2 text-primary"></i>Performance Trend</h6>
            <div class="flex-grow-1 position-relative" style="min-height: 260px; height: 260px;">
                <canvas id="trendChart"></canvas>
            </div>
        </div>
    </div>
</div>
