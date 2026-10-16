<?php
$passed = 0;
$failed = 0;

function comparisonUiAssert(bool $condition, string $message): void {
    global $passed, $failed;
    $condition ? $passed++ : $failed++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
}

$controller = file_get_contents(__DIR__ . '/../student_management/admission_reports.php');
$funnelService = file_get_contents(__DIR__ . '/../includes/AdmissionReportsService.php');
$comparisonService = file_get_contents(__DIR__ . '/../includes/AdmissionsComparisonService.php');
$workflowService = file_get_contents(__DIR__ . '/../includes/AdmissionWorkflowReportService.php');
$intakeController = file_get_contents(__DIR__ . '/../student_management/admission_form_vouchers.php');
$layout = file_get_contents(__DIR__ . '/../student_management/views/admission_reports/reports_layout.php');
$comparison = file_get_contents(__DIR__ . '/../student_management/views/admission_reports/comparison.php');
$css = file_get_contents(__DIR__ . '/../student_management/assets/css/admission_reports.css');
$preview = file_get_contents(__DIR__ . '/../student_management/preview.php');
$previewService = file_get_contents(__DIR__ . '/../includes/PreviewService.php');
$previewCanvas = file_get_contents(__DIR__ . '/../student_management/views/preview/pdf_canvas.php');
$previewLayout = file_get_contents(__DIR__ . '/../student_management/views/preview/preview_layout.php');
$previewCss = file_get_contents(__DIR__ . '/../student_management/assets/css/document_preview.css');
$previewScript = file_get_contents(__DIR__ . '/../student_management/assets/js/document_preview.js');

