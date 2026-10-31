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
$activeStaffFilterCount = (int)($currentStaffStatus !== 'active')
    + (int)(trim((string)($filters['role'] ?? '')) !== '')
    + (int)((int)($filters['staff_department'] ?? 0) > 0)
    + (int)(trim((string)($filters['dept'] ?? '')) !== '')
    + (int)(trim((string)($filters['designation'] ?? '')) !== '')
    + (int)(trim((string)($filters['search'] ?? '')) !== '');

ob_start();
?>
<div class="header-right-side sa-filter-drawer-fields">
    <select id="staffStatusFilter" class="pro-filter-select shadow-none staff-status-filter" data-current-status="<?= htmlspecialchars($currentStaffStatus, ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
        <option value="active" <?= $currentStaffStatus === 'active' ? 'selected' : '' ?>><?= htmlspecialchars($staffFilterCountLabel('Active Staff', $statusCounts['active'] ?? 0)) ?></option>
        <option value="all" <?= $currentStaffStatus === 'all' ? 'selected' : '' ?>><?= htmlspecialchars($staffFilterCountLabel('All Statuses', $statusCounts['all'] ?? 0)) ?></option>
        <option value="inactive" <?= $currentStaffStatus === 'inactive' ? 'selected' : '' ?>><?= htmlspecialchars($staffFilterCountLabel('Inactive Staff', $statusCounts['inactive'] ?? 0)) ?></option>
        <option value="left" <?= $currentStaffStatus === 'left' ? 'selected' : '' ?>><?= htmlspecialchars($staffFilterCountLabel('Left Staff', $statusCounts['left'] ?? 0)) ?></option>
    </select>
    <select id="roleFilter" class="pro-filter-select shadow-none staff-role-filter">
        <option value=""><?= htmlspecialchars($staffFilterCountLabel('All Roles', $roleCounts['all'] ?? 0)) ?></option>
        <?php foreach($dynamic_roles as $slug => $name): ?>
            <option value="<?= htmlspecialchars($slug) ?>" <?= ($filters['role'] ?? '') == $slug ? 'selected' : '' ?>><?= htmlspecialchars($staffFilterCountLabel($name, $roleCounts[$slug] ?? 0)) ?></option>
        <?php endforeach; ?>
    </select>
    <select id="staffDepartmentFilter" class="pro-filter-select shadow-none staff-dept-filter">
        <option value=""><?= htmlspecialchars($staffFilterCountLabel('All Departments', $staffDepartmentCounts['all'] ?? 0)) ?></option>
        <?php foreach($staff_departments as $department): ?>
            <option value="<?= (int)$department['id'] ?>" <?= (int)($filters['staff_department'] ?? 0) === (int)$department['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($staffFilterCountLabel($department['name'], $staffDepartmentCounts[(string)$department['id']] ?? 0)) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <select id="deptFilter" class="pro-filter-select shadow-none staff-dept-filter">
        <option value=""><?= htmlspecialchars($staffFilterCountLabel('All Academic Programs', $deptCounts['all'] ?? 0)) ?></option>
        <?php foreach($departments_tree as $d): ?>
            <optgroup label="<?= htmlspecialchars($d['name']) ?>">
                <option value="<?= $d['id'] ?>_0" <?= (($filters['dept'] ?? '') === ($d['id'] . '_0') || ($filters['dept'] ?? '') === (string)$d['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($staffFilterCountLabel('All ' . $d['name'], $deptCounts[(string)$d['id']] ?? 0)) ?>
                </option>
                <?php foreach($d['technologies'] as $tech): ?>
                    <option value="<?= $d['id'] ?>_<?= $tech['id'] ?>" <?= (($filters['dept'] ?? '') === ($d['id'] . '_' . $tech['id'])) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($staffFilterCountLabel($tech['name'], $techCounts[$d['id'] . '_' . $tech['id']] ?? 0)) ?>
                    </option>
                <?php endforeach; ?>
            </optgroup>
        <?php endforeach; ?>
    </select>
    <select id="designationFilter" class="pro-filter-select shadow-none staff-designation-filter">
        <option value=""><?= htmlspecialchars($staffFilterCountLabel('All Designations', $designationCounts['all'] ?? 0)) ?></option>
        <?php foreach($designation_master_list as $dm): ?>
            <?php $dmName = trim((string)($dm['name'] ?? '')); ?>
            <?php if ($dmName !== ''): ?>
                <?php $dmCountKey = strtolower(trim(preg_replace('/\s+/', ' ', $dmName))); ?>
                <option value="<?= htmlspecialchars($dmName, ENT_QUOTES, 'UTF-8') ?>" <?= (($filters['designation'] ?? '') === $dmName) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($staffFilterCountLabel($dmName, $designationCounts[$dmCountKey] ?? 0), ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endif; ?>
        <?php endforeach; ?>
    </select>
    <div class="pro-search-box shadow-none">
        <i class="fas fa-search pro-search-icon"></i>
        <input type="text" id="staffSearchInput" class="form-control pro-search-input shadow-none staff-search-input search-input-clearable" placeholder="Search team..." value="<?= htmlspecialchars($filters['search'] ?? '') ?>">
        <button type="button" class="btn-search-clear <?= !empty($filters['search']) ? 'is-visible' : '' ?>" style="<?= empty($filters['search']) ? 'display:none !important;' : 'display:inline-flex !important;' ?>" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
    </div>
    <button type="button" class="btn btn-outline-secondary d-lg-none sa-filter-drawer-reset" data-staff-action="reset-filters">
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
ob_start();
renderResponsiveFilterDrawer([
    'id' => 'staffFilterDrawer',
    'title' => 'Filter staff',
    'content' => $staffFilterControls,
    'active_count' => $activeStaffFilterCount,
]);
$staffHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-users-cog',
    'title' => 'Staff Management',
    'subtitle' => 'Control administrative access and manage team profiles',
    'actions' => $staffHeaderActions,
]);
