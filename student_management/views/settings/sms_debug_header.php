<?php
/**
 * ScholarAIMS - SMS Debug: Page Header Partial
 * Variables available via extract($pageData):
 *   $settings, $counts, $total_count, $institution, $csrf_token
 */
$active_service   = htmlspecialchars((string)($settings['messaging_service'] ?? 'twilio'), ENT_QUOTES, 'UTF-8');
$enable_sms       = (int)($settings['enable_sms'] ?? 0);
$auto_send        = (int)($settings['auto_send_sms'] ?? 0);
$pending_count    = (int)($counts['pending'] ?? 0);
$failed_count     = (int)($counts['failed'] ?? 0);
$inst_name        = htmlspecialchars((string)($institution['institution_name'] ?? 'Institution'), ENT_QUOTES, 'UTF-8');
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-satellite-dish text-primary page-title-icon"></i>
            SMS Delivery Diagnostics
        </h2>
        <p class="text-muted mb-0 small">
            <?= $inst_name ?> &mdash; Gateway: <strong class="text-uppercase"><?= $active_service ?></strong>
            &nbsp;|&nbsp;
            SMS Enabled: <span class="badge <?= $enable_sms ? 'bg-success' : 'bg-secondary' ?> ms-1"><?= $enable_sms ? 'YES' : 'NO' ?></span>
            &nbsp;|&nbsp;
            Auto-Send: <span class="badge <?= $auto_send ? 'bg-primary' : 'bg-warning text-dark' ?> ms-1"><?= $auto_send ? 'ON' : 'OFF' ?></span>
        </p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if ($pending_count > 0): ?>
            <form method="POST" class="d-inline js-sms-action-form" data-confirm="Requeue all failed messages?">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="requeue_all_failed">
                <button type="submit" class="btn btn-sm btn-outline-warning">
                    <i class="fas fa-redo me-1"></i> Requeue Failed
                </button>
            </form>
        <?php endif; ?>
        <form method="POST" class="d-inline js-sms-action-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="toggle_auto_send">
            <button type="submit" class="btn btn-sm <?= $auto_send ? 'btn-outline-secondary' : 'btn-outline-primary' ?>">
                <i class="fas fa-<?= $auto_send ? 'pause' : 'play' ?> me-1"></i>
                <?= $auto_send ? 'Pause Auto-Send' : 'Resume Auto-Send' ?>
            </button>
        </form>
        <form method="POST" class="d-inline js-sms-action-form" data-confirm="Clear all sent/failed message history?">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="clear_history">
            <button type="submit" class="btn btn-sm btn-outline-danger">
                <i class="fas fa-trash-alt me-1"></i> Clear History
            </button>
        </form>
    </div>
</div>
