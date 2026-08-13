<?php
ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl());
    exit;
}

require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php'); 
require_once('../includes/email_service.php'); 
require_once('../includes/sms_helper.php'); 
require_once('../includes/student_security_helpers.php'); 

$rateLimiter = new DatabaseRateLimiter($conn);
$securityHelper = new SecurityHelper($conn);
$institution = requireInstitutionApproval($conn);
$institution_id = $institution['id'];
$active_session_id = $institution['active_session_id'] ?? null;

// Fetch Global Settings (SMS & Late Fees)
$set_stmt = $conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
$set_stmt->bind_param("i", $institution_id);
$set_stmt->execute();
$sms_settings = $set_stmt->get_result()->fetch_assoc();
$set_stmt->close();
$f_view_id = isset($_GET['view_id']) ? intval($_GET['view_id']) : 0;
$active_tab = htmlspecialchars(trim($_GET['tab'] ?? 'structures'), ENT_QUOTES, 'UTF-8');


$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
    error_log("Invalid Timezone in DB for Inst ID $institution_id: $inst_tz_name");
}

if (!function_exists('decryptApiKey')) {
    function decryptApiKey($encrypted, $inst_id) {
        if (empty($encrypted)) return '';
        try {
            $data = base64_decode($encrypted);
            if (strlen($data) < 16) return '';
            $iv = substr($data, 0, 16);
            $encrypted_text = substr($data, 16);
            
            if (!defined('APP_ENCRYPTION_KEY')) {
                 error_log("CRITICAL: APP_ENCRYPTION_KEY missing. Cannot decrypt sensitive data.");
                 return '';
            }
            
            $key = hash('sha256', APP_ENCRYPTION_KEY . $inst_id, true);
            $decrypted = openssl_decrypt($encrypted_text, 'AES-256-CBC', $key, 0, $iv);
            if ($decrypted === false) {
                error_log("CRITICAL: Failed to decrypt API key for institution ID: " . $inst_id);
                return '';
            }
            return $decrypted;
        } catch (Exception $e) {
            error_log("Exception in decryptApiKey: " . $e->getMessage());
            return '';
        }
    }
}


$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

