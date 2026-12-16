<?php
/**
 * ScholarAIMS - Subjects Module: Add Subject Modal
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<div class="modal fade subject-add-modal" id="addSubjectModal" tabindex="-1" aria-labelledby="addSubjectModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg subject-add-dialog">
        <form method="POST" class="modal-content js-add-subject-form" data-ajax-self>
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold" id="addSubjectModalTitle">Add Academic Subject</h5>
                    <p class="text-muted small mb-0">Map a catalog subject to a class and technology.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" name="action" value="add_subject">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                <div class="row g-3">
                    <div class="col-12">
                        <div class="d-flex align-items-center justify-content-between gap-3 mb-1">
                            <label class="form-label fw-semibold mb-0" for="catalogSubjectSelect">Catalog Subject</label>
                            <?php if ($can_manage_catalog): ?><button type="button" class="btn btn-link btn-sm p-0 js-open-catalog-modal"><i class="fas fa-plus me-1"></i>New catalog subject</button><?php endif; ?>
                        </div>
                        <select name="catalog_id" id="catalogSubjectSelect" class="form-select" required>
                            <option value="" selected disabled>Select a subject</option>
                            <?php foreach ($subject_catalog as $catalog_subject): ?>
                                <option value="<?php echo (int)$catalog_subject['id']; ?>"
                                    data-code="<?php echo htmlspecialchars((string)($catalog_subject['code'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                    data-type="<?php echo htmlspecialchars((string)$catalog_subject['subject_type'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-credits="<?php echo htmlspecialchars((string)($catalog_subject['credit_hours'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                    data-periods="<?php echo htmlspecialchars((string)($catalog_subject['weekly_periods'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($catalog_subject['subject_name']); ?><?php echo !empty($catalog_subject['code']) ? ' (' . htmlspecialchars($catalog_subject['code']) . ')' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php require __DIR__ . '/mapping_details.php'; ?>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Class Name</label>
                        <select name="class_name" class="form-select" required>
                            <option value="" selected disabled>Select Class</option>
                            <?php foreach ($all_classes as $c): ?>
                                <option value="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($c); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Section <span class="text-muted fw-normal">(Optional)</span></label>
                        <select name="section" id="sectionSelect" class="form-select">
                            <option value="">All sections</option>
                            <?php foreach ($all_sections as $s): ?>
                                <option data-classes="<?php echo htmlspecialchars(json_encode($section_classes[$s] ?? []), ENT_QUOTES); ?>" value="<?php echo htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($s); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'hidden' : ''; ?>>
                        <label class="form-label fw-semibold">Technology / Program</label>
                        <select class="form-select" name="technology_id" <?php echo $is_restricted_role ? 'required' : ''; ?>>
                            <?php if (!$is_restricted_role): ?>
                                <option value="">Common subject</option>
                            <?php endif; ?>
                            <?php foreach ($all_technologies as $tech): ?>
                                <option value="<?php echo (int)$tech['id']; ?>"><?php echo htmlspecialchars($tech['tech_name']); ?> (<?php echo htmlspecialchars($tech['dept_name']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($is_restricted_role && count($user_tech_ids) <= 1): ?>
                        <input type="hidden" name="technology_id" value="<?php echo (int)($user_tech_ids[0] ?? 0); ?>">
                    <?php endif; ?>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Assigned Teacher <span class="text-muted fw-normal">(Optional)</span></label>
                        <select name="teacher_id" class="form-select">
                            <option value="">Unassigned</option>
                            <?php foreach ($subject_teachers as $teacher): ?>
                                <option data-programs="<?php echo htmlspecialchars($teacher['programs'] ?? '', ENT_QUOTES); ?>" value="<?php echo (int)$teacher['id']; ?>"><?php echo htmlspecialchars($teacher['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="subject-schedule-note mt-4">
                    <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                    <span>New subjects are unscheduled. Add class times in Timetable when you’re ready.</span>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4">
                    <i class="fas fa-link me-1" aria-hidden="true"></i> Add Academic Subject
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($can_manage_catalog): ?>
<div class="modal fade subject-add-modal" id="addCatalogSubjectModal" tabindex="-1" aria-labelledby="addCatalogSubjectModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable subject-add-dialog">
        <form method="POST" class="modal-content js-add-catalog-subject-form" data-ajax-self>
            <div class="modal-header">
                <div><h5 class="modal-title fw-bold" id="addCatalogSubjectModalTitle">New Catalog Subject</h5><p class="text-muted small mb-0">Create one reusable definition for all technologies.</p></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="action" value="add_catalog_subject">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <div class="row g-3">
                    <div class="col-md-7"><label class="form-label fw-semibold">Subject Name</label><input type="text" name="subject_name" class="form-control" maxlength="100" required placeholder="e.g. Applied Mathematics"></div>
                    <div class="col-md-5"><label class="form-label fw-semibold">Subject Code <span class="text-muted fw-normal">(Optional)</span></label><input type="text" name="code" class="form-control text-uppercase" maxlength="20" pattern="[A-Za-z0-9 \/\-]+" placeholder="e.g. MATH 123"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold">Subject Type</label><select name="subject_type" class="form-select"><option value="theory">Theory</option><option value="practical">Practical</option><option value="both">Theory &amp; Practical</option></select></div>
                    <div class="col-md-4"><label class="form-label fw-semibold">Default Credit Hours</label><input type="number" name="credit_hours" class="form-control" min="1" max="20" step="1" placeholder="e.g. 3"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold">Default Weekly Periods</label><input type="number" name="weekly_periods" class="form-control" min="1" max="30" step="1" placeholder="e.g. 4"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary"><i class="fas fa-plus me-1"></i>Add to Catalog</button></div>
        </form>
    </div>
</div>
<?php endif; ?>
