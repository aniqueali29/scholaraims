  <!-- Core Vendor Frameworks -->
  <script src="assets/vendors/jquery/jquery.min.js"></script>
  <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="assets/vendors/chart.js/chart.umd.js" nonce="<?php echo CSP_NONCE; ?>"></script>
  <script src="assets/vendors/simplebar/simplebar.min.js"></script>
  <script src="assets/js/app_shell.js?v=<?php echo getAssetVersion(); ?>"></script>
  
  <!-- Global UI Vendors (SPA Optimized) -->
  <script src="assets/vendors/select2/select2.min.js" nonce="<?php echo CSP_NONCE; ?>"></script>
  <script src="assets/js/app_urls.js?v=<?php echo getAssetVersion() . '_' . (file_exists(__DIR__ . '/../../assets/js/app_urls.js') ? filemtime(__DIR__ . '/../../assets/js/app_urls.js') : '1'); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
  <script src="assets/js/app_navigation.js?v=<?php echo getAssetVersion() . '_' . (file_exists(__DIR__ . '/../../assets/js/app_navigation.js') ? filemtime(__DIR__ . '/../../assets/js/app_navigation.js') : '1'); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
  <script src="assets/js/app_page_loaders.js?v=<?php echo getAssetVersion() . '_' . (file_exists(__DIR__ . '/../../assets/js/app_page_loaders.js') ? filemtime(__DIR__ . '/../../assets/js/app_page_loaders.js') : '1'); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
  <script nonce="<?php echo CSP_NONCE; ?>">
    <?php $loaderViews = DashboardService::resolveDashboardCapabilities($_SESSION, $institution); ?>
    window.appRouterConfig = {
      dashboard: <?= json_encode([
          'defaultView' => $loaderViews['dashboard_view'],
          'views' => array_keys($loaderViews['allowed_views'] + $loaderViews['dashboard_links']),
      ], JSON_HEX_TAG) ?>,
      initialModule: '<?php echo isset($_GET['module']) ? htmlspecialchars($_GET['module']) : 'dashboard_home.php'; ?>',
      loginUrl: '<?php echo getLoginUrl(); ?>'
    };
    window.currentCsrfToken = '<?php echo $_SESSION['csrf_token']; ?>';
  </script>
  <script src="assets/js/app_router.js?v=<?php echo getAssetVersion() . '_' . (file_exists(__DIR__ . '/../../assets/js/app_router.js') ? filemtime(__DIR__ . '/../../assets/js/app_router.js') : '1'); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
  <script src="assets/js/admission_form_vouchers.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
  <script src="assets/js/provisional_admission.js?v=<?php echo getAssetVersion() . '_' . (file_exists(__DIR__ . '/../../assets/js/provisional_admission.js') ? filemtime(__DIR__ . '/../../assets/js/provisional_admission.js') : '1'); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
  <!-- Local Driver.js & Interactive Finance Guided Tour -->
  <script src="assets/vendors/driverjs/driver.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
  <script src="assets/js/finance_tour.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
  <?php if (in_array($_SESSION['role'] ?? '', ['super_admin'], true)): ?>
  <script nonce="<?php echo CSP_NONCE; ?>">
    document.addEventListener('DOMContentLoaded', function () {
      const now = new Date();
      const tickKey = 'sa_backup_scheduler_tick_' + now.toISOString().slice(0, 13);
      try {
        if (sessionStorage.getItem(tickKey)) return;
        sessionStorage.setItem(tickKey, '1');
      } catch (e) {}

      const formData = new FormData();
      formData.append('csrf_token', window.currentCsrfToken || '');
      fetch('system_backups.php?action=scheduler_tick&ajax=1', {
        method: 'POST',
        body: formData,
        credentials: 'same-origin'
      }).catch(function () {});
    });
  </script>
  <?php endif; ?>

  <script nonce="<?php echo CSP_NONCE; ?>">
    // Handle Welcome Token
    <?php
    if (isset($_GET['welcome_token']) && isset($_SESSION['demo_welcome_token'])) {
      if (hash_equals($_SESSION['demo_welcome_token'], $_GET['welcome_token'])) {
        // Valid token, unset it immediately to prevent reuse
        unset($_SESSION['demo_welcome_token']);
        ?>
        document.addEventListener('DOMContentLoaded', function () {
          Swal.fire({
            icon: 'success',
            title: 'Welcome to your Demo!',
            html: `
                        <div class="text-start">
                            <p>Your private, isolated demo environment is ready.</p>
                            <ul class="mb-3">
                                <li>✨ <strong>Pro Plan</strong> features enabled</li>
                                <li>🗑️ Data resets automatically in <strong>60 minutes</strong></li>
                                <li>👨‍🏫 Logged in as <strong>Admin</strong></li>
                            </ul>
                            <p class="mb-0 text-muted small">Feel free to add students, create fees, or take attendance!</p>
                        </div>
                    `,
            confirmButtonText: 'Let\'s Get Started!',
            confirmButtonColor: '#4b49ac',
            backdrop: `
                        rgba(0,0,123,0.4)
                        url("../assets/img/confetti.gif")
                        left top
                        no-repeat
                    `
          }).then(() => {
            // Clean URL
            const url = new URL(window.location);
            url.searchParams.delete('welcome_token');
            window.history.replaceState({}, document.title, url);
          });
        });
        <?php
      }
    }
    ?>
  </script>

  <!-- Global Command Palette Modal -->
  <?php include __DIR__ . '/modals/command_palette.php'; ?>

  <script src="assets/js/app_command_palette.js?v=<?php echo getAssetVersion() . '_' . filemtime(__DIR__ . '/../../assets/js/app_command_palette.js'); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

  <?php if (checkPermission('announcements') && checkPermission('announcement_write')): ?>
    <!-- Global communication composer -->
    <?php include __DIR__ . '/modals/compose_messenger.php'; ?>
    <script src="assets/js/app_messenger.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
  <?php endif; ?>

  <!-- Global Session Manager Modal (Shared Component) -->
  <?php include __DIR__ . '/../../../includes/layout/session_manager.php'; ?>

  <?php include __DIR__ . '/../shared/announcement_popup.php'; ?>
  <script src="assets/js/announcement_popup.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

  <!-- Global Toast Notifications -->
  <?php include __DIR__ . '/../../../includes/toast_notifications.php'; ?>

  <!-- Universal Search Box Enhancer (Enter Trigger + Inline Clear Button + Reset) -->
  <script src="assets/js/search-box-enhancer.js?v=<?php echo getAssetVersion(); ?>"></script>
</body>
</html>
