<?php
/**
 * ScholarAIMS - Student Admission Lifecycle Controller Endpoint (AJAX)
 * Handles state transitions: Freeze, Resume, Cancel, Reinstate, Dropout, Rejoin, Readmit, Transfers, Refunds.
 */

require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/session_config.php';
include __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/StudentAdmissionService.php';
require_once __DIR__ . '/../includes/AdmissionLifecycleService.php';
require_once __DIR__ . '/../includes/AdmissionTransferService.php';
require_once __DIR__ . '/../includes/AdmissionTransferFeeOverrideService.php';
require_once __DIR__ . '/../includes/AdmissionRefundService.php';
require_once __DIR__ . '/../includes/AdmissionCreditTransferService.php';
require_once __DIR__ . '/../includes/FeeSettingsService.php';
require_once __DIR__ . '/../includes/RollNumberService.php';

header('Content-Type: application/json; charset=utf-8');

// Require Login
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'UNAUTHENTICATED', 'message' => 'Please log in to continue.']);
    exit;
}

if ($_SESSION['role'] === 'student') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Access Denied.']);
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institutionId = (int)$institution['id'];
$activeSessionId = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$userId = (int)$_SESSION['user_id'];
$userRole = strtolower($_SESSION['role'] ?? '');
$institutionTimezone = new DateTimeZone((string)($institution['timezone'] ?? 'Asia/Karachi'));

$admService = new StudentAdmissionService($conn, $institutionId, $activeSessionId);
$lifecycleService = new AdmissionLifecycleService($conn, $institutionId, $activeSessionId, $institutionTimezone);
$transferService = new AdmissionTransferService($conn, $institutionId, $activeSessionId);
$feeOverrideService = new AdmissionTransferFeeOverrideService($conn, $institutionId);
$refundService = new AdmissionRefundService($conn, $institutionId);
$creditTransferService = new AdmissionCreditTransferService($conn, $institutionId, $institutionTimezone);
$feeSettingsService = new FeeSettingsService($conn, $institutionId);

$action = trim($_REQUEST['action'] ?? '');

// Action-aware RBAC Gating
$isSuperAdmin = ($userRole === 'super_admin');
$isAdmin = in_array($userRole, ['admin', 'super_admin'], true);
$hasLifecyclePerm = checkPermission('admission_lifecycle');
$hasViewHistory = checkPermission('view_lifecycle_history');
$hasRefundPerm = checkPermission('issue_refund') || checkPermission('finance') || ($userRole === 'accountant');

$isAuthorized = false;
if ($isSuperAdmin || $isAdmin) {
    $isAuthorized = true;
} elseif (in_array($action, ['issue_refund', 'calculate_refund_breakdown'], true)) {
    $isAuthorized = $hasRefundPerm;
} elseif (in_array($action, ['get_refund_history'], true)) {
    $isAuthorized = $hasRefundPerm || $hasViewHistory;
} elseif (in_array($action, ['get_admission_details', 'search_roll_history'], true)) {
    $isAuthorized = $hasLifecyclePerm || $hasViewHistory || $hasRefundPerm;
} else {
    // Lifecycle mutation actions (freeze, cancel, transfer, etc.)
    $isAuthorized = $hasLifecyclePerm;
}

if (!$isAuthorized) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'You do not have permission to perform this action.']);
    exit;
}

// CSRF validation for state-modifying actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (empty($csrf) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF_FAILED', 'message' => 'Security validation failed (CSRF). Refresh and try again.']);
        exit;
    }
}

