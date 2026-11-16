<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin($_SERVER['REQUEST_URI'] ?? null);
require_once __DIR__ . '/../includes/StudentService.php';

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
$studentService = new StudentService($conn, $institutionId, $sessionId,
    new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi'));
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$studentId = (int)($_POST['student_id'] ?? $_GET['student_id'] ?? 0);
$roll = mb_substr(trim((string)($_GET['roll'] ?? '')), 0, 60);
$query = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$notice = $_SESSION['fee_structure_notice'] ?? null;
unset($_SESSION['fee_structure_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManage) {
        http_response_code(403);
        exit('Access denied: Student Fee Structure - Manage Packages permission is required.');
    }
    if (!hash_equals((string)$_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Invalid security token.');
    }
    $result = $studentService->changeStudentFeePackage($studentId, (string)($_POST['action'] ?? ''),
        (int)($_POST['plan_id'] ?? 0), (int)($_POST['assignment_id'] ?? 0),
        (string)($_POST['billing_mode'] ?? 'annual'), (int)($_POST['installment_count'] ?? 0),
        (string)($_POST['first_due_date'] ?? ''), (string)($_POST['reason'] ?? ''),
        (string)($_SESSION['email'] ?? ''), (string)($_POST['expected_assignment_ids'] ?? ''));
    $_SESSION['fee_structure_notice'] = [($result['status'] ?? '') === 'success' ? 'success' : 'danger',
        (string)($result['message'] ?? 'Unable to update fee structure.')];
    header('Location: ' . getAppBaseUrl() . 'student-fee-structure?student_id=' . $studentId, true, 303);
    exit;
}

$candidates = $studentService->listStudentsForFeeStructure($query);
$account = ($studentId > 0 || $roll !== '')
    ? $studentService->getStudentFeeStructureData($studentId, $roll)
    : null;
require __DIR__ . '/views/fees/student_fee_structure_view.php';
