<?php
require_once __DIR__ . '/config.php';
check_admin_auth();
license_server_require_role(['owner']);

$flash = license_server_take_flash('admins.php');
$message = (string)($flash['message'] ?? '');
$message_type = (string)($flash['type'] ?? 'success');
$my_id = (int)$_SESSION['l_admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verify_csrf_or_die();
    $action = $_POST['action'];

    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $stmt = $l_conn->prepare("SELECT * FROM admins WHERE id = ?");
        $stmt->bind_param("i", $my_id);
        $stmt->execute();
        $me = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$me || !password_verify($current, $me['password_hash'])) {
            $message = "Current password is incorrect.";
            $message_type = 'error';
        } elseif (strlen($new) < 12) {
            $message = "New password must be at least 12 characters.";
            $message_type = 'error';
        } elseif ($new !== $confirm) {
            $message = "New passwords do not match.";
            $message_type = 'error';
        } else {
            $hash = password_hash($new, PASSWORD_BCRYPT);
            $stmt = $l_conn->prepare("UPDATE admins SET password_hash = ? WHERE id = ?");
            $stmt->bind_param("si", $hash, $my_id);
            $stmt->execute();
            $stmt->close();
            log_admin_activity($l_conn, 'password_change', 'Changed own password');
            $message = "Password updated.";
        }
    } elseif ($action === 'add_admin') {
        $email = strtolower(trim($_POST['new_email'] ?? ''));
        $password = $_POST['new_admin_password'] ?? '';
        $role = $_POST['new_admin_role'] ?? 'support';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "Enter a valid email for the new admin.";
            $message_type = 'error';
        } elseif (strlen($password) < 12) {
            $message = "New admin's password must be at least 12 characters.";
            $message_type = 'error';
        } elseif (!in_array($role, ['admin', 'support'], true)) {
            $message = "Select a valid access role.";
            $message_type = 'error';
        } else {
            $chk = $l_conn->prepare("SELECT id FROM admins WHERE email = ?");
            $chk->bind_param("s", $email);
            $chk->execute();
            $exists = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($exists) {
                $message = "An admin with that email already exists.";
                $message_type = 'error';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $l_conn->prepare("INSERT INTO admins (email, password_hash, role, is_active) VALUES (?, ?, ?, 1)");
                $stmt->bind_param("sss", $email, $hash, $role);
                $stmt->execute();
                $stmt->close();
                log_admin_activity($l_conn, 'admin_added', "Added $role admin: $email");
                $message = "Admin account created for " . htmlspecialchars($email) . ".";
            }
        }
    } elseif (in_array($action, ['deactivate', 'activate', 'delete', 'reset_two_factor'], true)) {
        $target_id = (int)($_POST['id'] ?? 0);

        if ($target_id === $my_id) {
            $message = "You can't " . ($action === 'delete' ? 'delete' : 'change access on') . " your own account here.";
            $message_type = 'error';
        } else {
            try {
                $l_conn->begin_transaction();

                // Lock the whole active set first so concurrent removals serialize.
                $active = $l_conn->query("SELECT id FROM admins WHERE is_active = 1 FOR UPDATE");
                $activeCount = $active->num_rows;
                $active->free();

                $target = $l_conn->prepare("SELECT is_active FROM admins WHERE id = ? FOR UPDATE");
                $target->bind_param("i", $target_id);
                $target->execute();
                $targetAdmin = $target->get_result()->fetch_assoc();
                $target->close();

                if (!$targetAdmin) {
                    $l_conn->rollback();
                    $message = "Admin account not found.";
                    $message_type = 'error';
                } else {
                    $canModify = true;
                    if (in_array($action, ['deactivate', 'delete'], true) && (int)$targetAdmin['is_active'] === 1) {
                        if ($activeCount <= 1) {
                            $l_conn->rollback();
                            $message = "Can't remove the last active admin.";
                            $message_type = 'error';
                            $canModify = false;
                        }
                    }

                    if ($canModify && $action === 'delete') {
                        $stmt = $l_conn->prepare("DELETE FROM admins WHERE id = ?");
                        $stmt->bind_param("i", $target_id);
                        $stmt->execute();
                        $stmt->close();
                        $activityAction = 'admin_deleted';
                        $activityDetails = "Deleted admin id $target_id";
                        $message = "Admin removed.";
                    } elseif ($canModify && $action === 'reset_two_factor') {
                        $stmt = $l_conn->prepare('UPDATE admins SET two_factor_secret = NULL, two_factor_recovery_codes = NULL, two_factor_enabled = 0, two_factor_confirmed_at = NULL WHERE id = ?');
                        $stmt->bind_param('i', $target_id);
                        $stmt->execute();
                        $stmt->close();
                        $activityAction = 'admin_two_factor_reset';
                        $activityDetails = "Reset two-factor authentication for admin id $target_id";
                        $message = 'Administrator two-factor authentication was reset.';
                    } elseif ($canModify) {
                        $is_active = $action === 'activate' ? 1 : 0;
                        $stmt = $l_conn->prepare("UPDATE admins SET is_active = ? WHERE id = ?");
                        $stmt->bind_param("ii", $is_active, $target_id);
                        $stmt->execute();
                        $stmt->close();
                        $activityAction = $action === 'activate' ? 'admin_activated' : 'admin_deactivated';
                        $activityDetails = "Admin id $target_id";
                        $message = $action === 'activate' ? "Admin restored." : "Admin deactivated.";
                    }
                    if ($canModify) {
                        $l_conn->commit();
                        log_admin_activity($l_conn, $activityAction, $activityDetails);
                    }
                }
            } catch (Throwable $e) {
                try {
                    $l_conn->rollback();
                } catch (Throwable $ignored) {
                    error_log('[LICENSE_ADMIN_ROLLBACK_ERROR] ' . $ignored->getMessage());
                }
                $message = "Unable to update the admin account. Please try again.";
                $message_type = 'error';
            }
        }
    }
    license_server_redirect_with_flash('admins.php', $message ?: 'Invalid admin request.', $message_type);
}

