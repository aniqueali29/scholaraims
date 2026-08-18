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

<body>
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

      <div class="container-fluid">

        <!-- Dynamic Content Area -->
        <div id="module-content">
          <!-- Default content will be loaded here -->
        </div>

      </div>
    </div>
  </div>

  <?php require __DIR__ . '/app_footer.php'; ?>
