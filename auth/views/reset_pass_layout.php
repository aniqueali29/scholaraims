<?php
/**
 * ScholarAIMS - Reset Password Request Presentation Layout Shell
 * Extracted View Partial (Step 67)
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
  <title>Reset Password - Students Portal</title>
  <?php include __DIR__ . '/../../includes/favicons.php'; ?>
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
                <div class="auth-brand"><?php echo htmlspecialchars($displayBrandName ?? 'ScholarAIMS'); ?></div>
                <h1 class="auth-title">Reset Password</h1>
                <p class="auth-hint">Enter your registered email and we will send a reset code.</p>
                
                <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $message_type ?: 'danger'; ?>" role="alert">
                  <?php echo $message; ?>
                </div>
                <?php endif; ?>

                <form method="post" action="">
                  <?php echo getCSRFTokenField(); ?>
                  <div class="mb-3">
                    <label for="exampleInputEmail1" class="form-label">Email Address</label>
                    <input type="email" name="email" class="form-control" id="exampleInputEmail1" autocomplete="email" aria-describedby="emailHelp" required placeholder="Enter your registered email">
                  </div>
                  <button type="submit" name="reset" class="btn btn-primary w-100 fs-5 mb-4">Send Reset Code</button>
                  <div class="d-flex align-items-center justify-content-center flex-wrap gap-2">
                    <span class="text-muted">Remembered your password?</span>
                    <a class="text-primary fw-bold" href="<?php echo htmlspecialchars($appBase . 'login', ENT_QUOTES, 'UTF-8'); ?>">Sign In</a>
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
