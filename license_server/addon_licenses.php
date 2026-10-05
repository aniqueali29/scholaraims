<?php
require_once __DIR__ . '/config.php';
check_admin_auth();
license_server_require_role(['owner', 'admin']);

function newAddonKey($slug): string {
    $prefix = 'SA-' . strtoupper(substr(str_replace('_', '', $slug), 0, 3));
    return $prefix . '-' . strtoupper(bin2hex(random_bytes(4))) . '-' . strtoupper(bin2hex(random_bytes(4)));
}

$flash = license_server_take_flash('addon_licenses.php');
$message = (string)($flash['message'] ?? '');
$messageType = (string)($flash['type'] ?? 'success');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $action = $_POST['action'] ?? '';
    if ($action === 'issue') {
        $email = strtolower(trim((string)($_POST['customer_email'] ?? '')));
        $expires = trim((string)($_POST['expires_at'] ?? ''));
        $addon_slug = trim((string)($_POST['addon_slug'] ?? ''));
        
        if (empty($addon_slug)) {
            $message = 'Please select an add-on type.';
            $messageType = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Select the email used for an active portal license.';
            $messageType = 'error';
        } elseif ($expires !== '' && !DateTime::createFromFormat('Y-m-d', $expires)) {
            $message = 'Enter a valid expiry date.';
            $messageType = 'error';
        } else {
            $slugCheck = $l_conn->prepare("SELECT name FROM addons WHERE slug = ? LIMIT 1");
            $slugCheck->bind_param('s', $addon_slug);
            $slugCheck->execute();
            $addonData = $slugCheck->get_result()->fetch_assoc();
            $slugCheck->close();

            if (!$addonData) {
                $message = 'Invalid add-on selected.';
                $messageType = 'error';
            } else {
                $isLicensedCustomer = has_active_portal_license($l_conn, $email);
                
                if (!$isLicensedCustomer) {
                    $message = 'No active portal license was found for that email.';
                    $messageType = 'error';
                } else {
                    $key = newAddonKey($addon_slug);
                    $rawActivationToken = 'ACT-' . strtoupper(bin2hex(random_bytes(6)));
                    $hashedActivationToken = password_hash($rawActivationToken, PASSWORD_DEFAULT);
                    $expiryValue = $expires !== '' ? $expires . ' 23:59:59' : null;
                    $stmt = $l_conn->prepare('INSERT INTO addon_licenses (license_key, addon_slug, customer_email, expires_at, activation_token) VALUES (?, ?, ?, ?, ?)');
                    $stmt->bind_param('sssss', $key, $addon_slug, $email, $expiryValue, $hashedActivationToken);
                    if ($stmt->execute()) {
                        $message = htmlspecialchars($addonData['name']) . ' key issued: ' . htmlspecialchars($key) . ' | Activation Secret: ' . htmlspecialchars($rawActivationToken) . ' (shown once)';
                        log_admin_activity($l_conn, 'addon_license_issued', $addonData['name'] . ' key issued for ' . $email);
                    } else { 
                        $message = 'Could not issue the add-on key.'; 
                        $messageType = 'error'; 
                    }
                    $stmt->close();
                }
            }
        }
    } elseif (in_array($action, ['block', 'active', 'delete', 'reset'], true)) {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id) {
            if ($action === 'delete') $stmt = $l_conn->prepare('DELETE FROM addon_licenses WHERE id = ?');
            elseif ($action === 'reset') {
                $rawActivationToken = 'ACT-' . strtoupper(bin2hex(random_bytes(6)));
                $hashedActivationToken = password_hash($rawActivationToken, PASSWORD_DEFAULT);
                $stmt = $l_conn->prepare('UPDATE addon_licenses SET domain = NULL, app_instance_id = NULL, institution_id = NULL, activation_date = NULL, last_check = NULL, activation_token = ? WHERE id = ?');
                $stmt->bind_param('si', $hashedActivationToken, $id);
            }
            else { $status = $action === 'block' ? 'blocked' : 'active'; $stmt = $l_conn->prepare('UPDATE addon_licenses SET status = ? WHERE id = ?'); $stmt->bind_param('si', $status, $id); }
            if ($action === 'delete') $stmt->bind_param('i', $id);
            $stmt->execute(); $stmt->close();
            if ($action === 'delete') $message = 'Add-on key deleted.';
            elseif ($action === 'reset') $message = 'Add-on key assignment reset. New Activation Secret: ' . htmlspecialchars($rawActivationToken) . ' (shown once)';
            else $message = 'Add-on key updated.';
            log_admin_activity($l_conn, 'addon_license_' . $action, 'Add-on key id ' . $id);
        } else {
            $message = 'Invalid add-on key request.';
            $messageType = 'error';
        }
    }
    license_server_redirect_with_flash('addon_licenses.php', $message ?: 'Invalid add-on license request.', $messageType);
}

