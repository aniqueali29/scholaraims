<?php
/**
 * ScholarAIMS - Class Management: Registered Classes Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<div class="col-12">
    <!-- Sub-header -->
    <div class="panel-section-header d-flex align-items-center justify-content-between pb-2 border-bottom border-light-subtle">
        <div class="d-flex align-items-center gap-3">
            <div class="panel-section-icon" style="background: rgba(79, 70, 229, 0.08); color: #4f46e5;">
                <i class="fas fa-graduation-cap"></i>
            </div>
            <div>
                <h6 class="fw-800 text-dark mb-0" style="font-size: 1.05rem;">Class Section Map</h6>
                <div class="text-muted small" style="font-size: 0.74rem; line-height: 1.25; color: #64748b;">Each class with its recorded sections</div>
            </div>
        </div>
        <span class="dept-meta-pill">
            <i class="fas fa-chalkboard"></i>
            <span><?php echo count($classes); ?> Active</span>
        </span>
    </div>

    <?php if (empty($classes)): ?>
        <div class="text-center py-4">
            <div class="mb-2 text-muted" style="opacity: 0.3;"><i class="fas fa-folder-open fa-3x"></i></div>
            <h6 class="fw-bold text-secondary fs-6">No recorded classes yet.</h6>
            <p class="small text-muted mb-0">Classes are detected automatically from Students and Subjects.</p>
        </div>
    <?php else: ?>
        <div class="class-map-grid">
            <?php foreach ($classes as $c): ?>
                <?php
                    $mappedSections = $class_sections[$c] ?? [];
                    $yearNo = $class_meta[$c]['academic_year_no'] ?? null;
                ?>
                <div class="class-map-card">
                    <div class="class-map-head">
                        <div class="d-flex align-items-center class-map-title-row min-w-0">
                            <div class="class-item-avatar">
                                <i class="fas fa-layer-group"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="class-item-title text-truncate" title="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></div>
                                <div class="class-item-subtitle text-nowrap">
                                    <i class="fas fa-user-graduate opacity-60"></i>
                                    <span><?php echo (int)($class_student_counts[$c] ?? 0); ?> Students</span>
                                    <?php if ($yearNo): ?>
                                        <span class="mx-1">•</span>
                                        <span>Year <?php echo (int)$yearNo; ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="class-map-actions">
                            <button type="button" class="btn-action-dim class-add-section-btn js-btn-add-section" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>" title="Add Section">
                                <i class="fas fa-plus" style="font-size: 0.75rem;"></i>
                            </button>
                            <button type="button" class="btn-action-dim edit-btn js-btn-rename-class" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>" title="Rename Class">
                                <i class="fas fa-pencil-alt" style="font-size: 0.75rem;"></i>
                            </button>
                            <button type="button" class="btn-action-dim danger-btn js-btn-remove-class" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>" title="Remove Class">
                                <i class="fas fa-trash-alt" style="font-size: 0.75rem;"></i>
                            </button>
                        </div>
                    </div>
                    <?php if (empty($mappedSections)): ?>
                        <div class="class-map-empty">
                            <i class="fas fa-layer-group"></i>
                            <span>No sections recorded for this class</span>
                        </div>
                    <?php else: ?>
                        <div class="class-section-chip-grid">
                            <?php foreach ($mappedSections as $sectionInfo): ?>
                                <?php
                                    $sectionName = $sectionInfo['name'] ?? '';
                                    $sectionLabel = stripos($sectionName, 'section') === false ? 'Section ' . $sectionName : $sectionName;
                                ?>
                                <div class="class-section-chip">
                                    <div class="min-w-0">
                                        <div class="class-section-title" title="<?php echo htmlspecialchars($sectionLabel); ?>"><?php echo htmlspecialchars($sectionLabel); ?></div>
                                        <div class="class-item-subtitle text-nowrap">
                                            <i class="fas fa-user-graduate opacity-60"></i>
                                            <span><?php echo (int)($sectionInfo['student_count'] ?? 0); ?> Students</span>
                                        </div>
                                    </div>
                                    <div class="class-map-actions">
                                        <button type="button" class="btn-action-dim section-btn edit-btn js-btn-rename-section flex-shrink-0" data-section-name="<?php echo htmlspecialchars($sectionName, ENT_QUOTES, 'UTF-8'); ?>" title="Rename Section Across Classes">
                                            <i class="fas fa-pencil-alt" style="font-size: 0.75rem;"></i>
                                        </button>
                                        <button type="button" class="btn-action-dim danger-btn js-btn-remove-section flex-shrink-0" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>" data-section-name="<?php echo htmlspecialchars($sectionName, ENT_QUOTES, 'UTF-8'); ?>" title="Remove Section">
                                            <i class="fas fa-trash-alt" style="font-size: 0.75rem;"></i>
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
