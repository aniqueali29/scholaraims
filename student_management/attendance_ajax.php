<?php
/**
 * ScholarAIMS - Attendance AJAX Dispatcher
 * Thin controller managing authentication, rate limiting, and domain delegation.
 */

ob_start();
header('Content-Type: application/json');

register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== NULL && $error['type'] === E_ERROR) {
        error_log("FATAL ERROR: " . print_r($error, true));
    }
});

try {
    require_once('../includes/session_config.php');
    if (!file_exists('../connection/db_config.php')) throw new Exception('Database configuration not found.');
    include('../connection/db_config.php');
    if (!file_exists('../includes/app_context.php')) throw new Exception('Institution check file not found.');
    require_once('../includes/app_context.php');
    require_once('../includes/security.php');

    requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Unauthorized']);
    
    // CSRF check
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
        error_log("ATT_DEBUG: CSRF Check FAILED. Sent: " . ($_POST['csrf_token'] ?? 'none') . " | Sess: " . ($_SESSION['csrf_token'] ?? 'none'));
        ob_clean(); echo json_encode(['success' => false, 'message' => 'Invalid or missing CSRF token. Please refresh the page.']); exit;
    }

    $check = checkInstitutionApproval($conn);
    if (!$check['approved']) {
        ob_clean(); echo json_encode(['success' => false, 'message' => $check['message']]); exit;
    }
    
    $GLOBALS['institution'] = $check['institution'];
    if (!checkPermission('attendance_records') && !checkPermission('attendance')) {
        ob_clean(); echo json_encode(['success' => false, 'message' => 'Forbidden: Insufficient privileges']); exit;
    }

    require_once('../includes/student_security_helpers.php');
    require_once('../includes/AttendanceService.php');

    $institution = $check['institution'];
    $institution_id = (int)$institution['id'];
    $active_session_id = (int)$institution['active_session_id'];
    $user_id = (int)$_SESSION['user_id'];
    $attendanceService = new AttendanceService($conn, $institution_id, $active_session_id, $user_id, (string)($_SESSION['role'] ?? ''));
    $action = $_POST['action'] ?? '';

    $lecture = AttendanceService::lectureTime($_POST['lecture_start'] ?? '');
    $shift = trim($_POST['schedule_shift'] ?? '');
    $requested = ['new_only' => true, 'lecture_start' => $lecture, 'class_name' => trim($_POST['class_name'] ?? ''), 'section' => trim($_POST['section'] ?? ''),
        'technology_id' => (int)($_POST['technology_id'] ?? 0), 'schedule_shift' => $shift];
    $writeActions = ['create_session', 'stop_qr_session', 'mark_individual', 'mark_remaining_absent', 'mark_multi_roll'];
    if (in_array($action, $writeActions, true) && !checkPermission('attendance')) {
        http_response_code(403);
        ob_clean(); echo json_encode(['success' => false, 'message' => 'Forbidden: Attendance write permission required']); exit;
    }

    $attendanceService->syncTimezone($institution['timezone'] ?? null);

    $validateDate = function($date) {
        if (empty($date)) return date('Y-m-d');
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) throw new Exception('Invalid date format.');
        if ($d > new DateTime('today')) throw new Exception('Cannot process future dates.');
        return $date;
    };

    if (in_array($action, ['mark_remaining_absent', 'get_unmarked_count'], true) && isset($_POST['qr_token'])) {
        $qrScope = $attendanceService->activeQrRoster((string)$_POST['qr_token']);
        $lecture = $qrScope['lecture_start'];
        $shift = $qrScope['schedule_shift'];
        $_POST = $qrScope + ['date' => date('Y-m-d')] + $_POST;
    }

    if ($lecture === '' && (in_array($action, ['mark_individual','mark_multi_roll','mark_remaining_absent'], true)
        || ($action === 'create_session' && !empty($_POST['timetable_override'])))) {
        throw new DomainException('Select a lecture start time.');
    }

    $host = $_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'];
    $phpSelfDir = dirname($_SERVER['PHP_SELF']);

    switch ($action) {
        case 'create_session':
            $rateCheck = checkRateLimit('attendance_qr_create', 10, 300);
            if (!$rateCheck['allowed']) {
                ob_clean(); echo json_encode(['success' => false, 'message' => 'Too many session creations. Please wait ' . $rateCheck['retry_after'] . 's.']); exit;
            }
            $overrideRequested = !empty($_POST['timetable_override']);
            if ($overrideRequested && !checkPermission('attendance_qr_override')) {
                http_response_code(403);
                ob_clean(); echo json_encode(['success' => false, 'message' => 'You do not have permission to override the timetable.']); exit;
            }
            try {
                $res = $attendanceService->createQrSession(
                    $_POST['class_name'] ?? '',
                    $_POST['section'] ?? '',
                    intval($_POST['subject_id'] ?? 0),
                    intval($_POST['technology_id'] ?? 0),
                    $host,
                    $phpSelfDir,
                    $overrideRequested,
                    trim($_POST['override_reason'] ?? ''),
                    $shift, $lecture
                );
            } catch (DomainException $e) {
                $res = ['success' => false, 'message' => $e->getMessage()];
            }
            ob_clean(); echo json_encode($res);
            break;

        case 'get_active_qr_session':
            $res = $attendanceService->getActiveQrSession($host, $phpSelfDir);
            ob_clean(); echo json_encode($res ?: ['success' => false, 'message' => 'No active session found']);
            break;

        case 'stop_qr_session':
            $attendanceService->stopQrSession();
            ob_clean(); echo json_encode(['success' => true, 'message' => 'Sessions stopped.']);
            break;

        case 'search_student':
            $res = $attendanceService->searchStudents(trim($_POST['query'] ?? ''), $_POST['class_name'] ?? $_POST['class'] ?? '', trim($_POST['section'] ?? ''), intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0), $validateDate($_POST['date'] ?? date('Y-m-d')), intval($_POST['subject_id'] ?? 0), $shift, $lecture);
            ob_clean(); echo json_encode($res);
            break;

        case 'mark_individual':
            $rateCheck = checkRateLimit('attendance_mark_ind', 100, 60);
            if (!$rateCheck['allowed']) {
                ob_clean(); echo json_encode(['success' => false, 'message' => 'Action blocked: Too many requests.']); exit;
            }
            $res = $attendanceService->markIndividual(intval($_POST['student_id'] ?? 0), $_POST['status'] ?? 'present', $_POST['remarks'] ?? '', $validateDate($_POST['date'] ?? date('Y-m-d')), intval($_POST['subject_id'] ?? 0), $requested);
            ob_clean(); echo json_encode($res);
            break;

        case 'get_daily_stats':
            $stats = $attendanceService->getAttendanceStats($_POST['date'] ?? date('Y-m-d'), intval($_POST['subject_id'] ?? 0), $_POST['class_name'] ?? $_POST['class'] ?? '', $_POST['section'] ?? '', intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0), $shift, $lecture);
            ob_clean(); echo json_encode(['success' => true, 'stats' => $stats]);
            break;

        case 'get_subjects':
            $subjects = $attendanceService->getSubjectsForClass($_POST['class_name'] ?? '', trim($_POST['section'] ?? ''), intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0));
            ob_clean(); echo json_encode(['success' => true, 'subjects' => $subjects]);
            break;

        case 'get_session_stats':
            $res = $attendanceService->getQrSessionStats($_POST['token'] ?? '');
            ob_clean(); echo json_encode($res);
            break;

        case 'get_attendance_history':
            $historyData = $attendanceService->getAttendanceHistory([
            'search' => trim($_POST['search'] ?? ''),
            'sort' => $_POST['sort'] ?? 'date',
            'direction' => $_POST['direction'] ?? 'desc',
                'start_date'    => $_POST['start_date'] ?? '',
                'end_date'      => $_POST['end_date'] ?? '',
                'subject_id'    => intval($_POST['subject_id'] ?? 0),
                'class_name'    => $_POST['class_name'] ?? '',
                'section'       => $_POST['section'] ?? '',
                'technology_id' => intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0),
                'student_id'    => intval($_POST['student_id'] ?? 0),
                'page'          => intval($_POST['page'] ?? 1),
                'limit'         => intval($_POST['limit'] ?? 50)
            ]);
            ob_clean(); echo json_encode(['success' => true, 'history' => $historyData['history'], 'stats' => $historyData['stats'], 'pagination' => $historyData['pagination']]);
            break;

        case 'get_attendance_details':
        case 'get_session_details':
            $date = $validateDate($_POST['date'] ?? '');
            $className = $_POST['class_name'] ?? $_POST['class'] ?? '';
            $section = $_POST['section'] ?? '';
            $subjectId = intval($_POST['subject_id'] ?? 0);
            $res = $attendanceService->getAttendanceSessionDetails($date, $className, $section, $subjectId, $lecture, (int)($_POST['technology_id'] ?? 0), (int)($_POST['student_id'] ?? 0));
            ob_clean(); echo json_encode([
                'success'  => true,
                'students' => $res['students'] ?? $res,
                'summary'  => $res['summary'] ?? []
            ]);
            break;

        case 'mark_remaining_absent':
            $rateCheck = checkRateLimit('attendance_bulk_absent', 5, 300);
            if (!$rateCheck['allowed']) {
                ob_clean(); echo json_encode(['success' => false, 'message' => 'Too many bulk actions. Please wait ' . $rateCheck['retry_after'] . 's.']); exit;
            }
            $affected = $attendanceService->markRemainingAbsent($_POST['date'] ?? date('Y-m-d'), intval($_POST['subject_id'] ?? 0), $_POST['class_name'] ?? '', $_POST['section'] ?? '', intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0), $_POST['mode'] ?? 'Manual Mode', $shift, $lecture);
            ob_clean(); echo json_encode(['success' => true, 'message' => "Marked $affected remaining student(s) as absent.", 'affected' => $affected]);
            break;

        case 'get_unmarked_count':
            $className = $_POST['class_name'] ?? $_POST['class'] ?? '';
            if (empty($className)) {
                ob_clean(); echo json_encode(['success' => false, 'message' => 'Class name required']); exit;
            }
            $count = $attendanceService->getUnmarkedCount($_POST['date'] ?? date('Y-m-d'), intval($_POST['subject_id'] ?? 0), $className, $_POST['section'] ?? '', intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0), $shift, $lecture);
            ob_clean(); echo json_encode(['success' => true, 'count' => $count]);
            break;

        case 'validate_multi_rolls':
            $rateCheck = checkRateLimit('attendance_bulk_validate', 20, 60);
            if (!$rateCheck['allowed']) {
                ob_clean(); echo json_encode(['success' => false, 'message' => 'Validation speed limit reached. Wait ' . $rateCheck['retry_after'] . 's.']); exit;
            }
            $rollsStr = preg_replace('/[^a-zA-Z0-9\-\/, ]/', '', $_POST['rolls'] ?? '');
            if (empty($rollsStr)) {
                ob_clean(); echo json_encode(['success' => false, 'message' => 'No roll numbers provided.']); exit;
            }
            $rolls = array_values(array_unique(array_filter(array_map('trim', explode(',', $rollsStr)))));
            if (count($rolls) > 50) {
                ob_clean(); echo json_encode(['success' => false, 'message' => 'Maximum 50 roll numbers allowed at a time.']); exit;
            }
            $results = $attendanceService->validateMultiRolls($rolls, $_POST['class_name'] ?? $_POST['class'] ?? '', $_POST['section'] ?? $_POST['section_name'] ?? '', (int)($_POST['subject_id'] ?? 0), $requested);
            ob_clean(); echo json_encode(['success' => true, 'results' => $results]);
            break;

        case 'mark_multi_roll':
            $rateCheck = checkRateLimit('attendance_bulk_mark', 10, 300);
            if (!$rateCheck['allowed']) {
                ob_clean(); echo json_encode(['success' => false, 'message' => 'Bulk marking speed limit reached. Wait ' . $rateCheck['retry_after'] . 's.']); exit;
            }
            $rollsStr = preg_replace('/[^a-zA-Z0-9\-\/, ]/', '', $_POST['rolls'] ?? '');
            $studentIdsStr = preg_replace('/[^0-9, ]/', '', $_POST['student_ids'] ?? '');
            $date = $_POST['date'] ?? date('Y-m-d');
            if (!preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])-(0[1-9]|[1-2][0-9]|3[0-1])$/', $date)) $date = date('Y-m-d');
            $date = $validateDate($date);
            $studentIds = array_filter(explode(',', $studentIdsStr));
            $rolls = array_filter(array_map('trim', explode(',', $rollsStr)));
            if (empty($rolls) && empty($studentIds)) {
                ob_clean(); echo json_encode(['success' => false, 'message' => 'No students provided.']); exit;
            }
            $res = $attendanceService->markMultiRoll($rolls, $studentIds, $date, intval($_POST['subject_id'] ?? 0), $_POST['class_name'] ?? $_POST['class'] ?? '', $_POST['section'] ?? '', $_POST['status'] ?? 'present', $requested);
            ob_clean(); echo json_encode($res);
            break;

        case 'get_timetable_suggestion':
            $res = $attendanceService->getTimetableSuggestion(
                trim($_POST['class_name'] ?? ''),
                trim($_POST['section'] ?? ''),
                date('l'), date('H:i:s'),
                intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0), $shift
            );
            ob_clean(); echo json_encode($res);
            break;

        default:
            ob_clean(); echo json_encode(['success' => false, 'message' => 'Invalid Action']);
            break;
    }

} catch (DomainException $e) {
    ob_clean(); echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log("AJAX FATAL ERROR: " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());
    ob_clean(); echo json_encode(['success' => false, 'message' => 'System Error: An unexpected error occurred. Please contact support.']);
}
ob_end_flush();
exit;
