<?php
/**
 * ScholarAIMS - Subjects Module: Subject List & Filter Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<div class="<?php echo $can_manage_subjects ? 'col-md-8' : 'col-12'; ?>">
    <div class="glass-panel h-100">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <h5 class="fw-bold mb-0 text-dark text-nowrap">Existing Subjects</h5>
            <div class="d-flex flex-wrap gap-2 flex-grow-1 flex-md-grow-0 justify-content-md-end">
                <?php if ($can_manage_subjects): ?><button type="button" class="btn btn-sm btn-outline-primary rounded-pill" data-bs-toggle="modal" data-bs-target="#cloneSubjectsModal"><i class="fas fa-copy me-1"></i>Clone</button><?php endif; ?>
                <?php if ($can_manage_subjects): ?><button type="button" class="btn btn-sm btn-outline-primary rounded-pill" data-bs-toggle="modal" data-bs-target="#importSubjectsModal"><i class="fas fa-file-import me-1"></i>Import</button><?php endif; ?>
                <a class="btn btn-sm btn-outline-primary rounded-pill" href="<?php echo htmlspecialchars($subject_export_url, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-file-csv me-1"></i>Export</a>
                <input type="search" class="form-control form-control-sm rounded-pill border-0 bg-light" id="subjectSearch" value="<?php echo htmlspecialchars($search_filter, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Search subjects..." aria-label="Search subjects; press Enter to apply">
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
                <select class="form-select flex-grow-1 w-auto form-select-sm rounded-pill border-0 bg-light fw-bold text-secondary js-filter-subjects" id="archiveFilter">
                    <option value="active" <?php echo $archive_filter === 'active' ? 'selected' : ''; ?>>Active Subjects</option>
                    <option value="archived" <?php echo $archive_filter === 'archived' ? 'selected' : ''; ?>>Archived Subjects</option>
                </select>
                <?php if ($can_manage_subjects): ?>
                    <select class="form-select flex-grow-1 w-auto form-select-sm rounded-pill border-0 bg-light fw-bold text-secondary js-filter-subjects" id="teacherFilter" aria-label="Filter by assigned teacher">
                        <option value="">All Teachers</option>
                        <option value="unassigned" <?php echo $assigned_teacher_filter === -1 ? 'selected' : ''; ?>>Unassigned</option>
                        <?php foreach ($subject_teachers as $teacher): ?>
                            <option value="<?php echo (int)$teacher['id']; ?>" <?php echo $assigned_teacher_filter === (int)$teacher['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($teacher['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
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
                            <?php if (!empty($sub['code'])): ?>
                                <div class="text-primary text-uppercase mb-1" style="font-size: 0.65rem; font-weight: 700; letter-spacing: .04em;">
                                    <?php echo htmlspecialchars($sub['code']); ?>
                                </div>
                            <?php endif; ?>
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
                                <?php if (!empty($sub['subject_type'])): ?>
                                    <span class="badge-subject bg-light text-secondary border text-capitalize"><?php echo htmlspecialchars($sub['subject_type']); ?></span>
                                <?php endif; ?>
                                <?php if ($archive_filter === 'archived'): ?><span class="badge-subject bg-secondary text-white">Archived</span><?php endif; ?>
                            </div>
                            <?php if (!empty($sub['credit_hours']) || !empty($sub['weekly_periods'])): ?>
                                <div class="text-muted" style="font-size: 0.65rem; font-weight: 500;">
                                    <i class="fas fa-clock me-1 opacity-50"></i>
                                    <?php if (!empty($sub['credit_hours'])) echo (int)$sub['credit_hours'] . ' credit' . ((int)$sub['credit_hours'] === 1 ? '' : 's'); ?>
                                    <?php if (!empty($sub['credit_hours']) && !empty($sub['weekly_periods'])) echo ' · '; ?>
                                    <?php if (!empty($sub['weekly_periods'])) echo (int)$sub['weekly_periods'] . ' periods/week'; ?>
                                </div>
                            <?php endif; ?>
                            <?php $usage_count = (int)$sub['is_scheduled'] + (int)$sub['homework_usage'] + (int)$sub['performance_usage'] + (int)$sub['quiz_usage']; ?>
                            <?php if ($usage_count > 0): ?>
                                <div class="text-muted mt-1" style="font-size: 0.63rem;">
                                    <i class="fas fa-link me-1 opacity-50"></i><?php echo $usage_count; ?> linked academic record<?php echo $usage_count === 1 ? '' : 's'; ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($sub['tech_name'])): ?>
                                <div class="text-muted text-truncate" style="font-size: 0.65rem; font-weight: 500;">
                                    <i class="fas fa-microchip me-1 opacity-50"></i> <?php echo htmlspecialchars($sub['tech_name']); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($sub['teacher_name'])): ?><div class="text-muted" style="font-size: .65rem;"><i class="fas fa-chalkboard-teacher me-1 opacity-50"></i><?php echo htmlspecialchars($sub['teacher_name']); ?></div><?php endif; ?>
                        </div>
                        <div class="ms-2 d-flex align-items-center gap-1 flex-shrink-0">
                            <?php if ($archive_filter === 'archived' && $can_manage_subjects): ?>
                                <form method="POST" class="archive-subject-form mb-0" data-ajax-self>
                                    <input type="hidden" name="action" value="restore_subject">
                                    <input type="hidden" name="subject_id" value="<?php echo (int)$sub['id']; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="button" class="btn-timetable js-restore-subject" title="Restore Subject"><i class="fas fa-undo"></i></button>
                                </form>
                            <?php elseif ($archive_filter !== 'archived'): ?>
                            <?php if ($can_manage_subjects): ?>
                            <button type="button" class="btn-timetable js-edit-subject" title="Edit Subject"
                                data-subject-id="<?php echo (int)$sub['id']; ?>"
                                data-subject-name="<?php echo htmlspecialchars($sub['subject_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-subject-code="<?php echo htmlspecialchars($sub['code'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                data-subject-type="<?php echo htmlspecialchars($sub['subject_type'] ?? 'theory', ENT_QUOTES, 'UTF-8'); ?>"
                                data-credit-hours="<?php echo (int)($sub['credit_hours'] ?? 0); ?>"
                                data-weekly-periods="<?php echo (int)($sub['weekly_periods'] ?? 0); ?>"
                                data-teacher-id="<?php echo (int)($sub['teacher_id'] ?? 0); ?>">
                                <i class="fas fa-pen"></i>
                            </button>
                            <?php endif; ?>
                            <button type="button"
                                class="btn-timetable"
                                title="View Timetable"
                                data-url="timetables.php?view=class&amp;class=<?php echo urlencode($sub['class_name']); ?>&amp;section=<?php echo urlencode($sub['section'] ?? ''); ?>&amp;technology=<?php echo (int)($sub['technology_id'] ?? 0); ?>">
                                <i class="fas fa-calendar-alt"></i>
                            </button>
                            <?php if ($can_manage_subjects): ?>
                            <form method="POST" class="archive-subject-form mb-0" data-ajax-self>
                                <input type="hidden" name="action" value="archive_subject">
                                <input type="hidden" name="subject_id" value="<?php echo (int)$sub['id']; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                <button type="button" class="btn-delete-sub js-archive-subject" title="Archive Subject" data-usage-count="<?php echo $usage_count; ?>">
                                    <i class="fas fa-box-archive"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
