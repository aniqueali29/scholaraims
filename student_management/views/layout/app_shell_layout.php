<?php
/**
 * ScholarAIMS - Main Application SPA Wrapper Presentation Layout Shell
 * Extracted View Partial (Step 87)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!doctype html>
<html lang="en">

<?php require __DIR__ . '/app_head.php'; ?>

<?php if (!empty($routeNotFound)): ?>
<body class="<?php echo is_array($_SESSION['impersonation'] ?? null) ? 'sa-is-impersonating' : ''; ?>">
  <main class="d-flex align-items-center justify-content-center min-vh-100 p-3">
    <?php require __DIR__ . '/../shared/not_found.php'; ?>
  </main>
</body>
</html>
<?php return; ?>
<?php endif; ?>

<body class="<?php echo is_array($_SESSION['impersonation'] ?? null) ? 'sa-is-impersonating' : ''; ?>">
  <div class="top-loader" id="top-loader"></div>
  <?php include __DIR__ . '/../../../includes/layout/loader.php'; ?>
  <div class="page-wrapper" id="main-wrapper" data-layout="vertical" data-navbarbg="skin6" data-sidebartype="full"
    data-sidebar-position="fixed" data-header-position="fixed">
    <!-- Sidebar Start -->
    <?php require __DIR__ . '/sidebar.php'; ?>
    <!--  Sidebar End -->

    <!--  Main wrapper -->
    <div class="body-wrapper">
      <?php require __DIR__ . '/navbar.php'; ?>
      <?php require __DIR__ . '/../shared/impersonation_banner.php'; ?>

      <main class="app-shell-content" id="app-shell-content">

        <!-- Dynamic Content Area -->
        <div id="module-content" class="app-shell-module">
          <!-- Default content will be loaded here -->
        </div>

      </main>
    </div>
  </div>

  <?php if (isset($workspaceKey)): ?>
    <dialog id="staff-workspace" aria-labelledby="sw-title">
      <header><h2 id="sw-title"></h2><button type="button" aria-label="Close" class="sw-close"><i class="ti ti-x"></i></button></header>
      <div class="sw-content"></div>
      <footer role="status"></footer>
    </dialog>
    <script nonce="<?= CSP_NONCE ?>" src="assets/js/staff_transfers.js?v=<?= filemtime(__DIR__.'/../../assets/js/staff_transfers.js') ?>"></script>
    <script nonce="<?= CSP_NONCE ?>" defer src="assets/js/staff_workspace.js?v=<?= filemtime(__DIR__.'/../../assets/js/staff_workspace.js') ?>"></script>
  <?php endif; ?>
  <?php require __DIR__ . '/app_footer.php'; ?>
