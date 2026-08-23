<?php
/**
 * Student Portal - Welcome Header Banner Partial
 */
$sessionName = htmlspecialchars($institution['session_name'] ?? $institution['active_session_name'] ?? '');
$instName    = htmlspecialchars($institution['name'] ?? 'ScholarAIMS Digital Campus');
$studentName = htmlspecialchars($student['name'] ?? 'Student');
$className   = htmlspecialchars($student['class_name'] ?? 'General');
$sectionName = !empty($student['section']) ? ' (' . htmlspecialchars($student['section']) . ')' : '';
$rollNo      = htmlspecialchars($student['roll_no'] ?? 'N/A');
$techName    = !empty($student['technology_name']) ? htmlspecialchars($student['technology_name']) : '';
?>
<div class="welcome-banner" style="margin-bottom: 1.5rem;">
    <div class="welcome-pattern"></div>
    <div class="welcome-text">
        <div class="d-flex align-items-center gap-2 mb-2">
            <span class="welcome-role-badge badge-student">
                <i class="fas fa-user-graduate"></i>
                <span>Student Portal</span>
            </span>
        </div>
        <h1 class="welcome-title text-white">Welcome back, <?= $studentName ?>!</h1>
        <p class="welcome-subtitle text-white-50 mb-0">
            Class: <strong class="text-white"><?= $className ?><?= $sectionName ?></strong>
            • Roll: <strong class="text-white"><?= $rollNo ?></strong>
            <?php if (!empty($techName)): ?>
                • <span class="text-white-50"><?= $techName ?></span>
            <?php endif; ?>
        </p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-shrink-0">
        <?php if (!empty($sessionName)): ?>
        <div class="date-pill bg-white text-primary fw-bold shadow-sm">
            <i class="fas fa-graduation-cap text-primary"></i>
            <span><?= $sessionName ?></span>
        </div>
        <?php endif; ?>
        <div class="date-pill">
            <i class="far fa-calendar-alt"></i>
            <span><?= date('M j, Y') ?></span>
        </div>
    </div>
</div>
