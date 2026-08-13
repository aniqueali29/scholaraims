<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/storage_helper.php');

require_once('../includes/database_rate_limiter.php');

// REQUIRE LOGIN
if (empty($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

// Standardized Institution Check
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];

// PERMISSION CHECK
if (!checkPermission('homework')) {
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div><script>window.location.href='index.php';</script>";
    exit;
}

$rateLimiter = new DatabaseRateLimiter($conn);
$isAjax = isset($_GET['ajax']);
$user_id = $_SESSION['user_id'] ?? 0;
$is_suspended = ($institution['approval_status'] === 'suspended');

// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Access Restriction: Define role and technologies early
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

// Fetch ALL assigned technologies for the user
$user_tech_ids = [];
if (!empty($_SESSION['user_id'])) {
    $tech_res = $conn->query("SELECT technology_id FROM user_technologies WHERE user_id = " . intval($_SESSION['user_id']));
    while ($t_row = $tech_res->fetch_assoc()) {
        $user_tech_ids[] = intval($t_row['technology_id']);
    }
}

// Legacy fallback
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : ($_SESSION['technology_id'] ?? 0);

$message = '';
$messageType = '';

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && !$is_suspended) {
    // Basic API for getting assigned students
    if ($_POST['action'] === 'get_assigned_students') {
        header('Content-Type: application/json');
        
        $class_name = $_POST['class_name'] ?? '';
        $section = $_POST['section'] ?? ''; // Optional
        
        if (empty($class_name)) {
            echo json_encode(['error' => 'Class name required']);
            exit;
        }

        // 6. CSRF Token Validation
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
             if (ob_get_level()) ob_clean();
             echo json_encode(['error' => 'Invalid Request Token']);
             exit;
        }


        $query = "SELECT s.roll_no, s.name, s.section, s.department_id, s.technology_id, t.name as tech_name FROM students s LEFT JOIN technologies t ON s.technology_id = t.id WHERE s.institution_id = ? AND s.class_name = ? AND s.status = 'active'";
        $params = [$institution_id, $class_name];
        $types = "is";

        $filter_dt = $_POST['filter_dt'] ?? '';
        $dt_parts = explode('_', $filter_dt);
        $f_dept = (isset($dt_parts[0]) && $dt_parts[0] !== '') ? intval($dt_parts[0]) : null;
        $f_tech = (isset($dt_parts[1]) && $dt_parts[1] !== '') ? intval($dt_parts[1]) : null;

        if ($f_tech) {
            $query .= " AND s.technology_id = ?";
            $params[] = $f_tech;
            $types .= "i";
        } elseif ($f_dept) {
            $query .= " AND s.department_id = ?";
            $params[] = $f_dept;
            $types .= "i";
        }

        if (!empty($institution['active_session_id']) && $institution['active_session_id'] > 0) {
            $query .= " AND s.session_id = ?";
            $params[] = $institution['active_session_id'];
            $types .= "i";
        }
        
        if (!empty($section)) {
            $query .= " AND s.section = ?";
            $params[] = $section;
            $types .= "s";
        } else {
            $query .= " ORDER BY s.section, s.name";
        }

        $stmt = $conn->prepare($query);
        // 5. Information Disclosure in Error Messages
        if (!$stmt) { 
            if (ob_get_level()) ob_clean(); 
            // Log raw error internally, show generic to user
            error_log("DB Error in homework.php: " . $conn->error); 
            echo json_encode(['error' => 'An internal error occurred.']); 
            exit; 
        }
        $stmt->bind_param($types, ...$params);

        $stmt->execute();
        $result = $stmt->get_result();
        // 12. Memory Exhaustion Risk (Limit result size for student list too)
        if ($result->num_rows > 3000) {
             if (ob_get_level()) ob_clean();
             echo json_encode(['error' => 'Too many students. Please refine filter.']);
             exit;
        }
        $students = $result->fetch_all(MYSQLI_ASSOC);
        
        if (ob_get_level()) ob_clean(); 
        echo json_encode($students);
        exit;
    }

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Invalid CSRF token.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];
        
        $action = $_POST['action'];
        
        // 9. Database Rate Limiting (Standardized)
        $ip_hash = md5($_SERVER['REMOTE_ADDR']);
        $limit_check = $rateLimiter->check($ip_hash, 'homework_action', 10, 60); // 10 actions/min
        
        if (!$limit_check['allowed']) {
             die("Too many requests. Please wait " . $limit_check['reset_in'] . "s.");
        }
        
        if ($action === 'add_homework') {
            $class_name = trim($_POST['class_name'] ?? '');
            $section = trim($_POST['section'] ?? '');
            $subject_id = intval($_POST['subject_id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $due_date = $_POST['due_date'] ?? null;
            
            if ($subject_id && $title && $class_name && $due_date) {
                // File Upload
                $file_path = null;
                if (isset($_FILES['homework_file']) && $_FILES['homework_file']['error'] === UPLOAD_ERR_OK) {
                    $upload_dir = '../uploads/homework/';
                    if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
                    
                    $ext = strtolower(pathinfo($_FILES['homework_file']['name'], PATHINFO_EXTENSION));
                    // Secure MIME Type Validation
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime_type = $finfo->file($_FILES['homework_file']['tmp_name']);
                    
                    // Allow List Mapping (Ext -> Mime)
                    $allowed_mimes = [
                        'pdf' => 'application/pdf',
                        'doc' => 'application/msword', 
                        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'jpg' => 'image/jpeg',
                        'jpeg' => 'image/jpeg', 
                        'png' => 'image/png',
                        'gif' => 'image/gif',
                        'webp' => 'image/webp',
                        'txt' => 'text/plain',
                        'zip' => 'application/zip'
                    ];

                    $is_valid_type = false;
                    foreach($allowed_mimes as $ext_key => $mime_val) {
                         if ($ext === $ext_key && strpos($mime_type, $mime_val) === 0) {
                             $is_valid_type = true;
                             break;
                         }
                    }

                    // Check Storage Quota
                    $plan = $institution['plan_type'] ?? ($institution['plan'] ?? 'free');
                    $quotaCheck = checkStorageQuota($conn, $institution_id, $_FILES['homework_file']['size'], $plan);
                    
                    if (!$quotaCheck['allowed']) {
                        $message = $quotaCheck['message'];
                        $messageType = 'error';
                    } elseif ($is_valid_type) {
                        // 8. Predictable File Names Fix
                        $new_name = bin2hex(random_bytes(16)) . '.' . $ext;
                        if (move_uploaded_file($_FILES['homework_file']['tmp_name'], $upload_dir . $new_name)) {
                            $file_path = 'uploads/homework/' . $new_name;
                            
                            // 10. File Upload Race Condition / Orphaned Files Cleanup (Probabilistic GC)
                            // Run 1 in 100 times to clean up files not in DB (Poor man's cron)
                            if (rand(1, 100) === 1) {
                                // This is a heavy operation, so we only do it rarely.
                                // In a real production env, this should be an actual cron job.
                                $files = glob($upload_dir . '*');
                                foreach($files as $f) {
                                    if(is_file($f) && (time() - filemtime($f) > 86400)) { // Older than 24h
                                        // Check if in DB
                                        $fname = basename($f);
                                        $db_path = 'uploads/homework/' . $fname;
                                        $chk = $conn->prepare("SELECT id FROM homework WHERE file_path = ?");
                                        $chk->bind_param("s", $db_path);
                                        $chk->execute();
                                         if($chk->get_result()->num_rows == 0) {
                                             $hw_dir = realpath('uploads/homework');
                                             $real_f = realpath($f);
                                             if ($hw_dir && $real_f && strpos($real_f, $hw_dir) === 0 && file_exists($real_f)) {
                                                 @unlink($real_f); // nosemgrep
                                             }
                                         }
                                        $chk->close();
                                    }
                                }
                            }
                        }
                    } else {
                        $message = "Invalid file format or spoofed extension detected.";
                        $messageType = 'error';
                    }
                }
                
                if (!$messageType) { // Only proceed if no upload error
                    $dt_input = $_POST['dept_tech'] ?? '';
                    $dt_parts = explode('_', $dt_input);
                    $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
                    $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

                    // Access Restriction: Handle Technology for Staff/Teachers
                    if ($is_restricted_role && !empty($user_tech_ids)) {
                        // If a specific tech was selected, verify it's assigned to the user
                        if ($tech_id && !in_array($tech_id, $user_tech_ids)) {
                             // Force back to first assigned tech if they try to bypass
                             $tech_id = $user_tech_ids[0];
                             $dept_id = $_SESSION['department_id'] ?? null;
                        } elseif (!$tech_id) {
                             // Default to first assigned tech if none provided
                             $tech_id = $user_tech_ids[0];
                             $dept_id = $_SESSION['department_id'] ?? null;
                        }
                    }

                    $token = bin2hex(random_bytes(16));
                    $stmt = $conn->prepare("INSERT INTO homework (institution_id, class_name, department_id, technology_id, section, subject_id, title, description, due_date, file_path, created_by, session_id, token) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $sess_id = $institution['active_session_id'] > 0 ? $institution['active_session_id'] : 0;
                    $stmt->bind_param("isiisissssiis", $institution_id, $class_name, $dept_id, $tech_id, $section, $subject_id, $title, $description, $due_date, $file_path, $user_id, $sess_id, $token);
                    
                    if ($stmt->execute()) {
                        $hw_id = $stmt->insert_id;
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "HOMEWORK_ADD", "Assigned homework: $title to Class $class_name");
                        $message = "Homework assigned successfully!";
                        $messageType = 'success';


                    } else {
                        $message = "Error: " . $conn->error;
                        $messageType = 'error';
                    }
                    $stmt->close();
                }
            } else {
                $message = "Please fill all required fields.";
                $messageType = 'error';
            }
        } elseif ($action === 'edit_homework') {
            $hw_id = intval($_POST['homework_id'] ?? 0);
            $class_name = trim($_POST['class_name'] ?? '');
            $section = trim($_POST['section'] ?? '');
            $subject_id = intval($_POST['subject_id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $due_date = $_POST['due_date'] ?? null;

            if ($hw_id && $subject_id && $title && $class_name && $due_date) {
                // File Upload
                $file_path = null;
                $update_file = false;
                if (isset($_FILES['homework_file']) && $_FILES['homework_file']['error'] === UPLOAD_ERR_OK) {
                    $upload_dir = '../uploads/homework/';
                    if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
                    
                    $ext = strtolower(pathinfo($_FILES['homework_file']['name'], PATHINFO_EXTENSION));
                    // Secure MIME Type Validation
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime_type = $finfo->file($_FILES['homework_file']['tmp_name']);
                    
                    // Allow List Mapping (Ext -> Mime)
                    $allowed_mimes = [
                        'pdf' => 'application/pdf',
                        'doc' => 'application/msword', 
                        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'jpg' => 'image/jpeg',
                        'jpeg' => 'image/jpeg', 
                        'png' => 'image/png',
                        'gif' => 'image/gif',
                        'webp' => 'image/webp',
                        'txt' => 'text/plain',
                        'zip' => 'application/zip'
                    ];

                    $is_valid_type = false;
                    foreach($allowed_mimes as $ext_key => $mime_val) {
                         if ($ext === $ext_key && strpos($mime_type, $mime_val) === 0) {
                             $is_valid_type = true;
                             break;
                         }
                    }
                    
                    // Check Storage Quota
                    $plan = $institution['plan_type'] ?? ($institution['plan'] ?? 'free');
                    $quotaCheck = checkStorageQuota($conn, $institution_id, $_FILES['homework_file']['size'], $plan);
                    
                    if (!$quotaCheck['allowed']) {
                        $message = $quotaCheck['message'];
                        $messageType = 'error';
                    } elseif ($is_valid_type) {
                        // 8. Predictable File Names Fix
                        $new_name = bin2hex(random_bytes(16)) . '.' . $ext;
                        if (move_uploaded_file($_FILES['homework_file']['tmp_name'], $upload_dir . $new_name)) {
                            $file_path = 'uploads/homework/' . $new_name;
                            $update_file = true;
                        }
                    } else {
                        $message = "Invalid file format or spoofed extension detected.";
                        $messageType = 'error';
                    }
                }

                if (!$messageType) {
                    $dt_input = $_POST['dept_tech'] ?? '';
                    $dt_parts = explode('_', $dt_input);
                    $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
                    $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

                    // 7. File Upload Race Condition Fix
                    $old_file_to_delete = null;
                    if ($update_file) {
                        $qs = $conn->prepare("SELECT file_path FROM homework WHERE id=? AND institution_id=?");
                        $qs->bind_param("ii", $hw_id, $institution_id);
                        $qs->execute();
                        $res = $qs->get_result();
                        if ($r = $res->fetch_assoc()) {
                            if ($r['file_path'] && file_exists('../' . $r['file_path'])) {
                                $old_file_to_delete = '../' . $r['file_path'];
                            }
                        }
                        $qs->close();

                        // Prepare Update
                        $stmt = $conn->prepare("UPDATE homework SET class_name=?, department_id=?, technology_id=?, section=?, subject_id=?, title=?, description=?, due_date=?, file_path=? WHERE id=? AND institution_id=?");
                        $stmt->bind_param("siisissssii", $class_name, $dept_id, $tech_id, $section, $subject_id, $title, $description, $due_date, $file_path, $hw_id, $institution_id);
                    } else {
                        $stmt = $conn->prepare("UPDATE homework SET class_name=?, department_id=?, technology_id=?, section=?, subject_id=?, title=?, description=?, due_date=? WHERE id=? AND institution_id=?");
                        $stmt->bind_param("siisisssii", $class_name, $dept_id, $tech_id, $section, $subject_id, $title, $description, $due_date, $hw_id, $institution_id);
                    }

                    if ($stmt->execute()) {
                        // Fetch title if not available (though it is in edit)
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "HOMEWORK_EDIT", "Updated homework: $title (Class: $class_name) (ID: $hw_id)");
                        $message = "Homework updated successfully!";
                        $messageType = 'success';
                        
                        // Safe to delete old file now
                        if ($old_file_to_delete) {
                            $hw_dir = realpath('uploads/homework');
                            $real_old = realpath($old_file_to_delete);
                            if ($hw_dir && $real_old && strpos($real_old, $hw_dir) === 0 && file_exists($real_old)) {
                                @unlink($real_old); // nosemgrep
                            }
                        }
                    } else {
                        $message = "Error: " . $conn->error;
                        $messageType = 'error';
                    }
                    $stmt->close();
                }
            } else {
                $message = "Please fill all required fields.";
                $messageType = 'error';
            }
        } elseif ($action === 'delete_homework') {
            $hw_id = intval($_POST['homework_id'] ?? 0);
            if ($hw_id) {
                // Get file path to delete file
                $qs = $conn->prepare("SELECT file_path FROM homework WHERE id=? AND institution_id=?");
                $qs->bind_param("ii", $hw_id, $institution_id);
                $qs->execute();
                $res = $qs->get_result();
                if ($r = $res->fetch_assoc()) {
                    if ($r['file_path']) {
                        $hw_dir = realpath('../uploads/homework');
                        $targetFile = realpath($hw_dir . '/' . basename($r['file_path']));
                        if ($hw_dir && $targetFile && strpos($targetFile, $hw_dir) === 0 && file_exists($targetFile)) {
                            @unlink($targetFile); // nosemgrep
                        }
                    }
                }
                $qs->close();
                
                $stmt = $conn->prepare("DELETE FROM homework WHERE id=? AND institution_id=?");
                $stmt->bind_param("ii", $hw_id, $institution_id);
                if ($stmt->execute()) {
                    $hw_desc = ($r['title'] ?? 'Unknown Title') . " (" . ($r['class_name'] ?? 'Unknown Class') . ")";
                    logAdminAction($conn, $institution_id, $_SESSION['email'], "HOMEWORK_DELETE", "Deleted homework: $hw_desc (ID: $hw_id)");
                    $message = "Homework deleted.";
                    $messageType = 'success';
                } else {
                    $message = "Error deleting.";
                    $messageType = 'error';
                }
                $stmt->close();
            }
        }
    }
}

// Data Fetching
// 1. Classes & Subjects
$classes = [];
$c_sql = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active'";
$c_params = [$institution_id];
$c_types = "i";

if ($institution['active_session_id'] != -1) {
    $c_sql .= " AND session_id = ?";
    $c_params[] = $institution['active_session_id'];
    $c_types .= "i";
}

$c_sql .= " ORDER BY class_name";
$c_stmt = $conn->prepare($c_sql);
$c_stmt->bind_param($c_types, ...$c_params);
$c_stmt->execute();
$c_res = $c_stmt->get_result();
while ($row = $c_res->fetch_assoc()) $classes[] = $row['class_name'];
$c_stmt->close();

// Fetch class-section pairs from students + timetables (same source as manage_classes.php)
$class_sections = [];
$active_sid = $institution['active_session_id'] ?? -1;
$cs_sql = "
    SELECT DISTINCT class_name, section FROM students
    WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section IS NOT NULL AND section != ''
    UNION
    SELECT DISTINCT class_name, section FROM timetables
    WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section IS NOT NULL AND section != ''
";
$cs_stmt = $conn->prepare($cs_sql);
$cs_stmt->bind_param("iiiiii", $institution_id, $active_sid, $active_sid, $institution_id, $active_sid, $active_sid);
$cs_stmt->execute();
$cs_res = $cs_stmt->get_result();
while ($r = $cs_res->fetch_assoc()) $class_sections[] = $r;
$cs_stmt->close();

// 2. Filter Params
$class_filter = $_GET['class'] ?? '';
$subject_filter = $_GET['subject'] ?? '';
$filter_dt = $_GET['filter_dt'] ?? '';

// Access Restriction: Force Technology Filter for Staff/Teachers
$filter_dt = $_GET['filter_dt'] ?? '';
$dt_parts = explode('_', $filter_dt);
$f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
$f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

$use_multi_tech_filter = false;
if ($is_restricted_role && !empty($user_tech_ids)) {
    // If no specific tech is selected in filter, or selected tech is not assigned to user
    if (empty($f_tech) || !in_array($f_tech, $user_tech_ids)) {
        $f_tech = null; // Clear individual filter to use multi-filter
        $use_multi_tech_filter = true;
    }
}

// 2b. Departments & Programs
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

// 3. Pagination & Fetch Homework list
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Count total records for pagination
$count_query = "SELECT COUNT(*) as total FROM homework h WHERE h.institution_id = ?";
$count_params = [$institution_id];
$count_types = 'i';

if ($class_filter) {
    $count_query .= " AND h.class_name = ?";
    $count_params[] = $class_filter;
    $count_types .= 's';
}

if ($f_tech) {
    $count_query .= " AND h.technology_id = ?";
    $count_params[] = $f_tech;
    $count_types .= "i";
} elseif ($use_multi_tech_filter) {
    $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
    $count_query .= " AND h.technology_id IN ($tech_ph)";
    foreach ($user_tech_ids as $tid) {
        $count_params[] = $tid;
        $count_types .= "i";
    }
} elseif ($f_dept) {
    $count_query .= " AND h.department_id = ?";
    $count_params[] = $f_dept;
    $count_types .= "i";
}

if (!empty($institution['active_session_id']) && $institution['active_session_id'] > 0) {
    $count_query .= " AND h.session_id = ?";
    $count_params[] = $institution['active_session_id'];
    $count_types .= 'i';
}

$c_stmt = $conn->prepare($count_query);
$c_stmt->bind_param($count_types, ...$count_params);
$c_stmt->execute();
$total_records = $c_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);
$c_stmt->close();

