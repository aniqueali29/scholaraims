<?php
ob_start();
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');
require_once('../../includes/security.php');
require_once('../../includes/email_service.php');
header('Content-Type: application/json');

/**
 * Staff Management Controller
 * Handles CRUD operations, resets, and status toggles for staff members.
 * SECURITY: Standardized error masking, atomic limits, and MIME-safe uploads.
 */
class ValidationException extends Exception {}

// 1. Authorization & CSRF Check
if (!checkPermission('staff_management')) {
    die(json_encode(['success' => false, 'message' => 'Unauthorized access. Access denied by server policy.']));
}

$csrf_token = $_POST['csrf_token'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (empty($csrf_token) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token))) {
    die(json_encode(['success' => false, 'message' => 'Security token invalid or session expired. Please refresh the page.']));
}

// ----------------------------------------------------------------------------
// SECURE HELPERS
// ----------------------------------------------------------------------------

/**
 * Standardize JSON Response
 * Clears buffer to prevent HTML leakage (warnings/notices).
 */
function sendJsonResponse($data) {
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/**
 * Robust Database Preparation
 * Throws detailed exception on failure instead of returning false.
 */
function safePrepare($conn, $sql) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $error = $conn->error;
        error_log("Database SQL Error: " . $error . " | SQL: " . $sql);
        throw new Exception("Database preparation failed: " . $error);
    }
    return $stmt;
}

/**
 * Robust Database Execution
 * Throws detailed exception if execution fails.
 */
function safeExecute($stmt) {
    if (!$stmt->execute()) {
        $error = $stmt->error;
        error_log("Database Execution Error: " . $error);
        throw new Exception("Database operation failed: " . $error);
    }
    return true;
}

/**
 * Validate Profile Photo Uploads
 * Enforces size limits and MIME-type integrity.
 */
function validateImage($file) {
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) return false;
    
    // 1. Hard Size Limit: 2MB
    if ($file['size'] > 2 * 1024 * 1024) throw new Exception("Profile photo exceeds 2MB limit. Please compress.");
    
    $allowed_exts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    $allowed_mimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_exts)) throw new Exception("Invalid file type. Only JPG, PNG, WEBP, and GIF allowed.");
    
    // 2. MIME Integrity Check (finfo)
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!in_array($mime, $allowed_mimes)) throw new Exception("Security Alert: File content signature does not match image standards.");
    
    // 3. Genuine Image Structure Check
    if (!@getimagesize($file['tmp_name'])) {
        throw new Exception("Security Alert: Uploaded file is not a valid image format.");
    }
    
    return $ext;
}

/**
 * Atomic Plan Verification
 * Fetches limits based on institution plan_type.
 */
function getInstitutionPlanDetails($conn, $institution_id) {
    $stmt = safePrepare($conn, "SELECT plan_type, institution_name FROM institutions WHERE id = ?");
    $stmt->bind_param("i", $institution_id);
    safeExecute($stmt);
    $data = $stmt->get_result()->fetch_assoc() ?: ['plan_type' => 'free', 'institution_name' => 'Institute'];
    $stmt->close();
    
    $plan = strtolower($data['plan_type'] ?? 'free');
    
    // Secure Whitelist Logic (Point 7)
    $limit = 10; // Secure Fallback
    if ($plan === 'free') $limit = 10;
    elseif ($plan === 'standard') $limit = 30;
    elseif (in_array($plan, ['pro', 'premium', 'unlimited', 'enterprise'])) $limit = 999;
    
    $is_pro = ($limit > 30);
    
    return ['limit' => $limit, 'is_pro' => $is_pro, 'name' => $data['institution_name']];
}

function sanitizePermissions($submitted_perms, $allowed_list) {
    if (!is_array($submitted_perms)) return '';
    
    // Sensitive administrative modules restricted exclusively to super_admin and institution_admin callers
    $admin_only_modules = ['staff_management', 'module_management', 'audit_logs', 'institution_profile', 'sms_monitoring'];
    $caller_role = $_SESSION['role'] ?? '';
    
    if (!in_array($caller_role, ['super_admin', 'institution_admin'])) {
        $allowed_list = array_diff($allowed_list, $admin_only_modules);
    }
    
    $valid = array_intersect($submitted_perms, $allowed_list);
    return implode(',', $valid);
}

// ----------------------------------------------------------------------------
// PRIMARY ACTION HANDLER
// ----------------------------------------------------------------------------

$institution_id = $_SESSION['institution_id'];
$action = $_POST['action'] ?? '';
$allowed_perms = [
    'students', 'attendance', 'edit_past_attendance', 'performance', 'departments', 
    'manage_classes', 'subjects', 'homework', 'online_classes', 'quizzes', 
    'announcements', 'timetable', 'finance', 'registration_form', 
    'registration_records', 'admit_card_builder', 'id_card_builder', 'library', 
    'staff_management', 'audit_logs', 'module_management', 'institution_profile', 'sms_monitoring', 'fee_invoices'
];

