<?php
/**
 * View Partial: Staff Profile Overview Card
 * 
 * Variables expected:
 * - $user: array
 */
?>
<div class="sp-card">
    <div class="sp-card-title">
        <i class="fas fa-id-card"></i> Account Overview
    </div>

    <div class="sp-detail-list">
        <div class="sp-detail-item">
            <div class="sp-detail-icon">
                <i class="fas fa-building-columns"></i>
            </div>
            <div class="sp-detail-body">
                <div class="sp-detail-label">Program Group</div>
                <div class="sp-detail-value"><?= htmlspecialchars($user['dept_name'] ?? 'Not Assigned') ?></div>
            </div>
        </div>

        <?php if (!empty($user['tech_name'])): ?>
            <div class="sp-detail-item">
                <div class="sp-detail-icon">
                    <i class="fas fa-microchip"></i>
                </div>
                <div class="sp-detail-body">
                    <div class="sp-detail-label">Technology / Discipline</div>
                    <div class="sp-detail-value"><?= htmlspecialchars($user['tech_name']) ?></div>
                </div>
            </div>
        <?php endif; ?>

        <div class="sp-detail-item">
            <div class="sp-detail-icon">
                <i class="fas fa-shield-halved"></i>
            </div>
            <div class="sp-detail-body">
                <div class="sp-detail-label">Account Status</div>
                <div class="sp-detail-value">
                    <?php if (empty($user['blocked'])): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill" style="font-size:0.75rem;">
                            <i class="fas fa-check-circle me-1"></i> Active & Verified
                        </span>
                    <?php else: ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill" style="font-size:0.75rem;">
                            <i class="fas fa-ban me-1"></i> Suspended
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if (!empty($user['phone'])): ?>
            <div class="sp-detail-item">
                <div class="sp-detail-icon">
                    <i class="fas fa-phone"></i>
                </div>
                <div class="sp-detail-body">
                    <div class="sp-detail-label">Phone / WhatsApp</div>
                    <div class="sp-detail-value"><?= htmlspecialchars($user['phone']) ?></div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($user['bio'])): ?>
            <div class="sp-detail-item">
                <div class="sp-detail-icon">
                    <i class="fas fa-quote-left"></i>
                </div>
                <div class="sp-detail-body">
                    <div class="sp-detail-label">Professional Bio</div>
                    <div class="sp-detail-value" style="font-size:0.8rem; font-weight:500; color:var(--sp-muted);">
                        <?= nl2br(htmlspecialchars($user['bio'])) ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
