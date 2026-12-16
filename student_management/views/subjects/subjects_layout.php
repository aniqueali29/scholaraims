<?php
/**
 * ScholarAIMS - Subjects Module Layout Shell Partial - Step 46 Deconstruction
 * 
 * ScholarAIMS Enterprise Architecture
 * Preserves all document wrappers, navbar inclusions, stylesheets, toast scripts, form/list sub-partials, and JS script tags.
 */
require_once __DIR__ . '/../layout/page_header.php';
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Subjects - Students Portal</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/email_center.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>-subjects4">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<?php if ($isAjax): ?>
<!-- External Module Stylesheets -->
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/email_center.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>-subjects4">
<?php endif; ?>

<div class="sa-module-page subjects-page-wrap">
    <?php
    ob_start();
    ?>
    <div class="subject-page-actions">
        <?php if ($can_manage_subjects): ?>
            <button type="button" class="btn btn-primary rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#addSubjectModal">
                <i class="fas fa-plus me-2" aria-hidden="true"></i>Add Subject
            </button>
        <?php endif; ?>
        <div class="dropdown">
            <button type="button" class="btn btn-outline-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm dropdown-toggle sa-btn-export" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fas fa-file-export me-2" aria-hidden="true"></i>Import / Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu" style="min-width: 220px;">
                <?php if ($can_manage_subjects): ?>
                    <li>
                        <button type="button" class="dropdown-item py-2" data-bs-toggle="modal" data-bs-target="#importSubjectsModal">
                            <i class="fas fa-file-import me-2 text-primary" aria-hidden="true"></i>Import Subjects
                        </button>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                <?php endif; ?>
                <li>
                    <a class="dropdown-item py-2" download="subjects.csv" href="<?php echo htmlspecialchars($subject_export_url, ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="fas fa-filter me-2 text-success" aria-hidden="true"></i>Export Current View
                    </a>
                </li>
            </ul>
        </div>
    </div>
    <?php
    $subjectsHeaderActions = ob_get_clean();
    renderPageHeader([
        'icon' => 'fas fa-book',
        'title' => 'Academic Subjects',
        'subtitle' => 'Mappings apply across sessions. Counts reflect current filters and scheduling reflects the selected session.',
        'actions' => $subjectsHeaderActions,
    ]);
    ?>

    <section class="ec-metrics" id="subjects-stats-container" aria-label="Subject statistics">
        <div class="ec-metric kpi-total">
            <div class="ec-kpi-icon-box"><i class="fas fa-book" aria-hidden="true"></i></div>
            <div><strong><?php echo (int)$subject_catalog_total; ?></strong><span>Catalog Subjects</span></div>
        </div>
        <div class="ec-metric kpi-sent">
            <div class="ec-kpi-icon-box"><i class="fas fa-calendar-check" aria-hidden="true"></i></div>
            <div><strong><?php echo (int)$subject_stats['total']; ?></strong><span>Academic Mappings</span></div>
        </div>
        <div class="ec-metric kpi-info">
            <div class="ec-kpi-icon-box"><i class="fas fa-person-chalkboard" aria-hidden="true"></i></div>
            <div><strong><?php echo (int)$subject_stats['assigned']; ?></strong><span>Mappings with a teacher</span></div>
        </div>
        <div class="ec-metric kpi-queued">
            <div class="ec-kpi-icon-box"><i class="fas fa-calendar-xmark" aria-hidden="true"></i></div>
            <div><strong><?php echo (int)$subject_stats['unscheduled']; ?></strong><span>Schedule needs review</span></div>
        </div>
    </section>

    <?php if (!empty($message)): ?>
        <script nonce="<?php echo CSP_NONCE; ?>">
            (function() {
                const msg = <?php echo json_encode($message); ?>;
                const type = "<?php echo $messageType === 'success' ? 'success' : 'danger'; ?>";
                if (typeof window.showToast === 'function') {
                    window.showToast(msg, type);
                }
            })();
        </script>
    <?php endif; ?>

    <div class="row gy-4 gx-0">
        <?php include(__DIR__ . '/list.php'); ?>
    </div>


