<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php');

$rateLimiter = new DatabaseRateLimiter($conn);
$institution = requireInstitutionApproval($conn, '../auth/login.php');
$institution_id = $institution['id'];

if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'student' && (empty($_SESSION['is_demo']) || $_SESSION['is_demo'] !== true))) {
    http_response_code(403);
    die('<div class="alert alert-danger">Access Denied: Students only.</div>');
}

require_once('../includes/student_security_helpers.php');
$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// Issue 6.3: Verify Institution Membership
$check_stmt = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ?");
$check_stmt->bind_param("ii", $student_id, $institution_id);
$check_stmt->execute();
if ($check_stmt->get_result()->num_rows === 0) {
    die('<div class="alert alert-danger">Institution mismatch. Access Denied.</div>');
}
$check_stmt->close();

// Get Student Info
$stmt = $conn->prepare("SELECT class_name FROM students WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    die('<div class="alert alert-danger">Invalid student record.</div>');
}

$student_data = $res->fetch_assoc();
$class_name = $student_data['class_name'] ?? 'Class';
$stmt->close();

// Rate Limiting (Issue 6.1)
$ip_hash = md5($_SERVER['REMOTE_ADDR']);
$limit_check = $rateLimiter->check($ip_hash, 'student_qr_scan', 10, 60); // 10 scans per minute

if (!$limit_check['allowed']) {
     die('<div class="alert alert-danger">Too many scan attempts. Please wait ' . $limit_check['reset_in'] . 's.</div>');
}
?>

<div class="student-scan-page" data-csrf-token="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES); ?>">
<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2 scan-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2 scan-breadcrumb-icon"></i> Scan QR
        </div>
    </div>
</div>

<!-- QR Scanner Card -->
<div class="row">
    <div class="col-12">
        <div class="card border rounded-4">
            <div class="card-body p-4">
                <div class="text-center">
                    <h5 class="fw-bold mb-4">Scan QR Code for Attendance</h5>
                    
                    <div id="qr-reader"></div>
                    
                    <div id="qr-result" class="mt-4"></div>
                    
                    <div class="mt-4 text-muted small">
                        <i class="fas fa-info-circle me-2"></i>
                        Position the QR code within the frame to mark your attendance
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="assets/js/student_scan.js"></script>
</div>
