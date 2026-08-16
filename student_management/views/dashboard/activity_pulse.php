<?php
/**
 * Executive Dashboard - Live Student Activity Pulse Stream Partial
 * 
 * Variables expected:
 * - $activity_pulse: array
 */
?>
<div class="db-card" style="margin-bottom:1.25rem">
    <div class="section-header">
        <h5 class="section-title">Live Activity Pulse</h5>
        <span class="live-badge"><span class="live-dot"></span>Live</span>
    </div>
    <div class="pulse-timeline" id="pulseContainer">
        <?php if (empty($activity_pulse)): ?>
            <div class="empty-state">No recent activity detected.</div>
        <?php else: ?>
            <?php foreach ($activity_pulse as $pulse):
                $time_ago = '';
                if ($pulse['ts']) {
                    $ts   = strtotime($pulse['ts']);
                    $diff = time() - $ts;
                    if ($diff < 60) $time_ago = 'Just now';
                    elseif ($diff < 3600) $time_ago = round($diff/60) . 'm ago';
                    elseif ($diff < 86400) $time_ago = round($diff/3600) . 'h ago';
                    else $time_ago = date('M d', $ts);
                }
            ?>
            <div class="pulse-item">
                <div class="pulse-dot <?php echo $pulse['type']; ?>"></div>
                <div class="pulse-content">
                    <div class="pulse-row">
                        <span class="pulse-name"><?php echo htmlspecialchars($pulse['title']); ?></span>
                        <span class="pulse-time"><?php echo $time_ago; ?></span>
                    </div>
                    <p class="pulse-action"><?php echo htmlspecialchars($pulse['action']); ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
