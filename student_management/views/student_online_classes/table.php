<div class="row">
    <div class="col-12">
        <div class="custom-table-card bg-white">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Class / Topic</th>
                            <th>Schedule & Platform</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($classData['classes'])): ?>
                            <tr>
                                <td colspan="4" class="text-center py-5 text-muted">
                                    <i class="fas fa-video-slash fa-3x mb-3 text-secondary opacity-50"></i>
                                    <p class="mb-0">No live online classes scheduled for your class at this time.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($classData['classes'] as $oc): 
                                $safeData = htmlspecialchars(json_encode($oc), ENT_QUOTES, 'UTF-8');
                                $platform_icon = 'fa-video';
                                if ($oc['platform'] === 'zoom') $platform_icon = 'fa-video text-primary';
                                elseif ($oc['platform'] === 'google_meet') $platform_icon = 'fa-camera text-success';
                                elseif ($oc['platform'] === 'teams') $platform_icon = 'fa-users text-info';
                            ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark fs-6 text-truncate compact-title"><?php echo htmlspecialchars($oc['title']); ?></div>
                                        <div class="text-muted small">
                                            <span class="fw-semibold text-primary"><?php echo htmlspecialchars($oc['subject_name'] ?? 'General Subject'); ?></span>
                                            <?php if (!empty($oc['teacher_name'])): ?>
                                                <span class="mx-1">•</span> <i class="fas fa-chalkboard-teacher text-secondary me-1"></i><?php echo htmlspecialchars($oc['teacher_name']); ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="text-dark fw-semibold">
                                            <i class="far fa-calendar-alt text-secondary me-1"></i> <?php echo date('M d, Y', strtotime($oc['class_date'])); ?>
                                        </div>
                                        <div class="text-muted small">
                                            <i class="far fa-clock text-secondary me-1"></i> <?php echo date('h:i A', $oc['start_ts']); ?> (<?php echo (int)$oc['duration_minutes']; ?> mins)
                                            <span class="badge bg-light text-dark border ms-1"><i class="fas <?php echo $platform_icon; ?> me-1"></i><?php echo ucfirst(str_replace('_', ' ', $oc['platform'])); ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge <?php echo $oc['status_class']; ?>">
                                            <?php if ($oc['is_live']): ?><span class="live-dot"></span><?php endif; ?>
                                            <?php echo $oc['status_label']; ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-2">
                                            <?php if ($oc['is_live']): ?>
                                                <a href="<?php echo htmlspecialchars($oc['meeting_url']); ?>" target="_blank" class="btn btn-sm btn-danger rounded-pill px-3 fw-bold shadow-sm d-flex align-items-center">
                                                    <i class="fas fa-sign-in-alt me-1"></i> Join Now
                                                </a>
                                            <?php elseif ($oc['is_upcoming']): ?>
                                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold js-btn-view-details" data-class="<?php echo $safeData; ?>">
                                                    <i class="far fa-calendar-check me-1"></i> Details
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 text-muted js-btn-view-details" data-class="<?php echo $safeData; ?>">
                                                    <i class="fas fa-info-circle me-1"></i> Info
                                                </button>
                                            <?php endif; ?>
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
