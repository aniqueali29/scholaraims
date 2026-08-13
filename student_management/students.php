<?php
ob_start();
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php'); 
require_once('../includes/student_security_helpers.php'); 
require_once('../includes/security.php');

$rateLimiter = new DatabaseRateLimiter($conn);

// REQUIRE LOGIN
if (!isset($_SESSION['email']) || empty($_SESSION['email'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

// Check if user is logged in and fetch their name
if (isset($_SESSION['email']) && isset($conn) && !$conn->connect_error) {
    $email = $_SESSION['email'];
    $sql = "SELECT name FROM users WHERE email = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $name = htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8');
        }
        $stmt->close();
    }
}

// Check for AJAX request
$isAjax = isset($_GET['ajax']);

// CHECK INSTITUTION APPROVAL - but allow AJAX endpoints through first
$check = checkInstitutionApproval($conn);
$is_suspended = false;
$suspension_message = '';

if (!$check['approved']) {
    if ($check['institution'] && $check['institution']['approval_status'] === 'suspended') {
        $is_suspended = true;
        $suspension_message = $check['message'];
        $institution = $check['institution'];
    } else {
        // Don't redirect if this is an AJAX call
        if (!isset($_REQUEST['action_fetch'])) {
            $_SESSION['error_message'] = $check['message'];
            header("Location: institution_register.php");
            exit;
        }
    }
} else {
    $institution = $check['institution'];
}

// FIX: Safe Timezone Handling (Global Standard)
$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
    error_log("Invalid Timezone in DB for Inst ID " . $institution['id']);
}

$email = $_SESSION['email'];

// PERMISSION CHECK - EARLY EXIT
if (!checkPermission('students')) {
    // If AJAX, return JSON error
    if ($isAjax || isset($_GET['action_fetch'])) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Access Denied']);
        exit;
    }
    // Otherwise redirect
    $_SESSION['error_message'] = "Access Denied: You do not have permission to access the Students module.";
    header("Location: ../dashboard/dashboard_home.php");
    exit;
}

// CSRF token generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Ensure Institution is valid and approved - EARLY CHECK
require_once('../includes/app_context.php');
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];

// Access Restriction: Force Technology Filter for Staff/Teachers
$user_role = strtolower($_SESSION['role'] ?? '');
$user_id = $_SESSION['user_id'] ?? 0;
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

// Fetch all assigned technologies for the current user (Multi-Technology Support)
$user_tech_ids = [];
if ($user_id > 0) {
    $ut_res = $conn->query("SELECT technology_id FROM user_technologies WHERE user_id = $user_id");
    if ($ut_res) {
        while ($ut_row = $ut_res->fetch_assoc()) {
            $user_tech_ids[] = (int)$ut_row['technology_id'];
        }
    }
}

// Fallback for session compatibility
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : 0;

// Get Technologies and Departments for Dropdowns & Filters
$all_technologies = [];
$tech_res = $conn->query("SELECT t.id, t.name as tech_name, d.id as dept_id, d.name as dept_name 
                          FROM technologies t 
                          JOIN departments d ON t.dept_id = d.id 
                          WHERE d.institution_id = $institution_id 
                          ORDER BY d.name, t.name");
if ($tech_res) {
    while ($row = $tech_res->fetch_assoc()) {
        $all_technologies[] = $row;
    }
}

$all_departments = [];
$dept_res = $conn->query("SELECT id, name FROM departments WHERE institution_id = $institution_id ORDER BY name");
if ($dept_res) {
    while ($row = $dept_res->fetch_assoc()) {
        $all_departments[] = $row;
    }
}

// Get Fee Plans for Dynamic Billing Integration
$all_fee_plans = [];
$plans_res = $conn->query("SELECT id, name, plan_type FROM fee_plans WHERE institution_id = $institution_id ORDER BY name ASC");
if ($plans_res) {
    while ($row = $plans_res->fetch_assoc()) {
        $all_fee_plans[] = $row;
    }
}

// SAAS LIMIT CHECK REMOVED - STANDALONE VERSION
$isOverLimit = false;

// Security Helpers (Issue #18: Moved from hardcoded constants)
require_once('../includes/student_security_helpers.php');

// Configuration Constants (Issue #18: Centralized configuration)
define('PASSWORD_LENGTH', 12);
define('MAX_CSV_SIZE', 5 * 1024 * 1024); // 5MB
define('MYSQLI_DUPLICATE_KEY_ERROR', 1062);
define('MAX_BULK_IDS', 1000); // Protection against DoS via placeholders
define('MAX_USERNAME_RETRIES', 10);
define('USERNAME_RANDOM_BYTES', 4); // Results in 8 hex chars
define('BULK_OPERATION_RATE_LIMIT', 10); // Max 10 bulk operations per minute
define('CSV_IMPORT_RATE_LIMIT', 3); // Max 3 CSV imports per minute
define('PASSWORD_RESET_RATE_LIMIT', 20); // Max 20 password resets per minute

// Helper Function for Credentials


/**
 * Centrally manages student account creation to avoid logic duplication
 * and ensure security standards (unique usernames, secure passwords).
 * 
 * SECURITY IMPROVEMENTS (Issues #1, #2):
 * - Enhanced email validation with injection prevention
 * - Database-level locking to prevent race conditions
 * - Disposable email blocking
 */
function createStudentUserAccount($conn, $institution_id, $student_name, $student_email, $hashed_password, $roll_no, $hasActiveTransaction = false) {
    if (!$conn) return false;
    
    // Issue #2: Enhanced email validation
    if (!empty($student_email)) {
        $emailValidation = validateEmailSecure($student_email);
        if (!$emailValidation['valid']) {
            return ['error' => 'EMAIL_INVALID', 'message' => $emailValidation['error']];
        }
        
        // Check email uniqueness
        $e_chk = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $e_chk->bind_param("s", $student_email);
        $e_chk->execute();
        if ($e_chk->get_result()->num_rows > 0) {
            $e_chk->close();
            return ['error' => 'EMAIL_EXISTS', 'message' => 'Email is already registered'];
        }
        $e_chk->close();
    }
    
    $attempt = 0;
    
    do {
        $attempt++;
        
        // Generate Username: std + Year + RollNo (e.g. std2026101)
        $clean_roll = preg_replace("/[^a-z0-9]/", "", strtolower($roll_no));
        $curr_year = date('Y');
        
        $base_username = 'std' . $curr_year . $clean_roll;

        if ($attempt == 1) {
            $gen_username = $base_username;
        } else {
            // Collision detected: Append sequential number (1, 2, 3...)
            // e.g. std202604 -> std2026041, std2026042
            $gen_username = $base_username . ($attempt - 1);
        }
        
        $user_email = !empty($student_email) ? $student_email : NULL;
        
        // Transaction Handling: Use manual flag
        // $hasActiveTransaction passed as argument
        if (!$hasActiveTransaction) {
            $conn->begin_transaction();
        }
        
        try {
            // Attempt direct insert - relying on DB unique constraints
            // This eliminates the race window between check and insert
            $ins_u = $conn->prepare("INSERT INTO users (name, email, institution_id, password, username, role, is_verified) VALUES (?, ?, ?, ?, ?, 'student', 1)");
            $ins_u->bind_param("ssiss", $student_name, $user_email, $institution_id, $hashed_password, $gen_username);
            
            if ($ins_u->execute()) {
                $ins_u->close();
                if (!$hasActiveTransaction) {
                    $conn->commit();
                }
                return ['success' => true, 'username' => $gen_username];
            }
            
            // Should be caught by catch block if exceptions enabled, but if not:
            $ins_u->close();
            if (!$hasActiveTransaction) {
                safeRollback($conn);
            }

        } catch (mysqli_sql_exception $e) {
            if (!$hasActiveTransaction) {
                safeRollback($conn);
            }
            if ($e->getCode() === 1062) { 
                 if (stripos($e->getMessage(), 'email') !== false) {
                    return ['error' => 'EMAIL_EXISTS', 'message' => 'Email is already registered'];
                 }
            } else {
                 error_log("User account creation error: " . $e->getMessage());
                 return ['error' => 'DB_ERROR', 'message' => 'Database error occurred'];
            }
        } catch (Exception $e) {
             if (!$hasActiveTransaction) safeRollback($conn);
             error_log("User account creation unexpected error: " . $e->getMessage());
        }
        
        // Exponential backoff before retry
        usleep(random_int(1000, 5000) * $attempt);
        
    } while ($attempt < MAX_USERNAME_RETRIES);

    return ['error' => 'USERNAME_GENERATION_FAILED', 'message' => 'System failed to generate unique username after multiple attempts'];
}

/**
 * Synchronize user account status/info (Issue 11: Deduplicated logic)
 */
function syncUserAccountInfo($conn, $institution_id, $username, $roll_no, $data) {
    if (empty($username) && empty($roll_no)) return false;
    
    $update_fields = [];
    $types = "";
    $params = [];
    
    if (isset($data['name'])) {
        $update_fields[] = "name = ?";
        $types .= "s";
        $params[] = $data['name'];
    }
    if (isset($data['blocked'])) {
        $update_fields[] = "blocked = ?";
        $types .= "i";
        $params[] = $data['blocked'];
    }
    if (isset($data['email'])) {
        $update_fields[] = "email = ?";
        $types .= "s";
        $params[] = $data['email'];
    }
    if (isset($data['password'])) {
        $update_fields[] = "password = ?";
        $types .= "s";
        $params[] = $data['password'];
    }
    if (isset($data['suspension_reason'])) {
        $update_fields[] = "suspension_reason = ?";
        $types .= "s";
        $params[] = $data['suspension_reason'];
    }
    
    if (empty($update_fields)) return true;
    
    $sql = "UPDATE users SET " . implode(', ', $update_fields) . " WHERE (username = ? OR (username = ? AND username != '')) AND institution_id = ?";
    $types .= "ssi";
    $params[] = $username;
    $params[] = $roll_no;
    $params[] = $institution_id;
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $success = $stmt->execute();
    $stmt->close();
    return $success;
}


// Handle JSON Fetch for Promotion History - EARLY EXIT (CSRF Secure)
if (isset($_REQUEST['action_fetch']) && $_REQUEST['action_fetch'] === 'promotion_history') {
    // SECURITY: Auth & CSRF Check
    if (!in_array($_SESSION['role'], ['admin', 'super_admin', 'teacher', 'institution_admin'])) {
        header('Content-Type: application/json');
        exit(json_encode(['error' => 'Forbidden']));
    }
    
    // CSRF Check (Strict POST check, Issue 2 & 5)
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Content-Type: application/json');
        exit(json_encode(['error' => 'Method Not Allowed']));
    }

    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        header('Content-Type: application/json');
        exit(json_encode(['error' => 'Invalid CSRF Token']));
    }
    
    // Issue #8: Rate Limiting (Upgraded to DB-Backed)
    $ip_hash = md5($_SERVER['REMOTE_ADDR']);
    $limit_check = $rateLimiter->check($ip_hash, 'fetch_history', 30, 60);
    
    if (!$limit_check['allowed']) {
        header('Content-Type: application/json');
        die(json_encode(['error' => 'Rate limit exceeded. Try again in ' . $limit_check['reset_in'] . 's']));
    }
    
    ob_clean(); 
    $institution_id = $institution['id'];
    $sql = "SELECT h.*, s.name as student_name, s.roll_no 
            FROM student_promotion_history h
            JOIN students s ON h.student_id = s.id
            WHERE h.institution_id = ?";
    
    if ($is_restricted_role && $user_tech_id > 0) {
        $sql .= " AND s.technology_id = ?";
    }
    
    $sql .= " ORDER BY h.promotion_date DESC LIMIT 100";
    
    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Prepare Failed: " . $conn->error);
        }
        
        if ($is_restricted_role && $user_tech_id > 0) {
            $stmt->bind_param("ii", $institution_id, $user_tech_id);
        } else {
            $stmt->bind_param("i", $institution_id);
        }
        if (!$stmt->execute()) {
             throw new Exception("Execute Failed: " . $stmt->error);
        }
        $res = $stmt->get_result();
        $out = [];
        while($r = $res->fetch_assoc()) $out[] = $r;
        header('Content-Type: application/json');
        echo json_encode($out);
    } catch (Exception $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $e->getMessage()]); // Pass error to client for debugging
    }
    exit;
}

// Handle JSON Fetch for Class Students - EARLY EXIT (CSRF Secure)
if (isset($_REQUEST['action_fetch']) && $_REQUEST['action_fetch'] === 'students_by_class') {
    // SECURITY: Auth Check
    if (!in_array($_SESSION['role'], ['admin', 'super_admin', 'teacher', 'institution_admin'])) {
        header('Content-Type: application/json');
        exit(json_encode(['error' => 'Forbidden']));
    }

    // CSRF Check (Strict POST check, Issue 2)
    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        header('Content-Type: application/json');
        exit(json_encode(['error' => 'Invalid CSRF Token']));
    }

    // Issue #8: Rate Limiting (Upgraded to DB-Backed)
    $ip_hash = md5($_SERVER['REMOTE_ADDR']);
    $limit_check = $rateLimiter->check($ip_hash, 'fetch_students', 60, 60);
    
    if (!$limit_check['allowed']) {
        header('Content-Type: application/json');
        die(json_encode(['error' => 'Rate limit exceeded. Try again in ' . $limit_check['reset_in'] . 's']));
    }

    ob_clean(); 
    $c = $_REQUEST['class'] ?? '';
    if ($c) {
        // Issue #2: Input Validation for AJAX
        if (!preg_match('/^[a-zA-Z0-9\s\-]{1,50}$/', $c)) {
            header('Content-Type: application/json');
            exit(json_encode(['error' => 'Invalid class format']));
        }

        $institution_id = $institution['id'];
        $sql = "SELECT id, name, roll_no FROM students WHERE institution_id = ? AND class_name = ? AND status = 'active'";
        if ($is_restricted_role && $user_tech_id > 0) {
            $sql .= " AND technology_id = ?";
        }
        $sql .= " ORDER BY roll_no";
        
        try {
            $stmt = $conn->prepare($sql);
            if (!$stmt) throw new Exception("Prepare failed: " . $conn->error);
            
            $stmt->bind_param("is", $institution_id, $c);
            if (!$stmt->execute()) throw new Exception("Execute failed: " . $stmt->error);
            
            $res = $stmt->get_result();
            $out = [];
            while($r = $res->fetch_assoc()) $out[] = $r;
            header('Content-Type: application/json');
            echo json_encode($out);
        } catch (Exception $e) {
            header('Content-Type: application/json');
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }
}

// Ensure proper CSRF and request method for all fetch actions
if (isset($_REQUEST['action_fetch'])) {
     if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Content-Type: application/json');
        exit(json_encode(['error' => 'Method Not Allowed']));
    }
}

// Handle form submissions
$message = '';
$messageType = '';
$auto_download_csv = null;

