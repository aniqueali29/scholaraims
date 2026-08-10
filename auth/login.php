<?php
include('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/SecurityHelper.php');

$security = new SecurityHelper($conn);
$appBase  = getAppBaseUrl();
ob_start();

$error_message = "";
$redirect_url = isset($_GET['redirect']) ? trim($_GET['redirect']) : '';

// --- SECURITY: Already Logged In Redirect ---
if (isset($_SESSION['user_id'])) {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
        header("Location: " . $appBase . "portal");
    } else {
        header("Location: " . $appBase . "dashboard");
    }
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Verify CSRF token
    if (!verifyCSRFToken()) {
        $error_message = "Invalid security token. Please refresh the page and try again.";
    } else {
        $email = trim($_POST['email']);
        $password = trim($_POST['password']);
        $redirect_url = isset($_POST['redirect']) ? trim($_POST['redirect']) : '';
        
        // CAPTCHA Verification
        $captcha_input = isset($_POST['captcha']) ? trim($_POST['captcha']) : '';
        if (empty($captcha_input) || !isset($_SESSION['captcha_answer']) || (int)$captcha_input !== $_SESSION['captcha_answer']) {
            $error_message = "Incorrect CAPTCHA answer. Please try again.";
        }

        
        $ip = $_SERVER['REMOTE_ADDR'];
        if (!$security->checkLoginThrottle($ip)) {
            $error_message = "Too many login attempts. Please wait 1 minute before trying again.";
        }

        if (empty($error_message)) {
            if (empty($email)) {
                $error_message .= "Please enter your email or username.<br>";
            }
        } 
        
        if (empty($password)) {
            $error_message .= "Please enter your password.<br>";
        }

        if (empty($error_message)) {
            $sql = "SELECT id, name, email, username, password, blocked, is_verified, institution_id, role, suspension_reason, two_factor_enabled, permissions, technology_id, department_id FROM users WHERE email=? OR username=?";
            if ($stmt = $conn->prepare($sql)) {
                $stmt->bind_param("ss", $email, $email);

                if ($stmt->execute()) {
                    $stmt->store_result();
                    if ($stmt->num_rows >= 1) {
                        $stmt->bind_result($id, $name, $db_email, $db_username, $hashed_password, $blocked, $is_verified, $institution_id, $db_role, $suspension_reason, $two_factor_enabled, $permissions, $db_tech_id, $db_dept_id);

                        if ($stmt->fetch()) {
                            if ($blocked == 1) {
                                $reason_msg = !empty($suspension_reason) ? "<br><strong>Reason:</strong> " . htmlspecialchars($suspension_reason) : "";
                                $error_message .= "Your account has been suspended. Please contact your School/Institute Admin.$reason_msg<br>";
                            } else {
                                if (password_verify($password, $hashed_password)) {
                                    if ($is_verified == 1) {
                                        
                                        $two_factor_is_active = $two_factor_enabled ?? 0;
                                        
                                        if (($db_role === 'admin' || $db_role === 'institution_admin' || $db_role === 'super_admin' || $db_role === 'teacher') && $two_factor_is_active == 1) {
                                            $_SESSION['2fa_pending'] = true;
                                            $_SESSION['2fa_user_id'] = $id;
                                            header("Location: verify_2fa.php");
                                            exit();
                                        }

                                        $security->logActivity($id, $db_email, 'Login', 'User logged in successfully.');
                                        
                                        $_SESSION['user_id'] = $id;
                                        $_SESSION['email'] = $db_email; 
                                        $_SESSION['username'] = $db_username;
                                        $_SESSION['name'] = $name; 
                                        $_SESSION['institution_id'] = $institution_id;
                                        $_SESSION['technology_id'] = $db_tech_id;
                                        $_SESSION['department_id'] = $db_dept_id;
                                        
                                        // Set Session Role (Defult to 'admin' if empty/legacy)
                                        $_SESSION['role'] = !empty($db_role) ? $db_role : 'admin';
                                        
                                        // Regenerate session ID to prevent fixation
                                        session_regenerate_id(true); 
                                        $_SESSION['institution_id'] = $institution_id;
                                        
                                        // Role Detection & Student ID Resolution
                                        $is_student = false;
                                        $resolved_student_id = null;
                                        
                                        // 1. Try finding in students table by Username (if available)
                                        if (!empty($db_username)) {
                                            $stu_q = $conn->prepare("SELECT id FROM students WHERE username = ?");
                                            $stu_q->bind_param("s", $db_username);
                                            $stu_q->execute();
                                            $stu_res = $stu_q->get_result();
                                            if ($stu_row = $stu_res->fetch_assoc()) {
                                                $resolved_student_id = $stu_row['id'];
                                                $is_student = true;
                                            }
                                            $stu_q->close();
                                        }
                                        
                                        // 2. If not found, try by Email
                                        if (!$is_student && !empty($db_email)) {
                                            $stu_q = $conn->prepare("SELECT id FROM students WHERE email = ?");
                                            $stu_q->bind_param("s", $db_email);
                                            $stu_q->execute();
                                            $stu_res = $stu_q->get_result();
                                            if ($stu_row = $stu_res->fetch_assoc()) {
                                                $resolved_student_id = $stu_row['id'];
                                                $is_student = true;
                                            }
                                            $stu_q->close();
                                        }

                                        if ($is_student) {
                                            // Only overrule role if not a privileged user
                                            $privileged_roles = ['admin', 'institution_admin', 'super_admin', 'teacher', 'staff'];
                                            if (!in_array($db_role, $privileged_roles)) {
                                                 $_SESSION['role'] = 'student';
                                            }
                                            $_SESSION['student_id'] = $resolved_student_id;


                                        } else {
                                            // Fallback to existing role or admin
                                            $_SESSION['role'] = !empty($db_role) ? $db_role : 'admin';
                                            // If db_role says student but we couldn't find them in students table, that's an issue
                                            if ($_SESSION['role'] === 'student') {

                                            }
                                        }
                                        
                                        
                                        // Fetch and set permissions if they exist
                                        if ($permissions !== null) {
                                            if ($permissions !== '') {
                                                $_SESSION['permissions'] = explode(',', $permissions);
                                            } else {
                                                $_SESSION['permissions'] = [];
                                            }
                                        } else {
                                             // Fallback for old users or unexpected nulls
                                             if ($db_role == 'staff' || $db_role == 'teacher') {
                                                 $_SESSION['permissions'] = ['students', 'attendance', 'performance', 'subjects', 'homework', 'quizzes', 'fees', 'announcements'];
                                             } else {
                                                 $_SESSION['permissions'] = ['all']; // Admins get all
                                             }
                                        }
                                        
                                        // LOG LOGIN HISTORY
                                        try {
                                            $user_agent = $_SERVER['HTTP_USER_AGENT'];
                                            $ip_address = $_SERVER['REMOTE_ADDR'];
                                            
                                            // Simple Browser/OS Parser
                                            $browser = "Unknown Browser";
                                            $platform = "Unknown OS";
                                            
                                            if (preg_match('/MSIE|Trident/i', $user_agent)) $browser = 'Internet Explorer';
                                            elseif (preg_match('/Firefox/i', $user_agent)) $browser = 'Firefox';
                                            elseif (preg_match('/Chrome/i', $user_agent)) $browser = 'Chrome';
                                            elseif (preg_match('/Safari/i', $user_agent)) $browser = 'Safari';
                                            elseif (preg_match('/Opera|OPR/i', $user_agent)) $browser = 'Opera';
                                            elseif (preg_match('/Edge/i', $user_agent)) $browser = 'Edge';
                                            
                                            if (preg_match('/windows|win32/i', $user_agent)) $platform = 'Windows';
                                            elseif (preg_match('/macintosh|mac os x/i', $user_agent)) $platform = 'Mac';
                                            elseif (preg_match('/linux/i', $user_agent)) $platform = 'Linux';
                                            elseif (preg_match('/android/i', $user_agent)) $platform = 'Android';
                                            elseif (preg_match('/iphone|ipad|ipod/i', $user_agent)) $platform = 'iOS';

                                            $log_stmt = $conn->prepare("INSERT INTO login_logs (user_id, user_email, ip_address, browser, platform) VALUES (?, ?, ?, ?, ?)");
                                            $log_stmt->bind_param("issss", $id, $db_email, $ip_address, $browser, $platform);
                                            $log_stmt->execute();
                                            $log_stmt->close();
                                        } catch (Exception $e) {
                                            // Silent failure for logging
                                        }
                                        
                                        if (ob_get_level() > 0) ob_clean();
                                        
                                        // Smart Redirect
                                        session_write_close(); // Ensure session is saved before redirect
                                        
                                        // 1. Force Students to their Portal (Highest Priority)
                                        if ($_SESSION['role'] === 'student') {
                                            header("Location: " . $appBase . "portal");
                                        } 
                                        // 2. Handle specific redirection if set (exclude raw /dashboard to prevent XAMPP interception)
                                        elseif (!empty($redirect_url) && strpos($redirect_url, '/') === 0 && strpos($redirect_url, '/dashboard') !== 0) {
                                            header("Location: " . $redirect_url);
                                        } 
                                        // 3. Fallback to Landing Page
                                        else {
                                            header("Location: " . $appBase . "dashboard");
                                        }
                                        exit();
                                    } else {
                                        $error_message .= "Your email address is not verified. Please check your inbox for the verification link. <br><a href='resend_verification.php?email=" . urlencode($email) . "'>Resend verification link</a><br>";
                                    }
                                } else {
                                    $security->logFailedLogin($ip, $email); // Log Failure
                                    $error_message .= "The password you entered is incorrect.<br>";
                                }
                            }
                        }
                    } else {
                        $security->logFailedLogin($ip, $email); // Log Failure
                        $error_message .= "No account found with that email or username.";
                    }
                } else {
                    $error_message .= "Database error.<br>";
                }
                $stmt->close();
            }
        }
    }
}
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <title>Login - Students Portal</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php include '../includes/favicons.php'; ?>
  <!-- Google Fonts: Plus Jakarta Sans -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/flexy/css/styles.min.css" />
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
                  <?php 
                  $loginLogo = $appBase . 'student_management/assets/img/scholaraims_logo.png';
                  $l_res = $conn->query("SELECT logo_path FROM institutions LIMIT 1");
                  if ($l_res && $l_row = $l_res->fetch_assoc()) {
                      if (!empty($l_row['logo_path'])) {
                          $l_candidate = __DIR__ . '/../' . ltrim($l_row['logo_path'], '/\\');
                          if (file_exists($l_candidate)) $loginLogo = $appBase . ltrim($l_row['logo_path'], '/\\');
                      }
                  }
                  ?>
                  <img src="<?php echo htmlspecialchars($loginLogo); ?>" alt="Logo" style="height: 50px; max-width: 100%; object-fit: contain;">
                </a>
                <p class="text-center">Welcome Back</p>
                
                <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger" role="alert">
                  <?php echo $error_message; // nosemgrep ?>
                </div>
                <?php endif; ?>

                <form method="post" action="">
                   <?php echo getCSRFTokenField(); ?>
                   <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect_url); ?>">
                  <div class="mb-3">
                    <label for="exampleInputEmail1" class="form-label">Email or Username</label>
                    <input type="text" name="email" class="form-control" id="exampleInputEmail1" aria-describedby="emailHelp" value="<?php echo isset($email) ? htmlspecialchars($email) : ''; // nosemgrep ?>">
                  </div>
                  <div class="mb-4">
                    <label for="exampleInputPassword1" class="form-label">Password</label>
                    <div class="position-relative">
                      <input type="password" name="password" class="form-control pe-5" id="exampleInputPassword1">
                      <i class="bi bi-eye-slash position-absolute top-50 end-0 me-3 translate-middle-y cursor-pointer" id="togglePassword" style="cursor: pointer;"></i>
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
                  <!-- Registration link removed as students are created by admin/admission -->

                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <script src="<?php echo $appBase; ?>student_management/flexy/libs/jquery/dist/jquery.min.js"></script>
  <script src="<?php echo $appBase; ?>student_management/flexy/libs/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
  <script>
      const togglePassword = document.querySelector('#togglePassword');
      const password = document.querySelector('#exampleInputPassword1');
      if(togglePassword) {
          togglePassword.addEventListener('click', function (e) {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            this.classList.toggle('bi-eye');
            this.classList.toggle('bi-eye-slash');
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
<?php $conn->close(); ?>

