<?php
/**
 * ScholarAIMS - Role & Designation Cards Grid View Partial
 */
require_once __DIR__ . '/../../layout/responsive_filter_drawer.php';

// Helper to determine theme-tinted icon box styles
if (!function_exists('saGetRoleIconMeta')) {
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
}
?>

<!-- ── 1. KPI Summary Metrics Bar ─────────────────────────────── -->
<div class="row g-2 g-md-3 mb-4 role-kpi-row">
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-2 p-sm-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="role-kpi-icon" style="background: rgba(79, 70, 229, 0.08); color: #4f46e5;">
                <i class="fas fa-shield-alt"></i>
            </div>
            <div class="role-kpi-copy">
                <span class="role-kpi-label">Roles</span>
                <div class="role-kpi-val"><?= (int)($total_roles ?? count($roles)) ?></div>
                <div class="role-kpi-sub text-muted fs-xs">Configurable access</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-2 p-sm-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="role-kpi-icon" style="background: rgba(2, 132, 199, 0.08); color: #0284c7;">
                <i class="fas fa-id-badge"></i>
            </div>
            <div class="role-kpi-copy">
                <span class="role-kpi-label">Designations</span>
                <div class="role-kpi-val"><?= (int)($total_designations ?? 0) ?></div>
                <div class="role-kpi-sub text-muted fs-xs"><?= (int)($active_designations_count ?? 0) ?> active titles</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-2 p-sm-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="role-kpi-icon" style="background: rgba(5, 150, 105, 0.08); color: #059669;">
                <i class="fas fa-users"></i>
            </div>
            <div class="role-kpi-copy">
                <span class="role-kpi-label">Staff</span>
                <div class="role-kpi-val"><?= (int)($total_staff_assigned ?? 0) ?></div>
                <div class="role-kpi-sub text-muted fs-xs">Active Personnel</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="role-kpi-card p-2 p-sm-3 rounded-4 bg-white border shadow-sm h-100">
            <div class="role-kpi-icon" style="background: rgba(124, 58, 237, 0.08); color: #7c3aed;">
                <i class="fas fa-user-shield"></i>
            </div>
            <div class="role-kpi-copy">
                <span class="role-kpi-label">Access model</span>
                <div class="role-kpi-val role-kpi-val-text">Separated</div>
                <div class="role-kpi-sub text-muted fs-xs">Role access · Job title</div>
            </div>
        </div>
    </div>
</div>

<?php
$activeTab = (isset($_GET['tab']) && $_GET['tab'] === 'designations') ? 'designations' : 'roles';
$roleFilterCounts = [
    'assigned' => 0, 'unassigned' => 0,
    'full' => 0, 'custom' => 0, 'none' => 0,
    'linked' => 0, 'unlinked' => 0,
];
foreach ($roles as $filterRole) {
    $filterSlug = strtolower((string)$filterRole['role_slug']);
    $filterAssigned = (int)($staff_counts[$filterSlug] ?? 0);
    $filterPermissions = array_values(array_filter(array_map('trim', explode(',', (string)$filterRole['permissions']))));
    $roleFilterCounts[$filterAssigned > 0 ? 'assigned' : 'unassigned']++;
    $roleFilterCounts[in_array('all', $filterPermissions, true) ? 'full' : ($filterPermissions ? 'custom' : 'none')]++;
    $roleFilterCounts[trim((string)($filterRole['default_designation'] ?? '')) !== '' ? 'linked' : 'unlinked']++;
}
?>
<!-- ── 2. Navigation Tabs (Roles vs Designations) ─────────────── -->
<div class="role-tabs-wrapper mb-4">
    <ul class="nav nav-pills role-mgmt-tabs" id="roleMgmtTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link role-mgmt-tab-btn<?= $activeTab === 'roles' ? ' active' : '' ?>" id="tab-roles-btn" data-bs-toggle="pill" data-bs-target="#tab-roles-pane" type="button" role="tab" aria-controls="tab-roles-pane" aria-selected="<?= $activeTab === 'roles' ? 'true' : 'false' ?>">
                <i class="fas fa-shield-alt me-2"></i><span class="role-tab-label-full">Authority Roles &amp; Permissions</span><span class="role-tab-label-short">Roles</span>
                <span class="role-tab-badge ms-2"><?= (int)($total_roles ?? count($roles)) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link role-mgmt-tab-btn<?= $activeTab === 'designations' ? ' active' : '' ?>" id="tab-designations-btn" data-bs-toggle="pill" data-bs-target="#tab-designations-pane" type="button" role="tab" aria-controls="tab-designations-pane" aria-selected="<?= $activeTab === 'designations' ? 'true' : 'false' ?>">
                <i class="fas fa-id-badge me-2"></i><span class="role-tab-label-full">Staff Designation Master</span><span class="role-tab-label-short">Designations</span>
                <span class="role-tab-badge ms-2"><?= (int)($total_designations ?? 0) ?></span>
            </button>
        </li>
    </ul>
