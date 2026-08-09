<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

require_once('../includes/student_security_helpers.php');
require_once('../includes/storage_helper.php');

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
    
    // File Upload Logic
    if (isset($_FILES['submission_file']) && $_FILES['submission_file']['error'] === UPLOAD_ERR_OK) {
        $max_size = 10 * 1024 * 1024; // 10MB
        if ($_FILES['submission_file']['size'] > $max_size) {
            $message = "File is too large. Boolean max is 10MB.";
            $messageType = "danger";
        } else {
            $allowed = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'zip', 'txt'];
            $ext = strtolower(pathinfo($_FILES['submission_file']['name'], PATHINFO_EXTENSION));
            
            // Check Storage Quota
            $quotaCheck = checkStorageQuota($conn, $institution_id, $_FILES['submission_file']['size']);
            
            if (!$quotaCheck['allowed']) {
                $message = $quotaCheck['message'];
                $messageType = "danger";
            } elseif (in_array($ext, $allowed)) {
                $upload_dir = '../uploads/submissions/';
                if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
                
                // Secure unique naming
                $new_name = 'sub_' . $student_id . '_' . $hw_id . '_' . uniqid() . '.' . $ext;
                $target_path = $upload_dir . $new_name;
                
                if (move_uploaded_file($_FILES['submission_file']['tmp_name'], $target_path)) {
                    $file_path = 'uploads/submissions/' . $new_name;
                } else {
                    $message = "Failed to upload file.";
                    $messageType = "danger";
                }
            } else {
                $message = "Invalid file type. Allowed: " . implode(', ', $allowed);
                $messageType = "danger";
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

<style>
    body {
        font-family: 'Signika', sans-serif !important;
        background-color: #f5f7ff; /* Match light blueish grey bg */
    }
<?php else: ?>
    <!-- Import Poppins Font if explicit loading needed -->
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
    /* Scoped styles for AJAX Content */
    .text-poppins { font-family: 'Signika', sans-serif !important; }
<?php endif; ?>

    .text-poppins { font-family: 'Poppins', sans-serif !important; }
    
    /* Stats Cards - Clean and professional design matching Attendance/Performance pages */
    .stat-card {
        background: #fff;
        border-radius: 12px;
        border: 1px solid #e5e7eb;
        padding: 20px 18px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        min-height: 100px;
    }
    .stat-number { 
        font-size: 1.75rem; 
        font-weight: 600; 
        color: #1f2937; 
        margin-bottom: 2px; 
        line-height: 1;
    }
    .stat-label { 
        color: #6b7280; 
        font-size: 0.813rem; 
        font-weight: 500; 
        line-height: 1.3;
    }
    .icon-circle { 
        width: 40px; 
        height: 40px; 
        border-radius: 50%; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        flex-shrink: 0;
    }
    
    /* Responsive Stats */
    @media (max-width: 768px) {
        .stat-card { padding: 16px 14px; }
        .stat-number { font-size: 1.5rem; }
        .icon-circle { width: 36px; height: 36px; }
    }
    
    /* Table Styling */
    .custom-table-card { 
        background: #fff;
        border-radius: 12px; 
        border: 1px solid #e5e7eb; 
        overflow: hidden; 
    }
    .table-responsive {
        overflow-x: visible !important;
    }
    .table {
        table-layout: fixed;
        width: 100%;
        margin-bottom: 0;
    }
    .table thead th {
        font-weight: 400;
        color: #9ca3af;
        background-color: #fff;
        border-bottom: 1px solid #f3f4f6 !important;
        padding: 12px 16px;
        text-transform: none;
        font-size: 0.875rem;
        vertical-align: middle;
    }
    .table tbody td {
        padding: 16px;
        color: #4a5568;
        font-size: 0.875rem;
        border-bottom: 1px solid #f3f4f6;
        vertical-align: middle;
    }
    .table tr:last-child td { border-bottom: none; }
    
    /* Fixed Column Widths - Optimized */
    .table th:nth-child(1) { width: 35%; } /* Assignment */
    .table th:nth-child(2) { width: 25%; } /* details - hidden on mobile */
    .table th:nth-child(3) { width: 25%; } /* Status */
    .table th:nth-child(4) { width: 15%; text-align: right; } /* Action */

    /* Clean Status Badges */
    .status-badge {
        display: inline-block;
        padding: 5px 10px;
        border-radius: 6px;
        font-size: 0.65rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        border: none;
        white-space: nowrap; 
    }
    
    /* Responsive Table Adjustments - Aggressive Mobile Opt */
    @media (max-width: 576px) {
        /* Hide Details column */
        .table th:nth-child(2), 
        .table td:nth-child(2) {
            display: none; 
        }
        
        /* Redistribute widths */
        .table th:nth-child(1) { width: 45% !important; }
        .table th:nth-child(3) { width: 35% !important; }
        .table th:nth-child(4) { width: 20% !important; }
        
        .table th, .table td {
            padding: 12px 6px !important;
        }
        .action-wrapper {
            gap: 12px;
        }
    }
    .status-not-submitted { background: #f3f4f6; color: #6b7280; }
    .status-submitted { background: #dbeafe; color: #2563eb; }
    .status-approved { background: #d1fae5; color: #059669; }
    .status-rejected { background: #fee2e2; color: #dc2626; }
    .status-overdue { background: #fee2e2; color: #991b1b; }

    /* Grade Display */
    .grade-text {
        font-weight: 700;
        color: #4f46e5;
        font-size: 0.9rem;
    }

    /* Action Icons Wrapper */
    .action-wrapper {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 12px; /* Increased gap */
    }

    /* Action Icons */
    .action-btn { 
        color: #64748b; 
        font-size: 1.1rem; 
        transition: color 0.2s; 
        cursor: pointer;
        padding: 4px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .action-btn:hover { color: #3b82f6; }

    /* Modals */
    .modal-content { border-radius: 16px; border: none; }
    .btn-primary { background-color: #3b82f6; border-color: #3b82f6; }
    .form-control:focus { box-shadow: 0 0 0 0.25rem rgba(59, 130, 246, 0.1); border-color: #3b82f6; }
    </style>
<?php if (!isset($_GET['ajax'])): ?>
</head>
<body style="background-color: #f5f7ff; font-family: 'Poppins', sans-serif;">
    <div class="container-fluid p-4">
<?php else: ?>
    <!-- AJAX Container -> No Body/Container Wrapper -->
    <div class="row">
        <div class="col-12">
<?php endif; ?>

<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Assignment
        </div>
    </div>
</div>

<?php if ($message): ?>
    <script>
        (function() {
            const msg = "<?php echo addslashes($message); ?>";
            const type = "<?php echo $messageType; ?>";
            if (typeof window.showToast === 'function') {
                window.showToast(msg, type);
            }
        })();
    </script>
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
                                $due = strtotime($hw['due_date']);
                                $isOverdue = time() > $due;
                                $statusClass = 'status-not-submitted';
                                $statusLabel = 'Pending';
                                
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
                                }

                                $safeData = htmlspecialchars(json_encode($hw), ENT_QUOTES, 'UTF-8');
                            ?>
                             <tr>
                                <td class="fw-bold text-dark">
                                    <div style="font-size: 0.9rem;" class="text-truncate"><?php echo htmlspecialchars($hw['title']); ?></div>
                                    <div class="text-muted small fw-normal" style="font-size: 0.75rem;">Due: <?php echo date('M d', $due); ?></div>
                                </td>
                                <td>
                                    <div class="text-dark fw-bold" style="font-size: 0.85rem;"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></div>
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
                <h5 class="modal-title fw-bold" style="font-size: 1.25rem;">Assignment Information</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="card border border-light shadow-sm rounded-4 p-4">
                    
                    <!-- Title Section -->
                    <div class="mb-4">
                        <label class="text-muted small fw-bold text-uppercase mb-1" style="font-size: 0.75rem; letter-spacing: 0.5px;">Title</label>
                        <h4 class="fw-bold text-dark mb-0" id="viewTitle" style="font-size: 1.5rem;">Assignment Title</h4>
                    </div>

                    <!-- Meta Row -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1" style="font-size: 0.75rem; letter-spacing: 0.5px;">Due Date</label>
                            <div class="d-flex align-items-center text-dark">
                                <i class="far fa-calendar-alt me-2 text-secondary"></i>
                                <span class="fw-bold" id="viewDueDate" style="font-size: 1.1rem;">Dec 12, 2025</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1" style="font-size: 0.75rem; letter-spacing: 0.5px;">Grade / Status</label>
                            <div>
                                <span class="badge border rounded-pill px-3 py-2 fw-bold" id="viewStatus" style="font-size: 0.85rem;">Not Submitted</span>
                            </div>
                        </div>
                    </div>

                    <!-- Description as "Reference Links/Content" -->
                    <div class="mb-4">
                        <label class="text-muted small fw-bold text-uppercase mb-2" style="font-size: 0.75rem; letter-spacing: 0.5px;">Description / Instructions</label>
                        <div class="bg-light rounded-3 p-3 border border-light text-secondary" id="viewDescription" style="min-height: 60px;">
                            No description provided.
                        </div>
                    </div>

                    <!-- Teacher Feedback Section -->
                    <div id="feedbackSection" class="mb-4 d-none">
                        <div class="p-3 rounded-4 border-start border-4 border-primary bg-primary bg-opacity-10">
                            <label class="text-primary small fw-bold text-uppercase mb-1" style="font-size: 0.75rem; letter-spacing: 0.5px;">Teacher's Feedback</label>
                            <div class="fw-bold text-dark mb-2" id="viewGradeDisplay">Grade: -</div>
                            <div class="text-secondary small" id="viewFeedback" style="font-style: italic;">
                                No feedback provided.
                            </div>
                        </div>
                    </div>

                    <!-- Attachments as "Reference Images" -->
                    <div>
                        <label class="text-muted small fw-bold text-uppercase mb-2" style="font-size: 0.75rem; letter-spacing: 0.5px;">Reference Materials</label>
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

<script>
    function updateFileLabel(input) {
        const label = document.getElementById('fileLabel');
        const dropZone = document.getElementById('dropZone');
        
        if (input.files && input.files[0]) {
            const fileName = input.files[0].name;
            label.innerHTML = `<span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i> ${fileName}</span>`;
            dropZone.classList.add('border-primary', 'bg-primary', 'bg-opacity-10');
            dropZone.classList.remove('border-dashed', 'bg-light');
        } else {
            label.innerText = 'Drag & drop or Click to Browse';
            dropZone.classList.remove('border-primary', 'bg-primary', 'bg-opacity-10');
            dropZone.classList.add('border-dashed', 'bg-light');
        }
    }

    function viewAssignment(data) {
        document.getElementById('viewTitle').innerText = data.title;
        document.getElementById('viewDueDate').innerText = data.due_date; // Ideally format this JS
        document.getElementById('viewDescription').innerText = data.description || 'No description provided.';
        
        // Status Badge Logic
        const badge = document.getElementById('viewStatus');
        badge.className = 'badge border rounded-pill px-3 py-2 fw-bold'; // Reset classes
        if (data.sub_status === 'submitted') {
            badge.classList.add('bg-info', 'bg-opacity-10', 'text-info', 'border-info');
            badge.innerText = 'SUBMITTED';
        } else if (data.sub_status === 'approved') {
            badge.classList.add('bg-success', 'bg-opacity-10', 'text-success', 'border-success');
            badge.innerText = 'APPROVED';
        } else if (data.sub_status === 'rejected') {
            badge.classList.add('bg-danger', 'bg-opacity-10', 'text-danger', 'border-danger');
            badge.innerText = 'REJECTED';
        } else {
            badge.classList.add('bg-secondary', 'bg-opacity-10', 'text-secondary', 'border-secondary');
            badge.innerText = 'NOT SUBMITTED';
        }

        // Feedback & Grade Display
        const feedbackSection = document.getElementById('feedbackSection');
        if (data.grade || data.feedback) {
            feedbackSection.classList.remove('d-none');
            document.getElementById('viewGradeDisplay').innerHTML = data.grade ? `<i class="fas fa-star me-2"></i>Grade: <span class="text-primary">${data.grade} / 100</span>` : 'Grade: Not Assigned';
            document.getElementById('viewFeedback').innerText = data.feedback || 'No written feedback provided.';
        } else {
            feedbackSection.classList.add('d-none');
        }

        // Attachments
        const attContainer = document.getElementById('viewAttachments');
        if (data.file_path) {
            // Check if image for preview
            const isImage = data.file_path.match(/\.(jpg|jpeg|png|gif|webp)$/i);
            
            if (isImage) {
                 attContainer.innerHTML = `
                    <div class="position-relative overflow-hidden rounded-3 border shadow-sm" style="width: 120px; height: 120px;">
                        <img src="../${data.file_path}" class="w-100 h-100" style="object-fit: cover;" id="viewAttImg">
                        <a href="../${data.file_path}" class="position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center bg-dark bg-opacity-50 opacity-0 hover-opacity-100 text-white text-decoration-none transition-all" download>
                            <i class="fas fa-download"></i>
                        </a>
                    </div>
                `;
                const imgEl = document.getElementById('viewAttImg');
                if (imgEl) {
                    imgEl.addEventListener('error', function() {
                        this.src = '../assets/img/logo.png';
                    });
                }
            } else {
                attContainer.innerHTML = `
                    <a href="../${data.file_path}" class="d-flex align-items-center p-3 rounded-3 border text-decoration-none text-dark bg-white shadow-sm hover-shadow transition-all" download style="min-width: 200px;">
                        <div class="bg-primary bg-opacity-10 text-primary rounded-circle p-2 me-3">
                            <i class="fas fa-file-alt fa-lg"></i>
                        </div>
                        <div>
                            <div class="fw-bold small text-truncate" style="max-width: 120px;">Attachment</div>
                            <div class="small text-muted" style="font-size: 0.7rem;">Click to download</div>
                        </div>
                    </a>
                `;
            }
        } else {
            attContainer.innerHTML = `
                <div class="bg-light rounded-3 p-4 text-center w-100 border border-dashed text-muted small">
                    No reference materials attached.
                </div>
            `;
        }

        new bootstrap.Modal(document.getElementById('viewAssignmentModal')).show();
    }

    function openSubmitModal(data) {
        document.getElementById('submitHwId').value = data.id;
        new bootstrap.Modal(document.getElementById('submitAssignmentModal')).show();
    }

    // AJAX Submission Fix
    (function(){
        const submitForm = document.getElementById('submitHomeworkForm');
        if (submitForm) {
            submitForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const btn = this.querySelector('button[type="submit"]');
                const originalText = btn.innerHTML;
                
                // UI Loading State
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Submitting...';

                const formData = new FormData(this);
                formData.append('action', 'submit_assignment');

                fetch('student_homework.php?ajax=1', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.text()) // Expect HTML response for portal reload
                .then(html => {
                     // Check if response looks like JSON error/success or HTML content
                     try {
                        const json = JSON.parse(html);
                        if(json.error) throw new Error(json.error);
                     } catch(e) {
                        // It's likely HTML content (success)
                        const contentArea = document.getElementById('content-area') || document.querySelector('.content-wrapper');
                        if (contentArea) {
                            contentArea.innerHTML = html;
                            // Close modal manually
                            const modalEl = document.getElementById('submitAssignmentModal');
                            if(modalEl) {
                                const modal = bootstrap.Modal.getInstance(modalEl);
                                if (modal) modal.hide();
                            }
                            
                            // Cleanup modal backdrops
                            document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
                            document.body.classList.remove('modal-open');
                            document.body.style.overflow = '';
                            document.body.style.paddingRight = '';

                            // Scroll to top
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                        } else {
                            location.reload();
                        }
                     }
                })
                .catch(err => {
                    console.error('Submission Error:', err);
                    if (typeof showToast === 'function') showToast('Error: ' + err.message, 'danger');
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                });
            });
        }

        document.getElementById('fileInput')?.addEventListener('change', function() {
            if (typeof updateFileLabel === 'function') updateFileLabel(this);
        });

        document.addEventListener('click', function(e) {
            const submitBtn = e.target.closest('.js-btn-open-submit[data-hw]');
            if (submitBtn) {
                try {
                    const data = JSON.parse(submitBtn.dataset.hw);
                    if (typeof openSubmitModal === 'function') openSubmitModal(data);
                } catch (err) {}
                return;
            }

            const viewBtn = e.target.closest('.js-btn-view-assignment[data-hw]');
            if (viewBtn) {
                try {
                    const data = JSON.parse(viewBtn.dataset.hw);
                    if (typeof viewAssignment === 'function') viewAssignment(data);
                } catch (err) {}
                return;
            }
        });
    })();
</script>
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
