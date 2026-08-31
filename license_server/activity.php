<?php
require_once __DIR__ . '/config.php';
check_admin_auth();

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 30;

$total_rows = (int)($l_conn->query("SELECT COUNT(*) as c FROM admin_activity_log")->fetch_assoc()['c'] ?? 0);
$total_pages = max(1, (int)ceil($total_rows / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$stmt = $l_conn->prepare("SELECT * FROM admin_activity_log ORDER BY id DESC LIMIT ? OFFSET ?");
$stmt->bind_param("ii", $per_page, $offset);
$stmt->execute();
$logs = $stmt->get_result();

$action_labels = [
    'login' => ['Logged in', 'icon-blue', 'fa-right-to-bracket'],
    'setup' => ['Account created (setup)', 'icon-green', 'fa-user-plus'],
    'password_change' => ['Changed password', 'icon-blue', 'fa-key'],
    'admin_added' => ['Added admin', 'icon-green', 'fa-user-plus'],
    'admin_deactivated' => ['Deactivated admin', 'icon-red', 'fa-user-slash'],
    'admin_activated' => ['Reactivated admin', 'icon-green', 'fa-user-check'],
    'admin_deleted' => ['Deleted admin', 'icon-red', 'fa-user-xmark'],
    'license_generated' => ['Generated license', 'icon-green', 'fa-key'],
    'license_blocked' => ['Blocked license', 'icon-red', 'fa-ban'],
    'license_restored' => ['Restored license', 'icon-green', 'fa-check'],
    'license_unflagged' => ['Cleared flag', 'icon-blue', 'fa-flag'],
    'license_deleted' => ['Deleted license', 'icon-red', 'fa-trash'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Log | Scholar Aims License Server</title>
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
                    <h1>Activity Log</h1>
                    <span class="page-subtitle">Every admin action, in order</span>
                </div>
            </header>

            <div class="card">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Action</th>
                                <th>Admin</th>
                                <th>Details</th>
                                <th>IP</th>
                                <th style="text-align:right;">When</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($logs->num_rows > 0): ?>
                                <?php while ($row = $logs->fetch_assoc()):
                                    $label = $action_labels[$row['action']] ?? [ucwords(str_replace('_', ' ', $row['action'])), 'icon-blue', 'fa-circle-info'];
                                ?>
                                <tr>
                                    <td>
                                        <div style="display:flex; align-items:center; gap:10px;">
                                            <div class="stat-icon <?php echo $label[1]; ?>" style="width:28px; height:28px; margin-bottom:0; font-size:11px;">
                                                <i class="fas <?php echo $label[2]; ?>"></i>
                                            </div>
                                            <span style="font-weight:600; font-size:13px;"><?php echo htmlspecialchars($label[0]); ?></span>
                                        </div>
                                    </td>
                                    <td class="text-muted"><?php echo htmlspecialchars($row['admin_email'] ?? 'system'); ?></td>
                                    <td class="text-muted"><?php echo htmlspecialchars($row['details'] ?? ''); ?></td>
                                    <td class="text-faint" style="font-size:12px;"><?php echo htmlspecialchars($row['ip_address'] ?? ''); ?></td>
                                    <td style="text-align:right;" class="text-muted"><?php echo time_ago_luxe($row['created_at']); ?></td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="empty-state">No activity recorded yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                <div class="pagination-bar">
                    <span><?php echo $total_rows; ?> events &middot; page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
                    <div class="pagination-links">
                        <a class="page-link <?php echo $page <= 1 ? 'disabled' : ''; ?>" href="?page=<?php echo max(1, $page - 1); ?>">Prev</a>
                        <a class="page-link <?php echo $page >= $total_pages ? 'disabled' : ''; ?>" href="?page=<?php echo min($total_pages, $page + 1); ?>">Next</a>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
