<?php
/**
 * ScholarAIMS - Student QR Attendance Scan Result Presentation Layout Shell
 * Extracted View Partial (Step 78)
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
    <title>Mark Attendance - QR Scan</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo function_exists('getAssetVersion') ? getAssetVersion() : time(); ?>">
    <style>
        body { background: #f8fafc; font-family: 'Inter', system-ui, sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 20px; }
        .result-card { background: white; border-radius: 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.06); max-width: 480px; width: 100%; overflow: hidden; border: 1px solid #f1f5f9; text-align: center; padding: 40px 30px; }
        .status-icon { width: 80px; height: 80px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 2.2rem; margin-bottom: 20px; }
        .status-icon.success { background: #dcfce7; color: #16a34a; }
        .status-icon.info { background: #e0f2fe; color: #0284c7; }
        .status-icon.error { background: #fee2e2; color: #dc2626; }
        .btn-home { background: #4b49ac; color: white; border-radius: 12px; padding: 12px 24px; font-weight: 600; text-decoration: none; display: inline-block; transition: background 0.2s; }
        .btn-home:hover { background: #3f3da1; color: white; }
    </style>
</head>
<body>

<div class="result-card">
    <?php if (!empty($awaitingConfirmation)): ?>
        <div class="status-icon info"><i class="fa-solid fa-qrcode"></i></div>
        <h3 class="fw-bold text-dark mb-2">Confirm Attendance</h3>
        <p class="text-muted mb-4">Confirm this live class QR before recording your attendance.</p>
        <form method="post" class="mb-3">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">
            <button type="submit" class="btn-home border-0"><i class="fa-solid fa-circle-check me-2"></i> Mark Attendance</button>
        </form>
    <?php elseif ($res && !empty($res['success'])): ?>
        <?php if (!empty($res['already'])): ?>
            <div class="status-icon info">
                <i class="fa-solid fa-circle-info"></i>
            </div>
            <h3 class="fw-bold text-dark mb-2">Already Marked</h3>
            <p class="text-muted mb-4">Hello <strong><?php echo htmlspecialchars($res['student_name']); ?></strong>, your attendance for <strong><?php echo htmlspecialchars($res['class_info']); ?></strong> is already marked <?= htmlspecialchars($res['status'] ?? 'recorded') ?> for this lecture.</p>
        <?php else: ?>
            <div class="status-icon success">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <h3 class="fw-bold text-dark mb-2">Attendance Marked!</h3>
            <p class="text-muted mb-4">Hello <strong><?php echo htmlspecialchars($res['student_name']); ?></strong>, your attendance for <strong><?php echo htmlspecialchars($res['class_info']); ?></strong> has been successfully marked <strong>PRESENT</strong>.</p>
        <?php endif; ?>
    <?php else: ?>
        <div class="status-icon error">
            <i class="fa-solid fa-circle-xmark"></i>
        </div>
        <h3 class="fw-bold text-dark mb-2">Scan Failed</h3>
        <p class="text-muted mb-4"><?php echo htmlspecialchars($error ?: ($res['error'] ?? 'Unable to mark attendance.')); ?></p>
    <?php endif; ?>

    <a href="../student_management/index.php" class="btn-home<?php echo !empty($awaitingConfirmation) ? ' bg-secondary' : ''; ?>">
        <i class="fa-solid fa-house me-2"></i> Go to Dashboard
    </a>
</div>

</body>
</html>
