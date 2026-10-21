<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/SbteRegistrationService.php';

function sbte_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionIds = [];
$sessionIds = [];
$studentIds = [];

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $institutionStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    foreach (['A', 'B'] as $label) {
        $name = "DEV_TEST_SBTE_{$label}_{$suffix}";
        $email = strtolower($name) . '@example.invalid';
        $institutionStmt->bind_param('ss', $name, $email);
        $institutionStmt->execute();
        $institutionIds[$label] = (int)$conn->insert_id;
    }
    $institutionStmt->close();

    $sessionStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, status) VALUES (?, ?, ?, ?, 'Other', 'active')");
    foreach (['A', 'B'] as $label) {
        $sessionName = "DEV_TEST_2026_{$label}_{$suffix}";
        $sessionStmt->bind_param('iss', $institutionIds[$label], $sessionName, $sessionName);
        $sessionStmt->execute();
        $sessionIds[$label] = (int)$conn->insert_id;

        $roll = "DEV-SBTE-{$label}-{$suffix}";
        $studentName = "DEV_TEST SBTE Student {$label}";
        $studentStmt->bind_param('iiss', $institutionIds[$label], $sessionIds[$label], $roll, $studentName);
        if (!$studentStmt->execute()) {
            throw new RuntimeException('Unable to create SBTE student fixture: ' . $studentStmt->error);
        }
        $studentIds[$label] = (int)$studentStmt->insert_id;
    }
    $sessionStmt->close();
    $studentStmt->close();

    sbte_assert($sessionIds['A'] > 0 && $sessionIds['B'] > 0 && $studentIds['A'] > 0 && $studentIds['B'] > 0, 'Created isolated SBTE student and session fixtures');
    $fixtureRow = $conn->query('SELECT s.institution_id AS student_institution, s.session_id, a.institution_id AS session_institution FROM students s JOIN academic_sessions a ON a.id = s.session_id WHERE s.id = ' . $studentIds['A'])->fetch_assoc();
    sbte_assert((int)($fixtureRow['session_id'] ?? 0) === $sessionIds['A'] && (int)($fixtureRow['student_institution'] ?? 0) === $institutionIds['A'], 'SBTE fixture student belongs to its academic session');

    $serviceA = new SbteRegistrationService($conn, $institutionIds['A']);
    $serviceB = new SbteRegistrationService($conn, $institutionIds['B']);
    $loaded = $serviceA->get($studentIds['A'], $sessionIds['A']);
    sbte_assert(($loaded['status'] ?? '') === 'success', 'Tenant student can open the SBTE registration modal data');

    $registrationNumber = "SBTE-REG-{$suffix}";
    $saved = $serviceA->save($studentIds['A'], $sessionIds['A'], [
        'registration_form_number' => $registrationNumber,
    ], 0, 'dev_test@example.invalid');
    sbte_assert(($saved['status'] ?? '') === 'success', 'A single SBTE field can be saved without completing the other five');
    sbte_assert(($saved['registration']['registration_form_number'] ?? '') === $registrationNumber, 'Registration form number is persisted');
    sbte_assert(($saved['registration']['form_issue_date'] ?? null) === null && ($saved['registration']['challan_number'] ?? null) === null, 'Uncompleted SBTE fields remain null');

    $saved = $serviceA->save($studentIds['A'], $sessionIds['A'], [
        'registration_form_number' => $registrationNumber,
        'form_issue_date' => '2026-10-01',
        'total_fees' => '4500',
        'received_date' => '2026-10-02',
        'challan_number' => "CH-{$suffix}",
        'sbte_forward_date' => '2026-10-05',
    ], 0, 'dev_test@example.invalid');
    sbte_assert(($saved['registration']['total_fees'] ?? '') === '4500.00', 'SBTE progress can be completed in a later save');
    sbte_assert(($serviceA->save($studentIds['A'], $sessionIds['A'], ['form_issue_date' => '2026-02-31'], 0, 'dev_test@example.invalid')['status'] ?? '') === 'error', 'Invalid SBTE dates are rejected');
    sbte_assert(($serviceB->get($studentIds['A'], $sessionIds['A'])['status'] ?? '') === 'error', 'SBTE registration reads fail closed across tenants');

    $controller = file_get_contents(__DIR__ . '/../student_management/students.php') ?: '';
    $table = file_get_contents(__DIR__ . '/../student_management/views/students/student_table.php') ?: '';
    $modal = file_get_contents(__DIR__ . '/../student_management/views/students/modals/sbte_registration_modal.php') ?: '';
    sbte_assert(str_contains($controller, "checkPermission('exam_students_manage')") && str_contains($controller, 'sbte_registration_save'), 'SBTE writes use Examination Students write access');
    sbte_assert(str_contains($table, 'js-btn-sbte-registration') && str_contains($table, 'SBTE Registration'), 'Examination student actions expose SBTE Registration');
    $modalFieldsPresent = true;
    foreach (['registration_form_number', 'form_issue_date', 'total_fees', 'received_date', 'challan_number', 'sbte_forward_date'] as $field) {
        $modalFieldsPresent = $modalFieldsPresent && str_contains($modal, "'{$field}'");
    }
    sbte_assert($modalFieldsPresent, 'SBTE modal defines all six progressive fields');

    echo "All SBTE registration workflow checks passed.\n";
} finally {
    if ($institutionIds) {
        foreach ($institutionIds as $institutionId) {
            $delete = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ?');
            if ($delete) { $delete->bind_param('i', $institutionId); $delete->execute(); $delete->close(); }
        }
    }
    if ($studentIds) {
        $ids = implode(',', array_map('intval', array_values($studentIds)));
        $conn->query("DELETE FROM student_sbte_registrations WHERE student_id IN ({$ids})");
        $conn->query("DELETE FROM students WHERE id IN ({$ids})");
    }
    if ($sessionIds) {
        $ids = implode(',', array_map('intval', array_values($sessionIds)));
        $conn->query("DELETE FROM academic_sessions WHERE id IN ({$ids})");
    }
    if ($institutionIds) {
        $ids = implode(',', array_map('intval', array_values($institutionIds)));
        $conn->query("DELETE FROM institutions WHERE id IN ({$ids})");
    }
}
