<?php
$passed = 0;
$failed = 0;

function workflowUiAssert(bool $condition, string $message): void {
    global $passed, $failed;
    $condition ? $passed++ : $failed++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
}

$controller = file_get_contents(__DIR__ . '/../student_management/admission_reports.php');
$layout = file_get_contents(__DIR__ . '/../student_management/views/admission_reports/reports_layout.php');
$workflow = file_get_contents(__DIR__ . '/../student_management/views/admission_reports/workflow.php');
$css = file_get_contents(__DIR__ . '/../student_management/assets/css/admission_reports.css');
$preview = file_get_contents(__DIR__ . '/../student_management/preview.php');
$previewService = file_get_contents(__DIR__ . '/../includes/PreviewService.php');
$previewCanvas = file_get_contents(__DIR__ . '/../student_management/views/preview/pdf_canvas.php');
$previewCss = file_get_contents(__DIR__ . '/../student_management/assets/css/document_preview.css');
$service = file_get_contents(__DIR__ . '/../includes/AdmissionWorkflowReportService.php');

workflowUiAssert(str_contains($controller, 'AdmissionWorkflowReportService.php') && str_contains($controller, "\$reportView === 'workflow'"), 'Controller delegates workflow reporting to the service');
workflowUiAssert(str_contains($layout, 'Admission Workflow') && str_contains($layout, "require __DIR__ . '/workflow.php'"), 'Admission Workflow is a dedicated report tab and partial');
workflowUiAssert(str_contains($workflow, 'id="admissionWorkflowFilters"'), 'Workflow filters have a stable SPA hook');
workflowUiAssert(str_contains($workflow, 'name="session_id"') && str_contains($workflow, 'name="stage"') && str_contains($workflow, 'name="technology_id"'), 'Session, stage, and technology filters are present');
workflowUiAssert(str_contains($workflow, 'name="shift"') && str_contains($workflow, 'name="admission_type"') && str_contains($workflow, 'name="hold_state"'), 'Shift, admission type, and hold filters are present');
workflowUiAssert(str_contains($service, "COALESCE(sa.admission_type, 'regular') <> 'promotion'") && str_contains($service, "'promotion_management'"), 'Workflow totals exclude promoted students from fresh admission intake');
workflowUiAssert(str_contains($workflow, 'Awaiting Payment') && str_contains($workflow, 'Details Missing') && str_contains($workflow, 'Ready to Confirm') && str_contains($workflow, 'Confirmed'), 'All four operational stages are visible');
workflowUiAssert(
    str_contains($layout, "'source' => 'admission_workflow'")
        && str_contains($layout, 'btnAdmissionWorkflowExport')
        && str_contains($layout, "['doc_type' => 'pdf']")
        && str_contains($layout, "['doc_type' => 'csv']")
        && !str_contains($workflow, 'Print / PDF'),
    'Workflow offers header PDF and CSV previews with the active filters'
);
workflowUiAssert(str_contains($workflow, 'Stage duration is unavailable') && str_contains($workflow, 'history_coverage_percent'), 'Incomplete stage history is disclosed without guessed duration');
workflowUiAssert(str_contains($workflow, "'context' => 'admission'") && str_contains($workflow, "'admission_queue' => \$stage") && str_contains($workflow, "'search_roll' => (string)\$row['reference']"), 'Each row links to the exact operational admission queue record');
workflowUiAssert(str_contains($preview, "'admission_workflow' => ['permission' => 'students']") && str_contains($previewService, 'resolveAdmissionWorkflowData'), 'Workflow preview uses the admission report permission boundary and service result');
workflowUiAssert(str_contains($layout, "window.loadModule(url)") && str_contains($layout, "getElementById('admissionWorkflowFilters')"), 'Workflow filter submission remains inside the SPA router');
workflowUiAssert(str_contains($css, '.workflow-filter-grid') && str_contains($css, '.workflow-table') && str_contains($css, '@media (max-width: 479.98px)'), 'Workflow view has responsive layout rules');
workflowUiAssert(str_contains($css, '.workflow-search-field .form-control') && str_contains($css, 'flex-direction: column'), 'Workflow search label and input use a stable stacked layout');
workflowUiAssert(!preg_match('/https?:\/\//i', $css), 'Workflow styling adds no external dependency');
workflowUiAssert(!preg_match('/\b(?:alert|confirm|prompt)\s*\(/', $workflow), 'Workflow UI uses no native browser dialogs');
workflowUiAssert(str_contains($previewCanvas, 'Multi-page operational report') && str_contains($previewCanvas, "=== 'admission_workflow'"), 'Workflow print footer does not claim a false one-page count');
workflowUiAssert(str_contains($previewCss, '@page admission-workflow') && str_contains($previewCss, '.preview-source-admission_workflow .invoice-report-table'), 'Workflow print uses a compact A4 landscape layout');

echo "\nAdmission workflow UI checks: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
