<?php
require_once __DIR__ . '/config.php';
check_admin_auth();

$adminId = (int)$_SESSION['l_admin_id'];
$flash = license_server_take_flash('security.php');
$message = (string)($flash['message'] ?? '');
$messageType = (string)($flash['type'] ?? 'success');
$newRecoveryCodes = $_SESSION['l_2fa_new_recovery_codes'] ?? [];
unset($_SESSION['l_2fa_new_recovery_codes']);
$newRecoveryCodes = is_array($newRecoveryCodes)
    ? array_values(array_filter($newRecoveryCodes, static fn($code): bool => is_string($code) && preg_match('/^[A-F0-9]{5}-[A-F0-9]{5}$/', $code)))
    : [];

$stmt = $l_conn->prepare('SELECT id, email, password_hash, two_factor_secret, two_factor_recovery_codes, two_factor_enabled FROM admins WHERE id = ?');
$stmt->bind_param('i', $adminId);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin) {
    header('Location: logout.php');
    exit;
}

$isOwner = license_server_current_role() === 'owner';
$twoFactorPolicyRequired = license_server_two_factor_required($l_conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $action = (string)($_POST['action'] ?? '');
    $password = (string)($_POST['current_password'] ?? '');

    if ($action === 'update_two_factor_policy') {
        if (!$isOwner) {
            $message = 'Only the account owner can change the two-factor policy.';
            $messageType = 'error';
        } else {
            $enabled = isset($_POST['require_two_factor']);
            license_server_set_two_factor_required($l_conn, $enabled);
            log_admin_activity($l_conn, 'two_factor_policy_updated', $enabled ? 'Required for all admins' : 'Optional for admins');
            $message = $enabled ? 'Two-factor authentication is now required for all admins.' : 'Two-factor authentication is now optional.';
        }
    } elseif ($action === 'start_enrollment') {
        if ((int)$admin['two_factor_enabled'] === 1) {
            $message = 'Two-factor authentication is already enabled.';
            $messageType = 'error';
        } elseif (!password_verify($password, $admin['password_hash'])) {
            $message = 'Your current password is incorrect.';
            $messageType = 'error';
        } else {
            $_SESSION['l_2fa_enrollment_secret'] = license_server_generate_totp_secret();
            $_SESSION['l_2fa_enrollment_started_at'] = time();
            $message = 'Scan the QR code and confirm it with a code from your authenticator app.';
        }
    } elseif ($action === 'confirm_enrollment') {
        $secret = (string)($_SESSION['l_2fa_enrollment_secret'] ?? '');
        $startedAt = (int)($_SESSION['l_2fa_enrollment_started_at'] ?? 0);
        if ((int)$admin['two_factor_enabled'] === 1) {
            $message = 'Two-factor authentication is already enabled.';
            $messageType = 'error';
        } elseif ($startedAt <= 0 || time() - $startedAt > 600 || !preg_match('/^[A-Z2-7]{32}$/', $secret)) {
            unset($_SESSION['l_2fa_enrollment_secret'], $_SESSION['l_2fa_enrollment_started_at']);
            $message = 'Your setup session expired. Start the setup again.';
            $messageType = 'error';
        } elseif (!license_server_verify_totp($secret, (string)($_POST['code'] ?? ''))) {
            $message = 'That authenticator code is not valid yet. Check your device time and try again.';
            $messageType = 'error';
        } else {
            $codes = license_server_generate_recovery_codes();
            $encryptedSecret = license_server_encrypt_totp_secret($secret);
            $hashedCodes = license_server_hash_recovery_codes($codes);
            $stmt = $l_conn->prepare('UPDATE admins SET two_factor_secret = ?, two_factor_recovery_codes = ?, two_factor_enabled = 1, two_factor_confirmed_at = NOW() WHERE id = ?');
            $stmt->bind_param('ssi', $encryptedSecret, $hashedCodes, $adminId);
            $stmt->execute();
            $stmt->close();
            unset($_SESSION['l_2fa_enrollment_secret'], $_SESSION['l_2fa_enrollment_started_at']);
            unset($_SESSION['l_2fa_enrollment_required']);
            $_SESSION['l_2fa_new_recovery_codes'] = $codes;
            log_admin_activity($l_conn, 'two_factor_enabled', 'Authenticator app enrolled');
            $message = 'Two-factor authentication is enabled. Store the recovery codes before leaving this page.';
        }
    } elseif (in_array($action, ['regenerate_recovery_codes', 'disable_two_factor'], true)) {
        if ((int)$admin['two_factor_enabled'] !== 1) {
            $message = 'Two-factor authentication is not enabled.';
            $messageType = 'error';
        } elseif (!password_verify($password, $admin['password_hash'])) {
            $message = 'Your current password is incorrect.';
            $messageType = 'error';
        } else {
            $verified = license_server_verify_admin_two_factor($admin, (string)($_POST['code'] ?? ''));
            if ($verified === null) {
                $message = 'That authenticator or recovery code is not valid.';
                $messageType = 'error';
            } elseif ($action === 'regenerate_recovery_codes') {
                $codes = license_server_generate_recovery_codes();
                $hashedCodes = license_server_hash_recovery_codes($codes);
                $stmt = $l_conn->prepare('UPDATE admins SET two_factor_recovery_codes = ? WHERE id = ?');
                $stmt->bind_param('si', $hashedCodes, $adminId);
                $stmt->execute();
                $stmt->close();
                $_SESSION['l_2fa_new_recovery_codes'] = $codes;
                log_admin_activity($l_conn, 'two_factor_recovery_codes_regenerated', 'Recovery codes replaced');
                $message = 'New recovery codes generated. The old codes no longer work.';
            } elseif ($action === 'disable_two_factor' && $twoFactorPolicyRequired) {
                $message = 'Two-factor authentication is required by the current security policy.';
                $messageType = 'error';
            } else {
                $stmt = $l_conn->prepare('UPDATE admins SET two_factor_secret = NULL, two_factor_recovery_codes = NULL, two_factor_enabled = 0, two_factor_confirmed_at = NULL WHERE id = ?');
                $stmt->bind_param('i', $adminId);
                $stmt->execute();
                $stmt->close();
                unset($_SESSION['l_2fa_enrollment_secret'], $_SESSION['l_2fa_enrollment_started_at']);
                log_admin_activity($l_conn, 'two_factor_disabled', 'Authenticator app removed');
                $message = 'Two-factor authentication has been disabled.';
            }
        }
    } else {
        $message = 'Invalid security request.';
        $messageType = 'error';
    }
    license_server_redirect_with_flash('security.php', $message, $messageType);
}

