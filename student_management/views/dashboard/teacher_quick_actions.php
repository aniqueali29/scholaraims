<?php
/**
 * View Partial: Teacher / Faculty Quick Actions Grid (Phase 2 MVP)
 *
 * All module targets use real SPA-routable module filenames found under
 * student_management/. Routing is via data-dashboard-module handled by
 * dashboard_home.js openDashboardModule() → loadModule() SPA call.
 */
?>
<div class="quick-actions-wrap" id="teacher-quick-actions">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-bolt text-warning me-2"></i>
            Faculty Quick Actions
        </div>
    </div>
    <div class="actions-grid">
        <!-- 1. Mark Subject Attendance -->
        <button type="button"
                data-dashboard-module="subject_attendance.php"
                class="action-btn quick-action-btn qa-btn"
                title="Mark daily subject attendance for your assigned classes">
            <div class="quick-action-icon" style="background:rgba(37,99,235,0.1);color:#2563eb;">
                <i class="fas fa-calendar-check"></i>
            </div>
            <span class="quick-action-label qa-label">Attendance</span>
        </button>

        <!-- 2. Assign Homework -->
        <button type="button"
                data-dashboard-module="homework.php"
                class="action-btn quick-action-btn qa-btn"
                title="Create and assign new homework tasks to students">
            <div class="quick-action-icon" style="background:rgba(245,158,11,0.1);color:#f59e0b;">
                <i class="fas fa-book-open"></i>
            </div>
            <span class="quick-action-label qa-label">Homework</span>
        </button>

        <!-- 3. Grade Homework Submissions -->
        <button type="button"
                data-dashboard-module="homework_review.php"
                class="action-btn quick-action-btn qa-btn"
                title="Review and grade pending homework submissions">
            <div class="quick-action-icon" style="background:rgba(16,185,129,0.1);color:#10b981;">
                <i class="fas fa-tasks"></i>
            </div>
            <span class="quick-action-label qa-label">Grade HW</span>
        </button>

        <!-- 4. Create / Manage Quizzes -->
        <button type="button"
                data-dashboard-module="quizzes.php"
                class="action-btn quick-action-btn qa-btn"
                title="Create, manage, and view quiz assessments">
            <div class="quick-action-icon" style="background:rgba(139,92,246,0.1);color:#8b5cf6;">
                <i class="fas fa-brain"></i>
            </div>
            <span class="quick-action-label qa-label">Quizzes</span>
        </button>

        <!-- 5. Online Classes -->
        <button type="button"
                data-dashboard-module="online_classes.php"
                class="action-btn quick-action-btn qa-btn"
                title="Schedule or launch virtual / live classroom sessions">
            <div class="quick-action-icon" style="background:rgba(6,182,212,0.1);color:#06b6d4;">
                <i class="fas fa-video"></i>
            </div>
            <span class="quick-action-label qa-label">Live Class</span>
        </button>

        <!-- 6. Student Academic Performance -->
        <button type="button"
                data-dashboard-module="performance.php"
                class="action-btn quick-action-btn qa-btn"
                title="View student academic progress and grading reports">
            <div class="quick-action-icon" style="background:rgba(236,72,153,0.1);color:#ec4899;">
                <i class="fas fa-chart-line"></i>
            </div>
            <span class="quick-action-label qa-label">Performance</span>
        </button>
    </div>
</div>
