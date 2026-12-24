<?php
/**
 * ScholarAIMS - Student Management Module (Step 50 Refactored Thin Orchestrator)
 * Architectural Optimization: Clean Controller delegating to StudentService
 */

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
require_once('../includes/AttachmentService.php');
require_once('../includes/StudentService.php');
require_once('../includes/FeePaymentService.php');
require_once('../includes/StudentPaymentLifecycleService.php');
require_once('../includes/DepartmentService.php');
require_once('../includes/ProvisionalAdmissionService.php');
require_once('../includes/RollNumberService.php');
require_once('../includes/StudentPermanentDeletionService.php');
require_once('../includes/SbteRegistrationService.php');

// Require Login
requireLogin($_SERVER['REQUEST_URI'] ?? null);
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

$isAjax = isset($_GET['ajax']);

// Permission Check
$requested_students_context = strtolower(trim((string)($_GET['context'] ?? $_GET['group'] ?? 'academic')));
$requested_students_context = in_array($requested_students_context, ['academic', 'admission', 'examination'], true)
    ? $requested_students_context
    : 'academic';
$can_view_academic_students = checkPermission('students');
$can_view_admission_students = checkPermission('admission_students')
    || ($can_view_academic_students && checkPermission('admission_lifecycle'));
$can_view_examination_students = checkPermission('exam_students');
$can_manage_examination_students = $can_view_examination_students && checkPermission('exam_students_manage');
$can_view_requested_students = $requested_students_context === 'admission'
    ? $can_view_admission_students
    : ($requested_students_context === 'examination'
        ? $can_view_examination_students
        : $can_view_academic_students);
if (!$can_view_requested_students) {
    if ($isAjax || isset($_REQUEST['action_fetch'])) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Access Denied']);
        exit;
    }
    $_SESSION['error_message'] = "Access Denied: You do not have permission to access this Students directory.";
    header("Location: ../dashboard/dashboard_home.php");
    exit;
}

// Check Institution Approval
$check = checkInstitutionApproval($conn);
$is_suspended = false;
$suspension_message = '';

if (!$check['approved']) {
    if ($check['institution'] && $check['institution']['approval_status'] === 'suspended') {
        $is_suspended = true;
        $suspension_message = $check['message'];
        $institution = $check['institution'];
    } else {
        if (!isset($_REQUEST['action_fetch'])) {
            $_SESSION['error_message'] = $check['message'];
            header("Location: institution_register.php");
            exit;
        }
    }
} else {
    $institution = $check['institution'];
}

$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

// Timezone Setup
$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

// User Context & Tech Restrictions
$email = $_SESSION['email'];
$user_role = strtolower($_SESSION['role'] ?? '');
$user_id = (int)($_SESSION['user_id'] ?? 0);
$is_student_admin = hasInstitutionWideAcademicScope();
$is_restricted_role = !$is_student_admin;
$students_context = $requested_students_context;
$is_examination_context = $students_context === 'examination';
$profileContext = !$is_examination_context || $can_manage_examination_students;
$can_edit_student_profile = $profileContext && checkPermission('student_identity_edit');
$can_edit_student_photo = $profileContext && checkPermission('student_photo_edit');
$can_open_student_profile = !$is_examination_context || $can_view_examination_students;
$student_profile_read_only = !$can_edit_student_profile;
$can_manage_admissions = checkPermission('admission_lifecycle');
$can_manage_student_credentials = !$is_examination_context && checkPermission('student_credentials');
$can_change_student_status = !$is_examination_context && checkPermission('admission_lifecycle');
$can_delete_students = false; // Legacy direct/bulk deletion is retired; use the OTP-protected action.
$can_permanently_delete_students = !$is_examination_context && checkPermission('student_permanent_delete');
$can_view_student_dossier = checkPermission('students')
    || checkPermission('performance')
    || ($is_examination_context && $can_view_examination_students);
