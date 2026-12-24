<?php
// scholarAIMS Sidebar
$activeSessionName = (string)($institution['active_session'] ?? 'Active');
$sidebarUserName = (string)($userData['name'] ?? ($_SESSION['name'] ?? 'Staff Member'));
$sidebarUserRole = ucwords(str_replace('_', ' ', (string)($_SESSION['role'] ?? ($userData['role'] ?? 'Staff'))));
$sidebarUserAvatar = !empty($profilePicView) ? $profilePicView : '../assets/images/profile/user-1.jpg';

// ---------------------------------------------------------
// Granular Module Visibility & Permission Calculations
// ---------------------------------------------------------

// 1. Dashboard
$show_dashboard = checkPermission('dashboard_executive')
    || checkPermission('dashboard_faculty')
    || checkPermission('dashboard_finance')
    || checkPermission('dashboard_admissions');
$can_see_my_approvals = checkPermission('approve_fee_exemption');
$has_pending_my_approvals = false;
if ($can_see_my_approvals && !empty($_SESSION['user_id']) && !empty($institution['id'])) {
    require_once __DIR__ . '/../../../includes/FeeExemptionService.php';
    $sidebarApprovalService = new FeeExemptionService(
        $conn,
        (int)$institution['id'],
        !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null
    );
    $sidebarApprovalCounts = $sidebarApprovalService->getMyApprovalsCounts(
        (int)$_SESSION['user_id'],
        checkPermission('staff_management')
    );
    $has_pending_my_approvals = (int)$sidebarApprovalCounts['pending'] > 0
        || (int)$sidebarApprovalCounts['assignment_required'] > 0;
}

// 2. Academic
$can_see_students = isModuleEnabled('students', $institution) && checkPermission('students');
$can_add_students  = $can_see_students && checkPermission('admission_lifecycle');
$can_see_promotion = isModuleEnabled('students', $institution) && checkPermission('promotion_management');
$can_see_departments = isModuleEnabled('departments', $institution) && checkPermission('departments');
$can_see_manage_classes = isModuleEnabled('manage_classes', $institution) && checkPermission('manage_classes');
$can_see_subjects = isModuleEnabled('subjects', $institution) && checkPermission('subjects');
$can_see_timetable = isModuleEnabled('timetable', $institution) && checkPermission('timetable');
$can_see_id = isModuleEnabled('id_cards', $institution) && checkPermission('id_card_builder');
$can_see_qr = isModuleEnabled('qr_generator', $institution) && checkPermission('qr_generator');
$can_see_roll_numbers = checkPermission('roll_number_settings');
$show_academic_setup = $can_see_roll_numbers || $can_see_departments || $can_see_manage_classes || $can_see_subjects || $can_see_timetable;
$show_academic_tools = $can_see_id || $can_see_qr;
$academic_group_count = (int)$can_see_students + (int)$show_academic_setup + (int)$show_academic_tools;
$show_academic = $academic_group_count > 0;

// 3. Attendance
$has_attendance_module = isModuleEnabled('attendance', $institution);
$can_see_attendance = $has_attendance_module && checkPermission('attendance');
$can_see_attendance_records = $has_attendance_module && checkPermission('attendance_records');
$can_see_attendance_scanning = $has_attendance_module && hasInstitutionWideScannerScope() && checkPermission('attendance_scanning');
$can_see_attendance_scan_records = $has_attendance_module && hasInstitutionWideScannerScope() && checkPermission('attendance_scan_records');
$can_see_exit_authorizations = $has_attendance_module && (checkPermission('student_exit_authorizations_view') || checkPermission('student_exit_authorizations_create') || checkPermission('student_exit_authorizations_revoke'));
$show_attendance = $can_see_attendance || $can_see_attendance_records || $can_see_attendance_scanning || $can_see_attendance_scan_records || $can_see_exit_authorizations;

// 4. Learning & Performance
$can_see_performance = isModuleEnabled('performance', $institution) && checkPermission('performance');
$can_see_homework = isModuleEnabled('academics', $institution) && checkPermission('homework');
$can_see_online_classes = isModuleEnabled('academics', $institution) && checkPermission('online_classes');
$can_see_quizzes = isModuleEnabled('academics', $institution) && checkPermission('quizzes');
$show_learning = ($can_see_performance || $can_see_homework || $can_see_online_classes || $can_see_quizzes);

// 5. Finance & Accounts
$has_finance_module = isModuleEnabled('finance', $institution);
$can_see_finance_dashboard = $has_finance_module && checkPermission('dashboard_finance');
$can_see_fees = $has_finance_module && (checkPermission('fee_management') || checkPermission('finance'));
$can_see_expenses = $has_finance_module && (checkPermission('expense_management') || checkPermission('finance'));
$can_see_invoices = $has_finance_module && (checkPermission('fee_invoices') || checkPermission('fee_invoice_view'));
$can_see_student_fee_structure = $has_finance_module && checkPermission('student_fee_structure_view');
$can_see_emergency_receipts = $has_finance_module && checkPermission('emergency_receipts');
$can_see_fee_reports = $has_finance_module && (checkPermission('fee_reports') || checkPermission('finance'));
$can_see_bank_reconciliation = $has_finance_module && checkPermission('bank_reconciliation_view');
$can_see_payroll = $has_finance_module && checkPermission('payroll');
$can_see_daybook = $has_finance_module && (checkPermission('accounting_daybook') || checkPermission('finance'));
$can_see_finance_settings = $has_finance_module && checkPermission('finance_settings');
$can_see_finance_help = $has_finance_module && (checkPermission('finance_help') || checkPermission('dashboard_finance') || checkPermission('finance') || checkPermission('fee_invoices'));
$show_finance = ($can_see_finance_dashboard || $can_see_fees || $can_see_expenses || $can_see_invoices || $can_see_student_fee_structure || $can_see_emergency_receipts || $can_see_fee_reports || $can_see_bank_reconciliation || $can_see_payroll || $can_see_daybook || $can_see_finance_settings || $can_see_finance_help);

