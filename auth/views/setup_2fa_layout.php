<?php
/**
 * ScholarAIMS - Setup 2FA View Presentation Layout Shell
 * Extracted View Partial (Step 65)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup 2FA - Students Portal</title>
    <?php include __DIR__ . '/../../includes/favicons.php'; ?>
    <!-- Bootstrap 5 -->
    <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/assets/vendors/bootstrap/css/bootstrap.min.css" />
    <!-- FontAwesome -->
    <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/assets/vendors/font-awesome-6/css/all.min.css">
    
    <style>
        :root {
            --primary: #4b49ac;
            --primary-dark: #3f3da1;
            --secondary: #6B9BD1;
            --dark: #0F172A;
            --light: #F4F6FA;
        }
        
        body {
            font-family: Inter, "Segoe UI", Arial, sans-serif !important;
            background-color: var(--light);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .setup-card {
            background: #ffffff;
            border-radius: 24px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.05);
            max-width: 500px;
            width: 100%;
            overflow: hidden;
            border: 1px solid rgba(0,0,0,0.03);
        }
        
        .setup-header {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #ffffff;
            padding: 35px 30px;
            text-align: center;
            position: relative;
        }
        
        .setup-header i {
            font-size: 48px;
            margin-bottom: 12px;
            color: rgba(255,255,255,0.9);
        }
        
        .setup-header h4 {
            font-weight: 700;
            margin: 0;
        }
        
        .setup-body {
            padding: 35px 30px;
        }
        
        .qr-box {
            background: #F8FAFC;
            border: 2px dashed #E2E8F0;
            border-radius: 16px;
            padding: 20px;
            text-align: center;
            margin-bottom: 25px;
        }
        
        .qr-box img {
            border-radius: 12px;
            box-shadow: 0 8px 16px rgba(0,0,0,0.06);
            background: #fff;
            padding: 8px;
        }
        
        .secret-key {
            font-family: monospace;
            font-size: 16px;
            letter-spacing: 2px;
            background: #E2E8F0;
            color: var(--dark);
            padding: 8px 16px;
            border-radius: 8px;
            display: inline-block;
            margin-top: 10px;
            font-weight: 600;
        }
        
        .btn-custom-primary {
            background-color: var(--primary);
            color: white;
            font-weight: 600;
            padding: 12px 24px;
            border-radius: 12px;
            border: none;
            width: 100%;
            transition: all 0.3s ease;
        }
        
        .btn-custom-primary:hover {
            background-color: var(--primary-dark);
            color: white;
            transform: translateY(-1px);
        }
        
        .btn-custom-danger {
            background-color: #EF4444;
            color: white;
            font-weight: 600;
            padding: 12px 24px;
            border-radius: 12px;
            border: none;
            width: 100%;
            transition: all 0.3s ease;
        }
        
        .btn-custom-danger:hover {
            background-color: #DC2626;
            color: white;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 50px;
            font-size: 13px;
            font-weight: 600;
            margin-top: 8px;
        }
        
        .status-enabled {
            background: rgba(16, 185, 129, 0.15);
            color: #059669;
        }
        
        .status-disabled {
            background: rgba(239, 68, 68, 0.15);
            color: #DC2626;
        }

        .step-num {
            width: 24px;
            height: 24px;
            background: var(--primary);
            color: white;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 700;
            margin-right: 8px;
        }
    </style>
</head>
<body>

<div class="setup-card">
    <div class="setup-header">
        <i class="fa fa-shield"></i>
        <h4>Two-Factor Security</h4>
        <div>
            <?php if ($is_enabled): ?>
                <span class="status-badge status-enabled"><i class="fa fa-check-circle"></i> Enabled</span>
            <?php else: ?>
                <span class="status-badge status-disabled"><i class="fa fa-times-circle"></i> Disabled</span>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="setup-body">
        
        <?php if (!empty($message)): ?>
            <div class="alert alert-info border-0 shadow-sm rounded-3 mb-4" role="alert">
                <i class="fa fa-info-circle me-2"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if (!$is_enabled): ?>
            <!-- Enable Flow -->
            <p class="text-muted small mb-3">Add an extra layer of security to your account by configuring Google Authenticator or any TOTP app.</p>
            
            <div class="mb-3 fw-bold fs-6 text-dark">
                <span class="step-num">1</span> Scan QR Code
            </div>
            
            <div class="qr-box">
                <div id="qrcode" class="d-inline-block bg-white p-2 rounded-3 shadow-sm"></div>
                <div class="text-muted small mt-2">Or enter manual key:</div>
                <div class="secret-key"><?php echo htmlspecialchars($new_secret); ?></div>
            </div>

            <form method="POST" action="">
                <?php echo getCSRFTokenField(); ?>
                <div class="mb-3 fw-bold fs-6 text-dark">
                    <span class="step-num">2</span> Enter Authenticator Code
                </div>
                <div class="mb-4">
                    <input type="text" name="code" class="form-control form-control-lg text-center fw-bold letter-spacing-2" placeholder="000000" maxlength="6" required autocomplete="off">
                </div>
                <button type="submit" name="enable" class="btn-custom-primary">
                    <i class="fa fa-lock me-2"></i> Enable 2FA
                </button>
            </form>
        <?php else: ?>
            <!-- Disable Flow -->
            <div class="text-center py-3 mb-4">
                <i class="fa fa-shield text-success display-4 mb-3"></i>
                <h5 class="fw-bold">Your Account is Protected</h5>
                <p class="text-muted small">Two-factor authentication is currently active. You will be prompted for an authenticator code when logging in.</p>
            </div>
            
            <?php if ($twoFactorRequired): ?>
                <div class="alert alert-success border-0 rounded-3 mb-0" role="status">
                    <i class="fa fa-lock me-2"></i> Two-factor authentication is required for this privileged account.
                </div>
            <?php else: ?>
            <form method="POST" action="" id="disable2faForm">
                <?php echo getCSRFTokenField(); ?>
                <input type="hidden" name="disable" value="1">
                <div class="mb-3 text-start">
                    <label class="form-label fw-semibold">Current Password</label>
                    <input type="password" name="current_password" class="form-control" required autocomplete="current-password">
                </div>
                <div class="mb-3 text-start">
                    <label class="form-label fw-semibold">Authenticator Code</label>
                    <input type="text" name="disable_code" class="form-control text-center fw-bold letter-spacing-2" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code">
                </div>
                <button type="button" class="btn-custom-danger js-btn-disable-2fa">
                    <i class="fa fa-unlock me-2"></i> Disable 2FA
                </button>
            </form>
            <?php endif; ?>
        <?php endif; ?>

        <div class="text-center mt-4">
            <a href="<?php echo $appBase; ?>dashboard" class="text-decoration-none text-muted small"><i class="fa fa-arrow-left me-1"></i> Back to Dashboard</a>
        </div>
    </div>
</div>

<script src="<?php echo $appBase; ?>student_management/assets/vendors/qrcode/qrcode.min.js"></script>
<?php include __DIR__ . '/../../includes/toast_notifications.php'; ?>
<script nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
document.addEventListener('DOMContentLoaded', function() {
    const otpUri = <?php echo json_encode($otpAuthUri ?? ''); ?>;
    const qrContainer = document.getElementById('qrcode');
    if (qrContainer && otpUri && typeof QRCode !== 'undefined') {
        new QRCode(qrContainer, {
            text: otpUri,
            width: 160,
            height: 160,
            colorDark: "#0F172A",
            colorLight: "#FFFFFF",
            correctLevel: QRCode.CorrectLevel.M
        });
    }
});

document.addEventListener('click', function(e) {
    const btn = e.target.closest('.js-btn-disable-2fa');
    if (!btn) return;
    e.preventDefault();
    if (typeof window.smartConfirm === 'function') {
        window.smartConfirm('Disable 2FA', 'Are you sure you want to disable 2FA? This will make your account less secure.', function() {
            document.getElementById('disable2faForm')?.submit();
        });
    } else {
        document.getElementById('disable2faForm')?.submit();
    }
});
</script>

</body>
</html>
