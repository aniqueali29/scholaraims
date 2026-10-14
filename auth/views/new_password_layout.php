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
  <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/assets/vendors/bootstrap/css/bootstrap.min.css" />
  <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/assets/vendors/font-awesome-6/css/all.min.css" />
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
                <div class="auth-brand"><?php echo htmlspecialchars($displayBrandName ?? 'ScholarAIMS'); ?></div>
                <h1 class="auth-title">Set New Password</h1>
                <p class="auth-hint">Choose a new password for your account.</p>
                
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
                      <input type="password" name="new_password" class="form-control pe-5" id="new_password" autocomplete="new-password" required minlength="8" maxlength="1024">
                      <button type="button" class="password-toggle-btn position-absolute top-50 end-0 me-2 translate-middle-y" id="togglePassword1" aria-label="Show new password" aria-pressed="false">
                        <i class="fa fa-eye-slash" aria-hidden="true"></i>
                      </button>
                    </div>
                  </div>
                  <div class="mb-4">
                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                    <div class="position-relative">
                      <input type="password" name="confirm_password" class="form-control pe-5" id="confirm_password" autocomplete="new-password" required minlength="8" maxlength="1024">
                      <button type="button" class="password-toggle-btn position-absolute top-50 end-0 me-2 translate-middle-y" id="togglePassword2" aria-label="Show confirmation password" aria-pressed="false">
                        <i class="fa fa-eye-slash" aria-hidden="true"></i>
                      </button>
                    </div>
                  </div>

                  <button type="submit" name="reset_password" class="btn btn-primary w-100 fs-5 mb-4">Update Password</button>
                  <div class="d-flex align-items-center justify-content-center">
                    <a class="text-primary fw-bold" href="<?php echo htmlspecialchars($appBase . 'login', ENT_QUOTES, 'UTF-8'); ?>">Back to Login</a>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <script>
      function setupToggle(toggleId, inputId) {
          const toggle = document.querySelector(toggleId);
          const input = document.querySelector(inputId);
          if (toggle && input) {
              toggle.addEventListener('click', function () {
                const type = input.getAttribute('type') === 'password' ? 'text' : 'password';
                input.setAttribute('type', type);
                const isVisible = type === 'text';
                this.setAttribute('aria-pressed', isVisible ? 'true' : 'false');
                this.querySelector('i')?.classList.toggle('fa-eye', isVisible);
                this.querySelector('i')?.classList.toggle('fa-eye-slash', !isVisible);
            });
          }
      }
      setupToggle('#togglePassword1', '#new_password');
      setupToggle('#togglePassword2', '#confirm_password');
      <?php if (!empty($redirectToLogin)): ?>
      setTimeout(function(){ window.location.href = <?php echo json_encode($appBase . 'login'); ?>; }, 2000);
      <?php endif; ?>
  </script>
</body>
</html>
