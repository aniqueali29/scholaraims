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

class FeeConcessionService {
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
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

        $planStmt = $this->conn->prepare("SELECT id FROM fee_plans WHERE id = ? AND institution_id = ? AND is_active = 1 AND plan_type <> 'scholarship' LIMIT 1");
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
                return ['status' => 'error', 'message' => 'The selected fee package already has another concession policy assigned.'];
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