try {
    switch ($action) {
        case 'get_admission_details': {
            if (!$hasLifecyclePerm && !$hasViewHistory && !$hasRefundPerm && !$isAdmin) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to view admission lifecycle history.']);
                exit;
            }

            $studentId = (int)($_GET['student_id'] ?? 0);
            if ($studentId <= 0 && !empty($_GET['admission_id'])) {
                $admRow = $admService->getAdmission((int)$_GET['admission_id']);
                if ($admRow) {
                    $studentId = (int)$admRow['student_id'];
                }
            }
            if ($studentId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid student ID']);
                exit;
            }

            $currentAdm = $admService->getActiveAdmissionForStudent($studentId);
            $allAdmissions = $admService->getAdmissionsForStudent($studentId);
            
            $statusHistory = [];
            $rollHistory = [];
            $refunds = [];
            $pendingShiftTransfer = null;
            $pendingTechnologyTransfer = null;
            $admissionCredit = ['available' => false, 'source_invoices' => [], 'target_invoices' => []];

            if ($currentAdm) {
                $statusHistory = $admService->getAdmissionStatusHistory((int)$currentAdm['id']);
                $rollHistory = $admService->getAdmissionRollHistory((int)$currentAdm['id']);
                $refunds = $refundService->getAdmissionRefunds((int)$currentAdm['id']);
                $pendingShiftTransfer = $transferService->getPendingShiftTransferForAdmission((int)$currentAdm['id']);
                $pendingTechnologyTransfer = $transferService->getPendingTechnologyTransferForAdmission((int)$currentAdm['id']);
                if ($hasLifecyclePerm && checkPermission('readmit_student') && (checkPermission('admission_collect_fees') || checkPermission('finance'))) {
                    $admissionCredit = $creditTransferService->getOptions($studentId, (int)$currentAdm['id']);
                }
            }

            // Lookups for transfers/re-admissions via Service
            $lookups = $admService->getLookupOptions();

            echo json_encode([
                'success' => true,
                'student_id' => $studentId,
                'current_admission' => $currentAdm,
                'admissions' => $allAdmissions,
                'status_history' => $statusHistory,
                'roll_history' => $rollHistory,
                'refunds' => $refunds,
                'technologies' => $lookups['technologies'],
                'sessions' => $lookups['sessions'],
                'departments' => $lookups['departments'],
                'classes' => $lookups['classes'],
                'transfer_fees' => $feeSettingsService->getLifecycleTransferFees(),
                'fee_override' => $feeOverrideService->availability(),
                'due_date_defaults' => $feeSettingsService->getDueDateDefaults(),
                'pending_shift_transfer' => $pendingShiftTransfer,
                'pending_technology_transfer' => $pendingTechnologyTransfer,
                'admission_credit' => $admissionCredit,
                'can_correct_history' => $hasLifecyclePerm && checkPermission('readmit_student')
            ]);
            exit;
        }

        case 'preview_transfer_technology_roll': {
            if (!checkPermission('transfer_student') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to preview transfer roll numbers.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $newTechId = (int)($_POST['new_technology_id'] ?? 0);
            $preview = $lifecycleService->previewTechnologyTransferRoll($admissionId, $newTechId);
            if (!empty($preview['success'])) {
                $packagePreview = $transferService->previewTechnologyPackageChange($admissionId, $newTechId);
                if (empty($packagePreview['success'])) {
                    echo json_encode($packagePreview);
                    exit;
                }
                $preview = array_merge($preview, $packagePreview);
            }
            echo json_encode($preview);
            exit;
        }

        case 'preview_transfer_shift_roll': {
            if (!checkPermission('transfer_student') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to preview transfer roll numbers.']);
                exit;
            }

            $preview = $lifecycleService->previewShiftTransferRoll(
                (int)($_POST['admission_id'] ?? 0),
                (string)($_POST['new_shift'] ?? '')
            );
            echo json_encode($preview);
            exit;
        }

        case 'preview_historical_readmission_roll': {
            if (!checkPermission('readmit_student')) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Readmission permission is required to preview the roll number.']);
                exit;
            }
            echo json_encode($lifecycleService->previewHistoricalReadmissionRoll([
                'academic_session_id' => (int)($_POST['academic_session_id'] ?? 0),
                'department_id' => (int)($_POST['department_id'] ?? 0),
                'technology_id' => (int)($_POST['technology_id'] ?? 0),
                'class_name' => (string)($_POST['class_name'] ?? ''),
                'section' => (string)($_POST['section'] ?? ''),
                'shift' => (string)($_POST['shift'] ?? ''),
            ]));
            exit;
        }

        case 'request_transfer_fee_override_otp': {
            if (!checkPermission('transfer_student') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to transfer students.']);
                exit;
            }

            $res = $feeOverrideService->requestOtp(
                (int)($_POST['admission_id'] ?? 0),
                (string)($_POST['transfer_type'] ?? ''),
                $userId,
                (string)($_SESSION['email'] ?? '')
            );
            echo json_encode($res);
            exit;
        }

        case 'freeze_admission': {
            if (!checkPermission('freeze_admission') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to freeze admissions.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $res = $lifecycleService->freezeAdmission($admissionId, [
                'effective_date' => $_POST['effective_date'] ?? date('Y-m-d'),
                'reason' => $_POST['reason'] ?? '',
                'expected_resume_date' => $_POST['expected_resume_date'] ?? null,
                'fee_treatment' => $_POST['fee_treatment'] ?? 'pause_future_billing',
                'remarks' => $_POST['remarks'] ?? ''
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'resume_admission': {
            if (!checkPermission('resume_admission') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to resume admissions.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $res = $lifecycleService->resumeAdmission($admissionId, [
                'resume_date' => $_POST['resume_date'] ?? date('Y-m-d'),
                'reason' => $_POST['reason'] ?? 'Resumed studies',
                'class_name' => $_POST['class_name'] ?? null,
                'section' => $_POST['section'] ?? null,
                'remarks' => $_POST['remarks'] ?? ''
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'cancel_admission': {
            if (!checkPermission('cancel_admission') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to cancel admissions.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $refundAmount = (float)($_POST['refund_amount'] ?? 0);

            if ($refundAmount > 0 && !checkPermission('issue_refund') && !checkPermission('finance') && !in_array($userRole, ['super_admin', 'accountant'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Financial permissions required to authorize admission refunds.']);
                exit;
            }

            $res = $lifecycleService->cancelAdmission($admissionId, [
                'cancellation_date' => $_POST['cancellation_date'] ?? date('Y-m-d'),
                'cancellation_reason' => $_POST['cancellation_reason'] ?? '',
                'remarks' => $_POST['remarks'] ?? '',
                'refund_amount' => $refundAmount,
                'refund_method' => $_POST['refund_method'] ?? 'cash',
                'refund_reference_no' => $_POST['refund_reference_no'] ?? null
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'administrative_reinstate': {
            if ($userRole !== 'super_admin') {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Only Super Admin can administratively reinstate cancelled admissions.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $res = $lifecycleService->administrativeReinstate($admissionId, [
                'justification' => $_POST['justification'] ?? '',
                'effective_date' => $_POST['effective_date'] ?? date('Y-m-d')
            ], $userId, $userRole);
            echo json_encode($res);
            exit;
        }

        case 'dropout_admission': {
            if (!checkPermission('dropout_student') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to record student dropouts.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $res = $lifecycleService->dropoutAdmission($admissionId, [
                'effective_date' => $_POST['effective_date'] ?? date('Y-m-d'),
                'reason' => $_POST['reason'] ?? '',
                'remarks' => $_POST['remarks'] ?? ''
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'rejoin_admission': {
            if (!checkPermission('resume_admission') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to rejoin students.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $res = $lifecycleService->rejoinAdmission($admissionId, [
                'effective_date' => $_POST['effective_date'] ?? date('Y-m-d'),
                'reason' => $_POST['reason'] ?? '',
                'remarks' => $_POST['remarks'] ?? ''
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'readmit_student': {
            if (!checkPermission('readmit_student') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to readmit students into a new session.']);
                exit;
            }

            $studentId = (int)($_POST['student_id'] ?? 0);
            $res = $lifecycleService->readmitStudent($studentId, [
                'academic_session_id' => (int)($_POST['academic_session_id'] ?? 0),
                'department_id' => (int)($_POST['department_id'] ?? 0),
                'technology_id' => !empty($_POST['technology_id']) ? (int)$_POST['technology_id'] : null,
                'class_name' => $_POST['class_name'] ?? 'First Year',
                'section' => $_POST['section'] ?? null,
                'shift' => $_POST['shift'] ?? 'Morning',
                'roll_number' => $_POST['roll_number'] ?? '',
                'admission_form_no' => $_POST['admission_form_no'] ?? null,
                'effective_date' => $_POST['effective_date'] ?? date('Y-m-d'),
                'reason' => $_POST['reason'] ?? 'Re-admission into session',
                'remarks' => $_POST['remarks'] ?? ''
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'correct_history_and_readmit': {
            if (!checkPermission('readmit_student')) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Historical correction requires the dedicated readmission permission.']);
                exit;
            }

            $studentId = (int)($_POST['student_id'] ?? 0);
            $res = $lifecycleService->correctHistoryAndReadmit($studentId, [
                'source_admission_id' => (int)($_POST['source_admission_id'] ?? 0),
                'successor_admission_ids' => $_POST['successor_admission_ids'] ?? [],
                'academic_session_id' => (int)($_POST['academic_session_id'] ?? 0),
                'department_id' => (int)($_POST['department_id'] ?? 0),
                'technology_id' => !empty($_POST['technology_id']) ? (int)$_POST['technology_id'] : null,
                'class_name' => $_POST['class_name'] ?? '',
                'section' => $_POST['section'] ?? '',
                'shift' => $_POST['shift'] ?? 'Morning',
                'roll_number' => '',
                'dropout_date' => $_POST['dropout_date'] ?? '',
                'effective_date' => $_POST['effective_date'] ?? '',
                'reason' => $_POST['reason'] ?? '',
                'remarks' => $_POST['remarks'] ?? '',
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'transfer_previous_admission_credit': {
            if (!checkPermission('readmit_student') || (!checkPermission('admission_collect_fees') && !checkPermission('finance'))) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Readmission and admission fee collection permissions are required.']);
                exit;
            }
            $targetInvoiceIds = is_array($_POST['target_invoice_ids'] ?? null) ? $_POST['target_invoice_ids'] : [];
            $allocationAmounts = is_array($_POST['allocation_amounts'] ?? null) ? $_POST['allocation_amounts'] : [];
            $allocations = [];
            foreach ($targetInvoiceIds as $index => $targetInvoiceId) {
                $allocations[] = [
                    'target_invoice_id' => (int)$targetInvoiceId,
                    'amount' => (float)($allocationAmounts[$index] ?? 0),
                ];
            }
            $res = $creditTransferService->transfer(
                (int)($_POST['student_id'] ?? 0),
                (int)($_POST['source_invoice_id'] ?? 0),
                $allocations,
                (string)($_POST['transfer_date'] ?? ''),
                (string)($_POST['reason'] ?? ''),
                (string)($_POST['request_key'] ?? ''),
                $userId
            );
            echo json_encode($res);
            exit;
        }

        case 'complete_admission': {
            if (!checkPermission('admission_lifecycle') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to complete admissions.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $res = $lifecycleService->completeAdmission($admissionId, [
                'completion_date' => $_POST['completion_date'] ?? date('Y-m-d'),
                'remarks' => $_POST['remarks'] ?? 'Course Completed / Graduated'
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'transfer_technology': {
            if (!checkPermission('transfer_student') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to transfer students.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $res = $transferService->transferTechnology($admissionId, [
                'new_technology_id' => (int)($_POST['new_technology_id'] ?? 0),
                'new_roll_number' => $_POST['new_roll_number'] ?? '',
                'reason' => $_POST['reason'] ?? 'Technology Transfer',
                'remarks' => $_POST['remarks'] ?? '',
                'due_date' => $_POST['due_date'] ?? '',
                'transfer_fee' => $_POST['transfer_fee'] ?? null,
                'fee_override_otp' => $_POST['fee_override_otp'] ?? '',
                'user_email' => $_SESSION['email'] ?? ''
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'transfer_shift': {
            if (!checkPermission('transfer_student') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to transfer students.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $res = $transferService->transferShift($admissionId, [
                'new_shift' => $_POST['new_shift'] ?? '',
                'new_roll_number' => $_POST['new_roll_number'] ?? '',
                'reason' => $_POST['reason'] ?? 'Shift Transfer',
                'remarks' => $_POST['remarks'] ?? '',
                'due_date' => $_POST['due_date'] ?? '',
                'transfer_fee' => $_POST['transfer_fee'] ?? null,
                'fee_override_otp' => $_POST['fee_override_otp'] ?? '',
                'user_email' => $_SESSION['email'] ?? ''
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'cancel_pending_transfer': {
            if (!checkPermission('transfer_student') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to cancel transfer requests.']);
                exit;
            }

            $res = $transferService->cancelPendingTransfer(
                (int)($_POST['request_id'] ?? 0),
                $userId,
                (string)($_SESSION['email'] ?? ''),
                (string)($_POST['reason'] ?? '')
            );
            echo json_encode($res);
            exit;
        }

        case 'direct_to_regular': {
            if (!checkPermission('transfer_student') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to convert student admission type.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $res = $transferService->directToRegular($admissionId, [
                'new_roll_number' => $_POST['new_roll_number'] ?? '',
                'class_name' => $_POST['class_name'] ?? 'First Year',
                'effective_date' => $_POST['effective_date'] ?? date('Y-m-d'),
                'reason' => $_POST['reason'] ?? 'Conversion from Direct 2nd Year to Regular',
                'remarks' => $_POST['remarks'] ?? ''
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'change_roll_number': {
            if (!checkPermission('transfer_student') && !checkPermission('admit_card_builder') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to change roll numbers.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $newRoll = trim($_POST['new_roll_number'] ?? '');
            $reason = trim($_POST['reason'] ?? 'Roll correction');
            $changeType = trim($_POST['change_type'] ?? 'roll correction');
            $res = $transferService->changeRollNumber($admissionId, $newRoll, $reason, $changeType, $userId);
            echo json_encode($res);
            exit;
        }

        case 'issue_refund': {
            if (!checkPermission('issue_refund') && !checkPermission('finance') && !in_array($userRole, ['super_admin', 'accountant'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Financial permissions required to authorize admission refunds.']);
                exit;
            }

            $admissionId = (int)($_POST['admission_id'] ?? 0);
            $res = $refundService->issueRefund($admissionId, [
                'amount' => (float)($_POST['amount'] ?? 0),
                'refund_date' => $_POST['refund_date'] ?? date('Y-m-d'),
                'refund_method' => $_POST['refund_method'] ?? 'cash',
                'reference_no' => $_POST['reference_no'] ?? null,
                'reason' => $_POST['reason'] ?? 'Admission Refund',
                'payment_id' => !empty($_POST['payment_id']) ? (int)$_POST['payment_id'] : null,
                'invoice_id' => !empty($_POST['invoice_id']) ? (int)$_POST['invoice_id'] : null,
                'student_credit_id' => !empty($_POST['student_credit_id']) ? (int)$_POST['student_credit_id'] : null
            ], $userId);
            echo json_encode($res);
            exit;
        }

        case 'search_roll_history': {
            if (!checkPermission('view_lifecycle_history') && !checkPermission('admission_lifecycle') && !in_array($userRole, ['admin', 'super_admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'FORBIDDEN', 'message' => 'Permission required to search roll history.']);
                exit;
            }

            $query = trim($_GET['query'] ?? '');
            $results = $admService->searchByRollNumber($query);
            echo json_encode(['success' => true, 'results' => $results]);
            exit;
        }

        default:
            echo json_encode(['success' => false, 'error' => 'UNKNOWN_ACTION', 'message' => "Unknown lifecycle action: '$action'"]);
            exit;
    }
} catch (Throwable $e) {
    error_log('Student lifecycle action failed (' . $action . '): ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'EXCEPTION', 'message' => 'Unable to complete the lifecycle action. Please try again or contact an administrator.']);
    exit;
}
