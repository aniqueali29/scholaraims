<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');

// ENFORCE LICENSE
LicenseHelper::enforce();

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// ACCESS CONTROL: Allow Students Only
// Demo sessions can access after switching to student role
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'student' && (!isset($_SESSION['is_demo']) || $_SESSION['is_demo'] !== true))) {
    die("Access Denied. Students only.");
}

// CHECK INSTITUTION APPROVAL
$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Access Restricted - Students Portal</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    </head>
    <body class="bg-light d-flex align-items-center justify-content-center vh-100">
        <div class="card shadow-lg border-0 rounded-4 p-5 text-center portal-restricted-card">
            <div class="mb-4 text-warning">
                <i class="fas fa-exclamation-triangle fa-4x"></i>
            </div>
            <h2 class="fw-bold mb-3">Institution Not Available</h2>
            <p class="text-muted mb-4 fs-5">
                <?php echo $check['message']; ?>
            </p>
            <div class="d-grid gap-2">
                <a href="../auth/logout.php" class="btn btn-primary rounded-pill py-2">
                    <i class="fas fa-sign-out-alt me-2"></i>Logout
                </a>
            </div>
        </div>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    </body>
    </html>
    <?php
    exit;
}
$institution = $check['institution'];

require_once('../includes/student_security_helpers.php');

$student_id = getStudentIdForSession($conn);

$studentName = 'Student';
$className = '';
if ($student_id) {
    $stmt = $conn->prepare("
        SELECT s.name, s.email, s.roll_no, s.class_name, s.section, s.student_image, t.name as technology_name 
        FROM students s 
        LEFT JOIN technologies t ON s.technology_id = t.id 
        WHERE s.id = ?");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    if ($student = $stmt->get_result()->fetch_assoc()) {
        $studentName = htmlspecialchars($student['name'] ?? 'Student');
        $className = htmlspecialchars($student['class_name'] ?? '');
        $sectionName = htmlspecialchars($student['section'] ?? '');
        $techName = htmlspecialchars($student['technology_name'] ?? '');
    }
    $stmt->close();
}

$profilePic = ''; // Initialize
$u_email = $_SESSION['email'] ?? null;
if (!$u_email && isset($_SESSION['user_id'])) {
    $uid = $_SESSION['user_id'];
    $u_stmt = $conn->prepare("SELECT email FROM users WHERE id = ?");
    $u_stmt->bind_param("i", $uid);
    $u_stmt->execute();
    $u_stmt->bind_result($db_email);
    if ($u_stmt->fetch()) {
        $u_email = $db_email;
        $_SESSION['email'] = $db_email;
    }
    $u_stmt->close();
}

// 1. Check for personal avatar first
if ($u_email) {
    $email_hash = md5($u_email);
    $upload_dir_abs = __DIR__ . '/../uploads/avatars/';
    $allowed_exts = ['jpg', 'jpeg', 'png', 'gif'];
    $files = glob($upload_dir_abs . $email_hash . '.*'); 
    if ($files && count($files) > 0) {
        foreach ($files as $file) {
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (in_array($ext, $allowed_exts)) {
                 if (@getimagesize($file)) {
                     $avatar_filename = basename($file);
                     $mtime = filemtime($file); 
                     $profilePic = '../uploads/avatars/' . $avatar_filename . '?v=' . $mtime;
                     break;
                 }
            }
        }
    }
}

// 1.5 Fallback to Student Table Image
if (empty($profilePic) && !empty($student['student_image']) && $student['student_image'] !== 'placeholder.png') {
    $candidate = '../registration-portal/uploads/' . $student['student_image'];
    if (file_exists($candidate)) {
        $profilePic = 'api/view_attachment.php?file=' . urlencode($student['student_image']);
    }
}

// 2. Default Student Avatar Fallback
if (empty($profilePic)) {
    $profilePic = 'assets/img/student_default.png';
}

$planType = $institution['plan_type'] ?? 'free';
$isPaidPlan = true; 

$base_url = str_replace('/student_management/student_portal.php', '', $_SERVER['SCRIPT_NAME']);
$fallbackLogo = $base_url . '/student_management/assets/img/scholaraims_logo.png';
$fallbackFavicon = $base_url . '/student_management/assets/img/scholaraims_favicon.png';
$logoPath = $fallbackLogo;
$miniLogoPath = $fallbackFavicon;

