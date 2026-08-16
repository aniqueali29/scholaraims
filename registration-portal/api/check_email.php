<?php
header('Content-Type: application/json');
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/database_rate_limiter.php');
require_once('../../includes/registration_context.php');

$limiter = new DatabaseRateLimiter($conn);
$ipIdentifier = 'ip_' . md5($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
$limit = $limiter->check($ipIdentifier, 'registration_check_email', 30, 300);
if (!$limit['allowed']) {
    http_response_code(429);
    echo json_encode(['success' => false, 'available' => true, 'message' => 'Too many checks. Please try again later.']);
    exit;
}

if (!isset($_GET['email'])) {
    echo json_encode(['success' => false, 'message' => 'Email missing']);
    exit;
}

$email = trim($_GET['email']);
if ($email === '') {
    echo json_encode(['available' => true]);
    exit;
}

// Resolve Institution & Active Session
$inst = resolveRegistrationInstitution($conn);
$resolvedInstId = $inst ? (int)$inst['id'] : 0;
$sessionId = $resolvedInstId > 0 ? getRegistrationActiveSessionId($conn, $resolvedInstId) : 0;

// Check for active (pending / approved) submissions in this session/institution
if ($sessionId > 0) {
    $stmt = $conn->prepare("SELECT d.submission_id 
                            FROM reg_submission_data d 
                            JOIN reg_submissions s ON d.submission_id = s.id 
                            WHERE d.field_name = 'email' AND d.field_value = ? 
                              AND s.session_id = ? 
                              AND s.status != 'rejected'
                            LIMIT 1");
    $stmt->bind_param("si", $email, $sessionId);
} else {
    $stmt = $conn->prepare("SELECT d.submission_id 
                            FROM reg_submission_data d 
                            JOIN reg_submissions s ON d.submission_id = s.id 
                            JOIN academic_sessions ses ON s.session_id = ses.id
                            WHERE d.field_name = 'email' AND d.field_value = ? 
                              AND s.status != 'rejected' " . ($resolvedInstId > 0 ? "AND ses.institution_id = ?" : "") . "
                            LIMIT 1");
    if ($resolvedInstId > 0) {
        $stmt->bind_param("si", $email, $resolvedInstId);
    } else {
        $stmt->bind_param("s", $email);
    }
}
$stmt->execute();
$subResult = $stmt->get_result();

// Also check if already enrolled as an active student
$isStudent = false;
if ($resolvedInstId > 0) {
    $stuStmt = $conn->prepare("SELECT id FROM students WHERE email = ? AND institution_id = ? AND status != 'inactive' LIMIT 1");
    $stuStmt->bind_param("si", $email, $resolvedInstId);
    $stuStmt->execute();
    $isStudent = $stuStmt->get_result()->num_rows > 0;
    $stuStmt->close();
}

if (($subResult && $subResult->num_rows > 0) || $isStudent) {
    echo json_encode(['available' => false, 'message' => 'Email already registered']);
} else {
    echo json_encode(['available' => true]);
}
?>
