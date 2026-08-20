<nav class="sidebar sidebar-offcanvas" id="sidebar">
    <ul class="nav">
        <li class="nav-item active">
            <a class="nav-link" href="#overview">
                <i class="icon-grid menu-icon"></i>
                <span class="menu-title">Dashboard</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#subjects">
                <i class="icon-book menu-icon"></i>
                <span class="menu-title">My Subjects</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#timetable">
                <i class="ti-calendar menu-icon"></i>
                <span class="menu-title">Timetable</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#attendance">
                <i class="icon-clock menu-icon"></i>
                <span class="menu-title">Attendance</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#fees">
                <i class="ti-wallet menu-icon"></i>
                <span class="menu-title">My Fees</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#scan">
                <i class="icon-camera menu-icon"></i>
                <span class="menu-title">Scan QR</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#performance">
                <i class="icon-bar-graph menu-icon"></i>
                <span class="menu-title">Performance</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#homework">
                <i class="icon-briefcase menu-icon"></i>
                <span class="menu-title">Homework</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#quizzes">
                <i class="icon-clipboard menu-icon"></i>
                <span class="menu-title">Quizzes</span>
            </a>
        </li>
        <?php if (isModuleEnabled('library', $institution)): ?>
            <li class="nav-item">
                <a class="nav-link" href="#library">
                    <i class="icon-paper menu-icon"></i>
                    <span class="menu-title">Library</span>
                </a>
            </li>
        <?php endif; ?>
        <li class="nav-item">
            <a class="nav-link" href="#online_classes">
                <i class="icon-video menu-icon"></i>
                <span class="menu-title">Online Classes</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#announcements">
                <i class="icon-bell menu-icon"></i>
                <span class="menu-title">Announcements</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#profile">
                <i class="icon-head menu-icon"></i>
                <span class="menu-title">My Profile</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" id="btnSidebarLogout" href="../auth/logout.php">
                <i class="ti-power-off menu-icon text-danger"></i>
                <span class="menu-title text-danger">Logout</span>
            </a>
        </li>
    </ul>
</nav>