$can_manage_finance = checkPermission('finance') || checkPermission('fee_invoices');
if (!$can_manage_finance) {
    if ($isAjax) {
        header('Content-Type: application/json');
        die(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    http_response_code(403);
    die("Access Denied.");
}

// Safety checks completed. Proceed to application logic.



// Redundant global attendance settings query removed (Issue #6)

// --- ACTIONS HUB ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    ini_set('display_errors', 0); 
    while (ob_get_level()) ob_end_clean();
    ob_start();
    header('Content-Type: application/json');
    
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die(json_encode(['status' => 'error', 'message' => 'CSRF validation failed']));
    }
    
    $action = $_POST['action'];
    
    // === AJAX SEARCH FOR STUDENTS ===
    if ($action === 'get_bulk_student_count') {
        $target_class = $_POST['target_class'] ?? 'All';
        $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
        $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
        
        $query = "SELECT COUNT(*) as count FROM students s";
        if ($dept_id) {
            $query .= " JOIN technologies t ON s.technology_id = t.id";
        }
        $query .= " WHERE s.institution_id = ? AND s.session_id = ? AND LOWER(s.status) = 'active'";
        $params = [$institution_id, $active_session_id];
        $types = "ii";
        
        if ($target_class !== 'All') {
            $query .= " AND TRIM(s.class_name) = TRIM(?)";
            $params[] = $target_class;
            $types .= "s";
        }
        
        if ($tech_id) {
            $query .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        } elseif ($dept_id) {
            $query .= " AND t.dept_id = ?";
            $params[] = $dept_id;
            $types .= "i";
        }
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        die(json_encode(['status' => 'success', 'count' => intval($res['count'])]));
    }

    if ($action === 'search_students') {
        $user_key = $_SESSION['user_id'] ?? md5($_SERVER['REMOTE_ADDR']);
        $limit_check = $rateLimiter->check('search_students_' . $user_key, 'search_students', 60, 60); // 60 req / minute
        
        if (!$limit_check['allowed']) {
            die(json_encode(['status' => 'error', 'message' => 'Too many requests. Please wait ' . $limit_check['reset_in'] . 's.']));
        }

        $q = trim($_POST['q'] ?? '');
        if (strlen($q) < 2) {
             die(json_encode([])); 
        }
        $q = str_replace(['%', '_'], ['\\%', '\\_'], $q);
        
        $limit = 20; 
        $search = "%" . $q . "%";
        $stmt = $conn->prepare("SELECT s.id, s.name, s.class_name, s.roll_no as roll_number, s.fee_plan_id, t.name as tech_name 
                               FROM students s 
                               LEFT JOIN technologies t ON s.technology_id = t.id
                               WHERE s.institution_id = ? AND s.status = 'active' AND (s.name LIKE ? OR s.roll_no LIKE ?) 
                               AND (s.session_id = ? OR ? IS NULL)
                               ORDER BY s.name ASC LIMIT ?");
        $safe_session_id = empty($active_session_id) ? null : $active_session_id;
        $stmt->bind_param("issssi", $institution_id, $search, $search, $safe_session_id, $safe_session_id, $limit);
        $stmt->execute();
        $res = $stmt->get_result();
        $students = [];
        while($r = $res->fetch_assoc()) $students[] = $r;
        die(json_encode($students));
    }

    if ($action === 'get_fee_plan_details') {
        if (!checkPermission('fee_invoices') && !checkPermission('finance')) {
            die(json_encode(['status' => 'error', 'message' => 'Permission denied.']));
        }
        $plan_id = intval($_POST['plan_id'] ?? 0);
        $stmt = $conn->prepare("SELECT id, name, total_amount FROM fee_plans WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $plan_id, $institution_id);
        $stmt->execute();
        $plan = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        if ($plan) {
            $items = [];
            $i_stmt = $conn->prepare("SELECT label, amount FROM fee_plan_items WHERE plan_id = ? ORDER BY sort_order ASC");
            $i_stmt->bind_param("i", $plan_id);
            $i_stmt->execute();
            $res = $i_stmt->get_result();
            while($row = $res->fetch_assoc()) $items[] = $row;
            $i_stmt->close();
            
            echo json_encode(['status' => 'success', 'plan' => $plan, 'items' => $items]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Plan not found']);
        }
        exit;
    }

    // --- CLONE FEE PLAN (New Versioning Engine) ---
    if ($action === 'clone_fee_plan') {
        $source_id = intval($_POST['source_id'] ?? 0);
        $target_session_id = intval($_POST['target_session_id'] ?? 0);
        $new_name = trim($_POST['new_name'] ?? '');

        if ($source_id <= 0 || $target_session_id <= 0 || empty($new_name)) {
            die(json_encode(['status' => 'error', 'message' => 'Source, Target Session, and New Name are required.']));
        }

        $conn->begin_transaction();
        try {
            // 1. Fetch Source
            $stmt = $conn->prepare("SELECT plan_type, total_amount, description, applies_to_class, department_id, technology_id FROM fee_plans WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("ii", $source_id, $institution_id);
            $stmt->execute();
            $source = $stmt->get_result()->fetch_assoc();
            if (!$source) throw new Exception("Source plan not found.");

            // 2. Create New Plan
            $ins = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, description, applies_to_class, department_id, technology_id, session_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
            $ins->bind_param("isssdssii", $institution_id, $new_name, $source['plan_type'], $source['total_amount'], $source['description'], $source['applies_to_class'], $source['department_id'], $source['technology_id'], $target_session_id);
            $ins->execute();
            $new_plan_id = $conn->insert_id;

            // 3. Clone Items
            $items_stmt = $conn->prepare("SELECT label, amount, notes, is_mandatory, sort_order FROM fee_plan_items WHERE plan_id = ?");
            $items_stmt->bind_param("i", $source_id);
            $items_stmt->execute();
            $items_res = $items_stmt->get_result();
            
            $ins_item = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, notes, is_mandatory, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
            while ($item = $items_res->fetch_assoc()) {
                $ins_item->bind_param("isdsii", $new_plan_id, $item['label'], $item['amount'], $item['notes'], $item['is_mandatory'], $item['sort_order']);
                $ins_item->execute();
            }

            logAdminAction($conn, $institution_id, $_SESSION['email'], "FEE_PLAN_CLONE", "Cloned Plan ID $source_id to new Plan: $new_name (Session ID: $target_session_id)");
            $conn->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            echo json_encode(['status' => 'success', 'message' => 'Plan cloned successfully!', 'new_plan_id' => $new_plan_id, 'new_csrf' => $_SESSION['csrf_token']]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Cloning failed: ' . $e->getMessage()]);
        }
        exit;
    }

    // === FIND INVOICE BY REF (Voucher ID or Consumer #) ===
    if ($action === 'find_invoice_by_ref') {
        // Issue 4 Fix: Add Rate Limiting
        $ip_hash = md5($_SERVER['REMOTE_ADDR']);
        $limit_check = $rateLimiter->check($ip_hash, 'find_invoice_by_ref', 60, 60);
        if (!$limit_check['allowed']) {
            die(json_encode(['status' => 'error', 'message' => 'Too many search attempts. Please wait a minute.']));
        }

        $ref = trim($_POST['ref'] ?? '');
        $searchId = intval(str_replace('#', '', $ref));
        
        $stmt = $conn->prepare("SELECT i.id, i.student_id, i.title, i.due_date, i.total_amount, i.paid_amount, i.status, i.consumer_number, s.name as student_name, s.class_name, s.roll_no 
                FROM fee_invoices i 
                JOIN students s ON i.student_id = s.id 
                WHERE i.institution_id = ? AND (i.id = ? OR i.consumer_number = ?)");
        $stmt->bind_param("iis", $institution_id, $searchId, $ref);
        $stmt->execute();
        $inv = $stmt->get_result()->fetch_assoc();
        
        if ($inv) {
            // Issue 2 Fix: Data Minimization (only return what is needed for the UI)
            // Issue 1 Fix: Status check added back
            if ($inv['status'] === 'paid') {
                 die(json_encode(['status' => 'error', 'message' => 'Voucher #' . $inv['id'] . ' is already fully paid']));
            }
            die(json_encode(['status' => 'success', 'invoice' => $inv]));
        } else {
            die(json_encode(['status' => 'error', 'message' => 'Voucher not found. Please check the ID and try again.']));
        }
    }
    // === GET STUDENT LEDGER (NEW FEATURE) ===
    if ($action === 'get_student_ledger') {
        $student_id = filter_var($_POST['student_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($student_id === false || $student_id <= 0) die(json_encode(['status' => 'error', 'message' => 'Invalid student ID']));

        // Get student info
        $s_stmt = $conn->prepare("SELECT name, class_name, roll_no, section FROM students WHERE id = ? AND institution_id = ?");
        $s_stmt->bind_param("ii", $student_id, $institution_id);
        $s_stmt->execute();
        $student = $s_stmt->get_result()->fetch_assoc();
        if (!$student) die(json_encode(['status' => 'error', 'message' => 'Student not found']));

        // Get all invoices for this student
        $i_stmt = $conn->prepare("SELECT id, title, total_amount, paid_amount, discount_amount, discount_reason, due_date, status, created_at 
                                  FROM fee_invoices 
                                  WHERE student_id = ? AND institution_id = ? 
                                  ORDER BY created_at DESC");
        $i_stmt->bind_param("ii", $student_id, $institution_id);
        $i_stmt->execute();
        $invoices = [];
        $total_billed = 0;
        $total_paid = 0;
        $total_discount = 0;

        $res = $i_stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $invoices[] = $row;
            $total_billed += $row['total_amount'];
            $total_paid += $row['paid_amount'];
            $total_discount += ($row['discount_amount'] ?? 0);
        }
        $i_stmt->close();

        // Get all historical payments for this student
        $p_stmt = $conn->prepare("SELECT p.*, i.title as invoice_title 
                                  FROM fee_payments p 
                                  JOIN fee_invoices i ON p.invoice_id = i.id 
                                  WHERE p.student_id = ? AND p.institution_id = ? AND p.status = 'captured'
                                  ORDER BY p.payment_date DESC");
        $p_stmt->bind_param("ii", $student_id, $institution_id);
        $p_stmt->execute();
        $payments = [];
        $res_p = $p_stmt->get_result();
        while ($p = $res_p->fetch_assoc()) $payments[] = $p;
        $p_stmt->close();

        die(json_encode([
            'status' => 'success',
            'student' => $student,
            'summary' => [
                'total_billed' => $total_billed,
                'total_paid' => $total_paid,
                'total_discount' => $total_discount,
                'balance' => $total_billed - $total_paid
            ],
            'history' => $invoices,
            'payments' => $payments
        ]));
    }
    
    // --- RECORD EXPENSE (NEW) ---
    if ($action === 'add_expense') {
        $title = trim($_POST['title'] ?? '');
        $category = substr(strip_tags(trim($_POST['category'] ?? 'General')), 0, 100);
        $amount = floatval($_POST['amount'] ?? 0);
        $date = $_POST['expense_date'] ?? date('Y-m-d');
        
        // Validate Date Format
        $date_obj = DateTime::createFromFormat('Y-m-d', $date);
        if (!$date_obj || $date_obj->format('Y-m-d') !== $date) {
            die(json_encode(['status' => 'error', 'message' => 'Invalid expense date format']));
        }
        $desc = trim($_POST['description'] ?? '');

        if (empty($title) || $amount <= 0) {
            die(json_encode(['status' => 'error', 'message' => 'Valid Title and Amount required']));
        }
        if (strlen($title) > 255) {
            die(json_encode(['status' => 'error', 'message' => 'Expense title exceeds maximum length of 255 characters.']));
        }

        $stmt = $conn->prepare("INSERT INTO expenses (institution_id, session_id, title, category, amount, expense_date, description, added_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $user_id_ref = $_SESSION['user_id'];
        $stmt->bind_param("iissdssi", $institution_id, $active_session_id, $title, $category, $amount, $date, $desc, $user_id_ref);
            if ($stmt->execute()) {
                logAdminAction($conn, $institution_id, $_SESSION['email'], "EXPENSE_ADD", "Recorded expense: $title (Amount: $amount)");
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                die(json_encode(['status' => 'success', 'message' => 'Expense recorded successfully', 'new_csrf' => $_SESSION['csrf_token']]));
            } else {
                $err = (getenv('APP_ENV') === 'development') ? $conn->error : 'Internal server error';
                die(json_encode(['status' => 'error', 'message' => 'Failed to record expense: ' . $err]));
            }
    }

    // --- DELETE EXPENSE (NEW) ---
    if ($action === 'delete_expense') {
        $id = intval($_POST['id'] ?? 0);
        $get_exp = $conn->prepare("SELECT title FROM expenses WHERE id = ? AND institution_id = ?");
        $get_exp->bind_param("ii", $id, $institution_id);
        $get_exp->execute();
        $exp_title = $get_exp->get_result()->fetch_assoc()['title'] ?? 'Unknown';

        $stmt = $conn->prepare("DELETE FROM expenses WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $id, $institution_id);
        if ($stmt->execute()) {
            logAdminAction($conn, $institution_id, $_SESSION['email'], "EXPENSE_DELETE", "Deleted expense: $exp_title (ID: $id)");
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            die(json_encode(['status' => 'success', 'message' => 'Expense deleted', 'new_csrf' => $_SESSION['csrf_token']]));
        } else {
            die(json_encode(['status' => 'error', 'message' => 'Failed to delete expense']));
        }
    }

    // --- GET STAFF BASE SALARY (NEW) ---
    if ($action === 'get_staff_base_salary') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $stmt = $conn->prepare("SELECT base_salary FROM users WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $user_id, $institution_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        die(json_encode(['status' => 'success', 'salary' => $res['base_salary'] ?? 0]));
    }

    // --- RECORD SALARY (NEW) ---
    if ($action === 'record_salary') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $month = intval($_POST['month'] ?? 0);
        $year = intval($_POST['year'] ?? 0);
        
        if ($month < 1 || $month > 12) {
            die(json_encode(['status' => 'error', 'message' => 'Invalid month. Must be between 1 and 12.']));
        }
        if ($year < 2000 || $year > 2100) {
            die(json_encode(['status' => 'error', 'message' => 'Invalid year.']));
        }
        $net_salary = floatval($_POST['net_salary'] ?? 0);
        $remarks = trim($_POST['remarks'] ?? '');
        $pay_date = date('Y-m-d');

        if ($user_id <= 0 || $net_salary <= 0) {
            die(json_encode(['status' => 'error', 'message' => 'Valid Staff member and Salary amount required']));
        }

        // DUPLICATE CHECK: Prevent multiple payments for same month/year
        $dup = $conn->prepare("SELECT id FROM staff_payroll WHERE user_id = ? AND month = ? AND year = ? AND status = 'paid' AND institution_id = ?");
        $dup->bind_param("iiii", $user_id, $month, $year, $institution_id);
        $dup->execute();
        if ($dup->get_result()->num_rows > 0) {
            die(json_encode(['status' => 'error', 'message' => "A salary for this staff member has already been recorded for $month/$year."]));
        }

        $stmt = $conn->prepare("INSERT INTO staff_payroll (institution_id, user_id, month, year, net_salary, status, payment_date, remarks) VALUES (?, ?, ?, ?, ?, 'paid', ?, ?)");
        $stmt->bind_param("iiiidss", $institution_id, $user_id, $month, $year, $net_salary, $pay_date, $remarks);
        if ($stmt->execute()) {
            // Fetch name for log
            $get_name = $conn->prepare("SELECT name FROM users WHERE id = ?");
            $get_name->bind_param("i", $user_id);
            $get_name->execute();
            $staff_name = $get_name->get_result()->fetch_assoc()['name'] ?? 'Staff ID: '.$user_id;

            // Log Activity
            if (isset($securityHelper)) {
                $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], 'STAFF_PAYROLL', "Paid salary of $net_salary to $staff_name ($month/$year)");
            }
            logAdminAction($conn, $institution_id, $_SESSION['email'], "PAYROLL_RECORD", "Recorded salary of $net_salary for $staff_name ($month/$year)");

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            die(json_encode(['status' => 'success', 'message' => 'Salary payment recorded successfully', 'new_csrf' => $_SESSION['csrf_token']]));
        } else {
            die(json_encode(['status' => 'error', 'message' => 'Failed to record salary: ' . $conn->error]));
        }
    }

    // --- VOID SALARY (NEW) ---
    if ($action === 'void_salary') {
        $id = intval($_POST['id'] ?? 0);
        $stmt = $conn->prepare("UPDATE staff_payroll SET status = 'voided' WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $id, $institution_id);
        if ($stmt->execute()) {
            // Fetch name for log
            $get_staff = $conn->prepare("SELECT u.name, p.month, p.year FROM staff_payroll p JOIN users u ON p.user_id = u.id WHERE p.id = ?");
            $get_staff->bind_param("i", $id);
            $get_staff->execute();
            $staff_info = $get_staff->get_result()->fetch_assoc();
            $staff_name = $staff_info['name'] ?? 'Unknown Staff';
            $period = ($staff_info['month'] ?? '?') . '/' . ($staff_info['year'] ?? '?');

            if (isset($securityHelper)) {
                $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], 'STAFF_PAYROLL_VOID', "Voided payroll record ID: $id ($staff_name - $period)");
            }
            logAdminAction($conn, $institution_id, $_SESSION['email'], "PAYROLL_VOID", "Voided payroll record for $staff_name ($period)");
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            die(json_encode(['status' => 'success', 'message' => 'Payroll record voided', 'new_csrf' => $_SESSION['csrf_token']]));
        } else {
            die(json_encode(['status' => 'error', 'message' => 'Failed to void record']));
        }
    }

    // 1. SAVE STRUCTURE
    if ($action === 'save_structure') {
        $title = trim($_POST['title'] ?? '');
        $amount = floatval($_POST['amount'] ?? 0);
        $frequency = $_POST['frequency'] ?? 'monthly';
        $class_name = $_POST['class_name'] ?? null;
        
        $dt_parts = explode('_', $_POST['department_technology'] ?? '');
        $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
        
        if (empty($title) || strlen($title) > 255) {
            die(json_encode(['status' => 'error', 'message' => 'Fee title is required (max 255 chars)']));
        }
        if ($amount <= 0 || $amount > 10000000) {
            die(json_encode(['status' => 'error', 'message' => 'Amount must be between 0 and 10,000,000']));
        }
        if (!in_array($frequency, ['monthly', 'yearly', 'one_time'])) {
            die(json_encode(['status' => 'error', 'message' => 'Invalid frequency']));
        }
        
        $chk_stmt = $conn->prepare("SELECT id FROM fee_structures WHERE institution_id = ? AND title = ?");
        $chk_stmt->bind_param("is", $institution_id, $title);
        $chk_stmt->execute();
        if ($chk_stmt->get_result()->num_rows > 0) {
            die(json_encode(['status' => 'error', 'message' => "A Fee Category with the title '$title' already exists. Every payment structure must have a unique title for clarity."]));
        }
        $chk_stmt->close();
        
        $stmt = $conn->prepare("INSERT INTO fee_structures (institution_id, title, amount, frequency, class_name, department_id, technology_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isdssii", $institution_id, $title, $amount, $frequency, $class_name, $dept_id, $tech_id);
        
        if ($stmt->execute()) {
            logAdminAction($conn, $institution_id, $_SESSION['email'], "FEE_STRUCTURE_SAVE", "Saved fee structure: $title (Amount: $amount, Freq: $frequency)");
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            echo json_encode(['status' => 'success', 'message' => 'Fee structure saved successfully', 'new_csrf' => $_SESSION['csrf_token']]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $stmt->error]);
        }
        exit;
    }

    // 1b. UPDATE STRUCTURE (Edit existing fee type)
    if ($action === 'update_structure') {
        $id          = intval($_POST['id'] ?? 0);
        $title       = trim($_POST['title'] ?? '');
        $amount      = floatval($_POST['amount'] ?? 0);
        $frequency   = $_POST['frequency'] ?? 'monthly';
        $category    = trim($_POST['category'] ?? 'General');
        $description = trim($_POST['description'] ?? '');
        $class_name  = $_POST['class_name'] ?? null;

        $dt_parts = explode('_', $_POST['department_technology'] ?? '');
        $dept_id  = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $tech_id  = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

        if ($id <= 0) die(json_encode(['status' => 'error', 'message' => 'Invalid structure ID']));
        if (empty($title) || strlen($title) > 255) die(json_encode(['status' => 'error', 'message' => 'Fee title is required (max 255 chars)']));
        if ($amount <= 0 || $amount > 10000000) die(json_encode(['status' => 'error', 'message' => 'Amount must be between 0 and 10,000,000']));
        if (!in_array($frequency, ['monthly', 'yearly', 'one_time'])) die(json_encode(['status' => 'error', 'message' => 'Invalid frequency']));

        // Unique title check (exclude self)
        $chk = $conn->prepare("SELECT id FROM fee_structures WHERE institution_id = ? AND title = ? AND id != ?");
        $chk->bind_param("isi", $institution_id, $title, $id);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) die(json_encode(['status' => 'error', 'message' => "Another fee structure with title '$title' already exists."]));
        $chk->close();

        $stmt = $conn->prepare("UPDATE fee_structures SET title=?, amount=?, frequency=?, class_name=?, department_id=?, technology_id=?, category=?, description=? WHERE id=? AND institution_id=?");
        $stmt->bind_param("sdssiissii", $title, $amount, $frequency, $class_name, $dept_id, $tech_id, $category, $description, $id, $institution_id);

        if ($stmt->execute()) {
            logAdminAction($conn, $institution_id, $_SESSION['email'], "FEE_STRUCTURE_UPDATE", "Updated fee structure ID $id: $title (Amount: $amount, Freq: $frequency)");
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            echo json_encode(['status' => 'success', 'message' => 'Fee structure updated successfully', 'new_csrf' => $_SESSION['csrf_token']]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $stmt->error]);
        }
        exit;
    }

    // 1c. SAVE FEE PLAN (Create or Update)
    if ($action === 'save_plan') {
        $plan_id         = intval($_POST['plan_id'] ?? 0);
        $name            = trim($_POST['name'] ?? '');
        $plan_type       = $_POST['plan_type'] ?? 'custom';
        $description     = trim($_POST['description'] ?? '');
        $applies_class   = trim($_POST['applies_to_class'] ?? '') ?: null;
        $plan_session_id = !empty($_POST['plan_session_id']) ? intval($_POST['plan_session_id']) : null;

        $dt_parts = explode('_', $_POST['department_technology'] ?? '');
        $dept_id  = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $tech_id  = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

        $valid_types = ['admission', 'tuition', 'monthly', 'scholarship', 'supplementary', 'custom'];
        if (empty($name) || strlen($name) > 255) die(json_encode(['status' => 'error', 'message' => 'Plan name is required (max 255 chars)']));
        if (!in_array($plan_type, $valid_types))   die(json_encode(['status' => 'error', 'message' => 'Invalid plan type']));

        $item_labels    = $_POST['item_label']     ?? [];
        $item_amounts   = $_POST['item_amount']    ?? [];
        $item_notes     = $_POST['item_notes']     ?? [];
        $item_mandatory = $_POST['item_mandatory'] ?? [];

        if (empty($item_labels)) die(json_encode(['status' => 'error', 'message' => 'Please add at least one fee item to this plan.']));

        $conn->begin_transaction();
        try {
            if ($plan_id > 0) {
                $chk = $conn->prepare("SELECT id FROM fee_plans WHERE id = ? AND institution_id = ?");
                $chk->bind_param("ii", $plan_id, $institution_id);
                $chk->execute();
                if ($chk->get_result()->num_rows === 0) throw new Exception("Fee plan not found or access denied.");
                $chk->close();

                $upd = $conn->prepare("UPDATE fee_plans SET name=?, plan_type=?, description=?, applies_to_class=?, department_id=?, technology_id=?, session_id=? WHERE id=? AND institution_id=?");
                $upd->bind_param("ssssiiiii", $name, $plan_type, $description, $applies_class, $dept_id, $tech_id, $plan_session_id, $plan_id, $institution_id);
                $upd->execute(); $upd->close();

                $del = $conn->prepare("DELETE FROM fee_plan_items WHERE plan_id = ?");
                $del->bind_param("i", $plan_id); $del->execute(); $del->close();
                $log_action = "FEE_PLAN_UPDATE"; $log_msg = "Updated fee plan: $name (ID: $plan_id)";
            } else {
                $ins = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, description, applies_to_class, department_id, technology_id, session_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->bind_param("issssiii", $institution_id, $name, $plan_type, $description, $applies_class, $dept_id, $tech_id, $plan_session_id);
                $ins->execute();
                $plan_id = $conn->insert_id;
                $ins->close();
                $log_action = "FEE_PLAN_CREATE"; $log_msg = "Created fee plan: $name (ID: $plan_id)";
            }

            $ins_item   = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, notes, is_mandatory, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
            $valid_items = 0;
            foreach ($item_labels as $i => $label) {
                $label = trim($label);
                if (empty($label)) continue;
                $amt  = floatval($item_amounts[$i] ?? 0);
                $note = trim($item_notes[$i] ?? '');
                $mand = isset($item_mandatory[$i]) ? 1 : 0;
                $ins_item->bind_param("isdsii", $plan_id, $label, $amt, $note, $mand, $i);
                $ins_item->execute();
                $valid_items++;
            }
            $ins_item->close();
            if ($valid_items === 0) throw new Exception("No valid fee items were provided.");

            $conn->commit();
            logAdminAction($conn, $institution_id, $_SESSION['email'], $log_action, $log_msg . " | Items: $valid_items");
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            echo json_encode(['status' => 'success', 'message' => 'Fee plan saved successfully', 'new_csrf' => $_SESSION['csrf_token']]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // 1d. DELETE FEE PLAN
    if ($action === 'delete_plan') {
        $id = intval($_POST['id'] ?? 0);
        $get = $conn->prepare("SELECT name FROM fee_plans WHERE id = ? AND institution_id = ?");
        $get->bind_param("ii", $id, $institution_id);
        $get->execute();
        $plan_name = $get->get_result()->fetch_assoc()['name'] ?? 'Unknown';
        $get->close();

        $stmt = $conn->prepare("DELETE FROM fee_plans WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $id, $institution_id);
        if ($stmt->execute()) {
            logAdminAction($conn, $institution_id, $_SESSION['email'], "FEE_PLAN_DELETE", "Deleted fee plan: $plan_name (ID: $id)");
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            echo json_encode(['status' => 'success', 'new_csrf' => $_SESSION['csrf_token']]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Failed to delete fee plan']);
        }
        exit;
    }

    // 1e. GET PLAN DETAILS (for edit modal population)
    if ($action === 'get_plan_details') {
        $id = intval($_POST['id'] ?? 0);
        $ps = $conn->prepare("SELECT fp.*, d.name as dept_name, t.name as tech_name FROM fee_plans fp LEFT JOIN departments d ON fp.department_id = d.id LEFT JOIN technologies t ON fp.technology_id = t.id WHERE fp.id = ? AND fp.institution_id = ?");
        $ps->bind_param("ii", $id, $institution_id);
        $ps->execute();
        $plan = $ps->get_result()->fetch_assoc();
        if (!$plan) die(json_encode(['status' => 'error', 'message' => 'Plan not found']));

        $is = $conn->prepare("SELECT * FROM fee_plan_items WHERE plan_id = ? ORDER BY sort_order ASC");
        $is->bind_param("i", $id); $is->execute();
        $items = []; $r = $is->get_result();
        while ($row = $r->fetch_assoc()) $items[] = $row;
        die(json_encode(['status' => 'success', 'plan' => $plan, 'items' => $items]));
    }

    // 1f. TOGGLE STRUCTURE ACTIVE STATE
    if ($action === 'toggle_structure') {
        $id = intval($_POST['id'] ?? 0);
        $stmt = $conn->prepare("UPDATE fee_structures SET is_active = 1 - is_active WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $id, $institution_id);
        if ($stmt->execute()) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            echo json_encode(['status' => 'success', 'new_csrf' => $_SESSION['csrf_token']]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Failed to toggle status']);
        }
        exit;
    }

    // 2. CREATE INVOICE (Manual Single Invoice)
    if ($action === 'create_invoice') {
        $student_id = filter_var($_POST['student_id'] ?? 0, FILTER_VALIDATE_INT);
        $title = trim($_POST['title'] ?? '');
        $amount = floatval($_POST['amount'] ?? 0);
        $due_date = $_POST['due_date'] ?? date('Y-m-d');
        
        if ($student_id === false || $student_id <= 0) {
            die(json_encode(['status' => 'error', 'message' => 'Please select a valid student']));
        }

        // Verify student belongs to institution
        $verify_stmt = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ?");
        $verify_stmt->bind_param("ii", $student_id, $institution_id);
        $verify_stmt->execute();
        if ($verify_stmt->get_result()->num_rows === 0) {
            die(json_encode(['status' => 'error', 'message' => 'Invalid student selected']));
        }
        $verify_stmt->close();

        // Handle Dynamic Fee Plan Population (If provided)
        $fee_plan_id = filter_var($_POST['fee_plan_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($fee_plan_id > 0) {
            $p_stmt = $conn->prepare("SELECT name, total_amount FROM fee_plans WHERE id = ? AND institution_id = ?");
            $p_stmt->bind_param("ii", $fee_plan_id, $institution_id);
            $p_stmt->execute();
            $plan_data = $p_stmt->get_result()->fetch_assoc();
            $p_stmt->close();
            if ($plan_data) {
                if (empty($title)) $title = $plan_data['name'];
                if ($amount <= 0) $amount = floatval($plan_data['total_amount']);
            }
        }
        
        if (empty($title) || strlen($title) > 255) {
            die(json_encode(['status' => 'error', 'message' => 'Invoice title is required (max 255 chars)']));
        }
        if ($amount <= 0 || $amount > 10000000) {
            die(json_encode(['status' => 'error', 'message' => 'Amount must be between 0 and 10,000,000']));
        }

        // Validate Date
        $date_obj = DateTime::createFromFormat('Y-m-d', $due_date);
        if (!$date_obj || $date_obj->format('Y-m-d') !== $due_date) {
            die(json_encode(['status' => 'error', 'message' => 'Invalid due date format']));
        }
        
        $now = new DateTime('now', $inst_tz);
        $consumer_number = $now->format('ym') . str_pad($student_id, 6, '0', STR_PAD_LEFT) . bin2hex(random_bytes(3));
        $token = bin2hex(random_bytes(32)); // New Secure Token

        $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, title, due_date, total_amount, status, paid_amount, consumer_number, token, email_sent) VALUES (?, ?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?, 1)");
        $stmt->bind_param("iiiissdss", $institution_id, $active_session_id, $student_id, $fee_plan_id, $title, $due_date, $amount, $consumer_number, $token);
        
        
        try {
            if ($stmt->execute()) {
                 $new_invoice_id = $conn->insert_id;
                 
                  // Fetch student name for log
                  $get_sname = $conn->prepare("SELECT name FROM students WHERE id = ?");
                  $get_sname->bind_param("i", $student_id);
                  $get_sname->execute();
                  $s_name = $get_sname->get_result()->fetch_assoc()['name'] ?? 'Unknown Student';

                  $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], 'Invoice Creation', "Created single invoice #$new_invoice_id for student: $s_name (ID: $student_id). Amount: $amount");
                  logAdminAction($conn, $institution_id, $_SESSION['email'], "INVOICE_CREATE", "Created invoice #$new_invoice_id for $s_name (Student ID: $student_id) (Amount: $amount)");

                 $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                 // Send email notification to student (non-blocking)
                  $e_row = null;
                  // 1. Email Alert (Independent)
                  try {
                       $e_stmt = $conn->prepare("SELECT s.id, s.name, s.parent_phone, s.class_name, s.section, COALESCE(u.email, s.email) as email FROM students s LEFT JOIN users u ON (s.username = u.username OR s.roll_no = u.username) WHERE s.id = ? AND s.institution_id = ?");
                       $e_stmt->bind_param("ii", $student_id, $institution_id);
                       $e_stmt->execute();
                       $e_row = $e_stmt->get_result()->fetch_assoc();
                       $e_stmt->close();

                       if ($e_row && !empty($e_row['email'])) {
                           EmailService::sendFeeInvoice($e_row['email'], $e_row['name'], $title, $amount, $due_date, $new_invoice_id, $institution['institution_name'] ?? 'Your Institution');
                       }
                  } catch (Exception $e) { 
                       error_log("Fee Invoice Email failed for student $student_id: " . $e->getMessage()); 
                  }

                  // 2. SMS Alert (Independent)
                  try {
                      if ($e_row && !empty($sms_settings['enable_sms']) && ($sms_settings['enable_sms_fees'] ?? 1) && !empty($e_row['parent_phone'])) {
                          $template = $sms_settings['sms_template_fees'] ?? '';
                          if (!empty(trim($template))) {
                              $s_class = ($e_row['class_name'] ?? '') . (!empty($e_row['section']) ? ' ('.$e_row['section'].')' : '');
                              $sms_body = str_ireplace(
                                  ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Title]', '[Amount]', '[Month]', '[Time]', '[Date]'], 
                                  [$e_row['name'], $s_class, $e_row['roll_no'] ?? '', $title, $amount, date('F', strtotime($due_date)), date('h:i A'), date('d M Y')], 
                                  $template
                              );
                              $sms_body = strip_tags($sms_body);
                              enqueueSMS($conn, $institution_id, $student_id, $e_row['parent_phone'], $sms_body, ($sms_settings['messaging_mode'] ?? 'sms'), 'finance');
                          }
                      }
                  } catch (Exception $e) {
                      error_log("Fee Invoice SMS failed for student $student_id: " . $e->getMessage());
                  }
                $emails_disabled = (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false') || (isset($_ENV['SMTP_FINANCE']) && $_ENV['SMTP_FINANCE'] === 'false');
                echo json_encode(['status' => 'success', 'message' => 'Invoice created successfully', 'new_csrf' => $_SESSION['csrf_token'], 'sms_queued' => (!empty($sms_settings['enable_sms']) && ($sms_settings['enable_sms_fees'] ?? 1) && !empty($e_row['parent_phone'])), 'emails_disabled' => $emails_disabled]);
            } else {
                 throw new Exception($stmt->error, $conn->errno);
            }
        } catch (mysqli_sql_exception | Exception $e) {
            if ($e->getCode() === 1062 || strpos($e->getMessage(), 'Duplicate entry') !== false) {
                echo json_encode(['status' => 'error', 'message' => 'Duplicate Entry: This student already has an invoice with this title and due date.']);
            } else {
                error_log("SQL Error [create_invoice]: " . $e->getMessage());
                echo json_encode(['status' => 'error', 'message' => 'Database error: ' . (getenv('APP_ENV') === 'development' ? $e->getMessage() : 'Please try again.')]);
            }
        }
        $stmt->close();
        exit;
    }
    
    // 3. RECORD PAYMENT
    if ($action === 'record_payment') {
        $invoice_id = filter_var($_POST['invoice_id'] ?? 0, FILTER_VALIDATE_INT);
        $amount = floatval($_POST['amount'] ?? 0);
        $method = $_POST['method'] ?? 'cash';
        
        // whitelisting payment methods
        $allowed_methods = ['cash', 'bank', 'online', 'cheque', 'bank_transfer', 'other'];
        if (!in_array($method, $allowed_methods)) {
            die(json_encode(['status' => 'error', 'message' => 'Invalid payment method selected.']));
        }
        
        if ($invoice_id === false || $invoice_id <= 0) {
            die(json_encode(['status' => 'error', 'message' => 'Invalid invoice ID']));
        }
        if ($amount <= 0 || $amount > 10000000) {
            die(json_encode(['status' => 'error', 'message' => 'Payment amount must be valid (0 - 10M)']));
        }
        
        // Start transaction before the lock query to ensure atomic operation
        $conn->begin_transaction();
        try {
            // Fetch invoice details with institution verification and lock for update
            $inv_stmt = $conn->prepare("SELECT i.total_amount, i.paid_amount, i.title, i.student_id, s.name as student_name, COALESCE(u.email, s.email) as student_email 
                                        FROM fee_invoices i 
                                        JOIN students s ON i.student_id = s.id 
                                        LEFT JOIN users u ON (s.username = u.username OR s.roll_no = u.username) 
                                        WHERE i.id = ? AND i.institution_id = ? FOR UPDATE");
            $inv_stmt->bind_param("ii", $invoice_id, $institution_id);
            $inv_stmt->execute();
            $inv_result = $inv_stmt->get_result();
            
            if ($inv_result->num_rows === 0) {
                $conn->rollback();
                die(json_encode(['status' => 'error', 'message' => 'Invoice not found or access denied']));
            }
            
            $invoice = $inv_result->fetch_assoc();
            $inv_stmt->close();
            
            $inv_meta = $invoice;
            $outstanding = round((float)$invoice['total_amount'] - (float)$invoice['paid_amount'], 2);
            
            if ($amount > $outstanding) {
                $conn->rollback();
                die(json_encode(['status' => 'error', 'message' => 'Payment amount exceeds outstanding balance']));
            }
            
            $new_paid = (float)$invoice['paid_amount'] + $amount;
            $new_status = ($new_paid >= $invoice['total_amount']) ? 'paid' : (($new_paid > 0) ? 'partial' : 'unpaid');

            $upd_stmt = $conn->prepare("UPDATE fee_invoices SET paid_amount = ?, status = ? WHERE id = ? AND institution_id = ?");
            $upd_stmt->bind_param("dsii", $new_paid, $new_status, $invoice_id, $institution_id);
            $upd_stmt->execute();
            
            // NEW: Record Historical Payment
            $pay_stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $recorded_by = $_SESSION['user_id'] ?? 0;
            $pay_stmt->bind_param("iiiidsi", $institution_id, $active_session_id, $invoice_id, $inv_meta['student_id'], $amount, $method, $recorded_by);
            $pay_stmt->execute();
            $pay_stmt->close();

            // Record Audit Trail
            $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], 'Fee Payment', "Recorded payment of $amount for invoice #$invoice_id (Student: " . $inv_meta['student_name'] . ")");
            logAdminAction($conn, $institution_id, $_SESSION['email'], "FEE_PAYMENT_RECORD", "Recorded payment of $amount for invoice #$invoice_id (Student: " . $inv_meta['student_name'] . ")");

            $conn->commit();
            
            // Send payment confirmation email + SMS AFTER successful commit (Issue 11)
            try {
                // Fetch SMS settings inside the action for consistency
                $s_set_stmt = $conn->prepare("SELECT enable_sms, messaging_mode FROM global_attendance_settings WHERE institution_id = ?");
                $s_set_stmt->bind_param("i", $institution_id);
                $s_set_stmt->execute();
                $local_sms_settings = $s_set_stmt->get_result()->fetch_assoc();
                $s_set_stmt->close();

                if (!empty($inv_meta['student_email'])) {
                    EmailService::sendPaymentConfirmation($inv_meta['student_email'], $inv_meta['student_name'], $inv_meta['title'], $amount, $new_status, $invoice_id, $institution['institution_name'] ?? 'Your Institution');
                }
                
                $s_id = $inv_meta['student_id'] ?? null;
                if ($s_id && !empty($local_sms_settings['enable_sms'])) {
                    $s_stmt = $conn->prepare("SELECT parent_phone FROM students WHERE id = ?");
                    $s_stmt->bind_param("i", $s_id); $s_stmt->execute(); 
                    $s_phone = $s_stmt->get_result()->fetch_assoc()['parent_phone'] ?? null; $s_stmt->close();

                    if (!empty($s_phone)) {
                        $inst_name = $institution['institution_name'] ?? 'Institution';
                        $curr_date = (new DateTime('now', $inst_tz))->format('d-M-Y h:i A');
                        $sms_body = "Receipt from $inst_name\n" . 
                                    "Date: $curr_date\n" .
                                    "Student: " . ($inv_meta['student_name'] ?? 'Student') . "\n" .
                                    "Voucher#: $invoice_id\n" .
                                    "Paid: " . (defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR') . " $amount\n" .
                                    "Total Billed: " . (defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR') . " " . $inv_meta['total_amount'] . "\n" .
                                    "Remaining: " . (defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR') . " " . ($inv_meta['total_amount'] - $new_paid) . "\n" .
                                    "Status: " . strtoupper($new_status) . "\n" . 
                                    "Thank you!";
                        
                        $sms_body = strip_tags($sms_body);
                        enqueueSMS($conn, $institution_id, $s_id, $s_phone, $sms_body, ($local_sms_settings['messaging_mode'] ?? 'sms'), 'finance');
                    }
                }
            } catch (Exception $alertEx) { 
                error_log('Payment confirmation alert failed: ' . $alertEx->getMessage()); 
            }

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            echo json_encode(['status' => 'success', 'message' => 'Payment recorded successfully', 'new_csrf' => $_SESSION['csrf_token']]);
        } catch (Exception $e) {
            if ($conn instanceof mysqli) $conn->rollback();
            error_log("Payment Error: " . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Error recording payment. Please try again.']);
        }
        exit;
    }

    // === VOID PAYMENT (NEW FEATURE) ===
    if ($action === 'void_payment') {
        $payment_id = intval($_POST['payment_id']);
        
        $conn->begin_transaction();
        try {
            // Fetch payment details and lock for update (including institution_id in query for better security)
            $p_stmt = $conn->prepare("SELECT amount, invoice_id, institution_id, status FROM fee_payments WHERE id = ? AND institution_id = ? FOR UPDATE");
            $p_stmt->bind_param("ii", $payment_id, $institution_id);
            $p_stmt->execute();
            $payment_res = $p_stmt->get_result();
            $payment = $payment_res->fetch_assoc();
            
            if (!$payment) {
                throw new Exception("Payment not found or access denied.");
            }
            if ($payment['status'] === 'voided') {
                throw new Exception("This payment is already voided.");
            }
            
            $amount = (float)$payment['amount'];
            $invoice_id = $payment['invoice_id'];
            
            // Get invoice details and lock
            $i_stmt = $conn->prepare("SELECT total_amount, paid_amount FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
            $i_stmt->bind_param("ii", $invoice_id, $institution_id);
            $i_stmt->execute();
            $invoice = $i_stmt->get_result()->fetch_assoc();
            
            if (!$invoice) throw new Exception("Associated invoice not found.");
            
            $new_paid = max(0, (float)$invoice['paid_amount'] - $amount);
            $new_status = ($new_paid >= $invoice['total_amount']) ? 'paid' : (($new_paid > 0) ? 'partial' : 'unpaid');
            
            // 1. Update Invoice
            $upd_i = $conn->prepare("UPDATE fee_invoices SET paid_amount = ?, status = ? WHERE id = ? AND institution_id = ?");
            $upd_i->bind_param("dsii", $new_paid, $new_status, $invoice_id, $institution_id);
            $upd_i->execute();
            
            // 2. Update Payment Status
            $upd_p = $conn->prepare("UPDATE fee_payments SET status = 'voided' WHERE id = ?");
            $upd_p->bind_param("i", $payment_id);
            $upd_p->execute();
            
            // Fetch student name for log
            $get_meta = $conn->prepare("SELECT s.name FROM fee_invoices i JOIN students s ON i.student_id = s.id WHERE i.id = ? AND i.institution_id = ?");
            $get_meta->bind_param("ii", $invoice_id, $institution_id);
            $get_meta->execute();
            $inv_meta = $get_meta->get_result()->fetch_assoc();
            $s_name = $inv_meta['name'] ?? 'Unknown Student';

            // Record Audit Trail
            $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], 'Void Payment', "Voided payment ID $payment_id of amount $amount for invoice #$invoice_id (Student: $s_name)");
            logAdminAction($conn, $institution_id, $_SESSION['email'], "FEE_PAYMENT_VOID", "Voided payment ID $payment_id of amount $amount for invoice #$invoice_id (Student: $s_name)");
            
            $conn->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Rotate token
            echo json_encode(['status' => 'success', 'message' => 'Payment voided and balance adjusted successfully.', 'new_csrf' => $_SESSION['csrf_token']]);
        } catch (Exception $e) {
             if ($conn instanceof mysqli) $conn->rollback();
             echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // === APPLY LATE FEES ENGINE (NEW) ===
    if ($action === 'apply_late_fees') {
        // Concurrency Control: Prevent race conditions if two admins run this at the exact same moment
        $lock_name = "late_fee_engine_" . $institution_id;
        $lock_stmt = $conn->prepare("SELECT GET_LOCK(?, 10)");
        $lock_stmt->bind_param("s", $lock_name);
        $lock_stmt->execute();
        $lock_res = $lock_stmt->get_result()->fetch_row();
        if (!$lock_res || $lock_res[0] != 1) {
             die(json_encode(['status' => 'error', 'message' => 'The Late Fee Engine is currently being run by another administrator. Please try again in a few seconds.']));
        }

        try {
            // 1. Fetch Late Fee Settings
            $s_stmt = $conn->prepare("SELECT late_fee_type, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
            $s_stmt->bind_param("i", $institution_id);
            $s_stmt->execute();
            $settings = $s_stmt->get_result()->fetch_assoc();
            $s_stmt->close();

            if (!$settings || $settings['late_fee_value'] <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'Late fee configuration not found or set to zero. Please configure it in Finance Settings.']);
                exit; // The finally block handles lock release
            }

            $grace_days = intval($settings['late_fee_grace_days']);
            $fee_type = $settings['late_fee_type'];
            $fee_val = floatval($settings['late_fee_value']);

            // 2. Find eligible invoices (unpaid/partial, past due + grace, not yet applied)
            $curr_date = (new DateTime('now', $inst_tz))->format('Y-m-d');
            $query = "SELECT id, total_amount, paid_amount FROM fee_invoices 
                      WHERE institution_id = ? AND (session_id = ? OR ? = -1) 
                      AND status != 'paid' AND late_fee_applied = 0 
                      AND DATE_ADD(due_date, INTERVAL ? DAY) < ?";
            
            $inv_stmt = $conn->prepare($query);
            $inv_stmt->bind_param("iiiis", $institution_id, $active_session_id, $active_session_id, $grace_days, $curr_date);
            $inv_stmt->execute();
            $result = $inv_stmt->get_result();
            
            $applied_count = 0;
            $conn->begin_transaction();
            
            // FIX #11: Prepared statement pulled OUTSIDE the loop for performance
            $upd = $conn->prepare("UPDATE fee_invoices SET total_amount = ?, late_fee_applied = 1, late_fee_amount = ?, status = 'overdue' WHERE id = ?");
            
            while ($inv = $result->fetch_assoc()) {
                $calc_fee = ($fee_type === 'fixed') ? $fee_val : ($inv['total_amount'] * ($fee_val / 100));
                
                $new_total = round($inv['total_amount'] + $calc_fee, 2);
                
                $upd->bind_param("ddi", $new_total, $calc_fee, $inv['id']);
                $upd->execute();
                
                // Optional: Log Audit Trail for each application or just one summary
                $applied_count++;
            }
            $upd->close();
            
            $conn->commit();
            
            if ($applied_count > 0) {
                $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], 'Late Fee Engine', "Automatically applied late fees to $applied_count invoices.");
                logAdminAction($conn, $institution_id, $_SESSION['email'], "LATE_FEE_ENGINE", "Automatically applied late fees to $applied_count invoices.");
            }
            
            echo json_encode(['status' => 'success', 'message' => "Late Fee Engine completed: $applied_count invoices updated."]);
        } catch (Exception $e) {
            if ($conn instanceof mysqli) $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Late Fee Engine error: ' . $e->getMessage()]);
        } finally {
            if (isset($lock_name)) {
                $rel_stmt = $conn->prepare("SELECT RELEASE_LOCK(?)");
                $rel_stmt->bind_param("s", $lock_name);
                $rel_stmt->execute();
                $rel_stmt->close();
            }
        }
        exit;
    }

    // === RESEND INVOICE EMAIL ===
    if ($action === 'resend_invoice_email') {
        $id = intval($_POST['id']);
        $stmt = $conn->prepare("SELECT fi.title, fi.total_amount, fi.paid_amount, fi.status, fi.due_date, s.name, s.roll_no, COALESCE(u.email, s.email) as email 
                                FROM fee_invoices fi 
                                JOIN students s ON fi.student_id = s.id 
                                LEFT JOIN users u ON (s.username = u.username OR s.roll_no = u.username) 
                                WHERE fi.id = ? AND fi.institution_id = ?");
        $stmt->bind_param("ii", $id, $institution_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        // Rate Limiting (DoS/Spam protection)
        if (isset($rateLimiter)) {
            $allowed = $rateLimiter->check('resend_notif_' . $id . '_' . $_SESSION['user_id'], 'resend_notification', 3, 60);
            if (!$allowed) {
                die(json_encode(['status' => 'error', 'message' => 'Too many resend requests. Please wait a minute.']));
            }
        }

        if (!$row) die(json_encode(['status' => 'error', 'message' => 'Invoice not found']));
        if (empty($row['email'])) die(json_encode(['status' => 'error', 'message' => 'Student has no registered email address in their profile']));
        
        try {
            if ($row['status'] === 'paid' || $row['status'] === 'partial') {
                $res = EmailService::sendPaymentConfirmation($row['email'], $row['name'], $row['title'], $row['paid_amount'], $row['status'], $id, $institution['institution_name'] ?? 'Your Institution');
            } else {
                $res = EmailService::sendFeeInvoice($row['email'], $row['name'], $row['title'], $row['total_amount'], $row['due_date'], $id, $institution['institution_name'] ?? 'Your Institution', $row['roll_no'] ?? 'N/A');
            }
            if ($res) {
                echo json_encode(['status' => 'success', 'message' => 'Email sent successfully to ' . $row['email']]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'SMTP server rejected the email. Please check your SMTP configuration.']);
            }
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Email error: ' . $e->getMessage()]);
        }
        exit;
    }

    // === RESEND INVOICE SMS ===
    if ($action === 'resend_invoice_sms') {
        $id = intval($_POST['id']);
        $stmt = $conn->prepare("SELECT fi.title, fi.total_amount, fi.paid_amount, fi.status, fi.due_date, s.id as student_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section 
                                FROM fee_invoices fi 
                                JOIN students s ON fi.student_id = s.id 
                                WHERE fi.id = ? AND fi.institution_id = ?");
        $stmt->bind_param("ii", $id, $institution_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        // Rate Limiting (DoS/Spam protection)
        // Rate Limiting (DoS/Spam protection)
        if (isset($rateLimiter)) {
            $allowed = $rateLimiter->check('resend_notif_' . $id . '_' . $_SESSION['user_id'], 'resend_notification', 3, 60);
            if (!$allowed) {
                die(json_encode(['status' => 'error', 'message' => 'Too many resend requests. Please wait a minute.']));
            }
        }

        if (!$row) die(json_encode(['status' => 'error', 'message' => 'Invoice not found']));
        if (empty($row['parent_phone'])) die(json_encode(['status' => 'error', 'message' => 'Student has no registered parent phone number in their profile']));
        
        if (empty($sms_settings['enable_sms'])) {
            die(json_encode(['status' => 'error', 'message' => 'SMS service is currently disabled in settings.']));
        }

        try {
            if ($row['status'] === 'paid' || $row['status'] === 'partial') {
                $inst_name = $institution['institution_name'] ?? 'Institution';
                $curr_date = (new DateTime('now', $inst_tz))->format('d-M-Y h:i A');
                $sms_body = "Receipt from $inst_name\n" . 
                            "Date: $curr_date\n" .
                            "Student: " . ($row['name'] ?? 'Student') . "\n" .
                            "Voucher#: $id\n" .
                            "Paid: " . (defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR') . " " . $row['paid_amount'] . "\n" .
                            "Total Billed: " . (defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR') . " " . $row['total_amount'] . "\n" .
                            "Remaining: " . (defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR') . " " . ($row['total_amount'] - $row['paid_amount']) . "\n" .
                            "Status: " . strtoupper($row['status']) . "\n" . 
                            "Thank you!";
                $sms_body = strip_tags($sms_body);
            } else {
                $template = $sms_settings['sms_template_fees'] ?? '';
                if (empty(trim($template))) {
                    throw new Exception("SMS Template for Fees is not configured in Settings.");
                }

                $s_class = ($row['class_name'] ?? '') . (!empty($row['section']) ? ' ('.$row['section'].')' : '');
                $sms_body = str_ireplace(
                    ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Title]', '[Amount]', '[Month]', '[Time]', '[Date]'], 
                    [$row['name'], $s_class, $row['roll_no'] ?? '', $row['title'], $row['total_amount'], date('F', strtotime($row['due_date'])), date('h:i A'), date('d M Y')], 
                    $template
                );
                $sms_body = strip_tags($sms_body);
            }
            
            $res = enqueueSMS($conn, $institution_id, $row['student_id'], $row['parent_phone'], $sms_body, ($sms_settings['messaging_mode'] ?? 'sms'), 'finance');
            
            if ($res) {
                echo json_encode(['status' => 'success', 'message' => 'SMS notification queued successfully for ' . $row['parent_phone']]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Failed to queue SMS. Please check system logs.']);
            }
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'SMS error: ' . $e->getMessage()]);
        }
        exit;
    }
    
        if ($action === 'save_settings') {
        $merchant_prefix = trim($_POST['m_pref_secure'] ?? '');
        $api_key = trim($_POST['m_key_secure'] ?? '');
        $bank_name = trim($_POST['bank_name'] ?? '');
        $account_title = trim($_POST['account_title'] ?? '');
        $account_number = trim($_POST['account_number'] ?? '');
        $challan_inst = trim($_POST['challan_notes'] ?? '');
        
        if (strlen($merchant_prefix) > 100 || strlen($api_key) > 255 || strlen($bank_name) > 150) {
            die(json_encode(['status' => 'error', 'message' => 'Settings values exceed maximum allowed length.']));
        }
        
        $encrypted_api_key = null;
        if (!empty($api_key)) {
            if (!defined('APP_ENCRYPTION_KEY')) {
                 die(json_encode(['status' => 'error', 'message' => 'System encryption key missing. Contact administrator.']));
            }
            $encryption_key = hash('sha256', APP_ENCRYPTION_KEY . $institution_id, true);
            $iv = random_bytes(16);
            $encrypted = openssl_encrypt($api_key, 'AES-256-CBC', $encryption_key, 0, $iv);
            $encrypted_api_key = base64_encode($iv . $encrypted);
        }
        
        $voucher_logo_path = null;
        if (isset($_FILES['voucher_logo']) && $_FILES['voucher_logo']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['voucher_logo'];
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $max_size = 2 * 1024 * 1024; // 2MB
            
            // 1. Check MIME type (Server Side)
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            if (!in_array($mime_type, $allowed_types)) {
                die(json_encode(['status' => 'error', 'message' => 'Invalid file type. Only JPG, PNG, GIF, and WebP images are allowed']));
            }

            // 2. Check Real Image Dimensions (Anti-bomb)
            $img_size = getimagesize($file['tmp_name']);
            if ($img_size === false || $img_size[0] > 5000 || $img_size[1] > 5000) {
                 die(json_encode(['status' => 'error', 'message' => 'Invalid image or dimensions too large (max 5000x5000).']));
            }
            
            if ($file['size'] > $max_size) {
                die(json_encode(['status' => 'error', 'message' => 'File too large. Maximum size is 2MB']));
            }
            
            // 3. Extension Whitelist
            $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, $allowed_exts)) {
                die(json_encode(['status' => 'error', 'message' => 'Invalid file extension.']));
            }
            
            $safe_filename = 'voucher_logo_' . intval($institution_id) . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
            $upload_dir = '../uploads/voucher_logos/';
            
            // Create directory if it doesn't exist
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            $destination = $upload_dir . $safe_filename;
 
            if (!empty($institution['voucher_logo_url'])) {
                $old_file = '../' . $institution['voucher_logo_url'];
                $real_old = realpath($old_file);
                $real_upload_dir = realpath($upload_dir);
                
                if ($real_old && $real_upload_dir && strpos($real_old, $real_upload_dir) === 0 && file_exists($real_old)) {
                     @unlink($real_old); // nosemgrep
                }
            }
            
            if (move_uploaded_file($file['tmp_name'], $destination)) {
                $voucher_logo_path = 'uploads/voucher_logos/' . $safe_filename;
            } else {
                die(json_encode(['status' => 'error', 'message' => 'Failed to upload file']));
            }
        }
        
        
        // Late Fee Settings Update
        $l_type = in_array($_POST['late_fee_type'] ?? '', ['fixed', 'percentage']) ? $_POST['late_fee_type'] : 'fixed';
        $l_val = floatval($_POST['late_fee_value'] ?? 0);
        $l_grace = intval($_POST['late_fee_grace'] ?? 0);
        
        $upd_l = $conn->prepare("UPDATE global_attendance_settings SET late_fee_type = ?, late_fee_value = ?, late_fee_grace_days = ? WHERE institution_id = ?");
        $upd_l->bind_param("sdii", $l_type, $l_val, $l_grace, $institution_id);
        $upd_l->execute();
        $upd_l->close();

        // Update institution settings
        if ($voucher_logo_path) {
            $stmt = $conn->prepare("UPDATE institutions SET merchant_prefix = ?, api_key = ?, bank_name = ?, account_title = ?, account_number = ?, voucher_logo_url = ?, challan_instructions = ? WHERE id = ?");
            $stmt->bind_param("sssssssi", $merchant_prefix, $encrypted_api_key, $bank_name, $account_title, $account_number, $voucher_logo_path, $challan_inst, $institution_id);
        } else {
            $stmt = $conn->prepare("UPDATE institutions SET merchant_prefix = ?, api_key = ?, bank_name = ?, account_title = ?, account_number = ?, challan_instructions = ? WHERE id = ?");
            $stmt->bind_param("ssssssi", $merchant_prefix, $encrypted_api_key, $bank_name, $account_title, $account_number, $challan_inst, $institution_id);
        }
        
        if ($stmt->execute()) {
            // Clear session cache
            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }
            
            $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], 'Update Finance Settings', "Updated institution finance settings and bank details.");
            logAdminAction($conn, $institution_id, $_SESSION['email'], "FINANCE_SETTINGS_UPDATE", "Updated institutional finance/bank settings and payment gateway configuration.");
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Rotate
            echo json_encode(['status' => 'success', 'message' => 'Settings saved successfully', 'new_csrf' => $_SESSION['csrf_token']]);
        } else {
            error_log("DB Error [save_settings]: " . $stmt->error);
            echo json_encode(['status' => 'error', 'message' => 'Database error: Failed to save settings.']);
        }
        exit;
    }
    
    // === EXISTING ACTIONS BELOW ===


    // --- BULK DELETE INVOICES ---
    if ($action === 'bulk_delete_invoices') {
        $ids = array_values(array_map('intval', (array)($_POST['ids'] ?? [])));
        header('Content-Type: application/json');
        if (empty($ids)) die(json_encode(['status' => 'error', 'message' => 'No invoices selected']));
        $ids_placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids)) . 'i';
        $params = array_values(array_merge($ids, [$institution_id]));
        $stmt = $conn->prepare("DELETE FROM fee_invoices WHERE id IN ($ids_placeholders) AND institution_id = ? AND (status = 'unpaid' OR status = 'overdue')"); // nosemgrep
        $stmt->bind_param($types, ...$params);
        if ($stmt->execute()) {
            $count = (int)$stmt->affected_rows;
            logAdminAction($conn, $institution_id, $_SESSION['email'], "BULK_INVOICE_DELETE", "Deleted $count invoices.");
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            echo json_encode(['status' => 'success', 'message' => "$count invoices deleted.", 'new_csrf' => $_SESSION['csrf_token']]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Failed to delete invoices.']);
        }
        exit;
    }

    // --- BULK MARK AS PAID ---
    if ($action === 'bulk_mark_paid') {
        $ids = array_values(array_map('intval', (array)($_POST['ids'] ?? [])));
        if (empty($ids)) die(json_encode(['status' => 'error', 'message' => 'No invoices selected']));
        
        $conn->begin_transaction();
        try {
            $count = 0;
            $recorded_by = $_SESSION['user_id'] ?? 0;
            
            foreach ($ids as $id) {
                $id = intval($id);
                // Get current status and amounts to verify if update is needed
                $q = $conn->prepare("SELECT total_amount, paid_amount, student_id FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
                $q->bind_param("ii", $id, $institution_id);
                $q->execute();
                $inv = $q->get_result()->fetch_assoc();
                
                if ($inv && $inv['paid_amount'] < $inv['total_amount']) {
                    $to_pay = $inv['total_amount'] - $inv['paid_amount'];
                    
                    // 1. Update Invoice
                    $upd = $conn->prepare("UPDATE fee_invoices SET paid_amount = total_amount, status = 'paid' WHERE id = ?");
                    $upd->bind_param("i", $id);
                    $upd->execute();
                    
                    // 2. Insert Payment Record
                    $pay = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, recorded_by) VALUES (?, ?, ?, ?, ?, 'cash', ?)");
                    $pay->bind_param("iiiidi", $institution_id, $active_session_id, $id, $inv['student_id'], $to_pay, $recorded_by);
                    $pay->execute();
                    
                    $count++;
                }
            }
            
            if ($count > 0) {
                logAdminAction($conn, $institution_id, $_SESSION['email'], "BULK_MARK_PAID", "Marked $count invoices as fully paid via Bulk Toolkits.");
                $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], 'Bulk Fee Payment', "Marked $count invoices as paid.");
            }
            
            $conn->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            echo json_encode(['status' => 'success', 'message' => "$count invoices updated to Paid status.", 'new_csrf' => $_SESSION['csrf_token']]);
        } catch (Exception $e) {
            $conn->rollback();
            error_log("Bulk Mark Paid Error: " . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Failed to update invoices.']);
        }
        exit;
    }

    // --- BULK GET TOKENS (For Printing) ---
    if ($action === 'bulk_get_tokens') {
        $ids = array_values(array_map('intval', (array)($_POST['ids'] ?? [])));
        if (empty($ids)) die(json_encode(['status' => 'error', 'message' => 'No invoices selected']));
        $ids_placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids)) . 'i';
        $params = array_merge($ids, [$institution_id]);
        $stmt = $conn->prepare("SELECT token FROM fee_invoices WHERE id IN ($ids_placeholders) AND institution_id = ?"); // nosemgrep
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $tokens = [];
        while($r = $res->fetch_assoc()) $tokens[] = $r['token'];
        echo json_encode(['status' => 'success', 'tokens' => $tokens]);
        exit;
    }

    // 6. BULK GENERATE
    if ($action === 'bulk_generate') {
        $billing_mode = $_POST['billing_mode'] ?? 'auto'; // 'auto', 'plan', 'fixed'
        $structure_id = $_POST['structure_id'] ?? '';
        $fee_plan_id = intval($_POST['fee_plan_id'] ?? 0);
        
        $target_class = $_POST['target_class'] ?? 'All';
        $due_date = trim($_POST['due_date'] ?? '');
        
        $dateObj = DateTime::createFromFormat('Y-m-d', $due_date);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $due_date) {
            die(json_encode(['status' => 'error', 'message' => 'Invalid Due Date format.']));
        }
        
        $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
        $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
        
        $st = null;
        $plan_data = null;

        if ($billing_mode === 'fixed') {
            if (empty($structure_id)) die(json_encode(['status' => 'error', 'message' => 'Please select a fee structure']));
            $st_stmt = $conn->prepare("SELECT title, amount, frequency FROM fee_structures WHERE id=? AND institution_id=?");
            $st_stmt->bind_param("ii", $structure_id, $institution_id);
            $st_stmt->execute();
            $st_res = $st_stmt->get_result();
            if ($st_res->num_rows === 0) die(json_encode(['status' => 'error', 'message' => 'Invalid fee structure selected']));
            $st = $st_res->fetch_assoc();
            $st_stmt->close();
        } elseif ($billing_mode === 'plan') {
            if ($fee_plan_id <= 0) die(json_encode(['status' => 'error', 'message' => 'Please select a fee plan']));
            $p_stmt = $conn->prepare("SELECT name, total_amount FROM fee_plans WHERE id=? AND institution_id=?");
            $p_stmt->bind_param("ii", $fee_plan_id, $institution_id);
            $p_stmt->execute();
            $plan_data = $p_stmt->get_result()->fetch_assoc();
            $p_stmt->close();
            if (!$plan_data) die(json_encode(['status' => 'error', 'message' => 'Invalid fee plan selected']));
            
            // Override with custom amount from checkboxes if provided
            $custom_amount = floatval($_POST['custom_amount'] ?? 0);
            if ($custom_amount > 0) {
                $plan_data['total_amount'] = $custom_amount;
            }
        }
        
        // 1. Build Query for Students
        if ($billing_mode === 'auto') {
            // Dynamic Plan Mode: Join with fee_plans assigned to each student
            $query = "SELECT s.id, s.institution_id, s.session_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section, s.fee_plan_id, fp.name as plan_title, fp.total_amount as plan_amount
                      FROM students s 
                      LEFT JOIN fee_plans fp ON s.fee_plan_id = fp.id
                      LEFT JOIN fee_invoices i ON (s.id = i.student_id AND i.title COLLATE utf8mb4_unicode_ci = fp.name COLLATE utf8mb4_unicode_ci AND i.due_date = ? AND i.institution_id = ?)
                      ";
            $params = [$due_date, $institution_id];
            $types = "si";
        } elseif ($billing_mode === 'plan') {
            // Specific Plan Mode: Use selected plan for all
            $query = "SELECT s.id, s.institution_id, s.session_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section, CAST(? AS UNSIGNED) as fee_plan_id, CAST(? AS CHAR) as plan_title, CAST(? AS DECIMAL(10,2)) as plan_amount
                      FROM students s
                      LEFT JOIN fee_invoices i ON (s.id = i.student_id AND i.fee_plan_id = ? AND i.due_date = ? AND i.institution_id = ?)
                      ";
            $params = [$fee_plan_id, (string)$plan_data['name'], (float)$plan_data['total_amount'], $fee_plan_id, $due_date, $institution_id];
            $types = "isdisi";
        } else {
            // Fixed Structure Mode
            $query = "SELECT s.id, s.institution_id, s.session_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section, NULL as fee_plan_id, CAST(? AS CHAR) as plan_title, CAST(? AS DECIMAL(10,2)) as plan_amount 
                      FROM students s 
                      LEFT JOIN fee_invoices i ON (s.id = i.student_id AND i.title COLLATE utf8mb4_unicode_ci = CAST(? AS CHAR) COLLATE utf8mb4_unicode_ci AND i.due_date = ? AND i.institution_id = ?)
                      ";
            $params = [ (string)$st['title'], (float)$st['amount'], (string)$st['title'], $due_date, $institution_id];
            $types = "sdssi";
        }

        if ($dept_id) {
            $query .= " JOIN technologies t ON s.technology_id = t.id ";
        }
        
        // Hardened WHERE clause: Case-insensitive status, institution filter, and SESSION ISOLATION (FIX)
        $query .= " WHERE s.institution_id = ? AND s.session_id = ? AND LOWER(s.status) = 'active' AND i.id IS NULL";
        $params[] = $institution_id;
        $params[] = $active_session_id;
        $types .= "ii";

        if ($target_class !== 'All') {
            $query .= " AND TRIM(s.class_name) = TRIM(?)";
            $params[] = $target_class;
            $types .= "s";
        }
        
        if ($tech_id) {
            $query .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        } elseif ($dept_id) {
            $query .= " AND t.dept_id = ?";
            $params[] = $dept_id;
            $types .= "i";
        }

        // 2. Insert Loop
        $count = 0;
        $batch_size = 500;
        $current_batch = [];
        
        // FIX: Ensure inst_tz is defined from institution data
        $tz_string = $institution['timezone'] ?? 'UTC';
        try {
            $inst_tz = new DateTimeZone($tz_string);
        } catch (Exception $e) {
            $inst_tz = new DateTimeZone('UTC');
        }
        
        $now = new DateTime('now', $inst_tz);
        $year_prefix = $now->format('y');
        $month_prefix = $now->format('m');
        $sql_base = "INSERT IGNORE INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, title, due_date, total_amount, status, paid_amount, consumer_number, token) VALUES ";
        
        $process_batch = function($batch) use ($conn, $sql_base, $due_date) {
            if (empty($batch)) return 0;
            $placeholders = implode(',', array_fill(0, count($batch), "(?, ?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?)"));
            $final_sql = $sql_base . $placeholders;
            $stmt = $conn->prepare($final_sql);
            
            if (!$stmt) {
                error_log("Bulk Prepare Failed: " . $conn->error);
                throw new Exception("Database error during bulk insert.");
            }

            $b_types = ''; $b_params = [];
            foreach ($batch as $row) {
                $b_types .= 'iiiissdss';
                $b_params[] = intval($row['institution_id']); 
                $b_params[] = intval($row['session_id']); 
                $b_params[] = intval($row['student_id']);
                $b_params[] = ($row['fee_plan_id'] > 0) ? intval($row['fee_plan_id']) : null; 
                $b_params[] = (string)$row['title']; 
                $b_params[] = (string)$due_date; 
                $b_params[] = floatval($row['total_amount']); 
                $b_params[] = (string)$row['consumer_number'];
                $b_params[] = (string)$row['token'];
            }
            $stmt->bind_param($b_types, ...$b_params);
            $stmt->execute();
            $aff = $stmt->affected_rows;
            $stmt->close();
            return $aff;
        };

        $conn->begin_transaction();
        try {
            $lock_name = "bulk_gen_" . $institution_id;
            $lock_stmt = $conn->prepare("SELECT GET_LOCK(?, 10)");
            $lock_stmt->bind_param("s", $lock_name);
            $lock_stmt->execute();
            $lock_res = $lock_stmt->get_result()->fetch_row()[0];
            $lock_stmt->close();
            if (!$lock_res) throw new Exception("Another generation is in progress. Please wait.");

            $process_limit = 1000;
            $offset = 0;
            $students_skipped_no_plan = 0;
            $total_students_found = 0;
            $pending_sms_queue = []; 
            
            do {
                $fetched_count = 0;
                $chunk_query = $query . " LIMIT ? OFFSET ?";
                $chunk_params = array_merge($params, [$process_limit, $offset]);
                $chunk_types = $types . "ii";

                $s_stmt = $conn->prepare($chunk_query);
                if (!$s_stmt) throw new Exception("Failed to prepare student fetch query.");
                
                $s_stmt->bind_param($chunk_types, ...$chunk_params);
                $s_stmt->execute();
                $s_res = $s_stmt->get_result();
                
                while ($r = $s_res->fetch_assoc()) {
                    $fetched_count++;
                    $total_students_found++;
                    
                    // Skip students without plans in AUTO mode
                    if ($billing_mode === 'auto' && (empty($r['fee_plan_id']) || empty($r['plan_title']))) {
                        $students_skipped_no_plan++;
                        continue;
                    }

                    $sid = $r['id'];
                    $consumer_number = $year_prefix . $month_prefix . str_pad($sid, 6, '0', STR_PAD_LEFT) . bin2hex(random_bytes(3));
                    $token = bin2hex(random_bytes(32));
                    $current_batch[] = [
                        'institution_id' => $institution_id, 'session_id' => $active_session_id, 'student_id' => $sid, 'fee_plan_id' => $r['fee_plan_id'], 'title' => (string)$r['plan_title'],
                        'due_date' => $due_date, 'total_amount' => (float)$r['plan_amount'], 'consumer_number' => $consumer_number, 'token' => $token
                    ];

                    if (!empty($sms_settings['enable_sms']) && ($sms_settings['enable_sms_fees'] ?? 1) && !empty($r['parent_phone'])) {
                        $template = $sms_settings['sms_template_fees'] ?? '';
                        if (!empty(trim($template))) {
                            $sms_body = str_ireplace(
                                ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Title]', '[Amount]', '[Month]', '[Time]', '[Date]'], 
                                [$r['name'], $r['class_name'] . ($r['section'] ? ' ('.$r['section'].')' : ''), $r['roll_no'] ?: 'N/A', $r['plan_title'], $r['plan_amount'], date('F', strtotime($due_date)), date('h:i A'), date('d M Y')], 
                                $template
                            );
                            $pending_sms_queue[] = ['sid' => $sid, 'phone' => $r['parent_phone'], 'body' => strip_tags($sms_body)];
                        }
                    }

                    if (count($current_batch) >= $batch_size) {
                        $count += $process_batch($current_batch);
                        $current_batch = [];
                    }
                }
                $s_stmt->close();
                $offset += $process_limit;
                
            } while ($fetched_count === $process_limit); 
            
            if (!empty($current_batch)) $count += $process_batch($current_batch);

            if ($count === 0) {
                $err = "No new invoices generated. ";
                if ($total_students_found === 0) {
                    $err .= "No active students matched your filters (Class/Dept).";
                } elseif ($students_skipped_no_plan > 0) {
                    $err .= "$students_skipped_no_plan students were found but skipped because they have no Fee Plan assigned.";
                } else {
                    $err .= "All matching students may already have an invoice for this fee on this date.";
                }
                throw new Exception($err);
            }
            
            // Corrected Logging: Safely check $st to avoid Undefined Variable notice (Issue 20)
            $billing_desc = ($billing_mode === 'assigned_plan') ? "Assigned Student Plans" : "Structure: " . ((isset($st) && isset($st['title'])) ? $st['title'] : 'ID ' . $billing_mode);
            
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], "Bulk Invoicing", "Generated $count invoices using $billing_desc");
            logAdminAction($conn, $institution_id, $_SESSION['email'], "INVOICE_BULK_CREATE", "Generated $count invoices using $billing_desc");

            $conn->commit();
            
            // Now that the transaction is committed, enqueue the SMS accurately (Issue 1 / 10)
            foreach ($pending_sms_queue as $q_sms) {
                 enqueueSMS($conn, $institution_id, $q_sms['sid'], $q_sms['phone'], $q_sms['body'], ($sms_settings['messaging_mode'] ?? 'sms'), 'finance');
            }
            
            // Clean response
            ob_clean();
            $emails_disabled = (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false') || (isset($_ENV['SMTP_FINANCE']) && $_ENV['SMTP_FINANCE'] === 'false');
            echo json_encode([
                'status' => 'success', 
                'message' => "Successfully generated $count invoices.", 
                'count' => $count, 
                'sms_queued' => (!empty($sms_settings['enable_sms']) && ($sms_settings['enable_sms_fees'] ?? 1)), 
                'emails_disabled' => $emails_disabled,
                'new_csrf' => $_SESSION['csrf_token']
            ]);
            exit;
        } catch (Exception $e) {
            if ($conn instanceof mysqli) $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Error processing bulk generate: ' . $e->getMessage()]);
        } finally {
            if (isset($lock_name)) {
                $rel_stmt = $conn->prepare("SELECT RELEASE_LOCK(?)");
                $rel_stmt->bind_param("s", $lock_name);
                $rel_stmt->execute();
                $rel_stmt->close();
            }
        }
        exit;
    }

    // 10. SPLIT INVOICE (INSTALLMENTS)
    if ($action === 'split_invoice') {
        $invoice_id = intval($_POST['invoice_id']);
        $num_parts = intval($_POST['parts']);
        $custom_dates = $_POST['due_dates'] ?? []; // Array of dates
        
        if ($num_parts < 2 || $num_parts > 12) {
            die(json_encode(['status' => 'error', 'message' => 'Installments must be between 2 and 12']));
        }
        
        // Validate dates if provided
        if (!empty($custom_dates)) {
             if (count($custom_dates) !== $num_parts) {
                 die(json_encode(['status' => 'error', 'message' => 'Please provide a due date for every installment.']));
             }
             foreach ($custom_dates as $cd) {
                 $d_chk = DateTime::createFromFormat('Y-m-d', $cd);
                 if (!$d_chk || $d_chk->format('Y-m-d') !== $cd) {
                     die(json_encode(['status' => 'error', 'message' => 'Invalid date format in installments.']));
                 }
             }
        }

        $conn->begin_transaction();
        try {
            // Fetch Original Invoice (Lock for Update)
            $stmt = $conn->prepare("SELECT fi.*, s.name as student_name FROM fee_invoices fi JOIN students s ON fi.student_id = s.id WHERE fi.id = ? AND fi.institution_id = ? FOR UPDATE");
            $stmt->bind_param("ii", $invoice_id, $institution_id);
            $stmt->execute();
            $inv = $stmt->get_result()->fetch_assoc();

            if (!$inv) throw new Exception("Invoice not found");
            if ($inv['status'] === 'paid') throw new Exception("Cannot split a paid invoice");
            if ($inv['paid_amount'] > 0) throw new Exception("Cannot split a partially paid invoice. Record full payment or delete partial payment first.");

            // Calculate Amounts using float-safe math instead of integer modulo
            $total = (float)$inv['total_amount'];
            $base_amount = round($total / $num_parts, 2);
            $remainder = round($total - ($base_amount * $num_parts), 2);

            // Void Original to preserve communication history
            $del = $conn->prepare("UPDATE fee_invoices SET status = 'voided', paid_amount = 0 WHERE id = ?");
            $del->bind_param("i", $invoice_id);
            $del->execute();

            // Create New Invoices
            $now = new DateTime('now', $inst_tz);
            
            // Default base date if custom dates fail (fallback)
            $base_date = new DateTime($inv['due_date']);
            
            // FIX: Added session_id for financial consistency
            $ins_sql = "INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, status, paid_amount, consumer_number, token) VALUES (?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?)";
            $ins_stmt = $conn->prepare($ins_sql);

            for ($i = 1; $i <= $num_parts; $i++) {
                $amount = $base_amount;
                if ($i === 1) $amount += $remainder; // Add remainder to first installment

                $title = $inv['title'] . " (Inst $i/$num_parts)";
                
                if (!empty($custom_dates[$i-1])) {
                    $due_date = $custom_dates[$i-1];
                } else {
                    // Fallback logic
                    // FIX #16: Logic Flaw in Date modification
                    $calc_date = clone $base_date;
                    if ($i > 1) {
                         $calc_date->modify('+' . ($i-1) . ' month');
                    }
                    $due_date = $calc_date->format('Y-m-d');
                }
                
                // Generate Unique Refs
                $consumer_number = $now->format('ym') . str_pad($inv['student_id'], 6, '0', STR_PAD_LEFT) . bin2hex(random_bytes(3));
                $token = bin2hex(random_bytes(32));

                $ins_stmt->bind_param("iiissdss", $institution_id, $active_session_id, $inv['student_id'], $title, $due_date, $amount, $consumer_number, $token);
                $ins_stmt->execute();
            }

            $conn->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Rotate CSRF
            logAdminAction($conn, $institution_id, $_SESSION['email'], "INVOICE_SPLIT", "Split invoice #$invoice_id ({$inv['title']}) into $num_parts installments for Student: {$inv['student_name']}");
            echo json_encode(['status' => 'success', 'message' => 'Invoice split into ' . $num_parts . ' installments with custom dates.']);

        } catch (Exception $e) {
            if ($conn instanceof mysqli) $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }


    // 7. DELETE INVOICE
    if ($action === 'delete_invoice') {
        $id = intval($_POST['id']);
        $conn->begin_transaction();
        $chk = $conn->prepare("SELECT fi.status, fi.paid_amount, fi.title, s.name as student_name FROM fee_invoices fi JOIN students s ON fi.student_id = s.id WHERE fi.id=? AND fi.institution_id=? FOR UPDATE");
        $chk->bind_param("ii", $id, $institution_id);
        $chk->execute();
        $res = $chk->get_result();
        
        if ($res->num_rows === 0) {
             $conn->rollback();
             $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
             echo json_encode(['status' => 'error', 'message' => 'Invoice not found or access denied.', 'new_csrf' => $_SESSION['csrf_token']]);
             exit;
        }
        
        $inv_data = $res->fetch_assoc();
        $status = $inv_data['status'];
        
        // FINANCIAL INTEGRITY: Block deletion if ANY payment exists
        if ($inv_data['paid_amount'] > 0 || $status === 'paid' || $status === 'partial') {
            $conn->rollback();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            die(json_encode(['status' => 'error', 'message' => 'Cannot delete an invoice with recorded payments. Please reverse payments first.', 'new_csrf' => $_SESSION['csrf_token']]));
        }
        
        $del = $conn->prepare("DELETE FROM fee_invoices WHERE id=? AND institution_id=?");
        $del->bind_param("ii", $id, $institution_id);
        $del->execute();
        
        $inv_title = ($inv_data['title'] ?? 'Invoice') . " (Student: " . ($inv_data['student_name'] ?? 'Unknown') . ")";
        $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], 'Invoice Deletion', "Deleted invoice #$id ($inv_title)");
        logAdminAction($conn, $institution_id, $_SESSION['email'], "INVOICE_DELETE", "Deleted invoice #$id ($inv_title)");

        $conn->commit();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        echo json_encode(['status' => 'success', 'message' => 'Invoice deleted successfully.', 'new_csrf' => $_SESSION['csrf_token']]);
        exit;
    }

    if ($action === 'apply_discount') {
        $inv_id = filter_var($_POST['invoice_id'] ?? 0, FILTER_VALIDATE_INT);
        $amount = floatval($_POST['discount_amount'] ?? 0);
        $reason = trim($_POST['discount_reason'] ?? $_POST['reason'] ?? '');
        
        if ($inv_id <= 0 || $amount <= 0 || $amount > 10000000) die(json_encode(['status' => 'error', 'message' => 'Invalid parameters (Max Discount: 10M)']));
        
        // Issue 3 Fix: Validation for Reason
        if (empty($reason)) die(json_encode(['status' => 'error', 'message' => 'A reason for the discount is required for audit compliance.']));
        if (strlen($reason) > 255) die(json_encode(['status' => 'error', 'message' => 'Reason is too long (Max 255 characters).']));
        
        $conn->begin_transaction();
        try {
            // Lock invoice
            $stmt = $conn->prepare("SELECT total_amount, paid_amount, discount_amount, late_fee_applied FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
            $stmt->bind_param("ii", $inv_id, $institution_id);
            $stmt->execute();
            $inv = $stmt->get_result()->fetch_assoc();
            
            if (!$inv) throw new Exception("Invoice not found");
            if ($inv['paid_amount'] > 0) throw new Exception("Cannot discount a partially/fully paid invoice.");
            if (isset($inv['discount_amount']) && $inv['discount_amount'] > 0) throw new Exception("A discount has already been applied to this invoice.");
            if (isset($inv['late_fee_applied']) && $inv['late_fee_applied'] == 1) throw new Exception("Cannot apply a discount to an invoice with an active late fee penalty.");
            if ($amount >= $inv['total_amount']) throw new Exception("Discount cannot equal or exceed total amount");
            
            $new_total = $inv['total_amount'] - $amount;
            
            $upd = $conn->prepare("UPDATE fee_invoices SET total_amount = ?, discount_amount = ?, discount_reason = ? WHERE id = ?");
            $upd->bind_param("ddsi", $new_total, $amount, $reason, $inv_id);
            $upd->execute();
            
            // Fetch student name for log
            $get_s = $conn->prepare("SELECT s.name FROM fee_invoices i JOIN students s ON i.student_id = s.id WHERE i.id = ? AND i.institution_id = ?");
            $get_s->bind_param("ii", $inv_id, $institution_id);
            $get_s->execute();
            $s_name = $get_s->get_result()->fetch_assoc()['name'] ?? 'Unknown Student';

            $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], 'Apply Discount', "Applied $amount discount to invoice #$inv_id (Student: $s_name). Reason: $reason");
            logAdminAction($conn, $institution_id, $_SESSION['email'], "INVOICE_DISCOUNT", "Applied $amount discount to invoice #$inv_id (Student: $s_name). Reason: $reason");

            $conn->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            echo json_encode(['status' => 'success', 'message' => 'Discount applied', 'new_csrf' => $_SESSION['csrf_token']]);
        } catch(Exception $e) {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }
    

    
    // 2. DELETE STRUCTURE
    if ($action === 'delete_structure') {
        $id = intval($_POST['id']);
        
        $get_title = $conn->prepare("SELECT title FROM fee_structures WHERE id = ? AND institution_id = ?");
        $get_title->bind_param("ii", $id, $institution_id);
        $get_title->execute();
        $st_title = $get_title->get_result()->fetch_assoc()['title'] ?? 'Unknown';

        $stmt = $conn->prepare("DELETE FROM fee_structures WHERE id=? AND institution_id=?");
        $stmt->bind_param("ii", $id, $institution_id);
        if ($stmt->execute()) {
             logAdminAction($conn, $institution_id, $_SESSION['email'], "FEE_STRUCTURE_DELETE", "Deleted fee structure: $st_title (ID: $id)");
             $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
             echo json_encode(['status' => 'success', 'new_csrf' => $_SESSION['csrf_token']]);
        }
        else {
             error_log("Delete Structure Error: " . $stmt->error);
             echo json_encode(['status' => 'error', 'message' => 'Database error']);
        }
        exit;
    }

    // 2b. BULK DELETE INVOICES
    if ($action === 'bulk_delete_invoices') {
        $ids = $_POST['ids'] ?? [];
        if (empty($ids) || !is_array($ids)) {
            echo json_encode(['status' => 'error', 'message' => 'No invoices selected']);
            exit;
        }

        // FIX #1: Hard Limit for Bulk Delete (DoS Prevention)
        if (count($ids) > 1000) {
            die(json_encode(['status' => 'error', 'message' => 'Maximum 1000 invoices at once']));
        }
        
        // Filter integers and validate (FIX #1)
        foreach($ids as $id) {
            if (!is_numeric($id) || intval($id) <= 0) {
                die(json_encode(['status' => 'error', 'message' => 'Invalid invoice ID provided']));
            }
        }
        $ids = array_map('intval', $ids);
        $ids = array_filter($ids, function($id){ return $id > 0; });
        
        if (empty($ids)) {
             echo json_encode(['status' => 'error', 'message' => 'Invalid invoice IDs']);
             exit;
        }

        $count = count($ids);
        $placeholders = implode(',', array_fill(0, $count, '?'));
        $types = str_repeat('i', $count) . 'i'; // IDs + InstitutionID
        $params = $ids;
        $params[] = $institution_id;
        
        $conn->begin_transaction();
        try {
            // Lock and Filter relevant invoices
            $lock_stmt = $conn->prepare("SELECT fi.id, fi.status, fi.paid_amount, fi.title, s.name as student_name FROM fee_invoices fi JOIN students s ON fi.student_id = s.id WHERE fi.id IN ($placeholders) AND fi.institution_id = ? FOR UPDATE");
            $lock_stmt->bind_param($types, ...$params);
            $lock_stmt->execute();
            $lock_res = $lock_stmt->get_result();
            
            $safe_ids = [];
            $deleted_info = [];
            $skipped_count = 0;
            while ($row = $lock_res->fetch_assoc()) {
                if ($row['status'] === 'paid' || $row['status'] === 'partial' || $row['paid_amount'] > 0) {
                    $skipped_count++;
                } else {
                    $safe_ids[] = $row['id'];
                    $deleted_info[] = $row['title'] . " (Student: " . $row['student_name'] . ")";
                }
            }
            
            if (empty($safe_ids)) {
                $conn->rollback();
                echo json_encode(['status' => 'error', 'message' => "All <b>$skipped_count</b> selected invoices have payments and were skipped. No invoices deleted."]);
                exit;
            }

            // Final safety filter for placeholders
            $safe_count = count($safe_ids);
            $safe_placeholders = implode(',', array_fill(0, $safe_count, '?'));
            $safe_types = str_repeat('i', $safe_count) . 'i';
            $safe_params = $safe_ids;
            $safe_params[] = $institution_id;
            
            // 2. Delete Safe Invoices (Cascade)
            $stmt = $conn->prepare("DELETE FROM fee_invoices WHERE id IN ($safe_placeholders) AND institution_id = ?");
            $stmt->bind_param($safe_types, ...$safe_params);
            $stmt->execute();
            
            $deleted = $stmt->affected_rows;
            $info_summary = implode(', ', $deleted_info);
            logAdminAction($conn, $institution_id, $_SESSION['email'], "INVOICE_BULK_DELETE", "Bulk deleted $deleted invoices: $info_summary");
            $conn->commit();

            $msg = "$deleted invoices deleted successfully.";
            if ($skipped_count > 0) $msg .= " ($skipped_count paid/partial records were skipped for safety.)";

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            echo json_encode(['status' => 'success', 'message' => $msg, 'new_csrf' => $_SESSION['csrf_token']]);
            exit;
        } catch (Exception $e) {
            if ($conn instanceof mysqli) $conn->rollback();
            error_log("Void Error: " . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Error deleting invoices: ' . $e->getMessage()]);
        }
        exit;
    }

    // 13. LATE FEE SCANNER (Feature #4 Refined to match Engine logic)
    if ($action === 'scan_late_fees') {
        try {
            $s_stmt = $conn->prepare("SELECT late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
            $s_stmt->bind_param("i", $institution_id);
            $s_stmt->execute();
            $settings = $s_stmt->get_result()->fetch_assoc();
            $s_stmt->close();
            
            $grace_days = intval($settings['late_fee_grace_days'] ?? 0);
            $curr_date = (new DateTime('now', $inst_tz))->format('Y-m-d');

            $q = "SELECT COUNT(*) as count, SUM(total_amount - paid_amount) as pending_vol 
                  FROM fee_invoices 
                  WHERE institution_id = ? 
                  AND (session_id = ? OR ? = -1)
                  AND status != 'paid' 
                  AND late_fee_applied = 0 
                  AND DATE_ADD(due_date, INTERVAL ? DAY) < ?";
                  
            $stmt = $conn->prepare($q);
            $stmt->bind_param("iiiis", $institution_id, $active_session_id, $active_session_id, $grace_days, $curr_date);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            
            echo json_encode(['status' => 'success', 'count' => $res['count'], 'pending_vol' => $res['pending_vol'] ?? 0]);
        } catch(Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }



    // === BATCH EMAIL ACTIONS ===
    if ($action === 'get_pending_email_count') {
        if ((isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false') || 
            (isset($_ENV['SMTP_FINANCE']) && $_ENV['SMTP_FINANCE'] === 'false')) {
            die(json_encode(['status' => 'success', 'count' => 0, 'disabled' => true]));
        }
        $stmt = $conn->prepare("SELECT COUNT(*) FROM fee_invoices WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND email_sent = 0");
        $stmt->bind_param("iii", $institution_id, $active_session_id, $active_session_id);
        $stmt->execute();
        $count = $stmt->get_result()->fetch_row()[0];
        die(json_encode(['status' => 'success', 'count' => $count]));
    }

    if ($action === 'process_email_chunk') {
        $chunk_size = 25; 
        
        $conn->begin_transaction();
        // 1. Lock and select pending invoices to avoid race conditions
        $stmt = $conn->prepare("SELECT fi.id, fi.title, fi.total_amount, fi.due_date, s.id as student_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section, COALESCE(u.email, s.email) as email, inst.institution_name
                                FROM fee_invoices fi 
                                JOIN students s ON fi.student_id = s.id 
                                JOIN institutions inst ON fi.institution_id = inst.id
                                LEFT JOIN users u ON (s.username = u.username OR s.roll_no = u.username) 
                                WHERE fi.institution_id = ? AND (fi.session_id = ? OR ? = -1) AND fi.email_sent = 0 
                                LIMIT ? FOR UPDATE");
        $stmt->bind_param("iiii", $institution_id, $active_session_id, $active_session_id, $chunk_size);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = $res->fetch_all(MYSQLI_ASSOC);
        
        if (empty($rows)) {
            $conn->rollback();
            die(json_encode(['status' => 'success', 'processed' => 0, 'failed' => 0, 'remaining' => 0]));
        }

        // 2. Mark as sent immediately to release locks and prevent other threads from picking them up
        $ids = array_column($rows, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $u_stmt = $conn->prepare("UPDATE fee_invoices SET email_sent = 1 WHERE id IN ($placeholders)");
        $u_stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        $u_stmt->execute();
        $conn->commit(); // Commit the mark-as-sent to release locks and ensure at-most-once delivery

        $processed = 0;
        $failed = 0;
        
        foreach ($rows as $row) {
            try {
                if (!empty($row['email'])) {
                    EmailService::sendFeeInvoice($row['email'], $row['name'], $row['title'], $row['total_amount'], $row['due_date'], $row['id'], $row['institution_name'], $row['roll_no'] ?? 'N/A');
                }
                $processed++;
            } catch (Exception $e) { 
                error_log("Fee bulk email failed for invoice #{$row['id']}: " . $e->getMessage()); 
                $failed++;
            }
        }
        
        die(json_encode(['status' => 'success', 'processed' => $processed, 'failed' => $failed]));
    }

    // === HISTORICAL DATA IMPORTER ===
    if ($action === 'import_historic_csv') {
        if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            die(json_encode(['status' => 'error', 'message' => 'Please upload a valid CSV file.']));
        }
        
        $file = $_FILES['csv_file'];
        if ($file['size'] > 5 * 1024 * 1024) {
             die(json_encode(['status' => 'error', 'message' => 'CSV file too large (Max: 5MB).']));
        }
        
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        $allowed_mimes = ['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv'];
        if (!in_array($mime_type, $allowed_mimes)) {
             die(json_encode(['status' => 'error', 'message' => 'Invalid file type. Please upload a CSV file.']));
        }

        $tmpName = $file['tmp_name'];
        $csvAsArray = array_map('str_getcsv', file($tmpName));
        if (count($csvAsArray) < 2) {
             die(json_encode(['status' => 'error', 'message' => 'The CSV file appears empty or missing data.']));
        }
        if (count($csvAsArray) > 2001) { // 2000 rows + header
             die(json_encode(['status' => 'error', 'message' => 'File too large. Maximum 2000 rows allowed per import.']));
        }
        $headers = array_map('strtolower', array_map('trim', $csvAsArray[0]));
        if (!in_array('student_roll_no', $headers) || !in_array('total_amount', $headers)) {
             die(json_encode(['status' => 'error', 'message' => 'Invalid template. Please download and use the provided template.']));
        }
        
        $rollIdx = array_search('student_roll_no', $headers);
        $titleIdx = array_search('invoice_title', $headers);
        $totalIdx = array_search('total_amount', $headers);
        $paidIdx = array_search('paid_amount', $headers);
        $dueIdx = array_search('due_date_yyyy_mm_dd', $headers);
        $statusIdx = array_search('status(paid/unpaid/partial)', $headers);
        
        $voucherIdx = array_search('voucher_id', $headers);
        $sessionIdx = array_search('session_name', $headers);

        if ($titleIdx === false) $titleIdx = array_search('title', $headers);
        if ($dueIdx === false) $dueIdx = array_search('due_date', $headers);
        if ($statusIdx === false) $statusIdx = array_search('status', $headers);

        $successCount = 0; $failedCount = 0; $errorNotes = [];
        $now = new DateTime('now', $inst_tz);
        $year_prefix = $now->format('y'); $month_prefix = $now->format('m');
        
        $sessionCache = [];
        
        $conn->begin_transaction();
        try {
            $find_stu = $conn->prepare("SELECT id FROM students WHERE institution_id = ? AND roll_no = ?");
            // Some institutions use 'name', some use 'session_name'. We check both. We only do this query if session_name is provided.
            $find_sess = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND (session_name = ? OR name = ?) LIMIT 1");
            // INSERT IGNORE skips rows with duplicate consumer_number (unique_invoice key) instead of aborting
            $ins_inv = $conn->prepare("INSERT IGNORE INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, status, paid_amount, consumer_number, token, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            for ($i = 1; $i < count($csvAsArray); $i++) {
                $row = $csvAsArray[$i];
                if (empty(array_filter($row))) continue; 
                
                $r_no = trim($row[$rollIdx] ?? '');
                $title = trim($row[$titleIdx] ?? 'Old Balance');
                $total_am = floatval($row[$totalIdx] ?? 0);
                $paid_am = floatval($row[$paidIdx] ?? 0);
                $d_date_raw = trim($row[$dueIdx] ?? '');
                $d_date = date('Y-m-d'); // Default to today
                if (!empty($d_date_raw)) {
                    // Try to parse common formats
                    $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'Y.m.d'];
                    $parsed = false;
                    foreach ($formats as $fmt) {
                        $d_obj = DateTime::createFromFormat($fmt, $d_date_raw);
                        if ($d_obj && $d_obj->format($fmt) === $d_date_raw) {
                            $d_date = $d_obj->format('Y-m-d');
                            $parsed = true;
                            break;
                        }
                    }
                    if (!$parsed) {
                        // Fallback to strtotime for natural language dates
                        $st_time = strtotime($d_date_raw);
                        if ($st_time !== false) {
                            $d_date = date('Y-m-d', $st_time);
                        }
                    }
                }
                
                $stat = strtolower(trim($row[$statusIdx] ?? ''));
                
                $voucher_id_raw = $voucherIdx !== false ? trim($row[$voucherIdx] ?? '') : '';
                $session_name_raw = $sessionIdx !== false ? trim($row[$sessionIdx] ?? '') : '';
                
                if (empty($r_no)) continue;
                if (!in_array($stat, ['paid','unpaid','partial'])) {
                     $stat = ($paid_am >= $total_am && $total_am > 0) ? 'paid' : ($paid_am > 0 ? 'partial' : 'unpaid');
                }
                
                // Map Session ID
                $target_sess_id = $active_session_id;
                if (!empty($session_name_raw)) {
                    if (isset($sessionCache[$session_name_raw])) {
                        $target_sess_id = $sessionCache[$session_name_raw];
                    } else {
                        $find_sess->bind_param("iss", $institution_id, $session_name_raw, $session_name_raw);
                        $find_sess->execute();
                        $sess_res = $find_sess->get_result();
                        if ($sess_res->num_rows > 0) {
                            $target_sess_id = $sess_res->fetch_row()[0];
                            $sessionCache[$session_name_raw] = $target_sess_id;
                        } else {
                            $errorNotes[] = "Row $i: Session '$session_name_raw' not found. Used active session.";
                        }
                    }
                }

                $find_stu->bind_param("is", $institution_id, $r_no);
                $find_stu->execute();
                $stu_res = $find_stu->get_result();
                
                if ($stu_res->num_rows === 0) {
                     $failedCount++;
                     $errorNotes[] = "Row $i: Roll No '$r_no' not found.";
                     continue;
                }
                $stu_id = $stu_res->fetch_row()[0];
                
                // If Voucher_ID provided preserve it; otherwise auto-generate a unique one
                $consumer_number = !empty($voucher_id_raw)
                    ? $voucher_id_raw
                    : ($year_prefix . $month_prefix . str_pad($stu_id, 6, '0', STR_PAD_LEFT) . bin2hex(random_bytes(3)));
                $token = bin2hex(random_bytes(32));
                $created_t = $d_date . " 12:00:00";
                
                $ins_inv->bind_param("iiissdsdsss", $institution_id, $target_sess_id, $stu_id, $title, $d_date, $total_am, $stat, $paid_am, $consumer_number, $token, $created_t);
                
                if ($ins_inv->execute()) {
                    if ($ins_inv->affected_rows > 0) {
                        $successCount++;
                    } else {
                        // INSERT IGNORE silently skipped — duplicate voucher ID
                        $failedCount++;
                        $errorNotes[] = "Row $i: Voucher ID '$consumer_number' already exists — skipped.";
                    }
                } else {
                    $failedCount++;
                    $errorNotes[] = "Row $i: DB error — " . $ins_inv->error;
                }
            }
            $conn->commit();
            if ($successCount > 0) {
                 logAdminAction($conn, $institution_id, $_SESSION['email'], "INVOICE_CSV_IMPORT", "Imported $successCount historical invoice records via CSV.");
                 if (isset($securityHelper)) {
                      $securityHelper->logActivity($_SESSION['user_id'], $_SESSION['email'], 'IMPORT_HISTORIC_FEES', "Imported $successCount historical invoice records via CSV.");
                 }
            }
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $msg = "Import Complete. ✅ Imported: $successCount, ⚠️ Skipped/Failed: $failedCount.";
            if (!empty($errorNotes)) {
                 $msg .= " | " . implode(" | ", array_slice($errorNotes, 0, 3));
            }
            // Return 'warning' if nothing was actually inserted so JS won't reload the page
            $status_type = $successCount > 0 ? 'success' : 'warning';
            die(json_encode(['status' => $status_type, 'message' => $msg, 'imported' => $successCount, 'new_csrf' => $_SESSION['csrf_token']]));
        } catch (Exception $e) {
            $conn->rollback();
            die(json_encode(['status' => 'error', 'message' => 'Import failed: ' . $e->getMessage()]));
        }
    }

// === EXPORT CSV HANDLER — POST-based to keep CSRF token out of URL/logs ===
if (isset($_POST['action']) && $_POST['action'] === 'export_invoices') {
    // Rate limiting for expensive export
    $ip_hash = md5($_SERVER['REMOTE_ADDR']);
    $limit_check = $rateLimiter->check($ip_hash, 'export_invoices', 5, 3600); // 5 exports per hour
    if (!$limit_check['allowed']) {
        die("Too many export requests. Please wait " . ceil($limit_check['reset_in'] / 60) . " minutes.");
    }

    // CSRF already validated by hub
    // Silence output for clean CSV
    while (ob_get_level()) ob_end_clean();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="invoices_export_' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store, no-cache');
    header('Pragma: no-cache');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Reference', 'Session', 'Record Category', 'Student Name', 'Class', 'Technology/Program', 'Total Amount', 'Paid Amount', 'Status', 'Due Date', 'Created At']);

    // Build the query dynamically based on posted filters (MATCHING logic of fee_invoices.php)
    $q_inv = trim($_POST['q_inv'] ?? '');
    $filter_dt = $_POST['filter_dt'] ?? '';
    $dt_parts = explode('_', $filter_dt);
    $f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
    $f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
    $f_sess = $_POST['f_sess'] ?? 'all';
    $f_status = $_POST['f_status'] ?? 'all';
    
    // Pagination (Optionally only export current page if both are set)
    $page = isset($_POST['page']) ? intval($_POST['page']) : 0;
    $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 10000;
    if ($limit > 10000) $limit = 10000; // Hard server-side cap to prevent database dumping
    $offset = ($page > 0) ? ($page - 1) * $limit : 0;

    $where_clauses = ["i.institution_id = ?"];
    $params = [$institution_id];
    $types = "i";

    if (!empty($f_sess) && $f_sess !== 'all') {
        $where_clauses[] = "i.session_id = ?";
        $params[] = intval($f_sess);
        $types .= "i";
    }

    if ($q_inv !== '') {
        $q_inv_escaped = str_replace(['%', '_'], ['\\%', '\\_'], $q_inv);
        $search_val = "%" . $q_inv_escaped . "%";
        $where_clauses[] = "(i.consumer_number LIKE ? OR s.name LIKE ? OR CAST(i.id AS CHAR) LIKE ? OR s.roll_no LIKE ?)";
        $params[] = $search_val;
        $params[] = $search_val;
        $params[] = $search_val;
        $params[] = $search_val;
        $types .= "ssss";
    }

    if ($f_tech) {
        $where_clauses[] = "s.technology_id = ?";
        $params[] = $f_tech;
        $types .= "i";
    } elseif ($f_dept) {
        $where_clauses[] = "t.dept_id = ?";
        $params[] = $f_dept;
        $types .= "i";
    }

    if (!empty($f_status) && $f_status !== 'all') {
        $where_clauses[] = "i.status = ?";
        $params[] = $f_status;
        $types .= "s";
    }

    $where_sql = " WHERE " . implode(" AND ", $where_clauses);
    $query = "SELECT i.id, i.consumer_number, acs.name as session_name, i.title, s.name as student_name, s.class_name, t.name as tech_name, i.total_amount, i.paid_amount, i.status, i.due_date, i.created_at
              FROM fee_invoices i
              JOIN students s ON i.student_id = s.id
              LEFT JOIN technologies t ON s.technology_id = t.id
              LEFT JOIN academic_sessions acs ON i.session_id = acs.id
              " . $where_sql . "
              ORDER BY i.id DESC";

    if ($page > 0) {
        $query .= " LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        $types .= "ii";
    } else {
        $query .= " LIMIT 50000"; // Safety ceiling for bulk export
    }

    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    
    while ($row = $res->fetch_assoc()) {
        fputcsv($output, sanitizeCsvRow($row));
    }
    fclose($output);
    logAdminAction($conn, $institution_id, $_SESSION['email'], "INVOICE_EXPORT", "Exported invoice records to CSV. Filters: [Search: ".($q_inv?:'None').", Status: $f_status, Session: $f_sess]");
    exit;
}
}


// === AJAX LIST INVOICES (FOR INVOICE MODULE) ===
if (isset($_GET['action']) && $_GET['action'] === 'list_invoices') {
    $q = trim($_GET['q'] ?? '');
    $status = trim($_GET['status'] ?? '');
    
    $where = ["i.institution_id = ?"];
    $params = [$institution_id];
    $types = "i";

    if (!empty($q)) {
        $search = "%$q%";
        $where[] = "(i.consumer_number LIKE ? OR s.name LIKE ? OR s.roll_no LIKE ?)";
        array_push($params, $search, $search, $search);
        $types .= "sss";
    }

    if (!empty($status)) {
        if ($status === 'overdue') {
            $curr = date('Y-m-d');
            $where[] = "i.status != 'paid' AND i.due_date < ?";
            array_push($params, $curr);
            $types .= "s";
        } else {
            $where[] = "i.status = ?";
            array_push($params, $status);
            $types .= "s";
        }
    }

    $sql = "SELECT i.*, s.name as student_name, s.roll_no, t.name as tech_name 
            FROM fee_invoices i 
            JOIN students s ON i.student_id = s.id 
            LEFT JOIN technologies t ON s.technology_id = t.id 
            WHERE " . implode(" AND ", $where) . " 
            ORDER BY i.id DESC LIMIT 100";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 0) {
        echo '<div class="p-5 text-center text-muted"><i class="fas fa-search mb-3 fs-1 opacity-25"></i><p>No matching invoices found.</p></div>';
    } else {
        echo '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
        echo '<thead class="bg-light text-muted small text-uppercase ls-1"><tr>
                <th class="ps-4">Voucher</th>
                <th>Student</th>
                <th>Title</th>
                <th>Amount</th>
                <th>Status</th>
                <th class="text-end pe-4">Actions</th>
              </tr></thead><tbody>';
        
        while ($row = $res->fetch_assoc()) {
            $status_cls = match($row['status']) {
                'paid' => 'bg-success-subtle text-success',
                'unpaid' => 'bg-danger-subtle text-danger',
                'partial' => 'bg-warning-subtle text-warning',
                default => 'bg-light text-muted'
            };
            
            echo '<tr>
                    <td class="ps-4 fw-bold">#' . ($row['consumer_number'] ?: $row['id']) . '</td>
                    <td>
                        <div class="fw-bold">' . htmlspecialchars($row['student_name']) . '</div>
                        <div class="small text-muted">' . htmlspecialchars($row['roll_no']) . ' • ' . ($row['tech_name'] ?? 'N/A') . '</div>
                    </td>
                    <td>' . htmlspecialchars($row['title']) . '</td>
                    <td>' . INST_CURRENCY_SYMBOL . ' ' . number_format($row['total_amount'], 2) . '</td>
                    <td><span class="badge rounded-pill ' . $status_cls . ' fw-bold">' . strtoupper($row['status']) . '</span></td>
                    <td class="text-end pe-4">
                        <button type="button" class="btn btn-light btn-sm rounded-circle me-1" title="Print" data-fees-action="print-invoice" data-id="' . (int)$row['id'] . '"><i class="fas fa-print"></i></button>
                        <button type="button" class="btn btn-primary btn-sm rounded-pill px-3" data-fees-action="collect-payment" data-id="' . (int)$row['id'] . '">Collect</button>
                    </td>
                  </tr>';
        }
        echo '</tbody></table></div>';
    }
    exit;
}

// === CSV TEMPLATE DOWNLOAD ===
if (isset($_GET['action']) && $_GET['action'] === 'download_csv_template') {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="finance_import_template.csv"');
    header('Cache-Control: no-store, no-cache');
    header('Pragma: no-cache');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Voucher_ID', 'Session_Name', 'Student_Roll_No', 'Invoice_Title', 'Total_Amount', 'Paid_Amount', 'Due_Date_YYYY_MM_DD', 'Status(paid/unpaid/partial)']);
    fputcsv($output, ['V-10X99', '2025-2026', 'STD-1001', 'Arrears - Fall 2023', '5000.00', '5000.00', '2023-10-15', 'paid']);
    fputcsv($output, ['', '', 'STD-1002', 'Library Fine 2023', '200.00', '0.00', '2023-11-01', 'unpaid']);
    fclose($output);
    exit;
}

// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_email_enabled = !((isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false') || (isset($_ENV['SMTP_FINANCE']) && $_ENV['SMTP_FINANCE'] === 'false'));
$is_sms_enabled = !empty($sms_settings['enable_sms']) && ($sms_settings['enable_sms_fees'] ?? 1);



$structures = [];
$fee_plans = [];

// 1. Fetch Quick Fee Types
$q1 = "SELECT fs.*, d.name as dept_name, t.name as tech_name 
       FROM fee_structures fs 
       LEFT JOIN departments d ON fs.department_id = d.id 
       LEFT JOIN technologies t ON fs.technology_id = t.id 
       WHERE fs.institution_id = ? ORDER BY fs.sort_order ASC, fs.id DESC";
if ($stmt1 = $conn->prepare($q1)) {
    $stmt1->bind_param("i", $institution_id);
    $stmt1->execute();
    if ($res1 = $stmt1->get_result()) {
        while($r = $res1->fetch_assoc()) $structures[] = $r;
    }
    $stmt1->close();
}

// 2. Fetch Fee Plans
$q2 = "SELECT fp.*, d.name as dept_name, t.name as tech_name, asess.name as session_name
       FROM fee_plans fp
       LEFT JOIN departments d ON fp.department_id = d.id
       LEFT JOIN technologies t ON fp.technology_id = t.id
       LEFT JOIN academic_sessions asess ON fp.session_id = asess.id
       WHERE fp.institution_id = ? AND fp.is_active = 1
       ORDER BY fp.sort_order ASC, fp.id DESC";
if ($stmt2 = $conn->prepare($q2)) {
    $stmt2->bind_param("i", $institution_id);
    $stmt2->execute();
    if ($res2 = $stmt2->get_result()) {
        while ($r = $res2->fetch_assoc()) {
            $r['items'] = [];
            $fee_plans[$r['id']] = $r;
        }
    }
    $stmt2->close();
}

// 3. Fetch Line Items for Plans
if (!empty($fee_plans)) {
    $plan_ids = array_keys($fee_plans);
    $placeholders = implode(',', array_fill(0, count($plan_ids), '?'));
    $types = str_repeat('i', count($plan_ids));
    $q3 = "SELECT * FROM fee_plan_items WHERE plan_id IN ($placeholders) ORDER BY plan_id ASC, sort_order ASC";
    if ($stmt3 = $conn->prepare($q3)) {
        $stmt3->bind_param($types, ...$plan_ids);
        $stmt3->execute();
        if ($res3 = $stmt3->get_result()) {
            while ($r = $res3->fetch_assoc()) {
                if (isset($fee_plans[$r['plan_id']])) {
                    $fee_plans[$r['plan_id']]['items'][] = $r;
                }
            }
        }
        $stmt3->close();
    }
}
$fee_plans = array_values($fee_plans);

// FIX #10: Removed full student list query to prevent N+1/Memory issues. Using AJAX search instead.
// Previously this block fetched all active students into memory.
$all_students = [];

// 2b. Active Classes - FIXED SQL INJECTION (#1)
$class_list = [];
$class_stmt = $conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active' ORDER BY class_name ASC");
$class_stmt->bind_param("i", $institution_id);
$class_stmt->execute();
$c_res = $class_stmt->get_result();
if ($c_res) {
    while($r = $c_res->fetch_assoc()) $class_list[] = $r['class_name'];
}
$class_stmt->close();

// 2c. Fetch All Academic Sessions
$sessions = [];
$sess_stmt = $conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
$sess_stmt->bind_param("i", $institution_id);
$sess_stmt->execute();
$s_res = $sess_stmt->get_result();
while ($r = $s_res->fetch_assoc()) $sessions[] = $r;
$sess_stmt->close();

// 2. Invoices List - FIXED with Search Support & Pagination
$invoices = [];
$q_inv = trim($_GET['q_inv'] ?? '');
$filter_dt = $_GET['filter_dt'] ?? '';
$dt_parts = explode('_', $filter_dt);
$f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
$f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

// Pagination Setup
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 100;
$offset = ($page - 1) * $limit;

// Base query parts
$f_sess = $_GET['f_sess'] ?? '';
$f_view_id = intval($_GET['view_id'] ?? 0); 
$where_clauses = ["i.institution_id = ?", "(i.session_id = ? OR ? = -1)"];
$params = [$institution_id, $active_session_id, $active_session_id];
$types = "iii";

if ($f_view_id > 0) {
    $where_clauses[] = "i.id = ?";
    $params[] = $f_view_id;
    $types .= "i";
}

if (!empty($f_sess) && $f_sess !== 'all') {
    $where_clauses[] = "s.session_id = ?";
    $params[] = intval($f_sess);
    $types .= "i";
}

if ($q_inv !== '') {
    $q_inv_escaped = str_replace(['%', '_'], ['\\%', '\\_'], $q_inv);
    $search_val = "%" . $q_inv_escaped . "%";
    
    $where_clauses[] = "(i.consumer_number LIKE ? OR s.name LIKE ? OR CAST(i.id AS CHAR) LIKE ? OR s.roll_no LIKE ?)";
    $params[] = $search_val; 
    $params[] = $search_val; 
    $params[] = $search_val;
    $params[] = $search_val;
    $types .= "ssss";
}

if ($f_tech) {
    $where_clauses[] = "s.technology_id = ?";
    $params[] = $f_tech;
    $types .= "i";
} elseif ($f_dept) {
    $where_clauses[] = "t.dept_id = ?";
    $params[] = $f_dept;
    $types .= "i";
}

$where_sql = " WHERE " . implode(" AND ", $where_clauses);

// Count total records
$count_query = "SELECT COUNT(*) FROM fee_invoices i JOIN students s ON i.student_id = s.id LEFT JOIN technologies t ON s.technology_id = t.id " . $where_sql;
$count_stmt = $conn->prepare($count_query);
$count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_row()[0];
$total_pages = ceil($total_records / $limit);
$count_stmt->close();

// Fetch paginated results
$query = "SELECT i.*, s.name as student_name, s.class_name, s.roll_no, s.section, t.name as tech_name, d.name as dept_name 
          FROM fee_invoices i 
          JOIN students s ON i.student_id = s.id 
          LEFT JOIN technologies t ON s.technology_id = t.id 
          LEFT JOIN departments d ON t.dept_id = d.id 
          " . $where_sql . " 
          ORDER BY i.id DESC LIMIT ? OFFSET ?";

$params_paginated = array_merge($params, [$limit, $offset]);
$types_paginated = $types . "ii";

$inv_stmt = $conn->prepare($query);
$inv_stmt->bind_param($types_paginated, ...$params_paginated);
$inv_stmt->execute();
$res = $inv_stmt->get_result();
if ($res) {
    while($r = $res->fetch_assoc()) $invoices[] = $r;
}
$inv_stmt->close();

// 3. Stats - Updated to match current filters (Issue 13)
$stats = ['total_billed' => 0, 'total_collected' => 0, 'pending' => 0];
$stats_q = "SELECT SUM(i.total_amount) as total_billed, SUM(i.paid_amount) as total_collected 
            FROM fee_invoices i 
            JOIN students s ON i.student_id = s.id 
            LEFT JOIN technologies t ON s.technology_id = t.id
            " . $where_sql;

$stats_stmt = $conn->prepare($stats_q);
$stats_stmt->bind_param($types, ...$params);
$stats_stmt->execute();
$stat_res = $stats_stmt->get_result();

if ($stat_res) {
    $row = $stat_res->fetch_assoc();
    $stats['total_billed'] = $row['total_billed'] ?? 0;
    $stats['total_collected'] = $row['total_collected'] ?? 0;
    $stats['pending'] = max(0, $stats['total_billed'] - $stats['total_collected']);
}
$stats_stmt->close();

// 4. Departments & Programs
$departments = [];
$dept_stmt = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name ASC");
$dept_stmt->bind_param("i", $institution_id);
$dept_stmt->execute();
$dept_res = $dept_stmt->get_result();
while ($r = $dept_res->fetch_assoc()) {
    $r['programs'] = [];
    $departments[$r['id']] = $r;
}
$dept_stmt->close();

$prog_stmt = $conn->prepare("SELECT id, dept_id, name FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = ?) ORDER BY name ASC");
$prog_stmt->bind_param("i", $institution_id);
$prog_stmt->execute();
$prog_res = $prog_stmt->get_result();
while ($r = $prog_res->fetch_assoc()) {
    if (isset($departments[$r['dept_id']])) {
        $departments[$r['dept_id']]['programs'][] = $r;
    }
}
$prog_stmt->close();

// 5. FETCH EXPENSES (New)
$expenses = [];
$exp_stmt = $conn->prepare("SELECT e.*, u.name as added_by_name FROM expenses e LEFT JOIN users u ON e.added_by = u.id WHERE e.institution_id = ? AND (e.session_id = ? OR ? = -1) ORDER BY e.expense_date DESC LIMIT 50");
$exp_stmt->bind_param("iii", $institution_id, $active_session_id, $active_session_id);
$exp_stmt->execute();
$exp_res = $exp_stmt->get_result();
while ($r = $exp_res->fetch_assoc()) $expenses[] = $r;
$exp_stmt->close();

// 6. FETCH STAFF FOR PAYROLL (New)
$staff_list = [];
$staff_stmt = $conn->prepare("SELECT id, name, role FROM users WHERE institution_id = ? AND role IN ('staff','teacher','principal','hod','coordinator') ORDER BY name ASC");
$staff_stmt->bind_param("i", $institution_id);
$staff_stmt->execute();
$staff_res = $staff_stmt->get_result();
while ($r = $staff_res->fetch_assoc()) $staff_list[] = $r;
$staff_stmt->close();

// 7. FETCH PAYROLL LOGS (Improved with Avatars & Emails)
$payroll_history = [];
$pay_stmt = $conn->prepare("SELECT p.*, p.user_id as staff_user_id, u.name as staff_name, u.role as staff_role, u.email as staff_email FROM staff_payroll p JOIN users u ON p.user_id = u.id WHERE p.institution_id = ? ORDER BY p.payment_date DESC, p.id DESC LIMIT 100");
$pay_stmt->bind_param("i", $institution_id);
$pay_stmt->execute();
$pay_res = $pay_stmt->get_result();
while ($r = $pay_res->fetch_assoc()) $payroll_history[] = $r;
$pay_stmt->close();

// 7b. CALCULATE SALARY STATS (This Month)
$this_m = date('n'); $this_y = date('Y');
$sal_stats_stmt = $conn->prepare("SELECT SUM(net_salary) as total, COUNT(DISTINCT user_id) as staff_count, AVG(net_salary) as avg_sal FROM staff_payroll WHERE institution_id = ? AND month = ? AND year = ? AND status = 'paid'");
$sal_stats_stmt->bind_param("iii", $institution_id, $this_m, $this_y);
$sal_stats_stmt->execute();
$sal_stats = $sal_stats_stmt->get_result()->fetch_assoc();
$sal_stats_stmt->close();

// 8. CHART DATA: Last 6 Months (Feature #1)
$months = [];
$billed_data = [];
$collected_data = [];
$expense_chart_data = [];

$billed_data = array_fill(0, 6, 0);
$collected_data = array_fill(0, 6, 0);
$expense_chart_data = array_fill(0, 6, 0);

for ($i = 5; $i >= 0; $i--) {
    $months[] = (new DateTime("first day of -$i month", $inst_tz))->format('M Y');
}

// Single Query for Billed
$start_date = (new DateTime("first day of -5 month", $inst_tz))->format('Y-m-01');
$end_date = (new DateTime("last day of this month", $inst_tz))->format('Y-m-t');

// Get Aggregated Billed Data
$q1_sql = "SELECT DATE_FORMAT(i.due_date, '%b %Y') as m, SUM(i.total_amount) as total 
           FROM fee_invoices i 
           JOIN students s ON i.student_id = s.id 
           WHERE i.institution_id = ? AND i.due_date BETWEEN ? AND ?";

$q1_params = [$institution_id, $start_date, $end_date];
$q1_types = "iss";
if (!empty($f_sess) && $f_sess !== 'all') {
    $q1_sql .= " AND s.session_id = ?";
    $q1_params[] = intval($f_sess);
    $q1_types .= "i";
}
$q1_sql .= " GROUP BY DATE_FORMAT(i.due_date, '%Y-%m')";

$q1 = $conn->prepare($q1_sql);
$q1->bind_param($q1_types, ...$q1_params);
$q1->execute();
$res1 = $q1->get_result();
while($r = $res1->fetch_assoc()) {
    $key = array_search($r['m'], $months);
    if ($key !== false) $billed_data[$key] = (float)$r['total'];
}

// Get Aggregated Collected Data
$q2_sql = "SELECT DATE_FORMAT(i.due_date, '%b %Y') as m, SUM(i.paid_amount) as total 
           FROM fee_invoices i 
           JOIN students s ON i.student_id = s.id 
           WHERE i.institution_id = ? AND i.due_date BETWEEN ? AND ?";

$q2_params = [$institution_id, $start_date, $end_date];
$q2_types = "iss";
if (!empty($f_sess) && $f_sess !== 'all') {
    $q2_sql .= " AND s.session_id = ?";
    $q2_params[] = intval($f_sess);
    $q2_types .= "i";
}
$q2_sql .= " GROUP BY DATE_FORMAT(i.due_date, '%Y-%m')";

$q2 = $conn->prepare($q2_sql);
$q2->bind_param($q2_types, ...$q2_params);
$q2->execute();
$res2 = $q2->get_result();
while($r = $res2->fetch_assoc()) {
    $key = array_search($r['m'], $months);
    if ($key !== false) $collected_data[$key] = (float)$r['total'];
}

// Get Aggregated Expenses
$q3_sql = "SELECT DATE_FORMAT(expense_date, '%b %Y') as m, SUM(amount) as total 
           FROM expenses 
           WHERE institution_id = ? AND expense_date BETWEEN ? AND ? 
           GROUP BY DATE_FORMAT(expense_date, '%Y-%m')";
$q3 = $conn->prepare($q3_sql);
$q3->bind_param("iss", $institution_id, $start_date, $end_date);
$q3->execute();
$res3 = $q3->get_result();
while($r = $res3->fetch_assoc()) {
    $key = array_search($r['m'], $months);
    if ($key !== false) $expense_chart_data[$key] += (float)$r['total'];
}

// Get Aggregated Payroll
$q4_sql = "SELECT month, year, SUM(net_salary) as total 
           FROM staff_payroll 
           WHERE institution_id = ? 
           GROUP BY year, month";
$q4 = $conn->prepare($q4_sql);
$q4->bind_param("i", $institution_id);
$q4->execute();
$res4 = $q4->get_result();
while($r = $res4->fetch_assoc()) {
    $m_name = @date('M Y', mktime(0,0,0,$r['month'], 1, $r['year']));
    $key = array_search($m_name, $months);
    if ($key !== false) $expense_chart_data[$key] += (float)$r['total'];
}
$q1->close(); $q2->close(); $q3->close(); $q4->close();

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Finance & Fees - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style nonce="<?= CSP_NONCE ?>">
        input:-webkit-autofill,
        input:-webkit-autofill:hover, 
        input:-webkit-autofill:focus,
        input:-webkit-autofill:active {
            -webkit-box-shadow: 0 0 0 100px white inset !important;
            -webkit-text-fill-color: #333 !important;
            transition: background-color 5000s ease-in-out 0s;
        }
    </style>
</head>
<body>
<?php endif; ?>
<style nonce="<?= CSP_NONCE ?>">
    /* These styles must load even on AJAX requests to ensure premium UI */
    .stat-card {
        background: #ffffff !important; 
        border-radius: 16px; 
        padding: 24px;
        box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -1px rgba(0,0,0,0.03);
        border: 1px solid #eef2f7;
        height: 100%;
        position: relative;
    }
    .stat-card:hover {
        /* Effects removed as per user request */
    }
    .stat-card::before {
        display: none;
    }
    
    .stat-label {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-weight: 700;
        color: #64748b;
        margin-bottom: 8px;
    }
    .stat-value {
        font-size: 1.4rem;
        font-weight: 600;
        letter-spacing: -0.5px;
    }

    .nav-pills .nav-link.active { background-color: #4B49AC; }
    .nav-pills .nav-link { color: #666; font-weight: 600; }
    
    .inv-status { font-size: 0.8rem; padding: 4px 10px; border-radius: 20px; font-weight: 700; text-transform: uppercase; }
    .st-unpaid { background-color: #fee2e2; color: #ef4444; }
    .st-paid { background-color: #dcfce7; color: #16a34a; }
    .st-partial { background-color: #fef9c3; color: #ca8a04; }


    .head-header {
        font-weight: 800;
        letter-spacing: -0.5px;
        color: #1e293b;
    }
    
    /* Ensure the module canvas has depth */
    .finance-container {
        background-color: #F4F6FA !important;
        min-height: calc(100vh - 100px);
        margin: -24px;
        padding: 24px;
    }
    
    @media (max-width: 767.98px) {
        .finance-container {
            margin: 0px !important;
            padding: 16px 8px !important;
            border-radius: 16px;
        }
    }

    /* Pro Search Components (FIX #13) */
    .pro-search-box {
        position: relative;
        width: 100%;
        max-width: 350px;
    }
    .pro-search-icon {
        position: absolute;
        left: 20px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
        font-size: 1.1rem;
        pointer-events: none;
        z-index: 5;
    }
    .pro-search-input {
        width: 100%;
        height: 48px;
        padding-left: 55px;
        padding-right: 20px;
        border-radius: 50px;
        border: 1px solid #e2e8f0;
        background-color: #fff;
        font-size: 0.95rem;
        color: #1e293b;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
        transition: all 0.2s ease;
    }
    .pro-search-input:focus {
        outline: none;
        border-color: #4B49AC;
        box-shadow: 0 0 0 4px rgba(75, 73, 172, 0.1);
    }

    /* Modern Method Picker (FIX #14) */
    .method-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 12px;
    }
    .method-card {
        background: white;
        border: 2px solid #eef2f7;
        border-radius: 16px;
        padding: 16px;
        cursor: pointer;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 8px;
        position: relative;
    }
    .method-card:hover {
        border-color: #4B49AC;
        background-color: rgba(75, 73, 172, 0.02);
        transform: translateY(-2px);
    }
    .method-card.active {
        border-color: #4B49AC;
        background-color: rgba(75, 73, 172, 0.05);
    }
    .method-card i {
        font-size: 1.5rem;
        color: #64748b;
        transition: color 0.2s;
    }
    .method-card span {
        font-size: 0.85rem;
        font-weight: 700;
        color: #1e293b;
    }
    .method-card.active i {
        color: #4B49AC;
    }
    .method-card.active::after {
        content: '\f058';
        font-family: 'Font Awesome 6 Free';
        font-weight: 900;
        position: absolute;
        top: 8px;
        right: 8px;
        color: #4B49AC;
        font-size: 1rem;
    }

    /* Compact Table Styles to prevent horizontal scroll (New) */
    .table-compact {
        font-size: 0.82rem;
    }
    .table-compact th {
        padding: 10px 8px !important;
        font-weight: 700;
        white-space: nowrap;
    }
    .table-compact td {
        padding: 8px 8px !important;
    }
    .badge-consumer {
        font-size: 0.7rem !important;
        padding: 2px 6px !important;
        letter-spacing: 0;
    }
    .btn-action-sm {
        width: 32px !important;
        height: 32px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        padding: 0 !important;
    }
    .btn-action-sm i {
        font-size: 0.75rem !important;
    }

    @media (max-width: 767.98px) {
        .btn-filter-mobile {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            font-size: 0.7rem !important;
            padding: 8px 12px !important;
            height: 34px !important;
            width: auto !important;
            border-radius: 30px !important;
            white-space: nowrap !important;
        }
        .btn-filter-mobile i {
            font-size: 0.8rem !important;
            margin-right: 5px !important;
        }
        .btn-filter-mobile.refresh-btn {
            width: 34px !important;
            padding: 0 !important;
        }
        .btn-filter-mobile span {
            display: inline-block !important;
        }
    }
</style>

    <style nonce="<?= CSP_NONCE ?>">
        .action-bar {
            position: fixed;
            bottom: 30px;
            left: 50%;
            transform: translateX(-50%) translateY(100px);
            z-index: 1050;
            background: #ffffff;
            border-radius: 50px;
            padding: 10px 25px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            display: flex;
            align-items: center;
            gap: 15px;
            border: 1px solid #e2e8f0;
            opacity: 0;
            pointer-events: none;
        }
        .action-bar.active {
            transform: translateX(-50%) translateY(0);
            opacity: 1;
            pointer-events: all;
        }
        .action-btn {
            border: none;
            background: transparent;
            color: #64748b;
            font-size: 0.9rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 20px;
            transition: all 0.2s;
        }
        .action-btn:hover {
            background-color: #f1f5f9;
            color: #1e293b;
        }
        .action-btn.delete:hover {
            background-color: #fee2e2;
            color: #ef4444;
        }
        .fees-page-icon { font-size: 1.8rem; }
        .fees-chart-box { height: 250px; width: 100%; }
        .fees-section-badge { font-size: 0.75rem; }
        .fees-plan-icon-box { width: 38px; height: 38px; }
        .fees-plan-title { font-size: 0.92rem; }
        .fees-plan-badge { font-size: 0.65rem; }
        .fees-session-badge { font-size: 0.6rem; }
        .fees-plan-action-icon { font-size: 0.7rem; }
        .fees-plan-total-wrap { border-color: #f1f5f9 !important; }
        .fees-plan-total-label { letter-spacing: 0.5px; font-size: 0.65rem; }
        .fees-plan-total { font-size: 1.35rem; }
        .fees-plan-items { max-height: 180px; overflow-y: auto; }
        .fees-plan-item { border-color: #f8fafc !important; }
        .fees-opt-badge { font-size: 0.55rem; }
        .fees-plan-meta { background: #f8fafc; font-size: 0.72rem; }
        .fees-category-title { letter-spacing: 0.8px; }
        .fees-quick-title { font-size: 0.9rem; line-height: 1.3; }
        .fees-quick-action-btn { width: 28px; height: 28px; }
        .fees-quick-action-icon { font-size: 0.65rem; }
        .fees-quick-amount { font-size: 1.15rem; }
        .fees-quick-desc { font-size: 0.75rem; }
        .fees-quick-badge { font-size: 0.65rem; }
        .fees-quick-meta { font-size: 0.72rem; }
        .fees-empty-icon { font-size: 3rem; opacity: 0.3; }
        .fees-plan-admission { background: #e0f2fe; color: #0ea5e9; }
        .fees-plan-tuition { background: #ede9fe; color: #7c3aed; }
        .fees-plan-monthly { background: #dcfce7; color: #16a34a; }
        .fees-plan-scholarship { background: #fef3c7; color: #d97706; }
        .fees-plan-supplementary { background: #fce7f3; color: #db2777; }
        .fees-plan-custom { background: #f1f5f9; color: #64748b; }
        .fees-plan-text-admission { color: #0ea5e9; }
        .fees-plan-text-tuition { color: #7c3aed; }
        .fees-plan-text-monthly { color: #16a34a; }
        .fees-plan-text-scholarship { color: #d97706; }
        .fees-plan-text-supplementary { color: #db2777; }
        .fees-plan-text-custom { color: #64748b; }
        .fees-stat-warning { color: #f59e0b; }
        .fees-cover-img { object-fit: cover; }
        .fees-icon-45 { width: 45px; height: 45px; }
        .fees-icon-40 { width: 40px; height: 40px; }
        .fees-icon-50 { width: 50px; height: 50px; min-width: 50px; }
        .fees-icon-60 { width: 60px; height: 60px; }
        .fees-voucher-logo-box { width: 80px; height: 80px; display: flex; align-items: center; justify-content: center; }
        .fees-voucher-logo-img { max-width: 100%; max-height: 100%; object-fit: contain; }
        .fees-z2 { z-index: 2; }
        .fees-muted-title { color: #cbd5e1; }
        .fees-bg-invoice-icon { font-size: 10rem; bottom: -30px; right: -40px; z-index: 1; }
        .fees-payment-student { font-size: 1.1rem; }
        .fees-field-kicker { font-size: 0.65rem; letter-spacing: 0.5px; }
        .fees-break-ref { word-break: break-all; line-height: 1.2; }
        .fees-pay-prefix { border-radius: 12px 0 0 12px; }
        .fees-pay-input { border-radius: 0 12px 12px 0; }
        .fees-submit-wide { letter-spacing: 0.5px; }
        .fees-plan-editor-box { border-color: #eef2f7 !important; }
        .fees-plan-editor-head { background: #f8fafc; font-size: 0.68rem; letter-spacing: 0.5px; gap: 8px; }
        .fees-student-dropdown { z-index: 1050; max-height: 250px; overflow-y: auto; }
        .fees-dates-container { max-height: 300px; overflow-y: auto; }
        .fees-date-number { min-width: 30px; }
        .fees-date-amount { min-width: 80px; text-align: right; }
        .fees-small-note { font-size: 0.65rem; }
        .fees-summary-kicker { font-size: 0.7rem; letter-spacing: 0.5px; }
        .fees-table-head { background: #f8fafc; }
        .fees-table-muted-small { font-size: 0.75rem; }
        .fees-discount-note,
        .fees-status-small { font-size: 0.65rem; }
        .vr-divider {
            width: 1px;
            height: 24px;
            background-color: #cbd5e1;
            margin: 0 5px;
        }
    </style>
<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<div class="finance-container">
<div class="container-fluid px-2 px-md-4 pt-4">
    <div class="d-md-flex align-items-center justify-content-between gap-3 mb-4">
        <div class="mb-3 mb-md-0">
            <h2 class="head-header d-flex align-items-center gap-3 mb-1">
                <i class="fas fa-coins text-primary fees-page-icon"></i>
                Finance Dashboard
            </h2>
            <p class="text-secondary mb-0 small"><i class="fas fa-globe me-1"></i> Fee Structures, Expenses, Payroll &amp; Settings</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary rounded-pill shadow-sm px-4" data-fees-action="load-module" data-module="fee_invoices.php">
                <i class="fas fa-file-invoice-dollar me-2"></i>Go to Invoices
            </button>
        </div>
    </div>

<style nonce="<?= CSP_NONCE ?>">
@media (max-width: 767.98px) {
    .action-scroll-container {
        display: grid !important;
        grid-template-columns: repeat(3, 1fr) !important;
        gap: 5px !important;
        padding: 0 !important;
        margin: 0 !important;
        width: 100% !important;
    }
    .action-scroll-container .btn {
        display: flex !important;
        flex-direction: column !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 4px !important;
        padding: 8px 2px !important;
        font-size: 0.58rem !important;
        font-weight: 800 !important;
        text-transform: uppercase;
        border-radius: 10px !important;
        height: 65px !important;
        width: 100% !important;
        line-height: 1.1 !important;
        box-shadow: 0 2px 4px rgba(0,0,0,0.05) !important;
        white-space: normal !important;
        text-align: center !important;
    }
    .action-scroll-container .btn i {
        margin-right: 0 !important;
        font-size: 1.1rem !important;
    }
    .action-scroll-container .btn span {
        display: block !important;
    }
}
</style>

    <!-- STATS & ANALYTICS SECTION -->
    <div class="row g-4 mb-4">
        <!-- Stats Cards (Left) -->
        <div class="col-lg-4">
            <div class="row g-3 h-100">
                <div class="col-12">
                    <div class="stat-card">
                        <div class="stat-label">Total Billed</div>
                        <div class="stat-value text-dark"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($stats['total_billed'] ?? 0, 2); ?></div>

                    </div>
                </div>
                <div class="col-12">
                    <div class="stat-card">
                        <div class="stat-label">Collected</div>
                        <div class="stat-value text-success"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($stats['total_collected'] ?? 0, 2); ?></div>

                    </div>
                </div>
                <div class="col-12">
                    <div class="stat-card">
                        <div class="stat-label">Pending</div>
                        <div class="stat-value text-danger"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($stats['pending'] ?? 0, 2); ?></div>

                    </div>
                </div>
            </div>
        </div>

        <!-- Chart (Right) -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 h-100 analytics-card">
                <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="fas fa-chart-line me-2 text-primary"></i>Revenue Trends (6 Months)
                    </h6>
                    <span class="badge bg-light text-secondary rounded-pill fw-normal px-3 py-1 small">Realtime</span>
                </div>
                <div class="card-body">
                     <div class="fees-chart-box">
                         <canvas id="revenueChart"></canvas>
                     </div>
                </div>
            </div>
        </div>
    </div>

    <script nonce="<?= CSP_NONCE ?>">
    (function() {
        const initChart = () => {
            const canvas = document.getElementById('revenueChart');
            if (!canvas) return;
            const ctx = canvas.getContext('2d');
            
            // Gradients
            let grade1 = ctx.createLinearGradient(0, 0, 0, 250);
            grade1.addColorStop(0, 'rgba(75, 73, 172, 0.2)');
            grade1.addColorStop(1, 'rgba(75, 73, 172, 0)');
            
            let grade2 = ctx.createLinearGradient(0, 0, 0, 250);
            grade2.addColorStop(0, 'rgba(16, 185, 129, 0.2)');
            grade2.addColorStop(1, 'rgba(16, 185, 129, 0)');

            let grade3 = ctx.createLinearGradient(0, 0, 0, 250);
            grade3.addColorStop(0, 'rgba(239, 68, 68, 0.2)');
            grade3.addColorStop(1, 'rgba(239, 68, 68, 0)');

            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode($months); ?>,
                    datasets: [
                        {
                            label: 'Billed',
                            data: <?php echo json_encode($billed_data); ?>,
                            borderColor: '#4B49AC',
                            backgroundColor: grade1,
                            borderWidth: 2,
                            fill: true,
                            tension: 0.4,
                            pointRadius: 3
                        },
                        {
                            label: 'Collected',
                            data: <?php echo json_encode($collected_data); ?>,
                            borderColor: '#10b981',
                            backgroundColor: grade2,
                            borderWidth: 2,
                            fill: true,
                            tension: 0.4,
                            pointRadius: 3
                        },
                        {
                            label: 'Expenses',
                            data: <?php echo json_encode($expense_chart_data); ?>,
                            borderColor: '#ef4444',
                            backgroundColor: grade3,
                            borderWidth: 2,
                            fill: true,
                            tension: 0.4,
                            pointRadius: 3
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { 
                        legend: { position: 'top', align: 'end', labels: { boxWidth: 10, usePointStyle: true } },
                        tooltip: { backgroundColor: '#fff', titleColor: '#333', bodyColor: '#666', borderColor: '#eee', borderWidth: 1 }
                    },
                    scales: {
                        y: { beginAtZero: true, grid: { borderDash: [2, 4], color: '#f0f0f0' }, ticks: { callback: v => '<?php echo INST_CURRENCY_CODE; ?> ' + v/1000 + 'k' } },
                        x: { grid: { display: false } }
                    }
                }
            });
        };
        
        // Wait for next tick to ensure canvas is in DOM
        setTimeout(initChart, 100);
    })();
    </script>

    <!-- Tabs -->
    <ul class="nav nav-pills mb-4 gap-2" id="financeTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link <?php echo $active_tab == 'structures' ? 'active' : ''; ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#structures">Fee Structures</button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?php echo $active_tab == 'expenses' ? 'active' : ''; ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#expenses">Expenses</button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?php echo $active_tab == 'salary' ? 'active' : ''; ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#salary">Staff Salary</button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?php echo $active_tab == 'settings' ? 'active' : ''; ?> rounded-pill px-4" data-bs-toggle="tab" data-bs-target="#settings">Payment Settings</button>
        </li>
    </ul>

    <div class="tab-content">

        <!-- FEE STRUCTURE TAB -->
        <div class="tab-pane fade <?php echo ($active_tab == 'structures' || !in_array($active_tab, ['structures','expenses','salary','settings'])) ? 'show active' : ''; ?>" id="structures">

            <!-- ── SECTION HEADER ─────────────────────────────── -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h5 class="fw-bold mb-0 text-dark">Fee Management</h5>
                    <p class="text-muted small mb-0">Manage fee plans, categories and quick fee types for your institution.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary rounded-pill shadow-sm px-4" data-fees-action="open-plan-modal">
                        <i class="fas fa-layer-group me-2"></i>Create Fee Plan
                    </button>
                    <button type="button" class="btn btn-outline-primary rounded-pill px-4" data-fees-action="open-structure-modal">
                        <i class="fas fa-plus me-2"></i>Quick Fee Type
                    </button>
                </div>
            </div>

            <?php if (!empty($fee_plans)): ?>
            <!-- ── FEE PLANS SECTION ───────────────────────────── -->
            <div class="mb-5">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="badge rounded-pill bg-primary px-3 py-2 fw-bold fees-section-badge">FEE PLANS</span>
                    <small class="text-muted">Grouped multi-line fee structures (e.g. Admission Package, Tuition Breakdown)</small>
                </div>
                <div class="row g-3">
                    <?php
                    $plan_type_meta = [
                        'admission'    => ['label'=>'Admission',    'color'=>'#0ea5e9', 'bg'=>'#e0f2fe', 'icon'=>'fa-door-open'],
                        'tuition'      => ['label'=>'Tuition',      'color'=>'#7c3aed', 'bg'=>'#ede9fe', 'icon'=>'fa-graduation-cap'],
                        'monthly'      => ['label'=>'Monthly',      'color'=>'#16a34a', 'bg'=>'#dcfce7', 'icon'=>'fa-calendar-alt'],
                        'scholarship'  => ['label'=>'Scholarship',  'color'=>'#d97706', 'bg'=>'#fef3c7', 'icon'=>'fa-star'],
                        'supplementary'=> ['label'=>'Supplementary','color'=>'#db2777', 'bg'=>'#fce7f3', 'icon'=>'fa-file-alt'],
                        'custom'       => ['label'=>'Custom',       'color'=>'#64748b', 'bg'=>'#f1f5f9', 'icon'=>'fa-tag'],
                    ];
                    ?>
                    <?php foreach ($fee_plans as $plan):
                        $meta  = $plan_type_meta[$plan['plan_type']] ?? $plan_type_meta['custom'];
                        $planClass = array_key_exists($plan['plan_type'], $plan_type_meta) ? $plan['plan_type'] : 'custom';
                        $total = array_sum(array_column($plan['items'], 'amount'));
                    ?>
                    <div class="col-md-6 col-xl-4">
                        <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
                            <div class="card-body p-0">
                                <!-- Plan Header -->
                                <div class="d-flex justify-content-between align-items-start p-3 pb-2">
                                    <div class="d-flex align-items-center gap-2 flex-grow-1 me-2">
                                        <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fees-plan-icon-box fees-plan-<?php echo $planClass; ?>">
                                            <i class="fas <?php echo $meta['icon']; ?> small"></i>
                                        </div>
                                        <div>
                                            <h6 class="fw-bold mb-0 text-dark fees-plan-title"><?php echo htmlspecialchars($plan['name']); ?></h6>
                                            <div class="d-flex align-items-center gap-1">
                                                <span class="badge rounded-pill small fw-normal fees-plan-badge fees-plan-<?php echo $planClass; ?>"><?php echo $meta['label']; ?></span>
                                                <?php if (!empty($plan['session_name'])): ?>
                                                    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-10 rounded-pill fees-session-badge"><?php echo htmlspecialchars($plan['session_name']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-sm btn-light text-primary rounded-circle" data-fees-action="open-clone-modal" data-id="<?php echo (int)$plan['id']; ?>" data-name="<?php echo htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8'); ?>" title="Clone Plan"><i class="fas fa-copy fees-plan-action-icon"></i></button>
                                        <button type="button" class="btn btn-sm btn-light text-primary rounded-circle" data-fees-action="open-plan-modal" data-id="<?php echo (int)$plan['id']; ?>" title="Edit Plan"><i class="fas fa-pen fees-plan-action-icon"></i></button>
                                        <button type="button" class="btn btn-sm btn-light text-danger rounded-circle" data-fees-action="delete-plan" data-id="<?php echo (int)$plan['id']; ?>" title="Delete Plan"><i class="fas fa-trash fees-plan-action-icon"></i></button>
                                    </div>
                                </div>

                                <!-- Total -->
                                <div class="text-center py-2 border-top border-bottom mx-3 fees-plan-total-wrap">
                                    <div class="small text-muted fw-bold text-uppercase fees-plan-total-label">Total Package</div>
                                    <div class="fw-bold fees-plan-total fees-plan-text-<?php echo $planClass; ?>"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total, 2); ?></div>
                                </div>

                                <!-- Line Items -->
                                <div class="p-3 pt-2">
                                    <?php if (!empty($plan['items'])): ?>
                                    <div class="d-flex flex-column gap-1 fees-plan-items">
                                        <?php foreach ($plan['items'] as $item): ?>
                                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom fees-plan-item">
                                            <div class="d-flex align-items-center gap-1">
                                                <?php if (!$item['is_mandatory']): ?>
                                                <span class="badge bg-light text-muted fees-opt-badge">OPT</span>
                                                <?php endif; ?>
                                                <span class="text-dark small"><?php echo htmlspecialchars($item['label']); ?></span>
                                            </div>
                                            <span class="fw-bold small text-dark"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($item['amount'], 0); ?></span>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php else: ?>
                                    <p class="text-muted small text-center my-2">No items yet.</p>
                                    <?php endif; ?>
                                </div>

                                <!-- Meta Footer -->
                                <?php if ($plan['applies_to_class'] || $plan['dept_name'] || $plan['tech_name']): ?>
                                <div class="px-3 pb-3">
                                    <div class="p-2 rounded-3 small text-muted fees-plan-meta">
                                        <?php if ($plan['tech_name']): ?>
                                            <i class="fas fa-microchip me-1"></i><?php echo htmlspecialchars($plan['tech_name']); ?>
                                        <?php elseif ($plan['dept_name']): ?>
                                            <i class="fas fa-building me-1"></i><?php echo htmlspecialchars($plan['dept_name']); ?>
                                        <?php endif; ?>
                                        <?php if ($plan['applies_to_class']): ?>
                                            <i class="fas fa-users ms-2 me-1"></i><?php echo htmlspecialchars($plan['applies_to_class']); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- ── QUICK FEE TYPES (fee_structures) ──────────────── -->
            <?php if (!empty($structures)): ?>
            <div>
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="badge rounded-pill bg-secondary bg-opacity-10 text-secondary px-3 py-2 fw-bold fees-section-badge">QUICK FEE TYPES</span>
                    <small class="text-muted">Simple single-amount fee types used for bulk invoice generation</small>
                </div>
                <?php
                // Group by category
                $grouped = [];
                foreach ($structures as $st) {
                    $cat = $st['category'] ?? 'General';
                    $grouped[$cat][] = $st;
                }
                ?>
                <?php foreach ($grouped as $cat_name => $cat_structures): ?>
                <div class="mb-4">
                    <?php if (count($grouped) > 1): ?>
                    <h6 class="fw-bold text-secondary text-uppercase small mb-2 fees-category-title"><?php echo htmlspecialchars($cat_name); ?></h6>
                    <?php endif; ?>
                    <div class="row g-3">
                        <?php foreach ($cat_structures as $st): ?>
                        <div class="col-md-4 col-lg-3">
                            <div class="card h-100 border-0 shadow-sm rounded-4 <?php echo !($st['is_active'] ?? 1) ? 'opacity-50' : ''; ?>">
                                <div class="card-body p-3">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h6 class="fw-bold text-dark mb-0 fees-quick-title"><?php echo htmlspecialchars($st['title']); ?></h6>
                                        <div class="d-flex gap-1">
                                            <button class="btn btn-sm btn-light text-primary rounded-circle p-1 fees-quick-action-btn"
                                                data-fees-action="open-edit-structure-modal" data-structure='<?php echo htmlspecialchars(json_encode($st), ENT_QUOTES, 'UTF-8'); ?>' title="Edit">
                                                <i class="fas fa-pen fees-quick-action-icon"></i>
                                            </button>
                                            <button class="btn btn-sm btn-light text-danger rounded-circle p-1 fees-quick-action-btn"
                                                data-fees-action="delete-structure" data-id="<?php echo (int)$st['id']; ?>" title="Delete">
                                                <i class="fas fa-trash fees-quick-action-icon"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="fw-bold text-primary mb-2 fees-quick-amount"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($st['amount'], 2); ?></div>
                                    <?php if (!empty($st['description'])): ?>
                                    <p class="text-muted small mb-2 fees-quick-desc"><?php echo htmlspecialchars($st['description']); ?></p>
                                    <?php endif; ?>
                                    <div class="d-flex justify-content-between align-items-center border-top pt-2 mt-1">
                                        <span class="badge bg-light text-secondary border fees-quick-badge"><?php echo ucfirst(str_replace('_',' ',$st['frequency'])); ?></span>
                                        <div class="text-muted fees-quick-meta">
                                            <?php if ($st['tech_name']): ?>
                                                <i class="fas fa-microchip me-1"></i><?php echo htmlspecialchars($st['tech_name']); ?>
                                            <?php elseif ($st['dept_name']): ?>
                                                <i class="fas fa-building me-1"></i><?php echo htmlspecialchars($st['dept_name']); ?>
                                            <?php else: ?>
                                                <i class="fas fa-users me-1"></i>All
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <?php if (empty($fee_plans)): ?>
            <div class="text-center py-5">
                <div class="mb-3"><i class="fas fa-layer-group text-muted fees-empty-icon"></i></div>
                <h5 class="fw-bold text-muted">No Fee Structures Yet</h5>
                <p class="text-secondary small">Create a <strong>Fee Plan</strong> for complex, grouped fee breakdowns (e.g. Admission Package)<br>or a <strong>Quick Fee Type</strong> for simple recurring fees (e.g. Monthly Tuition).</p>
                <div class="d-flex justify-content-center gap-2 mt-3">
                    <button type="button" class="btn btn-primary rounded-pill px-4" data-fees-action="open-plan-modal"><i class="fas fa-layer-group me-2"></i>Create Fee Plan</button>
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-fees-action="open-structure-modal"><i class="fas fa-plus me-2"></i>Quick Fee Type</button>
                </div>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>


        <!-- EXPENSES TAB -->
        <div class="tab-pane fade <?php echo $active_tab == 'expenses' ? 'show active' : ''; ?>" id="expenses">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h5 class="fw-bold mb-0">Expense Tracker</h5>
                        <button type="button" class="btn btn-primary rounded-pill shadow-sm" data-fees-action="open-expense-modal">
                            <i class="fas fa-plus me-2"></i>Record Expense
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle table-compact">
                            <thead class="bg-light">
                                <tr class="text-uppercase small fw-bold">
                                    <th>Date</th>
                                    <th>Title</th>
                                    <th>Category</th>
                                    <th>Amount</th>
                                    <th>Added By</th>
                                    <th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($expenses)): ?>
                                    <tr><td colspan="6" class="text-center py-4 text-muted">No expenses recorded yet.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($expenses as $exp): ?>
                                    <tr>
                                        <td><?php echo date('M d, Y', strtotime($exp['expense_date'])); ?></td>
                                        <td><div class="fw-bold"><?php echo htmlspecialchars($exp['title']); ?></div></td>
                                        <td><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($exp['category']); ?></span></td>
                                        <td class="fw-bold text-danger"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($exp['amount'], 2); ?></td>
                                        <td class="small"><?php echo htmlspecialchars($exp['added_by_name'] ?? 'System'); ?></td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-white text-danger border rounded-circle" data-fees-action="delete-expense" data-id="<?php echo (int)$exp['id']; ?>">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- STAFF SALARY TAB -->
        <div class="tab-pane fade <?php echo $active_tab == 'salary' ? 'show active' : ''; ?>" id="salary">
            <!-- Salary Quick Stats -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="stat-card border-0 shadow-sm">
                        <div class="stat-label">Payroll (<?php echo date('F'); ?>)</div>
                        <div class="stat-value text-primary"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($sal_stats['total'] ?? 0, 2); ?></div>
                        <div class="small text-muted mt-1"><i class="fas fa-calendar-check me-1"></i> Current period</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card border-0 shadow-sm">
                        <div class="stat-label">Staff Members Paid</div>
                        <div class="stat-value text-success"><?php echo $sal_stats['staff_count'] ?? 0; ?> <small class="fw-normal text-muted fs-6">/ <?php echo count($staff_list); ?></small></div>
                        <div class="small text-muted mt-1"><i class="fas fa-users me-1"></i> This month</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card border-0 shadow-sm">
                        <div class="stat-label">Average Net Salary</div>
                        <div class="stat-value fees-stat-warning"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($sal_stats['avg_sal'] ?? 0, 0); ?></div>
                        <div class="small text-muted mt-1"><i class="fas fa-calculator me-1"></i> Month average</div>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm rounded-4">
                        <div class="card-body p-4">
                            <h5 class="fw-bold mb-3 d-flex align-items-center">
                                <i class="fas fa-hand-holding-usd text-primary me-2"></i>Pay Staff
                            </h5>
                            <form id="payrollForm" data-ajax-self data-fees-submit="record-salary">
                                <input type="hidden" name="action" value="record_salary">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="mb-3">
                                    <label class="form-label small fw-bold text-secondary">Select Staff Member</label>
                                    <select class="form-select rounded-3 border-0 bg-light fw-bold" name="user_id" id="salaryStaffSelect" required>
                                        <option value="">Choose...</option>
                                        <?php if(empty($staff_list)): ?>
                                            <option disabled>No staff members found.</option>
                                        <?php else: ?>
                                            <?php foreach ($staff_list as $stf): ?>
                                                <option value="<?php echo $stf['id']; ?>"><?php echo htmlspecialchars($stf['name']); ?> (<?php echo ucfirst($stf['role']); ?>)</option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold text-secondary">Month</label>
                                        <select class="form-select rounded-3 border-0 bg-light fw-bold" name="month" required>
                                            <?php for($m=1; $m<=12; $m++): ?>
                                                <option value="<?php echo $m; ?>" <?php echo $m == date('n') ? 'selected' : ''; ?>><?php echo date('F', mktime(0,0,0,$m,1)); ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-bold text-secondary">Year</label>
                                        <input type="number" class="form-control rounded-3 border-0 bg-light fw-bold" name="year" value="<?php echo date('Y'); ?>" required>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-bold text-secondary">Net Salary (<?php echo INST_CURRENCY_SYMBOL; ?>)</label>
                                    <div class="input-group">
                                        <span class="input-group-text border-0 bg-light text-muted fw-bold"><?php echo INST_CURRENCY_SYMBOL; ?></span>
                                        <input type="number" step="0.01" class="form-control rounded-end-3 border-0 bg-light fw-bold" name="net_salary" id="salaryAmountInput" required>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-bold text-secondary">Remarks</label>
                                    <textarea class="form-control rounded-3 border-0 bg-light" name="remarks" rows="2" placeholder="Bonus, deductions, or general notes..."></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 shadow-sm fw-bold">
                                    <i class="fas fa-check-circle me-2"></i>Confirm Payment
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card border-0 shadow-sm rounded-4 h-100">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <h5 class="fw-bold mb-0">Payroll History</h5>
                                <div class="btn-group">
                                    <button type="button" class="btn btn-sm btn-light border-0 rounded-start-pill px-3" data-fees-action="export-payroll" data-format="excel">
                                        <i class="fas fa-file-excel me-1 text-success"></i>Excel
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light border-0 rounded-end-pill px-3" data-fees-action="export-payroll" data-format="pdf">
                                        <i class="fas fa-file-pdf me-1 text-danger"></i>PDF
                                    </button>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle table-compact">
                                    <thead class="bg-light">
                                        <tr class="text-uppercase small fw-bold text-secondary">
                                            <th>Staff Member</th>
                                            <th>Period</th>
                                            <th>Amount</th>
                                            <th>Paid On</th>
                                            <th>Status</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($payroll_history)): ?>
                                            <tr><td colspan="6" class="text-center py-5 text-muted">
                                                <i class="fas fa-receipt d-block mb-2 fs-2 opacity-25"></i>
                                                No payroll records found.
                                            </td></tr>
                                        <?php else: ?>
                                            <?php foreach ($payroll_history as $pay): 
                                                $email_hash = md5($pay['staff_email'] ?? '');
                                                $fallback = "https://ui-avatars.com/api/?name=" . urlencode($pay['staff_name']) . "&background=4B49AC&color=fff&size=64";
                                                
                                                // Dynamic Avatar Detection
                                                $avatarPath = '';
                                                $absAvatarDir = __DIR__ . '/../uploads/avatars/';
                                                foreach (['jpg', 'jpeg', 'png', 'webp', 'gif'] as $ext) {
                                                    if (file_exists($absAvatarDir . $email_hash . '.' . $ext)) {
                                                        $avatarPath = 'api/view_avatar.php?user_id=' . (int)$pay['staff_user_id'] . '&v=' . rawurlencode((string)filemtime($absAvatarDir . $email_hash . '.' . $ext));
                                                        break;
                                                    }
                                                }
                                                $displayPic = !empty($avatarPath) ? $avatarPath : $fallback;

                                                $status_cls = 'bg-success';
                                                $status_lbl = 'Paid';
                                                if($pay['status'] === 'voided') {
                                                    $status_cls = 'bg-danger';
                                                    $status_lbl = 'Void';
                                                }
                                            ?>
                                            <tr class="<?php echo $pay['status'] === 'voided' ? 'opacity-50 grayscale' : ''; ?>">
                                                <td>
                                                    <div class="d-flex align-items-center gap-3">
                                                        <img src="<?php echo $displayPic; ?>" 
                                                             class="rounded-circle border" width="36" height="36" 
                                                             class="fees-cover-img">
                                                        <div>
                                                            <div class="fw-bold mb-0 text-dark"><?php echo htmlspecialchars($pay['staff_name']); ?></div>
                                                            <div class="small text-muted text-capitalize"><?php echo str_replace('_', ' ', $pay['staff_role']); ?></div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="fw-bold text-secondary"><?php echo date('F Y', mktime(0,0,0,$pay['month'],1, $pay['year'])); ?></td>
                                                <td class="fw-bold text-primary"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($pay['net_salary'], 2); ?></td>
                                                <td class="small text-secondary"><?php echo date('M d, Y', strtotime($pay['payment_date'])); ?></td>
                                                <td><span class="badge <?php echo $status_cls; ?> text-white rounded-pill px-3"><?php echo $status_lbl; ?></span></td>
                                                <td class="text-end">
                                                    <div class="d-flex justify-content-end gap-1">
                                                        <button type="button" class="btn btn-action-sm btn-white border rounded-circle text-primary" title="Print Receipt" data-fees-action="print-salary-receipt" data-id="<?php echo (int)$pay['id']; ?>">
                                                            <i class="fas fa-print"></i>
                                                        </button>
                                                        <?php if ($pay['status'] !== 'voided'): ?>
                                                        <button type="button" class="btn btn-action-sm btn-white border rounded-circle text-danger" title="Void Payment" data-fees-action="void-salary" data-id="<?php echo (int)$pay['id']; ?>">
                                                            <i class="fas fa-ban"></i>
                                                        </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- PAYMENT SETTINGS TAB -->
        <div class="tab-pane fade <?php echo $active_tab == 'settings' ? 'show active' : ''; ?>" id="settings">
            <div class="row g-4">
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                        <div class="card-header bg-white border-bottom-0 pt-4 px-4 pb-0">
                            <div class="d-flex align-items-center gap-3">
                                <div class="bg-primary bg-opacity-10 text-primary rounded-4 d-flex align-items-center justify-content-center fees-icon-45">
                                    <i class="fas fa-university fs-5"></i>
                                </div>
                                <div>
                                    <h5 class="fw-bold mb-0 text-dark">Voucher & Bank Settings</h5>
                                    <p class="text-muted small mb-0">Configure your bank details for printed challans</p>
                                </div>
                            </div>
                        </div>
                        <div class="card-body p-4">
                            <form id="settingsForm" data-ajax-self data-fees-submit="save-settings" enctype="multipart/form-data">
                                <input type="hidden" name="action" value="save_settings">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                
                                <div class="row g-4">
                                    <div class="col-12">
                                        <label class="form-label fw-bold text-secondary small text-uppercase">Voucher Brand Logo</label>
                                        <div class="d-flex align-items-center gap-4 p-3 rounded-4 bg-light border border-dashed">
                                            <div class="bg-white rounded-3 p-2 shadow-sm border fees-voucher-logo-box">
                                                <?php if (!empty($institution['voucher_logo_url'])): ?>
                                                    <img src="../<?php echo htmlspecialchars($institution['voucher_logo_url']); ?>" alt="Voucher Logo" class="fees-voucher-logo-img">
                                                <?php else: ?>
                                                    <i class="fas fa-image text-muted fa-2x"></i>
                                                <?php endif; ?>
                                            </div>
                                            <div class="flex-grow-1">
                                                <input type="file" class="form-control form-control-sm border-0 bg-white" name="voucher_logo" accept="image/*">
                                                <div class="form-text x-small mt-2">Recommended: 300x120px PNG with transparency. Max 2MB.</div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-12">
                                        <label class="form-label fw-bold small text-secondary">BANKING INSTITUTION</label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light border-0"><i class="fas fa-landmark text-muted"></i></span>
                                            <input type="text" class="form-control border-0 bg-light fw-bold" name="bank_name" placeholder="e.g. Meezan Bank Limited" value="<?php echo htmlspecialchars($institution['bank_name'] ?? ''); ?>">
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label fw-bold small text-secondary">ACCOUNT TITLE</label>
                                        <input type="text" class="form-control border-0 bg-light fw-bold" name="account_title" placeholder="School Name" value="<?php echo htmlspecialchars($institution['account_title'] ?? ''); ?>">
                                    </div>
                                    
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold small text-secondary">IBAN / ACCOUNT NO</label>
                                        <input type="text" class="form-control border-0 bg-light fw-bold" name="account_number" placeholder="0101-0101-01" value="<?php echo htmlspecialchars($institution['account_number'] ?? ''); ?>">
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label fw-bold small text-secondary">CHALLAN INSTRUCTIONS</label>
                                        <textarea class="form-control border-0 bg-light" name="challan_notes" rows="2" placeholder="Note: Please deposit fee by 10th of every month."><?php echo htmlspecialchars($institution['challan_instructions'] ?? ''); ?></textarea>
                                    </div>
                                </div>

                                <hr class="my-5 opacity-10">

                                <div class="d-flex align-items-center gap-3 mb-4">
                                    <div class="bg-warning bg-opacity-10 text-warning rounded-4 d-flex align-items-center justify-content-center fees-icon-45">
                                        <i class="fas fa-clock fs-5"></i>
                                    </div>
                                    <div>
                                        <h5 class="fw-bold mb-0 text-dark">Late Fee Automation</h5>
                                        <p class="text-muted small mb-0">Define how overdue penalties are computed</p>
                                    </div>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-bold small text-muted">Policy Type</label>
                                        <select id="lateFeeType" class="form-select rounded-3 border-0 bg-light fw-bold" name="late_fee_type">
                                            <option value="fixed" <?php echo ($sms_settings['late_fee_type'] === 'fixed') ? 'selected' : ''; ?>>Fixed Fine</option>
                                            <option value="percentage" <?php echo ($sms_settings['late_fee_type'] === 'percentage') ? 'selected' : ''; ?>>% of Total</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-bold small text-muted">Fine Amount</label>
                                        <div class="input-group">
                                            <span class="input-group-text border-0 bg-light fw-bold text-muted" id="lateFeeUnit"><?php echo ($sms_settings['late_fee_type'] === 'percentage' ? '%' : INST_CURRENCY_SYMBOL); ?></span>
                                            <input type="number" step="0.01" class="form-control rounded-end-3 border-0 bg-light fw-bold" name="late_fee_value" value="<?php echo floatval($sms_settings['late_fee_value'] ?? 0); ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-bold small text-muted">Grace Days</label>
                                        <input type="number" class="form-control rounded-3 border-0 bg-light fw-bold" name="late_fee_grace" value="<?php echo intval($sms_settings['late_fee_grace_days'] ?? 0); ?>">
                                    </div>
                                </div>

                                <div class="mt-5">
                                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 fw-bold shadow-lg">
                                        <i class="fas fa-save me-2"></i>Apply Changes
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <!-- Help Card -->
                    <div class="card border-0 shadow-sm rounded-4 bg-dark text-white mb-4 overflow-hidden position-relative">
                        <div class="card-body p-4 position-relative fees-z2">
                            <h6 class="fw-bold text-primary mb-3">Professional Challans</h6>
                            <h4 class="fw-bold mb-3 fees-muted-title">Enterprise Billing</h4>
                            <p class="text-white text-opacity-75 small mb-4">Your students see these details when they view their fee vouchers online or download the PDF of the bank challan.</p>
                            
                            <ul class="list-unstyled small mb-0">
                                <li class="mb-2 d-flex gap-2 align-items-center"><i class="fas fa-check-circle text-success"></i> Centralized Ledger Integration</li>
                                <li class="mb-2 d-flex gap-2 align-items-center"><i class="fas fa-check-circle text-success"></i> Multi-Bank Support</li>
                                <li class="d-flex gap-2 align-items-center"><i class="fas fa-check-circle text-success"></i> Automated Penalty Calculation</li>
                            </ul>
                        </div>
                        <i class="fas fa-file-invoice position-absolute text-white opacity-10 fees-bg-invoice-icon"></i>
                    </div>

                    <!-- Historic Importer (Refined) -->
                    <div class="card border-0 shadow-sm rounded-4 bg-white border border-dashed border-success">
                        <div class="card-body p-4">
                            <div class="d-flex align-items-center gap-3 mb-4">
                                <div class="bg-success bg-opacity-10 text-success rounded-4 d-flex align-items-center justify-content-center fees-icon-45">
                                    <i class="fas fa-file-csv fs-5"></i>
                                </div>
                                <h5 class="fw-bold mb-0 text-dark">Data Import</h5>
                            </div>
                            <p class="text-muted small mb-4">Migrating from another software? Use our CSV importer to bring in historical records safely.</p>
                            
                            <form id="importFinanceForm" data-ajax-self data-fees-submit="import-historical-data" enctype="multipart/form-data">
                                <input type="hidden" name="action" value="import_historic_csv">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                
                                <div class="mb-3">
                                    <div class="p-3 bg-light rounded-4 border border-1 text-center py-4">
                                        <i class="fas fa-cloud-upload-alt text-muted fa-2x mb-2"></i>
                                        <input type="file" class="form-control form-control-sm" name="csv_file" accept=".csv" required>
                                    </div>
                                </div>
                                <div class="row g-2">
                                    <div class="col-3">
                                        <a href="fees.php?action=download_csv_template" target="_blank" class="btn btn-light w-100 rounded-4" title="Download CSV Template">
                                            <i class="fas fa-download"></i>
                                        </a>
                                    </div>
                                    <div class="col-9">
                                        <button type="submit" class="btn btn-success w-100 rounded-4 fw-bold">
                                            Start Import
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- Payment Modal -->
<!-- ... -->

<script nonce="<?= CSP_NONCE ?>">
function clearPaymentSettings() {
    const handleAction = function() {
        const pref = document.getElementById('pref_in');
        const key = document.getElementById('key_in');
        if(pref) pref.value = '';
        if(key) key.value = '';
        
        saveSettings({
            preventDefault: function(){},
            target: document.getElementById('settingsForm')
        });
    };

    window.smartConfirm('Remove Integration', 'Are you sure you want to remove the 1Bill integration? This will clear all payment settings.', handleAction);
}

function importHistoricalData(e) {
    e.preventDefault();
    const form = e.target;
    const formData = new FormData(form);
    
    const btn = form.querySelector('button[type="submit"]');
    const origBtnHtml = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Importing...';
    btn.disabled = true;

    fetch('fees.php', {
        method: 'POST',
        body: formData
    })
    .then(res => {
        const ct = res.headers.get('content-type') || '';
        if (!ct.includes('application/json')) {
            return res.text().then(t => { throw new Error('Unexpected server response. Check PHP logs.\n' + t.substring(0, 200)); });
        }
        return res.json();
    })
    .then(data => {
        btn.innerHTML = origBtnHtml;
        btn.disabled = false;
        
        if (data.status === 'success') {
            window.showToast(data.message, 'success', 7000);
            if (data.new_csrf) {
                const csrfInput = form.querySelector('[name="csrf_token"]');
                if (csrfInput) csrfInput.value = data.new_csrf;
                if (typeof window.updateCsrfState === 'function') window.updateCsrfState(data.new_csrf);
            }
            // Use SPA loadModule to avoid blank screen from full page reload
            setTimeout(() => {
                if (typeof loadModule === 'function') {
                    loadModule('fees.php?tab=settings', null, false);
                } else {
                    window.location.reload();
                }
            }, 3000);
        } else if (data.status === 'warning') {
            // Nothing was imported (all duplicates/failures) — just show warning, no reload
            window.showToast(data.message, 'warning', 10000);
            if (data.new_csrf) {
                const csrfInput = form.querySelector('[name="csrf_token"]');
                if (csrfInput) csrfInput.value = data.new_csrf;
                if (typeof window.updateCsrfState === 'function') window.updateCsrfState(data.new_csrf);
            }
        } else {
            window.showToast(data.message || 'Import failed. Please check your file.', 'error', 8000);
        }
    })
    .catch(err => {
        btn.innerHTML = origBtnHtml;
        btn.disabled = false;
        window.showToast('Network error during import. Please try again.', 'error', 8000);
        console.error('[Import Error]', err);
    });
}

// Kill Autofill on load
setTimeout(() => {
    const p = document.getElementById('pref_in');
    const k = document.getElementById('key_in');
    
    // Only clear if the original values were empty (i.e. browser filled them)
    if (p && !p.hasAttribute('value')) p.value = '';
    if (k && !k.hasAttribute('value')) k.value = '';
    
    // Re-check value specially for the empty string case from PHP
    <?php if(empty($institution['merchant_prefix'])): ?>
    if(p) p.value = '';
    <?php endif; ?>
    <?php if(empty($institution['api_key'])): ?>
    if(k) k.value = '';
    <?php endif; ?>
}, 500);

function toggleLateFeeUnit() {
    const type = document.getElementById('lateFeeType').value;
    const unitSpan = document.getElementById('lateFeeUnit');
    if (type === 'percentage') {
        unitSpan.textContent = '%';
    } else {
        unitSpan.textContent = '<?php echo INST_CURRENCY_SYMBOL; ?>';
    }
}
</script>

<!-- Payment Modal -->
<div class="modal fade" id="payModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
            <div class="modal-header border-0 bg-light py-3">
                <h5 class="modal-title fw-bold text-dark"><i class="fas fa-cash-register me-2 text-primary"></i>Collect Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <form data-ajax-self data-fees-submit="submit-payment">
                    <input type="hidden" name="action" value="record_payment">
                    <input type="hidden" name="invoice_id" id="payInvId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    
                    <!-- Student Info Banner -->
                    <div class="p-4 bg-white border-bottom">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center fees-icon-50">
                                <i class="fas fa-user-graduate shadow-sm"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold mb-0 text-dark fees-payment-student" id="payStudentName">—</h6>
                                <div class="small text-muted" id="payStudentMeta">—</div>
                            </div>
                        </div>
                        
                        <div class="row g-2">
                             <div class="col-6 d-flex">
                                <div class="p-3 rounded-4 border bg-light bg-opacity-50 w-100 flex-grow-1">
                                    <small class="text-secondary d-block mb-1 text-uppercase fw-bold fees-field-kicker">Voucher Ref</small>
                                    <span class="fw-bold text-dark d-block fees-break-ref" id="payInvRef">#000</span>
                                </div>
                             </div>
                             <div class="col-6 d-flex">
                                <div class="p-3 rounded-4 border bg-light bg-opacity-50 w-100 flex-grow-1">
                                    <small class="text-secondary d-block mb-1 text-uppercase fw-bold fees-field-kicker">Amount Paid</small>
                                    <span class="fw-bold text-success d-block" id="payAlreadyPaid"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</span>
                                </div>
                             </div>
                        </div>
                    </div>

                    <!-- Payment Inputs -->
                    <div class="p-4 bg-light">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-bold small text-secondary">PAYMENT AMOUNT <span class="text-danger">*</span></label>
                                <div class="input-group input-group-lg shadow-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted fees-pay-prefix"><?php echo INST_CURRENCY_SYMBOL; ?></span>
                                    <input type="number" step="0.01" name="amount" id="payAmount" class="form-control border-start-0 fw-bold fees-pay-input" placeholder="0.00" required>
                                </div>
                                <div class="d-flex justify-content-between mt-2 px-1">
                                    <small class="text-muted">Remaining Balance:</small>
                                    <small class="fw-bold text-danger" id="payOutstanding"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</small>
                                </div>
                            </div>
                            
                            <div class="col-12">
                                <label class="form-label fw-bold small text-secondary mb-3">SELECT PAYMENT METHOD</label>
                                <input type="hidden" name="method" id="selectedMethod" value="cash">
                                <div class="method-grid">
                                    <div class="method-card active" data-fees-action="select-method" data-method="cash">
                                        <i class="fas fa-money-bill-wave"></i>
                                        <span>Cash</span>
                                    </div>
                                    <div class="method-card" data-fees-action="select-method" data-method="bank_transfer">
                                        <i class="fas fa-university"></i>
                                        <span>Bank Transfer</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-4">
                        <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 fw-bold shadow-lg fees-submit-wide">
                            <i class="fas fa-check-circle me-2"></i>CONFIRM & RECORD PAYMENT
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Structure Modal -->
<div class="modal fade" id="structModal">
    <div class="modal-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4">
                <h5 class="fw-bold mb-4">Add Fee Structure</h5>
                <form id="structForm" data-ajax-self>
                    <input type="hidden" name="action" value="save_structure">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    
                    <div class="mb-3">
                        <label class="form-label">Fee Title</label>
                        <input type="text" name="title" id="structTitle" class="form-control" placeholder="e.g. Monthly Tuition">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount</label>
                        <input type="number" step="0.01" name="amount" id="structAmount" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Frequency</label>
                        <select name="frequency" class="form-select">
                            <option value="monthly">Monthly</option>
                            <option value="yearly">Yearly</option>
                            <option value="one_time">One-Time</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Assign to Department / Program</label>
                        <select name="department_technology" class="form-select">
                            <option value="">All Departments & Programs</option>
                            <?php foreach ($departments as $dept): ?>
                                <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                    <option value="<?php echo $dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                    <?php foreach ($dept['programs'] as $prog): ?>
                                        <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>">
                                            <?php echo htmlspecialchars($prog['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Defaults to all students if left empty.</div>
                    </div>
                    <button type="button" data-fees-action="submit-structure-manual" class="btn btn-primary w-100 rounded-pill">Save Structure</button>
                </form>
            </div>
        </div>
    </div>
<!-- ── EDIT STRUCTURE MODAL ───────────────────────────── -->
<div class="modal fade" id="editStructModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="fas fa-pen me-2 text-primary"></i>Edit Fee Type</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form id="editStructForm">
                    <input type="hidden" name="action" value="update_structure">
                    <input type="hidden" name="id" id="editStructId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-bold small text-secondary">FEE TITLE <span class="text-danger">*</span></label>
                            <input type="text" name="title" id="editStructTitle" class="form-control rounded-3 border-0 bg-light fw-bold" maxlength="255">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold small text-secondary">AMOUNT <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" name="amount" id="editStructAmount" class="form-control rounded-3 border-0 bg-light fw-bold">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold small text-secondary">FREQUENCY</label>
                            <select name="frequency" id="editStructFreq" class="form-select rounded-3 border-0 bg-light fw-bold">
                                <option value="monthly">Monthly</option>
                                <option value="yearly">Yearly</option>
                                <option value="one_time">One-Time</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold small text-secondary">CATEGORY</label>
                            <input type="text" name="category" id="editStructCategory" class="form-control rounded-3 border-0 bg-light" placeholder="e.g. Tuition, Admission" maxlength="100">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold small text-secondary">ASSIGN TO</label>
                            <select name="department_technology" id="editStructDeptTech" class="form-select rounded-3 border-0 bg-light">
                                <option value="">All Depts & Programs</option>
                                <?php foreach ($departments as $dept): ?>
                                    <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                        <option value="<?php echo $dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                        <?php foreach ($dept['programs'] as $prog): ?>
                                            <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>"><?php echo htmlspecialchars($prog['name']); ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold small text-secondary">DESCRIPTION (Optional)</label>
                            <input type="text" name="description" id="editStructDesc" class="form-control rounded-3 border-0 bg-light" placeholder="Short note for admin reference" maxlength="500">
                        </div>
                    </div>
                    <button type="button" data-fees-action="submit-edit-structure" class="btn btn-primary w-100 rounded-pill mt-4 py-2 fw-bold">
                        <i class="fas fa-save me-2"></i>Save Changes
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- ── FEE PLAN MODAL ─────────────────────────────────── -->
<div class="modal fade" id="planModal">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 bg-light py-3">
                <h5 class="modal-title fw-bold" id="planModalTitle"><i class="fas fa-layer-group me-2 text-primary"></i>Create Fee Plan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form id="planForm">
                    <input type="hidden" name="action" value="save_plan">
                    <input type="hidden" name="plan_id" id="planId" value="0">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                    <!-- Plan Meta -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-7">
                            <label class="form-label fw-bold small text-secondary">PLAN NAME <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="planName" class="form-control rounded-3 border-0 bg-light fw-bold" placeholder="e.g. Regular Admissions 2026, Monthly Fee - CS" required maxlength="255">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-bold small text-secondary">PLAN TYPE</label>
                            <select name="plan_type" id="planType" class="form-select rounded-3 border-0 bg-light fw-bold">
                                <option value="admission">🚪 Admission</option>
                                <option value="tuition">🎓 Tuition</option>
                                <option value="monthly">📅 Monthly</option>
                                <option value="scholarship">⭐ Scholarship</option>
                                <option value="supplementary">📄 Supplementary Exam</option>
                                <option value="custom">🏷️ Custom</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-secondary">ASSIGN TO DEPT / PROGRAM</label>
                            <select name="department_technology" id="planDeptTech" class="form-select rounded-3 border-0 bg-light">
                                <option value="">All Departments & Programs</option>
                                <?php foreach ($departments as $dept): ?>
                                    <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                        <option value="<?php echo $dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                        <?php foreach ($dept['programs'] as $prog): ?>
                                            <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>"><?php echo htmlspecialchars($prog['name']); ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-secondary">APPLIES TO CLASS (Optional)</label>
                            <select name="applies_to_class" id="planClass" class="form-select rounded-3 border-0 bg-light">
                                <option value="">All Classes</option>
                                <?php foreach ($class_list as $cls): ?>
                                    <option value="<?php echo htmlspecialchars($cls); ?>"><?php echo htmlspecialchars($cls); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold small text-secondary">DESCRIPTION (Optional)</label>
                            <input type="text" name="description" id="planDesc" class="form-control rounded-3 border-0 bg-light" placeholder="Short description for admin reference" maxlength="500">
                        </div>
                    </div>

                    <!-- Fee Items -->
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="fw-bold text-dark mb-0">Fee Line Items <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-fees-action="add-plan-item">
                            <i class="fas fa-plus me-1"></i>Add Item
                        </button>
                    </div>

                    <div class="rounded-4 overflow-hidden border fees-plan-editor-box">
                        <!-- Table Header -->
                        <div class="d-flex align-items-center px-3 py-2 fw-bold small text-uppercase text-muted fees-plan-editor-head">
                            <div class="plan-item-label-cell">Fee Item Label</div>
                            <div class="plan-item-amount-cell">Amount (<?php echo INST_CURRENCY_CODE; ?>)</div>
                            <div class="plan-item-notes-cell">Notes</div>
                            <div class="plan-item-required-cell">Required</div>
                            <div class="plan-item-remove-cell"></div>
                        </div>
                        <div id="planItemsContainer">
                            <!-- Items injected via JS -->
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top">
                        <span class="fw-bold text-dark">Total: <span id="planTotal" class="text-primary"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</span></span>
                        <button type="button" data-fees-action="submit-plan-form" class="btn btn-primary rounded-pill px-5 fw-bold">
                            <i class="fas fa-save me-2"></i>Save Plan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Floating Action Bar Styles -->
<style nonce="<?= CSP_NONCE ?>">
    .invoice-action-bar {
        position: fixed;
        bottom: 30px;
        left: 50%;
        transform: translateX(-50%);
        z-index: 9999; /* High Z-Index */
        background: #ffffff;
        border-radius: 50px;
        padding: 10px 25px;
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
        display: none !important; /* Hidden by default */
        align-items: center;
        gap: 15px;
        border: 1px solid #e2e8f0;
    }
    .invoice-action-bar.active {
        display: flex !important; /* Force show */
        animation: slideUp 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    }
    @keyframes slideUp {
        from { transform: translateX(-50%) translateY(100%); opacity: 0; }
        to { transform: translateX(-50%) translateY(0); opacity: 1; }
    }
    .action-btn {
        border: none;
        background: transparent;
        color: #64748b;
        font-size: 0.9rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 8px 16px;
        border-radius: 20px;
        transition: all 0.2s;
        cursor: pointer;
    }
    .action-btn:hover {
        background-color: #f1f5f9;
        color: #1e293b;
    }
    .action-btn.delete:hover {
        background-color: #fee2e2;
        color: #ef4444;
    }
    .plan-item-row { gap: 8px; border-color: #f1f5f9 !important; }
    .plan-item-label-cell { flex: 3; }
    .plan-item-amount-cell { flex: 1.5; }
    .plan-item-notes-cell { flex: 2; }
    .plan-item-required-cell { flex: 0.8; text-align: center; }
    .plan-item-remove-cell { width: 32px; }
    .plan-item-remove-btn { width: 28px; height: 28px; }
    .plan-item-remove-icon { font-size: 0.7rem; }
    .sort-icon-muted { color: #cbd5e1; }
    .fees-email-progress-track { height: 12px; }
    .fees-email-progress-bar { width: 0%; }
    .fees-email-progress-bar[data-progress="0"] { width: 0%; }
    .fees-email-progress-bar[data-progress="10"] { width: 10%; }
    .fees-email-progress-bar[data-progress="20"] { width: 20%; }
    .fees-email-progress-bar[data-progress="30"] { width: 30%; }
    .fees-email-progress-bar[data-progress="40"] { width: 40%; }
    .fees-email-progress-bar[data-progress="50"] { width: 50%; }
    .fees-email-progress-bar[data-progress="60"] { width: 60%; }
    .fees-email-progress-bar[data-progress="70"] { width: 70%; }
    .fees-email-progress-bar[data-progress="80"] { width: 80%; }
    .fees-email-progress-bar[data-progress="90"] { width: 90%; }
    .fees-email-progress-bar[data-progress="100"] { width: 100%; }
    .vr-divider {
        width: 1px;
        height: 24px;
        background-color: #cbd5e1;
        margin: 0 5px;
    }
    
    /* Global Modal visibility fix (FIX #12) */
    .modal {
        z-index: 99999 !important;
    }
    .modal-backdrop {
        z-index: 99998 !important;
    }
</style>

<!-- Floating Action Bar -->
<div class="invoice-action-bar" id="invoiceToolbar">
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-primary rounded-pill" id="selectedCount">0</span>
        <span class="small fw-bold text-secondary">Selected</span>
    </div>
    <div class="vr-divider"></div>
    <button type="button" class="action-btn delete" data-fees-action="delete-selected-invoices">
        <i class="fas fa-trash-alt"></i> Delete
    </button>
</div>

<!-- BULK GENERATE MODAL -->
<div class="modal fade" id="bulkModal">
    <div class="modal-dialog">
        <div class="modal-content border-0 rounded-4">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Bulk Generate Invoices</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="bulkForm" data-ajax-self data-fees-submit="submit-bulk-gen">
                    <input type="hidden" name="action" value="bulk_generate">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div class="mb-3">
                        <label class="form-label">Fee Structure</label>
                        <select class="form-select" name="structure_id" required>
                            <option value="">Select Fee Type...</option>
                            <?php foreach ($structures as $st): ?>
                                <option value="<?php echo $st['id']; ?>" data-amount="<?php echo $st['amount']; ?>">
                                    <?php echo htmlspecialchars($st['title']); ?> (<?php echo INST_CURRENCY_SYMBOL; ?> <?php echo $st['amount']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Target Class</label>
                        <select class="form-select" name="target_class" required>
                            <option value="All">All Classes</option>
                            <?php foreach ($class_list as $cls): ?>
                                <option value="<?php echo htmlspecialchars($cls); ?>"><?php echo htmlspecialchars($cls); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Target Department / Program</label>
                        <select name="target_dept_tech" class="form-select">
                            <option value="">All Departments & Programs</option>
                            <?php foreach ($departments as $dept): ?>
                                <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                    <option value="<?php echo $dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                    <?php foreach ($dept['programs'] as $prog): ?>
                                        <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>">
                                            <?php echo htmlspecialchars($prog['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Due Date</label>
                        <input type="date" class="form-control" name="due_date" required value="<?php echo date('Y-m-d', strtotime('+10 days')); ?>">
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill">Generate Invoices</button>
                    <div id="bulkMsg" class="mt-2 text-center small"></div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Create Invoice Modal (Manual) -->
<div class="modal fade" id="createInvoiceModal">
    <div class="modal-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Create Single Invoice</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form data-ajax-self data-fees-submit="submit-create-invoice">
                    <input type="hidden" name="action" value="create_invoice">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    
                    <div class="mb-3">
                        <label class="form-label">Select Student</label>
                        <div class="position-relative">
                            <input type="text" id="stdSearchInput" class="form-control" placeholder="Type Student Name or Roll No..." autocomplete="off">
                            <input type="hidden" name="student_id" id="hiddenStudentId" required>
                            
                            <div id="stdDropdown" class="card position-absolute w-100 shadow-lg border-0 mt-1 d-none fees-student-dropdown">
                                <ul class="list-group list-group-flush small" id="stdMatchList">
                                    <!-- Results via AJAX (Performance 10) -->
                                </ul>
                            </div>
                        </div>
                        <div class="form-text">Type to search active students.</div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Fee Type (Optional)</label>
                        <select class="form-select" id="feeTypeSelect">
                            <option value="">-- Manual Entry --</option>
                            <?php foreach ($structures as $st): ?>
                                <option value="<?php echo $st['id']; ?>" 
                                        data-title="<?php echo htmlspecialchars($st['title']); ?>" 
                                        data-amount="<?php echo $st['amount']; ?>">
                                    <?php echo htmlspecialchars($st['title']); ?> (<?php echo INST_CURRENCY_SYMBOL; ?> <?php echo $st['amount']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Title</label>
                        <input type="text" name="title" class="form-control" placeholder="e.g. Fine, Late Fee, Lab Charge" required data-fees-input="reset-fee-dropdown">
                    </div>
                    
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label">Amount (<?php echo INST_CURRENCY_CODE; ?>)</label>
                            <input type="number" step="0.01" name="amount" placeholder="1000" class="form-control" required data-fees-input="reset-fee-dropdown">
                        </div>
                        <div class="col-6">
                            <label class="form-label">Due Date</label>
                            <input type="date" name="due_date" class="form-control" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>" required>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary w-100 rounded-pill">Create Invoice</button>
                </form>
            </div>
        </div>
    </div>
</div>


<div class="modal fade" id="voucherRefModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Collect by Voucher ID</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-secondary small mb-4">Enter the Voucher ID (e.g. #210) or Consumer Number to record a payment.</p>
                <form data-ajax-self data-fees-submit="find-invoice-by-ref">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Voucher ID / Consumer #</label>
                        <input type="text" id="voucherRefInput" class="form-control form-control-lg rounded-pill px-4" placeholder="Enter here..." required>
                    </div>
                    <button type="submit" class="btn btn-success w-100 rounded-pill py-2 fw-bold" id="findVoucherBtn">
                        Find & Collect
                    </button>
                    <div id="voucherLookupMsg" class="mt-3 text-center small fw-bold"></div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- CLONE PLAN MODAL (VERSIONING) -->
<div class="modal fade" id="clonePlanModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center me-2 fees-icon-40"><i class="fas fa-copy"></i></div>
                <h5 class="modal-title fw-bold">Clone Fee Plan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-secondary small mb-4">Create a version of this plan for a different session. All line items will be copied.</p>
                <form id="clonePlanForm" data-fees-submit="submit-clone-plan">
                    <input type="hidden" name="action" value="clone_fee_plan">
                    <input type="hidden" name="source_id" id="cloneSourceId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Source Plan</label>
                        <input type="text" id="cloneSourceName" class="form-control bg-light" readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-primary">New Plan Name (Cohort Specific)</label>
                        <input type="text" name="new_name" id="cloneNewName" class="form-control" placeholder="e.g. D.A.E - Cohort 2026" required>
                        <div class="form-text small">Recommendation: Include the target year/session in the name.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label small fw-bold">Target Academic Session</label>
                        <select name="target_session_id" class="form-select fw-bold" required>
                            <option value="">-- Select Session --</option>
                            <?php foreach ($sessions as $s): ?>
                                <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 fw-bold shadow-sm">Confirm & Clone Plan</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
    // --- Finance Module Namespace (FIX #12) ---
    window.FinanceModule = window.FinanceModule || {};
    // GLOBAL CSRF TOKEN MANAGEMENT
    window.currentCsrfToken = '<?php echo $_SESSION['csrf_token']; ?>';
    
    // --- CSRF SYNC LOGIC (FIX: Cross-Tab/Race Condition) ---
    // 1. Define centralized updater
    window.updateCsrfState = function(token) {
        if(!token) return;
        if(window.currentCsrfToken === token) return; // No change

        window.currentCsrfToken = token;
        
        // Update all hidden inputs to match
        document.querySelectorAll('input[name="csrf_token"]').forEach(el => el.value = token);
    };

    if (!window.feesDelegatedEventsBound) {
        window.feesDelegatedEventsBound = true;

        document.addEventListener('click', function(e) {
            const el = e.target.closest('[data-fees-action]');
            if (!el) return;

            const action = el.dataset.feesAction;
            if (action === 'load-module') loadModule(el.dataset.module || 'fees.php');
            if (action === 'open-plan-modal') window.openPlanModal(el.dataset.id || null);
            if (action === 'open-structure-modal') window.openStructureModal();
            if (action === 'open-clone-modal') window.openCloneModal(el.dataset.id, el.dataset.name || '');
            if (action === 'delete-plan') window.deletePlan(el.dataset.id);
            if (action === 'open-edit-structure-modal') {
                try {
                    window.openEditStructureModal(JSON.parse(el.dataset.structure || '{}'));
                } catch (err) {
                    if (typeof showToast === 'function') showToast('Unable to load fee type details.', 'danger');
                }
            }
            if (action === 'delete-structure') window.deleteStructure(el.dataset.id);
            if (action === 'open-expense-modal') window.openExpenseModal();
            if (action === 'delete-expense') window.deleteExpense(el.dataset.id);
            if (action === 'export-payroll') window.exportPayroll(el.dataset.format || 'excel');
            if (action === 'print-salary-receipt') window.printSalaryReceipt(el.dataset.id);
            if (action === 'void-salary') window.voidSalary(el.dataset.id);
            if (action === 'submit-plan-form') window.submitPlanForm();
            if (action === 'add-plan-item') window.addPlanItem();
            if (action === 'submit-structure-manual') window.submitStructureManual();
            if (action === 'submit-edit-structure') window.submitEditStructure();
            if (action === 'delete-selected-invoices') window.deleteSelectedInvoices();
            if (action === 'select-method') window.selectMethod(el.dataset.method || 'cash', el);
            if (action === 'print-ledger') window.printLedger();
            if (action === 'void-payment') window.voidPayment(el.dataset.id, parseFloat(el.dataset.amount || 0));
            if (action === 'remove-plan-item') {
                el.closest('.plan-item-row')?.remove();
                if (typeof window.recalcPlanTotal === 'function') window.recalcPlanTotal();
            }
            if (action === 'print-invoice' && typeof window.printInvoice === 'function') window.printInvoice(el.dataset.id);
            if (action === 'collect-payment' && typeof window.collectPayment === 'function') window.collectPayment(el.dataset.id);
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('[data-fees-submit]');
            if (!form) return;

            if (form.dataset.feesSubmit === 'record-salary') window.recordSalary(e);
            if (form.dataset.feesSubmit === 'record-expense') window.recordExpense(e);
            if (form.dataset.feesSubmit === 'save-settings') window.saveSettings(e);
            if (form.dataset.feesSubmit === 'import-historical-data') window.importHistoricalData(e);
            if (form.dataset.feesSubmit === 'submit-payment') window.submitPayment(e);
            if (form.dataset.feesSubmit === 'submit-bulk-gen') window.submitBulkGen(e);
            if (form.dataset.feesSubmit === 'submit-create-invoice') window.submitCreateInvoice(e);
            if (form.dataset.feesSubmit === 'find-invoice-by-ref') window.findInvoiceByRef(e);
            if (form.dataset.feesSubmit === 'submit-clone-plan') window.submitClonePlan(e);
            if (form.dataset.feesSubmit === 'submit-split') window.submitSplit(e);
            if (form.dataset.feesSubmit === 'submit-discount') window.submitDiscount(e);
            if (form.dataset.feesSubmit === 'submit-late-fee') window.submitLateFee(e);
        });

        document.addEventListener('change', function(e) {
            if (e.target.matches('#salaryStaffSelect')) window.fetchStaffBaseSalary(e.target);
            if (e.target.matches('#lateFeeType')) window.toggleLateFeeUnit();
            if (e.target.matches('#feeTypeSelect')) window.autoFillInvoice(e.target);
            if (e.target.matches('#splitParts')) window.updateSplitPreview();
        });

        document.addEventListener('input', function(e) {
            if (e.target.matches('#planItemsContainer .plan-item-amt') && typeof window.recalcPlanTotal === 'function') window.recalcPlanTotal();
            if (e.target.matches('[data-fees-input="reset-fee-dropdown"]')) window.resetFeeDropdown(e.target);
            if (e.target.matches('#stdSearchInput')) window.filterStudents(e.target);
        });

        document.addEventListener('focusin', function(e) {
            if (e.target.matches('#stdSearchInput')) window.filterStudents(e.target);
        });
    }

    // 2. Initial Sync
    // CRITICAL (Issue 13): localStorage sync removed to prevent token leaks
    // between sub-portals on the same domain. Security tokens now stay in-memory.

    (function(fm) {
    // Persistent Modal References (don't overwrite if they exist)
    fm.expModal = fm.expModal || null;
    fm.bulkModal = fm.bulkModal || null;
    fm.payModal = fm.payModal || null;
    fm.createInvModal = fm.createInvModal || null;
    fm.structModal = fm.structModal || null;
    fm.vRefModal = fm.vRefModal || null;
    fm.editStructModal = fm.editStructModal || null;
    fm.planModal = fm.planModal || null;
    fm.cloneModal = fm.cloneModal || null;

// Helper to get or create Bootstrap Modal instance (Stable Pattern)
function getModal(id) {
    var el = document.getElementById(id);
    if (!el) return null;
    
    if (typeof bootstrap === 'undefined') {
        console.error('Bootstrap JS not loaded');
        return null;
    }

    // FIX #12: Teleport Modal to Body to avoid stacking context issues
    // This is critical when parent containers have transforms or overflow:hidden
    if (el.parentNode !== document.body) {
        // Before moving, clean up any stale versions of this modal in the body
        document.querySelectorAll('body > #' + id).forEach(node => {
            if (node !== el) {
                const oldInstance = bootstrap.Modal.getInstance(node);
                if (oldInstance) oldInstance.dispose();
                node.remove();
            }
        });
        document.body.appendChild(el);
    }
    
    return bootstrap.Modal.getOrCreateInstance(el, {
        backdrop: true,
        keyboard: true,
        focus: true
    });
}



// --- Payment Logic ---
var payModal;
window.openPaymentModal = function(inv) {
    document.getElementById('payInvId').value = inv.id;
    document.getElementById('payStudentName').innerText = inv.student_name;
    
    // Populate Student Meta (Class | Roll)
    const meta = document.getElementById('payStudentMeta');
    if (meta) meta.innerText = (inv.class_name || 'N/A') + ' Class | Roll #' + (inv.roll_no || 'N/A');
    
    // Populate Voucher Ref
    const ref = document.getElementById('payInvRef');
    if (ref) {
        let refText = '#' + inv.id;
        if (inv.consumer_number) refText += ' (' + inv.consumer_number + ')';
        ref.innerText = refText;
    }
    
    // Populate Financials
    const pending = parseFloat(inv.total_amount) - parseFloat(inv.paid_amount);
    document.getElementById('payOutstanding').innerText = '<?php echo INST_CURRENCY_SYMBOL; ?> ' + pending.toFixed(2);
    document.getElementById('payAmount').value = pending.toFixed(2);
    
    const paid = document.getElementById('payAlreadyPaid');
    if (paid) paid.innerText = '<?php echo INST_CURRENCY_SYMBOL; ?> ' + parseFloat(inv.paid_amount).toFixed(2);
    
    var modal = getModal('payModal');
    if(modal) {
        fm.payModal = modal;
        modal.show();
    }
};

window.submitPayment = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    const originalText = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Recording...';
    }
    const fd = new FormData(e.target);
    // Use Global Token
    fd.set('csrf_token', window.currentCsrfToken);
    
    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.new_csrf) window.updateCsrfState(d.new_csrf); // Update Token
        
        if(d.status === 'success') {
            if(fm.payModal) fm.payModal.hide();
            loadModule('fees.php'); // Reload
        } else {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
            if (typeof showToast === 'function') showToast(d.message || 'Error recording payment', 'danger');
        }
    })
    .catch(err => {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
        console.error(err);
    });
};

// --- Bulk Invoice Logic (FIX: Missing Functions) ---
window.showBulkModal = function() {
    var modal = getModal('bulkModal');
    if(modal) {
        fm.bulkModal = modal;
        modal.show();
        // Reset form
        const form = document.getElementById('bulkForm');
        if(form) form.reset();
        const msg = document.getElementById('bulkMsg');
        if(msg) msg.innerText = '';
    }
};

window.submitBulkGen = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    const originalText = btn.innerText;
    
    btn.disabled = true;
    btn.innerText = 'Processing... (This may take time)';
    
    const fd = new FormData(e.target);
    fd.set('csrf_token', window.currentCsrfToken);

    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.new_csrf) window.updateCsrfState(d.new_csrf);

        if(d.status === 'success') {
            if(fm.bulkModal) fm.bulkModal.hide();
            
            // Refactored Toast Logic (Issue: Reporting both disabled incorrectly)
            let extraInfo = "";
            let toastType = 'success';

            if (d.emails_disabled && !d.sms_queued) {
                extraInfo = " (Email & SMS are disabled)";
                toastType = 'warning';
            } else if (d.emails_disabled) {
                extraInfo = " (SMS Sent, Email Disabled)";
                toastType = 'warning';
                if (typeof window.processSMSQueue === 'function') window.processSMSQueue(true);
            } else if (!d.sms_queued) {
                extraInfo = " (SMS Disabled)";
                toastType = 'success'; // Success because email is presumably active or handled by smartConfirm
            } else {
                if (typeof window.processSMSQueue === 'function') window.processSMSQueue(true);
            }

            if (d.emails_disabled) {
                if (typeof showToast === 'function') showToast(d.message + extraInfo, toastType);
                loadModule('fees.php');
            } else {
                // If SMS has a status to report, show it via toast first
                if (extraInfo && typeof showToast === 'function') showToast(d.message + extraInfo, toastType);

                if (typeof window.smartConfirm === 'function' && d.count > 0) {
                    window.smartConfirm('Bulk Generation Success', 
                        d.message + "\n\nDo you want to send email notifications to these students now?", 
                        function() { openBatchEmailProgress(); },
                        function() { loadModule('fees.php'); },
                        '📨 Send Emails', 'Later'
                    );
                } else {
                    if (!extraInfo && typeof showToast === 'function') showToast(d.message, 'success');
                    loadModule('fees.php');
                }
            }
        } else {
            btn.disabled = false;
            btn.innerText = originalText;
            const msg = document.getElementById('bulkMsg');
            if(msg) msg.innerHTML = `<span class="text-danger">${d.message || 'Error generating invoices'}</span>`;
        }
    })
    .catch(err => {
        console.error(err);
        btn.disabled = false;
        btn.innerText = originalText;
        const msg = document.getElementById('bulkMsg');
        if(msg) msg.innerHTML = `<span class="text-danger">Request failed. Check console.</span>`;
    });
};

// --- Structure Logic ---
window.openStructureModal = function() {
    var modal = getModal('structModal');
    if(modal) {
        fm.structModal = modal;
        modal.show();
    }
};

window.submitStructureManual = function() {
    const form = document.getElementById('structForm');
    if (!form) return;

    const title = document.getElementById('structTitle').value.trim();
    const amount = document.getElementById('structAmount').value.trim();
    
    if (!title || !amount) {
        if (typeof showToast === 'function') showToast('Please fill in both title and amount.', 'warning');
        return;
    }
    const btn = form.querySelector('button');

    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
    
    const fd = new FormData(form);
    fd.set('csrf_token', window.currentCsrfToken);

    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.new_csrf) window.updateCsrfState(d.new_csrf);

        btn.disabled = false;
        btn.innerHTML = originalText;
        if(d.status === 'success') {
            form.reset(); 
            if(fm.structModal) fm.structModal.hide();
            
            // Only reload on success
            loadModule('fees.php?tab=structures'); 
        } else {
            // On Error: Just show toast, do not reload
            if (typeof showToast === 'function') showToast(d.message || 'Error saving structure', 'danger');
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = originalText;
        console.error(err);
        if (typeof showToast === 'function') showToast('Request failed. Check console.', 'danger');
    });
};

window.deleteStructure = function(id) {
    const performDelete = function() {
        const fd = new FormData();
        fd.append('action', 'delete_structure');
        fd.append('id', id);
        fd.append('csrf_token', window.currentCsrfToken);
        
        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if(d.new_csrf) window.updateCsrfState(d.new_csrf);

            if(d.status === 'success') {
                if (typeof window.showToast === 'function') window.showToast('Fee structure deleted.', 'success');
                loadModule('fees.php?tab=structures');
            } else {
                if (typeof window.showToast === 'function') window.showToast(d.message || 'Error deleting structure', 'danger');
            }
        });
    };

    window.smartConfirm('Delete Fee Type', 'Are you sure you want to delete this fee structure?', performDelete);
};

// ── EDIT STRUCTURE ────────────────────────────────────
window.openEditStructureModal = function(st) {
    if (typeof st === 'string') { try { st = JSON.parse(st); } catch(e) { return; } }

    document.getElementById('editStructId').value       = st.id || '';
    document.getElementById('editStructTitle').value    = st.title || '';
    document.getElementById('editStructAmount').value   = st.amount || '';
    document.getElementById('editStructCategory').value = st.category || 'General';
    document.getElementById('editStructDesc').value     = st.description || '';

    const freqSel = document.getElementById('editStructFreq');
    if (freqSel) freqSel.value = st.frequency || 'monthly';

    // Set department/technology dropdown
    const dtSel = document.getElementById('editStructDeptTech');
    if (dtSel) {
        const dtVal = (st.department_id || '') + '_' + (st.technology_id || '');
        // Try exact match first, then dept-only
        let matched = false;
        for (const opt of dtSel.options) {
            if (opt.value === dtVal) { dtSel.value = opt.value; matched = true; break; }
        }
        if (!matched && st.department_id) {
            dtSel.value = st.department_id + '_';
        }
        if (!matched && !st.department_id) dtSel.value = '';
    }

    const modal = getModal('editStructModal');
    if (modal) { fm.editStructModal = modal; modal.show(); }
};

window.submitEditStructure = function() {
    const form = document.getElementById('editStructForm');
    if (!form) return;

    const title = document.getElementById('editStructTitle').value.trim();
    const amount = document.getElementById('editStructAmount').value.trim();
    
    if (!title || !amount) {
        if (typeof showToast === 'function') showToast('Please fill in both title and amount.', 'warning');
        return;
    }
    const btn = form.querySelector('button[type="button"]');
    const orig = btn ? btn.innerHTML : '';
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...'; }

    const fd = new FormData(form);
    fd.set('csrf_token', window.currentCsrfToken);

    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.new_csrf) window.updateCsrfState(d.new_csrf);
        if (btn) { btn.disabled = false; btn.innerHTML = orig; }
        if (d.status === 'success') {
            if (fm.editStructModal) fm.editStructModal.hide();
            if (typeof showToast === 'function') showToast('Fee type updated successfully.', 'success');
            loadModule('fees.php?tab=structures');
        } else {
            if (typeof showToast === 'function') showToast(d.message || 'Error updating fee type', 'danger');
        }
    })
    .catch(() => { if (btn) { btn.disabled = false; btn.innerHTML = orig; } });
};

// --- Fee Plan Logic ---
window.openCloneModal = function(id, name) {
    document.getElementById('cloneSourceId').value = id;
    document.getElementById('cloneSourceName').value = name;
    document.getElementById('cloneNewName').value = name + ' (Clone)';
    
    const modal = getModal('clonePlanModal');
    if (modal) { fm.cloneModal = modal; modal.show(); }
};

window.submitClonePlan = function(e) {
    e.preventDefault();
    const form = e.target;
    const btn = form.querySelector('button[type="submit"]');
    const originalText = btn.innerHTML;
    
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Cloning...';
    
    const fd = new FormData(form);
    fd.set('csrf_token', window.currentCsrfToken);
    
    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.new_csrf) window.updateCsrfState(d.new_csrf);
        if(d.status === 'success') {
            if(fm.cloneModal) fm.cloneModal.hide();
            if (typeof showToast === 'function') showToast(d.message, 'success');
            loadModule('fees.php?tab=structures');
        } else {
            btn.disabled = false;
            btn.innerHTML = originalText;
            if (typeof showToast === 'function') showToast(d.message || 'Error cloning plan', 'danger');
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = originalText;
        console.error(err);
    });
};

// ── FEE PLAN MANAGEMENT ───────────────────────────────
let _planItemIdx = 0;

function buildPlanItemRow(label, amount, notes, mandatory) {
    const idx = _planItemIdx++;
    const row = document.createElement('div');
    row.className = 'd-flex align-items-center px-3 py-2 border-top plan-item-row';
    row.innerHTML = `
        <div class="plan-item-label-cell">
            <input type="text" name="item_label[]" class="form-control form-control-sm rounded-3 border-0 bg-light" placeholder="e.g. Admission Fee" value="${(label||'').replace(/"/g,'&quot;')}" required>
        </div>
        <div class="plan-item-amount-cell">
            <input type="number" step="0.01" name="item_amount[]" class="form-control form-control-sm rounded-3 border-0 bg-light plan-item-amt" placeholder="0.00" value="${parseFloat(amount||0).toFixed(2)}">
        </div>
        <div class="plan-item-notes-cell">
            <input type="text" name="item_notes[]" class="form-control form-control-sm rounded-3 border-0 bg-light" placeholder="Optional note" value="${(notes||'').replace(/"/g,'&quot;')}">
        </div>
        <div class="plan-item-required-cell">
            <div class="form-check d-flex justify-content-center mb-0">
                <input class="form-check-input" type="checkbox" name="item_mandatory[${idx}]" ${mandatory !== false && mandatory != 0 ? 'checked' : ''} value="1">
            </div>
        </div>
        <div class="plan-item-remove-cell">
            <button type="button" class="btn btn-sm btn-light text-danger rounded-circle p-0 d-flex align-items-center justify-content-center plan-item-remove-btn" data-fees-action="remove-plan-item">
                <i class="fas fa-times plan-item-remove-icon"></i>
            </button>
        </div>`;
    return row;
}

function recalcPlanTotal() {
    let total = 0;
    document.querySelectorAll('#planItemsContainer .plan-item-amt').forEach(inp => {
        total += parseFloat(inp.value || 0);
    });
    const el = document.getElementById('planTotal');
    if (el) el.textContent = '<?php echo INST_CURRENCY_SYMBOL; ?> ' + total.toLocaleString('en-PK', {minimumFractionDigits:2, maximumFractionDigits:2});
}
window.recalcPlanTotal = recalcPlanTotal;

window.addPlanItem = function(label, amount, notes, mandatory) {
    const container = document.getElementById('planItemsContainer');
    if (!container) return;
    container.appendChild(buildPlanItemRow(label, amount, notes, mandatory));
    recalcPlanTotal();
};

window.openPlanModal = function(id) {
    const title = document.getElementById('planModalTitle');
    const form  = document.getElementById('planForm');
    const container = document.getElementById('planItemsContainer');

    // Reset
    if (form) form.reset();
    if (container) container.innerHTML = '';
    document.getElementById('planId').value = 0;
    if (title) title.innerHTML = '<i class="fas fa-layer-group me-2 text-primary"></i>Create Fee Plan';
    _planItemIdx = 0;
    recalcPlanTotal();

    const modal = getModal('planModal');
    if (!modal) return;
    fm.planModal = modal;

    if (id) {
        // Edit mode — fetch plan details
        const fd = new FormData();
        fd.append('action', 'get_plan_details');
        fd.append('id', id);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.status !== 'success') {
                if (typeof showToast === 'function') showToast(d.message || 'Failed to load plan', 'danger');
                return;
            }
            const p = d.plan;
            if (title) title.innerHTML = '<i class="fas fa-pen me-2 text-primary"></i>Edit Fee Plan';
            document.getElementById('planId').value    = p.id;
            document.getElementById('planName').value  = p.name || '';
            document.getElementById('planType').value  = p.plan_type || 'custom';
            document.getElementById('planDesc').value  = p.description || '';
            document.getElementById('planClass').value = p.applies_to_class || '';

            const dtSel = document.getElementById('planDeptTech');
            if (dtSel) {
                const dtVal = (p.department_id || '') + '_' + (p.technology_id || '');
                let matched = false;
                for (const opt of dtSel.options) { if (opt.value === dtVal) { dtSel.value = opt.value; matched = true; break; } }
                if (!matched && p.department_id) dtSel.value = p.department_id + '_';
                if (!matched && !p.department_id) dtSel.value = '';
            }

            (d.items || []).forEach(item => {
                window.addPlanItem(item.label, item.amount, item.notes, item.is_mandatory);
            });

            // Show after populating
            modal.show();
        })
        .catch(() => { if (typeof showToast === 'function') showToast('Network error loading plan.', 'danger'); });
        return; // Don't show modal yet — will show after fetch
    }

    // Add a couple of default rows for new plans
    window.addPlanItem('', 0, '', true);
    window.addPlanItem('', 0, '', true);
    modal.show();
};

window.submitPlanForm = function() {
    const form = document.getElementById('planForm');
    if (!form || !form.checkValidity()) { if (form) form.reportValidity(); return; }

    const items = document.querySelectorAll('#planItemsContainer .plan-item-row');
    if (items.length === 0) {
        if (typeof showToast === 'function') showToast('Please add at least one fee item.', 'warning');
        return;
    }

    const saveBtn = form.parentElement.querySelector('[data-fees-action="submit-plan-form"]');
    const orig = saveBtn ? saveBtn.innerHTML : '';
    if (saveBtn) { saveBtn.disabled = true; saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...'; }

    const fd = new FormData(form);
    fd.set('csrf_token', window.currentCsrfToken);

    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.new_csrf) window.updateCsrfState(d.new_csrf);
        if (saveBtn) { saveBtn.disabled = false; saveBtn.innerHTML = orig; }
        if (d.status === 'success') {
            if (fm.planModal) fm.planModal.hide();
            if (typeof showToast === 'function') showToast('Fee plan saved successfully!', 'success');
            loadModule('fees.php?tab=structures');
        } else {
            if (typeof showToast === 'function') showToast(d.message || 'Error saving plan', 'danger');
        }
    })
    .catch(() => {
        if (saveBtn) { saveBtn.disabled = false; saveBtn.innerHTML = orig; }
        if (typeof showToast === 'function') showToast('Network error. Please try again.', 'danger');
    });
};

window.deletePlan = function(id) {
    window.smartConfirm('Delete Fee Plan', 'This will permanently delete the fee plan and all its line items. Continue?', function() {
        const fd = new FormData();
        fd.append('action', 'delete_plan');
        fd.append('id', id);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast('Fee plan deleted.', 'success');
                loadModule('fees.php?tab=structures');
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error deleting plan', 'danger');
            }
        });
    });
};

// ── SETTINGS LOGIC ────────────────────────────────────
window.saveSettings = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    btn.disabled = true;
    const fd = new FormData(e.target);
    fd.set('csrf_token', window.currentCsrfToken);
    
    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.new_csrf) window.updateCsrfState(d.new_csrf);
        
        btn.disabled = false;
        if(d.status === 'success') {
            if (typeof showToast === 'function') showToast('Settings saved successfully.', 'success');
            setTimeout(() => {
                loadModule('fees.php?tab=settings');
            }, 200);
        } else {
             if (typeof showToast === 'function') showToast(d.message || 'Error saving settings', 'danger');
        }
    });
};

window.deleteInvoice = function(id) {
    const performDelete = function() {
        const fd = new FormData();
        fd.append('action', 'delete_invoice');
        fd.append('id', id);
        fd.append('csrf_token', window.currentCsrfToken);
        
        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if(d.new_csrf) window.updateCsrfState(d.new_csrf);
            if(d.status === 'success') {
                if (typeof window.showToast === 'function') window.showToast('Invoice deleted.', 'success');
                loadModule('fees.php');
            } else {
                if (typeof window.showToast === 'function') window.showToast(d.message || 'Error deleting invoice', 'danger');
            }
        });
    };
    
    window.smartConfirm('Delete Invoice', 'Are you sure you want to delete this invoice? This cannot be undone.', performDelete);
};

// --- Create Invoice Logic ---
// --- Custom Student Search Logic ---
// FIX #10: AJAX Student Search (Performance Optimization)
var searchTimer = null;
window.filterStudents = function(input) {
    const q = input.value;
    const list = document.getElementById('stdMatchList');
    const dropdown = document.getElementById('stdDropdown');

    if (searchTimer) clearTimeout(searchTimer);

    if (q.length < 1) {
        dropdown.classList.add('d-none');
        return;
    }

    searchTimer = setTimeout(() => {
        const fd = new FormData();
        fd.append('action', 'search_students');
        fd.append('q', q);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (!list) return;
            list.innerHTML = '';
            if (data.length > 0) {
                data.forEach(s => {
                    const li = document.createElement('li');
                    li.className = 'list-group-item list-group-item-action cursor-pointer';
                    li.onclick = () => selectStudent(s.id, s.name, s.class_name, s.roll_number);
                    // FIX #13: XSS Protection for Dynamic HTML
                    const safeName = s.name.replace(/</g, "&lt;").replace(/>/g, "&gt;");
                    const safeClass = s.class_name.replace(/</g, "&lt;").replace(/>/g, "&gt;");
                    const safeRoll = String(s.roll_number).replace(/</g, "&lt;").replace(/>/g, "&gt;");
                    const safeTech = (s.tech_name || '').replace(/</g, "&lt;").replace(/>/g, "&gt;");
                    
                    li.innerHTML = `<div class="fw-bold text-dark">${safeName}</div>
                                    <div class="text-muted small">Roll #: ${safeRoll} \u2022 ${safeClass} Class ${safeTech ? '\u2022 ' + safeTech : ''}</div>`;
                    list.appendChild(li);
                });
                dropdown.classList.remove('d-none');
            } else {
                dropdown.classList.add('d-none');
            }
        });
    }, 300);
};

