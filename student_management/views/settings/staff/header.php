<?php
/**
 * ScholarAIMS - Staff Management Header Partial
 */
if (!defined('CSP_NONCE')) exit;
require_once __DIR__ . '/../../layout/page_header.php';
require_once __DIR__ . '/../../layout/responsive_filter_drawer.php';
$staff_departments = $staff_departments ?? [];

$currentStaffStatus = strtolower(trim((string)($filters['status'] ?? ($_GET['status'] ?? 'active'))));
if (!in_array($currentStaffStatus, ['active', 'all', 'inactive', 'left'], true)) {
    $currentStaffStatus = 'active';
}
$staffFilterCountLabel = static fn($label, $count) => $label . ' (' . (int)$count . ')';
$statusCounts = $filter_counts['status'] ?? [];
$roleCounts = $filter_counts['role'] ?? [];
$deptCounts = $filter_counts['dept'] ?? [];
$staffDepartmentCounts = $filter_counts['staff_department'] ?? [];
$techCounts = $filter_counts['tech'] ?? [];
$designationCounts = $filter_counts['designation'] ?? [];
// Include historical assignments in filters only. Never offer them in the edit form.
$filterRoles = $dynamic_roles;
foreach ($roleCounts as $slug => $count) {
    if ($slug !== 'all') {
        $filterRoles[$slug] ??= ucwords(str_replace('_', ' ', $slug));
    }
}
unset($filterRoles['super_admin'], $filterRoles['owner'], $filterRoles['student']);
if (empty($includeAdministrators)) {
    unset($filterRoles['admin']);
}
$filterTitles = [];
$cleanTitle = static fn(string $name): string => trim(preg_replace('/\s+/', ' ', $name));
foreach ($designation_master_list as $dm) {
    $title = $cleanTitle($dm['name'] ?? '');
    if ($title !== '') {
        $filterTitles['title:' . strtolower($title)] = $title;
    }
}
foreach ($designationCounts as $key => $count) {
    if (str_starts_with((string)$key, 'title:') && $key !== 'title:') {
        $filterTitles[$key] ??= ucwords(substr($key, 6));
    }
}
natcasesort($filterTitles);
$selectedTitle = 'title:' . strtolower($cleanTitle($filters['designation'] ?? ''));
$activeStaffFilterCount = (int)($currentStaffStatus !== 'active')
    + (int)(trim((string)($filters['role'] ?? '')) !== '')
    + (int)((int)($filters['staff_department'] ?? 0) !== 0)
    + (int)(trim((string)($filters['dept'] ?? '')) !== '')
    + (int)(trim((string)($filters['designation'] ?? '')) !== '')
    + (int)(trim((string)($filters['search'] ?? '')) !== '');

