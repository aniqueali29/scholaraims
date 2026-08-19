<?php
/**
 * ScholarAIMS - Login Presentation Layout Shell
 * Extracted View Partial (Step 64)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <title>Login - Students Portal</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php include __DIR__ . '/../../includes/favicons.php'; ?>
  <!-- Google Fonts: Plus Jakarta Sans -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/assets/vendors/bootstrap/css/bootstrap.min.css" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
  <style>
      *, html, body {
          font-family: 'Plus Jakarta Sans', sans-serif !important;
          -webkit-font-smoothing: antialiased;
          -moz-osx-font-smoothing: grayscale;
      }
      .card {
          border: none;
          box-shadow: 0 10px 30px rgba(0,0,0,0.05) !important;
          border-radius: 20px;
      }
      .form-control {
          border-radius: 10px;
          padding: 12px 15px;
      }
      .btn-primary {
          border-radius: 10px;
          padding: 12px;
          font-weight: 600;
      }
      .password-toggle-btn {
          background: none;
          border: 0;
          color: #64748b;
          cursor: pointer;
      }
  </style>
</head>

<body>
  <!--  Body Wrapper -->
  <div class="page-wrapper" id="main-wrapper" data-layout="vertical" data-navbarbg="skin6" data-sidebartype="full"
    data-sidebar-position="fixed" data-header-position="fixed">
    <div class="position-relative overflow-hidden text-bg-light min-vh-100 d-flex align-items-center justify-content-center">
      <div class="d-flex align-items-center justify-content-center w-100">
        <div class="row justify-content-center w-100">
          <div class="col-md-8 col-lg-6 col-xxl-3">
            <div class="card mb-0">
              <div class="card-body">
                <a href="<?php echo $appBase; ?>" class="text-nowrap logo-img text-center d-block py-3 w-100">
                  <img src="<?php echo htmlspecialchars($loginLogo); ?>" alt="Logo" style="height: 50px; max-width: 100%; object-fit: contain;">
                </a>
                <p class="text-center">Welcome Back</p>
                
                <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger" role="alert">
                  <?php echo $error_message; ?>
                </div>
                <?php endif; ?>

                <form method="post" action="">
                   <?php echo getCSRFTokenField(); ?>
                   <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect_url); ?>">
                  <div class="mb-3">
                    <label for="exampleInputEmail1" class="form-label">Email or Username</label>
                    <input type="text" name="email" class="form-control" id="exampleInputEmail1" aria-describedby="emailHelp" value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>">
                  </div>
                  <div class="mb-4">
                    <label for="exampleInputPassword1" class="form-label">Password</label>
                    <div class="position-relative">
                      <input type="password" name="password" class="form-control pe-5" id="exampleInputPassword1">
                      <button type="button" class="password-toggle-btn position-absolute top-50 end-0 me-2 translate-middle-y" id="togglePassword" aria-label="Show password" aria-pressed="false">
                        <i class="bi bi-eye-slash" aria-hidden="true"></i>
                      </button>
                    </div>
                  </div>
                  <div class="d-flex align-items-center justify-content-between mb-4">
                    <div class="form-check">
                      <input class="form-check-input primary" type="checkbox" value="" id="flexCheckChecked" checked>
                      <label class="form-check-label text-dark" for="flexCheckChecked">
                        Remember this Device
                      </label>
                    </div>
                    <a class="text-primary fw-bold" href="reset_pass.php">Forgot Password ?</a>
                  </div>

                  <div class="mb-4">
                    <label for="captcha" class="form-label">Security Verification</label>
                    <div class="d-flex align-items-center gap-2">
                        <img src="<?php echo $appBase; ?>auth/captcha_gen.php" alt="CAPTCHA" id="captcha-img" class="rounded border" style="height: 42px; cursor: pointer;" title="Click to refresh">
                        <button type="button" id="btnRefreshCaptcha" class="btn btn-light border p-2 d-flex align-items-center justify-content-center" style="height: 42px; width: 42px;">
                            <i class="bi bi-arrow-clockwise"></i>
                        </button>
                        <input type="number" name="captcha" class="form-control" id="captcha" placeholder="Result" required style="height: 42px;">
                    </div>
                    <small class="text-muted">Enter the result of the math problem above.</small>
                  </div>

                  <button type="submit" class="btn btn-primary w-100 py-8 fs-4 mb-4 rounded-2">Sign In</button>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <script src="<?php echo $appBase; ?>student_management/assets/vendors/jquery/jquery.min.js"></script>
  <script src="<?php echo $appBase; ?>student_management/assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script>
      const togglePassword = document.querySelector('#togglePassword');
      const password = document.querySelector('#exampleInputPassword1');
      if(togglePassword) {
          togglePassword.addEventListener('click', function (e) {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            const isVisible = type === 'text';
            this.setAttribute('aria-label', isVisible ? 'Hide password' : 'Show password');
            this.setAttribute('aria-pressed', isVisible ? 'true' : 'false');
            this.querySelector('i')?.classList.toggle('bi-eye', isVisible);
            this.querySelector('i')?.classList.toggle('bi-eye-slash', !isVisible);
        });
      }

      function refreshCaptcha() {
          const img = document.getElementById('captcha-img');
          if (img) img.src = '<?php echo $appBase; ?>auth/captcha_gen.php?' + Math.random();
      }
      document.getElementById('captcha-img')?.addEventListener('click', refreshCaptcha);
      document.getElementById('btnRefreshCaptcha')?.addEventListener('click', refreshCaptcha);
  </script>
</body>
</html>
