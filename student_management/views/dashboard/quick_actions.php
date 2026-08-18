<?php
/**
 * Executive Dashboard - Quick Actions Grid Partial
 */
?>
<div class="section-header">
    <h5 class="section-title"><i class="fas fa-bolt text-warning me-2"></i>Quick Actions</h5>
</div>
<div class="actions-grid">
    <?php if (checkPermission('students')): ?>
    <a href="#" data-dashboard-module="students.php" class="action-btn quick-action-btn" title="Add Student">
        <div class="quick-action-icon" style="background: rgba(75, 73, 172, 0.1); color: #4b49ac;">
            <i class="fas fa-user-plus"></i>
        </div>
        <span class="quick-action-label">Add Student</span>
    </a>
    <?php endif; ?>
    
    <?php if (checkPermission('attendance')): ?>
    <a href="#" data-dashboard-module="attendance.php" class="action-btn quick-action-btn" title="Attendance">
        <div class="quick-action-icon" style="background: rgba(22, 163, 74, 0.1); color: #16a34a;">
            <i class="fas fa-clipboard-list"></i>
        </div>
        <span class="quick-action-label">Attendance</span>
    </a>
    <?php endif; ?>
    
    <?php if (checkPermission('online_classes')): ?>
    <a href="#" data-dashboard-module="online_classes.php" class="action-btn quick-action-btn" title="Online Classes">
        <div class="quick-action-icon" style="background: rgba(68, 130, 246, 0.1); color: #4482F6;">
            <i class="fas fa-video"></i>
        </div>
        <span class="quick-action-label">Online Class</span>
    </a>
    <?php endif; ?>
    
    <?php if (checkPermission('quizzes')): ?>
    <a href="#" data-dashboard-module="quizzes.php" class="action-btn quick-action-btn" title="Quizzes">
        <div class="quick-action-icon" style="background: rgba(245, 158, 11, 0.1); color: #f59e0b;">
            <i class="fas fa-clipboard-question"></i>
        </div>
        <span class="quick-action-label">Quizzes</span>
    </a>
    <?php endif; ?>
    
    <?php if (checkPermission('homework')): ?>
    <a href="#" data-dashboard-module="homework.php" class="action-btn quick-action-btn" title="Homework">
        <div class="quick-action-icon" style="background: rgba(99, 102, 241, 0.1); color: #6366f1;">
            <i class="fas fa-book"></i>
        </div>
        <span class="quick-action-label">Homework</span>
    </a>
    <?php endif; ?>
    
    <?php if (checkPermission('subjects')): ?>
    <a href="#" data-dashboard-module="subjects.php" class="action-btn quick-action-btn" title="Subjects">
        <div class="quick-action-icon" style="background: rgba(253, 126, 20, 0.1); color: #fd7e14;">
            <i class="fas fa-cubes"></i>
        </div>
        <span class="quick-action-label">Subjects</span>
    </a>
    <?php endif; ?>
    
    <?php if (checkPermission('performance')): ?>
    <a href="#" data-dashboard-module="performance.php" class="action-btn quick-action-btn" title="Performance">
        <div class="quick-action-icon" style="background: rgba(245, 158, 11, 0.1); color: #f59e0b;">
            <i class="fas fa-file-signature"></i>
        </div>
        <span class="quick-action-label">Performance</span>
    </a>
    <?php endif; ?>
    
    <?php if (checkPermission('announcements')): ?>
    <a href="#" data-dashboard-module="announcements.php" class="action-btn quick-action-btn" title="Announcements / Notice">
        <div class="quick-action-icon" style="background: rgba(59, 130, 246, 0.1); color: #3b82f6;">
            <i class="fas fa-bullhorn"></i>
        </div>
        <span class="quick-action-label">Notice</span>
    </a>
    <?php endif; ?>
</div>
