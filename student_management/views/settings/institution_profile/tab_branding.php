<?php
/**
 * ScholarAIMS - Institution Profile Tab: General & Branding Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- ════ TAB 1: GENERAL & BRANDING ════ -->
<div class="iph-tab-pane <?php echo ($active_tab === 'tab-branding') ? 'active' : ''; ?>" id="tab-branding">
    <section class="iph-assets" aria-label="Brand assets">
        <?php
        $brandAssets = [
            ['logo', 'Institution logo', 'Headers and reports', 'ipLogoInput', 'ipLogoPanelPreview', $displayLogo],
            ['logo_small', 'Compact logo', 'Sidebar and ID cards', 'ipLogoSmallInput', 'ipLogoSmallPanelPreview', $displaySmallLogo],
            ['favicon', 'Browser icon', 'Browser tabs · 32 × 32 px', 'ipFaviconInput', 'ipFaviconPreview', $displayFavicon],
        ];
        foreach ($brandAssets as [$type, $title, $hint, $inputId, $previewId, $image]):
            $hasImage = !empty($institution[$type . '_path']);
        ?>
            <article class="iph-asset iph-asset-<?= $type ?>">
                <div class="iph-canvas">
                    <?php if ($type === 'favicon'): ?>
                        <div class="iph-browser-tab">
                            <img src="<?= htmlspecialchars($image) ?>" id="<?= $previewId ?>" alt="<?= $title ?>">
                            <span><?= htmlspecialchars($institution['institution_name'] ?? 'Portal') ?></span>
                            <i class="ti ti-x" aria-hidden="true"></i>
                        </div>
                    <?php else: ?>
                        <img src="<?= htmlspecialchars($image) ?>" id="<?= $previewId ?>" alt="<?= $title ?>">
                    <?php endif; ?>
                </div>
                <div class="iph-asset-footer">
                    <div>
                        <h2><?= $title ?></h2>
                        <span><?= $hint ?></span>
                    </div>
                    <div class="iph-asset-tools">
                        <input type="file" name="<?= $type ?>" id="<?= $inputId ?>" class="visually-hidden" accept="image/*">
                        <label for="<?= $inputId ?>" class="iph-upload-btn">
                            <i class="ti ti-upload" aria-hidden="true"></i> <?= $hasImage ? 'Replace' : 'Upload' ?>
                            <span class="visually-hidden"><?= $title ?></span>
                        </label>
                        <?php if ($hasImage): ?>
                            <button type="button" class="iph-brand-remove js-brand-remove" data-brand-type="<?= $type ?>"
                                    data-brand-label="<?= strtolower($title) ?>" aria-label="Remove <?= strtolower($title) ?>" title="Restore default">
                                <i class="ti ti-trash" aria-hidden="true"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
    <div class="iph-identity">
        <!-- Institution details Panel -->
        <form class="iph-panel iph-section-form" method="post" action="institution_profile.php">
            <?= getCSRFTokenField() ?>
            <input type="hidden" name="profile_section" value="details">
            <div class="iph-panel-header">
                <div class="iph-panel-icon"><i class="ti ti-id"></i></div>
                <h5 class="iph-panel-title">Institution details</h5>
                <button type="submit" class="iph-save-btn" aria-label="Save institution details">
                    <i class="ti ti-device-floppy" aria-hidden="true"></i> Save
                </button>
            </div>
            <div class="iph-panel-body">
                <div class="iph-field">
                    <label class="iph-label" for="ip-Full">Full Institution Name</label>
                    <input id="ip-Full" type="text" name="institution_name" class="iph-input"
                        value="<?php echo htmlspecialchars($institution['institution_name'] ?? ''); ?>" required
                        placeholder="Enter your institution's full legal name">
                </div>

                <div class="iph-row-2">
                    <div class="iph-field">
                        <label class="iph-label" for="ip-Contact">Contact Email</label>
                        <input id="ip-Contact" type="email" class="iph-input iph-readonly"
                            value="<?php echo htmlspecialchars($institution['email'] ?? ''); ?>" readonly disabled>
                        <p class="iph-hint"><i class="fas fa-lock"></i> Linked to license — cannot be changed.</p>
                    </div>
                    <div class="iph-field">
                        <label class="iph-label" for="ip-Primary">Primary Phone</label>
                        <input id="ip-Primary" type="text" name="phone" class="iph-input"
                            value="<?php echo htmlspecialchars($institution['phone'] ?? ''); ?>"
                            placeholder="+1 234 567 890">
                    </div>
                </div>

                <div class="iph-field">
                    <label class="iph-label" for="ip-Official">Official Website</label>
                    <input id="ip-Official" type="url" name="website" class="iph-input"
                        value="<?php echo htmlspecialchars($institution['website'] ?? ''); ?>"
                        placeholder="https://yourschool.edu">
                </div>
            </div>
        </form>

        <form class="iph-panel iph-section-form" method="post" action="institution_profile.php">
            <?= getCSRFTokenField() ?>
            <input type="hidden" name="profile_section" value="address">
            <div class="iph-panel-header">
                <div class="iph-panel-icon iph-panel-icon-location"><i class="ti ti-map-pin"></i></div>
                <h5 class="iph-panel-title">Address</h5>
                <button type="submit" class="iph-save-btn" aria-label="Save address">
                    <i class="ti ti-device-floppy" aria-hidden="true"></i> Save
                </button>
            </div>
            <div class="iph-panel-body">
                <div class="iph-field">
                    <label class="iph-label" for="ip-Street">Street Address</label>
                    <textarea id="ip-Street" name="address" class="iph-textarea" placeholder="Enter full street address..."><?php echo htmlspecialchars($institution['address'] ?? ''); ?></textarea>
                </div>
                <div class="iph-field">
                    <label class="iph-label" for="ip-City">City</label>
                    <input id="ip-City" type="text" name="city" class="iph-input" value="<?php echo htmlspecialchars($institution['city'] ?? ''); ?>" placeholder="City">
                </div>
                <div class="iph-row-2">
                    <div class="iph-field">
                        <label class="iph-label" for="ip-State">State / Province</label>
                        <input id="ip-State" type="text" name="state" class="iph-input" value="<?php echo htmlspecialchars($institution['state'] ?? ''); ?>" placeholder="State">
                    </div>
                    <div class="iph-field">
                        <label class="iph-label" for="ip-Postal">Postal Code</label>
                        <input id="ip-Postal" type="text" name="postal_code" class="iph-input" value="<?php echo htmlspecialchars($institution['postal_code'] ?? ''); ?>" placeholder="00000">
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
