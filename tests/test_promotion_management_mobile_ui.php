<?php
declare(strict_types=1);

function uiAssert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$layout = file_get_contents($root . '/student_management/views/promotion_management/index_layout.php');
$preview = file_get_contents($root . '/student_management/views/promotion_management/partials/student_preview.php');
$script = file_get_contents($root . '/student_management/assets/js/promotion_management.js');
$styles = file_get_contents($root . '/student_management/assets/css/promotion_management.css');
$institutionStyles = file_get_contents($root . '/student_management/assets/css/institution_profile.css');

uiAssert(!str_contains($layout, "'breadcrumb' =>"), 'Promotion header must not render the settings breadcrumb.');
uiAssert(str_contains($preview, 'data-label="Student"'), 'Server-rendered students need mobile card labels.');
uiAssert(str_contains($script, 'data-label="Student"'), 'Filtered students need mobile card labels.');
uiAssert(str_contains($styles, '.pm-table tbody tr.student-row'), 'Promotion results need a mobile card layout.');
uiAssert(str_contains($styles, '.pm-btn-execute:disabled'), 'The inactive mobile transition control must be hidden.');
uiAssert(str_contains($institutionStyles, 'grid-template-columns: repeat(3, minmax(0, 1fr))'), 'Template modal actions must remain in one mobile row.');

echo "Promotion mobile UI contract passed.\n";
