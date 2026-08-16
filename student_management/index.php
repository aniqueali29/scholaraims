<?php
ob_start();
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');

// ENFORCE LICENSE
LicenseHelper::enforce();

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
  header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
  exit;
}

$transientKeys = ['activated', 'sync_license', 'sync'];
$hasTransientQuery = false;
foreach ($transientKeys as $key) {
  if (isset($_GET[$key])) {
    $hasTransientQuery = true;
    unset($_GET[$key]);
  }
}
if ($hasTransientQuery && empty($_GET['ajax'])) {
  $cleanQuery = http_build_query($_GET);
  $cleanTarget = '../dashboard' . ($cleanQuery !== '' ? '?' . $cleanQuery : '');
  header('Location: ' . $cleanTarget);
  exit;
}

// Redirect Students to their own dashboard if they hit this Admin wrapper
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
  header("Location: student_portal.php");
  exit;
}

// CHECK INSTITUTION APPROVAL
$institution = requireInstitutionApproval($conn, 'institution_register.php');

// Ensure CSRF token exists
generateCSRFToken();

// --- PROFILE PICTURE LOGIC ---
$u_email = $_SESSION['email'] ?? '';
$profilePic = '';

if (isset($_SESSION['user_id'])) {
  $uid = $_SESSION['user_id'];
  $u_stmt = $conn->prepare("SELECT u.name, u.role, u.email, u.profile_photo,
                           COALESCE(
                             NULLIF((SELECT GROUP_CONCAT(DISTINCT t2.name SEPARATOR ', ') FROM user_technologies ut JOIN technologies t2 ON ut.technology_id = t2.id WHERE ut.user_id = u.id), ''),
                             t.name
                           ) as tech_name 
                           FROM users u 
                           LEFT JOIN technologies t ON u.technology_id = t.id 
                           WHERE u.id = ?");
  $u_stmt->bind_param("i", $uid);
  $u_stmt->execute();
  $userData = $u_stmt->get_result()->fetch_assoc();
  $u_stmt->close();

  if ($userData) {
    $_SESSION['email'] = $userData['email'];
    $u_email = $userData['email'];
  }
}

// 1. Use staff/profile upload first
if (!empty($userData['profile_photo'])) {
  $staffPhoto = basename((string)$userData['profile_photo']);
  $isPlaceholderPhoto = in_array(strtolower($staffPhoto), ['staff', 'default', 'avatar', 'user', 'none'], true);
  $staffPhotoPath = __DIR__ . '/../uploads/' . $staffPhoto;
  if (!$isPlaceholderPhoto && is_file($staffPhotoPath)) {
    $profilePic = 'api/view_attachment.php?file=' . rawurlencode($staffPhoto) . '&v=' . rawurlencode((string)filemtime($staffPhotoPath));
  }
}

// 2. Check for personal hashed avatar
if ($u_email) {
  $email_hash = md5($u_email);
  $upload_dir_abs = __DIR__ . '/../uploads/avatars/';

  // PERFORMANCE: Avoid glob() - check common extensions directly
  $exts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
  foreach ($exts as $ext) {
    if (empty($profilePic) && file_exists($upload_dir_abs . $email_hash . '.' . $ext)) {
      $profilePic = 'api/view_avatar.php?user_id=' . (int)$_SESSION['user_id'] . '&v=' . rawurlencode((string)filemtime($upload_dir_abs . $email_hash . '.' . $ext));
      break;
    }
  }
}

// 3. Prioritize Institution Small Logo (logo_small_path)
if (empty($profilePic) && !empty($institution['logo_small_path'])) {
  $candidateSmall = __DIR__ . '/../' . ltrim($institution['logo_small_path'], '/\\');
  if (file_exists($candidateSmall)) {
    $profilePic = '../' . ltrim($institution['logo_small_path'], '/\\');
  }
}

// 4. Fallback to Institution Main Logo (logo_path)
if (empty($profilePic) && !empty($institution['logo_path'])) {
  $candidateLogo = __DIR__ . '/../' . ltrim($institution['logo_path'], '/\\');
  if (file_exists($candidateLogo)) {
    $profilePic = '../' . ltrim($institution['logo_path'], '/\\');
  }
}

// 5. Fallback to Favicon (favicon_path)
if (empty($profilePic) && !empty($institution['favicon_path'])) {
  $favCandidate = __DIR__ . '/../' . ltrim($institution['favicon_path'], '/\\');
  if (file_exists($favCandidate)) {
    $profilePic = '../' . ltrim($institution['favicon_path'], '/\\');
  }
}

// 6. Default Fallback Small Logo Asset
if (empty($profilePic)) {
  $defaultSmallLogo = __DIR__ . '/assets/img/scholaraims_favicon.png';
  if (file_exists($defaultSmallLogo)) {
    $profilePic = 'assets/img/scholaraims_favicon.png';
  } else {
    $profilePic = '../includes/favicon_icon.php';
  }
}

$_SESSION['profile_pic'] = $profilePic;
// Add versioning for cache busting
$profilePicView = $profilePic . (strpos($profilePic, '?') !== false ? '&' : '?') . 'v=' . (defined('SA_BUILD') ? SA_BUILD : time());
// -----------------------------
$stmt = $conn->prepare("SELECT auto_send_sms, sms_batch_size, sms_batch_delay FROM global_attendance_settings WHERE institution_id = ?");
$stmt->bind_param("i", $institution['id']);
$stmt->execute();
$gas_settings = $stmt->get_result()->fetch_assoc();
$stmt->close();
$auto_send_sms = $gas_settings['auto_send_sms'] ?? 0;

$currentPage = basename($_SERVER['PHP_SELF']);
$basePath = '../';
define('APP_SHELL_LOADED', true);
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Student Management System - Dashboard | Students Portal</title>
  <meta name="description"
    content="Comprehensive student management portal for schools and institutions. Manage attendance, grades, fees, and more.">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/css/intlTelInput.css" />
  <style nonce="<?php echo CSP_NONCE; ?>">
    .iti {
      width: 100% !important;
      display: block !important;
    }

    .iti__flag {
      background-image: url("https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/img/flags.png") !important;
    }

    @media (-webkit-min-device-pixel-ratio: 2),
    (min-resolution: 192dpi) {
      .iti__flag {
        background-image: url("https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/img/flags@2x.png") !important;
      }
    }

    /* Fix overlapping: Separate dial code needs more space in rounded-pill inputs */
    .iti--separate-dial-code .iti__selected-flag {
      background-color: rgba(0, 0, 0, 0.05);
      border-radius: 50px 0 0 50px;
      padding-left: 15px;
    }

    .form-control.iti-input-active {
      padding-left: 95px !important;
    }
  </style>
  <base href="<?php echo htmlspecialchars(rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/'); ?>">
  <meta name="keywords"
    content="student management system, school portal, Students Portal, education dashboard, attendance tracker, gradebook">
  <meta name="author" content="Students Portal">
  <meta name="csrf-token" content="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">

  <!-- Dynamic Base URL -->
  <?php
  $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
  $host = $_SERVER['HTTP_HOST'];
  $scriptDir = dirname($_SERVER['SCRIPT_NAME']);
  $portalUrl = rtrim($protocol . "://" . $host . $scriptDir, '/\\');
  $siteRoot = rtrim($protocol . "://" . $host . dirname(dirname(dirname($_SERVER['SCRIPT_NAME']))), '/\\');
  ?>
  <link rel="canonical" href="<?php echo $portalUrl; ?>/index.php">

  <!-- Open Graph -->
  <meta property="og:type" content="website">
  <meta property="og:url" content="<?php echo $portalUrl; ?>/index.php">
  <meta property="og:title" content="Student Management System - Dashboard">
  <meta property="og:description"
    content="Comprehensive student management portal. Manage attendance, grades, and fees efficiently.">
  <meta property="og:image" content="<?php echo $siteRoot; ?>/assets/img/edu.png">

  <!-- Twitter -->
  <meta property="twitter:card" content="summary_large_image">
  <meta property="twitter:url" content="<?php echo $portalUrl; ?>/index.php">
  <meta property="twitter:title" content="Student Management Portal">
  <meta property="twitter:description" content="Comprehensive student management portal for schools and institutions.">
  <meta name="twitter:image" content="<?php echo $siteRoot; ?>/assets/img/edu.png">
  <?php include '../includes/favicons.php'; ?>
  <!-- Google Fonts: Plus Jakarta Sans -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap"
    rel="stylesheet">
  <link rel="stylesheet" href="flexy/css/styles.min.css" />
  <!-- Tabler Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
  <!-- Chart.js -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <!-- jsPDF & AutoTable -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.23/jspdf.plugin.autotable.min.js"></script>
  <!-- Font Awesome -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <!-- QR/Barcode Scanner Library -->
  <script src="https://cdn.jsdelivr.net/npm/html5-qrcode/html5-qrcode.min.js"></script>
  <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/students.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/student_admissions.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/institution_profile.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/staff_management.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/fees.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/fee_invoices.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/timetables.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/classes.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/attendance.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/kiosk.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/homework.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/online_classes.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/quiz.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/library.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/system_backups.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/registration_builder.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/id_card_builder.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/admit_card_builder.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/qr_generator.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/performance.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/departments.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/announcements.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/sms_debug.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/sms_report.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/license_status.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/audit_logs.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/staff_profile.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/dashboard_home.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/student_performance_view.css?v=<?php echo getAssetVersion(); ?>">
  <style nonce="<?php echo CSP_NONCE; ?>">
    /* Reset any default spacing */
    html,
    body {
      margin: 0;
      padding: 0;
    }

    .app-header {
      z-index: 999 !important;
    }

    /* Universal Search Clear Button & Wrapper */
    .pro-search-box,
    .search-box,
    .search-input-wrapper,
    .table-search-box {
      position: relative !important;
      display: inline-flex !important;
      align-items: center !important;
    }
    .pro-search-box input,
    .search-box input,
    .search-input-clearable {
      padding-right: 34px !important;
    }
    .btn-search-clear {
      position: absolute !important;
      right: 10px !important;
      top: 50% !important;
      transform: translateY(-50%) !important;
      width: 20px !important;
      height: 20px !important;
      padding: 0 !important;
      margin: 0 !important;
      border: none !important;
      outline: none !important;
      background: #e2e8f0 !important;
      color: #64748b !important;
      border-radius: 50% !important;
      display: none;
      align-items: center !important;
      justify-content: center !important;
      cursor: pointer !important;
      transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1) !important;
      z-index: 20 !important;
      line-height: 1 !important;
      box-shadow: none !important;
      -webkit-appearance: none !important;
      appearance: none !important;
    }
    .btn-search-clear.is-visible,
    .btn-search-clear[style*="display: inline-flex"],
    .btn-search-clear[style*="display:inline-flex"] {
      display: inline-flex !important;
    }
    .btn-search-clear:hover,
    .btn-search-clear:focus {
      background: #fee2e2 !important;
      color: #ef4444 !important;
      transform: translateY(-50%) scale(1.15) !important;
    }
    .btn-search-clear:active {
      transform: translateY(-50%) scale(0.9) !important;
    }

    /* Surgical Font Unification: Apply to text elements, skip icons */
    html,
    body,
    div:not([class*="ti-"]):not([class*="fa-"]),
    p,
    span:not([class*="ti-"]):not([class*="fa-"]),
    h1,
    h2,
    h3,
    h4,
    h5,
    h6,
    a,
    b,
    i:not([class*="ti-"]):not([class*="fa-"]),
    button,
    input,
    select,
    textarea,
    label {
      font-family: 'Plus Jakarta Sans', sans-serif !important;
      -webkit-font-smoothing: antialiased;
    }

    /* Explicitly Restore Icon Fonts */
    [class^="ti-"],
    [class*=" ti-"],
    .ti {
      font-family: 'tabler-icons' !important;
    }

    .fas,
    .far,
    .fa {
      font-family: 'Font Awesome 6 Free' !important;
      font-weight: 900 !important;
    }

    .fab {
      font-family: 'Font Awesome 6 Brands' !important;
      font-weight: 400 !important;
    }

    [class^="bi-"],
    [class*=" bi-"] {
      font-family: 'bootstrap-icons' !important;
    }

    body {
      background-color: #f4f7fe;
      overflow-x: hidden !important;
    }

    #main-wrapper[data-layout=vertical][data-sidebar-position=fixed] .left-sidebar {
      top: 0 !important;
      width: 215px !important;
    }

    #main-wrapper[data-layout=vertical] .body-wrapper {
      margin-left: 215px !important;
    }

    @media (max-width: 1199px) {
      #main-wrapper[data-layout=vertical] .body-wrapper {
        margin-left: 0 !important;
      }
    }

    #main-wrapper[data-layout=vertical][data-header-position=fixed] .app-header {
      top: 0 !important;
      left: 215px !important;
      width: calc(100% - 215px) !important;
      background: rgba(255, 255, 255, 0.8) !important;
      backdrop-filter: blur(10px);
      border-bottom: 1px solid rgba(0, 0, 0, 0.05);
    }

    @media (max-width: 1199px) {
      #main-wrapper[data-layout=vertical][data-header-position=fixed] .app-header {
        left: 0 !important;
        width: 100% !important;
      }
    }

    #main-wrapper[data-layout=vertical][data-header-position=fixed] .body-wrapper > .container-fluid {
      padding-top: 65px !important;
      padding-left: 20px !important;
      padding-right: 20px !important;
    }

    /* Hide the irritating global loader */
    #loader {
      display: none !important;
    }

    /* Smooth content transition */
    #module-content {
      transition: opacity 0.2s ease;
    }

    #module-content.is-loading {
      opacity: 0.6;
    }

    /* Top Progress Bar Loader */
    .top-loader {
      position: fixed;
      top: 0;
      left: 0;
      width: 0%;
      height: 3px;
      background: linear-gradient(to right, #4f46e5, #818cf8);
      z-index: 9999;
      transition: width 0.3s ease;
      box-shadow: 0 0 10px rgba(79, 70, 229, 0.4);
    }

    /* Clean Enterprise ERP Profile Dropdown */
    .premium-profile-dropdown {
      border: 1px solid #e2e8f0 !important;
      background: #ffffff !important;
      border-radius: 8px !important;
      box-shadow: 0 4px 16px -2px rgba(15, 23, 42, 0.08), 0 2px 6px -1px rgba(15, 23, 42, 0.04) !important;
      padding: 0 !important;
      overflow: hidden;
      min-width: 240px !important;
      z-index: 1060 !important;
      animation: dropdownFadeIn 0.15s ease-out forwards;
    }

    @keyframes dropdownFadeIn {
      from { opacity: 0; transform: translateY(-4px); }
      to { opacity: 1; transform: translateY(0); }
    }

    .profile-header-clean {
      padding: 12px 14px;
      background: #ffffff;
      border-bottom: 1px solid #f1f5f9;
    }

    .profile-avatar-wrap {
      flex-shrink: 0;
    }

    .profile-avatar-wrap img {
      width: 38px;
      height: 38px;
      border-radius: 6px;
      object-fit: cover;
      border: 1px solid #e2e8f0;
    }

    .profile-name-clean {
      font-size: 0.875rem;
      font-weight: 600;
      color: #0f172a;
      line-height: 1.25;
      margin-bottom: 1px;
    }

    .profile-email-clean {
      font-size: 0.75rem;
      color: #64748b;
      font-weight: 400;
      line-height: 1.2;
      margin-bottom: 2px;
    }

    .profile-role-clean { font-size: 0.6875rem; font-weight: 600; color: #64748b;
      text-transform: capitalize;
      letter-spacing: 0.02em;
    }

    .profile-tech-box {
      display: flex;
      align-items: center;
      gap: 6px;
      margin-top: 8px;
      padding: 4px 8px;
      border-radius: 4px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      font-size: 0.72rem;
      color: #475569;
    }

    .profile-tech-box i {
      color: #64748b;
      font-size: 0.8rem;
    }

    .profile-menu-container {
      padding: 4px;
    }

    .profile-menu-item-clean {
      padding: 7px 10px !important;
      margin: 1px 0;
      border-radius: 6px;
      transition: background-color 0.15s ease, color 0.15s ease;
      display: flex;
      align-items: center;
      gap: 8px;
      color: #334155 !important;
      font-weight: 500;
      font-size: 0.8125rem !important;
      text-decoration: none !important;
    }

    .profile-menu-item-clean i {
      font-size: 1rem;
      color: #64748b;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 18px;
      flex-shrink: 0;
      transition: color 0.15s ease;
    }

    .profile-menu-item-clean:hover {
      background-color: #f8fafc !important;
      color: #0f172a !important;
    }

    .profile-menu-item-clean:hover i {
      color: #0f172a;
    }

    .profile-menu-logout-clean {
      color: #dc2626 !important;
    }

    .profile-menu-logout-clean i {
      color: #dc2626 !important;
    }

    .profile-menu-logout-clean:hover {
      background-color: #fef2f2 !important;
      color: #b91c1c !important;
    }

    .profile-menu-logout-clean:hover i {
      color: #b91c1c !important;
    }

    .profile-menu-divider-clean {
      border-top: 1px solid #f1f5f9;
    }

    .sa-profile-photo {
      width: 38px;
      height: 38px;
      object-fit: cover;
      border: 1.5px solid #e2e8f0;
      border-radius: 50%;
      transition: border-color 0.15s ease;
    }

    .sa-profile-photo:hover {
      border-color: #cbd5e1;
    }

    .top-loader.loading {
      width: 70%;
      animation: progress-pulse 2s infinite ease-in-out;
    }

    .top-loader.finished {
      width: 100%;
      opacity: 0;
      transition: width 0.2s ease, opacity 0.5s 0.2s ease;
    }

    @keyframes progress-pulse {
      0% {
        opacity: 0.6;
      }

      50% {
        opacity: 1;
      }

      100% {
        opacity: 0.6;
      }
    }

    #main-wrapper[data-layout=vertical][data-header-position=fixed] .app-header {
      top: 0 !important;
      left: 215px !important;
      width: calc(100% - 215px) !important;
      background: rgba(255, 255, 255, 0.8) !important;
      backdrop-filter: blur(10px);
      border-bottom: 1px solid rgba(0, 0, 0, 0.05);
    }

    @media (max-width: 1199px) {
      #main-wrapper[data-layout=vertical][data-header-position=fixed] .app-header {
        left: 0 !important;
        width: 100% !important;
      }
    }

    #main-wrapper[data-layout=vertical][data-header-position=fixed] .body-wrapper > .container-fluid {
      padding-top: 100px !important;
      padding-left: 20px !important;
      padding-right: 20px !important;
    }

    .brand-logo {
      padding: 0 15px !important;
      min-height: auto !important;
      display: flex !important;
      align-items: center !important;
      justify-content: center !important;
    }

    .sa-sidebar-logo {
      max-height: 80px;
      max-width: 180px;
      width: 100%;
      object-fit: contain;
      padding: 10px 0;
    }

    /* Profile Photo managed by unified .sa-profile-photo */

    .sa-empty-search-icon {
      font-size: 2rem;
      display: block;
    }

    .form-control-saas,
    .form-select-saas {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 10px 14px;
      font-size: 0.9rem;
      color: #1e293b;
      font-weight: 500;
      transition: all 0.15s ease;
      width: 100%;
      line-height: 1.5;
    }

    .form-control-saas::placeholder {
      color: #94a3b8;
    }

    .form-control-saas:focus,
    .form-select-saas:focus {
      border-color: #6366f1;
      box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
      outline: none;
    }

    .sms-suggestions-container-saas {
      position: absolute;
      width: 100%;
      background: #fff;
      border-radius: 12px;
      margin-top: 6px;
      box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
      border: 1px solid #e2e8f0;
      z-index: 100;
      display: none;
      max-height: 180px;
      overflow-y: auto;
    }

    .char-count-saas {
      position: absolute;
      bottom: 10px;
      right: 12px;
      font-size: 0.65rem;
      font-weight: 600;
      color: #94a3b8;
      pointer-events: none;
    }

    .btn-primary-saas {
      background: #4f46e5;
      color: #ffffff;
      border: none;
      border-radius: 10px;
      padding: 12px;
      font-weight: 700;
      font-size: 0.9rem;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
      cursor: pointer;
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
    }

    .btn-primary-saas:hover {
      background: #4338ca;
      transform: translateY(-1px);
      box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
    }

    .icon-spin {
      animation: icon-spin 1s linear infinite;
      display: inline-block;
    }

    .btn-primary-saas:active {
      transform: translateY(0);
    }

    .iti-container-saas .iti {
      width: 100%;
    }

    .iti-container-saas .iti__flag-container {
      border-radius: 8px 0 0 8px;
    }

    .tag-helper-btn {
      background: #f1f5f9;
      border: 1px solid #e2e8f0;
      color: #475569;
      font-size: 0.6rem;
      font-weight: 800;
      text-transform: uppercase;
      padding: 2px 6px;
      border-radius: 6px;
      cursor: pointer;
      transition: all 0.2s;
      display: inline-flex;
      align-items: center;
    }

    .tag-helper-btn:hover {
      background: #6366f1;
      border-color: #6366f1;
      color: #fff;
    }

    .sa-compose-modal {
      max-width: 440px;
      border-radius: 24px;
      box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    }

    .sa-compose-header,
    .sa-compose-body {
      background: #fff;
    }

    .sa-compose-icon {
      font-size: 1.25rem;
      color: #6366f1;
    }

    .sa-compose-title {
      color: #0f172a;
      font-size: 1rem;
      letter-spacing: -0.01em;
    }

    .sa-compose-esc {
      font-size: 0.65rem;
      background: #f1f5f9;
      border: 1px solid #e2e8f0;
      color: #64748b;
      cursor: pointer;
      padding: 2px 6px;
      border-radius: 6px;
    }

    .sa-compose-body {
      max-height: calc(85vh - 80px);
      overflow-y: auto;
    }

    .sa-compose-label {
      font-size: 0.65rem;
      letter-spacing: 0.025em;
    }

    .sa-compose-tag {
      font-size: 0.65rem;
    }

    .sa-compose-search-icon {
      right: 14px;
      top: 50%;
      transform: translateY(-50%);
      color: #94a3b8;
    }

    .sa-no-resize {
      resize: none;
    }

    .sa-send-icon {
      font-size: 0.9rem;
    }

    .sa-compose-footnote {
      font-size: 0.65rem;
      font-weight: 600;
      color: #64748b;
    }

    .sa-clickable {
      cursor: pointer;
    }

    .sa-suggestion-meta {
      font-size: 0.7rem;
    }

    /* Premium Header Search Redesign */
    .premium-search-box {
      background: #f1f5f9;
      border: 1.5px solid #e2e8f0;
      border-radius: 99px;
      padding: 5px 12px;
      display: flex;
      align-items: center;
      gap: 10px;
      cursor: pointer;
      transition: all 0.2s ease-in-out;
      min-width: 240px;
      user-select: none;
    }

    .premium-search-box:hover {
      background: #fff;
      border-color: #3b82f6;
      box-shadow: 0 4px 12px rgba(59, 130, 246, 0.12);
      transform: translateY(-1px);
    }

    .premium-search-box i {
      color: #64748b;
      font-size: 1rem;
    }

    .premium-search-box:hover i {
      color: #3b82f6;
    }

    .premium-search-box span {
      color: #475569;
      font-size: 0.85rem;
      font-weight: 600;
      flex: 1;
    }

    .search-shortcut {
      background: #e2e8f0;
      color: #94a3b8;
      font-size: 9px;
      font-weight: 800;
      padding: 2px 8px;
      border-radius: 6px;
      letter-spacing: 0.5px;
      transition: all 0.2s;
    }

    .premium-search-box:hover .search-shortcut {
      background: #3b82f6;
      color: #fff;
    }

    @media (max-width: 1199px) and (min-width: 769px) {
      .premium-search-box {
        min-width: 180px;
      }
      .search-shortcut {
        display: none;
      }
    }

    @media (max-width: 768px) {
      .premium-search-box {
        min-width: 40px;
        width: 40px;
        padding: 0;
        justify-content: center;
        height: 40px;
        background: #f8fafc;
      }

      .premium-search-box span,
      .search-shortcut {
        display: none;
      }
    }

    .messenger-header-btn {
      background: #eef2ff;
      border-color: #c7d2fe;
      min-width: auto;
      padding: 5px 15px;
      white-space: nowrap;
      flex-shrink: 0;
    }

    .messenger-header-btn i {
      color: #6366f1;
    }

    .messenger-header-btn span {
      color: #4f46e5;
      font-weight: 700;
    }

    @media (max-width: 1199px) and (min-width: 769px) {
      .messenger-header-btn {
        padding: 5px 10px;
        font-size: 0.8rem;
      }
    }

    @media (max-width: 768px) {
      .messenger-header-btn {
        min-width: 40px !important;
        width: 40px !important;
        height: 40px !important;
        padding: 0 !important;
        justify-content: center !important;
        border-radius: 99px !important;
      }

      .messenger-header-btn span {
        display: none !important;
      }
    }

    .left-sidebar .scroll-sidebar {
      height: calc(100vh - 70px);
      overflow-y: auto;
      padding-bottom: 20px;
    }

    .head-header {
      font-weight: 600 !important;
      letter-spacing: -0.5px;
      color: #1e293b;
    }

    /* Compact Sidebar Items */
    .sidebar-nav #sidebarnav .sidebar-item .sidebar-link {
      padding: 7px 8px !important;
      font-size: 13px !important;
      margin-bottom: 1px !important;
      min-height: 36px !important;
      border-radius: 8px !important;
      display: flex !important;
      align-items: center !important;
    }

    .sidebar-nav #sidebarnav .sidebar-item .sidebar-link i,
    .sidebar-nav #sidebarnav .sidebar-item .sidebar-link span i {
      font-size: 18px !important;
      width: 20px !important;
      /* Reduced from 25px */
      display: flex !important;
      align-items: center !important;
      justify-content: center !important;
    }

    .sidebar-nav #sidebarnav .nav-small-cap {
      margin-top: 12px !important;
      margin-bottom: 4px !important;
      font-size: 10px !important;
      padding: 0 8px !important;
      font-weight: 700 !important;
      text-transform: uppercase !important;
      opacity: 0.7 !important;
    }

    .sidebar-nav #sidebarnav .nav-small-cap-icon {
      font-size: 14px !important;
    }

    /* Target the icon container span specifically */
    .sidebar-nav #sidebarnav .sidebar-item .sidebar-link>span:first-child {
      width: 18px !important;
      /* Extremely Narrow */
      display: flex !important;
      align-items: center !important;
      justify-content: flex-start !important;
    }

    .sidebar-nav #sidebarnav .sidebar-item .sidebar-link .hide-menu {
      margin-left: 5px !important;
      padding-left: 0 !important;
    }

    .sidebar-nav #sidebarnav .sidebar-item .sidebar-link {
      gap: 0 !important;
      padding-left: 12px !important;
      /* Move the whole set together */
    }

    /* Reduce sidebar container padding */
    .sidebar-nav {
      padding-left: 10px !important;
      padding-right: 10px !important;
    }

    #sidebarnav {
      padding: 0 !important;
    }


    /* ── Sidebar Zone Headings (Professional Minimalist) ── */
    .sidebar-zone-heading {
      list-style: none !important;
      padding: 15px 15px 5px !important;
      margin-top: 5px !important;
    }

    .zone-badge {
      display: flex !important;
      align-items: center !important;
      gap: 10px;
      font-size: 10px !important;
      font-weight: 700 !important;
      letter-spacing: 0.1em !important;
      text-transform: uppercase !important;
      color: #64748b !important;
      /* Professional Slate/Gray (WCAG AA) */
      white-space: nowrap !important;
    }

    .zone-badge::after {
      content: "";
      flex: 1;
      height: 1px;
      background: rgba(0, 0, 0, 0.06);
    }

    .zone-session i {
      color: #6366f1;
    }

    /* Subtle indigo hint */
    .zone-global i {
      color: #10b981;
    }

    /* ── Active Sidebar Link Highlight ───── */
    .sidebar-nav #sidebarnav .sidebar-item .sidebar-link.active,
    .sidebar-nav #sidebarnav .sidebar-item.selected .sidebar-link,
    .sidebar-nav #sidebarnav .sidebar-item.active .sidebar-link {
      background: #0d6efd !important;
      color: #ffffff !important;
      font-weight: 700 !important;
      box-shadow: 0 4px 12px rgba(13, 110, 253, 0.25) !important;
    }
    .sidebar-nav #sidebarnav .sidebar-item .sidebar-link.active i,
    .sidebar-nav #sidebarnav .sidebar-item .sidebar-link.active span,
    .sidebar-nav #sidebarnav .sidebar-item.selected .sidebar-link i,
    .sidebar-nav #sidebarnav .sidebar-item.selected .sidebar-link span,
    .sidebar-nav #sidebarnav .sidebar-item.active .sidebar-link i,
    .sidebar-nav #sidebarnav .sidebar-item.active .sidebar-link span {
      color: #ffffff !important;
    }
  </style>


  <!-- Global Command Palette Styles -->
  <style nonce="<?php echo CSP_NONCE; ?>">
    .search-modal-overlay {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.4);
      backdrop-filter: blur(8px);
      z-index: 9999;
      display: none;
      align-items: flex-start;
      justify-content: center;
      padding-top: 10vh;
    }

    .search-modal-overlay.is-open {
      display: flex;
    }

    body.sa-scroll-locked {
      overflow: hidden;
    }

    .search-modal {
      width: 100%;
      max-width: 600px;
      background: rgba(255, 255, 255, 0.85);
      backdrop-filter: blur(20px);
      border: 1px solid rgba(255, 255, 255, 0.4);
      border-radius: 20px;
      box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
      overflow: hidden;
      display: flex;
      flex-direction: column;
      animation: searchModalIn 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    }

    @keyframes searchModalIn {
      from {
        transform: scale(0.95);
        opacity: 0;
      }

      to {
        transform: scale(1);
        opacity: 1;
      }
    }

    .search-header {
      padding: 20px;
      border-bottom: 1px solid rgba(0, 0, 0, 0.05);
      display: flex;
      align-items: center;
      gap: 15px;
    }

    .search-input-icon {
      font-size: 1.4rem;
      color: #6366f1;
    }

    .search-input {
      border: none;
      background: transparent;
      width: 100%;
      font-size: 1.2rem;
      outline: none;
      color: #1e293b;
      font-weight: 500;
    }

    .search-input::placeholder {
      color: #94a3b8;
    }

    #globalSearchClearBtn:hover {
      background: #fee2e2 !important;
      color: #ef4444 !important;
      transform: translateY(-50%) scale(1.15) !important;
    }

    .search-results {
      max-height: 450px;
      overflow-y: auto;
      padding: 10px 0;
    }

    .search-item {
      padding: 12px 20px;
      display: flex;
      align-items: center;
      gap: 15px;
      cursor: pointer;
      transition: all 0.2s ease;
      text-decoration: none !important;
    }

    .search-item:hover,
    .search-item.active {
      background: rgba(99, 102, 241, 0.1);
    }

    .search-item.active {
      border-left: 4px solid #6366f1;
    }

    .search-item-icon {
      width: 40px;
      height: 40px;
      border-radius: 10px;
      background: white;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.1rem;
      color: #475569;
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
    }

    .search-item-content {
      flex: 1;
    }

    .search-item-title {
      font-weight: 600;
      color: #1e293b;
      font-size: 0.95rem;
      margin-bottom: 2px;
      display: block;
    }

    .search-item-meta {
      font-size: 0.75rem;
      color: #64748b;
      display: block;
    }

    .search-item-type {
      font-size: 0.7rem;
      font-weight: 700;
      text-transform: uppercase;
      color: #64748b;
      background: rgba(0, 0, 0, 0.05);
      padding: 2px 8px;
      border-radius: 5px;
    }

    .search-footer {
      padding: 12px 20px;
      background: rgba(0, 0, 0, 0.02);
      border-top: 1px solid rgba(0, 0, 0, 0.05);
      display: flex;
      gap: 15px;
      font-size: 0.75rem;
      color: #64748b;
    }

    .kbd-hint {
      background: #e2e8f0;
      padding: 2px 6px;
      border-radius: 4px;
      font-family: sans-serif;
      font-weight: bold;
      color: #475569;
      cursor: pointer;
      transition: background 0.2s;
    }

    .kbd-hint:hover {
      background: #cbd5e1;
      color: #1e293b;
    }

    /* Scrollbar */
    .search-results::-webkit-scrollbar {
      width: 6px;
    }

    .search-results::-webkit-scrollbar-track {
      background: transparent;
    }

    .search-results::-webkit-scrollbar-thumb {
      background: #cbd5e1;
      border-radius: 10px;
    }

    .hover-bg-light:hover {
      background: #f8fafc;
    }

    /* Mobile Sidebar Transition Guarantee */
    @media (max-width: 1199px) {
      .left-sidebar {
        left: -270px;
        transition: left 0.25s ease-in-out, box-shadow 0.25s ease-in-out !important;
      }
      #main-wrapper.show-sidebar .left-sidebar {
        left: 0 !important;
        display: block !important;
        z-index: 1060 !important;
        box-shadow: 0 0.5rem 2rem rgba(0, 0, 0, 0.25) !important;
      }
    }
  </style>

