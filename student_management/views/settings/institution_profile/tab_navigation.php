<?php
/**
 * ScholarAIMS - Institution Profile Tab Navigation Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- ═══ TAB NAVIGATION ═══ -->
<div class="iph-tabs-container">
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-branding') ? 'active' : ''; ?>" data-tab="tab-branding">
        <i class="ti ti-palette" aria-hidden="true"></i><span>Branding</span>
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-leadership') ? 'active' : ''; ?>" data-tab="tab-leadership">
        <i class="ti ti-users" aria-hidden="true"></i><span>Leadership</span>
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-academic') ? 'active' : ''; ?>" data-tab="tab-academic">
        <i class="ti ti-calendar" aria-hidden="true"></i><span>Academic</span>
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-smtp') ? 'active' : ''; ?>" data-tab="tab-smtp">
        <i class="ti ti-mail" aria-hidden="true"></i><span>Email</span>
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-sms') ? 'active' : ''; ?>" data-tab="tab-sms">
        <i class="ti ti-messages" aria-hidden="true"></i><span>Messaging</span>
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-captcha') ? 'active' : ''; ?>" data-tab="tab-captcha">
        <i class="ti ti-shield-check" aria-hidden="true"></i><span>CAPTCHA</span>
    </button>
    <?php if (!empty($canManageLoginSecurity)): ?>
        <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-security-testing') ? 'active' : ''; ?>" data-tab="tab-security-testing">
            <i class="ti ti-shield-lock" aria-hidden="true"></i><span>Security Testing</span>
        </button>
    <?php endif; ?>
</div>
