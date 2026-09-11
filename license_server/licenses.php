<?php
require_once __DIR__ . '/config.php';
check_admin_auth();
license_server_require_role(['owner', 'admin']);

// ---- Management actions ---------------------------------------------------
$flash = license_server_take_flash('licenses.php');
$message = (string)($flash['message'] ?? '');
$message_type = (string)($flash['type'] ?? 'success');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verify_csrf_or_die();

    if ($_POST['action'] === 'generate') {
        $email = trim($_POST['customer_email'] ?? '');
        $type = trim($_POST['license_type'] ?? '');
        $expires = trim($_POST['expires'] ?? '');
        $allowed_types = ['single', 'extended', 'developer'];
        $allowed_expires = ['lifetime', '1 year', '6 months'];

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "Please enter a valid customer email.";
            $message_type = 'error';
        } elseif (!in_array($type, $allowed_types, true) || !in_array($expires, $allowed_expires, true)) {
            $message = "Invalid license type or expiration.";
            $message_type = 'error';
        } else {
            $key = generate_secure_license_key();
            $custom_token = trim($_POST['activation_token'] ?? '');
            $raw_activation_token = $custom_token !== '' ? $custom_token : ('ACT-' . strtoupper(bin2hex(random_bytes(6))));
            $hashed_activation_token = password_hash($raw_activation_token, PASSWORD_DEFAULT);

            $stmt = $l_conn->prepare("INSERT INTO licenses (license_key, email, license_type, expires, status, activation_token) VALUES (?, ?, ?, ?, 'active', ?)");
            $stmt->bind_param("sssss", $key, $email, $type, $expires, $hashed_activation_token);

            if ($stmt->execute()) {
                $message = "License generated: " . htmlspecialchars($key)
                    . " | Activation Secret: " . htmlspecialchars($raw_activation_token)
                    . " (customer: " . htmlspecialchars($email) . ")";
                log_admin_activity($l_conn, 'license_generated', "$key for $email (with activation secret)");

                $subject = "Your " . APP_NAME . " License Key & Activation Secret";
                $body = "Hello,\n\nYour license for " . APP_NAME . " has been generated:\n\n"
                      . "License Key: $key\n"
                      . "Activation Secret: $raw_activation_token\n"
                      . "Type: $type\n"
                      . "Expires: $expires\n\n"
                      . "Please keep both the License Key and Activation Secret safe. Both are required when activating your installation.\n\n"
                      . "Thank you!";
                $headers = "From: " . APP_MAIL_FROM . "\r\nReply-To: " . APP_MAIL_SUPPORT;
                @mail($email, $subject, $body, $headers);
            } else {
                $message = "Error generating license. Please try again.";
                $message_type = 'error';
            }
            $stmt->close();
        }
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $allowed_actions = ['block', 'active', 'unflag', 'reset', 'delete'];

        if ($id > 0 && in_array($_POST['action'], $allowed_actions, true)) {
            switch ($_POST['action']) {
                case 'block':
                    $stmt = $l_conn->prepare("UPDATE licenses SET status = 'blocked' WHERE id = ?");
                    $stmt->bind_param("i", $id);
                    $stmt->execute();
                    log_admin_activity($l_conn, 'license_blocked', "License id $id");
                    $message = "License access suspended.";
                    break;
                case 'active':
                    $stmt = $l_conn->prepare("UPDATE licenses SET status = 'active' WHERE id = ?");
                    $stmt->bind_param("i", $id);
                    $stmt->execute();
                    log_admin_activity($l_conn, 'license_restored', "License id $id");
                    $message = "License access restored.";
                    break;
                case 'unflag':
                    $stmt = $l_conn->prepare("UPDATE licenses SET is_flagged = 0, collision_count = 0 WHERE id = ?");
                    $stmt->bind_param("i", $id);
                    $stmt->execute();
                    log_admin_activity($l_conn, 'license_unflagged', "License id $id");
                    $message = "Collision flag cleared.";
                    break;
                case 'reset':
                    $new_raw_token = 'ACT-' . strtoupper(bin2hex(random_bytes(6)));
                    $new_hashed_token = password_hash($new_raw_token, PASSWORD_DEFAULT);
                    $stmt = $l_conn->prepare("UPDATE licenses SET domain = NULL, instance_id = NULL, ip_address = NULL, activation_date = NULL, last_check = NULL, institution_name = NULL, is_flagged = 0, collision_count = 0, activation_token = ? WHERE id = ?");
                    $stmt->bind_param("si", $new_hashed_token, $id);
                    $stmt->execute();
                    log_admin_activity($l_conn, 'license_assignment_reset', "License id $id assignment reset (new activation secret generated)");
                    $message = "License assignment cleared. New Activation Secret: " . htmlspecialchars($new_raw_token) . " (deliver to customer to authorize transfer).";
                    break;
                case 'delete':
                    $stmt = $l_conn->prepare("DELETE FROM licenses WHERE id = ? AND (domain IS NULL OR domain = '' OR email LIKE 'DEV_TEST_%')");
                    $stmt->bind_param("i", $id);
                    $stmt->execute();
                    if ($stmt->affected_rows === 1) {
                        log_admin_activity($l_conn, 'license_deleted', "License id $id");
                        $message = "License record deleted.";
                    } else {
                        $message = "Only unassigned or test licenses can be deleted.";
                        $message_type = 'error';
                    }
                    break;
            }
            if (isset($stmt)) $stmt->close();
        } else {
            $message = "Invalid request.";
            $message_type = 'error';
        }
    }
    license_server_redirect_with_flash('licenses.php', $message ?: 'Invalid license request.', $message_type);
}

