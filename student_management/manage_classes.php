<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

if (!isset($_SESSION['user_id'])) {
    header("location: ../auth/login.php?redirect=" . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

$institution = requireInstitutionApproval($conn);
$institution_id = $institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// Standard Dynamic Permission Check
if (!checkPermission('manage_classes')) {
    $_SESSION['error_message'] = "Access Denied: Specialized permission 'manage_classes' is required.";
    if (!$isAjax) {
        header("Location: ../dashboard/dashboard_home.php");
        exit;
    } else {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Access Denied: Permission manage_classes required.']);
        exit;
    }
}


if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = ''; $messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($isAjax) header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $resp = ['status' => 'error', 'message' => 'Invalid CSRF token.'];
    } else {
        $action = $_POST['action'];
        
        if ($action === 'rename_class') {
            $old_name = trim($_POST['old_class_name'] ?? '');
            $new_name = trim($_POST['new_class_name'] ?? '');
            
            if (empty($old_name) || empty($new_name)) {
                $resp = ['status' => 'error', 'message' => 'Both old and new class names are required.'];
            } else if ($old_name === $new_name) {
                $resp = ['status' => 'error', 'message' => 'New class name must be different.'];
            } else {
                $conn->begin_transaction();
                try {
                    $tables = ['students', 'subjects', 'timetables', 'attendance', 'attendance_sessions', 'fee_structures', 'homework', 'quizzes'];
                    foreach($tables as $table) {
                        $stmt = $conn->prepare("UPDATE `$table` SET class_name = ? WHERE class_name = ? AND institution_id = ?");
                        if ($stmt) {
                            $stmt->bind_param("ssi", $new_name, $old_name, $institution_id);
                            $stmt->execute();
                            $stmt->close();
                        }
                    }
                    
                    // Specific for promotion history
                    $stmt_p1 = $conn->prepare("UPDATE student_promotion_history SET from_class = ? WHERE from_class = ? AND institution_id = ?");
                    if ($stmt_p1) { $stmt_p1->bind_param("ssi", $new_name, $old_name, $institution_id); $stmt_p1->execute(); $stmt_p1->close(); }
                    
                    $stmt_p2 = $conn->prepare("UPDATE student_promotion_history SET to_class = ? WHERE to_class = ? AND institution_id = ?");
                    if ($stmt_p2) { $stmt_p2->bind_param("ssi", $new_name, $old_name, $institution_id); $stmt_p2->execute(); $stmt_p2->close(); }
                    
                    // Specific for announcements target class
                    $stmt_a = $conn->prepare("UPDATE announcements SET target_class = ? WHERE target_class = ? AND institution_id = ?");
                    if ($stmt_a) { $stmt_a->bind_param("ssi", $new_name, $old_name, $institution_id); $stmt_a->execute(); $stmt_a->close(); }

                    $conn->commit();
                    logAdminAction($conn, $institution_id, $_SESSION['email'], "CLASS_RENAME", "Renamed class '$old_name' to '$new_name' across all modules.");
                    $resp = ['status' => 'success', 'message' => "Successfully centralized & renamed class '$old_name' to '$new_name' across all modules!"];
                } catch (Exception $e) {
                    $conn->rollback();
                    $resp = ['status' => 'error', 'message' => 'Database error during mass update.'];
                }
            }
        } else if ($action === 'rename_section') {
            $old_name = trim($_POST['old_section_name'] ?? '');
            $new_name = trim($_POST['new_section_name'] ?? '');
            
            if (empty($old_name) || empty($new_name)) {
                $resp = ['status' => 'error', 'message' => 'Both old and new section names are required.'];
            } else if ($old_name === $new_name) {
                $resp = ['status' => 'error', 'message' => 'New section name must be different.'];
            } else {
                $conn->begin_transaction();
                try {
                    $tables = ['students', 'subjects', 'timetables', 'attendance', 'attendance_sessions', 'homework', 'quizzes'];
                    foreach($tables as $table) {
                        $stmt = $conn->prepare("UPDATE `$table` SET section = ? WHERE section = ? AND institution_id = ?");
                        if ($stmt) {
                            $stmt->bind_param("ssi", $new_name, $old_name, $institution_id);
                            $stmt->execute();
                            $stmt->close();
                        }
                    }
                    $conn->commit();
                    logAdminAction($conn, $institution_id, $_SESSION['email'], "SECTION_RENAME", "Renamed section '$old_name' to '$new_name' across all modules.");
                    $resp = ['status' => 'success', 'message' => "Successfully renamed section '$old_name' to '$new_name' across all modules!"];
                } catch (Exception $e) {
                    $conn->rollback();
                    $resp = ['status' => 'error', 'message' => 'Database error during section update.'];
                }
            }
        } else {
            $resp = ['status' => 'error', 'message' => 'Unknown action.'];
        }
    }
    
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode($resp); exit; } // nosemgrep
    $message = $resp['message']; $messageType = $resp['status'];
}

