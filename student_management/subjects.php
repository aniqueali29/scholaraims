<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin page
// Strict check: Only redirect if role is student AND they have a confirmed student_id
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

// CHECK INSTITUTION APPROVAL
$check = checkInstitutionApproval($conn);
$is_suspended = false;
$suspension_message = '';

if (!$check['approved']) {
    if ($check['institution'] && $check['institution']['approval_status'] === 'suspended') {
        $is_suspended = true;
        $suspension_message = $check['message'];
        $institution = $check['institution'];
    } else {
        $_SESSION['error_message'] = $check['message'];
        header("Location: institution_register.php");
        exit;
    }
} else {
    $institution = $check['institution'];
}

// PERMISSION CHECK
if (!checkPermission('subjects')) {
    $_SESSION['error_message'] = "Access Denied: You do not have permission to manage subjects.";
    header("Location: ../dashboard/dashboard_home.php");
    exit;
}

$institution_id = $institution['id'];
$isAjax = isset($_GET['ajax']);

// User Role & Technology Restriction Logic
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

// Fetch ALL assigned technologies for the user from pivot table
$user_tech_ids = [];
if (!empty($_SESSION['user_id'])) {
    $u_tech_res = $conn->query("SELECT technology_id FROM user_technologies WHERE user_id = " . intval($_SESSION['user_id']));
    while ($ut_row = $u_tech_res->fetch_assoc()) {
        $user_tech_ids[] = intval($ut_row['technology_id']);
    }
}

// Fallback legacy single-tech session references if needed elsewhere
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : ($_SESSION['technology_id'] ?? 0);
$user_dept_id = $_SESSION['department_id'] ?? 0;

// Get Technologies for Dropdowns (Filtered by assignment for restricted roles)
$all_technologies = [];
$tech_sql = "SELECT t.id, t.name as tech_name, d.name as dept_name 
             FROM technologies t 
             JOIN departments d ON t.dept_id = d.id 
             WHERE d.institution_id = $institution_id";

if ($is_restricted_role && !empty($user_tech_ids)) {
    $tech_sql .= " AND t.id IN (" . implode(',', $user_tech_ids) . ")";
}

$tech_sql .= " ORDER BY d.name, t.name";
$tech_res = $conn->query($tech_sql);
while ($row = $tech_res->fetch_assoc()) {
    $all_technologies[] = $row;
}

