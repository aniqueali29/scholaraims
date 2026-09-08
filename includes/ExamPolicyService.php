<?php
/**
 * ScholarAIMS - Configurable Examination Policy Service
 *
 * Handles board/institution exam policy settings and mark compilation without
 * hard-coding one board's ratios or grace-mark rules.
 */

class ExamPolicyService {
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    public function savePolicy(array $data): array {
        $name = trim((string)($data['name'] ?? 'Default Exam Policy'));
        $boardLabel = trim((string)($data['board_label'] ?? 'Examination Board'));
        $resultLabel = trim((string)($data['result_label'] ?? 'Result'));
        $passPercentage = max(0, min(100, (float)($data['pass_percentage'] ?? 40)));
        $graceMarksLimit = max(0, (float)($data['grace_marks_limit'] ?? 0));
        $isDefault = !empty($data['is_default']) ? 1 : 0;
        $isActive = array_key_exists('is_active', $data) ? (!empty($data['is_active']) ? 1 : 0) : 1;
        $components = array_values($data['components'] ?? []);
        $clearanceRules = array_values($data['clearance_rules'] ?? []);
        $policyId = (int)($data['id'] ?? ($data['policy_id'] ?? 0));

        if ($name === '' || $boardLabel === '' || $resultLabel === '') {
            return ['success' => false, 'message' => 'Policy name, board label, and result label are required.'];
        }

        if (empty($components)) {
            return ['success' => false, 'message' => 'At least one mark component is required.'];
        }

        $weightTotal = 0.0;
        foreach ($components as $component) {
            $weightTotal += (float)($component['weight_percentage'] ?? 0);
        }
        if (abs($weightTotal - 100.0) > 0.01) {
            return ['success' => false, 'message' => 'Component weights must total 100%.'];
        }

        try {
            $this->conn->begin_transaction();

            if ($isDefault) {
                $stmt = $this->conn->prepare("UPDATE exam_policies SET is_default = 0 WHERE institution_id = ?");
                $stmt->bind_param('i', $this->institutionId);
                $stmt->execute();
                $stmt->close();
            }

            if ($policyId > 0) {
                $stmt = $this->conn->prepare("UPDATE exam_policies SET name = ?, board_label = ?, result_label = ?, pass_percentage = ?, grace_marks_limit = ?, is_default = ?, is_active = ? WHERE id = ? AND institution_id = ?");
                $stmt->bind_param('sssddiiii', $name, $boardLabel, $resultLabel, $passPercentage, $graceMarksLimit, $isDefault, $isActive, $policyId, $this->institutionId);
                $stmt->execute();
                if ($stmt->affected_rows < 0) {
                    throw new RuntimeException($stmt->error ?: 'Failed to update exam policy.');
                }
                $stmt->close();
            } else {
                $stmt = $this->conn->prepare("INSERT INTO exam_policies (institution_id, name, board_label, result_label, pass_percentage, grace_marks_limit, is_default, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param('isssddii', $this->institutionId, $name, $boardLabel, $resultLabel, $passPercentage, $graceMarksLimit, $isDefault, $isActive);
                $stmt->execute();
                $policyId = (int)$this->conn->insert_id;
                $stmt->close();
            }

            $stmt = $this->conn->prepare("DELETE FROM exam_policy_components WHERE policy_id = ? AND institution_id = ?");
            $stmt->bind_param('ii', $policyId, $this->institutionId);
            $stmt->execute();
            $stmt->close();

            $stmt = $this->conn->prepare("INSERT INTO exam_policy_components (policy_id, institution_id, component_key, label, weight_percentage, max_marks, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)");
            foreach ($components as $idx => $component) {
                $key = trim((string)($component['component_key'] ?? 'component_' . ($idx + 1)));
                $label = trim((string)($component['label'] ?? ucfirst(str_replace('_', ' ', $key))));
                $weight = (float)($component['weight_percentage'] ?? 0);
                $maxMarks = max(0.01, (float)($component['max_marks'] ?? 100));
                $sortOrder = (int)($component['sort_order'] ?? ($idx + 1));
                $stmt->bind_param('iissddi', $policyId, $this->institutionId, $key, $label, $weight, $maxMarks, $sortOrder);
                $stmt->execute();
            }
            $stmt->close();

            $stmt = $this->conn->prepare("DELETE FROM admit_card_clearance_rules WHERE policy_id = ? AND institution_id = ?");
            $stmt->bind_param('ii', $policyId, $this->institutionId);
            $stmt->execute();
            $stmt->close();

            if (!empty($clearanceRules)) {
                $stmt = $this->conn->prepare("INSERT INTO admit_card_clearance_rules (institution_id, policy_id, rule_group, fee_head_label, fee_plan_item_id, required_status, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)");
                foreach ($clearanceRules as $rule) {
                    $group = trim((string)($rule['rule_group'] ?? 'default'));
                    $feeHead = trim((string)($rule['fee_head_label'] ?? ''));
                    if ($feeHead === '') {
                        continue;
                    }
                    $feePlanItemId = !empty($rule['fee_plan_item_id']) ? (int)$rule['fee_plan_item_id'] : null;
                    $requiredStatus = in_array(($rule['required_status'] ?? 'zero_balance'), ['paid', 'not_overdue', 'zero_balance'], true)
                        ? (string)$rule['required_status']
                        : 'zero_balance';
                    $ruleActive = array_key_exists('is_active', $rule) ? (!empty($rule['is_active']) ? 1 : 0) : 1;
                    $stmt->bind_param('iissisi', $this->institutionId, $policyId, $group, $feeHead, $feePlanItemId, $requiredStatus, $ruleActive);
                    $stmt->execute();
                }
                $stmt->close();
            }

            $this->conn->commit();
            return ['success' => true, 'id' => $policyId, 'policy_id' => $policyId];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getDefaultPolicy(): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM exam_policies WHERE institution_id = ? AND is_active = 1 ORDER BY is_default DESC, id ASC LIMIT 1");
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $policy = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$policy) {
            return null;
        }

        $policy['components'] = $this->getComponents((int)$policy['id']);
        $policy['clearance_rules'] = $this->getClearanceRules((int)$policy['id']);
        return $policy;
    }

    /**
     * Get all active policies for the tenant
     */
    public function getAllPolicies(): array {
        $stmt = $this->conn->prepare("SELECT * FROM exam_policies WHERE institution_id = ? AND is_active = 1 ORDER BY is_default DESC, name ASC");
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($rows as &$row) {
            $row['components'] = $this->getComponents((int)$row['id']);
            $row['clearance_rules'] = $this->getClearanceRules((int)$row['id']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Get single policy by ID
     */
    public function getPolicyById(int $policyId): ?array {
        return $this->getPolicy($policyId);
    }

    /**
     * Standard exam policy presets
     */
    public static function getPresets(): array {
        return [
            'sessional_board_20_80' => [
                'name' => 'Sessional (20%) + Board Exam (80%)',
                'board_label' => 'Board Exam',
                'result_label' => 'Final Result',
                'pass_percentage' => 40.00,
                'grace_marks_limit' => 5.00,
                'components' => [
                    [
                        'component_key' => 'sessional',
                        'label' => 'Sessional Marks',
                        'weight_percentage' => 20.00,
                        'max_marks' => 100.00,
                        'sort_order' => 1
                    ],
                    [
                        'component_key' => 'board',
                        'label' => 'Board Exam Marks',
                        'weight_percentage' => 80.00,
                        'max_marks' => 100.00,
                        'sort_order' => 2
                    ],
                ]
            ],
            'practical_theory_40_60' => [
                'name' => 'Practical (40%) + Theory (60%)',
                'board_label' => 'Board Exam',
                'result_label' => 'Final Result',
                'pass_percentage' => 40.00,
                'grace_marks_limit' => 5.00,
                'components' => [
                    [
                        'component_key' => 'practical',
                        'label' => 'Practical Marks',
                        'weight_percentage' => 40.00,
                        'max_marks' => 100.00,
                        'sort_order' => 1
                    ],
                    [
                        'component_key' => 'theory',
                        'label' => 'Theory Marks',
                        'weight_percentage' => 60.00,
                        'max_marks' => 100.00,
                        'sort_order' => 2
                    ],
                ]
            ],
            'equal_split_50_50' => [
                'name' => 'Internal (50%) + External (50%)',
                'board_label' => 'Board Exam',
                'result_label' => 'Final Result',
                'pass_percentage' => 40.00,
                'grace_marks_limit' => 0.00,
                'components' => [
                    [
                        'component_key' => 'internal',
                        'label' => 'Internal Assessment',
                        'weight_percentage' => 50.00,
                        'max_marks' => 100.00,
                        'sort_order' => 1
                    ],
                    [
                        'component_key' => 'external',
                        'label' => 'External Exam',
                        'weight_percentage' => 50.00,
                        'max_marks' => 100.00,
                        'sort_order' => 2
                    ],
                ]
            ]
        ];
    }

    /**
     * Ensure at least one default policy exists for the tenant
     */
    public function ensureDefaultPolicy(): array {
        $existing = $this->getDefaultPolicy();
        if ($existing) {
            return $existing;
        }

        $presets = self::getPresets();
        $defaultPreset = $presets['sessional_board_20_80'];
        $defaultPreset['is_default'] = 1;
        $defaultPreset['is_active'] = 1;

        $res = $this->savePolicy($defaultPreset);
        if ($res['success'] && !empty($res['id'])) {
            return $this->getPolicy((int)$res['id']) ?? [];
        }

        return [];
    }

    /**
     * Resolve the institution-specific board label with default fallback
     */
    public function getBoardLabel(): string {
        $policy = $this->getDefaultPolicy();
        $label = trim((string)($policy['board_label'] ?? ''));
        return ($label !== '') ? $label : 'Board';
    }

    /**
     * Static helper to resolve institution board label
     */
    public static function resolveBoardLabel(mysqli $conn, int $institutionId): string {
        $service = new self($conn, $institutionId);
        return $service->getBoardLabel();
    }

    public function compileMarks(array $marksByComponent, ?int $policyId = null): array {
        $policy = $policyId ? $this->getPolicy($policyId) : $this->getDefaultPolicy();
        if (!$policy) {
            return ['success' => false, 'message' => 'No active exam policy found.'];
        }

        $weightedMarks = 0.0;
        $missing = [];

        foreach ($policy['components'] as $component) {
            $key = (string)$component['component_key'];
            if (!array_key_exists($key, $marksByComponent)) {
                $missing[] = $key;
                continue;
            }

            $raw = max(0, min((float)$component['max_marks'], (float)$marksByComponent[$key]));
            $percentage = ($raw / (float)$component['max_marks']) * 100;
            $weightedMarks += $percentage * ((float)$component['weight_percentage'] / 100);
        }

        if (!empty($missing)) {
            return ['success' => false, 'message' => 'Missing marks for components: ' . implode(', ', $missing)];
        }

        $passPercentage = (float)$policy['pass_percentage'];
        $graceLimit = (float)$policy['grace_marks_limit'];
        $neededGrace = max(0, $passPercentage - $weightedMarks);
        $graceAwarded = ($neededGrace > 0 && $neededGrace <= $graceLimit) ? $neededGrace : 0.0;
        $finalPercentage = min(100.0, $weightedMarks + $graceAwarded);

        return [
            'success' => true,
            'policy_id' => (int)$policy['id'],
            'board_label' => $policy['board_label'],
            'result_label' => $policy['result_label'],
            'weighted_percentage' => round($weightedMarks, 2),
            'grace_awarded' => round($graceAwarded, 2),
            'final_percentage' => round($finalPercentage, 2),
            'status' => $finalPercentage + 0.0001 >= $passPercentage ? 'pass' : 'fail',
        ];
    }

    public function checkAdmitCardEligibility(int $studentId, ?int $policyId = null): array {
        if ($studentId <= 0) {
            return ['success' => false, 'eligible' => false, 'message' => 'Invalid student selected.'];
        }

        $studentStmt = $this->conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ? LIMIT 1");
        $studentStmt->bind_param('ii', $studentId, $this->institutionId);
        $studentStmt->execute();
        $studentExists = (bool)$studentStmt->get_result()->fetch_assoc();
        $studentStmt->close();

        if (!$studentExists) {
            return ['success' => false, 'eligible' => false, 'message' => 'Student not found for this institution.'];
        }

        $policy = $policyId ? $this->getPolicy($policyId) : $this->getDefaultPolicy();
        if (!$policy) {
            return ['success' => false, 'eligible' => false, 'message' => 'No active exam policy found.'];
        }

        $blocked = [];
        foreach ($policy['clearance_rules'] as $rule) {
            $check = $this->checkClearanceRule($studentId, $rule);
            if (!$check['passed']) {
                $blocked[] = $check['reason'];
            }
        }

        return [
            'success' => true,
            'eligible' => empty($blocked),
            'policy_id' => (int)$policy['id'],
            'board_label' => $policy['board_label'],
            'blocked_reasons' => $blocked,
        ];
    }

    private function getPolicy(int $policyId): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM exam_policies WHERE id = ? AND institution_id = ? AND is_active = 1 LIMIT 1");
        $stmt->bind_param('ii', $policyId, $this->institutionId);
        $stmt->execute();
        $policy = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$policy) {
            return null;
        }

        $policy['components'] = $this->getComponents($policyId);
        $policy['clearance_rules'] = $this->getClearanceRules($policyId);
        return $policy;
    }

    private function getComponents(int $policyId): array {
        $stmt = $this->conn->prepare("SELECT * FROM exam_policy_components WHERE policy_id = ? AND institution_id = ? ORDER BY sort_order ASC, id ASC");
        $stmt->bind_param('ii', $policyId, $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    private function getClearanceRules(int $policyId): array {
        $stmt = $this->conn->prepare("SELECT * FROM admit_card_clearance_rules WHERE policy_id = ? AND institution_id = ? AND is_active = 1 ORDER BY id ASC");
        $stmt->bind_param('ii', $policyId, $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    private function checkClearanceRule(int $studentId, array $rule): array {
        $feePlanItemId = !empty($rule['fee_plan_item_id']) ? (int)$rule['fee_plan_item_id'] : null;
        $feeHeadLabel = trim((string)($rule['fee_head_label'] ?? ''));
        $requiredStatus = (string)($rule['required_status'] ?? 'zero_balance');

        if ($feePlanItemId) {
            $stmt = $this->conn->prepare("
                SELECT COUNT(*) AS invoice_count,
                       COALESCE(SUM(GREATEST(0, i.total_amount - i.paid_amount - COALESCE(i.discount_amount, 0))), 0) AS outstanding,
                       COALESCE(SUM(CASE WHEN i.due_date < CURDATE() AND GREATEST(0, i.total_amount - i.paid_amount - COALESCE(i.discount_amount, 0)) > 0 THEN 1 ELSE 0 END), 0) AS overdue_count,
                       COALESCE(SUM(CASE WHEN i.status = 'paid' OR GREATEST(0, i.total_amount - i.paid_amount - COALESCE(i.discount_amount, 0)) <= 0 THEN 1 ELSE 0 END), 0) AS paid_count
                FROM fee_invoices i
                INNER JOIN fee_plan_items fpi ON fpi.plan_id = i.fee_plan_id AND fpi.id = ?
                INNER JOIN fee_plans fp ON fp.id = fpi.plan_id AND fp.institution_id = i.institution_id
                WHERE i.institution_id = ? AND i.student_id = ?
            ");
            $stmt->bind_param('iii', $feePlanItemId, $this->institutionId, $studentId);
        } else {
            $like = '%' . $feeHeadLabel . '%';
            $stmt = $this->conn->prepare("
                SELECT COUNT(*) AS invoice_count,
                       COALESCE(SUM(GREATEST(0, total_amount - paid_amount - COALESCE(discount_amount, 0))), 0) AS outstanding,
                       COALESCE(SUM(CASE WHEN due_date < CURDATE() AND GREATEST(0, total_amount - paid_amount - COALESCE(discount_amount, 0)) > 0 THEN 1 ELSE 0 END), 0) AS overdue_count,
                       COALESCE(SUM(CASE WHEN status = 'paid' OR GREATEST(0, total_amount - paid_amount - COALESCE(discount_amount, 0)) <= 0 THEN 1 ELSE 0 END), 0) AS paid_count
                FROM fee_invoices
                WHERE institution_id = ? AND student_id = ? AND title LIKE ?
            ");
            $stmt->bind_param('iis', $this->institutionId, $studentId, $like);
        }

        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $invoiceCount = (int)($row['invoice_count'] ?? 0);
        $outstanding = round((float)($row['outstanding'] ?? 0), 2);
        $overdueCount = (int)($row['overdue_count'] ?? 0);
        $paidCount = (int)($row['paid_count'] ?? 0);
        $label = $feeHeadLabel !== '' ? $feeHeadLabel : 'Fee clearance';

        $passed = match ($requiredStatus) {
            'paid' => $invoiceCount > 0 && $paidCount === $invoiceCount,
            'not_overdue' => $invoiceCount > 0 && $overdueCount === 0,
            default => $invoiceCount > 0 && $outstanding <= 0.0,
        };

        return [
            'passed' => $passed,
            'reason' => $passed ? '' : "{$label} is not cleared.",
        ];
    }
}
