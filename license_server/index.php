<?php
require_once __DIR__ . '/config.php';
check_admin_auth();

// ---- Stats ---------------------------------------------------------------
$total_licenses = 0;
$active_licenses = 0;
$blocked_licenses = 0;
$total_domains = 0;

if ($res = $l_conn->query("SELECT COUNT(*) as count FROM licenses")) {
    $total_licenses = (int)($res->fetch_assoc()['count'] ?? 0);
}
if ($res = $l_conn->query("SELECT COUNT(*) as count FROM licenses WHERE status = 'active'")) {
    $active_licenses = (int)($res->fetch_assoc()['count'] ?? 0);
}
if ($res = $l_conn->query("SELECT COUNT(*) as count FROM licenses WHERE status = 'blocked' OR is_flagged = 1")) {
    $blocked_licenses = (int)($res->fetch_assoc()['count'] ?? 0);
}
if ($res = $l_conn->query("SELECT COUNT(*) as count FROM licenses WHERE domain IS NOT NULL AND domain != ''")) {
    $total_domains = (int)($res->fetch_assoc()['count'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Scholar Aims License Server</title>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendors/font-awesome-6/css/all.min.css" rel="stylesheet">
    <link href="assets/style.css" rel="stylesheet">
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/inc_sidebar.php'; ?>

        <main class="main">
            <header class="page-header">
                <div>
                    <h1>Ecosystem Overview</h1>
                    <span class="page-subtitle">Scholar Aims License Server</span>
                </div>
                <button class="btn btn-outline" id="btnRefreshIndex"><i class="fas fa-rotate-right"></i> Refresh</button>
            </header>

            <div class="stats-row">
                <div class="stat-card">
                    <div class="stat-icon icon-blue"><i class="fas fa-key"></i></div>
                    <div class="stat-label">Total Keys</div>
                    <div class="stat-value"><?php echo $total_licenses; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon icon-green"><i class="fas fa-circle-check"></i></div>
                    <div class="stat-label">Active Access</div>
                    <div class="stat-value"><?php echo $active_licenses; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon icon-red"><i class="fas fa-shield-halved"></i></div>
                    <div class="stat-label">Blocked / Flagged</div>
                    <div class="stat-value"><?php echo $blocked_licenses; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon icon-blue"><i class="fas fa-building"></i></div>
                    <div class="stat-label">Registered Domains</div>
                    <div class="stat-value"><?php echo $total_domains; ?></div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Recent Activations</h2>
                    <a href="licenses.php" class="link-quiet">Manage all <i class="fas fa-chevron-right"></i></a>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th>Status</th>
                                <th style="text-align:right;">Last Heartbeat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $recent = $l_conn->query("SELECT * FROM licenses WHERE domain IS NOT NULL AND domain != '' ORDER BY last_check DESC LIMIT 5");
                            if ($recent && $recent->num_rows > 0):
                                while ($row = $recent->fetch_assoc()):
                            ?>
                                <tr>
                                    <td>
                                        <div class="client-name"><?php echo htmlspecialchars($row['email']); ?></div>
                                        <span class="client-key"><?php echo htmlspecialchars($row['domain']); ?></span>
                                    </td>
                                    <td>
                                        <?php if ($row['status'] === 'active'): ?>
                                            <span class="badge badge-active">Active</span>
                                        <?php else: ?>
                                            <span class="badge badge-blocked">Disabled</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right;" class="text-muted"><?php echo time_ago_luxe($row['last_check']); ?></td>
                                </tr>
                            <?php endwhile; else: ?>
                                <tr><td colspan="3" class="empty-state">No recent activations.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
    <script nonce="<?php echo htmlspecialchars(LICENSE_SERVER_CSP_NONCE); ?>">
        document.getElementById('btnRefreshIndex')?.addEventListener('click', function() {
            window.location.href = window.location.pathname;
        });
    </script>
    <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
