<?php
/** Subject CSV validation boundaries without persistent data fixtures. */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/TimetableService.php';

function csv_assert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException("ASSERTION FAILED: $message");
}

function csv_upload(string $contents, array &$temporaryFiles): array
{
    $path = tempnam(sys_get_temp_dir(), 'sa_subject_csv_');
    if ($path === false || file_put_contents($path, $contents) === false) {
        throw new RuntimeException('Unable to create CSV test fixture.');
    }
    $temporaryFiles[] = $path;
    return [
        'name' => 'subjects.csv',
        'type' => 'text/csv',
        'tmp_name' => $path,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($path),
    ];
}

$temporaryFiles = [];
$testExitCode = 0;

try {
    $institution = $conn->query('SELECT id FROM institutions ORDER BY id LIMIT 1')->fetch_assoc();
    csv_assert((int)($institution['id'] ?? 0) > 0, 'A local institution is required for the CSV boundary test.');
    $institutionId = (int)$institution['id'];
    $service = new TimetableService($conn, $institutionId);
    $email = 'dev_test_subject_csv@example.invalid';

    $missingHeader = csv_upload("Wrong,Headers\nValue,Value\n", $temporaryFiles);
    $missingHeaderResult = $service->importSubjectsCsv($missingHeader, $email, false, []);
    csv_assert($missingHeaderResult['status'] === 'error', 'Missing required headers must fail.');
    csv_assert(str_contains($missingHeaderResult['message'], "CSV column 'subject' is required."), 'Missing Subject header must be reported.');

    $oversized = csv_upload(str_repeat('x', (2 * 1024 * 1024) + 1), $temporaryFiles);
    $oversizedResult = $service->importSubjectsCsv($oversized, $email, false, []);
    csv_assert($oversizedResult['status'] === 'error', 'Files larger than 2 MB must fail.');
    csv_assert(str_contains($oversizedResult['message'], 'exceeds maximum allowed limit'), 'File-size rejection must explain the 2 MB boundary.');

    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $finalSubject = "DEV_TEST_CSV_ROW_501_$suffix";
    $rows = ["\xEF\xBB\xBFSubject,Class"];
    for ($row = 1; $row <= 500; $row++) $rows[] = ",DEV_TEST_CSV_CLASS_$suffix";
    $rows[] = "$finalSubject,DEV_TEST_CSV_CLASS_$suffix";
    $rowLimit = csv_upload(implode("\n", $rows) . "\n", $temporaryFiles);
    $rowLimitResult = $service->importSubjectsCsv($rowLimit, $email, false, []);
    csv_assert($rowLimitResult['status'] === 'error', 'A file with no valid rows inside the limit must fail.');
    csv_assert(str_contains($rowLimitResult['message'], 'Import stopped at the 500-row limit.'), 'The 500-row limit must be reported.');

    $check = $conn->prepare('SELECT COUNT(*) AS total FROM subjects WHERE institution_id = ? AND subject_name = ?');
    $check->bind_param('is', $institutionId, $finalSubject);
    $check->execute();
    csv_assert((int)$check->get_result()->fetch_assoc()['total'] === 0, 'Row 501 must not be imported.');
    $check->close();

    echo "Subject CSV boundary verification passed.\n";
} catch (Throwable $e) {
    echo "ERROR: {$e->getMessage()}\n";
    $testExitCode = 1;
} finally {
    foreach ($temporaryFiles as $path) {
        if (is_file($path)) unlink($path);
    }
}

exit($testExitCode);
