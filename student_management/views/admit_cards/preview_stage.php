<?php
/**
 * Admit Card Designer - Right Column Live Canvas Preview Partial
 * 
 * Variables expected:
 * - $config: array
 * - $instLogo: string
 * - $instName: string
 * - $instAddress: string
 * - $instPhone: string
 */
?>
<div class="admit-preview-sticky">
    <div class="admit-preview-card">
        
        <!-- Preview Toolbar -->
        <div class="preview-toolbar">
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary-subtle text-primary fw-bold rounded-pill px-3 py-1.5" style="font-size:0.75rem;">
                    <i class="ti ti-eye me-1"></i> Live Admit Card Preview
                </span>
            </div>

            <div class="d-flex align-items-center gap-2">
                <div class="btn-group">
                    <button type="button" class="btn btn-sm btn-light border" id="zoomOutBtn" title="Zoom Out"><i class="ti ti-zoom-out"></i></button>
                    <button type="button" class="btn btn-sm btn-light border fw-bold" id="zoomResetBtn" style="font-size:0.75rem;">100%</button>
                    <button type="button" class="btn btn-sm btn-light border" id="zoomInBtn" title="Zoom In"><i class="ti ti-zoom-in"></i></button>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary fw-bold" id="btnPrintTestCard">
                    <i class="ti ti-printer me-1"></i> Print PDF
                </button>
            </div>
        </div>

        <!-- Viewport -->
        <div class="preview-viewport">
            
            <!-- LIVE ADMIT CARD -->
            <div class="live-admit-card" id="liveAdmitCard">
                
                <!-- Watermark Overlay -->
                <div class="live-watermark-overlay" id="previewWatermark">
                    <?= htmlspecialchars($config['watermark_text'] ?? 'PROVISIONAL') ?>
                </div>

                <!-- Accent Bar -->
                <div class="live-accent-bar" id="previewAccentBar" style="background: linear-gradient(90deg, <?= $config['header_bg_color'] ?> 0%, <?= $config['primary_color'] ?> 100%);"></div>

                <!-- Header -->
                <div class="live-card-header" id="previewHeader" style="background: <?= $config['header_bg_color'] ?>; color: <?= $config['header_text_color'] ?>;">
                    <div class="live-header-brand">
                        <?php if (!empty($instLogo)): ?>
                            <img src="<?= htmlspecialchars($instLogo) ?>" alt="Logo" class="live-inst-logo" id="previewLogoImg" style="<?= $config['show_logo'] ? '' : 'display:none;' ?>">
                        <?php else: ?>
                            <div class="live-inst-logo d-flex align-items-center justify-content-center text-primary" id="previewLogoImg" style="<?= $config['show_logo'] ? '' : 'display:none;' ?>">
                                <i class="ti ti-school fs-4"></i>
                            </div>
                        <?php endif; ?>
                        <div>
                            <div class="live-inst-name"><?= htmlspecialchars($instName) ?></div>
                            <div class="live-inst-sub"><?= htmlspecialchars($instAddress) ?> • <?= htmlspecialchars($instPhone) ?></div>
                        </div>
                    </div>
                    <div class="live-header-badge-box">
                        <div class="live-title-main" id="previewCardTitle"><?= htmlspecialchars($config['card_title']) ?></div>
                        <div class="live-provisional-pill" id="previewProvText"><?= htmlspecialchars($config['provisional_text']) ?></div>
                    </div>
                </div>

                <!-- Card Body -->
                <div class="live-card-body">
                    <div class="live-student-grid">
                        
                        <!-- Photo & QR Column -->
                        <div class="live-photo-col">
                            <div class="live-photo-box" id="previewPhotoBox" style="<?= $config['show_photo'] ? '' : 'display:none;' ?>">
                                <i class="ti ti-user fs-2 mb-1"></i>
                                <span>Candidate Photo</span>
                            </div>
                            <div class="live-qr-box" id="previewQrBox" style="<?= $config['show_qr'] ? '' : 'display:none;' ?>">
                                <i class="ti ti-qrcode fs-2 mb-1 text-primary"></i>
                                <span style="font-size:0.6rem;">Scan to Verify</span>
                            </div>
                        </div>

                        <!-- Data Grid Column -->
                        <div>
                            <table class="live-data-table">
                                <tbody>
                                    <tr>
                                        <td class="live-td-label" id="previewLblName"><?= htmlspecialchars($config['label_name']) ?></td>
                                        <td class="live-td-val">Muhammad Ali (Sample Applicant)</td>
                                    </tr>
                                    <tr>
                                        <td class="live-td-label" id="previewLblFather"><?= htmlspecialchars($config['label_father']) ?></td>
                                        <td class="live-td-val">Tariq Mahmood</td>
                                    </tr>
                                    <tr>
                                        <td class="live-td-label" id="previewLblCourse"><?= htmlspecialchars($config['label_course']) ?></td>
                                        <td class="live-td-val"><span class="badge bg-light text-dark border fw-bold">Computer Science</span></td>
                                    </tr>
                                    <tr>
                                        <td class="live-td-label" id="previewLblPhone"><?= htmlspecialchars($config['label_phone']) ?></td>
                                        <td class="live-td-val">+92 300 9876543</td>
                                    </tr>
                                    <tr>
                                        <td class="live-td-label" id="previewLblRef"><?= htmlspecialchars($config['label_ref']) ?></td>
                                        <td class="live-td-val"><code class="text-primary fw-bold">SA-2026-9901</code></td>
                                    </tr>
                                    <tr>
                                        <td class="live-td-label" id="previewLblDate"><?= htmlspecialchars($config['label_date']) ?></td>
                                        <td class="live-td-val"><?= date('d M, Y') ?></td>
                                    </tr>
                                    <tr>
                                        <td class="live-td-label" id="previewLblStatus"><?= htmlspecialchars($config['label_status']) ?></td>
                                        <td class="live-td-val"><span class="badge bg-success-subtle text-success fw-bold px-2 py-0.5">Approved / Issued</span></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                    </div>

                    <!-- Instructions Box -->
                    <div class="live-inst-box" id="previewInstBox">
                        <div class="live-inst-heading">
                            <i class="ti ti-info-circle text-primary"></i> Instructions for Candidate
                        </div>
                        <ul class="live-inst-list" id="previewInstList">
                            <?= $config['instructions'] ?>
                        </ul>
                    </div>

                    <!-- Footer Signature -->
                    <div class="live-card-footer">
                        <div class="text-muted" style="font-size:0.7rem;">
                            <div>ScholarAIMS Automated Admission System</div>
                            <div>Issued on: <?= date('d M, Y - h:i A') ?></div>
                        </div>
                        <div class="live-sig-box">
                            <div class="live-sig-line"></div>
                            <div class="live-sig-label" id="previewSigLabel"><?= htmlspecialchars($config['signature_label']) ?></div>
                        </div>
                    </div>

                </div>

            </div>

        </div>

    </div>
</div>
