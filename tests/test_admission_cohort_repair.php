<?php
declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

$passed = 0;
$failed = 0;

function cohortAssert(bool $condition, string $message): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$message}\n";
        return;
    }
    $failed++;
    echo "[FAIL] {$message}\n";
}

function cohortRows(mysqli $conn, string $sql): array {
    $result = $conn->query($sql);
    if (!$result) {
        throw new RuntimeException($conn->error);
    }
    return $result->fetch_all(MYSQLI_ASSOC);
}

$sessions = cohortRows(
    $conn,
    "SELECT id, name, start_date, end_date
     FROM academic_sessions
     WHERE institution_id = 1 AND name IN ('2025-2026', '2026-2027')
     ORDER BY name"
);
cohortAssert(count($sessions) === 2, 'Both reviewed admission sessions exist');
cohortAssert(($sessions[0]['start_date'] ?? null) === '2025-07-01', '2025 session start is repaired');
cohortAssert(($sessions[0]['end_date'] ?? null) === '2026-06-30', '2025 session end is repaired');
cohortAssert(($sessions[1]['start_date'] ?? null) === '2026-07-01', '2026 session start is repaired');
cohortAssert(($sessions[1]['end_date'] ?? null) === '2027-06-30', '2026 session end is repaired');

$expected = [
    '2025-2026' => [
        'C.I.T|Morning' => 64,
        'Chemical|Morning' => 16,
        'Civil|Evening' => 4,
        'Civil|Morning' => 47,
        'Electrical|Evening' => 5,
        'Electrical|Morning' => 120,
        'Electronics|Evening' => 2,
        'Electronics|Morning' => 43,
        'Mechanical|Evening' => 13,
        'Mechanical|Morning' => 152,
        'R.A.C.T|Evening' => 6,
        'R.A.C.T|Morning' => 76,
        'Software|Evening' => 4,
        'Software|Morning' => 161,
    ],
    '2026-2027' => [
        'Artificial Intelligence|Morning' => 26,
        'C.I.T|Morning' => 31,
        'Chemical|Morning' => 5,
        'Civil|Morning' => 19,
        'Electrical|Morning' => 63,
        'Electronics|Morning' => 25,
        'Mechanical|Evening' => 1,
        'Mechanical|Morning' => 64,
        'R.A.C.T|Morning' => 28,
        'Software|Morning' => 46,
    ],
];

foreach ($sessions as $session) {
    $name = (string)$session['name'];
    $rows = cohortRows(
        $conn,
        "SELECT t.name technology,
                CASE WHEN UPPER(sa.shift) = 'EVENING' THEN 'Evening' ELSE 'Morning' END shift_name,
                COUNT(DISTINCT sa.student_id) total
         FROM student_admissions sa
         JOIN technologies t ON t.id = sa.technology_id
         WHERE sa.institution_id = 1
           AND sa.academic_session_id = " . (int)$session['id'] . "
           AND sa.legacy_source = 'addmition.dbf'
           AND sa.status IN ('active', 'frozen', 'completed')
           AND sa.admission_date <= '" . $conn->real_escape_string((string)$session['end_date']) . "'
         GROUP BY t.name, shift_name"
    );
    $actual = [];
    foreach ($rows as $row) {
        $actual[$row['technology'] . '|' . $row['shift_name']] = (int)$row['total'];
    }
    ksort($actual);
    ksort($expected[$name]);
    cohortAssert($actual === $expected[$name], "{$name} technology/shift matrix matches the reviewed FoxPro baseline");
    cohortAssert(array_sum($actual) === ($name === '2025-2026' ? 713 : 308), "{$name} cohort total is exact");
}

$aiRows = cohortRows(
    $conn,
    "SELECT sa.legacy_record_no, sa.status, st.roll_no
     FROM student_admissions sa
     JOIN students st ON st.id = sa.student_id AND st.institution_id = sa.institution_id
     WHERE sa.institution_id = 1 AND sa.legacy_record_no IN (9284, 9293)
       AND sa.academic_session_id = (SELECT id FROM academic_sessions WHERE institution_id = 1 AND name = '2026-2027' LIMIT 1)
     ORDER BY sa.legacy_record_no"
);
cohortAssert(count($aiRows) === 2, 'Both missing 2026 AI admissions were restored');
cohortAssert(array_column($aiRows, 'roll_no') === ['26-AI-24', '26-AI-25'], 'Restored AI students retain canonical rolls');
cohortAssert(count(array_filter($aiRows, static fn(array $row): bool => $row['status'] === 'active')) === 2, 'Restored AI admissions are active');

$cancelled = cohortRows(
    $conn,
    "SELECT legacy_record_no, status, cancellation_date
     FROM student_admissions
     WHERE institution_id = 1 AND legacy_record_no IN (8654, 8872)
       AND academic_session_id = (SELECT id FROM academic_sessions WHERE institution_id = 1 AND name = '2025-2026' LIMIT 1)
     ORDER BY legacy_record_no"
);
cohortAssert(count($cancelled) === 2, 'Both source cancellations remain represented');
cohortAssert(count(array_filter($cancelled, static fn(array $row): bool => $row['status'] === 'cancelled')) === 2, 'Source cancellations are excluded from confirmed admissions');
cohortAssert(array_column($cancelled, 'cancellation_date') === ['2025-12-24', '2026-05-19'], 'Source cancellation dates are preserved');

$history = cohortRows(
    $conn,
    "SELECT COUNT(*) total
     FROM student_admission_status_history
     WHERE institution_id = 1 AND legacy_source = 'addmition.dbf'
       AND legacy_record_no IN (8654, 8872) AND action_type = 'cancel'"
);
cohortAssert((int)$history[0]['total'] >= 2, 'Cancellation audit history is preserved');

$quarantine = cohortRows(
    $conn,
    "SELECT legacy_source, remarks
     FROM student_admissions
     WHERE institution_id = 1 AND legacy_record_no = 8589
       AND academic_session_id = (SELECT id FROM academic_sessions WHERE institution_id = 1 AND name = '2025-2026' LIMIT 1)"
);
cohortAssert(count($quarantine) === 1, 'Implausible source date has one quarantine row');
cohortAssert(($quarantine[0]['legacy_source'] ?? '') === 'addmition.dbf_quarantine', 'Implausible date is excluded through explicit quarantine provenance');
cohortAssert(str_contains((string)($quarantine[0]['remarks'] ?? ''), '22021014'), 'Quarantine retains the original source date');

$postManifestPath = __DIR__ . '/../tools/reports/admission_cohort_repair_post_apply.json';
$postManifest = is_file($postManifestPath)
    ? json_decode((string)file_get_contents($postManifestPath), true)
    : null;
cohortAssert(is_array($postManifest), 'Post-apply repair audit exists');
cohortAssert((int)($postManifest['summary']['all']['conflicts'] ?? -1) === 0, 'Post-apply audit has no conflicts');
cohortAssert((int)($postManifest['metadata']['operation_count'] ?? -1) === 0, 'Repair is idempotent with zero remaining operations');

$reportService = (string)file_get_contents(__DIR__ . '/../includes/AdmissionReportsService.php');
cohortAssert(stripos($reportService, 'StreamingDbfReader') === false, 'Production admission reports have no DBF reader dependency');

echo "\nAdmission cohort repair tests: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
