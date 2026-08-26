<?php
/**
 * ScholarAIMS - Registration Portal Admit Card Document Presentation Layout Shell
 * Synchronized with Examination Admit Card Designer Architecture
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
    <link rel="stylesheet" href="<?= $appBase ?>student_management/assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="<?= $appBase ?>student_management/assets/vendors/tabler-icons/tabler-icons.min.css">
    <link rel="stylesheet" href="<?= $appBase ?>student_management/assets/css/app_shell.css">
    <link rel="stylesheet" href="<?= $appBase ?>student_management/assets/css/admit_card_builder.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="<?= $portalHome ?>css/style.css?v=<?= getAssetVersion() ?>">
    <?php include __DIR__ . '/../../includes/favicons.php'; ?>
    <style>
        body.admit-card-body {
            background-color: #f1f5f9;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-start;
            padding: 30px 15px;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .admit-portal-wrapper {
            width: 100%;
            max-width: 620px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 20px;
        }

        .admit-portal-actions {
            width: 100%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .btn-portal-action {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 24px;
            border-radius: 50px;
            font-weight: 700;
            font-size: 0.88rem;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none !important;
            white-space: nowrap;
        }

        .btn-portal-print {
            background: var(--admit-primary, #2563eb);
            color: #ffffff !important;
            border: none;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25);
        }

        .btn-portal-print:hover {
            background: var(--admit-primary-hover, #1d4ed8);
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(37, 99, 235, 0.35);
        }

        .btn-portal-back {
            background: #ffffff;
            color: #475569 !important;
            border: 1.5px solid #cbd5e1;
            box-shadow: 0 2px 6px rgba(0,0,0,0.04);
        }

        .btn-portal-back:hover {
            background: #f8fafc;
            color: #1e293b !important;
            border-color: #94a3b8;
        }

        @media (max-width: 768px) {
            body.admit-card-body {
                padding: 15px 8px;
            }
            .admit-portal-actions {
                flex-direction: column;
                align-items: stretch;
            }
            .btn-portal-action {
                justify-content: center;
                width: 100%;
            }
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 15mm;
            }
            body.admit-card-body {
                background: transparent !important;
                padding: 0 !important;
            }
            .admit-portal-actions, .navbar, header, footer {
                display: none !important;
            }
            .admit-portal-wrapper {
                max-width: 100% !important;
                width: 100% !important;
            }
            .live-admit-card {
                box-shadow: none !important;
                border: 1px solid #cbd5e1 !important;
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 auto !important;
                page-break-inside: avoid;
            }
        }
    </style>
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
    <!-- Active Approved Admit Card Document (Synchronized with Admit Card Designer) -->
    <div class="admit-portal-wrapper">

        <!-- Action Toolbar -->
        <div class="admit-portal-actions">
            <a href="<?= $portalHome ?>index.php" class="btn-portal-action btn-portal-back">
                <i class="fa-solid fa-arrow-left"></i> <span>Back to Portal</span>
            </a>
            <button type="button" id="btnPrintAdmitCard" class="btn-portal-action btn-portal-print">
                <i class="fa-solid fa-print"></i> <span>Print Admit Card</span>
            </button>
        </div>

        <!-- Modern Designed Live Admit Card Document -->
        <div class="live-admit-card" id="liveAdmitCard">

            <!-- Watermark Overlay -->
            <?php if ($config['show_watermark'] ?? 1): ?>
                <div class="live-watermark-overlay">
                    <?= htmlspecialchars($config['watermark_text'] ?? 'PROVISIONAL') ?>
                </div>
            <?php endif; ?>

            <!-- Accent Bar -->
            <div class="live-accent-bar" style="background: linear-gradient(90deg, <?= htmlspecialchars($config['header_bg_color'] ?? '#1e3a8a') ?> 0%, <?= htmlspecialchars($config['primary_color'] ?? '#2563eb') ?> 100%);"></div>

            <!-- Header -->
            <div class="live-card-header" style="background: <?= htmlspecialchars($config['header_bg_color'] ?? '#1e3a8a') ?>; color: <?= htmlspecialchars($config['header_text_color'] ?? '#ffffff') ?>;">
                <div class="live-header-brand">
                    <?php if (!empty($logoSrc) && ($config['show_logo'] ?? 1)): ?>
                        <img src="<?= $logoSrc ?>" alt="Logo" class="live-inst-logo">
                    <?php elseif (!empty($data['logo_path']) && ($config['show_logo'] ?? 1)): ?>
                        <img src="<?= htmlspecialchars($appBase . ltrim($data['logo_path'], '/')) ?>" alt="Logo" class="live-inst-logo">
                    <?php else: ?>
                        <div class="live-inst-logo d-flex align-items-center justify-content-center text-primary" style="<?= ($config['show_logo'] ?? 1) ? '' : 'display:none;' ?>">
                            <i class="ti ti-school fs-4"></i>
                        </div>
                    <?php endif; ?>
                    <div>
                        <div class="live-inst-name"><?= htmlspecialchars($instName) ?></div>
                        <div class="live-inst-sub"><?= htmlspecialchars($instAddress) ?> • <?= htmlspecialchars($instPhone) ?></div>
                    </div>
                </div>
                <div class="live-header-badge-box">
                    <div class="live-title-main"><?= htmlspecialchars($config['card_title'] ?? 'ADMIT CARD') ?></div>
                    <div class="live-provisional-pill"><?= htmlspecialchars($config['provisional_text'] ?? 'PROVISIONAL') ?></div>
                </div>
            </div>

            <!-- Card Body -->
            <div class="live-card-body">
                <div class="live-student-grid">

                    <!-- Photo & QR Column -->
                    <div class="live-photo-col">
                        <?php if ($config['show_photo'] ?? 1): ?>
                            <div class="live-photo-box">
                                <?php if (!empty($applicantPhoto)): ?>
                                    <img src="<?= $applicantPhoto ?>" alt="Photo" style="width:100%; height:100%; object-fit:cover; border-radius:6px;">
                                <?php else: ?>
                                    <i class="ti ti-user fs-2 mb-1 text-secondary"></i>
                                    <span>Candidate Photo</span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($config['show_qr'] ?? 1): ?>
                            <div class="live-qr-box">
                                <?php if (!empty($qrCodeBase64)): ?>
                                    <img src="<?= $qrCodeBase64 ?>" alt="Verification QR Code" style="width: 100%; height: auto; max-width: 64px; aspect-ratio: 1/1; object-fit: contain; margin-bottom: 2px;">
                                <?php else: ?>
                                    <i class="ti ti-qrcode fs-2 mb-1" style="color: <?= htmlspecialchars($config['primary_color'] ?? '#2563eb') ?>;"></i>
                                <?php endif; ?>
                                <span style="font-size:0.6rem; font-weight:700; color:#64748b;">Scan to Verify</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Data Grid Column -->
                    <div>
                        <table class="live-data-table">
                            <tbody>
                                <tr>
                                    <td class="live-td-label"><?= htmlspecialchars($config['label_name'] ?? 'Student Name') ?></td>
                                    <td class="live-td-val"><?= htmlspecialchars($applicantName) ?></td>
                                </tr>
                                <?php if (!empty($applicantFather)): ?>
                                <tr>
                                    <td class="live-td-label"><?= htmlspecialchars($config['label_father'] ?? 'Father Name') ?></td>
                                    <td class="live-td-val"><?= htmlspecialchars($applicantFather) ?></td>
                                </tr>
                                <?php endif; ?>
                                <?php if (!empty($applicantCourse)): ?>
                                <tr>
                                    <td class="live-td-label"><?= htmlspecialchars($config['label_course'] ?? 'Course / Program') ?></td>
                                    <td class="live-td-val"><span class="badge bg-light text-dark border fw-bold"><?= htmlspecialchars($applicantCourse) ?></span></td>
                                </tr>
                                <?php endif; ?>
                                <?php if (!empty($applicantPhone)): ?>
                                <tr>
                                    <td class="live-td-label"><?= htmlspecialchars($config['label_phone'] ?? 'Contact Number') ?></td>
                                    <td class="live-td-val"><?= htmlspecialchars($applicantPhone) ?></td>
                                </tr>
                                <?php endif; ?>
                                <tr>
                                    <td class="live-td-label"><?= htmlspecialchars($config['label_ref'] ?? 'Reference ID') ?></td>
                                    <td class="live-td-val"><code class="fw-bold" style="color: <?= htmlspecialchars($config['primary_color'] ?? '#2563eb') ?>;"><?= htmlspecialchars($refId) ?></code></td>
                                </tr>
                                <tr>
                                    <td class="live-td-label"><?= htmlspecialchars($config['label_date'] ?? 'Date of Issue') ?></td>
                                    <td class="live-td-val"><?= date('d M, Y', strtotime($data['created_at'] ?? 'now')) ?></td>
                                </tr>
                                <tr>
                                    <td class="live-td-label"><?= htmlspecialchars($config['label_status'] ?? 'Status') ?></td>
                                    <td class="live-td-val"><span class="badge bg-success-subtle text-success fw-bold px-2 py-0.5"><?= htmlspecialchars(ucfirst($data['status'] ?? 'Approved')) ?></span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                </div>

                <!-- Instructions Box -->
                <?php if (!empty($config['instructions'])): ?>
                <div class="live-inst-box">
                    <div class="live-inst-heading" style="color: <?= htmlspecialchars($config['primary_color'] ?? '#2563eb') ?>;">
                        <i class="ti ti-info-circle"></i> Instructions for Candidate
                    </div>
                    <ul class="live-inst-list">
                        <?= $config['instructions'] ?>
                    </ul>
                </div>
                <?php endif; ?>

                <!-- Footer Signature -->
                <div class="live-card-footer">
                    <div class="text-muted" style="font-size:0.7rem;">
                        <div>ScholarAIMS Automated Admission System</div>
                        <div>Issued on: <?= date('d M, Y - h:i A', strtotime($data['created_at'] ?? 'now')) ?></div>
                    </div>
                    <div class="live-sig-box">
                        <div class="live-sig-line"></div>
                        <div class="live-sig-label"><?= htmlspecialchars($config['signature_label'] ?? 'Issuing Authority') ?></div>
                    </div>
                </div>

            </div>

        </div>

    </div>
<?php endif; ?>

<script nonce="<?= defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
document.getElementById('btnPrintAdmitCard')?.addEventListener('click', () => window.print());
</script>

</body>
</html>
