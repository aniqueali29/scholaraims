<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
function getAssetVersion(): string { return 'test'; }
$appBase = '/scholaraims/';
$institutionName = 'Jinnah Polytechnic Institute';
$logoUrl = 'data:image/png;base64,' . base64_encode(file_get_contents(__DIR__ . '/../../student_management/assets/img/scholaraims_logo.png'));
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$staff = [
    'id' => 123,
    'name' => 'E2E_TEST_Staff Member',
    'position' => 'Admissions Officer',
    'department' => 'Admissions',
    'username' => 'e2e_test_staff@example.test',
    'main_responsibility' => 'Admissions Officer in Admissions; perform assigned work using approved ScholarAIMS access.',
    'billing_workflow' => 'View fee invoices; Issue fee invoices and challans.',
    'scope_limit' => 'Payment collection is not assigned to this account. Refer payments to authorized Finance staff.',
];
require __DIR__ . '/../../student_management/views/settings/staff/access_handover_print.php';