$admins = $l_conn->query("SELECT * FROM admins ORDER BY id ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Team &amp; Access | Scholar Aims License Server</title>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link href="assets/style.css" rel="stylesheet">
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/inc_sidebar.php'; ?>

        <main class="main">
            <header class="page-header">
                <div>
                    <h1>Team &amp; Access</h1>
                    <span class="page-subtitle">Admin accounts for this portal</span>
                </div>
            </header>

            <?php if ($message): ?>
                <div class="toast-msg <?php echo $message_type === 'error' ? 'error' : ''; ?>" id="msgToast">
                    <i class="fas <?php echo $message_type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'; ?>"></i><?php echo $message; ?>
                </div>
                <script nonce="<?php echo htmlspecialchars(LICENSE_SERVER_CSP_NONCE); ?>">setTimeout(() => document.getElementById('msgToast')?.remove(), 5000);</script>
            <?php endif; ?>

            <div class="row g-4 mb-4">
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header">
                            <div style="display:flex; align-items:center; gap:10px;">
                                <div style="width:32px; height:32px; border-radius:8px; background:rgba(79,70,229,0.1); color:var(--primary); display:flex; align-items:center; justify-content:center; font-size:14px;">
                                    <i class="fas fa-key"></i>
                                </div>
                                <h2>Your Password</h2>
                            </div>
                        </div>
                        <div style="padding: 24px;">
                            <form method="POST">
                                <input type="hidden" name="action" value="change_password">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                <div class="mb-3">
                                    <label class="form-label fw-bold small text-muted">Current Password</label>
                                    <input type="password" name="current_password" class="form-control rounded-2" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold small text-muted">New Password</label>
                                    <input type="password" name="new_password" class="form-control rounded-2" required minlength="12">
                                </div>
                                <div class="mb-4">
                                    <label class="form-label fw-bold small text-muted">Confirm New Password</label>
                                    <input type="password" name="confirm_password" class="form-control rounded-2" required minlength="12">
                                </div>
                                <div class="mb-4">
                                    <label class="form-label fw-bold small text-muted">Access Role</label>
                                    <select name="new_admin_role" class="form-select rounded-2" required>
                                        <option value="support">Support (read-only)</option>
                                        <option value="admin">Admin (manage licenses)</option>
                                    </select>
                                </div>
                                <button type="submit" class="btn" style="background:var(--primary); color:#fff; width:100%; border:none;">Update Password</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header">
                            <div style="display:flex; align-items:center; gap:10px;">
                                <div style="width:32px; height:32px; border-radius:8px; background:rgba(34,197,94,0.1); color:#16a34a; display:flex; align-items:center; justify-content:center; font-size:14px;">
                                    <i class="fas fa-user-plus"></i>
                                </div>
                                <h2>Add Administrator</h2>
                            </div>
                        </div>
                        <div style="padding: 24px;">
                            <form method="POST">
                                <input type="hidden" name="action" value="add_admin">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                <div class="mb-3">
                                    <label class="form-label fw-bold small text-muted">Teammate Email Address</label>
                                    <div class="position-relative">
                                        <i class="fas fa-envelope text-muted" style="position:absolute; left:14px; top:12px; font-size:14px;"></i>
                                        <input type="email" name="new_email" class="form-control rounded-2" required placeholder="teammate@scholaraims.pro" style="padding-left:40px;">
                                    </div>
                                </div>
                                <div class="mb-4">
                                    <label class="form-label fw-bold small text-muted">Initial Temporary Password</label>
                                    <div class="position-relative">
                                        <i class="fas fa-lock text-muted" style="position:absolute; left:14px; top:12px; font-size:14px;"></i>
                                        <input type="password" name="new_admin_password" class="form-control rounded-2" required minlength="12" style="padding-left:40px;">
                                    </div>
                                </div>
                                <button type="submit" class="btn" style="background:#16a34a; color:#fff; width:100%; border:none; margin-top: auto;">Create Admin Account</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div style="display:flex; align-items:center; gap:10px;">
                        <div style="width:32px; height:32px; border-radius:8px; background:rgba(0,0,0,0.05); color:var(--text-muted); display:flex; align-items:center; justify-content:center; font-size:14px;">
                            <i class="fas fa-users"></i>
                        </div>
                        <h2>Admin Accounts Directory</h2>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Email Address</th>
                                <th>Account Status</th>
                                <th>Role</th>
                                <th>Last Login</th>
                                <th style="text-align:right;">Manage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($a = $admins->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <div style="display:flex; align-items:center; gap:10px;">
                                        <div class="stat-icon icon-blue" style="width:32px; height:32px; margin-bottom:0; font-size:12px;">
                                            <i class="fas fa-user-shield"></i>
                                        </div>
                                        <div class="client-name"><?php echo htmlspecialchars($a['email']); ?></div>
                                        <?php if ((int)$a['id'] === $my_id): ?><span class="badge badge-muted" style="margin-left:4px;">You</span><?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($a['is_active']): ?>
                                        <span class="badge badge-active">Active</span>
                                    <?php else: ?>
                                        <span class="badge badge-blocked">Deactivated</span>
                                    <?php endif; ?>
                                    <?php if ((int)($a['two_factor_enabled'] ?? 0) === 1): ?><span class="badge badge-active">2FA</span><?php endif; ?>
                                </td>
                                <td><span class="badge badge-muted"><?php echo htmlspecialchars(ucfirst($a['role'] ?? 'owner')); ?></span></td>
                                <td class="text-muted"><?php echo time_ago_luxe($a['last_login']); ?></td>
                                <td>
                                    <div class="action-group" style="justify-content: flex-end;">
                                         <?php if ((int)$a['id'] !== $my_id): ?>
                                             <?php if ($a['is_active']): ?>
                                                 <button data-id="<?php echo (int)$a['id']; ?>" data-action="deactivate" class="action-btn danger js-btn-admin-action" title="Deactivate"><i class="fas fa-ban"></i></button>
                                             <?php else: ?>
                                                 <button data-id="<?php echo (int)$a['id']; ?>" data-action="activate" class="action-btn success js-btn-admin-action" title="Reactivate"><i class="fas fa-check"></i></button>
                                             <?php endif; ?>
                                             <?php if ((int)($a['two_factor_enabled'] ?? 0) === 1): ?><button data-id="<?php echo (int)$a['id']; ?>" data-action="reset_two_factor" class="action-btn js-btn-admin-action" title="Reset two-factor authentication"><i class="fas fa-mobile-screen-button"></i></button><?php endif; ?>
                                             <button data-id="<?php echo (int)$a['id']; ?>" data-action="delete" class="action-btn danger js-btn-admin-action" title="Delete"><i class="fas fa-trash"></i></button>
                                         <?php else: ?>
                                            <span class="text-faint" style="font-size:12px;">—</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/confirm.js"></script>
    <script nonce="<?php echo htmlspecialchars(LICENSE_SERVER_CSP_NONCE); ?>">
        const CSRF_TOKEN = <?php echo json_encode($_SESSION['csrf_token']); ?>;
        function adminAction(id, action) {
            const actionLabels = {
                'deactivate': { msg: 'Are you sure you want to deactivate this administrator account?', title: 'Deactivate Admin', btn: 'Deactivate', danger: true },
                'activate': { msg: 'Are you sure you want to reactivate this administrator account?', title: 'Reactivate Admin', btn: 'Reactivate', danger: false },
                'delete': { msg: 'Are you sure you want to permanently delete this administrator? This action cannot be undone.', title: 'Delete Admin', btn: 'Delete Permanently', danger: true },
                'reset_two_factor': { msg: "Reset this administrator's authenticator and recovery codes? They must enroll again before accessing protected areas.", title: 'Reset Two-Factor Authentication', btn: 'Reset 2FA', danger: true }
            };
            const config = actionLabels[action] || { msg: 'Are you sure you want to perform this action?', title: 'Confirm Action', btn: 'Confirm', danger: true };

            showServerConfirm(config.msg, function() {
                const form = document.createElement('form');
                form.method = 'POST';
                const fields = { id, action, csrf_token: CSRF_TOKEN };
                for (const key in fields) {
                    const h = document.createElement('input');
                    h.type = 'hidden'; h.name = key; h.value = fields[key];
                    form.appendChild(h);
                }
                document.body.appendChild(form);
                form.submit();
            }, { title: config.title, confirmText: config.btn, isDanger: config.danger });
        }

        document.addEventListener('click', function(e) {
            const btn = e.target.closest('.js-btn-admin-action[data-id][data-action]');
            if (btn) {
                const id = btn.dataset.id;
                const action = btn.dataset.action;
                if (id && action && typeof adminAction === 'function') {
                    adminAction(id, action);
                }
            }
        });
    </script>
</body>
</html>
