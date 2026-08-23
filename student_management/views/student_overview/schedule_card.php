<?php
/**
 * Student Portal - Today's Classes & Timetable Schedule Partial
 */
$schedule = $overview['schedule'] ?? [];
$todayName = date('l');
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="far fa-clock text-primary me-2"></i>
            Today's Classes &amp; Timetable
        </div>
        <a href="javascript:void(0)" class="db-card-badge js-btn-load-module" data-module="student_timetables.php">
            Full Schedule <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>

    <div class="flex-grow-1 d-flex flex-column justify-content-center">
    <?php if (!empty($schedule) && count($schedule) > 0): ?>
        <div style="display:flex;flex-direction:column;gap:0.75rem;">
            <?php foreach ($schedule as $slot): ?>
                <?php $isBreak = !empty($slot['is_break']); ?>
                <div style="padding:0.75rem 1rem;background:#ffffff;border:1px solid var(--border-color,#e2e8f0);border-left:4px solid <?= $isBreak ? '#f59e0b' : '#2563eb' ?>;border-radius:0.5rem;display:flex;align-items:center;justify-content:space-between;gap:0.75rem;">
                    <div style="display:flex;align-items:center;gap:0.75rem;">
                        <div style="font-weight:700;font-size:0.825rem;color:<?= $isBreak ? '#b45309' : '#2563eb' ?>;white-space:nowrap;background:<?= $isBreak ? 'rgba(245,158,11,0.1)' : 'rgba(37,99,235,0.08)' ?>;padding:0.3rem 0.6rem;border-radius:0.375rem;">
                            <?= htmlspecialchars(date('g:i A', strtotime($slot['start_time']))) ?> - <?= htmlspecialchars(date('g:i A', strtotime($slot['end_time']))) ?>
                        </div>
                        <div>
                            <div style="font-weight:600;font-size:0.9rem;color:var(--text-main,#1e293b);">
                                <?= $isBreak ? htmlspecialchars($slot['break_label'] ?? 'Break / Recess') : htmlspecialchars($slot['subject_name'] ?? 'Class Lecture') ?>
                            </div>
                            <?php if (!$isBreak): ?>
                                <div style="font-size:0.775rem;color:#64748b;">
                                    <?php if (!empty($slot['teacher_name'])): ?>
                                        Teacher: <strong style="color:#334155;"><?= htmlspecialchars($slot['teacher_name']) ?></strong>
                                    <?php endif; ?>
                                    <?php if (!empty($slot['room_number'])): ?>
                                        <?= !empty($slot['teacher_name']) ? ' • ' : '' ?>Room: <strong style="color:#334155;"><?= htmlspecialchars($slot['room_number']) ?></strong>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (!$isBreak && !empty($overview['online_classes'])): ?>
                        <span class="badge bg-info-subtle text-info fw-bold" style="font-size:0.7rem;">Live Today</span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="text-align:center;padding:2.5rem 1rem;color:#64748b;">
            <i class="far fa-calendar-times fa-3x" style="color:#cbd5e1;margin-bottom:0.75rem;"></i>
            <h6 style="font-weight:600;color:#334155;margin-bottom:0.25rem;">No Classes Scheduled Today</h6>
            <p style="font-size:0.825rem;color:#64748b;margin-bottom:0;">Enjoy your study time, solve pending homework, or prepare for upcoming quizzes.</p>
        </div>
    <?php endif; ?>
    </div>
</div>
