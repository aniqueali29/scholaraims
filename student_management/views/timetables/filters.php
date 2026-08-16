<?php
/**
 * Timetable Filters & Header View Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
?>

<div class="container-fluid px-4 pt-4">
    <?php if ($active_session_id === 0): ?>
        <div class="alert alert-warning border-0 shadow-sm rounded-4 p-3 mb-4 d-flex align-items-center gap-3">
            <i class="fas fa-exclamation-triangle text-warning" style="font-size: 1.5rem;"></i>
            <div>
                <h6 class="alert-heading mb-1 fw-bold">Active Session Not Configured!</h6>
                <p class="mb-0 text-muted" style="font-size: 0.85rem;">Your institution has not set an active academic session. Timetable slots might not display correctly. Please go to Institutional Settings to configure one.</p>
            </div>
        </div>
    <?php endif; ?>

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-0">
                <i class="fas fa-calendar-alt text-primary" style="font-size: 1.8rem;"></i>
                Timetable
                <span class="d-none d-print-inline print-header-text">
                    - <?php echo $view_mode === 'class' ? 'Class ' . htmlspecialchars($selected_class) : htmlspecialchars($staff[array_search($selected_teacher, array_column($staff, 'id'))]['name'] ?? 'Teacher'); ?>
                </span>
            </h2>
            <div class="d-flex align-items-center gap-2 mt-1 justify-content-center justify-content-md-start" style="color: #0ea5e9; font-weight: 500; font-size: 0.9rem;">
                <i class="fas fa-calendar-alt"></i>
                <span>Session Specific: Only current session.</span>
            </div>
        </div>
        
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
                <form method="GET" id="filterForm" class="d-inline-flex align-items-center gap-2 m-0 p-0 flex-nowrap">
                    <input type="hidden" name="view" value="<?php echo htmlspecialchars($view_mode); ?>">
                    
                    <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
                        <select name="technology" class="form-select school-select w-auto js-tt-filter" data-filter="technology" aria-label="Select Technology">
                            <option value="0"><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Technologies'; ?></option>
                            <?php foreach ($technologies as $tech): ?>
                                <option value="<?php echo $tech['id']; ?>" <?php echo ($selected_technology == $tech['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($tech['tech_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>

                    <?php if ($view_mode === 'class'): ?>
                        <select name="class" class="form-select school-select w-auto js-tt-filter" data-filter="class" aria-label="Select Class">
                            <?php foreach ($classes as $cls): ?>
                                <option value="<?php echo htmlspecialchars($cls); ?>" <?php echo $selected_class === $cls ? 'selected' : ''; ?>><?php echo htmlspecialchars($cls); ?></option>
                            <?php endforeach; ?>
                        </select>

                        <?php if (!empty($selected_class) && !empty($sections)): ?>
                            <select name="section" class="form-select school-select section-select w-auto js-tt-filter" data-filter="section" aria-label="Select Section">
                                <?php foreach ($sections as $sec): ?>
                                    <option value="<?php echo htmlspecialchars($sec); ?>" <?php echo $selected_section === $sec ? 'selected' : ''; ?>>Section <?php echo htmlspecialchars($sec); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    <?php elseif ($view_mode === 'teacher'): ?>
                        <select name="teacher" class="form-select school-select w-auto js-tt-filter" data-filter="teacher" aria-label="Select Teacher">
                            <?php foreach ($staff as $st): ?>
                                <option value="<?php echo $st['id']; ?>" <?php echo $selected_teacher == $st['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($st['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: // Availability Heatmap ?>
                        <select name="day" class="form-select school-select w-auto js-tt-filter" data-filter="day" aria-label="Select Day">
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
                        
                        <?php if ($view_mode === 'class' && !empty($selected_class)): ?>
                        <button class="action-btn js-open-copy-modal" title="Copy Timetable" aria-label="Copy Timetable">
                            <i class="far fa-copy" aria-hidden="true"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Floating Action Button (Universal) -->
    <?php if ($can_edit && $view_mode === 'class' && !empty($selected_class)): ?>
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
