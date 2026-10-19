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
    <title>Two-Factor Security - ScholarAIMS</title>
    <?php include __DIR__ . '/../../includes/favicons.php'; ?>
    <!-- Bootstrap 5 -->
    <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/assets/vendors/bootstrap/css/bootstrap.min.css" />
    <!-- FontAwesome -->
    <link rel="stylesheet" href="<?php echo $appBase; ?>student_management/assets/vendors/font-awesome-6/css/all.min.css">
    
    <style>
        :root { --primary: #2563eb; --primary-dark: #1d4ed8; --dark: #0f172a; --muted: #64748b; --line: #e2e8f0; --light: #f4f7fb; }
        
        body {
            font-family: Inter, "Segoe UI", Arial, sans-serif !important;
            background-color: var(--light);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        
        .setup-card {
            background: #ffffff;
            border-radius: 18px;
            box-shadow: 0 18px 48px rgba(15, 23, 42, 0.08);
            max-width: 760px;
            width: 100%;
            overflow: hidden;
            border: 1px solid var(--line);
        }
        
        .setup-header {
            color: var(--dark);
            padding: 22px 28px;
            display: flex;
            align-items: center;
            gap: 14px;
            border-bottom: 1px solid var(--line);
        }
        
        .setup-icon {
            width: 42px;
            height: 42px;
            display: grid;
            place-items: center;
            flex: 0 0 42px;
            border-radius: 12px;
            font-size: 19px;
            color: var(--primary);
            background: #eff6ff;
        }
        
        .setup-header h4 {
            font-weight: 700;
            margin: 0 0 2px;
            font-size: 20px;
        }

        .setup-header p { margin: 0; color: var(--muted); font-size: 13px; }
        .setup-heading { min-width: 0; }
        .setup-status { margin-left: auto; }
        
        .setup-body {
            padding: 24px 28px 0;
        }

        .setup-intro { color: var(--muted); font-size: 14px; margin-bottom: 20px; }
        .setup-grid { display: grid; grid-template-columns: 240px minmax(0, 1fr); gap: 24px; align-items: start; }
        .setup-panel { min-width: 0; }
        .step-title { display: flex; align-items: center; margin-bottom: 12px; color: var(--dark); font-size: 14px; font-weight: 700; }
        
        .qr-box {
            background: #F8FAFC;
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 14px;
            text-align: center;
            margin: 0;
        }
        
        .qr-box img {
            border-radius: 8px;
            background: #fff;
            padding: 4px;
        }
        
        .secret-key {
            font-family: monospace;
            font-size: 12px;
            letter-spacing: 1px;
            background: #eef2f7;
            color: var(--dark);
            padding: 8px 10px;
            border-radius: 7px;
            display: block;
            margin-top: 8px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }
        
        .btn-custom-primary {
            background-color: var(--primary);
            color: white;
            font-weight: 600;
            min-height: 48px;
            padding: 11px 20px;
            border-radius: 9px;
            border: none;
            width: 100%;
            transition: background-color .2s ease, box-shadow .2s ease;
        }
        
        .btn-custom-primary:hover {
            background-color: var(--primary-dark);
            color: white;
            box-shadow: 0 8px 18px rgba(37, 99, 235, .18);
        }
        
        .btn-custom-danger {
            background-color: #EF4444;
            color: white;
            font-weight: 600;
            padding: 12px 24px;
            border-radius: 9px;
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
            margin: 0;
        }
        
        .status-enabled {
            background: rgba(16, 185, 129, 0.15);
            color: #059669;
        }
        
        .status-disabled {
            background: #fff7ed;
            color: #9a3412;
            border: 1px solid #fed7aa;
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

        .form-control { border-color: #cbd5e1; border-radius: 9px; min-height: 48px; }
        .form-control:focus { border-color: #60a5fa; box-shadow: 0 0 0 3px rgba(37, 99, 235, .12); }
        .setup-alert { background: #eff6ff; color: #1e3a5f; border: 1px solid #bfdbfe !important; box-shadow: none !important; font-size: 14px; }
        .setup-footer { margin: 24px -28px 0; padding: 15px 28px; border-top: 1px solid var(--line); text-align: center; }
        .protected-state { text-align: center; padding: 6px 0 18px; }
        .protected-icon { width: 46px; height: 46px; display: grid; place-items: center; margin: 0 auto 12px; border-radius: 50%; background: #ecfdf5; color: #059669; font-size: 22px; }
        .protected-state p { max-width: 520px; margin: 0 auto; line-height: 1.5; }

        @media (max-width: 640px) {
            body { align-items: flex-start; padding: 8px; }
            .setup-card { border-radius: 14px; }
            .setup-header { gap: 10px; padding: 13px 14px; }
            .setup-icon { width: 36px; height: 36px; flex-basis: 36px; border-radius: 10px; font-size: 17px; }
            .setup-header h4 { margin: 0; font-size: 17px; white-space: nowrap; }
            .setup-header p { display: none; }
            .setup-status { flex: 0 0 auto; }
            .status-badge { padding: 5px 9px; font-size: 11px; white-space: nowrap; }
            .setup-body { padding: 16px 14px 0; }
            .setup-alert { margin-bottom: 14px !important; }
            .setup-intro { display: none; }
            .setup-grid { grid-template-columns: 1fr; gap: 14px; }
            .qr-box { max-width: 230px; padding: 10px; margin: 0 auto; }
            #qrcode img, #qrcode canvas { width: 128px !important; height: 128px !important; }
            .setup-footer { margin: 16px -14px 0; padding: 12px 14px; }
        }

        @media (max-width: 480px) {
            .setup-status { display: none; }
        }
    </style>
</head>
<body>

<div class="setup-card">
    <div class="setup-header">
        <i class="fa fa-fingerprint setup-icon" aria-hidden="true"></i>
        <div class="setup-heading">
            <h4>Two-Factor Security</h4>
            <p>Protect your ScholarAIMS account with an authenticator app.</p>
        </div>
        <div class="setup-status">
            <?php if ($is_enabled): ?>
                <span class="status-badge status-enabled"><i class="fa fa-check-circle"></i> Enabled</span>
            <?php else: ?>
                <span class="status-badge status-disabled"><?php echo $twoFactorRequired ? 'Setup required' : 'Not enabled'; ?></span>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="setup-body">
        
        <?php if (!empty($message)): ?>
            <div class="alert setup-alert rounded-3 mb-4" role="alert">
                <i class="fa fa-info-circle me-2"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if (!$is_enabled): ?>
            <!-- Enable Flow -->
            <p class="setup-intro">Use Google Authenticator, Microsoft Authenticator, Authy, or any compatible TOTP app.</p>

            <div class="setup-grid">
                <section class="setup-panel" aria-labelledby="scan-qr-title">
                    <div class="step-title" id="scan-qr-title"><span class="step-num">1</span> Scan the QR code</div>
                    <div class="qr-box">
                        <div id="qrcode" class="d-inline-block bg-white rounded-3"></div>
                        <div class="text-muted small mt-2">Cannot scan it? Enter this key:</div>
                        <div class="secret-key"><?php echo htmlspecialchars($new_secret); ?></div>
                    </div>
                </section>

                <form method="POST" action="" class="setup-panel">
                    <?php echo getCSRFTokenField(); ?>
                    <div class="step-title"><span class="step-num">2</span> Verify your authenticator</div>
                    <p class="text-muted small mb-3">Enter the six-digit code shown in your authenticator app.</p>
                    <div class="mb-3">
                        <label for="twoFactorCode" class="form-label small fw-semibold">Authentication code</label>
                        <input id="twoFactorCode" type="text" name="code" class="form-control form-control-lg text-center fw-bold letter-spacing-2" placeholder="000000" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code">
                    </div>
                    <button type="submit" name="enable" class="btn-custom-primary">
                        <i class="fa fa-lock me-2"></i> Enable two-factor security
                    </button>
                </form>
            </div>
        <?php else: ?>
            <!-- Disable Flow -->
            <div class="protected-state">
                <span class="protected-icon"><i class="fa fa-check" aria-hidden="true"></i></span>
                <h5 class="fw-bold mb-2">Your Account is Protected</h5>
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

        <div class="setup-footer">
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
            width: 144,
            height: 144,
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
