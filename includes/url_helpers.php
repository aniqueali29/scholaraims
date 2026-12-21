<?php

if (!function_exists('scholaraimsKnownWebDirs')) {
    function scholaraimsKnownWebDirs(): array
    {
        return ['student_management', 'auth', 'connection', 'includes', 'uploads', 'license_server', 'api', 'registration-portal', 'portal'];
    }
}

if (!function_exists('getAppBaseUrl')) {
    function getAppBaseUrl(): string
    {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $parts = array_values(array_filter(explode('/', $scriptName)));
        $base = '/';

        if (!empty($parts[0]) && !in_array($parts[0], scholaraimsKnownWebDirs(), true) && strpos($parts[0], '.php') === false) {
            $base = '/' . $parts[0] . '/';
        }

        return $base;
    }
}

if (!function_exists('getAbsoluteAppBaseUrl')) {
    function getAbsoluteAppBaseUrl(string $path = '', string $configuredBase = ''): string
    {
        $configured = $configuredBase !== ''
            ? $configuredBase
            : (string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ($_ENV['PUBLIC_APP_URL'] ?? getenv('PUBLIC_APP_URL') ?: ''));

        if ($configured !== '') {
            if (preg_match('/[\x00-\x1F\x7F]/', $configured)) {
                throw new RuntimeException('Configured application URL contains control characters.');
            }
            $parts = parse_url($configured);
            $scheme = strtolower((string)($parts['scheme'] ?? ''));
            $environment = strtolower(trim((string)($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: '')));
            $isDevelopment = in_array($environment, ['development', 'dev', 'local', 'test', 'testing'], true);
            if (!is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                || !in_array($scheme, $isDevelopment ? ['http', 'https'] : ['https'], true)) {
                throw new RuntimeException('APP_URL must be an absolute trusted HTTPS URL.');
            }
            $base = rtrim($configured, '/');
        } else {
            $environment = strtolower(trim((string)($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: '')));
            if (!in_array($environment, ['development', 'dev', 'local', 'test', 'testing'], true)) {
                throw new RuntimeException('APP_URL is required for absolute application links.');
            }
            $base = 'http://localhost' . rtrim(getAppBaseUrl(), '/');
        }

        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('getCleanModuleRoute')) {
    function getCleanModuleRoute(string $moduleFile): string
    {
        $normalized = str_replace('\\', '/', $moduleFile);
        if (str_contains($normalized, 'settings/module_management')) {
            return 'module-management';
        }
        if (str_contains($normalized, 'security_center')) {
            return 'security-center';
        }
        if (str_contains($normalized, 'settings/staff_management')) {
            return 'staff-management';
        }
        if (str_contains($normalized, 'settings/role_management')) {
            return 'role-management';
        }

        $base = basename($normalized);
        $clean = preg_replace('/\.php$/i', '', $base);

        $map = [
            'dashboard_home'            => 'dashboard',
            'index'                     => 'dashboard',
            'attendance_records'        => 'attendance-records',
            'global_attendance'         => 'global-attendance',
            'global_attendance_records' => 'global-records',
            'student_exit_authorizations' => 'exit-authorizations',
            'student_admissions'        => 'admissions',
            'roll_number_settings'      => 'roll-number-settings',
            'payroll'                   => 'payroll',
            'daybook'                   => 'daybook',
            'admit_card_builder'        => 'admit-cards',
            'homework'                  => 'assignments',
            'homework_review'           => 'assignment-review',
            'academic_policies'         => 'academic-policies',
            'id_card_builder'           => 'id-cards',
            'qr_generator'              => 'qr-generator',
            'library_books'             => 'library-books',
            'library_transactions'      => 'library-transactions',
            'library_audit'             => 'library-audit',
            'staff_library'             => 'staff-library',
            'fees'                      => 'finance',
            'finance_dashboard'         => 'finance-dashboard',
            'expense_management'        => 'expense-management',
            'fee_invoices'              => 'invoices',
            'admission_form_vouchers'   => 'admission-form-vouchers',
            'admission_collect_fees'     => 'admission-collect-fees',
            'provisional_admission'      => 'admissions/provisional',
            'admission_reports'         => 'admission-reports',
            'sbte_registration_reports' => 'sbte-registration-reports',
            'sbte_registration_summary' => 'sbte-registration-summary',
            'student_locations'         => 'admission-locations',
            'fee_reports'               => 'fee-reports',
            'finance_settings'          => 'finance-settings',
            'bank_reconciliation'       => 'bank-reconciliation',
            'finance_help'              => 'finance-help',
            'emergency_receipts'        => 'emergency-receipts',
            'manage_classes'            => 'classes',
            'registration_builder'      => 'reg-builder',
            'performance'               => 'performance',
            'student_performance_view'  => 'student-performance-view',
            'online_classes'            => 'online-classes',
            'institution_profile'       => 'institution-profile',
            'email_center'              => 'email-center',
            'staff_profile'             => 'staff-profile',
            'sms_report'                => 'communication-history',
            'sms_debug'                 => 'sms-debug',
            'audit_logs'                => 'audit-logs',
            'license_status'            => 'license-status',
            'system_backups'            => 'system-backups',
            'student_credential_settings' => 'settings/student-credentials',
            'timetables'                => 'timetables',
            'subjects'                  => 'subjects',
            'promotion_management'      => 'promotion-management',
            'students'                  => 'students',
            'student_create'            => 'students/create',
            // Printables / Standalone URLs
            'student_portal'            => 'portal',
            'print_challan'             => 'print-challan',
            'print_admission_form_voucher' => 'print-admission-form-voucher',
            'print_bulk_challans'       => 'print-bulk-challans',
            'print_final_settlements'   => 'print-final-settlements',
            'fee_concession_case'       => 'fee-concession-case',
            'fee_paid_advance_concession' => 'fee-paid-advance-concession',
            'student_fee_structure' => 'student-fee-structure',
            'id_card_print'             => 'print-id-cards',
            'print_timetable'           => 'print-timetable',
            'print_student_dossier'     => 'print-dossier',
            'print_uniform_form'        => 'print-uniform-form',
            'preview'                   => 'preview',
            'print_credential_slips'    => 'print-credential-slips'
        ];

        if (str_starts_with($normalized, 'fee-reports/') || str_starts_with($normalized, 'fee_reports/')) {
            $slugPart = preg_replace('#^fee[-_]reports/#', '', $normalized);
            $slugPart = preg_replace('/\.php$/i', '', basename($slugPart));
            require_once __DIR__ . '/FeeReportService.php';
            $slug = FeeReportService::resolveReportSlug($slugPart);
            if ($slug) {
                return 'fee-reports/' . $slug;
            }
        }

        $route = $map[$clean] ?? str_replace('_', '-', $clean);
        if ($clean === 'fee_reports') {
            $rep = $_GET['report'] ?? null;
            if (!$rep && str_contains($moduleFile, 'report=')) {
                $qStr = parse_url($moduleFile, PHP_URL_QUERY);
                if ($qStr) {
                    parse_str($qStr, $qArr);
                    $rep = $qArr['report'] ?? null;
                }
            }
            if ($rep) {
                require_once __DIR__ . '/FeeReportService.php';
                $slug = FeeReportService::resolveReportSlug($rep);
                if ($slug) {
                    return 'fee-reports/' . $slug;
                }
            }
        }

        require_once __DIR__ . '/FeeReportService.php';
        $directSlug = FeeReportService::resolveReportSlug($clean);
        if ($directSlug && $clean !== 'overview' && $clean !== 'rollup') {
            return 'fee-reports/' . $directSlug;
        }

        return $route;
    }
}

if (!function_exists('enforceCleanAppRoute')) {
    function enforceCleanAppRoute(string $moduleFile): void
    {
        // 1. Bypass CLI and test runners
        if (PHP_SAPI === 'cli' || defined('STDIN')) {
            return;
        }

        // 2. Bypass if already rendering within the application shell wrapper
        if (defined('APP_SHELL_LOADED') && APP_SHELL_LOADED) {
            return;
        }

        // 3. Bypass AJAX and worker requests (module filename check, loadModule SPA router, or API fetch)
        $isAjaxOrWorker = str_contains(strtolower($moduleFile), 'ajax') ||
                          str_ends_with(strtolower($moduleFile), '_worker.php');
        if ($isAjaxOrWorker) {
            return;
        }

        $isAjax = (!empty($_GET['ajax']) || !empty($_POST['ajax'])) ||
                  (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
                  (!empty($_SERVER['HTTP_ACCEPT']) && str_contains(strtolower($_SERVER['HTTP_ACCEPT']), 'application/json'));
        if ($isAjax) {
            return;
        }

        // 4. Bypass state-changing HTTP methods (POST, PUT, DELETE)
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return;
        }

        // 5. Bypass explicit download / export actions
        if (!empty($_GET['export']) && in_array($_GET['export'], ['csv', 'excel', 'pdf'], true)) {
            return;
        }
        if (!empty($_GET['action']) && in_array($_GET['action'], ['download_csv_template', 'export', 'download', 'csv', 'excel', 'pdf', 'export_csv', 'export_expenses', 'export_payroll_report', 'export_reports_csv', 'export_rollup_csv', 'export_finance_rollup', 'export_bank_letter_csv', 'export_pf_schedule_csv', 'export_loan_balance_csv', 'export_annual_statutory_csv', 'export_tax_certificate_csv', 'connect_gdrive', 'gdrive_callback'], true)) {
            return;
        }

        // Legacy finance / payroll settings tab redirect
        if (isset($_GET['tab']) && $_GET['tab'] === 'settings') {
            $baseMod = basename($moduleFile);
            if (in_array($baseMod, ['fees.php', 'fees'], true)) {
                header('Location: ' . getAppBaseUrl() . 'finance-settings?tab=voucher_bank', true, 302);
                exit;
            }
            if (in_array($baseMod, ['payroll.php', 'payroll'], true)) {
                header('Location: ' . getAppBaseUrl() . 'finance-settings?tab=salary_policy', true, 302);
                exit;
            }
        }

        // Legacy finance expenses tab redirect
        if (isset($_GET['tab']) && $_GET['tab'] === 'expenses') {
            $baseMod = basename($moduleFile);
            if (in_array($baseMod, ['fees.php', 'fees'], true)) {
                header('Location: ' . getAppBaseUrl() . 'expense-management', true, 302);
                exit;
            }
        }

        // 6. Standalone printables & exports that render dedicated documents outside the shell
        $standaloneExemptions = [
            'attendance_export.php',
            'performance_export.php',
            'library_report_export.php',
            'export_payroll.php',
            'print_payroll_sheet.php',
            'print_bank_letter.php',
            'print_loan_report.php',
            'print_tax_certificate.php',
            'print_batch_slips.php',
            'print_salary.php',
            'fee_concession_case.php'
        ];
        if (in_array(basename($moduleFile), $standaloneExemptions, true) || (basename($moduleFile) === 'student_credential_settings.php' && ($_GET['action'] ?? '') === 'print_slips')) {
            return;
        }

        // 7. CRITICAL: Check the visible browser request URI path.
        // If the client's visible requested path does NOT contain /student_management/,
        // it means Apache already rewrote a clean route (e.g. /print-challan, /finance).
        // Returning here prevents redirect-loops.
        $visibleUri = $_SERVER['REQUEST_URI'] ?? '';
        $visiblePath = parse_url($visibleUri, PHP_URL_PATH) ?? '';
        if (!str_contains($visiblePath, '/student_management/') && !str_ends_with($visiblePath, '/student_management')) {
            return;
        }

        // 8. If the visible path is already the target canonical route, do not redirect
        $route = getCleanModuleRoute($moduleFile);
        $cleanQuery = $_GET;
        unset($cleanQuery['ajax'], $cleanQuery['module']);
        $queryString = !empty($cleanQuery) ? '?' . http_build_query($cleanQuery) : '';

        $targetUrl = getAppBaseUrl() . $route . $queryString;
        $targetPath = parse_url($targetUrl, PHP_URL_PATH) ?? '';

        if ($visiblePath === $targetPath) {
            return;
        }

        if (!headers_sent()) {
            header("Location: " . $targetUrl, true, 302);
            exit;
        }

        return;
    }
}

if (!function_exists('enforceCleanPublicRoute')) {
    function enforceCleanPublicRoute(string $legacyScript, string $cleanRoute): void
    {
        if (PHP_SAPI === 'cli' || defined('STDIN')
            || strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return;
        }

        $visiblePath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
        if (basename($visiblePath) !== $legacyScript) {
            return;
        }

        $query = $_GET;
        $target = getAppBaseUrl() . ltrim($cleanRoute, '/');
        if ($query) {
            $target .= '?' . http_build_query($query);
        }
        if (!headers_sent()) {
            header('Location: ' . $target, true, 302);
            exit;
        }
    }
}
