<?php
/**
 * View Partial: Today's Teaching Schedule Widget (Phase 2 MVP)
 */
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="far fa-clock text-primary me-2"></i>
            Today's Teaching Schedule
        </div>
        <span class="db-card-badge">
            <i class="fas fa-calendar-day text-primary me-1"></i>
            <?= htmlspecialchars(date('l')) ?>
        </span>
    </div>

    <div class="flex-grow-1 d-flex flex-column justify-content-center">
    <?php if (!empty($today_classes) && count($today_classes) > 0): ?>
        <div style="display:flex;flex-direction:column;gap:0.75rem">
            <?php foreach ($today_classes as $slot): ?>
                <div style="padding:0.75rem 1rem;background:#ffffff;border:1px solid var(--border-color,#e2e8f0);border-left:4px solid #2563eb;border-radius:0.5rem;display:flex;align-items:center;justify-content:space-between;gap:0.5rem">
                    <div style="display:flex;align-items:center;gap:0.75rem">
                        <div style="font-weight:700;font-size:0.875rem;color:#2563eb;white-space:nowrap;background:rgba(37,99,235,0.08);padding:0.25rem 0.5rem;border-radius:0.375rem">
                            <?= htmlspecialchars(date('g:i A', strtotime($slot['start_time']))) ?>
                        </div>
                        <div>
                            <div style="font-weight:600;font-size:0.9rem;color:var(--text-main,#1e293b)">
                                <?= htmlspecialchars($slot['subject_name']) ?>
                            </div>
                            <div style="font-size:0.775rem;color:#64748b">
                                Class: <strong style="color:#334155"><?= htmlspecialchars($slot['class_name'] . (!empty($slot['section']) ? '-' . $slot['section'] : '')) ?></strong>
                                <?php if (!empty($slot['room_number'])): ?>
                                    • Room: <?= htmlspecialchars($slot['room_number']) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div>
                        <a href="javascript:void(0)" 
                           data-dashboard-module="subject_attendance.php" 
                           class="btn btn-sm btn-outline-primary" 
                           style="font-size:0.75rem;padding:0.25rem 0.6rem;border-radius:0.375rem">
                            <i class="fas fa-user-check me-1"></i> Attendance
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="text-align:center;padding:2rem 1rem;color:#64748b">
            <i class="far fa-calendar-times fa-3x" style="color:#cbd5e1;margin-bottom:0.75rem"></i>
            <h6 style="font-weight:600;color:#334155;margin-bottom:0.25rem">No Classes Scheduled Today</h6>
            <p style="font-size:0.825rem;color:#64748b;margin-bottom:0">Enjoy your preparation time, or review assignment submissions.</p>
        </div>
    <?php endif; ?>
    </div>
</div>
