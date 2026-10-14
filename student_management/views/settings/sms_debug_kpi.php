<?php
/**
 * ScholarAIMS - SMS Debug: Modern KPI Cards Partial
 * Variables: $counts (pending/sent/failed), $total_count, $settings
 */
$pending = (int)($counts['pending'] ?? 0);
$sent    = (int)($counts['sent']    ?? 0);
$failed  = (int)($counts['failed']  ?? 0);
$accepted = (int)($counts['accepted'] ?? 0);
$acceptedStale = !empty($queue_health['accepted_stale']);
$deliveryAttention = !empty($queue_health['delivery_attention']);
$workerActive = !empty($queue_health['worker_active']);
$autoSend = !empty($settings['auto_send_sms']);
$total   = (int)($total_count ?? ($pending + $sent + $failed));
$batch   = (int)($settings['sms_batch_size'] ?? 50);
?>
<!-- KPI 4-Card Responsive Grid -->
<div class="ec-metrics">
    <!-- Card 1: Total Messages -->
    <div class="ec-metric kpi-mode">
        <div class="ec-kpi-icon-box">
            <i class="fas fa-layer-group"></i>
        </div>
        <div>
            <strong id="smsTotalCount"><?= number_format($total) ?></strong>
            <span>Total Messages</span>
        </div>
    </div>

    <!-- Card 2: Pending -->
    <div class="ec-metric kpi-queued">
        <div class="ec-kpi-icon-box">
            <i class="fas fa-clock"></i>
        </div>
        <div>
            <strong id="smsPendingCount"><?= number_format($pending) ?></strong>
            <span>Pending In Queue</span>
        </div>
    </div>

    <!-- Card 3: Sent -->
    <div class="ec-metric kpi-sent">
        <div class="ec-kpi-icon-box">
            <i class="fas fa-circle-check"></i>
        </div>
        <div>
            <strong id="smsSentCount"><?= number_format($sent) ?></strong>
            <span>Delivered Successfully</span>
        </div>
    </div>

    <!-- Card 4: Failed -->
    <div class="ec-metric kpi-failed">
        <div class="ec-kpi-icon-box">
            <i class="fas fa-circle-xmark"></i>
        </div>
        <div>
            <strong id="smsFailedCount"><?= number_format($failed) ?></strong>
            <span>Delivery Failed</span>
        </div>
    </div>
</div>

<!-- Real-time Processing Info Strip -->
<div class="sms-info-strip">
    <div class="d-flex align-items-center gap-2">
        <?php if (!$autoSend): ?>
            <i class="fas fa-pause-circle text-warning"></i>
            <span>Queue Dispatcher: Auto-send is paused.</span>
        <?php elseif (!$workerActive): ?>
            <i class="fas fa-triangle-exclamation text-danger"></i>
            <span class="text-danger fw-semibold">Queue Dispatcher: No healthy worker heartbeat. Check the server scheduler.</span>
        <?php else: ?>
            <span class="sms-pulse-dot"></span>
            <span>Queue Dispatcher: Healthy; processing up to <strong><?= $batch ?></strong> messages per cycle.</span>
        <?php endif; ?>
    </div>
    <?php if ($pending > 0): ?>
        <div class="fw-semibold text-warning">
            <i class="fas fa-spinner fa-spin me-1"></i>
            <?= number_format($pending) ?> message(s) <?= $workerActive && $autoSend ? 'awaiting carrier dispatch' : 'waiting for the queue worker' ?>
        </div>
    <?php elseif ($accepted > 0): ?>
        <div class="fw-semibold <?= $acceptedStale ? 'text-danger' : 'text-info' ?>">
            <i class="fas fa-satellite-dish me-1"></i>
            <?= number_format($accepted) ?> message(s) accepted by the provider and awaiting final delivery confirmation
        </div>
    <?php elseif ($deliveryAttention): ?>
        <div class="fw-semibold text-danger">
            <i class="fas fa-triangle-exclamation me-1"></i> Delivery history requires review
        </div>
    <?php else: ?>
        <div class="text-muted small">
            <i class="fas fa-check me-1 text-success"></i> Queue is currently clear
        </div>
    <?php endif; ?>
</div>
