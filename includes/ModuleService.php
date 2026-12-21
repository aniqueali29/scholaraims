<?php
/**
 * ScholarAIMS - Module Management & Feature Entitlement Service
 * Encapsulates core module catalog, sub-module dependency hierarchy resolution,
 * whitelist validation, enabled modules persistence, and addon lifecycle.
 */

if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}

require_once(__DIR__ . '/security.php');
require_once(__DIR__ . '/audit_helpers.php');

class ModuleService {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Get the canonical institution module catalog with icons, descriptions, colors, and sub-modules
     */
    public static function getModuleCatalog(): array {
        return [
            'students' => [
                'name'  => 'Student Management',
                'desc'  => 'Core module for managing student profiles, admissions, and records.',
                'icon'  => 'ti ti-users',
                'color' => '#4f46e5',
                'locked' => true,
                'items' => ['Students', 'Student Profiles', 'Alumni Directory', 'Student Credentials',
                    'Promotion Management', 'Admissions Dashboard', 'Admission Students', 'Admission Intake',
                    'Collect Fees', 'Admission Locations', 'Admission Reports']
            ],
            'attendance' => [
                'name'  => 'Attendance System',
                'desc'  => 'Track subject-wise and daily card-scanning attendance.',
                'icon'  => 'ti ti-calendar-time',
                'color' => '#0ea5e9',
                'items' => ['Subject Attendance', 'Subject Attendance Records', 'Card Scanning Attendance',
                    'Daily Records (Scan)', 'Exit Authorizations', 'Student Attendance', 'Student QR Scan']
            ],
            'performance' => [
                'name'  => 'Performance Analytics',
                'desc'  => 'Generate reports and analyze student academic progress.',
                'icon'  => 'ti ti-chart-bar',
                'color' => '#10b981',
                'items' => ['Performance Analytics', 'Student Performance']
            ],
            'finance' => [
                'name'        => 'Finance & Payroll',
                'desc'        => 'Manage fee structures, payments, and financial records.',
                'icon'        => 'ti ti-cash',
                'color'       => '#f59e0b',
                'sub_modules' => ['fee_invoices'],
                'items'       => [
                    'Finance Dashboard', 'Fee Management', 'Expense Management', 'Invoices',
                    'Student Fees & Concessions', 'Emergency Receipts', 'Bank Reconciliation',
                    'Student Fee Position', 'Technology Summary', 'Payment Register', 'Daily Cash Collection',
                    'Invoice Payments', 'Outstanding & Overdue', 'Fee Analysis', 'Concessions & Freeship',
                    'Installment & Legacy', 'Fee Audit & Aging', 'Exam Clearance', 'Payroll & EOBI',
                    'Accounting Daybook', 'Finance Settings', 'Finance Help', 'My Fees',
                ]
            ],
            'academics' => [
                'name'        => 'Learning',
                'desc'        => 'Manage assessments, assignments, online classes and quizzes. Performance Analytics has its own switch.',
                'icon'        => 'ti ti-book-2',
                'color'       => '#8b5cf6',
                'sub_modules' => ['homework', 'quizzes', 'online_classes'],
                'items'       => ['Assessment Setup', 'Assignments', 'Assignment Review', 'Online Classes',
                    'Quizzes', 'Create Quiz', 'Quiz Results']
            ],
            'registration' => [
                'name'        => 'Online Admissions',
                'desc'        => 'Online admission form builder and applicant record tracking.',
                'icon'        => 'ti ti-user-plus',
                'color'       => '#ec4899',
                'sub_modules' => ['registration_form', 'registration_records'],
                'items'       => ['Admission Form Builder', 'Admission Records', 'Public Applicant Portal', 'Application Status']
            ],
            'exam_results' => [
                'name'        => 'Registration & Examinations',
                'desc'        => 'Manage student and board registration, admit cards, academic policies, exams and results. Staff permissions still apply.',
                'icon'        => 'ti ti-clipboard-list',
                'color'       => '#0ea5e9',
                'items'       => [
                    'Registration & Examinations Dashboard', 'Student Registration',
                    'Board Registration & Reports', 'Admit Card Designer',
                    'Academic Policies Dashboard', 'Scoring Policies', 'Exam Calendar',
                    'Exam Eligibility', 'Marks & Verification', 'My Exam Papers',
                    'Results & Gazette', 'Exam Analytics', 'Impact Analysis',
                    'Policy Pilots', 'Legacy Policies',
                ]
            ],
            'id_cards' => [
                'name'        => 'Student ID Cards',
                'desc'        => 'Professional ID card builder with custom layout and theme options.',
                'icon'        => 'ti ti-id-badge-2',
                'color'       => '#6366f1',
                'sub_modules' => ['id_card_builder'],
                'items'       => ['ID Card Designer', 'Batch ID Card Printing']
            ],
            'qr_generator' => [
                'name'  => 'Bulk QR Generator',
                'desc'  => 'Generate and print high-quality QR codes for students in bulk.',
                'icon'  => 'ti ti-qrcode',
                'color' => '#f59e0b',
                'items' => ['Bulk QR Code Generator', 'Printable QR Sheets']
            ],
            'announcements' => [
                'name'        => 'Communications',
                'desc'        => 'Manage announcements, email, SMS, and communication logs.',
                'icon'        => 'ti ti-speakerphone',
                'color'       => '#f43f5e',
                'sub_modules' => ['communication_logs', 'email_center', 'sms_monitoring'],
                'items'       => ['Announcements', 'Communication Logs', 'Email Center', 'SMS Monitor']
            ],
            'core_setup' => [
                'name'        => 'Core School Setup',
                'desc'        => 'Manage programs, classes, sections, subjects, timetables, roll number formats and academic shifts.',
                'icon'        => 'ti ti-settings',
                'color'       => '#64748b',
                'sub_modules' => ['departments', 'manage_classes', 'subjects', 'timetable', 'roll_number_settings'],
                'items'       => ['Programs', 'Classes & Sections', 'Subjects', 'Timetable', 'Roll Number & Shift',
                    'My Subjects', 'Student Timetable']
            ],
            'library' => [
                'name'        => 'Library Management',
                'desc'        => 'Manage book catalogs, shelf locations, and track loans/fines for students & staff.',
                'icon'        => 'ti ti-books',
                'color'       => '#10b981',
                'sub_modules' => ['library_analytics', 'library_books', 'library_transactions', 'library_audit', 'student_library', 'staff_library'],
                'items'       => ['Library Dashboard', 'Book Inventory', 'Book Transactions', 'Stock & Shelf Audits',
                    'My Library Portal', 'Student Library']
            ]
        ];
    }