$query = "SELECT h.*, h.token, s.subject_name, u.name as teacher_name, t.name as tech_name, d.name as dept_name
          FROM homework h
          LEFT JOIN subjects s ON h.subject_id = s.id
          LEFT JOIN users u ON h.created_by = u.id
          LEFT JOIN technologies t ON h.technology_id = t.id
          LEFT JOIN departments d ON h.department_id = d.id
          WHERE h.institution_id = ?";
$params = [$institution_id];
$types = 'i';

if ($class_filter) {
    $query .= " AND h.class_name = ?";
    $params[] = $class_filter;
    $types .= 's';
}

if ($f_tech) {
    $query .= " AND h.technology_id = ?";
    $params[] = $f_tech;
    $types .= "i";
} elseif ($use_multi_tech_filter) {
    $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
    $query .= " AND h.technology_id IN ($tech_ph)";
    foreach ($user_tech_ids as $tid) {
        $params[] = $tid;
        $types .= "i";
    }
} elseif ($f_dept) {
    $query .= " AND h.department_id = ?";
    $params[] = $f_dept;
    $types .= "i";
}

// Filter by Active Session ID
if (!empty($institution['active_session_id']) && $institution['active_session_id'] > 0) {
    $query .= " AND h.session_id = ?";
    $params[] = $institution['active_session_id'];
    $types .= 'i';
}

