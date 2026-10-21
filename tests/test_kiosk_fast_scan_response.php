<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AttendanceService.php';

function kiosk_fast_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 0;
$sessionId = 0;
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

    $sessionName = "DEV_TEST_KIOSK_SESSION_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionId = (int)$conn->insert_id;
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
    $service = new AttendanceService($conn, $institutionId, $sessionId, 0);
    $roll = "DEV-SCAN-{$suffix}";

    $first = $service->processKioskScan($roll, date('Y-m-d'), $settings, 'super_admin');
    kiosk_fast_assert(($first['success'] ?? false) === true && ($first['checkin'] ?? false) === true, 'Fast kiosk scan records attendance');
    kiosk_fast_assert((int)($first['log']['student_id'] ?? 0) === $studentIds['SCAN'], 'Scan response includes the updated live-log row');
    kiosk_fast_assert(array_key_exists('photo_file', $first['log']), 'Scan response includes protected student-photo metadata');
    kiosk_fast_assert((int)($first['stats_delta']['present'] ?? 0) === 1 && (int)($first['stats_delta']['in_prem'] ?? 0) === 1, 'Scan response includes local KPI deltas');

    $duplicate = $service->processKioskScan($roll, date('Y-m-d'), $settings, 'super_admin');
    kiosk_fast_assert(($duplicate['already'] ?? false) === true && array_sum($duplicate['stats_delta'] ?? []) === 0, 'Duplicate scan returns a zero-delta response');

    $stats = $service->getKioskDashboardStats(date('Y-m-d'), $settings);
    kiosk_fast_assert(
        (int)($stats['total'] ?? 0) === 2
        && (int)($stats['present'] ?? 0) === 1
        && (int)($stats['in_prem'] ?? 0) === 1
        && (int)($stats['absent'] ?? 0) === 0,
        'Single-pass kiosk statistics return accurate totals'
    );
    $stmt = $conn->prepare('SELECT COUNT(*) AS total FROM global_attendance WHERE institution_id = ? AND student_id = ?');
    $stmt->bind_param('ii', $institutionId, $studentIds['UNSCANNED']);
    $stmt->execute();
    $unscannedRows = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    kiosk_fast_assert($unscannedRows === 0, 'Statistics refresh does not run absentee automation');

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
    kiosk_fast_assert(str_contains($js, 'if (data.log) upsertScanLog(data.log);'), 'Client updates the live log from the scan response');
    kiosk_fast_assert(str_contains($js, 'scanQueue.push({ rollNo, retries: 0 });') && str_contains($js, 'drainScanQueue();'), 'Client queues rapid hardware and camera scans instead of dropping them');
    kiosk_fast_assert(str_contains($js, 'controller.abort()') && str_contains($js, 'scan.retries < 1'), 'Client times out and retries one interrupted scan');
    kiosk_fast_assert(str_contains($js, "document.getElementById('logsTableBody') && !document.hidden"), 'Hidden scanner tabs pause database reconciliation polling');
    kiosk_fast_assert(
        preg_match('/Statistics are already rendered server-side;[^\n]*\n\s*window\.refreshLogs\(\);\s*\n\s*\/\/ Modal/', $js) === 1,
        'Initial page load reuses server-rendered statistics'
    );
    kiosk_fast_assert(str_contains($js, '/attachment/${encodeURIComponent(log.photo_file)}'), 'Client renders scan photographs through the protected attachment route');

    $serviceSource = file_get_contents(__DIR__ . '/../includes/AttendanceService.php') ?: '';
    kiosk_fast_assert(str_contains($serviceSource, 'GET_LOCK(?, 2)') && str_contains($serviceSource, 'RELEASE_LOCK(?)'), 'Server serializes simultaneous gate scans for the same student');

    echo "All fast kiosk scan checks passed.\n";
} finally {
    if ($institutionId > 0) {
        $conn->query('DELETE FROM global_attendance WHERE institution_id = ' . $institutionId);
        $conn->query('DELETE FROM sms_queue WHERE institution_id = ' . $institutionId);
    }
    if ($studentIds) {
        $conn->query('DELETE FROM students WHERE id IN (' . implode(',', array_map('intval', array_values($studentIds))) . ')');
    }
    if ($sessionId > 0) $conn->query('DELETE FROM academic_sessions WHERE id = ' . $sessionId);
    if ($institutionId > 0) $conn->query('DELETE FROM institutions WHERE id = ' . $institutionId);
}