// Get Sections for Dropdowns
$all_sections = [];
$active_session_id = $institution['active_session_id'] ?? -1;
$sec_res = $conn->prepare("SELECT DISTINCT TRIM(section) as section FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section != '' AND section IS NOT NULL
                           UNION
                           SELECT DISTINCT TRIM(section) as section FROM subjects WHERE institution_id = ? AND section != '' AND section IS NOT NULL
                           ORDER BY section");
$sec_res->bind_param("iiii", $institution_id, $active_session_id, $active_session_id, $institution_id);
$sec_res->execute();
$sec_raw = $sec_res->get_result();
while ($row = $sec_raw->fetch_assoc()) {
    $all_sections[] = $row['section'];
}
$sec_res->close();

// CSRF check
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = '';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && !$is_suspended) {
    // JSON Response Header for AJAX
    if ($isAjax) {
        header('Content-Type: application/json');
    }

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Invalid CSRF token.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];
        
        if ($action === 'add_subject') {
            $subject_name = trim($_POST['subject_name'] ?? '');
            $class_name = trim($_POST['class_name'] ?? '');
            $section = trim($_POST['section'] ?? '');
            $technology_id = !empty($_POST['technology_id']) ? intval($_POST['technology_id']) : null;
            
            // Server-side validation for restricted roles
            if ($is_restricted_role && !empty($user_tech_ids)) {
                if ($technology_id && !in_array($technology_id, $user_tech_ids)) {
                    $message = "Error: You are not authorized to add subjects for this technology.";
                    $messageType = 'error';
                    if ($isAjax) { echo json_encode(['status' => 'error', 'message' => $message]); exit; }
                    return;
                } elseif (!$technology_id) {
                     // If optional tech is left empty, force to the user's first tech if they are restricted
                     $technology_id = $user_tech_ids[0];
                }
            }

            if (!empty($subject_name) && !empty($class_name)) {
                // Issue 9.4: Check for Duplicates (including section and technology)
                $dup_q = "SELECT id FROM subjects WHERE institution_id = ? AND subject_name = ? AND class_name = ?";
                $dup_p = [$institution_id, $subject_name, $class_name];
                $dup_t = "iss";
                
                if ($section !== '') {
                    $dup_q .= " AND section = ?";
                    $dup_p[] = $section;
                    $dup_t .= "s";
                } else {
                    $dup_q .= " AND (section = '' OR section IS NULL)";
                }

                if ($technology_id) {
                    $dup_q .= " AND technology_id = ?";
                    $dup_p[] = $technology_id;
                    $dup_t .= "i";
                } else {
                    $dup_q .= " AND (technology_id IS NULL OR technology_id = 0)";
                }
                
                $dup_check = $conn->prepare($dup_q);
                $dup_check->bind_param($dup_t, ...$dup_p);
                $dup_check->execute();
                if ($dup_check->get_result()->num_rows > 0) {
                     $dup_check->close(); 
                     $display_section = rtrim($section, '.');
                     $message = "This subject already exists for Class $class_name" . ($display_section ? " Section $display_section" : "") . ".";
                     $messageType = 'error';
                } else {
                    $dup_check->close();

                    // Issue 9.3: Verify Class Exists (Basic check against existing students or if allow-empty)
                    // We'll check if any students exist, OR if the class is already in the drop-down list logic (from students)
                    $class_check = $conn->prepare("SELECT id FROM students WHERE institution_id = ? AND class_name = ? LIMIT 1");
                    $class_check->bind_param("is", $institution_id, $class_name);
                    $class_check->execute();
                    if ($class_check->get_result()->num_rows === 0) {
                        $message = "Warning: Class '$class_name' has no students yet. Subject created.";
                    }
                    $class_check->close();

                    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section, technology_id) VALUES (?, ?, ?, ?, ?)");
                    $stmt->bind_param("isssi", $institution_id, $subject_name, $class_name, $section, $technology_id);
                    
                    if ($stmt->execute()) {
                        $new_subject_id = $conn->insert_id;
                        
                        $tech_name = '';
                        if ($technology_id) {
                            $t_chk = $conn->prepare("SELECT name FROM technologies WHERE id = ?");
                            $t_chk->bind_param("i", $technology_id);
                            $t_chk->execute();
                            $t_res = $t_chk->get_result()->fetch_assoc();
                            $tech_name = $t_res['name'] ?? '';
                            $t_chk->close();
                        }
                        $log_details = "Added subject: $subject_name for Class: $class_name";
                        if ($section) $log_details .= " (Section: $section)";
                        if ($tech_name) $log_details .= " [Tech: $tech_name]";
                        $log_details .= " (ID: $new_subject_id)";
                        
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "SUBJECT_ADD", $log_details);
                        $active_session_id = $institution['active_session_id'] ?? 0;
                        $zero_session = intval($active_session_id);

                        $day = $_POST['day'] ?? '';
                        $start_time = $_POST['start_time'] ?? '';
                        $end_time = $_POST['end_time'] ?? '';
                        $tt_tech_val = $technology_id ?: 0;

                        if (!empty($day) && !empty($start_time) && !empty($end_time)) {
                            // Manual Schedule Provided
                            if (strtotime($end_time) > strtotime($start_time)) {
                                $tt_stmt = $conn->prepare(
                                    "INSERT INTO timetables 
                                     (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number)
                                     VALUES (?, ?, ?, ?, ?, ?, 0, '', NULL, ?, ?, ?, '')"
                                );
                                $tt_stmt->bind_param("iissiisss", $institution_id, $zero_session, $class_name, $section, $new_subject_id, $tt_tech_val, $day, $start_time, $end_time);
                                $tt_stmt->execute();
                                $tt_stmt->close();
                                $message = "Subject added and scheduled for $day!";
                            } else {
                                $message = "Subject added! (Manual time skipped: End time must be after start time)";
                            }
                        } else {
                            // AUTOMATIC SCHEDULING (Smart Spread behavior)
                            $count_q = "SELECT COUNT(*) as cnt FROM subjects WHERE institution_id = ? AND class_name = ?";
                            $count_p = [$institution_id, $class_name];
                            $count_t = "is";
                            if ($section !== '') {
                                $count_q .= " AND section = ?";
                                $count_p[] = $section;
                                $count_t .= "s";
                            } else {
                                $count_q .= " AND (section = '' OR section IS NULL)";
                            }
                            $count_stmt = $conn->prepare($count_q);
                            $count_stmt->bind_param($count_t, ...$count_p);
                            $count_stmt->execute();
                            $subject_count = $count_stmt->get_result()->fetch_assoc()['cnt'] ?? 1;
                            $count_stmt->close();

                            $days_list = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                            $slots_per_day = 8; // 8 AM to 4 PM
                            
                            $day_idx = floor(($subject_count - 1) / $slots_per_day);
                            $target_day = $days_list[$day_idx % 7];
                            $slot_offset = ($subject_count - 1) % $slots_per_day;
                            
                            $start_hour  = 8 + $slot_offset;
                            $auto_start  = sprintf('%02d:00:00', $start_hour);
                            $auto_end    = sprintf('%02d:00:00', $start_hour + 1);

                            $tt_stmt = $conn->prepare(
                                "INSERT INTO timetables 
                                 (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number)
                                 VALUES (?, ?, ?, ?, ?, ?, 0, '', NULL, ?, ?, ?, '')"
                            );
                            $tt_stmt->bind_param("iissiisss", $institution_id, $zero_session, $class_name, $section, $new_subject_id, $tt_tech_val, $target_day, $auto_start, $auto_end);
                            $tt_stmt->execute();
                            $tt_stmt->close();
                            
                            $nice_time = date('h:i A', strtotime($auto_start));
                            $message = "Subject added! Automatically scheduled for $target_day at $nice_time.";
                        }
                        $messageType = 'success';
                    } else {
                        // Issue 9.5: Sanitize Error
                        error_log("Add subject error: " . $conn->error);
                        $message = "Error adding subject. Please try again.";
                        $messageType = 'error';
                    }
                    $stmt->close();
                }
            } else {
                $message = "Subject Name and Class are required.";
                $messageType = 'error';
            }
        } elseif ($action === 'delete_subject') {
            // Issue 9.1: Re-verify Permission
            if (!checkPermission('subjects')) {
                 if ($isAjax) { echo json_encode(['status'=>'error', 'message'=>'Unauthorized']); exit; }
                 else { die("Unauthorized"); }
            }

            $subject_id = intval($_POST['subject_id'] ?? 0);
            if ($subject_id > 0) {
                // Issue 9.2: Check Dependencies (Timetables)
                $dep_check = $conn->prepare("SELECT COUNT(*) as count FROM timetables WHERE subject_id = ?");
                $dep_check->bind_param("i", $subject_id);
                $dep_check->execute();
                $dep_res = $dep_check->get_result()->fetch_assoc();
                $dep_check->close();

                if ($dep_res['count'] > 0) {
                    $message = "Cannot delete: Subject is used in {$dep_res['count']} timetable entries.";
                    $messageType = 'error';
                } else {
                    // Fetch name for log
                    $get_name = $conn->prepare("SELECT subject_name, class_name, section FROM subjects WHERE id = ?");
                    $get_name->bind_param("i", $subject_id);
                    $get_name->execute();
                    $s = $get_name->get_result()->fetch_assoc();
                    $s_name = $s['subject_name'] ?? 'Unknown';
                    $s_class = $s['class_name'] ?? 'Unknown';
                    $s_sec = $s['section'] ?? '';

                    $stmt = $conn->prepare("DELETE FROM subjects WHERE id = ? AND institution_id = ?");
                    $stmt->bind_param("ii", $subject_id, $institution_id);
                    if ($stmt->execute()) {
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "SUBJECT_DELETE", "Deleted subject: $s_name for Class: $s_class" . ($s_sec ? " (Section: $s_sec)" : "") . " (ID: $subject_id)");
                        $message = "Subject deleted successfully!";
                        $messageType = 'success';
                    } else {
                         error_log("Delete subject error: " . $conn->error);
                        $message = "Error deleting subject.";
                        $messageType = 'error';
                    }
                    $stmt->close();
                }
            }
        } elseif ($action === 'force_delete_subject') {
            // Delete all timetable entries for this subject, then delete the subject itself
            if (!checkPermission('subjects')) {
                if ($isAjax) { echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); exit; }
                else { die('Unauthorized'); }
            }
            $subject_id = intval($_POST['subject_id'] ?? 0);
            if ($subject_id > 0) {
                // Verify ownership
                $own_chk = $conn->prepare("SELECT id FROM subjects WHERE id = ? AND institution_id = ?");
                $own_chk->bind_param("ii", $subject_id, $institution_id);
                $own_chk->execute();
                if ($own_chk->get_result()->num_rows === 0) {
                    $own_chk->close(); 
                    $message = 'Subject not found.';
                    $messageType = 'error';
                } else {
                    $own_chk->close();
                    // 1. Remove timetable entries
                    $del_tt = $conn->prepare("DELETE FROM timetables WHERE subject_id = ? AND institution_id = ?");
                    $del_tt->bind_param("ii", $subject_id, $institution_id);
                    $del_tt->execute();
                    $removed_tt = $del_tt->affected_rows;
                    $del_tt->close();
                    // 2. Delete the subject
                    $get_name = $conn->prepare("SELECT subject_name, class_name, section FROM subjects WHERE id = ?");
                    $get_name->bind_param("i", $subject_id);
                    $get_name->execute();
                    $s = $get_name->get_result()->fetch_assoc();
                    $s_name = $s['subject_name'] ?? 'Unknown';
                    $s_class = $s['class_name'] ?? 'Unknown';
                    $s_sec = $s['section'] ?? '';

                    $del_sub = $conn->prepare("DELETE FROM subjects WHERE id = ? AND institution_id = ?");
                    $del_sub->bind_param("ii", $subject_id, $institution_id);
                    if ($del_sub->execute()) {
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "SUBJECT_FORCE_DELETE", "Force deleted subject: $s_name for Class: $s_class" . ($s_sec ? " (Section: $s_sec)" : "") . " (ID: $subject_id) and $removed_tt timetable slots");
                        $message = "Subject and $removed_tt timetable slot" . ($removed_tt !== 1 ? 's' : '') . " deleted successfully.";
                        $messageType = 'success';
                    } else {
                        $message = 'Subject could not be deleted after clearing timetable.';
                        $messageType = 'error';
                    }
                    $del_sub->close();
                }
            }

        }
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode([ // nosemgrep
            'status' => $messageType === 'success' ? 'success' : 'error',
            'message' => $message
        ]);
        exit;
    }
}

