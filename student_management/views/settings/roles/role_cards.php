<?php
/**
 * ScholarAIMS - Role & Designation Cards Grid View Partial
 */

// Helper to determine theme-tinted icon box styles
function saGetRoleIconMeta(string $slug, bool $isSystem): array {
    $slug = strtolower($slug);
    $map = [
        'admin' => ['icon' => 'ti ti-shield-check', 'color' => '#4f46e5', 'bg' => 'rgba(79, 70, 229, 0.08)'],
        'principal' => ['icon' => 'ti ti-crown', 'color' => '#7c3aed', 'bg' => 'rgba(124, 58, 237, 0.08)'],
        'teacher' => ['icon' => 'ti ti-school', 'color' => '#0284c7', 'bg' => 'rgba(2, 132, 199, 0.08)'],
        'coordinator' => ['icon' => 'ti ti-route', 'color' => '#0891b2', 'bg' => 'rgba(8, 145, 178, 0.08)'],
        'hod' => ['icon' => 'ti ti-building-community', 'color' => '#2563eb', 'bg' => 'rgba(37, 99, 235, 0.08)'],
        'accountant' => ['icon' => 'ti ti-receipt-2', 'color' => '#059669', 'bg' => 'rgba(5, 150, 105, 0.08)'],
        'operator' => ['icon' => 'ti ti-device-desktop', 'color' => '#d97706', 'bg' => 'rgba(217, 119, 6, 0.08)'],
        'staff' => ['icon' => 'ti ti-id-badge-2', 'color' => '#475569', 'bg' => 'rgba(71, 85, 105, 0.08)'],
    ];

    if (isset($map[$slug])) {
        return $map[$slug];
    }

    return [
        'icon' => $isSystem ? 'ti ti-lock' : 'ti ti-sparkles',
        'color' => $isSystem ? '#475569' : '#8b5cf6',
        'bg' => $isSystem ? 'rgba(71, 85, 105, 0.08)' : 'rgba(139, 92, 246, 0.08)'
    ];
}
?>

<!-- ── 1. KPI Summary Metrics Bar ─────────────────────────────── -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="role-kpi-label">Authority Roles</span>
                <div class="role-kpi-icon" style="background: rgba(79, 70, 229, 0.08); color: #4f46e5;">
                    <i class="ti ti-shield"></i>
                </div>
            </div>
            <div class="role-kpi-val"><?= (int)($total_roles ?? count($roles)) ?></div>
            <div class="role-kpi-sub text-muted fs-xs"><?= (int)($system_roles_count ?? 0) ?> System · <?= (int)($custom_roles_count ?? 0) ?> Custom</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="role-kpi-label">Designations</span>
                <div class="role-kpi-icon" style="background: rgba(2, 132, 199, 0.08); color: #0284c7;">
                    <i class="ti ti-briefcase"></i>
                </div>
            </div>
            <div class="role-kpi-val"><?= (int)($unique_designations_count ?? 0) ?></div>
            <div class="role-kpi-sub text-muted fs-xs">Catalogued Job Titles</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="role-kpi-label">Assigned Staff</span>
                <div class="role-kpi-icon" style="background: rgba(5, 150, 105, 0.08); color: #059669;">
                    <i class="ti ti-users"></i>
                </div>
            </div>
            <div class="role-kpi-val"><?= (int)($total_staff_assigned ?? 0) ?></div>
            <div class="role-kpi-sub text-muted fs-xs">Active Personnel</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="role-kpi-label">Access Model</span>
                <div class="role-kpi-icon" style="background: rgba(124, 58, 237, 0.08); color: #7c3aed;">
                    <i class="ti ti-lock-access"></i>
                </div>
            </div>
            <div class="role-kpi-val" style="font-size: 1.15rem; font-weight: 800;">Granular RBAC</div>
            <div class="role-kpi-sub text-muted fs-xs">Fail-Closed Authorization</div>
        </div>
    </div>
</div>

