<?php
/**
 * View Partial: Unified Table Panel for Audit Logs
 * 
 * Variables expected:
 * - $tab: string ('admin', 'activity', 'login')
 * - $search: string
 * - $action_filter: string
 * - $available_actions: array
 * - $limit: int
 * - $logs: array
 * - $total_records: int
 * - $page: int
 * - $total_pages: int
 */

$hasFilters = (!empty($search) || !empty($action_filter) || $limit != 20);

function getAuditPillClass($action) {
    $act = strtoupper($action);
    if (in_array($act, ['DELETE', 'PURGE', 'REMOVE', 'CLEAR', 'FAILURE', 'BLOCKED', 'CANCEL'])) return 'pill-red';
    if (in_array($act, ['UPDATE', 'EDIT', 'CONFIG', 'TOGGLE', 'REQUEUE', 'REQUEUE_ALL', 'SMS_CONFIG_UPDATE', 'SMS_AUTO_TOGGLE', 'SMS_REQUEUE', 'SMS_REQUEUE_ALL'])) return 'pill-blue';
    if (in_array($act, ['ADD', 'CREATE', 'NEW', 'INSERT', 'SUCCESS', 'VERIFIED', 'ENABLE'])) return 'pill-green';
    if (in_array($act, ['LOGIN', 'LOGOUT', 'PASSWORD', 'AUTH', '2FA', 'SECURITY'])) return 'pill-purple';
    return 'pill-gray';
}

function buildAuditUrl($tab, $pg, $limit, $search, $action_filter) {
    $params = ['tab' => $tab, 'page' => $pg];
    if ($limit != 20) $params['limit'] = $limit;
    if ($search !== '') $params['search'] = $search;
    if ($action_filter !== '') $params['action_filter'] = $action_filter;
    return 'audit_logs.php?' . http_build_query($params);
}

