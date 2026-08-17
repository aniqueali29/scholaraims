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

<?php require __DIR__ . '/views/layout/app_head.php'; ?>

<body>
  <div class="top-loader" id="top-loader"></div>
  <?php include '../includes/layout/loader.php'; ?>
  <div class="page-wrapper" id="main-wrapper" data-layout="vertical" data-navbarbg="skin6" data-sidebartype="full"
    data-sidebar-position="fixed" data-header-position="fixed">
    <!-- Sidebar Start -->
    <?php require __DIR__ . '/views/layout/sidebar.php'; ?>
    <!--  Sidebar End -->

    <!--  Main wrapper -->
    <div class="body-wrapper">
      <?php require __DIR__ . '/views/layout/navbar.php'; ?>

      <div class="container-fluid">

        <!-- Dynamic Content Area -->
        <div id="module-content">
          <!-- Default content will be loaded here -->
        </div>

      </div>
    </div>
  </div>

  <?php require __DIR__ . '/views/layout/app_footer.php'; ?>