$search = $_GET['search'] ?? '';
if (strlen($search) > 100) $search = substr($search, 0, 100);

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 20;

$where = "1=1";
$params = [];
$types = "";

$like_search = "%$search%";
if ($search !== '') {
    $where .= " AND (al.license_key LIKE ? OR al.domain LIKE ? OR al.customer_email LIKE ? OR al.app_instance_id LIKE ?)";
    $params[] = &$like_search;
    $params[] = &$like_search;
    $params[] = &$like_search;
    $params[] = &$like_search;
    $types .= "ssss";
}

$count_stmt = $l_conn->prepare("SELECT COUNT(*) as count FROM addon_licenses al WHERE $where");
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

$stmt = $l_conn->prepare("SELECT al.*, a.name as addon_name FROM addon_licenses al LEFT JOIN addons a ON al.addon_slug = a.slug WHERE $where ORDER BY al.id DESC LIMIT ? OFFSET ?");
$bind_types = $types . "ii";
$bind_params = $params;
$bind_params[] = &$per_page;
$bind_params[] = &$offset;
array_unshift($bind_params, $bind_types);
call_user_func_array([$stmt, 'bind_param'], $bind_params);
$stmt->execute();
$result = $stmt->get_result();

$qs = 'search=' . urlencode($search);
$customerEmails = $l_conn->query("SELECT DISTINCT email FROM licenses WHERE status = 'active' AND email IS NOT NULL AND email <> '' AND (expires = 'lifetime' OR activation_date IS NULL OR (expires = '1 year' AND DATE_ADD(activation_date, INTERVAL 1 YEAR) > NOW()) OR (expires = '6 months' AND DATE_ADD(activation_date, INTERVAL 6 MONTH) > NOW())) ORDER BY email ASC");

