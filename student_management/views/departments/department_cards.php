<?php
/**
 * View Partial: Academic Program Cards & Technology Program Grid
 *
 * Variables expected:
 * - $departments: array
 */
?>
<?php if (empty($departments)): ?>
<div class="empty-state-luxury">
    <div class="icon-box"><i class="fas fa-sitemap"></i></div>
    <h4>No Programs Yet</h4>
    <p>Start organizing your institution by program groups and technologies. Each program group can have its own head and specific program coordinators.</p>
    <button class="btn btn-add-main shadow-lg" data-bs-toggle="modal" data-bs-target="#addDeptModal">
        <i class="fas fa-plus-circle me-2"></i> Create First Program Group
    </button>
</div>
<?php else: ?>
<div class="dept-container">
    <?php foreach ($departments as $dept):
        $pal = $dept['palette'];
    ?>
    <div class="dept-card-horizontal">
        <!-- Header Bar -->
        <div class="dept-header-bar">
            <div class="d-flex align-items-center gap-3">
                <div class="dept-avatar" style="background:<?php echo $pal[0]; ?>;"><i class="fas fa-university"></i></div>
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h4 class="fw-800 mb-0" style="color: #1e293b; font-size: 1.2rem;"><?php echo htmlspecialchars($dept['name']); ?></h4>
                        <span class="dept-meta-pill">
                            <i class="fas fa-layer-group"></i>
                            <span><?php echo count($dept['technologies']); ?> Programs Total</span>
                        </span>
                        <button type="button" class="dept-meta-pill border-0 js-view-dept-roster cursor-pointer" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>" title="View Program Faculty Roster">
                            <i class="fas fa-chalkboard-teacher text-primary"></i>
                            <span><?php echo (int)($dept['faculty_count'] ?? 0); ?> Faculty</span>
                        </button>
                    </div>
                    <div class="d-flex align-items-center gap-2 mt-1">
                        <i class="fas fa-user-shield text-muted" style="font-size: 0.8rem;"></i>
                        <span class="text-muted small fw-600">HEAD: <?php echo htmlspecialchars($dept['hod_name'] ?? 'None'); ?></span>
                        <?php if (!empty($dept['description'])): ?>
                            <span class="text-muted small ms-2 d-none d-md-inline">• <?php echo htmlspecialchars($dept['description']); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
                <div class="dropdown dept-action-menu">
                    <button type="button" class="card-menu-btn" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" title="Program group actions">
                        <i class="fas fa-ellipsis-v"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-premium dropdown-menu-end shadow-lg">
                        <li><button type="button" class="dropdown-item dropdown-item-premium js-view-dept-roster" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-users text-primary"></i> View Faculty Roster
                        </button></li>
                        <li><button type="button" class="dropdown-item dropdown-item-premium js-open-add-tech" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-plus-circle text-success"></i> Add Program
                        </button></li>
                        <li><button type="button" class="dropdown-item dropdown-item-premium js-open-edit-dept" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>" data-hod-id="<?php echo htmlspecialchars((string)($dept['hod_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-description="<?php echo htmlspecialchars($dept['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-edit text-primary"></i> Edit Program Group
                        </button></li>
                        <li><hr class="dropdown-divider mx-2"></li>
                        <li><button type="button" class="dropdown-item dropdown-item-premium text-danger fw-bold js-delete-dept" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-trash"></i> Remove Group
                        </button></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Programs Responsive Grid -->
        <div class="p-4 dept-card-body-responsive">
            <?php if (empty($dept['technologies'])): ?>
                <div class="text-center py-4 bg-light rounded-4 border-dashed">
                    <p class="text-muted small mb-2">No programs added yet</p>
                    <button class="btn btn-sm btn-outline-primary rounded-pill px-3 js-open-add-tech" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="fas fa-plus me-1"></i>Add First Program
                    </button>
                </div>
            <?php else: ?>
                <div class="tech-grid-responsive">
                    <?php foreach ($dept['technologies'] as $tech): ?>
                    <?php $pillClass = 'tech-pill' . (!empty($tech['is_full']) ? ' is-full' : (!empty($tech['is_near_full']) ? ' is-near-full' : '')); ?>
                    <div class="<?php echo $pillClass; ?>">
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-800 text-dark text-truncate" style="font-size: 0.88rem;"><?php echo htmlspecialchars($tech['name']); ?></div>
                            <div class="text-muted d-flex align-items-center gap-2 mt-2 tech-pill-meta" style="font-size: 0.73rem; color: #64748b;">
                                <span class="d-inline-flex align-items-center" style="color: #64748b;">
                                    <i class="fas fa-user-graduate me-1" style="font-size: 0.68rem; color: #94a3b8;"></i>
                                    <span class="fw-600 tech-capacity-badge">
                                        <?php if (!empty($tech['seat_capacity'])): ?>
                                            <span><?php echo (int)($tech['occupancy'] ?? 0); ?> / <?php echo (int)$tech['seat_capacity']; ?> seats · <?php echo (int)($tech['available_seats'] ?? 0); ?> available</span>
                                            <?php if (!empty($tech['is_full'])): ?>
                                                <span class="badge bg-danger text-white rounded-pill ms-1 px-1.5 py-0.5" style="font-size: 0.62rem;">FULL</span>
                                            <?php elseif (!empty($tech['is_near_full'])): ?>
                                                <span class="badge bg-warning text-dark rounded-pill ms-1 px-1.5 py-0.5" style="font-size: 0.62rem;">NEAR FULL</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span><?php echo (int)($tech['student_count'] ?? 0); ?> students · Unlimited</span>
                                        <?php endif; ?>
                                    </span>
                                </span>
                                <span style="font-size: 0.65rem; color: #cbd5e1;">•</span>
                                <span class="d-inline-flex align-items-center" style="color: #64748b;">
                                    <i class="fas fa-chalkboard-teacher me-1" style="font-size: 0.68rem; color: #94a3b8;"></i>
                                    <span class="fw-600"><?php echo (int)($tech['staff_count'] ?? 0); ?> Staff</span>
                                </span>
                            </div>
                        </div>
                        <div class="dropdown tech-action-menu align-self-start flex-shrink-0 ms-2">
                            <button type="button" class="btn-action-dim" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" title="Program actions" aria-label="Actions for <?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-ellipsis-h"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-premium dropdown-menu-end shadow-lg">
                                <li><button type="button" class="dropdown-item dropdown-item-premium js-open-edit-tech" data-tech-id="<?php echo $tech['id']; ?>" data-tech-name="<?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?>" data-coordinator-id="<?php echo htmlspecialchars((string)($tech['coordinator_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-description="<?php echo htmlspecialchars($tech['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" data-seat-capacity="<?php echo (int)($tech['seat_capacity'] ?? 0); ?>">
                                    <i class="fas fa-pencil-alt"></i>Edit Program
                                </button></li>
                                <li><hr class="dropdown-divider mx-2"></li>
                                <li><button type="button" class="dropdown-item dropdown-item-premium text-danger fw-bold js-delete-tech" data-tech-id="<?php echo $tech['id']; ?>" data-tech-name="<?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?>" data-student-count="<?php echo $tech['student_count']; ?>">
                                    <i class="fas fa-trash-alt"></i>Remove Program
                                </button></li>
                            </ul>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