$class_filter = $_GET['class'] ?? '';
$section_filter = $_GET['section'] ?? '';
$technology_filter = !empty($_GET['technology']) ? intval($_GET['technology']) : '';
$subjects = [];

$query = "SELECT s.*, t.name as tech_name, d.name as dept_name,
          (SELECT COUNT(*) FROM timetables WHERE subject_id = s.id AND institution_id = s.institution_id AND (session_id = ? OR ? = -1)) as is_scheduled
          FROM subjects s 
          LEFT JOIN technologies t ON s.technology_id = t.id 
          LEFT JOIN departments d ON t.dept_id = d.id 
          WHERE s.institution_id = ?";

if ($is_restricted_role && !empty($user_tech_ids)) {
    $query .= " AND (s.technology_id IN (" . implode(',', $user_tech_ids) . ") OR s.technology_id IS NULL OR s.technology_id = 0)";
}
$active_session_id = $institution['active_session_id'] ?? -1;
$params = [$active_session_id, $active_session_id, $institution_id];
$types = "iii";

if ($class_filter !== '') {
    $query .= " AND s.class_name = ?";
    $params[] = $class_filter;
    $types .= "s";
}

if (!empty($technology_filter)) {
    $query .= " AND s.technology_id = ?";
    $params[] = $technology_filter;
    $types .= "i";
}

