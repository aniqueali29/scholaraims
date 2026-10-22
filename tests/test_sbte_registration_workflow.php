<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/SbteRegistrationService.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/PreviewService.php';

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
    sbte_assert(($saved['status'] ?? '') === 'success', 'A single SBTE field can be saved without completing the remaining milestones');
    sbte_assert(($saved['registration']['registration_form_number'] ?? '') === $registrationNumber, 'Registration form number is persisted');
    sbte_assert(($saved['registration']['form_issue_date'] ?? null) === null && ($saved['registration']['challan_number'] ?? null) === null, 'Uncompleted SBTE fields remain null');
    sbte_assert(($saved['registration']['lifecycle_status']['key'] ?? '') === 'not_issued', 'A record without an issue date is reported as not issued');
    $prematureDetails = $serviceA->save($studentIds['A'], $sessionIds['A'], [
        'registration_form_number' => $registrationNumber,
        'total_fees' => '4500',
    ], 0, 'dev_test@example.invalid');
    sbte_assert(($prematureDetails['status'] ?? '') === 'error', 'Steps 3–5 cannot be saved before the form number and issue date are complete');
    sbte_assert(($serviceA->save($studentIds['A'], $sessionIds['A'], ['sbte_forward_date' => '2026-10-05'], 0, 'dev_test@example.invalid')['status'] ?? '') === 'error', 'A form cannot be sent to SBTE before it is returned');

    $saved = $serviceA->save($studentIds['A'], $sessionIds['A'], [
        'registration_form_number' => $registrationNumber,
        'form_issue_date' => '2026-10-01',
        'total_fees' => '4500',
        'received_date' => '2026-10-02',
        'challan_number' => "CH-{$suffix}",
    ], 0, 'dev_test@example.invalid');
    sbte_assert(($saved['registration']['lifecycle_status']['key'] ?? '') === 'awaiting_return', 'Issued form without a return date is reported as awaiting return');

    $saved = $serviceA->save($studentIds['A'], $sessionIds['A'], [
        'registration_form_number' => $registrationNumber,
        'form_issue_date' => '2026-10-01',
        'total_fees' => '4500',
        'received_date' => '2026-10-02',
        'challan_number' => "CH-{$suffix}",
        'form_returned_date' => '2026-10-04',
    ], 0, 'dev_test@example.invalid');
    sbte_assert(($saved['registration']['lifecycle_status']['key'] ?? '') === 'received', 'Returned form not yet forwarded is reported as REG Received');

    $saved = $serviceA->save($studentIds['A'], $sessionIds['A'], [
        'registration_form_number' => $registrationNumber,
        'form_issue_date' => '2026-10-01',
        'total_fees' => '4500',
        'received_date' => '2026-10-02',
        'challan_number' => "CH-{$suffix}",
        'form_returned_date' => '2026-10-04',
        'sbte_forward_date' => '2026-10-05',
    ], 0, 'dev_test@example.invalid');
    sbte_assert(($saved['registration']['total_fees'] ?? '') === '4500.00', 'SBTE progress can be completed in a later save');
    sbte_assert(($saved['registration']['lifecycle_status']['key'] ?? '') === 'sent', 'Completed lifecycle is reported as sent to SBTE');
    $statusCounts = $serviceA->getStatusCounts(['session' => $sessionIds['A'], 'status' => 'all']);
    sbte_assert(($statusCounts['sent'] ?? 0) === 1 && ($statusCounts['total'] ?? 0) === 1, 'SBTE summary counts the sent registration in the selected session');
    $report = $serviceA->buildReport(['session_id' => $sessionIds['A'], 'registration_status' => 'sent']);
    sbte_assert(count($report['rows']) === 1 && ($report['rows'][0]['lifecycle_status'] ?? '') === 'sent', 'SBTE report returns the matching sent registration');
    sbte_assert(($report['summary']['sent'] ?? 0) === 1 && count($report['breakdown']) === 1, 'SBTE report builds lifecycle and cohort summaries');
    sbte_assert(array_key_exists('technology_name', $report['breakdown'][0]) && array_key_exists('sent_rate', $report['breakdown'][0]) && array_key_exists('overdue', $report['breakdown'][0]), 'SBTE cohort summary provides export-ready technology, rates, and overdue totals');
    $summaryExport = (new PreviewService($conn, $institutionIds['A'], $sessionIds['A'], new DateTimeZone('Asia/Karachi')))->resolvePreviewData(
        'sbte_registration_summary',
        'csv',
        ['session_id' => $sessionIds['A']],
        'DEV TEST Institution'
    );
    sbte_assert(($summaryExport['source'] ?? '') === 'sbte_registration_summary' && count($summaryExport['rows'] ?? []) === 1, 'SBTE technology and class summary produces a dedicated CSV preview payload');
    sbte_assert(($serviceA->save($studentIds['A'], $sessionIds['A'], ['form_issue_date' => '2026-02-31'], 0, 'dev_test@example.invalid')['status'] ?? '') === 'error', 'Invalid SBTE dates are rejected');
    sbte_assert(($serviceB->get($studentIds['A'], $sessionIds['A'])['status'] ?? '') === 'error', 'SBTE registration reads fail closed across tenants');
    sbte_assert(count($serviceB->buildReport(['session_id' => $sessionIds['A']])['rows']) === 0, 'SBTE report returns no cross-tenant session records');

    $directory = (new StudentService($conn, $institutionIds['A'], $sessionIds['A'], new DateTimeZone('Asia/Karachi')))->getStudentsPaginated([
        'session' => $sessionIds['A'],
        'status' => 'all',
        'context' => 'examination',
        'sbte_status' => 'sent',
        'page' => 1,
        'limit' => 24,
    ], [], false);
    sbte_assert(array_key_exists('total', $directory), 'Examination roster accepts the tenant-scoped Sent to SBTE report filter');
    $allSessionDirectory = (new StudentService($conn, $institutionIds['A'], null, new DateTimeZone('Asia/Karachi')))->getStudentsPaginated([
        'session' => 'all',
        'status' => 'all',
        'context' => 'examination',
        'sbte_status' => 'sent',
        'page' => 1,
        'limit' => 24,
    ], [], false);
    sbte_assert(($allSessionDirectory['total'] ?? 0) === 1 && ($allSessionDirectory['students'][0]['sbte_lifecycle_status'] ?? '') === 'sent', 'Sent to SBTE report returns the matching tenant student and derived status');

    $controller = file_get_contents(__DIR__ . '/../student_management/students.php') ?: '';
    $table = file_get_contents(__DIR__ . '/../student_management/views/students/student_table.php') ?: '';
    $modal = file_get_contents(__DIR__ . '/../student_management/views/students/modals/sbte_registration_modal.php') ?: '';
    $studentsJs = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js') ?: '';
    $reportController = file_get_contents(__DIR__ . '/../student_management/sbte_registration_reports.php') ?: '';
    $reportView = file_get_contents(__DIR__ . '/../student_management/views/sbte_registration_reports/reports_layout.php') ?: '';
    $summaryController = file_get_contents(__DIR__ . '/../student_management/sbte_registration_summary.php') ?: '';
    $summaryView = file_get_contents(__DIR__ . '/../student_management/views/sbte_registration_summary/summary_layout.php') ?: '';
    $preview = file_get_contents(__DIR__ . '/../student_management/preview.php') ?: '';
    $sidebar = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php') ?: '';
    sbte_assert(str_contains($controller, "checkPermission('exam_students_manage')") && str_contains($controller, 'sbte_registration_save'), 'SBTE writes use Examination Students write access');
    sbte_assert(str_contains($table, 'js-btn-sbte-registration') && str_contains($table, 'SBTE Registration'), 'Examination student actions expose SBTE Registration');
    sbte_assert(str_contains($table, 'sbte-summary-grid') && str_contains($table, 'Bank Details') && str_contains($table, 'Sent to SBTE'), 'Examination roster exposes SBTE summary cards and registration-specific columns');
    $modalFieldsPresent = true;
    foreach (['registration_form_number', 'form_issue_date', 'total_fees', 'received_date', 'challan_number', 'form_returned_date', 'sbte_forward_date'] as $field) {
        $modalFieldsPresent = $modalFieldsPresent && str_contains($modal, $field);
    }
    sbte_assert($modalFieldsPresent, 'SBTE modal defines all seven progressive milestones');
    sbte_assert(str_contains($modal, 'data-sbte-requires-prerequisites') && str_contains($modal, 'Complete steps 1 and 2 to unlock steps 3–5'), 'SBTE modal locks steps 3–5 behind steps 1 and 2');
    sbte_assert(str_contains($studentsJs, 'sbtePrerequisiteFields') && str_contains($studentsJs, 'data-sbte-requires-prerequisites'), 'SBTE modal unlocks steps 3–5 when steps 1 and 2 are complete');
    sbte_assert(str_contains($modal, 'sbteFormReturnedToggle') && str_contains($modal, 'sbteSentToggle'), 'SBTE modal exposes returned and sent status controls');
    sbte_assert(str_contains($reportController, "checkPermission('exam_students')") && str_contains($reportController, 'buildReport'), 'SBTE reports enforce examination access and use the domain service');
    sbte_assert(str_contains($reportView, 'admission_reports.css') && str_contains($reportView, 'Overdue Returns') && str_contains($reportView, 'sbte_registration_summary.php'), 'SBTE register reuses the Admission Reports UI and links its separate summary page');
    sbte_assert(str_contains($reportView, 'search-input-wrapper w-100') && str_contains($reportView, 'sbteReportSearch'), 'SBTE report search enhancer is contained without breaking the filter grid');
    sbte_assert(str_contains($summaryController, "checkPermission('exam_students')") && str_contains($summaryView, 'Export Summary') && str_contains($summaryView, 'Sent Rate'), 'Technology and class summary has its own permission-gated page and export UI');
    sbte_assert(str_contains($preview, "'sbte_registration_summary'") && str_contains($sidebar, 'sbte_registration_summary.php'), 'SBTE summary is available from the examination sidebar and its export is audited');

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
