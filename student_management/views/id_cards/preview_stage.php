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
$back_terms_default = "1. This card is non-transferable.\n2. Loss must be reported immediately.";
$back_terms_val = !empty($config['back_terms']) ? $config['back_terms'] : $back_terms_default;
$back_footer_default = "THIS CARD IS THE PROPERTY OF THE INSTITUTION.";
$back_footer_val = !empty($config['back_footer_text']) ? $config['back_footer_text'] : $back_footer_default;
$expiry_months = (int) ($config['expiry_months'] ?? 24);
?>
<!-- Desktop Preview Slot (Visible on >= 1200px) -->
<div class="id-preview-column d-none d-xl-block" id="idPreviewDesktopSlot">
    <div class="id-preview-sticky">
        <div class="id-preview-card" id="idPreviewCardElement">
            <!-- Preview Header Bar -->
            <div class="id-preview-header">
                <div class="d-flex align-items-center gap-2">
                    <i class="ti ti-id-badge-2 text-primary fs-5"></i>
                    <span class="fw-bold text-dark small">Live Card Studio</span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill py-1 px-3 fw-semibold text-nowrap" data-id-card-action="flip-card" title="Rotate card to view Back/Front">
                        <i class="ti ti-refresh me-1"></i> Flip Card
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
                                        <div class="head-inst" id="pvInstName"><?= htmlspecialchars($institution['institution_name'] ?? '') ?></div>
                                        <div class="head-sub" id="pvTitle"><?= htmlspecialchars($config['card_title'] ?? 'STUDENT ID CARD') ?></div>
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
                                            <span class="info-lbl">Program Group</span>
                                            <span class="info-val">Comp. Science</span>
                                        </div>
                                        <div class="info-row" id="pvProgRow">
                                            <span class="info-lbl">Program</span>
                                            <span class="info-val">BSCS</span>
                                        </div>
                                        <div class="info-row">
                                            <span class="info-lbl" id="pvValidLabel"><?= htmlspecialchars($config['validity_label'] ?? 'Valid Thru') ?></span>
                                            <span class="info-val">2026 - 2030</span>
                                        </div>
                                    </div>

                                    <div class="col-right" id="pvQrCol">
                                        <div class="qr-wrap" id="pvQrBox"><i class="ti ti-qrcode"></i></div>
                                        <div class="sig-area">
                                            <div id="pvSigImgWrap" class="sig-img-wrap" data-signature-height="<?= (int) ($config['signature_height'] ?? 40) ?>">
                                                <?php if (!empty($config['signature_path'])): ?>
                                                    <img src="../<?= $config['signature_path'] ?>" id="pvSigImg" alt="Signature">
                                                <?php else: ?>
                                                    <div class="sig-text" id="pvSigText">Signature.</div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="sig-line"></div>
                                            <div class="sig-auth-label" id="pvSig"><?= htmlspecialchars($config['signature_label'] ?? 'Principal') ?></div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Footer -->
                                <div class="card-foot" id="pvFooterBox">
                                    <div class="foot-address" id="pvFooter"><?= htmlspecialchars($config['footer_text'] ?? '') ?></div>
                                </div>
                            </div>

                            <!-- BACK SIDE (Matching Exact Reference Layout) -->
                            <div id="pvCardBack" class="pv-side">
                               <div class="back-preview-inner">
                                    <div class="back-preview-title" id="backHdr">IMPORTANT INSTRUCTIONS</div>
                                    <div class="back-preview-terms" id="pvTerms"><?= nl2br(htmlspecialchars($back_terms_val)) ?></div>

                                    <div class="back-preview-meta">
                                        <div class="back-preview-session" id="pvBackSession">Academic Session: 2025–2026</div>
                                        <div class="back-preview-date">Issued: <?= date('M d, Y') ?> | Expires: <?= date('M d, Y', strtotime("+{$expiry_months} months")) ?></div>
                                        <div class="back-preview-address"><?= htmlspecialchars(!empty($institution['address']) ? $institution['address'] : '123 Education Square, North Campus, Karachi, Pakistan.') ?></div>
                                    </div>

                                    <div class="back-fees-row" id="pvBackFeesRow">
                                        <span class="back-fees-label">Fee Status:</span>
                                        <span class="back-fees-status">FULL PAID</span>
                                        <span class="back-fees-amount">(Rs. 45,000)</span>
                                    </div>

                                    <div class="back-contact-row">
                                        <div class="back-contact" id="pvBackPhone">
                                            <div class="back-contact-label">CONTACT PHONE</div>
                                            <div class="back-contact-phone"><?= htmlspecialchars(!empty($institution['phone']) ? $institution['phone'] : '+92-300-1234567') ?></div>
                                        </div>
                                    </div>

                                    <div class="back-foot" id="backFoot">
                                        <span class="back-footer-text" id="pvBackFooterText"><?= htmlspecialchars($back_footer_val) ?></span>
                                    </div>

                                    <!-- Minimal Watermark on Back -->
                                    <img src="../<?= $institution['logo_path'] ?? '' ?>" class="back-watermark" alt="Watermark">
                               </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>

            <!-- Preview Footer Info -->
            <div class="id-preview-footer">
                <span class="text-muted small d-flex align-items-center gap-1.5 opacity-75" data-id-card-action="flip-card" style="cursor:pointer;">
                    <i class="ti ti-hand-click text-primary"></i> Click card to flip between Front &amp; Back
                </span>
                <span class="badge bg-light text-muted border rounded-pill px-2.5 py-1 small">
                    Scale: 100% Native
                </span>
            </div>
        </div>
    </div>
</div>

<!-- Modal for Small Screens (< 1200px) -->
<div class="modal fade" id="idCardPreviewModal" tabindex="-1" aria-labelledby="idCardPreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom py-3 px-3 px-sm-4 bg-light d-flex align-items-center justify-content-between">
                <h5 class="modal-title fw-bold fs-6 mb-0 text-nowrap d-flex align-items-center gap-2" id="idCardPreviewModalLabel">
                    <i class="ti ti-id-badge-2 text-primary fs-5"></i>
                    <span>Live ID Card Preview</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0" id="idModalPreviewBody">
                <!-- Dynamically hosted preview container on mobile -->
            </div>
            <div class="modal-footer py-2.5 px-3 px-sm-4 bg-light border-top d-flex justify-content-between align-items-center">
                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold d-inline-flex align-items-center gap-1.5 text-nowrap" data-id-card-action="flip-card">
                    <i class="ti ti-refresh"></i> Flip Card
                </button>
                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3 py-1.5 fw-semibold text-nowrap" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
