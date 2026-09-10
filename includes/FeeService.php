<?php
/**
 * FeeService - Core Business Logic & Financial Data Operations
 * Comprehensive Service Layer for ScholarAIMS ERP Finance Module
 */

require_once(__DIR__ . '/email_service.php');
require_once(__DIR__ . '/sms_helper.php');
require_once(__DIR__ . '/url_helpers.php');
require_once(__DIR__ . '/student_security_helpers.php');
require_once(__DIR__ . '/audit_helpers.php');
require_once(__DIR__ . '/ExamPolicyService.php');

class FeeService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $instTz;
    private static array $financeSettingsCache = [];

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $instTz = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->instTz = $instTz ?? new DateTimeZone('Asia/Karachi');
    }

    /**
     * Decrypt encrypted API keys using application master key
     */
    public function decryptApiKey(?string $encrypted): string {
        if (empty($encrypted)) return '';
        try {
            $data = base64_decode($encrypted);
            if (strlen($data) < 16) return '';
            $iv = substr($data, 0, 16);
            $encrypted_text = substr($data, 16);

            if (!defined('APP_ENCRYPTION_KEY')) {
                 error_log("CRITICAL: APP_ENCRYPTION_KEY missing. Cannot decrypt sensitive data.");
                 return '';
            }

            $key = hash('sha256', APP_ENCRYPTION_KEY . $this->institutionId, true);
            $decrypted = openssl_decrypt($encrypted_text, 'AES-256-CBC', $key, 0, $iv);
            return ($decrypted === false) ? '' : $decrypted;
        } catch (Throwable $e) {
            error_log("Exception in FeeService::decryptApiKey: " . $e->getMessage());
            return '';
        }
    }

    /**
     * Get aggregate dashboard financial statistics
     */
    public function getDashboardMetrics(): array {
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

    /**
     * Centralized Category Classification for Fee Heads & Titles
     * Inspired by FoxPro ERP fee classifications (Tuition, Auxiliary, SBTE/Board)
     */
    public static function classifyFeeCategory(string $title): string {
        $rawTitle = strtolower(trim($title));
        if (preg_match('/(sbte|board|exam|supplementary|scrutiny|repeat|admit)/i', $rawTitle)) {
            return 'sbte_board';
        } elseif (preg_match('/(lib|lab|uniform|prospectus|convocation|project|visit|id[_\s-]?card|penalty|fine|readm|admission|development|sports)/i', $rawTitle)) {
            return 'other_auxiliary';
        } else {
            return 'tuition_academic';
        }
    }

    /**
     * Resolve Customer-Facing Category Display Label
     *
     * Formats category display labels for views, tables, and reports without
     * hardcoding local board or exam wording. For 'sbte_board', renders
     * '{configured board label} & Exam Fees', falling back to 'Board & Exam Fees'.
     *
     * @param string $categoryType Internal category key ('sbte_board', 'other_auxiliary', 'tuition_academic')
     * @param string|null $boardLabel Configured board label (e.g. from ExamPolicyService)
     * @return string Human-friendly customer-facing display label
     */
    public static function getCategoryLabel(string $categoryType, ?string $boardLabel = null): string {
        switch ($categoryType) {
            case 'sbte_board':
                $clean = trim((string)$boardLabel);
                if ($clean === '' || strcasecmp($clean, 'Board') === 0) {
                    return 'Board & Exam Fees';
                }
                if (preg_match('/(&\s*Exam\s*Fees|Exam\s*Fees)$/i', $clean)) {
                    return $clean;
                }
                return "{$clean} & Exam Fees";

            case 'other_auxiliary':
                return 'Other & Auxiliary Fees';

            case 'tuition_academic':
            default:
                return 'Tuition & Academic';
        }
    }

    /**
     * Category Presentation Metadata
     *
     * @param string $categoryType Internal category key
     * @param string|null $boardLabel Configured board label for institution
     * @return array Metadata array with label, icon, and color
     */
    public static function getCategoryMeta(string $categoryType, ?string $boardLabel = null): array {
        $label = self::getCategoryLabel($categoryType, $boardLabel);
        switch ($categoryType) {
            case 'sbte_board':
                return [
                    'label' => $label,
                    'icon'  => 'user-graduate',
                    'color' => 'info'
                ];
            case 'other_auxiliary':
                return [
                    'label' => $label,
                    'icon'  => 'puzzle-piece',
                    'color' => 'warning'
                ];
            case 'tuition_academic':
            default:
                return [
                    'label' => $label,
                    'icon'  => 'graduation-cap',
                    'color' => 'primary'
                ];
        }
    }

    /**
     * Get Fee Heads from master catalog for current institution
     */
    public function getFeeHeads(?string $category = null, bool $activeOnly = true): array {
        $sql = "SELECT * FROM fee_heads WHERE institution_id = ?";
        $types = "i";
        $params = [$this->institutionId];

        if ($category !== null && in_array($category, ['tuition_academic', 'other_auxiliary', 'sbte_board'], true)) {
            $sql .= " AND category_type = ?";
            $types .= "s";
            $params[] = $category;
        }
        if ($activeOnly) {
            $sql .= " AND is_active = 1";
        }
        $sql .= " ORDER BY sort_order ASC, title ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res ?: [];
    }

    /**
     * Save/Configure Fee Head in institution catalog
     */
    public function saveFeeHead(string $title, ?string $category = null, float $defaultAmount = 0.0, ?string $code = null, ?string $description = null): array {
        $title = trim($title);
        if (empty($title) || strlen($title) > 150) {
            return ['status' => 'error', 'message' => 'Fee head title is required (max 150 chars)'];
        }
        if ($category === null || !in_array($category, ['tuition_academic', 'other_auxiliary', 'sbte_board'], true)) {
            $category = self::classifyFeeCategory($title);
        }
        $defaultAmount = max(0.0, $defaultAmount);

        $code = trim((string)$code);
        if (empty($code)) {
            $sanitized = preg_replace('/[^A-Za-z0-9]+/', '_', strtoupper($title));
            $sanitized = trim((string)$sanitized, '_');
            $code = substr($sanitized, 0, 50);
            if (empty($code)) {
                $code = 'HEAD_' . substr(md5($title), 0, 8);
            }
        } else {
            $code = substr((string)preg_replace('/[^A-Za-z0-9_-]+/', '', strtoupper($code)), 0, 50);
        }

        // Check if an existing fee head exists for this institution by head_code or title to prevent accidental duplicates
        $existStmt = $this->conn->prepare("SELECT id FROM fee_heads WHERE institution_id = ? AND (head_code = ? OR title = ?) LIMIT 1");
        if ($existStmt) {
            $existStmt->bind_param("iss", $this->institutionId, $code, $title);
            $existStmt->execute();
            $existing = $existStmt->get_result()->fetch_assoc();
            $existStmt->close();

            if ($existing) {
                $headId = (int)$existing['id'];
                $updStmt = $this->conn->prepare("UPDATE fee_heads SET head_code = ?, title = ?, category_type = ?, default_amount = ?, description = ? WHERE id = ? AND institution_id = ?");
                if (!$updStmt) {
                    return ['status' => 'error', 'message' => 'Database error: ' . $this->conn->error];
                }
                $updStmt->bind_param("sssdsii", $code, $title, $category, $defaultAmount, $description, $headId, $this->institutionId);
                $updStmt->execute();
                $updStmt->close();
                return ['status' => 'success', 'head_id' => $headId, 'message' => 'Fee head updated successfully'];
            }
        }

        $stmt = $this->conn->prepare("INSERT INTO fee_heads (institution_id, head_code, title, category_type, default_amount, description) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Database error: ' . $this->conn->error];
        }
        $stmt->bind_param("isssds", $this->institutionId, $code, $title, $category, $defaultAmount, $description);
        $stmt->execute();
        $headId = (int)$this->conn->insert_id;
        $stmt->close();

        return ['status' => 'success', 'head_id' => $headId, 'message' => 'Fee head saved successfully'];
    }

    /**
     * Seed sensible product defaults inspired by FoxPro other_name.DBF, counter_fee_name, voucher_other_name
     */
    public function ensureDefaultFeeHeads(): void {
        $checkStmt = $this->conn->prepare("SELECT COUNT(*) FROM fee_heads WHERE institution_id = ?");
        if (!$checkStmt) return;
        $checkStmt->bind_param("i", $this->institutionId);
        $checkStmt->execute();
        $cnt = (int)$checkStmt->get_result()->fetch_row()[0];
        $checkStmt->close();

        if ($cnt > 0) return;

        $defaults = [
            ['TUITION', 'Tuition Fee', 'tuition_academic', 0.0, 'Regular academic tuition charge'],
            ['ADMISSION', 'Admission & Registration Fee', 'tuition_academic', 0.0, 'One-time admission registration fee'],
            ['LIB_LAB', 'Library & Laboratory Charges', 'other_auxiliary', 0.0, 'Resource and practical lab fee'],
            ['ID_CARD', 'Student Identity Card', 'other_auxiliary', 0.0, 'Card issuance and renewal'],
            ['EXAM_REG', 'Board Examination Fee', 'sbte_board', 0.0, 'Board examination registration'],
            ['CERT_BONA', 'Bonafide & Character Certificate', 'other_auxiliary', 0.0, 'Official certificate issuance'],
            ['PROV_CERT', 'Provisional Certificate', 'other_auxiliary', 0.0, 'Provisional qualification certificate'],
            ['PROJECT_VISIT', 'Capstone Project & Industrial Visit Fee', 'other_auxiliary', 0.0, 'Field work and final year project'],
            ['CONVOCATION', 'Convocation & Gown Fee', 'other_auxiliary', 0.0, 'Graduation and convocation fee'],
            ['LATE_FINE', 'Late Payment Surcharge / Fine', 'other_auxiliary', 0.0, 'Penalties and surcharges'],
        ];

        $insStmt = $this->conn->prepare("INSERT IGNORE INTO fee_heads (institution_id, head_code, title, category_type, default_amount, is_system, description) VALUES (?, ?, ?, ?, ?, 1, ?)");
        if ($insStmt) {
            foreach ($defaults as $d) {
                $insStmt->bind_param("isssds", $this->institutionId, $d[0], $d[1], $d[2], $d[3], $d[4]);
                $insStmt->execute();
            }
            $insStmt->close();
        }
    }

    public function getConcessionPolicies(bool $activeOnly = false): array {
        $sql = "SELECT cp.*, fp.name AS fee_plan_name
                FROM fee_concession_policies cp
                JOIN fee_plans fp ON fp.id = cp.fee_plan_id AND fp.institution_id = cp.institution_id
                WHERE cp.institution_id = ?";
        if ($activeOnly) {
            $sql .= " AND cp.is_active = 1";
        }
        $sql .= " ORDER BY cp.is_active DESC, cp.name ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows ?: [];
    }

    public function saveConcessionPolicy(int $feePlanId, string $name, string $discountType, float $discountValue, string $reason, bool $isActive = true, ?int $policyId = null): array {
        $name = trim($name);
        $reason = trim($reason);
        if ($feePlanId <= 0 || $name === '' || strlen($name) > 150 || $reason === '' || strlen($reason) > 255) {
            return ['status' => 'error', 'message' => 'Concession policy name, plan, and reason are required.'];
        }
        if (!in_array($discountType, ['fixed', 'percent'], true)) {
            return ['status' => 'error', 'message' => 'Invalid concession type.'];
        }
        if ($discountValue <= 0 || $discountValue > 10000000 || ($discountType === 'percent' && $discountValue >= 100)) {
            return ['status' => 'error', 'message' => 'Invalid concession value.'];
        }

        $planStmt = $this->conn->prepare("SELECT id FROM fee_plans WHERE id = ? AND institution_id = ? LIMIT 1");
        $planStmt->bind_param("ii", $feePlanId, $this->institutionId);
        $planStmt->execute();
        $planExists = $planStmt->get_result()->num_rows > 0;
        $planStmt->close();
        if (!$planExists) {
            return ['status' => 'error', 'message' => 'Fee plan not found.'];
        }

        $active = $isActive ? 1 : 0;

        if ($policyId !== null && $policyId > 0) {
            $checkStmt = $this->conn->prepare("SELECT id FROM fee_concession_policies WHERE id = ? AND institution_id = ? LIMIT 1");
            $checkStmt->bind_param("ii", $policyId, $this->institutionId);
            $checkStmt->execute();
            $exists = $checkStmt->get_result()->num_rows > 0;
            $checkStmt->close();
            if (!$exists) {
                return ['status' => 'error', 'message' => 'Concession policy not found.'];
            }

            $dupStmt = $this->conn->prepare("SELECT id FROM fee_concession_policies WHERE institution_id = ? AND fee_plan_id = ? AND id != ? LIMIT 1");
            $dupStmt->bind_param("iii", $this->institutionId, $feePlanId, $policyId);
            $dupStmt->execute();
            if ($dupStmt->get_result()->num_rows > 0) {
                $dupStmt->close();
                return ['status' => 'error', 'message' => 'The selected fee plan already has another concession policy assigned.'];
            }
            $dupStmt->close();

            $stmt = $this->conn->prepare(
                "UPDATE fee_concession_policies 
                 SET fee_plan_id = ?, name = ?, discount_type = ?, discount_value = ?, reason = ?, is_active = ?
                 WHERE id = ? AND institution_id = ?"
            );
            if (!$stmt) return ['status' => 'error', 'message' => 'Database error: ' . $this->conn->error];
            $stmt->bind_param("issdsiii", $feePlanId, $name, $discountType, $discountValue, $reason, $active, $policyId, $this->institutionId);
            $stmt->execute();
            $stmt->close();

            return ['status' => 'success', 'policy_id' => $policyId, 'message' => 'Concession policy updated successfully.'];
        }

        $stmt = $this->conn->prepare(
            "INSERT INTO fee_concession_policies (institution_id, fee_plan_id, name, discount_type, discount_value, reason, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE name = VALUES(name), discount_type = VALUES(discount_type),
                 discount_value = VALUES(discount_value), reason = VALUES(reason), is_active = VALUES(is_active)"
        );
        if (!$stmt) return ['status' => 'error', 'message' => 'Database error: ' . $this->conn->error];
        $stmt->bind_param("iissdsi", $this->institutionId, $feePlanId, $name, $discountType, $discountValue, $reason, $active);
        $stmt->execute();
        $policyId = (int)($this->conn->insert_id ?: 0);
        $stmt->close();

        return ['status' => 'success', 'policy_id' => $policyId, 'message' => 'Concession policy saved successfully.'];
    }

    public function toggleConcessionPolicy(int $policyId): array {
        if ($policyId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid concession policy ID.'];
        }
        $stmt = $this->conn->prepare("UPDATE fee_concession_policies SET is_active = IF(is_active = 1, 0, 1) WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Database error: ' . $this->conn->error];
        }
        $stmt->bind_param("ii", $policyId, $this->institutionId);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected > 0) {
            $statusStmt = $this->conn->prepare("SELECT is_active FROM fee_concession_policies WHERE id = ? AND institution_id = ? LIMIT 1");
            $statusStmt->bind_param("ii", $policyId, $this->institutionId);
            $statusStmt->execute();
            $newActive = (int)($statusStmt->get_result()->fetch_row()[0] ?? 0);
            $statusStmt->close();
            return [
                'status' => 'success',
                'is_active' => $newActive,
                'message' => $newActive ? 'Concession policy enabled.' : 'Concession policy disabled.'
            ];
        }
        return ['status' => 'error', 'message' => 'Concession policy not found.'];
    }

    public function deleteConcessionPolicy(int $policyId): array {
        if ($policyId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid concession policy ID.'];
        }
        $stmt = $this->conn->prepare("DELETE FROM fee_concession_policies WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Database error: ' . $this->conn->error];
        }
        $stmt->bind_param("ii", $policyId, $this->institutionId);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected > 0) {
            return ['status' => 'success', 'message' => 'Concession policy deleted successfully.'];
        }
        return ['status' => 'error', 'message' => 'Concession policy not found or already deleted.'];
    }

    /**
     * Get Fee Structures
     */
    public function getFeeStructures(): array {
        $structures = [];
        $q = "SELECT fs.*, d.name as dept_name, t.name as tech_name
              FROM fee_structures fs
              LEFT JOIN departments d ON fs.department_id = d.id AND d.institution_id = fs.institution_id
              LEFT JOIN technologies t ON fs.technology_id = t.id AND EXISTS (
                  SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = fs.institution_id
              )
              WHERE fs.institution_id = ? ORDER BY fs.sort_order ASC, fs.id DESC";
        $stmt = $this->conn->prepare($q);
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) $structures[] = $r;
        $stmt->close();
        return $structures;
    }

    /**
     * Save Fee Structure
     */
    public function saveStructure(string $title, float $amount, string $frequency, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array {
        if (empty($title) || strlen($title) > 255) {
            return ['status' => 'error', 'message' => 'Fee title is required (max 255 chars)'];
        }
        if ($amount <= 0 || $amount > 10000000) {
            return ['status' => 'error', 'message' => 'Amount must be between 0 and 10,000,000'];
        }
        if (!in_array($frequency, ['monthly', 'yearly', 'one_time'])) {
            return ['status' => 'error', 'message' => 'Invalid frequency'];
        }

        $this->conn->begin_transaction();
        try {
            $chk_stmt = $this->conn->prepare("SELECT id FROM fee_structures WHERE institution_id = ? AND title = ? FOR UPDATE");
            $chk_stmt->bind_param("is", $this->institutionId, $title);
            $chk_stmt->execute();
            if ($chk_stmt->get_result()->num_rows > 0) {
                $chk_stmt->close();
                throw new Exception("A Fee Category with the title '$title' already exists.");
            }
            $chk_stmt->close();

            $stmt = $this->conn->prepare("INSERT INTO fee_structures (institution_id, title, amount, frequency, class_name, department_id, technology_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isdssii", $this->institutionId, $title, $amount, $frequency, $className, $deptId, $techId);
            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }
            $stmt->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "FEE_STRUCTURE_SAVE", "Saved fee structure: $title (Amount: $amount, Freq: $frequency)");
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Fee structure saved successfully'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Update Fee Structure
     */
    public function updateStructure(int $id, string $title, float $amount, string $frequency, string $category, string $description, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array {
        if ($id <= 0) return ['status' => 'error', 'message' => 'Invalid structure ID'];
        if (empty($title) || strlen($title) > 255) return ['status' => 'error', 'message' => 'Fee title is required (max 255 chars)'];
        if ($amount <= 0 || $amount > 10000000) return ['status' => 'error', 'message' => 'Amount must be between 0 and 10,000,000'];
        if (!in_array($frequency, ['monthly', 'yearly', 'one_time'])) return ['status' => 'error', 'message' => 'Invalid frequency'];

        $this->conn->begin_transaction();
        try {
            $chk = $this->conn->prepare("SELECT id FROM fee_structures WHERE institution_id = ? AND title = ? AND id != ? FOR UPDATE");
            $chk->bind_param("isi", $this->institutionId, $title, $id);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $chk->close();
                throw new Exception("Another fee structure with title '$title' already exists.");
            }
            $chk->close();

            $stmt = $this->conn->prepare("UPDATE fee_structures SET title=?, amount=?, frequency=?, class_name=?, department_id=?, technology_id=?, category=?, description=? WHERE id=? AND institution_id=?");
            $stmt->bind_param("sdssiissii", $title, $amount, $frequency, $className, $deptId, $techId, $category, $description, $id, $this->institutionId);
            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }
            $stmt->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "FEE_STRUCTURE_UPDATE", "Updated fee structure ID $id: $title (Amount: $amount, Freq: $frequency)");
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Fee structure updated successfully'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Delete Fee Structure
     */
    public function deleteStructure(int $id, string $userEmail): array {
        $get_title = $this->conn->prepare("SELECT title FROM fee_structures WHERE id = ? AND institution_id = ?");
        $get_title->bind_param("ii", $id, $this->institutionId);
        $get_title->execute();
        $st_title = $get_title->get_result()->fetch_assoc()['title'] ?? 'Unknown';
        $get_title->close();

        $stmt = $this->conn->prepare("DELETE FROM fee_structures WHERE id=? AND institution_id=?");
        $stmt->bind_param("ii", $id, $this->institutionId);
        if ($stmt->execute()) {
             logAdminAction($this->conn, $this->institutionId, $userEmail, "FEE_STRUCTURE_DELETE", "Deleted fee structure: $st_title (ID: $id)");
             $stmt->close();
             return ['status' => 'success'];
        }
        $stmt->close();
        return ['status' => 'error', 'message' => 'Database error'];
    }

    /**
     * Toggle Fee Structure Active Status
     */
    public function toggleStructure(int $id): array {
        $stmt = $this->conn->prepare("UPDATE fee_structures SET is_active = 1 - is_active WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $id, $this->institutionId);
        $success = $stmt->execute();
        $stmt->close();
        return $success ? ['status' => 'success'] : ['status' => 'error', 'message' => 'Failed to toggle status'];
    }

    /**
     * Get Fee Plans with Line Items
     */
    public function getFeePlans(): array {
        $fee_plans = [];
        $q = "SELECT fp.*, d.name as dept_name, t.name as tech_name, asess.name as session_name
              FROM fee_plans fp
              LEFT JOIN departments d ON fp.department_id = d.id AND d.institution_id = fp.institution_id
              LEFT JOIN technologies t ON fp.technology_id = t.id AND EXISTS (
                  SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = fp.institution_id
              )
              LEFT JOIN academic_sessions asess ON fp.session_id = asess.id AND asess.institution_id = fp.institution_id
              WHERE fp.institution_id = ? AND fp.is_active = 1
              ORDER BY fp.sort_order ASC, fp.id DESC";
        $stmt = $this->conn->prepare($q);
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $r['items'] = [];
            $r['concession_policy'] = null;
            $r['invoice_count'] = 0;
            $r['student_count'] = 0;
            $fee_plans[$r['id']] = $r;
        }
        $stmt->close();

        if (!empty($fee_plans)) {
            $plan_ids = array_keys($fee_plans);
            $placeholders = implode(',', array_fill(0, count($plan_ids), '?'));
            $types = str_repeat('i', count($plan_ids));
            $q3 = "SELECT pi.*, fh.title AS head_title, fh.head_code, fh.category_type AS head_category
                   FROM fee_plan_items pi
                   JOIN fee_plans fp ON pi.plan_id = fp.id
                   LEFT JOIN fee_heads fh ON pi.fee_head_id = fh.id AND fh.institution_id = fp.institution_id
                   WHERE pi.plan_id IN ($placeholders)
                   ORDER BY pi.plan_id ASC, pi.sort_order ASC";
            $stmt3 = $this->conn->prepare($q3);
            $stmt3->bind_param($types, ...$plan_ids);
            $stmt3->execute();
            $res3 = $stmt3->get_result();
            while ($r = $res3->fetch_assoc()) {
                if (isset($fee_plans[$r['plan_id']])) {
                    $fee_plans[$r['plan_id']]['items'][] = $r;
                }
            }
            $stmt3->close();

            // Fetch attached concession policies in bulk
            $qConc = "SELECT cp.* FROM fee_concession_policies cp WHERE cp.institution_id = ? AND cp.fee_plan_id IN ($placeholders)";
            $stmtConc = $this->conn->prepare($qConc);
            if ($stmtConc) {
                $bindTypes = "i" . $types;
                $stmtConc->bind_param($bindTypes, $this->institutionId, ...$plan_ids);
                $stmtConc->execute();
                $resConc = $stmtConc->get_result();
                while ($c = $resConc->fetch_assoc()) {
                    if (isset($fee_plans[$c['fee_plan_id']])) {
                        $fee_plans[$c['fee_plan_id']]['concession_policy'] = $c;
                    }
                }
                $stmtConc->close();
            }

            // Fetch invoice & student usage count in bulk
            $qInv = "SELECT fee_plan_id, COUNT(id) AS invoice_count, COUNT(DISTINCT student_id) AS student_count 
                     FROM fee_invoices 
                     WHERE institution_id = ? AND fee_plan_id IN ($placeholders) 
                     GROUP BY fee_plan_id";
            $stmtInv = $this->conn->prepare($qInv);
            if ($stmtInv) {
                $bindTypes = "i" . $types;
                $stmtInv->bind_param($bindTypes, $this->institutionId, ...$plan_ids);
                $stmtInv->execute();
                $resInv = $stmtInv->get_result();
                while ($inv = $resInv->fetch_assoc()) {
                    if (isset($fee_plans[$inv['fee_plan_id']])) {
                        $fee_plans[$inv['fee_plan_id']]['invoice_count'] = (int)$inv['invoice_count'];
                        $fee_plans[$inv['fee_plan_id']]['student_count'] = (int)$inv['student_count'];
                    }
                }
                $stmtInv->close();
            }
        }
        return array_values($fee_plans);
    }

    /**
     * Get Single Plan Details
     */
    public function getPlanDetails(int $id): array {
        $ps = $this->conn->prepare("SELECT fp.*, d.name as dept_name, t.name as tech_name
            FROM fee_plans fp
            LEFT JOIN departments d ON fp.department_id = d.id AND d.institution_id = fp.institution_id
            LEFT JOIN technologies t ON fp.technology_id = t.id AND EXISTS (
                SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = fp.institution_id
            )
            WHERE fp.id = ? AND fp.institution_id = ?");
        $ps->bind_param("ii", $id, $this->institutionId);
        $ps->execute();
        $plan = $ps->get_result()->fetch_assoc();
        $ps->close();
        if (!$plan) return ['status' => 'error', 'message' => 'Plan not found'];

        $is = $this->conn->prepare("SELECT pi.*, fh.title AS head_title, fh.head_code, fh.category_type AS head_category
            FROM fee_plan_items pi
            LEFT JOIN fee_heads fh ON pi.fee_head_id = fh.id AND fh.institution_id = ?
            WHERE pi.plan_id = ?
            ORDER BY pi.sort_order ASC");
        $is->bind_param("ii", $this->institutionId, $id);
        $is->execute();
        $items = [];
        $r = $is->get_result();
        while ($row = $r->fetch_assoc()) $items[] = $row;
        $is->close();

        return [
            'status' => 'success',
            'plan' => $plan,
            'items' => $items,
            'fee_heads' => $this->getFeeHeads(null, true)
        ];
    }

    /**
     * Get next dedicated challan sequence number based on institution scope
     */
    public function getNextChallanSequenceNo(?int $sessionId = null): ?int {
        $stmt = $this->conn->prepare("SELECT challan_sequence_scope FROM institutions WHERE id = ?");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $scope = $stmt->get_result()->fetch_assoc()['challan_sequence_scope'] ?? 'invoice';
        $stmt->close();

        if ($scope === 'invoice') {
            return null;
        }

        $scope_key = 'inst_' . $this->institutionId;
        if ($scope === 'year') {
            $scope_key = 'year_' . (new DateTime('now', $this->instTz))->format('Y');
        } elseif ($scope === 'session') {
            $sid = $sessionId ?: ($this->activeSessionId ?: 0);
            $scope_key = 'sess_' . $sid;
        }

        $chk = $this->conn->prepare("SELECT next_seq FROM fee_challan_sequences WHERE institution_id = ? AND scope_key = ? FOR UPDATE");
        $chk->bind_param("is", $this->institutionId, $scope_key);
        $chk->execute();
        $res = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($res) {
            $seq = (int)$res['next_seq'];
            $upd = $this->conn->prepare("UPDATE fee_challan_sequences SET next_seq = next_seq + 1 WHERE institution_id = ? AND scope_key = ?");
            $upd->bind_param("is", $this->institutionId, $scope_key);
            $upd->execute();
            $upd->close();
        } else {
            $seq = 1;
            $ins = $this->conn->prepare("INSERT INTO fee_challan_sequences (institution_id, scope_key, next_seq) VALUES (?, ?, 2)");
            $ins->bind_param("is", $this->institutionId, $scope_key);
            $ins->execute();
            $ins->close();
        }

        return $seq;
    }

    /**
     * Save Fee Plan (Create or Update)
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
        $installmentNos = [];
        $academicYearNos = [];
        $skipForDirectEntry = [];
        $itemNotes = [];
        $itemMandatory = [];
        $userEmail = '';
        $feeHeadIds = [];

        if (count($extraArgs) >= 6) {
            $installmentNos = is_array($extraArgs[0]) ? $extraArgs[0] : [];
            $academicYearNos = is_array($extraArgs[1]) ? $extraArgs[1] : [];
            $skipForDirectEntry = is_array($extraArgs[2]) ? $extraArgs[2] : [];
            $itemNotes = is_array($extraArgs[3]) ? $extraArgs[3] : [];
            $itemMandatory = is_array($extraArgs[4]) ? $extraArgs[4] : [];
            $userEmail = (string)($extraArgs[5] ?? '');
            $feeHeadIds = isset($extraArgs[6]) && is_array($extraArgs[6]) ? $extraArgs[6] : [];
        } else {
            $itemNotes = isset($extraArgs[0]) && is_array($extraArgs[0]) ? $extraArgs[0] : [];
            $itemMandatory = isset($extraArgs[1]) && is_array($extraArgs[1]) ? $extraArgs[1] : [];
            $userEmail = isset($extraArgs[2]) ? (string)$extraArgs[2] : '';
        }

        $valid_types = ['admission', 'tuition', 'monthly', 'scholarship', 'supplementary', 'custom'];
        if (empty($name) || strlen($name) > 255) return ['status' => 'error', 'message' => 'Plan name is required (max 255 chars)'];
        if (!in_array($planType, $valid_types)) return ['status' => 'error', 'message' => 'Invalid plan type'];
        if (empty($itemLabels)) return ['status' => 'error', 'message' => 'Please add at least one fee item to this plan.'];

        foreach ($itemLabels as $i => $label) {
            $label = trim($label);
            if (empty($label)) continue;
            if (isset($installmentNos[$i]) && $installmentNos[$i] !== '' && $installmentNos[$i] !== null) {
                $rawInst = trim((string)$installmentNos[$i]);
                if (!ctype_digit($rawInst)) {
                    return ['status' => 'error', 'message' => 'Installment number must be an integer between 1 and 14'];
                }
                $ino = intval($rawInst);
                if ($ino < 1 || $ino > 14) {
                    return ['status' => 'error', 'message' => 'Installment number must be between 1 and 14'];
                }
            }
            if (isset($academicYearNos[$i]) && $academicYearNos[$i] !== '' && $academicYearNos[$i] !== null) {
                $rawAy = trim((string)$academicYearNos[$i]);
                if (!ctype_digit($rawAy)) {
                    return ['status' => 'error', 'message' => 'Academic period must be an integer between 1 and 3'];
                }
                $ay = intval($rawAy);
                if ($ay < 1 || $ay > 3) {
                    return ['status' => 'error', 'message' => 'Academic period must be between 1 and 3'];
                }
            }
        }

        $this->conn->begin_transaction();
        try {
            if ($planId > 0) {
                $chk = $this->conn->prepare("SELECT id FROM fee_plans WHERE id = ? AND institution_id = ?");
                $chk->bind_param("ii", $planId, $this->institutionId);
                $chk->execute();
                if ($chk->get_result()->num_rows === 0) throw new Exception("Fee plan not found or access denied.");
                $chk->close();

                $upd = $this->conn->prepare("UPDATE fee_plans SET name=?, plan_type=?, description=?, applies_to_class=?, department_id=?, technology_id=?, session_id=? WHERE id=? AND institution_id=?");
                $upd->bind_param("ssssiiiii", $name, $planType, $description, $appliesClass, $deptId, $techId, $planSessionId, $planId, $this->institutionId);
                $upd->execute();
                $upd->close();

                $del = $this->conn->prepare("DELETE FROM fee_plan_items WHERE plan_id = ?");
                $del->bind_param("i", $planId);
                $del->execute();
                $del->close();
                $log_action = "FEE_PLAN_UPDATE";
                $log_msg = "Updated fee plan: $name (ID: $planId)";
            } else {
                $ins = $this->conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, description, applies_to_class, department_id, technology_id, session_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->bind_param("issssiii", $this->institutionId, $name, $planType, $description, $appliesClass, $deptId, $techId, $planSessionId);
                $ins->execute();
                $planId = $this->conn->insert_id;
                $ins->close();
                $log_action = "FEE_PLAN_CREATE";
                $log_msg = "Created fee plan: $name (ID: $planId)";
            }

            $ins_item = $this->conn->prepare("INSERT INTO fee_plan_items (plan_id, fee_head_id, label, amount, installment_no, academic_year_no, skip_for_direct_entry, notes, is_mandatory, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $valid_items = 0;
            foreach ($itemLabels as $i => $label) {
                $label = trim($label);
                if (empty($label)) continue;
                $amt = floatval($itemAmounts[$i] ?? 0);
                $rawHead = isset($feeHeadIds[$i]) ? trim((string)$feeHeadIds[$i]) : '';
                if ($rawHead !== '' && !ctype_digit($rawHead)) {
                    throw new Exception("Invalid fee head selected for item '" . htmlspecialchars($label) . "'.");
                }
                $fee_head_id = ($rawHead !== '') ? intval($rawHead) : null;
                if ($fee_head_id !== null && $fee_head_id > 0) {
                    $fhCheck = $this->conn->prepare("SELECT id FROM fee_heads WHERE id = ? AND institution_id = ? LIMIT 1");
                    $fhCheck->bind_param("ii", $fee_head_id, $this->institutionId);
                    $fhCheck->execute();
                    if ($fhCheck->get_result()->num_rows === 0) {
                        throw new Exception("Fee head ID $fee_head_id does not belong to this institution.");
                    }
                    $fhCheck->close();
                } else {
                    $fee_head_id = null;
                }

                $rawInst = isset($installmentNos[$i]) ? trim((string)$installmentNos[$i]) : '';
                $inst_no = ($rawInst !== '' && ctype_digit($rawInst)) ? intval($rawInst) : null;
                $rawAy = isset($academicYearNos[$i]) ? trim((string)$academicYearNos[$i]) : '';
                $acad_yr = ($rawAy !== '' && ctype_digit($rawAy)) ? intval($rawAy) : null;
                $skip_dir = !empty($skipForDirectEntry[$i]) ? 1 : 0;
                $note = trim($itemNotes[$i] ?? '');
                $mand = isset($itemMandatory[$i]) ? 1 : 0;
                $ins_item->bind_param("iisdiiisii", $planId, $fee_head_id, $label, $amt, $inst_no, $acad_yr, $skip_dir, $note, $mand, $i);
                $ins_item->execute();
                $valid_items++;
            }
            $ins_item->close();
            if ($valid_items === 0) throw new Exception("No valid fee items were provided.");

            $sum_stmt = $this->conn->prepare("UPDATE fee_plans SET total_amount = (SELECT COALESCE(SUM(amount), 0) FROM fee_plan_items WHERE plan_id = ?) WHERE id = ? AND institution_id = ?");
            $sum_stmt->bind_param("iii", $planId, $planId, $this->institutionId);
            $sum_stmt->execute();
            $sum_stmt->close();

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, $log_action, $log_msg . " | Items: $valid_items");
            return ['status' => 'success', 'message' => 'Fee plan saved successfully'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Delete Fee Plan
     */
    public function deletePlan(int $id, string $userEmail): array {
        $get = $this->conn->prepare("SELECT name FROM fee_plans WHERE id = ? AND institution_id = ?");
        $get->bind_param("ii", $id, $this->institutionId);
        $get->execute();
        $plan_name = $get->get_result()->fetch_assoc()['name'] ?? 'Unknown';
        $get->close();

        $stmt = $this->conn->prepare("DELETE FROM fee_plans WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $id, $this->institutionId);
        if ($stmt->execute()) {
            logAdminAction($this->conn, $this->institutionId, $userEmail, "FEE_PLAN_DELETE", "Deleted fee plan: $plan_name (ID: $id)");
            $stmt->close();
            return ['status' => 'success'];
        }
        $stmt->close();
        return ['status' => 'error', 'message' => 'Failed to delete fee plan'];
    }

    /**
     * Clone Fee Plan
     */
    public function clonePlan(int $sourceId, int $targetSessionId, string $newName, string $userEmail): array {
        if ($sourceId <= 0 || $targetSessionId <= 0 || empty($newName)) {
            return ['status' => 'error', 'message' => 'Source, Target Session, and New Name are required.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT plan_type, total_amount, description, applies_to_class, department_id, technology_id FROM fee_plans WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("ii", $sourceId, $this->institutionId);
            $stmt->execute();
            $source = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$source) throw new Exception("Source plan not found.");

            $ins = $this->conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, description, applies_to_class, department_id, technology_id, session_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
            $ins->bind_param("isssdssii", $this->institutionId, $newName, $source['plan_type'], $source['total_amount'], $source['description'], $source['applies_to_class'], $source['department_id'], $source['technology_id'], $targetSessionId);
            $ins->execute();
            $new_plan_id = $this->conn->insert_id;
            $ins->close();

            $items_stmt = $this->conn->prepare("SELECT fee_head_id, label, amount, installment_no, academic_year_no, skip_for_direct_entry, notes, is_mandatory, sort_order FROM fee_plan_items WHERE plan_id = ?");
            $items_stmt->bind_param("i", $sourceId);
            $items_stmt->execute();
            $items_res = $items_stmt->get_result();

            $ins_item = $this->conn->prepare("INSERT INTO fee_plan_items (plan_id, fee_head_id, label, amount, installment_no, academic_year_no, skip_for_direct_entry, notes, is_mandatory, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            while ($item = $items_res->fetch_assoc()) {
                $ins_item->bind_param("iisdiiisii", $new_plan_id, $item['fee_head_id'], $item['label'], $item['amount'], $item['installment_no'], $item['academic_year_no'], $item['skip_for_direct_entry'], $item['notes'], $item['is_mandatory'], $item['sort_order']);
                $ins_item->execute();
            }
            $items_stmt->close();
            $ins_item->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "FEE_PLAN_CLONE", "Cloned Plan ID $sourceId to new Plan: $newName (Session ID: $targetSessionId)");
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Plan cloned successfully!', 'new_plan_id' => $new_plan_id];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Cloning failed: ' . $e->getMessage()];
        }
    }

    /**
     * Create Single Invoice
     */
    public function createInvoice(int $studentId, string $title, float $amount, string $dueDate, ?int $feePlanId, int $userId, string $userEmail, array $institution, ?array $smsSettings = null): array {
        if ($studentId <= 0) return ['status' => 'error', 'message' => 'Please select a valid student'];

        $verify_stmt = $this->conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ?");
        $verify_stmt->bind_param("ii", $studentId, $this->institutionId);
        $verify_stmt->execute();
        if ($verify_stmt->get_result()->num_rows === 0) {
            $verify_stmt->close();
            return ['status' => 'error', 'message' => 'Invalid student selected'];
        }
        $verify_stmt->close();

        $adm_stmt = $this->conn->prepare("SELECT admission_type FROM students WHERE id = ? AND institution_id = ?");
        $adm_stmt->bind_param("ii", $studentId, $this->institutionId);
        $adm_stmt->execute();
        $adm_res = $adm_stmt->get_result()->fetch_assoc();
        $adm_stmt->close();
        $is_direct_entry = (($adm_res['admission_type'] ?? '') === 'direct_2nd_year');

        if ($feePlanId && $feePlanId > 0) {
            $p_stmt = $this->conn->prepare("SELECT name, total_amount FROM fee_plans WHERE id = ? AND institution_id = ?");
            $p_stmt->bind_param("ii", $feePlanId, $this->institutionId);
            $p_stmt->execute();
            $plan_data = $p_stmt->get_result()->fetch_assoc();
            $p_stmt->close();
            if (!$plan_data) {
                return ['status' => 'error', 'message' => 'Invalid fee plan selected'];
            }
            if (empty($title)) $title = $plan_data['name'];
            if ($amount <= 0) {
                if ($is_direct_entry) {
                    $sum_stmt = $this->conn->prepare("SELECT COALESCE(SUM(amount), 0) as direct_total FROM fee_plan_items WHERE plan_id = ? AND skip_for_direct_entry = 0");
                    $sum_stmt->bind_param("i", $feePlanId);
                    $sum_stmt->execute();
                    $amount = floatval($sum_stmt->get_result()->fetch_assoc()['direct_total'] ?? 0);
                    $sum_stmt->close();
                } else {
                    $amount = floatval($plan_data['total_amount']);
                }
            }
        }

        $grossAmount = $amount;
        $discountAmount = 0.0;
        $discountReason = null;
        if ($feePlanId && $feePlanId > 0) {
            $policy = $this->getActiveConcessionPolicyForPlan($feePlanId);
            if ($policy) {
                $discountAmount = $this->calculateConcessionAmount($grossAmount, $policy);
                if ($discountAmount > 0) {
                    $amount = round($grossAmount - $discountAmount, 2);
                    $discountReason = $policy['reason'];
                }
            }
        }

        if (empty($title) || strlen($title) > 255) return ['status' => 'error', 'message' => 'Invoice title is required (max 255 chars)'];
        if ($amount <= 0 || $amount > 10000000) return ['status' => 'error', 'message' => 'Amount must be between 0 and 10,000,000'];

        $date_obj = DateTime::createFromFormat('Y-m-d', $dueDate);
        if (!$date_obj || $date_obj->format('Y-m-d') !== $dueDate) {
            return ['status' => 'error', 'message' => 'Invalid due date format'];
        }

        $now = new DateTime('now', $this->instTz);
        $consumer_number = $now->format('ym') . str_pad($studentId, 6, '0', STR_PAD_LEFT) . bin2hex(random_bytes(3));
        $token = bin2hex(random_bytes(32));

        $this->conn->begin_transaction();
        try {
            $challan_seq = $this->getNextChallanSequenceNo($this->activeSessionId);
            $stmt = $this->conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, title, due_date, total_amount, discount_amount, discount_reason, status, paid_amount, consumer_number, challan_sequence_no, token, email_sent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?, ?, 1)");
            $stmt->bind_param("iiiissddssis", $this->institutionId, $this->activeSessionId, $studentId, $feePlanId, $title, $dueDate, $amount, $discountAmount, $discountReason, $consumer_number, $challan_seq, $token);
            if (!$stmt->execute()) {
                throw new Exception($stmt->error, $this->conn->errno);
            }
            $new_invoice_id = $this->conn->insert_id;
            $stmt->close();

            // Phase 4: Persist itemized line items into fee_invoice_items
            $planItems = [];
            if ($feePlanId && $feePlanId > 0) {
                $piStmt = $this->conn->prepare("SELECT pi.id, pi.fee_head_id, pi.label, pi.amount, pi.skip_for_direct_entry, pi.sort_order, fh.category_type AS head_category
                                                FROM fee_plan_items pi
                                                JOIN fee_plans fp ON pi.plan_id = fp.id
                                                LEFT JOIN fee_heads fh ON pi.fee_head_id = fh.id AND fh.institution_id = fp.institution_id
                                                WHERE pi.plan_id = ? AND fp.institution_id = ?
                                                ORDER BY pi.sort_order ASC, pi.id ASC");
                if ($piStmt) {
                    $piStmt->bind_param("ii", $feePlanId, $this->institutionId);
                    $piStmt->execute();
                    $piRes = $piStmt->get_result();
                    while ($piRow = $piRes->fetch_assoc()) {
                        if ($is_direct_entry && !empty($piRow['skip_for_direct_entry'])) {
                            continue;
                        }
                        $planItems[] = $piRow;
                    }
                    $piStmt->close();
                }
            }

            $itemInsStmt = $this->conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_plan_item_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, 0.00, 0.00, ?)");

            if (!empty($planItems)) {
                $planSum = (float)array_sum(array_column($planItems, 'amount'));
                $totalAllocated = 0.0;
                $itemCount = count($planItems);

                foreach ($planItems as $idx => $pItem) {
                    $isLast = ($idx === $itemCount - 1);
                    $rawAmt = (float)$pItem['amount'];
                    if (abs($planSum - $grossAmount) < 0.005 || $planSum <= 0.001) {
                        $itemAmt = $isLast ? round($grossAmount - $totalAllocated, 2) : round($rawAmt, 2);
                    } else {
                        $itemAmt = $isLast ? round($grossAmount - $totalAllocated, 2) : round(($rawAmt / $planSum) * $grossAmount, 2);
                    }
                    $totalAllocated += $itemAmt;
                    $itemCategory = !empty($pItem['head_category']) ? $pItem['head_category'] : self::classifyFeeCategory($pItem['label']);
                    $planItemId = (int)$pItem['id'];
                    $sortOrder = (int)($pItem['sort_order'] ?? $idx);

                    $itemInsStmt->bind_param("iiissdi", $this->institutionId, $new_invoice_id, $planItemId, $pItem['label'], $itemCategory, $itemAmt, $sortOrder);
                    $itemInsStmt->execute();
                }
            } else {
                $itemCategory = self::classifyFeeCategory($title);
                $nullPlanItemId = null;
                $zeroSort = 0;
                $itemInsStmt->bind_param("iiissdi", $this->institutionId, $new_invoice_id, $nullPlanItemId, $title, $itemCategory, $amount, $zeroSort);
                $itemInsStmt->execute();
            }
            $itemInsStmt->close();
            if ($discountAmount > 0) {
                $this->allocateInvoiceDiscountToItems($new_invoice_id, $discountAmount);
            }

            $get_sname = $this->conn->prepare("SELECT name FROM students WHERE id = ? AND institution_id = ?");
            $get_sname->bind_param("ii", $studentId, $this->institutionId);
            $get_sname->execute();
            $s_name = $get_sname->get_result()->fetch_assoc()['name'] ?? 'Unknown Student';
            $get_sname->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_CREATE", "Created invoice #$new_invoice_id for $s_name (Student ID: $studentId) (Amount: $amount)");
            $this->conn->commit();

            // Send notification
            $e_row = null;
            try {
                $e_stmt = $this->conn->prepare("SELECT s.id, s.name, s.parent_phone, s.class_name, s.section, COALESCE(u.email, s.email) as email FROM students s LEFT JOIN users u ON (s.username = u.username OR s.roll_no = u.username) WHERE s.id = ? AND s.institution_id = ?");
                $e_stmt->bind_param("ii", $studentId, $this->institutionId);
                $e_stmt->execute();
                $e_row = $e_stmt->get_result()->fetch_assoc();
                $e_stmt->close();

                if ($e_row && !empty($e_row['email'])) {
                    EmailService::sendFeeInvoice($e_row['email'], $e_row['name'], $title, $amount, $dueDate, $new_invoice_id, $institution['institution_name'] ?? 'Your Institution');
                }
            } catch (Throwable $e) {
                error_log("Fee Invoice Email failed for student $studentId: " . $e->getMessage());
            }

            return ['status' => 'success', 'message' => 'Invoice created successfully', 'invoice_id' => $new_invoice_id];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ($e->getCode() === 1062 || strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return ['status' => 'error', 'message' => 'Duplicate Entry: This student already has an invoice with this title and due date.'];
            }
            return ['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()];
        }
    }

    private function getActiveConcessionPolicyForPlan(int $feePlanId): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM fee_concession_policies WHERE institution_id = ? AND fee_plan_id = ? AND is_active = 1 LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $this->institutionId, $feePlanId);
        $stmt->execute();
        $policy = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $policy ?: null;
    }

    private function calculateConcessionAmount(float $grossAmount, array $policy): float {
        $value = (float)($policy['discount_value'] ?? 0);
        if ($grossAmount <= 0 || $value <= 0) return 0.0;
        $discount = (($policy['discount_type'] ?? '') === 'percent')
            ? round($grossAmount * ($value / 100), 2)
            : round($value, 2);
        return min($discount, round($grossAmount - 0.01, 2));
    }

    private function allocateInvoiceDiscountToItems(int $invoiceId, float $discountAmount): void {
        if ($discountAmount <= 0) return;
        $sel = $this->conn->prepare("SELECT id, amount FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ? ORDER BY sort_order ASC, id ASC FOR UPDATE");
        if (!$sel) return;
        $sel->bind_param("ii", $invoiceId, $this->institutionId);
        $sel->execute();
        $items = $sel->get_result()->fetch_all(MYSQLI_ASSOC);
        $sel->close();
        if (empty($items)) return;

        $sum = (float)array_sum(array_column($items, 'amount'));
        if ($sum <= 0.001) return;
        $allocated = 0.0;
        $count = count($items);
        $upd = $this->conn->prepare("UPDATE fee_invoice_items SET discount_amount = ? WHERE id = ? AND institution_id = ?");
        if (!$upd) return;
        foreach ($items as $idx => $item) {
            $isLast = ($idx === $count - 1);
            $itemDiscount = $isLast
                ? round(max(0.0, $discountAmount - $allocated), 2)
                : round(((float)$item['amount'] / $sum) * $discountAmount, 2);
            $allocated += $itemDiscount;
            $upd->bind_param("dii", $itemDiscount, $item['id'], $this->institutionId);
            $upd->execute();
        }
        $upd->close();
    }

    /**
     * Record Invoice Payment
     */
    public function recordPayment(int $invoiceId, float $amount, string $method, int $userId, string $userEmail, array $institution, ?string $paymentDate = null): array {
        $allowed_methods = ['cash', 'bank', 'online', 'cheque', 'bank_transfer', 'other'];
        if (!in_array($method, $allowed_methods)) return ['status' => 'error', 'message' => 'Invalid payment method selected.'];
        if ($invoiceId <= 0) return ['status' => 'error', 'message' => 'Invalid invoice ID'];
        if ($amount <= 0 || $amount > 10000000) return ['status' => 'error', 'message' => 'Payment amount must be valid (0 - 10M)'];

        $this->conn->begin_transaction();
        try {
            $inv_stmt = $this->conn->prepare("SELECT i.total_amount, i.paid_amount, i.title, i.student_id, s.name as student_name, COALESCE(u.email, s.email) as student_email
                                        FROM fee_invoices i
                                        JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                                        LEFT JOIN users u ON (s.username = u.username OR s.roll_no = u.username)
                                        WHERE i.id = ? AND i.institution_id = ? FOR UPDATE");
            $inv_stmt->bind_param("ii", $invoiceId, $this->institutionId);
            $inv_stmt->execute();
            $inv_result = $inv_stmt->get_result();

            if ($inv_result->num_rows === 0) {
                $inv_stmt->close();
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Invoice not found or access denied'];
            }

            $invoice = $inv_result->fetch_assoc();
            $inv_stmt->close();

            $outstanding = round((float)$invoice['total_amount'] - (float)$invoice['paid_amount'], 2);
            if ($amount > $outstanding) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Payment amount exceeds outstanding balance'];
            }

            $new_paid = (float)$invoice['paid_amount'] + $amount;
            $new_status = ($new_paid >= $invoice['total_amount']) ? 'paid' : (($new_paid > 0) ? 'partial' : 'unpaid');

            $upd_stmt = $this->conn->prepare("UPDATE fee_invoices SET paid_amount = ?, status = ? WHERE id = ? AND institution_id = ?");
            $upd_stmt->bind_param("dsii", $new_paid, $new_status, $invoiceId, $this->institutionId);
            $upd_stmt->execute();
            $upd_stmt->close();

            // Waterfall-allocate payment across fee_invoice_items (sort_order ASC, id ASC).
            // Skipped gracefully when the invoice has no item rows (manual/legacy invoices).
            $itm_sel = $this->conn->prepare(
                "SELECT id, amount, discount_amount, paid_amount
                 FROM fee_invoice_items
                 WHERE invoice_id = ? AND institution_id = ?
                 ORDER BY sort_order ASC, id ASC
                 FOR UPDATE"
            );
            $itm_sel->bind_param("ii", $invoiceId, $this->institutionId);
            $itm_sel->execute();
            $inv_items = $itm_sel->get_result()->fetch_all(MYSQLI_ASSOC);
            $itm_sel->close();
            if (!empty($inv_items)) {
                $itm_remaining = $amount;
                $itm_upd = $this->conn->prepare(
                    "UPDATE fee_invoice_items SET paid_amount = ? WHERE id = ? AND institution_id = ?"
                );
                foreach ($inv_items as $itm) {
                    if ($itm_remaining <= 0) break;
                    $item_balance = round(
                        (float)$itm['amount'] - (float)$itm['discount_amount'] - (float)$itm['paid_amount'],
                        2
                    );
                    if ($item_balance <= 0) continue;
                    $apply = min($itm_remaining, $item_balance);
                    $new_itm_paid = round((float)$itm['paid_amount'] + $apply, 2);
                    $itm_upd->bind_param("dii", $new_itm_paid, $itm['id'], $this->institutionId);
                    $itm_upd->execute();
                    $itm_remaining = round($itm_remaining - $apply, 2);
                }
                $itm_upd->close();
            }

            $actualPaymentDate = (!empty($paymentDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $paymentDate)) ? $paymentDate : date('Y-m-d');
            $pay_stmt = $this->conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, payment_date, recorded_by, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'captured')");
            $pay_stmt->bind_param("iiiidssi", $this->institutionId, $this->activeSessionId, $invoiceId, $invoice['student_id'], $amount, $method, $actualPaymentDate, $userId);
            $pay_stmt->execute();
            $paymentId = (int)$this->conn->insert_id;
            $pay_stmt->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "FEE_PAYMENT_RECORD", "Recorded payment of $amount for invoice #$invoiceId (Student: " . $invoice['student_name'] . ")");
            $this->conn->commit();

            // Automated Daybook accounting hook (fails gracefully if Chart of Accounts is not configured)
            $accountingResult = null;
            try {
                require_once __DIR__ . '/DaybookService.php';
                $daybookService = new DaybookService($this->conn, $this->institutionId);
                $accountingResult = $daybookService->postFeeCollectionVoucher($paymentId, $userId);
            } catch (Throwable $e) {
                error_log("Fee payment accounting hook exception: " . $e->getMessage());
                $accountingResult = ['success' => false, 'message' => $e->getMessage()];
            }

            try {
                if (!empty($invoice['student_email'])) {
                    EmailService::sendPaymentConfirmation($invoice['student_email'], $invoice['student_name'], $invoice['title'], $amount, $new_status, $invoiceId, $institution['institution_name'] ?? 'Your Institution');
                }
            } catch (Throwable $e) {
                error_log("Payment confirmation alert failed: " . $e->getMessage());
            }

            $voucherNotice = '';
            if (!empty($accountingResult['voucher_no'])) {
                $voucherNotice = " (Voucher: {$accountingResult['voucher_no']})";
            } elseif (!empty($accountingResult['setup_missing'])) {
                $voucherNotice = " (Note: Accounting voucher not posted - {$accountingResult['message']})";
            }

            return [
                'status'     => 'success',
                'message'    => 'Payment recorded successfully' . $voucherNotice,
                'payment_id' => $paymentId,
                'accounting' => $accountingResult
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Error recording payment: ' . $e->getMessage()];
        }
    }

    /**
     * Void Payment
     */
    public function voidPayment(int $paymentId, string $userEmail): array {
        $this->conn->begin_transaction();
        try {
            $p_stmt = $this->conn->prepare("SELECT amount, invoice_id, institution_id, status FROM fee_payments WHERE id = ? AND institution_id = ? FOR UPDATE");
            $p_stmt->bind_param("ii", $paymentId, $this->institutionId);
            $p_stmt->execute();
            $payment_res = $p_stmt->get_result();
            $payment = $payment_res->fetch_assoc();
            $p_stmt->close();

            if (!$payment) throw new Exception("Payment not found or access denied.");
            if ($payment['status'] === 'voided') throw new Exception("This payment is already voided.");

            $amount = (float)$payment['amount'];
            $invoice_id = $payment['invoice_id'];

            $i_stmt = $this->conn->prepare("SELECT total_amount, paid_amount FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
            $i_stmt->bind_param("ii", $invoice_id, $this->institutionId);
            $i_stmt->execute();
            $invoice = $i_stmt->get_result()->fetch_assoc();
            $i_stmt->close();

            if (!$invoice) throw new Exception("Associated invoice not found.");

            $new_paid = max(0, (float)$invoice['paid_amount'] - $amount);
            $new_status = ($new_paid >= $invoice['total_amount']) ? 'paid' : (($new_paid > 0) ? 'partial' : 'unpaid');

            $upd_i = $this->conn->prepare("UPDATE fee_invoices SET paid_amount = ?, status = ? WHERE id = ? AND institution_id = ?");
            $upd_i->bind_param("dsii", $new_paid, $new_status, $invoice_id, $this->institutionId);
            $upd_i->execute();
            $upd_i->close();

            // Reverse waterfall: reduce item paid_amounts in reverse sort_order/id order.
            // Mirrors the forward allocation; skipped when invoice has no item rows.
            $r_sel = $this->conn->prepare(
                "SELECT id, paid_amount
                 FROM fee_invoice_items
                 WHERE invoice_id = ? AND institution_id = ?
                 ORDER BY sort_order DESC, id DESC
                 FOR UPDATE"
            );
            $r_sel->bind_param("ii", $invoice_id, $this->institutionId);
            $r_sel->execute();
            $r_items = $r_sel->get_result()->fetch_all(MYSQLI_ASSOC);
            $r_sel->close();
            if (!empty($r_items)) {
                $r_remaining = $amount;
                $r_upd = $this->conn->prepare(
                    "UPDATE fee_invoice_items SET paid_amount = ? WHERE id = ? AND institution_id = ?"
                );
                foreach ($r_items as $itm) {
                    if ($r_remaining <= 0) break;
                    $reduce = min($r_remaining, (float)$itm['paid_amount']);
                    if ($reduce <= 0) continue;
                    $new_itm_paid = round((float)$itm['paid_amount'] - $reduce, 2);
                    $r_upd->bind_param("dii", $new_itm_paid, $itm['id'], $this->institutionId);
                    $r_upd->execute();
                    $r_remaining = round($r_remaining - $reduce, 2);
                }
                $r_upd->close();
            }

            $upd_p = $this->conn->prepare("UPDATE fee_payments SET status = 'voided' WHERE id = ? AND institution_id = ? AND status = 'captured'");
            $upd_p->bind_param("ii", $paymentId, $this->institutionId);
            $upd_p->execute();
            $upd_p->close();

            $get_meta = $this->conn->prepare("SELECT s.name FROM fee_invoices i JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id WHERE i.id = ? AND i.institution_id = ?");
            $get_meta->bind_param("ii", $invoice_id, $this->institutionId);
            $get_meta->execute();
            $inv_meta = $get_meta->get_result()->fetch_assoc();
            $get_meta->close();
            $s_name = $inv_meta['name'] ?? 'Unknown Student';

            logAdminAction($this->conn, $this->institutionId, $userEmail, "FEE_PAYMENT_VOID", "Voided payment ID $paymentId of amount $amount for invoice #$invoice_id (Student: $s_name)");

            // Automated Daybook hook: reverse/void associated accounting voucher if one was posted
            $daybookNotice = '';
            try {
                require_once __DIR__ . '/DaybookService.php';
                $daybookService = new DaybookService($this->conn, $this->institutionId);
                $daybookRes = $daybookService->voidFeePaymentVoucher($paymentId, "Voided by {$userEmail}");
                if (!empty($daybookRes['voucher_no']) && ($daybookRes['action'] ?? '') === 'voided') {
                    $daybookNotice = " (Voucher {$daybookRes['voucher_no']} voided)";
                }
            } catch (Throwable $e) {
                error_log("Error voiding accounting voucher for payment #{$paymentId}: " . $e->getMessage());
            }

            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Payment voided and balance adjusted successfully.' . $daybookNotice];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Get Student Financial Ledger
     */
    public function getStudentLedger(int $studentId): array {
        $s_stmt = $this->conn->prepare("SELECT name, class_name, roll_no, section FROM students WHERE id = ? AND institution_id = ?");
        $s_stmt->bind_param("ii", $studentId, $this->institutionId);
        $s_stmt->execute();
        $student = $s_stmt->get_result()->fetch_assoc();
        $s_stmt->close();
        if (!$student) return ['status' => 'error', 'message' => 'Student not found'];

        $i_stmt = $this->conn->prepare("SELECT id, title, total_amount, paid_amount, discount_amount, discount_reason, due_date, status, created_at
                                  FROM fee_invoices
                                  WHERE student_id = ? AND institution_id = ?
                                  ORDER BY created_at DESC");
        $i_stmt->bind_param("ii", $studentId, $this->institutionId);
        $i_stmt->execute();
        $invoices = [];
        $total_billed = 0;
        $total_paid = 0;
        $total_discount = 0;

        $res = $i_stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $invoices[] = $row;
            $total_billed += $row['total_amount'];
            $total_paid += $row['paid_amount'];
            $total_discount += ($row['discount_amount'] ?? 0);
        }
        $i_stmt->close();

        $p_stmt = $this->conn->prepare("SELECT p.*, i.title as invoice_title
                                  FROM fee_payments p
                                  JOIN fee_invoices i ON p.invoice_id = i.id
                                  WHERE p.student_id = ? AND p.institution_id = ? AND p.status = 'captured'
                                  ORDER BY p.payment_date DESC");
        $p_stmt->bind_param("ii", $studentId, $this->institutionId);
        $p_stmt->execute();
        $payments = [];
        $res_p = $p_stmt->get_result();
        while ($p = $res_p->fetch_assoc()) $payments[] = $p;
        $p_stmt->close();

        return [
            'status' => 'success',
            'student' => $student,
            'summary' => [
                'total_billed' => $total_billed,
                'total_paid' => $total_paid,
                'total_discount' => $total_discount,
                'balance' => $total_billed - $total_paid
            ],
            'history' => $invoices,
            'payments' => $payments
        ];
    }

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
        $exp_q = "SELECT e.*, u.name as added_by_name FROM expenses e LEFT JOIN users u ON e.added_by = u.id WHERE e.institution_id = ? AND (e.session_id = ? OR ? = -1) ORDER BY e.expense_date DESC, e.id DESC";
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
            LEFT JOIN users u ON e.added_by = u.id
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
            LEFT JOIN users u ON e.added_by = u.id
            LEFT JOIN expense_vendors v ON e.vendor_id = v.id
            LEFT JOIN accounting_vouchers av ON e.voucher_id = av.id
            LEFT JOIN accounting_voucher_types vt ON av.voucher_type_id = vt.id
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
            $get_staff = $this->conn->prepare("SELECT u.name, p.month, p.year FROM staff_payroll p JOIN users u ON p.user_id = u.id WHERE p.id = ? AND p.institution_id = ?");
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
     * Search Students for Quick Invoice
     */
    public function searchStudents(string $query): array {
        $q = trim($query);
        if (strlen($q) < 1) return [];

        $stmt = $this->conn->prepare("SELECT s.id, s.name, s.class_name, s.roll_no as roll_number, t.name as tech_name
                                FROM students s
                                LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (
                                    SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
                                )
                                WHERE s.institution_id = ? AND (s.session_id = ? OR ? = -1) AND s.status = 'active'
                                AND (s.name LIKE ? OR s.roll_no LIKE ?) LIMIT 15");
        $search = "%$q%";
        $stmt->bind_param("iiiss", $this->institutionId, $this->activeSessionId, $this->activeSessionId, $search, $search);
        $stmt->execute();
        $res = $stmt->get_result();
        $results = [];
        while ($row = $res->fetch_assoc()) $results[] = $row;
        $stmt->close();
        return $results;
    }

    /**
     * Find Invoice by Reference (Voucher ID or Consumer #)
     */
    public function findInvoiceByRef(string $ref): array {
        $searchId = intval(str_replace('#', '', $ref));
        $stmt = $this->conn->prepare("SELECT i.id, i.student_id, i.title, i.due_date, i.total_amount, i.paid_amount, i.status, i.consumer_number, s.name as student_name, s.class_name, s.roll_no
                FROM fee_invoices i
                JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                WHERE i.institution_id = ? AND (i.id = ? OR i.consumer_number = ?)");
        $stmt->bind_param("iis", $this->institutionId, $searchId, $ref);
        $stmt->execute();
        $inv = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($inv) {
            if ($inv['status'] === 'paid') {
                 return ['status' => 'error', 'message' => 'Voucher #' . $inv['id'] . ' is already fully paid'];
            }
            return ['status' => 'success', 'invoice' => $inv];
        }
        return ['status' => 'error', 'message' => 'Voucher not found. Please check the ID and try again.'];
    }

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
        $class_list = [];
        $c_stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND class_name IS NOT NULL AND class_name != '' ORDER BY class_name ASC");
        if ($c_stmt) {
            $c_stmt->bind_param("i", $this->institutionId);
            $c_stmt->execute();
            $c_res = $c_stmt->get_result();
            while ($row = $c_res->fetch_assoc()) $class_list[] = $row['class_name'];
            $c_stmt->close();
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
            $m_str = date('M Y', strtotime("-$i months"));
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
    public static function getPaymentReport($connOrInst, $instOrStart = '', $sessionOrEnd = '', string $filter_preset = 'this_month', string $custom_start = '', string $custom_end = '', ?DateTimeZone $inst_tz = null, ?string $boardLabel = null): array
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
        $today = date('Y-m-d');
        if ($filter_preset === 'today') {
            $startDate = $today;
            $endDate = $today;
        } elseif ($filter_preset === 'this_week') {
            $startDate = date('Y-m-d', strtotime('monday this week'));
            $endDate = date('Y-m-d', strtotime('sunday this week'));
        } elseif ($filter_preset === 'this_year') {
            $startDate = date('Y-01-01');
            $endDate = date('Y-12-31');
        } elseif ($filter_preset === 'custom' && !empty($custom_start) && !empty($custom_end)) {
            $startDate = $custom_start;
            $endDate = $custom_end;
        } else {
            $startDate = date('Y-m-01');
            $endDate = date('Y-m-t');
        }

        $result = [
            'summary' => [
                'total_billed'      => 0.0,
                'total_collected'   => 0.0,
                'total_discount'    => 0.0,
                'total_pending'     => 0.0,
                'total_outstanding' => 0.0,
                'collection_rate'   => 0.0,
            ],
            'total_billed'      => 0.0,
            'total_collected'   => 0.0,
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
            'display_range'     => date('M d, Y', strtotime($startDate)) . ' – ' . date('M d, Y', strtotime($endDate)),
            'session_id'        => $active_session_id,
            'board_label'       => $resolvedBoardLabel,
        ];

        if (!$startDate || !$endDate || !$conn) {
            return $result;
        }

        // 1. Total collected payments (strictly filtered by payment date in period)
        $collSql = "
            SELECT SUM(amount) AS total_amount
            FROM fee_payments
            WHERE institution_id = ?
              AND status = 'captured'
              AND COALESCE(payment_date, DATE(created_at)) BETWEEN ? AND ?
        ";
        $collParams = [$institutionId, $startDate, $endDate];
        $collTypes = "iss";
        if ($active_session_id !== null) {
            $collSql .= " AND session_id = ?";
            $collParams[] = $active_session_id;
            $collTypes .= "i";
        }
        $stmt = $conn->prepare($collSql);
        if ($stmt) {
            $stmt->bind_param($collTypes, ...$collParams);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $collected = (float)($row['total_amount'] ?? 0);
            $result['total_collected'] = $collected;
            $result['summary']['total_collected'] = $collected;
            $stmt->close();
        }

        // 2. Total billed in period (invoices created in period)
        $billedSql = "
            SELECT SUM(total_amount) AS total_billed
            FROM fee_invoices
            WHERE institution_id = ?
              AND DATE(created_at) BETWEEN ? AND ?
        ";
        $billedParams = [$institutionId, $startDate, $endDate];
        $billedTypes = "iss";
        if ($active_session_id !== null) {
            $billedSql .= " AND session_id = ?";
            $billedParams[] = $active_session_id;
            $billedTypes .= "i";
        }
        $stmt = $conn->prepare($billedSql);
        if ($stmt) {
            $stmt->bind_param($billedTypes, ...$billedParams);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $billed = (float)($row['total_billed'] ?? 0);
            $result['total_billed'] = $billed;
            $result['summary']['total_billed'] = $billed;
            $stmt->close();
        }

        // 3. Total discounts granted in period
        $discSql = "
            SELECT SUM(discount_amount) AS total_disc
            FROM fee_invoices
            WHERE institution_id = ?
              AND DATE(created_at) BETWEEN ? AND ?
        ";
        $discParams = [$institutionId, $startDate, $endDate];
        $discTypes = "iss";
        if ($active_session_id !== null) {
            $discSql .= " AND session_id = ?";
            $discParams[] = $active_session_id;
            $discTypes .= "i";
        }
        $stmt = $conn->prepare($discSql);
        if ($stmt) {
            $stmt->bind_param($discTypes, ...$discParams);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $discount = (float)($row['total_disc'] ?? 0);
            $result['total_discount'] = $discount;
            $result['summary']['total_discount'] = $discount;
            $stmt->close();
        }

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
        if ($stmt) {
            $stmt->bind_param($outTypes, ...$outParams);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $pending = (float)($row['total_pending'] ?? 0);
            $result['total_pending'] = $pending;
            $result['total_outstanding'] = $pending;
            $result['summary']['total_pending'] = $pending;
            $result['summary']['total_outstanding'] = $pending;
            $stmt->close();
        }

        // 5. Collection Rate % calculation (Collected vs Net Billed)
        $netBilled = max(0.0, $result['total_billed'] - $result['total_discount']);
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
            FROM fee_payments
            WHERE institution_id = ?
              AND status = 'captured'
              AND COALESCE(payment_date, DATE(created_at)) BETWEEN ? AND ?
        ";
        $pmParams = [$institutionId, $startDate, $endDate];
        $pmTypes = "iss";
        if ($active_session_id !== null) {
            $payMethodSql .= " AND session_id = ?";
            $pmParams[] = $active_session_id;
            $pmTypes .= "i";
        }
        $payMethodSql .= " GROUP BY method ORDER BY total_amount DESC";
        $stmt = $conn->prepare($payMethodSql);
        if ($stmt) {
            $stmt->bind_param($pmTypes, ...$pmParams);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $mTotal = (float)($row['total_amount'] ?? 0);
                $pct = $result['total_collected'] > 0 ? round(($mTotal / $result['total_collected']) * 100, 1) : 0.0;
                $row['percentage'] = $pct;
                $row['total'] = $mTotal;
                $row['total_amount'] = $mTotal;
                $row['count'] = (int)($row['transaction_count'] ?? 0);
                $row['transaction_count'] = (int)($row['transaction_count'] ?? 0);
                $row['label'] = ucwords(str_replace('_', ' ', $row['method']));
                $result['payment_methods'][] = $row;
            }
            $stmt->close();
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
                it.amount AS item_amount
            FROM fee_invoices i
            LEFT JOIN fee_invoice_items it ON i.id = it.invoice_id AND it.institution_id = i.institution_id
            WHERE i.institution_id = ?
              AND DATE(i.created_at) BETWEEN ? AND ?
        ";
        $itemsParams = [$institutionId, $startDate, $endDate];
        $itemsTypes = "iss";
        if ($active_session_id !== null) {
            $itemsSql .= " AND i.session_id = ?";
            $itemsParams[] = $active_session_id;
            $itemsTypes .= "i";
        }
        $itemsSql .= " ORDER BY i.id ASC, it.sort_order ASC, it.id ASC";

        $stmt = $conn->prepare($itemsSql);
        if ($stmt) {
            $stmt->bind_param($itemsTypes, ...$itemsParams);
            $stmt->execute();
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
                        'item_id'       => (int)$r['item_id'],
                        'title'         => $r['fee_head_title'],
                        'category_type' => $r['item_category_type'],
                        'amount'        => (float)$r['item_amount']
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

                    $discAllocated = 0.0;
                    $paidAllocated = 0.0;

                    foreach ($items as $idx => $itm) {
                        $isLast = ($idx === $itemCount - 1);
                        $itemBilled = (float)$itm['amount'];
                        $ratio = $sumBasis > 0.001 ? ($itemBilled / $sumBasis) : (1.0 / $itemCount);

                        $itemDisc = $isLast ? round(max(0.0, $invDisc - $discAllocated), 2) : round($ratio * $invDisc, 2);
                        $discAllocated += $itemDisc;

                        $itemPaid = $isLast ? round(max(0.0, $invPaid - $paidAllocated), 2) : round($ratio * $invPaid, 2);
                        $paidAllocated += $itemPaid;

                        $itemNet = round(max(0.0, $itemBilled - $itemDisc), 2);
                        $itemBalance = round(max(0.0, $itemNet - $itemPaid), 2);

                        $headTitle = trim($itm['title']);
                        if (empty($headTitle)) $headTitle = 'General Fee';
                        $catType = !empty($itm['category_type']) ? $itm['category_type'] : self::classifyFeeCategory($headTitle);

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
                    $catType = self::classifyFeeCategory($headTitle);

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
                $meta = self::getCategoryMeta($catType, $resolvedBoardLabel);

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
                i.title         AS invoice_title,
                i.consumer_number,
                s.name          AS student_name,
                s.roll_no,
                s.class_name,
                sess.name       AS session_name
            FROM fee_payments p
            JOIN  fee_invoices     i    ON p.invoice_id  = i.id AND i.institution_id = p.institution_id
            JOIN  students         s    ON i.student_id  = s.id AND s.institution_id = p.institution_id
            LEFT JOIN academic_sessions sess ON p.session_id = sess.id AND sess.institution_id = p.institution_id
            WHERE p.institution_id = ?
              AND p.status = 'captured'
              AND COALESCE(p.payment_date, DATE(p.created_at)) BETWEEN ? AND ?
        ";
        $plParams = [$institutionId, $startDate, $endDate];
        $plTypes = "iss";
        if ($active_session_id !== null) {
            $payListSql .= " AND p.session_id = ?";
            $plParams[] = $active_session_id;
            $plTypes .= "i";
        }
        $payListSql .= " ORDER BY COALESCE(p.payment_date, DATE(p.created_at)) DESC, p.id DESC";
        $stmt = $conn->prepare($payListSql);
        if ($stmt) {
            $stmt->bind_param($plTypes, ...$plParams);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $row['amount'] = (float)$row['amount'];
                $result['payments'][] = $row;
            }
            $stmt->close();
        }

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
        $defSql .= " ORDER BY balance DESC, days_overdue DESC LIMIT 500";
        $stmt = $conn->prepare($defSql);
        if ($stmt) {
            $stmt->bind_param($defTypes, ...$defParams);
            $stmt->execute();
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
        }

        // 10. Bank Reconciliation & Bank Scroll Reporting (Phase 2)
        $bankRecon = [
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
        ];

        $bankSql = "
            SELECT
                r.id,
                r.batch_id,
                r.row_number,
                r.reference_no,
                r.paid_amount,
                COALESCE(r.paid_date, b.statement_date) AS statement_date,
                r.match_status,
                r.exception_reason,
                r.matched_invoice_id,
                r.posted_payment_id,
                r.created_at AS row_created_at,
                r.updated_at AS row_updated_at,
                b.original_filename,
                b.bank_name,
                b.status AS batch_status,
                b.created_at AS batch_created_at,
                i.title AS invoice_title,
                i.consumer_number AS invoice_consumer_number,
                i.total_amount AS invoice_total,
                i.status AS invoice_status,
                s.id AS student_id,
                s.name AS student_name,
                s.roll_no AS student_roll_no,
                s.class_name AS student_class,
                p.id AS payment_id,
                p.amount AS payment_amount,
                p.transaction_ref AS payment_ref,
                p.created_at AS payment_created_at
            FROM fee_bank_scroll_rows r
            JOIN fee_bank_scroll_batches b ON r.batch_id = b.id AND b.institution_id = r.institution_id
            LEFT JOIN fee_invoices i ON r.matched_invoice_id = i.id AND i.institution_id = r.institution_id
            LEFT JOIN students s ON i.student_id = s.id AND s.institution_id = r.institution_id
            LEFT JOIN fee_payments p ON r.posted_payment_id = p.id AND p.institution_id = r.institution_id AND p.status = 'captured' AND p.payment_method = 'bank_transfer'
            WHERE r.institution_id = ?
              AND COALESCE(r.paid_date, b.statement_date) BETWEEN ? AND ?
        ";
        $bankParams = [$institutionId, $startDate, $endDate];
        $bankTypes = "iss";
        if ($active_session_id !== null) {
            $bankSql .= " AND (i.id IS NULL OR i.session_id = ? OR i.session_id IS NULL)";
            $bankParams[] = $active_session_id;
            $bankTypes .= "i";
        }
        $bankSql .= " ORDER BY COALESCE(r.paid_date, b.statement_date) DESC, r.id DESC";

        $stmt = $conn->prepare($bankSql);
        if ($stmt) {
            $stmt->bind_param($bankTypes, ...$bankParams);
            $stmt->execute();
            $res = $stmt->get_result();
            $batchIds = [];
            while ($row = $res->fetch_assoc()) {
                $bankAmount = (float)$row['paid_amount'];
                $isPosted = ($row['match_status'] === 'posted' && !empty($row['payment_id']));
                $postedAmount = $isPosted ? (float)$row['payment_amount'] : 0.0;

                $row['paid_amount'] = $bankAmount;
                $row['bank_amount'] = $bankAmount;
                $row['posted_amount'] = $postedAmount;
                $row['is_posted'] = $isPosted;
                $row['posting_status'] = $isPosted ? 'posted' : (in_array($row['match_status'], ['matched', 'partial'], true) ? 'pending_post' : 'exception');

                $bankRecon['total_bank_amount'] += $bankAmount;
                $bankRecon['total_posted_amount'] += $postedAmount;

                if ($row['match_status'] === 'matched') {
                    $bankRecon['matched_rows']++;
                }
                if ($isPosted) {
                    $bankRecon['posted_rows']++;
                }
                if ($row['match_status'] === 'partial') {
                    $bankRecon['partial_rows']++;
                }
                if ($row['match_status'] === 'duplicate') {
                    $bankRecon['duplicate_rows']++;
                }
                if ($row['match_status'] === 'unmatched') {
                    $bankRecon['unmatched_rows']++;
                }
                if ($row['match_status'] === 'invalid') {
                    $bankRecon['invalid_rows']++;
                }
                if (in_array($row['match_status'], ['unmatched', 'duplicate', 'invalid'], true)) {
                    $bankRecon['exception_rows']++;
                }

                $batchIds[$row['batch_id']] = true;
                $bankRecon['rows'][] = $row;
            }
            $stmt->close();

            $bankRecon['total_rows'] = count($bankRecon['rows']);
            $bankRecon['total_batches'] = count($batchIds);

            // If no rows with matching statement dates, count batches uploaded with statement_date in period
            if ($bankRecon['total_batches'] === 0) {
                $bStmt = $conn->prepare("SELECT COUNT(*) FROM fee_bank_scroll_batches WHERE institution_id = ? AND statement_date BETWEEN ? AND ?");
                if ($bStmt) {
                    $bStmt->bind_param('iss', $institutionId, $startDate, $endDate);
                    $bStmt->execute();
                    $bankRecon['total_batches'] = (int)$bStmt->get_result()->fetch_row()[0];
                    $bStmt->close();
                }
            }
            $bankRecon['difference_amount'] = round($bankRecon['total_bank_amount'] - $bankRecon['total_posted_amount'], 2);
        }

        $result['bank_reconciliation'] = $bankRecon;

        // 11. General Ledger & Daybook Analytics (Phase 5)
        require_once __DIR__ . '/DaybookService.php';
        $daybookService = new DaybookService($conn, $institutionId);
        $daybookService->ensureDefaultVoucherTypes();

        $trialBalance = $daybookService->getTrialBalance($startDate, $endDate);
        $cashBook = $daybookService->getCashBook($startDate, $endDate);
        $bankBook = $daybookService->getBankBook($startDate, $endDate);
        $voucherSummary = $daybookService->getVoucherSummary($startDate, $endDate);
        $feeRecon = $daybookService->getFeeCollectionReconciliation($startDate, $endDate, $active_session_id);
        $receivableAging = self::getReceivableAgingReport($conn, $institutionId, $active_session_id);

        $result['ledger_analytics'] = [
            'trial_balance'      => $trialBalance,
            'cash_book'          => $cashBook,
            'bank_book'          => $bankBook,
            'voucher_summary'    => $voucherSummary,
            'fee_reconciliation' => $feeRecon,
            'receivable_aging'   => $receivableAging,
        ];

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
     * Assemble Bank Challan Print Data with Just-in-Time Late Fee Calculation
     */
    public function getPrintChallanData(string $token, ?int $studentId, bool $isStudentRole, array $institution = []): ?array {
        $token = trim($token);
        if (empty($token) || strlen($token) < 32) {
            return null;
        }

        if ($isStudentRole) {
            $sql = "SELECT
                    i.id as invoice_id, i.student_id, i.title, i.total_amount, i.due_date,
                    i.created_at as issue_date, i.consumer_number, i.challan_sequence_no, i.late_fee_applied,
                    s.name as student_name, s.father_name, s.roll_no, s.class_name,
                    inst.institution_name as inst_name, inst.logo_path, inst.voucher_logo_url,
                    inst.bank_name, inst.account_title, inst.account_number, inst.challan_instructions,
                    inst.challan_copy_labels, inst.challan_line_padding, inst.challan_serial_pattern, inst.challan_sequence_scope
                FROM fee_invoices i
                LEFT JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                LEFT JOIN institutions inst ON i.institution_id = inst.id
                WHERE i.token = ? AND i.student_id = ? AND i.institution_id = ?";
            $stmt = $this->conn->prepare($sql);
            $sid = $studentId ?? 0;
            $stmt->bind_param("sii", $token, $sid, $this->institutionId);
        } else {
            $sql = "SELECT
                    i.id as invoice_id, i.student_id, i.title, i.total_amount, i.due_date,
                    i.created_at as issue_date, i.consumer_number, i.challan_sequence_no, i.late_fee_applied,
                    s.name as student_name, s.father_name, s.roll_no, s.class_name,
                    inst.institution_name as inst_name, inst.logo_path, inst.voucher_logo_url,
                    inst.bank_name, inst.account_title, inst.account_number, inst.challan_instructions,
                    inst.challan_copy_labels, inst.challan_line_padding, inst.challan_serial_pattern, inst.challan_sequence_scope
                FROM fee_invoices i
                LEFT JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                LEFT JOIN institutions inst ON i.institution_id = inst.id
                WHERE i.token = ? AND i.institution_id = ?";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("si", $token, $this->institutionId);
        }

        if (!$stmt) return null;
        $stmt->execute();
        $data = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$data) return null;

        // Auto-Penalty Engine: Just-in-Time Late Fee Application
        if (($data['late_fee_applied'] ?? 0) == 0) {
            $policy_stmt = $this->conn->prepare("SELECT late_fee_type, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
            if ($policy_stmt) {
                $policy_stmt->bind_param("i", $this->institutionId);
                $policy_stmt->execute();
                $policy = $policy_stmt->get_result()->fetch_assoc();
                $policy_stmt->close();

                if ($policy && floatval($policy['late_fee_value'] ?? 0) > 0) {
                    $grace = intval($policy['late_fee_grace_days'] ?? 0);
                    $due_dt = new DateTime($data['due_date']);
                    $today = new DateTime('now', $this->instTz);

                    $threshold = clone $due_dt;
                    if ($grace > 0) $threshold->modify("+$grace days");

                    if ($today->format('Y-m-d') > $threshold->format('Y-m-d')) {
                        $fee_rate = floatval($policy['late_fee_value']);
                        $fee_amt = ($policy['late_fee_type'] === 'fixed') ? $fee_rate : ($data['total_amount'] * ($fee_rate / 100));
                        $fee_amt = round($fee_amt, 2);

                        $upd = $this->conn->prepare("UPDATE fee_invoices SET total_amount = total_amount + ?, late_fee_applied = 1, late_fee_amount = ?, title = CONCAT(title, ' + Late Fee') WHERE id = ? AND institution_id = ? AND late_fee_applied = 0");
                        if ($upd) {
                            $upd->bind_param("ddii", $fee_amt, $fee_amt, $data['invoice_id'], $this->institutionId);
                            if ($upd->execute() && $upd->affected_rows > 0) {
                                $data['total_amount'] += $fee_amt;
                                $data['title'] .= ' + Late Fee';
                            }
                            $upd->close();
                        }
                    }
                }
            }
        }

        // Sanitize consumer number
        if (!empty($data['consumer_number']) && !preg_match('/^[A-Za-z0-9]+$/', $data['consumer_number'])) {
            $data['consumer_number'] = 'INVALID_FORMAT';
        }

        // Student IDOR verification
        if ($isStudentRole && $data['student_id'] != ($studentId ?? 0)) {
            return null;
        }

        $bank_name = !empty($data['bank_name']) ? $data['bank_name'] : "Any Scheduled Bank";
        $acc_title = !empty($data['account_title']) ? $data['account_title'] : $data['inst_name'];
        $acc_num   = !empty($data['account_number']) ? $data['account_number'] : "-------------------";
        $logo_src  = !empty($data['voucher_logo_url']) ? $data['voucher_logo_url'] : $data['logo_path'];
        $logo_src  = !empty($logo_src) ? $logo_src : '';

        if (!empty($logo_src) && strpos($logo_src, 'http') === false) {
            $app_root_url = rtrim(getAppBaseUrl(), '/');
            $logo_src = rtrim($app_root_url, '/') . '/' . ltrim($logo_src, '/');
        }

        $serialPattern = trim($data['challan_serial_pattern'] ?? '');
        if (!empty($serialPattern)) {
            $issueDt = !empty($data['issue_date']) ? new DateTime($data['issue_date']) : new DateTime('now', $this->instTz);
            $seqVal = !empty($data['challan_sequence_no']) ? (int)$data['challan_sequence_no'] : (int)$data['invoice_id'];
            $replacements = [
                '{YEAR_4}'          => $issueDt->format('Y'),
                '{YEAR_2}'          => $issueDt->format('y'),
                '{MONTH}'           => $issueDt->format('m'),
                '{INVOICE_ID}'      => (string)$data['invoice_id'],
                '{STUDENT_ID}'      => (string)$data['student_id'],
                '{CONSUMER_NUMBER}' => (string)($data['consumer_number'] ?? ''),
                '{SEQ}'             => (string)$seqVal,
                '{SEQ_PAD4}'        => str_pad((string)$seqVal, 4, '0', STR_PAD_LEFT),
                '{SEQ_PAD6}'        => str_pad((string)$seqVal, 6, '0', STR_PAD_LEFT),
            ];
            $voucher_no = str_replace(array_keys($replacements), array_values($replacements), $serialPattern);
        } else {
            $voucher_no = date('ymd', strtotime($data['issue_date'])) . str_pad($data['invoice_id'], 6, '0', STR_PAD_LEFT);
        }
        $data['voucher_no'] = $voucher_no;

        $currency_name = defined('INST_CURRENCY_NAME') ? INST_CURRENCY_NAME : 'PKR';
        $amount_in_words = self::numberToWords((float)$data['total_amount'], $currency_name);
        $copies = self::parseChallanCopies($data['challan_copy_labels'] ?? '');

        // Phase 4: Fetch itemized lines for challan layout
        $invItems = [];
        $itmStmt = $this->conn->prepare("SELECT fee_head_title, category_type, amount FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ? ORDER BY sort_order ASC, id ASC");
        if ($itmStmt) {
            $invId = (int)$data['invoice_id'];
            $itmStmt->bind_param("ii", $invId, $this->institutionId);
            $itmStmt->execute();
            $invItems = $itmStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $itmStmt->close();
        }

        return [
            'data' => $data,
            'bank_name' => $bank_name,
            'acc_title' => $acc_title,
            'acc_num' => $acc_num,
            'logo_src' => $logo_src,
            'amount_in_words' => $amount_in_words,
            'copies' => $copies,
            'items' => $invItems,
            'line_item_padding' => (int)($data['challan_line_padding'] ?? 1)
        ];
    }

    /**
     * Parse Challan Copies from newline-separated string
     */
    public static function parseChallanCopies(?string $raw): array {
        if (empty($raw)) {
            return ['Bank Copy', 'Office Copy', 'Student/Cust File Copy', 'Student/Customer Copy'];
        }
        $copies = array_filter(array_map('trim', explode("\n", str_replace("\r", "", $raw))));
        return !empty($copies) ? array_values($copies) : ['Bank Copy', 'Office Copy', 'Student/Cust File Copy', 'Student/Customer Copy'];
    }

    /**
     * Convert numeric amount to words (e.g. PKR Three Thousand Five Hundred Only)
     */
    public static function numberToWords(float $number, string $currencyName = 'PKR'): string {
        $integerPart = (int)$number;
        $fractionalPart = (int)round(($number - $integerPart) * 100);

        if ($integerPart === 0 && $fractionalPart === 0) {
            return $currencyName . " Zero Only";
        }

        $dictionary = [
            0 => 'Zero', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four',
            5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
            10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen',
            14 => 'Fourteen', 15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen',
            18 => 'Eighteen', 19 => 'Nineteen', 20 => 'Twenty', 30 => 'Thirty',
            40 => 'Forty', 50 => 'Fifty', 60 => 'Sixty', 70 => 'Seventy',
            80 => 'Eighty', 90 => 'Ninety', 100 => 'Hundred', 1000 => 'Thousand',
            1000000 => 'Million', 1000000000 => 'Billion', 1000000000000 => 'Trillion'
        ];

        $words = $integerPart > 0 ? self::convertSubNumberToWords($integerPart, $dictionary) : '';
        if ($fractionalPart > 0) {
            $paisaWords = self::convertSubNumberToWords($fractionalPart, $dictionary);
            if ($integerPart > 0) {
                return $currencyName . " " . $words . " and " . $paisaWords . " Paisa Only";
            } else {
                return $currencyName . " " . $paisaWords . " Paisa Only";
            }
        }
        return $currencyName . " " . $words . " Only";
    }

    private static function convertSubNumberToWords(int $number, array $dictionary): string {
        $hyphen = '-';
        $conjunction = ' and ';
        $separator = ', ';

        if ($number < 21) {
            return $dictionary[$number] ?? (string)$number;
        }
        if ($number < 100) {
            $tens = ((int)($number / 10)) * 10;
            $units = $number % 10;
            $str = $dictionary[$tens];
            if ($units) $str .= $hyphen . $dictionary[$units];
            return $str;
        }
        if ($number < 1000) {
            $hundreds = (int)($number / 100);
            $remainder = $number % 100;
            $str = $dictionary[$hundreds] . ' ' . $dictionary[100];
            if ($remainder) $str .= $conjunction . self::convertSubNumberToWords($remainder, $dictionary);
            return $str;
        }

        $baseUnit = (int)pow(1000, floor(log($number, 1000)));
        $numBaseUnits = (int)($number / $baseUnit);
        $remainder = $number % $baseUnit;
        $unitName = $dictionary[$baseUnit] ?? '';
        $str = self::convertSubNumberToWords($numBaseUnits, $dictionary) . ' ' . $unitName;
        if ($remainder) {
            $str .= ($remainder < 100 ? $conjunction : $separator) . self::convertSubNumberToWords($remainder, $dictionary);
        }
        return $str;
    }


    /**
     * Get complete dataset for Invoices management view (fee_invoices.php)
     */
    public function getInvoicesOverview(array $filters = [], int $page = 1, int $limit = 25): array {
        $inst_id = $this->institutionId;
        $active_sess_id = $this->activeSessionId;

        // 1. Fee Structures (for bulk generate & invoice modals)
        $structures = [];
        $struct_stmt = $this->conn->prepare("SELECT fs.*, d.name as dept_name, t.name as tech_name
                                       FROM fee_structures fs
                                       LEFT JOIN departments d ON fs.department_id = d.id AND d.institution_id = fs.institution_id
                                       LEFT JOIN technologies t ON fs.technology_id = t.id AND EXISTS (
                                           SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = fs.institution_id
                                       )
                                       WHERE fs.institution_id = ? ORDER BY fs.id DESC");
        $struct_stmt->bind_param("i", $inst_id);
        $struct_stmt->execute();
        $res = $struct_stmt->get_result();
        while ($r = $res->fetch_assoc()) $structures[] = $r;
        $struct_stmt->close();

        // 2. Fee Plans
        $fee_plans = [];
        $plans_stmt = $this->conn->prepare("SELECT id, name, plan_type FROM fee_plans WHERE institution_id = ? ORDER BY name ASC");
        $plans_stmt->bind_param("i", $inst_id);
        $plans_stmt->execute();
        $p_res = $plans_stmt->get_result();
        while ($r = $p_res->fetch_assoc()) $fee_plans[] = $r;
        $plans_stmt->close();

        // 3. Active Classes
        $class_list = [];
        $class_stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active' ORDER BY class_name ASC");
        $class_stmt->bind_param("i", $inst_id);
        $class_stmt->execute();
        $c_res = $class_stmt->get_result();
        while ($r = $c_res->fetch_assoc()) $class_list[] = $r['class_name'];
        $class_stmt->close();

        // 4. Academic Sessions
        $sessions = [];
        $sess_stmt = $this->conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        $sess_stmt->bind_param("i", $inst_id);
        $sess_stmt->execute();
        $s_res = $sess_stmt->get_result();
        while ($r = $s_res->fetch_assoc()) $sessions[] = $r;
        $sess_stmt->close();

        // 5. Departments & Programs
        $departments = [];
        $dept_stmt = $this->conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name ASC");
        $dept_stmt->bind_param("i", $inst_id);
        $dept_stmt->execute();
        $dept_res = $dept_stmt->get_result();
        while ($r = $dept_res->fetch_assoc()) {
            $r['programs'] = [];
            $departments[$r['id']] = $r;
        }
        $dept_stmt->close();

        $prog_stmt = $this->conn->prepare("SELECT id, dept_id, name FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = ?) ORDER BY name ASC");
        $prog_stmt->bind_param("i", $inst_id);
        $prog_stmt->execute();
        $prog_res = $prog_stmt->get_result();
        while ($r = $prog_res->fetch_assoc()) {
            if (isset($departments[$r['dept_id']])) {
                $departments[$r['dept_id']]['programs'][] = $r;
            }
        }
        $prog_stmt->close();

        // 6. Invoices Query with Multi-Criteria Filters & Pagination
        $q_inv = trim($filters['q_inv'] ?? '');
        $filter_dt = $filters['filter_dt'] ?? '';
        $dt_parts = explode('_', $filter_dt);
        $f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

        $page = max(1, $page);
        $limit = max(5, min(200, $limit));
        $offset = ($page - 1) * $limit;

        $f_sess = $filters['f_sess'] ?? '';
        $f_view_id = intval($filters['view_id'] ?? 0);

        $where_clauses = ["i.institution_id = ?"];
        $params = [$inst_id];
        $types = "i";

        if ($f_view_id > 0) {
            $where_clauses[] = "i.id = ?";
            $params[] = $f_view_id;
            $types .= "i";
        } else {
            if ($f_sess !== 'all') {
                $sess_to_filter = (!empty($f_sess)) ? intval($f_sess) : $active_sess_id;
                if ($sess_to_filter > 0) {
                    $where_clauses[] = "i.session_id = ?";
                    $params[] = $sess_to_filter;
                    $types .= "i";
                }
            }
        }

        if ($q_inv !== '') {
            $q_inv_escaped = str_replace(['%', '_'], ['\\%', '\\_'], $q_inv);
            $search_val = "%" . $q_inv_escaped . "%";
            $where_clauses[] = "(i.consumer_number LIKE ? OR s.name LIKE ? OR CAST(i.id AS CHAR) LIKE ? OR s.roll_no LIKE ?)";
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $types .= "ssss";
        }

        if ($f_tech) {
            $where_clauses[] = "s.technology_id = ?";
            $params[] = $f_tech;
            $types .= "i";
        } elseif ($f_dept) {
            $where_clauses[] = "t.dept_id = ?";
            $params[] = $f_dept;
            $types .= "i";
        }

        $f_status = $filters['f_status'] ?? 'all';
        if (!empty($f_status) && $f_status !== 'all') {
            if ($f_status === 'installments') {
                $where_clauses[] = "i.title LIKE ?";
                $params[] = "% (Inst %";
                $types .= "s";
            } else {
                $valid_statuses = ['paid', 'unpaid', 'partial', 'overdue'];
                if (in_array($f_status, $valid_statuses)) {
                    $where_clauses[] = "i.status = ?";
                    $params[] = $f_status;
                    $types .= "s";
                }
            }
        }

        $where_sql = " WHERE " . implode(" AND ", $where_clauses);

        // Count total - include tech joins only if filtering by tech or dept
        $count_joins = " JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id";
        if ($f_tech || $f_dept) {
            $count_joins .= " LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)";
        }
        $count_query = "SELECT COUNT(*) FROM fee_invoices i" . $count_joins . $where_sql;
        $count_stmt = $this->conn->prepare($count_query);
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_records = (int)($count_stmt->get_result()->fetch_row()[0] ?? 0);
        $total_pages = ceil($total_records / $limit);
        $count_stmt->close();

        // Invoices data
        $invoices = [];
        $query = "SELECT i.*, s.name as student_name, s.class_name, s.roll_no, s.section, t.name as tech_name, d.name as dept_name
                  FROM fee_invoices i
                  JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                  LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (
                      SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
                  )
                  LEFT JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
                  " . $where_sql . "
                  ORDER BY i.id DESC LIMIT ? OFFSET ?";

        $params_paginated = array_merge($params, [$limit, $offset]);
        $types_paginated = $types . "ii";
        $inv_stmt = $this->conn->prepare($query);
        $inv_stmt->bind_param($types_paginated, ...$params_paginated);
        $inv_stmt->execute();
        $res = $inv_stmt->get_result();
        while ($r = $res->fetch_assoc()) $invoices[] = $r;
        $inv_stmt->close();

        return [
            'invoices'          => $invoices,
            'total_records'     => $total_records,
            'total_pages'       => $total_pages,
            'page'              => $page,
            'limit'             => $limit,
            'offset'            => $offset,
            'structures'        => $structures,
            'fee_plans'         => $fee_plans,
            'class_list'        => $class_list,
            'sessions'          => $sessions,
            'departments'       => $departments,
            'active_session_id' => $active_sess_id,
            'q_inv'             => $q_inv,
            'f_sess'            => $f_sess,
            'f_status'          => $f_status,
            'filter_dt'         => $filter_dt
        ];
    }

    public function getBulkStudentCount(string $targetClass, ?int $deptId, ?int $techId): int {
        $query = "SELECT COUNT(*) as count FROM students s";
        if ($deptId) {
            $query .= " JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)";
        }
        $query .= " WHERE s.institution_id = ? AND (s.session_id = ? OR ? IS NULL) AND LOWER(s.status) = 'active'";
        $params = [$this->institutionId, $this->activeSessionId, $this->activeSessionId];
        $types = "iii";

        if ($targetClass !== 'All') {
            $query .= " AND TRIM(s.class_name) = TRIM(?)";
            $params[] = $targetClass;
            $types .= "s";
        }

        if ($techId) {
            $query .= " AND s.technology_id = ?";
            $params[] = $techId;
            $types .= "i";
        } elseif ($deptId) {
            $query .= " AND t.dept_id = ?";
            $params[] = $deptId;
            $types .= "i";
        }

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return intval($res['count'] ?? 0);
    }

    public function getFeePlanDetails(int $planId): array {
        $stmt = $this->conn->prepare("SELECT id, name, total_amount FROM fee_plans WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $planId, $this->institutionId);
        $stmt->execute();
        $plan = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$plan) {
            return ['status' => 'error', 'message' => 'Plan not found'];
        }

        $items = [];
        $i_stmt = $this->conn->prepare("SELECT label, amount FROM fee_plan_items WHERE plan_id = ? ORDER BY sort_order ASC");
        $i_stmt->bind_param("i", $planId);
        $i_stmt->execute();
        $res = $i_stmt->get_result();
        while ($row = $res->fetch_assoc()) $items[] = $row;
        $i_stmt->close();

        return ['status' => 'success', 'plan' => $plan, 'items' => $items];
    }

    public function bulkGenerateInvoices(
        string $billingMode,
        ?int $feePlanId,
        ?int $structureId,
        float $customAmount,
        string $targetClass,
        ?int $deptId,
        ?int $techId,
        string $dueDate,
        int $userId,
        string $userEmail,
        array $institution,
        ?array $smsSettings
    ): array {
        $dateObj = DateTime::createFromFormat('Y-m-d', $dueDate);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $dueDate) {
            return ['status' => 'error', 'message' => 'Invalid Due Date format.'];
        }

        $st = null;
        $plan_data = null;

        if ($billingMode === 'fixed') {
            if (!$structureId) return ['status' => 'error', 'message' => 'Please select a fee structure'];
            $st_stmt = $this->conn->prepare("SELECT title, amount, frequency FROM fee_structures WHERE id=? AND institution_id=?");
            $st_stmt->bind_param("ii", $structureId, $this->institutionId);
            $st_stmt->execute();
            $st_res = $st_stmt->get_result();
            if ($st_res->num_rows === 0) return ['status' => 'error', 'message' => 'Invalid fee structure selected'];
            $st = $st_res->fetch_assoc();
            $st_stmt->close();
        } elseif ($billingMode === 'plan') {
            if (!$feePlanId || $feePlanId <= 0) return ['status' => 'error', 'message' => 'Please select a fee plan'];
            $p_stmt = $this->conn->prepare("SELECT name, total_amount FROM fee_plans WHERE id=? AND institution_id=?");
            $p_stmt->bind_param("ii", $feePlanId, $this->institutionId);
            $p_stmt->execute();
            $plan_data = $p_stmt->get_result()->fetch_assoc();
            $p_stmt->close();
            if (!$plan_data) return ['status' => 'error', 'message' => 'Invalid fee plan selected'];

            if ($customAmount > 0) {
                $plan_data['total_amount'] = $customAmount;
            }
        }

        $directPlanAmount = null;
        if ($billingMode === 'plan' && $customAmount <= 0 && $feePlanId) {
            $sum_stmt = $this->conn->prepare("SELECT COALESCE(SUM(amount), 0) as direct_total FROM fee_plan_items WHERE plan_id = ? AND skip_for_direct_entry = 0");
            $sum_stmt->bind_param("i", $feePlanId);
            $sum_stmt->execute();
            $directPlanAmount = floatval($sum_stmt->get_result()->fetch_assoc()['direct_total'] ?? 0);
            $sum_stmt->close();
        }

        if ($billingMode === 'auto') {
            $query = "SELECT s.id, s.institution_id, s.session_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section, s.admission_type, s.fee_plan_id, fp.name as plan_title, fp.total_amount as plan_amount
                      FROM students s
                      LEFT JOIN fee_plans fp ON s.fee_plan_id = fp.id AND fp.institution_id = s.institution_id
                      LEFT JOIN fee_invoices i ON (s.id = i.student_id AND i.title COLLATE utf8mb4_unicode_ci = fp.name COLLATE utf8mb4_unicode_ci AND i.due_date = ? AND i.institution_id = s.institution_id AND i.institution_id = ?)
                      ";
            $params = [$dueDate, $this->institutionId];
            $types = "si";
        } elseif ($billingMode === 'plan') {
            $query = "SELECT s.id, s.institution_id, s.session_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section, s.admission_type, CAST(? AS UNSIGNED) as fee_plan_id, CAST(? AS CHAR) as plan_title, CAST(? AS DECIMAL(10,2)) as plan_amount
                      FROM students s
                      LEFT JOIN fee_invoices i ON (s.id = i.student_id AND i.fee_plan_id = ? AND i.due_date = ? AND i.institution_id = s.institution_id AND i.institution_id = ?)
                      ";
            $params = [$feePlanId, (string)$plan_data['name'], (float)$plan_data['total_amount'], $feePlanId, $dueDate, $this->institutionId];
            $types = "isdisi";
        } else {
            $query = "SELECT s.id, s.institution_id, s.session_id, s.name, s.roll_no, s.parent_phone, s.class_name, s.section, s.admission_type, NULL as fee_plan_id, CAST(? AS CHAR) as plan_title, CAST(? AS DECIMAL(10,2)) as plan_amount
                      FROM students s
                      LEFT JOIN fee_invoices i ON (s.id = i.student_id AND i.title COLLATE utf8mb4_unicode_ci = CAST(? AS CHAR) COLLATE utf8mb4_unicode_ci AND i.due_date = ? AND i.institution_id = s.institution_id AND i.institution_id = ?)
                      ";
            $params = [(string)$st['title'], (float)$st['amount'], (string)$st['title'], $dueDate, $this->institutionId];
            $types = "sdssi";
        }

        if ($deptId) {
            $query .= " JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id) ";
        }

        $query .= " WHERE s.institution_id = ? AND (s.session_id = ? OR ? IS NULL) AND LOWER(s.status) = 'active' AND i.id IS NULL";
        $params[] = $this->institutionId;
        $params[] = $this->activeSessionId;
        $params[] = $this->activeSessionId;
        $types .= "iii";

        if ($targetClass !== 'All') {
            $query .= " AND TRIM(s.class_name) = TRIM(?)";
            $params[] = $targetClass;
            $types .= "s";
        }

        if ($techId) {
            $query .= " AND s.technology_id = ?";
            $params[] = $techId;
            $types .= "i";
        } elseif ($deptId) {
            $query .= " AND t.dept_id = ?";
            $params[] = $deptId;
            $types .= "i";
        }

        $count = 0;
        $batch_size = 500;
        $current_batch = [];

        $now = new DateTime('now', $this->instTz);
        $year_prefix = $now->format('y');
        $month_prefix = $now->format('m');
        $sql_base = "INSERT IGNORE INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, title, due_date, total_amount, discount_amount, discount_reason, status, paid_amount, consumer_number, challan_sequence_no, token) VALUES ";

        $process_batch = function($batch) use ($sql_base) {
            if (empty($batch)) return 0;
            $placeholders = implode(',', array_fill(0, count($batch), "(?, ?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?, ?)"));
            $final_sql = $sql_base . $placeholders;
            $stmt = $this->conn->prepare($final_sql);

            if (!$stmt) {
                error_log("Bulk Prepare Failed: " . $this->conn->error);
                throw new Exception("Database error during bulk insert.");
            }

            $b_types = ''; $b_params = [];
            foreach ($batch as $row) {
                $b_types .= "iiiissddssis";
                $b_params[] = $row['institution_id'];
                $b_params[] = $row['session_id'];
                $b_params[] = $row['student_id'];
                $b_params[] = $row['fee_plan_id'];
                $b_params[] = $row['title'];
                $b_params[] = $row['due_date'];
                $b_params[] = $row['total_amount'];
                $b_params[] = $row['discount_amount'];
                $b_params[] = $row['discount_reason'];
                $b_params[] = $row['consumer_number'];
                $b_params[] = $row['challan_sequence_no'];
                $b_params[] = $row['token'];
            }

            $stmt->bind_param($b_types, ...$b_params);
            $stmt->execute();
            $inserted = $stmt->affected_rows;
            $stmt->close();

            // Phase 4: Persist fee_invoice_items for newly created invoices
            if ($inserted > 0) {
                $tokenList = array_column($batch, 'token');
                $batchByToken = [];
                foreach ($batch as $bRow) {
                    $batchByToken[$bRow['token']] = $bRow;
                }

                $tPlaceholders = implode(',', array_fill(0, count($tokenList), '?'));
                $tTypes = str_repeat('s', count($tokenList)) . 'i';
                $tParams = array_merge($tokenList, [$this->institutionId]);

                $fetchStmt = $this->conn->prepare("SELECT id, token, fee_plan_id, total_amount, title FROM fee_invoices WHERE token IN ($tPlaceholders) AND institution_id = ?");
                if ($fetchStmt) {
                    $fetchStmt->bind_param($tTypes, ...$tParams);
                    $fetchStmt->execute();
                    $fRes = $fetchStmt->get_result();
                    $createdInvoices = [];
                    while ($invRow = $fRes->fetch_assoc()) {
                        $createdInvoices[] = $invRow;
                    }
                    $fetchStmt->close();

                    if (!empty($createdInvoices)) {
                        $planIds = array_values(array_unique(array_filter(array_column($createdInvoices, 'fee_plan_id'), fn($pid) => !empty($pid) && (int)$pid > 0)));
                        $planItemsByPlan = [];
                        if (!empty($planIds)) {
                            $pPlaceholders = implode(',', array_fill(0, count($planIds), '?'));
                            $pTypes = str_repeat('i', count($planIds)) . 'i';
                            $pParams = array_merge($planIds, [$this->institutionId]);
                            $pStmt = $this->conn->prepare("SELECT pi.id, pi.plan_id, pi.label, pi.amount, pi.skip_for_direct_entry, pi.sort_order, fh.category_type AS head_category
                                                           FROM fee_plan_items pi
                                                           JOIN fee_plans fp ON pi.plan_id = fp.id
                                                           LEFT JOIN fee_heads fh ON pi.fee_head_id = fh.id AND fh.institution_id = fp.institution_id
                                                           WHERE pi.plan_id IN ($pPlaceholders) AND fp.institution_id = ?
                                                           ORDER BY pi.sort_order ASC, pi.id ASC");
                            if ($pStmt) {
                                $pStmt->bind_param($pTypes, ...$pParams);
                                $pStmt->execute();
                                $pRes = $pStmt->get_result();
                                while ($pRow = $pRes->fetch_assoc()) {
                                    $planItemsByPlan[$pRow['plan_id']][] = $pRow;
                                }
                                $pStmt->close();
                            }
                        }

                        $itemInsStmt = $this->conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_plan_item_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, 0.00, 0.00, ?)");
                        if ($itemInsStmt) {
                            foreach ($createdInvoices as $inv) {
                                $invId = (int)$inv['id'];
                                $invTotal = (float)$inv['total_amount'];
                                $invTitle = $inv['title'];
                                $planId = (int)($inv['fee_plan_id'] ?? 0);
                                $bMeta = $batchByToken[$inv['token']] ?? [];
                                $grossTotal = (float)($bMeta['gross_amount'] ?? $invTotal);
                                $discountTotal = (float)($bMeta['discount_amount'] ?? 0.0);
                                $isDirect = (($bMeta['admission_type'] ?? '') === 'direct_2nd_year');

                                $rawPlanItems = $planItemsByPlan[$planId] ?? [];
                                $applicableItems = [];
                                foreach ($rawPlanItems as $pi) {
                                    if ($isDirect && !empty($pi['skip_for_direct_entry'])) {
                                        continue;
                                    }
                                    $applicableItems[] = $pi;
                                }

                                if (!empty($applicableItems)) {
                                    $planSum = (float)array_sum(array_column($applicableItems, 'amount'));
                                    $totalAllocated = 0.0;
                                    $itemCount = count($applicableItems);

                                    foreach ($applicableItems as $idx => $pItem) {
                                        $isLast = ($idx === $itemCount - 1);
                                        $rawAmt = (float)$pItem['amount'];
                                        if (abs($planSum - $grossTotal) < 0.005 || $planSum <= 0.001) {
                                            $itemAmt = $isLast ? round($grossTotal - $totalAllocated, 2) : round($rawAmt, 2);
                                        } else {
                                            $itemAmt = $isLast ? round($grossTotal - $totalAllocated, 2) : round(($rawAmt / $planSum) * $grossTotal, 2);
                                        }
                                        $totalAllocated += $itemAmt;
                                        $itemCat = !empty($pItem['head_category']) ? $pItem['head_category'] : self::classifyFeeCategory($pItem['label']);
                                        $pItemId = (int)$pItem['id'];
                                        $sOrder = (int)($pItem['sort_order'] ?? $idx);

                                        $itemInsStmt->bind_param("iiissdi", $this->institutionId, $invId, $pItemId, $pItem['label'], $itemCat, $itemAmt, $sOrder);
                                        $itemInsStmt->execute();
                                    }
                                } else {
                                    $itemCat = self::classifyFeeCategory($invTitle);
                                    $nullPItemId = null;
                                    $zeroSort = 0;
                                    $itemInsStmt->bind_param("iiissdi", $this->institutionId, $invId, $nullPItemId, $invTitle, $itemCat, $invTotal, $zeroSort);
                                    $itemInsStmt->execute();
                                }
                            }
                            $itemInsStmt->close();
                            foreach ($createdInvoices as $inv) {
                                $bMeta = $batchByToken[$inv['token']] ?? [];
                                $discountTotal = (float)($bMeta['discount_amount'] ?? 0.0);
                                if ($discountTotal > 0) {
                                    $this->allocateInvoiceDiscountToItems((int)$inv['id'], $discountTotal);
                                }
                            }
                        }
                    }
                }
            }

            return $inserted;
        };

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $title = $row['plan_title'];
                $amount = floatval($row['plan_amount']);
                if ($billingMode === 'plan' && $customAmount <= 0 && ($row['admission_type'] ?? '') === 'direct_2nd_year' && $directPlanAmount !== null) {
                    $amount = $directPlanAmount;
                }

                if (empty($title) || $amount <= 0) continue;
                $grossAmount = $amount;
                $discountAmount = 0.0;
                $discountReason = null;
                $rowPlanId = !empty($row['fee_plan_id']) ? (int)$row['fee_plan_id'] : null;
                if ($rowPlanId) {
                    $policy = $this->getActiveConcessionPolicyForPlan($rowPlanId);
                    if ($policy) {
                        $discountAmount = $this->calculateConcessionAmount($grossAmount, $policy);
                        if ($discountAmount > 0) {
                            $amount = round($grossAmount - $discountAmount, 2);
                            $discountReason = $policy['reason'];
                        }
                    }
                }

                $inst_p = str_pad($this->institutionId, 3, '0', STR_PAD_LEFT);
                $std_p = str_pad($row['id'], 5, '0', STR_PAD_LEFT);
                $rnd_p = str_pad(random_int(0, 999), 3, '0', STR_PAD_LEFT);
                $consumer_number = "{$inst_p}{$year_prefix}{$month_prefix}{$std_p}{$rnd_p}";
                $token = bin2hex(random_bytes(16));
                $challan_seq = $this->getNextChallanSequenceNo($row['session_id'] ?? $this->activeSessionId);

                $current_batch[] = [
                    'institution_id'      => $this->institutionId,
                    'session_id'          => $row['session_id'] ?? $this->activeSessionId,
                    'student_id'          => $row['id'],
                    'fee_plan_id'         => $row['fee_plan_id'],
                    'title'               => $title,
                    'due_date'            => $dueDate,
                    'total_amount'        => $amount,
                    'gross_amount'        => $grossAmount,
                    'discount_amount'     => $discountAmount,
                    'discount_reason'     => $discountReason,
                    'consumer_number'     => $consumer_number,
                    'challan_sequence_no' => $challan_seq,
                    'token'               => $token,
                    'admission_type'      => $row['admission_type'] ?? ''
                ];

                if (count($current_batch) >= $batch_size) {
                    $count += $process_batch($current_batch);
                    $current_batch = [];
                }
            }
            $stmt->close();

            if (!empty($current_batch)) {
                $count += $process_batch($current_batch);
            }

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "BULK_INVOICES_GENERATED", "Generated $count invoices for Class: $targetClass");
            return ['status' => 'success', 'message' => "Successfully generated $count invoices.", 'count' => $count];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Bulk generation failed: ' . $e->getMessage()];
        }
    }

    public function deleteInvoice(int $id, int $userId, string $userEmail): array {
        $this->conn->begin_transaction();
        try {
            $chk = $this->conn->prepare("SELECT id, title, total_amount, paid_amount, status FROM fee_invoices WHERE id=? AND institution_id=? FOR UPDATE");
            $chk->bind_param("ii", $id, $this->institutionId);
            $chk->execute();
            $inv_data = $chk->get_result()->fetch_assoc();
            $chk->close();

            if (!$inv_data) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Invoice not found or access denied.'];
            }

            if ($inv_data['paid_amount'] > 0 || $inv_data['status'] === 'paid' || $inv_data['status'] === 'partial') {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Cannot delete an invoice with recorded payments. Please reverse payments first.'];
            }

            // Guard against deleting invoices with payment audit history (even if voided)
            $payChk = $this->conn->prepare("SELECT 1 FROM fee_payments WHERE invoice_id = ? AND institution_id = ? LIMIT 1");
            $payChk->bind_param("ii", $id, $this->institutionId);
            $payChk->execute();
            $hasPayments = $payChk->get_result()->num_rows > 0;
            $payChk->close();

            if ($hasPayments) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Cannot delete an invoice with payment audit history.'];
            }

            // Clean up itemized ledger rows if any (foreign key cascade safety)
            $delItems = $this->conn->prepare("DELETE FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ?");
            if ($delItems) {
                $delItems->bind_param("ii", $id, $this->institutionId);
                $delItems->execute();
                $delItems->close();
            }

            $del = $this->conn->prepare("DELETE FROM fee_invoices WHERE id=? AND institution_id=?");
            $del->bind_param("ii", $id, $this->institutionId);
            $del->execute();
            $del->close();

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_DELETE", "Deleted invoice #$id ({$inv_data['title']})");
            return ['status' => 'success', 'message' => 'Invoice deleted successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to delete invoice: ' . $e->getMessage()];
        }
    }

    public function bulkDeleteInvoices(array $ids, int $userId, string $userEmail): array {
        $sanitized_ids = array_filter(array_map('intval', $ids), fn($id) => $id > 0);
        if (empty($sanitized_ids)) {
            return ['status' => 'error', 'message' => 'No valid invoices selected'];
        }

        $this->conn->begin_transaction();
        try {
            $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));
            $types = str_repeat('i', count($sanitized_ids)) . 'i';
            $params = array_merge($sanitized_ids, [$this->institutionId]);

            // Guard against deleting any invoice that has payment history or is not unpaid
            $chkSql = "SELECT i.id FROM fee_invoices i
                       WHERE i.id IN ($placeholders) AND i.institution_id = ?
                         AND (i.paid_amount > 0 OR i.status != 'unpaid' OR EXISTS (
                             SELECT 1 FROM fee_payments p WHERE p.invoice_id = i.id AND p.institution_id = i.institution_id
                         )) LIMIT 1";
            $chkStmt = $this->conn->prepare($chkSql);
            $chkStmt->bind_param($types, ...$params);
            $chkStmt->execute();
            $hasPaymentHistory = $chkStmt->get_result()->num_rows > 0;
            $chkStmt->close();

            if ($hasPaymentHistory) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Cannot delete invoices with payment history or non-unpaid status.'];
            }

            // Clean up itemized ledger rows before deleting invoices
            $delItems = $this->conn->prepare("DELETE FROM fee_invoice_items WHERE invoice_id IN ($placeholders) AND institution_id = ?");
            if ($delItems) {
                $delItems->bind_param($types, ...$params);
                $delItems->execute();
                $delItems->close();
            }

            // Ensure no paid/partially-paid invoices are deleted
            $sql = "DELETE FROM fee_invoices WHERE id IN ($placeholders) AND institution_id = ? AND paid_amount = 0 AND status = 'unpaid'";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $deleted = $stmt->affected_rows;
            $stmt->close();

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "BULK_INVOICES_DELETED", "Deleted $deleted unpaid invoices.");
            return ['status' => 'success', 'message' => "Successfully deleted $deleted unpaid invoices."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Bulk deletion failed: ' . $e->getMessage()];
        }
    }

    public function bulkMarkPaid(array $ids, int $userId, string $userEmail, array $institution): array {
        $sanitized_ids = array_filter(array_map('intval', $ids), fn($id) => $id > 0);
        if (empty($sanitized_ids)) {
            return ['status' => 'error', 'message' => 'No valid invoices selected'];
        }

        $this->conn->begin_transaction();
        try {
            $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));
            $types = str_repeat('i', count($sanitized_ids)) . 'i';
            $params = array_merge($sanitized_ids, [$this->institutionId]);

            // Select unpaid invoices to mark paid with session and student identity
            $sel = $this->conn->prepare("SELECT id, session_id, student_id, total_amount, paid_amount FROM fee_invoices WHERE id IN ($placeholders) AND institution_id = ? AND status != 'paid' FOR UPDATE");
            $sel->bind_param($types, ...$params);
            $sel->execute();
            $res = $sel->get_result();
            $unpaid_invoices = [];
            while ($r = $res->fetch_assoc()) $unpaid_invoices[] = $r;
            $sel->close();

            $count = 0;
            $curr_date = (new DateTime('now', $this->instTz))->format('Y-m-d');

            $upd = $this->conn->prepare("UPDATE fee_invoices SET paid_amount = total_amount, status = 'paid' WHERE id = ? AND institution_id = ?");
            $ins_pay = $this->conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, recorded_by, payment_date, status) VALUES (?, ?, ?, ?, ?, 'cash', ?, ?, 'captured')");

            $insertedPaymentIds = [];
            foreach ($unpaid_invoices as $inv) {
                $rem = round(floatval($inv['total_amount']) - floatval($inv['paid_amount']), 2);
                if ($rem > 0) {
                    $upd->bind_param("ii", $inv['id'], $this->institutionId);
                    $upd->execute();

                    $sess_id = !empty($inv['session_id']) ? (int)$inv['session_id'] : $this->activeSessionId;
                    $stud_id = !empty($inv['student_id']) ? (int)$inv['student_id'] : null;
                    $ins_pay->bind_param("iiiidis", $this->institutionId, $sess_id, $inv['id'], $stud_id, $rem, $userId, $curr_date);
                    $ins_pay->execute();
                    $insertedPaymentIds[] = (int)$this->conn->insert_id;
                    $count++;
                }
            }
            $upd->close();
            $ins_pay->close();

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "BULK_MARK_PAID", "Marked $count invoices as paid.");

            // Automated Daybook hook: post CRV vouchers for bulk recorded cash payments
            if (!empty($insertedPaymentIds)) {
                try {
                    require_once __DIR__ . '/DaybookService.php';
                    $daybookService = new DaybookService($this->conn, $this->institutionId);
                    foreach ($insertedPaymentIds as $pid) {
                        $daybookService->postFeeCollectionVoucher($pid, $userId);
                    }
                } catch (Throwable $e) {
                    error_log("Daybook voucher posting in bulkMarkPaid exception: " . $e->getMessage());
                }
            }

            return ['status' => 'success', 'message' => "Successfully marked $count invoices as paid."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Bulk mark paid failed: ' . $e->getMessage()];
        }
    }

    public function bulkGetTokens(array $ids): array {
        $sanitized_ids = array_filter(array_map('intval', $ids), fn($id) => $id > 0);
        if (empty($sanitized_ids)) {
            return ['status' => 'error', 'message' => 'No valid invoices selected'];
        }

        $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));
        $types = str_repeat('i', count($sanitized_ids)) . 'i';
        $params = array_merge($sanitized_ids, [$this->institutionId]);

        $stmt = $this->conn->prepare("SELECT token FROM fee_invoices WHERE id IN ($placeholders) AND institution_id = ?");
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $tokens = [];
        while ($r = $res->fetch_assoc()) {
            if (!empty($r['token'])) $tokens[] = $r['token'];
        }
        $stmt->close();

        return ['status' => 'success', 'tokens' => $tokens];
    }

    public function resendInvoiceEmail(int $id, array $institution): array {
        $stmt = $this->conn->prepare("SELECT fi.*, s.name, s.roll_no, COALESCE(u.email, s.email) as student_email
                                      FROM fee_invoices fi
                                      JOIN students s ON fi.student_id = s.id AND s.institution_id = fi.institution_id
                                      LEFT JOIN users u ON (s.username = u.username OR s.roll_no = u.username) AND u.institution_id = fi.institution_id
                                      WHERE fi.id = ? AND fi.institution_id = ?");
        $stmt->bind_param("ii", $id, $this->institutionId);
        $stmt->execute();
        $inv = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$inv || empty($inv['student_email'])) {
            return ['status' => 'error', 'message' => 'Invoice or student email not found.'];
        }

        $sent = EmailService::sendFeeInvoice(
            $inv['student_email'],
            $inv['name'],
            $inv['title'],
            (float)$inv['total_amount'],
            $inv['due_date'],
            (int)$inv['id'],
            $institution['institution_name'] ?? 'Your Institution',
            $inv['roll_no'] ?? 'N/A'
        );

        if (!$sent) {
            return ['status' => 'error', 'message' => 'Invoice email could not be sent. Check SMTP settings.'];
        }

        return ['status' => 'success', 'message' => "Invoice notification dispatched to {$inv['student_email']}."];
    }

    public function resendInvoiceSMS(int $id, array $institution, ?array $smsSettings): array {
        $stmt = $this->conn->prepare("SELECT fi.*, s.name as student_name, s.class_name, s.section, s.roll_no, s.parent_phone, s.phone
                                      FROM fee_invoices fi
                                      JOIN students s ON fi.student_id = s.id AND s.institution_id = fi.institution_id
                                      WHERE fi.id = ? AND fi.institution_id = ?");
        $stmt->bind_param("ii", $id, $this->institutionId);
        $stmt->execute();
        $inv = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$inv) {
            return ['status' => 'error', 'message' => 'Invoice not found.'];
        }

        $raw_phone = !empty($inv['parent_phone']) ? $inv['parent_phone'] : ($inv['phone'] ?? '');
        $target_contact = $this->normalizePhone((string)$raw_phone);

        if (empty($target_contact)) {
            return ['status' => 'error', 'message' => 'No valid student or parent phone number found.'];
        }

        if (empty($smsSettings) || empty($smsSettings['enable_sms'])) {
            return ['status' => 'error', 'message' => 'SMS & WhatsApp messaging is disabled in Institution Profile.'];
        }

        if (isset($smsSettings['enable_sms_fees']) && (int)$smsSettings['enable_sms_fees'] === 0) {
            return ['status' => 'error', 'message' => 'Fees & Invoices SMS notifications are disabled in settings.'];
        }

        $template = !empty(trim((string)($smsSettings['sms_template_fees'] ?? '')))
            ? $smsSettings['sms_template_fees']
            : 'Fee Alert: [Student Name], your invoice for [Month] of [Amount] is due.';

        $s_class = ($inv['class_name'] ?? '') . (!empty($inv['section']) ? ' ('.$inv['section'].')' : '');
        $remaining_amount = max(0, (float)$inv['total_amount'] - (float)$inv['paid_amount']);
        $formatted_amount = number_format($remaining_amount, 2);
        $due_date_str = !empty($inv['due_date']) ? date('d M Y', strtotime($inv['due_date'])) : date('d M Y');
        $month_str = !empty($inv['due_date']) ? date('F Y', strtotime($inv['due_date'])) : date('F Y');

        $msg = str_ireplace(
            ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Amount]', '[Month]', '[Date]', '[Due Date]', '[Invoice #]', '[Invoice No]'],
            [$inv['student_name'] ?? '', $s_class, $inv['roll_no'] ?? '', $formatted_amount, $month_str, $due_date_str, $due_date_str, '#' . $inv['id'], '#' . $inv['id']],
            $template
        );

        $mode = $smsSettings['messaging_mode'] ?? 'sms';
        $source = 'fee';

        $q_stmt = $this->conn->prepare("INSERT INTO sms_queue (institution_id, student_id, source, phone_number, message, messaging_mode, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')");
        if ($q_stmt) {
            $student_id = (int)$inv['student_id'];
            $q_stmt->bind_param("iissss", $this->institutionId, $student_id, $source, $target_contact, $msg, $mode);
            $executed = $q_stmt->execute();
            $q_stmt->close();
            if ($executed) {
                return ['status' => 'success', 'message' => "Fee SMS notice queued for {$target_contact}."];
            }
        }

        return ['status' => 'error', 'message' => 'Failed to enqueue SMS message.'];
    }

    public function normalizePhone(string $phone): string {
        if (empty($phone)) return '';
        $digits = preg_replace('/\D/', '', $phone);
        $len = strlen($digits);
        if ($len < 7 || $len > 15) {
            return '';
        }

        // Pakistani mobile numbers: 03XXXXXXXXX (11 digits) or 3XXXXXXXXX (10 digits)
        if ($len === 11 && $digits[0] === '0' && $digits[1] === '3') {
            return '+92' . substr($digits, 1);
        }
        if ($len === 10 && $digits[0] === '3') {
            return '+92' . $digits;
        }

        // International numbers with country code already present
        return '+' . $digits;
    }

    public function applyDiscount(int $id, float $amount, string $reason, string $userEmail): array {
        if ($id <= 0 || $amount <= 0 || $amount > 10000000) {
            return ['status' => 'error', 'message' => 'Invalid discount parameters.'];
        }
        if (empty($reason)) {
            return ['status' => 'error', 'message' => 'A reason for the discount is required for audit compliance.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT total_amount, paid_amount, discount_amount, late_fee_applied FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
            $stmt->bind_param("ii", $id, $this->institutionId);
            $stmt->execute();
            $inv = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$inv) throw new Exception("Invoice not found");
            if ($inv['paid_amount'] > 0) throw new Exception("Cannot discount a partially or fully paid invoice.");
            if (isset($inv['discount_amount']) && $inv['discount_amount'] > 0) throw new Exception("A discount has already been applied to this invoice.");
            if (isset($inv['late_fee_applied']) && $inv['late_fee_applied'] == 1) throw new Exception("Cannot apply discount to an invoice with late fee penalties.");
            if ($amount >= $inv['total_amount']) throw new Exception("Discount cannot equal or exceed total invoice amount.");

            $new_total = $inv['total_amount'] - $amount;
            $upd = $this->conn->prepare("UPDATE fee_invoices SET total_amount = ?, discount_amount = ?, discount_reason = ? WHERE id = ? AND institution_id = ?");
            $upd->bind_param("ddsii", $new_total, $amount, $reason, $id, $this->institutionId);
            $upd->execute();
            $upd->close();
            $this->allocateInvoiceDiscountToItems($id, $amount);

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_DISCOUNT_APPLIED", "Applied discount of $amount on invoice #$id. Reason: $reason");
            return ['status' => 'success', 'message' => 'Discount applied successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function splitInvoice(int $id, int $parts, array $dueDates, string $userEmail): array {
        if ($id <= 0 || $parts < 2 || $parts > 12) {
            return ['status' => 'error', 'message' => 'Invalid split parameters (2-12 installments allowed).'];
        }

        if (count($dueDates) !== $parts) {
            return ['status' => 'error', 'message' => "Exactly $parts due dates are required."];
        }

        foreach ($dueDates as $d) {
            $dObj = DateTime::createFromFormat('Y-m-d', $d);
            if (!$dObj || $dObj->format('Y-m-d') !== $d) {
                return ['status' => 'error', 'message' => "Invalid due date format: $d"];
            }
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT * FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
            $stmt->bind_param("ii", $id, $this->institutionId);
            $stmt->execute();
            $inv = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$inv) throw new Exception("Invoice not found");
            if ($inv['paid_amount'] > 0 || $inv['status'] === 'paid' || $inv['status'] === 'partial') {
                throw new Exception("Cannot split an invoice with existing payment records.");
            }

            $total = floatval($inv['total_amount']);
            $base_amount = round($total / $parts, 2);
            $remainder = round($total - ($base_amount * $parts), 2);

            // Update original invoice to become Part 1
            $first_due = $dueDates[0] ?? $inv['due_date'];
            $first_amount = $base_amount + $remainder;
            $first_title = preg_replace('/\s*\(Inst \d+\/\d+\)$/', '', $inv['title']) . " (Inst 1/$parts)";

            $upd = $this->conn->prepare("UPDATE fee_invoices SET title = ?, total_amount = ?, due_date = ? WHERE id = ? AND institution_id = ?");
            $upd->bind_param("sdsii", $first_title, $first_amount, $first_due, $id, $this->institutionId);
            $upd->execute();
            $upd->close();

            // Insert remainder parts
            $ins = $this->conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, title, due_date, total_amount, status, paid_amount, consumer_number, challan_sequence_no, token) VALUES (?, ?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?, ?)");

            $now = new DateTime('now', $this->instTz);
            $year_prefix = $now->format('y');
            $month_prefix = $now->format('m');
            $inst_p = str_pad($this->institutionId, 3, '0', STR_PAD_LEFT);
            $std_p = str_pad($inv['student_id'], 5, '0', STR_PAD_LEFT);

            for ($i = 2; $i <= $parts; $i++) {
                $p_title = preg_replace('/\s*\(Inst \d+\/\d+\)$/', '', $inv['title']) . " (Inst $i/$parts)";
                $p_due = $dueDates[$i - 1] ?? $inv['due_date'];
                $rnd_p = str_pad(random_int(0, 999), 3, '0', STR_PAD_LEFT);
                $p_consumer = "{$inst_p}{$year_prefix}{$month_prefix}{$std_p}{$rnd_p}";
                $p_token = bin2hex(random_bytes(16));
                $p_challan_seq = $this->getNextChallanSequenceNo($inv['session_id'] ?? $this->activeSessionId);

                $ins->bind_param(
                    "iiiissdsis",
                    $this->institutionId,
                    $inv['session_id'],
                    $inv['student_id'],
                    $inv['fee_plan_id'],
                    $p_title,
                    $p_due,
                    $base_amount,
                    $p_consumer,
                    $p_challan_seq,
                    $p_token
                );
                $ins->execute();
            }
            $ins->close();

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "INVOICE_SPLIT", "Split invoice #$id into $parts installments.");
            return ['status' => 'success', 'message' => "Invoice split into $parts installments successfully."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function scanLateFees(): array {
        try {
            $s_stmt = $this->conn->prepare("SELECT late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
            $s_stmt->bind_param("i", $this->institutionId);
            $s_stmt->execute();
            $settings = $s_stmt->get_result()->fetch_assoc();
            $s_stmt->close();

            $grace_days = intval($settings['late_fee_grace_days'] ?? 0);
            $curr_date = (new DateTime('now', $this->instTz))->format('Y-m-d');

            $q = "SELECT COUNT(*) as count, SUM(total_amount - paid_amount) as pending_vol
                  FROM fee_invoices
                  WHERE institution_id = ?
                  AND (session_id = ? OR ? IS NULL)
                  AND status != 'paid'
                  AND late_fee_applied = 0
                  AND DATE_ADD(due_date, INTERVAL ? DAY) < ?";

            $stmt = $this->conn->prepare($q);
            $stmt->bind_param("iiiis", $this->institutionId, $this->activeSessionId, $this->activeSessionId, $grace_days, $curr_date);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            return ['status' => 'success', 'count' => intval($res['count'] ?? 0), 'pending_vol' => floatval($res['pending_vol'] ?? 0)];
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function applyLateFees(int $userId, string $userEmail, ?array $smsSettings): array {
        $this->conn->begin_transaction();
        try {
            $s_stmt = $this->conn->prepare("SELECT late_fee_type, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ? FOR UPDATE");
            $s_stmt->bind_param("i", $this->institutionId);
            $s_stmt->execute();
            $settings = $s_stmt->get_result()->fetch_assoc();
            $s_stmt->close();

            $grace_days = intval($settings['late_fee_grace_days'] ?? 0);
            $fee_type = $settings['late_fee_type'] ?? 'fixed';
            $fee_val = floatval($settings['late_fee_value'] ?? 0);
            $curr_date = (new DateTime('now', $this->instTz))->format('Y-m-d');

            if ($fee_val <= 0) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Late fee penalty rate is set to 0 in Finance Settings.'];
            }

            if ($fee_type === 'percentage') {
                $upd_sql = "UPDATE fee_invoices
                            SET late_fee_amount = ROUND(total_amount * (? / 100), 2),
                                total_amount = total_amount + ROUND(total_amount * (? / 100), 2),
                                late_fee_applied = 1
                            WHERE institution_id = ?
                              AND (session_id = ? OR ? IS NULL)
                              AND status != 'paid'
                              AND late_fee_applied = 0
                              AND DATE_ADD(due_date, INTERVAL ? DAY) < ?";
                $upd_stmt = $this->conn->prepare($upd_sql);
                $upd_stmt->bind_param("ddiiiis", $fee_val, $fee_val, $this->institutionId, $this->activeSessionId, $this->activeSessionId, $grace_days, $curr_date);
            } else {
                $upd_sql = "UPDATE fee_invoices
                            SET late_fee_amount = ?,
                                total_amount = total_amount + ?,
                                late_fee_applied = 1
                            WHERE institution_id = ?
                              AND (session_id = ? OR ? IS NULL)
                              AND status != 'paid'
                              AND late_fee_applied = 0
                              AND DATE_ADD(due_date, INTERVAL ? DAY) < ?";
                $upd_stmt = $this->conn->prepare($upd_sql);
                $upd_stmt->bind_param("ddiiiis", $fee_val, $fee_val, $this->institutionId, $this->activeSessionId, $this->activeSessionId, $grace_days, $curr_date);
            }
            $upd_stmt->execute();
            $applied_count = $upd_stmt->affected_rows;
            $upd_stmt->close();

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, "LATE_FEES_PROCESSED", "Processed automatic late fees on $applied_count overdue invoices.");
            return ['status' => 'success', 'message' => "Successfully applied late fee penalties to $applied_count overdue invoices."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to apply late fees: ' . $e->getMessage()];
        }
    }

    public function exportInvoicesCsv(array $filters): void {
        while (ob_get_level()) ob_end_clean();

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="invoices_export_' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-store, no-cache');
        header('Pragma: no-cache');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['ID', 'Reference', 'Session', 'Record Category', 'Student Name', 'Class', 'Technology/Program', 'Total Amount', 'Paid Amount', 'Status', 'Due Date', 'Created At']);

        $q_inv = trim($filters['q_inv'] ?? '');
        $filter_dt = $filters['filter_dt'] ?? '';
        $dt_parts = explode('_', $filter_dt);
        $f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
        $f_sess = $filters['f_sess'] ?? 'all';
        $f_status = $filters['f_status'] ?? 'all';

        $page = isset($filters['page']) ? intval($filters['page']) : 0;
        $limit = isset($filters['limit']) ? intval($filters['limit']) : 10000;
        if ($limit > 10000) $limit = 10000;
        $offset = ($page > 0) ? ($page - 1) * $limit : 0;

        $where_clauses = ["i.institution_id = ?"];
        $params = [$this->institutionId];
        $types = "i";

        if (!empty($f_sess) && $f_sess !== 'all') {
            $where_clauses[] = "i.session_id = ?";
            $params[] = intval($f_sess);
            $types .= "i";
        }

        if ($q_inv !== '') {
            $q_inv_escaped = str_replace(['%', '_'], ['\\%', '\\_'], $q_inv);
            $search_val = "%" . $q_inv_escaped . "%";
            $where_clauses[] = "(i.consumer_number LIKE ? OR s.name LIKE ? OR CAST(i.id AS CHAR) LIKE ? OR s.roll_no LIKE ?)";
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $types .= "ssss";
        }

        if ($f_tech) {
            $where_clauses[] = "s.technology_id = ?";
            $params[] = $f_tech;
            $types .= "i";
        } elseif ($f_dept) {
            $where_clauses[] = "t.dept_id = ?";
            $params[] = $f_dept;
            $types .= "i";
        }

        if (!empty($f_status) && $f_status !== 'all') {
            $where_clauses[] = "i.status = ?";
            $params[] = $f_status;
            $types .= "s";
        }

        $where_sql = " WHERE " . implode(" AND ", $where_clauses);
        $query = "SELECT i.id, i.consumer_number, sess.name as session_name, i.title, s.name as student_name, s.class_name,
                         COALESCE(t.name, d.name, 'N/A') as prog_name, i.total_amount, i.paid_amount, i.status, i.due_date, i.created_at
                  FROM fee_invoices i
                  JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                  LEFT JOIN academic_sessions sess ON i.session_id = sess.id AND sess.institution_id = i.institution_id
                  LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (
                      SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
                  )
                  LEFT JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
                  $where_sql
                  ORDER BY i.id DESC LIMIT ? OFFSET ?";

        $params[] = $limit;
        $params[] = $offset;
        $types .= "ii";

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $sanitize = function($val) {
            $str = (string)$val;
            if (preg_match('/^[=\+\-\@\t\r]/', $str)) {
                $str = "'" . $str;
            }
            return $str;
        };

        while ($r = $res->fetch_assoc()) {
            fputcsv($output, [
                $r['id'],
                $sanitize($r['consumer_number'] ?? 'N/A'),
                $sanitize($r['session_name'] ?? 'N/A'),
                $sanitize($r['title']),
                $sanitize($r['student_name']),
                $sanitize($r['class_name']),
                $sanitize($r['prog_name']),
                number_format($r['total_amount'], 2, '.', ''),
                number_format($r['paid_amount'], 2, '.', ''),
                strtoupper($r['status']),
                $r['due_date'],
                $r['created_at']
            ]);
        }
        $stmt->close();
        fclose($output);
        exit;
    }

    /**
     * Fetch filtered Invoices list for export / preview
     */
    public function getInvoicesForExport(array $filters, int $limit = 2000): array {
        $q_inv = trim($filters['q_inv'] ?? '');
        $filter_dt = $filters['filter_dt'] ?? '';
        $dt_parts = explode('_', $filter_dt);
        $f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
        $f_sess = $filters['f_sess'] ?? 'all';
        $f_status = $filters['f_status'] ?? 'all';

        $where_clauses = ["i.institution_id = ?"];
        $params = [$this->institutionId];
        $types = "i";

        if (!empty($f_sess) && $f_sess !== 'all') {
            $where_clauses[] = "i.session_id = ?";
            $params[] = intval($f_sess);
            $types .= "i";
        }

        if ($q_inv !== '') {
            $q_inv_escaped = str_replace(['%', '_'], ['\\%', '\\_'], $q_inv);
            $search_val = "%" . $q_inv_escaped . "%";
            $where_clauses[] = "(i.consumer_number LIKE ? OR s.name LIKE ? OR CAST(i.id AS CHAR) LIKE ? OR s.roll_no LIKE ?)";
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $params[] = $search_val;
            $types .= "ssss";
        }

        if ($f_tech) {
            $where_clauses[] = "s.technology_id = ?";
            $params[] = $f_tech;
            $types .= "i";
        } elseif ($f_dept) {
            $where_clauses[] = "t.dept_id = ?";
            $params[] = $f_dept;
            $types .= "i";
        }

        $valid_statuses = ['all', 'paid', 'unpaid', 'partial', 'cancelled', 'installments'];
        if (!in_array($f_status, $valid_statuses, true)) {
            return [];
        }

        if ($f_status === 'installments') {
            $where_clauses[] = "i.title LIKE '%(Inst%'";
        } elseif (!empty($f_status) && $f_status !== 'all') {
            $where_clauses[] = "i.status = ?";
            $params[] = $f_status;
            $types .= "s";
        }

        $where_sql = " WHERE " . implode(" AND ", $where_clauses);

        $query = "SELECT i.id, i.consumer_number, sess.name as session_name, i.title, s.name as student_name, s.class_name,
                         COALESCE(t.name, d.name, 'N/A') as prog_name, i.total_amount, i.paid_amount, i.status, i.due_date, i.created_at
                  FROM fee_invoices i
                  JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                  LEFT JOIN academic_sessions sess ON i.session_id = sess.id AND sess.institution_id = i.institution_id
                  LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (
                      SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
                  )
                  LEFT JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
                  $where_sql
                  ORDER BY i.id DESC LIMIT ?";

        $params[] = $limit;
        $types .= "i";

        $stmt = $this->conn->prepare($query);
        $invoices = [];
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        return $invoices;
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

    /**
     * Get global finance / attendance settings for the institution
     */
    public function getFinanceSettings(): array {
        if (isset(self::$financeSettingsCache[$this->institutionId])) {
            return self::$financeSettingsCache[$this->institutionId];
        }
        $stmt = $this->conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc() ?? [];
        $stmt->close();
        self::$financeSettingsCache[$this->institutionId] = $res;
        return $res;
    }

    public function getInstitutionFinanceSettings(): array {
        $stmt = $this->conn->prepare("SELECT * FROM institutions WHERE id = ?");
        if (!$stmt) return [];
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return $row;
    }

    /**
     * Save/Update global finance settings for the institution and challan/banking details
     * Hydrates missing fields from existing records to prevent accidental wiping.
     */
    public function saveFinanceSettings(array $params, array $files = []): array {
        $instRow = [];
        $instStmt = $this->conn->prepare("SELECT bank_name, account_title, account_number, challan_instructions, challan_copy_labels, challan_line_padding, challan_serial_pattern, challan_sequence_scope FROM institutions WHERE id = ?");
        if ($instStmt) {
            $instStmt->bind_param("i", $this->institutionId);
            $instStmt->execute();
            $instRow = $instStmt->get_result()->fetch_assoc() ?: [];
            $instStmt->close();
        }

        $gasRow = [];
        $gasStmt = $this->conn->prepare("SELECT enable_sms, messaging_mode, enable_sms_fees, sms_template_fees, late_fee_type, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
        if ($gasStmt) {
            $gasStmt->bind_param("i", $this->institutionId);
            $gasStmt->execute();
            $gasRow = $gasStmt->get_result()->fetch_assoc() ?: [];
            $gasStmt->close();
        }

        $enable_sms = array_key_exists('enable_sms', $params) ? (int)(bool)$params['enable_sms'] : (int)($gasRow['enable_sms'] ?? 0);
        $msg_mode = array_key_exists('messaging_mode', $params) && in_array($params['messaging_mode'], ['sms', 'whatsapp'], true)
            ? $params['messaging_mode']
            : ($gasRow['messaging_mode'] ?? 'sms');
        $sms_fees = array_key_exists('enable_sms_fees', $params) ? (int)(bool)$params['enable_sms_fees'] : (int)($gasRow['enable_sms_fees'] ?? 0);
        $template_fees = array_key_exists('sms_template_fees', $params) ? trim((string)$params['sms_template_fees']) : ($gasRow['sms_template_fees'] ?? '');
        $late_fee_type = array_key_exists('late_fee_type', $params) && in_array($params['late_fee_type'], ['fixed', 'percentage'], true)
            ? $params['late_fee_type']
            : ($gasRow['late_fee_type'] ?? 'fixed');
        $late_fee_value = array_key_exists('late_fee_value', $params)
            ? max(0, floatval($params['late_fee_value']))
            : (array_key_exists('late_fee_amount', $params) ? max(0, floatval($params['late_fee_amount'])) : (float)($gasRow['late_fee_value'] ?? 0));
        $grace_days = array_key_exists('late_fee_grace_days', $params)
            ? max(0, intval($params['late_fee_grace_days']))
            : (array_key_exists('late_fee_grace', $params) ? max(0, intval($params['late_fee_grace'])) : (int)($gasRow['late_fee_grace_days'] ?? 0));

        $bank_name = array_key_exists('bank_name', $params) ? trim((string)$params['bank_name']) : ($instRow['bank_name'] ?? '');
        $account_title = array_key_exists('account_title', $params) ? trim((string)$params['account_title']) : ($instRow['account_title'] ?? '');
        $account_number = array_key_exists('account_number', $params) ? trim((string)$params['account_number']) : ($instRow['account_number'] ?? '');
        $challan_instructions = array_key_exists('challan_instructions', $params)
            ? trim((string)$params['challan_instructions'])
            : (array_key_exists('challan_notes', $params) ? trim((string)$params['challan_notes']) : ($instRow['challan_instructions'] ?? ''));
        $challan_copy_labels = array_key_exists('challan_copy_labels', $params)
            ? trim((string)$params['challan_copy_labels'])
            : ($instRow['challan_copy_labels'] ?? "Bank Copy\nCampus Copy\nStudent Copy");
        $challan_line_padding = array_key_exists('challan_line_padding', $params)
            ? max(0, min(20, intval($params['challan_line_padding'])))
            : (isset($instRow['challan_line_padding']) ? (int)$instRow['challan_line_padding'] : 1);
        $challan_serial_pattern = array_key_exists('challan_serial_pattern', $params)
            ? trim((string)$params['challan_serial_pattern'])
            : ($instRow['challan_serial_pattern'] ?? '');
        $challan_sequence_scope = array_key_exists('challan_sequence_scope', $params) && in_array($params['challan_sequence_scope'], ['invoice', 'institution', 'year', 'session'], true)
            ? $params['challan_sequence_scope']
            : ($instRow['challan_sequence_scope'] ?? 'invoice');

        // Logo upload handling
        $voucher_logo_url = null;
        if (!empty($files['voucher_logo']['tmp_name']) && ($files['voucher_logo']['error'] ?? 1) === UPLOAD_ERR_OK) {
            require_once(__DIR__ . '/security.php');
            $validation = validateUploadedFile($files['voucher_logo'], ['image'], 2 * 1024 * 1024);
            if (!$validation['valid']) {
                return ['status' => 'error', 'message' => $validation['error'] ?? 'Invalid voucher logo file.'];
            }
            $ext = $validation['ext'];
            $upload_dir = __DIR__ . '/../uploads/institutions/voucher_logos/';
            if (!file_exists($upload_dir)) {
                @mkdir($upload_dir, 0755, true);
            }
            $fname = 'voucher_' . uniqid() . '_' . time() . '.' . $ext;
            if (move_uploaded_file($files['voucher_logo']['tmp_name'], $upload_dir . $fname)) {
                $voucher_logo_url = 'uploads/institutions/voucher_logos/' . $fname;
            }
        }

        $this->conn->begin_transaction();
        try {
            unset(self::$financeSettingsCache[$this->institutionId]);

            // 1. Update or Insert global_attendance_settings
            $chk = $this->conn->prepare("SELECT id FROM global_attendance_settings WHERE institution_id = ?");
            $chk->bind_param("i", $this->institutionId);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();

            if ($exists) {
                $upd = $this->conn->prepare("UPDATE global_attendance_settings SET enable_sms=?, messaging_mode=?, enable_sms_fees=?, sms_template_fees=?, late_fee_type=?, late_fee_value=?, late_fee_grace_days=? WHERE institution_id=?");
                $upd->bind_param("isisdsii", $enable_sms, $msg_mode, $sms_fees, $template_fees, $late_fee_type, $late_fee_value, $grace_days, $this->institutionId);
                $upd->execute();
                $upd->close();
            } else {
                $ins = $this->conn->prepare("INSERT INTO global_attendance_settings (institution_id, enable_sms, messaging_mode, enable_sms_fees, sms_template_fees, late_fee_type, late_fee_value, late_fee_grace_days) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->bind_param("iisisdsi", $this->institutionId, $enable_sms, $msg_mode, $sms_fees, $template_fees, $late_fee_type, $late_fee_value, $grace_days);
                $ins->execute();
                $ins->close();
            }

            // 2. Update institutions table with challan and banking details
            if ($voucher_logo_url !== null) {
                $instStmt = $this->conn->prepare("UPDATE institutions SET bank_name = ?, account_title = ?, account_number = ?, challan_instructions = ?, challan_copy_labels = ?, challan_line_padding = ?, challan_serial_pattern = ?, challan_sequence_scope = ?, voucher_logo_url = ? WHERE id = ?");
                $instStmt->bind_param("sssssisssi", $bank_name, $account_title, $account_number, $challan_instructions, $challan_copy_labels, $challan_line_padding, $challan_serial_pattern, $challan_sequence_scope, $voucher_logo_url, $this->institutionId);
            } else {
                $instStmt = $this->conn->prepare("UPDATE institutions SET bank_name = ?, account_title = ?, account_number = ?, challan_instructions = ?, challan_copy_labels = ?, challan_line_padding = ?, challan_serial_pattern = ?, challan_sequence_scope = ? WHERE id = ?");
                $instStmt->bind_param("sssssissi", $bank_name, $account_title, $account_number, $challan_instructions, $challan_copy_labels, $challan_line_padding, $challan_serial_pattern, $challan_sequence_scope, $this->institutionId);
            }
            $instStmt->execute();
            $instStmt->close();

            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }

            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Settings saved successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to save settings: ' . $e->getMessage()];
        }
    }

    /**
     * Dedicated section-specific save for Voucher & Bank Settings.
     * Updates ONLY banking and logo fields without touching SMS, late fees, or challan print configuration.
     */
    public function saveVoucherBankSettings(array $params, array $files = []): array {
        $bank_name = isset($params['bank_name']) ? trim((string)$params['bank_name']) : '';
        $account_title = isset($params['account_title']) ? trim((string)$params['account_title']) : '';
        $account_number = isset($params['account_number']) ? trim((string)$params['account_number']) : '';

        // Logo upload handling
        $voucher_logo_url = null;
        if (!empty($files['voucher_logo']['tmp_name']) && ($files['voucher_logo']['error'] ?? 1) === UPLOAD_ERR_OK) {
            require_once(__DIR__ . '/security.php');
            $validation = validateUploadedFile($files['voucher_logo'], ['image'], 2 * 1024 * 1024);
            if (!$validation['valid']) {
                return ['status' => 'error', 'message' => $validation['error'] ?? 'Invalid voucher logo file.'];
            }
            $ext = $validation['ext'];
            $upload_dir = __DIR__ . '/../uploads/institutions/voucher_logos/';
            if (!file_exists($upload_dir)) {
                @mkdir($upload_dir, 0755, true);
            }
            $fname = 'voucher_' . uniqid() . '_' . time() . '.' . $ext;
            if (move_uploaded_file($files['voucher_logo']['tmp_name'], $upload_dir . $fname)) {
                $voucher_logo_url = 'uploads/institutions/voucher_logos/' . $fname;
            }
        }

        $this->conn->begin_transaction();
        try {
            if ($voucher_logo_url !== null) {
                $stmt = $this->conn->prepare("UPDATE institutions SET bank_name = ?, account_title = ?, account_number = ?, voucher_logo_url = ? WHERE id = ?");
                $stmt->bind_param("ssssi", $bank_name, $account_title, $account_number, $voucher_logo_url, $this->institutionId);
            } else {
                $stmt = $this->conn->prepare("UPDATE institutions SET bank_name = ?, account_title = ?, account_number = ? WHERE id = ?");
                $stmt->bind_param("sssi", $bank_name, $account_title, $account_number, $this->institutionId);
            }
            $stmt->execute();
            $stmt->close();

            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }

            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Voucher and bank settings saved successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to save voucher & bank settings: ' . $e->getMessage()];
        }
    }

    /**
     * Dedicated section-specific save for Challan & Invoice Print Settings.
     * Updates ONLY challan print columns and late fee penalty rules without touching banking details or SMS configuration.
     */
    public function saveChallanPrintSettings(array $params): array {
        $challan_instructions = trim($params['challan_instructions'] ?? $params['challan_notes'] ?? '');
        $challan_copy_labels = trim($params['challan_copy_labels'] ?? "Bank Copy\nCampus Copy\nStudent Copy");
        $challan_line_padding = isset($params['challan_line_padding']) ? max(0, min(20, intval($params['challan_line_padding']))) : 1;
        $challan_serial_pattern = trim($params['challan_serial_pattern'] ?? '');
        $challan_sequence_scope = in_array($params['challan_sequence_scope'] ?? '', ['invoice', 'institution', 'year', 'session'], true)
            ? $params['challan_sequence_scope']
            : 'invoice';

        $late_fee_type = in_array($params['late_fee_type'] ?? '', ['fixed', 'percentage'], true) ? $params['late_fee_type'] : 'fixed';
        $late_fee_value = max(0, floatval($params['late_fee_amount'] ?? $params['late_fee_value'] ?? 0));
        $grace_days = max(0, intval($params['late_fee_grace_days'] ?? $params['late_fee_grace'] ?? 0));

        $this->conn->begin_transaction();
        try {
            unset(self::$financeSettingsCache[$this->institutionId]);

            // 1. Update only late fee fields in global_attendance_settings without overwriting SMS configuration
            $chk = $this->conn->prepare("SELECT id FROM global_attendance_settings WHERE institution_id = ?");
            $chk->bind_param("i", $this->institutionId);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();

            if ($exists) {
                $upd = $this->conn->prepare("UPDATE global_attendance_settings SET late_fee_type = ?, late_fee_value = ?, late_fee_grace_days = ? WHERE institution_id = ?");
                $upd->bind_param("sdii", $late_fee_type, $late_fee_value, $grace_days, $this->institutionId);
                $upd->execute();
                $upd->close();
            } else {
                $ins = $this->conn->prepare("INSERT INTO global_attendance_settings (institution_id, late_fee_type, late_fee_value, late_fee_grace_days) VALUES (?, ?, ?, ?)");
                $ins->bind_param("isdi", $this->institutionId, $late_fee_type, $late_fee_value, $grace_days);
                $ins->execute();
                $ins->close();
            }

            // 2. Update institutions challan printing columns without touching bank details or logo
            $instStmt = $this->conn->prepare("UPDATE institutions SET challan_instructions = ?, challan_copy_labels = ?, challan_line_padding = ?, challan_serial_pattern = ?, challan_sequence_scope = ? WHERE id = ?");
            $instStmt->bind_param("ssissi", $challan_instructions, $challan_copy_labels, $challan_line_padding, $challan_serial_pattern, $challan_sequence_scope, $this->institutionId);
            $instStmt->execute();
            $instStmt->close();

            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }

            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Challan and invoice print settings saved successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to save challan print settings: ' . $e->getMessage()];
        }
    }

    /**
     * Fetch and process bulk voucher invoices data with just-in-time late fee calculation
     */
    public static function getBulkVoucherData(mysqli $conn, int $instId, array $tokens, array $institution, ?int $studentId = null, bool $isStudentRole = false): array {

        if (empty($tokens)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($tokens), '?'));
        $sql = "SELECT i.id as invoice_id, i.student_id, i.title, i.total_amount, i.due_date, i.created_at as issue_date,
                       i.consumer_number, i.late_fee_applied, s.name as student_name, s.father_name, s.roll_no, s.class_name,
                       inst.institution_name as inst_name, inst.logo_path, inst.voucher_logo_url, inst.bank_name,
                       inst.account_title, inst.account_number, inst.challan_instructions
                FROM fee_invoices i
                LEFT JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                LEFT JOIN institutions inst ON i.institution_id = inst.id
                WHERE i.token IN ($placeholders) AND i.institution_id = ?";

        $types = str_repeat('s', count($tokens)) . 'i';
        $params = array_merge($tokens, [$instId]);

        if ($isStudentRole) {
            $sql .= " AND i.student_id = ?";
            $types .= "i";
            $params[] = $studentId ?? 0;
        }

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $results = $stmt->get_result();

        $invoices = [];
        while ($row = $results->fetch_assoc()) {
            $invoices[] = $row;
        }
        $stmt->close();

        if (empty($invoices)) {
            return [];
        }

        // Fetch late fee policy
        $policy = null;
        $policy_stmt = $conn->prepare("SELECT late_fee_type, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
        if ($policy_stmt) {
            $policy_stmt->bind_param("i", $instId);
            $policy_stmt->execute();
            $policy = $policy_stmt->get_result()->fetch_assoc();
            $policy_stmt->close();
        }

        $timezone = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
        $today = new DateTime('now', $timezone);

        $upd_stmt = null;
        if ($policy && floatval($policy['late_fee_value'] ?? 0) > 0) {
            $upd_stmt = $conn->prepare("UPDATE fee_invoices SET total_amount = total_amount + ?, late_fee_applied = 1, late_fee_amount = ?, title = CONCAT(title, ' + Late Fee') WHERE id = ? AND institution_id = ? AND late_fee_applied = 0");
        }

        // Fetch fee_invoice_items for all loaded invoices
        $invoiceIds = array_column($invoices, 'invoice_id');
        $itemsByInvoice = [];
        if (!empty($invoiceIds)) {
            $itmPlaceholders = implode(',', array_fill(0, count($invoiceIds), '?'));
            $itmTypes = str_repeat('i', count($invoiceIds)) . 'i';
            $itmParams = array_merge($invoiceIds, [$instId]);
            $itmStmt = $conn->prepare("SELECT invoice_id, fee_head_title, category_type, amount FROM fee_invoice_items WHERE invoice_id IN ($itmPlaceholders) AND institution_id = ? ORDER BY sort_order ASC, id ASC");
            if ($itmStmt) {
                $itmStmt->bind_param($itmTypes, ...$itmParams);
                $itmStmt->execute();
                $itmRes = $itmStmt->get_result();
                while ($itmRow = $itmRes->fetch_assoc()) {
                    $itemsByInvoice[$itmRow['invoice_id']][] = $itmRow;
                }
                $itmStmt->close();
            }
        }

        foreach ($invoices as &$data) {
            $data['items'] = $itemsByInvoice[$data['invoice_id']] ?? [];

            // Just-in-Time Late Fee Application
            if (($data['late_fee_applied'] ?? 0) == 0 && $upd_stmt) {
                $grace = intval($policy['late_fee_grace_days'] ?? 0);
                $due_dt = new DateTime($data['due_date']);
                $threshold = clone $due_dt;
                if ($grace > 0) $threshold->modify("+$grace days");

                if ($today->format('Y-m-d') > $threshold->format('Y-m-d')) {
                    $fee_rate = floatval($policy['late_fee_value']);
                    $fee_amt = ($policy['late_fee_type'] === 'fixed') ? $fee_rate : ($data['total_amount'] * ($fee_rate / 100));
                    $fee_amt = round($fee_amt, 2);

                    $inv_id = (int)$data['invoice_id'];
                    $upd_stmt->bind_param("ddii", $fee_amt, $fee_amt, $inv_id, $instId);
                    if ($upd_stmt->execute() && $upd_stmt->affected_rows > 0) {
                        $data['total_amount'] += $fee_amt;
                        $data['title'] .= ' + Late Fee';
                    }
                }
            }

            $data['amount_in_words'] = self::numberToWords($data['total_amount']);
            $data['acc_num'] = !empty($data['account_number']) ? $data['account_number'] : "-------------------";
            $data['bank_name'] = !empty($data['bank_name']) ? $data['bank_name'] : "Any Scheduled Bank";

            $logo_src = !empty($data['voucher_logo_url']) ? $data['voucher_logo_url'] : ($data['logo_path'] ?? '');
            if (!empty($logo_src) && strpos($logo_src, 'http') === false) {
                $app_root_url = rtrim(getAppBaseUrl(), '/');
                $logo_src = $app_root_url . '/' . ltrim($logo_src, '/');
            }
            $data['resolved_logo_src'] = $logo_src;
        }
        unset($data);

        if ($upd_stmt) {
            $upd_stmt->close();
        }

        return $invoices;
    }

    /**
     * Retrieve student portal fee invoices with class name and deduplication
     */
    public static function getStudentPortalInvoices(mysqli $conn, int $student_id, int $institution_id): array {
        $className = 'Class';
        $bread_stmt = $conn->prepare("SELECT class_name FROM students WHERE id = ? AND institution_id = ?");
        if ($bread_stmt) {
            $bread_stmt->bind_param("ii", $student_id, $institution_id);
            $bread_stmt->execute();
            $student_data = $bread_stmt->get_result()->fetch_assoc();
            $className = $student_data['class_name'] ?? 'Class';
            $bread_stmt->close();
        }

        $invoices = [];
        $stmt = $conn->prepare("SELECT * FROM fee_invoices WHERE student_id = ? AND institution_id = ? ORDER BY created_at DESC");
        if ($stmt) {
            $stmt->bind_param("ii", $student_id, $institution_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $seen_vouchers = [];
            while ($row = $result->fetch_assoc()) {
                $key = 'INV_' . $row['id'];
                if (in_array($key, $seen_vouchers)) continue;
                $seen_vouchers[] = $key;
                $invoices[] = $row;
            }
            $stmt->close();
        }

        return [
            'class_name' => $className,
            'invoices'   => $invoices
        ];
    }

    /**
     * Upload and stage a bank scroll file (CSV) with matching engine evaluation.
     * Does NOT mutate invoice/payment balances during upload.
     */
    public function uploadBankScroll(array $file, int $uploadedBy, ?string $bankName = null, ?string $statementDate = null): array {
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            return ['status' => 'error', 'message' => 'Upload failed or no valid file was provided.'];
        }

        $maxBytes = 10 * 1024 * 1024; // 10MB
        if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
            return ['status' => 'error', 'message' => 'File size must be between 1 byte and 10MB.'];
        }

        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            return ['status' => 'error', 'message' => 'Only CSV bank scroll files are supported. Received .' . htmlspecialchars($ext)];
        }

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detectedMime = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                $allowedMimes = ['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv', 'text/x-csv', 'application/x-csv', 'text/comma-separated-values'];
                if ($detectedMime && !in_array($detectedMime, $allowedMimes, true)) {
                    return ['status' => 'error', 'message' => 'Security Error: Uploaded file does not have a genuine CSV signature (' . htmlspecialchars($detectedMime) . ').'];
                }
            }
        }

        $handle = @fopen($file['tmp_name'], 'r');
        if (!$handle) {
            return ['status' => 'error', 'message' => 'Unable to open and read uploaded CSV file.'];
        }

        $rawHeader = fgetcsv($handle);
        if (!$rawHeader || count($rawHeader) < 2) {
            fclose($handle);
            return ['status' => 'error', 'message' => 'CSV file appears empty or missing table headers.'];
        }

        // Clean UTF-8 BOM if present
        $rawHeader[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$rawHeader[0]);

        $refIdx = null;
        $amtIdx = null;
        $dateIdx = null;

        foreach ($rawHeader as $idx => $hdr) {
            $norm = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]/', '', (string)$hdr)));
            if (in_array($norm, ['consumernumber', 'challanno', 'referenceno', 'voucherno', 'billreference', 'refno', 'reference', 'consumerno', 'challannumber', 'invoiceid', 'challan', 'ref', 'challansequence', 'challanseq'], true)) {
                if ($refIdx === null) $refIdx = $idx;
            } elseif (in_array($norm, ['amount', 'paidamount', 'transamount', 'receivedamount', 'paymentamount', 'depositamount', 'totalamount', 'netamount', 'paid'], true)) {
                if ($amtIdx === null) $amtIdx = $idx;
            } elseif (in_array($norm, ['date', 'paiddate', 'transactiondate', 'valuedate', 'paymentdate', 'depositdate', 'txndate'], true)) {
                if ($dateIdx === null) $dateIdx = $idx;
            }
        }

        if ($refIdx === null || $amtIdx === null) {
            fclose($handle);
            return ['status' => 'error', 'message' => 'CSV headers must contain reference/consumer number and amount columns. Found: ' . htmlspecialchars(implode(', ', $rawHeader))];
        }

        $safeStmtDate = (!empty($statementDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $statementDate)) ? $statementDate : null;
        $originalFilename = basename($file['name'] ?? 'bank_scroll.csv');

        $this->conn->begin_transaction();
        try {
            // 1. Insert Batch Record
            $batchStmt = $this->conn->prepare("INSERT INTO fee_bank_scroll_batches
                (institution_id, uploaded_by, original_filename, bank_name, statement_date, status, total_rows, matched_rows, exception_rows, posted_rows)
                VALUES (?, ?, ?, ?, ?, 'uploaded', 0, 0, 0, 0)");
            $batchStmt->bind_param('iisss', $this->institutionId, $uploadedBy, $originalFilename, $bankName, $safeStmtDate);
            $batchStmt->execute();
            $batchId = (int)$this->conn->insert_id;
            $batchStmt->close();

            // 2. Prepare statements for row insertion and matching
            $rowStmt = $this->conn->prepare("INSERT INTO fee_bank_scroll_rows
                (institution_id, batch_id, row_number, reference_no, paid_amount, paid_date, raw_payload, matched_invoice_id, match_status, exception_reason)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $invStmt = $this->conn->prepare("SELECT id, student_id, total_amount, paid_amount, status, consumer_number, challan_sequence_no
                FROM fee_invoices
                WHERE institution_id = ? AND (consumer_number = ? OR id = ? OR challan_sequence_no = ?)
                LIMIT 1");

            $dupStmt = $this->conn->prepare("SELECT id, batch_id FROM fee_bank_scroll_rows
                WHERE institution_id = ? AND reference_no = ? AND paid_amount = ? AND paid_date = ? AND match_status = 'posted'
                LIMIT 1");

            $totalRows = 0;
            $matchedRows = 0;
            $exceptionRows = 0;
            $seenInBatch = [];

            while (($row = fgetcsv($handle, 4096, ",")) !== false) {
                // Skip fully empty rows
                if (empty(array_filter($row, fn($v) => trim((string)$v) !== ''))) {
                    continue;
                }

                $totalRows++;
                $rowNumber = $totalRows;
                $rawRef = trim((string)($row[$refIdx] ?? ''));
                $rawAmt = trim((string)($row[$amtIdx] ?? ''));
                $rawDt = ($dateIdx !== null) ? trim((string)($row[$dateIdx] ?? '')) : '';
                $rawPayload = json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                $matchStatus = 'unmatched';
                $exceptionReason = null;
                $matchedInvoiceId = null;

                // Validate Reference
                if ($rawRef === '') {
                    $matchStatus = 'invalid';
                    $exceptionReason = 'Missing consumer / challan reference number';
                }

                // Validate Amount
                $cleanAmt = str_replace([',', ' ', 'PKR', 'Rs.', 'Rs', 'rs', '$'], '', $rawAmt);
                if ($matchStatus !== 'invalid' && (!is_numeric($cleanAmt) || (float)$cleanAmt <= 0)) {
                    $matchStatus = 'invalid';
                    $exceptionReason = 'Invalid or non-positive amount: ' . $rawAmt;
                }
                $paidAmount = ($matchStatus === 'invalid') ? 0.00 : round((float)$cleanAmt, 2);

                // Parse Date
                $paidDate = null;
                if ($matchStatus !== 'invalid') {
                    if ($rawDt !== '') {
                        $parsedDt = null;
                        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'Y/m/d'] as $fmt) {
                            $d = DateTime::createFromFormat($fmt, $rawDt);
                            if ($d && $d->format($fmt) === $rawDt) {
                                $parsedDt = $d->format('Y-m-d');
                                break;
                            }
                        }
                        if ($parsedDt) {
                            $paidDate = $parsedDt;
                        } else {
                            $matchStatus = 'invalid';
                            $exceptionReason = 'Invalid transaction date format: ' . $rawDt;
                        }
                    } elseif ($safeStmtDate) {
                        $paidDate = $safeStmtDate;
                    } else {
                        $paidDate = date('Y-m-d');
                    }
                }

                // Duplicate Check in Current Batch & Previous Posted Batches
                if ($matchStatus !== 'invalid') {
                    $batchKey = $rawRef . '|' . $paidAmount . '|' . ($paidDate ?? '');
                    if (isset($seenInBatch[$batchKey])) {
                        $matchStatus = 'duplicate';
                        $exceptionReason = 'Duplicate bank reference transaction detected in this batch';
                    } else {
                        $seenInBatch[$batchKey] = true;

                        // Check previously posted bank rows
                        $dupStmt->bind_param('isds', $this->institutionId, $rawRef, $paidAmount, $paidDate);
                        $dupStmt->execute();
                        $dupRow = $dupStmt->get_result()->fetch_assoc();
                        if ($dupRow) {
                            $matchStatus = 'duplicate';
                            $exceptionReason = 'Transaction already posted in batch #' . $dupRow['batch_id'];
                        }
                    }
                }

                // Invoice Matching (if not already invalid or duplicate)
                if ($matchStatus !== 'invalid' && $matchStatus !== 'duplicate') {
                    $cleanRef = ltrim($rawRef, '#');
                    $intRef = is_numeric($cleanRef) ? (int)$cleanRef : -1;

                    $invStmt->bind_param('isii', $this->institutionId, $rawRef, $intRef, $intRef);
                    $invStmt->execute();
                    $invResult = $invStmt->get_result();

                    if ($invResult->num_rows === 0) {
                        $matchStatus = 'unmatched';
                        $exceptionReason = 'No matching invoice found for reference: ' . $rawRef;
                    } else {
                        $invoice = $invResult->fetch_assoc();
                        $matchedInvoiceId = (int)$invoice['id'];

                        if ($invoice['status'] === 'paid' || (float)$invoice['paid_amount'] >= (float)$invoice['total_amount']) {
                            $matchStatus = 'duplicate';
                            $exceptionReason = 'Invoice #' . $matchedInvoiceId . ' is already fully paid';
                        } else {
                            $outstanding = round((float)$invoice['total_amount'] - (float)$invoice['paid_amount'], 2);
                            if ($paidAmount > $outstanding) {
                                $matchStatus = 'invalid';
                                $exceptionReason = 'Overpayment: Paid amount (' . number_format($paidAmount, 2) . ') exceeds outstanding balance (' . number_format($outstanding, 2) . ')';
                            } elseif (abs($paidAmount - $outstanding) < 0.005) {
                                $matchStatus = 'matched';
                                $exceptionReason = null;
                            } else {
                                $matchStatus = 'partial';
                                $exceptionReason = 'Partial payment: Remaining balance will be ' . number_format($outstanding - $paidAmount, 2);
                            }
                        }
                    }
                }

                if (in_array($matchStatus, ['matched', 'partial'], true)) {
                    $matchedRows++;
                } else {
                    $exceptionRows++;
                }

                // Insert Row
                $rowStmt->bind_param(
                    'iiisdssiss',
                    $this->institutionId,
                    $batchId,
                    $rowNumber,
                    $rawRef,
                    $paidAmount,
                    $paidDate,
                    $rawPayload,
                    $matchedInvoiceId,
                    $matchStatus,
                    $exceptionReason
                );
                $rowStmt->execute();
            }

            fclose($handle);
            $rowStmt->close();
            $invStmt->close();
            $dupStmt->close();

            // 3. Update Batch Summary
            $updBatch = $this->conn->prepare("UPDATE fee_bank_scroll_batches
                SET total_rows = ?, matched_rows = ?, exception_rows = ?, status = 'reviewed'
                WHERE id = ? AND institution_id = ?");
            $updBatch->bind_param('iiiii', $totalRows, $matchedRows, $exceptionRows, $batchId, $this->institutionId);
            $updBatch->execute();
            $updBatch->close();

            $this->conn->commit();

            return [
                'status'         => 'success',
                'message'        => "Bank scroll uploaded successfully. Processed {$totalRows} rows ({$matchedRows} eligible, {$exceptionRows} exceptions).",
                'batch_id'       => $batchId,
                'total_rows'     => $totalRows,
                'matched_rows'   => $matchedRows,
                'exception_rows' => $exceptionRows
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if (is_resource($handle)) fclose($handle);
            error_log("uploadBankScroll exception: " . $e->getMessage());
            return ['status' => 'error', 'message' => 'Failed to process bank scroll: ' . $e->getMessage()];
        }
    }

    /**
     * Get paginated bank scroll batches for institution
     */
    public function getBankScrollBatches(int $limit = 20, int $offset = 0): array {
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);

        $totalStmt = $this->conn->prepare("SELECT COUNT(*) FROM fee_bank_scroll_batches WHERE institution_id = ?");
        $totalStmt->bind_param('i', $this->institutionId);
        $totalStmt->execute();
        $total = (int)$totalStmt->get_result()->fetch_row()[0];
        $totalStmt->close();

        $stmt = $this->conn->prepare("SELECT b.*, u.username as uploader_name, u.email as uploader_email
            FROM fee_bank_scroll_batches b
            LEFT JOIN users u ON b.uploaded_by = u.id
            WHERE b.institution_id = ?
            ORDER BY b.id DESC
            LIMIT ? OFFSET ?");
        $stmt->bind_param('iii', $this->institutionId, $limit, $offset);
        $stmt->execute();
        $batches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return [
            'total'   => $total,
            'limit'   => $limit,
            'offset'  => $offset,
            'batches' => $batches
        ];
    }

    /**
     * Get single batch metadata
     */
    public function getBankScrollBatchDetails(int $batchId): ?array {
        $stmt = $this->conn->prepare("SELECT b.*, u.username as uploader_name, u.email as uploader_email
            FROM fee_bank_scroll_batches b
            LEFT JOIN users u ON b.uploaded_by = u.id
            WHERE b.id = ? AND b.institution_id = ?
            LIMIT 1");
        $stmt->bind_param('ii', $batchId, $this->institutionId);
        $stmt->execute();
        $batch = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $batch;
    }

    /**
     * Get rows for a batch with optional status filter
     */
    public function getBankScrollBatchRows(int $batchId, ?string $statusFilter = null): array {
        $allowedStatuses = ['matched', 'partial', 'duplicate', 'unmatched', 'invalid', 'posted'];
        $whereSql = "r.institution_id = ? AND r.batch_id = ?";
        $params = [$this->institutionId, $batchId];
        $types = 'ii';

        if (!empty($statusFilter) && in_array($statusFilter, $allowedStatuses, true)) {
            $whereSql .= " AND r.match_status = ?";
            $params[] = $statusFilter;
            $types .= 's';
        }

        $sql = "SELECT r.*,
                    i.title as invoice_title, i.total_amount as invoice_total, i.paid_amount as invoice_paid, i.status as invoice_status,
                    s.name as student_name, s.roll_no as student_roll_no, s.class_name as student_class
                FROM fee_bank_scroll_rows r
                LEFT JOIN fee_invoices i ON r.matched_invoice_id = i.id AND i.institution_id = r.institution_id
                LEFT JOIN students s ON i.student_id = s.id AND s.institution_id = r.institution_id
                WHERE {$whereSql}
                ORDER BY r.row_number ASC";

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    /**
     * Post matched/partial rows through the existing payment pipeline (FeeService::recordPayment).
     * Automatically triggers Daybook BRV hooks and updates row match_status to 'posted'.
     * Idempotent: previously posted rows are skipped safely.
     */
    public function postBankScrollRows(int $batchId, array $rowIds = [], int $userId = 0, string $userEmail = '', array $institution = []): array {
        $batch = $this->getBankScrollBatchDetails($batchId);
        if (!$batch) {
            return ['status' => 'error', 'message' => 'Bank scroll batch not found or access denied.'];
        }

        // Determine candidate rows
        if (!empty($rowIds)) {
            $idPlaceholders = implode(',', array_fill(0, count($rowIds), '?'));
            $types = 'ii' . str_repeat('i', count($rowIds));
            $params = array_merge([$this->institutionId, $batchId], array_map('intval', $rowIds));
            $sql = "SELECT * FROM fee_bank_scroll_rows
                    WHERE institution_id = ? AND batch_id = ? AND id IN ({$idPlaceholders})
                    ORDER BY row_number ASC";
        } else {
            $sql = "SELECT * FROM fee_bank_scroll_rows
                    WHERE institution_id = ? AND batch_id = ? AND match_status IN ('matched', 'partial') AND posted_payment_id IS NULL
                    ORDER BY row_number ASC";
            $types = 'ii';
            $params = [$this->institutionId, $batchId];
        }

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $candidateRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (empty($candidateRows)) {
            return ['status' => 'error', 'message' => 'No eligible unposted rows found to process.'];
        }

        $postedCount = 0;
        $failedCount = 0;
        $skippedCount = 0;
        $errors = [];

        foreach ($candidateRows as $row) {
            $rowId = (int)$row['id'];
            $invoiceId = (int)($row['matched_invoice_id'] ?? 0);
            $amount = (float)($row['paid_amount'] ?? 0);
            $paidDate = $row['paid_date'] ?? date('Y-m-d');

            // Idempotency: Skip if already posted
            if ($row['match_status'] === 'posted' || !empty($row['posted_payment_id'])) {
                $skippedCount++;
                continue;
            }

            if (!in_array($row['match_status'], ['matched', 'partial'], true) || $invoiceId <= 0 || $amount <= 0) {
                $skippedCount++;
                continue;
            }

            // Post payment through centralized payment engine
            $payRes = $this->recordPayment($invoiceId, $amount, 'bank_transfer', $userId, $userEmail, $institution, $paidDate);

            if (($payRes['status'] ?? '') === 'success') {
                $paymentId = (int)($payRes['payment_id'] ?? 0);
                $updStmt = $this->conn->prepare("UPDATE fee_bank_scroll_rows
                    SET match_status = 'posted', posted_payment_id = ?, exception_reason = NULL
                    WHERE id = ? AND institution_id = ?");
                $updStmt->bind_param('iii', $paymentId, $rowId, $this->institutionId);
                $updStmt->execute();
                $updStmt->close();
                $postedCount++;
            } else {
                $failedCount++;
                $errMsg = $payRes['message'] ?? 'Payment record failed';
                $errors[] = "Row #{$row['row_number']} (Ref: {$row['reference_no']}): {$errMsg}";
                $updStmt = $this->conn->prepare("UPDATE fee_bank_scroll_rows
                    SET exception_reason = ?
                    WHERE id = ? AND institution_id = ?");
                $updStmt->bind_param('sii', $errMsg, $rowId, $this->institutionId);
                $updStmt->execute();
                $updStmt->close();
            }
        }

        // Reconcile batch posted_rows and status
        $statStmt = $this->conn->prepare("SELECT
            SUM(CASE WHEN match_status = 'posted' THEN 1 ELSE 0 END) as posted_count,
            SUM(CASE WHEN match_status IN ('matched', 'partial') THEN 1 ELSE 0 END) as remaining_matched
            FROM fee_bank_scroll_rows
            WHERE batch_id = ? AND institution_id = ?");
        $statStmt->bind_param('ii', $batchId, $this->institutionId);
        $statStmt->execute();
        $batchStats = $statStmt->get_result()->fetch_assoc();
        $statStmt->close();

        $totalPosted = (int)($batchStats['posted_count'] ?? 0);
        $remainingMatched = (int)($batchStats['remaining_matched'] ?? 0);
        $newStatus = ($remainingMatched === 0 && $totalPosted > 0) ? 'posted' : 'reviewed';

        $batchUpd = $this->conn->prepare("UPDATE fee_bank_scroll_batches
            SET posted_rows = ?, status = ?
            WHERE id = ? AND institution_id = ?");
        $batchUpd->bind_param('isii', $totalPosted, $newStatus, $batchId, $this->institutionId);
        $batchUpd->execute();
        $batchUpd->close();

        return [
            'status'        => 'success',
            'message'       => "Batch reconciliation processed: {$postedCount} posted, {$failedCount} failed, {$skippedCount} skipped.",
            'posted_count'  => $postedCount,
            'failed_count'  => $failedCount,
            'skipped_count' => $skippedCount,
            'errors'        => $errors
        ];
    }

    /**
     * Export exception rows as a CSV string
     */
    public function exportBankScrollExceptions(int $batchId): ?string {
        $batch = $this->getBankScrollBatchDetails($batchId);
        if (!$batch) {
            return null;
        }

        $stmt = $this->conn->prepare("SELECT row_number, reference_no, paid_amount, paid_date, match_status, exception_reason
            FROM fee_bank_scroll_rows
            WHERE batch_id = ? AND institution_id = ? AND match_status IN ('unmatched', 'duplicate', 'invalid')
            ORDER BY row_number ASC");
        $stmt->bind_param('ii', $batchId, $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $output = fopen('php://temp', 'r+');
        fputcsv($output, ['Row Number', 'Reference Number', 'Paid Amount', 'Paid Date', 'Status', 'Exception Reason']);

        $sanitize = function($val) {
            $str = (string)$val;
            if (preg_match('/^[=\+\-\@\t\r]/', $str)) {
                $str = "'" . $str;
            }
            return $str;
        };

        foreach ($rows as $r) {
            fputcsv($output, [
                $r['row_number'],
                $sanitize($r['reference_no'] ?? ''),
                number_format((float)$r['paid_amount'], 2, '.', ''),
                $r['paid_date'] ?? 'N/A',
                strtoupper($r['match_status']),
                $sanitize($r['exception_reason'] ?? '')
            ]);
        }

        rewind($output);
        $csvContent = stream_get_contents($output);
        fclose($output);

        return $csvContent;
    }

    /**
     * FoxPro Phase 6.3: Cross-Module Finance Overview & Rollup
     */
    public static function getFinanceOverviewReport(mysqli $conn, int $institutionId, array $filters = []): array {
        require_once __DIR__ . '/FinanceOverviewService.php';
        $svc = new FinanceOverviewService($conn, $institutionId);
        return $svc->getFinanceOverviewReport($filters);
    }
}
