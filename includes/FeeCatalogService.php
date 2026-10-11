<?php
/**
 * FeeCatalogService - Fee Categories, Fee Heads, and Fee Structures Catalog Service
 * ScholarAIMS ERP Finance Module
 *
 * Handles:
 * - Fee Category Classification and display metadata (Tuition, Auxiliary, Board)
 * - Fee Heads catalog retrieval, creation, and system defaults seeding
 * - Fee Structures CRUD, multi-tenant isolation, transactions, and admin audit logging
 */

require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/AcademicClassService.php';

class FeeCatalogService {
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    /**
     * Centralized Category Classification for Fee Heads & Titles
     * Inspired by FoxPro ERP fee classifications (Tuition, Auxiliary, SBTE/Board)
     */
    public static function classifyFeeCategory(string $title): string {
        $rawTitle = strtolower(trim($title));
        if (preg_match('/(sbte|board|exam|supplementary|scrutiny|repeat|admit)/i', $rawTitle)) {
            return 'sbte_board';
        } elseif (preg_match('/(lib|lab|uniform|prospectus|convocation|project|visit|id[_\s-]?card|penalty|fine|readm|admission|transfer|lifecycle|development|sports)/i', $rawTitle)) {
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

    /**
     * Get Fee Structures
     */
    public function getFeeStructures(): array {
        $structures = [];
        $q = "SELECT fs.*, d.name as dept_name, t.name as tech_name,
                     fh.head_code AS fee_head_code, fh.title AS fee_head_title,
                     fh.category_type AS fee_head_category
              FROM fee_structures fs
              LEFT JOIN fee_heads fh ON fh.id = fs.fee_head_id AND fh.institution_id = fs.institution_id
              LEFT JOIN departments d ON fs.department_id = d.id AND d.institution_id = fs.institution_id
              LEFT JOIN technologies t ON fs.technology_id = t.id AND EXISTS (
                  SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = fs.institution_id
              )
              WHERE fs.institution_id = ?
                AND UPPER(COALESCE(NULLIF(fs.category, ''), 'GENERAL')) NOT IN ('TUITION', 'SCHOLARSHIP')
              ORDER BY fs.sort_order ASC, fs.id DESC";
        $stmt = $this->conn->prepare($q);
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) $structures[] = $r;
        $stmt->close();
        return $structures;
    }

    public function getOneOffTemplateAmount(array $titleNeedles, array $categories = [], ?float $fallback = null): ?float {
        $where = ["fs.institution_id = ?", "fs.is_active = 1"];
        $types = "i";
        $params = [$this->institutionId];

        $titleNeedles = array_values(array_filter(array_map('trim', $titleNeedles), static fn($v) => $v !== ''));
        if (!empty($titleNeedles)) {
            $parts = [];
            foreach ($titleNeedles as $needle) {
                $parts[] = "LOWER(fs.title) LIKE ?";
                $types .= "s";
                $params[] = '%' . strtolower($needle) . '%';
            }
            $where[] = '(' . implode(' AND ', $parts) . ')';
        }

        $categories = array_values(array_filter(array_map('trim', $categories), static fn($v) => $v !== ''));
        if (!empty($categories)) {
            $where[] = "UPPER(COALESCE(NULLIF(fs.category, ''), 'GENERAL')) IN (" . implode(',', array_fill(0, count($categories), '?')) . ")";
            foreach ($categories as $category) {
                $types .= "s";
                $params[] = strtoupper($category);
            }
        }

        $sql = "SELECT fs.amount FROM fee_structures fs WHERE " . implode(' AND ', $where) . " ORDER BY fs.sort_order ASC, fs.id DESC LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return $fallback;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (float)$row['amount'] : $fallback;
    }

    /**
     * Save Fee Structure
     */
    public function saveStructure(string $title, float $amount, string $frequency, ?string $className, ?int $deptId, ?int $techId, string $userEmail, string $category = 'General', string $description = '', ?int $feeHeadId = null): array {
        if (empty($title) || strlen($title) > 255) {
            return ['status' => 'error', 'message' => 'Fee title is required (max 255 chars)'];
        }
        if ($amount <= 0 || $amount > 10000000) {
            return ['status' => 'error', 'message' => 'Amount must be between 0 and 10,000,000'];
        }
        $frequency = $frequency === 'one_time' ? 'one-time' : $frequency;
        if (!in_array($frequency, ['monthly', 'yearly', 'one-time'], true)) {
            return ['status' => 'error', 'message' => 'Invalid frequency'];
        }
        if ($feeHeadId !== null && !$this->feeHeadBelongsToInstitution($feeHeadId)) {
            return ['status' => 'error', 'message' => 'Invalid fee head selected'];
        }
        if ($className !== null && trim($className) !== '') {
            $classResolution = (new AcademicClassService($this->conn, $this->institutionId))->resolveForWrite($className);
            if (!$classResolution['valid']) {
                return ['status' => 'error', 'message' => $classResolution['message']];
            }
            $className = $classResolution['class_name'];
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

            $stmt = $this->conn->prepare("INSERT INTO fee_structures (institution_id, fee_head_id, title, amount, frequency, class_name, department_id, technology_id, category, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iisdssiiss", $this->institutionId, $feeHeadId, $title, $amount, $frequency, $className, $deptId, $techId, $category, $description);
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
    public function updateStructure(int $id, string $title, float $amount, string $frequency, string $category, string $description, ?string $className, ?int $deptId, ?int $techId, string $userEmail, ?int $feeHeadId = null): array {
        if ($id <= 0) return ['status' => 'error', 'message' => 'Invalid structure ID'];
        if (empty($title) || strlen($title) > 255) return ['status' => 'error', 'message' => 'Fee title is required (max 255 chars)'];
        if ($amount <= 0 || $amount > 10000000) return ['status' => 'error', 'message' => 'Amount must be between 0 and 10,000,000'];
        $frequency = $frequency === 'one_time' ? 'one-time' : $frequency;
        if (!in_array($frequency, ['monthly', 'yearly', 'one-time'], true)) return ['status' => 'error', 'message' => 'Invalid frequency'];
        if ($feeHeadId !== null && !$this->feeHeadBelongsToInstitution($feeHeadId)) {
            return ['status' => 'error', 'message' => 'Invalid fee head selected'];
        }
        if ($className !== null && trim($className) !== '') {
            $classResolution = (new AcademicClassService($this->conn, $this->institutionId))->resolveForWrite($className);
            if (!$classResolution['valid']) {
                return ['status' => 'error', 'message' => $classResolution['message']];
            }
            $className = $classResolution['class_name'];
        }

        $this->conn->begin_transaction();
        try {
            $target = $this->conn->prepare("SELECT id FROM fee_structures WHERE id = ? AND institution_id = ? FOR UPDATE");
            $target->bind_param("ii", $id, $this->institutionId);
            $target->execute();
            $targetExists = $target->get_result()->num_rows > 0;
            $target->close();
            if (!$targetExists) {
                throw new Exception('Fee structure not found');
            }

            $chk = $this->conn->prepare("SELECT id FROM fee_structures WHERE institution_id = ? AND title = ? AND id != ? FOR UPDATE");
            $chk->bind_param("isi", $this->institutionId, $title, $id);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $chk->close();
                throw new Exception("Another fee structure with title '$title' already exists.");
            }
            $chk->close();

            $stmt = $this->conn->prepare("UPDATE fee_structures SET fee_head_id=?, title=?, amount=?, frequency=?, class_name=?, department_id=?, technology_id=?, category=?, description=? WHERE id=? AND institution_id=?");
            $stmt->bind_param("isdssiissii", $feeHeadId, $title, $amount, $frequency, $className, $deptId, $techId, $category, $description, $id, $this->institutionId);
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
        $titleRow = $get_title->get_result()->fetch_assoc();
        $get_title->close();
        if (!$titleRow) {
            return ['status' => 'error', 'message' => 'Fee structure not found'];
        }
        $st_title = $titleRow['title'];

        $stmt = $this->conn->prepare("DELETE FROM fee_structures WHERE id=? AND institution_id=?");
        $stmt->bind_param("ii", $id, $this->institutionId);
        if ($stmt->execute() && $stmt->affected_rows === 1) {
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
        $success = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();
        return $success ? ['status' => 'success'] : ['status' => 'error', 'message' => 'Failed to toggle status'];
    }

    private function feeHeadBelongsToInstitution(int $feeHeadId): bool {
        if ($feeHeadId <= 0) return false;
        $stmt = $this->conn->prepare('SELECT id FROM fee_heads WHERE id = ? AND institution_id = ? AND is_active = 1');
        if (!$stmt) return false;
        $stmt->bind_param('ii', $feeHeadId, $this->institutionId);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows === 1;
        $stmt->close();
        return $exists;
    }
}
