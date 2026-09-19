<?php
/**
 * View Partial: Staff HR Dossier Hero Profile Banner
 * 
 * Variables expected:
 * - $staff: array
 */

$initial = strtoupper(substr($staff['name'] ?? 'U', 0, 1));
$roleLabel = ucfirst(str_replace('_', ' ', $staff['role'] ?? 'Staff'));
$designation = $staff['designation'] ?: 'Faculty Member';
$cnic = $staff['cnic'] ?? '';
$displayCnic = $cnic ?: 'Not Recorded';
$dobFormatted = !empty($staff['dob']) ? date('M d, Y', strtotime($staff['dob'])) : 'Not Provided';
$avatarUrl = trim((string)($staff['avatar_url'] ?? ''));
$fallbackAvatarUrl = trim((string)($staff['fallback_avatar_url'] ?? ''));
$staffStatus = strtolower(trim((string)($staff['staff_status'] ?? 'active')));
$statusMeta = [
    'active' => [
        'label' => 'Active Profile',
        'icon' => 'fa-circle-check',
        'style' => 'background:#d1fae5; color:#047857; border-color:rgba(16,185,129,.35);',
    ],
    'inactive' => [
        'label' => 'Inactive Profile',
        'icon' => 'fa-circle-pause',
        'style' => 'background:#fef3c7; color:#b45309; border-color:rgba(245,158,11,.35);',
    ],
    'left' => [
        'label' => 'Left Staff',
        'icon' => 'fa-circle-xmark',
        'style' => 'background:#fee2e2; color:#b91c1c; border-color:rgba(239,68,68,.35);',
    ],
];
$status = $statusMeta[$staffStatus] ?? $statusMeta['active'];
?>
<div class="sp-hero-card">
    <div class="sp-hero-inner">
        <!-- Avatar / Small Logo with Upload Trigger -->
        <div class="sp-avatar-wrapper">
            <?php if ($avatarUrl !== ''): ?>
                <img id="spAvatarImg" class="sp-avatar-img <?= empty($staff['has_custom_photo']) ? 'p-2 bg-white' : '' ?>" src="<?= htmlspecialchars($avatarUrl) ?>" alt="<?= htmlspecialchars($staff['name'] ?? 'Staff') ?>" data-initial="<?= htmlspecialchars($initial) ?>" data-fallback-src="<?= htmlspecialchars($fallbackAvatarUrl) ?>" style="<?= empty($staff['has_custom_photo']) ? 'object-fit:contain;' : 'object-fit:cover;' ?>">
            <?php else: ?>
                <div id="spAvatarImg" class="sp-avatar-img sp-avatar-fallback" aria-label="<?= htmlspecialchars($staff['name'] ?? 'Staff') ?>">
                    <?= htmlspecialchars($initial) ?>
                </div>
            <?php endif; ?>
            <button type="button" id="btnAvatarUpload" class="sp-avatar-upload-btn" title="Upload / Change Staff Photo">
                <i class="fas fa-camera"></i>
            </button>
            <input type="file" id="spAvatarFileInput" accept="image/*" style="display:none;">
        </div>

        <!-- Hero Metadata -->
        <div class="sp-hero-info">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-1">
                <div>
                    <h1 class="sp-hero-name" style="color:#ffffff;"><?= htmlspecialchars($staff['name'] ?? '') ?></h1>
                    <div class="sp-hero-chips">
                        <span class="sp-hero-chip">
                            <i class="fas fa-briefcase"></i> <?= htmlspecialchars($designation) ?>
                        </span>
                        <?php if (!empty($staff['email'])): ?>
                            <span class="sp-hero-chip">
                                <i class="fas fa-envelope"></i> <?= htmlspecialchars($staff['email']) ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($staff['phone'])): ?>
                            <span class="sp-hero-chip">
                                <i class="fas fa-phone"></i> <?= htmlspecialchars($staff['phone']) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <span class="badge border px-3 py-2 rounded-pill fw-bold" style="font-size:0.78rem; letter-spacing:0.5px; <?= htmlspecialchars($status['style']) ?>">
                    <i class="fas <?= htmlspecialchars($status['icon']) ?> me-1"></i> <?= htmlspecialchars($status['label']) ?>
                </span>
            </div>

            <!-- HR Snapshot Attributes -->
            <div class="mt-3 pt-3 border-top border-white border-opacity-20" style="border-top:1px solid rgba(255,255,255,.24);">
                <div class="row g-3 text-white" style="color:#ffffff;">
                    <div class="col-6 col-md-3">
                        <div style="font-size:0.68rem; text-transform:uppercase; letter-spacing:0.5px; opacity:0.8;">Identity / CNIC</div>
                        <div class="fw-bold" style="font-size:0.84rem;"><?= htmlspecialchars($displayCnic) ?></div>
                    </div>
                    <div class="col-6 col-md-2">
                        <div style="font-size:0.68rem; text-transform:uppercase; letter-spacing:0.5px; opacity:0.8;">Gender</div>
                        <div class="fw-bold" style="font-size:0.84rem;"><?= htmlspecialchars(ucfirst($staff['gender'] ?: 'Not Stated')) ?></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div style="font-size:0.68rem; text-transform:uppercase; letter-spacing:0.5px; opacity:0.8;">Date of Birth</div>
                        <div class="fw-bold" style="font-size:0.84rem;"><?= htmlspecialchars($dobFormatted) ?></div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div style="font-size:0.68rem; text-transform:uppercase; letter-spacing:0.5px; opacity:0.8;">Residential Address</div>
                        <div class="fw-bold text-truncate" style="font-size:0.84rem;" title="<?= htmlspecialchars($staff['address'] ?? '') ?>">
                            <?= htmlspecialchars($staff['address'] ?: 'Not Provided') ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
