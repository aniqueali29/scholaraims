<?php
/**
 * ScholarAIMS - Student Fee Plan Assignment & Installment Splitting Service
 *
 * Handles:
 * - Multi-plan assignments per student (e.g. One-time Admission Package + Installment Tuition Plan)
 * - Strict multi-tenant isolation and cross-tenant validation (institution_id scoped)
 * - Primary fee plan resolution to ensure backward compatibility with students.fee_plan_id
 * - Invoice lifecycle generation for assigned fee plans (one-time, annual, or split installments)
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
                if (!in_array($billingMode, ['one_time', 'annual', 'installments'], true)) {
                    $billingMode = 'annual';
                }

                $installmentCount = null;
                if ($billingMode === 'installments') {
                    $installmentCount = (isset($row['installment_count']) && $row['installment_count'] !== '') ? intval($row['installment_count']) : 8;
                }

                $firstDueDate = !empty($row['first_due_date']) ? trim((string)$row['first_due_date']) : null;

                $normalized[] = [
                    'fee_plan_id'       => $planId,
                    'billing_mode'      => $billingMode,
                    'installment_count' => $installmentCount,
                    'first_due_date'    => $firstDueDate,
                    'start_date'        => $firstDueDate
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
                'start_date'        => null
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
        ?string $className = null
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

        // Cross-tenant or invalid plan check
        foreach ($planIds as $pid) {
            if (!isset($foundPlans[$pid])) {
                return ['valid' => false, 'message' => 'Invalid fee package selected. One or more packages are inactive, belong to another institution, or do not match the academic session.'];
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

        if ($technologyId !== null && $technologyId > 0) {
            $specificStmt = $this->conn->prepare("
                SELECT id, name
                FROM fee_plans
                WHERE institution_id = ?
                  AND is_active = 1
                  AND plan_type = ?
                  AND technology_id = ?
                  AND (department_id IS NULL OR department_id = ?)
                  AND (session_id IS NULL OR session_id = ?)
                  AND (applies_to_class IS NULL OR applies_to_class = '' OR applies_to_class = ?)
                LIMIT 1
            ");
            if (!$specificStmt) {
                return ['valid' => false, 'message' => 'Database error during technology-specific fee package validation.'];
            }
            foreach ($planIds as $pid) {
                $plan = $foundPlans[$pid];
                if (!empty($plan['technology_id'])) {
                    continue;
                }
                $planType = (string)$plan['plan_type'];
                $effectiveDepartmentId = (int)($departmentId ?? 0);
                $effectiveSessionId = (int)($sessionId ?? 0);
                $effectiveClassName = trim((string)$className);
                $specificStmt->bind_param('isiiis', $this->institutionId, $planType, $technologyId, $effectiveDepartmentId, $effectiveSessionId, $effectiveClassName);
                $specificStmt->execute();
                $specificPlan = $specificStmt->get_result()->fetch_assoc();
                if ($specificPlan) {
                    $specificStmt->close();
                    return [
                        'valid' => false,
                        'message' => 'A technology-specific fee package is configured for this admission. Select "' . (string)$specificPlan['name'] . '" instead of the generic package.'
                    ];
                }
            }
            $specificStmt->close();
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
            if (!in_array($mode, ['one_time', 'annual', 'installments'], true)) {
                $mode = 'annual';
            }

            $instCount = null;
            if ($mode === 'installments') {
                if (!isset($a['installment_count']) || $a['installment_count'] === '' || $a['installment_count'] === null) {
                    $instCount = 8;
                } else {
                    $instCount = (int)$a['installment_count'];
                    if ($instCount < 2 || $instCount > 14) {
                        return ['valid' => false, 'message' => "Installment count must be between 2 and 14 (provided: {$instCount})."];
                    }
                }
            }

            $firstDueDate = $a['first_due_date'] ?? null;
            if (!empty($firstDueDate)) {
                $dObj = DateTime::createFromFormat('Y-m-d', $firstDueDate);
                if (!$dObj || $dObj->format('Y-m-d') !== $firstDueDate) {
                    return ['valid' => false, 'message' => "Invalid due date format: {$firstDueDate}."];
                }
            }

            $sanitized[] = [
                'fee_plan_id'       => $pid,
                'plan_name'         => $foundPlans[$pid]['name'],
                'plan_type'         => $foundPlans[$pid]['plan_type'],
                'total_amount'      => (float)$foundPlans[$pid]['total_amount'],
                'billing_mode'      => $mode,
                'installment_count' => $instCount,
                'first_due_date'    => $firstDueDate,
                'start_date'        => $firstDueDate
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

        $className = strtolower((string)($row['class_name'] ?? ''));
        if (str_contains($className, '3') || str_contains($className, 'third')) return 3;
        if (str_contains($className, '2') || str_contains($className, 'second')) return 2;
        if (str_contains($className, '1') || str_contains($className, 'first')) return 1;
        return null;
    }

    private function resolveStudentConcessionType(int $studentId): string {
        $stmt = $this->conn->prepare("
            SELECT concession_type
            FROM student_admissions
            WHERE student_id = ? AND institution_id = ? AND status = 'active'
            ORDER BY id DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return 'None';
        }

        $stmt->bind_param("ii", $studentId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $type = trim((string)($row['concession_type'] ?? 'None'));
        return $type !== '' ? $type : 'None';
    }

    private function resolveLegacyFirstYearConcessionTarget(int $studentId, array $assignments, ?int $academicYearNo): ?array {
        if ((int)$academicYearNo !== 1 || count($assignments) !== 2) {
            return null;
        }

        $hasAdmission = false;
        $hasTuition = false;
        $gross = 0.0;
        $admissionAmount = 0.0;

        foreach ($assignments as $assignment) {
            $planType = strtolower((string)($assignment['plan_type'] ?? ''));
            $planName = strtolower((string)($assignment['plan_name'] ?? ''));
            $amount = (float)($assignment['total_amount'] ?? 0);
            $gross += $amount;

            if ($planType === 'admission' || str_contains($planName, 'admission')) {
                $hasAdmission = true;
                $admissionAmount += $amount;
            }
            if ($planType === 'tuition' || str_contains($planName, 'tuition')) {
                $hasTuition = true;
            }
        }

        if (!$hasAdmission || !$hasTuition || $gross < 59000 || $gross > 61000) {
            return null;
        }

        $concession = $this->resolveStudentConcessionType($studentId);
        $targetByConcession = [
            'None'    => 60000.0,
            'Quarter' => 50000.0,
            'Half'    => 40000.0,
            'Full'    => 30000.0,
        ];
        if (!array_key_exists($concession, $targetByConcession)) {
            return null;
        }

        $targetTotal = $targetByConcession[$concession];
        return [
            'total_amount' => $targetTotal,
            'tuition_amount' => max(0.0, round($targetTotal - $admissionAmount, 2)),
        ];
    }

    /**
     * Saves assigned fee plans to student_fee_plan_assignments and generates
     * matching invoices (one-time invoice or split installment invoices).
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

        $effectiveSessionId = $sessionId ?? $this->activeSessionId;
        $effectiveEnrollmentDate = !empty($enrollmentDate) ? $enrollmentDate : (new DateTime('now', $this->instTz))->format('Y-m-d');

        if (!$hasActiveTransaction) {
            $this->conn->begin_transaction();
        }

        try {
            // Fail-closed dedupe by (student_id, fee_plan_id, active)
            $dupChk = $this->conn->prepare("SELECT id FROM student_fee_plan_assignments WHERE institution_id = ? AND student_id = ? AND fee_plan_id = ? AND status = 'active' LIMIT 1");
            if (!$dupChk) {
                throw new Exception('Database error preparing duplicate assignment check: ' . $this->conn->error);
            }
            foreach ($assignments as $a) {
                $chkPlanId = (int)$a['fee_plan_id'];
                $dupChk->bind_param("iii", $this->institutionId, $studentId, $chkPlanId);
                $dupChk->execute();
                if ($dupChk->get_result()->num_rows > 0) {
                    $dupChk->close();
                    $planTitle = $a['plan_name'] ?? "ID {$chkPlanId}";
                    throw new Exception("Student already has an active assignment for package \"{$planTitle}\". Cannot assign duplicate package.");
                }
            }
            $dupChk->close();

            $insStmt = $this->conn->prepare("INSERT INTO student_fee_plan_assignments
                (institution_id, session_id, student_id, fee_plan_id, billing_mode, installment_count, academic_year_no, start_date, first_due_date, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");

            if (!$insStmt) {
                throw new Exception('Failed to prepare student fee package assignment insertion: ' . $this->conn->error);
            }

            $invoiceService = new FeeInvoiceService($this->conn, $this->institutionId, $effectiveSessionId, $this->instTz);
            $createdInvoiceIds = [];
            $savedAssignments = 0;
            $academicYearNo = $this->resolveStudentAcademicYearNo($studentId);
            $legacyConcessionTarget = $this->resolveLegacyFirstYearConcessionTarget($studentId, $assignments, $academicYearNo);

            foreach ($assignments as $a) {
                $planId = (int)$a['fee_plan_id'];
                $planTitle = $a['plan_name'] ?? "ID {$planId}";
                $mode = $a['billing_mode'];
                $count = ($mode === 'installments') ? (int)($a['installment_count'] ?? 8) : null;
                $firstDue = !empty($a['first_due_date']) ? $a['first_due_date'] : $effectiveEnrollmentDate;

                $insStmt->bind_param(
                    "iiiisiiss",
                    $this->institutionId,
                    $effectiveSessionId,
                    $studentId,
                    $planId,
                    $mode,
                    $count,
                    $academicYearNo,
                    $firstDue,
                    $firstDue
                );
                if (!$insStmt->execute()) {
                    if ($this->conn->errno === 1062 || str_contains($insStmt->error, 'Duplicate entry') || str_contains($insStmt->error, 'uniq_sfpa_active_student_plan')) {
                        throw new Exception("Student already has an active assignment for package \"{$planTitle}\". Cannot assign duplicate package.");
                    }
                    throw new Exception('Failed to record fee package assignment: ' . $insStmt->error);
                }
                $savedAssignments++;

                // Create Invoices - fail closed if invoice creation returns error
                $planAmount = 0.0; // Automatically resolved from fee_plans by createInvoice
                $invoicePlanId = $planId;
                $invoiceTitle = $planTitle;
                $invoiceDiscountAmount = 0.0;
                $invoiceDiscountReason = null;
                $planType = strtolower((string)($a['plan_type'] ?? ''));
                $planName = strtolower((string)($a['plan_name'] ?? ''));
                $concessionType = $this->resolveStudentConcessionType($studentId);
                $isTuitionPlan = ($planType === 'tuition' || str_contains($planName, 'tuition'));
                $isScholarship = ($planType === 'scholarship' || str_contains($planName, 'scholarship'));

                if ($legacyConcessionTarget !== null && $isTuitionPlan) {
                    $grossPlanAmount = (float)($a['total_amount'] ?? 0);
                    $planAmount = $grossPlanAmount;
                    $invoiceDiscountAmount = max(0.0, round($grossPlanAmount - (float)$legacyConcessionTarget['tuition_amount'], 2));
                    $invoiceDiscountReason = $concessionType !== 'None' ? "{$concessionType} Freeship concession" : 'Admission concession';
                    $invoicePlanId = $planId;
                    $invoiceTitle = $planTitle;
                } elseif ($legacyConcessionTarget !== null && ($planType === 'admission' || str_contains($planName, 'admission'))) {
                    $invoicePlanId = $planId;
                    $invoiceTitle = $planTitle;
                    $planAmount = (float)($a['total_amount'] ?? 0);
                } elseif (!$isScholarship && $isTuitionPlan && in_array($concessionType, ['Quarter', 'Half', 'Full'], true)) {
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
                    $invoiceDiscountReason
                );

                if (($invRes['status'] ?? '') !== 'success' || empty($invRes['invoice_id'])) {
                    throw new Exception($invRes['message'] ?? "Failed to create invoice for fee package ID {$planId}.");
                }

                $baseInvoiceId = (int)$invRes['invoice_id'];

                if ($mode === 'installments' && $count !== null && $count >= 2) {
                    $dueDates = $this->generateInstallmentDueDates($firstDue, $count);
                    $splitRes = $invoiceService->splitInvoice($baseInvoiceId, $count, $dueDates, $userEmail, true);

                    if (($splitRes['status'] ?? '') !== 'success' || empty($splitRes['invoice_ids'])) {
                        throw new Exception($splitRes['message'] ?? "Failed to split installment invoice for plan ID {$planId}.");
                    }

                    foreach ($splitRes['invoice_ids'] as $spId) {
                        $createdInvoiceIds[] = (int)$spId;
                    }
                } else {
                    $createdInvoiceIds[] = $baseInvoiceId;
                }
            }
            $insStmt->close();

            if (!$hasActiveTransaction) {
                $this->conn->commit();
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
    public function getStudentAssignments(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }

        $stmt = $this->conn->prepare("
            SELECT a.id, a.institution_id, a.session_id, a.student_id, a.fee_plan_id,
                   a.billing_mode, a.installment_count, a.academic_year_no, a.start_date, a.first_due_date, a.status,
                   fp.name AS plan_name, fp.plan_type, fp.total_amount
            FROM student_fee_plan_assignments a
            JOIN fee_plans fp ON a.fee_plan_id = fp.id
            WHERE a.student_id = ? AND a.institution_id = ? AND a.status = 'active'
            ORDER BY a.id ASC
        ");
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param("ii", $studentId, $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $assignments = [];
        while ($row = $res->fetch_assoc()) {
            $assignments[] = $row;
        }
        $stmt->close();
        return $assignments;
    }

    /**
     * Updates student assignments when modifying student record.
     * Retires old active assignments and persists clean set atomically.
     */
    public function updateStudentAssignments(
        int $studentId,
        array $assignments,
        string $userEmail,
        ?int $sessionId = null,
        bool $hasActiveTransaction = false
    ): array {
        if ($studentId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid student ID.'];
        }

        $val = $this->validateAssignments($assignments);
        if (!$val['valid']) {
            return ['status' => 'error', 'message' => $val['message']];
        }
        $cleanAssignments = $val['assignments'];
        $effectiveSessionId = $sessionId ?? $this->activeSessionId;

        $primaryPlanId = $this->pickPrimaryPlanId($cleanAssignments);

        if (!$hasActiveTransaction) {
            $this->conn->begin_transaction();
        }

        try {
            // Mark existing assignments inactive
            $updOld = $this->conn->prepare("UPDATE student_fee_plan_assignments SET status = 'replaced' WHERE student_id = ? AND institution_id = ? AND status = 'active'");
            if (!$updOld) {
                throw new Exception('Database error preparing assignment retirement: ' . $this->conn->error);
            }
            $updOld->bind_param("ii", $studentId, $this->institutionId);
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
                    (institution_id, session_id, student_id, fee_plan_id, billing_mode, installment_count, academic_year_no, start_date, first_due_date, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");

                if (!$insStmt) {
                    throw new Exception('Database error preparing assignment insertion: ' . $this->conn->error);
                }

                foreach ($cleanAssignments as $a) {
                    $pid = (int)$a['fee_plan_id'];
                    $mode = $a['billing_mode'];
                    $count = ($mode === 'installments') ? (int)($a['installment_count'] ?? 8) : null;
                    $firstDue = $a['first_due_date'] ?? date('Y-m-d');

                    $insStmt->bind_param(
                        "iiiisiiss",
                        $this->institutionId,
                        $effectiveSessionId,
                        $studentId,
                        $pid,
                        $mode,
                        $count,
                        $academicYearNo,
                        $firstDue,
                        $firstDue
                    );
                    if (!$insStmt->execute()) {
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

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_FEE_PLANS_UPDATE", "Updated fee package assignments for Student ID: $studentId (Primary Package: " . ($primaryPlanId ?? 'None') . ")");

            if (!$hasActiveTransaction) {
                $this->conn->commit();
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
    public function generateInstallmentDueDates(string $baseDate, int $parts): array {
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

            $targetMonth = $month + $i;
            $targetYear = $year + intdiv($targetMonth - 1, 12);
            $targetMonth = (($targetMonth - 1) % 12) + 1;
            $maxDays = (int)(new DateTime("$targetYear-$targetMonth-01"))->format('t');
            $targetDay = min($day, $maxDays);

            $dueDates[] = sprintf('%04d-%02d-%02d', $targetYear, $targetMonth, $targetDay);
        }

        return $dueDates;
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
