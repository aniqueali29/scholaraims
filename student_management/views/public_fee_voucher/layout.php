<?php
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Find Fee Voucher | ScholarAIMS</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBase, ENT_QUOTES, 'UTF-8'); ?>student_management/assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBase, ENT_QUOTES, 'UTF-8'); ?>student_management/assets/vendors/css/vendor.bundle.base.css">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBase, ENT_QUOTES, 'UTF-8'); ?>student_management/assets/css/public_fee_voucher.css?v=<?php echo (int)filemtime(__DIR__ . '/../../assets/css/public_fee_voucher.css'); ?>">
    <?php include __DIR__ . '/../../../includes/favicons.php'; ?>
</head>
<body>
<main class="voucher-lookup-shell">
    <section class="voucher-lookup-card" aria-labelledby="voucherLookupTitle">
        <div class="voucher-lookup-icon" aria-hidden="true"><i class="fas fa-file-invoice-dollar"></i></div>
        <p class="voucher-lookup-brand">ScholarAIMS</p>
        <h1 id="voucherLookupTitle">Find your fee voucher</h1>
        <p class="voucher-lookup-copy">No portal login is required. Verify your student details to securely open the latest payable voucher.</p>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <?php echo getCSRFTokenField(); ?>
            <div class="mb-3">
                <label for="voucherRollNumber" class="form-label">Student roll number</label>
                <input id="voucherRollNumber" name="roll_number" class="form-control" maxlength="64" required autofocus value="<?php echo htmlspecialchars($rollNumber, ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. 26-MT-1">
            </div>
            <div class="mb-3">
                <label for="voucherVerification" class="form-label">Date of birth or full CNIC/B-Form</label>
                <input id="voucherVerification" name="verification" class="form-control" maxlength="32" required value="<?php echo htmlspecialchars($verification, ENT_QUOTES, 'UTF-8'); ?>" placeholder="YYYY-MM-DD or 13-digit identity number">
                <div class="form-text">You may also use the full father/guardian CNIC recorded by the institute.</div>
            </div>
            <div class="mb-4">
                <label for="voucherCaptcha" class="form-label">Security verification</label>
                <div class="voucher-captcha-row">
                    <img src="<?php echo htmlspecialchars($appBase, ENT_QUOTES, 'UTF-8'); ?>auth/captcha_gen.php" alt="Math security question" class="voucher-captcha-image">
                    <input id="voucherCaptcha" name="captcha" type="number" inputmode="numeric" class="form-control" required placeholder="Answer">
                </div>
            </div>
            <button class="btn btn-primary w-100" type="submit"><i class="fas fa-search me-2"></i>Open latest voucher</button>
        </form>

        <a class="voucher-login-link" href="<?php echo htmlspecialchars($appBase . 'login', ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-arrow-left me-2"></i>Back to portal sign in</a>
        <p class="voucher-privacy-note"><i class="fas fa-shield-alt me-1"></i>Your identity details are used only to verify this lookup.</p>
    </section>
</main>
</body>
</html>