if ($is_suspended && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $message = "Action blocked: Institution is suspended.";
    $messageType = 'error';
} elseif (!$is_suspended && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        $message = "Action denied: Security token validation failed. Please refresh and try again.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];
        $institution_id = $institution['id'];
        
        if ($action === 'add_student') {
            // INPUT VALIDATION (Issue 9)
            $roll_no = substr(trim($_POST['roll_no'] ?? ''), 0, 50);
            $student_name = substr(trim($_POST['name'] ?? ''), 0, 255);
            $father_name = substr(trim($_POST['father_name'] ?? ''), 0, 255);
            $student_email = substr(trim($_POST['email'] ?? ''), 0, 255);
            $phone = substr(trim($_POST['phone'] ?? ''), 0, 20);
            $parent_phone = substr(trim($_POST['parent_phone'] ?? ''), 0, 20);
            $class_name = substr(trim($_POST['class_name'] ?? ''), 0, 50);
            $section = substr(trim($_POST['section'] ?? ''), 0, 50);
            $gender = $_POST['gender'] ?? null;
            $dob = $_POST['dob'] ?? null;
            $address = trim($_POST['address'] ?? '');
            $cnic = substr(trim($_POST['cnic'] ?? ''), 0, 20);
            $technology_id = !empty($_POST['technology_id']) ? intval($_POST['technology_id']) : null;
            
            // Access Restriction: Enforce technology assignment
            if ($is_restricted_role && $user_tech_id > 0) {
                $technology_id = $user_tech_id;
            }
            
            $fee_plan_id = !empty($_POST['fee_plan_id']) ? intval($_POST['fee_plan_id']) : null;
            $enrollment_date = !empty($_POST['enrollment_date']) ? $_POST['enrollment_date'] : date('Y-m-d');

            $student_image = 'student_default.png';
            if (isset($_FILES['student_image']) && $_FILES['student_image']['error'] === UPLOAD_ERR_OK) {
                $validation = validateUploadedFile($_FILES['student_image'], ['image'], 5 * 1024 * 1024);
                if ($validation['valid']) {
                    $ext = $validation['ext'];
                    $new_name = bin2hex(random_bytes(10)) . '.' . $ext;
                    $target_path = '../registration-portal/uploads/' . $new_name;
                    if (move_uploaded_file($_FILES['student_image']['tmp_name'], $target_path)) {
                        $student_image = $new_name;
                    }
                } else {
                    $message = $validation['error'];
                    $messageType = 'error';
                    $action = "";
                }
            }

            
            if (!preg_match('/^[a-zA-Z0-9\-\/]{1,50}$/', $roll_no)) {
                $message = "Invalid Roll Number format. Use alphanumeric characters, hyphens, or slashes.";
                $messageType = 'error';
                $action = ""; 
            // Name: Letters, spaces, hyphens, dots, apostrophes. Max 100 chars.
            } elseif (!preg_match("/^[a-zA-Z\s\-\.\']{1,100}$/", $student_name)) {
                $message = "Invalid Student Name format.";
                $messageType = 'error';
                $action = "";
            // Class/Section: Alphanumeric, spaces.
            } elseif (preg_match('/[^a-zA-Z0-9\s\-]/', $class_name . $section)) {
                $message = "Invalid Class or Section format.";
                $messageType = 'error';
                $action = "";
            } elseif (!empty($student_email) && !filter_var($student_email, FILTER_VALIDATE_EMAIL)) {
                $message = "Invalid email format.";
                $messageType = 'error';
            } elseif (!empty($roll_no) && !empty($student_name)) {
                // Check if roll number already exists FOR THIS INSTITUTION AND SESSION
                $check_stmt = $conn->prepare("SELECT id, status, username FROM students WHERE roll_no = ? AND institution_id = ? AND session_id = ?");
                $check_stmt->bind_param("sii", $roll_no, $institution_id, $institution['active_session_id']);
                $check_stmt->execute();
                $check_res = $check_stmt->get_result();

                if ($check_res->num_rows > 0) {
                    $existing = $check_res->fetch_assoc();
                    
                    if (empty($existing['username'])) {
                         $u_pass = password_hash($roll_no, PASSWORD_DEFAULT);
                         $result = createStudentUserAccount($conn, $institution_id, $student_name, $student_email, $u_pass, $roll_no, false);
                         if (isset($result['success']) && $result['success']) {
                             $upd_s = $conn->prepare("UPDATE students SET username = ? WHERE id = ? AND institution_id = ?");
                             $upd_s->bind_param("sii", $result['username'], $existing['id'], $institution_id);
                             $upd_s->execute();
                             $upd_s->close();
                             $existing['username'] = $result['username'];
                         }
                    }

                    if ($existing['status'] !== 'active') {
                        $message = "Roll No '$roll_no' is already captured under a " . htmlspecialchars($existing['status']) . " status.";
                    } else {
                        $message = "Student with Roll No '$roll_no' already exists.";
                    }
                    $messageType = 'error';
                    $check_stmt->close();
                    // SECURITY: Avoid enumeration via timing
                    usleep(100000); // 100ms
                } else {
                    $check_stmt->close();
                    
                        // Generate Secure Alphanumeric Password (Issue 17)
                        // bin2hex is weak (letters a-f only). Using custom generator.
                        $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890';
                        $gen_password = '';
                        $max_idx = strlen($alphabet) - 1;
                        for ($i = 0; $i < PASSWORD_LENGTH; $i++) {
                            $gen_password .= $alphabet[random_int(0, $max_idx)];
                        }
                        $hashed_password = password_hash($gen_password, PASSWORD_DEFAULT);

                        // Issue 4 & 6: Unified Transaction for Student + User Creation
                        $conn->begin_transaction();
                        try {
                            $userResult = createStudentUserAccount($conn, $institution_id, $student_name, $student_email, $hashed_password, $roll_no, true);

                            // Handle new array return format
                            if (isset($userResult['error'])) {
                                throw new Exception($userResult['error'] . ':' . $userResult['message']);
                            }
                            
                            if (!isset($userResult['success']) || !$userResult['success']) {
                                throw new Exception("FAILED_USERNAME:User account creation failed");
                            }
                            
                            $gen_username = $userResult['username'];
                            $department_id = intval($_POST['department_id'] ?? 0);

                            $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, father_name, gender, dob, address, cnic, email, student_image, phone, parent_phone, class_name, section, department_id, technology_id, fee_plan_id, enrollment_date, username, plain_password) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '')");
                            $stmt->bind_param("iisssssssssssssiiiss", $institution_id, $institution['active_session_id'], $roll_no, $student_name, $father_name, $gender, $dob, $address, $cnic, $student_email, $student_image, $phone, $parent_phone, $class_name, $section, $department_id, $technology_id, $fee_plan_id, $enrollment_date, $gen_username);

                            
                            if (!$stmt->execute()) {
                                if ($conn->errno === 1062) throw new Exception("DUPLICATE_ROLL:Roll number already exists");
                                else throw new Exception("DB_ERROR:Database error occurred");
                            }
                            $stmt->close();
                            
                            $conn->commit();
                            $message = "Student added successfully! Credentials: User ($gen_username) / Pass ($gen_password)";
                            $messageType = 'success';
                            logAdminAction($conn, $institution_id, $_SESSION['email'], "STUDENT_ADD", "Added Student: $student_name (Roll: $roll_no) with username: $gen_username");
                        } catch (Exception $e) {
                            safeRollback($conn);
                            $errParts = explode(':', $e->getMessage(), 2);
                            $errCode = $errParts[0];
                            $errMsg = $errParts[1] ?? 'An error occurred';
                            
                            if ($errCode === 'EMAIL_EXISTS' || $errCode === 'DUPLICATE_ROLL') {
                                $message = "Error: Unable to register student. Please verify all information.";
                            } elseif ($errCode === 'EMAIL_INVALID') {
                                $message = "Error: " . $errMsg;
                            } elseif ($errCode === 'FAILED_USERNAME' || $errCode === 'USERNAME_GENERATION_FAILED') {
                                $message = "Error: System is temporarily unable to create account. Please try again.";
                            } else {
                                $message = "Error: Unable to save student record.";
                                error_log("Add Student Error: " . $e->getMessage());
                            }
                            $messageType = 'error';
                        }
                }

            } else {
                $message = "Roll number and name are required!";
                $messageType = 'error';
            }
        } elseif ($action === 'delete_student') {
            // FIX #4: Rate limit delete operations (DB-Backed)
            $ip_hash = md5($_SERVER['REMOTE_ADDR']);
            $limit_check = $rateLimiter->check($ip_hash, 'student_delete', 15, 60);
            
            if (!$limit_check['allowed']) {
                $message = "Too many delete requests. Please wait " . $limit_check['reset_in'] . "s.";
                $messageType = 'error';
                $action = '';
            }
            $student_id = intval($_POST['student_id'] ?? 0);
            if ($student_id > 0) {
                // Fetch student info for cleanup and log
                $s_sql = "SELECT name, roll_no, username FROM students WHERE id = ? AND institution_id = ?";
                if ($is_restricted_role && $user_tech_id > 0) {
                    $s_sql .= " AND technology_id = ?";
                }
                $s_q = $conn->prepare($s_sql);
                if ($is_restricted_role && $user_tech_id > 0) {
                    $s_q->bind_param("iii", $student_id, $institution_id, $user_tech_id);
                } else {
                    $s_q->bind_param("ii", $student_id, $institution_id);
                }
                $s_q->execute();
                $res = $s_q->get_result();
                $s_data = $res->fetch_assoc();
                $s_q->close();

                $conn->begin_transaction();
                try {
                    // Fetch metadata for audit (Issue 14)
                    $meta = json_encode($s_data);

                    // 1. Delete User Account
                    if ($s_data && !empty($s_data['username'])) {
                        $du = $conn->prepare("DELETE FROM users WHERE username = ? AND institution_id = ?");
                        $du->bind_param("si", $s_data['username'], $institution_id);
                        $du->execute();
                        $du->close();
                    }

                    // 2. Delete Student Record
                    $stmt = $conn->prepare("DELETE FROM students WHERE id = ? AND institution_id = ?");
                    $stmt->bind_param("ii", $student_id, $institution_id);
                    $stmt->execute();
                    $stmt->close();

                    $conn->commit();
                    $message = "Student and account deleted successfully!";
                    $messageType = 'success';
                    
                    $st_name = $s_data['name'] ?? 'Unknown';
                    $st_roll = $s_data['roll_no'] ?? 'Unknown';
                    logAdminAction($conn, $institution_id, $_SESSION['email'], "STUDENT_DELETE", "Deleted Student: $st_name (Roll: $st_roll)");
                } catch (Exception $e) {
                    safeRollback($conn);
                    $message = "Error deleting student: " . $e->getMessage();
                    $messageType = 'error';
                }
            }
        } elseif ($action === 'bulk_status_update') {
            $ip_hash = md5($_SERVER['REMOTE_ADDR']);
            $limit_check = $rateLimiter->check($ip_hash, 'bulk_update', BULK_OPERATION_RATE_LIMIT, 60);
            
            if (!$limit_check['allowed']) {
                $message = "Too many bulk operations. Please wait " . $limit_check['reset_in'] . " seconds.";
                $messageType = 'error';
            } else {
                $raw_ids = isset($_POST['selected_students']) ? $_POST['selected_students'] : [];
                $new_status = isset($_POST['status_value']) && $_POST['status_value'] === 'suspended' ? 'suspended' : 'active';
                
                if (!is_array($raw_ids)) $raw_ids = []; 
                $student_ids = array_filter($raw_ids, function($v) { return is_numeric($v) && intval($v) > 0; });
                $student_ids = array_values($student_ids);
                
                if (count($student_ids) > MAX_BULK_IDS) {
                    $message = "Action blocked: Too many students selected.";
                    $messageType = 'error';
                } elseif (!empty($student_ids)) {
                    $student_ids = array_map('intval', array_slice($student_ids, 0, MAX_BULK_IDS));
                    $ph = implode(',', array_fill(0, count($student_ids), '?'));
                    $reason = isset($_POST['reason']) && $new_status === 'suspended' ? trim($_POST['reason']) : NULL;
                    
                    $sql_bulk_upd = "UPDATE students SET status = ?, suspension_reason = ? WHERE id IN ($ph) AND institution_id = ?"; // nosemgrep
                    $params_bulk_upd = array_merge([$new_status, $reason], $student_ids, [$institution_id]);
                    $types_bulk_upd = 'ss' . str_repeat('i', count($student_ids)) . 'i';

                    if ($is_restricted_role && !empty($user_tech_ids)) {
                        $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                        $sql_bulk_upd .= " AND technology_id IN ($tech_ph)";
                        $params_bulk_upd = array_merge($params_bulk_upd, $user_tech_ids);
                        $types_bulk_upd .= str_repeat('i', count($user_tech_ids));
                    }

                    $conn->begin_transaction();
                    try {
                        $stmt = $conn->prepare($sql_bulk_upd); // nosemgrep
                        $stmt->bind_param($types_bulk_upd, ...$params_bulk_upd);
                        $stmt->execute();
                        $stmt->close();

                        // Fetch usernames and roll numbers to sync user accounts
                        $s_q = $conn->prepare("SELECT username, roll_no FROM students WHERE id IN ($ph) AND institution_id = ? AND username IS NOT NULL AND username != ''"); // nosemgrep
                        $s_types = str_repeat('i', count($student_ids)) . 'i';
                        $s_params = array_merge($student_ids, [$institution_id]);
                        $s_q->bind_param($s_types, ...$s_params);
                        $s_q->execute();
                        $s_res = $s_q->get_result();
                        
                        $is_blocked = ($new_status === 'suspended') ? 1 : 0;
                        while ($stu = $s_res->fetch_assoc()) {
                            syncUserAccountInfo($conn, $institution_id, $stu['username'], $stu['roll_no'], [
                                'blocked' => $is_blocked,
                                'suspension_reason' => ($is_blocked ? $reason : NULL)
                            ]);
                        }
                        $s_q->close();
                        
                        $conn->commit();

                        $message = count($student_ids) . " students marked as " . ucfirst($new_status) . ".";
                        $messageType = 'success';
                        
                        $reason_str = ($new_status === 'suspended' && !empty($reason)) ? " | Reason: $reason" : "";
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "BULK_STATUS_UPDATE", "Status set to $new_status for " . count($student_ids) . " students." . $reason_str);
                    } catch (Exception $e) {
                        safeRollback($conn);
                        $message = "Error updating status: " . $e->getMessage();
                        $messageType = 'error';
                    }
                } else {
                    $message = "No students selected.";
                    $messageType = 'warning';
                }
            }
            
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode([
                    'status' => ($messageType === 'success' ? 'success' : 'error'),
                    'message' => $message,
                    'new_status' => $new_status ?? ''
                ]);
                exit;
            }
        } elseif ($action === 'bulk_delete') {
            // Issue #4: Rate limiting (DB-Backed)
            $ip_hash = md5($_SERVER['REMOTE_ADDR']);
            $limit_check = $rateLimiter->check($ip_hash, 'bulk_delete', BULK_OPERATION_RATE_LIMIT, 60);
            
            if (!$limit_check['allowed']) {
                $message = "Too many bulk operations. Please wait " . $limit_check['reset_in'] . " seconds.";
                $messageType = 'error';
            } else {
                $raw_ids = isset($_POST['selected_students']) ? $_POST['selected_students'] : [];
                // Ensure array to prevent type juggling
                if (!is_array($raw_ids)) $raw_ids = [];
                
                // Strict validation: Filter for positive integers only
                // This prevents SQL injection via array manipulation before usage
                $student_ids = array_filter($raw_ids, function($v) { 
                    return is_numeric($v) && intval($v) > 0; 
                });
                
                // Re-index and cast to int strictly
                $student_ids = array_map('intval', array_values($student_ids));

                if (count($student_ids) > MAX_BULK_IDS) {
                    $message = "Action blocked: Too many students selected (Limit: " . MAX_BULK_IDS . ").";
                    $messageType = 'error';
                } elseif (!empty($student_ids)) {
                    // Securely construct query placeholder
                    $ids_placeholder = implode(',', array_fill(0, count($student_ids), '?'));
                    $params = $student_ids;
                    $params[] = $institution_id;
                    $types = str_repeat('i', count($student_ids));
                    $types .= 'i'; // for institution_id

                    if ($is_restricted_role && !empty($user_tech_ids)) {
                        $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                        $params = array_merge($params, $user_tech_ids);
                        $types .= str_repeat('i', count($user_tech_ids));
                    }
                    
                    // Fetch metadata for audit (Issue 14)
                    $u_sql = "SELECT name, roll_no, username FROM students WHERE id IN ($ids_placeholder) AND institution_id = ?"; // nosemgrep
                    if ($is_restricted_role && !empty($user_tech_ids)) {
                        $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                        $u_sql .= " AND technology_id IN ($tech_ph)";
                    }
                    $stmt_u = $conn->prepare($u_sql);
                    $stmt_u->bind_param($types, ...$params);
                    $stmt_u->execute();
                    $res_u = $stmt_u->get_result();
                    $usernames_to_delete = [];
                    $meta_deleted = [];
                    while($row = $res_u->fetch_assoc()) {
                        if(!empty($row['username'])) $usernames_to_delete[] = $row['username'];
                        $meta_deleted[] = $row['name'] . " (" . $row['roll_no'] . ")";
                    }
                    $stmt_u->close();

                    $conn->begin_transaction();
                    try {
                        // Issue #10: Cascade delete related records
                        foreach ($student_ids as $sid) {
                            cascadeDeleteStudent($conn, $sid, $institution_id);
                        }
                        
                        // 1. Delete Users
                        if (!empty($usernames_to_delete)) {
                            $u_ids_ph = implode(',', array_fill(0, count($usernames_to_delete), '?'));
                            $u_types = str_repeat('s', count($usernames_to_delete));
                            $u_types .= 'i'; // for institution_id
                            $u_params = $usernames_to_delete;
                            $u_params[] = $institution_id;
                            
                            $del_u = $conn->prepare("DELETE FROM users WHERE username IN ($u_ids_ph) AND institution_id = ?");
                            $del_u->bind_param($u_types, ...$u_params);
                            if (!$del_u->execute()) {
                                throw new Exception("Failed to delete user accounts.");
                            }
                            $del_u->close();
                        }

                        // 2. Delete Student Records
                        $sql = "DELETE FROM students WHERE id IN ($ids_placeholder) AND institution_id = ?"; // nosemgrep
                        if ($is_restricted_role && !empty($user_tech_ids)) {
                            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                            $sql .= " AND technology_id IN ($tech_ph)";
                        }
                        $stmt = $conn->prepare($sql);
                        $stmt->bind_param($types, ...$params);
                        if (!$stmt->execute()) {
                            throw new Exception("Failed to delete student records.");
                        }
                        $stmt->close();

                        $conn->commit();
                        $message = count($student_ids) . " students (and accounts) deleted successfully!";
                        $messageType = 'success';
                        
                        $info_summary = implode(', ', $meta_deleted);
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "BULK_STUDENT_DELETE", "Bulk deleted students: $info_summary");
                    } catch (Exception $e) {
                        safeRollback($conn);
                        $message = "Error deleting students: " . $e->getMessage();
                        $messageType = 'error';
                    }
                } else {
                    $message = "No students selected for deletion.";
                    $messageType = 'warning';
                }
            }
        } elseif ($action === 'bulk_reset_export') {
            $ip_hash = md5($_SERVER['REMOTE_ADDR']);
            $limit_check = $rateLimiter->check($ip_hash, 'password_reset', PASSWORD_RESET_RATE_LIMIT, 60);
            
            if (!$limit_check['allowed']) {
                $message = "Too many password resets. Please wait " . $limit_check['reset_in'] . " seconds.";
                $messageType = 'error';
            } else {
                $raw_ids = isset($_POST['selected_students']) ? $_POST['selected_students'] : [];
                if (!is_array($raw_ids)) $raw_ids = []; 
                
                // Strict integer validation
                $student_ids = array_filter($raw_ids, function($v) { 
                    return is_numeric($v) && intval($v) > 0; 
                });
                $student_ids = array_values($student_ids);
                
                if (count($student_ids) > MAX_BULK_IDS) {
                    $message = "Action blocked: Too many students selected.";
                    $messageType = 'error';
                } elseif (!empty($student_ids)) {
                    $student_ids = array_map('intval', array_slice($student_ids, 0, MAX_BULK_IDS));
                    $count = 0;
                    $reset_names = [];
                    if ($is_restricted_role && !empty($user_tech_ids)) {
                        $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                        $sql_bulk_reset .= " AND technology_id IN ($tech_ph)";
                        $params = array_merge($params, $user_tech_ids);
                        $types .= str_repeat('i', count($user_tech_ids));
                    }
                    $stmt_fetch->bind_param($types, ...$params);
                    $stmt_fetch->execute();
                    $res = $stmt_fetch->get_result();

                    $stmt_upd_st = $conn->prepare("UPDATE students SET plain_password = '' WHERE id = ? AND institution_id = ?"); 
                    $stmt_upd_usr = $conn->prepare("UPDATE users SET password = ? WHERE username = ? AND institution_id = ?");
                    $filename = 'Student_Credentials_' . date('Y-m-d_H-i-s') . '.csv';
                    if (ob_get_level()) ob_end_clean();
                    
                    header('Content-Type: text/csv; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . $filename . '"');
                    $output = fopen('php://output', 'w');
                    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM
                    fputcsv($output, ['Name', 'Roll No', 'Username', 'New Password', 'Class', 'Section']);

                // Check for custom password
                $custom_pass_input = isset($_POST['custom_password']) ? trim($_POST['custom_password']) : '';
                $use_custom_pass = !empty($custom_pass_input);

                while ($s = $res->fetch_assoc()) {
                    if ($use_custom_pass) {
                        $new_pass = $custom_pass_input;
                    } else {
                        $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890';
                        $new_pass = '';
                        $max_idx = strlen($alphabet) - 1;
                        for ($i = 0; $i < PASSWORD_LENGTH; $i++) {
                            $new_pass .= $alphabet[random_int(0, $max_idx)];
                        }
                    }
                    $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
                        
                        // Issue 9: Log password resets (Notification system TBD)
                        if ($s['username']) {
                            $stmt_upd_usr->bind_param("ssi", $hashed, $s['username'], $institution_id);
                            $stmt_upd_usr->execute();
                        }
                        
                        $stmt_upd_st->bind_param("ii", $s['id'], $institution_id);
                        $stmt_upd_st->execute();
                        
                        // Issue #3: CSV Injection Protection
                        $csvRow = [
                            sanitizeCSVValue($s['name'], true),
                            sanitizeCSVValue($s['roll_no'], true),
                            sanitizeCSVValue($s['username'], true),
                            sanitizeCSVValue($new_pass, true),
                            sanitizeCSVValue($s['class_name'], true),
                            sanitizeCSVValue($s['section'], true)
                        ];
                        fputcsv($output, $csvRow);
                        $reset_names[] = $s['name'] . " (" . $s['roll_no'] . ")";
                        $count++;
                    }
                    fclose($output);
                    
                    logAdminAction($conn, $institution_id, $_SESSION['email'], "BULK_RESET_EXPORT", "Reset $count students: " . json_encode(array_slice($reset_names, 0, 10)));
                    exit();
                } else {
                    $message = "No students selected.";
                    $messageType = 'warning';
                }
            }
        } elseif ($action === 'update_student') {
            // FIX #2: Handle multipart for image upload
            if (!isset($_POST['csrf_token'])) {
                 // Fallback if triggered via different means, but CSRF is checked below
            }
            $student_id = intval($_POST['student_id'] ?? 0);
            $roll_no = trim($_POST['roll_no'] ?? '');
            $student_name = trim($_POST['name'] ?? '');
            $father_name = trim($_POST['father_name'] ?? '');
            $student_email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $parent_phone = trim($_POST['parent_phone'] ?? '');
            $class_name = trim($_POST['class_name'] ?? '');
            $section = trim($_POST['section'] ?? '');
            $gender = $_POST['gender'] ?? null;
            $dob = !empty($_POST['dob']) ? $_POST['dob'] : null;
            $address = trim($_POST['address'] ?? '');
            $cnic = trim($_POST['cnic'] ?? '');
            $technology_id = !empty($_POST['technology_id']) ? intval($_POST['technology_id']) : null;
            
            // Access Restriction: Enforce technology assignment
            if ($is_restricted_role && !empty($user_tech_ids)) {
                if (!in_array($technology_id, $user_tech_ids)) {
                    $technology_id = $user_tech_ids[0];
                }

            }
            
            $fee_plan_id = !empty($_POST['fee_plan_id']) ? intval($_POST['fee_plan_id']) : null;

            
            // Issue #6: Rate limiting (DB-Backed)
            $ip_hash = md5($_SERVER['REMOTE_ADDR']);
            $limit_check = $rateLimiter->check($ip_hash, 'update_student', 30, 60);
            
            if (!$limit_check['allowed']) {
                 $message = "Too many updates. Please wait " . $limit_check['reset_in'] . " seconds.";
                 $messageType = 'error';
            } elseif ($student_id > 0 && !empty($roll_no) && !empty($student_name)) {
                // 1. Fetch current data BEFORE update to know the actual username and current email
                $old_q = $conn->prepare("SELECT roll_no, username, email FROM students WHERE id = ? AND institution_id = ?");
                $old_q->bind_param("ii", $student_id, $institution_id);
                $old_q->execute();
                $old_res = $old_q->get_result();
                $old_data = $old_res->fetch_assoc();
                $old_q->close();

                if ($old_data) {
                    $old_roll_no = $old_data['roll_no'];
                    $old_username = $old_data['username']; 
                    $old_email = $old_data['email'];

                    // Issue 15: Email check on update
                    $can_update = true;
                    
                    if (!empty($student_email) && $student_email !== $old_email) {
                         // Check if email exists for ANOTHER user
                         $ec = $conn->prepare("SELECT id FROM users WHERE email = ? AND username != ? AND institution_id = ?");
                         $ec->bind_param("ssi", $student_email, $old_username, $institution_id);
                         $ec->execute();
                         if ($ec->get_result()->num_rows > 0) {
                             $message = "Error: Email '$student_email' is already used by another student.";
                             $messageType = 'error';
                             $can_update = false;
                         }
                         $ec->close();
                    }

                    if ($can_update) {
                        $conn->begin_transaction();
                        try {
                            $img_sql = "";
                            $img_param = "";
                            
                            // Image Upload Handling for Update (Strict MIME & Magic-Byte Validation)
                            if (isset($_FILES['student_image']) && $_FILES['student_image']['error'] === UPLOAD_ERR_OK) {
                                $validation = validateUploadedFile($_FILES['student_image'], ['image'], 5 * 1024 * 1024);
                                if ($validation['valid']) {
                                    $ext = $validation['ext'];
                                    $new_name = bin2hex(random_bytes(10)) . '.' . $ext;
                                    $target_path = '../registration-portal/uploads/' . $new_name;
                                    if (move_uploaded_file($_FILES['student_image']['tmp_name'], $target_path)) {
                                        // Delete old image if exists
                                        $old_img_stmt = $conn->prepare("SELECT student_image FROM students WHERE id = ?");
                                        $old_img_stmt->bind_param("i", $student_id);
                                        $old_img_stmt->execute();
                                        $old_img_res = $old_img_stmt->get_result();
                                        if ($or = $old_img_res->fetch_assoc()) {
                                            $up_dir = realpath('../registration-portal/uploads');
                                            $safe_file = basename($or['student_image']);
                                            $real_old_p = realpath($up_dir . '/' . $safe_file);
                                            if ($or['student_image'] && $or['student_image'] !== 'placeholder.png' && $up_dir && $real_old_p && strpos($real_old_p, $up_dir) === 0 && file_exists($real_old_p)) {
                                                @unlink($real_old_p); // nosemgrep
                                            }
                                        }
                                        $old_img_stmt->close();
                                        
                                        $img_sql = ", student_image = ?";
                                        $img_param = $new_name;
                                    }
                                } else {
                                    throw new Exception($validation['error']);
                                }
                            }

                            $department_id = intval($_POST['department_id'] ?? 0);
                            $sql = "UPDATE students SET roll_no = ?, name = ?, father_name = ?, gender = ?, dob = ?, address = ?, cnic = ?, email = ?, phone = ?, parent_phone = ?, class_name = ?, section = ?, department_id = ?, technology_id = ?, fee_plan_id = ? $img_sql WHERE id = ? AND institution_id = ?";
                            $stmt = $conn->prepare($sql);
                            
                            if ($img_sql) {
                                $stmt->bind_param("ssssssssssssiiisii", $roll_no, $student_name, $father_name, $gender, $dob, $address, $cnic, $student_email, $phone, $parent_phone, $class_name, $section, $department_id, $technology_id, $fee_plan_id, $img_param, $student_id, $institution_id);
                            } else {
                                $stmt->bind_param("ssssssssssssiiiii", $roll_no, $student_name, $father_name, $gender, $dob, $address, $cnic, $student_email, $phone, $parent_phone, $class_name, $section, $department_id, $technology_id, $fee_plan_id, $student_id, $institution_id);
                            }


                            if (!$stmt->execute()) throw new Exception($stmt->error);
                            $stmt->close();
        
                            // Issue 11: Unified helper
                            syncUserAccountInfo($conn, $institution_id, $old_username, $old_roll_no, [
                                'name' => $student_name,
                                'email' => $student_email
                            ]);
                            
                            $conn->commit();
                            $message = "Student updated successfully!";
                            $messageType = 'success';
                            logAdminAction($conn, $institution_id, $_SESSION['email'], "STUDENT_UPDATE", "Updated Student: $student_name (Roll: $roll_no) (ID: $student_id)");
                        } catch (Exception $e) {
                            safeRollback($conn);
                            $message = "Error: Unable to update record. " . $e->getMessage();
                            $messageType = 'error';
                        }
                    }
                }
                else {
                     $message = "Student not found or access denied.";
                     $messageType = 'error';
                }
            }
        } elseif ($action === 'import_csv') {
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
                if ($_FILES['csv_file']['size'] > MAX_CSV_SIZE) {
                    $message = "File too large (Max 5MB).";
                    $messageType = 'error';
                } else {
                    // Issue #6: Rate limiting for CSV import
                    $rateCheck = checkRateLimit('csv_import', CSV_IMPORT_RATE_LIMIT, 60);
                    if (!$rateCheck['allowed']) {
                        $message = "Import blocked: Rate limit exceeded. Please wait " . $rateCheck['retry_after'] . "s.";
                        $messageType = 'error';
                    } else {
                
                // SAAS LIMIT CHECK
                require_once('../includes/sms_helper.php'); 
                require_once('../includes/student_security_helpers.php'); 
                $limitCheck = checkStudentLimit($conn, $institution_id);
                $remaining_slots = max(0, $limitCheck['limit'] - $limitCheck['current']);

                if (!$limitCheck['allowed'] && $remaining_slots <= 0) {
                    $message = "Import Blocked: Plan limit reached (" . $limitCheck['limit'] . " students). Please upgrade.";
                    $messageType = 'error';
                } else {
                
                    $file = $_FILES['csv_file']['tmp_name'];
                    $handle = fopen($file, "r");
                    if ($handle !== FALSE) {
                        // Dynamic Header Mapping
                        $header = fgetcsv($handle);
                        $col_map = [
                            'roll' => -1, 'name' => -1, 'father' => -1, 'phone' => -1, 'parent_phone' => -1,
                            'class' => -1, 'section' => -1, 'email' => -1, 'technology' => -1, 'department' => -1,
                            'gender' => -1, 'dob' => -1, 'address' => -1, 'cnic' => -1, 'enrollment' => -1
                        ];

                        
                        // Map technology/dept names to IDs
                        $tech_map = [];
                        foreach ($all_technologies as $tech) {
                            $tech_map[strtolower(trim($tech['tech_name']))] = $tech['id'];
                        }
                        $dept_map = [];
                        foreach ($all_departments as $dept) {
                            $dept_map[strtolower(trim($dept['name']))] = $dept['id'];
                        }
                        
                        if ($header) {
                            foreach ($header as $idx => $col) {
                                $col = strtolower(trim($col));
                                if (strpos($col, 'roll') !== false && strpos($col, 'enroll') === false) $col_map['roll'] = $idx;
                                elseif (strpos($col, 'father') !== false) $col_map['father'] = $idx;
                                elseif (strpos($col, 'name') !== false && strpos($col, 'father') === false) $col_map['name'] = $idx;
                                elseif (strpos($col, 'parent') !== false) $col_map['parent_phone'] = $idx;
                                elseif (strpos($col, 'phone') !== false || strpos($col, 'mobile') !== false) {
                                    if ($col_map['phone'] === -1) $col_map['phone'] = $idx;
                                }
                                elseif (strpos($col, 'class') !== false) $col_map['class'] = $idx;
                                elseif (strpos($col, 'section') !== false) $col_map['section'] = $idx;
                                elseif (strpos($col, 'email') !== false) $col_map['email'] = $idx;
                                elseif (strpos($col, 'tech') !== false || strpos($col, 'program') !== false) $col_map['technology'] = $idx;
                                elseif (strpos($col, 'dept') !== false || strpos($col, 'department') !== false) $col_map['department'] = $idx;
                                elseif (strpos($col, 'gender') !== false) $col_map['gender'] = $idx;
                                elseif (strpos($col, 'dob') !== false || strpos($col, 'birth') !== false) $col_map['dob'] = $idx;
                                elseif (strpos($col, 'address') !== false) $col_map['address'] = $idx;
                                elseif (strpos($col, 'cnic') !== false || strpos($col, 'id card') !== false) $col_map['cnic'] = $idx;
                                elseif (strpos($col, 'enroll') !== false || strpos($col, 'joining') !== false) $col_map['enrollment'] = $idx;
                            }


                        }
                        
                        // Fallback
                        if ($col_map['roll'] === -1) $col_map = ['roll'=>0, 'name'=>1, 'father'=>2, 'phone'=>3, 'class'=>4, 'section'=>5, 'email'=>6, 'technology'=>7];

                        $imported = 0;
                        $errors = 0;
                        $first_error_msg = "";
                        $limit_msg = "";
                        $csv_rows = [];
                        
                        $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, father_name, gender, dob, address, cnic, phone, parent_phone, class_name, section, email, department_id, technology_id, enrollment_date, status, username, plain_password) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, '')");

                        
                        // OPTIMIZATION: Pre-fetch existing roll numbers
                        $existing_rolls = [];
                        $pre_stmt = $conn->prepare("SELECT roll_no FROM students WHERE institution_id = ? AND session_id = ?");
                        $pre_stmt->bind_param("ii", $institution_id, $institution['active_session_id']);
                        $pre_stmt->execute();
                        $pre_res = $pre_stmt->get_result();
                        while($row = $pre_res->fetch_assoc()) {
                            $existing_rolls[strtolower($row['roll_no'])] = true;
                        }
                        $pre_stmt->close();

                        // Issue 10: N+1 optimization - REMOVED outer transaction to allow per-row safety
                        // $conn->begin_transaction(); 
                        try {
                            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                                if ($imported >= $remaining_slots) {
                                    $limit_msg = " Import stopped at plan limit.";
                                    break;
                                }

                                // Use Map
                                $roll = isset($col_map['roll']) && isset($data[$col_map['roll']]) ? substr(trim($data[$col_map['roll']]), 0, 50) : '';
                                $name = isset($col_map['name']) && isset($data[$col_map['name']]) ? substr(trim($data[$col_map['name']]), 0, 255) : '';
                                $father = ($col_map['father'] != -1 && isset($data[$col_map['father']])) ? substr(trim($data[$col_map['father']]), 0, 255) : '';
                                $raw_phone = ($col_map['phone'] != -1 && isset($data[$col_map['phone']])) ? trim($data[$col_map['phone']]) : '';
                                $raw_parent_phone = ($col_map['parent_phone'] != -1 && isset($data[$col_map['parent_phone']])) ? trim($data[$col_map['parent_phone']]) : '';
                                $cls = isset($col_map['class']) && isset($data[$col_map['class']]) ? substr(trim($data[$col_map['class']]), 0, 50) : '';
                                $sec = isset($col_map['section']) && isset($data[$col_map['section']]) ? substr(trim($data[$col_map['section']]), 0, 50) : '';
                                $email = ($col_map['email'] != -1 && isset($data[$col_map['email']])) ? substr(trim($data[$col_map['email']]), 0, 255) : '';
                                
                                $tech_name = ($col_map['technology'] != -1 && isset($data[$col_map['technology']])) ? strtolower(trim($data[$col_map['technology']])) : '';
                                $tech_id = $tech_map[$tech_name] ?? null;

                                $dept_name = ($col_map['department'] != -1 && isset($data[$col_map['department']])) ? strtolower(trim($data[$col_map['department']])) : '';
                                $dept_id = $dept_map[$dept_name] ?? null;

                                if ($is_restricted_role && $user_tech_id > 0) {
                                     $tech_id = $user_tech_id;
                                     // Optionally fetch dept_id for this tech if needed, but usually tech is enough
                                     // For consistency, let's keep the session dept if available or fetch it
                                     if (isset($_SESSION['department_id'])) $dept_id = $_SESSION['department_id'];
                                 }

                                $gen = ($col_map['gender'] != -1 && isset($data[$col_map['gender']])) ? ucfirst(strtolower(trim($data[$col_map['gender']]))) : null;
                                // Basic normalization
                                if ($gen === 'M') $gen = 'Male';
                                if ($gen === 'F') $gen = 'Female';

                                $date_of_birth = ($col_map['dob'] != -1 && isset($data[$col_map['dob']])) ? trim($data[$col_map['dob']]) : null;
                                if ($date_of_birth) {
                                     $date_of_birth = date('Y-m-d', strtotime($date_of_birth));
                                }

                                $addr = ($col_map['address'] != -1 && isset($data[$col_map['address']])) ? trim($data[$col_map['address']]) : null;
                                $nic = ($col_map['cnic'] != -1 && isset($data[$col_map['cnic']])) ? trim($data[$col_map['cnic']]) : null;
                                $en_date = ($col_map['enrollment'] != -1 && isset($data[$col_map['enrollment']])) ? trim($data[$col_map['enrollment']]) : date('Y-m-d');
                                if ($en_date) {
                                    $en_date = date('Y-m-d', strtotime($en_date));
                                }

                                if (empty($roll) || empty($name)) { $errors++; continue; }
                                
                                // Basic duplicate check
                                if (isset($existing_rolls[strtolower($roll)])) { $errors++; continue; }

                                // Format phone number
                                if (stripos($raw_phone, 'E') !== false && is_numeric($raw_phone)) {
                                    $phone_val = number_format((float)$raw_phone, 0, '.', '');
                                } else {
                                    $phone_val = preg_replace('/[^0-9\+\-\s]/', '', $raw_phone);
                                }
                                $phone_val = substr($phone_val, 0, 20);

                                $parent_phone_val = preg_replace('/[^0-9\+\-\s]/', '', $raw_parent_phone);
                                $parent_phone_val = substr($parent_phone_val, 0, 20);
                                
                                if (!empty($roll) && !empty($name)) {
                                    if (!isset($existing_rolls[strtolower($roll)])) {
                                        
                                        $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890';
                                        $gen_password = '';
                                        $max_idx = strlen($alphabet) - 1;
                                        for ($i = 0; $i < PASSWORD_LENGTH; $i++) {
                                            $gen_password .= $alphabet[random_int(0, $max_idx)];
                                        }
                                        $hashed_password = password_hash($gen_password, PASSWORD_DEFAULT);

                                        // Start Per-Row Transaction
                                        $conn->begin_transaction();

                                        try {
                                            // 1. Create User
                                            $userResult = createStudentUserAccount($conn, $institution_id, $name, $email, $hashed_password, $roll, true);
                                            
                                            $gen_username = $userResult['username'] ?? null;
                                            
                                            if ($gen_username && !isset($userResult['error'])) {
                                                // 2. Insert Student
                                                // 1:inst, 2:sess, 3:roll, 4:name, 5:father, 6:gender, 7:dob, 8:address, 9:cnic, 10:phone, 11:parent, 12:class, 13:sec, 14:email, 15:dept, 16:tech, 17:en_date, 18:username
                                                $stmt->bind_param("iissssssssssssiiss", 
                                                    $institution_id, 
                                                    $institution['active_session_id'], 
                                                    $roll, 
                                                    $name, 
                                                    $father, 
                                                    $gen, 
                                                    $date_of_birth, 
                                                    $addr, 
                                                    $nic, 
                                                    $phone_val, 
                                                    $parent_phone_val, 
                                                    $cls, 
                                                    $sec, 
                                                    $email, 
                                                    $dept_id, 
                                                    $tech_id, 
                                                    $en_date, 
                                                    $gen_username
                                                );


                                                
                                                if ($stmt->execute()) {
                                                    $conn->commit();
                                                    
                                                    $imported++;
                                                    $csv_rows[] = [$name, $roll, $gen_username, $gen_password, $cls, $sec, ($tech_name ?: 'General')];
                                                    $existing_rolls[strtolower($roll)] = true;
                                                } else {
                                                    throw new Exception("Student insert failed: " . $stmt->error);
                                                }
                                            } else {
                                                throw new Exception("User creation failed: " . ($userResult['message'] ?? 'Unknown'));
                                            }
                                        } catch (Exception $e) {
                                            safeRollback($conn);
                                            $errors++;
                                            if(empty($first_error_msg)) $first_error_msg = $e->getMessage();
                                        }
                                    } else {
                                        $errors++;
                                        if(empty($first_error_msg)) $first_error_msg = "Duplicate Roll Number: $roll";
                                    }
                                }
                                // Issue 13: Prevent DB lock exhaustion
                                if ($imported % 50 === 0) usleep(1000); 
                            }
                            // $conn->commit(); // Removed outer commit
                        } catch (Exception $e) {
                            $errors++; 
                            if(empty($first_error_msg)) $first_error_msg = $e->getMessage();
                        }
                        fclose($handle);
                        $stmt->close();
                        
                        $filename = $_FILES['csv_file']['name'] ?? 'unknown';
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "STUDENT_IMPORT", "Imported $imported students ($errors errors) from file: $filename");
                        
                        if (!empty($csv_rows)) {
                            // Use memory stream for robust CSV generation
                            $fp = fopen('php://temp', 'r+');
                            fputcsv($fp, ['Name', 'Roll No', 'Username', 'Password', 'Class', 'Section', 'Technology']);
                            foreach($csv_rows as $r) { 
                                // Secure CSV escaping (Issue #3) - Use 'true' to let fputcsv handle quoting
                                $line = array_map(function($v) { return sanitizeCSVValue($v, true); }, $r);
                                fputcsv($fp, $line); 
                            }
                            rewind($fp);
                            $auto_download_csv = stream_get_contents($fp);
                            fclose($fp);
                        }
                        
                        $message = "Import Complete: $imported students added. $errors duplicated/failed." . $limit_msg;
                        if (!empty($first_error_msg)) $message .= " (Error: " . htmlspecialchars($first_error_msg) . ")";
                        
                        $messageType = 'success';
                        if ($imported == 0 && $errors > 0) $messageType = 'warning';
                        if ($imported > 0 && !empty($limit_msg)) $messageType = 'warning';
                        
                    }
                }
                }
                }
            } else {
                $message = "Please upload a valid CSV file.";
                $messageType = 'error';
            }
        } elseif ($action === 'bulk_promote') {
            // Issue #6: Rate limiting
            $rateCheck = checkRateLimit('bulk_promote', 10, 60);
            if (!$rateCheck['allowed']) {
                $message = "Too many actions. Please wait " . $rateCheck['retry_after'] . "s.";
                $messageType = 'error';
            } else {
            $student_ids = isset($_POST['selected_students']) ? $_POST['selected_students'] : [];
            $promote_type = $_POST['promote_type'] ?? 'promote';
            $new_class = trim($_POST['promote_class'] ?? '');
            $new_section = trim($_POST['promote_section'] ?? '');
            $target_sess_id = !empty($_POST['target_session'] ?? '') ? intval($_POST['target_session']) : $institution['active_session_id'];
            
            if (count($student_ids) > MAX_BULK_IDS) {
                $message = "Action blocked: Too many students selected.";
                $messageType = 'error';
            } elseif (!empty($student_ids)) {
                $count = 0;
                $skipped = 0;
                $skipped_reasons = [];
                // Issue 7 & 11: Optimized Batched Query & Transaction
                $conn->begin_transaction();
                try {
                     // Batch fetch all students first
                    $s_ids_safe = array_map('intval', $student_ids);
                    if (empty($s_ids_safe)) throw new Exception("Invalid Student IDs");
                    
                    $in_ph = implode(',', array_fill(0, count($s_ids_safe), '?'));
                    $fetch_types = str_repeat('i', count($s_ids_safe)) . 'i'; 
                    $fetch_params = array_merge($s_ids_safe, [$institution_id]);
                    
                    $b_sql = "SELECT id, name, class_name, section, status FROM students WHERE id IN ($in_ph) AND institution_id = ?"; // nosemgrep
                    if ($is_restricted_role && $user_tech_id > 0) {
                        $b_sql .= " AND technology_id = ?";
                    }
                    $b_stmt = $conn->prepare($b_sql);
                    if ($is_restricted_role && $user_tech_id > 0) {
                        $fetch_params[] = $user_tech_id;
                        $fetch_types .= 'i';
                    }
                    $b_stmt->bind_param($fetch_types, ...$fetch_params);
                    $b_stmt->execute();
                    $b_res = $b_stmt->get_result();
                    $students_batch = [];
                    while ($row = $b_res->fetch_assoc()) {
                        $students_batch[$row['id']] = $row;
                    }
                    $b_stmt->close();

                    $processed_names = [];
                    foreach ($student_ids as $sid) {
                        $sid = intval($sid);
                        if (!isset($students_batch[$sid])) { $skipped++; continue; }
                        $curr = $students_batch[$sid];

                        // Issue 5 & 10: Status Skips Logic
                        if ($promote_type === 'graduate') {
                            if ($curr['status'] === 'graduated') { $skipped++; $skipped_reasons[] = "Already graduated"; continue; }
                            $upd = $conn->prepare("UPDATE students SET status = 'graduated' WHERE id = ? AND institution_id = ?");
                            $upd->bind_param("ii", $sid, $institution_id);
                            if ($upd->execute() && $upd->affected_rows > 0) {
                                $log = $conn->prepare("INSERT INTO student_promotion_history (institution_id, student_id, from_class, from_section, to_class, to_section, action_type) VALUES (?, ?, ?, ?, 'Graduated', 'Alumni', 'graduate')");
                                $log->bind_param("iiss", $institution_id, $sid, $curr['class_name'], $curr['section']);
                                $log->execute(); $log->close();
                                $processed_names[] = $curr['name'];
                                $count++;
                            } else { $skipped++; }
                            $upd->close();
                        } elseif ($promote_type === 'readmit') {
                            // Relaxed logic: Allow re-admission for any status (e.g. they took a break or were suspended)
                            if (empty($new_class)) { $skipped++; $skipped_reasons[] = "Target class missing"; continue; }
                            
                            $old_status = $curr['status'];
                            $upd = $conn->prepare("UPDATE students SET class_name = ?, section = ?, status = 'active', session_id = ? WHERE id = ? AND institution_id = ?");
                            $upd->bind_param("ssiii", $new_class, $new_section, $target_sess_id, $sid, $institution_id);
                            
                            if ($upd->execute()) {
                                $display_old_status = ucfirst($old_status);
                                if ($old_status === 'active') $display_old_status = "Prior Session";
                                
                                $log = $conn->prepare("INSERT INTO student_promotion_history (institution_id, student_id, from_class, from_section, to_class, to_section, action_type) VALUES (?, ?, ?, ?, ?, ?, 'readmit')");
                                $from_class = $display_old_status;
                                $log->bind_param("iissss", $institution_id, $sid, $from_class, $curr['section'], $new_class, $new_section);
                                $log->execute(); $log->close();
                                $processed_names[] = $curr['name'];
                                $count++;
                            } else { $skipped++; }
                            $upd->close();
                        } else {
                            if ($curr['status'] !== 'active') { $skipped++; $skipped_reasons[] = "Not active"; continue; }
                            if (empty($new_class)) { $skipped++; $skipped_reasons[] = "Target class missing"; continue; }
                            $upd = $conn->prepare("UPDATE students SET class_name = ?, section = ?, status = 'active', session_id = ? WHERE id = ? AND institution_id = ?");
                            $upd->bind_param("ssiii", $new_class, $new_section, $target_sess_id, $sid, $institution_id);
                            if ($upd->execute()) {
                                $log = $conn->prepare("INSERT INTO student_promotion_history (institution_id, student_id, from_class, from_section, to_class, to_section, action_type) VALUES (?, ?, ?, ?, ?, ?, 'promote')");
                                $log->bind_param("iissss", $institution_id, $sid, $curr['class_name'], $curr['section'], $new_class, $new_section);
                                $log->execute(); $log->close();
                                $processed_names[] = $curr['name'];
                                $count++;
                            } else { $skipped++; }
                            $upd->close();
                        }
                    }
                    $conn->commit();
                    
                    // Issue 10: Informative success messages
                    $message = "$count students processed successfully.";
                    if ($skipped > 0) {
                        $reasons = array_unique($skipped_reasons);
                        $message .= " ($skipped skipped: " . implode(', ', $reasons) . ")";
                    }
                    $messageType = ($count > 0) ? 'success' : 'warning';
                    
                    $student_summary = "";
                    if (!empty($processed_names)) {
                        $limit = 10;
                        $display_names = array_slice($processed_names, 0, $limit);
                        $student_summary = " | Students: " . implode(', ', $display_names);
                        if (count($processed_names) > $limit) {
                            $student_summary .= " ...and " . (count($processed_names) - $limit) . " more";
                        }
                    }

                    logAdminAction($conn, $institution_id, $_SESSION['email'], "BULK_PROMOTE", "Bulk promoted/readmitted $count students to Class: $new_class ($new_section)" . $student_summary);
                } catch (Exception $e) {
                    safeRollback($conn);
                    $message = "Error: " . $e->getMessage();
                    $messageType = 'error';
                }
            } else {
                $message = "No students selected.";
                $messageType = 'error';
            }
            } // End of rate check else block
        } elseif ($action === 'save_bulk_performance') {
            // Issue #6: Rate limiting
            $rateCheck = checkRateLimit('bulk_perf', 20, 60); // Higher limit for performance entry
            if (!$rateCheck['allowed']) {
                $message = "Too many requests. Please wait " . $rateCheck['retry_after'] . "s.";
                $messageType = 'error';
            } else {
            $subject_id = intval($_POST['subject_id'] ?? 0);
            $exam_date = $_POST['exam_date'] ?? date('Y-m-d');
            $scores = $_POST['scores'] ?? []; 
            
            if ($subject_id > 0 && !empty($scores)) {
                $count = 0;
                $exam_type = trim($_POST['exam_type'] ?? '');
                if (empty($exam_type)) $exam_type = 'Exam';
                
                $max_marks = 100;
                
                $ins_stmt = $conn->prepare("INSERT INTO performance (institution_id, student_id, subject_id, percentage, exam_date, exam_type, marks, max_marks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                
                $conn->begin_transaction();
                try {
                    // IDOR PROTECTION: Validate all student IDs belong to this institution
                    $s_ids = array_keys($scores);
                    $valid_sids = [];
                    if (!empty($s_ids)) {
                        $s_ids_safe = array_map('intval', $s_ids);
                        $in_ph = implode(',', array_fill(0, count($s_ids_safe), '?'));
                        $chk_sql = "SELECT id FROM students WHERE id IN ($in_ph) AND institution_id = ?";
                        if ($is_restricted_role && !empty($user_tech_ids)) {
                            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                            $chk_sql .= " AND technology_id IN ($tech_ph)";
                            $params = array_merge($params, $user_tech_ids);
                            $types .= str_repeat('i', count($user_tech_ids));
                        }
                        $chk_stmt->bind_param($types, ...$params);
                        $chk_stmt->execute();
                        $chk_res = $chk_stmt->get_result();
                        while($r = $chk_res->fetch_assoc()) $valid_sids[$r['id']] = true;
                        $chk_stmt->close();
                    }

                    foreach ($scores as $sid => $score) {
                        $sid = intval($sid);
                        if (!isset($valid_sids[$sid])) continue; // Skip unauthorized IDs

                        if ($score !== '' && is_numeric($score)) {
                            $marks = $score;
                            $ins_stmt->bind_param("iiidssdd", $institution_id, $sid, $subject_id, $score, $exam_date, $exam_type, $marks, $max_marks);
                            if ($ins_stmt->execute()) {
                                $count++;
                            }
                        }
                    }
                    $conn->commit();
                    $message = "Performance recorded for $count students.";
                    $messageType = 'success';

                    // Fetch subject name for log
                    $get_sub = $conn->prepare("SELECT subject_name FROM subjects WHERE id = ?");
                    $get_sub->bind_param("i", $subject_id);
                    $get_sub->execute();
                    $sub_name = $get_sub->get_result()->fetch_assoc()['subject_name'] ?? 'Unknown Subject';

                    logAdminAction($conn, $institution_id, $_SESSION['email'], "BULK_PERFORMANCE", "Recorded marks for $count students in Subject: $sub_name (ID: $subject_id)");
                } catch (Exception $e) {
                    safeRollback($conn);
                    $message = "Error saving performance data: " . $e->getMessage();
                    $messageType = 'error';
                }
                $ins_stmt->close();
            } else {
                $message = "Invalid data provided. Subject: $subject_id, Scores: " . count($scores);
                $messageType = 'error';
            }
            } // End rate limit else
        } elseif ($action === 'change_password') {
            // FIX #4: Rate limiting for password changes (Security Hardening)
            $rateCheck = checkRateLimit('password_change', 10, 60);
            if (!$rateCheck['allowed']) {
                $message = "Too many password change attempts. Please wait " . $rateCheck['retry_after'] . "s.";
                $messageType = 'error';
            } else {
            $student_id = intval($_POST['student_id'] ?? 0);
            $new_password = $_POST['new_password'] ?? '';
            
            if ($student_id > 0 && !empty($new_password)) {
                // Get student username to update users table
                $s_q_sql = "SELECT username FROM students WHERE id = ? AND institution_id = ?";
                if ($is_restricted_role && !empty($user_tech_ids)) {
                    $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                    $s_q_sql .= " AND technology_id IN ($tech_ph)";
                    $params = array_merge([$student_id, $institution_id], $user_tech_ids);
                    $types = "ii" . str_repeat('i', count($user_tech_ids));
                    $s_q = $conn->prepare($s_q_sql);
                    $s_q->bind_param($types, ...$params);
                } else {
                    $s_q = $conn->prepare($s_q_sql);
                    $s_q->bind_param("ii", $student_id, $institution_id);
                }
                $s_q->execute();
                $res = $s_q->get_result();
                if ($res->num_rows > 0) {
                    $stu = $res->fetch_assoc();
                    $username = $stu['username'];
                    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                    
                    // Update students table (clear legacy plain password)
                    $upd_s = $conn->prepare("UPDATE students SET plain_password = '' WHERE id = ? AND institution_id = ?");
                    $upd_s->bind_param("ii", $student_id, $institution_id);
                    $upd_s->execute();
                    $upd_s->close();
                    
                    // Sync with users table (Actual login source)
                    syncUserAccountInfo($conn, $institution_id, $username, '', [
                        'password' => $hashed
                    ]);
                    
                        // Fetch student name for log
                        $get_name = $conn->prepare("SELECT name FROM students WHERE id = ?");
                        $get_name->bind_param("i", $student_id);
                        $get_name->execute();
                        $s_name = $get_name->get_result()->fetch_assoc()['name'] ?? 'Unknown';

                        // Issue 18: Audit Log
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "STUDENT_PASSWORD_CHANGE", "Changed password for student: $s_name ($username)");
                    
                    $message = "Password updated successfully.";
                    $messageType = 'success';
                }
                $s_q->close();
            }
        } // Close Rate Limit Else for Password Change
        } elseif ($action === 'suspend_account') {
            // FIX #4: Rate limiting for status changes
            $rateCheck = checkRateLimit('suspend_action', 10, 60);
            if (!$rateCheck['allowed']) {
                $message = "Too many status changes. Please wait " . $rateCheck['retry_after'] . "s.";
                $messageType = 'error';
            } else {
            $student_id = intval($_POST['student_id'] ?? 0);
            $type = $_POST['suspension_type'] ?? 'suspend'; 
            $reason = ($type === 'suspend') ? trim($_POST['reason'] ?? 'Administrative Suspension') : NULL;

            if ($student_id > 0) {
                $new_status = ($type === 'suspend') ? 'suspended' : 'active';
                $is_blocked = ($new_status === 'suspended') ? 1 : 0;
                
                $conn->begin_transaction();
                try {
                    // Fetch username and roll_no
                    $s_q = $conn->prepare("SELECT name, username, roll_no FROM students WHERE id = ? AND institution_id = ?");
                    $s_q->bind_param("ii", $student_id, $institution_id);
                    $s_q->execute();
                    $stu = $s_q->get_result()->fetch_assoc();
                    $s_q->close();

                    if (!$stu) throw new Exception("Student not found.");

                    // 1. Update Student
                    $upd_s = $conn->prepare("UPDATE students SET status = ?, suspension_reason = ? WHERE id = ? AND institution_id = ?");
                    $upd_s->bind_param("ssii", $new_status, $reason, $student_id, $institution_id);
                    $upd_s->execute();
                    $upd_s->close();

                    // 2. Sync User (Issue 8 & 11: Optimized & Deduplicated)
                    syncUserAccountInfo($conn, $institution_id, $stu['username'], $stu['roll_no'], [
                        'blocked' => $is_blocked,
                        'suspension_reason' => ($is_blocked ? $reason : NULL)
                    ]);

                    $conn->commit();
                    $message = "Account " . ($is_blocked ? 'suspended' : 'activated') . " successfully.";
                    $messageType = 'success';
                    $reason_str = ($new_status === 'suspended' && !empty($reason)) ? " | Reason: $reason" : "";
                    logAdminAction($conn, $institution_id, $_SESSION['email'], "STUDENT_STATUS", "Student: " . ($stu['name'] ?? 'Unknown') . " (Roll: " . ($stu['roll_no'] ?? 'N/A') . ") (ID: $student_id), Status: $new_status" . $reason_str);
                } catch (Exception $e) {
                    safeRollback($conn);
                    $message = "Error: " . $e->getMessage();
                    $messageType = 'error';
                }
            }
        } 
    }
}
}

