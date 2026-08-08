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

// Get Student Class for Breadcrumb
$stmt = $conn->prepare("SELECT class_name FROM students WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$class_name = $stmt->get_result()->fetch_assoc()['class_name'] ?? 'Class';
$stmt->close();

// Fetch Announcements for students (Broad + Class Specific)
$sql = "SELECT * FROM announcements 
        WHERE institution_id = ? 
        AND (audience = 'all' OR audience = 'students')
        AND (target_class = 'all' OR target_class = ?)
        ORDER BY created_at DESC";

$announcements = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("is", $institution_id, $class_name);
    $stmt->execute();
    $announcements = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    error_log("Announcements query failed: " . $conn->error);
}

// Helper function for relative time
if (!function_exists('getRelativeTime')) {
function getRelativeTime($datetime) {
    $timestamp = strtotime($datetime);
    $diff = time() - $timestamp;
    
    if ($diff < 60) {
        return "Just now";
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . " minute" . ($mins > 1 ? "s" : "") . " ago";
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . " hour" . ($hours > 1 ? "s" : "") . " ago";
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . " day" . ($days > 1 ? "s" : "") . " ago";
    } else {
        return date('M d, Y', $timestamp);
    }
}
}

// Helper function for audience badge
if (!function_exists('getAudienceBadge')) {
function getAudienceBadge($audience) {
    switch($audience) {
        case 'all':
            return '<span class="badge badge-primary">All</span>';
        case 'students':
            return '<span class="badge badge-info">Students</span>';
        case 'parents':
            return '<span class="badge badge-warning">Parents</span>';
        case 'teachers':
            return '<span class="badge badge-success">Teachers</span>';
        default:
            return '<span class="badge badge-secondary">' . ucfirst($audience) . '</span>';
    }
}
}

?>

<!-- Import Font -->
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>
    :root {
        --primary: #3b82f6;
        --primary-light: #eff6ff;
        --urgent: #ef4444;
        --warning: #f59e0b;
        --info: #3b82f6;
        --text-main: #1e293b;
        --text-muted: #64748b;
        --border-color: #f1f5f9;
    }

    body { 
        font-family: 'Signika', sans-serif !important;
        background-color: #F4F6FA !important;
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

    .p-info { background: var(--info); }
    .p-warning { background: var(--warning); }
    .p-urgent { background: var(--urgent); }

    .card-inner-content {
        padding: 30px;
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
        gap: 20px;
        min-width: 180px;
        align-items: flex-start;
    }

    @media (min-width: 992px) {
        .meta-side {
            align-items: flex-end;
            text-align: right;
            min-height: 100%;
        }
    }

    .category-pill {
        background: #f8fafc;
        color: #64748b;
        font-size: 0.75rem;
        padding: 6px 14px;
        border-radius: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .priority-pill {
        font-size: 0.7rem;
        font-weight: 800;
        padding: 6px 12px;
        border-radius: 10px;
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
        border-radius: 12px;
        padding: 8px 16px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        text-decoration: none !important;
    }
    .attachment-link:hover {
        background: var(--primary);
        color: #fff;
    }
</style>

<!-- Header -->
<div class="row mb-5">
    <div class="col-12">
        <div class="d-flex align-items-center gap-3 mb-2">
            <div>
                <div class="d-flex align-items-center text-muted small mt-1">
                    <i class="fas fa-home me-2"></i> Home 
                    <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> <?php echo htmlspecialchars($class_name); ?>
                    <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Announcements
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-5">
    <?php if (empty($announcements)): ?>
        <div class="col-12 text-center py-5">
            <div class="mb-4">
                <i class="fas fa-bell-slash fa-4x text-muted opacity-25"></i>
            </div>
            <h4 class="fw-bold text-dark mb-2">No Announcements</h4>
            <p class="text-muted">There are no updates for you at this time.</p>
        </div>
    <?php else: ?>
        <?php foreach ($announcements as $ann): 
            $priority = $ann['priority'] ?? 'info';
            $relativeTime = getRelativeTime($ann['created_at']);
        ?>
            <div class="col-12">
                <div class="announcement-card shadow-sm">
                    <div class="priority-strip p-<?php echo $priority; ?>"></div>
                    
                    <div class="card-inner-content">
                        <!-- Main Content Area -->
                        <div class="content-main">
                            <div class="d-flex align-items-center gap-2 mb-3">
                                <span class="category-pill"><?php echo htmlspecialchars($ann['category'] ?? 'General'); ?></span>
                                <span class="priority-pill bg-p-<?php echo $priority; ?>"><?php echo strtoupper($priority); ?></span>
                            </div>

                            <h4 class="fw-800 mb-2" style="color: #1e293b; letter-spacing: -0.5px;"><?php echo htmlspecialchars($ann['title']); ?></h4>
                            <div class="text-secondary mb-0" style="line-height: 1.7; font-size: 0.95rem; font-weight: 500;">
                                <?php echo nl2br(htmlspecialchars($ann['message'])); ?>
                            </div>
                        </div>

                        <!-- Meta/Action Area -->
                        <div class="meta-side">
                            <div class="d-flex align-items-center gap-2 text-muted fw-800 small mb-2">
                                <i class="fas fa-clock opacity-50"></i>
                                <?php echo $relativeTime; ?>
                            </div>

                            <div class="mt-auto w-100 d-flex flex-column align-items-end gap-3">
                                <div class="d-flex align-items-center gap-2 text-muted fw-bold small">
                                    <i class="fas fa-calendar-day opacity-50"></i>
                                    <?php echo date('M d, Y', strtotime($ann['created_at'])); ?>
                                </div>
                                
                                <?php if (!empty($ann['attachment_path'])): ?>
                                    <a href="../<?php echo $ann['attachment_path']; ?>" class="attachment-link text-decoration-none shadow-none" download>
                                        <i class="fas fa-cloud-download-alt"></i>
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
