<?php
require_once __DIR__ . '/config.php';
check_admin_auth();

$message = '';
$message_type = 'success';
$my_id = (int)$_SESSION['l_admin_id'];

function active_admin_count($conn) {
    $res = $conn->query("SELECT COUNT(*) as c FROM admins WHERE is_active = 1");
    return (int)($res->fetch_assoc()['c'] ?? 0);
}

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
        } elseif (strlen($new) < 10) {
            $message = "New password must be at least 10 characters.";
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

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "Enter a valid email for the new admin.";
            $message_type = 'error';
        } elseif (strlen($password) < 10) {
            $message = "New admin's password must be at least 10 characters.";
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
                $stmt = $l_conn->prepare("INSERT INTO admins (email, password_hash, is_active) VALUES (?, ?, 1)");
                $stmt->bind_param("ss", $email, $hash);
                $stmt->execute();
                $stmt->close();
                log_admin_activity($l_conn, 'admin_added', "Added admin: $email");
                $message = "Admin account created for " . htmlspecialchars($email) . ".";
            }
        }
    } elseif (in_array($action, ['deactivate', 'activate', 'delete'], true)) {
        $target_id = (int)($_POST['id'] ?? 0);

        if ($target_id === $my_id) {
            $message = "You can't " . ($action === 'delete' ? 'delete' : 'change access on') . " your own account here.";
            $message_type = 'error';
        } elseif ($action !== 'activate' && active_admin_count($l_conn) <= 1) {
            $message = "Can't remove the last active admin.";
            $message_type = 'error';
        } else {
            if ($action === 'delete') {
                $stmt = $l_conn->prepare("DELETE FROM admins WHERE id = ?");
                $stmt->bind_param("i", $target_id);
                $stmt->execute();
                $stmt->close();
                log_admin_activity($l_conn, 'admin_deleted', "Deleted admin id $target_id");
                $message = "Admin removed.";
            } else {
                $is_active = $action === 'activate' ? 1 : 0;
                $stmt = $l_conn->prepare("UPDATE admins SET is_active = ? WHERE id = ?");
                $stmt->bind_param("ii", $is_active, $target_id);
                $stmt->execute();
                $stmt->close();
                log_admin_activity($l_conn, $action === 'activate' ? 'admin_activated' : 'admin_deactivated', "Admin id $target_id");
                $message = $action === 'activate' ? "Admin restored." : "Admin deactivated.";
            }
        }
    }
}

$admins = $l_conn->query("SELECT * FROM admins ORDER BY id ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Team &amp; Access | Scholar Aims License Server</title>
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
                <script>setTimeout(() => document.getElementById('msgToast')?.remove(), 5000);</script>
            <?php endif; ?>

            <div class="card" style="margin-bottom: 20px;">
                <div class="card-header"><h2>Your Password</h2></div>
                <div style="padding: 20px 24px;">
                    <form method="POST" style="max-width: 380px;">
                        <input type="hidden" name="action" value="change_password">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Current Password</label>
                            <input type="password" name="current_password" class="form-control rounded-2" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small">New Password</label>
                            <input type="password" name="new_password" class="form-control rounded-2" required minlength="10">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control rounded-2" required minlength="10">
                        </div>
                        <button type="submit" class="btn btn-dark">Update Password</button>
                    </form>
                </div>
            </div>

            <div class="card" style="margin-bottom: 20px;">
                <div class="card-header"><h2>Admin Accounts</h2></div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Last Login</th>
                                <th style="text-align:right;">Manage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($a = $admins->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <div class="client-name"><?php echo htmlspecialchars($a['email']); ?></div>
                                    <?php if ((int)$a['id'] === $my_id): ?><span class="badge badge-muted">You</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($a['is_active']): ?>
                                        <span class="badge badge-active">Active</span>
                                    <?php else: ?>
                                        <span class="badge badge-blocked">Deactivated</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted"><?php echo time_ago_luxe($a['last_login']); ?></td>
                                <td>
                                    <div class="action-group">
                                         <?php if ((int)$a['id'] !== $my_id): ?>
                                             <?php if ($a['is_active']): ?>
                                                 <button data-id="<?php echo (int)$a['id']; ?>" data-action="deactivate" class="action-btn danger js-btn-admin-action" title="Deactivate"><i class="fas fa-ban"></i></button>
                                             <?php else: ?>
                                                 <button data-id="<?php echo (int)$a['id']; ?>" data-action="activate" class="action-btn success js-btn-admin-action" title="Reactivate"><i class="fas fa-check"></i></button>
                                             <?php endif; ?>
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

            <div class="card">
                <div class="card-header"><h2>Add Admin</h2></div>
                <div style="padding: 20px 24px;">
                    <form method="POST" style="max-width: 380px;">
                        <input type="hidden" name="action" value="add_admin">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Email</label>
                            <input type="email" name="new_email" class="form-control rounded-2" required placeholder="teammate@scholaraims.pro">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Temporary Password</label>
                            <input type="password" name="new_admin_password" class="form-control rounded-2" required minlength="10">
                        </div>
                        <button type="submit" class="btn btn-dark">Create Admin</button>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/confirm.js"></script>
    <script>
        const CSRF_TOKEN = <?php echo json_encode($_SESSION['csrf_token']); ?>;
        function adminAction(id, action) {
            const actionLabels = {
                'deactivate': { msg: 'Are you sure you want to deactivate this administrator account?', title: 'Deactivate Admin', btn: 'Deactivate', danger: true },
                'activate': { msg: 'Are you sure you want to reactivate this administrator account?', title: 'Reactivate Admin', btn: 'Reactivate', danger: false },
                'delete': { msg: 'Are you sure you want to permanently delete this administrator? This action cannot be undone.', title: 'Delete Admin', btn: 'Delete Permanently', danger: true }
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
