<?php
declare(strict_types=1);

function expectContains(string $haystack, string $needle, string $message): void {
    if (!str_contains($haystack, $needle)) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

function expectNotContains(string $haystack, string $needle, string $message): void {
    if (str_contains($haystack, $needle)) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$root = dirname(__DIR__);
$modal = file_get_contents($root . '/student_management/views/students/modals/edit_student_modal.php');
$js = file_get_contents($root . '/student_management/assets/js/students.js');
$service = file_get_contents($root . '/includes/StudentService.php');
$plans = file_get_contents($root . '/includes/StudentFeePlanService.php');

expectContains($modal, 'id="edit_concession_type_display"', 'Edit Student displays the exact stored concession');
expectNotContains($modal, 'name="concession_type"', 'Edit Student does not submit a concession mutation');
expectContains($service, 'Approved concessions cannot be changed from Edit Student', 'Service rejects direct concession changes');
expectNotContains($service, 'SET concession_type = ?, updated_at = NOW()', 'Profile service no longer writes concession labels');
expectNotContains($js, 'getConcessionRate(', 'Edit summary does not infer money from concession labels');
expectContains($js, 'contract_discount_amount', 'Edit summary uses the immutable contract discount snapshot');
expectContains($plans, 'A discount policy cannot be changed from Edit Student after invoices exist', 'Invoice-backed discounts require an audited workflow');

echo "Student concession edit guard passed.\n";
