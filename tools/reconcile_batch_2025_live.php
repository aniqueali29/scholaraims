<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';

const DEFAULT_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const INPUT_CSV = __DIR__ . '/../outputs/batch-2025-import-package/batch_2025_students.csv';
const OUTPUT_DIR = __DIR__ . '/../outputs/batch-2025-import-package';

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function normalize(string $value): string
{
    return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value))) ?? '';
}

function csvRows(string $path): array
{
    $handle = fopen($path, 'rb');
    if (!$handle) fail("Cannot read normalized Excel CSV: {$path}");
    $headers = fgetcsv($handle);
    if (!$headers) fail('Normalized Excel CSV has no header.');
    $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
    $rows = [];
    while (($values = fgetcsv($handle)) !== false) {
        if (count($values) !== count($headers)) fail('Malformed normalized Excel CSV row.');
        $rows[] = array_combine($headers, $values);
    }
    fclose($handle);
    return $rows;
}

function fetchChunks(mysqli $db, string $sqlTemplate, array $values, array $prefixParams = [], array $suffixParams = [], int $chunkSize = 150): array
{
    $rows = [];
    foreach (array_chunk(array_values($values), $chunkSize) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '?'));
        $sql = str_replace('{IN}', $placeholders, $sqlTemplate);
        $stmt = $db->prepare($sql);
        if (!$stmt) fail('Unable to prepare live reconciliation query.');
        $params = array_merge($prefixParams, $chunk, $suffixParams);
        if (!$stmt->execute($params)) fail('Unable to execute live reconciliation query.');
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) $rows[] = $row;
        $stmt->close();
    }
    return $rows;
}

function writeCsv(string $path, array $rows): void
{
    $handle = fopen($path, 'wb');
    if (!$handle) fail("Cannot write {$path}");
    fwrite($handle, "\xEF\xBB\xBF");
    if ($rows) {
        fputcsv($handle, array_keys($rows[0]));
        foreach ($rows as $row) fputcsv($handle, $row);
    }
    fclose($handle);
}

