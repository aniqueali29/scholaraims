<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists(__DIR__ . '/../../assets/css/page_header.css') ? filemtime(__DIR__ . '/../../assets/css/page_header.css') : time() ?>">
<link rel="stylesheet" href="assets/css/security_center.css?v=<?= filemtime(__DIR__ . '/../../assets/css/security_center.css') ?>">

<div class="sa-module-page security-center" data-security-center data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
  <div class="sa-page-header security-center__header">
    <div>
      <h2 class="head-header sa-page-title"><span>Security center</span></h2>
      <p class="page-subtitle sa-page-subtitle">Review signed-in devices and investigate security alerts.</p>
    </div>
    <button type="button" class="btn btn-primary" data-security-refresh><i class="ti ti-refresh"></i> Refresh</button>
  </div>

  <div class="security-kpis" aria-label="Security overview">
    <?php if ($canViewSessions): ?>
    <article><span>Active sessions</span><strong><?= number_format($activeSessions) ?></strong><i class="ti ti-devices"></i></article>
    <?php endif; ?>
    <?php if ($canViewAlerts): ?>
    <article><span>Open alerts</span><strong><?= number_format($openAlerts) ?></strong><i class="ti ti-alert-triangle"></i></article>
    <article><span>Critical alerts</span><strong><?= number_format($criticalAlerts) ?></strong><i class="ti ti-shield-exclamation"></i></article>
    <?php endif; ?>
  </div>

  <div class="security-tabs" role="tablist" aria-label="Security Center sections">
    <?php if ($canViewSessions): ?><button type="button" id="security-tab-sessions" role="tab" aria-selected="true" aria-controls="security-panel-sessions" class="active" data-security-tab="sessions"><i class="ti ti-devices"></i> Active sessions</button><?php endif; ?>
    <?php if ($canViewAlerts): ?><button type="button" id="security-tab-alerts" role="tab" aria-selected="<?= $canViewSessions ? 'false' : 'true' ?>" aria-controls="security-panel-alerts" class="<?= !$canViewSessions ? 'active' : '' ?>" data-security-tab="alerts"><i class="ti ti-bell-ringing"></i> Security alerts</button><?php endif; ?>
  </div>

  <?php if ($canViewSessions): ?>
    <section id="security-panel-sessions" aria-labelledby="security-tab-sessions" role="tabpanel" class="security-panel active" data-security-panel="sessions">
      <?php require __DIR__ . '/active_sessions.php'; ?>
    </section>
  <?php endif; ?>
  <?php if ($canViewAlerts): ?>
    <section id="security-panel-alerts" aria-labelledby="security-tab-alerts" role="tabpanel" class="security-panel <?= !$canViewSessions ? 'active' : '' ?>" data-security-panel="alerts">
      <?php require __DIR__ . '/security_alerts.php'; ?>
    </section>
  <?php endif; ?>
</div>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/security_center.js?v=<?= filemtime(__DIR__ . '/../../assets/js/security_center.js') ?>"></script>
