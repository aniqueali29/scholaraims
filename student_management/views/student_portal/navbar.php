<nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
    <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
        <a class="navbar-brand brand-logo p-0" href="student_portal.php"><img src="<?php echo htmlspecialchars($logoPath); ?>" alt="logo" /></a>
        <a class="navbar-brand brand-logo-mini p-0" href="student_portal.php"><img src="<?php echo htmlspecialchars($miniLogoPath); ?>" alt="logo" /></a>
    </div>
    <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
        <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
            <i class="fas fa-bars"></i>
        </button>
        <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas" aria-label="Open navigation">
            <i class="fas fa-bars"></i>
        </button>

        <ul class="navbar-nav navbar-nav-right align-items-center">
            <li class="nav-item dropdown portal-notifications">
                <button type="button" class="nav-link border-0 bg-transparent px-3 portal-notification-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                    <i class="fas fa-bell"></i>
                    <span class="portal-notification-badge<?php echo $studentNotificationUnreadCount > 0 ? '' : ' d-none'; ?>"><?php echo min(99, $studentNotificationUnreadCount); ?></span>
                </button>
                <div class="dropdown-menu dropdown-menu-end navbar-dropdown portal-notification-menu">
                    <div class="portal-notification-heading">
                        <span>Notifications</span>
                        <button type="button" class="portal-notification-mark-all<?php echo $studentNotificationUnreadCount > $studentAnnouncementUnreadCount ? '' : ' d-none'; ?>" title="Mark other notifications as read"><i class="fas fa-check-double"></i><span>Mark others read</span></button>
                    </div>
                    <div class="portal-notification-list">
                        <?php if (!$studentNotifications): ?>
                            <div class="portal-notification-empty">You are all caught up.</div>
                        <?php else: ?>
                            <?php foreach ($studentNotifications as $notice): ?>
                            <a class="portal-notification-item<?php echo empty($notice['is_read']) ? ' is-unread' : ''; ?>" href="#<?php echo htmlspecialchars($notice['route'], ENT_QUOTES); ?>" data-notification-id="<?php echo (int)$notice['id']; ?>" data-notification-source="<?php echo htmlspecialchars($notice['source_type'], ENT_QUOTES); ?>">
                                <span class="portal-notification-icon"><i class="fas <?php echo $notice['source_type'] === 'quiz' ? 'fa-clipboard-question' : ($notice['source_type'] === 'online_class' ? 'fa-video' : ($notice['source_type'] === 'announcement' ? 'fa-bullhorn' : 'fa-book-open')); ?>"></i></span>
                                <span class="portal-notification-copy">
                                    <strong><?php echo htmlspecialchars($notice['title']); ?></strong>
                                    <small><?php echo htmlspecialchars($notice['message']); ?></small>
                                </span>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </li>
            <li class="nav-item nav-profile dropdown">
                <button type="button" class="nav-link dropdown-toggle d-flex align-items-center bg-transparent border-0" data-bs-toggle="dropdown" id="profileDropdown">
                    <div class="me-3 d-none d-lg-block text-end">
                        <p class="mb-0 fw-bold line-height-1 text-dark"><?php echo htmlspecialchars($studentName); ?></p>
                        <small class="text-muted">
                            <?php echo htmlspecialchars($className); ?><?php echo !empty($sectionName) ? ' (' . htmlspecialchars($sectionName) . ')' : ''; ?>
                            <?php echo !empty($techName) ? ' • ' . htmlspecialchars($techName) : ''; ?>
                        </small>
                    </div>
                    <img src="<?php echo htmlspecialchars($profilePic); ?>" class="rounded-circle shadow-sm portal-profile-image" alt="profile" />
                </button>
                <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">
                    <?php if (isStudentPortalModuleEnabled('profile', $institution)): ?>
                    <a class="dropdown-item" href="#profile">
                        <i class="fas fa-user-circle text-primary me-2"></i> My Profile
                    </a>
                    <?php endif; ?>
                    <?php if (!empty($credSettings['allow_portal_self_service']) && empty($forcePasswordChange)): ?>
                    <a class="dropdown-item" href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#selfServicePasswordModal">
                        <i class="fas fa-key text-warning me-2"></i> Change Password
                    </a>
                    <?php endif; ?>
                    <a class="dropdown-item" id="btnHeaderLogout" href="../auth/logout.php">
                        <i class="fas fa-sign-out-alt text-danger me-2"></i> Logout
                    </a>
                </div>
            </li>
        </ul>
    </div>
</nav>
