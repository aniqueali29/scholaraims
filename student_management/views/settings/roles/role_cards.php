<?php
/**
 * ScholarAIMS - Role Cards Grid View Partial
 */
?>
<div class="row g-4">
    <?php foreach($roles as $role):
        $slug = strtolower((string)$role['role_slug']);
        $assignedCount = $staff_counts[$slug] ?? 0;
        $isSystem = (int)($role['is_system'] ?? 0) === 1;
        $desig = !empty($role['default_designation']) ? (string)$role['default_designation'] : 'Not Configured';
        $perms = explode(',', (string)$role['permissions']);
        $hasAll = in_array('all', $perms, true);
    ?>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-4 h-100 role-designation-card overflow-hidden">
                <div class="card-body p-4 d-flex flex-column">
                    <!-- Top Bar: Role Title, Staff Metric & Status Pill -->
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div class="pe-2">
                            <h5 class="fw-bold text-slate-800 mb-1"><?= htmlspecialchars((string)$role['role_name']) ?></h5>
                            <div class="text-muted small d-flex align-items-center gap-1">
                                <i class="ti ti-users text-slate-400"></i>
                                <span><?= $assignedCount ?> active <?= $assignedCount === 1 ? 'personnel' : 'personnel' ?></span>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-1 flex-shrink-0">
                            <?php if ($isSystem): ?>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle py-1 px-2.5 rounded-pill small fw-semibold">
                                    <i class="ti ti-lock me-1"></i>System
                                </span>
                            <?php else: ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle py-1 px-2.5 rounded-pill small fw-semibold">
                                    <i class="ti ti-sparkles me-1"></i>Custom
                                </span>
                                <div class="dropdown">
                                    <button class="btn btn-light btn-sm rounded-circle shadow-none p-1" data-bs-toggle="dropdown" aria-label="Role actions">
                                        <i class="fas fa-ellipsis-v text-muted"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 p-2 role-actions-menu">
                                        <li>
                                            <button type="button" class="dropdown-item py-2 rounded-3 text-danger" data-role-action="delete-role" data-id="<?= (int)$role['id'] ?>" data-name="<?= htmlspecialchars((string)$role['role_name'], ENT_QUOTES, 'UTF-8') ?>">
                                                <i class="ti ti-trash me-2"></i>Delete Role
                                            </button>
                                        </li>
                                    </ul>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Role & Designation Specification Box -->
                    <div class="role-spec-box bg-slate-50 border rounded-3 p-2.5 mb-3">
                        <div class="row g-2 align-items-center">
                            <div class="col-6">
                                <div class="text-uppercase text-muted fw-bold mb-0.5" style="font-size:0.65rem; letter-spacing:0.04em;">System ID</div>
                                <div class="fw-semibold text-slate-800 text-truncate small" title="<?= htmlspecialchars($slug) ?>">
                                    <i class="ti ti-key text-primary me-1"></i><code class="text-primary fw-semibold"><?= htmlspecialchars($slug) ?></code>
                                </div>
                            </div>
                            <div class="col-6 border-start ps-2.5">
                                <div class="text-uppercase text-muted fw-bold mb-0.5" style="font-size:0.65rem; letter-spacing:0.04em;">Official Title</div>
                                <div class="fw-bold text-slate-900 text-truncate small" title="<?= htmlspecialchars($desig) ?>">
                                    <i class="ti ti-briefcase text-secondary me-1"></i><?= htmlspecialchars($desig) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Module Permissions Section -->
                    <div class="mb-4 flex-grow-1">
                        <div class="d-flex justify-content-between align-items-center mb-1.5">
                            <span class="role-perm-label mb-0">Module Permissions</span>
                            <span class="fs-xs text-muted">
                                <?php
                                    if ($hasAll) {
                                        echo 'All Modules';
                                    } else {
                                        $validP = array_filter($perms, fn($p) => $p !== '');
                                        echo count($validP) . ' modules';
                                    }
                                ?>
                            </span>
                        </div>
                        <div class="role-perm-container">
                            <?php 
                                if ($hasAll) {
                                    echo '<span class="badge bg-success-subtle text-success border border-success-subtle py-1.5 px-2.5 rounded-pill small fw-bold"><i class="ti ti-shield-check me-1"></i>Full Access (All Modules)</span>';
                                } else {
                                    foreach($perms as $p) {
                                        if ($p === '') continue;
                                        $label = $full_modules_list[$p] ?? $p;
                                        echo '<span class="badge role-perm-badge"><i class="ti ti-check me-1 text-primary"></i>' . htmlspecialchars((string)$label) . '</span>';
                                    }
                                    if (empty($perms) || (count($perms) === 1 && $perms[0] === '')) {
                                        echo '<span class="text-muted small fst-italic">No modules assigned</span>';
                                    }
                                }
                            ?>
                        </div>
                    </div>

                    <!-- Action Button -->
                    <div class="mt-auto">
                        <button class="btn <?= $isSystem ? 'btn-outline-secondary' : 'btn-outline-primary' ?> btn-sm w-100 rounded-3 py-2 fw-semibold" data-role-action="edit-role" data-id="<?= (int)$role['id'] ?>" data-system="<?= $isSystem ? '1' : '0' ?>">
                            <i class="ti ti-settings me-1"></i> Configure Role & Designation
                        </button>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
