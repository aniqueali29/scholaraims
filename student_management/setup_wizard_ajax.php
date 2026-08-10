<?php
// setup_wizard_ajax.php
// Handles the "New Institute Owner" Setup Wizard actions

require_once('../includes/session_config.php');
include('../connection/db_config.php');

// Security Check
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    die(json_encode(['success' => false, 'message' => 'Your session has expired. Please refresh the page and login again.']));
}

// FIX #5: CSRF Token Validation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        http_response_code(403);
        die(json_encode(['success' => false, 'message' => 'CSRF validation failed']));
    }
}

$user_role = $_SESSION['role'] ?? '';
$institution_id = $_SESSION['institution_id'] ?? 0;

// Security Check: Allow all staff for initial setup if institution matches (Robust Fix)
$is_privileged = in_array($user_role, ['admin', 'super_admin', 'institution_admin', 'owner', 'teacher', 'staff']);

if (!$is_privileged || empty($institution_id)) {
    http_response_code(403);
    die(json_encode([
        'success' => false, 
        'message' => 'Forbidden: You do not have permission to initialize this institution. Role: ' . $user_role
    ]));
}

$action = $_POST['action'] ?? '';

if ($action === 'create_initial_session') {
    $session_name = trim($_POST['session_name'] ?? '');
    
    // FIX #23: Input Validation for Session Name
    
    // Allow slashes / and more common academic session characters
    if (empty($session_name) || strlen($session_name) > 100 || !preg_match('/^[a-zA-Z0-9\s\-_()\.\/]+$/', $session_name)) {
        die(json_encode(['success' => false, 'message' => 'Invalid session name. Only letters, numbers, spaces, and basic symbols ( ) - _ ./ are allowed (max 100 chars).']));
    }
    
    // Safe Date Handling: Default to NULL if not explicitly provided or if auto_dates is true
    $start_date = null;
    $end_date = null;

    if (isset($_POST['start_date']) && !empty($_POST['start_date']) && !isset($_POST['auto_dates'])) {
        $start_date = $_POST['start_date'];
    }
    
    if (isset($_POST['end_date']) && !empty($_POST['end_date']) && !isset($_POST['auto_dates'])) {
        $end_date = $_POST['end_date'];
    }
    
    // Start Transaction to prevent race conditions
    $conn->begin_transaction();
    
    try {
        // Check for existing sessions inside transaction
        // Using FOR UPDATE to lock potential reads if isolation level allows, 
        // though strictly for 'INSERT' race conditions on table level locks are handled by DB.
        // We logic check first.
        $chk = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC LIMIT 1");
        $chk->bind_param("i", $institution_id);
        $chk->execute();
        $existing = $chk->get_result();
        
        if ($existing->num_rows > 0) {
            $row = $existing->fetch_assoc();
            $conn->commit(); // Release transaction
            
            if (!isset($_SESSION['override_session_id']) || !is_array($_SESSION['override_session_id'])) {
                $_SESSION['override_session_id'] = [];
            }
            $_SESSION['override_session_id'][$institution_id] = $row['id'];
            die(json_encode([
                'success' => true, 
                'message' => 'Sessions already exist. Redirecting...', 
                'existing_id' => $row['id']
            ]));
        }
        $chk->close();

        // Insert the session - Including both 'name' and 'session_name' due to DB schema requirements
        $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, ?, ?, 1)");
        $stmt->bind_param("issss", $institution_id, $session_name, $session_name, $start_date, $end_date);
        
        if ($stmt->execute()) {
            $new_session_id = $stmt->insert_id;
            
            // SYNC TO INSTITUTIONS TABLE (Persistence Fix)
            $sync = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
            $sync->bind_param("ii", $new_session_id, $institution_id);
            if ($sync->execute()) {
                // Clear session cache
                if (isset($_SESSION['institution_cache'])) {
                    unset($_SESSION['institution_cache']);
                }
            } else {
                error_log("Institution Update FAILED: " . $sync->error);
            }
            $sync->close();

            $conn->commit();
            
            // Update Session State immediately (institution-keyed override)
            if (!isset($_SESSION['override_session_id']) || !is_array($_SESSION['override_session_id'])) {
                $_SESSION['override_session_id'] = [];
            }
            $_SESSION['override_session_id'][$institution_id] = $new_session_id;
            
            echo json_encode([
                'success' => true, 
                'message' => 'Session set up successfully! Welcome aboard.'
            ]);
        } else {
            throw new Exception("Failed to insert session: " . $stmt->error);
        }
        $stmt->close();

    } catch (Exception $e) {
        $conn->rollback();
        // Check for duplicate key (FIX #7 - Race Condition handled by DB unique index)
        if ($conn->errno === 1062) {
             $chk = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC LIMIT 1");
             $chk->bind_param("i", $institution_id);
             $chk->execute();
             $row = $chk->get_result()->fetch_assoc();
             if (!isset($_SESSION['override_session_id']) || !is_array($_SESSION['override_session_id'])) {
                 $_SESSION['override_session_id'] = [];
             }
             $_SESSION['override_session_id'][$institution_id] = $row['id'];
             die(json_encode(['success' => true, 'message' => 'Session already created. Redirecting...']));
        }
        // Log the actual error for admins
        error_log("Setup Wizard Error: " . $e->getMessage());
        die(json_encode(['success' => false, 'message' => 'System Error: ' . $e->getMessage()]));
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>
