<nav class="sidebar sidebar-offcanvas" id="sidebar">
    <ul class="nav">
        <?php if (isStudentPortalModuleEnabled('overview', $institution)): ?>
        <li class="nav-item active">
            <a class="nav-link" href="#overview">
                <i class="mdi mdi-view-dashboard-outline menu-icon"></i>
                <span class="menu-title">Dashboard</span>
            </a>
        </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('subjects', $institution)): ?>
        <li class="nav-item">
            <a class="nav-link" href="#subjects">
                <i class="mdi mdi-book-open-page-variant-outline menu-icon"></i>
                <span class="menu-title">My Subjects</span>
            </a>
        </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('timetable', $institution)): ?>
        <li class="nav-item">
            <a class="nav-link" href="#timetable">
                <i class="mdi mdi-calendar-month-outline menu-icon"></i>
                <span class="menu-title">Timetable</span>
            </a>
        </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('attendance', $institution)): ?>
        <li class="nav-item">
            <a class="nav-link" href="#attendance">
                <i class="mdi mdi-clock-outline menu-icon"></i>
                <span class="menu-title">Attendance</span>
            </a>
        </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('fees', $institution)): ?>
        <li class="nav-item">
            <a class="nav-link" href="#fees">
                <i class="mdi mdi-wallet-outline menu-icon"></i>
                <span class="menu-title">My Fees</span>
            </a>
        </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('scan', $institution)): ?>
        <li class="nav-item">
            <a class="nav-link" href="#scan">
                <i class="mdi mdi-qrcode-scan menu-icon"></i>
                <span class="menu-title">Scan QR</span>
            </a>
        </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('performance', $institution)): ?>
        <li class="nav-item">
            <a class="nav-link" href="#performance">
                <i class="mdi mdi-chart-box-outline menu-icon"></i>
                <span class="menu-title">Performance</span>
            </a>
        </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('homework', $institution)): ?>
        <li class="nav-item">
            <a class="nav-link" href="#assignments">
                <i class="mdi mdi-briefcase-outline menu-icon"></i>
                <span class="menu-title">Assignments</span>
            </a>
        </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('quizzes', $institution)): ?>
        <li class="nav-item">
            <a class="nav-link" href="#quizzes">
                <i class="mdi mdi-clipboard-text-outline menu-icon"></i>
                <span class="menu-title">Quizzes</span>
            </a>
        </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('library', $institution)): ?>
            <li class="nav-item">
                <a class="nav-link" href="#library">
                    <i class="mdi mdi-book-open-variant menu-icon"></i>
                    <span class="menu-title">Library</span>
                </a>
            </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('online_classes', $institution)): ?>
        <li class="nav-item">
            <a class="nav-link" href="#online_classes">
                <i class="mdi mdi-video-outline menu-icon"></i>
                <span class="menu-title">Online Classes</span>
            </a>
        </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('announcements', $institution)): ?>
        <li class="nav-item">
            <a class="nav-link portal-announcements-link" href="#announcements">
                <i class="mdi mdi-bullhorn-outline menu-icon"></i>
                <span class="menu-title">Announcements</span>
                <span class="portal-sidebar-badge badge<?php echo $studentAnnouncementUnreadCount > 0 ? '' : ' d-none'; ?>"><?php echo min(99, $studentAnnouncementUnreadCount); ?></span>
            </a>
        </li>
        <?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('profile', $institution)): ?>
        <li class="nav-item">
            <a class="nav-link" href="#profile">
                <i class="mdi mdi-account-circle-outline menu-icon"></i>
                <span class="menu-title">My Profile</span>
            </a>
        </li>
        <?php endif; ?>
        <li class="nav-item">
            <a class="nav-link" id="btnSidebarLogout" href="../auth/logout.php">
                <i class="mdi mdi-logout menu-icon text-danger"></i>
                <span class="menu-title text-danger">Logout</span>
            </a>
        </li>
    </ul>
</nav>