// ---- Search, filter & pagination ------------------------------------------
$search = $_GET['search'] ?? '';
if (strlen($search) > 100) $search = substr($search, 0, 100);
$filter = $_GET['filter'] ?? 'all';

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 20;
$offset = ($page - 1) * $per_page;

$where = "1=1";
$params = [];
$types = "";

$like_search = "%$search%";
if ($search !== '') {
    $where .= " AND (license_key LIKE ? OR domain LIKE ? OR email LIKE ?)";
    $params[] = &$like_search;
    $params[] = &$like_search;
    $params[] = &$like_search;
    $types .= "sss";
}
if ($filter === 'active')  $where .= " AND status = 'active'";
if ($filter === 'blocked') $where .= " AND status = 'blocked'";
if ($filter === 'flagged') $where .= " AND is_flagged = 1";

// total count for pagination
$count_stmt = $l_conn->prepare("SELECT COUNT(*) as count FROM licenses WHERE $where");
if (!empty($params)) {
    array_unshift($params, $types);
    call_user_func_array([$count_stmt, 'bind_param'], $params);
    array_shift($params);
}
$count_stmt->execute();
$total_rows = (int)($count_stmt->get_result()->fetch_assoc()['count'] ?? 0);
$count_stmt->close();
$total_pages = max(1, (int)ceil($total_rows / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$stmt = $l_conn->prepare("SELECT * FROM licenses WHERE $where ORDER BY id DESC LIMIT ? OFFSET ?");
$bind_types = $types . "ii";
$bind_params = $params;
$bind_params[] = &$per_page;
$bind_params[] = &$offset;
array_unshift($bind_params, $bind_types);
call_user_func_array([$stmt, 'bind_param'], $bind_params);
$stmt->execute();
$result = $stmt->get_result();

$qs = 'filter=' . urlencode($filter) . '&search=' . urlencode($search);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>License Manager | Scholar Aims License Server</title>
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
                    <h1>License Manager</h1>
                    <span class="page-subtitle">All issued license keys</span>
                </div>
                <button class="btn btn-dark" data-bs-toggle="modal" data-bs-target="#generateModal">
                    <i class="fas fa-plus"></i> Issue New License
                </button>
            </header>

            <?php if ($message): ?>
                <div class="toast-msg <?php echo $message_type === 'error' ? 'error' : ''; ?>" id="msgToast">
                    <i class="fas <?php echo $message_type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'; ?>"></i><?php echo $message; ?>
                </div>
                <script nonce="<?php echo htmlspecialchars(LICENSE_SERVER_CSP_NONCE); ?>">setTimeout(() => document.getElementById('msgToast')?.remove(), 5000);</script>
            <?php endif; ?>

            <div class="card">
                <div class="filter-bar">
                    <div class="filter-group">
                        <a href="?filter=all&search=<?php echo urlencode($search); ?>" class="btn-filter <?php echo $filter === 'all' ? 'active' : ''; ?>">All</a>
                        <a href="?filter=active&search=<?php echo urlencode($search); ?>" class="btn-filter <?php echo $filter === 'active' ? 'active' : ''; ?>">Active</a>
                        <a href="?filter=flagged&search=<?php echo urlencode($search); ?>" class="btn-filter <?php echo $filter === 'flagged' ? 'active' : ''; ?>">Flagged</a>
                        <a href="?filter=blocked&search=<?php echo urlencode($search); ?>" class="btn-filter <?php echo $filter === 'blocked' ? 'active' : ''; ?>">Blocked</a>
                    </div>
                    <form action="licenses.php" method="GET">
                        <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
                        <input type="text" name="search" class="search-input" placeholder="Search email, key, or domain..." value="<?php echo htmlspecialchars($search); ?>">
                    </form>
                </div>

                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Customer &amp; Key</th>
                                <th>Type / Expires</th>
                                <th>Domain</th>
                                <th style="text-align:right;">Heartbeat</th>
                                <th style="text-align:right;">Manage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($result->num_rows > 0): ?>
                                <?php while ($row = $result->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <div class="client-name"><?php echo htmlspecialchars($row['email']); ?></div>
                                        <span class="client-key"><?php echo htmlspecialchars($row['license_key']); ?></span>
                                        <?php if ($row['is_flagged']): ?> <span class="badge badge-flag">Flagged</span><?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="font-weight:600; font-size:12px; text-transform:uppercase;"><?php echo htmlspecialchars($row['license_type']); ?></div>
                                        <div class="text-faint" style="font-size:11px;"><?php echo htmlspecialchars($row['expires']); ?></div>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['domain'])): ?>
                                            <a href="https://<?php echo htmlspecialchars($row['domain']); ?>" target="_blank" rel="noopener" style="text-decoration:none; font-weight:600;">
                                                <?php echo htmlspecialchars($row['domain']); ?>
                                            </a>
                                            <div class="text-faint" style="font-size:10px;"><?php echo htmlspecialchars($row['ip_address'] ?? ''); ?></div>
                                        <?php else: ?>
                                            <span class="badge badge-muted">Awaiting activation</span>
                                            <?php if (!empty($row['activation_token'])): ?>
                                                <div class="text-faint" style="font-size:10px; color:#10b981; margin-top:3px;"><i class="fas fa-shield-halved"></i> PIN Protected</div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right;">
                                        <?php if ($row['status'] === 'active'): ?>
                                            <span class="text-muted"><?php echo time_ago_luxe($row['last_check']); ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-blocked">Disabled</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="action-group">
                                            <?php if ($row['is_flagged']): ?>
                                                <button data-id="<?php echo (int)$row['id']; ?>" data-action="unflag" class="action-btn js-btn-license-action" title="Clear flag"><i class="fas fa-flag"></i></button>
                                            <?php endif; ?>
                                            <?php if ($row['status'] === 'active'): ?>
                                                <button data-id="<?php echo (int)$row['id']; ?>" data-action="block" class="action-btn danger js-btn-license-action" title="Block"><i class="fas fa-ban"></i></button>
                                            <?php else: ?>
                                                <button data-id="<?php echo (int)$row['id']; ?>" data-action="active" class="action-btn success js-btn-license-action" title="Restore"><i class="fas fa-check"></i></button>
                                            <?php endif; ?>
                                            <?php if (!empty($row['domain'])): ?>
                                                <button data-id="<?php echo (int)$row['id']; ?>" data-action="reset" class="action-btn js-btn-license-action" title="Reset assignment"><i class="fas fa-rotate-left"></i></button>
                                            <?php endif; ?>
                                            <button data-id="<?php echo (int)$row['id']; ?>" data-action="delete" class="action-btn danger js-btn-license-action" title="Delete"><i class="fas fa-trash"></i></button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="empty-state">No licenses found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                <div class="pagination-bar">
                    <span><?php echo $total_rows; ?> license<?php echo $total_rows === 1 ? '' : 's'; ?> total &middot; page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
                    <div class="pagination-links">
                        <a class="page-link <?php echo $page <= 1 ? 'disabled' : ''; ?>" href="?<?php echo $qs; ?>&page=<?php echo max(1, $page - 1); ?>">Prev</a>
                        <a class="page-link <?php echo $page >= $total_pages ? 'disabled' : ''; ?>" href="?<?php echo $qs; ?>&page=<?php echo min($total_pages, $page + 1); ?>">Next</a>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- Generate License Modal -->
    <div class="modal fade" id="generateModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-3 border-0">
                <form method="POST">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold">Issue New License Key</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body py-4">
                        <input type="hidden" name="action" value="generate">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Customer Email</label>
                            <input type="email" name="customer_email" class="form-control rounded-3" required placeholder="customer@example.com">
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold small">License Type</label>
                                <select name="license_type" class="form-select rounded-3">
                                    <option value="single">Single Domain</option>
                                    <option value="extended">Extended</option>
                                    <option value="developer">Developer</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold small">Expiration</label>
                                <select name="expires" class="form-select rounded-3">
                                    <option value="lifetime">Lifetime</option>
                                    <option value="1 year">1 Year</option>
                                    <option value="6 months">6 Months</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Activation Secret / PIN (Optional)</label>
                            <input type="text" name="activation_token" class="form-control rounded-3" placeholder="Leave blank to auto-generate (e.g. ACT-XXXXXX)">
                            <div class="form-text" style="font-size:11px;">Out-of-band secret required to activate the license on customer server.</div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Generate &amp; Email</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/confirm.js"></script>
    <script nonce="<?php echo htmlspecialchars(LICENSE_SERVER_CSP_NONCE); ?>">
        const CSRF_TOKEN = <?php echo json_encode($_SESSION['csrf_token']); ?>;
        function licenseAction(id, action) {
            const actionLabels = {
                'block': { msg: 'Are you sure you want to suspend this license key? The client instance will lose access on its next check.', title: 'Suspend License', btn: 'Suspend Key', danger: true },
                'active': { msg: 'Are you sure you want to reactivate this license key?', title: 'Reactivate License', btn: 'Activate Key', danger: false },
                'unflag': { msg: 'Clear the domain mismatch flag for this license key?', title: 'Clear Flag', btn: 'Clear Flag', danger: false },
                'reset': { msg: 'Clear this license assignment? The customer will need to activate the key again on the new portal.', title: 'Reset Assignment', btn: 'Clear Assignment', danger: true },
                'delete': { msg: 'Are you sure you want to permanently delete this license record? This cannot be undone.', title: 'Delete License', btn: 'Delete Permanently', danger: true }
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
            const btn = e.target.closest('.js-btn-license-action[data-id][data-action]');
            if (btn) {
                const id = btn.dataset.id;
                const action = btn.dataset.action;
                if (id && action && typeof licenseAction === 'function') {
                    licenseAction(id, action);
                }
            }
        });
    </script>
</body>
</html>
