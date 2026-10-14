<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/AuthService.php');
enforceCleanPublicRoute('verify_reset_otp.php', 'password-reset/verify');
if (!isset($_SESSION['reset_email']) || !isset($_SESSION['reset_otp'])) {
    header('Location: ' . getAppBaseUrl() . 'password-reset');
    exit;
}

$appBase = getAppBaseUrl();
$resetInstitutionId = (int)($_SESSION['reset_institution_id'] ?? 0);
$displayLogo = AuthService::getAuthLogoPath($conn, $appBase, $resetInstitutionId ?: null);
$displayBrandName = AuthService::getAuthBrandName($conn, $resetInstitutionId ?: null);
$user_email = $_SESSION['reset_email'];
$message = "";
$message_type = "";

if (isset($_SESSION['info'])) {
    $message = $_SESSION['info'];
    $message_type = "info";
    unset($_SESSION['info']);
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['verify'])) {
    require_once('../includes/security.php');
    if (!verifyCSRFToken()) {
        $message = "Invalid security token. Please refresh and try again.";
        $message_type = "danger";
    } else {
        $result = (new AuthService($conn))->verifyPasswordResetOTP(trim((string)($_POST['otp'] ?? '')));
        if ($result === 'valid') {
            header('Location: ' . $appBase . 'password-reset/new-password');
            exit;
        }

        $message = match ($result) {
            'expired' => 'OTP has expired. Please request a new one.',
            'attempts_exceeded' => 'Too many invalid codes. Please request a new one.',
            default => 'Invalid OTP. Please try again.',
        };
        $message_type = "danger";
    }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Verify OTP - Students Portal</title>
  <?php include '../includes/favicons.php'; ?>
  <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/assets/vendors/bootstrap/css/bootstrap.min.css" />
  <link rel="stylesheet" href="<?php echo $appBase; ?>auth/assets/css/auth_common.css" />
</head>

<body>
  <!-- Body Wrapper -->
  <div class="page-wrapper" id="main-wrapper" data-layout="vertical" data-navbarbg="skin6" data-sidebartype="full"
    data-sidebar-position="fixed" data-header-position="fixed">
    <div class="auth-shell position-relative d-flex align-items-center justify-content-center">
      <div class="d-flex align-items-center justify-content-center w-100">
        <div class="row justify-content-center w-100">
          <div class="col-sm-10 col-md-7 col-lg-5 col-xl-4">
            <div class="card auth-card mb-0">
              <div class="card-body">
                <a href="<?php echo $appBase; ?>" class="auth-logo">
                  <img src="<?php echo htmlspecialchars($displayLogo); ?>" alt="ScholarAIMS">
                </a>
                <div class="auth-brand"><?php echo htmlspecialchars($displayBrandName); ?></div>
                <h1 class="auth-title">Verify One-Time Password</h1>
                <p class="auth-hint">Enter the code sent to your registered email.</p>
                
                <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $message_type ?: 'danger'; ?>" role="alert">
                  <?php echo $message; ?>
                </div>
                <?php endif; ?>

                <div class="alert alert-success mb-4" role="alert">
                    We have sent a verification code to <strong><?php echo htmlspecialchars($user_email); ?></strong>
                </div>

                <form method="post" action="">
                   <?php require_once('../includes/security.php'); echo getCSRFTokenField(); ?>
                  <div class="mb-4">
                    <label for="otpInput" class="form-label">Enter OTP</label>
                    <input type="text" name="otp" class="form-control" id="otpInput" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="6-digit code" required>
                  </div>
                  <button type="submit" name="verify" class="btn btn-primary w-100 fs-5 mb-4">Verify</button>
                  <div class="d-flex align-items-center justify-content-center">
                    <a class="text-primary fw-bold" href="<?php echo htmlspecialchars($appBase . 'password-reset', ENT_QUOTES, 'UTF-8'); ?>">Resend OTP</a>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</body>
</html>
<?php 
if(isset($conn) && $conn instanceof mysqli) {
    if (@mysqli_ping($conn)) {
        $conn->close();
    }
}
?>