</div>

<div class="tab-content" id="roleMgmtTabContent">
    <!-- ── TAB 1: Authority Roles & Permissions ───────────────── -->
    <div class="tab-pane fade<?= $activeTab === 'roles' ? ' show active' : '' ?>" id="tab-roles-pane" role="tabpanel" aria-labelledby="tab-roles-btn">

        <!-- ── 2. Search & Filter Toolbar ─────────────────────────────── -->
        <?php ob_start(); ?>
        <div class="role-toolbar-card p-3 rounded-4 mb-4 border bg-white shadow-sm">
    <div class="row g-3 align-items-center justify-content-between">
        <div class="col-12 col-lg-4">
            <div class="role-search-box">
                <input type="text" id="roleSearchInput" class="form-control" placeholder="Search by role, designation, ID..." autocomplete="off">
            </div>
        </div>
        <div class="col-12 col-lg-8">
            <div class="d-flex align-items-center justify-content-lg-end gap-2 flex-wrap role-filter-controls">
                <span class="fs-xs text-uppercase fw-bold text-muted me-1 d-none d-sm-inline">Filter:</span>
                <select id="roleStaffFilter" class="form-select form-select-sm role-select-filter" aria-label="Filter roles by staff assignment">
                    <option value="all">All staffing</option>
                    <option value="assigned">Assigned (<?= $roleFilterCounts['assigned'] ?>)</option>
                    <option value="unassigned">Unassigned (<?= $roleFilterCounts['unassigned'] ?>)</option>
                </select>
                <select id="roleAccessFilter" class="form-select form-select-sm role-select-filter" aria-label="Filter roles by permission scope">
                    <option value="all">All permissions</option>
                    <option value="full">Full access (<?= $roleFilterCounts['full'] ?>)</option>
                    <option value="custom">Custom access (<?= $roleFilterCounts['custom'] ?>)</option>
                    <option value="none">No permissions (<?= $roleFilterCounts['none'] ?>)</option>
                </select>
                <select id="roleDesignationFilter" class="form-select form-select-sm role-select-filter" aria-label="Filter roles by designation link">
                    <option value="all">All designations</option>
                    <option value="linked">Linked (<?= $roleFilterCounts['linked'] ?>)</option>
                    <option value="unlinked">Not linked (<?= $roleFilterCounts['unlinked'] ?>)</option>
                </select>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill role-filter-reset" data-role-filter-reset aria-label="Reset role filters" title="Reset filters">
                    <i class="fas fa-rotate-left" aria-hidden="true"></i><span class="d-lg-none ms-2">Reset filters</span>
                </button>
            </div>
        </div>
    </div>
</div>
        <?php
        $roleFilterControls = ob_get_clean();
        renderResponsiveFilterDrawer([
            'id' => 'roleFilterDrawer',
            'title' => 'Filter roles',
            'content' => $roleFilterControls,
        ]);
        ?>

