<?php
include('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/email_service.php');

$message = "";
$message_type = ""; // success or danger

if (isset($_GET['email'])) {
    $email = trim($_GET['email']);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Invalid email format.";
        $message_type = "danger";
    } else {
        // Check if user exists and is unverified using prepared statements
        $sql = "SELECT id, is_verified FROM users WHERE email = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("s", $email);
            if ($stmt->execute()) {
                $stmt->store_result();
                if ($stmt->num_rows == 1) {
                    $stmt->bind_result($id, $is_verified);
                    $stmt->fetch();

                    if ($is_verified == 1) {
                        $message = "This account is already verified. Please <a href='login.php'>login</a>.";
                        $message_type = "info";
                    } else {
                        // Generate new token
                        $new_token = bin2hex(random_bytes(32));
                        
                        // Update token in DB
                        $update_sql = "UPDATE users SET verification_token = ? WHERE id = ?";
                        if ($update_stmt = $conn->prepare($update_sql)) {
                            $update_stmt->bind_param("si", $new_token, $id);
                            if ($update_stmt->execute()) {
                                // Send Email
                                if (EmailService::sendVerificationLink($email, $new_token)) {
                                    $message = "A new verification link has been sent to <strong>" . htmlspecialchars($email) . "</strong>. Please check your inbox (and spam folder).";
                                    $message_type = "success";
                                } else {
                                    $message = "Failed to send verification email. Please try again later or contact support.";
                                    $message_type = "danger";
                                }
                            } else {
                                $message = "Database error updating token.";
                                $message_type = "danger";
                            }
                            $update_stmt->close();
                        }
                    }
                } else {
                    $message = "No account found with that email address.";
                    $message_type = "danger";
                }
            } else {
                $message = "Database error.";
                $message_type = "danger";
            }
            $stmt->close();
        }
    }
} else {
    // If accessed without email parameter
    header("location: login.php");
    exit();
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Resend Verification - Students Portal</title>
  <?php include '../includes/favicons.php'; ?>
  <link rel="stylesheet" href="../student_management/flexy/css/styles.min.css" />
</head>
<body>
  <div class="page-wrapper" id="main-wrapper" data-layout="vertical" data-navbarbg="skin6" data-sidebartype="full"
    data-sidebar-position="fixed" data-header-position="fixed">
    <div class="position-relative overflow-hidden text-bg-light min-vh-100 d-flex align-items-center justify-content-center">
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
                <h4 class="text-center mb-4">Verification Link</h4>
                
                <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $message_type; ?>" role="alert">
                  <?php echo $message; ?>
                </div>
                <?php endif; ?>

                <div class="d-flex align-items-center justify-content-center mt-4">
                  <a class="text-primary fw-bold" href="login.php">Back to Login</a>
                </div>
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
