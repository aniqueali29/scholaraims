<?php
/** ScholarAIMS - Subjects Module: Subject List & Filter Partial */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}

$subject_groups = [];
foreach ($subjects as $subject) {
    $identity = !empty($subject['catalog_id']) ? 'catalog-' . $subject['catalog_id'] : 'legacy-' . $subject['id'];
    $subject_groups[$identity][] = $subject;
}

$typeLabel = static fn($type) => $type === 'both' ? 'Theory + Practical' : ucfirst((string)$type);
$active_filter_count = 0;
foreach ([$class_filter, $section_filter, $technology_filter, $search_filter] as $filterValue) {
    if ($filterValue !== '' && $filterValue !== 0) $active_filter_count++;
}
if ($archive_filter === 'archived') $active_filter_count++;
if ($can_manage_subjects && $assigned_teacher_filter !== 0) $active_filter_count++;
$csrf_token = htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8');
$subject_edit_attributes = static function (array $sub): string {
    $attributes = [
        'data-subject-id' => (int)$sub['id'],
        'data-catalog-id' => (int)($sub['catalog_id'] ?? 0),
        'data-subject-name' => $sub['subject_name'],
        'data-subject-code' => $sub['code'] ?? '',
        'data-subject-type' => $sub['subject_type'] ?? 'theory',
        'data-credit-hours' => (int)($sub['credit_hours'] ?? 0),
        'data-weekly-periods' => (int)($sub['weekly_periods'] ?? 0),
        'data-teacher-id' => (int)($sub['teacher_id'] ?? 0),
        'data-section' => $sub['section'] ?? '',
        'data-class-name' => $sub['class_name'] ?? '',
        'data-technology-name' => $sub['tech_name'] ?? '',
        'data-technology-id' => (int)($sub['technology_id'] ?? 0),
    ];
    $html = '';
    foreach ($attributes as $name => $value) {
        $html .= ' ' . $name . '="' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '"';
    }
    return $html;
};
?>
<div class="col-12">
    <div class="glass-panel h-100">
        <div class="subject-list-toolbar mb-4">
            <div class="subject-list-header">
                <div>
                    <h5 class="fw-bold mb-1 text-dark">Existing Subjects</h5>
                    <p class="subject-list-count mb-0"><?php echo count($subject_groups); ?> subject<?php echo count($subject_groups) === 1 ? '' : 's'; ?> <span aria-hidden="true">&middot;</span> <?php echo count($subjects); ?> academic mapping<?php echo count($subjects) === 1 ? '' : 's'; ?></p>
                </div>
            </div>

            <div class="subject-search-wrap"><i class="fas fa-search" aria-hidden="true"></i><input type="search" class="form-control" id="subjectSearch" value="<?php echo htmlspecialchars($search_filter, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Search subjects by name or code..." aria-label="Search subjects; press Enter to apply"></div>

            <div class="subject-filter-grid">
                <select class="form-select js-filter-subjects" id="classFilter" aria-label="Filter by class">
                    <option value="">All Classes</option>
                    <?php foreach ($all_classes as $c): ?><option value="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>>Class <?php echo htmlspecialchars($c); ?></option><?php endforeach; ?>
                </select>
                <select class="form-select js-filter-subjects" id="techFilter" aria-label="Filter by technology">
                    <option value=""><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Technologies'; ?></option>
                    <?php foreach ($all_technologies as $tech): ?><option value="<?php echo (int)$tech['id']; ?>" <?php echo (string)$technology_filter === (string)$tech['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($tech['tech_name']); ?></option><?php endforeach; ?>
                </select>
                <select class="form-select js-filter-subjects" id="sectionFilter" aria-label="Filter by section">
                    <option value="">All Sections</option>
                    <?php foreach ($filter_sections as $s): ?><option value="<?php echo htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $section_filter === $s ? 'selected' : ''; ?>>Section <?php echo htmlspecialchars($s); ?></option><?php endforeach; ?>
                </select>
                <select class="form-select js-filter-subjects" id="archiveFilter" aria-label="Filter by subject status"><option value="active" <?php echo $archive_filter === 'active' ? 'selected' : ''; ?>>Active Subjects</option><option value="archived" <?php echo $archive_filter === 'archived' ? 'selected' : ''; ?>>Archived Subjects</option></select>
                <?php if ($can_manage_subjects): ?>
                    <select class="form-select js-filter-subjects" id="teacherFilter" aria-label="Filter by assigned teacher">
                        <option value="">All Teachers</option><option value="unassigned" <?php echo $assigned_teacher_filter === -1 ? 'selected' : ''; ?>>Unassigned</option>
                        <?php foreach ($subject_teachers as $teacher): ?><option value="<?php echo (int)$teacher['id']; ?>" <?php echo $assigned_teacher_filter === (int)$teacher['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($teacher['name']); ?></option><?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>

            <div class="subject-results-bar">
                <div class="subject-results-copy"><strong><?php echo count($subjects); ?></strong> mapping<?php echo count($subjects) === 1 ? '' : 's'; ?> shown <?php if ($active_filter_count > 0): ?><span class="subject-filter-indicator"><?php echo $active_filter_count; ?> filter<?php echo $active_filter_count === 1 ? '' : 's'; ?> active</span><?php endif; ?></div>
                <div class="subject-results-actions">
                    <?php if ($active_filter_count > 0): ?><button type="button" class="btn btn-sm btn-link js-clear-subject-filters" data-url="subjects.php">Clear filters</button><?php endif; ?>
                    <div class="subject-view-toggle" role="group" aria-label="Subject display"><button type="button" class="subject-view-btn is-active" data-subject-view="grid" title="Grid view" aria-label="Grid view" aria-pressed="true"><i class="fas fa-table-cells-large"></i></button><button type="button" class="subject-view-btn" data-subject-view="list" title="List view" aria-label="List view" aria-pressed="false"><i class="fas fa-list"></i></button></div>
                </div>
            </div>
        </div>

        <?php if (empty($subjects)): ?>
            <div class="subject-empty-state"><i class="fas fa-book-open" aria-hidden="true"></i><h5>No subjects found</h5><p>Adjust the filters or add a subject.</p><?php if ($active_filter_count > 0): ?><button type="button" class="btn btn-outline-primary js-clear-subject-filters" data-url="subjects.php">Clear filters</button><?php endif; ?></div>
        <?php else: ?>
            <div class="subjects-list-grid" id="subjectsListGrid">
                <?php foreach ($subject_groups as $groupKey => $mappings):
                    $primary = $mappings[0];
                    $mappingCount = count($mappings);
                    $colors = ['primary', 'success', 'warning', 'info', 'danger', 'secondary'];
                    $color = $colors[abs(crc32((string)$primary['subject_name'])) % count($colors)];
                    $collapseId = 'subject-mappings-' . substr(hash('sha256', $groupKey), 0, 12);
                    $scheduledCount = count(array_filter($mappings, static fn($item) => !empty($item['schedule']['complete'])));
                    $teacherCount = count(array_filter($mappings, static fn($item) => (int)($item['teacher_id'] ?? 0) > 0));
                    $technologyNames = array_values(array_unique(array_filter(array_map(static fn($item) => trim((string)($item['tech_name'] ?? '')), $mappings))));
                ?>
                    <article class="subject-group-card<?php echo $mappingCount > 1 ? ' has-mappings' : ''; ?>">
                        <div class="subject-group-main">
                            <div class="subject-icon bg-<?php echo $color; ?> bg-opacity-10 text-<?php echo $color; ?>"><?php echo htmlspecialchars(strtoupper(substr((string)$primary['subject_name'], 0, 1))); ?></div>
                            <div class="subject-group-content">
                                <div class="subject-title-row"><h6 title="<?php echo htmlspecialchars($primary['subject_name']); ?>"><?php echo htmlspecialchars($primary['subject_name']); ?></h6><?php if ($mappingCount === 1 && !empty($primary['code'])): ?><span class="subject-code"><?php echo htmlspecialchars($primary['code']); ?></span><?php endif; ?></div>
                                <?php if ($mappingCount === 1): $sub = $primary; $usage_count = (int)$sub['is_scheduled'] + (int)$sub['homework_usage'] + (int)$sub['performance_usage'] + (int)$sub['quiz_usage']; ?>
                                    <div class="subject-scope-badges"><span class="subject-scope subject-scope-class">Class <?php echo htmlspecialchars($sub['class_name'] ?? 'N/A'); ?></span><?php if (!empty($sub['section'])): ?><span class="subject-scope subject-scope-section">Section <?php echo htmlspecialchars($sub['section']); ?></span><?php endif; ?><span class="subject-scope <?php echo $sub['schedule']['complete'] ? 'subject-scope-scheduled' : 'subject-scope-unscheduled'; ?>"><?php echo htmlspecialchars($sub['schedule']['label']); ?></span><?php if ($archive_filter === 'archived'): ?><span class="subject-scope subject-scope-archived">Archived</span><?php endif; ?></div>
                                    <div class="subject-meta-line"><?php if (!empty($sub['tech_name'])): ?><span><i class="fas fa-microchip"></i><?php echo htmlspecialchars($sub['tech_name']); ?></span><?php endif; ?><span><i class="fas fa-person-chalkboard"></i><?php echo !empty($sub['teacher_name']) ? htmlspecialchars($sub['teacher_name']) : 'Teacher unassigned'; ?></span><?php if (!empty($sub['subject_type'])): ?><span class="subject-type"><i class="fas fa-flask"></i><?php echo htmlspecialchars($typeLabel($sub['subject_type'])); ?></span><?php endif; ?><?php if (!empty($sub['credit_hours']) || !empty($sub['weekly_periods'])): ?><span><i class="fas fa-clock"></i><?php if (!empty($sub['credit_hours'])) echo (int)$sub['credit_hours'] . ' credit' . ((int)$sub['credit_hours'] === 1 ? '' : 's'); ?><?php if (!empty($sub['credit_hours']) && !empty($sub['weekly_periods'])) echo ' · '; ?><?php if (!empty($sub['weekly_periods'])) echo (int)$sub['weekly_periods'] . ' periods/week'; ?></span><?php endif; ?><?php if ($usage_count > 0): ?><span><i class="fas fa-link"></i><?php echo $usage_count; ?> linked record<?php echo $usage_count === 1 ? '' : 's'; ?></span><?php endif; ?></div>
                                <?php else: ?>
                                    <div class="subject-scope-badges"><span class="subject-scope subject-scope-mappings"><?php echo $mappingCount; ?> mappings</span><span class="subject-scope <?php echo $scheduledCount === $mappingCount ? 'subject-scope-scheduled' : 'subject-scope-unscheduled'; ?>"><?php echo $scheduledCount; ?> of <?php echo $mappingCount; ?> scheduled</span></div>
                                    <div class="subject-meta-line"><?php if ($technologyNames): ?><span><i class="fas fa-microchip"></i><?php echo htmlspecialchars(implode(', ', array_slice($technologyNames, 0, 2))); ?><?php echo count($technologyNames) > 2 ? ' +' . (count($technologyNames) - 2) : ''; ?></span><?php endif; ?><span><i class="fas fa-person-chalkboard"></i><?php echo $teacherCount; ?> of <?php echo $mappingCount; ?> assigned</span></div>
                                <?php endif; ?>
                            </div>

                            <?php if ($mappingCount > 1): ?>
                                <button class="subject-mappings-toggle collapsed" aria-label="Toggle mappings for <?php echo htmlspecialchars($primary['subject_name'], ENT_QUOTES); ?>" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo $collapseId; ?>" aria-expanded="false" aria-controls="<?php echo $collapseId; ?>"><span>Mappings</span><i class="fas fa-chevron-down" aria-hidden="true"></i></button>
                            <?php else: $sub = $primary; $usage_count = (int)$sub['is_scheduled'] + (int)$sub['homework_usage'] + (int)$sub['performance_usage'] + (int)$sub['quiz_usage']; ?>
                                <div class="dropdown subject-actions-dropdown">
                                    <button class="subject-menu-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions for <?php echo htmlspecialchars($sub['subject_name'], ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-ellipsis-vertical"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <?php if ($archive_filter === 'archived' && $can_manage_subjects): ?>
                                            <li><form method="POST" class="archive-subject-form" data-ajax-self><input type="hidden" name="action" value="restore_subject"><input type="hidden" name="subject_id" value="<?php echo (int)$sub['id']; ?>"><input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>"><button type="button" class="dropdown-item js-restore-subject"><i class="fas fa-undo"></i>Restore subject</button></form></li>
                                        <?php elseif ($archive_filter !== 'archived'): ?>
                                            <?php if ($can_manage_subjects): ?><li><button type="button" class="dropdown-item js-edit-subject"<?php echo $subject_edit_attributes($sub); ?>><i class="fas fa-pen"></i>Edit subject</button></li><?php endif; ?>
                                            <li><button type="button" class="dropdown-item js-view-timetable" data-url="timetables.php?view=class&amp;class=<?php echo urlencode($sub['class_name']); ?>&amp;section=<?php echo urlencode(($sub['section'] ?? '') !== '' ? $sub['section'] : $section_filter); ?>&amp;technology=<?php echo (int)($sub['technology_id'] ?? 0); ?>"><i class="fas fa-calendar-alt"></i>View timetable</button></li>
                                            <?php if ($can_manage_subjects): ?><li><hr class="dropdown-divider"></li><li><form method="POST" class="archive-subject-form" data-ajax-self><input type="hidden" name="action" value="archive_subject"><input type="hidden" name="subject_id" value="<?php echo (int)$sub['id']; ?>"><input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>"><button type="button" class="dropdown-item text-danger js-archive-subject" data-usage-count="<?php echo $usage_count; ?>"><i class="fas fa-box-archive"></i>Archive subject</button></form></li><?php endif; ?>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($mappingCount > 1): ?>
                            <div class="collapse subject-mappings" id="<?php echo $collapseId; ?>">
                                <?php foreach ($mappings as $sub): $usage_count = (int)$sub['is_scheduled'] + (int)$sub['homework_usage'] + (int)$sub['performance_usage'] + (int)$sub['quiz_usage']; ?>
                                    <div class="subject-mapping-row">
                                        <div class="subject-mapping-scope"><strong><?php if (!empty($sub['code'])) echo htmlspecialchars($sub['code']) . ' · '; ?><?php echo htmlspecialchars($sub['class_name'] ?? 'N/A'); ?><?php echo !empty($sub['section']) ? ' / Section ' . htmlspecialchars($sub['section']) : ''; ?></strong><span><?php echo !empty($sub['tech_name']) ? htmlspecialchars($sub['tech_name']) : 'Common subject'; ?> &middot; <?php echo !empty($sub['teacher_name']) ? htmlspecialchars($sub['teacher_name']) : 'Teacher unassigned'; ?><?php if (!empty($sub['subject_type'])): ?> &middot; <?php echo htmlspecialchars($typeLabel($sub['subject_type'])); ?><?php endif; ?></span>
                                            <span><?php echo !empty($sub['credit_hours']) ? (int)$sub['credit_hours'] . ' credits' : 'Credits unset'; ?> · <?php echo !empty($sub['weekly_periods']) ? (int)$sub['weekly_periods'] . ' periods/week' : 'Weekly target unset'; ?></span>
                                        </div>
                                        <span class="subject-scope <?php echo $sub['schedule']['complete'] ? 'subject-scope-scheduled' : 'subject-scope-unscheduled'; ?>"><?php echo htmlspecialchars($sub['schedule']['label']); ?></span>
                                        <div class="dropdown subject-actions-dropdown">
                                            <button class="subject-menu-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions for <?php echo htmlspecialchars($sub['subject_name'], ENT_QUOTES, 'UTF-8'); ?> mapping"><i class="fas fa-ellipsis-vertical"></i></button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <?php if ($archive_filter === 'archived' && $can_manage_subjects): ?>
                                                    <li><form method="POST" class="archive-subject-form" data-ajax-self><input type="hidden" name="action" value="restore_subject"><input type="hidden" name="subject_id" value="<?php echo (int)$sub['id']; ?>"><input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>"><button type="button" class="dropdown-item js-restore-subject"><i class="fas fa-undo"></i>Restore mapping</button></form></li>
                                                <?php elseif ($archive_filter !== 'archived'): ?>
                                                    <?php if ($can_manage_subjects): ?><li><button type="button" class="dropdown-item js-edit-subject"<?php echo $subject_edit_attributes($sub); ?>><i class="fas fa-pen"></i>Edit mapping</button></li><?php endif; ?>
                                                    <li><button type="button" class="dropdown-item js-view-timetable" data-url="timetables.php?view=class&amp;class=<?php echo urlencode($sub['class_name']); ?>&amp;section=<?php echo urlencode(($sub['section'] ?? '') !== '' ? $sub['section'] : $section_filter); ?>&amp;technology=<?php echo (int)($sub['technology_id'] ?? 0); ?>"><i class="fas fa-calendar-alt"></i>View timetable</button></li>
                                                    <?php if ($can_manage_subjects): ?><li><hr class="dropdown-divider"></li><li><form method="POST" class="archive-subject-form" data-ajax-self><input type="hidden" name="action" value="archive_subject"><input type="hidden" name="subject_id" value="<?php echo (int)$sub['id']; ?>"><input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>"><button type="button" class="dropdown-item text-danger js-archive-subject" data-usage-count="<?php echo $usage_count; ?>"><i class="fas fa-box-archive"></i>Archive mapping</button></form></li><?php endif; ?>
                                                <?php endif; ?>
                                            </ul>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
