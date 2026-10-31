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
  <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/assets/vendors/bootstrap/css/bootstrap.min.css" />
  <?php if (!empty($turnstileEnabled)): ?>
  <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" defer></script>
  <?php endif; ?>
  <style>
      *, html, body {
          font-family: Inter, "Segoe UI", Arial, sans-serif !important;
          -webkit-font-smoothing: antialiased;
          -moz-osx-font-smoothing: grayscale;
      }
      body {
          background: linear-gradient(180deg, #f7f9fc 0%, #eef3f8 100%);
          color: #111827;
      }
      .login-shell {
          min-height: 100vh;
          padding: 18px;
      }
      .card {
          border: 1px solid #e6edf5;
          border-radius: 8px;
          box-shadow: 0 18px 42px rgba(15, 23, 42, 0.07) !important;
      }
      .login-card {
          max-width: 430px;
          margin: 0 auto;
      }
      .login-col {
          width: 100%;
          max-width: 430px;
      }
      .login-card .card-body {
          padding: 26px 30px 24px;
      }
      .login-header {
          margin-bottom: 22px;
          text-align: center;
      }
      .auth-logo {
          display: flex;
          justify-content: center;
          margin-bottom: 10px;
      }
      .auth-logo img {
          width: auto;
          max-width: 170px;
          height: 38px;
          object-fit: contain;
      }
      .brand-name {
          margin-bottom: 2px;
          color: #0f172a;
          font-size: 17px;
          font-weight: 800;
          line-height: 1.25;
      }
      .login-title {
          margin-bottom: 4px;
          color: #1f2937;
          font-size: 14px;
          font-weight: 700;
      }
      .login-hint {
          max-width: 320px;
          margin: 0 auto;
          color: #64748b;
          font-size: 12px;
          line-height: 1.35;
      }
      .alert {
          border-radius: 8px;
          padding: 10px 12px;
          font-size: 13px;
      }
      .form-control {
          min-height: 42px;
          border-radius: 8px;
          padding: 9px 13px;
          border-color: #d8e1ec;
          background: #f9fbfe;
          color: #111827;
          font-size: 14px;
      }
      .form-control:focus {
          border-color: #2563eb;
          background: #ffffff;
          box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
      }
      .form-label {
          margin-bottom: 7px;
          color: #111827;
          font-size: 13px;
          font-weight: 600;
      }
      .btn-primary {
          border-radius: 8px;
          padding: 10px 12px;
          min-height: 46px;
          font-size: 16px !important;
          font-weight: 700;
          box-shadow: 0 8px 18px rgba(13, 110, 253, 0.22);
      }
      .password-toggle-btn {
          background: none;
          border: 0;
          color: #2563eb;
          cursor: pointer;
          width: auto;
          min-width: 48px;
          height: 34px;
          padding: 0 8px;
          font-size: 12px;
          font-weight: 700;
          white-space: nowrap;
      }
      #exampleInputPassword1 {
          padding-right: 4rem !important;
      }
      .password-toggle-btn:hover {
          color: #1d4ed8;
      }
      .captcha-img {
          width: 108px;
          height: 42px;
          cursor: pointer;
          object-fit: cover;
      }
      .captcha-refresh {
          width: 42px;
          height: 42px;
          color: #475569;
      }
      .captcha-refresh-mark {
          font-size: 18px;
          font-weight: 700;
          line-height: 1;
      }
      .captcha-row .form-control {
          flex: 1;
          min-width: 0;
      }
      .turnstile-box {
          min-height: 65px;
          max-width: 100%;
          overflow: hidden;
      }
      .turnstile-box .cf-turnstile {
          width: 100%;
      }
      .session-note {
          color: #64748b;
          font-size: 12px;
          line-height: 1.35;
      }
      .forgot-link {
          font-size: 13px;
      }
      .btn-primary:disabled {
          cursor: not-allowed;
          opacity: .82;
      }
      .btn-primary.is-submitting:disabled {
          cursor: wait;
      }
      @media (max-width: 575.98px) {
          .login-card .card-body {
              padding: 22px 20px;
          }
          .login-options {
              align-items: flex-start !important;
              flex-direction: column;
              gap: 8px !important;
          }
          .captcha-row {
              align-items: stretch !important;
              flex-wrap: wrap;
          }
          .captcha-row .form-control {
              flex-basis: 100%;
          }
      }
  </style>
</head>