window.selectStudent = function(id, name, cls, roll) {
    document.getElementById('stdSearchInput').value = name + ' (Roll: ' + roll + ')';
    document.getElementById('hiddenStudentId').value = id;
    document.getElementById('stdDropdown').classList.add('d-none');
};

// Close dropdown if clicked outside
document.addEventListener('click', function(e) {
    const box = document.querySelector('.position-relative'); // The search box wrapper
    if (box && !box.contains(e.target)) {
         const dd = document.getElementById('stdDropdown');
         if(dd) dd.classList.add('d-none');
    }
});

window.showCreateInvoiceModal = function() {
    var modal = getModal('createInvoiceModal');
    if(modal) {
        fm.createInvModal = modal;
        modal.show();
    }
};

window.submitCreateInvoice = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    if (!btn) return;
    const originalText = btn.innerHTML;
    
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Creating...';
    
    const fd = new FormData(e.target);
    fd.set('csrf_token', window.currentCsrfToken);

    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.new_csrf) window.updateCsrfState(d.new_csrf);
        if(d.status === 'success') {
             if(fm.createInvModal) fm.createInvModal.hide();
             
             let extraInfo = "";
             let toastType = 'success';

             if (d.emails_disabled && !d.sms_queued) {
                 extraInfo = " (Email & SMS Disabled)";
                 toastType = 'warning';
             } else if (d.emails_disabled) {
                 extraInfo = " (SMS Sent, Email Disabled)";
                 toastType = 'warning';
                 if (typeof window.processSMSQueue === 'function') window.processSMSQueue(true);
             } else if (!d.sms_queued) {
                 extraInfo = " (SMS Disabled)";
                 toastType = 'warning';
             } else {
                 extraInfo = " (Notifications Sent)";
                 if (typeof window.processSMSQueue === 'function') window.processSMSQueue(true);
             }

             if (typeof showToast === 'function') showToast(d.message + extraInfo, toastType);
             loadModule('fees.php');
        } else {
             btn.disabled = false;
             btn.innerHTML = originalText;
             if (typeof showToast === 'function') showToast(d.message || 'Error creating invoice', 'danger');
        }
    });
};



