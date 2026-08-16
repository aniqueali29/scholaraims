<?php
/**
 * Student ID Card Designer - Live Card Studio Preview Stage Partial
 * 
 * Variables expected:
 * - $institution: array of institution info
 * - $config: array of id card configuration
 * - $current_logo: string URL/path
 * - $main_logo: string URL/path
 * - $small_logo: string URL/path
 */
?>
<div class="id-preview-sticky">
    <div class="id-preview-card">
        <!-- Preview Header Bar -->
        <div class="id-preview-header">
            <div class="d-flex align-items-center gap-2">
                <i class="ti ti-id-badge-2 text-primary fs-5"></i>
                <span class="fw-bold text-dark small">Live Card Studio</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill py-1 px-3 fw-semibold" data-id-card-action="flip-card" title="Rotate card to view Back/Front">
                    <i class="ti ti-refresh"></i> Flip Card
                </button>
                <button type="button" class="btn btn-sm btn-light border rounded-pill py-1 px-3 fw-semibold text-dark shadow-xs" id="studioPrintSampleBtn" title="Test Print Sample Card">
                    <i class="ti ti-printer text-primary"></i> Sample Print
                </button>
            </div>
        </div>

        <!-- Preview Canvas Stage -->
        <div class="id-preview-canvas">
            <div class="pv-wrapper">
                <div class="pv-scale-box">
                    <div id="pvCardContainer" data-id-card-action="flip-card">
                        
                        <!-- FRONT SIDE -->
                        <div id="pvCardFront" class="pv-side">
                            <!-- Header -->
                            <div class="card-head" id="pvHeader">
                                <div class="head-logo" id="pvLogoBox">
                                    <img src="<?= $current_logo ?>" id="pvLogoImg" alt="Logo" data-main="<?= $main_logo ?>" data-small="<?= $small_logo ?>">
                                </div>
                                <div class="head-text">
                                    <div class="head-inst" id="pvInstName"><?= htmlspecialchars($institution['institution_name']) ?></div>
                                    <div class="head-sub" id="pvTitle"><?= htmlspecialchars($config['card_title']) ?></div>
                                </div>
                            </div>
                            
                            <!-- Body -->
                            <div class="card-body">
                                <div class="watermark" id="pvWatermark">
                                    <img src="<?= $current_logo ?>" id="pvWatermarkImg" alt="Watermark">
                                </div>

                                <div class="col-photo" id="pvPhotoCol">
                                    <div class="photo-frame photo-frame-default" id="pvPhotoFrame">
                                        <img src="assets/img/student_default.png" alt="Demo Student">
                                    </div>
                                    <span class="active-chip" id="pvActiveChip">Active</span>
                                </div>

                                <div class="col-info">
                                    <div class="info-name">Muhammad Ali</div>
                                    
                                    <div class="info-row" id="pvRollRow">
                                        <span class="info-lbl">Enrollment No</span>
                                        <span class="info-val">2026-CS-101</span>
                                    </div>
                                    <div class="info-row" id="pvDeptRow">
                                        <span class="info-lbl">Department</span>
                                        <span class="info-val">Comp. Science</span>
                                    </div>
                                    <div class="info-row" id="pvProgRow">
                                        <span class="info-lbl">Program</span>
                                        <span class="info-val">BSCS</span>
                                    </div>
                                    <div class="info-row">
                                        <span class="info-lbl" id="pvValidLabel"><?= htmlspecialchars($config['validity_label']) ?></span>
                                        <span class="info-val">2026 - 2030</span>
                                    </div>
                                </div>

                                <div class="col-right" id="pvQrCol">
                                    <div class="qr-wrap" id="pvQrBox"><i class="ti ti-qrcode"></i></div>
                                    <div class="sig-area">
                                        <div id="pvSigImgWrap" class="sig-img-wrap" data-signature-height="<?= (int) $config['signature_height'] ?>">
                                            <?php if (!empty($config['signature_path'])): ?>
                                                <img src="../<?= $config['signature_path'] ?>" id="pvSigImg" alt="Signature">
                                            <?php else: ?>
                                                <div class="sig-text" id="pvSigText">Signature.</div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="sig-line"></div>
                                        <div class="sig-auth-label" id="pvSig"><?= htmlspecialchars($config['signature_label']) ?></div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Footer -->
                            <div class="card-foot" id="pvFooterBox">
                                <div class="foot-address" id="pvFooter"><?= htmlspecialchars($config['footer_text']) ?></div>
                            </div>
                        </div>

                        <!-- BACK SIDE -->
                        <div id="pvCardBack" class="pv-side">
                           <div class="back-preview-inner">
                                <h4 class="back-preview-title" id="backHdr">IMPORTANT INSTRUCTIONS</h4>
                                <div class="back-preview-terms" id="pvBackTerms">
                                    <?= htmlspecialchars($config['back_terms']) ?>
                                </div>
                                <div class="back-preview-meta">
                                    <div id="pvBackSessRow" class="back-preview-session">Academic Session: 2025-2026</div>
                                    <div id="pvBackDateRow" class="back-preview-date">Issued: <?= date('M d, Y') ?> | Expires: Jun 30, 2028</div>
                                    <div id="pvBackAddrRow" class="back-preview-address">Address: 123 Education Square, North Campus, Karachi, Pakistan.</div>
                                </div>
                                
                                <div id="pvBackFeesRow" class="back-fees-row">
                                    <div class="back-fees-label">Fee Status:</div>
                                    <div class="back-fees-status">Full Paid</div>
                                    <div class="back-fees-amount">(Rs. 45,000)</div>
                                </div>
                                
                                 <div class="back-contact-row">
                                     <div class="back-contact" id="pvBackPhone">
                                        <div class="back-contact-label">Contact Phone</div>
                                        <div class="back-contact-phone">+92-300-1234567</div>
                                     </div>
                                </div>
                                
                                <div class="back-foot" id="backFoot">
                                    <span class="back-footer-text" id="pvBackFooterText"><?= htmlspecialchars($config['back_footer_text'] ?? 'Scannable Security Card') ?></span>
                                </div>

                                <!-- Minimal Watermark on Back -->
                                <img src="../<?= $institution['logo_path'] ?>" class="back-watermark" alt="Watermark">
                           </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <!-- Preview Footer Info -->
        <div class="id-preview-footer">
            <span class="text-muted small d-flex align-items-center gap-1.5 opacity-75">
                <i class="ti ti-hand-click text-primary"></i> Click card to flip between Front &amp; Back
            </span>
            <span class="badge bg-light text-muted border rounded-pill px-2.5 py-1 small">
                Scale: 100% Native
            </span>
        </div>
    </div>
</div>
