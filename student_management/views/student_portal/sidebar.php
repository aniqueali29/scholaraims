<?php
$sections = [
    'Overview' => ['overview' => ['layout-dashboard', 'Dashboard'], 'announcements' => ['speakerphone', 'Announcements']],
    'Academics' => ['subjects' => ['books', 'My subjects'], 'timetable' => ['calendar-time', 'Timetable'],
        'attendance' => ['calendar-check', 'Attendance'], 'scan' => ['scan', 'Scan attendance'], 'performance' => ['chart-bar', 'Performance']],
    'Learning' => ['homework' => ['clipboard-text', 'Assignments'], 'quizzes' => ['list-check', 'Quizzes'],
        'online_classes' => ['video', 'Online classes'], 'library' => ['book-2', 'Library']],
    'Account' => ['fees' => ['cash', 'My fees'], 'profile' => ['user-circle', 'My profile']],
];
?>
<nav class="sidebar sidebar-offcanvas" id="sidebar" aria-label="Student portal">
    <ul class="nav">
    <?php foreach ($sections as $heading => $items):
        $items = array_filter($items, fn($key) => isStudentPortalModuleEnabled($key, $institution), ARRAY_FILTER_USE_KEY);
        if (!$items) continue; ?>
        <li class="sp-group"><?= $heading ?></li>
        <?php foreach ($items as $key => [$icon, $label]): ?>
        <li class="nav-item<?= $key === 'overview' ? ' active' : '' ?>">
            <a class="nav-link<?= $key === 'announcements' ? ' portal-announcements-link' : '' ?>" href="#<?= $key === 'homework' ? 'assignments' : $key ?>">
                <i class="ti ti-<?= $icon ?> menu-icon"></i><span class="menu-title"><?= $label ?></span>
                <?php if (isset($studentModuleCounts[$key])): $count = $studentModuleCounts[$key]; ?>
                <span class="portal-sidebar-badge<?= $count ? '' : ' d-none' ?>" data-module-count="<?= $key ?>" title="<?= $count ?> unread"><?= $count > 99 ? '99+' : $count ?></span>
                <?php endif; ?>
            </a>
        </li>
        <?php endforeach; ?>
    <?php endforeach; ?>
        <li class="nav-item"><a class="nav-link" id="btnSidebarLogout" href="../auth/logout.php">
            <i class="ti ti-logout menu-icon text-danger"></i><span class="menu-title text-danger">Logout</span>
        </a></li>
    </ul>
</nav>

<nav class="sp-dock" aria-label="Quick navigation">
    <?php
    $shortcuts = [
        'overview' => ['home-2', 'Home'],
        'timetable' => ['calendar-time', 'Schedule'],
        'attendance' => ['calendar-check', 'Attendance'],
        'homework' => ['clipboard-text', 'Tasks'],
    ];
    foreach ($shortcuts as $key => [$icon, $label]):
        if (!isStudentPortalModuleEnabled($key, $institution)) continue; ?>
        <a href="#<?= $key === 'homework' ? 'assignments' : $key ?>">
            <i class="ti ti-<?= $icon ?>" aria-hidden="true"></i><?= $label ?>
        </a>
    <?php endforeach; ?>
    <button type="button" aria-haspopup="dialog" aria-controls="sp-menu">
        <i class="ti ti-layout-grid" aria-hidden="true"></i>More
    </button>
</nav>
<dialog id="sp-menu" aria-labelledby="sp-menu-title">
    <header><strong id="sp-menu-title">All pages</strong>
        <form method="dialog"><button aria-label="Close menu"><i class="ti ti-x"></i></button></form>
    </header>
</dialog>
