<?php

$root = dirname(__DIR__);
$router = file_get_contents($root . '/student_management/assets/js/app_router.js');
$shell = file_get_contents($root . '/student_management/assets/js/app_shell.js');
$css = file_get_contents($root . '/student_management/assets/css/app_shell.css');
$pageLoaders = file_get_contents($root . '/student_management/assets/js/app_page_loaders.js');
$pageLoaderCss = file_get_contents($root . '/student_management/assets/css/app_page_loaders.css');
$portalShellJs = file_get_contents($root . '/student_management/assets/js/student_portal_shell.js');
$portalLoaderCss = file_get_contents($root . '/student_management/assets/css/student_portal_loaders.css');
$invoiceJs = file_get_contents($root . '/student_management/assets/js/fee_invoices.js');
$shellJs = file_get_contents($root . '/student_management/assets/js/app_shell.js');
$invoiceView = file_get_contents($root . '/student_management/fee_invoices.php');
$bankReconciliationView = file_get_contents($root . '/student_management/bank_reconciliation.php');
$bankReconciliationJs = file_get_contents($root . '/student_management/assets/js/bank_scroll.js');
$studentsView = file_get_contents($root . '/student_management/views/students/students_layout.php');
$studentsJs = file_get_contents($root . '/student_management/assets/js/students.js');
$lifecycleModal = file_get_contents($root . '/student_management/views/students/modals/admission_lifecycle_modal.php');
$feesJs = file_get_contents($root . '/student_management/assets/js/fees.js');
$payrollJs = file_get_contents($root . '/student_management/assets/js/payroll.js');
$libraryBooksJs = file_get_contents($root . '/student_management/assets/js/library_books.js');
$attendanceRecordsJs = file_get_contents($root . '/student_management/assets/js/attendance_records.js');
$globalAttendanceRecordsJs = file_get_contents($root . '/student_management/assets/js/global_attendance_records.js');
$kioskJs = file_get_contents($root . '/student_management/assets/js/kiosk.js');
$studentCredentialsJs = file_get_contents($root . '/student_management/assets/js/student_credentials.js');
$commandPaletteJs = file_get_contents($root . '/student_management/assets/js/app_command_palette.js');
$attendanceJs = file_get_contents($root . '/student_management/assets/js/attendance.js');
$quizReviewModal = file_get_contents($root . '/student_management/views/quizzes/review_modal.php');
$exitAuthorizationsJs = file_get_contents($root . '/student_management/assets/js/exit_authorizations.js');
$studentAdmissionsJs = file_get_contents($root . '/student_management/assets/js/student_admissions.js');
$classesJs = file_get_contents($root . '/student_management/assets/js/classes.js');
$daybookJs = file_get_contents($root . '/student_management/assets/js/daybook.js');
$departmentsJs = file_get_contents($root . '/student_management/assets/js/departments.js');
$promotionManagementJs = file_get_contents($root . '/student_management/assets/js/promotion_management.js');
$emailCenterJs = file_get_contents($root . '/student_management/assets/js/email_center.js');
$smsReportJs = file_get_contents($root . '/student_management/assets/js/sms_report.js');
$staffManagementJs = file_get_contents($root . '/student_management/assets/js/staff_management.js');
$roleManagementJs = file_get_contents($root . '/student_management/assets/js/role_management.js');
$gradingSetup = file_get_contents($root . '/student_management/views/academic_policies/assessments.php');
$performanceJs = file_get_contents($root . '/student_management/assets/js/performance.js');
$admissionFormVouchersJs = file_get_contents($root . '/student_management/assets/js/admission_form_vouchers.js');
$studentScanJs = file_get_contents($root . '/student_management/assets/js/student_scan.js');
$feePositionView = file_get_contents($root . '/student_management/views/fees/fee_reports_layout.php');
$plan = file_get_contents($root . '/Plan and Management of the Project/Skeleton_Plan.md');

