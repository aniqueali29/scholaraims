<?php
/**
 * ScholarAIMS - Registration Portal Admit Card Document Presentation Layout Shell
 * Extracted View Partial (Step 68)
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
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?= $portalHome ?>css/style.css?v=<?= getAssetVersion() ?>">
    <?php include __DIR__ . '/../../includes/favicons.php'; ?>
</head>
<body class="admit-card-body">

<?php if ($isRejected): ?>
    <div class="rejected-container">
        <div class="rejected-card">
            <?php if (!empty($logoSrc)): ?>
                <div class="rejected-logo-wrap">
                    <img src="<?= $logoSrc ?>" alt="Institution Logo" class="rejected-logo">
                </div>
            <?php endif; ?>

            <div class="status-badge-rejected">
                <i class="fa-solid fa-circle-xmark"></i> Registration Rejected
            </div>

            <h1 class="rejected-title">Application Update</h1>
            <p class="rejected-subtitle">Dear <strong><?= htmlspecialchars($applicantName, ENT_QUOTES, 'UTF-8') ?></strong>, your online admission application for reference ID <span class="ref-pill"><?= htmlspecialchars($refId, ENT_QUOTES, 'UTF-8') ?></span> has not been approved for the current session.</p>

            <div class="rejected-info-box">
                <div class="info-row">
                    <span class="info-label"><i class="fa-solid fa-building-columns"></i> Institution:</span>
                    <span class="info-val"><?= htmlspecialchars($instName, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label"><i class="fa-solid fa-calendar-days"></i> Session:</span>
                    <span class="info-val"><?= htmlspecialchars($sessionTitle, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <?php if (!empty($instPhone)): ?>
                    <div class="info-row">
                        <span class="info-label"><i class="fa-solid fa-phone"></i> Support Contact:</span>
                        <span class="info-val"><?= htmlspecialchars($instPhone, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <p class="rejected-note">Admit card generation is disabled for rejected applications. If you believe this is a mistake, please contact the admissions administration office with your reference ID.</p>

            <div class="rejected-actions">
                <a href="<?= $portalHome ?>index.php" class="btn-portal-home">
                    <i class="fa-solid fa-house"></i> Return to Portal Home
                </a>
            </div>
        </div>
    </div>
<?php else: ?>
    <!-- Active Approved Admit Card View -->
    <div class="admit-card-wrapper">
        <div class="admit-card-container">
            <header class="admit-header">
                <?php if (!empty($logoSrc)): ?>
                    <img src="<?= $logoSrc ?>" alt="Logo" class="inst-logo">
                <?php endif; ?>
                <div class="inst-details">
                    <h2 class="inst-name"><?= htmlspecialchars($instName, ENT_QUOTES, 'UTF-8') ?></h2>
                    <p class="inst-sub"><?= htmlspecialchars($instAddress, ENT_QUOTES, 'UTF-8') ?> <?= !empty($instPhone) ? ' | Tel: ' . htmlspecialchars($instPhone, ENT_QUOTES, 'UTF-8') : '' ?></p>
                    <h3 class="doc-title">ADMIT CARD - <?= htmlspecialchars($sessionTitle, ENT_QUOTES, 'UTF-8') ?></h3>
                </div>
            </header>

            <div class="admit-body">
                <table class="admit-table">
                    <tr>
                        <th>Reference ID:</th>
                        <td><strong><?= htmlspecialchars($refId, ENT_QUOTES, 'UTF-8') ?></strong></td>
                    </tr>
                    <?php foreach ($fieldData as $label => $val): ?>
                        <tr>
                            <th><?= htmlspecialchars(ucwords(str_replace('_', ' ', $label)), ENT_QUOTES, 'UTF-8') ?>:</th>
                            <td><?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>

            <footer class="admit-footer">
                <button type="button" id="btnPrintAdmitCard" class="btn-print"><i class="fa-solid fa-print"></i> Print Admit Card</button>
            </footer>
        </div>
    </div>
<?php endif; ?>

<script nonce="<?= defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
document.getElementById('btnPrintAdmitCard')?.addEventListener('click', () => window.print());
</script>

</body>
</html>