$can_export_student_id_card = isModuleEnabled('id_cards', $institution) && checkPermission('id_card_builder');
$can_manage_lifecycle = !$is_examination_context && $can_manage_admissions;
$can_access_admission_form = $students_context === 'admission' && $can_manage_admissions;
$can_view_student_finance = checkPermission('finance')
    || checkPermission('fee_invoices');
$can_view_payment_lifecycle = checkPermission('student_payment_lifecycle_view');
$can_view_student_fee_structure = checkPermission('student_fee_structure_view');
$can_edit_student_financial_contract = $students_context === 'admission'
    && checkPermission('fee_plan_configure');
$can_collect_student_fees = $students_context === 'admission'
    && $can_view_student_finance;

if ($students_context === 'admission' && !$can_view_admission_students) {
    http_response_code(403);
    if ($isAjax || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Admission Students permission is required.']);
    } else {
        die('Access Denied: Admission Students permission is required.');
    }
    exit;
}

if ($students_context === 'examination' && !$can_view_examination_students) {
    http_response_code(403);
    if ($isAjax || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Registration & Examination Students permission is required.']);
    } else {
        die('Access Denied: Registration & Examination Students permission is required.');
    }
    exit;
}

// Admission-directory access is institution-wide within the tenant. A user's
// base Staff/HOD role must not re-apply academic program scope in this context.
$student_scope_restricted = $is_restricted_role
    && !($students_context === 'admission' && $can_view_admission_students)
    && !($students_context === 'examination' && $can_view_examination_students);

$user_tech_ids = DepartmentService::getUserTechnologyIds($conn, $user_id);
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : 0;
$student_scope_missing = $student_scope_restricted && empty($user_tech_ids);

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Instantiate Service
$studentService = new StudentService($conn, $institution_id, $active_session_id, $inst_tz);
$permanentDeletionService = new StudentPermanentDeletionService($conn, $institution_id);
$dispatch_access = $is_examination_context && $can_view_examination_students && !$is_suspended && empty($_SESSION['impersonation']);
$can_request_dispatch = $dispatch_access && $can_manage_examination_students && checkPermission('sbte_correction_request');
$can_review_dispatch = $dispatch_access && checkPermission('sbte_correction_review');
$sbteRegistrationService = new SbteRegistrationService($conn, $institution_id);

