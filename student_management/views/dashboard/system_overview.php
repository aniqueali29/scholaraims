<?php
/**
 * Executive Dashboard - System Quick Overview Partial (Phase 1)
 */
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-layer-group text-primary me-2"></i>
            System Overview
        </div>
    </div>
    <div class="list-group list-group-flush" style="font-size:0.875rem">
        <a href="javascript:void(0)" data-dashboard-module="technology_dept.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 px-0">
            <div class="d-flex align-items-center gap-2">
                <i class="fas fa-graduation-cap text-primary" style="width:20px;text-align:center"></i>
                <span style="font-weight:500;color:var(--text-main,#1e293b)">Academics &amp; Classes</span>
            </div>
            <span class="badge bg-light text-dark fw-bold"><?= (int)($sys_overview['classes_count'] ?? 0) ?> Classes</span>
        </a>
        <a href="javascript:void(0)" data-dashboard-module="homework.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 px-0">
            <div class="d-flex align-items-center gap-2">
                <i class="fas fa-book-reader text-warning" style="width:20px;text-align:center"></i>
                <span style="font-weight:500;color:var(--text-main,#1e293b)">Pending Assignments</span>
            </div>
            <span class="badge bg-light text-dark fw-bold"><?= (int)($sys_overview['pending_hw'] ?? 0) ?></span>
        </a>
        <a href="javascript:void(0)" data-dashboard-module="staff_management.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 px-0">
            <div class="d-flex align-items-center gap-2">
                <i class="fas fa-user-tie text-info" style="width:20px;text-align:center"></i>
                <span style="font-weight:500;color:var(--text-main,#1e293b)">Active Teachers</span>
            </div>
            <span class="badge bg-light text-dark fw-bold"><?= (int)($sys_overview['active_teachers'] ?? 0) ?></span>
        </a>
    </div>
</div>
