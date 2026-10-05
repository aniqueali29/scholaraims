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
    <link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<?php if ($isAjax): ?>
<!-- External Module Stylesheets -->
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/email_center.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page subjects-page-wrap">
    <?php
    ob_start();
    ?>
    <div class="subject-page-actions">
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
                    <a class="dropdown-item py-2" href="<?php echo htmlspecialchars($subject_export_url, ENT_QUOTES, 'UTF-8'); ?>">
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
        'subtitle' => 'Global Configuration: Applies to all academic sessions',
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
            <div><strong><?php echo (int)$subject_stats['assigned']; ?></strong><span>Teacher Assigned</span></div>
        </div>
        <div class="ec-metric kpi-queued">
            <div class="ec-kpi-icon-box"><i class="fas fa-calendar-xmark" aria-hidden="true"></i></div>
            <div><strong><?php echo (int)$subject_stats['unscheduled']; ?></strong><span>Needs Scheduling</span></div>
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

    <div class="row g-4">
        <?php include(__DIR__ . '/list.php'); ?>
    </div>

    <?php if ($can_manage_subjects): ?>
        <button type="button" class="floating-add-btn shadow-lg" data-bs-toggle="modal" data-bs-target="#addSubjectModal" title="Add Subject" aria-label="Add Subject">
            <i class="fas fa-plus" aria-hidden="true"></i>
        </button>
    <?php endif; ?>
</div>

<?php if ($can_manage_subjects): ?>
<?php include(__DIR__ . '/form.php'); ?>

<div class="modal fade" id="importSubjectsModal" tabindex="-1" aria-labelledby="importSubjectsModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content js-import-subject-form" enctype="multipart/form-data" data-ajax-self>
            <div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold" id="importSubjectsModalTitle">Import Subjects</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="import_subjects"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <label class="form-label fw-bold" for="subjectsCsvFile">CSV file</label><input class="form-control" id="subjectsCsvFile" type="file" name="subjects_csv" accept=".csv,text/csv" required>
                <div class="small text-muted mt-2">Subjects already apply to every academic session, so do not import them again for a new session. Use CSV only for backup or bulk setup. Maximum 2 MB and 500 rows.</div>
            </div>
            <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Import Subjects</button></div>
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
                    <div class="col-12"><div class="d-flex align-items-center justify-content-between gap-3 mb-1"><label class="form-label fw-semibold mb-0" for="editCatalogSubjectSelect">Catalog Subject</label><?php if ($can_manage_catalog): ?><button type="button" class="btn btn-link btn-sm p-0 js-open-catalog-modal"><i class="fas fa-plus me-1"></i>New catalog subject</button><?php endif; ?></div><select name="catalog_id" id="editCatalogSubjectSelect" class="form-select" required><option value="" disabled>Select a subject</option><?php foreach ($subject_catalog as $catalog_subject): ?><option value="<?php echo (int)$catalog_subject['id']; ?>"><?php echo htmlspecialchars($catalog_subject['subject_name']); ?><?php echo !empty($catalog_subject['code']) ? ' (' . htmlspecialchars($catalog_subject['code']) . ')' : ''; ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-6"><label class="form-label fw-semibold" for="editSubjectClass">Class Name</label><select name="class_name" id="editSubjectClass" class="form-select" required><option value="" disabled>Select Class</option><?php foreach ($all_classes as $class): ?><option value="<?php echo htmlspecialchars($class, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($class); ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-6"><label class="form-label fw-semibold">Section <span class="text-muted fw-normal">(Optional)</span></label><select class="form-select" name="section" id="editSubjectSection"><option value="">No Section</option><?php foreach ($all_sections as $section): ?><option value="<?php echo htmlspecialchars($section, ENT_QUOTES, 'UTF-8'); ?>">Section <?php echo htmlspecialchars($section); ?></option><?php endforeach; ?></select></div>
                    <div class="col-12" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'hidden' : ''; ?>><label class="form-label fw-semibold" for="editSubjectTechnology">Technology / Program</label><select class="form-select" name="technology_id" id="editSubjectTechnology" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? '' : 'required'; ?>><?php if (!$is_restricted_role): ?><option value="">Optional Technology</option><?php endif; ?><?php foreach ($all_technologies as $technology): ?><option value="<?php echo (int)$technology['id']; ?>"><?php echo htmlspecialchars($technology['tech_name']); ?> (<?php echo htmlspecialchars($technology['dept_name']); ?>)</option><?php endforeach; ?></select></div>
                    <?php if ($is_restricted_role && count($user_tech_ids) <= 1): ?><input type="hidden" name="technology_id" value="<?php echo (int)($user_tech_ids[0] ?? 0); ?>"><?php endif; ?>
                    <div class="col-12"><label class="form-label fw-semibold">Assigned Teacher</label><select class="form-select" name="teacher_id" id="editSubjectTeacher"><option value="">Unassigned</option><?php foreach ($subject_teachers as $teacher): ?><option value="<?php echo (int)$teacher['id']; ?>"><?php echo htmlspecialchars($teacher['name']); ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="subject-schedule-note mt-4"><i class="fas fa-calendar-check" aria-hidden="true"></i><span>Class, section, or technology can change only after linked timetable slots are moved or removed.</span></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary px-4">Save Changes</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Module JavaScript Asset -->
<script src="assets/js/subjects.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
