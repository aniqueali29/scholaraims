<?php
/**
 * Academic Performance - 5-Column Stats KPI Grid Partial
 */
?>
<div class="row g-3 mb-4" id="perf-stats-container">
    <div class="col-xl col-lg-4 col-md-6">
        <div class="stat-card active-card">
            <div class="stat-icon bg-primary bg-opacity-10 text-primary">
                <i class="fas fa-star"></i>
            </div>
            <div class="stat-label">Weighted Index</div>
            <div class="stat-value" id="stat-avg">--%</div>
        </div>
    </div>
    <div class="col-xl col-lg-4 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-info bg-opacity-10 text-info">
                <i class="fas fa-graduation-cap"></i>
            </div>
            <div class="stat-label text-truncate">Exam Average</div>
            <div class="stat-value" id="stat-exam-avg">--%</div>
        </div>
    </div>
    <div class="col-xl col-lg-4 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-success bg-opacity-10 text-success">
                <i class="fas fa-bolt"></i>
            </div>
            <div class="stat-label text-truncate">Quiz Average</div>
            <div class="stat-value" id="stat-quiz-avg">--%</div>
        </div>
    </div>
    <div class="col-xl col-lg-6 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-purple bg-opacity-10 text-purple stat-purple-icon">
                <i class="fas fa-list-ul"></i>
            </div>
            <div class="stat-label text-truncate">HW Average</div>
            <div class="stat-value" id="stat-hw-avg">--%</div>
        </div>
    </div>
    <div class="col-xl col-lg-6 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-warning bg-opacity-10 text-warning">
                <i class="fas fa-trophy"></i>
            </div>
            <div class="stat-label text-truncate">Top Performer</div>
            <div class="stat-value stat-value-sm text-truncate" id="stat-top">--</div>
        </div>
    </div>
</div>
