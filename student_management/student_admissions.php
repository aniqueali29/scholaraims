<?php
require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/email_service.php');
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

function admissionsDeny($message = 'Access denied.', $statusCode = 403) {
    global $isAjax;
    http_response_code($statusCode);
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
    } else {
        echo "<div class='alert alert-danger m-4'>" . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "</div>";
    }
    exit;
}

if (empty($_SESSION['user_id']) || (($_SESSION['role'] ?? '') === 'student')) {
    admissionsDeny('Please sign in with a staff account.', 401);
}

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

if (!checkPermission('registration_records')) {
    admissionsDeny('You do not have permission to manage admission records.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
        admissionsDeny('Invalid security token.');
    }
}

// Handle Actions (Approve/Reject/Delete)
if (isset($_POST['action'])) {
    if ($isAjax) {
        ob_clean();
        header('Content-Type: application/json');
    }
    $submissionId = intval($_POST['id'] ?? 0);

    if ($_POST['action'] === 'update_status') {
        $status = $_POST['status'];
        // Ownership Check
        $check = $conn->prepare("SELECT s.id FROM reg_submissions s JOIN academic_sessions sess ON s.session_id = sess.id WHERE s.id = ? AND sess.institution_id = ?");
        $check->bind_param("ii", $submissionId, $inst_id);
        $check->execute();
        if ($check->get_result()->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            exit;
        }

        $stmt = $conn->prepare("UPDATE reg_submissions SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $submissionId);
        if ($stmt->execute()) {
            if ($status === 'rejected') {
                $reason = $_POST['reason'] ?? 'Not specified';
                $q_stmt = $conn->prepare("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ? AND field_name IN ('email', 'full_name', 'name')");
                $q_stmt->bind_param("i", $submissionId);
                $q_stmt->execute();
                $q = $q_stmt->get_result();
                $email = '';
                $name = 'Applicant';
                while ($rd = $q->fetch_assoc()) {
                    if ($rd['field_name'] == 'email') $email = $rd['field_value'];
                    if (strpos($rd['field_name'], 'name') !== false) $name = $rd['field_value'];
                }
                $q_stmt->close();
                
                logAdminAction($conn, $inst_id, $_SESSION['email'], "ADMISSION_STATUS_UPDATE", "Rejected admission application ID: $submissionId (Applicant: $name) for reason: $reason");

                if ($email) {
                    try {
                        EmailService::sendApplicationRejected($email, $name, $reason);
                    } catch (Throwable $e) {
                        error_log("Failed to send rejection email: " . $e->getMessage());
                    }
                }
            } else {
                logAdminAction($conn, $inst_id, $_SESSION['email'], "ADMISSION_STATUS_UPDATE", "Updated admission application ID: $submissionId status to: $status");
            }
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
        }
        else {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit;
    }

    if ($_POST['action'] === 'delete') {
        // Ownership Check
        $check = $conn->prepare("SELECT s.id FROM reg_submissions s JOIN academic_sessions sess ON s.session_id = sess.id WHERE s.id = ? AND sess.institution_id = ?");
        $check->bind_param("ii", $submissionId, $inst_id);
        $check->execute();
        if ($check->get_result()->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            exit;
        }

        $del_stmt = $conn->prepare("DELETE FROM reg_submissions WHERE id = ?");
        $del_stmt->bind_param("i", $submissionId);
        $del_stmt->execute();
        $del_stmt->close();
        logAdminAction($conn, $inst_id, $_SESSION['email'], "ADMISSION_DELETE", "Deleted admission application ID: $submissionId");
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    }

    if ($_POST['action'] === 'view_details') {
        $data = [];
        $stmt = $conn->prepare("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ?");
        $stmt->bind_param("i", $submissionId);
        $stmt->execute();
        $res = $stmt->get_result();
        while($row = $res->fetch_assoc()) $data[] = $row;
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'data' => $data]);
        exit;
    }

    if ($_POST['action'] === 'prepare_enrollment') {
        $inst = requireInstitutionApproval($conn);
        $inst_id = $inst['id'];
        
        // Fetch submission basic info
        $sub_stmt = $conn->prepare("SELECT * FROM reg_submissions WHERE id = ?");
        $sub_stmt->bind_param("i", $submissionId);
        $sub_stmt->execute();
        $sub = $sub_stmt->get_result()->fetch_assoc();
        $sub_stmt->close();
        
        // Fetch submission data for prepopulation (normalized keys)
        $data = [];
        $data_stmt = $conn->prepare("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ?");
        $data_stmt->bind_param("i", $submissionId);
        $data_stmt->execute();
        $res = $data_stmt->get_result();
        while($r = $res->fetch_assoc()) {
            $key = strtolower(trim($r['field_name']));
            $data[$key] = $r['field_value'];
        }
        $data_stmt->close();
        
        // Match Department explicitly if provided
        $dept_id = 0;
        $dept_matched_key = '';
        foreach($data as $k => $v) {
            if(strpos($k, 'dept') !== false || strpos($k, 'department') !== false) {
                $dname = trim($v);
                $dept_matched_key = $k;
                $dchk = $conn->prepare("SELECT id FROM departments WHERE (name = ? OR name LIKE ?) AND institution_id = ?");
                $like_dname = '%' . $dname . '%';
                $dchk->bind_param("ssi", $dname, $like_dname, $inst_id);
                $dchk->execute();
                $dr = $dchk->get_result()->fetch_assoc();
                if($dr) {
                    $dept_id = $dr['id'];
                }
                break;
            }
        }

        $tech_id = 0;
        $tname = '';
        $matched_key = '';
        
        foreach($data as $k => $v) {
            if(strpos($k, 'tech') !== false || strpos($k, 'course') !== false || 
               strpos($k, 'program') !== false || strpos($k, 'interest') !== false || 
               strpos($k, 'select') !== false || strpos($k, 'major') !== false) {
                $tname = trim($v);
                $matched_key = $k;
                break;
            }
        }

        if(!empty($tname)) {
            $all_techs_res = $conn->query("SELECT t.id, t.name, t.dept_id FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = $inst_id");
            $best_match_id = 0;
            $best_match_dept = 0;
            $best_score = 0;
            while($at = $all_techs_res->fetch_assoc()) {
                if(strtolower($at['name']) === strtolower($tname)) {
                    $best_match_id = $at['id'];
                    $best_match_dept = $at['dept_id'];
                    $best_score = 100;
                    break;
                }
                if(stripos($at['name'], $tname) !== false || stripos($tname, $at['name']) !== false) {
                    if(90 > $best_score) {
                        $best_score = 90;
                        $best_match_id = $at['id'];
                        $best_match_dept = $at['dept_id'];
                    }
                    continue;
                }
                similar_text(strtolower($tname), strtolower($at['name']), $pct);
                if($pct >= 50 && $pct > $best_score) {
                    $best_score = $pct;
                    $best_match_id = $at['id'];
                    $best_match_dept = $at['dept_id'];
                }
            }
            if($best_match_id > 0) {
                $tech_id = $best_match_id;
                $dept_id = $best_match_dept;
            }
        }

        if($dept_id == 0) {
            $dept_count_res = $conn->query("SELECT id FROM departments WHERE institution_id = $inst_id LIMIT 2");
            $dept_rows = $dept_count_res->fetch_all(MYSQLI_ASSOC);
            if(count($dept_rows) === 1) {
                $dept_id = (int)$dept_rows[0]['id'];
            }
        }

        // Get dropdown options
        $sessions = [];
        $res = $conn->query("SELECT id, name FROM academic_sessions WHERE institution_id = $inst_id ORDER BY id DESC");
        while($r = $res->fetch_assoc()) $sessions[] = $r;

        $depts = [];
        $res = $conn->query("SELECT id, name FROM departments WHERE institution_id = $inst_id ORDER BY name");
        while($r = $res->fetch_assoc()) $depts[] = $r;

        $techs = [];
        $res = $conn->query("SELECT t.id, t.name, t.dept_id FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = $inst_id ORDER BY t.name");
        while($r = $res->fetch_assoc()) $techs[] = $r;

        $classes = [];
        $class_res = $conn->query("SELECT DISTINCT class_name FROM students WHERE institution_id = $inst_id AND class_name != '' UNION SELECT DISTINCT class_name FROM subjects WHERE institution_id = $inst_id AND class_name != '' ORDER BY class_name");
        while($r = $class_res->fetch_assoc()) $classes[] = $r['class_name'];

        // Suggested Roll No: Year + Count
        $year = date('Y');
        $roll_q = $conn->prepare("SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND roll_no LIKE ?");
        $year_like = $year . '%';
        $roll_q->bind_param("is", $inst_id, $year_like);
        $roll_q->execute();
        $count = $roll_q->get_result()->fetch_assoc()['total'] + 1;
        $suggested_roll = $year . str_pad($count, 3, '0', STR_PAD_LEFT);

        echo json_encode([
            'success' => true, 
            'submission' => $sub,
            'data' => $data,
            'tech_id' => $tech_id,
            'dept_id' => $dept_id,
            'sessions' => $sessions,
            'depts' => $depts,
            'techs' => $techs,
            'classes' => $classes,
            'suggested_roll' => $suggested_roll,
            'active_session_id' => $inst['active_session_id'] ?? 0,
            'tech_matched_key' => $matched_key,
            'dept_matched_key' => $dept_matched_key
        ]);
        exit;
    }

    if ($_POST['action'] === 'complete_enrollment') {
        require_once('../includes/student_security_helpers.php');
        $inst = requireInstitutionApproval($conn);
        $inst_id = $inst['id'];

        $sub_id = intval($_POST['submission_id']);
        $roll_no = sanitizeRollNumber($_POST['roll_no']);
        $name = sanitizeStudentName($_POST['full_name']);
        $email = $_POST['email'] ?? '';
        $phone = $_POST['phone'] ?? '';
        $parent_phone = $_POST['parent_phone'] ?? '';
        $dept_id = intval($_POST['department_id']);
        $tech_id = intval($_POST['technology_id']);
        $sess_id = intval($_POST['session_id']);
        $class_name = $_POST['class_name'] ?? 'N/A';
        $section = $_POST['section'] ?? 'A';
        $gender = $_POST['gender'] ?? 'male';
        $dob = $_POST['dob'] ?? date('Y-m-d');
        $father_name = $_POST['father_name'] ?? '';
        $address = $_POST['address'] ?? '';
        $cnic = $_POST['cnic'] ?? '';
        $student_image = $_POST['student_image'] ?? 'placeholder.png';

        // Check roll no
        if (rollNumberExists($conn, $inst_id, $roll_no)) {
            $safe_roll = htmlspecialchars($roll_no, ENT_QUOTES, 'UTF-8');
            echo json_encode(['success' => false, 'message' => "Roll Number $safe_roll is already taken."]);
            exit;
        }

        // Generate Username & Temp Password
        $username = generateUniqueUsername($conn, $inst_id);
        $temp_pass = bin2hex(random_bytes(4)); // 8 char random pass
        $hashed_pass = password_hash($temp_pass, PASSWORD_DEFAULT);

        $conn->begin_transaction();
        try {
            // Validation
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid email format provided.");
            }
            if (!preg_match('/^[0-9+ ]{7,20}$/', $phone)) {
                $phone = ''; // Or throw error - choosing to empty it if invalid but allow proceed if name/roll are ok? 
                // User said "not validated", so let's be strict.
                throw new Exception("Invalid phone number format.");
            }

            // 1. Create User (Auto-verify since admin created/approved it)
            $u_stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, ?, ?, ?, ?, 'student', 1)");
            $u_stmt->bind_param("issss", $inst_id, $name, $email, $username, $hashed_pass);
            $u_stmt->execute();
            $user_id = $conn->insert_id;

            // 2. Create Student
            $s_stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, department_id, technology_id, roll_no, name, father_name, gender, dob, address, cnic, email, phone, parent_phone, class_name, section, username, student_image) 
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $s_stmt->bind_param("iiiissssssssssssss", $inst_id, $sess_id, $dept_id, $tech_id, $roll_no, $name, $father_name, $gender, $dob, $address, $cnic, $email, $phone, $parent_phone, $class_name, $section, $username, $student_image);
            $s_stmt->execute();

            // 3. Mark Submission as Approved & Ported
            $appr_stmt = $conn->prepare("UPDATE reg_submissions SET status = 'approved' WHERE id = ?");
            $appr_stmt->bind_param("i", $sub_id);
            $appr_stmt->execute();
            $appr_stmt->close();

            $conn->commit();

            // Send Application Approved Email with Student Credentials
            $email_sent = false;
            if (!empty($email)) {
                try {
                    $loginUrl = "http://" . $_SERVER['HTTP_HOST'] . "/scholaraims/auth/login.php";
                    $email_sent = EmailService::sendApplicationApproved($email, $name, $username, $temp_pass, $loginUrl);
                } catch (Throwable $e) {
                    error_log("Failed to send approval email: " . $e->getMessage());
                }
            }

            logAdminAction($conn, $inst_id, $_SESSION['email'], "ADMISSION_ENROLL_COMPLETE", "Completed enrollment for applicant: $name (Roll: $roll_no) (Username: $username)");

            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => true, 'username' => $username, 'password' => $temp_pass, 'email_sent' => $email_sent]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => "Enrollment Error DB: " . $e->getMessage()]);
        }
        exit;
    }
}

