<!--  Header Start -->
<header class="app-header">
  <nav class="navbar navbar-expand-lg navbar-light px-3 px-md-4">
    <div class="d-flex align-items-center justify-content-between w-100 flex-nowrap">
      <ul class="navbar-nav align-items-center mb-0">
        <li class="nav-item d-block d-xl-none me-2">
          <button type="button" class="nav-link sidebartoggler nav-icon-hover border-0 bg-transparent" id="headerCollapse" aria-label="Toggle Navigation">
            <i class="ti ti-menu-2"></i>
          </button>
        </li>
      </ul>
      <div class="d-flex align-items-center justify-content-end gap-1 gap-sm-2 ms-auto" id="navbarNav">
        <ul class="navbar-nav flex-row ms-auto align-items-center justify-content-end gap-1 gap-sm-2 mb-0">
        <li class="nav-item">
          <div class="premium-search-box js-toggle-search-modal">
            <i class="ti ti-search"></i>
            <span>Search...</span>
            <div class="search-shortcut">CTRL + K</div>
          </div>
        </li>
        <?php if (checkPermission('announcements') && checkPermission('announcement_write')): ?>
          <li class="nav-item">
            <div class="premium-search-box messenger-header-btn js-open-compose-sms" title="Open Messenger">
              <i class="ti ti-message-2-share"></i>
              <span class="d-none d-md-inline">Messenger</span>
            </div>
          </li>
        <?php endif; ?>
        <?php if (isset($workspaceKey)): ?>
          <li class="nav-item sw-tools" data-workspace="<?= $workspaceKey ?>">
            <?php foreach (['pages'=>['star','Favorites and saved views'], 'tasks'=>['download','Background tasks'], 'alerts'=>['bell','Notifications'], 'preferences'=>['adjustments-horizontal','Workspace settings']] as $tool=>[$symbol,$label]): ?>
              <button type="button" data-tool="<?= $tool ?>" aria-haspopup="dialog" aria-label="<?= $label ?>" title="<?= $label ?>">
                <i class="ti ti-<?= $symbol ?>" aria-hidden="true"></i><span hidden></span>
              </button>
            <?php endforeach; ?>
          </li>
        <?php endif; ?>
        <li class="nav-item dropdown">
          <button type="button" class="nav-link nav-icon-hover p-1 border-0 bg-transparent" id="drop2" data-bs-toggle="dropdown" aria-expanded="false">
            <img src="<?php echo htmlspecialchars($profilePicView); ?>" alt="Profile" width="38" height="38"
              class="rounded-circle sa-profile-photo">
          </button>
          <div class="dropdown-menu dropdown-menu-end premium-profile-dropdown border-0" aria-labelledby="drop2">
            <div class="profile-header-clean">
              <div class="d-flex align-items-center gap-3">
                <div class="profile-avatar-wrap">
                  <img src="<?php echo htmlspecialchars($profilePicView); ?>" alt="Profile">
                </div>
                <div class="overflow-hidden me-auto">
                  <h6 class="profile-name-clean text-truncate mb-0"><?php echo htmlspecialchars($userData['name'] ?? 'Staff Member'); ?></h6>
                  <p class="profile-email-clean text-truncate mb-0"><?php echo htmlspecialchars($userData['email'] ?? ''); ?></p>
                  <div class="profile-role-clean text-truncate">
                    <?php echo htmlspecialchars(str_replace('_', ' ', $_SESSION['role'] ?? $userData['role'] ?? 'Staff')); ?>
                  </div>
                </div>
              </div>
              
              <?php if (!empty($userData['tech_name'])): ?>
                <div class="profile-tech-box">
                  <i class="ti ti-briefcase"></i>
                  <span class="text-truncate"><?php echo htmlspecialchars($userData['tech_name']); ?></span>
                </div>
              <?php endif; ?>
            </div>

            <div class="profile-menu-container">
              <a href="staff_profile.php" data-module="staff_profile.php"
                class="profile-menu-item-clean dropdown-item">
                <i class="ti ti-user"></i>
                <span>My Profile</span>
              </a>

              <?php if (($_SESSION['role'] ?? '') === 'super_admin' || checkPermission('institution_profile')): ?>
                <a href="institution_profile.php" data-module="institution_profile.php"
                  class="profile-menu-item-clean dropdown-item">
                  <i class="ti ti-settings"></i>
                  <span>Institution Settings</span>
                </a>
              <?php else: ?>
                <a href="staff_profile.php?focus=password" data-module="staff_profile.php?focus=password"
                  class="profile-menu-item-clean dropdown-item">
                  <i class="ti ti-lock"></i>
                  <span>Change Password</span>
                </a>
              <?php endif; ?>

              <a href="../auth/setup_2fa.php" class="profile-menu-item-clean dropdown-item">
                <i class="ti ti-shield-lock"></i>
                <span>Two-Factor Security</span>
              </a>

              <div class="dropdown-divider my-1 profile-menu-divider-clean"></div>
              
              <a href="../auth/logout.php" class="profile-menu-item-clean profile-menu-logout-clean dropdown-item js-handle-logout">
                <i class="ti ti-logout"></i>
                <span>Log out</span>
              </a>
            </div>
          </div>
        </li>
      </ul>
    </div>
  </div>
</nav>
</header>
<!--  Header End -->