// 6. Online Admissions
$can_see_registration_records = isModuleEnabled('registration', $institution) && checkPermission('registration_records');
$can_see_registration_form = isModuleEnabled('registration', $institution) && checkPermission('registration_form');
$show_online_admissions = ($can_see_registration_records || $can_see_registration_form);

// 6a. Admission Operations
$can_see_admission_directory = isModuleEnabled('students', $institution)
    && (checkPermission('admission_students')
        || ($can_see_students && checkPermission('admission_lifecycle')));
$can_see_admission_vouchers = checkPermission('admission_intake');
$can_see_admission_collect = checkPermission('admission_collect_fees');
$can_see_admission_locations = checkPermission('admission_locations');
$can_see_admission_reports = checkPermission('admission_reports');
$can_see_admissions_dashboard = checkPermission('dashboard_admissions');
$show_admission = ($can_see_admissions_dashboard || $can_see_admission_directory || $can_see_admission_vouchers || $can_see_admission_collect || $can_see_admission_locations || $can_see_admission_reports);

// 7. Registration & Examinations
$can_see_examinations_dashboard = checkPermission('dashboard_examinations');
$can_see_exam_students = checkPermission('exam_students');
$can_see_admit_cards = isModuleEnabled('admit_cards', $institution) && checkPermission('admit_card_builder');
require_once __DIR__ . '/../../../includes/ExaminationNavigation.php';
$examWorkflows = ExaminationNavigation::pages();
$can_see_academic_policies = !empty($examWorkflows);
$show_identity = ($can_see_academic_policies || $can_see_examinations_dashboard || $can_see_exam_students || $can_see_admit_cards);

// 8. Library
$has_library_module = isModuleEnabled('library', $institution);
$has_all_library_access = checkPermission('library');
$can_see_library_analytics = $has_library_module && (checkPermission('library_analytics') || $has_all_library_access);
$can_see_library_books = $has_library_module && (checkPermission('library_books') || $has_all_library_access);
$can_see_library_transactions = $has_library_module && (checkPermission('library_transactions') || $has_all_library_access);
$can_see_library_audit = $has_library_module && (checkPermission('library_audit') || $has_all_library_access);
$can_see_staff_library = $has_library_module && (checkPermission('staff_library') || checkPermission('library'));
$show_library = ($can_see_library_analytics || $can_see_library_books || $can_see_library_transactions || $can_see_library_audit || $can_see_staff_library);

// 9. Communication
$can_see_announcements = isModuleEnabled('announcements', $institution) && checkPermission('announcements');
$can_see_comm_logs = isModuleEnabled('communication_logs', $institution) && checkPermission('communication_logs');
$can_see_email_center = isModuleEnabled('email_center', $institution) && checkPermission('email_administration');
$can_see_sms_monitor = isModuleEnabled('sms_monitoring', $institution) && checkPermission('sms_monitoring');
$show_communication = ($can_see_announcements || $can_see_comm_logs || $can_see_email_center || $can_see_sms_monitor);