$start_entry = ($page - 1) * $limit + 1;
$end_entry   = min($page * $limit, $total_records);
?>
<div class="audit-main-card">
    <!-- Top Bar (Segmented Tabs + Filter Form) -->
    <div class="audit-card-top-bar">
        <!-- Segmented Tabs -->
        <div class="audit-segmented-tabs">
            <button type="button" class="audit-tab-link <?= $tab === 'admin' ? 'active' : '' ?>" data-tab-url="audit_logs.php?tab=admin<?= $limit != 20 ? '&limit=' . (int)$limit : '' ?>">
                <i class="fas fa-user-shield"></i>
                <span>Admin Logs</span>
            </button>
            <button type="button" class="audit-tab-link <?= $tab === 'activity' ? 'active' : '' ?>" data-tab-url="audit_logs.php?tab=activity<?= $limit != 20 ? '&limit=' . (int)$limit : '' ?>">
                <i class="fas fa-list-check"></i>
                <span>User Activity</span>
            </button>
            <button type="button" class="audit-tab-link <?= $tab === 'login' ? 'active' : '' ?>" data-tab-url="audit_logs.php?tab=login<?= $limit != 20 ? '&limit=' . (int)$limit : '' ?>">
                <i class="fas fa-right-to-bracket"></i>
                <span>Login History</span>
            </button>
        </div>

        <!-- Filter Form Dock -->
        <form id="auditFilterForm" class="audit-toolbar-form" method="GET" action="audit_logs.php">
            <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">

            <!-- Search -->
            <div class="audit-input-wrap">
                <i class="fas fa-search audit-input-icon"></i>
                <input type="text" name="search" class="audit-input-control" placeholder="Search email, details, IP..." value="<?= htmlspecialchars($search) ?>">
            </div>

            <!-- Action Filter Dropdown -->
            <div class="audit-dropdown-wrap">
                <select name="action_filter" class="audit-select-control">
                    <option value="">All Actions</option>
                    <?php foreach ($available_actions as $act): ?>
                        <option value="<?= htmlspecialchars($act) ?>" <?= $action_filter === $act ? 'selected' : '' ?>>
                            <?= htmlspecialchars(strtoupper(str_replace('_', ' ', $act))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <i class="fas fa-chevron-down audit-chevron-icon"></i>
            </div>

            <!-- Per Page Limit -->
            <div class="audit-dropdown-wrap" style="min-width: 125px;">
                <select name="limit" class="audit-select-control">
                    <option value="20" <?= $limit == 20 ? 'selected' : '' ?>>20 per page</option>
                    <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50 per page</option>
                    <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100 per page</option>
                </select>
                <i class="fas fa-chevron-down audit-chevron-icon"></i>
            </div>

            <!-- Action Buttons -->
            <button type="submit" class="btn-audit-submit">
                <i class="fas fa-filter"></i> Apply
            </button>

            <?php if ($hasFilters): ?>
                <button type="button" class="btn-audit-reset" data-clear-url="audit_logs.php?tab=<?= htmlspecialchars($tab) ?>">
                    <i class="fas fa-times"></i> Clear
                </button>
            <?php endif; ?>
        </form>
    </div>

    <!-- Table Content -->
    <?php if (empty($logs)): ?>
        <div class="audit-no-data">
            <i class="fas fa-shield-slash"></i>
            <h5>No Audit Records Found</h5>
            <p>There are no logged events matching your current filter criteria.</p>
        </div>
    <?php else: ?>
        <div class="audit-table-scroll">
            <table class="audit-data-table">
                <thead>
                    <tr>
                        <th style="width: 24%;"><?= $tab === 'admin' ? 'ADMINISTRATOR' : ($tab === 'activity' ? 'USER' : 'ACCOUNT') ?></th>
                        <th style="width: 16%;"><?= $tab === 'login' ? 'STATUS' : 'ACTION' ?></th>
                        <th style="width: 32%;"><?= $tab === 'login' ? 'LOCATION' : 'DETAILS' ?></th>
                        <th style="width: 14%;">IP ADDRESS</th>
                        <th style="width: 14%;">TIMESTAMP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $row): 
                        $userName  = $row['admin_name'] ?? $row['user_name'] ?? 'System';
                        $userEmail = $row['admin_email'] ?? $row['user_email'] ?? $row['email'] ?? 'Unknown';
                        $action    = $row['action'] ?? $row['status'] ?? 'ACTION';
                        $details   = $row['details'] ?? $row['description'] ?? $row['location'] ?? '—';
                        $ip        = $row['ip_address'] ?? '—';
                        $timestamp = strtotime($row['created_at'] ?? 'now');
                        $initial   = strtoupper(substr($userName !== 'System' ? $userName : $userEmail, 0, 1));
                        $pillClass = getAuditPillClass($action);
                    ?>
                        <tr>
                            <td>
                                <div class="audit-account-cell">
                                    <div class="audit-avatar">
                                        <?= htmlspecialchars($initial) ?>
                                    </div>
                                    <div style="min-width:0;">
                                        <div class="audit-name" title="<?= htmlspecialchars($userName) ?>"><?= htmlspecialchars($userName) ?></div>
                                        <div class="audit-email" title="<?= htmlspecialchars($userEmail) ?>"><?= htmlspecialchars($userEmail) ?></div>
                                    </div>
                                </div>
                            </td>

                            <td>
                                <span class="audit-pill <?= $pillClass ?>">
                                    <?= htmlspecialchars(strtoupper(str_replace('_', ' ', $action))) ?>
                                </span>
                            </td>

                            <td>
                                <div class="audit-desc-cell">
                                    <?= htmlspecialchars($details) ?>
                                </div>
                            </td>

                            <td>
                                <span class="audit-ip-badge"><?= htmlspecialchars($ip) ?></span>
                            </td>

                            <td>
                                <div class="audit-timestamp">
                                    <div><?= date('d M, Y', $timestamp) ?></div>
                                    <div style="font-size: 0.7rem; opacity: 0.75;"><?= date('h:i A', $timestamp) ?></div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <!-- Pagination Footer -->
    <?php if ($total_records > 0): ?>
        <div class="audit-footer-bar">
            <div class="audit-count-info">
                Showing <strong><?= number_format($start_entry) ?></strong>–<strong><?= number_format($end_entry) ?></strong> of <strong><?= number_format($total_records) ?></strong> events
            </div>

            <?php if ($total_pages > 1): ?>
                <div class="audit-pages-group">
                    <?php if ($page > 1): ?>
                        <button type="button" class="audit-page-btn" data-page-url="<?= htmlspecialchars(buildAuditUrl($tab, $page - 1, $limit, $search, $action_filter)) ?>">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                    <?php endif; ?>

                    <?php
                        $start_pg = max(1, $page - 2);
                        $end_pg   = min($total_pages, $page + 2);
                        if ($start_pg > 1) echo '<span style="color:var(--aud-muted);padding:0 3px;">…</span>';

                        for ($i = $start_pg; $i <= $end_pg; $i++):
                            $activeClass = ($i === $page) ? 'active' : '';
                    ?>
                        <button type="button" class="audit-page-btn <?= $activeClass ?>" data-page-url="<?= htmlspecialchars(buildAuditUrl($tab, $i, $limit, $search, $action_filter)) ?>">
                            <?= (int)$i ?>
                        </button>
                    <?php endfor;
                        if ($end_pg < $total_pages) echo '<span style="color:var(--aud-muted);padding:0 3px;">…</span>';
                    ?>

                    <?php if ($page < $total_pages): ?>
                        <button type="button" class="audit-page-btn" data-page-url="<?= htmlspecialchars(buildAuditUrl($tab, $page + 1, $limit, $search, $action_filter)) ?>">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
