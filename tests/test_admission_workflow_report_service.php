<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionWorkflowReportService.php';
require_once __DIR__ . '/../includes/PreviewService.php';

$passed = 0;
$failed = 0;
function workflowReportAssert(bool $condition, string $message): void {
    global $passed, $failed;
    $condition ? $passed++ : $failed++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
}

try {
    $context = $conn->query("SELECT i.id AS institution_id, i.active_session_id FROM institutions i WHERE i.approval_status = 'approved' AND i.active_session_id IS NOT NULL ORDER BY i.id LIMIT 1")->fetch_assoc();
    if (!$context) throw new RuntimeException('No approved institution with an active session is available.');
    $institutionId = (int)$context['institution_id'];
    $sessionId = (int)$context['active_session_id'];
    $timezone = new DateTimeZone('Asia/Karachi');
    $service = new AdmissionWorkflowReportService($conn, $institutionId, $sessionId, $timezone);
    $report = $service->build(['session_id' => $sessionId]);
    workflowReportAssert(
        !array_filter($report['rows'], static fn(array $row): bool => ($row['admission_type'] ?? '') === 'promotion'),
        'Promotion lifecycle rows are excluded from admission intake reporting'
    );
    workflowReportAssert(
        str_contains((string)$report['metadata']['count_basis'], 'promotions excluded'),
        'Report metadata discloses the intake-only count basis'
    );
    workflowReportAssert(
        array_sum(array_intersect_key($report['summary'], array_flip(['awaiting_payment', 'details_missing', 'ready', 'confirmed']))) === count($report['rows']),
        'Unfiltered workflow rows reconcile to the four stage totals'
    );
    workflowReportAssert((float)$report['summary']['outstanding_required_amount'] >= 0, 'Outstanding required amount is non-negative');
    workflowReportAssert(
        array_sum($report['summary']['holds']) === count($report['rows']),
        'Every workflow record has exactly one hold state'
    );
    workflowReportAssert(
        $report['summary']['history_coverage_percent'] >= 0 && $report['summary']['history_coverage_percent'] <= 100,
        'Status-history coverage is explicitly bounded'
    );
    workflowReportAssert(
        $report['metadata']['history_duration_available'] === ($report['summary']['history_total'] > 0 && $report['summary']['history_recorded'] === $report['summary']['history_total']),
        'Duration availability is enabled only with complete status-history coverage'
    );

    $paymentGate = new AdmissionPaymentGateService($conn, $institutionId, $timezone);
    $recomputedOutstanding = 0.0;
    foreach ($report['rows'] as $row) {
        if ($row['stage'] !== 'awaiting_payment') continue;
        $eligibility = $paymentGate->getEligibility((int)$row['student_id']);
        $studentOutstanding = 0.0;
        $seen = [];
        foreach (array_merge($eligibility['admission_invoices'], $eligibility['tuition_first_invoices']) as $invoice) {
            $invoiceId = (int)$invoice['invoice_id'];
            if ($invoiceId < 1 || isset($seen[$invoiceId]) || strtolower((string)$invoice['invoice_status']) === 'cancelled') continue;
            $seen[$invoiceId] = true;
            $studentOutstanding += max(0.0, (float)$invoice['total_amount'] - (float)$invoice['paid_amount']);
        }
        workflowReportAssert(abs($studentOutstanding - (float)$row['outstanding_required_amount']) < 0.01, 'Awaiting-payment row matches authoritative required invoices');
        $recomputedOutstanding += $studentOutstanding;
    }
    workflowReportAssert(abs($recomputedOutstanding - (float)$report['summary']['outstanding_required_amount']) < 0.01, 'Outstanding summary reconciles to authoritative required invoices');

    $dashboard = $service->buildDashboardSnapshot();
    foreach (['awaiting_payment', 'details_missing', 'ready', 'confirmed'] as $stage) {
        workflowReportAssert(
            (int)$dashboard['summary'][$stage] === (int)$report['summary'][$stage],
            "Dashboard {$stage} KPI uses the workflow report definition"
        );
    }
    workflowReportAssert(
        (int)$dashboard['summary']['active_holds'] === (int)$report['summary']['holds']['active'] + (int)$report['summary']['holds']['expiring'],
        'Dashboard active holds include valid and expiring reservations only'
    );
    workflowReportAssert(
        !array_filter($dashboard['action_queue'], static fn(array $row): bool => ($row['stage'] ?? '') === 'confirmed'),
        'Dashboard action queue excludes confirmed admissions'
    );
    workflowReportAssert(count($dashboard['action_queue']) <= 8, 'Dashboard action queue remains bounded');
    foreach ($dashboard['program_capacity'] as $capacityRow) {
        workflowReportAssert(
            (int)$capacityRow['occupied'] === (int)$capacityRow['confirmed'] + (int)$capacityRow['provisional'] + (int)$capacityRow['online_reservations'],
            'Program capacity occupied count reconciles to its three sources'
        );
        workflowReportAssert(
            $capacityRow['available'] === null || (int)$capacityRow['available'] >= 0,
            'Program capacity never reports negative availability'
        );
    }
    workflowReportAssert(
        (int)$dashboard['online_applications']['total'] >= (int)$dashboard['online_applications']['approved'],
        'Online applications remain a separate bounded channel summary'
    );

    foreach (['awaiting_payment', 'details_missing', 'ready', 'confirmed'] as $stage) {
        $filtered = $service->build(['session_id' => $sessionId, 'stage' => $stage]);
        workflowReportAssert(count($filtered['rows']) === (int)$report['summary'][$stage], "{$stage} filter returns the matching stage records");
        workflowReportAssert(!array_filter($filtered['rows'], static fn(array $row): bool => $row['stage'] !== $stage), "{$stage} filter contains no other stages");
    }

    $options = $service->getFilterOptions();
    workflowReportAssert(!array_filter($options['sessions'], static fn(array $session): bool => !isset($session['id'], $session['session_name'])), 'Session options are structurally valid');
    workflowReportAssert(!array_filter($options['technologies'], static fn(array $technology): bool => !isset($technology['id'], $technology['name'])), 'Technology options are structurally valid');

    $previewService = new PreviewService($conn, $institutionId, $sessionId, $timezone);
    foreach (['csv', 'pdf'] as $docType) {
        $export = $previewService->resolvePreviewData('admission_workflow', $docType, ['session_id' => $sessionId], 'DEV_TEST Institution');
        workflowReportAssert(($export['source'] ?? '') === 'admission_workflow', strtoupper($docType) . ' uses the workflow preview source');
        workflowReportAssert((int)($export['total_records'] ?? -1) === count($report['rows']), strtoupper($docType) . ' rows reconcile to the workflow screen result');
        workflowReportAssert(
            (int)str_replace(',', '', (string)($export['summary_cards'][0]['value'] ?? '-1')) === (int)$report['summary']['awaiting_payment'],
            strtoupper($docType) . ' summary reconciles to the workflow service'
        );
        $historyDetail = array_values(array_filter($export['report_details'] ?? [], static fn(array $detail): bool => ($detail['label'] ?? '') === 'History Coverage'));
        workflowReportAssert(
            !empty($historyDetail) && (!empty($report['metadata']['history_duration_available']) || str_contains((string)$historyDetail[0]['value'], 'duration metrics unavailable')),
            strtoupper($docType) . ' discloses incomplete history instead of estimating duration'
        );
    }

    if (!empty($options['technologies'])) {
        $selectedTechnology = $options['technologies'][0];
        $filteredExport = $previewService->resolvePreviewData('admission_workflow', 'pdf', [
            'session_id' => $sessionId,
            'technology_id' => (int)$selectedTechnology['id'],
            'search' => 'PA-',
        ], 'DEV_TEST Institution');
        $details = array_column($filteredExport['report_details'], 'value', 'label');
        workflowReportAssert(($details['Technology'] ?? '') === (string)$selectedTechnology['name'], 'Workflow print names the selected technology filter');
        workflowReportAssert(($details['Search'] ?? '') === 'PA-', 'Workflow print discloses the active search filter');
    }

    foreach ([
        ['session_id' => 999999999, 'message' => 'Unknown or foreign session is rejected'],
        ['session_id' => $sessionId, 'stage' => 'invented', 'message' => 'Unknown workflow stage is rejected'],
        ['session_id' => $sessionId, 'hold_state' => 'invented', 'message' => 'Unknown hold state is rejected'],
        ['session_id' => $sessionId, 'technology_id' => 'bad', 'message' => 'Malformed technology identifier is rejected'],
    ] as $invalid) {
        $rejected = false;
        try {
            $service->build($invalid);
        } catch (InvalidArgumentException $e) {
            $rejected = true;
        }
        workflowReportAssert($rejected, $invalid['message']);
    }
} catch (Throwable $e) {
    $failed++;
    fwrite(STDERR, '[FAIL] Unexpected exception: ' . $e->getMessage() . PHP_EOL);
}

echo "\nAdmission workflow report checks: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
