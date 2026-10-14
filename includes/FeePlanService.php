<?php
/**
 * FeePlanService - Fee Plans and Fee Structure Packages Management Service
 * ScholarAIMS ERP Finance Module
 *
 * Handles:
 * - Fee Plans CRUD and retrieval with attached fee heads and concession rules
 * - Plan Details retrieval with catalog fee heads mapping
 * - Plan Creation and Mutation with item total rollup, installment allocations, and short code derivation
 * - Plan Cloning across academic sessions with transactional item replication
 * - Multi-tenant isolation and security scoping
 */

require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/AcademicClassService.php';

class FeePlanService {
    private mysqli $conn;
    private int $institutionId;
    private FeeCatalogService $catalogService;

    public function __construct(
        mysqli $conn,
        int $institutionId,
        FeeCatalogService $catalogService
    ) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->catalogService = $catalogService;
    }

    /**
     * Get Fee Plans with items, attached legacy concessions, and usage metrics
     *
     * @return array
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
              WHERE fp.institution_id = ?
              ORDER BY fp.sort_order ASC, fp.id DESC";
        $stmt = $this->conn->prepare($q);
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $r['items'] = [];
            $r['concession_policy'] = null;
            $r['discount_policies'] = [];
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
                        $fee_plans[$c['fee_plan_id']]['discount_policies'][] = $c;
                        $fee_plans[$c['fee_plan_id']]['concession_policy'] ??= $c;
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
     * Get Single Plan Details with department, technology, items, and active fee heads
     *
     * @param int $id
     * @return array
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
            JOIN fee_plans fp ON pi.plan_id = fp.id AND fp.institution_id = ?
            LEFT JOIN fee_heads fh ON pi.fee_head_id = fh.id AND fh.institution_id = fp.institution_id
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
            'fee_heads' => $this->catalogService->getFeeHeads(null, true)
        ];
    }

    /**
     * Save Fee Plan (Create or Update)
     *
     * Supports both modern and legacy variadic argument layouts:
     * - Modern (count($extraArgs) >= 6):
     *     $extraArgs[0] = $installmentNos (array)
     *     $extraArgs[1] = $academicYearNos (array)
     *     $extraArgs[2] = $skipForDirectEntry (array)
     *     $extraArgs[3] = $itemNotes (array)
     *     $extraArgs[4] = $itemMandatory (array)
     *     $extraArgs[5] = $userEmail (string)
     *     $extraArgs[6] = $feeHeadIds (array)
     *     $extraArgs[7] = $shortCode (string|null)
     * - Legacy (count($extraArgs) < 6):
     *     $extraArgs[0] = $itemNotes (array)
     *     $extraArgs[1] = $itemMandatory (array)
     *     $extraArgs[2] = $userEmail (string)
     *
     * @param int $planId
     * @param string $name
     * @param string $planType
     * @param string $description
     * @param string|null $appliesClass
     * @param int|null $deptId
     * @param int|null $techId
     * @param int|null $planSessionId
     * @param array $itemLabels
     * @param array $itemAmounts
     * @param mixed ...$extraArgs
     * @return array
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
        $forceOverwrite = false;

        $shortCode = null;
        if (count($extraArgs) >= 6) {
            $installmentNos = is_array($extraArgs[0]) ? $extraArgs[0] : [];
            $academicYearNos = is_array($extraArgs[1]) ? $extraArgs[1] : [];
            $skipForDirectEntry = is_array($extraArgs[2]) ? $extraArgs[2] : [];
            $itemNotes = is_array($extraArgs[3]) ? $extraArgs[3] : [];
            $itemMandatory = is_array($extraArgs[4]) ? $extraArgs[4] : [];
            $userEmail = (string)($extraArgs[5] ?? '');
            $feeHeadIds = isset($extraArgs[6]) && is_array($extraArgs[6]) ? $extraArgs[6] : [];
            if (isset($extraArgs[7])) {
                $rawCode = trim((string)$extraArgs[7]);
                $shortCode = ($rawCode !== '') ? strtoupper($rawCode) : null;
            }
            $forceOverwrite = !empty($extraArgs[8]);
        } else {
            $itemNotes = isset($extraArgs[0]) && is_array($extraArgs[0]) ? $extraArgs[0] : [];
            $itemMandatory = isset($extraArgs[1]) && is_array($extraArgs[1]) ? $extraArgs[1] : [];
            $userEmail = isset($extraArgs[2]) ? (string)$extraArgs[2] : '';
        }

        if ($shortCode === null && class_exists('StudentService') && method_exists('StudentService', 'derivePlanShortCode')) {
            $shortCode = StudentService::derivePlanShortCode(['name' => $name, 'plan_type' => $planType]);
        }

        $valid_types = ['admission', 'tuition', 'monthly', 'scholarship', 'supplementary', 'custom'];
        if (empty($name) || strlen($name) > 255) return ['status' => 'error', 'message' => 'Plan name is required (max 255 chars)'];
        if (!in_array($planType, $valid_types)) return ['status' => 'error', 'message' => 'Invalid plan type'];
        if (empty($itemLabels)) return ['status' => 'error', 'message' => 'Please add at least one fee item to this plan.'];

        $appliesClass = trim((string)$appliesClass);
        if ($appliesClass !== '') {
            $classResolution = (new AcademicClassService($this->conn, $this->institutionId))->resolveForWrite($appliesClass);
            if (!$classResolution['valid']) return ['status' => 'error', 'message' => $classResolution['message']];
            $appliesClass = $classResolution['class_name'];
        } else {
            $appliesClass = null;
        }

        foreach ($itemLabels as $i => $label) {
            $label = trim($label);
            if (empty($label)) continue;
            $amt = floatval($itemAmounts[$i] ?? 0);
            if ($amt <= 0 || $amt > 10000000) {
                return ['status' => 'error', 'message' => "Amount for item '$label' must be between 0.01 and 10,000,000"];
            }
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
                    return ['status' => 'error', 'message' => 'Academic period must be an integer between 1 and 20'];
                }
                $ay = intval($rawAy);
                if ($ay < 1 || $ay > 20) {
                    return ['status' => 'error', 'message' => 'Academic period must be between 1 and 20'];
                }
            }
        }

        if ($planSessionId !== null) {
            $sessionCheck = $this->conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
            $sessionCheck->bind_param("ii", $planSessionId, $this->institutionId);
            $sessionCheck->execute();
            $sessionExists = $sessionCheck->get_result()->num_rows > 0;
            $sessionCheck->close();
            if (!$sessionExists) {
                return ['status' => 'error', 'message' => 'Academic session not found or access denied.'];
            }
        }

        if ($deptId !== null) {
            $deptCheck = $this->conn->prepare("SELECT id FROM departments WHERE id = ? AND institution_id = ? LIMIT 1");
            $deptCheck->bind_param("ii", $deptId, $this->institutionId);
            $deptCheck->execute();
            $deptExists = $deptCheck->get_result()->num_rows > 0;
            $deptCheck->close();
            if (!$deptExists) {
                return ['status' => 'error', 'message' => 'Department not found or access denied.'];
            }
        }

        if ($techId !== null) {
            $techCheck = $this->conn->prepare(
                "SELECT t.id FROM technologies t
                 JOIN departments d ON d.id = t.dept_id
                 WHERE t.id = ? AND d.institution_id = ? AND (? IS NULL OR t.dept_id = ?) LIMIT 1"
            );
            $techCheck->bind_param("iiii", $techId, $this->institutionId, $deptId, $deptId);
            $techCheck->execute();
            $techExists = $techCheck->get_result()->num_rows > 0;
            $techCheck->close();
            if (!$techExists) {
                return ['status' => 'error', 'message' => 'Technology not found or access denied.'];
            }
        }

        $submittedPlan = [
            'name' => $name,
            'short_code' => $shortCode,
            'plan_type' => $planType,
            'description' => $description,
            'applies_to_class' => $appliesClass,
            'department_id' => $deptId,
            'technology_id' => $techId,
            'session_id' => $planSessionId,
        ];
        $submittedItems = [];
        foreach ($itemLabels as $i => $label) {
            $label = trim((string)$label);
            if ($label === '') continue;
            $headId = trim((string)($feeHeadIds[$i] ?? ''));
            $installmentNo = trim((string)($installmentNos[$i] ?? ''));
            $academicYearNo = trim((string)($academicYearNos[$i] ?? ''));
            $submittedItems[] = [
                'fee_head_id' => $headId === '' ? null : (int)$headId,
                'label' => $label,
                'amount' => number_format((float)($itemAmounts[$i] ?? 0), 2, '.', ''),
                'installment_no' => $installmentNo === '' ? null : (int)$installmentNo,
                'academic_year_no' => $academicYearNo === '' ? null : (int)$academicYearNo,
                'notes' => trim((string)($itemNotes[$i] ?? '')),
                'is_mandatory' => isset($itemMandatory[$i]) ? 1 : 0,
            ];
        }
        if ($planId > 0 && $this->planMatchesSubmission($planId, $submittedPlan, $submittedItems)) {
            return ['status' => 'success', 'message' => 'No changes were made to the fee package.', 'unchanged' => true];
        }
        $rewriteItems = $planId === 0 || !$this->planItemsMatchSubmission($planId, $submittedItems);

        $shortCodeChanged = $shortCode !== null;
        if ($planId > 0 && $shortCode !== null) {
            $currentCodeStmt = $this->conn->prepare("SELECT short_code FROM fee_plans WHERE id = ? AND institution_id = ? LIMIT 1");
            $currentCodeStmt->bind_param("ii", $planId, $this->institutionId);
            $currentCodeStmt->execute();
            $currentCode = $currentCodeStmt->get_result()->fetch_assoc();
            $currentCodeStmt->close();
            $shortCodeChanged = !$currentCode || (string)($currentCode['short_code'] ?? '') !== $shortCode;
        }
        if ($shortCodeChanged) {
            $codeCheck = $this->conn->prepare("SELECT id FROM fee_plans WHERE institution_id = ? AND short_code = ? AND id <> ? LIMIT 1");
            $codeCheck->bind_param("isi", $this->institutionId, $shortCode, $planId);
            $codeCheck->execute();
            $codeTaken = $codeCheck->get_result()->num_rows > 0;
            $codeCheck->close();
            if ($codeTaken) {
                return ['status' => 'error', 'message' => 'Fee plan short code already exists for this institution.'];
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

                $usage = $this->conn->prepare("SELECT COUNT(*) AS c FROM fee_invoices WHERE fee_plan_id = ? AND institution_id = ?");
                $usage->bind_param("ii", $planId, $this->institutionId);
                $usage->execute();
                $invoiceCount = (int)($usage->get_result()->fetch_assoc()['c'] ?? 0);
                $usage->close();
                if ($invoiceCount > 0 && $rewriteItems && !$forceOverwrite) {
                    throw new DomainException("This fee package already has invoices. Confirm overwrite to replace its live fee items while preserving issued vouchers.", 4091);
                }

                $assignmentCount = 0;
                $tableCheck = $this->conn->query("SHOW TABLES LIKE 'student_fee_plan_assignments'");
                if ($tableCheck && $tableCheck->num_rows > 0) {
                    $assignmentStmt = $this->conn->prepare("SELECT COUNT(*) AS c FROM student_fee_plan_assignments WHERE fee_plan_id = ? AND institution_id = ? AND status = 'active'");
                    $assignmentStmt->bind_param("ii", $planId, $this->institutionId);
                    $assignmentStmt->execute();
                    $assignmentCount = (int)($assignmentStmt->get_result()->fetch_assoc()['c'] ?? 0);
                    $assignmentStmt->close();
                }
                if ($assignmentCount > 0 && $rewriteItems && !$forceOverwrite) {
                    throw new DomainException("This fee package already has active student assignments. Confirm overwrite to replace the live fee items; existing contract and invoice amounts will not be repriced.", 4091);
                }

                $upd = $this->conn->prepare("UPDATE fee_plans SET name=?, short_code=?, plan_type=?, description=?, applies_to_class=?, department_id=?, technology_id=?, session_id=? WHERE id=? AND institution_id=?");
                $upd->bind_param("sssssiiiii", $name, $shortCode, $planType, $description, $appliesClass, $deptId, $techId, $planSessionId, $planId, $this->institutionId);
                $upd->execute();
                $upd->close();

                if ($rewriteItems) {
                    $del = $this->conn->prepare("DELETE FROM fee_plan_items WHERE plan_id = ?");
                    $del->bind_param("i", $planId);
                    $del->execute();
                    $del->close();
                }
                $log_action = "FEE_PLAN_UPDATE";
                $log_msg = "Updated fee package: $name (ID: $planId)";
                if ($rewriteItems && $forceOverwrite && ($invoiceCount > 0 || $assignmentCount > 0)) {
                    $log_action = "FEE_PLAN_OVERWRITE";
                    $log_msg .= " | Force overwrite confirmed | Existing invoices: $invoiceCount | Active assignments: $assignmentCount";
                }
            } else {
                $ins = $this->conn->prepare("INSERT INTO fee_plans (institution_id, name, short_code, plan_type, description, applies_to_class, department_id, technology_id, session_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->bind_param("isssssiii", $this->institutionId, $name, $shortCode, $planType, $description, $appliesClass, $deptId, $techId, $planSessionId);
                $ins->execute();
                $planId = $this->conn->insert_id;
                $ins->close();
                $log_action = "FEE_PLAN_CREATE";
                $log_msg = "Created fee package: $name (ID: $planId)";
            }

            $valid_items = count($submittedItems);
            if ($rewriteItems) {
                $ins_item = $this->conn->prepare("INSERT INTO fee_plan_items (plan_id, fee_head_id, label, amount, installment_no, academic_year_no, skip_for_direct_entry, notes, is_mandatory, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $valid_items = 0;
                foreach ($itemLabels as $i => $label) {
                $label = trim($label);
                if (empty($label)) continue;
                $amt = floatval($itemAmounts[$i] ?? 0);
                if ($amt <= 0 || $amt > 10000000) {
                    throw new Exception("Amount for item '" . htmlspecialchars($label) . "' must be between 0.01 and 10,000,000");
                }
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
                // Direct 2nd Year follows the same fee package as Regular admission.
                // Keep the legacy column at zero for schema compatibility.
                $skip_dir = 0;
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
            }

            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $userEmail, $log_action, $log_msg . " | Items: $valid_items");
            return ['status' => 'success', 'message' => 'Fee plan saved successfully'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            $response = ['status' => 'error', 'message' => $e->getMessage()];
            if ((int)$e->getCode() === 4091) {
                $response['requires_force_overwrite'] = true;
            }
            return $response;
        }
    }

    private function planMatchesSubmission(int $planId, array $submittedPlan, array $submittedItems): bool {
        $stmt = $this->conn->prepare("SELECT name, short_code, plan_type, description, applies_to_class, department_id, technology_id, session_id FROM fee_plans WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param('ii', $planId, $this->institutionId);
        $stmt->execute();
        $storedPlan = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$storedPlan) return false;

        foreach (['department_id', 'technology_id', 'session_id'] as $key) {
            $storedPlan[$key] = $storedPlan[$key] === null ? null : (int)$storedPlan[$key];
        }
        foreach (['name', 'plan_type', 'description'] as $key) {
            $storedPlan[$key] = (string)($storedPlan[$key] ?? '');
        }
        foreach (['short_code', 'applies_to_class'] as $key) {
            $storedPlan[$key] = ($storedPlan[$key] ?? '') === '' ? null : (string)$storedPlan[$key];
        }

        return $storedPlan === $submittedPlan && $this->planItemsMatchSubmission($planId, $submittedItems);
    }

    private function planItemsMatchSubmission(int $planId, array $submittedItems): bool {
        $itemsStmt = $this->conn->prepare("SELECT pi.fee_head_id, pi.label, pi.amount, pi.installment_no, pi.academic_year_no, pi.notes, pi.is_mandatory FROM fee_plan_items pi JOIN fee_plans fp ON fp.id = pi.plan_id WHERE pi.plan_id = ? AND fp.institution_id = ? ORDER BY pi.sort_order, pi.id");
        if (!$itemsStmt) return false;
        $itemsStmt->bind_param('ii', $planId, $this->institutionId);
        $itemsStmt->execute();
        $storedItems = [];
        $result = $itemsStmt->get_result();
        while ($item = $result->fetch_assoc()) {
            $storedItems[] = [
                'fee_head_id' => $item['fee_head_id'] === null ? null : (int)$item['fee_head_id'],
                'label' => trim((string)$item['label']),
                'amount' => number_format((float)$item['amount'], 2, '.', ''),
                'installment_no' => $item['installment_no'] === null ? null : (int)$item['installment_no'],
                'academic_year_no' => $item['academic_year_no'] === null ? null : (int)$item['academic_year_no'],
                'notes' => trim((string)($item['notes'] ?? '')),
                'is_mandatory' => (int)$item['is_mandatory'],
            ];
        }
        $itemsStmt->close();

        return $storedItems === $submittedItems;
    }

    /**
     * Delete Fee Plan
     *
     * @param int $id
     * @param string $userEmail
     * @return array
     */
    public function deletePlan(int $id, string $userEmail): array {
        $get = $this->conn->prepare("SELECT name FROM fee_plans WHERE id = ? AND institution_id = ?");
        $get->bind_param("ii", $id, $this->institutionId);
        $get->execute();
        $plan = $get->get_result()->fetch_assoc();
        $get->close();
        if (!$plan) {
            return ['status' => 'error', 'message' => 'Fee plan not found or access denied.'];
        }
        $plan_name = $plan['name'];

        $invoiceStmt = $this->conn->prepare("SELECT COUNT(*) AS c FROM fee_invoices WHERE fee_plan_id = ? AND institution_id = ?");
        $invoiceStmt->bind_param("ii", $id, $this->institutionId);
        $invoiceStmt->execute();
        $invoiceCount = (int)($invoiceStmt->get_result()->fetch_assoc()['c'] ?? 0);
        $invoiceStmt->close();

        $assignmentCount = 0;
        $tableCheck = $this->conn->query("SHOW TABLES LIKE 'student_fee_plan_assignments'");
        if ($tableCheck && $tableCheck->num_rows > 0) {
            $assignmentStmt = $this->conn->prepare("SELECT COUNT(*) AS c FROM student_fee_plan_assignments WHERE fee_plan_id = ? AND institution_id = ? AND status = 'active'");
            $assignmentStmt->bind_param("ii", $id, $this->institutionId);
            $assignmentStmt->execute();
            $assignmentCount = (int)($assignmentStmt->get_result()->fetch_assoc()['c'] ?? 0);
            $assignmentStmt->close();
        }

        if ($invoiceCount > 0 || $assignmentCount > 0) {
            return ['status' => 'error', 'message' => 'This fee package is already used. Deactivate it instead of deleting historical records.'];
        }

        $stmt = $this->conn->prepare("DELETE FROM fee_plans WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $id, $this->institutionId);
        if ($stmt->execute() && $stmt->affected_rows === 1) {
            logAdminAction($this->conn, $this->institutionId, $userEmail, "FEE_PLAN_DELETE", "Deleted fee package: $plan_name (ID: $id)");
            $stmt->close();
            return ['status' => 'success'];
        }
        $stmt->close();
        return ['status' => 'error', 'message' => 'Failed to delete fee package'];
    }

    /**
     * Clone Fee Plan across academic sessions
     *
     * @param int $sourceId
     * @param int $targetSessionId
     * @param string $newName
     * @param string $userEmail
     * @return array
     */
    public function clonePlan(int $sourceId, int $targetSessionId, string $newName, string $userEmail): array {
        if ($sourceId <= 0 || $targetSessionId <= 0 || empty($newName)) {
            return ['status' => 'error', 'message' => 'Source, Target Session, and New Name are required.'];
        }

        $this->conn->begin_transaction();
        try {
            $sessionStmt = $this->conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1 FOR UPDATE");
            $sessionStmt->bind_param("ii", $targetSessionId, $this->institutionId);
            $sessionStmt->execute();
            $targetSessionExists = $sessionStmt->get_result()->num_rows > 0;
            $sessionStmt->close();
            if (!$targetSessionExists) throw new Exception("Target session not found or access denied.");

            $stmt = $this->conn->prepare("SELECT short_code, plan_type, total_amount, description, applies_to_class, department_id, technology_id FROM fee_plans WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("ii", $sourceId, $this->institutionId);
            $stmt->execute();
            $source = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$source) throw new Exception("Source plan not found.");

            $ins = $this->conn->prepare("INSERT INTO fee_plans (institution_id, name, short_code, plan_type, total_amount, description, applies_to_class, department_id, technology_id, session_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
            $ins->bind_param("isssdssiii", $this->institutionId, $newName, $source['short_code'], $source['plan_type'], $source['total_amount'], $source['description'], $source['applies_to_class'], $source['department_id'], $source['technology_id'], $targetSessionId);
            $ins->execute();
            $new_plan_id = $this->conn->insert_id;
            $ins->close();

            $items_stmt = $this->conn->prepare("SELECT fee_head_id, label, amount, installment_no, academic_year_no, notes, is_mandatory, sort_order FROM fee_plan_items WHERE plan_id = ?");
            $items_stmt->bind_param("i", $sourceId);
            $items_stmt->execute();
            $items_res = $items_stmt->get_result();

            $ins_item = $this->conn->prepare("INSERT INTO fee_plan_items (plan_id, fee_head_id, label, amount, installment_no, academic_year_no, skip_for_direct_entry, notes, is_mandatory, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            while ($item = $items_res->fetch_assoc()) {
                $skipDirectEntry = 0;
                $ins_item->bind_param("iisdiiisii", $new_plan_id, $item['fee_head_id'], $item['label'], $item['amount'], $item['installment_no'], $item['academic_year_no'], $skipDirectEntry, $item['notes'], $item['is_mandatory'], $item['sort_order']);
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
     * Get Fee Plan Details for itemized invoice modal/display
     *
     * @param int $planId
     * @param int|null $studentId
     * @return array
     */
    public function getFeePlanDetails(int $planId, ?int $studentId = null): array {
        $stmt = $this->conn->prepare("SELECT id, name, total_amount FROM fee_plans WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $planId, $this->institutionId);
        $stmt->execute();
        $plan = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$plan) {
            return ['status' => 'error', 'message' => 'Plan not found'];
        }

        $items = [];
        $i_stmt = $this->conn->prepare("SELECT pi.id, pi.label, pi.amount
                                        FROM fee_plan_items pi
                                        JOIN fee_plans fp ON pi.plan_id = fp.id
                                        WHERE pi.plan_id = ? AND fp.institution_id = ?
                                        ORDER BY pi.sort_order ASC, pi.id ASC");
        $i_stmt->bind_param("ii", $planId, $this->institutionId);
        $i_stmt->execute();
        $res = $i_stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $items[] = $row;
        }
        $i_stmt->close();

        return ['status' => 'success', 'plan' => $plan, 'items' => $items];
    }
}
