<div class="m-card mb-4">
    <div class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
        <h6 class="m-card-title"><i class="fas fa-video me-2 text-info"></i>Online Classes Today</h6>
    </div>
    <div>
        <?php if (empty($overview['online_classes'])): ?>
            <div class="text-center py-4">
                <i class="fas fa-video-slash text-muted mb-3 empty-icon-sm"></i>
                <p class="text-muted small fw-bold mb-0">No live sessions today.</p>
            </div>
        <?php else: ?>
            <?php foreach ($overview['online_classes'] as $oc): 
                $oc_start = strtotime($oc['class_date'] . ' ' . $oc['start_time']);
            ?>
                <div class="mb-3 pb-3 border-bottom last-child-no-border">
                    <div class="d-flex justify-content-between align-items-start mb-1">
                        <h6 class="fw-bold mb-0 small text-truncate compact-title"><?php echo htmlspecialchars($oc['title']); ?></h6>
                        <span class="badge border bg-light text-dark small micro-badge"><?php echo date('h:i A', $oc_start); ?></span>
                    </div>
                    <div class="text-muted mb-2 compact-muted"><?php echo htmlspecialchars($oc['subject_name'] ?? 'General'); ?></div>
                    <button class="btn btn-sm btn-info w-100 rounded-pill py-2 fw-bold text-white shadow-sm js-btn-load-module compact-action" data-module="student_online_classes.php">Join Live Session</button>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