// -------------------------------------------------------------
// 1. AJAX FETCH ENDPOINTS (JSON responses)
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_fetch'])) {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Security token mismatch. Please reload the page.']);
        exit;
    }
    $fetch_action = $_POST['action_fetch'];

    if ($fetch_action === 'student_fee_plans') {
        if (!$can_access_admission_form || !$can_view_student_finance) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Student fee packages are managed from Admission only.']);
            exit;
        }
        $sid = intval($_POST['student_id'] ?? 0);
        echo json_encode($studentService->getStudentFeePlanEditorData($sid, $user_tech_ids, $student_scope_restricted));
        exit;
    }

    if ($fetch_action === 'student_fee_ledger') {
        if (!$can_collect_student_fees) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Finance permission is required.']);
            exit;
        }
        $sid = intval($_POST['student_id'] ?? 0);
        $access = $studentService->assertStudentAccess($sid, $user_tech_ids, $student_scope_restricted);
        if (($access['status'] ?? '') !== 'success') {
            http_response_code(404);
            echo json_encode($access);
            exit;
        }
        $paymentService = new FeePaymentService($conn, $institution_id, $active_session_id);
        echo json_encode($paymentService->getStudentLedger($sid));
        exit;
    }

    if ($fetch_action === 'student_payment_lifecycle') {
        if (!$can_view_payment_lifecycle) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Payment Lifecycle access is required.']);
            exit;
        }
        $sid = (int)($_POST['student_id'] ?? 0);
        $access = $studentService->assertStudentAccess($sid, $user_tech_ids, $student_scope_restricted);
        if (($access['status'] ?? '') !== 'success') {
            http_response_code(404);
            echo json_encode($access);
            exit;
        }
        echo json_encode((new StudentPaymentLifecycleService($conn, $institution_id, $inst_tz))->get($sid));
        exit;
    }

    if ($fetch_action === 'student_editor_data') {
        if (!$can_open_student_profile) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Registration & Examination Students permission is required.']);
            exit;
        }
        $sid = (int)($_POST['student_id'] ?? 0);
        $admissionId = (int)($_POST['admission_id'] ?? 0);
        echo json_encode($studentService->getStudentEditorData($sid, $admissionId, $user_tech_ids, $student_scope_restricted));
        exit;
    }

    if (in_array($fetch_action, ['sbte_queue','sbte_correct'], true)) {
        if (!$is_examination_context || $is_suspended || (!$can_request_dispatch && !$can_review_dispatch)) {
            http_response_code(403);
            echo json_encode(['status'=>'error','message'=>'SBTE correction access required.']);
            exit;
        }
        try {
            $response = $fetch_action === 'sbte_queue'
                ? $sbteRegistrationService->dispatchQueue($user_id, !empty($_POST['history']), (int)($_POST['before_id'] ?? 0))
                : $sbteRegistrationService->changeDispatch($user_id, (string)($_POST['decision'] ?? ''), $_POST);
            echo json_encode($response);
        } catch (DomainException $e) {
            http_response_code(409);
            echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['status'=>'error','message'=>'Unable to process the correction. Refresh and try again.']);
        }
        exit;
    }

    if ($fetch_action === 'sbte_registration_data') {
        if (!$is_examination_context || !$can_view_examination_students) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Registration & Examination Students permission is required.']);
            exit;
        }
        echo json_encode($sbteRegistrationService->get((int)($_POST['student_id'] ?? 0), (int)($_POST['session_id'] ?? 0)));
        exit;
    }

    if ($fetch_action === 'sbte_registration_save') {
        if (!$is_examination_context || !$can_manage_examination_students) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Registration & Examination Students write access is required.']);
            exit;
        }
        echo json_encode($sbteRegistrationService->save(
            (int)($_POST['student_id'] ?? 0),
            (int)($_POST['session_id'] ?? 0),
            $_POST + ['revision' => ''],
            $user_id,
            $email
        ));
        exit;
    }

    if ($fetch_action === 'sbte_bulk_forward') {
        if (!$is_examination_context || !$can_manage_examination_students || !checkPermission('sbte_forward')) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Registration editing and board forwarding permissions are required.']);
            exit;
        }
        echo json_encode($sbteRegistrationService->bulkForward(
            $_POST['student_ids'] ?? [],
            (int)($_POST['session_id'] ?? 0),
            (string)($_POST['forward_date'] ?? ''),
            $user_id,
            $email
        ));
        exit;
    }

    if ($fetch_action === 'student_email_availability') {
        if (!$can_edit_student_profile) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'You do not have permission to edit this student.']);
            exit;
        }
        $sid = (int)($_POST['student_id'] ?? 0);
        $access = $studentService->assertStudentAccess($sid, $user_tech_ids, $student_scope_restricted);
        if (($access['status'] ?? '') !== 'success') {
            http_response_code(404);
            echo json_encode($access);
            exit;
        }
        $availability = $studentService->checkPortalEmailAvailability((string)($_POST['email'] ?? ''), $sid);
        if (empty($availability['available'])) $availability['message'] = 'Email is unavailable.';
        echo json_encode($availability);
        exit;
    }

    if ($fetch_action === 'preview_roll_number') {
        if (!$can_access_admission_form) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Admission lifecycle permission is required.']);
            exit;
        }
        $rollService = new RollNumberService($conn, $institution_id);
        $previewSessionId = $rollService->resolveSessionId((int)($_POST['session_id'] ?? 0), $active_session_id);
        $preview = $rollService->generateRollNumber([
            'technology_id' => (int)($_POST['technology_id'] ?? 0),
            'class_name' => trim((string)($_POST['class_name'] ?? '')),
            'section' => trim((string)($_POST['section'] ?? '')),
            'session_id' => $previewSessionId,
            'shift' => trim((string)($_POST['shift'] ?? 'Morning')),
            'admission_type' => trim((string)($_POST['admission_type'] ?? 'regular')),
        ], null, false);
        echo json_encode(!empty($preview['success'])
            ? ['status' => 'success', 'roll_no' => $preview['roll_no']]
            : ['status' => 'error', 'message' => $preview['message'] ?? 'Unable to preview roll number.']);
        exit;
    }

    if (in_array($fetch_action, ['student_delete_preview', 'student_delete_send_otp', 'student_delete_execute'], true)) {
        if (!$can_permanently_delete_students) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Permanent student deletion permission is required.']);
            exit;
        }
        $studentId = (int)($_POST['student_id'] ?? 0);
        if ($fetch_action === 'student_delete_preview') {
            echo json_encode($permanentDeletionService->preview($studentId));
        } elseif ($fetch_action === 'student_delete_send_otp') {
            echo json_encode($permanentDeletionService->sendOtp($studentId, $user_id, $email));
        } else {
            echo json_encode($permanentDeletionService->execute(
                $studentId,
                $user_id,
                $email,
                (string)($_POST['password'] ?? ''),
                (string)($_POST['otp'] ?? ''),
                (string)($_POST['typed_roll'] ?? ''),
                (string)($_POST['reason'] ?? '')
            ));
        }
        exit;
    }

    echo json_encode(['error' => 'Invalid action']);
    exit;
}

