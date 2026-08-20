<?php
/**
 * ScholarAIMS - License Required & Activation Presentation Layout Shell
 * Extracted View Partial (Step 71)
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
    <title>License Required - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo function_exists('getAssetVersion') ? getAssetVersion() : time(); ?>">
    <style>
        body { background-color: #f8fafc; font-family: 'Inter', system-ui, sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 20px; }
        .license-card { background: #ffffff; border-radius: 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.06); max-width: 550px; width: 100%; overflow: hidden; border: 1px solid #f1f5f9; }
        .license-header { background: linear-gradient(135deg, #ef4444, #dc2626); color: white; padding: 40px 30px; text-align: center; }
        .license-header i { font-size: 54px; margin-bottom: 15px; }
        .license-header h3 { font-weight: 700; margin: 0; font-size: 1.5rem; }
        .license-body { padding: 40px 30px; }
        .error-box { background: #fef2f2; border: 1px solid #fee2e2; border-radius: 12px; padding: 16px; color: #991b1b; font-size: 0.9rem; margin-bottom: 24px; }
        .form-control { border-radius: 12px; padding: 12px 16px; border: 1px solid #cbd5e1; }
        .btn-activate { background: #4b49ac; color: white; border-radius: 12px; padding: 12px; font-weight: 600; width: 100%; border: none; transition: background 0.2s; }
        .btn-activate:hover { background: #3f3da1; color: white; }
    </style>
</head>
<body>

<div class="license-card">
    <div class="license-header">
        <i class="fa-solid fa-triangle-exclamation"></i>
        <h3>License Verification Required</h3>
    </div>

    <div class="license-body">
        <div class="error-box">
            <i class="fa-solid fa-circle-xmark me-2"></i>
            <?php echo htmlspecialchars($error_detail); ?>
        </div>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
            <div class="mb-3">
                <label for="license_key" class="form-label text-dark fw-semibold">License Key / Purchase Code</label>
                <input type="text" name="license_key" id="license_key" class="form-control" placeholder="XXXX-XXXX-XXXX-XXXX" required>
            </div>
            <div class="mb-4">
                <label for="email" class="form-label text-dark fw-semibold">Registered Admin Email</label>
                <input type="email" name="email" id="email" class="form-control" placeholder="admin@school.com" required>
            </div>

            <button type="submit" name="activate_license" class="btn-activate">
                <i class="fa-solid fa-key me-2"></i> Activate ScholarAIMS
            </button>
        </form>

        <div class="text-center mt-4">
            <small class="text-muted">Need help? Contact support@scholaraims.com</small>
        </div>
    </div>
</div>

</body>
</html>
