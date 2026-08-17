<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');

$token = $_GET['token'] ?? '';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    if (preg_match('/^[a-f0-9]{32,64}$/', $token)) {
        header("Location: ../auth/login.php?redirect=" . urlencode($_SERVER['REQUEST_URI']));
    } else {
        header("Location: ../auth/login.php");
    }
    exit;
}

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    header("Location: ../auth/login.php");
    exit;
}
$user_id = $_SESSION['user_id'];
$institution_id = $_SESSION['institution_id'];

if (empty($token) || !preg_match('/^[a-f0-9]{32,64}$/', $token)) {
    $error = "Invalid or missing QR token.";
} else {
    // 2.5 Rate Limiting (Database Backed)
    require_once('../includes/database_rate_limiter.php');
    $rateLimiter = new DatabaseRateLimiter($conn);
    $ip_hash = md5($_SERVER['REMOTE_ADDR']);
    // Limit: 5 scans per minute per IP (enough for a few rapid scans but stops abuse)
    $limit_check = $rateLimiter->check($ip_hash, 'mark_att_qr', 5, 60);

    if (!$limit_check['allowed']) {
        $error = "Too many scan attempts. Please wait " . $limit_check['reset_in'] . " seconds.";
    } else {
        $check = checkInstitutionApproval($conn);
        if (!$check['approved']) {
            $error = $check['message'];
        } else {
            $active_session_id = $check['institution']['active_session_id'];

            // Use Transaction
            $conn->begin_transaction();
            try {
                // Fetch session with DB-time expiry check
                $stmt = $conn->prepare("SELECT session_id, class_name, section, subject_id, 
                                        (expires_at > NOW()) as is_valid 
                                        FROM attendance_sessions 
                                        WHERE token = ? AND institution_id = ? AND session_id = ?");
                if (!$stmt) {
                    throw new Exception("Unable to validate QR session.");
                }
                $stmt->bind_param("sii", $token, $institution_id, $active_session_id);
                $stmt->execute();
                $session_data = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$session_data) {
                    throw new Exception("Invalid or non-existent QR Session.");
                }
                if (!$session_data['is_valid']) {
                    throw new Exception("QR Code has expired.");
                }

                // Validate Student Eligibility
                $stu_stmt = $conn->prepare("SELECT class_name, section FROM students WHERE id = ?");
                $stu_stmt->bind_param("i", $student_id);
                $stu_stmt->execute();
                $studentVal = $stu_stmt->get_result()->fetch_assoc();
                $stu_stmt->close();

                if ($studentVal['class_name'] !== $session_data['class_name']) {
                    throw new Exception("Mismatch: QR is for Class " . $session_data['class_name']);
                }
                if (!empty($session_data['section']) && $studentVal['section'] !== $session_data['section']) {
                    throw new Exception("Mismatch: QR is for Section " . $session_data['section']);
                }

                // Mark Attendance (Atomic Upsert)
                // We use defaults for late_minutes (0)
                $date = date('Y-m-d'); // Keep distinct date for record key
                $status = 'present';
                $remarks = 'External QR Scan';
                
                $ins_stmt = $conn->prepare("INSERT INTO attendance (institution_id, session_id, class_name, section, student_id, date, subject_id, status, check_in_time, marked_by, remarks) 
                                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)
                                           ON DUPLICATE KEY UPDATE 
                                           status = VALUES(status), 
                                           check_in_time = VALUES(check_in_time),
                                           marked_by = VALUES(marked_by),
                                           remarks = VALUES(remarks)");
                                           
                $ins_stmt->bind_param("iissisissi", 
                    $institution_id, $active_session_id, $studentVal['class_name'], $studentVal['section'], 
                    $student_id, $date, $session_data['subject_id'], $status, $user_id, $remarks
                );

                if (!$ins_stmt->execute()) {
                    throw new Exception("Database Error: " . $conn->error);
                }
                $ins_stmt->close();
                
                $conn->commit();
                $success = "Attendance successfully marked!";

            } catch (Exception $e) {
                $conn->rollback();
                $error = $e->getMessage();
            }
        }
    }
}
if (isset($error) && !isset($success)) {
    http_response_code(400);
}

require __DIR__ . '/views/attendance/qr/qr_head.php';
require __DIR__ . '/views/attendance/qr/status_card.php';