    /**
     * Student-facing portal pages controlled independently from staff modules.
     */
    public static function getStudentPortalModuleCatalog(): array {
        return [
            'overview'       => ['name' => 'Dashboard',      'desc' => 'Student overview, summary cards, and quick actions.', 'icon' => 'ti ti-layout-dashboard'],
            'subjects'       => ['name' => 'My Subjects',    'desc' => 'Assigned subjects and subject shortcuts.',             'icon' => 'ti ti-book-2'],
            'timetable'      => ['name' => 'Timetable',      'desc' => 'Weekly class schedule and lecture timings.',           'icon' => 'ti ti-calendar-time'],
            'attendance'     => ['name' => 'Attendance',     'desc' => 'Daily and subject-wise attendance history.',           'icon' => 'ti ti-fingerprint'],
            'fees'           => ['name' => 'My Fees',        'desc' => 'Balances, voucher history, and challan printing.',      'icon' => 'ti ti-receipt-2'],
            'scan'           => ['name' => 'Scan QR',        'desc' => 'Student QR attendance scanning.',                      'icon' => 'ti ti-qrcode'],
            'performance'    => ['name' => 'Performance',    'desc' => 'Academic progress and performance analytics.',         'icon' => 'ti ti-chart-bar'],
            'homework'       => ['name' => 'Assignments',       'desc' => 'Assignments, files, and submissions.',              'icon' => 'ti ti-briefcase'],
            'quizzes'        => ['name' => 'Quizzes',        'desc' => 'Available quizzes, attempts, and review history.',      'icon' => 'ti ti-clipboard-check'],
            'library'        => ['name' => 'Library',        'desc' => 'Borrowed books, due dates, and library history.',       'icon' => 'ti ti-books'],
            'online_classes' => ['name' => 'Online Classes', 'desc' => 'Scheduled virtual classes and joining links.',         'icon' => 'ti ti-video'],
            'announcements'  => ['name' => 'Announcements',  'desc' => 'Institution notices and student announcements.',       'icon' => 'ti ti-speakerphone'],
            'profile'        => ['name' => 'My Profile',     'desc' => 'Personal, academic, and account profile details.',      'icon' => 'ti ti-user-circle'],
        ];
    }

