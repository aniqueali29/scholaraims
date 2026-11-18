<?php
/**
 * ScholarAIMS - Student Credentials & Security Policy Settings Controller
 * Orchestrator Controller & AJAX Gateway
 */

ob_start();

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/security_headers.php');
include(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../includes/url_helpers.php');

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['success' => false, 'message' => 'Session expired. Please log in again.']);

require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/StudentCredentialService.php');
require_once(__DIR__ . '/../includes/AuditEventService.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$user_role = $_SESSION['role'] ?? '';
$admin_email = $_SESSION['email'] ?? 'system@scholaraims';

// Permission check (dedicated sensitive permission).
$can_manage = checkPermission('student_credentials');

if (!$can_manage) {
    if ($isAjax) {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Access Denied: Insufficient permissions for Student Credentials.']);
        exit;
    }
    http_response_code(403);
    die("Access Denied: Insufficient permissions.");
}

if (($_GET['action'] ?? '') !== 'print_slips') {
    enforceCleanAppRoute('student_credential_settings.php');
}

$credService = new StudentCredentialService($conn, $institution_id);

// Handle Actions
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Preview Pattern (Live Sandbox)
    if ($action === 'preview_pattern') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        $res = $credService->previewPattern($_POST);
        echo json_encode($res);
        exit;
    }

    // CSRF verification for mutating operations
    if (in_array($action, ['save_settings', 'single_reset', 'batch_reset', 'batch_init', 'batch_chunk', 'batch_finalize', 'mark_slip_status', 'copy_id_card_status'], true)) {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Invalid or expired security token. Please refresh the page.']);
            exit;
        }
    }

    if ($action === 'slip_roster') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'students' => $credService->getSlipRoster($_POST)]);
        exit;
    }
    if ($action === 'mark_slip_status') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode($credService->markSlipStatus((array)($_POST['student_ids'] ?? []), (string)($_POST['slip_status'] ?? ''), $admin_email));
        exit;
    }
    if ($action === 'copy_id_card_status') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode($credService->copyIdCardStatus($_POST, $admin_email, !empty($_POST['preview'])));
        exit;
    }

    // 2. Save Policy Settings
    if ($action === 'save_settings') {
        $res = $credService->saveSettings($_POST, $admin_email);
        if ($isAjax) {
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/json');
            echo json_encode($res);
            exit;
        }
        $_SESSION['toast_message'] = $res['message'];
        $_SESSION['toast_type'] = $res['status'] === 'success' ? 'success' : 'danger';
        header("Location: " . getCleanModuleRoute('student_credential_settings.php'));
        exit;
    }

    // 3. Single Student Password Reset
    if ($action === 'single_reset') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        $sid = intval($_POST['student_id'] ?? 0);
        $custom = trim((string)($_POST['custom_password'] ?? ''));
        $usePattern = !empty($_POST['use_pattern']);
        $res = $credService->resetStudentPassword($sid, $custom, $usePattern, $admin_email);

        if (($res['status'] ?? '') === 'success') {
            if (!isset($_SESSION['sc_recent_resets']) || !is_array($_SESSION['sc_recent_resets'])) {
                $_SESSION['sc_recent_resets'] = [];
            }
            $_SESSION['sc_recent_resets'][$sid] = [
                'password'   => $res['password'] ?? '',
                'username'   => $res['username'] ?? '',
                'timestamp'  => time(),
                'is_custom'  => !empty($custom)
            ];
            $res['print_url'] = getAppBaseUrl() . 'print-credential-slips?student_id=' . $sid;
        }

        echo json_encode($res);
        exit;
    }

    // 4.1 Live Matched Cohort Count & Uninitialized Breakdown (Pre-reset AJAX)
    if ($action === 'count_batch') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        $counts = $credService->getBatchStudentCount($_POST);
        echo json_encode([
            'status'        => 'success',
            'total'         => $counts['total'],
            'uninitialized' => $counts['uninitialized'],
            'initialized'   => $counts['initialized'],
        ]);
        exit;
    }

    // 4.2 Chunked Batch Reset: Init Phase
    if ($action === 'batch_init') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');

        $overridePass = trim((string)($_POST['override_password'] ?? ''));
        if (!empty($overridePass)) {
            $settings = $credService->getSettings();
            $minLen = (int)($settings['min_password_length'] ?? 6);
            if (mb_strlen($overridePass) < $minLen) {
                echo json_encode([
                    'status'  => 'error',
                    'message' => "Override password must be at least {$minLen} characters."
                ]);
                exit;
            }
        }

        $ids = $credService->getBatchStudentIds($_POST);
        if (empty($ids)) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'No matching student records found for the selected filters.'
            ]);
            exit;
        }

        $maxBatchLimit = 2500;
        if (count($ids) > $maxBatchLimit) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Selected cohort (' . count($ids) . ' students) exceeds the maximum batch limit of ' . number_format($maxBatchLimit) . '. Please filter by class or section to process in smaller groups.'
            ]);
            exit;
        }

        $jobId = 'job_' . bin2hex(random_bytes(12));
        if (!isset($_SESSION['sc_batch_jobs']) || !is_array($_SESSION['sc_batch_jobs'])) {
            $_SESSION['sc_batch_jobs'] = [];
        }

        // Prune expired jobs (> 30 mins)
        $now = time();
        foreach ($_SESSION['sc_batch_jobs'] as $jid => $jdata) {
            if (($now - (int)($jdata['created_at'] ?? 0)) > 1800) {
                unset($_SESSION['sc_batch_jobs'][$jid]);
            }
        }

        // Limit stored active jobs
        if (count($_SESSION['sc_batch_jobs']) > 10) {
            $_SESSION['sc_batch_jobs'] = array_slice($_SESSION['sc_batch_jobs'], -5, null, true);
        }

        $_SESSION['sc_batch_jobs'][$jobId] = [
            'total'             => count($ids),
            'override_password' => $overridePass,
            'allowed_ids'       => array_fill_keys($ids, true),
            'processed_ids'     => [],
            'slips'             => [],
            'created_at'        => time(),
        ];

        echo json_encode([
            'status'      => 'success',
            'job_id'      => $jobId,
            'total'       => count($ids),
            'student_ids' => $ids,
            'chunk_size'  => 20
        ]);
        exit;
    }

    // 4.3 Chunked Batch Reset: Chunk Processing Phase
    if ($action === 'batch_chunk') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');

        $jobId = trim((string)($_POST['job_id'] ?? ''));
        if (empty($jobId) || empty($_SESSION['sc_batch_jobs'][$jobId])) {
            echo json_encode(['status' => 'error', 'message' => 'Batch job session expired or invalid. Please retry.']);
            exit;
        }

        $job = &$_SESSION['sc_batch_jobs'][$jobId];

        // Enforce 30-minute job expiration
        if ((time() - (int)($job['created_at'] ?? 0)) > 1800) {
            unset($_SESSION['sc_batch_jobs'][$jobId]);
            echo json_encode(['status' => 'error', 'message' => 'Batch job session has expired. Please retry.']);
            exit;
        }

        $rawIds = $_POST['chunk_ids'] ?? [];
        if (!is_array($rawIds)) {
            $rawIds = array_filter(explode(',', (string)$rawIds));
        }
        $chunkIds = array_filter(array_map('intval', $rawIds), fn($id) => $id > 0);

        if (empty($chunkIds)) {
            echo json_encode(['status' => 'error', 'message' => 'No student IDs provided for this chunk.']);
            exit;
        }

        $maxChunkSize = 50;
        if (count($chunkIds) > $maxChunkSize) {
            echo json_encode(['status' => 'error', 'message' => "Chunk size exceeds server maximum limit of {$maxChunkSize} records."]);
            exit;
        }

        // Validate chunk IDs strictly against server-side allowed cohort
        $validChunkIds = [];
        foreach ($chunkIds as $cid) {
            if (!isset($job['allowed_ids'][$cid])) {
                echo json_encode(['status' => 'error', 'message' => 'Unauthorized or invalid student ID in chunk.']);
                exit;
            }
            if (!isset($job['processed_ids'][$cid])) {
                $validChunkIds[] = $cid;
            }
        }

        if (empty($validChunkIds)) {
            echo json_encode(['status' => 'error', 'message' => 'No pending student IDs in this chunk.']);
            exit;
        }

        $overridePass = $job['override_password'] ?? null;

        $chunkFilters = [
            'selected_ids'   => $validChunkIds,
            'status'         => 'all',
            'skip_audit_log' => true
        ];

        $chunkRes = $credService->batchResetCredentials($chunkFilters, $overridePass, $admin_email);
        if (($chunkRes['status'] ?? '') !== 'success') {
            echo json_encode(['status' => 'error', 'message' => $chunkRes['message'] ?? 'Chunk processing failed.']);
            exit;
        }

        // Mark as processed only after database transaction succeeds
        foreach ($validChunkIds as $cid) {
            $job['processed_ids'][$cid] = true;
        }

        // Accumulate slips
        if (!empty($chunkRes['slips']) && is_array($chunkRes['slips'])) {
            foreach ($chunkRes['slips'] as $sl) {
                $job['slips'][] = $sl;
            }
        }

        echo json_encode([
            'status'          => 'success',
            'processed_count' => count($validChunkIds),
            'total_processed' => count($job['processed_ids']),
            'total'           => (int)($job['total'] ?? 0),
        ]);
        exit;
    }

    // 4.4 Chunked Batch Reset: Finalize Phase
    if ($action === 'batch_finalize') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');

        $jobId = trim((string)($_POST['job_id'] ?? ''));
        if (empty($jobId) || empty($_SESSION['sc_batch_jobs'][$jobId])) {
            echo json_encode(['status' => 'error', 'message' => 'Batch job session expired or invalid.']);
            exit;
        }

        // Enforce 30-minute job expiration
        if ((time() - (int)($_SESSION['sc_batch_jobs'][$jobId]['created_at'] ?? 0)) > 1800) {
            unset($_SESSION['sc_batch_jobs'][$jobId]);
            echo json_encode(['status' => 'error', 'message' => 'Batch job session has expired. Please retry.']);
            exit;
        }

        $job = $_SESSION['sc_batch_jobs'][$jobId];
        $processedCount = count($job['processed_ids'] ?? []);
        $totalRequired = (int)($job['total'] ?? 0);
        $slips = $job['slips'] ?? [];
        $slipCount = count($slips);

        if ($totalRequired <= 0 || $processedCount < $totalRequired || $slipCount < $totalRequired) {
            echo json_encode([
                'status'  => 'error',
                'message' => "Cannot finalize batch: {$processedCount} students processed and {$slipCount} slips generated out of {$totalRequired} required."
            ]);
            exit;
        }

        unset($_SESSION['sc_batch_jobs'][$jobId]); // Clean up job container

        $totalCount = count($slips);

        // Audit Log for the completed batch
        $settings = $credService->getSettings();
        logAdminAction(
            $conn,
            $institution_id,
            $admin_email,
            "STUDENT_BATCH_CREDENTIAL_RESET",
            "Batch reset credentials for " . $totalCount . " students using pattern: " . ($settings['password_pattern'] ?? 'pattern')
        );

        // Generate Print Batch Key
        $batchKey = bin2hex(random_bytes(16));
        if (!isset($_SESSION['sc_recent_resets']) || !is_array($_SESSION['sc_recent_resets'])) {
            $_SESSION['sc_recent_resets'] = [];
        }

        $recentCount = 0;
        foreach ($slips as $sl) {
            if (!empty($sl['id'])) {
                $_SESSION['sc_recent_resets'][(int)$sl['id']] = [
                    'password'  => $sl['password'] ?? '',
                    'username'  => $sl['username'] ?? '',
                    'timestamp' => time()
                ];
                if (++$recentCount >= 50) break;
            }
        }

        $_SESSION['sc_print_batch'] = [
            'key'       => $batchKey,
            'slips'     => $slips,
            'timestamp' => time()
        ];

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        echo json_encode([
            'status'    => 'success',
            'message'   => 'Successfully reset credentials for ' . $totalCount . ' students.',
            'count'     => $totalCount,
            'print_key' => $batchKey,
            'print_url' => getAppBaseUrl() . 'print-credential-slips?batch=' . $batchKey,
        ]);
        exit;
    }

    // 4.5 Monolithic Direct Batch Reset (Backwards-compatibility & direct tests)
    if ($action === 'batch_reset') {
        $overridePass = trim((string)($_POST['override_password'] ?? ''));
        $res = $credService->batchResetCredentials($_POST, $overridePass, $admin_email);

        if (($res['status'] ?? '') === 'success') {
            if (!isset($_SESSION['sc_recent_resets']) || !is_array($_SESSION['sc_recent_resets'])) {
                $_SESSION['sc_recent_resets'] = [];
            }
            $batchKey = bin2hex(random_bytes(16));
            $slips = $res['slips'] ?? [];
            $recentCount = 0;
            foreach ($slips as $sl) {
                if (!empty($sl['id'])) {
                    $_SESSION['sc_recent_resets'][(int)$sl['id']] = [
                        'password'  => $sl['password'] ?? '',
                        'username'  => $sl['username'] ?? '',
                        'timestamp' => time()
                    ];
                    if (++$recentCount >= 50) break;
                }
            }
            $_SESSION['sc_print_batch'] = [
                'key'       => $batchKey,
                'slips'     => $slips,
                'timestamp' => time()
            ];
            $res['print_key'] = $batchKey;
            $res['print_url'] = getAppBaseUrl() . 'print-credential-slips?batch=' . $batchKey;
        }

        if (!empty($_POST['download_csv']) && ($res['status'] ?? '') === 'success' && !empty($res['csv'])) {
            $exportCount = (int)($res['count'] ?? count($res['slips'] ?? []));
            $auditService = new AuditEventService($conn);
            $auditService->record([
                'institution_id' => $institution_id,
                'actor_user_id' => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
                'actor_email' => $admin_email,
                'action_code' => 'STUDENT_CREDENTIALS_EXPORTED',
                'module' => 'students',
                'target_type' => 'students',
                'target_id' => (string)$exportCount,
                'outcome' => 'success',
                'severity' => 'warning',
                'retention_class' => 'critical',
                'summary' => "Exported student credentials CSV for {$exportCount} students",
                'metadata' => [
                    'count' => $exportCount,
                ],
            ]);
            while (ob_get_level()) ob_end_clean();
            $filename = 'Student_Credentials_' . date('Y-m-d_His') . '.csv';
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            echo "\xEF\xBB\xBF"; // UTF-8 BOM
            echo $res['csv'];
            exit;
        }

        // Lightweight JSON payload: do not transfer entire redundant CSV string over JSON
        if (isset($res['csv'])) {
            unset($res['csv']);
        }

        // Release session lock early so subsequent AJAX lookups don't wait
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode($res);
        exit;
    }

    // 5. Search Students (AJAX)
    if ($action === 'search_students') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        $q = trim((string)($_POST['query'] ?? ''));
        $list = $credService->searchStudentCredentials($q, 30);
        echo json_encode(['status' => 'success', 'data' => $list]);
        exit;
    }
}