<body>
  <!--  Body Wrapper -->
  <div class="page-wrapper" id="main-wrapper" data-layout="vertical" data-navbarbg="skin6" data-sidebartype="full"
    data-sidebar-position="fixed" data-header-position="fixed">
    <div class="login-shell position-relative overflow-hidden d-flex align-items-center justify-content-center">
      <div class="d-flex align-items-center justify-content-center w-100">
        <div class="row justify-content-center w-100">
          <div class="login-col">
            <div class="card login-card mb-0">
              <div class="card-body">
                <div class="login-header">
                  <a href="<?php echo $appBase; ?>" class="auth-logo">
                    <img src="<?php echo htmlspecialchars($loginLogo); ?>" alt="ScholarAIMS">
                  </a>
                  <div class="brand-name"><?php echo htmlspecialchars($loginBrandName ?? 'ScholarAIMS'); ?></div>
                  <h1 class="login-title">Sign in to ScholarAIMS</h1>
                  <p class="login-hint">Use your email, username, or roll number to access the student portal.</p>
                </div>
                
                <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger" role="alert">
                  <?php echo $error_message; ?>
                </div>
                <?php endif; ?>

                <form method="post" action="" id="loginForm">
                   <?php echo getCSRFTokenField(); ?>
                  <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect_url); ?>">
                  <div class="mb-3">
                    <label for="exampleInputEmail1" class="form-label">Email, Username, or Student Roll Number</label>
                    <input type="text" name="email" class="form-control" id="exampleInputEmail1" autocomplete="username" required aria-describedby="emailHelp" placeholder="e.g. 26-MT-1" value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>">
                  </div>
                  <div class="mb-3">
                    <label for="exampleInputPassword1" class="form-label">Password</label>
                    <div class="position-relative">
                      <input type="password" name="password" class="form-control pe-5" id="exampleInputPassword1" autocomplete="current-password" required>
                      <button type="button" class="password-toggle-btn position-absolute top-50 end-0 me-2 translate-middle-y" id="togglePassword" aria-label="Show password" aria-pressed="false">
                        <span class="password-toggle-text">Show</span>
                      </button>
                    </div>
                  </div>
                  <div class="login-options d-flex align-items-center justify-content-between gap-3 mb-3">
                    <span class="session-note">Keep this browser private on shared devices.</span>
                    <a class="forgot-link text-primary fw-bold text-nowrap" href="<?php echo htmlspecialchars($appBase . 'password-reset', ENT_QUOTES, 'UTF-8'); ?>">Forgot Password?</a>
                  </div>

                  <div class="mb-3">
                    <label for="captcha" class="form-label">Security Verification</label>
                    <?php if (!empty($turnstileEnabled)): ?>
                    <div class="turnstile-box">
                        <div class="cf-turnstile"
                             data-sitekey="<?php echo htmlspecialchars($turnstileSiteKey); ?>"
                             data-action="login"
                             data-size="flexible"
                             data-callback="onTurnstileVerified"
                             data-expired-callback="onTurnstileInvalid"
                             data-error-callback="onTurnstileInvalid"
                             data-timeout-callback="onTurnstileInvalid"></div>
                    </div>
                    <small class="text-muted" id="captchaHelp" aria-live="polite">Security verification is loading. Complete the check to continue.</small>
                    <?php else: ?>
                    <div class="captcha-row d-flex align-items-center gap-2 mb-1">
                        <img src="<?php echo $appBase; ?>auth/captcha_gen.php" alt="CAPTCHA" id="captcha-img" class="captcha-img rounded border" title="Click to refresh">
                        <button type="button" id="btnRefreshCaptcha" class="captcha-refresh btn btn-light border p-2 d-flex align-items-center justify-content-center" aria-label="Refresh security question">
                            <span class="captcha-refresh-mark" aria-hidden="true">&#8635;</span>
                        </button>
                        <input type="number" name="captcha" class="form-control" id="captcha" placeholder="Enter result" autocomplete="off" inputmode="numeric" required>
                    </div>
                    <small class="text-muted">Enter the result of the math problem above.</small>
                    <?php endif; ?>
                  </div>

                  <button type="submit" class="btn btn-primary w-100 fs-5" id="loginSubmit" data-loading-text="Signing in..." disabled aria-disabled="true">Sign In</button>
                </form>
                <div class="text-center mt-3">
                  <a class="forgot-link text-primary fw-bold" href="<?php echo htmlspecialchars($appBase . 'fee-voucher', ENT_QUOTES, 'UTF-8'); ?>">
                    View or print a fee voucher without signing in
                  </a>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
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
            const toggleText = this.querySelector('.password-toggle-text');
            if (toggleText) toggleText.textContent = isVisible ? 'Hide' : 'Show';
        });
      }

      const loginForm = document.getElementById('loginForm');
      const submitBtn = document.getElementById('loginSubmit');
      const captchaInput = document.getElementById('captcha');
      const captchaHelp = document.getElementById('captchaHelp');
      let captchaReady = false;
      let submitting = false;

      function setCaptchaReady(ready, message = '') {
          captchaReady = Boolean(ready);
          if (submitBtn && !submitting) {
              submitBtn.disabled = !captchaReady;
              submitBtn.setAttribute('aria-disabled', String(!captchaReady));
          }
          if (captchaHelp && message) captchaHelp.textContent = message;
      }

      window.onTurnstileVerified = function (token) {
          setCaptchaReady(typeof token === 'string' && token.length > 0, 'Verification complete. You can sign in.');
      };
      window.onTurnstileInvalid = function () {
          setCaptchaReady(false, 'Verification expired or failed. Complete it again.');
      };

      function refreshCaptcha() {
          const img = document.getElementById('captcha-img');
          if (img) img.src = '<?php echo $appBase; ?>auth/captcha_gen.php?' + Math.random();
          if (captchaInput) captchaInput.value = '';
          setCaptchaReady(false);
      }
      document.getElementById('captcha-img')?.addEventListener('click', refreshCaptcha);
      document.getElementById('btnRefreshCaptcha')?.addEventListener('click', refreshCaptcha);
      captchaInput?.addEventListener('input', function () {
          setCaptchaReady(this.value.trim() !== '');
      });
      if (captchaInput) setCaptchaReady(captchaInput.value.trim() !== '');

      loginForm?.addEventListener('submit', function (event) {
          if (!captchaReady) {
              event.preventDefault();
              return;
          }
          if (!submitBtn) return;
          submitting = true;
          submitBtn.disabled = true;
          submitBtn.setAttribute('aria-disabled', 'true');
          submitBtn.classList.add('is-submitting');
          submitBtn.textContent = submitBtn.dataset.loadingText || 'Signing in...';
      });
  </script>
</body>
</html>
