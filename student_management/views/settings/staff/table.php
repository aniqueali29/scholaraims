<?php
/**
 * ScholarAIMS - Staff Management Table Partial
 */
if (!defined('CSP_NONCE')) exit;

$roleMap = [
    'super_admin' => ['bg' => '#FDF4FF', 'text' => '#A21CAF', 'label' => 'Super Admin'],
    'admin'             => ['bg' => '#E0F2FE', 'text' => '#0369A1', 'label' => 'Admin'],
    'teacher'           => ['bg' => '#ECFDF5', 'text' => '#059669', 'label' => 'Teacher'],
    'accountant'        => ['bg' => '#FFFBEB', 'text' => '#D97706', 'label' => 'Accountant'],
    'operator'          => ['bg' => '#F4F4F5', 'text' => '#52525B', 'label' => 'Operator'],
    'staff'             => ['bg' => '#F0F9FF', 'text' => '#0369A1', 'label' => 'Staff'],
    'hod'               => ['bg' => '#F5F3FF', 'text' => '#7C3AED', 'label' => 'HOD'],
    'coordinator'       => ['bg' => '#EFF6FF', 'text' => '#2563EB', 'label' => 'Coordinator']
];

$page = $overview['current_page'];
$limit = $overview['limit'];
$totalRecords = $overview['total_records'];
$totalPages = $overview['total_pages'];
$offset = ($page - 1) * $limit;
$sortBy = $filters['sort'];
$sortOrder = $filters['order'];
$staffTableInstitutionId = (int)($institution_id ?? ($_SESSION['institution_id'] ?? 0));
$staffHandoverBase = getAppBaseUrl() . 'print-staff-access-handover?id=';
$paginationPages = array_values(array_unique(array_filter([
    1,
    $page - 2,
    $page - 1,
    $page,
    $page + 1,
    $page + 2,
    $totalPages,
], static fn(int $paginationPage): bool => $paginationPage >= 1 && $paginationPage <= $totalPages)));
sort($paginationPages);