// --- Filter & Search Logic ---
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$session_filter = $_GET['session_id'] ?? '';

$where_clauses = ["sess.institution_id = " . intval($inst_id)]; // Ensure we only see current institution's data

if (!empty($search)) {
    $search_safe = $conn->real_escape_string($search);
    $where_clauses[] = "(s.reference_id LIKE '%$search_safe%' OR EXISTS (SELECT 1 FROM reg_submission_data rd WHERE rd.submission_id = s.id AND rd.field_value LIKE '%$search_safe%'))";
}

if (!empty($status_filter)) {
    $where_clauses[] = "s.status = '" . $conn->real_escape_string($status_filter) . "'";
}

if (!empty($session_filter)) {
    $where_clauses[] = "s.session_id = " . intval($session_filter);
}

$where_sql = " WHERE " . implode(" AND ", $where_clauses);

// Pagination Setup
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 100;

$count_res = $conn->query("SELECT COUNT(*) as total FROM reg_submissions s JOIN academic_sessions sess ON s.session_id = sess.id $where_sql");
$total_records = $count_res->fetch_assoc()['total'];
$total_pages = max(1, ceil($total_records / $per_page));
$offset = ($page - 1) * $per_page;

$limit_sql = isset($_GET['export_csv']) ? "" : " LIMIT $per_page OFFSET $offset";

