<?php
/**
 * ScholarAIMS - Timetable Print: Screen Toolbar Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<!-- ── Screen-Only Toolbar (No inline JS / Full CSP compliance) ── -->
<div class="screen-toolbar">
    <div class="toolbar-group">
        <button type="button" id="btnCloseWindow" class="toolbar-btn btn-back">
            <i class="fas fa-arrow-left"></i> Close
        </button>
        <div class="toolbar-title">
            <i class="fas fa-calendar-alt text-primary"></i> Timetable Print Preview
        </div>
    </div>

    <!-- Filter / Switcher Bar -->
    <div class="toolbar-group">
        <form method="POST" action="print-timetable" id="filterForm" class="toolbar-filter-form">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <!-- View Mode -->
            <select name="schedule_shift" class="toolbar-select auto-submit" aria-label="Shift">
                <option value="">All shifts</option>
                <?php foreach (AcademicShiftService::names($conn, (int)$institution['id'], true) as $shiftName): ?>
                    <option <?= ($_POST['schedule_shift'] ?? '') === $shiftName ? 'selected' : '' ?>><?= $shiftName ?></option>
                <?php endforeach; ?>
            </select>
            <select name="view" id="viewModeSelect" class="toolbar-select auto-submit">
                <option value="class" <?php echo $view_mode === 'class' ? 'selected' : ''; ?>>Class View</option>
                <option value="teacher" <?php echo $view_mode === 'teacher' ? 'selected' : ''; ?>>Teacher View</option>
            </select>

            <?php if ($view_mode === 'class'): ?>
                <!-- Class Selector -->
                <select name="class" id="classSelect" class="toolbar-select auto-submit">
                    <?php foreach ($all_classes as $c): ?>
                        <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $selected_class === $c ? 'selected' : ''; ?>>
                            Class: <?php echo htmlspecialchars($c); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <!-- Section Selector -->
                <input type="text" name="section" id="sectionInput" placeholder="Section (e.g. A)" value="<?php echo htmlspecialchars($selected_section); ?>" class="toolbar-select toolbar-section-input" title="Filter by Section">

                <!-- Technology Selector -->
                <?php if (!empty($all_technologies)): ?>
                <select name="technology" id="techSelect" class="toolbar-select auto-submit">
                    <option value="0">All Technologies</option>
                    <?php foreach ($all_technologies as $tech): ?>
                        <option value="<?php echo (int)$tech['id']; ?>" <?php echo (int)$selected_technology === (int)$tech['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($tech['tech_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>

            <?php else: ?>
                <?php if ($all_technologies): ?>
                <select name="technology" id="techSelect" class="toolbar-select auto-submit" aria-label="Program">
                    <option value="0">All permitted programs</option>
                    <?php foreach ($all_technologies as $tech): ?>
                        <option value="<?= (int)$tech['id'] ?>" <?= $selected_technology == $tech['id'] ? 'selected' : '' ?>><?= htmlspecialchars($tech['tech_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <!-- Teacher Selector -->
                <select name="teacher" id="teacherSelect" class="toolbar-select auto-submit">
                    <?php foreach ($all_teachers as $tch): ?>
                        <option value="<?php echo (int)$tch['id']; ?>" <?php echo (int)$selected_teacher === (int)$tch['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($tch['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <!-- Logo Style Selector -->
            <select name="logo_type" id="logoTypeSelect" class="toolbar-select auto-submit" title="Switch Logo Format">
                <option value="long" <?php echo $logo_type === 'long' ? 'selected' : ''; ?>>Full Logo</option>
                <option value="small" <?php echo $logo_type === 'small' ? 'selected' : ''; ?>>Small Logo</option>
            </select>

            <button type="submit" class="toolbar-btn btn-back toolbar-btn-compact" title="Apply Filter">
                <i class="fas fa-filter"></i> Apply
            </button>
        </form>
    </div>

    <div class="toolbar-group">
        <span class="print-hint"><i class="fas fa-info-circle"></i> A4 Landscape</span>
        <button type="button" id="btnPrintSheet" class="toolbar-btn btn-print">
            <i class="fas fa-print"></i> Print / Save as PDF
        </button>
    </div>
</div>