window.autoFillInvoice = function(select) {
    const opt = select.options[select.selectedIndex];
    const form = select.closest('form');
    if(opt.value) {
        form.querySelector('input[name="title"]').value = opt.getAttribute('data-title');
        form.querySelector('input[name="amount"]').value = opt.getAttribute('data-amount');
    } else {
        form.querySelector('input[name="title"]').value = '';
        form.querySelector('input[name="amount"]').value = '';
    }
};

window.resetFeeDropdown = function(input) {
    const form = input.closest('form');
    const select = form.querySelector('select');
    if(select) select.value = "";
};

window.toggleAllInvoices = function(source) {
    const checkboxes = document.querySelectorAll('.invoice-check');
    checkboxes.forEach(cb => cb.checked = source.checked);
    updateToolbar();
};

window.updateToolbar = function() {
    const checkboxes = document.querySelectorAll('.invoice-check:checked');
    // Try by ID first, then by class
    let toolbar = document.getElementById('invoiceToolbar');
    if (!toolbar) toolbar = document.querySelector('.invoice-action-bar');
    
    const countSpan = document.getElementById('selectedCount');
    
    

    if (toolbar) {
        // FIX #10: Rely ONLY on CSS classes for visibility to avoid Safari/Safari conflicts
        if (checkboxes.length > 0) {
            toolbar.classList.add('active');
            if(countSpan) countSpan.innerText = checkboxes.length;
        } else {
            toolbar.classList.remove('active');
        }
    } else {
        console.error("Toolbar element not found!");
    }
    
    // Update main Select All checkbox state
    const allChecks = document.querySelectorAll('.invoice-check');
    const selectAll = document.getElementById('selectAllInvoices');
    if (selectAll) {
        selectAll.checked = (allChecks.length > 0 && checkboxes.length === allChecks.length);
        selectAll.indeterminate = (checkboxes.length > 0 && checkboxes.length < allChecks.length);
    }
};

