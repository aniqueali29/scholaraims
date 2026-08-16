<?php
/**
 * ScholarAIMS - Subjects Module: Subject List & Filter Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<div class="col-md-8">
    <div class="glass-panel h-100">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <h5 class="fw-bold mb-0 text-dark text-nowrap">Existing Subjects</h5>
            <div class="d-flex flex-wrap gap-2 flex-grow-1 flex-md-grow-0 justify-content-md-end">
                <select class="form-select flex-grow-1 w-auto form-select-sm rounded-pill border-0 bg-light fw-bold text-secondary js-filter-subjects" id="classFilter">
                    <option value="">All Classes</option>
                    <?php foreach ($all_classes as $c): ?>
                        <option value="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>> 
                            Class <?php echo htmlspecialchars($c); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select class="form-select flex-grow-1 w-auto form-select-sm rounded-pill border-0 bg-light fw-bold text-secondary js-filter-subjects" id="techFilter">
                    <option value=""><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Technologies'; ?></option>
                    <?php foreach ($all_technologies as $tech): ?>
                        <option value="<?php echo (int)$tech['id']; ?>" <?php echo (string)$technology_filter === (string)$tech['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($tech['tech_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select class="form-select flex-grow-1 w-auto form-select-sm rounded-pill border-0 bg-light fw-bold text-secondary js-filter-subjects" id="sectionFilter">
                    <option value="">All Sections</option>
                    <?php foreach ($all_sections as $s): ?>
                        <option value="<?php echo htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $section_filter === $s ? 'selected' : ''; ?>> 
                            Section <?php echo htmlspecialchars($s); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <?php if (empty($subjects)): ?>
            <div class="text-center py-5">
                <div class="mb-3"><i class="fas fa-book fa-4x opacity-10"></i></div>
                <h5 class="fw-bold">No subjects found</h5>
                <p class="text-muted small">Add a new subject to get started.</p>
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($subjects as $sub): 
                    $colors = ['primary', 'success', 'warning', 'info', 'danger', 'secondary'];
                    $colorIndex = abs(crc32($sub['subject_name'])) % count($colors);
                    $color = $colors[$colorIndex];
                ?>
                <div class="col-md-6">
                    <div class="subject-card">
                        <div class="subject-icon bg-<?php echo $color; ?> bg-opacity-10 text-<?php echo $color; ?> me-3">
                            <?php echo strtoupper(substr($sub['subject_name'], 0, 1)); ?>
                        </div>
                        <div class="flex-grow-1" style="min-width: 0;">
                            <h6 class="fw-bold text-dark mb-1 text-truncate" title="<?php echo htmlspecialchars($sub['subject_name']); ?>" style="font-size: 0.9rem;">
                                <?php echo htmlspecialchars($sub['subject_name']); ?>
                            </h6>
                            <div class="d-flex flex-wrap gap-1 mb-1">
                                <span class="badge-subject" style="background-color: #eff6ff; color: #2563eb; border: 1px solid #dbeafe;">
                                    Cls <?php echo htmlspecialchars($sub['class_name'] ?? 'N/A'); ?>
                                </span>
                                <?php if (!empty($sub['section'])): ?>
                                    <span class="badge-subject" style="background-color: #f0fdfa; color: #0d9488; border: 1px solid #ccfbf1;">
                                        Sec <?php echo htmlspecialchars($sub['section']); ?>
                                    </span>
                                <?php endif; ?>
                                <span class="badge-subject" style="background-color: <?php echo $sub['is_scheduled'] > 0 ? '#f0fdf4' : '#fff7ed'; ?>; color: <?php echo $sub['is_scheduled'] > 0 ? '#16a34a' : '#ea580c'; ?>; border: 1px solid <?php echo $sub['is_scheduled'] > 0 ? '#dcfce7' : '#ffedd5'; ?>;">
                                    <?php echo $sub['is_scheduled'] > 0 ? 'Sch.' : 'Unsch.'; ?>
                                </span>
                            </div>
                            <?php if (!empty($sub['tech_name'])): ?>
                                <div class="text-muted text-truncate" style="font-size: 0.65rem; font-weight: 500;">
                                    <i class="fas fa-microchip me-1 opacity-50"></i> <?php echo htmlspecialchars($sub['tech_name']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="ms-2 d-flex align-items-center gap-1 flex-shrink-0">
                            <button type="button"
                                class="btn-timetable"
                                title="View Timetable"
                                data-url="timetables.php?view=class&amp;class=<?php echo urlencode($sub['class_name']); ?>&amp;section=<?php echo urlencode($sub['section'] ?? ''); ?>&amp;technology=<?php echo (int)($sub['technology_id'] ?? 0); ?>">
                                <i class="fas fa-calendar-alt"></i>
                            </button>
                            <form method="POST" class="delete-subject-form mb-0">
                                <input type="hidden" name="action" value="delete_subject">
                                <input type="hidden" name="subject_id" value="<?php echo (int)$sub['id']; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                <button type="button" class="btn-delete-sub js-delete-subject" title="Delete Subject">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
