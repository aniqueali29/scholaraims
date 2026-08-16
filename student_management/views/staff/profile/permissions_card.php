<?php
/**
 * View Partial: Staff Profile Permissions Matrix Card
 * 
 * Variables expected:
 * - $user: array with 'permissions_list'
 */
$permsList = $user['permissions_list'] ?? [];
?>
<div class="sp-card">
    <div class="sp-card-title">
        <i class="fas fa-lock-open"></i> Permitted Modules
    </div>

    <div class="sp-perms-grid">
        <?php foreach ($permsList as $perm): 
            $isActive = !empty($perm['has_access']);
        ?>
            <div class="sp-perm-item <?= $isActive ? 'active' : '' ?>" title="<?= $isActive ? 'Module Access Enabled' : 'Access Restricted' ?>">
                <div class="sp-perm-icon" style="background: <?= $isActive ? $perm['color'] . '15' : '#f1f5f9' ?>; color: <?= $isActive ? $perm['color'] : '#94a3b8' ?>;">
                    <i class="<?= htmlspecialchars($perm['icon']) ?>"></i>
                </div>
                <div class="sp-perm-label" style="color: <?= $isActive ? 'var(--sp-text)' : '#94a3b8' ?>;">
                    <?= htmlspecialchars($perm['label']) ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
