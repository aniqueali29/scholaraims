<?php
/**
 * ScholarAIMS - Institution Profile Tab Navigation Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- ═══ TAB NAVIGATION ═══ -->
<div class="iph-tabs-container">
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-branding') ? 'active' : ''; ?>" data-tab="tab-branding">
        <i class="fas fa-magic iph-icon-brand"></i> General &amp; Branding
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-leadership') ? 'active' : ''; ?>" data-tab="tab-leadership">
        <i class="fas fa-user-tie iph-icon-green"></i> Leadership &amp; Info
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-academic') ? 'active' : ''; ?>" data-tab="tab-academic">
        <i class="fas fa-calendar-alt iph-icon-purple"></i> Academic &amp; Regional
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-smtp') ? 'active' : ''; ?>" data-tab="tab-smtp">
        <i class="fas fa-envelope-open-text iph-icon-blue"></i> Email (SMTP)
    </button>
    <button type="button" class="iph-tab-btn <?php echo ($active_tab === 'tab-sms') ? 'active' : ''; ?>" data-tab="tab-sms">
        <i class="fab fa-whatsapp iph-icon-whatsapp"></i> Messaging (SMS / WA)
    </button>
</div>
