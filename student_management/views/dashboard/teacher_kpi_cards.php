<?php
/**
 * View Partial: Teacher / Faculty 4-Column KPI Cards (Phase 2 MVP)
 */
?>
<div class="grid-4" style="margin-bottom:1.5rem">
    <!-- 1. Today's Classes -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Today's Classes</span>
                <h3 class="kpi-val" id="count_today_classes"><?= (int)($today_classes_count ?? 0) ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(37,99,235,0.1);color:#2563eb;">
                <i class="fas fa-chalkboard-teacher"></i>
            </div>
        </div>
        <span class="kpi-sub">
            <i class="far fa-calendar-alt text-primary me-1"></i>
            <?= htmlspecialchars(date('l')) ?> Schedule
        </span>
    </div>

    <!-- 2. Homework Awaiting Review -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Assignments Pending Review</span>
                <h3 class="kpi-val" id="count_hw_pending"><?= (int)($hw_pending_count ?? 0) ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(245,158,11,0.1);color:#f59e0b;">
                <i class="fas fa-book-reader"></i>
            </div>
        </div>
        <span class="kpi-sub <?= ($hw_pending_count > 0) ? 'text-warning' : 'text-muted' ?>">
            <i class="fas fa-clock me-1"></i>
            <?= ($hw_pending_count > 0) ? 'Submissions to grade' : 'All submissions graded' ?>
        </span>
    </div>

    <!-- 3. Active / Upcoming Quizzes -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Active Quizzes</span>
                <h3 class="kpi-val" id="count_active_quizzes"><?= (int)($active_quizzes_count ?? 0) ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(16,185,129,0.1);color:#10b981;">
                <i class="fas fa-brain"></i>
            </div>
        </div>
        <span class="kpi-sub text-success">
            <i class="fas fa-check-circle me-1"></i>
            Live Assessments
        </span>
    </div>

    <!-- 4. Teaching Attendance Summary -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Class Attendance</span>
                <h3 class="kpi-val" id="count_teacher_attendance"><?= htmlspecialchars($attendance_summary['percentage'] ?? '100%') ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(139,92,246,0.1);color:#8b5cf6;">
                <i class="fas fa-user-check"></i>
            </div>
        </div>
        <span class="kpi-sub">
            <i class="fas fa-chart-line text-info me-1"></i>
            Present Rate (7 Days)
        </span>
    </div>
</div>

