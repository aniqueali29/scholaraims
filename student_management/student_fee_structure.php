<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin($_SERVER['REQUEST_URI'] ?? null);
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/FeeExemptionService.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['ajax'])
    && str_contains(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/student_management/')) {
    $query = $_GET;
    unset($query['ajax']);
    header('Location: ' . getAppBaseUrl() . 'student-fee-structure' . ($query ? '?' . http_build_query($query) : ''), true, 302);
    exit;
}

if (!checkPermission('student_fee_structure_view')) {
    http_response_code(403);
    exit('Access denied: Student Fee Structure - View permission is required.');
}
$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$sessionId = (int)($institution['active_session_id'] ?? 0);
$canManage = checkPermission('student_fee_structure_manage');
$canRequestConcession = checkPermission('student_fee_concession_request');
$canUsePaidCorrection = checkPermission('paid_concession_correct') && checkPermission('admission_lifecycle') && checkPermission('fee_invoices');
$studentService = new StudentService($conn, $institutionId, $sessionId,
    new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi'));
$concessionService = new FeeExemptionService($conn, $institutionId, $sessionId);
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$studentId = (int)($_POST['student_id'] ?? $_GET['student_id'] ?? 0);
$roll = mb_substr(trim((string)($_GET['roll'] ?? '')), 0, 60);
$query = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$notice = $_SESSION['fee_structure_notice'] ?? null;
unset($_SESSION['fee_structure_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (in_array($action, ['request_concession', 'request_lump_sum_10', 'amend_concession', 'remove_settled_concession', 'cancel_concession_request'], true) ? !$canRequestConcession : !$canManage) {
        http_response_code(403);
        exit('Access denied: the required fee structure permission is missing.');
    }
    if (!hash_equals((string)$_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Invalid security token.');
    }
    if ($action === 'cancel_concession_request') {
        $result = $concessionService->cancelPendingRequest((int)($_POST['request_id'] ?? 0), $studentId,
            $sessionId, (int)($_SESSION['user_id'] ?? 0), (string)($_SESSION['email'] ?? ''),
            (string)($_POST['reason'] ?? ''));
    } elseif (in_array($action, ['request_concession', 'request_lump_sum_10', 'amend_concession', 'remove_settled_concession'], true)) {
        $studentAccount = $studentService->getStudentFeeStructureData($studentId);
        $admissionId = ($studentAccount['status'] ?? '') === 'success'
            ? (int)($studentAccount['editor']['context']['admission_id'] ?? 0) : 0;
        $result = $admissionId > 0
            ? $concessionService->request($studentId, $admissionId, $sessionId,
                (string)($_POST['concession_type'] ?? ''), (string)($_POST['reason'] ?? ''),
                (string)($_POST['external_reference'] ?? ''), (int)($_SESSION['user_id'] ?? 0),
                (string)($_SESSION['email'] ?? ''), true, [(int)($_POST['approver_user_id'] ?? 0)],
                (string)($_POST['fee_scope'] ?? 'tuition'),
                $action === 'amend_concession' ? 'future_amendment'
                    : ($action === 'remove_settled_concession' ? 'settled_reversal'
                        : ($action === 'request_lump_sum_10' ? 'paid_lump_sum_10' : 'standard')))
            : ['status' => 'error', 'message' => 'Student admission was not found in the active session.'];
    } else {
        $result = $studentService->changeStudentFeePackage($studentId, $action,
            (int)($_POST['plan_id'] ?? 0), (int)($_POST['assignment_id'] ?? 0),
            (string)($_POST['billing_mode'] ?? 'annual'), (int)($_POST['installment_count'] ?? 0),
            (string)($_POST['first_due_date'] ?? ''), (string)($_POST['reason'] ?? ''),
            (string)($_SESSION['email'] ?? ''), (string)($_POST['expected_assignment_ids'] ?? ''));
    }
    $_SESSION['fee_structure_notice'] = [($result['status'] ?? '') === 'success' ? 'success' : 'danger',
        (string)($result['message'] ?? 'Unable to update fee structure.')];
    header('Location: ' . getAppBaseUrl() . 'student-fee-structure?student_id=' . $studentId, true, 303);
    exit;
}

$candidates = $studentService->listStudentsForFeeStructure($query);
$account = ($studentId > 0 || $roll !== '')
    ? $studentService->getStudentFeeStructureData($studentId, $roll)
    : null;
$concessionOverview = ($account['status'] ?? '') === 'success'
    ? $concessionService->getStudentConcessionOverview((int)$account['student']['id'],
        (int)$account['editor']['context']['admission_id'], $sessionId) : [];
$concessionPreview = null;
$previewType = (string)($_GET['preview_type'] ?? '');
$previewScope = (string)($_GET['preview_scope'] ?? 'tuition');
if ($canRequestConcession && $concessionOverview && $previewType !== '') {
    $concessionPreview = $concessionService->previewStandardConcession(
        (int)$account['student']['id'], (int)$account['editor']['context']['admission_id'],
        $sessionId, $previewType, $previewScope);
}
$amendType = (string)($_GET['amend_type'] ?? '');
$concessionAmendment = $canRequestConcession && $concessionOverview
    && (($concessionOverview['current_type'] ?? 'None') !== 'None' || !empty($concessionOverview['has_approved']))
    ? $concessionService->previewFutureAmendment((int)$account['student']['id'],
        (int)$account['editor']['context']['admission_id'], $sessionId,
        $amendType !== '' ? $amendType : (($concessionOverview['current_type'] ?? 'None') === 'None' ? 'Half' : 'None')) : null;
$settledRemoval = $canRequestConcession && $concessionOverview && ($concessionOverview['current_type'] ?? 'None') !== 'None'
    ? $concessionService->previewSettledRemoval((int)$account['student']['id'],
        (int)$account['editor']['context']['admission_id'], $sessionId) : null;
$paidLumpSum10 = $canRequestConcession && $concessionOverview
    && ($concessionOverview['current_type'] ?? 'None') === 'None' && empty($concessionOverview['has_pending'])
    ? $concessionService->previewPaidLumpSum10((int)$account['student']['id'],
        (int)$account['editor']['context']['admission_id'], $sessionId) : null;
$concessionApprovers = $canRequestConcession && $concessionOverview
    ? $concessionService->getEligibleApprovers((int)($_SESSION['user_id'] ?? 0)) : [];
require __DIR__ . '/views/fees/student_fee_structure_view.php';
