<?php
/**
 * Timetable 7-Day Grid View Partial (Class & Teacher Views)
 * Part of ScholarAIMS ERP Architectural Modularization
 */
?>

<?php if ( ($view_mode === 'class' && empty($selected_class)) || ($view_mode === 'teacher' && empty($selected_teacher)) ): ?>
    <div class="text-center py-5">
        <h4 class="text-muted mt-3">Select a <?php echo ucfirst($view_mode); ?> to view schedule.</h4>
    </div>
<?php else: ?>
    <?php if (!empty($readiness) && $can_edit): ?>
        <div class="schedule-summary">
            <strong><?= $readiness['periods'] ? 'Weekly schedule' : 'No periods scheduled' ?></strong>
            <span><?= (int)array_sum(array_column($readiness['shifts'], 'enrolled')) ?> enrolled across shifts</span>
            <?php foreach ($readiness['shifts'] as $cohort): ?>
                <span><?= htmlspecialchars($cohort['shift'] ?: 'Unspecified') ?> · <?= (int)$cohort['enrolled'] ?></span>
            <?php endforeach; ?>
            <span><?= (int)$readiness['mapped'] ?> <?= (int)$readiness['mapped'] === 1 ? 'subject' : 'subjects' ?></span>
            <span><?= (int)$readiness['assigned'] ?> with a teacher</span>
            <?php if ($readiness['periods']): ?>
                <span><?= (int)$readiness['periods'] ?> <?= (int)$readiness['periods'] === 1 ? 'teaching period' : 'teaching periods' ?></span>
            <?php endif; ?>
            <?php if (count($readiness['shifts']) > 1): ?>
                <strong class="text-warning-emphasis">Multiple shifts share this section. Check the shift on each period.</strong>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="timetable-scroll-wrapper">
        <div class="timetable-grid d-flex gap-2" style="padding-bottom: 10px;">
            <?php foreach ($days as $day): $is_today = ($day === $today_day); ?>
            <div class="timetable-day-col <?php echo $is_today ? 'active' : ''; ?>" id="col-<?php echo $day; ?>" style="min-width: 0; flex: 1 1 0;" role="tabpanel" aria-labelledby="tab-<?php echo $day; ?>">
                <div class="glass-panel p-0 h-100">
                    <div class="day-header <?php echo $is_today ? 'today' : ''; ?>"><?php echo $day; ?></div>
                    <div class="slot-container" id="day-<?php echo $day; ?>" data-day="<?php echo $day; ?>" aria-label="Schedule for <?php echo $day; ?>">
                        <?php if (isset($entries[$day]) && !empty($entries[$day])): ?>
                            <?php foreach ($entries[$day] as $slot): ?>
                                <?php 
                                $card_classes = 'tt-card';
                                $has_no_time = (empty($slot['start_time']) || $slot['start_time'] === '00:00:00');
                                $card_style = '';
                                if (!empty($slot['color_code'])) {
                                    $card_style = 'style="--slot-color: ' . htmlspecialchars($slot['color_code'], ENT_QUOTES) . '; --slot-bg: ' . htmlspecialchars($slot['color_code'], ENT_QUOTES) . '0f;"';
                                }
                                
                                $is_needs_setup = (!$slot['is_break'] && $has_no_time);
                                if ($slot['is_break']) {
                                    $card_classes .= ' is-break';
                                } elseif ($is_needs_setup) {
                                    $card_classes .= ' needs-setup';
                                }
                                ?>
                                <div class="<?php echo $card_classes; ?> js-open-slot-edit" data-id="<?php echo $slot['id']; ?>" <?php echo $card_style; ?> data-json="<?php echo htmlspecialchars(json_encode($slot), ENT_QUOTES, 'UTF-8'); ?>" role="listitem">
                                    <small class="d-block mb-1"><?= htmlspecialchars($slot['schedule_shift'] ?: 'All shifts') ?></small>
                                    <div class="d-flex justify-content-between align-items-start mb-1 gap-1 flex-wrap">
                                        <?php if (!$is_needs_setup): ?>
                                        <span class="tt-time mb-0" style="white-space: nowrap;">
                                            <?php if ($has_no_time): ?>
                                                <i class="fas fa-clock me-1"></i> Time Not Set
                                            <?php else: ?>
                                                <?php echo date('h:i A', strtotime($slot['start_time'])); ?> - 
                                                <?php echo date('h:i A', strtotime($slot['end_time'])); ?>
                                            <?php endif; ?>
                                        </span>
                                        <?php endif; ?>
                                        <?php if (!empty($slot['section'])): ?>
                                            <span class="badge bg-primary px-1 py-1" style="font-size: 0.6rem; opacity: 0.85;">
                                                Sec <?php echo htmlspecialchars($slot['section']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="tt-subject">
                                        <?php if ($slot['is_break']): ?><i class="fas fa-mug-hot"></i><?php endif; ?>
                                        <?php echo $slot['is_break'] ? htmlspecialchars($slot['break_label']) : htmlspecialchars($slot['subject_name'] ?? 'Subject'); ?>
                                    </div>
                                    <div class="tt-details">
                                        <?php if (!$slot['is_break']): ?>
                                            <?php if ($view_mode !== 'teacher'): ?>
                                                <div><?php echo htmlspecialchars($slot['teacher_name'] ?? 'TBA'); ?></div>
                                            <?php else: ?>
                                                <div class="fw-bold"><?php echo htmlspecialchars($slot['class_name']); ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($slot['room_number'])): ?>
                                                <div>Rm: <?php echo htmlspecialchars($slot['room_number']); ?></div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="d-flex flex-column align-items-center justify-content-center py-5 text-muted opacity-50 empty-state">
                                <i class="fas fa-calendar-minus fa-2x mb-2"></i>
                                <small class="fw-semibold">No Classes</small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
</div>
