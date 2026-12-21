<?php
/**
 * View Partial: Unified Table Panel for Audit Logs
 * 
 * Variables expected:
 * - $tab: string ('all', 'admin', 'activity', 'student', 'login')
 * - $search: string
 * - $action_filter: string
 * - $available_actions: array
 * - $limit: int
 * - $logs: array
 * - $total_records: int
 * - $page: int
 * - $total_pages: int
 */

require_once __DIR__ . '/../layout/responsive_filter_drawer.php';

$filters = is_array($filters ?? null) ? $filters : [];
$hasAdvancedFilters = !empty($filters['severity']) || !empty($filters['target_type'])
    || !empty($filters['target_id']) || !empty($filters['ip_address'])
    || !empty($filters['request_id']) || !empty($filters['authentication_stage']);
$hasFilters = (!empty($search) || !empty($action_filter) || !empty($actor_filter)
    || array_filter($filters, static fn($value) => $value !== '') || $limit != 20);
$auditFilterKeys = ['date_from', 'date_to', 'module', 'outcome', 'sort_order', 'severity', 'target_type', 'target_id', 'authentication_stage', 'ip_address', 'request_id'];
$auditActiveFilterCount = (int)(trim((string)$search) !== '')
    + (int)(trim((string)$action_filter) !== '')
    + (int)(trim((string)$actor_filter) !== '')
    + (int)((int)$limit !== 20);
foreach ($auditFilterKeys as $auditFilterKey) {
    $auditActiveFilterCount += (int)(trim((string)($filters[$auditFilterKey] ?? '')) !== '');
}

function getAuditPillClass(string $outcome, string $severity, string $module): string {
    if ($severity === 'critical' || in_array($outcome, ['failure', 'denied', 'blocked', 'revoked'], true)) return 'pill-red';
    if ($severity === 'warning' || in_array($outcome, ['partial', 'expired'], true)) return 'pill-orange';
    if ($outcome === 'success') return 'pill-green';
    if (in_array($module, ['auth', 'authentication', 'security'], true)) return 'pill-purple';
    if ($severity === 'notice') return 'pill-blue';
    return 'pill-gray';
}

function buildAuditUrl($tab, $limit, $search, $action_filter, $actor_filter = '', array $filters = [], array $cursor = []) {
    $params = ['tab' => $tab];
    if ($limit != 20) $params['limit'] = $limit;
    if ($search !== '') $params['search'] = $search;
    if ($action_filter !== '') $params['action_filter'] = $action_filter;
    if ($actor_filter !== '') $params['actor_filter'] = $actor_filter;
    foreach ($filters as $key => $value) {
        if ($value !== '') $params[$key] = $value;
    }
    if ($cursor !== []) {
        $params['cursor_direction'] = $cursor['direction'];
        $params['cursor_at'] = $cursor['created_at'];
        $params['cursor_id'] = $cursor['id'];
    }
    return 'audit_logs.php?' . http_build_query($params);
}

