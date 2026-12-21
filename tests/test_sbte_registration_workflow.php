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
    sbte_assert(count($saved['registration']['payments'] ?? []) === 1, 'Legacy fee fields are stored as the primary registration fee round');

    $paymentEntries = [
        ['amount' => '4500', 'bank_submission_date' => '2026-10-02', 'challan_number' => "CH-{$suffix}"],
        ['amount' => '750', 'bank_submission_date' => '2026-10-03', 'challan_number' => "LATE-CH-{$suffix}"],
    ];
    $tooManyPayments = array_fill(0, 5, ['amount' => '100', 'bank_submission_date' => '2026-10-03', 'challan_number' => "EXTRA-{$suffix}"]);
    sbte_assert(($serviceA->save($studentIds['A'], $sessionIds['A'], [
        'registration_form_number' => $registrationNumber,
        'form_issue_date' => '2026-10-01',
        'payments' => $tooManyPayments,
    ], 0, 'dev_test@example.invalid')['status'] ?? '') === 'error', 'A registration cannot exceed the primary fee plus three late-fee rounds');
    $duplicateChallans = $paymentEntries;
    $duplicateChallans[1]['challan_number'] = $duplicateChallans[0]['challan_number'];
    sbte_assert(($serviceA->save($studentIds['A'], $sessionIds['A'], [
        'registration_form_number' => $registrationNumber,
        'form_issue_date' => '2026-10-01',
        'payments' => $duplicateChallans,
    ], 0, 'dev_test@example.invalid')['status'] ?? '') === 'error', 'Duplicate challan numbers are rejected within one registration');
    $incompleteLateFee = $paymentEntries;
    $incompleteLateFee[1]['challan_number'] = '';
    sbte_assert(($serviceA->save($studentIds['A'], $sessionIds['A'], [
        'registration_form_number' => $registrationNumber,
        'form_issue_date' => '2026-10-01',
        'payments' => $incompleteLateFee,
        'form_returned_date' => '2026-10-04',
        'sbte_forward_date' => '2026-10-05',
    ], 0, 'dev_test@example.invalid')['status'] ?? '') === 'error', 'A registration cannot be sent to SBTE with an incomplete late-fee round');

    $saved = $serviceA->save($studentIds['A'], $sessionIds['A'], [
        'registration_form_number' => $registrationNumber,
        'form_issue_date' => '2026-10-01',
        'payments' => $paymentEntries,
        'form_returned_date' => '2026-10-04',
    ], 0, 'dev_test@example.invalid');
    sbte_assert(($saved['registration']['lifecycle_status']['key'] ?? '') === 'received', 'Returned form not yet forwarded is reported as REG Received');
    sbte_assert(count($saved['registration']['payments'] ?? []) === 2 && ($saved['registration']['payments'][1]['fee_type'] ?? '') === 'late_fee', 'A late fee round is stored after the primary registration fee');

    $returned = ['registration_form_number'=>$registrationNumber,'form_issue_date'=>'2026-10-01',
        'payments'=>$paymentEntries,'form_returned_date'=>'2026-10-04'];
    foreach ([['payments'=>[]], ['revision'=>'stale'], ['form_returned_date'=>'']] as $invalid) {
        sbte_assert($serviceA->save($studentIds['A'],$sessionIds['A'],$invalid+$returned,0,'dev_test@example.invalid')['status']==='error','Protect returned registration');
    }
    sbte_assert($serviceA->bulkForward([$studentIds['A']],$sessionIds['A'],date('Y-m-d',strtotime('+1 day')),0,'dev_test@example.invalid')['status']==='error','Reject future dispatch');
    $bulkForward = $serviceA->bulkForward([$studentIds['A']], $sessionIds['A'], '2026-10-05', 0, 'dev_test@example.invalid');
    sbte_assert(($bulkForward['status'] ?? '') === 'success' && ($bulkForward['sent_count'] ?? 0) === 1, 'Returned SBTE applications can be sent in bulk');
    sbte_assert(($serviceB->bulkForward([$studentIds['A']], $sessionIds['A'], '2026-10-05', 0, 'dev_test@example.invalid')['status'] ?? '') === 'error', 'Bulk SBTE dispatch fails closed across tenants');
    $saved = $serviceA->get($studentIds['A'], $sessionIds['A']);
    sbte_assert(($saved['registration']['total_fees'] ?? '') === '4500.00', 'SBTE progress can be completed in a later save');
    sbte_assert(($saved['registration']['lifecycle_status']['key'] ?? '') === 'sent', 'Completed lifecycle is reported as sent to SBTE');
    sbte_assert($serviceA->save($studentIds['A'],$sessionIds['A'],$returned,0,'dev_test@example.invalid')['status']==='error','Stale save cannot undo dispatch');
    $cohortUpdate=$conn->prepare('UPDATE students SET status=? WHERE institution_id=? AND id=?');
    foreach (['inactive','graduated','suspended','active'] as $state) {
        $cohortUpdate->bind_param('sii',$state,$institutionIds['A'],$studentIds['A']);
        $cohortUpdate->execute();
        $scope=['session_id'=>$sessionIds['A']];
        sbte_assert(count($serviceA->buildReport($scope)['rows'])===(int)($state==='active')
            && count($serviceA->buildReport(['cohort'=>'history']+$scope)['rows'])===1,'Active and historical registration cohorts');
    }
    $statusCounts = $serviceA->getStatusCounts(['session' => $sessionIds['A'], 'status' => 'all']);
    sbte_assert(($statusCounts['sent'] ?? 0) === 1 && ($statusCounts['total'] ?? 0) === 1, 'SBTE summary counts the sent registration in the selected session');
    sbte_assert(array_key_exists('overdue', $statusCounts), 'SBTE dashboard summary includes overdue form returns');
    $report = $serviceA->buildReport(['session_id' => $sessionIds['A'], 'registration_status' => 'sent']);
    sbte_assert(count($report['rows']) === 1 && ($report['rows'][0]['lifecycle_status'] ?? '') === 'sent', 'SBTE report returns the matching sent registration');
    sbte_assert((float)($report['rows'][0]['total_fees'] ?? 0) === 5250.0 && (float)($report['rows'][0]['late_fee_total'] ?? 0) === 750.0 && (int)($report['rows'][0]['payment_rounds'] ?? 0) === 2, 'SBTE report totals the registration and late fee rounds');
    $challanSearch = $serviceA->buildReport(['session_id' => $sessionIds['A'], 'search' => "LATE-CH-{$suffix}"]);
    sbte_assert(($challanSearch['total'] ?? 0) === 1, 'SBTE report search finds a student by any late-fee challan number');
    $pagedReport = $serviceA->buildReport(['session_id' => $sessionIds['A'], 'registration_status' => 'sent'], 1, 0);
    sbte_assert(($pagedReport['total'] ?? 0) === 1 && ($pagedReport['limit'] ?? 0) === 1 && ($pagedReport['offset'] ?? -1) === 0, 'SBTE report returns server-side pagination metadata');
    sbte_assert(($report['summary']['sent'] ?? 0) === 1 && count($report['breakdown']) === 1, 'SBTE report builds lifecycle and cohort summaries');
    sbte_assert((float)($report['summary']['late_fees'] ?? 0) === 750.0 && (int)($report['summary']['students_with_late_fees'] ?? 0) === 1, 'SBTE report summary includes late-fee amounts and affected students');
    sbte_assert(array_key_exists('technology_name', $report['breakdown'][0]) && array_key_exists('sent_rate', $report['breakdown'][0]) && array_key_exists('overdue', $report['breakdown'][0]), 'SBTE cohort summary provides export-ready technology, rates, and overdue totals');
    $summaryExport = (new PreviewService($conn, $institutionIds['A'], $sessionIds['A'], new DateTimeZone('Asia/Karachi')))->resolvePreviewData(
        'sbte_registration_summary',
        'csv',
        ['session_id' => $sessionIds['A']],
        'DEV TEST Institution'
    );
    sbte_assert(($summaryExport['source'] ?? '') === 'sbte_registration_summary' && count($summaryExport['rows'] ?? []) === 1, 'SBTE technology and class summary produces a dedicated CSV preview payload');
    $registrationExport = (new PreviewService($conn, $institutionIds['A'], $sessionIds['A'], new DateTimeZone('Asia/Karachi')))->resolvePreviewData(
        'sbte_registration_reports',
        'csv',
        ['session_id' => $sessionIds['A'], 'registration_status' => 'sent'],
        'DEV TEST Institution'
    );
    sbte_assert(count($registrationExport['rows'] ?? []) === 2 && ($registrationExport['rows'][1]['fee_round'] ?? '') === 'Late Fee 1', 'SBTE register export outputs one auditable row per fee challan');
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
    $academicReceivedDirectory = (new StudentService($conn, $institutionIds['A'], null, new DateTimeZone('Asia/Karachi')))->getStudentsPaginated([
        'session' => 'all',
        'status' => 'all',
        'context' => 'academic',
        'sbte_status' => 'received',
        'page' => 1,
        'limit' => 24,
    ], [], false);
    sbte_assert(
        ($academicReceivedDirectory['total'] ?? 0) === 1
        && ($academicReceivedDirectory['students'][0]['sbte_lifecycle_status'] ?? '') === 'sent',
        'Academic registration received filter includes forms already forwarded to SBTE'
    );

    sbte_assert($academicReceivedDirectory['sbte_counts']['received'] === 1, 'Academic card includes dispatched registrations');
    $roster = new StudentService($conn, $institutionIds['A'], null, new DateTimeZone('Asia/Karachi'));
    $base = ['session'=>'all', 'status'=>'all', 'context'=>'examination', 'limit'=>12];
    $extra = $conn->prepare("INSERT INTO students (institution_id,session_id,roll_no,name,gender,status)
        VALUES (?,?,?,'DEV_TEST extra','Other','active')");
    for ($n=1; $n<=24; $n++) {
        $roll = "DEV_TEST_{$suffix}_{$n}";
        $extra->bind_param('iis',$institutionIds['A'],$sessionIds['A'],$roll);
        $extra->execute();
        $studentIds[] = $extra->insert_id;
    }
    $extra->close();
    $last = $roster->getStudentsPaginated($base + ['page'=>3], [], false);
    sbte_assert(count($last['students']) === 1 && $last['sbte_counts']['all'] === 25 && $last['total'] === 25,
        'Count all students across pages');
    $sent = $roster->getStudentsPaginated($base + ['sbte_status'=>'sent'], [], false);
    sbte_assert($sent['total'] === 1 && $sent['sbte_counts']['sent'] === 1 && $sent['sbte_counts']['not_issued'] === 24
        && $sent['sbte_counts']['all'] === 25, 'Status selection preserves counts for the other cards');
    $matches = $roster->getStudentsPaginated($base + ['search_roll'=>'extra'], [], false);
    sbte_assert($matches['sbte_counts']['all'] === 24 && $matches['sbte_counts']['sent'] === 0, 'Cards follow roster search');
    $restricted = $roster->getStudentsPaginated($base, [], true);
    sbte_assert(array_sum($restricted['sbte_counts']) === 0, 'No counts outside assigned programs');

    require __DIR__.'/fixtures/sbte_corrections.php';

    $controller = file_get_contents(__DIR__ . '/../student_management/students.php') ?: '';
    $table = file_get_contents(__DIR__ . '/../student_management/views/students/student_table.php') ?: '';
    $exportModal = file_get_contents(__DIR__ . '/../student_management/views/students/modals/student_export_modal.php') ?: '';
    $modal = file_get_contents(__DIR__ . '/../student_management/views/students/modals/sbte_registration_modal.php') ?: '';
    $toolbar = file_get_contents(__DIR__ . '/../student_management/views/students/modals/bulk_floating_toolbar.php') ?: '';
    $studentsJs = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js') ?: '';
    $reportController = file_get_contents(__DIR__ . '/../student_management/sbte_registration_reports.php') ?: '';
    $reportView = file_get_contents(__DIR__ . '/../student_management/views/sbte_registration_reports/reports_layout.php') ?: '';
    $summaryController = file_get_contents(__DIR__ . '/../student_management/sbte_registration_summary.php') ?: '';
    $summaryView = file_get_contents(__DIR__ . '/../student_management/views/sbte_registration_summary/summary_layout.php') ?: '';
    $preview = file_get_contents(__DIR__ . '/../student_management/preview.php') ?: '';
    $sidebar = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php') ?: '';
    sbte_assert(str_contains($controller, "checkPermission('exam_students_manage')") && str_contains($controller, 'sbte_registration_save'), 'SBTE writes use Examination Students write access');
    sbte_assert(str_contains($controller, 'sbte_bulk_forward') && str_contains($toolbar, 'floatBtnSbte') && str_contains($studentsJs, 'openBulkSbteForward'), 'Examination roster exposes permission-gated bulk Send to SBTE');
    sbte_assert(!str_contains($controller, 'save_bulk_performance') && !str_contains($toolbar, 'Marks Entry') && !str_contains($studentsJs, 'prepareBulkPerformance'), 'Student directories no longer expose the retired bulk Marks Entry workflow');
    sbte_assert(str_contains($table, 'js-btn-sbte-registration') && str_contains($table, 'SBTE Registration'), 'Examination student actions expose SBTE Registration');
    sbte_assert(str_contains($table, "'all' => ['Total Students'") && str_contains($table, 'sbte-summary-grid is-five') && str_contains($table, 'Bank Details') && str_contains($table, 'Sent to SBTE'), 'Examination roster exposes five responsive SBTE summary cards and registration-specific columns');
    $academicCardStart = strpos($table, '$academicSbteSummaryCards');
    $academicCardEnd = strpos($table, '<?php if (!empty($is_examination_context))', $academicCardStart ?: 0);
    $academicCardBlock = $academicCardStart !== false && $academicCardEnd !== false
        ? substr($table, $academicCardStart, $academicCardEnd - $academicCardStart)
        : '';
    sbte_assert(str_contains($academicCardBlock, 'Total Students') && str_contains($academicCardBlock, 'Registration Received') && !str_contains($academicCardBlock, "'sent'"), 'Academic roster exposes only the requested four registration cards');
    sbte_assert(str_contains($exportModal, "(\$students_context ?? 'academic') !== 'admission'") && str_contains($exportModal, 'SBTE Registration Status'), 'Academic student exports offer registration status and lifecycle dates');
    $modalFieldsPresent = true;
    foreach (['registration_form_number', 'form_issue_date', 'payments[', '[amount]', '[bank_submission_date]', '[challan_number]', 'form_returned_date', 'sbte_forward_date'] as $field) {
        $modalFieldsPresent = $modalFieldsPresent && str_contains($modal, $field);
    }
    sbte_assert($modalFieldsPresent, 'SBTE modal defines the lifecycle fields and repeatable fee details');
    sbte_assert(str_contains($modal, 'col-md-4') && str_contains($modal, 'Registration Fee') && str_contains($modal, 'Late Fee'), 'SBTE modal places each three-field fee round in one row');
    sbte_assert(str_contains($modal, 'data-max-payments="4"') && str_contains($studentsJs, 'sbteAddLateFee'), 'SBTE modal supports one registration fee and up to three late-fee rounds');
    sbte_assert(str_contains($modal, 'data-sbte-requires-prerequisites') && str_contains($modal, 'Complete steps 1 and 2 to unlock the registration fee'), 'SBTE modal locks fee rounds behind steps 1 and 2');
    sbte_assert(str_contains($studentsJs, 'sbtePrerequisiteFields') && str_contains($studentsJs, 'data-sbte-requires-prerequisites'), 'SBTE modal unlocks steps 3–5 when steps 1 and 2 are complete');
    sbte_assert(str_contains($modal, 'sbteFormReturnedToggle') && str_contains($modal, 'sbteSentToggle'), 'SBTE modal exposes returned and sent status controls');
    sbte_assert(str_contains($reportController, "checkPermission('exam_students')") && str_contains($reportController, 'buildReport'), 'SBTE reports enforce examination access and use the domain service');
    sbte_assert(str_contains($reportView, 'admission_reports.css') && str_contains($reportView, 'Overdue Returns') && str_contains($reportView, 'sbte_registration_summary.php'), 'SBTE register reuses the Admission Reports UI and links its separate summary page');
    sbte_assert(str_contains($reportView, 'search-input-wrapper w-100') && str_contains($reportView, 'sbteReportSearch'), 'SBTE report search enhancer is contained without breaking the filter grid');
    sbte_assert(str_contains($reportView, 'sbteReportPerPage') && str_contains($reportView, 'SBTE registration report pagination') && !str_contains($reportView, 'Showing the first'), 'SBTE report provides filter-preserving pagination and page-size controls');
    sbte_assert(str_contains($summaryController, "checkPermission('exam_students')") && str_contains($summaryView, 'Export Summary') && str_contains($summaryView, 'Sent Rate'), 'Technology and class summary has its own permission-gated page and export UI');
    sbte_assert(str_contains($preview, "'sbte_registration_summary'") && str_contains($sidebar, 'sbte_registration_reports.php') && str_contains($reportView, 'sbte_registration_summary.php'), 'SBTE summary is available through Board Registration & Reports and its export is audited');

    echo "All SBTE registration workflow checks passed.\n";
} finally {
    if ($institutionIds) {
        foreach ($institutionIds as $institutionId) {
            foreach (['sbte_dispatch_corrections','audit_events','users'] as $tableName) {
                $cleanup=$conn->prepare("DELETE FROM $tableName WHERE institution_id=?");
                $cleanup->bind_param('i',$institutionId);
                $cleanup->execute();
            }
            $delete = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ?');
            if ($delete) { $delete->bind_param('i', $institutionId); $delete->execute(); $delete->close(); }
        }
    }
    if ($studentIds) {
        $ids = implode(',', array_map('intval', array_values($studentIds)));
        $conn->query("DELETE sfe FROM student_sbte_fee_entries sfe JOIN student_sbte_registrations r ON r.id = sfe.registration_id AND r.institution_id = sfe.institution_id WHERE r.student_id IN ({$ids})");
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
