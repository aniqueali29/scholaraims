<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

// 1. Institution Approval
$institution = requireInstitutionApproval($conn, 'institution_register.php');

// PERMISSION CHECK
if (!checkPermission('announcements')) {
    header("Location: index.php");
    exit;
}
$institution_id = $institution['id'];
$isAjax = isset($_GET['ajax']);

// Fetch Messaging Settings
$stmt = $conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
$stmt->bind_param("i", $institution_id);
$stmt->execute();
$sms_settings = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Invalid CSRF token.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];
        
        if ($action === 'add_announcement') {
            $title = trim($_POST['title']);
            $msg_body = trim($_POST['message']);
            $audience = $_POST['audience'] ?? 'all';
            $priority = $_POST['priority'] ?? 'info';
            $category = $_POST['category'] ?? 'General';
            $target_class = $_POST['target_class'] ?? 'all';
            
            if ($title && $msg_body) {
                // Handle Attachment
                $attachment_path = null;
                if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
                    $upload_dir = '../uploads/announcements/';
                    if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
                    
                    // Security: Verify MIME type
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime_type = $finfo->file($_FILES['attachment']['tmp_name']);
                    
                    $allowed_mime_types = [
                        'application/pdf' => 'pdf',
                        'application/msword' => 'doc',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/gif' => 'gif',
                        'image/webp' => 'webp', 
                        'text/plain' => 'txt'
                    ];

                    if (array_key_exists($mime_type, $allowed_mime_types)) {
                        // Use the extension mapped to the specific MIME type for safety
                        $safe_ext = $allowed_mime_types[$mime_type];
                        // Generate a secure, random filename
                        $new_name = 'ann_' . bin2hex(random_bytes(16)) . '.' . $safe_ext;
                        
                        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $upload_dir . $new_name)) {
                            $attachment_path = 'uploads/announcements/' . $new_name;
                        }
                    } else {
                         $message = "Invalid file type. Allowed types: PDF, DOC, Images, TXT.";
                         $messageType = 'error';
                         // Stop processing if invalid file
                         $title = null; // effectively cancels the insert below if we structured strictly, but here we just error.
                    }
                }

                if ($messageType !== 'error') {
                    $stmt = $conn->prepare("INSERT INTO announcements (institution_id, title, message, audience, target_class, priority, category, attachment_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    if ($stmt) {
                        $stmt->bind_param("isssssss", $institution_id, $title, $msg_body, $audience, $target_class, $priority, $category, $attachment_path);
                        if ($stmt->execute()) {
                            $ann_id = $stmt->insert_id;
                            logAdminAction($conn, $institution_id, $_SESSION['email'], "ANNOUNCEMENT_ADD", "Posted announcement: $title (Audience: $audience)");
                            $message = "Announcement posted successfully!";
                            $messageType = 'success';
                            
                            // Handling Broadcast Alert
                            if (isset($_POST['send_broadcast_alert']) && $_POST['send_broadcast_alert'] === '1') {
                                $mode = $_POST['alert_mode'] ?? ($sms_settings['messaging_mode'] ?? 'sms');
                                $broadcast_count = 0;
                                
                                if ($audience === 'all' || $audience === 'students') {
                                    if ($target_class !== 'all') {
                                        $s_stmt = $conn->prepare("SELECT id, name, roll_no, parent_phone, class_name, section FROM students WHERE institution_id = ? AND status = 'active' AND class_name = ? AND (parent_phone IS NOT NULL AND parent_phone != '')");
                                        $s_stmt->bind_param("is", $institution_id, $target_class);
                                    } else {
                                        $s_stmt = $conn->prepare("SELECT id, name, roll_no, parent_phone, class_name, section FROM students WHERE institution_id = ? AND status = 'active' AND (parent_phone IS NOT NULL AND parent_phone != '')");
                                        $s_stmt->bind_param("i", $institution_id);
                                    }
                                    if ($s_stmt->execute()) {
                                        $s_res = $s_stmt->get_result();
                                        $q_stmt = $conn->prepare("INSERT INTO sms_queue (institution_id, student_id, phone_number, message, messaging_mode) VALUES (?, ?, ?, ?, ?)");
                                        
                                        $template = $sms_settings['sms_template_announcement'] ?? '';
                                        $use_template = !empty($template) && ($sms_settings['enable_sms_announcement'] ?? 1);

                                        while ($s = $s_res->fetch_assoc()) {
                                            if ($use_template) {
                                                $s_class = ($s['class_name'] ?? '') . (!empty($s['section']) ? ' ('.$s['section'].')' : '');
                                                $msg = str_ireplace(
                                                    ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Title]', '[Message]', '[Time]', '[Date]'], 
                                                    [$s['name'], $s_class, $s['roll_no'] ?? '', $title, $msg_body, date('h:i A'), date('d M Y')], 
                                                    $template
                                                );
                                            } else {
                                                $inst_name = $institution['institution_name'] ?? 'Alert';
                                                $msg = "$inst_name: $title\n" . substr($msg_body, 0, 100) . (strlen($msg_body) > 100 ? '...' : '');
                                            }
                                            $q_stmt->bind_param("iisss", $institution_id, $s['id'], $s['parent_phone'], $msg, $mode);
                                            $q_stmt->execute();
                                            $broadcast_count++;
                                        }
                                        $q_stmt->close();
                                    }
                                }
                                
                                if ($audience === 'all' || $audience === 'teachers') {
                                    $roles = "('admin','principal','teacher','staff','institution_admin','hod','coordinator')";
                                    $staff_q = "SELECT id, phone FROM users WHERE institution_id = ? AND role IN $roles AND (phone IS NOT NULL AND phone != '') AND blocked = 0";
                                    $st_stmt = $conn->prepare($staff_q);
                                    $st_stmt->bind_param("i", $institution_id);
                                    if ($st_stmt->execute()) {
                                        $st_res = $st_stmt->get_result();
                                        $q_stmt = $conn->prepare("INSERT INTO sms_queue (institution_id, phone_number, message, messaging_mode) VALUES (?, ?, ?, ?)");
                                        while ($st = $st_res->fetch_assoc()) {
                                            $inst_name = $institution['institution_name'] ?? 'Alert';
                                            $short_msg = "$inst_name: $title\n" . substr($msg_body, 0, 100) . (strlen($msg_body) > 100 ? '...' : '');
                                            $q_stmt->bind_param("isss", $institution_id, $st['phone'], $short_msg, $mode);
                                            $q_stmt->execute();
                                            $broadcast_count++;
                                        }
                                        $q_stmt->close();
                                    }
                                    $st_stmt->close();
                                }
                                
                                if ($broadcast_count > 0) {
                                    $message .= " Alert queued for $broadcast_count recipients.";
                                }
                            }
                        } else {
                            $message = "Error: " . $conn->error;
                            $messageType = 'error';
                        }
                        $stmt->close();
                    }
                }
            }
        } elseif ($action === 'delete_announcement') {
            $id = intval($_POST['id']);
            
            // Get title for log
            $qs = $conn->prepare("SELECT title, attachment_path FROM announcements WHERE id=? AND institution_id=?");
            $qs->bind_param("ii", $id, $institution_id);
            $qs->execute();
            $res = $qs->get_result();
            if ($r = $res->fetch_assoc()) {
                if ($r['attachment_path']) {
                    $upload_dir = realpath(__DIR__ . '/../uploads/announcements');
                    $targetFile = realpath(__DIR__ . '/../' . $r['attachment_path']);
                    if ($upload_dir && $targetFile && strpos($targetFile, $upload_dir) === 0 && file_exists($targetFile)) {
                        @unlink($targetFile); // nosemgrep
                    }
                }
                $ann_title = $r['title'] ?? 'Unknown';
            } else {
                $ann_title = 'Unknown';
            }

            $stmt = $conn->prepare("DELETE FROM announcements WHERE id=? AND institution_id=?");
            $stmt->bind_param("ii", $id, $institution_id);
            if ($stmt->execute()) {
                logAdminAction($conn, $institution_id, $_SESSION['email'], "ANNOUNCEMENT_DELETE", "Deleted announcement: $ann_title (ID: $id)");
                $message = "Announcement deleted.";
                $messageType = 'success';
            }
            $stmt->close();
        }
    }
}