</div>

<?php if ($can_manage_subjects): ?>
<?php include(__DIR__ . '/form.php'); ?>

<div class="modal fade" id="importSubjectsModal" tabindex="-1" aria-labelledby="importSubjectsModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content js-import-subject-form" method="post" action="subjects.php" enctype="multipart/form-data" data-ajax-self>
            <div class="modal-header">
                <span class="subject-import-icon"><i class="fas fa-file-csv" aria-hidden="true"></i></span>
                <div><h5 class="modal-title fw-bold" id="importSubjectsModalTitle">Import Subjects</h5>
                    <div class="small text-muted" data-import-step>Step 1 of 2 · Choose a file to review</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="action" value="preview_subjects"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <div data-import-upload>
                <div class="subject-import-file">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <label class="fw-semibold mb-0" for="subjectsCsvFile">CSV file</label>
                        <a class="small fw-semibold" download="subjects-template.csv" href="<?php echo htmlspecialchars($subject_template_url, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-download me-1" aria-hidden="true"></i>Download CSV template</a>
                    </div>
                    <input class="form-control" id="subjectsCsvFile" type="file" name="subjects_csv" accept=".csv,text/csv" aria-describedby="subjectCsvLimits" required>
                    <div class="small text-muted mt-2" id="subjectCsvLimits">UTF-8 CSV &middot; Maximum 2 MB and 500 rows</div>
                </div>
                <div class="mt-3 small">
                    <strong>One row per mapping</strong>
                    <p class="mb-2 mt-1">Subject and Class are required. Use an existing class and program. Mappings apply to all sessions. Scanning does not save changes.</p>
                    <details><summary class="text-primary fw-semibold">Column guide</summary>
                        <ul class="mt-2 mb-0 ps-3">
                            <li>Code accepts up to 20 letters, digits, spaces, hyphens and slashes, e.g. GEN 111 or TTQ-111 / CIVIC-111.</li>
                            <li>Program Code takes priority over Program. Teacher Email must identify an active teacher assigned to the selected program.</li>
                            <li>Use theory, practical or both. Credit Hours range from 1 to 20 and Weekly Periods from 1 to 30.</li>
                            <li>Blank teaching fields keep saved values. A blank section applies to all sections. Updates apply only to the matching subject, program, class and section.</li>
                        </ul>
                    </details>
                </div>
                </div>
                <div class="small d-none" data-subject-import-result role="status" aria-live="polite" tabindex="-1"></div>
                <div data-import-preview hidden>
                    <div class="subject-review-counts" aria-label="Filter rows by status" role="group"></div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 my-3">
                        <input type="search" class="form-control form-control-sm" data-import-search placeholder="Search subject, code, class or program" aria-label="Search preview">
                        <span class="small text-muted" data-import-shown aria-live="polite"></span>
                    </div>
                    <div class="subject-review-table" tabindex="0" aria-label="Scanned mappings">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Row</th><th>Subject / Code</th><th>Class / Program</th><th>Teaching details</th><th>Review</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <label class="mt-3 small" data-warning-choice><input type="checkbox" name="apply_mapping_updates" value="1" class="form-check-input me-2">Approve all review rows, including separate similar names and listed teacher changes. Blank teacher cells preserve assignments.</label>
                    <p data-import-help class="text-muted small mt-2 mb-0">Filters only change the preview. Duplicates and errors are always skipped.</p>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-link me-auto" data-import-back hidden>Change file</button><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary rounded-pill px-4">Scan &amp; Preview</button></div>
        </form>
    </div>
</div>

