<?php
/**
 * View Partial: Campus Announcements List & Cards View
 * 
 * Variables expected:
 * - $announcements: array
 */
?>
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