// Fetch all distinct classes dynamically from active session data (Students & Timetables)
$classes = [];
$query = "
    SELECT class_name FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND class_name != '' AND class_name IS NOT NULL
    UNION
    SELECT class_name FROM timetables WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND class_name != '' AND class_name IS NOT NULL
";
$stmt = $conn->prepare($query);
$active_session_id = $institution['active_session_id'] ?? -1;
$stmt->bind_param("iiiiii", $institution_id, $active_session_id, $active_session_id, $institution_id, $active_session_id, $active_session_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    if (!empty(trim($row['class_name']))) {
        $classes[] = trim($row['class_name']);
    }
}
$stmt->close();

$classes = array_unique($classes);
sort($classes);

// Fetch all distinct sections dynamically from active session data
$sections = [];
$sec_query = "
    SELECT DISTINCT section FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section != '' AND section IS NOT NULL
    UNION
    SELECT DISTINCT section FROM timetables WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section != '' AND section IS NOT NULL
";
$stmt_sec = $conn->prepare($sec_query);
$stmt_sec->bind_param("iiiiii", $institution_id, $active_session_id, $active_session_id, $institution_id, $active_session_id, $active_session_id);
$stmt_sec->execute();
$res_sec = $stmt_sec->get_result();
while ($row = $res_sec->fetch_assoc()) { $sections[] = trim($row['section']); }
$sections = array_values(array_unique($sections));
sort($sections);
$stmt_sec->close();

// Fetch additional stats for the dashboard
$total_students = 0; $total_subjects = 0;
$stmt_stats = $conn->prepare("SELECT COUNT(*) as cnt FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND status='active'");
if ($stmt_stats) {
    $stmt_stats->bind_param("iii", $institution_id, $active_session_id, $active_session_id); $stmt_stats->execute();
    $total_students = $stmt_stats->get_result()->fetch_assoc()['cnt']; $stmt_stats->close();
}
$stmt_stats = $conn->prepare("SELECT COUNT(*) as cnt FROM subjects WHERE institution_id = ?");
if ($stmt_stats) {
    $stmt_stats->bind_param("i", $institution_id); $stmt_stats->execute();
    $total_subjects = $stmt_stats->get_result()->fetch_assoc()['cnt']; $stmt_stats->close();
}
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Classes — Student Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">
<?php endif; ?>

