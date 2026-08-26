<?php
/**
 * View Partial: Kiosk Live KPI Stats Chips
 */
?>
<!-- KPI Stats Dashboard Cards (Identical to Performance Analysis) -->
<div class="perf-kpi-row" id="statsRow">

    <!-- KPI 1: Total Enrolled -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Total Enrolled</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-primary-light); color: var(--perf-primary);">
                <i class="fas fa-users"></i>
            </div>
        </div>
        <div class="perf-kpi-value" id="stat-total"><?php echo isset($initial_stats['total']) ? (int)$initial_stats['total'] : '--'; ?></div>
        <div class="perf-kpi-context" id="stat-total-sub">
            <i class="fas fa-user-graduate text-muted"></i> Active students
        </div>
    </div>

    <!-- KPI 2: Present Today -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Present Today</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-success-light); color: var(--perf-success);">
                <i class="fas fa-user-check"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-success" id="stat-present"><?php echo isset($initial_stats['present']) ? (int)$initial_stats['present'] : '--'; ?></div>
        <div class="perf-kpi-context text-success" id="stat-present-sub">
            <i class="fas fa-check-circle"></i> Scanned at gate
        </div>
    </div>

    <!-- KPI 3: In Premises -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">In Premises</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-info-light); color: var(--perf-info);">
                <i class="fas fa-door-open"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-info" id="stat-inprem"><?php echo isset($initial_stats['in_prem']) ? (int)$initial_stats['in_prem'] : '--'; ?></div>
        <div class="perf-kpi-context text-info" id="stat-inprem-sub">
            <i class="fas fa-building-user"></i> Inside campus now
        </div>
    </div>

    <!-- KPI 4: Absent Today -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Absent Today</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-danger-light); color: var(--perf-danger);">
                <i class="fas fa-user-slash"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-danger" id="stat-absent"><?php echo isset($initial_stats['absent']) ? (int)$initial_stats['absent'] : '--'; ?></div>
        <div class="perf-kpi-context text-danger" id="stat-absent-sub">
            <i class="fas fa-circle-xmark"></i> Unrecorded / absent
        </div>
    </div>

</div>

<!-- SMS Queue Card (Dynamic) -->
<div class="mb-4" id="smsQueueCol" style="<?php echo (!empty($initial_stats['pending_sms']) && $initial_stats['pending_sms'] > 0) ? '' : 'display:none;'; ?>">
    <div class="glass-panel py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center gap-2">
            <div class="rounded-3 bg-warning bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:32px; height:32px;">
                <i class="fas fa-paper-plane text-warning small"></i>
            </div>
            <span class="small fw-bold text-secondary" style="font-size: 0.82rem;">
                Pending SMS: <span id="stat-pending-sms" class="text-dark fs-6 fw-bold ms-1"><?php echo (int)($initial_stats['pending_sms'] ?? 0); ?></span>
                <span id="autoSendBadge" class="ms-2 badge rounded-pill bg-success bg-opacity-10 text-success p-1 px-2 border border-success" style="<?php echo !empty($settings['auto_send_sms']) ? '' : 'display:none;'; ?>; font-size:0.65rem;">
                    <i class="fas fa-robot me-1"></i> Auto
                </span>
            </span>
        </div>
        <button type="button" class="btn btn-sm btn-warning rounded-pill py-1 px-3 fw-bold text-white shadow-sm" data-global-attendance-action="process-sms-queue" id="btnProcessSms">
            <i class="fas fa-play small me-1"></i> Send Queue
        </button>
    </div>
</div>
