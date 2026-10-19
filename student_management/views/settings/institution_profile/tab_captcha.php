<?php
/**
 * ScholarAIMS - Institution Profile Tab: Login CAPTCHA Configuration Partial
 */
if (!defined('CSP_NONCE')) exit;

$captchaProvider = $captcha_settings['captcha_provider'] ?? 'math';
$turnstileSiteKey = $captcha_settings['turnstile_site_key'] ?? '';
$turnstileSecretConfigured = trim((string)($captcha_settings['turnstile_secret_key'] ?? '')) !== '';
?>
<!-- TAB 6: LOGIN CAPTCHA -->
<div class="iph-tab-pane <?php echo ($active_tab === 'tab-captcha') ? 'active' : ''; ?>" id="tab-captcha">
    <form method="POST" id="ipFormCaptcha" autocomplete="off">
        <?php echo getCSRFTokenField(); ?>
        <input type="hidden" name="active_tab" class="iph-active-tab-input" value="<?php echo htmlspecialchars($active_tab); ?>">
        <input type="hidden" name="update_captcha" value="1">

        <div class="iph-panel">
            <div class="iph-panel-header">
                <div class="iph-panel-icon iph-panel-icon-captcha"><i class="fas fa-shield-alt"></i></div>
                <h5 class="iph-panel-title">Login CAPTCHA</h5>
            </div>
            <div class="iph-panel-body">
                <div class="iph-guide-box">
                    <div class="iph-guide-title"><i class="fas fa-info-circle"></i> Setup Guide</div>
                    <div class="iph-guide-grid">
                        <div>
                            <strong>Built-in Math Challenge</strong>
                            <span>Use this as the default for client installs. It works offline and needs no extra keys.</span>
                        </div>
                        <div>
                            <strong>Cloudflare Turnstile</strong>
                            <span>Use this for stronger bot protection. Create a Turnstile widget in the client's Cloudflare account, add the client domain, then paste the site key and secret key here.</span>
                        </div>
                        <div>
                            <strong>Safe Rollout</strong>
                            <span>If Turnstile is selected without valid keys, keep Math enabled until keys are ready so the login page does not block users.</span>
                        </div>
                    </div>
                </div>

                <div class="iph-field">
                    <label class="iph-label">CAPTCHA Provider</label>
                    <select name="captcha_provider" id="captcha_provider" class="iph-input">
                        <option value="math" <?php echo ($captchaProvider === 'math') ? 'selected' : ''; ?>>Built-in Math Challenge</option>
                        <option value="turnstile" <?php echo ($captchaProvider === 'turnstile') ? 'selected' : ''; ?>>Cloudflare Turnstile</option>
                    </select>
                    <p class="iph-hint">Built-in Math works offline. Turnstile is stronger but needs each client site's Cloudflare keys.</p>
                </div>

                <div class="iph-row-2">
                    <div class="iph-field">
                        <label class="iph-label">Turnstile Site Key</label>
                        <input type="text" name="turnstile_site_key" class="iph-input" value="<?php echo htmlspecialchars($turnstileSiteKey); ?>" placeholder="0x4AAAA..." autocomplete="off" autocapitalize="none" spellcheck="false" data-lpignore="true" data-1p-ignore="true">
                    </div>
                    <div class="iph-field">
                        <label class="iph-label" for="turnstile_secret_key"><?php echo $turnstileSecretConfigured ? 'Replace Turnstile Secret Key' : 'Turnstile Secret Key'; ?></label>
                        <div class="iph-password-wrap">
                            <input type="password" name="turnstile_secret_key" id="turnstile_secret_key" class="iph-input iph-secret-input" value="" placeholder="<?php echo $turnstileSecretConfigured ? 'Secret is configured - type only to replace' : 'Enter Turnstile secret key'; ?>" autocomplete="new-password" autocapitalize="none" spellcheck="false" data-lpignore="true" data-1p-ignore="true">
                            <i class="fas fa-eye iph-password-eye" id="toggleTurnstileSecret" role="button" tabindex="0" aria-label="Show password"></i>
                        </div>
                        <p class="iph-hint" role="status"><i class="fas fa-lock"></i> <?php echo $turnstileSecretConfigured ? 'The saved secret is hidden. Leave this blank to keep it.' : 'No Turnstile secret is configured.'; ?></p>
                    </div>
                </div>

                <button type="submit" class="smtp-btn-save">
                    <i class="fas fa-save iph-btn-icon"></i> Save CAPTCHA Settings
                </button>
            </div>
        </div>
    </form>
</div>
