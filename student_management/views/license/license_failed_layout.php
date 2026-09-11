<?php
/**
 * ScholarAIMS - License Verification & Activation Presentation Layout Shell
 * Compact Enterprise SaaS Architecture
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
    <title>License Verification — <?= htmlspecialchars($product_name) ?></title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo defined('SA_BUILD') ? SA_BUILD : time(); ?>">
    <style>
        *, html, body {
            box-sizing: border-box !important;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
            -webkit-font-smoothing: antialiased;
        }
        body {
            background-color: #f4f7fb;
            background-image: radial-gradient(ellipse at 50% 0%, rgba(37, 99, 235, 0.05) 0%, transparent 65%);
            color: #0f172a;
            min-height: 100vh;
            margin: 0;
            padding: 32px 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow-x: hidden;
            width: 100%;
        }
        .license-card-wrap {
            width: 100%;
            max-width: 480px;
            margin: 12px auto;
        }
        .license-card {
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 16px 36px -8px rgba(15, 23, 42, 0.08), 0 1px 2px rgba(0, 0, 0, 0.02);
            overflow: hidden;
            width: 100%;
            box-sizing: border-box;
        }
        
        /* 1. Header Zone */
        .license-header-zone {
            padding: 1.35rem 1.75rem 0.95rem;
            text-align: center;
            background: linear-gradient(180deg, #fafbfd 0%, #ffffff 100%);
            border-bottom: 1px solid #f1f5f9;
        }
        .brand-logo-wrap {
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 0.45rem;
        }
        .brand-logo-img {
            max-height: 30px;
            max-width: 150px;
            object-fit: contain;
        }
        .brand-name-fallback {
            font-size: 1.2rem;
            font-weight: 800;
            color: #1e3a8a;
            letter-spacing: -0.02em;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }
        .license-main-title {
            font-size: 1.18rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.2;
            margin-bottom: 0.15rem;
            letter-spacing: -0.01em;
        }
        .license-main-sub {
            font-size: 0.78rem;
            color: #64748b;
            margin-bottom: 0.5rem;
            line-height: 1.3;
        }
        .institution-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            padding: 0.2rem 0.65rem;
            font-size: 0.72rem;
            font-weight: 600;
            color: #475569;
            max-width: 100%;
            overflow-wrap: anywhere;
        }
        .institution-pill i {
            color: #2563eb;
            font-size: 0.7rem;
        }

        /* 2. Body Zone */
        .license-body-zone {
            padding: 1.15rem 1.75rem 1.35rem;
        }

        /* 3. Compact Status / Warning Panel */
        .status-panel {
            border-radius: 10px;
            padding: 0.8rem 0.95rem;
            margin-bottom: 1rem;
            border: 1px solid transparent;
            box-sizing: border-box;
            width: 100%;
        }
        .status-panel-warning {
            background: #fffbeb;
            border-color: #fef3c7;
            color: #92400e;
        }
        .status-panel-danger {
            background: #fef2f2;
            border-color: #fee2e2;
            color: #991b1b;
        }
        .status-panel-primary {
            background: #eff6ff;
            border-color: #dbeafe;
            color: #1e40af;
        }
        .status-panel-secondary {
            background: #f8fafc;
            border-color: #e2e8f0;
            color: #475569;
        }
        .status-panel-header {
            display: flex;
            align-items: center;
            gap: 0.45rem;
            font-weight: 700;
            font-size: 0.86rem;
            margin-bottom: 0.2rem;
        }
        .status-panel-warning .status-panel-header { color: #b45309; }
        .status-panel-danger .status-panel-header { color: #b91c1c; }
        .status-panel-primary .status-panel-header { color: #1d4ed8; }
        .status-panel-secondary .status-panel-header { color: #334155; }

        .status-panel-desc {
            font-size: 0.76rem;
            line-height: 1.35;
            margin-bottom: 0.35rem;
            opacity: 0.95;
        }
        .status-panel-host-inline {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            font-size: 0.74rem;
            font-weight: 500;
            flex-wrap: wrap;
        }
        .status-panel-host-inline code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace !important;
            font-size: 0.75rem;
            font-weight: 700;
            background: #ffffff;
            padding: 1px 5px;
            border-radius: 4px;
            border: 1px solid rgba(0, 0, 0, 0.12);
            color: inherit;
        }

        /* 4. Form Labels & Input Groups */
        .form-group-wrap {
            margin-bottom: 0.8rem;
        }
        .form-label-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 0.78rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.3rem;
        }
        .form-required-badge {
            font-size: 0.65rem;
            font-weight: 500;
            color: #64748b;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 1px 5px;
            border-radius: 5px;
        }
        .input-group-custom {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
        }
        .input-group-icon {
            position: absolute;
            left: 12px;
            color: #94a3b8;
            font-size: 0.85rem;
            pointer-events: none;
            transition: color 0.2s ease;
        }
        .form-control-custom {
            height: 42px;
            border-radius: 9px;
            border: 1.5px solid #d9e1ec;
            background: #fbfcfe;
            padding-left: 38px;
            padding-right: 12px;
            font-size: 0.82rem;
            color: #0f172a;
            width: 100%;
            box-sizing: border-box;
            transition: all 0.2s ease;
        }
        .form-control-custom:focus {
            border-color: #2563eb;
            background: #ffffff;
            outline: none;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .form-control-custom:focus + .input-group-icon,
        .input-group-custom:focus-within .input-group-icon {
            color: #2563eb;
        }
        .form-control-custom.code-input {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace !important;
            letter-spacing: 0.05em;
            font-weight: 600;
            text-transform: uppercase;
        }

        /* 5. Primary CTA */
        .btn-activate {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: #ffffff !important;
            border-radius: 10px;
            height: 44px;
            font-size: 0.86rem;
            font-weight: 700;
            border: none;
            width: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 3px 10px rgba(37, 99, 235, 0.22);
            text-decoration: none;
            margin-top: 0.35rem;
            user-select: none;
        }
        .btn-activate:hover {
            background: linear-gradient(135deg, #1d4ed8 0%, #1e40af 100%);
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(37, 99, 235, 0.28);
        }
        .btn-activate:active {
            transform: translateY(0);
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.18);
        }
        .btn-activate:disabled {
            opacity: 0.75;
            cursor: not-allowed;
            transform: none !important;
        }

        /* 6. Support & Metadata Footer */
        .license-footer-zone {
            margin-top: 1rem;
            padding-top: 0.85rem;
            border-top: 1px solid #f1f5f9;
            text-align: center;
        }
        .support-text-row {
            font-size: 0.76rem;
            color: #64748b;
            margin-bottom: 0.4rem;
        }
        .support-text-row a {
            color: #2563eb;
            font-weight: 600;
            text-decoration: none;
        }
        .support-text-row a:hover {
            text-decoration: underline;
        }
        .version-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            padding: 0.18rem 0.65rem;
            font-size: 0.68rem;
            font-weight: 600;
            color: #64748b;
        }
        .version-badge i {
            color: #10b981;
            font-size: 0.65rem;
        }

        /* Responsive Breakpoints */
        @media (max-width: 575px) {
            body {
                padding: 20px 14px;
            }
            .license-card-wrap {
                margin: 8px auto;
            }
            .license-card {
                border-radius: 14px;
            }
            .license-header-zone {
                padding: 1.15rem 1.15rem 0.85rem;
            }
            .brand-logo-img {
                max-height: 28px;
            }
            .license-main-title {
                font-size: 1.1rem;
            }
            .license-main-sub {
                font-size: 0.75rem;
            }
            .license-body-zone {
                padding: 1rem 1.15rem 1.25rem;
            }
            .status-panel {
                padding: 0.75rem 0.85rem;
                margin-bottom: 0.85rem;
            }
            .form-control-custom {
                height: 40px;
                font-size: 0.8rem;
            }
            .btn-activate {
                height: 42px;
                font-size: 0.84rem;
            }
        }

        @media (max-width: 320px) {
            body {
                padding: 12px 8px;
            }
            .license-card-wrap {
                margin: 4px auto;
            }
            .license-card {
                border-radius: 12px;
            }
            .license-header-zone {
                padding: 1rem 0.75rem 0.75rem;
            }
            .brand-logo-img {
                max-height: 24px;
            }
            .license-main-title {
                font-size: 1rem;
            }
            .license-body-zone {
                padding: 0.85rem 0.75rem 1.15rem;
            }
            .status-panel-host-inline {
                gap: 0.25rem;
            }
            .form-control-custom {
                height: 38px;
                padding-left: 32px;
                font-size: 0.78rem;
            }
            .input-group-icon {
                left: 10px;
                font-size: 0.8rem;
            }
            .btn-activate {
                height: 40px;
                font-size: 0.82rem;
            }
        }
    </style>
</head>
<body>

<div class="license-card-wrap">
    <div class="license-card">
        <!-- 1. Brand / Header Zone -->
        <div class="license-header-zone">
            <div class="brand-logo-wrap">
                <?php if (!empty($product_logo) && file_exists(__DIR__ . '/../../' . $product_logo)): ?>
                    <img src="<?= htmlspecialchars($product_logo) ?>" alt="<?= htmlspecialchars($product_name) ?>" class="brand-logo-img">
                <?php else: ?>
                    <span class="brand-name-fallback">
                        <i class="fas fa-graduation-cap text-primary"></i> <?= htmlspecialchars($product_name) ?>
                    </span>
                <?php endif; ?>
            </div>

            <h1 class="license-main-title">License Verification</h1>
            <p class="license-main-sub"><?= htmlspecialchars($error_subtitle) ?></p>

            <?php if (!empty($institution_name)): ?>
                <div>
                    <div class="institution-pill" title="Registered Customer Entity">
                        <i class="fas fa-university"></i>
                        <span>Licensed for <?= htmlspecialchars($institution_name) ?></span>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- 2. Body Zone -->
        <div class="license-body-zone">
            <!-- Structured Compact Status / Warning Panel -->
            <div class="status-panel status-panel-<?= htmlspecialchars($error_theme) ?>" role="alert">
                <div class="status-panel-header">
                    <i class="fas <?= htmlspecialchars($error_icon) ?>"></i>
                    <span><?= htmlspecialchars($error_title) ?></span>
                </div>
                <div class="status-panel-desc">
                    <?= htmlspecialchars($error_detail) ?>
                </div>
                <div class="status-panel-host-inline">
                    <span>Current host:</span>
                    <code><?= $current_host ?></code>
                </div>
            </div>

            <!-- Activation Form -->
            <form method="POST" action="" id="licenseActivationForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

                <!-- License Key Field -->
                <div class="form-group-wrap">
                    <div class="form-label-row">
                        <label for="license_key" class="mb-0">License Key / Purchase Code</label>
                        <span class="form-required-badge">Required</span>
                    </div>
                    <div class="input-group-custom">
                        <i class="fas fa-key input-group-icon"></i>
                        <input type="text" 
                               name="license_key" 
                               id="license_key" 
                               class="form-control-custom code-input" 
                               placeholder="XXXX-XXXX-XXXX-XXXX" 
                               autocomplete="off" 
                               spellcheck="false" 
                               required>
                    </div>
                </div>

                <!-- Admin Email Field -->
                <div class="form-group-wrap">
                    <div class="form-label-row">
                        <label for="email" class="mb-0">Registered Admin Email</label>
                        <span class="form-required-badge">Required</span>
                    </div>
                    <div class="input-group-custom">
                        <i class="fas fa-envelope input-group-icon"></i>
                        <input type="email" 
                               name="email" 
                               id="email" 
                               class="form-control-custom" 
                               placeholder="admin@institution.edu" 
                               autocomplete="email" 
                               required>
                    </div>
                </div>

                <!-- Activation Secret Field -->
                <div class="form-group-wrap">
                    <div class="form-label-row">
                        <label for="activation_token" class="mb-0">Activation Secret / PIN</label>
                        <span class="text-muted" style="font-size:0.7rem;">(Optional / If provided)</span>
                    </div>
                    <div class="input-group-custom">
                        <i class="fas fa-shield-halved input-group-icon"></i>
                        <input type="text"
                               name="activation_token"
                               id="activation_token"
                               class="form-control-custom code-input"
                               placeholder="e.g. ACT-XXXXXX"
                               autocomplete="off"
                               spellcheck="false">
                    </div>
                </div>

                <!-- Primary Action CTA -->
                <button type="submit" name="activate_license" id="btnActivate" class="btn-activate">
                    <i class="fas fa-shield-alt"></i>
                    <span id="btnText">Activate ScholarAIMS</span>
                </button>
            </form>

            <!-- 3. Secondary Support & Build Footer -->
            <div class="license-footer-zone">
                <div class="support-text-row">
                    Need help activating ScholarAIMS? <a href="mailto:support@scholaraims.pro">Contact Support</a>
                </div>
                <div class="version-badge">
                    <i class="fas fa-circle-check"></i>
                    <span>ScholarAIMS ERP v<?= htmlspecialchars($app_version) ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Global Toast Notifications & Modals Container -->
<?php 
$toastInclude = __DIR__ . '/../../../includes/toast_notifications.php';
if (file_exists($toastInclude)) {
    include_once($toastInclude);
}
?>
<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>

<script nonce="<?= defined('CSP_NONCE') ? CSP_NONCE : '' ?>">
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('licenseActivationForm');
    const btn = document.getElementById('btnActivate');
    const btnText = document.getElementById('btnText');
    const keyInput = document.getElementById('license_key');

    // Auto-trigger existing global toast alert if an error or status is present
    <?php if (!empty($error_detail)): ?>
    if (typeof window.showToast === 'function') {
        const toastType = '<?= $error_theme === "danger" ? "danger" : ($error_theme === "warning" ? "warning" : "info") ?>';
        window.showToast(<?= json_encode($error_title . ': ' . $error_detail) ?>, toastType, 6000);
    }
    <?php endif; ?>

    // Auto-uppercase and sanitize license input
    if (keyInput) {
        keyInput.addEventListener('input', function() {
            this.value = this.value.toUpperCase().replace(/[^A-Z0-9-]/g, '');
        });
    }

    // Submit loading state to prevent duplicate submissions
    if (form && btn) {
        form.addEventListener('submit', function() {
            btn.disabled = true;
            btnText.textContent = 'Activating Installation...';
            const icon = btn.querySelector('i');
            if (icon) icon.className = 'fas fa-spinner fa-spin';
        });
    }
});
</script>

</body>
</html>