    public static function getStudentPortalModuleDependencies(): array {
        return [
            'subjects' => 'subjects', 'timetable' => 'timetable', 'attendance' => 'attendance',
            'fees' => 'finance', 'scan' => 'attendance', 'performance' => 'performance',
            'homework' => 'homework', 'quizzes' => 'quizzes', 'library' => 'student_library',
            'online_classes' => 'online_classes', 'announcements' => 'announcements',
        ];
    }

    public static function getEnabledStudentPortalModules(array $institution): array {
        if (!array_key_exists('student_portal_modules', $institution) || $institution['student_portal_modules'] === null) {
            return array_keys(self::getStudentPortalModuleCatalog());
        }

        $configured = trim((string)$institution['student_portal_modules']);
        if ($configured === '') {
            return [];
        }

        return array_values(array_intersect(
            array_map('trim', explode(',', $configured)),
            array_keys(self::getStudentPortalModuleCatalog())
        ));
    }

    public function updateStudentPortalModules(int $institutionId, string $modulesStr, string $userEmail): array {
        $requested = array_filter(array_unique(array_map('trim', explode(',', $modulesStr))));
        $validated = array_values(array_intersect($requested, array_keys(self::getStudentPortalModuleCatalog())));
        $stored = implode(',', $validated);

        $stmt = $this->conn->prepare('UPDATE institutions SET student_portal_modules = ? WHERE id = ?');
        if (!$stmt) {
            return ['success' => false, 'message' => 'Could not prepare student portal access settings.'];
        }
        $stmt->bind_param('si', $stored, $institutionId);
        $success = $stmt->execute();
        $stmt->close();
        if (!$success) {
            return ['success' => false, 'message' => 'Could not save student portal access settings.'];
        }

        unset($_SESSION['institution_cache'], $_SESSION['institution_cache_time']);
        logAdminAction($this->conn, $institutionId, $userEmail, 'STUDENT_PORTAL_MODULE_CONFIG_UPDATE', 'Student portal modules updated to: [' . $stored . ']');

        return ['success' => true, 'message' => 'Student portal module access updated.', 'modules' => $stored];
    }

