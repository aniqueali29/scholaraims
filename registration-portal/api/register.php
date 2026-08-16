<?php
header('Content-Type: application/json');
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/email_service.php');
require_once('../../includes/registration_context.php');
require_once('../../includes/database_rate_limiter.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$limiter = new DatabaseRateLimiter($conn);
$ipIdentifier = 'ip_' . md5($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
$registrationLimit = $limiter->check($ipIdentifier, 'registration_submit', 5, 3600);
if (!$registrationLimit['allowed']) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many registration attempts. Please try again later.']);
    exit;
}

// CSRF Protection
if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token mismatch. Please refresh the page and try again.']);
    exit;
}

$inst = resolveRegistrationInstitution($conn);
if (!$inst) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Registration portal not found']);
    exit;
}
$resolvedInstId = (int)$inst['id'];
$_SESSION['institution_id'] = $resolvedInstId;

// Get Active Session for Institution
$sessionId = getRegistrationActiveSessionId($conn, $resolvedInstId);
if ($sessionId <= 0) {
    echo json_encode(['success' => false, 'message' => 'No active registration session found']);
    exit;
}

// Get Registration Fee Info
$isPayEnabled = (int)($inst['enable_registration_payment'] ?? 1);
$fee = ($isPayEnabled) ? ($inst['registration_fee'] ?? 0) : 0;

// Unique Email Validation (Exclude rejected applications; check active student records)
if (isset($_POST['email'])) {
    $email = trim($_POST['email']);
    if ($email !== '') {
        $checkStmt = $conn->prepare("SELECT d.submission_id FROM reg_submission_data d 
                                    JOIN reg_submissions s ON d.submission_id = s.id 
                                    WHERE d.field_name = 'email' AND d.field_value = ? 
                                      AND s.session_id = ? 
                                      AND s.status != 'rejected'
                                    LIMIT 1");
        $checkStmt->bind_param("si", $email, $sessionId);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows > 0) {
            echo json_encode([
                'success' => false, 
                'message' => 'This email address already has an active application for this session. Please use a different email or track your existing application.'
            ]);
            exit;
        }

        $stuStmt = $conn->prepare("SELECT id FROM students WHERE email = ? AND institution_id = ? AND status != 'inactive' LIMIT 1");
        $stuStmt->bind_param("si", $email, $resolvedInstId);
        $stuStmt->execute();
        if ($stuStmt->get_result()->num_rows > 0) {
            echo json_encode([
                'success' => false, 
                'message' => 'A student with this email address is already enrolled in this institution.'
            ]);
            exit;
        }
    }
}

// 2. Calculate Evaluation Score
$obtained = floatval($_POST['obtained_marks'] ?? $_POST['obtained'] ?? 0);
$total = floatval($_POST['total_marks'] ?? $_POST['total'] ?? 0);
$score = ($total > 0) ? ($obtained / $total) * 100 : 0;

// 3. Generate Reference ID
$refId = 'SA-' . strtoupper(substr(uniqid(), -6));

// 4. Create Submission
$payStatus = ($fee > 0) ? 'Pending' : 'N/A';
$payMethod = $_POST['payment_method'] ?? null;
$stmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, amount, evaluation_score, payment_status, payment_method) VALUES (?, ?, ?, ?, ?, ?)");
$stmt->bind_param("isddss", $sessionId, $refId, $fee, $score, $payStatus, $payMethod);

if (!$stmt->execute()) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit;
}

$submissionId = $stmt->insert_id;

// 4. Handle Uploads and Field Data
$uploadDir = '../../storage/registration_uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Prepare statement for field data
$fieldStmt = $conn->prepare("INSERT INTO reg_submission_data (submission_id, field_name, field_value) VALUES (?, ?, ?)");

// Handle standard fields (POST)
$internalFields = ['csrf_token', 'terms', 'payment_method'];
foreach ($_POST as $key => $value) {
    if (in_array($key, $internalFields)) continue;
    $val = is_array($value) ? implode(', ', $value) : $value;
    $fieldStmt->bind_param("iss", $submissionId, $key, $val);
    $fieldStmt->execute();
}

// Handle file uploads (FILES)
$allowedMimeMap = [
    'image/jpeg' => ['jpg', 'jpeg'],
    'image/png' => ['png'],
    'image/webp' => ['webp'],
    'application/pdf' => ['pdf'],
    'application/msword' => ['doc'],
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx']
];
$maxFileSize = 5 * 1024 * 1024; // 5MB limit
$finfo = new finfo(FILEINFO_MIME_TYPE);

foreach ($_FILES as $key => $file) {
    if ($file['error'] === UPLOAD_ERR_OK) {
        if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $key)) {
            continue;
        }

        if ($file['size'] > $maxFileSize) {
            continue;
        }

        $detectedMime = $finfo->file($file['tmp_name']);
        if (!isset($allowedMimeMap[$detectedMime])) {
            continue;
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedMimeMap[$detectedMime], true)) {
            $ext = $allowedMimeMap[$detectedMime][0];
        }

        $fileName = $refId . '_' . $key . '.' . $ext;
        $targetPath = $uploadDir . $fileName;

        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
            if ($key === 'payment_proof') {
                $proofStmt = $conn->prepare("UPDATE reg_submissions SET payment_proof = ? WHERE id = ?");
                $proofStmt->bind_param("si", $fileName, $submissionId);
                $proofStmt->execute();
                $proofStmt->close();
            } else {
                $fieldStmt->bind_param("iss", $submissionId, $key, $fileName);
                $fieldStmt->execute();
            }
        }
    }
}

// 5. Send Confirmation Email
$applicantEmail = $_POST['email'] ?? '';
$applicantName = $_POST['full_name'] ?? $_POST['name'] ?? 'Applicant';
$program = $_POST['program'] ?? $_POST['course'] ?? $_POST['department'] ?? 'your selected program';

if (!empty($applicantEmail)) {
    try {
        EmailService::sendRegistrationConfirmation($applicantEmail, $applicantName, $refId, $program);
    } catch (Throwable $e) {
        error_log("Failed to send registration confirmation email: " . $e->getMessage());
    }
}

if (ob_get_length()) ob_clean();
echo json_encode([
    'success' => true,
    'message' => 'Registration submitted successfully',
    'refId' => $refId
]);
?>
