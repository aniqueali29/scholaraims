<?php
/**
 * FeeService - Master Fee & Finance Orchestrator
 *
 * Coordinates domain services:
 * - FeeSettingsService
 * - FeeCatalogService
 * - FeeConcessionService
 * - FeePlanService
 * - FeePrintService
 * - FeeReportService
 * - FeeInvoiceService
 * - FeePaymentService
 *
 * Retains legacy expense management, payroll management,
 * and high-level finance dashboards.
 */

declare(strict_types=1);

require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/sms_helper.php';
require_once __DIR__ . '/url_helpers.php';
require_once __DIR__ . '/student_security_helpers.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/date_helpers.php';
require_once __DIR__ . '/ExamPolicyService.php';
require_once __DIR__ . '/FeeSettingsService.php';
require_once __DIR__ . '/FeeCatalogService.php';
require_once __DIR__ . '/FeeConcessionService.php';
require_once __DIR__ . '/FeePlanService.php';
require_once __DIR__ . '/FeePrintService.php';
require_once __DIR__ . '/FeeReportService.php';
require_once __DIR__ . '/FeeInvoiceService.php';
require_once __DIR__ . '/FeePaymentService.php';
require_once __DIR__ . '/BankReconciliationService.php';
require_once __DIR__ . '/FinanceOverviewService.php';
require_once __DIR__ . '/AcademicClassService.php';

