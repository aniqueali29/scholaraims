<?php
/**
 * ScholarAIMS - SMS Debug: KPI Cards Partial
 * Variables: $counts (pending/sent/failed), $total_count, $settings
 */
$pending = (int)($counts['pending'] ?? 0);
$sent    = (int)($counts['sent']    ?? 0);
$failed  = (int)($counts['failed']  ?? 0);
$total   = (int)($total_count ?? ($pending + $sent + $failed));
$batch   = (int)($settings['sms_batch_size'] ?? 50);
?>
<div class="row g-4 mb-4">
    <!-- Total -->
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body d-flex align-items-center gap-3 p-4">
                <div class="sms-kpi-icon bg-primary-subtle rounded-circle d-flex align-items-center justify-content-center" style="width:52px;height:52px;flex-shrink:0;">
                    <i class="fas fa-envelope-open-text text-primary fs-5"></i>
                </div>
                <div>
                    <div class="fw-bold fs-3 lh-1 mb-1" id="smsTotalCount"><?= number_format($total) ?></div>
                    <div class="text-muted small">Total Messages</div>
                </div>
            </div>
        </div>
    </div>
    <!-- Pending -->
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body d-flex align-items-center gap-3 p-4">
                <div class="sms-kpi-icon bg-warning-subtle rounded-circle d-flex align-items-center justify-content-center" style="width:52px;height:52px;flex-shrink:0;">
                    <i class="fas fa-clock text-warning fs-5"></i>
                </div>
                <div>
                    <div class="fw-bold fs-3 lh-1 mb-1" id="smsPendingCount"><?= number_format($pending) ?></div>
                    <div class="text-muted small">Pending</div>
                </div>
            </div>
        </div>
    </div>
    <!-- Sent -->
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body d-flex align-items-center gap-3 p-4">
                <div class="sms-kpi-icon bg-success-subtle rounded-circle d-flex align-items-center justify-content-center" style="width:52px;height:52px;flex-shrink:0;">
                    <i class="fas fa-check-circle text-success fs-5"></i>
                </div>
                <div>
                    <div class="fw-bold fs-3 lh-1 mb-1" id="smsSentCount"><?= number_format($sent) ?></div>
                    <div class="text-muted small">Sent</div>
                </div>
            </div>
        </div>
    </div>
    <!-- Failed -->
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body d-flex align-items-center gap-3 p-4">
                <div class="sms-kpi-icon bg-danger-subtle rounded-circle d-flex align-items-center justify-content-center" style="width:52px;height:52px;flex-shrink:0;">
                    <i class="fas fa-times-circle text-danger fs-5"></i>
                </div>
                <div>
                    <div class="fw-bold fs-3 lh-1 mb-1" id="smsFailedCount"><?= number_format($failed) ?></div>
                    <div class="text-muted small">Failed</div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Batch size info strip -->
<div class="alert alert-info d-flex align-items-center gap-2 py-2 mb-4 small">
    <i class="fas fa-info-circle"></i>
    Processing in batches of <strong class="ms-1"><?= $batch ?></strong> messages per run.
    <?php if ($pending > 0): ?>
        <span class="ms-auto text-muted"><?= $pending ?> message(s) awaiting dispatch.</span>
    <?php endif; ?>
</div>
