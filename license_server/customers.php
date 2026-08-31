<?php
require_once __DIR__ . '/config.php';
check_admin_auth();

$search_email = trim($_GET['email'] ?? '');
if (strlen($search_email) > 191) $search_email = substr($search_email, 0, 191);

$portal_licenses = [];
$addon_licenses = [];
$activity_logs = [];

if ($search_email !== '') {
    // 1. Portal Licenses
    $stmt = $l_conn->prepare("SELECT * FROM licenses WHERE email = ? ORDER BY id DESC");
    $stmt->bind_param("s", $search_email);
    $stmt->execute();
    $portal_licenses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // 2. Add-on Licenses
    $stmt = $l_conn->prepare("
        SELECT al.*, a.name as addon_name 
        FROM addon_licenses al 
        LEFT JOIN addons a ON al.addon_slug = a.slug 
        WHERE al.customer_email = ? 
        ORDER BY al.id DESC
    ");
    $stmt->bind_param("s", $search_email);
    $stmt->execute();
    $addon_licenses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // 3. Activity Logs (where email is in details, admin_email, or involves specific license IDs)
    $patterns = ["%$search_email%"];
    foreach ($portal_licenses as $l) {
        $patterns[] = "License id {$l['id']}";
        $patterns[] = "License id {$l['id']} %";
    }
    foreach ($addon_licenses as $l) {
        $patterns[] = "Add-on key id {$l['id']}";
        $patterns[] = "Add-on key id {$l['id']} %";
    }

    $conditions = ["admin_email = ?"];
    $types = "s";
    $binds = [&$types, &$search_email];

    foreach ($patterns as $i => $p) {
        $conditions[] = "details LIKE ?";
        $types .= "s";
        $binds[] = &$patterns[$i];
    }

    $where_sql = implode(" OR ", $conditions);
    $stmt = $l_conn->prepare("SELECT * FROM admin_activity_log WHERE $where_sql ORDER BY id DESC LIMIT 100");
    call_user_func_array([$stmt, 'bind_param'], $binds);
    $stmt->execute();
    $activity_logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    // Show recent customers when no email is searched
    $recent_customers_stmt = $l_conn->query("
        SELECT email, 
               MAX(institution_name) as institution_name,
               MAX(created_at) as latest_activity, 
               COUNT(*) as total_licenses 
        FROM licenses 
        GROUP BY email 
        ORDER BY latest_activity DESC 
        LIMIT 20
    ");
    $recent_customers = [];
    if ($recent_customers_stmt) {
        while ($row = $recent_customers_stmt->fetch_assoc()) {
            if (!empty($row['email'])) {
                $recent_customers[] = $row;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Institutions Directory | Scholar Aims License Server</title>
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
                    <h1>Institutions Directory</h1>
                    <span class="page-subtitle">Unified view of institutional licenses, add-ons, and activity</span>
                </div>
            </header>

            <div class="card" style="margin-bottom: 24px;">
                <div class="filter-bar" style="border-bottom: none;">
                    <div class="filter-group" style="align-items: center; gap: 15px;">
                        <div style="width:40px; height:40px; border-radius:10px; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-size:16px; box-shadow: 0 4px 12px rgba(79,70,229,0.2);">
                            <i class="fas fa-magnifying-glass"></i>
                        </div>
                        <div>
                            <div style="font-weight:700; font-size:15px; color:var(--text);">Global Lookup</div>
                            <div class="text-faint" style="font-size:12px; margin-top:2px;">Find a customer by exact email address</div>
                        </div>
                    </div>
                    <form method="GET" action="customers.php">
                        <div style="position:relative;">
                            <i class="fas fa-envelope text-muted" style="position:absolute; left:14px; top:12px; font-size:14px;"></i>
                            <input type="email" name="email" class="search-input" placeholder="Enter customer email..." value="<?php echo htmlspecialchars($search_email); ?>" required style="width: 320px; padding-left: 40px;">
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($search_email !== ''): ?>
                <?php
                $inst_name = 'Unknown Institution';
                if (!empty($portal_licenses) && !empty($portal_licenses[0]['institution_name'])) {
                    $inst_name = $portal_licenses[0]['institution_name'];
                }
                ?>
                <div style="display:flex; align-items:center; gap:15px; margin-bottom: 24px; padding: 15px 20px; background: rgba(79,70,229,0.05); border-radius: 12px;">
                    <div style="width:48px; height:48px; border-radius:12px; background:rgba(79,70,229,0.1); color:var(--primary); display:flex; align-items:center; justify-content:center; font-size:20px;">
                        <i class="fas fa-school"></i>
                    </div>
                    <div>
                        <h2 style="margin:0; font-size: 20px; font-weight: 700; color:var(--text);"><?php echo htmlspecialchars($inst_name); ?></h2>
                        <div class="text-muted" style="font-size:13px; margin-top:4px;"><i class="fas fa-envelope" style="margin-right:5px;"></i> <?php echo htmlspecialchars($search_email); ?></div>
                    </div>
                </div>
                <div style="margin-bottom: 30px;">
                    <h3 style="font-size: 16px; margin-bottom: 15px;"><i class="fas fa-key text-faint" style="margin-right:8px;"></i> Portal Licenses</h3>
                    <?php if (empty($portal_licenses)): ?>
                        <div class="card"><div class="empty-state">No portal licenses found for this customer.</div></div>
                    <?php else: ?>
                        <div class="card">
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>License Key</th>
                                            <th>Type &amp; Expiry</th>
                                            <th>Domain / Binding</th>
                                            <th>Status</th>
                                            <th style="text-align:right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($portal_licenses as $row): ?>
                                        <tr>
                                            <td>
                                                <span class="client-key"><?php echo htmlspecialchars($row['license_key']); ?></span>
                                                <div class="text-faint" style="font-size:11px; margin-top:2px;">Issued: <?php echo date('M d, Y', strtotime($row['created_at'])); ?></div>
                                            </td>
                                            <td>
                                                <div style="font-weight:600; font-size:12px; text-transform:uppercase;"><?php echo htmlspecialchars($row['license_type']); ?></div>
                                                <div class="text-faint" style="font-size:11px;">
                                                    Expires: <?php echo htmlspecialchars($row['expires']); ?>
                                                    <?php if ($row['activation_date']) echo " (Activated)"; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ($row['domain']): ?>
                                                    <strong><?php echo htmlspecialchars($row['domain']); ?></strong>
                                                <?php else: ?>
                                                    <span class="badge badge-muted">Unbound</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($row['status'] === 'active'): ?>
                                                    <span class="badge badge-active">Active</span>
                                                <?php else: ?>
                                                    <span class="badge badge-blocked">Blocked</span>
                                                <?php endif; ?>
                                                <?php if ($row['is_flagged']) echo '<span class="badge badge-flag">Flagged</span>'; ?>
                                            </td>
                                            <td style="text-align:right;">
                                                <a href="licenses.php?filter=all&search=<?php echo urlencode($row['license_key']); ?>" class="action-btn" style="text-decoration:none; padding:4px 8px; font-size:12px; width:auto; border-radius:4px; display:inline-block; font-weight:600; color:var(--primary);">Manage <i class="fas fa-chevron-right" style="margin-left:5px; font-size:10px;"></i></a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div style="margin-bottom: 30px;">
                    <h3 style="font-size: 16px; margin-bottom: 15px;"><i class="fas fa-puzzle-piece text-faint" style="margin-right:8px;"></i> Add-on Licenses</h3>
                    <?php if (empty($addon_licenses)): ?>
                        <div class="card"><div class="empty-state">No add-ons found for this customer.</div></div>
                    <?php else: ?>
                        <div class="card">
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>License Key</th>
                                            <th>Add-on Name</th>
                                            <th>Domain Binding</th>
                                            <th>Expiry</th>
                                            <th>Status</th>
                                            <th style="text-align:right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($addon_licenses as $row): ?>
                                        <tr>
                                            <td>
                                                <span class="client-key text-faint" style="font-size:11px;"><?php echo htmlspecialchars($row['license_key']); ?></span>
                                            </td>
                                            <td><strong><?php echo htmlspecialchars($row['addon_name']); ?></strong></td>
                                            <td>
                                                <?php if ($row['domain']): ?>
                                                    <strong><?php echo htmlspecialchars($row['domain']); ?></strong>
                                                <?php else: ?>
                                                    <span class="badge badge-muted">Unbound</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php echo $row['expires_at'] ? date('M d, Y', strtotime($row['expires_at'])) : 'Lifetime'; ?>
                                            </td>
                                            <td>
                                                <?php if ($row['status'] === 'active'): ?>
                                                    <span class="badge badge-active">Active</span>
                                                <?php else: ?>
                                                    <span class="badge badge-blocked">Blocked</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align:right;">
                                                <a href="addon_licenses.php?filter=all&search=<?php echo urlencode($row['license_key']); ?>" class="action-btn" style="text-decoration:none; padding:4px 8px; font-size:12px; width:auto; border-radius:4px; display:inline-block; font-weight:600; color:var(--primary);">Manage <i class="fas fa-chevron-right" style="margin-left:5px; font-size:10px;"></i></a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div>
                    <h3 style="font-size: 16px; margin-bottom: 15px;"><i class="fas fa-clock-rotate-left text-faint" style="margin-right:8px;"></i> Activity Log</h3>
                    <?php if (empty($activity_logs)): ?>
                        <div class="card"><div class="empty-state">No activity found for this customer.</div></div>
                    <?php else: ?>
                        <div class="card">
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Timestamp</th>
                                            <th>Action</th>
                                            <th>Details</th>
                                            <th>Admin / Origin</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($activity_logs as $row): ?>
                                        <tr>
                                            <td class="text-muted" style="white-space: nowrap;">
                                                <?php echo date('Y-m-d H:i:s', strtotime($row['created_at'])); ?>
                                            </td>
                                            <td><strong><?php echo htmlspecialchars($row['action']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($row['details']); ?></td>
                                            <td>
                                                <?php echo htmlspecialchars($row['admin_email']); ?>
                                                <div class="text-faint" style="font-size:11px;"><?php echo htmlspecialchars($row['ip_address']); ?></div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div style="margin-bottom: 30px;">
                    <h3 style="font-size: 16px; margin-bottom: 15px;"><i class="fas fa-building text-faint" style="margin-right:8px;"></i> Recent Institutions</h3>
                    <?php if (empty($recent_customers)): ?>
                        <div class="card"><div class="empty-state">No institutions found in the system yet.</div></div>
                    <?php else: ?>
                        <div class="card">
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Institution</th>
                                            <th>Portal Licenses</th>
                                            <th>Latest Activity</th>
                                            <th style="text-align:right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_customers as $row): ?>
                                        <tr>
                                            <td>
                                                <div style="display:flex; align-items:center; gap:10px;">
                                                    <div class="stat-icon icon-blue" style="width:32px; height:32px; margin-bottom:0; font-size:12px;">
                                                        <i class="fas fa-school"></i>
                                                    </div>
                                                    <div>
                                                        <strong style="font-size:14px; color:var(--text);"><?php echo htmlspecialchars($row['institution_name'] ?? 'Unknown Institution'); ?></strong>
                                                        <div class="text-muted" style="font-size:12px;"><?php echo htmlspecialchars($row['email']); ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge badge-active"><?php echo (int)$row['total_licenses']; ?> License(s)</span>
                                            </td>
                                            <td class="text-muted">
                                                <?php echo date('M d, Y', strtotime($row['latest_activity'])); ?>
                                            </td>
                                            <td style="text-align:right;">
                                                <a href="?email=<?php echo urlencode($row['email']); ?>" class="action-btn success" style="text-decoration:none; padding:6px 12px; font-size:12px; font-weight:600; width:auto; border-radius:4px; display:inline-block;">View Profile <i class="fas fa-chevron-right" style="margin-left:5px; font-size:10px;"></i></a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