// Get all students for this institution
$students = [];
$class_filter = $_GET['class'] ?? '';
$section_filter = $_GET['section'] ?? '';
$status_filter = $_GET['status'] ?? 'active';
$technology_filter = !empty($_GET['technology']) ? intval($_GET['technology']) : '';
$search_roll = trim($_GET['search_roll'] ?? '');
$students_page = max(1, (int)($_GET['page'] ?? 1));
$students_limit = (int)($_GET['limit'] ?? 24);
if (!in_array($students_limit, [12, 24, 48, 96], true)) {
    $students_limit = 24;
}
$students_offset = ($students_page - 1) * $students_limit;

// Access Restriction: Override technology filter if restricted
if ($is_restricted_role && !empty($user_tech_ids)) {
    // If no specific tech is selected in filter, or selected tech is not assigned to user
    if (empty($technology_filter) || !in_array($technology_filter, $user_tech_ids)) {
        $technology_filter = ''; // Reset filter so the IN clause below handles all assigned techs
        $use_multi_tech = true;
    } else {
        $use_multi_tech = false; // Specific assigned tech selected
    }
} else {
    $use_multi_tech = false;
}

$where = " FROM students WHERE institution_id = ?";
$params = [$institution_id];
$types = 'i';

if ($institution['active_session_id'] != -1) {
    $where .= " AND session_id = ?";
    $params[] = $institution['active_session_id'];
    $types .= 'i';
}