$enrollmentSecret = (string)($_SESSION['l_2fa_enrollment_secret'] ?? '');
$enrollmentStartedAt = (int)($_SESSION['l_2fa_enrollment_started_at'] ?? 0);
if ($enrollmentStartedAt <= 0 || time() - $enrollmentStartedAt > 600) {
    unset($_SESSION['l_2fa_enrollment_secret'], $_SESSION['l_2fa_enrollment_started_at']);
    $enrollmentSecret = '';
}
$twoFactorEnabled = (int)$admin['two_factor_enabled'] === 1;
$recoveryCount = count(license_server_decode_recovery_codes($admin['two_factor_recovery_codes']));
$issuer = 'Scholar Aims License Server';
$otpAuthUri = $enrollmentSecret === '' ? '' : 'otpauth://totp/' . rawurlencode($issuer . ':' . $admin['email']) . '?secret=' . rawurlencode($enrollmentSecret) . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Security | Scholar Aims License Server</title>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link href="assets/style.css?v=2fa-security-2" rel="stylesheet">
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/inc_sidebar.php'; ?>
        <main class="main">
            <header class="page-header">
                <div>
                    <h1>Account Security</h1>
                    <span class="page-subtitle">Protect your license server access</span>
                </div>
            </header>

            <?php if ($isOwner): ?><section class="card mb-4"><div class="card-header"><h2><i class="fas fa-building-shield me-2 text-primary"></i>Server Policy</h2><span class="badge <?= $twoFactorPolicyRequired ? 'badge-active' : 'badge-muted' ?>"><?= $twoFactorPolicyRequired ? 'Required' : 'Optional' ?></span></div><div class="p-4"><form method="POST" class="d-flex flex-wrap align-items-center gap-3"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="update_two_factor_policy"><label class="d-flex align-items-center gap-2 fw-semibold"><input class="form-check-input m-0" type="checkbox" name="require_two_factor" value="1" <?= $twoFactorPolicyRequired ? 'checked' : '' ?>> Require two-factor authentication for every admin</label><button class="btn btn-dark" type="submit">Save Policy</button></form></div></section><?php endif; ?>

            <?php if ($message): ?><div class="toast-msg <?= $messageType === 'error' ? 'error' : '' ?>" id="msgToast"><i class="fas <?= $messageType === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?>"></i><?= htmlspecialchars($message) ?></div><script nonce="<?= htmlspecialchars(LICENSE_SERVER_CSP_NONCE) ?>">setTimeout(() => document.getElementById('msgToast')?.remove(), 6500);</script><?php endif; ?>

            <div class="row g-4 align-items-start">
                <div class="col-lg-7">
                    <section class="card">
                        <div class="card-header"><h2><i class="fas fa-mobile-screen-button me-2 text-primary"></i>Authenticator App</h2><span class="badge <?= $twoFactorEnabled ? 'badge-active' : 'badge-muted' ?>"><?= $twoFactorEnabled ? 'Enabled' : 'Not enabled' ?></span></div>
                        <div class="p-4">
                            <?php if (!$twoFactorEnabled && $enrollmentSecret === ''): ?>
                                <p class="text-muted mb-4">Use any standard authenticator app to add a second sign-in check to this account.</p>
                                <form method="POST" class="security-form">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="start_enrollment">
                                    <label class="form-label">Current Password</label><input type="password" name="current_password" class="form-control mb-3" required autocomplete="current-password">
                                    <button class="btn btn-dark" type="submit"><i class="fas fa-shield-halved me-1"></i> Set Up Authenticator</button>
                                </form>
                            <?php elseif (!$twoFactorEnabled): ?>
                                <p class="text-muted">Scan this QR code in your authenticator app, then enter the current six-digit code to confirm setup.</p>
                                <div class="d-flex flex-column flex-md-row align-items-md-center gap-4 my-4"><div id="twoFactorQr" class="two-factor-qr"></div><div><div class="text-faint small text-uppercase fw-bold mb-1">Manual key</div><code class="two-factor-secret"><?= htmlspecialchars($enrollmentSecret) ?></code></div></div>
                                <form method="POST" class="security-form">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="confirm_enrollment">
                                    <label class="form-label">Authenticator Code</label><input type="text" name="code" class="form-control mb-3" required inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" placeholder="000000">
                                    <button class="btn btn-dark" type="submit">Confirm and Enable</button>
                                </form>
                            <?php else: ?>
                                <div class="two-factor-status">
                                    <div><div class="fw-semibold">Your account is protected</div><p class="text-muted mb-1">Authenticator verification is active for <strong><?= htmlspecialchars($admin['email']) ?></strong>.</p><span class="badge badge-active"><?= $recoveryCount ?> recovery codes available</span></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>
                <div class="col-lg-5">
                    <section class="card mb-4"><div class="card-header"><h2>Recovery Codes</h2></div><div class="p-4">
                        <?php if ($newRecoveryCodes): ?><p class="text-muted">Store these once-only recovery codes somewhere safe. Each code works once.</p><div class="recovery-code-grid"><?php foreach ($newRecoveryCodes as $code): ?><code><?= htmlspecialchars($code) ?></code><?php endforeach; ?></div><div class="recovery-code-actions"><button type="button" class="btn btn-outline js-copy-recovery-codes"><i class="fas fa-copy me-1"></i>Copy all</button><button type="button" class="btn btn-dark js-download-recovery-codes"><i class="fas fa-download me-1"></i>Download .txt</button></div><?php elseif ($twoFactorEnabled): ?><p class="text-muted">Use a recovery code only when your authenticator is unavailable. Generating new codes invalidates all older ones.</p><form method="POST" class="security-form"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="regenerate_recovery_codes"><label class="form-label">Current Password</label><input type="password" name="current_password" class="form-control mb-3" required autocomplete="current-password"><label class="form-label">Authenticator or Recovery Code</label><input type="text" name="code" class="form-control mb-3" required maxlength="16" placeholder="123456 or ABCDE-12345"><button class="btn btn-outline" type="submit">Generate New Codes</button></form><?php else: ?><p class="text-muted mb-0">Recovery codes are created after you enable two-factor authentication.</p><?php endif; ?>
                    </div></section>
                    <?php if ($twoFactorEnabled && !$twoFactorPolicyRequired): ?><section class="card"><div class="card-header"><h2 class="text-danger">Disable Two-Factor Authentication</h2></div><div class="p-4"><p class="text-muted">Use this only when replacing your authenticator. You must verify both your password and a current second factor.</p><form method="POST" class="security-form"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="disable_two_factor"><label class="form-label">Current Password</label><input type="password" name="current_password" class="form-control mb-3" required autocomplete="current-password"><label class="form-label">Authenticator or Recovery Code</label><input type="text" name="code" class="form-control mb-3" required maxlength="16" placeholder="123456 or ABCDE-12345"><button class="btn btn-outline text-danger" type="submit">Disable 2FA</button></form></div></section><?php endif; ?>
                </div>
            </div>
        </main>
    </div>
    <?php if ($otpAuthUri !== ''): ?><script src="assets/vendors/qrcode/qrcode.min.js"></script><script nonce="<?= htmlspecialchars(LICENSE_SERVER_CSP_NONCE) ?>">new QRCode(document.getElementById('twoFactorQr'), { text: <?= json_encode($otpAuthUri) ?>, width: 176, height: 176, correctLevel: QRCode.CorrectLevel.M });</script><?php endif; ?>
    <?php if ($newRecoveryCodes): ?><script nonce="<?= htmlspecialchars(LICENSE_SERVER_CSP_NONCE) ?>">
        (() => {
            const codes = <?= json_encode($newRecoveryCodes) ?>;
            const contents = `Scholar Aims License Server Recovery Codes\n\nKeep these private. Each code works once.\n\n${codes.join('\n')}\n`;
            document.querySelector('.js-download-recovery-codes')?.addEventListener('click', () => {
                const link = document.createElement('a');
                link.href = URL.createObjectURL(new Blob([contents], { type: 'text/plain' }));
                link.download = 'scholaraims-recovery-codes.txt';
                link.click();
                URL.revokeObjectURL(link.href);
            });
            document.querySelector('.js-copy-recovery-codes')?.addEventListener('click', async (event) => {
                try {
                    await navigator.clipboard.writeText(contents);
                    event.currentTarget.innerHTML = '<i class="fas fa-check me-1"></i>Copied';
                } catch (_) {
                    event.currentTarget.innerHTML = 'Copy unavailable';
                }
            });
        })();
    </script><?php endif; ?>
</body>
</html>