    /** Persist staff and student module access as one configuration change. */
    public function updateAllModules(int $institutionId, string $institutionModules, string $studentPortalModules, string $userEmail): array {
        $this->conn->begin_transaction();
        try {
            $institutionResult = $this->updateEnabledModules($institutionId, $institutionModules, $userEmail);
            if (empty($institutionResult['success'])) {
                $this->conn->rollback();
                return $institutionResult;
            }

            $portalResult = $this->updateStudentPortalModules($institutionId, $studentPortalModules, $userEmail);
            if (empty($portalResult['success'])) {
                $this->conn->rollback();
                return $portalResult;
            }

            $this->conn->commit();
            return ['success' => true, 'message' => 'Module configuration saved.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('ModuleService combined update error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Could not save the module configuration.'];
        }
    }

    /**
     * Get parent module mapping for sub-modules
     */
    public static function getParentModuleMap(): array {
        static $parents;
        return $parents ??= [
            'student_payment_lifecycle_view' => 'finance',
            'fee_collection_source_correct' => 'finance',
            'paid_concession_correct' => 'finance',
            'bank_reverse' => 'finance',
            'daybook_config' => 'finance',
            'daybook_post' => 'finance',
            'vendor_manage' => 'finance',
            'vendor_remove' => 'finance',
            'expense_write' => 'finance',
            'expense_remove' => 'finance',
            'expense_post' => 'finance',
            'payroll_config' => 'finance',
            'payroll_statutory' => 'finance',
            'payroll_adjust' => 'finance',
            'payroll_loans' => 'finance',
            'payroll_recover' => 'finance',
            'payroll_run' => 'finance',
            'payroll_finalize' => 'finance',
            'payroll_letters' => 'finance',
            'payroll_advances' => 'finance',
            'payroll_settle' => 'finance',
            'payroll_print' => 'finance',
            'payroll_export' => 'finance',
            'class_schedule' => 'academics',
            'class_cancel' => 'academics',
            'homework_grade' => 'academics',
            'homework_bulk_grade' => 'academics',
            'quiz_attempt_delete' => 'academics',
            'class_catalog' => 'core_setup',
            'subject_catalog_manage' => 'core_setup',
            'registration_design' => 'registration',
            'registration_open' => 'registration',
            'registration_payment' => 'registration',
            'registration_reset' => 'registration',
            'announcement_write' => 'announcements',
            'announcement_remove' => 'announcements',
            'email_worker' => 'announcements',
            'email_retry' => 'announcements',
            'email_bulk_retry' => 'announcements',
            'email_cancel' => 'announcements',
            'library_maintain' => 'library',
            'library_bulk' => 'library',
            'library_circulate' => 'library',
            'library_damage' => 'library',
            'sbte_forward' => 'exam_results',
            'fee_invoices'         => 'finance',
            'payroll'              => 'finance',
            'dashboard_finance'    => 'finance',
            'fee_management'       => 'finance',
            'expense_management'   => 'finance',
            'fee_reports'          => 'finance',
            'fee_report_export'    => 'finance',
            'bank_reconciliation_view' => 'finance',
            'bank_reconciliation_upload' => 'finance',
            'bank_reconciliation_approve' => 'finance',
            'bank_reconciliation_post' => 'finance',
            'bank_reconciliation_reject' => 'finance',
            'bank_reconciliation_export' => 'finance',
            'accounting_daybook'   => 'finance',
            'finance_settings'     => 'finance',
            'finance_help'         => 'finance',
            'approve_fee_exemption' => 'finance',
            'fee_invoice_view'     => 'finance',
            'student_fee_structure_view' => 'finance',
            'student_fee_structure_manage' => 'finance',
            'student_fee_concession_request' => 'finance',
            'fee_invoice_issue'    => 'finance',
            'fee_payment_collect'  => 'finance',
            'fee_payment_reverse'  => 'finance',
            'fee_payment_date_adjust' => 'finance',
            'admission_form_payment_date_adjust' => 'finance',
            'fee_invoice_discount' => 'finance',
            'fee_invoice_adjust'   => 'finance',
            'fee_invoice_delete'   => 'finance',
            'fee_plan_configure'   => 'finance',
            'fee_invoice_notify'   => 'finance',
            'fee_invoice_export'   => 'finance',
            'emergency_receipts'   => 'finance',
            'emergency_receipt_issue' => 'finance',
            'emergency_receipt_reconcile' => 'finance',
            'attendance_records'   => 'attendance',
            'scanner_institution_wide' => 'attendance',
            'attendance_scanning'  => 'attendance',
            'attendance_scan_records' => 'attendance',
            'attendance_qr_override' => 'attendance',
            'student_exit_authorizations_view' => 'attendance',
            'student_exit_authorizations_create' => 'attendance',
            'student_exit_authorizations_revoke' => 'attendance',
            'student_exit_authorizations_recurring' => 'attendance',
            'edit_past_attendance' => 'attendance',
            'homework'             => 'academics',
            'quizzes'              => 'academics',
            'online_classes'       => 'academics',
            'grading'              => 'academics',
            'registration_form'    => 'registration',
            'registration_records' => 'registration',
            'id_card_builder'      => 'id_cards',
            'promotion_management' => 'students',
            'departments'          => 'core_setup',
            'manage_classes'       => 'core_setup',
            'subjects'             => 'core_setup',
            'timetable'            => 'core_setup',
            'timetable_manage'     => 'core_setup',
            'communication_logs'   => 'announcements',
            'email_center'         => 'announcements',
            'email_administration' => 'announcements',
            'sms_monitoring'       => 'announcements',
            'library_books'        => 'library',
            'library_transactions' => 'library',
            'library_analytics'    => 'library',
            'library_audit'        => 'library',
            'student_library'      => 'library',
            'staff_library'        => 'library',
            'roll_number_settings' => 'core_setup',
            'dashboard_examinations' => 'exam_results',
            'exam_students' => 'exam_results',
            'exam_students_manage' => 'exam_results',
            'sbte_correction_request' => 'exam_results',
            'sbte_correction_review' => 'exam_results',
            'admit_cards' => 'exam_results',
            'admit_card_builder' => 'exam_results',
            'exam_institution_wide' => 'exam_results',
            'academic_policy_view' => 'exam_results',
            'academic_policy_edit' => 'exam_results',
            'academic_policy_assign' => 'exam_results',
            'academic_policy_activate' => 'exam_results',
            'exam_cycle_manage' => 'exam_results',
            'exam_roster_review' => 'exam_results',
            'exam_eligibility' => 'exam_results',
            'exam_marks_enter' => 'exam_results',
            'exam_permit_issue' => 'exam_results',
            'exam_publish' => 'exam_results',
            'exam_policy_convert' => 'exam_results',
            'exam_audit_view' => 'exam_results',
            'exam_export' => 'exam_results',
            'exam_amend' => 'exam_results',
            'exam_enrollment_approve' => 'exam_results',
            'exam_hold_manage' => 'exam_results',
            'exam_exception_approve' => 'exam_results',
            'exam_marks_verify' => 'exam_results',
            'academic_policy_approve' => 'exam_results',
        ];
    }

    /**
     * Get all allowed module and sub-module slugs for whitelist validation
     */
    public static function getAllowedModuleSlugs(): array {
        return [
            'students', 'attendance', 'performance', 'finance', 'academics', 'registration', 
            'id_cards', 'qr_generator', 'announcements', 'core_setup', 'timetable',
            'homework', 'quizzes', 'online_classes', 'registration_form', 
            'registration_records', 'id_card_builder', 'roll_number_settings', 'departments',
            'manage_classes', 'subjects', 'sms_pro', 'staff_management', 
            'module_management', 'audit_logs', 'institution_profile', 'communication_logs',
            'email_center', 'sms_monitoring', 'fee_invoices', 'exam_results',
            'library', 'library_analytics', 'library_books', 'library_transactions', 'library_audit', 'student_library', 'staff_library'
        ];
    }

    /**
     * Parse and return enabled modules array from institution record
     */
    public static function getEnabledModules(array $institution): array {
        $configured = trim((string)($institution['enabled_modules'] ?? ''));
        if ($configured === '') {
            return array_keys(self::getModuleCatalog());
        }

        $enabled = explode(',', $configured);
        return array_values(array_filter(array_map('trim', $enabled)));
    }

    /**
     * Whitelist, resolve dependencies, and persist updated enabled modules for an institution
     */
    public function updateEnabledModules(int $institutionId, string $modulesStr, string $userEmail): array {
        $modulesList = array_filter(array_unique(explode(',', trim($modulesStr))));
        $allowed = self::getAllowedModuleSlugs();

        // 1. Whitelist validation
        $validated = array_values(array_intersect($modulesList, $allowed));

        // 2. Enforce parent dependencies (sub-modules automatically activate their parent)
        $parentMap = self::getParentModuleMap();
        foreach ($validated as $mod) {
            if (isset($parentMap[$mod])) {
                $parent = $parentMap[$mod];
                if (!in_array($parent, $validated, true)) {
                    $validated[] = $parent;
                }
            }
        }

        if (in_array('sms_pro', $validated, true)) {
            $stmt = $this->conn->prepare("SELECT has_pro_sms_addon FROM institutions WHERE id = ? LIMIT 1");
            $stmt->bind_param("i", $institutionId);
            $stmt->execute();
            $hasSmsEntitlement = !empty($stmt->get_result()->fetch_assoc()['has_pro_sms_addon']);
            $stmt->close();
            if (!$hasSmsEntitlement) {
                $validated = array_values(array_diff($validated, ['sms_pro']));
            }
        }

        if (!$validated) {
            return ['success' => false, 'message' => 'Select at least one available institution module.'];
        }

        // 3. Core Anti-Lockout Invariant: 'students' is ALWAYS enabled
        if (!in_array('students', $validated, true)) {
            $validated[] = 'students';
        }

        $finalModulesStr = implode(',', array_unique($validated));

        try {
            $stmt = $this->conn->prepare("UPDATE institutions SET enabled_modules = ? WHERE id = ?");
            if (!$stmt) {
                return ['success' => false, 'message' => 'Module configuration preparation error: ' . $this->conn->error];
            }

            $stmt->bind_param("si", $finalModulesStr, $institutionId);
            if ($stmt->execute()) {
                $stmt->close();

                // Clear session cache to force immediate reload across all pages
                if (isset($_SESSION['institution_cache'])) {
                    unset($_SESSION['institution_cache']);
                }

                // Standardized Audit Log
                logAdminAction($this->conn, $institutionId, $userEmail, "MODULE_CONFIG_UPDATE", "Global module configuration updated to: [" . $finalModulesStr . "]");

                return [
                    'success' => true,
                    'message' => 'Module configuration synchronized.',
                    'modules' => $finalModulesStr
                ];
            }

            $err = $stmt->error;
            $stmt->close();
            return ['success' => false, 'message' => 'Failed to persist module state: ' . $err];
        } catch (Throwable $e) {
            error_log("ModuleService update error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An internal server error occurred while saving configuration.'];
        }
    }

    /**
     * Remove an addon package, clean files, and reset institution DB flag
     */
    public function removeAddon(int $institutionId, string $addonSlug, string $userEmail): array {
        if ($addonSlug !== 'sms_pro') {
            return ['success' => false, 'message' => 'Invalid addon specified.'];
        }

        $stmt = $this->conn->prepare("SELECT enabled_modules FROM institutions WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Could not read the add-on state.'];
        }
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $institution = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$institution) {
            return ['success' => false, 'message' => 'Institution not found.'];
        }

        $enabled = array_values(array_diff(self::getEnabledModules($institution), ['sms_pro']));
        $enabledModules = implode(',', $enabled);

        $stmt = $this->conn->prepare("UPDATE institutions SET has_pro_sms_addon = 0, enabled_modules = ? WHERE id = ?");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Could not prepare add-on removal.'];
        }
        $stmt->bind_param("si", $enabledModules, $institutionId);
        if (!$stmt->execute()) {
            $stmt->close();
            return ['success' => false, 'message' => 'Could not remove the add-on.'];
        }
        $stmt->close();

        $addonPath = realpath(__DIR__ . '/../student_management/addons/sms_pro');
        if ($addonPath && is_dir($addonPath)) {
            self::recursiveRemoveDir($addonPath);
        }

        unset($_SESSION['institution_cache'], $_SESSION['institution_cache_time']);
        logAdminAction($this->conn, $institutionId, $userEmail, "ADDON_REMOVE", "Removed Pro SMS Addon entitlement and activation state.");

        return ['success' => true, 'message' => 'Addon removed and flag reset successfully.'];
    }