// -------------------------------------------------------------
// 2. FORM ACTION HANDLERS (POST)
// -------------------------------------------------------------
$message = '';
$messageType = '';
$auto_download_csv = null;
$import_details = [];
$newStudentCreds = $_SESSION['new_student_credentials'] ?? null;
unset($_SESSION['new_student_credentials']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Security token mismatch. Please reload the page.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];

        if ($action === 'add_student') {
            $res = ['status' => 'error', 'message' => 'Direct student creation is disabled. Start from a paid Form Voucher and create a provisional admission.'];
            $message = $res['message'];
            $messageType = $res['status'];

        } elseif ($action === 'update_student_photo') {
            $res = !$can_edit_student_photo
                ? ['status' => 'error', 'message' => 'You do not have permission to edit this student.']
                : $studentService->updateStudentPhoto(
                (int)($_POST['student_id'] ?? 0),
                $_FILES['student_image'] ?? [],
                $email,
                $user_tech_id,
                $student_scope_restricted
            );
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                if (ob_get_length()) ob_clean();
                header('Content-Type: application/json');
                echo json_encode($res);
                exit;
            }
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'update_student') {
            $res = (!$can_edit_student_profile || (!$can_edit_student_photo && !empty($_FILES['student_image']['name'])))
                ? ['status' => 'error', 'message' => 'You do not have permission to edit this student.']
                : $studentService->updateStudent($_POST, $_FILES, $user_tech_ids, $student_scope_restricted, $email, $can_access_admission_form, $can_edit_student_financial_contract);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'delete_student') {
            $res = ['status' => 'error', 'message' => 'Direct deletion is disabled. Use the OTP-protected Permanently Remove action.'];
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'bulk_status_update') {
            $selected = $_POST['selected_students'] ?? [];
            $statusVal = trim($_POST['status_value'] ?? 'active');
            $reason = trim($_POST['reason'] ?? '');
            $res = $can_change_student_status
                ? $studentService->bulkStatusUpdate($selected, $statusVal, $reason, $email)
                : ['status' => 'error', 'message' => 'Admission lifecycle permission is required to change student statuses.'];
            
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode($res);
                exit;
            }
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'confirm_admission') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $res = $can_access_admission_form
                ? $studentService->confirmAdmission($sid, $user_id, $email)
                : ['status' => 'error', 'message' => 'Only Admissions users can confirm admissions.'];

            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode($res);
                exit;
            }
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'bulk_delete') {
            $res = ['status' => 'error', 'message' => 'Bulk deletion is disabled. Permanently remove students individually with OTP verification.'];
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'bulk_reset_export') {
            $selected = $_POST['selected_students'] ?? [];
            $customPass = trim($_POST['custom_password'] ?? '');
            $res = $can_manage_student_credentials
                ? $studentService->bulkResetExport($selected, $customPass, $email)
                : ['status' => 'error', 'message' => 'Student credentials permission is required.'];
            
            if ($res['status'] === 'success' && !empty($res['csv'])) {
                if (ob_get_level()) ob_end_clean();
                $filename = 'Student_Credentials_' . date('Y-m-d_H-i-s') . '.csv';
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                echo "\xEF\xBB\xBF"; // BOM
                echo $res['csv'];
                exit;
            } else {
                $message = $res['message'] ?? 'Failed to export credentials';
                $messageType = 'error';
            }
        } elseif ($action === 'import_csv') {
            if ($can_access_admission_form) {
                $filterOpts = $studentService->getFilterOptions($user_tech_ids, $student_scope_restricted);
                $res = StaffTransfer::run($conn, 'Students', fn() => $studentService->importCsv($_FILES['csv_file'] ?? [], $user_tech_id, $student_scope_restricted, $email, $filterOpts['technologies'], $filterOpts['departments']));
            } else {
                $res = ['status' => 'error', 'message' => 'Only Admissions users can import students.'];
            }
            $message = $res['message'];
            $messageType = $res['status'];
            $import_details = $res['details'] ?? [];
            if (!empty($res['csv'])) {
                $auto_download_csv = $res['csv'];
            }
        } elseif ($action === 'change_password') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $newPass = trim($_POST['new_password'] ?? '');
            $res = $can_manage_student_credentials
                ? $studentService->changePassword($sid, $newPass, $email)
                : ['status' => 'error', 'message' => 'Student credentials permission is required.'];
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'suspend_account') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $suspType = trim($_POST['suspension_type'] ?? 'suspend');
            $reason = trim($_POST['reason'] ?? '');
            $res = $can_change_student_status
                ? $studentService->suspendAccount($sid, $suspType, $reason, $email)
                : ['status' => 'error', 'message' => 'Admission lifecycle permission is required to suspend or activate students.'];
            $message = $res['message'];
            $messageType = $res['status'];
        }
    }

    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: application/json');
        echo json_encode([
            'status' => $messageType ?: 'error',
            'message' => $message ?: 'Request completed.'
        ]);
        exit;
    }
}

