<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Access Restricted - Students Portal</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body class="bg-light d-flex align-items-center justify-content-center vh-100">
    <div class="card shadow-lg border-0 rounded-4 p-5 text-center portal-restricted-card">
        <div class="mb-4 text-warning">
            <i class="fas fa-exclamation-triangle fa-4x"></i>
        </div>
        <h2 class="fw-bold mb-3">Institution Not Available</h2>
        <p class="text-muted mb-4 fs-5">
            <?php echo htmlspecialchars($message ?? 'This institution portal is currently inactive or awaiting verification.'); ?>
        </p>
        <div class="d-grid gap-2">
            <a href="../auth/logout.php" class="btn btn-primary rounded-pill py-2">
                <i class="fas fa-sign-out-alt me-2"></i>Logout
            </a>
        </div>
    </div>
</body>
</html>