comparisonUiAssert(str_contains($controller, "AdmissionsComparisonService.php"), 'Controller loads the comparison service');
comparisonUiAssert(str_contains($controller, "['funnel', 'comparison', 'workflow']"), 'Controller allow-lists report views');
comparisonUiAssert(str_contains($controller, "if (\$reportView === 'comparison')"), 'Controller builds only the selected report model');
comparisonUiAssert(str_contains($controller, "\$reportView === 'funnel' && \$reportValidationError === ''"), 'Legacy export remains restricted to the funnel view');
comparisonUiAssert(str_contains($funnelService, "\$params['session_id'] ?? (\$this->activeSessionId ?: 0)"), 'Form voucher reports default to the institution active session');
comparisonUiAssert(str_contains($intakeController, "array_key_exists('session_id', \$_GET)") && str_contains($intakeController, "\$active_session_id ?: ''"), 'Admission Intake defaults to the active session while preserving an explicit session filter');
comparisonUiAssert(str_contains($comparisonService, "COALESCE(sa.admission_type, 'regular') <> 'promotion'") && str_contains($workflowService, "COALESCE(sa.admission_type, 'regular') <> 'promotion'"), 'Admission reports exclude promotion lifecycle rows from fresh intake totals');
comparisonUiAssert(str_contains($comparisonService, "'promotion_management'") && str_contains($workflowService, "'promotion_management'"), 'Admission reports also exclude the promotion-management source defensively');
comparisonUiAssert(str_contains($layout, 'Form Vouchers') && str_contains($layout, 'Confirmed Admissions'), 'Both report tabs are rendered with unambiguous names');
comparisonUiAssert(
    str_contains($layout, 'comparison-context funnel-context')
        && str_contains($layout, 'comparison-filter-panel funnel-filter-panel')
        && str_contains($layout, 'comparison-summary funnel-summary')
        && str_contains($layout, 'comparison-table-panel funnel-table-panel'),
    'Form Vouchers reuses the Confirmed Admissions UI structure'
);
comparisonUiAssert(
    !str_contains($layout, 'Actionable Leads / Recent Vouchers')
        && str_contains($layout, 'Form Voucher Filters')
        && str_contains($layout, 'Form Voucher Status Summary'),
    'Form Vouchers stays report-focused without a duplicated operational action table'
);
comparisonUiAssert(str_contains($layout, "require __DIR__ . '/comparison.php'"), 'Comparison presentation is isolated in a view partial');
comparisonUiAssert(str_contains($comparison, 'id="admissionsComparisonFilters"'), 'Comparison filter form has a stable SPA hook');
comparisonUiAssert(str_contains($comparison, "\$isSingle ? 'session_id' : 'current_session_id'") && str_contains($comparison, 'name="comparison_session_id"'), 'Single and comparison session controls are present');
comparisonUiAssert(str_contains($comparison, 'name="mode"') && str_contains($comparison, 'name="as_of_date"'), 'Mode and as-of controls are present');
comparisonUiAssert(str_contains($comparison, 'name="status_scope"') && str_contains($comparison, 'name="admission_type"'), 'Status and admission-type controls are present');
comparisonUiAssert(str_contains($comparison, "\$meta['comparison_cutoff']") && str_contains($comparison, "\$meta['current_cutoff']") && str_contains($comparison, "\$meta['cutoff']"), 'Single and comparison inclusive cutoffs are displayed');
comparisonUiAssert(str_contains($comparison, 'Overall total') && str_contains($comparison, "\$totals['count']") && str_contains($comparison, "\$totals['current_count']"), 'Single and comparison totals are rendered from service data');
comparisonUiAssert(str_contains($controller, 'buildSingleSession') && str_contains($controller, "['single', 'comparison']"), 'Controller allow-lists and delegates the confirmed admission report mode');
comparisonUiAssert(str_contains($comparison, 'Single Session') && str_contains($comparison, 'Compare Sessions'), 'Confirmed admission report modes are visible');
comparisonUiAssert(str_contains($comparison, 'name="breakdown"') && str_contains($comparison, 'Domicile City'), 'Technology and city breakdown controls are visible');
comparisonUiAssert(str_contains($comparison, 'value="grade"') && str_contains($comparison, 'Previous Academic Grade'), 'Previous academic grade breakdown is available');
comparisonUiAssert(str_contains($comparison, 'name="grade"') && str_contains($comparison, 'All grades') && str_contains($comparison, 'Not Recorded'), 'Previous academic grade filter is available in both report modes');
comparisonUiAssert(str_contains($comparison, 'Grade Data Coverage') && str_contains($comparison, "\$row['grade_name']"), 'Grade reports disclose data coverage and render grade rows');
comparisonUiAssert(str_contains($comparison, 'City Data Coverage') && str_contains($comparison, 'Not Recorded'), 'City report discloses data coverage and blank-location handling');
comparisonUiAssert(
    str_contains($layout, "'source' => 'admissions_comparison'")
        && str_contains($layout, 'btnConfirmedAdmissionsExport')
        && str_contains($layout, "['doc_type' => 'pdf']")
        && str_contains($layout, "['doc_type' => 'csv']")
        && !str_contains($comparison, 'Print / PDF'),
    'Comparison offers header PDF and CSV preview controls with the active filters'
);
comparisonUiAssert(str_contains($preview, "'admissions_comparison' => ['permission' => 'students']") && str_contains($preview, "['admission_reports', 'admissions_comparison', 'admission_workflow']"), 'Comparison preview uses the established admission report permission boundary');
comparisonUiAssert(str_contains($previewService, 'resolveAdmissionsComparisonData') && str_contains($previewService, 'AdmissionsComparisonService'), 'Preview delegates comparison calculations to the comparison service');
comparisonUiAssert(str_contains($previewCanvas, 'report-detail-grid') && str_contains($previewCanvas, 'report-signatures'), 'Printable comparison supports report context and signature space');
comparisonUiAssert(str_contains($previewLayout, 'preview-source-') && str_contains($previewCss, 'size: A4 landscape'), 'Comparison print preview explicitly uses A4 landscape paper');
comparisonUiAssert(
    str_contains($previewCss, '@page admissions-comparison')
        && str_contains($previewCss, 'margin: 5mm')
        && str_contains($previewCss, '.preview-source-admissions_comparison .doc-paper-sheet')
        && str_contains($previewCss, 'break-inside: avoid')
        && str_contains($previewCss, '.preview-source-admissions_comparison .invoice-report-table'),
    'Comparison print preview applies compact one-sheet A4 rules'
);
comparisonUiAssert(
    str_contains($previewService, 'compactSessionLabel')
        && !str_contains($previewService, "['key' => 'row_type', 'label' => 'Row Type']")
        && str_contains($previewCss, 'margin: 24px 0 3px'),
    'Comparison print uses compact session headings, hides Row Type, and reserves signature space'
);
comparisonUiAssert(str_contains($previewScript, "replace(/\"/g, '\"\"')") && str_contains($previewScript, "join('\\r\\n')"), 'Shared CSV writer quotes fields and emits CRLF records');
comparisonUiAssert(str_contains($comparison, 'No qualifying admissions were found'), 'Explicit empty-state feedback is present');
comparisonUiAssert(str_contains($layout, "window.loadModule(url)"), 'Filter submission stays inside the SPA router');
comparisonUiAssert(str_contains($layout, "form.setAttribute('aria-busy', 'true')"), 'Filter submission exposes an accessible loading state');
comparisonUiAssert(str_contains($css, '@media (max-width: 767.98px)') && str_contains($css, '@media (max-width: 479.98px)'), 'Smaller viewport layouts are defined');
comparisonUiAssert(!preg_match('/https?:\/\//i', $css), 'Comparison stylesheet has no external dependency');
comparisonUiAssert(!preg_match('/\b(?:alert|confirm|prompt)\s*\(/', $layout), 'Report UI uses no native browser dialogs');

echo "\nAdmissions comparison UI checks: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
