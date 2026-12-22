<?php
/**
 * Executive Dashboard - Key Metrics Grid Partial (4 Columns)
 * 
 * Variables expected:
 * - $total_students: int
 * - $student_year_counts: array
 * - $att_stats: array
 * - $quiz_stats: array
 * - $hw_stats: array
 * - $license_username: string
 * - $license_time: string
 * - $storage_used: int
 * - $active_modules_count: int
 * - $app_environment: string
 */
?>
<div class="<?= isset($overview) ? 'grid-main' : 'grid-4' ?>">
    <?php if (!isset($overview)): ?>

    <!-- Total Students -->
    <div class="db-card stat-card student-total-card">
        <div class="stat-top">
            <div>
                <p class="stat-label">Total Students</p>
                <div class="stat-value" id="count_total_students"><?php echo number_format($total_students); ?></div>
            </div>
            <div class="stat-icon icon-blue"><i class="fas fa-user-graduate"></i></div>
        </div>
        <div class="stat-badge success student-monthly-enrollment">
            <i class="fas fa-user-plus"></i>
            <span id="count_students_new_month"><?php echo number_format($new_admissions); ?></span> enrolled this month
        </div>
        <div class="stat-footer">
            <div class="stat-fcell"><span class="stat-flabel">1ST YEAR</span><span class="stat-fval" id="count_students_first_year"><?php echo number_format($student_year_counts['first_year'] ?? 0); ?></span></div>
            <div class="stat-fcell"><span class="stat-flabel">2ND YEAR</span><span class="stat-fval" id="count_students_second_year"><?php echo number_format($student_year_counts['second_year'] ?? 0); ?></span></div>
            <div class="stat-fcell"><span class="stat-flabel">3RD YEAR</span><span class="stat-fval" id="count_students_third_year"><?php echo number_format($student_year_counts['third_year'] ?? 0); ?></span></div>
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

    <?php endif; ?>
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
            <div class="stat-fcell"><span class="stat-flabel">ASSIGNMENTS</span><span class="stat-fval"><?php echo $hw_stats['total'] ?? 0; ?></span></div>
        </div>
    </div>

    <!-- System Identity Card -->
    <div class="identity-card" data-dashboard-module="license_status.php" role="button" tabindex="0">
        <div class="id-top">
            <div class="id-title-box">
                <p class="id-label">System Identity</p>
                <div class="id-name" title="<?php echo htmlspecialchars($license_username); ?>"><?php echo htmlspecialchars($license_username); ?></div>
            </div>
            <div class="id-icon" title="Institution License Status"><i class="fas fa-fingerprint"></i></div>
        </div>
        <div class="id-badges">
            <span class="id-pill"><i class="fas fa-shield-check"></i> Activated</span>
            <?php if (!empty($license_time) && strtolower($license_time) !== 'active' && strtolower($license_time) !== 'activated'): ?>
                <span class="id-time"><i class="far fa-clock"></i> <?php echo htmlspecialchars($license_time); ?></span>
            <?php endif; ?>
        </div>
        <div class="id-stats">
            <div class="id-srow">
                <span class="id-skey">Students</span>
                <span class="id-sval"><?php echo number_format($total_students); ?></span>
            </div>
            <div class="id-srow">
                <span class="id-skey">Storage Used</span>
                <span class="id-sval" id="count_storage_used"><?php echo $storage_used > 0 ? formatBytes($storage_used) : 'Calculating...'; ?></span>
            </div>
            <div class="id-srow">
                <span class="id-skey">Modules</span>
                <span class="id-sval"><?php echo (int)($active_modules_count ?? 0); ?> Active</span>
            </div>
            <div class="id-srow">
                <span class="id-skey">Environment</span>
                <span class="id-sval env-tag <?php echo strtolower($app_environment ?? 'production') === 'development' ? 'dev' : 'prod'; ?>"><?php echo htmlspecialchars($app_environment ?? 'Production'); ?></span>
            </div>
        </div>
        <i class="fas fa-crown id-crown"></i>
    </div>

</div>
