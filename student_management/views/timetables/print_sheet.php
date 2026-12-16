<?php
/**
 * ScholarAIMS - Timetable Print: Printable Sheet Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<!-- ── Main Printable Sheet ────────────────────────────── -->
<div class="sheet-outer">
    <div class="sheet">
        
        <!-- Document Header -->
        <div class="doc-header">
            <div class="header-logo-box">
                <?php if (!empty($logo_src)): ?>
                    <img src="<?php echo htmlspecialchars($logo_src); ?>" alt="Logo" class="inst-logo <?php echo $logo_type === 'small' ? 'logo-small-mode' : ''; ?>">
                <?php endif; ?>
                <div class="inst-info">
                    <h1><?php echo htmlspecialchars($institution['institution_name'] ?? 'INSTITUTION NAME'); ?></h1>
                    <div class="inst-meta">
                        <?php if (!empty($institution['address'])): ?>
                            <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($institution['address']); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($institution['phone'])): ?>
                            <span class="inst-phone"><i class="fas fa-phone"></i> <?php echo htmlspecialchars($institution['phone']); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="doc-badge-box">
                <span class="doc-title-badge"><?php echo htmlspecialchars($doc_title); ?></span>
                <div class="doc-target-name"><?php echo htmlspecialchars($target_value); ?></div>
                <div class="doc-sub-meta"><?php echo htmlspecialchars($sub_details); ?></div>
            </div>
        </div>

        <!-- Timetable Schedule Matrix -->
        <table class="timetable-table">
            <tbody>
                <?php foreach ($display_days as $day): 
                    $day_slots = $slots_by_day[$day] ?? [];
                ?>
                <tr>
                    <th class="day-col"><?php echo htmlspecialchars($day); ?></th>
                    <td class="slots-container-td">
                        <?php if (empty($day_slots)): ?>
                            <div class="empty-day-note">No scheduled lectures / slots for <?php echo htmlspecialchars($day); ?></div>
                        <?php else: ?>
                            <div class="day-slots-flow">
                                <?php foreach ($day_slots as $slot): 
                                    $is_break = (int)($slot['is_break'] ?? 0) === 1;
                                    $time_str = ($slot['schedule_shift'] ?: 'All shifts') . ' · ' . date('h:i A', strtotime($slot['start_time'])) . ' – ' . date('h:i A', strtotime($slot['end_time']));
                                    $color = !empty($slot['color_code']) ? $slot['color_code'] : '#2563eb';
                                ?>
                                    <?php if ($is_break): ?>
                                        <div class="slot-card break-slot">
                                            <span class="slot-time"><i class="fas fa-coffee"></i> <?php echo htmlspecialchars($time_str); ?></span>
                                            <div class="break-title"><?php echo htmlspecialchars(!empty($slot['break_label']) ? $slot['break_label'] : 'Break Time'); ?></div>
                                        </div>
                                    <?php else: ?>
                                        <div class="slot-card">
                                            <span class="slot-time"><i class="far fa-clock"></i> <?php echo htmlspecialchars($time_str); ?></span>
                                            
                                            <div class="slot-subject">
                                                <?php echo htmlspecialchars($slot['subject_name'] ?? 'General Slot'); ?>
                                                <?php if (!empty($slot['subject_code'])): ?>
                                                    <span class="slot-subject-code">(<?php echo htmlspecialchars($slot['subject_code']); ?>)</span>
                                                <?php endif; ?>
                                            </div>

                                            <div class="slot-meta-row">
                                                <?php if ($view_mode === 'teacher'): ?>
                                                    <!-- In Teacher View, display Class & Section -->
                                                    <span class="slot-teacher" title="Class">
                                                        <i class="fas fa-chalkboard"></i> <?php echo htmlspecialchars(($slot['technology_name'] ? $slot['technology_name'] . ' · ' : '') . $slot['class_name'] . (!empty($slot['section']) ? ' - ' . $slot['section'] : '')); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <!-- In Class View, display Teacher Name -->
                                                    <span class="slot-teacher" title="Instructor">
                                                        <i class="far fa-user"></i> <?php echo htmlspecialchars(!empty($slot['teacher_name']) ? $slot['teacher_name'] : 'TBA'); ?>
                                                    </span>
                                                <?php endif; ?>

                                                <?php if (!empty($slot['room_number'])): ?>
                                                    <span class="slot-room" title="Room / Hall">
                                                        <i class="fas fa-door-open"></i> <?php echo htmlspecialchars($slot['room_number']); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Document Footer & Signatures -->
        <div class="doc-footer">
            <div>
                <div>Generated on: <strong><?php echo date('d M Y, h:i A'); ?></strong></div>
                <div class="doc-footer-note">ScholarAIMS ERP &bull; Official Academic Document</div>
            </div>

            <div class="signatures-grid">
                <div>
                    <div class="sig-line">Prepared By</div>
                </div>
                <div>
                    <div class="sig-line">Incharge / HOD</div>
                </div>
                <div>
                    <div class="sig-line">Principal / Director</div>
                </div>
            </div>
        </div>

    </div>
</div>
