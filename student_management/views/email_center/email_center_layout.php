<?php if (!defined('CSP_NONCE')) exit; ?>

<link rel="stylesheet" href="assets/css/email_center.css?v=<?php echo getAssetVersion(); ?>">

<div class="email-center"
     data-csrf="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>"
     data-smtp-status="<?php echo (($_ENV['SMTP_ENABLED'] ?? 'true') === 'true') ? 'Enabled' : 'Disabled'; ?>"
     data-mail-host="<?php echo htmlspecialchars($_ENV['MAIL_HOST'] ?? 'Not set'); ?>"
     data-mail-from="<?php echo htmlspecialchars($_ENV['MAIL_FROM'] ?? 'Not set'); ?>"
     data-mail-mode="<?php echo htmlspecialchars($_ENV['MAIL_MODE'] ?? 'sync'); ?>">
    <header class="ec-page-header">
        <div>
            <h1 class="ec-page-title">
                <span class="ec-title-icon"><i class="fas fa-envelope-open-text"></i></span>
                Email Center
            </h1>
            <div class="ec-meta-row">
                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($institution['institution_name'] ?? 'Institution'); ?></span>
                <span class="ec-meta-chip active-gateway">
                    <i class="fas fa-server"></i> <?php echo htmlspecialchars($_ENV['MAIL_HOST'] ?? 'MAIL HOST NOT SET'); ?>
                </span>
                <span class="ec-meta-chip <?php echo (($_ENV['SMTP_ENABLED'] ?? 'true') === 'true') ? 'status-on' : 'status-off'; ?>">
                    <i class="fas fa-power-off"></i> SMTP: <?php echo (($_ENV['SMTP_ENABLED'] ?? 'true') === 'true') ? 'ENABLED' : 'DISABLED'; ?>
                </span>
                <span class="ec-meta-chip status-on">
                    <i class="fas fa-route"></i> Mode: <?php echo strtoupper(htmlspecialchars($_ENV['MAIL_MODE'] ?? 'sync')); ?>
                </span>
            </div>
        </div>
        <div class="ec-header-actions">
            <button type="button" class="ec-action-btn ec-primary-btn" id="ecProcessQueueBtn">
                <i class="fas fa-play"></i>
                Process Queue
            </button>
        </div>
    </header>

    <section class="ec-metrics">
        <div class="ec-metric kpi-sent">
            <div class="ec-kpi-icon-box"><i class="fas fa-circle-check"></i></div>
            <div>
                <strong id="ecMetricSent"><?php echo (int)($overview['logs']['sent'] ?? 0); ?></strong>
                <span>Sent Emails</span>
            </div>
        </div>
        <div class="ec-metric kpi-failed">
            <div class="ec-kpi-icon-box"><i class="fas fa-circle-xmark"></i></div>
            <div>
                <strong id="ecMetricFailed"><?php echo (int)($overview['logs']['failed'] ?? 0); ?></strong>
                <span>Delivery Failed</span>
            </div>
        </div>
        <div class="ec-metric kpi-queued">
            <div class="ec-kpi-icon-box"><i class="fas fa-clock"></i></div>
            <div>
                <strong id="ecMetricQueued"><?php echo (int)($overview['queue']['pending'] ?? 0); ?></strong>
                <span>Pending In Queue</span>
            </div>
        </div>
        <div class="ec-metric kpi-mode">
            <div class="ec-kpi-icon-box"><i class="fas fa-layer-group"></i></div>
            <div>
                <strong><?php echo htmlspecialchars($_ENV['MAIL_MODE'] ?? 'sync'); ?></strong>
                <span>Delivery Mode</span>
            </div>
        </div>
    </section>

    <div class="ec-info-strip">
        <div class="d-flex align-items-center gap-2">
            <span class="ec-pulse-dot"></span>
            <span>Email dispatcher uses the saved SMTP settings and processes queued messages in controlled batches.</span>
        </div>
        <div class="text-muted small">
            <i class="fas fa-check me-1 text-success"></i> Logs, queue, and diagnostics are available below
        </div>
    </div>

    <section class="ec-panel active">
        <div class="ec-panel-header">
            <div class="d-flex align-items-center gap-3">
                <h6 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                    <i class="fas fa-list-check text-primary"></i>
                    Email Records
                </h6>
                <div class="ec-tabs" role="tablist" aria-label="Email Center record filters">
                    <button type="button" class="ec-tab active" id="ecTabLogs" data-ec-tab-type="log" aria-selected="true">Logs</button>
                    <button type="button" class="ec-tab" id="ecTabQueue" data-ec-tab-type="queue" aria-selected="false">Queue</button>
                    <button type="button" class="ec-tab" id="ecTabTemplates" data-ec-tab-type="template" aria-selected="false">Templates</button>
                </div>
            </div>
            <div class="ec-toolbar">
                <select id="ecRecordType" class="ec-input">
                    <option value="">All types</option>
                    <option value="log">Logs</option>
                    <option value="queue">Queue</option>
                    <option value="template">Templates</option>
                    <option value="diagnostic">Diagnostics</option>
                </select>
                <select id="ecRecordStatus" class="ec-input">
                    <option value="">All statuses</option>
                    <option value="sent">Sent</option>
                    <option value="failed">Failed</option>
                    <option value="queued">Queued</option>
                    <option value="pending">Pending</option>
                    <option value="processing">Processing</option>
                    <option value="skipped">Skipped</option>
                    <option value="canceled">Canceled</option>
                    <option value="enabled">Enabled</option>
                    <option value="disabled">Disabled</option>
                    <option value="configured">Configured</option>
                </select>
                <div class="ec-search-wrap">
                    <input type="search" id="ecRecordSearch" class="ec-input ec-search-input" placeholder="Search records">
                </div>
                <select id="ecPageSize" class="ec-input ec-page-size" aria-label="Records per page">
                    <option value="10">10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                </select>
                <button type="button" class="ec-icon-btn" id="ecRefreshRecords" title="Refresh records"><i class="ti ti-refresh"></i></button>
            </div>
        </div>
        <div class="ec-list" id="ecRecordsList"><div class="ec-empty">Loading records...</div></div>
    </section>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/email_center.js?v=<?php echo getAssetVersion(); ?>"></script>
