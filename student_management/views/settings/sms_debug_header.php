<?php
/**
 * ScholarAIMS - SMS Debug: Modern Page Header Partial
 * Variables: $settings, $counts, $total_count, $institution, $csrf_token
 */
$active_service = htmlspecialchars((string)($settings['messaging_service'] ?? 'twilio'), ENT_QUOTES, 'UTF-8');
$enable_sms     = (int)($settings['enable_sms'] ?? 0);
$auto_send      = (int)($settings['auto_send_sms'] ?? 0);
$canManageSms = strtolower((string)($_SESSION['role'] ?? '')) === 'super_admin';
$failed_count   = (int)($counts['failed'] ?? 0);
$inst_name      = htmlspecialchars((string)($institution['institution_name'] ?? 'Institution'), ENT_QUOTES, 'UTF-8');
?>
<header class="comm-heading">
    <div><h2>SMS monitor</h2><p>Review the messaging queue and delivery status.</p></div>
    <?php if ($canManageSms): ?>
    <div class="sms-header-actions comm-actions">
        <?php if ($failed_count > 0): ?>
            <form method="POST" class="d-inline js-sms-action-form" data-confirm="Requeue all failed messages for redelivery?">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="requeue_all_failed">
                <button type="submit" class="comm-command comm-requeue">
                    <i class="ti ti-refresh" aria-hidden="true"></i> Requeue failed <span><?= number_format($failed_count) ?></span>
                </button>
            </form>
        <?php endif; ?>

        <!-- Toggle Auto-Send -->
        <form method="POST" class="d-inline js-sms-action-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="toggle_auto_send">
            <button type="submit" class="comm-command" title="<?= $auto_send ? 'Pause automatic background queue dispatcher' : 'Resume automatic background queue dispatcher' ?>">
                <i class="ti ti-player-<?= $auto_send ? 'pause' : 'play' ?>" aria-hidden="true"></i>
                <?= $auto_send ? 'Pause auto-send' : 'Resume auto-send' ?>
            </button>
        </form>

        <!-- Redact History -->
        <form method="POST" class="d-inline js-sms-action-form" data-confirm="Redact phone numbers and message content from completed history? Delivery records and audit evidence will remain.">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="clear_history">
            <button type="submit" class="comm-command comm-redact" title="Redact sensitive content while retaining delivery records">
                <i class="ti ti-shield-lock" aria-hidden="true"></i> Redact history
            </button>
        </form>
    </div>
    <?php endif; ?>
</header>
        <div class="sms-meta-row comm-meta">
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
