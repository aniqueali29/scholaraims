<?php
/**
 * ScholarAIMS - Audit Privacy & Subject Access Controller
 *
 * Implements:
 * - LOG-049: Privacy subject-access export and controlled pseudonymization endpoint
 * - LOG-052: Audited subject access export and DPA erasure workflow
 */

require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/rate_limiter.php';
require_once __DIR__ . '/../includes/AuditPrivacyService.php';

header('Content-Type: application/json; charset=utf-8');

$isAjax = true;
requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['success' => false, 'error' => 'Unauthorized']);

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institutionId = (int)$institution['id'];
$operatorUserId = (int)($_SESSION['user_id'] ?? 0);
$role = strtolower((string)($_SESSION['role'] ?? ''));

$hasPrivacyAccess = checkPermission('audit_dpa_export')
    || checkPermission('audit_privacy_export')
    || checkPermission('audit_dpa_redact')
    || checkPermission('audit_privacy_redact');

if (!$hasPrivacyAccess) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Access denied: Requires audit privacy permission.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed. POST required.']);
    exit;
}

$csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!verifyCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid or expired CSRF token.']);
    exit;
}

checkRateLimit('audit_privacy_action', 10, 60);

$action = strtolower(trim((string)($_POST['action'] ?? '')));
$subjectType = strtolower(trim((string)($_POST['subject_type'] ?? '')));
$subjectId = (int)($_POST['subject_id'] ?? 0);

if (!in_array($subjectType, ['student', 'user', 'staff'], true) || $subjectId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid subject parameters. Provide valid subject_type (student, user, staff) and subject_id.']);
    exit;
}

$privacyService = new AuditPrivacyService($conn);

switch ($action) {
    case 'preview_subject':
        if (!checkPermission('audit_dpa_export') && !checkPermission('audit_privacy_export') && !checkPermission('audit_dpa_redact') && !checkPermission('audit_privacy_redact')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access denied: Requires permission to preview DPA subject records.']);
            exit;
        }

        $revealSensitive = checkPermission('audit_sensitive') || checkPermission('audit_sensitive_data');
        $result = $privacyService->previewSubjectRedaction($institutionId, $subjectType, $subjectId, $revealSensitive);
        if (!$result['success']) {
            http_response_code(500);
            error_log('[AUDIT_PRIVACY] Preview failure: ' . ($result['error'] ?? 'Unknown'));
            echo json_encode(['success' => false, 'error' => 'An error occurred while generating subject preview.']);
            exit;
        }

        echo json_encode($result);
        exit;

    case 'export_subject':
        if (!checkPermission('audit_dpa_export') && !checkPermission('audit_privacy_export')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access denied: Requires explicit audit_dpa_export permission.']);
            exit;
        }

        if (!checkPermission('audit_export')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access denied: Requires audit_export permission.']);
            exit;
        }

        $purpose = trim((string)($_POST['purpose'] ?? ''));
        if (strlen($purpose) < 3) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'A valid purpose is required for data subject access export.']);
            exit;
        }

        $revealSensitive = checkPermission('audit_sensitive') || checkPermission('audit_sensitive_data');
        $result = StaffTransfer::run($conn, 'Privacy report', fn() => $privacyService->exportSubjectData($institutionId, $subjectType, $subjectId, $operatorUserId, $purpose, $revealSensitive), 'export');
        if (!$result['success']) {
            http_response_code(500);
            error_log('[AUDIT_PRIVACY] Export failure: ' . ($result['error'] ?? 'Unknown'));
            echo json_encode(['success' => false, 'error' => 'An error occurred while exporting subject data.']);
            exit;
        }

        echo json_encode($result);
        exit;

    case 'redact_subject':
        if (!checkPermission('audit_dpa_redact') && !checkPermission('audit_privacy_redact')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access denied: Irreversible DPA redaction requires explicit audit_dpa_redact permission.']);
            exit;
        }

        $legalBasis = trim((string)($_POST['legal_basis'] ?? ''));
        if (strlen($legalBasis) < 5) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'A valid legal basis (minimum 5 characters) is required for subject redaction.']);
            exit;
        }

        $result = $privacyService->executeSubjectRedaction($institutionId, $subjectType, $subjectId, $operatorUserId, $legalBasis);
        if (!$result['success']) {
            http_response_code(500);
            error_log('[AUDIT_PRIVACY] Redaction failure: ' . ($result['error'] ?? 'Unknown'));
            echo json_encode(['success' => false, 'error' => 'An error occurred while executing subject redaction.']);
            exit;
        }

        echo json_encode($result);
        exit;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Unsupported action. Supported actions: preview_subject, export_subject, redact_subject.']);
        exit;
}
