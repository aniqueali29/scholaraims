<?php
/**
 * View Partial: Kiosk Live KPI Stats Chips
 */
?>
<div class="row g-2 mb-4" id="statsRow">
    <div class="col-6 col-md-3">
        <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
            <div class="d-flex align-items-center gap-2 overflow-hidden">
                <div class="rounded-3 bg-primary bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                    <i class="fas fa-users text-primary small"></i>
                </div>
                <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">Total</span>
            </div>
            <span class="fs-5 fw-bolder text-dark ms-2" id="stat-total">--</span>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
            <div class="d-flex align-items-center gap-2 overflow-hidden">
                <div class="rounded-3 bg-success bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                    <i class="fas fa-user-check text-success small"></i>
                </div>
                <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">Present</span>
            </div>
            <span class="fs-5 fw-bolder text-dark ms-2" id="stat-present">--</span>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
            <div class="d-flex align-items-center gap-2 overflow-hidden">
                <div class="rounded-3 bg-info bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                    <i class="fas fa-door-open text-info small"></i>
                </div>
                <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">In-Prem</span>
            </div>
            <span class="fs-5 fw-bolder text-dark ms-2" id="stat-inprem">--</span>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
            <div class="d-flex align-items-center gap-2 overflow-hidden">
                <div class="rounded-3 bg-danger bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                    <i class="fas fa-user-slash text-danger small"></i>
                </div>
                <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">Absent</span>
            </div>
            <span class="fs-5 fw-bolder text-dark ms-2" id="stat-absent">--</span>
        </div>
    </div>

    <!-- SMS Queue Card (Dynamic) -->
    <div class="col-12" id="smsQueueCol" style="display:none;">
        <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-2">
                <div class="rounded-3 bg-warning bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                    <i class="fas fa-paper-plane text-warning small"></i>
                </div>
                <span class="small fw-bold text-secondary" style="font-size: 0.75rem;">
                    Pending SMS: <span id="stat-pending-sms" class="text-dark fs-6 fw-bold ms-1">0</span>
                    <span id="autoSendBadge" class="ms-2 badge rounded-pill bg-success bg-opacity-10 text-success p-1 px-2 border border-success" style="display:none; font-size:0.6rem;">
                        <i class="fas fa-robot me-1"></i> Auto
                    </span>
                </span>
            </div>
            <button type="button" class="btn btn-sm btn-warning rounded-pill py-1 px-3 fw-bold text-white shadow-sm" data-global-attendance-action="process-sms-queue" id="btnProcessSms">
                <i class="fas fa-play small me-1"></i> Send Queue
            </button>
        </div>
    </div>
</div>
