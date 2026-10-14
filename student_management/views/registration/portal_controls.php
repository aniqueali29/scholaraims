<?php
/**
 * Registration Form Builder - Right Column: Portal Controls & Payment Configuration
 * 
 * Variables expected:
 * - $isRegActive: int/bool
 * - $sessions: array of academic sessions
 * - $instData: array of institution payment configs
 * - $currencySymbol: string
 * - $enablePayment: int/bool
 */
?>
<div>
    <!-- Global Portal Status -->
    <div class="builder-card">
        <div class="builder-card-header">
            <div class="d-flex align-items-center gap-2">
                <i class="fas fa-globe text-primary"></i>
                <h3 class="m-0 fw-bold fs-6 text-dark">Global Portal Status</h3>
            </div>
            <span class="badge rounded-pill <?= $isRegActive ? 'bg-success text-white' : 'bg-secondary text-white' ?>" style="font-size: 0.7rem;">
                <?= $isRegActive ? 'Active' : 'Offline' ?>
            </span>
        </div>
        <div class="builder-card-body">
            <div class="builder-section-row">
                <div>
                    <div class="fw-semibold text-dark" style="font-size: 0.9rem;">Online Registration Portal</div>
                    <p class="text-muted small mb-0 mt-0.5">Turn on or off the public registration portal instantly.</p>
                </div>
                <label class="builder-switch">
                    <input type="checkbox" <?= $isRegActive ? 'checked' : '' ?> data-builder-change="toggle-global">
                    <span class="builder-slider"></span>
                </label>
            </div>
        </div>
    </div>

    <!-- Public Admission QR & Portal Entry -->
    <div class="builder-card">
        <div class="builder-card-header">
            <div class="d-flex align-items-center gap-2">
                <i class="ti ti-qrcode text-primary"></i>
                <h3 class="m-0 fw-bold fs-6 text-dark">Admission QR &amp; Portal Entry</h3>
            </div>
        </div>
        <div class="builder-card-body text-center">
            <p class="text-muted small mb-2">Applicants can scan this QR code on their mobile devices to access the registration portal directly:</p>
            <?php if (!empty($admissionQrUri)): ?>
                <div class="d-inline-block p-2 bg-white rounded border shadow-sm mb-2">
                    <img src="<?= htmlspecialchars($admissionQrUri, ENT_QUOTES, 'UTF-8') ?>" alt="Admission Portal QR" style="width: 128px; height: 128px; display: block; object-fit: contain;">
                </div>
            <?php endif; ?>
            <div class="small text-muted mb-3 text-break" style="font-size: 0.75rem;">
                <code><?= htmlspecialchars($portalUrl ?? '', ENT_QUOTES, 'UTF-8') ?></code>
            </div>
            <div class="d-flex gap-2 justify-content-center">
                <a href="<?= htmlspecialchars($portalUrl ?? '../registration-portal/', ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                    <i class="ti ti-external-link me-1"></i> Open Portal
                </a>
                <?php if (!empty($admissionQrUri)): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="window.open('<?= htmlspecialchars($admissionQrUri, ENT_QUOTES, 'UTF-8') ?>', '_blank')">
                        <i class="ti ti-maximize me-1"></i> View QR
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Session Control -->
    <div class="builder-card">
        <div class="builder-card-header">
            <div class="d-flex align-items-center gap-2">
                <i class="fas fa-calendar-alt text-primary"></i>
                <h3 class="m-0 fw-bold fs-6 text-dark">Academic Session Control</h3>
            </div>
        </div>
        <div class="builder-card-body">
            <p class="text-muted small mb-3">Enable or disable registrations per academic session:</p>
            <?php foreach($sessions as $s): ?>
                <div class="builder-session-row">
                    <div>
                        <div class="fw-semibold text-dark" style="font-size: 0.88rem;"><?= htmlspecialchars($s['name']) ?></div>
                        <?php if (!empty($s['is_active'])): ?>
                            <span class="builder-active-badge"><i class="fas fa-check-circle me-1"></i>Active Session</span>
                        <?php endif; ?>
                    </div>
                    <label class="builder-switch">
                        <input type="checkbox" <?= !empty($s['is_registration_open']) ? 'checked' : '' ?> data-builder-change="toggle-session" data-session-id="<?= $s['id'] ?>">
                        <span class="builder-slider"></span>
                    </label>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Portal & Payment Settings -->
    <div class="builder-card">
        <div class="builder-card-header">
            <div class="d-flex align-items-center gap-2">
                <i class="fas fa-credit-card text-primary"></i>
                <h3 class="m-0 fw-bold fs-6 text-dark">Portal & Payment Settings</h3>
            </div>
        </div>
        <div class="builder-card-body">
            <form method="POST" data-ajax-self="true" data-builder-submit="save-payment">
                <div class="d-flex justify-content-between align-items-center pb-3 border-bottom mb-3">
                    <div>
                        <div class="fw-semibold text-dark" style="font-size: 0.88rem;">Enable Registration Fee</div>
                        <p class="text-muted small mb-0">If disabled, students can register for free.</p>
                    </div>
                    <label class="builder-switch">
                        <input type="checkbox" name="enable_registration_payment" <?= $enablePayment ? 'checked' : '' ?>>
                        <span class="builder-slider"></span>
                    </label>
                </div>

                <div class="mb-3">
                    <label class="small fw-semibold text-secondary mb-1">Registration Fee (<?= htmlspecialchars($currencySymbol) ?>)</label>
                    <input type="number" name="registration_fee" class="builder-input" value="<?= htmlspecialchars((string)($instData['registration_fee'] ?? 0)) ?>" step="0.01" placeholder="0.00">
                    <p class="text-muted extra-small mt-1 mb-0">Required amount collected upon submission.</p>
                </div>

                <div class="mb-3">
                    <label class="small fw-semibold text-secondary mb-1">Contact Support Link</label>
                    <input type="text" name="support_link" class="builder-input" value="<?= htmlspecialchars($instData['support_link'] ?? '') ?>" placeholder="https://wa.me/yournumber or email">
                    <p class="text-muted extra-small mt-1 mb-0">Public portal footer help/support link.</p>
                </div>

                <div class="mb-4">
                    <label class="small fw-semibold text-secondary mb-1">Bank / Challan Instructions</label>
                    <textarea name="bank_details" class="builder-input" rows="3" placeholder="Enter bank account details or offline payment instructions..."><?= htmlspecialchars($instData['challan_instructions'] ?? $instData['bank_details'] ?? '') ?></textarea>
                </div>

                <button type="submit" class="builder-btn builder-btn-primary w-100 py-2">
                    <i class="fas fa-save me-1"></i> Save All Settings
                </button>
            </form>
        </div>
    </div>

    <!-- Integration Tip -->
    <div class="builder-card builder-tip">
        <div class="builder-card-body p-3">
            <div class="d-flex gap-2">
                <i class="fas fa-lightbulb text-primary mt-1"></i>
                <div>
                    <h4 class="builder-tip-title">Admission Workflow Tip</h4>
                    <p class="builder-tip-copy">All submitted applications are stored in <code>reg_submissions</code> and can be reviewed, verified, and enrolled from the <b>Student Admissions</b> module.</p>
                </div>
            </div>
        </div>
    </div>
</div>