$visibleEntries = count($logs);
$canViewAdmin = checkPermission('audit_admin_activity');
$canViewStaff = checkPermission('audit_staff_activity');
$canViewStudent = checkPermission('audit_student_activity');
$canViewLogin = checkPermission('audit_login_history') || checkPermission('audit_authentication');
$canViewAll = $canViewAdmin && $canViewStaff && $canViewStudent && $canViewLogin;
?>
<div class="audit-main-card">
    <!-- Top Bar (Segmented Tabs + Filter Form) -->
    <div class="audit-card-top-bar">
        <!-- Segmented Tabs -->
        <div class="audit-segmented-tabs" role="tablist" aria-label="Audit event categories">
            <?php if ($canViewAll): ?>
            <button type="button" role="tab" aria-selected="<?= $tab === 'all' ? 'true' : 'false' ?>" tabindex="<?= $tab === 'all' ? '0' : '-1' ?>" class="audit-tab-link <?= $tab === 'all' ? 'active' : '' ?>" data-tab-url="audit_logs.php?tab=all<?= $limit != 20 ? '&limit=' . (int)$limit : '' ?>">
                <i class="fas fa-layer-group"></i>
                <span>All Activity</span>
            </button>
            <?php endif; ?>
            <?php if ($canViewAdmin): ?>
            <button type="button" role="tab" aria-selected="<?= $tab === 'admin' ? 'true' : 'false' ?>" tabindex="<?= $tab === 'admin' ? '0' : '-1' ?>" class="audit-tab-link <?= $tab === 'admin' ? 'active' : '' ?>" data-tab-url="audit_logs.php?tab=admin<?= $limit != 20 ? '&limit=' . (int)$limit : '' ?>">
                <i class="fas fa-user-shield"></i>
                <span>Admin Activity</span>
            </button>
            <?php endif; ?>
            <?php if ($canViewStaff): ?>
            <button type="button" role="tab" aria-selected="<?= $tab === 'activity' ? 'true' : 'false' ?>" tabindex="<?= $tab === 'activity' ? '0' : '-1' ?>" class="audit-tab-link <?= $tab === 'activity' ? 'active' : '' ?>" data-tab-url="audit_logs.php?tab=activity<?= $limit != 20 ? '&limit=' . (int)$limit : '' ?>">
                <i class="fas fa-list-check"></i>
                <span>Staff &amp; User Activity</span>
            </button>
            <?php endif; ?>
            <?php if ($canViewStudent): ?>
            <button type="button" role="tab" aria-selected="<?= $tab === 'student' ? 'true' : 'false' ?>" tabindex="<?= $tab === 'student' ? '0' : '-1' ?>" class="audit-tab-link <?= $tab === 'student' ? 'active' : '' ?>" data-tab-url="audit_logs.php?tab=student<?= $limit != 20 ? '&limit=' . (int)$limit : '' ?>">
                <i class="fas fa-user-graduate"></i>
                <span>Student Activity</span>
            </button>
            <?php endif; ?>
            <?php if ($canViewLogin): ?>
            <button type="button" role="tab" aria-selected="<?= $tab === 'login' ? 'true' : 'false' ?>" tabindex="<?= $tab === 'login' ? '0' : '-1' ?>" class="audit-tab-link <?= $tab === 'login' ? 'active' : '' ?>" data-tab-url="audit_logs.php?tab=login<?= $limit != 20 ? '&limit=' . (int)$limit : '' ?>">
                <i class="fas fa-right-to-bracket"></i>
                <span>Login History</span>
            </button>
            <?php endif; ?>
        </div>

        <!-- Filter Form Dock -->
        <?php ob_start(); ?>
        <form id="auditFilterForm" class="audit-toolbar-form" method="GET" action="audit_logs.php" data-ajax-self="1">
            <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">

            <div class="audit-filter-grid">

            <?php if ($tab === 'login'): ?>
                <div class="audit-dropdown-wrap">
                    <select name="actor_filter" class="audit-select-control" aria-label="Login account type">
                        <option value="" <?= $actor_filter === '' ? 'selected' : '' ?>>All Accounts</option>
                        <option value="users" <?= $actor_filter === 'users' ? 'selected' : '' ?>>Users &amp; Admins</option>
                        <option value="students" <?= $actor_filter === 'students' ? 'selected' : '' ?>>Students</option>
                        <?php if (!empty($includePlatformUnknown)): ?>
                            <option value="unknown" <?= $actor_filter === 'unknown' ? 'selected' : '' ?>>Unknown Attempts</option>
                        <?php endif; ?>
                    </select>
                    <i class="fas fa-chevron-down audit-chevron-icon"></i>
                </div>
            <?php endif; ?>

            <label class="audit-date-wrap">
                <span>From</span>
                <input type="date" name="date_from" class="audit-date-control" value="<?= htmlspecialchars($filters['date_from'] ?? '') ?>">
            </label>

            <label class="audit-date-wrap">
                <span>To</span>
                <input type="date" name="date_to" class="audit-date-control" value="<?= htmlspecialchars($filters['date_to'] ?? '') ?>">
            </label>

            <!-- Search -->
            <div class="audit-input-wrap">
                <i class="fas fa-search audit-input-icon"></i>
                <input type="text" name="search" class="audit-input-control" placeholder="Search email, details, IP..." value="<?= htmlspecialchars($search) ?>">
            </div>

            <!-- Action Filter Dropdown -->
            <div class="audit-dropdown-wrap">
                <select name="action_filter" class="audit-select-control">
                    <option value="">All Actions</option>
                    <?php foreach (($available_action_groups ?? []) as $group => $actions): ?>
                        <optgroup label="<?= htmlspecialchars(ucwords(str_replace(['_', '-'], ' ', $group))) ?>">
                        <?php foreach ($actions as $act): ?>
                            <option value="<?= htmlspecialchars($act) ?>" <?= $action_filter === $act ? 'selected' : '' ?>>
                                <?= htmlspecialchars(ucwords(strtolower(str_replace('_', ' ', $act)))) ?>
                            </option>
                        <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
                <i class="fas fa-chevron-down audit-chevron-icon"></i>
            </div>

            <?php if ($tab !== 'login'): ?>
                <div class="audit-dropdown-wrap">
                    <select name="module" class="audit-select-control" aria-label="Module">
                        <option value="">All Modules</option>
                        <?php foreach ($available_modules as $module): ?>
                            <option value="<?= htmlspecialchars($module) ?>" <?= ($filters['module'] ?? '') === $module ? 'selected' : '' ?>>
                                <?= htmlspecialchars(ucwords(str_replace(['_', '-'], ' ', $module))) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <i class="fas fa-chevron-down audit-chevron-icon"></i>
                </div>
            <?php endif; ?>

            <div class="audit-dropdown-wrap">
                <select name="outcome" class="audit-select-control" aria-label="Outcome">
                    <option value="">All Outcomes</option>
                    <?php foreach (['success', 'failure', 'denied', 'partial', 'blocked', 'expired', 'revoked'] as $outcome): ?>
                        <option value="<?= $outcome ?>" <?= ($filters['outcome'] ?? '') === $outcome ? 'selected' : '' ?>><?= ucfirst($outcome) ?></option>
                    <?php endforeach; ?>
                </select>
                <i class="fas fa-chevron-down audit-chevron-icon"></i>
            </div>

            <div class="audit-dropdown-wrap">
                <select name="sort_order" class="audit-select-control" aria-label="Timestamp order">
                    <option value="" <?= ($filters['sort_order'] ?? '') === '' ? 'selected' : '' ?>>Newest first</option>
                    <option value="oldest" <?= ($filters['sort_order'] ?? '') === 'oldest' ? 'selected' : '' ?>>Oldest first</option>
                </select>
                <i class="fas fa-chevron-down audit-chevron-icon"></i>
            </div>

            <!-- Per Page Limit -->
            <div class="audit-dropdown-wrap">
                <select name="limit" class="audit-select-control">
                    <option value="20" <?= $limit == 20 ? 'selected' : '' ?>>20 per page</option>
                    <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50 per page</option>
                    <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100 per page</option>
                </select>
                <i class="fas fa-chevron-down audit-chevron-icon"></i>
            </div>

            <div class="audit-filter-actions">
                <button type="submit" class="btn-audit-submit">
                    <i class="fas fa-filter"></i> Apply
                </button>

                <?php if ($hasFilters): ?>
                    <a class="btn-audit-reset" href="audit_logs.php?tab=<?= htmlspecialchars($tab) ?>">
                        <i class="fas fa-times"></i> Clear
                    </a>
                <?php endif; ?>
            </div>
            </div>

            <details class="audit-advanced-filters" <?= $hasAdvancedFilters ? 'open' : '' ?>>
                <summary>
                    <span><i class="fas fa-sliders" aria-hidden="true"></i> Advanced filters</span>
                    <i class="fas fa-chevron-down audit-advanced-chevron" aria-hidden="true"></i>
                </summary>
                <div class="audit-advanced-grid">
                    <?php if ($tab !== 'login'): ?>
                        <div class="audit-dropdown-wrap">
                            <select name="severity" class="audit-select-control" aria-label="Severity">
                                <option value="">All Severities</option>
                                <?php foreach (['info', 'notice', 'warning', 'critical'] as $severity): ?>
                                    <option value="<?= $severity ?>" <?= ($filters['severity'] ?? '') === $severity ? 'selected' : '' ?>><?= ucfirst($severity) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <i class="fas fa-chevron-down audit-chevron-icon"></i>
                        </div>
                        <input type="text" name="target_type" class="audit-plain-control" aria-label="Target type" placeholder="Target type" value="<?= htmlspecialchars($filters['target_type'] ?? '') ?>">
                        <input type="text" name="target_id" class="audit-plain-control" aria-label="Target ID" placeholder="Target ID" value="<?= htmlspecialchars($filters['target_id'] ?? '') ?>">
                    <?php else: ?>
                        <input type="text" name="authentication_stage" class="audit-plain-control" aria-label="Authentication stage" placeholder="Authentication stage" value="<?= htmlspecialchars($filters['authentication_stage'] ?? '') ?>">
                    <?php endif; ?>
                    <input type="text" name="ip_address" class="audit-plain-control" aria-label="IP address" placeholder="Exact IP address" value="<?= htmlspecialchars($filters['ip_address'] ?? '') ?>">
                    <input type="text" name="request_id" class="audit-plain-control" aria-label="Request ID" placeholder="Request ID" value="<?= htmlspecialchars($filters['request_id'] ?? '') ?>">
                </div>
            </details>
        </form>
        <?php
        $auditFilterControls = ob_get_clean();
        renderResponsiveFilterDrawer([
            'id' => 'auditFilterDrawer',
            'title' => 'Filter audit events',
            'content' => $auditFilterControls,
            'active_count' => $auditActiveFilterCount,
        ]);
        ?>
    </div>

    <!-- Table Content -->
    <?php if (empty($logs)): ?>
        <div class="audit-no-data">
            <i class="fas <?= empty($sourceAvailable) ? 'fa-database' : ($hasFilters ? 'fa-filter-circle-xmark' : 'fa-shield-halved') ?>"></i>
            <?php if (empty($sourceAvailable)): ?>
                <h5>Audit source temporarily unavailable</h5>
                <p>No empty-history conclusion was made. Refresh after the database or migration issue is resolved.</p>
            <?php elseif (empty($stats['writer_health']['healthy'])): ?>
                <h5>Audit recording requires attention</h5>
                <p>Recent writer failures may make this history incomplete. Review the operator alert before relying on these results.</p>
            <?php elseif ($hasFilters): ?>
                <h5>No events match these filters</h5>
                <p>Clear or adjust the filters to review a wider event set.</p>
            <?php else: ?>
                <h5>No recorded events yet</h5>
                <p>This audit domain has no recorded history for the current institution.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="audit-table-scroll">
            <table class="audit-data-table">
                <thead>
                    <tr>
                        <th style="width: 24%;"><?= $tab === 'all' ? 'ACCOUNT' : ($tab === 'admin' ? 'ADMINISTRATOR' : ($tab === 'student' ? 'STUDENT' : ($tab === 'login' ? 'ACCOUNT' : 'STAFF / USER'))) ?></th>
                        <th style="width: 16%;"><?= $tab === 'login' ? 'STATUS' : 'ACTION' ?></th>
                        <th style="width: 32%;"><?= $tab === 'login' ? 'EVENT / REASON' : 'DETAILS' ?></th>
                        <th style="width: 14%;">IP ADDRESS</th>
                        <th style="width: 14%;">TIMESTAMP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $row): 
                        $userName  = $row['actor_name_snapshot'] ?? 'Deleted or unknown account';
                        $userEmail = $row['actor_identifier'] ?? 'Unknown';
                        $action    = $row['action_code'] ?? 'ACTION';
                        $details   = $row['summary'] ?? $row['details'] ?? '—';
                        $ip        = $row['ip_address'] ?? '—';
                        $timestamp = isset($row['created_at']) ? strtotime((string)$row['created_at']) : false;
                        $roleLabel = trim(str_replace('_', ' ', (string)($row['actor_role_snapshot'] ?? '')));
                        $initial   = strtoupper(substr($userName, 0, 1));
                        $pillClass = getAuditPillClass(
                            strtolower((string)($row['outcome'] ?? $action)),
                            strtolower((string)($row['severity'] ?? 'info')),
                            strtolower((string)($row['module'] ?? ($tab === 'login' ? 'authentication' : '')))
                        );
                        $eventDomId = 'audit-event-' . preg_replace('/[^a-z0-9_-]/i', '', (string)($row['_event_source'] ?? 'audit')) . '-' . (int)$row['id'];
                    ?>
                        <tr>
                            <td data-label="Account">
                                <div class="audit-account-cell">
                                    <div class="audit-avatar">
                                        <?= htmlspecialchars($initial) ?>
                                    </div>
                                    <div style="min-width:0;">
                                        <div class="audit-name" title="<?= htmlspecialchars($userName) ?>"><?= htmlspecialchars($userName) ?></div>
                                        <div class="audit-email" title="<?= htmlspecialchars($userEmail) ?>"><?= htmlspecialchars($userEmail) ?></div>
                                        <?php if ($roleLabel !== ''): ?>
                                            <span class="audit-role-badge"><?= htmlspecialchars(ucwords($roleLabel)) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>

                            <td data-label="<?= $tab === 'login' ? 'Status' : 'Action' ?>">
                                <span class="audit-pill <?= $pillClass ?>">
                                    <?= htmlspecialchars(strtoupper(str_replace('_', ' ', $action))) ?>
                                </span>
                            </td>

                            <td data-label="<?= $tab === 'login' ? 'Event / reason' : 'Details' ?>">
                                <div style="min-width: 0;">
                                    <div class="audit-desc-cell">
                                        <?= htmlspecialchars($details) ?>
                                    </div>
                                    <button type="button" class="audit-details-btn" data-audit-event="<?= htmlspecialchars($eventDomId) ?>">
                                        View details
                                    </button>
                                </div>
                                <template id="<?= htmlspecialchars($eventDomId) ?>"><?= htmlspecialchars(json_encode([
                                    'id' => (int)$row['id'],
                                    'actor' => $userName,
                                    'identifier' => $userEmail,
                                    'actor_category' => $row['actor_category'] ?? null,
                                    'role' => $row['actor_role_snapshot'] ?? null,
                                    'action' => $row['action_code'] ?? null,
                                    'module' => $row['module'] ?? null,
                                    'outcome' => $row['outcome'] ?? $row['action_code'] ?? null,
                                    'severity' => $row['severity'] ?? null,
                                    'target_type' => $row['target_type'] ?? null,
                                    'target_id' => $revealSensitive ? ($row['target_id'] ?? null) : '***',
                                    'target_label' => $row['target_label'] ?? null,
                                    'summary' => $row['summary'] ?? null,
                                    'details' => $row['details'] ?? null,
                                    'changes' => $revealSensitive && isset($row['changes_json'])
                                        ? json_decode((string)$row['changes_json'], true)
                                        : (isset($row['changes_json']) ? ['_restricted' => true, '_notice' => 'Requires audit_sensitive_data permission'] : null),
                                    'metadata' => isset($row['metadata_json']) ? json_decode((string)$row['metadata_json'], true) : [
                                        'event_type' => $row['event_type'] ?? null,
                                        'authentication_stage' => $row['authentication_stage'] ?? null,
                                        'reason_code' => $row['reason_code'] ?? null,
                                    ],
                                    'ip_address' => $ip,
                                    'user_agent' => $revealSensitive ? ($row['user_agent'] ?? null) : 'Redacted',
                                    'request_id' => $row['request_id'] ?? null,
                                    'created_at' => $timestamp === false ? 'Invalid timestamp' : date(DATE_ATOM, $timestamp),
                                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_NOQUOTES, 'UTF-8') ?></template>
                            </td>

                            <td data-label="IP address">
                                <span class="audit-ip-badge"><?= htmlspecialchars($ip) ?></span>
                            </td>

                            <td data-label="Timestamp">
                                <?php if ($timestamp === false): ?>
                                    <div class="audit-timestamp audit-timestamp-invalid">Invalid timestamp</div>
                                <?php else: ?>
                                    <div class="audit-timestamp" title="<?= htmlspecialchars(date(DATE_ATOM, $timestamp)) ?>">
                                        <div><?= date('d M, Y', $timestamp) ?></div>
                                        <div style="font-size: 0.7rem; opacity: 0.75;"><?= date('h:i:s A T', $timestamp) ?></div>
                                        <div class="audit-event-id">Event #<?= number_format((int)$row['id']) ?></div>
                                    </div>
                                <?php endif; ?>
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
                Showing <strong><?= number_format($visibleEntries) ?></strong> of <strong><?= number_format($total_records) ?></strong> events
            </div>

            <?php if (!empty($hasPrevious) || !empty($hasNext)): ?>
                <div class="audit-pages-group">
                    <?php if (!empty($hasPrevious)): ?>
                        <button type="button" class="audit-page-btn" aria-label="Previous page" title="Previous page" data-page-url="<?= htmlspecialchars(buildAuditUrl($tab, $limit, $search, $action_filter, $actor_filter, $filters, $previousCursor)) ?>">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                    <?php endif; ?>
                    <?php if (!empty($hasNext)): ?>
                        <button type="button" class="audit-page-btn" aria-label="Next page" title="Next page" data-page-url="<?= htmlspecialchars(buildAuditUrl($tab, $limit, $search, $action_filter, $actor_filter, $filters, $nextCursor)) ?>">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div id="auditDetailsModal" class="audit-modal" role="dialog" aria-modal="true" aria-labelledby="auditDetailsTitle" hidden>
    <div class="audit-modal-backdrop" data-audit-close></div>
    <div class="audit-modal-panel">
        <div class="audit-modal-header">
            <div>
                <h2 id="auditDetailsTitle">Event details</h2>
                <p id="auditDetailsSubtitle"></p>
            </div>
            <button type="button" class="audit-modal-close" data-audit-close aria-label="Close event details" title="Close">
                <i class="fas fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
        <div id="auditDetailsBody" class="audit-modal-body"></div>
    </div>
</div>
