<?php
/**
 * ScholarAIMS - Student Announcements View Presentation Layout Shell
 * Extracted View Partial (Step 59)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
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

<div class="student-announcements-page">
<!-- Header -->
<div class="row mb-5">
    <div class="col-12">
        <div class="d-flex align-items-center gap-3 mb-2">
            <div>
                <div class="d-flex align-items-center text-muted small mt-1">
                    <i class="fas fa-home me-2"></i> Home 
                    <i class="fas fa-chevron-right mx-2 announcement-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
                    <i class="fas fa-chevron-right mx-2 announcement-breadcrumb-icon"></i> Announcements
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
            $priority = in_array($priority, ['info', 'warning', 'urgent'], true) ? $priority : 'info';
            $relativeTime = getRelativeTime($ann['created_at']);
            $isUnread = !empty($ann['notification_id']) && empty($ann['is_read']);
        ?>
            <div class="col-12">
                <div class="announcement-card shadow-sm<?php echo $isUnread ? ' is-unread' : ''; ?>">
                    <div class="priority-strip p-<?php echo $priority; ?>"></div>
                    
                    <div class="card-inner-content">
                        <!-- Main Content Area -->
                        <div class="content-main">
                            <div class="d-flex align-items-center gap-2 mb-3">
                                <span class="category-pill"><?php echo htmlspecialchars($ann['category'] ?? 'General'); ?></span>
                                <span class="priority-pill bg-p-<?php echo $priority; ?>"><?php echo strtoupper($priority); ?></span>
                            </div>

                            <h4 class="fw-800 mb-2 announcement-title"><?php echo htmlspecialchars($ann['title']); ?></h4>
                            <div class="text-secondary mb-0 announcement-message">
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
                                    <a href="../api/view_announcement_attachment.php?id=<?php echo (int)$ann['id']; ?>" class="attachment-link text-decoration-none shadow-none" download>
                                        <i class="fas fa-cloud-download-alt"></i>
                                        Document
                                    </a>
                                <?php endif; ?>

                                <?php if ($isUnread): ?>
                                    <button type="button" class="announcement-mark-read" data-notification-id="<?php echo (int)$ann['notification_id']; ?>">
                                        <i class="fas fa-check"></i>
                                        Mark as Read
                                    </button>
                                <?php else: ?>
                                    <span class="announcement-read-status"><i class="fas fa-check-double"></i> Read</span>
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
