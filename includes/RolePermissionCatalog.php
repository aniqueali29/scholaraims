<?php

final class RolePermissionCatalog {
    // These grants supplement the controller's page, tenant and record checks.
    public const LEGACY_ALIASES = [
        'audit_authentication' => 'audit_login_history',
        'audit_sensitive_data' => 'audit_sensitive',
        'audit_privacy_export' => 'audit_dpa_export',
        'audit_privacy_redact' => 'audit_dpa_redact',
    ];

    public static function canonicalGrants(array $permissions): array {
        return array_values(array_unique(array_map(
            static fn($key) => self::LEGACY_ALIASES[trim((string)$key)] ?? trim((string)$key),
            $permissions
        )));
    }

    public const ACTION_LABELS = [
        'scanner_institution_wide' => 'Institution-wide gate scanner scope',
        'student_identity_edit' => 'Edit student identity',
        'student_photo_edit' => 'Update student photos',
        'sbte_forward' => 'Forward board registrations',
        'roll_correction' => 'Correct roll numbers with lifecycle access',
        'paid_concession_correct' => 'Correct paid concessions with lifecycle and invoice access',
        'staff_create' => 'Create staff accounts',
        'staff_edit' => 'Edit staff profiles',
        'staff_access' => 'Assign staff roles and permissions',
        'staff_status_manage' => 'Change status, block or lock staff',
        'staff_reset' => 'Reset staff credentials',
        'staff_delete' => 'Delete staff accounts',
        'payroll_config' => 'Configure salary and payroll',
        'payroll_statutory' => 'Manage statutory policies',
        'payroll_adjust' => 'Adjust monthly pay',
        'payroll_loans' => 'Manage loans and cancellations',
        'payroll_recover' => 'Record loan recoveries',
        'payroll_run' => 'Generate payroll',
        'payroll_finalize' => 'Finalize payroll',
        'payroll_letters' => 'Manage bank letters',
        'payroll_advances' => 'Issue expense advances',
        'payroll_settle' => 'Settle expense advances',
        'payroll_print' => 'Print individual and batch payslips',
        'payroll_export' => 'Export or print payroll reports, certificates and bank letters',
        'email_worker' => 'Request queue processing',
        'email_retry' => 'Retry one message',
        'email_bulk_retry' => 'Retry failed messages in bulk',
        'email_cancel' => 'Cancel queued email',
        'class_schedule' => 'Schedule online classes',
        'class_cancel' => 'Cancel online classes',
        'class_catalog' => 'Maintain classes and sections',
        'subject_catalog_manage' => 'Maintain subjects',
        'homework_grade' => 'Grade assignment submissions',
        'homework_bulk_grade' => 'Grade assignments in bulk',
        'quiz_attempt_delete' => 'Remove quiz attempts',
        'vendor_manage' => 'Maintain vendors',
        'vendor_remove' => 'Remove vendors',
        'expense_write' => 'Create and update expenses',
        'expense_remove' => 'Remove expenses',
        'expense_post' => 'Post expense vouchers',
        'daybook_config' => 'Maintain accounts and voucher types',
        'daybook_post' => 'Post journals',
        'bank_reverse' => 'Reverse bank statement postings',
        'registration_design' => 'Edit form steps and fields',
        'registration_open' => 'Open or close registration',
        'registration_payment' => 'Configure registration payments',
        'registration_reset' => 'Reset registration form',
        'library_maintain' => 'Maintain catalog and reservations',
        'library_bulk' => 'Bulk changes and imports',
        'library_circulate' => 'Issue, return and renew',
        'library_damage' => 'Record loss or damage',
        'announcement_write' => 'Publish announcements and send messages',
        'announcement_remove' => 'Remove announcements',
    ];

