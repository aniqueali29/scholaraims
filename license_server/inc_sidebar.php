<?php
/**
 * Sidebar navigation — Scholar Aims License Server
 */
$current_page = basename($_SERVER['PHP_SELF']);
?>
<aside class="sidebar">
    <div class="sidebar-brand">
        <i class="fas fa-shield-halved"></i>
        <span>Scholar Aims &middot; License Server</span>
    </div>

    <nav class="sidebar-nav">
        <a href="index.php" class="nav-link <?php echo $current_page === 'index.php' ? 'active' : ''; ?>">
            <i class="fas fa-gauge"></i> Dashboard
        </a>
        <a href="licenses.php" class="nav-link <?php echo $current_page === 'licenses.php' ? 'active' : ''; ?>">
            <i class="fas fa-key"></i> License Manager
        </a>
        <a href="admins.php" class="nav-link <?php echo $current_page === 'admins.php' ? 'active' : ''; ?>">
            <i class="fas fa-user-shield"></i> Team &amp; Access
        </a>
        <a href="activity.php" class="nav-link <?php echo $current_page === 'activity.php' ? 'active' : ''; ?>">
            <i class="fas fa-clock-rotate-left"></i> Activity Log
        </a>
        <span class="nav-link disabled" title="Not built yet">
            <i class="fas fa-building"></i> Institutions <span class="nav-soon">Soon</span>
        </span>
    </nav>

    <div class="sidebar-bottom">
        <div class="status-line">
            <span class="status-dot"></span>
            <span class="status-text">SERVER SECURE</span>
        </div>
        <a href="logout.php" class="nav-link" style="color:#f87171;">
            <i class="fas fa-power-off"></i> Log Out
        </a>
    </div>
</aside>
