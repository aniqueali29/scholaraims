<?php
/**
 * ScholarAIMS - Institution Profile Hero Banner Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- ═══ HERO BANNER ═══ -->
<div class="iph-hero">
    <div class="iph-hero-inner">
        <div class="iph-hero-left">
            <div class="iph-logo-wrap">
                <img src="<?php echo htmlspecialchars($displayLogo); ?>" alt="Logo" class="iph-logo" id="ipLogoPreview">
            </div>
            <div class="iph-meta">
                <h1 class="iph-name"><?php echo htmlspecialchars($institution['institution_name'] ?? 'Institution Name'); ?></h1>
                <div class="iph-chips">
                    <span class="iph-chip"><i class="fas fa-certificate iph-icon-gold"></i> <?php echo htmlspecialchars($institution['institution_code'] ?? ''); ?></span>
                </div>
            </div>
        </div>

        <button type="submit" form="ipFormMain" name="update_institution" value="1" class="iph-save-btn" id="ipSaveBtn">
            <i class="fas fa-save"></i> Save Profile
        </button>
    </div>
</div>
