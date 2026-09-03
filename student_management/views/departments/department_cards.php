<?php
/**
 * View Partial: Academic Department Cards & Technology Program Grid
 *
 * Variables expected:
 * - $departments: array
 */
?>
<?php if (empty($departments)): ?>
<div class="empty-state-luxury">
    <div class="icon-box"><i class="fas fa-sitemap"></i></div>
    <h4>No Departments Yet</h4>
    <p>Start organizing your institution by programs and technologies. Each department can have its own HoD and specific program coordinators.</p>
    <button class="btn btn-add-main shadow-lg" data-bs-toggle="modal" data-bs-target="#addDeptModal">
        <i class="fas fa-plus-circle me-2"></i> Create First Department
    </button>
</div>
<?php else: ?>
<div class="dept-container">
    <?php foreach ($departments as $dept):
        $pal = $dept['palette'];
        $initial = mb_strtoupper(mb_substr($dept['name'], 0, 1));
    ?>
    <div class="dept-card-horizontal">
        <!-- Header Bar -->
        <div class="dept-header-bar">
            <div class="d-flex align-items-center gap-3">
                <div class="dept-avatar" style="background:<?php echo $pal[0]; ?>;"><?php echo htmlspecialchars($initial); ?></div>
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h4 class="fw-800 mb-0" style="color: #1e293b; font-size: 1.2rem;"><?php echo htmlspecialchars($dept['name']); ?></h4>
                        <span class="badge rounded-pill px-3 py-1.5" style="background: <?php echo $pal[2]; ?>; color: <?php echo $pal[0]; ?>; font-weight:800; font-size: 0.75rem;">
                            <?php echo count($dept['technologies']); ?> Programs Total
                        </span>
                        <span class="badge rounded-pill px-3 py-1.5 bg-light text-dark fw-bold" style="font-size: 0.75rem; border: 1px solid #e2e8f0;">
                            <i class="fas fa-chalkboard-teacher me-1 text-primary"></i> <?php echo (int)($dept['faculty_count'] ?? 0); ?> Faculty
                        </span>
                        <?php
                        $att_rate = floatval($dept['attendance_rate'] ?? 0);
                        $att_badge_class = $att_rate >= 80 ? 'bg-success-subtle text-success border-success-subtle' : ($att_rate >= 70 ? 'bg-warning-subtle text-warning border-warning-subtle' : 'bg-danger-subtle text-danger border-danger-subtle');
                        ?>
                        <span class="badge rounded-pill px-3 py-1.5 border <?php echo $att_badge_class; ?> fw-bold" style="font-size: 0.75rem;">
                            <i class="fas fa-user-check me-1"></i> <?php echo number_format($att_rate, 1); ?>% Attendance
                        </span>
                    </div>
                    <div class="d-flex align-items-center gap-2 mt-1">
                        <i class="fas fa-user-shield text-muted" style="font-size: 0.8rem;"></i>
                        <span class="text-muted small fw-600">HOD: <?php echo htmlspecialchars($dept['hod_name'] ?? 'None'); ?></span>
                        <?php if (!empty($dept['description'])): ?>
                            <span class="text-muted small ms-2 d-none d-md-inline">• <?php echo htmlspecialchars($dept['description']); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-bold js-open-dept-roster" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>" data-hod-name="<?php echo htmlspecialchars($dept['hod_name'] ?? 'None', ENT_QUOTES, 'UTF-8'); ?>">
                    <i class="fas fa-users me-1"></i> Staff Roster
                </button>
                <div class="dropdown dept-action-menu">
                    <button type="button" class="card-menu-btn" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Department actions">
                        <i class="fas fa-ellipsis-v"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-premium dropdown-menu-end shadow-lg">
                        <li><button type="button" class="dropdown-item dropdown-item-premium js-open-dept-roster" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>" data-hod-name="<?php echo htmlspecialchars($dept['hod_name'] ?? 'None', ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-users text-info"></i> View Staff Roster
                        </button></li>
                        <li><button type="button" class="dropdown-item dropdown-item-premium js-open-add-tech" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-plus-circle text-success"></i> Add Program
                        </button></li>
                        <li><button type="button" class="dropdown-item dropdown-item-premium js-open-edit-dept" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>" data-hod-id="<?php echo htmlspecialchars((string)($dept['hod_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-description="<?php echo htmlspecialchars($dept['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-edit text-primary"></i> Edit Department
                        </button></li>
                        <li><hr class="dropdown-divider mx-2"></li>
                        <li><button type="button" class="dropdown-item dropdown-item-premium text-danger fw-bold js-delete-dept" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-trash"></i> Remove Dept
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
                    <div class="tech-pill">
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-800 text-dark text-truncate" style="font-size: 0.88rem;"><?php echo htmlspecialchars($tech['name']); ?></div>
                            <div class="text-muted small d-flex align-items-center gap-2 mt-1 text-nowrap">
                                <span class="d-inline-flex align-items-center">
                                    <i class="fas fa-user-graduate me-1" style="font-size: 0.72rem; color: #64748b;"></i>
                                    <span class="fw-600" style="font-size: 0.78rem; color: #475569;"><?php echo $tech['student_count']; ?> Students</span>
                                </span>
                                <span class="text-muted opacity-50" style="font-size: 0.7rem;">•</span>
                                <span class="d-inline-flex align-items-center">
                                    <i class="fas fa-chalkboard-teacher me-1" style="font-size: 0.72rem; color: #0284c7;"></i>
                                    <span class="fw-600" style="font-size: 0.78rem; color: #0284c7;"><?php echo (int)($tech['staff_count'] ?? 0); ?> Staff</span>
                                </span>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-1 flex-shrink-0 ms-2">
                            <button type="button" class="btn-action-dim edit-btn js-open-edit-tech" title="Edit Program" data-tech-id="<?php echo $tech['id']; ?>" data-tech-name="<?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?>" data-coordinator-id="<?php echo htmlspecialchars((string)($tech['coordinator_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-description="<?php echo htmlspecialchars($tech['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-pencil-alt" style="font-size: 0.75rem;"></i>
                            </button>
                            <button type="button" class="btn-action-dim delete-btn js-delete-tech" title="Delete Program" data-tech-id="<?php echo $tech['id']; ?>" data-tech-name="<?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?>" data-student-count="<?php echo $tech['student_count']; ?>">
                                <i class="fas fa-times" style="font-size: 0.85rem;"></i>
                            </button>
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