window.openVoucherRefModal = function() {
    var modal = getModal('voucherRefModal');
    if(modal) {
        fm.vRefModal = modal;
        document.getElementById('voucherRefInput').value = '';
        document.getElementById('voucherLookupMsg').innerText = '';
        modal.show();
    }
};

window.findInvoiceByRef = function(e) {
    e.preventDefault();
    const ref = document.getElementById('voucherRefInput').value.trim();
    const btn = document.getElementById('findVoucherBtn');
    const msg = document.getElementById('voucherLookupMsg');
    
    btn.disabled = true;
    btn.innerText = 'Searching...';
    msg.innerText = '';

    const fd = new FormData();
    fd.append('action', 'find_invoice_by_ref');
    fd.append('ref', ref);
    fd.append('csrf_token', window.currentCsrfToken);

    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.new_csrf) window.updateCsrfState(d.new_csrf);
        
        btn.disabled = false;
        btn.innerText = 'Find & Collect';
        if(d.status === 'success') {
            if(fm.vRefModal) fm.vRefModal.hide();
            // Use setTimeout to allow the first modal to fully hide before showing the next
            setTimeout(() => {
                openPaymentModal(d.invoice);
            }, 350);
        } else {
            msg.className = 'text-danger';
            msg.textContent = d.message;
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerText = 'Find & Collect';
        console.error(err);
    });
};

