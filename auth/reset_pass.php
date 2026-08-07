<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');

include('../connection/db_config.php');
require_once('../includes/email_service.php'); 

$message = "";
$message_type = "";

if (isset($_SESSION['info'])) {
    $message = $_SESSION['info'];
    $message_type = "info"; // Default
    unset($_SESSION['info']);
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['reset'])) {
    require_once('../includes/security.php');
    if (!verifyCSRFToken()) {
        $message = 'Invalid security token. Please refresh the page and try again.';
        $message_type = "danger";
    } else {
        $email = $_POST['email'];

        $check_query = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check_query->bind_param("s", $email);
        $check_query->execute();
        $check_query->store_result();

        if ($check_query->num_rows > 0) {
            $otp = rand(100000, 999999);
            $_SESSION['reset_otp'] = $otp;
            $_SESSION['reset_otp_time'] = time(); // OTP Expiry Timestamp
            $_SESSION['reset_email'] = $email;

            if (EmailService::sendPasswordResetOTP($email, $otp)) {
                $_SESSION['info'] = 'An OTP has been sent to your email for password reset.';
                header("Location: verify_reset_otp.php");
                exit;
            } else {
                $message = 'Unable to send OTP. Please try again.';
                $message_type = "danger";
            }
        } else {
            // Security: limit email enumeration by simulating success
            // Set dummy session data so the next page works
            $_SESSION['reset_otp'] = rand(100000, 999999); // Dummy OTP
            $_SESSION['reset_email'] = $email;
            
            // Allow the user to proceed as if it worked
            $_SESSION['info'] = 'An OTP has been sent to your email for password reset.';
            header("Location: verify_reset_otp.php");
            exit;
        }
        $check_query->close();
    }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reset Password - Students Portal</title>
  <?php include '../includes/favicons.php'; ?>
  <link rel="stylesheet" href="../student_management/flexy/css/styles.min.css" />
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
                <p class="text-center">Reset Password</p>
                
                <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $message_type ?: 'danger'; ?>" role="alert">
                  <?php echo $message; ?>
                </div>
                <?php endif; ?>

                <div class="alert alert-secondary mb-4" role="alert">
                    Please enter your email to receive a One-Time Password (OTP) to reset your password.
                </div>

                <form method="post" action="">
                   <?php require_once('../includes/security.php'); echo getCSRFTokenField(); ?>
                  <div class="mb-4">
                    <label for="exampleInputEmail1" class="form-label">Email Address</label>
                    <input type="email" name="email" class="form-control" id="exampleInputEmail1" aria-describedby="emailHelp" required>
                  </div>
                  <button type="submit" name="reset" class="btn btn-primary w-100 py-8 fs-4 mb-4 rounded-2">Send OTP</button>
                  <div class="d-flex align-items-center justify-content-center">
                    <a class="text-primary fw-bold" href="login.php">Back to Login</a>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <script src="../student_management/flexy/libs/jquery/dist/jquery.min.js"></script>
  <script src="../student_management/flexy/libs/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php 
if(isset($conn) && $conn instanceof mysqli) {
    if (@mysqli_ping($conn)) {
        $conn->close();
    }
}
?>
