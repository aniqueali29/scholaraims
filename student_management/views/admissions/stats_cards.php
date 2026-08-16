<?php
/**
 * ScholarAIMS - Admissions Analytics KPI Cards Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Analytics Cards -->
<div class="row g-4 mb-4">
    <div class="col-md-3">
        <div class="filter-bar p-4 mb-0 d-block text-center admissions-stat-card">
            <span class="filter-label admissions-stat-label">Total Applications</span>
            <h2 class="mb-0 fw-800 admissions-stat-total"><?php echo (int)$total_overall; ?></h2>
        </div>
    </div>
    <div class="col-md-3">
        <div class="filter-bar p-4 mb-0 d-block text-center admissions-stat-card">
            <span class="filter-label admissions-stat-label">Pending Review</span>
            <h2 class="mb-0 fw-800 admissions-stat-pending"><?php echo (int)$pending_count; ?></h2>
        </div>
    </div>
    <div class="col-md-3">
        <div class="filter-bar p-4 mb-0 d-block text-center admissions-stat-card">
            <span class="filter-label admissions-stat-label">Approved/Enrolled</span>
            <h2 class="mb-0 fw-800 admissions-stat-approved"><?php echo (int)$approved_count; ?></h2>
        </div>
    </div>
    <div class="col-md-3">
        <div class="filter-bar p-4 mb-0 d-block text-center admissions-stat-card">
            <span class="filter-label admissions-stat-label">Avg. Eval Score</span>
            <h2 class="mb-0 fw-800 admissions-stat-score"><?php echo number_format($avg_score, 1); ?>%</h2>
        </div>
    </div>
</div>
