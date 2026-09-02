<?php
/**
 * ScholarAIMS - Unified Document & Data Preview Service
 * Thin domain service for preparing interactive document & data previews.
 */

require_once(__DIR__ . '/FeeService.php');
require_once(__DIR__ . '/HomeworkService.php');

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
        $allowedSources = ['invoices', 'fee_reports', 'performance', 'attendance_records', 'global_attendance', 'global_session_details', 'homework_submissions', 'quiz_results', 'students_directory', 'admissions', 'library_books', 'library_transactions', 'library_analytics', 'staff_payroll'];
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
            case 'homework_submissions':
                return $this->resolveHomeworkSubmissionsData($docType, $params, $institutionName);
            case 'quiz_results':
                return $this->resolveQuizResultsData($docType, $params, $institutionName);
            case 'students_directory':
                return $this->resolveStudentsDirectoryData($docType, $params, $institutionName);
            case 'admissions':
                return $this->resolveAdmissionsData($docType, $params, $institutionName);
            case 'library_books':
                return $this->resolveLibraryBooksData($docType, $params, $institutionName);
            case 'library_transactions':
                return $this->resolveLibraryTransactionsData($docType, $params, $institutionName);
            case 'library_analytics':
                return $this->resolveLibraryAnalyticsData($docType, $params, $institutionName);
            case 'staff_payroll':
                return $this->resolveStaffPayrollData($docType, $params, $institutionName);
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
        $attendanceService = new AttendanceService($this->conn, $this->institutionId, $params['session_id'] ?? -1, $_SESSION['user_id'] ?? null);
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
        $attendanceService = new AttendanceService($this->conn, $this->institutionId, $params['session_id'] ?? -1, $_SESSION['user_id'] ?? null);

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
        $attendanceService = new AttendanceService($this->conn, $this->institutionId, $params['session_id'] ?? -1, $_SESSION['user_id'] ?? null);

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
     * Resolve Homework Submissions Preview Payload
     */
    private function resolveHomeworkSubmissionsData(string $docType, array $params, string $institutionName): ?array {
        $homeworkId = (int)($params['homework_id'] ?? $params['id'] ?? 0);
        if ($homeworkId <= 0) {
            return null;
        }

        $homeworkService = new HomeworkService($this->conn, $this->institutionId, $this->activeSessionId ?: -1, (int)($_SESSION['user_id'] ?? 0));
        $homework = $homeworkService->getHomeworkDetails($homeworkId);
        if (!$homework) {
            return null;
        }

        $submissionsData = $homeworkService->getHomeworkSubmissions(
            $homeworkId,
            $homework['class_name'] ?? '',
            $homework['section'] ?? '',
            $homework['due_date'] ?? null,
            !empty($homework['technology_id']) ? (int)$homework['technology_id'] : null,
            !empty($homework['department_id']) ? (int)$homework['department_id'] : null,
            !empty($homework['session_id']) ? (int)$homework['session_id'] : null
        );

        $rows = [];
        foreach ($submissionsData['submissions'] ?? [] as $submission) {
            $hasSubmission = !empty($submission['submission_id']);
            $status = $hasSubmission ? ucfirst((string)($submission['status'] ?? 'submitted')) : 'Waiting';
            if (!empty($submission['is_late'])) {
                $status .= ' (Late)';
            }

            $grade = ($submission['grade'] !== null && $submission['grade'] !== '')
                ? $submission['grade'] . '/' . ($homework['total_marks'] ?? '100')
                : '-';

            $rows[] = [
                'student_name' => $submission['name'] ?? '',
                'roll_no' => $submission['roll_no'] ?? '',
                'class_section' => trim(($submission['class_name'] ?? '') . ' ' . ($submission['student_section'] ?? '')),
                'status' => $status,
                'submitted_at' => !empty($submission['submitted_at']) ? date('Y-m-d h:i A', strtotime($submission['submitted_at'])) : '-',
                'grade' => $grade,
                'feedback' => $submission['feedback'] ?: '-'
            ];
        }

        $stats = $submissionsData['stats'] ?? [];
        $columns = [
            ['key' => 'student_name', 'label' => 'Student Name'],
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'class_section', 'label' => 'Class / Section'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status'],
            ['key' => 'submitted_at', 'label' => 'Submitted At'],
            ['key' => 'grade', 'label' => 'Grade'],
            ['key' => 'feedback', 'label' => 'Feedback']
        ];

        return [
            'source' => 'homework_submissions',
            'doc_type' => $docType,
            'title' => 'Homework Submissions',
            'subtitle' => (string)($homework['title'] ?? 'Homework Review'),
            'institution_name' => $institutionName,
            'filename' => 'homework_submissions_' . $homeworkId . '_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Total Students', 'value' => (string)($stats['total_students'] ?? count($rows))],
                ['label' => 'Submitted', 'value' => (string)($stats['submitted_count'] ?? 0), 'class' => 'text-positive'],
                ['label' => 'Late', 'value' => (string)($stats['late_count'] ?? 0), 'class' => 'text-danger'],
                ['label' => 'Pending Review', 'value' => (string)($stats['pending_count'] ?? 0)]
            ],
            'pdf_columns' => [
                ['key' => 'student_name', 'label' => 'Student'],
                ['key' => 'roll_no', 'label' => 'Roll No'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'status'],
                ['key' => 'submitted_at', 'label' => 'Submitted'],
                ['key' => 'grade', 'label' => 'Grade']
            ],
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
        $user_tech_ids = DepartmentService::getUserTechnologyIds($this->conn, $_SESSION['user_id'] ?? null);

        $filterData = $studentService->getStudentsPaginated([
            'class' => $params['class'] ?? '',
            'section' => $params['section'] ?? '',
            'status' => $params['status'] ?? 'active',
            'technology' => !empty($params['technology']) ? (int)$params['technology'] : '',
            'search_roll' => $params['search_roll'] ?? '',
            'page' => 1,
            'limit' => 2000
        ], $user_tech_ids, $is_restricted_role);

        $rows = $filterData['students'] ?? [];

        $columns = [
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'name', 'label' => 'Name'],
            ['key' => 'father_name', 'label' => 'Father Name'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'gender', 'label' => 'Gender'],
            ['key' => 'dob', 'label' => 'DOB', 'type' => 'date'],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'parent_phone', 'label' => 'Parent Phone'],
            ['key' => 'enrollment_date', 'label' => 'Enroll Date', 'type' => 'date'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status'],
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

    private function resolveQuizResultsData(string $docType, array $params, string $institutionName): ?array {
        require_once(__DIR__ . '/QuizService.php');

        $quizId = (int)($params['quiz_id'] ?? $params['id'] ?? 0);
        if ($quizId <= 0) {
            return null;
        }

        $quizService = new QuizService($this->conn, $this->institutionId, $this->activeSessionId ?? -1, (int)($_SESSION['user_id'] ?? 0));
        $quiz = $quizService->getQuizById($quizId);
        if (!$quiz) {
            return null;
        }

        $totalMarks = max(1, (int)($quiz['total_marks'] ?? 1));
        $passingPct = (int)($quiz['passing_percentage'] ?? 50);
        $analytics = $quizService->getQuizAnalytics($quizId);
        $attemptsData = $quizService->getStudentAttempts($quizId, [], 1, 5000);

        $rows = [];
        foreach ($attemptsData['attempts'] ?? [] as $idx => $attempt) {
            $score = (float)($attempt['score'] ?? 0);
            $percentage = round(($score / $totalMarks) * 100, 1);
            $completed = ($attempt['status'] ?? '') === 'completed';
            $rows[] = [
                'rank' => $idx + 1,
                'student_name' => $attempt['student_name'] ?? '',
                'roll_no' => $attempt['roll_no'] ?? '',
                'class_section' => trim(($attempt['class_name'] ?? '') . ' ' . ($attempt['section'] ?? '')),
                'score' => $completed ? $score . '/' . $totalMarks : '-',
                'accuracy' => $completed ? $percentage . '%' : '-',
                'status' => $completed ? ($percentage >= $passingPct ? 'Passed' : 'Failed') : 'In Progress',
                'date_taken' => !empty($attempt['submit_time']) ? date('Y-m-d h:i A', strtotime($attempt['submit_time'])) : (!empty($attempt['start_time']) ? date('Y-m-d h:i A', strtotime($attempt['start_time'])) : '-'),
                'violations' => (string)(int)($attempt['violations_count'] ?? 0)
            ];
        }

        $columns = [
            ['key' => 'rank', 'label' => 'Rank'],
            ['key' => 'student_name', 'label' => 'Student Name'],
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'class_section', 'label' => 'Class / Section'],
            ['key' => 'score', 'label' => 'Score'],
            ['key' => 'accuracy', 'label' => 'Accuracy'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status'],
            ['key' => 'date_taken', 'label' => 'Date Taken'],
            ['key' => 'violations', 'label' => 'Violations']
        ];

        return [
            'source' => 'quiz_results',
            'doc_type' => $docType,
            'title' => 'Quiz Results',
            'subtitle' => (string)($quiz['title'] ?? 'Quiz Analytics'),
            'institution_name' => $institutionName,
            'filename' => 'quiz_results_' . $quizId . '_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Submissions', 'value' => (string)($analytics['completed'] ?? 0)],
                ['label' => 'Average Score', 'value' => (string)($analytics['avg_score'] ?? 0) . '/' . $totalMarks],
                ['label' => 'Pass Rate', 'value' => (string)($analytics['pass_rate'] ?? 0) . '%'],
                ['label' => 'Top Score', 'value' => (string)($analytics['highest_score'] ?? 0) . '/' . $totalMarks],
            ],
            'pdf_columns' => [
                ['key' => 'student_name', 'label' => 'Student'],
                ['key' => 'roll_no', 'label' => 'Roll No'],
                ['key' => 'score', 'label' => 'Score'],
                ['key' => 'accuracy', 'label' => 'Accuracy'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'status'],
                ['key' => 'date_taken', 'label' => 'Date Taken']
            ],
            'filters' => $params
        ];
    }

    private function resolveAdmissionsData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/AdmissionsService.php');
        
        $search = trim($params['search'] ?? '');
        $status_filter = trim($params['status'] ?? '');
        $session_filter = trim($params['session_id'] ?? '');
        $archive_filter = ($params['archive'] ?? '') === 'archived' ? 'archived' : 'active';

        // Fetch submissions using the logic from exportCsv
        $where_clauses = ["sess.institution_id = ?"];
        $bind_types = "i";
        $bind_values = [$this->institutionId];
        $where_clauses[] = $archive_filter === 'archived' ? 's.archived_at IS NOT NULL' : 's.archived_at IS NULL';

        if (!empty($search)) {
            $where_clauses[] = "(s.reference_id LIKE ? OR EXISTS (SELECT 1 FROM reg_submission_data rd WHERE rd.submission_id = s.id AND rd.field_value LIKE ?))";
            $search_param = "%" . $search . "%";
            $bind_types .= "ss";
            $bind_values[] = $search_param;
            $bind_values[] = $search_param;
        }

        if (!empty($status_filter)) {
            $where_clauses[] = "s.status = ?";
            $bind_types .= "s";
            $bind_values[] = $status_filter;
        }

        if (!empty($session_filter)) {
            $where_clauses[] = "s.session_id = ?";
            $bind_types .= "i";
            $bind_values[] = intval($session_filter);
        }

        $documentFilter = trim((string)($params['document_status'] ?? ''));
        if (in_array($documentFilter, ['pending', 'complete', 'verified', 'failed'], true)) {
            $where_clauses[] = 's.document_status = ?';
            $bind_types .= 's';
            $bind_values[] = $documentFilter;
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            $date = (string)($params[$key] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $where_clauses[] = "DATE(s.created_at) $operator ?";
                $bind_types .= 's';
                $bind_values[] = $date;
            }
        }
        foreach (['score_min' => '>=', 'score_max' => '<='] as $key => $operator) {
            if (is_numeric($params[$key] ?? null)) {
                $where_clauses[] = "s.evaluation_score $operator ?";
                $bind_types .= 'd';
                $bind_values[] = max(0, min(100, (float)$params[$key]));
            }
        }
        $assignee = trim((string)($params['assignee'] ?? ''));
        if ($assignee === 'mine' && !empty($_SESSION['user_id'])) {
            $where_clauses[] = 's.assigned_to_user_id = ?';
            $bind_types .= 'i';
            $bind_values[] = (int)$_SESSION['user_id'];
        } elseif ($assignee === 'unassigned') {
            $where_clauses[] = 's.assigned_to_user_id IS NULL';
        } elseif (ctype_digit($assignee)) {
            $where_clauses[] = 's.assigned_to_user_id = ?';
            $bind_types .= 'i';
            $bind_values[] = (int)$assignee;
        }

        $where_sql = " WHERE " . implode(" AND ", $where_clauses);
        $sql = "SELECT s.*, sess.name as session_name 
                FROM reg_submissions s 
                JOIN academic_sessions sess ON s.session_id = sess.id 
                $where_sql 
                ORDER BY s.created_at DESC";

        $submissions = [];
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($bind_types, ...$bind_values);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) $submissions = $res->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
        if (!empty($submissions)) {
            $nameStmt = $this->conn->prepare("SELECT field_value FROM reg_submission_data WHERE submission_id = ? AND (field_name LIKE '%name%' OR field_name LIKE '%full_name%') LIMIT 1");
            foreach ($submissions as &$row) {
                $sid = intval($row['id']);
                $nameStmt->bind_param("i", $sid);
                $nameStmt->execute();
                $nameRes = $nameStmt->get_result();
                $row['applicant_name'] = ($nameRes && $nameRes->num_rows > 0) ? $nameRes->fetch_assoc()['field_value'] : 'Unknown Applicant';
            }
            $nameStmt->close();
        }

        $dynamic_fields = [];
        $submission_values = [];
        if (!empty($submissions)) {
            $sub_ids = array_column($submissions, 'id');
            $placeholders = implode(',', array_fill(0, count($sub_ids), '?'));
            $types = str_repeat('i', count($sub_ids));
            
            $dataStmt = $this->conn->prepare("SELECT submission_id, field_name, field_value FROM reg_submission_data WHERE submission_id IN ($placeholders)");
            if ($dataStmt) {
                $dataStmt->bind_param($types, ...$sub_ids);
                $dataStmt->execute();
                $data_res = $dataStmt->get_result();
                while ($d_row = $data_res->fetch_assoc()) {
                    $field = trim($d_row['field_name']);
                    $formatted_field = ucwords(str_replace('_', ' ', $field));
                    if (!in_array($formatted_field, $dynamic_fields)) {
                        $dynamic_fields[] = $formatted_field;
                    }
                    $submission_values[$d_row['submission_id']][$formatted_field] = $d_row['field_value'];
                }
                $dataStmt->close();
            }
        }

        // Build columns array
        $columns = [
            ['key' => 'reference_id', 'label' => 'Reference ID'],
            ['key' => 'applicant_name', 'label' => 'Applicant Name'],
            ['key' => 'evaluation_score', 'label' => 'Evaluation Score'],
            ['key' => 'session_name', 'label' => 'Session Name'],
            ['key' => 'created_at', 'label' => 'Submission Date'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status']
        ];
        
        foreach ($dynamic_fields as $df) {
            $columns[] = ['key' => 'df_' . md5($df), 'label' => $df]; // Unique key for dynamic fields
        }

        // Build rows
        $rows = [];
        foreach ($submissions as $sub) {
            $row = [
                'reference_id' => $sub['reference_id'],
                'applicant_name' => $sub['applicant_name'],
                'evaluation_score' => number_format((float)$sub['evaluation_score'], 1) . '%',
                'session_name' => $sub['session_name'],
                'created_at' => date('Y-m-d H:i:s', strtotime($sub['created_at'])),
                'status' => $sub['status']
            ];
            
            foreach ($dynamic_fields as $df) {
                $val = $submission_values[$sub['id']][$df] ?? 'N/A';
                $row['df_' . md5($df)] = $val;
            }
            $rows[] = $row;
        }

        $dl_status = !empty($status_filter) ? ucfirst(preg_replace('/[^a-zA-Z0-9]/', '', $status_filter)) : 'AllStatuses';
        $search_tag = !empty($search) ? '_Searched' : '';
        
        // Return structured data
        return [
            'source' => 'admissions',
            'doc_type' => $docType,
            'title' => 'Admissions Registration Records',
            'subtitle' => 'Detailed Export',
            'institution_name' => $institutionName,
            'filename' => "Admissions_{$dl_status}{$search_tag}_" . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Total Submissions', 'value' => (string)count($rows)],
            ],
            'pdf_columns' => array_slice($columns, 0, 8),
            'filters' => $params
        ];
    }

    private function resolveLibraryBooksData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/LibraryService.php');
        $filters = [
            'search'       => $params['search'] ?? '',
            'category'     => $params['category'] ?? '',
            'rack'         => $params['rack'] ?? $params['location_rack'] ?? '',
            'book_source'  => $params['book_source'] ?? '',
            'stock_status' => $params['stock_status'] ?? 'all',
            'sort_by'      => $params['sort_by'] ?? '',
        ];
        // Enforce a deliberate 2,000 safety cap for PDF generation to protect print/DOMPDF renderers from memory exhaustion; allow large exports for CSV
        $exportLimit = ($docType === 'pdf') ? 2000 : 50000;
        $rows = LibraryService::getBooksForExport($this->conn, $this->institutionId, $filters, $exportLimit);

        $columns = [
            ['key' => 'id', 'label' => 'ID'],
            ['key' => 'title', 'label' => 'Title'],
            ['key' => 'author', 'label' => 'Author'],
            ['key' => 'isbn', 'label' => 'ISBN'],
            ['key' => 'category', 'label' => 'Category'],
            ['key' => 'location_rack', 'label' => 'Location / Rack'],
            ['key' => 'total_qty', 'label' => 'Total Qty'],
            ['key' => 'available_qty', 'label' => 'Available']
        ];

        return [
            'source' => 'library_books',
            'doc_type' => $docType,
            'title' => 'Library Book Inventory',
            'subtitle' => 'Export Data',
            'institution_name' => $institutionName,
            'filename' => 'library_books_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Total Titles', 'value' => (string)count($rows)],
            ],
            'pdf_columns' => $columns,
            'filters' => $params
        ];
    }

    private function resolveLibraryTransactionsData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/LibraryService.php');
        $filters = [
            'search' => $params['search'] ?? '',
            'status' => $params['status'] ?? '',
            'page' => 1,
            'per_page' => 2000
        ];
        $catalog = LibraryService::getTransactionsList($this->conn, $this->institutionId, $filters);
        $rows = $catalog['transactions'] ?? [];

        $columns = [
            ['key' => 'id', 'label' => 'Txn ID'],
            ['key' => 'book_title', 'label' => 'Book Title'],
            ['key' => 'borrower_name', 'label' => 'Borrower Name'],
            ['key' => 'borrower_type', 'label' => 'Borrower Type'],
            ['key' => 'issue_date', 'label' => 'Issue Date'],
            ['key' => 'due_date', 'label' => 'Due Date'],
            ['key' => 'fine_amount', 'label' => 'Fines'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status']
        ];

        return [
            'source' => 'library_transactions',
            'doc_type' => $docType,
            'title' => 'Library Transactions',
            'subtitle' => 'Export Data',
            'institution_name' => $institutionName,
            'filename' => 'library_transactions_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Total Transactions', 'value' => (string)count($rows)],
            ],
            'pdf_columns' => $columns,
            'filters' => $params
        ];
    }

    private function resolveLibraryAnalyticsData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/LibraryService.php');
        $reportData = LibraryService::getAnalyticalReportData($this->conn, $this->institutionId);
        $kpi = $reportData['kpi'] ?? [];
        $rows = $reportData['recent_tx'] ?? [];

        foreach ($rows as &$row) {
            $row['book_title'] = $row['title'] ?? '';
        }

        $columns = [
            ['key' => 'id', 'label' => 'Txn ID'],
            ['key' => 'book_title', 'label' => 'Book Title'],
            ['key' => 'borrower_name', 'label' => 'Borrower Name'],
            ['key' => 'borrower_type', 'label' => 'Borrower Type'],
            ['key' => 'issue_date', 'label' => 'Issue Date'],
            ['key' => 'due_date', 'label' => 'Due Date'],
            ['key' => 'fine_amount', 'label' => 'Fines'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status']
        ];

        return [
            'source' => 'library_analytics',
            'doc_type' => $docType,
            'title' => 'Library Analytical Report',
            'subtitle' => 'Recent Transactions Export',
            'institution_name' => $institutionName,
            'filename' => 'library_analytics_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Total Books', 'value' => (string)($kpi['total_books'] ?? 0)],
                ['label' => 'Active Loans', 'value' => (string)($kpi['active_loans'] ?? 0)],
                ['label' => 'Overdue', 'value' => (string)($kpi['overdue_books'] ?? 0)]
            ],
            'pdf_columns' => $columns,
            'filters' => $params
        ];
    }

    private function resolveStaffPayrollData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/StaffService.php');
        $rows = StaffService::getPayrollExportData($this->conn, $this->institutionId);

        $columns = [
            ['key' => 'id', 'label' => 'ID'],
            ['key' => 'staff_name', 'label' => 'Staff Name'],
            ['key' => 'staff_role', 'label' => 'Role'],
            ['key' => 'payment_date', 'label' => 'Date'],
            ['key' => 'net_salary', 'label' => 'Net Salary'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status']
        ];

        foreach ($rows as &$row) {
            $row['payment_date'] = date('Y-m-d', strtotime($row['payment_date'] ?? $row['created_at']));
            $row['net_salary'] = number_format((float)$row['net_salary'], 2);
        }

        return [
            'source' => 'staff_payroll',
            'doc_type' => $docType,
            'title' => 'Staff Payroll Report',
            'subtitle' => 'Export Data',
            'institution_name' => $institutionName,
            'filename' => 'staff_payroll_' . date('Y-m-d_His'),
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
}