$addonsRes = $l_conn->query("SELECT slug, name FROM addons ORDER BY name ASC");
$availableAddons = [];
while ($row = $addonsRes->fetch_assoc()) {
    $availableAddons[] = $row;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Addon Licenses | ScholarAIMS</title>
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
                    <h1>Addon Licenses</h1>
                    <span class="page-subtitle">Issue and manage paid feature keys</span>
                </div>
            </header>

            <?php if ($message): ?>
                <div class="toast-msg <?= $messageType === 'error' ? 'error' : '' ?>"><?= $message ?></div>
                <script nonce="<?= htmlspecialchars(LICENSE_SERVER_CSP_NONCE) ?>">setTimeout(() => document.querySelector('.toast-msg')?.remove(), 5000);</script>
            <?php endif; ?>

            <div class="card mb-4">
                <div class="card-header">
                    <h2>Issue Add-on Key</h2>
                </div>
                <div class="card-body">
                    <form method="post" class="row g-3">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="issue">
                        <div class="col-md-3">
                            <label class="form-label">Add-on Type</label>
                            <select class="form-select" name="addon_slug" required>
                                <option value="">-- Select --</option>
                                <?php foreach ($availableAddons as $a): ?>
                                    <option value="<?= htmlspecialchars($a['slug']) ?>"><?= htmlspecialchars($a['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Portal License Customer</label>
                            <input class="form-control" type="email" name="customer_email" list="portalLicenseEmails" placeholder="Search licensed customer email" required>
                            <datalist id="portalLicenseEmails">
                                <?php while ($customer = $customerEmails->fetch_assoc()): ?>
                                    <option value="<?= htmlspecialchars($customer['email']) ?>"></option>
                                <?php endwhile; ?>
                            </datalist>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Expiry (optional)</label>
                            <input class="form-control" type="date" name="expires_at">
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button class="btn btn-dark w-100" type="submit"><i class="fas fa-key me-1"></i> Issue Key</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="filter-bar" style="border-bottom: none;">
                    <div class="filter-group" style="align-items: center; gap: 15px;">
                        <div style="width:40px; height:40px; border-radius:10px; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-size:16px; box-shadow: 0 4px 12px rgba(79,70,229,0.2);">
                            <i class="fas fa-magnifying-glass"></i>
                        </div>
                        <div>
                            <div style="font-weight:700; font-size:15px; color:var(--text);">Search Add-on Licenses</div>
                            <div class="text-faint" style="font-size:12px; margin-top:2px;">Find licenses by email, key, or domain</div>
                        </div>
                    </div>
                    <form action="addon_licenses.php" method="GET">
                        <div style="position:relative;">
                            <i class="fas fa-magnifying-glass text-muted" style="position:absolute; left:14px; top:12px; font-size:14px;"></i>
                            <input type="text" name="search" class="search-input" placeholder="Search email, key, or domain..." value="<?php echo htmlspecialchars($search); ?>" style="width: 320px; padding-left: 40px;">
                        </div>
                    </form>
                </div>

                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Key / Customer</th>
                                <th>Assignment</th>
                                <th>Instance ID</th>
                                <th>Expiry</th>
                                <th>Status</th>
                                <th style="text-align:right;">Manage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($result->num_rows > 0): ?>
                                <?php while ($row = $result->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($row['license_key']) ?></strong>
                                        <div class="text-faint">
                                            <span class="badge" style="background:#e2e8f0;color:#475569;margin-right:4px;font-size:0.75rem;padding:0.2rem 0.4rem;font-weight:600;"><?= htmlspecialchars($row['addon_name'] ?: $row['addon_slug']) ?></span>
                                            <?= htmlspecialchars($row['customer_email'] ?: 'No email recorded') ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?= $row['domain'] ? htmlspecialchars($row['domain']) . ' / Inst. ' . (int)$row['institution_id'] : '<span class="badge badge-muted">Awaiting activation</span>' ?>
                                    </td>
                                    <td>
                                        <?= $row['app_instance_id'] ? '<code>' . htmlspecialchars($row['app_instance_id']) . '</code>' : '-' ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($row['expires_at'] ?: 'Lifetime') ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= $row['status'] === 'active' ? 'badge-success' : 'badge-blocked' ?>"><?= htmlspecialchars($row['status']) ?></span>
                                    </td>
                                    <td style="text-align:right;">
                                        <div class="action-group">
                                            <?php if (!empty($row['domain'])): ?>
                                                <button data-id="<?= (int)$row['id'] ?>" data-action="reset" class="action-btn js-btn-license-action" title="Reset Assignment"><i class="fas fa-rotate-left"></i></button>
                                            <?php endif; ?>
                                            <?php if ($row['status'] === 'active'): ?>
                                                <button data-id="<?= (int)$row['id'] ?>" data-action="block" class="action-btn danger js-btn-license-action" title="Block"><i class="fas fa-ban"></i></button>
                                            <?php else: ?>
                                                <button data-id="<?= (int)$row['id'] ?>" data-action="active" class="action-btn success js-btn-license-action" title="Restore"><i class="fas fa-check"></i></button>
                                            <?php endif; ?>
                                            <button data-id="<?= (int)$row['id'] ?>" data-action="delete" class="action-btn danger js-btn-license-action" title="Delete"><i class="fas fa-trash"></i></button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="6" class="empty-state">No addon licenses found.</td></tr>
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

    <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/confirm.js"></script>
    <script nonce="<?= htmlspecialchars(LICENSE_SERVER_CSP_NONCE) ?>">
        const CSRF_TOKEN = <?php echo json_encode($_SESSION['csrf_token']); ?>;
        function licenseAction(id, action) {
            const actionLabels = {
                'block': { msg: 'Are you sure you want to suspend this add-on key?', title: 'Suspend Add-on', btn: 'Suspend Key', danger: true },
                'active': { msg: 'Are you sure you want to reactivate this add-on key?', title: 'Reactivate Add-on', btn: 'Activate Key', danger: false },
                'reset': { msg: 'Are you sure you want to reset this assignment? This clears the domain and instance binding.', title: 'Reset Assignment', btn: 'Reset Assignment', danger: true },
                'delete': { msg: 'Are you sure you want to permanently delete this add-on record? This cannot be undone.', title: 'Delete Add-on', btn: 'Delete Permanently', danger: true }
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
