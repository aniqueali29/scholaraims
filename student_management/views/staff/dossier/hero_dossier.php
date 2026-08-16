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
$maskedCnic = (!empty($cnic) && strlen($cnic) > 4) ? str_repeat('*', strlen($cnic) - 4) . substr($cnic, -4) : ($cnic ?: 'Not Recorded');
$dobFormatted = !empty($staff['dob']) ? date('M d, Y', strtotime($staff['dob'])) : 'Not Provided';
?>
<div class="sp-hero-card">
    <div class="sp-hero-inner">
        <!-- Avatar / Small Logo with Upload Trigger -->
        <div class="sp-avatar-wrapper">
            <img id="spAvatarImg" class="sp-avatar-img <?= empty($staff['has_custom_photo']) ? 'p-2 bg-white' : '' ?>" src="<?= htmlspecialchars($staff['avatar_url'] ?? '') ?>" alt="<?= htmlspecialchars($staff['name'] ?? 'Staff') ?>" style="<?= empty($staff['has_custom_photo']) ? 'object-fit:contain;' : 'object-fit:cover;' ?>">
            <button type="button" id="btnAvatarUpload" class="sp-avatar-upload-btn" title="Upload / Change Staff Photo">
                <i class="fas fa-camera"></i>
            </button>
            <input type="file" id="spAvatarFileInput" accept="image/*" style="display:none;">
        </div>

        <!-- Hero Metadata -->
        <div class="sp-hero-info">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-1">
                <div>
                    <h1 class="sp-hero-name"><?= htmlspecialchars($staff['name'] ?? '') ?></h1>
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

                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill fw-bold" style="font-size:0.78rem; letter-spacing:0.5px;">
                    <i class="fas fa-circle-check me-1"></i> ACTIVE PROFILE
                </span>
            </div>

            <!-- HR Snapshot Attributes -->
            <div class="mt-3 pt-3 border-top border-white border-opacity-20">
                <div class="row g-3 text-white">
                    <div class="col-6 col-md-3">
                        <div style="font-size:0.68rem; text-transform:uppercase; letter-spacing:0.5px; opacity:0.8;">Identity / CNIC</div>
                        <div class="fw-bold" style="font-size:0.84rem;"><?= htmlspecialchars($maskedCnic) ?></div>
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
