<?php
/**
 * ScholarAIMS - Student Portal Shell Layout
 * Extracted Presentation Layout Shell (Step 53)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!DOCTYPE html>
<html lang="en">
   <head>
      <base href="<?php echo htmlspecialchars(getAppBaseUrl() . 'student_management/'); ?>">
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
      <title>Student Portal - <?php echo htmlspecialchars($institution['institution_name'] ?? 'ScholarAIMS'); ?></title>
      
      <!-- Theme Initialization (prevents FOUC) -->
      <script src="assets/js/student_portal_theme_boot.js?v=<?php echo file_exists(__DIR__ . '/../../assets/js/student_portal_theme_boot.js') ? filemtime(__DIR__ . '/../../assets/js/student_portal_theme_boot.js') : time(); ?>"></script>
      
      <!-- plugins:css -->
      <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
      <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
      <link rel="stylesheet" href="assets/vendors/feather/feather.css">
      <link rel="stylesheet" href="assets/vendors/ti-icons/css/themify-icons.css">
      <link rel="stylesheet" href="assets/vendors/css/vendor.bundle.base.css">
      <link rel="stylesheet" href="assets/vendors/mdi/css/materialdesignicons.min.css">
      <link rel="stylesheet" href="assets/css/style.css">
      <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
      <link rel="stylesheet" href="assets/css/dashboard_home.css?v=<?php echo getAssetVersion(); ?>">
      <link rel="stylesheet" href="assets/css/student_overview.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_overview.css') ? filemtime(__DIR__ . '/../../assets/css/student_overview.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_timetables.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_timetables.css') ? filemtime(__DIR__ . '/../../assets/css/student_timetables.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_attendance.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_attendance.css') ? filemtime(__DIR__ . '/../../assets/css/student_attendance.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_fees.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_fees.css') ? filemtime(__DIR__ . '/../../assets/css/student_fees.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_homework.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_homework.css') ? filemtime(__DIR__ . '/../../assets/css/student_homework.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_quizzes.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_quizzes.css') ? filemtime(__DIR__ . '/../../assets/css/student_quizzes.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_library.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_library.css') ? filemtime(__DIR__ . '/../../assets/css/student_library.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_online_classes.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_online_classes.css') ? filemtime(__DIR__ . '/../../assets/css/student_online_classes.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_announcements.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_announcements.css') ? filemtime(__DIR__ . '/../../assets/css/student_announcements.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_subjects.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_subjects.css') ? filemtime(__DIR__ . '/../../assets/css/student_subjects.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_profile.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_profile.css') ? filemtime(__DIR__ . '/../../assets/css/student_profile.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_quiz_review.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_quiz_review.css') ? filemtime(__DIR__ . '/../../assets/css/student_quiz_review.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_scan.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_scan.css') ? filemtime(__DIR__ . '/../../assets/css/student_scan.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_performance.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_performance.css') ? filemtime(__DIR__ . '/../../assets/css/student_performance.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_performance_view.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_performance_view.css') ? filemtime(__DIR__ . '/../../assets/css/student_performance_view.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_portal_shell.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/student_portal_shell.css') ? filemtime(__DIR__ . '/../../assets/css/student_portal_shell.css') : time(); ?>">
      <?php include __DIR__ . '/../../../includes/favicons.php'; ?>
   </head>
   <body data-logout-url="<?php echo htmlspecialchars(getAppBaseUrl() . 'logout', ENT_QUOTES); ?>">
      <script src="assets/js/student_portal_body_boot.js?v=<?php echo file_exists(__DIR__ . '/../../assets/js/student_portal_body_boot.js') ? filemtime(__DIR__ . '/../../assets/js/student_portal_body_boot.js') : time(); ?>"></script>
      <?php include __DIR__ . '/../../../includes/layout/loader.php'; ?>
      <?php include __DIR__ . '/../../../includes/toast_notifications.php'; ?>

      <div class="container-scroller">
         <?php include __DIR__ . '/navbar.php'; ?>

         <div class="container-fluid page-body-wrapper">
            <?php include __DIR__ . '/sidebar.php'; ?>

            <div class="main-panel">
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

      <!-- plugins:js -->
      <script src="assets/vendors/js/vendor.bundle.base.js"></script>
      <script src="assets/vendors/chart.js/chart.umd.js"></script>
      <script src="assets/js/off-canvas.js"></script>
      <script src="assets/js/template.js?v=<?php echo getAssetVersion(); ?>"></script>
      <script src="assets/js/settings.js"></script>
      <script src="assets/js/todolist.js"></script>
      <script src="assets/js/jquery.cookie.js" type="text/javascript"></script>
      <script src="assets/js/app_urls.js?v=<?php echo getAssetVersion(); ?>"></script>
      <script src="assets/js/student_portal_shell.js?v=<?php echo file_exists(__DIR__ . '/../../assets/js/student_portal_shell.js') ? filemtime(__DIR__ . '/../../assets/js/student_portal_shell.js') : time(); ?>"></script>
   </body>
</html>