    public const MODULES = self::ACTION_LABELS + [
        'students'               => 'Students - academic directory',
        'attendance'             => 'Subject Attendance',
        'attendance_records'     => 'Subject Attendance Records',
        'attendance_scanning'    => 'Card Scanning Attendance',
        'attendance_scan_records'=> 'Daily Attendance Records (Scan)',
        'attendance_qr_override' => 'Override QR Attendance Timetable',
        'student_exit_authorizations_view' => 'Student Exit Authorizations - View',
        'student_exit_authorizations_create' => 'Student Exit Authorizations - Create',
        'student_exit_authorizations_revoke' => 'Student Exit Authorizations - Revoke',
        'student_exit_authorizations_recurring' => 'Student Exit Authorizations - Recurring',
        'edit_past_attendance'   => 'Edit Past Attendance (Action)',
        'performance'            => 'Performance',
        'grading'                => 'Assessment Setup',
        'homework'               => 'Assignments',
        'online_classes'         => 'Online Classes',
        'quizzes'                => 'Quizzes',
        'registration_form'      => 'Online Admission Form',
        'registration_records'   => 'Admission Records',
        'admission_students'     => 'Students - admission roster',
        'admission_intake'       => 'Admission Intake',
        'issue_admission_form_voucher' => 'Issue Admission Form Voucher (Action)',
        'delete_admission_form_voucher' => 'Delete Admission Form Voucher (Action)',
        'admission_collect_fees' => 'Admission - Collect Fees',
        'admission_reports'      => 'Admission Reports',
        'admission_locations'    => 'Admission Locations',
        'admit_card_builder'     => 'Admit Card Builder',
        'id_card_builder'        => 'Student ID Cards',
        'qr_generator'           => 'Bulk QR Generator',
        'library'                => 'Library - catalog and circulation pages',
        'library_analytics'      => 'Library Dashboard',
        'library_books'          => 'Library Book Inventory',
        'library_transactions'   => 'Library Transactions',
        'library_audit'          => 'Library Stock & Shelf Audits',
        'staff_library'          => 'My Library Portal',
        'finance'                => 'Finance - dashboard, reports, expenses and daybook access',
        'fee_management'         => 'Fee Management',
        'expense_management'     => 'Expense Management',
        'fee_invoices'           => 'Fee Invoices and finance dashboard',
        'fee_invoice_view'       => 'Fee Invoices - View',
        'student_payment_lifecycle_view' => 'Student Payment Lifecycle - View',
        'student_fee_structure_view' => 'Student Fee Structure - View',
        'student_fee_structure_manage' => 'Student Fee Structure - Manage Packages',
        'student_fee_concession_request' => 'Student Fee Structure - Request Concessions',
        'fee_invoice_issue'      => 'Fee Invoices - Issue',
        'fee_payment_collect'    => 'Fee Invoices - Collect Payments',
        'emergency_receipts'     => 'Emergency Receipt Book - View',
        'emergency_receipt_issue'=> 'Emergency Receipt Book - Issue Batches',
        'emergency_receipt_reconcile' => 'Emergency Receipt Book - Reconcile Cash',
        'fee_collection_source_correct' => 'Fee Invoices - Correct Collection Sources',
        'fee_payment_reverse'    => 'Fee Invoices - Reverse Payments',
        'fee_payment_date_adjust'=> 'Fee Invoices - Correct Received Dates',
        'admission_form_payment_date_adjust' => 'Admission Forms - Correct Payment Received Date',
        'fee_invoice_discount'   => 'Fee Invoices - Apply Discounts',
        'fee_invoice_adjust'     => 'Fee Invoices - Adjust Schedules',
        'fee_invoice_delete'     => 'Fee Invoices - Delete',
        'fee_plan_configure'     => 'Fee Plans - Configure',
        'fee_invoice_notify'     => 'Fee Invoices - Send Notifications',
        'fee_invoice_export'     => 'Fee Invoices - Export',
        'bank_reconciliation_view' => 'Bank Reconciliation - View',
        'bank_reconciliation_upload' => 'Bank Reconciliation - Upload Statements',
        'bank_reconciliation_approve' => 'Bank Reconciliation - Approve Statements',
        'bank_reconciliation_post' => 'Bank Reconciliation - Post Payments',
        'bank_reconciliation_reject' => 'Bank Reconciliation - Reject Bank Credits',
        'bank_reconciliation_export' => 'Bank Reconciliation - Export Exceptions',
        'approve_fee_exemption'  => 'Approve Fee Concessions (Action)',
        'fee_reports'            => 'Fee Reports',
        'fee_report_export'      => 'Fee Reports - Export',
        'accounting_daybook'     => 'Accounting Daybook',
        'finance_settings'       => 'Finance Settings',
        'finance_help'           => 'Finance Help',
        'payroll'                => 'Payroll & EOBI',
        'departments'            => 'Departments',
        'manage_classes'         => 'Manage Classes',
        'subjects'               => 'Subjects',
        'timetable'              => 'Timetable',
        'timetable_manage'       => 'Manage Timetable (Action)',
        'announcements'          => 'Announcements',
        'communication_logs'     => 'Communication Logs',
        'institution_profile'    => 'Institution Profile',
        'email_administration'   => 'Email Administration',
        'staff_management'       => 'Staff Management',
        'role_management'        => 'Roles & Permissions Management',
        'module_management'      => 'Module Configuration',
        'audit_logs'             => 'Audit Logs',
        'audit_admin_activity'   => 'Audit - Admin Activity',
        'audit_staff_activity'   => 'Audit - Staff & User Activity',
        'audit_student_activity' => 'Audit - Student Activity',
        'audit_login_history'    => 'Audit - Login History',
        'audit_authentication'   => 'Audit - Login History (Legacy)',
        'audit_sensitive'        => 'Audit - Reveal Sensitive Identifiers',
        'audit_sensitive_data'   => 'Audit - Reveal Sensitive Identifiers (Legacy)',
        'audit_export'           => 'Audit - Export Evidence',
        'audit_dpa_export'       => 'Audit - DPA Subject Access Export',
        'audit_dpa_redact'       => 'Audit - DPA Subject Erasure & Redaction',
        'audit_system_events'    => 'Audit - Platform & System Events',
        'security_sessions_view' => 'Security Center - View Login Sessions',
        'security_sessions_revoke' => 'Security Center - Revoke Login Sessions',
        'security_alerts_view'   => 'Security Center - View Security Alerts',
        'security_alerts_manage' => 'Security Center - Manage Security Alerts',
        'sms_monitoring'         => 'SMS Monitoring Console',
        'student_credentials'    => 'Student Credentials & Passwords',
        'student_permanent_delete' => 'Permanently Remove Students (OTP Protected)',
        'promotion_management'   => 'Promotion Management',
        'roll_number_settings'   => 'Roll Number & Shift',
        'exam_students'          => 'Student Registration - view roster',
        'sbte_correction_request' => 'SBTE dispatch corrections - Request (requires student registration write access)',
        'sbte_correction_review'  => 'SBTE dispatch corrections - Approve or reject (requires registration read access)',
        'exam_students_manage'   => 'Student Registration - edit forms (requires roster access)',
        'exam_results'           => 'Exam impact analysis and pilots',
        'exam_institution_wide' => 'Institution-wide Academic Access (Examinations only)',
        'academic_policy_view' => 'View examination policy versions',
        'academic_policy_edit' => 'Draft and submit examination policies',
        'academic_policy_assign' => 'Manage examination policy assignments',
        'academic_policy_activate' => 'Review and stop examination policy pilots',
        'exam_cycle_manage' => 'Manage exam cycles, paper rosters and scheduling',
        'exam_roster_review' => 'Review and freeze exam paper rosters',
        'exam_eligibility' => 'Assess and record examination eligibility',
        'exam_marks_enter' => 'Enter and submit examination marks',
        'exam_permit_issue' => 'Manage enrolled student examination permits',
        'exam_publish' => 'Prepare and approve examination publications',
        'exam_policy_convert' => 'Review and convert legacy examination policies to drafts',
        'exam_audit_view' => 'Inspect published examination gazettes and revisions',
        'exam_export' => 'Export published examination gazettes',
        'exam_amend' => 'Submit examination corrections for review',
        'exam_enrollment_approve' => 'Approve or reject post-correction enrollment decisions',
        'exam_hold_manage' => 'Place and release examination result holds',
        'exam_exception_approve' => 'Review and revoke exam entry exceptions',
        'exam_marks_verify' => 'Verify or return examination marks',
        'academic_policy_approve' => 'Review examination policies',
        'override_seat_capacity' => 'Override Program Seat Capacity (Action)',
        'admission_lifecycle'    => 'Manage Admission Lifecycle',
        'admission_installment_terms' => 'Admission Fees - Set Installment Terms',
        'view_lifecycle_history' => 'View Admission Lifecycle History (Action)',
        'freeze_admission'       => 'Freeze Admission (Action)',
        'resume_admission'       => 'Resume Admission (Action)',
        'cancel_admission'       => 'Cancel Admission (Action)',
        'dropout_student'        => 'Mark Student Dropout (Action)',
        'readmit_student'        => 'Readmit Student (Action)',
        'transfer_student'       => 'Transfer Student (Action)',
        'issue_refund'           => 'Issue Admission Refund (Action)',
        'dashboard_executive'    => 'Executive Dashboard',
        'dashboard_faculty'      => 'Faculty Dashboard',
        'dashboard_finance'      => 'Finance Dashboard',
        'dashboard_admissions'   => 'Admissions Dashboard',
        'dashboard_examinations' => 'Examination Dashboard',
    ];