$query .= " ORDER BY h.id DESC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;
$types .= "ii";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$homework_list = [];
while ($row = $result->fetch_assoc()) $homework_list[] = $row;
$stmt->close();
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Homework - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<?php endif; ?>
    <!-- student_owner_portal.css is now loaded globally in index.php -->

    <style>
/* Hyper-Professional Clean Dashboard */
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');

body, .body-wrapper, #main-wrapper { 
    background-color: #F4F6FA !important; 
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
}

.head-header { font-weight: 700; letter-spacing: -0.025em; color: #111827; }

/* Custom Table Card */
.custom-table-card { background: #ffffff; border-radius: 12px; border: 1px solid #e5e7eb; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03); overflow: hidden !important; }

/* Table overrides */
.table { margin-bottom: 0; width: 100%; border-collapse: collapse; display: table !important; min-width: 900px; }
.table thead { display: table-header-group; }
.table tbody { display: table-row-group; }
.table tr { display: table-row; }
.table td, .table th { display: table-cell; }

.table thead th { background-color: #f9fafb !important; color: #6b7280; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; padding: 14px 24px; border-bottom: 1px solid #e5e7eb !important; border-top: none; white-space: nowrap; }
.table tbody td { padding: 16px 24px; color: #111827; font-size: 0.875rem; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
.table-hover tbody tr { transition: background-color 0.15s ease-in-out; }
.table-hover tbody tr:hover td { background-color: #f9fafb !important; }

/* Wrapper for horizontal scroll */
.table-responsive { overflow-x: auto !important; -webkit-overflow-scrolling: touch; border-radius: 12px; }
        
/* Stats & Indicators */
.stat-container { display: flex; flex-direction: column; gap: 4px; align-items: center; }
.stat-item { display: flex; align-items: center; gap: 6px; font-size: 0.8rem; color: #475569; white-space: nowrap; }
.stat-item i { font-size: 0.85rem; width: 14px; text-align: center; opacity: 0.7; }
.stat-item b { color: #1e293b; font-weight: 600; }

/* Dropdown fixes for hidden overflow */
.table-responsive { overflow: visible !important; }
.custom-table-card { overflow: visible !important; }
tbody tr { position: relative; }
.dropdown { position: static !important; }
.dropdown-menu { border: 1px solid #e5e7eb; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05); border-radius: 8px; padding: 4px; font-size: 0.875rem; position: absolute !important; }
.dropdown-item { border-radius: 6px; padding: 8px 16px; font-size: 0.875rem; font-weight: 500; transition: all 0.2s; color: #374151; }
.dropdown-item:hover { background-color: #f3f4f6; color: #111827; }

/* Utility Overrides */
.fw-bold { font-weight: 600 !important; }
.text-muted { color: #6b7280 !important; }
.text-primary { color: #2563eb !important; }
.text-success { color: #16a34a !important; }
.text-danger { color: #dc2626 !important; }
.text-info { color: #0284c7 !important; }
.text-warning { color: #d97706 !important; }
.small { font-size: 0.875rem !important; }

/* Avatars & Badges */
.subject-avatar { width: 40px; height: 40px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 1rem; margin-right: 16px; flex-shrink: 0; box-shadow: none; border: 1px solid rgba(0,0,0,0.05); }
.target-badge, .status-badge, .badge, .filter-pill .pill-count { padding: 4px 10px; border-radius: 16px; font-size: 0.75rem; font-weight: 500; background: #f3f4f6; color: #374151; border: none; display: inline-flex; align-items: center; justify-content: center; letter-spacing: normal; text-transform: none; }
.badge-active, .status-completed { background: #dcfce7 !important; color: #166534 !important; }
.badge-upcoming, .status-ongoing { background: #fef3c7 !important; color: #92400e !important; }
.badge-ended, .status-pending { background: #f3f4f6 !important; color: #374151 !important; }
.status-rejected, .badge-late { background: #fee2e2 !important; color: #b91c1c !important; }
.badge-primary, .status-submitted { background: #dbeafe !important; color: #1e40af !important; }

/* Buttons */
.action-circle-btn { width: 32px; height: 32px; border-radius: 6px; border: 1px solid #e5e7eb !important; background: #fff !important; color: #6b7280 !important; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s; box-shadow: 0 1px 2px 0 rgba(0,0,0,0.03); }
.action-circle-btn:hover { background: #f9fafb !important; color: #111827 !important; border-color: #d1d5db !important; }

.pro-search-box input, #quizStudentSearch, #subSearchInput, .pro-filter-select, .form-control { 
    background: #fff !important; 
    padding: 10px 20px; 
    border-radius: 50px !important; 
    font-size: 0.875rem; 
    color: #1a1d2e; 
    font-weight: 500;
    box-shadow: 0 2px 4px rgba(37, 99, 235, 0.05);
    transition: all 0.2s ease;
    border: 1px solid #d1d5db !important;
}
.pro-filter-select {
    padding-right: 40px !important;
    appearance: none !important;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%232563eb' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e") !important;
    background-repeat: no-repeat !important;
    background-position: right 16px center !important;
    background-size: 14px 10px !important;
}
.pro-search-box input, #quizStudentSearch, #subSearchInput { padding-left: 44px; }
.pro-search-box input:focus, .pro-filter-select:focus, .form-control:focus { border-color: #3b82f6 !important; outline: none; box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15) !important; background-color: #fff !important; }
.pro-search-icon { position: absolute; left: 18px; top: 50%; transform: translateY(-50%); color: #2563eb; z-index: 10; pointer-events: none; font-size: 0.9rem; }
.pro-search-box { position: relative; }

/* Filters & Stats */
.filter-bar { background: transparent; padding: 0; border: none; margin-bottom: 24px; border-bottom: 1px solid #e5e7eb; border-radius: 0; display: flex; gap: 1rem; flex-wrap: wrap; }
.filter-pill { border-radius: 0; padding: 0 0 12px 0; font-weight: 500; font-size: 0.875rem; cursor: pointer; border: none; border-bottom: 2px solid transparent; background: transparent; color: #6b7280; display: inline-flex; align-items: center; gap: 8px; box-shadow: none; margin-bottom: -1px; }
.filter-pill.active { background: transparent; color: #111827; border-bottom-color: #111827; box-shadow: none; transform: none; }
.filter-pill.active .pill-count { background: #f3f4f6; color: #111827; }
.filter-pill:hover:not(.active) { color: #374151; border-bottom-color: #d1d5db; transform: none; box-shadow: none; background: transparent; }

.stat-card-shadow { box-shadow: 0 1px 3px rgba(0,0,0,0.05), 0 1px 2px rgba(0,0,0,0.03); border: 1px solid #e5e7eb !important; background: #fff !important; border-radius: 12px !important; }
.stat-card-shadow .text-primary, .stat-card-shadow .text-success, .stat-card-shadow .text-danger, .stat-card-shadow .text-warning { color: #111827 !important; }
.stat-card-shadow .text-muted { color: #6b7280 !important; font-weight: 600; font-size: 0.75rem; letter-spacing: 0.05em; }

/* Bulk Action Interface for specific pages */
.bulk-action-bar { position: fixed; bottom: 32px; left: 50%; transform: translateX(-50%) translateY(100px); background: #ffffff; color: #111827; padding: 12px 24px; border-radius: 32px; display: flex; align-items: center; gap: 16px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); z-index: 1050; border: 1px solid #e5e7eb; transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1); visibility: hidden; }
.bulk-action-bar.active { transform: translateX(-50%) translateY(0); visibility: visible; }
.bulk-btn { background: #f9fafb; border: 1px solid #e5e7eb; color: #374151; font-size: 0.875rem; font-weight: 500; padding: 6px 16px; border-radius: 16px; transition: all 0.2s; display: flex; align-items: center; gap: 8px; cursor: pointer; }
.bulk-btn:hover { background: #f3f4f6; transform: none; color: #111827; border-color: #d1d5db; }
.bulk-btn-close { color: #6b7280; padding: 4px; border-radius: 50%; border: none; background: transparent; transition: all 0.2s; cursor: pointer; }
.bulk-btn-close:hover { background: #f3f4f6; color: #111827; }
.bulk-count { background: #2563eb; color: white; padding: 2px 8px; border-radius: 12px; font-size: 0.75rem; font-weight: 600; }
.hw-checkbox { cursor: pointer; border: 1px solid #d1d5db; border-radius: 4px; width: 1.1rem; height: 1.1rem; }

/* Review Question Elements */
.review-question-card { border-radius: 12px; border: 1px solid #e5e7eb; margin-bottom: 16px; background: #fff; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
.option-row { padding: 10px 14px; border-radius: 8px; margin-bottom: 6px; display: flex; align-items: center; gap: 10px; font-size: 0.875rem; border: 1px solid #e5e7eb; background: #fff; }
.option-correct { border-color: #10b981; background: #ecfdf5; color: #065f46; font-weight: 500; }
.option-incorrect { border-color: #ef4444; background: #fef2f2; color: #991b1b; }
.option-selected { font-weight: 600; border-width: 2px; }

/* Base Buttons Overlay */
.btn-primary { background: #4482F6 !important; border-color: #4482F6 !important; color: #fff !important; font-weight: 500; box-shadow: 0 4px 6px -1px rgba(68, 130, 246, 0.3); border-radius: 8px; transition: all 0.2s ease; }
.btn-primary:hover { background: #2b65d9 !important; border-color: #2b65d9 !important; transform: translateY(-1px); box-shadow: 0 10px 15px -3px rgba(68, 130, 246, 0.4); }
.btn-action, .btn-white, .btn-light { border-radius: 8px !important; padding: 8px 16px; font-weight: 500; font-size: 0.875rem; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; border: 1px solid #d1d5db !important; background: #fff !important; color: #374151 !important; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
.btn-export:hover, .btn-white:hover, .btn-light:hover { background: #f9fafb !important; color: #111827 !important; border-color: #d1d5db !important; transform: none; }
.btn-back { background: #fff !important; border-color: #d1d5db !important; color: #374151 !important; }
.btn-back:hover { background: #f9fafb !important; color: #111827 !important; transform: none; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }

/* Modals */
.modal-content { border-radius: 16px !important; border: 1px solid #e5e7eb; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); overflow: hidden; }
.modal-header { padding: 20px 24px; background: #fff; border-bottom: 1px solid #e5e7eb; }
.modal-body { padding: 24px; }
.modal-footer { padding: 16px 24px; border-top: 1px solid #e5e7eb; background: #f9fafb; }

@media (max-width: 991px) {
    /* Main Layout */
    .container-fluid { padding-left: 16px !important; padding-right: 16px !important; overflow-x: hidden; }
    
    /* Header Stacking */
    .d-flex.justify-content-between.align-items-center.mb-5,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center {
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 16px !important;
    }
    
    .d-flex.justify-content-between.align-items-center.mb-5 > div,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center > div {
        width: 100% !important;
        text-align: left;
    }
    
    /* Child Stacking for Input groups */
    .d-flex.justify-content-between.align-items-center.mb-5 > .d-flex.align-items-center.gap-3,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center > .d-flex.gap-2,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center > .d-flex.align-items-center.gap-2 {
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 8px !important;
        width: 100% !important;
    }
    
    /* Component Resizing */
    .pro-filter-select, .pro-search-box {
        width: 100% !important;
        min-width: 100% !important;
    }
    .btn-action, .btn-white, .btn-primary, .btn-light, .btn-back { width: 100%; justify-content: center; }
    
    /* Table Settings */
    .table-responsive { overflow-x: auto !important; -webkit-overflow-scrolling: touch; border-radius: 12px; border: 1px solid #e5e7eb; }
    .table { min-width: 900px !important; display: table !important; }
    .floating-add-btn { width: 52px !important; height: 52px !important; border-radius: 50%; bottom: 85px; right: 28px !important; font-size: 1.25rem; }
    .filter-bar { gap: 0.5rem; overflow-x: auto; padding-bottom: 8px; flex-wrap: nowrap; white-space: nowrap; -webkit-overflow-scrolling: touch; }
    .filter-pill { padding: 4px 8px 8px 8px; }
    
    /* Card Padding Reset */
    .custom-table-card { border-radius: 12px; overflow: hidden !important; }
}
    .table { min-width: 900px; display: table !important; }
    .filter-bar { gap: 0.5rem; overflow-x: auto; padding-bottom: 8px; flex-wrap: nowrap; white-space: nowrap; -webkit-overflow-scrolling: touch; }
    .filter-pill { padding: 4px 8px 8px 8px; }
}

@media print {
    .app-header, .left-sidebar, .sidebar-nav, .btn, .dropdown, .back-btn, #subSearchInput, .filter-bar { display: none !important; }
    body { background-color: white !important; }
    .table { width: 100% !important; min-width: auto; }
}
</style>
<?php if (!$isAjax): ?>
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>


<div class="container-fluid pt-4 mb-5 px-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-5">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1">
                <i class="fas fa-book-reader text-primary" style="font-size: 1.8rem;"></i>
                Homework
            </h2>
            <p class="mb-0" style="color: #4482F6;">Assign and track homework assignments</p>
        </div>
        <div class="d-flex align-items-center gap-3">
            <select class="pro-filter-select shadow-none js-homework-filter" style="min-width: 150px;">
                <option value="" <?php echo empty($class_filter) ? 'selected' : ''; ?>>All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>>
                        Class <?php echo htmlspecialchars($c); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
            <select id="filterDeptTech" class="pro-filter-select shadow-none js-homework-filter" style="min-width: 200px;">
                <option value=""><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Departs/Progs'; ?></option>
                <?php foreach ($departments as $dept): 
                    // If restricted, only show if this department contains any of their assigned technologies
                    if ($is_restricted_role) {
                        $has_prog = false;
                        foreach ($dept['programs'] as $prog) {
                            if (in_array($prog['id'], $user_tech_ids)) { $has_prog = true; break; }
                        }
                        if (!$has_prog) continue;
                    }
                ?>
                    <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                        <?php if (!$is_restricted_role): ?>
                            <option value="<?php echo $dept['id']; ?>_" <?php echo ($filter_dt == $dept['id'] . '_') ? 'selected' : ''; ?>>Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                        <?php endif; ?>
                        <?php foreach ($dept['programs'] as $prog): 
                            if ($is_restricted_role && !in_array($prog['id'], $user_tech_ids)) continue;
                        ?>
                            <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>" <?php echo ($filter_dt == $dept['id'] . '_' . $prog['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($prog['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <div class="pro-search-box">
                <i class="fas fa-search pro-search-icon"></i>
                <input type="text" id="searchInput" class="form-control pro-search-input shadow-none" placeholder="Search homework">
            </div>
        </div>
    </div>

    <?php if ($message): ?>
        <script>
            (function() {
                const msg = "<?php echo addslashes($message); ?>";
                const type = "<?php echo $messageType === 'success' ? 'success' : 'error'; ?>";
                if (typeof window.showToast === 'function') {
                    window.showToast(msg, type);
                }
            })();
        </script>
    <?php endif; ?>

    <!-- Table Layout -->
    <div class="custom-table-card">
        <?php if (empty($homework_list)): ?>
            <div style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;padding:56px 24px;text-align:center;">
                <div style="width:72px;height:72px;background:#f1f5f9;border-radius:20px;display:flex;align-items:center;justify-content:center;">
                    <i class="fas fa-book-reader" style="font-size:2rem;color:#94a3b8;"></i>
                </div>
                <div>
                    <div style="font-weight:700;font-size:1rem;color:#111827;margin-bottom:6px;">No homework assigned yet</div>
                    <div style="font-size:0.875rem;color:#6b7280;">Assignments for selected classes will appear here.</div>
                </div>
            </div>
        <?php else: ?>
        <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="homeworkTable">
                    <thead>
                        <tr>
                            <th class="ps-4" style="width: 25%;">HOMEWORK DETAILS</th>
                            <th>TARGET</th>
                            <th>TIMELINE</th>
                            <th class="text-center">STATS</th>
                            <th class="text-center">STATUS</th>
                            <th class="text-end pe-4">ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($homework_list as $hw): 
                            $due = strtotime($hw['due_date']);
                            $is_soon = ($due - time()) < (86400 * 2) && $due > time();
                            $is_overdue = $due < time();
                            
                            $initial = strtoupper(substr($hw['subject_name'] ?? 'G', 0, 1));
                            $colors = ['#f0fdf4', '#eff6ff', '#fef2f2', '#fff7ed', '#f0f9ff'];
                            $textColors = ['#16a34a', '#1d4ed8', '#dc2626', '#d97706', '#0891b2'];
                            $colorIndex = (crc32($hw['subject_name'] ?? 'General') % count($colors));
                            $bg = $colors[abs($colorIndex)];
                            $text = $textColors[abs($colorIndex)];
                        ?>
                        <tr class="homework-item">
                            <td class="ps-4">
                                <div class="d-flex align-items-center">
                                    <div class="subject-avatar" style="background: <?php echo $bg; ?>; color: <?php echo $text; ?>;">
                                        <?php echo $initial; ?>
                                    </div>
                                    <div>
                                        <div class="fw-bold mb-0" style="font-size: 1.1rem;"><?php echo htmlspecialchars($hw['title']); ?></div>
                                        <div class="text-muted small" style="letter-spacing: 0.5px; opacity: 0.8;"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="target-badge">
                                    Class <?php echo htmlspecialchars($hw['class_name']); ?>
                                </span>
                                <?php if ($hw['tech_name']): ?>
                                    <div class="mt-1 small text-primary fw-bold" style="font-size: 0.75rem;"><i class="fas fa-graduation-cap me-1"></i><?php echo htmlspecialchars($hw['tech_name']); ?></div>
                                <?php elseif ($hw['dept_name']): ?>
                                    <div class="mt-1 small text-info fw-bold" style="font-size: 0.75rem;"><i class="fas fa-university me-1"></i><?php echo htmlspecialchars($hw['dept_name']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($hw['section'])): ?>
                                    <div class="mt-1 small text-muted opacity-75">Section: <?php echo htmlspecialchars($hw['section']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-medium" style="color: #1e293b;"><?php echo date('D, M j, Y', strtotime($hw['created_at'])); ?></div>
                                <div class="small <?php echo $is_overdue ? 'text-danger' : ($is_soon ? 'text-warning' : 'text-muted'); ?> fw-bold">
                                    <i class="fas fa-hourglass-end me-1 opacity-50"></i>
                                    Due: <?php echo date('M d, Y', $due); ?>
                                </div>
                            </td>
                                <td>
                                    <div class="stat-container">
                                        <?php if ($hw['file_path']): 
                                            $ext = strtoupper(pathinfo($hw['file_path'], PATHINFO_EXTENSION));
                                        ?>
                                            <div class="stat-item">
                                                <i class="fas fa-file-alt text-primary"></i>
                                                <span><b><?php echo $ext; ?></b> File</span>
                                            </div>
                                            <div class="stat-item">
                                                <i class="fas fa-paperclip text-muted"></i>
                                                <span>Attached</span>
                                            </div>
                                        <?php else: ?>
                                            <div class="stat-item opacity-50">
                                                <i class="fas fa-times-circle"></i>
                                                <span>No File</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <span class="status-badge <?php echo $is_overdue ? 'badge-late' : 'badge-active'; ?>">
                                        <?php echo $is_overdue ? 'OVERDUE' : 'ASSIGNED'; ?>
                                    </span>
                                </td>
                            <td class="text-end pe-4 align-middle">
                                <div class="dropdown d-inline-block">
                                    <button class="btn btn-light btn-sm rounded-circle action-circle-btn border shadow-none" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport">
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg p-2 mt-2" style="border-radius: 12px; min-width: 200px;">
                                        <?php if ($hw['file_path']): ?>
                                        <li>
                                            <a class="dropdown-item rounded-2 py-2 mb-1" href="api/view_homework_file.php?kind=assignment&id=<?php echo (int)$hw['id']; ?>" download>
                                                <i class="fas fa-download me-2 text-primary"></i>Download File
                                            </a>
                                        </li>
                                        <?php endif; ?>
                                        <li>
                                            <button class="dropdown-item rounded-2 py-2 mb-1 js-view-assigned-students" data-class-name="<?php echo htmlspecialchars($hw['class_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" data-section="<?php echo htmlspecialchars($hw['section'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" data-title="<?php echo htmlspecialchars($hw['title'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" data-filter-dt="<?php echo htmlspecialchars($hw['department_id'] . '_' . $hw['technology_id'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fas fa-users me-2 text-primary"></i>View Students
                                            </button>
                                        </li>
                                        <?php if (!$is_overdue): ?>
                                        <li>
                                            <button class="dropdown-item rounded-2 py-2 mb-1 js-edit-homework" data-homework="<?php echo htmlspecialchars(json_encode($hw), ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fas fa-edit me-2 text-info"></i>Edit Homework
                                            </button>
                                        </li>
                                        <?php endif; ?>
                                        <li>
                                            <button class="dropdown-item rounded-2 py-2 mb-1 js-load-module" data-module="homework_review.php?id=<?php echo (int)$hw['id']; ?>">
                                                <i class="fas fa-file-export me-2 text-success"></i>View Submissions
                                            </button>
                                        </li>
                                        <li><hr class="dropdown-divider opacity-50"></li>
                                        <li>
                                            <form method="POST" class="delete-homework-form">
                                                <input type="hidden" name="action" value="delete_homework">
                                                <input type="hidden" name="homework_id" value="<?php echo $hw['id']; ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                <button type="button" class="dropdown-item text-danger rounded-2 py-2 js-delete-homework">
                                                    <i class="fas fa-trash me-2"></i>Delete
                                                </button>
                                            </form>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($total_pages > 1): ?>
            <div class="px-4 py-3 border-top bg-light d-flex justify-content-between align-items-center">
                <div class="text-muted small">
                    Showing <b><?php echo $offset + 1; ?></b> to <b><?php echo min($offset + $limit, $total_records); ?></b> of <b><?php echo $total_records; ?></b> entries
                </div>
                <nav>
                    <ul class="pagination pagination-sm mb-0 gap-1">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-load-homework-page" href="#" data-page="<?php echo $page - 1; ?>">
                                <i class="fas fa-chevron-left small"></i>
                            </a>
                        </li>
                        <?php 
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        for ($i = $start_page; $i <= $end_page; $i++): 
                        ?>
                            <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>">
                                <a class="page-link rounded-2 border-0 shadow-none js-load-homework-page <?php echo $page == $i ? 'text-white' : 'bg-white text-dark'; ?>" style="<?php echo $page == $i ? 'background-color: #0056b3 !important;' : ''; ?>" href="#" data-page="<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                            <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-load-homework-page" href="#" data-page="<?php echo $page + 1; ?>">
                                <i class="fas fa-chevron-right small"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    
    <!-- Floating Action Button -->
    <button class="floating-add-btn shadow-lg js-reset-homework-modal">
        <i class="fas fa-plus"></i>
    </button>
</div>

<!-- Add Homework Modal -->
<div class="modal fade" id="addHomeworkModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="fas fa-plus-circle text-primary"></i> Assign Homework
                </h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-body pb-0">
                    <input type="hidden" name="action" value="add_homework">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Class *</label>
                            <select name="class_name" class="form-select rounded-3" required id="classInput">
                                <option value="">Select Class</option>
                                <?php foreach ($classes as $c): 
                                    $display = (stripos($c, 'Class') === 0) ? $c : "Class $c";
                                ?>
                                    <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($display); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'style="display:none;"' : ''; ?>>
                            <label class="form-label small fw-bold">Department / Program *</label>
                            <select name="dept_tech" id="deptTechInput" class="form-select rounded-3" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? '' : 'required'; ?>>
                                <option value="">Select Dept/Prog</option>
                                <?php foreach ($departments as $dept): 
                                    if ($is_restricted_role) {
                                        $has_prog = false;
                                        foreach ($dept['programs'] as $prog) {
                                            if (in_array($prog['id'], $user_tech_ids)) { $has_prog = true; break; }
                                        }
                                        if (!$has_prog) continue;
                                    }
                                ?>
                                    <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                        <?php if (!$is_restricted_role): ?>
                                            <option value="<?php echo $dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                        <?php endif; ?>
                                        <?php foreach ($dept['programs'] as $prog): 
                                            if ($is_restricted_role && !in_array($prog['id'], $user_tech_ids)) continue;
                                        ?>
                                            <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>">
                                                <?php echo htmlspecialchars($prog['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($is_restricted_role && count($user_tech_ids) <= 1): ?>
                            <input type="hidden" name="dept_tech" id="deptTechInput" value="<?php echo ($_SESSION['department_id'] ?? '') . '_' . ($user_tech_ids[0] ?? 0); ?>">
                        <?php endif; ?>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Section</label>
                            <select name="section" id="sectionSelectHW" class="form-select rounded-3">
                                <option value="">All Sections</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Subject *</label>
                            <select name="subject_id" class="form-select rounded-3" id="subjectSelect" required>
                                <option value="">Select Subject</option>
                                <!-- Populated by JS -->
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Title *</label>
                            <input type="text" name="title" class="form-control rounded-3" required placeholder="e.g. Chapter 3 Exercises">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Description</label>
                            <textarea name="description" class="form-control rounded-3" rows="3" placeholder="Instructions for students..."></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Due Date *</label>
                            <input type="date" name="due_date" class="form-control rounded-3" required min="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Attachment</label>
                            <input type="file" name="homework_file" class="form-control rounded-3" accept=".pdf,.doc,.docx,.txt,.zip,image/*">
                            <div id="currentAttachmentInfo" class="mt-2" style="display: none;">
                                <small class="text-muted d-flex align-items-center gap-2">
                                    <i class="fas fa-paperclip"></i> Current: 
                                    <a href="#" id="currentAttachmentLink" target="_blank" class="text-primary text-decoration-none fw-bold">View File</a>
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top-0 d-flex flex-column flex-md-row justify-content-md-end gap-2 px-4 pb-4">
                    <button type="submit" class="btn btn-primary rounded-3 px-4 order-1 order-md-2">Save Changes</button>
                    <button type="button" class="btn btn-light rounded-3 px-4 order-2 order-md-1" data-bs-dismiss="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View Students Modal -->
<div class="modal fade" id="viewStudentsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: 550px;">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-header border-bottom-0 pb-0 pt-4 px-4 align-items-start">
                <div class="flex-grow-1">
                    <h5 class="modal-title fw-bold text-dark mb-3" id="viewStudentsTitle" style="font-size: 1.45rem; letter-spacing: -0.5px;">Homework Title</h5>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge px-3 py-2 rounded-2 fw-bold" id="viewStudentsSection" style="font-size: 0.75rem; background-color: #e2e8f0; color: #64748b;">All Sections</span>
                        <div class="badge d-flex align-items-center gap-2 px-3 py-2 rounded-2" style="font-size: 0.75rem; background-color: #e0f2fe; color: #0ea5e9;">
                            <i class="fas fa-users-cog"></i>
                            <span id="viewStudentsCount" class="fw-bold">...</span>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" style="font-size: 0.8rem;"></button>
            </div>
            <div class="modal-body p-0 pt-3">
                <div id="assignedStudentsList">
                    <!-- Loaded via JS -->
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>

<script>
</script>
<script>
// 15. JavaScript Global Namespace Pollution Fix (IIFE)
(function(window, document) {
    // Expose necessary functions for AJAX-loaded modules.
    window.resetHomeworkModal = resetHomeworkModal;
    window.editHomework = editHomework;
    window.loadSubjects = loadSubjects; // Used in HTML
    window.loadSectionsHW = loadSectionsHW;
    window.viewAssignedStudents = viewAssignedStudents;
    window.filterStudentList = filterStudentList;
    window.confirmDeleteHW = confirmDeleteHW;
    window.loadHomework = loadHomework;

    function escapeHtml(text) {
        return String(text ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // 1. Homework Modal Management (Add/Edit)
    function resetHomeworkModal() {
        const modalEl = document.getElementById('addHomeworkModal');
        const modal = modalEl.querySelector('.modal-title');
        modal.innerHTML = '<i class="fas fa-plus-circle text-primary"></i> Assign Homework';
        modalEl.querySelector('input[name="action"]').value = 'add_homework';
        modalEl.querySelector('input[name="homework_id"]')?.remove();
        modalEl.querySelector('form').reset();
        document.getElementById('currentAttachmentInfo').style.display = 'none';
        document.getElementById('subjectSelect').innerHTML = '<option value="">Select Class First</option>';

        // If a class is pre-selected (e.g., after form reset keeps value), load subjects and sections
        const classVal = document.getElementById('classInput')?.value || '';
        if (classVal) {
            loadSubjects(classVal);
            loadSectionsHW(classVal);
        } else {
            loadSectionsHW('');
        }
        
        const modalInstance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modalInstance.show();
    }

    function editHomework(hw) {
        const modalEl = document.getElementById('addHomeworkModal');
        modalEl.querySelector('.modal-title').innerHTML = '<i class="fas fa-edit text-info"></i> Edit Homework';
        modalEl.querySelector('input[name="action"]').value = 'edit_homework';
        
        let idField = modalEl.querySelector('input[name="homework_id"]');
        if(!idField) {
            idField = document.createElement('input');
            idField.type = 'hidden';
            idField.name = 'homework_id';
            modalEl.querySelector('form').appendChild(idField);
        }
        idField.value = hw.id;

        modalEl.querySelector('[name="class_name"]').value = hw.class_name;
        modalEl.querySelector('[name="dept_tech"]').value = (hw.department_id || '') + '_' + (hw.technology_id || '');
        modalEl.querySelector('[name="section"]').value = hw.section || '';
        modalEl.querySelector('[name="title"]').value = hw.title;
        modalEl.querySelector('[name="description"]').value = hw.description;
        modalEl.querySelector('[name="due_date"]').value = hw.due_date;
        
        // Handle Current Attachment
        const attachmentInfo = document.getElementById('currentAttachmentInfo');
        const attachmentLink = document.getElementById('currentAttachmentLink');
        if (hw.file_path) {
            attachmentInfo.style.display = 'block';
            attachmentLink.href = 'api/view_homework_file.php?kind=assignment&id=' + encodeURIComponent(hw.id);
            attachmentLink.textContent = 'View Current File';
        } else {
            attachmentInfo.style.display = 'none';
        }

        loadSubjects(hw.class_name, hw.subject_id);
        loadSectionsHW(hw.class_name, hw.section);
        
        const modalInstance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modalInstance.show();
    }

    function loadSectionsHW(className, selectedSection = null) {
        const sectionSelect = document.getElementById('sectionSelectHW');
        if (!sectionSelect) return;
        
        sectionSelect.innerHTML = '<option value="">Loading...</option>';
        
        const allSections = <?php echo json_encode($class_sections); ?>;
        const normalize = (str) => (str || '').replace(/^Class\s+/i, '').trim().toLowerCase();
        
        let filtered = [];
        if (!className) {
            // Show all unique sections globally if no class selected
            const uniqueSections = [...new Set(allSections.map(s => s.section))];
            uniqueSections.forEach(sec => filtered.push({ section: sec }));
        } else {
            filtered = allSections.filter(s => normalize(s.class_name) == normalize(className));
        }
        
        let html = '<option value="">All Sections</option>';
        filtered.forEach(s => {
            html += `<option value="${s.section}" ${selectedSection == s.section ? 'selected' : ''}>Section ${s.section}</option>`;
        });
        sectionSelect.innerHTML = html;
        if (selectedSection && sectionSelect.value != selectedSection) {
             const manualOpt = document.createElement('option');
             manualOpt.value = selectedSection;
             manualOpt.textContent = `Section ${selectedSection}`;
             manualOpt.selected = true;
             sectionSelect.appendChild(manualOpt);
        }
    }

    function loadSubjects(className, selectedId = null) {
        const subjectSelect = document.getElementById('subjectSelect');
        subjectSelect.innerHTML = '<option value="">Loading...</option>';
        
        const subjects = <?php 
            // Reuse existing connection
            $all_subs_stmt = $conn->prepare("SELECT id, subject_name, class_name, technology_id FROM subjects WHERE institution_id = ?");
            $all_subs_stmt->bind_param("i", $institution_id);
            $all_subs_stmt->execute();
            $all_subs = $all_subs_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            echo json_encode($all_subs);
            $all_subs_stmt->close();
        ?>;
        
        const deptTechVal = document.getElementById('deptTechInput')?.value || '';
        let selectedTechId = '';
        if (deptTechVal && deptTechVal.includes('_')) {
            selectedTechId = deptTechVal.split('_')[1];
        }
        
        const normalize = (str) => str.replace(/^Class\s+/i, '').trim().toLowerCase();
        const filtered = subjects.filter(s => {
            const classMatches = normalize(s.class_name) == normalize(className);
            if (!classMatches) return false;
            
            // If a technology is selected, only show class-wide subjects or subjects matching the selected technology
            if (selectedTechId) {
                return !s.technology_id || s.technology_id == 0 || s.technology_id == selectedTechId;
            }
            return true;
        });
        
        let html = '<option value="">Select Subject</option>';
        filtered.forEach(s => {
            html += `<option value="${s.id}" ${selectedId == s.id ? 'selected' : ''}>${s.subject_name}</option>`;
        });
        subjectSelect.innerHTML = html;
    }

    function loadHomework(pageNum = 1) {
        const classVal = document.querySelector('.pro-filter-select')?.value || '';
        const dtVal = document.getElementById('filterDeptTech')?.value || '';
        loadModule(`homework.php?page=${pageNum}&class=${encodeURIComponent(classVal)}&filter_dt=${encodeURIComponent(dtVal)}`);
    }

    // 2. Events & Listeners — AJAX-safe (DOMContentLoaded already fired for AJAX loads)
    function _hwSetupListeners() {
        // Class dropdown → reload subjects & sections
        const classInput = document.getElementById('classInput');
        if (classInput) {
            classInput.addEventListener('change', function() {
                loadSubjects(this.value);
                loadSectionsHW(this.value);
            });
        }

        // Dept/Program dropdown → reload subjects for current class
        const deptTechInput = document.getElementById('deptTechInput');
        if (deptTechInput) {
            deptTechInput.addEventListener('change', function() {
                const classVal = document.getElementById('classInput')?.value || '';
                if (classVal) loadSubjects(classVal);
                else document.getElementById('subjectSelect').innerHTML = '<option value="">Select Class First</option>';
            });
        }

        const searchInput = document.getElementById('searchInput');
            if (searchInput) {
            searchInput.addEventListener('keyup', function() {
                let filter = this.value.toLowerCase();
                let items = document.querySelectorAll('.homework-item');
                items.forEach(item => {
                    item.style.display = item.innerText.toLowerCase().includes(filter) ? "" : "none";
                });
            });
        }

        if (!window.homeworkHandlersBound) {
            window.homeworkHandlersBound = true;

            document.addEventListener('change', function(e) {
                if (e.target.closest('.js-homework-filter')) window.loadHomework();
            });

            document.addEventListener('input', function(e) {
                if (e.target.closest('.js-filter-students')) window.filterStudentList(e.target);
            });

            document.addEventListener('click', function(e) {
                const viewBtn = e.target.closest('.js-view-assigned-students');
                if (viewBtn) {
                    window.viewAssignedStudents(viewBtn.dataset.className, viewBtn.dataset.section, viewBtn.dataset.title, viewBtn.dataset.filterDt);
                    return;
                }

                const editBtn = e.target.closest('.js-edit-homework');
                if (editBtn) {
                    window.editHomework(JSON.parse(editBtn.dataset.homework));
                    return;
                }

                const loadBtn = e.target.closest('.js-load-module');
                if (loadBtn) {
                    window.loadModule(loadBtn.dataset.module);
                    return;
                }

                const deleteBtn = e.target.closest('.js-delete-homework');
                if (deleteBtn) {
                    window.confirmDeleteHW(deleteBtn.closest('form'));
                    return;
                }

                const pageLink = e.target.closest('.js-load-homework-page');
                if (pageLink) {
                    e.preventDefault();
                    window.loadHomework(parseInt(pageLink.dataset.page, 10));
                    return;
                }

                if (e.target.closest('.js-reset-homework-modal')) {
                    window.resetHomeworkModal();
                }
            });
        }
    }
    // Run immediately if DOM ready (AJAX case), otherwise wait
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', _hwSetupListeners);
    } else {
        _hwSetupListeners();
    }

    // 3. View Assigned Students Logic
    function viewAssignedStudents(className, section, title, filterDt = '') {
        const modalEl = document.getElementById('viewStudentsModal');
        const listContainer = document.getElementById('assignedStudentsList');
        const modalTitle = document.getElementById('viewStudentsTitle');
        const sectionBadge = document.getElementById('viewStudentsSection');
        const countBadge = document.getElementById('viewStudentsCount');
        
        if (modalTitle) modalTitle.textContent = title;
        if (sectionBadge) sectionBadge.textContent = section ? section : 'All Sections';
        if (countBadge) countBadge.textContent = '...';
        if (listContainer) listContainer.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></div>';
        
        new bootstrap.Modal(modalEl).show();
        
        const formData = new FormData();
        formData.append('action', 'get_assigned_students');
        formData.append('class_name', className);
        formData.append('section', section);
        formData.append('filter_dt', filterDt);
        formData.append('csrf_token', "<?php echo $_SESSION['csrf_token'] ?? ''; ?>");
        
        // 15. Browser Storage Comment Mismatch
        // CRITICAL: NEVER use localStorage for sensitive student data. Always fetch fresh.
        
        fetch('homework.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.error) {
                listContainer.innerHTML = `<div class="alert alert-danger m-3">${data.error}</div>`;
                return;
            }
            if (data.length === 0) {
                if(countBadge) countBadge.textContent = '0';
                listContainer.innerHTML = `<div class="text-center py-5 text-muted">No students found.</div>`;
                return;
            }

            if(countBadge) countBadge.textContent = data.length;
            let html = `
                <div class="px-4 pb-3 sticky-top bg-white border-bottom">
                    <input type="text" class="form-control rounded-pill bg-light border-0 mt-2 js-filter-students" placeholder="Search student...">
                </div>
                <div class="list-group list-group-flush p-2" id="studentListItems">`;
            
            data.forEach(student => {
                const initial = escapeHtml((student.name || '?').charAt(0).toUpperCase());
                html += `
                    <div class="list-group-item border-0 rounded-4 mb-2 d-flex align-items-center student-item">
                        <div class="rounded-circle bg-light text-primary d-flex align-items-center justify-content-center fw-bold me-3" style="width: 48px; height: 48px;">${initial}</div>
                        <div>
                            <h6 class="mb-0 fw-bold">${escapeHtml(student.name)}</h6>
                            <small class="text-muted">Roll: ${escapeHtml(student.roll_no)} | ${escapeHtml(student.section || 'All')}</small>
                        </div>
                    </div>`;
            });
            html += '</div>';
            listContainer.innerHTML = html;
        });
    }

    function filterStudentList(input) {
        const filter = input.value.toLowerCase();
        document.querySelectorAll('.student-item').forEach(item => {
            item.style.display = item.innerText.toLowerCase().includes(filter) ? 'flex' : 'none';
        });
    }

    function confirmDeleteHW(form) {
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Assignment', 'Are you sure you want to delete this homework assignment? All students submissions will be permanently lost.', function() {
            if (typeof loadModule === 'function') {
                if (typeof $ !== 'undefined') $('#loader').show();
                const fd = new FormData(form);
                fetch('homework.php?ajax=1', { method: 'POST', body: fd })
                .then(r => r.text())
                .then(html => {
                    if (typeof $ !== 'undefined') $('#loader').hide();
                    const moduleContent = document.getElementById('module-content');
                    if (moduleContent) moduleContent.innerHTML = html;
                    else loadModule('homework.php');
                })
                .catch(err => {
                    console.error(err);
                    if (typeof $ !== 'undefined') $('#loader').hide();
                    if (typeof showToast === 'function') showToast('Error deleting assignment', 'danger');
                });
            } else {

                    form.submit();
                }
            });
        } else if (confirm('Delete this assignment?')) {
            form.submit();
        }
    }
})(window, document);
</script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
