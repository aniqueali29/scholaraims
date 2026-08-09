<?php
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/sms_helper.php');
require_once('../../includes/app_context.php');

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || (($_SESSION['role'] ?? '') === 'student')) {
    exit(json_encode(['status' => 'error', 'message' => 'Unauthorized access']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    exit(json_encode(['status' => 'error', 'message' => 'Invalid request method']));
}

if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Invalid security token']));
}

$institutionCheck = checkInstitutionApproval($conn);
if (!$institutionCheck['approved']) {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => $institutionCheck['message'] ?? 'Institution unavailable']));
}
$institution = $institutionCheck['institution'];
$GLOBALS['institution'] = $institution;

if (!checkPermission('announcements') && !checkPermission('sms_monitoring')) {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Messaging permission required']));
}

$institution_id = (int)($institution['id'] ?? ($_SESSION['institution_id'] ?? 0));
$phone = trim($_POST['phone'] ?? '');
$message = trim($_POST['message'] ?? '');
$student_id = !empty($_POST['student_id']) ? intval($_POST['student_id']) : null;
$messaging_mode = trim($_POST['mode'] ?? 'sms'); // sms or whatsapp

if (empty($message)) {
    exit(json_encode(['status' => 'error', 'message' => 'Message content is required']));
}

// Normalize phone (strip spaces/dashes)
$phone = preg_replace('/[^+\d]/', '', $phone);

// --- DYNAMIC TAG REPLACEMENT ---
$tags = [
    '[Time]' => date('h:i A'),
    '[Date]' => date('d M, Y')
];

if ($student_id) {
    $stmt = $conn->prepare("SELECT name, roll_no, class_name, section FROM students WHERE id = ? AND institution_id = ?");
    $stmt->bind_param("ii", $student_id, $institution_id);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($student) {
        $tags['[Student Name]'] = $student['name'];
        $tags['[Student Class/Year]'] = trim($student['class_name'] . ' ' . ($student['section'] ?? ''));
        $tags['[Roll No]'] = $student['roll_no'];
    }
}

// Replace all available tags in the message
foreach ($tags as $tag => $value) {
    $message = str_replace($tag, $value, $message);
}
// -----------------------------
require_once('../../includes/email_service.php');

if ($messaging_mode === 'email') {
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? 'New Notification from ScholarAims');
    
    if (empty($email)) {
        exit(json_encode(['status' => 'error', 'message' => 'Email address is required']));
    }

    $title = "Institution Notification";
    if ($institution_id) {
        $inst_stmt = $conn->prepare("SELECT institution_name FROM institutions WHERE id = ?");
        $inst_stmt->bind_param("i", $institution_id);
        $inst_stmt->execute();
        $inst_stmt->bind_result($title);
        $inst_stmt->fetch();
        $inst_stmt->close();
    }

    $success = EmailService::sendCustomEmail($email, $subject, $message, $title);

    // Log email in sms_queue for communication timeline
    $emailStatus = $success ? 'sent' : 'failed';
    $logStmt = $conn->prepare(
        "INSERT INTO sms_queue (institution_id, student_id, phone_number, message, messaging_mode, email_to, email_subject, status, processed_at)
         VALUES (?, ?, 'N/A', ?, 'email', ?, ?, ?, NOW())"
    );
    $logStmt->bind_param("iissss", $institution_id, $student_id, $message, $email, $subject, $emailStatus);
    $logStmt->execute();
    $logStmt->close();
} else {
    if (empty($phone)) {
        exit(json_encode(['status' => 'error', 'message' => 'Recipient phone number is required']));
    }
    $success = enqueueSMS($conn, $institution_id, $student_id, $phone, $message, $messaging_mode);
}

if ($success) {
    $clean_recipient = ($messaging_mode === 'email') 
        ? filter_var($email, FILTER_SANITIZE_EMAIL) 
        : preg_replace('/[^\d+]/', '', $phone);
    header('Content-Type: application/json');
    echo json_encode([ // nosemgrep
        'status' => 'success', 
        'message' => 'Message successfully ' . ($messaging_mode === 'email' ? 'sent' : 'queued') . ' for delivery.',
        'recipient' => $clean_recipient
    ]);
    exit;
} else {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Failed to ' . ($messaging_mode === 'email' ? 'send email' : 'queue message') . '. System error.']);
    exit;
}
?>
