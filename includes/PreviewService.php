<?php
/**
 * ScholarAIMS - Unified Document & Data Preview Service
 * Thin domain service for preparing interactive document & data previews.
 */

require_once(__DIR__ . '/FeeService.php');
require_once(__DIR__ . '/HomeworkService.php');
require_once(__DIR__ . '/AdmissionFormVoucherService.php');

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
        $allowedSources = ['invoices', 'fee_reports', 'fee_heads', 'trial_balance', 'cash_book', 'bank_book', 'voucher_summary', 'fee_reconciliation', 'receivable_aging', 'performance', 'student_record', 'attendance_records', 'global_attendance', 'global_session_details', 'homework_submissions', 'quiz_results', 'students_directory', 'admission_form_vouchers', 'admission_reports', 'admissions', 'library_books', 'library_transactions', 'library_analytics', 'staff_payroll', 'finance_rollup', 'student_credentials'];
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
            case 'admission_form_vouchers':
                return $this->resolveAdmissionFormVouchersData($docType, $params, $institutionName);
            case 'admission_reports':
                return $this->resolveAdmissionReportsData($docType, $params, $institutionName);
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

    /**
     * Resolve Student Record Preview Payload
     */
    private function resolveStudentRecordData(string $docType, array $params, string $institutionName): ?array {
        $studentId = (int)($params['student_id'] ?? $params['id'] ?? 0);
        if ($studentId <= 0) {
            return null;
        }

        $stmt = $this->conn->prepare("
            SELECT s.*, t.name AS technology_name, d.name AS department_name, sess.session_name
            FROM students s
            LEFT JOIN technologies t ON s.technology_id = t.id
            LEFT JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
            LEFT JOIN academic_sessions sess ON s.session_id = sess.id AND sess.institution_id = s.institution_id
            WHERE s.id = ? AND s.institution_id = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ii", $studentId, $this->institutionId);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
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
        $add = static function(string $section, string $field, $value) use (&$rows, $clean): void {
            $rows[] = [
                'section' => $section,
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
        $add('Admission & Program Record', 'Admission Type', $student['admission_type'] ?? '');
        $add('Admission & Program Record', 'Shift', $student['shift'] ?? '');
        $add('Admission & Program Record', 'Concession / Scholarship', $student['concession_type'] ?? 'None');
        $add('Admission & Program Record', 'Status', $student['status'] ?? '');

        $add('Previous Academic Record', 'Exam Passed', $student['ssc_exam_passed'] ?? '');
        $add('Previous Academic Record', 'Board', $student['ssc_board'] ?? '');
        $add('Previous Academic Record', 'Roll / Seat No', $student['ssc_roll_no'] ?? '');
        $add('Previous Academic Record', 'Passing Year', $student['ssc_passing_year'] ?? '');
        $add('Previous Academic Record', 'Marks Obtained', $student['ssc_marks_obtained'] ?? '');
        $add('Previous Academic Record', 'Total Marks', $student['ssc_total_marks'] ?? '');
        $add('Previous Academic Record', 'Grade / Division / %', $student['ssc_grade'] ?? '');

        $add('Documents Submitted', 'Provisional Certificate', $yesNo($student['docs_provisional_certificate'] ?? 0));
        $add('Documents Submitted', 'Marks Sheet', $yesNo($student['docs_marks_sheet'] ?? 0));
        $add('Documents Submitted', 'Photographs', $yesNo($student['docs_photographs'] ?? 0));
        $add('Documents Submitted', 'CNIC / Form-B', $yesNo($student['docs_cnic_bform'] ?? 0));
        $add('Documents Submitted', 'Migration Certificate', $yesNo($student['docs_migration_certificate'] ?? 0));

        $columns = [
            ['key' => 'section', 'label' => 'Section'],
            ['key' => 'field', 'label' => 'Field'],
            ['key' => 'value', 'label' => 'Value'],
        ];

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
        $is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);
        $user_tech_ids = DepartmentService::getUserTechnologyIds($this->conn, $_SESSION['user_id'] ?? null);

        $filterData = $studentService->getStudentsPaginated([
            'class' => $params['class'] ?? '',
            'section' => $params['section'] ?? '',
            'status' => $params['status'] ?? 'active',
            'session' => $sessionFilter,
            'technology' => !empty($params['technology']) ? (int)$params['technology'] : '',
            'concession' => $params['concession'] ?? 'all',
            'search_roll' => $params['search_roll'] ?? '',
            'page' => 1,
            'limit' => 'all'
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

    private function resolveAdmissionFormVouchersData(string $docType, array $params, string $institutionName): array {
        $service = new AdmissionFormVoucherService($this->conn, $this->institutionId, $this->activeSessionId, $this->timezone);
        $filters = [
            'q' => $params['q'] ?? '',
            'status' => $params['status'] ?? 'all',
            'session_id' => $params['session_id'] ?? '',
            'technology_id' => $params['technology_id'] ?? '',
            'date_from' => $params['date_from'] ?? '',
            'date_to' => $params['date_to'] ?? '',
        ];
        $safe = static function($value): string {
            $value = (string)$value;
            return preg_match('/^[=\+\-\@\t\r]/', $value) ? "'" . $value : $value;
        };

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
                'amount' => $amount,
                'paid_amount' => $paid,
                'status' => strtoupper((string)($row['status'] ?? '')),
            ];
        }

        $columns = [
            ['key' => 'voucher_no', 'label' => 'Voucher No'],
            ['key' => 'issue_date', 'label' => 'Issue Date', 'type' => 'date'],
            ['key' => 'due_date', 'label' => 'Due Date', 'type' => 'date'],
            ['key' => 'candidate_name', 'label' => 'Candidate'],
            ['key' => 'father_name', 'label' => 'Father Name'],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'session_name', 'label' => 'Session'],
            ['key' => 'technology_name', 'label' => 'Program'],
            ['key' => 'linked_roll_no', 'label' => 'Roll No'],
            ['key' => 'amount', 'label' => 'Amount', 'type' => 'currency'],
            ['key' => 'paid_amount', 'label' => 'Paid', 'type' => 'currency'],
            ['key' => 'status', 'label' => 'Status'],
        ];
        $period = trim((string)($filters['date_from'] ?? '')) || trim((string)($filters['date_to'] ?? ''))
            ? trim((string)($filters['date_from'] ?: 'Start')) . ' to ' . trim((string)($filters['date_to'] ?: 'Today'))
            : 'All dates';

        return [
            'source' => 'admission_form_vouchers',
            'doc_type' => $docType,
            'title' => 'Admission Form Vouchers',
            'subtitle' => $period,
            'institution_name' => $institutionName,
            'filename' => 'admission_form_vouchers_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $exportRows,
            'total_records' => count($exportRows),
            'summary_cards' => [
                ['label' => 'Vouchers', 'value' => number_format(count($exportRows))],
                ['label' => 'Total Amount', 'value' => $currency . ' ' . number_format($totalAmount, 2)],
                ['label' => 'Paid Amount', 'value' => $currency . ' ' . number_format($paidAmount, 2), 'class' => 'text-positive'],
            ],
            'metrics' => [
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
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
        $today = new DateTime('now', $this->timezone);
        $safeDate = function($value, string $fallback): string {
            $value = trim((string)$value);
            $dt = DateTime::createFromFormat('Y-m-d', $value, $this->timezone);
            return $dt ? $dt->format('Y-m-d') : $fallback;
        };

        $dateTo = $safeDate($params['date_to'] ?? '', $today->format('Y-m-d'));
        $dateFrom = $safeDate($params['date_from'] ?? '', (new DateTime($dateTo, $this->timezone))->modify('first day of this month')->format('Y-m-d'));
        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $sessionId = (int)($params['session_id'] ?? ($this->activeSessionId ?: 0));
        $technologyId = (int)($params['technology_id'] ?? 0);
        $status = trim((string)($params['status'] ?? 'all'));
        $validStatuses = ['all', 'pending_admission', 'admitted', 'unpaid', 'cancelled'];
        if (!in_array($status, $validStatuses, true)) {
            $status = 'all';
        }

        $fetchOne = function(string $sql, string $types, array $binds): array {
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                return [];
            }
            if ($types !== '') {
                $stmt->bind_param($types, ...$binds);
            }
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc() ?: [];
            $stmt->close();
            return $row;
        };

        $fetchAll = function(string $sql, string $types, array $binds): array {
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                return [];
            }
            if ($types !== '') {
                $stmt->bind_param($types, ...$binds);
            }
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return $rows;
        };

        $statusLabel = static function(string $stage): string {
            return match ($stage) {
                'pending_admission' => 'Form Sold - Pending Admission',
                'admitted' => 'Admitted',
                'unpaid' => 'Unpaid / Ghosted',
                'cancelled' => 'Cancelled',
                default => 'All Status',
            };
        };

        $selectedProgramName = 'All Programs';
        if ($technologyId > 0) {
            $programRow = $fetchOne(
                "SELECT t.name
                 FROM technologies t
                 JOIN departments d ON d.id = t.dept_id AND d.institution_id = ?
                 WHERE t.id = ?
                 LIMIT 1",
                'ii',
                [$this->institutionId, $technologyId]
            );
            $selectedProgramName = (string)($programRow['name'] ?? 'Selected Program');
        }

        $voucherWhere = ['v.institution_id = ?', 'v.issue_date BETWEEN ? AND ?'];
        $voucherTypes = 'iss';
        $voucherParams = [$this->institutionId, $dateFrom, $dateTo];
        if ($sessionId > 0) {
            $voucherWhere[] = 'v.session_id = ?';
            $voucherTypes .= 'i';
            $voucherParams[] = $sessionId;
        }
        if ($technologyId > 0) {
            $voucherWhere[] = 'v.technology_id = ?';
            $voucherTypes .= 'i';
            $voucherParams[] = $technologyId;
        }
        $statusCondition = match ($status) {
            'pending_admission' => "v.status = 'paid' AND (v.student_id IS NULL OR v.student_id = 0)",
            'admitted' => "v.status = 'paid' AND v.student_id IS NOT NULL AND v.student_id > 0",
            'unpaid' => "v.status = 'unpaid'",
            'cancelled' => "v.status = 'cancelled'",
            default => ''
        };
        if ($statusCondition !== '') {
            $voucherWhere[] = $statusCondition;
        }
        $voucherWhereSql = implode(' AND ', $voucherWhere);

        $voucherTotals = $fetchOne(
            "SELECT COUNT(*) AS total_vouchers,
                    SUM(CASE WHEN v.status != 'cancelled' THEN 1 ELSE 0 END) AS active_forms_issued,
                    SUM(CASE WHEN v.status = 'paid' THEN 1 ELSE 0 END) AS paid_vouchers,
                    SUM(CASE WHEN v.status = 'unpaid' THEN 1 ELSE 0 END) AS unpaid_ghosted,
                    SUM(CASE WHEN v.status = 'paid' AND (v.student_id IS NULL OR v.student_id = 0) THEN 1 ELSE 0 END) AS pending_followup,
                    SUM(CASE WHEN v.status = 'paid' AND v.student_id IS NOT NULL AND v.student_id > 0 THEN 1 ELSE 0 END) AS converted_vouchers,
                    COALESCE(SUM(CASE WHEN v.status = 'paid' THEN v.paid_amount ELSE 0 END), 0) AS paid_amount
             FROM admission_form_vouchers v
             WHERE {$voucherWhereSql}",
            $voucherTypes,
            $voucherParams
        );

        $voucherRows = $fetchAll(
            "SELECT
                    v.issue_date,
                    v.voucher_no,
                    v.candidate_name,
                    v.father_name,
                    v.phone,
                    CASE WHEN td.id IS NULL THEN 'Not Selected' ELSE t.name END AS program_name,
                    v.status AS raw_status,
                    v.student_id,
                    v.amount,
                    v.paid_amount,
                    s.roll_no AS linked_roll_no,
                    CASE
                        WHEN v.status = 'cancelled' THEN 'Cancelled'
                        WHEN v.status = 'unpaid' THEN 'Unpaid / Ghosted'
                        WHEN v.status = 'paid' AND (v.student_id IS NULL OR v.student_id = 0) THEN 'Form Sold - Pending Admission'
                        ELSE 'Admitted'
                    END AS funnel_status
             FROM admission_form_vouchers v
             LEFT JOIN technologies t ON t.id = v.technology_id
             LEFT JOIN departments td ON td.id = t.dept_id AND td.institution_id = v.institution_id
             LEFT JOIN students s ON s.id = v.student_id AND s.institution_id = v.institution_id
             WHERE {$voucherWhereSql}
             ORDER BY v.issue_date DESC, v.id DESC
             LIMIT 2000",
            $voucherTypes,
            $voucherParams
        );

        $currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
        $rows = [];
        foreach ($voucherRows as $row) {
            $rows[] = [
                'issue_date' => $row['issue_date'] ?? '',
                'voucher_no' => $row['voucher_no'] ?? '',
                'candidate_name' => $row['candidate_name'] ?? '',
                'father_name' => $row['father_name'] ?? '',
                'phone' => $row['phone'] ?? '',
                'program_name' => $row['program_name'] ?? 'Not Selected',
                'status' => $row['funnel_status'] ?? '',
                'amount' => (float)($row['amount'] ?? 0),
                'paid_amount' => (float)($row['paid_amount'] ?? 0),
                'linked_roll_no' => $row['linked_roll_no'] ?? '',
            ];
        }

        $columns = [
            ['key' => 'issue_date', 'label' => 'Date', 'type' => 'date'],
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
            ['key' => 'issue_date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'voucher_no', 'label' => 'Voucher No'],
            ['key' => 'candidate_name', 'label' => 'Candidate'],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'program_name', 'label' => 'Program'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'paid_amount', 'label' => 'Paid', 'type' => 'currency'],
        ];

        $paidVouchers = (int)($voucherTotals['paid_vouchers'] ?? 0);
        $convertedVouchers = (int)($voucherTotals['converted_vouchers'] ?? 0);
        $conversionRate = $paidVouchers > 0 ? round(($convertedVouchers / $paidVouchers) * 100, 1) : 0;
        $formsIssued = $status === 'all'
            ? (int)($voucherTotals['active_forms_issued'] ?? 0)
            : (int)($voucherTotals['total_vouchers'] ?? 0);
        $fileSlug = strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '_', $selectedProgramName . '_' . $statusLabel($status)));
        $fileSlug = trim($fileSlug, '_') ?: 'all_programs';

        return [
            'source' => 'admission_reports',
            'doc_type' => $docType,
            'title' => 'Admission Form Sales Report',
            'subtitle' => date('d M Y', strtotime($dateFrom)) . ' to ' . date('d M Y', strtotime($dateTo)) . ' · ' . $selectedProgramName . ' · ' . $statusLabel($status),
            'institution_name' => $institutionName,
            'filename' => 'admission_reports_' . $dateFrom . '_to_' . $dateTo . '_' . $fileSlug,
            'columns' => $columns,
            'rows' => $rows,
            'total_records' => count($rows),
            'summary_cards' => [
                ['label' => 'Forms Issued', 'value' => number_format($formsIssued)],
                ['label' => 'Forms Sold', 'value' => number_format($paidVouchers)],
                ['label' => 'Admissions Confirmed', 'value' => number_format($convertedVouchers)],
                ['label' => 'Form Revenue', 'value' => $currency . ' ' . number_format((float)($voucherTotals['paid_amount'] ?? 0), 2), 'class' => 'text-positive'],
                ['label' => 'Pending Follow-up', 'value' => number_format((int)($voucherTotals['pending_followup'] ?? 0))],
                ['label' => 'Conversion Rate', 'value' => $conversionRate . '%'],
            ],
            'metrics' => [
                'forms_issued' => $formsIssued,
                'forms_sold' => $paidVouchers,
                'admissions_confirmed' => $convertedVouchers,
                'voucher_paid_amount' => (float)($voucherTotals['paid_amount'] ?? 0),
            ],
            'pdf_columns' => $pdfColumns,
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
