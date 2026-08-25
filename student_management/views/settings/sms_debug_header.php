<?php
/**
 * ScholarAIMS - SMS Debug: Modern Page Header Partial
 * Variables: $settings, $counts, $total_count, $institution, $csrf_token
 */
$active_service = htmlspecialchars((string)($settings['messaging_service'] ?? 'twilio'), ENT_QUOTES, 'UTF-8');
$enable_sms     = (int)($settings['enable_sms'] ?? 0);
$auto_send      = (int)($settings['auto_send_sms'] ?? 0);
$pending_count  = (int)($counts['pending'] ?? 0);
$failed_count   = (int)($counts['failed'] ?? 0);
$inst_name      = htmlspecialchars((string)($institution['institution_name'] ?? 'Institution'), ENT_QUOTES, 'UTF-8');
?>
<div class="sms-page-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
    <div>
        <h1 class="sms-page-title">
            <span class="sms-title-icon"><i class="fas fa-satellite-dish"></i></span>
            SMS Delivery Diagnostics
        </h1>
        <div class="sms-meta-row">
            <span class="fw-semibold text-dark"><?= $inst_name ?></span>
            <span class="sms-meta-chip active-gateway">
                <i class="fas fa-cloud"></i> <?= strtoupper($active_service) ?>
            </span>
            <span class="sms-meta-chip <?= $enable_sms ? 'status-on' : 'status-off' ?>">
                <i class="fas fa-power-off"></i> SMS: <?= $enable_sms ? 'ENABLED' : 'DISABLED' ?>
            </span>
            <span class="sms-meta-chip <?= $auto_send ? 'status-on' : 'status-off' ?>">
                <i class="fas fa-robot"></i> Auto-Send: <?= $auto_send ? 'ON' : 'OFF' ?>
            </span>
        </div>
    </div>
    
    <div class="sms-header-actions">
        <?php if ($pending_count > 0): ?>
            <!-- Process Queue Immediately Trigger -->
            <button type="button" class="btn-sms-action btn-sms-outline-secondary" id="btnTriggerProcess">
                <i class="fas fa-play text-primary"></i> Process Queue
            </button>
        <?php endif; ?>

        <?php if ($failed_count > 0): ?>
            <form method="POST" class="d-inline js-sms-action-form" data-confirm="Requeue all failed messages for redelivery?">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="requeue_all_failed">
                <button type="submit" class="btn-sms-action btn-sms-outline-warning">
                    <i class="fas fa-rotate-right"></i> Requeue Failed (<?= $failed_count ?>)
                </button>
            </form>
        <?php endif; ?>

        <!-- Toggle Auto-Send -->
        <form method="POST" class="d-inline js-sms-action-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="toggle_auto_send">
            <button type="submit" class="btn-sms-action btn-sms-outline-secondary" title="<?= $auto_send ? 'Pause automatic background queue dispatcher' : 'Resume automatic background queue dispatcher' ?>">
                <i class="fas fa-<?= $auto_send ? 'pause text-warning' : 'play text-success' ?>"></i>
                <?= $auto_send ? 'Pause Auto-Send' : 'Resume Auto-Send' ?>
            </button>
        </form>

        <!-- Clear History -->
        <form method="POST" class="d-inline js-sms-action-form" data-confirm="Are you sure you want to permanently clear all sent and failed message history?">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="clear_history">
            <button type="submit" class="btn-sms-action btn-sms-outline-danger" title="Clear sent and failed message logs">
                <i class="fas fa-trash-can"></i> Clear History
            </button>
        </form>
    </div>
</div>