    public const CATEGORIES = [
        'Scanner scope' => [
            'scanner_institution_wide',
        ],
        'Student actions' => [
            'student_identity_edit',
            'student_photo_edit',
            'sbte_forward',
            'roll_correction',
            'paid_concession_correct',
        ],
        'Staff directory permissions' => [
            'staff_create',
            'staff_edit',
            'staff_access',
            'staff_status_manage',
            'staff_reset',
            'staff_delete',
        ],
        'Payroll permissions' => [
            'payroll_config',
            'payroll_statutory',
            'payroll_adjust',
            'payroll_loans',
            'payroll_recover',
            'payroll_run',
            'payroll_finalize',
            'payroll_letters',
            'payroll_advances',
            'payroll_settle',
            'payroll_print',
            'payroll_export',
        ],
        'Email operations permissions' => [
            'email_worker',
            'email_retry',
            'email_bulk_retry',
            'email_cancel',
        ],
        'Teaching permissions' => [
            'class_schedule',
            'class_cancel',
            'class_catalog',
            'subject_catalog_manage',
            'homework_grade',
            'homework_bulk_grade',
            'quiz_attempt_delete',
        ],
        'Finance actions' => [
            'vendor_manage',
            'vendor_remove',
            'expense_write',
            'expense_remove',
            'expense_post',
            'daybook_config',
            'daybook_post',
            'bank_reverse',
        ],
        'Registration builder permissions' => [
            'registration_design',
            'registration_open',
            'registration_payment',
            'registration_reset',
        ],
        'Library actions' => [
            'library_maintain',
            'library_bulk',
            'library_circulate',
            'library_damage',
        ],
        'Announcement actions' => [
            'announcement_write',
            'announcement_remove',
        ],

        'Academic & Learning' => [
            'students', 'performance', 'grading', 'homework', 'online_classes', 'quizzes',
        ],
        'Attendance' => [
            'attendance', 'attendance_records', 'attendance_scanning', 'attendance_scan_records',
            'attendance_qr_override',
            'student_exit_authorizations_view', 'student_exit_authorizations_create',
            'student_exit_authorizations_revoke', 'student_exit_authorizations_recurring',
            'edit_past_attendance',
        ],
        'Admissions & Lifecycle' => [
            'registration_form', 'registration_records', 'admission_students', 'admission_intake', 'issue_admission_form_voucher', 'delete_admission_form_voucher', 'admission_collect_fees',
            'admission_reports', 'admission_locations', 'admission_lifecycle', 'admission_installment_terms', 'view_lifecycle_history',
            'override_seat_capacity', 'freeze_admission', 'resume_admission', 'cancel_admission',
            'dropout_student', 'readmit_student', 'transfer_student', 'issue_refund',
        ],
        'Registration & Examinations' => [
            'exam_institution_wide', 'academic_policy_view', 'academic_policy_edit', 'academic_policy_approve', 'academic_policy_assign',
            'academic_policy_activate',
            'exam_cycle_manage', 'exam_roster_review',
            'exam_eligibility',
            'exam_marks_enter',
            'exam_permit_issue',
            'exam_publish',
            'exam_policy_convert',
            'exam_audit_view', 'exam_export',
            'exam_amend',
            'exam_enrollment_approve',
            'exam_hold_manage',
            'exam_exception_approve',
            'exam_marks_verify',
            'exam_students', 'exam_students_manage', 'sbte_correction_request', 'sbte_correction_review', 'admit_card_builder', 'exam_results',
        ],
        'Library' => [
            'library', 'library_analytics', 'library_books', 'library_transactions', 'library_audit',
            'staff_library',
        ],
        'Finance & Payroll' => [
            'finance', 'fee_management', 'expense_management', 'fee_invoices', 'fee_reports', 'fee_report_export',
            'fee_invoice_view', 'student_payment_lifecycle_view', 'student_fee_structure_view', 'student_fee_structure_manage', 'student_fee_concession_request', 'fee_invoice_issue', 'fee_payment_collect', 'fee_payment_reverse', 'fee_payment_date_adjust',
            'emergency_receipts', 'emergency_receipt_issue', 'emergency_receipt_reconcile', 'fee_collection_source_correct',
            'admission_form_payment_date_adjust',
            'fee_invoice_discount', 'fee_invoice_adjust', 'fee_invoice_delete', 'fee_plan_configure',
            'fee_invoice_notify', 'fee_invoice_export',
            'bank_reconciliation_view', 'bank_reconciliation_upload', 'bank_reconciliation_approve', 'bank_reconciliation_post', 'bank_reconciliation_reject', 'bank_reconciliation_export',
            'approve_fee_exemption', 'accounting_daybook', 'finance_settings', 'finance_help', 'payroll',
        ],
        'Academic Setup' => [
            'id_card_builder', 'qr_generator',
            'departments', 'manage_classes', 'subjects', 'timetable', 'timetable_manage', 'roll_number_settings', 'promotion_management',
        ],
        'Communication' => [
            'announcements', 'communication_logs', 'email_administration', 'sms_monitoring',
        ],
        'Administration & Security' => [
            'institution_profile', 'staff_management', 'role_management', 'module_management', 'audit_logs',
            'audit_admin_activity', 'audit_staff_activity', 'audit_student_activity',
            'audit_login_history', 'audit_authentication', 'audit_sensitive', 'audit_sensitive_data',
            'audit_export', 'audit_dpa_export', 'audit_dpa_redact',
            'audit_system_events', 'security_sessions_view', 'security_sessions_revoke',
            'security_alerts_view', 'security_alerts_manage', 'student_credentials', 'student_permanent_delete',
        ],
        'Dashboards' => [
            'dashboard_executive', 'dashboard_faculty', 'dashboard_finance', 'dashboard_admissions', 'dashboard_examinations',
        ],
    ];