<!-- ── 2. Search & Filter Toolbar ─────────────────────────────── -->
<div class="role-toolbar-card p-3 rounded-4 mb-4 border bg-white shadow-sm">
    <div class="row g-3 align-items-center justify-content-between">
        <div class="col-12 col-md-5 col-lg-4">
            <div class="input-group role-search-box">
                <span class="input-group-text bg-transparent border-end-0 text-muted ps-3">
                    <i class="ti ti-search"></i>
                </span>
                <input type="text" id="roleSearchInput" class="form-control border-start-0 ps-1" placeholder="Search by role, designation, ID..." autocomplete="off">
            </div>
        </div>
        <div class="col-12 col-md-7 col-lg-6">
            <div class="d-flex align-items-center justify-content-md-end gap-2 flex-wrap">
                <span class="fs-xs text-uppercase fw-bold text-muted me-1 d-none d-sm-inline">Filter:</span>
                <button type="button" class="btn btn-sm role-filter-btn active" data-role-filter="all">
                    All <span class="badge bg-slate-200 text-slate-700 ms-1 rounded-pill"><?= (int)($total_roles ?? count($roles)) ?></span>
                </button>
                <button type="button" class="btn btn-sm role-filter-btn" data-role-filter="system">
                    <i class="ti ti-lock me-1 text-primary"></i>System <span class="badge bg-slate-200 text-slate-700 ms-1 rounded-pill"><?= (int)($system_roles_count ?? 0) ?></span>
                </button>
                <button type="button" class="btn btn-sm role-filter-btn" data-role-filter="custom">
                    <i class="ti ti-sparkles me-1 text-success"></i>Custom <span class="badge bg-slate-200 text-slate-700 ms-1 rounded-pill"><?= (int)($custom_roles_count ?? 0) ?></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── 3. Cards Grid ──────────────────────────────────────────── -->
