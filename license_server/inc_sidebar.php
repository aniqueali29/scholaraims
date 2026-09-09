<?php
/**
 * Sidebar navigation — Scholar Aims License Server
 */
$current_page = basename($_SERVER['PHP_SELF']);
$adminRole = license_server_current_role();
$canManageLicenses = in_array($adminRole, ['owner', 'admin'], true);
$isOwner = $adminRole === 'owner';
?>
<aside class="sidebar">
    <div class="sidebar-brand">
        <i class="fas fa-shield-halved" style="margin-top: 2px;"></i>
        <div style="display: flex; flex-direction: column; gap: 1px;">
            <span>Scholar Aims</span>
            <span style="font-size: 10px; color: rgba(255,255,255,0.4); font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em;">License Server</span>
        </div>
    </div>

    <nav class="sidebar-nav">
        <a href="index.php" class="nav-link <?php echo $current_page === 'index.php' ? 'active' : ''; ?>">
            <i class="fas fa-gauge"></i> Dashboard
        </a>
        <?php if ($canManageLicenses): ?><a href="licenses.php" class="nav-link <?php echo $current_page === 'licenses.php' ? 'active' : ''; ?>">
            <i class="fas fa-key"></i> License Manager
        </a><?php endif; ?>
        <?php if ($canManageLicenses): ?><a href="addon_licenses.php" class="nav-link <?php echo $current_page === 'addon_licenses.php' ? 'active' : ''; ?>">
            <i class="fas fa-puzzle-piece"></i> Addon Licenses
        </a><?php endif; ?>
        <?php if ($isOwner): ?><a href="addons.php" class="nav-link <?php echo $current_page === 'addons.php' ? 'active' : ''; ?>">
            <i class="fas fa-boxes-stacked"></i> Addon Registry
        </a>
        <a href="admins.php" class="nav-link <?php echo $current_page === 'admins.php' ? 'active' : ''; ?>">
            <i class="fas fa-user-shield"></i> Team &amp; Access
        </a><?php endif; ?>
        <a href="customers.php" class="nav-link <?php echo $current_page === 'customers.php' ? 'active' : ''; ?>">
            <i class="fas fa-users"></i> Customers CRM
        </a>
        <a href="activity.php" class="nav-link <?php echo $current_page === 'activity.php' ? 'active' : ''; ?>">
            <i class="fas fa-clock-rotate-left"></i> Activity Log
        </a>
        <a href="security.php" class="nav-link <?php echo $current_page === 'security.php' ? 'active' : ''; ?>">
            <i class="fas fa-shield-halved"></i> Account Security
        </a>

    </nav>

    <div class="sidebar-bottom">
        <div class="status-line">
            <span class="status-dot"></span>
            <span class="status-text">SERVER SECURE</span>
        </div>
        <form method="POST" action="logout.php" class="m-0">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <button type="submit" class="nav-link border-0 bg-transparent w-100 text-start" style="color:#f87171;">
                <i class="fas fa-power-off"></i> Log Out
            </button>
        </form>
    </div>
</aside>
