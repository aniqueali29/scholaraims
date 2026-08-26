<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/email_service.php');

$token = $_GET['token'] ?? '';
$message = '';
$messageType = '';

if ($token) {
    if ($stmt = $conn->prepare("SELECT id, email, name FROM users WHERE verification_token = ?")) {
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $stmt->bind_result($id, $email, $name);
            $stmt->fetch();
            $stmt->close();

            // Update user as verified and clear token
            $update = $conn->prepare("UPDATE users SET is_verified = 1, verification_token = NULL WHERE id = ? AND verification_token = ?");
            $update->bind_param("is", $id, $token);
            
            if ($update->execute()) {
                // Send Welcome Email
                EmailService::sendWelcomeEmail($email, $name);
                
                $message = "Your email has been successfully verified! You can now login.";
                $messageType = "success";
            } else {
                $message = "Database error. Please try again later.";
                $messageType = "danger";
            }
            $update->close();
        } else {
            $message = "Invalid or expired verification token.";
            $messageType = "danger";
        }
    } else {
        $message = "Database error.";
        $messageType = "danger";
    }
} else {
    $message = "No token provided.";
    $messageType = "warning";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification</title>
    <?php include '../includes/favicons.php'; ?>
    <link rel="stylesheet" href="../student_management/assets/vendors/bootstrap/css/bootstrap.min.css" />
    <style>
        body {
            background-color: #f0f2f5;
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100vh;
        }
        .card {
            border: none;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .icon-circle {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
        }
        .success-icon { background-color: #d1fae5; color: #10b981; font-size: 40px; }
        .error-icon { background-color: #fee2e2; color: #ef4444; font-size: 40px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-4">
                <div class="card p-4 text-center">
                    <?php if ($messageType == 'success'): ?>
                        <div class="icon-circle success-icon">✓</div>
                        <h3 class="mb-3">Verified!</h3>
                        <p class="text-muted mb-4"><?php echo $message; ?></p>
                        <a href="login.php" class="btn btn-primary w-100">Go to Login</a>
                    <?php else: ?>
                        <div class="icon-circle error-icon">✕</div>
                        <h3 class="mb-3">Verification Failed</h3>
                        <p class="text-muted mb-4"><?php echo $message; ?></p>
                        <a href="login.php" class="btn btn-outline-primary w-100">Go to Login</a>

                    <?php endif; ?>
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
