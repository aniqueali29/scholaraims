<?php
/**
 * Stats KPI partial for Exam & Sessional Marks module
 */
?>
<div class="row g-3 mb-4" id="examKpiRow">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-3 kpi-card h-100">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="kpi-icon-wrapper bg-primary-subtle text-primary rounded-3 p-3">
                    <i class="ti ti-users fs-5"></i>
                </div>
                <div>
                    <div class="text-muted small fw-medium">Total Students</div>
                    <h4 class="fw-bold mb-0" id="kpiTotalStudents">0</h4>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-3 kpi-card h-100">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="kpi-icon-wrapper bg-success-subtle text-success rounded-3 p-3">
                    <i class="ti ti-circle-check fs-5"></i>
                </div>
                <div>
                    <div class="text-muted small fw-medium">Passed (incl. Grace)</div>
                    <div class="d-flex align-items-baseline gap-2">
                        <h4 class="fw-bold mb-0" id="kpiPassedCount">0</h4>
                        <span class="badge bg-success-subtle text-success" id="kpiPassRate">0%</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-3 kpi-card h-100">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="kpi-icon-wrapper bg-warning-subtle text-warning rounded-3 p-3">
                    <i class="ti ti-shield-check fs-5"></i>
                </div>
                <div>
                    <div class="text-muted small fw-medium">Grace Marks Awarded</div>
                    <div class="d-flex align-items-baseline gap-2">
                        <h4 class="fw-bold mb-0" id="kpiGraceCount">0</h4>
                        <span class="text-muted small" id="kpiGraceSubtext">&le; 5 marks</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-3 kpi-card h-100">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="kpi-icon-wrapper bg-danger-subtle text-danger rounded-3 p-3">
                    <i class="ti ti-alert-triangle fs-5"></i>
                </div>
                <div>
                    <div class="text-muted small fw-medium">Failed / Absent / Withheld</div>
                    <div class="d-flex align-items-baseline gap-2">
                        <h4 class="fw-bold mb-0" id="kpiNeedsAttentionCount">0</h4>
                        <span class="text-muted small" id="kpiAttentionSubtext">0 failed, 0 abs</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
