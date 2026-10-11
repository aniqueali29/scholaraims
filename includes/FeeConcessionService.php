<?php
/**
 * FeeConcessionService - Fee Concession & Discount Policy Management Service
 * ScholarAIMS ERP Finance Module
 *
 * Handles:
 * - Fee Concession Policies CRUD and plan-level discount rules
 * - Active concession lookup for fee plans
 * - Concession amount calculation with monetary rounding and boundary clamping
 * - Item-level discount allocation across fee_invoice_items with deterministic remainder distribution
 * - Multi-tenant isolation and fail-closed security scoping
 */

require_once __DIR__ . '/AuditEventService.php';

class FeeConcessionService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $actorUserId = null;
    private ?AuditEventWriterInterface $auditService = null;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    public function setActorUserId(?int $actorUserId): self {
        $this->actorUserId = $actorUserId;
        return $this;
    }

    public function setAuditService(?AuditEventWriterInterface $auditService): self {
        $this->auditService = $auditService;
        return $this;
    }

    private function recordAudit(
        string $actionCode,
        string $targetType,
        int|string|null $targetId,
        string $targetLabel,
        string $summary,
        array $changes = [],
        array $metadata = [],
        ?int $actorUserId = null
    ): bool {
        $actorId = $actorUserId ?: ($this->actorUserId ?: (isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null));
        $event = [
            'institution_id' => $this->institutionId,
            'action_code' => $actionCode,
            'module' => 'finance',
            'target_type' => $targetType,
            'target_id' => $targetId,
            'target_label' => $targetLabel,
            'summary' => $summary,
            'details' => $summary,
            'changes' => $changes,
            'metadata' => $metadata,
            'outcome' => 'success',
            'severity' => in_array($actionCode, ['FEE_CONCESSION_POLICY_DELETED'], true) ? 'warning' : 'notice',
            'retention_class' => 'critical',
        ];
        if ($actorId !== null && $actorId > 0) {
            $event['actor_user_id'] = $actorId;
        } else {
            $event['system_identity'] = 'finance-service';
        }
        $writer = $this->auditService ?: new AuditEventService($this->conn);
        return $writer->record($event);
    }

    /**
     * Get Concession Policies
     *
     * @param bool $activeOnly
     * @return array
     */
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

    /**
     * Save or update a Concession Policy
     *
     * @param int $feePlanId
     * @param string $name
     * @param string $discountType
     * @param float $discountValue
     * @param string $reason
     * @param bool $isActive
     * @param int|null $policyId
     * @return array
     */
    public function saveConcessionPolicy(int $feePlanId, string $name, string $discountType, float $discountValue, string $reason, bool $isActive = true, ?int $policyId = null, array $eligibility = []): array {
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

        $discountScope = strtolower(trim((string)($eligibility['discount_scope'] ?? 'package')));
        $paymentCondition = strtolower(trim((string)($eligibility['payment_condition'] ?? 'none')));
        $academicYearNo = !empty($eligibility['academic_year_no']) ? (int)$eligibility['academic_year_no'] : null;
        $sessionId = !empty($eligibility['session_id']) ? (int)$eligibility['session_id'] : null;
        $effectiveFrom = trim((string)($eligibility['effective_from'] ?? '')) ?: null;
        $effectiveTo = trim((string)($eligibility['effective_to'] ?? '')) ?: null;
        if (!in_array($discountScope, ['package', 'tuition'], true)
            || !in_array($paymentCondition, ['none', 'lump_sum'], true)
            || ($academicYearNo !== null && ($academicYearNo < 1 || $academicYearNo > 10))) {
            return ['status' => 'error', 'message' => 'Invalid concession eligibility settings.'];
        }
        foreach (['effective_from' => $effectiveFrom, 'effective_to' => $effectiveTo] as $field => $date) {
            if ($date === null) continue;
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                return ['status' => 'error', 'message' => 'Invalid ' . str_replace('_', ' ', $field) . '.'];
            }
        }
        if ($effectiveFrom !== null && $effectiveTo !== null && $effectiveTo < $effectiveFrom) {
            return ['status' => 'error', 'message' => 'Effective-to date cannot be before effective-from date.'];
        }
        if ($sessionId !== null) {
            $sessionStmt = $this->conn->prepare('SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1');
            $sessionStmt->bind_param('ii', $sessionId, $this->institutionId);
            $sessionStmt->execute();
            $validSession = $sessionStmt->get_result()->num_rows === 1;
            $sessionStmt->close();
            if (!$validSession) return ['status' => 'error', 'message' => 'Academic session not found.'];
        }

        $planStmt = $this->conn->prepare("SELECT id, plan_type FROM fee_plans WHERE id = ? AND institution_id = ? AND is_active = 1 LIMIT 1");
        $planStmt->bind_param("ii", $feePlanId, $this->institutionId);
        $planStmt->execute();
        $plan = $planStmt->get_result()->fetch_assoc();
        $planStmt->close();
        if (!$plan) {
            return ['status' => 'error', 'message' => 'Fee plan not found.'];
        }
        if (strtolower((string)($plan['plan_type'] ?? '')) === 'scholarship') {
            return [
                'status' => 'error',
                'message' => 'A scholarship package already stores a reduced payable value and cannot receive another concession policy.',
            ];
        }

        $active = $isActive ? 1 : 0;

        if ($policyId !== null && $policyId > 0) {
            $checkStmt = $this->conn->prepare("SELECT id, fee_plan_id, name, discount_type, discount_value, discount_scope,
                    payment_condition, academic_year_no, session_id, effective_from, effective_to, reason, is_active
                FROM fee_concession_policies WHERE id = ? AND institution_id = ? LIMIT 1");
            $checkStmt->bind_param("ii", $policyId, $this->institutionId);
            $checkStmt->execute();
            $existingRow = $checkStmt->get_result()->fetch_assoc();
            $exists = !empty($existingRow);
            $checkStmt->close();
            if (!$exists) {
                return ['status' => 'error', 'message' => 'Concession policy not found.'];
            }

            $dupStmt = $this->conn->prepare("SELECT id FROM fee_concession_policies
                WHERE institution_id = ? AND fee_plan_id = ? AND name = ? AND id != ? LIMIT 1");
            $dupStmt->bind_param("iisi", $this->institutionId, $feePlanId, $name, $policyId);
            $dupStmt->execute();
            if ($dupStmt->get_result()->num_rows > 0) {
                $dupStmt->close();
                return ['status' => 'error', 'message' => 'A concession policy with this name already exists for the selected package.'];
            }
            $dupStmt->close();

            $this->conn->begin_transaction();
            try {

            $stmt = $this->conn->prepare(
                "UPDATE fee_concession_policies
                 SET fee_plan_id = ?, name = ?, discount_type = ?, discount_value = ?, discount_scope = ?,
                     payment_condition = ?, academic_year_no = ?, session_id = ?, effective_from = ?, effective_to = ?,
                     reason = ?, is_active = ?
                 WHERE id = ? AND institution_id = ?"
            );
            if (!$stmt) throw new RuntimeException("Database error: " . $this->conn->error);
            $stmt->bind_param("issdssiisssiii", $feePlanId, $name, $discountType, $discountValue, $discountScope,
                $paymentCondition, $academicYearNo, $sessionId, $effectiveFrom, $effectiveTo, $reason, $active, $policyId, $this->institutionId);
            $stmt->execute();
            $stmt->close();

            $changes = [];
            $checkKeys = [
                'fee_plan_id' => [(int)$existingRow['fee_plan_id'], $feePlanId],
                'name' => [$existingRow['name'], $name],
                'discount_type' => [$existingRow['discount_type'], $discountType],
                'discount_value' => [(float)$existingRow['discount_value'], (float)$discountValue],
                'discount_scope' => [$existingRow['discount_scope'], $discountScope],
                'payment_condition' => [$existingRow['payment_condition'], $paymentCondition],
                'academic_year_no' => [$existingRow['academic_year_no'], $academicYearNo],
                'session_id' => [$existingRow['session_id'], $sessionId],
                'effective_from' => [$existingRow['effective_from'], $effectiveFrom],
                'effective_to' => [$existingRow['effective_to'], $effectiveTo],
                'reason' => [$existingRow['reason'], $reason],
                'is_active' => [(int)$existingRow['is_active'], $active],
            ];
            foreach ($checkKeys as $k => [$from, $to]) {
                if ($from !== $to) {
                    $changes[$k] = ['from' => $from, 'to' => $to];
                }
            }

            if (!$this->recordAudit(
                'FEE_CONCESSION_POLICY_UPDATED',
                'fee_concession_policy',
                $policyId,
                $name,
                "Updated concession policy '{$name}'",
                $changes,
                ['keys_updated' => array_keys($changes)]
            )) {
                throw new RuntimeException("Failed to record audit event for concession policy update.");
            }

            $this->conn->commit();
            return ['status' => 'success', 'policy_id' => $policyId, 'message' => 'Concession policy updated successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to update concession policy: ' . $e->getMessage()];
        }


        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare(
            "INSERT INTO fee_concession_policies (institution_id, fee_plan_id, name, discount_type, discount_value,
                    discount_scope, payment_condition, academic_year_no, session_id, effective_from, effective_to, reason, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) throw new RuntimeException("Database error: " . $this->conn->error);
        $stmt->bind_param("iissdssiisssi", $this->institutionId, $feePlanId, $name, $discountType, $discountValue,
            $discountScope, $paymentCondition, $academicYearNo, $sessionId, $effectiveFrom, $effectiveTo, $reason, $active);
        $stmt->execute();
        $policyId = (int)($this->conn->insert_id ?: 0);
        $stmt->close();

        $changes = [
            'fee_plan_id' => $feePlanId,
            'name' => $name,
            'discount_type' => $discountType,
            'discount_value' => $discountValue,
            'discount_scope' => $discountScope,
            'payment_condition' => $paymentCondition,
            'academic_year_no' => $academicYearNo,
            'session_id' => $sessionId,
            'effective_from' => $effectiveFrom,
            'effective_to' => $effectiveTo,
            'reason' => $reason,
            'is_active' => $active,
        ];

        if (!$this->recordAudit(
            'FEE_CONCESSION_POLICY_CREATED',
            'fee_concession_policy',
            $policyId,
            $name,
            "Created concession policy '{$name}'",
            $changes
        )) {
            throw new RuntimeException("Failed to record audit event for concession policy creation.");
        }

        $this->conn->commit();
        return [
            'status' => 'success',
            'policy_id' => $policyId,
            'message' => 'Concession policy saved successfully.'
        ];
    } catch (Throwable $e) {
        $this->conn->rollback();
        return ['status' => 'error', 'message' => 'Failed to save concession policy: ' . $e->getMessage()];
    }


    }

    /**
     * Toggle a Concession Policy status
     *
     * @param int $policyId
     * @return array
     */
    public function toggleConcessionPolicy(int $policyId): array {
        if ($policyId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid concession policy ID.'];
        }
        $checkStmt = $this->conn->prepare("SELECT id, name, is_active FROM fee_concession_policies WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$checkStmt) return ['status' => 'error', 'message' => 'Database error: ' . $this->conn->error];
        $checkStmt->bind_param("ii", $policyId, $this->institutionId);
        $checkStmt->execute();
        $row = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();
        if (!$row) {
            return ['status' => 'error', 'message' => 'Concession policy not found.'];
        }

        $oldActive = (int)$row['is_active'];
        $newActive = $oldActive === 1 ? 0 : 1;

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("UPDATE fee_concession_policies SET is_active = ? WHERE id = ? AND institution_id = ?");



            if (!$stmt) throw new RuntimeException("Database error: " . $this->conn->error);
            $stmt->bind_param("iii", $newActive, $policyId, $this->institutionId);
            $stmt->execute();
            $stmt->close();
            $changes = ['is_active' => ['from' => $oldActive, 'to' => $newActive]];
            if (!$this->recordAudit(
                'FEE_CONCESSION_POLICY_TOGGLED',
                'fee_concession_policy',
                $policyId,
                $row['name'],
                "Toggled concession policy '{$row['name']}' to " . ($newActive ? 'active' : 'inactive'),
                $changes
            )) {
                throw new RuntimeException("Failed to record audit event for concession policy toggle.");
            }

            $this->conn->commit();
            return [

                'status' => 'success',
                'is_active' => $newActive,
                'message' => $newActive ? 'Concession policy enabled.' : 'Concession policy disabled.'
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to toggle concession policy: ' . $e->getMessage()];
        }








    }

    /**
     * Delete a Concession Policy
     *
     * @param int $policyId
     * @return array
     */
    public function deleteConcessionPolicy(int $policyId): array {
        if ($policyId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid concession policy ID.'];
        }
        $checkStmt = $this->conn->prepare("SELECT id, name, fee_plan_id, discount_type, discount_value, reason, is_active FROM fee_concession_policies WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$checkStmt) return ['status' => 'error', 'message' => 'Database error: ' . $this->conn->error];
        $checkStmt->bind_param("ii", $policyId, $this->institutionId);
        $checkStmt->execute();
        $row = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();
        if (!$row) {
            return ['status' => 'error', 'message' => 'Concession policy not found or already deleted.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("DELETE FROM fee_concession_policies WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            throw new RuntimeException("Database error: " . $this->conn->error);
        }
        $stmt->bind_param("ii", $policyId, $this->institutionId);
        $stmt->execute();

        $stmt->close();

        if (!$this->recordAudit(
            'FEE_CONCESSION_POLICY_DELETED',
            'fee_concession_policy',
            $policyId,
            $row['name'],
            "Deleted concession policy '{$row['name']}'",
            ['deleted_policy' => $row]
        )) {
            throw new RuntimeException("Failed to record audit event for concession policy deletion.");
        }

        $this->conn->commit();
        return ['status' => 'success', 'message' => 'Concession policy deleted successfully.'];
    } catch (Throwable $e) {
        $this->conn->rollback();
        return ['status' => 'error', 'message' => 'Failed to delete concession policy: ' . $e->getMessage()];
    }





    }

    /**
     * Get active concession policy for a given fee plan
     *
     * @param int $feePlanId
     * @return array|null
     */
    public function getActiveConcessionPolicyForPlan(int $feePlanId): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM fee_concession_policies WHERE institution_id = ? AND fee_plan_id = ? AND is_active = 1 LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $this->institutionId, $feePlanId);
        $stmt->execute();
        $policy = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $policy ?: null;
    }

    /**
     * Calculate concession discount amount
     *
     * @param float $grossAmount
     * @param array $policy
     * @return float
     */
    public function calculateConcessionAmount(float $grossAmount, array $policy): float {
        $value = (float)($policy['discount_value'] ?? 0);
        if ($grossAmount <= 0 || $value <= 0) return 0.0;
        $discount = (($policy['discount_type'] ?? '') === 'percent')
            ? round($grossAmount * ($value / 100), 2)
            : round($value, 2);
        return max(0.0, min($discount, round($grossAmount - 0.01, 2)));
    }

    /**
     * Allocate invoice discount proportionally to invoice items
     *
     * @param int $invoiceId
     * @param float $discountAmount
     * @return void
     */
    public function allocateInvoiceDiscountToItems(int $invoiceId, float $discountAmount): void {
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
}
