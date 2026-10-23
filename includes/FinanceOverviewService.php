<?php
/**
 * ScholarAIMS - Cross-Module Finance Overview & Rollup Service
 *
 * Implements Phase 6.3:
 * - Aggregates Fee Collections, Pending Receivables, Expenses, Payroll Disbursed, and Statutory Liabilities.
 * - Aggregates Daybook Vouchers, Cashbook/Bankbook Movement, and Net Operating Cashflow.
 * - Detects Sub-ledger to Daybook Posting Gaps and Reconciliation Risks.
 * - Strict fail-closed multi-tenant scoping by institution_id.
 */

if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/date_helpers.php';

class FinanceOverviewService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $sessionId;
    private ?DateTimeZone $timezone;

    public static function resolveActiveSessionId(mysqli $conn, int $institutionId): ?int {
        $stmt = $conn->prepare("SELECT active_session_id FROM institutions WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $sessionId = (int)($row['active_session_id'] ?? 0);
        return $sessionId > 0 ? $sessionId : null;
    }

    public function __construct(mysqli $conn, int $institutionId, ?int $sessionId = null, ?DateTimeZone $timezone = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->sessionId = $sessionId;
        $this->timezone = $timezone;
    }

    /**
     * Resolve date range from preset and custom inputs
     */
    public function resolveDateRange(array $filters = []): array {
        $preset = trim($filters['preset'] ?? $filters['filter'] ?? 'this_month');
        $customStart = trim($filters['start_date'] ?? '');
        $customEnd = trim($filters['end_date'] ?? '');
        $today = date('Y-m-d');

        if ($preset === 'today') {
            $startDate = $today;
            $endDate = $today;
        } elseif ($preset === 'this_week') {
            $startDate = date('Y-m-d', strtotime('monday this week'));
            $endDate = date('Y-m-d', strtotime('sunday this week'));
        } elseif ($preset === 'last_month') {
            $startDate = date('Y-m-01', strtotime('first day of last month'));
            $endDate = date('Y-m-t', strtotime('last day of last month'));
        } elseif ($preset === 'this_year') {
            $startDate = date('Y-01-01');
            $endDate = date('Y-12-31');
        } elseif ($preset === 'all') {
            $startDate = '2000-01-01';
            $endDate = '2099-12-31';
        } elseif ($preset === 'custom' && !empty($customStart) && !empty($customEnd)) {
            $startDate = $customStart;
            $endDate = $customEnd;
        } else {
            $preset = 'this_month';
            $startDate = date('Y-m-01');
            $endDate = date('Y-m-t');
        }

        return [
            'preset'     => $preset,
            'start_date' => $startDate,
            'end_date'   => $endDate,
        ];
    }

    /**
     * Get Comprehensive Cross-Module Financial Overview & Rollup Report
     */
    public function getFinanceOverviewReport(array $filters = []): array {
        $dates = $this->resolveDateRange($filters);
        $startDate = $dates['start_date'];
        $endDate = $dates['end_date'];
        $preset = $dates['preset'];
        $sessionId = !empty($filters['session_id']) && (int)$filters['session_id'] > 0
            ? (int)$filters['session_id']
            : ($this->sessionId !== null && $this->sessionId > 0 ? $this->sessionId : null);
        $today = date('Y-m-d');

        // ==========================================
        // 1. FEE COLLECTIONS & BILLING TOTALS
        // ==========================================
        $feeQuery = "
            SELECT 
                COUNT(*) as total_payments_count,
                COALESCE(SUM(p.amount), 0) as total_fee_collected
            FROM fee_payments p
            JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id
            WHERE p.institution_id = ?
              AND (p.status IN ('captured', 'success') OR p.status IS NULL)
              AND COALESCE(p.payment_date, DATE(p.created_at)) BETWEEN ? AND ?
        ";
        $feeParams = [$this->institutionId, $startDate, $endDate];
        $feeTypes = "iss";
        if ($sessionId !== null) {
            $feeQuery .= " AND i.session_id = ?";
            $feeParams[] = $sessionId;
            $feeTypes .= "i";
        }

        $feeStmt = $this->conn->prepare($feeQuery);
        $totalFeeCollected = 0.0;
        $totalPaymentsCount = 0;
        if ($feeStmt) {
            $feeStmt->bind_param($feeTypes, ...$feeParams);
            $feeStmt->execute();
            $feeRes = $feeStmt->get_result()->fetch_assoc();
            if ($feeRes) {
                $totalFeeCollected = round((float)$feeRes['total_fee_collected'], 2);
                $totalPaymentsCount = (int)$feeRes['total_payments_count'];
            }
            $feeStmt->close();
        }

        // Fee collection by payment method
        $pmQuery = "
            SELECT p.payment_method, COUNT(*) as count, COALESCE(SUM(p.amount), 0) as total_amount
            FROM fee_payments p
            JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id
            WHERE p.institution_id = ?
              AND (p.status IN ('captured', 'success') OR p.status IS NULL)
              AND COALESCE(p.payment_date, DATE(p.created_at)) BETWEEN ? AND ?
        ";
        $pmParams = [$this->institutionId, $startDate, $endDate];
        $pmTypes = "iss";
        if ($sessionId !== null) {
            $pmQuery .= " AND i.session_id = ?";
            $pmParams[] = $sessionId;
            $pmTypes .= "i";
        }
        $pmQuery .= " GROUP BY p.payment_method ORDER BY total_amount DESC";

        $pmStmt = $this->conn->prepare($pmQuery);
        $paymentMethods = [];
        if ($pmStmt) {
            $pmStmt->bind_param($pmTypes, ...$pmParams);
            $pmStmt->execute();
            $pmRes = $pmStmt->get_result();
            while ($row = $pmRes->fetch_assoc()) {
                $methodLabel = trim($row['payment_method'] ?? '') ?: 'Unspecified';
                $paymentMethods[] = [
                    'method' => $methodLabel,
                    'count'  => (int)$row['count'],
                    'amount' => round((float)$row['total_amount'], 2)
                ];
            }
            $pmStmt->close();
        }

        // Billed Invoices in date range
        $billQuery = "
            SELECT 
                COUNT(*) as billed_count,
                COALESCE(SUM(total_amount), 0) as total_billed,
                COALESCE(SUM(discount_amount), 0) as total_discount
            FROM fee_invoices
            WHERE institution_id = ?
              AND DATE(created_at) BETWEEN ? AND ?
        ";
        $billParams = [$this->institutionId, $startDate, $endDate];
        $billTypes = "iss";
        if ($sessionId !== null) {
            $billQuery .= " AND session_id = ?";
            $billParams[] = $sessionId;
            $billTypes .= "i";
        }

        $billStmt = $this->conn->prepare($billQuery);
        $totalBilled = 0.0;
        $totalDiscount = 0.0;
        $billedInvoicesCount = 0;
        if ($billStmt) {
            $billStmt->bind_param($billTypes, ...$billParams);
            $billStmt->execute();
            $billRes = $billStmt->get_result()->fetch_assoc();
            if ($billRes) {
                $totalBilled = round((float)$billRes['total_billed'], 2);
                $totalDiscount = round((float)$billRes['total_discount'], 2);
                $billedInvoicesCount = (int)$billRes['billed_count'];
            }
            $billStmt->close();
        }

        // ==========================================
        // 2. PENDING RECEIVABLES & DEFAULTERS
        // ==========================================
        $recQuery = "
            SELECT 
                COUNT(*) as unpaid_invoices_count,
                COUNT(DISTINCT student_id) as defaulters_count,
                COALESCE(SUM(total_amount - paid_amount), 0) as total_pending_receivables,
                COALESCE(SUM(CASE WHEN due_date < ? THEN (total_amount - paid_amount) ELSE 0 END), 0) as overdue_receivables
            FROM fee_invoices
            WHERE institution_id = ?
              AND status IN ('unpaid', 'partial', 'overdue')
        ";
        $recParams = [$today, $this->institutionId];
        $recTypes = "si";
        if ($sessionId !== null) {
            $recQuery .= " AND session_id = ?";
            $recParams[] = $sessionId;
            $recTypes .= "i";
        }

        $recStmt = $this->conn->prepare($recQuery);
        $totalPendingReceivables = 0.0;
        $overdueReceivables = 0.0;
        $unpaidInvoicesCount = 0;
        $defaultersCount = 0;
        if ($recStmt) {
            $recStmt->bind_param($recTypes, ...$recParams);
            $recStmt->execute();
            $recRes = $recStmt->get_result()->fetch_assoc();
            if ($recRes) {
                $totalPendingReceivables = round((float)$recRes['total_pending_receivables'], 2);
                $overdueReceivables = round((float)$recRes['overdue_receivables'], 2);
                $unpaidInvoicesCount = (int)$recRes['unpaid_invoices_count'];
                $defaultersCount = (int)$recRes['defaulters_count'];
            }
            $recStmt->close();
        }

        // ==========================================
        // 3. OPERATIONAL EXPENSES
        // ==========================================
        $expQuery = "
            SELECT 
                COUNT(*) as total_expenses_count,
                COALESCE(SUM(amount), 0) as total_expenses_amount
            FROM expenses
            WHERE institution_id = ?
              AND expense_date BETWEEN ? AND ?
              AND status IN ('approved', 'paid')
        ";
        $expStmt = $this->conn->prepare($expQuery);
        $totalExpensesAmount = 0.0;
        $totalExpensesCount = 0;
        if ($expStmt) {
            $expStmt->bind_param("iss", $this->institutionId, $startDate, $endDate);
            $expStmt->execute();
            $expRes = $expStmt->get_result()->fetch_assoc();
            if ($expRes) {
                $totalExpensesAmount = round((float)$expRes['total_expenses_amount'], 2);
                $totalExpensesCount = (int)$expRes['total_expenses_count'];
            }
            $expStmt->close();
        }

        // Pending Expenses Risk / Warning Total
        $pendingExpQuery = "
            SELECT
                COUNT(*) as pending_expenses_count,
                COALESCE(SUM(amount), 0) as pending_expenses_amount
            FROM expenses
            WHERE institution_id = ?
              AND expense_date BETWEEN ? AND ?
              AND status IN ('draft', 'submitted')
        ";
        $pendingExpStmt = $this->conn->prepare($pendingExpQuery);
        $pendingExpensesAmount = 0.0;
        $pendingExpensesCount = 0;
        if ($pendingExpStmt) {
            $pendingExpStmt->bind_param("iss", $this->institutionId, $startDate, $endDate);
            $pendingExpStmt->execute();
            $pRes = $pendingExpStmt->get_result()->fetch_assoc();
            if ($pRes) {
                $pendingExpensesAmount = round((float)$pRes['pending_expenses_amount'], 2);
                $pendingExpensesCount = (int)$pRes['pending_expenses_count'];
            }
            $pendingExpStmt->close();
        }

        // Top Expense Categories (Approved & Paid Outflows)
        $expCatQuery = "
            SELECT category, COUNT(*) as count, COALESCE(SUM(amount), 0) as total_amount
            FROM expenses
            WHERE institution_id = ?
              AND expense_date BETWEEN ? AND ?
              AND status IN ('approved', 'paid')
            GROUP BY category
            ORDER BY total_amount DESC
            LIMIT 5
        ";
        $expCatStmt = $this->conn->prepare($expCatQuery);
        $expenseCategories = [];
        if ($expCatStmt) {
            $expCatStmt->bind_param("iss", $this->institutionId, $startDate, $endDate);
            $expCatStmt->execute();
            $expCatRes = $expCatStmt->get_result();
            while ($row = $expCatRes->fetch_assoc()) {
                $expenseCategories[] = [
                    'category' => $row['category'] ?: 'General',
                    'count'    => (int)$row['count'],
                    'amount'   => round((float)$row['total_amount'], 2)
                ];
            }
            $expCatStmt->close();
        }

        // ==========================================
        // 4. PAYROLL & STATUTORY LIABILITIES
        // ==========================================
        $payQuery = "
            SELECT 
                COUNT(*) as total_runs_count,
                COALESCE(SUM(CASE WHEN status IN ('finalized', 'disbursed') THEN total_staff_count ELSE 0 END), 0) as total_staff_disbursed,
                COALESCE(SUM(CASE WHEN status IN ('finalized', 'disbursed') THEN total_gross_amount ELSE 0 END), 0) as total_gross_payroll,
                COALESCE(SUM(CASE WHEN status IN ('finalized', 'disbursed') THEN total_deductions_amount ELSE 0 END), 0) as total_payroll_deductions,
                COALESCE(SUM(CASE WHEN status IN ('finalized', 'disbursed') THEN total_net_payable ELSE 0 END), 0) as total_net_disbursed,
                COALESCE(SUM(CASE WHEN status = 'draft' THEN total_net_payable ELSE 0 END), 0) as total_net_draft,
                COALESCE(SUM(total_net_payable), 0) as total_net_payroll,
                COALESCE(SUM(CASE WHEN status IN ('finalized', 'disbursed') THEN total_eobi_employee ELSE 0 END), 0) as total_eobi_employee,
                COALESCE(SUM(CASE WHEN status IN ('finalized', 'disbursed') THEN total_eobi_employer ELSE 0 END), 0) as total_eobi_employer,
                COALESCE(SUM(CASE WHEN status IN ('finalized', 'disbursed') THEN total_sessi_employee ELSE 0 END), 0) as total_sessi_employee,
                COALESCE(SUM(CASE WHEN status IN ('finalized', 'disbursed') THEN total_sessi_employer ELSE 0 END), 0) as total_sessi_employer
            FROM staff_payroll_runs
            WHERE institution_id = ?
              AND run_date BETWEEN ? AND ?
        ";
        $payStmt = $this->conn->prepare($payQuery);
        $payrollData = [
            'runs_count'           => 0,
            'staff_disbursed'      => 0,
            'gross_payroll'        => 0.0,
            'deductions'           => 0.0,
            'net_disbursed'        => 0.0,
            'net_draft'            => 0.0,
            'net_payroll_all'      => 0.0,
            'eobi_employee'        => 0.0,
            'eobi_employer'        => 0.0,
            'sessi_employee'       => 0.0,
            'sessi_employer'       => 0.0,
        ];
        if ($payStmt) {
            $payStmt->bind_param("iss", $this->institutionId, $startDate, $endDate);
            $payStmt->execute();
            $payRes = $payStmt->get_result()->fetch_assoc();
            if ($payRes) {
                $payrollData['runs_count']      = (int)$payRes['total_runs_count'];
                $payrollData['staff_disbursed'] = (int)$payRes['total_staff_disbursed'];
                $payrollData['gross_payroll']   = round((float)$payRes['total_gross_payroll'], 2);
                $payrollData['deductions']      = round((float)$payRes['total_payroll_deductions'], 2);
                $payrollData['net_disbursed']   = round((float)$payRes['total_net_disbursed'], 2);
                $payrollData['net_draft']       = round((float)$payRes['total_net_draft'], 2);
                $payrollData['net_payroll_all'] = round((float)$payRes['total_net_payroll'], 2);
                $payrollData['eobi_employee']   = round((float)$payRes['total_eobi_employee'], 2);
                $payrollData['eobi_employer']   = round((float)$payRes['total_eobi_employer'], 2);
                $payrollData['sessi_employee']  = round((float)$payRes['total_sessi_employee'], 2);
                $payrollData['sessi_employer']  = round((float)$payRes['total_sessi_employer'], 2);
            }
            $payStmt->close();
        }

        // Income tax aggregated from staff_payroll_items for runs in period
        $taxQuery = "
            SELECT COALESCE(SUM(i.income_tax), 0) as total_income_tax
            FROM staff_payroll_items i
            JOIN staff_payroll_runs r ON r.id = i.payroll_run_id AND r.institution_id = i.institution_id
            WHERE i.institution_id = ?
              AND r.status IN ('finalized', 'disbursed')
              AND r.run_date BETWEEN ? AND ?
        ";
        $taxStmt = $this->conn->prepare($taxQuery);
        $totalIncomeTax = 0.0;
        if ($taxStmt) {
            $taxStmt->bind_param("iss", $this->institutionId, $startDate, $endDate);
            $taxStmt->execute();
            $taxRes = $taxStmt->get_result()->fetch_assoc();
            if ($taxRes) {
                $totalIncomeTax = round((float)$taxRes['total_income_tax'], 2);
            }
            $taxStmt->close();
        }

        // Payroll disbursement modes
        $disbQuery = "
            SELECT i.disbursement_mode, COUNT(*) as staff_count, COALESCE(SUM(i.net_salary), 0) as total_net
            FROM staff_payroll_items i
            JOIN staff_payroll_runs r ON r.id = i.payroll_run_id AND r.institution_id = i.institution_id
            WHERE i.institution_id = ?
              AND r.status IN ('finalized', 'disbursed')
              AND r.run_date BETWEEN ? AND ?
            GROUP BY i.disbursement_mode
        ";
        $disbStmt = $this->conn->prepare($disbQuery);
        $payrollModes = [
            'Bank'   => ['mode' => 'Bank',   'staff_count' => 0, 'total_net' => 0.0, 'percentage' => 0.0],
            'Cash'   => ['mode' => 'Cash',   'staff_count' => 0, 'total_net' => 0.0, 'percentage' => 0.0],
            'Cheque' => ['mode' => 'Cheque', 'staff_count' => 0, 'total_net' => 0.0, 'percentage' => 0.0],
        ];
        if ($disbStmt) {
            $disbStmt->bind_param("iss", $this->institutionId, $startDate, $endDate);
            $disbStmt->execute();
            $disbRes = $disbStmt->get_result();
            while ($row = $disbRes->fetch_assoc()) {
                $m = $row['disbursement_mode'];
                if (isset($payrollModes[$m])) {
                    $payrollModes[$m]['staff_count'] = (int)$row['staff_count'];
                    $payrollModes[$m]['total_net'] = round((float)$row['total_net'], 2);
                }
            }
            $disbStmt->close();
        }
        $totDisbNet = $payrollData['net_disbursed'];
        foreach ($payrollModes as $mk => $mv) {
            $payrollModes[$mk]['percentage'] = ($totDisbNet > 0.0) ? round(($mv['total_net'] / $totDisbNet) * 100, 1) : 0.0;
        }

        $totalEobi = round($payrollData['eobi_employee'] + $payrollData['eobi_employer'], 2);
        $totalSessi = round($payrollData['sessi_employee'] + $payrollData['sessi_employer'], 2);
        $totalStatutory = round($totalEobi + $totalSessi + $totalIncomeTax, 2);

        // ==========================================
        // 5. DAYBOOK VOUCHERS & CASH/BANK MOVEMENT
        // ==========================================
        $vSql = "
            SELECT 
                vt.type_code, vt.label, vt.affects_cashbook, vt.affects_bankbook,
                COUNT(DISTINCT v.id) as voucher_count,
                COALESCE(SUM(e.debit), 0) as total_debit,
                COALESCE(SUM(e.credit), 0) as total_credit
            FROM accounting_voucher_types vt
            LEFT JOIN accounting_vouchers v 
                   ON v.voucher_type_id = vt.id 
                  AND v.institution_id = vt.institution_id 
                  AND v.status = 'posted' 
                  AND v.voucher_date BETWEEN ? AND ?
            LEFT JOIN accounting_ledger_entries e 
                   ON e.voucher_id = v.id 
                  AND e.institution_id = v.institution_id
            WHERE vt.institution_id = ? AND vt.is_active = 1
            GROUP BY vt.id, vt.type_code, vt.label, vt.affects_cashbook, vt.affects_bankbook
            ORDER BY vt.id ASC
        ";
        $vStmt = $this->conn->prepare($vSql);
        $voucherTypes = [];
        $totalVouchers = 0;
        $cashInflow = 0.0;
        $cashOutflow = 0.0;
        $bankInflow = 0.0;
        $bankOutflow = 0.0;

        if ($vStmt) {
            $vStmt->bind_param("ssi", $startDate, $endDate, $this->institutionId);
            $vStmt->execute();
            $vRes = $vStmt->get_result();
            while ($vr = $vRes->fetch_assoc()) {
                $count = (int)$vr['voucher_count'];
                $debit = round((float)$vr['total_debit'], 2);
                $credit = round((float)$vr['total_credit'], 2);
                $code = $vr['type_code'];

                $totalVouchers += $count;

                // Receipts (CRV / BRV) represent inflows; Payments (CPV / BPV) represent outflows
                if ($code === 'CRV') {
                    $cashInflow += $debit;
                } elseif ($code === 'CPV') {
                    $cashOutflow += $credit;
                } elseif ($code === 'BRV') {
                    $bankInflow += $debit;
                } elseif ($code === 'BPV') {
                    $bankOutflow += $credit;
                }

                $voucherTypes[] = [
                    'type_code'        => $code,
                    'label'            => $vr['label'],
                    'voucher_count'    => $count,
                    'total_debit'      => $debit,
                    'total_credit'     => $credit,
                    'affects_cashbook' => (int)$vr['affects_cashbook'],
                    'affects_bankbook' => (int)$vr['affects_bankbook']
                ];
            }
            $vStmt->close();
        }

        $netCash = round($cashInflow - $cashOutflow, 2);
        $netBank = round($bankInflow - $bankOutflow, 2);
        $totalDaybookInflow = round($cashInflow + $bankInflow, 2);
        $totalDaybookOutflow = round($cashOutflow + $bankOutflow, 2);

        // ==========================================
        // 6. RECONCILIATION & RISK AUDIT INDICATORS
        // ==========================================
        $warnings = [];

        // Fee Collections vs Daybook Receipt Vouchers Check
        $unpostedFeeQuery = "
            SELECT 
                COUNT(p.id) as unposted_count,
                COALESCE(SUM(p.amount), 0) as unposted_amount
            FROM fee_payments p
            JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id
            LEFT JOIN accounting_vouchers v 
                   ON v.institution_id = p.institution_id 
                  AND v.source_module = 'fee_payment' 
                  AND v.source_id = p.id 
                  AND v.status = 'posted'
            WHERE p.institution_id = ?
              AND (p.status IN ('captured', 'success') OR p.status IS NULL)
              AND COALESCE(p.payment_date, DATE(p.created_at)) BETWEEN ? AND ?
        ";
        $ufParams = [$this->institutionId, $startDate, $endDate];
        $ufTypes = "iss";
        if ($sessionId !== null) {
            $unpostedFeeQuery .= " AND i.session_id = ?";
            $ufParams[] = $sessionId;
            $ufTypes .= "i";
        }
        $unpostedFeeQuery .= " AND v.id IS NULL";

        $ufStmt = $this->conn->prepare($unpostedFeeQuery);
        $unpostedFeeCount = 0;
        $unpostedFeeAmount = 0.0;
        if ($ufStmt) {
            $ufStmt->bind_param($ufTypes, ...$ufParams);
            $ufStmt->execute();
            $ufRes = $ufStmt->get_result()->fetch_assoc();
            if ($ufRes) {
                $unpostedFeeCount = (int)$ufRes['unposted_count'];
                $unpostedFeeAmount = round((float)$ufRes['unposted_amount'], 2);
            }
            $ufStmt->close();
        }

        $feePostingRate = ($totalPaymentsCount > 0)
            ? round((($totalPaymentsCount - $unpostedFeeCount) / $totalPaymentsCount) * 100, 1)
            : 100.0;

        if ($unpostedFeeCount > 0) {
            $warnings[] = "Unposted Fee Collections: {$unpostedFeeCount} captured fee payment(s) totaling PKR " . number_format($unpostedFeeAmount, 2) . " do not have corresponding receipt vouchers posted in the Accounting Daybook.";
        }

        // Finalized Payroll Runs vs Daybook Disbursement Vouchers Check
        $unpostedPayQuery = "
            SELECT 
                COUNT(DISTINCT r.id) as unposted_runs_count,
                COALESCE(SUM(r.total_net_payable), 0) as unposted_net_amount
            FROM staff_payroll_runs r
            LEFT JOIN accounting_vouchers v 
                   ON v.institution_id = r.institution_id 
                  AND v.source_module IN ('payroll_run_cash', 'payroll_run_bank', 'payroll_run_cheque') 
                  AND v.source_id = r.id 
                  AND v.status = 'posted'
            WHERE r.institution_id = ?
              AND r.status IN ('finalized', 'disbursed')
              AND r.run_date BETWEEN ? AND ?
              AND v.id IS NULL
        ";
        $upStmt = $this->conn->prepare($unpostedPayQuery);
        $unpostedPayrollRunsCount = 0;
        $unpostedPayrollNetAmount = 0.0;
        if ($upStmt) {
            $upStmt->bind_param("iss", $this->institutionId, $startDate, $endDate);
            $upStmt->execute();
            $upRes = $upStmt->get_result()->fetch_assoc();
            if ($upRes) {
                $unpostedPayrollRunsCount = (int)$upRes['unposted_runs_count'];
                $unpostedPayrollNetAmount = round((float)$upRes['unposted_net_amount'], 2);
            }
            $upStmt->close();
        }

        if ($unpostedPayrollRunsCount > 0) {
            $warnings[] = "Unposted Payroll Disbursements: {$unpostedPayrollRunsCount} finalized payroll run(s) totaling PKR " . number_format($unpostedPayrollNetAmount, 2) . " do not have disbursement vouchers posted in the Accounting Daybook.";
        }

        // Draft Payroll Runs notice
        $draftRunsQuery = "
            SELECT COUNT(*) as draft_count, COALESCE(SUM(total_net_payable), 0) as draft_amount
            FROM staff_payroll_runs
            WHERE institution_id = ? AND status = 'draft' AND run_date BETWEEN ? AND ?
        ";
        $drStmt = $this->conn->prepare($draftRunsQuery);
        $draftPayrollRunsCount = 0;
        $draftPayrollAmount = 0.0;
        if ($drStmt) {
            $drStmt->bind_param("iss", $this->institutionId, $startDate, $endDate);
            $drStmt->execute();
            $drRes = $drStmt->get_result()->fetch_assoc();
            if ($drRes) {
                $draftPayrollRunsCount = (int)$drRes['draft_count'];
                $draftPayrollAmount = round((float)$drRes['draft_amount'], 2);
            }
            $drStmt->close();
        }
        if ($draftPayrollRunsCount > 0) {
            $warnings[] = "Draft Payroll Cycles: {$draftPayrollRunsCount} payroll cycle(s) totaling PKR " . number_format($draftPayrollAmount, 2) . " remain in draft and have not been finalized or disbursed.";
        }
        if ($pendingExpensesCount > 0) {
            $warnings[] = "Pending Expense Approvals: {$pendingExpensesCount} expense bill(s) totaling PKR " . number_format($pendingExpensesAmount, 2) . " remain in draft or submitted status and are awaiting final approval.";
        }

        // Determine Reconciliation Health Status
        $hasRisk = ($unpostedFeeCount > 0 || $unpostedPayrollRunsCount > 0);
        $healthStatus = $hasRisk ? 'ACTION_REQUIRED' : (($draftPayrollRunsCount > 0 || $pendingExpensesCount > 0) ? 'WARNING' : 'HEALTHY');

        // ==========================================
        // 7. OPERATING CASHFLOW ROLLUP
        // ==========================================
        $totalOperatingInflows = $totalFeeCollected;
        $totalOperatingOutflows = round($totalExpensesAmount + $payrollData['net_disbursed'], 2);
        $netOperatingCashflow = round($totalOperatingInflows - $totalOperatingOutflows, 2);
        $operatingMargin = ($totalOperatingInflows > 0.0)
            ? round(($netOperatingCashflow / $totalOperatingInflows) * 100, 1)
            : 0.0;

        $periodData = [
            'preset'     => $preset,
            'start'      => $startDate,
            'end'        => $endDate,
            'start_date' => $startDate,
            'end_date'   => $endDate,
            'session_id' => $sessionId,
            'label'      => formatDisplayDate($startDate) . ' – ' . formatDisplayDate($endDate),
        ];

        $feeData = [
            'payments_count'       => $totalPaymentsCount,
            'transaction_count'    => $totalPaymentsCount,
            'total_collected'      => $totalFeeCollected,
            'payment_methods'      => $paymentMethods,
            'by_payment_method'    => $paymentMethods,
            'billed_count'         => $billedInvoicesCount,
            'total_billed'         => $totalBilled,
            'total_discount'       => $totalDiscount,
            'net_billed'           => max(0.0, round($totalBilled - $totalDiscount, 2)),
        ];

        $receivablesData = [
            'total_pending'         => $totalPendingReceivables,
            'total_receivables'     => $totalPendingReceivables,
            'overdue_amount'        => $overdueReceivables,
            'overdue_balance'       => $overdueReceivables,
            'unpaid_invoices_count' => $unpaidInvoicesCount,
            'defaulters_count'      => $defaultersCount,
        ];

        $expensesData = [
            'expenses_count' => $totalExpensesCount,
            'expense_count'  => $totalExpensesCount,
            'total_amount'   => $totalExpensesAmount,
            'total_expenses' => $totalExpensesAmount,
            'pending_count'  => $pendingExpensesCount,
            'pending_amount' => $pendingExpensesAmount,
            'categories'     => $expenseCategories,
            'by_category'    => $expenseCategories,
        ];

        $payrollReportData = [
            'runs_count'            => $payrollData['runs_count'],
            'disbursed_runs_count'  => $payrollData['runs_count'] - $draftPayrollRunsCount,
            'draft_runs_count'      => $draftPayrollRunsCount,
            'draft_net_amount'      => round($draftPayrollAmount, 2),
            'staff_disbursed'       => $payrollData['staff_disbursed'],
            'total_staff_paid'      => $payrollData['staff_disbursed'],
            'gross_payroll'         => $payrollData['gross_payroll'],
            'total_gross_disbursed' => $payrollData['gross_payroll'],
            'deductions'            => $payrollData['deductions'],
            'total_deductions'      => $payrollData['deductions'],
            'net_disbursed'         => $payrollData['net_disbursed'],
            'total_net_disbursed'   => $payrollData['net_disbursed'],
            'net_draft'             => $payrollData['net_draft'],
            'modes'                 => $payrollModes,
            'by_payment_mode'       => $payrollModes,
        ];

        $statutoryData = [
            'eobi_employee'             => $payrollData['eobi_employee'],
            'eobi_employer'             => $payrollData['eobi_employer'],
            'total_eobi'                => $totalEobi,
            'eobi_total'                => $totalEobi,
            'sessi_employee'            => $payrollData['sessi_employee'],
            'sessi_employer'            => $payrollData['sessi_employer'],
            'total_sessi'               => $totalSessi,
            'sessi_total'               => $totalSessi,
            'income_tax'                => $totalIncomeTax,
            'income_tax_total'          => $totalIncomeTax,
            'total_statutory'           => $totalStatutory,
            'total_statutory_liability' => $totalStatutory,
        ];

        $daybookData = [
            'total_vouchers'         => $totalVouchers,
            'voucher_count'          => $totalVouchers,
            'types'                  => $voucherTypes,
            'cash_inflow'            => round($cashInflow, 2),
            'cash_receipts'          => round($cashInflow, 2),
            'cash_outflow'           => round($cashOutflow, 2),
            'cash_payments'          => round($cashOutflow, 2),
            'net_cash'               => $netCash,
            'bank_inflow'            => round($bankInflow, 2),
            'bank_receipts'          => round($bankInflow, 2),
            'bank_outflow'           => round($bankOutflow, 2),
            'bank_payments'          => round($bankOutflow, 2),
            'net_bank'               => $netBank,
            'journal_movement'       => 0.0,
            'total_inflow'           => $totalDaybookInflow,
            'total_outflow'          => $totalDaybookOutflow,
            'net_operating_movement' => round($totalDaybookInflow - $totalDaybookOutflow, 2),
        ];

        $reconData = [
            'fee_payments_total_count'     => $totalPaymentsCount,
            'fee_payments_unposted_count'  => $unpostedFeeCount,
            'unposted_fee_payments'        => $unpostedFeeCount,
            'fee_payments_unposted_amount' => $unpostedFeeAmount,
            'unposted_fee_amount'          => $unpostedFeeAmount,
            'fee_posting_rate'             => $feePostingRate,
            'payroll_runs_finalized_count' => $payrollData['runs_count'] - $draftPayrollRunsCount,
            'payroll_runs_unposted_count'  => $unpostedPayrollRunsCount,
            'unposted_payroll_runs'        => $unpostedPayrollRunsCount,
            'payroll_runs_unposted_amount' => $unpostedPayrollNetAmount,
            'unposted_payroll_amount'      => $unpostedPayrollNetAmount,
            'payroll_draft_runs_count'     => $draftPayrollRunsCount,
            'pending_draft_runs'           => $draftPayrollRunsCount,
            'payroll_draft_runs_amount'    => round($draftPayrollAmount, 2),
            'pending_draft_amount'         => round($draftPayrollAmount, 2),
            'health_status'                => $healthStatus,
            'status'                       => $healthStatus,
            'warnings'                     => $warnings,
        ];

        return [
            'period'          => $periodData,
            'date_range'      => $periodData,
            'kpis'            => [
                'total_fee_collected'         => $totalFeeCollected,
                'total_pending_receivables'   => $totalPendingReceivables,
                'total_expenses'              => $totalExpensesAmount,
                'pending_expenses_count'      => $pendingExpensesCount,
                'pending_expenses_amount'     => $pendingExpensesAmount,
                'total_net_disbursed'         => $payrollData['net_disbursed'],
                'total_net_payroll_all'       => $payrollData['net_payroll_all'],
                'total_gross_payroll'         => $payrollData['gross_payroll'],
                'total_payroll_deductions'    => $payrollData['deductions'],
                'total_statutory_obligations' => $totalStatutory,
                'total_operating_inflows'     => $totalOperatingInflows,
                'total_operating_outflows'    => $totalOperatingOutflows,
                'net_operating_cashflow'      => $netOperatingCashflow,
                'operating_margin'            => $operatingMargin,
            ],
            'fees'             => $feeData,
            'fee_collections'  => $feeData,
            'receivables'      => $receivablesData,
            'expenses'         => $expensesData,
            'payroll'          => $payrollReportData,
            'statutory'        => $statutoryData,
            'daybook'          => $daybookData,
            'daybook_summary'  => $daybookData,
            'reconciliation'   => $reconData,
            'warnings'         => $warnings,
        ];
    }

    /**
     * Get Today's Fee Collections Total (PKR)
     */
    public function getTodayFeeCollections(): float {
        $today = (new DateTimeImmutable('now', $this->timezone ?: new DateTimeZone(date_default_timezone_get())))->format('Y-m-d');
        $sql = "
            SELECT COALESCE(SUM(p.amount), 0) as today_collected
            FROM fee_payments p
            WHERE p.institution_id = ?
              AND (p.status IN ('captured', 'success') OR p.status IS NULL)
              AND COALESCE(p.payment_date, DATE(p.created_at)) = ?
        ";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return 0.0;
        }
        $stmt->bind_param("is", $this->institutionId, $today);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return round((float)($res['today_collected'] ?? 0.0), 2);
    }

    /**
     * Get 6-Month Inflow vs Outflow Cashflow Trends
     */
    public function getMonthlyFinancialTrends(int $monthCount = 6): array {
        $months = [];
        $monthKeys = [];
        $inflows = [];
        $expenses = [];
        $payroll = [];
        $outflows = [];
        $net = [];

        for ($i = $monthCount - 1; $i >= 0; $i--) {
            $date = strtotime("-$i months");
            $mLabel = formatDisplayMonth(date('Y-m-d', $date));
            $mKey = date('Y-m', $date);
            $months[] = $mLabel;
            $monthKeys[$mKey] = count($months) - 1;
            $inflows[] = 0.0;
            $expenses[] = 0.0;
            $payroll[] = 0.0;
            $outflows[] = 0.0;
            $net[] = 0.0;
        }

        $startDate = date('Y-m-01', strtotime("-" . ($monthCount - 1) . " months"));
        $endDate = date('Y-m-t');

        // 1. Fee Inflows by payment date
        $feeSql = "
            SELECT DATE_FORMAT(COALESCE(p.payment_date, DATE(p.created_at)), '%Y-%m') as ym,
                   COALESCE(SUM(p.amount), 0) as total
            FROM fee_payments p
            WHERE p.institution_id = ?
              AND (p.status IN ('captured', 'success') OR p.status IS NULL)
              AND COALESCE(p.payment_date, DATE(p.created_at)) BETWEEN ? AND ?
            GROUP BY ym
        ";
        $feeStmt = $this->conn->prepare($feeSql);
        if ($feeStmt) {
            $feeStmt->bind_param("iss", $this->institutionId, $startDate, $endDate);
            $feeStmt->execute();
            $res = $feeStmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $ym = $r['ym'];
                if (isset($monthKeys[$ym])) {
                    $idx = $monthKeys[$ym];
                    $inflows[$idx] = round((float)$r['total'], 2);
                }
            }
            $feeStmt->close();
        }

        // 2. Operational Expenses
        $expSql = "
            SELECT DATE_FORMAT(expense_date, '%Y-%m') as ym,
                   COALESCE(SUM(amount), 0) as total
            FROM expenses
            WHERE institution_id = ?
              AND status IN ('approved', 'paid')
              AND expense_date BETWEEN ? AND ?
            GROUP BY ym
        ";
        $expStmt = $this->conn->prepare($expSql);
        if ($expStmt) {
            $expStmt->bind_param("iss", $this->institutionId, $startDate, $endDate);
            $expStmt->execute();
            $res = $expStmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $ym = $r['ym'];
                if (isset($monthKeys[$ym])) {
                    $idx = $monthKeys[$ym];
                    $expenses[$idx] = round((float)$r['total'], 2);
                }
            }
            $expStmt->close();
        }

        // 3. Payroll Outflows
        $paySql = "
            SELECT DATE_FORMAT(run_date, '%Y-%m') as ym,
                   COALESCE(SUM(total_net_payable), 0) as total
            FROM staff_payroll_runs
            WHERE institution_id = ?
              AND status IN ('finalized', 'disbursed')
              AND run_date BETWEEN ? AND ?
            GROUP BY ym
        ";
        $payStmt = $this->conn->prepare($paySql);
        if ($payStmt) {
            $payStmt->bind_param("iss", $this->institutionId, $startDate, $endDate);
            $payStmt->execute();
            $res = $payStmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $ym = $r['ym'];
                if (isset($monthKeys[$ym])) {
                    $idx = $monthKeys[$ym];
                    $payroll[$idx] = round((float)$r['total'], 2);
                }
            }
            $payStmt->close();
        }

        // Compute total outflows and net cashflow
        for ($i = 0; $i < count($months); $i++) {
            $outflows[$i] = round($expenses[$i] + $payroll[$i], 2);
            $net[$i] = round($inflows[$i] - $outflows[$i], 2);
        }

        return [
            'months'   => $months,
            'inflows'  => $inflows,
            'outflows' => $outflows,
            'net'      => $net,
            'expenses' => $expenses,
            'payroll'  => $payroll,
        ];
    }

    /**
     * Export Finance Overview Rollup to CSV (Formula-Injection Protected)
     */
    public function exportFinanceOverviewCsv(array $filters = [], string $institutionName = '', ?callable $onPrepared = null): void {
        $report = $this->getFinanceOverviewReport($filters);
        $period = $report['period'];
        $kpis = $report['kpis'];
        $fees = $report['fees'];
        $rec = $report['receivables'];
        $expenses = $report['expenses'];
        $payroll = $report['payroll'];
        $stat = $report['statutory'];
        $daybook = $report['daybook'];
        $recon = $report['reconciliation'];

        $filename = 'finance_rollup_' . $period['start_date'] . '_to_' . $period['end_date'] . '_' . date('Ymd_His') . '.csv';

        if ($onPrepared !== null) $onPrepared();
        if (ob_get_length()) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $out = fopen('php://output', 'w');
        if ($out) {
            // UTF-8 BOM for Excel
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            $csvSanitize = function ($value) {
                $str = (string)($value ?? '');
                if (preg_match('/^[=\+\-\@\t\r]/', $str)) {
                    return "'" . $str;
                }
                return $str;
            };

            // 1. Metadata Header
            fputcsv($out, array_map($csvSanitize, [
                'ScholarAIMS Cross-Module Finance Overview & Rollup Report',
                $institutionName ?: ('Institution #' . $this->institutionId),
                'Generated: ' . date('Y-m-d H:i:s')
            ]));
            fputcsv($out, array_map($csvSanitize, [
                'Period Scope:',
                $period['start_date'] . ' to ' . $period['end_date'] . ' (' . ucfirst($period['preset']) . ')'
            ]));
            fputcsv($out, array_map($csvSanitize, [
                'Audit Health Status:',
                $recon['health_status'] === 'HEALTHY' ? 'HEALTHY (Fully Reconciled)' : 'ACTION REQUIRED (Unposted Transactions)'
            ]));
            fputcsv($out, []); // Blank line

            // 2. Executive KPI Summary
            fputcsv($out, array_map($csvSanitize, ['--- EXECUTIVE CASHFLOW & OPERATING ROLLUP ---']));
            fputcsv($out, array_map($csvSanitize, ['Metric', 'Amount (PKR)', 'Notes']));
            fputcsv($out, array_map($csvSanitize, ['Total Fee Collections (Inflow)', number_format($kpis['total_fee_collected'], 2, '.', ''), $fees['payments_count'] . ' captured transactions']));
            fputcsv($out, array_map($csvSanitize, ['Total Operational Expenses (Outflow)', number_format($kpis['total_expenses'], 2, '.', ''), $expenses['expenses_count'] . ' recorded expense vouchers']));
            fputcsv($out, array_map($csvSanitize, ['Total Net Payroll Disbursed (Outflow)', number_format($kpis['total_net_disbursed'], 2, '.', ''), $payroll['staff_disbursed'] . ' staff disbursements']));
            fputcsv($out, array_map($csvSanitize, ['Total Operating Outflows', number_format($kpis['total_operating_outflows'], 2, '.', ''), 'Expenses + Net Payroll Disbursed']));
            fputcsv($out, array_map($csvSanitize, ['Net Operating Cashflow (Surplus/Deficit)', number_format($kpis['net_operating_cashflow'], 2, '.', ''), 'Operating Margin: ' . $kpis['operating_margin'] . '%']));
            fputcsv($out, array_map($csvSanitize, ['Pending Receivables (Uncollected)', number_format($rec['total_pending'], 2, '.', ''), 'Overdue: PKR ' . number_format($rec['overdue_amount'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Statutory Obligations', number_format($stat['total_statutory'], 2, '.', ''), 'EOBI + SESSI + Income Tax']));
            fputcsv($out, []); // Blank line

            // 3. Statutory Liabilities Breakdown
            fputcsv($out, array_map($csvSanitize, ['--- STATUTORY LIABILITIES BREAKDOWN ---']));
            fputcsv($out, array_map($csvSanitize, ['Statutory Head', 'Employee Share (PKR)', 'Employer Share (PKR)', 'Total Remittance (PKR)']));
            fputcsv($out, array_map($csvSanitize, ['EOBI Pension Contribution', number_format($stat['eobi_employee'], 2, '.', ''), number_format($stat['eobi_employer'], 2, '.', ''), number_format($stat['total_eobi'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['SESSI Social Security', number_format($stat['sessi_employee'], 2, '.', ''), number_format($stat['sessi_employer'], 2, '.', ''), number_format($stat['total_sessi'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Income Tax Withholding (FBR)', number_format($stat['income_tax'], 2, '.', ''), '0.00', number_format($stat['income_tax'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Statutory Obligations', '', '', number_format($stat['total_statutory'], 2, '.', '')]));
            fputcsv($out, []); // Blank line

            // 4. Daybook Vouchers & Cash/Bank Movement
            fputcsv($out, array_map($csvSanitize, ['--- ACCOUNTING DAYBOOK & CASH/BANK MOVEMENT ---']));
            fputcsv($out, array_map($csvSanitize, ['Channel', 'Inflow (PKR)', 'Outflow (PKR)', 'Net Movement (PKR)']));
            fputcsv($out, array_map($csvSanitize, ['Cash Accounts (CRV / CPV)', number_format($daybook['cash_inflow'], 2, '.', ''), number_format($daybook['cash_outflow'], 2, '.', ''), number_format($daybook['net_cash'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Bank Accounts (BRV / BPV)', number_format($daybook['bank_inflow'], 2, '.', ''), number_format($daybook['bank_outflow'], 2, '.', ''), number_format($daybook['net_bank'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Daybook Activity', number_format($daybook['total_inflow'], 2, '.', ''), number_format($daybook['total_outflow'], 2, '.', ''), number_format($daybook['total_inflow'] - $daybook['total_outflow'], 2, '.', '')]));
            fputcsv($out, []); // Blank line

            // 5. Reconciliation Indicators
            fputcsv($out, array_map($csvSanitize, ['--- SUB-LEDGER TO DAYBOOK RECONCILIATION ---']));
            fputcsv($out, array_map($csvSanitize, ['Audit Check', 'Status', 'Unposted Count', 'Unposted Value (PKR)']));
            fputcsv($out, array_map($csvSanitize, [
                'Fee Collections Posting',
                $recon['fee_payments_unposted_count'] === 0 ? 'CLEAN (100% Posted)' : 'WARNING (Unposted Collections)',
                (string)$recon['fee_payments_unposted_count'],
                number_format($recon['fee_payments_unposted_amount'], 2, '.', '')
            ]));
            fputcsv($out, array_map($csvSanitize, [
                'Payroll Finalization Posting',
                $recon['payroll_runs_unposted_count'] === 0 ? 'CLEAN (100% Posted)' : 'WARNING (Unposted Runs)',
                (string)$recon['payroll_runs_unposted_count'],
                number_format($recon['payroll_runs_unposted_amount'], 2, '.', '')
            ]));
            if (!empty($recon['warnings'])) {
                fputcsv($out, []);
                fputcsv($out, array_map($csvSanitize, ['Active Warnings / Alerts:']));
                foreach ($recon['warnings'] as $w) {
                    fputcsv($out, array_map($csvSanitize, [$w]));
                }
            }

            fclose($out);
        }

        if (PHP_SAPI !== 'cli') {
            exit;
        }
    }
}