<!-- Desktop/tablet: compact role register -->
<div class="role-table-desktop d-none d-lg-block mb-4">
    <div class="table-responsive">
        <table class="table role-register-table align-middle mb-0">
            <thead>
                <tr>
                    <th>Role</th>
                    <th>Official designation</th>
                    <th>Permissions</th>
                    <th class="text-center">Assigned staff</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($roles as $role):
                $slug = strtolower((string)$role['role_slug']);
                $assignedCount = $staff_counts[$slug] ?? 0;
                $desig = !empty($role['default_designation']) ? (string)$role['default_designation'] : 'Not configured';
                $perms = array_values(array_filter(array_map('trim', explode(',', (string)$role['permissions']))));
                $hasAll = in_array('all', $perms, true);
                $accessScope = $hasAll ? 'full' : ($perms ? 'custom' : 'none');
                $designationState = !empty($role['default_designation']) ? 'linked' : 'unlinked';
                $iconMeta = saGetRoleIconMeta($slug, false);
                $searchPayload = strtolower((string)$role['role_name'] . ' ' . $slug . ' ' . $desig);
            ?>
                <tr class="role-card-col" data-role-search="<?= htmlspecialchars($searchPayload, ENT_QUOTES, 'UTF-8') ?>" data-staff-state="<?= $assignedCount > 0 ? 'assigned' : 'unassigned' ?>" data-access-scope="<?= $accessScope ?>" data-designation-state="<?= $designationState ?>">
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            <div class="role-icon-box" style="background: <?= $iconMeta['bg'] ?>; color: <?= $iconMeta['color'] ?>;"><i class="<?= $iconMeta['icon'] ?>"></i></div>
                            <div><div class="fw-bold text-slate-900"><?= htmlspecialchars((string)$role['role_name']) ?><?php if (!empty($role['is_department_head'])): ?><span class="badge bg-primary-subtle text-primary ms-2">Department Head</span><?php endif; ?></div><code class="role-slug-code"><?= htmlspecialchars($slug) ?></code></div>
                        </div>
                    </td>
                    <td><?= htmlspecialchars($desig) ?></td>
                    <td><span class="badge <?= $hasAll ? 'bg-success-subtle text-success' : 'bg-slate-100 text-slate-700' ?> rounded-pill"><?= $hasAll ? 'All access' : count($perms) . ' active' ?></span></td>
                    <td class="text-center"><span class="badge-staff-pill"><?= (int)$assignedCount ?></span></td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-2">
                            <button type="button" class="btn btn-sm btn-configure-role" data-role-action="edit-role" data-id="<?= (int)$role['id'] ?>" data-system="0" aria-label="Configure <?= htmlspecialchars((string)$role['role_name'], ENT_QUOTES, 'UTF-8') ?>"><i class="ti ti-adjustments-horizontal"></i> Configure</button>
                            <button type="button" class="btn btn-sm btn-role-delete" data-role-action="delete-role" data-id="<?= (int)$role['id'] ?>" data-name="<?= htmlspecialchars((string)$role['role_name'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Delete <?= htmlspecialchars((string)$role['role_name'], ENT_QUOTES, 'UTF-8') ?>"><i class="ti ti-trash"></i></button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Mobile: existing card presentation -->
