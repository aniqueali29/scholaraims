<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionsComparisonService.php';
require_once __DIR__ . '/../includes/PreviewService.php';

$passed = 0;
$failed = 0;
$ids = ['institutions' => [], 'sessions' => [], 'departments' => [], 'technologies' => [], 'academic_classes' => [], 'students' => [], 'admissions' => []];

function comparisonAssert(bool $condition, string $message): void {
    global $passed, $failed;
    $condition ? $passed++ : $failed++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
try {
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    foreach (['MAIN', 'FOREIGN'] as $key) {
        $name = "DEV_TEST_Comparison_{$key}_{$suffix}";
        $email = strtolower($name) . '@example.invalid';
        $stmt->bind_param('ss', $name, $email);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $ids['institutions'][$key] = (int)$stmt->insert_id;
    }
    $stmt->close();

    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, ?, ?, ?)');
    $sessionFixtures = [
        'PREVIOUS' => [$ids['institutions']['MAIN'], "DEV_TEST_2023_{$suffix}", '2023-07-01', '2024-06-30', 0],
        'CURRENT' => [$ids['institutions']['MAIN'], "DEV_TEST_2024_{$suffix}", '2024-07-01', '2099-06-30', 1],
        'OVERLAP' => [$ids['institutions']['MAIN'], "DEV_TEST_OVERLAP_{$suffix}", '2024-01-01', '2024-12-31', 0],
        'FOREIGN_PREVIOUS' => [$ids['institutions']['FOREIGN'], "DEV_TEST_F2023_{$suffix}", '2023-07-01', '2024-06-30', 0],
        'FOREIGN_CURRENT' => [$ids['institutions']['FOREIGN'], "DEV_TEST_F2024_{$suffix}", '2024-07-01', '2025-06-30', 1],
    ];
    foreach ($sessionFixtures as $key => [$institutionId, $name, $start, $end, $active]) {
        $stmt->bind_param('issssi', $institutionId, $name, $name, $start, $end, $active);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $ids['sessions'][$key] = (int)$stmt->insert_id;
    }
    $stmt->close();

    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    foreach (['MAIN', 'FOREIGN'] as $key) {
        $name = "DEV_TEST_Comparison_Dept_{$key}_{$suffix}";
        $institutionId = $ids['institutions'][$key];
        $stmt->bind_param('is', $institutionId, $name);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $ids['departments'][$key] = (int)$stmt->insert_id;
    }
    $stmt->close();

    $stmt = $conn->prepare('INSERT INTO technologies (dept_id, name, code, seat_capacity) VALUES (?, ?, ?, 100)');
    foreach ([
        'A' => [$ids['departments']['MAIN'], "DEV_TEST Technology A {$suffix}", 'DTA' . substr($suffix, 0, 4)],
        'B' => [$ids['departments']['MAIN'], "DEV_TEST Technology B {$suffix}", 'DTB' . substr($suffix, 0, 4)],
        'FOREIGN' => [$ids['departments']['FOREIGN'], "DEV_TEST Foreign Technology {$suffix}", 'DTF' . substr($suffix, 0, 4)],
    ] as $key => [$departmentId, $name, $code]) {
        $stmt->bind_param('iss', $departmentId, $name, $code);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $ids['technologies'][$key] = (int)$stmt->insert_id;
    }
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, 'DEV_TEST Class', 1, 1, 1)");
    foreach (['MAIN', 'FOREIGN'] as $key) {
        $institutionId = $ids['institutions'][$key];
        $stmt->bind_param('i', $institutionId);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $ids['academic_classes'][$key] = (int)$stmt->insert_id;
    }
    $stmt->close();

    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, department_id, roll_no, name, class_name, academic_class_id, status) VALUES (?, ?, ?, ?, ?, ?, 'DEV_TEST Class', ?, 'active')");
    $createStudent = static function (string $key, string $tenant = 'MAIN') use ($studentStmt, &$ids, $suffix): int {
        $institutionId = $ids['institutions'][$tenant];
        $sessionId = $ids['sessions'][$tenant === 'MAIN' ? 'CURRENT' : 'FOREIGN_CURRENT'];
        $technologyId = $ids['technologies'][$tenant === 'MAIN' ? 'A' : 'FOREIGN'];
        $departmentId = $ids['departments'][$tenant];
        $academicClassId = $ids['academic_classes'][$tenant];
        $roll = "DEV_TEST_{$key}_{$suffix}";
        $name = "DEV_TEST {$key} {$suffix}";
        $studentStmt->bind_param('iiiissi', $institutionId, $sessionId, $technologyId, $departmentId, $roll, $name, $academicClassId);
        if (!$studentStmt->execute()) throw new RuntimeException($studentStmt->error);
        return $ids['students'][$key] = (int)$studentStmt->insert_id;
    };
    foreach (['P1', 'P2', 'P3', 'P4', 'C1', 'C2', 'C3', 'C4', 'C5', 'C6', 'DIRECT', 'BACKFILL', 'PROMOTED'] as $key) $createStudent($key);
    $createStudent('FOREIGN', 'FOREIGN');
    $studentStmt->close();

    $cityStmt = $conn->prepare('UPDATE students SET domicile_district = ? WHERE id = ? AND institution_id = ?');
    foreach (['P1' => 'Karachi Central', 'P2' => 'Karachi East', 'C1' => 'Karachi Central', 'C2' => 'Karachi South', 'DIRECT' => 'Karachi South'] as $studentKey => $city) {
        $studentId = $ids['students'][$studentKey];
        $institutionId = $ids['institutions']['MAIN'];
        $cityStmt->bind_param('sii', $city, $studentId, $institutionId);
        if (!$cityStmt->execute()) throw new RuntimeException($cityStmt->error);
    }
    $cityStmt->close();
    $reviewCity = 'Karachi West';
    $reviewCityStmt = $conn->prepare('UPDATE students SET domicile_town = ? WHERE id = ? AND institution_id = ?');
    $reviewStudentId = $ids['students']['C3'];
    $reviewInstitutionId = $ids['institutions']['MAIN'];
    $reviewCityStmt->bind_param('sii', $reviewCity, $reviewStudentId, $reviewInstitutionId);
    if (!$reviewCityStmt->execute()) throw new RuntimeException($reviewCityStmt->error);
    $reviewCityStmt->close();

    $gradeStmt = $conn->prepare('UPDATE students SET ssc_letter_grade = ? WHERE id = ? AND institution_id = ?');
    foreach (['P1' => 'A++', 'P2' => 'B', 'C1' => 'A++', 'C2' => 'A+', 'C3' => 'B', 'DIRECT' => 'A+'] as $studentKey => $grade) {
        $studentId = $ids['students'][$studentKey];
        $institutionId = $ids['institutions']['MAIN'];
        $gradeStmt->bind_param('sii', $grade, $studentId, $institutionId);
        if (!$gradeStmt->execute()) throw new RuntimeException($gradeStmt->error);
    }
    $gradeStmt->close();

    $admissionStmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, admission_type, shift, status, admission_date, legacy_source, legacy_import_key) VALUES (?, ?, ?, ?, ?, ?, 'DEV_TEST Class', ?, ?, ?, ?, ?, ?)");
    $addAdmission = static function (
        string $key,
        string $studentKey,
        string $sessionKey,
        string $technologyKey,
        string $shift,
        string $status,
        string $date,
        string $type = 'regular',
        ?string $source = null,
        string $tenant = 'MAIN'
    ) use ($admissionStmt, &$ids, $suffix): void {
        $institutionId = $ids['institutions'][$tenant];
        $studentId = $ids['students'][$studentKey];
        $roll = "DEV_TEST_{$studentKey}_{$suffix}";
        $sessionId = $ids['sessions'][$sessionKey];
        $departmentId = $ids['departments'][$tenant];
        $technologyId = $ids['technologies'][$technologyKey];
        $importKey = "DEV_TEST:COMPARISON:{$key}:{$suffix}";
        $admissionStmt->bind_param('iisiiissssss', $institutionId, $studentId, $roll, $sessionId, $departmentId, $technologyId, $type, $shift, $status, $date, $source, $importKey);
        if (!$admissionStmt->execute()) throw new RuntimeException($admissionStmt->error);
        $ids['admissions'][] = (int)$admissionStmt->insert_id;
    };

    $addAdmission('P1_OLD_DUP', 'P1', 'PREVIOUS', 'B', 'Evening', 'completed', '2023-08-01');
    $addAdmission('P1_CANONICAL', 'P1', 'PREVIOUS', 'A', 'Morning', 'completed', '2023-08-02');
    $addAdmission('P2_BOUNDARY', 'P2', 'PREVIOUS', 'A', 'Evening', 'frozen', '2024-02-28');
    $addAdmission('P3_UNKNOWN', 'P3', 'PREVIOUS', 'B', 'Night', 'completed', '2024-02-28');
    $addAdmission('P4_OUTSIDE', 'P4', 'PREVIOUS', 'A', 'Morning', 'active', '2024-03-01');
    $addAdmission('CROSS_SESSION', 'P1', 'CURRENT', 'B', 'Evening', 'active', '2024-07-01');
    $addAdmission('C1_START', 'C1', 'CURRENT', 'A', 'Morning', 'active', '2024-07-01');
    $addAdmission('C2_BOUNDARY', 'C2', 'CURRENT', 'A', 'Morning', 'completed', '2025-02-28');
    $addAdmission('C3_UNKNOWN', 'C3', 'CURRENT', 'B', 'Night', 'frozen', '2025-02-28');
    $addAdmission('C4_PROVISIONAL', 'C4', 'CURRENT', 'B', 'Evening', 'pending_confirmation', '2025-02-28', 'regular', 'provisional_admission');
    $addAdmission('C5_CANCELLED', 'C5', 'CURRENT', 'A', 'Morning', 'cancelled', '2025-02-28');
    $addAdmission('C6_OUTSIDE', 'C6', 'CURRENT', 'B', 'Morning', 'active', '2025-03-01');
    $addAdmission('DIRECT', 'DIRECT', 'CURRENT', 'A', 'Morning', 'active', '2025-02-28', 'direct_2nd_year');
    $addAdmission('BACKFILL', 'BACKFILL', 'CURRENT', 'A', 'Morning', 'active', '2025-02-28', 'regular', 'foxpro_hierarchy_backfill');
    $addAdmission('PROMOTED', 'PROMOTED', 'CURRENT', 'A', 'Morning', 'active', '2025-02-28', 'promotion', 'promotion_management');
    $addAdmission('FOREIGN', 'FOREIGN', 'FOREIGN_CURRENT', 'FOREIGN', 'Morning', 'active', '2025-02-28', 'regular', null, 'FOREIGN');
    $admissionStmt->close();

    $service = new AdmissionsComparisonService($conn, $ids['institutions']['MAIN'], $ids['sessions']['CURRENT'], new DateTimeZone('Asia/Karachi'));
    $samePoint = $service->build([
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'same_point',
        'as_of_date' => '2025-02-28',
    ]);
    comparisonAssert($samePoint['metadata']['current_cutoff'] === '2025-02-28', 'Current same-point cutoff is exact');
    comparisonAssert($samePoint['metadata']['comparison_cutoff'] === '2024-02-28', 'Leap-year comparison cutoff uses equal elapsed days');
    comparisonAssert($samePoint['totals']['previous_count'] === 3, 'Previous cohort counts unique canonical students through the cutoff');
    comparisonAssert($samePoint['totals']['current_count'] === 5, 'Current cohort excludes cancelled, provisional, promoted, backfill, and outside-cutoff rows');
    comparisonAssert($samePoint['totals']['change'] === 2, 'Overall numeric change is correct');
    comparisonAssert($samePoint['totals']['change_percent'] === 66.67, 'Overall percentage change is correct');
    comparisonAssert(count($samePoint['rows']) === 6, 'Two technologies by three observed shifts produce a complete matrix');

    $findRow = static function (array $result, int $technologyId, string $shift): ?array {
        foreach ($result['rows'] as $row) {
            if ((int)$row['technology_id'] === $technologyId && $row['shift'] === $shift) return $row;
        }
        return null;
    };
    $aMorning = $findRow($samePoint, $ids['technologies']['A'], 'Morning');
    $bMorning = $findRow($samePoint, $ids['technologies']['B'], 'Morning');
    comparisonAssert($aMorning['previous_count'] === 1 && $aMorning['current_count'] === 3, 'Canonical duplicate and direct-entry counts are assigned correctly');
    comparisonAssert($bMorning !== null && $bMorning['previous_count'] === 0 && $bMorning['current_count'] === 0, 'Zero technology/shift combinations remain visible');
    comparisonAssert($bMorning['change_percent'] === null, 'Zero baseline percentage is represented safely');
    comparisonAssert(array_sum(array_column($samePoint['subtotals'], 'previous_count')) === $samePoint['totals']['previous_count'], 'Previous subtotals reconcile to the overall total');
    comparisonAssert(array_sum(array_column($samePoint['subtotals'], 'current_count')) === $samePoint['totals']['current_count'], 'Current subtotals reconcile to the overall total');

    $cityComparison = $service->build([
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'same_point',
        'as_of_date' => '2025-02-28',
        'breakdown' => 'city',
    ]);
    $cityRows = [];
    foreach ($cityComparison['rows'] as $row) $cityRows[$row['city_name']] = $row;
    comparisonAssert($cityComparison['totals']['previous_count'] === 3 && $cityComparison['totals']['current_count'] === 5, 'City comparison preserves canonical cohort totals');
    comparisonAssert(($cityRows['Karachi Central']['previous_count'] ?? 0) === 1 && ($cityRows['Karachi Central']['current_count'] ?? 0) === 2, 'City comparison aligns the same domicile city across sessions');
    comparisonAssert(($cityRows['Karachi South']['previous_count'] ?? 0) === 0 && ($cityRows['Karachi South']['current_count'] ?? 0) === 2, 'City comparison includes a current-only city with a zero previous value');
    comparisonAssert(($cityRows['Not Recorded']['previous_count'] ?? 0) === 1 && ($cityRows['Not Recorded']['current_count'] ?? 0) === 1, 'Blank domicile cities remain visible as Not Recorded');
    comparisonAssert($cityComparison['metadata']['city_coverage']['previous_percent'] === 66.67 && $cityComparison['metadata']['city_coverage']['current_percent'] === 80.0, 'City data coverage is calculated separately for both sessions');
    comparisonAssert(array_sum(array_column($cityComparison['rows'], 'previous_count')) === $cityComparison['totals']['previous_count'] && array_sum(array_column($cityComparison['rows'], 'current_count')) === $cityComparison['totals']['current_count'], 'City rows reconcile exactly to overall totals');

    $gradeComparison = $service->build([
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'same_point',
        'as_of_date' => '2025-02-28',
        'breakdown' => 'grade',
    ]);
    $gradeRows = [];
    foreach ($gradeComparison['rows'] as $row) $gradeRows[$row['grade_name']] = $row;
    comparisonAssert(count($gradeComparison['rows']) === 13 && array_keys($gradeRows)[0] === 'A++', 'Grade comparison uses the validated academic grade order plus Not Recorded');
    comparisonAssert(($gradeRows['A++']['previous_count'] ?? 0) === 1 && ($gradeRows['A++']['current_count'] ?? 0) === 2, 'Grade comparison aligns the same previous academic grade across sessions');
    comparisonAssert(($gradeRows['Not Recorded']['previous_count'] ?? 0) === 1 && ($gradeRows['Not Recorded']['current_count'] ?? -1) === 0, 'Grade comparison preserves admissions with no previous academic grade');
    comparisonAssert(array_sum(array_column($gradeComparison['rows'], 'previous_count')) === 3 && array_sum(array_column($gradeComparison['rows'], 'current_count')) === 5, 'Grade rows reconcile exactly to canonical admission totals');
    comparisonAssert($gradeComparison['metadata']['grade_coverage']['previous_percent'] === 66.67 && $gradeComparison['metadata']['grade_coverage']['current_percent'] === 100.0, 'Grade data coverage is calculated separately for both sessions');

    $gradeAPlus = $service->build([
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'same_point',
        'as_of_date' => '2025-02-28',
        'grade' => 'A+',
        'breakdown' => 'grade',
    ]);
    comparisonAssert($gradeAPlus['totals']['previous_count'] === 0 && $gradeAPlus['totals']['current_count'] === 2 && count($gradeAPlus['rows']) === 1, 'Grade filter applies consistently to both compared cohorts');

    $singleTechnology = $service->buildSingleSession([
        'session_id' => $ids['sessions']['CURRENT'],
        'as_of_date' => '2025-02-28',
    ]);
    comparisonAssert($singleTechnology['totals']['count'] === 5, 'Single-session report reuses the canonical confirmed-admission total');
    comparisonAssert(array_sum(array_column($singleTechnology['rows'], 'count')) === 5, 'Single-session technology rows reconcile to the total');
    comparisonAssert($singleTechnology['metadata']['cutoff'] === '2025-02-28', 'Single-session report exposes its exact cutoff');

    $singleCity = $service->buildSingleSession([
        'session_id' => $ids['sessions']['CURRENT'],
        'as_of_date' => '2025-02-28',
        'breakdown' => 'city',
    ]);
    $singleCityRows = [];
    foreach ($singleCity['rows'] as $row) $singleCityRows[$row['city_name']] = $row;
    comparisonAssert($singleCity['totals']['count'] === 5 && array_sum(array_column($singleCity['rows'], 'count')) === 5, 'Single-session city rows reconcile to the canonical total');
    comparisonAssert(($singleCityRows['Not Recorded']['count'] ?? 0) === 1, 'Single-session city report preserves Not Recorded');
    comparisonAssert($singleCity['metadata']['city_coverage']['percent'] === 80.0, 'Single-session city coverage uses the selected cohort');

    $singleGrade = $service->buildSingleSession([
        'session_id' => $ids['sessions']['CURRENT'],
        'as_of_date' => '2025-02-28',
        'breakdown' => 'grade',
    ]);
    $singleGradeRows = [];
    foreach ($singleGrade['rows'] as $row) $singleGradeRows[$row['grade_name']] = $row;
    comparisonAssert($singleGrade['totals']['count'] === 5 && array_sum(array_column($singleGrade['rows'], 'count')) === 5, 'Single-session grade rows reconcile to the canonical total');
    comparisonAssert(($singleGradeRows['A+']['count'] ?? 0) === 2 && ($singleGradeRows['Not Recorded']['count'] ?? -1) === 0, 'Single-session grade report shows recorded grades and retains the missing-grade row');

    $cityAudit = $service->auditCityCoverage(['session_id' => $ids['sessions']['CURRENT']]);
    $fullCurrentCity = $service->buildSingleSession([
        'session_id' => $ids['sessions']['CURRENT'],
        'breakdown' => 'city',
    ]);
    $auditSession = $cityAudit['sessions'][0] ?? [];
    comparisonAssert(
        ($auditSession['confirmed_admissions'] ?? -1) === $fullCurrentCity['totals']['count']
            && ($auditSession['not_recorded'] ?? -1) === $fullCurrentCity['totals']['count'] - $fullCurrentCity['metadata']['city_coverage']['recorded'],
        'Read-only city audit reconciles to the canonical full-session city report'
    );
    comparisonAssert(count($cityAudit['unresolved']) === (int)$auditSession['not_recorded'], 'Every Not Recorded admission appears once in the audit');
    $reviewCandidate = array_values(array_filter($cityAudit['unresolved'], static fn(array $row): bool => (int)$row['student_id'] === $reviewStudentId));
    comparisonAssert(
        count($reviewCandidate) === 1
            && $reviewCandidate[0]['review_source'] === 'domicile_town'
            && $reviewCandidate[0]['review_value'] === $reviewCity,
        'Structured domicile town is exposed only as a manual-review clue'
    );
    $reviewStudent = $conn->query('SELECT domicile_district, domicile_town FROM students WHERE id = ' . (int)$reviewStudentId)->fetch_assoc();
    comparisonAssert(
        trim((string)$reviewStudent['domicile_district']) === ''
            && $reviewStudent['domicile_town'] === $reviewCity
            && $cityAudit['write_operations'] === 0,
        'City audit performs zero writes and does not promote domicile town to domicile district'
    );
    comparisonAssert($cityAudit['city_source'] === 'students.domicile_district' && str_contains($cityAudit['policy'], 'no automatic backfill'), 'Audit declares the canonical city source and no-backfill policy');

    $singleCityExport = (new PreviewService($conn, $ids['institutions']['MAIN'], $ids['sessions']['CURRENT'], new DateTimeZone('Asia/Karachi')))->resolvePreviewData('admissions_comparison', 'csv', [
        'report_mode' => 'single',
        'session_id' => $ids['sessions']['CURRENT'],
        'as_of_date' => '2025-02-28',
        'breakdown' => 'city',
    ], 'DEV_TEST Institution');
    $singleCityTotal = array_values(array_filter($singleCityExport['rows'], static fn(array $row): bool => $row['row_type'] === 'Overall total'));
    comparisonAssert($singleCityExport['metrics'] === $singleCity['totals'] && ($singleCityTotal[0]['admissions'] ?? 0) === 5, 'Single-session city export uses unmodified service totals');
    $singleCityCoverageDetails = array_values(array_filter($singleCityExport['report_details'], static fn(array $detail): bool => ($detail['label'] ?? '') === 'City Data Coverage'));
    comparisonAssert(str_contains($singleCityCoverageDetails[0]['value'] ?? '', '80.0%'), 'Single-session city export discloses city data coverage');

    $singleGradeExport = (new PreviewService($conn, $ids['institutions']['MAIN'], $ids['sessions']['CURRENT'], new DateTimeZone('Asia/Karachi')))->resolvePreviewData('admissions_comparison', 'csv', [
        'report_mode' => 'single',
        'session_id' => $ids['sessions']['CURRENT'],
        'as_of_date' => '2025-02-28',
        'breakdown' => 'grade',
    ], 'DEV_TEST Institution');
    comparisonAssert($singleGradeExport['metrics'] === $singleGrade['totals'] && ($singleGradeExport['pdf_columns'][0]['label'] ?? '') === 'Grade', 'Single-session grade export preserves service totals and grade columns');

    $gradeExport = (new PreviewService($conn, $ids['institutions']['MAIN'], $ids['sessions']['CURRENT'], new DateTimeZone('Asia/Karachi')))->resolvePreviewData('admissions_comparison', 'csv', [
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'same_point',
        'as_of_date' => '2025-02-28',
        'breakdown' => 'grade',
    ], 'DEV_TEST Institution');
    $gradeExportDetails = array_values(array_filter($gradeExport['rows'], static fn(array $row): bool => $row['row_type'] === 'Detail'));
    comparisonAssert($gradeExport['metrics'] === $gradeComparison['totals'] && count($gradeExportDetails) === count($gradeComparison['rows']), 'Grade comparison export preserves every grade row and exact totals');

    $cityExport = (new PreviewService($conn, $ids['institutions']['MAIN'], $ids['sessions']['CURRENT'], new DateTimeZone('Asia/Karachi')))->resolvePreviewData('admissions_comparison', 'pdf', [
        'report_mode' => 'comparison',
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'same_point',
        'as_of_date' => '2025-02-28',
        'breakdown' => 'city',
    ], 'DEV_TEST Institution');
    $cityExportDetails = array_values(array_filter($cityExport['rows'], static fn(array $row): bool => $row['row_type'] === 'Detail'));
    comparisonAssert($cityExport['metrics'] === $cityComparison['totals'] && count($cityExportDetails) === count($cityComparison['rows']), 'City comparison printable export preserves service rows and totals');
    comparisonAssert(in_array('Not Recorded', array_column($cityExportDetails, 'city_name'), true), 'City comparison export preserves Not Recorded rows');

    $invalidExportModeRejected = false;
    try {
        (new PreviewService($conn, $ids['institutions']['MAIN'], $ids['sessions']['CURRENT']))->resolvePreviewData('admissions_comparison', 'csv', ['report_mode' => 'invalid'], 'DEV_TEST Institution');
    } catch (InvalidArgumentException $e) {
        $invalidExportModeRejected = true;
    }
    comparisonAssert($invalidExportModeRejected, 'Confirmed admission export rejects an unsupported report mode');

    $previewService = new PreviewService($conn, $ids['institutions']['MAIN'], $ids['sessions']['CURRENT'], new DateTimeZone('Asia/Karachi'));
    $export = $previewService->resolvePreviewData('admissions_comparison', 'csv', [
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'same_point',
        'as_of_date' => '2025-02-28',
    ], 'DEV_TEST Institution');
    $detailRows = array_values(array_filter($export['rows'], static fn(array $row): bool => $row['row_type'] === 'Detail'));
    $subtotalRows = array_values(array_filter($export['rows'], static fn(array $row): bool => $row['row_type'] === 'Subtotal'));
    $overallRows = array_values(array_filter($export['rows'], static fn(array $row): bool => $row['row_type'] === 'Overall total'));
    comparisonAssert(count($detailRows) === count($samePoint['rows']), 'Export contains every service detail row including zero rows');
    comparisonAssert(count($subtotalRows) === count($samePoint['subtotals']), 'Export contains every service subtotal');
    comparisonAssert(count($overallRows) === 1 && $overallRows[0]['previous_count'] === 3 && $overallRows[0]['current_count'] === 5, 'Export overall row matches the service totals exactly');
    comparisonAssert($export['metrics'] === $samePoint['totals'], 'Export metrics are the unmodified service totals');
    comparisonAssert($export['rows'][0]['comparison_cutoff'] === '2024-02-28' && $export['rows'][0]['current_cutoff'] === '2025-02-28', 'CSV rows carry both actual cutoff dates');
    comparisonAssert(count($export['signature_labels']) === 3 && count($export['report_details']) >= 8, 'Printable export includes context and approval signature labels');

    $defaultComparison = $service->build(['mode' => 'full_session']);
    comparisonAssert((int)$defaultComparison['filters']['comparison_session_id'] === $ids['sessions']['PREVIOUS'], 'Default comparison skips sessions that overlap the current intake');

    $provisional = $service->build([
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'same_point',
        'as_of_date' => '2025-02-28',
        'status_scope' => 'provisional',
    ]);
    comparisonAssert($provisional['totals']['previous_count'] === 0 && $provisional['totals']['current_count'] === 1, 'Provisional scope is separate from confirmed admissions');

    $otherShift = $service->build([
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'same_point',
        'as_of_date' => '2025-02-28',
        'shift' => 'Other / Unmapped',
    ]);
    comparisonAssert($otherShift['totals']['previous_count'] === 1 && $otherShift['totals']['current_count'] === 1, 'Unknown raw shifts are grouped and filtered as Other / Unmapped');

    $direct = $service->build([
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'same_point',
        'as_of_date' => '2025-02-28',
        'admission_type' => 'direct_2nd_year',
    ]);
    comparisonAssert($direct['totals']['previous_count'] === 0 && $direct['totals']['current_count'] === 1, 'Admission-type filter isolates direct second-year entries');

    $full = $service->build([
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'full_session',
    ]);
    comparisonAssert($full['totals']['previous_count'] === 4 && $full['totals']['current_count'] === 6, 'Full-session mode includes valid records after same-point cutoffs');
    comparisonAssert($full['metadata']['elapsed_days'] === null, 'Full-session mode does not imply an elapsed-day comparison');
    comparisonAssert($full['metadata']['current_cutoff'] === (new DateTimeImmutable('today', new DateTimeZone('Asia/Karachi')))->format('Y-m-d'), 'Ongoing full-session comparison caps the current cutoff at today');
    comparisonAssert($full['metadata']['mode_label'] === 'Completed prior session vs current intake to date', 'Ongoing full-session comparison is labelled as intake-to-date');

    $foreignService = new AdmissionsComparisonService($conn, $ids['institutions']['FOREIGN'], $ids['sessions']['FOREIGN_CURRENT']);
    $foreign = $foreignService->build([
        'current_session_id' => $ids['sessions']['FOREIGN_CURRENT'],
        'comparison_session_id' => $ids['sessions']['FOREIGN_PREVIOUS'],
        'mode' => 'full_session',
    ]);
    comparisonAssert($foreign['totals']['current_count'] === 1, 'Foreign tenant sees only its own cohort');
    comparisonAssert($foreign['metadata']['mode_label'] === 'Full-session comparison', 'Completed sessions retain the full-session label');

    $foreignAuditSessionRejected = false;
    try {
        $service->auditCityCoverage(['session_id' => $ids['sessions']['FOREIGN_CURRENT']]);
    } catch (InvalidArgumentException $e) {
        $foreignAuditSessionRejected = true;
    }
    comparisonAssert($foreignAuditSessionRejected, 'City coverage audit rejects a foreign-tenant session');

    foreach ([
        ['comparison_session_id' => $ids['sessions']['FOREIGN_PREVIOUS'], 'message' => 'Foreign session is rejected'],
        ['comparison_session_id' => $ids['sessions']['CURRENT'], 'message' => 'Same-session comparison is rejected'],
        ['comparison_session_id' => $ids['sessions']['OVERLAP'], 'message' => 'Overlapping-session comparison is rejected'],
        ['comparison_session_id' => $ids['sessions']['PREVIOUS'], 'as_of_date' => '2024-02-30', 'message' => 'Invalid calendar date is rejected'],
        ['comparison_session_id' => $ids['sessions']['PREVIOUS'], 'as_of_date' => '2024-06-30', 'message' => 'As-of date before current session is rejected'],
        ['comparison_session_id' => $ids['sessions']['PREVIOUS'], 'as_of_date' => '2098-06-30', 'message' => 'Future as-of date is rejected'],
        ['comparison_session_id' => $ids['sessions']['PREVIOUS'], 'status_scope' => 'cancelled', 'message' => 'Unsupported status scope is rejected'],
        ['comparison_session_id' => $ids['sessions']['PREVIOUS'], 'shift' => 'Night', 'message' => 'Unsupported raw shift filter is rejected'],
        ['comparison_session_id' => $ids['sessions']['PREVIOUS'], 'technology_id' => 'not-an-id', 'message' => 'Non-numeric technology filter is rejected'],
        ['comparison_session_id' => $ids['sessions']['PREVIOUS'], 'breakdown' => 'address_guess', 'message' => 'Unsupported breakdown is rejected'],
        ['comparison_session_id' => $ids['sessions']['PREVIOUS'], 'grade' => 'Z', 'message' => 'Unsupported previous academic grade is rejected'],
    ] as $invalid) {
        $rejected = false;
        try {
            $service->build(array_merge([
                'current_session_id' => $ids['sessions']['CURRENT'],
                'mode' => 'same_point',
                'as_of_date' => '2025-02-28',
            ], $invalid));
        } catch (InvalidArgumentException $e) {
            $rejected = true;
        }
        comparisonAssert($rejected, $invalid['message']);
    }

    $previewTenantRejected = false;
    try {
        $previewService->resolvePreviewData('admissions_comparison', 'pdf', [
            'current_session_id' => $ids['sessions']['CURRENT'],
            'comparison_session_id' => $ids['sessions']['FOREIGN_PREVIOUS'],
            'mode' => 'full_session',
        ], 'DEV_TEST Institution');
    } catch (InvalidArgumentException $e) {
        $previewTenantRejected = true;
    }
    comparisonAssert($previewTenantRejected, 'Comparison preview rejects a foreign-tenant session');

    $plan = $service->explain([
        'current_session_id' => $ids['sessions']['CURRENT'],
        'comparison_session_id' => $ids['sessions']['PREVIOUS'],
        'mode' => 'full_session',
    ]);
    comparisonAssert($plan !== [] && isset($plan[0]['table']), 'Core aggregate query returns a readable EXPLAIN plan');
} catch (Throwable $e) {
    $failed++;
    fwrite(STDERR, '[FAIL] Unexpected exception: ' . $e->getMessage() . PHP_EOL);
} finally {
    foreach (['admissions' => 'student_admissions', 'students' => 'students', 'academic_classes' => 'academic_classes', 'technologies' => 'technologies', 'departments' => 'departments', 'sessions' => 'academic_sessions', 'institutions' => 'institutions'] as $key => $table) {
        $values = array_values($ids[$key]);
        if ($values) $conn->query("DELETE FROM {$table} WHERE id IN (" . implode(',', array_map('intval', $values)) . ')');
    }
}

echo "\nAdmissions comparison checks: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
