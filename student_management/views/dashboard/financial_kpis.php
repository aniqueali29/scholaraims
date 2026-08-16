<?php
/**
 * Executive Dashboard - Financial Health & Messaging Telemetry (3 Columns)
 * 
 * Variables expected:
 * - $monthly_revenue: float
 * - $pending_dues: float
 * - $msg_health: array
 * - $frequent_absentees: array
 */

$total_fin = floatval($monthly_revenue) + floatval($pending_dues);
$rev_per   = ($total_fin > 0) ? ($monthly_revenue / $total_fin) * 100 : 0;

$worker_alive = false;
if (!empty($msg_health['last_processed'])) {
    $lp_ts = strtotime($msg_health['last_processed']);
    if ($lp_ts !== false && (time() - $lp_ts < 300)) $worker_alive = true;
}
?>
<div class="grid-3">

    <!-- Financial Health -->
    <div class="db-card" style="display:flex;flex-direction:column">
        <div class="ins-top">
            <div>
                <p class="ins-label">Financial Health</p>
                <div class="ins-value"><span id="db_currency_sym"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL); ?></span><span id="count_monthly_revenue"><?php echo number_format($monthly_revenue); ?></span></div>
                <div class="ins-sub">Collected This Month</div>
            </div>
            <div class="stat-icon icon-green"><i class="fas fa-hand-holding-dollar"></i></div>
        </div>
        <div class="ins-footer">
            <div class="ins-row">
                <span class="ins-key">TOTAL PENDING DUES</span>
                <span class="ins-danger"><span id="db_currency_sym2"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL); ?></span><span id="count_pending_dues"><?php echo number_format($pending_dues); ?></span></span>
            </div>
            <div class="db-prog"><div class="db-prog-bar" style="width:<?php echo $rev_per; ?>%"></div></div>
        </div>
    </div>

    <!-- Messaging Health -->
    <div class="db-card" style="display:flex;flex-direction:column">
        <div class="ins-top">
            <div>
                <p class="ins-label" style="display: flex; align-items: center; gap: 8px; margin-bottom: 0.5rem; white-space: nowrap;">
                    <span>MESSAGING HEALTHY</span>
                    <span class="live-status-dot pulse messaging"></span>
                </p>
                <div class="ins-value" id="count_sent_sms"><?php echo number_format($msg_health['sent'] ?? 0); ?></div>
                <div class="ins-sub" style="color:var(--accent)">Sent Today</div>
            </div>
            <div class="stat-icon icon-green"><i class="fas fa-paper-plane"></i></div>
        </div>
        <div class="ins-footer">
            <div class="ins-row" style="gap:15px; display:flex; justify-content:space-between;">
                <div>
                    <small style="font-size:.6rem;font-weight:700;color:var(--text-muted);display:block;margin-bottom:.3rem">PENDING</small>
                    <span id="count_pending_sms" style="font-weight:700;color:var(--warning)"><?php echo number_format($msg_health['pending'] ?? 0); ?></span>
                </div>
                <div style="text-align:center">
                    <small style="font-size:.6rem;font-weight:700;color:var(--text-muted);display:block;margin-bottom:.3rem">STATUS</small>
                    <span id="worker_status_badge" class="worker-badge <?php echo $worker_alive ? 'active' : 'idle'; ?>" style="font-size: 0.65rem; padding: 2px 6px;">
                        <?php echo $worker_alive ? 'Online' : 'Idle'; ?>
                    </span>
                </div>
                <div style="text-align:right">
                    <small style="font-size:.6rem;font-weight:700;color:var(--text-muted);display:block;margin-bottom:.3rem">FAILED</small>
                    <span id="count_failed_sms" style="font-weight:700;color:var(--danger)"><?php echo number_format($msg_health['failed'] ?? 0); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Frequent Absentees -->
    <div class="db-card">
        <p class="ins-label" style="margin-bottom:1rem">Frequent Absentees (30 Days)</p>
        <?php if (empty($frequent_absentees)): ?>
            <div class="empty-state">No recent absentees.</div>
        <?php else: ?>
            <div class="absentee-scroll" style="max-height: 180px; overflow-y: auto; padding-right: 5px;">
                <?php foreach ($frequent_absentees as $fa): ?>
                <div class="absentee-row">
                    <span class="absentee-name"><?php echo htmlspecialchars($fa['name']); ?></span>
                    <span class="absentee-count"><?php echo $fa['absent_count']; ?> Abs.</span>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

</div>
