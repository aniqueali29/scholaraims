<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');

include('../connection/db_config.php');
require_once('../includes/email_service.php');

if (!isset($_SESSION['reset_email']) || !isset($_SESSION['otp_verified']) || $_SESSION['otp_verified'] !== true) {
    header("Location: verify_reset_otp.php");
    exit;
}

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['reset_password'])) {
    require_once('../includes/security.php');
    if (!verifyCSRFToken()) {
        $message = "Invalid security token. Please refresh the page.";
        $message_type = "danger";
    } else {
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];

        if ($new_password !== $confirm_password) {
            $message = "Passwords do not match.";
            $message_type = "danger";
        } else {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $email = $_SESSION['reset_email'];

            $update_query = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
            $update_query->bind_param("ss", $hashed_password, $email);

            if ($update_query->execute()) {
                EmailService::sendPasswordChanged($email);
                session_unset();
                session_destroy();
                
                // Redirect to login with success message (or show here)
                // Since session is destroyed, we can't pass message easily unless verify page passes it.
                // But we are here.
                // Let's rely on a meta header redirect or just a link.
                $message = "Password updated successfully! Redirecting to login...";
                $message_type = "success";
                echo "<script>setTimeout(function(){ window.location.href = 'login.php'; }, 2000);</script>";
            } else {
                $message = "Failed to update password. Please try again.";
                $message_type = "danger";
            }
            $update_query->close();
        }
    }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Set New Password - Students Portal</title>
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
                <p class="text-center">Set New Password</p>
                
                <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $message_type ?: 'danger'; ?>" role="alert">
                  <?php echo $message; ?>
                </div>
                <?php endif; ?>

                <form method="post" action="">
                   <?php require_once('../includes/security.php'); echo getCSRFTokenField(); ?>
                  <div class="mb-3 position-relative">
                    <label for="new_password" class="form-label">New Password</label>
                    <input type="password" name="new_password" class="form-control" id="new_password" required>
                    <i class="bi bi-eye-slash position-absolute top-50 end-0 me-3 translate-middle-y cursor-pointer" id="toggleNewPassword" style="cursor: pointer; margin-top: 10px;"></i>
                  </div>
                  <div class="mb-4 position-relative">
                    <label for="confirm_password" class="form-label">Confirm Password</label>
                    <input type="password" name="confirm_password" class="form-control" id="confirm_password" required>
                    <i class="bi bi-eye-slash position-absolute top-50 end-0 me-3 translate-middle-y cursor-pointer" id="toggleConfirmPassword" style="cursor: pointer; margin-top: 10px;"></i>
                  </div>
                  <button type="submit" name="reset_password" class="btn btn-primary w-100 py-8 fs-4 mb-4 rounded-2">Reset Password</button>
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
  <script>
      const toggleNew = document.querySelector('#toggleNewPassword');
      const passNew = document.querySelector('#new_password');
      if(toggleNew) {
          toggleNew.addEventListener('click', function (e) {
            const type = passNew.getAttribute('type') === 'password' ? 'text' : 'password';
            passNew.setAttribute('type', type);
            this.classList.toggle('bi-eye');
            this.classList.toggle('bi-eye-slash');
        });
      }

      const toggleConfirm = document.querySelector('#toggleConfirmPassword');
      const passConfirm = document.querySelector('#confirm_password');
      if(toggleConfirm) {
          toggleConfirm.addEventListener('click', function (e) {
            const type = passConfirm.getAttribute('type') === 'password' ? 'text' : 'password';
            passConfirm.setAttribute('type', type);
            this.classList.toggle('bi-eye');
            this.classList.toggle('bi-eye-slash');
        });
      }
  </script>
</body>
</html>
<?php 
if(isset($conn) && $conn instanceof mysqli) {
    if (@mysqli_ping($conn)) {
        $conn->close();
    }
}
?>