window.deleteSelectedInvoices = function() {
    const checkboxes = document.querySelectorAll('.invoice-check:checked');
    if (checkboxes.length === 0) return;
    
    const ids = Array.from(checkboxes).map(cb => cb.value);
    
    // Smart Confirm Logic
    const confirmAction = () => {
        const fd = new FormData();
        fd.append('action', 'bulk_delete_invoices');
        ids.forEach(id => fd.append('ids[]', id));
        fd.append('csrf_token', window.currentCsrfToken);
        
        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if(d.new_csrf) window.updateCsrfState(d.new_csrf);
            if(d.status === 'success') {
                if(typeof showToast === 'function') showToast(d.message, 'success');
                loadModule('fees.php');
            } else {
                if(typeof showToast === 'function') showToast(d.message || 'Error deleting items', 'danger');
            }
        })
        .catch(err => console.error(err));
    };

    window.smartConfirm('Bulk Delete', `Are you sure you want to delete ${ids.length} invoices?`, confirmAction);
};
})(window.FinanceModule);


// --- Payment Method Selection ---
window.selectMethod = function(val, el) {
    document.getElementById('selectedMethod').value = val;
    document.querySelectorAll('.method-card').forEach(c => c.classList.remove('active'));
    el.classList.add('active');
};

(function(){document.querySelectorAll('body > #invoiceToolbar').forEach(el => el.remove());})();