// 10. Settings & Administration
$can_see_profile = isset($_SESSION['role']) && $_SESSION['role'] !== 'super_admin';
$can_see_inst_profile = checkPermission('institution_profile');
$can_see_staff_mgmt = checkPermission('staff_management');
$can_see_role_mgmt = checkPermission('role_management');
$can_see_module_mgmt = checkPermission('module_management');
$is_inst_admin = ($_SESSION['role'] ?? '') === 'super_admin';
$can_see_system_backups = $is_inst_admin && BackupService::isSingleInstitutionInstallation($conn);
$can_see_audit_logs = checkPermission('audit_logs');
$can_see_security_center = checkPermission('security_sessions_view') || checkPermission('security_alerts_view');
$can_see_student_credentials = checkPermission('student_credentials');
$show_settings = ($can_see_profile || $can_see_inst_profile || $can_see_staff_mgmt || $can_see_role_mgmt || $can_see_module_mgmt || $is_inst_admin || $can_see_audit_logs || $can_see_security_center || $can_see_student_credentials || $can_see_promotion);
?>
    <!-- Sidebar Start -->
    <aside class="left-sidebar d-flex flex-column justify-content-between">
      <!-- Sidebar main content (Logo, Session Switcher & Navigation) -->
      <div class="sidebar-main-content flex-grow-1 d-flex flex-column overflow-hidden">
        <div class="brand-logo d-flex align-items-center justify-content-between">
          <a href="dashboard_home.php" class="text-nowrap logo-img">
            <img src="<?php echo htmlspecialchars(getInstitutionLogo($institution)); ?>" width="180" alt="Logo" class="sa-brand-logo" />
          </a>
          <div class="close-btn d-xl-none d-block sidebartoggler cursor-pointer" id="sidebarCollapse">
            <i class="ti ti-x fs-8"></i>
          </div>
        </div>
        <!-- Standalone Session Selector Widget -->
        <div class="sidebar-session-widget">
          <button type="button" class="sidebar-session-btn js-open-session-modal w-100 d-flex align-items-center justify-content-between border-0" title="Switch Academic Session" aria-label="Current session: <?php echo htmlspecialchars($activeSessionName, ENT_QUOTES, 'UTF-8'); ?>">
            <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
              <span class="session-icon-badge" aria-hidden="true">
                <i class="ti ti-calendar-event"></i>
              </span>
              <span class="session-year-text text-truncate">
                <?php echo htmlspecialchars($activeSessionName, ENT_QUOTES, 'UTF-8'); ?>
              </span>
              <span class="session-active-pill d-inline-flex align-items-center gap-1">
                <span class="session-pulse-dot" aria-hidden="true"></span>
                Active
              </span>
            </div>
            <i class="ti ti-selector session-switch-chevron" aria-hidden="true"></i>
          </button>
        </div>
        <!-- Sidebar navigation-->
        <nav class="sidebar-nav scroll-sidebar flex-grow-1" data-simplebar="">
          <ul id="sidebarnav">

            <!-- Category: Core -->
            <?php
            $showReports = empty($_SESSION['impersonation']) && empty($_SESSION['is_demo']) && (
                (checkPermission('admission_reports') && hasInstitutionWideAcademicScope()) ||
                (checkPermission('attendance_scan_records') && hasInstitutionWideScannerScope()) ||
                (checkPermission('fee_report_export') && (checkPermission('fee_reports') || checkPermission('finance')))
            );
            if ($show_dashboard || $can_see_my_approvals || $showReports): ?>
              <li class="nav-small-cap">
                <span class="hide-menu">Core</span>
              </li>
              <?php if ($show_dashboard): ?>
              <!-- 1. Dashboard -->
              <li class="sidebar-item">
                <a class="sidebar-link active" href="dashboard_home.php" data-module="dashboard_home.php">
                  <span class="sidebar-icon">
                    <i class="ti ti-layout-dashboard"></i>
                  </span>
                  <span class="hide-menu">Dashboard</span>
                </a>
              </li>
              <?php endif; ?>
              <?php if ($can_see_my_approvals): ?>
                <!-- My Approvals -->
                <li class="sidebar-item">
                  <a class="sidebar-link" href="my_approvals.php" data-module="my_approvals.php">
                    <span class="sidebar-icon sidebar-approval-icon">
                      <i class="ti ti-checklist"></i>
                      <?php if ($has_pending_my_approvals): ?>
                        <span class="sidebar-approval-dot" title="Pending approvals" aria-label="Pending approvals"></span>
                      <?php endif; ?>
                    </span>
                    <span class="hide-menu">My Approvals</span>
                  </a>
                </li>
              <?php endif; ?>
              <?php if ($showReports): ?>
                <li class="sidebar-item">
                  <a class="sidebar-link" href="scheduled_reports.php" data-module="scheduled_reports.php">
                    <span class="sidebar-icon"><i class="ti ti-calendar-time"></i></span>
                    <span class="hide-menu">Scheduled Reports</span>
                  </a>
                </li>
              <?php endif; ?>
            <?php endif; ?>

            <!-- Category: Academic Operations -->
            <?php if ($show_academic || $show_attendance || $show_learning): ?>
              <li class="nav-small-cap">
                <span class="hide-menu">Academic Operations</span>
              </li>
            <?php endif; ?>

            <!-- 2. Academic -->
            <?php if ($show_academic): ?>
              <li class="sidebar-item has-submenu">
                <a class="sidebar-link has-arrow" href="javascript:void(0)" aria-expanded="false" data-group="academic">
                  <span class="sidebar-icon">
                    <i class="ti ti-school"></i>
                  </span>
                  <span class="hide-menu">Academic</span>
                  <i class="ti ti-chevron-right submenu-arrow"></i>
                </a>
                <ul aria-expanded="false" class="collapse first-level" id="submenu-academic">
                  <?php if ($can_see_students): ?>
                    <?php if ($academic_group_count > 1): ?>
                      <li class="academic-group-label"><span class="hide-menu">Student records</span></li>
                    <?php endif; ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="students.php?context=academic" data-module="students.php?context=academic">
                        <span><i class="ti ti-users"></i></span>
                        <span class="hide-menu">Students</span>
                      </a>
                    </li>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="alumni.php" data-module="alumni.php">
                        <span><i class="ti ti-certificate"></i></span>
                        <span class="hide-menu">Alumni Directory</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($show_academic_setup && $academic_group_count > 1): ?>
                    <li class="academic-group-label"><span class="hide-menu">Academic setup</span></li>
                  <?php endif; ?>
                  <?php if ($can_see_departments): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="departments.php" data-module="departments.php">
                        <span><i class="ti ti-sitemap"></i></span>
                        <span class="hide-menu">Programs</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_manage_classes): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="manage_classes.php" data-module="manage_classes.php">
                        <span><i class="ti ti-folders"></i></span>
                        <span class="hide-menu">Classes &amp; Sections</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_subjects): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="subjects.php" data-module="subjects.php">
                        <span><i class="ti ti-book"></i></span>
                        <span class="hide-menu">Subjects</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_timetable): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="timetables.php" data-module="timetables.php">
                        <span><i class="ti ti-calendar-time"></i></span>
                        <span class="hide-menu">Timetable</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_roll_numbers): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="roll_number_settings.php" data-module="roll_number_settings.php">
                        <span><i class="ti ti-number"></i></span>
                        <span class="hide-menu">Roll Number &amp; Shift</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($show_academic_tools && $academic_group_count > 1): ?>
                    <li class="academic-group-label"><span class="hide-menu">ID &amp; QR tools</span></li>
                  <?php endif; ?>
                  <?php if ($can_see_id): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="id_card_builder.php" data-module="id_card_builder.php">
                        <span><i class="ti ti-id"></i></span>
                        <span class="hide-menu">Student ID Cards</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_qr): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="qr_generator.php" data-module="qr_generator.php">
                        <span><i class="ti ti-qrcode"></i></span>
                        <span class="hide-menu">Bulk QR Generator</span>
                      </a>
                    </li>
                  <?php endif; ?>
                </ul>
              </li>
            <?php endif; ?>

            <!-- 3. Attendance -->
            <?php if ($show_attendance): ?>
              <li class="sidebar-item has-submenu">
                <a class="sidebar-link has-arrow" href="javascript:void(0)" aria-expanded="false" data-group="attendance">
                  <span class="sidebar-icon">
                    <i class="ti ti-calendar-check"></i>
                  </span>
                  <span class="hide-menu">Attendance</span>
                  <i class="ti ti-chevron-right submenu-arrow"></i>
                </a>
                <ul aria-expanded="false" class="collapse first-level" id="submenu-attendance">
                  <?php if ($can_see_attendance): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="attendance.php" data-module="attendance.php">
                        <span><i class="ti ti-calendar-check"></i></span>
                        <span class="hide-menu">Subject Attendance</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_attendance_records): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="attendance_records.php" data-module="attendance_records.php">
                        <span><i class="ti ti-history"></i></span>
                        <span class="hide-menu">Subject Att. Records</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_attendance_scanning): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="global_attendance.php" data-module="global_attendance.php">
                        <span><i class="ti ti-scan"></i></span>
                        <span class="hide-menu">Card Scanning Att.</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_attendance_scan_records): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="global_attendance_records.php" data-module="global_attendance_records.php">
                        <span><i class="ti ti-list-check"></i></span>
                        <span class="hide-menu">Daily Records (Scan)</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_exit_authorizations): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="student_exit_authorizations.php" data-module="student_exit_authorizations.php">
                        <span><i class="ti ti-door-exit"></i></span>
                        <span class="hide-menu">Exit Authorizations</span>
                      </a>
                    </li>
                  <?php endif; ?>
                </ul>
              </li>
            <?php endif; ?>

            <!-- 4. Learning -->
            <?php if ($show_learning): ?>
              <li class="sidebar-item has-submenu">
                <a class="sidebar-link has-arrow" href="javascript:void(0)" aria-expanded="false" data-group="learning">
                  <span class="sidebar-icon">
                    <i class="ti ti-book-2"></i>
                  </span>
                  <span class="hide-menu">Learning</span>
                  <i class="ti ti-chevron-right submenu-arrow"></i>
                </a>
                <ul aria-expanded="false" class="collapse first-level" id="submenu-learning">
                  <?php if ($can_see_performance): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="performance.php" data-module="performance.php">
                        <span><i class="ti ti-chart-bar"></i></span>
                        <span class="hide-menu">Performance Analytics</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_homework): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="homework.php" data-module="homework.php">
                        <span><i class="ti ti-notebook"></i></span>
                        <span class="hide-menu">Assignments</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_online_classes): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="online_classes.php" data-module="online_classes.php">
                        <span><i class="ti ti-video"></i></span>
                        <span class="hide-menu">Online Classes</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_quizzes): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="quizzes.php" data-module="quizzes.php">
                        <span><i class="ti ti-clipboard-text"></i></span>
                        <span class="hide-menu">Quizzes</span>
                      </a>
                    </li>
                  <?php endif; ?>
                </ul>
              </li>
            <?php endif; ?>

            <!-- Category: Campus Management -->
            <?php if ($show_admission || $show_finance || $show_online_admissions || $show_identity || $show_library || $show_communication): ?>
              <li class="nav-small-cap">
                <span class="hide-menu">Campus Management</span>
              </li>
            <?php endif; ?>

            <!-- Admission -->
            <?php if ($show_admission): ?>
              <li class="sidebar-item has-submenu">
                <a class="sidebar-link has-arrow" href="javascript:void(0)" aria-expanded="false" data-group="admission">
                  <span class="sidebar-icon">
                    <i class="ti ti-user-check"></i>
                  </span>
                  <span class="hide-menu">Admission</span>
                  <i class="ti ti-chevron-right submenu-arrow"></i>
                </a>
                <ul aria-expanded="false" class="collapse first-level" id="submenu-admission">
                  <?php if ($can_see_admissions_dashboard): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="dashboard.php?view=admissions" data-module="dashboard_home.php?view=admissions">
                        <span><i class="ti ti-dashboard"></i></span>
                        <span class="hide-menu">Admissions Dashboard</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_admission_directory): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="students.php?context=admission" data-module="students.php?context=admission">
                        <span><i class="ti ti-users"></i></span>
                        <span class="hide-menu">Students</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_admission_vouchers): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="admission_form_vouchers.php" data-module="admission_form_vouchers.php">
                        <span><i class="ti ti-clipboard-list"></i></span>
                        <span class="hide-menu">Admission Intake</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_admission_collect): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="admission_collect_fees.php" data-module="admission_collect_fees.php">
                        <span><i class="ti ti-cash"></i></span>
                        <span class="hide-menu">Collect Fees</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_admission_locations): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="student_locations.php" data-module="student_locations.php">
                        <span><i class="ti ti-map-pin"></i></span>
                        <span class="hide-menu">Admission Locations</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_admission_reports): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="admission_reports.php" data-module="admission_reports.php">
                        <span><i class="ti ti-report-analytics"></i></span>
                        <span class="hide-menu">Reports</span>
                      </a>
                    </li>
                  <?php endif; ?>
                </ul>
              </li>
            <?php endif; ?>

            <!-- 5. Finance -->
            <?php if ($show_finance): ?>
              <li class="sidebar-item has-submenu">
                <a class="sidebar-link has-arrow" href="javascript:void(0)" aria-expanded="false" data-group="finance">
                  <span class="sidebar-icon">
                    <i class="ti ti-cash-banknote"></i>
                  </span>
                  <span class="hide-menu">Finance</span>
                  <i class="ti ti-chevron-right submenu-arrow"></i>
                </a>
                <ul aria-expanded="false" class="collapse first-level" id="submenu-finance">
                  <?php if ($can_see_finance_dashboard): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="dashboard.php?view=finance" data-module="dashboard_home.php?view=finance">
                        <span><i class="ti ti-dashboard"></i></span>
                        <span class="hide-menu">Finance Dashboard</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_fees): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="fees.php" data-module="fees.php">
                        <span><i class="ti ti-cash"></i></span>
                        <span class="hide-menu">Fee Management</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_expenses): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="expense_management.php" data-module="expense_management.php">
                        <span><i class="ti ti-receipt"></i></span>
                        <span class="hide-menu">Expense Management</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_invoices): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="fee_invoices.php" data-module="fee_invoices.php">
                        <span><i class="ti ti-file-invoice"></i></span>
                        <span class="hide-menu">Invoices</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_student_fee_structure): ?>
                        <li class="sidebar-item"><a class="sidebar-link" href="student_fee_structure.php" data-module="student_fee_structure.php"><span><i class="ti ti-file-dollar"></i></span><span class="hide-menu">Student Fees &amp; Concessions</span></a></li>
                  <?php endif; ?>
                  <?php if ($can_see_emergency_receipts): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="emergency_receipts.php" data-module="emergency_receipts.php">
                        <span><i class="ti ti-receipt"></i></span>
                        <span class="hide-menu">Emergency Receipts</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_bank_reconciliation): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="bank_reconciliation.php" data-module="bank_reconciliation.php">
                        <span><i class="ti ti-building-bank"></i></span>
                        <span class="hide-menu">Bank Reconciliation</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_fee_reports): ?>
                    <li class="sidebar-item has-submenu fee-reports-sidebar-group">
                      <a class="sidebar-link fee-reports-toggle" href="#submenu-fee-reports" data-bs-toggle="collapse" aria-controls="submenu-fee-reports" aria-expanded="false" data-group="fee-reports">
                        <span><i class="ti ti-report-money"></i></span>
                        <span class="hide-menu">Reports</span>
                        <i class="ti ti-chevron-right submenu-arrow"></i>
                      </a>
                      <ul aria-expanded="false" class="collapse second-level" id="submenu-fee-reports">
                        <li class="sidebar-item"><a class="sidebar-link" href="fee_reports.php?report=student-fee-position" data-module="fee_reports.php?report=student-fee-position"><span><i class="ti ti-user-check"></i></span><span class="hide-menu">Student Fee Position</span></a></li>
                        <li class="sidebar-item"><a class="sidebar-link" href="fee_reports.php?report=technology-summary" data-module="fee_reports.php?report=technology-summary"><span><i class="ti ti-chart-bar"></i></span><span class="hide-menu">Technology Summary</span></a></li>
                        <li class="sidebar-item"><a class="sidebar-link" href="fee_reports.php?report=payments" data-module="fee_reports.php?report=payments"><span><i class="ti ti-receipt"></i></span><span class="hide-menu">Payment Register</span></a></li>
                        <li class="sidebar-item"><a class="sidebar-link" href="fee_reports.php?report=daily-cash" data-module="fee_reports.php?report=daily-cash"><span><i class="ti ti-cash"></i></span><span class="hide-menu">Daily Cash Collection</span></a></li>
                        <li class="sidebar-item"><a class="sidebar-link" href="fee_reports.php?report=challan-register" data-module="fee_reports.php?report=challan-register" title="Invoices by issue month, payments, and outstanding balance"><span><i class="ti ti-file-invoice"></i></span><span class="hide-menu">Invoice Payments</span></a></li>
                        <li class="sidebar-item"><a class="sidebar-link" href="fee_reports.php?report=defaulters" data-module="fee_reports.php?report=defaulters"><span><i class="ti ti-user-exclamation"></i></span><span class="hide-menu">Outstanding &amp; Overdue</span></a></li>
                        <li class="sidebar-item"><a class="sidebar-link" href="fee_reports.php?report=fee-heads" data-module="fee_reports.php?report=fee-heads"><span><i class="ti ti-layers-subtract"></i></span><span class="hide-menu">Fee Analysis</span></a></li>
                        <li class="sidebar-item"><a class="sidebar-link" href="fee_reports.php?report=concessions" data-module="fee_reports.php?report=concessions"><span><i class="ti ti-discount"></i></span><span class="hide-menu">Concessions &amp; Freeship</span></a></li>

                        <li class="sidebar-item px-3 pt-2 pb-1"><span class="hide-menu text-uppercase text-muted fw-bold" style="font-size: 10px; letter-spacing: .06em;">Advanced Reports</span></li>
                        <li class="sidebar-item"><a class="sidebar-link" href="fee_reports.php?report=installment-balances" data-module="fee_reports.php?report=installment-balances"><span><i class="ti ti-list-numbers"></i></span><span class="hide-menu">Installment &amp; Legacy</span></a></li>
                        <li class="sidebar-item"><a class="sidebar-link" href="fee_reports.php?report=student-ledger" data-module="fee_reports.php?report=student-ledger"><span><i class="ti ti-book"></i></span><span class="hide-menu">Fee Audit &amp; Aging</span></a></li>
                        <li class="sidebar-item"><a class="sidebar-link" href="fee_reports.php?report=admit-card-clearance" data-module="fee_reports.php?report=admit-card-clearance"><span><i class="ti ti-shield-check"></i></span><span class="hide-menu">Exam Clearance</span></a></li>
                      </ul>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_payroll): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="payroll.php" data-module="payroll.php">
                        <span><i class="ti ti-receipt-tax"></i></span>
                        <span class="hide-menu">Payroll &amp; EOBI</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_daybook): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="daybook.php" data-module="daybook.php">
                        <span><i class="ti ti-book-2"></i></span>
                        <span class="hide-menu">Accounting Daybook</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_finance_settings): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="finance_settings.php" data-module="finance_settings">
                        <span><i class="ti ti-settings"></i></span>
                        <span class="hide-menu">Finance Settings</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_finance_help): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="finance_help.php" data-module="finance_help.php">
                        <span><i class="ti ti-help-circle"></i></span>
                        <span class="hide-menu">Finance Help</span>
                      </a>
                    </li>
                  <?php endif; ?>
                </ul>
              </li>
            <?php endif; ?>

            <!-- 6. Online Admissions -->
            <?php if ($show_online_admissions): ?>
              <li class="sidebar-item has-submenu">
                <a class="sidebar-link has-arrow" href="javascript:void(0)" aria-expanded="false" data-group="online-admissions">
                  <span class="sidebar-icon">
                    <i class="ti ti-user-plus"></i>
                  </span>
                  <span class="hide-menu">Online Admissions</span>
                  <i class="ti ti-chevron-right submenu-arrow"></i>
                </a>
                <ul aria-expanded="false" class="collapse first-level" id="submenu-online-admissions">
                  <?php if ($can_see_registration_records): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="student_admissions.php" data-module="student_admissions.php">
                        <span><i class="ti ti-clipboard-list"></i></span>
                        <span class="hide-menu">Admission Records</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_registration_form): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="registration_builder.php" data-module="registration_builder.php">
                        <span><i class="ti ti-forms"></i></span>
                        <span class="hide-menu">Admission Form Builder</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_registration_form || $can_see_registration_records): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="../registration-portal/" target="_blank" rel="noopener noreferrer">
                        <span><i class="ti ti-external-link"></i></span>
                        <span class="hide-menu">Public Portal Entry</span>
                      </a>
                    </li>
                  <?php endif; ?>
                </ul>
              </li>
            <?php endif; ?>

            <!-- 7. Registration & Examinations -->
            <?php if ($show_identity): ?>
              <li class="sidebar-item has-submenu">
                <a class="sidebar-link has-arrow" href="javascript:void(0)" aria-expanded="false" data-group="identity">
                  <span class="sidebar-icon">
                    <i class="ti ti-id-badge-2"></i>
                  </span>
                  <span class="hide-menu">Registration &amp; Examinations</span>
                  <i class="ti ti-chevron-right submenu-arrow"></i>
                </a>
                <ul aria-expanded="false" class="collapse first-level" id="submenu-identity">
                    <?php if ($can_see_examinations_dashboard): ?>
                    <li class="sidebar-item">
                    <a class="sidebar-link" href="examination_dashboard.php" data-module="examination_dashboard.php">
                      <span><i class="ti ti-dashboard"></i></span>
                      <span class="hide-menu">Dashboard</span>
                    </a>
                  </li>
                  <?php endif; ?>
                  <?php if ($can_see_exam_students): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="students.php?context=examination" data-module="students.php?context=examination">
                        <span><i class="ti ti-users"></i></span>
                        <span class="hide-menu">Student Registration</span>
                      </a>
                    </li>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="sbte_registration_reports.php" data-module="sbte_registration_reports.php">
                        <span><i class="ti ti-report-analytics"></i></span>
                        <span class="hide-menu">Board Registration &amp; Reports</span>
                      </a>
                    </li>
                    <?php endif; ?>
                  <?php if ($can_see_admit_cards): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="admit_card_builder.php" data-module="admit_card_builder.php">
                        <span><i class="ti ti-id-badge"></i></span>
                        <span class="hide-menu">Admit Card Designer</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php
                    $groupPolicies = isset($examWorkflows['overview']);
                    $policyTools = array_filter($examWorkflows, static fn($page) => !empty($page['optional']));
                    $policyStep = 0;
                    if ($groupPolicies):
                  ?>
                    <li class="sidebar-item has-submenu policy-sidebar-group">
                      <a class="sidebar-link" href="<?= htmlspecialchars($examWorkflows['overview']['module']) ?>" data-nav-module="<?= htmlspecialchars($examWorkflows['overview']['module']) ?>">
                        <span><i class="ti ti-adjustments" aria-hidden="true"></i></span>
                        <span class="hide-menu">Academic Policies</span>
                      </a>
                      <button type="button" class="policy-steps-toggle" aria-label="Toggle academic policy steps"
                              aria-expanded="false" aria-controls="submenu-policy-steps">
                        <i class="ti ti-chevron-right" aria-hidden="true"></i>
                      </button>
                      <ul class="collapse second-level" id="submenu-policy-steps" aria-label="Academic policy steps">
                  <?php endif; ?>
                  <?php foreach (array_diff_key($examWorkflows, $policyTools) as $workflowKey => $_examLink): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="<?= htmlspecialchars($_examLink['module']) ?>" data-module="<?= htmlspecialchars($_examLink['module']) ?>">
                        <?php if ($groupPolicies && $workflowKey !== 'overview'): ?>
                          <span class="policy-step-number"><?= ++$policyStep ?></span>
                        <?php else: ?>
                          <span><i class="<?= htmlspecialchars($_examLink['icon']) ?>"></i></span>
                        <?php endif; ?>
                        <span class="hide-menu"><?= htmlspecialchars(['overview'=>'Dashboard','policies'=>'Policies'][$workflowKey] ?? $_examLink['label']) ?></span>
                      </a>
                    </li>
                  <?php endforeach; ?>
                  <?php if ($policyTools): ?>
                    <li class="sidebar-item has-submenu policy-tools-group">
                      <button type="button" class="sidebar-link policy-steps-toggle policy-tools-toggle"
                              aria-expanded="false" aria-controls="submenu-policy-tools">
                        <span><i class="ti ti-tools" aria-hidden="true"></i></span>
                        <span class="hide-menu">Optional Tools</span>
                        <i class="ti ti-chevron-right" aria-hidden="true"></i>
                      </button>
                      <ul class="collapse" id="submenu-policy-tools" aria-label="Optional tools">
                        <?php foreach ($policyTools as $tool): ?>
                          <li class="sidebar-item">
                            <a class="sidebar-link" href="<?= htmlspecialchars($tool['module']) ?>" data-module="<?= htmlspecialchars($tool['module']) ?>">
                              <span><i class="<?= htmlspecialchars($tool['icon']) ?>" aria-hidden="true"></i></span>
                              <span class="hide-menu"><?= htmlspecialchars($tool['label']) ?></span>
                            </a>
                          </li>
                        <?php endforeach; ?>
                      </ul>
                    </li>
                  <?php endif; ?>
                  <?php if ($groupPolicies): ?>
                      </ul>
                    </li>
                  <?php endif; ?>
                </ul>
              </li>
            <?php endif; ?>
            <!-- 8. Library -->
            <?php if ($show_library): ?>
              <li class="sidebar-item has-submenu">
                <a class="sidebar-link has-arrow" href="javascript:void(0)" aria-expanded="false" data-group="library">
                  <span class="sidebar-icon">
                    <i class="ti ti-books"></i>
                  </span>
                  <span class="hide-menu">Library</span>
                  <i class="ti ti-chevron-right submenu-arrow"></i>
                </a>
                <ul aria-expanded="false" class="collapse first-level" id="submenu-library">
                  <?php if ($can_see_library_analytics): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="dashboard_home.php?view=library" data-module="dashboard_home.php?view=library">
                        <span><i class="ti ti-layout-dashboard"></i></span>
                        <span class="hide-menu">Library Dashboard</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_library_books): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="library_books.php" data-module="library_books.php">
                        <span><i class="ti ti-books"></i></span>
                        <span class="hide-menu">Book Inventory</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_library_transactions): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="library_transactions.php" data-module="library_transactions.php">
                        <span><i class="ti ti-arrows-exchange"></i></span>
                        <span class="hide-menu">Book Transactions</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_library_audit): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="library_audit.php" data-module="library_audit.php">
                        <span><i class="ti ti-clipboard-check"></i></span>
                        <span class="hide-menu">Stock &amp; Shelf Audits</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_staff_library): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="staff_library.php" data-module="staff_library.php">
                        <span><i class="ti ti-book"></i></span>
                        <span class="hide-menu">My Library Portal</span>
                      </a>
                    </li>
                  <?php endif; ?>
                </ul>
              </li>
            <?php endif; ?>

            <!-- 9. Communication -->
            <?php if ($show_communication): ?>
              <li class="sidebar-item has-submenu">
                <a class="sidebar-link has-arrow" href="javascript:void(0)" aria-expanded="false" data-group="communication">
                  <span class="sidebar-icon">
                    <i class="ti ti-messages"></i>
                  </span>
                  <span class="hide-menu">Communication</span>
                  <i class="ti ti-chevron-right submenu-arrow"></i>
                </a>
                <ul aria-expanded="false" class="collapse first-level" id="submenu-communication">
                  <?php if ($can_see_announcements): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="announcements.php" data-module="announcements.php">
                        <span><i class="ti ti-speakerphone"></i></span>
                        <span class="hide-menu">Announcements</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_comm_logs): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="sms_report.php" data-module="sms_report.php">
                        <span><i class="ti ti-message-dots"></i></span>
                        <span class="hide-menu">Communication Logs</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_email_center): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="email_center.php" data-module="email_center.php">
                        <span><i class="ti ti-mail"></i></span>
                        <span class="hide-menu">Email Center</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_sms_monitor): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="sms_debug.php" data-module="sms_debug.php">
                        <span><i class="ti ti-device-mobile-message"></i></span>
                        <span class="hide-menu">SMS Monitor</span>
                      </a>
                    </li>
                  <?php endif; ?>
                </ul>
              </li>
            <?php endif; ?>

            <!-- Category: System & Settings -->
            <?php if ($show_settings): ?>
              <li class="nav-small-cap">
                <span class="hide-menu">System &amp; Settings</span>
              </li>
            <?php endif; ?>

            <!-- 10. Settings -->
            <?php if ($show_settings): ?>
              <li class="sidebar-item has-submenu">
                <a class="sidebar-link has-arrow" href="javascript:void(0)" aria-expanded="false" data-group="settings">
                  <span class="sidebar-icon">
                    <i class="ti ti-settings"></i>
                  </span>
                  <span class="hide-menu">Settings</span>
                  <i class="ti ti-chevron-right submenu-arrow"></i>
                </a>
                <ul aria-expanded="false" class="collapse first-level" id="submenu-settings">
                  <?php if ($can_see_profile): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="staff_profile.php" data-module="staff_profile.php">
                        <span><i class="ti ti-user-circle"></i></span>
                        <span class="hide-menu">My Profile</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_inst_profile): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="institution_profile.php" data-module="institution_profile.php">
                        <span><i class="ti ti-building"></i></span>
                        <span class="hide-menu">Institution Profile</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_staff_mgmt): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="settings/staff_management.php" data-module="settings/staff_management.php">
                        <span><i class="ti ti-users-group"></i></span>
                        <span class="hide-menu">Staff Management</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_role_mgmt): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="settings/role_management.php" data-module="settings/role_management.php">
                        <span><i class="ti ti-shield-cog"></i></span>
                        <span class="hide-menu">Role &amp; Designation</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_module_mgmt): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="settings/module_management.php" data-module="settings/module_management.php">
                        <span><i class="ti ti-settings-automation"></i></span>
                        <span class="hide-menu">Module Configuration</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_student_credentials): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="student_credential_settings.php" data-module="student_credential_settings.php">
                        <span><i class="ti ti-key"></i></span>
                        <span class="hide-menu">Student Credentials</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_promotion): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="promotion_management.php" data-module="promotion_management.php">
                        <span><i class="ti ti-arrow-up-right-circle"></i></span>
                        <span class="hide-menu">Promotion Management</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($is_inst_admin): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="license_status.php" data-module="license_status.php">
                        <span><i class="ti ti-shield-check"></i></span>
                        <span class="hide-menu">License Intelligence</span>
                      </a>
                    </li>
                    <?php if ($can_see_system_backups): ?>
                      <li class="sidebar-item">
                        <a class="sidebar-link" href="system_backups.php" data-module="system_backups.php">
                          <span><i class="ti ti-database-export"></i></span>
                          <span class="hide-menu">System Backups</span>
                        </a>
                      </li>
                    <?php endif; ?>
                  <?php endif; ?>
                  <?php if ($can_see_audit_logs): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="audit_logs.php" data-module="audit_logs.php">
                        <span><i class="ti ti-history"></i></span>
                        <span class="hide-menu">Audit Logs</span>
                      </a>
                    </li>
                  <?php endif; ?>
                  <?php if ($can_see_security_center): ?>
                    <li class="sidebar-item">
                      <a class="sidebar-link" href="security_center.php" data-module="security_center.php">
                        <span><i class="ti ti-shield-search"></i></span>
                        <span class="hide-menu">Security Center</span>
                      </a>
                    </li>
                  <?php endif; ?>
                </ul>
              </li>
            <?php endif; ?>

          </ul>
        </nav>
        <!-- End Sidebar navigation -->
      </div>
      <!-- End Sidebar main content -->

      <!-- Sidebar Pinned Footer -->
      <div class="sidebar-footer">
        <div class="sidebar-footer-user d-flex align-items-center justify-content-between">
          <a href="staff_profile.php" data-module="staff_profile.php" class="sidebar-profile-link js-load-module d-flex align-items-center gap-2 text-decoration-none min-w-0 flex-grow-1" title="View Profile">
            <div class="sidebar-user-avatar">
              <img src="<?php echo htmlspecialchars($sidebarUserAvatar, ENT_QUOTES, 'UTF-8'); ?>" alt="Avatar" class="rounded-circle" width="34" height="34" />
              <span class="sidebar-status-indicator" title="Online"></span>
            </div>
            <div class="sidebar-user-info text-truncate">
              <div class="sidebar-user-name text-truncate"><?php echo htmlspecialchars($sidebarUserName, ENT_QUOTES, 'UTF-8'); ?></div>
              <div class="sidebar-user-role text-truncate"><?php echo htmlspecialchars($sidebarUserRole, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
          </a>
          <a href="../auth/logout.php" class="sidebar-logout-btn js-handle-logout" title="Log out" aria-label="Log out">
            <i class="ti ti-logout"></i>
          </a>
        </div>
        <div class="sidebar-footer-badge d-flex align-items-center justify-content-between">
          <span class="badge-app-edition">ScholarAIMS Pro</span>
          <span class="badge-app-version">v<?php echo defined('SA_VERSION') ? htmlspecialchars(SA_VERSION, ENT_QUOTES, 'UTF-8') : '4.3.0'; ?></span>
        </div>
      </div>
    </aside>
    <!--  Sidebar End -->