if ($section_filter !== '') {
    $query .= " AND s.section = ?";
    $params[] = $section_filter;
    $types .= "s";
}

$query .= " ORDER BY s.class_name, s.subject_name";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $subjects[] = $row;
$stmt->close();

// Get unique classes from Students table (to suggest classes)
$classes = [];
$c_stmt = $conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND status='active' ORDER BY class_name");
$active_session_id = $institution['active_session_id'] ?? -1;
$c_stmt->bind_param("iii", $institution_id, $active_session_id, $active_session_id);
$c_stmt->execute();
$c_res = $c_stmt->get_result();
while ($row = $c_res->fetch_assoc()) $classes[] = $row['class_name'];
$c_stmt->close();

// Issue fix: Fetch all subject classes independently
$s_classes = [];
$s_classes_sql = "SELECT DISTINCT class_name FROM subjects WHERE institution_id = ?";
if ($is_restricted_role && !empty($user_tech_ids)) {
    $s_classes_sql .= " AND (technology_id IN (" . implode(',', $user_tech_ids) . ") OR technology_id IS NULL OR technology_id = 0)";
}
$s_all_stmt = $conn->prepare($s_classes_sql);
$s_all_stmt->bind_param("i", $institution_id);
$s_all_stmt->execute();
$s_all_res = $s_all_stmt->get_result();
while($row = $s_all_res->fetch_assoc()) $s_classes[] = $row['class_name'];
$s_all_stmt->close();