    public const ACTION_GATES = [
        'announcements' => [
            'add_announcement' => 'announcement_write',
            'delete_announcement' => 'announcement_remove',
        ],
        'daybook' => [
            'save_account' => 'daybook_config',
            'save_voucher_type' => 'daybook_config',
            'save_account_mapping' => 'daybook_config',
            'post_voucher' => 'daybook_post',
        ],
        'email_center' => [
            'process_queue' => 'email_worker',
            'retry' => 'email_retry',
            'retry_log' => 'email_retry',
            'retry_failed' => 'email_bulk_retry',
            'cancel' => 'email_cancel',
        ],
        'expense_management' => [
            'save_vendor' => 'vendor_manage',
            'delete_vendor' => 'vendor_remove',
            'add_expense' => 'expense_write',
            'update_status' => 'expense_write',
            'delete_expense' => 'expense_remove',
            'post_voucher' => 'expense_post',
        ],
        'homework_review' => [
            'update_homework_submission' => 'homework_grade',
            'bulk_update_submissions' => 'homework_bulk_grade',
        ],
        'library_books' => [
            'add_book' => 'library_maintain',
            'edit_book' => 'library_maintain',
            'delete_book' => 'library_maintain',
            'cancel_reservation' => 'library_maintain',
            'bulk_category' => 'library_bulk',
            'bulk_rack' => 'library_bulk',
            'bulk_stock_adjust' => 'library_bulk',
            'bulk_delete_books' => 'library_bulk',
            'validate_import_csv' => 'library_bulk',
            'confirm_import_csv' => 'library_bulk',
        ],
        'library_bulk_action' => [
            'delete' => 'library_bulk',
            'mark_returned' => ['library_bulk', 'library_circulate'],
        ],
        'library_transactions' => [
            'issue_book' => 'library_circulate',
            'return_book' => 'library_circulate',
            'renew_book' => 'library_circulate',
            'quick_desk_issue' => 'library_circulate',
            'quick_desk_return' => 'library_circulate',
            'mark_lost' => 'library_damage',
            'report_damage' => 'library_damage',
        ],
        'manage_classes' => [
            'rename_class' => 'class_catalog',
            'create_class_section' => 'class_catalog',
            'remove_class_setup' => 'class_catalog',
            'remove_class_section_setup' => 'class_catalog',
            'rename_section' => 'class_catalog',
            'assign_student_sections' => 'class_catalog',
        ],
        'online_classes' => [
            'add_online_class' => 'class_schedule',
            'delete_online_class' => 'class_cancel',
        ],
        'finance_settings' => [
            'save_payroll_settings' => 'payroll_config',
            'save_eobi_slab' => 'payroll_statutory',
            'save_income_tax_policy' => 'payroll_statutory',
            'save_income_tax_slab' => 'payroll_statutory',
            'save_sessi_policy' => 'payroll_statutory',
        ],
        'payroll_ajax' => [
            'configure_staff_salary' => 'payroll_config',
            'save_payroll_settings' => 'payroll_config',
            'save_eobi_slab' => 'payroll_statutory',
            'save_income_tax_policy' => 'payroll_statutory',
            'save_income_tax_slab' => 'payroll_statutory',
            'save_sessi_policy' => 'payroll_statutory',
            'save_pf_policy' => 'payroll_statutory',
            'save_month_adjustment' => 'payroll_adjust',
            'delete_month_adjustment' => 'payroll_adjust',
            'save_staff_loan' => 'payroll_loans',
            'update_staff_loan_status' => 'payroll_loans',
            'record_staff_loan_recovery' => 'payroll_recover',
            'generate_payroll' => 'payroll_run',
            'finalize_payroll' => 'payroll_finalize',
            'save_bank_letter' => 'payroll_letters',
            'delete_bank_letter' => 'payroll_letters',
            'save_expense_advance' => 'payroll_advances',
            'settle_expense_advance' => 'payroll_settle',
        ],
        'quiz_results' => [
            'delete_attempts' => 'quiz_attempt_delete',
        ],
        'registration_builder' => [
            'add_step' => 'registration_design',
            'rename_step' => 'registration_design',
            'delete_step' => 'registration_design',
            'reorder_steps' => 'registration_design',
            'add_field' => 'registration_design',
            'update_field' => 'registration_design',
            'delete_field' => 'registration_design',
            'reorder_fields' => 'registration_design',
            'toggle_session' => 'registration_open',
            'toggle_global_registration' => 'registration_open',
            'save_payment_settings' => 'registration_payment',
            'reset_to_default' => 'registration_reset',
        ],
        'settings/save_staff' => [
            'create_staff' => ['staff_create', 'staff_access'],
            'update_staff' => 'staff_edit',
            'update_permissions' => 'staff_access',
            'toggle_block' => 'staff_status_manage',
            'change_status' => 'staff_status_manage',
            'set_profile_lock' => 'staff_status_manage',
            'reset_password' => 'staff_reset',
            'delete_staff' => 'staff_delete',
        ],
        'subjects' => [
            'add_subject' => 'subject_catalog_manage',
            'add_catalog_subject' => 'subject_catalog_manage',
            'import_subjects' => 'subject_catalog_manage',
            'update_subject' => 'subject_catalog_manage',
            'archive_subject' => 'subject_catalog_manage',
            'restore_subject' => 'subject_catalog_manage',
        ],
    ];

