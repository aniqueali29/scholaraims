<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

require_once('../includes/student_security_helpers.php');
require_once('../includes/storage_helper.php');
require_once('../includes/security.php');

$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}
$institution_id = $_SESSION['institution_id'];
$message = '';
$messageType = '';

// --- 1. HANDLE SUBMISSIONS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_assignment') {
    // CSRF Check
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die('<div class="alert alert-danger">Security Check Failed (CSRF). Please refresh the page.</div>');
    }

    $hw_id = intval($_POST['homework_id']);
    $link = trim($_POST['submission_link'] ?? '');
    $text = trim($_POST['submission_text'] ?? '');
    $file_path = null;
    
    // File Upload Logic (Strict MIME & Magic-Byte Validation)
    if (isset($_FILES['submission_file']) && $_FILES['submission_file']['error'] === UPLOAD_ERR_OK) {
        $validation = validateUploadedFile($_FILES['submission_file'], ['document', 'image', 'archive'], 10 * 1024 * 1024);
        
        if (!$validation['valid']) {
            $message = $validation['error'];
            $messageType = "danger";
        } else {
            $ext = $validation['ext'];
            
            // Check Storage Quota
            $quotaCheck = checkStorageQuota($conn, $institution_id, $_FILES['submission_file']['size']);
            
            if (!$quotaCheck['allowed']) {
                $message = $quotaCheck['message'];
                $messageType = "danger";
            } else {
                $upload_dir = '../uploads/submissions/';
                if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
                
                // Secure random naming
                $new_name = 'sub_' . $student_id . '_' . $hw_id . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                $target_path = $upload_dir . $new_name;
                
                if (move_uploaded_file($_FILES['submission_file']['tmp_name'], $target_path)) {
                    $file_path = 'uploads/submissions/' . $new_name;
                } else {
                    $message = "Failed to store uploaded file.";
                    $messageType = "danger";
                }
            }
        }
    }

    if (!$message) {
        // Atomic Upsert (Prevents Race Conditions)
        // Note: Assumes unique constraint on (homework_id, student_id)
        if ($file_path) {
            $sql = "INSERT INTO homework_submissions (homework_id, student_id, submission_link, submission_text, file_path, status, submitted_at) 
                    VALUES (?, ?, ?, ?, ?, 'submitted', NOW()) 
                    ON DUPLICATE KEY UPDATE 
                    submission_link = VALUES(submission_link), 
                    submission_text = VALUES(submission_text), 
                    file_path = VALUES(file_path), 
                    status = VALUES(status), 
                    submitted_at = VALUES(submitted_at)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iisss", $hw_id, $student_id, $link, $text, $file_path);
        } else {
            // If no file uploaded, keep existing file path if updating, or null if inserting
            // This requires a bit more logic since ON DUPLICATE doesn't easily support "keep existing check" inside VALUES
            // So we stick to Select-Check logic BUT wrap in transaction + checking Logic or simple Upsert ignoring file if null.
            // Actually, if user submits text ONLY, we shouldn't overwrite file_path with NULL.
            // Let's stick to the Select logic but add Row Locking or just rely on the fact that student submitting twice isn't critical data loss usually,
            // BUT to be perfect:
            
            // Check existence first to decide on file_path preservation
             $chk = $conn->prepare("SELECT file_path FROM homework_submissions WHERE homework_id = ? AND student_id = ?");
             $chk->bind_param("ii", $hw_id, $student_id);
             $chk->execute();
             $existing = $chk->get_result()->fetch_assoc();
             $chk->close();
             
             $final_file_path = $file_path ?? ($existing['file_path'] ?? null);
             
             // Now UPSERT with determined path
             $sql = "INSERT INTO homework_submissions (homework_id, student_id, submission_link, submission_text, file_path, status, submitted_at) 
                     VALUES (?, ?, ?, ?, ?, 'submitted', NOW()) 
                     ON DUPLICATE KEY UPDATE 
                     submission_link = VALUES(submission_link), 
                     submission_text = VALUES(submission_text), 
                     file_path = VALUES(file_path),
                     status = VALUES(status),
                     submitted_at = VALUES(submitted_at)";
             $stmt = $conn->prepare($sql);
             $stmt->bind_param("iisss", $hw_id, $student_id, $link, $text, $final_file_path);
        }

        if ($stmt->execute()) {
            $message = "Assignment submitted successfully!";
            $messageType = "success";
        } else {
            $message = "Database Error: " . $conn->error;
            $messageType = "danger";
        }
        $stmt->close();
    }
}

// --- 2. FETCH DATA ---