<div class="row g-4 role-cards-grid" id="roleCardsContainer">
    <?php foreach($roles as $role):
        $slug = strtolower((string)$role['role_slug']);
        $assignedCount = $staff_counts[$slug] ?? 0;
        $isSystem = (int)($role['is_system'] ?? 0) === 1;
        $desig = !empty($role['default_designation']) ? (string)$role['default_designation'] : 'Not Configured';
        $perms = explode(',', (string)$role['permissions']);
        $hasAll = in_array('all', $perms, true);
        $validPerms = array_values(array_filter($perms, fn($p) => $p !== ''));
        $iconMeta = saGetRoleIconMeta($slug, $isSystem);
        $searchPayload = strtolower((string)$role['role_name'] . ' ' . $slug . ' ' . $desig);
    ?>
        <div class="col-12 col-md-6 col-xl-4 role-card-col" data-role-type="<?= $isSystem ? 'system' : 'custom' ?>" data-role-search="<?= htmlspecialchars($searchPayload, ENT_QUOTES, 'UTF-8') ?>">
            <div class="card border-0 shadow-sm rounded-4 h-100 role-card-luxury overflow-hidden">
                <div class="card-body p-4 d-flex flex-column">

                    <!-- Top Bar: Avatar, Role Name, Active Personnel & Status Pill -->
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div class="d-flex align-items-center gap-3 pe-2">
                            <div class="role-icon-box" style="background: <?= $iconMeta['bg'] ?>; color: <?= $iconMeta['color'] ?>;">
                                <i class="<?= $iconMeta['icon'] ?>"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold text-slate-900 mb-0 role-title-text"><?= htmlspecialchars((string)$role['role_name']) ?></h5>
                                <div class="text-muted fs-xs mt-0.5 d-flex align-items-center gap-1">
                                    <i class="ti ti-users text-slate-400"></i>
                                    <span><?= $assignedCount ?> active <?= $assignedCount === 1 ? 'personnel' : 'personnel' ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-1 flex-shrink-0">
                            <?php if ($isSystem): ?>
                                <span class="badge role-pill-system">
                                    <i class="ti ti-lock me-1"></i>System
                                </span>
                            <?php else: ?>
                                <span class="badge role-pill-custom">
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
                    <div class="role-spec-box mb-3">
                        <div class="role-spec-item mb-2">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="role-spec-kicker"><i class="ti ti-briefcase text-primary me-1"></i>Official Designation</span>
                                <span class="badge bg-slate-100 text-slate-500 rounded-pill role-spec-type-tag">Public Title</span>
                            </div>
                            <div class="role-spec-value-desig fw-bold text-slate-900" title="<?= htmlspecialchars($desig) ?>">
                                <?= htmlspecialchars($desig) ?>
                            </div>
                        </div>
                        <div class="role-spec-divider"></div>
                        <div class="role-spec-item d-flex justify-content-between align-items-center pt-1">
                            <span class="role-spec-kicker mb-0"><i class="ti ti-key text-muted me-1"></i>System Role ID</span>
                            <code class="role-slug-code"><?= htmlspecialchars($slug) ?></code>
                        </div>
                    </div>

                    <!-- Module Permissions Section -->
                    <div class="role-perm-section mb-4 flex-grow-1">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="role-perm-kicker">Module Permissions</span>
                            <span class="role-perm-count-badge">
                                <?php if ($hasAll): ?>
                                    <span class="text-success fw-bold"><i class="ti ti-check me-0.5"></i>All Access</span>
                                <?php else: ?>
                                    <?= count($validPerms) ?> <?= count($validPerms) === 1 ? 'Module' : 'Modules' ?>
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="role-perm-chips-wrap">
                            <?php if ($hasAll): ?>
                                <div class="role-perm-chip-full w-100">
                                    <i class="ti ti-shield-check text-success fs-5 flex-shrink-0"></i>
                                    <div>
                                        <div class="fw-bold text-success small">Full Administrative Access</div>
                                        <div class="text-muted fs-xs">Unrestricted authority across all system modules</div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <?php
                                    $renderedCount = 0;
                                    $maxDisplay = 6;
                                    foreach ($validPerms as $p):
                                        if ($renderedCount >= $maxDisplay):
                                            $remaining = count($validPerms) - $maxDisplay;
                                            $tooltipLabels = htmlspecialchars(implode(', ', array_map(fn($k) => $full_modules_list[$k] ?? $k, array_slice($validPerms, $maxDisplay))));
                                            echo '<span class="role-perm-chip-more" title="' . $tooltipLabels . '">+' . $remaining . ' more</span>';
                                            break;
                                        endif;
                                        $label = $full_modules_list[$p] ?? $p;
                                        $renderedCount++;
                                ?>
                                    <span class="role-perm-chip" title="<?= htmlspecialchars((string)$label) ?>">
                                        <i class="ti ti-check text-primary"></i>
                                        <span><?= htmlspecialchars((string)$label) ?></span>
                                    </span>
                                <?php endforeach; ?>
                                <?php if (empty($validPerms)): ?>
                                    <span class="text-muted small fst-italic py-2 d-block">No modules assigned</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Action Button -->
                    <div class="mt-auto pt-2">
                        <button type="button" class="btn btn-configure-role w-100 rounded-3 py-2 fw-semibold" data-role-action="edit-role" data-id="<?= (int)$role['id'] ?>" data-system="<?= $isSystem ? '1' : '0' ?>">
                            <i class="ti ti-adjustments-horizontal me-1.5 text-primary"></i> Configure Role & Designation
                        </button>
                    </div>

                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Empty Filter Result State -->
<div id="roleEmptyFilterState" class="text-center py-5 d-none">
    <div class="mb-3 text-muted" style="font-size: 2.5rem;"><i class="ti ti-search-off"></i></div>
    <h5 class="fw-bold text-slate-800">No Matching Roles Found</h5>
    <p class="text-muted small mb-3">Try adjusting your search keyword or clearing the active filters.</p>
    <button type="button" class="btn btn-light rounded-pill px-4" id="roleResetFilterBtn">Reset Filters</button>
</div>