    public static function protectedPermissions(): array {
        return array_merge(['roll_number_settings'], self::CATEGORIES['Administration & Security'], self::CATEGORIES['Staff directory permissions'], self::CATEGORIES['Email operations permissions']);
    }

    public static function systemRoles(): array {
        $hierarchy = self::hierarchy();
        $roles = [];
        foreach ($hierarchy['roles'] as $slug => $definition) {
            $permissions = !empty($definition['all_permissions'])
                ? ['all']
                : self::expandRolePermissions($slug, $hierarchy);
            $roles[$slug] = [
                'name' => (string)$definition['name'],
                'perms' => implode(',', $permissions),
                'default_designation' => (string)($definition['default_designation'] ?? ''),
            ];
        }
        return $roles;
    }

    public static function hierarchy(): array {
        static $hierarchy;
        if ($hierarchy !== null) {
            return $hierarchy;
        }

        $json = file_get_contents(__DIR__ . '/../config/rbac_hierarchy.json');
        if ($json === false) {
            throw new RuntimeException('RBAC hierarchy configuration is missing.');
        }
        $hierarchy = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($hierarchy['bundles'] ?? null) || !is_array($hierarchy['roles'] ?? null)) {
            throw new RuntimeException('RBAC hierarchy configuration is invalid.');
        }
        return $hierarchy;
    }

    public static function permissionsForBundle(string $bundle): array {
        return self::expandBundlePermissions($bundle, self::hierarchy());
    }

    public static function requirementsForBundle(string $bundle): array {
        $definition = self::hierarchy()['bundles'][$bundle] ?? [];
        return array_values(array_filter($definition['scope_requirements'] ?? [], 'is_string'));
    }

    private static function expandRolePermissions(string $role, array $hierarchy, array $trail = []): array {
        if (in_array($role, $trail, true)) {
            throw new RuntimeException("Circular RBAC role inheritance detected for {$role}.");
        }
        $definition = $hierarchy['roles'][$role] ?? null;
        if (!is_array($definition)) {
            return [];
        }

        $permissions = [];
        foreach ($definition['includes_roles'] ?? [] as $includedRole) {
            $permissions = array_merge($permissions, self::expandRolePermissions((string)$includedRole, $hierarchy, [...$trail, $role]));
        }
        foreach ($definition['bundles'] ?? [] as $bundle) {
            $permissions = array_merge($permissions, self::expandBundlePermissions((string)$bundle, $hierarchy));
        }
        $permissions = array_merge($permissions, $definition['permissions'] ?? []);
        return self::validatedPermissions($permissions);
    }

    private static function expandBundlePermissions(string $bundle, array $hierarchy, array $trail = []): array {
        if (in_array($bundle, $trail, true)) {
            throw new RuntimeException("Circular RBAC bundle inheritance detected for {$bundle}.");
        }
        $definition = $hierarchy['bundles'][$bundle] ?? null;
        if (!is_array($definition)) {
            throw new RuntimeException("Unknown RBAC permission bundle: {$bundle}.");
        }

        $permissions = [];
        foreach ($definition['includes'] ?? [] as $includedBundle) {
            $permissions = array_merge($permissions, self::expandBundlePermissions((string)$includedBundle, $hierarchy, [...$trail, $bundle]));
        }
        return self::validatedPermissions(array_merge($permissions, $definition['permissions'] ?? []));
    }

    private static function validatedPermissions(array $permissions): array {
        $allowed = array_flip(array_keys(self::MODULES));
        $valid = [];
        foreach ($permissions as $permission) {
            $permission = trim((string)$permission);
            if ($permission === '' || !isset($allowed[$permission])) {
                throw new RuntimeException("Unknown RBAC permission key: {$permission}.");
            }
            $valid[$permission] = true;
        }
        return array_keys($valid);
    }

    public static function permissionsForRole(string $role): array {
        $definition = self::systemRoles()[strtolower(trim($role))] ?? null;
        if (!$definition || $definition['perms'] === 'all') {
            return $definition ? ['all'] : [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $definition['perms']))));
    }

    /**
     * Resolves effective permissions adhering to canonical runtime authorization precedence:
     * 1. Non-null user permissions override (where null inherits; empty string is explicit deny-all)
     * 2. Institution role permissions (from database table roles)
     * 3. Template permissions only for non-database bootstrap/test contexts
     *
     * @param mysqli|null $conn Database connection for looking up custom roles if needed
     * @param int $institutionId Institution ID
     * @param string $role User role slug
     * @param string|null $userPermissions Raw user permissions string (null = inherit from role)
     * @param array<string, array<string>>|null $customRoleCache Optional preloaded custom roles map
     * @return array<string> List of effective permissions, or ['all'] for root access
     */
    public static function resolveEffectivePermissions(
        ?mysqli $conn,
        int $institutionId,
        string $role,
        ?string $userPermissions,
        ?array $customRoleCache = null
    ): array {
        $normalizedRole = strtolower(trim($role));
        if ($userPermissions !== null) {
            return array_values(array_filter(array_map('trim', explode(',', (string)$userPermissions))));
        }

        if ($customRoleCache !== null && array_key_exists($normalizedRole, $customRoleCache)) {
            return $customRoleCache[$normalizedRole];
        }

        if ($conn instanceof mysqli && $institutionId > 0) {
            $stmt = $conn->prepare("SELECT permissions FROM roles WHERE role_slug = ? AND institution_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("si", $normalizedRole, $institutionId);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                $stmt->close();
                if ($row) {
                    return !empty($row['permissions'])
                        ? array_values(array_filter(array_map('trim', explode(',', (string)$row['permissions']))))
                        : [];
                }
            }
            return [];
        }

        return self::permissionsForRole($normalizedRole);
    }

    /**
     * Checks if a set of resolved permissions grants a specific permission.
     */
    public static function hasPermission(array $resolvedPermissions, string $permission): bool {
        if (in_array('all', $resolvedPermissions, true)) {
            return true;
        }
        return in_array($permission, $resolvedPermissions, true);
    }
}
