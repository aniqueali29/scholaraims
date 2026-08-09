<?php
header('Content-Type: application/json');
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/email_service.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// CSRF Protection
if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token mismatch. Please refresh the page and try again.']);
    exit;
}

// 1. Get Institution Context
$instId = (int)($_SESSION['institution_id'] ?? 0);
if ($instId > 0) {
    $instStmt = $conn->prepare("SELECT id, registration_fee, enable_registration_payment FROM institutions WHERE id = ? LIMIT 1");
    $instStmt->bind_param("i", $instId);
    $instStmt->execute();
    $instRes = $instStmt->get_result();
} else {
    $instRes = $conn->query("SELECT id, registration_fee, enable_registration_payment FROM institutions ORDER BY id ASC LIMIT 1");
}
$inst = ($instRes && $instRes->num_rows > 0) ? $instRes->fetch_assoc() : null;
$resolvedInstId = (int)($inst['id'] ?? 1);

// Get Active Session for Institution
$sessionStmt = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND is_active = 1 LIMIT 1");
$sessionStmt->bind_param("i", $resolvedInstId);
$sessionStmt->execute();
$sessionRes = $sessionStmt->get_result();
if ($sessionRes->num_rows === 0) {
    // Fallback to global active session if institution session is not set
    $sessionRes = $conn->query("SELECT id FROM academic_sessions WHERE is_active = 1 LIMIT 1");
    if (!$sessionRes || $sessionRes->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'No active session found']);
        exit;
    }
}
$sessionId = $sessionRes->fetch_assoc()['id'];

// Get Registration Fee Info
$isPayEnabled = (int)($inst['enable_registration_payment'] ?? 1);
$fee = ($isPayEnabled) ? ($inst['registration_fee'] ?? 0) : 0;

// Unique Email Validation
if (isset($_POST['email'])) {
    $email = trim($_POST['email']);
    $checkStmt = $conn->prepare("SELECT d.submission_id FROM reg_submission_data d 
                                JOIN reg_submissions s ON d.submission_id = s.id 
                                WHERE d.field_name = 'email' AND d.field_value = ?");
    $checkStmt->bind_param("s", $email);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        echo json_encode([
            'success' => false, 
            'message' => 'This email address is already registered. Please use a different email or track your existing application.'
        ]);
        exit;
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
$uploadDir = '../uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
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