if (!empty($institution['logo_path'])) {
    $candidatePath = __DIR__ . '/../' . $institution['logo_path'];
    if (file_exists($candidatePath)) {
        $logoPath = $base_url . '/' . $institution['logo_path'];
    }
}

if (!empty($institution['logo_small_path'])) {
    $candidateSmall = __DIR__ . '/../' . $institution['logo_small_path'];
    if (file_exists($candidateSmall)) {
        $miniLogoPath = $base_url . '/' . $institution['logo_small_path'];
    }
} elseif (!empty($institution['favicon_path'])) {
    $candidateFav = __DIR__ . '/../' . $institution['favicon_path'];
    if (file_exists($candidateFav)) {
        $miniLogoPath = $base_url . '/' . $institution['favicon_path'];
    }
}

?>
<!DOCTYPE html>
<html lang="en">
   <head>
      <base href="<?php echo htmlspecialchars(rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/'); ?>">
      <!-- Required meta tags -->
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
      <title>Student Portal - <?php echo $institution['institution_name']; ?></title>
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
         <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
            <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
               <a class="navbar-brand brand-logo p-0" href="student_portal.php"><img src="<?php echo htmlspecialchars($logoPath); ?>" alt="logo" /></a>
               <a class="navbar-brand brand-logo-mini p-0" href="student_portal.php"><img src="<?php echo htmlspecialchars($miniLogoPath); ?>" alt="logo" /></a>
            </div>
            <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
               <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
               <span class="icon-menu"></span>
               </button>

                <ul class="navbar-nav navbar-nav-right align-items-center">
                  <li class="nav-item">
                     <button id="theme-toggle" class="nav-link border-0 bg-transparent text-center px-3 portal-theme-toggle" title="Toggle Light/Dark Mode">
                          <i class="fas fa-sun" id="theme-icon"></i>
                     </button>
                  </li>
                  <li class="nav-item nav-profile dropdown">
                     <a class="nav-link dropdown-toggle d-flex align-items-center" href="javascript:void(0)" data-bs-toggle="dropdown" id="profileDropdown">
                        <div class="me-3 d-none d-lg-block text-end">
                           <p class="mb-0 fw-bold line-height-1 text-dark"><?php echo $studentName; ?></p>
                           <small class="text-muted">
                               <?php echo $className; ?><?php echo !empty($sectionName) ? ' ('.$sectionName.')' : ''; ?>
                               <?php echo !empty($techName) ? ' â€¢ '.$techName : ''; ?>
                           </small>
                        </div>
                        <img src="<?php echo htmlspecialchars($profilePic); ?>" class="rounded-circle shadow-sm portal-profile-image" alt="profile" />
                     </a>
                     <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">
                        <a class="dropdown-item" href="#student_profile.php">
                        <i class="ti-settings text-primary"></i> My Profile </a>
                        <a class="dropdown-item" id="btnHeaderLogout" href="javascript:void(0)">
                        <i class="ti-power-off text-primary"></i> Logout </a>
                     </div>
                  </li>
               </ul>
               <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
               <span class="icon-menu"></span>
               </button>
            </div>
         </nav>
         <!-- partial -->
         <div class="container-fluid page-body-wrapper">
            <!-- partial:partials/_sidebar.html -->
            <nav class="sidebar sidebar-offcanvas" id="sidebar">
               <ul class="nav">
                  <li class="nav-item active">
                     <a class="nav-link" href="#overview">
                     <i class="icon-grid menu-icon"></i>
                     <span class="menu-title">Dashboard</span>
                     </a>
                  </li>
                  <li class="nav-item">
                     <a class="nav-link" href="#subjects">
                     <i class="icon-book menu-icon"></i>
                     <span class="menu-title">My Subjects</span>
                     </a>
                  </li>
                  <li class="nav-item">
                     <a class="nav-link" href="#timetable">
                     <i class="ti-calendar menu-icon"></i>
                     <span class="menu-title">Timetable</span>
                     </a>
                  </li>
                  <li class="nav-item">
                     <a class="nav-link" href="#attendance">
                     <i class="icon-clock menu-icon"></i>
                     <span class="menu-title">Attendance</span>
                     </a>
                  </li>
                  <li class="nav-item">
                     <a class="nav-link" href="#fees">
                     <i class="ti-wallet menu-icon"></i>
                     <span class="menu-title">My Fees</span>
                     </a>
                  </li>
                  <li class="nav-item">
                     <a class="nav-link" href="#scan">
                     <i class="icon-camera menu-icon"></i>
                     <span class="menu-title">Scan QR</span>
                     </a>
                  </li>
                  <li class="nav-item">
                     <a class="nav-link" href="#performance">
                     <i class="icon-bar-graph menu-icon"></i>
                     <span class="menu-title">Performance</span>
                     </a>
                  </li>
                  <li class="nav-item">
                     <a class="nav-link" href="#homework">
                     <i class="icon-briefcase menu-icon"></i>
                     <span class="menu-title">Homework</span>
                     </a>
                  </li>
                  <li class="nav-item">
                     <a class="nav-link" href="#quizzes">
                     <i class="icon-clipboard menu-icon"></i>
                     <span class="menu-title">Quizzes</span>
                     </a>
                  </li>
                  <?php if (isModuleEnabled('library', $institution)): ?>
                  <li class="nav-item">
                     <a class="nav-link" href="#library">
                     <i class="icon-paper menu-icon"></i>
                     <span class="menu-title">Library</span>
                     </a>
                  </li>
                  <?php endif; ?>
                  <li class="nav-item">
                     <a class="nav-link" href="#online_classes">
                     <i class="icon-video menu-icon"></i>
                     <span class="menu-title">Online Classes</span>
                     </a>
                  </li>
                  <li class="nav-item">
                     <a class="nav-link" href="#announcements">
                     <i class="icon-bell menu-icon"></i>
                     <span class="menu-title">Announcements</span>
                     </a>
                  </li>
                  <li class="nav-item">
                     <a class="nav-link" href="#profile">
                     <i class="icon-head menu-icon"></i>
                     <span class="menu-title">My Profile</span>
                     </a>
                  </li>
                  <li class="nav-item">
                     <a class="nav-link" id="btnSidebarLogout" href="javascript:void(0)">
                     <i class="ti-power-off menu-icon text-danger"></i>
                     <span class="menu-title text-danger">Logout</span>
                     </a>
                  </li>
               </ul>
            </nav>
            <!-- partial -->
            <div class="main-panel">
               <div class="content-wrapper" id="content-area">
                  <!-- Content loads here via AJAX -->
                  <div class="d-flex justify-content-center align-items-center h-100">
                      <div class="spinner-border text-primary" role="status">
                          <span class="visually-hidden">Loading...</span>
                      </div>
                  </div>
               </div>
               <!-- content-wrapper ends -->

            </div>
            <!-- main-panel ends -->
         </div>
         <!-- page-body-wrapper ends -->
      </div>
      <!-- container-scroller -->
      <!-- plugins:js -->
      <script src="assets/vendors/js/vendor.bundle.base.js"></script>
      <!-- endinject -->
      <!-- Plugin js for this page -->
      <script src="assets/vendors/chart.js/chart.umd.js"></script>
      <!-- End plugin js for this page -->
      <!-- inject:js -->
      <script src="assets/js/off-canvas.js"></script>
      <script src="assets/js/template.js?v=<?php echo time(); ?>"></script>
      <script src="assets/js/settings.js"></script>
      <script src="assets/js/todolist.js"></script>
      <!-- endinject -->
      <!-- Custom js for this page-->
      <script src="assets/js/jquery.cookie.js" type="text/javascript"></script>
      <!-- <script src="assets/js/dashboard.js"></script> --> <!-- Disabled default dashboard js to avoid conflicts --> 
      <!-- End custom js for this page-->
      
      <script src="assets/js/student_portal_shell.js?v=<?php echo file_exists(__DIR__ . '/assets/js/student_portal_shell.js') ? filemtime(__DIR__ . '/assets/js/student_portal_shell.js') : time(); ?>"></script>
      <!-- QR Scanner Library (Global) -->
      <!-- QR Scanner Library removed (Issue 4.8) - Loaded dynamically in student_scan.php if needed -->
      <!-- <script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js"></script> -->
   </body>
</html>


