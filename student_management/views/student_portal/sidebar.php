<nav class="sidebar sidebar-offcanvas" id="sidebar">
    <ul class="nav">
        <li class="nav-item active">
            <a class="nav-link" href="#overview">
                <i class="fas fa-th-large menu-icon"></i>
                <span class="menu-title">Dashboard</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#subjects">
                <i class="fas fa-book menu-icon"></i>
                <span class="menu-title">My Subjects</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#timetable">
                <i class="fas fa-calendar-alt menu-icon"></i>
                <span class="menu-title">Timetable</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#attendance">
                <i class="fas fa-calendar-check menu-icon"></i>
                <span class="menu-title">Attendance</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#fees">
                <i class="fas fa-file-invoice-dollar menu-icon"></i>
                <span class="menu-title">My Fees</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#scan">
                <i class="fas fa-qrcode menu-icon"></i>
                <span class="menu-title">Scan QR</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#performance">
                <i class="fas fa-chart-line menu-icon"></i>
                <span class="menu-title">Performance</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#homework">
                <i class="fas fa-book-reader menu-icon"></i>
                <span class="menu-title">Homework</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#quizzes">
                <i class="fas fa-brain menu-icon"></i>
                <span class="menu-title">Quizzes</span>
            </a>
        </li>
        <?php if (isModuleEnabled('library', $institution)): ?>
            <li class="nav-item">
                <a class="nav-link" href="#library">
                    <i class="fas fa-book-open menu-icon"></i>
                    <span class="menu-title">Library</span>
                </a>
            </li>
        <?php endif; ?>
        <li class="nav-item">
            <a class="nav-link" href="#online_classes">
                <i class="fas fa-video menu-icon"></i>
                <span class="menu-title">Online Classes</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#announcements">
                <i class="fas fa-bullhorn menu-icon"></i>
                <span class="menu-title">Announcements</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#profile">
                <i class="fas fa-user-circle menu-icon"></i>
                <span class="menu-title">My Profile</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" id="btnSidebarLogout" href="../auth/logout.php">
                <i class="fas fa-sign-out-alt menu-icon text-danger"></i>
                <span class="menu-title text-danger">Logout</span>
            </a>
        </li>
    </ul>
</nav>
