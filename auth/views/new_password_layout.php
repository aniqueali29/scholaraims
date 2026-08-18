<?php
/**
 * ScholarAIMS - Set New Password Presentation Layout Shell
 * Extracted View Partial (Step 66)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Set New Password - Students Portal</title>
  <?php include __DIR__ . '/../../includes/favicons.php'; ?>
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
                  <img src="<?php echo htmlspecialchars($displayLogo); ?>" alt="Logo" style="height: 50px; max-width: 100%; object-fit: contain;">
                </a>
                <p class="text-center">Set New Password</p>
                
                <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $message_type ?: 'danger'; ?>" role="alert">
                  <?php echo $message; ?>
                </div>
                <?php endif; ?>

                <form method="post" action="">
                  <?php echo getCSRFTokenField(); ?>
                  <div class="mb-3">
                    <label for="new_password" class="form-label">New Password</label>
                    <div class="position-relative">
                      <input type="password" name="new_password" class="form-control pe-5" id="new_password" required minlength="6">
                      <i class="bi bi-eye-slash position-absolute top-50 end-0 me-3 translate-middle-y cursor-pointer" id="togglePassword1" style="cursor: pointer;"></i>
                    </div>
                  </div>
                  <div class="mb-4">
                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                    <div class="position-relative">
                      <input type="password" name="confirm_password" class="form-control pe-5" id="confirm_password" required minlength="6">
                      <i class="bi bi-eye-slash position-absolute top-50 end-0 me-3 translate-middle-y cursor-pointer" id="togglePassword2" style="cursor: pointer;"></i>
                    </div>
                  </div>

                  <button type="submit" name="reset_password" class="btn btn-primary w-100 py-8 fs-4 mb-4 rounded-2">Update Password</button>
                  <div class="d-flex align-items-center justify-content-center">
                    <a class="text-primary fw-bold ms-2" href="login.php">Back to Login</a>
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
  <script>
      function setupToggle(toggleId, inputId) {
          const toggle = document.querySelector(toggleId);
          const input = document.querySelector(inputId);
          if (toggle && input) {
              toggle.addEventListener('click', function () {
                const type = input.getAttribute('type') === 'password' ? 'text' : 'password';
                input.setAttribute('type', type);
                this.classList.toggle('bi-eye');
                this.classList.toggle('bi-eye-slash');
            });
          }
      }
      setupToggle('#togglePassword1', '#new_password');
      setupToggle('#togglePassword2', '#confirm_password');
  </script>
</body>
</html>
