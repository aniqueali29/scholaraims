<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/student_management/students.php');
$modal = file_get_contents($root . '/student_management/views/students/modals/edit_student_modal.php');
$service = file_get_contents($root . '/includes/StudentService.php');
$client = file_get_contents($root . '/student_management/assets/js/students.js');

function academicEditAssert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

academicEditAssert(
    str_contains($modal, '<?php if (!empty($can_access_admission_form)): ?>')
        && preg_match('/if \(!empty\(\$can_access_admission_form\)\): \?>\s*<div class="col-md-3"><label class="form-label-pro">Section/s', $modal) === 1,
    'Section control is rendered only in the Admission edit context.'
);
academicEditAssert(
    str_contains($modal, '<?php if (!empty($can_access_admission_form) && !empty($can_view_student_finance)): ?>'),
    'Assigned fee packages are rendered only for authorized Admission users.'
);
academicEditAssert(
    str_contains($controller, "\$can_edit_student_financial_contract = \$students_context === 'admission'"),
    'Financial-contract mutation permission is disabled outside Admission.'
);
academicEditAssert(
    str_contains($controller, 'if (!$can_access_admission_form || !$can_view_student_finance)'),
    'Fee-package data endpoint rejects Academic-context access.'
);
academicEditAssert(
    substr_count($client, "fetch('students.php?context=admission'") >= 2,
    'Fee-package and ledger requests retain the Admission context.'
);
academicEditAssert(
    str_contains($service, 'if (!$canEditAdmissionForm)')
        && str_contains($service, "\$section = (string)(\$currData['section'] ?? \$section);"),
    'Server preserves the stored section when Admission editing is unavailable.'
);

echo "Student Academic edit boundary checks passed.\n";
