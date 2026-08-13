<?php
$includes = [
    '../includes/security_headers.php', 
    '../includes/session_config.php', 
    '../includes/license_helper.php'
];
foreach($includes as $inc) { if (file_exists($inc)) require_once($inc); }

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$error = $_GET['error'] ?? 'invalid_license';
$activation_error = '';

// Handle Manual Activation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activate_license'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Security Violation.");
    }
    
    $license_key = trim($_POST['license_key'] ?? '');
    $email = trim($_POST['email'] ?? '');
    
    try {
        if (file_exists('../connection/db_config.php')) require_once('../connection/db_config.php');
        if (LicenseHelper::activate($license_key, $email)) {
            $_SESSION['license_v_session'] = true;
            header("Location: ../dashboard?activated=1");
            exit;
        }
    } catch (Exception $e) {
        $activation_error = $e->getMessage();
        $error = 'invalid_license';
    }
}

$error_map = [
    'invalid_license' => 'The license key provided is not registered or has been revoked.',
    'domain_mismatch' => 'This license is locked to another domain. Please contact support.',
    'expired' => 'Your subscription or support period has expired.',
    'server_error' => 'Unable to reach the license verification server.'
];

$error_detail = $error_map[$error] ?? 'Your license could not be verified at this time.';

// Priority 1: Activation Form Error
if (!empty($activation_error)) {
    $error_detail = $activation_error;
} 
// Priority 2: System Sync Error (Detailed reason from Server)
elseif (isset($_SESSION['sync_error'])) {
    $error_detail = $_SESSION['sync_error'];
    unset($_SESSION['sync_error']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>License Required</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style nonce="<?= CSP_NONCE ?>">
        :root {
            --primary: #2563eb;
            --danger: #e11d48;
            --slate-50: #f8fafc;
            --slate-100: #f1f5f9;
            --slate-200: #e2e8f0;
            --slate-400: #94a3b8;
            --slate-600: #475569;
            --slate-900: #0f172a;
        }
        
        body { 
            background-color: var(--slate-50);
            background-image: radial-gradient(at 100% 0%, rgba(37, 99, 235, 0.05) 0px, transparent 50%),
                              radial-gradient(at 0% 100%, rgba(225, 29, 72, 0.05) 0px, transparent 50%);
            display: flex; 
            align-items: center; 
            justify-content: center; 
            min-height: 100vh; 
            font-family: 'Outfit', sans-serif;
            color: var(--slate-900);
            margin: 0;
            padding: 20px;
        }

        .auth-card {
            background: #ffffff;
            border-radius: 32px;
            padding: 50px;
            width: 100%;
            max-width: 540px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.08);
            text-align: center;
            border: 1px solid var(--slate-100);
            position: relative;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #fff1f2;
            color: var(--danger);
            padding: 8px 16px;
            border-radius: 100px;
            font-weight: 600;
            font-size: 13px;
            margin-bottom: 24px;
        }
        
        .status-badge i {
            font-size: 10px;
        }

        h1 {
            font-weight: 700;
            font-size: 32px;
            letter-spacing: -0.02em;
            margin-bottom: 12px;
            color: var(--slate-900);
        }

        .description {
            color: var(--slate-600);
            font-size: 15px;
            line-height: 1.6;
            margin-bottom: 30px;
        }

        .error-info {
            background: var(--slate-50);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 30px;
            text-align: left;
            border: 1px solid var(--slate-200);
        }

        .error-info-label {
            font-size: 11px;
            font-weight: 700;
            color: var(--slate-400);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            display: block;
            margin-bottom: 6px;
        }

        .error-info-value {
            font-weight: 500;
            color: var(--slate-900);
            font-size: 14px;
        }

        .form-label {
            font-weight: 600;
            font-size: 14px;
            color: var(--slate-900);
            text-align: left;
            display: block;
            margin-bottom: 8px;
        }

        .form-control {
            border-radius: 12px;
            padding: 12px 16px;
            border: 1px solid var(--slate-200);
            font-size: 14px;
            transition: all 0.2s;
        }

        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
        }

        .actions {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .btn-primary {
            background: var(--primary);
            border: none;
            padding: 14px 28px;
            border-radius: 14px;
            font-weight: 600;
            font-size: 15px;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
        }

        .btn-primary:hover {
            background: #1d4ed8;
            transform: translateY(-1px);
            box-shadow: 0 10px 20px -5px rgba(37, 99, 235, 0.2);
        }

        .btn-ghost {
            background: transparent;
            border: 1px solid var(--slate-200);
            color: var(--slate-600);
            padding: 14px 28px;
            border-radius: 14px;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.2s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-ghost:hover {
            background: var(--slate-100);
            color: var(--slate-900);
            border-color: var(--slate-400);
        }

        .support-link {
            display: block;
            margin-top: 30px;
            font-size: 13px;
            color: var(--slate-400);
            text-decoration: none;
            transition: color 0.2s;
        }

        .support-link:hover {
            color: var(--primary);
        }

        #activation-form {
            display: none;
            text-align: left;
            margin-bottom: 30px;
            border-top: 1px solid var(--slate-100);
            padding-top: 30px;
        }

        #activation-form.is-visible { display: block; }
        .is-hidden { display: none !important; }

        /* Responsive */
        @media (max-width: 576px) {
            .auth-card {
                padding: 40px 24px;
            }
            h1 { font-size: 28px; }
        }
    </style>
    <!-- Frame Breakout Script -->
    <script nonce="<?= CSP_NONCE ?>">
        if (window.top !== window.self) {
            window.top.location.href = window.location.href;
        }
    </script>
</head>
<body>
    <div class="auth-card">
        <div class="status-badge">
            <i class="fas fa-circle"></i>
            Verification Required
        </div>

        <h1>Access Restricted</h1>
        <p class="description">
            Your access to the digital campus is currently pending verification. Please provide a valid license key to continue.
        </p>

        <div class="error-info">
            <span class="error-info-label">System Diagnostic</span>
            <div class="error-info-value">
                <span class="text-danger fw-bold">ERROR_<?php echo htmlspecialchars(strtoupper(str_replace([' ', '<', '>'], '_', $error))); ?>:</span>
                <?php echo htmlspecialchars($error_detail); ?>
            </div>
        </div>

        <!-- Hidden Activation Form -->
        <div id="activation-form">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="activate_license" value="1">
                <div class="mb-3">
                    <label class="form-label">Gumroad License Key</label>
                    <input type="text" name="license_key" class="form-control" placeholder="SLP-XXXXX-XXXXX-XXXXX" required>
                </div>
                <div class="mb-4">
                    <label class="form-label">Registered Email</label>
                    <input type="email" name="email" class="form-control" placeholder="customer@example.com" required>
                </div>
                <button type="submit" name="activate_license" class="btn btn-primary">
                    <i class="fas fa-check-circle"></i>
                    Activate Portal
                </button>
            </form>
        </div>

        <div class="actions">
            <button id="main-action-btn" class="btn btn-primary">
                Update License Key
                <i class="fas fa-key fs-6"></i>
            </button>
            <a href="https://scholaraims.gumroad.com/l/bkkiku" target="_blank" class="btn btn-ghost">
                Manage on Gumroad
                <i class="fas fa-external-link-alt fs-6"></i>
            </a>
            <a href="../dashboard?sync_license=1" class="btn btn-ghost">
                <i class="fas fa-sync-alt"></i>
                Retry Verification
            </a>
        </div>

        <a href="mailto:support@sharelimitless.com" class="support-link">
            Need help? Contact System Administrator
        </a>
    </div>

    <script nonce="<?= CSP_NONCE ?>">
        function showActivationForm() {
            document.getElementById('activation-form')?.classList.add('is-visible');
            document.getElementById('main-action-btn')?.classList.add('is-hidden');
        }

        document.getElementById('main-action-btn')?.addEventListener('click', showActivationForm);
        
        <?php if (!empty($activation_error)): ?>
        showActivationForm();
        <?php endif; ?>
    </script>
</body>
</html>
