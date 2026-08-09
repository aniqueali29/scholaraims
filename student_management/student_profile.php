<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

require_once('../includes/student_security_helpers.php');
$student_id = getStudentIdForSession($conn); 

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}
$institution_id = $_SESSION['institution_id'];
$message = '';
$messageType = '';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Verify CSRF Token
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        if (isset($_GET['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => 'Security Check Failed (CSRF). Please refresh.']);
            exit;
        }
        die('<div class="alert alert-danger">Security Check Failed (CSRF). Please refresh the page.</div>');
    }
    
    if ($action === 'update_profile') {
        $new_phone = trim($_POST['phone'] ?? '');
        $cur_stmt = $conn->prepare("SELECT phone FROM students WHERE id = ?");
        $cur_stmt->bind_param("i", $student_id);
        $cur_stmt->execute();
        $current_data = $cur_stmt->get_result()->fetch_assoc();
        $cur_stmt->close();

        $updates = [];
        $types = "";
        $params = [];
        
        // Update Phone with Validation removed - Student can no longer edit phone
        
        if (!empty($updates) && empty($message)) {
            $sql = "UPDATE students SET " . implode(", ", $updates) . " WHERE id = ? AND institution_id = ?";
            $params[] = $student_id;
            $params[] = $institution_id;
            $types .= "ii";
            
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) {
                $message = "Profile details updated successfully.";
                $messageType = "success";
            } else {
                $message = "Error updating details: " . $conn->error;
                $messageType = "danger";
            }
            $stmt->close();
        } elseif (empty($message) && empty($updates)) {
            $message = "No changes detected.";
            $messageType = "info";
        }

        // Return JSON for AJAX (Issue 5.6)
        if (isset($_GET['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['status' => $messageType === 'danger' ? 'error' : $messageType, 'message' => $message]);
            exit;
        }
    }
}

// Fetch Student Data with User Email fallback and Dept/Tech names
$stmt = $conn->prepare("
    SELECT s.*, u.email as user_email, d.name as department_name, t.name as technology_name 
    FROM students s 
    LEFT JOIN users u ON s.username = u.username 
    LEFT JOIN departments d ON s.department_id = d.id
    LEFT JOIN technologies t ON s.technology_id = t.id
    WHERE s.id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$student) {
    die('<div class="alert alert-danger">Student not found.</div>');
}

// Determine Email to Display
$display_email = !empty($student['email']) ? $student['email'] : ($student['user_email'] ?? '');
?>

<!-- Import Signika Font -->
<link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    body { font-family: 'Signika', sans-serif !important; }
</style>

<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> <?php echo htmlspecialchars($student['class_name'] ?? 'Class'); ?>
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Profile
        </div>
    </div>
</div>

<div class="row">
    <!-- Left Column: Profile Card -->
    <div class="col-md-4 grid-margin stretch-card">
        <div class="card">
            <div class="card-body text-center">
                <div class="mb-4">
                    <?php 
                        // Issue 5.7: Dynamic Profile Pic Logic
                        $profilePic = 'assets/img/student_default.png';
                        if (!empty($display_email)) {
                            $hash = md5($display_email);
                            // Check for avatars in the relative path from the current directory
                            $upload_dir = __DIR__ . '/../uploads/avatars/';
                            $matches = glob($upload_dir . $hash . '.*');
                            if($matches && count($matches) > 0) {
                                $ext = pathinfo($matches[0], PATHINFO_EXTENSION);
                                if(in_array(strtolower($ext), ['jpg','jpeg','png','gif','webp'])) {
                                    $profilePic = '../uploads/avatars/' . basename($matches[0]) . '?v=' . filemtime($matches[0]);
                                }
                            }
                        }
                        
                        // Fallback to Student Table Image
                        if ($profilePic === '../assets/img/default.png' && !empty($student['student_image']) && $student['student_image'] !== 'placeholder.png') {
                            $candidate = '../registration-portal/uploads/' . $student['student_image'];
                            if (file_exists($candidate)) {
                                $profilePic = 'api/view_attachment.php?file=' . urlencode($student['student_image']);
                            }
                        }
                    ?>
                    <img src="<?php echo $profilePic; ?>" alt="profile" class="img-lg rounded-circle mb-3">
                    <h4><?php echo htmlspecialchars($student['name']); ?></h4>
                    <p class="text-muted mb-0">Student</p>
                </div>
                
                <div class="border-top pt-3 text-start">
                    <div class="row mb-2">
                        <div class="col-5 text-muted">Roll No:</div>
                        <div class="col-7 font-weight-bold"><?php echo htmlspecialchars($student['roll_no']); ?></div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-5 text-muted">Class:</div>
                        <div class="col-7 font-weight-bold">
                            <?php echo htmlspecialchars($student['class_name']); ?>
                            <?php if (!empty($student['section'])): ?>
                                <span class="text-secondary fw-normal">(Section <?php echo htmlspecialchars($student['section']); ?>)</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (!empty($student['department_name'])): ?>
                        <div class="row mb-2">
                            <div class="col-5 text-muted">Program:</div>
                            <div class="col-7 font-weight-bold text-primary"><?php echo htmlspecialchars($student['department_name']); ?></div>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($student['technology_name'])): ?>
                        <div class="row mb-2">
                            <div class="col-5 text-muted">Technology:</div>
                            <div class="col-7 font-weight-bold text-info"><?php echo htmlspecialchars($student['technology_name']); ?></div>
                        </div>
                    <?php endif; ?>
                    <div class="row mb-2">
                        <div class="col-5 text-muted">Status:</div>
                        <div class="col-7">
                            <?php 
                                $status = strtolower($student['status'] ?? 'active');
                                $badgeClass = 'badge-success';
                                if ($status === 'graduated') $badgeClass = 'badge-info';
                                if ($status === 'suspended' || $status === 'inactive') $badgeClass = 'badge-danger';
                            ?>
                            <span class="badge <?php echo $badgeClass; ?> rounded-pill px-3"><?php echo ucfirst($status); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Right Column: Details & Edit -->
    <div class="col-md-8 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <h4 class="card-title">Personal Details</h4>
                
                <?php if ($message && !isset($_GET['ajax'])): ?>
                    <script>
                        (function() {
                            const msg = "<?php echo addslashes($message); ?>";
                            const type = "<?php echo $messageType; ?>";
                            // Ensure the toast function is available (it's defined in the main portal layout)
                            if (typeof window.showToast === 'function') {
                                window.showToast(msg, type);
                            } else {
                                console.warn('showToast not defined:', msg);
                            }
                        })();
                    </script>
                <?php endif; ?>

                <form class="forms-sample" id="formStudentProfile" method="POST">
                    <input type="hidden" name="action" value="update_profile">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Full Name</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['name']); ?>" disabled>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Father's Name</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars(strip_tags($student['father_name'] ?? '')); ?>" disabled>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Academic Program</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['department_name'] ?? 'N/A'); ?>" disabled>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Technology/Branch</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['technology_name'] ?? 'N/A'); ?>" disabled>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Email</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($display_email); ?>" disabled>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Phone Number</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" name="phone" value="<?php echo htmlspecialchars($student['phone'] ?? ''); ?>" disabled>
                            <small class="text-muted">Contact administration to update your mobile number.</small>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary me-2">Save Changes</button>
                        <button type="button" class="btn btn-light js-btn-load-module" data-module="student_overview.php">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function submitProfileForm(e, form) {
    e.preventDefault();
    const btn = form.querySelector('button[type="submit"]');
    const originalText = btn.innerHTML;
    
    // UI Feedback
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
    
    const formData = new FormData(form);
    
    fetch('student_profile.php?ajax=1', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            if (typeof showToast === 'function') showToast(data.message, 'success');
        } else if (data.status === 'info') {
             if (typeof showToast === 'function') showToast(data.message, 'info');
        } else {
            if (typeof showToast === 'function') showToast(data.message, 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        if (typeof showToast === 'function') showToast('An error occurred while saving.', 'danger');
    })
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = originalText;
    });
}

document.getElementById('formStudentProfile')?.addEventListener('submit', function(e) {
    if (typeof submitProfileForm === 'function') submitProfileForm(e, this);
});

document.addEventListener('click', function(e) {
    const modBtn = e.target.closest('.js-btn-load-module[data-module]');
    if (modBtn) {
        const modUrl = modBtn.dataset.module;
        if (modUrl && typeof loadModule === 'function') loadModule(modUrl, null);
    }
});
</script>
