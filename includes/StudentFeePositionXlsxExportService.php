<?php

declare(strict_types=1);

require_once __DIR__ . '/FeeReportService.php';

final class StudentFeePositionXlsxExportService
{
    private const POSITION_COLUMNS = [
        'serial' => ['label' => 'S No', 'index' => 0, 'width' => 6, 'group' => 'Student'],
        'student' => ['label' => 'Student', 'index' => 1, 'width' => 25, 'group' => 'Student'],
        'father_name' => ['label' => 'Father / Guardian', 'index' => 2, 'width' => 25, 'group' => 'Student'],
        'roll_no' => ['label' => 'Roll No', 'index' => 3, 'width' => 18, 'group' => 'Student'],
        'program' => ['label' => 'Program', 'index' => 4, 'width' => 22, 'group' => 'Student'],
        'class' => ['label' => 'Class', 'index' => 5, 'width' => 15, 'group' => 'Student'],
        'section' => ['label' => 'Section', 'index' => 6, 'width' => 10, 'group' => 'Student'],
        'shift' => ['label' => 'Shift', 'index' => 7, 'width' => 12, 'group' => 'Student'],
        'fee_category' => ['label' => 'Fee / Discount Type', 'index' => 8, 'width' => 28, 'group' => 'Fee'],
        'annual_fee' => ['label' => 'Total Fee', 'index' => 9, 'width' => 15, 'group' => 'Fee', 'money' => true],
        'discount' => ['label' => 'Discount', 'index' => 10, 'width' => 15, 'group' => 'Fee', 'money' => true],
        'final_fee' => ['label' => 'Fee After Discount', 'index' => 11, 'width' => 18, 'group' => 'Fee', 'money' => true],
        'paid' => ['label' => 'Amount Paid', 'index' => 12, 'width' => 15, 'group' => 'Payment', 'money' => true],
        'due_to_date' => ['label' => 'Expected By Today', 'index' => 13, 'width' => 18, 'group' => 'Payment', 'money' => true],
        'overdue' => ['label' => 'Late Payment', 'index' => 14, 'width' => 15, 'group' => 'Payment', 'money' => true],
        'upcoming' => ['label' => 'Not Yet Due', 'index' => 15, 'width' => 15, 'group' => 'Payment', 'money' => true],
        'remaining' => ['label' => 'Balance Left', 'index' => 16, 'width' => 15, 'group' => 'Payment', 'money' => true],
        'credit' => ['label' => 'Credit', 'index' => 17, 'width' => 12, 'group' => 'Payment', 'money' => true],
        'invoices' => ['label' => 'Invoices', 'index' => 18, 'width' => 10, 'group' => 'Records'],
        'receipts' => ['label' => 'Receipts', 'index' => 19, 'width' => 10, 'group' => 'Records'],
        'position' => ['label' => 'Position', 'index' => 20, 'width' => 13, 'group' => 'Records'],
        'account_context' => ['label' => 'Account Context', 'index' => 21, 'width' => 55, 'group' => 'Records'],
    ];

    private const RECEIVABLES_COLUMNS = [
        'serial' => ['label' => 'S No', 'index' => 0, 'width' => 6, 'group' => 'Student'],
        'student' => ['label' => 'Student', 'index' => 1, 'width' => 25, 'group' => 'Student'],
        'father_name' => ['label' => 'Father / Guardian', 'index' => 2, 'width' => 25, 'group' => 'Student'],
        'roll_no' => ['label' => 'Roll No', 'index' => 3, 'width' => 18, 'group' => 'Student'],
        'program' => ['label' => 'Program', 'index' => 4, 'width' => 22, 'group' => 'Student'],
        'class' => ['label' => 'Class', 'index' => 5, 'width' => 14, 'group' => 'Student'],
        'section' => ['label' => 'Section', 'index' => 6, 'width' => 10, 'group' => 'Student'],
        'shift' => ['label' => 'Shift', 'index' => 7, 'width' => 12, 'group' => 'Student'],
        'fee_category' => ['label' => 'Fee / Discount Type', 'index' => 8, 'width' => 24, 'group' => 'Invoice'],
        'invoice_no' => ['label' => 'Invoice No', 'index' => 9, 'width' => 13, 'group' => 'Invoice'],
        'challan_no' => ['label' => 'Challan / Consumer No', 'index' => 10, 'width' => 20, 'group' => 'Invoice'],
        'invoice_title' => ['label' => 'Invoice Title', 'index' => 11, 'width' => 28, 'group' => 'Invoice'],
        'installment' => ['label' => 'Installment', 'index' => 12, 'width' => 12, 'group' => 'Invoice'],
        'issue_date' => ['label' => 'Issue Date', 'index' => 13, 'width' => 14, 'group' => 'Dates'],
        'due_date' => ['label' => 'Due Date', 'index' => 14, 'width' => 14, 'group' => 'Dates'],
        'gross' => ['label' => 'Gross Amount', 'index' => 15, 'width' => 15, 'group' => 'Receivable', 'money' => true],
        'discount' => ['label' => 'Discount', 'index' => 16, 'width' => 14, 'group' => 'Receivable', 'money' => true],
        'net' => ['label' => 'Net Receivable', 'index' => 17, 'width' => 16, 'group' => 'Receivable', 'money' => true],
        'received' => ['label' => 'Amount Received', 'index' => 18, 'width' => 16, 'group' => 'Receivable', 'money' => true],
        'balance' => ['label' => 'Invoice Balance', 'index' => 19, 'width' => 16, 'group' => 'Receivable', 'money' => true],
        'package_balance' => ['label' => 'Package Balance Remaining', 'index' => 20, 'width' => 20, 'group' => 'Receivable', 'money' => true],
        'first_received' => ['label' => 'First Received Date', 'index' => 21, 'width' => 16, 'group' => 'Receipt'],
        'last_received' => ['label' => 'Last Received Date', 'index' => 22, 'width' => 16, 'group' => 'Receipt'],
        'latest_receipt' => ['label' => 'Latest Receipt No', 'index' => 23, 'width' => 16, 'group' => 'Receipt'],
        'receipt_count' => ['label' => 'Receipt Count', 'index' => 24, 'width' => 12, 'group' => 'Receipt'],
        'invoice_status' => ['label' => 'Invoice Status', 'index' => 25, 'width' => 14, 'group' => 'Status'],
        'days_overdue' => ['label' => 'Days Overdue', 'index' => 26, 'width' => 13, 'group' => 'Status'],
        'aging' => ['label' => 'Aging Bucket', 'index' => 27, 'width' => 15, 'group' => 'Status'],
        'position' => ['label' => 'Payment Position', 'index' => 28, 'width' => 16, 'group' => 'Status'],
        'payment_method' => ['label' => 'First Payment Method', 'index' => 29, 'width' => 20, 'group' => 'Receipt'],
        'transaction_ref' => ['label' => 'Latest Transaction Reference', 'index' => 30, 'width' => 26, 'group' => 'Receipt'],
        'account_context' => ['label' => 'Account Context', 'index' => 31, 'width' => 55, 'group' => 'Status'],
    ];

