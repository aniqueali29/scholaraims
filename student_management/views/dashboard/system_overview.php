<?php
/**
 * Executive Dashboard - System Overview, Calendar & Help Box Partial
 * 
 * Variables expected:
 * - $total_subjects: int
 * - $hw_stats: array
 * - $total_teachers: int
 */

$d_month         = date('F'); 
$d_year          = date('Y');
$d_days_in_month = (int)date('t');
$d_first_day     = (int)date('N', strtotime(date('Y-m-01')));
$d_today         = (int)date('j');
?>
<div class="db-card">
    <h5 class="section-title" style="margin-bottom:1rem">System Overview</h5>

    <div class="sys-item" data-dashboard-module="subjects.php" role="button" tabindex="0">
        <div class="sys-left">
            <div class="sys-avatar" style="background:#f3e5f5;color:#9c27b0"><i class="fas fa-graduation-cap"></i></div>
            <div class="sys-info"><h6>Academics</h6><small><?php echo $total_subjects; ?> Subjects</small></div>
        </div>
        <span class="sys-tag">Managed</span>
    </div>

    <div class="sys-item" data-dashboard-module="homework.php" role="button" tabindex="0">
        <div class="sys-left">
            <div class="sys-avatar" style="background:#e3f2fd;color:#2196f3"><i class="fas fa-book"></i></div>
            <div class="sys-info"><h6>Homework</h6><small><?php echo ($hw_stats['active'] ?? 0); ?> Active</small></div>
        </div>
        <span class="sys-tag">Active</span>
    </div>

    <div class="sys-item" data-dashboard-module="settings/staff_management.php" role="button" tabindex="0">
        <div class="sys-left">
            <div class="sys-avatar" style="background:#e0f2f1;color:#009688"><i class="fas fa-users"></i></div>
            <div class="sys-info"><h6>Teachers</h6><small><?php echo $total_teachers; ?> Staff</small></div>
        </div>
        <span class="sys-tag">Managed</span>
    </div>

    <!-- Calendar -->
    <div style="margin-top:1.5rem;padding-top:1.5rem;border-top:1px solid var(--border-soft)">
        <div class="cal-header">
            <span><?php echo $d_month . ' ' . $d_year; ?></span>
            <span class="cal-today-badge"><?php echo date('d'); ?></span>
        </div>
        <div class="cal-days-header">
            <?php foreach(['M','T','W','T','F','S','S'] as $day): ?>
            <div class="cal-day-name"><?php echo $day; ?></div>
            <?php endforeach; ?>
        </div>
        <div class="cal-grid">
            <?php for($i=1; $i<$d_first_day; $i++) echo '<div class="cal-cell"></div>'; ?>
            <?php for($d=1; $d<=$d_days_in_month; $d++): $is_today = ($d == $d_today); ?>
            <div class="cal-cell"><div class="cal-num<?php echo $is_today ? ' today' : ''; ?>"><?php echo $d; ?></div></div>
            <?php endfor; ?>
        </div>
    </div>

    <!-- Help box -->
    <div class="help-box">
        <i class="fas fa-headset"></i>
        <h6>Need Help?</h6>
        <p>Check our documentation or contact support.</p>
        <a href="../index.php#contact" class="help-btn">Contact Support</a>
    </div>
</div>