</head>

<body>
  <div class="top-loader" id="top-loader"></div>
  <?php include '../includes/layout/loader.php'; ?>
  <!-- Page Wrapper -->
  <div class="page-wrapper" id="main-wrapper" data-layout="vertical" data-navbarbg="skin6" data-sidebartype="full"
    data-sidebar-position="fixed" data-header-position="fixed">
    <!-- Sidebar Start -->
    <aside class="left-sidebar">
      <!-- Sidebar scroll-->
      <div>
        <div class="brand-logo d-flex align-items-center justify-content-between">
          <a href="./index.php" class="text-nowrap logo-img">
            <?php
            // Logo Logic with branded ScholarAims fallback (Auto-detect Custom vs System Default)
            $logoPath = getInstitutionLogo($institution);
            ?>
            <img src="<?php echo htmlspecialchars($logoPath); ?>"
              alt="<?php echo htmlspecialchars($institution['institution_name']); ?>"
              class="sa-sidebar-logo"
              id="sidebarLogo">
          </a>
          <div class="close-btn d-xl-none d-block sidebartoggler cursor-pointer" id="sidebarCollapse">
            <i class="ti ti-x fs-6"></i>
          </div>
        </div>
        <!-- Sidebar navigation-->
        <nav class="sidebar-nav scroll-sidebar" data-simplebar="">
          <ul id="sidebarnav">
            <li class="sidebar-zone-heading">
              <span class="zone-badge zone-session"><i class="ti ti-calendar"></i> Session Relevant</span>
            </li>
            <li class="nav-small-cap">
              <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
              <span class="hide-menu">Management</span>
            </li>
            <li class="sidebar-item">
              <a class="sidebar-link js-open-session-modal" href="#">
                <span>
                  <i class="ti ti-calendar"></i>
                </span>
                <span class="hide-menu">Session:
                  <?php echo htmlspecialchars($institution['active_session'] ?? 'Active'); ?></span>
              </a>
            </li>
            <li class="sidebar-item">
              <a class="sidebar-link active" href="#" data-module="dashboard_home.php">
                <span>
                  <i class="ti ti-layout-dashboard"></i>
                </span>
                <span class="hide-menu">Dashboard</span>
              </a>
            </li>
            <?php if (isModuleEnabled('students', $institution) && checkPermission('students')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="students.php">
                  <span>
                    <i class="ti ti-users"></i>
                  </span>
                  <span class="hide-menu">Students</span>
                </a>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('attendance', $institution) && checkPermission('attendance')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="attendance.php">
                  <span>
                    <i class="ti ti-calendar-time"></i>
                  </span>
                  <span class="hide-menu">Subject Attendance</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="attendance_records.php">
                  <span>
                    <i class="ti ti-history"></i>
                  </span>
                  <span class="hide-menu">Subject Att. Records</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="global_attendance.php">
                  <span>
                    <i class="ti ti-scan"></i>
                  </span>
                  <span class="hide-menu">Card Scanning Att.</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="global_attendance_records.php">
                  <span>
                    <i class="ti ti-history"></i>
                  </span>
                  <span class="hide-menu">Daily Records (Scan)</span>
                </a>
              </li>
            <?php endif; ?>


            <?php if (isModuleEnabled('performance', $institution) && checkPermission('performance')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="performance.php">
                  <span>
                    <i class="ti ti-chart-bar"></i>
                  </span>
                  <span class="hide-menu">Performance</span>
                </a>
              </li>
            <?php endif; ?>


            <?php if (isModuleEnabled('academics', $institution) && (checkPermission('homework') || checkPermission('quizzes') || checkPermission('online_classes'))): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Academics</span>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('academics', $institution) && checkPermission('homework')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="homework.php">
                  <span>
                    <i class="ti ti-notebook"></i>
                  </span>
                  <span class="hide-menu">Homework</span>
                </a>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('academics', $institution) && checkPermission('online_classes')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="online_classes.php">
                  <span>
                    <i class="ti ti-video"></i>
                  </span>
                  <span class="hide-menu">Online Classes</span>
                </a>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('academics', $institution) && checkPermission('quizzes')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="quizzes.php">
                  <span>
                    <i class="ti ti-clipboard-text"></i>
                  </span>
                  <span class="hide-menu">Quizzes</span>
                </a>
              </li>
            <?php endif; ?>


            <?php
            $can_see_reg = (isModuleEnabled('registration', $institution) && (checkPermission('registration_form') || checkPermission('registration_records') || checkPermission('admit_card_builder')));
            $can_see_id = (isModuleEnabled('id_cards', $institution) && checkPermission('id_card_builder'));
            $can_see_qr = isModuleEnabled('qr_generator', $institution);

            if ($can_see_reg || $can_see_id || $can_see_qr):
              ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Online Registration</span>
              </li>

              <?php if ($can_see_reg): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="registration_builder.php">
                    <span>
                      <i class="ti ti-user-plus"></i>
                    </span>
                    <span class="hide-menu">Registration Form</span>
                  </a>
                </li>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="student_admissions.php">
                    <span>
                      <i class="ti ti-history"></i>
                    </span>
                    <span class="hide-menu">Registration Records</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (isModuleEnabled('admit_cards', $institution) && checkPermission('admit_card_builder') && isModuleEnabled('registration', $institution)): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="admit_card_builder.php">
                    <span>
                      <i class="ti ti-id-badge"></i>
                    </span>
                    <span class="hide-menu">Admit Card Builder</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if ($can_see_id): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="id_card_builder.php">
                    <span>
                      <i class="ti ti-id-badge-2"></i>
                    </span>
                    <span class="hide-menu">Student ID Cards</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if ($can_see_qr): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="qr_generator.php">
                    <span>
                      <i class="ti ti-qrcode"></i>
                    </span>
                    <span class="hide-menu">Bulk QR Generator</span>
                  </a>
                </li>
              <?php endif; ?>
            <?php endif; ?>

            <!-- Library Management System Module -->
            <?php if (isModuleEnabled('library', $institution)): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Library Manager</span>
              </li>
              <?php if (checkPermission('library') || in_array($_SESSION['role'] ?? '', ['super_admin', 'owner', 'institution_admin', 'admin'])): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="library_analytics.php">
                  <span>
                    <i class="ti ti-chart-bar"></i>
                  </span>
                  <span class="hide-menu">Library Analytics</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="library_books.php">
                  <span>
                    <i class="ti ti-books"></i>
                  </span>
                  <span class="hide-menu">Book Inventory</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="library_transactions.php">
                  <span>
                    <i class="ti ti-arrows-left-right"></i>
                  </span>
                  <span class="hide-menu">Book Transactions</span>
                </a>
              </li>
              <?php endif; ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="staff_library.php">
                  <span>
                    <i class="ti ti-book"></i>
                  </span>
                  <span class="hide-menu">My Library Portal</span>
                </a>
              </li>
            <?php endif; ?>

            <?php
            $can_see_finance = (isModuleEnabled('finance', $institution) && (checkPermission('finance') || checkPermission('fee_invoices')));
            $can_see_setup = (
              (isModuleEnabled('departments', $institution) && checkPermission('departments')) ||
              (isModuleEnabled('manage_classes', $institution) && checkPermission('manage_classes')) ||
              (isModuleEnabled('subjects', $institution) && checkPermission('subjects')) ||
              (isModuleEnabled('timetable', $institution) && (checkPermission('subjects') || checkPermission('timetable')))
            );
            $can_see_comm = (isModuleEnabled('announcements', $institution) && checkPermission('announcements'));
            $can_see_settings = (checkPermission('institution_profile') || checkPermission('staff_management') || checkPermission('module_management') || checkPermission('audit_logs') || checkPermission('sms_monitoring'));
            $can_see_global_zone = ($can_see_finance || $can_see_setup || $can_see_comm || $can_see_settings);

            if ($can_see_global_zone):
              ?>
              <li class="sidebar-zone-heading">
                <span class="zone-badge zone-global"><i class="ti ti-world"></i> Institution Global</span>
              </li>
            <?php endif; ?>
            <?php if (isModuleEnabled('finance', $institution) && (checkPermission('finance') || checkPermission('fee_invoices'))): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Finance & Accounts</span>
              </li>
              <?php if (checkPermission('finance')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="fees.php">
                    <span>
                      <i class="ti ti-cash"></i>
                    </span>
                    <span class="hide-menu">Fee & Expenses</span>
                  </a>
                </li>
              <?php endif; ?>
              <?php if (checkPermission('fee_invoices')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="fee_invoices.php">
                    <span>
                      <i class="ti ti-file-invoice"></i>
                    </span>
                    <span class="hide-menu">Invoices</span>
                  </a>
                </li>
              <?php endif; ?>
              <?php if (checkPermission('finance') || checkPermission('fee_invoices')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="fee_reports.php">
                    <span>
                      <i class="ti ti-report-money"></i>
                    </span>
                    <span class="hide-menu">Fee Reports</span>
                  </a>
                </li>
              <?php endif; ?>
            <?php endif; ?>






            <?php if ($can_see_setup): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Institutional Setup</span>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('departments', $institution) && checkPermission('departments')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="departments.php">
                  <span>
                    <i class="ti ti-sitemap"></i>
                  </span>
                  <span class="hide-menu">Departments</span>
                </a>
              </li>
            <?php endif; ?>
            <?php if (isModuleEnabled('manage_classes', $institution) && checkPermission('manage_classes')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="manage_classes.php">
                  <span>
                    <i class="ti ti-folders"></i>
                  </span>
                  <span class="hide-menu">Manage Classes</span>
                </a>
              </li>
            <?php endif; ?>




            <?php if (isModuleEnabled('subjects', $institution) && checkPermission('subjects')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="subjects.php">
                  <span>
                    <i class="ti ti-book"></i>
                  </span>
                  <span class="hide-menu">Subjects</span>
                </a>
              </li>
            <?php endif; ?>
            <?php if (isModuleEnabled('timetable', $institution) && (checkPermission('subjects') || checkPermission('timetable'))): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="timetables.php">
                  <span>
                    <i class="ti ti-calendar"></i>
                  </span>
                  <span class="hide-menu">Timetable</span>
                </a>
              </li>
            <?php endif; ?>


            <?php if (isModuleEnabled('announcements', $institution) && checkPermission('announcements')): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Communication</span>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('announcements', $institution) && checkPermission('announcements')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="announcements.php">
                  <span>
                    <i class="ti ti-speakerphone"></i>
                  </span>
                  <span class="hide-menu">Announcements</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="sms_report.php">
                  <span>
                    <i class="ti ti-message-dots"></i>
                  </span>
                  <span class="hide-menu">SMS Logs & Reports</span>
                </a>
              </li>
            <?php endif; ?>


            <?php if (isset($_SESSION['role']) && $_SESSION['role'] !== 'institution_admin'): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">My Account</span>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="staff_profile.php">
                  <span>
                    <i class="ti ti-user-circle"></i>
                  </span>
                  <span class="hide-menu">My Profile</span>
                </a>
              </li>
            <?php endif; ?>

            <?php if (checkPermission('institution_profile') || checkPermission('staff_management') || checkPermission('module_management') || checkPermission('audit_logs') || checkPermission('sms_monitoring')): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Settings & Security</span>
              </li>
              <?php if (checkPermission('institution_profile')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="institution_profile.php">
                    <span>
                      <i class="ti ti-building"></i>
                    </span>
                    <span class="hide-menu">Institution Profile</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (checkPermission('staff_management')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="settings/staff_management.php">
                    <span>
                      <i class="ti ti-users"></i>
                    </span>
                    <span class="hide-menu">Staff Management</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'])): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="settings/role_management.php">
                    <span>
                      <i class="ti ti-shield-lock"></i>
                    </span>
                    <span class="hide-menu">Role Configuration</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (checkPermission('module_management')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="settings/module_management.php">
                    <span>
                      <i class="ti ti-settings-automation"></i>
                    </span>
                    <span class="hide-menu">Module Configuration</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (($_SESSION['role'] ?? '') === 'institution_admin'): /* Security Lockout */ ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="../student_management/license_status.php">
                    <span>
                      <i class="ti ti-shield-check"></i>
                    </span>
                    <span class="hide-menu">License Intelligence</span>
                  </a>
                </li>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="system-backups">
                    <span>
                      <i class="ti ti-database-export"></i>
                    </span>
                    <span class="hide-menu">System Backups</span>
                  </a>
                </li>
              <?php endif; /* End Security Lockout */ ?>

              <?php if (checkPermission('sms_monitoring')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="sms_debug.php">
                    <span>
                      <i class="ti ti-message-report"></i>
                    </span>
                    <span class="hide-menu">SMS Monitoring Console</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (checkPermission('audit_logs')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="audit_logs.php">
                    <span>
                      <i class="ti ti-history"></i>
                    </span>
                    <span class="hide-menu">Audit Logs</span>
                  </a>
                </li>
              <?php endif; ?>

            <?php endif; ?>
          </ul>
        </nav>
        <!-- End Sidebar navigation -->
      </div>
      <!-- End Sidebar scroll-->
    </aside>
    <!--  Sidebar End -->
    <!--  Main wrapper -->
    <div class="body-wrapper">
      <!--  Header Start -->
      <header class="app-header">
        <nav class="navbar navbar-expand-lg navbar-light">
          <ul class="navbar-nav">
            <li class="nav-item d-block d-xl-none">
              <a class="nav-link sidebartoggler nav-icon-hover" id="headerCollapse" href="javascript:void(0);" role="button" aria-label="Toggle Navigation">
                <i class="ti ti-menu-2"></i>
              </a>
            </li>
          </ul>
          <div class="navbar-collapse d-flex align-items-center justify-content-end px-0" id="navbarNav">
            <ul class="navbar-nav flex-row ms-auto align-items-center justify-content-end gap-1 gap-sm-2">
              <li class="nav-item">
                <div class="premium-search-box js-toggle-search-modal">
                  <i class="ti ti-search"></i>
                  <span>Search...</span>
                  <div class="search-shortcut">CTRL + K</div>
                </div>
              </li>
              <li class="nav-item">
                <div class="premium-search-box messenger-header-btn js-open-compose-sms" title="Open Messenger">
                  <i class="ti ti-message-2-share"></i>
                  <span class="d-none d-md-inline">Messenger</span>
                </div>
              </li>
              <li class="nav-item dropdown">
                <a class="nav-link nav-icon-hover p-1" href="#" id="drop2" data-bs-toggle="dropdown" aria-expanded="false">
                  <img src="<?php echo htmlspecialchars($profilePicView); ?>" alt="Profile" width="38" height="38"
                    class="rounded-circle sa-profile-photo">
                </a>
                <div class="dropdown-menu dropdown-menu-end premium-profile-dropdown border-0" aria-labelledby="drop2">
                  <div class="profile-header-clean">
                    <div class="d-flex align-items-center gap-3">
                      <div class="profile-avatar-wrap">
                        <img src="<?php echo htmlspecialchars($profilePicView); ?>" alt="Profile">
                      </div>
                      <div class="overflow-hidden me-auto">
                        <h6 class="profile-name-clean text-truncate mb-0"><?php echo htmlspecialchars($userData['name'] ?? 'Staff Member'); ?></h6>
                        <p class="profile-email-clean text-truncate mb-0"><?php echo htmlspecialchars($userData['email'] ?? ''); ?></p>
                        <div class="profile-role-clean text-truncate">
                          <?php echo htmlspecialchars(str_replace('_', ' ', $_SESSION['role'] ?? $userData['role'] ?? 'Staff')); ?>
                        </div>
                      </div>
                    </div>
                    
                    <?php if (!empty($userData['tech_name'])): ?>
                      <div class="profile-tech-box">
                        <i class="ti ti-briefcase"></i>
                        <span class="text-truncate"><?php echo htmlspecialchars($userData['tech_name']); ?></span>
                      </div>
                    <?php endif; ?>
                  </div>

                  <div class="profile-menu-container">
                    <a href="#" data-module="staff_profile.php"
                      class="profile-menu-item-clean dropdown-item">
                      <i class="ti ti-user"></i>
                      <span>My Profile</span>
                    </a>

                    <?php if (($_SESSION['role'] ?? '') === 'institution_admin' || checkPermission('institution_profile')): ?>
                      <a href="#" data-module="institution_profile.php"
                        class="profile-menu-item-clean dropdown-item">
                        <i class="ti ti-settings"></i>
                        <span>Institution Settings</span>
                      </a>
                    <?php else: ?>
                      <a href="#" data-module="staff_profile.php?focus=password"
                        class="profile-menu-item-clean dropdown-item">
                        <i class="ti ti-lock"></i>
                        <span>Change Password</span>
                      </a>
                    <?php endif; ?>

                    <div class="dropdown-divider my-1 profile-menu-divider-clean"></div>
                    
                    <a href="#" class="profile-menu-item-clean profile-menu-logout-clean dropdown-item js-handle-logout">
                      <i class="ti ti-logout"></i>
                      <span>Log out</span>
                    </a>
                  </div>
                </div>
              </li>
            </ul>
          </div>
        </nav>
      </header>
      <!--  Header End -->
      <div class="container-fluid">

        <!-- Dynamic Content Area -->
        <div id="module-content">
          <!-- Default content will be loaded here -->
        </div>

      </div>
    </div>
  </div>
  <script src="flexy/libs/jquery/dist/jquery.min.js"></script>
  <script src="flexy/libs/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
  <script src="flexy/js/sidebarmenu.js"></script>
  <script src="flexy/js/app.min.js"></script>
  <script src="flexy/libs/simplebar/dist/simplebar.js"></script>
  
  <!-- Global UI Vendors (SPA Optimized) -->
  <link rel="stylesheet" href="assets/vendors/select2/select2.min.css" nonce="<?php echo CSP_NONCE; ?>" />
  <script src="assets/vendors/select2/select2.min.js" nonce="<?php echo CSP_NONCE; ?>"></script>

  <script nonce="<?php echo CSP_NONCE; ?>">
    // --- Global UI Heartbeat (SPA Stabilization) ---
    // This ensures any Select2 components that appear via AJAX or Modals
    // are automatically initialized if module-specific scripts fail.
    setInterval(function() {
      if (typeof jQuery !== 'undefined' && typeof jQuery.fn.select2 === 'function') {
        jQuery('.tech-select2:not(.select2-hidden-accessible)').each(function() {
          const $el = jQuery(this);
          const modalId = $el.closest('.modal').attr('id');
          const config = {
            placeholder: 'Select Technologies',
            allowClear: true,
            width: '100%'
          };
          if (modalId) config.dropdownParent = jQuery('#' + modalId);
          $el.select2(config);
        });
      }
    }, 500);

    var currentModule = '<?php echo isset($_GET['module']) ? htmlspecialchars($_GET['module']) : 'dashboard_home.php'; ?>';
    window.currentCsrfToken = '<?php echo $_SESSION['csrf_token']; ?>';

    const MODULE_SHORT_NAMES = {
      'dashboard_home': 'dashboard',
      'attendance_records': 'attendance-records',
      'global_attendance': 'global-attendance',
      'global_attendance_records': 'global-records',
      'student_admissions': 'admissions',
      'admit_card_builder': 'admit-cards',
      'id_card_builder': 'id-cards',
      'qr_generator': 'qr-generator',
      'library_analytics': 'library-analytics',
      'library_books': 'library-books',
      'library_transactions': 'library-transactions',
      'staff_library': 'staff-library',
      'fees': 'finance',
      'fee_invoices': 'invoices',
      'fee_reports': 'fee-reports',
      'manage_classes': 'classes',
      'registration_builder': 'reg-builder',
      'student_performance_view': 'student-performance-view',
      'online_classes': 'online-classes',
      'institution_profile': 'institution-profile',
      'staff_profile': 'staff-profile',
      'sms_report': 'sms-report',
      'sms_debug': 'sms-debug',
      'audit_logs': 'audit-logs',
      'system_backups': 'system-backups',
      'settings/module_management': 'module-management',
      'settings/staff_management': 'staff-management',
      'settings/role_management': 'role-management'
    };

    const REVERSE_SHORT_NAMES = {};
    for (let key in MODULE_SHORT_NAMES) {
      REVERSE_SHORT_NAMES[MODULE_SHORT_NAMES[key]] = key + '.php';
    }

    const TRANSIENT_QUERY_KEYS = new Set(['activated', 'sync_license', 'sync']);

    function isTransientQueryKey(key) {
      return TRANSIENT_QUERY_KEYS.has(key);
    }

    // Helper: Normalize module name for fetching (ensure .php before query params)
    function getModuleFile(u) {
      if (!u || u === 'dashboard') return 'dashboard_home.php';
      let parts = u.split('?');
      let file = parts[0].replace(/\.php$/, '');
      let query = parts.length > 1 ? '?' + parts.slice(1).join('?') : '';

      if (REVERSE_SHORT_NAMES[file]) {
        return REVERSE_SHORT_NAMES[file] + query;
      }
      if (u.includes('.php')) {
        return u;
      }
      file = file.replace(/-/g, '_');
      return file + '.php' + query;
    }

    // Helper: Format clean URL path for address bar display (hides student_management)
    // Helper: Dynamic App Base Path
    function getAppBasePath() {
      let pathname = window.location.pathname;
      let appBase = '/scholaraims';
      let smIdx = pathname.indexOf('/student_management');
      if (smIdx !== -1) {
        appBase = pathname.substring(0, smIdx);
      } else {
        let pParts = pathname.split('/').filter(Boolean);
        if (pParts.length > 0) appBase = '/' + pParts[0];
      }
      if (appBase === '/' || !appBase) appBase = '';
      return appBase;
    }

    // Helper: Dynamic AJAX target URL
    function getAjaxTargetUrl(fileUrl) {
      let base = getAppBasePath();
      let cleanFile = (fileUrl || '').replace(/^\/+/, '');
      if (cleanFile.startsWith('student_management/')) {
        return (base ? base + '/' : '/') + cleanFile;
      }
      return (base ? base + '/student_management/' : '/student_management/') + cleanFile;
    }

    // Helper: Format clean URL path for address bar display (hides student_management)
    function getCleanDisplayUrl(u) {
      if (!u) u = 'dashboard';
      let parts = u.split('?');
      let file = parts[0].replace(/\.php$/, '');
      file = MODULE_SHORT_NAMES[file] || MODULE_SHORT_NAMES[file.split('/').pop()] || file.split('/').pop().replace(/_/g, '-');
      let query = parts.length > 1 ? '?' + parts.slice(1).join('?') : '';

      let pathname = window.location.pathname;
      let appBase = '/scholaraims';
      let smIdx = pathname.indexOf('/student_management');
      if (smIdx !== -1) {
        appBase = pathname.substring(0, smIdx);
      } else {
        let pParts = pathname.split('/').filter(Boolean);
        if (pParts.length > 0) appBase = '/' + pParts[0];
      }
      if (appBase === '/' || !appBase) appBase = '';

      return appBase + '/' + file + query;
    }

    // --- Global CSRF Synchronization ---
    window.updateCsrfState = function (newToken) {
      if (!newToken) return;
      window.currentCsrfToken = newToken;
      $('meta[name="csrf-token"]').attr('content', newToken);
      $('#module-content input[name="csrf_token"]').val(newToken);
      // Update any open modals (which might be outside #module-content)
      $('.modal input[name="csrf_token"]').val(newToken);
      console.log("CSRF Handshake Synchronized.");
    };

    // Helper: Find and highlight active sidebar link item
    function setActiveSidebarItem(url, element) {
      $('.sidebar-link').removeClass('active');
      $('.sidebar-item').removeClass('selected active');

      if (element) {
        const $el = $(element);
        $el.addClass('active');
        $el.closest('.sidebar-item').addClass('selected active');
        return $el;
      }

      if (!url) return null;

      const fileUrl = getModuleFile(url);
      const cleanUrl = getCleanDisplayUrl(url).split('/').pop();
      const rawName = url.split('?')[0].replace(/\.php$/, '');
      const fileBase = fileUrl.split('?')[0].replace(/\.php$/, '');
      const fileBaseName = fileBase.split('/').pop();

      let matched = null;

      $('.sidebar-link').each(function () {
        const onclickAttr = $(this).attr('onclick') || '';
        const hrefAttr = $(this).attr('href') || '';
        const moduleAttr = $(this).data('module') || '';
        const targetStr = (onclickAttr + ' ' + hrefAttr + ' ' + moduleAttr).toLowerCase();

        if (
          targetStr.includes("'" + rawName.toLowerCase() + "'") ||
          targetStr.includes("'" + fileBase.toLowerCase() + "'") ||
          targetStr.includes("'" + fileBaseName.toLowerCase() + "'") ||
          targetStr.includes("'" + cleanUrl.toLowerCase() + "'") ||
          targetStr.includes(fileBaseName.toLowerCase() + '.php') ||
          targetStr.includes(rawName.replace(/-/g, '_').toLowerCase()) ||
          targetStr.includes(fileBase.replace(/_/g, '-').toLowerCase())
        ) {
          $(this).addClass('active');
          $(this).closest('.sidebar-item').addClass('selected active');
          matched = $(this);
          return false;
        }
      });

      return matched;
    }

    function normalizeModuleCspNonces(response) {
      if (typeof response !== 'string') return response;
      const nonceEl = document.querySelector('script[nonce], style[nonce]');
      const activeNonce = nonceEl ? (nonceEl.nonce || nonceEl.getAttribute('nonce')) : '';
      if (!activeNonce) return response;

      let html = response.replace(/<(script|style)\b([^>]*?)\snonce=(["']).*?\3/gi, '<$1$2 nonce="' + activeNonce + '"');
      html = html.replace(/<(script|style)\b(?![^>]*\bnonce=)/gi, '<$1 nonce="' + activeNonce + '"');
      return html;
    }

    function renderModuleUnavailable(message) {
      const safeMessage = $('<div>').text(message || 'This module is disabled or you do not have access.').html();
      try { localStorage.removeItem('sa_active_module'); } catch(e) {}
      $('#top-loader').removeClass('loading').addClass('finished');
      $('#module-content').html(
        '<div class="alert alert-warning d-flex align-items-center gap-2">' +
        '<i class="ti ti-lock"></i><span>' + safeMessage + '</span>' +
        '</div>'
      );
      $('#module-content').removeClass('is-loading');
      setTimeout(() => { $('#top-loader').removeClass('finished'); }, 700);
    }

    // Function to load modules
    function loadModule(url, element, pushState = true) {
      // Purge stale Bootstrap modal state left by the previous module.
      $('body > .modal').not('#smartConfirmModal, #smartPromptModal').each(function () {
        try { const inst = bootstrap.Modal.getInstance(this); if (inst) inst.dispose(); } catch(e) {}
        $(this).remove();
      });
      $('.modal-backdrop').remove();
      $('body').removeClass('modal-open sa-scroll-locked');

      const fileUrl = getModuleFile(url);
      currentModule = fileUrl;
      try {
        localStorage.setItem('sa_active_module', fileUrl);
      } catch(e) {}

      // Capture current sidebar scroll position & active element
      const sidebarScrollContainer = document.querySelector('.scroll-sidebar .simplebar-content-wrapper') || document.querySelector('.scroll-sidebar') || document.querySelector('.left-sidebar');
      const savedSidebarScroll = sidebarScrollContainer ? sidebarScrollContainer.scrollTop : 0;
      let activeItem = null;

      // Update active state in sidebar
      activeItem = setActiveSidebarItem(url, element);

      // Keep active sidebar item visible in view without jumping to top
      if (activeItem && activeItem.length && activeItem[0]) {
        const el = activeItem[0];
        const container = sidebarScrollContainer || document.querySelector('.scroll-sidebar');
        if (container) {
          const elRect = el.getBoundingClientRect();
          const containerRect = container.getBoundingClientRect();
          if (elRect.top < containerRect.top || elRect.bottom > containerRect.bottom) {
            el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          } else if (sidebarScrollContainer) {
            sidebarScrollContainer.scrollTop = savedSidebarScroll;
          }
        }
      }

      // Auto-close sidebar on mobile after selection
      if (window.innerWidth < 1200) {
        $("body").removeClass("show-sidebar");
        $("#main-wrapper").removeClass("show-sidebar");
      }

      // Show loader
      $('#top-loader').removeClass('finished').addClass('loading');
      $('#module-content').addClass('is-loading');

      // PUSH STATE TO BROWSER HISTORY (Clean URL without student_management, index.php or .php)
      if (pushState) {
        const displayUrl = getCleanDisplayUrl(url);
        window.history.pushState({ module: fileUrl }, '', displayUrl);
      }

      // Fetch content with cache-busting timestamp - target physical student_management/ path
      let ajaxTarget = getAjaxTargetUrl(fileUrl);
      const requestUrl = ajaxTarget + (ajaxTarget.includes('?') ? '&' : '?') + 't=' + new Date().getTime();
      $.ajax({
        url: requestUrl,
        type: 'GET',
        data: { ajax: 1 },
        cache: false, 
        success: function (response) {
          // Handle JSON License Errors
          if (typeof response === 'object' && response.status === 'license_error') {
            window.location.href = response.redirect;
            return;
          }

          if (typeof response === 'object' && (response.status === 'error' || response.success === false)) {
            renderModuleUnavailable(response.message || 'This module is disabled or you do not have access.');
            return;
          }

          // Check if the response is actually the login page (happens on session timeout)
          if (typeof response === 'string' && response.includes('id="togglePassword"') && response.includes('name="email"') && response.includes('name="password"')) {
            console.warn("Session expired or unauthorized access detected. Redirecting to login...");
            window.location.reload(); // Force full page reload to trigger PHP redirect to login.
            return;
          }

          if (typeof response === 'string' && response.trim() === 'Access Denied.') {
            renderModuleUnavailable();
            return;
          }

          $('.modal-backdrop').remove();
          $('body').removeClass('modal-open').css({'overflow': '', 'padding-right': ''});
          $('#module-content').html(normalizeModuleCspNonces(response));
          if (typeof window.enhanceSearchBoxes === 'function') {
            window.enhanceSearchBoxes($('#module-content')[0]);
          }
          $('#top-loader').removeClass('loading').addClass('finished');
          $('#module-content').removeClass('is-loading');

          // Restore sidebar scroll position
          if (sidebarScrollContainer) {
            sidebarScrollContainer.scrollTop = savedSidebarScroll;
          }

          // Reset loader state after it fades out
          setTimeout(() => {
            $('#top-loader').removeClass('finished');
          }, 700);
        },
        error: function (xhr, status, error) {
          if (xhr.status === 401) {
            window.location.href = '<?php echo getLoginUrl(); ?>';
            return;
          }
          if (xhr.status === 403 || xhr.status === 404) {
            renderModuleUnavailable(xhr.status === 404 ? 'This module page was not found.' : 'This module is disabled or you do not have access.');
            return;
          }
          console.error("Error loading module:", error);
          $('#top-loader').removeClass('loading').addClass('finished');
          $('#module-content').html('<div class="alert alert-danger">Error loading content. Please refresh the page and try again.</div>');
          $('#module-content').removeClass('is-loading');
        }
      });
    }

    // Handle Back/Forward Browser Buttons
    window.onpopstate = function (event) {
      if (event.state && event.state.module) {
        loadModule(event.state.module, null, false);
      } else {
        const urlParams = new URLSearchParams(window.location.search);
        let rawModule = urlParams.get('module');
        if (!rawModule) {
          let pathname = window.location.pathname;
          let pParts = pathname.split('/').filter(Boolean);
          let lastPart = pParts.pop() || '';
          if (lastPart && lastPart !== 'scholaraims' && lastPart !== 'student_management' && lastPart !== 'index.php' && lastPart !== 'index') {
            rawModule = lastPart;
          }
        }
        if (!rawModule) rawModule = 'dashboard';
        let fileToLoad = getModuleFile(rawModule);

        let params = [];
        for (const [key, value] of urlParams) {
          if (key !== 'module' && !isTransientQueryKey(key)) {
            params.push(key + '=' + encodeURIComponent(value));
          }
        }
        if (params.length > 0) {
          fileToLoad += (fileToLoad.includes('?') ? '&' : '?') + params.join('&');
        }

        loadModule(fileToLoad, null, false);
      }
    };

    document.addEventListener('click', function(e) {
      const createQuizBtn = e.target.closest('#btnFloatingCreateQuiz');
      if (createQuizBtn) {
        e.preventDefault();
        loadModule('create_quiz.php');
        return;
      }

      const addOnlineClassBtn = e.target.closest('#btnFloatingAddOnlineClass');
      if (addOnlineClassBtn) {
        const modalEl = document.getElementById('addClassModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
          e.preventDefault();
          bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
      }
    });

    // Handle form submissions inside the dynamic content area
    $(document).on('submit', '#module-content form', function (e) {
      // EXEMPT setup wizard from global handler - it has its own logic
      if (this.id === 'setupWizardForm') return;
      // EXEMPT forms that handle their own AJAX submission
      if ($(this).data('ajax-self') || $(this).attr('data-ajax-self') !== undefined) return;

      e.preventDefault();
      var form = $(this);
      var action = form.attr('action');
      var url = action;

      // If action is empty or #, use current module (preserve parameters)
      if (!url || url === '#' || url === '') {
        url = currentModule;
      }

      var method = (form.attr('method') || form.prop('method') || 'GET').toUpperCase();

      // For GET forms (like filters), use serialization
      if (method.toUpperCase() === 'GET') {
        var data = form.serialize();
        var fullUrl = url + (url.includes('?') ? '&' : '?') + data;
        loadModule(fullUrl);
        return;
      }

      // For POST forms
      var formData = new FormData(this);
      var submitter = e.originalEvent && e.originalEvent.submitter;
      if (submitter && submitter.name) {
        formData.append(submitter.name, submitter.value || '1');
      }

      // Append ajax=1 to URL for the backend to know
      var postUrl = getAjaxTargetUrl(url);
      if (postUrl.indexOf('?') !== -1) {
        postUrl += '&ajax=1';
      } else {
        postUrl += '?ajax=1';
      }

      $('#top-loader').removeClass('finished').addClass('loading');
      $('#module-content').addClass('is-loading');

      $.ajax({
        url: postUrl,
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        cache: false,
        success: function (response) {
          // Handle JSON License Errors
          if (typeof response === 'object' && response.status === 'license_error') {
            window.location.href = response.redirect;
            return;
          }

          $('#module-content').html(normalizeModuleCspNonces(response));
          $('#top-loader').removeClass('loading').addClass('finished');
          $('#module-content').removeClass('is-loading');

          // Reset loader state after it fades out
          setTimeout(() => {
            $('#top-loader').removeClass('finished');
          }, 700);
          $('.modal-backdrop').remove();
          $('body').removeClass('modal-open');
          $('body').removeClass('sa-scroll-locked');
        },
        error: function (xhr, status, error) {
          if (xhr.status === 401) {
            window.location.href = '<?php echo getLoginUrl(); ?>';
            return;
          }
          console.error("Error submitting form:", error);
          $('#top-loader').removeClass('loading').addClass('finished');
          $('#module-content').html('<div class="alert alert-danger">Error processing form submission. Please try again.</div>');
          $('#module-content').removeClass('is-loading');
        }
      });
    });

    // Handle Dynamic Logout
    function handleLogout() {
      const currentPath = window.location.pathname + window.location.search;
      window.location.href = '../auth/logout.php?redirect=' + encodeURIComponent(currentPath);
    }

    document.addEventListener('click', function (e) {
      const sidebarBtn = e.target.closest('.sidebartoggler, #headerCollapse, #sidebarCollapse');
      if (sidebarBtn) {
        e.preventDefault();
        e.stopPropagation();
        $('#main-wrapper').toggleClass('show-sidebar');
        if (window.innerWidth >= 1200) {
          $('#main-wrapper').toggleClass('mini-sidebar');
        }
        return;
      }

      // Close sidebar when clicking outside on mobile devices
      if (window.innerWidth < 1200 && $('#main-wrapper').hasClass('show-sidebar')) {
        if (!e.target.closest('.left-sidebar')) {
          $('#main-wrapper').removeClass('show-sidebar');
        }
      }

      const moduleLink = e.target.closest('a.sidebar-link[data-module], a.profile-menu-item-clean[data-module], .js-search-result[data-module], .js-btn-load-module[data-module], .js-load-module[data-module], [data-fees-action="load-module"][data-module], [data-attendance-action="load-module"][data-module], [data-global-attendance-action="load-module"][data-module], [data-action="load-module"][data-module], [data-nav-module]');
      if (moduleLink) {
        e.preventDefault();
        const targetModule = moduleLink.dataset.module || moduleLink.dataset.navModule;
        if (targetModule) {
          loadModule(targetModule, moduleLink);
        }
        return;
      }

      if (e.target.closest('.js-open-session-modal')) {
        e.preventDefault();
        openSessionModal();
        return;
      }

      if (e.target.closest('.js-toggle-search-modal')) {
        toggleSearchModal();
        return;
      }

      if (e.target.closest('.js-open-compose-sms')) {
        openComposeSmsModal();
        return;
      }

      if (e.target.closest('.js-handle-logout')) {
        e.preventDefault();
        handleLogout();
      }
    });

    // Load default module on page load
    $(document).ready(function () {
      const urlParams = new URLSearchParams(window.location.search);
      let rawModule = urlParams.get('module');

      if (!rawModule) {
        let pathname = window.location.pathname;
        let pParts = pathname.split('/').filter(Boolean);
        let lastPart = pParts.pop() || '';
        if (lastPart && lastPart !== 'scholaraims' && lastPart !== 'student_management' && lastPart !== 'index.php' && lastPart !== 'index') {
          rawModule = lastPart;
        }
      }

      // Check localStorage if no specific module in URL
      if (!rawModule) {
        try {
          const savedMod = localStorage.getItem('sa_active_module');
          if (savedMod) {
            rawModule = savedMod;
          }
        } catch(e) {}
      }

      if (!rawModule) rawModule = 'dashboard';

      let fileToLoad = getModuleFile(rawModule);
      let cleanDisplayUrl = getCleanDisplayUrl(rawModule);

      let extraParams = [];
      for (const [key, value] of urlParams) {
        if (key !== 'module' && key !== 'welcome_token' && key !== 'demo_welcome' && !isTransientQueryKey(key)) {
          extraParams.push(key + '=' + encodeURIComponent(value));
        }
      }

      if (extraParams.length > 0) {
        cleanDisplayUrl += (cleanDisplayUrl.includes('?') ? '&' : '?') + extraParams.join('&');
        fileToLoad += (fileToLoad.includes('?') ? '&' : '?') + extraParams.join('&');
      }

      window.history.replaceState({ module: fileToLoad }, '', cleanDisplayUrl);

      loadModule(fileToLoad, null, false);
    });

    // --- Global SMS Background Worker (FIX #31: Process Queue without manual refresh) ---
    (function () {
      window.autoSendSmsEnabled = <?php echo (int) $auto_send_sms; ?>;

      window.processSMSQueue = function (force = false) {
        if (window.isSMSProcessing && !force) {
          console.log("SMS Worker: Already processing, skipping...");
          return;
        }
        
        console.log("SMS Worker: Initiating queue process... (Force: " + force + ")");
        window.isSMSProcessing = true;

        const fd = new FormData();
        fd.append('action', 'process_sms_queue');
        fd.append('limit', '<?php echo intval($gas_settings['sms_batch_size'] ?? 10); ?>');
        fd.append('csrf_token', window.currentCsrfToken);

        $.ajax({
          url: 'sms_worker.php',
          type: 'POST',
          data: fd,
          processData: false,
          contentType: false,
          timeout: 25000,
          success: function (resp) {
            console.log("SMS Worker Result:", resp);
            
            // Defensive update for Monitoring Console if it exists in DOM
            if (resp.success && resp.counts && typeof window.updateSmsStatsUI === 'function') {
                window.updateSmsStatsUI(resp.counts);
            }

            if (resp.success && resp.remaining > 0) {
              console.log("SMS Worker: " + resp.remaining + " messages remaining. Scheduling next batch...");
              // Continue processing in background with slight delay to prevent server strain
              setTimeout(() => { window.processSMSQueue(true); }, <?php echo intval($gas_settings['sms_batch_delay'] ?? 1500); ?>);
            } else {
              window.isSMSProcessing = false;
              if (resp.success) console.log("SMS Worker: Queue empty or batch finished.");
            }
          },
          error: function (xhr, status, err) {
            console.error("SMS Worker Error:", status, err);
            window.isSMSProcessing = false;
          }
        });
      };

      // Automatically start heartbeat if enabled
      setInterval(() => { 
        if (window.autoSendSmsEnabled) {
          window.processSMSQueue(); 
        }
      }, 15000);

      // Run once on load if enabled
      if (window.autoSendSmsEnabled) {
        setTimeout(() => { window.processSMSQueue(); }, 2000);
      }
    })();
  </script>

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
  <div class="search-modal-overlay" id="searchOverlay">
    <div class="search-modal">
      <div class="search-header">
        <i class="ti ti-search search-input-icon"></i>
        <div class="position-relative flex-grow-1 d-flex align-items-center me-2">
          <input type="text" id="globalSearchInput" class="search-input"
            placeholder="Search students, modules, or invoices..." autocomplete="off" style="padding-right: 28px !important;">
          <button type="button" id="globalSearchClearBtn" class="btn-search-clear" style="display: none; position: absolute; right: 4px; top: 50%; transform: translateY(-50%); width: 22px; height: 22px; border-radius: 50%; background: #e2e8f0; color: #64748b; border: none; align-items: center; justify-content: center; cursor: pointer; padding: 0; transition: all 0.2s; z-index: 10;" aria-label="Clear search">
            <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
          </button>
        </div>
        <div class="d-flex gap-1 align-items-center">
          <span class="kbd-hint js-toggle-search-modal" style="cursor: pointer;">ESC</span>
        </div>
      </div>
      <div class="search-results" id="searchResults">
        <div class="p-4 text-center text-muted">
          <i class="ti ti-keyboard mb-2 sa-empty-search-icon"></i>
          <p class="mb-0">Type something to search...</p>
        </div>
      </div>
      <div class="search-footer">
        <span><span class="kbd-hint">↑↓</span> Navigate</span>
        <span><span class="kbd-hint">ENTER</span> Select</span>
        <span><span class="kbd-hint js-toggle-search-modal">ESC</span> Close</span>
      </div>
    </div>
  </div>

  <script nonce="<?php echo CSP_NONCE; ?>">
    var searchTimeout = null;
    var selectedIdx = -1;
    function escapeHtml(text) {
      return String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    }
    function escapeRegExp(text) {
      return String(text).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function renderDefaultQuickNav() {
      const quickNav = `
        <div class="px-3 py-2 text-muted small fw-bold text-uppercase border-bottom">Quick Navigation</div>
        <div class="search-item js-search-result" data-url="dashboard_home.php"><div class="search-item-icon"><i class="ti ti-layout-dashboard"></i></div><div class="search-item-content"><span class="search-item-title">Dashboard</span><span class="search-item-meta">Main Overview</span></div></div>
        <div class="search-item js-search-result" data-url="students.php"><div class="search-item-icon"><i class="ti ti-users"></i></div><div class="search-item-content"><span class="search-item-title">Students</span><span class="search-item-meta">Manage Records</span></div></div>
        <div class="search-item js-search-result" data-url="fees.php"><div class="search-item-icon"><i class="ti ti-cash"></i></div><div class="search-item-content"><span class="search-item-title">Finance & Fees</span><span class="search-item-meta">Challans & Billing</span></div></div>
        <div class="search-item js-search-result" data-url="settings/module_management.php"><div class="search-item-icon"><i class="ti ti-settings-automation"></i></div><div class="search-item-content"><span class="search-item-title">Settings</span><span class="search-item-meta">Customize Portal</span></div></div>
      `;
      $('#searchResults').html(quickNav);
      selectedIdx = -1;
    }

    function toggleSearchModal() {
      const overlay = $('#searchOverlay');

      if (!overlay.is(':visible')) {
        overlay.addClass('is-open');
        $('#globalSearchInput').val('').focus();
        $('#globalSearchClearBtn').hide();
        renderDefaultQuickNav();
      } else {
        overlay.removeClass('is-open');
      }
    }

    // Shortcut Ctrl+K
    $(document).on('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
        e.preventDefault();
        toggleSearchModal();
      }
      if (e.key === 'Escape' && $('#searchOverlay').is(':visible')) {
        toggleSearchModal();
      }
    });

    $(document).on('click', '#globalSearchClearBtn', function (e) {
      e.preventDefault();
      e.stopPropagation();
      $('#globalSearchInput').val('').focus();
      $(this).hide();
      renderDefaultQuickNav();
    });

    $('#globalSearchInput').on('input', function () {
      const q = $(this).val().trim();
      clearTimeout(searchTimeout);

      if (q.length > 0) {
        $('#globalSearchClearBtn').css('display', 'inline-flex');
      } else {
        $('#globalSearchClearBtn').hide();
      }

      if (q.length === 0) {
        renderDefaultQuickNav();
        return;
      }

      if (q.length < 2) {
        $('#searchResults').html('<div class="p-4 text-center text-muted"><p class="mb-0">Keep typing...</p></div>');
        return;
      }

      searchTimeout = setTimeout(() => {
        $('#searchResults').html('<div class="p-4 text-center"><span class="spinner-border spinner-border-sm text-primary"></span></div>');

        fetch(`api/global_search.php?q=${encodeURIComponent(q)}`)
          .then(r => r.json())
          .then(data => {
            if (data.length === 0) {
              $('#searchResults').html('<div class="p-4 text-center text-muted"><p class="mb-0">No results found.</p></div>');
              return;
            }

            let html = '';
            const qRegex = new RegExp(`(${escapeRegExp(q)})`, 'gi');
            data.forEach((item, index) => {
              const hTitle = escapeHtml(item.title).replace(qRegex, '<span class="text-primary fw-bold">$1</span>');
              const hMeta = escapeHtml(item.meta).replace(qRegex, '<span class="text-primary">$1</span>');
              html += `
                            <div class="search-item js-search-result" data-index="${index}" data-url="${escapeHtml(item.url)}">
                                <div class="search-item-icon">
                                    <i class="${escapeHtml(item.icon)}"></i>
                                </div>
                                <div class="search-item-content">
                                    <span class="search-item-title">${hTitle}</span>
                                    <span class="search-item-meta">${hMeta}</span>
                                </div>
                                <span class="search-item-type">${escapeHtml(item.type)}</span>
                            </div>
                        `;
            });
            $('#searchResults').html(html);
            selectedIdx = -1;
          });
      }, 300);
    });

    $('#globalSearchInput').on('keydown', function (e) {
      const items = $('.search-item');
      if (items.length === 0) return;

      if (e.key === 'ArrowDown') {
        e.preventDefault();
        selectedIdx = (selectedIdx + 1) % items.length;
        updateActiveItem();
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        selectedIdx = (selectedIdx - 1 + items.length) % items.length;
        updateActiveItem();
      } else if (e.key === 'Enter') {
        e.preventDefault();
        if (selectedIdx > -1) {
          // Safer way to get the URL without regex fragility
          const item = $(items[selectedIdx]);
          const url = item.data('url') || '';
          if (url) {
            handleSearchResult(url);
          }
        }
      }
    });

    $('#searchOverlay').on('click', function (e) {
      if (e.target === this) {
        toggleSearchModal();
        return;
      }

      const item = e.target.closest('.js-search-result');
      if (item) handleSearchResult(item.dataset.url);
    });

    function updateActiveItem() {
      $('.search-item').removeClass('active');
      const item = $(`.search-item[data-index="${selectedIdx}"]`);
      item.addClass('active');
      item[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    function handleSearchResult(url) {
      toggleSearchModal();
      loadModule(url);
    }
  </script>


  <!-- Global Compose SMS Modal -->
  <div class="search-modal-overlay" id="composeSmsOverlay">
    <div class="search-modal sa-compose-modal">
      <div class="px-4 py-3 d-flex align-items-center justify-content-between border-bottom sa-compose-header">
        <div class="d-flex align-items-center gap-2">
          <i class="ti ti-message-2-share sa-compose-icon"></i>
          <h6 class="m-0 fw-700 sa-compose-title">Messenger</h6>
        </div>
        <div class="d-flex align-items-center gap-2">
          <span class="kbd-hint js-close-compose-sms sa-compose-esc">ESC</span>
        </div>
      </div>

      <div class="p-4 sa-compose-body">
        <!-- Recipient Input -->
        <div class="mb-4">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <label class="small fw-700 text-slate-500 text-uppercase sa-compose-label">Recipient</label>
            <span id="selectedRecipientTag" class="badge rounded-pill bg-indigo-50 text-indigo-600 px-2 py-1 d-none sa-compose-tag">Student Linked</span>
          </div>
          <div class="position-relative">
            <input type="text" id="smsStudentSearch" class="form-control-saas"
              placeholder="Search student or type name..." autocomplete="off">
            <i class="ti ti-search position-absolute sa-compose-search-icon"></i>
            <div id="smsSearchSuggestions" class="sms-suggestions-container-saas"></div>
          </div>
        </div>

        <div class="row g-3 mb-4">
          <div class="col-7">
            <label class="small fw-700 text-slate-500 text-uppercase mb-2 d-block sa-compose-label">Phone Number</label>
            <div class="iti-container-saas">
              <input type="tel" id="smsPhoneInput" class="form-control-saas w-100">
            </div>
          </div>
          <div class="col-5">
            <label class="small fw-700 text-slate-500 text-uppercase mb-2 d-block sa-compose-label">Channel</label>
            <select id="smsMessagingMode" class="form-select-saas">
              <option value="sms">SMS Text</option>
              <option value="whatsapp">WhatsApp</option>
              <option value="email">Email</option>
            </select>
          </div>
          <input type="hidden" id="smsStudentId" value="">
        </div>

        <!-- Email Specific Field: Subject -->
        <div id="emailSubjectContainer" class="mb-4 d-none">
          <label class="small fw-700 text-slate-500 text-uppercase mb-2 d-block sa-compose-label">Email Subject</label>
          <input type="text" id="emailSubjectInput" class="form-control-saas" placeholder="Enter email subject...">
        </div>

        <!-- Alternate Contact Info (For Email) -->
        <div id="emailAddressContainer" class="mb-4 d-none">
          <label class="small fw-700 text-slate-500 text-uppercase mb-2 d-block sa-compose-label">Email Address</label>
          <input type="email" id="emailAddressInput" class="form-control-saas" placeholder="example@email.com">
        </div>

        <div class="mb-4">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <label class="small fw-700 text-slate-500 text-uppercase sa-compose-label">Message Content</label>
            <div class="d-flex gap-1" id="dynamicTagsHelper">
              <button class="tag-helper-btn js-insert-sms-tag" data-tag="[Student Name]"
                title="Insert student name">Name</button>
              <button class="tag-helper-btn js-insert-sms-tag" data-tag="[Student Class/Year]"
                title="Insert class/year">Class</button>
              <button class="tag-helper-btn js-insert-sms-tag" data-tag="[Roll No]"
                title="Insert roll number">Roll</button>
              <button class="tag-helper-btn js-insert-sms-tag" data-tag="[Time]" title="Insert current time">Time</button>
              <button class="tag-helper-btn js-insert-sms-tag" data-tag="[Date]" title="Insert current date">Date</button>
            </div>
          </div>
          <div class="position-relative">
            <textarea id="smsMessageContent" class="form-control-saas sa-no-resize" rows="4" placeholder="Type your message here..."></textarea>
            <div class="char-count-saas" id="charCount">0 characters</div>
          </div>
        </div>

        <button class="btn-primary-saas w-100" id="sendSmsBtn">
          <span>Send Message Now</span>
          <i class="ti ti-send sa-send-icon"></i>
        </button>
        <div class="mt-3 text-center d-flex align-items-center justify-content-center gap-1 opacity-50 sa-compose-footnote">
          <i class="ti ti-lock"></i>
          End-to-End Audit Trail Enabled
        </div>
      </div>
    </div>
  </div>

  <script nonce="<?php echo CSP_NONCE; ?>">
    var smsIti = null;

    function openComposeSmsModal() {
      const overlay = $('#composeSmsOverlay');
      overlay.addClass('is-open');

      if (!smsIti) {
        const input = document.querySelector("#smsPhoneInput");
        smsIti = window.intlTelInput(input, {
          separateDialCode: true,
          preferredCountries: ["pk", "ae", "sa", "us"],
          utilsScript: "https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/js/utils.js"
        });
      }

      // Context Discovery: Look for current student details in the DOM
      const context = document.querySelector('#messenger-context');
      if (context) {
        const name = context.getAttribute('data-name');
        const phone = context.getAttribute('data-phone');
        const sid = context.getAttribute('data-student-id');

        $('#smsStudentSearch').val(name);
        smsIti.setNumber(phone);
        $('#smsStudentId').val(sid);
        $('#selectedRecipientTag').removeClass('d-none');
      } else {
        $('#smsStudentSearch').val('');
        $('#smsPhoneInput').val('');
        $('#smsStudentId').val('');
        $('#selectedRecipientTag').addClass('d-none');
      }

      $('#smsMessageContent').val('').focus();
      $('#emailSubjectInput').val('New Notification from ScholarAims');
      $('#emailAddressInput').val('');
      $('#charCount').text('0 characters');
      $('#smsSearchSuggestions').hide();
      $('body').addClass('sa-scroll-locked');
      toggleMessengerFields(); // Reset field visibility
    }

    function toggleMessengerFields() {
      const mode = $('#smsMessagingMode').val();
      if (mode === 'email') {
        $('#emailSubjectContainer').removeClass('d-none');
        $('#emailAddressContainer').removeClass('d-none');
        // Hide phone row if email is pure
        $('#smsPhoneInput').closest('.col-7').addClass('d-none');
      } else {
        $('#emailSubjectContainer').addClass('d-none');
        $('#emailAddressContainer').addClass('d-none');
        $('#smsPhoneInput').closest('.col-7').removeClass('d-none');
      }
    }

    function insertSmsTag(tag) {
      const textarea = document.getElementById('smsMessageContent');
      const start = textarea.selectionStart;
      const end = textarea.selectionEnd;
      const text = textarea.value;
      const before = text.substring(0, start);
      const after = text.substring(end, text.length);
      textarea.value = (before + tag + after);
      textarea.selectionStart = textarea.selectionEnd = start + tag.length;
      textarea.focus();

      // Trigger character count calculation manually
      $('#smsMessageContent').trigger('input');
    }

    function closeComposeSmsModal() {
      $('#composeSmsOverlay').removeClass('is-open');
      $('body').removeClass('sa-scroll-locked');
    }

    // Handle student search in SMS modal
    $('#smsStudentSearch').on('input', function () {
      const val = $(this).val();
      if (val.length < 2) { $('#smsSearchSuggestions').hide(); return; }

      $.get('api/global_search.php', { q: val }, function (res) {
        let html = '';
        const students = res.filter(i => i.type === 'student');
        if (students.length === 0) { $('#smsSearchSuggestions').hide(); return; }

        students.forEach(s => {
          const phone = s.phone || (s.meta.match(/📞\s*([0-9+]+)/) ? s.meta.match(/📞\s*([0-9+]+)/)[1] : '');
          const email = s.email || (s.meta.match(/📧\s*([^\s|<]+)/) ? s.meta.match(/📧\s*([^\s|<]+)/)[1] : '');
          const id = s.student_id || s.id || (s.url.match(/student_id=(\d+)/) ? s.url.match(/student_id=(\d+)/)[1] : '');

          html += `
                    <div class="p-2 border-bottom cursor-pointer hover-bg-light js-select-sms-recipient sa-clickable" data-name="${escapeHtml(s.title)}" data-phone="${escapeHtml(phone)}" data-id="${escapeHtml(id)}" data-email="${escapeHtml(email)}">
                        <div class="fw-bold small">${escapeHtml(s.title)}</div>
                        <div class="text-muted sa-suggestion-meta">${escapeHtml(s.meta)}</div>
                    </div>
                `;
        });
        $('#smsSearchSuggestions').html(html).show();
      });
    });

    function selectSmsRecipient(name, phone, id, email = '') {
      $('#smsStudentSearch').val(name);
      smsIti.setNumber(phone);
      $('#smsStudentId').val(id);
      $('#emailAddressInput').val(email);
      $('#smsSearchSuggestions').hide();
    }

    $('#smsMessageContent').on('input', function () {
      $('#charCount').text($(this).val().length + ' characters');
    });

    $('#composeSmsOverlay').on('click', function (e) {
      if (e.target === this) {
        closeComposeSmsModal();
        return;
      }

      if (e.target.closest('.js-close-compose-sms')) {
        closeComposeSmsModal();
        return;
      }

      const tagBtn = e.target.closest('.js-insert-sms-tag');
      if (tagBtn) {
        insertSmsTag(tagBtn.dataset.tag);
        return;
      }

      const recipient = e.target.closest('.js-select-sms-recipient');
      if (recipient) {
        selectSmsRecipient(recipient.dataset.name, recipient.dataset.phone, recipient.dataset.id, recipient.dataset.email);
      }
    });

    $('#smsMessagingMode').on('change', toggleMessengerFields);
    $('#sendSmsBtn').on('click', sendCustomSms);

    function sendCustomSms() {
      const phone = smsIti.getNumber();
      const msg = $('#smsMessageContent').val();
      const mode = $('#smsMessagingMode').val();
      const sid = $('#smsStudentId').val();
      const email = $('#emailAddressInput').val();
      const subject = $('#emailSubjectInput').val();

      if (mode !== 'email') {
        if (!phone || !msg) {
          window.showToast('Please provide a recipient phone and message content', 'warning');
          return;
        }
      } else {
        if (!email || !msg || !subject) {
          window.showToast('Please provide email address, subject and message content', 'warning');
          return;
        }
      }

      const btn = $('#sendSmsBtn');
      btn.prop('disabled', true).html('SENDING... <i class="ti ti-loader-2 icon-spin ms-1"></i>');

      $.ajax({
        url: 'api/send_custom_sms.php',
        type: 'POST',
        data: {
          phone: phone,
          message: msg,
          mode: mode,
          student_id: sid,
          email: email,
          subject: subject,
          csrf_token: window.currentCsrfToken || $('meta[name="csrf-token"]').attr('content')
        },
        dataType: 'json',
        success: function (res) {
          btn.prop('disabled', false).html('<span>SEND MESSAGE</span><i class="ti ti-send"></i>');
          if (res.status === 'success') {
            window.showToast('Success! Message queued for delivery.', 'success');
            closeComposeSmsModal();
            if (typeof window.processSMSQueue === 'function') {
              window.processSMSQueue(true); // Force process immediately
            }
          } else {
            window.showToast(res.message || 'Unable to send message', 'error');
          }
        },
        error: function () {
          btn.prop('disabled', false).html('<span>SEND MESSAGE</span><i class="ti ti-send"></i>');
          window.showToast('System Error: Unable to reach messaging server', 'error');
        }
      });
    }

    // Re-bind Escape key for new modal
    $(document).on('keydown', function (e) {
      if (e.key === 'Escape' && $('#composeSmsOverlay').is(':visible')) {
        closeComposeSmsModal();
      }
    });
  </script>

  <!-- Global Session Manager Modal (Shared Component) -->
  <?php include '../includes/layout/session_manager.php'; ?>

  <!-- Global Toast Notifications -->
  <?php include '../includes/toast_notifications.php'; ?>

  <!-- International Phone Support -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/js/intlTelInput.min.js"></script>
  <!-- Staff Management Controller -->
  <script src="assets/js/staff_management.js?v=<?php echo getAssetVersion(); ?>"></script>

  <!-- Universal Search Box Enhancer (Enter Trigger + Inline Clear Button + Reset) -->
  <script src="assets/js/search-box-enhancer.js?v=<?php echo getAssetVersion(); ?>"></script>
</body>
</html>
