<?php

$root = dirname(__DIR__);
$subjectController = file_get_contents($root . '/student_management/attendance_ajax.php');
$attendanceAjax = $subjectController;
$attendanceController = file_get_contents($root . '/student_management/attendance.php');
$gateController = file_get_contents($root . '/student_management/global_attendance.php');
$kioskScript = file_get_contents($root . '/student_management/assets/js/kiosk.js');
$attendanceScript = file_get_contents($root . '/student_management/assets/js/attendance.js');
$attendanceService = file_get_contents($root . '/includes/AttendanceService.php');
$exportController = file_get_contents($root . '/student_management/attendance_export.php');
$directQrController = file_get_contents($root . '/student_management/mark_attendance_qr.php');
$exitController = file_get_contents($root . '/student_management/student_exit_authorizations.php');
$exitService = file_get_contents($root . '/includes/StudentExitAuthorizationService.php');
$attendanceWorker = file_get_contents($root . '/tools/run_attendance_worker.php');

$checks = [
    'attendance uses shared CSRF validation without logging tokens' =>
        str_contains($subjectController, 'if (!verifyCSRFToken())')
        && !preg_match('/error_log\([^\n]*csrf_token/i', $subjectController),
    'only history uses records access and other actions require attendance' =>
        str_contains($subjectController, "\$historyRequest = in_array(\$action, ['get_attendance_history', 'get_attendance_details', 'get_session_details'], true)")
        && str_contains($subjectController, "\$historyRequest ? !checkPermission('attendance_records') : !checkPermission('attendance')"),
    'write action list includes all subject mutations' => !array_filter(
        ['create_session', 'stop_qr_session', 'mark_individual', 'mark_remaining_absent', 'mark_multi_roll'],
        static fn(string $action): bool => !str_contains($subjectController, "'{$action}'")
    ),
    'gate log deletion requires configure capability' => preg_match('/if \(\$action === \'delete_log\'\).*?if \(!\$canConfigureAttendance\)/s', $gateController) === 1,
    'read-only kiosk omits delete control' => str_contains($kioskScript, 'window.kioskCanDeleteLogs'),
    'automated absence requires an active session' => str_contains($attendanceService, 'if ($this->session_id <= 0) return false;'),
    'automated absence scopes students to the active session' => substr_count($attendanceService, 's.session_id = ?') >= 2,
    'automatic attendance messages respect auto-send' => str_contains($attendanceService, "empty(\$settings['auto_send_sms'])"),
    'manual absence action reports queued and skipped alerts' => str_contains($attendanceService, "'queued_count' => \$queued_count")
        && str_contains($attendanceService, "'skipped_count' => \$skipped_count"),
    'attendance history keeps subjects separate' => str_contains($attendanceService, ', a.subject_id, a.lecture_start'),
    'attendance averages use the complete filtered dataset' => str_contains($attendanceService, 'AS known_turnout, SUM(eligible_count)')
        && str_contains($attendanceService, 'FROM ($grouped) registers'),
    'historical details use attendance snapshots rather than current cohorts' => str_contains($attendanceService, "\$date === date('Y-m-d')")
        && str_contains($attendanceService, 'max($snapshot,$marked)'),
    'selected student export header is tenant scoped' => str_contains($attendanceService, 'WHERE id = ? AND institution_id = ?'),
    'attendance CSV emits all declared columns' => substr_count($attendanceService, 'self::sanitizeExportCell(') >= 10,
    'all attendance export formats are audited' => strpos($exportController, '$auditRecorded =') < strpos($exportController, "if (\$format === 'csv')"),
    'attendance export fails closed on audit failure' => str_contains($exportController, 'if (!$auditRecorded)'),
    'attendance export validates dates and caps rows' => str_contains($attendanceService, "throw new InvalidArgumentException('Select a valid attendance export date range.')")
        && str_contains($attendanceService, 'LIMIT 10001')
        && str_contains($attendanceService, "throw new LengthException('Attendance export exceeds 10,000 rows."),
    'batch attendance rejects invalid statuses' => str_contains($attendanceService, 'Attendance contains an invalid status.'),
    'past subject attendance requires its dedicated permission' => str_contains($attendanceService, "checkPermission('edit_past_attendance')")
        && str_contains($attendanceService, 'You do not have permission to edit past attendance.'),
    'current subject joins include academic session identity' => substr_count($attendanceService, 'AND (? = -1 OR a.session_id = ?)') >= 4,
    'attendance result renderers escape student-controlled values' => str_contains($attendanceScript, '${escapeHtml(s.name)}')
        && str_contains($attendanceScript, '${escapeHtml(res.name)}')
        && str_contains($attendanceScript, '${escapeHtml(res.roll_no)}')
        && !str_contains($attendanceScript, '${res.name}</div>'),
    'batch attendance writes the validated cohort snapshot' => str_contains($attendanceService, 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'),
    'batch attendance counts changed rows only' => str_contains($attendanceService, 'if ($stmt->affected_rows > 0) $marked++;'),
    'gate scans reject future attendance dates' => str_contains($attendanceService, "\$targetDate > new DateTime('today')"),
    'historical gate corrections do not invent scan times' => str_contains($attendanceService, 'Historical attendance recorded without inventing check-in or check-out times.')
        && !str_contains($attendanceService, "\$now = '09:00:00'"),
    'repeat checkout is idempotent' => substr_count($attendanceService, 'Already Checked Out at') >= 2,
    'global history aggregates leave' => str_contains($attendanceService, "SUM(a.status='leave') AS leave_count"),
    'global risk uses supported statuses only' => !str_contains($attendanceService, "ga.status IN ('present', 'late', 'excused')"),
    'bulk absence is atomic and holiday aware' => str_contains($attendanceService, 'Cannot mark absences on a holiday.')
        && str_contains($attendanceService, 'The bulk absence audit could not be recorded.'),
    'direct QR mutation requires POST and CSRF' => str_contains($directQrController, "\$_SERVER['REQUEST_METHOD'] === 'POST'")
        && str_contains($directQrController, "hash_equals(\$_SESSION['csrf_token']"),
    'direct QR enforces portal scan module' => str_contains($directQrController, "requireStudentPortalModuleEnabled('scan'"),
    'both QR paths share one transactional marker' => str_contains($attendanceService, 'self::markQRAttendance($conn, $qr_token'),
    'QR rate limit uses student and session token' => str_contains($attendanceService, "\$institution_id . ':' . \$student_id . ':' . \$token"),
    'new QR session expires prior sessions atomically' => str_contains($attendanceService, 'Unable to expire the previous QR session.')
        && str_contains($attendanceService, 'DATE_SUB(NOW(), INTERVAL 1 SECOND)'),
    'QR timetable overrides require a dedicated permission and reason' => str_contains($attendanceController, "checkPermission('attendance_qr_override')")
        && str_contains($attendanceAjax, 'You do not have permission to override the timetable.')
        && str_contains($attendanceService, 'Enter a clear reason for the timetable override.'),
    'QR live list includes late students with status' => str_contains($attendanceService, "a.status IN ('present', 'late')")
        && str_contains($attendanceService, 's.roll_no, a.status'),
    'absence automation runs from a tenant-safe CLI worker' => str_contains($attendanceWorker, "require_once __DIR__ . '/cli_only.php'")
        && str_contains($attendanceWorker, "approval_status = 'approved'")
        && !str_contains($gateController, 'force_cron'),
    'attendance worker uses institution timezone' => str_contains($attendanceWorker, 'active_session_id, timezone FROM institutions')
        && str_contains($attendanceWorker, "\$institution['timezone']")
        && !str_contains($attendanceWorker, "\$settings['sms_timezone']"),
    'automatic absence run state fails closed on prepare failure' => str_contains($attendanceService, 'if (!$update_stmt) {')
        && str_contains($attendanceService, '$this->conn->rollback();'),
    'gate and automatic attendance mutations are transactionally audited' => str_contains($attendanceService, "'ATTENDANCE_GATE_CHECKIN'")
        && str_contains($attendanceService, "'ATTENDANCE_GATE_CHECKOUT'")
        && str_contains($attendanceService, "'ATTENDANCE_GATE_CORRECTION'")
        && str_contains($attendanceService, "'ATTENDANCE_AUTOMATED_ABSENCE'")
        && str_contains($attendanceService, 'Attendance audit event could not be recorded.'),
    'QR live statistics use the saved session denominator' => str_contains($attendanceService, 'technology_id, eligible_count')
        && str_contains($attendanceService, "\$sess['eligible_count'] !== null"),
    'one-time exit usage verifies the authorization status update' => str_contains($exitService, '$stmt->execute() && $stmt->affected_rows === 1'),
    'batch attendance treats an unchanged retry as success' => str_contains($attendanceService, "'unchanged' => count(\$attendance_data) - \$marked")
        && str_contains($attendanceService, 'Attendance was already up to date.'),
    'batch attendance has a single service-owned audit write' => !str_contains($attendanceController, 'logAdminAction($conn')
        && str_contains($attendanceService, "'ATTENDANCE_MARK'"),
    'kiosk autofocus listener is SPA guarded' => str_contains($kioskScript, 'globalAttendanceAutofocusBound')
        && str_contains($kioskScript, "document.getElementById('qrInput')"),
    'global attendance timings are service validated' => str_contains($attendanceService, 'Select at least one valid attendance working day.')
        && str_contains($attendanceService, 'Attendance timings must use a valid 24-hour time.')
        && str_contains($attendanceService, 'Attendance timings have an invalid time order.'),
    'attendance clients do not receive raw database errors' => !str_contains($attendanceService, 'Prepare failed:')
        && !str_contains($attendanceService, 'Database error saving attendance:')
        && str_contains($attendanceService, '} catch (Throwable $e) {'),
    'student attendance summaries are active-session scoped' => substr_count($attendanceService, 'student_id = ? AND institution_id = ? AND session_id = ?') >= 4,
    'weekday overrides reject impossible time ordering' => str_contains($attendanceService, "\$values['checkin_start'] >= \$values['checkin_end']")
        && str_contains($attendanceService, "\$values['checkout_start'] >= \$values['checkout_end']"),
    'historical attendance never queues a current-date message' => str_contains($attendanceService, "if (\$eventDate !== date('Y-m-d'))")
        && str_contains($attendanceService, ":' . \$eventDate . ':'"),
    'multi-roll attendance uses one atomic batch' => str_contains($attendanceService, '$result = $this->markAttendanceBatch($date, $subjectId, $attendanceData, $remarks, $scope);')
        && !preg_match('/function markMultiRoll.*?markIndividual\(/s', $attendanceService),
    'attendance joins enforce tenant equality' => !preg_match('/JOIN students s ON (?:a|ga)\.student_id = s\.id(?! AND s\.institution_id)/', $attendanceService),
    'lifecycle roster selects one deterministic active admission' => substr_count($attendanceService, "AND sa2.status = 'active'") >= 2
        && substr_count($attendanceService, 'ORDER BY sa2.id DESC') >= 4,
    'gate totals and absence workflows share the lifecycle roster' => substr_count($attendanceService, '$this->getActiveGateRoster(') >= 3
        && str_contains($attendanceService, 'a past unmarked roster cannot be reconstructed safely'),
    'kiosk lookup uses effective lifecycle identity' => str_contains($attendanceService, 'COALESCE(sa.roll_number, s.roll_no) = ?')
        && str_contains($attendanceService, 'COALESCE(sa.technology_id, s.technology_id) AS technology_id'),
    'subject attendance audit occurs before commit' => strpos($attendanceService, "'ATTENDANCE_MARK'") < strpos($attendanceService, '$this->conn->commit();', strpos($attendanceService, "'ATTENDANCE_MARK'")),
    'settings and deletion audits are transaction coupled' => str_contains($attendanceService, 'Attendance settings could not be audited. No changes were applied.')
        && str_contains($attendanceService, 'Attendance deletion audit could not be recorded.'),
    'exit create and revoke audits are transaction coupled' => str_contains($exitService, 'Authorization audit could not be recorded.')
        && str_contains($exitService, 'Exit authorization revoke failed:'),
    'exit search requires create permission' => preg_match('/search_students.*?if \(!\$canCreate\)/s', $exitController) === 1,
    'exit history is privacy-safe for revoke-only operators' => str_contains($exitController, '$canReadRegister = $canView || $canRevoke;')
        && str_contains($exitController, '$exitTotal, $canView)')
        && str_contains($exitService, "unset(\$row['reason'], \$row['notes'], \$row['revocation_reason'])"),
    'exit create hides raw database errors' => str_contains($exitService, 'Exit authorization create failed:')
        && !str_contains($exitService, "'message' => \$e->getMessage()"),
    'exit duplicate detection is serialized by student row lock' => str_contains($exitService, '$this->findActiveStudent($studentId, true)')
        && str_contains($exitService, "'Exit authorization already exists.'"),
];

$failed = array_keys(array_filter($checks, static fn(bool $passed): bool => !$passed));
if ($failed) {
    fwrite(STDERR, "FAIL: " . implode('; ', $failed) . PHP_EOL);
    exit(1);
}

echo 'Attendance permission boundaries: PASS' . PHP_EOL;
