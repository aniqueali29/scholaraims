<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
if (!isset($_SESSION['reset_email']) || !isset($_SESSION['reset_otp'])) {
    header("Location: reset_pass.php");
    exit;
}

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
        $entered_otp = $_POST['otp'];
        
        // Check Expiry (5 minutes)
        if (isset($_SESSION['reset_otp_time']) && (time() - $_SESSION['reset_otp_time'] > 300)) {
             $message = "OTP has expired. Please request a new one.";
             $message_type = "danger";
        } elseif ($entered_otp == $_SESSION['reset_otp']) {
            $_SESSION['otp_verified'] = true;
            header("Location: new_password.php");
            exit;
        } else {
            $message = "Invalid OTP. Please try again.";
            $message_type = "danger";
        }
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
  <link rel="stylesheet" href="../student_management/assets/vendors/bootstrap/css/bootstrap.min.css" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>

<body>
  <!-- Body Wrapper -->
  <div class="page-wrapper" id="main-wrapper" data-layout="vertical" data-navbarbg="skin6" data-sidebartype="full"
    data-sidebar-position="fixed" data-header-position="fixed">
    <div class="position-relative text-bg-light min-vh-100 d-flex align-items-center justify-content-center">
      <div class="d-flex align-items-center justify-content-center w-100">
        <div class="row justify-content-center w-100">
          <div class="col-md-8 col-lg-6 col-xxl-3">
            <div class="card mb-0">
              <div class="card-body">
                <a href="../index.php" class="text-nowrap logo-img text-center d-block py-3 w-100">
                  <?php 
                  $displayLogo = '../assets/img/logo.png';
                  // Ensure we have a DB connection (should be included already)
                  if (isset($conn)) {
                      $l_res = $conn->query("SELECT logo_path FROM institutions LIMIT 1");
                      if ($l_res && $l_row = $l_res->fetch_assoc()) {
                          if (!empty($l_row['logo_path'])) {
                              $l_candidate = '../' . $l_row['logo_path'];
                              if (file_exists($l_candidate)) $displayLogo = $l_candidate;
                          }
                      }
                  }
                  ?>
                  <img src="<?php echo htmlspecialchars($displayLogo); ?>" alt="Logo" style="height: 50px; max-width: 100%; object-fit: contain;">
                </a>
                <p class="text-center">Verify One-Time Password</p>
                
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
                    <input type="number" name="otp" class="form-control" id="otpInput" placeholder="6-digit code" required>
                  </div>
                  <button type="submit" name="verify" class="btn btn-primary w-100 py-8 fs-4 mb-4 rounded-2">Verify</button>
                  <div class="d-flex align-items-center justify-content-center">
                    <a class="text-primary fw-bold" href="reset_pass.php">Resend OTP</a>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <script src="../student_management/assets/vendors/jquery/jquery.min.js"></script>
  <script src="../student_management/assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php 
if(isset($conn) && $conn instanceof mysqli) {
    if (@mysqli_ping($conn)) {
        $conn->close();
    }
}
?>
