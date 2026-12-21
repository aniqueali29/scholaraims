<?php
/**
 * ScholarAIMS - Student Portal Shell Layout
 * Extracted Presentation Layout Shell (Step 53)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
$isImpersonating = is_array($_SESSION['impersonation'] ?? null);
?>
<!DOCTYPE html>
<html lang="en">
   <head>
      <base href="<?php echo htmlspecialchars(getAppBaseUrl() . 'student_management/'); ?>">
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
      <title>Student Portal - <?php echo htmlspecialchars($institution['institution_name'] ?? 'ScholarAIMS'); ?></title>
      
      <!-- plugins:css -->
      <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
      <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
      <link rel="stylesheet" href="assets/vendors/feather/feather.css">
      <link rel="stylesheet" href="assets/vendors/ti-icons/css/themify-icons.css">
      <link rel="stylesheet" href="assets/vendors/css/vendor.bundle.base.css">
      <link rel="stylesheet" href="assets/vendors/mdi/css/materialdesignicons.min.css">
      <link rel="stylesheet" href="assets/css/style.css">
      <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
      <link rel="stylesheet" href="assets/css/student_portal_shell.css?v=<?= filemtime(__DIR__ . '/../../assets/css/student_portal_shell.css') ?>">
      <?php $portalLoaderCss = __DIR__ . '/../../assets/css/student_portal_loaders.css'; ?>
      <link rel="stylesheet" href="assets/css/student_portal_loaders.css?v=<?php echo htmlspecialchars(getAssetVersion() . '_' . (file_exists($portalLoaderCss) ? filemtime($portalLoaderCss) : '1'), ENT_QUOTES, 'UTF-8'); ?>">
      <link rel="stylesheet" href="assets/css/announcement_popup.css?v=<?php echo getAssetVersion(); ?>">
      <link rel="stylesheet" href="assets/css/impersonation.css?v=<?= filemtime(__DIR__ . '/../../assets/css/impersonation.css') ?>">
      <?php include __DIR__ . '/../../../includes/favicons.php'; ?>
      <link rel="stylesheet" href="assets/css/student_design.css?v=<?= filemtime(__DIR__ . '/../../assets/css/student_design.css') ?>">
   </head>
   <body class="<?php echo $isImpersonating ? 'sa-is-impersonating' : ''; ?>" data-logout-url="<?php echo htmlspecialchars(getAppBaseUrl() . 'logout', ENT_QUOTES); ?>" data-asset-version="<?php echo htmlspecialchars(getAssetVersion(), ENT_QUOTES); ?>" data-csrf-token="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES); ?>" data-portal-modules="<?php echo htmlspecialchars(implode(',', $enabledStudentPortalModules), ENT_QUOTES, 'UTF-8'); ?>">
      <script src="assets/js/student_portal_body_boot.js?v=<?php echo getAssetVersion(); ?>"></script>
      <?php include __DIR__ . '/../../../includes/layout/loader.php'; ?>
      <?php include __DIR__ . '/../../../includes/toast_notifications.php'; ?>

      <div class="container-scroller">
         <?php include __DIR__ . '/navbar.php'; ?>

         <div class="container-fluid page-body-wrapper">
            <?php include __DIR__ . '/sidebar.php'; ?>

            <div class="main-panel">
               <?php include __DIR__ . '/../shared/impersonation_banner.php'; ?>
               <div class="content-wrapper" id="content-area">
                  <!-- Content loads here via AJAX -->
                  <div class="d-flex justify-content-center align-items-center h-100">
                      <div class="spinner-border text-primary" role="status">
                          <span class="visually-hidden">Loading...</span>
                      </div>
                  </div>
               </div>
            </div>
         </div>
      </div>

      <?php if (!$isImpersonating): ?>
      <?php include __DIR__ . '/force_password_change_modal.php'; ?>
      <?php endif; ?>
      <?php include __DIR__ . '/self_service_password_modal.php'; ?>
      <?php if (empty($forcePasswordChange)): ?>
      <?php include __DIR__ . '/../shared/announcement_popup.php'; ?>
      <?php endif; ?>

      <!-- plugins:js -->
      <script src="assets/vendors/js/vendor.bundle.base.js"></script>
      <script src="assets/vendors/chart.js/chart.umd.js"></script>
      <script src="assets/js/off-canvas.js"></script>
      <script src="assets/js/template.js?v=<?php echo getAssetVersion(); ?>"></script>
      <script src="assets/js/settings.js"></script>
      <script src="assets/js/todolist.js"></script>
      <script src="assets/js/app_urls.js?v=<?php echo getAssetVersion(); ?>"></script>
      <script src="assets/js/app_shell.js?v=<?php echo getAssetVersion(); ?>"></script>
      <?php
      $studentPortalShellFile = __DIR__ . '/../../assets/js/student_portal_shell.js';
      $studentPortalShellVersion = getAssetVersion() . '_' . (file_exists($studentPortalShellFile) ? filemtime($studentPortalShellFile) : '1');
      ?>
      <script src="assets/js/student_portal_shell.js?v=<?php echo htmlspecialchars($studentPortalShellVersion, ENT_QUOTES, 'UTF-8'); ?>"></script>
      <?php if (empty($forcePasswordChange)): ?>
      <script src="assets/js/announcement_popup.js?v=<?php echo getAssetVersion(); ?>"></script>
      <?php endif; ?>
      <?php if (!empty($_SESSION['portal_toast']) && empty($forcePasswordChange)): ?>
      <script nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
      document.addEventListener('DOMContentLoaded', function() {
          if (typeof showToast === 'function') {
              showToast(<?php echo json_encode($_SESSION['portal_toast']['message']); ?>, <?php echo json_encode($_SESSION['portal_toast']['type']); ?>);
          }
      });
      </script>
      <?php unset($_SESSION['portal_toast']); endif; ?>
   </body>
</html>
