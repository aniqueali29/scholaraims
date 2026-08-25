<?php
/**
 * ScholarAIMS - SMS Debug: Modern KPI Cards Partial
 * Variables: $counts (pending/sent/failed), $total_count, $settings
 */
$pending = (int)($counts['pending'] ?? 0);
$sent    = (int)($counts['sent']    ?? 0);
$failed  = (int)($counts['failed']  ?? 0);
$total   = (int)($total_count ?? ($pending + $sent + $failed));
$batch   = (int)($settings['sms_batch_size'] ?? 50);
?>
<!-- KPI 4-Card Responsive Grid -->
<div class="sms-kpi-grid">
    <!-- Card 1: Total Messages -->
    <div class="sms-kpi-card kpi-total">
        <div class="sms-kpi-icon-box">
            <i class="fas fa-layer-group"></i>
        </div>
        <div>
            <div class="sms-kpi-value" id="smsTotalCount"><?= number_format($total) ?></div>
            <div class="sms-kpi-label">Total Messages</div>
        </div>
    </div>

    <!-- Card 2: Pending -->
    <div class="sms-kpi-card kpi-pending">
        <div class="sms-kpi-icon-box">
            <i class="fas fa-clock"></i>
        </div>
        <div>
            <div class="sms-kpi-value" id="smsPendingCount"><?= number_format($pending) ?></div>
            <div class="sms-kpi-label">Pending In Queue</div>
        </div>
    </div>

    <!-- Card 3: Sent -->
    <div class="sms-kpi-card kpi-sent">
        <div class="sms-kpi-icon-box">
            <i class="fas fa-circle-check"></i>
        </div>
        <div>
            <div class="sms-kpi-value" id="smsSentCount"><?= number_format($sent) ?></div>
            <div class="sms-kpi-label">Delivered Successfully</div>
        </div>
    </div>

    <!-- Card 4: Failed -->
    <div class="sms-kpi-card kpi-failed">
        <div class="sms-kpi-icon-box">
            <i class="fas fa-circle-xmark"></i>
        </div>
        <div>
            <div class="sms-kpi-value" id="smsFailedCount"><?= number_format($failed) ?></div>
            <div class="sms-kpi-label">Delivery Failed</div>
        </div>
    </div>
</div>

<!-- Real-time Processing Info Strip -->
<div class="sms-info-strip">
    <div class="d-flex align-items-center gap-2">
        <span class="sms-pulse-dot"></span>
        <span>
            Queue Dispatcher: Processing in batches of <strong><?= $batch ?></strong> messages per execution cycle.
        </span>
    </div>
    <?php if ($pending > 0): ?>
        <div class="fw-semibold text-warning">
            <i class="fas fa-spinner fa-spin me-1"></i> <?= number_format($pending) ?> message(s) awaiting carrier dispatch
        </div>
    <?php else: ?>
        <div class="text-muted small">
            <i class="fas fa-check me-1 text-success"></i> Queue is currently clear
        </div>
    <?php endif; ?>
</div>