$submissions = [];
$sql = "SELECT s.*, sess.name as session_name FROM reg_submissions s JOIN academic_sessions sess ON s.session_id = sess.id $where_sql ORDER BY s.created_at DESC $limit_sql"; // nosemgrep


$res = $conn->query($sql);
if ($res) {
    $nameStmt = $conn->prepare("SELECT field_value FROM reg_submission_data WHERE submission_id = ? AND (field_name LIKE '%name%' OR field_name LIKE '%full_name%') LIMIT 1");
    while($row = $res->fetch_assoc()) {
        $sid = intval($row['id']);
        $nameStmt->bind_param("i", $sid);
        $nameStmt->execute();
        $nameRes = $nameStmt->get_result();
        $row['applicant_name'] = ($nameRes && $nameRes->num_rows > 0) ? $nameRes->fetch_assoc()['field_value'] : 'Unknown Applicant';
        $submissions[] = $row;
    }
    $nameStmt->close();
}

// Global Stats for Analytics Cards (unpaginated)
$stats_sql = "SELECT 
    COUNT(CASE WHEN s.status = 'pending' THEN 1 END) as pending_count,
    COUNT(CASE WHEN s.status = 'approved' THEN 1 END) as approved_count,
    AVG(s.evaluation_score) as avg_score,
    COUNT(*) as total
    FROM reg_submissions s 
    JOIN academic_sessions sess ON s.session_id = sess.id
    $where_sql";
$stats_res = $conn->query($stats_sql)->fetch_assoc();
$pending_count = $stats_res['pending_count'] ?? 0;
$approved_count = $stats_res['approved_count'] ?? 0;
$avg_score = $stats_res['avg_score'] ?? 0;
$total_overall = $stats_res['total'] ?? 0;

