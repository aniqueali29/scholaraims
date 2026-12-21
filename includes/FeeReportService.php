<?php
require_once __DIR__ . '/AcademicShiftService.php';
/**
 * FeeReportService - Financial & Fee Reporting Engine
 * Extracted from FeeService (Phase 2.6) for ScholarAIMS ERP Finance Module
 */

require_once __DIR__ . '/ExamPolicyService.php';
require_once __DIR__ . '/FeeCatalogService.php';
require_once __DIR__ . '/FeePrintService.php';
require_once __DIR__ . '/DaybookService.php';
require_once __DIR__ . '/date_helpers.php';

class FeeReportService {

    private static function getAdmissionFormCollections(
        mysqli $conn,
        int $institutionId,
        ?int $sessionId,
        string $startDate = '',
        string $endDate = '',
        array $filters = []
    ): array {
        $sql = "SELECT v.id, v.student_id, v.voucher_no, v.token,
                       COALESCE(NULLIF(s.name, ''), v.candidate_name) AS student_name,
                       COALESCE(s.father_name, v.father_name, '') AS father_name,
                       COALESCE(s.roll_no, '') AS roll_no,
                       COALESCE(s.class_name, 'Pre-admission') AS class_name,
                       COALESCE(s.technology_id, v.technology_id, 0) AS technology_id,
                       COALESCE(s.shift, '') AS shift,
                       CASE WHEN td.id IS NULL THEN 'Unassigned' ELSE COALESCE(t.name, 'Unassigned') END AS technology_name,
                       COALESCE(sess.name, sess.session_name, '') AS session_name,
                       v.paid_amount AS amount, DATE(v.paid_at) AS payment_date,
                       v.paid_at AS recorded_at, COALESCE(v.payment_method, 'cash') AS payment_method,
                       COALESCE(v.payment_notes, '') AS payment_notes
                  FROM admission_form_vouchers v
             LEFT JOIN students s ON s.id = v.student_id AND s.institution_id = v.institution_id
             LEFT JOIN technologies t ON t.id = COALESCE(s.technology_id, v.technology_id)
             LEFT JOIN departments td ON td.id = t.dept_id AND td.institution_id = v.institution_id
             LEFT JOIN academic_sessions sess ON sess.id = v.session_id AND sess.institution_id = v.institution_id
                 WHERE v.institution_id = ? AND v.status = 'paid'
                   AND v.paid_amount > 0 AND v.paid_at IS NOT NULL";
        $params = [$institutionId];
        $types = 'i';
        if ($sessionId !== null && $sessionId > 0) {
            $sql .= ' AND v.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        if ($startDate !== '') {
            $sql .= ' AND v.paid_at >= ?';
            $params[] = $startDate . ' 00:00:00';
            $types .= 's';
        }
        if ($endDate !== '') {
            $sql .= ' AND v.paid_at < DATE_ADD(?, INTERVAL 1 DAY)';
            $params[] = $endDate;
            $types .= 's';
        }
        $technologyId = max(0, (int)($filters['technology_id'] ?? 0));
        if ($technologyId > 0) {
            $sql .= ' AND COALESCE(s.technology_id, v.technology_id) = ?';
            $params[] = $technologyId;
            $types .= 'i';
        }
        $shift = trim((string)($filters['shift'] ?? 'all'));
        if ($shift !== '' && strtolower($shift) !== 'all') {
            $sql .= ' AND s.shift = ?';
            $params[] = $shift;
            $types .= 's';
        }
        $academicYear = trim((string)($filters['academic_year'] ?? 'all'));
        if ($academicYear !== '' && strtolower($academicYear) !== 'all') {
            $sql .= ' AND s.class_name = ?';
            $params[] = $academicYear;
            $types .= 's';
        }
        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $needle = '%' . $search . '%';
            $sql .= ' AND (v.candidate_name LIKE ? OR v.father_name LIKE ? OR v.voucher_no LIKE ? OR s.name LIKE ? OR s.roll_no LIKE ?)';
            array_push($params, $needle, $needle, $needle, $needle, $needle);
            $types .= 'sssss';
        }
        $sql .= ' ORDER BY v.paid_at DESC, v.id DESC';

        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare admission form collections.');
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) throw new RuntimeException('Unable to load admission form collections.');
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as &$row) {
            $row['id'] = (int)$row['id'];
            $row['student_id'] = (int)($row['student_id'] ?? 0);
            $row['amount'] = (float)$row['amount'];
            $row['receipt_id'] = (int)$row['id'];
            $row['receipt_code'] = (string)$row['voucher_no'];
            $row['receipt_type'] = 'admission_form';
            $row['invoice_title'] = 'Admission Form Fee';
            $row['consumer_number'] = (string)$row['voucher_no'];
            $row['transaction_ref'] = (string)$row['voucher_no'];
            $row['payment_source'] = 'Admission Form Fee';
        }
        unset($row);
        return $rows;
    }

    /**
     * Present invoice allocations from one cashier action as one real-world collection.
     * Request keys are authoritative for current payments; the normalized transaction
     * reference supports legacy split vouchers. Blank references are never date-grouped.
     */
    public static function consolidatePaymentCollections(array $receipts): array
    {
        $collections = [];
        $order = [];
        foreach ($receipts as $receipt) {
            $paymentId = (int)($receipt['id'] ?? $receipt['receipt_id'] ?? 0);
            if ($paymentId <= 0) continue;

            $requestKey = trim((string)($receipt['request_key'] ?? ''));
            $requestRoot = $requestKey !== '' ? (string)preg_replace('/#\d+$/', '', $requestKey) : '';
            $reference = trim((string)($receipt['transaction_ref'] ?? ''));
            $referenceRoot = $reference !== ''
                ? (string)preg_replace('/(?:#\d+|-A\d+)$/i', '', $reference)
                : '';
            $notes = trim((string)($receipt['notes'] ?? $receipt['payment_notes'] ?? ''));
            $noteReference = preg_match('/^(?=.*\d)[A-Za-z0-9][A-Za-z0-9._\/#-]{2,79}$/', $notes)
                ? (string)preg_replace('/(?:#\d+|-A\d+)$/i', '', $notes)
                : '';
            $anchor = $requestRoot !== '' ? 'request:' . $requestRoot
                : ($referenceRoot !== '' ? 'reference:' . $referenceRoot
                    : ($noteReference !== '' ? 'note-reference:' . $noteReference : 'payment:' . $paymentId));
            $key = implode('|', [
                (string)($receipt['student_id'] ?? 0),
                (string)($receipt['payment_date'] ?? ''),
                strtolower((string)($receipt['payment_method'] ?? '')),
                $anchor,
            ]);

            if (!isset($collections[$key])) {
                $collections[$key] = [
                    'id' => $paymentId,
                    'receipt_id' => $paymentId,
                    'payment_ids' => [],
                    'invoice_ids' => [],
                    'allocation_count' => 0,
                    'amount' => 0.0,
                    'payment_date' => (string)($receipt['payment_date'] ?? ''),
                    'payment_method' => (string)($receipt['payment_method'] ?? ''),
                    'transaction_ref' => $referenceRoot !== '' ? $referenceRoot : $reference,
                    'request_key' => $requestRoot,
                    'notes' => $notes,
                ];
                $order[] = $key;
            }
            $collections[$key]['payment_ids'][] = $paymentId;
            $invoiceId = (int)($receipt['invoice_id'] ?? 0);
            if ($invoiceId > 0 && !in_array($invoiceId, $collections[$key]['invoice_ids'], true)) {
                $collections[$key]['invoice_ids'][] = $invoiceId;
            }
            $collections[$key]['allocation_count']++;
            $collections[$key]['amount'] = round($collections[$key]['amount'] + (float)($receipt['amount'] ?? 0), 2);
        }

        $result = [];
        foreach ($order as $key) {
            $collection = $collections[$key];
            $collection['receipt_code'] = $collection['allocation_count'] > 1
                ? 'COLL-' . str_pad((string)$collection['id'], 6, '0', STR_PAD_LEFT)
                : '#' . $collection['id'];
            $result[] = $collection;
        }
        return $result;
    }

    /**
     * Centralized report catalog for Fee Reports module.
     * Maps canonical slugs, categories, labels, descriptions, icons, legacy tabs, and permissions.
     */
    public static function getReportCatalog(): array
    {
        return [
            'daily-cash' => [
                'slug'           => 'daily-cash',
                'category'       => 'collections',
                'category_label' => 'Collections',
                'title'          => 'Daily Cash Collection Register',
                'subtitle'       => 'Real-time cashier shift collection audit with academic year breakdown and payment method tracking.',
                'icon'           => 'fas fa-cash-register',
                'icon_color'     => 'success',
                'legacy_tabs'    => ['daily_cash'],
                'service'        => 'getDailyCashCollectionReport',
                'view'           => 'daily_cash',
                'permission'     => 'finance',
                'exports'        => ['csv', 'print'],
            ],
            'payments' => [
                'slug'           => 'payments',
                'category'       => 'collections',
                'category_label' => 'Collections',
                'title'          => 'Payment Register',
                'subtitle'       => 'Itemized chronological register of verified fee collection receipts and payment transactions.',
                'icon'           => 'fas fa-receipt',
                'icon_color'     => 'primary',
                'legacy_tabs'    => ['collections'],
                'service'        => 'getPaymentReport',
                'view'           => 'payments',
                'permission'     => 'finance',
                'exports'        => ['pdf', 'csv'],
            ],
            'student-fee-position' => [
                'slug'           => 'student-fee-position',
                'category'       => 'collections',
                'category_label' => 'Collections',
                'title'          => 'Student Fee Position',
                'subtitle'       => 'One student per row with billed, concession, collected, outstanding, and receipt-date verification. Any remaining balance is treated as outstanding.',
                'icon'           => 'fas fa-user-check',
                'icon_color'     => 'primary',
                'legacy_tabs'    => ['student_fee_position', 'student_summary'],
                'service'        => 'getStudentFeePositionReport',
                'view'           => 'student_fee_position',
                'permission'     => 'finance',
                'exports'        => ['xlsx', 'csv'],
            ],
            'technology-summary' => [
                'slug'           => 'technology-summary',
                'category'       => 'collections',
                'category_label' => 'Collections',
                'title'          => 'Technology Collection Summary',
                'subtitle'       => 'Program-wise student count, billed amount, concessions, collections, outstanding balances, and collection rate.',
                'icon'           => 'fas fa-chart-column',
                'icon_color'     => 'info',
                'legacy_tabs'    => ['technology_summary', 'program_summary'],
                'service'        => 'getTechnologyCollectionSummary',
                'view'           => 'technology_summary',
                'permission'     => 'finance',
                'exports'        => ['csv'],
            ],
            'challan-register' => [
                'slug'           => 'challan-register',
                'category'       => 'collections',
                'category_label' => 'Collections',
                'title'          => 'Invoice & Admission Payments',
                'subtitle'       => 'Invoices and admission form vouchers by issue month, payments received, and outstanding balances.',
                'icon'           => 'fas fa-file-invoice-dollar',
                'icon_color'     => 'primary',
                'legacy_tabs'    => ['challans', 'challan_register'],
                'service'        => 'getChallanRegisterReport',
                'view'           => 'challans',
                'permission'     => 'finance',
                'exports'        => ['csv', 'print'],
            ],
            'defaulters' => [
                'slug'           => 'defaulters',
                'category'       => 'receivables',
                'category_label' => 'Receivables',
                'title'          => 'Outstanding & Overdue Detail',
                'subtitle'       => 'Invoice-level receivables detail for outstanding balances, overdue accounts, and unpaid challans.',
                'icon'           => 'fas fa-user-clock',
                'icon_color'     => 'danger',
                'legacy_tabs'    => ['defaulters'],
                'service'        => 'getPaymentReport',
                'view'           => 'defaulters',
                'permission'     => 'finance',
                'exports'        => ['pdf', 'csv'],
            ],
            'installment-balances' => [
                'slug'           => 'installment-balances',
                'category'       => 'advanced',
                'category_label' => 'Advanced Reports',
                'title'          => 'Installment & Legacy Balances',
                'subtitle'       => 'Structured invoice installment balances alongside historical FoxPro annual ceiling balance snapshots.',
                'icon'           => 'fas fa-list-ol',
                'icon_color'     => 'info',
                'legacy_tabs'    => ['installments', 'installment_balance'],
                'service'        => 'getStudentInstallmentBalanceReport',
                'view'           => 'installments',
                'permission'     => 'finance',
                'exports'        => ['csv'],
            ],
            'fee-heads' => [
                'slug'           => 'fee-heads',
                'category'       => 'billing_analysis',
                'category_label' => 'Billing Analysis',
                'title'          => 'Fee Analysis',
                'subtitle'       => 'Fee-head totals with itemized auxiliary, board, and statutory charge details.',
                'icon'           => 'fas fa-layer-group',
                'icon_color'     => 'warning',
                'legacy_tabs'    => ['fee-heads', 'fee_heads'],
                'service'        => 'getPaymentReport',
                'view'           => 'fee_heads',
                'permission'     => 'finance',
                'exports'        => ['pdf', 'csv'],
            ],
            'concessions' => [
                'slug'           => 'concessions',
                'category'       => 'billing_analysis',
                'category_label' => 'Billing Analysis',
                'title'          => 'Concession & Freeship Register',
                'subtitle'       => 'Itemized scholarship, freeship, and category discount allocations evaluated against billing records.',
                'icon'           => 'fas fa-hand-holding-usd',
                'icon_color'     => 'info',
                'legacy_tabs'    => ['concessions', 'concession'],
                'service'        => 'getConcessionReport',
                'view'           => 'concessions',
                'permission'     => 'finance',
                'exports'        => ['csv'],
            ],
            'student-ledger' => [
                'slug'           => 'student-ledger',
                'category'       => 'advanced',
                'category_label' => 'Advanced Reports',
                'title'          => 'Fee Audit & Receivable Aging',
                'subtitle'       => 'Audit captured student payments against accounting vouchers and review aged receivables.',
                'icon'           => 'fas fa-book-open',
                'icon_color'     => 'success',
                'legacy_tabs'    => ['ledger'],
                'service'        => 'getPaymentReport',
                'view'           => 'ledger',
                'permission'     => 'finance',
                'exports'        => ['pdf', 'csv'],
            ],
            'admit-card-clearance' => [
                'slug'           => 'admit-card-clearance',
                'category'       => 'advanced',
                'category_label' => 'Advanced Reports',
                'title'          => 'Admit Card Clearance Audit',
                'subtitle'       => 'Exam clearance compliance evaluated against configured fee policy rules and item balances.',
                'icon'           => 'fas fa-user-shield',
                'icon_color'     => 'danger',
                'legacy_tabs'    => ['clearance'],
                'service'        => 'getAdmitCardClearanceReport',
                'view'           => 'clearance',
                'permission'     => 'finance',
                'exports'        => ['csv'],
            ],
        ];
    }

    /**
     * Resolve incoming report slug or legacy tab key into a canonical catalog slug.
     * Returns null if no specific report is requested (i.e. default to Directory).
     */
    public static function resolveReportSlug(?string $slug = null, ?string $legacyTab = null): ?string
    {
        $catalog = self::getReportCatalog();

        $retiredAliases = [
            'overview'           => 'student-fee-position',
            'rollup'             => 'student-fee-position',
            'other-fees'         => 'fee-heads',
            'other_fees'         => 'fee-heads',
            'other_fee_register' => 'fee-heads',
            'reconciliation'     => 'student-ledger',
            'bank_scroll'        => 'student-ledger',
        ];

        $candidate = trim((string)($slug ?? ''));
        if (isset($retiredAliases[$candidate])) {
            return $retiredAliases[$candidate];
        }
        if ($candidate !== '' && isset($catalog[$candidate])) {
            return $candidate;
        }

        // Check if candidate matches a legacy tab or alternative hyphenated/underscored slug
        if ($candidate !== '') {
            $candidateClean = str_replace('_', '-', $candidate);
            if (isset($catalog[$candidateClean])) {
                return $candidateClean;
            }
            foreach ($catalog as $key => $meta) {
                if (in_array($candidate, $meta['legacy_tabs'], true)) {
                    return $key;
                }
            }
        }

        // Check legacy tab
        $tab = trim((string)($legacyTab ?? ''));
        if (isset($retiredAliases[$tab])) {
            return $retiredAliases[$tab];
        }
        if ($tab !== '') {
            $tabClean = str_replace('_', '-', $tab);
            if (isset($catalog[$tabClean])) {
                return $tabClean;
            }
            foreach ($catalog as $key => $meta) {
                if (in_array($tab, $meta['legacy_tabs'], true)) {
                    return $key;
                }
            }
        }

        return null;
    }


    /**
     * Generate financial payment report overview with flexible signature (static & instance support)
     *
     * @param mysqli|int $connOrInst
     * @param int|string $instOrStart
     * @param int|string|null $sessionOrEnd
     * @param string $filter_preset
     * @param string $custom_start
     * @param string $custom_end
     * @param DateTimeZone|null $inst_tz
     * @param string|null $boardLabel
     * @return array
     */
    /**
     * Resolves date range [startDate, endDate] from preset and custom inputs.
     */
    public static function resolveDateRange(string $filterPreset = 'this_month', string $customStart = '', string $customEnd = ''): array {
        $today = date('Y-m-d');
        if ($filterPreset === 'today') {
            return [$today, $today];
        }
        if ($filterPreset === 'this_week') {
            return [
                date('Y-m-d', strtotime('monday this week')),
                date('Y-m-d', strtotime('sunday this week')),
            ];
        }
        if ($filterPreset === 'this_year') {
            return [date('Y-01-01'), date('Y-12-31')];
        }
        if ($filterPreset === 'custom' && !empty($customStart) && !empty($customEnd)) {
            return [$customStart, $customEnd];
        }
        return [date('Y-m-01'), date('Y-m-t')];
    }

    /** Active tenant-scoped bank reconciliation summary for the selected period. */
    public static function getBankReconciliationReport(mysqli $conn, int $institutionId, string $startDate, string $endDate): array {
        $report = [
            'is_retired'             => false,
            'status_message'         => 'Bank statement reconciliation is active. Uploads are staged for review before eligible rows are posted.',
            'total_batches'          => 0,
            'total_rows'             => 0,
            'matched_rows'           => 0,
            'posted_rows'            => 0,
            'partial_rows'           => 0,
            'duplicate_rows'         => 0,
            'unmatched_rows'         => 0,
            'invalid_rows'           => 0,
            'exception_rows'         => 0,
            'resolved_rows'          => 0,
            'credited_rows'          => 0,
            'refunded_rows'          => 0,
            'rejected_rows'          => 0,
            'pending_rows'           => 0,
            'total_bank_amount'      => 0.0,
            'total_posted_amount'    => 0.0,
            'total_credited_amount'  => 0.0,
            'total_refunded_amount'  => 0.0,
            'difference_amount'      => 0.0,
            'is_truncated'           => false,
            'rows'                   => [],
        ];

        $summary = $conn->prepare("SELECT COUNT(*) total_rows,COUNT(DISTINCT r.batch_id) total_batches,
                    SUM(r.match_status='matched') matched_rows,SUM(r.match_status='posted') posted_rows,
                    SUM(r.match_status='partial') partial_rows,SUM(r.match_status='duplicate') duplicate_rows,
                    SUM(r.match_status='unmatched') unmatched_rows,SUM(r.match_status='invalid') invalid_rows,
                    SUM(r.match_status IN ('duplicate','unmatched','invalid')) exception_rows,
                    SUM(r.match_status='resolved') resolved_rows,
                    SUM(sp.status='credited') credited_rows,SUM(sp.status='refunded' OR r.reversed_by IS NOT NULL) refunded_rows,
                    SUM(sp.status='rejected') rejected_rows,
                    SUM(r.posted_payment_id IS NULL AND r.match_status<>'resolved') pending_rows,
                    COALESCE(SUM(CASE WHEN r.match_status<>'duplicate' AND COALESCE(sp.status,'')<>'rejected' THEN r.paid_amount ELSE 0 END),0) total_bank_amount,
                    COALESCE(SUM(CASE WHEN r.reversed_by IS NOT NULL THEN 0 WHEN COALESCE(a.allocation_count,0)>0 THEN a.payment_amount WHEN p.status='captured' THEN p.amount ELSE 0 END),0) total_posted_amount,
                    COALESCE(SUM(CASE WHEN COALESCE(a.allocation_count,0)>0 THEN a.credit_amount WHEN sp.status='credited' THEN sp.amount ELSE 0 END),0) total_credited_amount,
                    COALESCE(SUM(CASE WHEN r.reversed_by IS NOT NULL THEN r.paid_amount WHEN COALESCE(a.allocation_count,0)>0 THEN a.refund_amount WHEN sp.status='refunded' THEN sp.amount ELSE 0 END),0) total_refunded_amount
                FROM fee_bank_scroll_rows r
                JOIN fee_bank_scroll_batches b ON b.id=r.batch_id AND b.institution_id=r.institution_id
                LEFT JOIN fee_payments p ON p.id=r.posted_payment_id AND p.institution_id=r.institution_id
                LEFT JOIN fee_payment_suspense sp ON sp.bank_scroll_row_id=r.id AND sp.institution_id=r.institution_id
                LEFT JOIN (SELECT institution_id,bank_scroll_row_id,COUNT(*) allocation_count,
                                  SUM(CASE WHEN allocation_type='payment' THEN amount ELSE 0 END) payment_amount,
                                  SUM(CASE WHEN allocation_type='student_credit' THEN amount ELSE 0 END) credit_amount,
                                  SUM(CASE WHEN allocation_type='refund' THEN amount ELSE 0 END) refund_amount
                           FROM fee_bank_scroll_allocations GROUP BY institution_id,bank_scroll_row_id) a
                  ON a.bank_scroll_row_id=r.id AND a.institution_id=r.institution_id
                WHERE r.institution_id=?
                  AND COALESCE(r.paid_date,b.statement_date,DATE(r.created_at)) BETWEEN ? AND ?");
        if (!$summary) throw new RuntimeException('Unable to prepare the bank reconciliation summary.');
        $summary->bind_param('iss', $institutionId, $startDate, $endDate);
        if (!$summary->execute()) throw new RuntimeException('Unable to load the bank reconciliation summary.');
        $totals = $summary->get_result()->fetch_assoc() ?: [];
        $summary->close();
        foreach (['total_batches','total_rows','matched_rows','posted_rows','partial_rows','duplicate_rows','unmatched_rows','invalid_rows','exception_rows','resolved_rows','credited_rows','refunded_rows','rejected_rows','pending_rows'] as $key) {
            $report[$key] = (int)($totals[$key] ?? 0);
        }
        foreach (['total_bank_amount','total_posted_amount','total_credited_amount','total_refunded_amount'] as $key) {
            $report[$key] = round((float)($totals[$key] ?? 0), 2);
        }
        $report['difference_amount'] = round($report['total_bank_amount'] - $report['total_posted_amount'] - $report['total_credited_amount'] - $report['total_refunded_amount'], 2);

        $stmt = $conn->prepare("SELECT r.*, b.original_filename, b.statement_date,
                    i.title AS invoice_title, s.name AS student_name, s.roll_no AS student_roll_no,
                    sp.status AS suspense_status,sp.resolution_type,sp.resolution_reference,
                    CASE WHEN r.reversed_by IS NOT NULL THEN 0 WHEN COALESCE(a.allocation_count,0)>0 THEN a.payment_amount WHEN p.status = 'captured' THEN p.amount ELSE 0 END AS posted_amount,
                    CASE WHEN COALESCE(a.allocation_count,0)>0 THEN a.credit_amount WHEN sp.status='credited' THEN sp.amount ELSE 0 END AS credited_amount,
                    CASE WHEN r.reversed_by IS NOT NULL THEN 'reversed' WHEN r.match_status='resolved' THEN COALESCE(sp.status,'resolved')
                         WHEN r.posted_payment_id IS NULL THEN 'pending'
                         WHEN p.status = 'captured' THEN 'posted' ELSE 'exception' END AS posting_status,
                    r.created_at AS row_created_at
                FROM fee_bank_scroll_rows r
                JOIN fee_bank_scroll_batches b ON b.id = r.batch_id AND b.institution_id = r.institution_id
                LEFT JOIN fee_invoices i ON i.id = r.matched_invoice_id AND i.institution_id = r.institution_id
                LEFT JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
                LEFT JOIN fee_payments p ON p.id = r.posted_payment_id AND p.institution_id = r.institution_id
                LEFT JOIN fee_payment_suspense sp ON sp.bank_scroll_row_id=r.id AND sp.institution_id=r.institution_id
                LEFT JOIN (SELECT institution_id,bank_scroll_row_id,COUNT(*) allocation_count,
                                  SUM(CASE WHEN allocation_type='payment' THEN amount ELSE 0 END) payment_amount,
                                  SUM(CASE WHEN allocation_type='student_credit' THEN amount ELSE 0 END) credit_amount
                           FROM fee_bank_scroll_allocations GROUP BY institution_id,bank_scroll_row_id) a
                  ON a.bank_scroll_row_id=r.id AND a.institution_id=r.institution_id
                WHERE r.institution_id = ?
                  AND COALESCE(r.paid_date, b.statement_date, DATE(r.created_at)) BETWEEN ? AND ?
                ORDER BY r.id DESC LIMIT 1000");
        if (!$stmt) throw new RuntimeException('Unable to prepare the bank reconciliation report.');
        $stmt->bind_param('iss', $institutionId, $startDate, $endDate);
        if (!$stmt->execute()) throw new RuntimeException('Unable to load the bank reconciliation report.');
        $report['rows'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($report['rows'] as &$row) {
            $row['paid_amount'] = (float)($row['paid_amount'] ?? 0);
            $row['posted_amount'] = (float)($row['posted_amount'] ?? 0);
            $row['credited_amount'] = (float)($row['credited_amount'] ?? 0);
        }
        unset($row);
        $report['is_truncated'] = $report['total_rows'] > count($report['rows']);
        return $report;
    }

    /**
     * Dedicated Student Ledger & General Ledger Analytics report.
     */
    public static function getLedgerAnalyticsReport(
        mysqli $conn,
        int $institutionId,
        ?int $activeSessionId = null,
        string $filterPreset = 'this_month',
        string $customStart = '',
        string $customEnd = ''
    ): array {
        [$startDate, $endDate] = self::resolveDateRange($filterPreset, $customStart, $customEnd);

        $daybookService = new DaybookService($conn, $institutionId);
        $daybookService->ensureDefaultVoucherTypes();

        // Keep the complete analytics payload for export/API compatibility. The
        // report UI exposes only fee audit and aging; authoritative accounting
        // mirrors remain available from Accounting Daybook.
        $trialBalance = $daybookService->getTrialBalance($startDate, $endDate);
        $cashBook = $daybookService->getCashBook($startDate, $endDate);
        $bankBook = $daybookService->getBankBook($startDate, $endDate);
        $voucherSummary = $daybookService->getVoucherSummary($startDate, $endDate);
        $feeRecon = $daybookService->getFeeCollectionReconciliation($startDate, $endDate, $activeSessionId);
        $receivableAging = self::getReceivableAgingReport($conn, $institutionId, $activeSessionId);

        return [
            'start_date'        => $startDate,
            'end_date'          => $endDate,
            'filter_preset'     => $filterPreset,
            'ledger_analytics'  => [
                'trial_balance'      => $trialBalance,
                'cash_book'          => $cashBook,
                'bank_book'          => $bankBook,
                'voucher_summary'    => $voucherSummary,
                'fee_reconciliation' => $feeRecon,
                'receivable_aging'   => $receivableAging,
            ],
        ];
    }
    public static function getPaymentReport($connOrInst, $instOrStart = '', $sessionOrEnd = '', string $filter_preset = 'this_month', string $custom_start = '', string $custom_end = '', ?DateTimeZone $inst_tz = null, ?string $boardLabel = null, bool $includeLedgerAnalytics = true): array
    {
        if ($connOrInst instanceof mysqli) {
            $conn = $connOrInst;
            $institutionId = (int)$instOrStart;
            $active_session_id = ($sessionOrEnd !== null && $sessionOrEnd !== '' && (int)$sessionOrEnd > 0) ? (int)$sessionOrEnd : null;
        } else {
            global $conn;
            $institutionId = (int)$connOrInst;
            $custom_start = (string)$instOrStart;
            $custom_end = (string)$sessionOrEnd;
            $filter_preset = 'custom';
            $active_session_id = null;
        }

        // Resolve board label for customer-facing fee head labels if not provided
        if ($boardLabel === null && $conn instanceof mysqli && $institutionId > 0 && class_exists('ExamPolicyService')) {
            $boardLabel = ExamPolicyService::resolveBoardLabel($conn, $institutionId);
        }
        $resolvedBoardLabel = trim((string)($boardLabel ?? 'Board'));
        if ($resolvedBoardLabel === '') {
            $resolvedBoardLabel = 'Board';
        }

        // Calculate start_date and end_date from preset if not already resolved
        [$startDate, $endDate] = self::resolveDateRange($filter_preset, $custom_start, $custom_end);
        $startTs = $startDate . ' 00:00:00';
        $endTs   = $endDate . ' 23:59:59';

        $result = [
            'summary' => [
                'total_billed'      => 0.0,
                'total_collected'   => 0.0,
                'total_refunded'    => 0.0,
                'total_discount'    => 0.0,
                'total_pending'     => 0.0,
                'total_outstanding' => 0.0,
                'collection_rate'   => 0.0,
            ],
            'total_billed'      => 0.0,
            'total_collected'   => 0.0,
            'total_refunded'    => 0.0,
            'total_discount'    => 0.0,
            'total_pending'     => 0.0,
            'total_outstanding' => 0.0,
            'collection_rate'   => 0.0,
            'payments'          => [],
            'defaulters'        => [],
            'payment_methods'   => [],
            'invoice_titles'    => [],
            'fee_heads_summary' => [
                'total_categories'   => 0,
                'total_invoices'     => 0,
                'total_billed'       => 0.0,
                'total_discount'     => 0.0,
                'net_billed'         => 0.0,
                'total_paid'         => 0.0,
                'total_balance'      => 0.0,
                'collection_rate'    => 0.0,
                'tuition_billed'     => 0.0,
                'other_billed'       => 0.0,
                'sbte_billed'        => 0.0,
                'is_line_itemized'   => false,
            ],
            'bank_reconciliation' => [
                'is_retired'             => false,
                'status_message'         => 'Bank statement reconciliation is active. Uploads are staged for review before eligible rows are posted.',
                'total_batches'          => 0,
                'total_rows'             => 0,
                'matched_rows'           => 0,
                'posted_rows'            => 0,
                'partial_rows'           => 0,
                'duplicate_rows'         => 0,
                'unmatched_rows'         => 0,
                'invalid_rows'           => 0,
                'exception_rows'         => 0,
                'total_bank_amount'      => 0.0,
                'total_posted_amount'    => 0.0,
                'difference_amount'      => 0.0,
                'rows'                   => [],
            ],
            'ledger_analytics' => [
                'trial_balance'      => ['accounts' => [], 'total_debit' => 0.0, 'total_credit' => 0.0, 'is_balanced' => true, 'difference' => 0.0],
                'cash_book'          => ['entries' => [], 'opening_balance' => 0.0, 'total_receipts' => 0.0, 'total_payments' => 0.0, 'closing_balance' => 0.0, 'transaction_count' => 0],
                'bank_book'          => ['entries' => [], 'opening_balance' => 0.0, 'total_receipts' => 0.0, 'total_payments' => 0.0, 'closing_balance' => 0.0, 'transaction_count' => 0],
                'voucher_summary'    => ['types' => [], 'total_vouchers' => 0, 'total_debit' => 0.0, 'total_credit' => 0.0],
                'fee_reconciliation' => ['rows' => [], 'total_payments_count' => 0, 'total_payments_amount' => 0.0, 'reconciled_count' => 0, 'reconciled_amount' => 0.0, 'missing_count' => 0, 'reconciliation_rate' => 100.0],
                'receivable_aging'   => ['buckets' => [], 'total_receivables' => 0.0, 'total_invoices' => 0, 'invoices' => []],
            ],
            'active_preset'     => $filter_preset,
            'filter'            => $filter_preset,
            'start_date'        => $startDate,
            'end_date'          => $endDate,
            'display_range'     => formatDisplayDate($startDate) . ' – ' . formatDisplayDate($endDate),
            'session_id'        => $active_session_id,
            'board_label'       => $resolvedBoardLabel,
        ];

        if (!$startDate || !$endDate || !$conn) {
            return $result;
        }

        $admissionFormCollections = self::getAdmissionFormCollections(
            $conn,
            $institutionId,
            $active_session_id,
            $startDate,
            $endDate
        );
        $admissionFormCollected = array_sum(array_column($admissionFormCollections, 'amount'));

        // 1. Total collected payments (strictly filtered by payment date in period)
        $collSql = "
            SELECT SUM(p.amount) AS total_amount
            FROM fee_payments p
            LEFT JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id
            LEFT JOIN students s ON s.id = i.student_id AND s.institution_id = p.institution_id
            WHERE p.institution_id = ?
              AND p.status = 'captured'
              AND p.payment_date BETWEEN ? AND ?
              AND NOT EXISTS (
                  SELECT 1 FROM student_fee_credit_applications sca
                  JOIN fee_collection_reconciliations fcr ON fcr.institution_id=sca.institution_id AND fcr.student_credit_id=sca.credit_id AND fcr.status='active'
                  WHERE sca.institution_id=p.institution_id AND sca.fee_payment_id=p.id AND sca.reversed_at IS NULL
              )
              AND NOT EXISTS (
                  SELECT 1 FROM fee_collection_reconciliation_payments fcrp
                  WHERE fcrp.institution_id=p.institution_id AND fcrp.fee_payment_id=p.id AND fcrp.released_at IS NULL
              )
        ";
        $collParams = [$institutionId, $startDate, $endDate];
        $collTypes = "iss";
        if ($active_session_id !== null && (int)$active_session_id > 0) {
            $collSql .= " AND COALESCE(p.session_id, i.session_id, s.session_id) = ?";
            $collParams[] = (int)$active_session_id;
            $collTypes .= "i";
        }
        $stmt = $conn->prepare($collSql);
        if (!$stmt) throw new RuntimeException('Unable to prepare collected-payment totals.');
        $stmt->bind_param($collTypes, ...$collParams);
        if (!$stmt->execute()) throw new RuntimeException('Unable to load collected-payment totals.');
        $row = $stmt->get_result()->fetch_assoc();
        $grossCollected = (float)($row['total_amount'] ?? 0) + $admissionFormCollected;
        $stmt->close();
        $correctedSql = "SELECT COALESCE(SUM(l.amount),0) total_amount
            FROM fee_collection_reconciliation_lines l
            JOIN fee_collection_reconciliations r ON r.id=l.reconciliation_id AND r.institution_id=l.institution_id AND r.status='active'
            WHERE l.institution_id=? AND l.received_date BETWEEN ? AND ?";
        $correctedParams = [$institutionId,$startDate,$endDate];
        $correctedTypes = 'iss';
        if ($active_session_id !== null && (int)$active_session_id > 0) {
            $correctedSql .= ' AND r.session_id=?';
            $correctedParams[] = (int)$active_session_id;
            $correctedTypes .= 'i';
        }
        $correctedStmt = $conn->prepare($correctedSql);
        if (!$correctedStmt) throw new RuntimeException('Unable to prepare corrected collection totals.');
        $correctedStmt->bind_param($correctedTypes, ...$correctedParams);
        if (!$correctedStmt->execute()) throw new RuntimeException('Unable to load corrected collection totals.');
        $grossCollected += (float)($correctedStmt->get_result()->fetch_assoc()['total_amount'] ?? 0);
        $correctedStmt->close();

        $refundSql = "SELECT COALESCE(SUM(r.amount),0) AS total_refunded
            FROM student_admission_refunds r
            JOIN student_admissions a ON a.id=r.admission_id AND a.institution_id=r.institution_id
            WHERE r.institution_id=? AND r.refund_date BETWEEN ? AND ?";
        $refundParams = [$institutionId, $startDate, $endDate];
        $refundTypes = 'iss';
        if ($active_session_id !== null && (int)$active_session_id > 0) {
            $refundSql .= ' AND a.academic_session_id=?';
            $refundParams[] = (int)$active_session_id;
            $refundTypes .= 'i';
        }
        $refundStmt = $conn->prepare($refundSql);
        if (!$refundStmt) throw new RuntimeException('Unable to prepare refund totals.');
        $refundStmt->bind_param($refundTypes, ...$refundParams);
        if (!$refundStmt->execute()) throw new RuntimeException('Unable to load refund totals.');
        $refunded = (float)($refundStmt->get_result()->fetch_assoc()['total_refunded'] ?? 0);
        $refundStmt->close();
        $collected = round($grossCollected - $refunded, 2);
        $result['total_collected'] = $collected;
        $result['total_refunded'] = $refunded;
        $result['summary']['total_collected'] = $collected;
        $result['summary']['total_refunded'] = $refunded;

        // 2. Total billed in period (invoices created in period)
        $billedSql = "
            SELECT SUM(total_amount) AS total_billed
            FROM fee_invoices
            WHERE institution_id = ?
              AND created_at >= ? AND created_at <= ?
              AND status NOT IN ('cancelled', 'exempted')
        ";
        $billedParams = [$institutionId, $startTs, $endTs];
        $billedTypes = "iss";
        if ($active_session_id !== null) {
            $billedSql .= " AND session_id = ?";
            $billedParams[] = $active_session_id;
            $billedTypes .= "i";
        }
        $stmt = $conn->prepare($billedSql);
        if (!$stmt) throw new RuntimeException('Unable to prepare billed totals.');
        $stmt->bind_param($billedTypes, ...$billedParams);
        if (!$stmt->execute()) throw new RuntimeException('Unable to load billed totals.');
        $row = $stmt->get_result()->fetch_assoc();
        $billed = (float)($row['total_billed'] ?? 0);
        $result['total_billed'] = $billed;
        $result['summary']['total_billed'] = $billed;
        $stmt->close();

        // 3. Total discounts granted in period
        $discSql = "
            SELECT SUM(discount_amount) AS total_disc
            FROM fee_invoices
            WHERE institution_id = ?
              AND created_at >= ? AND created_at <= ?
              AND status NOT IN ('cancelled', 'exempted')
        ";
        $discParams = [$institutionId, $startTs, $endTs];
        $discTypes = "iss";
        if ($active_session_id !== null) {
            $discSql .= " AND session_id = ?";
            $discParams[] = $active_session_id;
            $discTypes .= "i";
        }
        $stmt = $conn->prepare($discSql);
        if (!$stmt) throw new RuntimeException('Unable to prepare discount totals.');
        $stmt->bind_param($discTypes, ...$discParams);
        if (!$stmt->execute()) throw new RuntimeException('Unable to load discount totals.');
        $row = $stmt->get_result()->fetch_assoc();
        $discount = (float)($row['total_disc'] ?? 0);
        $result['total_discount'] = $discount;
        $result['summary']['total_discount'] = $discount;
        $stmt->close();

        // 4. Total outstanding / pending balance (all active unpaid/partial/overdue invoices, NOT limited by created_at)
        $outSql = "
            SELECT SUM(GREATEST(0, total_amount - paid_amount)) AS total_pending
            FROM fee_invoices
            WHERE institution_id = ?
              AND status IN ('unpaid', 'partial', 'overdue')
        ";
        $outParams = [$institutionId];
        $outTypes = "i";
        if ($active_session_id !== null) {
            $outSql .= " AND session_id = ?";
            $outParams[] = $active_session_id;
            $outTypes .= "i";
        }
        $stmt = $conn->prepare($outSql);
        if (!$stmt) throw new RuntimeException('Unable to prepare outstanding totals.');
        $stmt->bind_param($outTypes, ...$outParams);
        if (!$stmt->execute()) throw new RuntimeException('Unable to load outstanding totals.');
        $row = $stmt->get_result()->fetch_assoc();
        $pending = (float)($row['total_pending'] ?? 0);
        $result['total_pending'] = $pending;
        $result['total_outstanding'] = $pending;
        $result['summary']['total_pending'] = $pending;
        $result['summary']['total_outstanding'] = $pending;
        $stmt->close();

        // total_amount is the canonical net receivable; discount is disclosure only.
        $netBilled = max(0.0, $result['total_billed']);
        if ($netBilled > 0.0) {
            $rate = round(($result['total_collected'] / $netBilled) * 100, 1);
        } elseif ($result['total_billed'] > 0.0) {
            $rate = round(($result['total_collected'] / $result['total_billed']) * 100, 1);
        } elseif (($result['total_collected'] + $result['total_outstanding']) > 0.0) {
            $rate = round(($result['total_collected'] / ($result['total_collected'] + $result['total_outstanding'])) * 100, 1);
        } else {
            $rate = 0.0;
        }
        $result['collection_rate'] = $rate;
        $result['summary']['collection_rate'] = $rate;

        // 6. Payment method breakdown for period
        $payMethodSql = "
            SELECT
                COALESCE(NULLIF(TRIM(payment_method), ''), 'Unspecified') AS method,
                COUNT(*) AS transaction_count,
                SUM(amount) AS total_amount
            FROM fee_payments p
            LEFT JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id
            LEFT JOIN students s ON s.id = i.student_id AND s.institution_id = p.institution_id
            WHERE p.institution_id = ?
              AND p.status = 'captured'
              AND p.payment_date BETWEEN ? AND ?
              AND NOT EXISTS (
                  SELECT 1 FROM student_fee_credit_applications sca
                  JOIN fee_collection_reconciliations fcr ON fcr.institution_id=sca.institution_id AND fcr.student_credit_id=sca.credit_id AND fcr.status='active'
                  WHERE sca.institution_id=p.institution_id AND sca.fee_payment_id=p.id AND sca.reversed_at IS NULL
              )
              AND NOT EXISTS (
                  SELECT 1 FROM fee_collection_reconciliation_payments fcrp
                  WHERE fcrp.institution_id=p.institution_id AND fcrp.fee_payment_id=p.id AND fcrp.released_at IS NULL
              )
        ";
        $pmParams = [$institutionId, $startDate, $endDate];
        $pmTypes = "iss";
        if ($active_session_id !== null) {
            $payMethodSql .= " AND COALESCE(p.session_id, i.session_id, s.session_id) = ?";
            $pmParams[] = $active_session_id;
            $pmTypes .= "i";
        }
        $payMethodSql .= " GROUP BY method ORDER BY total_amount DESC";
        $stmt = $conn->prepare($payMethodSql);
        if (!$stmt) throw new RuntimeException('Unable to prepare payment-method totals.');
        $stmt->bind_param($pmTypes, ...$pmParams);
        if (!$stmt->execute()) throw new RuntimeException('Unable to load payment-method totals.');
        $res = $stmt->get_result();
        $methodTotals = [];
        while ($row = $res->fetch_assoc()) {
            $mTotal = (float)($row['total_amount'] ?? 0);
            $methodTotals[(string)$row['method']] = [
                'amount' => $mTotal,
                'count' => (int)($row['transaction_count'] ?? 0),
            ];
        }
        $stmt->close();
        $correctedMethodSql = "SELECT COUNT(*) transaction_count,COALESCE(SUM(l.amount),0) total_amount
            FROM fee_collection_reconciliation_lines l
            JOIN fee_collection_reconciliations r ON r.id=l.reconciliation_id AND r.institution_id=l.institution_id AND r.status='active'
            WHERE l.institution_id=? AND l.received_date BETWEEN ? AND ?";
        $correctedMethodParams = [$institutionId,$startDate,$endDate];
        $correctedMethodTypes = 'iss';
        if ($active_session_id !== null && (int)$active_session_id > 0) {
            $correctedMethodSql .= ' AND r.session_id=?';
            $correctedMethodParams[] = (int)$active_session_id;
            $correctedMethodTypes .= 'i';
        }
        $correctedMethodStmt = $conn->prepare($correctedMethodSql);
        if (!$correctedMethodStmt) throw new RuntimeException('Unable to prepare corrected collection methods.');
        $correctedMethodStmt->bind_param($correctedMethodTypes, ...$correctedMethodParams);
        if (!$correctedMethodStmt->execute()) throw new RuntimeException('Unable to load corrected collection methods.');
        $correctedMethod = $correctedMethodStmt->get_result()->fetch_assoc() ?: [];
        $correctedMethodStmt->close();
        if ((int)($correctedMethod['transaction_count'] ?? 0) > 0) {
            $methodTotals['voucher'] ??= ['amount'=>0.0,'count'=>0];
            $methodTotals['voucher']['amount'] += (float)$correctedMethod['total_amount'];
            $methodTotals['voucher']['count'] += (int)$correctedMethod['transaction_count'];
        }
        foreach ($admissionFormCollections as $formCollection) {
            $method = trim((string)$formCollection['payment_method']) ?: 'Unspecified';
            $methodTotals[$method] ??= ['amount' => 0.0, 'count' => 0];
            $methodTotals[$method]['amount'] += (float)$formCollection['amount'];
            $methodTotals[$method]['count']++;
        }
        uasort($methodTotals, static fn(array $a, array $b): int => $b['amount'] <=> $a['amount']);
        foreach ($methodTotals as $method => $methodTotal) {
            $mTotal = round((float)$methodTotal['amount'], 2);
            $count = (int)$methodTotal['count'];
            $result['payment_methods'][] = [
                'method' => $method,
                'label' => ucwords(str_replace('_', ' ', $method)),
                'transaction_count' => $count,
                'count' => $count,
                'total_amount' => $mTotal,
                'total' => $mTotal,
                'percentage' => $result['total_collected'] > 0
                    ? round(($mTotal / $result['total_collected']) * 100, 1) : 0.0,
            ];
        }
        if ($refunded > 0) {
            $result['payment_methods'][] = [
                'method' => 'refunds', 'label' => 'Refunds', 'transaction_count' => 0, 'count' => 0,
                'total_amount' => -$refunded, 'total' => -$refunded,
                'percentage' => $collected != 0.0 ? round((-$refunded / abs($collected)) * 100, 1) : 0.0,
            ];
        }

        // 7. Fee-Head / True Itemization & Invoice Title Breakdown for Period (Phase 4)
        $itemsSql = "
            SELECT
                i.id AS invoice_id,
                i.total_amount AS invoice_total,
                COALESCE(i.discount_amount, 0) AS invoice_discount,
                i.paid_amount AS invoice_paid,
                COALESCE(NULLIF(TRIM(i.title), ''), 'General Fee') AS invoice_title,
                it.id AS item_id,
                it.fee_head_title,
                it.category_type AS item_category_type,
                it.amount AS item_amount,
                COALESCE(it.discount_amount, 0) AS item_discount,
                COALESCE(it.paid_amount, 0) AS item_paid
            FROM fee_invoices i
            LEFT JOIN fee_invoice_items it ON i.id = it.invoice_id AND it.institution_id = i.institution_id
            WHERE i.institution_id = ?
              AND i.created_at >= ? AND i.created_at <= ?
              AND i.status NOT IN ('cancelled', 'exempted')
        ";
        $itemsParams = [$institutionId, $startTs, $endTs];
        $itemsTypes = "iss";
        if ($active_session_id !== null) {
            $itemsSql .= " AND i.session_id = ?";
            $itemsParams[] = $active_session_id;
            $itemsTypes .= "i";
        }
        $itemsSql .= " ORDER BY i.id ASC, it.sort_order ASC, it.id ASC";

        $stmt = $conn->prepare($itemsSql);
        if (!$stmt) throw new RuntimeException('Unable to prepare fee-head totals.');
        if ($stmt) {
            $stmt->bind_param($itemsTypes, ...$itemsParams);
            if (!$stmt->execute()) throw new RuntimeException('Unable to load fee-head totals.');
            $res = $stmt->get_result();

            // Group rows by invoice
            $invoiceMap = [];
            while ($r = $res->fetch_assoc()) {
                $invId = (int)$r['invoice_id'];
                if (!isset($invoiceMap[$invId])) {
                    $invoiceMap[$invId] = [
                        'invoice_id'       => $invId,
                        'invoice_total'    => (float)$r['invoice_total'],
                        'invoice_discount' => (float)$r['invoice_discount'],
                        'invoice_paid'     => (float)$r['invoice_paid'],
                        'invoice_title'    => $r['invoice_title'],
                        'items'            => []
                    ];
                }
                if ($r['item_id'] !== null) {
                    $invoiceMap[$invId]['items'][] = [
                        'item_id'         => (int)$r['item_id'],
                        'title'           => $r['fee_head_title'],
                        'category_type'   => $r['item_category_type'],
                        'amount'          => (float)$r['item_amount'],
                        'discount_amount' => (float)$r['item_discount'],
                        'paid_amount'     => (float)$r['item_paid'],
                    ];
                }
            }
            $stmt->close();

            $itemizedInvoiceCount = 0;
            $legacyInvoiceCount = 0;
            $headRollups = [];

            foreach ($invoiceMap as $invId => $inv) {
                $invTotal = $inv['invoice_total'];
                $invDisc = $inv['invoice_discount'];
                $invPaid = $inv['invoice_paid'];

                if (!empty($inv['items'])) {
                    $itemizedInvoiceCount++;
                    $items = $inv['items'];
                    $itemCount = count($items);
                    $sumItems = (float)array_sum(array_column($items, 'amount'));
                    $sumBasis = $sumItems > 0.001 ? $sumItems : ($invTotal > 0.001 ? $invTotal : 1.0);

                    // Check if stored item-level allocations exist (recorded via modern recordPayment)
                    $hasStoredItemAllocation = false;
                    foreach ($items as $itm) {
                        if ($itm['paid_amount'] > 0.001 || $itm['discount_amount'] > 0.001) {
                            $hasStoredItemAllocation = true;
                            break;
                        }
                    }

                    $discAllocated = 0.0;
                    $paidAllocated = 0.0;

                    foreach ($items as $idx => $itm) {
                        $isLast = ($idx === $itemCount - 1);
                        $itemBilled = (float)$itm['amount'];

                        if ($hasStoredItemAllocation) {
                            // Priority 3: Use stored item-level discounts and payments directly
                            $itemDisc = (float)$itm['discount_amount'];
                            $itemPaid = (float)$itm['paid_amount'];
                        } else {
                            // Proportional allocation fallback for itemized invoices prior to item-level ledger recording
                            $ratio = $sumBasis > 0.001 ? ($itemBilled / $sumBasis) : (1.0 / $itemCount);
                            $itemDisc = $isLast ? round(max(0.0, $invDisc - $discAllocated), 2) : round($ratio * $invDisc, 2);
                            $discAllocated += $itemDisc;

                            $itemPaid = $isLast ? round(max(0.0, $invPaid - $paidAllocated), 2) : round($ratio * $invPaid, 2);
                            $paidAllocated += $itemPaid;
                        }

                        $itemNet = round(max(0.0, $itemBilled - $itemDisc), 2);
                        $itemBalance = round(max(0.0, $itemNet - $itemPaid), 2);

                        $headTitle = trim($itm['title']);
                        if (empty($headTitle)) $headTitle = 'General Fee';
                        $catType = !empty($itm['category_type']) ? $itm['category_type'] : FeeCatalogService::classifyFeeCategory($headTitle);

                        if (!isset($headRollups[$headTitle])) {
                            $headRollups[$headTitle] = [
                                'title'          => $headTitle,
                                'category_type'  => $catType,
                                'total_billed'   => 0.0,
                                'total_discount' => 0.0,
                                'net_billed'     => 0.0,
                                'total_paid'     => 0.0,
                                'total_balance'  => 0.0,
                                'invoices'       => [],
                                'is_itemized'    => true
                            ];
                        }
                        $headRollups[$headTitle]['total_billed'] += $itemBilled;
                        $headRollups[$headTitle]['total_discount'] += $itemDisc;
                        $headRollups[$headTitle]['net_billed'] += $itemNet;
                        $headRollups[$headTitle]['total_paid'] += $itemPaid;
                        $headRollups[$headTitle]['total_balance'] += $itemBalance;
                        $headRollups[$headTitle]['invoices'][$invId] = true;
                    }
                } else {
                    $legacyInvoiceCount++;
                    $headTitle = trim($inv['invoice_title']);
                    if (empty($headTitle)) $headTitle = 'General Fee';
                    $catType = FeeCatalogService::classifyFeeCategory($headTitle);

                    $itemBilled = $invTotal + $invDisc;
                    $itemDisc = $invDisc;
                    $itemNet = round(max(0.0, $itemBilled - $itemDisc), 2);
                    $itemPaid = $invPaid;
                    $itemBalance = round(max(0.0, $itemNet - $itemPaid), 2);

                    if (!isset($headRollups[$headTitle])) {
                        $headRollups[$headTitle] = [
                            'title'          => $headTitle,
                            'category_type'  => $catType,
                            'total_billed'   => 0.0,
                            'total_discount' => 0.0,
                            'net_billed'     => 0.0,
                            'total_paid'     => 0.0,
                            'total_balance'  => 0.0,
                            'invoices'       => [],
                            'is_itemized'    => false
                        ];
                    }
                    $headRollups[$headTitle]['total_billed'] += $itemBilled;
                    $headRollups[$headTitle]['total_discount'] += $itemDisc;
                    $headRollups[$headTitle]['net_billed'] += $itemNet;
                    $headRollups[$headTitle]['total_paid'] += $itemPaid;
                    $headRollups[$headTitle]['total_balance'] += $itemBalance;
                    $headRollups[$headTitle]['invoices'][$invId] = true;
                }
            }

            // Determine itemization basis flag
            if ($itemizedInvoiceCount > 0 && $legacyInvoiceCount === 0) {
                $isLineItemized = true;
                $itemizationBasis = 'line_itemized';
            } elseif ($itemizedInvoiceCount > 0 && $legacyInvoiceCount > 0) {
                $isLineItemized = 'mixed';
                $itemizationBasis = 'mixed';
            } else {
                $isLineItemized = false;
                $itemizationBasis = 'invoice_title';
            }

            $feeHeadsSummary = [
                'total_categories'   => 0,
                'total_invoices'     => count($invoiceMap),
                'total_billed'       => 0.0,
                'total_discount'     => 0.0,
                'net_billed'         => 0.0,
                'total_paid'         => 0.0,
                'total_balance'      => 0.0,
                'collection_rate'    => 0.0,
                'tuition_billed'     => 0.0,
                'other_billed'       => 0.0,
                'sbte_billed'        => 0.0,
                'is_line_itemized'   => $isLineItemized,
                'itemization_basis'  => $itemizationBasis,
            ];

            // Sort heads by total_billed DESC
            uasort($headRollups, function($a, $b) {
                if (abs($b['total_billed'] - $a['total_billed']) < 0.001) return 0;
                return ($b['total_billed'] > $a['total_billed']) ? 1 : -1;
            });

            foreach ($headRollups as $hTitle => $h) {
                $billed = round($h['total_billed'], 2);
                $discount = round($h['total_discount'], 2);
                $netBilledHead = round($h['net_billed'], 2);
                $paid = round($h['total_paid'], 2);
                $balance = round($h['total_balance'], 2);
                $invCount = count($h['invoices']);
                $collRate = $netBilledHead > 0.001 ? round(min(100.0, ($paid / $netBilledHead) * 100), 1) : 0.0;

                $catType = $h['category_type'];
                $meta = FeeCatalogService::getCategoryMeta($catType, $resolvedBoardLabel);

                if ($catType === 'sbte_board') {
                    $feeHeadsSummary['sbte_billed'] += $billed;
                } elseif ($catType === 'other_auxiliary') {
                    $feeHeadsSummary['other_billed'] += $billed;
                } else {
                    $feeHeadsSummary['tuition_billed'] += $billed;
                }

                $row = [
                    'title'            => $hTitle,
                    'invoice_title'    => $hTitle,
                    'count'            => $invCount,
                    'invoice_count'    => $invCount,
                    'total_billed'     => $billed,
                    'total_paid'       => $paid,
                    'total_discount'   => $discount,
                    'net_billed'       => $netBilledHead,
                    'balance'          => $balance,
                    'total_balance'    => $balance,
                    'collection_rate'  => $collRate,
                    'category_type'    => $catType,
                    'category_label'   => $meta['label'],
                    'category_icon'    => $meta['icon'],
                    'category_color'   => $meta['color'],
                    'is_itemized'      => $h['is_itemized']
                ];

                $feeHeadsSummary['total_categories']++;
                $feeHeadsSummary['total_billed'] += $billed;
                $feeHeadsSummary['total_discount'] += $discount;
                $feeHeadsSummary['net_billed'] += $netBilledHead;
                $feeHeadsSummary['total_paid'] += $paid;
                $feeHeadsSummary['total_balance'] += $balance;

                $result['invoice_titles'][] = $row;
            }

            $feeHeadsSummary['total_billed'] = round($feeHeadsSummary['total_billed'], 2);
            $feeHeadsSummary['total_discount'] = round($feeHeadsSummary['total_discount'], 2);
            $feeHeadsSummary['net_billed'] = round($feeHeadsSummary['net_billed'], 2);
            $feeHeadsSummary['total_paid'] = round($feeHeadsSummary['total_paid'], 2);
            $feeHeadsSummary['total_balance'] = round($feeHeadsSummary['total_balance'], 2);
            $feeHeadsSummary['tuition_billed'] = round($feeHeadsSummary['tuition_billed'], 2);
            $feeHeadsSummary['other_billed'] = round($feeHeadsSummary['other_billed'], 2);
            $feeHeadsSummary['sbte_billed'] = round($feeHeadsSummary['sbte_billed'], 2);

            if ($feeHeadsSummary['net_billed'] > 0.001) {
                $feeHeadsSummary['collection_rate'] = round(min(100.0, ($feeHeadsSummary['total_paid'] / $feeHeadsSummary['net_billed']) * 100), 1);
            } else {
                $feeHeadsSummary['collection_rate'] = 0.0;
            }

            $result['fee_heads_summary'] = $feeHeadsSummary;
        }

        // 8. Detailed payment collection list for period
        $payListSql = "
            SELECT
                p.id            AS receipt_id,
                p.amount,
                COALESCE(p.payment_date, DATE(p.created_at)) AS payment_date,
                p.created_at    AS recorded_at,
                p.payment_method,
                p.transaction_ref,
                p.notes AS payment_notes,
                i.title         AS invoice_title,
                i.consumer_number,
                s.name          AS student_name,
                s.roll_no,
                s.class_name,
                sess.name       AS session_name,
                CONCAT('#', p.id) AS receipt_code,
                'student_fee' AS receipt_type,
                'Student Fee' AS payment_source,
                '' AS token
            FROM fee_payments p
            JOIN  fee_invoices     i    ON p.invoice_id  = i.id AND i.institution_id = p.institution_id
            JOIN  students         s    ON i.student_id  = s.id AND s.institution_id = p.institution_id
            LEFT JOIN academic_sessions sess ON p.session_id = sess.id AND sess.institution_id = p.institution_id
            WHERE p.institution_id = ?
              AND p.status = 'captured'
              AND p.payment_date BETWEEN ? AND ?
              AND NOT EXISTS (
                  SELECT 1 FROM student_fee_credit_applications sca
                  JOIN fee_collection_reconciliations fcr ON fcr.institution_id=sca.institution_id AND fcr.student_credit_id=sca.credit_id AND fcr.status='active'
                  WHERE sca.institution_id=p.institution_id AND sca.fee_payment_id=p.id AND sca.reversed_at IS NULL
              )
              AND NOT EXISTS (
                  SELECT 1 FROM fee_collection_reconciliation_payments fcrp
                  WHERE fcrp.institution_id=p.institution_id AND fcrp.fee_payment_id=p.id AND fcrp.released_at IS NULL
              )
        ";
        $plParams = [$institutionId, $startDate, $endDate];
        $plTypes = "iss";
        if ($active_session_id !== null && (int)$active_session_id > 0) {
            $payListSql .= " AND COALESCE(p.session_id, i.session_id, s.session_id) = ?";
            $plParams[] = (int)$active_session_id;
            $plTypes .= "i";
        }
        $payListSql .= " ORDER BY p.payment_date DESC, p.id DESC";
        $stmt = $conn->prepare($payListSql);
        if (!$stmt) throw new RuntimeException('Unable to prepare payment detail.');
        $stmt->bind_param($plTypes, ...$plParams);
        if (!$stmt->execute()) throw new RuntimeException('Unable to load payment detail.');
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $row['amount'] = (float)$row['amount'];
            $result['payments'][] = $row;
        }
        $stmt->close();
        $correctedListSql = "SELECT l.id receipt_id,l.amount,l.received_date payment_date,l.created_at recorded_at,
                'voucher' payment_method,l.reference_no transaction_ref,r.reason payment_notes,
                'Documented collection source' invoice_title,l.reference_no consumer_number,
                s.name student_name,s.roll_no,s.class_name,sess.name session_name,
                l.reference_no receipt_code,'collection_reconciliation' receipt_type,
                CASE WHEN l.source_kind='emergency_voucher' THEN 'Emergency Voucher' ELSE 'Old Local Voucher' END payment_source,
                '' token
            FROM fee_collection_reconciliation_lines l
            JOIN fee_collection_reconciliations r ON r.id=l.reconciliation_id AND r.institution_id=l.institution_id AND r.status='active'
            JOIN students s ON s.id=r.student_id AND s.institution_id=r.institution_id
            LEFT JOIN academic_sessions sess ON sess.id=r.session_id AND sess.institution_id=r.institution_id
            WHERE l.institution_id=? AND l.received_date BETWEEN ? AND ?";
        $correctedListParams = [$institutionId,$startDate,$endDate];
        $correctedListTypes = 'iss';
        if ($active_session_id !== null && (int)$active_session_id > 0) {
            $correctedListSql .= ' AND r.session_id=?';
            $correctedListParams[] = (int)$active_session_id;
            $correctedListTypes .= 'i';
        }
        $correctedListStmt = $conn->prepare($correctedListSql);
        if (!$correctedListStmt) throw new RuntimeException('Unable to prepare corrected collection detail.');
        $correctedListStmt->bind_param($correctedListTypes, ...$correctedListParams);
        if (!$correctedListStmt->execute()) throw new RuntimeException('Unable to load corrected collection detail.');
        foreach ($correctedListStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $row['amount'] = (float)$row['amount'];
            $result['payments'][] = $row;
        }
        $correctedListStmt->close();
        array_push($result['payments'], ...$admissionFormCollections);
        usort($result['payments'], static fn(array $a, array $b): int =>
            strcmp((string)($b['recorded_at'] ?? $b['payment_date']), (string)($a['recorded_at'] ?? $a['payment_date']))
        );

        // 9. Defaulters & Outstanding Register (active unpaid/partial/overdue invoices across session)
        $defSql = "
            SELECT
                i.id            AS invoice_id,
                i.consumer_number,
                COALESCE(NULLIF(i.consumer_number, ''), CONCAT('INV-', i.id)) AS challan_no,
                i.title         AS invoice_title,
                i.due_date,
                i.total_amount,
                i.paid_amount,
                COALESCE(i.discount_amount, 0) AS discount_amount,
                GREATEST(0, i.total_amount - i.paid_amount) AS balance,
                DATEDIFF(CURRENT_DATE(), i.due_date) AS days_overdue,
                i.status,
                s.id            AS student_id,
                s.name          AS student_name,
                s.roll_no,
                s.class_name,
                s.phone,
                sess.name       AS session_name
            FROM fee_invoices i
            JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
            LEFT JOIN academic_sessions sess ON i.session_id = sess.id AND sess.institution_id = i.institution_id
            WHERE i.institution_id = ?
              AND i.status IN ('unpaid', 'partial', 'overdue')
              AND (i.total_amount - i.paid_amount) > 0
        ";
        $defParams = [$institutionId];
        $defTypes = "i";
        if ($active_session_id !== null) {
            $defSql .= " AND i.session_id = ?";
            $defParams[] = $active_session_id;
            $defTypes .= "i";
        }
        $defSql .= " ORDER BY balance DESC, days_overdue DESC";
        $stmt = $conn->prepare($defSql);
        if (!$stmt) throw new RuntimeException('Unable to prepare outstanding detail.');
        $stmt->bind_param($defTypes, ...$defParams);
        if (!$stmt->execute()) throw new RuntimeException('Unable to load outstanding detail.');
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $row['balance'] = (float)$row['balance'];
            $row['total_amount'] = (float)$row['total_amount'];
            $row['paid_amount'] = (float)$row['paid_amount'];
            $row['discount_amount'] = (float)$row['discount_amount'];
            $row['days_overdue'] = (int)$row['days_overdue'];
            $row['challan_no'] = !empty($row['challan_no']) ? $row['challan_no'] : (!empty($row['consumer_number']) ? $row['consumer_number'] : ('INV-' . $row['invoice_id']));
            $result['defaulters'][] = $row;
        }
        $stmt->close();

        // 10. Bank Reconciliation & Bank Scroll Reporting (Phase 2)
        $result['bank_reconciliation'] = self::getBankReconciliationReport($conn, $institutionId, $startDate, $endDate);

        // 11. General Ledger & Daybook Analytics (Phase 5)
        if ($includeLedgerAnalytics) {
            $ledgerData = self::getLedgerAnalyticsReport($conn, $institutionId, $active_session_id, 'custom', $startDate, $endDate);
            $result['ledger_analytics'] = $ledgerData['ledger_analytics'];
        }

        return $result;
    }

    /**
     * FoxPro Finance Reports Phase 5: Receivable Aging Report
     *
     * Computes aged receivables in buckets:
     * - Current: <= 0 days overdue (not yet overdue)
     * - 1-30 Days
     * - 31-60 Days
     * - 61-90 Days
     * - 90+ Days
     */
    public static function getReceivableAgingReport(mysqli $conn, int $institutionId, ?int $activeSessionId = null): array {
        $buckets = [
            'current' => [
                'key'           => 'current',
                'label'         => 'Current / Not Due',
                'badge'         => 'success',
                'invoice_count' => 0,
                'total_balance' => 0.0,
                'percentage'    => 0.0,
            ],
            'days_1_30' => [
                'key'           => 'days_1_30',
                'label'         => '1–30 Days Overdue',
                'badge'         => 'info',
                'invoice_count' => 0,
                'total_balance' => 0.0,
                'percentage'    => 0.0,
            ],
            'days_31_60' => [
                'key'           => 'days_31_60',
                'label'         => '31–60 Days Overdue',
                'badge'         => 'primary',
                'invoice_count' => 0,
                'total_balance' => 0.0,
                'percentage'    => 0.0,
            ],
            'days_61_90' => [
                'key'           => 'days_61_90',
                'label'         => '61–90 Days Overdue',
                'badge'         => 'warning',
                'invoice_count' => 0,
                'total_balance' => 0.0,
                'percentage'    => 0.0,
            ],
            'days_90_plus' => [
                'key'           => 'days_90_plus',
                'label'         => '90+ Days Overdue',
                'badge'         => 'danger',
                'invoice_count' => 0,
                'total_balance' => 0.0,
                'percentage'    => 0.0,
            ],
        ];

        $sql = "
            SELECT i.id AS invoice_id,
                   i.consumer_number,
                   COALESCE(NULLIF(TRIM(i.title), ''), 'General Fee') AS invoice_title,
                   i.total_amount,
                   i.paid_amount,
                   COALESCE(i.discount_amount, 0) AS discount_amount,
                   GREATEST(0, i.total_amount - i.paid_amount) AS balance,
                   i.due_date,
                   DATEDIFF(CURRENT_DATE(), i.due_date) AS days_overdue,
                   i.status,
                   s.id AS student_id,
                   s.name AS student_name,
                   s.roll_no AS student_roll_no,
                   s.class_name AS student_class,
                   sess.name AS session_name
            FROM fee_invoices i
            JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
            LEFT JOIN academic_sessions sess ON sess.id = i.session_id AND sess.institution_id = i.institution_id
            WHERE i.institution_id = ?
              AND i.status IN ('unpaid', 'partial', 'overdue')
              AND (i.total_amount - i.paid_amount) > 0
        ";
        $params = [$institutionId];
        $types = "i";

        if ($activeSessionId !== null && $activeSessionId > 0) {
            $sql .= " AND i.session_id = ?";
            $params[] = $activeSessionId;
            $types .= "i";
        }

        $sql .= " ORDER BY balance DESC, days_overdue DESC";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [
                'total_receivables' => 0.0,
                'total_invoices'    => 0,
                'buckets'           => $buckets,
                'invoices'          => []
            ];
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $totalReceivables = 0.0;
        $totalInvoices = 0;
        $invoices = [];

        while ($r = $res->fetch_assoc()) {
            $bal = (float)$r['balance'];
            $days = (int)$r['days_overdue'];
            $totalReceivables += $bal;
            $totalInvoices++;

            if ($days <= 0) {
                $bKey = 'current';
            } elseif ($days <= 30) {
                $bKey = 'days_1_30';
            } elseif ($days <= 60) {
                $bKey = 'days_31_60';
            } elseif ($days <= 90) {
                $bKey = 'days_61_90';
            } else {
                $bKey = 'days_90_plus';
            }

            $buckets[$bKey]['invoice_count']++;
            $buckets[$bKey]['total_balance'] += $bal;

            $r['balance'] = round($bal, 2);
            $r['total_amount'] = round((float)$r['total_amount'], 2);
            $r['paid_amount'] = round((float)$r['paid_amount'], 2);
            $r['discount_amount'] = round((float)$r['discount_amount'], 2);
            $r['days_overdue'] = $days;
            $r['roll_no'] = $r['student_roll_no'] ?? '';
            $r['class_name'] = $r['student_class'] ?? '';
            $r['bucket_key'] = $bKey;
            $r['bucket_label'] = $buckets[$bKey]['label'];
            $r['bucket_badge'] = $buckets[$bKey]['badge'];
            $invoices[] = $r;
        }
        $stmt->close();

        $totalReceivables = round($totalReceivables, 2);
        foreach ($buckets as $k => &$b) {
            $b['total_balance'] = round($b['total_balance'], 2);
            $b['percentage'] = $totalReceivables > 0.001 ? round(($b['total_balance'] / $totalReceivables) * 100, 1) : 0.0;
        }
        unset($b);

        return [
            'total_receivables' => $totalReceivables,
            'total_invoices'    => $totalInvoices,
            'buckets'           => $buckets,
            'invoices'          => array_slice($invoices, 0, 500)
        ];
    }

    /**
     * Dedicated challan register based on the modern invoice and item ledgers.
     */
    public static function getChallanRegisterReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array {
        try {
            $tz = new DateTimeZone($instTz);
        } catch (Exception $e) {
            $tz = new DateTimeZone('Asia/Karachi');
        }

        $now = new DateTimeImmutable('now', $tz);
        $isDate = static function ($value): bool {
            if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            return $date !== false && $date->format('Y-m-d') === $value;
        };

        $startDate = $isDate($filters['start_date'] ?? null) ? $filters['start_date'] : $now->modify('first day of this month')->format('Y-m-d');
        $endDate = $isDate($filters['end_date'] ?? null) ? $filters['end_date'] : $now->modify('last day of this month')->format('Y-m-d');
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $requestedMonths = $filters['months'] ?? [];
        $months = is_array($requestedMonths)
            ? array_values(array_unique(array_filter(array_slice($requestedMonths, 0, 3),
                static fn($month): bool => is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1)))
            : [];
        sort($months);

        $validStatuses = ['all', 'paid', 'partial', 'unpaid', 'overdue'];
        $requestedStatus = $filters['status'] ?? 'all';
        $status = in_array($requestedStatus, $validStatuses, true) ? $requestedStatus : 'all';
        $requestedSource = $filters['source'] ?? 'all';
        $source = in_array($requestedSource, ['all', 'invoices', 'admissions'], true) ? $requestedSource : 'all';
        $technologyId = max(0, (int)($filters['technology_id'] ?? 0));
        $validShifts = array_merge(['all'], AcademicShiftService::names($conn, $institutionId, true));
        $requestedShift = (string)($filters['shift'] ?? 'all');
        $shift = in_array($requestedShift, $validShifts, true) ? $requestedShift : 'all';
        $academicYear = trim((string)($filters['academic_year'] ?? 'all'));
        if ($academicYear === '') $academicYear = 'all';
        $search = substr(trim((string)($filters['search'] ?? '')), 0, 100);
        $requestedLimit = isset($filters['limit']) ? (int)$filters['limit'] : 1000;
        $rowLimit = $requestedLimit === 0 ? 0 : max(1, min(10000, $requestedLimit));
        $pageSize = isset($filters['page_size']) ? max(1, min(200, (int)$filters['page_size'])) : 0;
        $maxPage = $pageSize > 0 ? (int)ceil(10000 / $pageSize) : 1;
        $requestedPage = $pageSize > 0 ? max(1, min($maxPage, (int)($filters['page'] ?? 1))) : 1;
        $fetchLimit = $pageSize > 0 ? $pageSize * $requestedPage : $rowLimit;

        $where = ['i.institution_id = ?'];
        $where[] = 'NOT EXISTS (SELECT 1 FROM admission_form_vouchers reconciled_form WHERE reconciled_form.institution_id = i.institution_id AND reconciled_form.superseded_fee_invoice_id = i.id)';
        $admissionInvoiceWhere = "(EXISTS (SELECT 1 FROM student_fee_plan_assignments admission_assignment WHERE admission_assignment.id = i.fee_assignment_id AND admission_assignment.institution_id = i.institution_id AND admission_assignment.financial_purpose = 'admission') OR EXISTS (SELECT 1 FROM fee_plans admission_plan WHERE admission_plan.id = i.fee_plan_id AND admission_plan.institution_id = i.institution_id AND admission_plan.plan_type = 'admission'))";
        if ($source === 'admissions') {
            $where[] = $admissionInvoiceWhere;
        } elseif ($source === 'invoices') {
            $where[] = 'NOT ' . $admissionInvoiceWhere;
        }
        $params = [$institutionId];
        $types = 'i';
        if ($months) {
            $monthRanges = [];
            foreach ($months as $month) {
                $monthRanges[] = '(COALESCE(i.issued_at, i.created_at) >= ? AND COALESCE(i.issued_at, i.created_at) < ?)';
                $params[] = $month . '-01';
                $params[] = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01', $tz)->modify('+1 month')->format('Y-m-d');
                $types .= 'ss';
            }
            $where[] = '(' . implode(' OR ', $monthRanges) . ')';
        } else {
            $where[] = 'COALESCE(i.issued_at, i.created_at) >= ? AND COALESCE(i.issued_at, i.created_at) < DATE_ADD(?, INTERVAL 1 DAY)';
            array_push($params, $startDate, $endDate);
            $types .= 'ss';
        }

        if ($sessionId !== null && $sessionId > 0) {
            $where[] = 'i.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        if ($status !== 'all') {
            $where[] = 'i.status = ?';
            $params[] = $status;
            $types .= 's';
        } else {
            $where[] = "i.status NOT IN ('cancelled', 'exempted')";
        }
        if ($technologyId > 0) {
            $where[] = 's.technology_id = ?';
            $params[] = $technologyId;
            $types .= 'i';
        }
        if ($shift !== 'all') {
            $where[] = 's.shift = ?';
            $params[] = $shift;
            $types .= 's';
        }
        $ayResolved = self::resolveClassYearFilter($academicYear);
        if ($ayResolved['is_filtered']) {
            if ($ayResolved['year_no'] === 1) {
                $where[] = "(i.academic_year_no = 1 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%1st%' OR s.class_name LIKE '%first%' OR s.class_name LIKE '%Year 1%' OR s.class_name = '1')))";
            } elseif ($ayResolved['year_no'] === 2) {
                $where[] = "(i.academic_year_no = 2 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%2nd%' OR s.class_name LIKE '%second%' OR s.class_name LIKE '%Year 2%' OR s.class_name = '2')))";
            } elseif ($ayResolved['year_no'] === 3) {
                $where[] = "(i.academic_year_no = 3 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%3rd%' OR s.class_name LIKE '%third%' OR s.class_name LIKE '%Year 3%' OR s.class_name = '3')))";
            } else {
                $where[] = "s.class_name = ?";
                $params[] = $ayResolved['class_name'];
                $types .= 's';
            }
        }
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $searchParts = ['i.consumer_number LIKE ?', 'CAST(i.challan_sequence_no AS CHAR) LIKE ?', 'CAST(i.id AS CHAR) LIKE ?', 's.name LIKE ?', 's.roll_no LIKE ?'];
            array_push($params, $like, $like, $like, $like, $like);
            $types .= 'sssss';
            if (preg_match('/(\d{1,10})\D*$/', $search, $sequenceMatch)) {
                $searchParts[] = 'i.challan_sequence_no = ?';
                $params[] = (int)$sequenceMatch[1];
                $types .= 'i';
            }
            $where[] = '(' . implode(' OR ', $searchParts) . ')';
        }

        $whereSql = implode(' AND ', $where);
        $joins = "
            JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
            LEFT JOIN academic_sessions sess ON sess.id = i.session_id AND sess.institution_id = i.institution_id
            LEFT JOIN technologies t ON t.id = s.technology_id AND EXISTS (
                SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = i.institution_id
            )
            LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = i.institution_id
            JOIN institutions inst ON inst.id = i.institution_id";

        $summarySql = "
            SELECT COUNT(*) AS total_challans,
                   COALESCE(SUM(i.total_amount), 0) AS issued_value,
                   COALESCE(SUM(i.discount_amount), 0) AS discount_value,
                   COALESCE(SUM(i.paid_amount), 0) AS paid_value,
                   COALESCE(SUM(GREATEST(0, i.total_amount - i.paid_amount)), 0) AS outstanding_value,
                   SUM(CASE WHEN i.status = 'paid' THEN 1 ELSE 0 END) AS paid_count
            FROM fee_invoices i {$joins}
            WHERE {$whereSql}";
        $summaryStmt = $conn->prepare($summarySql);
        if (!$summaryStmt) throw new RuntimeException('Unable to prepare challan register summary.');
        $summaryStmt->bind_param($types, ...$params);
        if (!$summaryStmt->execute()) throw new RuntimeException('Unable to load challan register summary.');
        $summary = $summaryStmt->get_result()->fetch_assoc() ?: [];
        $summaryStmt->close();

        $monthlyStmt = $conn->prepare("SELECT DATE_FORMAT(COALESCE(i.issued_at, i.created_at), '%Y-%m') AS issue_month,
                COUNT(*) AS invoice_count, COALESCE(SUM(i.status = 'paid'), 0) AS paid_count,
                COALESCE(SUM(i.total_amount), 0) AS issued_value,
                COALESCE(SUM(i.paid_amount), 0) AS paid_value,
                COALESCE(SUM(GREATEST(0, i.total_amount - i.paid_amount)), 0) AS outstanding_value
            FROM fee_invoices i {$joins} WHERE {$whereSql}
            GROUP BY issue_month ORDER BY issue_month");
        if (!$monthlyStmt) throw new RuntimeException('Unable to prepare monthly challan summary.');
        $monthlyStmt->bind_param($types, ...$params);
        if (!$monthlyStmt->execute()) throw new RuntimeException('Unable to load monthly challan summary.');
        $monthlySummary = $monthlyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $monthlyStmt->close();

        $rowsSql = "
            SELECT i.id AS invoice_id, i.student_id, i.consumer_number, i.challan_sequence_no, i.academic_year_no,
                   DATE(COALESCE(i.issued_at, i.created_at)) AS issue_date, i.due_date, i.title, i.total_amount,
                   i.discount_amount, i.paid_amount, i.status, i.token,
                   CASE WHEN EXISTS (SELECT 1 FROM student_fee_plan_assignments admission_assignment WHERE admission_assignment.id = i.fee_assignment_id AND admission_assignment.institution_id = i.institution_id AND admission_assignment.financial_purpose = 'admission')
                         OR EXISTS (SELECT 1 FROM fee_plans admission_plan WHERE admission_plan.id = i.fee_plan_id AND admission_plan.institution_id = i.institution_id AND admission_plan.plan_type = 'admission')
                        THEN 'Admission fee invoice' ELSE 'Raised invoice' END AS source_label,
                   s.name AS student_name, s.roll_no, s.class_name, s.shift, s.technology_id,
                   sess.name AS session_name, COALESCE(t.name, d.name, 'N/A') AS program_name,
                   inst.challan_serial_pattern,
                   (SELECT COUNT(*) FROM fee_invoice_items fii
                     WHERE fii.invoice_id = i.id AND fii.institution_id = i.institution_id) AS item_count,
                   (SELECT GROUP_CONCAT(fii.fee_head_title ORDER BY fii.sort_order, fii.id SEPARATOR ' | ')
                      FROM fee_invoice_items fii
                     WHERE fii.invoice_id = i.id AND fii.institution_id = i.institution_id) AS fee_heads,
                   (SELECT MAX(fp.payment_date) FROM fee_payments fp
                     WHERE fp.invoice_id = i.id AND fp.institution_id = i.institution_id AND fp.status = 'captured') AS last_payment_date
            FROM fee_invoices i {$joins}
            WHERE {$whereSql}
            ORDER BY DATE(COALESCE(i.issued_at, i.created_at)) DESC, i.id DESC";
        if ($fetchLimit > 0) $rowsSql .= " LIMIT {$fetchLimit}";
        $rowsStmt = $conn->prepare($rowsSql);
        if (!$rowsStmt) throw new RuntimeException('Unable to prepare challan register rows.');
        $rowsStmt->bind_param($types, ...$params);
        if (!$rowsStmt->execute()) throw new RuntimeException('Unable to load challan register rows.');
        $rows = $rowsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $rowsStmt->close();

        foreach ($rows as &$row) {
            $row['challan_number'] = FeePrintService::formatChallanSerial($row, trim((string)($row['challan_serial_pattern'] ?? '')));
            $row['source_type'] = 'invoice';
            $row['total_amount'] = (float)$row['total_amount'];
            $row['discount_amount'] = (float)$row['discount_amount'];
            $row['paid_amount'] = (float)$row['paid_amount'];
            $row['balance'] = max(0.0, $row['total_amount'] - $row['paid_amount']);
            $row['item_count'] = (int)$row['item_count'];

            $ayNo = null;
            if (!empty($row['academic_year_no'])) {
                $ayNo = (int)$row['academic_year_no'];
            } else {
                $cn = strtolower((string)($row['class_name'] ?? ''));
                if (str_contains($cn, '1st') || str_contains($cn, 'first') || str_contains($cn, 'year 1') || $cn === '1') {
                    $ayNo = 1;
                } elseif (str_contains($cn, '2nd') || str_contains($cn, 'second') || str_contains($cn, 'year 2') || $cn === '2') {
                    $ayNo = 2;
                } elseif (str_contains($cn, '3rd') || str_contains($cn, 'third') || str_contains($cn, 'year 3') || $cn === '3') {
                    $ayNo = 3;
                }
            }
            $row['academic_year_no'] = $ayNo;
            $row['academic_year_label'] = match($ayNo) {
                1 => '1st Year',
                2 => '2nd Year',
                3 => '3rd Year',
                default => (!empty($row['class_name']) ? $row['class_name'] : 'N/A')
            };

            unset($row['challan_serial_pattern']);
        }
        unset($row);

        if ($source !== 'invoices') {
            $voucherWhere = ["v.institution_id = ?", "v.status <> 'cancelled'"];
            $voucherParams = [$institutionId];
            $voucherTypes = 'i';
            if ($months) {
                $ranges = [];
                foreach ($months as $month) {
                    $ranges[] = '(v.issue_date >= ? AND v.issue_date < ?)';
                    $voucherParams[] = $month . '-01';
                    $voucherParams[] = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01', $tz)->modify('+1 month')->format('Y-m-d');
                    $voucherTypes .= 'ss';
                }
                $voucherWhere[] = '(' . implode(' OR ', $ranges) . ')';
            } else {
                $voucherWhere[] = 'v.issue_date BETWEEN ? AND ?';
                array_push($voucherParams, $startDate, $endDate);
                $voucherTypes .= 'ss';
            }
            if ($sessionId !== null && $sessionId > 0) {
                $voucherWhere[] = 'v.session_id = ?';
                $voucherParams[] = $sessionId;
                $voucherTypes .= 'i';
            }
            if ($status !== 'all') {
                $voucherWhere[] = "CASE WHEN v.paid_amount >= v.amount THEN 'paid' WHEN v.paid_amount > 0 THEN 'partial' WHEN v.due_date < CURDATE() THEN 'overdue' ELSE 'unpaid' END = ?";
                $voucherParams[] = $status;
                $voucherTypes .= 's';
            }
            if ($technologyId > 0) {
                $voucherWhere[] = 'v.technology_id = ?';
                $voucherParams[] = $technologyId;
                $voucherTypes .= 'i';
            }
            if ($shift !== 'all') {
                $voucherWhere[] = 's.shift = ?';
                $voucherParams[] = $shift;
                $voucherTypes .= 's';
            }
            if ($ayResolved['is_filtered']) {
                if ($ayResolved['year_no'] !== null) {
                    $yearWords = [1 => ['1st', 'first', 'Year 1'], 2 => ['2nd', 'second', 'Year 2'], 3 => ['3rd', 'third', 'Year 3']][$ayResolved['year_no']] ?? [];
                    $voucherWhere[] = '(s.class_name = ? OR s.class_name LIKE ? OR s.class_name LIKE ? OR s.class_name LIKE ?)';
                    array_push($voucherParams, (string)$ayResolved['year_no'], '%' . $yearWords[0] . '%', '%' . $yearWords[1] . '%', '%' . $yearWords[2] . '%');
                    $voucherTypes .= 'ssss';
                } else {
                    $voucherWhere[] = 's.class_name = ?';
                    $voucherParams[] = $ayResolved['class_name'];
                    $voucherTypes .= 's';
                }
            }
            if ($search !== '') {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
                $voucherWhere[] = '(v.voucher_no LIKE ? OR v.candidate_name LIKE ? OR s.roll_no LIKE ?)';
                array_push($voucherParams, $like, $like, $like);
                $voucherTypes .= 'sss';
            }
            $voucherJoins = 'LEFT JOIN students s ON s.id = v.student_id AND s.institution_id = v.institution_id';
            $voucherWhereSql = implode(' AND ', $voucherWhere);
            $voucherSummaryStmt = $conn->prepare("SELECT COUNT(*) AS total_challans, COALESCE(SUM(v.amount), 0) AS issued_value, 0 AS discount_value, COALESCE(SUM(v.paid_amount), 0) AS paid_value, COALESCE(SUM(GREATEST(0, v.amount - v.paid_amount)), 0) AS outstanding_value, COALESCE(SUM(v.paid_amount >= v.amount), 0) AS paid_count FROM admission_form_vouchers v {$voucherJoins} WHERE {$voucherWhereSql}");
            if (!$voucherSummaryStmt) throw new RuntimeException('Unable to prepare admission voucher summary.');
            $voucherSummaryStmt->bind_param($voucherTypes, ...$voucherParams);
            if (!$voucherSummaryStmt->execute()) throw new RuntimeException('Unable to load admission voucher summary.');
            $voucherSummary = $voucherSummaryStmt->get_result()->fetch_assoc() ?: [];
            $voucherSummaryStmt->close();
            foreach (['total_challans', 'issued_value', 'discount_value', 'paid_value', 'outstanding_value', 'paid_count'] as $key) {
                $summary[$key] = (float)($summary[$key] ?? 0) + (float)($voucherSummary[$key] ?? 0);
            }
            $voucherMonthlyStmt = $conn->prepare("SELECT DATE_FORMAT(v.issue_date, '%Y-%m') AS issue_month, COUNT(*) AS invoice_count, COALESCE(SUM(v.paid_amount >= v.amount), 0) AS paid_count, COALESCE(SUM(v.amount), 0) AS issued_value, COALESCE(SUM(v.paid_amount), 0) AS paid_value, COALESCE(SUM(GREATEST(0, v.amount - v.paid_amount)), 0) AS outstanding_value FROM admission_form_vouchers v {$voucherJoins} WHERE {$voucherWhereSql} GROUP BY issue_month");
            if (!$voucherMonthlyStmt) throw new RuntimeException('Unable to prepare monthly admission voucher summary.');
            $voucherMonthlyStmt->bind_param($voucherTypes, ...$voucherParams);
            if (!$voucherMonthlyStmt->execute()) throw new RuntimeException('Unable to load monthly admission voucher summary.');
            foreach ($voucherMonthlyStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $voucherMonth) {
                $index = array_search($voucherMonth['issue_month'], array_column($monthlySummary, 'issue_month'), true);
                if ($index === false) $monthlySummary[] = $voucherMonth;
                else foreach (['invoice_count', 'paid_count', 'issued_value', 'paid_value', 'outstanding_value'] as $key) $monthlySummary[$index][$key] += $voucherMonth[$key];
            }
            $voucherMonthlyStmt->close();
            usort($monthlySummary, static fn($a, $b) => strcmp($a['issue_month'], $b['issue_month']));
            $voucherRowsSql = "SELECT v.id AS invoice_id, v.student_id, v.voucher_no AS consumer_number, v.voucher_no AS challan_number, v.issue_date, v.due_date, 'Admission Form Fee' AS title, 'Admission Form Fee' AS fee_heads, v.amount AS total_amount, 0 AS discount_amount, v.paid_amount, v.token, v.candidate_name AS student_name, s.roll_no, s.class_name, s.shift, COALESCE(t.name, d.name, 'N/A') AS program_name, COALESCE(NULLIF(sess.name, ''), sess.session_name, 'N/A') AS session_name, v.paid_at AS last_payment_date FROM admission_form_vouchers v {$voucherJoins} LEFT JOIN academic_sessions sess ON sess.id = v.session_id AND sess.institution_id = v.institution_id LEFT JOIN technologies t ON t.id = v.technology_id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = v.institution_id) LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = v.institution_id WHERE {$voucherWhereSql} ORDER BY v.issue_date DESC, v.id DESC";
            if ($fetchLimit > 0) $voucherRowsSql .= " LIMIT {$fetchLimit}";
            $voucherRowsStmt = $conn->prepare($voucherRowsSql);
            if (!$voucherRowsStmt) throw new RuntimeException('Unable to prepare admission voucher rows.');
            $voucherRowsStmt->bind_param($voucherTypes, ...$voucherParams);
            if (!$voucherRowsStmt->execute()) throw new RuntimeException('Unable to load admission voucher rows.');
            foreach ($voucherRowsStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $voucherRow) {
                $voucherRow['source_type'] = 'admission_form';
                $voucherRow['source_label'] = 'Admission form voucher';
                $voucherRow['status'] = (float)$voucherRow['paid_amount'] >= (float)$voucherRow['total_amount'] ? 'paid' : ((float)$voucherRow['paid_amount'] > 0 ? 'partial' : ($voucherRow['due_date'] < $now->format('Y-m-d') ? 'overdue' : 'unpaid'));
                $voucherRow['balance'] = max(0, (float)$voucherRow['total_amount'] - (float)$voucherRow['paid_amount']);
                $voucherRow['academic_year_label'] = $voucherRow['class_name'] ?: 'Admission Candidate';
                $rows[] = $voucherRow;
            }
            $voucherRowsStmt->close();
            usort($rows, static fn($a, $b) => strcmp($b['issue_date'], $a['issue_date'])
                ?: ((int)$b['invoice_id'] <=> (int)$a['invoice_id'])
                ?: strcmp($b['source_type'], $a['source_type']));
            if ($pageSize === 0 && $rowLimit > 0) $rows = array_slice($rows, 0, $rowLimit);
        }

        $availableTechnologies = [];
        $techStmt = $conn->prepare("
            SELECT t.id, t.name, t.dept_id
            FROM technologies t
            JOIN departments d ON t.dept_id = d.id AND d.institution_id = ?
            ORDER BY t.name ASC
        ");
        if ($techStmt) {
            $techStmt->bind_param("i", $institutionId);
            $techStmt->execute();
            $tRes = $techStmt->get_result();
            while ($tr = $tRes->fetch_assoc()) {
                $availableTechnologies[] = ['id' => (int)$tr['id'], 'name' => $tr['name']];
            }
            $techStmt->close();
        }

        $totalChallans = (int)($summary['total_challans'] ?? 0);
        $paidCount = (int)($summary['paid_count'] ?? 0);
        $totalPages = $pageSize > 0 ? min($maxPage, max(1, (int)ceil($totalChallans / $pageSize))) : 1;
        $page = min($requestedPage, $totalPages);
        if ($pageSize > 0) $rows = array_slice($rows, ($page - 1) * $pageSize, $pageSize);
        return [
            'total_challans'         => $totalChallans,
            'paid_count'             => $paidCount,
            'open_count'             => max(0, $totalChallans - $paidCount),
            'issued_value'           => round((float)($summary['issued_value'] ?? 0), 2),
            'discount_value'         => round((float)($summary['discount_value'] ?? 0), 2),
            'paid_value'             => round((float)($summary['paid_value'] ?? 0), 2),
            'outstanding_value'      => round((float)($summary['outstanding_value'] ?? 0), 2),
            'monthly_summary'        => $monthlySummary,
            'is_truncated'           => $pageSize === 0 && $totalChallans > count($rows),
            'page'                   => $page,
            'page_size'              => $pageSize,
            'total_pages'            => $totalPages,
            'available_technologies' => $availableTechnologies,
            'rows'                   => $rows,
            'filters'                => [
                'start_date'    => $startDate,
                'end_date'      => $endDate,
                'months'        => $months,
                'status'        => $status,
                'source'        => $source,
                'technology_id' => $technologyId,
                'shift'         => $shift,
                'academic_year' => $academicYear,
                'search'        => $search
            ],
        ];
    }

    public static function exportChallanRegisterCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', ?callable $onPrepared = null): void {
        unset($filters['page_size'], $filters['page']);
        $filters['limit'] = 0;
        $report = self::getChallanRegisterReport($conn, $institutionId, $sessionId, $filters, $instTz);
        $currencyCode = defined('INST_CURRENCY_CODE') && INST_CURRENCY_CODE !== '' ? INST_CURRENCY_CODE : 'PKR';
        $safe = static function ($value): string {
            $value = (string)$value;
            return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
        };

        if ($onPrepared !== null) $onPrepared();
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: text/csv; charset=UTF-8');
        $filePeriod = $report['filters']['months']
            ? implode('_', $report['filters']['months'])
            : $report['filters']['start_date'] . '_to_' . $report['filters']['end_date'];
        header('Content-Disposition: attachment; filename="challan_register_' . $filePeriod . '.csv"');
        header('Cache-Control: no-store, no-cache');
        header('Pragma: no-cache');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Challan #', 'Consumer #', 'Issue Date', 'Due Date', 'Student', 'Roll No', 'Class', 'Program', 'Shift', 'Description / Fee Heads', 'Total (' . $currencyCode . ')', 'Discount (' . $currencyCode . ')', 'Paid (' . $currencyCode . ')', 'Balance (' . $currencyCode . ')', 'Status', 'Last Payment', 'Session', 'Source']);
        foreach ($report['rows'] as $row) {
            fputcsv($out, [
                $safe($row['challan_number']), $safe($row['consumer_number'] ?? ''), $row['issue_date'], $row['due_date'],
                $safe($row['student_name']), $safe($row['roll_no']), $safe($row['class_name'] ?? ''), $safe($row['program_name'] ?? ''),
                $safe($row['shift'] ?? ''), $safe($row['fee_heads'] ?: $row['title']),
                number_format($row['total_amount'], 2, '.', ''), number_format($row['discount_amount'], 2, '.', ''),
                number_format($row['paid_amount'], 2, '.', ''), number_format($row['balance'], 2, '.', ''),
                strtoupper($row['status']), $row['last_payment_date'] ?? '', $safe($row['session_name'] ?? ''), $safe($row['source_label'] ?? 'Raised invoice'),
            ]);
        }
        fputcsv($out, []);
        fputcsv($out, ['SUMMARY', '', '', '', '', '', '', '', '', '', number_format($report['issued_value'], 2, '.', ''), number_format($report['discount_value'], 2, '.', ''), number_format($report['paid_value'], 2, '.', ''), number_format($report['outstanding_value'], 2, '.', ''), $report['total_challans'] . ' charges', '', '', '']);
        fputcsv($out, []);
        fputcsv($out, ['ISSUE MONTH', 'CHARGES', 'PAID IN FULL', 'ISSUED (' . $currencyCode . ')', 'PAID (' . $currencyCode . ')', 'OUTSTANDING (' . $currencyCode . ')']);
        foreach ($report['monthly_summary'] as $monthRow) {
            fputcsv($out, [$monthRow['issue_month'], $monthRow['invoice_count'], $monthRow['paid_count'],
                number_format((float)$monthRow['issued_value'], 2, '.', ''),
                number_format((float)$monthRow['paid_value'], 2, '.', ''),
                number_format((float)$monthRow['outstanding_value'], 2, '.', '')]);
        }
        fclose($out);
        exit;
    }

    /**
     * Student installment balances from configured plan schedules and stored item allocations.
     */
    public static function getStudentInstallmentBalanceReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array {
        try {
            $today = (new DateTimeImmutable('now', new DateTimeZone($instTz)))->format('Y-m-d');
        } catch (Exception $e) {
            $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
        }

        $academicYear = trim((string)($filters['academic_year'] ?? 'all'));
        if ($academicYear === '') $academicYear = 'all';
        $installmentNo = (string)($filters['installment_no'] ?? 'all');
        if ($installmentNo !== 'all' && (!ctype_digit($installmentNo) || (int)$installmentNo < 1 || (int)$installmentNo > 14)) $installmentNo = 'all';
        $validBalanceStatuses = ['all', 'paid', 'partial', 'unpaid', 'overdue'];
        $requestedBalanceStatus = (string)($filters['balance_status'] ?? 'all');
        $balanceStatus = in_array($requestedBalanceStatus, $validBalanceStatuses, true) ? $requestedBalanceStatus : 'all';
        $technologyId = max(0, (int)($filters['technology_id'] ?? 0));
        $validShifts = array_merge(['all'], AcademicShiftService::names($conn, $institutionId, true));
        $requestedShift = (string)($filters['shift'] ?? 'all');
        $shift = in_array($requestedShift, $validShifts, true) ? $requestedShift : 'all';
        $search = substr(trim((string)($filters['search'] ?? '')), 0, 100);
        $rowLimit = isset($filters['limit']) ? max(1, min(20000, (int)$filters['limit'])) : 1000;

        $where = ['i.institution_id = ?'];
        $params = [$institutionId];
        $types = 'i';
        if ($sessionId !== null && $sessionId > 0) {
            $where[] = 'i.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        if ($technologyId > 0) {
            $where[] = 's.technology_id = ?';
            $params[] = $technologyId;
            $types .= 'i';
        }
        if ($shift !== 'all') {
            $where[] = 's.shift = ?';
            $params[] = $shift;
            $types .= 's';
        }
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $where[] = '(s.name LIKE ? OR s.roll_no LIKE ? OR i.consumer_number LIKE ?)';
            array_push($params, $like, $like, $like);
            $types .= 'sss';
        }
        $whereSql = implode(' AND ', $where);

        $studentJoins = "
            JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
            LEFT JOIN academic_sessions sess ON sess.id = i.session_id AND sess.institution_id = i.institution_id
            LEFT JOIN technologies t ON t.id = s.technology_id AND EXISTS (
                SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = i.institution_id
            )
            LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = i.institution_id";

        $scheduledWhere = [
            $whereSql,
            'i.installment_no IS NULL',
            'fpi.installment_no BETWEEN 1 AND 14',
            'fpi.academic_year_no BETWEEN 1 AND 3',
            "i.title NOT REGEXP '[(]Inst [0-9]+/[0-9]+[)]$'",
        ];
        $scheduledParams = $params;
        $scheduledTypes = $types;
        $ayResolved = self::resolveClassYearFilter($academicYear);
        if ($ayResolved['is_filtered']) {
            if ($ayResolved['year_no'] !== null) {
                $scheduledWhere[] = 'fpi.academic_year_no = ?';
                $scheduledParams[] = (int)$ayResolved['year_no'];
                $scheduledTypes .= 'i';
            } else {
                $scheduledWhere[] = 's.class_name = ?';
                $scheduledParams[] = $ayResolved['class_name'];
                $scheduledTypes .= 's';
            }
        }
        if ($installmentNo !== 'all') {
            $scheduledWhere[] = 'fpi.installment_no = ?';
            $scheduledParams[] = (int)$installmentNo;
            $scheduledTypes .= 'i';
        }

        $scheduledSql = "
            SELECT s.id AS student_id, s.name AS student_name, s.roll_no, s.class_name, s.shift, s.admission_type,
                   s.technology_id, COALESCE(t.name, d.name, 'N/A') AS program_name, sess.name AS session_name,
                   fpi.academic_year_no, fpi.installment_no, MIN(i.due_date) AS due_date,
                   COUNT(DISTINCT i.id) AS invoice_count,
                   GROUP_CONCAT(DISTINCT fii.fee_head_title ORDER BY fii.sort_order SEPARATOR ' | ') AS fee_heads,
                   SUM(fii.amount) AS gross_amount, SUM(fii.discount_amount) AS discount_amount,
                   SUM(fii.paid_amount) AS paid_amount
            FROM fee_invoices i {$studentJoins}
            JOIN fee_invoice_items fii ON fii.invoice_id = i.id AND fii.institution_id = i.institution_id
            JOIN fee_plan_items fpi ON fpi.id = fii.fee_plan_item_id
            JOIN fee_plans fp ON fp.id = fpi.plan_id AND fp.id = i.fee_plan_id AND fp.institution_id = i.institution_id
            WHERE " . implode(' AND ', $scheduledWhere) . "
            GROUP BY s.id, s.name, s.roll_no, s.class_name, s.shift, s.admission_type, s.technology_id,
                     t.name, d.name, sess.name, fpi.academic_year_no, fpi.installment_no";
        $scheduledStmt = $conn->prepare($scheduledSql);
        if (!$scheduledStmt) throw new RuntimeException('Unable to prepare scheduled installment report.');
        $scheduledStmt->bind_param($scheduledTypes, ...$scheduledParams);
        $scheduledStmt->execute();
        $scheduledRows = $scheduledStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $scheduledStmt->close();

        $structuredWhere = [$whereSql, 'i.installment_no BETWEEN 1 AND 14', 'i.installment_count BETWEEN i.installment_no AND 14'];
        $structuredParams = $params;
        $structuredTypes = $types;
        if ($ayResolved['is_filtered']) {
            if ($ayResolved['year_no'] !== null) {
                $structuredWhere[] = 'i.academic_year_no = ?';
                $structuredParams[] = (int)$ayResolved['year_no'];
                $structuredTypes .= 'i';
            } else {
                $structuredWhere[] = 's.class_name = ?';
                $structuredParams[] = $ayResolved['class_name'];
                $structuredTypes .= 's';
            }
        }
        if ($installmentNo !== 'all') {
            $structuredWhere[] = 'i.installment_no = ?';
            $structuredParams[] = (int)$installmentNo;
            $structuredTypes .= 'i';
        }
        $structuredSql = "
            SELECT s.id AS student_id, s.name AS student_name, s.roll_no, s.class_name, s.shift, s.admission_type,
                   s.technology_id, COALESCE(t.name, d.name, 'N/A') AS program_name, sess.name AS session_name,
                   i.id AS invoice_id, i.academic_year_no, i.installment_no, i.installment_count, i.due_date,
                   (SELECT GROUP_CONCAT(fii.fee_head_title ORDER BY fii.sort_order SEPARATOR ' | ')
                      FROM fee_invoice_items fii WHERE fii.invoice_id = i.id AND fii.institution_id = i.institution_id) AS fee_heads,
                   (i.total_amount + COALESCE(i.discount_amount, 0)) AS gross_amount,
                   COALESCE(i.discount_amount, 0) AS discount_amount, COALESCE(i.paid_amount, 0) AS paid_amount
            FROM fee_invoices i {$studentJoins}
            WHERE " . implode(' AND ', $structuredWhere);
        $structuredStmt = $conn->prepare($structuredSql);
        if (!$structuredStmt) throw new RuntimeException('Unable to prepare structured invoice installment report.');
        $structuredStmt->bind_param($structuredTypes, ...$structuredParams);
        $structuredStmt->execute();
        $structuredRows = $structuredStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $structuredStmt->close();

        $fallbackRows = [];
        if ($academicYear === 'all') {
            $fallbackSql = "
                SELECT s.id AS student_id, s.name AS student_name, s.roll_no, s.class_name, s.shift, s.admission_type,
                       s.technology_id, COALESCE(t.name, d.name, 'N/A') AS program_name, sess.name AS session_name,
                       i.id AS invoice_id, i.title, i.due_date,
                       (i.total_amount + COALESCE(i.discount_amount, 0)) AS gross_amount,
                       i.discount_amount, i.paid_amount
                FROM fee_invoices i {$studentJoins}
                WHERE {$whereSql}
                  AND i.installment_no IS NULL
                  AND i.title REGEXP '[(]Inst [0-9]+/[0-9]+[)]$'";
            $fallbackStmt = $conn->prepare($fallbackSql);
            if (!$fallbackStmt) throw new RuntimeException('Unable to prepare split-invoice installment fallback.');
            $fallbackStmt->bind_param($types, ...$params);
            $fallbackStmt->execute();
            $fallbackRows = $fallbackStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $fallbackStmt->close();
        }

        $rows = [];
        foreach ($scheduledRows as $row) {
            $row['academic_year_no'] = (int)$row['academic_year_no'];
            $row['installment_no'] = (int)$row['installment_no'];
            $row['invoice_count'] = (int)$row['invoice_count'];
            $row['source'] = 'configured_schedule';
            $rows[] = $row;
        }
        foreach ($structuredRows as $row) {
            $row['academic_year_no'] = $row['academic_year_no'] !== null ? (int)$row['academic_year_no'] : null;
            $row['installment_no'] = (int)$row['installment_no'];
            $row['installment_count'] = (int)$row['installment_count'];
            $row['invoice_count'] = 1;
            $row['source'] = 'invoice_installment';
            $rows[] = $row;
        }
        foreach ($fallbackRows as $row) {
            if (!preg_match('/\(Inst\s+(\d+)\/(\d+)\)$/i', (string)$row['title'], $match)) continue;
            $fallbackInstallment = (int)$match[1];
            $fallbackCount = (int)$match[2];
            if ($fallbackInstallment < 1 || $fallbackInstallment > 14 || $fallbackCount < $fallbackInstallment) continue;
            if ($installmentNo !== 'all' && $fallbackInstallment !== (int)$installmentNo) continue;
            $row['academic_year_no'] = null;
            $row['installment_no'] = $fallbackInstallment;
            $row['installment_count'] = $fallbackCount;
            $row['invoice_count'] = 1;
            $row['fee_heads'] = preg_replace('/\s*\(Inst\s+\d+\/\d+\)$/i', '', (string)$row['title']);
            $row['source'] = 'split_title_fallback';
            $rows[] = $row;
        }

        $totalGross = $totalDiscount = $totalPaid = $totalOutstanding = 0.0;
        $uniqueStudents = [];
        $statusCounts = ['paid' => 0, 'partial' => 0, 'unpaid' => 0, 'overdue' => 0];
        $filteredRows = [];
        foreach ($rows as $row) {
            $gross = (float)$row['gross_amount'];
            $discount = (float)$row['discount_amount'];
            $paid = (float)$row['paid_amount'];
            $payable = max(0.0, $gross - $discount);
            $balance = max(0.0, $payable - $paid);
            $derivedStatus = $balance <= 0.005 ? 'paid' : ($paid > 0.005 ? 'partial' : (((string)$row['due_date'] < $today) ? 'overdue' : 'unpaid'));
            if ($balanceStatus !== 'all' && $derivedStatus !== $balanceStatus) continue;

            $row['gross_amount'] = $gross;
            $row['discount_amount'] = $discount;
            $row['payable_amount'] = $payable;
            $row['paid_amount'] = $paid;
            $row['balance'] = $balance;
            $row['balance_status'] = $derivedStatus;
            $filteredRows[] = $row;
            $uniqueStudents[(int)$row['student_id']] = true;
            $totalGross += $gross;
            $totalDiscount += $discount;
            $totalPaid += $paid;
            $totalOutstanding += $balance;
            $statusCounts[$derivedStatus]++;
        }

        usort($filteredRows, static function (array $a, array $b): int {
            return [$a['student_name'], $a['academic_year_no'] ?? 99, $a['installment_no']]
                <=> [$b['student_name'], $b['academic_year_no'] ?? 99, $b['installment_no']];
        });

        $unmappedSql = "
            SELECT COUNT(*) AS unmapped_count FROM fee_invoices i {$studentJoins}
            WHERE {$whereSql}
              AND i.title NOT REGEXP '[(]Inst [0-9]+/[0-9]+[)]$'
              AND i.installment_no IS NULL
              AND NOT EXISTS (
                  SELECT 1 FROM fee_invoice_items fii
                  JOIN fee_plan_items fpi ON fpi.id = fii.fee_plan_item_id
                  JOIN fee_plans fp ON fp.id = fpi.plan_id AND fp.id = i.fee_plan_id AND fp.institution_id = i.institution_id
                  WHERE fii.invoice_id = i.id AND fii.institution_id = i.institution_id
                    AND fpi.installment_no BETWEEN 1 AND 14 AND fpi.academic_year_no BETWEEN 1 AND 3
              )";
        $unmappedStmt = $conn->prepare($unmappedSql);
        if (!$unmappedStmt) throw new RuntimeException('Unable to prepare unmapped installment count.');
        $unmappedStmt->bind_param($types, ...$params);
        $unmappedStmt->execute();
        $unmappedCount = (int)($unmappedStmt->get_result()->fetch_assoc()['unmapped_count'] ?? 0);
        $unmappedStmt->close();

        $technologySql = "
            SELECT DISTINCT t.id, t.name
            FROM students s
            JOIN technologies t ON t.id = s.technology_id
            JOIN departments d ON d.id = t.dept_id AND d.institution_id = s.institution_id
            WHERE s.institution_id = ?" . (($sessionId !== null && $sessionId > 0) ? ' AND s.session_id = ?' : '') . "
            ORDER BY t.name";
        $technologyStmt = $conn->prepare($technologySql);
        if (!$technologyStmt) throw new RuntimeException('Unable to prepare installment technology filter.');
        if ($sessionId !== null && $sessionId > 0) {
            $technologyStmt->bind_param('ii', $institutionId, $sessionId);
        } else {
            $technologyStmt->bind_param('i', $institutionId);
        }
        $technologyStmt->execute();
        $technologies = $technologyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $technologyStmt->close();

        // FoxPro snapshots are historical audit evidence, not live invoices. Keep them
        // outside the modern totals so imported history cannot double-count collections.
        $legacyFilters = ['l.institution_id = ?'];
        $legacyParams = [$institutionId];
        $legacyTypes = 'i';
        if ($ayResolved['is_filtered']) {
            if ($ayResolved['year_no'] !== null) {
                $legacyFilters[] = 'l.academic_year_no = ?';
                $legacyParams[] = (int)$ayResolved['year_no'];
                $legacyTypes .= 'i';
            } else {
                $legacyFilters[] = 's.class_name = ?';
                $legacyParams[] = $ayResolved['class_name'];
                $legacyTypes .= 's';
            }
        }
        if ($technologyId > 0) {
            $legacyFilters[] = 's.technology_id = ?';
            $legacyParams[] = $technologyId;
            $legacyTypes .= 'i';
        }
        if ($shift !== 'all') {
            $legacyFilters[] = 's.shift = ?';
            $legacyParams[] = $shift;
            $legacyTypes .= 's';
        }
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $legacyFilters[] = '(s.name LIKE ? OR s.roll_no LIKE ? OR l.legacy_roll_no LIKE ?)';
            array_push($legacyParams, $like, $like, $like);
            $legacyTypes .= 'sss';
        }
        $legacyJoins = "
            JOIN students s ON s.id = l.student_id AND s.institution_id = l.institution_id
            LEFT JOIN technologies t ON t.id = s.technology_id AND EXISTS (
                SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = l.institution_id
            )
            LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = l.institution_id";

        $legacyYearSql = "
            SELECT l.student_id, s.name AS student_name, s.roll_no, l.legacy_roll_no,
                   s.class_name, s.shift, COALESCE(t.name, d.name, 'N/A') AS program_name,
                   l.academic_year_no, l.annual_ceiling, l.recorded_paid,
                   l.retained_credit, l.balance_amount, l.imported_at
            FROM fee_legacy_year_balances l {$legacyJoins}
            WHERE " . implode(' AND ', $legacyFilters) . "
            ORDER BY s.name, l.academic_year_no
            LIMIT {$rowLimit}";
        $legacyYearStmt = $conn->prepare($legacyYearSql);
        if (!$legacyYearStmt) throw new RuntimeException('Unable to prepare FoxPro annual balance snapshots.');
        $legacyYearStmt->bind_param($legacyTypes, ...$legacyParams);
        $legacyYearStmt->execute();
        $legacyYearRows = $legacyYearStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $legacyYearStmt->close();

        $legacyInstallmentFilters = $legacyFilters;
        $legacyInstallmentParams = $legacyParams;
        $legacyInstallmentTypes = $legacyTypes;
        if ($installmentNo !== 'all') {
            $legacyInstallmentFilters[] = 'l.installment_no = ?';
            $legacyInstallmentParams[] = (int)$installmentNo;
            $legacyInstallmentTypes .= 'i';
        }
        $legacyInstallmentSql = "
            SELECT l.student_id, s.name AS student_name, s.roll_no, l.legacy_roll_no,
                   s.class_name, s.shift, COALESCE(t.name, d.name, 'N/A') AS program_name,
                   l.academic_year_no, l.installment_no, l.legacy_date, l.challan_number,
                   l.paid_flag, l.paid_amount, l.payment_date, l.payment_time,
                   l.cashier_code, l.imported_at
            FROM fee_legacy_installments l {$legacyJoins}
            WHERE " . implode(' AND ', $legacyInstallmentFilters) . "
            ORDER BY s.name, l.installment_no
            LIMIT {$rowLimit}";
        $legacyInstallmentStmt = $conn->prepare($legacyInstallmentSql);
        if (!$legacyInstallmentStmt) throw new RuntimeException('Unable to prepare FoxPro installment snapshots.');
        $legacyInstallmentStmt->bind_param($legacyInstallmentTypes, ...$legacyInstallmentParams);
        $legacyInstallmentStmt->execute();
        $legacyInstallmentRows = $legacyInstallmentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $legacyInstallmentStmt->close();

        $legacyBalanceTotal = $legacyRetainedTotal = 0.0;
        $legacyYearRows = array_values(array_filter(array_map(static function (array $row) use ($balanceStatus, &$legacyBalanceTotal, &$legacyRetainedTotal): ?array {
            $row['annual_ceiling'] = (float)$row['annual_ceiling'];
            $row['recorded_paid'] = (float)$row['recorded_paid'];
            $row['retained_credit'] = (float)$row['retained_credit'];
            $row['balance_amount'] = (float)$row['balance_amount'];
            $hasEvidence = $row['annual_ceiling'] > 0.005 || $row['recorded_paid'] > 0.005 || $row['retained_credit'] > 0.005;
            $row['balance_status'] = !$hasEvidence ? 'not_recorded' : ($row['balance_amount'] <= 0.005 ? 'paid' : ($row['recorded_paid'] > 0.005 ? 'partial' : 'unpaid'));
            if ($balanceStatus !== 'all' && $row['balance_status'] !== $balanceStatus) return null;
            $legacyBalanceTotal += $row['balance_amount'];
            $legacyRetainedTotal += $row['retained_credit'];
            return $row;
        }, $legacyYearRows)));
        $legacyInstallmentRows = array_values(array_filter(array_map(static function (array $row) use ($balanceStatus): ?array {
            $row['paid_flag'] = (bool)$row['paid_flag'];
            $row['paid_amount'] = (float)$row['paid_amount'];
            $hasEvidence = $row['paid_flag'] || $row['paid_amount'] > 0.005 || !empty($row['legacy_date']) || !empty($row['challan_number']) || !empty($row['payment_date']) || !empty($row['payment_time']) || !empty($row['cashier_code']);
            $row['balance_status'] = !$hasEvidence ? 'not_recorded' : (($row['paid_flag'] || $row['paid_amount'] > 0.005) ? 'paid' : 'unpaid');
            if ($balanceStatus !== 'all' && $row['balance_status'] !== $balanceStatus) return null;
            return $row;
        }, $legacyInstallmentRows)));

        $matchingCount = count($filteredRows);
        return [
            'total_installments' => $matchingCount,
            'unique_students' => count($uniqueStudents),
            'gross_amount' => round($totalGross, 2),
            'discount_amount' => round($totalDiscount, 2),
            'paid_amount' => round($totalPaid, 2),
            'outstanding_amount' => round($totalOutstanding, 2),
            'status_counts' => $statusCounts,
            'unmapped_invoice_count' => $unmappedCount,
            'is_truncated' => $matchingCount > $rowLimit,
            'rows' => array_slice($filteredRows, 0, $rowLimit),
            'legacy_year_rows' => $legacyYearRows,
            'legacy_installment_rows' => $legacyInstallmentRows,
            'legacy_balance_total' => round($legacyBalanceTotal, 2),
            'legacy_retained_total' => round($legacyRetainedTotal, 2),
            'technologies' => $technologies,
            'filters' => [
                'academic_year' => $academicYear, 'installment_no' => $installmentNo,
                'balance_status' => $balanceStatus, 'technology_id' => $technologyId,
                'shift' => $shift, 'search' => $search,
            ],
        ];
    }

    public static function exportStudentInstallmentBalanceCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', ?callable $onPrepared = null): void {
        $filters['limit'] = 20000;
        $report = self::getStudentInstallmentBalanceReport($conn, $institutionId, $sessionId, $filters, $instTz);
        $currencyCode = defined('INST_CURRENCY_CODE') && INST_CURRENCY_CODE !== '' ? INST_CURRENCY_CODE : 'PKR';
        $safe = static function ($value): string {
            $value = (string)$value;
            return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
        };

        if ($onPrepared !== null) $onPrepared();
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="student_installment_balances_' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-store, no-cache');
        header('Pragma: no-cache');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Student', 'Roll No', 'Program', 'Class', 'Shift', 'Admission Type', 'Academic Year', 'Installment #', 'Schedule Source', 'Due Date', 'Fee Heads', 'Gross (' . $currencyCode . ')', 'Discount (' . $currencyCode . ')', 'Payable (' . $currencyCode . ')', 'Paid (' . $currencyCode . ')', 'Balance (' . $currencyCode . ')', 'Status', 'Session']);
        foreach ($report['rows'] as $row) {
            fputcsv($out, [
                $safe($row['student_name']), $safe($row['roll_no']), $safe($row['program_name'] ?? ''), $safe($row['class_name'] ?? ''),
                $safe($row['shift'] ?? ''), $safe($row['admission_type'] ?? ''), $row['academic_year_no'] ?? '', $row['installment_no'],
                match ($row['source']) { 'configured_schedule' => 'Configured Schedule', 'invoice_installment' => 'Invoice Installment', default => 'Split Title Fallback' }, $row['due_date'], $safe($row['fee_heads'] ?? ''),
                number_format($row['gross_amount'], 2, '.', ''), number_format($row['discount_amount'], 2, '.', ''),
                number_format($row['payable_amount'], 2, '.', ''), number_format($row['paid_amount'], 2, '.', ''),
                number_format($row['balance'], 2, '.', ''), strtoupper($row['balance_status']), $safe($row['session_name'] ?? ''),
            ]);
        }
        fputcsv($out, []);
        fputcsv($out, ['SUMMARY', $report['unique_students'] . ' students', '', '', '', '', '', $report['total_installments'] . ' installments', '', '', '', number_format($report['gross_amount'], 2, '.', ''), number_format($report['discount_amount'], 2, '.', ''), number_format($report['gross_amount'] - $report['discount_amount'], 2, '.', ''), number_format($report['paid_amount'], 2, '.', ''), number_format($report['outstanding_amount'], 2, '.', ''), '', '']);
        if ($report['legacy_year_rows'] || $report['legacy_installment_rows']) {
            fputcsv($out, []);
            fputcsv($out, ['FOXPRO HISTORICAL SNAPSHOT', '', '', '', '', '', '', '', 'Audit only; excluded from live invoice totals', '', '', '', '', '', '', '', '', '']);
            fputcsv($out, ['Student', 'Roll No', 'Program', 'Class', 'Shift', '', 'Academic Year', 'Installment #', 'Historical Record', 'Legacy Date', 'Challan', 'Annual Ceiling', 'Retained Credit', 'Recorded Paid', 'Paid Amount', 'Legacy Balance', 'Status', 'Payment Audit']);
            foreach ($report['legacy_year_rows'] as $row) {
                fputcsv($out, [$safe($row['student_name']), $safe($row['roll_no'] ?: $row['legacy_roll_no']), $safe($row['program_name']), $safe($row['class_name']), $safe($row['shift']), '', $row['academic_year_no'], '', 'Annual Balance', '', '', number_format($row['annual_ceiling'], 2, '.', ''), number_format($row['retained_credit'], 2, '.', ''), number_format($row['recorded_paid'], 2, '.', ''), '', number_format($row['balance_amount'], 2, '.', ''), strtoupper($row['balance_status']), '']);
            }
            foreach ($report['legacy_installment_rows'] as $row) {
                $audit = trim(implode(' ', array_filter([$row['payment_date'], $row['payment_time'], $row['cashier_code']])));
                fputcsv($out, [$safe($row['student_name']), $safe($row['roll_no'] ?: $row['legacy_roll_no']), $safe($row['program_name']), $safe($row['class_name']), $safe($row['shift']), '', $row['academic_year_no'], $row['installment_no'], 'Installment Slot', $row['legacy_date'] ?? '', $safe($row['challan_number'] ?? ''), '', '', '', number_format($row['paid_amount'], 2, '.', ''), '', strtoupper($row['balance_status']), $safe($audit)]);
            }
        }
        fclose($out);
        exit;
    }

    /**
     * Auxiliary and board/exam charge register inspired by FoxPro other_fee ledgers.
     */
    public static function getOtherFeeReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array {
        try {
            $now = new DateTimeImmutable('now', new DateTimeZone($instTz));
        } catch (Exception $e) {
            $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi'));
        }
        $isDate = static function ($value): bool {
            if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            return $date !== false && $date->format('Y-m-d') === $value;
        };
        $startDate = $isDate($filters['start_date'] ?? null) ? $filters['start_date'] : $now->modify('first day of this month')->format('Y-m-d');
        $endDate = $isDate($filters['end_date'] ?? null) ? $filters['end_date'] : $now->modify('last day of this month')->format('Y-m-d');
        if ($startDate > $endDate) [$startDate, $endDate] = [$endDate, $startDate];
        $requestedCategory = $filters['category'] ?? 'all';
        $category = in_array($requestedCategory, ['all', 'other_auxiliary', 'sbte_board'], true) ? $requestedCategory : 'all';
        $requestedBalanceStatus = $filters['balance_status'] ?? 'all';
        $balanceStatus = in_array($requestedBalanceStatus, ['all', 'paid', 'partial', 'unpaid', 'overdue'], true) ? $requestedBalanceStatus : 'all';
        $technologyId = max(0, (int)($filters['technology_id'] ?? 0));
        $requestedShift = $filters['shift'] ?? 'all';
        $shift = in_array($requestedShift, array_merge(['all'], AcademicShiftService::names($conn, $institutionId, true)), true) ? $requestedShift : 'all';
        $academicYear = trim((string)($filters['academic_year'] ?? 'all'));
        if ($academicYear === '') $academicYear = 'all';
        $search = substr(trim((string)($filters['search'] ?? '')), 0, 100);
        $rowLimit = isset($filters['limit']) ? max(1, min(20000, (int)$filters['limit'])) : 1000;

        $where = ['i.institution_id = ?', 'COALESCE(i.issued_at, i.created_at) >= ? AND COALESCE(i.issued_at, i.created_at) < DATE_ADD(?, INTERVAL 1 DAY)'];
        $params = [$institutionId, $startDate, $endDate];
        $types = 'iss';
        if ($sessionId !== null && $sessionId > 0) {
            $where[] = 'i.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        if ($technologyId > 0) {
            $where[] = 's.technology_id = ?';
            $params[] = $technologyId;
            $types .= 'i';
        }
        if ($shift !== 'all') {
            $where[] = 's.shift = ?';
            $params[] = $shift;
            $types .= 's';
        }
        $ayResolved = self::resolveClassYearFilter($academicYear);
        if ($ayResolved['is_filtered']) {
            if ($ayResolved['year_no'] === 1) {
                $where[] = "(i.academic_year_no = 1 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%1st%' OR s.class_name LIKE '%first%' OR s.class_name LIKE '%Year 1%' OR s.class_name = '1')))";
            } elseif ($ayResolved['year_no'] === 2) {
                $where[] = "(i.academic_year_no = 2 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%2nd%' OR s.class_name LIKE '%second%' OR s.class_name LIKE '%Year 2%' OR s.class_name = '2')))";
            } elseif ($ayResolved['year_no'] === 3) {
                $where[] = "(i.academic_year_no = 3 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%3rd%' OR s.class_name LIKE '%third%' OR s.class_name LIKE '%Year 3%' OR s.class_name = '3')))";
            } else {
                $where[] = "s.class_name = ?";
                $params[] = $ayResolved['class_name'];
                $types .= 's';
            }
        }
        $sql = "
            SELECT i.id AS invoice_id, i.consumer_number, DATE(COALESCE(i.issued_at, i.created_at)) AS issue_date, i.due_date,
                   i.title AS invoice_title, i.total_amount AS invoice_total,
                   COALESCE(i.discount_amount, 0) AS invoice_discount, COALESCE(i.paid_amount, 0) AS invoice_paid,
                   s.id AS student_id, s.name AS student_name, s.roll_no, s.class_name, s.shift,
                   s.technology_id, COALESCE(t.name, d.name, 'N/A') AS program_name, sess.name AS session_name,
                   fii.id AS item_id, fii.fee_head_code, fii.fee_head_title, fii.category_type,
                   fii.amount AS item_amount, COALESCE(fii.discount_amount, 0) AS item_discount,
                   COALESCE(fii.paid_amount, 0) AS item_paid, fii.sort_order
            FROM fee_invoices i
            JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
            LEFT JOIN academic_sessions sess ON sess.id = i.session_id AND sess.institution_id = i.institution_id
            LEFT JOIN technologies t ON t.id = s.technology_id AND EXISTS (
                SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = i.institution_id
            )
            LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = i.institution_id
            LEFT JOIN fee_invoice_items fii ON fii.invoice_id = i.id AND fii.institution_id = i.institution_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY COALESCE(i.issued_at, i.created_at) DESC, i.id DESC, fii.sort_order ASC, fii.id ASC";
        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare other fee register.');
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rawRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $invoices = [];
        foreach ($rawRows as $raw) {
            $invoiceId = (int)$raw['invoice_id'];
            if (!isset($invoices[$invoiceId])) $invoices[$invoiceId] = ['header' => $raw, 'items' => []];
            if ($raw['item_id'] !== null) $invoices[$invoiceId]['items'][] = $raw;
        }

        $rows = [];
        foreach ($invoices as $invoice) {
            $header = $invoice['header'];
            $items = $invoice['items'];
            if (!$items) {
                $legacyCategory = FeeCatalogService::classifyFeeCategory((string)$header['invoice_title']);
                if (!in_array($legacyCategory, ['other_auxiliary', 'sbte_board'], true)) continue;
                $items[] = array_merge($header, [
                    'fee_head_code' => '', 'fee_head_title' => $header['invoice_title'], 'category_type' => $legacyCategory,
                    'item_amount' => (float)$header['invoice_total'] + (float)$header['invoice_discount'],
                    'item_discount' => (float)$header['invoice_discount'], 'item_paid' => (float)$header['invoice_paid'],
                    'source' => 'legacy_title_fallback',
                ]);
            } else {
                $hasStoredAllocation = false;
                $itemTotal = 0.0;
                foreach ($items as $item) {
                    $itemTotal += (float)$item['item_amount'];
                    if ((float)$item['item_discount'] > 0.005 || (float)$item['item_paid'] > 0.005) $hasStoredAllocation = true;
                }
                $needsProportionalAllocation = !$hasStoredAllocation
                    && ((float)$header['invoice_discount'] > 0.005 || (float)$header['invoice_paid'] > 0.005);
                $allocatedDiscount = $allocatedPaid = 0.0;
                foreach ($items as $index => &$item) {
                    $item['source'] = $needsProportionalAllocation ? 'proportional_header' : 'stored_item';
                    if (!$needsProportionalAllocation) continue;
                    $ratio = $itemTotal > 0.005 ? (float)$item['item_amount'] / $itemTotal : 1 / max(1, count($items));
                    $isLast = $index === count($items) - 1;
                    $item['item_discount'] = $isLast ? max(0.0, (float)$header['invoice_discount'] - $allocatedDiscount) : round($ratio * (float)$header['invoice_discount'], 2);
                    $item['item_paid'] = $isLast ? max(0.0, (float)$header['invoice_paid'] - $allocatedPaid) : round($ratio * (float)$header['invoice_paid'], 2);
                    $allocatedDiscount += (float)$item['item_discount'];
                    $allocatedPaid += (float)$item['item_paid'];
                }
                unset($item);
            }

            foreach ($items as $item) {
                $itemCategory = (string)$item['category_type'];
                if (!in_array($itemCategory, ['other_auxiliary', 'sbte_board'], true)) continue;
                if ($category !== 'all' && $itemCategory !== $category) continue;
                $haystack = implode(' ', [$item['student_name'], $item['roll_no'], $item['consumer_number'], $item['invoice_id'], $item['fee_head_code'], $item['fee_head_title']]);
                if ($search !== '' && stripos($haystack, $search) === false) continue;
                $gross = (float)$item['item_amount'];
                $discount = (float)$item['item_discount'];
                $paid = (float)$item['item_paid'];
                $payable = max(0.0, $gross - $discount);
                $balance = max(0.0, $payable - $paid);
                $status = $balance <= 0.005 ? 'paid' : ($paid > 0.005 ? 'partial' : (((string)$item['due_date'] < $now->format('Y-m-d')) ? 'overdue' : 'unpaid'));
                if ($balanceStatus !== 'all' && $status !== $balanceStatus) continue;
                $item['gross_amount'] = $gross;
                $item['discount_amount'] = $discount;
                $item['payable_amount'] = $payable;
                $item['paid_amount'] = $paid;
                $item['balance'] = $balance;
                $item['balance_status'] = $status;
                $rows[] = $item;
            }
        }

        $gross = $discount = $paid = $balance = 0.0;
        $students = [];
        $categoryCounts = ['other_auxiliary' => 0, 'sbte_board' => 0];
        foreach ($rows as $row) {
            $gross += $row['gross_amount'];
            $discount += $row['discount_amount'];
            $paid += $row['paid_amount'];
            $balance += $row['balance'];
            $students[(int)$row['student_id']] = true;
            $categoryCounts[$row['category_type']]++;
        }

        $technologySql = "SELECT DISTINCT t.id, t.name FROM students s JOIN technologies t ON t.id = s.technology_id JOIN departments d ON d.id = t.dept_id AND d.institution_id = s.institution_id WHERE s.institution_id = ?" . (($sessionId !== null && $sessionId > 0) ? ' AND s.session_id = ?' : '') . ' ORDER BY t.name';
        $technologyStmt = $conn->prepare($technologySql);
        if (!$technologyStmt) throw new RuntimeException('Unable to prepare other fee technology filter.');
        if ($sessionId !== null && $sessionId > 0) $technologyStmt->bind_param('ii', $institutionId, $sessionId); else $technologyStmt->bind_param('i', $institutionId);
        $technologyStmt->execute();
        $technologies = $technologyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $technologyStmt->close();

        $matchingCount = count($rows);
        return [
            'total_charges' => $matchingCount, 'unique_students' => count($students),
            'gross_amount' => round($gross, 2), 'discount_amount' => round($discount, 2),
            'paid_amount' => round($paid, 2), 'outstanding_amount' => round($balance, 2),
            'category_counts' => $categoryCounts, 'is_truncated' => $matchingCount > $rowLimit,
            'rows' => array_slice($rows, 0, $rowLimit), 'technologies' => $technologies,
            'filters' => ['start_date' => $startDate, 'end_date' => $endDate, 'category' => $category,
                'balance_status' => $balanceStatus, 'technology_id' => $technologyId, 'shift' => $shift, 'academic_year' => $academicYear, 'search' => $search],
        ];
    }

    public static function exportOtherFeeCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', ?callable $onPrepared = null): void {
        $filters['limit'] = 20000;
        $report = self::getOtherFeeReport($conn, $institutionId, $sessionId, $filters, $instTz);
        $currencyCode = defined('INST_CURRENCY_CODE') && INST_CURRENCY_CODE !== '' ? INST_CURRENCY_CODE : 'PKR';
        $safe = static function ($value): string {
            $value = (string)$value;
            return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
        };
        if ($onPrepared !== null) $onPrepared();
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="other_fee_register_' . $report['filters']['start_date'] . '_to_' . $report['filters']['end_date'] . '.csv"');
        header('Cache-Control: no-store, no-cache');
        header('Pragma: no-cache');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Invoice #', 'Consumer #', 'Issue Date', 'Due Date', 'Student', 'Roll No', 'Class', 'Program', 'Shift', 'Category', 'Fee Head', 'Source', 'Gross (' . $currencyCode . ')', 'Discount (' . $currencyCode . ')', 'Paid (' . $currencyCode . ')', 'Balance (' . $currencyCode . ')', 'Status', 'Session']);
        foreach ($report['rows'] as $row) {
            $sourceLabel = match ($row['source']) {
                'stored_item' => 'Stored Itemized Charge',
                'proportional_header' => 'Itemized Head / Proportional Header Allocation',
                default => 'Legacy Title Fallback',
            };
            fputcsv($out, [$row['invoice_id'], $safe($row['consumer_number'] ?? ''), $row['issue_date'], $row['due_date'], $safe($row['student_name']), $safe($row['roll_no']), $safe($row['class_name'] ?? ''), $safe($row['program_name'] ?? ''), $safe($row['shift'] ?? ''), FeeCatalogService::getCategoryLabel($row['category_type']), $safe($row['fee_head_title']), $sourceLabel, number_format($row['gross_amount'], 2, '.', ''), number_format($row['discount_amount'], 2, '.', ''), number_format($row['paid_amount'], 2, '.', ''), number_format($row['balance'], 2, '.', ''), strtoupper($row['balance_status']), $safe($row['session_name'] ?? '')]);
        }
        fputcsv($out, []);
        fputcsv($out, ['SUMMARY', '', '', '', '', '', '', '', '', '', '', '', number_format($report['gross_amount'], 2, '.', ''), number_format($report['discount_amount'], 2, '.', ''), number_format($report['paid_amount'], 2, '.', ''), number_format($report['outstanding_amount'], 2, '.', ''), $report['total_charges'] . ' charges', '']);
        fclose($out);
        exit;
    }

    /**
     * FoxPro Finance Reports: Daily Cash Collection Register & Audit Report
     *
     * Implements the first fee_daily-aligned collection slice with cashier audit tracking.
     * Guardrails:
     * - Only queried when active tab is daily_cash or exporting CSV.
     * - Uses fee_payments.recorded_by for cashier, joined to users tenant-scoped by institution_id.
     * - Filters by payment_date (defaults to today in institution timezone), payment_method, cashier_id, and search.
     *
     * @param mysqli $conn
     * @param int $institutionId
     * @param int|null $sessionId
     * @param array $filters ['date' => 'YYYY-MM-DD', 'payment_method' => '...', 'cashier_id' => int, 'search' => '...']
     * @param string $instTz
     * @return array
     */
    public static function getDailyCashCollectionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array {
        try {
            $tzObj = new DateTimeZone($instTz);
        } catch (Exception $e) {
            $tzObj = new DateTimeZone('Asia/Karachi');
        }
        $todayDate = (new DateTime('now', $tzObj))->format('Y-m-d');
        $targetDate = !empty($filters['date']) ? trim($filters['date']) : $todayDate;
        $search = substr(trim((string)($filters['search'] ?? '')), 0, 100);

        // Build base query
        $whereClauses = [
            "p.institution_id = ?",
            "p.status = 'captured'",
            "NOT EXISTS (SELECT 1 FROM fee_collection_reconciliation_payments fcrp WHERE fcrp.institution_id=p.institution_id AND fcrp.fee_payment_id=p.id AND fcrp.released_at IS NULL)",
            "NOT EXISTS (SELECT 1 FROM student_fee_credit_applications sca JOIN fee_collection_reconciliations fcr ON fcr.institution_id=sca.institution_id AND fcr.student_credit_id=sca.credit_id AND fcr.status='active' WHERE sca.institution_id=p.institution_id AND sca.fee_payment_id=p.id AND sca.reversed_at IS NULL)"
        ];
        $params = [$institutionId];
        $types = "i";

        // Date filter: if start_date and end_date provided and different, use range, else targetDate
        if (!empty($filters['start_date']) && !empty($filters['end_date']) && $filters['start_date'] !== $filters['end_date']) {
            $whereClauses[] = "COALESCE(p.payment_date, DATE(p.created_at)) BETWEEN ? AND ?";
            $params[] = $filters['start_date'];
            $params[] = $filters['end_date'];
            $types .= "ss";
        } else {
            $whereClauses[] = "COALESCE(p.payment_date, DATE(p.created_at)) = ?";
            $params[] = $targetDate;
            $types .= "s";
        }

        if ($sessionId !== null && $sessionId > 0) {
            $whereClauses[] = "COALESCE(p.session_id, i.session_id, s.session_id) = ?";
            $params[] = $sessionId;
            $types .= "i";
        }

        if (!empty($filters['payment_method']) && $filters['payment_method'] !== 'all') {
            $whereClauses[] = "p.payment_method = ?";
            $params[] = $filters['payment_method'];
            $types .= "s";
        }

        if (isset($filters['cashier_id']) && $filters['cashier_id'] !== '' && $filters['cashier_id'] !== null) {
            $whereClauses[] = "p.recorded_by = ?";
            $params[] = (int)$filters['cashier_id'];
            $types .= "i";
        }

        $technologyId = max(0, (int)($filters['technology_id'] ?? 0));
        if ($technologyId > 0) {
            $whereClauses[] = "s.technology_id = ?";
            $params[] = $technologyId;
            $types .= "i";
        }

        $shiftFilter = trim((string)($filters['shift'] ?? 'all'));
        if ($shiftFilter !== '' && $shiftFilter !== 'all') {
            $whereClauses[] = "s.shift = ?";
            $params[] = $shiftFilter;
            $types .= "s";
        }

        $academicYearFilter = trim((string)($filters['academic_year'] ?? 'all'));
        if ($academicYearFilter === '') $academicYearFilter = 'all';
        $ayResolved = self::resolveClassYearFilter($academicYearFilter);
        if ($ayResolved['is_filtered']) {
            if ($ayResolved['year_no'] === 1) {
                $whereClauses[] = "(i.academic_year_no = 1 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%1st%' OR s.class_name LIKE '%first%' OR s.class_name LIKE '%Year 1%' OR s.class_name = '1')))";
            } elseif ($ayResolved['year_no'] === 2) {
                $whereClauses[] = "(i.academic_year_no = 2 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%2nd%' OR s.class_name LIKE '%second%' OR s.class_name LIKE '%Year 2%' OR s.class_name = '2')))";
            } elseif ($ayResolved['year_no'] === 3) {
                $whereClauses[] = "(i.academic_year_no = 3 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%3rd%' OR s.class_name LIKE '%third%' OR s.class_name LIKE '%Year 3%' OR s.class_name = '3')))";
            } else {
                $whereClauses[] = "s.class_name = ?";
                $params[] = $ayResolved['class_name'];
                $types .= "s";
            }
        }

        if ($search !== '') {
            $searchTerm = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $whereClauses[] = "(s.name LIKE ? OR s.roll_no LIKE ? OR i.consumer_number LIKE ? OR p.transaction_ref LIKE ? OR p.notes LIKE ?)";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $types .= "sssss";
        }

        $whereSql = implode(" AND ", $whereClauses);

        $sql = "
            SELECT
                p.id AS receipt_id,
                'student_fee' AS receipt_type,
                p.amount,
                COALESCE(p.payment_date, DATE(p.created_at)) AS payment_date,
                p.created_at AS recorded_at,
                p.payment_method,
                p.transaction_ref,
                p.notes AS payment_notes,
                p.recorded_by AS cashier_id,
                COALESCE(u.name, 'System Administrator') AS cashier_name,
                COALESCE(u.username, '') AS cashier_username,
                i.id AS invoice_id,
                i.title AS invoice_title,
                i.consumer_number,
                i.challan_sequence_no,
                i.academic_year_no AS invoice_academic_year_no,
                CASE
                  WHEN a.financial_purpose = 'admission' OR fp.plan_type = 'admission' THEN 'Admission fee'
                  WHEN a.financial_purpose = 'tuition' OR fp.plan_type IN ('tuition', 'monthly', 'scholarship') THEN 'Tuition fee'
                  WHEN i.charge_scope = 'package' THEN 'Assigned package'
                  ELSE 'Other invoice'
                END AS payment_source,
                inst.challan_serial_pattern,
                s.id AS student_id,
                s.name AS student_name,
                s.roll_no,
                s.class_name,
                s.shift,
                s.technology_id,
                COALESCE(t.name, d.name, 'N/A') AS program_name,
                sess.name AS session_name
            FROM fee_payments p
            JOIN  fee_invoices i ON p.invoice_id = i.id AND i.institution_id = p.institution_id
            JOIN  students s ON i.student_id = s.id AND s.institution_id = p.institution_id
            JOIN  institutions inst ON inst.id = p.institution_id
            LEFT JOIN users u ON p.recorded_by = u.id AND u.institution_id = p.institution_id
            LEFT JOIN student_fee_plan_assignments a ON a.id = i.fee_assignment_id AND a.institution_id = i.institution_id
            LEFT JOIN fee_plans fp ON fp.id = COALESCE(a.fee_plan_id, i.fee_plan_id) AND fp.institution_id = i.institution_id
            LEFT JOIN academic_sessions sess ON p.session_id = sess.id AND sess.institution_id = p.institution_id
            LEFT JOIN technologies t ON t.id = s.technology_id AND EXISTS (
                SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = p.institution_id
            )
            LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = p.institution_id
            WHERE {$whereSql}
            ORDER BY COALESCE(p.payment_date, DATE(p.created_at)) DESC, p.created_at DESC, p.id DESC
        ";

        $rows = [];
        $totalCollected = 0.0;
        $cashTotal = 0.0;
        $bankTotal = 0.0;
        $voucherTotal = 0.0;
        $uniqueStudents = [];
        $cashierStats = [];
        $yearStats = [
            '1st Year' => ['year_label' => '1st Year', 'academic_year_no' => 1, 'count' => 0, 'cash_amount' => 0.0, 'bank_amount' => 0.0, 'total_amount' => 0.0],
            '2nd Year' => ['year_label' => '2nd Year', 'academic_year_no' => 2, 'count' => 0, 'cash_amount' => 0.0, 'bank_amount' => 0.0, 'total_amount' => 0.0],
            '3rd Year' => ['year_label' => '3rd Year', 'academic_year_no' => 3, 'count' => 0, 'cash_amount' => 0.0, 'bank_amount' => 0.0, 'total_amount' => 0.0],
        ];

        $addRow = static function (array $r) use (&$rows, &$totalCollected, &$cashTotal, &$bankTotal, &$voucherTotal, &$uniqueStudents, &$cashierStats, &$yearStats): void {
                $amt = (float)$r['amount'];
                $r['amount'] = $amt;
                $totalCollected += $amt;

                $method = strtolower($r['payment_method'] ?? 'cash');
                if ($method === 'cash') {
                    $cashTotal += $amt;
                } elseif ($method === 'voucher') {
                    $voucherTotal += $amt;
                } else {
                    $bankTotal += $amt;
                }

                if (!empty($r['student_id'])) {
                    $uniqueStudents[$r['student_id']] = true;
                }

                $cId = (int)($r['cashier_id'] ?? 0);
                $cName = $r['cashier_name'] ?? 'System Administrator';
                if (!isset($cashierStats[$cId])) {
                    $cashierStats[$cId] = [
                        'cashier_id'   => $cId,
                        'cashier_name' => $cName,
                        'count'        => 0,
                        'cash_amount'  => 0.0,
                        'bank_amount'  => 0.0,
                        'total_amount' => 0.0,
                    ];
                }
                $cashierStats[$cId]['count']++;
                $cashierStats[$cId]['total_amount'] += $amt;
                if ($method === 'cash') {
                    $cashierStats[$cId]['cash_amount'] += $amt;
                } else {
                    $cashierStats[$cId]['bank_amount'] += $amt;
                }

                $academicYearNo = null;
                if (!empty($r['invoice_academic_year_no'])) {
                    $academicYearNo = (int)$r['invoice_academic_year_no'];
                } else {
                    $cn = strtolower((string)($r['class_name'] ?? ''));
                    if (str_contains($cn, '1st') || str_contains($cn, 'first') || str_contains($cn, 'year 1') || $cn === '1') {
                        $academicYearNo = 1;
                    } elseif (str_contains($cn, '2nd') || str_contains($cn, 'second') || str_contains($cn, 'year 2') || $cn === '2') {
                        $academicYearNo = 2;
                    } elseif (str_contains($cn, '3rd') || str_contains($cn, 'third') || str_contains($cn, 'year 3') || $cn === '3') {
                        $academicYearNo = 3;
                    }
                }
                $academicYearLabel = match($academicYearNo) {
                    1 => '1st Year',
                    2 => '2nd Year',
                    3 => '3rd Year',
                    default => (!empty($r['class_name']) ? $r['class_name'] : 'N/A')
                };
                $r['academic_year_no'] = $academicYearNo;
                $r['academic_year_label'] = $academicYearLabel;
                $r['challan_number'] = FeePrintService::formatChallanSerial($r, trim((string)($r['challan_serial_pattern'] ?? '')));

                $yKey = in_array($academicYearLabel, ['1st Year', '2nd Year', '3rd Year'], true) ? $academicYearLabel : 'Other';
                if (!isset($yearStats[$yKey])) {
                    $yearStats[$yKey] = [
                        'year_label'        => $yKey,
                        'academic_year_no'  => $academicYearNo,
                        'count'             => 0,
                        'cash_amount'       => 0.0,
                        'bank_amount'       => 0.0,
                        'total_amount'      => 0.0,
                    ];
                }
                $yearStats[$yKey]['count']++;
                $yearStats[$yKey]['total_amount'] += $amt;
                if ($method === 'cash') {
                    $yearStats[$yKey]['cash_amount'] += $amt;
                } else {
                    $yearStats[$yKey]['bank_amount'] += $amt;
                }

                $rows[] = $r;
        };

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) $addRow($r);
            $stmt->close();
        }

        $selectedMethod = strtolower(trim((string)($filters['payment_method'] ?? 'all')));
        if ($selectedMethod === 'all' || $selectedMethod === 'voucher') {
            $sourceWhere = ['l.institution_id=?'];
            $sourceParams = [$institutionId];
            $sourceTypes = 'i';
            if (!empty($filters['start_date']) && !empty($filters['end_date']) && $filters['start_date'] !== $filters['end_date']) {
                $sourceWhere[] = 'l.received_date BETWEEN ? AND ?';
                $sourceParams[] = $filters['start_date'];
                $sourceParams[] = $filters['end_date'];
                $sourceTypes .= 'ss';
            } else {
                $sourceWhere[] = 'l.received_date=?';
                $sourceParams[] = $targetDate;
                $sourceTypes .= 's';
            }
            if ($sessionId !== null && $sessionId > 0) { $sourceWhere[] = 'r.session_id=?'; $sourceParams[] = $sessionId; $sourceTypes .= 'i'; }
            if (isset($filters['cashier_id']) && $filters['cashier_id'] !== '' && $filters['cashier_id'] !== null) { $sourceWhere[] = 'r.created_by=?'; $sourceParams[] = (int)$filters['cashier_id']; $sourceTypes .= 'i'; }
            if ($technologyId > 0) { $sourceWhere[] = 's.technology_id=?'; $sourceParams[] = $technologyId; $sourceTypes .= 'i'; }
            if ($shiftFilter !== '' && $shiftFilter !== 'all') { $sourceWhere[] = 's.shift=?'; $sourceParams[] = $shiftFilter; $sourceTypes .= 's'; }
            if ($ayResolved['is_filtered']) {
                $yearNo = (int)($ayResolved['year_no'] ?? 0);
                if ($yearNo > 0) {
                    $ordinals = [1=>['%1st%','%first%','%Year 1%','1'],2=>['%2nd%','%second%','%Year 2%','2'],3=>['%3rd%','%third%','%Year 3%','3']][$yearNo] ?? ['', '', '', ''];
                    $sourceWhere[] = '(s.class_name LIKE ? OR s.class_name LIKE ? OR s.class_name LIKE ? OR s.class_name=?)';
                    foreach ($ordinals as $ordinal) $sourceParams[] = $ordinal;
                    $sourceTypes .= 'ssss';
                } else { $sourceWhere[] = 's.class_name=?'; $sourceParams[] = $ayResolved['class_name']; $sourceTypes .= 's'; }
            }
            if ($search !== '') {
                $sourceTerm = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
                $sourceWhere[] = '(s.name LIKE ? OR s.roll_no LIKE ? OR l.reference_no LIKE ? OR r.reason LIKE ?)';
                array_push($sourceParams, $sourceTerm, $sourceTerm, $sourceTerm, $sourceTerm);
                $sourceTypes .= 'ssss';
            }
            $sourceSql = "SELECT l.id receipt_id,'collection_reconciliation' receipt_type,l.amount,l.received_date payment_date,l.created_at recorded_at,
                    'voucher' payment_method,l.reference_no transaction_ref,r.reason payment_notes,r.created_by cashier_id,
                    COALESCE(u.name,'System Administrator') cashier_name,COALESCE(u.username,'') cashier_username,
                    NULL invoice_id,'Documented collection source' invoice_title,l.reference_no consumer_number,
                    NULL challan_sequence_no,NULL invoice_academic_year_no,
                    CASE WHEN l.source_kind='emergency_voucher' THEN 'Emergency Voucher' ELSE 'Old Local Voucher' END payment_source,
                    inst.challan_serial_pattern,s.id student_id,s.name student_name,s.roll_no,s.class_name,s.shift,s.technology_id,
                    COALESCE(t.name,d.name,'N/A') program_name,sess.name session_name
                FROM fee_collection_reconciliation_lines l
                JOIN fee_collection_reconciliations r ON r.id=l.reconciliation_id AND r.institution_id=l.institution_id AND r.status='active'
                JOIN students s ON s.id=r.student_id AND s.institution_id=r.institution_id
                JOIN institutions inst ON inst.id=l.institution_id
                LEFT JOIN users u ON u.id=r.created_by AND u.institution_id=r.institution_id
                LEFT JOIN academic_sessions sess ON sess.id=r.session_id AND sess.institution_id=r.institution_id
                LEFT JOIN technologies t ON t.id=s.technology_id AND EXISTS (SELECT 1 FROM departments td WHERE td.id=t.dept_id AND td.institution_id=l.institution_id)
                LEFT JOIN departments d ON d.id=t.dept_id AND d.institution_id=l.institution_id
                WHERE " . implode(' AND ', $sourceWhere) . ' ORDER BY l.received_date DESC,l.created_at DESC,l.id DESC';
            $sourceStmt = $conn->prepare($sourceSql);
            if (!$sourceStmt) throw new RuntimeException('Unable to prepare corrected daily collection sources.');
            $sourceStmt->bind_param($sourceTypes, ...$sourceParams);
            if (!$sourceStmt->execute()) throw new RuntimeException('Unable to load corrected daily collection sources.');
            foreach ($sourceStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $sourceRow) $addRow($sourceRow);
            $sourceStmt->close();
            usort($rows, static fn(array $a, array $b): int => strcmp((string)($b['recorded_at'] ?? ''), (string)($a['recorded_at'] ?? '')));
        }

        // Fetch distinct available cashiers for the filter dropdown
        $availableCashiers = [];
        $cashierStmt = $conn->prepare("
            SELECT DISTINCT u.id, u.name, u.username
            FROM fee_payments p
            JOIN users u ON p.recorded_by = u.id AND u.institution_id = p.institution_id
            WHERE p.institution_id = ?
            ORDER BY u.name ASC
        ");
        if ($cashierStmt) {
            $cashierStmt->bind_param("i", $institutionId);
            $cashierStmt->execute();
            $cRes = $cashierStmt->get_result();
            while ($cr = $cRes->fetch_assoc()) {
                $availableCashiers[] = [
                    'id'       => (int)$cr['id'],
                    'name'     => $cr['name'],
                    'username' => $cr['username'],
                ];
            }
            $cashierStmt->close();
        }

        // Fetch available programs / technologies for the filter dropdown
        $availableTechnologies = [];
        $techStmt = $conn->prepare("
            SELECT t.id, t.name, t.dept_id
            FROM technologies t
            JOIN departments d ON t.dept_id = d.id AND d.institution_id = ?
            ORDER BY t.name ASC
        ");
        if ($techStmt) {
            $techStmt->bind_param("i", $institutionId);
            $techStmt->execute();
            $tRes = $techStmt->get_result();
            while ($tr = $tRes->fetch_assoc()) {
                $availableTechnologies[] = [
                    'id'   => (int)$tr['id'],
                    'name' => $tr['name'],
                ];
            }
            $techStmt->close();
        }

        return [
            'target_date'            => $targetDate,
            'is_range'               => (!empty($filters['start_date']) && !empty($filters['end_date']) && $filters['start_date'] !== $filters['end_date']),
            'total_collected'        => round($totalCollected, 2),
            'cash_total'             => round($cashTotal, 2),
            'bank_total'             => round($bankTotal, 2),
            'voucher_total'          => round($voucherTotal, 2),
            'transaction_count'      => count($rows),
            'unique_students'        => count($uniqueStudents),
            'cashier_breakdown'      => array_values($cashierStats),
            'available_cashiers'     => $availableCashiers,
            'year_breakdown'         => array_values(array_filter($yearStats, fn($ys) => $ys['count'] > 0)),
            'all_year_breakdown'     => array_values($yearStats),
            'available_technologies' => $availableTechnologies,
            'rows'                   => $rows,
            'filters'                => [
                'date'               => $targetDate,
                'start_date'         => $filters['start_date'] ?? '',
                'end_date'           => $filters['end_date'] ?? '',
                'payment_method'     => $filters['payment_method'] ?? 'all',
                'cashier_id'         => $filters['cashier_id'] ?? '',
                'technology_id'      => $technologyId,
                'shift'              => $shiftFilter,
                'academic_year'      => $academicYearFilter,
                'search'             => $search,
            ]
        ];
    }

    /**
     * FoxPro Finance Reports: Export Daily Cash Collection Register CSV
     */
    public static function exportDailyCashCollectionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', string $institutionName = '', ?callable $onPrepared = null): void {
        $report = self::getDailyCashCollectionReport($conn, $institutionId, $sessionId, $filters, $instTz);
        $dateStr = $report['target_date'];
        $safe = static function ($value): string {
            $value = (string)$value;
            return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
        };

        // Resolve institution-configured currency code
        $currencyCode = 'PKR';
        if (defined('INST_CURRENCY_CODE') && !empty(INST_CURRENCY_CODE)) {
            $currencyCode = INST_CURRENCY_CODE;
        } else {
            $cStmt = $conn->prepare("SELECT currency_code FROM institutions WHERE id = ?");
            if ($cStmt) {
                $cStmt->bind_param("i", $institutionId);
                $cStmt->execute();
                $cRes = $cStmt->get_result();
                if ($cRow = $cRes->fetch_assoc()) {
                    if (!empty($cRow['currency_code'])) {
                        $currencyCode = trim($cRow['currency_code']);
                    }
                }
                $cStmt->close();
            }
        }

        if ($onPrepared !== null) $onPrepared();
        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="daily_cash_register_' . $dateStr . '.csv"');
        header('Cache-Control: no-store, no-cache');
        header('Pragma: no-cache');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Receipt #', 'Date', 'Time Recorded', 'Challan / Consumer #', 'Student Name', 'Roll No', 'Class / Program', 'Shift', 'Source', 'Payment Method', 'Transaction Ref', 'Payment Remarks', 'Cashier / Operator', 'Amount (' . $currencyCode . ')']);

        foreach ($report['rows'] as $r) {
            $recTime = !empty($r['recorded_at']) ? date('h:i A', strtotime($r['recorded_at'])) : '';
            fputcsv($out, [
                $r['receipt_id'],
                $r['payment_date'],
                $recTime,
                $safe($r['consumer_number'] ?? ('INV-' . $r['invoice_id'])),
                $safe($r['student_name']),
                $safe($r['roll_no']),
                $safe(trim(($r['program_name'] !== 'N/A' ? $r['program_name'] . ' - ' : '') . ($r['academic_year_label'] ?? $r['class_name'] ?? ''))),
                $safe($r['shift'] ?? ''),
                $safe($r['payment_source'] ?? 'Other invoice'),
                $safe(ucfirst($r['payment_method'] ?? 'cash')),
                $safe($r['transaction_ref'] ?? ''),
                $safe($r['payment_notes'] ?? ''),
                $safe($r['cashier_name'] ?? 'System Administrator'),
                number_format($r['amount'], 2, '.', '')
            ]);
        }

        // Summary rows keep the same 14-column shape as the payment register.
        fputcsv($out, []);
        fputcsv($out, ['SUMMARY', '', '', '', '', '', '', '', '', '', '', '', 'Cash Total (' . $currencyCode . ')', number_format($report['cash_total'], 2, '.', '')]);
        fputcsv($out, ['Total Transactions: ' . count($report['rows']), '', '', '', '', '', '', '', '', '', '', '', 'Bank Total (' . $currencyCode . ')', number_format($report['bank_total'], 2, '.', '')]);
        fputcsv($out, ['Unique Students: ' . (int)$report['unique_students'], '', '', '', '', '', '', '', '', '', '', '', 'Grand Total (' . $currencyCode . ')', number_format($report['total_collected'], 2, '.', '')]);

        fclose($out);
        exit;
    }

    /**
     * FoxPro Legacy Parity: Dedicated Concession / Freeship Tier Register
     *
     * Reverse-engineered from FoxPro exemption.scx, exemption1.frx, fee.dbf, and addmition.dbf.
     * Features:
     * 1. 100% itemized discount authority: uses stored `fee_invoice_items.discount_amount` directly
     *    and marks non-itemized invoices as `Approximate (Legacy Header Fallback)` to prevent double-counting.
     * 2. Institution-configurable concession categorization (Full Freeship, Half Concession, Quarter Concession,
     *    Re-Admission, Sibling, Staff Child, Custom/Other) without hardcoded JPI policy.
     * 3. Calculates exact Gross Billed, Discount Granted, Net Payable, Paid Amount, and Balance.
     * 4. Multi-tenant isolation by institution_id on all operations.
     * 5. Filters: session_id, technology_id, shift, academic_year (1, 2, 3), concession_category, status, search.
     *
     * @param mysqli $conn
     * @param int $institutionId
     * @param int|null $sessionId
     * @param array $filters
     * @param string $instTz
     * @return array
     */
    public static function getConcessionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array {
        try {
            $now = new DateTimeImmutable('now', new DateTimeZone($instTz));
        } catch (Exception $e) {
            $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi'));
        }

        $todayDate = $now->format('Y-m-d');
        $technologyId = max(0, (int)($filters['technology_id'] ?? 0));
        $requestedShift = $filters['shift'] ?? 'all';
        $shift = in_array($requestedShift, array_merge(['all'], AcademicShiftService::names($conn, $institutionId, true)), true) ? $requestedShift : 'all';
        $academicYearFilter = (string)($filters['academic_year'] ?? 'all');
        $categoryFilter = strtolower(trim((string)($filters['concession_category'] ?? ($filters['category'] ?? 'all'))));
        $statusFilter = strtolower(trim((string)($filters['status'] ?? 'all')));
        $search = substr(trim((string)($filters['search'] ?? '')), 0, 100);
        $rowLimit = isset($filters['limit']) ? max(1, min(20000, (int)$filters['limit'])) : 1000;
        // Tier and status are derived from item allocations, so scan before applying the display cap.
        $scanLimit = 20000;

        // Fetch active concession policies configured for this tenant
        $policies = [];
        $pStmt = $conn->prepare("SELECT id, fee_plan_id, name, discount_type, discount_value, reason FROM fee_concession_policies WHERE institution_id = ? AND is_active = 1");
        if ($pStmt) {
            $pStmt->bind_param("i", $institutionId);
            $pStmt->execute();
            $pRes = $pStmt->get_result();
            while ($pRow = $pRes->fetch_assoc()) {
                $policies[(int)$pRow['fee_plan_id']] = $pRow;
            }
            $pStmt->close();
        }

        // Available technologies for filtering
        $availableTechnologies = [];
        $techStmt = $conn->prepare("
            SELECT DISTINCT t.id, t.name, t.code, d.name as department_name
            FROM technologies t
            JOIN departments d ON t.dept_id = d.id AND d.institution_id = ?
            ORDER BY t.name ASC
        ");
        if ($techStmt) {
            $techStmt->bind_param("i", $institutionId);
            $techStmt->execute();
            $techRes = $techStmt->get_result();
            while ($tRow = $techRes->fetch_assoc()) {
                $availableTechnologies[] = $tRow;
            }
            $techStmt->close();
        }

        // Build main concession query
        $whereClauses = [
            "i.institution_id = ?",
            "(i.discount_amount > 0 OR (it_agg.item_discount IS NOT NULL AND it_agg.item_discount > 0) OR fp.plan_type = 'scholarship')"
        ];
        $params = [$institutionId, $institutionId];
        $types = "ii";

        if ($sessionId !== null && $sessionId > 0) {
            $whereClauses[] = "i.session_id = ?";
            $params[] = $sessionId;
            $types .= "i";
        }

        if ($technologyId > 0) {
            $whereClauses[] = "s.technology_id = ?";
            $params[] = $technologyId;
            $types .= "i";
        }

        if ($shift !== 'all') {
            $whereClauses[] = "s.shift = ?";
            $params[] = $shift;
            $types .= "s";
        }

        $ayResolved = self::resolveClassYearFilter($academicYearFilter);
        if ($ayResolved['is_filtered']) {
            if ($ayResolved['year_no'] === 1) {
                $whereClauses[] = "(i.academic_year_no = 1 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%1st%' OR s.class_name LIKE '%first%' OR s.class_name LIKE '%Year 1%' OR s.class_name = '1')))";
            } elseif ($ayResolved['year_no'] === 2) {
                $whereClauses[] = "(i.academic_year_no = 2 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%2nd%' OR s.class_name LIKE '%second%' OR s.class_name LIKE '%Year 2%' OR s.class_name = '2')))";
            } elseif ($ayResolved['year_no'] === 3) {
                $whereClauses[] = "(i.academic_year_no = 3 OR (i.academic_year_no IS NULL AND (s.class_name LIKE '%3rd%' OR s.class_name LIKE '%third%' OR s.class_name LIKE '%Year 3%' OR s.class_name = '3')))";
            } else {
                $whereClauses[] = "s.class_name = ?";
                $params[] = $ayResolved['class_name'];
                $types .= "s";
            }
        }

        if ($search !== '') {
            $searchTerm = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $whereClauses[] = "(s.name LIKE ? OR s.roll_no LIKE ? OR i.consumer_number LIKE ? OR i.title LIKE ? OR i.discount_reason LIKE ?)";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $types .= "sssss";
        }

        $whereSql = implode(" AND ", $whereClauses);

        $sql = "
            SELECT
                i.id AS invoice_id,
                i.institution_id,
                i.session_id,
                i.student_id,
                i.fee_plan_id,
                i.title AS invoice_title,
                i.due_date,
                i.total_amount AS invoice_total_amount,
                i.discount_amount AS invoice_discount_amount,
                i.discount_reason,
                i.paid_amount AS invoice_paid_amount,
                i.status AS invoice_status,
                i.consumer_number,
                i.challan_sequence_no,
                i.academic_year_no,
                i.created_at,
                fp.plan_type,
                fp.short_code AS plan_short_code,
                fp.name AS plan_name,
                s.name AS student_name,
                s.roll_no AS student_roll_no,
                s.father_name,
                s.class_name,
                s.shift,
                s.technology_id,
                t.name AS technology_name,
                t.code AS technology_code,
                d.name AS department_name,
                sess.session_name,
                fe.id AS exemption_id,
                fe.reason AS exemption_reason,
                fe.authority_reference AS exemption_reference,
                fe.external_reference AS exemption_external_reference,
                fe.approved_at AS exemption_approved_at,
                approver.name AS exemption_approved_by,
                it_agg.item_count,
                it_agg.item_gross,
                it_agg.item_discount,
                it_agg.item_paid,
                it_agg.fee_heads_list
            FROM fee_invoices i
            INNER JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
            LEFT JOIN fee_plans fp ON fp.id = i.fee_plan_id AND fp.institution_id = i.institution_id
            LEFT JOIN academic_sessions sess ON i.session_id = sess.id AND sess.institution_id = i.institution_id
            LEFT JOIN technologies t ON t.id = s.technology_id AND EXISTS (
                SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = i.institution_id
            )
            LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = i.institution_id
            LEFT JOIN fee_exemptions fe ON fe.institution_id = i.institution_id
                AND fe.student_id = i.student_id AND fe.session_id = i.session_id AND fe.status = 'approved'
            LEFT JOIN users approver ON approver.id = fe.approved_by_user_id AND approver.institution_id = fe.institution_id
            LEFT JOIN (
                SELECT
                    invoice_id,
                    COUNT(*) AS item_count,
                    SUM(amount) AS item_gross,
                    SUM(discount_amount) AS item_discount,
                    SUM(paid_amount) AS item_paid,
                    GROUP_CONCAT(CONCAT(fee_head_title, ' (Rs.', amount, ')') SEPARATOR ', ') AS fee_heads_list
                FROM fee_invoice_items
                WHERE institution_id = ?
                GROUP BY invoice_id
            ) it_agg ON i.id = it_agg.invoice_id
            WHERE {$whereSql}
            ORDER BY i.created_at DESC, i.id DESC
            LIMIT ?
        ";

        $params[] = $scanLimit;
        $types .= "i";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log("FeeReportService::getConcessionReport query preparation failed: " . $conn->error);
            return [
                'status'                 => 'error',
                'message'                => 'Failed to prepare concession report query.',
                'total_students'         => 0,
                'total_invoices'         => 0,
                'total_gross'            => 0.0,
                'total_discount'         => 0.0,
                'total_net_payable'      => 0.0,
                'total_paid'             => 0.0,
                'total_balance'          => 0.0,
                'tier_breakdown'         => [],
                'year_breakdown'         => [],
                'available_technologies' => $availableTechnologies,
                'available_categories'   => [],
                'rows'                   => [],
                'historical_concessions' => [],
                'filters'                => $filters
            ];
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $rows = [];
        $uniqueStudents = [];
        $totalGross = 0.0;
        $totalDiscount = 0.0;
        $totalNetPayable = 0.0;
        $totalPaid = 0.0;
        $totalBalance = 0.0;
        $matchedInvoiceCount = 0;

        $tierStats = [
            'exempted'   => ['key' => 'exempted', 'label' => 'Authority Exempted (100%)', 'count' => 0, 'discount' => 0.0, 'badge' => 'success'],
            'full'        => ['key' => 'full', 'label' => 'Full Concession (75%)', 'count' => 0, 'discount' => 0.0, 'badge' => 'danger'],
            'half'        => ['key' => 'half', 'label' => 'Half Concession (50%)', 'count' => 0, 'discount' => 0.0, 'badge' => 'warning'],
            'quarter'     => ['key' => 'quarter', 'label' => 'Quarter Concession (25%)', 'count' => 0, 'discount' => 0.0, 'badge' => 'info'],
            'readmission' => ['key' => 'readmission', 'label' => 'Re-Admission Concession', 'count' => 0, 'discount' => 0.0, 'badge' => 'secondary'],
            'sibling'     => ['key' => 'sibling', 'label' => 'Sibling Concession', 'count' => 0, 'discount' => 0.0, 'badge' => 'success'],
            'staff'       => ['key' => 'staff', 'label' => 'Staff Child Concession', 'count' => 0, 'discount' => 0.0, 'badge' => 'primary'],
            'other'       => ['key' => 'other', 'label' => 'Custom / Other Concession', 'count' => 0, 'discount' => 0.0, 'badge' => 'dark'],
        ];

        $yearStats = [
            1 => ['year' => 1, 'label' => '1st Year', 'count' => 0, 'discount' => 0.0, 'gross' => 0.0, 'paid' => 0.0, 'balance' => 0.0],
            2 => ['year' => 2, 'label' => '2nd Year', 'count' => 0, 'discount' => 0.0, 'gross' => 0.0, 'paid' => 0.0, 'balance' => 0.0],
            3 => ['year' => 3, 'label' => '3rd Year', 'count' => 0, 'discount' => 0.0, 'gross' => 0.0, 'paid' => 0.0, 'balance' => 0.0],
        ];

        $availableCategories = [
            ['key' => 'all', 'label' => 'All Categories'],
            ['key' => 'exempted', 'label' => 'Authority Exempted (100%)'],
            ['key' => 'full', 'label' => 'Full Concession (75%)'],
            ['key' => 'half', 'label' => 'Half Concession (50%)'],
            ['key' => 'quarter', 'label' => 'Quarter Concession (25%)'],
            ['key' => 'readmission', 'label' => 'Re-Admission'],
            ['key' => 'sibling', 'label' => 'Sibling Concession'],
            ['key' => 'staff', 'label' => 'Staff Child'],
            ['key' => 'other', 'label' => 'Custom / Other'],
        ];

        while ($r = $res->fetch_assoc()) {
            $itemCount = (int)($r['item_count'] ?? 0);
            $itemGross = (float)($r['item_gross'] ?? 0.0);
            $itemDiscount = (float)($r['item_discount'] ?? 0.0);
            $itemPaid = (float)($r['item_paid'] ?? 0.0);
            $invTotal = (float)$r['invoice_total_amount'];
            $invDiscount = (float)$r['invoice_discount_amount'];
            $invPaid = (float)$r['invoice_paid_amount'];

            // Evaluate authority and values
            $isScholarshipPlan = (($r['plan_type'] ?? '') === 'scholarship');

            if ($isScholarshipPlan) {
                $discount = 0.0;
                $gross = $itemGross > 0 ? $itemGross : $invTotal;
                $netPayable = $invTotal;
                $paid = $itemPaid > 0 ? $itemPaid : $invPaid;
                $balance = max(0.0, $netPayable - $paid);
                $authority = 'scholarship_package';
                $isApproximate = false;
                $authorityLabel = 'Scholarship Package';
                $authorityBadge = 'primary';
            } elseif ($itemCount > 0 && $itemDiscount > 0) {
                // Itemized discount authority: stored line-item discounts take precedence
                $discount = $itemDiscount;
                $gross = $itemGross;
                $netPayable = max(0.0, $gross - $discount);
                $paid = $itemPaid;
                $balance = max(0.0, $netPayable - $paid);
                $authority = 'stored_item';
                $isApproximate = false;
                $authorityLabel = 'Stored Item Allocation';
                $authorityBadge = 'success';
            } elseif ($itemCount > 0 && $itemDiscount == 0 && $invDiscount > 0) {
                // Header discount on itemized invoice
                $discount = $invDiscount;
                $gross = $itemGross;
                $netPayable = max(0.0, $gross - $discount);
                $paid = $itemPaid > 0 ? $itemPaid : $invPaid;
                $balance = max(0.0, $netPayable - $paid);
                $authority = 'header_fallback';
                $isApproximate = true;
                $authorityLabel = 'Approximate (Header Fallback)';
                $authorityBadge = 'warning';
            } else {
                // Legacy non-itemized invoice: total_amount in invoice header is net payable
                $discount = $invDiscount;
                $gross = $invTotal + $discount;
                $netPayable = $invTotal;
                $paid = $invPaid;
                $balance = max(0.0, $netPayable - $paid);
                $authority = 'legacy_fallback';
                $isApproximate = true;
                $authorityLabel = 'Approximate (Legacy Fallback)';
                $authorityBadge = 'secondary';
            }

            // Derive Academic Year
            $yearNo = !empty($r['academic_year_no']) ? (int)$r['academic_year_no'] : null;
            if (!$yearNo) {
                $cn = strtolower($r['class_name'] ?? '');
                if (str_contains($cn, '1st') || str_contains($cn, 'first') || str_contains($cn, 'year 1') || $cn === '1') {
                    $yearNo = 1;
                } elseif (str_contains($cn, '2nd') || str_contains($cn, 'second') || str_contains($cn, 'year 2') || $cn === '2') {
                    $yearNo = 2;
                } elseif (str_contains($cn, '3rd') || str_contains($cn, 'third') || str_contains($cn, 'year 3') || $cn === '3') {
                    $yearNo = 3;
                } else {
                    $yearNo = 1;
                }
            }

            // Tier Categorization
            $ratio = $gross > 0 ? round($discount / $gross, 4) : 0.0;
            $linkedPolicy = $policies[(int)$r['fee_plan_id']] ?? null;
            $combinedText = strtolower(trim(($r['discount_reason'] ?? '') . ' ' . ($r['invoice_title'] ?? '') . ' ' . ($r['plan_name'] ?? '') . ' ' . ($r['plan_short_code'] ?? '') . ' ' . ($linkedPolicy['name'] ?? '') . ' ' . ($linkedPolicy['reason'] ?? '')));

            if (!empty($r['exemption_id'])) {
                $tierKey = 'exempted';
                $tierLabel = 'Authority Exempted (100%)';
                $tierBadge = 'success';
                $authority = 'approved_exemption';
                $authorityLabel = trim((string)($r['exemption_approved_by'] ?? 'Authorized approver'));
                $authorityBadge = 'success';
                $isApproximate = false;
            } elseif ($isScholarshipPlan && str_contains($combinedText, 'ff')) {
                $tierKey = 'full';
                $tierLabel = 'Full Freeship';
                $tierBadge = 'danger';
            } elseif ($isScholarshipPlan && str_contains($combinedText, 'hf')) {
                $tierKey = 'half';
                $tierLabel = 'Half Freeship';
                $tierBadge = 'warning';
            } elseif ($isScholarshipPlan && str_contains($combinedText, 'qf')) {
                $tierKey = 'quarter';
                $tierLabel = 'Quarter Freeship';
                $tierBadge = 'info';
            } elseif (str_contains($combinedText, 'sibling')) {
                $tierKey = 'sibling';
                $tierLabel = 'Sibling Concession';
                $tierBadge = 'success';
            } elseif (str_contains($combinedText, 'staff')) {
                $tierKey = 'staff';
                $tierLabel = 'Staff Child Concession';
                $tierBadge = 'primary';
            } elseif (str_contains($combinedText, 're-adm') || str_contains($combinedText, 'readmission') || str_contains($combinedText, 're admission')) {
                $tierKey = 'readmission';
                $tierLabel = 'Re-Admission Concession';
                $tierBadge = 'secondary';
            } elseif (($ratio >= 0.70 && $ratio <= 0.80) || $ratio >= 0.99 || str_contains($combinedText, 'full') || str_contains($combinedText, '75%') || str_contains($combinedText, '100%')) {
                $tierKey = 'full';
                $tierLabel = 'Full Concession (75%)';
                $tierBadge = 'danger';
            } elseif (($ratio >= 0.45 && $ratio <= 0.55) || str_contains($combinedText, 'half') || str_contains($combinedText, '50%')) {
                $tierKey = 'half';
                $tierLabel = 'Half Concession (50%)';
                $tierBadge = 'warning';
            } elseif (($ratio >= 0.20 && $ratio <= 0.30) || str_contains($combinedText, 'quarter') || str_contains($combinedText, '25%')) {
                $tierKey = 'quarter';
                $tierLabel = 'Quarter Concession (25%)';
                $tierBadge = 'info';
            } else {
                $tierKey = 'other';
                if (!empty($r['discount_reason'])) {
                    $tierLabel = $r['discount_reason'];
                } elseif ($linkedPolicy) {
                    $tierLabel = $linkedPolicy['name'];
                } else {
                    $tierLabel = 'Custom (' . round($ratio * 100, 1) . '%)';
                }
                $tierBadge = 'dark';
            }

            // Category filter check
            if ($categoryFilter !== 'all' && $tierKey !== $categoryFilter) {
                continue;
            }

            // Status derivation
            if (!empty($r['exemption_id'])) {
                $derivedStatus = 'exempted';
                $statusBadge = 'success';
            } elseif ($balance <= 0.0) {
                $derivedStatus = 'paid';
                $statusBadge = 'success';
            } elseif ($paid > 0.0) {
                $derivedStatus = 'partial';
                $statusBadge = 'warning';
            } else {
                $dueDate = $r['due_date'] ?? $todayDate;
                if ($dueDate < $todayDate) {
                    $derivedStatus = 'overdue';
                    $statusBadge = 'danger';
                } else {
                    $derivedStatus = 'unpaid';
                    $statusBadge = 'secondary';
                }
            }

            // Status filter check
            if ($statusFilter !== 'all' && $derivedStatus !== $statusFilter) {
                continue;
            }

            $uniqueStudents[(int)$r['student_id']] = true;
            $matchedInvoiceCount++;
            $totalGross += $gross;
            $totalDiscount += $discount;
            $totalNetPayable += $netPayable;
            $totalPaid += $paid;
            $totalBalance += $balance;

            if (isset($tierStats[$tierKey])) {
                $tierStats[$tierKey]['count']++;
                $tierStats[$tierKey]['discount'] += $discount;
            } else {
                $tierStats['other']['count']++;
                $tierStats['other']['discount'] += $discount;
            }

            if (isset($yearStats[$yearNo])) {
                $yearStats[$yearNo]['count']++;
                $yearStats[$yearNo]['discount'] += $discount;
                $yearStats[$yearNo]['gross'] += $gross;
                $yearStats[$yearNo]['paid'] += $paid;
                $yearStats[$yearNo]['balance'] += $balance;
            }

            if (count($rows) >= $rowLimit) {
                continue;
            }

            $rows[] = [
                'invoice_id'         => (int)$r['invoice_id'],
                'student_id'         => (int)$r['student_id'],
                'student_name'       => $r['student_name'] ?? 'N/A',
                'student_roll_no'    => $r['student_roll_no'] ?? 'N/A',
                'father_name'        => $r['father_name'] ?? '',
                'class_name'         => $r['class_name'] ?? '',
                'academic_year_no'   => $yearNo,
                'academic_year_label'=> $yearNo . ($yearNo === 1 ? 'st Year' : ($yearNo === 2 ? 'nd Year' : 'rd Year')),
                'shift'              => $r['shift'] ?? 'Morning',
                'technology_id'      => (int)($r['technology_id'] ?? 0),
                'program_name'       => $r['technology_name'] ?? ($r['department_name'] ?? 'N/A'),
                'technology_code'    => $r['technology_code'] ?? '',
                'session_name'       => $r['session_name'] ?? '',
                'consumer_number'    => $r['consumer_number'] ?? ('INV-' . $r['invoice_id']),
                'invoice_title'      => $r['invoice_title'] ?? '',
                'due_date'           => $r['due_date'] ?? '',
                'created_at'         => $r['created_at'] ?? '',
                'gross_amount'       => $gross,
                'discount_amount'    => $discount,
                'discount_ratio'     => $ratio,
                'discount_reason'    => $r['discount_reason'] ?? '',
                'net_payable'        => $netPayable,
                'paid_amount'        => $paid,
                'balance'            => $balance,
                'status'             => $derivedStatus,
                'status_badge'       => $statusBadge,
                'tier_key'           => $tierKey,
                'tier_label'         => $tierLabel,
                'tier_badge'         => $tierBadge,
                'authority'          => $authority,
                'authority_label'    => $authorityLabel,
                'authority_badge'    => $authorityBadge,
                'is_approximate'     => $isApproximate,
                'fee_heads_list'     => $r['fee_heads_list'] ?? '',
                'exemption_reference'=> $r['exemption_reference'] ?? '',
                'exemption_external_reference' => $r['exemption_external_reference'] ?? '',
                'exemption_reason'   => $r['exemption_reason'] ?? '',
                'exemption_approved_by' => $r['exemption_approved_by'] ?? '',
                'exemption_approved_at' => $r['exemption_approved_at'] ?? '',
            ];
        }
        $stmt->close();

        // Historical FoxPro Concessions (Retained Credits)
        $historicalConcessions = [];
        $histStmt = $conn->prepare("
            SELECT
                y.id, y.student_id, y.academic_year_no, y.annual_ceiling,
                y.recorded_paid AS recorded_total,
                y.retained_credit,
                y.balance_amount AS formula_balance,
                'fee.dbf' AS source_file,
                s.name as student_name, s.roll_no as student_roll_no, s.class_name, s.shift
            FROM fee_legacy_year_balances y
            JOIN students s ON y.student_id = s.id AND s.institution_id = y.institution_id
            WHERE y.institution_id = ? AND y.retained_credit > 0
            ORDER BY y.academic_year_no ASC, s.roll_no ASC
            LIMIT 100
        ");
        if ($histStmt) {
            $histStmt->bind_param("i", $institutionId);
            $histStmt->execute();
            $hRes = $histStmt->get_result();
            while ($hRow = $hRes->fetch_assoc()) {
                $historicalConcessions[] = $hRow;
            }
            $histStmt->close();
        }

        return [
            'status'                 => 'success',
            'total_students'         => count($uniqueStudents),
            'total_invoices'         => $matchedInvoiceCount,
            'total_gross'            => $totalGross,
            'total_discount'         => $totalDiscount,
            'total_net_payable'      => $totalNetPayable,
            'total_paid'             => $totalPaid,
            'total_balance'          => $totalBalance,
            'tier_breakdown'         => array_values($tierStats),
            'year_breakdown'         => array_values($yearStats),
            'available_technologies' => $availableTechnologies,
            'available_categories'   => $availableCategories,
            'rows'                   => $rows,
            'rows_truncated'         => $matchedInvoiceCount > count($rows),
            'historical_concessions' => $historicalConcessions,
            'filters'                => [
                'session_id'          => $sessionId,
                'technology_id'       => $technologyId,
                'shift'               => $shift,
                'academic_year'       => $academicYearFilter,
                'concession_category' => $categoryFilter,
                'status'              => $statusFilter,
                'search'              => $search,
            ]
        ];
    }

    /**
     * FoxPro Legacy Parity: Export Concession / Freeship Register CSV
     * RFC-4180 CSV export with defense-in-depth formula-injection protection.
     */
    public static function exportConcessionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', string $institutionName = 'Institution', ?callable $onPrepared = null): void {
        $filters['limit'] = 20000;
        $report = self::getConcessionReport($conn, $institutionId, $sessionId, $filters, $instTz);
        $dateStr = date('Y-m-d');

        $currencyCode = 'PKR';
        if (defined('INST_CURRENCY_CODE') && !empty(INST_CURRENCY_CODE)) {
            $currencyCode = INST_CURRENCY_CODE;
        }

        if ($onPrepared !== null) $onPrepared();
        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="concession_register_' . $dateStr . '.csv"');
        header('Cache-Control: no-store, no-cache');
        header('Pragma: no-cache');

        $out = fopen('php://output', 'w');

        // CSV Formula escaping helper
        $sanitize = function($val): string {
            $str = (string)$val;
            if (preg_match('/^[=\+\-\@\t\r]/', $str)) {
                $str = "'" . $str;
            }
            return $str;
        };

        // Header block
        fputcsv($out, ['CONCESSION / FREESHIP REGISTER & AUDIT REPORT']);
        fputcsv($out, ['Institution', $sanitize($institutionName)]);
        fputcsv($out, ['Generated At', date('Y-m-d H:i:s') . ' (' . $instTz . ')']);
        fputcsv($out, ['Total Students on Concession', $report['total_students']]);
        fputcsv($out, ['Total Gross Charges (' . $currencyCode . ')', number_format($report['total_gross'], 2, '.', '')]);
        fputcsv($out, ['Total Concessions Granted (' . $currencyCode . ')', number_format($report['total_discount'], 2, '.', '')]);
        fputcsv($out, ['Total Net Payable (' . $currencyCode . ')', number_format($report['total_net_payable'], 2, '.', '')]);
        fputcsv($out, ['Total Collected (' . $currencyCode . ')', number_format($report['total_paid'], 2, '.', '')]);
        fputcsv($out, ['Outstanding Balance (' . $currencyCode . ')', number_format($report['total_balance'], 2, '.', '')]);
        fputcsv($out, []); // Blank line

        // Data table header
        fputcsv($out, [
            'S.No.',
            'Roll No',
            'Student Name',
            'Father Name',
            'Program / Technology',
            'Shift',
            'Academic Year',
            'Challan / Consumer #',
            'Invoice Title',
            'Concession Tier',
            'Discount Reason',
            'Allocation Authority',
            'Exemption Request No.',
            'External Office Order',
            'Approved By',
            'Approved At',
            'Gross Billed (' . $currencyCode . ')',
            'Discount Granted (' . $currencyCode . ')',
            'Net Payable (' . $currencyCode . ')',
            'Paid Amount (' . $currencyCode . ')',
            'Outstanding Balance (' . $currencyCode . ')',
            'Status'
        ]);

        $sno = 1;
        foreach ($report['rows'] as $r) {
            fputcsv($out, [
                $sno++,
                $sanitize($r['student_roll_no']),
                $sanitize($r['student_name']),
                $sanitize($r['father_name']),
                $sanitize($r['program_name']),
                $sanitize($r['shift']),
                $sanitize($r['academic_year_label']),
                $sanitize($r['consumer_number']),
                $sanitize($r['invoice_title']),
                $sanitize($r['tier_label']),
                $sanitize($r['discount_reason']),
                $sanitize($r['authority_label']),
                $sanitize($r['exemption_reference'] ?? ''),
                $sanitize($r['exemption_external_reference'] ?? ''),
                $sanitize($r['exemption_approved_by'] ?? ''),
                $sanitize($r['exemption_approved_at'] ?? ''),
                number_format($r['gross_amount'], 2, '.', ''),
                number_format($r['discount_amount'], 2, '.', ''),
                number_format($r['net_payable'], 2, '.', ''),
                number_format($r['paid_amount'], 2, '.', ''),
                number_format($r['balance'], 2, '.', ''),
                strtoupper($r['status'])
            ]);
        }

        // Summary footer
        fputcsv($out, []);
        fputcsv($out, [
            'TOTALS',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            number_format($report['total_gross'], 2, '.', ''),
            number_format($report['total_discount'], 2, '.', ''),
            number_format($report['total_net_payable'], 2, '.', ''),
            number_format($report['total_paid'], 2, '.', ''),
            number_format($report['total_balance'], 2, '.', ''),
            ''
        ]);

        fclose($out);
        exit;
    }

    /**
     * Student-level fee position. Each matching student appears once and partial
     * accounts deliberately collapse into the business-facing "Outstanding" state.
     */
    public static function getStudentFeePositionReport(
        mysqli $conn,
        int $institutionId,
        ?int $sessionId = null,
        array $filters = []
    ): array {
        $requestedDateBasis = (string)($filters['date_basis'] ?? 'issue');
        $dateBasis = in_array($requestedDateBasis, ['issue', 'due', 'received'], true) ? $requestedDateBasis : 'issue';
        $startDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($filters['start_date'] ?? ''))
            ? (string)$filters['start_date'] : '';
        $endDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($filters['end_date'] ?? ''))
            ? (string)$filters['end_date'] : '';
        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }
        $requestedStatus = (string)($filters['status'] ?? 'all');
        $status = in_array($requestedStatus, ['all', 'cleared', 'outstanding'], true) ? $requestedStatus : 'all';
        $technologyId = max(0, (int)($filters['technology_id'] ?? 0));
        $requestedShift = trim((string)($filters['shift'] ?? 'all'));
        $shift = $requestedShift === '' || strtolower($requestedShift) === 'all' || mb_strlen($requestedShift) > 50
            ? 'all' : $requestedShift;
        $academicYear = trim((string)($filters['academic_year'] ?? 'all'));
        $search = trim((string)($filters['search'] ?? ''));
        try {
            $institutionTimezone = new DateTimeZone((string)($filters['timezone'] ?? 'Asia/Karachi'));
        } catch (Throwable $e) {
            $institutionTimezone = new DateTimeZone('Asia/Karachi');
        }
        $businessToday = (new DateTimeImmutable('today', $institutionTimezone))->format('Y-m-d');

        $paymentSql = "
            SELECT fp.invoice_id,
                   MIN(fp.payment_date) AS first_received_date,
                   MAX(fp.payment_date) AS last_received_date,
                   COUNT(*) AS receipt_count,
                   MAX(fp.id) AS latest_receipt_id
              FROM fee_payments fp
             WHERE fp.institution_id = ? AND fp.status = 'captured'";
        $paymentParams = [$institutionId];
        $paymentTypes = 'i';
        if ($dateBasis === 'received' && $startDate !== '') {
            $paymentSql .= ' AND fp.payment_date >= ?';
            $paymentParams[] = $startDate;
            $paymentTypes .= 's';
        }
        if ($dateBasis === 'received' && $endDate !== '') {
            $paymentSql .= ' AND fp.payment_date <= ?';
            $paymentParams[] = $endDate;
            $paymentTypes .= 's';
        }
        $paymentSql .= ' GROUP BY fp.invoice_id';

        $sql = "
            SELECT s.id AS student_id, s.roll_no, s.name AS student_name, s.father_name,
                   s.class_name, s.section, s.shift, s.technology_id,
                   COALESCE(t.name, 'Unassigned') AS technology_name,
                   COUNT(DISTINCT fi.id) AS invoice_count,
                   SUM(fi.total_amount + COALESCE(fi.discount_amount, 0)) AS gross_billed,
                   SUM(fi.discount_amount) AS discount_amount,
                   SUM(fi.total_amount) AS net_billed,
                   SUM(fi.paid_amount) AS paid_amount,
                   SUM(GREATEST(fi.total_amount - fi.paid_amount, 0)) AS outstanding_amount,
                   MIN(pay.first_received_date) AS first_received_date,
                   MAX(pay.last_received_date) AS last_received_date,
                   COALESCE(SUM(pay.receipt_count), 0) AS receipt_count,
                   MAX(pay.latest_receipt_id) AS latest_receipt_id
              FROM fee_invoices fi
              JOIN students s ON s.id = fi.student_id
                             AND s.institution_id = fi.institution_id
         LEFT JOIN departments d ON d.id = s.department_id
                                AND d.institution_id = fi.institution_id
         LEFT JOIN technologies t ON t.id = s.technology_id AND t.dept_id = d.id
         LEFT JOIN ({$paymentSql}) pay ON pay.invoice_id = fi.id
             WHERE fi.institution_id = ?
               AND fi.status NOT IN ('cancelled', 'exempted')";
        $params = array_merge($paymentParams, [$institutionId]);
        $types = $paymentTypes . 'i';

        if ($sessionId !== null && $sessionId > 0) {
            $sql .= ' AND fi.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        if ($technologyId > 0) {
            $sql .= ' AND s.technology_id = ?';
            $params[] = $technologyId;
            $types .= 'i';
        }
        if ($shift !== 'all') {
            $sql .= ' AND s.shift = ?';
            $params[] = $shift;
            $types .= 's';
        }
        if ($academicYear !== '' && strtolower($academicYear) !== 'all') {
            $sql .= ' AND s.class_name = ?';
            $params[] = $academicYear;
            $types .= 's';
        }
        if ($search !== '') {
            $needle = '%' . $search . '%';
            $sql .= ' AND (s.name LIKE ? OR s.father_name LIKE ? OR s.roll_no LIKE ? OR t.name LIKE ?)';
            array_push($params, $needle, $needle, $needle, $needle);
            $types .= 'ssss';
        }
        if ($dateBasis === 'issue' && $startDate !== '') {
            $sql .= ' AND COALESCE(fi.issued_at, fi.created_at) >= ?';
            $params[] = $startDate . ' 00:00:00';
            $types .= 's';
        }
        if ($dateBasis === 'issue' && $endDate !== '') {
            $sql .= ' AND COALESCE(fi.issued_at, fi.created_at) < DATE_ADD(?, INTERVAL 1 DAY)';
            $params[] = $endDate;
            $types .= 's';
        }
        if ($dateBasis === 'due' && $startDate !== '') {
            $sql .= ' AND fi.due_date >= ?';
            $params[] = $startDate;
            $types .= 's';
        }
        if ($dateBasis === 'due' && $endDate !== '') {
            $sql .= ' AND fi.due_date <= ?';
            $params[] = $endDate;
            $types .= 's';
        }
        if ($dateBasis === 'received' && ($startDate !== '' || $endDate !== '')) {
            $sql .= ' AND pay.invoice_id IS NOT NULL';
        }

        $sql .= ' GROUP BY s.id, s.roll_no, s.name, s.father_name, s.class_name, s.section, s.shift, s.technology_id, t.name';
        $sql .= ' ORDER BY t.name ASC, s.roll_no ASC, s.name ASC LIMIT 5000';

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare student fee position report.');
        }
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to generate student fee position report. ' . $error);
        }
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // Active annual contracts are receivables even before their first invoice exists.
        $knownStudentIds = array_fill_keys(array_map(static fn(array $row): int => (int)$row['student_id'], $rows), true);
        $contractSql = "SELECT s.id AS student_id, s.roll_no, s.name AS student_name, s.father_name,
                              s.class_name, s.section, s.shift, s.technology_id,
                              COALESCE(t.name, 'Unassigned') AS technology_name,
                              0 AS invoice_count, 0 AS gross_billed, 0 AS discount_amount,
                              0 AS net_billed, 0 AS paid_amount, 0 AS outstanding_amount,
                              NULL AS first_received_date, NULL AS last_received_date,
                              0 AS receipt_count, NULL AS latest_receipt_id
                         FROM student_fee_plan_assignments a
                         JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id
                    LEFT JOIN departments d ON d.id = s.department_id AND d.institution_id = a.institution_id
                    LEFT JOIN technologies t ON t.id = s.technology_id AND t.dept_id = d.id
                        WHERE a.institution_id = ? AND a.status = 'active'
                          AND a.contract_net_amount IS NOT NULL";
        $contractParams = [$institutionId];
        $contractTypes = 'i';
        if ($sessionId !== null && $sessionId > 0) {
            $contractSql .= ' AND a.session_id = ?';
            $contractParams[] = $sessionId;
            $contractTypes .= 'i';
        }
        if ($technologyId > 0) {
            $contractSql .= ' AND s.technology_id = ?';
            $contractParams[] = $technologyId;
            $contractTypes .= 'i';
        }
        if ($shift !== 'all') {
            $contractSql .= ' AND s.shift = ?';
            $contractParams[] = $shift;
            $contractTypes .= 's';
        }
        if ($academicYear !== '' && strtolower($academicYear) !== 'all') {
            $contractSql .= ' AND s.class_name = ?';
            $contractParams[] = $academicYear;
            $contractTypes .= 's';
        }
        if ($search !== '') {
            $needle = '%' . $search . '%';
            $contractSql .= ' AND (s.name LIKE ? OR s.father_name LIKE ? OR s.roll_no LIKE ? OR t.name LIKE ?)';
            array_push($contractParams, $needle, $needle, $needle, $needle);
            $contractTypes .= 'ssss';
        }
        $contractSql .= ' GROUP BY s.id, s.roll_no, s.name, s.father_name, s.class_name, s.section, s.shift, s.technology_id, t.name';
        $contractStmt = $conn->prepare($contractSql);
        if (!$contractStmt) throw new RuntimeException('Unable to prepare active receivables contracts.');
        $contractStmt->bind_param($contractTypes, ...$contractParams);
        if (!$contractStmt->execute()) {
            $error = $contractStmt->error;
            $contractStmt->close();
            throw new RuntimeException('Unable to load active receivables contracts. ' . $error);
        }
        foreach ($contractStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $contractRow) {
            $studentId = (int)$contractRow['student_id'];
            if (!isset($knownStudentIds[$studentId])) {
                $rows[] = $contractRow;
                $knownStudentIds[$studentId] = true;
            }
        }
        $contractStmt->close();

        // Load the complete annual account in three tenant/session-scoped bulk queries.
        // Contract totals represent the full year (including future installments), while
        // unassigned standalone invoices remain additive charges. This mirrors the
        // canonical student account summary and avoids counting legacy package invoices twice.
        $assignmentMap = $invoiceMap = $receiptMap = $transferMap = [];
        if ($rows) {
            $studentIds = array_values(array_unique(array_map(static fn(array $row): int => (int)$row['student_id'], $rows)));
            $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
            $idTypes = str_repeat('i', count($studentIds));

            $transferSql = "SELECT r.student_id, r.old_roll_number, r.new_roll_number, r.completed_at,
                       r.fee_package_change_snapshot,
                       CASE WHEN old_department.id IS NULL THEN NULL ELSE old_technology.name END AS old_technology_name,
                       CASE WHEN new_department.id IS NULL THEN NULL ELSE new_technology.name END AS new_technology_name
                  FROM student_transfer_requests r
                  JOIN student_admissions transfer_admission ON transfer_admission.id = r.admission_id
                       AND transfer_admission.institution_id = r.institution_id
             LEFT JOIN technologies old_technology ON old_technology.id = r.old_technology_id
             LEFT JOIN departments old_department ON old_department.id = old_technology.dept_id
                       AND old_department.institution_id = r.institution_id
             LEFT JOIN technologies new_technology ON new_technology.id = r.new_technology_id
             LEFT JOIN departments new_department ON new_department.id = new_technology.dept_id
                       AND new_department.institution_id = r.institution_id
                 WHERE r.institution_id = ? AND r.student_id IN ({$placeholders})
                   AND r.transfer_type = 'technology' AND r.status = 'completed'";
            $transferParams = array_merge([$institutionId], $studentIds);
            $transferTypes = 'i' . $idTypes;
            if ($sessionId !== null && $sessionId > 0) {
                $transferSql .= ' AND transfer_admission.academic_session_id = ?';
                $transferParams[] = $sessionId;
                $transferTypes .= 'i';
            }
            $transferSql .= ' ORDER BY r.completed_at DESC, r.id DESC';
            $transferStmt = $conn->prepare($transferSql);
            if (!$transferStmt) throw new RuntimeException('Unable to prepare technology-transfer report context.');
            $transferStmt->bind_param($transferTypes, ...$transferParams);
            if (!$transferStmt->execute()) {
                $error = $transferStmt->error;
                $transferStmt->close();
                throw new RuntimeException('Unable to load technology-transfer report context. ' . $error);
            }
            foreach ($transferStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $transfer) {
                $transferMap[(int)$transfer['student_id']] ??= $transfer;
            }
            $transferStmt->close();

            $assignmentSql = "SELECT a.id, a.student_id, a.financial_purpose, a.billing_mode, a.installment_count,
                       a.first_installment_amount, a.second_installment_amount, a.recurring_amount, a.interval_months, a.start_date, a.first_due_date,
                       a.discount_policy_snapshot, a.contract_gross_amount, a.contract_discount_amount,
                       a.contract_net_amount, a.status, COALESCE(sa.concession_type, 'None') AS admission_concession_type
                  FROM student_fee_plan_assignments a
             LEFT JOIN student_admissions sa ON sa.id = a.admission_id AND sa.institution_id = a.institution_id
                 WHERE a.institution_id = ? AND a.student_id IN ({$placeholders})
                   AND a.status = 'active' AND a.contract_net_amount IS NOT NULL";
            $assignmentParams = array_merge([$institutionId], $studentIds);
            $assignmentTypes = 'i' . $idTypes;
            if ($sessionId !== null && $sessionId > 0) {
                $assignmentSql .= ' AND a.session_id = ?';
                $assignmentParams[] = $sessionId;
                $assignmentTypes .= 'i';
            }
            $assignmentSql .= ' ORDER BY a.student_id, a.first_due_date, a.id';
            $assignmentStmt = $conn->prepare($assignmentSql);
            if (!$assignmentStmt) throw new RuntimeException('Unable to prepare annual fee contracts.');
            $assignmentStmt->bind_param($assignmentTypes, ...$assignmentParams);
            if (!$assignmentStmt->execute()) {
                $error = $assignmentStmt->error;
                $assignmentStmt->close();
                throw new RuntimeException('Unable to load annual fee contracts. ' . $error);
            }
            foreach ($assignmentStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $assignment) {
                $assignmentMap[(int)$assignment['student_id']][] = $assignment;
            }
            $assignmentStmt->close();

            $invoiceSql = "SELECT fi.id, fi.student_id, fi.fee_plan_id, fi.fee_assignment_id,
                       fi.installment_group_id, fi.installment_no, fi.installment_count, fi.charge_scope,
                       fi.title, COALESCE(fi.issued_at, fi.created_at) AS issue_date, fi.due_date,
                       fi.total_amount, COALESCE(fi.discount_amount, 0) AS discount_amount,
                       COALESCE(fi.paid_amount, 0) AS paid_amount, fi.status, fi.consumer_number,
                       (SELECT GROUP_CONCAT(DISTINCT linked_item.fee_assignment_id ORDER BY linked_item.sort_order)
                          FROM fee_invoice_items linked_item
                         WHERE linked_item.institution_id = fi.institution_id
                           AND linked_item.invoice_id = fi.id
                           AND linked_item.fee_assignment_id IS NOT NULL) AS linked_assignment_ids,
                       COALESCE((SELECT SUM(CASE WHEN mixed_item.fee_assignment_id IS NULL THEN mixed_item.amount ELSE 0 END)
                           FROM fee_invoice_items mixed_item
                          WHERE mixed_item.institution_id = fi.institution_id AND mixed_item.invoice_id = fi.id), 0) AS standalone_item_gross,
                       COALESCE((SELECT SUM(CASE WHEN mixed_item.fee_assignment_id IS NULL THEN mixed_item.discount_amount ELSE 0 END)
                           FROM fee_invoice_items mixed_item
                          WHERE mixed_item.institution_id = fi.institution_id AND mixed_item.invoice_id = fi.id), 0) AS standalone_item_discount,
                       COALESCE((SELECT SUM(CASE WHEN mixed_item.fee_assignment_id IS NULL THEN mixed_item.paid_amount ELSE 0 END)
                           FROM fee_invoice_items mixed_item
                          WHERE mixed_item.institution_id = fi.institution_id AND mixed_item.invoice_id = fi.id), 0) AS standalone_item_paid,
                       (TRIM(fi.title) REGEXP '^[0-9]+(st|nd|rd|th)[[:space:]]+Year[[:space:]]*-[[:space:]]*(Admission[[:space:]]*&[[:space:]]*Tuition([[:space:]]+Fee)?|Fee[[:space:]]+Package|([0-9]+(st|nd|rd|th)[[:space:]]+)?Installment|Outstanding[[:space:]]+Package[[:space:]]+Balance)$') AS is_legacy_package,
                       EXISTS (
                           SELECT 1 FROM fee_invoice_items linked_item
                            WHERE linked_item.institution_id = fi.institution_id
                              AND linked_item.invoice_id = fi.id
                              AND linked_item.fee_assignment_id IS NOT NULL
                       ) AS has_assignment_item
                  FROM fee_invoices fi
                 WHERE fi.institution_id = ? AND fi.student_id IN ({$placeholders})
                   AND fi.status NOT IN ('cancelled','exempted')";
            $invoiceParams = array_merge([$institutionId], $studentIds);
            $invoiceTypes = 'i' . $idTypes;
            if ($sessionId !== null && $sessionId > 0) {
                $invoiceSql .= ' AND fi.session_id = ?';
                $invoiceParams[] = $sessionId;
                $invoiceTypes .= 'i';
            }
            if ($dateBasis === 'issue' && $startDate !== '') {
                $invoiceSql .= ' AND COALESCE(fi.issued_at, fi.created_at) >= ?';
                $invoiceParams[] = $startDate . ' 00:00:00';
                $invoiceTypes .= 's';
            }
            if ($dateBasis === 'issue' && $endDate !== '') {
                $invoiceSql .= ' AND COALESCE(fi.issued_at, fi.created_at) < DATE_ADD(?, INTERVAL 1 DAY)';
                $invoiceParams[] = $endDate;
                $invoiceTypes .= 's';
            }
            if ($dateBasis === 'due' && $startDate !== '') {
                $invoiceSql .= ' AND fi.due_date >= ?';
                $invoiceParams[] = $startDate;
                $invoiceTypes .= 's';
            }
            if ($dateBasis === 'due' && $endDate !== '') {
                $invoiceSql .= ' AND fi.due_date <= ?';
                $invoiceParams[] = $endDate;
                $invoiceTypes .= 's';
            }
            if ($dateBasis === 'received' && ($startDate !== '' || $endDate !== '')) {
                $invoiceSql .= " AND EXISTS (SELECT 1 FROM fee_payments period_payment
                    LEFT JOIN student_fee_credit_applications period_app
                      ON period_app.institution_id=period_payment.institution_id
                     AND period_app.fee_payment_id=period_payment.id AND period_app.reversed_at IS NULL
                    LEFT JOIN fee_collection_reconciliations period_reconciliation
                      ON period_reconciliation.institution_id=period_app.institution_id
                     AND period_reconciliation.student_credit_id=period_app.credit_id AND period_reconciliation.status='active'
                    LEFT JOIN fee_collection_reconciliation_payments period_direct_link
                      ON period_direct_link.institution_id=period_payment.institution_id
                     AND period_direct_link.fee_payment_id=period_payment.id AND period_direct_link.released_at IS NULL
                    LEFT JOIN fee_collection_reconciliations period_direct_reconciliation
                      ON period_direct_reconciliation.institution_id=period_direct_link.institution_id
                     AND period_direct_reconciliation.id=period_direct_link.reconciliation_id AND period_direct_reconciliation.status='active'
                    WHERE period_payment.institution_id = fi.institution_id
                      AND period_payment.invoice_id = fi.id
                      AND period_payment.status = 'captured' AND ((period_reconciliation.id IS NULL AND period_direct_reconciliation.id IS NULL";
                if ($startDate !== '') {
                    $invoiceSql .= ' AND period_payment.payment_date >= ?';
                    $invoiceParams[] = $startDate;
                    $invoiceTypes .= 's';
                }
                if ($endDate !== '') {
                    $invoiceSql .= ' AND period_payment.payment_date <= ?';
                    $invoiceParams[] = $endDate;
                    $invoiceTypes .= 's';
                }
                $invoiceSql .= ") OR (COALESCE(period_reconciliation.id,period_direct_reconciliation.id) IS NOT NULL AND EXISTS (
                    SELECT 1 FROM fee_collection_reconciliation_lines period_line
                    WHERE period_line.institution_id=period_payment.institution_id
                      AND period_line.reconciliation_id=COALESCE(period_reconciliation.id,period_direct_reconciliation.id)";
                if ($startDate !== '') {
                    $invoiceSql .= ' AND period_line.received_date >= ?';
                    $invoiceParams[] = $startDate;
                    $invoiceTypes .= 's';
                }
                if ($endDate !== '') {
                    $invoiceSql .= ' AND period_line.received_date <= ?';
                    $invoiceParams[] = $endDate;
                    $invoiceTypes .= 's';
                }
                $invoiceSql .= '))))';
            }
            $invoiceSql .= ' ORDER BY fi.student_id, issue_date, fi.id';
            $invoiceStmt = $conn->prepare($invoiceSql);
            if (!$invoiceStmt) throw new RuntimeException('Unable to prepare annual fee invoices.');
            $invoiceStmt->bind_param($invoiceTypes, ...$invoiceParams);
            if (!$invoiceStmt->execute()) {
                $error = $invoiceStmt->error;
                $invoiceStmt->close();
                throw new RuntimeException('Unable to load annual fee invoices. ' . $error);
            }
            $invoiceIds = [];
            foreach ($invoiceStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $invoice) {
                $studentKey = (int)$invoice['student_id'];
                $invoiceKey = (int)$invoice['id'];
                $invoice['id'] = $invoiceKey;
                $invoice['student_id'] = $studentKey;
                foreach (['total_amount', 'discount_amount', 'paid_amount', 'standalone_item_gross',
                             'standalone_item_discount', 'standalone_item_paid'] as $moneyKey) {
                    $invoice[$moneyKey] = (float)$invoice[$moneyKey];
                }
                $invoice['balance_amount'] = max(0.0, $invoice['total_amount'] - $invoice['paid_amount']);
                $invoiceMap[$studentKey][] = $invoice;
                $invoiceIds[] = $invoiceKey;
            }
            $invoiceStmt->close();

            if ($invoiceIds) {
                $invoicePlaceholders = implode(',', array_fill(0, count($invoiceIds), '?'));
                $receiptSql = "SELECT fp.id, fi.student_id, fp.invoice_id, fp.amount, fp.payment_method,
                                      fp.transaction_ref, fp.payment_date, fp.notes
                                 FROM fee_payments fp
                                 JOIN fee_invoices fi ON fi.id = fp.invoice_id AND fi.institution_id = fp.institution_id
                                WHERE fp.institution_id = ? AND fp.invoice_id IN ({$invoicePlaceholders})
                                  AND fp.status = 'captured'
                                  AND NOT EXISTS (
                                      SELECT 1 FROM student_fee_credit_applications sca
                                      JOIN fee_collection_reconciliations fcr ON fcr.institution_id=sca.institution_id AND fcr.student_credit_id=sca.credit_id AND fcr.status='active'
                                      WHERE sca.institution_id=fp.institution_id AND sca.fee_payment_id=fp.id AND sca.reversed_at IS NULL
                                  )";
                $receiptSql .= " AND NOT EXISTS (
                                      SELECT 1 FROM fee_collection_reconciliation_payments fcrp
                                      WHERE fcrp.institution_id=fp.institution_id AND fcrp.fee_payment_id=fp.id AND fcrp.released_at IS NULL
                                  )";
                $receiptParams = array_merge([$institutionId], $invoiceIds);
                $receiptTypes = 'i' . str_repeat('i', count($invoiceIds));
                if ($dateBasis === 'received' && $startDate !== '') {
                    $receiptSql .= ' AND fp.payment_date >= ?';
                    $receiptParams[] = $startDate;
                    $receiptTypes .= 's';
                }
                if ($dateBasis === 'received' && $endDate !== '') {
                    $receiptSql .= ' AND fp.payment_date <= ?';
                    $receiptParams[] = $endDate;
                    $receiptTypes .= 's';
                }
                $receiptSql .= ' ORDER BY fp.student_id, fp.payment_date, fp.id';
                $receiptStmt = $conn->prepare($receiptSql);
                if (!$receiptStmt) throw new RuntimeException('Unable to prepare annual fee receipts.');
                $receiptStmt->bind_param($receiptTypes, ...$receiptParams);
                if (!$receiptStmt->execute()) {
                    $error = $receiptStmt->error;
                    $receiptStmt->close();
                    throw new RuntimeException('Unable to load annual fee receipts. ' . $error);
                }
                foreach ($receiptStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $receipt) {
                    $receipt['id'] = (int)$receipt['id'];
                    $receipt['invoice_id'] = (int)$receipt['invoice_id'];
                    $receipt['amount'] = (float)$receipt['amount'];
                    $receiptMap[(int)$receipt['student_id']][] = $receipt;
                }
                $receiptStmt->close();
            }

            $correctionPlaceholders = implode(',', array_fill(0, count($studentIds), '?'));
            $correctionSql = "SELECT l.id,r.student_id,0 invoice_id,l.amount,'voucher' payment_method,
                    l.reference_no transaction_ref,l.received_date payment_date,r.reason notes
                FROM fee_collection_reconciliation_lines l
                JOIN fee_collection_reconciliations r ON r.id=l.reconciliation_id AND r.institution_id=l.institution_id AND r.status='active'
                WHERE l.institution_id=? AND r.student_id IN ({$correctionPlaceholders})";
            $correctionParams = array_merge([$institutionId],$studentIds);
            $correctionTypes = 'i' . $idTypes;
            if ($sessionId !== null && $sessionId > 0) {
                $correctionSql .= ' AND r.session_id=?';
                $correctionParams[] = $sessionId;
                $correctionTypes .= 'i';
            }
            if ($dateBasis === 'received' && $startDate !== '') {
                $correctionSql .= ' AND l.received_date>=?';
                $correctionParams[] = $startDate;
                $correctionTypes .= 's';
            }
            if ($dateBasis === 'received' && $endDate !== '') {
                $correctionSql .= ' AND l.received_date<=?';
                $correctionParams[] = $endDate;
                $correctionTypes .= 's';
            }
            $correctionStmt = $conn->prepare($correctionSql);
            if (!$correctionStmt) throw new RuntimeException('Unable to prepare corrected annual fee collections.');
            $correctionStmt->bind_param($correctionTypes, ...$correctionParams);
            if (!$correctionStmt->execute()) throw new RuntimeException('Unable to load corrected annual fee collections.');
            foreach ($correctionStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $receipt) {
                $receipt['id'] = (int)$receipt['id'];
                $receipt['invoice_id'] = 0;
                $receipt['amount'] = (float)$receipt['amount'];
                $receiptMap[(int)$receipt['student_id']][] = $receipt;
            }
            $correctionStmt->close();
        }

        $totals = [
            'students' => count($rows), 'cleared_students' => 0, 'outstanding_students' => 0,
            'gross_billed' => 0.0, 'discount_amount' => 0.0, 'net_billed' => 0.0,
            'paid_amount' => 0.0, 'outstanding_amount' => 0.0, 'credit_amount' => 0.0,
            'due_to_date' => 0.0, 'current_arrears' => 0.0, 'future_amount' => 0.0,
        ];
        foreach ($rows as &$row) {
            $row['student_id'] = (int)$row['student_id'];
            $row['technology_id'] = (int)$row['technology_id'];
            $studentKey = $row['student_id'];
            $assignments = $assignmentMap[$studentKey] ?? [];
            $invoices = $invoiceMap[$studentKey] ?? [];
            $receipts = $receiptMap[$studentKey] ?? [];
            $latestReceiptByInvoice = [];
            foreach ($receipts as $receipt) {
                $invoiceId = (int)$receipt['invoice_id'];
                $paymentDate = (string)$receipt['payment_date'];
                if ($paymentDate > ($latestReceiptByInvoice[$invoiceId] ?? '')) {
                    $latestReceiptByInvoice[$invoiceId] = $paymentDate;
                }
            }
            foreach ($invoices as &$invoice) {
                $invoice['received_date'] = (string)($latestReceiptByInvoice[(int)$invoice['id']] ?? '');
            }
            unset($invoice);

            $contractGross = $contractDiscount = $contractNet = 0.0;
            foreach ($assignments as $assignment) {
                $contractGross += (float)$assignment['contract_gross_amount'];
                $contractDiscount += (float)$assignment['contract_discount_amount'];
                $contractNet += (float)$assignment['contract_net_amount'];
            }
            $hasContracts = count($assignments) > 0;
            $standaloneGross = $standaloneDiscount = $standalonePaid = 0.0;
            $invoiceGross = $invoiceDiscount = $invoicePaid = 0.0;
            foreach ($invoices as $invoice) {
                $invoiceGross += $invoice['total_amount'] + $invoice['discount_amount'];
                $invoiceDiscount += $invoice['discount_amount'];
                $invoicePaid += $invoice['paid_amount'];
                $isStandalone = empty($invoice['fee_assignment_id'])
                    && empty($invoice['installment_group_id']) && empty($invoice['has_assignment_item'])
                    && empty($invoice['is_legacy_package']);
                if (!empty($invoice['has_assignment_item'])) {
                    $standaloneGross += (float)$invoice['standalone_item_gross'];
                    $standaloneDiscount += (float)$invoice['standalone_item_discount'];
                    $standalonePaid += (float)$invoice['standalone_item_paid'];
                } elseif ($isStandalone) {
                    $standaloneGross += $invoice['total_amount'] + $invoice['discount_amount'];
                    $standaloneDiscount += $invoice['discount_amount'];
                    $standalonePaid += $invoice['paid_amount'];
                }
            }

            $row['gross_billed'] = $hasContracts ? $contractGross + $standaloneGross : $invoiceGross;
            $row['discount_amount'] = $hasContracts ? $contractDiscount + $standaloneDiscount : $invoiceDiscount;
            $row['net_billed'] = $hasContracts
                ? $contractNet + max(0.0, $standaloneGross - $standaloneDiscount)
                : max(0.0, $invoiceGross - $invoiceDiscount);
            $packagePaid = max(0.0, $invoicePaid - $standalonePaid);
            $row['paid_amount'] = $hasContracts ? min($contractNet, $packagePaid) + $standalonePaid : $invoicePaid;
            $row['outstanding_amount'] = max(0.0, $row['net_billed'] - $row['paid_amount']);
            $row['credit_amount'] = max(0.0, $row['paid_amount'] - $row['net_billed']);
            $row['invoice_count'] = count($invoices);
            $row['receipt_count'] = count($receipts);
            $row['invoices'] = $invoices;
            $row['receipts'] = $receipts;
            $row['collections'] = self::consolidatePaymentCollections($receipts);
            $row['collection_count'] = count($row['collections']);

            $row['account_context'] = '';
            if (!empty($transferMap[$studentKey])) {
                $transfer = $transferMap[$studentKey];
                $completedDate = substr((string)($transfer['completed_at'] ?? ''), 0, 10);
                $oldTechnology = trim((string)($transfer['old_technology_name'] ?? 'Previous technology'));
                $newTechnology = trim((string)($transfer['new_technology_name'] ?? $row['technology_name']));
                $oldRoll = trim((string)($transfer['old_roll_number'] ?? ''));
                $newRoll = trim((string)($transfer['new_roll_number'] ?? ''));
                $context = 'Change of Technology completed' . ($completedDate !== '' ? ' on ' . $completedDate : '')
                    . ': ' . $oldTechnology . ' -> ' . $newTechnology;
                if ($oldRoll !== '' || $newRoll !== '') {
                    $context .= '; roll ' . ($oldRoll ?: '-') . ' -> ' . ($newRoll ?: '-');
                }
                $packageChanges = json_decode((string)($transfer['fee_package_change_snapshot'] ?? ''), true);
                $packageChange = is_array($packageChanges) && isset($packageChanges[0]) && is_array($packageChanges[0])
                    ? $packageChanges[0] : null;
                if ($packageChange) {
                    $oldNet = (float)($packageChange['old_contract_net'] ?? 0);
                    $newNet = (float)($packageChange['new_contract_net'] ?? 0);
                    $context .= '; tuition net Rs. ' . number_format($oldNet, 2) . ' -> Rs. ' . number_format($newNet, 2);
                }
                $row['account_context'] = $context . '.';
            }

            $schedule = [];
            foreach ($assignments as $assignment) {
                $count = max(1, (int)($assignment['installment_count'] ?: 1));
                $net = (float)$assignment['contract_net_amount'];
                $first = (float)($assignment['first_installment_amount'] ?: 0);
                $second = (float)($assignment['second_installment_amount'] ?: 0);
                $recurring = (float)($assignment['recurring_amount'] ?: 0);
                if ($count === 1) $first = $net;
                if ($first <= 0) $first = $count > 0 ? round($net / $count, 2) : $net;
                if ($recurring <= 0 && $count > 1) $recurring = round(max(0.0, $net - $first) / ($count - 1), 2);
                $remaining = $net;
                $baseDate = (string)($assignment['first_due_date'] ?: $assignment['start_date']);
                for ($number = 1; $number <= $count; $number++) {
                    $amount = $number === 1 ? $first : ($number === 2 && $second > 0 ? $second : $recurring);
                    if ($number === $count) $amount = $remaining;
                    $amount = min($remaining, max(0.0, $amount));
                    $remaining = round(max(0.0, $remaining - $amount), 2);
                    $dueDate = $baseDate;
                    if ($baseDate !== '' && $number > 1) {
                        try {
                            $baseDue = new DateTimeImmutable($baseDate, $institutionTimezone);
                            $monthOffset = ($number - 1) * max(1, (int)$assignment['interval_months']);
                            $targetMonth = $baseDue->modify('first day of this month')->modify('+' . $monthOffset . ' months');
                            $targetDay = min((int)$baseDue->format('d'), (int)$targetMonth->format('t'));
                            $dueDate = $targetMonth->setDate((int)$targetMonth->format('Y'), (int)$targetMonth->format('m'), $targetDay)->format('Y-m-d');
                        } catch (Exception $ignored) {
                            $dueDate = $baseDate;
                        }
                    }
                    $schedule[] = [
                        'label' => ucfirst((string)$assignment['financial_purpose']) . ($count > 1 ? ' ' . $number . '/' . $count : ''),
                        'due_date' => $dueDate, 'amount' => $amount,
                        'source' => 'contract', 'purpose' => strtolower(trim((string)$assignment['financial_purpose'])),
                        'assignment_id' => (int)$assignment['id'], 'installment_no' => $number,
                        'installment_count' => $count,
                    ];
                }
            }
            if (!$hasContracts) {
                foreach ($invoices as $invoice) {
                    $schedule[] = ['label' => $invoice['title'], 'due_date' => $invoice['due_date'],
                        'amount' => max(0.0, $invoice['total_amount']),
                        'source' => 'invoice', 'invoice_id' => $invoice['id'],
                        'installment_no' => (int)($invoice['installment_no'] ?? 0),
                        'installment_count' => (int)($invoice['installment_count'] ?? 0)];
                }
            } else {
                foreach ($invoices as $invoice) {
                    if (empty($invoice['fee_assignment_id'])
                        && empty($invoice['installment_group_id']) && empty($invoice['has_assignment_item'])
                        && empty($invoice['is_legacy_package'])) {
                        $schedule[] = ['label' => $invoice['title'], 'due_date' => $invoice['due_date'],
                            'amount' => max(0.0, $invoice['total_amount']),
                            'source' => 'standalone', 'invoice_id' => $invoice['id'],
                            'installment_no' => (int)($invoice['installment_no'] ?? 0),
                            'installment_count' => (int)($invoice['installment_count'] ?? 0)];
                    }
                }
            }
            usort($schedule, static fn(array $a, array $b): int => [$a['due_date'], $a['label']] <=> [$b['due_date'], $b['label']]);
            $invoiceById = $invoiceByInstallment = [];
            foreach ($invoices as $invoice) {
                $invoiceById[(int)$invoice['id']] = $invoice;
                if (!empty($invoice['fee_assignment_id'])) {
                    $invoiceByInstallment[(int)$invoice['fee_assignment_id'] . ':' . max(1, (int)$invoice['installment_no'])] = $invoice;
                }
                foreach (array_filter(array_map('intval', explode(',', (string)($invoice['linked_assignment_ids'] ?? '')))) as $assignmentId) {
                    $invoiceByInstallment[$assignmentId . ':1'] ??= $invoice;
                }
            }
            $today = $businessToday;
            $remainingPaidByInvoice = [];
            foreach ($invoices as $invoice) $remainingPaidByInvoice[(int)$invoice['id']] = max(0.0, (float)$invoice['paid_amount']);
            foreach ($schedule as &$scheduleItem) {
                $matchedInvoice = !empty($scheduleItem['invoice_id'])
                    ? ($invoiceById[(int)$scheduleItem['invoice_id']] ?? null)
                    : ($invoiceByInstallment[(int)($scheduleItem['assignment_id'] ?? 0) . ':' . (int)($scheduleItem['installment_no'] ?? 1)] ?? null);
                $scheduleItem['issue_date'] = (string)($matchedInvoice['issue_date'] ?? '');
                $scheduleItem['received_date'] = $matchedInvoice ? (string)($latestReceiptByInvoice[(int)$matchedInvoice['id']] ?? '') : '';
                $scheduleItem['invoice_id'] = (int)($matchedInvoice['id'] ?? 0);
                $scheduleItem['consumer_number'] = (string)($matchedInvoice['consumer_number'] ?? '');
                $scheduledAmount = (float)$scheduleItem['amount'];
                $matchedInvoiceId = (int)($matchedInvoice['id'] ?? 0);
                $allocatedPaid = $matchedInvoiceId > 0
                    ? min($scheduledAmount, $remainingPaidByInvoice[$matchedInvoiceId] ?? 0.0)
                    : 0.0;
                if ($matchedInvoiceId > 0) {
                    $remainingPaidByInvoice[$matchedInvoiceId] = round(max(0.0, ($remainingPaidByInvoice[$matchedInvoiceId] ?? 0.0) - $allocatedPaid), 2);
                }
                $scheduleItem['paid_amount'] = $allocatedPaid;
                $scheduleItem['balance_amount'] = round(max(0.0, $scheduledAmount - $allocatedPaid), 2);
                $scheduleItem['payment_status'] = $scheduleItem['balance_amount'] <= 0.009 ? 'paid'
                    : ($allocatedPaid > 0.009 ? 'partial'
                        : (($scheduleItem['due_date'] === '' || $scheduleItem['due_date'] <= $today) ? 'due' : 'upcoming'));
            }
            unset($scheduleItem);
            $row['due_to_date'] = 0.0;
            foreach ($schedule as $item) {
                if ($item['due_date'] === '' || $item['due_date'] <= $today) $row['due_to_date'] += (float)$item['amount'];
            }
            $row['due_to_date'] = min($row['net_billed'], $row['due_to_date']);
            $row['current_arrears'] = max(0.0, $row['due_to_date'] - $row['paid_amount']);
            $row['future_amount'] = max(0.0, $row['outstanding_amount'] - $row['current_arrears']);
            $row['schedule'] = $schedule;

            $discountLabels = [];
            foreach ($assignments as $assignment) {
                if ((float)$assignment['contract_discount_amount'] <= 0.009) continue;
                $snapshot = json_decode((string)($assignment['discount_policy_snapshot'] ?? ''), true);
                $policyName = is_array($snapshot) ? trim((string)($snapshot['name'] ?? '')) : '';
                if ($policyName !== '') {
                    $discountLabels[] = $policyName;
                    continue;
                }
                $admissionType = trim((string)($assignment['admission_concession_type'] ?? ''));
                $friendlyType = match (strtolower($admissionType)) {
                    'half' => 'Half Freeship (HF)',
                    'quarter' => 'Quarter Freeship (QF)',
                    'full' => 'Full Concession',
                    'exempted' => 'Exempted',
                    're-adm', 're - adm' => 'Re-Admission Concession',
                    'custom/legacy' => 'Custom Concession',
                    default => '',
                };
                if ($friendlyType !== '') $discountLabels[] = $friendlyType;
            }
            $discountLabels = array_values(array_unique($discountLabels));
            $row['fee_category'] = $row['discount_amount'] <= 0.009
                ? 'Full Fee'
                : ($discountLabels ? implode(' + ', $discountLabels) : 'Discount');
            $row['collection_status'] = $row['outstanding_amount'] <= 0.009 ? 'cleared' : 'outstanding';
        }
        unset($row);

        if ($status !== 'all') {
            $rows = array_values(array_filter($rows, static fn(array $row): bool => $row['collection_status'] === $status));
        }
        $totals['students'] = count($rows);
        foreach ($rows as $row) {
            $totals[$row['collection_status'] . '_students']++;
            foreach (['gross_billed', 'discount_amount', 'net_billed', 'paid_amount', 'outstanding_amount',
                         'credit_amount', 'due_to_date', 'current_arrears', 'future_amount'] as $moneyKey) {
                $totals[$moneyKey] += (float)$row[$moneyKey];
            }
        }
        $totals['collection_rate'] = $totals['net_billed'] > 0
            ? round(($totals['paid_amount'] / $totals['net_billed']) * 100, 2) : 0.0;

        $admissionFormCollections = $dateBasis === 'received'
            ? self::getAdmissionFormCollections($conn, $institutionId, $sessionId, $startDate, $endDate, [
                'technology_id' => $technologyId,
                'shift' => $shift,
                'academic_year' => $academicYear,
                'search' => $search,
            ])
            : [];

        return [
            'rows' => $rows,
            'totals' => $totals,
            'admission_form_collections' => $admissionFormCollections,
            'filters' => [
                'date_basis' => $dateBasis, 'start_date' => $startDate, 'end_date' => $endDate,
                'status' => $status, 'technology_id' => $technologyId, 'shift' => $shift,
                'academic_year' => $academicYear, 'search' => $search,
                'timezone' => $institutionTimezone->getName(),
                'session_id' => $sessionId,
            ],
        ];
    }

    public static function getTechnologyCollectionSummary(
        mysqli $conn,
        int $institutionId,
        ?int $sessionId = null,
        array $filters = []
    ): array {
        $filters['status'] = 'all';
        $position = self::getStudentFeePositionReport($conn, $institutionId, $sessionId, $filters);
        $groups = [];
        foreach ($position['rows'] as $row) {
            $key = (int)$row['technology_id'];
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'technology_id' => $key,
                    'technology_name' => $row['technology_name'],
                    'students' => 0, 'cleared_students' => 0, 'outstanding_students' => 0,
                    'gross_billed' => 0.0, 'discount_amount' => 0.0, 'net_billed' => 0.0,
                    'paid_amount' => 0.0, 'outstanding_amount' => 0.0, 'collection_rate' => 0.0,
                ];
            }
            $groups[$key]['students']++;
            $groups[$key][$row['collection_status'] . '_students']++;
            foreach (['gross_billed', 'discount_amount', 'net_billed', 'paid_amount', 'outstanding_amount'] as $moneyKey) {
                $groups[$key][$moneyKey] += (float)$row[$moneyKey];
            }
        }
        foreach ($groups as &$group) {
            $group['collection_rate'] = $group['net_billed'] > 0
                ? round(($group['paid_amount'] / $group['net_billed']) * 100, 2) : 0.0;
        }
        unset($group);
        uasort($groups, static fn(array $a, array $b): int => strcasecmp($a['technology_name'], $b['technology_name']));
        return [
            'rows' => array_values($groups),
            'totals' => $position['totals'],
            'filters' => $position['filters'],
        ];
    }

    public static function exportStudentFeePositionCsv(
        mysqli $conn,
        int $institutionId,
        ?int $sessionId,
        array $filters,
        string $institutionName = 'Institution',
        ?callable $onPrepared = null
    ): void {
        $report = self::getStudentFeePositionReport($conn, $institutionId, $sessionId, $filters);
        $filename = 'student-fee-position-' . date('Ymd-His') . '.csv';
        if ($onPrepared !== null) $onPrepared();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [$institutionName]);
        fputcsv($out, ['Student Fee Position']);
        fputcsv($out, []);
        fputcsv($out, ['Roll No', 'Student', 'Father / Guardian', 'Program', 'Class', 'Section', 'Shift', 'Fee Category', 'Invoices', 'Annual Fee', 'Concession', 'Final Net Fee', 'Received', 'Due To Date', 'Current Arrears', 'Future Balance', 'Closing Balance', 'Credit', 'First Received', 'Last Received', 'Receipts', 'Receipt Numbers', 'Status']);
        foreach ($report['rows'] as $row) {
            $receiptNumbers = implode(' | ', array_map(static fn(array $receipt): string => '#' . (int)$receipt['id'], $row['receipts'] ?? []));
            fputcsv($out, [
                self::csvSafeValue($row['roll_no']), self::csvSafeValue($row['student_name']),
                self::csvSafeValue($row['father_name']), self::csvSafeValue($row['technology_name']),
                self::csvSafeValue($row['class_name']), self::csvSafeValue($row['section']),
                self::csvSafeValue($row['shift']), self::csvSafeValue($row['fee_category']), $row['invoice_count'],
                number_format($row['gross_billed'], 2, '.', ''), number_format($row['discount_amount'], 2, '.', ''),
                number_format($row['net_billed'], 2, '.', ''), number_format($row['paid_amount'], 2, '.', ''),
                number_format($row['due_to_date'], 2, '.', ''), number_format($row['current_arrears'], 2, '.', ''),
                number_format($row['future_amount'], 2, '.', ''), number_format($row['outstanding_amount'], 2, '.', ''),
                number_format($row['credit_amount'], 2, '.', ''), $row['first_received_date'], $row['last_received_date'],
                $row['receipt_count'], self::csvSafeValue($receiptNumbers), strtoupper($row['collection_status']),
            ]);
        }
        fputcsv($out, []);
        fputcsv($out, ['FILTERED TOTALS', '', '', '', '', '', '', '', '',
            number_format($report['totals']['gross_billed'], 2, '.', ''),
            number_format($report['totals']['discount_amount'], 2, '.', ''),
            number_format($report['totals']['net_billed'], 2, '.', ''),
            number_format($report['totals']['paid_amount'], 2, '.', ''),
            number_format($report['totals']['due_to_date'], 2, '.', ''),
            number_format($report['totals']['current_arrears'], 2, '.', ''),
            number_format($report['totals']['future_amount'], 2, '.', ''),
            number_format($report['totals']['outstanding_amount'], 2, '.', ''),
            number_format($report['totals']['credit_amount'], 2, '.', '')]);
        fclose($out);
    }

    public static function exportTechnologyCollectionSummaryCsv(
        mysqli $conn,
        int $institutionId,
        ?int $sessionId,
        array $filters,
        string $institutionName = 'Institution',
        ?callable $onPrepared = null
    ): void {
        $report = self::getTechnologyCollectionSummary($conn, $institutionId, $sessionId, $filters);
        if ($onPrepared !== null) $onPrepared();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="technology-collection-summary-' . date('Ymd-His') . '.csv"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [$institutionName]);
        fputcsv($out, ['Technology Collection Summary']);
        fputcsv($out, []);
        fputcsv($out, ['Program / Technology', 'Students', 'Cleared', 'Outstanding', 'Gross Billed', 'Concession', 'Net Billed', 'Paid', 'Balance', 'Collection Rate']);
        foreach ($report['rows'] as $row) {
            fputcsv($out, [
                self::csvSafeValue($row['technology_name']), $row['students'], $row['cleared_students'],
                $row['outstanding_students'], number_format($row['gross_billed'], 2, '.', ''),
                number_format($row['discount_amount'], 2, '.', ''), number_format($row['net_billed'], 2, '.', ''),
                number_format($row['paid_amount'], 2, '.', ''), number_format($row['outstanding_amount'], 2, '.', ''),
                number_format($row['collection_rate'], 2, '.', '') . '%',
            ]);
        }
        fclose($out);
    }

    private static function csvSafeValue(mixed $value): string
    {
        $text = (string)$value;
        return preg_match('/^[=+\-@]/', $text) ? "'" . $text : $text;
    }

    /**
     * Parse raw academic year / class filter input into structured representation.
     * Supports:
     * - 'all' or empty: unfiltered
     * - '1', '2', '3' or '1st Year', '2nd Year', '3rd Year', 'Year 1': numeric year mapping
     * - Any configured custom class name (e.g. 'Class 10', 'BSCS'): direct class_name mapping
     *
     * @param string $rawFilter
     * @return array ['is_filtered' => bool, 'year_no' => ?int, 'class_name' => ?string]
     */
    public static function resolveClassYearFilter(string $rawFilter): array
    {
        $raw = trim($rawFilter);
        if ($raw === '' || strtolower($raw) === 'all') {
            return ['is_filtered' => false, 'year_no' => null, 'class_name' => null];
        }

        $yearNo = null;
        if (in_array($raw, ['1', '2', '3'], true)) {
            $yearNo = (int)$raw;
        } elseif (preg_match('/^(?:year\s*([123])|([123])(?:st|nd|rd)?\s*year|([123]))$/i', $raw, $m)) {
            $yearNo = (int)($m[1] ?: ($m[2] ?: $m[3]));
        }

        return [
            'is_filtered' => true,
            'year_no'     => $yearNo,
            'class_name'  => $raw,
        ];
    }

    /**
     * Centralized academic class / year options for Finance & Fee Reports.
     *
     * Priority:
     * 1. Configured active classes from `academic_classes` and `academic_class_sections`
     * 2. Active student classes from `students` scoped to institution & session
     * 3. Standard academic year fallback ('1st Year', '2nd Year', '3rd Year') if no classes exist.
     *
     * @param mysqli $conn
     * @param int $institutionId
     * @param int|null $sessionId
     * @return array Array of items: ['value' => string, 'label' => string, 'year_no' => ?int]
     */
    public static function getClassYearOptions(mysqli $conn, int $institutionId, ?int $sessionId = null): array
    {
        $rawClasses = [];

        // 1. Configured classes from academic_classes & academic_class_sections
        $stmt = $conn->prepare("
            SELECT DISTINCT class_name FROM (
                SELECT class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
                UNION
                SELECT class_name FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
            ) AS configured_classes ORDER BY class_name ASC
        ");
        if ($stmt) {
            $stmt->bind_param("ii", $institutionId, $institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $name = trim((string)($row['class_name'] ?? ''));
                if ($name !== '') {
                    $rawClasses[] = $name;
                }
            }
            $stmt->close();
        }

        // 2. If no configured classes found, check active students in institution / session
        if (empty($rawClasses)) {
            $sSql = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND class_name != '' AND class_name IS NOT NULL";
            $sParams = [$institutionId];
            $sTypes = "i";
            if ($sessionId !== null && $sessionId > 0) {
                $sSql .= " AND session_id = ?";
                $sParams[] = $sessionId;
                $sTypes .= "i";
            }
            $sSql .= " ORDER BY class_name ASC";
            $sStmt = $conn->prepare($sSql);
            if ($sStmt) {
                $sStmt->bind_param($sTypes, ...$sParams);
                $sStmt->execute();
                $sRes = $sStmt->get_result();
                while ($sRow = $sRes->fetch_assoc()) {
                    $name = trim((string)($sRow['class_name'] ?? ''));
                    if ($name !== '') {
                        $rawClasses[] = $name;
                    }
                }
                $sStmt->close();
            }
        }

        // 3. Fallback: Standard 3-year academic baseline if still empty
        if (empty($rawClasses)) {
            $rawClasses = ['1st Year', '2nd Year', '3rd Year'];
        }

        $rawClasses = array_values(array_unique($rawClasses));
        natsort($rawClasses);

        $options = [];
        foreach ($rawClasses as $cls) {
            $yearNo = null;
            if (in_array($cls, ['1', '2', '3'], true)) {
                $yearNo = (int)$cls;
            } elseif (preg_match('/^(?:year\s*([123])|([123])(?:st|nd|rd)?\s*year|([123]))$/i', $cls, $m)) {
                $yearNo = (int)($m[1] ?: ($m[2] ?: $m[3]));
            }
            $options[] = [
                'value'   => $cls,
                'label'   => $cls,
                'year_no' => $yearNo,
            ];
        }

        return $options;
    }

    /**
     * Retrieve academic sessions for report filter header
     */
    public static function getAcademicSessions(mysqli $conn, int $institutionId): array {
        $sessions = [];
        $stmt = $conn->prepare("SELECT id, name, session_name, is_active, start_date, end_date FROM academic_sessions WHERE institution_id = ? ORDER BY start_date DESC, id DESC");
        if ($stmt) {
            $stmt->bind_param("i", $institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $sessions[] = [
                    'id'         => (int)$row['id'],
                    'name'       => !empty($row['name']) ? $row['name'] : (!empty($row['session_name']) ? $row['session_name'] : 'Session #' . $row['id']),
                    'is_active'  => (int)($row['is_active'] ?? 0),
                    'start_date' => $row['start_date'] ?? null,
                    'end_date'   => $row['end_date'] ?? null,
                ];
            }
            $stmt->close();
        }
        return $sessions;
    }

    /**
     * Retrieve available technologies/programs for fee report filters
     */
    public static function getAvailableTechnologies(mysqli $conn, int $institutionId): array {
        $technologies = [];
        $stmt = $conn->prepare("
            SELECT t.id, t.name, t.dept_id
            FROM technologies t
            JOIN departments d ON t.dept_id = d.id AND d.institution_id = ?
            ORDER BY t.name ASC
        ");
        if ($stmt) {
            $stmt->bind_param("i", $institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $technologies[] = ['id' => (int)$row['id'], 'name' => $row['name']];
            }
            $stmt->close();
        }
        return $technologies;
    }

    /** Return only filter choices backed by fee records in the selected session. */
    public static function getStudentFeePositionFilterOptions(mysqli $conn, int $institutionId, ?int $sessionId): array
    {
        $sql = "SELECT DISTINCT s.technology_id, COALESCE(t.name, 'Unassigned') AS technology_name,
                               s.class_name, s.shift
                  FROM fee_invoices fi
                  JOIN students s ON s.id = fi.student_id AND s.institution_id = fi.institution_id
             LEFT JOIN departments d ON d.id = s.department_id AND d.institution_id = fi.institution_id
             LEFT JOIN technologies t ON t.id = s.technology_id AND t.dept_id = d.id
                 WHERE fi.institution_id = ? AND fi.status NOT IN ('cancelled', 'voided')";
        $params = [$institutionId];
        $types = 'i';
        if ($sessionId !== null && $sessionId > 0) {
            $sql .= ' AND fi.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        $sql .= ' ORDER BY technology_name, s.class_name, s.shift';

        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare fee position filter options.');
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $technologies = $classes = $shifts = [];
        while ($row = $result->fetch_assoc()) {
            $technologyId = (int)($row['technology_id'] ?? 0);
            if ($technologyId > 0) $technologies[$technologyId] = (string)$row['technology_name'];
            $className = trim((string)($row['class_name'] ?? ''));
            if ($className !== '') $classes[$className] = $className;
            $shift = trim((string)($row['shift'] ?? ''));
            if ($shift !== '') $shifts[$shift] = $shift;
        }
        $stmt->close();
        natcasesort($technologies);
        natcasesort($classes);
        natcasesort($shifts);

        return [
            'technologies' => array_map(static fn(int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($technologies), array_values($technologies)),
            'classes' => array_map(static fn(string $name): array => ['value' => $name, 'label' => $name, 'year_no' => self::resolveClassYearFilter($name)['year_no']], array_values($classes)),
            'shifts' => array_values($shifts),
        ];
    }
}