<div class="row g-4 role-cards-grid d-lg-none" id="roleCardsContainer">
    <?php foreach($roles as $role):
        $slug = strtolower((string)$role['role_slug']);
        $assignedCount = $staff_counts[$slug] ?? 0;
        $isSystem = false;
        $desig = !empty($role['default_designation']) ? (string)$role['default_designation'] : 'Not Configured';
        $perms = array_map('trim', explode(',', (string)$role['permissions']));
        $hasAll = in_array('all', $perms, true);
        $validPerms = array_values(array_filter($perms, fn($p) => $p !== ''));
        $accessScope = $hasAll ? 'full' : ($validPerms ? 'custom' : 'none');
        $designationState = !empty($role['default_designation']) ? 'linked' : 'unlinked';
        $iconMeta = saGetRoleIconMeta($slug, $isSystem);
        $searchPayload = strtolower((string)$role['role_name'] . ' ' . $slug . ' ' . $desig);
    ?>
        <div class="col-12 col-md-6 col-xl-4 role-card-col" data-role-search="<?= htmlspecialchars($searchPayload, ENT_QUOTES, 'UTF-8') ?>" data-staff-state="<?= $assignedCount > 0 ? 'assigned' : 'unassigned' ?>" data-access-scope="<?= $accessScope ?>" data-designation-state="<?= $designationState ?>">
            <div class="card border-0 shadow-sm rounded-4 h-100 role-card-luxury role-card-custom overflow-hidden">
                <div class="card-body p-4 d-flex flex-column">

                    <!-- Top Bar: Avatar, Role Name, Active Personnel & Status Pill -->
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div class="d-flex align-items-center gap-3 pe-2">
                            <div class="role-icon-box" style="background: <?= $iconMeta['bg'] ?>; color: <?= $iconMeta['color'] ?>;">
                                <i class="<?= $iconMeta['icon'] ?>"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold text-slate-900 mb-1 role-title-text"><?= htmlspecialchars((string)$role['role_name']) ?></h5>
                                <?php if (!empty($role['is_department_head'])): ?><span class="badge bg-primary-subtle text-primary mb-1">Department Head</span><?php endif; ?>
                                <div class="d-inline-flex align-items-center gap-1.5 px-2 py-0.5 rounded-pill bg-slate-100 text-slate-600 fs-xs fw-medium text-nowrap">
                                    <i class="ti ti-users text-slate-400"></i>
                                    <span><?= $assignedCount ?> <?= $assignedCount === 1 ? 'personnel' : 'personnel' ?></span>
                                </div>
                            </div>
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
                            <span class="role-meta-label mb-0"><i class="ti ti-key text-muted me-1"></i>Role ID</span>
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
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-configure-role flex-grow-1 rounded-3 py-2 fw-semibold" data-role-action="edit-role" data-id="<?= (int)$role['id'] ?>" data-system="0"><i class="ti ti-adjustments-horizontal me-1.5 text-primary"></i> Configure Role</button>
                            <button type="button" class="btn btn-role-delete rounded-3 py-2 px-3" data-role-action="delete-role" data-id="<?= (int)$role['id'] ?>" data-name="<?= htmlspecialchars((string)$role['role_name'], ENT_QUOTES, 'UTF-8') ?>" title="Delete Role" aria-label="Delete Role"><i class="ti ti-trash"></i></button>
                        </div>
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
        <h4 class="fw-bold text-slate-800 mb-2" id="roleEmptyTitle">No Roles Found</h4>
        <p class="text-muted small mb-4 mx-auto" style="max-width: 480px;" id="roleEmptyText">
            Create an authority role and assign the permissions required by your institution.
        </p>
        <div class="d-flex align-items-center justify-content-center gap-2 flex-wrap" id="roleEmptyActions">
            <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addRoleModal" id="roleEmptyCreateBtn">
                <i class="ti ti-plus me-1"></i> Create Role
            </button>
            <button type="button" class="btn btn-light rounded-pill px-4" id="roleResetFilterBtn" data-role-filter-reset>
                View All Roles
            </button>
        </div>
    </div>
</div>
<!-- ── END TAB 1: Authority Roles & Permissions ──────────── -->
</div>

