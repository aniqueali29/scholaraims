<?php
header('Content-Type: application/json');
require_once('../../connection/db_config.php');
require_once('../../includes/database_rate_limiter.php');

$limiter = new DatabaseRateLimiter($conn);
$ipIdentifier = 'ip_' . md5($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
$limit = $limiter->check($ipIdentifier, 'registration_check_status', 20, 300);
if (!$limit['allowed']) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many status checks. Please try again later.']);
    exit;
}

if (!isset($_GET['ref_id'])) {
    echo json_encode(['success' => false, 'message' => 'Reference ID is required']);
    exit;
}

$refId = trim($_GET['ref_id']);

$stmt = $conn->prepare("SELECT s.id, s.status, s.payment_status, s.reference_id, s.session_id, ash.name as session_name 
                      FROM reg_submissions s 
                      LEFT JOIN academic_sessions ash ON s.session_id = ash.id
                      WHERE s.reference_id = ?");
$stmt->bind_param("s", $refId);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid Reference ID']);
    exit;
}

$data = $res->fetch_assoc();
$submissionId = (int)$data['id'];

// Get applicant name and email from reg_submission_data
$nameStmt = $conn->prepare("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ? AND field_name IN ('full_name', 'name', 'student_name', 'email')");
$nameStmt->bind_param("i", $submissionId);
$nameStmt->execute();
$nameRes = $nameStmt->get_result();
$studentName = 'Applicant';
$studentEmail = '';
while ($row = $nameRes->fetch_assoc()) {
    if (in_array($row['field_name'], ['full_name', 'name', 'student_name']) && !empty($row['field_value'])) {
        $studentName = $row['field_value'];
    }
    if ($row['field_name'] === 'email') {
        $studentEmail = $row['field_value'];
    }
}
$nameStmt->close();

// Friendly status mapping
$statusColors = [
    'pending' => '#f59e0b',
    'Pending' => '#f59e0b',
    'approved' => '#10b981',
    'Approved' => '#10b981',
    'rejected' => '#ef4444',
    'Rejected' => '#ef4444',
    'interviewing' => '#3b82f6',
    'Interviewing' => '#3b82f6'
];

echo json_encode([
    'success' => true,
    'data' => [
        'refId' => $data['reference_id'],
        'studentName' => $studentName,
        'studentEmail' => $studentEmail,
        'status' => ucfirst($data['status'] ?: 'Pending'),
        'paymentStatus' => $data['payment_status'] ?: 'Unpaid',
        'session' => $data['session_name'],
        'statusColor' => $statusColors[$data['status']] ?? '#64748b'
    ]
]);
?>
