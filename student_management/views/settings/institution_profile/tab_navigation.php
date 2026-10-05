<?php
/**
 * ScholarAIMS - Institution Profile Tab Navigation Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- ═══ TAB NAVIGATION ═══ -->
<div class="iph-tabs-container">
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-branding') ? 'active' : ''; ?>" data-tab="tab-branding">
        <i class="fas fa-magic iph-icon-brand"></i><span>Branding</span>
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-leadership') ? 'active' : ''; ?>" data-tab="tab-leadership">
        <i class="fas fa-user-tie iph-icon-green"></i><span>Leadership</span>
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-academic') ? 'active' : ''; ?>" data-tab="tab-academic">
        <i class="fas fa-calendar-alt iph-icon-purple"></i><span>Academic</span>
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-smtp') ? 'active' : ''; ?>" data-tab="tab-smtp">
        <i class="fas fa-envelope-open-text iph-icon-blue"></i><span>Email</span>
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-sms') ? 'active' : ''; ?>" data-tab="tab-sms">
        <i class="fab fa-whatsapp iph-icon-whatsapp"></i><span>Messaging</span>
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-captcha') ? 'active' : ''; ?>" data-tab="tab-captcha">
        <i class="fas fa-shield-alt iph-icon-purple"></i><span>CAPTCHA</span>
    </button>
    <?php if (!empty($canManageLoginSecurity)): ?>
        <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-security-testing') ? 'active' : ''; ?>" data-tab="tab-security-testing">
            <i class="fas fa-user-shield iph-icon-green"></i><span>Security Testing</span>
        </button>
    <?php endif; ?>
</div>
