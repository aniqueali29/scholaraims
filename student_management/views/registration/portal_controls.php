<?php
$escapeSetting = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$settingsHeader = static function (string $icon, string $title): void { ?>
    <div class="builder-card-header">
        <div class="d-flex align-items-center gap-2">
            <i class="ti ti-<?= $icon ?>" aria-hidden="true"></i>
            <h3 class="m-0 fw-bold fs-6 text-dark"><?= $title ?></h3>
        </div>
        <button type="submit" class="builder-btn builder-btn-primary builder-btn-sm" aria-label="Save <?= $title ?>">Save</button>
    </div>
<?php }; ?>
<section id="builder-settings" hidden>
    <div class="builder-settings-grid">
        <div class="builder-settings-column">
            <form class="builder-card" data-portal-section="access" method="post">
                <?php $settingsHeader('world', 'Portal access'); ?>
                <div class="builder-card-body">
                    <div class="builder-section-row">
                        <div>
                            <strong>Accept applications</strong>
                            <p class="text-muted small mb-0">Closing the portal stops new applications for all sessions.</p>
                        </div>
                        <label class="builder-switch">
                            <input type="checkbox" name="status" aria-label="Accept applications" <?= $isRegActive ? 'checked' : '' ?>>
                            <span class="builder-slider"></span>
                        </label>
                    </div>
                </div>
            </form>
            <form class="builder-card" data-portal-section="sessions" method="post">
                <?php $settingsHeader('calendar', 'Academic sessions'); ?>
                <div class="builder-card-body">
                    <p class="text-muted small">Choose which sessions accept applications when the portal is open.</p>
                    <input type="search" class="builder-input" placeholder="Search sessions" aria-label="Search sessions">
                </div>
                <div class="builder-session-list">
                    <table>
                        <thead><tr><th>Session</th><th>Accept applications</th></tr></thead>
                        <tbody>
                        <?php foreach ($sessions as $session): ?>
                            <tr data-session-name="<?= $escapeSetting($session['name']) ?>" class="<?= $session['is_active'] ? 'current-session' : '' ?>">
                                <td><?= $escapeSetting($session['name']) ?>
                                    <?php if ($session['is_active']): ?><span class="session-tag">Active</span><?php endif; ?>
                                </td>
                                <td>
                                    <label class="builder-switch">
                                        <input type="checkbox" data-session-id="<?= (int)$session['id'] ?>" aria-label="Accept applications for <?= $escapeSetting($session['name']) ?>" <?= $session['is_registration_open'] ? 'checked' : '' ?>>
                                        <span class="builder-slider"></span>
                                    </label>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p data-empty-sessions class="text-center text-muted p-3" <?= $sessions ? 'hidden' : '' ?>>No matching sessions</p>
                </div>
            </form>
        </div>
        <div class="builder-settings-column">
            <form class="builder-card" data-portal-section="fee" method="post">
                <?php $settingsHeader('receipt', 'Registration fee'); ?>
                <div class="builder-card-body">
                    <div class="builder-section-row mb-3">
                        <strong>Charge a registration fee</strong>
                        <label class="builder-switch">
                            <input type="checkbox" name="enable_registration_payment" aria-label="Charge a registration fee" <?= $enablePayment ? 'checked' : '' ?>>
                            <span class="builder-slider"></span>
                        </label>
                    </div>
                    <label for="builder-fee">Amount (<?= $escapeSetting($currencySymbol) ?>)</label>
                    <input id="builder-fee" type="number" min="0" step="0.01" required name="registration_fee" class="builder-input" value="<?= $escapeSetting($instData['registration_fee'] ?? 0) ?>">
                </div>
            </form>
            <form class="builder-card" data-portal-section="instructions" method="post">
                <?php $settingsHeader('building-bank', 'Payment instructions'); ?>
                <div class="builder-card-body">
                    <label for="builder-bank">Bank and challan details</label>
                    <textarea id="builder-bank" name="bank_details" class="builder-input" rows="4" placeholder="Enter account details and payment instructions"><?= $escapeSetting($instData['challan_instructions'] ?? $instData['bank_details'] ?? '') ?></textarea>
                </div>
            </form>
            <form class="builder-card" data-portal-section="support" method="post">
                <?php $settingsHeader('messages', 'Applicant support'); ?>
                <div class="builder-card-body">
                    <label for="builder-support">Help page or WhatsApp link</label>
                    <input id="builder-support" type="url" name="support_link" class="builder-input" value="<?= $escapeSetting($instData['support_link'] ?? '') ?>" placeholder="https://wa.me/…">
                    <p class="text-muted small mt-2 mb-0">Used by Contact Support on the application form.</p>
                </div>
            </form>
        </div>
    </div>
</section>
