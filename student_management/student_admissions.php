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
$isCsvExport = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'export_csv');
$filterInput = $isCsvExport ? $_POST : $_GET;
$search = $filterInput['search'] ?? '';
$status_filter = $filterInput['status'] ?? '';
$session_filter = $filterInput['session_id'] ?? '';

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

$limit_sql = $isCsvExport ? "" : " LIMIT $per_page OFFSET $offset";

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
if ($isCsvExport) {
    ob_clean();
    $dl_status = !empty($status_filter) ? ucfirst(preg_replace('/[^a-zA-Z0-9]/', '', $status_filter)) : 'AllStatuses';
    $search_tag = !empty($search) ? '_Searched' : '';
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
        fputcsv($output, sanitizeCsvRow($row_data));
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
    <link rel="stylesheet" href="assets/css/student_admissions.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_admissions.css') ? filemtime(__DIR__ . '/assets/css/student_admissions.css') : time(); ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/student_admissions.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_admissions.css') ? filemtime(__DIR__ . '/assets/css/student_admissions.css') : time(); ?>">
<?php endif; ?>

<div class="admissions-container container-fluid px-4 py-4" data-csrf-token="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
    <!-- Header Area -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-0">
                <i class="fas fa-user-plus text-primary admissions-header-icon"></i>
                Student Admissions
            </h2>
            <div class="d-flex align-items-center gap-2 mt-1 admissions-header-subtitle">
                <i class="fas fa-info-circle"></i>
                <span>Reviewing applications from the online registration portal</span>
            </div>
        </div>
        <div class="d-flex gap-3">
            <button class="btn-add-main btn-export-csv" data-admissions-action="export-csv">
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
            <div class="filter-bar p-4 mb-0 d-block text-center admissions-stat-card">
                <span class="filter-label admissions-stat-label">Total Applications</span>
                <h2 class="mb-0 fw-800 admissions-stat-total"><?= $total_overall ?></h2>
            </div>
        </div>
        <div class="col-md-3">
            <div class="filter-bar p-4 mb-0 d-block text-center admissions-stat-card">
                <span class="filter-label admissions-stat-label">Pending Review</span>
                <h2 class="mb-0 fw-800 admissions-stat-pending"><?= $pending_count ?></h2>
            </div>
        </div>
        <div class="col-md-3">
            <div class="filter-bar p-4 mb-0 d-block text-center admissions-stat-card">
                <span class="filter-label admissions-stat-label">Approved/Enrolled</span>
                <h2 class="mb-0 fw-800 admissions-stat-approved"><?= $approved_count ?></h2>
            </div>
        </div>
        <div class="col-md-3">
            <div class="filter-bar p-4 mb-0 d-block text-center admissions-stat-card">
                <span class="filter-label admissions-stat-label">Avg. Eval Score</span>
                <h2 class="mb-0 fw-800 admissions-stat-score"><?= number_format($avg_score, 1) ?>%</h2>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <form id="filterForm" class="filter-bar">
        <div class="filter-group">
            <label class="filter-label">Search Applicant</label>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" class="filter-input" placeholder="Name or Ref ID...">
        </div>
        <div class="filter-group filter-group-narrow">
            <label class="filter-label">Status</label>
            <select name="status" class="filter-input">
                <option value="">All Statuses</option>
                <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="approved" <?= $status_filter === 'approved' ? 'selected' : '' ?>>Approved</option>
                <option value="rejected" <?= $status_filter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
            </select>
        </div>
        <div class="filter-group filter-group-narrow">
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
                                <th class="table-cell-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($submissions as $sub): ?>
                                <tr>
                                    <td><strong class="admissions-ref-id"><?= htmlspecialchars($sub['reference_id'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td>
                                        <div class="fw-600 text-dark"><?= htmlspecialchars($sub['applicant_name']) ?></div>
                                    </td>
                                    <td>
                                        <?php 
                                            $scoreClass = $sub['evaluation_score'] >= 80 ? 'eval-score-high' : ($sub['evaluation_score'] >= 60 ? 'eval-score-mid' : 'eval-score-low');
                                        ?>
                                        <div class="fw-800 <?= $scoreClass ?>">
                                            <?= number_format($sub['evaluation_score'], 1) ?>%
                                        </div>
                                    </td>
                                    <td><span class="fw-600 text-muted"><?= htmlspecialchars($sub['session_name']) ?></span></td>
                                    <td>
                                        <div class="small fw-700 text-muted"><?= date('M d, Y', strtotime($sub['created_at'])) ?></div>
                                        <div class="small fw-600 text-muted admissions-time-muted"><?= date('h:i A', strtotime($sub['created_at'])) ?></div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?= $sub['status'] ?>">
                                            <?= $sub['status'] ?>
                                        </span>
                                    </td>
                                    <td class="table-cell-right">
                                        <div class="d-flex gap-2 justify-content-end">
                                            <button type="button" class="action-btn action-btn-download" data-admissions-action="download-attachments" data-id="<?= $sub['id'] ?>" data-ref-id="<?= htmlspecialchars($sub['reference_id'], ENT_QUOTES, 'UTF-8') ?>" title="Download Attachments">
                                                <i class="fas fa-download"></i>
                                            </button>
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
                    <span class="admissions-pagination-info">Showing Page <?= $page ?> of <?= $total_pages ?> (<?= $total_records ?> Total)</span>
                    <div class="d-flex gap-2">
                        <?php if ($page > 1): ?>
                            <a href="?module=student_admissions.php&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&session_id=<?= urlencode($session_filter) ?>" class="btn-filter admissions-pagination-prev">&laquo; Prev</a>
                        <?php endif; ?>
                        <?php if ($page < $total_pages): ?>
                            <a href="?module=student_admissions.php&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&session_id=<?= urlencode($session_filter) ?>" class="btn-filter admissions-pagination-next">Next &raquo;</a>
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
                <h5 class="fw-600 mb-0 admissions-modal-title">Application Details</h5>
                <p class="admissions-modal-subtitle">Reference: <span id="modalRefId" class="admissions-modal-ref"></span></p>
            </div>
            <button data-admissions-action="close-details" class="admissions-modal-close">&times;</button>
        </div>
        <div class="details-body" id="modalDataContent">
            <!-- Dynamic data injected here -->
        </div>
        <div class="details-footer">
            <input type="hidden" id="currentSubId">
            <div class="d-flex gap-3 w-100 justify-content-end align-items-center">
                <!-- Rejection Dropdown Block -->
                <div id="rejectActionBlock" class="reject-action-block">
                    <select id="rejectionReason" class="enroll-input rejection-reason-select">
                        <option value="">Select Rejection Reason...</option>
                        <option value="Did not meet academic requirements">Did not meet academic requirements</option>
                        <option value="Missing required documents">Missing required documents</option>
                        <option value="Program capacity reached">Program capacity reached</option>
                        <option value="Invalid or falsified information">Invalid or falsified information</option>
                        <option value="Duplicate application">Duplicate application</option>
                        <option value="Other">Other</option>
                    </select>
                    <button class="btn-status-action reject btn-reject-confirm" data-admissions-action="trigger-reject">Confirm</button>
                    <button class="btn-status-action border text-secondary btn-reject-cancel" data-admissions-action="cancel-reject">Cancel</button>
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
    <div class="details-modal enroll-modal-dialog">
        <div class="details-header enroll-modal-header">
            <div>
                <h5 class="fw-600 mb-0 enroll-modal-title">Finalize Enrollment</h5>
                <p class="enroll-modal-subtitle">Convert approved submission to a student record</p>
            </div>
            <button data-admissions-action="close-enroll" class="admissions-modal-close">&times;</button>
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

                <div id="dynamicFieldsContainer" class="enroll-form-grid mt-4 enroll-dynamic-container">
                    <!-- Auto-generated extra fields will appear here -->
                </div>
                
                <div class="mt-4 p-3 rounded-4 enroll-info-box">
                    <div class="d-flex gap-3">
                        <i class="fas fa-shield-halved text-success mt-1"></i>
                        <div>
                            <p class="mb-1 fw-800 text-success small uppercase">Automated Account Creation</p>
                            <p class="mb-0 text-dark small fw-600 enroll-info-text">The system will automatically generate a unique username and a temporary password for this student to access the portal.</p>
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
<script src="assets/js/student_admissions.js?v=<?php echo file_exists(__DIR__ . '/assets/js/student_admissions.js') ? filemtime(__DIR__ . '/assets/js/student_admissions.js') : time(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
