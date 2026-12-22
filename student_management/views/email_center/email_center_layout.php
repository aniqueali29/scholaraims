<?php if (!defined('CSP_NONCE')) exit; ?>
<?php require_once __DIR__ . '/../layout/page_header.php'; ?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/email_center.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/communication_pages.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/communication_pages.css') ?>">

<?php
require_once dirname(__DIR__, 3) . '/includes/Mail/MailConfig.php';
$smtp = MailConfig::smtp();
$smtpEnabled = MailConfig::isEnabled();
$mailHost = $smtp['host'];
$mailFrom = $smtp['from'];
$mailUser = $smtp['user'];
$mailMode = MailConfig::mode();
$emailSettingIssues = MailConfig::smtpValidationErrors();
if (!$smtpEnabled) {
    $emailSettingIssues[] = 'SMTP is disabled';
}
?>

<div class="sa-module-page comm-page email-center"
     data-can-retry="<?= checkPermission('email_retry') ? '1' : '0' ?>"
     data-csrf="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>"
     data-smtp-status="<?php echo $smtpEnabled ? 'Enabled' : 'Disabled'; ?>"
     data-mail-host="<?php echo htmlspecialchars($mailHost !== '' ? $mailHost : 'Not set'); ?>"
     data-mail-from="<?php echo htmlspecialchars($mailFrom !== '' ? $mailFrom : 'Not set'); ?>"
     data-mail-mode="<?php echo htmlspecialchars($mailMode); ?>">
    <?php ob_start(); ?>
        <span class="sa-page-meta-item"><b><?php echo htmlspecialchars($institution['institution_name'] ?? 'Institution'); ?></b></span>
        <span class="sa-page-meta-item">Host:<b><?php echo htmlspecialchars($mailHost !== '' ? $mailHost : 'MAIL HOST NOT SET'); ?></b></span>
        <span class="sa-page-meta-item">SMTP:<b><?php echo $smtpEnabled ? 'Enabled' : 'Disabled'; ?></b></span>
        <span class="sa-page-meta-item">Mode:<b><?php echo strtoupper(htmlspecialchars($mailMode)); ?></b></span>
    <?php $emailCenterMeta = ob_get_clean(); ?>
    <?php ob_start(); ?>
        <?php if (checkPermission('email_bulk_retry')): ?>
        <button type="button" class="btn btn-outline-danger rounded-pill px-3 px-md-4 py-2 text-nowrap shadow-sm d-inline-flex align-items-center gap-2" id="ecRetryFailedBtn">
            <i class="fas fa-rotate-right"></i>
            <span>Retry Failed</span>
        </button>
        <?php endif; ?>
        <?php if (checkPermission('email_worker')): ?>
        <button type="button" class="btn btn-primary rounded-pill px-3 px-md-4 py-2 text-nowrap shadow-sm d-inline-flex align-items-center gap-2" id="ecProcessQueueBtn">
            <i class="fas fa-play"></i>
            <span>Send Pending</span>
        </button>
    <?php endif; ?>
    <?php $emailCenterActions = ob_get_clean(); ?>
    <header class="comm-heading">
        <div><h2>Email center</h2><p>Track outgoing email and review delivery issues.</p></div>
        <div class="comm-actions"><?= $emailCenterActions ?></div>
    </header>
    <div class="comm-meta"><?= $emailCenterMeta ?></div>

    <?php if (!empty($emailSettingIssues)): ?>
        <div class="ec-settings-alert">
            <div class="ec-settings-alert-icon"><i class="fas fa-triangle-exclamation"></i></div>
            <div>
                <strong>Email settings need attention</strong>
                <span><?php echo htmlspecialchars(implode(', ', $emailSettingIssues)); ?>. Update Institution Profile before sending live emails.</span>
            </div>
        </div>
    <?php endif; ?>

    <section class="ec-metrics">
        <div class="ec-metric kpi-total">
            <div class="ec-kpi-icon-box"><i class="fas fa-layer-group"></i></div>
            <div>
                <strong id="ecMetricTotal"><?php echo array_sum(array_map('intval', $overview['lifecycle'] ?? [])); ?></strong>
                <span>Total Emails</span>
            </div>
        </div>
        <div class="ec-metric kpi-queued">
            <div class="ec-kpi-icon-box"><i class="fas fa-clock"></i></div>
            <div>
                <strong id="ecMetricQueued"><?php echo (int)($overview['lifecycle']['pending'] ?? 0); ?></strong>
                <span>Pending Emails</span>
            </div>
        </div>
        <div class="ec-metric kpi-sent">
            <div class="ec-kpi-icon-box"><i class="fas fa-circle-check"></i></div>
            <div>
                <strong id="ecMetricSent"><?php echo (int)($overview['lifecycle']['delivered'] ?? 0); ?></strong>
                <span>Delivered Emails</span>
            </div>
        </div>
        <div class="ec-metric kpi-failed">
            <div class="ec-kpi-icon-box"><i class="fas fa-circle-xmark"></i></div>
            <div>
                <strong id="ecMetricFailed"><?php echo (int)(($overview['lifecycle']['failed'] ?? 0) + ($overview['lifecycle']['dead_letter'] ?? 0) + ($overview['lifecycle']['bounced'] ?? 0) + ($overview['lifecycle']['uncertain'] ?? 0)); ?></strong>
                <span>Failed Emails</span>
            </div>
        </div>
    </section>

    <div class="ec-settings-alert" id="ecWebhookHealth" hidden>
        <div class="ec-settings-alert-icon"><i class="fas fa-link"></i></div>
        <div>
            <strong id="ecWebhookHealthTitle">Brevo callback status</strong>
            <span id="ecWebhookHealthMessage"></span>
        </div>
    </div>

    <section class="ec-panel active">
        <div class="ec-panel-header">
            <div class="d-flex align-items-center gap-3">
                <h6 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                    <i class="fas fa-list-check text-primary"></i>
                    Email Activity
                </h6>
                <div class="ec-tabs" role="tablist" aria-label="Email Center record filters">
                    <button type="button" class="ec-tab active" data-ec-status-filter="" aria-selected="true">All Emails</button>
                    <button type="button" class="ec-tab" data-ec-status-filter="failed" aria-selected="false">Failed</button>
                    <button type="button" class="ec-tab" data-ec-status-filter="sent" aria-selected="false">Sent</button>
                    <button type="button" class="ec-tab" data-ec-status-filter="pending" aria-selected="false">Pending</button>
                    <button type="button" class="ec-tab" data-ec-status-filter="simulated" aria-selected="false">Simulated</button>
                </div>
            </div>
            <div class="ec-toolbar">
                <div class="ec-search-wrap">
                    <input type="search" id="ecRecordSearch" class="ec-input ec-search-input" aria-label="Search email records" placeholder="Search records">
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

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/email_center.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/email_center.js') ?>"></script>
