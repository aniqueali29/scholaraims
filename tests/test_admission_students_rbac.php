<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/student_management/students.php');
$table = file_get_contents($root . '/student_management/views/students/student_table.php');
$modals = file_get_contents($root . '/student_management/views/students/modals.php');
$toolbar = file_get_contents($root . '/student_management/views/students/modals/bulk_floating_toolbar.php');
$studentsJs = file_get_contents($root . '/student_management/assets/js/students.js');

if ($controller === false || $table === false || $modals === false || $toolbar === false || $studentsJs === false) {
    fwrite(STDERR, "Unable to read Admission Students sources.\n");
    exit(1);
}

$checks = [
    'Admission context requires Admission Students permission' => str_contains($controller, "\$students_context === 'admission' && !\$can_view_admission_students"),
    'Credential capability uses dedicated permission' => str_contains($controller, "checkPermission('student_credentials')"),
    'Retired bulk marks capability is absent' => !str_contains($controller, 'can_manage_student_performance') && !str_contains($controller, 'save_bulk_performance'),
    'ID card export requires module and dedicated permission' => str_contains($controller, "isModuleEnabled('id_cards', " . '$institution' . ") && checkPermission('id_card_builder')"),
    'Permanent deletion uses a dedicated permission' => str_contains($controller, "checkPermission('student_permanent_delete')"),
    'Legacy single deletion is retired' => str_contains($controller, 'Direct deletion is disabled') && !str_contains($controller, '$studentService->deleteStudent('),
    'Legacy bulk deletion is retired' => str_contains($controller, 'Bulk deletion is disabled') && !str_contains($controller, '$studentService->bulkDelete('),
    'Bulk status update is guarded server-side' => (bool)preg_match('/\$can_change_student_status\s*\?\s*\$studentService->bulkStatusUpdate/', $controller),
    'Credential export is guarded server-side' => (bool)preg_match('/\$can_manage_student_credentials\s*\?\s*\$studentService->bulkResetExport/', $controller),
    'Password reset is guarded server-side' => (bool)preg_match('/\$can_manage_student_credentials\s*\?\s*\$studentService->changePassword/', $controller),
    'Suspend action is guarded server-side' => (bool)preg_match('/\$can_change_student_status\s*\?\s*\$studentService->suspendAccount/', $controller),
    'Bulk SBTE dispatch is examination-only' => str_contains($controller, "\$fetch_action === 'sbte_bulk_forward'") && str_contains($controller, '!$is_examination_context || !$can_manage_examination_students'),
    'Password menu is capability-gated' => str_contains($table, 'if (!empty($can_manage_student_credentials))'),
    'Suspend menu is capability-gated' => str_contains($table, 'if (!empty($can_change_student_status))'),
    'Permanent removal menu is capability-gated' => str_contains($table, 'if (!empty($can_permanently_delete_students))')
        && str_contains($table, 'js-btn-permanent-delete'),
    'ID card menu is capability-gated' => str_contains($table, 'if (!empty($can_export_student_id_card))')
        && str_contains($table, 'js-btn-export-id-card'),
    'Sensitive modals are capability-gated' => str_contains($modals, 'if (!empty($can_manage_student_credentials))')
        && str_contains($modals, 'if (!empty($can_change_student_status))')
        && str_contains($modals, 'if (!empty($can_permanently_delete_students))'),
    'Bulk controls are capability-gated' => str_contains($toolbar, 'if (!empty($can_change_student_status)')
        && str_contains($toolbar, 'if (!empty($can_delete_students))'),
    'Student editor preserves admission context' => (bool)preg_match("/action_fetch', 'student_editor_data'[\\s\\S]*?fetch\\('students\\.php' \\+ context/", $studentsJs),
    'Student editor restores numeric document checklist flags' => str_contains($studentsJs, "input.checked = Number(data[field]) === 1"),
];

$failed = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$passed) {
        $failed++;
    }
}

echo PHP_EOL . (count($checks) - $failed) . ' passed, ' . $failed . ' failed.' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