$checks = [
    'router does not inject a generic route skeleton' => !str_contains($router, 'routeSkeletonMarkup')
        && !str_contains($router, 'ROUTE_SKELETON_GROUPS'),
    'fake generic geometry classes are absent from shared CSS' => !str_contains($css, '.sa-content-skeleton')
        && !str_contains($css, '.sa-table-skeleton-lines')
        && !str_contains($css, '.sa-skeleton-block'),
    'shared async fallback is an honest spinner state' => str_contains($shell, 'sa-request-loader')
        && str_contains($shell, 'spinner-border spinner-border-sm text-primary'),
    'shared fallback does not create guessed form or ledger shapes' => !str_contains($shell, 'sa-content-skeleton-fields')
        && !str_contains($shell, 'sa-content-skeleton-summary'),
    'invoice keeps its page-owned loader implementation' => str_contains($invoiceJs, 'invoice-loading-shell')
        || str_contains($invoiceView, 'invoice-loading-shell'),
    'students keep their page-owned loader implementation' => str_contains($studentsView, 'students-loading-shell'),
    'fee position keeps its page-owned loader implementation' => str_contains($feePositionView, 'fee-position-loading-shell'),
    'plan prohibits generic shape guessing' => str_contains($plan, 'Never infer a page shape from a route name'),
    'alumni route owns an exact loader' => str_contains($pageLoaders, 'function alumniLoader()')
        && str_contains($pageLoaders, 'sa-alumni-loader-kpis')
        && str_contains($pageLoaders, 'sa-alumni-loader-filters')
        && str_contains($pageLoaders, 'sa-alumni-loader-card'),
    'alumni loader follows desktop and mobile layouts' => str_contains($pageLoaderCss, '.sa-alumni-loader-results.is-list-view')
        && str_contains($pageLoaderCss, '@media (max-width: 700px)')
        && str_contains($pageLoaderCss, '@media (max-width: 430px)'),
    'router renders only registered page-owned loaders' => str_contains($router, 'window.SAPageLoaders.show(fileUrl, moduleContent)')
        && str_contains($router, 'if (!hasPageLoader)'),
    'finance routes share the dashboard skeleton' => str_contains($pageLoaders, 'finance_dashboard: dashboardHomeLoader')
        && str_contains($pageLoaders, 'finance: desk ?'),
    'fee management owns its segmented workspace loader' => str_contains($pageLoaders, 'function feeManagementLoader()')
        && str_contains($pageLoaders, 'sa-fee-management-loader-subnav')
        && str_contains($pageLoaders, 'sa-fee-management-loader-table'),
    'admissions owns its KPI funnel and records loader' => str_contains($pageLoaders, 'function studentAdmissionsLoader()')
        && str_contains($pageLoaders, 'sa-admissions-loader-kpis')
        && str_contains($pageLoaders, 'sa-admissions-loader-funnel')
        && str_contains($pageLoaders, 'sa-admissions-loader-table'),
    'attendance records owns its summary filters and records loader' => str_contains($pageLoaders, 'function attendanceRecordsLoader()')
        && str_contains($pageLoaders, 'sa-attendance-records-loader-kpis')
        && str_contains($pageLoaders, 'sa-attendance-records-loader-workspace')
        && str_contains($pageLoaders, 'sa-attendance-records-loader-table'),
    'examination dashboard has tools and registration panels' => str_contains($pageLoaders, 'examination_dashboard: dashboardHomeLoader')
        && str_contains($pageLoaders, 'examinations: [list, list]'),
    'expense management owns its filters analytics and register loader' => str_contains($pageLoaders, 'function expenseManagementLoader()')
        && str_contains($pageLoaders, 'sa-expense-loader-filters')
        && str_contains($pageLoaders, 'sa-expense-loader-analytics')
        && str_contains($pageLoaders, 'sa-expense-loader-table'),
    'payroll owns its KPIs tabs and monthly register loader' => str_contains($pageLoaders, 'function payrollLoader()')
        && str_contains($pageLoaders, 'sa-payroll-loader-kpis')
        && str_contains($pageLoaders, 'sa-payroll-loader-tabs')
        && str_contains($pageLoaders, 'sa-payroll-loader-register'),
    'daybook owns its KPIs tabs balances and voucher loader' => str_contains($pageLoaders, 'function daybookLoader()')
        && str_contains($pageLoaders, 'sa-daybook-loader-kpis')
        && str_contains($pageLoaders, 'sa-daybook-loader-summary')
        && str_contains($pageLoaders, 'sa-daybook-loader-ledger'),
    'attendance kiosk owns its scanner windows and live logs loader' => str_contains($pageLoaders, 'function attendanceKioskLoader()')
        && str_contains($pageLoaders, 'sa-kiosk-loader-scanner')
        && str_contains($pageLoaders, 'sa-kiosk-loader-windows')
        && str_contains($pageLoaders, 'sa-kiosk-loader-logs'),
    'exit authorizations owns its status cards filters and register loader' => str_contains($pageLoaders, 'function exitAuthorizationsLoader()')
        && str_contains($pageLoaders, 'sa-exit-loader-kpis')
        && str_contains($pageLoaders, 'sa-exit-loader-filters')
        && str_contains($pageLoaders, 'sa-exit-loader-register'),
    'SBTE register owns its report scope filters summary and table loader' => str_contains($pageLoaders, 'function sbteReportLoader()')
        && str_contains($pageLoaders, 'sa-sbte-report-loader-context')
        && str_contains($pageLoaders, 'sa-sbte-report-loader-filters')
        && str_contains($pageLoaders, 'sa-sbte-report-loader-table'),
    'SBTE summary owns its report scope fee cards and breakdown loader' => str_contains($pageLoaders, 'function sbteSummaryLoader()')
        && str_contains($pageLoaders, 'sa-sbte-summary-loader-context')
        && str_contains($pageLoaders, 'sa-sbte-summary-loader-fees')
        && str_contains($pageLoaders, 'sa-sbte-summary-loader-table'),
    'collect fees owns its lookup result and collection form loader' => str_contains($pageLoaders, 'function admissionCollectFeesLoader()')
        && str_contains($pageLoaders, 'sa-collect-fees-loader-lookup')
        && str_contains($pageLoaders, 'sa-collect-fees-loader-kpis')
        && str_contains($pageLoaders, 'sa-collect-fees-loader-form'),
    'invoice ledger uses its exact request-bound modal loader' => str_contains($shellJs, 'window.SAInvoiceLedgerLoader')
        && str_contains($shellJs, 'sa-ledger-loader-summary')
        && str_contains($shellJs, 'sa-ledger-loader-table')
        && str_contains($invoiceJs, 'window.SAInvoiceLedgerLoader.show(modalBody)')
        && str_contains($invoiceJs, 'window.SAInvoiceLedgerLoader.hide(modalBody)'),
    'student lifecycle uses its exact request-bound action loader' => str_contains($shellJs, 'showLifecycle: function')
        && str_contains($shellJs, 'sa-lifecycle-loader-actions')
        && str_contains($lifecycleModal, 'window.SAStudentModalLoaders.showLifecycle(modalBody)')
        && str_contains($lifecycleModal, 'window.SAStudentModalLoaders.hide(modalBody)'),
    'SBTE registration uses its exact request-bound workflow loader' => str_contains($shellJs, 'showSbte: function')
        && str_contains($shellJs, 'sa-sbte-modal-loader-student')
        && str_contains($shellJs, 'sa-sbte-modal-loader-fees')
        && str_contains($shellJs, 'sa-sbte-modal-loader-status')
        && str_contains($studentsJs, 'window.SAStudentModalLoaders.showSbte(modalBody)')
        && str_contains($studentsJs, 'window.SAStudentModalLoaders.hide(modalBody)'),
    'expense bill uses its exact request-bound details loader' => str_contains($shellJs, 'showExpenseBill: function')
        && str_contains($shellJs, 'sa-expense-bill-loader-kpis')
        && str_contains($feesJs, 'window.SAOperationalLoaders.showExpenseBill(modalBody)')
        && str_contains($feesJs, 'window.SAOperationalLoaders.hide(modalBody)'),
    'payroll summary uses exact bank and cheque schedule loaders' => str_contains($shellJs, 'showPayrollSchedule: function')
        && str_contains($payrollJs, "showPayrollPanelSkeleton('bankScheduleContent', 'Loading payroll bank schedule', 6)")
        && str_contains($payrollJs, "showPayrollPanelSkeleton('chequeScheduleContent', 'Loading payroll cheque register', 9)")
        && str_contains($payrollJs, 'window.SAOperationalLoaders.hide(panel)'),
    'attendance roster uses its real modal container and exact loader' => str_contains($shellJs, 'showAttendanceRoster: function')
        && str_contains($attendanceRecordsJs, "modalEl.querySelector('.modal-inspector-content')")
        && str_contains($attendanceRecordsJs, 'window.SAOperationalLoaders.showAttendanceRoster(modalBody)')
        && str_contains($attendanceRecordsJs, "modalEl.addEventListener('hidden.bs.modal'"),
    'exit authorization search uses its exact result-list loader' => str_contains($shellJs, 'showExitStudentLookup: function')
        && str_contains($shellJs, 'sa-exit-lookup-loader-row')
        && str_contains($exitAuthorizationsJs, 'window.SAOperationalLoaders.showExitStudentLookup(studentResults)')
        && str_contains($exitAuthorizationsJs, 'window.SAOperationalLoaders.hide(studentResults)'),
    'invoice voucher collection uses its exact inline lookup loader' => str_contains($shellJs, 'showVoucherLookup: function')
        && str_contains($shellJs, 'is-voucher-lookup')
        && str_contains($invoiceJs, 'window.SAOperationalLoaders.showVoucherLookup(msg)')
        && str_contains($invoiceJs, 'window.SAOperationalLoaders.hide(msg)'),
    'student editor uses its exact profile-form loader' => str_contains($shellJs, 'showStudentProfile: function')
        && str_contains($shellJs, 'sa-student-profile-loader-fields')
        && str_contains($studentsJs, 'window.SAOperationalLoaders.showStudentProfile(modalBody)')
        && str_contains($studentsJs, "modalEl.addEventListener('hidden.bs.modal'"),
    'admission enrollment uses its exact conversion-form loader' => str_contains($shellJs, 'showEnrollment: function')
        && str_contains($shellJs, 'sa-enrollment-loader-fields')
        && str_contains($studentAdmissionsJs, 'window.SAOperationalLoaders.showEnrollment(enrollModalBody)')
        && str_contains($studentAdmissionsJs, 'window.SAOperationalLoaders.hide(enrollModalBody)'),
    'scheduled billing preview uses exact eight-column request rows' => str_contains($shellJs, 'showScheduledBillingRows: function')
        && str_contains($invoiceJs, 'window.SAOperationalLoaders.showScheduledBillingRows')
        && str_contains($invoiceJs, 'window.SAOperationalLoaders.hideTableRows(tbody)'),
    'bulk one-off preview uses exact six-column request rows' => str_contains($shellJs, 'showBulkOneOffRows: function')
        && str_contains($invoiceJs, 'window.SAOperationalLoaders.showBulkOneOffRows(previewRows)')
        && str_contains($invoiceJs, 'window.SAOperationalLoaders.hideTableRows(tbody)'),
    'retired bulk performance entry loader is absent' => !str_contains($shellJs, 'showPerformanceRoster: function')
        && !str_contains($studentsJs, 'showPerformanceRoster'),
    'promotion history uses exact seven-column audit rows' => str_contains($shellJs, 'showPromotionHistoryRows: function')
        && str_contains($promotionManagementJs, 'window.SAOperationalLoaders.showPromotionHistoryRows(elements.historyTableBody)')
        && str_contains($promotionManagementJs, 'window.SAOperationalLoaders.hideTableRows(elements.historyTableBody)'),
    'email delivery history uses its exact seven-column activity loader' => str_contains($shellJs, 'showEmailActivity: function')
        && str_contains($shellJs, 'sa-email-activity-loader-row')
        && str_contains($emailCenterJs, 'window.SAOperationalLoaders.showEmailActivity(recordsList)')
        && str_contains($emailCenterJs, 'window.SAOperationalLoaders.hide(recordsList)'),
    'communication recipient search uses its exact result loader' => str_contains($shellJs, 'showCommunicationLookup: function')
        && str_contains($shellJs, 'sa-communication-lookup-row')
        && str_contains($smsReportJs, 'window.SAOperationalLoaders.showCommunicationLookup(suggestions)')
        && str_contains($smsReportJs, 'window.SAOperationalLoaders.hide(suggestions)'),
    'staff editor uses its exact profile-form loader' => str_contains($shellJs, 'showStaffProfile: function')
        && str_contains($shellJs, 'sa-staff-profile-loader-fields')
        && str_contains($staffManagementJs, 'window.SAOperationalLoaders.showStaffProfile(editModalBody)')
        && str_contains($staffManagementJs, 'window.SAOperationalLoaders.hide(editModalBody)'),
    'role editor uses its exact designation and permissions loader' => str_contains($shellJs, 'showRolePermissions: function')
        && str_contains($shellJs, 'sa-role-permissions-loader-grid')
        && str_contains($roleManagementJs, 'window.SAOperationalLoaders.showRolePermissions(roleContent)')
        && str_contains($roleManagementJs, 'window.SAOperationalLoaders.hide(content)'),
    'audit logs owns its KPI filters and evidence register loader' => str_contains($pageLoaders, 'function auditLogsLoader()')
        && str_contains($pageLoaders, 'sa-audit-loader-kpis')
        && str_contains($pageLoaders, 'sa-audit-loader-filters')
        && str_contains($pageLoaders, 'sa-audit-loader-table'),
    'system backups owns its protection configuration and archive loader' => str_contains($pageLoaders, 'function systemBackupsLoader()')
        && str_contains($pageLoaders, 'sa-backups-loader-banner')
        && str_contains($pageLoaders, 'sa-backups-loader-cards')
        && str_contains($pageLoaders, 'sa-backups-loader-console'),
    'grading schemes use their exact request-bound card grid loader' => str_contains($shellJs, 'showGradingSchemes: function')
        && str_contains($shellJs, 'sa-grading-scheme-loader-card')
        && str_contains($gradingSetup, 'window.SAOperationalLoaders.showGradingSchemes(schemesContainer)')
        && str_contains($gradingSetup, 'window.SAOperationalLoaders.hide(schemesContainer)'),
    'manual examination events use exact eight-column request rows' => str_contains($shellJs, 'showManualExamRows: function')
        && str_contains($shellJs, "showOperationalTableRows(target, 8, 5, 'sa-manual-exam-loader-row')")
        && str_contains($gradingSetup, 'window.SAOperationalLoaders.showManualExamRows(tbody)')
        && str_contains($gradingSetup, 'window.SAOperationalLoaders.hideTableRows(tbody)'),
    'security center owns its live KPI tabs and session register loader' => str_contains($pageLoaders, 'function securityCenterLoader()')
        && str_contains($pageLoaders, 'sa-security-loader-kpis')
        && str_contains($pageLoaders, 'sa-security-loader-tabs')
        && str_contains($pageLoaders, 'sa-security-loader-table-head'),
    'institution profile owns its hero tabs branding and location loader' => str_contains($pageLoaders, 'function institutionProfileLoader()')
        && str_contains($pageLoaders, 'sa-profile-loader-hero')
        && str_contains($pageLoaders, 'sa-profile-loader-brand-grid')
        && str_contains($pageLoaders, 'is-location'),
    'module management owns its institution and portal register loader' => str_contains($pageLoaders, 'function moduleManagementLoader()')
        && str_contains($pageLoaders, 'sa-modules-loader-section')
        && str_contains($pageLoaders, 'is-portal')
        && str_contains($pageLoaders, 'sa-modules-loader-row'),
    'promotion management owns its two-step configuration and preview loader' => str_contains($pageLoaders, 'function promotionManagementLoader()')
        && str_contains($pageLoaders, 'sa-promotion-loader-config')
        && str_contains($pageLoaders, 'sa-promotion-loader-summary')
        && str_contains($pageLoaders, 'sa-promotion-loader-table'),
    'academic policy routes share the workflow skeleton through the initial data request' =>
        str_contains($pageLoaders, 'academic_policies: academicPoliciesLoader')
        && str_contains($pageLoaders, 'function policyBody(')
        && str_contains($pageLoaderCss, '.sap-panel')
        && !str_contains($pageLoaders, 'sap-guide')
        && str_contains(file_get_contents($root . '/student_management/assets/js/academic_policies.js'), 'SAPageLoaders.policyBody(')
        && !str_contains(file_get_contents($root . '/student_management/views/academic_policies/layout.php'), '>Loading…<'),
    'classes and sections owns its metrics and responsive class map loader' => str_contains($pageLoaders, 'function classesLoader()')
        && str_contains($pageLoaders, 'sa-classes-loader-kpis')
        && str_contains($pageLoaders, 'sa-classes-loader-map')
        && str_contains($pageLoaders, 'sa-classes-loader-chips'),
    'subjects owns its metrics filters and grouped catalog loader' => str_contains($pageLoaders, 'function subjectsLoader()')
        && str_contains($pageLoaders, 'sa-subjects-loader-kpis')
        && str_contains($pageLoaders, 'sa-subjects-loader-filters')
        && str_contains($pageLoaders, 'sa-subjects-loader-grid'),
    'timetable owns exact schedule and availability loaders' => str_contains($pageLoaders, 'function timetableLoader(moduleUrl)')
        && str_contains($pageLoaders, "view === 'availability'")
        && str_contains($pageLoaders, 'sa-timetable-loader-heatmap-grid')
        && str_contains($pageLoaders, 'sa-timetable-loader-day'),
    'library books owns its controls and eight-column catalog loader' => str_contains($pageLoaders, 'function libraryBooksLoader()')
        && str_contains($pageLoaders, 'sa-library-loader-toolbar')
        && str_contains($pageLoaders, 'sa-library-loader-table-head')
        && str_contains($pageLoaders, 'sa-library-loader-row'),
    'assignments owns its exact six-column learning register loader' => str_contains($pageLoaders, "function homeworkLoader() { return learningRegisterLoader('homework', 'Assignments'); }")
        && str_contains($pageLoaders, 'sa-learning-register-loader-controls')
        && str_contains($pageLoaders, 'sa-learning-register-loader-table-head'),
    'online classes owns its exact six-column learning register loader' => str_contains($pageLoaders, "function onlineClassesLoader() { return learningRegisterLoader('online-classes', 'Online Classes'); }")
        && str_contains($pageLoaders, 'sa-learning-register-loader-row'),
    'quizzes owns its exact six-column learning register loader' => str_contains($pageLoaders, "function quizzesLoader() { return learningRegisterLoader('quizzes', 'Quizzes'); }")
        && str_contains($pageLoaders, 'sa-learning-register-loader-row'),
    'performance owns its analytics layout and live roster loaders' => str_contains($pageLoaders, 'function performanceLoader()')
        && str_contains($pageLoaders, 'sa-performance-loader-kpis')
        && str_contains($pageLoaders, 'sa-performance-loader-charts')
        && str_contains($shellJs, 'showPerformanceAnalyticsRows: function')
        && str_contains($performanceJs, 'window.SAOperationalLoaders?.showPerformanceAnalyticsRows(body)')
        && str_contains($performanceJs, 'window.SAOperationalLoaders?.hideTableRows(body)')
        && str_contains($performanceJs, 'retryPerformance'),
    'dashboard artwork waits for the loaded banner' => !str_contains($pageLoaderCss, 'student-campus.svg')
        && !str_contains($pageLoaderCss, '--dashboard-art'),
    'dashboard follows account views and workspace layout' => str_contains($pageLoaders, 'config.defaultView')
        && str_contains($pageLoaders, 'allowed.includes(key)')
        && str_contains($pageLoaderCss, '.sa-dashboard-home-loader .dash-panels'),
    'my approvals owns its summary tabs search and eight-column queue loader' => str_contains($pageLoaders, 'function approvalsLoader()')
        && str_contains($pageLoaders, 'sa-approvals-loader-toolbar')
        && str_contains($pageLoaders, 'sa-approvals-loader-table-head')
        && str_contains($pageLoaders, 'sa-approvals-loader-row'),
    'admission form vouchers owns its exact filter and eight-column intake loader' => str_contains($pageLoaders, 'function admissionFormVouchersLoader()')
        && str_contains($pageLoaders, 'sa-intake-loader-filters')
        && str_contains($pageLoaders, 'sa-intake-loader-table-head')
        && str_contains($pageLoaders, 'sa-intake-loader-pagination'),
    'admission reports owns funnel comparison and workflow loaders' => str_contains($pageLoaders, 'function admissionReportsLoader(moduleUrl)')
        && str_contains($pageLoaders, "view === 'workflow' ? 7")
        && str_contains($pageLoaders, 'sa-admission-reports-loader-filter-grid')
        && str_contains($pageLoaders, 'sa-admission-reports-loader-table'),
    'library transactions owns its controls and seven-column lending register loader' => str_contains($pageLoaders, 'function libraryTransactionsLoader()')
        && str_contains($pageLoaders, 'sa-library-transactions-loader-toolbar')
        && str_contains($pageLoaders, 'sa-library-transactions-loader-table-head')
        && str_contains($pageLoaders, 'sa-library-transactions-loader-pagination'),
    'library audit owns distinct session-list and workbench loaders' => str_contains($pageLoaders, 'function libraryAuditLoader(moduleUrl)')
        && str_contains($pageLoaders, "get('session_id')")
        && str_contains($pageLoaders, 'sa-library-audit-loader-sessions')
        && str_contains($pageLoaders, 'sa-library-audit-loader-scanner'),
    'staff library owns its KPI tabs filters and five-column catalog loader' => str_contains($pageLoaders, 'function staffLibraryLoader()')
        && str_contains($pageLoaders, 'sa-staff-library-loader-kpis')
        && str_contains($pageLoaders, 'sa-staff-library-loader-filters')
        && str_contains($pageLoaders, 'sa-staff-library-loader-table'),
    'roll number settings owns its tabbed form and simulator loader' => str_contains($pageLoaders, 'function rollNumberSettingsLoader()')
        && str_contains($pageLoaders, 'sa-roll-settings-loader-tabs')
        && str_contains($pageLoaders, 'sa-roll-settings-loader-form')
        && str_contains($pageLoaders, 'sa-roll-settings-loader-simulator'),
    'admit card designer owns its editor and desktop preview loader' => str_contains($pageLoaders, 'function admitCardBuilderLoader()')
        && str_contains($pageLoaders, 'sa-admit-builder-loader-card')
        && str_contains($pageLoaders, 'sa-designer-loader-fields'),
    'student ID designer owns its two-sided preview and batch panel loader' => str_contains($pageLoaders, 'function idCardBuilderLoader()')
        && str_contains($pageLoaders, 'sa-id-builder-loader-cards')
        && str_contains($pageLoaders, 'sa-id-builder-loader-batch'),
    'bulk QR generator owns its control studio and A4 sheet loader' => str_contains($pageLoaders, 'function qrGeneratorLoader()')
        && str_contains($pageLoaders, 'sa-qr-loader-control-card')
        && str_contains($pageLoaders, 'sa-qr-generator-loader-sheet'),
    'academic programs mirrors eight metrics, filters and annual intake cards' => str_contains($pageLoaders, 'function departmentsLoader()')
        && str_contains($pageLoaders, 'sa-departments-loader-kpis')
        && str_contains($pageLoaders, 'metric.repeat(8)')
        && str_contains($pageLoaders, 'sa-departments-loader-tools')
        && str_contains($pageLoaders, 'sa-departments-loader-years')
        && str_contains($pageLoaders, "block('is-year').repeat(3)")
        && str_contains($pageLoaders, 'sa-departments-loader-programs'),
    'internal assessments use the policy workspace tabs and scheme loader' => str_contains($pageLoaders, 'function gradingSetupLoader()')
        && str_contains($pageLoaders, "workspace === 'assessments') return gradingSetupLoader()")
        && str_contains($pageLoaders, 'sa-grading-setup-loader-tabs')
        && str_contains($pageLoaders, 'sa-grading-setup-loader-categories'),
    'admission form builder owns its step editor and portal controls loader' => str_contains($pageLoaders, 'function registrationBuilderLoader()')
        && str_contains($pageLoaders, 'sa-registration-builder-loader-steps')
        && str_contains($pageLoaders, 'sa-registration-builder-loader-controls'),
    'finance settings owns query-aware form table and import loaders' => str_contains($pageLoaders, 'function financeSettingsLoader(moduleUrl)')
        && str_contains($pageLoaders, "tab === 'data_import'")
        && str_contains($pageLoaders, "tab === 'eobi_policy' || tab === 'tax_statutory'")
        && str_contains($pageLoaders, 'sa-finance-settings-loader-tabs'),
    'announcements renders the notice board loader' => str_contains($pageLoaders, 'function announcementsLoader()')
        && str_contains($pageLoaders, "communicationLoader('announcements', 'announcements', 'notices')")
        && str_contains($pageLoaders, "comm-placeholder-bar"),
    'email center owns its overview and delivery activity loader' => str_contains($pageLoaders, 'function emailCenterLoader()')
        && str_contains($pageLoaders, "communicationLoader('email-center', 'email center', 'monitor')")
        && str_contains($pageLoaders, "comm-placeholder-stats"),
    'messaging report owns distinct landing and recipient timeline loaders' => str_contains($pageLoaders, 'function smsReportLoader(moduleUrl)')
        && str_contains($pageLoaders, "selected ? 'timeline' : 'lookup'")
        && str_contains($pageLoaders, "comm-lookup-controls")
        && str_contains($pageLoaders, "history-placeholder-stats"),
    'staff profile owns distinct self-service and HR dossier loaders' => str_contains($pageLoaders, 'function staffProfileLoader(moduleUrl)')
        && str_contains($pageLoaders, 'is-dossier')
        && str_contains($pageLoaders, 'sa-staff-profile-loader-grid')
        && str_contains($pageLoaders, 'sa-staff-profile-loader-kpis'),
    'roles owns KPI role-card and designation-register loaders' => str_contains($pageLoaders, 'function rolesLoader(moduleUrl)')
        && str_contains($pageLoaders, 'role_management: rolesLoader')
        && str_contains($pageLoaders, 'designationMode')
        && str_contains($pageLoaders, 'sa-roles-loader-register')
        && str_contains($pageLoaders, 'sa-roles-loader-mobile-grid')
        && str_contains($pageLoaders, 'sa-roles-loader-designation-row'),
    'student credential settings owns four query-aware tab loaders' => str_contains($pageLoaders, 'function studentCredentialSettingsLoader(moduleUrl)')
        && str_contains($pageLoaders, "tab === 'lookup'")
        && str_contains($pageLoaders, "tab === 'batch'")
        && str_contains($pageLoaders, "tab === 'security'")
        && str_contains($pageLoaders, 'sa-credentials-loader-tiles'),
    'finance help owns banner controls roles and accordion loaders' => str_contains($pageLoaders, 'function financeHelpLoader()')
        && str_contains($pageLoaders, 'sa-finance-help-loader-banner')
        && str_contains($pageLoaders, 'sa-finance-help-loader-roles')
        && str_contains($pageLoaders, 'sa-finance-help-loader-topics'),
    'student locations owns entry form and editable register loader' => str_contains($pageLoaders, 'function studentLocationsLoader()')
        && str_contains($pageLoaders, 'sa-locations-loader-form')
        && str_contains($pageLoaders, 'sa-locations-loader-table-head')
        && str_contains($pageLoaders, 'sa-locations-loader-row'),
    'subject attendance owns query-aware individual and manual loaders' => str_contains($pageLoaders, 'function subjectAttendanceLoader(moduleUrl)')
        && str_contains($pageLoaders, 'manualMode')
        && str_contains($pageLoaders, 'sa-subject-attendance-loader-individual')
        && str_contains($pageLoaders, 'sa-subject-attendance-loader-roster'),
    'retired editor has no page or roster loader' => !str_contains($pageLoaders, 'examResultsLoader')
        && !str_contains($shellJs, 'showMarksRosterRows'),
    'daily scan records owns KPI filter rail and log loader' => str_contains($pageLoaders, 'function dailyScanRecordsLoader()')
        && str_contains($pageLoaders, 'sa-daily-records-loader-kpis')
        && str_contains($pageLoaders, 'sa-daily-records-loader-filters')
        && str_contains($pageLoaders, 'sa-daily-records-loader-row'),
    'staff management owns filter header and personnel register loader' => str_contains($pageLoaders, 'function staffManagementLoader()')
        && str_contains($pageLoaders, 'staff_management: staffManagementLoader')
        && str_contains($pageLoaders, 'sa-staff-management-loader-header')
        && str_contains($pageLoaders, 'sa-staff-management-loader-row')
        && str_contains($pageLoaders, 'sa-staff-management-loader-identity')
        && str_contains($pageLoaderCss, 'aspect-ratio:1 / 1'),
    'payroll attendance adjustments use their exact seven-column request rows' => str_contains($shell, 'showPayrollAttendanceRows')
        && str_contains($shell, 'sa-payroll-attendance-loader-row')
        && str_contains($payrollJs, 'showPayrollAttendanceRows(monthAdjustmentsTableBody)')
        && str_contains($css, '.sa-payroll-attendance-loader-row td:first-child'),
    'library stock history uses its exact seven-column request rows' => str_contains($shell, 'showLibraryStockHistoryRows')
        && str_contains($libraryBooksJs, 'showLibraryStockHistoryRows(stockHistoryBody)')
        && str_contains($css, '.sa-library-stock-history-loader-row td:nth-child(6)'),
    'library reservation queue uses its exact seven-column request rows' => str_contains($shell, 'showLibraryReservationQueueRows')
        && str_contains($libraryBooksJs, 'showLibraryReservationQueueRows(queueBody)')
        && str_contains($css, '.sa-library-reservation-queue-loader-row td:nth-child(2)'),
    'library reservation history uses its exact six-column request rows' => str_contains($shell, 'showLibraryReservationHistoryRows')
        && str_contains($libraryBooksJs, 'showLibraryReservationHistoryRows(historyBody)')
        && str_contains($css, '.sa-library-reservation-history-loader-row td:nth-child(2)'),
    'attendance records refresh uses its exact five-column request rows' => str_contains($shell, 'showAttendanceRefreshRows')
        && str_contains($attendanceRecordsJs, 'showAttendanceRefreshRows(body)')
        && str_contains($css, '.sa-attendance-refresh-loader-row td:nth-child(3)'),
    'global scan records use their exact five-column request rows' => str_contains($shell, 'showGlobalScanRecordRows')
        && str_contains($globalAttendanceRecordsJs, 'showGlobalScanRecordRows(body)')
        && str_contains($css, '.sa-global-scan-record-loader-row td:nth-child(3)'),
    'kiosk initial live logs use their exact five-column request rows' => str_contains($shell, 'showKioskLiveLogRows')
        && str_contains($kioskJs, 'showKioskLiveLogRows(tbody)')
        && str_contains($kioskJs, 'const initialLoad')
        && str_contains($css, '.sa-kiosk-live-log-loader-row td:first-child'),
    'student credential lookup uses its exact seven-column request rows' => str_contains($shell, 'showStudentCredentialLookupRows')
        && str_contains($studentCredentialsJs, 'showStudentCredentialLookupRows(lookupTableBody)')
        && str_contains($css, '.sa-student-credential-lookup-loader-row td:nth-child(2)'),
    'invoice student search uses its exact two-line result rows' => str_contains($shell, 'showInvoiceStudentSearch')
        && str_contains($invoiceJs, 'showInvoiceStudentSearch(dropdown)')
        && str_contains($css, '.sa-invoice-student-search-loader-row'),
    'command palette search uses exact icon content and type rows' => str_contains($shell, 'showCommandPaletteSearch')
        && str_contains($commandPaletteJs, 'showCommandPaletteSearch(resultsElement)')
        && str_contains($css, '.sa-command-palette-loader-row .is-icon'),
    'attendance multi-roll validation uses exact header and result rows' => str_contains($shell, 'showAttendanceMultiRollValidation')
        && str_contains($attendanceJs, 'showAttendanceMultiRollValidation(resultsDiv)')
        && str_contains($css, '.sa-attendance-multi-roll-loader-head'),
    'quiz attempt review uses exact question cards and modal-close cleanup' => str_contains($shell, 'showQuizAttemptReview')
        && str_contains($quizReviewModal, 'showQuizAttemptReview(body)')
        && str_contains($quizReviewModal, "modalEl.addEventListener('hidden.bs.modal'")
        && str_contains($css, '.sa-quiz-attempt-review-loader-card'),
    'provisional admission modal uses exact identity placement and fee-plan geometry' => str_contains($shell, 'showProvisionalAdmissionDetails')
        && str_contains($admissionFormVouchersJs, 'showProvisionalAdmissionDetails(body)')
        && str_contains($admissionFormVouchersJs, "event.target.id !== 'provisionalAdmissionModal'")
        && str_contains($css, '.sa-provisional-admission-loader-identity'),
    'retired performance student picker loader is absent' => !str_contains($shell, 'showPerformanceStudentPicker')
        && !str_contains($studentsJs, 'showPerformanceStudentPicker'),
    'permanent-delete preview uses exact dependency and verification geometry' => str_contains($shell, 'showPermanentDeleteDependencies')
        && str_contains($studentsJs, 'showPermanentDeleteDependencies(loading)')
        && str_contains($studentsJs, 'dependencyLoaderCleanupBound')
        && str_contains($css, '.sa-permanent-delete-loader-fields'),
    'student scan result uses its exact centered feedback card' => str_contains($shell, 'showStudentScanResult')
        && str_contains($studentScanJs, 'showStudentScanResult(resultDiv)')
        && str_contains($css, '.is-student-scan-result .is-result-icon'),
    'assigned staff modal uses exact toolbar and five-column personnel rows' => str_contains($shell, 'showAssignedStaffMembers')
        && str_contains($roleManagementJs, 'showAssignedStaffMembers(loading)')
        && str_contains($roleManagementJs, 'assignedStaffLoaderCleanupBound')
        && str_contains($css, '.sa-assigned-staff-loader-row'),
    'license status owns overview health entitlements and activity loader' => str_contains($pageLoaders, 'function licenseStatusLoader()')
        && str_contains($pageLoaders, 'license_status: licenseStatusLoader')
        && str_contains($pageLoaders, 'sa-license-loader-overview')
        && str_contains($pageLoaders, 'sa-license-loader-modules'),
    'SMS diagnostics renders metrics and activity rows' => str_contains($pageLoaders, 'function smsDebugLoader()')
        && str_contains($pageLoaders, 'sms_debug: smsDebugLoader')
        && str_contains($pageLoaders, "communicationLoader('sms-debug', 'SMS monitor', 'monitor')")
        && str_contains($pageLoaders, "comm-placeholder-row"),
    'homework review owns analytics filters and submission register loader' => str_contains($pageLoaders, 'function homeworkReviewLoader()')
        && str_contains($pageLoaders, 'homework_review: homeworkReviewLoader')
        && str_contains($pageLoaders, 'sa-homework-review-loader-kpis')
        && str_contains($pageLoaders, 'sa-homework-review-loader-row'),
    'quiz builder owns settings rail and question card loader' => str_contains($pageLoaders, 'function quizBuilderLoader()')
        && str_contains($pageLoaders, 'create_quiz: quizBuilderLoader')
        && str_contains($pageLoaders, 'sa-quiz-builder-loader-settings')
        && str_contains($pageLoaders, 'sa-quiz-builder-loader-question'),
    'quiz results owns metadata KPIs filters and exact result register loader' => str_contains($pageLoaders, 'function quizResultsLoader()')
        && str_contains($pageLoaders, 'quiz_results: quizResultsLoader')
        && str_contains($pageLoaders, 'sa-quiz-results-loader-kpis')
        && str_contains($pageLoaders, 'sa-quiz-results-loader-row'),
    'student performance detail owns dossier hero analytics widgets and attachments loader' => str_contains($pageLoaders, 'function studentPerformanceViewLoader()')
        && str_contains($pageLoaders, 'student_performance_view: studentPerformanceViewLoader')
        && str_contains($pageLoaders, 'sa-performance-view-loader-hero')
        && str_contains($pageLoaders, 'sa-performance-view-loader-attachments'),
    'student create owns the five real admission form sections loader' => str_contains($pageLoaders, 'function studentCreateLoader()')
        && str_contains($pageLoaders, 'student_create: studentCreateLoader')
        && str_contains($pageLoaders, 'sa-student-create-loader-personal')
        && str_contains($pageLoaders, 'sa-student-create-loader-documents'),
    'provisional admission owns candidate placement roll and fee plan loader' => str_contains($pageLoaders, 'function provisionalAdmissionLoader()')
        && str_contains($pageLoaders, 'provisional_admission: provisionalAdmissionLoader')
        && str_contains($pageLoaders, 'sa-provisional-loader-identity')
        && str_contains($pageLoaders, 'sa-provisional-loader-fees'),
    'student loading states use the portal banner and respect reduced motion' =>
        str_contains($portalShellJs, '<header class="sp-page-heading">')
        && str_contains($portalLoaderCss, 'prefers-reduced-motion:reduce')
        && str_contains($portalLoaderCss, '.sapl-row.sapl-head {display:none}'),
    'student fee account owns summary and seven-column invoice loader' => str_contains($portalShellJs, 'function portalFeesLoader()')
        && str_contains($portalShellJs, "'student_fees_view.php': portalFeesLoader")
        && str_contains($portalShellJs, "portalMetrics('fees-kpis', 3)")
        && str_contains($portalLoaderCss, '.sapl-fees-row'),
    'student profile owns identity card and editable details loader' => str_contains($portalShellJs, 'function portalProfileLoader()')
        && str_contains($portalShellJs, "'student_profile.php': portalProfileLoader")
        && str_contains($portalShellJs, 'sapl-profile-layout')
        && str_contains($portalLoaderCss, '.sapl-profile-form'),
    'student subjects owns search and responsive subject-card loader' => str_contains($portalShellJs, 'function portalSubjectsLoader()')
        && str_contains($portalShellJs, "'student_subjects_view.php': portalSubjectsLoader")
        && str_contains($portalShellJs, 'sapl-subject-card')
        && str_contains($portalLoaderCss, '.sapl-subjects > section'),
    'student timetable owns the exact seven-day responsive loader' => str_contains($portalShellJs, 'function portalTimetableLoader()')
        && str_contains($portalShellJs, "'student_timetables.php': portalTimetableLoader")
        && str_contains($portalShellJs, 'day.repeat(7)')
        && str_contains($portalLoaderCss, '.sapl-timetable-grid'),
    'student attendance owns query-aware KPIs progress and attendance register loader' => str_contains($portalShellJs, 'function portalAttendanceLoader(moduleUrl)')
        && str_contains($portalShellJs, "'student_attendance.php': portalAttendanceLoader")
        && str_contains($portalShellJs, 'subjectMode')
        && str_contains($portalLoaderCss, '.sapl-attendance-progress'),
    'student performance owns four metrics chart and exam history loader' => str_contains($portalShellJs, 'function portalPerformanceLoader()')
        && str_contains($portalShellJs, "'student_performance.php': portalPerformanceLoader")
        && str_contains($portalShellJs, 'sapl-performance-chart')
        && str_contains($portalLoaderCss, '.sapl-performance-row'),
    'student homework owns four status metrics and assignment register loader' => str_contains($portalShellJs, 'function portalHomeworkLoader()')
        && str_contains($portalShellJs, "'student_homework.php': portalHomeworkLoader")
        && str_contains($portalShellJs, "portalMetrics('homework-kpis')")
        && str_contains($portalLoaderCss, '.sapl-homework-row'),
    'student quizzes owns assessment tabs notice and seven-column loader' => str_contains($portalShellJs, 'function portalQuizzesLoader()')
        && str_contains($portalShellJs, "'student_quizzes.php': portalQuizzesLoader")
        && str_contains($portalShellJs, 'sapl-quizzes-notice')
        && str_contains($portalLoaderCss, '.sapl-quizzes-row'),
    'student overview owns module-aware hero metrics and dashboard panels loader' => str_contains($portalShellJs, 'function portalOverviewLoader()')
        && str_contains($portalShellJs, "'student_overview.php': portalOverviewLoader")
        && str_contains($portalShellJs, "ENABLED_PORTAL_MODULES.has(key)")
        && str_contains($portalLoaderCss, '.sapl-overview .sp-line'),
    'student scan owns scanner header camera frame and result loader' => str_contains($portalShellJs, 'function portalScanLoader()')
        && str_contains($portalShellJs, "'student_scan.php': portalScanLoader")
        && str_contains($portalShellJs, 'sapl-scan-reader')
        && str_contains($portalLoaderCss, '.sapl-scan-feedback'),
    'student announcements owns heading and priority notice cards loader' => str_contains($portalShellJs, 'function portalAnnouncementsLoader()')
        && str_contains($portalShellJs, "'student_announcements.php': portalAnnouncementsLoader")
        && str_contains($portalShellJs, 'sapl-announcement-card')
        && str_contains($portalLoaderCss, '.sapl-announcement-card'),
    'student online classes owns four metrics and class register loader' => str_contains($portalShellJs, 'function portalOnlineClassesLoader()')
        && str_contains($portalShellJs, "'student_online_classes.php': portalOnlineClassesLoader")
        && str_contains($portalShellJs, "portalMetrics('online-kpis')")
        && str_contains($portalLoaderCss, '.sapl-online-row'),
    'student library owns three totals catalog controls and six-column loader' => str_contains($portalShellJs, 'function portalLibraryLoader()')
        && str_contains($portalShellJs, "'student_library.php': portalLibraryLoader")
        && str_contains($portalShellJs, "portalMetrics('library-kpis', 3)")
        && str_contains($portalLoaderCss, '.sapl-library-row'),
    'student quiz review owns result summary and question breakdown loader' => str_contains($portalShellJs, 'function portalQuizReviewLoader()')
        && str_contains($portalShellJs, "'student_quiz_review.php': portalQuizReviewLoader")
        && str_contains($portalShellJs, 'sapl-review-summary')
        && str_contains($portalLoaderCss, '.sapl-review-question'),
    'fee reports owns query-aware route handoff before request-bound report loaders' => str_contains($pageLoaders, 'function feeReportsRouteLoader(moduleUrl)')
        && str_contains($pageLoaders, 'fee_reports: feeReportsRouteLoader')
        && str_contains($pageLoaders, "report === 'technology-summary' ? 8")
        && str_contains($pageLoaderCss, '.sa-fee-reports-route-row'),
    'fee invoices uses only its existing request-bound loader' => !str_contains($pageLoaders, 'function feeInvoicesRouteLoader()')
        && !str_contains($pageLoaders, 'fee_invoices: feeInvoicesRouteLoader')
        && str_contains($invoiceView, 'id="invoiceDeferredRoot"')
        && str_contains($invoiceView, 'invoice-loading-shell')
        && str_contains($invoiceJs, 'window.loadInitialInvoices'),
    'bank reconciliation owns one request-bound page loader without a route duplicate' => str_contains($bankReconciliationView, 'id="bankReconciliationPageSkeleton"')
        && str_contains($bankReconciliationView, 'id="bankReconciliationPageContent" hidden')
        && str_contains($bankReconciliationJs, 'function revealBankReconciliationPage()')
        && str_contains($bankReconciliationJs, '.finally(() =>')
        && !str_contains($pageLoaders, 'bank_reconciliation:'),
    'admission application details uses its exact responsive field loader' => str_contains($shellJs, 'showAdmissionDetails: function')
        && str_contains($studentAdmissionsJs, 'SAOperationalLoaders.showAdmissionDetails(content)')
        && str_contains($studentAdmissionsJs, "window.closeDetailsModal = function()")
        && str_contains($css, '.sa-admission-details-loader-grid'),
    'fee package editor uses its exact package fields and line-item loader' => str_contains($shellJs, 'showFeePlan: function')
        && str_contains($feesJs, 'SAOperationalLoaders.showFeePlan(modalBody)')
        && str_contains($css, '.sa-fee-plan-loader-item'),
    'future payment arrangement uses its exact terms and history loader' => str_contains($shellJs, 'showFutureArrangement: function')
        && str_contains($invoiceJs, 'SAOperationalLoaders.showFutureArrangement(modalBody)')
        && str_contains($css, '.sa-future-arrangement-loader-history'),
    'assigned fee package selector uses its exact inline control loader' => str_contains($shellJs, 'showAssignedPackages: function')
        && str_contains($invoiceJs, 'SAOperationalLoaders.showAssignedPackages(section)')
        && str_contains($css, '.sa-assigned-package-loader-field'),
    'class section scope uses its exact technology choice loader' => str_contains($shellJs, 'showClassSectionScope: function')
        && str_contains($classesJs, 'SAOperationalLoaders.showClassSectionScope(sectionBody)')
        && str_contains($css, '.sa-class-scope-loader-grid'),
    'class section roster uses its exact toolbar counts and five-column loader' => str_contains($shellJs, 'showClassSectionRoster: function')
        && str_contains($classesJs, 'SAOperationalLoaders.showClassSectionRoster(sectionBody)')
        && str_contains($css, '.sa-class-roster-loader-toolbar'),
    'accounting voucher details uses its exact metadata and entry loader' => str_contains($shellJs, 'showVoucherDetails: function')
        && str_contains($daybookJs, 'SAOperationalLoaders.showVoucherDetails(voucherModalBody)')
        && str_contains($css, '.sa-voucher-loader-meta'),
    'program faculty roster uses its exact five-column responsive loader' => str_contains($shellJs, 'showProgramFacultyRoster: function')
        && str_contains($departmentsJs, 'SAOperationalLoaders.showProgramFacultyRoster(contentEl)')
        && str_contains($css, '.sa-program-faculty-loader-row'),
    'global attendance roster uses its exact six KPI filters and five-column loader' => str_contains($shellJs, 'showGlobalAttendanceRoster: function')
        && str_contains($globalAttendanceRecordsJs, 'SAOperationalLoaders.showGlobalAttendanceRoster(modalBody)')
        && str_contains($css, '.sa-global-attendance-loader-row'),
    'staff access controls use exact notices jump bar and permission cards' => str_contains($shellJs, 'showStaffAccessControls: function')
        && str_contains($staffManagementJs, 'SAOperationalLoaders.showStaffAccessControls(accessModalBody)')
        && str_contains($css, '.sa-staff-access-loader-card'),
    'historical payroll search uses exact ten-column request rows' => str_contains($shellJs, 'showHistoricalPayrollRows: function')
        && str_contains($payrollJs, 'SAOperationalLoaders.showHistoricalPayrollRows(historicalTableBody)')
        && str_contains($css, '.sa-historical-payroll-loader-row'),
    'student account statement uses exact totals tabs and invoice register loader' => str_contains($shellJs, 'showStudentAccountStatement: function')
        && str_contains($feesJs, 'SAOperationalLoaders.showStudentAccountStatement(ledgerModalBody)')
        && str_contains($css, '.sa-account-statement-loader-table'),
];

$failed = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$passed) {
        $failed++;
    }
}

exit($failed === 0 ? 0 : 1);
