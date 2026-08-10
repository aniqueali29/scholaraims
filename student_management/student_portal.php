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
        <div class="card shadow-lg border-0 rounded-4 p-5 text-center" style="max-width: 500px;">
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
      <script>
         const savedTheme = localStorage.getItem('scholaraims_theme') || 'light';
         document.documentElement.setAttribute('data-theme', savedTheme);
      </script>
      <!-- plugins:css -->
      <link rel="stylesheet" href="assets/vendors/feather/feather.css">
      <link rel="stylesheet" href="assets/vendors/ti-icons/css/themify-icons.css">
      <link rel="stylesheet" href="assets/vendors/css/vendor.bundle.base.css">
      <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
      <link rel="stylesheet" href="assets/vendors/mdi/css/materialdesignicons.min.css">
      <link rel="stylesheet" href="assets/css/style.css">
      <?php include '../includes/favicons.php'; ?>
      
      <!-- Google Fonts: Plus Jakarta Sans -->
      <link rel="preconnect" href="https://fonts.googleapis.com">
      <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
      <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap" rel="stylesheet">
      
      <style>
         /* ─── Design Tokens ──────────────────────────────────── */
         :root {
             --brand:        #4361ee;
             --brand-dark:   #3a0ca3;
             --brand-light:  #eef1fd;
             --sidebar-bg:   #1e2140;
             --sidebar-text: rgba(255,255,255,0.72);
             --sidebar-active: rgba(255,255,255,0.12);
             --sidebar-text-hover: #ffffff;
             --header-bg:    #1e2140;
             --header-border:rgba(255,255,255,0.08);
             --header-text:  rgba(255,255,255,0.85);
             --header-title: #ffffff;
             --nav-bg:       #ffffff;
             --body-bg:      #f4f6fb;
             --text-primary: #1a1d2e;
             --text-muted:   #6b7280;
             --radius-lg:    18px;
             --shadow-sm:    0 2px 12px rgba(0,0,0,0.06);
             --shadow-md:    0 8px 32px rgba(0,0,0,0.08);
         }
         [data-theme="light"] {
             --sidebar-bg:   #ffffff;
             --sidebar-text: #6b7280;
             --sidebar-active: #f4f6fb;
             --sidebar-text-hover: #4361ee;
             --header-bg:    #ffffff;
             --header-border:#e8eaf0;
             --header-text:  #6b7280;
             --header-title: #1a1d2e;
         }

         /* ─── Base ───────────────────────────────────────────── */
         *, *::before, *::after { box-sizing: border-box; }
         body {
             font-family: 'Plus Jakarta Sans', sans-serif !important;
             background: var(--body-bg) !important;
             color: var(--text-primary) !important;
             -webkit-font-smoothing: antialiased;
         }
         #content-area { min-height: 80vh; }
         .nav-link { cursor: pointer; }

         /* ─── Allow main panel / content to scroll ───────────── */
         html, body { height: 100%; overflow: hidden; }
         .container-scroller { height: 100vh; overflow: hidden; display: flex; flex-direction: column; }
         .page-body-wrapper { flex: 1; overflow: hidden; display: flex; flex-direction: row; }
         .main-panel { flex: 1; overflow-y: auto; overflow-x: hidden; }
         .content-wrapper { overflow: visible; }

         /* ─── Navbar ─── using theme variables ──────────── */
         .navbar,
         nav.navbar.fixed-top,
         .navbar.col-lg-12 {
             background: var(--header-bg) !important;
             box-shadow: 0 2px 16px rgba(0,0,0,0.05) !important;
             flex-wrap: nowrap !important;
             border-bottom: 1px solid var(--header-border) !important;
             transition: background 0.3s ease, border-color 0.3s ease;
         }
         .navbar .navbar-brand-wrapper,
         nav.navbar .navbar-brand-wrapper {
             background: var(--header-bg) !important;
             flex-shrink: 0 !important;
             transition: background 0.3s ease, border-color 0.3s ease;
         }
         .navbar .navbar-menu-wrapper,
         nav.navbar .navbar-menu-wrapper {
             background: var(--header-bg) !important;
             flex-shrink: 1 !important;
             min-width: 0 !important;
             transition: background 0.3s ease;
         }
         /* Text inside navbar */
         .navbar .navbar-menu-wrapper .nav-link,
         .navbar .navbar-menu-wrapper p,
         .navbar .navbar-menu-wrapper span,
         .navbar .navbar-menu-wrapper small,
         .navbar .navbar-menu-wrapper .navbar-toggler,
         .navbar .navbar-toggler .icon-menu,
         .navbar .icon-menu {
             color: var(--header-text) !important;
         }

         /* Profile name + class */
         .navbar .navbar-menu-wrapper .fw-bold { color: var(--header-title) !important; }
         .navbar .navbar-menu-wrapper small    { color: var(--header-text) !important; }
             .navbar .navbar-brand-wrapper .navbar-brand img {
              height: 48px !important;
              width: auto !important;
              max-width: 100% !important;
              object-fit: contain !important;
              margin: 0 auto !important;
          }
          .navbar .navbar-brand-wrapper .brand-logo-mini {
              display: none; /* Hidden by default */
              text-align: center;
              width: 100%;
          }
          .navbar .navbar-brand-wrapper .brand-logo-mini img {
              width: 40px !important;
              height: auto !important;
              margin: 0 auto !important;
          }
          /* Centering for icon-only mode */
          .sidebar-icon-only .navbar .navbar-brand-wrapper .brand-logo { display: none !important; }
          .sidebar-icon-only .navbar .navbar-brand-wrapper .brand-logo-mini {
              display: flex !important;
              align-items: center;
              justify-content: center;
              width: 100% !important;
          }

          @media (max-width: 991px) {
              .navbar .navbar-brand-wrapper .brand-logo { display: none !important; }
              .navbar .navbar-brand-wrapper .brand-logo-mini {
                  display: flex !important;
                  align-items: center;
                  justify-content: center;
                  width: 100% !important;
              }
              .navbar .navbar-brand-wrapper .brand-logo-mini img {
                  width: 36px !important;
                  height: 36px !important;
                  max-width: 36px !important;
                  max-height: 36px !important;
                  object-fit: contain !important;
                  margin: 0 auto !important;
              }
              .navbar .navbar-brand-wrapper { width: 70px !important; }
          }
         /* ─── Sidebar ────────────────────────────────────────── */
         .sidebar {
             background: var(--sidebar-bg) !important;
             width: 200px;
             padding: 4px 8px !important;
             border-right: none !important;
             transition: width 0.25s ease, background 0.25s ease;
         }
         .main-panel {
             background: var(--body-bg) !important;
             width: calc(100% - 220px);
             transition: width 0.25s ease;
         }

         /* Override for icon-only state */
         .sidebar-icon-only .sidebar {
             width: 70px !important;
         }
         .sidebar-icon-only .main-panel {
             width: calc(100% - 70px) !important;
         }
         .sidebar .nav:not(.sub-menu) {
             margin-top: 0.35rem !important;
             margin-left: 0 !important;
             margin-right: 0 !important;
             padding-left: 0 !important;
             padding-right: 0 !important;
         }
         .sidebar .nav:not(.sub-menu) > .nav-item {
             margin-top: 0 !important;
         }
         .sidebar .nav .nav-item .nav-link {
             color: var(--sidebar-text) !important;
             padding: 9px 12px !important;
             border-radius: 10px !important;
             height: auto !important;
             margin-bottom: 6px;
             transition: background 0.18s, color 0.18s;
         }
         .sidebar .nav .nav-item .nav-link:hover {
             background: var(--sidebar-active) !important;
             color: var(--sidebar-text-hover) !important;
         }
         .sidebar .nav .nav-item .nav-link:hover .menu-title,
         .sidebar .nav .nav-item .nav-link:hover i.menu-icon {
             color: var(--sidebar-text-hover) !important;
         }
         .sidebar .nav .nav-item.active > .nav-link,
         .sidebar .nav .nav-item.active > .nav-link:hover {
             background: var(--brand) !important;
             color: #fff !important;
         }
         .sidebar .nav .nav-item.active > .nav-link .menu-title,
         .sidebar .nav .nav-item.active > .nav-link i.menu-icon,
         .sidebar .nav .nav-item.active > .nav-link:hover .menu-title,
         .sidebar .nav .nav-item.active > .nav-link:hover i.menu-icon {
             color: #fff !important;
         }
         .sidebar .nav .nav-item .nav-link i.menu-icon {
             font-size: 1rem !important;
             margin-right: 10px !important;
             width: 18px !important;
             text-align: center !important;
             opacity: 0.85;
         }
         .sidebar .nav .nav-item .nav-link .menu-title {
             font-size: 0.84rem !important;
             font-weight: 500 !important;
             letter-spacing: 0.01em;
         }

         @media (max-width: 991px) {
             .sidebar  { width: 230px !important; }
             .main-panel { width: 100% !important; }
         }

         /* ─── Sidebar: Collapsed / Icon-Only Mode ────────────── */
         .sidebar-icon-only .sidebar .nav .nav-item, 
         .sidebar-icon-only .sidebar .nav .nav-item.hover-open {
             background: transparent !important;
         }
         .sidebar-icon-only .sidebar .nav .nav-item:hover > .nav-link,
         .sidebar-icon-only .sidebar .nav .nav-item.active > .nav-link {
             background: var(--brand) !important;
             color: #fff !important;
         }
         .sidebar-icon-only .sidebar .nav .nav-item .nav-link i.menu-icon {
             color: var(--sidebar-text) !important;
         }
         .sidebar-icon-only .sidebar .nav .nav-item.active .nav-link i.menu-icon,
         .sidebar-icon-only .sidebar .nav .nav-item:hover .nav-link i.menu-icon {
             color: #fff !important;
         }
         /* Tooltip/hover label on collapsed items */
         .sidebar-icon-only .sidebar .nav .nav-item:hover .nav-link .menu-title {
             background: var(--sidebar-bg) !important;
             color: var(--sidebar-text-hover) !important;
             border-radius: 0 8px 8px 0 !important;
             border: 1px solid var(--header-border) !important;
             border-left: 0 !important;
         }

         /* Custom Webkit Scrollbars for Tables & App */
         ::-webkit-scrollbar {
             width: 8px;
             height: 8px;
         }
         ::-webkit-scrollbar-track {
             background: var(--body-bg) !important; 
         }
         ::-webkit-scrollbar-thumb {
             background: #cbd5e1; 
             border-radius: 4px;
         }
         ::-webkit-scrollbar-thumb:hover {
             background: #94a3b8; 
         }
         [data-theme="dark"] ::-webkit-scrollbar-thumb {
             background: #475569; 
         }
         [data-theme="dark"] ::-webkit-scrollbar-thumb:hover {
             background: #64748b; 
         }

      </style>
   </head>
   <body>
      <script>
         if (localStorage.getItem('sidebar_collapsed') === 'true') {
             document.body.classList.add('sidebar-icon-only');
         }
      </script>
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
                     <button id="theme-toggle" class="nav-link border-0 bg-transparent text-center px-3" title="Toggle Light/Dark Mode" style="font-size: 1.25rem;">
                          <i class="fas fa-sun" id="theme-icon"></i>
                     </button>
                  </li>
                  <li class="nav-item nav-profile dropdown">
                     <a class="nav-link dropdown-toggle d-flex align-items-center" href="javascript:void(0)" data-bs-toggle="dropdown" id="profileDropdown">
                        <div class="me-3 d-none d-lg-block text-end">
                           <p class="mb-0 fw-bold line-height-1 text-dark"><?php echo $studentName; ?></p>
                           <small class="text-muted">
                               <?php echo $className; ?><?php echo !empty($sectionName) ? ' ('.$sectionName.')' : ''; ?>
                               <?php echo !empty($techName) ? ' • '.$techName : ''; ?>
                           </small>
                        </div>
                        <img src="<?php echo htmlspecialchars($profilePic); ?>" style="width: 35px; height: 35px;" class="rounded-circle shadow-sm" alt="profile" />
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
      
      <!-- QR Scanner Library (Global) -->
      <!-- QR Scanner Library removed (Issue 4.8) - Loaded dynamically in student_scan.php if needed -->
      <!-- <script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js"></script> -->
      
      <script>
      // Handle dynamic logout to preserve hash
      // Issue 4.9: Correct Logout
      function handleLogout() {
          window.location.href = '<?php echo getAppBaseUrl(); ?>logout';
      }

      // Issue 4.5: Secure Module Whitelist
      const ALLOWED_MODULES = [
          'student_overview.php',
          'student_subjects_view.php',
          'student_timetables.php',
          'student_attendance.php',
          'student_fees_view.php',
          'student_scan.php',
          'student_performance.php',
          'student_homework.php',
          'student_quizzes.php',
          'student_quiz_review.php',
          'student_announcements.php',
          'student_online_classes.php',
          'student_library.php',
          'student_profile.php'
      ];

      const HASH_MAP = {
          'overview': 'student_overview.php',
          'subjects': 'student_subjects_view.php',
          'timetable': 'student_timetables.php',
          'attendance': 'student_attendance.php',
          'fees': 'student_fees_view.php',
          'scan': 'student_scan.php',
          'performance': 'student_performance.php',
          'homework': 'student_homework.php',
          'quizzes': 'student_quizzes.php',
          'quiz_review': 'student_quiz_review.php',
          'announcements': 'student_announcements.php',
          'online_classes': 'student_online_classes.php',
          'library': 'student_library.php',
          'profile': 'student_profile.php'
      };

      // Handle hash-based navigation
      function handleHashChange() {
          let rawHash = window.location.hash.substring(1);
          if (!rawHash) rawHash = 'overview';

          const paramPos = rawHash.indexOf('?');
          let hashName = paramPos !== -1 ? rawHash.substring(0, paramPos) : rawHash;
          const queryStr = paramPos !== -1 ? rawHash.substring(paramPos) : '';

          // Normalize legacy hashes (e.g., student_announcements or student_announcements.php)
          if (hashName.startsWith('student_')) {
              hashName = hashName.substring(8);
          }
          if (hashName.endsWith('.php')) {
              hashName = hashName.slice(0, -4);
          }
          if (hashName.endsWith('_view')) {
              hashName = hashName.slice(0, -5);
          }

          let targetFile = HASH_MAP[hashName] || (hashName + '.php');
          const moduleOnly = targetFile.split('?')[0];

          if (ALLOWED_MODULES.includes(moduleOnly)) {
              const moduleLink = document.querySelector(`a[href="#${hashName}"]`) || document.querySelector(`a[href="#student_${hashName}"]`);
              
              // Clean URL in browser address bar: /scholaraims/portal#announcements
              let pathname = window.location.pathname;
              let appBase = '/scholaraims';
              let smIdx = pathname.indexOf('/student_management');
              if (smIdx !== -1) {
                  appBase = pathname.substring(0, smIdx);
              } else {
                  let pParts = pathname.split('/').filter(Boolean);
                  if (pParts.length > 0) {
                      appBase = '/' + pParts[0];
                  }
              }
              if (appBase === '/' || !appBase) appBase = '';
              let cleanBasePath = appBase + '/portal';
              
              history.replaceState(null, '', cleanBasePath + '#' + hashName + queryStr);
              loadModuleContent(targetFile + queryStr, moduleLink);
          } else {
              console.warn('Blocked unauthorized module load attempt:', rawHash);
          }
      }

      // Listen for hash changes
      window.addEventListener('hashchange', handleHashChange);
      
      // Load initial module on page load
      document.addEventListener("DOMContentLoaded", handleHashChange);

      // Prevent full page reload on hash link clicks (e.g. sidebar navigation)
      document.addEventListener('click', function(e) {
          const hashLink = e.target.closest('a[href^="#"]');
          if (hashLink) {
              const href = hashLink.getAttribute('href');
              if (href && href.length > 1 && !href.startsWith('#!')) {
                  e.preventDefault();
                  const hash = href.substring(1);
                  if (window.location.hash === '#' + hash) {
                      handleHashChange();
                  } else {
                      window.location.hash = hash;
                  }
              }
          }
      });

      const triggerLogout = function(e) {
           e.preventDefault();
           if (typeof handleLogout === 'function') handleLogout();
       };
       document.getElementById('btnSidebarLogout')?.addEventListener('click', triggerLogout);
       document.getElementById('btnHeaderLogout')?.addEventListener('click', triggerLogout);

      function loadModule(url, element = null) {
          let cleanHash = url;
          if (cleanHash.startsWith('#')) cleanHash = cleanHash.substring(1);
          if (cleanHash.startsWith('student_')) cleanHash = cleanHash.substring(8);
          if (cleanHash.endsWith('.php')) cleanHash = cleanHash.slice(0, -4);
          if (cleanHash.endsWith('_view')) cleanHash = cleanHash.slice(0, -5);
          window.location.hash = cleanHash;
      }

      function loadModuleContent(moduleUrl, element) {
          const contentArea = document.getElementById('content-area');
          
          // Update Sidebar Active State
          document.querySelectorAll('.sidebar .nav-item').forEach(li => li.classList.remove('active'));
          if(element && element.parentElement) {
              element.parentElement.classList.add('active');
          }

          // Auto-close sidebar on mobile after selection
          if (window.innerWidth < 992) {
              const sidebar = document.getElementById('sidebar');
              if (sidebar && sidebar.classList.contains('active')) {
                  sidebar.classList.remove('active');
                  // Some templates use a toggler button that needs reset
                  const toggler = document.querySelector('.navbar-toggler-right');
                  if(toggler && !toggler.classList.contains('collapsed')) {
                       // toggler.click(); // Avoid triggering click as it might reopen
                  }
              }
              // Force remove 'active' from sidebar-offcanvas if present
               document.querySelector('.sidebar-offcanvas').classList.remove('active');
          }

          // Show Loading
          contentArea.innerHTML = '<div class="d-flex justify-content-center align-items-center h-100" style="min-height: 400px;"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>';

          // Fetch Content with Cache Buster - target physical student_management/ path
          let fetchTarget = moduleUrl;
          if (!fetchTarget.startsWith('student_management/') && !fetchTarget.startsWith('/scholaraims/student_management/')) {
              fetchTarget = '/scholaraims/student_management/' + fetchTarget;
          }
          const cacheBuster = '&_t=' + Date.now();
          fetch(fetchTarget + (fetchTarget.includes('?') ? '&' : '?') + 'ajax=1' + cacheBuster, { method: 'GET' })
              .then(response => {
                  if (!response.ok) throw new Error("Network response was not ok");
                  return response.text();
              })
              .then(html => {
                  // Safety Check: If response is JSON, we likely got a data response instead of UI
                  if (html.trim().startsWith('{')) {
                      try {
                          const data = JSON.parse(html);
                          if (data.status) {
                             console.warn("Received JSON instead of HTML. Retrying load...");
                             // Avoid infinite loops - only retry if not already retrying
                             if (!moduleUrl.includes('_retry=')) {
                                 setTimeout(() => loadModule(moduleUrl + (moduleUrl.includes('?') ? '&' : '?') + '_retry=1', element), 400);
                                 return;
                             }
                          }
                      } catch(e) { }
                  }
                  
                  // Check if the response is actually the login page (happens on session timeout)
                  if (typeof html === 'string' && (html.includes('id="togglePassword"') || html.includes('name="email"') && html.includes('name="password"'))) {
                      console.warn("Session expired. Redirecting...");
                      window.location.reload();
                      return;
                  }

                  contentArea.innerHTML = html;
                  // Re-initialize plugins if needed (e.g., DataTables, Charts) here
                  executeScripts(contentArea);
              })
              .catch(error => {
                  console.error('Error loading module:', error);
                  contentArea.innerHTML = '<div class="alert alert-danger">Error loading content. Please try again later or Reload the page.</div>';
              });
      }
      
      // Helper to execute scripts in injected HTML
      // Theme Toggle Logic
      const themeToggle = document.getElementById('theme-toggle');
      const themeIcon = document.getElementById('theme-icon');
      
      let currentTheme = localStorage.getItem('scholaraims_theme') || 'light';
      document.documentElement.setAttribute('data-theme', currentTheme);
      updateThemeIcon(currentTheme);

      if (themeToggle) {
          themeToggle.addEventListener('click', () => {
              currentTheme = currentTheme === 'dark' ? 'light' : 'dark';
              document.documentElement.setAttribute('data-theme', currentTheme);
              localStorage.setItem('scholaraims_theme', currentTheme);
              updateThemeIcon(currentTheme);
          });
      }

      function updateThemeIcon(theme) {
          if (theme === 'light') {
              themeIcon.className = 'fas fa-moon';
          } else {
              themeIcon.className = 'fas fa-sun';
          }
      }

      function executeScripts(container) {
          const scripts = container.querySelectorAll("script");
          const nonce = document.querySelector('script[nonce]')?.getAttribute('nonce') || '';
          scripts.forEach((script) => {
              const newScript = document.createElement("script");
              if (nonce) newScript.setAttribute('nonce', nonce);
              if (script.src) {
                  newScript.src = script.src;
                  newScript.async = true;
              } else {
                  // Wrap in IIFE/Block to prevent 'Identifier has already been declared' errors with let/const
                  newScript.textContent = '{' + script.textContent + '}';
              }
              document.body.appendChild(newScript);
          });
      }

      // Sidebar Collapse Persistence
      const sidebarToggler = document.querySelector('[data-toggle="minimize"]');
      if (sidebarToggler) {
          sidebarToggler.addEventListener('click', () => {
              // Defer so that Skydash template.js can toggle the class first
              setTimeout(() => {
                  localStorage.setItem('sidebar_collapsed', document.body.classList.contains('sidebar-icon-only'));
              }, 50);
          });
      }
      </script>
   </body>
</html>
