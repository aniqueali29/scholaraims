<?php
/**
 * ScholarAIMS - Institution Profile Tab: General & Branding Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- ════ TAB 1: GENERAL & BRANDING ════ -->
<div class="iph-tab-pane <?php echo ($active_tab === 'tab-branding') ? 'active' : ''; ?>" id="tab-branding">
    <div class="iph-grid-2col">
        
        <div class="iph-stack">
            <!-- Visual Branding Panel -->
            <div class="iph-panel">
                <div class="iph-panel-header">
                    <div class="iph-panel-icon iph-panel-icon-brand"><i class="fas fa-magic"></i></div>
                    <h5 class="iph-panel-title">Visual Branding</h5>
                </div>
                <div class="iph-panel-body">
                    <div class="iph-brand-grid">
                        
                        <!-- Logo Card -->
                        <div class="iph-brand-card">
                            <div class="iph-brand-card-head">
                                <h6 class="iph-brand-title"><i class="fas fa-building"></i> Institution Logo</h6>
                                <?php if (!empty($institution['logo_path'])): ?>
                                    <button type="button" class="iph-brand-remove js-brand-remove" data-brand-type="logo" data-brand-label="institution logo" aria-label="Remove institution logo" title="Use ScholarAIMS default logo">
                                        <i class="fas fa-times" aria-hidden="true"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                            <div class="iph-brand-flex">
                                <div class="iph-brand-preview">
                                    <img src="<?php echo htmlspecialchars($displayLogo); ?>" id="ipLogoPanelPreview" alt="Logo">
                                </div>
                                <div class="iph-brand-details">
                                    <label for="ipLogoInput" class="iph-upload-btn">
                                        <i class="fas fa-cloud-upload-alt"></i> Choose Logo
                                    </label>
                                    <input type="file" name="logo" id="ipLogoInput" class="iph-hidden-input" accept="image/*">
                                    <p class="iph-brand-hint">Used in headers and reports. PNG/JPG recommended.</p>
                                </div>
                            </div>
                        </div>

                        <!-- Small Logo Card -->
                        <div class="iph-brand-card">
                            <div class="iph-brand-card-head">
                                <h6 class="iph-brand-title"><i class="fas fa-image"></i> Small / Compact Logo</h6>
                                <?php if (!empty($institution['logo_small_path'])): ?>
                                    <button type="button" class="iph-brand-remove js-brand-remove" data-brand-type="logo_small" data-brand-label="small logo" aria-label="Remove small logo" title="Use ScholarAIMS default logo">
                                        <i class="fas fa-times" aria-hidden="true"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                            <div class="iph-brand-flex">
                                <div class="iph-brand-preview">
                                    <img src="<?php echo htmlspecialchars($displaySmallLogo); ?>" id="ipLogoSmallPanelPreview" alt="Small Logo">
                                </div>
                                <div class="iph-brand-details">
                                    <label for="ipLogoSmallInput" class="iph-upload-btn">
                                        <i class="fas fa-cloud-upload-alt"></i> Choose Small Logo
                                    </label>
                                    <input type="file" name="logo_small" id="ipLogoSmallInput" class="iph-hidden-input" accept="image/*">
                                    <p class="iph-brand-hint">Used for sidebar icons or ID cards. Square recommended.</p>
                                </div>
                            </div>
                        </div>

                        <!-- Favicon Card -->
                        <div class="iph-brand-card">
                            <div class="iph-brand-card-head">
                                <h6 class="iph-brand-title"><i class="fas fa-window-maximize"></i> Browser Favicon</h6>
                                <?php if (!empty($institution['favicon_path'])): ?>
                                    <button type="button" class="iph-brand-remove js-brand-remove" data-brand-type="favicon" data-brand-label="browser favicon" aria-label="Remove browser favicon" title="Use ScholarAIMS default favicon">
                                        <i class="fas fa-times" aria-hidden="true"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                            <div class="iph-brand-flex">
                                <div class="iph-brand-preview" id="ipFaviconBox">
                                    <img src="<?php echo htmlspecialchars($displayFavicon); ?>" id="ipFaviconPreview" alt="Favicon">
                                </div>
                                <div class="iph-brand-details">
                                    <label for="ipFaviconInput" class="iph-upload-btn">
                                        <i class="fas fa-image"></i> <?php echo empty($institution['favicon_path']) ? 'Upload Favicon' : 'Change Icon'; ?>
                                    </label>
                                    <input type="file" name="favicon" id="ipFaviconInput" class="iph-hidden-input" accept="image/*">
                                    <p class="iph-brand-hint">Tab icon. Ideal size: 32x32px.</p>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>

            <!-- Basic Identification Panel -->
            <div class="iph-panel">
                <div class="iph-panel-header">
                    <div class="iph-panel-icon"><i class="fas fa-id-card-alt"></i></div>
                    <h5 class="iph-panel-title">Basic Identification</h5>
                </div>
                <div class="iph-panel-body">
                    <div class="iph-field">
                        <label class="iph-label">Full Institution Name</label>
                        <input type="text" name="institution_name" class="iph-input"
                            value="<?php echo htmlspecialchars($institution['institution_name'] ?? ''); ?>" required
                            placeholder="Enter your institution's full legal name">
                    </div>

                    <div class="iph-row-2">
                        <div class="iph-field">
                            <label class="iph-label">Contact Email</label>
                            <input type="email" class="iph-input iph-readonly"
                                value="<?php echo htmlspecialchars($institution['email'] ?? ''); ?>" readonly disabled>
                            <p class="iph-hint"><i class="fas fa-lock"></i> Linked to license — cannot be changed.</p>
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Primary Phone</label>
                            <input type="text" name="phone" class="iph-input"
                                value="<?php echo htmlspecialchars($institution['phone'] ?? ''); ?>"
                                placeholder="+1 234 567 890">
                        </div>
                    </div>

                    <div class="iph-field">
                        <label class="iph-label">Official Website</label>
                        <input type="url" name="website" class="iph-input"
                            value="<?php echo htmlspecialchars($institution['website'] ?? ''); ?>"
                            placeholder="https://yourschool.edu">
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column: Location -->
        <div>
            <div class="iph-panel">
                <div class="iph-panel-header">
                    <div class="iph-panel-icon iph-panel-icon-location"><i class="fas fa-map-marker-alt"></i></div>
                    <h5 class="iph-panel-title">Location Details</h5>
                </div>
                <div class="iph-panel-body">
                    <div class="iph-field">
                        <label class="iph-label">Street Address</label>
                        <textarea name="address" class="iph-textarea" placeholder="Enter full street address..."><?php echo htmlspecialchars($institution['address'] ?? ''); ?></textarea>
                    </div>
                    <div class="iph-field">
                        <label class="iph-label">City</label>
                        <input type="text" name="city" class="iph-input" value="<?php echo htmlspecialchars($institution['city'] ?? ''); ?>" placeholder="City">
                    </div>
                    <div class="iph-field">
                        <label class="iph-label">State / Province</label>
                        <input type="text" name="state" class="iph-input" value="<?php echo htmlspecialchars($institution['state'] ?? ''); ?>" placeholder="State">
                    </div>
                    <div class="iph-field">
                        <label class="iph-label">Postal Code</label>
                        <input type="text" name="postal_code" class="iph-input" value="<?php echo htmlspecialchars($institution['postal_code'] ?? ''); ?>" placeholder="00000">
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>