    /**
     * Install an uploaded addon package archive (.zip)
     * Performs size/extension checks, ZipArchive bomb and file count protection,
     * safe entry name validation (path traversal / dangerous extension checks),
     * HMAC signature verification via ADDON_SIGNING_SECRET, malware sanitization,
     * recursive file extraction, database flag activation, and audit logging.
     */
    public function installAddon(int $institutionId, array $file, string $userEmail): array {
        if (empty($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'No file uploaded or upload error.', 'code' => 400];
        }

        require_once(__DIR__ . '/security.php');
        $validation = validateUploadedFile($file, ['archive'], 10 * 1024 * 1024);
        if (!$validation['valid']) {
            return ['success' => false, 'message' => $validation['error'], 'code' => 400];
        }

        $tempPath = $file['tmp_name'] ?? '';

        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'message' => 'Addon installation requires the PHP Zip extension.', 'code' => 500];
        }

        $addonsDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'student_management' . DIRECTORY_SEPARATOR . 'addons';
        if (!is_dir($addonsDir)) {
            @mkdir($addonsDir, 0777, true);
        }

        $extractTemp = $addonsDir . DIRECTORY_SEPARATOR . 'tmp_' . uniqid('', true);
        if (!@mkdir($extractTemp, 0777, true)) {
            return ['success' => false, 'message' => 'Failed to initialize temporary extraction workspace.', 'code' => 500];
        }

        $zip = new ZipArchive();
        if ($zip->open($tempPath) !== true) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Invalid or Corrupted Addon File.', 'code' => 400];
        }

        if ($zip->numFiles > 200) {
            $zip->close();
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Security Error: Too many entries in addon package (max 200 files allowed).', 'code' => 400];
        }

        $totalDecompressedBytes = 0;
        $maxDecompressedBytes = 50 * 1024 * 1024; // 50MB

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat && isset($stat['size'])) {
                $totalDecompressedBytes += $stat['size'];
                if ($totalDecompressedBytes > $maxDecompressedBytes) {
                    $zip->close();
                    self::recursiveRemoveDir($extractTemp);
                    return ['success' => false, 'message' => 'Security Error: Addon package decompressed volume exceeds 50MB limit.', 'code' => 400];
                }
            }

            $filename = $zip->getNameIndex($i);
            if (!self::isSafeAddonEntry($filename)) {
                $zip->close();
                self::recursiveRemoveDir($extractTemp);
                return ['success' => false, 'message' => 'Security Error: Unsafe addon archive entry.', 'code' => 400];
            }
        }

        if (!self::extractAddonZipSafely($zip, $extractTemp)) {
            $zip->close();
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Failed to extract addon package.', 'code' => 500];
        }

        $zip->close();

        // Digital Signature Verification
        $manifestPath = $extractTemp . DIRECTORY_SEPARATOR . 'scholaraims_addon.json';
        if (!file_exists($manifestPath)) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.', 'code' => 400];
        }

        $manifestRaw = @file_get_contents($manifestPath);
        $manifest = json_decode($manifestRaw ?: '', true);
        if (!is_array($manifest)) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.', 'code' => 400];
        }

        $moduleName = $manifest['module'] ?? '';
        $instId = $manifest['institution_id'] ?? 0;
        $providedSig = $manifest['signature'] ?? '';

        if ($moduleName !== 'sms_pro') {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Unsupported add-on package.', 'code' => 400];
        }

        $addonSigningSecret = getenv('ADDON_SIGNING_SECRET') ?: ($_ENV['ADDON_SIGNING_SECRET'] ?? '');
        if ($addonSigningSecret === '' || strlen($addonSigningSecret) < 32) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Addon signing secret is not configured.', 'code' => 500];
        }

        $expectedSig = hash_hmac('sha256', $moduleName . '|' . $instId, $addonSigningSecret);
        if (!hash_equals($expectedSig, $providedSig)) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.', 'code' => 403];
        }

        if ($instId !== 0 && (int)$instId !== (int)$institutionId) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.', 'code' => 403];
        }

        $entries = array_values(array_diff(scandir($extractTemp) ?: [], ['.', '..', 'scholaraims_addon.json']));
        if ($entries !== []) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'SMS entitlement packages may only contain the signed manifest.', 'code' => 400];
        }
        self::recursiveRemoveDir($extractTemp);

        $stmt = $this->conn->prepare("SELECT enabled_modules FROM institutions WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Could not read the module state.', 'code' => 500];
        }
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $institution = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$institution) {
            return ['success' => false, 'message' => 'Institution not found.', 'code' => 404];
        }

        $enabled = self::getEnabledModules($institution);
        $enabled[] = 'sms_pro';
        $enabledModules = implode(',', array_unique($enabled));
        $stmt = $this->conn->prepare("UPDATE institutions SET has_pro_sms_addon = 1, enabled_modules = ? WHERE id = ?");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Could not prepare add-on activation.', 'code' => 500];
        }
        $stmt->bind_param("si", $enabledModules, $institutionId);
        if (!$stmt->execute()) {
            $stmt->close();
            return ['success' => false, 'message' => 'Could not activate the add-on.', 'code' => 500];
        }
        $stmt->close();

        unset($_SESSION['institution_cache'], $_SESSION['institution_cache_time']);
        logAdminAction($this->conn, $institutionId, $userEmail, "ADDON_INSTALL", "Verified and activated Pro SMS Addon entitlement.");

        return ['success' => true, 'message' => 'Pro SMS Gateway Addon verified and activated.', 'code' => 200];
    }

    /**
     * Check if an archive entry path is safe from directory traversal and executable payloads
     */
    public static function isSafeAddonEntry(string $filename): bool {
        if ($filename === '' || strpos($filename, "\0") !== false) return false;
        $normalized = str_replace('\\', '/', $filename);
        if ($normalized[0] === '/' || preg_match('/^[a-zA-Z]:\//', $normalized)) return false;
        $parts = array_filter(explode('/', $normalized), 'strlen');
        foreach ($parts as $part) {
            if ($part === '..' || $part === '.') return false;
        }
        $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
        return !in_array($ext, ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1', 'js'], true);
    }

    private static function extractAddonZipSafely(ZipArchive $zip, string $extractTemp): bool {
        $base = realpath($extractTemp);
        if ($base === false) return false;
        $base = rtrim($base, DIRECTORY_SEPARATOR . '/\\') . DIRECTORY_SEPARATOR;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            if (!is_string($entry) || !self::isSafeAddonEntry($entry)) return false;

            $normalized = str_replace('\\', '/', $entry);
            $relative = str_replace('/', DIRECTORY_SEPARATOR, $normalized);
            $destination = $extractTemp . DIRECTORY_SEPARATOR . $relative;

            if (str_ends_with($normalized, '/')) {
                if (!is_dir($destination) && !@mkdir($destination, 0777, true)) return false;
                $realDir = realpath($destination);
                if ($realDir === false || strpos(rtrim($realDir, DIRECTORY_SEPARATOR . '/\\') . DIRECTORY_SEPARATOR, $base) !== 0) return false;
                continue;
            }

            $parent = dirname($destination);
            if (!is_dir($parent) && !@mkdir($parent, 0777, true)) return false;
            $realParent = realpath($parent);
            if ($realParent === false || strpos(rtrim($realParent, DIRECTORY_SEPARATOR . '/\\') . DIRECTORY_SEPARATOR, $base) !== 0) return false;

            $input = $zip->getStream($entry);
            if ($input === false) return false;
            $output = @fopen($destination, 'wb');
            if ($output === false) {
                fclose($input);
                return false;
            }
            $ok = stream_copy_to_stream($input, $output) !== false;
            fclose($input);
            fclose($output);
            if (!$ok) return false;
        }

        return true;
    }

    /**
     * Recursively purge executable/dangerous file extensions from extracted directory
     */
    private static function sanitizeAddonDirectory(string $dir): void {
        if (!is_dir($dir)) return;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        $disallowed = ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1', 'js'];
        foreach ($files as $file) {
            if (!$file->isDir()) {
                $ext = strtolower($file->getExtension());
                if (in_array($ext, $disallowed, true)) {
                    @unlink($file->getRealPath());
                }
            }
        }
    }

    /**
     * Recursively copy files and directories from source to destination
     */
    private static function recursiveCopy(string $source, string $dest): void {
        if (is_dir($source)) {
            if (!is_dir($dest)) {
                @mkdir($dest, 0777, true);
            }
            $dir = opendir($source);
            if ($dir !== false) {
                while (($file = readdir($dir)) !== false) {
                    if ($file !== '.' && $file !== '..') {
                        self::recursiveCopy($source . DIRECTORY_SEPARATOR . $file, $dest . DIRECTORY_SEPARATOR . $file);
                    }
                }
                closedir($dir);
            }
        } elseif (file_exists($source)) {
            @copy($source, $dest);
        }
    }

    /**
     * Secure recursive directory deletion
     */
    private static function recursiveRemoveDir(string $dir): void {
        if (!is_dir($dir)) return;

        $realDir = realpath($dir);
        $objects = scandir($dir);
        if ($objects === false) return;

        foreach ($objects as $object) {
            if ($object === '.' || $object === '..') continue;

            $target = $dir . DIRECTORY_SEPARATOR . $object;
            if (is_dir($target) && !is_link($target)) {
                self::recursiveRemoveDir($target);
            } else {
                $realTarget = realpath($target);
                if ($realDir && $realTarget && strpos($realTarget, $realDir) === 0 && file_exists($realTarget)) {
                    @unlink($realTarget);
                }
            }
        }
        @rmdir($dir);
    }
}
