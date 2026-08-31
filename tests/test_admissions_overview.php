<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionsService.php';

function admissions_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: $message\n");
        exit(1);
    }
}

$institution = $conn->query('SELECT id FROM institutions ORDER BY id ASC LIMIT 1')->fetch_assoc();
admissions_assert(is_array($institution), 'No institution is available for the read-only admissions check.');

$service = new AdmissionsService($conn, (int)$institution['id']);
$overview = $service->getOverview([
    'search' => "DEV_TEST_%_'",
    'status' => 'not-a-status',
    'session_id' => 'not-a-session',
], 1, 1);

admissions_assert(array_key_exists('submissions', $overview), 'Admissions overview did not return submissions.');
admissions_assert($overview['status_filter'] === '', 'Invalid status filter was not rejected.');
admissions_assert($overview['session_filter'] === 0, 'Invalid session filter was not rejected.');
admissions_assert(($service->updateStatus(0, 'not-a-status', null, 'DEV_TEST_automation@example.invalid')['success'] ?? true) === false, 'Invalid admission status was accepted.');

echo "Admissions overview checks passed.\n";
