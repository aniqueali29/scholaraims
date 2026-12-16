<?php
/**
 * View Partial: Academic Program Cards & Technology Program Grid
 *
 * Variables expected:
 * - $departments: array
 */
?>
<?php if ($archived_programs): ?>
<details class="program-archive mb-3 bg-body border rounded-3 p-3">
    <summary class="fw-semibold">Archived groups and programs (<?= count($archived_programs) ?>)</summary>
    <p class="small text-muted my-2">Restore the group first, then reopen individual programs. History and program codes are preserved.</p>
    <?php foreach ($archived_programs as $item): ?>
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 py-2 border-top">
            <div class="text-break">
                <strong><?= htmlspecialchars($item['name']) ?></strong>
                <small class="d-block text-muted"><?= htmlspecialchars($item['group_name'] === null ? 'Program group' : $item['group_name'].' · '.($item['code'] ?: 'No code')) ?> · Archived <?= htmlspecialchars($item['archived_at']) ?></small>
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary js-program-state"
                data-action="<?= $item['group_name'] === null ? 'restore_department' : 'restore_technology' ?>"
                data-id="<?= (int)$item['id'] ?>" <?= $item['parent_archived'] ? 'disabled' : '' ?>>
                <?= $item['parent_archived'] ? 'Restore group first' : 'Restore' ?>
            </button>
        </div>
    <?php endforeach; ?>
</details>
<?php endif; ?>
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
<section class="program-directory" aria-labelledby="programDirectoryTitle">
    <div class="program-tools" role="search" aria-label="Find programs">
        <div>
            <h5 class="fw-bold mb-1 text-dark" id="programDirectoryTitle">Existing Programs</h5>
            <p class="mb-0"><?= (int)$total_techs ?> program<?= $total_techs === 1 ? '' : 's' ?> &middot; <?= count($departments) ?> group<?= count($departments) === 1 ? '' : 's' ?></p>
        </div>
        <div class="program-search">
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" id="programSearch" class="form-control" placeholder="Search programs by name or code..." aria-label="Search by program, code, group or coordinator">
        </div>
        <div class="program-filters">
            <select class="form-select" id="programFilter" aria-label="Filter programs">
                <option value="">All programs</option><option value="near">Near capacity</option><option value="full">Full or over capacity</option>
                <option value="vacant">No coordinator</option><option value="unlimited">Unlimited intake</option>
            </select>
            <select class="form-select" id="programSort" aria-label="Sort programs within groups">
                <option value="name">Name (A–Z)</option><option value="enrolled">Most enrolled</option>
                <option value="occupancy">Highest utilization</option><option value="available">Most seats available</option>
            </select>
        </div>
        <div class="program-results">
            <span id="programMatches" role="status"><?= (int)$total_techs ?> program<?= $total_techs === 1 ? '' : 's' ?> shown</span>
            <button type="button" id="programReset" hidden>Reset</button>
            <div class="program-views" role="group" aria-label="Program layout">
                <button type="button" data-program-view="grid" aria-label="Grid view" aria-pressed="true"><i class="fas fa-th-large" aria-hidden="true"></i></button>
                <button type="button" data-program-view="list" aria-label="List view" aria-pressed="false"><i class="fas fa-list" aria-hidden="true"></i></button>
            </div>
        </div>
    </div>