<!-- ── TAB 2: Staff Designation Master ───────────────────── -->
<div class="tab-pane fade<?= $activeTab === 'designations' ? ' show active' : '' ?>" id="tab-designations-pane" role="tabpanel" aria-labelledby="tab-designations-btn">
        <!-- Designation Search & Filter Toolbar -->
        <?php ob_start(); ?>
        <div class="role-toolbar-card p-3 rounded-4 mb-4 border bg-white shadow-sm">
            <div class="row g-3 align-items-center justify-content-between">
                <div class="col-12 col-md-6 col-lg-5 col-xl-5">
                    <div class="role-search-box">
                        <input type="text" id="designationSearchInput" class="form-control" placeholder="Search designations, roles, sources..." autocomplete="off">
                    </div>
                </div>
                <div class="col-12 col-md-6 col-lg-7 col-xl-7">
                    <div class="d-flex align-items-center justify-content-md-end gap-2 flex-wrap">
                        <span class="fs-xs text-uppercase fw-bold text-muted me-1 d-none d-sm-inline">Filter:</span>
                        <button type="button" class="btn btn-sm designation-filter-btn active" data-desig-filter="all">
                            All <span class="badge ms-1 rounded-pill"><?= (int)($total_designations ?? 0) ?></span>
                        </button>
                        <button type="button" class="btn btn-sm designation-filter-btn" data-desig-filter="active">
                            <i class="fas fa-check-circle me-1 text-success"></i>Active <span class="badge ms-1 rounded-pill"><?= (int)($active_designations_count ?? 0) ?></span>
                        </button>
                        <button type="button" class="btn btn-sm designation-filter-btn" data-desig-filter="inactive">
                            <i class="fas fa-ban me-1 text-secondary"></i>Inactive <span class="badge ms-1 rounded-pill"><?= (int)(($total_designations ?? 0) - ($active_designations_count ?? 0)) ?></span>
                        </button>
                        <select id="designationRoleFilter" class="form-select form-select-sm role-select-filter ms-1">
                            <option value="all">All Roles</option>
                            <option value="staff">Staff</option>
                            <option value="teacher">Teacher</option>
                            <option value="hod">HOD</option>
                            <option value="coordinator">Coordinator</option>
                            <option value="accountant">Accountant</option>
                            <option value="operator">Operator</option>
                            <option value="admin">Admin</option>
                            <option value="principal">Principal</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>
        <?php
        $designationFilterControls = ob_get_clean();
        renderResponsiveFilterDrawer([
            'id' => 'designationFilterDrawer',
            'title' => 'Filter designations',
            'content' => $designationFilterControls,
        ]);
        ?>

        <!-- Designation Master Data Table -->
        <div class="designation-table-card rounded-4 border shadow-sm bg-white overflow-hidden" id="designationTableWrap">
            <div class="table-responsive">
                <table class="table designation-table align-middle">
                    <thead>
                        <tr>
                            <th style="min-width: 220px;">Designation Title</th>
                            <th style="min-width: 170px;">Recommended Role</th>
                            <th class="text-center" style="width: 140px;">Staff Usage</th>
                            <th style="width: 130px;">Origin Source</th>
                            <th class="text-center" style="width: 110px;">Status</th>
                            <th class="text-end" style="width: 130px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="designationTableBody">
                        <?php if (empty($designations)): ?>
                            <tr class="designation-empty-row">
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="fas fa-id-badge fs-1 text-slate-300 d-block mb-3"></i>
                                    <div class="fw-bold text-slate-700 fs-5 mb-1">No designations registered yet</div>
                                    <div class="small text-muted">Add a designation title or import staff to seed your institution's catalog.</div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($designations as $d):
                                $dId = (int)$d['id'];
                                $dName = (string)$d['name'];
                                $dNorm = (string)$d['normalized_name'];
                                $recRole = !empty($d['recommended_role']) ? (string)$d['recommended_role'] : '';
                                $staffCount = (int)($d['staff_count'] ?? 0);
                                $isActive = (int)($d['is_active'] ?? 0) === 1;
                                $source = (string)($d['source'] ?? 'manual');
                                $searchPayload = strtolower($dName . ' ' . $dNorm . ' ' . $recRole . ' ' . $source);
                            ?>
                                <tr class="designation-row"
                                    data-desig-id="<?= $dId ?>"
                                    data-desig-name="<?= htmlspecialchars($dName, ENT_QUOTES, 'UTF-8') ?>"
                                    data-desig-role="<?= htmlspecialchars($recRole, ENT_QUOTES, 'UTF-8') ?>"
                                    data-desig-active="<?= $isActive ? '1' : '0' ?>"
                                    data-desig-count="<?= $staffCount ?>"
                                    data-desig-search="<?= htmlspecialchars($searchPayload, ENT_QUOTES, 'UTF-8') ?>">
                                    <td class="designation-title-cell">
                                        <div class="fw-bold text-slate-900 designation-title-text"><?= htmlspecialchars($dName) ?></div>
                                    </td>
                                    <td class="designation-role-cell">
                                        <?php if ($recRole !== ''): ?>
                                            <span class="badge-role-pill badge-role-assigned">
                                                <i class="fas fa-user-shield me-1"></i><?= htmlspecialchars(ucfirst($recRole)) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-role-pill badge-role-default">
                                                <i class="fas fa-user-tag me-1"></i>Staff (Default)
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center designation-staff-cell">
                                        <?php if ($staffCount > 0): ?>
                                            <button type="button"
                                                    class="badge-staff-pill badge-staff-clickable"
                                                    data-desig-action="view-staff"
                                                    data-designation-id="<?= (int)$dId ?>"
                                                    data-designation-name="<?= htmlspecialchars($dName, ENT_QUOTES, 'UTF-8') ?>"
                                                    title="View staff assigned to <?= htmlspecialchars($dName, ENT_QUOTES, 'UTF-8') ?>">
                                                <?= $staffCount ?> <?= $staffCount === 1 ? 'member' : 'members' ?>
                                                <i class="fas fa-external-link-alt ms-1 fs-xxs opacity-75"></i>
                                            </button>
                                        <?php else: ?>
                                            <span class="badge-staff-pill badge-staff-disabled opacity-50"
                                                  data-designation-id="<?= (int)$dId ?>"
                                                  data-designation-name="<?= htmlspecialchars($dName, ENT_QUOTES, 'UTF-8') ?>">
                                                0 members
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="designation-source-cell">
                                        <?php if ($source === 'system'): ?>
                                            <span class="badge-source-pill badge-source-system"><i class="fas fa-lock me-1"></i>System</span>
                                        <?php elseif ($source === 'imported'): ?>
                                            <span class="badge-source-pill badge-source-imported"><i class="fas fa-file-import me-1"></i>Imported</span>
                                        <?php else: ?>
                                            <span class="badge-source-pill badge-source-manual"><i class="fas fa-user-check me-1"></i>Manual</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center designation-status-cell">
                                        <?php if ($isActive): ?>
                                            <span class="badge-status-pill badge-status-active">
                                                <i class="fas fa-check-circle me-1"></i>Active
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-status-pill badge-status-inactive">
                                                <i class="fas fa-minus-circle me-1"></i>Inactive
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end designation-actions-cell">
                                        <div class="d-inline-flex align-items-center gap-1.5">
                                            <button type="button" class="btn-desig-action" data-desig-action="edit" data-id="<?= $dId ?>" title="Edit Designation" aria-label="Edit Designation">
                                                <i class="fas fa-pen"></i>
                                            </button>
                                            <button type="button" class="btn-desig-action <?= $isActive ? 'btn-desig-toggle-active' : 'btn-desig-toggle-inactive' ?>" data-desig-action="toggle-status" data-id="<?= $dId ?>" data-active="<?= $isActive ? '0' : '1' ?>" title="<?= $isActive ? 'Deactivate Designation' : 'Activate Designation' ?>" aria-label="<?= $isActive ? 'Deactivate Designation' : 'Activate Designation' ?>">
                                                <i class="fas <?= $isActive ? 'fa-toggle-on text-success' : 'fa-toggle-off text-muted' ?>"></i>
                                            </button>
                                            <button type="button" class="btn-desig-action btn-desig-delete" data-desig-action="delete" data-id="<?= $dId ?>" data-name="<?= htmlspecialchars($dName, ENT_QUOTES, 'UTF-8') ?>" data-count="<?= $staffCount ?>" title="Delete Designation" aria-label="Delete Designation">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Designation Empty Search / Filter State -->
        <div id="designationEmptyFilterState" class="role-empty-container d-none my-4">
            <div class="role-empty-card p-5 text-center">
                <div class="role-empty-icon-wrap mb-3 mx-auto" style="background: rgba(79, 70, 229, 0.08); color: #4f46e5;">
                    <i class="fas fa-search"></i>
                </div>
                <h4 class="fw-bold text-slate-800 mb-2">No Matching Designations Found</h4>
                <p class="text-muted small mb-4 mx-auto" style="max-width: 480px;">
                    No designations matched your search query or filter criteria. Try adjusting the keywords or resetting the filters.
                </p>
                <div class="d-flex align-items-center justify-content-center gap-2">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" id="designationResetFilterBtn">
                        Reset Filters
                    </button>
                    <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addDesignationModal">
                        <i class="fas fa-plus me-1"></i> Add Designation
                    </button>
                </div>
            </div>
        </div>
    </div>
    <!-- ── END TAB 2 ─────────────────────────────────────────── -->
</div>
