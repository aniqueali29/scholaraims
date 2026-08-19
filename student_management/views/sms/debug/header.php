<?php
/**
 * View Partial: SMS Debug Header & Quick Test Dock
 */
?>
<div class="page-header">
    <div>
        <div class="page-title">
            <i class="fas fa-satellite-dish me-2" style="color: var(--blue);"></i> SMS Monitoring Console
        </div>
        <div class="page-sub"><?= date('d M Y, h:i A') ?> <span style="opacity:0.8;">(Server Time)</span></div>
    </div>
    <div style="display:flex;gap:10px;align-items:center;">
        <div class="test-input-group">
            <span>Test Phone:</span>
            <input type="text" id="test_phone" placeholder="Default">
            <button id="btnRunLiveTest" class="btn-sms btn-primary-sms">▶ Run Live API Test</button>
        </div>
        <button type="button" id="btnRefreshSmsDebug" class="btn-sms btn-light-sms">↺ Refresh</button>
    </div>
</div>
