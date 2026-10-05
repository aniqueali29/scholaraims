<?php

final class RolePermissionCatalog {
    public const MODULES = [
        'students'               => 'Students',
        'attendance'             => 'Subject Attendance',
        'attendance_records'     => 'Subject Attendance Records',
        'attendance_scanning'    => 'Card Scanning Attendance',
        'attendance_scan_records'=> 'Daily Attendance Records (Scan)',
        'edit_past_attendance'   => 'Edit Past Attendance (Action)',
        'performance'            => 'Performance',
        'grading'                => 'Assessment Setup',
        'homework'               => 'Homework',
        'online_classes'         => 'Online Classes',
        'quizzes'                => 'Quizzes',
        'registration_form'      => 'Online Admission Form',
        'registration_records'   => 'Admission Records',
        'admission_intake'       => 'Admission Intake',
        'admission_collect_fees' => 'Admission - Collect Fees',
        'admission_reports'      => 'Admission Reports',
        'admission_locations'    => 'Admission Locations',
        'admit_card_builder'     => 'Admit Card Builder',
        'id_card_builder'        => 'Student ID Cards',
        'qr_generator'           => 'Bulk QR Generator',
        'library'                => 'Library Management (All)',
        'library_analytics'      => 'Library Analytics',
        'library_books'          => 'Library Book Inventory',
        'library_transactions'   => 'Library Transactions',
        'library_audit'          => 'Library Stock & Shelf Audits',
        'staff_library'          => 'My Library Portal',
        'finance'                => 'Fee & Expense Management',
        'fee_management'         => 'Fee Management',
        'expense_management'     => 'Expense Management',
        'fee_invoices'           => 'Fee Invoices',
        'fee_reports'            => 'Fee Reports',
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
        'module_management'      => 'Module Configuration',
        'audit_logs'             => 'Audit Logs',
        'sms_monitoring'         => 'SMS Monitoring Console',
        'student_credentials'    => 'Student Credentials & Passwords',
        'promotion_management'   => 'Promotion Management',
        'roll_number_settings'   => 'Roll Number Settings',
        'exam_results'           => 'Exam & Sessional Marks',
        'override_seat_capacity' => 'Override Program Seat Capacity (Action)',
        'admission_lifecycle'    => 'Manage Admission Lifecycle',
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
    ];

    public const CATEGORIES = [
        'Academic & Learning' => [
            'students', 'performance', 'grading', 'homework', 'online_classes', 'quizzes',
        ],
        'Attendance' => [
            'attendance', 'attendance_records', 'attendance_scanning', 'attendance_scan_records',
            'edit_past_attendance',
        ],
        'Admissions & Lifecycle' => [
            'registration_form', 'registration_records', 'admission_intake', 'admission_collect_fees',
            'admission_reports', 'admission_locations', 'admission_lifecycle', 'view_lifecycle_history',
            'override_seat_capacity', 'freeze_admission', 'resume_admission', 'cancel_admission',
            'dropout_student', 'readmit_student', 'transfer_student', 'issue_refund',
        ],
        'Exams & Identification' => [
            'admit_card_builder', 'id_card_builder', 'qr_generator', 'roll_number_settings', 'exam_results',
        ],
        'Library' => [
            'library', 'library_analytics', 'library_books', 'library_transactions', 'library_audit',
            'staff_library',
        ],
        'Finance & Payroll' => [
            'finance', 'fee_management', 'expense_management', 'fee_invoices', 'fee_reports',
            'accounting_daybook', 'finance_settings', 'finance_help', 'payroll',
        ],
        'Academic Setup' => [
            'departments', 'manage_classes', 'subjects', 'timetable', 'timetable_manage', 'promotion_management',
        ],
        'Communication' => [
            'announcements', 'communication_logs', 'email_administration', 'sms_monitoring',
        ],
        'Administration & Security' => [
            'institution_profile', 'staff_management', 'module_management', 'audit_logs',
            'student_credentials',
        ],
        'Dashboards' => [
            'dashboard_executive', 'dashboard_faculty', 'dashboard_finance', 'dashboard_admissions',
        ],
    ];

    public static function systemRoles(): array {
        return [
            'admin' => [
                'name' => 'Admin',
                'perms' => 'all',
                'default_designation' => 'Administrator',
            ],
            'principal' => [
                'name' => 'Principal',
                'perms' => 'all',
                'default_designation' => 'Principal',
            ],
            'teacher' => [
                'name' => 'Teacher',
                'perms' => 'dashboard_faculty,students,attendance,homework,performance,online_classes,quizzes',
                'default_designation' => 'Teacher / Lecturer',
            ],
            'staff' => [
                'name' => 'Staff',
                'perms' => 'dashboard_faculty,students,attendance',
                'default_designation' => 'Office Staff',
            ],
            'hod' => [
                'name' => 'HOD',
                'perms' => 'dashboard_faculty,students,attendance,manage_classes,subjects',
                'default_designation' => 'Head of Department',
            ],
            'coordinator' => [
                'name' => 'Coordinator',
                'perms' => 'dashboard_faculty,students,attendance,timetable,timetable_manage,subjects',
                'default_designation' => 'Program Coordinator',
            ],
            'accountant' => [
                'name' => 'Accountant',
                'perms' => 'dashboard_finance,finance,fee_invoices,payroll,audit_logs',
                'default_designation' => 'Accountant',
            ],
            'finance_hod' => [
                'name' => 'Head of Finance',
                'perms' => 'dashboard_finance,finance,fee_invoices,payroll,audit_logs',
                'default_designation' => 'Head of Finance',
            ],
            'operator' => [
                'name' => 'Operator',
                'perms' => 'dashboard_admissions,students,registration_records',
                'default_designation' => 'Data Entry Operator',
            ],
            'admission_officer' => [
                'name' => 'Admissions Officer',
                'perms' => 'dashboard_admissions,students,registration_records,admission_lifecycle',
                'default_designation' => 'Admissions Officer',
            ],
            'admissions_hod' => [
                'name' => 'Head of Admissions',
                'perms' => 'dashboard_admissions,students,registration_records,admission_lifecycle,override_seat_capacity',
                'default_designation' => 'Head of Admissions',
            ],
        ];
    }

    public static function permissionsForRole(string $role): array {
        $definition = self::systemRoles()[strtolower(trim($role))] ?? null;
        if (!$definition || $definition['perms'] === 'all') {
            return $definition ? ['all'] : [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $definition['perms']))));
    }
}
