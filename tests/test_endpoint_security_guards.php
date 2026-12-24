<?php

function endpoint_guard_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    $performanceAjax = file_get_contents(__DIR__ . '/../student_management/performance_ajax.php');
    $payrollExport = file_get_contents(__DIR__ . '/../student_management/export_payroll.php');
    $payrollPrint = file_get_contents(__DIR__ . '/../student_management/print_salary.php');
    $staffService = file_get_contents(__DIR__ . '/../includes/StaffService.php');
    $payrollJs = file_get_contents(__DIR__ . '/../student_management/assets/js/payroll.js');
    $payrollLayout = file_get_contents(__DIR__ . '/../student_management/views/payroll/payroll_layout.php');

    endpoint_guard_assert($performanceAjax !== false && str_contains($performanceAjax, '$stateChangingActions = [\'save_risk_settings\', \'reset_risk_settings\'];'), 'Performance state-changing actions are not explicitly listed.');
    endpoint_guard_assert(str_contains($performanceAjax, 'empty($_SESSION[\'csrf_token\']) || empty($csrf)'), 'Performance state-changing actions do not require a CSRF token.');
    endpoint_guard_assert($payrollExport !== false && str_contains($payrollExport, 'requireInstitutionApproval($conn)'), 'Payroll export does not resolve an approved institution.');
    endpoint_guard_assert(!str_contains($payrollExport, '$_SESSION[\'institution_id\'] ?? 1'), 'Payroll export still has a default institution fallback.');
    endpoint_guard_assert($payrollPrint !== false && str_contains($payrollPrint, 'requireInstitutionApproval($conn)'), 'Salary slip print does not resolve an approved institution.');
    endpoint_guard_assert(!str_contains($payrollPrint, '$_SESSION[\'institution_id\'] ?? 1'), 'Salary slip print still has a default institution fallback.');
    foreach (['Payroll export' => $payrollExport, 'Salary slip print' => $payrollPrint] as $label => $content) {
        endpoint_guard_assert(str_contains($content, 'empty($csrfToken) || empty($_SESSION[\'csrf_token\']) || !hash_equals($_SESSION[\'csrf_token\'], $csrfToken)'), $label . ' CSRF guard allows empty session/token bypass.');
        endpoint_guard_assert(str_contains($content, "checkPermission('payroll')"), $label . ' does not use the canonical payroll permission.');
        endpoint_guard_assert(!str_contains($content, "checkPermission('staff_management')"), $label . ' still uses broad staff_management permission.');
        endpoint_guard_assert(!str_contains($content, "checkPermission('finance')"), $label . ' still uses broad finance permission.');
    }
    endpoint_guard_assert($staffService !== false && str_contains($staffService, 'FROM staff_payroll_items p'), 'StaffService payroll print/export still does not read compiled payroll items.');
    endpoint_guard_assert(!preg_match('/FROM\\s+staff_payroll\\s+p/i', $staffService), 'StaffService still reads legacy staff_payroll for payroll print/export.');
    $salaryLayout = file_get_contents(__DIR__ . '/../student_management/views/staff/print_salary_layout.php');
    endpoint_guard_assert($salaryLayout !== false && str_contains($salaryLayout, 'realpath(__DIR__'), 'Salary slip logo path is not realpath-contained.');
    endpoint_guard_assert(!str_contains($salaryLayout, "str_replace(['..', '\\\\'], ['', '/'], \$rawLogo)"), 'Salary slip logo path still uses naive traversal string replacement.');


    endpoint_guard_assert($payrollJs !== false && str_contains($payrollJs, 'function parsePayrollResponse'), 'Payroll JS lacks centralized response parsing.');
    endpoint_guard_assert(!str_contains($payrollJs, '.then(res => res.json())'), 'Payroll JS still parses AJAX responses without HTTP-status handling.');
    endpoint_guard_assert(!str_contains($payrollJs, 'executeLock();
        }'), 'Payroll finalization still fails open when smartConfirm is unavailable.');
    endpoint_guard_assert($payrollLayout !== false && str_contains($payrollLayout, 'name="year" min="2000"'), 'Payroll compile year field lacks lower bound.');
    endpoint_guard_assert(str_contains($payrollLayout, 'max="<?= date(\'Y\') + 1 ?>"'), 'Payroll compile year field lacks upper bound.');

    $feesContent = file_get_contents(__DIR__ . '/../student_management/fees.php');
    endpoint_guard_assert(!str_contains($feesContent, "case 'record_salary':"), 'fees.php still handles record_salary action.');
    endpoint_guard_assert(!str_contains($feesContent, "case 'void_salary':"), 'fees.php still handles void_salary action.');
    endpoint_guard_assert(!str_contains($feesContent, "case 'get_staff_base_salary':"), 'fees.php still handles get_staff_base_salary action.');
    endpoint_guard_assert(str_contains($feesContent, "checkPermission('finance')"), 'fees.php does not require finance permission.');
    endpoint_guard_assert(str_contains($feesContent, "checkPermission('fee_invoices')"), 'fees.php does not allow the scoped fee_invoices permission.');
    endpoint_guard_assert(strpos($feesContent, 'if (!$can_manage_finance)') !== false, 'fees.php does not fail closed when finance permissions are missing.');
    endpoint_guard_assert(strpos($feesContent, 'if (!$can_manage_finance)') < strpos($feesContent, "if ($" . "_SERVER['REQUEST_METHOD'] === 'POST' && isset($" . "_POST['action']))"), 'fees.php permission guard runs after the POST dispatcher.');
    endpoint_guard_assert(!str_contains($feesContent, "case 'approve_fee_exemption':"), 'fees.php still handles approve_fee_exemption action.');
    endpoint_guard_assert(!str_contains($feesContent, "case 'reject_fee_exemption':"), 'fees.php still handles reject_fee_exemption action.');
    endpoint_guard_assert(!str_contains($feesContent, "'exemptions'"), 'fees.php still exposes the obsolete exemptions subview.');

    $feeReportsContent = file_get_contents(__DIR__ . '/../student_management/fee_reports.php');
    $printFeeReportContent = file_get_contents(__DIR__ . '/../student_management/print_fee_report.php');
    $previewContent = file_get_contents(__DIR__ . '/../student_management/preview.php');
    $sidebarContent = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
    foreach ([
        'Fee Reports controller' => $feeReportsContent,
        'Fee Reports print controller' => $printFeeReportContent,
        'Fee Reports sidebar' => $sidebarContent,
    ] as $label => $content) {
        endpoint_guard_assert($content !== false && str_contains($content, "checkPermission('fee_reports')") && str_contains($content, "checkPermission('finance')"), $label . ' does not enforce a report-capable permission.');
        endpoint_guard_assert(!preg_match("/checkPermission\\('fee_reports'\\)[^;\\n]*checkPermission\\('fee_invoices'\\)/", $content), $label . ' still grants reports through fee_invoices.');
    }
    endpoint_guard_assert($previewContent !== false && !preg_match('/\$hasPreviewPermission\s*=.*checkPermission\(\'fee_invoices\'\).*\$allowedPayrollRoles/', $previewContent), 'Finance report preview still grants access through fee_invoices.');

    $caseFileContent = file_get_contents(__DIR__ . '/../student_management/fee_concession_case.php');
    endpoint_guard_assert($caseFileContent !== false && str_contains($caseFileContent, "requireLogin("), 'fee_concession_case.php does not enforce login.');
    endpoint_guard_assert(str_contains($caseFileContent, "checkPermission('approve_fee_exemption')"), 'fee_concession_case.php does not enforce approve_fee_exemption permission.');
    endpoint_guard_assert(str_contains($caseFileContent, "hash_equals((string)(" . '$_SESSION[\'csrf_token\']' . " ?? ''), (string)(" . '$_POST[\'csrf_token\']' . " ?? ''))"), 'fee_concession_case.php lacks CSRF verification.');
    endpoint_guard_assert(str_contains($caseFileContent, "'unassigned_approver'"), 'fee_concession_case.php lacks assignment-based authorization guard.');
    endpoint_guard_assert(str_contains($caseFileContent, "'requester_self_decision'"), 'fee_concession_case.php lacks separation-of-duties guard.');

    $bulkPrintContent = file_get_contents(__DIR__ . '/../student_management/print_bulk_challans.php');
    endpoint_guard_assert($bulkPrintContent !== false && str_contains($bulkPrintContent, "student_security_helpers.php"), 'Bulk challan printing does not load student session helpers.');
    endpoint_guard_assert(str_contains($bulkPrintContent, '$isStudentRole'), 'Bulk challan printing does not separate student-role access.');
    endpoint_guard_assert(str_contains($bulkPrintContent, 'getStudentIdForSession($conn)'), 'Bulk challan printing does not resolve the authenticated student id.');
    endpoint_guard_assert(str_contains($bulkPrintContent, '$student_id, $isStudentRole'), 'Bulk challan printing does not pass student scope into FeeService.');
    endpoint_guard_assert(str_contains($bulkPrintContent, "/^[a-f0-9]{32,64}$/i"), 'Bulk challan printing accepts overly broad token shapes.');
    endpoint_guard_assert(str_contains($bulkPrintContent, "define('SCHOLARAIMS_STATELESS_PUBLIC_REQUEST', true)"), 'Public bulk challan GET still acquires the authenticated PHP session lock.');

    $securityHeadersContent = file_get_contents(__DIR__ . '/../includes/security_headers.php');
    endpoint_guard_assert($securityHeadersContent !== false && str_contains($securityHeadersContent, "!defined('SCHOLARAIMS_STATELESS_PUBLIC_REQUEST')"), 'Security headers ignore the stateless public-route guard.');

    $avatarController = file_get_contents(__DIR__ . '/../api/view_avatar.php');
    $staffServiceContent = file_get_contents(__DIR__ . '/../includes/StaffService.php');
    endpoint_guard_assert($avatarController !== false && str_contains($avatarController, "checkPermission('staff_management') || checkPermission('communication_logs')"), 'Cross-account avatar access is not permission-gated.');
    endpoint_guard_assert($staffServiceContent !== false && str_contains($staffServiceContent, '$targetUserId !== $sessionUserId && !$canViewOthers'), 'Avatar service does not fail closed for cross-account reads.');

    $feeServiceContent = file_get_contents(__DIR__ . '/../includes/FeeService.php');
    $feePrintContent = file_get_contents(__DIR__ . '/../includes/FeePrintService.php');
    $feeInvoiceContent = file_get_contents(__DIR__ . '/../includes/FeeInvoiceService.php');
    endpoint_guard_assert($feeServiceContent !== false && str_contains($feeServiceContent, '?int $studentId = null, bool $isStudentRole = false'), 'FeeService bulk voucher API lacks explicit student-scope parameters.');
    endpoint_guard_assert($feePrintContent !== false && str_contains($feePrintContent, '$sql .= " AND i.student_id = ?";'), 'FeePrintService bulk voucher query does not apply student_id filtering for student-role calls.');
    endpoint_guard_assert(str_contains($feeServiceContent, 'public static function parseChallanCopies(?string $raw): array'), 'FeeService lacks the shared challan copy parser required by bulk challan printing.');
    endpoint_guard_assert($feeInvoiceContent !== false && str_contains($feeInvoiceContent, 'FROM students WHERE id = ? AND institution_id = ?'), 'Student portal fee breadcrumb query is not tenant-scoped.');
    endpoint_guard_assert(str_contains($feeServiceContent, 'FeeInvoiceService::getStudentPortalInvoices($conn, $student_id, $institution_id)'), 'FeeService does not delegate the student portal invoice query to FeeInvoiceService.');

    $qrGeneratorContent = file_get_contents(__DIR__ . '/../student_management/assets/js/qr_generator.js');
    endpoint_guard_assert($qrGeneratorContent !== false && str_contains($qrGeneratorContent, 'if(s.showName) parts.push(`<strong>${escapeHtml(st.name)}</strong>`)'), 'Bulk QR print path does not escape student/applicant names.');
    endpoint_guard_assert(str_contains($qrGeneratorContent, 'if(s.showRoll) parts.push(`<span>ID: ${escapeHtml(st.roll)}</span>`)'), 'Bulk QR print path does not escape roll numbers.');
    endpoint_guard_assert(str_contains($qrGeneratorContent, 'if(s.showDept && st.dept_name) parts.push(`<span>${escapeHtml(st.dept_name)}</span>`)'), 'Bulk QR print path does not escape department names.');

    $onlineClassesContent = file_get_contents(__DIR__ . '/../student_management/assets/js/online_classes.js');
    endpoint_guard_assert($onlineClassesContent !== false && str_contains($onlineClassesContent, 'function escapeHtml(value)'), 'Online classes JS lacks an HTML escaping helper.');
    endpoint_guard_assert(str_contains($onlineClassesContent, 'value="${escapeHtml(section)}"'), 'Online classes section options do not escape section values.');
    endpoint_guard_assert(str_contains($onlineClassesContent, '${escapeHtml(s.subject_name)}'), 'Online classes subject options do not escape subject names.');

    $quizCreateContent = file_get_contents(__DIR__ . '/../student_management/create_quiz.php');
    $quizBuilderContent = file_get_contents(__DIR__ . '/../student_management/views/quizzes/question_builder.php');
    $appRouterContent = file_get_contents(__DIR__ . '/../student_management/assets/js/app_router.js');
    endpoint_guard_assert($quizCreateContent !== false && str_contains($quizCreateContent, "'status' => 'redirect'"), 'Quiz publish does not return an explicit SPA redirect response.');
    endpoint_guard_assert($appRouterContent !== false && substr_count($appRouterContent, "response.status === 'redirect'") >= 2, 'SPA form submissions do not handle redirect responses.');
    endpoint_guard_assert($quizBuilderContent !== false && str_contains($quizBuilderContent, 'data-native-submit'), 'Quiz publish is still intercepted by the SPA form handler.');
    endpoint_guard_assert(str_contains($quizBuilderContent, "student_management/create_quiz.php?action=download_template") && str_contains($quizBuilderContent, 'download="quiz_questions_template.csv"'), 'Quiz CSV template does not use the physical download endpoint.');
    endpoint_guard_assert($quizBuilderContent !== false && str_contains($quizBuilderContent, 'event.stopPropagation()'), 'Quiz publish does not isolate its native submit from delegated SPA handlers.');
    endpoint_guard_assert($quizBuilderContent !== false && str_contains($quizBuilderContent, "student_management/create_quiz.php"), 'Quiz publish does not target the physical controller.');
    endpoint_guard_assert($quizCreateContent !== false && str_contains($quizCreateContent, 'session_write_close()'), 'Quiz publish does not release the PHP session before redirecting.');
    endpoint_guard_assert($quizCreateContent !== false && str_contains($quizCreateContent, "\$_SESSION['quiz_form_error']"), 'Native quiz publish failures do not return through the styled application shell.');
    endpoint_guard_assert($appRouterContent !== false && str_contains($appRouterContent, "form.is('[data-page-redirect]')"), 'SPA form submissions do not support clean page redirects after successful writes.');
    endpoint_guard_assert($appRouterContent !== false && str_contains($appRouterContent, "hasAttribute('data-native-submit')"), 'SPA router does not honor native mutation forms.');
    endpoint_guard_assert(str_contains($appRouterContent, 'function recoverFromForbiddenModule')
        && str_contains($appRouterContent, 'window.history.replaceState({ module: fallback, routerPosition }')
        && str_contains($appRouterContent, 'loadModule(fallback, null, false)')
        && str_contains($appRouterContent, 'xhr.status === 410')
        && str_contains($appRouterContent, 'xhr.status === 403'),
        'SPA router must recover forbidden and retired modules using an available sidebar route.');
    foreach (['staff_management.php', 'role_management.php', 'module_management.php'] as $settingsController) {
        $settingsContent = file_get_contents(__DIR__ . '/../student_management/settings/' . $settingsController);
        endpoint_guard_assert($settingsContent !== false && str_contains($settingsContent, 'http_response_code(403)') && str_contains($settingsContent, "'status' => 'error'"), $settingsController . ' does not return a terminal AJAX 403 for forbidden module loads.');
    }

    $timetablePrintContent = file_get_contents(__DIR__ . '/../student_management/views/timetables/print_sheet.php');
    endpoint_guard_assert($timetablePrintContent !== false && str_contains($timetablePrintContent, 'htmlspecialchars($target_value)'), 'Timetable print target header is not escaped in the view.');
    endpoint_guard_assert(str_contains($timetablePrintContent, 'htmlspecialchars($sub_details)'), 'Timetable print subheader is not escaped in the view.');

    $verify2faContent = file_get_contents(__DIR__ . '/../auth/verify_2fa.php');
    endpoint_guard_assert($verify2faContent !== false && str_contains($verify2faContent, "'2fa:' . strtolower"), '2FA verification does not use a distinct throttle identifier.');
    endpoint_guard_assert(str_contains($verify2faContent, '$helper->checkLoginThrottle($ip, $throttleEmail)'), '2FA verification does not check the login throttle before verifying TOTP.');
    endpoint_guard_assert(str_contains($verify2faContent, "'event_type' => 'two_factor_failure'"), '2FA verification does not record failed TOTP attempts.');
    endpoint_guard_assert(str_contains($verify2faContent, '$helper->logAuthenticationEvent($authContext'), '2FA verification bypasses the canonical authentication-event writer.');
    endpoint_guard_assert(str_contains($verify2faContent, "unset(\$_SESSION['2fa_pending'], \$_SESSION['2fa_user_id'], \$_SESSION['2fa_login_payload'])"), '2FA verification does not clear pending session state on lockout.');
    $setup2faContent = file_get_contents(__DIR__ . '/../auth/setup_2fa.php');
    endpoint_guard_assert(
        str_contains($setup2faContent, "\$_SESSION['pending_totp_setup']")
        && str_contains($setup2faContent, "unset(\$_SESSION['pending_totp_setup'])")
        && str_contains($setup2faContent, "\$pending['expires']"),
        'Two-factor enrollment must retain a bounded pending key through confirmation.'
    );
    foreach (['print_admit_card' => 'admit_card_builder', 'print_challan' => 'registration_form'] as $document => $grant) {
        $print = file_get_contents(__DIR__ . "/../registration-portal/{$document}.php");
        endpoint_guard_assert(
            str_contains($print, "requireRegistrationPreviewInstitution(\$conn, '{$grant}')")
            && !str_contains($print, 'FROM institutions LIMIT 1'),
            "Preview for {$document} must use the authorized staff institution."
        );
    }
    endpoint_guard_assert(
        str_contains(file_get_contents(__DIR__ . '/../api/check_status.php'), 'includes/session_config.php'),
        'Application tracking must retain the registration campus.'
    );
    endpoint_guard_assert($setup2faContent !== false && !str_contains($setup2faContent, 'save2FASecret('), 'Viewing 2FA setup still persists or rotates a secret without a verified POST.');
    endpoint_guard_assert(str_contains($setup2faContent, 'enable2FA($userId, $new_secret, $institutionId)'), '2FA enablement does not persist the verified secret and enabled state atomically.');

    $addonVerifyContent = file_get_contents(__DIR__ . '/../license_server/api/verify-addon-license.php');
    endpoint_guard_assert($addonVerifyContent !== false && str_contains($addonVerifyContent, "password_verify(\$suppliedToken, \$storedToken)"), 'Add-on activation does not verify a one-time activation secret.');
    endpoint_guard_assert(str_contains($addonVerifyContent, 'activation_token = NULL'), 'Add-on activation does not consume the one-time activation secret.');
    $addonServiceContent = file_get_contents(__DIR__ . '/../includes/AddonLicenseService.php');
    endpoint_guard_assert($addonServiceContent !== false && str_contains($addonServiceContent, 'hasValidSmsProEntitlement'), 'Portal lacks ongoing add-on entitlement revalidation.');
    endpoint_guard_assert(str_contains($addonServiceContent, 'hash_equals(hash_hmac'), 'Local add-on entitlement cache is not integrity checked.');
    $smsServiceContent = file_get_contents(__DIR__ . '/../includes/SmsService.php');
    endpoint_guard_assert($smsServiceContent !== false && substr_count($smsServiceContent, 'hasValidSmsProEntitlement') >= 3, 'SMS execution paths do not enforce ongoing add-on entitlement checks.');
    $portalVerifyContent = file_get_contents(__DIR__ . '/../license_server/api/verify-license.php');
    endpoint_guard_assert($portalVerifyContent !== false && str_contains($portalVerifyContent, 'This legacy license needs a support-issued activation secret'), 'Unassigned legacy portal licenses do not fail closed.');
    endpoint_guard_assert(str_contains($portalVerifyContent, "(domain IS NULL OR domain = '') AND activation_token = ?"), 'Portal license activation is not compare-and-set protected against concurrent claims.');
    endpoint_guard_assert(str_contains($portalVerifyContent, '$stmt->affected_rows === 1'), 'Portal license activation does not verify exclusive claim ownership.');
    endpoint_guard_assert(str_contains($portalVerifyContent, 'function claimLegacyLicenseInstance('), 'Legacy license instance binding is not concurrency-safe.');
    endpoint_guard_assert(str_contains($addonVerifyContent, "(app_instance_id IS NULL OR app_instance_id = '') AND activation_token = ?"), 'Add-on activation is not compare-and-set protected against concurrent claims.');
    endpoint_guard_assert(str_contains($addonVerifyContent, '$stmt->affected_rows === 1'), 'Add-on activation does not verify exclusive claim ownership.');

    $attachmentExportContent = file_get_contents(__DIR__ . '/../api/export_attachments.php');
    endpoint_guard_assert($attachmentExportContent !== false && str_contains($attachmentExportContent, 'requireLogin('), 'Applicant attachment export does not require authentication.');
    endpoint_guard_assert(str_contains($attachmentExportContent, "checkPermission('registration_records')"), 'Applicant attachment export lacks admissions permission enforcement.');

    $backupControllerContent = file_get_contents(__DIR__ . '/../student_management/system_backups.php');
    $backupServiceContent = file_get_contents(__DIR__ . '/../includes/BackupService.php');
    $sidebarContent = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
    endpoint_guard_assert($backupControllerContent !== false && str_contains($backupControllerContent, 'BackupService::assertSingleInstitutionInstallation($conn)'), 'Full-system backup access does not fail closed for shared multi-institution databases.');
    endpoint_guard_assert($backupServiceContent !== false && str_contains($backupServiceContent, "SELECT COUNT(*) AS total FROM institutions"), 'Backup tenant boundary does not verify the single-institution invariant.');
    endpoint_guard_assert(str_contains($backupServiceContent, 'public static function isSingleInstitutionInstallation'), 'Backup installation eligibility is not centralized in BackupService.');
    endpoint_guard_assert($sidebarContent !== false && str_contains($sidebarContent, '$can_see_system_backups = $is_inst_admin && BackupService::isSingleInstitutionInstallation($conn)') && str_contains($sidebarContent, 'if ($can_see_system_backups)'), 'Sidebar exposes System Backups when the installation-wide backup guard will reject it.');

    $googleDriveContent = file_get_contents(__DIR__ . '/../includes/GoogleDriveAdapter.php');
    $oauthGatewayContent = file_get_contents(__DIR__ . '/../api/oauth_gateway.php');
    endpoint_guard_assert($googleDriveContent !== false && !str_contains($googleDriveContent, 'api/oauth_gateway.php?action=authorize'), 'Google Drive still uses the broken OAuth code-forwarding gateway.');
    endpoint_guard_assert(str_contains($googleDriveContent, 'Google Drive OAuth credentials must be configured for this installation'), 'Google Drive does not fail closed when installation OAuth credentials are absent.');
    endpoint_guard_assert($oauthGatewayContent !== false && str_contains($oauthGatewayContent, 'http_response_code(410)'), 'Retired OAuth gateway is still active.');

    $loginContent = file_get_contents(__DIR__ . '/../auth/login.php');
    $sessionConfigContent = file_get_contents(__DIR__ . '/../includes/session_config.php');
    endpoint_guard_assert($loginContent !== false && str_contains($loginContent, 'isSafeLocalRedirect($redirect_url)'), 'Post-login redirect does not use the canonical local redirect validator.');
    endpoint_guard_assert($sessionConfigContent !== false && str_contains($sessionConfigContent, "str_starts_with(\$redirectUri, '//')"), 'Local redirect validation does not reject protocol-relative URLs.');

    $licenseConfigContent = file_get_contents(__DIR__ . '/../license_server/config.php');
    endpoint_guard_assert($licenseConfigContent !== false && str_contains($licenseConfigContent, "PHP_SAPI === 'cli'") && str_contains($licenseConfigContent, 'exit(1);'), 'License server configuration failures can still return a successful CLI exit code.');

    $appContextContent = file_get_contents(__DIR__ . '/../includes/app_context.php');
    endpoint_guard_assert($appContextContent !== false && str_contains($appContextContent, "\$row['permissions'] !== null"), 'Explicit empty user permissions still fall back to role defaults.');
    $staffLibraryContent = file_get_contents(__DIR__ . '/../student_management/staff_library.php');
    endpoint_guard_assert($staffLibraryContent !== false && str_contains($staffLibraryContent, "checkPermission('library')"), 'Staff library lacks a server-side library permission gate.');
    $financeHelpContent = file_get_contents(__DIR__ . '/../student_management/finance_help.php');
    endpoint_guard_assert($financeHelpContent !== false && !str_contains($financeHelpContent, "'staff'"), 'Finance Help still grants access to every staff account by role.');

    $securityContent = file_get_contents(__DIR__ . '/../includes/security.php');
    endpoint_guard_assert($securityContent !== false && str_contains($securityContent, 'function requireLogin('), 'Shared requireLogin guard is missing.');
    endpoint_guard_assert(strpos($securityContent, 'function requireLogin(') > strpos($securityContent, 'function isLoggedIn()'), 'requireLogin is not built alongside the canonical isLoggedIn guard.');
    endpoint_guard_assert(str_contains($securityContent, 'bool $json = false'), 'Shared requireLogin guard lacks JSON 401 support for AJAX endpoints.');
    endpoint_guard_assert(str_contains($securityContent, '$jsonPayload ??'), 'Shared requireLogin guard lacks endpoint-specific JSON payload support.');
    endpoint_guard_assert(str_contains($securityContent, '$textPayload !== null'), 'Shared requireLogin guard lacks plain-text 401 support for export endpoints.');
    foreach ([
        'student_management/index.php',
        'student_management/dashboard_home.php',
        'student_management/students.php',
        'student_management/alumni.php',
        'student_management/student_create.php',
        'student_management/attendance.php',
        'student_management/announcements.php',
        'student_management/departments.php',
        'student_management/create_quiz.php',
        'student_management/homework.php',
        'student_management/online_classes.php',
        'student_management/attendance_records.php',
        'student_management/global_attendance_records.php',
        'student_management/quizzes.php',
        'student_management/quiz_results.php',
        'student_management/fees.php',
        'student_management/expense_management.php',
        'student_management/daybook.php',
        'student_management/finance_dashboard.php',
        'student_management/finance_help.php',
        'student_management/fee_reports.php',
        'student_management/global_attendance.php',
        'student_management/institution_profile.php',
        'student_management/id_card_print.php',
        'student_management/payroll.php',
        'student_management/performance.php',
        'student_management/timetables.php',
        'student_management/subjects.php',
        'student_management/print_timetable.php',
        'student_management/manage_classes.php',
        'student_management/sms_report.php',
        'student_management/sms_debug.php',
        'student_management/sms_worker.php',
        'student_management/preview.php',
        'student_management/library_transactions.php',
        'student_management/library_audit.php',
        'student_management/library_books.php',
        'student_management/library_bulk_action.php',
        'student_management/library_report_export.php',
        'student_management/audit_logs.php',
        'student_management/email_center.php',
        'student_management/system_backups.php',
        'student_management/grading_setup.php',
        'student_management/finance_settings.php',
        'student_management/roll_number_settings.php',
        'student_management/qr_generator.php',
        'student_management/fee_invoices.php',
        'student_management/performance_export.php',
        'student_management/attendance_export.php',
        'student_management/print_student_dossier.php',
        'student_management/export_payroll.php',
        'student_management/print_salary.php',
        'student_management/print_challan.php',
        'student_management/print_bulk_challans.php',
        'student_management/grading_setup_ajax.php',
        'student_management/payroll_ajax.php',
        'student_management/performance_ajax.php',
        'student_management/attendance_ajax.php',
        'student_management/setup_wizard_ajax.php',
        'student_management/session_manager_ajax.php',
        'student_management/license_status.php',
        'student_management/staff_profile.php',
        'student_management/staff_library.php',
        'student_management/settings/staff_management.php',
        'student_management/settings/role_management.php',
        'student_management/settings/module_management.php',
        'student_management/settings/save_modules.php',
        'student_management/settings/save_role_ajax.php',
        'student_management/settings/save_staff.php',
        'student_management/settings/activate_addon.php',
        'student_management/settings/install_addon.php',
        'student_management/settings/remove_addon.php',
        'api/global_search.php',
        'api/dashboard_live_updates.php',
        'api/view_attachment.php',
        'api/view_avatar.php',
        'api/view_homework_file.php',
        'api/view_announcement_attachment.php',
        'api/send_custom_sms.php',
        'student_management/homework_review.php',
        'student_management/admin_view_student_modal.php',
        'student_management/admit_card_builder.php',
        'student_management/id_card_builder.php',
        'student_management/registration_builder.php',
        'student_management/student_admissions.php',
        'student_management/student_fees_view.php',
        'student_management/student_performance_view.php',
        'student_management/student_timetables.php',
        'student_management/student_portal.php',
        'student_management/student_attendance_ajax.php',
        'student_management/mark_attendance_qr.php',
        'student_management/student_quizzes.php',
        'student_management/student_scan.php',
        'student_management/student_quiz_review.php',
        'student_management/take_quiz.php',
        'student_management/student_homework.php',
        'student_management/student_library.php',
        'student_management/student_notifications.php',
        'student_management/settings/staff_profile.php',
    ] as $guardedFile) {
        $guardedContent = file_get_contents(__DIR__ . '/../' . $guardedFile);
        endpoint_guard_assert($guardedContent !== false && str_contains($guardedContent, 'requireLogin('), $guardedFile . ' does not use the shared requireLogin guard.');
    }
    $studentRoot = __DIR__ . '/../student_management/';
    endpoint_guard_assert(!glob($studentRoot . 'views/exam_results/*.php')
        && !is_file($studentRoot . 'assets/js/exam_results.js')
        && !is_file($studentRoot . 'assets/css/exam_results.css'),
        'Retired marks editor views and client assets must stay out of the application.');
    foreach (['exam_results.php','exam_results_ajax.php'] as $retired) {
        $stub = file_get_contents(__DIR__ . '/../student_management/' . $retired);
        endpoint_guard_assert(str_contains($stub, 'http_response_code(410)') && !str_contains($stub, 'require')
            && !str_contains($stub, '$conn'), 'Retired result endpoints must stop before database access.');
    }

    $errorHandlerContent = file_get_contents(__DIR__ . '/../includes/error_handler.php');
    endpoint_guard_assert($errorHandlerContent !== false && str_contains($errorHandlerContent, "\$is_development = (getenv('APP_ENV') === 'development');"), 'Error handler still infers development mode from host/server name.');
    endpoint_guard_assert(!str_contains($errorHandlerContent, 'SERVER_NAME'), 'Error handler still references SERVER_NAME for environment selection.');

    $envLoaderContent = file_get_contents(__DIR__ . '/../includes/EnvLoader.php');
    endpoint_guard_assert($envLoaderContent !== false && str_contains($envLoaderContent, 'ALLOW_DEBUG_OTP'), 'EnvLoader lacks an explicit debug OTP flag.');
    endpoint_guard_assert(!preg_match('/function\s+allowsDebugOtp[\s\S]*HTTP_HOST/', $envLoaderContent), 'Debug OTP still falls back to host-based local detection.');
    endpoint_guard_assert(!preg_match('/function\s+allowsDebugOtp[\s\S]*REMOTE_ADDR/', $envLoaderContent), 'Debug OTP still falls back to client IP detection.');

    $appContextContent = file_get_contents(__DIR__ . '/../includes/app_context.php');
    endpoint_guard_assert($appContextContent !== false && str_contains($appContextContent, 'SELECT COUNT(*) AS institution_count FROM institutions'), 'App context does not assert the single-institution database invariant.');
    endpoint_guard_assert(str_contains($appContextContent, 'SELECT * FROM institutions WHERE id = ? LIMIT 1'), 'App context does not resolve authenticated sessions by institution_id.');
    endpoint_guard_assert(strpos($appContextContent, 'SELECT COUNT(*) AS institution_count FROM institutions') < strpos($appContextContent, 'SELECT * FROM institutions ORDER BY id ASC LIMIT 1'), 'Anonymous app context selects the first institution before checking the single-institution invariant.');
    endpoint_guard_assert(str_contains($appContextContent, 'Tenant isolation guard blocked anonymous first-institution bootstrap'), 'App context does not log anonymous shared-database tenant isolation blocks.');

    $globalSearchContent = file_get_contents(__DIR__ . '/../includes/GlobalSearchService.php');
    endpoint_guard_assert($globalSearchContent !== false && str_contains($globalSearchContent, '$can_view_student_contacts = self::canAny([\'students\', \'announcements\']);'), 'Global search does not separate student lookup from contact-data access.');
    endpoint_guard_assert(!str_contains($globalSearchContent, '$is_admin_role || self::canAny('), 'Global search still bypasses explicit permission overrides based on a role name.');
    endpoint_guard_assert(str_contains($globalSearchContent, "'' AS phone, '' AS parent_phone, '' AS email"), 'Global search does not redact student contacts for non-contact roles.');
    endpoint_guard_assert(str_contains($globalSearchContent, '$canViewContacts && ($intent === \'communication\''), 'Global search allows communication routing without contact-data authority.');
    endpoint_guard_assert(str_contains($appContextContent, "getAppBaseUrl() . 'install/index.php'"), 'Institution approval legacy redirect does not target the installer route.');

    $legacyInstitutionRegister = file_get_contents(__DIR__ . '/../institution_register.php');
    endpoint_guard_assert($legacyInstitutionRegister !== false && str_contains($legacyInstitutionRegister, "getAppBaseUrl() . 'install/index.php'"), 'Legacy institution_register.php compatibility route is missing or not pointing to the installer.');

    $authServiceContent = file_get_contents(__DIR__ . '/../includes/AuthService.php');
    endpoint_guard_assert($authServiceContent !== false && str_contains($authServiceContent, '$stmt->num_rows > 1'), 'AuthService does not reject ambiguous cross-institution login identifiers.');
    endpoint_guard_assert(str_contains($authServiceContent, 'Tenant isolation guard blocked ambiguous login identifier'), 'AuthService does not log ambiguous cross-institution login attempts.');

    $admissionsContent = file_get_contents(__DIR__ . '/../includes/AdmissionsService.php');
    endpoint_guard_assert($admissionsContent !== false && !str_contains($admissionsContent, "return ['success' => false, 'message' => \$e->getMessage()];"), 'AdmissionsService returns raw exception messages to clients.');
    $attendanceServiceContent = file_get_contents(__DIR__ . '/../includes/AttendanceService.php');
    endpoint_guard_assert($attendanceServiceContent !== false && !str_contains($attendanceServiceContent, "'Attendance was not saved: ' . \$e->getMessage()"), 'AttendanceService returns raw attendance save exceptions to clients.');
    $studentAttendanceAjaxContent = file_get_contents(__DIR__ . '/../student_management/student_attendance_ajax.php');
    endpoint_guard_assert($studentAttendanceAjaxContent !== false && !str_contains($studentAttendanceAjaxContent, "'message' => \$e->getMessage()"), 'Student attendance AJAX returns raw exception messages to clients.');

    $envExampleContent = file_get_contents(__DIR__ . '/../.env.example');
    endpoint_guard_assert($envExampleContent !== false && !str_contains($envExampleContent, 'DB_USER=root'), '.env.example still suggests the root database user.');
    endpoint_guard_assert(!preg_match('/^DB_PASS=\s*$/m', $envExampleContent), '.env.example still allows an empty database password placeholder.');
    endpoint_guard_assert(preg_match('/^SESSION_SECURE_COOKIE=true\s*$/m', $envExampleContent) === 1, '.env.example does not default to secure session cookies.');
    endpoint_guard_assert(preg_match('/APP_KEY=[a-f0-9]{64}/i', $envExampleContent) === 1, '.env.example does not show a 64-hex-character APP_KEY format.');

    $studentCreateContent = file_get_contents(__DIR__ . '/../student_management/views/students/create_layout.php');
    endpoint_guard_assert($studentCreateContent !== false && str_contains($studentCreateContent, 'data-bs-target="#importModal"'), 'Add Student page does not expose the student import action.');
    endpoint_guard_assert(str_contains($studentCreateContent, "modals/import_csv_modal.php"), 'Add Student page does not include the import modal.');
    $studentFiltersContent = file_get_contents(__DIR__ . '/../student_management/views/students/filters.php');
    endpoint_guard_assert($studentFiltersContent !== false && !str_contains($studentFiltersContent, 'data-bs-target="#importModal"'), 'Students list still exposes the old import action.');
    endpoint_guard_assert(!str_contains($studentFiltersContent, 'floating-add-btn'), 'Students list still exposes the floating add widget.');

    $provisionalAdmissionContent = file_get_contents(__DIR__ . '/../student_management/provisional_admission.php');
    endpoint_guard_assert($provisionalAdmissionContent !== false && str_contains($provisionalAdmissionContent, "checkPermission('admission_lifecycle')"), 'Provisional admission route lacks the admission lifecycle permission gate.');
    endpoint_guard_assert(!str_contains($provisionalAdmissionContent, "in_array(\$role, ['teacher', 'staff', 'hod', 'coordinator', 'student'], true)"), 'Provisional admission route overrides explicitly granted lifecycle permissions with a base-role blacklist.');
    endpoint_guard_assert(str_contains($provisionalAdmissionContent, "hash_equals((string)(\$_SESSION['csrf_token'] ?? ''), \$token)"), 'Provisional admission state changes do not enforce CSRF.');
    endpoint_guard_assert(strpos($provisionalAdmissionContent, "if (\$_SERVER['REQUEST_METHOD'] === 'POST')") < strpos($provisionalAdmissionContent, "\$action = (string)(\$_POST['action'] ?? 'create_provisional')"), 'Provisional admission action dispatch is not behind the POST/CSRF guard.');

    $studentsControllerContent = file_get_contents(__DIR__ . '/../student_management/students.php');
    endpoint_guard_assert($studentsControllerContent !== false && str_contains($studentsControllerContent, 'Direct student creation is disabled.'), 'Students controller still permits direct admission creation.');
    endpoint_guard_assert(str_contains($studentsControllerContent, "hash_equals(\$_SESSION['csrf_token'], \$_POST['csrf_token'])"), 'Admission confirmation route is not behind the students CSRF guard.');

    $admissionCollectContent = file_get_contents(__DIR__ . '/../student_management/admission_collect_fees.php');
    endpoint_guard_assert($admissionCollectContent !== false && str_contains($admissionCollectContent, "checkPermission('admission_lifecycle')"), 'Configured admission desk collection lacks admission lifecycle permission support.');
    endpoint_guard_assert(!str_contains($admissionCollectContent, "checkPermission('students')"), 'Academic students permission can still access admission fee collection.');
    endpoint_guard_assert(str_contains($admissionCollectContent, "hash_equals(\$_SESSION['csrf_token'], (string)\$_POST['csrf_token'])"), 'Admission fee collection state changes do not enforce CSRF.');

    $securityHeadersContent = file_get_contents(__DIR__ . '/../includes/security_headers.php');
    endpoint_guard_assert($securityHeadersContent !== false && str_contains($securityHeadersContent, "base-uri 'self'"), 'CSP lacks base-uri hardening.');
    endpoint_guard_assert(str_contains($securityHeadersContent, "object-src 'none'"), 'CSP lacks object-src hardening.');
    endpoint_guard_assert(str_contains($securityHeadersContent, "frame-ancestors 'self'"), 'CSP lacks frame-ancestors hardening.');
    endpoint_guard_assert(str_contains($securityHeadersContent, 'Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=(), usb=(), fullscreen=(self)'), 'Security headers do not send the expected Permissions-Policy.');
    endpoint_guard_assert(str_contains($securityHeadersContent, "header_remove('X-Powered-By')"), 'Dynamic responses still disclose the PHP version header.');

    $rootControllerContent = file_get_contents(__DIR__ . '/../index.php');
    endpoint_guard_assert($rootControllerContent !== false && str_contains($rootControllerContent, "require_once __DIR__ . '/includes/security_headers.php';"), 'Root redirects bypass the global security-header policy.');

    $installerContent = file_get_contents(__DIR__ . '/../install/index.php');
    endpoint_guard_assert($installerContent !== false && strpos($installerContent, 'if (file_exists($lock_file))') < strpos($installerContent, 'session_start();'), 'Locked installer starts a session before terminating.');
    endpoint_guard_assert(str_contains($installerContent, "session_name('Scholaraims_install_session')"), 'Installer does not isolate its session cookie name.');
    endpoint_guard_assert(str_contains($installerContent, "'httponly' => true") && str_contains($installerContent, "'samesite' => 'Lax'"), 'Installer session cookie lacks HttpOnly or SameSite protection.');
    endpoint_guard_assert(!str_contains($installerContent, "SERVER_NAME'] === 'localhost'"), 'Installer development error display is still selectable through the Host header.');

    $rootHtaccessSecurityContent = file_get_contents(__DIR__ . '/../.htaccess');
    endpoint_guard_assert($rootHtaccessSecurityContent !== false && str_contains($rootHtaccessSecurityContent, 'Header always unset X-Powered-By'), 'Apache responses still expose X-Powered-By.');
    endpoint_guard_assert(str_contains($rootHtaccessSecurityContent, '<FilesMatch "\\.(txt|xml)$">'), 'Static text/XML responses lack a server-level security-header policy.');
    endpoint_guard_assert(str_contains($rootHtaccessSecurityContent, 'Header always set Strict-Transport-Security'), 'Static HTTPS responses lack server-level HSTS.');

    $sessionManagerContent = file_get_contents(__DIR__ . '/../includes/layout/session_manager.php');
    endpoint_guard_assert($sessionManagerContent !== false && !str_contains($sessionManagerContent, 'DEV OTP'), 'Session manager still logs development OTPs to the browser console.');
    endpoint_guard_assert(!str_contains($sessionManagerContent, 'console.log'), 'Session manager still contains browser console logging.');
    $systemBackupsJsContent = file_get_contents(__DIR__ . '/../student_management/assets/js/system_backups.js');
    endpoint_guard_assert($systemBackupsJsContent !== false && !str_contains($systemBackupsJsContent, 'Development OTP:'), 'Backup restore UI still displays debug OTPs.');

    $licenseLogoutContent = file_get_contents(__DIR__ . '/../license_server/logout.php');
    endpoint_guard_assert($licenseLogoutContent !== false && str_contains($licenseLogoutContent, "!== 'POST'"), 'License server logout is not POST-only.');
    endpoint_guard_assert(str_contains($licenseLogoutContent, 'verify_csrf_or_die()'), 'License server logout does not enforce CSRF.');
    $licenseSidebarContent = file_get_contents(__DIR__ . '/../license_server/inc_sidebar.php');
    endpoint_guard_assert($licenseSidebarContent !== false && str_contains($licenseSidebarContent, 'method="POST" action="logout.php"'), 'License server sidebar logout does not submit a POST form.');

    $studentVerifyContent = file_get_contents(__DIR__ . '/../registration-portal/student_verify.php');
    endpoint_guard_assert($studentVerifyContent !== false && str_contains($studentVerifyContent, "hash_hmac('sha256', \$student['id'] . '|' . \$student['roll_no'], \$secret)"), 'Student verification token does not use HMAC-SHA256.');
    endpoint_guard_assert(!str_contains($studentVerifyContent, 'sha1($student'), 'Student verification token still uses SHA-1.');

    $institutionProfileContent = file_get_contents(__DIR__ . '/../student_management/institution_profile.php');
    endpoint_guard_assert($institutionProfileContent !== false && str_contains($institutionProfileContent, 'window.showToast(<?php echo json_encode($message); ?>, <?php echo json_encode($messageType); ?>)'), 'Institution profile toast values are not JSON-encoded for JavaScript context.');
    endpoint_guard_assert(!str_contains($institutionProfileContent, 'addslashes($message)'), 'Institution profile still uses addslashes in JavaScript context.');

    $emailCenterContent = file_get_contents(__DIR__ . '/../student_management/email_center.php');
    endpoint_guard_assert(
        $emailCenterContent !== false
            && str_contains($emailCenterContent, "\$mutationActions = ['process_queue', 'retry', 'retry_log', 'retry_failed', 'cancel'];")
            && str_contains($emailCenterContent, "\$_SERVER['REQUEST_METHOD'] !== 'POST'")
            && str_contains($emailCenterContent, "header('Allow: POST')"),
        'Email Center mutations are not explicitly restricted to POST.'
    );

    $customMessagingContent = file_get_contents(__DIR__ . '/../api/send_custom_sms.php');
    endpoint_guard_assert(
        $customMessagingContent !== false && str_contains($customMessagingContent, "if (!checkPermission('announcements') || !checkPermission('announcement_write'))"),
        'Custom communication sending does not require the announcements permission.'
    );
    endpoint_guard_assert(
        !str_contains($customMessagingContent, "checkPermission('sms_monitoring')"),
        'SMS monitoring permission can still authorize arbitrary communication sending.'
    );
    endpoint_guard_assert(
        str_contains($customMessagingContent, "'custom_communication_send'")
            && str_contains($customMessagingContent, 'DatabaseRateLimiter'),
        'Custom communication sending is not protected by a database rate limit.'
    );

    $navbarContent = file_get_contents(__DIR__ . '/../student_management/views/layout/navbar.php');
    $appFooterContent = file_get_contents(__DIR__ . '/../student_management/views/layout/app_footer.php');
    endpoint_guard_assert(
        $navbarContent !== false
            && str_contains($navbarContent, "if (checkPermission('announcements') && checkPermission('announcement_write'))")
            && strpos($navbarContent, "if (checkPermission('announcements') && checkPermission('announcement_write'))") < strpos($navbarContent, 'js-open-compose-sms'),
        'Messenger navigation is rendered without the communication sending permission.'
    );
    endpoint_guard_assert(
        $appFooterContent !== false
            && str_contains($appFooterContent, "if (checkPermission('announcements') && checkPermission('announcement_write'))")
            && strpos($appFooterContent, "if (checkPermission('announcements') && checkPermission('announcement_write'))") < strpos($appFooterContent, 'compose_messenger.php'),
        'Messenger composer is rendered without the communication sending permission.'
    );

    $smsMonitorContent = file_get_contents(__DIR__ . '/../student_management/sms_debug.php');
    endpoint_guard_assert(
        $smsMonitorContent !== false
            && str_contains($smsMonitorContent, "strtolower((string)(\$_SESSION['role'] ?? '')) !== 'super_admin'")
            && strpos($smsMonitorContent, "!== 'super_admin'") < strpos($smsMonitorContent, 'SmsService::executeDebugAction('),
        'SMS Monitor mutations are not restricted to the installation owner before dispatch.'
    );

    $studentPortalLayoutContent = file_get_contents(__DIR__ . '/../student_management/views/student_portal/student_portal_layout.php');
    endpoint_guard_assert($studentPortalLayoutContent !== false && !str_contains($studentPortalLayoutContent, 'jquery.cookie.js'), 'Student portal still loads deprecated jquery.cookie.');
    endpoint_guard_assert(!file_exists(__DIR__ . '/../student_management/assets/js/jquery.cookie.js'), 'Deprecated jquery.cookie vendor file still exists.');

    $gradingSetupContent = file_get_contents(__DIR__ . '/../student_management/views/academic_policies/assessments.php');
    $rootHtaccessContent = file_get_contents(__DIR__ . '/../.htaccess');
    endpoint_guard_assert($gradingSetupContent !== false && str_contains($gradingSetupContent, '<script nonce="<?= CSP_NONCE; ?>">'), 'Assessment Setup inline script is not CSP-authorized.');
    endpoint_guard_assert(str_contains($gradingSetupContent, "window.SAUrls.appPath('grading_setup_ajax.php')"), 'Assessment Setup does not use the application base-aware AJAX URL helper.');
    endpoint_guard_assert($rootHtaccessContent !== false && str_contains($rootHtaccessContent, 'RewriteRule ^grading_setup_ajax\\.php$ student_management/grading_setup_ajax.php [QSA,L]'), 'Assessment Setup AJAX clean endpoint rewrite is missing.');
    endpoint_guard_assert(!str_contains($gradingSetupContent, 'document.addEventListener("DOMContentLoaded"'), 'Assessment Setup still waits for DOMContentLoaded after SPA injection.');
    endpoint_guard_assert(str_contains($gradingSetupContent, 'position: relative; overflow: visible; margin-bottom: 35px;'), 'Assessment Setup header still clips its Actions dropdown.');
    endpoint_guard_assert(!str_contains($gradingSetupContent, "showToast('Error',") && !str_contains($gradingSetupContent, "showToast('Success',"), 'Assessment Setup still calls the global toast API with the wrong argument order.');
    endpoint_guard_assert(!preg_match('/\son(?:click|change)\s*=/i', $gradingSetupContent), 'Assessment Setup still uses inline event handlers blocked by CSP.');
    endpoint_guard_assert(str_contains($gradingSetupContent, "closest('[data-grading-action]')"), 'Assessment Setup lacks its CSP-safe delegated action handler.');
    endpoint_guard_assert(str_contains($gradingSetupContent, "smartConfirm('Update Grading Scheme', `Are you sure you want to mark this scheme as"), 'Assessment Setup archive confirmation uses the wrong smartConfirm signature.');
    endpoint_guard_assert(str_contains($gradingSetupContent, "smartConfirm('Delete Category', 'Delete this category?', () =>"), 'Assessment Setup category confirmation uses the wrong smartConfirm signature.');

    echo "Endpoint security guard checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    exit(1);
}