/**
 * Validate YYYY-MM-DD format (Optional)
 */
function isValidOptionalDate($date) {
    if (empty($date)) return true;
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

try {
    if ($action === 'create_staff') {
        $conn->begin_transaction();
        
        $planDetails = getInstitutionPlanDetails($conn, $institution_id);        
        $count_stmt = safePrepare($conn, "SELECT COUNT(*) as count FROM users WHERE institution_id = ? AND role NOT IN ('super_admin', 'institution_admin', 'student') FOR UPDATE");
        $count_stmt->bind_param("i", $institution_id);
        safeExecute($count_stmt);
        $current = $count_stmt->get_result()->fetch_assoc()['count'];
        $count_stmt->close();
        
        if ($current >= $planDetails['limit']) {
            throw new ValidationException("Operational Block: Your roster ($current) has reached the limit for your current plan ({$planDetails['limit']} members). Please upgrade.");
        }
        
        // 2. DATA VALIDATION
        $name = trim($_POST['name'] ?? '');
        $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
        
        // Password Strategy: 8-char minimum
        $raw_password = trim($_POST['password'] ?? '');
        if (empty($raw_password)) {
             $raw_password = bin2hex(random_bytes(4)); // Safe 8-char random
        } elseif (strlen($raw_password) < 8) {
             throw new ValidationException("Invalid password: it must be at least 8 characters long.");
        }

        $phone = trim($_POST['phone'] ?? '');
        // 2.1 Backend Phone Validation (Audit Issue 3.3)
        if (!empty($phone) && !preg_match("/^\+?[0-9\s\-]{7,20}$/", $phone)) {
            throw new ValidationException("Invalid phone number format. Please provide a valid contact number.");
        }
        
        $dept_tech = trim($_POST['department_tech'] ?? '');

        if (empty($name) || !$email || empty($phone) || empty($dept_tech)) {
            throw new ValidationException('Required fields missing: Name, Email, Phone, and Department & Technology must be provided.');
        }
        
        // 3. DUPLICATE CHECK (Inside transaction with Lock)
        $check_stmt = safePrepare($conn, "SELECT id FROM users WHERE email = ? FOR UPDATE");
        $check_stmt->bind_param("s", $email);
        safeExecute($check_stmt);
        if ($check_stmt->get_result()->num_rows > 0) throw new ValidationException('This email address is already registered in the system.');
        $check_stmt->close();
        
        // 4. PREPARE CORE FIELDS
        $hashed_password = password_hash($raw_password, PASSWORD_DEFAULT);
        $role = strtolower(trim($_POST['role'] ?? 'staff'));
        if (!in_array($role, ['staff', 'teacher', 'hod', 'coordinator', 'admin', 'institution_admin', 'operator', 'accountant', 'other'])) $role = 'staff';
        
        // Security Guard: Non-admins cannot assign institution_admin or super_admin roles
        if (in_array($role, ['super_admin', 'institution_admin']) && !in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'])) {
            throw new ValidationException("Security Violation: You do not have permission to create accounts with administrator roles.");
        }
        
        // 5. SECURE ACCOUNT GENERATION (Audit Issue 17 - Collision Resistant)
        $user_slug = preg_replace('/[^a-z0-9]/', '', strtolower(explode('@', $email)[0]));
        $max_retries = 5;
        $is_unique = false;
        $username = '';
        
        while (!$is_unique && $max_retries > 0) {
            $username = substr($user_slug, 0, 10) . '_' . bin2hex(random_bytes(4));
            $check_stmt = $conn->prepare("SELECT id FROM users WHERE username = ? FOR UPDATE");
            $check_stmt->bind_param("s", $username);
            safeExecute($check_stmt);
            if ($check_stmt->get_result()->num_rows === 0) {
                $is_unique = true;
            }
            $check_stmt->close();
            $max_retries--;
        }

        if (!$is_unique) {
            throw new Exception("Username generation collision. Please try again.");
        }
        
        $department_id = null;
        if (!empty($dept_tech) && strpos($dept_tech, '|') !== false) {
            $parts = explode('|', $dept_tech);
            $target_dept = (int)$parts[0];
            
            // Ownership Verification (Point 8)
            $d_check = safePrepare($conn, "SELECT id FROM departments WHERE id = ? AND institution_id = ?");
            $d_check->bind_param("ii", $target_dept, $institution_id);
            safeExecute($d_check);
            if ($d_check->get_result()->num_rows > 0) {
                $department_id = $target_dept;
            } else {
                throw new ValidationException("Access Denied: Invalid department selection.");
            }
            $d_check->close();
        }

        $technology_ids = $_POST['technology_ids'] ?? [];
        if (!is_array($technology_ids)) $technology_ids = [];
        $technology_ids = array_values(array_filter(array_map('intval', (array)$technology_ids)));

        // Ownership Verification for Techs (Point 11)
        if (!empty($technology_ids)) {
            $placeholders = implode(',', array_fill(0, count($technology_ids), '?'));
            $t_check = safePrepare($conn, "SELECT COUNT(*) as cnt FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE t.id IN ($placeholders) AND d.institution_id = ?"); // nosemgrep
            $t_check->bind_param(str_repeat('i', count($technology_ids)) . 'i', ...array_values(array_merge($technology_ids, [$institution_id])));
            safeExecute($t_check);
            if ($t_check->get_result()->fetch_assoc()['cnt'] != count($technology_ids)) {
                 throw new ValidationException("Access Denied: One or more selected technologies are invalid.");
            }
            $t_check->close();
        }

        // For backward compatibility and single-tech logic in other modules
        $technology_id = !empty($technology_ids) ? $technology_ids[0] : null;

        // 5. PERMISSIONS SUITE
        $permissions = sanitizePermissions($_POST['permissions'] ?? [], $allowed_perms);

        $profile_photo = null;
        if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
            $validated_ext = validateImage($_FILES['profile_photo']);
            if ($validated_ext) {
                $fileName = 'staff_' . bin2hex(random_bytes(8)) . '.' . $validated_ext;
                if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], '../../uploads/' . $fileName)) {
                    $profile_photo = $fileName;
                } else {
                    throw new Exception("File storage error: Could not save profile photo.");
                }
            }
        }

        // 6. HR DATA MAPPING
        $gender = $_POST['gender'] ?? 'male';
        if (!in_array($gender, ['male', 'female', 'other'])) $gender = 'male';
        
        $employment_type = $_POST['employment_type'] ?? 'full_time';
        if (!in_array($employment_type, ['full_time', 'part_time', 'contract', 'intern'])) $employment_type = 'full_time';
        
        $cnic = trim($_POST['cnic'] ?? '');
        if (!empty($cnic) && !preg_match("/^\d{5}-\d{7}-\d{1}$/", $cnic)) {
            throw new ValidationException("Invalid CNIC format. Expected: XXXXX-XXXXXXX-X");
        }
        
        $joining_date = !empty($_POST['joining_date']) ? $_POST['joining_date'] : null;
        $dob = !empty($_POST['dob']) ? $_POST['dob'] : null;
        
        if (!isValidOptionalDate($joining_date)) throw new ValidationException("Invalid format for Joining Date. Expected YYYY-MM-DD.");
        if (!isValidOptionalDate($dob)) throw new ValidationException("Invalid format for Date of Birth. Expected YYYY-MM-DD.");
        $designation = trim($_POST['designation'] ?? '');
        $base_salary = (float)($_POST['base_salary'] ?? 0);
        if ($base_salary < 0) throw new ValidationException("Base salary cannot be negative.");
        
        $bank_account = substr(trim($_POST['bank_account'] ?? ''), 0, 100); 
        if (!empty($bank_account) && !preg_match("/^[a-zA-Z0-9\s-]+$/", $bank_account)) {
            throw new ValidationException("Invalid bank account format. Use only alphanumeric characters, spaces, and hyphens.");
        }
        $emergency_contact = substr(trim($_POST['emergency_contact'] ?? ''), 0, 50);
        $address = substr(trim($_POST['address'] ?? ''), 0, 255);
        $qualifications = substr(trim($_POST['qualifications'] ?? ''), 0, 255);
        $subjects = substr(trim($_POST['subjects'] ?? ''), 0, 255);

        // 7. MULTI-LAYERED INSERTION
        $ins_sql = "INSERT INTO users (institution_id, name, email, phone, username, password, role, is_verified, permissions, created_at, department_id, technology_id, cnic, joining_date, gender, dob, designation, employment_type, base_salary, bank_account, emergency_contact, address, qualifications, subjects, profile_photo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $ins_stmt = safePrepare($conn, $ins_sql);
        $ins_stmt->bind_param("issssssssiissssssdssssss", $institution_id, $name, $email, $phone, $username, $hashed_password, $role, $is_verified, $permissions, $department_id, $technology_id, $cnic, $joining_date, $gender, $dob, $designation, $employment_type, $base_salary, $bank_account, $emergency_contact, $address, $qualifications, $subjects, $profile_photo);
        
        safeExecute($ins_stmt);
        $new_user_id = $conn->insert_id;
        $ins_stmt->close();

        // 7.1. SAVE MULTIPLE TECHNOLOGIES
        if (!empty($technology_ids)) {
            $tech_stmt = safePrepare($conn, "INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)");
            foreach ($technology_ids as $t_id) {
                $tech_stmt->bind_param("ii", $new_user_id, $t_id);
                safeExecute($tech_stmt);
            }
            $tech_stmt->close();
        }

        // 7.5. AUDIT LOG (Part of Transaction)
        logAdminAction($conn, $institution_id, $_SESSION['email'], "STAFF_ADD", "Created staff account: $name (Email: $email | Role: $role)");

        $conn->commit();

        // 8. COMMUNICATION (After Commit - Point 10)
        try {
            EmailService::sendStaffCredentials($email, $name, $username, $raw_password);
        } catch (Exception $e) { error_log("Welcome Email Fail: " . $e->getMessage()); }

        sendJsonResponse(['success' => true, 'message' => 'Staff account finalized. Login credentials sent to ' . $email, 'email_sent' => true]);
    } elseif ($action === 'update_staff') {
        $id = (int)$_POST['id'];
        
        // Security Guard: Prevent non-admins from editing super_admin or institution_admin accounts
        $s_check = safePrepare($conn, "SELECT role FROM users WHERE id = ? AND institution_id = ?");
        $s_check->bind_param("ii", $id, $institution_id);
        safeExecute($s_check);
        $target_role = $s_check->get_result()->fetch_assoc()['role'] ?? '';
        $s_check->close();

        if (in_array($target_role, ['super_admin', 'institution_admin']) && !in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'])) {
            throw new ValidationException("Security Violation: System administrator accounts cannot be modified via staff management.");
        }

        // 1. VALIDATION
        $name = trim($_POST['name'] ?? '');
        $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
        $phone = trim($_POST['phone'] ?? '');
        $dept_tech = trim($_POST['department_tech'] ?? '');
        
        if (empty($name) || !$email || empty($phone) || empty($dept_tech)) {
            throw new ValidationException('Core profile data (Name, Email, Phone, and Department) are mandatory.');
        }

        // 1.5 DUPLICATE EMAIL CHECK (Guard against autocomplete errors)
        $dup_stmt = safePrepare($conn, "SELECT id FROM users WHERE email = ? AND id != ?");
        $dup_stmt->bind_param("si", $email, $id);
        $dup_stmt->execute();
        if ($dup_stmt->get_result()->num_rows > 0) throw new ValidationException("The email address provided is already in use by another account.");
        $dup_stmt->close();

        // 2. DATA PREP
        $gender = $_POST['gender'] ?? 'male';
        if (!in_array($gender, ['male', 'female', 'other'])) $gender = 'male';
        
        $employment_type = $_POST['employment_type'] ?? 'full_time';
        if (!in_array($employment_type, ['full_time', 'part_time', 'contract', 'intern'])) $employment_type = 'full_time';

        // Role & Permission Handling
        $role = strtolower(trim($_POST['role'] ?? 'staff'));
        if (!in_array($role, ['staff', 'teacher', 'hod', 'coordinator', 'admin', 'institution_admin', 'operator', 'accountant', 'other'])) $role = 'staff';

        // Security Guard: Non-admins cannot assign institution_admin or super_admin roles
        if (in_array($role, ['super_admin', 'institution_admin']) && !in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'])) {
            throw new ValidationException("Security Violation: You do not have permission to assign administrator roles.");
        }

        $department_id = null;
        if (!empty($dept_tech) && strpos($dept_tech, '|') !== false) {
            $parts = explode('|', $dept_tech);
            $target_dept = (int)$parts[0];
            
            // Ownership Verification (Fixing Audit Point: update_staff dept check)
            $d_check = safePrepare($conn, "SELECT id FROM departments WHERE id = ? AND institution_id = ?");
            $d_check->bind_param("ii", $target_dept, $institution_id);
            safeExecute($d_check);
            if ($d_check->get_result()->num_rows > 0) {
                $department_id = $target_dept;
            } else {
                throw new ValidationException("Access Denied: Invalid department selection.");
            }
            $d_check->close();
        }

        $technology_ids = $_POST['technology_ids'] ?? [];
        if (!is_array($technology_ids)) $technology_ids = [];
        $technology_ids = array_map('intval', $technology_ids);
        $technology_ids = array_filter($technology_ids);

        // Technology Ownership Verification (Audit Fix)
        if (!empty($technology_ids)) {
            $placeholders = implode(',', array_fill(0, count($technology_ids), '?'));
            $t_check = safePrepare($conn, "SELECT COUNT(*) as cnt FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE t.id IN ($placeholders) AND d.institution_id = ?");
            $t_check->bind_param(str_repeat('i', count($technology_ids)) . 'i', ...array_merge($technology_ids, [$institution_id]));
            safeExecute($t_check);
            if ($t_check->get_result()->fetch_assoc()['cnt'] != count($technology_ids)) {
                 throw new ValidationException("Access Denied: One or more selected technologies are invalid.");
            }
            $t_check->close();
        }

        // For backward compatibility
        $technology_id = !empty($technology_ids) ? $technology_ids[0] : null;

        $cnic = trim($_POST['cnic'] ?? '');
        if (!empty($cnic) && !preg_match("/^\d{5}-\d{7}-\d{1}$/", $cnic)) {
            throw new ValidationException("Invalid CNIC format. Expected: XXXXX-XXXXXXX-X");
        }

        $dob = !empty($_POST['dob']) ? $_POST['dob'] : null;
        $joining_date = !empty($_POST['joining_date']) ? $_POST['joining_date'] : null;
        
        if (!isValidOptionalDate($joining_date)) throw new ValidationException("Invalid format for Joining Date. Expected YYYY-MM-DD.");
        if (!isValidOptionalDate($dob)) throw new ValidationException("Invalid format for Date of Birth. Expected YYYY-MM-DD.");
        
        $designation = trim($_POST['designation'] ?? '');
        $base_salary = (float)($_POST['base_salary'] ?? 0);
        if ($base_salary < 0) throw new ValidationException("Base salary cannot be negative.");

        $bank_account = substr(trim($_POST['bank_account'] ?? ''), 0, 100);
        if (!empty($bank_account) && !preg_match("/^[a-zA-Z0-9\s-]+$/", $bank_account)) {
            throw new ValidationException("Invalid bank account format.");
        }

        $emergency_contact = trim($_POST['emergency_contact'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $qualifications = trim($_POST['qualifications'] ?? '');
        $subjects = trim($_POST['subjects'] ?? '');

        // 4. PHOTO CLEANUP & UPDATE
        $photo_sql = "";
        $photo_params = [];
        $photo_types = "";
        if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
            $validated_ext = validateImage($_FILES['profile_photo']);
            if ($validated_ext) {
                // Fetch old photo for disk cleanup
                $old_stmt = safePrepare($conn, "SELECT profile_photo FROM users WHERE id = ? AND institution_id = ?");
                $old_stmt->bind_param("ii", $id, $institution_id);
                safeExecute($old_stmt);
                $old_photo = $old_stmt->get_result()->fetch_assoc()['profile_photo'] ?? '';
                $old_stmt->close();

                $fileName = 'staff_upd_' . bin2hex(random_bytes(8)) . '.' . $validated_ext;
                if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], '../../uploads/' . $fileName)) {
                    $photo_sql = ", profile_photo = ?";
                    $photo_params[] = $fileName;
                    $photo_types = "s";

                    // Remove orphaned file (Safe Path Validation - Point 6)
                    $is_placeholder = in_array(strtolower($old_photo), ['staff', 'default', 'avatar', 'user', 'none']);
                    if (!empty($old_photo) && !$is_placeholder) {
                        $up_dir = realpath('../../uploads');
                        $safe_file = basename($old_photo);
                        $full_path = realpath($up_dir . '/' . $safe_file);
                        if ($up_dir && $full_path && strpos($full_path, $up_dir) === 0 && file_exists($full_path)) {
                            if (!@unlink($full_path)) error_log("Orphaned File Delete Failure: $full_path"); // nosemgrep
                        }
                    }
                }
            }
        }

        // 4.5 ROLE-CHANGE PERMISSION RESET
        // If the role is being changed, we clear specific permission overrides 
        // to ensure the new dynamic role-based permissions take effect immediately.
        $curr_stmt = safePrepare($conn, "SELECT role FROM users WHERE id = ? AND institution_id = ?");
        $curr_stmt->bind_param("ii", $id, $institution_id);
        safeExecute($curr_stmt);
        $old_role = $curr_stmt->get_result()->fetch_assoc()['role'] ?? '';
        $curr_stmt->close();

        $perm_reset_sql = "";
        if ($role !== $old_role) {
            $perm_reset_sql = ", permissions = ''";
        }

        $conn->begin_transaction();

        // ALTER TABLE removed (Point 3) - Schema migrations should never happen in request cycle.

        // 5. EXECUTION
        $upd_sql = "UPDATE users SET name = ?, email = ?, phone = ?, role = ?, department_id = ?, technology_id = ?, cnic = ?, joining_date = ?, gender = ?, dob = ?, designation = ?, employment_type = ?, base_salary = ?, bank_account = ?, emergency_contact = ?, address = ?, qualifications = ?, subjects = ? $perm_reset_sql $photo_sql WHERE id = ? AND institution_id = ?";
        $stmt = safePrepare($conn, $upd_sql);
        
        $core_params = [$name, $email, $phone, $role, $department_id, $technology_id, $cnic, $joining_date, $gender, $dob, $designation, $employment_type, $base_salary, $bank_account, $emergency_contact, $address, $qualifications, $subjects];
        $bind_params = array_merge($core_params, $photo_params, [$id, $institution_id]);
        $bind_types = "ssssiissssssdsssss" . $photo_types . "ii";
        
        $stmt->bind_param($bind_types, ...$bind_params);
        safeExecute($stmt);
        $affected = $stmt->affected_rows;
        $stmt->close();

        // Success is guaranteed if we reached here without exception from safeExecute
        
        // 5.1 UPDATE TECHNOLOGIES
        $del_tech = safePrepare($conn, "DELETE FROM user_technologies WHERE user_id = ?");
        $del_tech->bind_param("i", $id);
        safeExecute($del_tech);
        $del_tech->close();
        if (!empty($technology_ids)) {
            $tech_stmt = safePrepare($conn, "INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)");
            foreach ($technology_ids as $t_id) {
                $tech_stmt->bind_param("ii", $id, $t_id);
                safeExecute($tech_stmt);
            }
            $tech_stmt->close();
        }

        logAdminAction($conn, $institution_id, $_SESSION['email'], "STAFF_EDIT", "Updated profile for staff: $name (Email: $email | ID: $id)");

        $conn->commit();

        $response = ['success' => true, 'message' => 'Staff profile updated successfully.'];
        if ($id === (int)$_SESSION['user_id'] && !empty($photo_params[0])) {
            $newPhotoPath = '../../uploads/' . basename($photo_params[0]);
            $response['profile_photo_url'] = 'api/view_attachment.php?file=' . rawurlencode(basename($photo_params[0])) . '&v=' . (is_file($newPhotoPath) ? filemtime($newPhotoPath) : time());
        }
        sendJsonResponse($response);
    } elseif ($action === 'update_permissions') {
        $conn->begin_transaction();
        $id = (int)$_POST['id'];

        // Self-targeting guard: Non-admins cannot modify their own active permissions
        if ($id == $_SESSION['user_id'] && !in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'])) {
            sendJsonResponse(['success' => false, 'message' => 'Security Violation: You cannot modify module permissions for your own active account.']);
        }

        $permissions = sanitizePermissions($_POST['permissions'] ?? [], $allowed_perms);

        // Security Guard (Point 4): Prevent modifying high-privileged accounts via staff management
        $s_check = safePrepare($conn, "SELECT role FROM users WHERE id = ? AND institution_id = ?");
        $s_check->bind_param("ii", $id, $institution_id);
        $s_check->execute();
        $target_role = $s_check->get_result()->fetch_assoc()['role'] ?? '';
        $s_check->close();

        if (in_array($target_role, ['super_admin', 'institution_admin'])) {
            sendJsonResponse(['success' => false, 'message' => 'Security Violation: System administrator accounts cannot be modified via this panel.']);
        }

        $stmt = safePrepare($conn, "UPDATE users SET permissions = ? WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("sii", $permissions, $id, $institution_id);
        
        safeExecute($stmt);
        // Fetch name for logging
        $n_stmt = safePrepare($conn, "SELECT name, email FROM users WHERE id = ?");
        $n_stmt->bind_param("i", $id); 
        safeExecute($n_stmt);
        $u_data = $n_stmt->get_result()->fetch_assoc();
        $u_name = $u_data['name'] ?? 'Unknown';
        $u_email = $u_data['email'] ?? 'N/A';
        $n_stmt->close();

        logAdminAction($conn, $institution_id, $_SESSION['email'], "STAFF_PERM_UPDATE", "Updated module permissions for: $u_name (Email: $u_email)");
        
        $conn->commit();
        sendJsonResponse(['success' => true, 'message' => 'Permissions updated successfully.']);
    } elseif ($action === 'toggle_block') {
        $id = (int)$_POST['id'];
        if ($id == $_SESSION['user_id']) throw new Exception("Security Violation: Target is current active session.");

        $conn->begin_transaction();
        
        // 1. Atomic flip using FOR UPDATE to prevent race conditions
        $q_stmt = safePrepare($conn, "SELECT blocked, name, email FROM users WHERE id = ? AND institution_id = ? FOR UPDATE");
        $q_stmt->bind_param("ii", $id, $institution_id);
        safeExecute($q_stmt);
        $curr = $q_stmt->get_result()->fetch_assoc();
        $q_stmt->close();

        if (!$curr) throw new ValidationException("Target account not found.");
        $new_status = (int)!$curr['blocked'];

        // 2. Execute update
        $stmt = safePrepare($conn, "UPDATE users SET blocked = ? WHERE id = ? AND institution_id = ? AND role NOT IN ('super_admin', 'institution_admin', 'student')");
        $stmt->bind_param("iii", $new_status, $id, $institution_id);
        safeExecute($stmt);

        if ($stmt->affected_rows > 0) {
            $stmt->close();
            
            $u_name = $curr['name'] ?? 'Unknown';
            $u_email = $curr['email'] ?? 'N/A';

            $status_label = $new_status ? 'Blocked' : 'Unblocked';
            logAdminAction($conn, $institution_id, $_SESSION['email'], "STAFF_STATUS_TOGGLE", "$status_label access for: $u_name (Email: $u_email)");

            $conn->commit();
            sendJsonResponse(['success' => true, 'blocked' => $new_status]);
        } else {
             throw new Exception("Status toggle failed: Record might be restricted or super-admin protected.");
        }
    } elseif ($action === 'get_staff') {
        $id = (int)$_POST['id'];
        // Restricted fields (Point 5): Removed sensitive HR data from general fetch, but included here for authorized editing
        $stmt = safePrepare($conn, "SELECT id, name, email, phone, role, permissions, department_id, technology_id, designation, employment_type, profile_photo, joining_date, gender, dob, base_salary, bank_account, address, qualifications, subjects, emergency_contact FROM users WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $id, $institution_id);
        safeExecute($stmt);
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        if ($row) {
            // Security Guard: Prevent non-admins from fetching admin accounts
            if (in_array($row['role'], ['super_admin', 'institution_admin']) && !in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'])) {
                throw new ValidationException("Access Denied: Administrator profile data is restricted.");
            }

            $row['permissions'] = !empty($row['permissions']) ? explode(',', $row['permissions']) : [];
            
            if (empty($row['permissions'])) {
                $r_stmt = safePrepare($conn, "SELECT permissions FROM roles WHERE role_slug = ? AND institution_id = ?");
                $r_stmt->bind_param("si", $row['role'], $institution_id);
                safeExecute($r_stmt);
                $r_res = $r_stmt->get_result()->fetch_assoc();
                if ($r_res) {
                    $row['permissions'] = ($r_res['permissions'] === 'all') ? $allowed_perms : explode(',', $r_res['permissions']);
                }
                $r_stmt->close();
            }

            // Fetch technology IDs
            $t_ids = [];
            $t_stmt = safePrepare($conn, "SELECT technology_id FROM user_technologies WHERE user_id = ?");
            $t_stmt->bind_param("i", $id);
            safeExecute($t_stmt);
            $t_res = $t_stmt->get_result();
            while ($t_row = $t_res->fetch_assoc()) {
                $t_ids[] = (int)$t_row['technology_id'];
            }
            $t_stmt->close();
            $row['technology_ids'] = $t_ids;

            sendJsonResponse(['success' => true, 'data' => $row]);
        } else {
            throw new ValidationException("Staff record not found or access restricted.");
        }
    } elseif ($action === 'reset_password') {
        $id = (int)$_POST['id'];
        $conn->begin_transaction();
        
        // Enforce 8-char reset security
        $raw_pw = trim($_POST['new_password'] ?? '');
        if (empty($raw_pw)) {
            $raw_pw = bin2hex(random_bytes(4));
        } elseif (strlen($raw_pw) < 8) {
            throw new ValidationException("Invalid custom password: it must be at least 8 characters long.");
        }
        $hashed = password_hash($raw_pw, PASSWORD_DEFAULT);
        
        $u_stmt = safePrepare($conn, "SELECT email, name, username, role FROM users WHERE id = ? AND institution_id = ?");
        $u_stmt->bind_param("ii", $id, $institution_id);
        safeExecute($u_stmt);
        $user = $u_stmt->get_result()->fetch_assoc();
        $u_stmt->close();
        
        if (!$user) throw new ValidationException("Validation failed: Target account not found.");
        
        // Security Guard: Prevent non-admins from resetting administrator passwords
        if (in_array($user['role'], ['super_admin', 'institution_admin']) && !in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'])) {
            throw new ValidationException("Security Violation: Administrator account passwords cannot be reset via staff management.");
        }
        
        $upd = safePrepare($conn, "UPDATE users SET password = ? WHERE id = ? AND institution_id = ?");
        $upd->bind_param("sii", $hashed, $id, $institution_id);
        
        safeExecute($upd);
        logAdminAction($conn, $institution_id, $_SESSION['email'], "STAFF_PASSWORD_RESET", "Reset password for staff: {$user['name']} (Email: {$user['email']})");
        
        $conn->commit();
        
        // Send email AFTER commit (Point 10)
        try {
            EmailService::sendStaffPasswordReset($user['email'], $user['name'], $raw_pw, $_SESSION['name'] ?? 'Administrator');
        } catch (Exception $e) { error_log("Reset Email Fail: " . $e->getMessage()); }
        
        sendJsonResponse(['success' => true, 'message' => 'Credentials reset. New password sent to account email.', 'email_sent' => true]);
    } elseif ($action === 'delete_staff') {
        $id = (int)$_POST['id'];
        if ($id == $_SESSION['user_id']) throw new ValidationException("Security Violation: Unauthorized attempt to delete current active session.");

        $conn->begin_transaction();
        
        // 1. Fetch staff info for logging and asset cleanup
        $p_stmt = safePrepare($conn, "SELECT name, email, profile_photo FROM users WHERE id = ? AND institution_id = ?");
        $p_stmt->bind_param("ii", $id, $institution_id);
        safeExecute($p_stmt);
        $staff_data = $p_stmt->get_result()->fetch_assoc();
        $p_stmt->close();

        if ($staff_data) {
            $staff_photo = $staff_data['profile_photo'] ?? '';
            $staff_name = $staff_data['name'] ?? 'Unknown';
            $staff_email = $staff_data['email'] ?? 'N/A';

            // 2. Atomic Delete
            $stmt = safePrepare($conn, "DELETE FROM users WHERE id = ? AND institution_id = ? AND role NOT IN ('super_admin', 'institution_admin', 'student')");
            $stmt->bind_param("ii", $id, $institution_id);
            safeExecute($stmt);
            
            if ($stmt->affected_rows > 0) {
                logAdminAction($conn, $institution_id, $_SESSION['email'], "STAFF_DELETE", "Permanently removed staff: $staff_name (Email: $staff_email | ID: $id)");

                // Restore Photo Deletion (Safe Path Validation - Point 6)
                $is_placeholder = in_array(strtolower($staff_photo), ['staff', 'default', 'avatar', 'user', 'none']);
                if (!empty($staff_photo) && !$is_placeholder) {
                    $up_dir = realpath('../../uploads');
                    $safe_file = basename($staff_photo);
                    $full_path = realpath($up_dir . '/' . $safe_file);
                    if ($up_dir && $full_path && strpos($full_path, $up_dir) === 0 && file_exists($full_path)) {
                        @unlink($full_path); // nosemgrep
                    }
                }

                // NEW: WIPE HASHED AVATARS (The Ghost Fix)
                if (!empty($staff_email)) {
                    $email_hash = md5($staff_email);
                    $avatar_dir = realpath('../../uploads/avatars');
                    $exts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                    foreach ($exts as $ext) {
                        $target_avatar = realpath($avatar_dir . '/' . $email_hash . '.' . $ext);
                        if ($avatar_dir && $target_avatar && strpos($target_avatar, $avatar_dir) === 0 && file_exists($target_avatar)) {
                            if (!@unlink($target_avatar)) error_log("Avatar Wipe Failure: $target_avatar"); // nosemgrep
                        }
                    }
                }
                $stmt->close(); 
                $conn->commit();
                sendJsonResponse(['success' => true, 'message' => 'Staff record and associated assets permanently removed.']);
            } else { throw new Exception("Deletion failure: Target record could not be removed."); }
        } else { throw new ValidationException("Deletion failed: Target not found or restricted."); }
    } elseif ($action === 'get_role_permissions') {
        $role_slug = $_POST['role_slug'] ?? '';
        if (empty($role_slug)) throw new ValidationException("Missing Role Identifier.");
        
        $stmt = safePrepare($conn, "SELECT permissions FROM roles WHERE role_slug = ? AND institution_id = ?");
        $stmt->bind_param("si", $role_slug, $institution_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        if ($res) {
            $perms = !empty($res['permissions']) ? explode(',', $res['permissions']) : [];
            // Handle 'all' keyword for admin-like roles
            if ($res['permissions'] === 'all') {
                $perms = $allowed_perms;
            }
            sendJsonResponse(['success' => true, 'permissions' => $perms]);
        } else {
            sendJsonResponse(['success' => true, 'permissions' => []]);
        }
    }

} catch (ValidationException $e) {
    if (isset($conn)) @$conn->rollback();
    sendJsonResponse(['success' => false, 'message' => $e->getMessage()]);
} catch (Exception $e) {
    if (isset($conn)) @$conn->rollback();
    error_log("Staff API System Error: " . $e->getMessage());
    sendJsonResponse(['success' => false, 'message' => "A system failure occurred. Reference: StaffAPI-" . time()]);
}