$all_classes = array_unique(array_merge($classes, $s_classes));
sort($all_classes);

?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Subjects - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<?php endif; ?>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">
    <style>
        /* Robust Background for AJAX modules */
        body, .body-wrapper, #main-wrapper { 
            background-color: #F4F6FA !important; 
            min-height: 100vh; 
        }
        
        .glass-panel {
            background: rgba(255, 255, 255, 0.95) !important;
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 1);
            box-shadow: 0 10px 30px rgba(107, 155, 209, 0.15) !important;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 20px;
        }
        .subject-card {
            background: #fff;
            border-radius: 14px;
            border: 1px solid rgba(226, 232, 240, 0.7);
            box-shadow: 0 2px 6px rgba(107, 155, 209, 0.02) !important;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            padding: 12px 16px;
            margin-bottom: 8px;
        }
        .subject-card:hover { 
            box-shadow: 0 8px 20px rgba(107, 155, 209, 0.08) !important;
            border-color: rgba(37, 99, 235, 0.15);
        }
        .subject-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            font-weight: 700;
            flex-shrink: 0;
        }
        .badge-subject {
            font-size: 0.65rem;
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 50px;
            display: inline-flex;
            align-items: center;
            gap: 3px;
        }
        .btn-timetable {
            border: 1.2px solid #2563eb;
            color: #2563eb;
            background: transparent;
            font-weight: 600;
            font-size: 0.68rem;
            padding: 4px 10px;
            border-radius: 50px;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }
        .btn-timetable:hover {
            background: #2563eb;
            color: #fff;
        }
        .btn-delete-sub {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            transition: all 0.2s;
            border: none;
            background: transparent;
            font-size: 0.8rem;
        }
        .btn-delete-sub:hover {
            background: #fee2e2;
            color: #ef4444;
        }
        .head-header {
            font-weight: 800;
            letter-spacing: -0.5px;
            color: #1e293b;
        }
    </style>

<?php if (!$isAjax): ?>
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>