    public static function positionColumnGroups(): array
    {
        $groups = [];
        foreach (self::POSITION_COLUMNS as $key => $column) {
            $groups[$column['group']][$key] = $column['label'];
        }
        return $groups;
    }

    public static function defaultPositionColumns(): array
    {
        return ['serial', 'student', 'father_name', 'roll_no', 'program', 'fee_category', 'annual_fee',
            'discount', 'final_fee', 'paid', 'remaining', 'invoices', 'receipts', 'position', 'account_context'];
    }

    public static function receivablesColumnGroups(): array
    {
        $groups = [];
        foreach (self::RECEIVABLES_COLUMNS as $key => $column) {
            $groups[$column['group']][$key] = $column['label'];
        }
        return $groups;
    }

    public static function defaultReceivablesColumns(): array
    {
        return ['serial', 'student', 'father_name', 'roll_no', 'program', 'class', 'shift', 'fee_category',
            'invoice_no', 'challan_no', 'invoice_title', 'installment', 'issue_date', 'due_date', 'gross',
            'discount', 'net', 'received', 'balance', 'package_balance', 'last_received', 'latest_receipt', 'receipt_count',
            'invoice_status', 'days_overdue', 'aging', 'position', 'account_context'];
    }

    public static function download(array $report, string $institutionName, string $sessionName, array $selectedColumns = [], ?callable $onPrepared = null, ?callable $onFailure = null): never
    {
        $path = tempnam(sys_get_temp_dir(), 'sa-fee-position-');
        if ($path === false) {
            throw new RuntimeException('Unable to create the Excel export.');
        }

        try {
            self::build($path, $report, $institutionName, $sessionName, $selectedColumns);
            if ($onPrepared) $onPrepared();
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="student-fee-position-' . date('Ymd-His') . '.xlsx"');
            header('Content-Length: ' . filesize($path));
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            readfile($path);
        } catch (Throwable $e) {
            if ($onFailure) $onFailure($e);
            throw $e;
        } finally {
            @unlink($path);
        }
        exit;
    }

    public static function downloadReceivablesMaster(array $report, string $institutionName, string $sessionName, array $selectedColumns = [], ?callable $onPrepared = null, ?callable $onFailure = null): never
    {
        $path = tempnam(sys_get_temp_dir(), 'sa-receivables-master-');
        if ($path === false) {
            throw new RuntimeException('Unable to create the receivables master export.');
        }

        try {
            self::buildReceivablesMaster($path, $report, $institutionName, $sessionName, $selectedColumns);
            if ($onPrepared) $onPrepared();
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="student-receivables-master-' . date('Ymd-His') . '.xlsx"');
            header('Content-Length: ' . filesize($path));
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            readfile($path);
        } catch (Throwable $e) {
            if ($onFailure) $onFailure($e);
            throw $e;
        } finally {
            @unlink($path);
        }
        exit;
    }

    public static function build(string $path, array $report, string $institutionName, string $sessionName, array $selectedColumns = []): void
    {
        self::buildWorkbook($path, self::makeSheets($report, $institutionName, $sessionName, $selectedColumns));
    }

    public static function buildReceivablesMaster(string $path, array $report, string $institutionName, string $sessionName, array $selectedColumns = []): void
    {
        self::buildWorkbook($path, self::makeReceivablesMasterSheets($report, $institutionName, $sessionName, $selectedColumns));
    }

    public static function downloadCollectionsReconciliation(array $report, string $institutionName, string $sessionName, ?callable $onPrepared = null, ?callable $onFailure = null): never
    {
        self::downloadPreparedWorkbook(
            static function (string $path) use ($report, $institutionName, $sessionName): void {
                self::buildCollectionsReconciliation($path, $report, $institutionName, $sessionName);
            },
            'collections-bank-reconciliation-',
            $onPrepared,
            $onFailure
        );
    }

    public static function downloadOutstandingAging(array $report, string $institutionName, string $sessionName, ?callable $onPrepared = null, ?callable $onFailure = null): never
    {
        self::downloadPreparedWorkbook(
            static function (string $path) use ($report, $institutionName, $sessionName): void {
                self::buildOutstandingAging($path, $report, $institutionName, $sessionName);
            },
            'outstanding-receivables-aging-',
            $onPrepared,
            $onFailure
        );
    }

    public static function buildCollectionsReconciliation(string $path, array $report, string $institutionName, string $sessionName): void
    {
        self::buildWorkbook($path, self::makeCollectionsReconciliationSheets($report, $institutionName, $sessionName));
    }

    public static function buildOutstandingAging(string $path, array $report, string $institutionName, string $sessionName): void
    {
        self::buildWorkbook($path, self::makeOutstandingAgingSheets($report, $institutionName, $sessionName));
    }

    /**
     * Return the exact worksheet payload used by the XLSX writer so the portal
     * preview and downloaded workbook cannot drift apart.
     */
    public static function previewSheets(string $reportType, array $report, string $institutionName, string $sessionName, array $selectedColumns = []): array
    {
        return match ($reportType) {
            'student_fee_position' => self::makeSheets($report, $institutionName, $sessionName, $selectedColumns),
            'student_receivables_master' => self::makeReceivablesMasterSheets($report, $institutionName, $sessionName, $selectedColumns),
            'collections_reconciliation' => self::makeCollectionsReconciliationSheets($report, $institutionName, $sessionName),
            'outstanding_aging' => self::makeOutstandingAgingSheets($report, $institutionName, $sessionName),
            default => throw new InvalidArgumentException('Invalid fee report preview requested.'),
        };
    }

    public static function downloadScheduledSummary(array $report): never
    {
        $rows = $report['rows'];
        $total = array_pop($rows);
        $sheet = self::sheet('Summary',$report['institution'],$report['session'].' · '.$report['range'].' · '.$report['generated'],
            $report['headers'],$rows,$total,[52,...array_fill(0,count($report['headers'])-1,26)],$report['moneyColumns'] ?? [2],$report['title']);
        self::downloadPreparedWorkbook(fn($path)=>self::buildWorkbook($path,[$sheet]),'scheduled-report-');
    }

