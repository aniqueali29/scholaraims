<?php
/**
 * Timetable Filters & Header View Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
require_once __DIR__ . '/../layout/page_header.php';
?>

<div class="sa-module-page timetables-page-wrap">
    <?php if ($active_session_id === 0): ?>
        <div class="alert alert-warning border-0 shadow-sm rounded-4 p-3 mb-4 d-flex align-items-center gap-3">
            <i class="fas fa-exclamation-triangle text-warning" style="font-size: 1.5rem;"></i>
            <div>
                <h6 class="alert-heading mb-1 fw-bold">Active Session Not Configured!</h6>
                <p class="mb-0 text-muted" style="font-size: 0.85rem;">Your institution has not set an active academic session. Timetable slots might not display correctly. Please go to Institutional Settings to configure one.</p>
            </div>
        </div>
    <?php endif; ?>

    <?php ob_start(); ?>
    <!-- Single Row Control Toolbar -->
    <div class="timetable-filter-bar btn-print-hide">
            <div class="timetable-filter-bar-inner">
                <!-- View Toggle -->
                <div class="view-toggle">
                    <button type="button" class="btn btn-sm js-switch-view <?php echo $view_mode == 'class' ? 'active' : ''; ?>" data-view="class" aria-pressed="<?php echo $view_mode == 'class' ? 'true' : 'false'; ?>">Class</button>
                    <button type="button" class="btn btn-sm js-switch-view <?php echo $view_mode == 'teacher' ? 'active' : ''; ?>" data-view="teacher" aria-pressed="<?php echo $view_mode == 'teacher' ? 'true' : 'false'; ?>">Teacher</button>
                    <button type="button" class="btn btn-sm js-switch-view <?php echo $view_mode == 'availability' ? 'active' : ''; ?>" data-view="availability" aria-pressed="<?php echo $view_mode == 'availability' ? 'true' : 'false'; ?>">
                        <i class="fas fa-fire me-1"></i>Heatmap
                    </button>
                </div>
                
                <!-- Separator -->
                <div class="toolbar-separator" style="border-left: 1.5px solid #e2e8f0; height: 26px; margin: 0 4px; flex-shrink: 0;"></div>

                <!-- Filter Dropdown -->
                <?php
                $selected_tech_label = ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Technologies';
                if (!empty($selected_technology)) {
                    foreach ($technologies as $tech) {
                        if ($selected_technology == $tech['id']) {
                            $selected_tech_label = $tech['tech_name'];
                            break;
                        }
                    }
                }
                $tech_calc_len = max(3, min(24, mb_strlen($selected_tech_label)));

                $selected_class_label = !empty($selected_class) ? $selected_class : (isset($classes[0]) ? $classes[0] : 'Class');
                $class_calc_len = max(2, min(18, mb_strlen($selected_class_label)));

                $selected_section_label = $selected_section !== '' ? ('Section ' . $selected_section) : 'Section';
                $section_calc_len = max(7, min(14, mb_strlen($selected_section_label)));

                $selected_teacher_label = 'Select Teacher';
                if (!empty($selected_teacher)) {
                    foreach ($staff as $st) {
                        if ($selected_teacher == $st['id']) {
                            $selected_teacher_label = $st['name'];
                            break;
                        }
                    }
                }
                $teacher_calc_len = max(8, min(24, mb_strlen($selected_teacher_label)));

                $selected_day_label = !empty($availability_day) ? $availability_day : (isset($days[0]) ? $days[0] : 'Monday');
                $day_calc_len = max(6, min(12, mb_strlen($selected_day_label)));
                ?>
                <form method="GET" id="filterForm" class="d-inline-flex align-items-center gap-2 m-0 p-0 flex-nowrap">
                    <input type="hidden" name="view" value="<?php echo htmlspecialchars($view_mode); ?>">
                    
                    <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
                        <select name="technology" class="form-select school-select js-tt-filter" data-filter="technology" style="width: calc(<?php echo $tech_calc_len; ?>ch + 50px); min-width: 90px; max-width: 220px;" aria-label="Select Technology">
                            <option value="0"><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Technologies'; ?></option>
                            <?php foreach ($technologies as $tech): ?>
                                <option value="<?php echo $tech['id']; ?>" <?php echo ($selected_technology == $tech['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($tech['tech_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>

                    <?php if ($view_mode === 'class'): ?>
                        <select name="class" class="form-select school-select js-tt-filter" data-filter="class" style="width: calc(<?php echo $class_calc_len; ?>ch + 52px); min-width: 82px; max-width: 180px;" aria-label="Select Class">
                            <?php foreach ($classes as $cls): ?>
                                <option value="<?php echo htmlspecialchars($cls); ?>" <?php echo $selected_class === $cls ? 'selected' : ''; ?>><?php echo htmlspecialchars($cls); ?></option>
                            <?php endforeach; ?>
                        </select>

                        <?php if (!empty($selected_class) && !empty($sections)): ?>
                            <select name="section" class="form-select school-select section-select js-tt-filter" data-filter="section" style="width: calc(<?php echo $section_calc_len; ?>ch + 50px); min-width: 118px; max-width: 140px;" aria-label="Select Section">
                                <?php foreach ($sections as $sec): ?>
                                    <option value="<?php echo htmlspecialchars($sec); ?>" <?php echo $selected_section === $sec ? 'selected' : ''; ?>>Section <?php echo htmlspecialchars($sec); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <select name="schedule_shift" class="form-select school-select js-tt-filter" data-filter="schedule_shift" aria-label="Shift">
                            <option value="">All shifts</option>
                            <?php foreach (AcademicShiftService::names($conn, (int)$institution['id'], true) as $shiftName): ?>
                                <option <?= $selectedShift === $shiftName ? 'selected' : '' ?>><?= $shiftName ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($view_mode === 'teacher'): ?>
                        <select name="teacher" class="form-select school-select js-tt-filter" data-filter="teacher" style="width: calc(<?php echo $teacher_calc_len; ?>ch + 50px); min-width: 130px; max-width: 220px;" aria-label="Select Teacher">
                            <?php foreach ($staff as $st): ?>
                                <option value="<?php echo $st['id']; ?>" <?php echo $selected_teacher == $st['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($st['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: // Availability Heatmap ?>
                        <select name="day" class="form-select school-select js-tt-filter" data-filter="day" style="width: calc(<?php echo $day_calc_len; ?>ch + 50px); min-width: 105px; max-width: 140px;" aria-label="Select Day">
                            <?php foreach ($days as $d): ?>
                                <option value="<?php echo $d; ?>" <?php echo $availability_day === $d ? 'selected' : ''; ?>><?php echo $d; ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </form>
                
                <?php if ($can_edit): ?>
                    <div class="timetable-action-btns">
                        <button class="action-btn js-print-timetable" title="Print Timetable" aria-label="Print Timetable">
                            <i class="fas fa-print" aria-hidden="true"></i>
                        </button>
                        
                        <?php if ($view_mode === 'class' && !empty($selected_class) && !empty($sections)): ?>
                        <button class="action-btn js-open-copy-modal" <?= $selectedShift !== '' ? 'disabled title="Select All shifts to copy the entire timetable"' : 'title="Copy Timetable"' ?> aria-label="Copy Timetable">
                            <i class="far fa-copy" aria-hidden="true"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
    </div>
    <?php
    $timetableHeaderActions = ob_get_clean();
    renderPageHeader([
        'icon' => 'fas fa-calendar-alt',
        'title' => 'Timetable',
        'subtitle' => 'Session Specific: Only current session.',
        'actions' => $timetableHeaderActions,
    ]);
    ?>

    <!-- Floating Action Button (Universal) -->
    <?php if ($can_edit && $view_mode === 'class' && !empty($selected_class) && !empty($sections)): ?>
    <button class="floating-add-btn shadow-lg js-open-slot-modal" title="Add New Slot">
        <i class="fas fa-plus"></i>
    </button>
    <?php endif; ?>

    <!-- Mobile Tabs -->
    <div class="mobile-tabs-scroll btn-print-hide" role="tablist">
        <?php foreach ($days as $idx => $day): ?>
            <button class="mobile-tab-btn js-show-day <?php echo ($day === $today_day) || ($idx === 0 && !in_array($today_day, $days)) ? 'active' : ''; ?>"
                    data-day="<?php echo $day; ?>"
                    role="tab"
                    id="tab-<?php echo $day; ?>"
                    aria-controls="col-<?php echo $day; ?>"
                    aria-selected="<?php echo ($day === $today_day) || ($idx === 0 && !in_array($today_day, $days)) ? 'true' : 'false'; ?>">
                <?php echo $day; ?>
            </button>
        <?php endforeach; ?>
    </div>
