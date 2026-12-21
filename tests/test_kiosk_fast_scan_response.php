<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/AttendanceKioskDeviceService.php';

function kiosk_fast_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 0;
$sessionId = 0;
$otherSessionId = 0;
$departmentId = 0;
$userId = 0;
$studentIds = [];

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $name = "DEV_TEST_KIOSK_FAST_{$suffix}";
    $email = strtolower($name) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $name, $email);
    $stmt->execute();
    $institutionId = (int)$conn->insert_id;
    $stmt->close();
    $devices = new AttendanceKioskDeviceService($conn);
    $branding = $devices->institutionSettings($institutionId);
    kiosk_fast_assert(($branding['institution_name'] ?? null) === $name && !empty($branding['timezone']),
        'Device resolves branding and timezone for its institution.');
    kiosk_fast_assert($devices->institutionSettings(0) === [], 'Missing institution cannot return kiosk settings.');

    $sessionName = "DEV_TEST_KIOSK_SESSION_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionId = (int)$conn->insert_id;
    $stmt->close();

    $actorEmail = 'dev-kiosk-' . strtolower($suffix) . '@example.invalid';
    $actorUsername = 'dev_kiosk_' . strtolower($suffix);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role) VALUES (?, ?, ?, 'hash', 'super_admin')");
    $stmt->bind_param('iss', $institutionId, $actorUsername, $actorEmail);
    $stmt->execute();
    $userId = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, status) VALUES (?, ?, ?, ?, 'Other', 'active')");
    foreach (['SCAN', 'UNSCANNED'] as $label) {
        $roll = "DEV-{$label}-{$suffix}";
        $studentName = "DEV_TEST {$label} Student";
        $stmt->bind_param('iiss', $institutionId, $sessionId, $roll, $studentName);
        $stmt->execute();
        $studentIds[$label] = (int)$stmt->insert_id;
    }
    $stmt->close();

    $otherSessionName = "DEV_TEST_KIOSK_OTHER_SESSION_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)');
    $stmt->bind_param('iss', $institutionId, $otherSessionName, $otherSessionName);
    $stmt->execute();
    $otherSessionId = (int)$conn->insert_id;
    $stmt->close();
    $departmentName = "DEV_TEST_KIOSK_DEPARTMENT_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionId, $departmentName);
    $stmt->execute();
    $departmentId = (int)$conn->insert_id;
    $stmt->close();
    $unscannedRoll = "DEV-UNSCANNED-{$suffix}";
    $admissionKey = "DEV_TEST_KIOSK_ADMISSION_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions
        (institution_id, student_id, roll_number, academic_session_id, department_id, class_name, admission_type, shift, status, admission_date, legacy_import_key)
        VALUES (?, ?, ?, ?, ?, '', 'regular', 'Morning', 'active', CURDATE(), ?)");
    $stmt->bind_param('iisiis', $institutionId, $studentIds['UNSCANNED'], $unscannedRoll, $sessionId, $departmentId, $admissionKey);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare('UPDATE students SET session_id = ? WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('iii', $otherSessionId, $studentIds['UNSCANNED'], $institutionId);
    $stmt->execute();
    $stmt->close();

    $settings = [
        'enable_scanning' => 1,
        'checkin_start' => '00:00:00',
        'checkin_end' => '23:59:59',
        'late_starts_at' => '23:59:59',
        'checkout_start' => null,
        'checkout_end' => null,
        'enable_sms' => 0,
        'auto_mark_absent' => 1,
        'absent_process_time' => '00:00:00',
        'working_days' => 'Mon,Tue,Wed,Thu,Fri,Sat,Sun',
    ];
    $service = new AttendanceService($conn, $institutionId, $sessionId, $userId);
    $roll = "DEV-SCAN-{$suffix}";

    $first = $service->processKioskScan($roll, date('Y-m-d'), $settings, 'super_admin');
    kiosk_fast_assert(($first['success'] ?? false) === true && ($first['checkin'] ?? false) === true, 'Fast kiosk scan records attendance');
    kiosk_fast_assert((int)($first['log']['student_id'] ?? 0) === $studentIds['SCAN'], 'Scan response includes the updated live-log row');
    kiosk_fast_assert(array_key_exists('photo_file', $first['log']), 'Scan response includes protected student-photo metadata');
    kiosk_fast_assert((int)($first['stats_delta']['present'] ?? 0) === 1 && (int)($first['stats_delta']['in_prem'] ?? 0) === 1, 'Scan response includes local KPI deltas');

    $snapshot = $conn->prepare('SELECT class_name, section, eligible_count FROM global_attendance WHERE institution_id = ? AND session_id = ? AND student_id = ? AND att_date = ?');
    $today = date('Y-m-d');
    $snapshot->bind_param('iiis', $institutionId, $sessionId, $studentIds['SCAN'], $today);
    $snapshot->execute();
    $gateSnapshot = $snapshot->get_result()->fetch_assoc() ?: [];
    $snapshot->close();
    kiosk_fast_assert(array_key_exists('class_name', $gateSnapshot) && array_key_exists('section', $gateSnapshot), 'Gate attendance stores class and section history snapshots');
    kiosk_fast_assert((int)($gateSnapshot['eligible_count'] ?? 0) === 2, 'Gate attendance stores its eligible-student denominator');

    $secondScannerConn = new mysqli($servername, $username, $password, $dbname);
    $secondScannerConn->set_charset('utf8mb4');
    $secondScannerService = new AttendanceService($secondScannerConn, $institutionId, $sessionId, $userId);
    $duplicate = $secondScannerService->processKioskScan($roll, date('Y-m-d'), $settings, 'super_admin');
    $secondScannerConn->close();
    kiosk_fast_assert(($duplicate['already'] ?? false) === true && array_sum($duplicate['stats_delta'] ?? []) === 0, 'Duplicate scan returns a zero-delta response');

    $historicalDate = date('Y-m-d', strtotime('-1 day'));
    $historical = $service->processKioskScan($roll, $historicalDate, $settings, 'super_admin');
    kiosk_fast_assert(!empty($historical['success']) && !empty($historical['historical']), 'Historical scan records an explicit date correction');
    $historicalStmt = $conn->prepare('SELECT checkin_time, checkout_time, status FROM global_attendance WHERE institution_id = ? AND student_id = ? AND att_date = ?');
    $historicalStmt->bind_param('iis', $institutionId, $studentIds['SCAN'], $historicalDate);
    $historicalStmt->execute();
    $historicalRow = $historicalStmt->get_result()->fetch_assoc() ?: [];
    $historicalStmt->close();
    kiosk_fast_assert(($historicalRow['status'] ?? '') === 'present' && $historicalRow['checkin_time'] === null && $historicalRow['checkout_time'] === null, 'Historical correction does not invent presence times');

    $stats = $service->getKioskDashboardStats(date('Y-m-d'), $settings);
    kiosk_fast_assert(
        (int)($stats['total'] ?? 0) === 2
        && (int)($stats['present'] ?? 0) === 1
        && (int)($stats['in_prem'] ?? 0) === 1
        && (int)($stats['absent'] ?? 0) === 0,
        'Single-pass kiosk statistics return accurate totals'
    );
    kiosk_fast_assert((int)($stats['total'] ?? 0) === 2, 'Gate totals honor the active admission roster when canonical placement differs');
    $stmt = $conn->prepare('SELECT COUNT(*) AS total FROM global_attendance WHERE institution_id = ? AND student_id = ?');
    $stmt->bind_param('ii', $institutionId, $studentIds['UNSCANNED']);
    $stmt->execute();
    $unscannedRows = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    kiosk_fast_assert($unscannedRows === 0, 'Statistics refresh does not run absentee automation');

    kiosk_fast_assert($service->triggerAutomatedAbsents($settings, $today) === false,
        'Automatic absence waits while the late check-in window is open');
    $automatedCount = $service->triggerAutomatedAbsents($settings, $today, true);
    kiosk_fast_assert($automatedCount === 1, 'Automated absence uses the lifecycle-aware gate roster');
    $stmt = $conn->prepare('SELECT session_id, status FROM global_attendance WHERE institution_id = ? AND student_id = ? AND att_date = ?');
    $stmt->bind_param('iis', $institutionId, $studentIds['UNSCANNED'], $today);
    $stmt->execute();
    $automatedAbsent = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    kiosk_fast_assert((int)($automatedAbsent['session_id'] ?? 0) === $sessionId && ($automatedAbsent['status'] ?? '') === 'absent', 'Automated absence stores the active admission session identity');
    $stmt = $conn->prepare('DELETE FROM global_attendance WHERE institution_id = ? AND student_id = ? AND att_date = ?');
    $stmt->bind_param('iis', $institutionId, $studentIds['UNSCANNED'], $today);
    $stmt->execute();
    $stmt->close();

    $burstRolls = [];
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, status) VALUES (?, ?, ?, ?, 'Other', 'active')");
    for ($i = 1; $i <= 24; $i++) {
        $label = 'BURST_' . $i;
        $roll = "DEV-BURST-{$i}-{$suffix}";
        $studentName = "DEV_TEST Burst Student {$i}";
        $stmt->bind_param('iiss', $institutionId, $sessionId, $roll, $studentName);
        $stmt->execute();
        $studentIds[$label] = (int)$stmt->insert_id;
        $burstRolls[] = $roll;
    }
    $stmt->close();

    $latencies = [];
    $burstSucceeded = true;
    foreach ($burstRolls as $burstRoll) {
        $started = hrtime(true);
        $result = $service->processKioskScan($burstRoll, date('Y-m-d'), $settings, 'super_admin');
        $latencies[] = (hrtime(true) - $started) / 1_000_000;
        $burstSucceeded = $burstSucceeded && !empty($result['success']) && !empty($result['checkin']);
    }
    sort($latencies);
    $p95Ms = $latencies[(int)floor((count($latencies) - 1) * 0.95)];
    kiosk_fast_assert($burstSucceeded, 'Burst scan records every consecutive student');
    kiosk_fast_assert($p95Ms < 500, sprintf('Burst scan service p95 stays below 500 ms (%.2f ms)', $p95Ms));

    $js = file_get_contents(__DIR__ . '/../student_management/assets/js/kiosk.js') ?: '';
    kiosk_fast_assert(str_contains($js, 'if (result.log) upsertScanLog(result.log);'), 'Client updates the live log from the synchronized scan response');
    kiosk_fast_assert(str_contains($js, 'scanQueue.push({') && str_contains($js, 'rollNo,') && str_contains($js, 'capturedAt:') && str_contains($js, 'drainScanQueue();'), 'Client queues rapid hardware and camera scans instead of dropping them');
    kiosk_fast_assert(str_contains($js, 'commitScanLocally(scan)') && !str_contains($js, "fd.append('action', 'process_scan')"), 'Every kiosk scan commits locally before server synchronization');
    kiosk_fast_assert(str_contains($js, "document.getElementById('logsTableBody') && !document.hidden"), 'Hidden scanner tabs pause database reconciliation polling');
    kiosk_fast_assert(
        preg_match('/Statistics are already rendered server-side;[^\n]*\n\s*window\.refreshLogs\(\);\s*\n\s*\/\/ Modal/', $js) === 1,
        'Initial page load reuses server-rendered statistics'
    );
    kiosk_fast_assert(str_contains($js, '/attachment/${encodeURIComponent(log.photo_file)}'), 'Client renders scan photographs through the protected attachment route');

    $serviceSource = file_get_contents(__DIR__ . '/../includes/AttendanceService.php') ?: '';
    kiosk_fast_assert(str_contains($serviceSource, 'GET_LOCK(?, 2)') && str_contains($serviceSource, 'RELEASE_LOCK(?)'), 'Server serializes simultaneous gate scans for the same student');
    kiosk_fast_assert(str_contains($serviceSource, 'TIMESTAMPDIFF(SECOND, updated_at, NOW())'), 'Server enforces the scan cooldown across separate browser devices');
    kiosk_fast_assert(str_contains($serviceSource, 'timetable_override') && str_contains($serviceSource, 'QR attendance can start only during the configured timetable period.'), 'QR sessions enforce timetable windows with an explicit override path');

    $savedSettings = $service->saveGlobalAttendanceSettings([
        'enable_scanning' => '1',
        'explicit_late_window' => '1',
        'checkin_start' => '07:00',
        'checkin_end' => '10:00',
        'late_starts_at' => '08:00',
        'checkout_start' => '13:00',
        'checkout_end' => '18:00',
        'absent_process_time' => '18:00',
        'working_days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
        'scan_debounce_seconds' => '5',
        'day_overrides' => [
            'Fri' => [
                'enabled' => '1',
                'checkin_start' => '07:30',
                'checkin_end' => '09:30',
                'late_starts_at' => '08:15',
                'checkout_start' => '11:30',
                'checkout_end' => '14:00',
                'absent_process_time' => '14:30',
            ],
        ],
    ], $actorEmail);
    kiosk_fast_assert(!empty($savedSettings['success']), 'Weekday timing override saves atomically with global settings');

    $reloadedSettings = $service->getGlobalAttendanceSettings();
    $friday = $service->resolveAttendanceSchedule($reloadedSettings, '2026-10-30');
    $thursday = $service->resolveAttendanceSchedule($reloadedSettings, '2026-10-29');
    kiosk_fast_assert(($friday['checkout_start'] ?? '') === '11:30:00' && !empty($friday['has_day_override']), 'Friday resolves its custom attendance timing');
    kiosk_fast_assert(($thursday['checkout_start'] ?? '') === '13:00:00' && empty($thursday['has_day_override']), 'Days without overrides retain institution defaults');
    kiosk_fast_assert($thursday['late_starts_at'] === '08:00:00' && $thursday['checkin_end'] === '10:00:00'
        && $friday['late_starts_at'] === '08:15:00' && $friday['checkin_end'] === '09:30:00',
        'Default and Friday late windows preserve their own start and end');
    $fridayPanel = (static function (AttendanceService $attendanceService, array $settings): string {
        $selected_date = '2026-10-30';
        ob_start();
        require __DIR__ . '/../student_management/views/attendance/kiosk/scanner_panel.php';
        return (string)ob_get_clean();
    })($service, $reloadedSettings);
    kiosk_fast_assert(str_contains($fridayPanel, '8:15 AM – 9:30 AM') && str_contains($fridayPanel, '11:30 AM – 2:00 PM'),
        'Online scanner shows the Friday late and checkout ranges');

    $invalidDefault = $service->saveGlobalAttendanceSettings([
        'enable_scanning' => '1', 'explicit_late_window' => '1',
        'working_days' => ['Mon', 'Fri'],
        'checkin_start' => '09:00', 'late_starts_at' => '10:00', 'checkin_end' => '09:40',
        'checkout_start' => '12:00', 'checkout_end' => '13:00',
    ], $actorEmail);
    kiosk_fast_assert(empty($invalidDefault['success']) && str_contains($invalidDefault['message'], 'invalid time order'),
        'Explicit late endpoints are validated without silently swapping the entered values');

    $invalidSettings = $service->saveGlobalAttendanceSettings([
        'enable_scanning' => '1',
        'explicit_late_window' => '1',
        'checkin_start' => '07:00',
        'checkin_end' => '10:00',
        'late_starts_at' => '08:00',
        'checkout_start' => '13:00',
        'checkout_end' => '18:00',
        'absent_process_time' => '18:00',
        'working_days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
        'day_overrides' => [
            'Fri' => [
                'enabled' => '1',
                'checkin_start' => '07:30',
                'checkin_end' => '12:00',
                'late_starts_at' => '08:15',
                'checkout_start' => '11:30',
                'checkout_end' => '14:00',
                'absent_process_time' => '14:30',
            ],
        ],
    ], $actorEmail);
    kiosk_fast_assert(empty($invalidSettings['success']) && str_contains((string)($invalidSettings['message'] ?? ''), 'Fri custom timing has an invalid time order'), 'Invalid weekday timing returns an actionable error');
    $settingsAfterRejectedSave = $service->getGlobalAttendanceSettings();
    kiosk_fast_assert(($settingsAfterRejectedSave['day_schedules']['Fri']['checkin_start'] ?? '') === '07:30:00', 'Rejected weekday timing leaves the saved schedule unchanged');

    $legacyOrderedSettings = $service->saveGlobalAttendanceSettings([
        'enable_scanning' => '1',
        'checkin_start' => '07:00',
        'checkin_end' => '08:00',
        'late_starts_at' => '10:00',
        'checkout_start' => '13:00',
        'checkout_end' => '18:00',
        'absent_process_time' => '18:00',
        'working_days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
        'day_overrides' => [
            'Fri' => [
                'enabled' => '1',
                'checkin_start' => '07:30',
                'checkin_end' => '08:15',
                'late_starts_at' => '09:30',
                'checkout_start' => '11:30',
                'checkout_end' => '14:00',
                'absent_process_time' => '14:30',
            ],
        ],
    ], $actorEmail);
    kiosk_fast_assert(!empty($legacyOrderedSettings['success']), 'Legacy reversed late and check-in end values are normalized during save');
    $normalizedSettings = $service->getGlobalAttendanceSettings();
    kiosk_fast_assert(($normalizedSettings['checkin_end'] ?? '') === '10:00:00' && ($normalizedSettings['late_starts_at'] ?? '') === '08:00:00', 'Global legacy timing order is normalized without changing its effective window');
    kiosk_fast_assert(($normalizedSettings['day_schedules']['Fri']['checkin_end'] ?? '') === '09:30:00' && ($normalizedSettings['day_schedules']['Fri']['late_starts_at'] ?? '') === '08:15:00', 'Weekday legacy timing order is normalized without changing its effective window');

    $bulkResult = $service->bulkMarkAbsentsForDate($today, $actorEmail, $reloadedSettings);
    kiosk_fast_assert(!empty($bulkResult['success']), 'Bulk absence uses the lifecycle-aware gate roster');
    $stmt = $conn->prepare('SELECT session_id, status FROM global_attendance WHERE institution_id = ? AND student_id = ? AND att_date = ?');
    $stmt->bind_param('iis', $institutionId, $studentIds['UNSCANNED'], $today);
    $stmt->execute();
    $lifecycleAbsent = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    kiosk_fast_assert((int)($lifecycleAbsent['session_id'] ?? 0) === $sessionId && ($lifecycleAbsent['status'] ?? '') === 'absent', 'Bulk absence stores the active admission session identity');
    $pastBulk = $service->bulkMarkAbsentsForDate($historicalDate, $actorEmail, $reloadedSettings);
    kiosk_fast_assert(empty($pastBulk['success']) && str_contains((string)($pastBulk['message'] ?? ''), 'cannot be reconstructed safely'), 'Past bulk absence fails closed when its roster cannot be reconstructed');

    $closedDaySettings = $reloadedSettings;
    $closedDaySettings['working_days'] = '';
    $closedDayScan = $service->processKioskScan($roll, date('Y-m-d'), $closedDaySettings, 'super_admin');
    kiosk_fast_assert(empty($closedDayScan['success']) && str_contains((string)($closedDayScan['message'] ?? ''), 'not scheduled'), 'Non-working days reject kiosk scans');

    $moveHistoricalStudent = $conn->prepare("UPDATE students SET class_name = 'DEV_TEST_MOVED' WHERE id = ? AND institution_id = ?");
    $moveHistoricalStudent->bind_param('ii', $studentIds['SCAN'], $institutionId);
    $moveHistoricalStudent->execute();
    $moveHistoricalStudent->close();
    $historicalDetails = $service->getGlobalAttendanceDetails($historicalDate, '');
    kiosk_fast_assert(count($historicalDetails['students'] ?? []) === 1 && ($historicalDetails['students'][0]['name'] ?? '') === "DEV_TEST SCAN Student", 'Historical gate details use attendance snapshots after a class transfer');
    kiosk_fast_assert((int)($historicalDetails['summary']['eligible_total'] ?? 0) === 2 && (int)($historicalDetails['summary']['unmarked'] ?? 0) === 1, 'Historical gate details preserve the saved denominator');

    $lateRoll = "DEV-LATE-{$suffix}";
    $lateName = 'DEV_TEST Late Student';
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, status) VALUES (?, ?, ?, ?, 'Other', 'active')");
    $stmt->bind_param('iiss', $institutionId, $sessionId, $lateRoll, $lateName);
    $stmt->execute();
    $studentIds['LATE'] = (int)$stmt->insert_id;
    $stmt->close();
    $lateDate = date('Y-m-d', strtotime('-1 day'));
    $lateSettings = array_merge($settings, [
        'checkin_start' => '09:00:00',
        'checkin_end' => '09:31:00',
        'late_starts_at' => '09:30:00',
        'checkout_start' => '10:20:00',
        'checkout_end' => '12:15:00',
    ]);
    $lateScan = $service->processKioskScan($lateRoll, $lateDate, $lateSettings, 'super_admin', '', $lateDate . ' 09:30:00');
    kiosk_fast_assert(!empty($lateScan['success']) && !empty($lateScan['checkin']) && ($lateScan['log']['status'] ?? '') === 'late', 'Timing windows mark an arrival exactly at the late threshold as late');
    kiosk_fast_assert(($lateScan['message'] ?? '') === 'LATE CHECK-IN recorded successfully!', 'Late kiosk result explicitly identifies the late arrival');

    $gapRoll = "DEV-GAP-{$suffix}";
    $gapName = 'DEV_TEST Window Gap Student';
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, status) VALUES (?, ?, ?, ?, 'Other', 'active')");
    $stmt->bind_param('iiss', $institutionId, $sessionId, $gapRoll, $gapName);
    $stmt->execute();
    $studentIds['GAP'] = (int)$stmt->insert_id;
    $stmt->close();
    $gapScan = $service->processKioskScan($gapRoll, $lateDate, $lateSettings, 'super_admin', '', $lateDate . ' 09:45:00');
    kiosk_fast_assert(empty($gapScan['success']) && str_contains((string)($gapScan['message'] ?? ''), 'Out of Time Window'), '9:45 AM is out of time when check-in closes at 9:31 AM and checkout opens at 10:20 AM');

    $bulkService = new AttendanceService($conn, $institutionId, $sessionId, $userId, 'super_admin');
    $stmt = $conn->prepare("INSERT INTO global_attendance (institution_id, session_id, att_date, student_id, status, checkin_time, checkout_time) VALUES (?, ?, ?, ?, 'present', '09:00:00', '12:55:00')");
    $stmt->bind_param('iisi', $institutionId, $sessionId, $lateDate, $studentIds['GAP']);
    $stmt->execute();
    $stmt->close();
    $preview = $bulkService->previewBulkCheckout($lateDate);
    kiosk_fast_assert($preview['count'] === 1 && $preview['latest_checkin'] === '09:30:00', 'Bulk preview targets the open late check-in for the selected day and session');
    $otherSessionService = new AttendanceService($conn, $institutionId, $otherSessionId, $userId, 'super_admin');
    kiosk_fast_assert($otherSessionService->previewBulkCheckout($lateDate)['count'] === 0, 'Bulk preview is session scoped');
    $anonymousService = new AttendanceService($conn, $institutionId, $sessionId);
    kiosk_fast_assert(empty($anonymousService->previewBulkCheckout($lateDate)['success']), 'Bulk preview requires a user identity');
    kiosk_fast_assert(empty($bulkService->bulkCheckout($lateDate, '09:29', 'DEV_TEST invalid time', $preview['fingerprint'])['success']), 'Bulk checkout rejects time before the latest check-in');
    kiosk_fast_assert(empty($bulkService->bulkCheckout($lateDate, '13:20', 'DEV_TEST stale preview', str_repeat('0', 64))['success']), 'Bulk checkout rejects a changed preview');
    $invalidActor = new AttendanceService($conn, $institutionId, $sessionId, 2147483647, 'super_admin');
    kiosk_fast_assert(empty($invalidActor->bulkCheckout($lateDate, '13:20', 'DEV_TEST audit rollback', $preview['fingerprint'])['success'])
        && $bulkService->previewBulkCheckout($lateDate)['count'] === 1, 'Bulk checkout rolls back when the audit actor is invalid');
    $bulkResult = $bulkService->bulkCheckout($lateDate, '13:20', 'DEV_TEST administrative closure', $preview['fingerprint']);
    kiosk_fast_assert(!empty($bulkResult['success']) && $bulkResult['count'] === 1, 'Bulk checkout applies the confirmed batch');
    $stmt = $conn->prepare("SELECT status, checkout_time, checkout_is_administrative FROM global_attendance WHERE institution_id = ? AND session_id = ? AND att_date = ? AND student_id = ?");
    $stmt->bind_param('iisi', $institutionId, $sessionId, $lateDate, $studentIds['LATE']);
    $stmt->execute();
    $closed = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    kiosk_fast_assert($closed['status'] === 'late' && $closed['checkout_time'] === '13:20:00'
        && (int)$closed['checkout_is_administrative'] === 1, 'Bulk checkout preserves attendance status and marks checkout administrative');
    kiosk_fast_assert(empty($bulkService->bulkCheckout($lateDate, '13:21', 'DEV_TEST duplicate', $preview['fingerprint'])['success']), 'A repeated bulk checkout cannot change an existing checkout');
    $stmt = $conn->prepare("SELECT checkout_time, checkout_is_administrative FROM global_attendance WHERE institution_id = ? AND session_id = ? AND att_date = ? AND student_id = ?");
    $stmt->bind_param('iisi', $institutionId, $sessionId, $lateDate, $studentIds['GAP']);
    $stmt->execute();
    $previousCheckout = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    kiosk_fast_assert($previousCheckout['checkout_time'] === '12:55:00' && !(int)$previousCheckout['checkout_is_administrative'],
        'Bulk checkout preserves an existing gate checkout');
    $stmt = $conn->prepare("SELECT COUNT(*) FROM audit_events WHERE institution_id = ? AND actor_user_id = ? AND action_code = 'ATTENDANCE_GATE_BULK_CHECKOUT'");
    $stmt->bind_param('ii', $institutionId, $userId);
    $stmt->execute();
    $auditCount = (int)$stmt->get_result()->fetch_row()[0];
    $stmt->close();
    kiosk_fast_assert($auditCount === 1, 'Bulk checkout produces one administrator-attributed audit event');

    echo "All fast kiosk scan checks passed.\n";
} finally {
    if ($institutionId > 0) {
        $stmt = $conn->prepare("DELETE FROM audit_events WHERE institution_id = ? AND action_code = 'ATTENDANCE_GATE_BULK_CHECKOUT'");
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $conn->query('DELETE FROM global_attendance WHERE institution_id = ' . $institutionId);
        $conn->query('DELETE FROM sms_queue WHERE institution_id = ' . $institutionId);
        $conn->query('DELETE FROM student_admissions WHERE institution_id = ' . $institutionId);
    }
    if ($studentIds) {
        $conn->query('DELETE FROM students WHERE id IN (' . implode(',', array_map('intval', array_values($studentIds))) . ')');
    }
    if ($userId > 0) $conn->query('DELETE FROM users WHERE id = ' . $userId);
    if ($departmentId > 0) $conn->query('DELETE FROM departments WHERE id = ' . $departmentId);
    if ($otherSessionId > 0) $conn->query('DELETE FROM academic_sessions WHERE id = ' . $otherSessionId);
    if ($sessionId > 0) $conn->query('DELETE FROM academic_sessions WHERE id = ' . $sessionId);
    if ($institutionId > 0) $conn->query('DELETE FROM institutions WHERE id = ' . $institutionId);
}
