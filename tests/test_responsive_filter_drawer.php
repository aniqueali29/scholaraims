<?php
require_once __DIR__ . '/../student_management/views/layout/responsive_filter_drawer.php';

$failures = 0;
$check = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures++;
};

ob_start();
renderResponsiveFilterDrawer([
    'id' => 'staff Filter!',
    'title' => 'Filter staff',
    'content' => '<select id="sampleFilter"><option>All</option></select>',
    'active_count' => 2,
]);
$html = (string)ob_get_clean();
$css = (string)file_get_contents(__DIR__ . '/../student_management/assets/css/responsive_filter_drawer.css');
$staffHeader = (string)file_get_contents(__DIR__ . '/../student_management/views/settings/staff/header.php');
$staffJs = (string)file_get_contents(__DIR__ . '/../student_management/assets/js/staff_management.js');
$studentsFilters = (string)file_get_contents(__DIR__ . '/../student_management/views/students/filters.php');
$studentsCss = (string)file_get_contents(__DIR__ . '/../student_management/assets/css/students.css');
$staffCss = (string)file_get_contents(__DIR__ . '/../student_management/assets/css/staff_management.css');
$roleCss = (string)file_get_contents(__DIR__ . '/../student_management/assets/css/role_management.css');
$libraryCss = (string)file_get_contents(__DIR__ . '/../student_management/assets/css/library.css');
$libraryLayout = (string)file_get_contents(__DIR__ . '/../student_management/views/library/books/books_layout.php');
$libraryHeader = (string)file_get_contents(__DIR__ . '/../student_management/views/library/books/books_header.php');
$libraryTable = (string)file_get_contents(__DIR__ . '/../student_management/views/library/books/books_table.php');
$admissionFilters = (string)file_get_contents(__DIR__ . '/../student_management/views/admissions/filter_bar.php');
$auditFilters = (string)file_get_contents(__DIR__ . '/../student_management/views/audit_logs/table_panel.php');
$auditLayout = (string)file_get_contents(__DIR__ . '/../student_management/views/audit_logs/audit_logs_layout.php');
$auditHeader = (string)file_get_contents(__DIR__ . '/../student_management/views/audit_logs/header.php');
$auditKpis = (string)file_get_contents(__DIR__ . '/../student_management/views/audit_logs/kpi_cards.php');
$auditCss = (string)file_get_contents(__DIR__ . '/../student_management/assets/css/audit_logs.css');
$libraryFilters = (string)file_get_contents(__DIR__ . '/../student_management/views/library/books/books_toolbar.php');
$admissionIntake = (string)file_get_contents(__DIR__ . '/../student_management/admission_form_vouchers.php');
$portalCss = (string)file_get_contents(__DIR__ . '/../student_management/assets/css/student_owner_portal.css');
$shellCss = (string)file_get_contents(__DIR__ . '/../student_management/assets/css/app_shell.css');
$invoiceController = (string)file_get_contents(__DIR__ . '/../student_management/fee_invoices.php');
$invoiceToolbar = (string)file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_toolbar.php');
$invoiceJs = (string)file_get_contents(__DIR__ . '/../student_management/assets/js/fee_invoices.js');
$invoiceCss = (string)file_get_contents(__DIR__ . '/../student_management/assets/css/fee_invoices.css');
$attendanceController = (string)file_get_contents(__DIR__ . '/../student_management/attendance_records.php');
$attendanceHeader = (string)file_get_contents(__DIR__ . '/../student_management/views/attendance/records/header_filters.php');
$attendanceTable = (string)file_get_contents(__DIR__ . '/../student_management/views/attendance/records/records_table.php');
$attendanceJs = (string)file_get_contents(__DIR__ . '/../student_management/assets/js/attendance_records.js');
$globalAttendanceController = (string)file_get_contents(__DIR__ . '/../student_management/global_attendance_records.php');
$globalAttendanceHeader = (string)file_get_contents(__DIR__ . '/../student_management/views/attendance/global_records/header_filters.php');
$globalAttendanceTable = (string)file_get_contents(__DIR__ . '/../student_management/views/attendance/global_records/logs_table.php');
$globalAttendanceJs = (string)file_get_contents(__DIR__ . '/../student_management/assets/js/global_attendance_records.js');
$libraryTransactionsLayout = (string)file_get_contents(__DIR__ . '/../student_management/views/library/transactions/transactions_layout.php');
$libraryTransactionsToolbar = (string)file_get_contents(__DIR__ . '/../student_management/views/library/transactions/transactions_toolbar.php');
$libraryTransactionsJs = (string)file_get_contents(__DIR__ . '/../student_management/assets/js/library_transactions.js');