if (!function_exists('getStaffSortAttrs')) {
    function getStaffSortAttrs($col, $page, $filters) {
        $newOrder = ($filters['sort'] == $col && $filters['order'] == 'ASC') ? 'DESC' : 'ASC';
        return sprintf(
            'data-staff-action="sort" data-page="%d" data-role="%s" data-dept="%s" data-designation="%s" data-status="%s" data-search="%s" data-sort="%s" data-order="%s"',
            (int)$page,
            htmlspecialchars((string)($filters['role'] ?? ''), ENT_QUOTES, 'UTF-8'),
            htmlspecialchars((string)($filters['dept'] ?? ''), ENT_QUOTES, 'UTF-8'),
            htmlspecialchars((string)($filters['designation'] ?? ''), ENT_QUOTES, 'UTF-8'),
            htmlspecialchars((string)($filters['status'] ?? 'active'), ENT_QUOTES, 'UTF-8'),
            htmlspecialchars((string)($filters['search'] ?? ''), ENT_QUOTES, 'UTF-8'),
            htmlspecialchars((string)$col, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars((string)$newOrder, ENT_QUOTES, 'UTF-8')
        );
    }
}

if (!function_exists('getStaffSortIcon')) {
    function getStaffSortIcon($col, $sortBy, $sortOrder) {
        if ($sortBy != $col) return '<i class="fas fa-sort text-slate-300 ms-1 staff-sort-icon"></i>';
        return $sortOrder == 'ASC' ? '<i class="fas fa-sort-up text-primary ms-1"></i>' : '<i class="fas fa-sort-down text-primary ms-1"></i>';
    }
}
?>

<!-- Main Table Card -->
<div class="custom-table-card mt-4">
    <?php if ($totalRecords == 0): ?>
        <div class="p-5 text-center text-muted">
            <div class="mb-3 text-slate-200"><i class="ti ti-users fs-10 staff-empty-icon"></i></div>
            <h5 class="fw-bold text-slate-800">No Staff Members Found</h5>
        </div>
    <?php else: ?>
        <div class="table-responsive d-none d-md-block staff-desktop-table">
            <table class="table align-middle mb-0" id="staffTable">
                <thead>
                    <tr>
                        <th class="ps-3 staff-sortable" <?= getStaffSortAttrs('u.name', $page, $filters) ?>>Staff Member <?= getStaffSortIcon('u.name', $sortBy, $sortOrder) ?></th>
                        <th class="staff-sortable" <?= getStaffSortAttrs('u.role', $page, $filters) ?>>Role &amp; Access <?= getStaffSortIcon('u.role', $sortBy, $sortOrder) ?></th>
                        <th>Department</th>
                        <th class="staff-sortable" <?= getStaffSortAttrs('d.name', $page, $filters) ?>>Academic Program <?= getStaffSortIcon('d.name', $sortBy, $sortOrder) ?></th>
                        <th class="staff-technologies-heading">Technologies</th>
                        <th class="staff-sortable" <?= getStaffSortAttrs('u.designation', $page, $filters) ?>>Designation <?= getStaffSortIcon('u.designation', $sortBy, $sortOrder) ?></th>
                        <th>Contact</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="border-0">
                    <?php foreach ($staff_members as $staff):
                        $rawDesig = trim((string)($staff['designation'] ?? ''));
                        $rawEmp   = trim((string)($staff['employment_type'] ?? ''));
                        $targetRole = strtolower(trim((string)($staff['role'] ?? '')));
                        $lockLevel = strtolower(trim((string)($staff['profile_lock_level'] ?? 'none')));
                        $canManageRow = StaffService::canManageProfile((string)($currentStaffActorRole ?? ''), $targetRole, $lockLevel);
                        $desigText = !empty($rawDesig) ? $rawDesig : (!empty($staff['role']) ? ucfirst(str_replace('_', ' ', $staff['role'])) : 'Faculty Member');
                        $empText   = !empty($rawEmp) ? ucfirst(str_replace('_', '-', $rawEmp)) : 'Full-time';
                    ?>
                        <tr class="staff-row">
                            <td class="ps-3 py-3">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="staff-avatar-circle shadow-sm">
                                        <div class="staff-photo-wrapper bg-slate-50 border rounded-circle d-flex align-items-center justify-content-center overflow-hidden">
                                            <?php 
                                                $appBase = function_exists('getAppBaseUrl') ? getAppBaseUrl() : '/scholaraims/';
                                                $foundPhoto = false;
                                                $photoSrc = "";

                                                if (!empty($staff['profile_photo']) && !in_array(strtolower($staff['profile_photo']), ['staff', 'default', 'none', 'user-placeholder.png'], true)) {
                                                    $staffPhotoName = basename((string)$staff['profile_photo']);
                                                    $avatarAbs = __DIR__ . '/../../../../uploads/avatars/' . $staffPhotoName;
                                                    $legacyAbs = __DIR__ . '/../../../../uploads/' . $staffPhotoName;
                                                    if (file_exists($avatarAbs) || file_exists($legacyAbs)) {
                                                        $v = file_exists($avatarAbs) ? filemtime($avatarAbs) : filemtime($legacyAbs);
                                                        $photoSrc = $appBase . "api/view_avatar.php?user_id=" . (int)$staff['id'] . "&v=" . rawurlencode((string)$v);
                                                        $foundPhoto = true;
                                                    }
                                                } 
                                                
                                                if (!$foundPhoto && !empty($staff['email'])) {
                                                    $email_hash = md5($staff['email']);
                                                    $avatar_dir_abs = __DIR__ . '/../../../../uploads/avatars/';
                                                    $exts = ['jpg', 'jpeg', 'png', 'webp'];
                                                    foreach ($exts as $ext) {
                                                        $local_file = $avatar_dir_abs . $email_hash . '.' . $ext;
                                                        if (file_exists($local_file)) {
                                                            $v = filemtime($local_file);
                                                            $photoSrc = $appBase . "api/view_avatar.php?user_id=" . (int)$staff['id'] . "&v=" . rawurlencode((string)$v);
                                                            $foundPhoto = true;
                                                            break;
                                                        }
                                                    }
                                                }

                                                if ($foundPhoto): 
                                            ?>
                                                <img src="<?= $photoSrc ?>" alt="<?= htmlspecialchars($staff['name']) ?>" class="staff-photo-img" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                                            <?php endif; ?>
                                            <?php 
                                                $initials = strtoupper(substr($staff['name'] ?? 'U', 0, 1));
                                                $colors = ['#EEF2FF', '#FEF2F2', '#ECFDF5', '#FFFBEB'];
                                                $bgIdx = ((int)$staff['id'] % count($colors));
                                            ?>
                                            <div class="staff-initials staff-initials-bg-<?= (int)$bgIdx ?>" <?= $foundPhoto ? 'style="display:none;"' : '' ?>>
                                                <?= htmlspecialchars($initials) ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="staff-cell-min">
                                        <div class="fw-bold text-slate-900 text-truncate staff-name"><?= htmlspecialchars($staff['name']) ?></div>
                                        <div class="small fw-600 text-slate-600 text-truncate staff-primary-title" title="Official Job Title"><i class="ti ti-briefcase me-1 text-slate-400" style="font-size:0.75rem;"></i><?= htmlspecialchars($desigText) ?></div>
                                        <div class="text-slate-400 small text-truncate"><?= htmlspecialchars($staff['email']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php 
                                    $r_slug = strtolower(trim($staff['role'] ?? ''));
                                    if (!empty($r_slug) && isset($roleMap[$r_slug])) {
                                        $style = $roleMap[$r_slug];
                                        $roleClass = 'staff-role-' . str_replace('_', '-', $r_slug);
                                    } else {
                                        $style = [
                                            'bg' => '#F1F5F9', 
                                            'text' => '#475569', 
                                            'label' => !empty($r_slug) ? ucfirst(str_replace('_', ' ', $r_slug)) : 'No Role'
                                        ];
                                        $roleClass = 'staff-role-default';
                                    }

                                    $curStatus = strtolower(trim((string)($staff['staff_status'] ?? 'active')));
                                    if ($curStatus === 'inactive') {
                                        $statusBadgeClass = 'badge bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                                        $statusLabel = 'Inactive';
                                    } elseif ($curStatus === 'left') {
                                        $statusBadgeClass = 'badge bg-secondary-subtle text-secondary border border-secondary-subtle';
                                        $statusLabel = 'Left';
                                    } else {
                                        $statusBadgeClass = 'badge bg-success-subtle text-success border border-success-subtle';
                                        $statusLabel = 'Active';
                                    }
                                ?>
                                <div class="d-flex flex-column gap-1 align-items-start">
                                    <span class="badge-role staff-role-badge <?= htmlspecialchars($roleClass) ?>">
                                        <?= htmlspecialchars($style['label']) ?>
                                    </span>
                                    <span class="<?= $statusBadgeClass ?>" style="font-size:0.7rem; padding: 2px 6px; font-weight:600; border-radius: 4px;">
                                        <?= htmlspecialchars($statusLabel) ?>
                                    </span>
                                    <?php if ($lockLevel !== 'none'): ?>
                                        <span class="badge bg-light text-secondary border" title="<?= htmlspecialchars((string)($staff['profile_lock_reason'] ?? 'Protected profile'), ENT_QUOTES, 'UTF-8') ?>" style="font-size:0.7rem;">
                                            <i class="ti ti-lock me-1"></i><?= $lockLevel === 'super_admin' ? 'Super Admin Lock' : 'Admin Lock' ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="fw-600 text-slate-700 staff-department"><?= htmlspecialchars($staff['organizational_department_name'] ?? 'Unassigned') ?></div>
                            </td>
                            <td>
                                <div class="fw-600 text-slate-700 staff-academic-program"><?= htmlspecialchars($staff['department_name'] ?? 'None') ?></div>
                            </td>
                            <td class="staff-technologies-cell">
                                <div class="staff-technologies-list">
                                <?php 
                                    if (empty($staff['technology_names'])) {
                                        echo '<span class="text-slate-400 small">None</span>';
                                    } else {
                                        $techs = explode(', ', $staff['technology_names']);
                                        foreach ($techs as $t_name) {
                                            echo '<span class="badge bg-light text-primary border me-1 mb-1 staff-tech-badge">' . htmlspecialchars($t_name) . '</span>';
                                        }
                                    }
                                ?>
                                </div>
                            </td>
                            <td>
                                <div class="small fw-700 text-slate-700 text-uppercase staff-designation"><?= htmlspecialchars($desigText) ?></div>
                                <div class="text-slate-400 staff-employment" style="font-size:0.75rem;"><?= htmlspecialchars($empText) ?></div>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="p-1.5 bg-light rounded-circle"><i class="ti ti-phone text-slate-400 staff-phone-icon"></i></div>
                                    <?php $rawPhone = trim((string)($staff['phone'] ?? '')); ?>
                                    <span class="small fw-500 <?= (!empty($rawPhone) && $rawPhone !== '---') ? 'text-slate-600' : 'text-slate-400' ?>"><?= (!empty($rawPhone) && $rawPhone !== '---') ? htmlspecialchars($rawPhone) : 'Not Set' ?></span>
                                </div>
                            </td>
                            <td class="text-end pe-4">
                                <?php if (!$canManageRow): ?>
                                    <span class="badge bg-light text-secondary border" title="This profile is above your role or protected by a higher authority."><i class="ti ti-lock me-1"></i>Protected</span>
                                <?php else: ?>
                                <div class="dropdown">
                                    <button class="btn btn-light btn-sm rounded-circle shadow-none action-btn" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-auto-close="outside" aria-expanded="false" style="width:24px;height:24px;min-width:24px;min-height:24px;padding:0;display:inline-flex;align-items:center;justify-content:center;">
                                        <i class="fas fa-ellipsis-v" style="font-size:11px;"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg p-2 staff-dropdown">
                                        <?php if (($currentStaffActorRole ?? '') === 'super_admin' && (int)$staff['id'] !== (int)($_SESSION['user_id'] ?? 0)): ?>
                                            <li><button type="button" class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" data-staff-action="impersonate" data-id="<?= (int)$staff['id'] ?>"><i class="ti ti-user-secret text-primary fs-5"></i>Login as User</button></li>
                                            <li><hr class="dropdown-divider opacity-50"></li>
                                        <?php endif; ?>
                                        <?php if ($targetRole !== 'admin'): ?>
                                            <li><button type="button" class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" data-staff-action="load-profile" data-id="<?= (int)$staff['id'] ?>" data-profile-token="<?= htmlspecialchars(StaffService::getStaffProfileToken((int)$staff['id'], $staffTableInstitutionId), ENT_QUOTES, 'UTF-8') ?>"><i class="ti ti-user-circle text-primary fs-5"></i>View HR Dossier</button></li>
                                        <?php endif; ?>
                                        <?php if ($curStatus === 'active' && empty($staff['blocked'])): ?>
                                            <li><a class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" href="<?= htmlspecialchars($staffHandoverBase . (int)$staff['id'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer"><i class="ti ti-file-text text-primary fs-5"></i>Access Handover Form</a></li>
                                        <?php endif; ?>
                                        <li><button type="button" class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" data-staff-action="edit-staff" data-id="<?= (int)$staff['id'] ?>"><i class="ti ti-edit text-primary fs-5"></i>Edit Profile</button></li>
                                        <li><button type="button" class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" data-staff-action="manage-access" data-id="<?= (int)$staff['id'] ?>"><i class="ti ti-shield-lock text-primary fs-5"></i>Module Permissions</button></li>
                                        <?php if (StaffService::roleRank((string)($currentStaffActorRole ?? '')) >= 2): ?>
                                            <li><button type="button" class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" data-staff-action="profile-lock" data-id="<?= (int)$staff['id'] ?>" data-name="<?= htmlspecialchars((string)$staff['name'], ENT_QUOTES, 'UTF-8') ?>" data-lock-level="<?= htmlspecialchars($lockLevel, ENT_QUOTES, 'UTF-8') ?>"><i class="ti ti-lock-cog text-primary fs-5"></i><?= $lockLevel === 'none' ? 'Protect Profile' : 'Change Protection' ?></button></li>
                                        <?php endif; ?>
                                        <li><hr class="dropdown-divider opacity-50"></li>
                                        <li><button type="button" class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" data-staff-action="reset-password" data-id="<?= (int)$staff['id'] ?>"><i class="ti ti-key text-warning fs-5"></i>Reset Password</button></li>
                                        <li><hr class="dropdown-divider opacity-50"></li>
                                        <li class="dropdown-submenu position-relative">
                                            <button type="button" class="dropdown-item py-2 rounded-3 d-flex align-items-center justify-content-between gap-2 staff-submenu-toggle" data-staff-action="toggle-status-submenu" aria-expanded="false">
                                                <span class="d-flex align-items-center gap-2"><i class="ti ti-user-cog text-primary fs-5"></i>Change Status</span>
                                                <i class="ti ti-chevron-left fs-6 text-muted staff-submenu-arrow"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-submenu-menu border-0 shadow-lg p-2 staff-dropdown">
                                                <li>
                                                    <button type="button" class="dropdown-item py-2 rounded-2 d-flex align-items-center justify-content-between gap-2 <?= $curStatus === 'active' ? 'disabled text-muted bg-light' : '' ?>"
                                                        data-staff-action="change-status"
                                                        data-id="<?= (int)$staff['id'] ?>"
                                                        data-name="<?= htmlspecialchars((string)$staff['name'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-status="active"
                                                        data-current-status="<?= htmlspecialchars($curStatus, ENT_QUOTES, 'UTF-8') ?>"
                                                        <?= $curStatus === 'active' ? 'disabled aria-disabled="true"' : '' ?>>
                                                        <span class="d-flex align-items-center gap-2"><i class="ti ti-user-check text-success fs-5"></i>Mark Active</span>
                                                        <?php if ($curStatus === 'active'): ?><span class="badge bg-success-subtle text-success border border-success-subtle py-0 px-1" style="font-size:0.65rem;">Current</span><?php endif; ?>
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item py-2 rounded-2 d-flex align-items-center justify-content-between gap-2 <?= $curStatus === 'inactive' ? 'disabled text-muted bg-light' : '' ?>"
                                                        data-staff-action="change-status"
                                                        data-id="<?= (int)$staff['id'] ?>"
                                                        data-name="<?= htmlspecialchars((string)$staff['name'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-status="inactive"
                                                        data-current-status="<?= htmlspecialchars($curStatus, ENT_QUOTES, 'UTF-8') ?>"
                                                        <?= $curStatus === 'inactive' ? 'disabled aria-disabled="true"' : '' ?>>
                                                        <span class="d-flex align-items-center gap-2"><i class="ti ti-user-pause text-warning fs-5"></i>Mark Inactive</span>
                                                        <?php if ($curStatus === 'inactive'): ?><span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle py-0 px-1" style="font-size:0.65rem;">Current</span><?php endif; ?>
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item py-2 rounded-2 d-flex align-items-center justify-content-between gap-2 <?= $curStatus === 'left' ? 'disabled text-muted bg-light' : '' ?>"
                                                        data-staff-action="change-status"
                                                        data-id="<?= (int)$staff['id'] ?>"
                                                        data-name="<?= htmlspecialchars((string)$staff['name'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-status="left"
                                                        data-current-status="<?= htmlspecialchars($curStatus, ENT_QUOTES, 'UTF-8') ?>"
                                                        <?= $curStatus === 'left' ? 'disabled aria-disabled="true"' : '' ?>>
                                                        <span class="d-flex align-items-center gap-2"><i class="ti ti-user-x text-secondary fs-5"></i>Mark Left</span>
                                                        <?php if ($curStatus === 'left'): ?><span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle py-0 px-1" style="font-size:0.65rem;">Current</span><?php endif; ?>
                                                    </button>
                                                </li>
                                            </ul>
                                        </li>
                                        <?php if ($curStatus !== 'active' && $targetRole !== 'admin'): ?>
                                            <li><hr class="dropdown-divider opacity-50"></li>
                                            <li><button type="button" class="dropdown-item text-danger py-2 rounded-3 d-flex align-items-center gap-2" data-staff-action="delete-staff" data-id="<?= (int)$staff['id'] ?>" data-name="<?= htmlspecialchars((string)$staff['name'], ENT_QUOTES, 'UTF-8') ?>"><i class="ti ti-trash fs-5"></i>Delete Staff</button></li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="staff-mobile-list d-md-none" aria-label="Staff members">
            <?php foreach ($staff_members as $staff):
                $mobileRoleSlug = strtolower(trim((string)($staff['role'] ?? '')));
                $mobileRoleLabel = $roleMap[$mobileRoleSlug]['label'] ?? ucfirst(str_replace('_', ' ', $mobileRoleSlug ?: 'staff'));
                $mobileStatus = strtolower(trim((string)($staff['staff_status'] ?? 'active')));
                $mobileStatusLabel = $mobileStatus === 'left' ? 'Left' : ($mobileStatus === 'inactive' ? 'Inactive' : 'Active');
                $mobileStatusClass = $mobileStatus === 'left' ? 'is-left' : ($mobileStatus === 'inactive' ? 'is-inactive' : 'is-active');
                $mobileDesignation = trim((string)($staff['designation'] ?? '')) ?: $mobileRoleLabel;
                $mobileDepartment = trim((string)($staff['organizational_department_name'] ?? '')) ?: 'Unassigned';
                $mobileProgram = trim((string)($staff['department_name'] ?? ''));
                $mobileTechs = array_values(array_filter(array_map('trim', explode(',', (string)($staff['technology_names'] ?? '')))));
                $mobileCanManage = StaffService::canManageProfile((string)($currentStaffActorRole ?? ''), $mobileRoleSlug, (string)($staff['profile_lock_level'] ?? 'none'));
                $mobileInitial = strtoupper(substr(trim((string)($staff['name'] ?? 'U')), 0, 1));
                $mobilePhone = trim((string)($staff['phone'] ?? ''));
                $mobileProfileToken = StaffService::getStaffProfileToken((int)$staff['id'], $staffTableInstitutionId);
            ?>
                <article class="staff-mobile-card">
                    <header class="staff-mobile-card-head">
                        <div class="staff-mobile-avatar" aria-hidden="true"><?= htmlspecialchars($mobileInitial) ?></div>
                        <div class="staff-mobile-identity">
                            <h3><?= htmlspecialchars((string)$staff['name']) ?></h3>
                            <div><?= htmlspecialchars((string)($staff['email'] ?? '')) ?></div>
                        </div>
                        <span class="staff-mobile-status <?= $mobileStatusClass ?>"><?= htmlspecialchars($mobileStatusLabel) ?></span>
                        <?php if ($mobileCanManage): ?>
                            <div class="dropdown staff-mobile-more">
                                <button class="btn action-btn" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" aria-label="More actions for <?= htmlspecialchars((string)$staff['name'], ENT_QUOTES, 'UTF-8') ?>">
                                    <i class="ti ti-dots-vertical"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg p-2 staff-dropdown">
                                    <?php if ($mobileRoleSlug !== 'admin'): ?>
                                        <li><button type="button" class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" data-staff-action="load-profile" data-id="<?= (int)$staff['id'] ?>" data-profile-token="<?= htmlspecialchars($mobileProfileToken, ENT_QUOTES, 'UTF-8') ?>"><i class="ti ti-user-circle text-primary fs-5"></i>View HR Dossier</button></li>
                                    <?php endif; ?>
                                    <?php if ($mobileStatus === 'active' && empty($staff['blocked'])): ?>
                                        <li><a class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" href="<?= htmlspecialchars($staffHandoverBase . (int)$staff['id'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer"><i class="ti ti-file-text text-primary fs-5"></i>Access Handover Form</a></li>
                                    <?php endif; ?>
                                    <li><button type="button" class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" data-staff-action="reset-password" data-id="<?= (int)$staff['id'] ?>"><i class="ti ti-key text-warning fs-5"></i>Reset Password</button></li>
                                    <?php if (StaffService::roleRank((string)($currentStaffActorRole ?? '')) >= 2): ?>
                                        <li><button type="button" class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" data-staff-action="profile-lock" data-id="<?= (int)$staff['id'] ?>" data-name="<?= htmlspecialchars((string)$staff['name'], ENT_QUOTES, 'UTF-8') ?>" data-lock-level="<?= htmlspecialchars((string)($staff['profile_lock_level'] ?? 'none'), ENT_QUOTES, 'UTF-8') ?>"><i class="ti ti-lock-cog text-primary fs-5"></i>Profile Protection</button></li>
                                    <?php endif; ?>
                                    <?php if ($mobileStatus !== 'active' && $mobileRoleSlug !== 'admin'): ?>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><button type="button" class="dropdown-item text-danger py-2 rounded-3 d-flex align-items-center gap-2" data-staff-action="delete-staff" data-id="<?= (int)$staff['id'] ?>" data-name="<?= htmlspecialchars((string)$staff['name'], ENT_QUOTES, 'UTF-8') ?>"><i class="ti ti-trash fs-5"></i>Delete Staff</button></li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </header>

                    <div class="staff-mobile-card-grid">
                        <div><span>Role</span><strong><?= htmlspecialchars($mobileRoleLabel) ?></strong></div>
                        <div><span>Designation</span><strong><?= htmlspecialchars($mobileDesignation) ?></strong></div>
                        <div><span>Department</span><strong><?= htmlspecialchars($mobileDepartment) ?></strong></div>
                        <div><span>Academic Program</span><strong><?= htmlspecialchars($mobileProgram !== '' ? $mobileProgram : 'None') ?></strong></div>
                    </div>

                    <?php if ($mobileTechs): ?>
                        <div class="staff-mobile-techs" aria-label="Technology assignments">
                            <?php foreach ($mobileTechs as $technology): ?><span><?= htmlspecialchars($technology) ?></span><?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="staff-mobile-contact">
                        <i class="ti ti-phone"></i><span><?= htmlspecialchars($mobilePhone !== '' && $mobilePhone !== '---' ? $mobilePhone : 'Phone not set') ?></span>
                    </div>

                    <footer class="staff-mobile-card-actions">
                        <?php if ($mobileCanManage): ?>
                            <button type="button" class="btn" data-staff-action="edit-staff" data-id="<?= (int)$staff['id'] ?>"><i class="ti ti-edit"></i>Edit Profile</button>
                            <button type="button" class="btn" data-staff-action="manage-access" data-id="<?= (int)$staff['id'] ?>"><i class="ti ti-shield-lock"></i>Permissions</button>
                        <?php else: ?>
                            <span class="staff-mobile-protected"><i class="ti ti-lock"></i>Protected profile</span>
                        <?php endif; ?>
                    </footer>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="staff-pagination-wrap d-flex flex-column flex-md-row align-items-center justify-content-between gap-3">
            <label class="staff-page-size" for="staffLimitFilter">
                <span>Show</span>
                <select id="staffLimitFilter" aria-label="Staff members per page">
                    <option value="12" <?= $limit === 12 ? 'selected' : '' ?>>12</option>
                    <option value="24" <?= $limit === 24 ? 'selected' : '' ?>>24</option>
                    <option value="48" <?= $limit === 48 ? 'selected' : '' ?>>48</option>
                    <option value="96" <?= $limit === 96 ? 'selected' : '' ?>>96</option>
                </select>
                <span>per page</span>
            </label>
            <nav class="staff-pagination-nav" aria-label="Staff pagination">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <button type="button" class="page-link" data-staff-action="load-page" data-page="<?= max(1, $page - 1) ?>" aria-label="Previous page"><i class="fas fa-chevron-left"></i></button>
                        </li>
                        <?php $previousPaginationPage = 0; ?>
                        <?php foreach ($paginationPages as $paginationPage): ?>
                            <?php if ($previousPaginationPage > 0 && $paginationPage > $previousPaginationPage + 1): ?>
                                <li class="page-item disabled staff-pagination-gap"><span class="page-link">&hellip;</span></li>
                            <?php endif; ?>
                            <li class="page-item <?= $paginationPage === $page ? 'active' : '' ?>">
                                <button type="button" class="page-link" data-staff-action="load-page" data-page="<?= (int)$paginationPage ?>"><?= (int)$paginationPage ?></button>
                            </li>
                            <?php $previousPaginationPage = $paginationPage; ?>
                        <?php endforeach; ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <button type="button" class="page-link" data-staff-action="load-page" data-page="<?= min($totalPages, $page + 1) ?>" aria-label="Next page"><i class="fas fa-chevron-right"></i></button>
                        </li>
                    </ul>
            </nav>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Floating Add Staff Button (FAB) -->
<button class="floating-add-btn sa-mobile-fab" data-staff-action="open-add" title="Onboard Personnel">
    <i class="ti ti-plus"></i>
</button>
