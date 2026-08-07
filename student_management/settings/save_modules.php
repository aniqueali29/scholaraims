<?php
define('SUPPRESS_ERROR_HANDLER', true);
ini_set('display_errors', 0);

header('Content-Type: application/json');
require_once('../../includes/security_headers.php');
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');

// 1. AUTHENTICATION CHECK
if (!isset($_SESSION['user_id'])) {
    die(json_encode(['success' => false, 'message' => 'Session expired. Please login again.']));
}

// 2. CSRF VALIDATION (Must be before any DB lookup)
$csrf_token = $_POST['csrf_token'] ?? '';
if (empty($csrf_token) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
    die(json_encode(['success' => false, 'message' => 'Security token invalid. Please refresh the page.']));
}

// 3. AUTHORIZATION CHECK
// ACCESS CONTROL: Authorized staff with 'module_management' permission.
if (!checkPermission('module_management')) {
    echo json_encode(['success' => false, 'message' => "Access Denied: Administrative privileges required."]);
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = $institution['id'];

$action = $_POST['action'] ?? '';

if ($action === 'update_modules') {
    $modules_str = trim($_POST['modules'] ?? '');
    $modules_list = array_filter(array_unique(explode(',', $modules_str)));

    // 4. WHITELIST VALIDATION (Security + Logic)
    $allowed_modules = [
        'students', 'attendance', 'performance', 'finance', 'academics', 'registration', 
        'admit_cards', 'id_cards', 'qr_generator', 'announcements', 'core_setup', 'timetable',
        'homework', 'quizzes', 'online_classes', 'registration_form', 
        'registration_records', 'admit_card_builder', 'id_card_builder', 'departments', 
        'manage_classes', 'subjects', 'sms_pro', 'staff_management', 
        'module_management', 'audit_logs', 'institution_profile', 'fee_invoices',
        'library', 'library_books', 'library_transactions', 'student_library', 'staff_library'
    ];
    
    // Decouple input from DB: Filter against whitelist
    $validated_modules = array_intersect($modules_list, $allowed_modules);
    
    // 5. ENFORCE DEPENDENCIES (Audit Issue 5)
    $parent_map = [
        'fee_invoices' => 'finance',
        'homework' => 'academics',
        'quizzes' => 'academics',
        'online_classes' => 'academics',
        'registration_form' => 'registration',
        'registration_records' => 'registration',
        'admit_card_builder' => 'admit_cards',
        'id_card_builder' => 'id_cards',
        'departments' => 'core_setup',
        'manage_classes' => 'core_setup',
        'subjects' => 'core_setup',
        'library_books' => 'library',
        'library_transactions' => 'library',
        'student_library' => 'library',
        'staff_library' => 'library'
    ];

    foreach ($validated_modules as $mod) {
        if (isset($parent_map[$mod])) {
            $parent = $parent_map[$mod];
            if (!in_array($parent, $validated_modules)) {
                $validated_modules[] = $parent;
            }
        }
    }
    
    // Core Enforcement: Always keep 'students' enabled
    if (!in_array('students', $validated_modules)) {
        $validated_modules[] = 'students';
    }
    
    $final_modules_str = implode(',', array_unique($validated_modules));

    try {
        $stmt = $conn->prepare("UPDATE institutions SET enabled_modules = ? WHERE id = ?");
        if (!$stmt) {
             throw new Exception("Module configuration preparation error.");
        }
        $stmt->bind_param("si", $final_modules_str, $institution_id);

        if ($stmt->execute()) {
            $user_id = $_SESSION['user_id'];
            $event = "Global module configuration updated to: [" . $final_modules_str . "]";
            
            // CRITICAL: Clear session cache to force reload on next page load
            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }
            
            // Standardized Audit Log
            logAdminAction($conn, $institution_id, $_SESSION['email'], "MODULE_CONFIG_UPDATE", "Global module configuration updated to: [" . $final_modules_str . "]");
            
            $stmt->close();
            die(json_encode(['success' => true, 'message' => 'Module configuration synchronized.']));
        } else {
            error_log($stmt->error);
            $stmt->close();
            die(json_encode(['success' => false, 'message' => 'Failed to persist module state.']));
        }
    } catch (Exception $e) {
        error_log("Critical Module Management error: " . $e->getMessage());
        // NO SELECT DATABASE() - Clean generic response
        echo json_encode(['success' => false, 'message' => 'An internal server error occurred while saving configuration.']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid action requested.']);
}
?>
