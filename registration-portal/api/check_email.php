<?php
header('Content-Type: application/json');
require_once('../../connection/db_config.php');
require_once('../../includes/database_rate_limiter.php');

$limiter = new DatabaseRateLimiter($conn);
$ipIdentifier = 'ip_' . md5($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
$limit = $limiter->check($ipIdentifier, 'registration_check_email', 30, 300);
if (!$limit['allowed']) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many checks. Please try again later.']);
    exit;
}

if (!isset($_GET['email'])) {
    echo json_encode(['success' => false, 'message' => 'Email missing']);
    exit;
}

$email = trim($_GET['email']);

$stmt = $conn->prepare("SELECT d.submission_id FROM reg_submission_data d 
                        JOIN reg_submissions s ON d.submission_id = s.id 
                        WHERE d.field_name = 'email' AND d.field_value = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0) {
    echo json_encode(['available' => false]);
} else {
    echo json_encode(['available' => true]);
}
?>
