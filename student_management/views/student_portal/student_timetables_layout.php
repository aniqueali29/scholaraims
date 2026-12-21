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
    <?php
$portalTitle = 'Weekly timetable';
$portalDescription = 'Plan your week around classes and breaks.';
include __DIR__ . '/../student_portal/page_heading.php';
?>
<?php if (!$days): ?>
    <div class="card p-4 text-center">No timetable is available for your current enrollment. Contact the academic office if you expected a schedule.</div>
    <?php else: ?>
    <div class="sp-day-label"><i class="ti ti-calendar"></i> <?= date('l, j F') ?> · <?= (int)$total_today ?> <?= $total_today == 1 ? 'class' : 'classes' ?> today</div>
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
    <?php endif; ?>
</div>
