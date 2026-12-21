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
    <section class="voucher-lookup-card<?php echo $voucherLookup !== null ? ' voucher-results-card' : ''; ?>" aria-labelledby="voucherLookupTitle">
        <header class="voucher-lookup-header">
            <a class="voucher-auth-logo" href="<?php echo htmlspecialchars($appBase, ENT_QUOTES, 'UTF-8'); ?>">
                <img src="<?php echo htmlspecialchars($voucherLogo, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($voucherBrandName, ENT_QUOTES, 'UTF-8'); ?>">
            </a>
            <h1 id="voucherLookupTitle"><?php echo $voucherLookup !== null ? 'Your fee vouchers' : 'Find your fee vouchers'; ?></h1>
            <p class="voucher-lookup-copy">
                <?php if ($voucherLookup !== null): ?>
                    Voucher history for <strong><?php echo htmlspecialchars((string)$voucherLookup['student']['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                    (<?php echo htmlspecialchars((string)$voucherLookup['student']['roll_no'], ENT_QUOTES, 'UTF-8'); ?>).
                <?php else: ?>
                    Verify your student details to view your voucher history. No login required.
                <?php endif; ?>
            </p>
        </header>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if ($voucherLookup === null): ?>
        <form method="post" autocomplete="off">
            <?php echo getCSRFTokenField(); ?>
            <div class="mb-3">
                <label for="voucherRollNumber" class="form-label">Student roll number</label>
                <input id="voucherRollNumber" name="roll_number" class="form-control" maxlength="64" required autofocus value="<?php echo htmlspecialchars($rollNumber, ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. 26-MT-1">
            </div>
            <div class="mb-3">
                <label for="voucherVerification" class="form-label">Date of birth or full CNIC/B-Form</label>
                <input id="voucherVerification" name="verification" class="form-control" maxlength="32" required value="<?php echo htmlspecialchars($verification, ENT_QUOTES, 'UTF-8'); ?>" placeholder="YYYY-MM-DD or 13-digit identity number">
            </div>
            <section class="voucher-guide voucher-lookup-guide" aria-labelledby="voucherFindGuideTitle">
                <div class="voucher-guide-language">
                    <h2 id="voucherFindGuideTitle">How to find your voucher</h2>
                    <ol>
                        <li>Enter your roll number.</li>
                        <li>Enter your date of birth, CNIC/B-Form, or the father/guardian CNIC submitted during admission.</li>
                        <li>Solve the security question and select <strong>View my vouchers</strong>.</li>
                    </ol>
                </div>
            </section>
            <div class="mb-4">
                <label for="voucherCaptcha" class="form-label">Security verification</label>
                <div class="voucher-captcha-row">
                    <img src="<?php echo htmlspecialchars($appBase, ENT_QUOTES, 'UTF-8'); ?>auth/captcha_gen.php" alt="Math security question" class="voucher-captcha-image">
                    <input id="voucherCaptcha" name="captcha" type="number" inputmode="numeric" class="form-control" required placeholder="Answer">
                </div>
            </div>
            <button class="btn btn-primary w-100" type="submit"><i class="fas fa-search me-2"></i>View my vouchers</button>
        </form>
        <?php else: ?>
            <?php $vouchers = $voucherLookup['vouchers'] ?? []; ?>
            <?php if ($vouchers === []): ?>
                <div class="voucher-empty-state">
                    <i class="fas fa-receipt" aria-hidden="true"></i>
                    <h2>No vouchers found</h2>
                    <p>This student does not have any fee vouchers yet.</p>
                </div>
            <?php else: ?>
                <?php $paymentStatus = $voucherLookup['payment_status'] ?? null; ?>
                <?php if ($paymentStatus === 'annual_paid'): ?>
                    <div class="voucher-payment-confirmation" role="status">
                        <i class="fas fa-check-circle" aria-hidden="true"></i>
                        <strong>Your fees for the current academic year are fully paid.</strong>
                    </div>
                <?php elseif ($paymentStatus === 'issued_paid'): ?>
                    <div class="voucher-payment-confirmation" role="status">
                        <i class="fas fa-check-circle" aria-hidden="true"></i>
                        <strong>All currently issued vouchers are paid.</strong>
                    </div>
                <?php else: ?>
                <section class="voucher-guide voucher-payment-guide" aria-labelledby="voucherPaymentGuideTitle">
                    <i class="fas fa-info-circle voucher-guide-icon" aria-hidden="true"></i>
                    <div class="voucher-guide-language">
                        <h2 id="voucherPaymentGuideTitle">How to pay your fee</h2>
                        <ol>
                            <li>Download and print the latest unpaid voucher.</li>
                            <li>Pay at any <strong>Bank Alfalah branch</strong> before the due date.</li>
                            <li>Submit the stamped voucher to the college office.</li>
                        </ol>
                    </div>
                </section>
                <?php endif; ?>
                <?php
                $currentVoucher = null;
                $previousVouchers = [];
                foreach ($vouchers as $voucher) {
                    $voucherStatus = strtolower((string)($voucher['status'] ?? 'unpaid'));
                    if ($currentVoucher === null && (float)($voucher['payable_with_carry'] ?? $voucher['balance_amount'] ?? 0) > 0.009) {
                        $currentVoucher = $voucher;
                    } else {
                        $previousVouchers[] = $voucher;
                    }
                }
                $voucherSections = [];
                if ($currentVoucher !== null) {
                    $voucherSections[] = ['title' => 'Current Voucher', 'class' => 'voucher-group-current', 'vouchers' => [$currentVoucher]];
                }
                if ($previousVouchers !== []) {
                    $voucherSections[] = ['title' => 'Previous Vouchers', 'class' => 'voucher-group-previous', 'vouchers' => $previousVouchers];
                }
                ?>
                <div class="voucher-history" aria-label="Fee voucher history">
                    <?php foreach ($voucherSections as $section): ?>
                        <?php
                        $sectionVouchers = $section['vouchers'];
                        $sectionStatus = strtolower((string)($sectionVouchers[0]['status'] ?? 'unpaid'));
                        $sectionHasPayable = (float)($sectionVouchers[0]['payable_with_carry'] ?? $sectionVouchers[0]['balance_amount'] ?? 0) > 0.009;
                        $sectionStatusLabel = $sectionHasPayable ? 'Balance due' : ($sectionStatus === 'paid' ? 'Paid — history only' : ucfirst(str_replace('_', ' ', $sectionStatus)));
                        $showItemStatus = count($sectionVouchers) > 1;
                        ?>
                        <section class="voucher-group <?php echo htmlspecialchars($section['class'], ENT_QUOTES, 'UTF-8'); ?>">
                            <header class="voucher-group-header">
                                <h2><?php echo htmlspecialchars($section['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
                                <?php if (!$showItemStatus): ?>
                                    <span class="voucher-status voucher-status-<?php echo htmlspecialchars($sectionStatus, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($sectionStatusLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                            </header>
                            <div class="voucher-group-list">
                            <?php foreach ($sectionVouchers as $voucher): ?>
                                <?php
                                $status = strtolower((string)($voucher['status'] ?? 'unpaid'));
                                $hasPayable = (float)($voucher['payable_with_carry'] ?? $voucher['balance_amount'] ?? 0) > 0.009;
                                $statusLabel = $hasPayable ? 'Balance due' : ($status === 'paid' ? 'Paid — history only' : ucfirst(str_replace('_', ' ', $status)));
                                $issueDate = !empty($voucher['issue_date']) ? date('d M Y', strtotime((string)$voucher['issue_date'])) : 'Not recorded';
                                $dueDate = !empty($voucher['due_date']) ? date('d M Y', strtotime((string)$voucher['due_date'])) : 'Not recorded';
                                $dueTimestamp = !empty($voucher['due_date']) ? strtotime((string)$voucher['due_date']) : false;
                                $isUrgent = $status !== 'paid' && $dueTimestamp !== false && $dueTimestamp <= strtotime('+7 days', strtotime(date('Y-m-d')));
                                ?>
                                <article class="voucher-history-item">
                                    <div class="voucher-history-heading">
                                        <div>
                                            <p class="voucher-reference"><?php echo htmlspecialchars((string)$voucher['reference'], ENT_QUOTES, 'UTF-8'); ?></p>
                                            <h3><?php echo htmlspecialchars((string)$voucher['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                        </div>
                                        <?php if ($showItemStatus): ?>
                                            <span class="voucher-status voucher-status-<?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <dl class="voucher-facts">
                                        <div><dt>Issued</dt><dd><?php echo htmlspecialchars($issueDate, ENT_QUOTES, 'UTF-8'); ?></dd></div>
                                        <div class="voucher-due-date<?php echo $isUrgent ? ' is-urgent' : ''; ?>"><dt>Due date</dt><dd><?php echo htmlspecialchars($dueDate, ENT_QUOTES, 'UTF-8'); ?></dd></div>
                                        <div><dt>Amount</dt><dd>Rs. <?php echo number_format((float)$voucher['total_amount'], 2); ?></dd></div>
                                        <div><dt>Paid</dt><dd>Rs. <?php echo number_format((float)$voucher['paid_amount'], 2); ?></dd></div>
                                        <div><dt>Payable now</dt><dd>Rs. <?php echo number_format((float)($voucher['payable_with_carry'] ?? $voucher['balance_amount'] ?? 0), 2); ?></dd></div>
                                    </dl>
                                    <?php if (!empty($voucher['can_open']) && is_string($voucher['token'])): ?>
                                        <?php $voucherUrl = $appBase . 'print-challan?token=' . rawurlencode($voucher['token']); ?>
                                        <div class="voucher-actions">
                                            <a class="btn btn-primary voucher-open-button" target="_blank" rel="noopener" href="<?php echo htmlspecialchars($voucherUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fas fa-file-invoice"></i>View Voucher
                                            </a>
                                            <a class="btn voucher-download-button" target="_blank" rel="noopener" href="<?php echo htmlspecialchars($voucherUrl . '&download=1', ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fas fa-download"></i>Download
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <span class="voucher-unavailable"><i class="fas fa-ban"></i>Voucher unavailable</span>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <a class="btn voucher-secondary-button" href="<?php echo htmlspecialchars($appBase . 'fee-voucher', ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-arrow-left"></i>Go Back</a>
        <?php endif; ?>

        <?php if ($voucherLookup === null): ?>
            <a class="voucher-login-link" href="<?php echo htmlspecialchars($appBase . 'login', ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-arrow-left me-2"></i>Back to portal sign in</a>
        <?php endif; ?>
        <p class="voucher-privacy-note"><i class="fas fa-shield-alt me-1"></i>Your identity details are used only to verify this lookup.</p>
    </section>
</main>
</body>
</html>