// Fetch Classes for targeting
$classes = [];
$c_sql = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active' ORDER BY class_name";
$c_stmt = $conn->prepare($c_sql);
$c_stmt->bind_param("i", $institution_id);
$c_stmt->execute();
$c_res = $c_stmt->get_result();
while ($row = $c_res->fetch_assoc()) $classes[] = $row['class_name'];
$c_stmt->close();

// Fetch Announcements
$announcements = [];
$ann_stmt = $conn->prepare("SELECT * FROM announcements WHERE institution_id = ? ORDER BY created_at DESC");
$ann_stmt->bind_param("i", $institution_id);
$ann_stmt->execute();
$res = $ann_stmt->get_result();
while ($row = $res->fetch_assoc()) $announcements[] = $row;
$ann_stmt->close();
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Announcements | Institute Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<?php endif; ?>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">

    <style nonce="<?= CSP_NONCE ?>">
        :root {
            --primary: #3b82f6;
            --primary-light: #eff6ff;
            --urgent: #ef4444;
            --warning: #f59e0b;
            --info: #3b82f6;
            --card-bg: #ffffff;
            --border-color: #f1f5f9;
            --text-main: #1e293b;
            --text-muted: #64748b;
        }

        body { 
            background-color: #F4F6FA !important; 
            font-family: 'Outfit', sans-serif;
            min-height: 100vh; 
        }

        .head-header {
            font-weight: 800;
            letter-spacing: -1px;
            color: var(--text-main);
        }

        /* Announcement Card Styling - Professional Static View */
        .announcement-card {
            border: none !important;
            border-radius: 20px;
            background: #ffffff;
            display: flex;
            flex-direction: row;
            width: 100%;
            position: relative;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.02);
            margin-bottom: 24px;
            overflow: hidden;
        }

        .priority-strip {
            width: 6px;
            flex-shrink: 0;
            height: 100%;
        }

        .p-info { background: #3b82f6; box-shadow: 0 0 8px rgba(59, 130, 246, 0.3); }
        .p-warning { background: #f59e0b; box-shadow: 0 0 8px rgba(245, 158, 11, 0.3); }
        .p-urgent { background: #ef4444; box-shadow: 0 0 8px rgba(239, 68, 68, 0.3); }
        .ann-header-icon { font-size: 1.8rem; }
        .is-hidden { display: none !important; }

        .card-inner-content {
            padding: 24px 30px;
            display: flex;
            flex-direction: column;
            width: 100%;
        }

        @media (min-width: 992px) {
            .card-inner-content {
                flex-direction: row;
                align-items: flex-start;
                gap: 40px;
            }
        }

        .content-main {
            flex-grow: 1;
        }

        .meta-side {
            display: flex;
            flex-direction: column;
            gap: 15px;
            min-width: 200px;
            align-items: flex-start;
        }

        @media (min-width: 992px) {
            .meta-side {
                align-items: flex-end;
                text-align: right;
            }
        }

        .category-pill {
            background: #f8fafc;
            color: #64748b;
            font-size: 0.75rem;
            padding: 5px 12px;
            border-radius: 8px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .priority-pill {
            font-size: 0.7rem;
            font-weight: 800;
            padding: 5px 12px;
            border-radius: 8px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }
        .bg-p-urgent { background: #fee2e2; color: #ef4444; }
        .bg-p-warning { background: #fef3c7; color: #d97706; }
        .bg-p-info { background: #e0f2fe; color: #0ea5e9; }

        .attachment-link {
            background: var(--primary-light);
            color: var(--primary);
            font-size: 0.8rem;
            border-radius: 10px;
            padding: 8px 16px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none !important;
            transition: all 0.2s;
        }
        .attachment-link:hover {
            background: var(--primary);
            color: #fff;
        }

        .delete-ann-btn {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            border: none;
            background: transparent;
            color: #94a3b8;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
        }
        .delete-ann-btn:hover { 
            background: #fef2f2; 
            color: #ef4444; 
        }

        .ann-title {
            font-size: 1.2rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 12px;
            letter-spacing: -0.3px;
        }

        .ann-body {
            color: #64748b;
            font-size: 0.95rem;
            line-height: 1.7;
            font-weight: 450;
        }

        /* Modal Customization */
        .modal-content {
            border-radius: 24px;
            border: none;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.15);
        }
        .modal-header {
            padding: 30px 40px 10px;
            border-bottom: 1px solid #f1f5f9;
        }
        .modal-body { padding: 30px 40px; }
        .form-label {
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--text-main);
            margin-bottom: 8px;
            padding-left: 2px;
        }
        .form-select, .form-control {
            border: 1.5px solid #e2e8f0;
            padding: 12px 20px;
            border-radius: 12px;
            font-size: 0.95rem;
            transition: all 0.2s;
            background-color: #f8fafc;
        }
        .form-select:focus, .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
            background-color: #fff;
        }
        .pro-search-box {
            position: relative;
            max-width: 300px;
            width: 100%;
        }
        .pro-search-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            pointer-events: none;
        }
        .pro-search-input {
            padding-left: 45px !important;
            border-radius: 50px !important;
            border: 1.5px solid #e2e8f0 !important;
            background: #fff !important;
            height: 48px;
        }

        /* Mobile Responsive Modal */
        @media (max-width: 768px) {
            .modal-dialog {
                margin: 10px;
            }
            .modal-content {
                border-radius: 16px;
            }
            .modal-header {
                padding: 20px 20px 10px;
            }
            .modal-body {
                padding: 20px;
            }
            .modal-footer {
                padding: 0 20px 20px;
                flex-direction: column-reverse;
                gap: 10px;
            }
            .modal-footer .btn {
                width: 100%;
                margin: 0 !important;
            }
            .form-label {
                font-size: 0.8rem;
            }
            .form-control, .form-select {
                font-size: 0.9rem;
                padding: 10px 15px;
            }
        }
    </style>
</head>
<?php if (!$isAjax): ?>
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>


<div class="container-fluid pt-4 mb-5 px-4">

    <!-- Header Section -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-5 gap-4">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1">
                <i class="fas fa-bullhorn text-primary ann-header-icon"></i>
                Announcements
            </h2>
            <p class="text-secondary fw-medium mb-0 ms-1 opacity-75">Broadcast important updates to students and staff</p>
        </div>
        <div class="pro-search-box">
            <i class="fas fa-search pro-search-icon"></i>
            <input type="text" id="announcementSearch" class="form-control pro-search-input shadow-none" placeholder="Search announcements...">
        </div>
    </div>

    <?php if ($message): ?>
        <script nonce="<?= CSP_NONCE ?>">
            (function() {
                const msg = <?php echo json_encode($message); ?>;
                const type = "<?php echo $messageType === 'success' ? 'success' : 'error'; ?>";
                if (typeof window.showToast === 'function') {
                    window.showToast(msg, type);
                }
            })();
        </script>
    <?php endif; ?>

    <!-- Main Content -->
    <div class="row g-4 mt-2">
        <?php if (empty($announcements)): ?>
            <div class="col-12 text-center py-5 glass-panel">
                <div class="mb-4">
                    <i class="fas fa-comment-slash fa-4x text-muted opacity-25"></i>
                </div>
                <h4 class="fw-bold text-dark mb-2">No Updates Yet</h4>
                <p class="text-muted">Start communicating with your staff and students by posting your first update.</p>
            </div>
        <?php else: ?>
            <?php foreach ($announcements as $ann): 
                $priority = in_array(($ann['priority'] ?? 'info'), ['info', 'warning', 'urgent'], true) ? $ann['priority'] : 'info';
            ?>
                <div class="col-12">
                    <div class="announcement-card">
                        <div class="priority-strip p-<?php echo $priority; ?>"></div>
                        
                        <div class="card-inner-content">
                            <!-- Main Content Area -->
                            <div class="content-main">
                                <div class="d-flex align-items-center gap-2 mb-3">
                                    <span class="category-pill">
                                        <?php 
                                            // Icon Mapping
                                            $cat = $ann['category'] ?? 'General';
                                            $icon = 'bullhorn';
                                            if (stripos($cat, 'Academic') !== false) $icon = 'book';
                                            elseif (stripos($cat, 'Holiday') !== false) $icon = 'glass-cheers';
                                            elseif (stripos($cat, 'Event') !== false) $icon = 'calendar-alt';
                                            elseif (stripos($cat, 'Fee') !== false) $icon = 'file-invoice-dollar';
                                            elseif (stripos($cat, 'Result') !== false) $icon = 'graduation-cap';
                                            
                                            echo '<i class="fas fa-' . $icon . ' me-1"></i>';
                                            echo htmlspecialchars(str_replace(['📢', '📚', '🎉', '🎈', '💰', '📑'], '', $cat)); 
                                        ?>
                                    </span>
                                    <span class="priority-pill bg-p-<?php echo $priority; ?>"><?php echo strtoupper($priority); ?></span>
                                </div>
                                
                                <h4 class="ann-title"><?php echo htmlspecialchars($ann['title']); ?></h4>
                                <div class="ann-body">
                                    <?php echo nl2br(htmlspecialchars($ann['message'])); ?>
                                </div>
                            </div>

                            <!-- Meta & Action Area -->
                            <div class="meta-side">
                                <div class="d-flex align-items-center gap-3">
                                    <span class="small fw-800 text-muted"><?php echo date('M d, Y', strtotime($ann['created_at'])); ?></span>
                                    <form method="POST" class="delete-ann-form m-0">
                                        <input type="hidden" name="action" value="delete_announcement">
                                        <input type="hidden" name="id" value="<?php echo (int)$ann['id']; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <button type="button" class="delete-ann-btn" title="Archive" data-announcement-action="delete">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>

                                <div class="mt-auto w-100 d-flex flex-column align-items-start align-items-lg-end gap-3">
                                    <div class="d-flex align-items-center gap-2 text-muted fw-bold small">
                                        <i class="fas fa-users opacity-50"></i>
                                        <?php echo ($ann['target_class'] !== 'all') ? "Class " . htmlspecialchars($ann['target_class']) : htmlspecialchars(ucfirst($ann['audience'] ?? 'Everyone'), ENT_QUOTES, 'UTF-8'); ?>
                                    </div>

                                    <?php if (!empty($ann['attachment_path'])): ?>
                                        <a href="api/view_announcement_attachment.php?id=<?php echo (int)$ann['id']; ?>" class="attachment-link" download>
                                            <i class="fas fa-paperclip"></i>
                                            Document
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Persistent Floating Action Button -->
<button class="floating-add-btn" data-bs-toggle="modal" data-bs-target="#newAnnouncementModal" title="Create New Post">
    <i class="fas fa-plus"></i>
</button>

<!-- Premium Modal -->
<div class="modal fade" id="newAnnouncementModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0">
            <div class="modal-header">
                <h4 class="modal-title fw-800 text-dark">Create Update</h4>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data" id="newAnnouncementForm">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_announcement">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <div class="mb-4">
                        <label class="form-label">Title Headline</label>
                        <input type="text" name="title" class="form-control shadow-none" required placeholder="What's the update about?">
                    </div>

                    <div class="row g-4 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Recipient Group</label>
                            <select name="audience" class="form-select shadow-none">
                                <option value="all">Everyone (Public)</option>
                                <option value="students">Students Only</option>
                                <option value="teachers">Staff / Teachers</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Target Class</label>
                            <select name="target_class" class="form-select shadow-none">
                                <option value="all">All Classes</option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?php echo htmlspecialchars($c); ?>">Class <?php echo htmlspecialchars($c); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row g-4 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Category</label>
                            <select name="category" class="form-select shadow-none">
                                <option value="General">General</option>
                                <option value="Academic">Academic</option>
                                <option value="Holiday">Holiday</option>
                                <option value="Event">Event</option>
                                <option value="Fee Notice">Fee Notice</option>
                                <option value="Result">Result</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Priority</label>
                            <select name="priority" class="form-select shadow-none">
                                <option value="info">Normal</option>
                                <option value="warning">Important</option>
                                <option value="urgent">Urgent</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Detailed Message</label>
                        <textarea name="message" class="form-control shadow-none" rows="5" required placeholder="Write your announcement details here..."></textarea>
                    </div>
                    
                    <div class="mb-4">
                        <label class="form-label">Attachment (Optional)</label>
                        <input type="file" name="attachment" class="form-control shadow-none">
                        <div class="form-text mt-2 small opacity-50">Supported: PDF, Images, DOC</div>
                    </div>

                    <div class="p-4 rounded-4 bg-light border border-dashed border-primary border-opacity-25">
                        <div class="form-check form-switch mb-2">
                             <input class="form-check-input" type="checkbox" name="send_broadcast_alert" value="1" id="broadcastToggle">
                             <label class="form-check-label fw-bold text-primary" for="broadcastToggle">Broadcast via SMS / WhatsApp</label>
                        </div>
                        <p class="small text-muted mb-3 lh-sm">Notify recipients immediately via their registered phone numbers.</p>
                        
                        <div id="broadcastOptions" class="is-hidden">
                            <div class="d-flex gap-3 mt-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="alert_mode" id="modeSMS" value="sms" <?php echo ($sms_settings['messaging_mode'] ?? 'sms') === 'sms' ? 'checked' : ''; ?>>
                                    <label class="form-check-label small fw-bold" for="modeSMS">Send via SMS</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="alert_mode" id="modeWA" value="whatsapp" <?php echo ($sms_settings['messaging_mode'] ?? 'sms') === 'whatsapp' ? 'checked' : ''; ?>>
                                    <label class="form-check-label small fw-bold text-success" for="modeWA"><i class="fab fa-whatsapp"></i> WhatsApp</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pb-4 px-4">
                    <button type="button" class="btn btn-light rounded-pill px-4 fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="annSubmitBtn" class="btn btn-primary rounded-pill px-5 fw-bold shadow-lg">
                        Post Announcement
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>

<script nonce="<?= CSP_NONCE ?>">
document.getElementById('announcementSearch').addEventListener('keyup', function() {
    let filter = this.value.toLowerCase();
    let cards = document.querySelectorAll('.announcement-card');
    
    cards.forEach(card => {
        let title = card.querySelector('.ann-title').innerText.toLowerCase();
        let message = card.querySelector('.ann-body').innerText.toLowerCase();
        let category = card.querySelector('.category-pill').innerText.toLowerCase();
        const wrapper = card.closest('.col-12');
        
        if (title.includes(filter) || message.includes(filter) || category.includes(filter)) {
            wrapper?.classList.remove('is-hidden');
        } else {
            wrapper?.classList.add('is-hidden');
        }
    });
});

function setGlobalLoaderVisible(isVisible) {
    const loader = document.getElementById('loader');
    if (loader) loader.hidden = !isVisible;
}

function confirmDeleteAnn(form) {
    const performDelete = function() {
        if (typeof loadModule === 'function') {
            setGlobalLoaderVisible(true);
            const fd = new FormData(form);
            fetch('announcements.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.text())
            .then(html => {
                setGlobalLoaderVisible(false);
                const moduleContent = document.getElementById('module-content');
                if (moduleContent) moduleContent.innerHTML = html;
                else loadModule('announcements.php');
            })
            .catch(err => {
                console.error(err);
                setGlobalLoaderVisible(false);
                if (typeof showToast === 'function') showToast('Error archiving announcement', 'danger');
            });
        } else {
            form.submit();
        }
    };

    if (typeof window.smartConfirm === 'function') {
        window.smartConfirm(
            'Archive Announcement', 
            'Are you sure you want to archive this announcement? It will no longer be visible to students or other staff.', 
            performDelete
        );
    } else {
        // Safe fallback
        if (confirm('Are you sure you want to archive this announcement? It will no longer be visible to students or other staff.')) {
            performDelete();
        }
    }
}

document.addEventListener('click', function(event) {
    const button = event.target.closest('[data-announcement-action="delete"]');
    if (!button) return;
    event.preventDefault();
    confirmDeleteAnn(button.form);
});

// Toggle Display for Broadcast Options
document.getElementById('broadcastToggle').addEventListener('change', function() {
    document.getElementById('broadcastOptions')?.classList.toggle('is-hidden', !this.checked);
});
</script>
</body>
</html>
