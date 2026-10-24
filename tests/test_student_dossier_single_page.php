<?php

$layout = file_get_contents(__DIR__ . '/../student_management/views/student_performance_view/print_dossier_layout.php');
$screen = file_get_contents(__DIR__ . '/../student_management/views/student_performance_view/student_record_details.php');
$service = file_get_contents(__DIR__ . '/../includes/PerformanceService.php');
$preview = file_get_contents(__DIR__ . '/../includes/PreviewService.php');

$checks = [
    strpos($layout, 'class="dossier-sheet dossier-single-page"') !== false,
    strpos($layout, 'id="studentDossierSheet"') !== false,
    strpos($layout, 'identity-summary-details') !== false,
    strpos($layout, '.dossier-sheet.dossier-single-page .identity-summary-details') !== false,
    strpos($layout, 'display: none !important;') !== false,
    strpos($layout, 'zoom: var(--dossier-print-scale, 1)') === false,
    strpos($layout, 'margin: 5mm;') !== false,
    strpos($layout, 'font-size: 0.73rem;') !== false,
    strpos($layout, 'height: 36px;') !== false,
    strpos($layout, 'fee-overview-table') !== false,
    substr_count($layout, '<col style="width: 30%;">') === 2,
    strpos($layout, "['COT']") !== false,
    strpos($layout, "['COS']") !== false,
    strpos($screen, "['COT']") !== false,
    strpos($screen, "['COS']") !== false,
    strpos($service, "sh.action_type = 'transfer_technology'") !== false,
    strpos($service, "sh.action_type = 'transfer_shift'") !== false,
    strpos($preview, "'COT'") !== false,
    strpos($preview, "'COS'") !== false,
];

if (in_array(false, $checks, true)) {
    fwrite(STDERR, "FAIL: Concession dossier must automatically fit a single A4 print page.\n");
    exit(1);
}

echo "Student concession dossier single-page check passed.\n";