// ... applies filters ...
if ($status_filter !== 'all') {
    $where .= " AND status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($class_filter)) {
    $where .= " AND class_name = ?";
    $params[] = $class_filter;
    $types .= 's';
}

if (!empty($section_filter)) {
    $where .= " AND section = ?";
    $params[] = $section_filter;
    $types .= 's';
}

if ($use_multi_tech) {
    $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
    $where .= " AND technology_id IN ($tech_ph)";
    $params = array_merge($params, $user_tech_ids);
    $types .= str_repeat('i', count($user_tech_ids));
} elseif (!empty($technology_filter)) {
    $where .= " AND technology_id = ?";
    $params[] = $technology_filter;
    $types .= 'i';
}

if (!empty($search_roll)) {
    $where .= " AND (roll_no LIKE ? OR name LIKE ? OR username LIKE ?)";
    $search_like = '%' . $search_roll . '%';
    array_push($params, $search_like, $search_like, $search_like);
    $types .= 'sss';
}

$count_query = "SELECT COUNT(*) AS total" . $where;
$count_stmt = $conn->prepare($count_query);
$count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$students_total = (int)($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
$count_stmt->close();
$students_total_pages = max(1, (int)ceil($students_total / $students_limit));
if ($students_page > $students_total_pages) {
    $students_page = $students_total_pages;
    $students_offset = ($students_page - 1) * $students_limit;
}

$query = "SELECT *" . $where . " ORDER BY class_name, section, roll_no LIMIT ? OFFSET ?";
$page_params = array_merge($params, [$students_limit, $students_offset]);
$page_types = $types . 'ii';
$stmt = $conn->prepare($query);
$stmt->bind_param($page_types, ...$page_params);
$stmt->execute();
$result = $stmt->get_result();

$students = [];
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}
$stmt->close();

// Get unique classes and sections for filters
$c_sql = "SELECT DISTINCT class_name FROM students WHERE status = 'active' AND institution_id = ? AND class_name != '' AND class_name IS NOT NULL";
$c_params = [$institution_id];
$c_types = "i";

if ($is_restricted_role && !empty($user_tech_ids)) {
    $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
    $c_sql .= " AND technology_id IN ($tech_ph)";
    $c_params = array_merge($c_params, $user_tech_ids);
    $c_types .= str_repeat('i', count($user_tech_ids));
}

if ($institution['active_session_id'] != -1) {
    $c_sql .= " AND session_id = ?";
    $c_params[] = $institution['active_session_id'];
    $c_types .= "i";
}
$c_sql .= " ORDER BY class_name";

$classes_stmt = $conn->prepare($c_sql);
if (!$classes_stmt) {
    error_log("CRITICAL ERROR: students.php - Prep fail (classes): " . $conn->error);
} else {
    $classes_stmt->bind_param($c_types, ...$c_params);
    if (!$classes_stmt->execute()) {
        error_log("CRITICAL ERROR: students.php - Exec fail (classes): " . $classes_stmt->error);
    }
    $classes_result = $classes_stmt->get_result();
    $classes = [];
    while ($row = $classes_result->fetch_assoc()) {
        $trimmed = trim($row['class_name'] ?? '');
        if ($trimmed !== '') {
            $classes[] = $trimmed;
        }
    }
    $classes_stmt->close();
}

$s_sql = "SELECT DISTINCT section FROM students WHERE status = 'active' AND institution_id = ? AND section IS NOT NULL AND section != ''";
$s_params = [$institution_id];
$s_types = "i";

if ($is_restricted_role && !empty($user_tech_ids)) {
    $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
    $s_sql .= " AND technology_id IN ($tech_ph)";
    $s_params = array_merge($s_params, $user_tech_ids);
    $s_types .= str_repeat('i', count($user_tech_ids));
}

if ($institution['active_session_id'] != -1) {
    $s_sql .= " AND session_id = ?";
    $s_params[] = $institution['active_session_id'];
    $s_types .= "i";
}
$s_sql .= " ORDER BY section";

$sections_stmt = $conn->prepare($s_sql);
$sections_stmt->bind_param($s_types, ...$s_params);
$sections_stmt->execute();
$sections_result = $sections_stmt->get_result();
$sections = [];
while ($row = $sections_result->fetch_assoc()) {
    $sections[] = $row['section'];
}
$sections_stmt->close();

// Get Subjects for Performance Modal
$subjects = [];
$sub_query = "SELECT * FROM subjects WHERE institution_id = ? ORDER BY subject_name";
$sub_stmt = $conn->prepare($sub_query);
$sub_stmt->bind_param("i", $institution_id);
if ($sub_stmt->execute()) {
    $sub_res = $sub_stmt->get_result();
    if ($sub_res) {
        while ($row = $sub_res->fetch_assoc()) $subjects[] = $row;
    }
}
$sub_stmt->close();

// Get all sessions for promotion dropdown
$sessions = [];
$sess_stmt = $conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
$sess_stmt->bind_param("i", $institution_id);
if ($sess_stmt->execute()) {
    $s_res = $sess_stmt->get_result();
    while ($r = $s_res->fetch_assoc()) {
        $sessions[] = $r;
    }
}
$sess_stmt->close();
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Management - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<?php endif; ?>.
<style nonce="<?php echo CSP_NONCE; ?>">
:root {
    --primary-color: #3b82f6;
    --accent-color: #fb923c;
}

h1, h2, h3, h4, h5, h6, p, span, a, b, i:not([class*="ti-"]):not([class*="fa-"]), button, input, select, textarea, label {
    font-family: 'Plus Jakarta Sans', sans-serif !important;
}

[class^="ti-"], [class*=" ti-"], .ti { font-family: 'tabler-icons' !important; }
[class^="fa-"], [class*=" fa-"], .fas, .far, .fab, .fa { font-family: 'Font Awesome 6 Free' !important; font-weight: 900 !important; }

.head-header {
    font-weight: 800;
    letter-spacing: -0.5px;
    color: #1e293b;
}

.glass-panel {
    background: rgba(255, 255, 255, 0.8) !important;
    backdrop-filter: blur(15px);
    -webkit-backdrop-filter: blur(15px);
    border: 1px solid rgba(255, 255, 255, 0.5);
    border-radius: 24px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05) !important;
    padding: 25px;

    transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.glass-panel:hover {
    box-shadow: 0 15px 40px rgba(0, 0, 0, 0.08);
}

.icon-shape {
    width: 60px;
    height: 60px;
    display: flex;
    align-items: center;

}

.glass-header {
    background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
    -webkit-text-fill-color: transparent;
    font-weight: 800;
}

.badge {
    font-weight: 500;
}
.is-hidden { display: none !important; }
.is-invisible { visibility: hidden !important; }
.student-photo-preview { width: 80px; height: 80px; object-fit: cover; }
.student-photo-btn { width: 28px; height: 28px; font-size: 10px; }
.restricted-hidden { display: none !important; }
.preview-table-wrap { max-height: 250px; }
.modal-overflow-hidden { overflow: hidden; }
.promote-active-success { --bs-btn-active-bg: #10b981; --bs-btn-active-border-color: #10b981; }
.btn-success-fixed { background-color: #10b981; border-color: #10b981; }
.bulk-perf-form { overflow-y: auto; max-height: 400px; }
.filter-min-sm { min-width: 100px; }
.filter-min-md { min-width: 120px; }
.checkbox-sm { width: 18px; height: 18px; }
.checkbox-md { width: 20px; height: 20px; }
.student-details-dialog { max-width: 100% !important; width: 100% !important; margin: 0 !important; height: 100% !important; }
.student-details-content { background: rgba(255, 255, 255, 0.98); }
.score-col { width: 100px; }
.global-score-input { width: 80px; }

/* Floating Bulk Toolbar */
#bulkFloatingToolbar {
    position: fixed;
    bottom: 30px;
    left: 50%;
    transform: translate(-50%, 150px);
    /* Initially hidden */
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(16px);
    border: 1px solid rgba(255, 255, 255, 0.5);
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
    border-radius: 50px;
    padding: 12px 24px;
    z-index: 1050;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    flex-wrap: nowrap;
    width: max-content;
    max-width: 90vw;
    transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    opacity: 0;
    pointer-events: none;
}

#bulkFloatingToolbar.active {
    transform: translate(-50%, 0);
    opacity: 1;
    pointer-events: all;
}

#bulkFloatingToolbar .btn {
    font-weight: 600;
    white-space: nowrap;
    transition: transform 0.2s;
    display: flex;
    align-items: center;
    gap: 6px;
}

#bulkFloatingToolbar .btn:hover {
    transform: translateY(-2px);
}

/* Mobile Optimization for Toolbar */
@media (max-width: 576px) {
    #bulkFloatingToolbar {
        bottom: 15px;
        padding: 8px;
        border-radius: 20px;
        width: 94vw;
        max-width: 94vw;
        left: 3vw;
        transform: translate(0, 150px);
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 6px;
        justify-items: stretch;
    }

    #bulkFloatingToolbar.active {
        transform: translate(0, 0);
    }

    #bulkFloatingToolbar .btn {
        padding: 6px 2px;
        font-size: 0.7rem;
        /* 11px */
        justify-content: center;
        width: 100%;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        height: 34px;
        letter-spacing: -0.2px;
    }

    #bulkFloatingToolbar .btn i {
        font-size: 0.8rem;
        margin-right: 4px;
    }
}

.student-card {
    background: #ffffff;
    border: 1px solid #eaecf0;
    border-radius: 16px;
    padding: 20px;
    transition: all 0.2s ease-in-out;
    position: relative;
    overflow: hidden;
    height: 100%;
    display: flex;
    flex-direction: column;
    box-shadow: 0 1px 3px rgba(16, 24, 40, 0.1), 0 1px 2px rgba(16, 24, 40, 0.06);
}

.student-card:hover {
    box-shadow: 0 12px 16px -4px rgba(16, 24, 40, 0.08), 0 4px 6px -2px rgba(16, 24, 40, 0.03);
    border-color: #d0d5dd;
    transform: translateY(-2px);
}

.avatar-placeholder {
    width: 54px;
    height: 54px;
    background: #f2f4f7;
    color: #667085;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
    margin-right: 16px;
    flex-shrink: 0;
    border: 1px solid #f9fafb;
}

.student-name {
    font-size: 1rem;
    font-weight: 600;
    color: #101828;
    letter-spacing: -0.01em;
    text-transform: capitalize;
    line-height: 1.4;
    margin-bottom: 4px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    padding-right: 30px;
}

/* Checkbox */
.card-checkbox {
    position: absolute;
    top: 20px;
    right: 20px;
    z-index: 5;
}

.student-checkbox {
    width: 18px;
    height: 18px;
    border-radius: 4px;
    border: 1px solid #d0d5dd;
    cursor: pointer;
    transition: all 0.2s;
}

.student-checkbox:checked {
    background-color: #2563eb;
    border-color: #2563eb;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3e%3cpath fill='none' stroke='%23fff' stroke-linecap='round' stroke-linejoin='round' stroke-width='3' d='m6 10 3 3 6-6'/%3e%3c/svg%3e");
}

/* Pro Badges - Caps & Small */
.badge-pro {
    font-size: 0.65rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    padding: 2px 8px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
}

.badge-pro-blue {
    background-color: #eff8ff;
    color: #175cd3;
    border: 1px solid #b2ddff;
}

.badge-pro-green {
    background-color: #ecfdf3;
    color: #027a48;
    border: 1px solid #a6f4c5;
}

.badge-pro-red {
    background-color: #fef3f2;
    color: #b42318;
    border: 1px solid #fecdca;
}

.badge-pro-gold {
    background-color: #fff9eb;
    color: #b45309;
    border: 1px solid #fde68a;
}

/* Unified Info Pill */
.info-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 10px;
    background: #f9fafb;
    border: 1px solid #eaecf0;
    border-radius: 6px;
    color: #344054;
    font-size: 0.65rem;
    font-weight: 500;
    max-width: 100%;
    flex-wrap: wrap;
}

.info-pill i {
    color: #98a2b3;
    font-size: 0.85em;
}

/* Metadata */
.meta-text {
    color: #667085;
    font-size: 0.75rem;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 6px;
}

/* Divider */
.card-divider {
    height: 1px;
    background: #f2f4f7;
    margin: 16px 0 12px;
    width: 100%;
}

/* Minimal Action Buttons */
.card-action-btn {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    border: 1px solid transparent;
    background: transparent;
    color: #98a2b3;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s ease;
    font-size: 0.85rem;
}

.card-action-btn:hover {
    color: var(--primary-color);
    background: #f9fafb;
    border-color: #eaecf0;
}

/* Actions Bar Clean */
.action-bar {
    position: sticky;
    top: 80px;
    z-index: 98;
    background: #ffffff;
    border-radius: 16px;
    border: 1px solid #eaecf0;
    padding: 12px 20px;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02), 0 2px 4px -1px rgba(0, 0, 0, 0.02);
    transition: all 0.3s ease;
}

/* Filter Pills */
.filter-select {
    background-color: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 8px 12px;
    font-size: 0.85rem;
    color: #64748b;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    outline: none;
    min-width: 140px;
}

.filter-select:hover,
.filter-select:focus {
    background-color: #ffffff;
    border-color: #cbd5e1;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
    color: #334155;
}

/* Search Box Refined */
.search-box {
    position: relative;
    min-width: 250px;
}

.search-icon {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 0.9rem;
    pointer-events: none;
}

.search-input {
    padding: 8px 36px 8px 36px;
    border-radius: 8px;
    border: none;
    background: #f8fafc;
    color: #334155 !important;
    font-size: 0.9rem;
    width: 100%;
    transition: all 0.2s;
}

.search-input:focus {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
    outline: none;
}

.clear-search-icon {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 0.9rem;
    cursor: pointer;
    display: none;
    z-index: 5;
    transition: color 0.2s;
}

.clear-search-icon:hover {
    color: #ef4444;
}

.search-input:not(:placeholder-shown) ~ .clear-search-icon {
    display: block;
}

/* Checkbox Custom */
.custom-checkbox-label {
    font-weight: 600;
    color: #475569;
    font-size: 0.95rem;
    cursor: pointer;
    user-select: none;
}

/* Professional Modal */
.modal-pro {
    max-width: 900px !important;
}

.modal-pro .modal-content {
    border: none;
    border-radius: 20px;
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
    overflow: hidden;
}

.modal-pro .modal-header {
    background-color: #ffffff;
    border-bottom: 1px solid #f1f5f9;
    padding: 20px 24px;
}

.modal-pro .modal-title {
    color: #1e293b;
    font-weight: 700;
    font-size: 1.25rem;
    letter-spacing: -0.01em;
}

.modal-pro .modal-body {
    padding: 24px;
    background-color: #ffffff;
}

.modal-pro .modal-footer {
    background-color: #f8fafc;
    border-top: 1px solid #f1f5f9;
    padding: 16px 24px;
}

.form-label-pro {
    font-size: 0.85rem;
    font-weight: 600;
    color: #475569;
    margin-bottom: 6px;
    display: block;
}

.form-control-pro {
    display: block;
    width: 100%;
    padding: 8px 14px;
    /* Optimized height */
    font-size: 0.95rem;
    line-height: 1.5;
    color: #1e293b;
    background-color: #fff;
    background-clip: padding-box;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
}

.form-control-pro:focus {
    color: #1e293b;
    background-color: #fff;
    border-color: #3b82f6;
    outline: 0;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

.form-control-pro::placeholder {
    color: #94a3b8;
}

.btn-modal-cancel {
    background-color: white;
    color: #64748b;
    border: 1px solid #e2e8f0;
    font-weight: 600;
    padding: 10px 20px;
    border-radius: 10px;
    transition: all 0.2s;
}

.btn-modal-cancel:hover {
    background-color: #f8fafc;
    color: #475569;
    border-color: #cbd5e1;
}

.btn-modal-save {
    background-color: #2563eb;
    /* Fixed visible blue */
    color: white;
    font-weight: 600;
    padding: 10px 24px;
    border-radius: 10px;
    border: none;
    box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.2);
    transition: all 0.2s;
}

.btn-modal-save:hover {
    background-color: #1d4ed8;
    transform: translateY(-1px);
    box-shadow: 0 6px 10px -2px rgba(37, 99, 235, 0.3);
}

.btn-modal-danger {
    background-color: #ef4444;
    color: white;
    font-weight: 600;
    padding: 10px 24px;
    border-radius: 10px;
    border: none;
    box-shadow: 0 4px 6px -1px rgba(239, 68, 68, 0.2);
    transition: all 0.2s;
}

.btn-modal-danger:hover {
    background-color: #dc2626;
    transform: translateY(-1px);
    box-shadow: 0 6px 10px -2px rgba(239, 68, 68, 0.3);
}

.btn-modal-success {
    background-color: #22c55e;
    color: white;
    font-weight: 600;
    padding: 10px 24px;
    border-radius: 10px;
    border: none;
    box-shadow: 0 4px 6px -1px rgba(34, 197, 94, 0.2);
    transition: all 0.2s;
}

.btn-modal-success:hover {
    background-color: #16a34a;
    transform: translateY(-1px);
    box-shadow: 0 6px 10px -2px rgba(34, 197, 94, 0.3);
}

/* Header Buttons */
.btn-header-outline {
    background-color: white;
    color: #2563eb;
    border: 1px solid #2563eb;
    font-weight: 600;
    padding: 8px 24px;
    border-radius: 50px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
}

.btn-header-outline:hover {
    background-color: #eff6ff;
    color: #1d4ed8;
    border-color: #1d4ed8;
    transform: translateY(-1px);
}

.btn-header-primary {
    background-color: #2563eb;
    color: white;
    border: 1px solid #2563eb;
    font-weight: 600;
    padding: 8px 24px;
    border-radius: 50px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.2);
}

.btn-header-primary:hover {
    background-color: #1d4ed8;
    border-color: #1d4ed8;
    transform: translateY(-1px);
    box-shadow: 0 6px 10px -2px rgba(37, 99, 235, 0.3);
}

.student-action-modal {
    --modal-accent: #2563eb;
}

.student-action-modal .modal-dialog {
    max-width: 560px;
}

.student-action-modal .modal-content {
    border: 0;
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 24px 60px rgba(15, 23, 42, 0.24);
}

.student-action-modal .modal-header {
    padding: 18px 22px 14px;
    border-bottom: 1px solid #eef2f7;
}

.student-action-modal .modal-title {
    color: #0f172a;
    font-size: 1.05rem;
    font-weight: 800;
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0;
}

.student-action-modal .modal-title i {
    color: var(--modal-accent);
}

.student-action-modal .modal-body {
    padding: 20px 22px;
}

.student-action-modal .modal-footer {
    padding: 14px 22px 18px;
    border-top: 1px solid #eef2f7;
}

.student-modal-summary {
    color: #172033;
    font-size: 1rem;
    line-height: 1.45;
    margin-bottom: 14px;
}

.student-modal-note {
    background: #f8fafc;
    border: 1px solid #eef2f7;
    border-radius: 14px;
    padding: 14px 16px;
}

.student-modal-note .note-row {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    color: #64748b;
    font-size: 0.86rem;
    line-height: 1.4;
}

.student-modal-note .note-row + .note-row {
    margin-top: 8px;
}

.student-modal-note i {
    color: #22c55e;
    margin-top: 2px;
}

.student-option-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 14px 16px;
}

.student-action-modal .form-control,
.student-action-modal .form-select {
    min-height: 44px;
}

.student-action-modal .form-text {
    margin-top: 6px;
}

.student-action-modal .btn-pill-strong {
    min-height: 44px;
    border-radius: 999px;
    font-weight: 800;
}

#promoteModal.student-action-modal {
    --modal-accent: #10b981;
}

#promoteModal .modal-dialog {
    max-width: 540px;
}

.promotion-mode-group {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 10px;
}

.promotion-mode-group label {
    min-height: 44px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

@media (max-width: 575.98px) {
    .student-action-modal .modal-dialog {
        margin: 12px;
    }

    .student-action-modal .modal-footer {
        flex-direction: column-reverse;
    }

    .student-action-modal .modal-footer .btn {
        width: 100%;
    }

    .promotion-mode-group {
        grid-template-columns: 1fr;
    }
}

/* Lasso/Marquee Selection */
.selection-marquee {
    position: absolute;
    left: 0;
    top: 0;
    width: 0;
    height: 0;
    border: 1.5px solid #2563eb;
    background: rgba(37, 99, 235, 0.15);
    z-index: 10000;
    pointer-events: none;
    border-radius: 4px;
    box-shadow: 0 0 10px rgba(37, 99, 235, 0.1);
}

.student-card.selected {
    border-color: #2563eb !important;
    background-color: #f0f7ff !important;
    box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1), 0 12px 16px -4px rgba(16, 24, 40, 0.08) !important;
    transform: scale(1.01);
}

/* Prevent Text Selection during drag */
.noselect {
    user-select: none;
    -webkit-user-select: none;
}

.student-avatar-wrap {
    width: 58px;
    height: 58px;
    border-radius: 14px;
    overflow: hidden;
    background: #f8fafc;
    border: 2px solid #ffffff;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
    transition: transform 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
}