$envPath = $argv[1] ?? DEFAULT_ENV;
$env = [];
$envLines = @file($envPath, FILE_IGNORE_NEW_LINES);
if (!is_array($envLines)) fail("Cannot read credential file: {$envPath}");
foreach ($envLines as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, ';') || !str_contains($line, '=')) continue;
    [$key, $value] = explode('=', $line, 2);
    $value = trim($value);
    if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
        $value = substr($value, 1, -1);
    }
    $env[trim($key)] = $value;
}
foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $required) {
    if (!isset($env[$required]) || trim((string)$env[$required]) === '') fail("Missing {$required} in credential file.");
}
$institutionId = max(1, (int)($env['DB_INSTITUTION_ID'] ?? 1));

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $db = mysqli_init();
    $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 12);
    $db->real_connect(
        (string)$env['DB_HOST'],
        (string)$env['DB_USER'],
        (string)$env['DB_PASS'],
        (string)$env['DB_NAME'],
        (int)$env['DB_PORT']
    );
    $db->set_charset('utf8mb4');
    $db->query('SET SESSION TRANSACTION READ ONLY');
    $db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);

    $institutionStmt = $db->prepare('SELECT id, institution_name FROM institutions WHERE id = ?');
    $institutionStmt->execute([$institutionId]);
    $institution = $institutionStmt->get_result()->fetch_assoc();
    $institutionStmt->close();
    if (!$institution) fail("Institution {$institutionId} does not exist; set DB_INSTITUTION_ID in the credential file.");

    $excel = csvRows(INPUT_CSV);
    $rolls = array_values(array_unique(array_column($excel, 'roll_no')));

    $excelRollByNormalized = [];
    foreach ($rolls as $roll) $excelRollByNormalized[normalize((string)$roll)][] = (string)$roll;
    $legacyStmt = $db->prepare(
        "SELECT id, institution_id, student_id, source_hash, legacy_roll_no, academic_year_no, annual_ceiling, recorded_paid, balance_amount
         FROM fee_legacy_year_balances WHERE institution_id = ? AND legacy_roll_no LIKE '25-DAE-%' ORDER BY id"
    );
    $legacyStmt->execute([$institutionId]);
    $legacyRows = $legacyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $legacyStmt->close();

    $candidateMap = [];
    $addCandidate = static function (string $roll, int $studentId, string $source, int $priority) use (&$candidateMap, $institutionId): void {
        $key = $institutionId . ':' . $studentId;
        if (!isset($candidateMap[$roll][$key]) || $candidateMap[$roll][$key]['priority'] > $priority) {
            $candidateMap[$roll][$key] = ['institution_id' => $institutionId, 'student_id' => $studentId, 'source' => $source, 'priority' => $priority];
        }
    };
    $cleanupMappingPath = OUTPUT_DIR . '/legacy_cleanup_matches.csv';
    if (is_file($cleanupMappingPath)) {
        foreach (csvRows($cleanupMappingPath) as $mapping) {
            if (($mapping['decision'] ?? '') !== 'EXACT_STUDENT_ID_MAP' || ($mapping['current_student_exists'] ?? '') !== 'YES') continue;
            $mappedRoll = trim((string)($mapping['excel_roll_no'] ?? ''));
            $mappedStudentId = (int)($mapping['preserved_student_id'] ?? 0);
            if ($mappedRoll !== '' && $mappedStudentId > 0) $addCandidate($mappedRoll, $mappedStudentId, 'legacy_cleanup_export', 0);
        }
    }
    foreach ($legacyRows as $row) {
        foreach ($excelRollByNormalized[normalize((string)$row['legacy_roll_no'])] ?? [] as $excelRoll) {
            $addCandidate($excelRoll, (int)$row['student_id'], 'legacy_balance', 1);
        }
    }
    $liveCohortByRoll = [];
    $liveCohortByStudent = [];
    foreach ($legacyRows as $row) {
        $normalizedRoll = normalize((string)$row['legacy_roll_no']);
        $yearNo = (int)$row['academic_year_no'];
        $cohortStudentId = (int)$row['student_id'];
        if (!isset($liveCohortByRoll[$normalizedRoll][$yearNo]) || (int)$liveCohortByRoll[$normalizedRoll][$yearNo]['id'] < (int)$row['id']) {
            $liveCohortByRoll[$normalizedRoll][$yearNo] = $row;
        }
        if (!isset($liveCohortByStudent[$cohortStudentId][$yearNo]) || (int)$liveCohortByStudent[$cohortStudentId][$yearNo]['id'] < (int)$row['id']) {
            $liveCohortByStudent[$cohortStudentId][$yearNo] = $row;
        }
    }
    $liveYearRowsByRoll = [];
    $liveYearRowsByStudent = [];
    foreach ($legacyRows as $row) {
        $yearNo = (int)$row['academic_year_no'];
        $legacyStudentId = (int)$row['student_id'];
        if (!isset($liveYearRowsByStudent[$legacyStudentId][$yearNo]) || (int)$liveYearRowsByStudent[$legacyStudentId][$yearNo]['id'] < (int)$row['id']) {
            $liveYearRowsByStudent[$legacyStudentId][$yearNo] = $row;
        }
        foreach ($excelRollByNormalized[normalize((string)$row['legacy_roll_no'])] ?? [] as $excelRoll) {
            if (!isset($liveYearRowsByRoll[$excelRoll][$yearNo]) || (int)$liveYearRowsByRoll[$excelRoll][$yearNo]['id'] < (int)$row['id']) {
                $liveYearRowsByRoll[$excelRoll][$yearNo] = $row;
            }
        }
    }

    $studentRollRows = [];
    foreach (array_chunk($rolls, 120) as $chunk) {
        $p = implode(',', array_fill(0, count($chunk), '?'));
        $stmt = $db->prepare("SELECT id, institution_id, roll_no, old_roll_no FROM students WHERE institution_id = ? AND (roll_no IN ({$p}) OR old_roll_no IN ({$p}))");
        $stmt->execute(array_merge([$institutionId], $chunk, $chunk));
        $studentRollRows = array_merge($studentRollRows, $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
        $stmt->close();
    }
    foreach ($studentRollRows as $row) {
        if (in_array((string)$row['roll_no'], $rolls, true)) $addCandidate((string)$row['roll_no'], (int)$row['id'], 'students_roll_no', 2);
        if (in_array((string)$row['old_roll_no'], $rolls, true)) $addCandidate((string)$row['old_roll_no'], (int)$row['id'], 'students_old_roll_no', 3);
    }

    $historyRows = [];
    foreach (array_chunk($rolls, 120) as $chunk) {
        $p = implode(',', array_fill(0, count($chunk), '?'));
        $stmt = $db->prepare("SELECT student_id, old_roll_number, new_roll_number FROM student_admission_roll_history WHERE institution_id = ? AND (old_roll_number IN ({$p}) OR new_roll_number IN ({$p}))");
        $stmt->execute(array_merge([$institutionId], $chunk, $chunk));
        $historyRows = array_merge($historyRows, $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
        $stmt->close();
    }
    foreach ($historyRows as $row) {
        if (in_array((string)$row['new_roll_number'], $rolls, true)) $addCandidate((string)$row['new_roll_number'], (int)$row['student_id'], 'roll_history_new', 4);
        if (in_array((string)$row['old_roll_number'], $rolls, true)) $addCandidate((string)$row['old_roll_number'], (int)$row['student_id'], 'roll_history_old', 5);
    }

    $allLiveStudents = [];
    $identityMap = [];
    $allStudentsStmt = $db->prepare('SELECT id, name, father_name, roll_no, old_roll_no, status FROM students WHERE institution_id = ?');
    $allStudentsStmt->execute([$institutionId]);
    foreach ($allStudentsStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $studentId = (int)$row['id'];
        $allLiveStudents[$studentId] = $row;
        $identityKey = normalize((string)$row['name']) . '|' . normalize((string)$row['father_name']);
        if ($identityKey !== '|') $identityMap[$identityKey][] = $studentId;
    }
    $allStudentsStmt->close();
    foreach ($excel as $source) {
        $roll = (string)$source['roll_no'];
        if (!empty($candidateMap[$roll])) continue;
        $identityKey = normalize((string)$source['student_name']) . '|' . normalize((string)$source['father_name']);
        $identityCandidates = array_values(array_unique($identityMap[$identityKey] ?? []));
        if (count($identityCandidates) === 1) $addCandidate($roll, $identityCandidates[0], 'name_father_unique', 6);
    }

    $matches = [];
    $studentIds = [];
    foreach ($rolls as $roll) {
        $candidates = array_values($candidateMap[$roll] ?? []);
        usort($candidates, static fn(array $a, array $b): int => [$a['priority'], $a['student_id']] <=> [$b['priority'], $b['student_id']]);
        $matches[$roll] = ['candidate_count' => count($candidates), 'chosen' => $candidates[0] ?? null];
        if (count($candidates) === 1) $studentIds[] = (int)$candidates[0]['student_id'];
    }
    $studentIds = array_values(array_unique($studentIds));

    $liveStudents = [];
    foreach (fetchChunks($db, 'SELECT id, name, father_name, status FROM students WHERE institution_id = ? AND id IN ({IN})', $studentIds, [$institutionId]) as $row) {
        $liveStudents[(int)$row['id']] = $row;
    }
    foreach ($studentIds as $studentId) {
        if (!isset($liveStudents[$studentId]) && isset($allLiveStudents[$studentId])) $liveStudents[$studentId] = $allLiveStudents[$studentId];
    }

    $admissionStudentIds = array_values(array_unique(array_merge(
        $studentIds,
        array_map(static fn(array $row): int => (int)$row['student_id'], $legacyRows)
    )));
    $latestAdmissions = [];
    foreach (fetchChunks(
        $db,
        'SELECT sa.* FROM student_admissions sa
         JOIN (SELECT student_id, MAX(id) AS id FROM student_admissions WHERE institution_id = ? AND student_id IN ({IN}) GROUP BY student_id) latest
           ON latest.id = sa.id
         WHERE sa.institution_id = ?',
        $admissionStudentIds,
        [$institutionId],
        [$institutionId]
    ) as $row) {
        $latestAdmissions[(int)$row['student_id']] = $row;
    }

    $rollCounts = array_count_values(array_column($excel, 'roll_no'));
    $resolvedDuplicateRows = ['25-DAE-CVL-E-R-4' => 686];
    $ignoredDuplicateRows = ['25-DAE-CVL-E-R-4' => 431];
    $reconciliation = [];
    foreach ($excel as $source) {
        $roll = (string)$source['roll_no'];
        $sourceIndex = (int)$source['source_record_index'];
        $match = $matches[$roll];
        $chosen = $match['candidate_count'] === 1 ? $match['chosen'] : null;
        $studentId = $chosen ? (int)$chosen['student_id'] : 0;
        $student = $studentId ? ($liveStudents[$studentId] ?? null) : null;
        $admission = $studentId ? ($latestAdmissions[$studentId] ?? null) : null;
        $year = $liveYearRowsByRoll[$roll] ?? ($studentId ? ($liveYearRowsByStudent[$studentId] ?? []) : []);
        $status = 'MATCHED_NO_DIFFERENCE';
        if (($ignoredDuplicateRows[$roll] ?? 0) === $sourceIndex) $status = 'IGNORED_DUPLICATE_PLACEHOLDER';
        elseif (($rollCounts[$roll] ?? 0) > 1 && ($resolvedDuplicateRows[$roll] ?? 0) !== $sourceIndex) $status = 'DUPLICATE_EXCEL_ROLL';
        elseif ($match['candidate_count'] === 0) $status = 'MISSING_STUDENT';
        elseif ($match['candidate_count'] > 1) $status = 'AMBIGUOUS_STUDENT';
        elseif ($admission && strtolower((string)$admission['status']) !== 'active') $status = 'STATUS_REVIEW:' . strtoupper((string)$admission['status']);
        elseif (!isset($year[1], $year[2], $year[3])) $status = 'MISSING_LEGACY_YEAR';
        else {
            foreach ([1, 2, 3] as $n) {
                foreach (['fee' => 'annual_ceiling', 'paid' => 'recorded_paid', 'balance' => 'balance_amount'] as $excelSuffix => $liveColumn) {
                    if (round((float)$source["year{$n}_{$excelSuffix}"], 2) !== round((float)$year[$n][$liveColumn], 2)) {
                        $status = 'FEE_DIFFERENCE';
                        break 2;
                    }
                }
            }
        }
        $row = [
            'source_record_index' => $source['source_record_index'],
            'source_sno' => $source['source_sno'],
            'roll_no' => $roll,
            'excel_student_name' => $source['student_name'],
            'live_student_name' => $student['name'] ?? '',
            'name_match' => $student ? (normalize((string)$source['student_name']) === normalize((string)$student['name']) ? 'YES' : 'NO') : '',
            'excel_father_name' => $source['father_name'],
            'live_father_name' => $student['father_name'] ?? '',
            'father_name_match' => $student ? (normalize((string)$source['father_name']) === normalize((string)$student['father_name']) ? 'YES' : 'NO') : '',
            'institution_id' => $chosen['institution_id'] ?? '',
            'student_id' => $studentId ?: '',
            'match_source' => $chosen['source'] ?? '',
            'candidate_count' => $match['candidate_count'],
            'latest_admission_status' => $admission['status'] ?? '',
            'latest_class_name' => $admission['class_name'] ?? '',
        ];
        foreach ([1, 2, 3] as $n) {
            $row["excel_year{$n}_fee"] = $source["year{$n}_fee"];
            $row["live_year{$n}_fee"] = $year[$n]['annual_ceiling'] ?? '';
            $row["excel_year{$n}_paid"] = $source["year{$n}_paid"];
            $row["live_year{$n}_paid"] = $year[$n]['recorded_paid'] ?? '';
            $row["year{$n}_paid_difference"] = number_format((float)$source["year{$n}_paid"] - (float)($year[$n]['recorded_paid'] ?? 0), 2, '.', '');
            $row["excel_year{$n}_balance"] = $source["year{$n}_balance"];
            $row["live_year{$n}_balance"] = $year[$n]['balance_amount'] ?? '';
        }
        $row['reconciliation_status'] = $status;
        $reconciliation[] = $row;
    }

    $summary = [
        'mode' => 'READ ONLY',
        'institution_id' => $institutionId,
        'institution_name' => $institution['institution_name'],
        'excel_students' => count($excel),
        'unique_excel_rolls' => count($rolls),
        'status_counts' => array_count_values(array_column($reconciliation, 'reconciliation_status')),
        'excel_paid_totals' => [],
        'matched_live_paid_totals' => [],
        'live_cohort_paid_totals' => [],
        'live_cohort_unique_students' => count($liveCohortByStudent),
        'live_rolls_not_in_excel' => 0,
        'paid_differences' => [],
    ];
    $liveOnlyRows = [];
    $matchedStudentIds = [];
    foreach ($reconciliation as $row) if ((int)($row['student_id'] ?? 0) > 0) $matchedStudentIds[(int)$row['student_id']] = true;
    foreach ($liveCohortByStudent as $studentId => $years) {
        if (isset($matchedStudentIds[$studentId])) continue;
        $first = reset($years);
        $liveOnlyRows[] = [
            'legacy_roll_no' => $first['legacy_roll_no'] ?? '',
            'student_id' => $studentId,
            'student_name' => $allLiveStudents[$studentId]['name'] ?? '',
            'father_name' => $allLiveStudents[$studentId]['father_name'] ?? '',
            'student_status' => $allLiveStudents[$studentId]['status'] ?? '',
            'latest_admission_status' => $latestAdmissions[$studentId]['status'] ?? '',
            'latest_class_name' => $latestAdmissions[$studentId]['class_name'] ?? '',
            'year1_paid' => $years[1]['recorded_paid'] ?? '',
            'year2_paid' => $years[2]['recorded_paid'] ?? '',
            'year3_paid' => $years[3]['recorded_paid'] ?? '',
        ];
    }
    $summary['live_rolls_not_in_excel'] = count($liveOnlyRows);
    foreach ([1, 2, 3] as $n) {
        $summary['excel_paid_totals']["year{$n}"] = round(array_sum(array_map(static fn(array $r): float => (float)$r["excel_year{$n}_paid"], $reconciliation)), 2);
        $summary['matched_live_paid_totals']["year{$n}"] = round(array_sum(array_map(static fn(array $r): float => (float)($r["live_year{$n}_paid"] ?: 0), $reconciliation)), 2);
        $summary['live_cohort_paid_totals']["year{$n}"] = round(array_sum(array_map(static fn(array $years): float => (float)($years[$n]['recorded_paid'] ?? 0), $liveCohortByStudent)), 2);
        $summary['paid_differences']["year{$n}"] = round($summary['excel_paid_totals']["year{$n}"] - $summary['matched_live_paid_totals']["year{$n}"], 2);
    }

    if (!is_dir(OUTPUT_DIR) && !mkdir(OUTPUT_DIR, 0775, true) && !is_dir(OUTPUT_DIR)) fail('Cannot create output directory.');
    writeCsv(OUTPUT_DIR . '/live_reconciliation.csv', $reconciliation);
    writeCsv(OUTPUT_DIR . '/live_review_required.csv', array_values(array_filter($reconciliation, static fn(array $r): bool => $r['reconciliation_status'] !== 'MATCHED_NO_DIFFERENCE')));
    writeCsv(OUTPUT_DIR . '/live_legacy_rolls_not_in_excel.csv', $liveOnlyRows);
    file_put_contents(OUTPUT_DIR . '/live_reconciliation_summary.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL);

    $db->rollback();
    $db->close();
    echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $error) {
    if (isset($db) && $db instanceof mysqli) {
        try { $db->rollback(); } catch (Throwable) {}
    }
    fail('Live read-only reconciliation failed: ' . $error->getMessage());
}
