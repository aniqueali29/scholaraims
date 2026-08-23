<?php
/**
 * Executive Dashboard - Quick Actions Grid Partial
 * 
 * Variables expected:
 * - $capabilities: array with role-based feature flags
 */
?>
<div class="quick-actions-wrap" id="admin-quick-actions">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-bolt text-warning me-2"></i>
            Executive Quick Actions
        </div>
    </div>
    <div class="actions-grid">
        <button type="button" data-dashboard-module="students.php" class="action-btn quick-action-btn qa-btn" title="Manage student records, enrollments, and profiles">
            <div class="quick-action-icon" style="background:rgba(37,99,235,0.1);color:#2563eb;">
                <i class="fas fa-user-graduate"></i>
            </div>
            <span class="quick-action-label qa-label">Students</span>
        </button>

        <button type="button" data-dashboard-module="subject_attendance.php" class="action-btn quick-action-btn qa-btn" title="Record daily or class-level subject attendance">
            <div class="quick-action-icon" style="background:rgba(16,185,129,0.1);color:#10b981;">
                <i class="fas fa-calendar-check"></i>
            </div>
            <span class="quick-action-label qa-label">Attendance</span>
        </button>

        <button type="button" data-dashboard-module="fees.php" class="action-btn quick-action-btn qa-btn" title="Collect fees, process invoices, and manage challans">
            <div class="quick-action-icon" style="background:rgba(245,158,11,0.1);color:#f59e0b;">
                <i class="fas fa-money-bill-wave"></i>
            </div>
            <span class="quick-action-label qa-label">Collect Fee</span>
        </button>

        <button type="button" data-dashboard-module="daily_records_scan.php" class="action-btn quick-action-btn qa-btn" title="Real-time RFID card scan gate monitor">
            <div class="quick-action-icon" style="background:rgba(139,92,246,0.1);color:#8b5cf6;">
                <i class="fas fa-id-card-alt"></i>
            </div>
            <span class="quick-action-label qa-label">Gate Scanner</span>
        </button>

        <button type="button" data-dashboard-module="performance.php" class="action-btn quick-action-btn qa-btn" title="View student academic progress and marks records">
            <div class="quick-action-icon" style="background:rgba(236,72,153,0.1);color:#ec4899;">
                <i class="fas fa-chart-line"></i>
            </div>
            <span class="quick-action-label qa-label">Performance</span>
        </button>

        <button type="button" data-dashboard-module="quizzes.php" class="action-btn quick-action-btn qa-btn" title="Manage online student quizzes and tests">
            <div class="quick-action-icon" style="background:rgba(6,182,212,0.1);color:#06b6d4;">
                <i class="fas fa-brain"></i>
            </div>
            <span class="quick-action-label qa-label">Quizzes</span>
        </button>

        <button type="button" data-dashboard-module="homework.php" class="action-btn quick-action-btn qa-btn" title="Assign, track, and grade homework assignments">
            <div class="quick-action-icon" style="background:rgba(249,115,22,0.1);color:#f97316;">
                <i class="fas fa-book-reader"></i>
            </div>
            <span class="quick-action-label qa-label">Homework</span>
        </button>

        <button type="button" data-dashboard-module="announcements.php" class="action-btn quick-action-btn qa-btn" title="Broadcast notices to campus community">
            <div class="quick-action-icon" style="background:rgba(99,102,241,0.1);color:#6366f1;">
                <i class="fas fa-bullhorn"></i>
            </div>
            <span class="quick-action-label qa-label">Notice Board</span>
        </button>

        <button type="button" data-dashboard-module="staff_management.php" class="action-btn quick-action-btn qa-btn" title="Manage faculty and staff personnel records">
            <div class="quick-action-icon" style="background:rgba(20,184,166,0.1);color:#14b8a6;">
                <i class="fas fa-user-tie"></i>
            </div>
            <span class="quick-action-label qa-label">Staff</span>
        </button>

        <button type="button" data-dashboard-module="system_settings.php" class="action-btn quick-action-btn qa-btn" title="Configure institution profile, branding, and system preferences">
            <div class="quick-action-icon" style="background:rgba(100,116,139,0.1);color:#64748b;">
                <i class="fas fa-sliders-h"></i>
            </div>
            <span class="quick-action-label qa-label">Settings</span>
        </button>
    </div>
</div>