</script>

<!-- SPLIT INVOICE MODAL -->
<div class="modal fade" id="splitModal">
    <div class="modal-dialog modal-dialog-centered"> <!-- Removed modal-sm for more width -->
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4 text-center">
                <div class="bg-info bg-opacity-10 text-info rounded-circle d-inline-flex align-items-center justify-content-center mb-3 fees-icon-60">
                    <i class="fas fa-calendar-alt fs-4"></i>
                </div>
                <h5 class="fw-bold mb-2">Split Invoice</h5>
                <p class="text-muted small mb-3">Customize the due date for each installment.</p>
                
                <form id="splitForm" data-ajax-self data-fees-submit="submit-split">
                    <input type="hidden" name="action" value="split_invoice">
                    <input type="hidden" name="invoice_id" id="splitInvId">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    
                    <div class="row g-2 mb-3">
                        <div class="col-8">
                             <label class="form-label small fw-bold text-muted text-start d-block">Number of Installments</label>
                             <select name="parts" id="splitParts" class="form-select fw-bold">
                                <option value="2">2 Installments</option>
                                <option value="3">3 Installments</option>
                                <option value="4">4 Installments</option>
                                <option value="5">5 Installments</option>
                                <option value="6">6 Installments</option>
                                <option value="7">7 Installments</option>
                                <option value="8">8 Installments</option>
                                <option value="9">9 Installments</option>
                                <option value="10">10 Installments</option>
                                <option value="11">11 Installments</option>
                                <option value="12">12 Installments</option>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-bold text-muted text-start d-block">Total</label>
                            <div class="form-control bg-light fw-bold text-dark border-0" id="splitTotalDisplay">0</div>
                        </div>
                    </div>
                    
                    <div class="text-start mb-2">
                         <label class="form-label small fw-bold text-secondary">Installment Schedule</label>
                    </div>
                    
                    <!-- Dynamic Date Container -->
                    <div id="datesContainer" class="bg-light rounded-3 p-3 mb-4 fees-dates-container">
                        <!-- JS will inject rows here -->
                    </div>

                    <button type="submit" class="btn btn-info w-100 rounded-pill text-white fw-bold">Confirm & Split</button>
                    <button type="button" class="btn btn-light w-100 rounded-pill mt-2 text-muted" data-bs-dismiss="modal">Cancel</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
// Global State Variables (Safe Check)
if (typeof currentSplitTotal === 'undefined') var currentSplitTotal = 0;
if (typeof currentInvoiceDueDate === 'undefined') var currentInvoiceDueDate = '';

window.splitInvoice = function(id, total, originalDueDate) {
    const proceed = function() {
        document.getElementById('splitInvId').value = id;
        currentSplitTotal = total;
        currentInvoiceDueDate = originalDueDate || new Date().toISOString().split('T')[0];
        
        document.getElementById('splitTotalDisplay').innerText = total.toLocaleString();
        
        // Reset to 2
        document.getElementById('splitParts').value = 2;
        updateSplitPreview(); // This will now generate the dates
        
        // Ensure Modal in Body
        let modalEl = document.getElementById('splitModal');
        if (modalEl && modalEl.parentNode !== document.body) {
            document.body.appendChild(modalEl);
        }
        
        var modal = new bootstrap.Modal(document.getElementById('splitModal'));
        modal.show();
    };

    window.smartConfirm('Split Invoice', 'Are you sure you want to split this invoice? You will be able to set custom due dates.', proceed);
}

window.updateSplitPreview = function() {
    const parts = parseInt(document.getElementById('splitParts').value);
    const container = document.getElementById('datesContainer');
    container.innerHTML = ''; // Clear
    
    // Round to 2 decimals to match PHP round($val, 2) logic (Issue 8)
    const baseAmount = Math.round((currentSplitTotal / parts) * 100) / 100;
    const remainder = Math.round((currentSplitTotal - (baseAmount * parts)) * 100) / 100;
    
    // Calculate initial dates (Month + 1 logic)
    let baseDateObj = new Date(currentInvoiceDueDate);
    
    for(let i = 1; i <= parts; i++) {
        let amount = baseAmount;
        if(i === 1) amount += remainder;
        
        // Date Logic
        // For i=1, us original due date. For i > 1, add 30 days cumulatively
        let rowDate = new Date(baseDateObj);
        if (i > 1) {
            rowDate.setMonth(baseDateObj.getMonth() + (i - 1));
        }
        let dateStr = rowDate.toISOString().split('T')[0];
        
        const row = document.createElement('div');
        row.className = 'd-flex align-items-center gap-2 mb-2';
        row.innerHTML = `
            <div class="badge bg-white text-secondary border fees-date-number">#${i}</div>
            <div class="flex-grow-1">
                <input type="date" name="due_dates[]" class="form-control form-control-sm fw-bold text-dark" value="${dateStr}" required>
            </div>
            <div class="fw-bold text-dark small fees-date-amount">
                ${amount.toLocaleString()}
            </div>
        `;
        container.appendChild(row);
    }
}

window.submitSplit = function(e) {
    e.preventDefault();
    const form = e.target;
    const btn = form.querySelector('button[type="submit"]');
    const originalText = btn.innerHTML;
    
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
    
    const formData = new FormData(form);
    formData.set('csrf_token', window.currentCsrfToken);
    
    fetch('fees.php?ajax=1', { 
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if(data.new_csrf) window.updateCsrfState(data.new_csrf);
        if (data.status === 'success') {
            bootstrap.Modal.getInstance(document.getElementById('splitModal')).hide();
            if (typeof showToast === 'function') {
                showToast(data.message, 'success');
            }
            setTimeout(() => {
                 if(typeof loadModule === 'function') {
                     loadModule('fees.php');
                 } else {
                     window.location.reload();
                 }
            }, 500);
        } else {
             alert(data.message);
             btn.disabled = false;
             btn.innerHTML = originalText;
        }
    })
    .catch(err => {
        console.error(err);
         if (typeof showToast === 'function') showToast('An error occurred', 'danger');
        btn.disabled = false;
        btn.innerHTML = originalText;
    });
}
</script>
</div> <!-- End finance-container -->

<!-- DISCOUNT MODAL -->
<div class="modal fade" id="discountModal">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 rounded-4 shadow-lg">
             <div class="modal-body p-4 text-center">
                <div class="bg-warning bg-opacity-10 text-warning rounded-circle d-inline-flex align-items-center justify-content-center mb-3 fees-icon-60">
                    <i class="fas fa-percent fs-4"></i>
                </div>
                <h5 class="fw-bold mb-2">Apply Discount</h5>
                <p class="text-muted small mb-3">Reduce the invoice amount. This cannot be reversed easily.</p>
                
                <form data-ajax-self data-fees-submit="submit-discount">
                    <input type="hidden" name="action" value="apply_discount">
                    <input type="hidden" name="invoice_id" id="discInvId">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-start d-block">Discount Amount (<?php echo INST_CURRENCY_CODE; ?>)</label>
                        <input type="number" step="0.01" name="discount_amount" class="form-control fw-bold text-center" placeholder="e.g. 500" required>
                    </div>
                     <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-start d-block">Reason</label>
                        <input type="text" name="discount_reason" class="form-control" placeholder="e.g. Scholarship, Staff Child" required>
                    </div>
                    
                    <button type="submit" class="btn btn-warning w-100 rounded-pill text-dark fw-bold">Apply Discount</button>
                    <button type="button" class="btn btn-light w-100 rounded-pill mt-2 text-muted" data-bs-dismiss="modal">Cancel</button>
                </form>
             </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
window.openDiscountModal = function(id, currentTotal) {
    document.getElementById('discInvId').value = id;
    var modal = new bootstrap.Modal(document.getElementById('discountModal'));
    modal.show();
};