// CSV Export Handling
if (isset($_GET['export_csv'])) {
    ob_clean();
    $dl_status = !empty($_GET['status']) ? ucfirst(preg_replace('/[^a-zA-Z0-9]/', '', $_GET['status'])) : 'AllStatuses';
    $search_tag = !empty($_GET['search']) ? '_Searched' : '';
    $filename = "Admissions_{$dl_status}{$search_tag}_" . date('Hi') . ".csv";

    // Dynamic field extraction for exported submissions
    $dynamic_fields = [];
    $submission_values = [];
    if (!empty($submissions)) {
        $sub_ids = array_column($submissions, 'id');
        $ids_str = implode(',', array_map('intval', $sub_ids));
        $data_res = $conn->query("SELECT submission_id, field_name, field_value FROM reg_submission_data WHERE submission_id IN ($ids_str)");
        if ($data_res) {
            while ($d_row = $data_res->fetch_assoc()) {
                $field = trim($d_row['field_name']);
                // Normalize field header to be human-readable
                $formatted_field = ucwords(str_replace('_', ' ', $field));
                if (!in_array($formatted_field, $dynamic_fields)) {
                    $dynamic_fields[] = $formatted_field;
                }
                $submission_values[$d_row['submission_id']][$formatted_field] = $d_row['field_value'];
            }
        }
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $output = fopen('php://output', 'w');
    
    // Header includes standard fields + dynamic registration form fields
    $headers = array_merge(['Reference ID', 'Applicant Name', 'Evaluation Score', 'Session Name', 'Submission Date', 'Status'], $dynamic_fields);
    fputcsv($output, $headers);

    foreach ($submissions as $sub) {
        $row_data = [
            $sub['reference_id'],
            $sub['applicant_name'],
            number_format($sub['evaluation_score'], 1) . '%',
            $sub['session_name'],
            date('Y-m-d H:i:s', strtotime($sub['created_at'])),
            strtoupper($sub['status'])
        ];
        foreach ($dynamic_fields as $field) {
            $row_data[] = $submission_values[$sub['id']][$field] ?? '';
        }
        fputcsv($output, $row_data);
    }
    fclose($output);
    logAdminAction($conn, $institution['id'], $_SESSION['email'] ?? 'Unknown Admin', "ADMISSION_EXPORT", "Exported admissions records to CSV: $filename");
    exit;
}

// Fetch available sessions for filter
$available_sessions = [];
$sess_res = $conn->query("SELECT id, name FROM academic_sessions WHERE institution_id = " . intval($institution['id']) . " ORDER BY id DESC");
while($sr = $sess_res->fetch_assoc()) $available_sessions[] = $sr;

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Admissions | Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<?php endif; ?>

<style>
    :host, .admissions-container, .modal-content, body {
        font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
    }

    .admissions-container { max-width: 100%; margin: 0 auto; }
    
    .head-header {
        font-weight: 600;
        letter-spacing: -0.5px;
        color: #1e293b;
    }

    /* ── Glassmorphism Core ───── */
    .glass-panel {
        background: rgba(255, 255, 255, 0.7);
        backdrop-filter: blur(15px);
        -webkit-backdrop-filter: blur(15px);
        border: 1px solid rgba(255, 255, 255, 0.4);
        border-radius: 20px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.03);
    }

    .icon-circle {
        width: 56px;
        height: 56px;
        border-radius: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }

    .admissions-card { 
        background: white; 
        border-radius: 20px; 
        border: 1px solid #f1f5f9; 
        box-shadow: 0 1px 3px rgba(0,0,0,0.02); 
        margin-bottom: 20px; 
        overflow: hidden; 
    }

    .btn-add-main {
        background: #4f46e5; color: white; border-radius: 50px; padding: 10px 24px; font-weight: 600; 
        box-shadow: 0 10px 15px -3px rgba(79, 70, 229, 0.3); border: none; transition: all 0.3s;
        cursor: pointer; display: inline-flex; align-items: center; gap: 8px;
        white-space: nowrap; font-size: 0.9rem;
    }
    .btn-add-main:hover { background: #4338ca; color: white; transform: translateY(-1px); }

    .status-badge { padding: 6px 12px; border-radius: 50px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; }
    .status-pending { background: #fffbeb; color: #d97706; }
    .status-approved { background: #f0fdf4; color: #16a34a; }
    .status-rejected { background: #fef2f2; color: #dc2626; }

    .admissions-table { width: 100%; border-collapse: collapse; }
    .admissions-table th { text-align: left; padding: 18px 20px; background: #f8fafc; color: #64748b; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1px solid #e2e8f0; }
    .admissions-table td { padding: 18px 20px; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem; color: #1e293b; font-weight: 500; }
    .admissions-table tr:hover { background: #f8fbff; }

    .action-btn { 
        width: 36px; height: 36px; border-radius: 10px; border: 1px solid #f1f5f9;
        background: #fff; color: #94a3b8; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s;
        text-decoration: none;
    }
    .action-btn:hover { background: #f8fafc; color: #4f46e5; border-color: #e2e8f0; }
    .action-btn.delete:hover { color: #ef4444; }

    /* Detail View Modal Style */
    .details-overlay { display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.4); align-items: center; justify-content: center; backdrop-filter: blur(8px); }
    .details-modal { background: white; width: 95%; max-width: 750px; max-height: 85vh; border-radius: 24px; overflow: hidden; display: flex; flex-direction: column; border: 1px solid rgba(255,255,255,0.2); box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); }
    .details-header { padding: 24px 28px; border-bottom: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; background: #fff; }
    .details-body { padding: 28px; overflow-y: auto; flex-grow: 1; background: #fff; }
    .details-footer { padding: 20px 28px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 12px; background: #f8fafc; }
    
    .detail-grid { display: grid; grid-template-columns: 1fr 2fr; gap: 16px; margin-bottom: 10px; }
    .detail-item { padding: 14px 18px; background: #f8fafc; border-radius: 12px; border: 1px solid #f1f5f9; display: flex; flex-direction: column; gap: 6px; }
    .detail-label { font-weight: 600; color: #64748b; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; }
    .detail-value { color: #1e293b; font-size: 0.95rem; font-weight: 500; word-break: break-word; }
    .detail-value.file-link { color: #4f46e5; text-decoration: none; display: flex; align-items: center; gap: 8px; font-weight: 600; }

    .empty-state { text-align: center; padding: 80px 20px; color: #94a3b8; }
    .empty-state i { font-size: 4.5rem; margin-bottom: 24px; opacity: 0.15; color: #1e293b; }
    .empty-state h3 { font-weight: 600; color: #1e293b; margin-bottom: 10px; }

    .btn-status-action.reject:hover { background: #fee2e2; transform: translateY(-1px); }

    .btn-convert { height: 40px; min-width: auto; justify-content: center; background: #6366f1; color: white; border-radius: 10px; padding: 0 20px; font-size: 0.85rem; font-weight: 600; border: none; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 0 4px 12px rgba(99, 102, 241, 0.15); }
    .btn-convert:hover { background: #4f46e5; transform: translateY(-1px); box-shadow: 0 6px 15px rgba(99, 102, 241, 0.25); }

    .btn-status-action { height: 40px; min-width: auto; justify-content: center; border-radius: 10px; padding: 0 18px; font-weight: 600; font-size: 0.82rem; border: none; cursor: pointer; transition: all 0.3s; display: flex; align-items: center; }
    .btn-status-action.approve { background: #10b981; color: white; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.15); }
    .btn-status-action.approve:hover { background: #059669; transform: translateY(-1px); box-shadow: 0 6px 15px rgba(16, 185, 129, 0.25); }
    .btn-status-action.reject { background: #fff1f2; color: #e11d48; border: 1.5px solid #ffe4e6; }
    .btn-status-action.reject:hover { background: #ffe4e6; transform: translateY(-1px); }

    /* Custom Scrollbar */
    .details-body::-webkit-scrollbar { width: 6px; }
    .details-body::-webkit-scrollbar-track { background: transparent; }
    .details-body::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
    .details-body::-webkit-scrollbar-thumb:hover { background: #cbd5e1; }

    /* Enrollment Modal Specific */
    .enroll-form-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 24px; }
    .enroll-input-group { display: flex; flex-direction: column; gap: 8px; }
    .enroll-label { font-size: 0.7rem; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.08em; }
    .enroll-input { padding: 14px 18px; border-radius: 14px; border: 1.5px solid #f1f5f9; background: #f8fafc; font-family: inherit; font-weight: 500; font-size: 0.95rem; outline: none; transition: all 0.2s; color: #1e293b; }
    .enroll-input:focus { background: #fff; border-color: #6366f1; box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.1); }

    /* Filter Bar Styling */
    .filter-bar {
        background: white;
        padding: 20px;
        border-radius: 18px;
        border: 1px solid #f1f5f9;
        margin-bottom: 25px;
        display: flex;
        flex-wrap: wrap;
        gap: 15px;
        align-items: flex-end;
    }
    .filter-group { flex: 1; min-width: 200px; }
    .filter-label { font-size: 0.65rem; font-weight: 800; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 6px; display: block; }
    .filter-input { 
        width: 100%; height: 44px; padding: 0 16px; border-radius: 12px; border: 1.5px solid #f1f5f9; 
        background: #f8fafc; font-size: 0.9rem; font-weight: 600; color: #1e293b; outline: none; transition: all 0.2s;
    }
    .filter-input:focus { border-color: #4f46e5; background: #fff; box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.05); }
    .btn-filter {
        height: 44px; padding: 0 25px; border-radius: 12px; background: #4f46e5; color: white; border: none; font-weight: 700; font-size: 0.85rem; transition: all 0.3s;
    }
    .btn-filter:hover { background: #4338ca; color: #ffffffff; transform: translateY(-1px); }
    .btn-reset {
        height: 44px; width: 44px; padding: 0; border-radius: 12px; background: #f1f5f9; color: #64748b; border: none; display: flex; align-items: center; justify-content: center; transition: all 0.2s;
    }
    .btn-reset:hover { background: #e2e8f0; color: #1e293b; }

    @media (max-width: 768px) {
        .head-header {
            font-size: 1.4rem !important;
        }
        .btn-add-main {
            padding: 8px 16px;
            font-size: 0.8rem;
            flex: 1;
            justify-content: center;
        }
        .admissions-container {
            padding-left: 15px !important;
            padding-right: 15px !important;
        }
    }

    @media (max-width: 576px) {
        .d-flex.gap-3 {
            width: 100%;
        }
        .enroll-form-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="admissions-container container-fluid px-4 py-4">
    <!-- Header Area -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-0">
                <i class="fas fa-user-plus text-primary" style="font-size: 1.8rem;"></i>
                Student Admissions
            </h2>
            <div class="d-flex align-items-center gap-2 mt-1" style="color: #64748b; font-weight: 600; font-size: 0.95rem;">
                <i class="fas fa-info-circle"></i>
                <span>Reviewing applications from the online registration portal</span>
            </div>
        </div>
        <div class="d-flex gap-3">
            <button class="btn-add-main" style="background: #10b981;" data-admissions-action="export-csv">
                <i class="fas fa-file-csv"></i>Export CSV
            </button>
            <button class="btn-add-main" data-admissions-action="refresh">
                <i class="fas fa-sync-alt"></i>Refresh List
            </button>
        </div>
    </div>

    <!-- Analytics Cards -->
    <div class="row g-4 mb-4">
        <div class="col-md-3">
            <div class="filter-bar p-4 mb-0 d-block text-center" style="border-radius: 20px;">
                <span class="filter-label" style="font-size: 0.75rem;">Total Applications</span>
                <h2 class="mb-0 fw-800" style="color: #4f46e5;"><?= $total_overall ?></h2>
            </div>
        </div>
        <div class="col-md-3">
            <div class="filter-bar p-4 mb-0 d-block text-center" style="border-radius: 20px;">
                <span class="filter-label" style="font-size: 0.75rem;">Pending Review</span>
                <h2 class="mb-0 fw-800" style="color: #f59e0b;"><?= $pending_count ?></h2>
            </div>
        </div>
        <div class="col-md-3">
            <div class="filter-bar p-4 mb-0 d-block text-center" style="border-radius: 20px;">
                <span class="filter-label" style="font-size: 0.75rem;">Approved/Enrolled</span>
                <h2 class="mb-0 fw-800" style="color: #10b981;"><?= $approved_count ?></h2>
            </div>
        </div>
        <div class="col-md-3">
            <div class="filter-bar p-4 mb-0 d-block text-center" style="border-radius: 20px;">
                <span class="filter-label" style="font-size: 0.75rem;">Avg. Eval Score</span>
                <h2 class="mb-0 fw-800" style="color: #6366f1; text-transform: none;"><?= number_format($avg_score, 1) ?>%</h2>
            </div>
        </div>
    </div>


    
    <!-- Filter Bar -->
    <form id="filterForm" class="filter-bar">
        <div class="filter-group">
            <label class="filter-label">Search Applicant</label>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" class="filter-input" placeholder="Name or Ref ID...">
        </div>
        <div class="filter-group" style="max-width: 180px;">
            <label class="filter-label">Status</label>
            <select name="status" class="filter-input">
                <option value="">All Statuses</option>
                <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="approved" <?= $status_filter === 'approved' ? 'selected' : '' ?>>Approved</option>
                <option value="rejected" <?= $status_filter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
            </select>
        </div>
        <div class="filter-group" style="max-width: 180px;">
            <label class="filter-label">Academic Session</label>
            <select name="session_id" class="filter-input">
                <option value="">All Sessions</option>
                <?php foreach($available_sessions as $s): ?>
                    <option value="<?= $s['id'] ?>" <?= $session_filter == $s['id'] ? 'selected' : '' ?>><?= htmlspecialchars($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="d-flex gap-2">
            <button type="submit" class="btn-filter">
                <i class="fas fa-filter me-2"></i>Filter
            </button>
            <button type="button" class="btn-reset" data-admissions-action="reset-filters" title="Reset Filters">
                <i class="fas fa-undo-alt"></i>
            </button>
        </div>
    </form>

    <!-- Submissions Table -->
    <div class="admissions-card">
        <div class="admissions-card-body">
            <?php if (empty($submissions)): ?>
                <div class="empty-state">
                    <i class="fas fa-folder-open"></i>
                    <h3>No Submissions Found</h3>
                    <p>Once students register through your portal, their information will appear here for review.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="admissions-table">
                        <thead>
                            <tr>
                                <th>Ref ID</th>
                                <th>Applicant Name</th>
                                <th>Eval. Score</th>
                                <th>Session</th>
                                <th>Submission Date</th>
                                <th>Status</th>
                                <th style="text-align: right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($submissions as $sub): ?>
                                <tr>
                                    <td><strong style="color: #4f46e5;"><?= $sub['reference_id'] ?></strong></td>
                                    <td>
                                        <div class="fw-600 text-dark"><?= htmlspecialchars($sub['applicant_name']) ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-800" style="color: <?= $sub['evaluation_score'] >= 80 ? '#10b981' : ($sub['evaluation_score'] >= 60 ? '#6366f1' : '#64748b') ?>;">
                                            <?= number_format($sub['evaluation_score'], 1) ?>%
                                        </div>
                                    </td>
                                    <td><span class="fw-600 text-muted"><?= htmlspecialchars($sub['session_name']) ?></span></td>
                                    <td>
                                        <div class="small fw-700 text-muted"><?= date('M d, Y', strtotime($sub['created_at'])) ?></div>
                                        <div class="small fw-600 text-muted" style="opacity: 0.7;"><?= date('h:i A', strtotime($sub['created_at'])) ?></div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?= $sub['status'] ?>">
                                            <?= $sub['status'] ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="d-flex gap-2 justify-content-end">
                                            <a href="api/export_attachments.php?id=<?= $sub['id'] ?>" target="_blank" class="action-btn" style="color: #4f46e5; text-decoration: none; display: inline-flex; align-items: center; justify-content: center;" title="Download Attachments">
                                                <i class="fas fa-download"></i>
                                            </a>
                                            <button class="action-btn" data-admissions-action="view-submission" data-id="<?= $sub['id'] ?>" data-ref-id="<?= htmlspecialchars($sub['reference_id'], ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($sub['status'], ENT_QUOTES, 'UTF-8') ?>" title="Review Application">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button class="action-btn delete" data-admissions-action="delete-submission" data-id="<?= $sub['id'] ?>" title="Remove Entry">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination controls -->
                <?php if ($total_pages > 1): ?>
                <div class="d-flex justify-content-between align-items-center mt-3 px-3 pb-3 border-top pt-3">
                    <span style="font-size: 0.85rem; color: #64748b; font-weight: 600;">Showing Page <?= $page ?> of <?= $total_pages ?> (<?= $total_records ?> Total)</span>
                    <div class="d-flex gap-2">
                        <?php if ($page > 1): ?>
                            <a href="?module=student_admissions.php&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&session_id=<?= urlencode($session_filter) ?>" class="btn-filter" style="background:#f1f5f9; color:#475569; text-decoration:none; display:inline-flex; align-items:center; height: 36px; padding: 0 16px; font-size: 0.8rem;">&laquo; Prev</a>
                        <?php endif; ?>
                        <?php if ($page < $total_pages): ?>
                            <a href="?module=student_admissions.php&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&session_id=<?= urlencode($session_filter) ?>" class="btn-filter" style="text-decoration:none; display:inline-flex; align-items:center; height: 36px; padding: 0 16px; font-size: 0.8rem;">Next &raquo;</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Details Modal -->
<div id="detailsModal" class="details-overlay">
    <div class="details-modal">
        <div class="details-header">
            <div>
                <h5 class="fw-600 mb-0" style="color: #1e293b; font-size: 1.25rem;">Application Details</h5>
                <p style="margin:4px 0 0; color: #94a3b8; font-size: 0.85rem; font-weight: 600;">Reference: <span id="modalRefId" style="color: #4f46e5;"></span></p>
            </div>
            <button data-admissions-action="close-details" style="background:none; border:none; font-size: 1.5rem; cursor:pointer; color:#94a3b8;">&times;</button>
        </div>
        <div class="details-body" id="modalDataContent">
            <!-- Dynamic data injected here -->
        </div>
        <div class="details-footer">
            <input type="hidden" id="currentSubId">
            <div class="d-flex gap-3 w-100 justify-content-end align-items-center">
                <!-- Rejection Dropdown Block -->
                <div id="rejectActionBlock" style="display: none; align-items: center; gap: 8px;">
                    <select id="rejectionReason" class="enroll-input" style="padding: 6px 12px; height: 38px; border-radius: 8px; font-size: 0.85rem; width: auto; border-color: #fecaca; background: #fff1f2; color: #991b1b; max-width: 250px;">
                        <option value="">Select Rejection Reason...</option>
                        <option value="Did not meet academic requirements">Did not meet academic requirements</option>
                        <option value="Missing required documents">Missing required documents</option>
                        <option value="Program capacity reached">Program capacity reached</option>
                        <option value="Invalid or falsified information">Invalid or falsified information</option>
                        <option value="Duplicate application">Duplicate application</option>
                        <option value="Other">Other</option>
                    </select>
                    <button class="btn-status-action reject" style="height: 38px;" data-admissions-action="trigger-reject">Confirm</button>
                    <button class="btn-status-action border text-secondary" style="height: 38px; background: white;" data-admissions-action="cancel-reject">Cancel</button>
                </div>
                
                <!-- Main Action Buttons -->
                <button id="btnRejectInit" class="btn-status-action reject" data-admissions-action="show-reject">Reject Application</button>
                <button id="btnConvert" class="btn-convert" data-admissions-action="open-enrollment">
                    <i class="fas fa-user-check"></i> Convert to Student
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Enrollment Modal -->
<div id="enrollModal" class="details-overlay">
    <div class="details-modal" style="max-width: 850px;">
        <div class="details-header" style="background: #f8fbff;">
            <div>
                <h5 class="fw-600 mb-0" style="color: #1e293b;">Finalize Enrollment</h5>
                <p style="margin:4px 0 0; color: #64748b; font-size: 0.85rem; font-weight: 600;">Convert approved submission to a student record</p>
            </div>
            <button data-admissions-action="close-enroll" style="background:none; border:none; font-size: 1.5rem; cursor:pointer; color:#94a3b8;">&times;</button>
        </div>
        <div class="details-body">
            <form id="enrollForm">
                <input type="hidden" name="submission_id" id="enrollSubId">
                <div class="enroll-form-grid">
                    <div class="enroll-input-group">
                        <label class="enroll-label">Full Name</label>
                        <input type="text" name="full_name" id="ef_name" class="enroll-input" required>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Roll Number</label>
                        <input type="text" name="roll_no" id="ef_roll" class="enroll-input" required>
                    </div>
                </div>
                <div class="enroll-form-grid mt-4">
                    <div class="enroll-input-group">
                        <label class="enroll-label">Academic Session</label>
                        <select name="session_id" id="ef_session" class="enroll-input" required></select>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Class Name</label>
                        <select name="class_name" id="ef_class" class="enroll-input" required></select>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Department</label>
                        <select name="department_id" id="ef_dept" class="enroll-input" required></select>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Technology/Course</label>
                        <select name="technology_id" id="ef_tech" class="enroll-input" required></select>
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Phone Number</label>
                        <input type="text" name="phone" id="ef_phone" class="enroll-input">
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Email Address</label>
                        <input type="email" name="email" id="ef_email" class="enroll-input">
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Section</label>
                        <input type="text" name="section" value="A" class="enroll-input">
                    </div>
                    <div class="enroll-input-group">
                        <label class="enroll-label">Gender</label>
                        <select name="gender" id="ef_gender" class="enroll-input">
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>

                <div id="dynamicFieldsContainer" class="enroll-form-grid mt-4" style="border-top: 1px dashed #e2e8f0; padding-top: 20px;">
                    <!-- Auto-generated extra fields will appear here -->
                </div>
                
                <div class="mt-4 p-3 rounded-4" style="background: #f0fdf4; border: 1px solid #bbf7d0;">
                    <div class="d-flex gap-3">
                        <i class="fas fa-shield-halved text-success mt-1"></i>
                        <div>
                            <p class="mb-1 fw-800 text-success small uppercase">Automated Account Creation</p>
                            <p class="mb-0 text-dark small fw-600" style="opacity: 0.8;">The system will automatically generate a unique username and a temporary password for this student to access the portal.</p>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        <div class="details-footer">
            <button class="btn-status-action reject" data-admissions-action="close-enroll">Cancel</button>
            <button class="btn-convert" id="btnSubmitEnroll" data-admissions-action="submit-enrollment">
                <i class="fas fa-check-circle"></i> Confirm & Enroll Student
            </button>
        </div>
    </div>
</div>

<script>
    const admissionsCsrfToken = <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>;

    function attachAdmissionsCsrf(formData) {
        formData.set('csrf_token', admissionsCsrfToken);
        return formData;
    }

    document.addEventListener('click', function(e) {
        const actionEl = e.target.closest('[data-admissions-action]');
        if (!actionEl) return;
        const action = actionEl.dataset.admissionsAction;

        if (action === 'export-csv') exportCSV();
        else if (action === 'refresh') refreshAdmissions();
        else if (action === 'reset-filters') resetFilters();
        else if (action === 'view-submission') viewSubmissionDetails(actionEl.dataset.id, actionEl.dataset.refId, actionEl.dataset.status);
        else if (action === 'delete-submission') deleteSubmission(actionEl.dataset.id);
        else if (action === 'close-details') closeDetailsModal();
        else if (action === 'trigger-reject') triggerRejectFlow();
        else if (action === 'cancel-reject') cancelRejectFlow();
        else if (action === 'show-reject') showRejectDropdown();
        else if (action === 'open-enrollment') openEnrollmentModal();
        else if (action === 'close-enroll') closeEnrollModal();
        else if (action === 'submit-enrollment') submitEnrollment();
    });

    document.getElementById('filterForm')?.addEventListener('submit', applyFilters);

    window.refreshAdmissions = function() {
        window.location.reload();
    };

    window.exportCSV = function() {
        const form = document.getElementById('filterForm');
        const formData = new FormData(form);
        const params = new URLSearchParams(formData);
        
        let statusStr = formData.get('status') ? formData.get('status').toUpperCase() : '<b style="color:var(--bs-primary)">All Statuses</b>';
        let searchStr = formData.get('search') ? formData.get('search') : '<b style="color:#ef4444">None (Exporting Everyone)</b>';
        let sessStr = formData.get('session_id') ? formData.get('session_id') : '<b style="color:var(--bs-primary)">All Sessions</b>';

        smartConfirm(
            'Confirm Data Export',
            `You are requesting a CSV export with the following filters explicitly applied:<br><br>
            <div style="background:#f8fafc; padding:15px; border-radius:10px; text-align:left; font-size:14px; margin-top:10px; border: 1px solid #e2e8f0;">
                <b>Name/Ref ID:</b> ${searchStr}<br>
                <b>Status Filter:</b> ${statusStr}<br>
                <b>Session ID:</b> ${sessStr}
            </div><br>
            <i>Note: If you expected a filter but it says 'None' above, please type it into the Search box first!</i>`,
            function() {
                showToast("Generating secure CSV... Please wait.", "success");
                params.set('export_csv', '1');
                params.set('t', new Date().getTime());
                window.location.href = 'student_admissions.php?' + params.toString();
            }
        );
    };

    window.viewSubmissionDetails = async function(id, refId, status) {
        const content = document.getElementById('modalDataContent');
        content.innerHTML = `
            <div style="text-align:center; padding: 60px;">
                <i class="fas fa-spinner fa-spin fa-3x" style="color:#4f46e5; opacity:0.8;"></i>
                <p style="margin-top:15px; font-weight:700; color:#64748b;">Syncing applicant data...</p>
            </div>`;
        
        document.getElementById('modalRefId').innerText = refId;
        document.getElementById('currentSubId').value = id;
        document.getElementById('detailsModal').style.display = 'flex';

        const btnRejectInit = document.getElementById('btnRejectInit');
        const btnConvert = document.getElementById('btnConvert');
        
        cancelRejectFlow(); // always reset visual on open
        
        if (status === 'approved') {
            btnRejectInit.style.display = 'none';
            btnConvert.style.display = 'none';
        } else if (status === 'rejected') {
            btnRejectInit.style.display = 'none';
            btnConvert.style.display = 'none';
        } else {
            btnRejectInit.style.display = 'flex';
            btnConvert.style.display = 'flex';
        }

        const formData = new FormData();
        formData.append('action', 'view_details');
        formData.append('id', id);
        attachAdmissionsCsrf(formData);

        try {
            const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
            const result = await res.json();
            
            if (result.success) {
                let html = '<div class="row g-3">';
                
                const uniqueFields = new Map();
                result.data.forEach(item => {
                    const key = item.field_name.toLowerCase().trim();
                    if (!uniqueFields.has(key) || (uniqueFields.get(key).value === '' && item.field_value !== '')) {
                        uniqueFields.set(key, { name: item.field_name, value: item.field_value });
                    }
                });

                uniqueFields.forEach((field, key) => {
                    let val = field.value;
                    let isFile = val && typeof val === 'string' && (val.includes('reg_uploads/') || val.match(/\.(jpg|jpeg|png|pdf|doc|docx)$/i));
                    
                    html += `
                        <div class="col-md-6">
                            <div class="detail-item">
                                <span class="detail-label">${field.name.replace(/_/g, ' ')}</span>
                                ${isFile ? `
                                    <a href="api/view_attachment.php?file=${val}" target="_blank" class="detail-value file-link">
                                        <i class="fas fa-file-invoice"></i> ${val.split('/').pop()}
                                    </a>
                                ` : `<span class="detail-value">${val || '<span style="color:#cbd5e1;">Not Provided</span>'}</span>`}
                            </div>
                        </div>`;
                });
                html += '</div>';
                content.innerHTML = html;
            } else {
                content.innerHTML = `<div class="alert alert-danger rounded-4">${result.message}</div>`;
            }
        } catch (e) {
            content.innerHTML = `<div class="alert alert-danger rounded-4">Transmission Error: ${e.message}</div>`;
        }
    };

    window.closeDetailsModal = function() {
        document.getElementById('detailsModal').style.display = 'none';
        cancelRejectFlow();
    };

    window.showRejectDropdown = function() {
        document.getElementById('btnRejectInit').style.display = 'none';
        document.getElementById('rejectActionBlock').style.display = 'flex';
    };

    window.cancelRejectFlow = function() {
        document.getElementById('rejectActionBlock').style.display = 'none';
        document.getElementById('rejectionReason').value = '';
        if (document.getElementById('btnRejectInit').style.display !== 'none') {
            // keep it as is if it's already shown, otherwise we depend on viewSubmissionDetails to reset
        }
        // if status is pending, btnRejectInit should be flex.
        const currentId = document.getElementById('currentSubId').value;
        if (currentId) {
            document.getElementById('btnRejectInit').style.display = 'flex';
        }
    };

    window.triggerRejectFlow = function() {
        const reason = document.getElementById('rejectionReason').value;
        if (!reason) {
            showToast('Please select a rejection reason from the dropdown.', 'warning');
            return;
        }
        updateSubStatus('rejected', reason);
    };

    window.updateSubStatus = async function(status, reason = '') {
        const titleText = status === 'rejected' ? 'Confirm Rejection' : `Confirm ${status.toUpperCase()}`;
        const bodyText = status === 'rejected' 
            ? `Are you sure you want to mark this application as <strong>REJECTED</strong> with the reason:<br><br><i>"${reason}"</i> ?<br><br>An email explicitly stating this reason will be sent to the applicant.`
            : `Are you sure you want to mark this application as <strong>${status.toUpperCase()}</strong>?`;
            
        smartConfirm(titleText, bodyText, async function() {
            const id = document.getElementById('currentSubId').value;
            const formData = new FormData();
            formData.append('action', 'update_status');
            formData.append('id', id);
            formData.append('status', status);
            if (reason) formData.append('reason', reason);
            attachAdmissionsCsrf(formData);

            try {
                const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
                const result = await res.json();
                
                if (result.success) {
                    showToast(`Application ${status} successfully`, 'success');
                    closeDetailsModal();
                    refreshAdmissions();
                } else {
                    showToast(result.message, 'error');
                }
            } catch (e) {
                showToast("Connection Error: " + e.message, 'error');
            }
        });
    };

    window.deleteSubmission = async function(id) {
        smartConfirm('Permanent Deletion', 'Are you sure you want to remove this application record? This action cannot be undone.', async function() {
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', id);
            attachAdmissionsCsrf(formData);

            try {
                await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
                showToast('Application deleted successfully', 'success');
                refreshAdmissions();
            } catch (e) {
                showToast("Connection Error: " + e.message, 'error');
            }
        });
    };

    window.applyFilters = function(e) {
        e.preventDefault();
        const formData = new FormData(e.target);
        const params = new URLSearchParams(formData);
        const url = 'student_admissions.php?' + params.toString();
        
        if (typeof loadModule === 'function') {
            loadModule(url, null, true);
        } else {
            window.location.search = params.toString();
        }
    };

    window.resetFilters = function() {
        if (typeof loadModule === 'function') {
            loadModule('student_admissions.php', null, true);
        } else {
            window.location.href = 'student_admissions.php';
        }
    };

    window.refreshAdmissions = function() {
        if (typeof loadModule === 'function') {
            loadModule('student_admissions.php', null, false);
        } else {
            location.reload();
        }
    };

    window.openEnrollmentModal = async function() {
        const id = document.getElementById('currentSubId').value;
        const formData = new FormData();
        formData.append('action', 'prepare_enrollment');
        formData.append('id', id);
        attachAdmissionsCsrf(formData);

        const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
        const result = await res.json();
        if (result.success) {
            document.getElementById('enrollSubId').value = id;
            
            // Name detection: Priority to official Submission Name
            let name = result.submission.applicant_name || '';
            if (!name) {
                const possibleNames = ['fullname', 'full name', 'name', 'firstname', 'full_name'];
                for (const key of possibleNames) {
                    if (result.data[key]) {
                        name = result.data[key];
                        break;
                    }
                }
            }
            document.getElementById('ef_name').value = name;
            
            document.getElementById('ef_roll').value = result.suggested_roll;
            
            // Contact mappings (using normalized lowercase keys from backend)
            document.getElementById('ef_phone').value = result.data.phone || result.data.phonenumber || result.data.contact || result.data['phone number'] || '';
            document.getElementById('ef_email').value = result.data.email || result.data.emailaddress || result.data['email address'] || '';
            
            // Gender mapping
            const gender = (result.data.gender || result.data.sex || '').toLowerCase();
            
            // Image mapping
            const photo = result.data.profile_photo || result.data.photo || result.data.profilepic || result.data.profile_pic || result.data.image || 'placeholder.png';
            let imgInput = document.getElementById('ef_image');
            if (!imgInput) {
                imgInput = document.createElement('input');
                imgInput.type = 'hidden';
                imgInput.name = 'student_image';
                imgInput.id = 'ef_image';
                document.getElementById('enrollForm').appendChild(imgInput);
            }
            imgInput.value = photo;
            if (['male','m'].includes(gender)) document.getElementById('ef_gender').value = 'male';
            else if (['female','f'].includes(gender)) document.getElementById('ef_gender').value = 'female';

            // Populate select options
            let sessHtml = '';
            result.sessions.forEach(s => {
                sessHtml += `<option value="${s.id}" ${s.id == result.active_session_id ? 'selected' : ''}>${s.name}</option>`;
            });
            document.getElementById('ef_session').innerHTML = sessHtml;

            let classHtml = '<option value="">Select Class</option>';
            result.classes.forEach(c => {
                classHtml += `<option value="${c}">${c}</option>`;
            });
            document.getElementById('ef_class').innerHTML = classHtml;

            let deptHtml = '<option value="">Select Department</option>';
            result.depts.forEach(d => {
                deptHtml += `<option value="${d.id}" ${d.id == result.dept_id ? 'selected' : ''}>${d.name}</option>`;
            });
            document.getElementById('ef_dept').innerHTML = deptHtml;

            // Store all techs globally
            window.allTechs = result.techs;
            const techSelect = document.getElementById('ef_tech');
            
            // Department onchange: filter techs by selected dept
            document.getElementById('ef_dept').onchange = function() {
                const did = this.value;
                let techHtml = '<option value="">Select Technology</option>';
                window.allTechs.filter(t => t.dept_id == did).forEach(t => {
                    techHtml += `<option value="${t.id}">${t.name}</option>`;
                });
                techSelect.innerHTML = techHtml;
            };
            
            // Smart pre-selection logic
            if (result.dept_id > 0) {
                // We matched both dept and tech from the submission
                document.getElementById('ef_dept').dispatchEvent(new Event('change'));
                // Now select the right tech
                if (result.tech_id > 0) {
                    techSelect.value = result.tech_id;
                }
            } else if (result.tech_id > 0) {
                // We only matched a tech — find its dept and pre-select both
                const matchedTech = result.techs.find(t => t.id == result.tech_id);
                if (matchedTech) {
                    document.getElementById('ef_dept').value = matchedTech.dept_id;
                    document.getElementById('ef_dept').dispatchEvent(new Event('change'));
                    techSelect.value = result.tech_id;
                }
            } else {
                // Nothing matched — populate all techs so admin can pick manually
                let techHtml = '<option value="">Select Technology</option>';
                result.techs.forEach(t => {
                    techHtml += `<option value="${t.id}">${t.name}</option>`;
                });
                techSelect.innerHTML = techHtml;
            }

            // Auto-generate extra custom fields defined by admin in Registration Builder
            const standardKeys = [
                'fullname', 'full name', 'name', 'firstname', 'full_name', 
                'phone', 'phonenumber', 'contact', 'phone number', 
                'email', 'emailaddress', 'email address', 
                'gender', 'sex', 'session_id', 'class_name', 'department_id', 'technology_id',
                'program', 'course', 'technology', 'department', 'dept'
            ];
            if (result.tech_matched_key) {
                standardKeys.push(result.tech_matched_key);
            }
            if (result.dept_matched_key) {
                standardKeys.push(result.dept_matched_key);
            }
            
            let extraHtml = '';
            for (const [key, val] of Object.entries(result.data)) {
                if (!standardKeys.includes(key)) {
                    // Title Case the label
                    const label = key.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
                    extraHtml += `
                        <div class="enroll-input-group">
                            <label class="enroll-label">${label} <span class="badge bg-primary bg-opacity-10 text-primary ms-1" style="font-size:0.6rem; padding: 2px 4px;">Custom</span></label>
                            <input type="text" name="${key}" value="${val || ''}" class="enroll-input">
                        </div>
                    `;
                }
            }
            document.getElementById('dynamicFieldsContainer').innerHTML = extraHtml;

            document.getElementById('enrollModal').style.display = 'flex';
        }
    };

    window.closeEnrollModal = function() {
        document.getElementById('enrollModal').style.display = 'none';
    };

    window.submitEnrollment = async function() {
        const btn = document.getElementById('btnSubmitEnroll');
        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing Enrollment...';

        const form = document.getElementById('enrollForm');
        const formData = new FormData(form);
        formData.append('action', 'complete_enrollment');
        attachAdmissionsCsrf(formData);

        try {
            const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
            const result = await res.json();
            
            if (result.success) {
                showToast(`
                    <div class="text-start">
                        <strong>Student Enrolled Successfully!</strong><br>
                        <small class="d-block mt-2">Credentials Generated:</small>
                        <div class="mt-1 p-2 bg-white bg-opacity-10 rounded border border-white border-opacity-20 small">
                            <strong>Username:</strong> ${result.username}<br>
                            <strong>Password:</strong> ${result.password}
                        </div>
                        <p class="mt-2 mb-0 x-small" style="opacity:0.8;">Please save these for the student.</p>
                    </div>
                `, 'success', 15000);
                closeEnrollModal();
                closeDetailsModal();
                refreshAdmissions();
            } else {
                showToast(result.message, 'error');
                btn.disabled = false;
                btn.innerHTML = original;
            }
        } catch (e) {
            showToast("Connection Error: " + e.message, 'error');
            btn.disabled = false;
            btn.innerHTML = original;
        }
    };
</script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