// -------------------------------------------------------------
// 3. RETRIEVE FILTER OPTIONS & PAGINATED STUDENTS
// -------------------------------------------------------------
$class_filter = trim($_GET['class'] ?? '');
$section_filter = trim($_GET['section'] ?? '');
$shift_filter = trim($_GET['shift'] ?? '');
if (!in_array($shift_filter, array_merge([''], AcademicShiftService::names($conn, $institution_id, true)), true)) {
    $shift_filter = '';
}
$status_filter = trim($_GET['status'] ?? 'active');
$session_filter = ($_GET['session'] ?? '') === 'all'
    ? -1
    : (!empty($_GET['session']) ? (int)$_GET['session'] : $active_session_id);
$technology_filter = !empty($_GET['technology']) ? (int)$_GET['technology'] : '';
$search_roll = trim($_GET['search_roll'] ?? '');
$concession_filter = trim($_GET['concession'] ?? 'all');
$academic_record_filter = strtolower(trim($_GET['academic_record'] ?? 'all'));
$photo_status_filter = strtolower(trim($_GET['photo_status'] ?? 'all'));
if (!in_array($photo_status_filter, ['all', 'has', 'missing'], true)) {
    $photo_status_filter = 'all';
}
$admission_queue_filter = strtolower(trim($_GET['admission_queue'] ?? ''));
$sbte_status_filter = strtolower(trim($_GET['sbte_status'] ?? 'all'));
$allowed_sbte_statuses = $is_examination_context
    ? ['all', 'not_issued', 'awaiting_return', 'received', 'sent']
    : ($students_context === 'academic' ? ['all', 'not_issued', 'awaiting_return', 'received'] : ['all']);
