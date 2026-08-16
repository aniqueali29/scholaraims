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
