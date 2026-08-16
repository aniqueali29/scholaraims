<?php
/**
 * Executive Dashboard - Quick Actions Grid Partial
 */
?>
<div class="section-header">
    <h5 class="section-title">Quick Actions</h5>
</div>
<div class="actions-grid">
    <?php if (checkPermission('students')): ?>
    <a href="#" data-dashboard-module="students.php" class="action-btn"><i class="fas fa-user-plus" style="color:var(--primary)"></i><span>Add Student</span></a>
    <?php endif; ?>
    
    <?php if (checkPermission('attendance')): ?>
    <a href="#" data-dashboard-module="attendance.php" class="action-btn"><i class="fas fa-clipboard-list" style="color:#16a34a"></i><span>Attendance</span></a>
    <?php endif; ?>
    
    <?php if (checkPermission('online_classes')): ?>
    <a href="#" data-dashboard-module="online_classes.php" class="action-btn"><i class="fas fa-video" style="color:#4482F6"></i><span>Online Class</span></a>
    <?php endif; ?>
    
    <?php if (checkPermission('quizzes')): ?>
    <a href="#" data-dashboard-module="quizzes.php" class="action-btn"><i class="fas fa-clipboard-question" style="color:var(--warning)"></i><span>Quizzes</span></a>
    <?php endif; ?>
    
    <?php if (checkPermission('homework')): ?>
    <a href="#" data-dashboard-module="homework.php" class="action-btn"><i class="fas fa-book" style="color:#6366f1"></i><span>Homework</span></a>
    <?php endif; ?>
    
    <?php if (checkPermission('subjects')): ?>
    <a href="#" data-dashboard-module="subjects.php" class="action-btn"><i class="fas fa-cubes" style="color:#fd7e14"></i><span>Subjects</span></a>
    <?php endif; ?>
    
    <?php if (checkPermission('performance')): ?>
    <a href="#" data-dashboard-module="performance.php" class="action-btn"><i class="fas fa-file-signature" style="color:var(--warning)"></i><span>Performance</span></a>
    <?php endif; ?>
    
    <?php if (checkPermission('announcements')): ?>
    <a href="#" data-dashboard-module="announcements.php" class="action-btn"><i class="fas fa-bullhorn" style="color:var(--info)"></i><span>Notice</span></a>
    <?php endif; ?>
</div>
