<?php
/**
 * View Partial: Staff Profile Hero Banner
 * 
 * Variables expected:
 * - $user: array
 */
$joinedDate = !empty($user['created_at']) ? date('F j, Y', strtotime($user['created_at'])) : '—';
$roleLabel  = ucfirst(str_replace('_', ' ', $user['role'] ?? 'Staff'));
?>
<div class="sp-hero-card">
    <div class="sp-hero-inner">
        <!-- Avatar with Upload Button -->
        <div class="sp-avatar-wrapper">
            <img id="spAvatarImg" class="sp-avatar-img" src="<?= htmlspecialchars($user['avatar_url'] ?? '') ?>" alt="<?= htmlspecialchars($user['name'] ?? 'Staff') ?>">
            <button type="button" id="btnAvatarUpload" class="sp-avatar-upload-btn" title="Change Profile Avatar">
                <i class="fas fa-camera"></i>
            </button>
            <input type="file" id="spAvatarFileInput" accept="image/*" style="display:none;">
        </div>

        <!-- Hero Metadata -->
        <div class="sp-hero-info">
            <div class="d-flex align-items-center gap-3 flex-wrap mb-1">
                <h1 class="sp-hero-name"><?= htmlspecialchars($user['name'] ?? '') ?></h1>
                <span class="sp-role-chip">
                    <i class="fas fa-id-badge"></i> <?= htmlspecialchars($roleLabel) ?>
                </span>
            </div>

            <div class="sp-hero-chips">
                <?php if (!empty($user['username'])): ?>
                    <span class="sp-hero-chip">
                        <i class="fas fa-at"></i> <?= htmlspecialchars($user['username']) ?>
                    </span>
                <?php endif; ?>

                <?php if (!empty($user['email'])): ?>
                    <span class="sp-hero-chip">
                        <i class="fas fa-envelope"></i> <?= htmlspecialchars($user['email']) ?>
                    </span>
                <?php endif; ?>

                <?php if (!empty($user['dept_name'])): ?>
                    <span class="sp-hero-chip">
                        <i class="fas fa-building-columns"></i> <?= htmlspecialchars($user['dept_name']) ?>
                    </span>
                <?php endif; ?>

                <span class="sp-hero-chip">
                    <i class="fas fa-calendar-alt"></i> Member since <?= htmlspecialchars($joinedDate) ?>
                </span>
            </div>
        </div>
    </div>
</div>
