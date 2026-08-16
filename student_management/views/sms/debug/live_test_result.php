<?php
/**
 * View Partial: Live API Test Result Panel
 * 
 * Variables expected:
 * - $test_error: ?string
 * - $test_msg: ?array
 * - $test_phone: string
 * - $api_result: ?array
 */
if (!isset($_POST['run_live_test'])) return;
?>
<div class="sms-panel" id="test-results">
    <div class="sms-panel-header">
        <div class="sms-panel-title">
            <i class="fas fa-flask me-2" style="color: var(--blue);"></i> Live API Test Result 
            <?= !empty($test_phone) ? '<span style="color:var(--blue);">(Custom Number: ' . htmlspecialchars($test_phone) . ')</span>' : '' ?>
        </div>
    </div>
    <div class="sms-panel-body">
        <?php if (!empty($test_error)): ?>
            <div class="result-box result-fail" style="margin-bottom:0;">
                <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($test_error) ?>
            </div>
        <?php elseif (empty($test_msg)): ?>
            <div class="empty-state-sms">
                <div class="icon" style="font-size: 2.8rem; color: #ef4444; margin-bottom: 12px;"><i class="fas fa-exclamation-circle"></i></div>
                <p>No messages found in queue to test with.</p>
            </div>
        <?php else: ?>
            <div class="settings-grid" style="margin-bottom:16px;">
                <div class="setting-row">
                    <span class="setting-key">Target Phone</span>
                    <span class="setting-val"><?= htmlspecialchars(!empty($test_phone) ? $test_phone : $test_msg['phone_number']) ?></span>
                </div>
                <div class="setting-row">
                    <span class="setting-key">Result Status</span>
                    <?php
                    $st = ($api_result['status'] ?? 'failed') === 'sent' ? 'sent' : 'failed';
                    $safe_st = htmlspecialchars($st);
                    echo '<span class="pill pill-' . $safe_st . '">' . $safe_st . '</span>';
                    ?>
                </div>
            </div>
            <div style="margin-bottom:10px;font-size:0.78rem;color:var(--muted);font-weight:600;">Message Content:</div>
            <div style="background:#f8fafc;border:1px solid var(--border);border-radius:8px;padding:12px 14px;font-size:0.8rem;margin-bottom:16px;">
                <?= htmlspecialchars($test_msg['message']) ?>
            </div>
            <div class="result-box <?= ($api_result['status'] ?? 'failed') === 'sent' ? 'result-success' : 'result-fail' ?>">
                <?php 
                    $sanitized_result = $api_result ?: [];
                    $secrets = ['secret', 'token', 'pass', 'api_key', 'project_id'];
                    array_walk_recursive($sanitized_result, function(&$val, $key) use ($secrets) {
                        if (in_array(strtolower((string)$key), $secrets)) $val = '********';
                    });
                    echo htmlspecialchars(print_r($sanitized_result, true)); 
                ?>
            </div>
        <?php endif; ?>
    </div>
</div>
