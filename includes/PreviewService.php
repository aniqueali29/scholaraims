<?php
/**
 * ScholarAIMS - Unified Document & Data Preview Service
 * Thin domain service for preparing interactive document & data previews.
 */

require_once(__DIR__ . '/FeeService.php');
require_once(__DIR__ . '/HomeworkService.php');
require_once(__DIR__ . '/AdmissionFormVoucherService.php');
require_once(__DIR__ . '/AdmissionReportsService.php');
require_once(__DIR__ . '/AdmissionsComparisonService.php');
require_once(__DIR__ . '/AdmissionWorkflowReportService.php');
require_once(__DIR__ . '/SbteRegistrationService.php');
require_once(__DIR__ . '/PerformanceService.php');
require_once(__DIR__ . '/AuditEventService.php');
require_once(__DIR__ . '/FeeReportService.php');
require_once(__DIR__ . '/StudentFeePositionXlsxExportService.php');
require_once(__DIR__ . '/app_context.php');

class PreviewService {
    private const QUIZ_PDF_PREVIEW_LIMIT = 2000;
    private const QUIZ_CSV_PREVIEW_LIMIT = 5000;
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $timezone;
    private ?AuditEventWriterInterface $auditWriter;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $timezone = null, ?AuditEventWriterInterface $auditWriter = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->timezone = $timezone ?? new DateTimeZone('Asia/Karachi');
        $this->auditWriter = $auditWriter;
    }

    /**
     * Resolve Preview Payload for Whitelisted Sources
     */
    public function resolvePreviewData(string $source, string $docType, array $params, string $institutionName): ?array {
        $allowedSources = ['invoices', 'fee_reports', 'fee_heads', 'trial_balance', 'cash_book', 'bank_book', 'voucher_summary', 'fee_reconciliation', 'receivable_aging', 'performance', 'student_record', 'attendance_records', 'global_attendance', 'global_session_details', 'homework_submissions', 'quiz_results', 'students_directory', 'alumni_directory', 'admission_form_vouchers', 'admission_reports', 'admissions_comparison', 'admission_workflow', 'sbte_registration_reports', 'sbte_registration_summary', 'admissions', 'library_books', 'library_transactions', 'library_analytics', 'staff_payroll', 'finance_rollup', 'student_credentials', 'audit_logs'];
        if (!in_array($source, $allowedSources, true)) {
            return null;
        }

        if (in_array($source, ['global_attendance','global_session_details','attendance_records'], true)) {
            if (!$this->activeSessionId || $this->activeSessionId < 1) throw new InvalidArgumentException('Select an academic session.');
            $params['session_id'] = $this->activeSessionId;
        }
        $docType = strtolower($docType);
        if (!in_array($docType, ['pdf', 'csv', 'workbook'], true)) {
            return null;
        }
        if (in_array($source, ['global_attendance', 'global_session_details'], true)
            && !hasInstitutionWideScannerScope()) {
            return null;
        }

        switch ($source) {
            case 'invoices':
                return $this->resolveInvoicesData($docType, $params, $institutionName);
            case 'fee_reports':
                return $this->resolveFeeReportsData($docType, $params, $institutionName);
            case 'fee_heads':
                return $this->resolveFeeHeadsData($docType, $params, $institutionName);
            case 'trial_balance':
                return $this->resolveTrialBalanceData($docType, $params, $institutionName);
            case 'cash_book':
                return $this->resolveCashBookData($docType, $params, $institutionName);
            case 'bank_book':
                return $this->resolveBankBookData($docType, $params, $institutionName);
            case 'voucher_summary':
                return $this->resolveVoucherSummaryData($docType, $params, $institutionName);
            case 'fee_reconciliation':
                return $this->resolveFeeReconciliationData($docType, $params, $institutionName);
            case 'receivable_aging':
                return $this->resolveReceivableAgingData($docType, $params, $institutionName);
            case 'performance':
                return $this->resolvePerformanceData($docType, $params, $institutionName);
            case 'student_record':
                return $this->resolveStudentRecordData($docType, $params, $institutionName);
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
            case 'alumni_directory':
                return $this->resolveAlumniDirectoryData($docType, $params, $institutionName);
            case 'admission_form_vouchers':
                return $this->resolveAdmissionFormVouchersData($docType, $params, $institutionName);
            case 'admission_reports':
                return $this->resolveAdmissionReportsData($docType, $params, $institutionName);
            case 'admissions_comparison':
                return $this->resolveAdmissionsComparisonData($docType, $params, $institutionName);
            case 'admission_workflow':
                return $this->resolveAdmissionWorkflowData($docType, $params, $institutionName);
            case 'sbte_registration_reports':
                return $this->resolveSbteRegistrationReportData($docType, $params, $institutionName);
            case 'sbte_registration_summary':
                return $this->resolveSbteRegistrationSummaryData($docType, $params, $institutionName);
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
            case 'finance_rollup':
                return $this->resolveFinanceRollupData($docType, $params, $institutionName);
            case 'student_credentials':
                return $this->resolveStudentCredentialsData($docType, $params, $institutionName);
            case 'audit_logs':
                return $this->resolveAuditLogsData($docType, $params, $institutionName);
            default:
                return null;
        }
    }

    /**
     * Resolve Invoices Preview Payload
     */
    private function resolveInvoicesData(string $docType, array $params, string $institutionName): array {
        $feeService = new FeeService($this->conn, $this->institutionId);
        $rowLimit = $docType === 'csv' ? 50000 : 2000;
        $invoices = $feeService->getInvoicesForExport($params, $rowLimit + 1);
        if (count($invoices) > $rowLimit) {
            $message = $docType === 'csv'
                ? 'This CSV export contains more than 50,000 rows. Narrow the filters before exporting.'
                : 'This PDF preview contains more than 2,000 rows. Narrow the filters or use the CSV export.';
            throw new RuntimeException($message);
        }

        $recordType = (string)($params['f_type'] ?? 'all');
        $emptyMessage = in_array($recordType, ['transfer', 'shift_transfer', 'technology_transfer'], true)
            ? 'No issued transfer-fee invoices were found for the selected filters. Configured fee templates are not invoice records.'
            : 'No records found for these filters.';
        $totalAmount = 0.0;
        $totalPaid = 0.0;
        $totalBalance = 0.0;
        $invoiceRowCount = 0;
        $formRowCount = 0;
        $studentIds = [];
        foreach ($invoices as $invoiceIndex => $inv) {
            $invoices[$invoiceIndex]['title'] = formatDisplayPeriodText($inv['title'] ?? '');
            $totalAmount += floatval($inv['total_amount'] ?? 0);
            $totalPaid += floatval($inv['paid_amount'] ?? 0);
            $totalBalance += floatval($inv['balance_amount'] ?? 0);
            if (str_starts_with((string)($inv['id'] ?? ''), 'F-')) {
                $formRowCount++;
            } else {
                $invoiceRowCount++;
                $studentId = (int)($inv['student_id'] ?? 0);
                if ($studentId > 0) $studentIds[$studentId] = true;
            }
        }
        $uniqueStudentCount = count($studentIds);
        $sourceInvoiceRowCount = $invoiceRowCount;
        if ($recordType !== 'admission_forms') {
            $invoices = self::groupInvoiceRowsByStudent($invoices);
        }
        $invoices = self::sortInvoiceRowsChronologically($invoices);
        $recordLabel = $recordType === 'admission_forms' ? 'form records' : ($recordType === 'student_invoices' ? 'student rows' : 'records');
        $recordContext = $recordType === 'student_invoices'
            ? $uniqueStudentCount . ' students • ' . $sourceInvoiceRowCount . ' invoices combined'
            : implode(' • ', array_filter([
                $invoiceRowCount > 0 ? $invoiceRowCount . ' invoices' : null,
                $formRowCount > 0 ? $formRowCount . ' forms' : null,
                $uniqueStudentCount > 0 ? $uniqueStudentCount . ' students' : null,
            ]));

        // Columns definition for CSV spreadsheet grid preview
        $columns = [
            ['key' => 'id', 'label' => 'Ref ID'],
            ['key' => 'consumer_number', 'label' => 'Consumer #'],
            ['key' => 'session_name', 'label' => 'Session'],
            ['key' => 'title', 'label' => 'Fee Title'],
            ['key' => 'student_name', 'label' => 'Student Name'],
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'prog_name', 'label' => 'Technology / Dept'],
            ['key' => 'contract_gross_amount', 'label' => 'Package Gross', 'type' => 'currency'],
            ['key' => 'total_amount', 'label' => 'Total Amount', 'type' => 'currency'],
            ['key' => 'contract_discount_amount', 'label' => 'Package Concession / Discount', 'type' => 'currency'],
            ['key' => 'concession_rate', 'label' => 'Concession / Discount Rate'],
            ['key' => 'concession_policy', 'label' => 'Concession / Discount Policy'],
            ['key' => 'discount_amount', 'label' => 'Concession / Discount', 'type' => 'currency'],
            ['key' => 'discount_reason', 'label' => 'Concession Reason'],
            ['key' => 'paid_amount', 'label' => 'Paid Amount', 'type' => 'currency'],
            ['key' => 'balance_amount', 'label' => 'Balance', 'type' => 'currency'],
            ['key' => 'account_status', 'label' => 'Account Status', 'type' => 'status'],
            ['key' => 'status', 'label' => 'Invoice Status', 'type' => 'status'],
            ['key' => 'due_date', 'label' => 'Due Date', 'type' => 'date'],
            ['key' => 'created_at', 'label' => 'Created Date', 'type' => 'datetime']
        ];
        $columns = self::selectExportColumns($columns, $params['export_columns'] ?? null);

        return [
            'source' => 'invoices',
            'doc_type' => $docType,
            'title' => 'Fee Invoices Report',
            'subtitle' => 'Financial Records & Payment Summary' . ($uniqueStudentCount > 0 ? ' • ' . $uniqueStudentCount . ' unique students' : ''),
            'institution_name' => $institutionName,
            'filename' => 'fee_invoices_export_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $invoices,
            'total_records' => count($invoices),
            'record_label' => $recordLabel,
            'record_context' => $recordContext,
            'empty_message' => $emptyMessage,
            'metrics' => [
                'total_amount' => $totalAmount,
                'total_paid' => $totalPaid,
                'total_balance' => $totalBalance
            ],
            'summary_cards' => [
                ['label' => $recordType === 'admission_forms' ? 'Form Records' : ($recordType === 'student_invoices' ? 'Student Rows' : 'Export Rows'), 'value' => (string)count($invoices)],
                ['label' => 'Total Billed', 'value' => INST_CURRENCY_SYMBOL . ' ' . number_format($totalAmount, 2)],
                ['label' => 'Total Collected', 'value' => INST_CURRENCY_SYMBOL . ' ' . number_format($totalPaid, 2), 'class' => 'text-positive'],
                ['label' => 'Balance Due', 'value' => INST_CURRENCY_SYMBOL . ' ' . number_format($totalBalance, 2), 'class' => 'text-danger'],
            ],
            'pdf_columns' => $columns,
            'filters' => $params
        ];
    }

    /**
     * Keep one export row per student while retaining every invoice as a compact
     * title/amount breakdown. Admission-form rows remain independent records.
     */
    private static function groupInvoiceRowsByStudent(array $rows): array {
        $result = [];
        $studentPositions = [];
        $details = [];
        $currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';

        foreach ($rows as $row) {
            $studentId = (int)($row['student_id'] ?? 0);
            $isForm = str_starts_with((string)($row['id'] ?? ''), 'F-');
            if ($studentId <= 0 || $isForm) {
                $result[] = $row;
                continue;
            }

            if (!isset($studentPositions[$studentId])) {
                $studentPositions[$studentId] = count($result);
                $result[] = $row;
                $details[$studentId] = [
                    'ids' => [], 'consumers' => [], 'titles' => [], 'plain_titles' => [], 'reasons' => [],
                    'policies' => [], 'rates' => [], 'due_dates' => [], 'created_dates' => [],
                ];
                $position = $studentPositions[$studentId];
                $result[$position]['total_amount'] = 0.0;
                $result[$position]['paid_amount'] = 0.0;
                $result[$position]['balance_amount'] = 0.0;
                $result[$position]['discount_amount'] = 0.0;
                $result[$position]['contract_gross_amount'] = 0.0;
                $result[$position]['contract_discount_amount'] = 0.0;
                $result[$position]['invoice_count'] = 0;
            }

            $position = $studentPositions[$studentId];
            $result[$position]['total_amount'] += (float)($row['total_amount'] ?? 0);
            $result[$position]['paid_amount'] += (float)($row['paid_amount'] ?? 0);
            $result[$position]['balance_amount'] += (float)($row['balance_amount'] ?? 0);
            $result[$position]['discount_amount'] += (float)($row['discount_amount'] ?? 0);
            $result[$position]['contract_gross_amount'] = max(
                (float)$result[$position]['contract_gross_amount'],
                (float)($row['contract_gross_amount'] ?? 0)
            );
            $result[$position]['contract_discount_amount'] = max(
                (float)$result[$position]['contract_discount_amount'],
                (float)($row['contract_discount_amount'] ?? 0)
            );
            $result[$position]['invoice_count']++;
            $result[$position]['status'] = (string)($row['account_status'] ?? $result[$position]['status'] ?? $row['status'] ?? 'unpaid');
            $result[$position]['account_status'] = $result[$position]['status'];

            $details[$studentId]['ids'][] = (string)($row['id'] ?? '');
            $details[$studentId]['consumers'][] = (string)($row['consumer_number'] ?? '');
            $details[$studentId]['titles'][] = trim((string)($row['title'] ?? 'Invoice'))
                . ' (' . $currencySymbol . ' ' . number_format((float)($row['total_amount'] ?? 0), 2) . ')';
            $details[$studentId]['plain_titles'][] = trim((string)($row['title'] ?? 'Invoice'));
            foreach (['discount_reason' => 'reasons', 'concession_policy' => 'policies', 'concession_rate' => 'rates'] as $key => $bucket) {
                $value = trim((string)($row[$key] ?? ''));
                if ($value !== '' && !in_array($value, $details[$studentId][$bucket], true)) {
                    $details[$studentId][$bucket][] = $value;
                }
            }
            if (!empty($row['due_date'])) $details[$studentId]['due_dates'][] = (string)$row['due_date'];
            if (!empty($row['created_at'])) $details[$studentId]['created_dates'][] = (string)$row['created_at'];
        }

        foreach ($studentPositions as $studentId => $position) {
            $detail = $details[$studentId];
            $result[$position]['id'] = implode(' / ', array_values(array_unique(array_filter($detail['ids']))));
            $result[$position]['consumer_number'] = implode(' / ', array_values(array_unique(array_filter($detail['consumers']))));
            $result[$position]['title'] = (int)$result[$position]['invoice_count'] > 1
                ? implode('; ', $detail['titles'])
                : (string)($detail['plain_titles'][0] ?? 'Invoice');
            $result[$position]['discount_reason'] = implode('; ', $detail['reasons']);
            $result[$position]['concession_policy'] = implode('; ', $detail['policies']);
            $result[$position]['concession_rate'] = implode('; ', $detail['rates']);
            if ($detail['due_dates']) $result[$position]['due_date'] = min($detail['due_dates']);
            if ($detail['created_dates']) $result[$position]['created_at'] = min($detail['created_dates']);
        }

        return $result;
    }

    /**
     * Present export rows as a continuous oldest-to-newest series.
     */
    private static function sortInvoiceRowsChronologically(array $rows): array {
        usort($rows, static function (array $left, array $right): int {
            $leftDate = trim((string)($left['created_at'] ?? ''));
            $rightDate = trim((string)($right['created_at'] ?? ''));
            if ($leftDate === $rightDate) {
                return strnatcasecmp((string)($left['id'] ?? ''), (string)($right['id'] ?? ''));
            }
            if ($leftDate === '') return 1;
            if ($rightDate === '') return -1;
            return strcmp($leftDate, $rightDate);
        });
        return $rows;
    }

    /**
     * Keep invoice exports restricted to the report's declared column schema.
     */
    private static function selectExportColumns(array $columns, mixed $selection): array {
        if ($selection === null || $selection === '' || $selection === []) {
            return $columns;
        }

        $requested = is_array($selection) ? $selection : explode(',', (string)$selection);
        $requestedKeys = [];
        foreach ($requested as $key) {
            $key = trim((string)$key);
            if ($key !== '') {
                $requestedKeys[$key] = true;
            }
        }

        $selected = array_values(array_filter(
            $columns,
            static fn(array $column): bool => isset($requestedKeys[(string)($column['key'] ?? '')])
        ));

        if ($selected === []) {
            throw new InvalidArgumentException('Select at least one valid column to export.');
        }

        return $selected;
    }

    /**
     * Resolve Fee Reports Preview Payload
     */
    private function resolveFeeReportsData(string $docType, array $params, string $institutionName): array {
        if ($docType === 'workbook') {
            return $this->resolveFeeWorkbookData($params, $institutionName);
        }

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

    private function resolveFeeWorkbookData(array $params, string $institutionName): array
    {
        $reportType = strtolower(trim((string)($params['workbook_type'] ?? '')));
        $definitions = [
            'student_fee_position' => ['title' => 'Consolidated Student Fee Position', 'filename' => 'student-fee-position', 'action' => 'export_student_fee_position_xlsx', 'columns' => 'export_columns'],
            'student_receivables_master' => ['title' => 'Student Receivables Master Register', 'filename' => 'student-receivables-master', 'action' => 'export_student_receivables_master_xlsx', 'columns' => 'master_columns'],
            'collections_reconciliation' => ['title' => 'Collections & Bank Reconciliation', 'filename' => 'collections-bank-reconciliation', 'action' => 'export_collections_reconciliation_xlsx', 'columns' => ''],
            'outstanding_aging' => ['title' => 'Outstanding Receivables & Aging', 'filename' => 'outstanding-receivables-aging', 'action' => 'export_outstanding_aging_xlsx', 'columns' => ''],
        ];
        if (!isset($definitions[$reportType])) {
            throw new InvalidArgumentException('Invalid fee report preview requested.');
        }

        $filters = [
            'date_basis' => (string)($params['position_date_basis'] ?? 'issue'),
            'start_date' => (string)($params['position_start_date'] ?? ''),
            'end_date' => (string)($params['position_end_date'] ?? ''),
            'status' => (string)($params['position_status'] ?? 'all'),
            'technology_id' => (int)($params['position_technology_id'] ?? 0),
            'shift' => (string)($params['position_shift'] ?? 'all'),
            'academic_year' => (string)($params['position_academic_year'] ?? 'all'),
            'search' => (string)($params['position_search'] ?? ''),
            'timezone' => $this->timezone->getName(),
        ];
        $report = FeeReportService::getStudentFeePositionReport(
            $this->conn,
            $this->institutionId,
            $this->activeSessionId,
            $filters
        );

        $sessionName = 'All Sessions';
        if ($this->activeSessionId !== null) {
            $stmt = $this->conn->prepare('SELECT COALESCE(NULLIF(session_name, \'\'), name) FROM academic_sessions WHERE institution_id = ? AND id = ? LIMIT 1');
            $stmt->bind_param('ii', $this->institutionId, $this->activeSessionId);
            $stmt->execute();
            $sessionName = (string)($stmt->get_result()->fetch_row()[0] ?? ('Session #' . $this->activeSessionId));
            $stmt->close();
        }

        $columnField = $definitions[$reportType]['columns'];
        $selectedColumns = $columnField !== '' && isset($params[$columnField]) && is_array($params[$columnField])
            ? array_values(array_filter($params[$columnField], 'is_string'))
            : [];
        $sheets = StudentFeePositionXlsxExportService::previewSheets(
            $reportType,
            $report,
            $institutionName,
            $sessionName,
            $selectedColumns
        );

        $downloadFields = [
            'action' => $definitions[$reportType]['action'],
            'ajax' => '1',
            'csrf_token' => (string)($_SESSION['csrf_token'] ?? ''),
            'session_id' => (string)($params['session_id'] ?? 'all'),
            'position_date_basis' => $filters['date_basis'],
            'position_start_date' => $filters['start_date'],
            'position_end_date' => $filters['end_date'],
            'position_status' => $filters['status'],
            'position_technology_id' => (string)$filters['technology_id'],
            'position_shift' => $filters['shift'],
            'position_academic_year' => $filters['academic_year'],
            'position_search' => $filters['search'],
        ];
        if ($columnField !== '') {
            $downloadFields[$columnField] = $selectedColumns;
        }

        $firstSheet = $sheets[0] ?? ['headers' => [], 'data' => []];
        return [
            'source' => 'fee_reports',
            'doc_type' => 'workbook',
            'title' => $definitions[$reportType]['title'],
            'subtitle' => $sessionName . ' • Live portal preview',
            'institution_name' => $institutionName,
            'filename' => $definitions[$reportType]['filename'] . '-' . date('Ymd-His'),
            'columns' => array_map(static fn(string $label, int $index): array => ['key' => $index, 'label' => $label], $firstSheet['headers'], array_keys($firstSheet['headers'])),
            'rows' => $firstSheet['data'],
            'total_records' => count($firstSheet['data']),
            'filters' => $filters,
            'workbook_sheets' => $sheets,
            'workbook_download' => [
                'action' => getAppBaseUrl() . 'student_management/fee_reports.php',
                'fields' => $downloadFields,
            ],
        ];
    }

    /**
     * Resolve Fee Heads & Category Analytics Preview Payload
     */
    private function resolveFeeHeadsData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/FeeService.php');
        $filterPreset = $params['filter'] ?? 'this_month';
        $startDate = $params['start_date'] ?? '';
        $endDate = $params['end_date'] ?? '';

        $report = FeeService::getPaymentReport(
            $this->conn,
            $this->institutionId,
            $this->activeSessionId,
            $filterPreset,
            $startDate,
            $endDate,
            $this->timezone
        );

        $titles = $report['invoice_titles'] ?? [];
        $summary = $report['fee_heads_summary'] ?? [];

        $sanitizedRows = [];
        foreach ($titles as $row) {
            $headTitle = (string)($row['title'] ?? '');
            // Formula sanitization defense-in-depth on server-side
            if (preg_match('/^[=\+\-\@\t\r]/', $headTitle)) {
                $headTitle = "'" . $headTitle;
            }
            $sanitizedRows[] = [
                'fee_head'        => $headTitle,
                'category_badge'  => $row['category_badge'] ?? 'General',
                'invoice_count'   => (int)($row['invoice_count'] ?? 0),
                'total_billed'    => (float)($row['total_billed'] ?? 0),
                'total_discount'  => (float)($row['total_discount'] ?? 0),
                'net_billed'      => (float)($row['net_billed'] ?? 0),
                'total_paid'      => (float)($row['total_paid'] ?? 0),
                'total_balance'   => (float)($row['total_balance'] ?? 0),
                'collection_rate' => number_format((float)($row['collection_rate'] ?? 0), 1) . '%',
            ];
        }

        $columns = [
            ['key' => 'fee_head', 'label' => 'Fee Head / Title'],
            ['key' => 'category_badge', 'label' => 'Category'],
            ['key' => 'invoice_count', 'label' => 'Invoices'],
            ['key' => 'total_billed', 'label' => 'Gross Billed', 'type' => 'currency'],
            ['key' => 'total_discount', 'label' => 'Discounts', 'type' => 'currency'],
            ['key' => 'net_billed', 'label' => 'Net Billed', 'type' => 'currency'],
            ['key' => 'total_paid', 'label' => 'Paid to Date', 'type' => 'currency'],
            ['key' => 'total_balance', 'label' => 'Outstanding', 'type' => 'currency'],
            ['key' => 'collection_rate', 'label' => 'Collection Rate'],
        ];

            $currSym = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR';
            return [
                'source' => 'fee_heads',
                'doc_type' => $docType,
                'title' => 'Fee Heads & Category Analytics',
                'subtitle' => ($report['display_range'] ?? 'Summary') . ' (' . ($summary['itemization_basis'] ?? 'Itemized Ledger') . ')',
                'institution_name' => $institutionName,
                'filename' => 'fee_heads_analytics_' . date('Y-m-d_His'),
                'columns' => $columns,
                'rows' => $sanitizedRows,
                'total_records' => count($sanitizedRows),
                'metrics' => [
                    'total_billed'   => (float)($summary['total_billed'] ?? 0),
                    'total_discount' => (float)($summary['total_discount'] ?? 0),
                    'net_billed'     => (float)($summary['net_billed'] ?? 0),
                    'total_paid'     => (float)($summary['total_paid'] ?? 0),
                    'total_balance'  => (float)($summary['total_balance'] ?? 0),
                ],
                'summary_cards' => [
                    ['label' => 'Fee Heads', 'value' => (string)($summary['total_categories'] ?? count($titles))],
                    ['label' => 'Net Billed', 'value' => $currSym . ' ' . number_format((float)($summary['net_billed'] ?? 0), 2)],
                    ['label' => 'Paid to Date', 'value' => $currSym . ' ' . number_format((float)($summary['total_paid'] ?? 0), 2), 'class' => 'text-positive'],
                    ['label' => 'Outstanding', 'value' => $currSym . ' ' . number_format((float)($summary['total_balance'] ?? 0), 2), 'class' => 'text-danger'],
                ],
                'pdf_columns' => $columns,
                'filters' => $params
            ];
    }

    /**
     * Resolve Trial Balance Preview Payload (Phase 5)
     */
    private function resolveTrialBalanceData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/DaybookService.php');
        $startDate = !empty($params['start_date']) ? $params['start_date'] : (!empty($params['custom_start']) ? $params['custom_start'] : null);
        $endDate = !empty($params['end_date']) ? $params['end_date'] : (!empty($params['custom_end']) ? $params['custom_end'] : null);

        $daybook = new DaybookService($this->conn, $this->institutionId);
        $tb = $daybook->getTrialBalance($startDate, $endDate);

        $sanitizedRows = [];
        foreach ($tb['accounts'] as $acc) {
            $code = (string)($acc['account_code'] ?? '');
            $name = (string)($acc['account_name'] ?? '');
            if (preg_match('/^[=\+\-\@\t\r]/', $code)) $code = "'" . $code;
            if (preg_match('/^[=\+\-\@\t\r]/', $name)) $name = "'" . $name;

            $sanitizedRows[] = [
                'account_code'     => $code,
                'account_name'     => $name,
                'account_type'     => strtoupper((string)$acc['account_type']),
                'normal_balance'   => ucfirst((string)$acc['normal_balance']),
                'starting_balance' => (float)$acc['starting_balance'],
                'debit'            => (float)$acc['debit'],
                'credit'           => (float)$acc['credit'],
                'closing_balance'  => (float)$acc['closing_balance'],
            ];
        }

        $columns = [
            ['key' => 'account_code', 'label' => 'Account Code'],
            ['key' => 'account_name', 'label' => 'Account Name'],
            ['key' => 'account_type', 'label' => 'Type'],
            ['key' => 'normal_balance', 'label' => 'Normal Balance'],
            ['key' => 'starting_balance', 'label' => 'Starting Balance', 'type' => 'currency'],
            ['key' => 'debit', 'label' => 'Period Debit', 'type' => 'currency'],
            ['key' => 'credit', 'label' => 'Period Credit', 'type' => 'currency'],
            ['key' => 'closing_balance', 'label' => 'Closing Balance', 'type' => 'currency'],
        ];

        $currSym = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR';
        return [
            'source'           => 'trial_balance',
            'doc_type'         => $docType,
            'title'            => 'Trial Balance Report',
            'subtitle'         => ($startDate && $endDate ? "$startDate to $endDate" : 'All Posted Periods') . ($tb['is_balanced'] ? ' (Reconciled)' : ' (Imbalanced)'),
            'institution_name' => $institutionName,
            'filename'         => 'trial_balance_' . date('Y-m-d_His'),
            'columns'          => $columns,
            'rows'             => $sanitizedRows,
            'total_records'    => count($sanitizedRows),
            'metrics'          => [
                'total_debit'  => (float)$tb['total_debit'],
                'total_credit' => (float)$tb['total_credit'],
                'difference'   => (float)$tb['difference'],
            ],
            'summary_cards'    => [
                ['label' => 'Total Accounts', 'value' => (string)count($sanitizedRows)],
                ['label' => 'Total Debits', 'value' => $currSym . ' ' . number_format((float)$tb['total_debit'], 2)],
                ['label' => 'Total Credits', 'value' => $currSym . ' ' . number_format((float)$tb['total_credit'], 2)],
                ['label' => 'Status', 'value' => $tb['is_balanced'] ? 'Balanced' : 'Imbalance (' . $currSym . ' ' . number_format($tb['difference'], 2) . ')', 'class' => $tb['is_balanced'] ? 'text-positive' : 'text-danger'],
            ],
            'pdf_columns'      => $columns,
            'filters'          => $params
        ];
    }

    /**
     * Resolve Cash Book Preview Payload (Phase 5)
     */
    private function resolveCashBookData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/DaybookService.php');
        $startDate = !empty($params['start_date']) ? $params['start_date'] : (!empty($params['custom_start']) ? $params['custom_start'] : null);
        $endDate = !empty($params['end_date']) ? $params['end_date'] : (!empty($params['custom_end']) ? $params['custom_end'] : null);

        $daybook = new DaybookService($this->conn, $this->institutionId);
        $cb = $daybook->getCashBook($startDate, $endDate);

        $sanitizedRows = [];
        foreach ($cb['entries'] as $entry) {
            $vNo = (string)($entry['voucher_no'] ?? '');
            $counter = (string)($entry['counter_account'] ?? '');
            $desc = (string)($entry['description'] ?? '');
            if (preg_match('/^[=\+\-\@\t\r]/', $vNo)) $vNo = "'" . $vNo;
            if (preg_match('/^[=\+\-\@\t\r]/', $counter)) $counter = "'" . $counter;
            if (preg_match('/^[=\+\-\@\t\r]/', $desc)) $desc = "'" . $desc;

            $sanitizedRows[] = [
                'entry_date'      => $entry['entry_date'],
                'voucher_no'      => $vNo,
                'type'            => $entry['voucher_type_code'],
                'counter_account' => $counter,
                'description'     => $desc,
                'receipt_amount'  => (float)$entry['receipt_amount'],
                'payment_amount'  => (float)$entry['payment_amount'],
                'running_balance' => (float)$entry['running_balance'],
            ];
        }

        $columns = [
            ['key' => 'entry_date', 'label' => 'Date'],
            ['key' => 'voucher_no', 'label' => 'Voucher #'],
            ['key' => 'type', 'label' => 'Type'],
            ['key' => 'counter_account', 'label' => 'Particulars'],
            ['key' => 'description', 'label' => 'Narration'],
            ['key' => 'receipt_amount', 'label' => 'Receipt (Dr)', 'type' => 'currency'],
            ['key' => 'payment_amount', 'label' => 'Payment (Cr)', 'type' => 'currency'],
            ['key' => 'running_balance', 'label' => 'Running Balance', 'type' => 'currency'],
        ];

        $currSym = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR';
        return [
            'source'           => 'cash_book',
            'doc_type'         => $docType,
            'title'            => 'Cash Book Report',
            'subtitle'         => ($startDate && $endDate ? "$startDate to $endDate" : 'All Cash Movement'),
            'institution_name' => $institutionName,
            'filename'         => 'cash_book_' . date('Y-m-d_His'),
            'columns'          => $columns,
            'rows'             => $sanitizedRows,
            'total_records'    => count($sanitizedRows),
            'metrics'          => [
                'opening_balance' => (float)$cb['opening_balance'],
                'total_receipts'  => (float)$cb['total_receipts'],
                'total_payments'  => (float)$cb['total_payments'],
                'closing_balance' => (float)$cb['closing_balance'],
            ],
            'summary_cards'    => [
                ['label' => 'Opening Balance', 'value' => $currSym . ' ' . number_format((float)$cb['opening_balance'], 2)],
                ['label' => 'Total Receipts', 'value' => $currSym . ' ' . number_format((float)$cb['total_receipts'], 2), 'class' => 'text-positive'],
                ['label' => 'Total Payments', 'value' => $currSym . ' ' . number_format((float)$cb['total_payments'], 2), 'class' => 'text-danger'],
                ['label' => 'Closing Balance', 'value' => $currSym . ' ' . number_format((float)$cb['closing_balance'], 2)],
            ],
            'pdf_columns'      => $columns,
            'filters'          => $params
        ];
    }

    /**
     * Resolve Bank Book Preview Payload (Phase 5)
     */
    private function resolveBankBookData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/DaybookService.php');
        $startDate = !empty($params['start_date']) ? $params['start_date'] : (!empty($params['custom_start']) ? $params['custom_start'] : null);
        $endDate = !empty($params['end_date']) ? $params['end_date'] : (!empty($params['custom_end']) ? $params['custom_end'] : null);

        $daybook = new DaybookService($this->conn, $this->institutionId);
        $bb = $daybook->getBankBook($startDate, $endDate);

        $sanitizedRows = [];
        foreach ($bb['entries'] as $entry) {
            $vNo = (string)($entry['voucher_no'] ?? '');
            $counter = (string)($entry['counter_account'] ?? '');
            $desc = (string)($entry['description'] ?? '');
            if (preg_match('/^[=\+\-\@\t\r]/', $vNo)) $vNo = "'" . $vNo;
            if (preg_match('/^[=\+\-\@\t\r]/', $counter)) $counter = "'" . $counter;
            if (preg_match('/^[=\+\-\@\t\r]/', $desc)) $desc = "'" . $desc;

            $sanitizedRows[] = [
                'entry_date'      => $entry['entry_date'],
                'voucher_no'      => $vNo,
                'type'            => $entry['voucher_type_code'],
                'counter_account' => $counter,
                'description'     => $desc,
                'receipt_amount'  => (float)$entry['receipt_amount'],
                'payment_amount'  => (float)$entry['payment_amount'],
                'running_balance' => (float)$entry['running_balance'],
            ];
        }

        $columns = [
            ['key' => 'entry_date', 'label' => 'Date'],
            ['key' => 'voucher_no', 'label' => 'Voucher #'],
            ['key' => 'type', 'label' => 'Type'],
            ['key' => 'counter_account', 'label' => 'Particulars'],
            ['key' => 'description', 'label' => 'Narration'],
            ['key' => 'receipt_amount', 'label' => 'Receipt (Dr)', 'type' => 'currency'],
            ['key' => 'payment_amount', 'label' => 'Payment (Cr)', 'type' => 'currency'],
            ['key' => 'running_balance', 'label' => 'Running Balance', 'type' => 'currency'],
        ];

        $currSym = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR';
        return [
            'source'           => 'bank_book',
            'doc_type'         => $docType,
            'title'            => 'Bank Book Report',
            'subtitle'         => ($startDate && $endDate ? "$startDate to $endDate" : 'All Bank Movement'),
            'institution_name' => $institutionName,
            'filename'         => 'bank_book_' . date('Y-m-d_His'),
            'columns'          => $columns,
            'rows'             => $sanitizedRows,
            'total_records'    => count($sanitizedRows),
            'metrics'          => [
                'opening_balance' => (float)$bb['opening_balance'],
                'total_receipts'  => (float)$bb['total_receipts'],
                'total_payments'  => (float)$bb['total_payments'],
                'closing_balance' => (float)$bb['closing_balance'],
            ],
            'summary_cards'    => [
                ['label' => 'Opening Balance', 'value' => $currSym . ' ' . number_format((float)$bb['opening_balance'], 2)],
                ['label' => 'Total Receipts', 'value' => $currSym . ' ' . number_format((float)$bb['total_receipts'], 2), 'class' => 'text-positive'],
                ['label' => 'Total Payments', 'value' => $currSym . ' ' . number_format((float)$bb['total_payments'], 2), 'class' => 'text-danger'],
                ['label' => 'Closing Balance', 'value' => $currSym . ' ' . number_format((float)$bb['closing_balance'], 2)],
            ],
            'pdf_columns'      => $columns,
            'filters'          => $params
        ];
    }

    /**
     * Resolve Voucher Summary Preview Payload (Phase 5)
     */
    private function resolveVoucherSummaryData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/DaybookService.php');
        $startDate = !empty($params['start_date']) ? $params['start_date'] : (!empty($params['custom_start']) ? $params['custom_start'] : null);
        $endDate = !empty($params['end_date']) ? $params['end_date'] : (!empty($params['custom_end']) ? $params['custom_end'] : null);

        $daybook = new DaybookService($this->conn, $this->institutionId);
        $vs = $daybook->getVoucherSummary($startDate, $endDate);

        $sanitizedRows = [];
        foreach ($vs['types'] as $vt) {
            $code = (string)($vt['type_code'] ?? '');
            $label = (string)($vt['label'] ?? '');
            if (preg_match('/^[=\+\-\@\t\r]/', $code)) $code = "'" . $code;
            if (preg_match('/^[=\+\-\@\t\r]/', $label)) $label = "'" . $label;

            $impact = $vt['affects_cashbook'] ? 'Cashbook' : ($vt['affects_bankbook'] ? 'Bankbook' : 'General');
            $sanitizedRows[] = [
                'type_code'     => $code,
                'label'         => $label,
                'impact'        => $impact,
                'voucher_count' => (int)$vt['voucher_count'],
                'total_debit'   => (float)$vt['total_debit'],
                'total_credit'  => (float)$vt['total_credit'],
                'net_movement'  => (float)$vt['net_movement'],
            ];
        }

        $columns = [
            ['key' => 'type_code', 'label' => 'Voucher Type'],
            ['key' => 'label', 'label' => 'Description'],
            ['key' => 'impact', 'label' => 'Book Impact'],
            ['key' => 'voucher_count', 'label' => 'Voucher Count'],
            ['key' => 'total_debit', 'label' => 'Debits Posted', 'type' => 'currency'],
            ['key' => 'total_credit', 'label' => 'Credits Posted', 'type' => 'currency'],
            ['key' => 'net_movement', 'label' => 'Net Movement', 'type' => 'currency'],
        ];

        $currSym = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR';
        return [
            'source'           => 'voucher_summary',
            'doc_type'         => $docType,
            'title'            => 'Voucher Summary by Type',
            'subtitle'         => ($startDate && $endDate ? "$startDate to $endDate" : 'All Vouchers'),
            'institution_name' => $institutionName,
            'filename'         => 'voucher_summary_' . date('Y-m-d_His'),
            'columns'          => $columns,
            'rows'             => $sanitizedRows,
            'total_records'    => count($sanitizedRows),
            'metrics'          => [
                'total_vouchers' => (int)$vs['total_vouchers'],
                'total_debit'    => (float)$vs['total_debit'],
                'total_credit'   => (float)$vs['total_credit'],
            ],
            'summary_cards'    => [
                ['label' => 'Total Vouchers', 'value' => (string)$vs['total_vouchers']],
                ['label' => 'Total Debits', 'value' => $currSym . ' ' . number_format((float)$vs['total_debit'], 2)],
                ['label' => 'Total Credits', 'value' => $currSym . ' ' . number_format((float)$vs['total_credit'], 2)],
            ],
            'pdf_columns'      => $columns,
            'filters'          => $params
        ];
    }

    /**
     * Resolve Fee Collection Reconciliation Preview Payload (Phase 5)
     */
    private function resolveFeeReconciliationData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/DaybookService.php');
        $startDate = !empty($params['start_date']) ? $params['start_date'] : (!empty($params['custom_start']) ? $params['custom_start'] : null);
        $endDate = !empty($params['end_date']) ? $params['end_date'] : (!empty($params['custom_end']) ? $params['custom_end'] : null);
        $sessionId = !empty($params['session_id']) ? (int)$params['session_id'] : null;

        $daybook = new DaybookService($this->conn, $this->institutionId);
        $fr = $daybook->getFeeCollectionReconciliation($startDate, $endDate, $sessionId);

        $sanitizedRows = [];
        foreach ($fr['rows'] as $r) {
            $stName = (string)($r['student_name'] ?? '');
            $roll = (string)($r['student_roll_no'] ?? '');
            $invNo = (string)($r['consumer_number'] ?? '');
            $vNo = (string)($r['voucher_no'] ?? '');
            if (preg_match('/^[=\+\-\@\t\r]/', $stName)) $stName = "'" . $stName;
            if (preg_match('/^[=\+\-\@\t\r]/', $roll)) $roll = "'" . $roll;
            if (preg_match('/^[=\+\-\@\t\r]/', $invNo)) $invNo = "'" . $invNo;
            if (preg_match('/^[=\+\-\@\t\r]/', $vNo)) $vNo = "'" . $vNo;

            $sanitizedRows[] = [
                'payment_date'   => $r['payment_date'],
                'student_name'   => $stName,
                'student_roll'   => $roll,
                'consumer_number'=> $invNo,
                'payment_method' => ucfirst((string)$r['payment_method']),
                'payment_amount' => (float)$r['payment_amount'],
                'voucher_no'     => $vNo ?: 'None',
                'voucher_date'   => $r['voucher_date'] ?: '—',
                'voucher_amount' => (float)$r['voucher_amount'],
                'status_label'   => $r['status_label'],
                'variance'       => (float)$r['variance'],
            ];
        }

        $columns = [
            ['key' => 'payment_date', 'label' => 'Payment Date'],
            ['key' => 'student_name', 'label' => 'Student'],
            ['key' => 'student_roll', 'label' => 'Roll #'],
            ['key' => 'consumer_number', 'label' => 'Invoice / Challan'],
            ['key' => 'payment_method', 'label' => 'Method'],
            ['key' => 'payment_amount', 'label' => 'Payment Amount', 'type' => 'currency'],
            ['key' => 'voucher_no', 'label' => 'Daybook Voucher'],
            ['key' => 'voucher_amount', 'label' => 'Voucher Amount', 'type' => 'currency'],
            ['key' => 'status_label', 'label' => 'Status'],
            ['key' => 'variance', 'label' => 'Variance', 'type' => 'currency'],
        ];

        $currSym = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR';
        return [
            'source'           => 'fee_reconciliation',
            'doc_type'         => $docType,
            'title'            => 'Fee Collection & Daybook Reconciliation',
            'subtitle'         => ($startDate && $endDate ? "$startDate to $endDate" : 'All Fee Collections'),
            'institution_name' => $institutionName,
            'filename'         => 'fee_recon_' . date('Y-m-d_His'),
            'columns'          => $columns,
            'rows'             => $sanitizedRows,
            'total_records'    => count($sanitizedRows),
            'metrics'          => [
                'total_payments'  => (float)$fr['total_payments_amount'],
                'total_vouchers'  => (float)$fr['total_vouchers_amount'],
                'reconciled_rate' => (float)$fr['reconciliation_rate'],
                'missing_count'   => (int)$fr['missing_count'],
            ],
            'summary_cards'    => [
                ['label' => 'Collections', 'value' => $currSym . ' ' . number_format((float)$fr['total_payments_amount'], 2)],
                ['label' => 'Vouchers', 'value' => $currSym . ' ' . number_format((float)$fr['total_vouchers_amount'], 2)],
                ['label' => 'Recon Rate', 'value' => number_format((float)$fr['reconciliation_rate'], 1) . '%', 'class' => 'text-positive'],
                ['label' => 'Discrepancies', 'value' => (string)($fr['missing_count'] + $fr['mismatch_count']), 'class' => ($fr['missing_count'] + $fr['mismatch_count'] > 0 ? 'text-danger' : 'text-positive')],
            ],
            'pdf_columns'      => $columns,
            'filters'          => $params
        ];
    }

    /**
     * Resolve Receivable Aging Preview Payload (Phase 5)
     */
    private function resolveReceivableAgingData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/FeeService.php');
        $sessionId = !empty($params['session_id']) ? (int)$params['session_id'] : null;

        $aging = FeeService::getReceivableAgingReport($this->conn, $this->institutionId, $sessionId);

        $sanitizedRows = [];
        foreach ($aging['invoices'] as $inv) {
            $stName = (string)($inv['student_name'] ?? '');
            $roll = (string)($inv['roll_no'] ?? '');
            $cls = (string)($inv['class_name'] ?? '');
            $cNo = (string)($inv['consumer_number'] ?? '');
            if (preg_match('/^[=\+\-\@\t\r]/', $stName)) $stName = "'" . $stName;
            if (preg_match('/^[=\+\-\@\t\r]/', $roll)) $roll = "'" . $roll;
            if (preg_match('/^[=\+\-\@\t\r]/', $cls)) $cls = "'" . $cls;
            if (preg_match('/^[=\+\-\@\t\r]/', $cNo)) $cNo = "'" . $cNo;

            $sanitizedRows[] = [
                'student_name'    => $stName,
                'roll_no'         => $roll,
                'class_name'      => $cls,
                'consumer_number' => $cNo,
                'due_date'        => $inv['due_date'],
                'days_overdue'    => (int)$inv['days_overdue'],
                'bucket_label'    => $inv['bucket_label'],
                'balance'         => (float)$inv['balance'],
            ];
        }

        $columns = [
            ['key' => 'student_name', 'label' => 'Student'],
            ['key' => 'roll_no', 'label' => 'Roll #'],
            ['key' => 'class_name', 'label' => 'Class / Program'],
            ['key' => 'consumer_number', 'label' => 'Challan / Invoice'],
            ['key' => 'due_date', 'label' => 'Due Date'],
            ['key' => 'days_overdue', 'label' => 'Days Overdue'],
            ['key' => 'bucket_label', 'label' => 'Aging Bucket'],
            ['key' => 'balance', 'label' => 'Outstanding Balance', 'type' => 'currency'],
        ];

        $currSym = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR';
        return [
            'source'           => 'receivable_aging',
            'doc_type'         => $docType,
            'title'            => 'Receivable Aging Report',
            'subtitle'         => 'Outstanding Fee Receivables by Aging Bucket',
            'institution_name' => $institutionName,
            'filename'         => 'receivable_aging_' . date('Y-m-d_His'),
            'columns'          => $columns,
            'rows'             => $sanitizedRows,
            'total_records'    => count($sanitizedRows),
            'metrics'          => [
                'total_receivables' => (float)$aging['total_receivables'],
                'total_invoices'    => (int)$aging['total_invoices'],
            ],
            'summary_cards'    => [
                ['label' => 'Total Receivables', 'value' => $currSym . ' ' . number_format((float)$aging['total_receivables'], 2), 'class' => 'text-danger'],
                ['label' => 'Total Invoices', 'value' => (string)$aging['total_invoices']],
            ],
            'pdf_columns'      => $columns,
            'filters'          => $params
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

    private function resolveAuditLogsData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/AuditService.php');
        require_once(__DIR__ . '/AuditEventService.php');

        $tab = strtolower(trim((string)($params['tab'] ?? 'admin')));
        if (!in_array($tab, ['all', 'admin', 'activity', 'student', 'login'], true)) {
            throw new InvalidArgumentException('Invalid audit domain requested.');
        }

        $search = trim((string)($params['search'] ?? ''));
        $actionFilter = trim((string)($params['action_filter'] ?? ''));
        $actorFilter = trim((string)($params['actor_filter'] ?? ''));
        $filters = [
            'date_from' => $params['date_from'] ?? '',
            'date_to' => $params['date_to'] ?? '',
            'module' => $params['module'] ?? '',
            'outcome' => $params['outcome'] ?? '',
            'severity' => $params['severity'] ?? '',
            'target_type' => $params['target_type'] ?? '',
            'target_id' => $params['target_id'] ?? '',
            'ip_address' => $params['ip_address'] ?? '',
            'request_id' => $params['request_id'] ?? '',
            'authentication_stage' => $params['authentication_stage'] ?? '',
        ];

        $data = AuditService::getAuditData(
            $this->conn,
            $this->institutionId,
            $tab,
            $search,
            $actionFilter,
            1,
            5000,
            $actorFilter,
            checkPermission('audit_system_events'),
            false,
            $filters,
            5000
        );

        $rows = [];
        $integrityWarnings = 0;
        foreach ($data['logs'] ?? [] as $row) {
            $integrityStatus = (($row['_event_source'] ?? '') === 'authentication')
                ? AuthenticationEventService::verifyRowIntegrity($row)
                : AuditEventService::verifyRowIntegrity($row);
            if ($integrityStatus !== 'verified') {
                $integrityWarnings++;
            }
            $rows[] = [
                'event_id' => $row['id'] ?? '',
                'timestamp' => !empty($row['created_at']) ? date('Y-m-d H:i:s', strtotime($row['created_at'])) : '',
                'integrity_status' => $integrityStatus,
                'actor' => $row['actor_name_snapshot'] ?? '',
                'account_identifier' => $row['actor_identifier'] ?? '',
                'role' => $row['actor_role_snapshot'] ?? '',
                'actor_context' => implode(' | ', array_filter([
                    $row['actor_name_snapshot'] ?? '',
                    $row['actor_identifier'] ?? '',
                    $row['actor_role_snapshot'] ?? '',
                ], static fn($value) => trim((string)$value) !== '')),
                'action_outcome' => $row['action_code'] ?? $row['outcome'] ?? '',
                'module' => $row['module'] ?? 'authentication',
                'severity' => $row['severity'] ?? '',
                'target_type' => $row['target_type'] ?? '',
                'target_id' => $row['target_id'] ?? '',
                'scope_context' => implode(' | ', array_filter([
                    $row['module'] ?? 'authentication',
                    $row['severity'] ?? '',
                    trim((string)($row['target_type'] ?? '')) !== ''
                        ? trim((string)$row['target_type']) . (trim((string)($row['target_id'] ?? '')) !== '' ? ': ' . trim((string)$row['target_id']) : '')
                        : '',
                ], static fn($value) => trim((string)$value) !== '')),
                'summary' => $row['summary'] ?? $row['details'] ?? '',
                'ip_address' => $row['ip_address'] ?? '',
                'request_id' => $row['request_id'] ?? '',
            ];
        }

        $totalMatching = (int)($data['total'] ?? count($rows));
        $isTruncated = $totalMatching > 5000;
        $exportFilters = array_filter([
            'tab' => $tab,
            'search' => $search,
            'action_filter' => $data['action_filter'] ?? '',
            'actor_filter' => $data['actor_filter'] ?? '',
        ] + ($data['filters'] ?? []), static fn($value) => $value !== '');

        $recorded = (new AuditEventService($this->conn))->record([
            'institution_id' => $this->institutionId,
            'actor_user_id' => (int)($_SESSION['user_id'] ?? 0),
            'action_code' => 'AUDIT_LOGS_EXPORTED',
            'module' => 'audit',
            'target_type' => 'audit_export',
            'target_id' => $tab,
            'severity' => 'warning',
            'summary' => 'Audit evidence opened in the export preview.',
            'details' => sprintf('Prepared %d filtered %s audit events for export preview.%s', count($rows), $tab, $isTruncated ? ' (Truncated from ' . $totalMatching . ' total records)' : ''),
            'metadata' => [
                'format' => $docType . '_preview',
                'row_count' => count($rows),
                'total_matching' => $totalMatching,
                'truncated' => $isTruncated,
                'row_limit' => 5000,
                'identifiers_masked' => true,
                'filters' => $exportFilters,
            ],
        ]);
        if (!$recorded) {
            throw new RuntimeException('Audit preview evidence could not be recorded.');
        }

        $columns = [
            ['key' => 'event_id', 'label' => 'Event ID'],
            ['key' => 'timestamp', 'label' => 'Timestamp'],
            ['key' => 'integrity_status', 'label' => 'Integrity Status', 'type' => 'status'],
            ['key' => 'actor', 'label' => 'Actor'],
            ['key' => 'account_identifier', 'label' => 'Masked Identifier'],
            ['key' => 'role', 'label' => 'Role'],
            ['key' => 'action_outcome', 'label' => 'Action / Outcome'],
            ['key' => 'module', 'label' => 'Module'],
            ['key' => 'severity', 'label' => 'Severity', 'type' => 'status'],
            ['key' => 'target_type', 'label' => 'Target Type'],
            ['key' => 'target_id', 'label' => 'Target ID'],
            ['key' => 'summary', 'label' => 'Summary'],
            ['key' => 'ip_address', 'label' => 'IP Address'],
            ['key' => 'request_id', 'label' => 'Request ID'],
        ];
        $pdfColumns = [
            ['key' => 'event_id', 'label' => 'Event ID'],
            ['key' => 'timestamp', 'label' => 'Timestamp'],
            ['key' => 'integrity_status', 'label' => 'Integrity', 'type' => 'status'],
            ['key' => 'actor_context', 'label' => 'Actor / Account / Role'],
            ['key' => 'action_outcome', 'label' => 'Action'],
            ['key' => 'scope_context', 'label' => 'Scope / Severity / Target'],
            ['key' => 'summary', 'label' => 'Summary'],
            ['key' => 'ip_address', 'label' => 'IP Address'],
        ];
        $titles = [
            'all' => 'All Audit & Authentication Events',
            'admin' => 'Administrator Audit Events',
            'activity' => 'Staff & User Audit Events',
            'student' => 'Student Audit Events',
            'login' => 'Authentication History',
        ];

        return [
            'source' => 'audit_logs',
            'doc_type' => $docType,
            'title' => $titles[$tab],
            'subtitle' => $isTruncated ? 'Filtered export preview - first 5,000 matching events' : 'Filtered export preview',
            'institution_name' => $institutionName,
            'filename' => 'audit-' . $tab . '-' . gmdate('Ymd-His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Previewed Events', 'value' => (string)count($rows)],
                ['label' => 'Total Matching', 'value' => (string)$totalMatching],
                ['label' => 'Identifiers', 'value' => 'Privacy Masked'],
                ['label' => 'Integrity Warnings', 'value' => (string)$integrityWarnings, 'class' => $integrityWarnings > 0 ? 'text-danger' : 'text-positive'],
            ],
            'csv_notice' => $isTruncated ? "WARNING: Export truncated to 5000 records. Total matching records: {$totalMatching}. Refine filters for full coverage." : '',
            'pdf_columns' => $pdfColumns,
            'filters' => $exportFilters,
        ];
    }

    /**
     * Resolve Student Record Preview Payload
     */
    private function resolveStudentRecordData(string $docType, array $params, string $institutionName): ?array {
        $studentId = (int)($params['student_id'] ?? $params['id'] ?? 0);
        if ($studentId <= 0) {
            return null;
        }

        $student = PerformanceService::getStudentDossierProfile($this->conn, $studentId, $this->institutionId);
        if (!$student) {
            return null;
        }

        $clean = static function($value): string {
            $value = trim((string)($value ?? ''));
            return $value !== '' ? $value : 'N/A';
        };
        $date = static function($value) use ($clean): string {
            $value = trim((string)($value ?? ''));
            if ($value === '' || $value === '0000-00-00' || str_starts_with($value, '0000-')) {
                return 'N/A';
            }
            $ts = strtotime($value);
            return $ts ? date('d M Y', $ts) : $clean($value);
        };
        $yesNo = static fn($value): string => !empty($value) ? 'Yes' : 'No';

        $rows = [];
        $add = static function(string $_section, string $field, $value) use (&$rows, $clean): void {
            $rows[] = [
                'field' => $field,
                'value' => $clean($value),
            ];
        };

        $add('Personal & Contact Record', 'Student Name', $student['name'] ?? '');
        $add('Personal & Contact Record', 'Father / Guardian Name', $student['father_name'] ?? '');
        $add('Personal & Contact Record', 'Father CNIC', $student['father_cnic'] ?? '');
        $add('Personal & Contact Record', 'Father Profession', $student['father_profession'] ?? '');
        $add('Personal & Contact Record', 'Gender', $student['gender'] ?? '');
        $add('Personal & Contact Record', 'Date of Birth', $date($student['dob'] ?? ''));
        $add('Personal & Contact Record', 'CNIC / B-Form', $student['cnic'] ?? '');
        $add('Personal & Contact Record', 'Religion', $student['religion'] ?? '');
        $add('Personal & Contact Record', 'Nationality', $student['nationality'] ?? '');
        $add('Personal & Contact Record', 'Place of Birth', $student['place_of_birth'] ?? '');
        $add('Personal & Contact Record', 'Domicile Province / State', $student['domicile_province'] ?? '');
        $add('Personal & Contact Record', 'Domicile City', $student['domicile_city'] ?? '');
        $add('Personal & Contact Record', 'Domicile District', $student['domicile_district'] ?? '');
        $add('Personal & Contact Record', 'Domicile City / Town', $student['domicile_town'] ?? '');
        $add('Personal & Contact Record', 'Student Phone', $student['phone'] ?? '');
        $add('Personal & Contact Record', 'Father / Guardian Phone', $student['parent_phone'] ?? '');
        $add('Personal & Contact Record', 'Email Address', $student['email'] ?? '');
        $add('Personal & Contact Record', 'Residential Address', $student['address'] ?? '');
        $add('Personal & Contact Record', 'Permanent Address', $student['permanent_address'] ?? '');

        $add('Admission & Program Record', 'Admission / Form No', $student['admission_form_no'] ?? '');
        $add('Admission & Program Record', 'Roll No', $student['roll_no'] ?? '');
        $add('Admission & Program Record', 'Session', $student['session_name'] ?? '');
        $add('Admission & Program Record', 'Enrollment Date', $date($student['enrollment_date'] ?? ''));
        $add('Admission & Program Record', 'Class / Grade', $student['class_name'] ?? '');
        $add('Admission & Program Record', 'Section', $student['section'] ?? '');
        $add('Admission & Program Record', 'Program Group', $student['department_name'] ?? '');
        $add('Admission & Program Record', 'Technology / Program', $student['technology_name'] ?? '');
        if (trim((string)($student['technology_transfer_from_roll'] ?? '')) !== '') {
            $add('Admission & Program Record', 'COT', $student['technology_transfer_from_roll']);
        }
        if (trim((string)($student['shift_transfer_from_roll'] ?? '')) !== '') {
            $add('Admission & Program Record', 'COS', $student['shift_transfer_from_roll']);
        }
        $add('Admission & Program Record', 'Admission Type', $student['admission_type'] ?? '');
        $add('Admission & Program Record', 'Shift', $student['shift'] ?? '');
        $add('Admission & Program Record', 'Concession / Scholarship', $student['concession_type'] ?? 'None');
        $add('Admission & Program Record', 'Remarks', $student['admission_remarks'] ?? '');
        $add('Admission & Program Record', 'Status', $student['status'] ?? '');

        $acadStatus = (strtolower(trim((string)($student['previous_academic_record_status'] ?? 'complete'))) === 'pending') ? 'Pending' : 'Complete';
        $add('Previous Academic Record', 'Record Status', $acadStatus);
        $add('Previous Academic Record', 'Exam Passed', $student['ssc_exam_passed'] ?? '');
        $add('Previous Academic Record', 'Board', $student['ssc_board'] ?? '');
        $add('Previous Academic Record', 'Roll / Seat No', $student['ssc_roll_no'] ?? '');
        $add('Previous Academic Record', 'Passing Year', $student['ssc_passing_year'] ?? '');
        $add('Previous Academic Record', 'Marks Obtained', $student['ssc_marks_obtained'] ?? '');
        $add('Previous Academic Record', 'Total Marks', $student['ssc_total_marks'] ?? '');
        $add('Previous Academic Record', 'Percentage', $student['ssc_grade'] ?? '');
        $add('Previous Academic Record', 'Grade', $student['ssc_letter_grade'] ?? '');

        $add('Documents Submitted', 'Provisional Certificate', $yesNo($student['docs_provisional_certificate'] ?? 0));
        $add('Documents Submitted', 'Marks Sheet', $yesNo($student['docs_marks_sheet'] ?? 0));
        $add('Documents Submitted', 'Photographs', $yesNo($student['docs_photographs'] ?? 0));
        $add('Documents Submitted', 'CNIC / Form-B', $yesNo($student['docs_cnic_bform'] ?? 0));
        $add('Documents Submitted', 'Migration Certificate', $yesNo($student['docs_migration_certificate'] ?? 0));

        $recordColumns = [];
        $recordRow = [];
        foreach ($rows as $index => $row) {
            $key = 'field_' . $index;
            $recordColumns[] = [
                'key' => $key,
                'label' => $row['field'],
            ];
            $recordRow[$key] = $row['value'];
        }
        $columns = $recordColumns;
        $rows = [$recordRow];

        $fileKey = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($student['roll_no'] ?: $student['username'] ?: $studentId));
        return [
            'source' => 'student_record',
            'doc_type' => $docType,
            'title' => 'Student Record',
            'subtitle' => $clean($student['name'] ?? '') . ' • ' . $clean($student['roll_no'] ?? ''),
            'institution_name' => $institutionName,
            'filename' => 'student_record_' . $fileKey . '_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'metrics' => [],
            'summary_cards' => [
                ['label' => 'Student', 'value' => $clean($student['name'] ?? '')],
                ['label' => 'Roll No', 'value' => $clean($student['roll_no'] ?? '')],
                ['label' => 'Session', 'value' => $clean($student['session_name'] ?? '')],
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
        $attendanceService = new AttendanceService($this->conn, $this->institutionId, $params['session_id'] ?? -1, (int)($_SESSION['user_id'] ?? 0), (string)($_SESSION['role'] ?? ''));
        $export = $attendanceService->getAttendanceExportData($params);
        $rows = $export['rows'] ?? [];

        $columns = [
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'student_name', 'label' => 'Student Name'],
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'tech_name', 'label' => 'Program'],
            ['key' => 'subject_name', 'label' => 'Subject / lecture'],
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

        $filters = array_intersect_key($params, array_flip(['start_date','end_date','technology_id','student_id','class_name','section','status','session_id','sort','direction','search']));
        $res = $attendanceService->getGlobalAttendanceHistory($filters, true);
        $rows = $res['history'] ?? [];

        $columns = [
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'tech_name', 'label' => 'Program'],
            ['key' => 'eligible_count', 'label' => 'Eligible'],
            ['key' => 'present', 'label' => 'Present'],
            ['key' => 'late', 'label' => 'Late'],
            ['key' => 'absent', 'label' => 'Absent'],
            ['key' => 'leave_count', 'label' => 'Leave'],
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
                ['label' => 'Avg Attendance', 'value' => isset($res['stats']['avg_attendance']) ? $res['stats']['avg_attendance'] . '%' : 'Unknown'],
                ['label' => 'Matching registers', 'value' => (string)count($rows)],
                ['label' => 'Registers before status filter', 'value' => (string)$res['stats']['total_sessions']]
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

        $res = $attendanceService->getGlobalAttendanceDetails($date, $className, $section, (int)($params['technology_id'] ?? 0), (int)($params['student_id'] ?? 0), !empty($params['general_only']));
        $rows = $res['students'] ?? [];
        $filtered = isset($params['visible_students']);
        if ($filtered) {
            $ids = json_decode((string)$params['visible_students'], true);
            if (!is_array($ids) || !$ids || count($ids)>10000) throw new InvalidArgumentException('Select a valid set of students.');
            $selected = array_fill_keys(array_map('intval', $ids), true);
            $rows = array_values(array_filter($rows, static fn($row)=>isset($selected[$row['student_id']])));
            if (!$rows || count($rows) !== count($selected)) throw new InvalidArgumentException('The roster changed. Refresh the register.');
            $statuses = array_count_values(array_column($rows,'status'));
            $res['summary'] = $statuses + ['eligible_total'=>count($rows),
                'attendance_rate'=>round(100*(($statuses['present'] ?? 0)+($statuses['late'] ?? 0))/count($rows),1)];
        }
        foreach ($rows as &$row) {
            $row['checkout_source'] = empty($row['checkout_time']) ? '' :
                (!empty($row['checkout_is_administrative']) ? 'Administrative' : 'Standard');
        }
        unset($row);

        $columns = [
            ['key' => 'name', 'label' => 'Student Name'],
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'tech_name', 'label' => 'Program'],
            ['key' => 'checkin_time', 'label' => 'Check-in Time'],
            ['key' => 'checkout_time', 'label' => 'Check-out Time'],
            ['key' => 'checkout_source', 'label' => 'Checkout type'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status']
        ];

        $programCount = count(array_unique(array_column($rows, 'technology_id')));
        $programLabel = $programCount > 1 ? "$programCount programs" : ($rows[0]['tech_name'] ?? '');
        return [
            'source' => 'global_session_details',
            'doc_type' => $docType,
            'title' => 'Gate Scanner Session Details',
            'subtitle' => ($filtered ? 'Filtered rows · ' : 'Full register · ') . $programLabel . " · Class $className $section - " . date('M d, Y', strtotime($date)),
            'institution_name' => $institutionName,
            'filename' => 'gate_attendance_' . preg_replace('/[^a-zA-Z0-9]/', '_', $className . '_' . $section . '_' . $date),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Present', 'value' => (string)($res['summary']['present'] ?? 0)],
                ['label' => 'Absent', 'value' => (string)($res['summary']['absent'] ?? 0)],
                ['label'=>'Late','value'=>(string)($res['summary']['late'] ?? 0)],
                ['label'=>'Leave','value'=>(string)($res['summary']['leave'] ?? 0)],
                ['label'=>'Unmarked','value'=>(string)($res['summary']['unmarked'] ?? ($filtered ? 0 : 'Unknown'))],
                ['label'=>'Rate','value'=>isset($res['summary']['attendance_rate']) ? $res['summary']['attendance_rate'].'%' : 'Unknown']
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
            'title' => 'Assignment Submissions',
            'subtitle' => (string)($homework['title'] ?? 'Assignment Review'),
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
        $sessionFilter = $params['session'] ?? $params['session_id'] ?? null;
        $serviceSessionId = $this->activeSessionId;
        if ($sessionFilter !== null) {
            $sessionFilterValue = trim((string)$sessionFilter);
            if ($sessionFilterValue === 'all' || $sessionFilterValue === '-1') {
                $serviceSessionId = null;
            } elseif ((int)$sessionFilterValue > 0) {
                $serviceSessionId = (int)$sessionFilterValue;
            }
        }
        $studentService = new StudentService($this->conn, $this->institutionId, $serviceSessionId, $inst_tz);

        $user_role = strtolower($_SESSION['role'] ?? '');
        $studentContext = strtolower(trim((string)($params['context'] ?? 'academic')));
        $hasInstitutionWideStudentScope = ($studentContext === 'examination' && checkPermission('exam_students'))
            || ($studentContext === 'admission' && (
                checkPermission('admission_students')
                || (checkPermission('students') && checkPermission('admission_lifecycle'))
            ));
        $is_restricted_role = !hasInstitutionWideAcademicScopeForRole($user_role)
            && !$hasInstitutionWideStudentScope;
        $user_tech_ids = DepartmentService::getUserTechnologyIds($this->conn, (int)($_SESSION['user_id'] ?? 0));

        $filterData = $studentService->getStudentsPaginated([
            'class' => $params['class'] ?? '',
            'section' => $params['section'] ?? '',
            'shift' => $params['shift'] ?? '',
            'status' => $params['status'] ?? 'active',
            'session' => $sessionFilter,
            'technology' => !empty($params['technology']) ? (int)$params['technology'] : '',
            'concession' => $params['concession'] ?? 'all',
            'academic_record' => $params['academic_record'] ?? 'all',
            'photo_status' => $params['photo_status'] ?? 'all',
            'sbte_status' => $params['sbte_status'] ?? 'all',
            'context' => $params['context'] ?? 'academic',
            'admission_queue' => $params['admission_queue'] ?? '',
            'search_roll' => $params['search_roll'] ?? '',
            'page' => 1,
            'limit' => 'all'
        ], $user_tech_ids, $is_restricted_role);

        $rows = $filterData['students'] ?? [];

        $sessionIds = [];
        $technologyIds = [];
        foreach ($rows as $row) {
            $sessionId = (int)($row['admission_session_id'] ?? $row['session_id'] ?? 0);
            $technologyId = (int)($row['technology_id'] ?? 0);
            if ($sessionId > 0) $sessionIds[$sessionId] = true;
            if ($technologyId > 0) $technologyIds[$technologyId] = true;
        }

        $sessionNames = [];
        if ($sessionIds) {
            $ids = array_keys($sessionIds);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->conn->prepare("SELECT id, COALESCE(NULLIF(session_name, ''), name) AS label FROM academic_sessions WHERE institution_id = ? AND id IN ($placeholders)");
            if ($stmt) {
                $bind = array_merge([$this->institutionId], $ids);
                $stmt->bind_param('i' . str_repeat('i', count($ids)), ...$bind);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($item = $result->fetch_assoc()) $sessionNames[(int)$item['id']] = (string)$item['label'];
                $stmt->close();
            }
        }

        $technologyNames = [];
        if ($technologyIds) {
            $ids = array_keys($technologyIds);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->conn->prepare("SELECT t.id, t.name FROM technologies t JOIN departments d ON d.id = t.dept_id AND d.institution_id = ? WHERE t.id IN ($placeholders)");
            if ($stmt) {
                $bind = array_merge([$this->institutionId], $ids);
                $stmt->bind_param('i' . str_repeat('i', count($ids)), ...$bind);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($item = $result->fetch_assoc()) $technologyNames[(int)$item['id']] = (string)$item['name'];
                $stmt->close();
            }
        }

        foreach ($rows as &$row) {
            $sessionId = (int)($row['admission_session_id'] ?? $row['session_id'] ?? 0);
            $technologyId = (int)($row['technology_id'] ?? 0);
            $row['session_name'] = $sessionNames[$sessionId] ?? '';
            $row['technology_name'] = $technologyNames[$technologyId] ?? '';
            $row['roll_no'] = trim((string)($row['admission_roll'] ?? '')) ?: (string)($row['roll_no'] ?? '');
            $row['class_name'] = trim((string)($row['session_class_name'] ?? '')) ?: (string)($row['class_name'] ?? '');
            $row['section'] = trim((string)($row['session_section'] ?? '')) ?: (string)($row['section'] ?? '');
            $row['shift'] = trim((string)($row['admission_shift'] ?? '')) ?: (string)($row['shift'] ?? '');
            $row['admission_type_name'] = trim((string)($row['admission_type_name'] ?? '')) ?: (string)($row['admission_type'] ?? '');
            $row['admission_status'] = trim((string)($row['admission_status'] ?? '')) ?: (string)($row['status'] ?? '');
            $row['sbte_lifecycle_status'] = [
                'not_issued' => 'Not Issued',
                'awaiting_return' => 'Issued — Awaiting Return',
                'received' => 'REG Received',
                'sent' => 'Sent to SBTE',
            ][$row['sbte_lifecycle_status'] ?? ''] ?? '';
        }
        unset($row);

        $columns = [
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'old_roll_no', 'label' => 'Previous Roll No'],
            ['key' => 'technology_transfer_from_roll', 'label' => 'COT'],
            ['key' => 'shift_transfer_from_roll', 'label' => 'COS'],
            ['key' => 'name', 'label' => 'Student Name'],
            ['key' => 'father_name', 'label' => 'Father / Guardian Name'],
            ['key' => 'cnic', 'label' => 'CNIC'],
            ['key' => 'gender', 'label' => 'Gender'],
            ['key' => 'dob', 'label' => 'Date of Birth', 'type' => 'date'],
            ['key' => 'session_name', 'label' => 'Session'],
            ['key' => 'technology_name', 'label' => 'Technology / Department'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'shift', 'label' => 'Shift'],
            ['key' => 'admission_type_name', 'label' => 'Admission Type'],
            ['key' => 'concession_type', 'label' => 'Concession'],
            ['key' => 'previous_academic_record_status', 'label' => 'Academic Record Status', 'type' => 'status'],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'parent_phone', 'label' => 'Parent / Guardian Phone'],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'address', 'label' => 'Address'],
            ['key' => 'username', 'label' => 'Account Username'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status'],
            ['key' => 'admission_status', 'label' => 'Admission Status', 'type' => 'status'],
            ['key' => 'sbte_lifecycle_status', 'label' => 'SBTE Registration Status', 'type' => 'status'],
            ['key' => 'sbte_form_issue_date', 'label' => 'SBTE Form Issue Date', 'type' => 'date'],
            ['key' => 'sbte_form_returned_date', 'label' => 'SBTE Form Returned Date', 'type' => 'date'],
            ['key' => 'sbte_forward_date', 'label' => 'Sent to SBTE Date', 'type' => 'date'],
            ['key' => 'enrollment_date', 'label' => 'Enrollment Date', 'type' => 'date'],
        ];
        $columns = self::selectExportColumns($columns, $params['export_columns'] ?? null);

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

    private function resolveAlumniDirectoryData(string $docType, array $params, string $institutionName): array {
        require_once __DIR__ . '/AlumniService.php';
        require_once __DIR__ . '/DepartmentService.php';

        $role = strtolower((string)($_SESSION['role'] ?? ''));
        $restricted = !hasInstitutionWideAcademicScopeForRole($role);
        $technologyIds = DepartmentService::getUserTechnologyIds($this->conn, (int)($_SESSION['user_id'] ?? 0));
        $params['limit'] = 'all';
        $params['page'] = 1;
        $result = (new AlumniService($this->conn, $this->institutionId))->getDirectory($params, $technologyIds, $restricted);
        $rows = [];
        foreach ($result['rows'] as $row) {
            $rows[] = [
                'student_name' => $row['student_name'],
                'final_roll_no' => $row['final_roll_no'],
                'program' => $row['technology_name'],
                'department' => $row['department_name'],
                'entry_route' => ucwords(str_replace('_', ' ', (string)$row['entry_route'])),
                'academic_path' => $row['attended_classes'],
                'completion_date' => $row['completion_date'],
                'relationship' => $row['current_relationship'] === 'current_student' ? 'Alumni + Current Student' : 'Alumni',
                'phone' => $row['phone'],
                'email' => $row['email'],
                'data_quality' => $row['data_quality'] === 'verified' ? 'Verified' : 'Needs Review',
            ];
        }
        $columns = [
            ['key' => 'student_name', 'label' => 'Name'], ['key' => 'final_roll_no', 'label' => 'Final Roll No'],
            ['key' => 'program', 'label' => 'Program'], ['key' => 'department', 'label' => 'Department'],
            ['key' => 'entry_route', 'label' => 'Entry Route'],
            ['key' => 'academic_path', 'label' => 'Academic Path'], ['key' => 'completion_date', 'label' => 'Completion Date', 'type' => 'date'],
            ['key' => 'relationship', 'label' => 'Current Relationship'], ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'email', 'label' => 'Email'], ['key' => 'data_quality', 'label' => 'Data Quality'],
        ];
        return [
            'source' => 'alumni_directory', 'doc_type' => $docType, 'title' => 'Alumni Directory',
            'subtitle' => 'Official completed awards', 'institution_name' => $institutionName,
            'filename' => 'alumni_' . date('Y-m-d_His'), 'columns' => $columns, 'rows' => $rows,
            'total_records' => count($rows), 'summary_cards' => [
                ['label' => 'Completed Awards', 'value' => (string)count($rows)],
                ['label' => 'Direct Entry', 'value' => (string)($result['kpis']['direct_entry'] ?? 0)],
                ['label' => 'Currently Re-admitted', 'value' => (string)($result['kpis']['readmitted'] ?? 0)],
            ], 'pdf_columns' => $columns, 'filters' => $params,
        ];
    }

    private function resolveQuizResultsData(string $docType, array $params, string $institutionName): ?array {
        require_once(__DIR__ . '/QuizService.php');

        $quizId = (int)($params['quiz_id'] ?? $params['id'] ?? 0);
        if ($quizId <= 0) {
            return null;
        }

        $quizService = new QuizService($this->conn, $this->institutionId, $this->activeSessionId ?? -1, (int)($_SESSION['user_id'] ?? 0));
        $role = strtolower((string)($_SESSION['role'] ?? ''));
        $restricted = !hasInstitutionWideAcademicScopeForRole($role);
        $technologyIds = $quizService->getUserAssignedTechnologyIds((int)($_SESSION['user_id'] ?? 0));
        $quiz = $quizService->getQuizById($quizId, $technologyIds, $restricted);
        if (!$quiz) {
            return null;
        }

        if (!$this->conn->begin_transaction(MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException('Quiz results snapshot could not be started.');
        }
        try {
        $totalMarks = max(1, (int)($quiz['total_marks'] ?? 1));
        $passingPct = (int)($quiz['passing_percentage'] ?? 50);
        $analytics = $quizService->getQuizAnalytics($quizId, $technologyIds, $restricted);
        $batchSize = 500;
        $firstBatch = $quizService->getStudentAttempts($quizId, [], 1, $batchSize, $technologyIds, $restricted);
        $expectedCount = (int)($firstBatch['total'] ?? 0);
        if ($docType === 'pdf' && $expectedCount > self::QUIZ_PDF_PREVIEW_LIMIT) {
            throw new InvalidArgumentException('This PDF preview contains more than 2,000 attempts. Narrow the results or use the CSV export.');
        }
        $previewCount = $docType === 'csv'
            ? min($expectedCount, self::QUIZ_CSV_PREVIEW_LIMIT)
            : $expectedCount;
        $totalPages = max(1, (int)ceil($previewCount / $batchSize));
        $rows = [];
        for ($page = 1; $page <= $totalPages; $page++) {
            $attemptsData = $page === 1
                ? $firstBatch
                : $quizService->getStudentAttempts($quizId, [], $page, $batchSize, $technologyIds, $restricted);
            foreach ($attemptsData['attempts'] ?? [] as $attempt) {
                $score = (float)($attempt['score'] ?? 0);
                $percentage = round(($score / $totalMarks) * 100, 1);
                $completed = ($attempt['status'] ?? '') === 'completed';
                $disqualified = ($attempt['completion_reason'] ?? '') === 'disqualified';
                $rows[] = [
                    'rank' => $attempt['result_rank'] ?? '-',
                    'student_name' => $attempt['student_name'] ?? '',
                    'roll_no' => $attempt['roll_no'] ?? '',
                    'class_section' => trim(($attempt['class_name'] ?? '') . ' ' . ($attempt['section'] ?? '')),
                    'score' => $completed ? $score . '/' . $totalMarks : '-',
                    'accuracy' => $completed ? $percentage . '%' : '-',
                    'status' => $disqualified ? 'Disqualified' : ($completed ? ($percentage >= $passingPct ? 'Passed' : 'Failed') : 'In Progress'),
                    'date_taken' => !empty($attempt['submit_time']) ? date('Y-m-d h:i A', strtotime($attempt['submit_time'])) : (!empty($attempt['start_time']) ? date('Y-m-d h:i A', strtotime($attempt['start_time'])) : '-'),
                    'violations' => (string)(int)($attempt['violations_count'] ?? 0)
                ];
            }
        }
        if (count($rows) !== $previewCount) {
            throw new RuntimeException('Quiz results changed while the preview was being prepared.');
        }

        $recorded = ($this->auditWriter ?? new AuditEventService($this->conn))->record([
            'institution_id' => $this->institutionId,
            'actor_user_id' => (int)($_SESSION['user_id'] ?? 0) ?: null,
            'actor_email' => (string)($_SESSION['email'] ?? ''),
            'action_code' => 'QUIZ_RESULTS_EXPORTED',
            'module' => 'quizzes',
            'target_type' => 'quiz',
            'target_id' => (string)$quizId,
            'target_label' => (string)($quiz['title'] ?? ''),
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => 'Prepared quiz results ' . strtoupper($docType) . ' export preview',
            'metadata' => [
                'quiz_id' => $quizId,
                'format' => $docType,
                'attempt_count' => $expectedCount,
                'preview_count' => count($rows),
            ],
        ]);
        if (!$recorded) {
            throw new RuntimeException('Quiz results export could not be audited.');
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

        $result = [
            'source' => 'quiz_results',
            'doc_type' => $docType,
            'title' => 'Quiz Results',
            'subtitle' => (string)($quiz['title'] ?? 'Quiz Analytics'),
            'institution_name' => $institutionName,
            'filename' => 'quiz_results_' . $quizId . '_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => $expectedCount,
            'record_context' => $previewCount < $expectedCount ? "Previewing first {$previewCount} of {$expectedCount}" : '',
            'csv_notice' => $previewCount < $expectedCount ? "Interactive preview limited to {$previewCount} rows; the server download contains all {$expectedCount} attempts." : '',
            'server_csv_download' => $docType === 'csv' ? [
                'action' => (function_exists('getAppBaseUrl') ? getAppBaseUrl() : '/') . 'student_management/quiz_results.php?ajax=1',
                'fields' => [
                    'export' => 'csv',
                    'quiz_id' => $quizId,
                    'csrf_token' => (string)($_SESSION['csrf_token'] ?? ''),
                ],
            ] : null,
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
        if (!$this->conn->commit()) {
            throw new RuntimeException('Quiz results snapshot could not be finalized.');
        }
        return $result;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    private function resolveAdmissionFormVouchersData(string $docType, array $params, string $institutionName): array {
        $service = new AdmissionFormVoucherService($this->conn, $this->institutionId, $this->activeSessionId, $this->timezone);
        $filters = [
            'q' => $params['q'] ?? '',
            'status' => $params['status'] ?? 'all',
            'admission_stage' => $params['admission_stage'] ?? 'all',
            'session_id' => $params['session_id'] ?? '',
            'technology_id' => $params['technology_id'] ?? '',
            'date_from' => $params['date_from'] ?? '',
            'date_to' => $params['date_to'] ?? '',
        ];
        $safe = static function($value): string {
            $value = (string)$value;
            return preg_match('/^[=\+\-\@\t\r]/', $value) ? "'" . $value : $value;
        };

        $matchingRecords = $service->count($filters);
        $rows = $service->list($filters, 1, 2000);
        $currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
        $totalAmount = 0.0;
        $paidAmount = 0.0;
        $exportRows = [];

        foreach ($rows as $row) {
            $amount = (float)($row['amount'] ?? 0);
            $paid = (float)($row['paid_amount'] ?? 0);
            $totalAmount += $amount;
            $paidAmount += $paid;
            $exportRows[] = [
                'voucher_no' => $safe($row['voucher_no'] ?? ''),
                'issue_date' => $row['issue_date'] ?? '',
                'due_date' => $row['due_date'] ?? '',
                'candidate_name' => $safe($row['candidate_name'] ?? ''),
                'father_name' => $safe($row['father_name'] ?? ''),
                'phone' => $safe($row['phone'] ?? ''),
                'session_name' => $safe($row['session_name'] ?? 'No session'),
                'technology_name' => $safe($row['technology_name'] ?? 'Program not selected'),
                'linked_roll_no' => $safe($row['linked_roll_no'] ?? ''),
                'legacy_form_no' => $safe($row['legacy_form_no'] ?? ''),
                'workflow_status' => $safe($row['workflow_status'] ?? ''),
                'linked_admission_status' => $safe($row['linked_admission_status'] ?? ''),
                'amount' => $amount,
                'paid_amount' => $paid,
                'status' => strtoupper((string)($row['status'] ?? '')),
            ];
        }

        $columns = [
            ['key' => 'voucher_no', 'label' => 'Voucher No'],
            ['key' => 'legacy_form_no', 'label' => 'Legacy Form No'],
            ['key' => 'issue_date', 'label' => 'Issue Date', 'type' => 'date'],
            ['key' => 'due_date', 'label' => 'Due Date', 'type' => 'date'],
            ['key' => 'candidate_name', 'label' => 'Candidate'],
            ['key' => 'father_name', 'label' => 'Father Name'],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'session_name', 'label' => 'Session'],
            ['key' => 'technology_name', 'label' => 'Program'],
            ['key' => 'linked_roll_no', 'label' => 'Roll No'],
            ['key' => 'workflow_status', 'label' => 'Workflow Stage'],
            ['key' => 'linked_admission_status', 'label' => 'Admission Lifecycle'],
            ['key' => 'amount', 'label' => 'Amount', 'type' => 'currency'],
            ['key' => 'paid_amount', 'label' => 'Paid', 'type' => 'currency'],
            ['key' => 'status', 'label' => 'Status'],
        ];
        $period = trim((string)($filters['date_from'] ?? '')) || trim((string)($filters['date_to'] ?? ''))
            ? trim((string)($filters['date_from'] ?: 'Start')) . ' to ' . trim((string)($filters['date_to'] ?: 'Today'))
            : 'All dates';

        $summaryCards = [
            ['label' => 'Vouchers', 'value' => number_format(count($exportRows))],
            ['label' => 'Total Amount', 'value' => $currency . ' ' . number_format($totalAmount, 2)],
            ['label' => 'Paid Amount', 'value' => $currency . ' ' . number_format($paidAmount, 2), 'class' => 'text-positive'],
        ];
        if ($matchingRecords > count($exportRows)) {
            $summaryCards[] = ['label' => 'Export Rows', 'value' => number_format(count($exportRows)) . ' of ' . number_format($matchingRecords)];
        }

        return [
            'source' => 'admission_form_vouchers',
            'doc_type' => $docType,
            'title' => 'Admission Intake Register',
            'subtitle' => $period,
            'institution_name' => $institutionName,
            'filename' => 'admission_form_vouchers_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $exportRows,
            'total_records' => count($exportRows),
            'summary_cards' => $summaryCards,
            'metrics' => [
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
                'matching_records' => $matchingRecords,
                'exported_records' => count($exportRows),
            ],
            'pdf_columns' => [
                ['key' => 'voucher_no', 'label' => 'Voucher'],
                ['key' => 'issue_date', 'label' => 'Issue', 'type' => 'date'],
                ['key' => 'candidate_name', 'label' => 'Candidate'],
                ['key' => 'phone', 'label' => 'Phone'],
                ['key' => 'technology_name', 'label' => 'Program'],
                ['key' => 'paid_amount', 'label' => 'Paid', 'type' => 'currency'],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'filters' => $params
        ];
    }

    private function resolveAdmissionReportsData(string $docType, array $params, string $institutionName): array {
        $service = new AdmissionReportsService($this->conn, $this->institutionId, $this->activeSessionId, $this->timezone);
        $report = $service->build($params + ['limit' => 2000]);
        $dateFrom = $report['date_from'];
        $dateTo = $report['date_to'];
        $status = $report['status_filter'];
        $dateBasisLabel = ($report['date_basis'] ?? 'issue') === 'payment' ? 'Payment Date' : 'Issue Date';
        $selectedProgramName = (string)($report['selected_program_name'] ?? 'All Programs');

        $currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
        $rows = [];
        foreach ($report['actionableLeads'] as $row) {
            $rows[] = [
                'issue_date' => $row['issue_date'] ?? '',
                'voucher_no' => $row['voucher_no'] ?? '',
                'candidate_name' => $row['candidate_name'] ?? '',
                'father_name' => $row['father_name'] ?? '',
                'phone' => $row['phone'] ?? '',
                'program_name' => $row['program_name'] ?? 'Not Selected',
                'status' => AdmissionReportsService::statusLabel((string)($row['funnel_status'] ?? '')),
                'amount' => (float)($row['amount'] ?? 0),
                'paid_amount' => (float)($row['paid_amount'] ?? 0),
                'linked_roll_no' => $row['linked_roll_no'] ?? '',
            ];
        }

        $columns = [
            ['key' => 'issue_date', 'label' => 'Issue Date', 'type' => 'date'],
            ['key' => 'voucher_no', 'label' => 'Voucher No'],
            ['key' => 'candidate_name', 'label' => 'Candidate'],
            ['key' => 'father_name', 'label' => 'Father Name'],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'program_name', 'label' => 'Program'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'amount', 'label' => 'Form Fee', 'type' => 'currency'],
            ['key' => 'paid_amount', 'label' => 'Paid', 'type' => 'currency'],
            ['key' => 'linked_roll_no', 'label' => 'Roll No'],
        ];
        $pdfColumns = [
            ['key' => 'issue_date', 'label' => 'Issue Date', 'type' => 'date'],
            ['key' => 'voucher_no', 'label' => 'Voucher No'],
            ['key' => 'candidate_name', 'label' => 'Candidate'],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'program_name', 'label' => 'Program'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'paid_amount', 'label' => 'Paid', 'type' => 'currency'],
        ];

        $kpis = $report['funnelKPIs'];
        $matchingRecords = (int)($report['actionable_total'] ?? count($rows));
        $fileSlug = strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '_', $selectedProgramName . '_' . AdmissionReportsService::statusLabel($status)));
        $fileSlug = trim($fileSlug, '_') ?: 'all_programs';
        $summaryCards = [
            ['label' => 'Forms Issued', 'value' => number_format((int)$kpis['forms_issued'])],
            ['label' => 'Forms Sold', 'value' => number_format((int)$kpis['forms_sold'])],
            ['label' => 'Admissions Confirmed', 'value' => number_format((int)$kpis['admissions_confirmed'])],
            ['label' => 'Form Revenue', 'value' => $currency . ' ' . number_format((float)$kpis['form_revenue'], 2), 'class' => 'text-positive'],
            ['label' => 'Pending Follow-up', 'value' => number_format((int)$kpis['pending_followup'])],
            ['label' => 'Conversion Rate', 'value' => $kpis['conversion_rate'] . '%'],
        ];
        if ($matchingRecords > count($rows)) {
            $summaryCards[] = ['label' => 'Export Rows', 'value' => number_format(count($rows)) . ' of ' . number_format($matchingRecords)];
        }

        return [
            'source' => 'admission_reports',
            'doc_type' => $docType,
            'title' => 'Admission Form Funnel',
            'subtitle' => $dateBasisLabel . ': ' . date('d M Y', strtotime($dateFrom)) . ' to ' . date('d M Y', strtotime($dateTo)) . ' · ' . $selectedProgramName . ' · ' . AdmissionReportsService::statusLabel($status),
            'institution_name' => $institutionName,
            'filename' => 'admission_form_funnel_' . $dateFrom . '_to_' . $dateTo . '_' . $fileSlug,
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => $summaryCards,
            'metrics' => [
                'forms_issued' => (int)$kpis['forms_issued'],
                'forms_sold' => (int)$kpis['forms_sold'],
                'admissions_confirmed' => (int)$kpis['admissions_confirmed'],
                'voucher_paid_amount' => (float)$kpis['form_revenue'],
                'matching_records' => $matchingRecords,
                'exported_records' => count($rows),
            ],
            'pdf_columns' => $pdfColumns,
            'filters' => $params
        ];
    }

    private function resolveSbteRegistrationReportData(string $docType, array $params, string $institutionName): array {
        $service = new SbteRegistrationService($this->conn, $this->institutionId);
        $currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
        $report = $service->buildReport($params, $docType === 'csv' ? 50000 : 2000);
        if ($report['truncated']) {
            throw new RuntimeException('The SBTE report is too large to preview. Narrow the filters and try again.');
        }
        $summaryParams = $params;
        $summaryParams['registration_status'] = 'all';
        $summary = $service->buildReport($summaryParams, 50000)['summary'];
        $rows = [];
        foreach ($report['rows'] as $studentRow) {
            $payments = $studentRow['payments'] ?: [[
                'sequence_no' => null, 'fee_type' => null, 'amount' => null,
                'bank_submission_date' => null, 'challan_number' => null,
            ]];
            foreach ($payments as $payment) {
                $row = $studentRow;
                $row['student'] = $row['name'] . ($row['father_name'] ? ' / ' . $row['father_name'] : '');
                $row['placement'] = $row['technology_name'] . ' / ' . ($row['class_name'] ?: 'No class') . ' / ' . ($row['section'] ?: 'No section');
                $row['pending_days_display'] = $row['pending_days'] === null ? '—' : $row['pending_days'] . ' days';
                $sequence = (int)($payment['sequence_no'] ?? 0);
                $row['fee_round'] = $sequence > 0 ? ($sequence === 1 ? 'Registration Fee' : 'Late Fee ' . ($sequence - 1)) : 'No fee recorded';
                $row['fee_type_label'] = ($payment['fee_type'] ?? '') === 'late_fee' ? 'Late Fee' : 'Registration Fee';
                $row['payment_amount'] = $payment['amount'] ?? null;
                $row['payment_bank_date'] = $payment['bank_submission_date'] ?? null;
                $row['payment_challan'] = $payment['challan_number'] ?? null;
                $rows[] = $row;
            }
        }
        $columns = [
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'name', 'label' => 'Student'],
            ['key' => 'father_name', 'label' => 'Father / Guardian'],
            ['key' => 'technology_name', 'label' => 'Technology'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'session_name', 'label' => 'Session'],
            ['key' => 'registration_form_number', 'label' => 'Registration Form No'],
            ['key' => 'form_issue_date', 'label' => 'Form Issue Date', 'type' => 'date'],
            ['key' => 'fee_round', 'label' => 'Fee Round'],
            ['key' => 'payment_amount', 'label' => 'Fee Amount', 'type' => 'currency'],
            ['key' => 'payment_bank_date', 'label' => 'Submitted to Bank', 'type' => 'date'],
            ['key' => 'payment_challan', 'label' => 'Challan No'],
            ['key' => 'total_fees', 'label' => 'Student Total Fees', 'type' => 'currency'],
            ['key' => 'lifecycle_label', 'label' => 'Registration Status'],
            ['key' => 'form_returned_date', 'label' => 'REG Received Date', 'type' => 'date'],
            ['key' => 'sbte_forward_date', 'label' => 'Sent to SBTE Date', 'type' => 'date'],
            ['key' => 'pending_days_display', 'label' => 'Pending'],
            ['key' => 'aging_band', 'label' => 'Aging'],
        ];
        $pdfColumns = [
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'student', 'label' => 'Student / Father'],
            ['key' => 'placement', 'label' => 'Technology / Class / Section'],
            ['key' => 'registration_form_number', 'label' => 'Form No'],
            ['key' => 'form_issue_date', 'label' => 'Issued', 'type' => 'date'],
            ['key' => 'fee_round', 'label' => 'Fee Round'],
            ['key' => 'payment_amount', 'label' => 'Amount', 'type' => 'currency'],
            ['key' => 'payment_challan', 'label' => 'Challan'],
            ['key' => 'lifecycle_label', 'label' => 'Status'],
            ['key' => 'form_returned_date', 'label' => 'Received', 'type' => 'date'],
            ['key' => 'sbte_forward_date', 'label' => 'Sent', 'type' => 'date'],
        ];
        $statusLabels = ['all' => 'Complete Register', 'not_issued' => 'Not Issued', 'awaiting_return' => 'Awaiting Return', 'received' => 'REG Received', 'sent' => 'Sent to SBTE', 'overdue' => 'Overdue Returns'];
        $status = $report['filters']['status'];

        return [
            'source' => 'sbte_registration_reports',
            'doc_type' => $docType,
            'title' => 'SBTE Registration Report',
            'subtitle' => $statusLabels[$status] . ' · ' . count($report['rows']) . ' students · ' . count($rows) . ' fee records',
            'institution_name' => $institutionName,
            'filename' => 'sbte_registration_' . $status . '_' . date('Y-m-d'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Total Students', 'value' => number_format((int)$summary['total'])],
                ['label' => 'Not Issued', 'value' => number_format((int)$summary['not_issued'])],
                ['label' => 'Awaiting Return', 'value' => number_format((int)$summary['awaiting_return'])],
                ['label' => 'REG Received', 'value' => number_format((int)$summary['received']), 'class' => 'text-positive'],
                ['label' => 'Sent to SBTE', 'value' => number_format((int)$summary['sent']), 'class' => 'text-positive'],
                ['label' => 'Overdue Returns', 'value' => number_format((int)$summary['overdue'])],
                ['label' => 'Late Fee Students', 'value' => number_format((int)$summary['students_with_late_fees'])],
                ['label' => 'Late Fees', 'value' => $currency . ' ' . number_format((float)$summary['late_fees'], 2)],
                ['label' => 'Total Fees', 'value' => $currency . ' ' . number_format((float)$summary['total_fees'], 2)],
            ],
            'metrics' => $summary,
            'pdf_columns' => $pdfColumns,
            'filters' => $report['filters'],
            'signature_labels' => ['Prepared by', 'Checked by', 'Principal / Authorized Signatory'],
        ];
    }

    private function resolveSbteRegistrationSummaryData(string $docType, array $params, string $institutionName): array {
        $currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
        $params['registration_status'] = 'all';
        $params['search'] = '';
        $report = (new SbteRegistrationService($this->conn, $this->institutionId))->buildReport($params, 50000);
        if ($report['truncated']) {
            throw new RuntimeException('The SBTE summary is too large to export. Narrow the filters and try again.');
        }
        $rows = array_map(static function (array $row): array {
            $row['returned_rate_display'] = number_format((float)$row['returned_rate'], 1) . '%';
            $row['sent_rate_display'] = number_format((float)$row['sent_rate'], 1) . '%';
            return $row;
        }, $report['breakdown']);
        $columns = [
            ['key' => 'technology_name', 'label' => 'Technology'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'total', 'label' => 'Total Students'],
            ['key' => 'not_issued', 'label' => 'Not Issued'],
            ['key' => 'awaiting_return', 'label' => 'Awaiting Return'],
            ['key' => 'received', 'label' => 'REG Received'],
            ['key' => 'sent', 'label' => 'Sent to SBTE'],
            ['key' => 'overdue', 'label' => 'Overdue Returns'],
            ['key' => 'students_with_late_fees', 'label' => 'Late Fee Students'],
            ['key' => 'registration_fees', 'label' => 'Registration Fees', 'type' => 'currency'],
            ['key' => 'late_fees', 'label' => 'Late Fees', 'type' => 'currency'],
            ['key' => 'total_fees', 'label' => 'Total Fees', 'type' => 'currency'],
            ['key' => 'returned_rate_display', 'label' => 'Return Rate'],
            ['key' => 'sent_rate_display', 'label' => 'Sent Rate'],
        ];

        return [
            'source' => 'sbte_registration_summary',
            'doc_type' => $docType,
            'title' => 'SBTE Technology & Class Summary',
            'subtitle' => count($rows) . ' technology/class groups · overdue after ' . (int)$report['filters']['overdueDays'] . ' days',
            'institution_name' => $institutionName,
            'filename' => 'sbte_technology_class_summary_' . date('Y-m-d'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'record_label' => 'technology/class groups',
            'summary_cards' => [
                ['label' => 'Total Students', 'value' => number_format((int)$report['summary']['total'])],
                ['label' => 'Not Issued', 'value' => number_format((int)$report['summary']['not_issued'])],
                ['label' => 'Awaiting Return', 'value' => number_format((int)$report['summary']['awaiting_return'])],
                ['label' => 'REG Received', 'value' => number_format((int)$report['summary']['received']), 'class' => 'text-positive'],
                ['label' => 'Sent to SBTE', 'value' => number_format((int)$report['summary']['sent']), 'class' => 'text-positive'],
                ['label' => 'Overdue Returns', 'value' => number_format((int)$report['summary']['overdue'])],
                ['label' => 'Late Fee Students', 'value' => number_format((int)$report['summary']['students_with_late_fees'])],
                ['label' => 'Late Fees', 'value' => $currency . ' ' . number_format((float)$report['summary']['late_fees'], 2)],
                ['label' => 'Total Fees', 'value' => $currency . ' ' . number_format((float)$report['summary']['total_fees'], 2)],
            ],
            'metrics' => $report['summary'],
            'pdf_columns' => [
                ['key' => 'technology_name', 'label' => 'Technology'],
                ['key' => 'class_name', 'label' => 'Class'],
                ['key' => 'total', 'label' => 'Students'],
                ['key' => 'students_with_late_fees', 'label' => 'Late Fee Students'],
                ['key' => 'registration_fees', 'label' => 'Registration Fees', 'type' => 'currency'],
                ['key' => 'late_fees', 'label' => 'Late Fees', 'type' => 'currency'],
                ['key' => 'total_fees', 'label' => 'Total Fees', 'type' => 'currency'],
                ['key' => 'sent_rate_display', 'label' => 'Sent Rate'],
            ],
            'filters' => $report['filters'],
            'signature_labels' => ['Prepared by', 'Checked by', 'Principal / Authorized Signatory'],
        ];
    }

    private function resolveAdmissionWorkflowData(string $docType, array $params, string $institutionName): array {
        $service = new AdmissionWorkflowReportService(
            $this->conn,
            $this->institutionId,
            $this->activeSessionId,
            $this->timezone
        );
        $report = $service->build($params);
        $filters = $report['filters'];
        $metadata = $report['metadata'];
        $summary = $report['summary'];
        $sessionName = (string)$metadata['session']['session_name'];
        $stageLabel = $service->stageLabel((string)$filters['stage']);
        $formatDateTime = fn(?string $value): string => $value
            ? (new DateTimeImmutable($value, $this->timezone))->format('d M Y h:i A')
            : 'Not recorded';
        $nextAction = static fn(string $stage): string => match ($stage) {
            'awaiting_payment' => 'Review payment',
            'details_missing' => 'Complete details',
            'ready' => 'Confirm admission',
            default => 'Open admission',
        };
        $context = [
            'academic_session' => $sessionName,
            'stage_filter' => $stageLabel,
            'technology_filter' => (string)($filters['technology_name'] ?? 'All technologies'),
            'shift_filter' => $filters['shift'] === 'all' ? 'All shifts' : (string)$filters['shift'],
            'admission_type_filter' => $filters['admission_type'] === 'all' ? 'All admission types' : ucwords(str_replace('_', ' ', (string)$filters['admission_type'])),
            'hold_filter' => $filters['hold_state'] === 'all' ? 'All hold states' : ucwords((string)$filters['hold_state']),
            'search_filter' => $filters['search'] !== '' ? (string)$filters['search'] : 'None',
        ];
        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = $context + [
                'reference' => (string)$row['reference'],
                'candidate' => (string)$row['student_name'],
                'father_name' => (string)$row['father_name'],
                'phone' => (string)$row['phone'],
                'email' => (string)$row['email'],
                'program_shift' => (string)$row['technology_name'] . ' / ' . (string)$row['shift'],
                'stage' => (string)$row['stage_label'],
                'payment_state' => !empty($row['payment_eligible']) ? 'Required fees paid' : (string)$row['payment_message'],
                'outstanding' => (float)$row['outstanding_required_amount'],
                'missing_details' => empty($row['missing_fields']) ? 'None' : implode(', ', $row['missing_fields']),
                'hold_state' => ucwords((string)$row['hold_state']),
                'hold_deadline' => $formatDateTime($row['seat_reserved_until']),
                'stage_entered_at' => $formatDateTime($row['stage_entered_at']),
                'next_action' => $nextAction((string)$row['stage']),
            ];
        }
        $tableColumns = [
            ['key' => 'reference', 'label' => 'Reference'],
            ['key' => 'candidate', 'label' => 'Candidate'],
            ['key' => 'program_shift', 'label' => 'Program / Shift'],
            ['key' => 'stage', 'label' => 'Current Stage'],
            ['key' => 'payment_state', 'label' => 'Payment State'],
            ['key' => 'hold_deadline', 'label' => 'Hold Deadline'],
            ['key' => 'next_action', 'label' => 'Next Action'],
        ];
        $csvColumns = array_merge([
            ['key' => 'academic_session', 'label' => 'Academic Session'],
            ['key' => 'stage_filter', 'label' => 'Stage Filter'],
            ['key' => 'technology_filter', 'label' => 'Technology Filter'],
            ['key' => 'shift_filter', 'label' => 'Shift Filter'],
            ['key' => 'admission_type_filter', 'label' => 'Admission Type Filter'],
            ['key' => 'hold_filter', 'label' => 'Hold Filter'],
            ['key' => 'search_filter', 'label' => 'Search Filter'],
        ], [
            ['key' => 'reference', 'label' => 'Reference'],
            ['key' => 'candidate', 'label' => 'Candidate'],
            ['key' => 'father_name', 'label' => 'Father / Guardian'],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'program_shift', 'label' => 'Program / Shift'],
            ['key' => 'stage', 'label' => 'Current Stage'],
            ['key' => 'payment_state', 'label' => 'Payment State'],
            ['key' => 'outstanding', 'label' => 'Outstanding Required Amount', 'type' => 'currency'],
            ['key' => 'missing_details', 'label' => 'Missing Details'],
            ['key' => 'hold_state', 'label' => 'Hold State'],
            ['key' => 'hold_deadline', 'label' => 'Hold Deadline'],
            ['key' => 'stage_entered_at', 'label' => 'Stage Entered At'],
            ['key' => 'next_action', 'label' => 'Next Action'],
        ]);
        $historyValue = !empty($metadata['history_duration_available'])
            ? 'Complete (' . (int)$summary['history_recorded'] . ' of ' . (int)$summary['history_total'] . ')'
            : 'Incomplete - duration metrics unavailable (' . (int)$summary['history_recorded'] . ' of ' . (int)$summary['history_total'] . ')';

        return [
            'source' => 'admission_workflow',
            'doc_type' => $docType,
            'title' => 'Admission Workflow',
            'subtitle' => $sessionName . ' - ' . $stageLabel,
            'institution_name' => $institutionName,
            'filename' => 'admission_workflow_' . strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '_', $sessionName . '_' . $filters['stage']), '_')),
            'columns' => $csvColumns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Awaiting Payment', 'value' => number_format((int)$summary['awaiting_payment'])],
                ['label' => 'Details Missing', 'value' => number_format((int)$summary['details_missing'])],
                ['label' => 'Ready to Confirm', 'value' => number_format((int)$summary['ready'])],
                ['label' => 'Confirmed', 'value' => number_format((int)$summary['confirmed'])],
            ],
            'metrics' => $summary,
            'pdf_columns' => $tableColumns,
            'filters' => $filters,
            'report_details' => [
                ['label' => 'Academic Session', 'value' => $sessionName],
                ['label' => 'Stage', 'value' => $stageLabel],
                ['label' => 'Technology', 'value' => $context['technology_filter']],
                ['label' => 'Shift', 'value' => $context['shift_filter']],
                ['label' => 'Admission Type', 'value' => $context['admission_type_filter']],
                ['label' => 'Hold State', 'value' => $context['hold_filter']],
                ['label' => 'Search', 'value' => $context['search_filter']],
                ['label' => 'Matching Records', 'value' => number_format((int)$report['matching_records'])],
                ['label' => 'History Coverage', 'value' => $historyValue],
                ['label' => 'Count Basis', 'value' => $metadata['count_basis']],
            ],
            'signature_labels' => ['Prepared by', 'Checked by', 'Principal / Authorized Signatory'],
        ];
    }

    private function resolveAdmissionsComparisonData(string $docType, array $params, string $institutionName): array {
        $service = new AdmissionsComparisonService(
            $this->conn,
            $this->institutionId,
            $this->activeSessionId,
            $this->timezone
        );
        $reportMode = (string)($params['report_mode'] ?? 'comparison');
        if (!in_array($reportMode, ['single', 'comparison'], true)) {
            throw new InvalidArgumentException('Invalid confirmed admissions report mode.');
        }
        $report = $reportMode === 'single' ? $service->buildSingleSession($params) : $service->build($params);
        if ($reportMode === 'single') {
            return $this->formatSingleAdmissionsExport($docType, $report, $institutionName);
        }
        if (($report['filters']['breakdown'] ?? 'technology_shift') === 'city') {
            return $this->formatCityAdmissionsComparisonExport($docType, $report, $institutionName);
        }
        if (($report['filters']['breakdown'] ?? 'technology_shift') === 'grade') {
            return $this->formatGradeAdmissionsComparisonExport($docType, $report, $institutionName);
        }

        $metadata = $report['metadata'];
        $filters = $report['filters'];
        $totals = $report['totals'];
        $previousSessionLabel = self::compactSessionLabel((string)$metadata['comparison_session']['session_name']);
        $currentSessionLabel = self::compactSessionLabel((string)$metadata['current_session']['session_name']);
        $subtotals = [];
        foreach ($report['subtotals'] as $subtotal) {
            $subtotals[(int)$subtotal['technology_id']] = $subtotal;
        }

        $modeLabel = (string)$metadata['mode_label'];
        $technologyLabel = (int)$filters['technology_id'] > 0 && !empty($report['rows'])
            ? (string)$report['rows'][0]['technology_name']
            : 'All technologies';
        $shiftLabel = $filters['shift'] === 'all' ? 'All shifts' : (string)$filters['shift'];
        $admissionTypeLabel = $filters['admission_type'] === 'all'
            ? 'All admission types'
            : ucwords(str_replace('_', ' ', (string)$filters['admission_type']));
        $gradeLabel = $this->admissionGradeFilterLabel((string)($filters['grade'] ?? 'all'));
        $context = [
            'comparison_session' => (string)$metadata['comparison_session']['session_name'],
            'comparison_cutoff' => (string)$metadata['comparison_cutoff'],
            'current_session' => (string)$metadata['current_session']['session_name'],
            'current_cutoff' => (string)$metadata['current_cutoff'],
            'comparison_mode' => $modeLabel,
            'status_scope' => (string)$metadata['status_label'],
            'technology_filter' => $technologyLabel,
            'shift_filter' => $shiftLabel,
            'admission_type_filter' => $admissionTypeLabel,
            'grade_filter' => $gradeLabel,
        ];
        $formatPercent = static function (?float $percent, int $current): string {
            return $percent === null
                ? ($current > 0 ? 'New' : 'N/A')
                : number_format($percent, 1) . '%';
        };

        $exportRows = [];
        foreach ($report['rows'] as $index => $row) {
            $exportRows[] = $context + [
                'row_type' => 'Detail',
                'technology_name' => (string)$row['technology_name'],
                'shift' => (string)$row['shift'],
                'previous_count' => (int)$row['previous_count'],
                'current_count' => (int)$row['current_count'],
                'change' => (int)$row['change'],
                'change_percent' => $formatPercent($row['change_percent'], (int)$row['current_count']),
                'current_share_percent' => number_format((float)$row['current_share_percent'], 1) . '%',
            ];

            $technologyId = (int)$row['technology_id'];
            $nextTechnologyId = isset($report['rows'][$index + 1])
                ? (int)$report['rows'][$index + 1]['technology_id']
                : null;
            if ($technologyId !== $nextTechnologyId && isset($subtotals[$technologyId])) {
                $subtotal = $subtotals[$technologyId];
                $exportRows[] = $context + [
                    'row_type' => 'Subtotal',
                    'technology_name' => (string)$subtotal['technology_name'],
                    'shift' => 'Total',
                    'previous_count' => (int)$subtotal['previous_count'],
                    'current_count' => (int)$subtotal['current_count'],
                    'change' => (int)$subtotal['change'],
                    'change_percent' => $formatPercent($subtotal['change_percent'], (int)$subtotal['current_count']),
                    'current_share_percent' => '',
                ];
            }
        }
        $exportRows[] = $context + [
            'row_type' => 'Overall total',
            'technology_name' => 'Overall total',
            'shift' => 'All shifts',
            'previous_count' => (int)$totals['previous_count'],
            'current_count' => (int)$totals['current_count'],
            'change' => (int)$totals['change'],
            'change_percent' => $formatPercent($totals['change_percent'], (int)$totals['current_count']),
            'current_share_percent' => (int)$totals['current_count'] > 0 ? '100.0%' : '0.0%',
        ];

        $comparisonColumns = [
            ['key' => 'technology_name', 'label' => 'Technology'],
            ['key' => 'shift', 'label' => 'Shift'],
            ['key' => 'previous_count', 'label' => 'Previous (' . $previousSessionLabel . ')'],
            ['key' => 'current_count', 'label' => 'Current (' . $currentSessionLabel . ')'],
            ['key' => 'change', 'label' => 'Difference'],
            ['key' => 'change_percent', 'label' => 'Difference %'],
            ['key' => 'current_share_percent', 'label' => 'Current Share'],
        ];
        $csvColumns = array_merge([
            ['key' => 'comparison_session', 'label' => 'Previous Session'],
            ['key' => 'comparison_cutoff', 'label' => 'Previous Cutoff'],
            ['key' => 'current_session', 'label' => 'Current Session'],
            ['key' => 'current_cutoff', 'label' => 'Current Cutoff'],
            ['key' => 'comparison_mode', 'label' => 'Comparison Mode'],
            ['key' => 'status_scope', 'label' => 'Status Scope'],
            ['key' => 'technology_filter', 'label' => 'Technology Filter'],
            ['key' => 'shift_filter', 'label' => 'Shift Filter'],
            ['key' => 'admission_type_filter', 'label' => 'Admission Type Filter'],
            ['key' => 'grade_filter', 'label' => 'Previous Academic Grade Filter'],
        ], $comparisonColumns);
        $subtitle = sprintf(
            '%s through %s vs %s through %s - %s - %s',
            $context['comparison_session'],
            date('d M Y', strtotime($context['comparison_cutoff'])),
            $context['current_session'],
            date('d M Y', strtotime($context['current_cutoff'])),
            $modeLabel,
            $metadata['status_label']
        );
        $fileSuffix = trim((string)preg_replace(
            '/[^a-z0-9]+/i',
            '_',
            $context['comparison_session'] . '_vs_' . $context['current_session']
        ), '_');

        return [
            'source' => 'admissions_comparison',
            'doc_type' => $docType,
            'title' => 'Admissions Comparison',
            'subtitle' => $subtitle,
            'institution_name' => $institutionName,
            'filename' => 'admissions_comparison_' . strtolower($fileSuffix),
            'columns' => $csvColumns,
            'rows' => $exportRows,
            'total_records' => count($exportRows),
            'summary_cards' => [
                ['label' => 'Previous Admissions (' . $previousSessionLabel . ')', 'value' => number_format((int)$totals['previous_count'])],
                ['label' => 'Current Admissions (' . $currentSessionLabel . ')', 'value' => number_format((int)$totals['current_count'])],
                ['label' => 'Difference', 'value' => ((int)$totals['change'] > 0 ? '+' : '') . number_format((int)$totals['change'])],
                ['label' => 'Difference %', 'value' => $formatPercent($totals['change_percent'], (int)$totals['current_count'])],
            ],
            'metrics' => $totals,
            'pdf_columns' => $comparisonColumns,
            'filters' => $filters,
            'report_details' => [
                ['label' => 'Previous Intake', 'value' => $context['comparison_session'] . ' through ' . date('d M Y', strtotime($context['comparison_cutoff']))],
                ['label' => 'Current Intake', 'value' => $context['current_session'] . ' through ' . date('d M Y', strtotime($context['current_cutoff']))],
                ['label' => 'Mode', 'value' => $modeLabel],
                ['label' => 'Status Scope', 'value' => $metadata['status_label']],
                ['label' => 'Technology', 'value' => $technologyLabel],
                ['label' => 'Shift', 'value' => $shiftLabel],
                ['label' => 'Admission Type', 'value' => $admissionTypeLabel],
                ['label' => 'Previous Academic Grade', 'value' => $gradeLabel],
                ['label' => 'Count Basis', 'value' => $metadata['count_basis']],
            ],
            'signature_labels' => ['Prepared by', 'Checked by', 'Principal / Authorized Signatory'],
        ];
    }

    private function formatSingleAdmissionsExport(string $docType, array $report, string $institutionName): array {
        $metadata = $report['metadata'];
        $filters = $report['filters'];
        $isCity = ($filters['breakdown'] ?? 'technology_shift') === 'city';
        $isGrade = ($filters['breakdown'] ?? 'technology_shift') === 'grade';
        $sessionName = (string)$metadata['session']['session_name'];
        $context = [
            'session' => $sessionName,
            'cutoff' => (string)$metadata['cutoff'],
            'status_scope' => (string)$metadata['status_label'],
            'breakdown' => $isCity ? 'Domicile City' : ($isGrade ? 'Previous Academic Grade' : 'Technology & Shift'),
            'grade_filter' => $this->admissionGradeFilterLabel((string)($filters['grade'] ?? 'all')),
        ];
        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = $context + [
                'row_type' => 'Detail',
                'group_name' => (string)($isCity ? $row['city_name'] : ($isGrade ? $row['grade_name'] : $row['technology_name'])),
                'shift' => ($isCity || $isGrade) ? '' : (string)$row['shift'],
                'admissions' => (int)$row['count'],
                'share' => number_format((float)$row['share_percent'], 1) . '%',
            ];
        }
        $rows[] = $context + [
            'row_type' => 'Overall total',
            'group_name' => 'Overall total',
            'shift' => ($isCity || $isGrade) ? '' : 'All shifts',
            'admissions' => (int)$report['totals']['count'],
            'share' => (int)$report['totals']['count'] > 0 ? '100.0%' : '0.0%',
        ];
        $tableColumns = [
            ['key' => 'group_name', 'label' => $isCity ? 'Domicile City' : ($isGrade ? 'Grade' : 'Technology')],
        ];
        if (!$isCity && !$isGrade) $tableColumns[] = ['key' => 'shift', 'label' => 'Shift'];
        $tableColumns[] = ['key' => 'admissions', 'label' => 'Admissions'];
        $tableColumns[] = ['key' => 'share', 'label' => 'Share'];
        $csvContext = [
            ['key' => 'session', 'label' => 'Academic Session'],
            ['key' => 'cutoff', 'label' => 'Cutoff'],
            ['key' => 'status_scope', 'label' => 'Status Scope'],
            ['key' => 'breakdown', 'label' => 'Breakdown'],
            ['key' => 'grade_filter', 'label' => 'Previous Academic Grade Filter'],
        ];
        $details = [
            ['label' => 'Academic Session', 'value' => $sessionName],
            ['label' => 'Cutoff', 'value' => date('d M Y', strtotime((string)$metadata['cutoff']))],
            ['label' => 'Status Scope', 'value' => $metadata['status_label']],
            ['label' => 'Breakdown', 'value' => $context['breakdown']],
            ['label' => 'Previous Academic Grade', 'value' => $context['grade_filter']],
            ['label' => 'Count Basis', 'value' => $metadata['count_basis']],
        ];
        if ($isCity && is_array($metadata['city_coverage'] ?? null)) {
            $details[] = ['label' => 'City Data Coverage', 'value' => number_format((float)$metadata['city_coverage']['percent'], 1) . '% (' . (int)$metadata['city_coverage']['recorded'] . ' of ' . (int)$metadata['city_coverage']['total'] . ')'];
        }
        if ($isGrade && is_array($metadata['grade_coverage'] ?? null)) {
            $details[] = ['label' => 'Grade Data Coverage', 'value' => number_format((float)$metadata['grade_coverage']['percent'], 1) . '% (' . (int)$metadata['grade_coverage']['recorded'] . ' of ' . (int)$metadata['grade_coverage']['total'] . ')'];
        }
        $slug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '_', $sessionName), '_'));
        return [
            'source' => 'admissions_comparison',
            'doc_type' => $docType,
            'title' => 'Confirmed Admissions',
            'subtitle' => $sessionName . ' through ' . date('d M Y', strtotime((string)$metadata['cutoff'])) . ' - ' . $context['breakdown'],
            'institution_name' => $institutionName,
            'filename' => 'confirmed_admissions_' . $slug . '_' . ($isCity ? 'city' : ($isGrade ? 'grade' : 'technology_shift')),
            'columns' => array_merge($csvContext, $tableColumns),
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Confirmed Admissions', 'value' => number_format((int)$report['totals']['count'])],
                ['label' => 'Breakdown', 'value' => $context['breakdown']],
            ],
            'metrics' => $report['totals'],
            'pdf_columns' => $tableColumns,
            'filters' => $filters,
            'report_details' => $details,
            'signature_labels' => ['Prepared by', 'Checked by', 'Principal / Authorized Signatory'],
        ];
    }

    private function formatCityAdmissionsComparisonExport(string $docType, array $report, string $institutionName): array {
        $metadata = $report['metadata'];
        $filters = $report['filters'];
        $totals = $report['totals'];
        $previousSessionLabel = self::compactSessionLabel((string)$metadata['comparison_session']['session_name']);
        $currentSessionLabel = self::compactSessionLabel((string)$metadata['current_session']['session_name']);
        $formatPercent = static fn(?float $percent, int $current): string => $percent === null
            ? ($current > 0 ? 'New' : 'N/A')
            : number_format($percent, 1) . '%';
        $context = [
            'previous_session' => (string)$metadata['comparison_session']['session_name'],
            'previous_cutoff' => (string)$metadata['comparison_cutoff'],
            'current_session' => (string)$metadata['current_session']['session_name'],
            'current_cutoff' => (string)$metadata['current_cutoff'],
            'comparison_mode' => (string)$metadata['mode_label'],
            'status_scope' => (string)$metadata['status_label'],
            'breakdown' => 'Domicile City',
            'grade_filter' => $this->admissionGradeFilterLabel((string)($filters['grade'] ?? 'all')),
        ];
        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = $context + [
                'row_type' => 'Detail',
                'city_name' => (string)$row['city_name'],
                'previous_count' => (int)$row['previous_count'],
                'current_count' => (int)$row['current_count'],
                'change' => (int)$row['change'],
                'change_percent' => $formatPercent($row['change_percent'], (int)$row['current_count']),
                'current_share_percent' => number_format((float)$row['current_share_percent'], 1) . '%',
            ];
        }
        $rows[] = $context + [
            'row_type' => 'Overall total',
            'city_name' => 'Overall total',
            'previous_count' => (int)$totals['previous_count'],
            'current_count' => (int)$totals['current_count'],
            'change' => (int)$totals['change'],
            'change_percent' => $formatPercent($totals['change_percent'], (int)$totals['current_count']),
            'current_share_percent' => (int)$totals['current_count'] > 0 ? '100.0%' : '0.0%',
        ];
        $tableColumns = [
            ['key' => 'city_name', 'label' => 'Domicile City'],
            ['key' => 'previous_count', 'label' => 'Previous (' . $previousSessionLabel . ')'],
            ['key' => 'current_count', 'label' => 'Current (' . $currentSessionLabel . ')'],
            ['key' => 'change', 'label' => 'Difference'],
            ['key' => 'change_percent', 'label' => 'Difference %'],
            ['key' => 'current_share_percent', 'label' => 'Current Share'],
        ];
        $csvColumns = array_merge([
            ['key' => 'previous_session', 'label' => 'Previous Session'],
            ['key' => 'previous_cutoff', 'label' => 'Previous Cutoff'],
            ['key' => 'current_session', 'label' => 'Current Session'],
            ['key' => 'current_cutoff', 'label' => 'Current Cutoff'],
            ['key' => 'comparison_mode', 'label' => 'Comparison Mode'],
            ['key' => 'status_scope', 'label' => 'Status Scope'],
            ['key' => 'breakdown', 'label' => 'Breakdown'],
            ['key' => 'grade_filter', 'label' => 'Previous Academic Grade Filter'],
        ], $tableColumns);
        $coverage = $metadata['city_coverage'];
        $suffix = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '_', $context['previous_session'] . '_vs_' . $context['current_session']), '_'));
        return [
            'source' => 'admissions_comparison',
            'doc_type' => $docType,
            'title' => 'Admissions City Comparison',
            'subtitle' => $context['previous_session'] . ' vs ' . $context['current_session'] . ' - ' . $metadata['mode_label'],
            'institution_name' => $institutionName,
            'filename' => 'admissions_city_comparison_' . $suffix,
            'columns' => $csvColumns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Previous Admissions (' . $previousSessionLabel . ')', 'value' => number_format((int)$totals['previous_count'])],
                ['label' => 'Current Admissions (' . $currentSessionLabel . ')', 'value' => number_format((int)$totals['current_count'])],
                ['label' => 'Difference', 'value' => ((int)$totals['change'] > 0 ? '+' : '') . number_format((int)$totals['change'])],
                ['label' => 'Difference %', 'value' => $formatPercent($totals['change_percent'], (int)$totals['current_count'])],
            ],
            'metrics' => $totals,
            'pdf_columns' => $tableColumns,
            'filters' => $filters,
            'report_details' => [
                ['label' => 'Previous Intake', 'value' => $context['previous_session'] . ' through ' . date('d M Y', strtotime($context['previous_cutoff']))],
                ['label' => 'Current Intake', 'value' => $context['current_session'] . ' through ' . date('d M Y', strtotime($context['current_cutoff']))],
                ['label' => 'Mode', 'value' => $metadata['mode_label']],
                ['label' => 'Status Scope', 'value' => $metadata['status_label']],
                ['label' => 'Breakdown', 'value' => 'Domicile City'],
                ['label' => 'Previous Academic Grade', 'value' => $context['grade_filter']],
                ['label' => 'Previous City Coverage', 'value' => number_format((float)$coverage['previous_percent'], 1) . '% (' . (int)$coverage['previous_recorded'] . ' of ' . (int)$coverage['previous_total'] . ')'],
                ['label' => 'Current City Coverage', 'value' => number_format((float)$coverage['current_percent'], 1) . '% (' . (int)$coverage['current_recorded'] . ' of ' . (int)$coverage['current_total'] . ')'],
                ['label' => 'Count Basis', 'value' => $metadata['count_basis']],
            ],
            'signature_labels' => ['Prepared by', 'Checked by', 'Principal / Authorized Signatory'],
        ];
    }

    private function formatGradeAdmissionsComparisonExport(string $docType, array $report, string $institutionName): array {
        $metadata = $report['metadata'];
        $filters = $report['filters'];
        $totals = $report['totals'];
        $previousSessionLabel = self::compactSessionLabel((string)$metadata['comparison_session']['session_name']);
        $currentSessionLabel = self::compactSessionLabel((string)$metadata['current_session']['session_name']);
        $formatPercent = static fn(?float $percent, int $current): string => $percent === null
            ? ($current > 0 ? 'New' : 'N/A')
            : number_format($percent, 1) . '%';
        $context = [
            'previous_session' => (string)$metadata['comparison_session']['session_name'],
            'previous_cutoff' => (string)$metadata['comparison_cutoff'],
            'current_session' => (string)$metadata['current_session']['session_name'],
            'current_cutoff' => (string)$metadata['current_cutoff'],
            'comparison_mode' => (string)$metadata['mode_label'],
            'status_scope' => (string)$metadata['status_label'],
            'breakdown' => 'Previous Academic Grade',
            'grade_filter' => $this->admissionGradeFilterLabel((string)($filters['grade'] ?? 'all')),
        ];
        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = $context + [
                'row_type' => 'Detail',
                'grade_name' => (string)$row['grade_name'],
                'previous_count' => (int)$row['previous_count'],
                'current_count' => (int)$row['current_count'],
                'change' => (int)$row['change'],
                'change_percent' => $formatPercent($row['change_percent'], (int)$row['current_count']),
                'current_share_percent' => number_format((float)$row['current_share_percent'], 1) . '%',
            ];
        }
        $rows[] = $context + [
            'row_type' => 'Overall total',
            'grade_name' => 'Overall total',
            'previous_count' => (int)$totals['previous_count'],
            'current_count' => (int)$totals['current_count'],
            'change' => (int)$totals['change'],
            'change_percent' => $formatPercent($totals['change_percent'], (int)$totals['current_count']),
            'current_share_percent' => (int)$totals['current_count'] > 0 ? '100.0%' : '0.0%',
        ];
        $tableColumns = [
            ['key' => 'grade_name', 'label' => 'Grade'],
            ['key' => 'previous_count', 'label' => 'Previous (' . $previousSessionLabel . ')'],
            ['key' => 'current_count', 'label' => 'Current (' . $currentSessionLabel . ')'],
            ['key' => 'change', 'label' => 'Difference'],
            ['key' => 'change_percent', 'label' => 'Difference %'],
            ['key' => 'current_share_percent', 'label' => 'Current Share'],
        ];
        $csvColumns = array_merge([
            ['key' => 'previous_session', 'label' => 'Previous Session'],
            ['key' => 'previous_cutoff', 'label' => 'Previous Cutoff'],
            ['key' => 'current_session', 'label' => 'Current Session'],
            ['key' => 'current_cutoff', 'label' => 'Current Cutoff'],
            ['key' => 'comparison_mode', 'label' => 'Comparison Mode'],
            ['key' => 'status_scope', 'label' => 'Status Scope'],
            ['key' => 'breakdown', 'label' => 'Breakdown'],
            ['key' => 'grade_filter', 'label' => 'Previous Academic Grade Filter'],
        ], $tableColumns);
        $coverage = $metadata['grade_coverage'];
        $suffix = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '_', $context['previous_session'] . '_vs_' . $context['current_session']), '_'));
        return [
            'source' => 'admissions_comparison',
            'doc_type' => $docType,
            'title' => 'Admissions Grade Comparison',
            'subtitle' => $context['previous_session'] . ' vs ' . $context['current_session'] . ' - ' . $metadata['mode_label'],
            'institution_name' => $institutionName,
            'filename' => 'admissions_grade_comparison_' . $suffix,
            'columns' => $csvColumns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Previous Admissions (' . $previousSessionLabel . ')', 'value' => number_format((int)$totals['previous_count'])],
                ['label' => 'Current Admissions (' . $currentSessionLabel . ')', 'value' => number_format((int)$totals['current_count'])],
                ['label' => 'Difference', 'value' => ((int)$totals['change'] > 0 ? '+' : '') . number_format((int)$totals['change'])],
                ['label' => 'Difference %', 'value' => $formatPercent($totals['change_percent'], (int)$totals['current_count'])],
            ],
            'metrics' => $totals,
            'pdf_columns' => $tableColumns,
            'filters' => $filters,
            'report_details' => [
                ['label' => 'Previous Intake', 'value' => $context['previous_session'] . ' through ' . date('d M Y', strtotime($context['previous_cutoff']))],
                ['label' => 'Current Intake', 'value' => $context['current_session'] . ' through ' . date('d M Y', strtotime($context['current_cutoff']))],
                ['label' => 'Mode', 'value' => $metadata['mode_label']],
                ['label' => 'Previous Academic Grade', 'value' => $context['grade_filter']],
                ['label' => 'Previous Grade Coverage', 'value' => number_format((float)$coverage['previous_percent'], 1) . '% (' . (int)$coverage['previous_recorded'] . ' of ' . (int)$coverage['previous_total'] . ')'],
                ['label' => 'Current Grade Coverage', 'value' => number_format((float)$coverage['current_percent'], 1) . '% (' . (int)$coverage['current_recorded'] . ' of ' . (int)$coverage['current_total'] . ')'],
                ['label' => 'Count Basis', 'value' => $metadata['count_basis']],
            ],
            'signature_labels' => ['Prepared by', 'Checked by', 'Principal / Authorized Signatory'],
        ];
    }

    private function admissionGradeFilterLabel(string $grade): string {
        return match ($grade) {
            'all' => 'All grades',
            'not_recorded' => 'Not Recorded',
            default => $grade,
        };
    }

    private static function compactSessionLabel(string $sessionName): string {
        if (preg_match('/(?<!\d)(\d{4})\s*[-\/]\s*(\d{4})(?!\d)/', $sessionName, $matches)) {
            return substr($matches[1], -2) . '-' . substr($matches[2], -2);
        }
        if (preg_match('/(?<!\d)(\d{2})\s*[-\/]\s*(\d{2})(?!\d)/', $sessionName, $matches)) {
            return $matches[1] . '-' . $matches[2];
        }
        return $sessionName;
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
        $runId = isset($params['run_id']) ? (int)$params['run_id'] : null;
        $year = isset($params['year']) ? (int)$params['year'] : null;
        $view = strtolower(trim((string)($params['view'] ?? 'payroll')));
        $rows = StaffService::getPayrollExportData($this->conn, $this->institutionId, $runId, $year);

        if ($view === 'bank' || $view === 'cheque') {
            $mode = $view === 'bank' ? 'Bank' : 'Cheque';
            $rows = array_values(array_filter($rows, static function ($row) use ($mode) {
                return strcasecmp((string)($row['disbursement_mode'] ?? ''), $mode) === 0;
            }));
            $columns = $view === 'bank'
                ? [
                    ['key' => 'employee_code', 'label' => 'Employee Code'],
                    ['key' => 'staff_name', 'label' => 'Staff Name'],
                    ['key' => 'cnic_no', 'label' => 'CNIC / ID'],
                    ['key' => 'bank_account_no', 'label' => 'Bank Account No'],
                    ['key' => 'net_salary', 'label' => 'Net Salary'],
                ]
                : [
                    ['key' => 'employee_code', 'label' => 'Employee Code'],
                    ['key' => 'staff_name', 'label' => 'Staff Name'],
                    ['key' => 'cnic_no', 'label' => 'CNIC / ID'],
                    ['key' => 'designation', 'label' => 'Designation'],
                    ['key' => 'department', 'label' => 'Department'],
                    ['key' => 'bank_account_no', 'label' => 'Cheque / PO No.'],
                    ['key' => 'net_salary', 'label' => 'Net Salary'],
                ];

            foreach ($rows as &$row) {
                $row['net_salary'] = number_format((float)($row['net_salary'] ?? 0), 2);
            }

            $scope = $runId ? ('Run #' . $runId) : ($year ? ('Year ' . $year) : 'All payroll cycles');
            $title = $view === 'bank' ? 'Bank Transfer Advice' : 'Cheque Payment Register';
            return [
                'source' => 'staff_payroll',
                'doc_type' => $docType,
                'title' => $title,
                'subtitle' => $scope,
                'institution_name' => $institutionName,
                'filename' => ($view === 'bank' ? 'bank_transfer_advice_' : 'cheque_payment_register_') . date('Y-m-d_His'),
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

        $columns = [
            ['key' => 'id', 'label' => 'ID'],
            ['key' => 'staff_name', 'label' => 'Staff Name'],
            ['key' => 'payroll_period', 'label' => 'Period'],
            ['key' => 'total_gross', 'label' => 'Gross Salary'],
            ['key' => 'total_deductions', 'label' => 'Deductions'],
            ['key' => 'payment_date', 'label' => 'Date'],
            ['key' => 'net_salary', 'label' => 'Net Salary'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status']
        ];

        foreach ($rows as &$row) {
            $row['payroll_period'] = trim((string)($row['payroll_month'] ?? '') . ' ' . (string)($row['payroll_year'] ?? ''));
            $row['payment_date'] = date('Y-m-d', strtotime($row['payment_date'] ?? $row['run_date'] ?? $row['created_at']));
            $row['total_gross'] = number_format((float)($row['total_gross'] ?? 0), 2);
            $row['total_deductions'] = number_format((float)($row['total_deductions'] ?? 0), 2);
            $row['net_salary'] = number_format((float)$row['net_salary'], 2);
        }

        $scope = $runId ? ('Run #' . $runId) : ($year ? ('Year ' . $year) : 'All payroll cycles');
        return [
            'source' => 'staff_payroll',
            'doc_type' => $docType,
            'title' => 'Staff Payroll Report',
            'subtitle' => $scope,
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

    /**
     * Resolve Cross-Module Finance Rollup / Overview Preview Payload
     */
    private function resolveFinanceRollupData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/FinanceOverviewService.php');
        $overviewService = new FinanceOverviewService($this->conn, $this->institutionId, $this->activeSessionId, $this->timezone);
        $overview = $overviewService->getFinanceOverviewReport($params);

        $currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';

        $rows = [
            [
                'section' => '1. Operational Inflows (Fees)',
                'metric' => 'Total Fee Collections Captured',
                'amount' => number_format((float)($overview['fee_collections']['total_collected'] ?? 0), 2),
                'status' => ($overview['fee_collections']['transaction_count'] ?? 0) . ' Transactions'
            ],
            [
                'section' => '1. Operational Inflows (Fees)',
                'metric' => 'Pending Receivables (Unpaid Student Fees)',
                'amount' => number_format((float)($overview['receivables']['total_receivables'] ?? 0), 2),
                'status' => ($overview['receivables']['defaulters_count'] ?? 0) . ' Defaulters'
            ],
            [
                'section' => '2. Operational Outflows (Expenses)',
                'metric' => 'Total Operating Expenses Incurred',
                'amount' => number_format((float)($overview['expenses']['total_expenses'] ?? 0), 2),
                'status' => ($overview['expenses']['expense_count'] ?? 0) . ' Recorded Vouchers'
            ],
            [
                'section' => '3. Human Resources & Payroll',
                'metric' => 'Net Payroll Disbursed / Payable',
                'amount' => number_format((float)($overview['payroll']['total_net_disbursed'] ?? 0), 2),
                'status' => ($overview['payroll']['disbursed_runs_count'] ?? 0) . ' Finalized Cycles (' . ($overview['payroll']['total_staff_paid'] ?? 0) . ' Staff)'
            ],
            [
                'section' => '4. Statutory Liabilities',
                'metric' => 'Total Statutory Burden (EOBI, SESSI, Tax)',
                'amount' => number_format((float)($overview['statutory']['total_statutory_liability'] ?? 0), 2),
                'status' => 'EOBI: ' . number_format((float)($overview['statutory']['eobi_total'] ?? 0), 2) . ' | SESSI: ' . number_format((float)($overview['statutory']['sessi_total'] ?? 0), 2) . ' | Tax: ' . number_format((float)($overview['statutory']['income_tax_total'] ?? 0), 2)
            ],
            [
                'section' => '5. Daybook & Cash/Bank Movement',
                'metric' => 'Net Operating Movement (CRV+BRV - CPV-BPV)',
                'amount' => number_format((float)($overview['daybook_summary']['net_operating_movement'] ?? 0), 2),
                'status' => 'Inflow: ' . number_format((float)($overview['daybook_summary']['total_inflow'] ?? 0), 2) . ' | Outflow: ' . number_format((float)($overview['daybook_summary']['total_outflow'] ?? 0), 2)
            ],
            [
                'section' => '6. Sub-Ledger Audit & Health',
                'metric' => 'Reconciliation Status',
                'amount' => $overview['reconciliation']['status'] ?? 'HEALTHY',
                'status' => count($overview['reconciliation']['warnings'] ?? []) === 0 ? 'Fully Reconciled with Daybook' : implode('; ', $overview['reconciliation']['warnings'] ?? [])
            ]
        ];

        $columns = [
            ['key' => 'section', 'label' => 'Domain / Section'],
            ['key' => 'metric', 'label' => 'Financial Metric'],
            ['key' => 'amount', 'label' => 'Amount (' . $currency . ')'],
            ['key' => 'status', 'label' => 'Operational Details / Status']
        ];

        $feeTotal = (float)($overview['fee_collections']['total_collected'] ?? 0);
        $expenseTotal = (float)($overview['expenses']['total_expenses'] ?? 0);
        $payrollTotal = (float)($overview['payroll']['total_net_disbursed'] ?? 0);
        $netCashflow = $feeTotal - ($expenseTotal + $payrollTotal);

        return [
            'source' => 'finance_rollup',
            'doc_type' => $docType,
            'title' => 'Executive Cross-Module Finance Overview',
            'subtitle' => $overview['date_range']['label'] ?? 'Financial Rollup',
            'institution_name' => $institutionName,
            'filename' => 'finance_rollup_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Fee Collections', 'value' => $currency . ' ' . number_format($feeTotal, 2), 'class' => 'text-positive'],
                ['label' => 'Operating Expenses', 'value' => $currency . ' ' . number_format($expenseTotal, 2)],
                ['label' => 'Payroll Disbursed', 'value' => $currency . ' ' . number_format($payrollTotal, 2)],
                ['label' => 'Net Operating Surplus', 'value' => $currency . ' ' . number_format($netCashflow, 2), 'class' => $netCashflow >= 0 ? 'text-positive' : 'text-danger'],
            ],
            'pdf_columns' => $columns,
            'filters' => $params
        ];
    }

    /**
     * Resolve Student Credentials Roster Preview Payload (CSV & PDF)
     */
    private function resolveStudentCredentialsData(string $docType, array $params, string $institutionName): array {
        require_once(__DIR__ . '/StudentCredentialService.php');
        $credService = new StudentCredentialService($this->conn, $this->institutionId);
        $settings = $credService->getSettings();

        // 1. Check if a recent batch was generated and stored in session (30-minute validity)
        $slips = [];
        $batchKey = trim((string)($params['batch'] ?? ''));
        $batchExpired = false;
        if ($batchKey !== '') {
            $timestamp = (int)($_SESSION['sc_print_batch']['timestamp'] ?? 0);
            if (!empty($_SESSION['sc_print_batch']['key'])
                && hash_equals((string)$_SESSION['sc_print_batch']['key'], $batchKey)
                && (time() - $timestamp) <= 1800
            ) {
                $slips = $_SESSION['sc_print_batch']['slips'] ?? [];
            } else {
                $batchExpired = true;
            }
        }

        $rows = [];
        if (!empty($slips)) {
            foreach ($slips as $sl) {
                $rows[] = [
                    'roll_no'          => $sl['roll_no'] ?? '',
                    'name'             => $sl['name'] ?? '',
                    'class_name'       => $sl['class_name'] ?? '',
                    'section'          => !empty($sl['section']) ? 'Sec ' . $sl['section'] : '-',
                    'username'         => $sl['username'] ?? '',
                    'initial_password' => $sl['password'] ?? '',
                    'status'           => 'Active'
                ];
            }
        } elseif ($batchKey === '') {
            // Fail-closed: Only execute filter query when NO batch key was provided.
            // If batch key was provided but is invalid or expired, return empty rows (no fallback export).
            $filterMeta = StudentCredentialService::buildCredentialFilterConditions($this->institutionId, $params);
            $userJoin = StudentCredentialService::getUserJoinClause();

            $sql = "
                SELECT s.id, s.roll_no, s.name, s.class_name, s.section, s.username, s.email, s.dob, s.status,
                       u.password AS password_hash, u.password AS user_password_hash, u.force_password_change, u.blocked
                FROM students s
                {$userJoin}
                WHERE {$filterMeta['where_sql']}
                ORDER BY s.class_name ASC, s.section ASC, s.roll_no ASC
            ";

            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param($filterMeta['types'], ...$filterMeta['params']);
                if ($stmt->execute()) {
                    $res = $stmt->get_result();
                    while ($st = $res->fetch_assoc()) {
                        $plain = $credService->resolvePrintablePassword($st, $settings);
                        $statusText = 'Active';
                        if (!empty($st['blocked'])) {
                            $statusText = 'Suspended';
                        } elseif (($st['status'] ?? '') === 'pending_payment') {
                            $statusText = 'Pending Payment';
                        }

                        $rows[] = [
                            'roll_no'          => $st['roll_no'] ?? '',
                            'name'             => $st['name'] ?? '',
                            'class_name'       => $st['class_name'] ?? '',
                            'section'          => !empty($st['section']) ? 'Sec ' . $st['section'] : '-',
                            'username'         => $st['username'] ?? '',
                            'initial_password' => $plain,
                            'status'           => $statusText,
                        ];
                    }
                }
                $stmt->close();
            }
        }

        $columns = [
            ['key' => 'roll_no', 'label' => 'Roll No'],
            ['key' => 'name', 'label' => 'Student Name'],
            ['key' => 'class_name', 'label' => 'Class / Year'],
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'username', 'label' => 'Portal Username'],
            ['key' => 'initial_password', 'label' => 'Initial Password'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status'],
        ];

        $subtitle = 'Student Credentials & Authentication Roster';
        if ($batchExpired) {
            $subtitle = 'Batch Link Expired or Invalid • Please return to Batch Reset to re-apply passwords';
        } elseif (!empty($params['class_name'])) {
            $subtitle .= ' • ' . htmlspecialchars($params['class_name'], ENT_QUOTES, 'UTF-8');
            if (!empty($params['section'])) {
                $subtitle .= ' (Sec ' . htmlspecialchars($params['section'], ENT_QUOTES, 'UTF-8') . ')';
            }
        }

        return [
            'source'           => 'student_credentials',
            'doc_type'         => $docType,
            'title'            => 'Student Credentials Roster',
            'subtitle'         => $subtitle,
            'institution_name' => $institutionName,
            'filename'         => 'Student_Credentials_' . date('Y-m-d_His'),
            'columns'          => $columns,
            'rows'             => $rows,
            'total_records'    => count($rows),
            'summary_cards'    => [
                ['label' => 'Total Students', 'value' => (string)count($rows)],
                ['label' => 'Credential Format', 'value' => htmlspecialchars($settings['password_pattern'] ?? 'Default Pattern', ENT_QUOTES, 'UTF-8')],
                ['label' => 'Generated At', 'value' => date('M d, Y H:i')],
            ],
            'pdf_columns'      => $columns,
            'filters'          => $params
        ];
    }
}