<div class="dept-container" id="programDirectoryCards">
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
                        <button type="button" class="dept-meta-pill border-0 js-view-dept-roster cursor-pointer" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>" title="View group staff roster">
                            <i class="fas fa-chalkboard-teacher text-primary"></i>
                            <span><?php echo (int)($dept['faculty_count'] ?? 0); ?> Staff</span>
                        </button>
                    </div>
                    <div class="d-flex align-items-center gap-2 mt-1">
                        <i class="fas fa-user-shield text-muted" style="font-size: 0.8rem;"></i>
                        <span class="text-muted small fw-600">Group head · <?php echo htmlspecialchars($dept['hod_name'] ?? 'Unassigned'); ?></span>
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
                            <i class="fas fa-users text-primary"></i> View Staff Roster
                        </button></li>
                        <li><button type="button" class="dropdown-item dropdown-item-premium js-open-add-tech" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-plus-circle text-success"></i> Add Program
                        </button></li>
                        <li><button type="button" class="dropdown-item dropdown-item-premium js-open-edit-dept" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>" data-hod-id="<?php echo htmlspecialchars((string)($dept['hod_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-description="<?php echo htmlspecialchars($dept['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-edit text-primary"></i> Edit Program Group
                        </button></li>
                        <li><hr class="dropdown-divider mx-2"></li>
                        <li><button type="button" class="dropdown-item dropdown-item-premium js-program-state" data-action="archive_department" data-id="<?= (int)$dept['id'] ?>"><i class="fas fa-box-archive me-2"></i>Archive</button></li>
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
                    <?php
                        $full = $tech['is_full'];
                        $limited = !$tech['is_unlimited'];
                        $excess = $limited ? max(0,$tech['occupancy']-$tech['seat_capacity']) : 0;
                        $status = $excess ? "$excess over capacity" : ($full ? 'Full' : ($tech['is_near_full'] ? 'Near full' : ''));
                        $programName = htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="<?= $pillClass ?>" data-program="<?= $programName ?>"
                         data-state="<?= $full ? 'full' : ($tech['is_near_full'] ? 'near' : ($limited ? 'open' : 'unlimited')) ?>"
                         data-vacant="<?= empty($tech['coord_name']) ? 1 : 0 ?>" data-enrolled="<?= (int)$tech['total_enrolled'] ?>"
                         data-occupancy="<?= $limited ? $tech['occupancy_pct'] : -1 ?>" data-available="<?= $limited ? $tech['available_seats'] : -1 ?>">
                        <div class="min-w-0 flex-grow-1">
                            <div class="program-name"><?= $programName ?> <span><?= htmlspecialchars($tech['code'] ?: 'Code missing') ?></span></div>
                            <div class="program-detail">Coordinator · <?= htmlspecialchars($tech['coord_name'] ?? 'Unassigned') ?></div>
                            <div class="program-detail"><?= (int)$tech['staff_count'] ?> staff · <?= (int)$tech['total_enrolled'] ?> enrolled across all years</div>
                            <dl class="program-years" aria-label="Enrollment by academic year">
                                <?php foreach ($tech['year_enrollment'] as $year => $enrolled): ?>
                                    <div><dt>Year <?= (int)$year ?></dt><dd><?= (int)$enrolled ?></dd></div>
                                <?php endforeach; ?>
                            </dl>
                            <div class="program-detail"><strong>Annual intake</strong> · <?= (int)$tech['enrolled_count'] ?> enrolled · <?= (int)$tech['reserved_count'] ?> reserved</div>
                            <?php if ($limited): ?>
                                <progress aria-label="<?= $programName ?> annual intake utilization" max="<?= (int)$tech['seat_capacity'] ?>" value="<?= min($tech['occupancy'],$tech['seat_capacity']) ?>"></progress>
                                <div class="tech-capacity-badge"><div class="program-seats"><?= $tech['occupancy'] ?> / <?= $tech['seat_capacity'] ?> seats occupied · <?= $tech['occupancy_pct'] ?>%</div>
                                <div class="program-detail"><?= $tech['available_seats'] ?> available
                                    <?php if ($status): ?><strong class="program-alert"><?= $status ?></strong><?php endif; ?>
                                </div>
                            </div>
                            <?php else: ?><div class="program-seats">Unlimited intake</div><?php endif; ?>
                        </div>
                        <div class="dropdown tech-action-menu align-self-start flex-shrink-0 ms-2">
                            <button type="button" class="btn-action-dim" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" title="Program actions" aria-label="Actions for <?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-ellipsis-h"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-premium dropdown-menu-end shadow-lg">
                                <li><button type="button" class="dropdown-item dropdown-item-premium js-open-edit-tech" data-code="<?= htmlspecialchars($tech['code'] ?? '', ENT_QUOTES) ?>" data-tech-id="<?php echo $tech['id']; ?>" data-tech-name="<?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?>" data-coordinator-id="<?php echo htmlspecialchars((string)($tech['coordinator_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-description="<?php echo htmlspecialchars($tech['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" data-seat-capacity="<?php echo (int)($tech['seat_capacity'] ?? 0); ?>">
                                    <i class="fas fa-pencil-alt"></i>Edit Program
                                </button></li>
                                <li><hr class="dropdown-divider mx-2"></li>
                        <li><button type="button" class="dropdown-item dropdown-item-premium js-program-state" data-action="archive_technology" data-id="<?= (int)$tech['id'] ?>"><i class="fas fa-box-archive me-2"></i>Archive</button></li>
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
</section>
<?php endif; ?>
