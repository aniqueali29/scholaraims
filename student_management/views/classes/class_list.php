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
                        <div class="dropdown class-action-menu">
                            <button type="button" class="btn-action-dim" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" title="Class actions" aria-label="Actions for <?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-ellipsis-h"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end class-action-dropdown shadow-sm">
                                <li><button type="button" class="dropdown-item js-btn-manage-sections" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-users"></i>Manage Student Sections</button></li>
                                <?php if ($can_manage_global_classes): ?>
                                <li><button type="button" class="dropdown-item js-btn-add-section" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>" data-academic-year="<?php echo (int)($yearNo ?? 0); ?>"><i class="fas fa-plus"></i>Add Section</button></li>
                                <li><button type="button" class="dropdown-item js-btn-rename-class" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-pencil-alt"></i>Rename Class</button></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><button type="button" class="dropdown-item text-danger js-btn-remove-class" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-trash-alt"></i>Remove Class</button></li>
                                <?php endif; ?>
                            </ul>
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
                                    <?php if ($can_manage_global_classes): ?><div class="dropdown class-action-menu">
                                        <button type="button" class="btn-action-dim" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" title="Section actions" aria-label="Actions for <?php echo htmlspecialchars($sectionLabel, ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="fas fa-ellipsis-h"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end class-action-dropdown shadow-sm">
                                            <li><button type="button" class="dropdown-item js-btn-rename-section" data-section-name="<?php echo htmlspecialchars($sectionName, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-pencil-alt"></i>Rename Section</button></li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li><button type="button" class="dropdown-item text-danger js-btn-remove-section" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>" data-section-name="<?php echo htmlspecialchars($sectionName, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-trash-alt"></i>Remove Section</button></li>
                                        </ul>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