ob_start();
?>
<div class="header-right-side sa-filter-drawer-fields">
    <select id="staffStatusFilter" aria-label="Staff status" class="pro-filter-select shadow-none staff-status-filter" data-current-status="<?= htmlspecialchars($currentStaffStatus, ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
        <option value="active" <?= $currentStaffStatus === 'active' ? 'selected' : '' ?>><?= htmlspecialchars($staffFilterCountLabel('Active Staff', $statusCounts['active'] ?? 0)) ?></option>
        <option value="all" <?= $currentStaffStatus === 'all' ? 'selected' : '' ?>><?= htmlspecialchars($staffFilterCountLabel('All Statuses', $statusCounts['all'] ?? 0)) ?></option>
        <option value="inactive" <?= $currentStaffStatus === 'inactive' ? 'selected' : '' ?>><?= htmlspecialchars($staffFilterCountLabel('Inactive Staff', $statusCounts['inactive'] ?? 0)) ?></option>
        <option value="left" <?= $currentStaffStatus === 'left' ? 'selected' : '' ?>><?= htmlspecialchars($staffFilterCountLabel('Left Staff', $statusCounts['left'] ?? 0)) ?></option>
    </select>
    <select id="roleFilter" aria-label="Role" class="pro-filter-select shadow-none staff-role-filter">
        <option value=""><?= htmlspecialchars($staffFilterCountLabel('All Roles', $roleCounts['all'] ?? 0)) ?></option>
        <?php foreach($filterRoles as $slug => $name): ?>
            <option value="<?= htmlspecialchars($slug) ?>" <?= ($filters['role'] ?? '') == $slug ? 'selected' : '' ?>><?= htmlspecialchars($staffFilterCountLabel($name, $roleCounts[$slug] ?? 0)) ?></option>
        <?php endforeach; ?>
    </select>
    <select id="staffDepartmentFilter" aria-label="Department" class="pro-filter-select shadow-none staff-dept-filter">
        <option value=""><?= htmlspecialchars($staffFilterCountLabel('All Departments', $staffDepartmentCounts['all'] ?? 0)) ?></option>
        <option value="-1" <?= (int)($filters['staff_department'] ?? 0) === -1 ? 'selected' : '' ?>><?= $staffFilterCountLabel('No active department', $staffDepartmentCounts[-1] ?? 0) ?></option>
        <?php foreach($staff_departments as $department): ?>
            <option value="<?= (int)$department['id'] ?>" <?= (int)($filters['staff_department'] ?? 0) === (int)$department['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($staffFilterCountLabel($department['name'], $staffDepartmentCounts[(string)$department['id']] ?? 0)) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <select id="deptFilter" aria-label="Academic program" class="pro-filter-select shadow-none staff-dept-filter">
        <option value=""><?= htmlspecialchars($staffFilterCountLabel('All Academic Programs', $deptCounts['all'] ?? 0)) ?></option>
        <option value="none" <?= ($filters['dept'] ?? '') === 'none' ? 'selected' : '' ?>><?= $staffFilterCountLabel('No active program', $deptCounts['none'] ?? 0) ?></option>
        <?php foreach($departments_tree as $d): ?>
            <optgroup label="<?= htmlspecialchars($d['name']) ?>">
                <option value="<?= $d['id'] ?>_0" <?= (($filters['dept'] ?? '') === ($d['id'] . '_0') || ($filters['dept'] ?? '') === (string)$d['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($staffFilterCountLabel('All ' . $d['name'], $deptCounts[(string)$d['id']] ?? 0)) ?>
                </option>
                <option value="<?= $d['id'] ?>_none" <?= $filters['dept'] === $d['id'] . '_none' ? 'selected' : '' ?>>
                    <?= htmlspecialchars($staffFilterCountLabel($d['name'] . ' · No active technology', $techCounts[$d['id'] . '_none'] ?? 0)) ?>
                </option>
                <?php foreach($d['technologies'] as $tech): ?>
                    <option value="<?= $d['id'] ?>_<?= $tech['id'] ?>" <?= (($filters['dept'] ?? '') === ($d['id'] . '_' . $tech['id'])) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($staffFilterCountLabel($tech['name'], $techCounts[$d['id'] . '_' . $tech['id']] ?? 0)) ?>
                    </option>
                <?php endforeach; ?>
            </optgroup>
        <?php endforeach; ?>
    </select>
    <select id="designationFilter" aria-label="Designation" class="pro-filter-select shadow-none staff-designation-filter">
        <option value=""><?= htmlspecialchars($staffFilterCountLabel('All Designations', $designationCounts['all'] ?? 0)) ?></option>
        <option value="__unassigned__" <?= ($filters['designation'] ?? '') === '__unassigned__' ? 'selected' : '' ?>><?= $staffFilterCountLabel('No designation', $designationCounts['title:'] ?? 0) ?></option>
        <?php foreach ($filterTitles as $key => $title): ?>
            <option value="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedTitle === $key ? 'selected' : '' ?>>
                <?= htmlspecialchars($staffFilterCountLabel($title, $designationCounts[$key] ?? 0), ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button type="button" class="btn btn-outline-secondary staff-filter-reset" data-staff-action="reset-filters">
        <i class="fas fa-rotate-left me-2"></i>Reset filters
    </button>
</div>
<script nonce="<?= CSP_NONCE ?>">
(() => {
    const el = document.getElementById('staffStatusFilter');
    if (el && el.dataset.currentStatus) {
        el.value = el.dataset.currentStatus;
    }
})();
</script>
<?php
$staffFilterControls = ob_get_clean();
renderPageHeader([
    'title' => 'Staff management',
    'subtitle' => 'Manage staff profiles, roles and account access.',
    'actions' => '<button type="button" class="btn btn-primary staff-add" data-staff-action="open-add"><i class="ti ti-plus"></i> Add staff</button>',
]);
?>
<div class="staff-overview" role="group" aria-label="Filter by staff status">
    <?php foreach ([
        'all' => ['All staff', 'users'],
        'active' => ['Active', 'user-check'],
        'inactive' => ['Inactive', 'user-pause'],
        'left' => ['Left', 'user-minus'],
    ] as $statusKey => [$statusTitle, $statusIcon]): ?>
        <button type="button" data-staff-status="<?= $statusKey ?>" aria-pressed="<?= $currentStaffStatus === $statusKey ? 'true' : 'false' ?>">
            <i class="ti ti-<?= $statusIcon ?>" aria-hidden="true"></i>
            <span><?= $statusTitle ?></span>
            <strong><?= number_format((int)($statusCounts[$statusKey] ?? 0)) ?></strong>
        </button>
    <?php endforeach; ?>
</div>
<?php if (($filters['search'] ?? '') !== ''): ?>
    <p class="small text-muted">Search narrows the directory. Filter counts show totals before text search.</p>
<?php endif; ?>
<div class="staff-directory-head">
    <h3><i class="ti ti-address-book" aria-hidden="true"></i>Staff directory <span><?= number_format($totalRecords ?? 0) ?></span></h3>
    <div class="pro-search-box shadow-none">
        <i class="fas fa-search pro-search-icon"></i>
        <input type="text" id="staffSearchInput" class="form-control pro-search-input shadow-none staff-search-input search-input-clearable" aria-label="Search staff" placeholder="Search staff..." value="<?= htmlspecialchars($filters['search'] ?? '') ?>">
        <button type="button" class="btn-search-clear <?= !empty($filters['search']) ? 'is-visible' : '' ?>" style="<?= empty($filters['search']) ? 'display:none !important;' : 'display:inline-flex !important;' ?>" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
    </div>
</div>
<?php
renderResponsiveFilterDrawer([
    'id' => 'staffFilterDrawer',
    'title' => 'Filter staff',
    'content' => $staffFilterControls,
    'active_count' => $activeStaffFilterCount,
]);
