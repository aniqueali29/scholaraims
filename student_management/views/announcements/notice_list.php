<?php
/**
 * View Partial: Campus Announcements List & Cards View
 * 
 * Variables expected:
 * - $announcements: array
 */
?>
<div class="comm-feed">
    <?php if (empty($announcements)): ?>
        <div class="col-12 text-center py-5 glass-panel">
            <div class="mb-4">
                <i class="fas fa-comment-slash fa-4x text-muted opacity-25"></i>
            </div>
            <h4 class="fw-bold text-dark mb-2"><?= !empty($searchQuery) ? 'No matching announcements' : 'No announcements yet' ?></h4>
            <p class="text-muted"><?= !empty($searchQuery) ? 'Try another search or clear the search field.' : 'Published updates will appear here.' ?></p>
        </div>
    <?php else: ?>
        <?php foreach ($announcements as $ann): 
            $priority = in_array(($ann['priority'] ?? 'info'), ['info', 'warning', 'urgent'], true) ? $ann['priority'] : 'info';
        ?>
            <div class="col-12">
                <div class="announcement-card">
                    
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
                                <?php if (checkPermission('announcement_remove')): ?>
                                <form method="POST" class="delete-ann-form m-0">
                                    <input type="hidden" name="action" value="delete_announcement">
                                    <input type="hidden" name="id" value="<?php echo (int)$ann['id']; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="button" class="delete-ann-btn" title="Delete" data-announcement-action="delete">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>

                            <div class="mt-auto w-100 d-flex flex-column align-items-start align-items-lg-end gap-3">
                                <div class="d-flex align-items-center gap-2 text-muted fw-bold small">
                                    <i class="fas fa-users opacity-50"></i>
                                    <?php echo ($ann['target_class'] !== 'all') ? "Class " . htmlspecialchars($ann['target_class']) : htmlspecialchars(ucfirst($ann['audience'] ?? 'Everyone'), ENT_QUOTES, 'UTF-8'); ?>
                                </div>

                                <?php if (!empty($ann['attachment_path'])): ?>
                                    <a href="../api/view_announcement_attachment.php?id=<?php echo (int)$ann['id']; ?>" class="attachment-link" download>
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

        <?php if (!empty($pagination) && ($pagination['total_pages'] ?? 1) > 1): ?>
            <div class="col-12 mt-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="text-muted small">
                    Showing <strong><?php echo (($pagination['page'] - 1) * $pagination['per_page']) + 1; ?></strong> to <strong><?php echo min($pagination['total'], $pagination['page'] * $pagination['per_page']); ?></strong> of <strong><?php echo $pagination['total']; ?></strong> announcements
                </div>
                <nav aria-label="Announcements pagination">
                    <ul class="pagination pagination-sm m-0">
                        <li class="page-item <?php echo $pagination['page'] <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?<?php echo htmlspecialchars(http_build_query(array_filter(['page' => max(1, $pagination['page'] - 1), 'q' => $searchQuery ?? ''])), ENT_QUOTES, 'UTF-8'); ?>" aria-label="Previous">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        </li>
                        <?php for ($p = 1; $p <= $pagination['total_pages']; $p++): ?>
                            <?php if ($p == 1 || $p == $pagination['total_pages'] || ($p >= $pagination['page'] - 2 && $p <= $pagination['page'] + 2)): ?>
                                <li class="page-item <?php echo $p == $pagination['page'] ? 'active' : ''; ?>">
                                    <a class="page-link" href="?<?php echo htmlspecialchars(http_build_query(array_filter(['page' => $p, 'q' => $searchQuery ?? ''])), ENT_QUOTES, 'UTF-8'); ?>"><?php echo $p; ?></a>
                                </li>
                            <?php elseif ($p == $pagination['page'] - 3 || $p == $pagination['page'] + 3): ?>
                                <li class="page-item disabled"><span class="page-link">...</span></li>
                            <?php endif; ?>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $pagination['page'] >= $pagination['total_pages'] ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?<?php echo htmlspecialchars(http_build_query(array_filter(['page' => min($pagination['total_pages'], $pagination['page'] + 1), 'q' => $searchQuery ?? ''])), ENT_QUOTES, 'UTF-8'); ?>" aria-label="Next">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
