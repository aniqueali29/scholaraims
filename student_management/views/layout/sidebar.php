    <!-- Sidebar Start -->
    <aside class="left-sidebar">
      <!-- Sidebar scroll-->
      <div>
        <div class="brand-logo d-flex align-items-center justify-content-between">
          <a href="./index.php" class="text-nowrap logo-img">
            <?php
            // Logo Logic with branded ScholarAims fallback (Auto-detect Custom vs System Default)
            $logoPath = getInstitutionLogo($institution);
            ?>
            <img src="<?php echo htmlspecialchars($logoPath); ?>"
              alt="<?php echo htmlspecialchars($institution['institution_name']); ?>"
              class="sa-sidebar-logo"
              id="sidebarLogo">
          </a>
          <div class="close-btn d-xl-none d-block sidebartoggler cursor-pointer" id="sidebarCollapse">
            <i class="ti ti-x fs-6"></i>
          </div>
        </div>
        <!-- Sidebar navigation-->
        <nav class="sidebar-nav scroll-sidebar" data-simplebar="">
          <ul id="sidebarnav">
            <li class="sidebar-zone-heading">
              <span class="zone-badge zone-session"><i class="ti ti-calendar"></i> Session Relevant</span>
            </li>
            <li class="nav-small-cap">
              <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
              <span class="hide-menu">Management</span>
            </li>
            <li class="sidebar-item">
              <a class="sidebar-link js-open-session-modal" href="#">
                <span>
                  <i class="ti ti-calendar"></i>
                </span>
                <span class="hide-menu">Session:
                  <?php echo htmlspecialchars($institution['active_session'] ?? 'Active'); ?></span>
              </a>
            </li>
            <li class="sidebar-item">
              <a class="sidebar-link active" href="#" data-module="dashboard_home.php">
                <span>
                  <i class="ti ti-layout-dashboard"></i>
                </span>
                <span class="hide-menu">Dashboard</span>
              </a>
            </li>
            <?php if (isModuleEnabled('students', $institution) && checkPermission('students')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="students.php">
                  <span>
                    <i class="ti ti-users"></i>
                  </span>
                  <span class="hide-menu">Students</span>
                </a>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('attendance', $institution) && checkPermission('attendance')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="attendance.php">
                  <span>
                    <i class="ti ti-calendar-time"></i>
                  </span>
                  <span class="hide-menu">Subject Attendance</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="attendance_records.php">
                  <span>
                    <i class="ti ti-history"></i>
                  </span>
                  <span class="hide-menu">Subject Att. Records</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="global_attendance.php">
                  <span>
                    <i class="ti ti-scan"></i>
                  </span>
                  <span class="hide-menu">Card Scanning Att.</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="global_attendance_records.php">
                  <span>
                    <i class="ti ti-history"></i>
                  </span>
                  <span class="hide-menu">Daily Records (Scan)</span>
                </a>
              </li>
            <?php endif; ?>


            <?php if (isModuleEnabled('performance', $institution) && checkPermission('performance')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="performance.php">
                  <span>
                    <i class="ti ti-chart-bar"></i>
                  </span>
                  <span class="hide-menu">Performance</span>
                </a>
              </li>
            <?php endif; ?>


            <?php if (isModuleEnabled('academics', $institution) && (checkPermission('homework') || checkPermission('quizzes') || checkPermission('online_classes'))): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Academics</span>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('academics', $institution) && checkPermission('homework')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="homework.php">
                  <span>
                    <i class="ti ti-notebook"></i>
                  </span>
                  <span class="hide-menu">Homework</span>
                </a>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('academics', $institution) && checkPermission('online_classes')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="online_classes.php">
                  <span>
                    <i class="ti ti-video"></i>
                  </span>
                  <span class="hide-menu">Online Classes</span>
                </a>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('academics', $institution) && checkPermission('quizzes')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="quizzes.php">
                  <span>
                    <i class="ti ti-clipboard-text"></i>
                  </span>
                  <span class="hide-menu">Quizzes</span>
                </a>
              </li>
            <?php endif; ?>


            <?php
            $can_see_reg = (isModuleEnabled('registration', $institution) && (checkPermission('registration_form') || checkPermission('registration_records') || checkPermission('admit_card_builder')));
            $can_see_id = (isModuleEnabled('id_cards', $institution) && checkPermission('id_card_builder'));
            $can_see_qr = isModuleEnabled('qr_generator', $institution);

            if ($can_see_reg || $can_see_id || $can_see_qr):
              ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Online Registration</span>
              </li>

              <?php if ($can_see_reg): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="registration_builder.php">
                    <span>
                      <i class="ti ti-user-plus"></i>
                    </span>
                    <span class="hide-menu">Registration Form</span>
                  </a>
                </li>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="student_admissions.php">
                    <span>
                      <i class="ti ti-history"></i>
                    </span>
                    <span class="hide-menu">Registration Records</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (isModuleEnabled('admit_cards', $institution) && checkPermission('admit_card_builder') && isModuleEnabled('registration', $institution)): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="admit_card_builder.php">
                    <span>
                      <i class="ti ti-id-badge"></i>
                    </span>
                    <span class="hide-menu">Admit Card Builder</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if ($can_see_id): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="id_card_builder.php">
                    <span>
                      <i class="ti ti-id-badge-2"></i>
                    </span>
                    <span class="hide-menu">Student ID Cards</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if ($can_see_qr): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="qr_generator.php">
                    <span>
                      <i class="ti ti-qrcode"></i>
                    </span>
                    <span class="hide-menu">Bulk QR Generator</span>
                  </a>
                </li>
              <?php endif; ?>
            <?php endif; ?>

            <!-- Library Management System Module -->
            <?php if (isModuleEnabled('library', $institution)): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Library Manager</span>
              </li>
              <?php if (checkPermission('library') || in_array($_SESSION['role'] ?? '', ['super_admin', 'owner', 'institution_admin', 'admin'])): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="library_analytics.php">
                  <span>
                    <i class="ti ti-chart-bar"></i>
                  </span>
                  <span class="hide-menu">Library Analytics</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="library_books.php">
                  <span>
                    <i class="ti ti-books"></i>
                  </span>
                  <span class="hide-menu">Book Inventory</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="library_transactions.php">
                  <span>
                    <i class="ti ti-arrows-left-right"></i>
                  </span>
                  <span class="hide-menu">Book Transactions</span>
                </a>
              </li>
              <?php endif; ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="staff_library.php">
                  <span>
                    <i class="ti ti-book"></i>
                  </span>
                  <span class="hide-menu">My Library Portal</span>
                </a>
              </li>
            <?php endif; ?>

            <?php
            $can_see_finance = (isModuleEnabled('finance', $institution) && (checkPermission('finance') || checkPermission('fee_invoices')));
            $can_see_setup = (
              (isModuleEnabled('departments', $institution) && checkPermission('departments')) ||
              (isModuleEnabled('manage_classes', $institution) && checkPermission('manage_classes')) ||
              (isModuleEnabled('subjects', $institution) && checkPermission('subjects')) ||
              (isModuleEnabled('timetable', $institution) && (checkPermission('subjects') || checkPermission('timetable')))
            );
            $can_see_comm = (isModuleEnabled('announcements', $institution) && checkPermission('announcements'));
            $can_see_settings = (checkPermission('institution_profile') || checkPermission('staff_management') || checkPermission('module_management') || checkPermission('audit_logs') || checkPermission('sms_monitoring'));
            $can_see_global_zone = ($can_see_finance || $can_see_setup || $can_see_comm || $can_see_settings);

            if ($can_see_global_zone):
              ?>
              <li class="sidebar-zone-heading">
                <span class="zone-badge zone-global"><i class="ti ti-world"></i> Institution Global</span>
              </li>
            <?php endif; ?>
            <?php if (isModuleEnabled('finance', $institution) && (checkPermission('finance') || checkPermission('fee_invoices'))): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Finance & Accounts</span>
              </li>
              <?php if (checkPermission('finance')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="fees.php">
                    <span>
                      <i class="ti ti-cash"></i>
                    </span>
                    <span class="hide-menu">Fee & Expenses</span>
                  </a>
                </li>
              <?php endif; ?>
              <?php if (checkPermission('fee_invoices')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="fee_invoices.php">
                    <span>
                      <i class="ti ti-file-invoice"></i>
                    </span>
                    <span class="hide-menu">Invoices</span>
                  </a>
                </li>
              <?php endif; ?>
              <?php if (checkPermission('finance') || checkPermission('fee_invoices')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="fee_reports.php">
                    <span>
                      <i class="ti ti-report-money"></i>
                    </span>
                    <span class="hide-menu">Fee Reports</span>
                  </a>
                </li>
              <?php endif; ?>
            <?php endif; ?>






            <?php if ($can_see_setup): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Institutional Setup</span>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('departments', $institution) && checkPermission('departments')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="departments.php">
                  <span>
                    <i class="ti ti-sitemap"></i>
                  </span>
                  <span class="hide-menu">Departments</span>
                </a>
              </li>
            <?php endif; ?>
            <?php if (isModuleEnabled('manage_classes', $institution) && checkPermission('manage_classes')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="manage_classes.php">
                  <span>
                    <i class="ti ti-folders"></i>
                  </span>
                  <span class="hide-menu">Manage Classes</span>
                </a>
              </li>
            <?php endif; ?>




            <?php if (isModuleEnabled('subjects', $institution) && checkPermission('subjects')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="subjects.php">
                  <span>
                    <i class="ti ti-book"></i>
                  </span>
                  <span class="hide-menu">Subjects</span>
                </a>
              </li>
            <?php endif; ?>
            <?php if (isModuleEnabled('timetable', $institution) && (checkPermission('subjects') || checkPermission('timetable'))): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="timetables.php">
                  <span>
                    <i class="ti ti-calendar"></i>
                  </span>
                  <span class="hide-menu">Timetable</span>
                </a>
              </li>
            <?php endif; ?>


            <?php if (isModuleEnabled('announcements', $institution) && checkPermission('announcements')): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Communication</span>
              </li>
            <?php endif; ?>

            <?php if (isModuleEnabled('announcements', $institution) && checkPermission('announcements')): ?>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="announcements.php">
                  <span>
                    <i class="ti ti-speakerphone"></i>
                  </span>
                  <span class="hide-menu">Announcements</span>
                </a>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="sms_report.php">
                  <span>
                    <i class="ti ti-message-dots"></i>
                  </span>
                  <span class="hide-menu">SMS Logs & Reports</span>
                </a>
              </li>
            <?php endif; ?>


            <?php if (isset($_SESSION['role']) && $_SESSION['role'] !== 'institution_admin'): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">My Account</span>
              </li>
              <li class="sidebar-item">
                <a class="sidebar-link" href="#" data-module="staff_profile.php">
                  <span>
                    <i class="ti ti-user-circle"></i>
                  </span>
                  <span class="hide-menu">My Profile</span>
                </a>
              </li>
            <?php endif; ?>

            <?php if (checkPermission('institution_profile') || checkPermission('staff_management') || checkPermission('module_management') || checkPermission('audit_logs') || checkPermission('sms_monitoring')): ?>
              <li class="nav-small-cap">
                <i class="ti ti-dots nav-small-cap-icon fs-4"></i>
                <span class="hide-menu">Settings & Security</span>
              </li>
              <?php if (checkPermission('institution_profile')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="institution_profile.php">
                    <span>
                      <i class="ti ti-building"></i>
                    </span>
                    <span class="hide-menu">Institution Profile</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (checkPermission('staff_management')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="settings/staff_management.php">
                    <span>
                      <i class="ti ti-users"></i>
                    </span>
                    <span class="hide-menu">Staff Management</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'])): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="settings/role_management.php">
                    <span>
                      <i class="ti ti-shield-lock"></i>
                    </span>
                    <span class="hide-menu">Role Configuration</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (checkPermission('module_management')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="settings/module_management.php">
                    <span>
                      <i class="ti ti-settings-automation"></i>
                    </span>
                    <span class="hide-menu">Module Configuration</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (($_SESSION['role'] ?? '') === 'institution_admin'): /* Security Lockout */ ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="../student_management/license_status.php">
                    <span>
                      <i class="ti ti-shield-check"></i>
                    </span>
                    <span class="hide-menu">License Intelligence</span>
                  </a>
                </li>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="system-backups">
                    <span>
                      <i class="ti ti-database-export"></i>
                    </span>
                    <span class="hide-menu">System Backups</span>
                  </a>
                </li>
              <?php endif; /* End Security Lockout */ ?>

              <?php if (checkPermission('sms_monitoring')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="sms_debug.php">
                    <span>
                      <i class="ti ti-message-report"></i>
                    </span>
                    <span class="hide-menu">SMS Monitoring Console</span>
                  </a>
                </li>
              <?php endif; ?>

              <?php if (checkPermission('audit_logs')): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="#" data-module="audit_logs.php">
                    <span>
                      <i class="ti ti-history"></i>
                    </span>
                    <span class="hide-menu">Audit Logs</span>
                  </a>
                </li>
              <?php endif; ?>

            <?php endif; ?>
          </ul>
        </nav>
        <!-- End Sidebar navigation -->
      </div>
      <!-- End Sidebar scroll-->
    </aside>
    <!--  Sidebar End -->
