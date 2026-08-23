<?php if (!defined('CSP_NONCE')) exit; ?>

<link rel="stylesheet" href="assets/css/email_center.css?v=<?php echo getAssetVersion(); ?>">

<div class="email-center" data-csrf="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
    <header class="ec-header">
        <div>
            <p class="ec-eyebrow">Communication Operations</p>
            <h2>Email Center</h2>
            <p class="ec-subtitle">Monitor delivery logs, queue status, and system templates from one place.</p>
        </div>
        <button type="button" class="ec-primary-btn" id="ecProcessQueueBtn">
            <i class="ti ti-player-play"></i>
            Process Queue
        </button>
    </header>

    <section class="ec-metrics">
        <div class="ec-metric">
            <span>Sent</span>
            <strong id="ecMetricSent"><?php echo (int)($overview['logs']['sent'] ?? 0); ?></strong>
        </div>
        <div class="ec-metric">
            <span>Failed</span>
            <strong id="ecMetricFailed"><?php echo (int)($overview['logs']['failed'] ?? 0); ?></strong>
        </div>
        <div class="ec-metric">
            <span>Queued</span>
            <strong id="ecMetricQueued"><?php echo (int)($overview['queue']['pending'] ?? 0); ?></strong>
        </div>
        <div class="ec-metric">
            <span>Mode</span>
            <strong><?php echo htmlspecialchars($_ENV['MAIL_MODE'] ?? 'sync'); ?></strong>
        </div>
    </section>

    <nav class="ec-tabs" aria-label="Email Center sections">
        <button type="button" class="ec-tab active" data-ec-tab="logs">Logs</button>
        <button type="button" class="ec-tab" data-ec-tab="queue">Queue</button>
        <button type="button" class="ec-tab" data-ec-tab="templates">Templates</button>
        <button type="button" class="ec-tab" data-ec-tab="diagnostics">Diagnostics</button>
    </nav>

    <section class="ec-panel active" id="ecTabLogs">
        <div class="ec-toolbar">
            <select id="ecLogStatus" class="ec-input">
                <option value="">All statuses</option>
                <option value="sent">Sent</option>
                <option value="failed">Failed</option>
                <option value="queued">Queued</option>
                <option value="skipped">Skipped</option>
            </select>
            <input type="search" id="ecLogSearch" class="ec-input" placeholder="Search recipient, subject, template">
            <button type="button" class="ec-icon-btn" id="ecRefreshLogs" title="Refresh logs"><i class="ti ti-refresh"></i></button>
        </div>
        <div class="ec-list" id="ecLogsList"><div class="ec-empty">Loading logs...</div></div>
    </section>

    <section class="ec-panel" id="ecTabQueue">
        <div class="ec-toolbar">
            <select id="ecQueueStatus" class="ec-input">
                <option value="">All statuses</option>
                <option value="pending">Pending</option>
                <option value="failed">Failed</option>
                <option value="sent">Sent</option>
                <option value="canceled">Canceled</option>
            </select>
            <input type="search" id="ecQueueSearch" class="ec-input" placeholder="Search queued email">
            <button type="button" class="ec-icon-btn" id="ecRefreshQueue" title="Refresh queue"><i class="ti ti-refresh"></i></button>
        </div>
        <div class="ec-list" id="ecQueueList"><div class="ec-empty">Loading queue...</div></div>
    </section>

    <section class="ec-panel" id="ecTabTemplates">
        <div class="ec-list" id="ecTemplatesList"><div class="ec-empty">Loading templates...</div></div>
    </section>

    <section class="ec-panel" id="ecTabDiagnostics">
        <div class="ec-diagnostics">
            <div>
                <span>SMTP</span>
                <strong><?php echo (($_ENV['SMTP_ENABLED'] ?? 'true') === 'true') ? 'Enabled' : 'Disabled'; ?></strong>
            </div>
            <div>
                <span>Host</span>
                <strong><?php echo htmlspecialchars($_ENV['MAIL_HOST'] ?? 'Not set'); ?></strong>
            </div>
            <div>
                <span>Sender</span>
                <strong><?php echo htmlspecialchars($_ENV['MAIL_FROM'] ?? 'Not set'); ?></strong>
            </div>
            <a href="institution_profile.php#tab-smtp" data-module="institution_profile.php#tab-smtp" class="ec-link-btn">
                Open SMTP Settings
            </a>
        </div>
    </section>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/email_center.js?v=<?php echo getAssetVersion(); ?>"></script>