<style>
    /* ── Typography and Base ───── */
    :host, .container-fluid, .modal-content {
        font-family: 'Plus Jakarta Sans', sans-serif !important;
    }

    .head-header {
        font-weight: 800;
        letter-spacing: -0.5px;
        color: #1e293b;
    }

    .glass-panel {
        background: rgba(255, 255, 255, 0.7);
        backdrop-filter: blur(15px);
        -webkit-backdrop-filter: blur(15px);
        border: 1px solid rgba(255, 255, 255, 0.4);
        border-radius: 24px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.03);
        transform: translateZ(0); /* Fix for Safari white block glitch */
        -webkit-backface-visibility: hidden;
        backface-visibility: hidden;
    }

    /* ── Analytics Cards ───── */
    .icon-circle {
        width: 56px;
        height: 56px;
        border-radius: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }

    /* ── Class Card Styling ───── */
    .class-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 14px 20px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        transition: all 0.2s;
        min-height: 72px;
    }
    .class-card:hover { border-color: #cbd5e1; }
    
    .class-icon-wrapper {
        width: 44px; height: 44px; border-radius: 12px;
        background: #f8fafc; color: #4f46e5;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.1rem;
    }

    /* ── Modals Premium ───── */
    .modal-card { border: none; border-radius: 28px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.15); overflow: hidden; }
    .modal-header-clean { padding: 24px 28px; border-bottom: 1px solid #f1f5f9; display: flex; align-items: center; justify-content: space-between; }
    .modal-header-clean h5 { font-weight: 800; font-size: 1.25rem; color: #1e293b; margin: 0; letter-spacing: -0.02em; }
    .modal-body-clean { padding: 28px; }
    .modal-footer-clean { padding: 20px 28px; background: #f8fafc; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 12px; }

    .form-label-sm { font-size: 0.85rem; font-weight: 700; color: #475569; margin-bottom: 8px; display: block; }
    .form-control-clean {
        background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 12px 16px;
        font-size: 0.95rem; color: #1e293b; width: 100%; transition: all 0.2s;
    }
    .form-control-clean:focus { border-color: #4f46e5; background: #fff; box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1); outline: none; }
    
    .btn-modal-primary { background: #4f46e5; color: #fff; border: none; border-radius: 12px; padding: 12px 28px; font-weight: 700; font-size: 0.95rem; box-shadow: 0 4px 6px -1px rgba(79, 70, 229, 0.2); transition: all 0.2s; cursor: pointer; }
    .btn-modal-primary:hover { background: #4338ca; color: #fff; }
    .btn-modal-cancel { background: #fff; color: #64748b; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 12px 24px; font-weight: 700; font-size: 0.95rem; transition: all 0.2s; cursor: pointer; }

    .btn-rename-pill {
        background: #eef2ff; color: #4f46e5; border: none; border-radius: 50px;
        padding: 8px 16px; font-size: 0.8rem; font-weight: 700; transition: all 0.2s;
        white-space: nowrap;
        flex-shrink: 0;
    }
    .btn-rename-pill:hover { background: #4f46e5; color: #fff; transform: translateY(-1px); }

    .btn-add-main {
        background: #4f46e5; color: white; border-radius: 50px; padding: 10px 24px; font-weight: 700; 
        box-shadow: 0 10px 15px -3px rgba(79, 70, 229, 0.3); border: none; transition: all 0.3s;
    }
    .btn-add-main:hover { background: #4338ca; color: white; }

    /* Force hide unstyled modals from SPA parent */
    .search-modal-overlay {
        position: fixed !important;
        top: 0;
        left: 0;
        width: 100%;
        height: 100vh;
        z-index: 9999;
        display: none; /* Hide until triggered */
    }
    .search-modal {
        display: none !important;
    }
</style>

<div class="container-fluid px-4 py-4">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-0">
                <i class="fas fa-layer-group text-primary" style="font-size: 1.8rem;"></i>
                Grade & Class Management
            </h2>
            <div class="d-flex align-items-center gap-2 mt-1" style="color: #0ea5e9; font-weight: 500; font-size: 0.95rem;">
                <i class="fas fa-globe"></i>
                <span>Global: Applies to all sessions</span>
            </div>
        </div>
        <div>
            <button class="btn btn-add-main" data-bs-toggle="modal" data-bs-target="#addClassModal">
                <i class="fas fa-plus-circle me-2"></i>New Class
            </button>
        </div>
    </div>

    <!-- Analytics Dashboard -->
    <div class="row g-4 mb-5">
        <div class="col-xl-3 col-md-6">
            <div class="glass-panel p-4">
                <div class="d-flex align-items-center gap-4">
                    <div class="icon-circle bg-primary-subtle text-primary">
                        <i class="fas fa-chalkboard"></i>
                    </div>
                    <div>
                        <h3 class="fw-800 mb-0"><?php echo count($classes); ?></h3>
                        <p class="text-muted small fw-bold mb-0 uppercase letter-spacing-1">Active Classes</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="glass-panel p-4">
                <div class="d-flex align-items-center gap-4">
                    <div class="icon-circle bg-info-subtle text-info">
                        <i class="fas fa-shapes"></i>
                    </div>
                    <div>
                        <h3 class="fw-800 mb-0"><?php echo count($sections); ?></h3>
                        <p class="text-muted small fw-bold mb-0 uppercase letter-spacing-1">Active Sections</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="glass-panel p-4">
                <div class="d-flex align-items-center gap-4">
                    <div class="icon-circle bg-success-subtle text-success">
                        <i class="fas fa-user-graduate"></i>
                    </div>
                    <div>
                        <h3 class="fw-800 mb-0"><?php echo $total_students; ?></h3>
                        <p class="text-muted small fw-bold mb-0 uppercase letter-spacing-1">Total Enrolled</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="glass-panel p-4">
                <div class="d-flex align-items-center gap-4">
                    <div class="icon-circle bg-warning-subtle text-warning">
                        <i class="fas fa-book"></i>
                    </div>
                    <div>
                        <h3 class="fw-800 mb-0"><?php echo $total_subjects; ?></h3>
                        <p class="text-muted small fw-bold mb-0 uppercase letter-spacing-1">Mapped Subjects</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($message)): ?>
    <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'danger'; ?> rounded-4 mb-4 border-0 shadow-sm px-4 py-3">
        <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle text-success' : 'exclamation-triangle text-danger'; ?> me-2"></i>
        <span class="fw-600"><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-12">
            <div class="glass-panel p-4">
                <h5 class="fw-800 mb-4 text-dark uppercase letter-spacing-1" style="font-size: 0.9rem;">
                    <i class="fas fa-th-list me-2 text-primary"></i>System Registered Classes
                </h5>
                
                <?php if (empty($classes)): ?>
                    <div class="text-center py-5">
                        <div class="mb-3 text-muted" style="opacity: 0.3;"><i class="fas fa-folder-open fa-4x"></i></div>
                        <h6 class="fw-bold text-secondary">No recorded classes in your system yet.</h6>
                        <p class="small text-muted mb-0">Classes will be detected automatically from Students and Subjects.</p>
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach($classes as $c): ?>
                            <div class="col-xxl-3 col-xl-4 col-sm-6">
                                <div class="class-card">
                                    <div class="d-flex align-items-center gap-3 overflow-hidden" style="min-width: 0;">
                                        <div class="class-icon-wrapper">
                                            <i class="fas fa-school"></i>
                                        </div>
                                        <span class="fw-800 text-dark text-truncate" style="font-size: 1rem;" title="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></span>
                                    </div>
                                    <button class="btn-rename-pill js-btn-rename-class" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fas fa-pen me-1"></i> Sync Rename
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Section Management List -->
        <div class="col-lg-12">
            <div class="glass-panel p-4">
                <h5 class="fw-800 mb-4 text-dark uppercase letter-spacing-1" style="font-size: 0.9rem;">
                    <i class="fas fa-columns me-2 text-info"></i>System Registered Sections
                </h5>
                
                <?php if (empty($sections)): ?>
                    <div class="text-center py-5">
                        <div class="mb-3 text-muted" style="opacity: 0.3;"><i class="fas fa-layer-group fa-4x"></i></div>
                        <h6 class="fw-bold text-secondary">No recorded sections in your system yet.</h6>
                        <p class="small text-muted mb-0">Sections will be detected automatically from student records.</p>
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach($sections as $s): ?>
                            <div class="col-xxl-3 col-xl-4 col-sm-6">
                                <div class="class-card border-info-subtle">
                                    <div class="d-flex align-items-center gap-3 overflow-hidden" style="min-width: 0;">
                                        <div class="class-icon-wrapper bg-info-subtle text-info">
                                            <i class="fas fa-shapes"></i>
                                        </div>
                                        <span class="fw-800 text-dark text-truncate" style="font-size: 1rem;" title="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></span>
                                    </div>
                                    <button class="btn-rename-pill bg-info-subtle text-info js-btn-rename-section" data-section-name="<?php echo htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fas fa-pen me-1"></i> Rename
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Rename Class Modal -->
<div class="modal fade" id="renameClassModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5 class="fw-800"><i class="fas fa-sync-alt me-2 text-primary"></i>Centralized Rename</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="formRenameClass" data-ajax-self>
                <div class="modal-body-clean">
                    <div class="alert alert-info border-0 rounded-4 mb-4 px-3 py-3" style="background:#eef2ff; color:#4f46e5; font-size:0.85rem;">
                        <i class="fas fa-info-circle me-2"></i> This will rename the class across <strong>all academic modules</strong> including students, subjects, and timetables.
                    </div>
                    
                    <input type="hidden" name="action" value="rename_class">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="old_class_name" id="oldClassInput">
                    
                    <div class="mb-4">
                        <label class="form-label-sm">CURRENT NAME</label>
                        <input type="text" id="displayOldName" class="form-control-clean" style="background: #f1f5f9; opacity: 0.7;" readonly disabled>
                    </div>
                    
                    <div class="mb-2">
                        <label class="form-label-sm">NEW CLASS NAME <span class="text-danger">*</span></label>
                        <input type="text" name="new_class_name" id="newClassInput" class="form-control-clean" required placeholder="e.g. 10th Grade A">
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary" id="btnRenameSubmit">
                        <i class="fas fa-save me-1"></i> Apply Globally
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openRenameModal(oldName) {
    document.getElementById('oldClassInput').value = oldName;
    document.getElementById('displayOldName').value = oldName;
    document.getElementById('newClassInput').value = oldName;
    
    // Focus after modal fade
    setTimeout(() => {
        const i = document.getElementById('newClassInput');
        i.focus();
        i.setSelectionRange(0, i.value.length);
    }, 400);
    
    new bootstrap.Modal(document.getElementById('renameClassModal')).show();
}

function processRenameClass(e, form) {
    e.preventDefault();
    
    const btn = document.getElementById('btnRenameSubmit');
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating everywhere...';
    
    const fd = new FormData(form);
    fd.append('ajax', '1');
    
    fetch('manage_classes.php', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(d => {
        if(d.status === 'success') {
            bootstrap.Modal.getInstance(document.getElementById('renameClassModal')).hide();
            if(typeof window.showToast === 'function') {
                window.showToast(d.message, 'success');
            } else {
                alert(d.message);
            }
            setTimeout(() => {
                if(typeof loadModule === 'function') loadModule('manage_classes.php');
                else location.reload();
            }, 500);
        } else {
            if(typeof window.showToast === 'function') window.showToast(d.message, 'danger');
            else alert(d.message);
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    })
    .catch(err => {
        alert('Network error during update.');
        btn.disabled = false;
        btn.innerHTML = orig;
    });
}
function openRenameSectionModal(oldName) {
    document.getElementById('oldSecInput').value = oldName;
    document.getElementById('displayOldSecName').value = oldName;
    document.getElementById('newSecInput').value = oldName;
    
    setTimeout(() => {
        const i = document.getElementById('newSecInput');
        i.focus();
        i.setSelectionRange(0, i.value.length);
    }, 400);
    
    new bootstrap.Modal(document.getElementById('renameSectionModal')).show();
}

function processRenameSection(e, form) {
    e.preventDefault();
    const btn = document.getElementById('btnRenameSecSubmit');
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating sections...';
    
    const fd = new FormData(form);
    fd.append('ajax', '1');
    
    fetch('manage_classes.php', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(d => {
        if(d.status === 'success') {
            bootstrap.Modal.getInstance(document.getElementById('renameSectionModal')).hide();
            if(typeof window.showToast === 'function') window.showToast(d.message, 'success');
            else alert(d.message);
            setTimeout(() => {
                if(typeof loadModule === 'function') loadModule('manage_classes.php');
                else location.reload();
            }, 500);
        } else {
            if(typeof window.showToast === 'function') window.showToast(d.message, 'danger');
            else alert(d.message);
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    })
    .catch(err => {
        alert('Network error.');
        btn.disabled = false;
        btn.innerHTML = orig;
    });
}

document.addEventListener('click', function(e) {
    const classBtn = e.target.closest('.js-btn-rename-class[data-class-name]');
    if (classBtn) {
        const className = classBtn.dataset.className;
        if (typeof openRenameModal === 'function') openRenameModal(className);
        return;
    }

    const secBtn = e.target.closest('.js-btn-rename-section[data-section-name]');
    if (secBtn) {
        const secName = secBtn.dataset.sectionName;
        if (typeof openRenameSectionModal === 'function') openRenameSectionModal(secName);
        return;
    }
});

document.getElementById('formRenameClass')?.addEventListener('submit', function(e) {
    if (typeof processRenameClass === 'function') processRenameClass(e, this);
});

document.getElementById('formRenameSection')?.addEventListener('submit', function(e) {
    if (typeof processRenameSection === 'function') processRenameSection(e, this);
});
</script>

<!-- Rename Section Modal -->
<div class="modal fade" id="renameSectionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5 class="fw-800"><i class="fas fa-sync-alt me-2 text-info"></i>Rename Section</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="formRenameSection" data-ajax-self>
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="rename_section">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="old_section_name" id="oldSecInput">
                    
                    <div class="mb-4">
                        <label class="form-label-sm">CURRENT SECTION</label>
                        <input type="text" id="displayOldSecName" class="form-control-clean" readonly disabled>
                    </div>
                    
                    <div class="mb-2">
                        <label class="form-label-sm">NEW SECTION NAME <span class="text-danger">*</span></label>
                        <input type="text" name="new_section_name" id="newSecInput" class="form-control-clean" required placeholder="e.g. B">
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary bg-info shadow-none" id="btnRenameSecSubmit">
                        <i class="fas fa-check me-1"></i> Update Section
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Class Modal -->
<div class="modal fade" id="addClassModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean" style="background: #eef2ff;">
                <h5 class="fw-800 text-primary"><i class="fas fa-lightbulb me-2"></i>How to Add a Class</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body-clean">
                <p class="text-secondary" style="font-size:0.95rem; line-height:1.6;">
                    ScholarAims uses an <strong>intelligence-based tagging system</strong>. You don't need to pre-configure classes!
                </p>
                <div class="p-4 mt-3 rounded-4" style="background:#f8fafc; border:1px solid #e2e8f0;">
                    <h6 class="fw-800 text-dark mb-3" style="font-size: 0.9rem;">To create a new class:</h6>
                    <div class="d-flex flex-column gap-3">
                        <div class="d-flex gap-3">
                            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 24px; height: 24px; flex-shrink: 0; font-size: 0.75rem; font-weight: 800;">1</div>
                            <p class="text-muted small mb-0">Open the <strong>Students</strong> or <strong>Subjects</strong> module.</p>
                        </div>
                        <div class="d-flex gap-3">
                            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 24px; height: 24px; flex-shrink: 0; font-size: 0.75rem; font-weight: 800;">2</div>
                            <p class="text-muted small mb-0">In the <strong>Class Name</strong> field, simply type the new name.</p>
                        </div>
                        <div class="d-flex gap-3">
                            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 24px; height: 24px; flex-shrink: 0; font-size: 0.75rem; font-weight: 800;">3</div>
                            <p class="text-muted small mb-0">The system will instantly register and sync it everywhere!</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer-clean" style="justify-content: center;">
                <button type="button" class="btn-modal-primary px-5" data-bs-dismiss="modal">
                    I Understand
                </button>
            </div>
        </div>
    </div>
</div>

<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
<?php endif; ?>
