<?php
require_once __DIR__ . '/AcademicShiftService.php';
/**
 * ScholarAIMS - Configurable Examination Policy Service
 *
 * Handles board/institution exam policy settings and mark compilation without
 * hard-coding one board's ratios or grace-mark rules.
 */

require_once __DIR__ . '/FeeReportService.php';
require_once __DIR__ . '/AuditEventService.php';

class ExamPolicyService {
    private mysqli $conn;
    private int $institutionId;
    private int $actorUserId;

    public function __construct(mysqli $conn, int $institutionId, int $actorUserId = 0) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->actorUserId = $actorUserId;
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
                    if ($feePlanItemId !== null) {
                        $itemCheck = $this->conn->prepare("SELECT fpi.id FROM fee_plan_items fpi JOIN fee_plans fp ON fp.id = fpi.plan_id WHERE fpi.id = ? AND fp.institution_id = ? LIMIT 1");
                        $itemCheck->bind_param('ii', $feePlanItemId, $this->institutionId);
                        $itemCheck->execute();
                        $ownsItem = (bool)$itemCheck->get_result()->fetch_assoc();
                        $itemCheck->close();
                        if (!$ownsItem) {
                            throw new RuntimeException('A clearance rule references a fee package item outside this institution.');
                        }
                    }
                    $requiredStatus = in_array(($rule['required_status'] ?? 'zero_balance'), ['paid', 'not_overdue', 'zero_balance'], true)
                        ? (string)$rule['required_status']
                        : 'zero_balance';
                    $ruleActive = array_key_exists('is_active', $rule) ? (!empty($rule['is_active']) ? 1 : 0) : 1;
                    $stmt->bind_param('iissisi', $this->institutionId, $policyId, $group, $feeHead, $feePlanItemId, $requiredStatus, $ruleActive);
                    $stmt->execute();
                }
                $stmt->close();
            }

            $auditRecorded = (new AuditEventService($this->conn))->record([
                'institution_id' => $this->institutionId,
                'actor_user_id' => $this->actorUserId,
                'actor_category' => $this->actorUserId > 0 ? null : 'system',
                'actor_name' => $this->actorUserId > 0 ? null : 'System',
                'actor_role' => $this->actorUserId > 0 ? null : 'system',
                'action_code' => !empty($data['id']) || !empty($data['policy_id']) ? 'EXAM_POLICY_UPDATED' : 'EXAM_POLICY_CREATED',
                'module' => 'examination',
                'target_type' => 'exam_policy',
                'target_id' => (string)$policyId,
                'target_label' => $name,
                'severity' => 'notice',
                'summary' => 'Examination policy saved.',
                'metadata' => [
                    'component_count' => count($components),
                    'clearance_rule_count' => count($clearanceRules),
                    'is_default' => (bool)$isDefault,
                    'is_active' => (bool)$isActive,
                ],
            ]);
            if (!$auditRecorded) throw new RuntimeException('Exam policy was not saved because audit evidence was unavailable.');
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
        if (empty($policy['clearance_rules'])) {
            return ['success' => false, 'eligible' => false, 'message' => 'No active admit-card clearance rules are configured.'];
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
        $metrics = $this->getClearanceRuleMetrics($rule, null, $studentId);
        return $this->evaluateClearanceMetric($rule, $metrics[$studentId] ?? []);
    }

    private function evaluateClearanceMetric(array $rule, array $metric): array {
        $chargeCount = (int)($metric['charge_count'] ?? 0);
        $outstanding = round((float)($metric['outstanding'] ?? 0), 2);
        $overdueCount = (int)($metric['overdue_count'] ?? 0);
        $paidCount = (int)($metric['paid_count'] ?? 0);
        $requiredStatus = (string)($rule['required_status'] ?? 'zero_balance');
        $label = trim((string)($rule['fee_head_label'] ?? '')) ?: 'Fee clearance';
        $passed = match ($requiredStatus) {
            'paid' => $chargeCount > 0 && $paidCount === $chargeCount,
            'not_overdue' => $chargeCount > 0 && $overdueCount === 0,
            default => $chargeCount > 0 && $outstanding <= 0.005,
        };

        return [
            'passed' => $passed,
            'reason' => $passed ? '' : ($chargeCount === 0 ? "{$label} has no matching charge record." : "{$label} is not cleared."),
            'charge_count' => $chargeCount,
            'outstanding' => $outstanding,
            'overdue_count' => $overdueCount,
            'paid_count' => $paidCount,
        ];
    }

    private function getClearanceRuleMetrics(array $rule, ?int $sessionId = null, ?int $studentId = null): array {
        $feePlanItemId = !empty($rule['fee_plan_item_id']) ? (int)$rule['fee_plan_item_id'] : 0;
        $feeHeadLabel = substr(trim((string)($rule['fee_head_label'] ?? '')), 0, 120);
        if ($feePlanItemId > 0) {
            $where = ['fii.institution_id = ?', 'i.institution_id = ?', 'fpi.id = ?'];
            $params = [$this->institutionId, $this->institutionId, $feePlanItemId];
            $types = 'iii';
            if ($sessionId !== null && $sessionId > 0) {
                $where[] = 'i.session_id = ?';
                $params[] = $sessionId;
                $types .= 'i';
            }
            if ($studentId !== null && $studentId > 0) {
                $where[] = 'i.student_id = ?';
                $params[] = $studentId;
                $types .= 'i';
            }
            $sql = "
                SELECT i.student_id, COUNT(*) AS charge_count,
                       COALESCE(SUM(CASE WHEN i.status = 'exempted' THEN 0 ELSE GREATEST(0, fii.amount - fii.discount_amount - fii.paid_amount) END), 0) AS outstanding,
                       COALESCE(SUM(CASE WHEN i.status <> 'exempted' AND i.due_date < CURDATE() AND GREATEST(0, fii.amount - fii.discount_amount - fii.paid_amount) > 0.005 THEN 1 ELSE 0 END), 0) AS overdue_count,
                       COALESCE(SUM(CASE WHEN i.status = 'exempted' OR GREATEST(0, fii.amount - fii.discount_amount - fii.paid_amount) <= 0.005 THEN 1 ELSE 0 END), 0) AS paid_count
                FROM fee_invoice_items fii
                JOIN fee_invoices i ON i.id = fii.invoice_id AND i.institution_id = fii.institution_id
                JOIN fee_plan_items fpi ON fpi.id = fii.fee_plan_item_id
                JOIN fee_plans fp ON fp.id = fpi.plan_id AND fp.institution_id = i.institution_id
                WHERE " . implode(' AND ', $where) . "
                  AND i.status <> 'cancelled'
                GROUP BY i.student_id";
        } else {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $feeHeadLabel) . '%';
            $itemWhere = ['fii.institution_id = ?', 'i.institution_id = ?', 'fii.fee_head_title LIKE ?'];
            $itemParams = [$this->institutionId, $this->institutionId, $like];
            $itemTypes = 'iis';
            $legacyWhere = ['i.institution_id = ?', 'i.title LIKE ?', 'NOT EXISTS (SELECT 1 FROM fee_invoice_items x WHERE x.invoice_id = i.id AND x.institution_id = i.institution_id)'];
            $legacyParams = [$this->institutionId, $like];
            $legacyTypes = 'is';
            if ($sessionId !== null && $sessionId > 0) {
                $itemWhere[] = 'i.session_id = ?';
                $itemParams[] = $sessionId;
                $itemTypes .= 'i';
                $legacyWhere[] = 'i.session_id = ?';
                $legacyParams[] = $sessionId;
                $legacyTypes .= 'i';
            }
            if ($studentId !== null && $studentId > 0) {
                $itemWhere[] = 'i.student_id = ?';
                $itemParams[] = $studentId;
                $itemTypes .= 'i';
                $legacyWhere[] = 'i.student_id = ?';
                $legacyParams[] = $studentId;
                $legacyTypes .= 'i';
            }
            $params = array_merge($itemParams, $legacyParams);
            $types = $itemTypes . $legacyTypes;
            $sql = "
                SELECT charges.student_id, COUNT(*) AS charge_count,
                       COALESCE(SUM(charges.balance), 0) AS outstanding,
                       COALESCE(SUM(CASE WHEN charges.due_date < CURDATE() AND charges.balance > 0.005 THEN 1 ELSE 0 END), 0) AS overdue_count,
                       COALESCE(SUM(CASE WHEN charges.balance <= 0.005 THEN 1 ELSE 0 END), 0) AS paid_count
                FROM (
                    SELECT i.student_id, i.due_date,
                           CASE WHEN i.status = 'exempted' THEN 0 ELSE GREATEST(0, fii.amount - fii.discount_amount - fii.paid_amount) END AS balance
                    FROM fee_invoice_items fii
                    JOIN fee_invoices i ON i.id = fii.invoice_id AND i.institution_id = fii.institution_id
                    WHERE " . implode(' AND ', $itemWhere) . "
                      AND i.status <> 'cancelled'
                    UNION ALL
                    SELECT i.student_id, i.due_date,
                           CASE WHEN i.status = 'exempted' THEN 0 ELSE GREATEST(0, i.total_amount - i.paid_amount) END AS balance
                    FROM fee_invoices i
                    WHERE " . implode(' AND ', $legacyWhere) . "
                      AND i.status <> 'cancelled'
                ) charges
                GROUP BY charges.student_id";
        }

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare admit-card clearance rule evaluation.');
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $byStudent = [];
        foreach ($rows as $row) {
            $byStudent[(int)$row['student_id']] = $row;
        }
        return $byStudent;
    }

    public function getAdmitCardClearanceReport(?int $sessionId = null, array $filters = []): array {
        $policyId = max(0, (int)($filters['policy_id'] ?? 0));
        $policy = $policyId > 0 ? $this->getPolicy($policyId) : $this->getDefaultPolicy();
        $policies = $this->getAllPolicies();
        $allRules = $policy['clearance_rules'] ?? [];
        $groups = array_values(array_unique(array_filter(array_map(static fn(array $rule): string => trim((string)($rule['rule_group'] ?? 'default')), $allRules))));
        sort($groups);
        $requestedGroup = substr(trim((string)($filters['rule_group'] ?? 'all')), 0, 80);
        $ruleGroup = $requestedGroup === 'all' || in_array($requestedGroup, $groups, true) ? $requestedGroup : 'all';
        $rules = $ruleGroup === 'all' ? $allRules : array_values(array_filter($allRules, static fn(array $rule): bool => ($rule['rule_group'] ?? 'default') === $ruleGroup));

        $validStatuses = ['all', 'eligible', 'blocked', 'not_configured'];
        $requestedStatus = (string)($filters['clearance_status'] ?? 'all');
        $clearanceStatus = in_array($requestedStatus, $validStatuses, true) ? $requestedStatus : 'all';
        $technologyId = max(0, (int)($filters['technology_id'] ?? 0));
        $className = substr(trim((string)($filters['class_name'] ?? '')), 0, 100);
        $validShifts = array_merge(['all'], AcademicShiftService::names($this->conn, $this->institutionId, true));
        $requestedShift = (string)($filters['shift'] ?? 'all');
        $shift = in_array($requestedShift, $validShifts, true) ? $requestedShift : 'all';
        $academicYear = trim((string)($filters['academic_year'] ?? 'all'));
        if ($academicYear === '') $academicYear = 'all';
        $search = substr(trim((string)($filters['search'] ?? '')), 0, 100);
        $rowLimit = isset($filters['limit']) ? max(1, min(20000, (int)$filters['limit'])) : 1000;

        $where = ["s.institution_id = ?", "s.status = 'active'"];
        $params = [$this->institutionId];
        $types = 'i';
        if ($sessionId !== null && $sessionId > 0) {
            $where[] = 's.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        if ($technologyId > 0) {
            $where[] = 's.technology_id = ?';
            $params[] = $technologyId;
            $types .= 'i';
        }
        if ($className !== '') {
            $where[] = 's.class_name = ?';
            $params[] = $className;
            $types .= 's';
        }
        if ($shift !== 'all') {
            $where[] = 's.shift = ?';
            $params[] = $shift;
            $types .= 's';
        }
        $ayResolved = FeeReportService::resolveClassYearFilter($academicYear);
        if ($ayResolved['is_filtered']) {
            if ($ayResolved['year_no'] === 1) {
                $where[] = "(s.class_name LIKE '%1st%' OR s.class_name LIKE '%first%' OR s.class_name LIKE '%Year 1%' OR s.class_name = '1')";
            } elseif ($ayResolved['year_no'] === 2) {
                $where[] = "(s.class_name LIKE '%2nd%' OR s.class_name LIKE '%second%' OR s.class_name LIKE '%Year 2%' OR s.class_name = '2')";
            } elseif ($ayResolved['year_no'] === 3) {
                $where[] = "(s.class_name LIKE '%3rd%' OR s.class_name LIKE '%third%' OR s.class_name LIKE '%Year 3%' OR s.class_name = '3')";
            } else {
                $where[] = "s.class_name = ?";
                $params[] = $ayResolved['class_name'];
                $types .= 's';
            }
        }
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $where[] = '(s.name LIKE ? OR s.roll_no LIKE ?)';
            array_push($params, $like, $like);
            $types .= 'ss';
        }

        $sql = "
            SELECT s.id AS student_id, s.name AS student_name, s.roll_no, s.class_name, s.shift, s.admission_type,
                   s.technology_id, COALESCE(t.name, d.name, 'N/A') AS program_name, sess.name AS session_name
            FROM students s
            LEFT JOIN academic_sessions sess ON sess.id = s.session_id AND sess.institution_id = s.institution_id
            LEFT JOIN technologies t ON t.id = s.technology_id AND EXISTS (
                SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id
            )
            LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = s.institution_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY s.name, s.roll_no
            LIMIT 20001";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare admit-card clearance roster.');
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $metricMaps = [];
        foreach ($rules as $rule) {
            $metricMaps[(int)$rule['id']] = $this->getClearanceRuleMetrics($rule, $sessionId);
        }

        $rows = [];
        $statusCounts = ['eligible' => 0, 'blocked' => 0, 'not_configured' => 0];
        $blockingBalance = 0.0;
        foreach ($students as $student) {
            $studentId = (int)$student['student_id'];
            $ruleResults = [];
            $blockedReasons = [];
            $studentBlockingBalance = 0.0;
            foreach ($rules as $rule) {
                $result = $this->evaluateClearanceMetric($rule, $metricMaps[(int)$rule['id']][$studentId] ?? []);
                $result['rule_id'] = (int)$rule['id'];
                $result['label'] = $rule['fee_head_label'];
                $result['rule_group'] = $rule['rule_group'];
                $result['required_status'] = $rule['required_status'];
                $ruleResults[] = $result;
                if (!$result['passed']) {
                    $blockedReasons[] = $result['reason'];
                    $studentBlockingBalance += $result['outstanding'];
                }
            }
            $status = empty($rules) ? 'not_configured' : (empty($blockedReasons) ? 'eligible' : 'blocked');
            if ($clearanceStatus !== 'all' && $clearanceStatus !== $status) continue;
            $student['clearance_status'] = $status;
            $student['rules_passed'] = count($rules) - count($blockedReasons);
            $student['rules_total'] = count($rules);
            $student['blocking_balance'] = round($studentBlockingBalance, 2);
            $student['blocked_reasons'] = $blockedReasons;
            $student['rule_results'] = $ruleResults;
            $rows[] = $student;
            $statusCounts[$status]++;
            $blockingBalance += $studentBlockingBalance;
        }

        $matchingCount = count($rows);
        $technologies = [];
        $classes = [];
        foreach ($students as $student) {
            if ((int)$student['technology_id'] > 0) $technologies[(int)$student['technology_id']] = $student['program_name'];
            if (trim((string)$student['class_name']) !== '') $classes[$student['class_name']] = $student['class_name'];
        }
        asort($technologies);
        ksort($classes);

        return [
            'configuration_status' => !$policy ? 'no_policy' : (empty($rules) ? 'no_rules' : 'configured'),
            'policy' => $policy,
            'policies' => $policies,
            'rule_groups' => $groups,
            'active_rules' => $rules,
            'total_students' => $matchingCount,
            'eligible_count' => $statusCounts['eligible'],
            'blocked_count' => $statusCounts['blocked'],
            'not_configured_count' => $statusCounts['not_configured'],
            'blocking_balance' => round($blockingBalance, 2),
            'is_truncated' => count($students) > $rowLimit || $matchingCount > $rowLimit,
            'rows' => array_slice($rows, 0, $rowLimit),
            'technologies' => $technologies,
            'classes' => array_values($classes),
            'filters' => [
                'policy_id' => $policyId, 'rule_group' => $ruleGroup, 'clearance_status' => $clearanceStatus,
                'technology_id' => $technologyId, 'class_name' => $className, 'shift' => $shift, 'academic_year' => $academicYear, 'search' => $search,
            ],
        ];
    }

    public function exportAdmitCardClearanceCsv(?int $sessionId = null, array $filters = [], ?callable $onPrepared = null): void {
        $filters['limit'] = 20000;
        $report = $this->getAdmitCardClearanceReport($sessionId, $filters);
        $currencyCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';
        $sanitize = static function ($value): string {
            $value = (string)$value;
            return preg_match('/^[=+\-@]/', $value) ? "'" . $value : $value;
        };
        if ($onPrepared !== null) $onPrepared();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="admit-card-clearance-' . date('Y-m-d-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Student', 'Roll No', 'Program', 'Class', 'Shift', 'Admission Type', 'Policy', 'Board', 'Clearance Status', 'Rules Passed', 'Rules Total', 'Rule Balance (' . $currencyCode . ')', 'Failed Rules', 'Rule Results', 'Session']);
        foreach ($report['rows'] as $row) {
            $ruleResults = array_map(static function (array $rule): string {
                return $rule['label'] . ': ' . ($rule['passed'] ? 'CLEARED' : 'BLOCKED') . ' (' . number_format((float)$rule['outstanding'], 2, '.', '') . ')';
            }, $row['rule_results']);
            fputcsv($out, array_map($sanitize, [
                $row['student_name'], $row['roll_no'], $row['program_name'], $row['class_name'], $row['shift'], $row['admission_type'],
                $report['policy']['name'] ?? 'Not configured', $report['policy']['board_label'] ?? 'Board', strtoupper(str_replace('_', ' ', $row['clearance_status'])),
                $row['rules_passed'], $row['rules_total'], number_format((float)$row['blocking_balance'], 2, '.', ''),
                implode(' | ', $row['blocked_reasons']), implode(' | ', $ruleResults), $row['session_name'],
            ]));
        }
        fputcsv($out, []);
        fputcsv($out, ['SUMMARY', $report['total_students'] . ' students', '', '', '', '', '', '', $report['eligible_count'] . ' eligible / ' . $report['blocked_count'] . ' blocked', '', '', number_format((float)$report['blocking_balance'], 2, '.', ''), '', '', '']);
        fclose($out);
        exit;
    }
}
