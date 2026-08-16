<?php
/**
 * Executive Dashboard - Key Metrics Grid Partial (4 Columns)
 * 
 * Variables expected:
 * - $total_students: int
 * - $new_admissions: int
 * - $att_stats: array
 * - $quiz_stats: array
 * - $hw_stats: array
 * - $license_username: string
 * - $license_time: string
 * - $total_students_plan: int
 * - $current_plan_limit: int
 * - $plan_usage_percent: float
 * - $storage_used: int
 * - $storage_limit: int
 * - $storage_percent: float
 */
?>
<div class="grid-4">

    <!-- Total Students -->
    <div class="db-card stat-card">
        <div class="stat-top">
            <div>
                <p class="stat-label">Total Students</p>
                <div class="stat-value" id="count_total_students"><?php echo number_format($total_students); ?></div>
                <div class="stat-badge success"><i class="fas fa-arrow-up"></i> Active Now</div>
            </div>
            <div class="stat-icon icon-blue"><i class="fas fa-user-graduate"></i></div>
        </div>
        <div class="stat-footer">
            <div class="stat-fcell"><span class="stat-flabel">NEW (MONTH)</span><span class="stat-fval">+<?php echo number_format($new_admissions); ?></span></div>
            <div class="stat-fcell"><span class="stat-flabel">TOTAL</span><span class="stat-fval"><?php echo number_format($total_students); ?></span></div>
        </div>
    </div>

    <!-- Global Attendance -->
    <div class="db-card stat-card">
        <div class="stat-top">
            <div>
                <p class="stat-label">Global Attendance <span class="pulse-dot attendance" style="display:inline-block;margin-left:5px;vertical-align:middle"></span></p>
                <div class="stat-value"><span id="count_attendance_present"><?php echo $att_stats['present'] ?? 0; ?></span><span class="sub">/<span id="count_total_students_attendance"><?php echo $total_students; ?></span></span></div>
                <div class="stat-badge muted">Today's Presence</div>
            </div>
            <div class="stat-icon icon-green"><i class="fas fa-check-circle"></i></div>
        </div>
        <div class="stat-footer">
            <div class="stat-fcell"><span class="stat-flabel">ABSENT</span><span class="stat-fval danger" id="count_absent"><?php echo $att_stats['absent'] ?? 0; ?></span></div>
            <div class="stat-fcell"><span class="stat-flabel">LATE</span><span class="stat-fval warning" id="count_late"><?php echo $att_stats['late'] ?? 0; ?></span></div>
        </div>
    </div>

    <!-- Assessments -->
    <div class="db-card stat-card">
        <div class="stat-top">
            <div>
                <p class="stat-label">Assessments</p>
                <div class="stat-value"><?php echo number_format(($quiz_stats['total'] ?? 0) + ($hw_stats['total'] ?? 0)); ?></div>
                <div class="stat-badge info"><i class="fas fa-bolt"></i> <?php echo ($quiz_stats['active'] ?? 0) + ($hw_stats['active'] ?? 0); ?> Active</div>
            </div>
            <div class="stat-icon icon-info"><i class="fas fa-tasks"></i></div>
        </div>
        <div class="stat-footer">
            <div class="stat-fcell"><span class="stat-flabel">QUIZZES</span><span class="stat-fval"><?php echo $quiz_stats['total'] ?? 0; ?></span></div>
            <div class="stat-fcell"><span class="stat-flabel">HOMEWORK</span><span class="stat-fval"><?php echo $hw_stats['total'] ?? 0; ?></span></div>
        </div>
    </div>

    <!-- System Identity Card -->
    <div class="identity-card" data-dashboard-module="license_status.php" role="button" tabindex="0">
        <div class="id-top">
            <div>
                <p class="id-label">System Identity</p>
                <div class="id-name" title="<?php echo htmlspecialchars($license_username); ?>"><?php echo htmlspecialchars($license_username); ?></div>
            </div>
            <div class="id-icon"><i class="fas fa-fingerprint"></i></div>
        </div>
        <div class="id-badges">
            <span class="id-pill"><i class="fas fa-shield-check"></i> Activated</span>
            <span class="id-time"><i class="far fa-clock"></i> <?php echo $license_time; ?></span>
        </div>
        <div class="id-stats">
            <div class="id-srow">
                <span class="id-skey">STUDENTS</span>
                <span class="id-sval"><?php echo $total_students_plan; ?> <span>/ <?php echo ($current_plan_limit >= 999999) ? '∞' : $current_plan_limit; ?></span></span>
            </div>
            <div class="id-prog"><div class="id-prog-bar" style="width:<?php echo $plan_usage_percent; ?>%;background:#f59e0b"></div></div>
            <div class="id-srow">
                <span class="id-skey">STORAGE</span>
                <span class="id-sval"><?php echo formatBytes($storage_used); ?> <span>/ <?php echo formatBytes($storage_limit); ?></span></span>
            </div>
            <div class="id-prog"><div class="id-prog-bar" style="width:<?php echo $storage_percent; ?>%;background:#3b82f6"></div></div>
        </div>
        <i class="fas fa-crown id-crown"></i>
    </div>

</div>
