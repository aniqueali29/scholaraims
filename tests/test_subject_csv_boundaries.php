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

    $class = $conn->prepare("SELECT class_name FROM academic_classes WHERE institution_id=? AND is_active=1 ORDER BY id LIMIT 1");
    $class->execute([$institutionId]);
    $className = $class->get_result()->fetch_assoc()['class_name'] ?? '';
    csv_assert($className !== '', 'An active test class is required.');
    $previewName = 'DEV_TEST_PREVIEW_' . $suffix;
    $previewFile = csv_upload("Subject,Code,Class,Section\n"
        . "$previewName,GEN $suffix,$className,A\n"
        . "$previewName,GEN $suffix,$className,A\n"
        . "$previewName,ENG $suffix,$className,B\n"
        . "DEV_TEST_CONFLICT_$suffix,GEN $suffix,$className,A\n", $temporaryFiles);
    $conflictFile = csv_upload("Subject,Class,Code,Section\n"
        . "$previewName,$className,TEST1,A\n$previewName,$className,TEST2,A\n"
        . "$previewName,$className,TEST1,DEV_TEST_UNKNOWN\n", $temporaryFiles);
    $conflicts = $service->previewSubjectsCsv($conflictFile, false, []);
    csv_assert($conflicts['counts']['error'] === 3, 'Both conflicting rows and the unknown section must be blocked.');
    $similarFile = csv_upload("Subject,Class\n$previewName-I,$className\n$previewName – I,$className\n", $temporaryFiles);
    $similarPlan = $service->previewSubjectsCsv($similarFile, false, []);
    csv_assert($similarPlan['counts']['warning'] === 1 && str_contains($similarPlan['rows'][1]['note'], 'Similar'), 'Near matches require review.');
    $plan = $service->previewSubjectsCsv($previewFile, false, []);
    csv_assert($plan['counts'] === ['ready'=>2,'warning'=>0,'duplicate'=>1,'error'=>1], 'Allow separate codes while rejecting collisions in one scope.');
    csv_assert($plan['rows'][2]['code'] === "ENG $suffix", 'Preview must retain mapping codes.');
    $changed = csv_upload("Subject,Class\n$previewName,$className\n", $temporaryFiles);
    $stale = $service->importSubjectsCsv($changed, $email, false, [], $plan['digest'], false);
    csv_assert($stale['status'] === 'error' && str_contains($stale['message'], 'changed'), 'A changed upload requires a fresh scan.');
    foreach (['subjects','subject_catalog'] as $table) {
        $untouched = $conn->prepare("SELECT COUNT(*) FROM $table WHERE institution_id=? AND subject_name=?");
        $untouched->execute([$institutionId, $previewName]);
        csv_assert((int)$untouched->get_result()->fetch_column() === 0, 'Scan and stale confirmation must leave both tables unchanged.');
    }
    $conn->begin_transaction();
    try {
        $programs = $conn->prepare('SELECT t.id FROM technologies t JOIN departments d ON d.id=t.dept_id WHERE d.institution_id=? ORDER BY t.id LIMIT 2');
        $programs->execute([$institutionId]);
        $ids = array_map('intval', array_column($programs->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
        csv_assert(count($ids) === 2, 'Two programs are needed for the cross-program test.');
        [$a, $b] = $ids;
        $header = "Subject,Class,Program ID,Code,Type,Credit Hours,Weekly Periods\n";
        $two = csv_upload($header . "$previewName,$className,$a,GEN $suffix,theory,1,1\n"
            . "$previewName,$className,$b,ENG $suffix,both,2,4\n", $temporaryFiles);
        $created = $service->importSubjectsCsv($two, $email, false, []);
        csv_assert($created['created'] === 2, 'Two programs must share one catalog entry with different teaching details.');
        $eligible = $service->getSubjectTeachers(false, [], $a);
        csv_assert(!empty($eligible), 'An assigned teacher is required for CSV review tests.');
        $teacherId = (int)$eligible[0]['id'];
        $assignment = csv_upload("Subject,Class,Program ID,Teacher ID\n$previewName,$className,$a,$teacherId\n", $temporaryFiles);
        $teacherPlan = $service->previewSubjectsCsv($assignment, false, []);
        csv_assert($teacherPlan['counts']['warning'] === 1 && str_contains($teacherPlan['rows'][0]['note'], 'teacher'), 'Show proposed teacher changes before writing.');
        $readTeacher = $conn->prepare('SELECT teacher_id FROM subjects WHERE institution_id=? AND subject_name=? AND technology_id=?');
        $service->importSubjectsCsv($assignment, $email, false, []);
        $readTeacher->execute([$institutionId,$previewName,$a]);
        csv_assert($readTeacher->get_result()->fetch_column() === null, 'Teacher changes must require approval.');
        $service->importSubjectsCsv($assignment, $email, false, [], null, true);
        $readTeacher->execute([$institutionId,$previewName,$a]);
        csv_assert((int)$readTeacher->get_result()->fetch_column() === $teacherId, 'Approved assignment was not saved.');
        $blank = csv_upload("Subject,Class,Program ID,Teacher ID\n$previewName,$className,$a,\n", $temporaryFiles);
        csv_assert($service->previewSubjectsCsv($blank, false, [])['counts']['duplicate'] === 1, 'Blank teacher must preserve the saved teacher.');
        $readTeacher->close();
        $edit = csv_upload($header . "$previewName,$className,$b,LAB $suffix,practical,2,6\n", $temporaryFiles);
        $deniedPlan = $service->previewSubjectsCsv($edit, true, [$a]);
        csv_assert($deniedPlan['counts']['error'] === 1, 'Updates must respect program permissions.');
        $skip = $service->importSubjectsCsv($edit, $email, false, []);
        csv_assert($skip['updated'] === 0 && $skip['skipped_counts']['warning'] === 1, 'Existing mappings require opt-in.');
        $apply = $service->importSubjectsCsv($edit, $email, false, [], null, true);
        csv_assert($apply['updated'] === 1 && $apply['created'] === 0, 'Apply only the changed mapping.');
        $check = $conn->prepare('SELECT catalog_id,code,subject_type,credit_hours,weekly_periods FROM subjects WHERE institution_id=? AND subject_name=? ORDER BY technology_id');
        $check->execute([$institutionId,$previewName]);
        [$one,$other] = $check->get_result()->fetch_all(MYSQLI_NUM);
        csv_assert($one[0] === $other[0] && array_slice($one,1) === ["GEN $suffix",'theory',1,1]
            && array_slice($other,1) === ["LAB $suffix",'practical',2,6], 'Updating one mapping must preserve its sibling.');
        csv_assert($service->previewSubjectsCsv($edit, false, [])['counts']['duplicate'] === 1, 'Re-import must be idempotent.');
        $stream = fopen('php://temp', 'w+');
        $name = "=DEV_TEST_CSV_$suffix";
        $code = 'TTQ-111 / ' . substr($suffix, 0, 8);
        TimetableService::writeSubjectsCsv($stream, [
            ['subject_name' => $name, 'class_name' => $className, 'code' => $code, 'subject_type' => 'theory'],
            ['subject_name' => "DEV_TEST_ENG_$suffix", 'class_name' => $className, 'code' => 'ENG ' . substr($suffix, 0, 8)],
        ]);
        rewind($stream);
        $body = stream_get_contents($stream);
        fclose($stream);
        csv_assert(str_contains($body, "'" . $name), 'Export must neutralize spreadsheet formulas.');
        $upload = csv_upload($body, $temporaryFiles);
        $denied = $service->importSubjectsCsv($upload, $email, true, []);
        csv_assert($denied['status'] === 'error', 'A restricted importer without a program must be denied.');
        $scoped = $service->importSubjectsCsv($upload, $email, true, [1]);
        csv_assert($scoped['created'] === 0 && count($scoped['errors']) === 2, 'Restricted importers cannot create common mappings.');
        $first = $service->importSubjectsCsv($upload, $email, false, []);
        csv_assert($first['created'] === 2 && !$first['errors'], $first['message']);
        $again = $service->importSubjectsCsv($upload, $email, false, []);
        csv_assert($again['status'] === 'success' && $again['created'] === 0 && $again['skipped'] === 2, 'Repeated uploads should only skip existing mappings.');
        csv_assert($again['skipped_counts']['duplicate'] === 2 && str_contains($again['skipped_rows'][1]['note'], 'existing mapping'), 'Explain existing mappings.');
        $lookup = $conn->prepare('SELECT code FROM subjects WHERE institution_id=? AND subject_name=?');
        $lookup->execute([$institutionId, $name]);
        csv_assert($lookup->get_result()->fetch_column() === $code, 'Safe export prefix must not alter the original subject name or code.');
        $invalid = csv_upload("Subject,Class,Code\n" . str_repeat("DEV_TEST_INVALID,$className,=BAD\n", 5), $temporaryFiles);
        $report = $service->importSubjectsCsv($invalid, $email, false, []);
        csv_assert(count($report['errors']) === 5 && str_contains($report['errors'][4], 'Row 6:'), 'Return all row errors, including those beyond the toast summary.');
        csv_assert($report['skipped_counts']['error'] === 5 && $report['skipped_rows'][4]['line'] === 6 && str_contains($report['skipped_rows'][4]['note'], 'invalid code'), 'Every skipped error needs its CSV row and reason.');
    } finally {
        $conn->rollback();
    }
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
