<?php
/**
 * ScholarAIMS - Student Fee Plan Assignment & Installment Splitting Service
 *
 * Handles:
 * - Multi-plan assignments per student (e.g. One-time Admission Package + Installment Tuition Plan)
 * - Strict multi-tenant isolation and cross-tenant validation (institution_id scoped)
 * - Primary fee plan resolution to ensure backward compatibility with students.fee_plan_id
 * - Incremental invoice lifecycle generation for assigned fee plans
 */

require_once __DIR__ . '/FeeInvoiceService.php';
require_once __DIR__ . '/audit_helpers.php';

class StudentFeePlanService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $instTz;

    public function __construct(
        mysqli $conn,
        int $institutionId,
        ?int $activeSessionId = null,
        ?DateTimeZone $instTz = null
    ) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->instTz = $instTz ?? new DateTimeZone('Asia/Karachi');
    }

    /**
     * Canonical admission package catalogue. Every admission-facing selector
     * uses this query so the UI allowlist and validateAssignments() share the
     * same tenant/session/program/class rules.
     */
    public function getEligiblePlansForAdmissionContext(
        int $sessionId,
        ?int $departmentId = null,
        ?int $technologyId = null,
        ?string $className = null,
        ?int $academicYearNo = null
    ): array {
        if ($sessionId <= 0) {
            throw new InvalidArgumentException('A valid academic session is required to load fee packages.');
        }

        $sql = "SELECT fp.id, fp.name, fp.short_code, fp.plan_type, fp.total_amount,
                       fp.applies_to_class, fp.department_id, fp.technology_id, fp.session_id,
                       COALESCE((
                           SELECT SUM(CASE
                               WHEN fh.category_type = 'tuition_academic'
                                 OR LOWER(COALESCE(fpi.label, '')) LIKE '%tuition%'
                               THEN fpi.amount ELSE 0 END)
                           FROM fee_plan_items fpi
                           LEFT JOIN fee_heads fh
                             ON fh.id = fpi.fee_head_id AND fh.institution_id = fp.institution_id
                           WHERE fpi.plan_id = fp.id
                       ), 0) AS tuition_amount
                FROM fee_plans fp
                WHERE fp.institution_id = ? AND fp.is_active = 1
                  AND (fp.session_id IS NULL OR fp.session_id = ?)";
        $types = 'ii';
        $params = [$this->institutionId, $sessionId];
        if ($departmentId !== null && $departmentId > 0) {
            $sql .= ' AND (fp.department_id IS NULL OR fp.department_id = ?)';
            $types .= 'i';
            $params[] = $departmentId;
        }
        if ($technologyId !== null && $technologyId > 0) {
            $sql .= ' AND (fp.technology_id IS NULL OR fp.technology_id = ?)';
            $types .= 'i';
            $params[] = $technologyId;
        }
        $className = trim((string)$className);
        if ($className !== '') {
            $sql .= " AND (fp.applies_to_class IS NULL OR fp.applies_to_class = '' OR LOWER(fp.applies_to_class) = LOWER(?))";
            $types .= 's';
            $params[] = $className;
        }
        $sql .= ' ORDER BY fp.sort_order, fp.name, fp.id';

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare the eligible fee-package catalogue.');
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $plans = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // A more specific package supersedes a generic package only for the
        // same financial plan type. This keeps admission and tuition choices
        // independent when just one of them has a program override.
        if (($technologyId ?? 0) > 0 || ($departmentId ?? 0) > 0) {
            $bestScopeByType = [];
            foreach ($plans as $plan) {
                $scope = ((int)($plan['technology_id'] ?? 0) === (int)$technologyId && (int)$technologyId > 0)
                    ? 2
                    : (((int)($plan['department_id'] ?? 0) === (int)$departmentId && (int)$departmentId > 0) ? 1 : 0);
                $type = strtolower((string)$plan['plan_type']);
                $bestScopeByType[$type] = max($bestScopeByType[$type] ?? 0, $scope);
                $plan['_scope_rank'] = $scope;
            }
            $plans = array_values(array_filter($plans, static function (array $plan) use ($bestScopeByType, $technologyId, $departmentId): bool {
                $scope = ((int)($plan['technology_id'] ?? 0) === (int)$technologyId && (int)$technologyId > 0)
                    ? 2
                    : (((int)($plan['department_id'] ?? 0) === (int)$departmentId && (int)$departmentId > 0) ? 1 : 0);
                return $scope === ($bestScopeByType[strtolower((string)$plan['plan_type'])] ?? 0);
            }));
        }

        $indexes = [];
        foreach ($plans as $index => &$plan) {
            $shortCode = trim((string)($plan['short_code'] ?? ''));
            if ($shortCode === '') {
                $shortCode = class_exists('StudentService')
                    ? StudentService::derivePlanShortCode($plan)
                    : strtoupper(substr((string)$plan['plan_type'], 0, 6));
            }
            $plan['short_code'] = $shortCode;
            $cleanName = trim((string)preg_replace('/\s+/', ' ', (string)preg_replace('/\s*\(' . preg_quote($shortCode, '/') . '\)\s*/i', ' ', (string)$plan['name'])));
            $plan['clean_name'] = $cleanName ?: (string)$plan['name'];
            $plan['formatted_label'] = '[' . $shortCode . '] - ' . $plan['clean_name'] . ' (' . ucfirst((string)$plan['plan_type']) . ')';
            $plan['discount_policies'] = [];
            $indexes[(int)$plan['id']] = $index;
        }
        unset($plan);

        if ($plans) {
            $policySql = "SELECT id, fee_plan_id, name, discount_type, discount_value,
                    discount_scope, payment_condition, academic_year_no, session_id, reason
                FROM fee_concession_policies
                WHERE institution_id = ? AND is_active = 1
                  AND (session_id IS NULL OR session_id = ?)
                  AND (effective_from IS NULL OR effective_from <= CURRENT_DATE())
                  AND (effective_to IS NULL OR effective_to >= CURRENT_DATE())";
            $policyTypes = 'ii';
            $policyParams = [$this->institutionId, $sessionId];
            if (($academicYearNo ?? 0) > 0) {
                $policySql .= ' AND (academic_year_no IS NULL OR academic_year_no = ?)';
                $policyTypes .= 'i';
                $policyParams[] = $academicYearNo;
            }
            $policySql .= ' ORDER BY fee_plan_id, discount_value, name';
            $policyStmt = $this->conn->prepare($policySql);
            if (!$policyStmt) throw new RuntimeException('Unable to prepare fee-package discount policies.');
            $policyStmt->bind_param($policyTypes, ...$policyParams);
            $policyStmt->execute();
            foreach ($policyStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $policy) {
                $planId = (int)$policy['fee_plan_id'];
                if (isset($indexes[$planId])) $plans[$indexes[$planId]]['discount_policies'][] = $policy;
            }
            $policyStmt->close();
        }

        return $plans;
    }

    /**
     * Resolve the institution-owned placement context before exposing the
     * admission package catalogue. Controllers must not duplicate these
     * tenant-scoped lookups when a user changes program or class.
     */
    public function getEligiblePlansForPlacementContext(
        int $sessionId,
        int $technologyId,
        string $className = ''
    ): array {
        if ($sessionId <= 0 || $technologyId <= 0) {
            throw new DomainException('Select a valid academic session and technology/program.');
        }

        $technologyStmt = $this->conn->prepare(
            'SELECT t.dept_id
             FROM technologies t
             JOIN departments d ON d.id = t.dept_id AND d.institution_id = ?
             WHERE t.id = ?
             LIMIT 1'
        );
        if (!$technologyStmt) {
            throw new RuntimeException('Unable to verify the selected technology/program.');
        }
        $technologyStmt->bind_param('ii', $this->institutionId, $technologyId);
        if (!$technologyStmt->execute()) {
            $technologyStmt->close();
            throw new RuntimeException('Unable to verify the selected technology/program.');
        }
        $departmentId = (int)($technologyStmt->get_result()->fetch_assoc()['dept_id'] ?? 0);
        $technologyStmt->close();
        if ($departmentId <= 0) {
            throw new DomainException('The selected technology/program is not available for this institution.');
        }

        $className = trim($className);
        $academicYearNo = null;
        if ($className !== '') {
            $classStmt = $this->conn->prepare(
                'SELECT academic_year_no
                 FROM academic_classes
                 WHERE institution_id = ? AND class_name = ? AND is_active = 1
                 LIMIT 1'
            );
            if (!$classStmt) {
                throw new RuntimeException('Unable to verify the selected academic class.');
            }
            $classStmt->bind_param('is', $this->institutionId, $className);
            if (!$classStmt->execute()) {
                $classStmt->close();
                throw new RuntimeException('Unable to verify the selected academic class.');
            }
            $classRow = $classStmt->get_result()->fetch_assoc();
            $classStmt->close();
            if (!$classRow) {
                throw new DomainException('The selected academic class is not available for this institution.');
            }
            $academicYearNo = (int)$classRow['academic_year_no'];
        }

        return $this->getEligiblePlansForAdmissionContext(
            $sessionId,
            $departmentId,
            $technologyId,
            $className,
            $academicYearNo
        );
    }

    private function resolveContractAdmission(int $studentId, ?int $sessionId = null, ?int $expectedAdmissionId = null): array {
        $studentStmt = $this->conn->prepare('SELECT session_id FROM students WHERE id = ? AND institution_id = ? LIMIT 1');
        if (!$studentStmt) throw new RuntimeException('Unable to verify the student fee-contract session.');
        $studentStmt->bind_param('ii', $studentId, $this->institutionId);
        $studentStmt->execute();
        $studentSessionId = (int)($studentStmt->get_result()->fetch_assoc()['session_id'] ?? 0);
        $studentStmt->close();
        if ($studentSessionId <= 0 || ($sessionId !== null && $sessionId > 0 && $sessionId !== $studentSessionId)) {
            throw new DomainException('The fee package session does not match the student admission session.');
        }

        $admissionSql = "SELECT id FROM student_admissions
            WHERE institution_id = ? AND student_id = ? AND academic_session_id = ?
              AND status NOT IN ('cancelled','rejected')
        ";
        if ($expectedAdmissionId !== null && $expectedAdmissionId > 0) {
            $admissionSql .= ' AND id = ?';
        }
        $admissionSql .= ' ORDER BY id DESC LIMIT 1';
        $admissionStmt = $this->conn->prepare($admissionSql);
        if (!$admissionStmt) throw new RuntimeException('Unable to verify the admission that owns this fee contract.');
        if ($expectedAdmissionId !== null && $expectedAdmissionId > 0) {
            $admissionStmt->bind_param('iiii', $this->institutionId, $studentId, $studentSessionId, $expectedAdmissionId);
        } else {
            $admissionStmt->bind_param('iii', $this->institutionId, $studentId, $studentSessionId);
        }
        $admissionStmt->execute();
        $admissionId = (int)($admissionStmt->get_result()->fetch_assoc()['id'] ?? 0);
        $admissionStmt->close();
        if ($admissionId <= 0) {
            throw new DomainException('No current admission record exists for this student and academic session.');
        }
        return ['session_id' => $studentSessionId, 'admission_id' => $admissionId];
    }

    /**
     * Normalizes raw post input into a structured list of assignment records.
     * Supports both array-of-rows format and legacy single fee_plan_id.
     */
    public function normalizeAssignments(mixed $input, ?int $legacyPlanId = null): array {
        $normalized = [];

        if (is_array($input) && !empty($input)) {
            foreach ($input as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $planId = intval($row['fee_plan_id'] ?? $row['plan_id'] ?? 0);
                if ($planId <= 0) {
                    continue;
                }

                $billingMode = strtolower(trim((string)($row['billing_mode'] ?? 'annual')));
                if (!in_array($billingMode, ['one_time', 'annual', 'installments', 'deferred'], true)) {
                    $billingMode = 'annual';
                }

                $installmentCount = null;
                $initialInstallmentCount = 1;
                if ($billingMode === 'installments') {
                    $installmentCount = (isset($row['installment_count']) && $row['installment_count'] !== '') ? intval($row['installment_count']) : null;
                    $initialInstallmentCount = (isset($row['initial_installment_count']) && $row['initial_installment_count'] !== '')
                        ? intval($row['initial_installment_count'])
                        : 1;
                }

                $firstDueDate = !empty($row['first_due_date']) ? trim((string)$row['first_due_date']) : null;
                $nextDueDate = !empty($row['next_due_date']) ? trim((string)$row['next_due_date']) : null;
                $promiseDueDate = !empty($row['promise_due_date']) ? trim((string)$row['promise_due_date']) : null;
                $firstInstallmentAmount = isset($row['first_installment_amount']) && $row['first_installment_amount'] !== ''
                    ? round((float)$row['first_installment_amount'], 2)
                    : null;
                $secondInstallmentAmount = isset($row['second_installment_amount']) && $row['second_installment_amount'] !== ''
                    ? round((float)$row['second_installment_amount'], 2)
                    : null;
                $recurringAmount = isset($row['recurring_amount']) && $row['recurring_amount'] !== ''
                    ? round((float)$row['recurring_amount'], 2)
                    : null;
                $intervalMonths = max(1, (int)($row['interval_months'] ?? 1));
                $arrangementNotes = trim((string)($row['arrangement_notes'] ?? ''));
                $discountPolicyId = (int)($row['discount_policy_id'] ?? 0);

                $normalized[] = [
                    'fee_plan_id'       => $planId,
                    'billing_mode'      => $billingMode,
                    'installment_count' => $installmentCount,
                    'initial_installment_count' => $initialInstallmentCount,
                    'first_installment_amount' => $firstInstallmentAmount,
                    'second_installment_amount' => $secondInstallmentAmount,
                    'recurring_amount'  => $recurringAmount,
                    'interval_months'   => $intervalMonths,
                    'first_due_date'    => $firstDueDate,
                    'next_due_date'     => $nextDueDate,
                    'promise_due_date'  => $promiseDueDate,
                    'start_date'        => $firstDueDate,
                    'arrangement_notes' => $arrangementNotes !== '' ? $arrangementNotes : null,
                    'discount_policy_id' => $discountPolicyId > 0 ? $discountPolicyId : null,
                ];
            }
        }

        // Backward compatibility fallback if no assignments array provided but legacy fee_plan_id was passed
        if (empty($normalized) && $legacyPlanId !== null && $legacyPlanId > 0) {
            $normalized[] = [
                'fee_plan_id'       => $legacyPlanId,
                'billing_mode'      => 'annual',
                'installment_count' => null,
                'first_due_date'    => null,
                'start_date'        => null,
                'discount_policy_id' => null,
            ];
        }

        return $normalized;
    }

    /**
     * Strictly validates assignments against tenant boundaries.
     * Rejects any cross-tenant fee_plan_id (fail-closed).
     */
    public function validateAssignments(
        array $assignments,
        ?int $sessionId = null,
        ?int $departmentId = null,
        ?int $technologyId = null,
        ?string $className = null,
        array $allowedExistingPolicyIds = [],
        bool $preserveSubmittedSchedule = false,
        bool $allowCustomTuitionSchedule = false
    ): array {
        if (empty($assignments)) {
            return ['valid' => true, 'assignments' => []];
        }

        $planIds = array_unique(array_map('intval', array_column($assignments, 'fee_plan_id')));
        $planIds = array_values(array_filter($planIds, fn($id) => $id > 0));

        if (empty($planIds)) {
            return ['valid' => true, 'assignments' => []];
        }

        $placeholders = implode(',', array_fill(0, count($planIds), '?'));
        $types = str_repeat('i', count($planIds)) . 'i';
        $params = array_merge($planIds, [$this->institutionId]);
        $sessionSql = '';
        if ($sessionId !== null && $sessionId > 0) {
            $sessionSql = ' AND (session_id IS NULL OR session_id = ?)';
            $types .= 'i';
            $params[] = $sessionId;
        }

        $stmt = $this->conn->prepare("SELECT id, name, plan_type, total_amount, applies_to_class, department_id, technology_id, session_id FROM fee_plans WHERE id IN ($placeholders) AND institution_id = ? AND is_active = 1{$sessionSql}");
        if (!$stmt) {
            return ['valid' => false, 'message' => 'Database error during fee package validation.'];
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $foundPlans = [];
        while ($row = $res->fetch_assoc()) {
            $foundPlans[(int)$row['id']] = $row;
        }
        $stmt->close();

        // Reject missing, inactive, cross-tenant, and cross-session package IDs
        // before context eligibility checks. A malformed or foreign identifier
        // must fail closed even when the submitted placement is incomplete.
        foreach ($planIds as $pid) {
            if (!isset($foundPlans[$pid])) {
                return ['valid' => false, 'message' => 'Invalid fee package selected. One or more packages are inactive, belong to another institution, or do not match the academic session.'];
            }
        }

        $eligiblePlanIds = null;
        if (($sessionId ?? 0) > 0 && (($departmentId ?? 0) > 0 || ($technologyId ?? 0) > 0 || trim((string)$className) !== '')) {
            try {
                $eligiblePlanIds = array_fill_keys(array_map(
                    static fn(array $plan): int => (int)$plan['id'],
                    $this->getEligiblePlansForAdmissionContext(
                        (int)$sessionId,
                        $departmentId,
                        $technologyId,
                        $className
                    )
                ), true);
            } catch (Throwable $e) {
                error_log('Fee package eligibility validation failed: ' . $e->getMessage());
                return ['valid' => false, 'message' => 'Unable to verify eligible fee packages for this admission.'];
            }
        }

        // Cross-tenant or invalid plan check
        foreach ($planIds as $pid) {
            if (!isset($foundPlans[$pid])) {
                return ['valid' => false, 'message' => 'Invalid fee package selected. One or more packages are inactive, belong to another institution, or do not match the academic session.'];
            }
            if ($eligiblePlanIds !== null && !isset($eligiblePlanIds[$pid])) {
                return ['valid' => false, 'message' => 'The selected fee package is not eligible for this admission session, program, or class.'];
            }

            $plan = $foundPlans[$pid];
            if ($departmentId !== null && !empty($plan['department_id']) && (int)$plan['department_id'] !== $departmentId) {
                return ['valid' => false, 'message' => 'The selected fee package does not apply to this department.'];
            }
            if ($technologyId !== null && !empty($plan['technology_id']) && (int)$plan['technology_id'] !== $technologyId) {
                return ['valid' => false, 'message' => 'The selected fee package does not apply to this technology/program.'];
            }
            if ($className !== null && trim($className) !== '' && !empty($plan['applies_to_class']) && strcasecmp(trim((string)$plan['applies_to_class']), trim($className)) !== 0) {
                return ['valid' => false, 'message' => 'The selected fee package does not apply to this class.'];
            }
        }

        $policyIds = array_values(array_unique(array_filter(array_map(
            static fn(array $row): int => (int)($row['discount_policy_id'] ?? 0),
            $assignments
        ))));
        $policies = [];
        if ($policyIds) {
            $policyPlaceholders = implode(',', array_fill(0, count($policyIds), '?'));
            $policyTypes = 'i' . str_repeat('i', count($policyIds));
            $policyParams = array_merge([$this->institutionId], $policyIds);
            $policyStmt = $this->conn->prepare("SELECT id, fee_plan_id, name, discount_type, discount_value,
                    discount_scope, payment_condition, academic_year_no, session_id, effective_from, effective_to, reason, is_active
                FROM fee_concession_policies
                WHERE institution_id = ? AND id IN ({$policyPlaceholders})");
            if (!$policyStmt) return ['valid' => false, 'message' => 'Unable to validate the selected discount policy.'];
            $policyStmt->bind_param($policyTypes, ...$policyParams);
            $policyStmt->execute();
            foreach ($policyStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $policy) {
                $policies[(int)$policy['id']] = $policy;
            }
            $policyStmt->close();
        }

        // Strict duplicate fee_plan_id rejection
        $seenPlanIds = [];
        $academicPackagePlan = null;
        foreach ($assignments as $a) {
            $pid = (int)($a['fee_plan_id'] ?? 0);
            if ($pid <= 0) continue;
            if (isset($seenPlanIds[$pid])) {
                $duplicatePlanName = $foundPlans[$pid]['name'] ?? "ID {$pid}";
                return [
                    'valid' => false,
                    'message' => "Duplicate fee package assignment detected: \"{$duplicatePlanName}\" is assigned more than once. Each package can only be assigned once per student."
                ];
            }
            $seenPlanIds[$pid] = true;

            $planType = strtolower((string)($foundPlans[$pid]['plan_type'] ?? ''));
            $planName = strtolower((string)($foundPlans[$pid]['name'] ?? ''));
            $billingMode = strtolower((string)($a['billing_mode'] ?? 'annual'));
            $isAcademicPackage = in_array($planType, ['tuition', 'regular', 'monthly', 'scholarship'], true)
                || str_contains($planName, 'tuition')
                || str_contains($planName, 'scholarship');
            if ($billingMode !== 'one_time' && $isAcademicPackage) {
                if ($academicPackagePlan !== null) {
                    return [
                        'valid' => false,
                        'message' => 'Select only one recurring tuition/scholarship package per student. Use the concession field for scholarships.'
                    ];
                }
                $academicPackagePlan = $pid;
            }
        }

        // Validate each item's parameters
        $sanitized = [];
        foreach ($assignments as $a) {
            $pid = (int)($a['fee_plan_id'] ?? 0);
            if (!isset($foundPlans[$pid])) {
                continue;
            }

            $mode = $a['billing_mode'] ?? 'annual';
            if (!in_array($mode, ['one_time', 'annual', 'installments', 'deferred'], true)) {
                $mode = 'annual';
            }
            $isAdmissionInstallment = $mode === 'installments'
                && strtolower((string)($foundPlans[$pid]['plan_type'] ?? '')) === 'admission';

            $instCount = null;
            $initialInstallmentCount = 1;
            $firstInstallmentAmount = null;
            $secondInstallmentAmount = null;
            $recurringAmount = null;
            $intervalMonths = 1;
            if ($mode === 'installments') {
                if (!isset($a['installment_count']) || $a['installment_count'] === '' || $a['installment_count'] === null) {
                    return ['valid' => false, 'message' => 'Installment count is required when Installments billing is selected.'];
                } else {
                    $instCount = (int)$a['installment_count'];
                    if ($instCount < 2 || $instCount > 14) {
                        return ['valid' => false, 'message' => "Installment count must be between 2 and 14 (provided: {$instCount})."];
                    }
                }
                $initialInstallmentCount = (int)($a['initial_installment_count'] ?? 1);
                $minimumDueNow = $allowCustomTuitionSchedule && !$isAdmissionInstallment ? 0 : 1;
                if ($initialInstallmentCount < $minimumDueNow || $initialInstallmentCount >= $instCount) {
                    return ['valid' => false, 'message' => "Installments due now must be between {$minimumDueNow} and " . ($instCount - 1) . "."];
                }
                $submittedFirst = isset($a['first_installment_amount']) && $a['first_installment_amount'] !== ''
                    ? round((float)$a['first_installment_amount'], 2)
                    : null;
                $submittedRecurring = isset($a['recurring_amount']) && $a['recurring_amount'] !== ''
                    ? round((float)$a['recurring_amount'], 2)
                    : null;
                $submittedSecond = isset($a['second_installment_amount']) && $a['second_installment_amount'] !== ''
                    ? round((float)$a['second_installment_amount'], 2)
                    : null;
                if ($isAdmissionInstallment && !$preserveSubmittedSchedule) {
                    $planTotal = round((float)$foundPlans[$pid]['total_amount'], 2);
                    if ($submittedFirst === null || !is_finite($submittedFirst) || $submittedFirst <= 0 || $submittedFirst >= $planTotal) {
                        return ['valid' => false, 'message' => 'Admission Pay Now must be greater than zero and less than the full admission package.'];
                    }
                    $firstInstallmentAmount = $submittedFirst;
                    $recurringAmount = round(($planTotal - $submittedFirst) / ($instCount - $initialInstallmentCount), 2);
                } elseif ($allowCustomTuitionSchedule && $mode === 'installments' && !$isAdmissionInstallment
                    && ($submittedFirst !== null || $submittedRecurring !== null)) {
                    $planTotal = round((float)$foundPlans[$pid]['total_amount'], 2);
                    if ($submittedFirst === null || $submittedRecurring === null
                        || !is_finite($submittedFirst) || !is_finite($submittedRecurring)) {
                        return ['valid' => false, 'message' => 'Enter the first tuition amount and the later installment amount.'];
                    }
                    try {
                        $this->buildInstallmentAmounts(
                            $planTotal,
                            $initialInstallmentCount === 0 ? $instCount : $instCount - $initialInstallmentCount + 1,
                            $submittedFirst,
                            $submittedRecurring,
                            $submittedSecond
                        );
                    } catch (InvalidArgumentException $error) {
                        return ['valid' => false, 'message' => $error->getMessage()];
                    }
                    $firstInstallmentAmount = $submittedFirst;
                    $secondInstallmentAmount = $submittedSecond;
                    $recurringAmount = $submittedRecurring;
                } elseif ($preserveSubmittedSchedule && $submittedFirst !== null && $submittedRecurring !== null) {
                    $planTotal = round((float)$foundPlans[$pid]['total_amount'], 2);
                    try {
                        $this->buildInstallmentAmounts(
                            $planTotal,
                            $initialInstallmentCount === 0 ? $instCount : $instCount - $initialInstallmentCount + 1,
                            $submittedFirst,
                            $submittedRecurring,
                            $submittedSecond
                        );
                    } catch (InvalidArgumentException $error) {
                        return ['valid' => false, 'message' => $error->getMessage()];
                    }
                    $firstInstallmentAmount = $submittedFirst;
                    $secondInstallmentAmount = $submittedSecond;
                    $recurringAmount = $submittedRecurring;
                } else {
                    // New admissions derive amounts from the authoritative package total.
                    // Existing custom schedules are preserved only by the trusted edit path.
                    $grossInstallmentAmount = round((float)$foundPlans[$pid]['total_amount'] / $instCount, 2);
                    $recurringAmount = $grossInstallmentAmount;
                    $firstInstallmentAmount = round($grossInstallmentAmount * max(1, $initialInstallmentCount), 2);
                }
                $intervalMonths = (int)($a['interval_months'] ?? 1);
                if ($intervalMonths < 1 || $intervalMonths > 12) {
                    return ['valid' => false, 'message' => 'Installment interval must be between 1 and 12 months.'];
                }
            }

            $firstDueDate = $a['first_due_date'] ?? null;
            if (!empty($firstDueDate)) {
                $dObj = DateTime::createFromFormat('Y-m-d', $firstDueDate);
                if (!$dObj || $dObj->format('Y-m-d') !== $firstDueDate) {
                    return ['valid' => false, 'message' => "Invalid due date format: {$firstDueDate}."];
                }
            }
            $nextDueDate = $a['next_due_date'] ?? null;
            if (!empty($nextDueDate)) {
                $nextObj = DateTime::createFromFormat('Y-m-d', $nextDueDate);
                if (!$nextObj || $nextObj->format('Y-m-d') !== $nextDueDate) {
                    return ['valid' => false, 'message' => "Invalid next due date format: {$nextDueDate}."];
                }
            }

            $promiseDueDate = $a['promise_due_date'] ?? null;
            if ($mode === 'deferred') {
                $instCount = 2;
                $firstInstallmentAmount = isset($a['first_installment_amount']) && $a['first_installment_amount'] !== null
                    ? round((float)$a['first_installment_amount'], 2)
                    : null;
                if ($firstInstallmentAmount === null || $firstInstallmentAmount <= 0) {
                    return ['valid' => false, 'message' => 'Promise arrangements require an amount due now.'];
                }
                $promiseDate = DateTime::createFromFormat('Y-m-d', (string)$promiseDueDate);
                if (!$promiseDate || $promiseDate->format('Y-m-d') !== $promiseDueDate || (!empty($firstDueDate) && $promiseDueDate <= $firstDueDate)) {
                    return ['valid' => false, 'message' => 'Promise payment date must be after the first due date.'];
                }
                if (mb_strlen(trim((string)($a['arrangement_notes'] ?? ''))) < 5) {
                    return ['valid' => false, 'message' => 'Promise arrangements require a note of at least 5 characters.'];
                }
            }

            $discountPolicyId = (int)($a['discount_policy_id'] ?? 0);
            $discountPolicy = null;
            if ($discountPolicyId > 0) {
                $discountPolicy = $policies[$discountPolicyId] ?? null;
                $isExistingPolicy = in_array($discountPolicyId, $allowedExistingPolicyIds, true);
                if (!$discountPolicy || (empty($discountPolicy['is_active']) && !$isExistingPolicy) || (int)$discountPolicy['fee_plan_id'] !== $pid) {
                    return ['valid' => false, 'message' => 'The selected discount policy is inactive, unavailable, or belongs to another fee package.'];
                }
                $today = (new DateTimeImmutable('today', $this->instTz))->format('Y-m-d');
                if (!$isExistingPolicy
                    && ((!empty($discountPolicy['effective_from']) && $discountPolicy['effective_from'] > $today)
                        || (!empty($discountPolicy['effective_to']) && $discountPolicy['effective_to'] < $today))) {
                    return ['valid' => false, 'message' => 'The selected discount policy is outside its effective date range.'];
                }
                if (!empty($discountPolicy['session_id']) && (int)$discountPolicy['session_id'] !== (int)$sessionId) {
                    return ['valid' => false, 'message' => 'The selected discount policy belongs to a different academic session.'];
                }
                if (($discountPolicy['payment_condition'] ?? 'none') === 'lump_sum'
                    && in_array($mode, ['installments', 'deferred'], true)) {
                    return ['valid' => false, 'message' => 'The selected lump-sum discount requires One-time or Annual billing.'];
                }
            }

            $sanitized[] = [
                'fee_plan_id'       => $pid,
                'plan_name'         => $foundPlans[$pid]['name'],
                'plan_type'         => $foundPlans[$pid]['plan_type'],
                'financial_purpose' => match (strtolower((string)$foundPlans[$pid]['plan_type'])) {
                    'admission' => 'admission',
                    'tuition', 'monthly', 'scholarship' => 'tuition',
                    default => 'other',
                },
                'total_amount'      => (float)$foundPlans[$pid]['total_amount'],
                'billing_mode'      => $mode,
                'installment_count' => $instCount,
                'initial_installment_count' => $initialInstallmentCount,
                'first_installment_amount' => $firstInstallmentAmount,
                'second_installment_amount' => $secondInstallmentAmount,
                'recurring_amount'  => $recurringAmount,
                'interval_months'   => $intervalMonths,
                'first_due_date'    => $firstDueDate,
                'next_due_date'     => $nextDueDate,
                'promise_due_date'  => $promiseDueDate,
                'start_date'        => $firstDueDate,
                'arrangement_notes' => mb_substr(trim((string)($a['arrangement_notes'] ?? '')), 0, 500),
                'discount_policy_id' => $discountPolicyId > 0 ? $discountPolicyId : null,
                'discount_policy' => $discountPolicy,
            ];
        }

        return ['valid' => true, 'assignments' => $sanitized];
    }

    /**
     * Determines the primary fee plan ID to store in students.fee_plan_id
     * for seamless backward compatibility with legacy reporting and bulk billing.
     * Prioritizes recurring/installment tuition plans over one-time packages.
     */
    public function pickPrimaryPlanId(array $assignments): ?int {
        if (empty($assignments)) {
            return null;
        }

        $bestPlanId = null;
        $bestScore = -1;

        foreach ($assignments as $idx => $a) {
            $pid = (int)($a['fee_plan_id'] ?? 0);
            if ($pid <= 0) continue;

            $mode = $a['billing_mode'] ?? 'annual';
            $name = strtolower($a['plan_name'] ?? '');
            $type = strtolower($a['plan_type'] ?? '');

            // Heuristic scoring:
            // Installment tuition plan: Score 100
            // Annual plan: Score 70
            // Custom plan_type: Score 50
            // One-time admission plan: Score 20
            $score = 10;
            if ($mode === 'installments' || str_contains($name, 'tuition') || str_contains($name, 'scholarship') || in_array($type, ['tuition', 'regular', 'monthly', 'scholarship'], true)) {
                $score = 100;
            } elseif ($mode === 'annual') {
                $score = 70;
            } elseif ($type === 'custom') {
                $score = 50;
            } elseif ($mode === 'one_time') {
                $score = 20;
            }

            // Prefer earlier appearance in case of tie
            $score -= ($idx * 0.1);

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestPlanId = $pid;
            }
        }

        return $bestPlanId ?? (int)($assignments[0]['fee_plan_id'] ?? null);
    }

    private function resolveStudentAcademicYearNo(int $studentId): ?int {
        $stmt = $this->conn->prepare("
            SELECT ac.academic_year_no, s.class_name
            FROM students s
            LEFT JOIN academic_classes ac
              ON ac.institution_id = s.institution_id
             AND ac.class_name = s.class_name
             AND ac.is_active = 1
            WHERE s.id = ? AND s.institution_id = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ii", $studentId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!empty($row['academic_year_no'])) {
            return (int)$row['academic_year_no'];
        }

        $className = strtolower(trim((string)($row['class_name'] ?? '')));
        if ($className === '3' || preg_match('/\b(?:3rd|third|year\s*3)\b/', $className)) return 3;
        if ($className === '2' || preg_match('/\b(?:2nd|second|year\s*2)\b/', $className)) return 2;
        if ($className === '1' || preg_match('/\b(?:1st|first|year\s*1)\b/', $className)) return 1;
        return null;
    }

    private function resolveStudentConcessionType(int $studentId, int $sessionId): string {
        $stmt = $this->conn->prepare("
            SELECT concession_type
            FROM student_admissions
            WHERE student_id = ? AND institution_id = ? AND academic_session_id = ?
              AND status IN ('pending_payment','pending_confirmation','active')
            ORDER BY id DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return 'None';
        }

        $stmt->bind_param("iii", $studentId, $this->institutionId, $sessionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $type = trim((string)($row['concession_type'] ?? 'None'));
        return $type !== '' ? $type : 'None';
    }

    private function resolveContractPricing(int $studentId, array $assignment, ?int $academicYearNo, int $sessionId): array {
        $planId = (int)$assignment['fee_plan_id'];
        $sum = $this->conn->prepare("SELECT COALESCE(SUM(pi.amount), 0) AS gross_amount,
                COALESCE(SUM(CASE WHEN fh.category_type = 'tuition_academic' OR LOWER(pi.label) LIKE '%tuition%' THEN pi.amount ELSE 0 END), 0) AS tuition_amount
            FROM fee_plan_items pi
            JOIN fee_plans fp ON fp.id = pi.plan_id AND fp.institution_id = ?
            LEFT JOIN fee_heads fh ON fh.id = pi.fee_head_id AND fh.institution_id = fp.institution_id
            WHERE pi.plan_id = ? AND (? IS NULL OR pi.academic_year_no IS NULL OR pi.academic_year_no = ?)");
        if (!$sum) throw new RuntimeException('Unable to resolve the fee package amount.');
        $sum->bind_param('iiii', $this->institutionId, $planId, $academicYearNo, $academicYearNo);
        $sum->execute();
        $amounts = $sum->get_result()->fetch_assoc() ?: [];
        $gross = round((float)($amounts['gross_amount'] ?? 0), 2);
        $tuitionAmount = round((float)($amounts['tuition_amount'] ?? 0), 2);
        $sum->close();
        if ($gross <= 0) $gross = round((float)($assignment['total_amount'] ?? 0), 2);
        if ($gross <= 0) throw new RuntimeException('The selected fee package has no payable amount.');

        $planType = strtolower((string)($assignment['plan_type'] ?? ''));
        $planName = strtolower((string)($assignment['plan_name'] ?? ''));
        $isTuition = $planType === 'tuition' || str_contains($planName, 'tuition');
        $isScholarship = $planType === 'scholarship' || str_contains($planName, 'scholarship');
        $discount = 0.0;
        $reason = null;
        $policy = null;

        if (!$isScholarship) {
            $concessionService = new FeeConcessionService($this->conn, $this->institutionId);
            $policy = $assignment['discount_policy'] ?? null;
            if ($policy) {
                $policyYear = (int)($policy['academic_year_no'] ?? 0);
                if ($policyYear > 0 && $policyYear !== (int)$academicYearNo) {
                    throw new RuntimeException('The selected discount policy does not apply to this academic year.');
                }
                $discountBase = ($policy['discount_scope'] ?? 'package') === 'tuition' ? $tuitionAmount : $gross;
                if ($discountBase <= 0) throw new RuntimeException('The selected tuition discount policy has no applicable tuition fee item.');
                $discount = $concessionService->calculateConcessionAmount($discountBase, $policy);
                $reason = trim((string)($policy['reason'] ?? $policy['name'] ?? 'Fee concession'));
            } elseif ($isTuition) {
                $concession = $this->resolveStudentConcessionType($studentId, $sessionId);
                $rate = match($concession) {
                    'Quarter' => 0.25,
                    'Half' => 0.50,
                    'Full' => 0.75,
                    default => 0.0,
                };
                $discount = round(min($gross * $rate, $gross), 2);
                $reason = $discount > 0 ? "{$concession} Freeship concession" : null;
            }
        }

        $discountPolicySnapshot = null;
        if (!empty($policy)) {
            $discountPolicySnapshot = json_encode([
                'id' => (int)$policy['id'],
                'name' => (string)$policy['name'],
                'discount_type' => (string)$policy['discount_type'],
                'discount_value' => (float)$policy['discount_value'],
                'discount_scope' => (string)($policy['discount_scope'] ?? 'package'),
                'payment_condition' => (string)($policy['payment_condition'] ?? 'none'),
                'academic_year_no' => !empty($policy['academic_year_no']) ? (int)$policy['academic_year_no'] : null,
                'session_id' => !empty($policy['session_id']) ? (int)$policy['session_id'] : null,
                'reason' => (string)$reason,
            ], JSON_UNESCAPED_SLASHES);
        } elseif ($discount > 0 && $reason !== null) {
            $discountPolicySnapshot = json_encode([
                'name' => (string)$reason,
                'source' => 'admission_concession',
                'discount_type' => 'fixed_contract_amount',
                'discount_value' => $discount,
                'discount_scope' => 'package',
                'academic_year_no' => (int)$academicYearNo,
                'reason' => (string)$reason,
            ], JSON_UNESCAPED_SLASHES);
        }

        return [
            'gross' => $gross,
            'discount' => $discount,
            'net' => round(max(0.0, $gross - $discount), 2),
            'discount_reason' => $reason,
            'discount_policy_id' => !empty($policy['id']) ? (int)$policy['id'] : null,
            'discount_policy_snapshot' => $discountPolicySnapshot,
        ];
    }

    /**
     * Saves assigned fee plans and creates only the charge currently due.
     * Future installments remain contract terms until a scheduled billing run.
     */
    public function saveAssignmentsAndGenerateInvoices(
        int $studentId,
        array $assignments,
        string $userEmail,
        array $institution,
        ?int $sessionId = null,
        ?string $enrollmentDate = null,
        bool $hasActiveTransaction = false
    ): array {
        if ($studentId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid student ID.'];
        }

        if (empty($assignments)) {
            return ['status' => 'success', 'saved_assignments' => 0, 'invoice_ids' => []];
        }

        try {
            $contractScope = $this->resolveContractAdmission($studentId, $sessionId);
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
        $effectiveSessionId = (int)$contractScope['session_id'];
        $admissionId = (int)$contractScope['admission_id'];
        $effectiveEnrollmentDate = !empty($enrollmentDate) ? $enrollmentDate : (new DateTime('now', $this->instTz))->format('Y-m-d');

        if (!$hasActiveTransaction) {
            $this->conn->begin_transaction();
        }

        try {
            // Fail-closed dedupe by (student_id, fee_plan_id, active)
            $dupChk = $this->conn->prepare("SELECT id FROM student_fee_plan_assignments WHERE institution_id = ? AND session_id = ? AND admission_id = ? AND student_id = ? AND fee_plan_id = ? AND status = 'active' LIMIT 1");
            if (!$dupChk) {
                throw new Exception('Database error preparing duplicate assignment check: ' . $this->conn->error);
            }
            foreach ($assignments as $a) {
                $chkPlanId = (int)$a['fee_plan_id'];
                $dupChk->bind_param("iiiii", $this->institutionId, $effectiveSessionId, $admissionId, $studentId, $chkPlanId);
                $dupChk->execute();
                if ($dupChk->get_result()->num_rows > 0) {
                    $dupChk->close();
                    $planTitle = $a['plan_name'] ?? "ID {$chkPlanId}";
                    throw new Exception("Student already has an active assignment for package \"{$planTitle}\". Cannot assign duplicate package.");
                }
            }
            $dupChk->close();

            $insStmt = $this->conn->prepare("INSERT INTO student_fee_plan_assignments
                (institution_id, session_id, admission_id, student_id, fee_plan_id, financial_purpose, billing_mode, installment_count, first_installment_amount, second_installment_amount, recurring_amount, interval_months, academic_year_no, start_date, first_due_date, promise_due_date, arrangement_notes, discount_policy_id, discount_policy_snapshot, contract_gross_amount, contract_discount_amount, contract_net_amount, next_installment_no, next_due_date, defer_tuition_until_admission_paid, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");

            if (!$insStmt) {
                throw new Exception('Failed to prepare student fee package assignment insertion: ' . $this->conn->error);
            }

            $invoiceService = new FeeInvoiceService($this->conn, $this->institutionId, $effectiveSessionId, $this->instTz);
            $createdInvoiceIds = [];
            $savedAssignments = 0;
            $academicYearNo = $this->resolveStudentAcademicYearNo($studentId);
            $admissionFirst = count(array_filter($assignments, static fn(array $row): bool =>
                strtolower((string)($row['plan_type'] ?? '')) === 'admission'
                && ($row['billing_mode'] ?? '') === 'installments')) > 0;
            foreach ($assignments as $a) {
                $planId = (int)$a['fee_plan_id'];
                $planTitle = $a['plan_name'] ?? "ID {$planId}";
                $financialPurpose = match (strtolower((string)($a['plan_type'] ?? ''))) {
                    'admission' => 'admission',
                    'tuition', 'monthly', 'scholarship' => 'tuition',
                    default => 'other',
                };
                $holdTuition = $financialPurpose === 'tuition'
                    && ($admissionFirst || (int)($a['initial_installment_count'] ?? 1) === 0);
                if ($holdTuition && ($a['billing_mode'] ?? '') !== 'installments') {
                    throw new DomainException('Tuition must use installments when billing starts after admission is paid.');
                }
                $mode = $a['billing_mode'];
                $count = ($mode === 'installments') ? (int)$a['installment_count'] : ($mode === 'deferred' ? 2 : null);
                $initialInstallmentCount = $mode === 'installments' ? (int)($a['initial_installment_count'] ?? 1) : 1;
                $firstInstallmentAmount = in_array($mode, ['installments', 'deferred'], true) ? ($a['first_installment_amount'] ?? null) : null;
                $secondInstallmentAmount = $mode === 'installments' ? ($a['second_installment_amount'] ?? null) : null;
                $recurringAmount = $mode === 'installments' ? ($a['recurring_amount'] ?? null) : null;
                $intervalMonths = $mode === 'installments' ? (int)($a['interval_months'] ?? 1) : 1;
                $firstDue = !empty($a['first_due_date']) ? $a['first_due_date'] : $effectiveEnrollmentDate;
                $promiseDueDate = $mode === 'deferred' ? ($a['promise_due_date'] ?? null) : null;
                $arrangementNotes = $a['arrangement_notes'] ?? null;
                $pricing = $this->resolveContractPricing($studentId, $a, $academicYearNo, $effectiveSessionId);
                $contractGross = $pricing['gross'];
                $contractDiscount = $pricing['discount'];
                $contractNet = $pricing['net'];
                $discountPolicyId = $pricing['discount_policy_id'];
                $discountPolicySnapshot = $pricing['discount_policy_snapshot'];
                $scheduleFactor = $contractGross > 0 ? $contractNet / $contractGross : 1.0;
                if ($firstInstallmentAmount !== null) $firstInstallmentAmount = round((float)$firstInstallmentAmount * $scheduleFactor, 2);
                if ($secondInstallmentAmount !== null) $secondInstallmentAmount = round((float)$secondInstallmentAmount * $scheduleFactor, 2);
                if ($recurringAmount !== null) $recurringAmount = round((float)$recurringAmount * $scheduleFactor, 2);
                if ($mode === 'installments' && $initialInstallmentCount > 1) {
                    $recurringAmount ??= round($contractNet / (int)$count, 2);
                    $firstInstallmentAmount ??= round($recurringAmount * $initialInstallmentCount, 2);
                }
                $paymentCount = $mode === 'installments'
                    ? ($initialInstallmentCount === 0 ? (int)$count : max(2, (int)$count - $initialInstallmentCount + 1))
                    : (int)$count;
                $scheduleAmounts = $contractNet <= 0.009
                    ? [0.0]
                    : (in_array($mode, ['installments', 'deferred'], true)
                    ? $this->buildInstallmentAmounts($contractNet, $paymentCount, $firstInstallmentAmount, $recurringAmount, $secondInstallmentAmount)
                    : [$contractNet]);
                if ($mode === 'installments') {
                    $firstInstallmentAmount = round((float)$scheduleAmounts[0], 2);
                    $secondInstallmentAmount = $secondInstallmentAmount === null ? null : round((float)($scheduleAmounts[1] ?? 0), 2);
                    $recurringAmount = round((float)($scheduleAmounts[$secondInstallmentAmount === null ? 1 : 2] ?? $scheduleAmounts[1] ?? $scheduleAmounts[0]), 2);
                }
                $initialCharge = $scheduleAmounts[0];
                $nextInstallmentNo = 1;
                $nextDueDate = $holdTuition ? null : $firstDue;
                $deferTuition = $holdTuition ? 1 : 0;

                $insStmt->bind_param(
                    "iiiiissidddiissssisdddisi",
                    $this->institutionId,
                    $effectiveSessionId,
                    $admissionId,
                    $studentId,
                    $planId,
                    $financialPurpose,
                    $mode,
                    $count,
                    $firstInstallmentAmount,
                    $secondInstallmentAmount,
                    $recurringAmount,
                    $intervalMonths,
                    $academicYearNo,
                    $firstDue,
                    $firstDue,
                    $promiseDueDate,
                    $arrangementNotes,
                    $discountPolicyId,
                    $discountPolicySnapshot,
                    $contractGross,
                    $contractDiscount,
                    $contractNet,
                    $nextInstallmentNo,
                    $nextDueDate,
                    $deferTuition
                );
                if (!$insStmt->execute() || $insStmt->affected_rows !== 1) {
                    if ($this->conn->errno === 1062 || str_contains($insStmt->error, 'Duplicate entry') || str_contains($insStmt->error, 'uniq_sfpa_active_student_plan')) {
                        throw new Exception("Student already has an active assignment for package \"{$planTitle}\". Cannot assign duplicate package.");
                    }
                    throw new Exception('Failed to record fee package assignment: ' . $insStmt->error);
                }
                $savedAssignments++;
                $assignmentId = (int)$this->conn->insert_id;

                // The tuition contract is recorded now; its first challan starts after admission is settled.
                if ($holdTuition) {
                    continue;
                }

                // Create Invoices - fail closed if invoice creation returns error
                $planAmount = 0.0; // Automatically resolved from fee_plans by createInvoice
                $invoicePlanId = $planId;
                $invoiceTitle = $planTitle;
                $invoiceDiscountAmount = 0.0;
                $invoiceDiscountReason = null;
                $planType = strtolower((string)($a['plan_type'] ?? ''));
                $planName = strtolower((string)($a['plan_name'] ?? ''));
                $concessionType = $this->resolveStudentConcessionType($studentId, $effectiveSessionId);
                $isTuitionPlan = ($planType === 'tuition' || str_contains($planName, 'tuition'));
                $isScholarship = ($planType === 'scholarship' || str_contains($planName, 'scholarship'));

                if (!$isScholarship && $isTuitionPlan && in_array($concessionType, ['Quarter', 'Half', 'Full'], true)) {
                    $grossPlanAmount = (float)($a['total_amount'] ?? 0);
                    $rate = match($concessionType) {
                        'Quarter' => 0.25,
                        'Half'    => 0.50,
                        'Full'    => 0.75,
                        default   => 0.0
                    };
                    $invoiceDiscountAmount = round($grossPlanAmount * $rate, 2);
                    $invoiceDiscountReason = "{$concessionType} Freeship concession";
                    $planAmount = $grossPlanAmount;
                    $invoicePlanId = $planId;
                    $invoiceTitle = $planTitle;
                }

                $invoiceCount = $contractNet <= 0.009
                    ? 1
                    : (in_array($mode, ['installments', 'deferred'], true) ? (int)$count : 1);
                $initialInstallmentCount = $invoiceCount > 1 ? min($initialInstallmentCount, $invoiceCount - 1) : 1;
                $initialRange = $initialInstallmentCount > 1 ? '1-' . $initialInstallmentCount : '1';
                $invoiceTitle = $invoiceCount > 1
                    ? $invoiceTitle . ' (Installment ' . $initialRange . '/' . $invoiceCount . ')'
                    : $invoiceTitle;
                $invRes = $invoiceService->createInvoice(
                    $studentId,
                    $invoiceTitle,
                    $planAmount,
                    $firstDue,
                    $invoicePlanId,
                    0,
                    $userEmail,
                    $institution,
                    null,
                    true, // pass hasActiveTransaction = true so it does not commit enclosing transaction
                    null,
                    $academicYearNo,
                    $invoiceDiscountAmount,
                    $invoiceDiscountReason,
                    [
                        'assignment_id' => $assignmentId,
                        'billing_period_key' => $initialInstallmentCount > 1 ? 'installments:' . $initialRange : 'installment:1',
                        'charge_amount' => $initialCharge,
                        'installment_no' => 1,
                        'installment_count' => $invoiceCount,
                        'title' => $invoiceTitle,
                    ]
                );

                if (($invRes['status'] ?? '') !== 'success' || empty($invRes['invoice_id'])) {
                    throw new Exception($invRes['message'] ?? "Failed to create invoice for fee package ID {$planId}.");
                }

                $createdInvoiceIds[] = (int)$invRes['invoice_id'];

                $nextNo = $invoiceCount > 1 ? $initialInstallmentCount + 1 : null;
                $nextDate = null;
                if ($nextNo !== null) {
                    $nextDate = $mode === 'deferred'
                        ? (string)$promiseDueDate
                        : $this->generateInstallmentDueDates($firstDue, $paymentCount, $intervalMonths)[1];
                }
                $advance = $this->conn->prepare('UPDATE student_fee_plan_assignments SET next_installment_no = ?, next_due_date = ? WHERE id = ? AND institution_id = ?');
                if (!$advance) {
                    throw new RuntimeException('Unable to prepare the fee schedule advance.');
                }
                $advance->bind_param('isii', $nextNo, $nextDate, $assignmentId, $this->institutionId);
                if (!$advance->execute() || $advance->affected_rows !== 1) {
                    $error = $advance->error;
                    $advance->close();
                    throw new RuntimeException('Unable to advance the fee schedule. ' . $error);
                }
                $advance->close();
            }
            $insStmt->close();

            if (!$hasActiveTransaction) {
                if (!$this->conn->commit()) {
                    throw new RuntimeException('Unable to commit fee package assignments.');
                }
            }

            return [
                'status'            => 'success',
                'saved_assignments' => $savedAssignments,
                'invoice_ids'       => $createdInvoiceIds
            ];
        } catch (Throwable $e) {
            if (!$hasActiveTransaction) {
                $this->conn->rollback();
            }
            return [
                'status'  => 'error',
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Fetches current active fee plan assignments for a given student.
     */
    public function getStudentAssignments(int $studentId, ?int $sessionId = null): array {
        if ($studentId <= 0) {
            return [];
        }
        try {
            $contractScope = $this->resolveContractAdmission($studentId, $sessionId);
        } catch (Throwable) {
            return [];
        }
        $effectiveSessionId = (int)$contractScope['session_id'];
        $admissionId = (int)$contractScope['admission_id'];

        $stmt = $this->conn->prepare("
            SELECT a.id, a.institution_id, a.session_id, a.admission_id, a.student_id, a.fee_plan_id, a.financial_purpose,
                   a.billing_mode, a.installment_count, a.first_installment_amount, a.second_installment_amount, a.recurring_amount,
                   a.interval_months, a.academic_year_no, a.start_date, a.first_due_date, a.promise_due_date, a.arrangement_notes, a.status,
                   a.discount_policy_id, a.discount_policy_snapshot,
                   a.contract_gross_amount, a.contract_discount_amount, a.contract_net_amount,
                   a.next_installment_no, a.next_due_date,
                   fp.name AS plan_name, fp.plan_type, fp.total_amount
            FROM student_fee_plan_assignments a
            JOIN fee_plans fp ON a.fee_plan_id = fp.id
            WHERE a.student_id = ? AND a.institution_id = ? AND a.session_id = ? AND a.admission_id = ? AND a.status = 'active'
            ORDER BY a.id ASC
        ");
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param("iiii", $studentId, $this->institutionId, $effectiveSessionId, $admissionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $assignments = [];
        while ($row = $res->fetch_assoc()) {
            $assignments[] = $row;
        }
        $stmt->close();
        return $assignments;
    }

    private function canonicalAssignmentTerms(array $assignments): array {
        $canonical = [];
        foreach ($assignments as $assignment) {
            $mode = strtolower(trim((string)($assignment['billing_mode'] ?? 'annual')));
            $amount = static function(mixed $value): ?string {
                return $value === null || $value === '' ? null : number_format((float)$value, 2, '.', '');
            };
            $canonical[] = [
                'fee_plan_id' => (int)($assignment['fee_plan_id'] ?? 0),
                'billing_mode' => $mode,
                'installment_count' => $mode === 'installments'
                    ? (isset($assignment['installment_count']) && $assignment['installment_count'] !== ''
                        ? (int)$assignment['installment_count']
                        : null)
                    : ($mode === 'deferred' ? 2 : null),
                'first_installment_amount' => in_array($mode, ['installments', 'deferred'], true)
                    ? $amount($assignment['first_installment_amount'] ?? null)
                    : null,
                'second_installment_amount' => $mode === 'installments'
                    ? $amount($assignment['second_installment_amount'] ?? null)
                    : null,
                'recurring_amount' => $mode === 'installments'
                    ? $amount($assignment['recurring_amount'] ?? null)
                    : null,
                'interval_months' => $mode === 'installments' ? max(1, (int)($assignment['interval_months'] ?? 1)) : 1,
                'first_due_date' => trim((string)($assignment['first_due_date'] ?? '')) ?: null,
                'next_due_date' => trim((string)($assignment['next_due_date'] ?? '')) ?: null,
                'promise_due_date' => $mode === 'deferred'
                    ? (trim((string)($assignment['promise_due_date'] ?? '')) ?: null)
                    : null,
                'arrangement_notes' => trim((string)($assignment['arrangement_notes'] ?? '')) ?: null,
                'discount_policy_id' => !empty($assignment['discount_policy_id']) ? (int)$assignment['discount_policy_id'] : null,
            ];
        }
        usort($canonical, static fn(array $left, array $right): int => $left['fee_plan_id'] <=> $right['fee_plan_id']);
        return $canonical;
    }

    private function hasInvoiceHistoryForPlans(int $studentId, int $sessionId, array $planIds): bool {
        $planIds = array_values(array_unique(array_filter(array_map('intval', $planIds), static fn(int $id): bool => $id > 0)));
        if (!$planIds) return false;

        $placeholders = implode(',', array_fill(0, count($planIds), '?'));
        $stmt = $this->conn->prepare("SELECT 1
            FROM fee_invoices i
            WHERE i.institution_id = ? AND i.session_id = ? AND i.student_id = ?
              AND (
                  i.fee_plan_id IN ({$placeholders})
                  OR EXISTS (
                      SELECT 1
                      FROM fee_invoice_items fii
                      JOIN student_fee_plan_assignments owned
                        ON owned.id = fii.fee_assignment_id
                       AND owned.institution_id = fii.institution_id
                      WHERE fii.institution_id = i.institution_id
                        AND fii.invoice_id = i.id
                        AND owned.fee_plan_id IN ({$placeholders})
                  )
              )
            LIMIT 1");
        if (!$stmt) {
            throw new RuntimeException('Unable to verify existing package invoice history.');
        }
        $params = array_merge([$this->institutionId, $sessionId, $studentId], $planIds, $planIds);
        $types = str_repeat('i', count($params));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $exists;
    }

    private function updateInvoiceBackedAssignmentTerms(
        int $studentId,
        array $existingAssignments,
        array $cleanAssignments,
        string $userEmail
    ): array {
        $existingByPlan = [];
        foreach ($existingAssignments as $assignment) {
            $existingByPlan[(int)$assignment['fee_plan_id']] = $assignment;
        }
        $cleanByPlan = [];
        foreach ($cleanAssignments as $assignment) {
            $cleanByPlan[(int)$assignment['fee_plan_id']] = $assignment;
        }
        $existingPlanIds = array_keys($existingByPlan);
        $cleanPlanIds = array_keys($cleanByPlan);
        sort($existingPlanIds);
        sort($cleanPlanIds);
        if ($existingPlanIds !== $cleanPlanIds) {
            return [
                'status' => 'error',
                'message' => 'Packages with invoice history cannot be added, removed, or replaced from Edit Student. Keep the same packages and edit only future payment terms, or use a controlled finance adjustment.',
            ];
        }

        $changes = [];
        foreach ($existingByPlan as $planId => $existing) {
            $requested = $cleanByPlan[$planId];
            $assignmentId = (int)$existing['id'];
            if ((int)($existing['discount_policy_id'] ?? 0) !== (int)($requested['discount_policy_id'] ?? 0)) {
                return [
                    'status' => 'error',
                    'message' => 'A discount policy cannot be changed from Edit Student after invoices exist. Use the controlled finance adjustment workflow.',
                ];
            }
            $stats = $this->conn->prepare("SELECT
                    (SELECT COUNT(*) FROM fee_invoices fi
                       WHERE fi.institution_id = a.institution_id AND fi.fee_assignment_id = a.id
                         AND fi.status NOT IN ('cancelled','exempted'))
                    + (SELECT COUNT(DISTINCT legacy.id)
                       FROM fee_invoice_items fii
                       JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                       WHERE fii.institution_id = a.institution_id AND fii.fee_assignment_id = a.id
                         AND legacy.fee_assignment_id IS NULL
                         AND legacy.status NOT IN ('cancelled','exempted')) AS issued_count,
                    COALESCE((SELECT SUM(fi.total_amount) FROM fee_invoices fi
                       WHERE fi.institution_id = a.institution_id AND fi.fee_assignment_id = a.id
                         AND fi.status NOT IN ('cancelled','exempted')), 0)
                    + COALESCE((SELECT SUM(fii.amount - fii.discount_amount)
                       FROM fee_invoice_items fii
                       JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                       WHERE fii.institution_id = a.institution_id AND fii.fee_assignment_id = a.id
                         AND legacy.fee_assignment_id IS NULL
                         AND legacy.status NOT IN ('cancelled','exempted')), 0) AS issued_total,
                    COALESCE((SELECT MAX(fi.installment_no) FROM fee_invoices fi
                       WHERE fi.institution_id = a.institution_id AND fi.fee_assignment_id = a.id
                         AND fi.status NOT IN ('cancelled','exempted')), 0) AS last_installment_no,
                    (SELECT MAX(fi.due_date) FROM fee_invoices fi
                       WHERE fi.institution_id = a.institution_id AND fi.fee_assignment_id = a.id
                         AND fi.status NOT IN ('cancelled','exempted')) AS last_direct_due_date,
                    (SELECT MAX(legacy.due_date)
                       FROM fee_invoice_items fii
                       JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                       WHERE fii.institution_id = a.institution_id AND fii.fee_assignment_id = a.id
                         AND legacy.fee_assignment_id IS NULL
                         AND legacy.status NOT IN ('cancelled','exempted')) AS last_legacy_due_date
                FROM student_fee_plan_assignments a
                WHERE a.id = ? AND a.institution_id = ? AND a.student_id = ?");
            if (!$stats) throw new RuntimeException('Unable to inspect package billing history.');
            $stats->bind_param('iii', $assignmentId, $this->institutionId, $studentId);
            $stats->execute();
            $invoiceStats = $stats->get_result()->fetch_assoc() ?: [];
            $stats->close();

            $contractNet = round((float)($existing['contract_net_amount'] ?? 0), 2);
            if ($contractNet <= 0) {
                return ['status' => 'error', 'message' => 'This package predates contract snapshots. Run the fee-arrangement reconciliation before editing its future terms.'];
            }
            $issuedTotal = round((float)($invoiceStats['issued_total'] ?? 0), 2);
            $remainingUnbilled = round(max(0, $contractNet - $issuedTotal), 2);
            $lastInstallmentNo = max(1, (int)($invoiceStats['last_installment_no'] ?? 0));
            $mode = (string)$requested['billing_mode'];
            $nextNo = null;
            $nextDue = null;
            $count = null;
            $recurringAmount = null;
            $intervalMonths = 1;
            $promiseDueDate = null;

            if ($remainingUnbilled > 0) {
                if ($mode === 'installments') {
                    $count = (int)($requested['installment_count'] ?? 0);
                    $nextNo = $lastInstallmentNo + 1;
                    if ($count < $nextNo) {
                        return ['status' => 'error', 'message' => "Installment count for {$existing['plan_name']} must be at least {$nextNo}; {$lastInstallmentNo} installment(s) already exist."];
                    }
                    $recurringAmount = round((float)($requested['recurring_amount'] ?? 0), 2);
                    if ($recurringAmount <= 0) {
                        return ['status' => 'error', 'message' => "Enter a future installment amount for {$existing['plan_name']}."];
                    }
                    $remainingSlots = $count - $lastInstallmentNo;
                    if ($remainingSlots > 1 && ($recurringAmount * ($remainingSlots - 1)) >= $remainingUnbilled) {
                        return ['status' => 'error', 'message' => "The future installments for {$existing['plan_name']} exceed the unbilled package balance of Rs. " . number_format($remainingUnbilled, 2) . '.'];
                    }
                    $intervalMonths = max(1, (int)($requested['interval_months'] ?? 1));
                    $nextDue = (string)($requested['next_due_date'] ?? '');
                } elseif ($mode === 'deferred') {
                    if ($lastInstallmentNo > 1) {
                        return ['status' => 'error', 'message' => "{$existing['plan_name']} already has more than one issued charge and cannot be converted to a single promised balance."];
                    }
                    $count = 2;
                    $nextNo = 2;
                    $promiseDueDate = (string)($requested['promise_due_date'] ?? '');
                    $nextDue = $promiseDueDate;
                } else {
                    return ['status' => 'error', 'message' => "{$existing['plan_name']} still has an unbilled balance. Choose Installments or Promise / Deferred for its future billing terms."];
                }
                $date = DateTime::createFromFormat('Y-m-d', (string)$nextDue);
                if (!$date || $date->format('Y-m-d') !== $nextDue) {
                    return ['status' => 'error', 'message' => "Enter a valid next due date for {$existing['plan_name']}."];
                }
                $issuedDueDates = array_filter([
                    (string)($invoiceStats['last_direct_due_date'] ?? ''),
                    (string)($invoiceStats['last_legacy_due_date'] ?? ''),
                ]);
                $lastIssuedDueDate = $issuedDueDates ? max($issuedDueDates) : null;
                if ($lastIssuedDueDate !== null && $nextDue <= $lastIssuedDueDate) {
                    return ['status' => 'error', 'message' => "The next due date for {$existing['plan_name']} must be after the last issued due date ({$lastIssuedDueDate})."];
                }
            } else {
                $mode = (string)$existing['billing_mode'];
                $count = $existing['installment_count'] === null ? null : (int)$existing['installment_count'];
                $recurringAmount = $existing['recurring_amount'] === null ? null : round((float)$existing['recurring_amount'], 2);
                $intervalMonths = (int)($existing['interval_months'] ?? 1);
                $promiseDueDate = $existing['promise_due_date'] ?: null;
            }
            $secondAmount = $mode === (string)$existing['billing_mode']
                && $count === ($existing['installment_count'] === null ? null : (int)$existing['installment_count'])
                && $recurringAmount === ($existing['recurring_amount'] === null ? null : round((float)$existing['recurring_amount'], 2))
                ? $existing['second_installment_amount'] : null;

            $notes = trim((string)($requested['arrangement_notes'] ?? ''));
            $oldComparable = [
                'billing_mode' => (string)$existing['billing_mode'],
                'installment_count' => $existing['installment_count'] === null ? null : (int)$existing['installment_count'],
                'recurring_amount' => $existing['recurring_amount'] === null ? null : round((float)$existing['recurring_amount'], 2),
                'interval_months' => (int)($existing['interval_months'] ?? 1),
                'promise_due_date' => $existing['promise_due_date'] ?: null,
                'next_due_date' => $existing['next_due_date'] ?: null,
                'arrangement_notes' => trim((string)($existing['arrangement_notes'] ?? '')),
            ];
            $newComparable = [
                'billing_mode' => $mode,
                'installment_count' => $count,
                'recurring_amount' => $recurringAmount,
                'interval_months' => $intervalMonths,
                'promise_due_date' => $promiseDueDate ?: null,
                'next_due_date' => $nextDue ?: null,
                'arrangement_notes' => $notes,
            ];
            if ($oldComparable === $newComparable) continue;
            if (($existing['financial_purpose'] ?? '') === 'tuition' && empty($existing['next_due_date'])) {
                return ['status' => 'error', 'message' => 'Tuition payment terms remain on hold until the admission balance is fully settled.'];
            }
            if ($notes === '') {
                return ['status' => 'error', 'message' => "Add an arrangement note explaining the future-term change for {$existing['plan_name']}."];
            }

            $update = $this->conn->prepare("UPDATE student_fee_plan_assignments
                SET billing_mode = ?, installment_count = ?, recurring_amount = ?, second_installment_amount = ?, interval_months = ?,
                    promise_due_date = ?, arrangement_notes = ?, next_installment_no = ?, next_due_date = ?
                WHERE id = ? AND institution_id = ? AND student_id = ? AND status = 'active'");
            if (!$update) throw new RuntimeException('Unable to prepare the payment-term update.');
            $update->bind_param(
                'siddissisiii',
                $mode,
                $count,
                $recurringAmount,
                $secondAmount,
                $intervalMonths,
                $promiseDueDate,
                $notes,
                $nextNo,
                $nextDue,
                $assignmentId,
                $this->institutionId,
                $studentId
            );
            if (!$update->execute() || $update->affected_rows !== 1) {
                $error = $update->error;
                $update->close();
                throw new RuntimeException('Unable to update the future payment terms. ' . $error);
            }
            $update->close();
            $changes[] = ['assignment_id' => $assignmentId, 'old' => $oldComparable, 'new' => $newComparable];
        }

        if ($changes) {
            if (!logAdminAction(
                $this->conn,
                $this->institutionId,
                $userEmail,
                'STUDENT_FEE_ARRANGEMENT_UPDATE',
                'Updated future payment terms for Student ID ' . $studentId . ': ' . json_encode($changes, JSON_UNESCAPED_SLASHES)
            )) {
                throw new RuntimeException('Fee-arrangement audit event could not be recorded.');
            }
        }
        return [
            'status' => 'success',
            'primary_plan_id' => $this->pickPrimaryPlanId($cleanAssignments),
            'count' => count($cleanAssignments),
            'unchanged' => !$changes,
            'future_terms_updated' => (bool)$changes,
        ];
    }

    /**
     * Finance-page editor for one invoice-backed arrangement. Package identity,
     * contract pricing, issued invoices, discounts, and payments remain immutable.
     */
    public function updateFutureArrangement(
        int $studentId,
        int $assignmentId,
        array $terms,
        string $userEmail
    ): array {
        if ($studentId <= 0 || $assignmentId <= 0) {
            return ['status' => 'error', 'message' => 'Select a valid student payment arrangement.'];
        }
        $notes = trim((string)($terms['arrangement_notes'] ?? ''));
        if (mb_strlen($notes) < 5 || mb_strlen($notes) > 500) {
            return ['status' => 'error', 'message' => 'Enter a reason between 5 and 500 characters.'];
        }
        $mode = trim((string)($terms['billing_mode'] ?? ''));
        if (!in_array($mode, ['installments', 'deferred'], true)) {
            return ['status' => 'error', 'message' => 'Future terms must use monthly installments or a promised balance.'];
        }
        if ($mode === 'installments') {
            $installmentCount = (int)($terms['installment_count'] ?? 0);
            $recurringAmount = round((float)($terms['recurring_amount'] ?? 0), 2);
            $intervalMonths = (int)($terms['interval_months'] ?? 0);
            if ($installmentCount < 2 || $installmentCount > 14) {
                return ['status' => 'error', 'message' => 'Installment count must be between 2 and 14.'];
            }
            if ($recurringAmount <= 0) {
                return ['status' => 'error', 'message' => 'Enter a valid future installment amount.'];
            }
            if ($intervalMonths < 1 || $intervalMonths > 12) {
                return ['status' => 'error', 'message' => 'Installment interval must be between 1 and 12 months.'];
            }
        }
        $nextDue = trim((string)($mode === 'deferred'
            ? ($terms['promise_due_date'] ?? '')
            : ($terms['next_due_date'] ?? '')));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $nextDue, $this->instTz);
        if (!$date || $date->format('Y-m-d') !== $nextDue || $nextDue < (new DateTimeImmutable('today', $this->instTz))->format('Y-m-d')) {
            return ['status' => 'error', 'message' => 'The next payment date must be today or a future date.'];
        }

        $this->conn->begin_transaction();
        try {
            $lock = $this->conn->prepare("SELECT id FROM student_fee_plan_assignments
                WHERE id = ? AND institution_id = ? AND student_id = ? AND status = 'active' FOR UPDATE");
            if (!$lock) throw new RuntimeException('Unable to prepare the arrangement lock.');
            $lock->bind_param('iii', $assignmentId, $this->institutionId, $studentId);
            $lock->execute();
            $exists = (bool)$lock->get_result()->fetch_row();
            $lock->close();
            if (!$exists) throw new DomainException('The selected arrangement is unavailable or belongs to another institution.');

            $existing = $this->getStudentAssignments($studentId, $this->activeSessionId);
            if (!$existing) throw new DomainException('No active payment arrangements were found for this student.');
            $requested = $existing;
            $found = false;
            foreach ($requested as &$assignment) {
                if ((int)$assignment['id'] !== $assignmentId) continue;
                $found = true;
                $assignment['billing_mode'] = $mode;
                $assignment['arrangement_notes'] = $notes;
                if ($mode === 'installments') {
                    $assignment['installment_count'] = (int)($terms['installment_count'] ?? 0);
                    $assignment['recurring_amount'] = round((float)($terms['recurring_amount'] ?? 0), 2);
                    $assignment['interval_months'] = (int)($terms['interval_months'] ?? 1);
                    $assignment['next_due_date'] = $nextDue;
                    $assignment['promise_due_date'] = null;
                } else {
                    $assignment['installment_count'] = 2;
                    $assignment['recurring_amount'] = null;
                    $assignment['interval_months'] = 1;
                    $assignment['next_due_date'] = $nextDue;
                    $assignment['promise_due_date'] = $nextDue;
                }
                break;
            }
            unset($assignment);
            if (!$found) throw new DomainException('The selected arrangement is not active.');

            $result = $this->updateInvoiceBackedAssignmentTerms($studentId, $existing, $requested, $userEmail);
            if (($result['status'] ?? '') !== 'success') {
                throw new DomainException((string)($result['message'] ?? 'Unable to update future payment terms.'));
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the payment arrangement update.');
            return $result + ['message' => !empty($result['unchanged']) ? 'No future payment terms changed.' : 'Future payment terms updated successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to update future payment terms.'];
        }
    }

    /**
     * Lists active deferred contracts that can safely receive a promise date.
     * Contracts with an already-open challan are excluded to prevent duplicate debt.
     */
    public function getDeferredPromiseCandidates(
        string $targetClass = 'All',
        ?int $departmentId = null,
        ?int $technologyId = null,
        ?int $studentId = null
    ): array {
        if (!$this->activeSessionId) {
            return ['status' => 'error', 'message' => 'An active academic session is required.'];
        }

        $sql = "SELECT a.id AS assignment_id, a.student_id, a.contract_net_amount,
                       a.promise_due_date, a.next_due_date, a.arrangement_notes,
                       s.name AS student_name, s.roll_no, s.class_name,
                       fp.name AS plan_name,
                       COALESCE((SELECT SUM(i.total_amount) FROM fee_invoices i
                           WHERE i.institution_id = a.institution_id AND i.fee_assignment_id = a.id
                             AND i.status NOT IN ('cancelled','exempted')), 0)
                       + COALESCE((SELECT SUM(fii.amount - fii.discount_amount)
                           FROM fee_invoice_items fii
                           JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                           WHERE fii.institution_id = a.institution_id AND fii.fee_assignment_id = a.id
                             AND legacy.fee_assignment_id IS NULL
                             AND legacy.status NOT IN ('cancelled','exempted')), 0) AS billed_amount,
                       COALESCE((SELECT SUM(i.paid_amount) FROM fee_invoices i
                           WHERE i.institution_id = a.institution_id AND i.fee_assignment_id = a.id
                             AND i.status NOT IN ('cancelled','exempted')), 0)
                       + COALESCE((SELECT SUM(fii.paid_amount)
                           FROM fee_invoice_items fii
                           JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                           WHERE fii.institution_id = a.institution_id AND fii.fee_assignment_id = a.id
                             AND legacy.fee_assignment_id IS NULL
                             AND legacy.status NOT IN ('cancelled','exempted')), 0) AS paid_amount
                FROM student_fee_plan_assignments a
                JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id
                JOIN fee_plans fp ON fp.id = a.fee_plan_id AND fp.institution_id = a.institution_id
                LEFT JOIN technologies t
                  ON t.id = s.technology_id
                 AND EXISTS (
                     SELECT 1 FROM departments d_scope
                     WHERE d_scope.id = t.dept_id AND d_scope.institution_id = a.institution_id
                 )
                WHERE a.institution_id = ? AND a.session_id = ?
                  AND a.status = 'active' AND a.billing_mode = 'deferred'
                  AND a.financial_purpose <> 'admission'
                  AND a.contract_net_amount IS NOT NULL
                  AND s.status = 'active'";
        $types = 'ii';
        $params = [$this->institutionId, $this->activeSessionId];
        if ($targetClass !== 'All' && trim($targetClass) !== '') {
            $sql .= ' AND TRIM(s.class_name) = TRIM(?)';
            $types .= 's';
            $params[] = trim($targetClass);
        }
        if ($technologyId) {
            $sql .= ' AND s.technology_id = ?';
            $types .= 'i';
            $params[] = $technologyId;
        } elseif ($departmentId) {
            $sql .= ' AND t.dept_id = ?';
            $types .= 'i';
            $params[] = $departmentId;
        }
        if ($studentId !== null) {
            if ($studentId <= 0) return ['status' => 'error', 'message' => 'Select a valid student.'];
            $sql .= ' AND s.id = ?';
            $types .= 'i';
            $params[] = $studentId;
        }
        $sql .= ' ORDER BY s.roll_no, s.name, a.id';

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return ['status' => 'error', 'message' => 'Unable to prepare promise-date candidates.'];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        $blockedOpen = 0;
        while ($row = $result->fetch_assoc()) {
            $billed = round((float)$row['billed_amount'], 2);
            $paid = round((float)$row['paid_amount'], 2);
            $unbilled = round(max(0, (float)$row['contract_net_amount'] - $billed), 2);
            $open = round(max(0, $billed - $paid), 2);
            if ($unbilled <= 0) continue;
            if ($open > 0) {
                $blockedOpen++;
                continue;
            }
            $row['unbilled_amount'] = $unbilled;
            $row['existing_open_amount'] = $open;
            $row['has_existing_promise'] = !empty($row['promise_due_date']) || !empty($row['next_due_date']);
            $rows[] = $row;
        }
        $stmt->close();

        return [
            'status' => 'success',
            'count' => count($rows),
            'blocked_open_count' => $blockedOpen,
            'rows' => $rows,
        ];
    }

    /** Assigns one audited promise date to explicitly selected deferred contracts. */
    public function assignDeferredPromiseDates(
        array $assignmentIds,
        string $promiseDueDate,
        string $reason,
        bool $overrideExisting,
        string $userEmail
    ): array {
        $assignmentIds = array_values(array_unique(array_filter(array_map('intval', $assignmentIds), static fn(int $id): bool => $id > 0)));
        if (!$this->activeSessionId || !$assignmentIds || count($assignmentIds) > 500) {
            return ['status' => 'error', 'message' => 'Select between 1 and 500 eligible deferred students.'];
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a clear reason between 5 and 500 characters.'];
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $promiseDueDate, $this->instTz);
        $today = (new DateTimeImmutable('today', $this->instTz))->format('Y-m-d');
        if (!$date || $date->format('Y-m-d') !== $promiseDueDate || $promiseDueDate < $today) {
            return ['status' => 'error', 'message' => 'Promise due date must be today or a future date.'];
        }

        $placeholders = implode(',', array_fill(0, count($assignmentIds), '?'));
        $types = 'ii' . str_repeat('i', count($assignmentIds));
        $params = array_merge([$this->institutionId, $this->activeSessionId], $assignmentIds);
        $this->conn->begin_transaction();
        try {
            $lock = $this->conn->prepare("SELECT a.id, a.student_id, a.contract_net_amount,
                    a.promise_due_date, a.next_due_date, a.arrangement_notes
                FROM student_fee_plan_assignments a
                JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id
                WHERE a.institution_id = ? AND a.session_id = ?
                  AND a.id IN ($placeholders)
                  AND a.status = 'active' AND a.billing_mode = 'deferred'
                  AND a.financial_purpose <> 'admission' AND a.contract_net_amount IS NOT NULL
                  AND s.status = 'active'
                ORDER BY a.id FOR UPDATE");
            if (!$lock) throw new RuntimeException('Unable to prepare the promise-date lock.');
            $lock->bind_param($types, ...$params);
            $lock->execute();
            $assignments = $lock->get_result()->fetch_all(MYSQLI_ASSOC);
            $lock->close();
            if (count($assignments) !== count($assignmentIds)) {
                throw new DomainException('One or more selected arrangements are no longer eligible. Refresh the list and try again.');
            }

            $totals = $this->conn->prepare("SELECT
                    COALESCE((SELECT SUM(i.total_amount) FROM fee_invoices i
                        WHERE i.institution_id = ? AND i.fee_assignment_id = ?
                          AND i.status NOT IN ('cancelled','exempted')), 0)
                    + COALESCE((SELECT SUM(fii.amount - fii.discount_amount)
                        FROM fee_invoice_items fii
                        JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                        WHERE fii.institution_id = ? AND fii.fee_assignment_id = ?
                          AND legacy.fee_assignment_id IS NULL
                          AND legacy.status NOT IN ('cancelled','exempted')), 0) AS billed_amount,
                    COALESCE((SELECT SUM(i.paid_amount) FROM fee_invoices i
                        WHERE i.institution_id = ? AND i.fee_assignment_id = ?
                          AND i.status NOT IN ('cancelled','exempted')), 0)
                    + COALESCE((SELECT SUM(fii.paid_amount)
                        FROM fee_invoice_items fii
                        JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                        WHERE fii.institution_id = ? AND fii.fee_assignment_id = ?
                          AND legacy.fee_assignment_id IS NULL
                          AND legacy.status NOT IN ('cancelled','exempted')), 0) AS paid_amount");
            $update = $this->conn->prepare("UPDATE student_fee_plan_assignments
                SET promise_due_date = ?, next_due_date = ?, arrangement_notes = ?
                WHERE id = ? AND institution_id = ? AND session_id = ? AND status = 'active' AND billing_mode = 'deferred'");
            if (!$totals || !$update) throw new RuntimeException('Unable to prepare the promise-date update.');

            $changes = [];
            foreach ($assignments as $assignment) {
                $assignmentId = (int)$assignment['id'];
                $totals->bind_param(
                    'iiiiiiii',
                    $this->institutionId,
                    $assignmentId,
                    $this->institutionId,
                    $assignmentId,
                    $this->institutionId,
                    $assignmentId,
                    $this->institutionId,
                    $assignmentId
                );
                $totals->execute();
                $money = $totals->get_result()->fetch_assoc() ?: [];
                $billed = round((float)($money['billed_amount'] ?? 0), 2);
                $paid = round((float)($money['paid_amount'] ?? 0), 2);
                if (round((float)$assignment['contract_net_amount'] - $billed, 2) <= 0 || round(max(0, $billed - $paid), 2) > 0) {
                    throw new DomainException('One or more selected students now have no unbilled balance or already have an open challan. Refresh before assigning dates.');
                }
                $oldDate = (string)($assignment['promise_due_date'] ?: $assignment['next_due_date']);
                if ($oldDate !== '' && !$overrideExisting && $oldDate !== $promiseDueDate) {
                    throw new DomainException('An existing promise date was found. Enable Override existing dates to replace it.');
                }
                $existingNote = trim((string)($assignment['arrangement_notes'] ?? ''));
                $auditNote = "Promise date {$promiseDueDate} assigned: {$reason}";
                $notes = mb_substr($existingNote === '' ? $auditNote : $existingNote . ' ' . $auditNote, 0, 500);
                $update->bind_param('sssiii', $promiseDueDate, $promiseDueDate, $notes, $assignmentId, $this->institutionId, $this->activeSessionId);
                if (!$update->execute() || $update->affected_rows !== 1) {
                    throw new RuntimeException('A selected promise date could not be saved.');
                }
                $changes[] = ['assignment_id' => $assignmentId, 'student_id' => (int)$assignment['student_id'], 'old_date' => $oldDate ?: null, 'new_date' => $promiseDueDate];
            }
            $totals->close();
            $update->close();

            $details = json_encode(['reason' => $reason, 'override' => $overrideExisting, 'changes' => $changes], JSON_UNESCAPED_SLASHES);
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'STUDENT_FEE_PROMISE_DATES_ASSIGNED', $details ?: $reason)) {
                throw new RuntimeException('Promise-date audit event could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the promise-date assignment.');
            return ['status' => 'success', 'count' => count($changes), 'promise_due_date' => $promiseDueDate, 'message' => count($changes) . ' promise date(s) assigned successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if (!($e instanceof DomainException)) {
                error_log('Promise-date assignment failed: ' . $e->getMessage());
            }
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to assign promise dates. No arrangements were changed.'];
        }
    }

    /**
     * Returns the immutable audit trail for arrangement changes. This is exposed
     * only by the controller action protected with fee_invoice_adjust.
     */
    public function getArrangementHistory(int $studentId): array
    {
        if ($studentId <= 0) {
            return ['status' => 'error', 'message' => 'Select a valid student.'];
        }
        $studentStmt = $this->conn->prepare('SELECT id FROM students WHERE id = ? AND institution_id = ? LIMIT 1');
        if (!$studentStmt) return ['status' => 'error', 'message' => 'Unable to verify the student.'];
        $studentStmt->bind_param('ii', $studentId, $this->institutionId);
        $studentStmt->execute();
        $studentExists = (bool)$studentStmt->get_result()->fetch_row();
        $studentStmt->close();
        if (!$studentExists) return ['status' => 'error', 'message' => 'Student not found.'];

        $prefix = 'Updated future payment terms for Student ID ' . $studentId . ': ';
        $pattern = $prefix . '%';
        $stmt = $this->conn->prepare("SELECT id, admin_email, details, created_at
            FROM admin_logs
            WHERE institution_id = ? AND action = 'STUDENT_FEE_ARRANGEMENT_UPDATE' AND details LIKE ?
            ORDER BY id DESC LIMIT 50");
        if (!$stmt) return ['status' => 'error', 'message' => 'Unable to load arrangement history.'];
        $stmt->bind_param('is', $this->institutionId, $pattern);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $history = [];
        foreach ($rows as $row) {
            $details = (string)($row['details'] ?? '');
            if (strncmp($details, $prefix, strlen($prefix)) !== 0) continue;
            $changes = json_decode(substr($details, strlen($prefix)), true);
            if (!is_array($changes)) $changes = [];
            $history[] = [
                'id' => (int)$row['id'],
                'actor' => (string)$row['admin_email'],
                'created_at' => (string)$row['created_at'],
                'changes' => $changes,
            ];
        }
        return ['status' => 'success', 'history' => $history];
    }

    /**
     * Updates student assignments when modifying a student record. Invoice-backed
     * packages keep their identity and contract snapshot; only future terms change.
     */
    public function updateStudentAssignments(
        int $studentId,
        array $assignments,
        string $userEmail,
        ?int $sessionId = null,
        bool $hasActiveTransaction = false,
        ?int $expectedAdmissionId = null
    ): array {
        if ($studentId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid student ID.'];
        }

        try {
            $contractScope = $this->resolveContractAdmission($studentId, $sessionId, $expectedAdmissionId);
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
        $effectiveSessionId = (int)$contractScope['session_id'];
        $admissionId = (int)$contractScope['admission_id'];

        $existingAssignments = $this->getStudentAssignments($studentId, $effectiveSessionId);
        $existingPolicyIds = array_values(array_unique(array_filter(array_map(
            static fn(array $assignment): int => (int)($assignment['discount_policy_id'] ?? 0),
            $existingAssignments
        ))));
        $val = $this->validateAssignments(
            $assignments,
            $effectiveSessionId,
            null,
            null,
            null,
            $existingPolicyIds,
            true
        );
        if (!$val['valid']) {
            return ['status' => 'error', 'message' => $val['message']];
        }
        $cleanAssignments = $val['assignments'];
        $primaryPlanId = $this->pickPrimaryPlanId($cleanAssignments);

        $termsChanged = $this->canonicalAssignmentTerms($existingAssignments) !== $this->canonicalAssignmentTerms($cleanAssignments);
        if (!$termsChanged) {
            return [
                'status' => 'success',
                'primary_plan_id' => $primaryPlanId,
                'count' => count($cleanAssignments),
                'unchanged' => true,
            ];
        }

        $affectedPlanIds = array_merge(
            array_column($existingAssignments, 'fee_plan_id'),
            array_column($cleanAssignments, 'fee_plan_id')
        );
        try {
            if ($this->hasInvoiceHistoryForPlans($studentId, $effectiveSessionId, $affectedPlanIds)) {
                if (!$hasActiveTransaction) $this->conn->begin_transaction();
                try {
                    $result = $this->updateInvoiceBackedAssignmentTerms($studentId, $existingAssignments, $cleanAssignments, $userEmail);
                    if (($result['status'] ?? '') !== 'success') {
                        if (!$hasActiveTransaction) $this->conn->rollback();
                        return $result;
                    }
                    if (!$hasActiveTransaction && !$this->conn->commit()) {
                        throw new RuntimeException('Unable to commit the future payment-term update.');
                    }
                    return $result;
                } catch (Throwable $historyError) {
                    if (!$hasActiveTransaction) $this->conn->rollback();
                    return ['status' => 'error', 'message' => $historyError->getMessage()];
                }
            }
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }

        if (!$hasActiveTransaction) {
            $this->conn->begin_transaction();
        }

        try {
            // Mark existing assignments inactive
            $updOld = $this->conn->prepare("UPDATE student_fee_plan_assignments SET status = 'replaced' WHERE student_id = ? AND institution_id = ? AND session_id = ? AND admission_id = ? AND status = 'active'");
            if (!$updOld) {
                throw new Exception('Database error preparing assignment retirement: ' . $this->conn->error);
            }
            $updOld->bind_param("iiii", $studentId, $this->institutionId, $effectiveSessionId, $admissionId);
            if (!$updOld->execute()) {
                $err = $updOld->error;
                $updOld->close();
                throw new Exception('Database error retiring previous fee package assignments: ' . $err);
            }
            $updOld->close();

            // Insert new active assignments
            if (!empty($cleanAssignments)) {
                $academicYearNo = $this->resolveStudentAcademicYearNo($studentId);
                $insStmt = $this->conn->prepare("INSERT INTO student_fee_plan_assignments
                    (institution_id, session_id, admission_id, student_id, fee_plan_id, financial_purpose, billing_mode, installment_count, first_installment_amount, second_installment_amount, recurring_amount, interval_months, academic_year_no, start_date, first_due_date, promise_due_date, arrangement_notes, discount_policy_id, discount_policy_snapshot, contract_gross_amount, contract_discount_amount, contract_net_amount, next_installment_no, next_due_date, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");

                if (!$insStmt) {
                    throw new Exception('Database error preparing assignment insertion: ' . $this->conn->error);
                }

                foreach ($cleanAssignments as $a) {
                    $pid = (int)$a['fee_plan_id'];
                    $financialPurpose = match (strtolower((string)($a['plan_type'] ?? ''))) {
                        'admission' => 'admission',
                        'tuition', 'monthly', 'scholarship' => 'tuition',
                        default => 'other',
                    };
                    $mode = $a['billing_mode'];
                    $count = ($mode === 'installments') ? (int)$a['installment_count'] : ($mode === 'deferred' ? 2 : null);
                    $firstInstallmentAmount = in_array($mode, ['installments', 'deferred'], true) ? ($a['first_installment_amount'] ?? null) : null;
                    $secondInstallmentAmount = $mode === 'installments' ? ($a['second_installment_amount'] ?? null) : null;
                    $recurringAmount = $mode === 'installments' ? ($a['recurring_amount'] ?? null) : null;
                    $intervalMonths = $mode === 'installments' ? (int)($a['interval_months'] ?? 1) : 1;
                    $firstDue = $a['first_due_date']
                        ?? (new DateTimeImmutable('today', $this->instTz))->format('Y-m-d');
                    $promiseDueDate = $mode === 'deferred' ? ($a['promise_due_date'] ?? null) : null;
                    $arrangementNotes = $a['arrangement_notes'] ?? null;
                    $pricing = $this->resolveContractPricing($studentId, $a, $academicYearNo, $effectiveSessionId);
                    $contractGross = $pricing['gross'];
                    $contractDiscount = $pricing['discount'];
                    $contractNet = $pricing['net'];
                    $discountPolicyId = $pricing['discount_policy_id'];
                    $discountPolicySnapshot = $pricing['discount_policy_snapshot'];
                    $scheduleFactor = $contractGross > 0 ? $contractNet / $contractGross : 1.0;
                    if ($firstInstallmentAmount !== null) $firstInstallmentAmount = round((float)$firstInstallmentAmount * $scheduleFactor, 2);
                    if ($secondInstallmentAmount !== null) $secondInstallmentAmount = round((float)$secondInstallmentAmount * $scheduleFactor, 2);
                    if ($recurringAmount !== null) $recurringAmount = round((float)$recurringAmount * $scheduleFactor, 2);
                    if ($mode === 'installments') {
                        $scheduleAmounts = $contractNet <= 0.009
                            ? [0.0]
                            : $this->buildInstallmentAmounts($contractNet, (int)$count, $firstInstallmentAmount, $recurringAmount, $secondInstallmentAmount);
                        $firstInstallmentAmount = round((float)$scheduleAmounts[0], 2);
                        $secondInstallmentAmount = $secondInstallmentAmount === null ? null : round((float)($scheduleAmounts[1] ?? 0), 2);
                        $recurringAmount = round((float)($scheduleAmounts[$secondInstallmentAmount === null ? 1 : 2] ?? $scheduleAmounts[1] ?? $scheduleAmounts[0]), 2);
                    }
                    $nextInstallmentNo = 1;
                    $nextDueDate = $firstDue;

                    $insStmt->bind_param(
                        "iiiiissidddiissssisdddis",
                        $this->institutionId,
                        $effectiveSessionId,
                        $admissionId,
                        $studentId,
                        $pid,
                        $financialPurpose,
                        $mode,
                        $count,
                        $firstInstallmentAmount,
                        $secondInstallmentAmount,
                        $recurringAmount,
                        $intervalMonths,
                        $academicYearNo,
                        $firstDue,
                        $firstDue,
                        $promiseDueDate,
                        $arrangementNotes,
                        $discountPolicyId,
                        $discountPolicySnapshot,
                        $contractGross,
                        $contractDiscount,
                        $contractNet,
                        $nextInstallmentNo,
                        $nextDueDate
                    );
                    if (!$insStmt->execute() || $insStmt->affected_rows !== 1) {
                        $err = $insStmt->error;
                        $errno = $this->conn->errno;
                        $insStmt->close();
                        if ($errno === 1062 || str_contains($err, 'Duplicate entry') || str_contains($err, 'uniq_sfpa_active_student_plan')) {
                            throw new Exception("Duplicate fee package assignment detected. Each package can only be assigned once per student.");
                        }
                        throw new Exception('Failed to insert updated fee package assignment: ' . $err);
                    }
                }
                $insStmt->close();
            }

            // Keep students.fee_plan_id synchronized with primary plan
            $syncStudent = $this->conn->prepare("UPDATE students SET fee_plan_id = ? WHERE id = ? AND institution_id = ?");
            if (!$syncStudent) {
                throw new Exception('Database error preparing primary plan synchronization: ' . $this->conn->error);
            }
            $syncStudent->bind_param("iii", $primaryPlanId, $studentId, $this->institutionId);
            if (!$syncStudent->execute()) {
                $err = $syncStudent->error;
                $syncStudent->close();
                throw new Exception('Failed to synchronize primary fee package: ' . $err);
            }
            $syncStudent->close();

            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_FEE_PLANS_UPDATE", "Updated fee package assignments for Student ID: $studentId (Primary Package: " . ($primaryPlanId ?? 'None') . ")")) {
                throw new RuntimeException('Unable to record the fee package update audit event.');
            }

            if (!$hasActiveTransaction) {
                if (!$this->conn->commit()) {
                    throw new RuntimeException('Unable to commit updated fee package assignments.');
                }
            }

            return [
                'status'          => 'success',
                'primary_plan_id' => $primaryPlanId,
                'count'           => count($cleanAssignments)
            ];
        } catch (Throwable $e) {
            if (!$hasActiveTransaction) {
                $this->conn->rollback();
            }
            return [
                'status'  => 'error',
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Generates an array of $parts monthly spaced due dates (Y-m-d)
     * without day overflow across differing month lengths.
     */
    public function generateInstallmentDueDates(string $baseDate, int $parts, int $intervalMonths = 1): array {
        $baseDt = DateTime::createFromFormat('Y-m-d', $baseDate) ?: new DateTime('now', $this->instTz);
        $year = (int)$baseDt->format('Y');
        $month = (int)$baseDt->format('m');
        $day = (int)$baseDt->format('d');

        $dueDates = [];
        for ($i = 0; $i < $parts; $i++) {
            if ($i === 0) {
                $dueDates[] = $baseDt->format('Y-m-d');
                continue;
            }

            $targetMonth = $month + ($i * max(1, $intervalMonths));
            $targetYear = $year + intdiv($targetMonth - 1, 12);
            $targetMonth = (($targetMonth - 1) % 12) + 1;
            $maxDays = (int)(new DateTime("$targetYear-$targetMonth-01"))->format('t');
            $targetDay = min($day, $maxDays);

            $dueDates[] = sprintf('%04d-%02d-%02d', $targetYear, $targetMonth, $targetDay);
        }

        return $dueDates;
    }

    /**
     * Builds a configurable schedule while keeping the package total authoritative.
     * The final installment absorbs the exact remaining balance.
     */
    public function buildInstallmentAmounts(float $total, int $parts, ?float $firstAmount, ?float $recurringAmount, ?float $secondAmount = null): array {
        $total = round($total, 2);
        if ($total <= 0 || $parts < 2 || $parts > 14) {
            throw new InvalidArgumentException('Invalid installment schedule total or count.');
        }
        $first = round($firstAmount ?? $recurringAmount ?? ($total / $parts), 2);
        $recurring = $recurringAmount !== null
            ? round($recurringAmount, 2)
            : ($firstAmount !== null
                ? round(($total - $first) / ($parts - 1), 2)
                : $first);
        if ($first <= 0 || $recurring <= 0 || ($secondAmount !== null && $secondAmount <= 0)) {
            throw new InvalidArgumentException('Installment amounts must be greater than zero.');
        }

        $amounts = [];
        $remaining = $total;
        for ($index = 0; $index < $parts - 1; $index++) {
            $amount = $index === 0 ? $first : ($index === 1 && $secondAmount !== null ? round($secondAmount, 2) : $recurring);
            if ($amount >= $remaining) {
                throw new InvalidArgumentException('The installment amounts exceed the package balance before the final installment.');
            }
            $amounts[] = $amount;
            $remaining = round($remaining - $amount, 2);
        }
        if ($remaining <= 0) {
            throw new InvalidArgumentException('The final installment must be greater than zero.');
        }
        $amounts[] = $remaining;
        return $amounts;
    }

    /**
     * Dispatches deferred invoice email notifications after the enclosing transaction has committed.
     * For installment plans, dispatches the notification for the first installment (Inst 1/N)
     * and standalone/annual invoices, preventing email floods on future installments.
     *
     * @param int[] $invoiceIds Array of created invoice IDs
     * @param array $institution Institution details including institution_name
     * @param bool $onlyInitialInstallments If true, only notifies installment_no = 1 for installment plans
     * @return int Number of successfully dispatched emails
     */
    public function dispatchInvoiceNotifications(array $invoiceIds, array $institution, bool $onlyInitialInstallments = true): int {
        $validIds = array_values(array_filter(array_map('intval', $invoiceIds), fn($id) => $id > 0));
        if (empty($validIds)) {
            return 0;
        }

        $targetIds = [];
        if ($onlyInitialInstallments) {
            $placeholders = implode(',', array_fill(0, count($validIds), '?'));
            $types = str_repeat('i', count($validIds)) . 'i';
            $params = array_merge($validIds, [$this->institutionId]);

            $stmt = $this->conn->prepare("SELECT id FROM fee_invoices 
                WHERE id IN ($placeholders) 
                  AND institution_id = ? 
                  AND (installment_no IS NULL OR installment_no = 1)
                ORDER BY id ASC");
            if ($stmt) {
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $targetIds[] = (int)$r['id'];
                }
                $stmt->close();
            } else {
                error_log("Failed to prepare deferred notification filter query: " . $this->conn->error);
                return 0; // Fail closed: do not blast all installments if filter query cannot prepare
            }
        } else {
            $targetIds = $validIds;
        }

        if (empty($targetIds)) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
        $types = str_repeat('i', count($targetIds)) . 'i';
        $params = array_merge($targetIds, [$this->institutionId]);
        $stmt = $this->conn->prepare("SELECT fi.id, fi.consumer_number, fi.title, fi.total_amount, fi.due_date, fi.token, s.name, s.roll_no, COALESCE(NULLIF(u.email, ''), s.email) AS student_email
                                      FROM fee_invoices fi
                                      JOIN students s ON fi.student_id = s.id AND s.institution_id = fi.institution_id
                                      LEFT JOIN users u ON u.id = (
                                          SELECT u2.id FROM users u2
                                          WHERE u2.institution_id = fi.institution_id
                                            AND u2.role = 'student'
                                            AND u2.username IN (s.username, s.roll_no)
                                          ORDER BY (u2.username = s.username) DESC, u2.id DESC
                                          LIMIT 1
                                      )
                                      WHERE fi.id IN ($placeholders) AND fi.institution_id = ?
                                      ORDER BY fi.due_date ASC, fi.id ASC");
        if (!$stmt) {
            error_log("Failed to prepare deferred invoice bundle query: " . $this->conn->error);
            return 0;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $invoices = [];
        while ($row = $res->fetch_assoc()) {
            $invoices[] = $row;
        }
        $stmt->close();

        if (empty($invoices) || empty($invoices[0]['student_email'])) {
            return 0;
        }

        $total = 0.0;
        $ids = [];
        $titles = [];
        $tokens = [];
        foreach ($invoices as $invoice) {
            $total += (float)$invoice['total_amount'];
            $ids[] = (string)($invoice['consumer_number'] ?: $invoice['id']);
            $titles[] = (string)$invoice['title'];
            if (!empty($invoice['token'])) {
                $tokens[] = (string)$invoice['token'];
            }
        }

        $invoiceUrl = count($tokens) > 1
            ? EmailService::getAppBaseUrl('print-bulk-challans?tokens=' . rawurlencode(implode(',', $tokens)))
            : EmailService::getAppBaseUrl('print-challan?token=' . rawurlencode($tokens[0] ?? ''));

        try {
            $delivery = EmailService::sendFeeInvoice(
                $this->institutionId,
                $invoices[0]['student_email'],
                $invoices[0]['name'],
                implode(' + ', array_unique($titles)),
                $total,
                $invoices[0]['due_date'],
                implode(', ', $ids),
                $institution['institution_name'] ?? 'Your Institution',
                $invoices[0]['roll_no'] ?? 'N/A',
                $invoiceUrl,
                ['business_type' => 'fee_invoice_bundle', 'business_id' => implode(',', array_map('intval', $targetIds))]
            );
            if (empty($delivery['accepted'])) {
                return 0;
            }
            return 1;
        } catch (Throwable $e) {
            error_log("Deferred invoice bundle notification failed: " . $e->getMessage());
            return 0;
        }
    }

}