if (!in_array($sbte_status_filter, $allowed_sbte_statuses, true)) {
    $sbte_status_filter = 'all';
}
$students_page = max(1, (int)($_GET['page'] ?? 1));
$students_limit = (int)($_GET['limit'] ?? 24);
if (!in_array($students_limit, [12, 24, 48, 96], true)) $students_limit = 24;
$students_results_only = ($_GET['results_only'] ?? '') === '1'
    && strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
$students_deferred = !$students_results_only
    && !($students_context === 'admission' && $search_roll !== '');

if ($students_results_only && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$sbte_status_counts = [];
if ($students_deferred) {
    $students = [];
    $students_total = 0;
    $students_total_pages = 1;
    $students_offset = 0;
} else {
    $filterData = $studentService->getStudentsPaginated([
        'class'      => $class_filter,
        'section'    => $section_filter,
        'shift'      => $shift_filter,
        'status'     => $status_filter,
        'session'    => $session_filter,
        'technology' => $technology_filter,
        'search_roll'=> $search_roll,
        'concession' => $concession_filter,
        'academic_record' => $academic_record_filter,
        'photo_status' => $photo_status_filter,
        'admission_queue' => $admission_queue_filter,
        'sbte_status' => $sbte_status_filter,
        'context'    => $students_context,
        'page'       => $students_page,
        'limit'      => $students_limit
    ], $user_tech_ids, $student_scope_restricted);

    $sbte_status_counts = $filterData['sbte_counts'];
    $students = $filterData['students'];
    $students_total = $filterData['total'];
    $students_total_pages = $filterData['totalPages'];
    $students_offset = $filterData['offset'];
}

// Admission Intake links open one exact student without an explicit queue filter.
// Reflect that student's actual workflow stage in the queue pills without
// narrowing the search result a second time.
if (
    $students_context === 'admission'
    && $admission_queue_filter === ''
    && $status_filter === 'all'
    && $search_roll !== ''
    && $students_total === 1
    && count($students) === 1
) {
    $matchedStudent = $students[0];
    $matchedStatus = (string)($matchedStudent['status'] ?? '');

    if ($matchedStatus === 'pending_payment') {
        $admission_queue_filter = 'awaiting_payment';
    } elseif ($matchedStatus === 'pending_confirmation') {
        $readiness = is_array($matchedStudent['admission_readiness'] ?? null)
            ? $matchedStudent['admission_readiness']
            : [];
        $admission_queue_filter = !empty($readiness['complete']) ? 'ready' : 'details_missing';
    } elseif ($matchedStatus === 'active') {
        $admission_queue_filter = 'confirmed';
    }
}

$admission_queue_counts = $students_context === 'admission'
    ? $studentService->getAdmissionQueueCounts(
        $session_filter > 0 ? (int)$session_filter : null,
        $user_tech_ids,
        $student_scope_restricted,
        $technology_filter !== '' ? (int)$technology_filter : null
    )
    : [];

$filterOptions = $studentService->getFilterOptions($user_tech_ids, $student_scope_restricted);
$classes = $filterOptions['classes'];
$sections = $filterOptions['sections'];
$class_sections = $filterOptions['class_sections'];
$all_technologies = $filterOptions['technologies'];
$all_departments = $filterOptions['departments'];
$all_fee_plans = $can_view_student_finance ? $filterOptions['fee_plans'] : [];
$sessions = $filterOptions['sessions'];
$subjects = $filterOptions['subjects'];

$isOverLimit = false;

if ($students_results_only) {
    require __DIR__ . '/views/students/student_table.php';
    exit;
}

// -------------------------------------------------------------
// 4. RENDER PRESENTATION SHELL
// -------------------------------------------------------------
$is_restricted_role = $student_scope_restricted;
require __DIR__ . '/views/students/students_layout.php';
