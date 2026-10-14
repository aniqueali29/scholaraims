<?php
$snapshot = $metrics['admission_snapshot'] ?? [];
$summary = $snapshot['summary'] ?? [];
$online = $snapshot['online_applications'] ?? [];
$currency = (string)($metrics['currency'] ?? 'Rs.');
$coverage = (float)($summary['history_coverage_percent'] ?? 0);
?>
<section class="db-card admission-health-card" id="admission-health-card">
    <div class="db-card-header">
        <div>
            <div class="db-card-title"><i class="fas fa-heart-pulse me-2 text-success"></i>Admission Health</div>
            <p class="admission-card-note">Operational exposure and the separate public application channel.</p>
        </div>
    </div>
    <div class="db-card-body admission-health-list">
        <a href="javascript:void(0)" class="admission-health-row" data-dashboard-module="admission_reports.php?report_view=workflow&stage=awaiting_payment">
            <span><i class="fas fa-money-check-dollar"></i><span><strong>Outstanding required fees</strong><small>Awaiting-payment records only</small></span></span>
            <b class="text-danger"><?= htmlspecialchars($currency) ?> <?= number_format((float)($summary['outstanding_required_amount'] ?? 0), 2) ?></b>
        </a>
        <a href="javascript:void(0)" class="admission-health-row" data-dashboard-module="admission_reports.php?report_view=workflow&hold_state=expired">
            <span><i class="fas fa-hourglass-end"></i><span><strong>Expired seat holds</strong><small>Needs renewal, payment, or release</small></span></span>
            <b><?= number_format((int)($summary['holds']['expired'] ?? 0)) ?></b>
        </a>
        <div class="admission-health-row">
            <span><i class="fas fa-clock-rotate-left"></i><span><strong>Status-history coverage</strong><small>Duration metrics require complete history</small></span></span>
            <b><?= number_format($coverage, 1) ?>%</b>
        </div>
        <a href="javascript:void(0)" class="admission-health-row online-channel" data-dashboard-module="student_admissions.php">
            <span><i class="fas fa-globe"></i><span><strong>Online applications</strong><small>Separate from institutional admissions</small></span></span>
            <b><?= number_format((int)($online['total'] ?? 0)) ?></b>
        </a>
        <div class="online-channel-breakdown">
            <span>Pending <b><?= number_format((int)($online['pending'] ?? 0)) ?></b></span>
            <span>Approved <b><?= number_format((int)($online['approved'] ?? 0)) ?></b></span>
            <span>Rejected <b><?= number_format((int)($online['rejected'] ?? 0)) ?></b></span>
        </div>
    </div>
</section>
