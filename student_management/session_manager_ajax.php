<?php
ob_start(); // Buffer output to catch any stray includes/notices immediately
// Security headers and error reporting
error_reporting(E_ALL & ~E_NOTICE); 
ini_set('display_errors', 0); // Keep 0 for JSON responses, but keep reporting active for logs

require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/email_service.php');
require_once('../includes/app_context.php');

// Helper to ensure clean JSON output
function sendJsonResponse($data, $code = 200) {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// CSRF Protection (FIX #5)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        sendJsonResponse(['success' => false, 'message' => 'CSRF validation failed'], 403);
    }
}

// Security Check
if (empty($_SESSION['user_id']) || empty($_SESSION['email'])) {
    sendJsonResponse(['success' => false, 'message' => 'Session expired. Please log in again.'], 401);
}

$user_role = $_SESSION['role'] ?? '';

// FIX #7: Hardened Role Check - Strictly separate students from other roles
if ($user_role === 'student') {
    if (empty($_SESSION['student_id'])) {
        sendJsonResponse(['success' => false, 'message' => 'Forbidden: Profile missing'], 403);
    }
} else if (empty($user_role)) {
    sendJsonResponse(['success' => false, 'message' => 'Forbidden: Access denied'], 403);
}

$institution_id = 0;
if (isset($conn) && !$conn->connect_error) {
    $u_id = (int) $_SESSION['user_id'];
    $u_chk = $conn->prepare("SELECT institution_id FROM users WHERE id = ?");
    $u_chk->bind_param("i", $u_id);
    $u_chk->execute();
    $u_res = $u_chk->get_result();
    if ($row = $u_res->fetch_assoc()) {
        $institution_id = $row['institution_id'];
    }
    $u_chk->close();
}

