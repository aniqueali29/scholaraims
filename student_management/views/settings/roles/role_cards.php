<?php
/**
 * ScholarAIMS - Role Cards Grid View Partial
 */
?>
<div class="row g-4">
    <?php foreach($roles as $role): ?>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <h5 class="fw-bold mb-1"><?= htmlspecialchars((string)$role['role_name']) ?></h5>
                            <span class="badge bg-light text-muted border py-1 px-3 rounded-pill small">Slug: <?= htmlspecialchars((string)$role['role_slug']) ?></span>
                        </div>
                        <?php if (!(int)$role['is_system']): ?>
                            <div class="dropdown">
                                <button class="btn btn-light btn-sm rounded-circle shadow-none" data-bs-toggle="dropdown"><i class="fas fa-ellipsis-v"></i></button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 p-2 role-actions-menu">
                                    <li><a class="dropdown-item py-2 rounded-3 text-danger" href="#" data-role-action="delete-role" data-id="<?= (int)$role['id'] ?>" data-name="<?= htmlspecialchars((string)$role['role_name'], ENT_QUOTES, 'UTF-8') ?>"><i class="ti ti-trash me-2"></i>Delete Role</a></li>
                                </ul>
                            </div>
                        <?php else: ?>
                            <span class="badge bg-primary-subtle text-primary py-1 px-3 rounded-pill small">System Role</span>
                        <?php endif; ?>
                    </div>

                    <div class="mb-4">
                        <label class="small fw-bold text-slate-500 mb-2 d-block">Module Permissions</label>
                        <div class="d-flex flex-wrap gap-1">
                            <?php 
                                $perms = explode(',', (string)$role['permissions']);
                                if (in_array('all', $perms, true)) {
                                    echo '<span class="badge bg-success-subtle text-success py-1 px-2 rounded small">Full Access (All Modules)</span>';
                                } else {
                                    foreach($perms as $p) {
                                        if ($p === '') continue;
                                        $label = $full_modules_list[$p] ?? $p;
                                        echo '<span class="badge bg-light text-dark border py-1 px-2 rounded small">' . htmlspecialchars((string)$label) . '</span>';
                                    }
                                    if (empty($perms) || (count($perms) === 1 && $perms[0] === '')) {
                                        echo '<span class="text-muted small italic">No modules assigned</span>';
                                    }
                                }
                            ?>
                        </div>
                    </div>

                    <div class="mt-auto">
                        <?php if (!(int)$role['is_system']): ?>
                            <button class="btn btn-outline-primary btn-sm w-100 rounded-3 py-2" data-role-action="edit-role" data-id="<?= (int)$role['id'] ?>" data-system="0">
                                <i class="ti ti-settings me-1"></i> Configure Permissions
                            </button>
                        <?php else: ?>
                            <button class="btn btn-outline-secondary btn-sm w-100 rounded-3 py-2" data-role-action="edit-role" data-id="<?= (int)$role['id'] ?>" data-system="1">
                                <i class="ti ti-eye me-1"></i> View System Permissions
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