$check(str_contains($html, 'id="staffFilter"') && str_contains($html, 'data-bs-target="#staffFilter"'), 'drawer IDs are safe and the trigger targets the drawer');
$check(str_contains($html, 'sa-filter-drawer-trigger sa-mobile-fab'), 'shared filter triggers use the global mobile widget box');
$check(str_contains($html, 'sa-filter-drawer-count') && str_contains($html, '>2</span>'), 'active filter count is visible on the mobile trigger');
$check(str_contains($html, '<select id="sampleFilter">'), 'the same supplied filter controls render inside the responsive shell');
$check(str_contains($css, '@media (min-width: 992px)') && str_contains($css, '@media (max-width: 991.98px)') && str_contains($css, '@media (max-width: 359.98px)'), 'shared styles cover desktop, tablet/mobile, and narrow phones');
$check(str_contains($css, 'position: fixed !important') && str_contains($css, 'visibility: hidden') && str_contains($css, 'transform: translateX(-100%)') && str_contains($css, '.sa-filter-drawer.show:not(.hiding)'), 'shared mobile drawer stays off-canvas until explicitly opened');
$check(str_contains($staffHeader, "'id' => 'staffFilterDrawer'") && str_contains($staffHeader, 'sa-filter-drawer-fields'), 'Staff Management uses the shared filter drawer sample');
$check(str_contains($staffJs, 'data-staff-action="reset-filters"'), 'Staff Management keeps a mobile reset action');
$check(str_contains($studentsFilters, "'id' => 'studentFilterDrawer'") && substr_count($studentsFilters, 'id="classFilter"') === 1, 'Students uses one reusable filter control set');
$check(substr_count($studentsFilters, 'id="selectAll"') === 1 && strpos($studentsFilters, 'student-filter-drawer-content') < strpos($studentsFilters, 'id="selectAll"'), 'Students keeps Select All inside the filter drawer content');
$check(str_contains($studentsFilters, 'sa-btn-export-label') && str_contains($studentsCss, '.students-page-wrap .sa-btn-export-label { display: none; }'), 'Students collapses Export to an accessible icon on small screens');
$check(!str_contains($studentsCss, '.sbte-summary-grid.is-five { grid-template-columns: 1fr; }'), 'Student summary cards retain two mobile columns');
$check(str_contains($studentsCss, '#studentsGrid:not(.student-list-view) .student-card') && str_contains($studentsCss, 'min-height: 60px'), 'Students uses compact cards on narrow phones');
$check(str_contains($studentsCss, '.students-pagination-nav .page-item .page-link') && str_contains($studentsCss, 'flex-wrap: nowrap') && str_contains($studentsCss, 'min-width: 28px'), 'Students keeps mobile pagination compact on one row');
$check(str_contains($studentsCss, '.students-page-wrap.students-list-active .student-filter-bar-inner') && str_contains($studentsCss, 'grid-template-columns: minmax(0, 1fr);') && str_contains($studentsCss, 'grid-template-columns: minmax(0, 1fr) minmax(220px, 260px);') && str_contains($studentsCss, 'min-width: 220px;'), 'Students reserves a readable desktop search field without an empty grid track');
$check(str_contains($admissionIntake, 'class="admission-intake-record-card"') && str_contains($portalCss, 'grid-template-areas:'), 'Admission Intake converts table rows into mobile record cards');
$check(str_contains($portalCss, '@media (max-width: 767.98px)') && str_contains($portalCss, '.admission-intake-card .table thead'), 'Admission Intake keeps its card conversion mobile-only');
$check(str_contains($portalCss, '"program record"') && str_contains($portalCss, '"fees stage"'), 'Admission Intake pairs secondary details to keep mobile cards compact');
$check(str_contains($portalCss, '.admission-intake-form-fee > .badge') && str_contains($portalCss, 'font-size: 0.56rem'), 'Admission Intake keeps mobile payment and stage badges compact');
$check(str_contains($portalCss, 'grid-template-columns: repeat(2, minmax(0, 1fr))') && str_contains($portalCss, 'overflow-wrap: anywhere'), 'Admission Intake prevents narrow mobile card columns from collapsing');
$check(str_contains($portalCss, '.admission-intake-card .admission-intake-filter-panel') && str_contains($portalCss, 'background: #fff'), 'Admission Intake retains a visible mobile results-summary background');
$check(!str_contains($portalCss, '.admission-intake-page-wrap > *,') && str_contains($portalCss, '.admission-intake-page-wrap > .admission-intake-card') && str_contains($portalCss, '.admission-intake-page-wrap > .admission-intake-issue-fab'), 'Admission Intake constrains structural wrappers without stretching floating actions');
$check(
    str_contains($css, '--sa-mobile-fab-size: 52px')
        && str_contains($css, '--sa-mobile-fab-bottom: calc(16px + env(safe-area-inset-bottom, 0px))')
        && str_contains($css, '--sa-mobile-fab-clearance:')
        && str_contains($css, '.sa-module-page:has(.sa-mobile-fab)')
        && str_contains($css, 'padding-bottom: var(--sa-mobile-fab-clearance) !important')
        && str_contains($css, 'bottom: var(--sa-mobile-fab-bottom)')
        && str_contains($roleCss, 'bottom: var(--sa-mobile-fab-bottom)')
        && str_contains($staffCss, 'bottom: var(--sa-mobile-fab-bottom) !important')
        && str_contains($libraryCss, 'bottom: var(--sa-mobile-fab-bottom)')
        && str_contains($portalCss, 'bottom: var(--sa-mobile-fab-bottom)')
        && str_contains($css, 'min-height: var(--sa-mobile-fab-size) !important'),
    'paired filter and create widgets share one size and bottom position across pages'
);
$check(str_contains($css, ':not([type="checkbox"]):not([type="radio"])') && str_contains($css, 'input[type="checkbox"]'), 'shared drawer preserves native checkbox and radio sizing');
$check(str_contains($shellCss, '.app-shell-module') && str_contains($shellCss, 'padding-top: 0.75rem'), 'shared module layout provides universal header breathing room');
$check(str_contains($admissionFilters, "'id' => 'admissionFilterDrawer'") && substr_count($admissionFilters, 'id="filterForm"') === 1, 'Admission Intake uses one filter form in the shared drawer');
$check(str_contains($auditFilters, "'id' => 'auditFilterDrawer'") && substr_count($auditFilters, 'id="auditFilterForm"') === 1, 'Audit Logs keeps one basic and advanced filter form');
$check(str_contains($auditLayout, "filemtime('assets/css/audit_logs.css')") && str_contains($auditHeader, 'audit-header-action-label') && str_contains($auditHeader, 'student, and login activity'), 'Audit Logs cache-busts its responsive CSS and uses concise header content');
$check(str_contains($auditCss, '.sa-page-header .sa-page-header-main') && str_contains($auditCss, 'flex: 1 1 0') && str_contains($auditCss, '.audit-header-action-label'), 'Audit Logs keeps circular header actions beside its compact mobile title');
$check(str_contains($auditCss, '.audit-page-wrap .audit-kpi-card') && str_contains($auditCss, 'min-height: 60px') && str_contains($auditCss, 'flex-basis: 32px'), 'Audit Logs reuses the compact Students stat-card proportions on phones');
$check(str_contains($auditKpis, 'Admin actions') && !str_contains($auditKpis, 'Actions Today') && str_contains($auditCss, 'text-overflow: clip'), 'Audit Logs keeps narrow-phone KPI labels readable');
$check(str_contains($auditCss, '.audit-page-wrap .audit-kpi-value') && str_contains($auditCss, 'order: 1') && str_contains($auditCss, 'aspect-ratio: 1 / 1') && str_contains($auditCss, 'flex: 0 0 32px'), 'Audit Logs shows values before labels and keeps header actions perfectly circular');
$check(str_contains($auditCss, 'font-size: clamp(0.5rem, 2.3vw, 0.58rem)') && str_contains($auditCss, 'text-transform: none'), 'Audit Logs scales KPI labels for narrow phone widths');
$check(str_contains($auditCss, '"action timestamp"') && str_contains($auditCss, '-webkit-line-clamp: 2'), 'Audit Logs converts mobile event rows into concise cards');
$check(str_contains($auditCss, '.audit-segmented-tabs::-webkit-scrollbar') && str_contains($auditCss, '.audit-page-btn { min-width: 28px'), 'Audit Logs contains tabs and pagination on narrow screens');
$check(str_contains($auditCss, '@media (min-width: 992px)') && str_contains($auditCss, '.audit-card-top-bar > .sa-filter-drawer') && str_contains($auditCss, 'grid-template-columns: repeat(6, minmax(0, 1fr))'), 'Audit Logs restores a full-width desktop filter toolbar');
$check(str_contains($libraryFilters, "'id' => 'libraryBookFilterDrawer'") && substr_count($libraryFilters, 'id="bookSearchInput"') === 1, 'Library Books uses one toolbar control set');
$check(str_contains($libraryLayout, 'library-add-book-fab') && str_contains($libraryHeader, 'd-none d-md-inline-flex'), 'Library Books moves Add Book to the mobile action widget');
$check(str_contains($libraryHeader, 'fas fa-file-export') && str_contains($libraryHeader, 'fas fa-file-import') && str_contains($libraryHeader, 'dropdown-menu-end') && !str_contains($libraryHeader, 'data-bs-display="static"'), 'Library Books uses clear header icons and a correctly anchored export menu');
$check(str_contains($libraryCss, '.lib-book-row .book-cell-select') && str_contains($libraryCss, 'grid-template-columns: minmax(0, 1fr) 32px') && str_contains($libraryCss, 'position: static !important') && str_contains($libraryCss, '.library-export-menu'), 'Library Books gives mobile actions a dedicated Student-style footer column');
$check(str_contains($libraryCss, 'border-radius: 8px 0 0 8px') && str_contains($libraryCss, 'border-radius: 0 8px 8px 0') && str_contains($libraryCss, 'background: transparent !important'), 'Library Books integrates the three-dot action into one continuous card footer');
$check(str_contains($libraryTable, 'lib-stock-pill-mob') && strpos($libraryTable, 'book-cell-location') < strrpos($libraryTable, 'lib-stock-pill-mob') && str_contains($libraryCss, ':has(.lib-book-action-dropdown.show)') && str_contains($libraryCss, 'z-index: 1085'), 'Library Books separates stock selection controls and layers open action menus above following cards');
$check(str_contains($admissionIntake, "'id' => 'admissionIntakeFilterDrawer'") && substr_count($admissionIntake, 'class="admission-intake-filters"') === 1, 'Admission Intake uses one filter form in the shared drawer');
$check(!str_contains($admissionIntake, 'Selected-session intake includes') && str_contains($admissionIntake, 'admission-intake-issue-fab'), 'Admission Intake removes the redundant note and provides the mobile issue widget');
$check(str_contains($portalCss, 'grid-template-columns: repeat(2, minmax(0, 1fr))') && str_contains($portalCss, '.admission-intake-page-wrap .sa-filter-drawer'), 'Admission Intake cards and drawer have responsive mobile layouts');
$check(str_contains($portalCss, '.admission-intake-stage-card:last-child:nth-child(odd)') && str_contains($portalCss, 'grid-column: 1 / -1'), 'Admission Intake expands an unpaired final stage card across the row');
$check(str_contains($portalCss, '> .dropdown > .admission-intake-export-btn') && str_contains($portalCss, 'border-radius: 50% !important'), 'Admission Intake mobile header actions remain circular');
$check(str_contains($invoiceController, 'responsive_filter_drawer.css') && str_contains($invoiceToolbar, "'id' => 'invoiceFilterDrawer'") && substr_count($invoiceToolbar, 'id="invoiceSearch"') === 1, 'Fee Invoices uses one filter toolbar in the shared responsive drawer');
$check(str_contains($invoiceToolbar, 'data-invoice-filter-default') && str_contains($invoiceToolbar, 'reset-invoice-filters') && str_contains($invoiceJs, "case 'reset-invoice-filters':"), 'Fee Invoices provides deterministic mobile filter reset behavior');
$check(str_contains($invoiceCss, '.sa-filter-drawer .invoice-filter-toolbar') && str_contains($invoiceCss, 'flex-direction: column') && str_contains($invoiceCss, '#invoice-list-fragment > .card') && str_contains($invoiceCss, 'overflow: visible !important'), 'Fee Invoices stacks drawer controls and does not clip its mobile trigger');
$check(str_contains($invoiceCss, '.invoice-installment-toggle .invoice-btn-label') && str_contains($invoiceCss, 'width: 36px !important') && str_contains($invoiceCss, 'border-radius: 50% !important'), 'Fee Invoices keeps the mobile group expander compact and icon-only');
$check(str_contains($invoiceCss, 'tr.invoice-row > .invoice-cell-select') && str_contains($invoiceCss, 'tr.invoice-row > .invoice-cell-student') && str_contains($invoiceCss, 'white-space: normal !important;') && str_contains($invoiceCss, 'overflow-wrap: anywhere;'), 'Fee Invoices removes desktop cell borders and wraps complete student names on mobile');
$check(str_contains($invoiceCss, '.invoice-cell-consumer') && str_contains($invoiceCss, 'max-width: none !important;') && str_contains($invoiceCss, 'text-overflow: clip;') && str_contains($invoiceCss, 'tr.invoice-row > .invoice-cell-student'), 'Fee Invoices preserves complete voucher counts and removes the desktop student-width cap on mobile');
$check(str_contains($invoiceCss, 'grid-template-columns: auto minmax(0, 1fr) max-content max-content !important;') && str_contains($invoiceCss, 'width: max-content !important;') && str_contains($invoiceCss, '.invoice-cell-title .invoice-installment-meta'), 'Fee Invoices keeps status and voucher controls visible while wrapping the mobile package summary');
$check((bool)preg_match('/#invoice-list-fragment > \\.card\\s*\\{[^}]*background:\\s*transparent\\s*!important;[^}]*box-shadow:\\s*none\\s*!important;/s', $invoiceCss) && (bool)preg_match('/\\.table-responsive-invoices tbody\\s*\\{[^}]*gap:\\s*12px\\s*!important;/s', $invoiceCss), 'Fee Invoices removes the mobile list wrapper background while preserving separation between record cards');
$check(str_contains($invoiceCss, 'tr.invoice-installment-child > .invoice-cell-student') && (bool)preg_match('/tr\\.invoice-installment-child\\s*\\{[^}]*width:\\s*100%\\s*!important;[^}]*margin-left:\\s*0\\s*!important;[^}]*border-color:\\s*#d8e0eb\\s*!important;/s', $invoiceCss), 'Fee Invoices centers compact mobile installment cards without the accent rail or duplicate student identity');
$check(str_contains($invoiceCss, 'content: "\\21B3  Linked voucher";') && str_contains($invoiceCss, 'background: #f8fafc !important;') && str_contains($invoiceCss, 'box-shadow: none !important;'), 'Fee Invoices visually distinguishes linked mobile vouchers from their main card without horizontal indentation');
$check(str_contains($attendanceController, 'responsive_filter_drawer.css') && str_contains($attendanceHeader, 'sa-filter-drawer-trigger') && str_contains($attendanceHeader, 'data-bs-target="#filterSidebar"'), 'Attendance Records uses the shared fixed mobile filter trigger');
$check(str_contains($attendanceTable, 'data-attendance-filter-default') && str_contains($attendanceTable, 'data-attendance-action="reset-filters"') && str_contains($attendanceJs, "[data-attendance-action=\"reset-filters\"]"), 'Attendance Records restores every filter to a known default');
$check(str_contains($globalAttendanceController, 'responsive_filter_drawer.css') && str_contains($globalAttendanceHeader, 'sa-filter-drawer-trigger') && str_contains($globalAttendanceHeader, 'data-bs-target="#globalFilterSidebar"'), 'Daily Attendance Records uses the same fixed mobile filter trigger');
$check(str_contains($globalAttendanceTable, 'data-global-attendance-filter-default') && str_contains($globalAttendanceTable, 'data-global-records-action="reset-filters"') && str_contains($globalAttendanceJs, "[data-global-records-action=\"reset-filters\"]"), 'Daily Attendance Records restores every filter to a known default');
$check(str_contains($libraryTransactionsLayout, 'responsive_filter_drawer.css') && str_contains($libraryTransactionsToolbar, "'id' => 'libraryTransactionFilterDrawer'") && substr_count($libraryTransactionsToolbar, 'id="txSearchInput"') === 1, 'Library Transactions uses one filter toolbar in the shared responsive drawer');
$check(str_contains($libraryTransactionsToolbar, 'data-transaction-filter-default') && str_contains($libraryTransactionsToolbar, 'reset-transaction-filters') && str_contains($libraryTransactionsJs, '[data-library-action="reset-transaction-filters"]'), 'Library Transactions provides deterministic mobile filter reset behavior');

exit($failures === 0 ? 0 : 1);

