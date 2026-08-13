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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mark Attendance | Check-In</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style nonce="<?= CSP_NONCE ?>">
        body { font-family: 'Signika', sans-serif; background: #f4f6f9; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; }
        .card { width: 100%; max-width: 400px; border: none; border-radius: 16px; box-shadow: 0 10px 25px rgba(0,0,0,0.08); overflow: hidden; }
        .success-header { background: #1cc88a; padding: 30px; color: white; text-align: center; }
        .error-header { background: #e74a3b; padding: 30px; color: white; text-align: center; }
        .icon-box { font-size: 3rem; margin-bottom: 15px; }
    </style>
</head>
<body>

    <div class="card">
        <?php if (isset($success)): ?>
            <div class="success-header">
                <div class="icon-box"><i class="fas fa-check-circle"></i></div>
                <h4 class="mb-0 fw-bold">Success!</h4>
            </div>
            <div class="card-body p-4 text-center">
                <p class="fs-5 text-muted mb-4"><?php echo htmlspecialchars($success); ?></p>
                <a href="student_portal.php" class="btn btn-success rounded-pill w-100 py-2 fw-bold">Go to Dashboard</a>
            </div>
            <script nonce="<?= CSP_NONCE ?>">
                // Auto-redirect after 3 seconds
                setTimeout(function() { window.location.href = 'student_portal.php'; }, 3000);
            </script>
        <?php else: ?>
            <div class="error-header">
                <div class="icon-box"><i class="fas fa-times-circle"></i></div>
                <h4 class="mb-0 fw-bold">Failed</h4>
            </div>
            <div class="card-body p-4 text-center">
                <p class="fs-5 text-muted mb-4"><?php echo htmlspecialchars($error); ?></p>
                <a href="student_portal.php" class="btn btn-outline-danger rounded-pill w-100 py-2 fw-bold">Return to Dashboard</a>
            </div>
        <?php endif; ?>
    </div>

</body>
</html>
