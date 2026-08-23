<?php
/**
 * Executive Dashboard - Live Student Activity Pulse Stream Partial
 * 
 * Variables expected:
 * - $activity_pulse: array
 */
$pulses = array_slice($activity_pulse ?? [], 0, 5);
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-bolt text-warning me-2"></i>
            Live Activity Pulse
        </div>
        <span class="live-badge"><span class="live-dot"></span>Live</span>
    </div>
    <div class="pulse-timeline flex-grow-1" id="pulseContainer">
        <?php if (empty($pulses)): ?>
            <div class="empty-state">No recent activity detected.</div>
        <?php else: ?>
            <?php foreach ($pulses as $pulse):
                $time_ago = '';
                if (!empty($pulse['ts'])) {
                    $ts   = strtotime($pulse['ts']);
                    $diff = time() - $ts;
                    if ($diff < 60) $time_ago = 'Just now';
                    elseif ($diff < 3600) $time_ago = round($diff / 60) . 'm ago';
                    elseif ($diff < 86400) $time_ago = round($diff / 3600) . 'h ago';
                    else $time_ago = date('M j', $ts);
                }

                $icon_class = 'pulse-academic';
                $icon = 'fa-book';
                if ($pulse['type'] === 'attendance') {
                    $icon_class = 'pulse-gate';
                    $icon = 'fa-id-card-alt';
                } elseif ($pulse['type'] === 'finance') {
                    $icon_class = 'pulse-finance';
                    $icon = 'fa-money-bill-wave';
                }
            ?>
                <div class="pulse-item">
                    <div class="pulse-icon <?= $icon_class ?>">
                        <i class="fas <?= $icon ?>"></i>
                    </div>
                    <div class="pulse-info">
                        <div class="pulse-title"><?= htmlspecialchars($pulse['title'] ?? '') ?></div>
                        <div class="pulse-action"><?= htmlspecialchars($pulse['action'] ?? '') ?></div>
                    </div>
                    <div class="pulse-time"><?= $time_ago ?></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