<div class="modal fade subject-add-modal" id="editSubjectModal" tabindex="-1" aria-labelledby="editSubjectModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg subject-add-dialog">
        <form class="modal-content js-edit-subject-form" data-ajax-self>
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold" id="editSubjectModalTitle">Edit Academic Subject</h5>
                    <p class="text-muted small mb-0" id="editSubjectScope">Academic mapping</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="action" value="update_subject">
                <input type="hidden" name="subject_id" id="editSubjectId">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <div class="row g-3">
                    <div class="col-12"><div class="d-flex align-items-center justify-content-between gap-3 mb-1"><label class="form-label fw-semibold mb-0" for="editCatalogSubjectSelect">Catalog Subject</label><?php if ($can_manage_catalog): ?><button type="button" class="btn btn-link btn-sm p-0 js-open-catalog-modal"><i class="fas fa-plus me-1"></i>New catalog subject</button><?php endif; ?></div><select name="catalog_id" id="editCatalogSubjectSelect" class="form-select" required><option value="" disabled>Select a subject</option><?php foreach ($subject_catalog as $catalog_subject): ?><option value="<?php echo (int)$catalog_subject['id']; ?>"
                        data-code="<?php echo htmlspecialchars($catalog_subject['code'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        data-type="<?php echo htmlspecialchars($catalog_subject['subject_type'], ENT_QUOTES, 'UTF-8'); ?>"
                        data-credits="<?php echo (int)$catalog_subject['credit_hours']; ?>"
                        data-periods="<?php echo (int)$catalog_subject['weekly_periods']; ?>"><?php echo htmlspecialchars($catalog_subject['subject_name']); ?><?php echo !empty($catalog_subject['code']) ? ' (' . htmlspecialchars($catalog_subject['code']) . ')' : ''; ?></option><?php endforeach; ?></select></div>
                    <?php require __DIR__ . '/mapping_details.php'; ?>
                    <div class="col-md-6"><label class="form-label fw-semibold" for="editSubjectClass">Class Name</label><select name="class_name" id="editSubjectClass" class="form-select" required><option value="" disabled>Select Class</option><?php foreach ($all_classes as $class): ?><option value="<?php echo htmlspecialchars($class, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($class); ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-6"><label class="form-label fw-semibold">Section <span class="text-muted fw-normal">(Optional)</span></label><select class="form-select" name="section" id="editSubjectSection"><option value="">All sections</option><?php foreach ($all_sections as $section): ?><option data-classes="<?php echo htmlspecialchars(json_encode($section_classes[$section] ?? []), ENT_QUOTES); ?>" value="<?php echo htmlspecialchars($section, ENT_QUOTES, 'UTF-8'); ?>">Section <?php echo htmlspecialchars($section); ?></option><?php endforeach; ?></select></div>
                    <div class="col-12" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'hidden' : ''; ?>><label class="form-label fw-semibold" for="editSubjectTechnology">Technology / Program</label><select class="form-select" name="technology_id" id="editSubjectTechnology" <?php echo $is_restricted_role ? 'required' : ''; ?>><?php if (!$is_restricted_role): ?><option value="">Common subject</option><?php endif; ?><?php foreach ($all_technologies as $technology): ?><option value="<?php echo (int)$technology['id']; ?>"><?php echo htmlspecialchars($technology['tech_name']); ?> (<?php echo htmlspecialchars($technology['dept_name']); ?>)</option><?php endforeach; ?></select></div>
                    <?php if ($is_restricted_role && count($user_tech_ids) <= 1): ?><input type="hidden" name="technology_id" value="<?php echo (int)($user_tech_ids[0] ?? 0); ?>"><?php endif; ?>
                    <div class="col-12"><label class="form-label fw-semibold">Assigned Teacher</label><select class="form-select" name="teacher_id" id="editSubjectTeacher"><option value="">Unassigned</option><?php foreach ($subject_teachers as $teacher): ?><option data-programs="<?php echo htmlspecialchars($teacher['programs'] ?? '', ENT_QUOTES); ?>" value="<?php echo (int)$teacher['id']; ?>"><?php echo htmlspecialchars($teacher['name']); ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="subject-schedule-note mt-4"><i class="fas fa-calendar-check" aria-hidden="true"></i><span>Class, section, or technology can change only after linked timetable slots are moved or removed.</span></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary px-4">Save Changes</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Module JavaScript Asset -->
<script src="assets/js/subjects.js?v=<?php echo getAssetVersion(); ?>-subjects4" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
