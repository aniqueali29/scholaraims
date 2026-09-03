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
<div class="row g-2 g-md-3 mb-4 role-kpi-row">
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-2 p-sm-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="d-flex align-items-center justify-content-between mb-1 mb-sm-2">
                <span class="role-kpi-label pe-1">Authority Roles</span>
                <div class="role-kpi-icon" style="background: rgba(79, 70, 229, 0.08); color: #4f46e5;">
                    <i class="ti ti-shield"></i>
                </div>
            </div>
            <div class="role-kpi-val"><?= (int)($total_roles ?? count($roles)) ?></div>
            <div class="role-kpi-sub text-muted fs-xs"><?= (int)($system_roles_count ?? 0) ?> System · <?= (int)($custom_roles_count ?? 0) ?> Custom</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-2 p-sm-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="d-flex align-items-center justify-content-between mb-1 mb-sm-2">
                <span class="role-kpi-label pe-1">Designations</span>
                <div class="role-kpi-icon" style="background: rgba(2, 132, 199, 0.08); color: #0284c7;">
                    <i class="ti ti-briefcase"></i>
                </div>
            </div>
            <div class="role-kpi-val"><?= (int)($unique_designations_count ?? 0) ?></div>
            <div class="role-kpi-sub text-muted fs-xs">Catalogued Job Titles</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-2 p-sm-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="d-flex align-items-center justify-content-between mb-1 mb-sm-2">
                <span class="role-kpi-label pe-1">Assigned Staff</span>
                <div class="role-kpi-icon" style="background: rgba(5, 150, 105, 0.08); color: #059669;">
                    <i class="ti ti-users"></i>
                </div>
            </div>
            <div class="role-kpi-val"><?= (int)($total_staff_assigned ?? 0) ?></div>
            <div class="role-kpi-sub text-muted fs-xs">Active Personnel</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-2 p-sm-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="d-flex align-items-center justify-content-between mb-1 mb-sm-2">
                <span class="role-kpi-label pe-1">Access Model</span>
                <div class="role-kpi-icon" style="background: rgba(124, 58, 237, 0.08); color: #7c3aed;">
                    <i class="ti ti-lock-access"></i>
                </div>
            </div>
            <div class="role-kpi-val role-kpi-val-text">Granular RBAC</div>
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
            <div class="card border-0 shadow-sm rounded-4 h-100 role-card-luxury <?= $isSystem ? 'role-card-system' : 'role-card-custom' ?> overflow-hidden">
                <div class="card-body p-4 d-flex flex-column">

                    <!-- Top Bar: Avatar, Role Name, Active Personnel & Status Pill -->
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div class="d-flex align-items-center gap-3 pe-2">
                            <div class="role-icon-box" style="background: <?= $iconMeta['bg'] ?>; color: <?= $iconMeta['color'] ?>;">
                                <i class="<?= $iconMeta['icon'] ?>"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold text-slate-900 mb-1 role-title-text"><?= htmlspecialchars((string)$role['role_name']) ?></h5>
                                <div class="d-inline-flex align-items-center gap-1.5 px-2 py-0.5 rounded-pill bg-slate-100 text-slate-600 fs-xs fw-medium text-nowrap">
                                    <i class="ti ti-users text-slate-400"></i>
                                    <span><?= $assignedCount ?> <?= $assignedCount === 1 ? 'personnel' : 'personnel' ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="flex-shrink-0">
                            <?php if ($isSystem): ?>
                                <span class="badge role-pill-system">
                                    <i class="ti ti-lock me-1"></i>System
                                </span>
                            <?php else: ?>
                                <span class="badge role-pill-custom">
                                    <i class="ti ti-sparkles me-1"></i>Custom
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Role & Designation Specification Box -->
                    <div class="role-meta-group mb-3">
                        <div class="role-meta-row mb-2">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <span class="role-meta-label"><i class="ti ti-briefcase text-primary me-1"></i>Official Designation</span>
                                <span class="role-meta-tag">Public Title</span>
                            </div>
                            <div class="role-meta-val fw-bold text-slate-900" title="<?= htmlspecialchars($desig) ?>">
                                <?= htmlspecialchars($desig) ?>
                            </div>
                        </div>
                        <div class="role-slug-row d-flex align-items-center justify-content-between">
                            <span class="role-meta-label mb-0"><i class="ti ti-key text-muted me-1"></i>System Role ID</span>
                            <code class="role-slug-code"><?= htmlspecialchars($slug) ?></code>
                        </div>
                    </div>

                    <!-- Module Permissions Section -->
                    <div class="role-perm-section mb-3 flex-grow-1">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="role-meta-label mb-0"><i class="ti ti-shield-check text-slate-400 me-1"></i>Module Permissions</span>
                            <span class="badge <?= $hasAll ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-slate-100 text-slate-600' ?> rounded-pill fs-xxs fw-bold px-2 py-0.5">
                                <?= $hasAll ? 'All Access' : count($validPerms) . ' Active' ?>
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
                            <?php elseif (empty($validPerms)): ?>
                                <div class="role-perm-empty w-100 rounded-3 p-3 text-center">
                                    <i class="ti ti-shield-plus fs-4 text-slate-400 d-block mb-1"></i>
                                    <div class="fs-xs text-muted fw-semibold">No modules assigned yet</div>
                                    <div class="fs-xxs text-slate-400 mt-0.5">Configure to grant access to system features</div>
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
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Action Button Footer -->
                    <div class="mt-auto pt-3 border-top border-slate-100">
                        <?php if ($isSystem): ?>
                            <button type="button" class="btn btn-configure-role w-100 rounded-3 py-2 fw-semibold" data-role-action="edit-role" data-id="<?= (int)$role['id'] ?>" data-system="1">
                                <i class="ti ti-adjustments-horizontal me-1.5 text-primary"></i> Configure Role & Designation
                            </button>
                        <?php else: ?>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-configure-role flex-grow-1 rounded-3 py-2 fw-semibold" data-role-action="edit-role" data-id="<?= (int)$role['id'] ?>" data-system="0">
                                    <i class="ti ti-adjustments-horizontal me-1.5 text-primary"></i> Configure Role
                                </button>
                                <button type="button" class="btn btn-role-delete rounded-3 py-2 px-3" data-role-action="delete-role" data-id="<?= (int)$role['id'] ?>" data-name="<?= htmlspecialchars((string)$role['role_name'], ENT_QUOTES, 'UTF-8') ?>" title="Delete Custom Role" aria-label="Delete Custom Role">
                                    <i class="ti ti-trash"></i>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Empty Filter / Search Result State -->
<div id="roleEmptyFilterState" class="role-empty-container d-none my-4">
    <div class="role-empty-card p-5 text-center">
        <div class="role-empty-icon-wrap mb-3 mx-auto" id="roleEmptyIconWrap">
            <i class="ti ti-sparkles" id="roleEmptyIcon"></i>
        </div>
        <h4 class="fw-bold text-slate-800 mb-2" id="roleEmptyTitle">No Custom Roles Created Yet</h4>
        <p class="text-muted small mb-4 mx-auto" style="max-width: 480px;" id="roleEmptyText">
            Create custom administrative authority roles with bespoke module permissions and official designation titles for specialized institution personnel.
        </p>
        <div class="d-flex align-items-center justify-content-center gap-2 flex-wrap" id="roleEmptyActions">
            <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addRoleModal" id="roleEmptyCreateBtn">
                <i class="ti ti-plus me-1"></i> Create Custom Role
            </button>
            <button type="button" class="btn btn-light rounded-pill px-4" id="roleResetFilterBtn">
                View All Roles
            </button>
        </div>
    </div>
</div>