if ($institution_id == 0) {
    sendJsonResponse(['success' => false, 'message' => 'Institution not found'], 404);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'get_all_sessions') {
    $sessions = [];
    $stmt = $conn->prepare(
        "SELECT id, name, is_active, start_date, end_date FROM academic_sessions WHERE institution_id = ? ORDER BY start_date DESC"
    );
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $sessions[] = $row;
    }

    // Use the canonical resolver so the dropdown pre-selects the true effective session
    $current_active_id = getEffectiveSessionId($conn, $institution_id);

    sendJsonResponse(['sessions' => $sessions, 'active_id' => $current_active_id]);
    
} elseif ($action === 'create_session') {
    $name = trim($_POST['name'] ?? '');
    
    if (!in_array($_SESSION['role'], ['admin', 'super_admin', 'institution_admin'])) {
         sendJsonResponse(['success' => false, 'message' => 'Unauthorized: Only admins can create sessions'], 403);
    }
    
    if (empty($name)) {
        sendJsonResponse(['success' => false, 'message' => 'Session name is required'], 400);
    }
    
    $chk = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND name = ?");
    $chk->bind_param("is", $institution_id, $name);
    $chk->execute();
    if ($chk->get_result()->num_rows > 0) {
        sendJsonResponse(['success' => false, 'message' => 'Session already exists'], 409);
    }
    
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
    $stmt->bind_param("iss", $institution_id, $name, $name);
    if ($stmt->execute()) {
        logAdminAction($conn, $institution_id, $_SESSION['email'], "SESSION_CREATE", "Created new academic session: $name");
        sendJsonResponse(['success' => true, 'message' => 'Session created']);
    } else {
        sendJsonResponse(['success' => false, 'message' => 'DB Error'], 500);
    }
    
} elseif ($action === 'switch_session') {
    $session_id = intval($_POST['session_id'] ?? 0);

    if ($session_id === 0) {
        // Auto Active — clear the browser-session override for this institution
        if (isset($_SESSION['override_session_id'][$institution_id])) {
            unset($_SESSION['override_session_id'][$institution_id]);
        }
        unset($_SESSION['institution_cache']);
        sendJsonResponse(['success' => true, 'message' => 'Switched to Auto Active Session']);

    } elseif ($session_id === ALL_TIME_SENTINEL) {
        // All Time view — store sentinel value, institution-keyed
        if (!isset($_SESSION['override_session_id']) || !is_array($_SESSION['override_session_id'])) {
            $_SESSION['override_session_id'] = [];
        }
        $_SESSION['override_session_id'][$institution_id] = ALL_TIME_SENTINEL;
        unset($_SESSION['institution_cache']);
        sendJsonResponse(['success' => true, 'message' => 'Switched to All Time View']);

    } elseif ($session_id > 0) {
        // Validate session belongs to this institution
        $chk_active = $conn->prepare(
            "SELECT id, name FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1"
        );
        $chk_active->bind_param("ii", $session_id, $institution_id);
        $chk_active->execute();
        $res = $chk_active->get_result();

        if ($res->num_rows === 0) {
            sendJsonResponse(['success' => false, 'message' => 'Session not found or does not belong to your institution'], 404);
        }
        $session_data = $res->fetch_assoc();
        $chk_active->close();

        // Store override institution-keyed so it survives multi-institution scenarios
        if (!isset($_SESSION['override_session_id']) || !is_array($_SESSION['override_session_id'])) {
            $_SESSION['override_session_id'] = [];
        }
        $_SESSION['override_session_id'][$institution_id] = $session_id;
        unset($_SESSION['institution_cache']);

        sendJsonResponse(['success' => true, 'message' => 'Temporary view switched to ' . $session_data['name']]);

    } else {
        sendJsonResponse(['success' => false, 'message' => 'Invalid Session ID'], 400);
    }

} elseif ($action === 'activate_session') {
    // Permanently mark a session as the System Active (is_active=1).
    // This is the ONLY place where academic_sessions.is_active should be changed.
    if (!in_array($_SESSION['role'], ['admin', 'super_admin', 'institution_admin'])) {
        sendJsonResponse(['success' => false, 'message' => 'Unauthorized: Only admins can change the System Active session'], 403);
    }

    $session_id = intval($_POST['session_id'] ?? 0);
    if ($session_id <= 0) {
        sendJsonResponse(['success' => false, 'message' => 'Invalid session ID'], 400);
    }

    // Confirm ownership
    $own_chk = $conn->prepare(
        "SELECT id, name FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1"
    );
    $own_chk->bind_param("ii", $session_id, $institution_id);
    $own_chk->execute();
    $own_res = $own_chk->get_result();
    if ($own_res->num_rows === 0) {
        sendJsonResponse(['success' => false, 'message' => 'Session not found or does not belong to your institution'], 404);
    }
    $target_session = $own_res->fetch_assoc();
    $own_chk->close();

    $conn->begin_transaction();
    try {
        // Step 1: Deactivate all sessions for this institution
        $deact = $conn->prepare("UPDATE academic_sessions SET is_active = 0 WHERE institution_id = ?");
        $deact->bind_param("i", $institution_id);
        $deact->execute();
        $deact->close();

        // Step 2: Activate the selected session
        $act = $conn->prepare("UPDATE academic_sessions SET is_active = 1 WHERE id = ? AND institution_id = ?");
        $act->bind_param("ii", $session_id, $institution_id);
        $act->execute();
        $act->close();

        $conn->commit();

        // Clear institution cache so the new active session is picked up immediately
        unset($_SESSION['institution_cache']);

        logAdminAction(
            $conn, $institution_id, $_SESSION['email'],
            "SESSION_ACTIVATE",
            "Set session '{$target_session['name']}' (ID: $session_id) as System Active."
        );

        sendJsonResponse(['success' => true, 'message' => "'{$target_session['name']}' is now the System Active session."]);

    } catch (Exception $e) {
        $conn->rollback();
        error_log("Session Activate Error: " . $e->getMessage());
        sendJsonResponse(['success' => false, 'message' => 'Failed to update System Active session.'], 500);
    }

} elseif ($action === 'send_delete_otp') {
    if (!in_array($_SESSION['role'], ['admin', 'super_admin', 'institution_admin'])) {
        sendJsonResponse(['success' => false, 'message' => 'Unauthorized'], 401);
    }

    // FIX #3: Rate limit check FIRST to prevent race condition flooding
    require_once('../includes/database_rate_limiter.php');
    $limiter = new DatabaseRateLimiter($conn);
    // FIX #3: Rate limit per user (email) to prevent institution-wide lockout or bypasses via multiple accounts
    // FIX #13: Dual-layer Rate Limiting (User + Institution)
    $limit_check = $limiter->check('u_' . $_SESSION['email'], 'session_delete_otp', 3, 300);
    $inst_check = $limiter->check('inst_' . $institution_id, 'session_delete_otp_global', 10, 300); 

    if (!$limit_check['allowed'] || !$inst_check['allowed']) {
        $reset = max($limit_check['reset_in'], $inst_check['reset_in']);
        sendJsonResponse(['success' => false, 'message' => 'Too many OTP requests. Please wait ' . ceil($reset / 60) . ' minutes.'], 429);
    }

    $session_id = intval($_POST['session_id'] ?? 0);
    
    $chk = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?");
    $chk->bind_param("ii", $session_id, $institution_id);
    $chk->execute();
    if ($chk->get_result()->num_rows === 0) {
        sendJsonResponse(['success' => false, 'message' => 'Session not found or access denied.'], 404);
    }


    $otp = random_int(100000, 999999);
    
    $_SESSION['delete_session_otp'] = [
        'code' => $otp,
        'target_session_id' => $session_id,
        'expires' => time() + 300, // 5 mins
        'attempts' => 0 // Track attempts
    ];
    
    $to = $_SESSION['email'];
    
    $email_sent = false;
    try {
        $email_sent = EmailService::sendSessionDeleteOTP($to, $otp);
    } catch (Throwable $e) {
        error_log("Session OTP Send Error: " . $e->getMessage());
    }
    
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    
    if ($email_sent) {
        sendJsonResponse(['success' => true, 'message' => 'OTP sent to ' . $to]);
    } elseif (($_ENV['APP_ENV'] ?? 'production') !== 'production' && ($_ENV['SMTP_ENABLED'] ?? '') === 'false') {
        sendJsonResponse(['success' => true, 'message' => 'OTP sent (Simulated)', 'debug_otp' => $otp]);
    } else {
        unset($_SESSION['delete_session_otp']);
        sendJsonResponse(['success' => false, 'message' => 'Could not send OTP. Please contact support.'], 500);
    }

} elseif ($action === 'delete_session') {
    if (!in_array($_SESSION['role'], ['admin', 'super_admin', 'institution_admin'])) {
        sendJsonResponse(['success' => false, 'message' => 'Unauthorized'], 401);
    }

    $session_id = intval($_POST['session_id'] ?? 0);
    $otp_input = trim($_POST['otp'] ?? '');

    // Verify Institution Ownership
    $chk = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?");
    $chk->bind_param("ii", $session_id, $institution_id);
    $chk->execute();
    if ($chk->get_result()->num_rows === 0) {
        sendJsonResponse(['success' => false, 'message' => 'Access Denied: Session does not belong to your institution.'], 403);
    }
    
    require_once('../includes/database_rate_limiter.php');
    $limiter = new DatabaseRateLimiter($conn);
    // FIX #3: Rate limit per user for verification failures
    $verify_check = $limiter->check('u_' . $_SESSION['email'], 'otp_verify_fail', 5, 1800);
    if (!$verify_check['allowed']) {
         sendJsonResponse(['success' => false, 'message' => 'Too many failed attempts. Security lockout active for another ' . ceil($verify_check['reset_in'] / 60) . ' minutes.'], 429);
    }

    // 1. Validate OTP Existence and Expiry
    if (!isset($_SESSION['delete_session_otp']) || !is_array($_SESSION['delete_session_otp'])) {
         sendJsonResponse(['success' => false, 'message' => 'No OTP request found. Please request a new code.'], 400);
    }
    
    $otp_data = &$_SESSION['delete_session_otp']; // Reference to update attempts
    
    if (time() > $otp_data['expires']) {
        unset($_SESSION['delete_session_otp']);
        sendJsonResponse(['success' => false, 'message' => 'OTP has expired. Please request a new one.'], 400);
    }
    
    // 2. Validate Target Session (Prevent cross-session deletion)
    if ($otp_data['target_session_id'] !== $session_id) {
        sendJsonResponse(['success' => false, 'message' => 'OTP Invalid for this session.'], 400);
    }
    
    // 3. Max Attempts Check
    if ($otp_data['attempts'] >= 3) {
        unset($_SESSION['delete_session_otp']); // Invalidate
        sendJsonResponse(['success' => false, 'message' => 'Too many failed attempts. Code invalidated.'], 400);
    }
    
    // 4. Verify Code
    // FIX #4: Use hash_equals for constant-time comparison (prevents timing attacks)
    if (!hash_equals((string)$otp_data['code'], $otp_input)) {
        $otp_data['attempts']++;
        // Record failure for account-level lockout (FIX #13)
        $limiter->check('u_' . $_SESSION['email'], 'otp_verify_fail', 5, 1800); 
        $limiter->check('inst_' . $institution_id, 'otp_verify_fail_global', 20, 1800); 
        sendJsonResponse(['success' => false, 'message' => 'Invalid OTP code. Attempts remaining: ' . (3 - $otp_data['attempts'])], 400);
    }

    // 2. Check if session exists and belongs to institution AND is not active
    $chk = $conn->prepare("SELECT id, is_active FROM academic_sessions WHERE id = ? AND institution_id = ?");
    $chk->bind_param("ii", $session_id, $institution_id);
    $chk->execute();
    $res = $chk->get_result();
    
    if ($row = $res->fetch_assoc()) {
        if ($row['is_active'] == 1) {
            sendJsonResponse(['success' => false, 'message' => 'Cannot delete the currently Active session. Switch sessions first.'], 403);
        }
        
        // 3. Delete with Cascade (Manual Clean up)
        $conn->begin_transaction();
        try {
            // Delete related data in order of dependency
            // 1. Performance/Grades
            $d1 = $conn->prepare("DELETE FROM performance WHERE student_id IN (SELECT id FROM students WHERE session_id = ?)");
            $d1->bind_param("i", $session_id);
            $d1->execute();
            
            // 2. Attendance
            $d2 = $conn->prepare("DELETE FROM attendance WHERE student_id IN (SELECT id FROM students WHERE session_id = ?)");
            $d2->bind_param("i", $session_id);
            $d2->execute();

            // 3. Homework & Quizzes (if they are session-specific)
            $d3 = $conn->prepare("DELETE FROM homework WHERE session_id = ?");
            $d3->bind_param("i", $session_id);
            $d3->execute();

            $d4 = $conn->prepare("DELETE FROM quizzes WHERE session_id = ?");
            $d4->bind_param("i", $session_id);
            $d4->execute();
            
            // 4. Students
            $d5 = $conn->prepare("DELETE FROM students WHERE session_id = ?");
            $d5->bind_param("i", $session_id);
            $d5->execute();

            // 5. Finally, the Session itself
            $del = $conn->prepare("DELETE FROM academic_sessions WHERE id = ?");
            $del->bind_param("i", $session_id);
            $del->execute();
            
            $conn->commit();
            
            // Log the deletion action
            logAdminAction($conn, $institution_id, $_SESSION['email'], "SESSION_DELETE", "Permanently deleted academic session ID: $session_id and all associated student data.");

            // Clear OTP after success
            unset($_SESSION['delete_session_otp']);
            unset($_SESSION['delete_session_otp_expires']);
            
            sendJsonResponse(['success' => true, 'message' => 'Session and all related data deleted successfully']);
        } catch (Exception $e) {
            $conn->rollback();
            // Log error
            error_log("Session Delete Error: " . $e->getMessage());
            sendJsonResponse(['success' => false, 'message' => 'Error deleting session: Data dependency issue.'], 500);
        }
    } else {
        sendJsonResponse(['success' => false, 'message' => 'Session not found'], 404);
    }
}
?>