// Get Student Class/Section/Session
$stmt = $conn->prepare("SELECT class_name, section, session_id, department_id, technology_id FROM students WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();
$class_name = $student['class_name'];
$section = $student['section'];
$student_session_id = $student['session_id'];
$student_dept_id = $student['department_id'];
$student_tech_id = $student['technology_id'];

// Fetch All Assignments + Submission Status
$sql = "SELECT h.*, h.token, s.subject_name, sub.status as sub_status, sub.id as sub_id, sub.grade, sub.feedback 
        FROM homework h 
        LEFT JOIN subjects s ON h.subject_id = s.id 
        LEFT JOIN homework_submissions sub ON h.id = sub.homework_id AND sub.student_id = ?
        WHERE h.institution_id = ? 
        AND h.class_name = ? 
        AND (h.section = ? OR h.section = '0' OR h.section = '' OR h.section IS NULL) 
        AND h.session_id = ?
        AND (h.department_id = ? OR h.department_id IS NULL OR h.department_id = 0)
        AND (h.technology_id = ? OR h.technology_id IS NULL OR h.technology_id = 0)
        ORDER BY h.due_date DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("iissiii", $student_id, $institution_id, $class_name, $section, $student_session_id, $student_dept_id, $student_tech_id);
$stmt->execute();
$assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Calculate Stats
$stats = [
    'total' => count($assignments),
    'submitted' => 0,
    'approved' => 0,
    'rejected' => 0
];

foreach ($assignments as $a) {
    if ($a['sub_status']) $stats['submitted']++;
    if ($a['sub_status'] === 'approved') $stats['approved']++;
    if ($a['sub_status'] === 'rejected') $stats['rejected']++;
}
?>

<?php if (!isset($_GET['ajax'])): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Assignments</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Poppins Font -->
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="assets/css/student_homework.css?v=<?php echo file_exists(__DIR__ . '/assets/css/student_homework.css') ? filemtime(__DIR__ . '/assets/css/student_homework.css') : time(); ?>">
<?php else: ?>
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<?php endif; ?>
<?php if (!isset($_GET['ajax'])): ?>
</head>
<body class="homework-standalone">
    <div class="container-fluid p-4 student-homework-page">
<?php else: ?>
    <!-- AJAX Container -> No Body/Container Wrapper -->
    <div class="row student-homework-page"><div class="col-12">
<?php endif; ?>

<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2 homework-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2 homework-breadcrumb-icon"></i> Assignment
        </div>
    </div>
</div>

<?php if ($message): ?>
    <div class="student-homework-toast d-none" data-message="<?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>" data-type="<?php echo htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8'); ?>"></div>
<?php endif; ?>

<!-- Stats Cards -->
<div class="row g-3 mb-4">
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $assignments ? count($assignments) : 0; ?></div>
                <div class="stat-label">Total Assigned</div>
            </div>
            <div class="icon-circle bg-primary bg-opacity-10 text-primary">
                <i class="fas fa-list-ul fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['submitted']; ?></div>
                <div class="stat-label">Submitted</div>
            </div>
            <div class="icon-circle bg-warning bg-opacity-10 text-warning">
                <i class="fas fa-edit fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['approved']; ?></div>
                <div class="stat-label">Approved</div>
            </div>
            <div class="icon-circle bg-success bg-opacity-10 text-success">
                <i class="fas fa-check-circle fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['rejected']; ?></div>
                <div class="stat-label">Not Approved</div>
            </div>
            <div class="icon-circle bg-danger bg-opacity-10 text-danger">
                <i class="fas fa-times-circle fa-lg"></i>
            </div>
        </div>
    </div>
</div>

<!-- Table -->
<div class="row">
    <div class="col-12">
        <div class="custom-table-card bg-white">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Assignment</th>
                            <th>Details</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($assignments)): ?>
                            <tr><td colspan="4" class="text-center py-5 text-muted">No assignments found</td></tr>
                        <?php else: ?>
                            <?php foreach ($assignments as $hw): 
                                $due_time = strtotime($hw['due_date']);
                                $due_end = strtotime($hw['due_date'] . ' 23:59:59');
                                $now = time();
                                $isOverdue = ($now > $due_end);
                                $isDueToday = (date('Y-m-d', $due_time) === date('Y-m-d'));
                                
                                $statusClass = 'status-not-submitted';
                                $statusLabel = $isDueToday ? 'Due Today' : 'Pending';
                                
                                if ($hw['sub_status'] == 'submitted') {
                                    $statusClass = 'status-submitted';
                                    $statusLabel = 'Submitted';
                                } elseif ($hw['sub_status'] == 'approved') {
                                    $statusClass = 'status-approved';
                                    $statusLabel = 'Approved';
                                } elseif ($hw['sub_status'] == 'rejected') {
                                    $statusClass = 'status-rejected';
                                    $statusLabel = 'Rejected';
                                } elseif ($isOverdue && !$hw['sub_status']) {
                                    $statusClass = 'status-overdue';
                                    $statusLabel = 'Overdue';
                                } elseif ($isDueToday && !$hw['sub_status']) {
                                    $statusClass = 'status-warning';
                                    $statusLabel = 'Due Today';
                                }

                                $safeData = htmlspecialchars(json_encode($hw), ENT_QUOTES, 'UTF-8');
                            ?>
                             <tr>
                                <td class="fw-bold text-dark">
                                    <div class="text-truncate homework-title"><?php echo htmlspecialchars($hw['title']); ?></div>
                                    <div class="text-muted small fw-normal homework-due">Due: <?php echo date('M d', $due); ?></div>
                                </td>
                                <td>
                                    <div class="text-dark fw-bold homework-subject"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></div>
                                    <?php if ($hw['grade']): ?>
                                        <div class="grade-text small">Grade: <?php echo htmlspecialchars($hw['grade']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><span class="status-badge <?php echo $statusClass; ?>"><?php echo $statusLabel; ?></span></td>
                                <td class="text-end">
                                    <div class="action-wrapper">
                                        <?php if ($hw['sub_status'] !== 'approved'): ?>
                                            <i class="fas fa-upload action-btn js-btn-open-submit" data-hw="<?php echo $safeData; ?>" title="Upload"></i>
                                        <?php endif; ?>
                                        <i class="far fa-eye action-btn js-btn-view-assignment" data-hw="<?php echo $safeData; ?>" title="View"></i>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- 1. VIEW ASSIGNMENT MODAL -->
<div class="modal fade" id="viewAssignmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold homework-modal-title">Assignment Information</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="card border border-light shadow-sm rounded-4 p-4">
                    
                    <!-- Title Section -->
                    <div class="mb-4">
                        <label class="text-muted small fw-bold text-uppercase mb-1 homework-meta-label">Title</label>
                        <h4 class="fw-bold text-dark mb-0 homework-view-title" id="viewTitle">Assignment Title</h4>
                    </div>

                    <!-- Meta Row -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1 homework-meta-label">Due Date</label>
                            <div class="d-flex align-items-center text-dark">
                                <i class="far fa-calendar-alt me-2 text-secondary"></i>
                                <span class="fw-bold homework-view-date" id="viewDueDate">Dec 12, 2025</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1 homework-meta-label">Grade / Status</label>
                            <div>
                                <span class="badge border rounded-pill px-3 py-2 fw-bold homework-view-status" id="viewStatus">Not Submitted</span>
                            </div>
                        </div>
                    </div>

                    <!-- Description as "Reference Links/Content" -->
                    <div class="mb-4">
                        <label class="text-muted small fw-bold text-uppercase mb-2 homework-meta-label">Description / Instructions</label>
                        <div class="bg-light rounded-3 p-3 border border-light text-secondary homework-description" id="viewDescription">
                            No description provided.
                        </div>
                    </div>

                    <!-- Teacher Feedback Section -->
                    <div id="feedbackSection" class="mb-4 d-none">
                        <div class="p-3 rounded-4 border-start border-4 border-primary bg-primary bg-opacity-10">
                            <label class="text-primary small fw-bold text-uppercase mb-1 homework-meta-label">Teacher's Feedback</label>
                            <div class="fw-bold text-dark mb-2" id="viewGradeDisplay">Grade: -</div>
                            <div class="text-secondary small homework-feedback" id="viewFeedback">
                                No feedback provided.
                            </div>
                        </div>
                    </div>

                    <!-- Attachments as "Reference Images" -->
                    <div>
                        <label class="text-muted small fw-bold text-uppercase mb-2 homework-meta-label">Reference Materials</label>
                        <div id="viewAttachments" class="d-flex flex-wrap gap-2">
                            <!-- Dynamic Content -->
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2. SUBMIT ASSIGNMENT MODAL -->
<div class="modal fade" id="submitAssignmentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 pt-4 px-4">
                <h5 class="modal-title fw-bold">Submit Assignment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="submitHomeworkForm" enctype="multipart/form-data">
                <div class="modal-body px-4 pb-4 pt-2">
                    <input type="hidden" name="action" value="submit_assignment">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
                    <input type="hidden" name="homework_id" id="submitHwId">

                    <div class="mb-4">
                        <label class="form-label fw-bold small text-muted text-uppercase">Submission Link *</label>
                        <input type="url" name="submission_link" class="form-control form-control-lg rounded-3 fs-6" placeholder="e.g. https://github.com/..." id="submitLink">
                        <div class="form-text small">Start with https://</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-bold small text-muted text-uppercase">Upload File</label>
                        <div class="p-3 border border-dashed rounded-3 text-center bg-light position-relative hover-shadow transition-all" id="dropZone">
                            <i class="fas fa-cloud-upload-alt fa-2x text-primary mb-2 opacity-50"></i>
                            <p class="small text-muted mb-0" id="fileLabel">Drag & drop or Click to Browse</p>
                            <input type="file" name="submission_file" id="fileInput" class="position-absolute top-0 start-0 w-100 h-100 opacity-0 cursor-pointer" accept=".pdf,.doc,.docx,.jpg,.png,.zip">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted text-uppercase">Notes</label>
                        <textarea name="submission_text" class="form-control rounded-3" rows="3" placeholder="Add any comments..." id="submitText"></textarea>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary rounded-pill py-2 fw-bold shadow-sm">
                            Submit Assignment
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="assets/js/student_homework.js"></script>
<?php if (!isset($_GET['ajax'])): ?>
    </div> <!-- End Container -->
    
    <!-- Bootstrap Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php else: ?>
        </div>
    </div>
<?php endif; ?>
