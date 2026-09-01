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
    <link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<?php if ($isAjax): ?>
<!-- External Module Stylesheets -->
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page subjects-page-wrap">
    <?php renderPageHeader([
        'icon' => 'fas fa-book',
        'title' => 'Academic Subjects',
        'subtitle' => 'Global Configuration: Applies to all academic sessions',
    ]); ?>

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
        <?php
        if ($can_manage_subjects) include(__DIR__ . '/form.php');
        include(__DIR__ . '/list.php');
        ?>
    </div>
</div>

<?php if ($can_manage_subjects): ?>
<div class="modal fade" id="importSubjectsModal" tabindex="-1" aria-labelledby="importSubjectsModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content js-import-subject-form" enctype="multipart/form-data" data-ajax-self>
            <div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold" id="importSubjectsModalTitle">Import Subjects</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="import_subjects"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <label class="form-label fw-bold" for="subjectsCsvFile">CSV file</label><input class="form-control" id="subjectsCsvFile" type="file" name="subjects_csv" accept=".csv,text/csv" required>
                <div class="small text-muted mt-2">Use the Export file as a round-trip template. Maximum 2 MB and 500 rows. Valid rows import while duplicates and invalid rows are reported.</div>
            </div>
            <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Import Subjects</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="cloneSubjectsModal" tabindex="-1" aria-labelledby="cloneSubjectsModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content js-clone-subject-form" data-ajax-self>
            <div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold" id="cloneSubjectsModalTitle">Clone Subjects</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="clone_subjects"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <?php foreach (['source' => 'Source Scope', 'target' => 'Target Scope'] as $scope => $label): ?>
                    <h6 class="fw-bold mt-2"><?php echo $label; ?></h6>
                    <div class="row g-2 mb-3">
                        <div class="col-12"><select class="form-select" name="<?php echo $scope; ?>_class" required><option value="">Select class</option><?php foreach ($all_classes as $class): ?><option value="<?php echo htmlspecialchars($class, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($class); ?></option><?php endforeach; ?></select></div>
                        <div class="col-6"><select class="form-select" name="<?php echo $scope; ?>_section"><option value="">No section</option><?php foreach ($all_sections as $section): ?><option value="<?php echo htmlspecialchars($section, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($section); ?></option><?php endforeach; ?></select></div>
                        <div class="col-6"><select class="form-select" name="<?php echo $scope; ?>_technology"><option value="">No program</option><?php foreach ($all_technologies as $technology): ?><option value="<?php echo (int)$technology['id']; ?>"><?php echo htmlspecialchars($technology['tech_name']); ?></option><?php endforeach; ?></select></div>
                    </div>
                <?php endforeach; ?>
                <div class="small text-muted">Copies metadata and default teachers. Subject codes and timetable slots are not copied.</div>
            </div>
            <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Clone Subjects</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="editSubjectModal" tabindex="-1" aria-labelledby="editSubjectModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content js-edit-subject-form" data-ajax-self>
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold" id="editSubjectModalTitle">Edit Subject</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="action" value="update_subject">
                <input type="hidden" name="subject_id" id="editSubjectId">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <div class="mb-3"><label class="form-label small fw-bold">Subject Name</label><input class="form-control" name="subject_name" id="editSubjectName" required></div>
                <div class="mb-3"><label class="form-label small fw-bold">Subject Code</label><input class="form-control text-uppercase" name="code" id="editSubjectCode" maxlength="20" pattern="[A-Za-z0-9-]*"></div>
                <div class="row g-3">
                    <div class="col-12"><label class="form-label small fw-bold">Subject Type</label><select class="form-select" name="subject_type" id="editSubjectType"><option value="theory">Theory</option><option value="practical">Practical</option><option value="both">Theory &amp; Practical</option></select></div>
                    <div class="col-6"><label class="form-label small fw-bold">Credit Hours</label><input class="form-control" type="number" min="1" max="20" name="credit_hours" id="editSubjectCredits"></div>
                    <div class="col-6"><label class="form-label small fw-bold">Weekly Periods</label><input class="form-control" type="number" min="1" max="30" name="weekly_periods" id="editSubjectPeriods"></div>
                    <div class="col-12"><label class="form-label small fw-bold">Assigned Teacher</label><select class="form-select" name="teacher_id" id="editSubjectTeacher"><option value="">Unassigned</option><?php foreach ($subject_teachers as $teacher): ?><option value="<?php echo (int)$teacher['id']; ?>"><?php echo htmlspecialchars($teacher['name']); ?></option><?php endforeach; ?></select></div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Changes</button></div>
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