class FeeService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private ?DateTimeZone $instTz;

    private FeeSettingsService $settingsService;
    private FeeCatalogService $catalogService;
    private FeeConcessionService $concessionService;
    private FeePlanService $planService;
    private FeePrintService $printService;
    private FeeInvoiceService $invoiceService;
    private FeePaymentService $paymentService;
    private BankReconciliationService $bankReconciliationService;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $instTz = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->instTz = $instTz;

        $this->settingsService = new FeeSettingsService($this->conn, $this->institutionId);
        $this->catalogService = new FeeCatalogService($this->conn, $this->institutionId);
        $this->concessionService = new FeeConcessionService($this->conn, $this->institutionId);
        $this->planService = new FeePlanService($this->conn, $this->institutionId, $this->catalogService);
        $this->printService = new FeePrintService($this->conn, $this->institutionId, $this->instTz);
        $this->invoiceService = new FeeInvoiceService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz, $this->catalogService, $this->concessionService);
        $this->paymentService = new FeePaymentService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
        $this->bankReconciliationService = new BankReconciliationService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
    }
    /**
     * Get aggregate dashboard financial statistics
     */
    public function getDashboardMetrics(): array {
        $this->invoiceService->syncOverdueStatuses();
        $inst_id = $this->institutionId;
        $sess_id = $this->activeSessionId;

        // Invoices Aggregate
        $inv_q = "SELECT
                    COUNT(*) as total_invoices,
                    COALESCE(SUM(total_amount), 0) as total_billed,
                    COALESCE(SUM(paid_amount), 0) as total_paid,
                    COALESCE(SUM(CASE WHEN status = 'unpaid' THEN total_amount ELSE 0 END), 0) as unpaid_volume,
                    COALESCE(SUM(CASE WHEN status = 'overdue' THEN (total_amount - paid_amount) ELSE 0 END), 0) as overdue_volume,
                    COALESCE(SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END), 0) as paid_count,
                    COALESCE(SUM(CASE WHEN status = 'unpaid' THEN 1 ELSE 0 END), 0) as unpaid_count,
                    COALESCE(SUM(CASE WHEN status = 'partial' THEN 1 ELSE 0 END), 0) as partial_count,
                    COALESCE(SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END), 0) as overdue_count
                  FROM fee_invoices
                  WHERE institution_id = ? AND (session_id = ? OR ? = -1)";
        $stmt = $this->conn->prepare($inv_q);
        $stmt->bind_param("iii", $inst_id, $sess_id, $sess_id);
        $stmt->execute();
        $inv_data = $stmt->get_result()->fetch_assoc() ?? [];
        $stmt->close();

        // Expenses Aggregate
        $exp_q = "SELECT COALESCE(SUM(amount), 0) as total_expenses
                  FROM expenses
                  WHERE institution_id = ? AND (session_id = ? OR ? = -1)";
        $exp_stmt = $this->conn->prepare($exp_q);
        $exp_stmt->bind_param("iii", $inst_id, $sess_id, $sess_id);
        $exp_stmt->execute();
        $total_expenses = floatval($exp_stmt->get_result()->fetch_assoc()['total_expenses'] ?? 0);
        $exp_stmt->close();

        // Payroll Aggregate (Modern finalized runs only)
        $pay_q = "SELECT COALESCE(SUM(i.net_salary), 0) as total_payroll
                  FROM staff_payroll_items i
                  JOIN staff_payroll_runs r ON i.payroll_run_id = r.id AND r.institution_id = i.institution_id
                  WHERE i.institution_id = ? AND r.status = 'finalized'";
        $pay_stmt = $this->conn->prepare($pay_q);
        $pay_stmt->bind_param("i", $inst_id);
        $pay_stmt->execute();
        $total_payroll = floatval($pay_stmt->get_result()->fetch_assoc()['total_payroll'] ?? 0);
        $pay_stmt->close();

        $total_billed = floatval($inv_data['total_billed'] ?? 0);
        $total_collected = floatval($inv_data['total_paid'] ?? 0);
        $total_pending = max(0, $total_billed - $total_collected);
        $net_balance = $total_collected - ($total_expenses + $total_payroll);

        return [
            'total_invoices' => intval($inv_data['total_invoices'] ?? 0),
            'total_billed' => $total_billed,
            'total_collected' => $total_collected,
            'total_pending' => $total_pending,
            'total_expenses' => $total_expenses,
            'total_payroll' => $total_payroll,
            'net_balance' => $net_balance,
            'paid_count' => intval($inv_data['paid_count'] ?? 0),
            'unpaid_count' => intval($inv_data['unpaid_count'] ?? 0),
            'partial_count' => intval($inv_data['partial_count'] ?? 0),
            'overdue_count' => intval($inv_data['overdue_count'] ?? 0),
            'overdue_volume' => floatval($inv_data['overdue_volume'] ?? 0)
        ];
    }

    // =========================================================================
    // SECTION 1: Fee Settings & Bank Configuration (FeeSettingsService)
    // =========================================================================

    /**
     * Decrypt an encrypted API key
     */
    public function decryptApiKey(?string $encrypted): string {
        return $this->settingsService->decryptApiKey($encrypted);
    }

    /**
     * Fetch institutional finance settings with decrypted API secrets
     */
    public function getFinanceSettings(): array {
        return $this->settingsService->getFinanceSettings();
    }

    /**
     * Read-only raw institutional finance settings
     */
    public function getInstitutionFinanceSettings(): array {
        return $this->settingsService->getInstitutionFinanceSettings();
    }

    /**
     * Save/update primary institutional finance settings
     */
    public function saveFinanceSettings(array $params, array $files = []): array {
        return $this->settingsService->saveFinanceSettings($params, $files);
    }

    /**
     * Save voucher bank account settings
     */
    public function saveVoucherBankSettings(array $params, array $files = []): array {
        return $this->settingsService->saveVoucherBankSettings($params, $files);
    }

    /**
     * Save printable challan/invoice configuration
     */
    public function saveChallanPrintSettings(array $params): array {
        return $this->settingsService->saveChallanPrintSettings($params);
    }

    public function getDueDateDefaults(?DateTimeZone $timezone = null): array {
        return $this->settingsService->getDueDateDefaults($timezone ?? $this->instTz);
    }

    public function getDuePeriodDefaults(): array {
        return $this->settingsService->getDuePeriodDefaults();
    }

    public function saveDueDateDefaults(array $params): array {
        return $this->settingsService->saveDueDateDefaults($params);
    }

    /**
     * Retrieve configured student lifecycle transfer fees for the institution
     */
    public function getLifecycleTransferFees(): array {
        return $this->settingsService->getLifecycleTransferFees();
    }

    // =========================================================================
    // SECTION 2: Fee Catalog, Heads & Structures (FeeCatalogService)
    // =========================================================================

    /**
     * Centralized Category Classification for Fee Heads & Titles
     */
    public static function classifyFeeCategory(string $title): string {
        return FeeCatalogService::classifyFeeCategory($title);
    }

    /**
     * Resolve Customer-Facing Category Display Label
     */
    public static function getCategoryLabel(string $categoryType, ?string $boardLabel = null): string {
        return FeeCatalogService::getCategoryLabel($categoryType, $boardLabel);
    }

    /**
     * Get visual badge classes and localized metadata for fee categories
     */
    public static function getCategoryMeta(string $categoryType, ?string $boardLabel = null): array {
        return FeeCatalogService::getCategoryMeta($categoryType, $boardLabel);
    }

    /**
     * Fetch fee heads for institution
     */
    public function getFeeHeads(?string $category = null, bool $activeOnly = true): array {
        return $this->catalogService->getFeeHeads($category, $activeOnly);
    }

    /**
     * Create or update fee head
     */
    public function saveFeeHead(string $title, ?string $category = null, float $defaultAmount = 0.0, ?string $code = null, ?string $description = null): array {
        return $this->catalogService->saveFeeHead($title, $category, $defaultAmount, $code, $description);
    }

    /**
     * Auto-provision essential default fee heads
     */
    public function ensureDefaultFeeHeads(): void {
        $this->catalogService->ensureDefaultFeeHeads();
    }

    /**
     * Fetch fee structures
     */
    public function getFeeStructures(): array {
        return $this->catalogService->getFeeStructures();
    }

    /**
     * Create new fee structure
     */
    public function saveStructure(string $title, float $amount, string $frequency, ?string $className, ?int $deptId, ?int $techId, string $userEmail, string $category = 'General', string $description = '', ?int $feeHeadId = null): array {
        return $this->catalogService->saveStructure($title, $amount, $frequency, $className, $deptId, $techId, $userEmail, $category, $description, $feeHeadId);
    }

    /**
     * Update existing fee structure
     */
    public function updateStructure(int $id, string $title, float $amount, string $frequency, string $category, string $description, ?string $className, ?int $deptId, ?int $techId, string $userEmail, ?int $feeHeadId = null): array {
        return $this->catalogService->updateStructure($id, $title, $amount, $frequency, $category, $description, $className, $deptId, $techId, $userEmail, $feeHeadId);
    }

    /**
     * Delete fee structure
     */
    public function deleteStructure(int $id, string $userEmail): array {
        return $this->catalogService->deleteStructure($id, $userEmail);
    }

    /**
     * Toggle active status of a fee structure
     */
    public function toggleStructure(int $id): array {
        return $this->catalogService->toggleStructure($id);
    }
    // =========================================================================
    // SECTION 3: Fee Concessions & Scholarship Policies (FeeConcessionService)
    // =========================================================================

    /**
     * Fetch concession policies
     */
    public function getConcessionPolicies(bool $activeOnly = false): array {
        return $this->concessionService->getConcessionPolicies($activeOnly);
    }

    /**
     * Save or update a Concession Policy
     */
    public function saveConcessionPolicy(int $feePlanId, string $name, string $discountType, float $discountValue, string $reason, bool $isActive = true, ?int $policyId = null, array $eligibility = []): array {
        return $this->concessionService->saveConcessionPolicy($feePlanId, $name, $discountType, $discountValue, $reason, $isActive, $policyId, $eligibility);
    }

    /**
     * Toggle active status of concession policy
     */
    public function toggleConcessionPolicy(int $policyId): array {
        return $this->concessionService->toggleConcessionPolicy($policyId);
    }

    /**
     * Soft delete concession policy
     */
    public function deleteConcessionPolicy(int $policyId): array {
        return $this->concessionService->deleteConcessionPolicy($policyId);
    }

    /**
     * Retained private concession helper forwarding to FeeConcessionService
     */
    private function getActiveConcessionPolicyForPlan(int $feePlanId): ?array {
        return $this->concessionService->getActiveConcessionPolicyForPlan($feePlanId);
    }

    /**
     * Retained private concession calculation helper forwarding to FeeConcessionService
     */
    private function calculateConcessionAmount(float $grossAmount, array $policy): float {
        return $this->concessionService->calculateConcessionAmount($grossAmount, $policy);
    }

    /**
     * Retained private concession allocation helper forwarding to FeeConcessionService
     */
    private function allocateInvoiceDiscountToItems(int $invoiceId, float $discountAmount): void {
        $this->concessionService->allocateInvoiceDiscountToItems($invoiceId, $discountAmount);
    }

    // =========================================================================
    // SECTION 4: Fee Plans & Packaging (FeePlanService)
    // =========================================================================

    /**
     * Get all active Fee Plans with items, attached concessions, and usage metrics
     */
    public function getFeePlans(): array {
        return $this->planService->getFeePlans();
    }

    /**
     * Get Single Plan Details with department, technology, items, and active fee heads
     */
    public function getPlanDetails(int $id): array {
        return $this->planService->getPlanDetails($id);
    }

    /**
     * Create or update fee plan
     */
    public function savePlan(
        int $planId,
        string $name,
        string $planType,
        string $description,
        ?string $appliesClass,
        ?int $deptId,
        ?int $techId,
        ?int $planSessionId,
        array $itemLabels,
        array $itemAmounts,
        ...$extraArgs
    ): array {
        return $this->planService->savePlan($planId, $name, $planType, $description, $appliesClass, $deptId, $techId, $planSessionId, $itemLabels, $itemAmounts, ...$extraArgs);
    }

    /**
     * Delete Fee Plan
     */
    public function deletePlan(int $id, string $userEmail): array {
        return $this->planService->deletePlan($id, $userEmail);
    }

    /**
     * Clone Fee Plan across academic sessions
     */
    public function clonePlan(int $sourceId, int $targetSessionId, string $newName, string $userEmail): array {
        return $this->planService->clonePlan($sourceId, $targetSessionId, $newName, $userEmail);
    }

    /**
     * Get Fee Plan Details for itemized invoice modal/display
     */
    public function getFeePlanDetails(int $planId, ?int $studentId = null): array {
        return $this->planService->getFeePlanDetails($planId, $studentId);
    }
    // =========================================================================
    // SECTION 5: Fee Payments & Collections (FeePaymentService)
    // =========================================================================

    /**
     * Record Invoice Payment
     */
    public function recordPayment(int $invoiceId, float $amount, string $method, int $userId, string $userEmail, array $institution, ?string $paymentDate = null, ?string $notes = null, bool $allowCrossInvoiceAllocation = false, ?string $transactionRef = null, ?int $studentCreditId = null, array $payer = [], array $execution = []): array {
        return $this->paymentService->recordPayment($invoiceId, $amount, $method, $userId, $userEmail, $institution, $paymentDate, $notes, $allowCrossInvoiceAllocation, $transactionRef, $studentCreditId, $payer, $execution);
    }

    public function getPaymentReceipt(int $paymentId, ?int $studentId = null): ?array {
        return $this->paymentService->getPaymentReceipt($paymentId, $studentId);
    }

    /**
     * Void Payment
     */
    public function voidPayment(int $paymentId, string $userEmail, int $actorUserId = 0, string $reason = ''): array {
        return $this->paymentService->voidPayment($paymentId, $userEmail, $actorUserId, $reason);
    }

    public function adjustPaymentDate(int $paymentId, string $newDate, string $reason, int $actorUserId, string $actorEmail): array {
        return $this->paymentService->adjustPaymentDate($paymentId, $newDate, $reason, $actorUserId, $actorEmail);
    }

    /**
     * Get Student Financial Ledger
     */
    public function getStudentLedger(int $studentId, ?int $sessionId = null, bool $allSessions = false): array {
        return $this->paymentService->getStudentLedger($studentId, $sessionId, $allSessions);
    }
    // =========================================================================
    // SECTION 6: Retained Legacy Expense Management
    // =========================================================================

    /**
     * Add Expense
     */
    public function addExpense(string $title, string $category, float $amount, string $date, string $description, int $userId, string $userEmail): array {
        if (empty($title) || $amount <= 0) return ['status' => 'error', 'message' => 'Valid Title and Amount required'];
        if (strlen($title) > 255) return ['status' => 'error', 'message' => 'Expense title exceeds maximum length of 255 characters.'];

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("INSERT INTO expenses (institution_id, session_id, title, category, amount, expense_date, description, added_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iissdssi", $this->institutionId, $this->activeSessionId, $title, $category, $amount, $date, $description, $userId);
            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }
            $stmt->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "EXPENSE_ADD", "Recorded expense: $title (Amount: $amount)");
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Expense recorded successfully'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Delete Expense
     */
    public function deleteExpense(int $id, string $userEmail): array {
        $this->conn->begin_transaction();
        try {
            $get_exp = $this->conn->prepare("SELECT title FROM expenses WHERE id = ? AND institution_id = ? FOR UPDATE");
            $get_exp->bind_param("ii", $id, $this->institutionId);
            $get_exp->execute();
            $exp_res = $get_exp->get_result();
            if ($exp_res->num_rows === 0) {
                $get_exp->close();
                throw new Exception("Expense record not found or access denied.");
            }
            $exp_title = $exp_res->fetch_assoc()['title'] ?? 'Unknown';
            $get_exp->close();

            $del_items = $this->conn->prepare("DELETE FROM expense_items WHERE expense_id = ? AND institution_id = ?");
            if ($del_items) {
                $del_items->bind_param("ii", $id, $this->institutionId);
                $del_items->execute();
                $del_items->close();
            }

            $stmt = $this->conn->prepare("DELETE FROM expenses WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("ii", $id, $this->institutionId);
            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }
            $stmt->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "EXPENSE_DELETE", "Deleted expense: $exp_title (ID: $id)");
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Expense deleted'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Get Expenses List
     */
    public function getExpenses(?int $sessionId = null): array {
        $sess = $sessionId !== null ? $sessionId : ($this->activeSessionId ?? -1);
        $expenses = [];
        $exp_q = "SELECT e.*, u.name as added_by_name FROM expenses e LEFT JOIN users u ON e.added_by = u.id AND u.institution_id = e.institution_id WHERE e.institution_id = ? AND (e.session_id = ? OR ? = -1) ORDER BY e.expense_date DESC, e.id DESC";
        $stmt = $this->conn->prepare($exp_q);
        if ($stmt) {
            $stmt->bind_param("iii", $this->institutionId, $sess, $sess);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $expenses[] = $row;
            }
            $stmt->close();
        }
        return $expenses;
    }

    /**
     * Get Expense Metrics / Summary
     */
    public function getExpenseMetrics(?int $sessionId = null): array {
        $sess = $sessionId !== null ? $sessionId : ($this->activeSessionId ?? -1);
        $total = 0.0;
        $this_month = 0.0;
        $count = 0;

        $currMonthStart = date('Y-m-01');
        $currMonthEnd = date('Y-m-t');

        $stmt = $this->conn->prepare("SELECT
            COUNT(CASE WHEN status IN ('approved', 'paid') THEN 1 END) as total_count,
            COALESCE(SUM(CASE WHEN status IN ('approved', 'paid') THEN amount ELSE 0 END), 0) as total_amount,
            COALESCE(SUM(CASE WHEN status IN ('approved', 'paid') AND expense_date BETWEEN ? AND ? THEN amount ELSE 0 END), 0) as month_amount,
            COUNT(CASE WHEN status IN ('draft', 'submitted') THEN 1 END) as pending_count,
            COALESCE(SUM(CASE WHEN status IN ('draft', 'submitted') THEN amount ELSE 0 END), 0) as pending_amount
            FROM expenses
            WHERE institution_id = ? AND (session_id = ? OR ? = -1)");
        $pending_count = 0;
        $pending_amount = 0.0;
        if ($stmt) {
            $stmt->bind_param("ssiii", $currMonthStart, $currMonthEnd, $this->institutionId, $sess, $sess);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            $count = (int)($res['total_count'] ?? 0);
            $total = (float)($res['total_amount'] ?? 0.0);
            $this_month = (float)($res['month_amount'] ?? 0.0);
            $pending_count = (int)($res['pending_count'] ?? 0);
            $pending_amount = (float)($res['pending_amount'] ?? 0.0);
            $stmt->close();
        }

        return [
            'total_expenses' => $total,
            'this_month'     => $this_month,
            'count'          => $count,
            'pending_count'  => $pending_count,
            'pending_amount' => $pending_amount,
        ];
    }

    /**
     * Get Dedicated Expense Report & Analytics Data
     */
    public function getExpenseReport(string $filterPreset = 'this_month', string $customStart = '', string $customEnd = '', ?string $categoryFilter = null): array {
        // Resolve date range from preset
        $today = date('Y-m-d');
        if ($filterPreset === 'today') {
            $startDate = $today;
            $endDate = $today;
        } elseif ($filterPreset === 'this_week') {
            $startDate = date('Y-m-d', strtotime('monday this week'));
            $endDate = date('Y-m-d', strtotime('sunday this week'));
        } elseif ($filterPreset === 'this_year') {
            $startDate = date('Y-01-01');
            $endDate = date('Y-12-31');
        } elseif ($filterPreset === 'all') {
            $startDate = '2000-01-01';
            $endDate = '2099-12-31';
        } elseif ($filterPreset === 'custom' && !empty($customStart) && !empty($customEnd)) {
            $startDate = $customStart;
            $endDate = $customEnd;
        } else {
            $filterPreset = 'this_month';
            $startDate = date('Y-m-01');
            $endDate = date('Y-m-t');
        }

        $category = !empty($categoryFilter) ? trim($categoryFilter) : null;

        // 1. KPI Summary Metrics
        $totalAmount = 0.0;
        $count = 0;
        $avgAmount = 0.0;
        $maxAmount = 0.0;

        $kpiSql = "SELECT
            COUNT(*) as total_count,
            COALESCE(SUM(amount), 0) as total_amount,
            COALESCE(AVG(amount), 0) as avg_amount,
            COALESCE(MAX(amount), 0) as max_amount
            FROM expenses
            WHERE institution_id = ? AND expense_date BETWEEN ? AND ? AND status IN ('approved', 'paid')";

        $params = [$this->institutionId, $startDate, $endDate];
        $types = "iss";

        if ($category !== null) {
            $kpiSql .= " AND category = ?";
            $params[] = $category;
            $types .= "s";
        }

        $stmt = $this->conn->prepare($kpiSql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $kpiRes = $stmt->get_result()->fetch_assoc();
            $count = (int)($kpiRes['total_count'] ?? 0);
            $totalAmount = (float)($kpiRes['total_amount'] ?? 0.0);
            $avgAmount = (float)($kpiRes['avg_amount'] ?? 0.0);
            $maxAmount = (float)($kpiRes['max_amount'] ?? 0.0);
            $stmt->close();
        }

        // Pending Expenses Risk / Warning Total
        $pendingSql = "SELECT
            COUNT(*) as pending_count,
            COALESCE(SUM(amount), 0) as pending_amount
            FROM expenses
            WHERE institution_id = ? AND expense_date BETWEEN ? AND ? AND status IN ('draft', 'submitted')";
        $pendingParams = [$this->institutionId, $startDate, $endDate];
        $pendingTypes = "iss";
        if ($category !== null) {
            $pendingSql .= " AND category = ?";
            $pendingParams[] = $category;
            $pendingTypes .= "s";
        }
        $pendingCount = 0;
        $pendingAmount = 0.0;
        $pStmt = $this->conn->prepare($pendingSql);
        if ($pStmt) {
            $pStmt->bind_param($pendingTypes, ...$pendingParams);
            $pStmt->execute();
            $pRes = $pStmt->get_result()->fetch_assoc();
            $pendingCount = (int)($pRes['pending_count'] ?? 0);
            $pendingAmount = (float)($pRes['pending_amount'] ?? 0.0);
            $pStmt->close();
        }

        // 2. Category Breakdown
        $categoryBreakdown = [];
        $catSql = "SELECT
            category,
            COUNT(*) as cat_count,
            COALESCE(SUM(amount), 0) as cat_amount
            FROM expenses
            WHERE institution_id = ? AND expense_date BETWEEN ? AND ? AND status IN ('approved', 'paid')";

        $catParams = [$this->institutionId, $startDate, $endDate];
        $catTypes = "iss";

        if ($category !== null) {
            $catSql .= " AND category = ?";
            $catParams[] = $category;
            $catTypes .= "s";
        }
        $catSql .= " GROUP BY category ORDER BY cat_amount DESC";

        $catStmt = $this->conn->prepare($catSql);
        if ($catStmt) {
            $catStmt->bind_param($catTypes, ...$catParams);
            $catStmt->execute();
            $catRes = $catStmt->get_result();
            while ($row = $catRes->fetch_assoc()) {
                $amt = (float)$row['cat_amount'];
                $pct = $totalAmount > 0 ? round(($amt / $totalAmount) * 100, 1) : 0.0;
                $categoryBreakdown[] = [
                    'category'     => $row['category'] ?: 'Uncategorized',
                    'count'        => (int)$row['cat_count'],
                    'total_amount' => $amt,
                    'percentage'   => $pct,
                ];
            }
            $catStmt->close();
        }

        // 3. 6-Month Spending Trend (Trailing 6 calendar months up to current date or period end)
        $trendMonths = [];
        $todayFirst = new DateTime(date('Y-m-01'));
        try {
            $cand = new DateTime($endDate);
            // If candidate is in the future or preset is 'all', anchor at current month
            if ($cand > $todayFirst || $filterPreset === 'all') {
                $refMonth = $todayFirst;
            } else {
                $refMonth = new DateTime($cand->format('Y-m-01'));
            }
        } catch (Throwable $e) {
            $refMonth = $todayFirst;
        }

        for ($i = 5; $i >= 0; $i--) {
            $m = clone $refMonth;
            if ($i > 0) {
                $m->modify("-$i month");
            }
            $ym = $m->format('Y-m');
            $label = $m->format('M Y');
            $trendMonths[$ym] = [
                'month_key'    => $ym,
                'month_label'  => $label,
                'total_amount' => 0.0,
                'count'        => 0,
            ];
        }

        $trendStart = array_key_first($trendMonths) . '-01';
        $trendEnd = (new DateTime(array_key_last($trendMonths) . '-01'))->format('Y-m-t');

        $trendSql = "SELECT
            DATE_FORMAT(expense_date, '%Y-%m') as ym,
            COUNT(*) as m_count,
            COALESCE(SUM(amount), 0) as m_amount
            FROM expenses
            WHERE institution_id = ? AND expense_date BETWEEN ? AND ? AND status IN ('approved', 'paid')";

        $trendParams = [$this->institutionId, $trendStart, $trendEnd];
        $trendTypes = "iss";
        if ($category !== null) {
            $trendSql .= " AND category = ?";
            $trendParams[] = $category;
            $trendTypes .= "s";
        }
        $trendSql .= " GROUP BY ym ORDER BY ym ASC";

        $trendStmt = $this->conn->prepare($trendSql);
        if ($trendStmt) {
            $trendStmt->bind_param($trendTypes, ...$trendParams);
            $trendStmt->execute();
            $trendRes = $trendStmt->get_result();
            while ($tRow = $trendRes->fetch_assoc()) {
                $ymKey = $tRow['ym'];
                if (isset($trendMonths[$ymKey])) {
                    $trendMonths[$ymKey]['total_amount'] = (float)$tRow['m_amount'];
                    $trendMonths[$ymKey]['count'] = (int)$tRow['m_count'];
                }
            }
            $trendStmt->close();
        }
        $monthlyTrend = array_values($trendMonths);

        // 4. Highest / Top Expenses (Top 5 in period)
        $topExpenses = [];
        $topSql = "SELECT e.*, u.name as added_by_name
            FROM expenses e
            LEFT JOIN users u ON e.added_by = u.id AND u.institution_id = e.institution_id
            WHERE e.institution_id = ? AND e.expense_date BETWEEN ? AND ? AND e.status IN ('approved', 'paid')";
        $topParams = [$this->institutionId, $startDate, $endDate];
        $topTypes = "iss";
        if ($category !== null) {
            $topSql .= " AND e.category = ?";
            $topParams[] = $category;
            $topTypes .= "s";
        }
        $topSql .= " ORDER BY e.amount DESC, e.id DESC LIMIT 5";

        $topStmt = $this->conn->prepare($topSql);
        if ($topStmt) {
            $topStmt->bind_param($topTypes, ...$topParams);
            $topStmt->execute();
            $topRes = $topStmt->get_result();
            while ($row = $topRes->fetch_assoc()) {
                $topExpenses[] = $row;
            }
            $topStmt->close();
        }

        // 5. Filtered Full Expense Records
        $expenses = [];
        $expSql = "SELECT e.*, u.name as added_by_name, v.vendor_name, av.voucher_no, vt.type_code as voucher_type
            FROM expenses e
            LEFT JOIN users u ON e.added_by = u.id AND u.institution_id = e.institution_id
            LEFT JOIN expense_vendors v ON e.vendor_id = v.id AND v.institution_id = e.institution_id
            LEFT JOIN accounting_vouchers av ON e.voucher_id = av.id AND av.institution_id = e.institution_id
            LEFT JOIN accounting_voucher_types vt ON av.voucher_type_id = vt.id AND vt.institution_id = e.institution_id
            WHERE e.institution_id = ? AND e.expense_date BETWEEN ? AND ?";
        $expParams = [$this->institutionId, $startDate, $endDate];
        $expTypes = "iss";
        if ($category !== null) {
            $expSql .= " AND e.category = ?";
            $expParams[] = $category;
            $expTypes .= "s";
        }
        $expSql .= " ORDER BY e.expense_date DESC, e.id DESC";

        $expStmt = $this->conn->prepare($expSql);
        if ($expStmt) {
            $expStmt->bind_param($expTypes, ...$expParams);
            $expStmt->execute();
            $expRes = $expStmt->get_result();
            while ($row = $expRes->fetch_assoc()) {
                $expenses[] = $row;
            }
            $expStmt->close();
        }

        // 6. Distinct Category Catalog for this Institution
        $categories = [];
        $catListStmt = $this->conn->prepare("SELECT DISTINCT category FROM expenses WHERE institution_id = ? AND category IS NOT NULL AND TRIM(category) != '' ORDER BY category ASC");
        if ($catListStmt) {
            $catListStmt->bind_param("i", $this->institutionId);
            $catListStmt->execute();
            $catListRes = $catListStmt->get_result();
            while ($cRow = $catListRes->fetch_assoc()) {
                $categories[] = $cRow['category'];
            }
            $catListStmt->close();
        }

        return [
            'filter_preset'      => $filterPreset,
            'start_date'         => $startDate,
            'end_date'           => $endDate,
            'category_filter'    => $category,
            'metrics'            => [
                'total_amount'   => $totalAmount,
                'total_expenses' => $totalAmount,
                'count'          => $count,
                'avg_amount'     => $avgAmount,
                'max_amount'     => $maxAmount,
                'pending_count'  => $pendingCount,
                'pending_amount' => $pendingAmount,
            ],
            'category_breakdown' => $categoryBreakdown,
            'monthly_trend'      => $monthlyTrend,
            'top_expenses'       => $topExpenses,
            'expenses'           => $expenses,
            'categories'         => $categories,
        ];
    }

    /**
     * Export Filtered Expenses as CSV (with Formula Injection Protection)
     */
    public function exportExpensesCsv(array $filters = [], string $institutionName = ''): void {
        $preset = $filters['filter'] ?? 'this_month';
        $customStart = $filters['start_date'] ?? '';
        $customEnd = $filters['end_date'] ?? '';
        $category = !empty($filters['category']) ? trim($filters['category']) : null;

        $report = $this->getExpenseReport($preset, $customStart, $customEnd, $category);
        $expenses = $report['expenses'] ?? [];

        $filename = 'expense_report_' . ($report['start_date'] ?? date('Y-m-d')) . '_to_' . ($report['end_date'] ?? date('Y-m-d')) . '.csv';

        if (ob_get_length()) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        if ($out) {
            // UTF-8 BOM for Microsoft Excel compatibility
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

            $csvSanitize = function ($value) {
                $str = (string)($value ?? '');
                if (preg_match('/^[=\+\-\@\t\r]/', $str)) {
                    return "'" . $str;
                }
                return $str;
            };

            fputcsv($out, array_map($csvSanitize, ['ScholarAIMS Expense Report', $institutionName ?: ('Institution #' . $this->institutionId), 'Period: ' . $report['start_date'] . ' to ' . $report['end_date']]));
            fputcsv($out, array_map($csvSanitize, ['Total Expenses:', number_format($report['metrics']['total_amount'], 2), 'Total Records:', (string)$report['metrics']['count'], 'Average:', number_format($report['metrics']['avg_amount'], 2)]));
            fputcsv($out, []); // Blank line

            // Table Header
            fputcsv($out, array_map($csvSanitize, ['#', 'Date', 'Title', 'Category', 'Amount', 'Added By', 'Description']));

            // Rows
            $idx = 1;
            foreach ($expenses as $row) {
                fputcsv($out, array_map($csvSanitize, [
                    $idx++,
                    $row['expense_date'],
                    $row['title'],
                    $row['category'],
                    number_format((float)$row['amount'], 2, '.', ''),
                    $row['added_by_name'] ?? 'Staff',
                    $row['description'] ?? '',
                ]));
            }

            fclose($out);
        }
        exit;
    }

    // =========================================================================
    // SECTION 7: Retained Legacy Payroll Management
    // =========================================================================

    /**
     * Record Staff Salary
     */
    public function recordSalary(int $staffUserId, int $month, int $year, float $netSalary, string $remarks, int $adminUserId, string $userEmail): array {
        if ($month < 1 || $month > 12) return ['status' => 'error', 'message' => 'Invalid month. Must be between 1 and 12.'];
        if ($year < 2000 || $year > 2100) return ['status' => 'error', 'message' => 'Invalid year.'];
        if ($staffUserId <= 0 || $netSalary <= 0) return ['status' => 'error', 'message' => 'Valid Staff member and Salary amount required'];

        // Strict tenant isolation guard: Staff member must belong to this institution and not be a student or super_admin
        $staffStmt = $this->conn->prepare("SELECT name, base_salary FROM users WHERE id = ? AND institution_id = ? AND role NOT IN ('super_admin', 'student')");
        if (!$staffStmt) {
            return ['status' => 'error', 'message' => 'Failed to prepare staff lookup statement'];
        }
        $staffStmt->bind_param("ii", $staffUserId, $this->institutionId);
        $staffStmt->execute();
        $staffRow = $staffStmt->get_result()->fetch_assoc();
        $staffStmt->close();

        if (!$staffRow) {
            return ['status' => 'error', 'message' => 'Staff member not found or does not belong to this institution.'];
        }

        $staff_name = $staffRow['name'] ?? ('Staff ID: ' . $staffUserId);
        $user_base_salary = floatval($staffRow['base_salary'] ?? 0);
        $recorded_base = ($user_base_salary > 0) ? $user_base_salary : $netSalary;

        $allowances = 0.00;
        $deductions = 0.00;
        if ($netSalary > $recorded_base) {
            $allowances = round($netSalary - $recorded_base, 2);
        } elseif ($netSalary < $recorded_base) {
            $deductions = round($recorded_base - $netSalary, 2);
        }

        $pay_date = date('Y-m-d');
        $this->conn->begin_transaction();
        try {
            $dup = $this->conn->prepare("SELECT id FROM staff_payroll WHERE user_id = ? AND month = ? AND year = ? AND status = 'paid' AND institution_id = ? FOR UPDATE");
            $dup->bind_param("iiii", $staffUserId, $month, $year, $this->institutionId);
            $dup->execute();
            if ($dup->get_result()->num_rows > 0) {
                $dup->close();
                throw new Exception("A salary for this staff member has already been recorded for $month/$year.");
            }
            $dup->close();

            $stmt = $this->conn->prepare("INSERT INTO staff_payroll (institution_id, user_id, month, year, base_salary, allowances, deductions, net_salary, status, payment_date, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'paid', ?, ?)");
            $stmt->bind_param("iiiiddddss", $this->institutionId, $staffUserId, $month, $year, $recorded_base, $allowances, $deductions, $netSalary, $pay_date, $remarks);
            if (!$stmt->execute()) {
                throw new Exception("Failed to record salary: " . $stmt->error);
            }
            $stmt->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "PAYROLL_RECORD", "Recorded salary of $netSalary for $staff_name ($month/$year)");
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Salary payment recorded successfully'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Void Staff Salary
     */
    public function voidSalary(int $id, string $userEmail): array {
        $stmt = $this->conn->prepare("UPDATE staff_payroll SET status = 'voided' WHERE id = ? AND institution_id = ? AND status = 'paid'");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Database error while preparing void statement'];
        }
        $stmt->bind_param("ii", $id, $this->institutionId);
        $executed = $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($executed && $affected > 0) {
            $get_staff = $this->conn->prepare("SELECT u.name, p.month, p.year FROM staff_payroll p JOIN users u ON p.user_id = u.id AND u.institution_id = p.institution_id WHERE p.id = ? AND p.institution_id = ?");
            if ($get_staff) {
                $get_staff->bind_param("ii", $id, $this->institutionId);
                $get_staff->execute();
                $staff_info = $get_staff->get_result()->fetch_assoc();
                $staff_name = $staff_info['name'] ?? 'Unknown Staff';
                $period = ($staff_info['month'] ?? '?') . '/' . ($staff_info['year'] ?? '?');
                $get_staff->close();

                logAdminAction($this->conn, $this->institutionId, $userEmail, "PAYROLL_VOID", "Voided payroll record for $staff_name ($period)");
            }
            return ['status' => 'success', 'message' => 'Payroll record voided'];
        }

        return ['status' => 'error', 'message' => 'Payroll record not found, not in paid status, or does not belong to this institution.'];
    }

    /**
     * Get staff base salary
     */
    public function getStaffBaseSalary(int $userId): array {
        $stmt = $this->conn->prepare("SELECT base_salary FROM users WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $userId, $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return ['status' => 'success', 'salary' => $res['base_salary'] ?? 0];
    }

    // =========================================================================
    // SECTION 8: Root Orchestrators & Dashboards
    // =========================================================================

    /**
     * Get Complete Dashboard Data Structure for UI Views
     */
    public function getDashboardData(?string $f_sess = null, ?string $activeTab = null): array {
        $structures = $this->getFeeStructures();
        $fee_plans = $this->getFeePlans();
        $stats = $this->getDashboardMetrics();
        $feeOnly = in_array($activeTab, ['structures', 'bank_scroll'], true);

        // Academic Sessions
        $sessions = [];
        $s_stmt = $this->conn->prepare("SELECT * FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        if ($s_stmt) {
            $s_stmt->bind_param("i", $this->institutionId);
            $s_stmt->execute();
            $s_res = $s_stmt->get_result();
            while ($r = $s_res->fetch_assoc()) $sessions[] = $r;
            $s_stmt->close();
        }

        // Departments & Technologies
        $departments = [];
        $d_stmt = $this->conn->prepare("SELECT * FROM departments WHERE institution_id = ? ORDER BY name ASC");
        if ($d_stmt) {
            $d_stmt->bind_param("i", $this->institutionId);
            $d_stmt->execute();
            $d_res = $d_stmt->get_result();
            while ($d = $d_res->fetch_assoc()) {
                $t_stmt = $this->conn->prepare("SELECT * FROM technologies WHERE dept_id = ? ORDER BY name ASC");
                if ($t_stmt) {
                    $t_stmt->bind_param("i", $d['id']);
                    $t_stmt->execute();
                    $t_res = $t_stmt->get_result();
                    $d['technologies'] = [];
                    while ($t = $t_res->fetch_assoc()) $d['technologies'][] = $t;
                    $t_stmt->close();
                } else {
                    $d['technologies'] = [];
                }
                // Fee views use the user-facing term "programs".
                $d['programs'] = $d['technologies'];
                $departments[] = $d;
            }
            $d_stmt->close();
        }

        // Classes List
        $configured = (new AcademicClassService($this->conn, $this->institutionId))->getActiveClasses();
        $class_list = array_column($configured, 'class_name');
        if (!$class_list) {
            $c_stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND class_name IS NOT NULL AND class_name != '' ORDER BY class_name ASC");
            if ($c_stmt) {
                $c_stmt->bind_param('i', $this->institutionId);
                $c_stmt->execute();
                $class_list = array_column($c_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name');
                $c_stmt->close();
            }
        }

        $expenses = [];
        $staff_list = [];
        $payroll_history = [];
        $sal_stats = ['this_month' => 0, 'this_year' => 0];

        if (!$feeOnly) {
            $expenses = $this->getExpenses();

            $st_stmt = $this->conn->prepare("SELECT id, name, email, role, base_salary FROM users WHERE institution_id = ? AND role IN ('staff', 'teacher', 'admin', 'operator') ORDER BY name ASC");
            if ($st_stmt) {
                $st_stmt->bind_param("i", $this->institutionId);
                $st_stmt->execute();
                $st_res = $st_stmt->get_result();
                while ($row = $st_res->fetch_assoc()) $staff_list[] = $row;
                $st_stmt->close();
            }

            $curr_month = (int)date('n');
            $curr_year = (int)date('Y');
            $pay_hist_q = "SELECT i.*, r.payroll_month, r.payroll_year, r.run_date, r.status as run_status
                           FROM staff_payroll_items i
                           JOIN staff_payroll_runs r ON i.payroll_run_id = r.id AND r.institution_id = i.institution_id
                           WHERE i.institution_id = ?
                           ORDER BY r.payroll_year DESC, r.month_number DESC, i.id DESC LIMIT 100";
            $ph_stmt = $this->conn->prepare($pay_hist_q);
            if ($ph_stmt) {
                $ph_stmt->bind_param("i", $this->institutionId);
                $ph_stmt->execute();
                $ph_res = $ph_stmt->get_result();
                while ($row = $ph_res->fetch_assoc()) $payroll_history[] = $row;
                $ph_stmt->close();
            }

            $sal_stmt = $this->conn->prepare("SELECT
                SUM(CASE WHEN r.month_number = ? AND r.payroll_year = ? AND r.status = 'finalized' THEN i.net_salary ELSE 0 END) as this_month,
                SUM(CASE WHEN r.payroll_year = ? AND r.status = 'finalized' THEN i.net_salary ELSE 0 END) as this_year
                FROM staff_payroll_items i
                JOIN staff_payroll_runs r ON i.payroll_run_id = r.id AND r.institution_id = i.institution_id
                WHERE i.institution_id = ?");
            if ($sal_stmt) {
                $sal_stmt->bind_param("iiii", $curr_month, $curr_year, $curr_year, $this->institutionId);
                $sal_stmt->execute();
                $sal_stats = $sal_stmt->get_result()->fetch_assoc() ?? ['this_month' => 0, 'this_year' => 0];
                $sal_stmt->close();
            }
        }

        // 6-Month Chart Trends
        $months = [];
        $billed_data = [];
        $collected_data = [];
        $expense_chart_data = [];
        for ($i = 5; $i >= 0; $i--) {
            $m_str = formatDisplayMonth(date('Y-m-d', strtotime("-$i months")));
            $months[] = $m_str;
            $billed_data[] = 0.0;
            $collected_data[] = 0.0;
            $expense_chart_data[] = 0.0;
        }

        $start_date = date('Y-m-01', strtotime("-5 months"));
        $end_date = date('Y-m-t');

        // Billed
        $q1_sql = "SELECT DATE_FORMAT(i.due_date, '%b %Y') as m, SUM(i.total_amount) as total
                   FROM fee_invoices i
                   JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                   WHERE i.institution_id = ? AND i.due_date BETWEEN ? AND ?
                   GROUP BY DATE_FORMAT(i.due_date, '%Y-%m')";
        $q1 = $this->conn->prepare($q1_sql);
        if ($q1) {
            $q1->bind_param("iss", $this->institutionId, $start_date, $end_date);
            $q1->execute();
            $res1 = $q1->get_result();
            while ($r = $res1->fetch_assoc()) {
                $key = array_search($r['m'], $months);
                if ($key !== false) $billed_data[$key] = (float)$r['total'];
            }
            $q1->close();
        }

        // Collected
        $q2_sql = "SELECT DATE_FORMAT(i.due_date, '%b %Y') as m, SUM(i.paid_amount) as total
                   FROM fee_invoices i
                   JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                   WHERE i.institution_id = ? AND i.due_date BETWEEN ? AND ?
                   GROUP BY DATE_FORMAT(i.due_date, '%Y-%m')";
        $q2 = $this->conn->prepare($q2_sql);
        if ($q2) {
            $q2->bind_param("iss", $this->institutionId, $start_date, $end_date);
            $q2->execute();
            $res2 = $q2->get_result();
            while ($r = $res2->fetch_assoc()) {
                $key = array_search($r['m'], $months);
                if ($key !== false) $collected_data[$key] = (float)$r['total'];
            }
            $q2->close();
        }

        if (!$feeOnly) {
            $q3_sql = "SELECT DATE_FORMAT(expense_date, '%b %Y') as m, SUM(amount) as total
                       FROM expenses
                       WHERE institution_id = ? AND expense_date BETWEEN ? AND ?
                       GROUP BY DATE_FORMAT(expense_date, '%Y-%m')";
            $q3 = $this->conn->prepare($q3_sql);
            if ($q3) {
                $q3->bind_param("iss", $this->institutionId, $start_date, $end_date);
                $q3->execute();
                $res3 = $q3->get_result();
                while ($r = $res3->fetch_assoc()) {
                    $key = array_search($r['m'], $months);
                    if ($key !== false) $expense_chart_data[$key] += (float)$r['total'];
                }
                $q3->close();
            }
        }

        return [
            'structures' => $structures,
            'fee_plans' => $fee_plans,
            'sessions' => $sessions,
            'departments' => $departments,
            'class_list' => $class_list,
            'expenses' => $expenses,
            'staff_list' => $staff_list,
            'payroll_history' => $payroll_history,
            'sal_stats' => $sal_stats,
            'months' => $months,
            'billed_data' => $billed_data,
            'collected_data' => $collected_data,
            'expense_chart_data' => $expense_chart_data,
            'stats' => $stats
        ];
    }

    // =========================================================================
    // SECTION 9: Financial Reporting (FeeReportService)
    // =========================================================================

    public static function getPaymentReport($connOrInst, $instOrStart = '', $sessionOrEnd = '', string $filter_preset = 'this_month', string $custom_start = '', string $custom_end = '', ?DateTimeZone $inst_tz = null, ?string $boardLabel = null, bool $includeLedgerAnalytics = true): array
    {
        return FeeReportService::getPaymentReport($connOrInst, $instOrStart, $sessionOrEnd, $filter_preset, $custom_start, $custom_end, $inst_tz, $boardLabel, $includeLedgerAnalytics);
    }

    /**
     * Receivable Aging Analysis Report (30-day buckets: Current, 1-30, 31-60, 61-90, 90+)
     */
    public static function getReceivableAgingReport(mysqli $conn, int $institutionId, ?int $activeSessionId = null): array {
        return FeeReportService::getReceivableAgingReport($conn, $institutionId, $activeSessionId);
    }

    /**
     * Dedicated challan register based on the modern invoice and item ledgers.
     */
    public static function getChallanRegisterReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array {
        return FeeReportService::getChallanRegisterReport($conn, $institutionId, $sessionId, $filters, $instTz);
    }

    public static function exportChallanRegisterCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', ?callable $onPrepared = null): void {
        FeeReportService::exportChallanRegisterCsv($conn, $institutionId, $sessionId, $filters, $instTz, $onPrepared);
    }

    /**
     * Student installment balances from configured plan schedules and stored item allocations.
     */
    public static function getStudentInstallmentBalanceReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array {
        return FeeReportService::getStudentInstallmentBalanceReport($conn, $institutionId, $sessionId, $filters, $instTz);
    }

    public static function exportStudentInstallmentBalanceCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', ?callable $onPrepared = null): void {
        FeeReportService::exportStudentInstallmentBalanceCsv($conn, $institutionId, $sessionId, $filters, $instTz, $onPrepared);
    }

    /**
     * Dedicated other fee register for auxiliary & board/exam fees.
     */
    public static function getOtherFeeReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array {
        return FeeReportService::getOtherFeeReport($conn, $institutionId, $sessionId, $filters, $instTz);
    }

    public static function exportOtherFeeCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', ?callable $onPrepared = null): void {
        FeeReportService::exportOtherFeeCsv($conn, $institutionId, $sessionId, $filters, $instTz, $onPrepared);
    }

    /**
     * FoxPro Phase 6.1: Daily Cash Collection Register & Audit Report
     */
    public static function getDailyCashCollectionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array {
        return FeeReportService::getDailyCashCollectionReport($conn, $institutionId, $sessionId, $filters, $instTz);
    }

    /**
     * FoxPro Phase 6.1: Export Daily Cash Collection CSV
     */
    public static function exportDailyCashCollectionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', string $institutionName = '', ?callable $onPrepared = null): void {
        FeeReportService::exportDailyCashCollectionCsv($conn, $institutionId, $sessionId, $filters, $instTz, $institutionName, $onPrepared);
    }

    /**
     * FoxPro Legacy Parity: Concession / Freeship Register & Audit Report
     */
    public static function getConcessionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array {
        return FeeReportService::getConcessionReport($conn, $institutionId, $sessionId, $filters, $instTz);
    }

    /**
     * FoxPro Legacy Parity: Export Concession / Freeship Register CSV
     * RFC-4180 CSV export with defense-in-depth formula-injection protection.
     */
    public static function exportConcessionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', string $institutionName = 'Institution', ?callable $onPrepared = null): void {
        FeeReportService::exportConcessionCsv($conn, $institutionId, $sessionId, $filters, $instTz, $institutionName, $onPrepared);
    }

    /**
     * Centralized academic class / year options for Finance & Fee Reports.
     */
    public static function getClassYearOptions(mysqli $conn, int $institutionId, ?int $sessionId = null): array {
        return FeeReportService::getClassYearOptions($conn, $institutionId, $sessionId);
    }
    // =========================================================================
    // SECTION 10: Challan & Voucher Printing (FeePrintService)
    // =========================================================================

    /**
     * Assemble Bank Challan Print Data with Just-in-Time Late Fee Calculation
     */
    public function getPrintChallanData(string $token, ?int $studentId, bool $isStudentRole, array $institution = []): ?array {
        return $this->printService->getPrintChallanData($token, $studentId, $isStudentRole, $institution);
    }

    /**
     * Parse Challan Copies from newline-separated string
     */
    public static function parseChallanCopies(?string $raw): array {
        return FeePrintService::parseChallanCopies($raw);
    }

    /**
     * Convert numeric amount to words (e.g. PKR Three Thousand Five Hundred Only)
     */
    public static function numberToWords(float $number, string $currencyName = 'PKR'): string {
        return FeePrintService::numberToWords($number, $currencyName);
    }

    /**
     * Fetch and process bulk voucher invoices data with just-in-time late fee calculation
     */
    public static function getBulkVoucherData(mysqli $conn, int $instId, array $tokens, array $institution, ?int $studentId = null, bool $isStudentRole = false): array {
        return FeePrintService::getBulkVoucherData($conn, $instId, $tokens, $institution, $studentId, $isStudentRole);
    }
    // =========================================================================
    // SECTION 11: Fee Invoices & Billing (FeeInvoiceService)
    // =========================================================================

    /**
     * Get next dedicated challan sequence number based on institution scope
     */
    public function getNextChallanSequenceNo(?int $sessionId = null): ?int {
        return $this->invoiceService->getNextChallanSequenceNo($sessionId);
    }

    /**
     * Create Single Invoice
     */
    public function createInvoice(int $studentId, string $title, float $amount, string $dueDate, ?int $feePlanId, int $userId, string $userEmail, array $institution, ?array $smsSettings = null, bool $hasActiveTransaction = false, ?array $selectedPlanItemIds = null, ?int $academicYearNo = null, float $presetDiscountAmount = 0.0, ?string $presetDiscountReason = null, ?array $billingContext = null, ?int $structureId = null): array {
        return $this->invoiceService->createInvoice($studentId, $title, $amount, $dueDate, $feePlanId, $userId, $userEmail, $institution, $smsSettings, $hasActiveTransaction, $selectedPlanItemIds, $academicYearNo, $presetDiscountAmount, $presetDiscountReason, $billingContext, $structureId);
    }

    /**
     * Create a one-time fee invoice/voucher for student lifecycle transfer actions.
     */
    public function createLifecycleTransferInvoice(int $studentId, ?int $sessionId, string $title, float $amount, int $userId, string $userEmail = '', bool $hasActiveTransaction = true, ?string $dueDate = null): array {
        return $this->invoiceService->createLifecycleTransferInvoice($studentId, $sessionId, $title, $amount, $userId, $userEmail, $hasActiveTransaction, $dueDate);
    }

    /**
     * Find Invoice by Reference (Voucher ID or Consumer #)
     */
    public function findInvoiceByRef(string $ref, bool $includePaid = false): array {
        return $this->invoiceService->findInvoiceByRef($ref, $includePaid);
    }

    /**
     * Get complete dataset for Invoices management view (fee_invoices.php)
     */
    public function getInvoicesOverview(array $filters = [], int $page = 1, int $limit = 25): array {
        return $this->invoiceService->getInvoicesOverview($filters, $page, $limit);
    }

    /**
     * Fast pre-flight count for bulk invoice modal
     */
    public function getBulkStudentCount(string $targetClass, ?int $deptId, ?int $techId, ?int $structureId = null, ?string $dueDate = null): int {
        return $this->invoiceService->getBulkStudentCount($targetClass, $deptId, $techId, $structureId, $dueDate);
    }

    public function getBulkOneOffRunPreview(?int $structureId, string $targetClass, ?int $deptId, ?int $techId, string $dueDate): array {
        return $this->invoiceService->getBulkOneOffRunPreview($structureId, $targetClass, $deptId, $techId, $dueDate);
    }

    public function buildBulkOneOffPreviewCsv(?int $structureId, string $targetClass, ?int $deptId, ?int $techId, string $dueDate, string $expectedPreviewKey, string $institutionName, ?array $selectedStudentIds = null): array {
        return $this->invoiceService->buildBulkOneOffPreviewCsv($structureId, $targetClass, $deptId, $techId, $dueDate, $expectedPreviewKey, $institutionName, $selectedStudentIds);
    }

    public function buildScheduledBillingPreviewCsv(string $billingMonth, string $targetClass, ?int $deptId, ?int $techId, string $runType, ?int $studentId, string $expectedPreviewKey, string $institutionName, ?array $selectedAssignmentIds = null): array {
        return $this->invoiceService->buildScheduledBillingPreviewCsv($billingMonth, $targetClass, $deptId, $techId, $runType, $studentId, $expectedPreviewKey, $institutionName, $selectedAssignmentIds);
    }

    public function createAssignmentCharge(
        int $studentId,
        int $assignmentId,
        string $amountMode,
        float $fixedAmount,
        string $dueDate,
        int $userId,
        string $userEmail,
        array $institution,
        ?array $smsSettings = null,
        bool $hasActiveTransaction = false,
        ?string $billingPeriodKey = null
    ): array {
        return $this->invoiceService->createAssignmentCharge(
            $studentId,
            $assignmentId,
            $amountMode,
            $fixedAmount,
            $dueDate,
            $userId,
            $userEmail,
            $institution,
            $smsSettings,
            $hasActiveTransaction,
            $billingPeriodKey
        );
    }

    public function getPackageBalanceRunPreview(string $amountMode, float $fixedAmount, string $targetClass, ?int $deptId, ?int $techId, string $dueDate): array {
        return $this->invoiceService->getPackageBalanceRunPreview($amountMode, $fixedAmount, $targetClass, $deptId, $techId, $dueDate);
    }

    public function issuePackageBalanceRun(
        string $amountMode,
        float $fixedAmount,
        string $targetClass,
        ?int $deptId,
        ?int $techId,
        string $dueDate,
        int $userId,
        string $userEmail,
        array $institution,
        ?array $smsSettings = null,
        string $expectedPreviewKey = '',
        bool $notifyEmail = false,
        bool $notifyPhone = false
    ): array {
        return $this->invoiceService->issuePackageBalanceRun(
            $amountMode,
            $fixedAmount,
            $targetClass,
            $deptId,
            $techId,
            $dueDate,
            $userId,
            $userEmail,
            $institution,
            $smsSettings,
            $expectedPreviewKey,
            $notifyEmail,
            $notifyPhone
        );
    }

    public function getScheduledBillingRunPreview(string $billingMonth, string $targetClass = 'All', ?int $deptId = null, ?int $techId = null, string $runType = 'monthly_installments', ?int $studentId = null): array {
        return $this->invoiceService->getScheduledBillingRunPreview($billingMonth, $targetClass, $deptId, $techId, $runType, $studentId);
    }

    public function issueScheduledBillingRun(
        string $billingMonth,
        string $targetClass,
        ?int $deptId,
        ?int $techId,
        int $userId,
        string $userEmail,
        array $institution = [],
        ?array $smsSettings = null,
        bool $notifyEmail = false,
        bool $notifyPhone = false,
        string $expectedPreviewKey = '',
        string $runType = 'monthly_installments',
        ?int $studentId = null,
        ?array $selectedAssignmentIds = null
    ): array {
        return $this->invoiceService->issueScheduledBillingRun(
            $billingMonth,
            $targetClass,
            $deptId,
            $techId,
            $userId,
            $userEmail,
            $institution,
            $smsSettings,
            $notifyEmail,
            $notifyPhone,
            $expectedPreviewKey,
            $runType,
            $studentId,
            $selectedAssignmentIds
        );
    }

    /**
     * Bulk generate fee invoices for students matching criteria
     */
    public function bulkGenerateInvoices(string $billingMode, ?int $feePlanId, ?int $structureId, float $customAmount, string $targetClass, ?int $deptId, ?int $techId, string $dueDate, int $userId, string $userEmail, array $institution, ?array $smsSettings, string $expectedPreviewKey = '', bool $notifyEmail = false, bool $notifyPhone = false, ?array $selectedStudentIds = null): array {
        return $this->invoiceService->bulkGenerateInvoices($billingMode, $feePlanId, $structureId, $customAmount, $targetClass, $deptId, $techId, $dueDate, $userId, $userEmail, $institution, $smsSettings, $expectedPreviewKey, $notifyEmail, $notifyPhone, $selectedStudentIds);
    }

    /**
     * Delete an unpaid/cancelled invoice
     */
    public function deleteInvoice(int $id, int $userId, string $userEmail): array {
        return $this->invoiceService->deleteInvoice($id, $userId, $userEmail);
    }

    /**
     * Bulk Delete Invoices
     */
    public function bulkDeleteInvoices(array $ids, int $userId, string $userEmail): array {
        return $this->invoiceService->bulkDeleteInvoices($ids, $userId, $userEmail);
    }

    /**
     * Bulk Mark Invoices as Paid
     */
    public function bulkMarkPaid(array $ids, int $userId, string $userEmail, array $institution, string $method = 'cash', ?string $paymentDate = null, ?string $notes = null, ?string $transactionRef = null, array $payer = []): array {
        return $this->invoiceService->bulkMarkPaid($ids, $userId, $userEmail, $institution, $method, $paymentDate, $notes, $transactionRef, $payer);
    }

    /**
     * Fetch print tokens for an array of invoice IDs
     */
    public function bulkGetTokens(array $ids): array {
        return $this->invoiceService->bulkGetTokens($ids);
    }

    /**
     * Resend Invoice Email Notification
     */
    public function resendInvoiceEmail(int $id, array $institution, int $actorUserId, string $actorEmail): array {
        return $this->invoiceService->resendInvoiceEmail($id, $institution, $actorUserId, $actorEmail);
    }

    /**
     * Resend Invoice SMS Notification
     */
    public function resendInvoiceSMS(int $id, array $institution, ?array $smsSettings, int $actorUserId, string $actorEmail): array {
        return $this->invoiceService->resendInvoiceSMS($id, $institution, $smsSettings, $actorUserId, $actorEmail);
    }

    /**
     * Normalize Pakistani Phone Numbers for SMS Gateway (923XXXXXXXXX)
     */
    public function normalizePhone(string $phone): string {
        return $this->invoiceService->normalizePhone($phone);
    }

    /**
     * Apply Instant Concession / Discount to an Unpaid Invoice
     */
    public function applyDiscount(int $id, float $amount, string $reason, string $userEmail): array {
        return $this->invoiceService->applyDiscount($id, $amount, $reason, $userEmail);
    }

    /**
     * Split an Unpaid Invoice into Multiple Installment Invoices
     */
    public function splitInvoice(int $id, int $parts, array $dueDates, string $userEmail, bool $hasActiveTransaction = false, ?array $partAmounts = null): array {
        return $this->invoiceService->splitInvoice($id, $parts, $dueDates, $userEmail, $hasActiveTransaction, $partAmounts);
    }

    public function syncOverdueStatuses(): int {
        return $this->invoiceService->syncOverdueStatuses();
    }

    public function adjustInvoiceIssueDate(int $invoiceId, string $newDate, string $reason, int $actorUserId, string $actorEmail): array {
        return $this->invoiceService->adjustIssueDate($invoiceId, $newDate, $reason, $actorUserId, $actorEmail);
    }

    public function reissueInvoiceVoucher(int $invoiceId, string $newDueDate, string $reason, int $actorUserId, string $actorEmail): array {
        return $this->invoiceService->reissueInvoiceVoucher($invoiceId, $newDueDate, $reason, $actorUserId, $actorEmail);
    }

    public function bulkReissueInvoiceVouchers(array $ids, string $newDueDate, string $reason, int $actorUserId, string $actorEmail): array {
        return $this->invoiceService->bulkReissueInvoiceVouchers($ids, $newDueDate, $reason, $actorUserId, $actorEmail);
    }

    public function reschedulePackageInvoices(int $studentId, array $invoiceIds, array $dueDates, string $reason, string $userEmail): array {
        return $this->invoiceService->reschedulePackageInvoices($studentId, $invoiceIds, $dueDates, $reason, $userEmail);
    }

    /**
     * Scan Overdue Invoices Eligible for Late Fee Penalty
     */
    public function scanLateFees(): array {
        return $this->invoiceService->scanLateFees();
    }

    /**
     * Apply Late Fees to All Overdue Eligible Invoices
     */
    public function applyLateFees(int $userId, string $userEmail, ?array $smsSettings): array {
        return $this->invoiceService->applyLateFees($userId, $userEmail, $smsSettings);
    }

    /**
     * Export Filtered Invoices directly to CSV
     */
    public function exportInvoicesCsv(array $filters, ?callable $onPrepared = null): void {
        $this->invoiceService->exportInvoicesCsv($filters, $onPrepared);
    }

    /**
     * Fetch filtered Invoices list for export / preview
     */
    public function getInvoicesForExport(array $filters, int $limit = 2000): array {
        return $this->invoiceService->getInvoicesForExport($filters, $limit);
    }

    /**
     * Retrieve student portal fee invoices with class name and deduplication
     */
    public static function getStudentPortalInvoices(mysqli $conn, int $student_id, int $institution_id): array {
        return FeeInvoiceService::getStudentPortalInvoices($conn, $student_id, $institution_id);
    }

    /**
     * Search Students for Quick Invoice
     */
    public function searchStudents(string $query): array {
        return $this->invoiceService->searchStudents($query);
    }
    // =========================================================================
    // SECTION 12: Finance Overview & Bank Reconciliation Compatibility Facade
    // =========================================================================

    /**
     * Cross-Module Finance Overview & Rollup
     */
    public static function getFinanceOverviewReport(mysqli $conn, int $institutionId, array $filters = []): array {
        $sessionId = null;
        if (empty($filters['session_id'])) {
            $sessionId = FinanceOverviewService::resolveActiveSessionId($conn, $institutionId);
        }
        $svc = new FinanceOverviewService($conn, $institutionId, $sessionId);
        return $svc->getFinanceOverviewReport($filters);
    }

    /**
     * Upload and stage a bank statement file.
     */
    public function uploadBankScroll(array $file, int $uploadedBy, ?string $bankName = null, ?string $statementDate = null): array {
        return $this->bankReconciliationService->upload($file, $uploadedBy, (string)($_SESSION['email'] ?? ''), $bankName, $statementDate);
    }

    /**
     * List bank statement upload batches.
     */
    public function getBankScrollBatches(int $limit = 20, int $offset = 0): array {
        return $this->bankReconciliationService->listBatches($limit, $offset);
    }

    /**
     * Fetch one staged batch.
     */
    public function getBankScrollBatchDetails(int $batchId): ?array {
        return $this->bankReconciliationService->getBatch($batchId);
    }

    /**
     * Fetch staged rows for a batch.
     */
    public function getBankScrollBatchRows(int $batchId, ?string $statusFilter = null): array {
        return $this->bankReconciliationService->getRows($batchId, $statusFilter);
    }

    /**
     * Post matched bank rows through the central payment service.
     */
    public function postBankScrollRows(int $batchId, array $rowIds = [], int $userId = 0, string $userEmail = '', array $institution = []): array {
        return $this->bankReconciliationService->post($batchId, $rowIds, $userId, $userEmail, $institution);
    }

    /**
     * Export exception rows as a CSV string.
     */
    public function exportBankScrollExceptions(int $batchId): ?string {
        return $this->bankReconciliationService->exportExceptions($batchId, (string)($_SESSION['email'] ?? ''));
    }
}
