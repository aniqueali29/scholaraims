<?php
// auth/setup_2fa.php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/security.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$helper = new SecurityHelper($conn);
$userId = $_SESSION['user_id'];
$email = $_SESSION['email'] ?? 'User';

// Check Status
$stmt = $conn->prepare("SELECT two_factor_enabled, two_factor_secret FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$res = $stmt->get_result()->fetch_assoc();
$is_enabled = $res['two_factor_enabled'];
$current_secret = $res['two_factor_secret'];
$stmt->close();

$message = '';
$new_secret = $current_secret;

// Initial Generation
if (empty($new_secret)) {
    $new_secret = $helper->generate2FASecret();
    // Save tentative secret
    $upd = $conn->prepare("UPDATE users SET two_factor_secret = ? WHERE id = ?");
    $upd->bind_param("si", $new_secret, $userId);
    $upd->execute();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken()) {
        $message = "Invalid security token. Please refresh the page and try again.";
    } else {
        if (isset($_POST['enable'])) {
            $code = trim($_POST['code']);
            if ($helper->verifyTOTP($new_secret, $code)) {
                $upd = $conn->prepare("UPDATE users SET two_factor_enabled = 1 WHERE id = ?");
                $upd->bind_param("i", $userId);
                if ($upd->execute()) {
                    $is_enabled = 1;
                    $message = "Two-Factor Authentication is now ENABLED.";
                    $helper->logActivity($userId, $email, '2FA Update', 'Enabled 2FA');
                }
            } else {
                $message = "Invalid Code. Please try again.";
            }
        } elseif (isset($_POST['disable'])) {
            $upd = $conn->prepare("UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL WHERE id = ?");
            $upd->bind_param("i", $userId);
            if ($upd->execute()) {
                $is_enabled = 0;
                $new_secret = $helper->generate2FASecret(); // Reset for next time
                $message = "Two-Factor Authentication is now DISABLED.";
                $helper->logActivity($userId, $email, '2FA Update', 'Disabled 2FA');
            }
        }
    }
}

$qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode("otpauth://totp/Students Portal:$email?secret=$new_secret&issuer=Students Portal");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup 2FA - Students Portal</title>
    <?php include '../includes/favicons.php'; ?>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Signika:wght@300;400;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary: #4b49ac;
            --primary-dark: #3f3da1;
            --secondary: #6B9BD1;
            --dark: #0F172A;
            --light: #F4F6FA;
        }
        
        body {
            font-family: 'Signika', sans-serif !important;
            background-color: var(--light);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .main-card {
            background: #fff;
            border-radius: 20px;
            border: 1px solid rgba(231, 234, 243, 0.7);
            box-shadow: 0 12px 30px rgba(107, 155, 209, 0.08);
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .auth-icon-box {
            width: 70px;
            height: 70px;
            background: rgba(75, 73, 172, 0.08);
            color: var(--primary);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            margin: 0 auto 20px;
        }

        .head-title {
            font-family: 'Outfit', sans-serif;
            font-weight: 800;
            color: #1e293b;
            letter-spacing: -0.5px;
        }

        .qr-container {
            background: white;
            padding: 12px;
            border-radius: 16px;
            border: 2px dashed #E2E8F0;
            display: inline-flex;
            margin: 10px 0;
            position: relative;
        }
        
        .qr-img {
            transition: all 0.3s ease;
            border-radius: 8px;
        }
        
        .qr-container:hover .qr-img {
            transform: scale(1.02);
        }

        .secret-key-box {
            background: #F8FAFC;
            border: 1px solid #E2E8F0;
            padding: 12px;
            border-radius: 12px;
            font-family: 'Courier New', monospace;
            font-size: 0.95rem;
            color: #475569;
            cursor: pointer;
            transition: all 0.2s;
            word-break: break-all;
        }
        
        .secret-key-box:hover {
            border-color: var(--primary);
            background: white;
            color: var(--primary);
        }

        .form-control-otp {
            letter-spacing: 8px;
            font-size: 1.5rem;
            font-weight: 800;
            text-align: center;
            border-radius: 12px;
            padding: 12px;
            border: 2px solid #E2E8F0;
            font-family: 'Outfit', sans-serif;
            color: #1e293b;
            background-color: #f8fafc;
        }

        .form-control-otp:focus {
            border-color: var(--primary);
            background-color: #fff;
            box-shadow: 0 0 0 4px rgba(75, 73, 172, 0.1);
        }

        .btn-primary {
            background: var(--primary);
            border: none;
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 700;
            font-family: 'Outfit', sans-serif;
            letter-spacing: 0.5px;
            transition: all 0.3s;
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(75, 73, 172, 0.2);
        }

        .step-badge {
            width: 32px;
            height: 32px;
            background: var(--primary);
            color: white;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 800;
            margin-right: 15px;
            font-family: 'Outfit', sans-serif;
            flex-shrink: 0;
            box-shadow: 0 4px 10px rgba(75, 73, 172, 0.2);
        }

        .step-content {
            padding-bottom: 20px;
            border-left: 2px solid #f1f5f9;
            margin-left: 16px;
            padding-left: 31px;
            position: relative;
            top: -15px;
        }
        .step-wrapper:last-child .step-content {
            border-left: none;
            padding-bottom: 0;
        }
        
        /* Disable timeline line on mobile if it looks weird, or keep it */
        @media (max-width: 576px) {
            .step-content {
                border-left: none;
                margin-left: 0;
                padding-left: 0;
                top: 0;
                padding-bottom: 30px;
            }
            .step-wrapper {
                position: relative;
            }
            .step-badge {
                position: absolute;
                top: 0;
                left: 0;
            }
            .step-header {
                padding-left: 45px;
            }
            .step-body {
                padding-left: 0;
                padding-top: 15px;
            }
        }

        .copy-toast {
            position: fixed;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%) translateY(100px);
            background: #1e293b;
            color: #fff;
            padding: 10px 20px;
            border-radius: 50px;
            font-size: 0.85rem;
            opacity: 0;
            transition: all 0.3s;
            z-index: 1050;
        }
        .copy-toast.show {
            transform: translateX(-50%) translateY(0);
            opacity: 1;
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-xl-4 col-lg-5 col-md-7 col-sm-10">
            <div class="main-card p-4">
                
                <!-- Header -->
                <div class="text-center mb-4">
                    <div class="auth-icon-box">
                        <i class="fas fa-shield-alt"></i>
                    </div>
                    <h3 class="head-title mb-1">Secure Account</h3>
                    <p class="text-secondary small">Set up 2FA to protect your data</p>
                </div>

                <!-- Messages -->
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo strpos($message, 'ENABLED') !== false ? 'success' : (strpos($message, 'DISABLED') !== false ? 'warning' : 'danger'); ?> border-0 shadow-sm rounded-3 mb-4 d-flex align-items-center">
                        <i class="fas <?php echo strpos($message, 'ENABLED') !== false ? 'fa-check-circle' : 'fa-info-circle'; ?> me-3 fs-4"></i>
                        <div><?php echo htmlspecialchars($message); ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($is_enabled): ?>
                    <!-- Enabled State -->
                    <div class="text-center py-5">
                        <div class="mb-4 position-relative d-inline-block">
                            <div class="position-absolute top-50 start-50 translate-middle" style="width: 120px; height: 120px; background: #dcfce7; border-radius: 50%; filter: blur(20px); opacity: 0.5;"></div>
                            <i class="fas fa-check-circle text-success position-relative" style="font-size: 5rem;"></i>
                        </div>
                        <h4 class="fw-bold text-dark mb-2">Protection Action</h4>
                        <p class="text-secondary mb-4 px-3">Your account is fully secured with Two-Factor Authentication.</p>
                        
                        <form method="POST">
                            <?php echo getCSRFTokenField(); ?>
                            <button type="submit" name="disable" id="disable2faBtn" class="btn btn-outline-danger w-100 rounded-3 py-3 fw-bold border-2">
                                <i class="fas fa-unlock me-2"></i> Disable Security
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <!-- Setup Wizard -->
                    <div class="setup-steps">
                        <!-- Step 1 -->
                        <div class="step-wrapper">
                            <div class="d-flex align-items-center mb-2 step-header">
                                <div class="step-badge">1</div>
                                <h6 class="fw-bold mb-0 text-dark">Scan QR Code</h6>
                            </div>
                            <div class="step-content">
                                <div class="step-body">
                                    <p class="text-secondary small mb-3">Install <strong>Google Authenticator</strong> or <strong>Authy</strong> app and scan this code.</p>
                                    <div class="text-center bg-light rounded-4 py-3">
                                        <div class="qr-container shadow-sm">
                                            <img src="<?php echo $qrUrl; ?>" alt="QR Code" class="img-fluid qr-img" width="160">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 2 -->
                        <div class="step-wrapper">
                            <div class="d-flex align-items-center mb-2 step-header">
                                <div class="step-badge">2</div>
                                <h6 class="fw-bold mb-0 text-dark">Manual Entry</h6>
                            </div>
                            <div class="step-content">
                                <div class="step-body">
                                    <p class="text-secondary small mb-2">Can't scan? Enter this code manually.</p>
                                    <div class="secret-key-box text-center position-relative" id="secretKeyBox" data-secret="<?php echo htmlspecialchars($new_secret, ENT_QUOTES, 'UTF-8'); ?>" title="Tap to copy">
                                        <?php echo $new_secret; ?>
                                        <i class="fas fa-copy ms-2 text-primary"></i>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 3 -->
                        <div class="step-wrapper">
                            <div class="d-flex align-items-center mb-2 step-header">
                                <div class="step-badge">3</div>
                                <h6 class="fw-bold mb-0 text-dark">Verify Access</h6>
                            </div>
                            <div class="step-content">
                                <div class="step-body">
                                    <p class="text-secondary small mb-3">Enter the 6-digit code from your app.</p>
                                    
                                    <form method="POST">
                                        <?php echo getCSRFTokenField(); ?>
                                        <div class="mb-3">
                                            <input type="text" name="code" class="form-control form-control-otp shadow-none" placeholder="000 000" maxlength="6" inputmode="numeric" required autocomplete="off">
                                        </div>
                                        <button type="submit" name="enable" class="btn btn-primary w-100 shadow-sm py-3">
                                            Enable 2FA <i class="fas fa-arrow-right ms-2"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="text-center mt-2 border-top pt-4">
                    <a href="../student_management/index.php" class="text-decoration-none text-secondary small fw-bold d-inline-flex align-items-center hover-primary">
                        <i class="fas fa-arrow-left me-2"></i> Return to Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="copy-toast" id="copyToast">
    <i class="fas fa-check-circle me-2 text-success"></i> Secret copied to clipboard!
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function copyToClipboard(text) {
        navigator.clipboard.writeText(text).then(() => {
            const toast = document.getElementById('copyToast');
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 2000);
        });
    }

    // Auto-focus OTP input on step 3
    const otpInput = document.querySelector('.form-control-otp');
    if(otpInput) {
        otpInput.addEventListener('input', function(e) {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
    }
    const disable2faBtn = document.getElementById('disable2faBtn');
    if (disable2faBtn) {
        disable2faBtn.closest('form').addEventListener('submit', function(e) {
            if (!confirm('Disabling 2FA makes your account vulnerable. Are you sure?')) {
                e.preventDefault();
            }
        });
    }
    const secretKeyBox = document.getElementById('secretKeyBox');
    if (secretKeyBox) {
        secretKeyBox.addEventListener('click', () => copyToClipboard(secretKeyBox.dataset.secret));
    }
</script>
</body>
</html>
