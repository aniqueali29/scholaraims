<?php
/**
 * Student export modal and preview integration regression guards.
 */

function studentExportAssert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$root = dirname(__DIR__);
$filters = file_get_contents($root . '/student_management/views/students/filters.php');
$modals = file_get_contents($root . '/student_management/views/students/modals.php');
$modal = file_get_contents($root . '/student_management/views/students/modals/student_export_modal.php');
$script = file_get_contents($root . '/student_management/assets/js/students.js');
$preview = file_get_contents($root . '/includes/PreviewService.php');
$controller = file_get_contents($root . '/student_management/preview.php');
$studentsController = file_get_contents($root . '/student_management/students.php');
$dossierController = file_get_contents($root . '/student_management/student_performance_view.php');
$printDossierController = file_get_contents($root . '/student_management/print_student_dossier.php');
$auditRegistry = file_get_contents($root . '/includes/AuditActionRegistry.php');
$previewLayout = file_get_contents($root . '/student_management/views/preview/preview_layout.php');
$previewStyles = file_get_contents($root . '/student_management/assets/css/document_preview.css');
$previewScript = file_get_contents($root . '/student_management/assets/js/document_preview.js');

studentExportAssert(str_contains($filters, 'data-students-action="open-export-modal"'), 'Students header opens the detailed export modal');
studentExportAssert(!str_contains($filters, 'Raw Records (PDF)'), 'Legacy raw-export dropdown is removed');
studentExportAssert(str_contains($modals, "modals/student_export_modal.php"), 'Student modal orchestrator includes the export modal');
studentExportAssert(str_contains($modal, 'id="studentExportModal"'), 'Student export modal is rendered');
studentExportAssert(str_contains($modal, 'Open Export Preview'), 'Student export uses the preview-first workflow');
studentExportAssert(str_contains($modal, 'name="export_columns[]"'), 'Student export offers allowlisted column selection');
studentExportAssert(str_contains($modal, 'Current filtered student directory'), 'Student export explains its record scope');
studentExportAssert(str_contains($script, "addInput('export_columns[]', column)"), 'Selected columns are submitted to preview');
studentExportAssert(str_contains($script, "addInput('admission_queue'"), 'Admission queue scope is preserved');
studentExportAssert(str_contains($script, "addInput('academic_record'"), 'Academic-record scope is preserved');
studentExportAssert(
    preg_match("/addInput\('csrf_token',\s*window\.currentCsrfToken[\s\S]*?meta\[name=\\\"csrf-token\\\"\]/", $script) === 1,
    'Student preview submits the synchronized application CSRF token'
);
studentExportAssert(str_contains($preview, "selectExportColumns(\$columns, \$params['export_columns'] ?? null)"), 'Preview service applies the export-column allowlist');
studentExportAssert(str_contains($preview, "['key' => 'technology_name'"), 'Student preview exposes detailed academic placement columns');
studentExportAssert(str_contains($preview, "['key' => 'technology_transfer_from_roll', 'label' => 'COT']") && str_contains($preview, "['key' => 'shift_transfer_from_roll', 'label' => 'COS']"), 'PDF and CSV preview schemas expose concise transfer labels');
studentExportAssert(str_contains($modal, "'technology_transfer_from_roll' => 'COT'") && str_contains($modal, "'shift_transfer_from_roll' => 'COS'") && str_contains($modal, "'roll_no', 'technology_transfer_from_roll', 'shift_transfer_from_roll'"), 'Technology and shift transfer source rolls are selected by default in student exports');
studentExportAssert(str_contains($controller, "\$source === 'students_directory'"), 'Preview controller explicitly authorizes the student directory context');
studentExportAssert(str_contains($controller, "\$studentContext === 'examination'") && str_contains($controller, "checkPermission('exam_students')"), 'Examination read-only permission allows student directory preview and export');
studentExportAssert(str_contains($studentsController, '$is_examination_context && $can_view_examination_students'), 'Examination read-only access shows the student dossier action');
studentExportAssert(str_contains($dossierController, "checkPermission('exam_students')"), 'Examination read-only access opens student dossier details');
studentExportAssert(str_contains($printDossierController, "checkPermission('exam_students')"), 'Examination read-only access opens the printable student dossier');
studentExportAssert(preg_match("/source === 'student_record'[\\s\\S]*?checkPermission\\('exam_students'\\)/", $controller) === 1, 'Examination read-only access opens individual student CSV previews');
studentExportAssert(str_contains($preview, '$hasInstitutionWideStudentScope') && str_contains($preview, "\$studentContext === 'examination' && checkPermission('exam_students')"), 'Examination directory export matches the institution-wide roster scope');
studentExportAssert(str_contains($controller, "'action_code' => 'STUDENT_DIRECTORY_EXPORTED'"), 'Student directory previews create an audit event');
studentExportAssert(str_contains($auditRegistry, "'STUDENT_DIRECTORY_EXPORTED' => ["), 'Student directory export action is registered');
studentExportAssert(str_contains($previewLayout, 'preview-columns-ultra-wide'), 'Preview marks exports with more than 18 columns as ultra wide');
studentExportAssert(str_contains($previewStyles, '.preview-source-students_directory.preview-columns-ultra-wide'), 'All-column student previews receive a readable wide-screen layout');
studentExportAssert(str_contains($previewStyles, '.col-sbte_lifecycle_status { width: 124px; }'), 'SBTE status column keeps readable spacing from adjacent dates');
studentExportAssert(str_contains($previewStyles, '.col-sbte_form_returned_date,'), 'SBTE date columns receive dedicated readable widths');
studentExportAssert(str_contains($previewStyles, '@page students-wide'), 'Wide student PDF exports print on A3 landscape');
studentExportAssert(str_contains($previewScript, ".preview-source-students_directory.preview-columns-ultra-wide"), 'All-column student previews automatically fit the wide sheet to the screen');

echo "Student export modal regression checks passed.\n";
