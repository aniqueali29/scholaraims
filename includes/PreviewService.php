<?php
/**
 * ScholarAIMS - Unified Document & Data Preview Service
 * Thin domain service for preparing interactive document & data previews.
 */

require_once(__DIR__ . '/FeeService.php');

class PreviewService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $timezone;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $timezone = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->timezone = $timezone ?? new DateTimeZone('Asia/Karachi');
    }

    /**
     * Resolve Preview Payload for Whitelisted Sources
     */
    public function resolvePreviewData(string $source, string $docType, array $params, string $institutionName): ?array {
        // Whitelist preview sources explicitly; unknown modules fail closed.
        $allowedSources = ['invoices', 'fee_reports', 'performance', 'attendance_records', 'global_attendance', 'global_session_details', 'students_directory'];
        if (!in_array($source, $allowedSources, true)) {
            return null;
        }

        $docType = strtolower($docType);
        if (!in_array($docType, ['pdf', 'csv'], true)) {
            return null;
        }

        switch ($source) {
            case 'invoices':
                return $this->resolveInvoicesData($docType, $params, $institutionName);
            case 'fee_reports':
                return $this->resolveFeeReportsData($docType, $params, $institutionName);
            case 'performance':
                return $this->resolvePerformanceData($docType, $params, $institutionName);
            case 'attendance_records':
                return $this->resolveAttendanceRecordsData($docType, $params, $institutionName);
            case 'global_attendance':
                return $this->resolveGlobalAttendanceData($docType, $params, $institutionName);
            case 'global_session_details':
                return $this->resolveGlobalSessionDetailsData($docType, $params, $institutionName);
            case 'students_directory':
                return $this->resolveStudentsDirectoryData($docType, $params, $institutionName);
            default:
                return null;
        }
    }

    /**
     * Resolve Invoices Preview Payload
     */
    private function resolveInvoicesData(string $docType, array $params, string $institutionName): array {
        $feeService = new FeeService($this->conn, $this->institutionId);
        $invoices = $feeService->getInvoicesForExport($params, 2000);

        $totalAmount = 0.0;
        $totalPaid = 0.0;
        foreach ($invoices as $inv) {
            $totalAmount += floatval($inv['total_amount'] ?? 0);
            $totalPaid += floatval($inv['paid_amount'] ?? 0);
        }
        $totalBalance = max(0, $totalAmount - $totalPaid);

        // Columns definition for CSV spreadsheet grid preview
        $columns = [
            ['key' => 'id', 'label' => 'Ref ID'],
            ['key' => 'consumer_number', 'label' => 'Consumer #'],
            ['key' => 'session_name', 'label' => 'Session'],
            ['key' => 'title', 'label' => 'Fee Title'],
            ['key' => 'student_name', 'label' => 'Student Name'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'prog_name', 'label' => 'Technology / Dept'],
            ['key' => 'total_amount', 'label' => 'Total Amount', 'type' => 'currency'],
            ['key' => 'paid_amount', 'label' => 'Paid Amount', 'type' => 'currency'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status'],
            ['key' => 'due_date', 'label' => 'Due Date', 'type' => 'date'],
            ['key' => 'created_at', 'label' => 'Created Date', 'type' => 'datetime']
        ];

        return [
            'source' => 'invoices',
            'doc_type' => $docType,
            'title' => 'Fee Invoices Report',
            'subtitle' => 'Financial Records & Payment Summary',
            'institution_name' => $institutionName,
            'filename' => 'fee_invoices_export_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $invoices,
            'total_records' => count($invoices),
            'metrics' => [
                'total_amount' => $totalAmount,
                'total_paid' => $totalPaid,
                'total_balance' => $totalBalance
            ],
            'summary_cards' => [
                ['label' => 'Total Invoices', 'value' => (string)count($invoices)],
                ['label' => 'Total Billed', 'value' => INST_CURRENCY_SYMBOL . ' ' . number_format($totalAmount, 2)],
                ['label' => 'Total Collected', 'value' => INST_CURRENCY_SYMBOL . ' ' . number_format($totalPaid, 2), 'class' => 'text-positive'],
                ['label' => 'Balance Due', 'value' => INST_CURRENCY_SYMBOL . ' ' . number_format($totalBalance, 2), 'class' => 'text-danger'],
            ],
            'pdf_columns' => [
                ['key' => 'id', 'label' => 'Ref'],
                ['key' => 'consumer_number', 'label' => 'Consumer #'],
                ['key' => 'student_name', 'label' => 'Student'],
                ['key' => 'title', 'label' => 'Fee Title'],
                ['key' => 'due_date', 'label' => 'Due Date', 'type' => 'date'],
                ['key' => 'total_amount', 'label' => 'Amount', 'type' => 'currency'],
                ['key' => 'paid_amount', 'label' => 'Paid', 'type' => 'currency'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'status'],
            ],
            'filters' => $params
        ];
    }

    /**
     * Resolve Fee Reports Preview Payload
     */
    private function resolveFeeReportsData(string $docType, array $params, string $institutionName): array {
        $filter = (string)($params['filter'] ?? 'this_month');
        $startDate = (string)($params['start_date'] ?? '');
        $endDate = (string)($params['end_date'] ?? '');
        $report = FeeService::getPaymentReport(
            $this->conn,
            $this->institutionId,
            $this->activeSessionId,
            $filter,
            $startDate,
            $endDate,
            $this->timezone
        );

        $payments = $report['payments'] ?? [];
        $columns = [
            ['key' => 'payment_date', 'label' => 'Payment Date', 'type' => 'datetime'],
            ['key' => 'receipt_id', 'label' => 'Receipt #'],
            ['key' => 'student_name', 'label' => 'Student Name'],
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'session_name', 'label' => 'Session'],
            ['key' => 'invoice_title', 'label' => 'Invoice'],
            ['key' => 'payment_method', 'label' => 'Method'],
            ['key' => 'amount', 'label' => 'Amount', 'type' => 'currency'],
        ];

        return [
            'source' => 'fee_reports',
            'doc_type' => $docType,
            'title' => 'Fee Collection Report',
            'subtitle' => $report['display_range'] ?? 'Payment Analytics',
            'institution_name' => $institutionName,
            'filename' => 'fee_collection_report_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $payments,
            'total_records' => count($payments),
            'metrics' => [
                'total_collected' => (float)($report['total_collected'] ?? 0),
                'total_discount' => (float)($report['total_discount'] ?? 0),
                'total_pending' => (float)($report['total_pending'] ?? 0),
            ],
            'summary_cards' => [
                ['label' => 'Payments', 'value' => (string)count($payments)],
                ['label' => 'Collected', 'value' => INST_CURRENCY_SYMBOL . ' ' . number_format((float)($report['total_collected'] ?? 0), 2), 'class' => 'text-positive'],
                ['label' => 'Discounts', 'value' => INST_CURRENCY_SYMBOL . ' ' . number_format((float)($report['total_discount'] ?? 0), 2)],
                ['label' => 'Pending', 'value' => INST_CURRENCY_SYMBOL . ' ' . number_format((float)($report['total_pending'] ?? 0), 2), 'class' => 'text-danger'],
            ],
            'pdf_columns' => $columns,
            'filters' => $params
        ];
    }

    /**
     * Resolve Performance Preview Payload
     */
    private function resolvePerformanceData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/PerformanceService.php');
        $export = PerformanceService::getPerformanceExportData($this->conn, $this->institutionId, $params);
        $rows = $export['rows'] ?? [];

        // Format percentages
        foreach ($rows as &$row) {
            $row['weighted_index'] = $row['weighted_index'] !== null ? round(floatval($row['weighted_index']), 1) . '%' : '—';
            $row['assessment_coverage'] = round(floatval($row['assessment_coverage'] ?? 0), 1) . '%';
            $row['att_percentage'] = round(floatval($row['att_percentage'] ?? 0), 1) . '%';
        }
        unset($row);

        $columns = [
            ['key' => 'student_name', 'label' => 'Student Name'],
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'weighted_index', 'label' => 'Academic Avg'],
            ['key' => 'assessment_coverage', 'label' => 'Coverage'],
            ['key' => 'att_percentage', 'label' => 'Attendance'],
            ['key' => 'fee_balance', 'label' => 'Fee Balance', 'type' => 'currency'],
        ];

        return [
            'source' => 'performance',
            'doc_type' => $docType,
            'title' => 'Performance Analysis Report',
            'subtitle' => 'Academic Standing & Metrics',
            'institution_name' => $institutionName,
            'filename' => 'performance_export_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'metrics' => [],
            'summary_cards' => [
                ['label' => 'Total Students', 'value' => (string)count($rows)],
            ],
            'pdf_columns' => $columns,
            'filters' => $params
        ];
    }

    /**
     * Resolve Attendance Records Preview Payload
     */
    private function resolveAttendanceRecordsData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/AttendanceService.php');
        $attendanceService = new AttendanceService($this->conn, $this->institutionId, $params['session_id'] ?? -1, $this->userId);
        $export = $attendanceService->getAttendanceExportData($params);
        $rows = $export['rows'] ?? [];

        $columns = [
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'student_name', 'label' => 'Student Name'],
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'subject_name', 'label' => 'Subject'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status'],
            ['key' => 'check_in_time', 'label' => 'Time'],
            ['key' => 'remarks', 'label' => 'Remarks'],
        ];

        return [
            'source' => 'attendance_records',
            'doc_type' => $docType,
            'title' => 'Subject Attendance Records',
            'subtitle' => 'Raw Export Data',
            'institution_name' => $institutionName,
            'filename' => 'attendance_records_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Total Records', 'value' => (string)count($rows)],
            ],
            'pdf_columns' => $columns,
            'filters' => $params
        ];
    }

    /**
     * Resolve Global Attendance Preview Payload
     */
    private function resolveGlobalAttendanceData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/AttendanceService.php');
        $attendanceService = new AttendanceService($this->conn, $this->institutionId, $params['session_id'] ?? -1, $this->userId);

        $filters = [
            'start_date' => $params['start_date'] ?? date('Y-m-d', strtotime('-30 days')),
            'end_date' => $params['end_date'] ?? date('Y-m-d'),
            'class_name' => $params['class_name'] ?? '',
            'section' => $params['section'] ?? '',
            'status' => $params['status'] ?? '',
            'technology_id' => (int)($params['technology_id'] ?? 0),
            'student_id' => (int)($params['student_id'] ?? 0)
        ];

        $res = $attendanceService->getGlobalAttendanceHistory($filters);
        $rows = $res['history'] ?? [];

        $columns = [
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'eligible_count', 'label' => 'Eligible'],
            ['key' => 'present', 'label' => 'Present'],
            ['key' => 'late', 'label' => 'Late'],
            ['key' => 'absent', 'label' => 'Absent'],
            ['key' => 'unmarked_count', 'label' => 'Unmarked'],
            ['key' => 'rate', 'label' => 'Attendance %']
        ];

        return [
            'source' => 'global_attendance',
            'doc_type' => $docType,
            'title' => 'Global Attendance Records',
            'subtitle' => 'Gate Scanner Export',
            'institution_name' => $institutionName,
            'filename' => 'global_attendance_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Avg Attendance', 'value' => ($res['stats']['avg_attendance'] ?? '0') . '%'],
                ['label' => 'Total Sessions', 'value' => (string)($res['stats']['total_sessions'] ?? 0)]
            ],
            'pdf_columns' => $columns,
            'filters' => $filters
        ];
    }

    /**
     * Resolve Global Session Details Preview Payload
     */
    private function resolveGlobalSessionDetailsData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/AttendanceService.php');
        $attendanceService = new AttendanceService($this->conn, $this->institutionId, $params['session_id'] ?? -1, $this->userId);

        $date = $params['date'] ?? date('Y-m-d');
        $className = $params['class_name'] ?? '';
        $section = $params['section'] ?? '';

        $res = $attendanceService->getGlobalAttendanceDetails($date, $className, $section);
        $rows = $res['students'] ?? [];

        $columns = [
            ['key' => 'name', 'label' => 'Student Name'],
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'tech_name', 'label' => 'Program'],
            ['key' => 'checkin_time', 'label' => 'Check-in Time'],
            ['key' => 'checkout_time', 'label' => 'Check-out Time'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status']
        ];

        return [
            'source' => 'global_session_details',
            'doc_type' => $docType,
            'title' => 'Gate Scanner Session Details',
            'subtitle' => "Class $className $section - " . date('M d, Y', strtotime($date)),
            'institution_name' => $institutionName,
            'filename' => 'gate_attendance_' . preg_replace('/[^a-zA-Z0-9]/', '_', $className . '_' . $section . '_' . $date),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Present', 'value' => (string)($res['summary']['present'] ?? 0)],
                ['label' => 'Absent', 'value' => (string)($res['summary']['absent'] ?? 0)],
                ['label' => 'Rate', 'value' => ($res['summary']['attendance_rate'] ?? '0') . '%']
            ],
            'pdf_columns' => $columns,
            'filters' => $params
        ];
    }

    /**
     * Resolve Students Directory Preview Payload
     */
    private function resolveStudentsDirectoryData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/StudentService.php');
        require_once(__DIR__ . '/DepartmentService.php');

        $inst_tz = new DateTimeZone('Asia/Karachi'); // StudentService fallback
        $studentService = new StudentService($this->conn, $this->institutionId, $params['session_id'] ?? null, $inst_tz);

        $user_role = strtolower($_SESSION['role'] ?? '');
        $is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);
        $user_tech_ids = DepartmentService::getUserTechnologyIds($this->conn, $this->userId);

        $filterData = $studentService->getStudentsPaginated([
            'class' => $params['class'] ?? '',
            'section' => $params['section'] ?? '',
            'status' => $params['status'] ?? 'active',
            'technology' => !empty($params['technology']) ? (int)$params['technology'] : '',
            'search_roll' => $params['search_roll'] ?? '',
            'page' => 1,
            'limit' => 999999
        ], $user_tech_ids, $is_restricted_role);

        $rows = $filterData['students'] ?? [];

        $columns = [
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'name', 'label' => 'Name'],
            ['key' => 'father_name', 'label' => 'Father Name'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status']
        ];

        return [
            'source' => 'students_directory',
            'doc_type' => $docType,
            'title' => 'Students Directory',
            'subtitle' => 'Export Data',
            'institution_name' => $institutionName,
            'filename' => 'students_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Total Students', 'value' => (string)count($rows)],
            ],
            'pdf_columns' => $columns,
            'filters' => $params
        ];
    }
}

