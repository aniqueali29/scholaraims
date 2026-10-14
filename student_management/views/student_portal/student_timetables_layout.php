<?php
/**
 * ScholarAIMS - Student Weekly Timetable View Presentation Layout Shell
 * Extracted View Partial (Step 60)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<div class="timetable-wrapper mb-4">
    <!-- Sophisticated Header -->
    <div class="tt-header">
        <div class="tt-header-flex">
            <div class="tt-title-group">
                <h2 class="text-white" style="color: #ffffff !important;">Weekly Timetable</h2>
                <div class="tt-subtitle" style="color: rgba(255, 255, 255, 0.85) !important;">
                    Class: <?php echo htmlspecialchars($my_class); ?> • 
                    Academic Session <?php echo date('Y'); ?>-<?php echo date('Y')+1; ?>
                </div>
            </div>
            <div class="tt-header-stats">
                <div class="stat-badge">
                    <i class="ti-calendar me-1"></i> Today: <?php echo date('D, M d'); ?>
                </div>
                <div class="stat-badge">
                    <i class="ti-timer me-1"></i> <?php echo $total_today; ?> Classes Today
                </div>
            </div>
        </div>
    </div>

    <!-- Professional Grid -->
    <div class="tt-grid">
        <?php foreach ($days as $day_name): 
            $is_today = ($day_name === $current_day);
            $day_class = $is_today ? 'is-today' : '';
        ?>
        <div class="tt-day-col <?php echo $day_class; ?>">
            <div class="tt-day-header">
                <span class="tt-day-name"><?php echo $day_name; ?></span>
            </div>

            <div class="tt-content">
                <?php if (empty($timetable[$day_name])): ?>
                    <div class="tt-empty"></div>
                <?php else: ?>
                    <?php foreach ($timetable[$day_name] as $slot): ?>
                        <div class="tt-card <?php echo $slot['is_break'] ? 'is-break' : ''; ?>">
                            <div class="tt-card-time">
                                <i class="ti-time"></i>
                                <?php echo date('h:i A', strtotime($slot['start_time'])) . ' - ' . date('h:i A', strtotime($slot['end_time'])); ?>
                            </div>
                            
                            <div class="tt-card-subject">
                                <?php if ($slot['is_break']): ?><i class="ti-cup me-1"></i><?php endif; ?>
                                <?php echo $slot['is_break'] ? htmlspecialchars($slot['break_label']) : htmlspecialchars($slot['subject_name']); ?>
                            </div>
                            
                            <?php if (!$slot['is_break']): ?>
                                <div class="tt-card-meta">
                                    <?php if (!empty($slot['teacher_name'])): ?>
                                        <div class="meta-line">
                                            <i class="ti-user"></i>
                                            <span><?php echo htmlspecialchars($slot['teacher_name']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($slot['room_number'])): ?>
                                        <div class="meta-line">
                                            <i class="ti-location-pin"></i>
                                            <span>Room <?php echo htmlspecialchars($slot['room_number']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
