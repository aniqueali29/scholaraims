<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/StudentPortalService.php');

// 1. Enforce License & Login
LicenseHelper::enforce();

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// 2. Access Control: Students Only (or demo session preview)
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'student' && (!isset($_SESSION['is_demo']) || $_SESSION['is_demo'] !== true))) {
    die("Access Denied. Students only.");
}

// 3. Check Institution Approval
$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    $message = $check['message'] ?? 'Institution Not Available';
    include __DIR__ . '/views/student_portal/restricted.php';
    exit;
}
$institution = $check['institution'];
$institution_id = (int)$institution['id'];

// 4. Identify Student & Resolve Profile
$student_id = getStudentIdForSession($conn);
$portalService = new StudentPortalService($conn, $institution_id, (int)($institution['active_session_id'] ?? -1), (int)$student_id);

$student = $student_id ? $portalService->getStudentProfile($student_id) : null;
$studentName = $student['name'] ?? 'Student';
$className   = $student['class_name'] ?? '';
$sectionName = $student['section'] ?? '';
$techName    = $student['technology_name'] ?? '';

// 5. Resolve User Email & Avatar
$u_email = $_SESSION['email'] ?? null;
if (!$u_email && isset($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];
    $u_stmt = $conn->prepare("SELECT email FROM users WHERE id = ?");
    if ($u_stmt) {
        $u_stmt->bind_param("i", $uid);
        $u_stmt->execute();
        $u_stmt->bind_result($db_email);
        if ($u_stmt->fetch()) {
            $u_email = $db_email;
            $_SESSION['email'] = $db_email;
        }
        $u_stmt->close();
    }
}
$profilePic = $portalService->getStudentAvatarUrl($student, $u_email, (int)$_SESSION['user_id']);

// 6. Resolve Branding Logos
$base_url = str_replace('/student_management/student_portal.php', '', $_SERVER['SCRIPT_NAME']);
$logoPath = $base_url . '/student_management/assets/img/scholaraims_logo.png';
$miniLogoPath = $base_url . '/student_management/assets/img/scholaraims_favicon.png';

if (!empty($institution['logo_path']) && file_exists(__DIR__ . '/../' . $institution['logo_path'])) {
    $logoPath = $base_url . '/' . $institution['logo_path'];
}
if (!empty($institution['logo_small_path']) && file_exists(__DIR__ . '/../' . $institution['logo_small_path'])) {
    $miniLogoPath = $base_url . '/' . $institution['logo_small_path'];
} elseif (!empty($institution['favicon_path']) && file_exists(__DIR__ . '/../' . $institution['favicon_path'])) {
    $miniLogoPath = $base_url . '/' . $institution['favicon_path'];
}
?>
<!DOCTYPE html>
<html lang="en">
   <head>
      <base href="<?php echo htmlspecialchars(rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/'); ?>">
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
      <title>Student Portal - <?php echo htmlspecialchars($institution['institution_name'] ?? 'ScholarAIMS'); ?></title>
      
      <!-- Theme Initialization (prevents FOUC) -->
      <script src="assets/js/student_portal_theme_boot.js?v=<?php echo file_exists(__DIR__ . '/assets/js/student_portal_theme_boot.js') ? filemtime(__DIR__ . '/assets/js/student_portal_theme_boot.js') : time(); ?>"></script>
      
      <!-- plugins:css -->
      <link rel="stylesheet" href="assets/vendors/feather/feather.css">
      <link rel="stylesheet" href="assets/vendors/ti-icons/css/themify-icons.css">
      <link rel="stylesheet" href="assets/vendors/css/vendor.bundle.base.css">
      <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
      <link rel="stylesheet" href="assets/vendors/mdi/css/materialdesignicons.min.css">
      <link rel="stylesheet" href="assets/css/style.css">
      <link rel="stylesheet" href="assets/css/student_overview.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_overview.css') ? filemtime(__DIR__ . '/assets/css/student_overview.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_timetables.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_timetables.css') ? filemtime(__DIR__ . '/assets/css/student_timetables.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_attendance.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_attendance.css') ? filemtime(__DIR__ . '/assets/css/student_attendance.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_fees.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_fees.css') ? filemtime(__DIR__ . '/assets/css/student_fees.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_homework.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_homework.css') ? filemtime(__DIR__ . '/assets/css/student_homework.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_quizzes.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_quizzes.css') ? filemtime(__DIR__ . '/assets/css/student_quizzes.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_library.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_library.css') ? filemtime(__DIR__ . '/assets/css/student_library.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_online_classes.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_online_classes.css') ? filemtime(__DIR__ . '/assets/css/student_online_classes.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_announcements.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_announcements.css') ? filemtime(__DIR__ . '/assets/css/student_announcements.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_subjects.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_subjects.css') ? filemtime(__DIR__ . '/assets/css/student_subjects.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_profile.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_profile.css') ? filemtime(__DIR__ . '/assets/css/student_profile.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_quiz_review.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_quiz_review.css') ? filemtime(__DIR__ . '/assets/css/student_quiz_review.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_scan.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_scan.css') ? filemtime(__DIR__ . '/assets/css/student_scan.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_performance.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_performance.css') ? filemtime(__DIR__ . '/assets/css/student_performance.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_performance_view.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_performance_view.css') ? filemtime(__DIR__ . '/assets/css/student_performance_view.css') : time(); ?>">
      <link rel="stylesheet" href="assets/css/student_portal_shell.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_portal_shell.css') ? filemtime(__DIR__ . '/assets/css/student_portal_shell.css') : time(); ?>">
      <?php include '../includes/favicons.php'; ?>
      
      <!-- Google Fonts: Plus Jakarta Sans -->
      <link rel="preconnect" href="https://fonts.googleapis.com">
      <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
      <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap" rel="stylesheet">
   </head>
   <body data-logout-url="<?php echo htmlspecialchars(getAppBaseUrl() . 'logout', ENT_QUOTES); ?>">
      <script src="assets/js/student_portal_body_boot.js?v=<?php echo file_exists(__DIR__ . '/assets/js/student_portal_body_boot.js') ? filemtime(__DIR__ . '/assets/js/student_portal_body_boot.js') : time(); ?>"></script>
      <?php include '../includes/layout/loader.php'; ?>
      <?php include '../includes/toast_notifications.php'; ?>

      <div class="container-scroller">
         <?php include __DIR__ . '/views/student_portal/navbar.php'; ?>

         <div class="container-fluid page-body-wrapper">
            <?php include __DIR__ . '/views/student_portal/sidebar.php'; ?>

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
      <script src="assets/js/template.js?v=<?php echo time(); ?>"></script>
      <script src="assets/js/settings.js"></script>
      <script src="assets/js/todolist.js"></script>
      <script src="assets/js/jquery.cookie.js" type="text/javascript"></script>
      <script src="assets/js/student_portal_shell.js?v=<?php echo file_exists(__DIR__ . '/assets/js/student_portal_shell.js') ? filemtime(__DIR__ . '/assets/js/student_portal_shell.js') : time(); ?>"></script>
   </body>
</html>
