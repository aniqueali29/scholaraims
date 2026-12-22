<?php
/**
 * ScholarAIMS - Institution Profile Hero Banner Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<header class="iph-hero">
    <div class="iph-meta">
        <h1 class="iph-name">Institution profile</h1>
        <div class="iph-eyebrow">
            <span><?= htmlspecialchars($institution['institution_name'] ?? '') ?></span>
            <?php if (!empty($institution['institution_code'])): ?>
                <span class="iph-code"><?= htmlspecialchars($institution['institution_code']) ?></span>
            <?php endif; ?>
        </div>
    </div>
</header>