window.submitDiscount = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    btn.disabled = true;
    const fd = new FormData(e.target);
    fd.set('csrf_token', window.currentCsrfToken);
    
    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.new_csrf) window.updateCsrfState(d.new_csrf);
        if(d.status === 'success') {
            bootstrap.Modal.getInstance(document.getElementById('discountModal')).hide();
            if(typeof showToast === 'function') showToast('Discount applied successfully', 'success');
            loadModule('fees.php');
        } else {
            if (typeof showToast === 'function') showToast(d.message, 'danger');
            btn.disabled = false;
        }
    });
};
</script>
<!-- LATE FEE MODAL -->
<div class="modal fade" id="scannerModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4">
                <div class="text-center mb-4">
                    <div class="bg-dark bg-opacity-10 text-dark rounded-circle d-inline-flex align-items-center justify-content-center mb-3 fees-icon-60">
                        <i class="fas fa-clock fa-2x"></i>
                    </div>
                    <h5 class="fw-bold">Late Fee Scanner</h5>
                    <p class="text-muted small">Find overdue invoices and apply a one-time penalty.</p>
                </div>
                
                <div id="scanResult" class="d-none">
                    <div class="alert alert-warning border-0 d-flex align-items-center gap-3">
                        <i class="fas fa-exclamation-triangle fs-4"></i>
                        <div>
                            <h6 class="fw-bold mb-0"><span id="lateCount">0</span> Invoices Overdue</h6>
                            <small>Total Pending Volume: <?php echo INST_CURRENCY_SYMBOL; ?> <span id="lateVol">0</span></small>
                        </div>
                    </div>
                    
                    <div class="card bg-light border-0 rounded-4 mb-4">
                        <div class="card-body p-3">
                            <h6 class="fw-bold small mb-2 text-uppercase text-secondary">Policy Applied:</h6>
                            <div class="d-flex justify-content-between">
                                <span class="small">Penalty Rate:</span>
                                <span class="fw-bold small"><?php echo ($sms_settings['late_fee_type'] === 'percentage' ? $sms_settings['late_fee_value'].'%' : INST_CURRENCY_SYMBOL.' '.$sms_settings['late_fee_value']); ?></span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="small">Grace Period:</span>
                                <span class="fw-bold small"><?php echo intval($sms_settings['late_fee_grace_days'] ?? 0); ?> Days</span>
                            </div>
                        </div>
                    </div>
                    
                    <form data-ajax-self data-fees-submit="submit-late-fee">
                        <input type="hidden" name="action" value="apply_late_fees">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <button type="submit" class="btn btn-dark w-100 rounded-pill py-3 fw-bold shadow-sm">Process Automatic Late Fees</button>
                        <div class="text-center mt-2">
                           <small class="text-muted fees-small-note">System will apply penalties to all overdue invoices listed above.</small>
                        </div>
                    </form>
                </div>
                
                <div id="scanLoading" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-2 small text-muted">Scanning records...</p>
                </div>
                
                <div id="scanZero" class="d-none text-center py-3">
                    <i class="fas fa-check-circle text-success fa-3x mb-3"></i>
                    <h6 class="fw-bold">All Good!</h6>
                    <p class="text-muted small">No overdue invoices found requiring action.</p>
                    <button class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
window.openScannerModal = function() {
    var modal = new bootstrap.Modal(document.getElementById('scannerModal'));
    modal.show();
    
    // Reset UI
    document.getElementById('scanLoading').classList.remove('d-none');
    document.getElementById('scanResult').classList.add('d-none');
    document.getElementById('scanZero').classList.add('d-none');
    
    // AJAX Scan
    const fd = new FormData();
    fd.append('action', 'scan_late_fees');
    fd.append('csrf_token', window.currentCsrfToken);
    
    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.new_csrf) window.updateCsrfState(d.new_csrf);
        document.getElementById('scanLoading').classList.add('d-none');
        if(d.count > 0) {
            document.getElementById('lateCount').innerText = d.count;
            document.getElementById('lateVol').innerText = parseFloat(d.pending_vol).toLocaleString();
            document.getElementById('scanResult').classList.remove('d-none');
        } else {
            document.getElementById('scanZero').classList.remove('d-none');
        }
    });
};

window.submitLateFee = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    const originalText = btn ? btn.innerText : '';
    
    window.smartConfirm('Apply Late Fees', 'Are you sure you want to apply penalties to all overdue invoices? Amounts will be calculated based on your Finance Settings.', function() {
        if (btn) {
            btn.disabled = true;
            btn.innerText = 'Applying...';
        }
        
        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if(d.new_csrf) window.updateCsrfState(d.new_csrf);
            if(d.status === 'success') {
                bootstrap.Modal.getInstance(document.getElementById('scannerModal')).hide();
                if(typeof showToast === 'function') showToast(d.message, 'success');
                loadModule('fees.php');
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error applying late fees', 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerText = originalText;
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (btn) {
                btn.disabled = false;
                btn.innerText = originalText;
            }
        });
    });
};
</script>
<!-- STUDENT LEDGER MODAL -->
<div class="modal fade" id="ledgerModal">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
             <div class="modal-header bg-white border-bottom py-4 px-4">
                 <div class="d-flex align-items-center gap-3">
                     <div class="bg-light rounded-circle d-flex align-items-center justify-content-center fees-icon-50">
                         <i class="fas fa-user-graduate text-secondary fs-4"></i>
                     </div>
                     <div>
                         <h5 class="modal-title fw-bold mb-0 text-dark" id="ledgerStudentName">Account Statement</h5>
                         <span class="small text-muted" id="ledgerStudentMeta">Student Financial Ledger</span>
                     </div>
                 </div>
                 <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
             </div>
             <div class="modal-body p-0">
                 <!-- Summary Grid (Clean & Professional) -->
                 <div class="p-4 border-bottom bg-white">
                     <div class="row g-4">
                         <div class="col-md-4">
                             <div class="ps-3 border-start border-3 border-secondary">
                                 <div class="small text-muted fw-bold text-uppercase mb-1 fees-summary-kicker">Total Billed</div>
                                 <div class="h4 fw-bold mb-0 text-dark" id="lgTotalBilled"><?php echo INST_CURRENCY_CODE; ?> 0</div>
                             </div>
                         </div>
                         <div class="col-md-4">
                             <div class="ps-3 border-start border-3 border-success">
                                 <div class="small text-muted fw-bold text-uppercase mb-1 fees-summary-kicker">Paid Amount</div>
                                 <div class="h4 fw-bold text-success mb-0" id="lgTotalPaid"><?php echo INST_CURRENCY_CODE; ?> 0</div>
                             </div>
                         </div>
                         <div class="col-md-4">
                             <div class="ps-3 border-start border-3 border-danger">
                                 <div class="small text-muted fw-bold text-uppercase mb-1 fees-summary-kicker">Balance Due</div>
                                 <div class="h4 fw-bold text-danger mb-0" id="lgBalance"><?php echo INST_CURRENCY_CODE; ?> 0</div>
                             </div>
                         </div>
                     </div>
                 </div>

                  <!-- Tabs Selection -->
                  <div class="px-4 border-bottom bg-light">
                      <ul class="nav nav-pills nav-justified gap-2 py-3" id="ledgerTabs" role="tablist">
                          <li class="nav-item"><button class="nav-link active rounded-pill small fw-bold text-uppercase" data-bs-toggle="tab" data-bs-target="#tab-invoices" role="tab">All Invoices</button></li>
                          <li class="nav-item"><button class="nav-link rounded-pill small fw-bold text-uppercase" data-bs-toggle="tab" data-bs-target="#tab-payments" role="tab">Payment History</button></li>
                      </ul>
                  </div>

                  <div class="tab-content" id="ledgerTabContent">
                      <div class="tab-pane fade show active" id="tab-invoices" role="tabpanel">
                  <!-- Ledger Table -->
                 <div class="p-4 bg-white">
                     <div class="table-responsive">
                         <table class="table table-sm table-hover align-middle border-0">
                             <thead class="text-secondary small fw-bold text-uppercase fees-table-head">
                                 <tr>
                                     <th class="py-3 ps-3">Date</th>
                                     <th class="py-3">Title</th>
                                     <th class="py-3 text-end">Billed</th>
                                     <th class="py-3 text-end">Discount</th>
                                     <th class="py-3 text-end">Paid</th>
                                     <th class="py-3 text-center pe-3">Status</th>
                                 </tr>
                             </thead>
                             <tbody id="ledgerTableBody">
                                 <!-- Dynamic Content -->
                             </tbody>
                         </table>
                     </div>
                 </div>
                      </div>

                      <!-- Payments History Tab -->
                      <div class="tab-pane fade" id="tab-payments" role="tabpanel">
                          <div class="p-4 bg-white">
                              <div class="table-responsive">
                                  <table class="table table-sm table-hover align-middle border-0">
                                      <thead class="text-secondary small fw-bold text-uppercase fees-table-head">
                                          <tr>
                                              <th class="py-3 ps-3">Date/Time</th>
                                              <th class="py-3">Invoice Ref</th>
                                              <th class="py-3">Method</th>
                                              <th class="py-3 text-end pe-3">Amount</th>
                                          </tr>
                                      </thead>
                                      <tbody id="ledgerPaymentBody">
                                          <!-- Dynamic Content -->
                                      </tbody>
                                  </table>
                              </div>
                          </div>
                      </div>
                  </div>
             </div>
             <div class="modal-footer bg-white border-top py-3">
                 <button class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                 <button type="button" class="btn btn-primary rounded-pill px-4" data-fees-action="print-ledger">
                    <i class="fas fa-print me-2"></i>Print Ledger
                 </button>
             </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
window.openLedger = function(studentId) {
    const modal = new bootstrap.Modal(document.getElementById('ledgerModal'));
    modal.show();
    
    const body = document.getElementById('ledgerTableBody');
    body.innerHTML = '<tr><td colspan="6" class="text-center py-5"><div class="spinner-border spinner-border-sm text-primary"></div><p class="small text-muted mt-2">Generating account statement...</p></td></tr>';

    const fd = new FormData();
    fd.append('action', 'get_student_ledger');
    fd.append('student_id', studentId);
    fd.append('csrf_token', window.currentCsrfToken);

    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.status === 'success') {
            document.getElementById('ledgerStudentName').innerText = d.student.name;
            document.getElementById('ledgerStudentMeta').innerText = `${d.student.class_name} Class` + (d.student.section ? ` (${d.student.section})` : '') + ` | Roll No: ${d.student.roll_no}`;
            
            document.getElementById('lgTotalBilled').innerText = '<?php echo INST_CURRENCY_CODE; ?> ' + parseFloat(d.summary.total_billed).toLocaleString();
            document.getElementById('lgTotalPaid').innerText = '<?php echo INST_CURRENCY_CODE; ?> ' + parseFloat(d.summary.total_paid).toLocaleString();
            document.getElementById('lgBalance').innerText = '<?php echo INST_CURRENCY_CODE; ?> ' + parseFloat(d.summary.balance).toLocaleString();

            body.innerHTML = '';
            if(!d.history || d.history.length === 0) {
                body.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted small">No invoice history found.</td></tr>';
            } else {
                d.history.forEach(row => {
                    const date = new Date(row.created_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                    const safeTitle = (row.title || '').replace(/</g, "&lt;").replace(/>/g, "&gt;");
                    const safeReason = (row.discount_reason || '').replace(/</g, "&lt;").replace(/>/g, "&gt;");
                    
                    const discText = row.discount_amount > 0 ? `<div class="text-muted fees-discount-note">${safeReason}</div>` : '';
                    
                    let statusBadge = `<span class="badge rounded-pill bg-danger bg-opacity-10 text-danger px-3 fees-status-small">Unpaid</span>`;
                    if(row.status === 'paid') statusBadge = `<span class="badge rounded-pill bg-success bg-opacity-10 text-success px-3 fees-status-small">Paid</span>`;
                    if(row.status === 'partial') statusBadge = `<span class="badge rounded-pill bg-warning bg-opacity-10 text-warning px-3 fees-status-small">Partial</span>`;

                    const tr = document.createElement('tr');
                    tr.className = "border-bottom-0";
                    tr.innerHTML = `
                        <td class="small py-3 ps-3 text-muted">${date}</td>
                        <td><div class="fw-bold text-dark small">${safeTitle}</div></td>
                        <td class="small fw-bold text-end text-dark"><?php echo INST_CURRENCY_CODE; ?> ${parseFloat(row.total_amount).toLocaleString()}</td>
                        <td class="small text-muted text-end"><?php echo INST_CURRENCY_CODE; ?> ${parseFloat(row.discount_amount || 0).toLocaleString()} ${discText}</td>
                        <td class="small text-success fw-bold text-end"><?php echo INST_CURRENCY_CODE; ?> ${parseFloat(row.paid_amount).toLocaleString()}</td>
                        <td class="text-center">${statusBadge}</td>
                    `;
                    body.appendChild(tr);
                });
            }

            // Render Payments
            const payBody = document.getElementById('ledgerPaymentBody');
            payBody.innerHTML = '';
            if (d.payments && d.payments.length > 0) {
                d.payments.forEach(pay => {
                    const payDate = new Date(pay.payment_date).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' });
                    const methodBadge = `<span class="badge bg-light text-dark border small fw-normal">${pay.payment_method.toUpperCase()}</span>`;
                    
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td class="py-3 ps-3 text-muted fees-table-muted-small">${payDate}</td>
                        <td class="py-3 fw-bold text-dark">${pay.invoice_title} <span class="text-muted smaller">#${pay.invoice_id}</span></td>
                        <td class="py-3">${methodBadge}</td>
                        <td class="py-3 text-end fw-bold text-success pe-3">
                            <div class="d-flex align-items-center justify-content-end gap-3">
                                <span><?php echo INST_CURRENCY_SYMBOL; ?> ${parseFloat(pay.amount).toLocaleString()}</span>
                                <button type="button" class="btn btn-link text-danger p-0 text-decoration-none small" data-fees-action="void-payment" data-id="${pay.id}" data-amount="${parseFloat(pay.amount)}" title="Void Payment">
                                    <i class="fas fa-undo-alt"></i>
                                </button>
                            </div>
                        </td>
                    `;
                    payBody.appendChild(tr);
                });
            } else {
                payBody.innerHTML = '<tr><td colspan="4" class="text-center py-5 text-muted small">No payment records found for this student.</td></tr>';
            }
        } else {
            if (typeof showToast === 'function') showToast(d.message, 'danger');
        }
    });
};

window.voidPayment = function(payId, amount) {
    window.smartConfirm('Void Payment', `Are you sure you want to void this payment of ${amount}? This will increase the invoice balance and revert its status.`, function() {
        const fd = new FormData();
        fd.append('action', 'void_payment');
        fd.append('payment_id', payId);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if(d.status === 'success') {
                if(typeof showToast === 'function') showToast(d.message, 'success');
                // Hide modal and refresh background
                const modalEl = document.getElementById('ledgerModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if(modal) modal.hide();
                loadModule('fees.php');
            } else {
                if(typeof showToast === 'function') showToast(d.message, 'danger');
            }
        });
    });
};

window.printLedger = function() {
    const student = document.getElementById('ledgerStudentName').innerText;
    const meta = document.getElementById('ledgerStudentMeta').innerText;
    const invoicesHtml = document.getElementById('ledgerTableBody').innerHTML;
    const paymentsHtml = document.getElementById('ledgerPaymentBody').innerHTML;
    const totalBilled = document.getElementById('lgTotalBilled').innerText;
    const totalPaid = document.getElementById('lgTotalPaid').innerText;
    const balance = document.getElementById('lgBalance').innerText;

    const win = window.open('', '_blank');
    win.document.write('<html><head><title>Account Statement - ' + student + '</title>');
    win.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">');
    win.document.write('<style nonce="<?= CSP_NONCE ?>">');
    win.document.write(`
        @media print { .no-print { display: none; } body { padding: 0; } }
        body { font-family: "Inter", -apple-system, sans-serif; color: #334155; padding: 40px; }
        .invoice-card { border: 1px solid #e2e8f0; border-radius: 12px; padding: 30px; margin-bottom: 30px; }
        .header-section { border-bottom: 2px solid #f1f5f9; padding-bottom: 20px; margin-bottom: 30px; display: flex; justify-content: space-between; align-items: start; }
        .institution-logo { height: 60px; object-fit: contain; }
        .summary-box { background: #f8fafc; border-radius: 8px; padding: 20px; margin-bottom: 30px; border: 1px solid #f1f5f9; }
        .summary-item { text-align: center; }
        .summary-label { font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.5px; color: #64748b; font-weight: 700; margin-bottom: 5px; }
        .summary-value { font-size: 1.25rem; font-weight: 800; color: #1e293b; }
        .section-title { font-size: 0.85rem; font-weight: 800; text-transform: uppercase; color: #475569; letter-spacing: 1px; border-left: 4px solid #3b82f6; padding-left: 12px; margin-bottom: 20px; }
        .table thead th { background: #f8fafc; color: #64748b; font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1.5px solid #e2e8f0; padding: 12px; }
        .table tbody td { font-size: 0.82rem; padding: 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .badge { font-size: 0.65rem; padding: 4px 10px; border-radius: 100px; text-transform: uppercase; font-weight: 700; }
        .text-success { color: #10b981 !important; }
        .text-danger { color: #ef4444 !important; }
        .footer-note { font-size: 0.75rem; color: #94a3b8; text-align: center; margin-top: 50px; border-top: 1px solid #f1f5f9; padding-top: 20px; }
        .smaller { font-size: 0.7rem; }
        .statement-title { font-size: 1.75rem; font-weight: 800; color: #0f172a; margin: 0; }
        .statement-date { color: #64748b; font-size: 0.88rem; margin-top: 5px; }
        .statement-brand { font-weight: 800; color: #3b82f6; font-size: 1.5rem; }
        .statement-kicker { font-size: 0.65rem; }
        .statement-name { color: #0f172a; }
    `);
    win.document.write('</style></head><body>');

    win.document.write(`
        <div class="header-section">
            <div>
                <h1 class="statement-title">Account Statement</h1>
                <p class="statement-date">Report generated on ${new Date().toLocaleDateString('en-US', { dateStyle: 'long' })}</p>
            </div>
            <?php if (!empty($institution['logo_path'])): ?>
                <img src="../<?php echo $institution['logo_path']; ?>" class="institution-logo">
            <?php else: ?>
                <div class="statement-brand"><?php echo $institution['institution_name']; ?></div>
            <?php endif; ?>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-6">
                <div class="small text-muted text-uppercase fw-bold mb-1 statement-kicker">Prepared For</div>
                <div class="fw-bold h5 mb-0 statement-name">${student}</div>
                <div class="text-muted small">${meta}</div>
            </div>
            <div class="col-6 text-end">
                <div class="small text-muted text-uppercase fw-bold mb-1 statement-kicker">Institution</div>
                <div class="fw-bold h5 mb-0 statement-name"><?php echo $institution['institution_name']; ?></div>
                <div class="text-muted small"><?php echo $institution['address'] ?: 'Official Student Statement'; ?></div>
            </div>
        </div>

        <div class="summary-box">
            <div class="row">
                <div class="col-4 summary-item border-end">
                    <div class="summary-label">Total Billed</div>
                    <div class="summary-value">${totalBilled}</div>
                </div>
                <div class="col-4 summary-item border-end">
                    <div class="summary-label">Paid Amount</div>
                    <div class="summary-value text-success">${totalPaid}</div>
                </div>
                <div class="col-4 summary-item">
                    <div class="summary-label">Outstanding Balance</div>
                    <div class="summary-value text-danger">${balance}</div>
                </div>
            </div>
        </div>

        <div class="section-title">Invoice History</div>
        <table class="table mb-5">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Fee Description</th>
                    <th class="text-end">Amount</th>
                    <th class="text-end">Paid</th>
                    <th class="text-center">Status</th>
                </tr>
            </thead>
            <tbody>${invoicesHtml}</tbody>
        </table>

        <div class="section-title">Transaction Receipts</div>
        <table class="table">
            <thead>
                <tr>
                    <th>Date/Time</th>
                    <th>Reference</th>
                    <th>Method</th>
                    <th class="text-end">Amount</th>
                </tr>
            </thead>
            <tbody>${paymentsHtml}</tbody>
        </table>

        <div class="footer-note">
            This is a computer-generated account statement and does not require a physical signature.<br>
            <strong>ScholarAims Finance Management System</strong>
        </div>
    `);

    win.document.write('</body></html>');
    win.document.close();
    
    // Cleanup - Remove any UI elements that shouldn't be in print (buttons specifically)
    win.onload = function() {
        const buttons = win.document.querySelectorAll('button, .no-print');
        buttons.forEach(btn => { btn.hidden = true; });
        setTimeout(() => { win.print(); }, 500);
    };
};

function resendInvoiceEmail(id) {
    window.smartConfirm('Send Email', 'Send fee invoice email to student?', function() {
        // Use the native toggleLoading if available, otherwise fallback
        if (typeof toggleLoading === 'function') toggleLoading(true);
        
        const formData = new FormData();
        formData.append('action', 'resend_invoice_email');
        formData.append('id', id);
        formData.append('csrf_token', window.currentCsrfToken); // Use global token

        fetch('fees.php?ajax=1', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if(data.new_csrf) window.updateCsrfState(data.new_csrf); // Update Global Token

            if (data.status === 'success') {
                if (typeof showToast === 'function') showToast(data.message, 'success');
            } else {
                if (typeof showToast === 'function') showToast(data.message, 'danger');
            }
        })
        .catch(e => {
            console.error(e);
            if (typeof showToast === 'function') showToast('System error occurred', 'danger');
        })
        .finally(() => {
            if (typeof toggleLoading === 'function') toggleLoading(false);
        });
    });
}

function resendInvoiceSMS(id) {
    window.smartConfirm('Send SMS', 'Send fee invoice SMS to parent?', function() {
        if (typeof toggleLoading === 'function') toggleLoading(true);
        
        const formData = new FormData();
        formData.append('action', 'resend_invoice_sms');
        formData.append('id', id);
        formData.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if(data.new_csrf) window.updateCsrfState(data.new_csrf);
            if (data.status === 'success') {
                if (typeof showToast === 'function') showToast(data.message, 'success');
                // Auto process queue after resend
                if (typeof window.processSMSQueue === 'function') window.processSMSQueue(true);
            } else {
                if (typeof showToast === 'function') showToast(data.message, 'danger');
            }
        })
        .catch(e => {
            console.error(e);
            if (typeof showToast === 'function') showToast('System error occurred', 'danger');
        })
        .finally(() => {
            if (typeof toggleLoading === 'function') toggleLoading(false);
        });
    });
}

window.openExpenseModal = function() {
    const modalEl = document.getElementById('expenseModal');
    let modal = bootstrap.Modal.getInstance(modalEl);
    if (!modal) modal = new bootstrap.Modal(modalEl);
    modal.show();
};

window.recordExpense = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
    
    const fd = new FormData(e.target);
    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.new_csrf) window.updateCsrfState(d.new_csrf);
        if(d.status === 'success') {
            if(typeof showToast === 'function') showToast(d.message, 'success');
            bootstrap.Modal.getInstance(document.getElementById('expenseModal')).hide();
            setTimeout(() => loadModule('fees.php?tab=expenses'), 300);
        } else {
            if(typeof showToast === 'function') showToast(d.message, 'danger');
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    })
    .catch(err => {
        console.error(err);
        btn.disabled = false;
        btn.innerHTML = originalText;
    });
};

window.deleteExpense = function(id) {
    window.smartConfirm('Delete Expense', 'Are you sure you want to delete this expense record?', function() {
        const fd = new FormData();
        fd.append('action', 'delete_expense');
        fd.append('id', id);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if(d.new_csrf) window.updateCsrfState(d.new_csrf);
            if(d.status === 'success') {
                if(typeof showToast === 'function') showToast(d.message, 'success');
                loadModule('fees.php?tab=expenses');
            } else {
                if(typeof showToast === 'function') showToast(d.message, 'danger');
            }
        });
    });
};

window.recordSalary = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
    
    const fd = new FormData(e.target);
    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.new_csrf) window.updateCsrfState(d.new_csrf);
        if(d.status === 'success') {
            if(typeof showToast === 'function') showToast(d.message, 'success');
            setTimeout(() => loadModule('fees.php?tab=salary'), 300);
        } else {
            if(typeof showToast === 'function') showToast(d.message, 'danger');
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    })
    .catch(err => {
        console.error(err);
        btn.disabled = false;
        btn.innerHTML = originalText;
    });
};

window.fetchStaffBaseSalary = function(select) {
    const userId = select.value;
    const amountInput = document.getElementById('salaryAmountInput');
    if (!userId) {
        amountInput.value = '';
        return;
    }
    const fd = new FormData();
    fd.append('action', 'get_staff_base_salary');
    fd.append('user_id', userId);
    fd.append('csrf_token', window.currentCsrfToken);
    
    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.status === 'success') {
            amountInput.value = d.salary;
            // Subtle highlight effect to show it's updated
            amountInput.classList.add('bg-success-subtle');
            setTimeout(() => amountInput.classList.remove('bg-success-subtle'), 1000);
        }
    });
};

window.voidSalary = function(id) {
    window.smartConfirm('Void Payroll', 'Are you sure you want to void this payroll record? This action will be logged.', function() {
        const fd = new FormData();
        fd.append('action', 'void_salary');
        fd.append('id', id);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if(d.new_csrf) window.updateCsrfState(d.new_csrf);
            if(d.status === 'success') {
                if(typeof showToast === 'function') showToast(d.message, 'success');
                loadModule('fees.php?tab=salary');
            } else {
                if(typeof showToast === 'function') showToast(d.message, 'danger');
            }
        });
    });
};

window.printSalaryReceipt = function(id) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'print_salary.php';
    form.target = '_blank';

    const fields = {
        id,
        csrf_token: window.currentCsrfToken || ''
    };

    Object.keys(fields).forEach((name) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = fields[name];
        form.appendChild(input);
    });

    document.body.appendChild(form);
    form.submit();
    form.remove();
};

window.exportPayroll = function(format) {
    if(typeof showToast === 'function') showToast(`Exporting payroll as ${format.toUpperCase()}...`, 'info');
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'export_payroll.php';
    form.target = '_blank';

    const fields = {
        format,
        csrf_token: window.currentCsrfToken || ''
    };

    Object.keys(fields).forEach((name) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = fields[name];
        form.appendChild(input);
    });

    document.body.appendChild(form);
    form.submit();
    form.remove();
};
</script>

<!-- Expense Modal -->
<div class="modal fade" id="expenseModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 bg-light py-3">
                <h5 class="modal-title fw-bold text-dark"><i class="fas fa-receipt me-2 text-primary"></i>Record New Expense</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form data-ajax-self data-fees-submit="record-expense">
                    <input type="hidden" name="action" value="add_expense">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Expense Title</label>
                        <input type="text" class="form-control rounded-3" name="title" placeholder="e.g. Electricity Bill" required>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Category</label>
                            <select class="form-select rounded-3" name="category">
                                <option value="Utility">Utility</option>
                                <option value="Rent">Rent</option>
                                <option value="Maintenance">Maintenance</option>
                                <option value="Office Supplies">Office Supplies</option>
                                <option value="Marketing">Marketing</option>
                                <option value="Other" selected>Other</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Date</label>
                            <input type="date" class="form-control rounded-3" name="expense_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Amount (<?php echo INST_CURRENCY_SYMBOL; ?>)</label>
                        <input type="number" step="0.01" class="form-control rounded-3 fw-bold" name="amount" placeholder="0.00" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-bold">Description (Optional)</label>
                        <textarea class="form-control rounded-3" name="description" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm">Save Expense Record</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- BATCH EMAIL PROGRESS MODAL -->
<div class="modal fade" id="emailProgressModal" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4 text-center">
                <div class="mb-3">
                    <i class="fas fa-paper-plane text-primary fa-3x animate-bounce"></i>
                </div>
                <h5 class="fw-bold">Sending Notifications</h5>
                <p class="text-muted small mb-4">Please keep this window open while we notify students in batches.</p>
                
                <div class="progress rounded-pill mb-3 fees-email-progress-track">
                    <div id="emailProgressBar" class="progress-bar progress-bar-striped progress-bar-animated fees-email-progress-bar" data-progress="0"></div>
                </div>
                
                <div class="d-flex justify-content-between small fw-bold text-muted mb-4">
                    <span>Processed: <span id="emailSentCount">0</span>/<span id="emailTotalCount">0</span></span>
                    <span id="emailPercent">0%</span>
                </div>
                
                <button id="closeEmailBtn" type="button" class="btn btn-light w-100 rounded-pill d-none" data-bs-dismiss="modal" data-fees-action="load-module" data-module="fees.php">Done & Close</button>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
window.sortTable = function(n, headerEl) {
    var table = headerEl.closest('table');
    var tbody = table.querySelector('tbody');
    
    var dir = headerEl.getAttribute('data-sort-dir') === 'asc' ? 'desc' : 'asc';
    headerEl.setAttribute('data-sort-dir', dir);
    
    var icons = table.querySelectorAll('th .sort-icon');
    icons.forEach(ico => {
        ico.className = 'fas fa-sort sort-icon ms-1 sort-icon-muted';
    });
    
    var activeIcon = headerEl.querySelector('.sort-icon');
    var rows = Array.from(table.rows).slice(1);
    
    var sortableRows = [];
    var nonSortableRows = [];
    
    rows.forEach(r => {
        if(r.querySelector('.spinner-border') || r.cells.length <= 1) {
            nonSortableRows.push(r);
        } else {
            sortableRows.push(r);
        }
    });

    sortableRows.sort(function(a, b) {
        var x = a.getElementsByTagName("TD")[n];
        var y = b.getElementsByTagName("TD")[n];
        if(!x || !y) return 0;
        
        var xContent = x.innerText.toLowerCase().replace(/[^a-z0-9.]/gi, '');
        var yContent = y.innerText.toLowerCase().replace(/[^a-z0-9.]/gi, '');
        
        if (!isNaN(parseFloat(xContent)) && !isNaN(parseFloat(yContent))) {
            xContent = parseFloat(xContent);
            yContent = parseFloat(yContent);
        }

        if (xContent < yContent) return dir === 'asc' ? -1 : 1;
        if (xContent > yContent) return dir === 'asc' ? 1 : -1;
        return 0;
    });

    sortableRows.forEach(r => tbody.appendChild(r));
    nonSortableRows.forEach(r => tbody.appendChild(r));
    
    if(activeIcon) {
        activeIcon.className = dir === 'asc' ? 'fas fa-sort-up sort-icon ms-1 text-primary' : 'fas fa-sort-down sort-icon ms-1 text-primary';
    }
};

window.openBatchEmailProgress = function() {
    // 1. Get total pending FIRST
    const fd = new FormData();
    fd.append('action', 'get_pending_email_count');
    fd.append('csrf_token', window.currentCsrfToken);
    
    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.status === 'success' && d.count > 0) {
            // Only show modal if we have emails to send
            const modalEl = document.getElementById('emailProgressModal');
            let modal = bootstrap.Modal.getInstance(modalEl);
            if (!modal) {
                modal = new bootstrap.Modal(modalEl);
            }
            
            // Reset UI
            document.getElementById('emailProgressBar').dataset.progress = '0';
            document.getElementById('emailSentCount').innerText = '0';
            document.getElementById('emailPercent').innerText = '0%';
            document.getElementById('closeEmailBtn').classList.add('d-none');
            
            document.getElementById('emailTotalCount').innerText = d.count;
            modal.show();
            window.processNextEmailChunk(0, d.count);
        } else {
            // No emails to send, don't show modal
            if (d.disabled) {
                if(typeof showToast === 'function') showToast('Emails disabled in Settings. Processing SMS...', 'warning');
            } else {
                if(typeof showToast === 'function') showToast('No pending emails to send.', 'info');
            }
            
            // Refresh the list immediately so generated invoices appear
            if(typeof loadModule === 'function') loadModule('fees.php');
            
            // If there's an active modal somehow, hide it
            const activeModalEl = document.getElementById('emailProgressModal');
            if (activeModalEl) {
                const activeModal = bootstrap.Modal.getInstance(activeModalEl);
                if (activeModal) activeModal.hide();
            }
        }
    });
};

window.processNextEmailChunk = function(sent, total) {
    const fd = new FormData();
    fd.append('action', 'process_email_chunk');
    fd.append('csrf_token', window.currentCsrfToken);
    
    fetch('fees.php?ajax=1', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.status === 'success') {
            const batchProcessed = (d.processed + d.failed) || 0;
            const newSent = sent + batchProcessed;
            
            // Update Progress
            const pct = Math.min(100, Math.round((newSent / total) * 100));
            document.getElementById('emailProgressBar').dataset.progress = String(Math.round(pct / 10) * 10);
            document.getElementById('emailSentCount').innerText = newSent;
            document.getElementById('emailPercent').innerText = pct + '%';
            
            if (newSent < total && batchProcessed > 0) {
                // Next Batch
                window.processNextEmailChunk(newSent, total);
            } else {
                // Finish
                document.getElementById('emailProgressBar').classList.remove('progress-bar-animated');
                document.getElementById('emailProgressBar').classList.add('bg-success');
                document.getElementById('closeEmailBtn').classList.remove('d-none');
                if(typeof showToast === 'function') showToast('All notifications have been processed.', 'success');
            }
        }
    }).catch(err => {
        document.getElementById('emailProgressBar').classList.remove('progress-bar-animated');
        document.getElementById('emailProgressBar').classList.add('bg-danger');
        document.getElementById('closeEmailBtn').classList.remove('d-none');
        if(typeof showToast === 'function') showToast('Network error while processing emails. Check logs.', 'error');
        console.error("Email Batch Error:", err);
    });
};

// --- Tab Persistence & URL Sync ---
(function() {
    const tabButtons = document.querySelectorAll('#financeTabs button[data-bs-toggle="tab"]');
    tabButtons.forEach(btn => {
        btn.addEventListener('shown.bs.tab', function(e) {
            const tabId = e.target.getAttribute('data-bs-target').replace('#', '');
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tabId);
            // Replace state to avoid bloating history but keeping URL synced
            window.history.replaceState(window.history.state, '', url);
        });
    });
})();
</script>
<?php ob_end_flush(); ?>
