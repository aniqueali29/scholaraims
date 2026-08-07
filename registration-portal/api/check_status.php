<?php
header('Content-Type: application/json');
require_once('../../connection/db_config.php');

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
$submissionId = $data['id'];

// Fetch additional data from reg_submission_data
$dataRes = $conn->query("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = $submissionId");
$fields = [];
while ($row = $dataRes->fetch_assoc()) {
    $fields[$row['field_name']] = $row['field_value'];
}

// Map common names/emails
$studentName = $fields['full_name'] ?? $fields['student_name'] ?? $fields['name'] ?? 'Student';
$studentEmail = $fields['email'] ?? $fields['student_email'] ?? 'N/A';

// Friendly status mapping
$statusColors = [
    'Pending' => '#f59e0b',
    'Approved' => '#10b981',
    'Rejected' => '#ef4444',
    'Interviewing' => '#3b82f6'
];

echo json_encode([
    'success' => true,
    'data' => [
        'refId' => $data['reference_id'],
        'studentName' => $studentName,
        'studentEmail' => $studentEmail,
        'status' => $data['status'] ?: 'Pending',
        'paymentStatus' => $data['payment_status'] ?: 'Unpaid',
        'session' => $data['session_name'],
        'statusColor' => $statusColors[$data['status']] ?? '#64748b'
    ]
]);
?>
