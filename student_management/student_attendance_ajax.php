<?php
ob_start();
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');

// JSON Header
header('Content-Type: application/json');

try {
    // 1. Auth Check
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
        http_response_code(401);
        throw new Exception('Unauthorized access.');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        throw new Exception('Invalid security token.');
    }

    require_once('../includes/student_security_helpers.php');
    $student_id = getStudentIdForSession($conn); 
    if (!$student_id) {
        throw new Exception('Student profile not found.');
    }
    $user_id = $_SESSION['user_id'];

    // 2. Institution Check
    $check = checkInstitutionApproval($conn);
    if (!$check['approved']) {
        http_response_code(403);
        throw new Exception($check['message']);
    }
    $institution_id = $check['institution']['id'];
    $active_session_id = $check['institution']['active_session_id'];

    $action = $_POST['action'] ?? '';

    // 3. Actions
    if ($action === 'mark_qr_attendance') {
        
        $qr_token = $_POST['qr_token'] ?? '';
        
        // Extract token if user scanned a URL (e.g. mark_attendance_qr.php?token=xyz)
        if (strpos($qr_token, 'token=') !== false) {
             // Simple regex to extract token value
             if (preg_match('/token=([a-f0-9]+)/', $qr_token, $matches)) {
                 $qr_token = $matches[1];
             }
        }
        
        if (empty($qr_token)) {
            throw new Exception('Invalid QR Code.');
        }

        // --- Validate Token ---
        // Find session in attendance_sessions and check expiry using DB time
        // Also ensure session belongs to current institution and active session
        $stmt = $conn->prepare("SELECT id, session_id, class_name, section, subject_id, expires_at 
                                FROM attendance_sessions 
                                WHERE token = ? AND institution_id = ? AND session_id = ? AND expires_at > NOW()");
        $stmt->bind_param("sii", $qr_token, $institution_id, $active_session_id);
        $stmt->execute();
        $session = $stmt->get_result()->fetch_assoc();
        
        if (!$session) {
            throw new Exception('Invalid or expired QR Code.');
        }

        // --- Validate Student Eligibility ---
        // 1. Check if student is in the correct class/section
        $stu_stmt = $conn->prepare("SELECT class_name, section FROM students WHERE id = ?");
        $stu_stmt->bind_param("i", $student_id);
        $stu_stmt->execute();
        $studentVal = $stu_stmt->get_result()->fetch_assoc();

        if ($studentVal['class_name'] !== $session['class_name']) {
             throw new Exception('Class mismatch. You are in ' . $studentVal['class_name']);
        }
        
        if (!empty($session['section']) && !empty($studentVal['section']) && $studentVal['section'] !== $session['section']) {
             throw new Exception('Section mismatch. This code is for Section ' . $session['section']);
        }

        // --- Mark Attendance (Safe Mode) ---
        $date = date('Y-m-d');
        $time = date('H:i:s');
        $status = 'present';
        $remarks = 'Smart QR Mode';
        
        // Check for existing attendance to prevent overwrite
        $chk_att = $conn->prepare("SELECT id, status FROM attendance WHERE student_id = ? AND date = ? AND subject_id = ?");
        $chk_att->bind_param("iss", $student_id, $date, $session['subject_id']);
        $chk_att->execute();
        $resING = $chk_att->get_result();
        
        if ($resING->num_rows > 0) {
            $existing = $resING->fetch_assoc();
            if ($existing['status'] === 'present' || $existing['status'] === 'late' || $existing['status'] === 'excused') {
                throw new Exception('Attendance already marked as ' . strtoupper($existing['status']));
            }
            if ($existing['status'] === 'absent') {
                // Update
                $upd_stmt = $conn->prepare("UPDATE attendance SET status = 'present', check_in_time = ?, remarks = ?, marked_by = ? WHERE id = ?");
                $upd_stmt->bind_param("ssii", $time, $remarks, $user_id, $existing['id']);
                if ($upd_stmt->execute()) {
                     // Success
                } else {
                    throw new Exception("Update failed.");
                }
            }
        } else {
            // Insert New
            $ins_stmt = $conn->prepare("INSERT INTO attendance (institution_id, session_id, class_name, section, student_id, date, subject_id, status, check_in_time, marked_by, remarks) 
                                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                                       
            $ins_stmt->bind_param("iissisissis", 
                $institution_id, 
                $active_session_id,
                $studentVal['class_name'], 
                $studentVal['section'], 
                $student_id, 
                $date, 
                $session['subject_id'],
                $status, 
                $time, 
                $user_id, 
                $remarks
            );
    
            if (!$ins_stmt->execute()) {
                throw new Exception("Database Error: " . $conn->error);
            }
        }
        
        ob_clean();
        echo json_encode([
            'success' => true, 
            'message' => 'Attendance marked successfully!',
            'subject_id' => $session['subject_id']
        ]);

    } else {
        throw new Exception('Invalid Action');
    }

} catch (Exception $e) {
    ob_clean();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}   
