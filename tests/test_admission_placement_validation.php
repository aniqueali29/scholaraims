<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionPlacementValidationService.php';

function placement_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$fixture = $conn->query("SELECT i.id AS institution_id, s.id AS session_id, t.id AS technology_id,
                                ac.class_name, ac.academic_year_no, cs.section
                         FROM institutions i
                         JOIN academic_sessions s ON s.institution_id = i.id AND s.is_active = 1
                         JOIN departments d ON d.institution_id = i.id AND d.archived_at IS NULL
                         JOIN technologies t ON t.dept_id = d.id AND t.archived_at IS NULL
                         JOIN academic_classes ac ON ac.institution_id = i.id AND ac.is_active = 1
                         JOIN academic_class_sections cs ON cs.institution_id = i.id
                           AND cs.class_name = ac.class_name AND cs.is_active = 1
                         WHERE i.approval_status = 'approved'
                         ORDER BY i.id, s.id DESC, t.id, ac.id
                         LIMIT 1")->fetch_assoc();
placement_assert((bool)$fixture, 'A configured admission placement fixture exists');

$validator = new AdmissionPlacementValidationService($conn, (int)$fixture['institution_id']);
$base = [
    'session_id' => (int)$fixture['session_id'],
    'technology_id' => (int)$fixture['technology_id'],
    'class_name' => (string)$fixture['class_name'],
    'section' => (string)$fixture['section'],
    'shift' => 'Morning',
    'admission_type' => 'regular',
];

$valid = $validator->validate($base);
placement_assert(!empty($valid['valid']), 'Configured placement is accepted');
placement_assert((int)$valid['placement']['session_id'] === (int)$fixture['session_id'], 'Validated placement preserves session ownership');
placement_assert((int)$valid['placement']['technology_id'] === (int)$fixture['technology_id'], 'Validated placement preserves program ownership');

$missing = $validator->validate(array_merge($base, ['technology_id' => 0, 'section' => '']));
placement_assert(empty($missing['valid']), 'Missing placement fields are rejected');
placement_assert(isset($missing['errors']['technology_id'], $missing['errors']['section']), 'Structured field errors identify every missing field');

$badShift = $validator->validate(array_merge($base, ['shift' => 'Night']));
placement_assert(empty($badShift['valid']) && isset($badShift['errors']['shift']), 'Unsupported shifts are rejected consistently');

$badProgram = $validator->validate(array_merge($base, ['technology_id' => PHP_INT_MAX]));
placement_assert(empty($badProgram['valid']) && isset($badProgram['errors']['technology_id']), 'Unknown or cross-tenant programs fail closed');

if ((int)$fixture['academic_year_no'] !== 2) {
    $direct = $validator->validate(array_merge($base, ['admission_type' => 'direct_2nd_year']));
    placement_assert(empty($direct['valid']) && isset($direct['errors']['class_name']), 'Direct second-year admission rejects a non-year-two class');
}

echo "Admission placement validation checks passed.\n";
