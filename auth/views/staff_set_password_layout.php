<?php
/**
 * ScholarAIMS - Staff Password Setup Presentation Layout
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
  <title>Set Staff Password - ScholarAIMS</title>
  <?php include __DIR__ . '/../../includes/favicons.php'; ?>
  <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/assets/vendors/bootstrap/css/bootstrap.min.css" />
  <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/assets/vendors/font-awesome-6/css/all.min.css" />
  <link rel="stylesheet" href="<?php echo $appBase; ?>auth/assets/css/auth_common.css" />
</head>

<body>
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
                <h1 class="auth-title">Set Your Password</h1>
                <p class="auth-hint">Choose a password for your staff account.</p>

                <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $message_type ?: 'danger'; ?>" role="alert">
                  <?php echo htmlspecialchars($message); ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($tokenData)): ?>
                <div class="alert alert-light border mb-4" role="alert">
                  <strong><?php echo htmlspecialchars($tokenData['name'] ?? 'Staff member'); ?></strong><br>
                  <span class="text-muted"><?php echo htmlspecialchars($tokenData['email'] ?? ''); ?></span>
                </div>

                <form method="post" action="">
                  <?php echo getCSRFTokenField(); ?>
                  <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                  <div class="mb-3">
                    <label for="new_password" class="form-label">New Password</label>
                    <div class="position-relative">
                      <input type="password" name="new_password" class="form-control pe-5" id="new_password" autocomplete="new-password" required minlength="8">
                      <button type="button" class="password-toggle-btn position-absolute top-50 end-0 me-2 translate-middle-y" data-password-toggle="#new_password" aria-label="Show new password" aria-pressed="false">
                        <i class="fa fa-eye-slash" aria-hidden="true"></i>
                      </button>
                    </div>
                  </div>
                  <div class="mb-4">
                    <label for="confirm_password" class="form-label">Confirm Password</label>
                    <div class="position-relative">
                      <input type="password" name="confirm_password" class="form-control pe-5" id="confirm_password" autocomplete="new-password" required minlength="8">
                      <button type="button" class="password-toggle-btn position-absolute top-50 end-0 me-2 translate-middle-y" data-password-toggle="#confirm_password" aria-label="Show confirmation password" aria-pressed="false">
                        <i class="fa fa-eye-slash" aria-hidden="true"></i>
                      </button>
                    </div>
                  </div>

                  <button type="submit" name="set_password" class="btn btn-primary w-100 fs-5 mb-4">Set Password</button>
                  <div class="d-flex align-items-center justify-content-center">
                    <a class="text-primary fw-bold" href="login.php">Back to Login</a>
                  </div>
                </form>
                <?php else: ?>
                <div class="d-flex align-items-center justify-content-center">
                  <a class="text-primary fw-bold" href="login.php">Back to Login</a>
                </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <script nonce="<?php echo CSP_NONCE; ?>">
    document.addEventListener('click', function(e) {
      const btn = e.target.closest('[data-password-toggle]');
      if (!btn) return;
      const input = document.querySelector(btn.dataset.passwordToggle);
      if (!input) return;
      const nextType = input.type === 'password' ? 'text' : 'password';
      input.type = nextType;
      const visible = nextType === 'text';
      btn.setAttribute('aria-pressed', visible ? 'true' : 'false');
      btn.querySelector('i')?.classList.toggle('fa-eye', visible);
      btn.querySelector('i')?.classList.toggle('fa-eye-slash', !visible);
    });
    <?php if (!empty($redirectToLogin)): ?>
    setTimeout(function(){ window.location.href = 'login.php'; }, 2000);
    <?php endif; ?>
  </script>
</body>
</html>
