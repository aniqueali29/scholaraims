<?php

final class RolePermissionCatalog {
    public const MODULES = [
        'students'               => 'Students',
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
        'homework'               => 'Homework',
        'online_classes'         => 'Online Classes',
        'quizzes'                => 'Quizzes',
        'registration_form'      => 'Online Admission Form',
        'registration_records'   => 'Admission Records',
        'admission_students'     => 'Admission Students',
        'admission_intake'       => 'Admission Intake',
        'issue_admission_form_voucher' => 'Issue Admission Form Voucher (Action)',
        'delete_admission_form_voucher' => 'Delete Admission Form Voucher (Action)',
        'admission_collect_fees' => 'Admission - Collect Fees',
        'admission_reports'      => 'Admission Reports',
        'admission_locations'    => 'Admission Locations',
        'admit_card_builder'     => 'Admit Card Builder',
        'id_card_builder'        => 'Student ID Cards',
        'qr_generator'           => 'Bulk QR Generator',
        'library'                => 'Library Management (All)',
        'library_analytics'      => 'Library Dashboard',
        'library_books'          => 'Library Book Inventory',
        'library_transactions'   => 'Library Transactions',
        'library_audit'          => 'Library Stock & Shelf Audits',
        'staff_library'          => 'My Library Portal',
        'finance'                => 'Fee & Expense Management',
        'fee_management'         => 'Fee Management',
        'expense_management'     => 'Expense Management',
        'fee_invoices'           => 'Fee Invoices',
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
        'bank_reconciliation_post' => 'Bank Reconciliation - Post Payments',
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
        'roll_number_settings'   => 'Roll Number Settings',
        'exam_students'          => 'Registration & Examination Students - Read Only',
        'exam_students_manage'   => 'Registration & Examination Students - Write Only',
        'exam_results'           => 'Exam & Sessional Marks',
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
            'exam_students', 'exam_students_manage', 'admit_card_builder', 'id_card_builder', 'qr_generator', 'roll_number_settings', 'exam_results',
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
            'bank_reconciliation_view', 'bank_reconciliation_upload', 'bank_reconciliation_post', 'bank_reconciliation_export',
            'approve_fee_exemption', 'accounting_daybook', 'finance_settings', 'finance_help', 'payroll',
        ],
        'Academic Setup' => [
            'departments', 'manage_classes', 'subjects', 'timetable', 'timetable_manage', 'promotion_management',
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
