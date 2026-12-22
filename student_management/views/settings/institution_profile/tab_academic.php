<?php
/**
 * ScholarAIMS - Institution Profile Tab: Academic & Regional Partial
 */
if (!defined('CSP_NONCE')) exit;

$sys_active_name = 'Active';
foreach ($academic_sessions as $as) {
    if (!empty($as['is_active'])) {
        $sys_active_name = $as['name'];
        break;
    }
}
?>
<!-- ════ TAB 3: ACADEMIC & REGIONAL ════ -->
<div class="iph-tab-pane <?php echo ($active_tab === 'tab-academic') ? 'active' : ''; ?>" id="tab-academic">
    <div class="iph-grid-equal">
        <div>
            <!-- Academic Session Configuration -->
            <div class="iph-panel">
                <div class="iph-panel-header">
                    <div class="iph-panel-icon iph-panel-icon-academic"><i class="fas fa-calendar-alt"></i></div>
                    <h5 class="iph-panel-title">Academic Session Configuration</h5>
                </div>
                <div class="iph-panel-body">
                    <div class="iph-field">
                        <label class="iph-label"><i class="fas fa-building iph-icon-purple"></i> Institution Session Mode</label>
                        <div class="iph-input iph-session-mode">
                            System Default (Auto Active: <?php echo htmlspecialchars($sys_active_name); ?>)
                        </div>
                        <p class="iph-hint iph-hint-spaced"><i class="fas fa-info-circle"></i> This profile follows the session marked <strong>System Active</strong>. To change that session, use the top header session control.</p>
                    </div>

                    <div class="iph-info-row mt-3">
                        <span class="iph-info-key">Total Sessions</span>
                        <span class="iph-info-val"><?php echo count($academic_sessions); ?> Sessions</span>
                    </div>
                    <div class="iph-info-row">
                        <span class="iph-info-key">Active Program Groups</span>
                        <span class="iph-info-val"><?php echo (int)$dept_count; ?> Program Groups</span>
                    </div>
                    <div class="iph-info-row">
                        <span class="iph-info-key">Registered Classes</span>
                        <span class="iph-info-val"><?php echo (int)$class_count; ?> Classes</span>
                    </div>
                </div>
            </div>
        </div>

        <div>
            <!-- Regional & Currency Panel -->
            <form class="iph-panel iph-section-form" method="post" action="institution_profile.php">
                <?= getCSRFTokenField() ?>
                <input type="hidden" name="profile_section" value="currency">
                <div class="iph-panel-header">
                    <div class="iph-panel-icon iph-panel-icon-region"><i class="fas fa-globe"></i></div>
                    <h5 class="iph-panel-title">Regional &amp; Currency</h5>
                    <button type="submit" class="iph-save-btn" aria-label="Save currency settings">
                        <i class="ti ti-device-floppy" aria-hidden="true"></i> Save
                    </button>
                </div>
                <div class="iph-panel-body">
                    <div class="iph-field">
                        <label class="iph-label">Currency Symbol</label>
                        <div class="iph-inline-row">
                            <select class="iph-input iph-currency-select" id="currencyPresetSelect">
                                <option value="">Preset...</option>
                                <option value="Rs." data-code="PKR" data-name="Rupees" <?php echo (($institution['currency_symbol'] ?? '') == 'Rs.') ? 'selected' : ''; ?>>PKR (Rs.)</option>
                                <option value="$" data-code="USD" data-name="Dollars" <?php echo (($institution['currency_symbol'] ?? '') == '$' && ($institution['currency_code'] ?? '') == 'USD') ? 'selected' : ''; ?>>USD ($)</option>
                                <option value="£" data-code="GBP" data-name="Pounds" <?php echo (($institution['currency_symbol'] ?? '') == '£') ? 'selected' : ''; ?>>GBP (£)</option>
                                <option value="€" data-code="EUR" data-name="Euros" <?php echo (($institution['currency_symbol'] ?? '') == '€') ? 'selected' : ''; ?>>EUR (€)</option>
                                <option value="₹" data-code="INR" data-name="Rupees" <?php echo (($institution['currency_symbol'] ?? '') == '₹') ? 'selected' : ''; ?>>INR (₹)</option>
                                <option value="د.إ" data-code="AED" data-name="Dirhams" <?php echo (($institution['currency_symbol'] ?? '') == 'د.إ') ? 'selected' : ''; ?>>AED (د.إ)</option>
                                <option value="SR" data-code="SAR" data-name="Riyals" <?php echo (($institution['currency_symbol'] ?? '') == 'SR') ? 'selected' : ''; ?>>SAR (SR)</option>
                            </select>
                            <input type="text" name="currency_symbol" id="curr_sym" class="iph-input" 
                                value="<?php echo htmlspecialchars($institution['currency_symbol'] ?? 'Rs.'); ?>" 
                                placeholder="e.g. $">
                        </div>
                        <p class="iph-hint">Symbol shown next to prices.</p>
                    </div>
                    <div class="iph-field">
                        <label class="iph-label">Currency Code (ISO)</label>
                        <input type="text" name="currency_code" id="curr_code" class="iph-input" 
                            value="<?php echo htmlspecialchars($institution['currency_code'] ?? 'PKR'); ?>" 
                            placeholder="e.g. USD">
                    </div>
                    <div class="iph-field">
                        <label class="iph-label">Currency Name (Long)</label>
                        <input type="text" name="currency_name" id="curr_name" class="iph-input" 
                            value="<?php echo htmlspecialchars($institution['currency_name'] ?? 'Rupees'); ?>" 
                            placeholder="e.g. Dollars">
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- ════ ACADEMIC RISK POLICY SECTION ════ -->
    <div class="mt-4">
        <?php 
        $risk_settings = AcademicRiskService::getEffectiveSettings($conn, $institution_id);
        include __DIR__ . '/../components/academic_risk_policy.php'; 
        ?>
    </div>
</div>
