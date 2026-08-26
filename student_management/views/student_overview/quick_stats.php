<?php
/**
 * Student Portal - Top 4-Column KPI Cards Partial
 */
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$att_pct  = (float)($overview['attendance_percentage'] ?? 0.0);
$att_tot  = (int)($overview['attendance_total'] ?? 0);
$att_pres = (int)($overview['attendance_present'] ?? 0);
$is_low_att = !empty($overview['low_attendance']);

$hw_count = count($overview['pending_assignments'] ?? []);
$quiz_count = count($overview['upcoming_quizzes'] ?? []);
$fee_pending = (float)($overview['fee_pending'] ?? 0.0);
?>
<div class="grid-4" id="student-kpi-grid" style="margin-bottom: 1.5rem;">
    <!-- KPI 1: Personal Attendance -->
    <div class="db-card kpi-card js-btn-load-module" data-module="student_attendance.php" role="button" tabindex="0" title="View detailed attendance log">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">My Attendance</span>
                <h3 class="kpi-val"><?= $att_pct ?>%</h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(16,185,129,0.12);color:#10b981;">
                <i class="fas fa-calendar-check"></i>
            </div>
        </div>
        <span class="kpi-sub <?= $is_low_att ? 'text-danger' : ($att_pct >= 75 ? 'text-success' : 'text-muted') ?>">
            <?php if ($is_low_att): ?>
                <i class="fas fa-exclamation-triangle me-1"></i> Below 75% Minimum
            <?php elseif ($att_tot > 0): ?>
                <i class="fas fa-check-circle me-1"></i> <?= $att_pres ?> of <?= $att_tot ?> days attended
            <?php else: ?>
                <i class="far fa-calendar me-1"></i> No attendance recorded
            <?php endif; ?>
        </span>
    </div>

    <!-- KPI 2: Pending Homework -->
    <div class="db-card kpi-card js-btn-load-module" data-module="student_homework.php" role="button" tabindex="0" title="View homework assignments">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Pending Homework</span>
                <h3 class="kpi-val"><?= $hw_count ?> <?= $hw_count === 1 ? 'Task' : 'Tasks' ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(245,158,11,0.12);color:#f59e0b;">
                <i class="fas fa-book-open"></i>
            </div>
        </div>
        <span class="kpi-sub <?= $hw_count > 0 ? 'text-warning' : 'text-success' ?>">
            <?php if ($hw_count > 0): ?>
                <i class="fas fa-clock me-1"></i> Active assignments to solve
            <?php else: ?>
                <i class="fas fa-check-double me-1"></i> All assignments complete
            <?php endif; ?>
        </span>
    </div>

    <!-- KPI 3: Upcoming Quizzes -->
    <div class="db-card kpi-card js-btn-load-module" data-module="student_quizzes.php" role="button" tabindex="0" title="View upcoming quizzes">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Upcoming Quizzes</span>
                <h3 class="kpi-val"><?= $quiz_count ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(139,92,246,0.12);color:#8b5cf6;">
                <i class="fas fa-brain"></i>
            </div>
        </div>
        <span class="kpi-sub <?= $quiz_count > 0 ? 'text-purple' : 'text-muted' ?>">
            <?php if ($quiz_count > 0): ?>
                <i class="fas fa-bolt me-1"></i> Available for your class
            <?php else: ?>
                <i class="far fa-smile me-1"></i> No upcoming assessments
            <?php endif; ?>
        </span>
    </div>

    <!-- KPI 4: Fee Status -->
    <div class="db-card kpi-card js-btn-load-module" data-module="student_fees_view.php" role="button" tabindex="0" title="View fee details and challans">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Fee Status</span>
                <h3 class="kpi-val"><?= $fee_pending > 0 ? $currency . ' ' . number_format($fee_pending, 0) : 'Cleared' ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:<?= $fee_pending > 0 ? 'rgba(239,68,68,0.12)' : 'rgba(16,185,129,0.12)' ?>;color:<?= $fee_pending > 0 ? '#ef4444' : '#10b981' ?>;">
                <i class="fas <?= $fee_pending > 0 ? 'fa-file-invoice-dollar' : 'fa-check-circle' ?>"></i>
            </div>
        </div>
        <span class="kpi-sub <?= $fee_pending > 0 ? 'text-danger' : 'text-success' ?>">
            <?php if ($fee_pending > 0): ?>
                <i class="fas fa-exclamation-circle me-1"></i> Outstanding balance
            <?php else: ?>
                <i class="fas fa-shield-check me-1"></i> Zero outstanding dues
            <?php endif; ?>
        </span>
    </div>
</div>