<div class="container pt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="head-header mb-0"><i class="fas fa-book me-2 text-primary"></i>Academic Subjects</h2>
            <p class="text-secondary mb-0"><i class="fas fa-globe me-1"></i> Global Configuration: Applies to all academic sessions</p>
        </div>
    </div>

    <?php if ($message): ?>
        <script>
            (function() {
                const msg = <?php echo json_encode($message); ?>;
                const type = "<?php echo $messageType === 'success' ? 'success' : 'danger'; ?>";
                if (typeof window.showToast === 'function') {
                    window.showToast(msg, type);
                }
            })();
        </script>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Add Subject Form -->
        <div class="col-md-4">
            <div class="glass-panel h-100">
                <h5 class="fw-bold mb-3 text-dark"><i class="fas fa-plus-circle me-2 text-primary"></i>Add Subject</h5>
                <form method="POST" class="js-add-subject-form">
                    <input type="hidden" name="action" value="add_subject">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Class Name</label>
                        <select name="class_name" class="form-select rounded-pill bg-light border-0" required>
                            <option value="" selected disabled>Select Class</option>
                            <?php foreach ($all_classes as $c): ?>
                                <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Section (Optional)</label>
                        <select name="section" id="sectionSelect" class="form-select rounded-pill bg-light border-0">
                            <option value="">-- No Section --</option>
                            <?php foreach ($all_sections as $s): ?>
                                <option value="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'style="display:none;"' : ''; ?>>
                        <label class="form-label-pro small">Technology / Program</label>
                        <select class="form-select rounded-pill" name="technology_id" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? '' : 'required'; ?>>
                            <?php if (!$is_restricted_role): ?>
                                <option value="">-- Optional Technology --</option>
                            <?php endif; ?>
                            <?php foreach ($all_technologies as $tech): ?>
                                <option value="<?php echo $tech['id']; ?>"><?php echo htmlspecialchars($tech['tech_name']); ?> (<?php echo htmlspecialchars($tech['dept_name']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($is_restricted_role && count($user_tech_ids) <= 1): ?>
                        <input type="hidden" name="technology_id" value="<?php echo $user_tech_ids[0] ?? 0; ?>">
                    <?php endif; ?>

                    <div class="mb-4">
                        <label class="form-label small fw-bold text-muted">Subject Name</label>
                        <input type="text" name="subject_name" class="form-control rounded-pill bg-light border-0" required placeholder="e.g. Mathematics">
                    </div>
                    
                    <button type="submit" class="btn btn-primary w-100 rounded-pill shadow-sm fw-bold">
                        <i class="fas fa-plus me-1"></i> Add Subject
                    </button>
                    <p class="text-muted small mt-3 mb-0 text-center">
                        <i class="fas fa-magic text-primary me-1"></i>
                        Subjects are **automatically scheduled** across the week (8 AM - 4 PM). You can adjust them in the Timetable module.
                    </p>
                </form>
            </div>
        </div>

        <!-- Subject List -->
        <div class="col-md-8">
            <div class="glass-panel h-100">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <h5 class="fw-bold mb-0 text-dark text-nowrap">Existing Subjects</h5>
                    <div class="d-flex flex-wrap gap-2 flex-grow-1 flex-md-grow-0 justify-content-md-end">
                        <select class="form-select flex-grow-1 w-auto form-select-sm rounded-pill border-0 bg-light fw-bold text-secondary js-filter-subjects" id="classFilter">
                            <option value="">All Classes</option>
                            <?php foreach ($all_classes as $c): ?>
                                <option value="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>> 
                                    Class <?php echo $c; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <select class="form-select flex-grow-1 w-auto form-select-sm rounded-pill border-0 bg-light fw-bold text-secondary js-filter-subjects" id="techFilter">
                            <option value=""><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Technologies'; ?></option>
                            <?php foreach ($all_technologies as $tech): ?>
                                <option value="<?php echo $tech['id']; ?>" <?php echo (string)$technology_filter === (string)$tech['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($tech['tech_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <select class="form-select flex-grow-1 w-auto form-select-sm rounded-pill border-0 bg-light fw-bold text-secondary js-filter-subjects" id="sectionFilter">
                            <option value="">All Sections</option>
                            <?php foreach ($all_sections as $s): ?>
                                <option value="<?php echo htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $section_filter === $s ? 'selected' : ''; ?>> 
                                    Section <?php echo $s; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?php if (empty($subjects)): ?>
                    <div class="text-center py-5">
                        <div class="mb-3"><i class="fas fa-book fa-4x opacity-10"></i></div>
                        <h5 class="fw-bold">No subjects found</h5>
                        <p class="text-muted small">Add a new subject to get started.</p>
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($subjects as $sub): 
                            // Improved Color Logic (Issue 9.7)
                            $colors = ['primary', 'success', 'warning', 'info', 'danger', 'secondary'];
                            $colorIndex = abs(crc32($sub['subject_name'])) % count($colors); // Issue#5 fix — abs() prevents negative index
                            $color = $colors[$colorIndex];
                        ?>
                        <div class="col-md-6">
                            <div class="subject-card">
                                <div class="subject-icon bg-<?php echo $color; ?> bg-opacity-10 text-<?php echo $color; ?> me-3">
                                    <?php echo strtoupper(substr($sub['subject_name'], 0, 1)); ?>
                                </div>
                                <div class="flex-grow-1" style="min-width: 0;">
                                    <h6 class="fw-bold text-dark mb-1 text-truncate" title="<?php echo htmlspecialchars($sub['subject_name']); ?>" style="font-size: 0.9rem;"><?php echo htmlspecialchars($sub['subject_name']); ?></h6>
                                    <div class="d-flex flex-wrap gap-1 mb-1">
                                        <span class="badge-subject" style="background-color: #eff6ff; color: #2563eb; border: 1px solid #dbeafe;">
                                            Cls <?php echo htmlspecialchars($sub['class_name'] ?? 'N/A'); ?>
                                        </span>
                                        <?php if (!empty($sub['section'])): ?>
                                            <span class="badge-subject" style="background-color: #f0fdfa; color: #0d9488; border: 1px solid #ccfbf1;">
                                                Sec <?php echo htmlspecialchars($sub['section']); ?>
                                            </span>
                                        <?php endif; ?>
                                        <span class="badge-subject" style="background-color: <?php echo $sub['is_scheduled'] > 0 ? '#f0fdf4' : '#fff7ed'; ?>; color: <?php echo $sub['is_scheduled'] > 0 ? '#16a34a' : '#ea580c'; ?>; border: 1px solid <?php echo $sub['is_scheduled'] > 0 ? '#dcfce7' : '#ffedd5'; ?>;">
                                            <?php echo $sub['is_scheduled'] > 0 ? 'Sch.' : 'Unsch.'; ?>
                                        </span>
                                    </div>
                                    <?php if (!empty($sub['tech_name'])): ?>
                                        <div class="text-muted text-truncate" style="font-size: 0.65rem; font-weight: 500;">
                                            <i class="fas fa-microchip me-1 opacity-50"></i> <?php echo htmlspecialchars($sub['tech_name']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="ms-2 d-flex align-items-center gap-1 flex-shrink-0">
                                    <button type="button"
                                        class="btn-timetable"
                                        title="View Timetable"
                                        data-url="timetables.php?view=class&amp;class=<?php echo urlencode($sub['class_name']); ?>&amp;section=<?php echo urlencode($sub['section'] ?? ''); ?>&amp;technology=<?php echo intval($sub['technology_id'] ?? 0); ?>">
                                        <i class="fas fa-calendar-alt"></i>
                                    </button>
                                    <form method="POST" class="delete-subject-form mb-0">
                                        <input type="hidden" name="action" value="delete_subject">
                                        <input type="hidden" name="subject_id" value="<?php echo $sub['id']; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                        <button type="button" class="btn-delete-sub js-delete-subject" title="Delete Subject">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function filterSubjects() {
    const classVal = document.getElementById('classFilter').value;
    const techVal = document.getElementById('techFilter').value;
    const secVal = document.getElementById('sectionFilter').value;
    let url = 'subjects.php?';
    
    const params = new URLSearchParams();
    if (classVal) params.append('class', classVal);
    if (techVal) params.append('technology', techVal);
    if (secVal) params.append('section', secVal);
    
    url += params.toString();
    
    if(typeof loadModule === 'function') {
        loadModule(url);
    } else {
        window.location.href = url;
    }
}

// Handle Add Subject Form via AJAX
function submitAddSubjectForm(event, form) {
    event.preventDefault();
    if (typeof event.stopPropagation === 'function') event.stopPropagation();
    
    // Prevent multiple submissions
    if (form.getAttribute('data-submitting') === 'true') return;
    form.setAttribute('data-submitting', 'true');

    // UI Feedback
    const submitBtn = form.querySelector('button[type="submit"]');
    const originalText = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adding...';
    
    const fd = new FormData(form);
    
    // Detect context
    const isAjaxContext = typeof loadModule === 'function';
    const targetUrl = isAjaxContext ? 'subjects.php?ajax=1' : 'subjects.php';
    if(isAjaxContext) fd.append('ajax', '1');

    fetch(targetUrl, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: fd
    })
    .then(r => {
        const contentType = r.headers.get('content-type');
        if (contentType && contentType.includes('application/json')) {
            return r.json().then(data => ({ json: data }));
        }
        return r.text().then(text => ({ text: text }));
    })
    .then(response => {
        if (response.json) {
            const data = response.json;
            if (data.status === 'success') {
                if(typeof window.showToast === 'function') window.showToast(data.message, 'success');
                // clear form
                form.reset();
                // reload list
                if(isAjaxContext) loadModule('subjects.php');
                else location.reload();
            } else {
                if(typeof window.showToast === 'function') window.showToast(data.message, 'danger');
                else alert(data.message);
                
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        } else {
            // HTML response fallback (shouldn't happen with correct headers)
            console.error("Received HTML instead of JSON");
             submitBtn.disabled = false;
             submitBtn.innerHTML = originalText;
        }
    })
    .catch(err => {
        console.error('Submit error:', err);
        if(typeof window.showToast === 'function') window.showToast('Connection Error', 'danger');
        else alert('Connection Error');
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    })
    .finally(() => {
        form.removeAttribute('data-submitting');
    });
}

function confirmDeleteSubject(form) {
    if (typeof window.smartConfirm === 'function') {
        window.smartConfirm('Delete Subject', 'Are you sure you want to delete this subject? All related attendance and grade records for this subject will stay, but the link will be broken.', function() {
            if (typeof loadModule === 'function') {
                if (typeof $ !== 'undefined') $('#loader').show();
                const fd = new FormData(form);
                fd.append('ajax', '1');

                fetch('subjects.php?ajax=1', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (typeof $ !== 'undefined') $('#loader').hide();
                    if (data.status === 'success') {
                        if (typeof window.showToast === 'function') window.showToast(data.message, 'success');
                        loadModule('subjects.php');
                    } else {
                        // Check if the error is because of timetable dependency
                        const isTimetableBlock = data.message && data.message.includes('timetable entries');
                        if (isTimetableBlock) {
                            showActionableToast(data.message, form);
                        } else {
                            if (typeof window.showToast === 'function') window.showToast(data.message, 'danger');
                        }
                    }
                })
                .catch(err => {
                    console.error('Delete error:', err);
                    if (typeof $ !== 'undefined') $('#loader').hide();
                    if (typeof window.showToast === 'function') window.showToast('Error connecting to server', 'danger');
                });
            } else {
                form.submit();
            }
        });
    } else if (confirm('Delete this subject?')) {
        form.submit();
    }
}

function showActionableToast(message, form) {
    // Remove any existing actionable toast
    const existing = document.getElementById('actionable-toast');
    if (existing) existing.remove();

    const subjectId   = form.querySelector('[name="subject_id"]').value;
    const csrfToken   = form.querySelector('[name="csrf_token"]').value;

    const toast = document.createElement('div');
    toast.id = 'actionable-toast';
    toast.style.cssText = `
        position: fixed; bottom: 24px; left: 50%; transform: translateX(-50%);
        background: #1e293b; color: #fff; border-radius: 14px;
        padding: 14px 18px; z-index: 99999; min-width: 320px; max-width: 480px;
        box-shadow: 0 8px 32px rgba(0,0,0,0.25); display: flex; flex-direction: column; gap: 10px;
        animation: slideUp 0.3s ease;
    `;

    toast.innerHTML = `
        <style>
          @keyframes slideUp { from { opacity:0; transform: translateX(-50%) translateY(20px); } to { opacity:1; transform: translateX(-50%) translateY(0); } }
        </style>
        <div style="display:flex;align-items:flex-start;gap:10px;">
            <span style="font-size:1.1rem;margin-top:2px;">⚠️</span>
            <div style="flex:1;font-size:0.88rem;line-height:1.4;">${message}</div>
            <button class="js-close-actionable-toast" style="background:none;border:none;color:#94a3b8;font-size:1.1rem;cursor:pointer;padding:0;line-height:1;">✕</button>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            <button id="toast-cancel-btn" style="background:transparent;border:1px solid #475569;color:#94a3b8;border-radius:8px;padding:6px 14px;font-size:0.8rem;cursor:pointer;">Cancel</button>
            <button id="toast-force-btn" style="background:#ef4444;border:none;color:#fff;border-radius:8px;padding:6px 14px;font-size:0.8rem;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px;">
                <span>🗑</span> Remove from Timetable &amp; Delete
            </button>
        </div>
    `;
    document.body.appendChild(toast);

    document.getElementById('toast-cancel-btn').onclick = () => toast.remove();
    document.getElementById('toast-force-btn').onclick = () => {
        const btn = document.getElementById('toast-force-btn');
        btn.disabled = true;
        btn.innerHTML = '<span style="display:inline-block;width:14px;height:14px;border:2px solid #fff;border-top-color:transparent;border-radius:50%;animation:spin 0.6s linear infinite;"></span> Deleting...';

        const fd = new FormData();
        fd.append('action',     'force_delete_subject');
        fd.append('subject_id', subjectId);
        fd.append('csrf_token', csrfToken);
        fd.append('ajax',       '1');

        fetch('subjects.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            toast.remove();
            if (data.status === 'success') {
                if (typeof window.showToast === 'function') window.showToast(data.message, 'success');
                if (typeof loadModule === 'function') loadModule('subjects.php');
            } else {
                if (typeof window.showToast === 'function') window.showToast(data.message, 'danger');
            }
        })
        .catch(() => {
            toast.remove();
            if (typeof window.showToast === 'function') window.showToast('Connection error', 'danger');
        });
    };

    // Auto-dismiss after 12 seconds
    setTimeout(() => { if (document.getElementById('actionable-toast')) toast.remove(); }, 12000);
}

document.addEventListener('change', function(e) {
    if (e.target.closest('.js-filter-subjects')) filterSubjects();
});

document.addEventListener('submit', function(e) {
    const form = e.target.closest('.js-add-subject-form');
    if (form) submitAddSubjectForm(e, form);
});

document.addEventListener('click', function(e) {
    const timetableButton = e.target.closest('.btn-timetable[data-url]');
    if (timetableButton) {
        const url = timetableButton.dataset.url;
        if (typeof loadModule === 'function') loadModule(url);
        else window.location.href = url;
        return;
    }

    const deleteButton = e.target.closest('.js-delete-subject');
    if (deleteButton) {
        confirmDeleteSubject(deleteButton.closest('form'));
        return;
    }

    if (e.target.closest('.js-close-actionable-toast')) {
        const toast = document.getElementById('actionable-toast');
        if (toast) toast.remove();
    }
});
</script>

<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>


