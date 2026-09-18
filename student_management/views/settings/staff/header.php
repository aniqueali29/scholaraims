<?php
/**
 * ScholarAIMS - Staff Management Header Partial
 */
if (!defined('CSP_NONCE')) exit;
require_once __DIR__ . '/../../layout/page_header.php';

$currentStaffStatus = strtolower(trim((string)($filters['status'] ?? ($_GET['status'] ?? 'active'))));
if (!in_array($currentStaffStatus, ['active', 'all', 'inactive', 'left'], true)) {
    $currentStaffStatus = 'active';
}

ob_start();
?>
<div class="header-right-side">
    <select id="staffStatusFilter" class="pro-filter-select shadow-none staff-status-filter" data-current-status="<?= htmlspecialchars($currentStaffStatus, ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
        <option value="active" <?= $currentStaffStatus === 'active' ? 'selected' : '' ?>>Active Staff</option>
        <option value="all" <?= $currentStaffStatus === 'all' ? 'selected' : '' ?>>All Statuses</option>
        <option value="inactive" <?= $currentStaffStatus === 'inactive' ? 'selected' : '' ?>>Inactive Staff</option>
        <option value="left" <?= $currentStaffStatus === 'left' ? 'selected' : '' ?>>Left Staff</option>
    </select>
    <select id="roleFilter" class="pro-filter-select shadow-none staff-role-filter">
        <option value="">All Roles</option>
        <?php foreach($dynamic_roles as $slug => $name): ?>
            <option value="<?= htmlspecialchars($slug) ?>" <?= ($filters['role'] ?? '') == $slug ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
        <?php endforeach; ?>
    </select>
    <select id="deptFilter" class="pro-filter-select shadow-none staff-dept-filter">
        <option value="">All Program Groups</option>
        <?php foreach($departments_tree as $d): ?>
            <optgroup label="<?= htmlspecialchars($d['name']) ?>">
                <option value="<?= $d['id'] ?>_0" <?= (($filters['dept'] ?? '') === ($d['id'] . '_0') || ($filters['dept'] ?? '') === (string)$d['id']) ? 'selected' : '' ?>>
                    All <?= htmlspecialchars($d['name']) ?>
                </option>
                <?php foreach($d['technologies'] as $tech): ?>
                    <option value="<?= $d['id'] ?>_<?= $tech['id'] ?>" <?= (($filters['dept'] ?? '') === ($d['id'] . '_' . $tech['id'])) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($tech['name']) ?>
                    </option>
                <?php endforeach; ?>
            </optgroup>
        <?php endforeach; ?>
    </select>
    <div class="pro-search-box shadow-none">
        <i class="fas fa-search pro-search-icon"></i>
        <input type="text" id="staffSearchInput" class="form-control pro-search-input shadow-none staff-search-input search-input-clearable" placeholder="Search team..." value="<?= htmlspecialchars($filters['search'] ?? '') ?>">
        <button type="button" class="btn-search-clear <?= !empty($filters['search']) ? 'is-visible' : '' ?>" style="<?= empty($filters['search']) ? 'display:none !important;' : 'display:inline-flex !important;' ?>" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
    </div>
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
$staffHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-users-cog',
    'title' => 'Staff Management',
    'subtitle' => 'Control administrative access and manage team profiles',
    'actions' => $staffHeaderActions,
]);