    private static function downloadPreparedWorkbook(callable $builder, string $filenamePrefix, ?callable $onPrepared = null, ?callable $onFailure = null): never
    {
        $path = tempnam(sys_get_temp_dir(), 'sa-fee-report-');
        if ($path === false) throw new RuntimeException('Unable to create the Excel export.');
        try {
            $builder($path);
            if ($onPrepared) $onPrepared();
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filenamePrefix . date('Ymd-His') . '.xlsx"');
            header('Content-Length: ' . filesize($path));
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            readfile($path);
        } catch (Throwable $e) {
            if ($onFailure) $onFailure($e);
            throw $e;
        } finally {
            @unlink($path);
        }
        exit;
    }

    private static function buildWorkbook(string $path, array $sheets): void
    {
        if (!class_exists(ZipArchive::class) || !class_exists(XMLWriter::class)) {
            throw new RuntimeException('Excel export requires the PHP ZIP and XMLWriter extensions.');
        }

        $workDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sa-xlsx-' . bin2hex(random_bytes(6));
        if (!mkdir($workDir, 0700, true) && !is_dir($workDir)) {
            throw new RuntimeException('Unable to prepare the Excel export.');
        }

        $zip = new ZipArchive();
        $zipOpen = false;
        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to package the Excel export.');
            }
            $zipOpen = true;
            [$sharedStrings, $sharedStringIndexes, $sharedStringCount] = self::collectSharedStrings($sheets);

            foreach ($sheets as $index => $sheet) {
                $sheetPath = $workDir . DIRECTORY_SEPARATOR . 'sheet' . ($index + 1) . '.xml';
                self::writeWorksheet($sheetPath, $sheet, $sharedStringIndexes);
                $zip->addFile($sheetPath, 'xl/worksheets/sheet' . ($index + 1) . '.xml');
            }

            $zip->addFromString('[Content_Types].xml', self::contentTypes(count($sheets)));
            $zip->addFromString('_rels/.rels', self::rootRelationships());
            $zip->addFromString('xl/workbook.xml', self::workbook($sheets));
            $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelationships(count($sheets)));
            $zip->addFromString('xl/styles.xml', self::styles());
            $zip->addFromString('xl/sharedStrings.xml', self::sharedStringsXml($sharedStrings, $sharedStringCount));
            $zip->addFromString('docProps/core.xml', self::coreProperties());
            $zip->addFromString('docProps/app.xml', self::appProperties($sheets));
            $zip->close();
            $zipOpen = false;
        } finally {
            if ($zipOpen) $zip->close();
            foreach (glob($workDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) @unlink($file);
            @rmdir($workDir);
        }
    }

    private static function makeReceivablesMasterSheets(array $report, string $institutionName, string $sessionName, array $selectedColumns): array
    {
        $filters = $report['filters'] ?? [];
        $scope = 'Session: ' . $sessionName
            . ' | Date basis: ' . ucfirst((string)($filters['date_basis'] ?? 'issue'))
            . ' | From: ' . (($filters['start_date'] ?? '') ?: 'Any')
            . ' | To: ' . (($filters['end_date'] ?? '') ?: 'Any')
            . ' | Position: ' . ucfirst((string)($filters['status'] ?? 'all'));
        $title = 'Student Receivables Master Register';
        $today = self::reportToday($report);
        $studentSummaryRows = $invoiceRows = $receiptRows = $installmentRows = [];
        $studentSummaryTotals = array_fill(0, 13, '');
        $studentSummaryTotals[1] = 'FILTERED TOTALS';
        $invoiceTotals = array_fill(0, 32, '');
        $invoiceTotals[1] = 'FILTERED TOTALS';

        foreach (($report['rows'] ?? []) as $studentIndex => $student) {
            $studentSummaryRows[] = [
                $studentIndex + 1, $student['student_name'], $student['roll_no'], $student['technology_name'], $student['fee_category'],
                (float)$student['gross_billed'], (float)$student['discount_amount'], (float)$student['net_billed'],
                (float)$student['paid_amount'], (float)$student['current_arrears'], (float)$student['future_amount'],
                (float)$student['outstanding_amount'], (string)($student['account_context'] ?? ''),
            ];
            foreach ([5 => 'gross_billed', 6 => 'discount_amount', 7 => 'net_billed', 8 => 'paid_amount',
                9 => 'current_arrears', 10 => 'future_amount', 11 => 'outstanding_amount'] as $index => $key) {
                $studentSummaryTotals[$index] = (float)$studentSummaryTotals[$index] + (float)($student[$key] ?? 0);
            }
            if (!empty($student['invoices'])) {
                $invoiceTotals[20] = (float)$invoiceTotals[20] + (float)($student['outstanding_amount'] ?? 0);
            }
            $receiptsByInvoice = [];
            foreach (($student['receipts'] ?? []) as $receipt) {
                $receiptsByInvoice[(int)$receipt['invoice_id']][] = $receipt;
            }
            $invoicesById = [];
            foreach (($student['invoices'] ?? []) as $invoice) {
                $invoiceId = (int)$invoice['id'];
                $invoicesById[$invoiceId] = $invoice;
                $receipts = $receiptsByInvoice[$invoiceId] ?? [];
                $firstReceipt = $receipts ? reset($receipts) : null;
                $latestReceipt = $receipts ? end($receipts) : null;
                $net = (float)$invoice['total_amount'];
                $discount = (float)$invoice['discount_amount'];
                $gross = $net + $discount;
                $paid = (float)$invoice['paid_amount'];
                $balance = max(0.0, $net - $paid);
                $dueDate = (string)($invoice['due_date'] ?? '');
                $daysOverdue = 0;
                if ($balance > 0.009 && $dueDate !== '') {
                    try {
                        $due = new DateTimeImmutable($dueDate);
                        if ($due < $today) $daysOverdue = (int)$due->diff($today)->format('%a');
                    } catch (Exception $ignored) {
                        $daysOverdue = 0;
                    }
                }
                $aging = $balance <= 0.009 ? 'Cleared'
                    : ($daysOverdue === 0 ? 'Not Due'
                        : ($daysOverdue <= 30 ? '1-30 Days'
                            : ($daysOverdue <= 60 ? '31-60 Days'
                                : ($daysOverdue <= 90 ? '61-90 Days' : '90+ Days'))));
                $installment = !empty($invoice['installment_count'])
                    ? max(1, (int)$invoice['installment_no']) . '/' . (int)$invoice['installment_count'] : '';
                $invoiceRows[] = [
                    $studentIndex + 1, $student['student_name'], $student['father_name'], $student['roll_no'],
                    $student['technology_name'], $student['class_name'], $student['section'], $student['shift'],
                    $student['fee_category'], '#' . $invoiceId, (string)($invoice['consumer_number'] ?? ''),
                    (string)$invoice['title'], $installment, substr((string)$invoice['issue_date'], 0, 10), $dueDate,
                    $gross, $discount, $net, $paid, $balance, (float)($student['outstanding_amount'] ?? 0),
                    $firstReceipt['payment_date'] ?? '', $latestReceipt['payment_date'] ?? '',
                    $latestReceipt ? '#' . (int)$latestReceipt['id'] : '', count($receipts),
                    strtoupper((string)$invoice['status']), $daysOverdue, $aging,
                    $balance <= 0.009 ? 'CLEARED' : ($paid > 0.009 ? 'PARTIAL' : 'OUTSTANDING'),
                    (string)($firstReceipt['payment_method'] ?? ''), (string)($latestReceipt['transaction_ref'] ?? ''),
                    (string)($student['account_context'] ?? ''),
                ];
                foreach ([15 => $gross, 16 => $discount, 17 => $net, 18 => $paid, 19 => $balance] as $index => $amount) {
                    $invoiceTotals[$index] = (float)$invoiceTotals[$index] + $amount;
                }

                foreach ($receipts as $receipt) {
                    $receiptRows[] = [
                        count($receiptRows) + 1, '#' . (int)$receipt['id'], $receipt['payment_date'], '#' . $invoiceId,
                        (string)($invoice['consumer_number'] ?? ''), $student['student_name'], $student['father_name'],
                        $student['roll_no'], $student['technology_name'],
                        ucwords(str_replace('_', ' ', (string)$receipt['payment_method'])),
                        (string)($receipt['transaction_ref'] ?? ''), (float)$receipt['amount'],
                        (string)($student['account_context'] ?? ''),
                    ];
                }
            }

            $firstScheduleLine = true;
            foreach (($student['schedule'] ?? []) as $item) {
                $invoiceId = (int)($item['invoice_id'] ?? 0);
                $linkedInvoice = $invoicesById[$invoiceId] ?? null;
                $installmentNo = (int)($item['installment_no'] ?? 0);
                $installmentCount = (int)($item['installment_count'] ?? 0);
                $installmentRows[] = [
                    $firstScheduleLine ? $studentIndex + 1 : '',
                    $firstScheduleLine ? $student['student_name'] : '',
                    $firstScheduleLine ? $student['father_name'] : '',
                    $firstScheduleLine ? $student['roll_no'] : '',
                    $firstScheduleLine ? $student['technology_name'] : '',
                    $firstScheduleLine ? $student['class_name'] : '',
                    $firstScheduleLine ? $student['shift'] : '',
                    $firstScheduleLine ? $student['fee_category'] : '',
                    (string)$item['label'],
                    $installmentNo ?: '', $installmentCount ?: '', ucfirst((string)($item['source'] ?? 'schedule')),
                    (string)($item['due_date'] ?? ''), $invoiceId > 0 ? 'Yes' : 'No',
                    $invoiceId > 0 ? '#' . $invoiceId : '',
                    (string)($item['consumer_number'] ?? ($linkedInvoice['consumer_number'] ?? '')),
                    substr((string)($item['issue_date'] ?? ''), 0, 10), (string)($item['received_date'] ?? ''),
                    (float)$item['amount'], (float)$item['paid_amount'], (float)$item['balance_amount'],
                    strtoupper((string)$item['payment_status']),
                    $firstScheduleLine ? (string)($student['account_context'] ?? '') : '',
                ];
                $firstScheduleLine = false;
            }
        }

        $selectedColumns = array_values(array_unique(array_filter(
            $selectedColumns,
            static fn(string $key): bool => isset(self::RECEIVABLES_COLUMNS[$key])
        )));
        if (!$selectedColumns) $selectedColumns = array_keys(self::RECEIVABLES_COLUMNS);
        $selectedIndexes = array_map(static fn(string $key): int => self::RECEIVABLES_COLUMNS[$key]['index'], $selectedColumns);
        $invoiceHeaders = array_map(static fn(string $key): string => self::RECEIVABLES_COLUMNS[$key]['label'], $selectedColumns);
        $invoiceRows = array_map(static fn(array $row): array => array_map(
            static fn(int $index): mixed => $row[$index],
            $selectedIndexes
        ), $invoiceRows);
        $invoiceTotals = array_map(static fn(int $index): mixed => $invoiceTotals[$index], $selectedIndexes);
        $invoiceWidths = array_map(static fn(string $key): int => self::RECEIVABLES_COLUMNS[$key]['width'], $selectedColumns);
        $invoiceMoneyColumns = [];
        foreach ($selectedColumns as $index => $key) {
            if (!empty(self::RECEIVABLES_COLUMNS[$key]['money'])) $invoiceMoneyColumns[] = $index;
        }

        return [
            self::sheet('Student Summary', $institutionName, $scope,
                ['S No', 'Student', 'Roll No', 'Program', 'Fee / Discount Type', 'Total Package', 'Discount', 'Net Fee',
                    'Amount Paid', 'Overdue', 'Not Yet Due', 'Package Balance', 'Account Context'],
                $studentSummaryRows, $studentSummaryTotals,
                [9, 25, 18, 22, 24, 16, 14, 16, 16, 15, 15, 18, 55], [5, 6, 7, 8, 9, 10, 11], $title, 3),
            self::sheet('Invoice Details', $institutionName, $scope,
                $invoiceHeaders,
                $invoiceRows, $invoiceTotals,
                $invoiceWidths, $invoiceMoneyColumns, $title, 3),
            self::sheet('Receipt Details', $institutionName, $scope,
                ['S No', 'Receipt / Voucher No', 'Received Date', 'Invoice No', 'Challan / Consumer No', 'Student',
                    'Father / Guardian', 'Roll No', 'Program', 'Payment Method', 'Transaction Reference', 'Amount', 'Account Context'],
                $receiptRows, null, [9, 20, 16, 14, 20, 25, 25, 18, 22, 18, 26, 15, 55], [11], $title, 3),
            self::sheet('Installment Schedule', $institutionName, $scope,
                ['S No', 'Student', 'Father / Guardian', 'Roll No', 'Program', 'Class', 'Shift', 'Fee / Discount Type',
                    'Installment / Fee', 'Installment No', 'Total Installments', 'Source', 'Due Date',
                    'Invoice Generated', 'Invoice No', 'Challan / Consumer No', 'Issue Date', 'Received Date',
                    'Scheduled Amount', 'Paid Amount', 'Balance', 'Status', 'Account Context'],
                $installmentRows, null,
                [9, 25, 25, 18, 22, 14, 12, 24, 26, 13, 15, 16, 14, 16, 14, 20, 14, 16, 17, 15, 15, 14, 55],
                [18, 19, 20], $title, 3),
        ];
    }

    private static function makeCollectionsReconciliationSheets(array $report, string $institutionName, string $sessionName): array
    {
        $scope = self::reportScope($report, $sessionName);
        $matchingRows = $detailRows = [];
        $methodSummary = [];
        $total = 0.0;
        foreach (($report['rows'] ?? []) as $student) {
            $invoices = [];
            foreach (($student['invoices'] ?? []) as $invoice) $invoices[(int)$invoice['id']] = $invoice;
            $collections = $student['collections'] ?? FeeReportService::consolidatePaymentCollections($student['receipts'] ?? []);
            foreach ($collections as $collection) {
                $method = ucwords(str_replace('_', ' ', (string)($collection['payment_method'] ?? 'Unspecified')));
                $reference = trim((string)($collection['transaction_ref'] ?? ''));
                $amount = (float)$collection['amount'];
                $referenceCheck = strtolower($method) === 'cash'
                    ? 'Cash - Deposit Check Required'
                    : ($reference !== '' ? 'Reference Available' : 'Missing Transaction Reference');
                $matchingRows[] = [
                    (string)$collection['payment_date'], (string)$collection['receipt_code'], $student['student_name'],
                    $method, $reference, $amount, '', '', '', '', (string)($student['account_context'] ?? ''),
                ];
                $total += $amount;
                if (!isset($methodSummary[$method])) $methodSummary[$method] = ['count' => 0, 'amount' => 0.0, 'missing' => 0];
                $methodSummary[$method]['count']++;
                $methodSummary[$method]['amount'] += $amount;
                if (strtolower($method) !== 'cash' && $reference === '') $methodSummary[$method]['missing']++;
            }
            foreach (($student['receipts'] ?? []) as $receipt) {
                $invoice = $invoices[(int)$receipt['invoice_id']] ?? [];
                $method = ucwords(str_replace('_', ' ', (string)($receipt['payment_method'] ?? 'Unspecified')));
                $reference = trim((string)($receipt['transaction_ref'] ?? ''));
                $amount = (float)$receipt['amount'];
                $referenceCheck = strtolower($method) === 'cash'
                    ? 'Cash - Deposit Check Required'
                    : ($reference !== '' ? 'Reference Available' : 'Missing Transaction Reference');
                $detailRows[] = [
                    '#' . (int)$receipt['id'], (string)$receipt['payment_date'], $student['student_name'],
                    $student['father_name'], $student['roll_no'], $student['technology_name'],
                    $student['class_name'], $student['shift'], '#' . (int)$receipt['invoice_id'],
                    (string)($invoice['consumer_number'] ?? ''), (string)($invoice['title'] ?? ''),
                    $method, $reference, $amount, $referenceCheck, (string)($receipt['notes'] ?? ''),
                    (string)($student['account_context'] ?? ''),
                ];
            }
        }

        $summaryRows = [];
        ksort($methodSummary);
        foreach ($methodSummary as $method => $summary) {
            $summaryRows[] = [$method, $summary['count'], $summary['amount'], $summary['missing']];
        }
        return [
            self::sheet('Collection Summary', $institutionName, $scope,
                ['Payment Method', 'Receipt Count', 'Amount Received', 'Missing References'],
                $summaryRows, ['TOTAL', '', $total, ''], [22, 15, 18, 18], [2],
                'Collections & Bank Reconciliation Register'),
            self::sheet('Bank Matching', $institutionName, $scope,
                ['Receipt Date', 'Receipt No', 'Student', 'Payment Method', 'System Reference', 'Amount',
                    'Bank Reference', 'Bank Value Date', 'Match Status', 'Variance', 'Account Context'],
                $matchingRows, ['', '', 'TOTAL COLLECTIONS', '', '', $total, '', '', '', '', ''],
                [15, 14, 25, 18, 26, 16, 24, 16, 16, 14, 55], [5, 9],
                'Manual Bank Reconciliation Working Paper', 3),
            self::sheet('Receipt Detail', $institutionName, $scope,
                ['Receipt No', 'Receipt Date', 'Student', 'Father / Guardian', 'Roll No', 'Program', 'Class', 'Shift',
                    'Invoice No', 'Challan / Consumer No', 'Invoice Title', 'Payment Method', 'System Transaction Reference',
                    'Amount Received', 'Reference Check', 'Notes', 'Account Context'],
                $detailRows, ['', '', 'TOTAL COLLECTIONS', '', '', '', '', '', '', '', '', '', '', $total, '', '', ''],
                [14, 14, 25, 25, 18, 22, 14, 12, 14, 20, 28, 18, 26, 16, 26, 28, 55], [13],
                'Collections & Bank Reconciliation Register', 3),
        ];
    }

    private static function makeOutstandingAgingSheets(array $report, string $institutionName, string $sessionName): array
    {
        $scope = self::reportScope($report, $sessionName);
        $today = self::reportToday($report);
        $summaryRows = $invoiceRows = [];
        $totals = array_fill(0, 12, '');
        $totals[0] = 'FILTERED TOTALS';
        foreach (($report['rows'] ?? []) as $student) {
            $packageBalance = (float)($student['outstanding_amount'] ?? 0);
            if ($packageBalance <= 0.009) continue;
            $unpaidInvoices = [];
            foreach (($student['invoices'] ?? []) as $invoice) {
                $invoiceBalance = max(0.0, (float)$invoice['total_amount'] - (float)$invoice['paid_amount']);
                if ($invoiceBalance <= 0.009) continue;
                $invoice['balance'] = $invoiceBalance;
                $unpaidInvoices[] = $invoice;
            }
            $dueDates = array_values(array_filter(array_map(static fn(array $invoice): string => (string)($invoice['due_date'] ?? ''), $unpaidInvoices)));
            sort($dueDates);
            $oldestDue = $dueDates[0] ?? '';
            $nextDue = '';
            foreach (($student['schedule'] ?? []) as $item) {
                if ((float)($item['balance_amount'] ?? 0) <= 0.009 || empty($item['due_date'])) continue;
                if ($nextDue === '' || (string)$item['due_date'] < $nextDue) $nextDue = (string)$item['due_date'];
            }
            $daysOverdue = 0;
            if ($oldestDue !== '') {
                try {
                    $due = new DateTimeImmutable($oldestDue);
                    if ($due < $today) $daysOverdue = (int)$due->diff($today)->format('%a');
                } catch (Exception $ignored) {}
            }
            $aging = $daysOverdue === 0 ? 'Not Due'
                : ($daysOverdue <= 30 ? '1-30 Days' : ($daysOverdue <= 60 ? '31-60 Days' : ($daysOverdue <= 90 ? '61-90 Days' : '90+ Days')));
            $summaryRows[] = [
                $student['student_name'], $student['roll_no'], $student['technology_name'],
                (float)$student['gross_billed'], (float)$student['paid_amount'],
                (float)$student['current_arrears'], (float)$student['future_amount'], $packageBalance,
                $nextDue, $aging, strtoupper((string)$student['collection_status']),
                (string)($student['account_context'] ?? ''),
            ];
            foreach ([3 => 'gross_billed', 4 => 'paid_amount', 5 => 'current_arrears', 6 => 'future_amount', 7 => 'outstanding_amount'] as $index => $key) {
                $totals[$index] = (float)$totals[$index] + (float)($student[$key] ?? 0);
            }
            $firstInvoice = true;
            foreach ($unpaidInvoices as $invoice) {
                $invoiceRows[] = [
                    $firstInvoice ? $student['student_name'] : '', $firstInvoice ? $student['father_name'] : '',
                    $firstInvoice ? $student['roll_no'] : '', $firstInvoice ? $student['technology_name'] : '',
                    '#' . (int)$invoice['id'], (string)($invoice['consumer_number'] ?? ''), (string)$invoice['title'],
                    substr((string)$invoice['issue_date'], 0, 10), (string)($invoice['due_date'] ?? ''),
                    (float)$invoice['total_amount'] + (float)$invoice['discount_amount'],
                    (float)$invoice['discount_amount'], (float)$invoice['paid_amount'],
                    (float)$invoice['balance'], strtoupper((string)$invoice['status']),
                    $firstInvoice ? (string)($student['account_context'] ?? '') : '',
                ];
                $firstInvoice = false;
            }
        }
        return [
            self::sheet('Outstanding Summary', $institutionName, $scope,
                ['Student', 'Roll No', 'Program', 'Total Package', 'Amount Paid', 'Overdue', 'Not Yet Due',
                    'Package Balance', 'Next Due Date', 'Aging', 'Position', 'Account Context'],
                $summaryRows, $totals, [25, 18, 22, 16, 16, 15, 15, 18, 16, 15, 14, 55],
                [3, 4, 5, 6, 7], 'Outstanding Receivables & Aging Report', 3),
            self::sheet('Outstanding Invoice Detail', $institutionName, $scope,
                ['Student', 'Father / Guardian', 'Roll No', 'Program', 'Invoice No', 'Challan / Consumer No',
                    'Invoice Title', 'Issue Date', 'Due Date', 'Gross Amount', 'Discount', 'Amount Received', 'Invoice Balance', 'Status', 'Account Context'],
                $invoiceRows, null, [25, 25, 18, 22, 14, 20, 28, 14, 14, 16, 14, 16, 16, 14, 55], [9, 10, 11, 12],
                'Outstanding Receivables & Aging Report', 3),
        ];
    }

    private static function reportScope(array $report, string $sessionName): string
    {
        $filters = $report['filters'] ?? [];
        return 'Session: ' . $sessionName
            . ' | Date basis: ' . ucfirst((string)($filters['date_basis'] ?? 'issue'))
            . ' | From: ' . (($filters['start_date'] ?? '') ?: 'Any')
            . ' | To: ' . (($filters['end_date'] ?? '') ?: 'Any')
            . ' | Position: ' . ucfirst((string)($filters['status'] ?? 'all'));
    }

    private static function reportToday(array $report): DateTimeImmutable
    {
        try {
            $timezone = new DateTimeZone((string)($report['filters']['timezone'] ?? 'Asia/Karachi'));
        } catch (Throwable $e) {
            $timezone = new DateTimeZone('Asia/Karachi');
        }
        return new DateTimeImmutable('today', $timezone);
    }

    private static function makeSheets(array $report, string $institutionName, string $sessionName, array $selectedColumns): array
    {
        $filters = $report['filters'] ?? [];
        $scope = 'Session: ' . $sessionName
            . ' | Date basis: ' . ucfirst((string)($filters['date_basis'] ?? 'issue'))
            . ' | From: ' . (($filters['start_date'] ?? '') ?: 'Any')
            . ' | To: ' . (($filters['end_date'] ?? '') ?: 'Any')
            . ' | Position: ' . ucfirst((string)($filters['status'] ?? 'all'));

        $positionHeaders = array_column(self::POSITION_COLUMNS, 'label');
        $positionRows = [];
        foreach (($report['rows'] ?? []) as $index => $row) {
            $positionRows[] = [
                $index + 1, $row['student_name'], $row['father_name'], $row['roll_no'], $row['technology_name'],
                $row['class_name'], $row['section'], $row['shift'], $row['fee_category'],
                (float)$row['gross_billed'], (float)$row['discount_amount'], (float)$row['net_billed'],
                (float)$row['paid_amount'], (float)$row['due_to_date'], (float)$row['current_arrears'],
                (float)$row['future_amount'], (float)$row['outstanding_amount'], (float)$row['credit_amount'],
                (int)$row['invoice_count'], (int)$row['receipt_count'], strtoupper((string)$row['collection_status']),
                (string)($row['account_context'] ?? ''),
            ];
        }
        $totals = $report['totals'] ?? [];
        $positionTotal = ['', 'FILTERED TOTALS', '', '', '', '', '', '', '',
            (float)($totals['gross_billed'] ?? 0), (float)($totals['discount_amount'] ?? 0),
            (float)($totals['net_billed'] ?? 0), (float)($totals['paid_amount'] ?? 0),
            (float)($totals['due_to_date'] ?? 0), (float)($totals['current_arrears'] ?? 0),
            (float)($totals['future_amount'] ?? 0), (float)($totals['outstanding_amount'] ?? 0),
            (float)($totals['credit_amount'] ?? 0), '', '', '', ''];

        $selectedColumns = array_values(array_unique(array_filter($selectedColumns, static fn(string $key): bool => isset(self::POSITION_COLUMNS[$key]))));
        if (!$selectedColumns) $selectedColumns = array_keys(self::POSITION_COLUMNS);
        $selectedIndexes = array_map(static fn(string $key): int => self::POSITION_COLUMNS[$key]['index'], $selectedColumns);
        $positionHeaders = array_map(static fn(string $key): string => self::POSITION_COLUMNS[$key]['label'], $selectedColumns);
        $positionRows = array_map(static fn(array $row): array => array_map(static fn(int $index): mixed => $row[$index], $selectedIndexes), $positionRows);
        $positionTotal = array_map(static fn(int $index): mixed => $positionTotal[$index], $selectedIndexes);
        $positionWidths = array_map(static fn(string $key): int => self::POSITION_COLUMNS[$key]['width'], $selectedColumns);
        $positionMoneyColumns = [];
        foreach ($selectedColumns as $index => $key) {
            if (!empty(self::POSITION_COLUMNS[$key]['money'])) $positionMoneyColumns[] = $index;
        }

        $paymentRows = [];
        $installmentRows = [];
        $paymentTotal = array_fill(0, 13, '');
        $paymentTotal[2] = 'FILTERED TOTALS';
        foreach (($report['rows'] ?? []) as $studentIndex => $row) {
            $collections = $row['collections'] ?? FeeReportService::consolidatePaymentCollections($row['receipts'] ?? []);
            foreach ($collections as $collection) {
                $paymentRows[] = [
                    count($paymentRows) + 1, (string)$collection['receipt_code'], $row['student_name'], $row['father_name'], $row['roll_no'],
                    $row['technology_name'], 'Student Fee', implode(' | ', array_map(static fn(int $id): string => '#' . $id, $collection['invoice_ids'])), self::displayDate($collection['payment_date']),
                    ucwords(str_replace('_', ' ', (string)$collection['payment_method'])),
                    $collection['transaction_ref'] ?: '', (float)$collection['amount'],
                    (string)($row['account_context'] ?? ''),
                ];
                $paymentTotal[11] = (float)$paymentTotal[11] + (float)$collection['amount'];
            }
            $firstScheduleLine = true;
            foreach (($row['schedule'] ?? []) as $item) {
                $installmentRows[] = [
                    $firstScheduleLine ? $studentIndex + 1 : '',
                    $firstScheduleLine ? $row['student_name'] : '',
                    $firstScheduleLine ? $row['roll_no'] : '',
                    $firstScheduleLine ? $row['technology_name'] : '',
                    $item['label'],
                    $item['issue_date'] ?? '', $item['due_date'] ?? '', $item['received_date'] ?? '',
                    (float)$item['amount'], (float)$item['paid_amount'], (float)$item['balance_amount'],
                    strtoupper((string)$item['payment_status']), $firstScheduleLine ? (string)($row['account_context'] ?? '') : '',
                ];
                $firstScheduleLine = false;
            }
        }
        foreach (($report['admission_form_collections'] ?? []) as $collection) {
            $paymentRows[] = [
                count($paymentRows) + 1,
                (string)$collection['receipt_code'],
                (string)$collection['student_name'],
                (string)$collection['father_name'],
                (string)$collection['roll_no'],
                (string)$collection['technology_name'],
                'Admission Form Fee',
                (string)$collection['voucher_no'],
                self::displayDate($collection['payment_date']),
                ucwords(str_replace('_', ' ', (string)$collection['payment_method'])),
                (string)$collection['voucher_no'],
                (float)$collection['amount'],
                (int)$collection['student_id'] > 0 ? 'Linked admission form' : 'Pre-admission candidate',
            ];
            $paymentTotal[11] = (float)$paymentTotal[11] + (float)$collection['amount'];
        }

        return [
            self::sheet('Fee Position', $institutionName, $scope, $positionHeaders, $positionRows, $positionTotal,
                $positionWidths, $positionMoneyColumns, 'Consolidated Student Fee Position', 3),
            self::sheet('Payments', $institutionName, $scope,
                ['S No', 'Receipt No', 'Student', 'Father / Guardian', 'Roll No', 'Program', 'Payment Type', 'Invoice / Voucher No', 'Received Date', 'Method', 'Reference', 'Amount', 'Account Context'],
                $paymentRows, $paymentTotal, [9, 14, 25, 25, 18, 22, 20, 18, 15, 18, 28, 15, 55], [11], 'Consolidated Student Fee Position', 3),
            self::sheet('Installments', $institutionName, $scope,
                ['S No', 'Student', 'Roll No', 'Program', 'Fee / Installment', 'Issue Date', 'Due Date', 'Received Date', 'Amount', 'Paid', 'Balance', 'Status', 'Account Context'],
                $installmentRows, null, [9, 25, 18, 22, 24, 15, 15, 15, 15, 15, 15, 13, 55], [8, 9, 10], 'Consolidated Student Fee Position', 3),
        ];
    }

    private static function sheet(string $name, string $institutionName, string $scope, array $headers, array $data, ?array $total, array $widths, array $moneyColumns, string $reportTitle = 'Consolidated Student Fee Position', int $freezeColumns = 0): array
    {
        return compact('name', 'institutionName', 'scope', 'headers', 'data', 'total', 'widths', 'moneyColumns', 'reportTitle', 'freezeColumns');
    }

    private static function displayDate(mixed $value): string
    {
        $date = substr(trim((string)$value), 0, 10);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed instanceof DateTimeImmutable && $parsed->format('Y-m-d') === $date
            ? $parsed->format('m/d/Y')
            : trim((string)$value);
    }

    private static function writeWorksheet(string $path, array $sheet, array $sharedStringIndexes): void
    {
        $xml = new XMLWriter();
        if (!$xml->openUri($path)) throw new RuntimeException('Unable to write an Excel worksheet.');
        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElement('worksheet');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->writeAttribute('xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

        $lastColumn = self::columnName(count($sheet['headers']));
        $lastDataRow = 5 + count($sheet['data']);
        $lastRow = $lastDataRow + ($sheet['total'] !== null ? 1 : 0);
        $xml->startElement('dimension'); $xml->writeAttribute('ref', 'A1:' . $lastColumn . max(5, $lastRow)); $xml->endElement();
        $xml->startElement('sheetViews');
        $xml->startElement('sheetView'); $xml->writeAttribute('workbookViewId', '0');
        $xml->writeAttribute('showGridLines', '0');
        $xml->writeAttribute('zoomScale', '90');
        $freezeColumns = min(max(0, (int)($sheet['freezeColumns'] ?? 0)), max(0, count($sheet['headers']) - 1));
        $activePane = $freezeColumns > 0 ? 'bottomRight' : 'bottomLeft';
        $topLeftCell = self::columnName($freezeColumns + 1) . '6';
        $xml->startElement('pane');
        if ($freezeColumns > 0) $xml->writeAttribute('xSplit', (string)$freezeColumns);
        $xml->writeAttribute('ySplit', '5'); $xml->writeAttribute('topLeftCell', $topLeftCell); $xml->writeAttribute('activePane', $activePane); $xml->writeAttribute('state', 'frozen'); $xml->endElement();
        $xml->startElement('selection'); $xml->writeAttribute('pane', $activePane); $xml->writeAttribute('activeCell', $topLeftCell); $xml->writeAttribute('sqref', $topLeftCell); $xml->endElement();
        $xml->endElement(); $xml->endElement();

        $xml->startElement('cols');
        foreach ($sheet['widths'] as $i => $width) {
            $xml->startElement('col'); $xml->writeAttribute('min', (string)($i + 1)); $xml->writeAttribute('max', (string)($i + 1)); $xml->writeAttribute('width', (string)$width); $xml->writeAttribute('customWidth', '1'); $xml->endElement();
        }
        $xml->endElement();

        $xml->startElement('sheetData');
        self::writeRow($xml, 1, [$sheet['institutionName']], 1, [], null, $sharedStringIndexes);
        self::writeRow($xml, 2, [$sheet['reportTitle']], 2, [], null, $sharedStringIndexes);
        self::writeRow($xml, 3, [$sheet['scope']], 6, [], null, $sharedStringIndexes);
        self::writeRow($xml, 5, $sheet['headers'], 3, [], null, $sharedStringIndexes);
        foreach ($sheet['data'] as $offset => $row) {
            $banded = $offset % 2 === 1;
            self::writeRow($xml, 6 + $offset, $row, $banded ? 9 : 4, $sheet['moneyColumns'], $banded ? 10 : 5, $sharedStringIndexes);
        }
        if ($sheet['total'] !== null) {
            self::writeRow($xml, $lastRow, $sheet['total'], 7, $sheet['moneyColumns'], 8, $sharedStringIndexes);
        }
        $xml->endElement();

        $xml->startElement('autoFilter'); $xml->writeAttribute('ref', 'A5:' . $lastColumn . max(5, $lastDataRow)); $xml->endElement();
        $xml->startElement('mergeCells'); $xml->writeAttribute('count', '3');
        foreach ([1, 2, 3] as $row) { $xml->startElement('mergeCell'); $xml->writeAttribute('ref', 'A' . $row . ':' . $lastColumn . $row); $xml->endElement(); }
        $xml->endElement();
        $xml->startElement('pageMargins');
        foreach (['left' => '0.3', 'right' => '0.3', 'top' => '0.5', 'bottom' => '0.5', 'header' => '0.2', 'footer' => '0.2'] as $key => $value) $xml->writeAttribute($key, $value);
        $xml->endElement();
        $xml->startElement('pageSetup'); $xml->writeAttribute('orientation', 'landscape'); $xml->writeAttribute('fitToWidth', '1'); $xml->writeAttribute('fitToHeight', '0'); $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
        $xml->flush();
    }

    private static function writeRow(XMLWriter $xml, int $rowNumber, array $values, int $style, array $moneyColumns, ?int $moneyStyle, array $sharedStringIndexes): void
    {
        $xml->startElement('row'); $xml->writeAttribute('r', (string)$rowNumber);
        if ($style === 3) {
            $xml->writeAttribute('ht', '36');
            $xml->writeAttribute('customHeight', '1');
        }
        foreach ($values as $index => $value) {
            $cellStyle = in_array($index, $moneyColumns, true) ? ($moneyStyle ?? 5) : $style;
            self::writeCell($xml, self::columnName($index + 1) . $rowNumber, $value, $cellStyle, $sharedStringIndexes);
        }
        $xml->endElement();
    }

    private static function writeCell(XMLWriter $xml, string $reference, mixed $value, int $style, array $sharedStringIndexes): void
    {
        $xml->startElement('c'); $xml->writeAttribute('r', $reference); $xml->writeAttribute('s', (string)$style);
        if (is_int($value) || is_float($value)) {
            $xml->writeAttribute('t', 'n'); $xml->writeElement('v', (string)$value);
        } else {
            $xml->writeAttribute('t', 's');
            $xml->writeElement('v', (string)$sharedStringIndexes["\0" . (string)$value]);
        }
        $xml->endElement();
    }

    private static function collectSharedStrings(array $sheets): array
    {
        $strings = [];
        $indexes = [];
        $count = 0;
        $add = static function (mixed $value) use (&$strings, &$indexes, &$count): void {
            if (is_int($value) || is_float($value)) return;
            $text = (string)$value;
            $key = "\0" . $text;
            if (!array_key_exists($key, $indexes)) {
                $indexes[$key] = count($strings);
                $strings[] = $text;
            }
            $count++;
        };

        foreach ($sheets as $sheet) {
            $add($sheet['institutionName']);
            $add($sheet['reportTitle']);
            $add($sheet['scope']);
            foreach ($sheet['headers'] as $value) $add($value);
            foreach ($sheet['data'] as $row) foreach ($row as $value) $add($value);
            if ($sheet['total'] !== null) foreach ($sheet['total'] as $value) $add($value);
        }
        return [$strings, $indexes, $count];
    }

    private static function sharedStringsXml(array $strings, int $count): string
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElement('sst');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->writeAttribute('count', (string)$count);
        $xml->writeAttribute('uniqueCount', (string)count($strings));
        foreach ($strings as $text) {
            $xml->startElement('si');
            $xml->startElement('t');
            $xml->writeAttribute('xml:space', 'preserve');
            $xml->text($text);
            $xml->endElement();
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endDocument();
        return $xml->outputMemory();
    }

    private static function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) { $number--; $name = chr(65 + ($number % 26)) . $name; $number = intdiv($number, 26); }
        return $name;
    }

    private static function contentTypes(int $sheetCount): string
    {
        $sheets = '';
        for ($i = 1; $i <= $sheetCount; $i++) $sheets .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>' . $sheets . '</Types>';
    }

    private static function rootRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>';
    }

    private static function workbook(array $sheets): string
    {
        $items = '';
        foreach ($sheets as $i => $sheet) $items .= '<sheet name="' . htmlspecialchars($sheet['name'], ENT_XML1) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $items . '</sheets><calcPr calcId="0" fullCalcOnLoad="1"/></workbook>';
    }

    private static function workbookRelationships(int $sheetCount): string
    {
        $items = '';
        for ($i = 1; $i <= $sheetCount; $i++) $items .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        $items .= '<Relationship Id="rId' . ($sheetCount + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $items .= '<Relationship Id="rId' . ($sheetCount + 2) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $items . '</Relationships>';
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FF17324D"/><name val="Calibri"/></font></fonts><fills count="6"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF173F73"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF2F6FED"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFEAF1FB"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF4F8FD"/></patternFill></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFD9E2EC"/></left><right style="thin"><color rgb="FFD9E2EC"/></right><top style="thin"><color rgb="FFD9E2EC"/></top><bottom style="thin"><color rgb="FFD9E2EC"/></bottom><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="11"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="3" fillId="4" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1" indent="1"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="4" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"><alignment horizontal="right" vertical="center"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"><alignment wrapText="1"/></xf><xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/><xf numFmtId="4" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1"><alignment horizontal="right"/></xf><xf numFmtId="0" fontId="0" fillId="5" borderId="1" xfId="0" applyFill="1" applyBorder="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="4" fontId="0" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1"><alignment horizontal="right" vertical="center"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private static function coreProperties(): string
    {
        $time = gmdate('Y-m-d\TH:i:s\Z');
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>ScholarAIMS</dc:creator><cp:lastModifiedBy>ScholarAIMS</cp:lastModifiedBy><dcterms:created xsi:type="dcterms:W3CDTF">' . $time . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $time . '</dcterms:modified></cp:coreProperties>';
    }

    private static function appProperties(array $sheets): string
    {
        $titles = implode('', array_map(static fn(array $sheet): string => '<vt:lpstr>' . htmlspecialchars($sheet['name'], ENT_XML1) . '</vt:lpstr>', $sheets));
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>ScholarAIMS</Application><HeadingPairs><vt:vector size="2" baseType="variant"><vt:variant><vt:lpstr>Worksheets</vt:lpstr></vt:variant><vt:variant><vt:i4>' . count($sheets) . '</vt:i4></vt:variant></vt:vector></HeadingPairs><TitlesOfParts><vt:vector size="' . count($sheets) . '" baseType="lpstr">' . $titles . '</vt:vector></TitlesOfParts></Properties>';
    }
}