.student-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.x-small {
    font-size: 0.65rem;
}
</style>
<?php if (!$isAjax): ?>
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>


        <!-- Floating Add Button -->
    <?php if (!$isOverLimit): ?>
    <button class="floating-add-btn" type="button" data-bs-toggle="collapse" data-bs-target="#addStudentCollapse" aria-expanded="false" title="Add New Student">
        <i class="fas fa-plus"></i>
    </button>
    <?php endif; ?>

    <div class="container mb-5">
        
        <?php if ($isOverLimit): ?>
        <!-- Soft Lock Warning -->
        <div class="alert alert-warning border-0 shadow-sm rounded-4 mb-4 d-flex align-items-center" role="alert">
            <div class="fs-1 me-3 text-warning">
                <i class="fas fa-lock"></i>
            </div>
            <div>
                <h5 class="alert-heading fw-bold mb-1"><i class="fas fa-exclamation-triangle me-2"></i>Plan Limit Reached</h5>
                <p class="mb-0">
                    You have <strong><?php echo $limitCheck['current']; ?></strong> / <strong><?php echo $limitCheck['limit']; ?></strong> students. 
                    Your data is safe, but you cannot add new students until you upgrade your plan or remove existing students.
                </p>
                <a href="./plan_upgrade.php" class="btn btn-warning btn-sm rounded-pill fw-bold mt-2">Upgrade Now</a>
            </div>
        </div>
        <?php endif; ?>

        <!-- Header & Stats -->
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center mb-4 gap-3">
            <div>
                <h2 class="head-header"><i class="fas fa-users text-primary"></i> Students</h2>
                <p class="text-secondary mb-0">
                    Manage your institution's student records 
                </p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" id="exportBtn" class="btn-header-outline flex-grow-1 flex-md-grow-0 justify-content-center">
                    <i class="fas fa-file-export"></i> Export
                </button>
                <?php if (!$isOverLimit): ?>
                <button type="button" class="btn-header-primary flex-grow-1 flex-md-grow-0 justify-content-center" data-bs-toggle="modal" data-bs-target="#importModal">
                    <i class="fas fa-file-import"></i> Import
                </button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($is_suspended): ?>
            <div class="alert alert-danger shadow-sm border-0 rounded-3" role="alert">
                <div class="d-flex align-items-center">
                    <i class="fas fa-ban fa-2x me-3"></i>
                    <div>
                        <h5 class="alert-heading fw-bold">Account Suspended</h5>
                        <p class="mb-0"><?php echo $suspension_message; ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($message): ?>
            <script nonce="<?php echo CSP_NONCE; ?>">
                (function() {
                    const msg = <?php echo json_encode($message); ?>;
                    const type = '<?php echo $messageType === 'success' ? 'success' : 'error'; ?>';
                    
                    const triggerToast = () => {
                        if (typeof showToast === 'function') {
                            showToast(msg, type);
                        } else {
                            // Fallback silent log
                            console.warn("Toast system missing: " + msg);
                        }
                    };

                    if (document.readyState === 'complete') {
                        triggerToast();
                    } else {
                        window.addEventListener('load', triggerToast);
                    }
                })();
            </script>
        <?php endif; ?>
        
        <?php if (!empty($auto_download_csv)): ?>
            <script nonce="<?php echo CSP_NONCE; ?>">
                (function() {
                     const csvContent = <?php echo json_encode($auto_download_csv); ?>;
                     const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
                     const url = URL.createObjectURL(blob);
                     const link = document.createElement("a");
                     link.setAttribute("href", url);
                     link.setAttribute("download", "Imported_Credentials_<?php echo date('Y-m-d'); ?>.csv");
                     document.body.appendChild(link);
                     link.click();
                     document.body.removeChild(link);
                })();
            </script>
        <?php endif; ?>

        <!-- Collapsible Add Form -->
        <div class="collapse mb-4" id="addStudentCollapse">
            <div class="glass-panel border-primary border-opacity-25">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="text-primary fw-bold"><i class="fas fa-user-plus me-2"></i>New Registration</h5>
                    <button type="button" class="btn-close" data-bs-toggle="collapse" data-bs-target="#addStudentCollapse"></button>
                </div>
                <form method="POST" id="addStudentForm" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="add_student">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="row g-3">
                        <div class="col-12 col-md-4 d-flex align-items-center mb-3">
                            <div class="position-relative me-3">
                                <img id="add_img_preview" src="assets/img/student_default.png" class="rounded-circle border shadow-sm student-photo-preview">
                                <label for="add_image_input" class="btn btn-xs btn-primary position-absolute bottom-0 end-0 rounded-circle p-1 student-photo-btn">
                                    <i class="fas fa-camera"></i>
                                </label>
                            </div>
                            <div class="flex-grow-1">
                                <label class="form-label small text-muted fw-bold">Student Photograph</label>
                                <input type="file" name="student_image" id="add_image_input" class="form-control form-control-sm rounded-pill" accept="image/*">
                                <div class="form-text x-small">Professional JPG/PNG up to 2MB</div>
                            </div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label class="form-label small text-muted fw-bold">Registration / Roll No</label>
                            <input type="text" class="form-control rounded-pill" name="roll_no" required placeholder="e.g. 202604">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label small text-muted fw-bold">Student Full Name</label>
                            <input type="text" class="form-control rounded-pill" name="name" required placeholder="John Doe">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label small text-muted fw-bold">Father Name</label>
                            <input type="text" class="form-control rounded-pill" name="father_name">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label small text-muted fw-bold">Class</label>
                            <input type="text" class="form-control rounded-pill" name="class_name" placeholder="e.g. 10th" list="classList">
                            <datalist id="classList">
                                <?php foreach ($classes as $c) echo "<option value='$c'>"; ?>
                            </datalist>
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label small text-muted fw-bold">Section</label>
                            <input type="text" class="form-control rounded-pill" name="section" placeholder="e.g. A" list="sectionList">
                            <datalist id="sectionList">
                                <?php foreach ($sections as $s) echo "<option value='$s'>"; ?>
                            </datalist>
                        </div>
                        <div class="col-12 col-sm-6 col-md-3<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>">
                            <label class="form-label small text-muted fw-bold">Department</label>
                            <select class="form-select rounded-pill" name="department_id" id="add_department_id" <?php if ($is_restricted_role) echo 'disabled'; ?>>
                                <option value="">-- Select Department --</option>
                                <?php foreach ($all_departments as $dept): ?>
                                    <option value="<?php echo (int)$dept['id']; ?>" <?php if ($is_restricted_role && isset($_SESSION['department_id']) && (int)$_SESSION['department_id'] === (int)$dept['id']) echo 'selected'; ?>><?php echo htmlspecialchars($dept['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6 col-md-3<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>">
                            <label class="form-label small text-muted fw-bold">Technology / Program</label>
                            <select class="form-select rounded-pill" name="technology_id" id="add_technology_id" <?php if ($is_restricted_role) echo 'disabled'; ?>>
                                <option value="">-- Select Technology --</option>
                                <?php foreach ($all_technologies as $tech): ?>
                                    <option value="<?php echo $tech['id']; ?>" data-dept="<?php echo $tech['dept_id']; ?>" <?php if ($is_restricted_role && $user_tech_id == $tech['id']) echo 'selected'; ?>><?php echo htmlspecialchars($tech['tech_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($is_restricted_role): ?>
                            <input type="hidden" name="department_id" value="<?php echo htmlspecialchars($_SESSION['department_id'] ?? ''); ?>">
                            <input type="hidden" name="technology_id" value="<?php echo htmlspecialchars($user_tech_id); ?>">
                        <?php endif; ?>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label small text-muted fw-bold">Assigned Fee Plan</label>
                            <select class="form-select rounded-pill border-primary" name="fee_plan_id">
                                <option value="">-- No Plan Assigned --</option>
                                <?php foreach ($all_fee_plans as $plan): ?>
                                    <option value="<?php echo $plan['id']; ?>"><?php echo htmlspecialchars($plan['name']); ?> (<?php echo ucfirst($plan['plan_type']); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label small text-muted fw-bold">Email</label>
                            <input type="email" class="form-control rounded-pill" name="email">
                        </div>
                        <div class="col-12 col-sm-6 col-md-4">
                            <label class="form-label small text-muted fw-bold">Student Phone</label>
                            <input type="tel" class="form-control rounded-pill phone-input" name="phone" id="add_phone">
                        </div>
                        <div class="col-12 col-sm-6 col-md-4">
                            <label class="form-label small text-muted fw-bold">Parent Phone</label>
                            <input type="tel" class="form-control rounded-pill phone-input" name="parent_phone" id="add_parent_phone" placeholder="Twilio Alert Number">
                        </div>
                        
                        <!-- New Fields -->
                        <div class="col-12 col-sm-4 col-md-2">
                             <label class="form-label small text-muted fw-bold">Gender</label>
                             <select class="form-select rounded-pill" name="gender">
                                 <option value="">Select...</option>
                                 <option value="Male">Male</option>
                                 <option value="Female">Female</option>
                                 <option value="Other">Other</option>
                             </select>
                        </div>
                        <div class="col-12 col-sm-4 col-md-3">
                             <label class="form-label small text-muted fw-bold">Date of Birth</label>
                             <input type="date" class="form-control rounded-pill" name="dob">
                        </div>
                        <div class="col-12 col-sm-4 col-md-3">
                             <label class="form-label small text-muted fw-bold">CNIC / ID Card</label>
                             <input type="text" class="form-control rounded-pill" name="cnic" placeholder="00000-0000000-0">
                        </div>
                        <div class="col-12 col-md-4">
                             <label class="form-label small text-muted fw-bold">Residential Address</label>
                             <input type="text" class="form-control rounded-pill" name="address" placeholder="Main St, City...">
                        </div>

                        <div class="col-12 col-sm-6 col-md-3"> <!-- Adjusted width for date -->
                            <label class="form-label small text-muted fw-bold">Enrollment Date</label>
                            <input type="date" class="form-control rounded-pill" name="enrollment_date" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="col-12 mt-4 d-flex justify-content-end">
                            <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm w-100 w-sm-auto">
                                <i class="fas fa-save me-2"></i>Save Student
                            </button>
                        </div>

                    </div>
                </form>
            </div>
        </div>

        <!-- Import Modal -->
        <div class="modal fade" id="importModal" tabindex="-1">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold text-primary">Import Students</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="small text-muted">
                                <i class="fas fa-info-circle me-1"></i> Ensure your CSV matches the format below.
                            </div>
                            <button type="button" id="downloadTemplateBtn" class="btn btn-sm btn-outline-primary rounded-pill">
                                <i class="fas fa-download me-1"></i> Download Template
                            </button>
                        </div>
                        
                        <div class="alert alert-light border small text-muted mb-3">
                            <strong>Expected Columns:</strong> Roll No, Name, Father Name, Gender, DOB, Address, CNIC, Phone, Parent Phone, Class, Section, Email, Technology, Department, Enrollment Date
                        </div>

                        
                        <form method="POST" enctype="multipart/form-data" id="importStudentForm">
                            <input type="hidden" name="action" value="import_csv">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                            
                            <div class="mb-4">
                                <div class="drop-zone border-2 border-dashed border-primary rounded-4 p-5 text-center bg-light" id="dropZone">
                                    <input type="file" id="csvFileInput" name="csv_file" class="d-none" accept=".csv">
                                    <div id="dropZoneContent">
                                        <i class="fas fa-file-csv fa-3x text-primary mb-3"></i>
                                        <h6 class="fw-bold text-dark">Click to upload CSV</h6>
                                        <p class="text-muted small mb-0">or drag and drop file here</p>
                                    </div>
                                    <div id="fileInfo" class="d-none">
                                        <i class="fas fa-file-check fa-3x text-success mb-3"></i>
                                        <h6 class="fw-bold text-dark" id="fileName">filename.csv</h6>
                                        <p class="text-success small mb-0" id="fileStatus">Ready to preview</p>
                                        <button type="button" id="resetImportBtn" class="btn btn-sm btn-outline-danger rounded-pill mt-3">Remove</button>
                                    </div>
                                </div>
                            </div>

                            <!-- Preview Section -->
                            <div id="csvPreviewContainer" class="d-none">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h6 class="fw-bold m-0 text-secondary">Data Preview <span id="previewCount" class="badge bg-light text-dark border ms-2"></span></h6>
                                    <div id="validationStatus"></div>
                                </div>
                                <div class="table-responsive border rounded-3 mb-3 preview-table-wrap">
                                    <table class="table table-sm table-striped mb-0 small" id="previewTable">
                                        <thead class="bg-light sticky-top"></thead>
                                        <tbody></tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary rounded-pill py-2" id="btnImport" disabled>
                                    <i class="fas fa-file-import me-2"></i>Upload & Import
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Promote Modal -->
        <div class="modal fade student-action-modal" id="promoteModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                             <h5 class="modal-title"><i class="fas fa-level-up-alt"></i>Advanced Promotion</h5>
                             <button type="button" id="btnPromotionHistory" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-bold ms-sm-2">
                                 <i class="fas fa-history me-1"></i> Logs
                             </button>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <form method="POST" id="promoteForm">
                            <input type="hidden" name="action" value="bulk_promote">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                            <!-- Selected IDs will be injected here via JS -->
                            <div id="promoteIdsContainer"></div>

                            <!-- Action Type Toggle -->
                            <div class="mb-4">
                                <label class="form-label small text-muted fw-bold mb-2">Action Type</label>
                                <div class="promotion-mode-group" role="group" id="actionTypeContainer">
                                    <input type="radio" class="btn-check" name="promote_type" id="typePromote" value="promote" checked>
                                    <label class="btn btn-outline-success flex-fill rounded-pill border-0 shadow-sm fw-bold py-2 promote-active-success" for="typePromote">
                                        Promote to Class
                                    </label>

                                    <input type="radio" class="btn-check" name="promote_type" id="typeGraduate" value="graduate">
                                    <label class="btn btn-outline-primary flex-fill rounded-pill border shadow-sm fw-bold py-2" for="typeGraduate">
                                        Mark as Alumni
                                    </label>
                                    
                                    <input type="radio" class="btn-check" name="promote_type" id="typeReadmit" value="readmit">
                                    <label class="btn btn-outline-warning flex-fill rounded-pill border shadow-sm fw-bold py-2" for="typeReadmit">
                                        Re-Admit
                                    </label>
                                </div>
                            </div>

                            <!-- Promote Fields -->
                            <div id="promoteFields">
                                <div class="row g-3 mb-3">
                                    <div class="col-6">
                                        <label class="form-label small text-muted fw-bold">Target Class</label>
                                        <select class="form-select rounded-pill border-light bg-light py-2" name="promote_class" id="promoteClassInput">
                                            <option value="">-- Choose Class --</option>
                                            <?php foreach ($classes as $c) echo "<option value='$c'>$c</option>"; ?>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small text-muted fw-bold">Target Section</label>
                                        <select class="form-select rounded-pill border-light bg-light py-2" name="promote_section">
                                            <option value="">No Section</option>
                                            <?php foreach ($sections as $s) echo "<option value='$s'>$s</option>"; ?>
                                            <option value="A">Section A</option>
                                            <option value="B">Section B</option>
                                            <option value="C">Section C</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small text-muted fw-bold">Target Session <span class="badge bg-soft-info text-info border-0 ms-1 small">Vital</span></label>
                                    <select class="form-select rounded-pill border-light bg-light py-2" name="target_session" required>
                                        <?php if ($institution['active_session_id'] == -1): ?>
                                            <option value="-1">All Time (Default)</option>
                                        <?php else: ?>
                                            <option value="<?php echo $institution['active_session_id']; ?>">Keep Current Session (<?php echo htmlspecialchars($institution['active_session'] ?? 'Active'); ?>)</option>
                                        <?php endif; ?>
                                        <optgroup label="Move to Specific Session">
                                            <?php foreach ($sessions as $sess): ?>
                                                <?php if($sess['id'] != $institution['active_session_id']): ?>
                                                    <option value="<?php echo $sess['id']; ?>">
                                                        <?php echo htmlspecialchars($sess['name']); ?>
                                                    </option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    </select>
                                    <div class="form-text small text-muted"><i class="fas fa-info-circle me-1"></i> Promotion usually involves moving to the <strong>next</strong> session.</div>
                                </div>
                            </div>
                            
                            <!-- Graduate Alert -->
                            <div class="alert alert-light border small text-muted d-none mt-3 rounded-3" id="graduateAlert">
                                <i class="fas fa-info-circle me-1 text-primary"></i> Students will be moved to <strong>Alumni</strong> list.
                            </div>

                            <!-- Submit Button -->
                            <div class="d-grid mt-4">
                                <button type="submit" class="btn btn-success btn-pill-strong shadow-sm btn-success-fixed">
                                    Confirm Action
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Promotion History Modal -->
        <div class="modal fade" id="promotionHistoryModal" tabindex="-1">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold text-dark"><i class="fas fa-history me-2"></i>Promotion Logs</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div id="promHistoryContent" class="text-center py-4">
                            <div class="spinner-border text-primary" role="status"></div>
                            <p class="mt-2 text-muted">Loading history...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bulk Performance Modal -->
        <div class="modal fade" id="bulkPerformanceModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content border-0 shadow h-100">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold text-info">Multi-Student Marks Entry</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body d-flex flex-column">
                        <div class="row g-2 mb-3" id="perfFilterRow">
                            <div class="col-md-3" id="perfSubjectCol">
                                <label class="form-label small fw-bold">Select Subject</label>
                                <select id="perfSubject" class="form-select form-select-sm rounded-pill">
                                    <option value="">Choose Subject...</option>
                                    <?php foreach ($subjects as $s) echo "<option value='{$s['id']}'>{$s['subject_name']}</option>"; ?>
                                </select>
                            </div>
                             <div class="col-md-3" id="perfClassCol">
                                 <label class="form-label small fw-bold">Filter Class</label>
                                 <select id="perfClass" class="form-select form-select-sm rounded-pill">
                                    <option value="">Select Class...</option>
                                    <?php foreach ($classes as $c) echo "<option value='$c'>$c</option>"; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Exam Type</label>
                                <input type="text" id="perfExamType" class="form-control form-control-sm rounded-pill" list="examTypeList" placeholder="e.g. Midterm">
                                <datalist id="examTypeList">
                                    <option value="Exam">
                                    <option value="Midterm">
                                    <option value="Final Exam">
                                    <option value="Quiz">
                                    <option value="Weekly Test">
                                </datalist>
                            </div>
                            <div class="col-md-3" id="perfDateCol">
                                <label class="form-label small fw-bold">Exam Date</label>
                                <input type="date" id="perfDate" class="form-control form-control-sm rounded-pill" value="<?php echo date('Y-m-d'); ?>">
                            </div>
                        </div>

                        <form method="POST" id="bulkPerfForm" class="flex-grow-1 bulk-perf-form">
                             <input type="hidden" name="action" value="save_bulk_performance">
                             <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                             <input type="hidden" name="subject_id" id="hiddenSubjectId">
                             <input type="hidden" name="exam_date" id="hiddenExamDate">
                             <input type="hidden" name="exam_type" id="hiddenExamType">
                             
                             <div id="perfStudentsContainer" class="p-2">
                                 <p class="text-muted text-center small mt-4">Select a class to load students.</p>
                             </div>
                        </form>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                         <button type="button" id="btnSubmitBulkPerf" class="btn btn-primary rounded-pill w-100">Save Performance Data</button>
                    </div>
                </div>
            </div>
        </div>


        <!-- Action Bar & Filters -->
        <form id="bulkForm" method="POST">
        <div class="action-bar mb-4">
                <input type="hidden" name="action" value="bulk_delete">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                
                <div class="row g-2 align-items-center">
                    
                    <!-- Search (Mobile: 1st, Desktop: Last) -->
                    <div class="col-12 col-lg-3 order-1 order-lg-3 ms-lg-auto">
                        <div class="search-box w-100">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" id="liveSearch" class="search-input" placeholder="Search name or roll no..." value="<?php echo htmlspecialchars($search_roll, ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-times-circle clear-search-icon" id="clearSearchIcon" title="Clear search"></i>
                        </div>
                    </div>

                    <!-- Filters (Mobile: 2nd, Desktop: Middle) -->
                    <div class="col-12 col-lg-auto order-2 order-lg-2">
                        <div class="row g-2">
                             <!-- Class -->
                             <div class="col-6 col-md-auto">
                                <select id="classFilter" class="filter-select w-100 filter-min-sm">
                                    <option value="">All Classes</option>
                                    <?php foreach ($classes as $class): ?>
                                        <option value="<?php echo htmlspecialchars($class); ?>" <?php echo $class_filter === $class ? 'selected' : ''; ?>>
                                            Class <?php echo htmlspecialchars($class); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                             </div>
                             <!-- Section -->
                             <div class="col-6 col-md-auto">
                                <select id="sectionFilter" class="filter-select w-100 filter-min-sm">
                                    <option value="">All Sections</option>
                                    <?php foreach ($sections as $section): ?>
                                        <option value="<?php echo htmlspecialchars($section); ?>" <?php echo $section_filter === $section ? 'selected' : ''; ?>>
                                            Sec <?php echo htmlspecialchars($section); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                             </div>
                             <!-- Status -->
                             <div class="col-6 col-md-auto">
                                 <select id="statusFilter" class="filter-select w-100 filter-min-sm">
                                     <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                                     <option value="suspended" <?php echo $status_filter === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                                     <option value="graduated" <?php echo $status_filter === 'graduated' ? 'selected' : ''; ?>>Graduated</option>
                                     <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Students</option>
                                 </select>
                             </div>
                             <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
                             <!-- Technology -->
                             <div class="col-6 col-md-auto">
                                 <select id="techFilter" class="filter-select w-100 filter-min-md">
                                     <option value=""><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Technologies'; ?></option>
                                     <?php foreach ($all_technologies as $tech): 
                                         // If restricted, only show their assigned technologies
                                         if ($is_restricted_role && !in_array($tech['id'], $user_tech_ids)) continue;
                                     ?>
                                         <option value="<?php echo $tech['id']; ?>" <?php echo (string)$technology_filter === (string)$tech['id'] ? 'selected' : ''; ?>>
                                             <?php echo htmlspecialchars($tech['tech_name']); ?>
                                         </option>
                                     <?php endforeach; ?>
                                 </select>
                             </div>
                             <?php endif; ?>
                             <div class="col-6 col-md-auto">
                                 <select id="studentLimitFilter" class="filter-select w-100 filter-min-sm">
                                     <?php foreach ([12, 24, 48, 96] as $limitOption): ?>
                                         <option value="<?php echo $limitOption; ?>" <?php echo $students_limit === $limitOption ? 'selected' : ''; ?>>
                                             <?php echo $limitOption; ?> / page
                                         </option>
                                     <?php endforeach; ?>
                                 </select>
                             </div>
                             <!-- Select All (Mobile: Inline with Status) -->
                             <div class="col-6 d-md-none d-flex align-items-center justify-content-center bg-light rounded border px-2">
                                <div class="form-check d-flex align-items-center gap-2 m-0 p-0">
                                    <input class="form-check-input student-checkbox m-0 checkbox-sm" type="checkbox" id="selectAllMobile">
                                    <label class="custom-checkbox-label small ms-1 mb-0" for="selectAllMobile">Select All</label>
                                </div>
                             </div>
                        </div>
                    </div>

                    <!-- Select All (Desktop: 1st) -->
                    <div class="col-auto d-none d-md-flex align-items-center order-3 order-lg-1">
                        <div class="form-check d-flex align-items-center gap-2 m-0 p-0">
                            <input class="form-check-input student-checkbox m-0 checkbox-md" type="checkbox" id="selectAll">
                            <label class="custom-checkbox-label ms-2" for="selectAll">Select All</label>
                        </div>
                    </div>
                </div>
        </div>

        <!-- Students Grid -->
        <?php if (empty($students)): ?>
            <div class="text-center py-5 glass-panel">
                <div class="opacity-25 mb-3">
                    <i class="fas fa-user-graduate fa-4x"></i>
                </div>
                <h4 class="text-muted">No students found</h4>
                <p class="text-secondary">Get started by adding a new student.</p>
                <button class="btn btn-primary rounded-pill mt-2" type="button" data-bs-toggle="collapse" data-bs-target="#addStudentCollapse">
                    <i class="fas fa-plus me-2"></i>Add Student
                </button>
            </div>
        <?php else: ?>
            <div class="row g-3" id="studentsGrid">
                <?php foreach ($students as $student): ?>
                    <div class="col-md-6 col-lg-4 student-item" data-name="<?php echo strtolower($student['name']); ?>" data-roll="<?php echo strtolower($student['roll_no']); ?>">
                        <div class="student-card">
                            <div class="form-check card-checkbox">
                                <input class="form-check-input student-checkbox" type="checkbox" name="selected_students[]" value="<?php echo $student['id']; ?>">
                            </div>
                            
                            <div class="d-flex align-items-start">
                                <div class="student-avatar-wrap flex-shrink-0 me-3 position-relative">
                                    <?php 
                                        $img_p = (!empty($student['student_image']) && $student['student_image'] !== 'placeholder.png' && file_exists('../registration-portal/uploads/' . $student['student_image'])) 
                                            ? "api/view_attachment.php?file=" . urlencode($student['student_image']) 
                                            : "assets/img/student_default.png";
                                    ?>
                                    <img src="<?php echo $img_p; ?>" class="student-avatar-img shadow-sm" alt="Student">
                                </div>
                                <div class="flex-grow-1 overflow-hidden">
                                    
                                    <h6 class="student-name text-truncate" title="<?php echo htmlspecialchars(ucwords(strtolower($student['name'])), ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars(ucwords(strtolower($student['name'])), ENT_QUOTES, 'UTF-8'); ?>
                                    </h6>
                                    
                                    <!-- Badges Row -->
                                    <div class="d-flex align-items-center gap-2 mb-3">
                                        <span class="badge-pro badge-pro-blue">
                                            <?php echo htmlspecialchars($student['roll_no']); ?>
                                        </span>
                                         <?php if (($student['status'] ?? 'active') === 'suspended'): ?>
                                             <span class="badge-pro badge-pro-red">SUSPENDED</span>
                                         <?php elseif (($student['status'] ?? 'active') === 'graduated'): ?>
                                             <span class="badge-pro badge-pro-gold">GRADUATED</span>
                                         <?php else: ?>
                                             <span class="badge-pro badge-pro-green">ACTIVE</span>
                                         <?php endif; ?>
                                    </div>

                                    <!-- Unified Info Pill -->
                                    <div class="d-flex gap-2 mb-3">
                                        <div class="info-pill">
                                         <div class="meta-text" title="Username">
                                            <i class="fas fa-user-circle"></i> 
                                            <?php echo htmlspecialchars($student['username'] ?? '-'); ?>
                                         </div>
                                            <i class="fas fa-graduation-cap"></i>
                                            <?php echo htmlspecialchars($student['class_name'] ?? '-'); ?> 
                                            <span class="text-muted mx-1">&bull;</span> 
                                            Sec <?php echo htmlspecialchars($student['section'] ?? '-'); ?>
                                        </div>
                                    </div>

                        
                                     <div class="d-flex gap-1 justify-content-end">
                                         <button type="button" class="card-action-btn js-btn-edit-student"
                                             data-id="<?php echo htmlspecialchars($student['id']); ?>"
                                             data-roll="<?php echo htmlspecialchars($student['roll_no']); ?>"
                                             data-name="<?php echo htmlspecialchars($student['name']); ?>"
                                             data-father="<?php echo htmlspecialchars($student['father_name'] ?? ''); ?>"
                                             data-gender="<?php echo htmlspecialchars($student['gender'] ?? ''); ?>"
                                             data-dob="<?php echo htmlspecialchars($student['dob'] ?? ''); ?>"
                                             data-address="<?php echo htmlspecialchars($student['address'] ?? ''); ?>"
                                             data-cnic="<?php echo htmlspecialchars($student['cnic'] ?? ''); ?>"
                                             data-email="<?php echo htmlspecialchars($student['email'] ?? ''); ?>"
                                             data-phone="<?php echo htmlspecialchars($student['phone'] ?? ''); ?>"
                                             data-parent_phone="<?php echo htmlspecialchars($student['parent_phone'] ?? ''); ?>"
                                             data-class="<?php echo htmlspecialchars($student['class_name'] ?? ''); ?>"
                                             data-section="<?php echo htmlspecialchars($student['section'] ?? ''); ?>"
                                             data-technology="<?php echo htmlspecialchars($student['technology_id'] ?? ''); ?>"
                                             data-department="<?php echo htmlspecialchars($student['department_id'] ?? ''); ?>"
                                             data-image="<?php echo htmlspecialchars($student['student_image'] ?? 'placeholder.png'); ?>"
                                             data-plan="<?php echo htmlspecialchars($student['fee_plan_id'] ?? ''); ?>"
                                             data-created_at="<?php echo htmlspecialchars($student['created_at'] ?? ''); ?>"
                                             data-updated_at="<?php echo htmlspecialchars($student['updated_at'] ?? ''); ?>"
                                             title="Edit">
                                             <i class="fas fa-pen"></i>
                                         </button>

                                         <button type="button" class="card-action-btn js-btn-view-details" data-username="<?php echo htmlspecialchars($student['username'], ENT_QUOTES, 'UTF-8'); ?>" title="Performance">
                                             <i class="fas fa-chart-line"></i>
                                         </button>
                                         <button type="button" class="card-action-btn js-btn-change-pass" data-student-id="<?php echo $student['id']; ?>" data-student-name="<?php echo htmlspecialchars($student['name'], ENT_QUOTES); ?>" title="Password">
                                             <i class="fas fa-key"></i>
                                         </button>
                                         <button type="button" class="card-action-btn text-danger js-btn-suspend" data-student-id="<?php echo $student['id']; ?>" data-student-status="<?php echo htmlspecialchars($student['status'] ?? 'active'); ?>" title="Suspend">
                                             <i class="fas fa-ban"></i>
                                         </button>
                                     </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php
            $students_from = $students_total > 0 ? $students_offset + 1 : 0;
            $students_to = min($students_offset + count($students), $students_total);
            $pagination_start = max(1, $students_page - 2);
            $pagination_end = min($students_total_pages, $students_page + 2);
        ?>
        <div class="d-flex flex-column flex-md-row align-items-center justify-content-between gap-3 mt-4">
            <div class="text-muted small">
                Showing <?php echo (int)$students_from; ?>-<?php echo (int)$students_to; ?> of <?php echo (int)$students_total; ?> students
            </div>
            <?php if ($students_total_pages > 1): ?>
                <nav aria-label="Students pagination">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?php echo $students_page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link js-student-page" href="#" data-page="<?php echo max(1, $students_page - 1); ?>">Prev</a>
                        </li>
                        <?php for ($p = $pagination_start; $p <= $pagination_end; $p++): ?>
                            <li class="page-item <?php echo $p === $students_page ? 'active' : ''; ?>">
                                <a class="page-link js-student-page" href="#" data-page="<?php echo (int)$p; ?>"><?php echo (int)$p; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $students_page >= $students_total_pages ? 'disabled' : ''; ?>">
                            <a class="page-link js-student-page" href="#" data-page="<?php echo min($students_total_pages, $students_page + 1); ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
        </form><!-- End Bulk Form -->
    </div>

    <!-- Floating Add Button -->
    <?php if (!$isOverLimit): ?>
    <button class="floating-add-btn" type="button" data-bs-toggle="collapse" data-bs-target="#addStudentCollapse" aria-expanded="false" aria-controls="addStudentCollapse" title="Add New Student">
        <i class="fas fa-plus"></i>
    </button>
    <?php endif; ?>

    <!-- Edit Student Modal -->
    <div class="modal fade" id="editStudentModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-pro">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-user-edit me-2 text-primary"></i>Edit Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="editStudentForm" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_student">
                        <input type="hidden" name="student_id" id="edit_student_id">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <div class="row g-3">
                            <div class="col-12 d-flex align-items-center mb-2">
                                <div class="position-relative me-3">
                                    <img id="edit_img_preview" src="assets/img/student_default.png" class="rounded-circle border shadow-sm student-photo-preview">
                                    <label for="edit_image_input" class="btn btn-xs btn-primary position-absolute bottom-0 end-0 rounded-circle p-1 student-photo-btn">
                                        <i class="fas fa-camera"></i>
                                    </label>
                                </div>
                                <div class="flex-grow-1">
                                    <label class="form-label-pro">Update Photograph</label>
                                    <input type="file" name="student_image" id="edit_image_input" class="form-control-pro form-control-sm" accept="image/*">
                                    <div class="form-text x-small">JPG/PNG/WEBP • Max 2MB</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label-pro">Roll Number</label>
                                <input type="text" class="form-control-pro" name="roll_no" id="edit_roll_no" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label-pro">Student Name</label>
                                <input type="text" class="form-control-pro" name="name" id="edit_name" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label-pro">Father Name</label>
                                <input type="text" class="form-control-pro" name="father_name" id="edit_father_name">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label-pro">Class</label>
                                <input type="text" class="form-control-pro" name="class_name" id="edit_class_name">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label-pro">Section</label>
                                <input type="text" class="form-control-pro" name="section" id="edit_section" placeholder="e.g. A">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label-pro">Gender</label>
                                <select class="form-select rounded-3" name="gender" id="edit_gender">
                                    <option value="">Select...</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label-pro">Date of Birth</label>
                                <input type="date" class="form-control-pro" name="dob" id="edit_dob">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label-pro">CNIC / ID Card</label>
                                <input type="text" class="form-control-pro" name="cnic" id="edit_cnic">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label-pro">Email Address</label>
                                <input type="email" class="form-control-pro" name="email" id="edit_email">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label-pro">Student Phone</label>
                                <input type="tel" class="form-control-pro phone-input" name="phone" id="edit_phone">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label-pro">Parent Phone</label>
                                <input type="tel" class="form-control-pro phone-input" name="parent_phone" id="edit_parent_phone">
                            </div>
                            <div class="col-md-4<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>">
                                <label class="form-label-pro">Department</label>
                                <select class="form-select rounded-3" name="department_id" id="edit_department_id" <?php if ($is_restricted_role) echo 'disabled'; ?>>
                                    <option value="">-- Select Dept --</option>
                                    <?php foreach ($all_departments as $dept): ?>
                                        <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>">
                                <label class="form-label-pro">Technology / Program</label>
                                <select class="form-select rounded-3" name="technology_id" id="edit_technology_id" <?php if ($is_restricted_role) echo 'disabled'; ?>>
                                    <option value="">-- Select Technology --</option>
                                    <?php foreach ($all_technologies as $tech): ?>
                                        <option value="<?php echo $tech['id']; ?>" data-dept="<?php echo $tech['dept_id']; ?>"><?php echo htmlspecialchars($tech['tech_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php if ($is_restricted_role): ?>
                                <input type="hidden" name="department_id" id="edit_department_id_hidden">
                                <input type="hidden" name="technology_id" id="edit_technology_id_hidden">
                            <?php endif; ?>
                            <div class="col-md-6">
                                <label class="form-label-pro text-primary fw-bold">Assigned Fee Plan</label>
                                <select class="form-select rounded-3 border-primary" name="fee_plan_id" id="edit_fee_plan_id">
                                    <option value="">-- No Plan Assigned --</option>
                                    <?php foreach ($all_fee_plans as $plan): ?>
                                        <option value="<?php echo $plan['id']; ?>"><?php echo htmlspecialchars($plan['name']); ?> (<?php echo ucfirst($plan['plan_type']); ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-pro">Residential Address</label>
                                <input type="text" class="form-control-pro" name="address" id="edit_address">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-pro">Created At</label>
                                <input type="text" class="form-control-pro" id="edit_created_at" readonly disabled>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-pro">Last Updated</label>
                                <input type="text" class="form-control-pro" id="edit_updated_at" readonly disabled>
                            </div>

                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-modal-save">Update Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Student Details Modal -->
    <div class="modal fade" id="studentDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-fullscreen modal-dialog-scrollable student-details-dialog">
            <div class="modal-content border-0 glass-panel p-0 h-100 student-details-content">
                <div class="modal-header border-bottom-0 pb-0">
                    <h5 class="modal-title fw-bold text-primary"><i class="fas fa-chart-pie me-2"></i>Student Performance</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="studentDetailsContent">
                    <!-- Content loaded via AJAX -->
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2 text-muted">Loading student details...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php if (!$isAjax): ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php endif; ?>
    <script nonce="<?php echo CSP_NONCE; ?>">
        // Use an IIFE to prevent global namespace pollution and "Identifier already declared" errors
        (function() {
            // Edit Modal Logic - Expose to global scope for onclick (Issue 10: Use data attributes)
            window.editStudent = function(btn) {
                const data = btn.dataset;
                document.getElementById('edit_student_id').value = data.id;
                document.getElementById('edit_roll_no').value = data.roll;
                document.getElementById('edit_name').value = data.name;
                document.getElementById('edit_father_name').value = data.father;
                document.getElementById('edit_email').value = data.email;
                document.getElementById('edit_phone').value = data.phone;
                document.getElementById('edit_parent_phone').value = data.parent_phone;
                document.getElementById('edit_gender').value = data.gender;
                document.getElementById('edit_dob').value = data.dob;
                document.getElementById('edit_address').value = data.address;
                document.getElementById('edit_cnic').value = data.cnic;
                document.getElementById('edit_class_name').value = data.class;
                document.getElementById('edit_section').value = data.section;
                document.getElementById('edit_department_id').value = data.department;
                window.filterTechByDept(data.department, 'editStudentForm');
                document.getElementById('edit_technology_id').value = data.technology;
                document.getElementById('edit_fee_plan_id').value = data.plan;
                document.getElementById('edit_created_at').value = data.created_at || '';
                document.getElementById('edit_updated_at').value = data.updated_at || '';

                // Sync hidden inputs for restricted roles
                const hiddenDept = document.getElementById('edit_department_id_hidden');
                const hiddenTech = document.getElementById('edit_technology_id_hidden');
                if (hiddenDept) hiddenDept.value = data.department;
                if (hiddenTech) hiddenTech.value = data.technology;
                
                // Set Image Preview
                const editPreview = document.getElementById('edit_img_preview');
                const studentImg = btn.dataset.image;
                if (studentImg && studentImg !== 'placeholder.png') {
                    editPreview.src = 'api/view_attachment.php?file=' + encodeURIComponent(studentImg);
                } else {
                    editPreview.src = 'assets/img/user-placeholder.png'; // Make sure this exists or use font-awesome fallback
                }

                new bootstrap.Modal(document.getElementById('editStudentModal')).show();
                
                // Initialize/Update intl-tel-input flags and values
                if (typeof setEditPhone === 'function') {
                    setEditPhone(data.phone, data.parent_phone);
                }
            };

            window.previewImage = function(input, previewId) {
                const preview = document.getElementById(previewId);
                if (input.files && input.files[0]) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        preview.src = e.target.result;
                    }
                    reader.readAsDataURL(input.files[0]);
                }
            };

            window.filterTechByDept = function(deptId, formId) {
                const form = document.getElementById(formId);
                const techSelect = (form && form.querySelector('select[name="technology_id"]')) || 
                                   ((formId === 'addStudentForm') ? document.getElementById('add_technology_id') : document.getElementById('edit_technology_id'));
                
                if(!techSelect) return;

                const targetDeptId = (deptId || "").toString().trim();
                const optionsArr = Array.from(techSelect.options);
                let visibleCount = 0;
                
                optionsArr.forEach(opt => {
                    const techDeptId = (opt.getAttribute('data-dept') || "").trim();
                    const isPlaceholder = opt.value === "";
                    
                    if (isPlaceholder || !targetDeptId || techDeptId == targetDeptId) {
                        opt.disabled = false;
                        opt.hidden = false;
                        if (!isPlaceholder) visibleCount++;
                    } else {
                        opt.disabled = true;
                        opt.hidden = true;
                    }
                });

                // Fallback: If NO technologies match, show ALL as safety
                if (visibleCount === 0 && targetDeptId !== "") {
                    optionsArr.forEach(opt => {
                        opt.disabled = false;
                        opt.hidden = false;
                    });
                }
                
                // If current selected option is hidden, reset
                if (techSelect.selectedIndex >= 0) {
                    const currentOpt = techSelect.options[techSelect.selectedIndex];
                    if (currentOpt && currentOpt.hidden) {
                        techSelect.value = "";
                    }
                }
            };

            // Live Search Logic
            const searchInput = document.getElementById('liveSearch');
            if (searchInput) {
                let studentSearchTimer = null;
                searchInput.addEventListener('input', function() {
                    clearTimeout(studentSearchTimer);
                    studentSearchTimer = setTimeout(function() {
                        window.filterStudents(1);
                    }, 400);
                });
            }

            window.clearStudentSearch = function() {
                const input = document.getElementById('liveSearch');
                if (input) {
                    input.value = '';
                    input.focus();
                    window.filterStudents(1);
                }
            };

            // Bulk Selection Logic
            const selectAll = document.getElementById('selectAll');
            const selectAllMobile = document.getElementById('selectAllMobile');
            
            window.updateCardSelectionState = function(item) {
                const card = item.querySelector('.student-card');
                const checkbox = item.querySelector('.student-checkbox');
                if (card && checkbox) {
                    if (checkbox.checked) {
                        card.classList.add('selected');
                    } else {
                        card.classList.remove('selected');
                    }
                }
            };

            window.updateBulkBtn = function() {
                const studentCheckboxes = document.querySelectorAll('.student-checkbox:not(#selectAll):not(#selectAllMobile)');
                const checkedCount = Array.from(studentCheckboxes).filter(cb => cb.checked).length;
                
                const toolbar = document.getElementById('bulkFloatingToolbar');
                
                if (toolbar) {
                    if (checkedCount > 0) {
                        toolbar.classList.add('active');
                        // Update counts
                        const dText = document.getElementById('floatDeleteText');
                        if(dText) dText.innerText = `Delete (${checkedCount})`;

                        const pText = document.getElementById('floatPromoteText');
                        if(pText) {
                            // Check if current filter is graduated to show correct text
                            const status = document.getElementById('statusFilter').value;
                            if (status === 'graduated') {
                                pText.innerText = `Re-Enroll (${checkedCount})`;
                            } else {
                                pText.innerText = `Promote (${checkedCount})`;
                            }
                        }

                        const perfText = document.getElementById('floatPerfText');
                        if(perfText) perfText.innerText = `Marks Entry (${checkedCount})`;
                    } else {
                        toolbar.classList.remove('active');
                    }
                }
                
                // Sync Select All Checkboxes state
                const allCount = studentCheckboxes.length;
                const isAll = allCount > 0 && checkedCount === allCount;
                const isIndeterminate = checkedCount > 0 && checkedCount < allCount;
                
                [selectAll, selectAllMobile].forEach(el => {
                    if(el) {
                        el.checked = isAll;
                        el.indeterminate = isIndeterminate;
                    }
                });
            }

            function toggleAll(checked) {
                const checkboxes = document.querySelectorAll('.student-checkbox:not(#selectAll):not(#selectAllMobile)');
                checkboxes.forEach(cb => {
                    cb.checked = checked;
                    const item = cb.closest('.student-item');
                    if (item) window.updateCardSelectionState(item);
                });
                window.updateBulkBtn();
            }

            if (selectAll) {
                selectAll.addEventListener('change', function() {
                    toggleAll(this.checked);
                });
            }
            
            if (selectAllMobile) {
                selectAllMobile.addEventListener('change', function() {
                    toggleAll(this.checked);
                });
            }

            const studentChecks = document.querySelectorAll('.student-checkbox:not(#selectAll):not(#selectAllMobile)');
            studentChecks.forEach(cb => {
                cb.addEventListener('change', window.updateBulkBtn);
            });

            // Export to CSV
            window.exportTableToCSV = function(filename) {
                const csv = [];
                const rows = document.querySelectorAll("#studentsGrid .student-item");
                
                // Header
                csv.push(['Roll No', 'Name', 'Father Name', 'Class', 'Section', 'Email', 'Phone'].join(","));

                // Data
                rows.forEach(row => {
                    const editBtn = row.querySelector('button[onclick^="editStudent"]');
                    if (editBtn) {
                        const data = editBtn.dataset;
                        csv.push([
                            `"${data.roll}"`,
                            `"${data.name}"`,
                            `"${data.father || ''}"`,
                            `"${data.class}"`,
                            `"${data.section}"`,
                            `"${data.email || ''}"`,
                            `"${data.phone || ''}"`
                        ].join(","));
                    }
                });
                downloadCSV(csv.join("\n"), filename);
            };


            // Client-side bulk export removed in favor of server-side 'Reset & Export'
            // to ensure valid credentials are provided.
            
            function extractJsonFromOnclick(onclickAttr) {
                 const jsonStart = onclickAttr.indexOf('(') + 1;
                 const jsonEnd = onclickAttr.lastIndexOf(')');
                 return onclickAttr.substring(jsonStart, jsonEnd);
            }

            window.downloadCSV = function(csv, filename) {
                const csvFile = new Blob([csv], {type: "text/csv"});
                const downloadLink = document.createElement("a");
                downloadLink.download = filename;
                downloadLink.href = window.URL.createObjectURL(csvFile);
                downloadLink.classList.add('is-hidden');
                document.body.appendChild(downloadLink);
                downloadLink.click();
                document.body.removeChild(downloadLink);
            };

            window.filterStudents = function(page = 1) {
                const classVal = document.getElementById('classFilter').value;
                const sectionVal = document.getElementById('sectionFilter').value;
                const statusVal = document.getElementById('statusFilter').value;
                const techFilterEl = document.getElementById('techFilter');
                const techVal = techFilterEl ? techFilterEl.value : "<?php echo $is_restricted_role ? $user_tech_id : ''; ?>";
                const searchVal = document.getElementById('liveSearch')?.value.trim() || '';
                const limitVal = document.getElementById('studentLimitFilter')?.value || '<?php echo (int)$students_limit; ?>';
                let url = 'students.php?';
                
                const params = new URLSearchParams();
                if (classVal) params.append('class', classVal);
                if (sectionVal) params.append('section', sectionVal);
                if (statusVal) params.append('status', statusVal);
                if (techVal) params.append('technology', techVal);
                if (searchVal) params.append('search_roll', searchVal);
                if (limitVal) params.append('limit', limitVal);
                if (page > 1) params.append('page', page);
                
                url += params.toString();
                
                // Use global loadModule from index.php
                if (typeof loadModule === 'function') {
                    loadModule(url, null, true);
                } else {
                    window.location.href = url;
                }
            };

            // View Student Details - Redirects to dedicated page (SPA)
            window.viewStudentDetails = function(studentToken) {
                // Use the global loadModule function from index.php
                if (typeof loadModule === 'function') {
                    loadModule('student_performance_view.php?student_token=' + studentToken);
                } else {
                    // Fallback
                    window.location.href = 'index.php?module=student_performance_view.php&student_token=' + studentToken;
                }
            };
            // Bulk Promote Logic
            window.showPromoteModal = function() {
                 const checkboxes = document.querySelectorAll('.student-checkbox:checked:not(#selectAll):not(#selectAllMobile)');
                 if (checkboxes.length === 0) {
                     showToast("Please select at least one student first.", 'warning');
                     return;
                 }
                 const container = document.getElementById('promoteIdsContainer');
                 container.innerHTML = '';
                 checkboxes.forEach(cb => {
                     const input = document.createElement('input');
                     input.type = 'hidden';
                     input.name = 'selected_students[]';
                     input.value = cb.value;
                     container.appendChild(input);
                 });
                 
                 // Reset form state
                 document.getElementById('promoteForm').reset();
                 
                 // Toggle Visibility based on Filter
                 const status = document.getElementById('statusFilter').value;
                 const typePromote = document.getElementById('typePromote');
                 const typeGraduate = document.getElementById('typeGraduate');
                 const typeReadmit = document.getElementById('typeReadmit');
                 
                 // Labels (siblings)
                 const lblPromote = document.querySelector('label[for="typePromote"]');
                 const lblGraduate = document.querySelector('label[for="typeGraduate"]');
                 const lblReadmit = document.querySelector('label[for="typeReadmit"]');
                 
                 const actionContainer = document.getElementById('actionTypeContainer'); // Get container

                 if (status === 'graduated') {
                     // Filter is Graduated: Show ONLY Re-Admit
                     if(typePromote) { typePromote.classList.add('is-hidden'); typePromote.checked = false; }
                     if(lblPromote) lblPromote.classList.add('is-hidden');
                     
                     if(typeGraduate) { typeGraduate.classList.add('is-hidden'); typeGraduate.checked = false; }
                     if(lblGraduate) lblGraduate.classList.add('is-hidden');
                     
                     if(typeReadmit) {
                         typeReadmit.classList.remove('is-hidden'); 
                         typeReadmit.checked = true; 
                     }
                     if(lblReadmit) {
                         lblReadmit.classList.remove('is-hidden');
                         lblReadmit.classList.remove('flex-fill');
                         lblReadmit.classList.add('w-100'); 
                         if (actionContainer) actionContainer.classList.add('justify-content-center');
                     }
                 } else if (status === 'suspended' || status === 'all') {
                     // Filter is Suspended or All: Show ALL THREE actions
                     if(typePromote) { typePromote.classList.remove('is-hidden'); typePromote.checked = true; }
                     if(lblPromote) { lblPromote.classList.remove('is-hidden'); lblPromote.classList.add('flex-fill'); lblPromote.classList.remove('w-100'); }
                     
                     if(typeGraduate) typeGraduate.classList.remove('is-hidden');
                     if(lblGraduate) lblGraduate.classList.remove('is-hidden');
                     
                     if(typeReadmit) typeReadmit.classList.remove('is-hidden');
                     if(lblReadmit) { 
                        lblReadmit.classList.remove('is-hidden'); 
                        lblReadmit.classList.add('flex-fill'); 
                        lblReadmit.classList.remove('w-100'); 
                     }
                     
                     if (actionContainer) actionContainer.classList.remove('justify-content-center');
                 } else {
                     // Filter is Active: Show Promote & Graduate
                     if(typePromote) { typePromote.classList.remove('is-hidden'); typePromote.checked = true; }
                     if(lblPromote) { lblPromote.classList.remove('is-hidden'); lblPromote.classList.add('flex-fill'); lblPromote.classList.remove('w-100'); }
                     
                     if(typeGraduate) typeGraduate.classList.remove('is-hidden');
                     if(lblGraduate) lblGraduate.classList.remove('is-hidden');
                     
                     if(typeReadmit) typeReadmit.classList.add('is-hidden');
                     if(lblReadmit) lblReadmit.classList.add('is-hidden');
                     
                     if (actionContainer) actionContainer.classList.remove('justify-content-center'); 
                 }
                 
                 togglePromoteFields(); // Ensure correct state
                 
                 new bootstrap.Modal(document.getElementById('promoteModal')).show();
            };
             
            window.togglePromoteFields = function() {
                 const isPromote = document.getElementById('typePromote').checked;
                 const isReadmit = document.getElementById('typeReadmit') ? document.getElementById('typeReadmit').checked : false;
                 const fields = document.getElementById('promoteFields');
                 const alertMsg = document.getElementById('graduateAlert');
                 const classInput = document.getElementById('promoteClassInput');
                 
                 if (isPromote || isReadmit) {
                     fields.classList.remove('is-hidden');
                     if (alertMsg) alertMsg.classList.add('d-none');
                     if (classInput) classInput.setAttribute('required', 'required');
                 } else {
                     fields.classList.add('is-hidden');
                     if (alertMsg) alertMsg.classList.remove('d-none');
                     if (classInput) classInput.removeAttribute('required');
                 }
            };

            // Bulk Performance Logic
            window.loadStudentsForPerf = function() {
                const className = document.getElementById('perfClass').value;
                if (!className) return;
                
                const container = document.getElementById('perfStudentsContainer');
                container.innerHTML = '<div class="text-center py-3"><div class="spinner-border text-primary spinner-border-sm"></div> Loading...</div>';
                
                const token = document.querySelector('input[name="csrf_token"]').value;
                const formData = new FormData();
                formData.append('csrf_token', token);
                formData.append('action_fetch', 'students_by_class');
                formData.append('class', className);

                fetch('students.php', {
                    method: 'POST',
                    body: formData
                })
                .then(r => r.json())
                .then(data => {
                    if (data.length === 0) {
                        container.innerHTML = '<p class="text-muted text-center">No students found.</p>';
                        return;
                    }
                    let html = '<table class="table table-sm table-borderless align-middle mb-0">';
                    html += '<thead class="text-secondary small fw-bold border-bottom"><tr><th>Roll</th><th>Name</th><th class="score-col">Score (%)</th></tr></thead><tbody>';
                    
                    data.forEach(s => {
                        html += `<tr>
                            <td class="small fw-bold">${s.roll_no}</td>
                            <td class="small">${s.name}</td>
                            <td>
                                <input type="number" name="scores[${s.id}]" class="form-control form-control-sm border text-center" min="0" max="100" placeholder="-">
                            </td>
                        </tr>`;
                    });
                    html += '</tbody></table>';
                    container.innerHTML = html;
                })
                .catch(e => {
                     console.error(e);
                     container.innerHTML = '<p class="text-danger text-center">Error loading students.</p>';
                });
            };

            window.openBulkPerformanceToolkit = function() {
                 const checkboxes = document.querySelectorAll('.student-checkbox:checked:not(#selectAll):not(#selectAllMobile)');
                 if (checkboxes.length === 0) {
                     showToast("Please select at least one student first.", 'warning');
                     return;
                 }
                 
                 const container = document.getElementById('perfStudentsContainer');
                 const filterRow = document.getElementById('perfFilterRow');
                 const classCol = document.getElementById('perfClassCol');
                 
                 // Show row but hide class selector (manual selection)
                 if (filterRow) filterRow.classList.remove('is-hidden');
                 if (classCol) classCol.classList.add('is-hidden');
                 
                 // Build Table
                 let html = '<div class="alert alert-info small py-2 mb-2"><i class="fas fa-info-circle me-1"></i> Entering scores for <strong>' + checkboxes.length + '</strong> selected students.</div>';
                 
                 // Quick Fill Controls
                 html += '<div class="d-flex align-items-center mb-3 justify-content-end bg-light p-2 rounded-3 border">';
                 html += '<span class="small fw-bold me-2 text-muted">Quick Fill All:</span>';
                 html += '<input type="number" id="globalScore" class="form-control form-control-sm me-2 border-0 shadow-sm global-score-input" placeholder="0-100">';
                 html += '<button type="button" class="btn btn-sm btn-primary rounded-pill px-3" id="btnApplyGlobalScore">Apply</button>';
                 html += '</div>';

                 html += '<table class="table table-sm table-borderless align-middle mb-0">';
                 html += '<thead class="text-secondary small fw-bold border-bottom"><tr><th>Roll</th><th>Name</th><th class="score-col">Score (%)</th></tr></thead><tbody>';
                 
                  checkboxes.forEach(cb => {
                      const row = cb.closest('.student-item');
                      if (!row) return; // Skip "Select All" checkboxes
                      
                      const id = cb.value;
                      const prettyName = window.escapeHTML(row.querySelector('.student-name').innerText.trim());
                      const prettyRoll = window.escapeHTML(row.querySelector('.badge-pro-blue').innerText.trim());

                     html += `<tr>
                         <td class="small fw-bold">${prettyRoll}</td>
                         <td class="small">${prettyName}</td>
                         <td>
                             <input type="number" name="scores[${id}]" class="form-control form-control-sm border text-center score-input" min="0" max="100" placeholder="-">
                         </td>
                     </tr>`;
                 });
                 
                 html += '</tbody></table>';
                 container.innerHTML = html;
                 
                 // Reset Subject
                 document.getElementById('perfSubject').value = "";
                 
                 new bootstrap.Modal(document.getElementById('bulkPerformanceModal')).show();
            };
            
            window.applyGlobalScore = function() {
                const val = document.getElementById('globalScore').value;
                if (val === '') return;
                document.querySelectorAll('.score-input').forEach(inp => inp.value = val);
            };

            window.submitBulkPerf = function() {
                try {
                    const sub = document.getElementById('perfSubject').value;
                    if (!sub) { showToast("Please select a subject.", 'warning'); return; }
                    
                    document.getElementById('hiddenSubjectId').value = sub;
                    document.getElementById('hiddenExamDate').value = document.getElementById('perfDate').value;
                    document.getElementById('hiddenExamType').value = document.getElementById('perfExamType').value;
                    
                    console.log("Submitting form...");
                    
                    const form = document.getElementById('bulkPerfForm');
                    if(form) {
                        $(form).submit();
                    } else {
                        showToast("Error: Form not found!", 'warning');
                    }
                } catch(e) {
                    showToast("JS Error: " + e.message, 'warning');
                }
            };

            window.downloadTemplate = function() {
                const csvContent = "Roll No,Student Name,Father Name,Phone,Class,Section\n" +
                                 "101,John Doe,Richard Doe,+923001234567,10th,A\n" +
                                 "102,Jane Smith,Robert Smith,+923219876543,10th,B";
                
                const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
                const link = document.createElement("a");
                if (link.download !== undefined) {
                    const url = URL.createObjectURL(blob);
                    link.setAttribute("href", url);
                    link.setAttribute("download", "student_import_template.csv");
                    link.classList.add('is-invisible');
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    if (typeof showToast === 'function') {
                        showToast("Template downloaded successfully.", 'success');
                    }
                }
            };

            window.confirmBulkResetExport = function() {
                const checkboxes = document.querySelectorAll('.student-checkbox:checked:not(#selectAll):not(#selectAllMobile)');
                if (checkboxes.length === 0) { showToast("Select students first.", 'warning'); return; }
                
                // Update Modal Content
                const modalEl = document.getElementById('bulkConfirmModal');
                modalEl.classList.add('student-action-modal');
                document.getElementById('bulkModalTitle').innerHTML = '<i class="fas fa-key"></i>Export Credentials';
                document.getElementById('bulkModalBody').innerHTML = `
                    <p class="student-modal-summary">You are about to reset passwords for <span class="text-primary fw-bold">${checkboxes.length}</span> selected students.</p>
                    <div class="student-modal-note mb-3">
                        <div class="note-row"><i class="fas fa-check"></i><span>Old passwords will immediately stop working.</span></div>
                        <div class="note-row"><i class="fas fa-check"></i><span>New random passwords will be generated unless a custom password is set.</span></div>
                        <div class="note-row"><i class="fas fa-check"></i><span>A CSV file with the new credentials will download automatically.</span></div>
                    </div>
                    
                    <div class="student-option-box">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="toggleCustomPass">
                            <label class="form-check-label fw-bold text-dark" for="toggleCustomPass">Set custom password for all?</label>
                        </div>
                        <div id="customPassWrap" class="d-none mt-3">
                             <input type="text" id="customPassInput" class="form-control rounded-pill border-primary" placeholder="Enter universal password...">
                             <div class="form-text text-muted">All selected students will get this same password.</div>
                        </div>
                    </div>
                `;
                
                const btn = document.getElementById('btnConfirmAction');
                btn.className = 'btn btn-primary btn-pill-strong px-4';
                btn.innerHTML = '<i class="fas fa-radiation me-2"></i>Yes, RESET & EXPORT';
                
                var cfmModal = bootstrap.Modal.getOrCreateInstance(modalEl);
                cfmModal.show();
                
                btn.onclick = function() {
                    const useCustom = document.getElementById('toggleCustomPass').checked;
                    const customPass = document.getElementById('customPassInput').value.trim();

                    if (useCustom && customPass.length < 1) {
                        showToast("Please enter a custom password.", 'error');
                        document.getElementById('customPassInput').focus();
                        return;
                    }
                    
                    // Close Modal
                    bootstrap.Modal.getInstance(document.getElementById('bulkConfirmModal')).hide();

                    var form = document.createElement("form");
                    form.method = "POST";
                    form.action = "students.php";
                    form.classList.add('is-hidden');
                    document.body.appendChild(form);
                    
                    var hiddenAction = document.createElement("input");
                    hiddenAction.type = "hidden";
                    hiddenAction.name = "action";
                    hiddenAction.value = "bulk_reset_export";
                    form.appendChild(hiddenAction);
                    
                    if (useCustom) {
                        var cpInput = document.createElement("input");
                        cpInput.type = "hidden";
                        cpInput.name = "custom_password";
                        cpInput.value = customPass;
                        form.appendChild(cpInput);
                    }

                    checkboxes.forEach(function(cb) {
                        var input = document.createElement("input");
                        input.type = "hidden";
                        input.name = "selected_students[]";
                        input.value = cb.value;
                        form.appendChild(input);
                    });
                    
                    var token = document.createElement("input");
                    token.type = "hidden";
                    token.name = "csrf_token";
                    token.value = "<?php echo $_SESSION['csrf_token']; ?>";
                    form.appendChild(token);
    
                    form.submit();
                    
                    showToast("Processing... Download will start shortly.", 'info');
                };
            };

            window.confirmBulkDelete = function() {
                const checkboxes = document.querySelectorAll('.student-checkbox:checked:not(#selectAll):not(#selectAllMobile)');
                if (checkboxes.length === 0) { showToast("Select students first.", 'warning'); return; }
                
                // Update Modal Content
                document.getElementById('bulkModalTitle').innerHTML = '<i class="fas fa-trash-alt me-2 text-danger"></i>Bulk Deletion';
                document.getElementById('bulkModalBody').innerHTML = `
                    <p class="mb-3 lead fw-bold text-dark">You are about to DELETE <span class="text-danger">${checkboxes.length}</span> students permanently.</p>
                    <div class="alert alert-danger border-0 rounded-3 small">
                        <i class="fas fa-exclamation-triangle me-2"></i> This action CANNOT be undone. All student records, user accounts, and history will be lost.
                    </div>
                `;
                
                const btn = document.getElementById('btnConfirmAction');
                btn.className = 'btn btn-danger rounded-pill px-4';
                btn.innerHTML = '<i class="fas fa-trash-alt me-2"></i>Yes, DELETE PERMANENTLY';
                
                var cfmModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('bulkConfirmModal'));
                cfmModal.show();
                
                btn.onclick = function() {
                    const deleteBtn = document.getElementById('bulkDeleteBtn');
                    if (deleteBtn) deleteBtn.click();
                };
            };

            window.openBulkStatusModal = function() {
                const checkboxes = document.querySelectorAll('.student-checkbox:checked:not(#selectAll):not(#selectAllMobile)');
                if (checkboxes.length === 0) { showToast("Select students first.", 'warning'); return; }
                
                // Update Modal Content
                document.getElementById('bulkModalTitle').innerHTML = '<i class="fas fa-user-shield me-2 text-warning"></i>Bulk Status Update';
                document.getElementById('bulkModalBody').innerHTML = `
                    <p class="mb-3 lead fw-bold text-dark">Update status for <span class="text-warning">${checkboxes.length}</span> students.</p>
                    
                    <div class="mb-3 text-start">
                        <label class="form-label-pro">Action</label>
                        <select class="form-control-pro" id="bulkStatusSelect">
                            <option value="active">Activate Accounts</option>
                            <option value="suspended">Suspend Accounts</option>
                        </select>
                    </div>

                    <div class="mb-3 text-start is-hidden" id="bulkReasonDiv">
                        <label class="form-label-pro">Reason for Suspension</label>
                        <textarea class="form-control-pro" id="bulkReasonInput" rows="3" placeholder="e.g. Disciplinary action..."></textarea>
                    </div>
                `;
                
                const btn = document.getElementById('btnConfirmAction');
                btn.className = 'btn btn-success rounded-pill px-4';
                btn.innerHTML = '<i class="fas fa-check-circle me-2"></i>Confirm Activation';
                
                window.toggleBulkStatusReason = function() {
                    const type = document.getElementById('bulkStatusSelect').value;
                    if (type === 'active') {
                        document.getElementById('bulkReasonDiv').classList.add('is-hidden');
                        btn.className = 'btn btn-success rounded-pill px-4';
                        btn.innerHTML = '<i class="fas fa-check-circle me-2"></i>Confirm Activation';
                    } else {
                        document.getElementById('bulkReasonDiv').classList.remove('is-hidden');
                        btn.className = 'btn btn-danger rounded-pill px-4';
                        btn.innerHTML = '<i class="fas fa-ban me-2"></i>Confirm Suspension';
                    }
                };
                
                var cfmModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('bulkConfirmModal'));
                cfmModal.show();
                
                btn.onclick = function() {
                    const statusVal = document.getElementById('bulkStatusSelect').value;
                    const reasonVal = document.getElementById('bulkReasonInput') ? document.getElementById('bulkReasonInput').value : '';

                    const originalBtnContent = btn.innerHTML;
                    btn.disabled = true;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Processing...';

                    const formData = new FormData();
                    formData.append('action', 'bulk_status_update');
                    formData.append('status_value', statusVal);
                    if (statusVal === 'suspended') {
                        formData.append('reason', reasonVal);
                    }
                    checkboxes.forEach(function(cb) {
                        formData.append('selected_students[]', cb.value);
                    });
                    formData.append('csrf_token', "<?php echo $_SESSION['csrf_token']; ?>");

                    fetch('students.php', {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(r => r.json())
                    .then(data => {
                        btn.disabled = false;
                        btn.innerHTML = originalBtnContent;
                        bootstrap.Modal.getInstance(document.getElementById('bulkConfirmModal')).hide();
                        
                        if (data.status === 'success') {
                            showToast(data.message, 'success');
                            
                            // Update UI without reload
                            checkboxes.forEach(function(cb) {
                                const card = cb.closest('.student-item');
                                if (card) {
                                    const statusBadge = card.querySelector('.badge-pro-green, .badge-pro-red, .badge-pro-gold');
                                    if (statusBadge) {
                                        if (statusVal === 'suspended') {
                                            statusBadge.className = 'badge-pro badge-pro-red';
                                            statusBadge.innerHTML = 'SUSPENDED';
                                        } else if (statusVal === 'active') {
                                            statusBadge.className = 'badge-pro badge-pro-green';
                                            statusBadge.innerHTML = 'ACTIVE';
                                        }
                                    }
                                    cb.checked = false;
                                    if (typeof window.updateCardSelectionState === 'function') {
                                        window.updateCardSelectionState(card);
                                    }
                                }
                            });
                            
                            const sa = document.getElementById('selectAll');
                            if (sa) sa.checked = false;
                            const sam = document.getElementById('selectAllMobile');
                            if (sam) sam.checked = false;
                            
                            if (typeof window.updateBulkBtn === 'function') window.updateBulkBtn();
                            
                        } else {
                            showToast(data.message || "An error occurred", 'error');
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        btn.disabled = false;
                        btn.innerHTML = originalBtnContent;
                        bootstrap.Modal.getInstance(document.getElementById('bulkConfirmModal')).hide();
                        showToast("A network error occurred. Please refresh.", 'error');
                    });
                };
            };
        })();

        <?php if ($auto_download_csv): ?>
            console.log("Auto-Download Triggered for Reset Credentials.");
            try {
                const csvContent = <?php echo json_encode($auto_download_csv); ?>;
                const filename = 'Student_Credentials_' + new Date().toISOString().slice(0,19).replace(/[:T]/g,'-') + '.csv';
                
                const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
                const link = document.createElement("a");
                if (link.download !== undefined) {
                    const url = URL.createObjectURL(blob);
                    link.setAttribute("href", url);
                    link.setAttribute("download", filename);
                    link.classList.add('is-invisible');
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    console.log("Download Clicked");
                    if (typeof showToast === 'function') {
                        showToast("Student credentials exported successfully.", 'success');
                    }
                }

            } catch(error) {
                console.error("CSV Download Error: ", error);
                showToast("Download failed. Please check console.", 'error');
            }
        <?php endif; ?>


    </script>

    <!-- Change Password Modal -->
    <div class="modal fade" id="changePasswordModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-pro">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-key me-2 text-primary"></i>Change Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="change_password">
                        <input type="hidden" name="student_id" id="cp_student_id">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <p class="text-secondary small mb-4">Changing password for <strong id="cp_student_name" class="text-dark"></strong></p>
                        
                        <div class="mb-2">
                            <label class="form-label-pro">New Password</label>
                            <input type="text" class="form-control-pro" name="new_password" required placeholder="Enter new password">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-modal-save">Update Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Suspend/Activate Modal -->
    <div class="modal fade" id="suspendAccountModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-pro">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="sa_title"><i class="fas fa-ban me-2 text-danger"></i>Suspend Account</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="suspend_account">
                        <input type="hidden" name="student_id" id="sa_student_id">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <div class="mb-3">
                            <label class="form-label-pro">Action</label>
                            <select class="form-control-pro" name="suspension_type" id="sa_type">
                                <option value="suspend">Suspend Account</option>
                                <option value="activate">Activate Account</option>
                            </select>
                        </div>

                        <div class="mb-3" id="sa_reason_div">
                            <label class="form-label-pro">Reason for Suspension</label>
                            <textarea class="form-control-pro" name="reason" id="sa_reason" rows="3" placeholder="e.g. Disciplinary action..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-modal-danger" id="sa_submit">Confirm Suspension</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script nonce="<?php echo CSP_NONCE; ?>">
        window.escapeHTML = (str) => {
            if (!str) return "";
            return String(str).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
        };
            // ---- Advanced Import Logic ----
            window.downloadStudentTemplate = function() {
                const header = "Roll No,Name,Father Name,Gender,DOB,Address,CNIC,Phone,Parent Phone,Class,Section,Email,Technology,Department,Enrollment Date";
                const row1 = "101,John Doe,Mark Doe,Male,2005-01-01,\"Main St, City\",42101-0000000-0,+923001234567,+923009876543,10th,A,john@example.com,Software Engineering,CS Department,2024-03-15";
                const row2 = "102,Jane Smith,David Smith,Female,2006-05-15,\"Park Ave, City\",42101-1111111-1,+923211234567,+923219876543,10th,B,,Electrical Engineering,EE Department,2024-03-16";
                const csvContent = header + "\n" + row1 + "\n" + row2;

                
                const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
                const link = document.createElement("a");
                const url = URL.createObjectURL(blob);
                link.setAttribute("href", url);
                link.setAttribute("download", "student_import_template_v2.csv");
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            };

            window.resetImport = function(e) {
                if(e) e.stopPropagation();
                document.getElementById('csvFileInput').value = '';
                document.getElementById('dropZoneContent').classList.remove('d-none');
                document.getElementById('fileInfo').classList.add('d-none');
                document.getElementById('csvPreviewContainer').classList.add('d-none');
                document.getElementById('btnImport').disabled = true;
            };

            window.showPromotionHistory = function() {
                // Hide promote modal, open history modal
                const promModalEl = document.getElementById('promoteModal');
                const promModal = bootstrap.Modal.getInstance(promModalEl);
                if(promModal) promModal.hide();
                
                new bootstrap.Modal(document.getElementById('promotionHistoryModal')).show();
                
                const container = document.getElementById('promHistoryContent');
                container.innerHTML = '<div class="spinner-border text-primary"></div><p class="mt-2 text-muted">Loading...</p>';
                
                const token = document.querySelector('input[name="csrf_token"]').value;
                const formData = new FormData();
                formData.append('csrf_token', token);
                formData.append('action_fetch', 'promotion_history');

                fetch('students.php', {
                    method: 'POST',
                    body: formData
                })
                .then(r => r.json())
                .then(data => {
                    // Check for server-side error
                    if (data.error) {
                        container.innerHTML = '<div class="alert alert-danger m-3"><i class="fas fa-exclamation-triangle me-2"></i>Error: ' + escapeHTML(data.error) + '</div>';
                        return;
                    }

                    if(!data || data.length === 0) {
                        container.innerHTML = '<div class="p-4 text-muted"><i class="fas fa-info-circle fa-2x mb-3"></i><p>No promotion history found.</p></div>';
                        return;
                    }
                    
                    let html = '<div class="table-responsive"><table class="table table-sm table-hover text-start small mb-0">';
                    html += '<thead class="bg-light text-secondary"><tr><th>Date</th><th>Student</th><th>Action</th><th>Detail</th></tr></thead><tbody>';
                    
                    data.forEach(log => {
                        const date = escapeHTML(log.promotion_date || log.created_at || 'N/A');
                        const name = escapeHTML(log.student_name || 'Unknown');
                        const roll = escapeHTML(log.roll_no || '-');
                        const from_class = escapeHTML(log.from_class || '-');
                        const from_section = escapeHTML(log.from_section || '-');
                        const to_class = escapeHTML(log.to_class || '-');
                        const to_section = escapeHTML(log.to_section || '-');

                        const type = log.action_type === 'graduate' ? '<span class="badge bg-secondary">Graduated</span>' : '<span class="badge bg-success">Promoted</span>';
                        const detail = log.action_type === 'graduate' 
                                       ? `${from_class} ${from_section} <i class="fas fa-arrow-right mx-1 text-muted"></i> Alumni` 
                                       : `${from_class} ${from_section} <i class="fas fa-arrow-right mx-1 text-muted"></i> ${to_class} ${to_section}`;
                        
                        html += `<tr>
                            <td class="text-nowrap text-muted">${date}</td>
                            <td><span class="fw-bold">${name}</span> <span class="text-muted">(${roll})</span></td>
                            <td>${type}</td>
                            <td>${detail}</td>
                        </tr>`;
                    });
                     html += '</tbody></table></div>';
                     container.innerHTML = html;
                })
                .catch(e => {
                    console.error(e);
                    container.innerHTML = '<p class="text-danger">Error loading history.</p>';
                });
            };

            window.handleStudentCSV = function(input) {
                const file = input.files[0];
                if (!file) return;
                
                // Clear previous preview
                document.querySelector('#previewTable thead').innerHTML = '';
                document.querySelector('#previewTable tbody').innerHTML = '';
                document.getElementById('previewCount').innerText = '';
                
                // Show File Info
                document.getElementById('fileName').innerText = file.name;
                document.getElementById('dropZoneContent').classList.add('d-none');
                document.getElementById('fileInfo').classList.remove('d-none');
                document.getElementById('fileStatus').innerText = "Parsing...";
                
                const reader = new FileReader();
                reader.onload = function(e) {
                    const text = e.target.result;
                    const rows = parseStudentCSV(text);
                    
                    if (rows.length < 2) { // Need at least header + 1 row
                         renderValidationStatus(false, "File is empty or missing data.");
                         return;
                    }
                    
                    const headers = rows[0].map(h => h.trim().toLowerCase());
                    const headerResult = validateStudentHeaders(headers);
                    
                    if (headerResult.valid) {
                        const rowResult = validateRows(rows);
                        if (rowResult.valid) {
                            document.getElementById('fileStatus').innerText = "File parsed successfully!";
                            renderStudentPreview(rows);
                            renderValidationStatus(true, "Data matches expected format.");
                        } else {
                            document.getElementById('fileStatus').innerText = "Data Error";
                            renderStudentPreview(rows);
                            renderValidationStatus(false, rowResult.msg);
                        }
                    } else {
                        document.getElementById('fileStatus').innerText = "Format Error";
                        renderStudentPreview(rows); 
                        renderValidationStatus(false, headerResult.msg);
                    }
                };
                reader.onerror = function() {
                    renderValidationStatus(false, "Error reading file.");
                };
                reader.readAsText(file);
            };

            function parseStudentCSV(text) {
                const result = [];
                let row = [];
                let cell = "";
                let inQuotes = false;
                
                // Normalizing line endings for simpler parsing
                text = text.replace(/\r\n/g, "\n").replace(/\r/g, "\n");

                for (let i = 0; i < text.length; i++) {
                    const char = text[i];
                    
                    if (inQuotes) {
                         if (char === '"' && text[i+1] === '"') {
                             cell += '"'; i++;
                         } else if (char === '"') {
                             inQuotes = false;
                         } else {
                             cell += char;
                         }
                    } else {
                         if (char === '"') {
                             inQuotes = true;
                         } else if (char === ',') {
                             row.push(cell.trim()); cell = "";
                         } else if (char === '\n') {
                             row.push(cell.trim());
                             if (row.length > 0 && (row.length > 1 || row[0] !== "")) result.push(row);
                             row = []; cell = "";
                         } else {
                             cell += char;
                         }
                    }
                }
                if (cell || row.length > 0) { 
                    row.push(cell.trim()); 
                    if (row.length > 0 && (row.length > 1 || row[0] !== "")) result.push(row);
                }
                return result;
            }

            function validateStudentHeaders(headers) {
                if (headers.length < 5) return { valid: false, msg: "Missing columns (Required: at least 5)." };
                
                const h0 = headers[0] || '';
                const h1 = headers[1] || '';
                const valid0 = h0.includes('roll');
                const valid1 = h1.includes('name');
                
                if (!valid0) return { valid: false, msg: "First column must be Roll No." };
                if (!valid1) return { valid: false, msg: "Second column must be Student Name." };
                
                return { valid: true };
            }

            function validateRows(rows) {
                if (rows.length < 2) return { valid: false, msg: "No data rows found." };
                for (let i = 1; i < Math.min(rows.length, 10); i++) {
                    const r = rows[i];
                    if (!r[0]) return { valid: false, msg: `Row ${i}: Roll number is empty.` };
                    if (!r[1]) return { valid: false, msg: `Row ${i}: Name is empty.` };
                }
                return { valid: true };
            }

            function renderValidationStatus(isValid, msg) {
                const statusDiv = document.getElementById('validationStatus');
                const btn = document.getElementById('btnImport');
                
                if (isValid) {
                    statusDiv.innerHTML = `<span class="text-success small fw-bold"><i class="fas fa-check-circle me-1"></i> Valid Format</span>`;
                    btn.disabled = false;
                } else {
                    statusDiv.innerHTML = `<span class="text-danger small fw-bold"><i class="fas fa-times-circle me-1"></i> ${msg}</span>`;
                    btn.disabled = true;
                }
                document.getElementById('csvPreviewContainer').classList.remove('d-none');
            }

            function renderStudentPreview(rows) {
                const tableHead = document.querySelector('#previewTable thead');
                const tableBody = document.querySelector('#previewTable tbody');
                
                if (!rows || rows.length === 0) return;

                const headers = rows[0];
                let headHtml = '<tr>';
                headers.forEach(h => headHtml += `<th>${escapeHTML(h)}</th>`);
                headHtml += '</tr>';
                tableHead.innerHTML = headHtml;
                
                let bodyHtml = '';
                // Show max 5 rows
                for(let i=1; i < Math.min(rows.length, 6); i++) {
                    bodyHtml += '<tr>';
                    rows[i].forEach(c => bodyHtml += `<td>${escapeHTML(c)}</td>`);
                    bodyHtml += '</tr>';
                }
                tableBody.innerHTML = bodyHtml;
                document.getElementById('previewCount').innerText = (rows.length - 1) + " rows";
            };

        window.openChangePasswordModal = function(id, name) {
            document.getElementById('cp_student_id').value = id;
            document.getElementById('cp_student_name').innerText = name;
            new bootstrap.Modal(document.getElementById('changePasswordModal')).show();
        };

        // Suspend Modal Helper
        window.openSuspendModal = function(id, currentStatus, reason) {
            document.getElementById('sa_student_id').value = id;
            document.getElementById('sa_reason').value = reason || '';
            
            const typeSelect = document.getElementById('sa_type');
            if (currentStatus === 'suspended') {
                typeSelect.value = 'activate';
                document.getElementById('sa_title').innerHTML = '<i class="fas fa-check-circle me-2 text-success"></i>Activate Account';
                document.getElementById('sa_title').className = 'modal-title text-success';
                document.getElementById('sa_submit').className = 'btn-modal-success';
                document.getElementById('sa_submit').innerText = 'Confirm Activation';
                document.getElementById('sa_reason_div').classList.add('is-hidden');
            } else {
                typeSelect.value = 'suspend';
                document.getElementById('sa_title').innerHTML = '<i class="fas fa-ban me-2 text-danger"></i>Suspend Account';
                document.getElementById('sa_title').className = 'modal-title text-danger';
                document.getElementById('sa_submit').className = 'btn-modal-danger';
                document.getElementById('sa_submit').innerText = 'Confirm Suspension';
                document.getElementById('sa_reason_div').classList.remove('is-hidden');
            }
            new bootstrap.Modal(document.getElementById('suspendAccountModal')).show();
        };

        window.toggleSuspendReason = function() {
            const type = document.getElementById('sa_type').value;
             if (type === 'activate') {
                document.getElementById('sa_reason_div').classList.add('is-hidden');
                document.getElementById('sa_title').className = 'modal-title text-success';
                document.getElementById('sa_title').innerHTML = '<i class="fas fa-check-circle me-2 text-success"></i>Activate Account';
                document.getElementById('sa_submit').className = 'btn-modal-success';
                document.getElementById('sa_submit').innerText = 'Confirm Activation';
             } else {
                document.getElementById('sa_reason_div').classList.remove('is-hidden');
                document.getElementById('sa_title').className = 'modal-title text-danger';
                document.getElementById('sa_title').innerHTML = '<i class="fas fa-ban me-2 text-danger"></i>Suspend Account';
                document.getElementById('sa_submit').className = 'btn-modal-danger';
                document.getElementById('sa_submit').innerText = 'Confirm Suspension';
             }
        };

        // --- Lasso/Marquee & Shift+Click Selection Logic ---
        (function() {
            let isDragging = false;
            let startX, startY;
            let marquee = null;
            let marqueeRule = null;
            let lastSelectedIndex = -1; // For Shift+Click

            const grid = document.getElementById('studentsGrid');
            if (!grid) return;
            function getMarqueeRule() {
                if (marqueeRule) return marqueeRule;
                for (const sheet of Array.from(document.styleSheets)) {
                    let rules;
                    try { rules = sheet.cssRules; } catch (e) { continue; }
                    for (const rule of Array.from(rules || [])) {
                        if (rule.selectorText === '.selection-marquee') {
                            marqueeRule = rule;
                            return marqueeRule;
                        }
                    }
                }
                return null;
            }

            // Handle Mouse Down
            grid.addEventListener('mousedown', function(e) {
                // Only trigger if clicking on the grid background or hold SHIFT
                // Don't trigger if clicking a button, input, or link inside the card
                if (e.target.closest('button, input, a, .card-action-btn')) return;

                const card = e.target.closest('.student-item');
                
                // --- Shift+Click Logic ---
                if (e.shiftKey && lastSelectedIndex !== -1 && card) {
                    e.preventDefault();
                    const items = Array.from(grid.querySelectorAll('.student-item'));
                    const currentIndex = items.indexOf(card);
                    
                    const start = Math.min(lastSelectedIndex, currentIndex);
                    const end = Math.max(lastSelectedIndex, currentIndex);
                    
                    const isSelecting = !card.querySelector('.student-checkbox').checked;

                    for (let i = start; i <= end; i++) {
                        const checkbox = items[i].querySelector('.student-checkbox');
                        if (checkbox) {
                            checkbox.checked = isSelecting;
                            if (typeof window.updateCardSelectionState === 'function') window.updateCardSelectionState(items[i]);
                        }
                    }
                    if (typeof window.updateBulkBtn === 'function') window.updateBulkBtn();
                    return;
                }

                // --- Lasso Start Logic ---
                // REQUIRE SHIFT KEY for dragging (as requested) to allow normal text selection
                if (!e.shiftKey) return;

                isDragging = true;
                startX = e.pageX;
                startY = e.pageY;
                
                if (card) {
                    const items = Array.from(grid.querySelectorAll('.student-item'));
                    lastSelectedIndex = items.indexOf(card);
                }

                // Create marquee element
                marquee = document.createElement('div');
                marquee.className = 'selection-marquee';
                document.body.appendChild(marquee);
                
                document.body.classList.add('noselect');
            });

            // Handle Mouse Move
            window.addEventListener('mousemove', function(e) {
                if (!isDragging || !marquee) return;

                const currentX = e.pageX;
                const currentY = e.pageY;

                const left = Math.min(startX, currentX);
                const top = Math.min(startY, currentY);
                const width = Math.abs(startX - currentX);
                const height = Math.abs(startY - currentY);

                const rule = getMarqueeRule();
                if (rule) {
                    rule['style'].left = left + 'px';
                    rule['style'].top = top + 'px';
                    rule['style'].width = width + 'px';
                    rule['style'].height = height + 'px';
                }

                // Real-time selection preview
                const marqueeRect = marquee.getBoundingClientRect();
                const cards = grid.querySelectorAll('.student-item');
                
                cards.forEach(card => {
                    const cardRect = card.getBoundingClientRect();
                    const isIntersecting = !(marqueeRect.right < cardRect.left || 
                                              marqueeRect.left > cardRect.right || 
                                              marqueeRect.bottom < cardRect.top || 
                                              marqueeRect.top > cardRect.bottom);
                    
                    if (isIntersecting) {
                        card.querySelector('.student-checkbox').checked = true;
                    } 
                    window.updateCardSelectionState(card);
                });
                
                if (typeof window.updateBulkBtn === 'function') window.updateBulkBtn();
            });

            // Handle Mouse Up
            window.addEventListener('mouseup', function() {
                if (!isDragging) return;
                
                isDragging = false;
                if (marquee) {
                    marquee.remove();
                    marquee = null;
                }
                document.body.classList.remove('noselect');
                // Ensure bulk button is perfectly synced at end of drag
                if (typeof window.updateBulkBtn === 'function') window.updateBulkBtn();
            });

            // Helper to sync Card Class with Checkbox
            // (Removed local version, now using global window.updateCardSelectionState)

            // Hook into existing checkbox clicks for visual state
            grid.addEventListener('change', function(e) {
                if (e && e.target && e.target.classList.contains('student-checkbox')) {
                    const item = e.target.closest('.student-item');
                    if (item) {
                        window.updateCardSelectionState(item);
                        lastSelectedIndex = Array.from(grid.querySelectorAll('.student-item')).indexOf(item);
                        // Also sync other Select Alls if applicable
                        if (typeof window.updateBulkBtn === 'function') window.updateBulkBtn();
                    }
                }
            });

            // Initial state sync
            document.querySelectorAll('.student-item').forEach(window.updateCardSelectionState);

            // AUTO-FILTER Trigger for Technologies on load
            const addDeptSelect = document.querySelector('#addStudentForm select[name="department_id"]');
            if (addDeptSelect && addDeptSelect.value !== "") {
                window.filterTechByDept(addDeptSelect.value, 'addStudentForm');
            }

            const editDeptSelect = document.getElementById('edit_department_id');
            if (editDeptSelect && editDeptSelect.value !== "") {
                window.filterTechByDept(editDeptSelect.value, 'editStudentForm');
            }

            // Also trigger when Add Form is shown (in case it was pre-set)
            const addCollapse = document.getElementById('addStudentCollapse');
            if (addCollapse) {
                addCollapse.addEventListener('shown.bs.collapse', function() {
                    const sel = document.querySelector('#addStudentForm select[name="department_id"]');
                    if (sel && sel.value !== "") {
                        window.filterTechByDept(sel.value, 'addStudentForm');
                    }
                });
            }
        })();
    </script>

    <!-- Floating Bulk Action Toolbar -->
    <div id="bulkFloatingToolbar">
        <button type="button" id="floatBtnStatus" class="btn btn-warning btn-sm rounded-pill px-4">
            <i class="fas fa-user-shield me-1"></i> Status
        </button>
        <button type="button" id="floatBtnResetExport" class="btn btn-dark btn-sm rounded-pill px-4">
            <i class="fas fa-key me-1"></i> Export Credentials
        </button>
        <button type="button" id="floatBtnPerf" class="btn btn-primary btn-sm rounded-pill px-4">
            <i class="fas fa-chart-line me-1"></i> <span id="floatPerfText">Marks Entry</span>
        </button>
        
        <?php if ($status_filter === 'graduated'): ?>
        <button type="button" id="floatBtnReenroll" class="btn btn-warning btn-sm rounded-pill px-4">
            <i class="fas fa-undo me-1"></i> <span id="floatPromoteText">Re-Enroll</span>
        </button>
        <?php else: ?>
        <button type="button" id="floatBtnPromote" class="btn btn-info btn-sm rounded-pill px-4 text-white">
            <i class="fas fa-level-up-alt me-1"></i> <span id="floatPromoteText">Promote</span>
        </button>
        <button type="button" id="floatBtnDelete" class="btn btn-danger btn-sm rounded-pill px-4">
            <i class="fas fa-trash-alt me-1"></i> <span id="floatDeleteText">Delete (0)</span>
        </button>
        <?php endif; ?>
    </div>

    <!-- Hidden Submit Button for Actual Delete Form Submission -->
    <button type="submit" id="bulkDeleteBtn" class="d-none" form="bulkForm"></button>

    <!-- Bulk Confirmation Modal -->
    <div class="modal fade" id="bulkConfirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-pro">
            <div class="modal-content">
                <div class="modal-header" id="bulkModalHeader">
                    <h5 class="modal-title" id="bulkModalTitle">Bulk Action</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="bulkModalBody">
                    <!-- Dynamic Content -->
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" id="btnConfirmAction" class="btn btn-danger rounded-pill px-4">
                        <i class="fas fa-radiation me-2"></i>Yes, RESET & EXPORT
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Scripts for Phone Validation and Formatting (Runs on every load) -->
    <script nonce="<?php echo CSP_NONCE; ?>">
        (function() {
            // Global Phone Input Initialization
            const phoneConfig = {
                separateDialCode: true,
                initialCountry: "pk",
                preferredCountries: ["pk", "us", "ae", "gb"],
                utilsScript: "https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/js/utils.js",
            };

            function initPhoneField(id) {
                const el = document.getElementById(id);
                if (!el) return null;
                // If already initialized, destroy and re-init to be safe with AJAX reloads
                const existing = window.intlTelInputGlobals.getInstance(el);
                if (existing) existing.destroy();
                
                const iti = window.intlTelInput(el, phoneConfig);
                el.classList.add('iti-input-active');
                
                const validate = () => {
                    const val = el.value.trim();
                    if (val.length > 0) {
                        if (iti.isValidNumber()) {
                            el.classList.add('is-valid');
                            el.classList.remove('is-invalid');
                        } else {
                            el.classList.add('is-invalid');
                            el.classList.remove('is-valid');
                        }
                    } else {
                        el.classList.remove('is-valid', 'is-invalid');
                    }
                };

                el.addEventListener('keyup', validate);
                el.addEventListener('change', validate);
                el.addEventListener('countrychange', validate);
                
                el.addEventListener('blur', function() {
                    if (iti.isValidNumber()) {
                        el.value = iti.getNumber();
                    }
                });
                
                return iti;
            }

            const addPhoneIti = initPhoneField('add_phone');
            const addParentPhoneIti = initPhoneField('add_parent_phone');
            const editPhoneIti = initPhoneField('edit_phone');
            const editParentPhoneIti = initPhoneField('edit_parent_phone');

            // Form Validation for Add Student
            const addForm = document.getElementById('addStudentForm');
            if (addForm) {
                addForm.addEventListener('submit', function(e) {
                    let valid = true;
                    if (addPhoneIti && document.getElementById('add_phone').value.trim() !== "") {
                        if (!addPhoneIti.isValidNumber()) {
                            showToast("Invalid Student Phone number.", "error");
                            valid = false;
                        } else {
                            document.getElementById('add_phone').value = addPhoneIti.getNumber();
                        }
                    }
                    if (addParentPhoneIti && document.getElementById('add_parent_phone').value.trim() !== "") {
                        if (!addParentPhoneIti.isValidNumber()) {
                            showToast("Invalid Parent Phone number.", "error");
                            valid = false;
                        } else {
                            document.getElementById('add_parent_phone').value = addParentPhoneIti.getNumber();
                        }
                    }
                    if (!valid) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                    }
                });
            }

            // Form Validation for Edit Student
            const editForm = document.getElementById('editStudentForm');
            if (editForm) {
                editForm.addEventListener('submit', function(e) {
                    let valid = true;
                    if (editPhoneIti && document.getElementById('edit_phone').value.trim() !== "") {
                        if (!editPhoneIti.isValidNumber()) {
                            showToast("Invalid Student Phone number.", "error");
                            valid = false;
                        } else {
                            document.getElementById('edit_phone').value = editPhoneIti.getNumber();
                        }
                    }
                    if (editParentPhoneIti && document.getElementById('edit_parent_phone').value.trim() !== "") {
                        if (!editParentPhoneIti.isValidNumber()) {
                            showToast("Invalid Parent Phone number.", "error");
                            valid = false;
                        } else {
                            document.getElementById('edit_parent_phone').value = editParentPhoneIti.getNumber();
                        }
                    }
                    if (!valid) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                    }
                });
            }

            // Expose the setter globally for the editStudent function in script
            window.setEditPhone = function(studentPhone, parentPhone) {
                if (editPhoneIti) editPhoneIti.setNumber(studentPhone || "");
                if (editParentPhoneIti) editParentPhoneIti.setNumber(parentPhone || "");
            };

            // CSP Event Listener Bindings
            document.getElementById('exportBtn')?.addEventListener('click', function() {
                if (typeof exportTableToCSV === 'function') exportTableToCSV('students.csv');
            });
            document.getElementById('add_image_input')?.addEventListener('change', function() {
                if (typeof previewImage === 'function') previewImage(this, 'add_img_preview');
            });
            document.getElementById('add_department_id')?.addEventListener('change', function() {
                if (typeof filterTechByDept === 'function') filterTechByDept(this.value, 'addStudentForm');
            });
            document.getElementById('downloadTemplateBtn')?.addEventListener('click', function() {
                if (typeof downloadStudentTemplate === 'function') downloadStudentTemplate();
            });
            document.getElementById('dropZone')?.addEventListener('click', function(e) {
                if (e.target.closest('#resetImportBtn')) return;
                const input = document.getElementById('csvFileInput');
                if (input) input.click();
            });
            document.getElementById('csvFileInput')?.addEventListener('change', function() {
                if (typeof handleStudentCSV === 'function') handleStudentCSV(this);
            });
            document.getElementById('resetImportBtn')?.addEventListener('click', function(e) {
                if (typeof resetImport === 'function') resetImport(e);
            });
            document.getElementById('btnPromotionHistory')?.addEventListener('click', function() {
                if (typeof showPromotionHistory === 'function') showPromotionHistory();
            });
            document.querySelectorAll('input[name="promote_type"]').forEach(function(el) {
                el.addEventListener('change', function() {
                    if (typeof togglePromoteFields === 'function') togglePromoteFields();
                });
            });
            document.getElementById('perfClass')?.addEventListener('change', function() {
                if (typeof loadStudentsForPerf === 'function') loadStudentsForPerf();
            });
            document.getElementById('btnSubmitBulkPerf')?.addEventListener('click', function() {
                if (typeof submitBulkPerf === 'function') submitBulkPerf();
            });
            document.getElementById('clearSearchIcon')?.addEventListener('click', function() {
                if (typeof clearStudentSearch === 'function') clearStudentSearch();
            });
            ['classFilter', 'sectionFilter', 'statusFilter', 'techFilter', 'studentLimitFilter'].forEach(function(id) {
                document.getElementById(id)?.addEventListener('change', function() {
                    if (typeof filterStudents === 'function') filterStudents(1);
                });
            });
            document.getElementById('edit_image_input')?.addEventListener('change', function() {
                if (typeof previewImage === 'function') previewImage(this, 'edit_img_preview');
            });
            document.getElementById('edit_department_id')?.addEventListener('change', function() {
                if (typeof filterTechByDept === 'function') filterTechByDept(this.value, 'editStudentForm');
            });
            document.getElementById('sa_type')?.addEventListener('change', function() {
                if (typeof toggleSuspendReason === 'function') toggleSuspendReason();
            });

            // Floating toolbar buttons
            document.getElementById('floatBtnStatus')?.addEventListener('click', function() {
                if (typeof openBulkStatusModal === 'function') openBulkStatusModal();
            });
            document.getElementById('floatBtnResetExport')?.addEventListener('click', function() {
                if (typeof confirmBulkResetExport === 'function') confirmBulkResetExport();
            });
            document.getElementById('floatBtnPerf')?.addEventListener('click', function() {
                if (typeof openBulkPerformanceToolkit === 'function') openBulkPerformanceToolkit();
            });
            document.getElementById('floatBtnReenroll')?.addEventListener('click', function() {
                if (typeof showPromoteModal === 'function') showPromoteModal();
            });
            document.getElementById('floatBtnPromote')?.addEventListener('click', function() {
                if (typeof showPromoteModal === 'function') showPromoteModal();
            });
            document.getElementById('floatBtnDelete')?.addEventListener('click', function() {
                if (typeof confirmBulkDelete === 'function') confirmBulkDelete();
            });

            // Event delegation for dynamic elements and student action cards
            document.addEventListener('click', function(e) {
                const editBtn = e.target.closest('.js-btn-edit-student');
                if (editBtn) {
                    if (typeof editStudent === 'function') editStudent(editBtn);
                    return;
                }

                const pageBtn = e.target.closest('.js-student-page');
                if (pageBtn) {
                    e.preventDefault();
                    if (pageBtn.closest('.page-item')?.classList.contains('disabled')) return;
                    if (typeof filterStudents === 'function') filterStudents(parseInt(pageBtn.dataset.page || '1', 10));
                    return;
                }

                const viewBtn = e.target.closest('.js-btn-view-details');
                if (viewBtn) {
                    if (typeof viewStudentDetails === 'function') viewStudentDetails(viewBtn.dataset.username);
                    return;
                }

                const passBtn = e.target.closest('.js-btn-change-pass');
                if (passBtn) {
                    if (typeof openChangePasswordModal === 'function') openChangePasswordModal(passBtn.dataset.studentId, passBtn.dataset.studentName);
                    return;
                }

                const suspendBtn = e.target.closest('.js-btn-suspend');
                if (suspendBtn) {
                    if (typeof openSuspendModal === 'function') openSuspendModal(suspendBtn.dataset.studentId, suspendBtn.dataset.studentStatus);
                    return;
                }

                if (e.target && e.target.id === 'btnApplyGlobalScore') {
                    if (typeof applyGlobalScore === 'function') applyGlobalScore();
                }
            });

            document.addEventListener('change', function(e) {
                if (e.target && e.target.id === 'toggleCustomPass') {
                    const wrap = document.getElementById('customPassWrap');
                    if (wrap) wrap.classList.toggle('d-none', !e.target.checked);
                }
                if (e.target && e.target.id === 'bulkStatusSelect') {
                    if (typeof window.toggleBulkStatusReason === 'function') {
                        window.toggleBulkStatusReason();
                    }
                }
            });
        })();
    </script>
</body>
</html>