// GET Handling: Print Slips View (STRICTLY READ-ONLY - NO PASSWORD MUTATIONS)
if (($_GET['action'] ?? '') === 'print_slips') {
    $singleId = intval($_GET['student_id'] ?? 0);
    $batchKey = trim((string)($_GET['batch'] ?? ''));
    $slips = [];
    $settings = $credService->getSettings();
    $now = time();

    // 1. Check Session Print Batch (From recent POST batch reset with exact generated passwords)
    $batchExpired = false;
    if (!empty($batchKey)) {
        if (!empty($_SESSION['sc_print_batch']) && is_array($_SESSION['sc_print_batch'])
            && hash_equals((string)($_SESSION['sc_print_batch']['key'] ?? ''), $batchKey)
            && ($now - (int)($_SESSION['sc_print_batch']['timestamp'] ?? 0)) < 1800
        ) {
            $slips = $_SESSION['sc_print_batch']['slips'] ?? [];
        } else {
            $batchExpired = true;
        }
    }

    // 2. Single Student Slip
    if (empty($slips) && $singleId > 0 && empty($batchKey)) {
        $row = $credService->getStudentSlipData($singleId);
        if ($row) {
            $displayPassword = '';
            // Check recent session reset first (exact password just generated)
            $recentPassword = null;
            if (isset($_SESSION['sc_recent_resets'][$singleId]) && ($now - (int)($_SESSION['sc_recent_resets'][$singleId]['timestamp'] ?? 0)) < 1800) {
                $recentPassword = (string)$_SESSION['sc_recent_resets'][$singleId]['password'];
            }
            $displayPassword = $credService->resolvePrintablePassword($row, $settings, $recentPassword);

            $slips[] = [
                'id'               => $row['id'],
                'name'             => $row['name'],
                'roll_no'          => $row['roll_no'],
                'class_name'       => $row['class_name'],
                'section'          => $row['section'],
                'username'         => $row['username'],
                'password'         => $displayPassword,
                'institution_name' => $row['institution_name'] ?? ($institution['institution_name'] ?? ($institution['name'] ?? 'ScholarAIMS Academy')),
                'force_change'     => (int)($row['force_password_change'] ?? $settings['force_password_change']),
            ];
        }
    }

    // 3. Filter-based Read-Only Batch Slips (Without mutating any student passwords)
    if (empty($slips) && empty($singleId) && empty($batchKey)) {
        if (isset($_GET['selected_ids']) && (!is_array($_GET['selected_ids']) || !$_GET['selected_ids'] || count($_GET['selected_ids']) > 500
            || array_filter($_GET['selected_ids'], fn($id) => !is_scalar($id) || !ctype_digit((string)$id) || (int)$id <= 0))) {
            http_response_code(400);
            exit('Select no more than 500 students.');
        }
        $filterRows = $credService->getFilterSlipData($_GET, 500);
        foreach ($filterRows as $row) {
            $sid = (int)$row['id'];
            $displayPassword = '';
            $recentPassword = null;
            if (isset($_SESSION['sc_recent_resets'][$sid]) && ($now - (int)($_SESSION['sc_recent_resets'][$sid]['timestamp'] ?? 0)) < 1800) {
                $recentPassword = (string)$_SESSION['sc_recent_resets'][$sid]['password'];
            }
            $displayPassword = $credService->resolvePrintablePassword($row, $settings, $recentPassword);

            $slips[] = [
                'id'               => $row['id'],
                'name'             => $row['name'],
                'roll_no'          => $row['roll_no'],
                'class_name'       => $row['class_name'],
                'section'          => $row['section'],
                'username'         => $row['username'],
                'password'         => $displayPassword,
                'institution_name' => $row['institution_name'] ?? ($institution['institution_name'] ?? ($institution['name'] ?? 'ScholarAIMS Academy')),
                'force_change'     => (int)($row['force_password_change'] ?? $settings['force_password_change']),
            ];
        }
    }

    require_once(__DIR__ . '/views/settings/student_credentials/print_slips.php');
    if (ob_get_level() > 0) {
        ob_end_flush();
    }
    exit;
}

// Prepare Data for Presentation Layout
$settings = $credService->getSettings();

// Load filter dropdown options (sessions, technologies, classes, sections)
$dropdownOptions = $credService->getFilterDropdownOptions();
$sessions = $dropdownOptions['sessions'];
$technologies = $dropdownOptions['technologies'];
$classList = $dropdownOptions['classList'];
$sectionList = $dropdownOptions['sectionList'];

// Initial student roster (Search-only tab: initialized to empty array to avoid unneeded startup DB query)
$initialStudents = [];

// Sample preview data
$previewData = $credService->previewPattern($settings);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/settings/student_credentials_layout.php');
