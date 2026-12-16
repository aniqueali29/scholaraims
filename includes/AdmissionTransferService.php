<?php
/**
 * AdmissionTransferService - Domain Service for Academic Transfers & Roll Number Reallocations
 * ScholarAIMS Enterprise Admission Lifecycle Architecture
 */

require_once __DIR__ . '/student_security_helpers.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/RollNumberService.php';
require_once __DIR__ . '/FeeCatalogService.php';
require_once __DIR__ . '/url_helpers.php';
require_once __DIR__ . '/AcademicClassService.php';
require_once __DIR__ . '/ProgramCapacityService.php';
require_once __DIR__ . '/StudentCredentialService.php';
require_once __DIR__ . '/AdmissionTransferFeeOverrideService.php';

class AdmissionTransferService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
    }

    private function recordTransferAudit(array $event): void {
        $event['institution_id'] = $this->institutionId;
        $event['module'] = 'admissions';
        if (!(new AuditEventService($this->conn))->record($event)) {
            throw new Exception('Failed to record the required admission transfer audit event.');
        }
    }

    /**
     * Check whether a roll number collides with an active student in the institution or session
     */
    private function isRollCollision(string $roll, int $studentId, int $sessionId, int $admissionId): bool {
        if ($roll === '') return false;

        // 1. Check students table
        $chk1 = $this->conn->prepare("SELECT id FROM students WHERE roll_no = ? AND institution_id = ? AND id != ? LIMIT 1");
        if ($chk1) {
            $chk1->bind_param("sii", $roll, $this->institutionId, $studentId);
            $chk1->execute();
            $hasStu = ($chk1->get_result()->num_rows > 0);
            $chk1->close();
            if ($hasStu) return true;
        }

        // 2. Check active student_admissions table in same session
        $chk2 = $this->conn->prepare("SELECT id FROM student_admissions WHERE roll_number = ? AND institution_id = ? AND academic_session_id = ? AND status = 'active' AND id != ? LIMIT 1");
        if ($chk2) {
            $chk2->bind_param("siii", $roll, $this->institutionId, $sessionId, $admissionId);
            $chk2->execute();
            $hasAdm = ($chk2->get_result()->num_rows > 0);
            $chk2->close();
            if ($hasAdm) return true;
        }

        // 3. An unpaid transfer request reserves its destination roll. Without this
        // guard, two students can pay vouchers for the same apparently-free roll.
        $chk3 = $this->conn->prepare("SELECT id FROM student_transfer_requests
            WHERE new_roll_number = ? AND institution_id = ? AND status = 'pending_payment'
              AND admission_id != ?
            LIMIT 1");
        if ($chk3) {
            $chk3->bind_param("sii", $roll, $this->institutionId, $admissionId);
            $chk3->execute();
            $hasPending = ($chk3->get_result()->num_rows > 0);
            $chk3->close();
            if ($hasPending) return true;
        }

        return false;
    }

    private function isValidEffectiveDate(string $date): bool {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function currentDatabaseDate(): string {
        $result = $this->conn->query('SELECT CURDATE() AS today_value');
        $row = $result ? $result->fetch_assoc() : null;
        return (string)($row['today_value'] ?? date('Y-m-d'));
    }

    /**
     * Resolve user email for audit logs and invoice generation
     */
    private function resolveUserEmail(int $userId, string $explicitEmail = ''): string {
        if (!empty($explicitEmail)) {
            return trim($explicitEmail);
        }
        if ($userId > 0) {
            $stmt = $this->conn->prepare("SELECT email FROM users WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!empty($row['email'])) {
                    return $row['email'];
                }
            }
        }
        return 'system@scholaraims.local';
    }

    private function getTransferTemplateAmount(string $kind, float $fallback): float {
        $catalog = new FeeCatalogService($this->conn, $this->institutionId);
        $needles = $kind === 'technology' ? ['technology', 'transfer'] : ['shift', 'transfer'];
        $amount = $catalog->getOneOffTemplateAmount($needles, ['TRANSFER', 'LIFECYCLE'], $fallback);
        return max(0.0, (float)$amount);
    }

    private function resolveTechnologyPackageChanges(array $admission, int $newTechnologyId, int $newDepartmentId): array {
        $studentId = (int)$admission['student_id'];
        $sessionId = (int)$admission['academic_session_id'];
        $className = trim((string)($admission['class_name'] ?? ''));
        $assignments = $this->conn->prepare("SELECT a.*, fp.name AS plan_name, fp.plan_type
            FROM student_fee_plan_assignments a
            JOIN fee_plans fp ON fp.id = a.fee_plan_id AND fp.institution_id = a.institution_id
            WHERE a.institution_id = ? AND a.student_id = ? AND a.session_id = ? AND a.admission_id = ?
              AND a.status = 'active' AND a.financial_purpose = 'tuition'
            FOR UPDATE");
        if (!$assignments) throw new RuntimeException('Unable to inspect the active tuition package.');
        $admissionId = (int)$admission['id'];
        $assignments->bind_param('iiii', $this->institutionId, $studentId, $sessionId, $admissionId);
        $assignments->execute();
        $rows = $assignments->get_result()->fetch_all(MYSQLI_ASSOC);
        $assignments->close();
        if (!$rows) {
            $legacy = $this->conn->prepare('SELECT fee_plan_id FROM students WHERE id = ? AND institution_id = ? LIMIT 1');
            if (!$legacy) throw new RuntimeException('Unable to verify the student fee package.');
            $legacy->bind_param('ii', $studentId, $this->institutionId);
            $legacy->execute();
            $legacyPlanId = (int)($legacy->get_result()->fetch_assoc()['fee_plan_id'] ?? 0);
            $legacy->close();
            if ($legacyPlanId > 0) {
                throw new DomainException('This student has a legacy fee package without an active contract. Finance must reconcile it before technology transfer.');
            }
            return [];
        }
        if (count($rows) !== 1) {
            throw new DomainException('This student has multiple active tuition packages. Finance must reconcile the packages before technology transfer.');
        }

        $current = $rows[0];
        if ((float)($current['contract_net_amount'] ?? 0) <= 0) {
            throw new DomainException('This tuition package predates contract snapshots. Run fee-arrangement reconciliation before technology transfer.');
        }
        $candidateSql = "SELECT fp.id, fp.name, fp.plan_type, fp.total_amount, fp.technology_id, fp.department_id
            FROM fee_plans fp
            WHERE fp.institution_id = ? AND fp.is_active = 1 AND fp.plan_type = ?
              AND (fp.session_id IS NULL OR fp.session_id = ?)
              AND (fp.applies_to_class IS NULL OR fp.applies_to_class = '' OR LOWER(fp.applies_to_class) = LOWER(?))
              AND (fp.technology_id = ? OR (fp.technology_id IS NULL AND (fp.department_id IS NULL OR fp.department_id = ?)))
            ORDER BY (fp.technology_id = ?) DESC, (fp.department_id = ?) DESC,
                     (fp.session_id = ?) DESC, fp.id DESC
            LIMIT 1";
        $candidate = $this->conn->prepare($candidateSql);
        if (!$candidate) throw new RuntimeException('Unable to resolve the target technology fee package.');
        $planType = (string)$current['plan_type'];
        $candidate->bind_param(
            'isisiiiii',
            $this->institutionId,
            $planType,
            $sessionId,
            $className,
            $newTechnologyId,
            $newDepartmentId,
            $newTechnologyId,
            $newDepartmentId,
            $sessionId
        );
        $candidate->execute();
        $target = $candidate->get_result()->fetch_assoc();
        $candidate->close();
        if (!$target) {
            throw new DomainException('No eligible tuition package is configured for the target technology, class, and session.');
        }
        if ((int)$target['id'] === (int)$current['fee_plan_id']) return [];

        $academicYearNo = !empty($current['academic_year_no']) ? (int)$current['academic_year_no'] : null;
        $amountStmt = $this->conn->prepare("SELECT COALESCE(SUM(pi.amount), 0) AS gross_amount
            FROM fee_plan_items pi
            JOIN fee_plans fp ON fp.id = pi.plan_id AND fp.institution_id = ?
            WHERE pi.plan_id = ? AND (? IS NULL OR pi.academic_year_no IS NULL OR pi.academic_year_no = ?)");
        if (!$amountStmt) throw new RuntimeException('Unable to calculate the target technology package amount.');
        $targetPlanId = (int)$target['id'];
        $amountStmt->bind_param('iiii', $this->institutionId, $targetPlanId, $academicYearNo, $academicYearNo);
        $amountStmt->execute();
        $targetGross = round((float)($amountStmt->get_result()->fetch_assoc()['gross_amount'] ?? 0), 2);
        $amountStmt->close();
        if ($targetGross <= 0) $targetGross = round((float)$target['total_amount'], 2);
        if ($targetGross <= 0) throw new DomainException('The target technology tuition package has no payable amount.');

        $oldGross = round((float)$current['contract_gross_amount'], 2);
        $oldDiscount = round((float)$current['contract_discount_amount'], 2);
        $targetDiscount = 0.0;
        $resolvedDiscountSnapshot = $current['discount_policy_snapshot'] ?? null;
        if ($oldDiscount > 0.004 || !empty($current['discount_policy_id'])) {
            $snapshot = json_decode((string)($current['discount_policy_snapshot'] ?? ''), true);
            $discountType = is_array($snapshot) ? (string)($snapshot['discount_type'] ?? '') : '';
            $discountValue = is_array($snapshot) ? (float)($snapshot['discount_value'] ?? 0) : 0.0;
            if ($discountType === 'percent' && $discountValue >= 0 && $discountValue <= 100) {
                $targetDiscount = round($targetGross * $discountValue / 100, 2);
            } elseif ($discountType === 'fixed' && $discountValue >= 0) {
                $targetDiscount = round(min($discountValue, $targetGross), 2);
            } elseif ($discountType === 'fixed_contract_amount' && $oldGross > 0) {
                $targetDiscount = round(min($targetGross, $targetGross * $oldDiscount / $oldGross), 2);
            } else {
                $legacyRate = match (trim((string)($admission['concession_type'] ?? ''))) {
                    'Quarter' => 0.25,
                    'Half' => 0.50,
                    'Full' => 0.75,
                    'Exempted' => 1.00,
                    default => null,
                };
                if ($legacyRate === null || $oldGross <= 0 || abs($oldDiscount - round($oldGross * $legacyRate, 2)) >= 0.01) {
                    throw new DomainException('This discounted tuition contract has no reliable concession snapshot. Finance must reconcile it before technology transfer.');
                }
                $targetDiscount = round($targetGross * $legacyRate, 2);
                $resolvedDiscountSnapshot = json_encode([
                    'name' => (string)$admission['concession_type'] . ' Freeship',
                    'source' => 'legacy_admission_concession',
                    'discount_type' => 'percent',
                    'discount_value' => $legacyRate * 100,
                    'discount_scope' => 'package',
                    'academic_year_no' => $academicYearNo,
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                if ($resolvedDiscountSnapshot === false) throw new RuntimeException('Unable to preserve the concession snapshot.');
            }
        }
        $targetNet = round(max(0.0, $targetGross - $targetDiscount), 2);

        $billedStmt = $this->conn->prepare("SELECT
                COALESCE((SELECT SUM(i.total_amount) FROM fee_invoices i
                    WHERE i.institution_id = ? AND i.fee_assignment_id = ? AND i.status NOT IN ('cancelled','exempted')), 0)
              + COALESCE((SELECT SUM(fii.amount - fii.discount_amount)
                    FROM fee_invoice_items fii
                    JOIN fee_invoices i ON i.id = fii.invoice_id AND i.institution_id = fii.institution_id
                    WHERE fii.institution_id = ? AND fii.fee_assignment_id = ? AND i.fee_assignment_id IS NULL
                      AND i.status NOT IN ('cancelled','exempted')), 0) AS billed_amount");
        if (!$billedStmt) throw new RuntimeException('Unable to inspect billed tuition before package transfer.');
        $assignmentId = (int)$current['id'];
        $billedStmt->bind_param('iiii', $this->institutionId, $assignmentId, $this->institutionId, $assignmentId);
        $billedStmt->execute();
        $billedAmount = round((float)($billedStmt->get_result()->fetch_assoc()['billed_amount'] ?? 0), 2);
        $billedStmt->close();

        $oldNet = round((float)$current['contract_net_amount'], 2);
        if ($targetNet + 0.004 < $billedAmount) {
            throw new DomainException('The target package is below the amount already billed. Finance must review this transfer; invoices and payments were not changed.');
        }

        return [[
            'assignment_id' => $assignmentId,
            'old_fee_plan_id' => (int)$current['fee_plan_id'],
            'old_plan_name' => (string)$current['plan_name'],
            'new_fee_plan_id' => $targetPlanId,
            'new_plan_name' => (string)$target['name'],
            'old_contract_gross' => $oldGross,
            'old_contract_discount' => $oldDiscount,
            'old_contract_net' => $oldNet,
            'new_contract_gross' => $targetGross,
            'new_contract_discount' => $targetDiscount,
            'new_contract_net' => $targetNet,
            'discount_policy_snapshot' => $resolvedDiscountSnapshot,
            'difference' => round($targetNet - $oldNet, 2),
            'billed_before_transfer' => $billedAmount,
        ]];
    }

    private function attachPackageDifferenceToTransferInvoice(int $invoiceId, array $change, float $administrativeFee): void {
        $difference = round(max(0.0, (float)$change['difference']), 2);
        if ($invoiceId <= 0 || $difference <= 0) return;

        $item = $this->conn->prepare("SELECT id FROM fee_invoice_items WHERE institution_id = ? AND invoice_id = ? ORDER BY id LIMIT 1 FOR UPDATE");
        if (!$item) throw new RuntimeException('Unable to load the transfer voucher line item.');
        $item->bind_param('ii', $this->institutionId, $invoiceId);
        $item->execute();
        $itemId = (int)($item->get_result()->fetch_assoc()['id'] ?? 0);
        $item->close();
        if ($itemId <= 0) throw new RuntimeException('The transfer voucher has no line item to reconcile.');

        $assignmentId = (int)$change['assignment_id'];
        $label = 'Technology Package Upgrade Difference';
        if ($administrativeFee > 0.004) {
            $update = $this->conn->prepare("UPDATE fee_invoice_items SET amount = ? WHERE id = ? AND institution_id = ?");
            $update->bind_param('dii', $administrativeFee, $itemId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                throw new RuntimeException('Unable to preserve the administrative transfer fee line.');
            }
            $update->close();

            $insert = $this->conn->prepare("INSERT INTO fee_invoice_items
                (institution_id, invoice_id, fee_plan_item_id, fee_assignment_id, fee_head_id, fee_head_code,
                 fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order)
                VALUES (?, ?, NULL, ?, NULL, NULL, ?, 'tuition_academic', ?, 0.00, 0.00, 1)");
            if (!$insert) throw new RuntimeException('Unable to prepare the package difference line item.');
            $insert->bind_param('iiisd', $this->institutionId, $invoiceId, $assignmentId, $label, $difference);
            if (!$insert->execute() || $insert->affected_rows !== 1) {
                throw new RuntimeException('Unable to add the package difference line item.');
            }
            $insert->close();
        } else {
            $update = $this->conn->prepare("UPDATE fee_invoice_items
                SET fee_assignment_id = ?, fee_head_title = ?, category_type = 'tuition_academic', amount = ?
                WHERE id = ? AND institution_id = ?");
            $update->bind_param('isdii', $assignmentId, $label, $difference, $itemId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                throw new RuntimeException('Unable to classify the package difference voucher.');
            }
            $update->close();
        }
    }

    private function applyTechnologyPackageChanges(array $request): array {
        $changes = json_decode((string)($request['fee_package_change_snapshot'] ?? ''), true);
        if (!is_array($changes) || !$changes) return [];

        $applied = [];
        foreach ($changes as $change) {
            $assignmentId = (int)($change['assignment_id'] ?? 0);
            $oldPlanId = (int)($change['old_fee_plan_id'] ?? 0);
            $newPlanId = (int)($change['new_fee_plan_id'] ?? 0);
            $newGross = round((float)($change['new_contract_gross'] ?? 0), 2);
            $newDiscount = round((float)($change['new_contract_discount'] ?? 0), 2);
            $newNet = round((float)($change['new_contract_net'] ?? 0), 2);
            $discountSnapshot = isset($change['discount_policy_snapshot']) ? (string)$change['discount_policy_snapshot'] : null;
            if ($assignmentId <= 0 || $oldPlanId <= 0 || $newPlanId <= 0 || $newNet <= 0) {
                throw new RuntimeException('The saved fee-package transfer snapshot is incomplete.');
            }

            $lock = $this->conn->prepare("SELECT fee_plan_id, billing_mode, installment_count, first_installment_amount,
                       recurring_amount, contract_gross_amount, contract_discount_amount, contract_net_amount
                FROM student_fee_plan_assignments
                WHERE id = ? AND institution_id = ? AND student_id = ? AND admission_id = ? AND status = 'active'
                FOR UPDATE");
            if (!$lock) throw new RuntimeException('Unable to lock the tuition package for transfer.');
            $studentId = (int)$request['student_id'];
            $admissionId = (int)$request['admission_id'];
            $lock->bind_param('iiii', $assignmentId, $this->institutionId, $studentId, $admissionId);
            $lock->execute();
            $current = $lock->get_result()->fetch_assoc();
            $lock->close();
            if (!$current) throw new DomainException('The active tuition package changed after the transfer request. Finance review is required.');
            if ((int)$current['fee_plan_id'] === $newPlanId && abs((float)$current['contract_net_amount'] - $newNet) < 0.01) continue;
            if ((int)$current['fee_plan_id'] !== $oldPlanId || abs((float)$current['contract_net_amount'] - (float)$change['old_contract_net']) >= 0.01) {
                throw new DomainException('The tuition package changed after the transfer request. Finance review is required.');
            }

            $newFirstInstallment = (float)($current['first_installment_amount'] ?? 0);
            $newRecurringAmount = (float)($current['recurring_amount'] ?? 0);
            $installmentCount = max(1, (int)($current['installment_count'] ?? 1));
            if ((string)($current['billing_mode'] ?? '') === 'installments') {
                $newFirstInstallment = min($newNet, $newFirstInstallment > 0
                    ? $newFirstInstallment : round($newNet / $installmentCount, 2));
                $newRecurringAmount = $installmentCount > 1
                    ? round(max(0.0, $newNet - $newFirstInstallment) / ($installmentCount - 1), 2)
                    : 0.0;
            }

            $note = 'Technology transfer package change: ' . (string)$change['old_plan_name'] . ' -> ' . (string)$change['new_plan_name'];
            $update = $this->conn->prepare("UPDATE student_fee_plan_assignments
                SET fee_plan_id = ?, contract_gross_amount = ?, contract_discount_amount = ?, contract_net_amount = ?,
                    first_installment_amount = ?, second_installment_amount = NULL, recurring_amount = ?,
                    discount_policy_snapshot = COALESCE(?, discount_policy_snapshot),
                    arrangement_notes = LEFT(CONCAT_WS(' ', NULLIF(arrangement_notes, ''), ?), 500)
                WHERE id = ? AND institution_id = ? AND student_id = ? AND fee_plan_id = ? AND status = 'active'");
            if (!$update) throw new RuntimeException('Unable to prepare the tuition package change.');
            $update->bind_param('idddddssiiii', $newPlanId, $newGross, $newDiscount, $newNet,
                $newFirstInstallment, $newRecurringAmount, $discountSnapshot, $note,
                $assignmentId, $this->institutionId, $studentId, $oldPlanId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                throw new RuntimeException('Unable to apply the target technology tuition package.');
            }
            $update->close();

            $sync = $this->conn->prepare("UPDATE students SET fee_plan_id = ? WHERE id = ? AND institution_id = ? AND fee_plan_id = ?");
            if (!$sync) throw new RuntimeException('Unable to prepare the student package synchronization.');
            $sync->bind_param('iiii', $newPlanId, $studentId, $this->institutionId, $oldPlanId);
            if (!$sync->execute()) throw new RuntimeException('Unable to synchronize the student fee package.');
            $sync->close();
            $applied[] = $change;
        }
        return $applied;
    }

    public function previewTechnologyPackageChange(int $admissionId, int $newTechnologyId): array {
        if ($admissionId <= 0 || $newTechnologyId <= 0) {
            return ['success' => false, 'message' => 'Select a valid target technology.'];
        }
        $admissionStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ? AND status = 'active' LIMIT 1");
        $technologyStmt = $this->conn->prepare("SELECT t.dept_id FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL AND d.institution_id = ? WHERE t.id = ? LIMIT 1");
        if (!$admissionStmt || !$technologyStmt) return ['success' => false, 'message' => 'Unable to preview the target fee package.'];
        $admissionStmt->bind_param('ii', $admissionId, $this->institutionId);
        $admissionStmt->execute();
        $admission = $admissionStmt->get_result()->fetch_assoc();
        $admissionStmt->close();
        $technologyStmt->bind_param('ii', $this->institutionId, $newTechnologyId);
        $technologyStmt->execute();
        $departmentId = (int)($technologyStmt->get_result()->fetch_assoc()['dept_id'] ?? 0);
        $technologyStmt->close();
        if (!$admission || $departmentId <= 0) return ['success' => false, 'message' => 'The admission or target technology is unavailable.'];

        try {
            $changes = $this->resolveTechnologyPackageChanges($admission, $newTechnologyId, $departmentId);
            $difference = round(array_sum(array_map(static fn(array $change): float => (float)$change['difference'], $changes)), 2);
            return [
                'success' => true,
                'package_difference_amount' => $difference,
                'package_changes' => $changes,
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function auditCompletedTechnologyTransferPackages(int $limit = 500): array {
        $limit = max(1, min(2000, $limit));
        $stmt = $this->conn->prepare("SELECT r.id, r.admission_id, r.student_id, r.old_technology_id, r.new_technology_id,
                   r.completed_at, s.name AS student_name, s.roll_no
            FROM student_transfer_requests r
            JOIN student_admissions a ON a.id = r.admission_id AND a.institution_id = r.institution_id
            JOIN students s ON s.id = r.student_id AND s.institution_id = r.institution_id
            WHERE r.institution_id = ? AND r.transfer_type = 'technology' AND r.status = 'completed'
              AND a.status = 'active' AND a.technology_id = r.new_technology_id
            ORDER BY r.id DESC LIMIT ?");
        if (!$stmt) throw new RuntimeException('Unable to audit completed technology transfers.');
        $stmt->bind_param('ii', $this->institutionId, $limit);
        $stmt->execute();
        $requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $rows = [];
        foreach ($requests as $request) {
            $preview = $this->previewTechnologyPackageChange((int)$request['admission_id'], (int)$request['new_technology_id']);
            if (empty($preview['success'])) {
                $rows[] = $request + ['status' => 'manual_review', 'message' => (string)($preview['message'] ?? 'Unable to preview package change.')];
                continue;
            }
            if (empty($preview['package_changes'])) continue;
            $rows[] = $request + [
                'status' => 'repairable',
                'package_difference_amount' => (float)$preview['package_difference_amount'],
                'package_changes' => $preview['package_changes'],
            ];
        }
        return $rows;
    }

    public function repairCompletedTechnologyTransferPackage(int $requestId, int $userId, string $userEmail): array {
        if ($requestId <= 0 || $userId <= 0 || trim($userEmail) === '') {
            return ['success' => false, 'message' => 'A transfer request, actor user, and actor email are required.'];
        }

        $actor = $this->conn->prepare('SELECT email FROM users WHERE id = ? AND institution_id = ? LIMIT 1');
        if (!$actor) return ['success' => false, 'message' => 'Unable to verify the repair actor.'];
        $actor->bind_param('ii', $userId, $this->institutionId);
        $actor->execute();
        $actorEmail = trim((string)($actor->get_result()->fetch_assoc()['email'] ?? ''));
        $actor->close();
        if ($actorEmail === '' || strcasecmp($actorEmail, trim($userEmail)) !== 0) {
            return ['success' => false, 'message' => 'The repair actor does not belong to this institution or the email does not match.'];
        }
        $userEmail = $actorEmail;

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT r.*, a.academic_session_id, a.class_name, a.status AS admission_status,
                       a.technology_id AS current_technology_id
                FROM student_transfer_requests r
                JOIN student_admissions a ON a.id = r.admission_id AND a.institution_id = r.institution_id
                WHERE r.id = ? AND r.institution_id = ? AND r.transfer_type = 'technology' AND r.status = 'completed'
                LIMIT 1 FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Unable to load the completed technology transfer.');
            $stmt->bind_param('ii', $requestId, $this->institutionId);
            $stmt->execute();
            $request = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$request) throw new DomainException('Completed technology transfer not found.');
            if (($request['admission_status'] ?? '') !== 'active' || (int)$request['current_technology_id'] !== (int)$request['new_technology_id']) {
                throw new DomainException('The student has moved again or the admission is inactive. Manual finance review is required.');
            }

            $admissionStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ? FOR UPDATE");
            $admissionId = (int)$request['admission_id'];
            $admissionStmt->bind_param('ii', $admissionId, $this->institutionId);
            $admissionStmt->execute();
            $admission = $admissionStmt->get_result()->fetch_assoc();
            $admissionStmt->close();
            $changes = $this->resolveTechnologyPackageChanges($admission, (int)$request['new_technology_id'], (int)$request['new_department_id']);
            if (!$changes) {
                $this->conn->commit();
                return ['success' => true, 'unchanged' => true, 'message' => 'The technology transfer fee package is already correct.'];
            }

            $difference = round(array_sum(array_map(static fn(array $change): float => (float)$change['difference'], $changes)), 2);
            $snapshot = json_encode($changes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($snapshot === false) throw new RuntimeException('Unable to preserve the repair snapshot.');
            $invoiceId = null;
            $printUrl = null;
            if ($difference > 0.004) {
                require_once __DIR__ . '/FeeInvoiceService.php';
                $invoiceService = new FeeInvoiceService($this->conn, $this->institutionId, (int)$request['academic_session_id']);
                $invoice = $invoiceService->createLifecycleTransferInvoice(
                    (int)$request['student_id'],
                    (int)$request['academic_session_id'],
                    'Technology Package Upgrade Reconciliation',
                    $difference,
                    $userId,
                    $userEmail,
                    true,
                    $this->currentDatabaseDate()
                );
                if (($invoice['status'] ?? '') !== 'success') {
                    throw new RuntimeException((string)($invoice['message'] ?? 'Unable to create the package difference invoice.'));
                }
                $invoiceId = (int)$invoice['invoice_id'];
                $printUrl = (string)$invoice['print_url'];
                $this->attachPackageDifferenceToTransferInvoice($invoiceId, $changes[0], 0.0);
            }

            $save = $this->conn->prepare("UPDATE student_transfer_requests
                SET fee_package_change_snapshot = ?, package_difference_amount = ?
                WHERE id = ? AND institution_id = ?");
            $save->bind_param('sdii', $snapshot, $difference, $requestId, $this->institutionId);
            if (!$save->execute() || $save->affected_rows !== 1) throw new RuntimeException('Unable to save the package repair snapshot.');
            $save->close();

            $request['fee_package_change_snapshot'] = $snapshot;
            $request['package_difference_amount'] = $difference;
            $applied = $this->applyTechnologyPackageChanges($request);
            $details = json_encode([
                'request_id' => $requestId,
                'invoice_id' => $invoiceId,
                'package_difference_amount' => $difference,
                'changes' => $applied,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'TECHNOLOGY_TRANSFER_PACKAGE_RECONCILED', $details ?: 'Technology transfer package reconciled.')) {
                throw new RuntimeException('Unable to record the package reconciliation audit event.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the package reconciliation.');
            return [
                'success' => true,
                'unchanged' => false,
                'package_difference_amount' => $difference,
                'invoice_id' => $invoiceId,
                'print_url' => $printUrl,
                'message' => $difference > 0
                    ? 'Fee package corrected and the package difference invoice was created.'
                    : 'Fee package corrected. No refund or cash payment was created.',
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function normalizeShiftName(string $shift): string {
        $shift = strtolower(trim($shift));
        $shift = preg_replace('/^shift\s+/', '', $shift);
        if (strpos($shift, 'morning') !== false) {
            return 'morning';
        }
        if (strpos($shift, 'evening') !== false) {
            return 'evening';
        }
        if (strpos($shift, 'weekend') !== false) {
            return 'weekend';
        }
        return $shift;
    }

    /**
     * Keep the linked student portal identity aligned when a transfer changes the roll number.
     * Passwords are intentionally preserved; only the generated username is changed.
     */
    private function synchronizeStudentUsernameForRoll(int $studentId, string $newRoll, array $context = []): array {
        $stmt = $this->conn->prepare("
            SELECT s.name, s.username, s.roll_no,
                   u.id AS account_user_id, u.username AS account_username
            FROM students s
            LEFT JOIN users u
              ON u.institution_id = s.institution_id
             AND u.role = 'student'
             AND (u.username = s.username OR ((s.username IS NULL OR s.username = '') AND u.username = s.roll_no))
            WHERE s.id = ? AND s.institution_id = ?
            LIMIT 1
            FOR UPDATE
        ");
        if (!$stmt) {
            throw new RuntimeException('Failed to prepare the student credential lookup.');
        }
        $stmt->bind_param('ii', $studentId, $this->institutionId);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$student) {
            throw new RuntimeException('Student record not found while synchronizing transfer credentials.');
        }

        $oldUsername = trim((string)($student['account_username'] ?? $student['username'] ?? ''));
        $accountUserId = (int)($student['account_user_id'] ?? 0);
        if ($accountUserId <= 0) {
            return ['account_user_id' => 0, 'old_username' => $oldUsername, 'new_username' => $oldUsername];
        }

        $credentialService = new StudentCredentialService($this->conn, $this->institutionId);
        $context['exclude_user_id'] = $accountUserId;
        $newUsername = $credentialService->generateUsername($newRoll, (string)$student['name'], null, $context);
        if ($newUsername !== $oldUsername) {
            $updateUser = $this->conn->prepare("
                UPDATE users
                SET username = ?
                WHERE id = ? AND institution_id = ? AND role = 'student'
            ");
            if (!$updateUser) {
                throw new RuntimeException('Failed to prepare the transferred student username update.');
            }
            $updateUser->bind_param('sii', $newUsername, $accountUserId, $this->institutionId);
            if (!$updateUser->execute() || $updateUser->affected_rows !== 1) {
                $error = $updateUser->error;
                $updateUser->close();
                throw new RuntimeException('Failed to update the transferred student username' . ($error !== '' ? ': ' . $error : '.'));
            }
            $updateUser->close();
        }

        $updateStudent = $this->conn->prepare("UPDATE students SET username = ? WHERE id = ? AND institution_id = ?");
        if (!$updateStudent) {
            throw new RuntimeException('Failed to prepare the student credential synchronization.');
        }
        $updateStudent->bind_param('sii', $newUsername, $studentId, $this->institutionId);
        if (!$updateStudent->execute()) {
            $error = $updateStudent->error;
            $updateStudent->close();
            throw new RuntimeException('Failed to synchronize the transferred student username' . ($error !== '' ? ': ' . $error : '.'));
        }
        $updateStudent->close();

        return ['account_user_id' => $accountUserId, 'old_username' => $oldUsername, 'new_username' => $newUsername];
    }

    private function decorateTransferRequest(array $row): array {
        if (!empty($row['token'])) {
            $row['voucher_print_url'] = getAppBaseUrl() . 'print-challan?token=' . rawurlencode((string)$row['token']);
        }
        $row['invoice_id'] = isset($row['invoice_id']) ? (int)$row['invoice_id'] : null;
        $row['student_id'] = (int)($row['student_id'] ?? 0);
        $row['admission_id'] = (int)($row['admission_id'] ?? 0);
        $row['total_amount'] = (float)($row['total_amount'] ?? 0);
        $row['paid_amount'] = (float)($row['paid_amount'] ?? 0);
        return $row;
    }

    public function getPendingShiftTransferForStudent(int $studentId): ?array {
        if ($studentId <= 0) {
            return null;
        }

        $stmt = $this->conn->prepare("
            SELECT r.*, i.token, i.consumer_number, i.status AS invoice_status, i.total_amount, i.paid_amount
            FROM student_transfer_requests r
            LEFT JOIN fee_invoices i ON i.id = r.invoice_id AND i.institution_id = r.institution_id
            WHERE r.institution_id = ? AND r.student_id = ? AND r.transfer_type = 'shift' AND r.status = 'pending_payment'
            ORDER BY r.id DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ii", $this->institutionId, $studentId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            return $this->decorateTransferRequest($row);
        }

        return null;
    }

    public function getPendingShiftTransferForAdmission(int $admissionId, bool $forUpdate = false): ?array {
        return $this->getPendingTransferForAdmission($admissionId, 'shift', $forUpdate);
    }

    public function getPendingTechnologyTransferForAdmission(int $admissionId, bool $forUpdate = false): ?array {
        return $this->getPendingTransferForAdmission($admissionId, 'technology', $forUpdate);
    }

    private function getPendingTransferForAdmission(int $admissionId, string $transferType, bool $forUpdate = false): ?array {
        $sql = "
            SELECT r.*, i.token, i.consumer_number, i.status AS invoice_status, i.total_amount, i.paid_amount
            FROM student_transfer_requests r
            LEFT JOIN fee_invoices i ON i.id = r.invoice_id AND i.institution_id = r.institution_id
            WHERE r.institution_id = ? AND r.admission_id = ? AND r.transfer_type = ? AND r.status = 'pending_payment'
            ORDER BY r.id DESC
            LIMIT 1
        " . ($forUpdate ? " FOR UPDATE" : "");
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("iis", $this->institutionId, $admissionId, $transferType);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            return $this->decorateTransferRequest($row);
        }

        return null;
    }

    private function getAnyPendingTransferForAdmission(int $admissionId, bool $forUpdate = false): ?array {
        $sql = "
            SELECT r.*, i.token, i.consumer_number, i.status AS invoice_status, i.total_amount, i.paid_amount
            FROM student_transfer_requests r
            LEFT JOIN fee_invoices i ON i.id = r.invoice_id AND i.institution_id = r.institution_id
            WHERE r.institution_id = ? AND r.admission_id = ? AND r.status = 'pending_payment'
            ORDER BY r.id DESC
            LIMIT 1
        " . ($forUpdate ? " FOR UPDATE" : "");
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return null;
        $stmt->bind_param('ii', $this->institutionId, $admissionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? $this->decorateTransferRequest($row) : null;
    }

    public function getPendingTransferForInvoice(int $invoiceId): ?array {
        if ($invoiceId <= 0) {
            return null;
        }

        $stmt = $this->conn->prepare("
            SELECT r.*, i.token, i.consumer_number, i.status AS invoice_status, i.total_amount, i.paid_amount
            FROM student_transfer_requests r
            LEFT JOIN fee_invoices i ON i.id = r.invoice_id AND i.institution_id = r.institution_id
            WHERE r.institution_id = ? AND r.invoice_id = ? AND r.status = 'pending_payment'
            ORDER BY r.id DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ii", $this->institutionId, $invoiceId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ? $this->decorateTransferRequest($row) : null;
    }

    private function findUnlinkedPendingShiftInvoice(?int $studentId = null, ?int $admissionId = null, bool $forUpdate = false): ?array {
        $where = ["i.institution_id = ?", "i.title = 'Shift Transfer Fee'", "i.status IN ('unpaid', 'partial', 'overdue')"];
        $types = "i";
        $params = [$this->institutionId];
        if ($studentId !== null) {
            $where[] = "i.student_id = ?";
            $types .= "i";
            $params[] = $studentId;
        }
        if ($admissionId !== null) {
            $where[] = "a.id = ?";
            $types .= "i";
            $params[] = $admissionId;
        }

        $sql = "
            SELECT
                0 AS id,
                i.institution_id,
                i.student_id,
                a.id AS admission_id,
                i.id AS invoice_id,
                'shift' AS transfer_type,
                COALESCE(h.old_shift, s.shift) AS old_shift,
                COALESCE(h.new_shift, s.shift) AS new_shift,
                COALESCE(h.old_roll_number, s.roll_no) AS old_roll_number,
                COALESCE(h.new_roll_number, s.roll_no) AS new_roll_number,
                COALESCE(h.effective_date, DATE(i.created_at), CURDATE()) AS effective_date,
                COALESCE(h.reason, 'Shift Transfer Request') AS reason,
                h.remarks,
                'pending_payment' AS status,
                i.token,
                i.consumer_number,
                i.status AS invoice_status,
                i.total_amount,
                i.paid_amount
            FROM fee_invoices i
            JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
            JOIN student_admissions a ON a.student_id = i.student_id AND a.institution_id = i.institution_id AND a.status = 'active'
            LEFT JOIN student_transfer_requests r ON r.invoice_id = i.id AND r.institution_id = i.institution_id AND r.transfer_type = 'shift'
            LEFT JOIN student_admission_status_history h ON h.id = (
                SELECT h2.id
                FROM student_admission_status_history h2
                WHERE h2.institution_id = i.institution_id
                  AND h2.student_id = i.student_id
                  AND h2.admission_id = a.id
                  AND h2.action_type IN ('transfer_shift', 'transfer_shift_request')
                ORDER BY h2.id DESC
                LIMIT 1
            )
            WHERE " . implode(' AND ', $where) . "
              AND r.id IS NULL
            ORDER BY i.id DESC
            LIMIT 1
        " . ($forUpdate ? " FOR UPDATE" : "");

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ? $this->decorateTransferRequest($row) : null;
    }

    private function completeShiftTransferRequest(int $requestId, int $userId, string $userEmail, ?string $completionDate = null): ?array {
        $reqStmt = $this->conn->prepare("
            SELECT *
            FROM student_transfer_requests
            WHERE id = ? AND institution_id = ? AND transfer_type = 'shift' AND status = 'pending_payment'
            LIMIT 1
            FOR UPDATE
        ");
        if (!$reqStmt) {
            throw new Exception('Failed to prepare pending transfer lookup: ' . $this->conn->error);
        }
        $reqStmt->bind_param("ii", $requestId, $this->institutionId);
        $reqStmt->execute();
        $request = $reqStmt->get_result()->fetch_assoc();
        $reqStmt->close();
        if (!$request) {
            return null;
        }

        $admissionId = (int)$request['admission_id'];
        $studentId = (int)$request['student_id'];
        $newShift = (string)$request['new_shift'];
        $effectiveDate = $completionDate ?: $this->currentDatabaseDate();
        $reason = (string)($request['reason'] ?? 'Shift Transfer');
        $remarks = (string)($request['remarks'] ?? '');

        $admStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ? FOR UPDATE");
        if (!$admStmt) {
            throw new Exception('Failed to prepare admission lookup: ' . $this->conn->error);
        }
        $admStmt->bind_param("ii", $admissionId, $this->institutionId);
        $admStmt->execute();
        $currentAdm = $admStmt->get_result()->fetch_assoc();
        $admStmt->close();
        if (!$currentAdm) {
            throw new Exception('Admission record not found for pending shift transfer.');
        }
        if (($currentAdm['status'] ?? '') !== 'active') {
            throw new DomainException('The transfer cannot be applied because the admission is no longer active.');
        }

        $actualOldShift = (string)$currentAdm['shift'];
        $historyOldShift = (string)($request['old_shift'] ?? $actualOldShift);
        $oldRollNumber = (string)$currentAdm['roll_number'];
        $historyOldRollNumber = (string)($request['old_roll_number'] ?? $oldRollNumber);
        $newRollNumber = trim((string)($request['new_roll_number'] ?? ''));
        if ($newRollNumber === '') {
            $newRollNumber = $oldRollNumber;
        }
        $completionRemarks = trim($remarks);
        if ($completionRemarks === '' || stripos($completionRemarks, 'Requested shift transfer') === 0) {
            $completionRemarks = "Paid voucher collected. Shift applied from {$historyOldShift} to {$newShift}.";
            if ($newRollNumber !== $historyOldRollNumber) {
                $completionRemarks .= " Roll changed from {$historyOldRollNumber} to {$newRollNumber}.";
            }
        }

        if ($newRollNumber !== $oldRollNumber && $this->isRollCollision($newRollNumber, $studentId, (int)$currentAdm['academic_session_id'], $admissionId)) {
            throw new Exception("Roll number '$newRollNumber' is already assigned.");
        }

        $credentialSync = ['old_username' => '', 'new_username' => ''];
        if ($newRollNumber !== $oldRollNumber) {
            $credentialSync = $this->synchronizeStudentUsernameForRoll($studentId, $newRollNumber, [
                'session_id' => (int)$currentAdm['academic_session_id'],
                'academic_session_id' => (int)$currentAdm['academic_session_id'],
                'technology_id' => (int)$currentAdm['technology_id'],
                'class_name' => (string)$currentAdm['class_name'],
                'section' => (string)$currentAdm['section'],
            ]);
        }

        if (strcasecmp(trim($newShift), trim($actualOldShift)) !== 0 || $newRollNumber !== $oldRollNumber) {
            $updAdm = $this->conn->prepare("
                UPDATE student_admissions
                SET shift = ?, roll_number = ?, updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?
            ");
            $updAdm->bind_param("ssiii", $newShift, $newRollNumber, $userId, $admissionId, $this->institutionId);
            if (!$updAdm->execute()) {
                throw new Exception("Failed to update admission shift: " . $updAdm->error);
            }
            $updAdm->close();

            $updStu = $this->conn->prepare("
                UPDATE students
                SET shift = ?, roll_no = ?
                WHERE id = ? AND institution_id = ?
            ");
            $updStu->bind_param("ssii", $newShift, $newRollNumber, $studentId, $this->institutionId);
            if (!$updStu->execute()) {
                throw new Exception("Failed to sync student shift: " . $updStu->error);
            }
            $updStu->close();
        }

        $histStmt = $this->conn->prepare("
            INSERT INTO `student_admission_status_history` (
                `institution_id`, `student_id`, `admission_id`,
                `action_type`, `status_before`, `status_after`,
                `effective_date`, `reason`, `remarks`,
                `old_roll_number`, `new_roll_number`,
                `old_shift`, `new_shift`,
                `changed_by_user_id`
            ) VALUES (?, ?, ?, 'transfer_shift', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $curStatus = $currentAdm['status'];
        $histStmt->bind_param(
            "iiisssssssssi",
            $this->institutionId, $studentId, $admissionId,
            $curStatus, $curStatus,
            $effectiveDate, $reason, $completionRemarks,
            $historyOldRollNumber, $newRollNumber,
            $historyOldShift, $newShift,
            $userId
        );
        if (!$histStmt->execute()) {
            throw new Exception("Failed to record shift history: " . $histStmt->error);
        }
        $histStmt->close();

        if ($newRollNumber !== $historyOldRollNumber) {
            $rollHistStmt = $this->conn->prepare("
                INSERT INTO `student_admission_roll_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `old_roll_number`, `new_roll_number`, `change_type`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, 'shift transfer', ?, ?, ?, ?)
            ");
            $rollHistStmt->bind_param(
                "iiisssssi",
                $this->institutionId, $studentId, $admissionId,
                $historyOldRollNumber, $newRollNumber,
                $effectiveDate, $reason, $completionRemarks,
                $userId
            );
            if (!$rollHistStmt->execute()) {
                throw new Exception("Failed to record roll history: " . $rollHistStmt->error);
            }
            $rollHistStmt->close();
        }

        $done = $this->conn->prepare("
            UPDATE student_transfer_requests
            SET status = 'completed', effective_date = ?, completed_by_user_id = ?, completed_at = NOW()
            WHERE id = ? AND institution_id = ?
        ");
        $done->bind_param("siii", $effectiveDate, $userId, $requestId, $this->institutionId);
        if (!$done->execute()) {
            throw new Exception("Failed to complete shift transfer request: " . $done->error);
        }
        $done->close();

        $this->recordTransferAudit([
            'actor_user_id' => $userId,
            'actor_email' => $userEmail,
            'action_code' => 'ADMISSION_SHIFT_TRANSFER_COMPLETED',
            'target_type' => 'student_transfer_request',
            'target_id' => (string)$requestId,
            'severity' => 'notice',
            'summary' => 'Admission shift transfer completed.',
            'details' => "Completed shift transfer request {$requestId} for admission {$admissionId}.",
            'changes' => [
                'shift' => ['before' => $historyOldShift, 'after' => $newShift],
                'roll_number' => ['before' => $historyOldRollNumber, 'after' => $newRollNumber],
                'username' => ['before' => $credentialSync['old_username'], 'after' => $credentialSync['new_username']],
            ],
            'metadata' => ['admission_id' => $admissionId, 'student_id' => $studentId, 'reason' => $reason],
            'idempotency_key' => "admission-shift-transfer-completed:{$requestId}",
        ]);

        return $request;
    }

    private function completeTechnologyTransferRequest(int $requestId, int $userId, string $userEmail, ?string $completionDate = null): ?array {
        $reqStmt = $this->conn->prepare("
            SELECT *
            FROM student_transfer_requests
            WHERE id = ? AND institution_id = ? AND transfer_type = 'technology' AND status = 'pending_payment'
            LIMIT 1
            FOR UPDATE
        ");
        if (!$reqStmt) {
            throw new Exception('Failed to prepare pending technology transfer lookup: ' . $this->conn->error);
        }
        $reqStmt->bind_param("ii", $requestId, $this->institutionId);
        $reqStmt->execute();
        $request = $reqStmt->get_result()->fetch_assoc();
        $reqStmt->close();
        if (!$request) {
            return null;
        }

        $admissionId = (int)$request['admission_id'];
        $studentId = (int)$request['student_id'];
        $newTechId = (int)($request['new_technology_id'] ?? 0);
        $newDeptId = (int)($request['new_department_id'] ?? 0);
        $oldTechId = (int)($request['old_technology_id'] ?? 0);
        $oldDeptId = (int)($request['old_department_id'] ?? 0);
        $effectiveDate = $completionDate ?: $this->currentDatabaseDate();
        $reason = (string)($request['reason'] ?? 'Technology Transfer');
        $remarks = trim((string)($request['remarks'] ?? ''));

        if ($newTechId <= 0 || $newDeptId <= 0) {
            throw new Exception('Pending technology transfer target is incomplete.');
        }

        $admStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ? FOR UPDATE");
        if (!$admStmt) {
            throw new Exception('Failed to prepare admission lookup: ' . $this->conn->error);
        }
        $admStmt->bind_param("ii", $admissionId, $this->institutionId);
        $admStmt->execute();
        $currentAdm = $admStmt->get_result()->fetch_assoc();
        $admStmt->close();
        if (!$currentAdm) {
            throw new Exception('Admission record not found for pending technology transfer.');
        }
        if (($currentAdm['status'] ?? '') !== 'active') {
            throw new DomainException('The transfer cannot be applied because the admission is no longer active.');
        }

        $capacityService = new ProgramCapacityService(
            $this->conn,
            $this->institutionId,
            (int)$currentAdm['academic_session_id']
        );
        $capacityService->assertAndLockSeat(
            $newTechId,
            (int)$currentAdm['academic_session_id'],
            null,
            false,
            null,
            $userEmail,
            null,
            (string)$currentAdm['class_name']
        );

        $actualOldTechId = (int)$currentAdm['technology_id'];
        if ($newTechId === $actualOldTechId) {
            throw new Exception('The student is already enrolled in the selected technology.');
        }

        $packageChanges = $this->applyTechnologyPackageChanges($request);

        $oldRollNumber = (string)$currentAdm['roll_number'];
        $historyOldRollNumber = (string)($request['old_roll_number'] ?? $oldRollNumber);
        $newRollNumber = trim((string)($request['new_roll_number'] ?? ''));
        if ($newRollNumber === '') {
            $newRollNumber = $oldRollNumber;
        }

        if ($newRollNumber !== $oldRollNumber && $this->isRollCollision($newRollNumber, $studentId, (int)$currentAdm['academic_session_id'], $admissionId)) {
            throw new Exception("Roll number '$newRollNumber' is already assigned.");
        }

        $credentialSync = ['old_username' => '', 'new_username' => ''];
        if ($newRollNumber !== $oldRollNumber) {
            $credentialSync = $this->synchronizeStudentUsernameForRoll($studentId, $newRollNumber, [
                'session_id' => (int)$currentAdm['academic_session_id'],
                'academic_session_id' => (int)$currentAdm['academic_session_id'],
                'technology_id' => $newTechId,
                'class_name' => (string)$currentAdm['class_name'],
                'section' => (string)$currentAdm['section'],
            ]);
        }

        $completionRemarks = $remarks;
        if ($completionRemarks === '' || stripos($completionRemarks, 'Requested technology transfer') === 0) {
            $completionRemarks = "Paid voucher collected. Technology transfer applied.";
            if ($newRollNumber !== $historyOldRollNumber) {
                $completionRemarks .= " Roll changed from {$historyOldRollNumber} to {$newRollNumber}.";
            }
        }

        $updAdm = $this->conn->prepare("
            UPDATE student_admissions
            SET technology_id = ?, department_id = ?, roll_number = ?, updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND institution_id = ?
        ");
        $updAdm->bind_param("iisiii", $newTechId, $newDeptId, $newRollNumber, $userId, $admissionId, $this->institutionId);
        if (!$updAdm->execute()) {
            throw new Exception("Failed to update admission technology: " . $updAdm->error);
        }
        $updAdm->close();

        $updStu = $this->conn->prepare("
            UPDATE students
            SET technology_id = ?, department_id = ?, roll_no = ?
            WHERE id = ? AND institution_id = ?
        ");
        $updStu->bind_param("iisii", $newTechId, $newDeptId, $newRollNumber, $studentId, $this->institutionId);
        if (!$updStu->execute()) {
            throw new Exception("Failed to sync student technology: " . $updStu->error);
        }
        $updStu->close();

        $histStmt = $this->conn->prepare("
            INSERT INTO `student_admission_status_history` (
                `institution_id`, `student_id`, `admission_id`,
                `action_type`, `status_before`, `status_after`,
                `effective_date`, `reason`, `remarks`,
                `old_roll_number`, `new_roll_number`,
                `old_department_id`, `new_department_id`,
                `old_technology_id`, `new_technology_id`,
                `changed_by_user_id`
            ) VALUES (?, ?, ?, 'transfer_technology', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $curStatus = $currentAdm['status'];
        $histStmt->bind_param(
            "iiisssssssiiiii",
            $this->institutionId, $studentId, $admissionId,
            $curStatus, $curStatus,
            $effectiveDate, $reason, $completionRemarks,
            $historyOldRollNumber, $newRollNumber,
            $oldDeptId, $newDeptId,
            $oldTechId, $newTechId,
            $userId
        );
        if (!$histStmt->execute()) {
            throw new Exception("Failed to record technology transfer history: " . $histStmt->error);
        }
        $histStmt->close();

        if ($newRollNumber !== $historyOldRollNumber) {
            $rollHistStmt = $this->conn->prepare("
                INSERT INTO `student_admission_roll_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `old_roll_number`, `new_roll_number`, `change_type`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, 'technology transfer', ?, ?, ?, ?)
            ");
            $rollHistStmt->bind_param(
                "iiisssssi",
                $this->institutionId, $studentId, $admissionId,
                $historyOldRollNumber, $newRollNumber,
                $effectiveDate, $reason, $completionRemarks,
                $userId
            );
            if (!$rollHistStmt->execute()) {
                throw new Exception("Failed to record roll history: " . $rollHistStmt->error);
            }
            $rollHistStmt->close();
        }

        $done = $this->conn->prepare("
            UPDATE student_transfer_requests
            SET status = 'completed', effective_date = ?, completed_by_user_id = ?, completed_at = NOW()
            WHERE id = ? AND institution_id = ?
        ");
        $done->bind_param("siii", $effectiveDate, $userId, $requestId, $this->institutionId);
        if (!$done->execute()) {
            throw new Exception("Failed to complete technology transfer request: " . $done->error);
        }
        $done->close();

        $this->recordTransferAudit([
            'actor_user_id' => $userId,
            'actor_email' => $userEmail,
            'action_code' => 'ADMISSION_TECHNOLOGY_TRANSFER_COMPLETED',
            'target_type' => 'student_transfer_request',
            'target_id' => (string)$requestId,
            'severity' => 'notice',
            'summary' => 'Admission technology transfer completed.',
            'details' => "Completed technology transfer request {$requestId} for admission {$admissionId}.",
            'changes' => [
                'department_id' => ['before' => $oldDeptId, 'after' => $newDeptId],
                'technology_id' => ['before' => $oldTechId, 'after' => $newTechId],
                'roll_number' => ['before' => $historyOldRollNumber, 'after' => $newRollNumber],
                'username' => ['before' => $credentialSync['old_username'], 'after' => $credentialSync['new_username']],
                'fee_packages' => $packageChanges,
            ],
            'metadata' => [
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'reason' => $reason,
                'package_difference_amount' => (float)($request['package_difference_amount'] ?? 0),
            ],
            'idempotency_key' => "admission-technology-transfer-completed:{$requestId}",
        ]);

        return $request;
    }

    public function completePaidTransferForInvoice(int $invoiceId, int $userId, string $userEmail): array {
        if ($invoiceId <= 0) {
            return ['status' => 'noop'];
        }

        $stmt = $this->conn->prepare("
            SELECT r.id, r.transfer_type,
                   COALESCE((
                       SELECT MAX(p.payment_date)
                       FROM fee_payments p
                       WHERE p.institution_id = r.institution_id
                         AND p.invoice_id = r.invoice_id
                         AND p.status = 'captured'
                   ), CURDATE()) AS completion_date
            FROM student_transfer_requests r
            JOIN fee_invoices i ON i.id = r.invoice_id AND i.institution_id = r.institution_id
            WHERE r.institution_id = ? AND r.invoice_id = ? AND r.transfer_type IN ('shift', 'technology')
              AND r.status = 'pending_payment' AND i.status = 'paid'
            LIMIT 1
        ");
        if (!$stmt) {
            throw new Exception('Failed to prepare paid shift transfer lookup: ' . $this->conn->error);
        }
        $stmt->bind_param("ii", $this->institutionId, $invoiceId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return ['status' => 'noop'];
        }

        if (($row['transfer_type'] ?? '') === 'technology') {
            try {
                $request = $this->completeTechnologyTransferRequest((int)$row['id'], $userId, $userEmail, (string)$row['completion_date']);
            } catch (DomainException $e) {
                return [
                    'status' => 'capacity_blocked',
                    'request_id' => (int)$row['id'],
                    'message' => $e->getMessage(),
                ];
            }
        } else {
            $request = $this->completeShiftTransferRequest((int)$row['id'], $userId, $userEmail, (string)$row['completion_date']);
        }
        return $request ? ['status' => 'success', 'request_id' => (int)$row['id']] : ['status' => 'noop'];
    }

    public function getTransferTypeForInvoice(int $invoiceId): ?string {
        if ($invoiceId <= 0) return null;
        $stmt = $this->conn->prepare("SELECT transfer_type FROM student_transfer_requests WHERE institution_id = ? AND invoice_id = ? AND transfer_type IN ('shift', 'technology') LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param('ii', $this->institutionId, $invoiceId);
        $stmt->execute();
        $type = $stmt->get_result()->fetch_assoc()['transfer_type'] ?? null;
        $stmt->close();
        return is_string($type) ? $type : null;
    }

    public function completePaidShiftTransferForInvoice(int $invoiceId, int $userId, string $userEmail): array {
        return $this->completePaidTransferForInvoice($invoiceId, $userId, $userEmail);
    }

    /**
     * Cancel fully unpaid transfer reservations after the configured overdue period.
     * A zero period disables automatic cancellation.
     */
    public function expireOverdueTransferRequests(?int $graceDays = null, int $limit = 100): array {
        if ($graceDays === null) {
            require_once __DIR__ . '/FeeSettingsService.php';
            $periods = (new FeeSettingsService($this->conn, $this->institutionId))->getDuePeriodDefaults();
            $graceDays = (int)($periods['lifecycle_transfer_auto_cancel_days'] ?? 0);
        }
        $graceDays = max(0, min(365, $graceDays));
        if ($graceDays === 0) {
            return ['success' => true, 'disabled' => true, 'cancelled_request_ids' => [], 'failed_request_ids' => []];
        }
        $limit = max(1, min(500, $limit));

        $stmt = $this->conn->prepare("SELECT r.id
            FROM student_transfer_requests r
            JOIN fee_invoices i ON i.id = r.invoice_id AND i.institution_id = r.institution_id
            WHERE r.institution_id = ? AND r.status = 'pending_payment'
              AND r.transfer_type IN ('shift', 'technology')
              AND i.status IN ('unpaid', 'overdue') AND i.paid_amount = 0
              AND i.due_date IS NOT NULL AND DATEDIFF(CURDATE(), i.due_date) >= ?
            ORDER BY i.due_date, r.id
            LIMIT ?");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Unable to load expired transfer reservations.'];
        }
        $stmt->bind_param('iii', $this->institutionId, $graceDays, $limit);
        $stmt->execute();
        $requestIds = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
        $stmt->close();

        $cancelled = [];
        $failed = [];
        $reason = "Automatically cancelled after {$graceDays} overdue days without payment";
        foreach ($requestIds as $requestId) {
            $result = $this->cancelPendingTransfer($requestId, 0, 'transfer-expiry-worker', $reason);
            if (!empty($result['success'])) $cancelled[] = $requestId;
            else $failed[] = $requestId;
        }

        return [
            'success' => $failed === [],
            'cancelled_request_ids' => $cancelled,
            'failed_request_ids' => $failed,
            'message' => $failed === [] ? 'Expired transfer reservations processed.' : 'Some expired transfer reservations could not be cancelled.',
        ];
    }

    /**
     * Cancel an unpaid transfer request without deleting its voucher or history.
     * The terminal request status releases the reserved destination roll.
     */
    public function cancelPendingTransfer(int $requestId, int $userId, string $userEmail, string $reason): array {
        $reason = trim($reason);
        if ($requestId <= 0) {
            return ['success' => false, 'error' => 'INVALID_REQUEST', 'message' => 'Invalid transfer request.'];
        }
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            return ['success' => false, 'error' => 'INVALID_REASON', 'message' => 'Enter a cancellation reason between 5 and 255 characters.'];
        }

        $userEmail = $this->resolveUserEmail($userId, $userEmail);
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("
                SELECT r.*, i.status AS invoice_status, i.paid_amount,
                       a.status AS admission_status
                FROM student_transfer_requests r
                JOIN student_admissions a
                  ON a.id = r.admission_id AND a.institution_id = r.institution_id
                LEFT JOIN fee_invoices i
                  ON i.id = r.invoice_id AND i.institution_id = r.institution_id
                WHERE r.id = ? AND r.institution_id = ?
                  AND r.transfer_type IN ('shift', 'technology')
                LIMIT 1
                FOR UPDATE
            ");
            if (!$stmt) {
                throw new RuntimeException('Unable to prepare the transfer cancellation lookup.');
            }
            $stmt->bind_param('ii', $requestId, $this->institutionId);
            $stmt->execute();
            $request = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$request) {
                throw new DomainException('Transfer request not found or access denied.');
            }
            if (($request['status'] ?? '') !== 'pending_payment') {
                throw new DomainException('Only a transfer that is still awaiting payment can be cancelled.');
            }
            if (empty($request['invoice_id'])) {
                throw new DomainException('This transfer has no pending voucher to cancel.');
            }
            if ((float)($request['paid_amount'] ?? 0) > 0) {
                throw new DomainException('This voucher already has a payment. Reconcile or refund it before cancelling the transfer request.');
            }
            if (!in_array((string)($request['invoice_status'] ?? ''), ['unpaid', 'overdue'], true)) {
                throw new DomainException('This transfer voucher is no longer eligible for cancellation.');
            }

            $invoiceId = (int)$request['invoice_id'];
            $cancelInvoice = $this->conn->prepare("
                UPDATE fee_invoices
                SET status = 'cancelled'
                WHERE id = ? AND institution_id = ?
                  AND status IN ('unpaid', 'overdue') AND paid_amount = 0
            ");
            $cancelInvoice->bind_param('ii', $invoiceId, $this->institutionId);
            if (!$cancelInvoice->execute() || $cancelInvoice->affected_rows !== 1) {
                throw new RuntimeException('The transfer voucher changed before it could be cancelled. Refresh and try again.');
            }
            $cancelInvoice->close();

            $automated = $userId <= 0;
            $cancelRemarks = ($automated ? 'Transfer request cancelled automatically. Reason: ' : 'Transfer request cancelled by staff. Reason: ') . $reason;
            $completedByUserId = $automated ? null : $userId;
            $cancelRequest = $this->conn->prepare("
                UPDATE student_transfer_requests
                SET status = 'cancelled', completed_by_user_id = ?, completed_at = NOW(),
                    remarks = CONCAT_WS('\n', NULLIF(remarks, ''), ?)
                WHERE id = ? AND institution_id = ? AND status = 'pending_payment'
            ");
            $cancelRequest->bind_param('isii', $completedByUserId, $cancelRemarks, $requestId, $this->institutionId);
            if (!$cancelRequest->execute() || $cancelRequest->affected_rows !== 1) {
                throw new RuntimeException('The transfer request changed before it could be cancelled. Refresh and try again.');
            }
            $cancelRequest->close();

            $effectiveDate = $this->currentDatabaseDate();
            $admissionStatus = (string)($request['admission_status'] ?? 'active');
            $oldRoll = (string)($request['old_roll_number'] ?? '');
            $newRoll = (string)($request['new_roll_number'] ?? '');
            $oldShift = $request['old_shift'] ?? null;
            $newShift = $request['new_shift'] ?? null;
            $oldDept = isset($request['old_department_id']) ? (int)$request['old_department_id'] : null;
            $newDept = isset($request['new_department_id']) ? (int)$request['new_department_id'] : null;
            $oldTech = isset($request['old_technology_id']) ? (int)$request['old_technology_id'] : null;
            $newTech = isset($request['new_technology_id']) ? (int)$request['new_technology_id'] : null;

            $history = $this->conn->prepare("
                INSERT INTO student_admission_status_history (
                    institution_id, student_id, admission_id,
                    action_type, status_before, status_after,
                    effective_date, reason, remarks,
                    old_roll_number, new_roll_number, old_shift, new_shift,
                    old_department_id, new_department_id,
                    old_technology_id, new_technology_id, changed_by_user_id
                ) VALUES (?, ?, ?, 'cancel_transfer_request', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $studentId = (int)$request['student_id'];
            $admissionId = (int)$request['admission_id'];
            $history->bind_param(
                'iiisssssssssiiiii',
                $this->institutionId, $studentId, $admissionId,
                $admissionStatus, $admissionStatus, $effectiveDate, $reason, $cancelRemarks,
                $oldRoll, $newRoll, $oldShift, $newShift,
                $oldDept, $newDept, $oldTech, $newTech, $completedByUserId
            );
            if (!$history->execute()) {
                throw new RuntimeException('Unable to record the transfer cancellation history. ' . $history->error);
            }
            $history->close();

            $auditEvent = [
                'actor_email' => $userEmail,
                'action_code' => 'ADMISSION_TRANSFER_REQUEST_CANCELLED',
                'target_type' => 'student_transfer_request',
                'target_id' => (string)$requestId,
                'severity' => 'notice',
                'summary' => 'Pending admission transfer request cancelled.',
                'details' => "Cancelled unpaid {$request['transfer_type']} transfer request {$requestId}; voucher {$invoiceId} retained as cancelled.",
                'changes' => [
                    'request_status' => ['before' => 'pending_payment', 'after' => 'cancelled'],
                    'invoice_status' => ['before' => (string)$request['invoice_status'], 'after' => 'cancelled'],
                ],
                'metadata' => [
                    'admission_id' => $admissionId,
                    'student_id' => $studentId,
                    'invoice_id' => $invoiceId,
                    'reason' => $reason,
                    'automated' => $automated,
                ],
                'idempotency_key' => "admission-transfer-request-cancelled:{$requestId}",
            ];
            if ($automated) $auditEvent['system_identity'] = 'transfer-expiry-worker';
            else $auditEvent['actor_user_id'] = $userId;
            $this->recordTransferAudit($auditEvent);

            $this->conn->commit();
            return [
                'success' => true,
                'request_id' => $requestId,
                'invoice_id' => $invoiceId,
                'message' => 'Transfer request cancelled. The voucher and audit history were preserved, and the destination roll is available again.',
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'CANCELLATION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Transfer Technology within the same intake
     */
    public function transferTechnology(int $admissionId, array $data, int $userId): array {
        $userEmail = $this->resolveUserEmail($userId, $data['user_email'] ?? '');
        $newTechId = (int)($data['new_technology_id'] ?? 0);
        if ($newTechId <= 0) {
            return ['success' => false, 'error' => 'INVALID_TECHNOLOGY', 'message' => 'Please select a valid target technology.'];
        }

        // A transfer becomes effective only when its voucher is fully paid. This
        // request date is informational until completion and is never user supplied.
        $effectiveDate = $this->currentDatabaseDate();
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Technology Transfer';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';
        $newRollNumber = !empty($data['new_roll_number']) ? trim($data['new_roll_number']) : '';

        // Verify target technology exists and get its department
        $techStmt = $this->conn->prepare("
            SELECT t.id, t.name, t.code, t.dept_id, d.name AS dept_name
            FROM technologies t
            JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL
            WHERE t.id = ? AND d.institution_id = ?
            LIMIT 1
        ");
        $techStmt->bind_param("ii", $newTechId, $this->institutionId);
        $techStmt->execute();
        $targetTech = $techStmt->get_result()->fetch_assoc();
        $techStmt->close();

        if (!$targetTech) {
            return ['success' => false, 'error' => 'TECH_NOT_FOUND', 'message' => 'Target technology does not exist.'];
        }

        $newDeptId = (int)$targetTech['dept_id'];

        $this->conn->begin_transaction();
        try {
            // Get current admission with exclusive row lock for race safety
            $admStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ? FOR UPDATE");
            $admStmt->bind_param("ii", $admissionId, $this->institutionId);
            $admStmt->execute();
            $currentAdm = $admStmt->get_result()->fetch_assoc();
            $admStmt->close();

            if (!$currentAdm) {
                $this->conn->rollback();
                return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
            }

            if (($currentAdm['status'] ?? '') !== 'active') {
                $this->conn->rollback();
                return ['success' => false, 'error' => 'INVALID_STATE', 'message' => 'Only an active admission can be transferred.'];
            }

            $studentId = (int)$currentAdm['student_id'];
            $oldTechId = (int)$currentAdm['technology_id'];
            $oldDeptId = (int)$currentAdm['department_id'];
            $oldRollNumber = $currentAdm['roll_number'];

            // Guard against same-technology no-op transfer (evaluated on locked row)
            if ($newTechId === $oldTechId) {
                $this->conn->rollback();
                return [
                    'success' => false,
                    'error' => 'SAME_TECHNOLOGY',
                    'message' => 'The student is already enrolled in the selected technology.'
                ];
            }

            // Authoritative fee calculation. Technology transfer fee is set from Finance settings.
            $instStmt = $this->conn->prepare("SELECT lifecycle_technology_transfer_fee FROM institutions WHERE id = ?");
            $configuredFee = 3000.0;
            if ($instStmt) {
                $instStmt->bind_param("i", $this->institutionId);
                $instStmt->execute();
                $instRow = $instStmt->get_result()->fetch_assoc();
                $instStmt->close();
                $configuredFee = isset($instRow['lifecycle_technology_transfer_fee']) ? floatval($instRow['lifecycle_technology_transfer_fee']) : 3000.0;
            }
            $configuredFee = $this->getTransferTemplateAmount('technology', $configuredFee);

            $feeToCharge = $configuredFee;

            // If new roll number is not explicitly supplied, generate one using RollNumberService if policy dictates
            if ($newRollNumber === '') {
                $rollService = new RollNumberService($this->conn, $this->institutionId);
                $genResult = $rollService->generateRollNumber([
                    'session_id' => $currentAdm['academic_session_id'],
                    'technology_id' => $newTechId,
                    'shift' => $currentAdm['shift'],
                    'admission_type' => $currentAdm['admission_type'],
                    'class_name' => $currentAdm['class_name'],
                    'section' => $currentAdm['section']
                ]);
                if (!empty($genResult['roll_no'])) {
                    $newRollNumber = $genResult['roll_no'];
                } else {
                    $this->conn->rollback();
                    return [
                        'success' => false,
                        'error' => 'ROLL_GENERATION_FAILED',
                        'message' => $genResult['message'] ?? 'Unable to generate roll number for the selected technology. Please check roll number settings.'
                    ];
                }
            }

            if ($newRollNumber === $oldRollNumber) {
                $this->conn->rollback();
                return [
                    'success' => false,
                    'error' => 'ROLL_GENERATION_UNCHANGED',
                    'message' => 'Roll number settings generated the existing roll number. Please enter a new roll number or update the roll number pattern for technology transfers.'
                ];
            }

            // Check if new roll conflicts with someone else
            if ($newRollNumber !== $oldRollNumber) {
                if ($this->isRollCollision($newRollNumber, $studentId, (int)$currentAdm['academic_session_id'], $admissionId)) {
                    $this->conn->rollback();
                    return ['success' => false, 'error' => 'ROLL_COLLISION', 'message' => "Roll number '$newRollNumber' is already assigned."];
                }
            }

            $pending = $this->getAnyPendingTransferForAdmission($admissionId, true);
            if ($pending) {
                $this->conn->rollback();
                $pendingType = (string)($pending['transfer_type'] ?? '');
                return [
                    'success' => false,
                    'error' => $pendingType === 'technology' ? 'PENDING_TECHNOLOGY_TRANSFER' : 'PENDING_TRANSFER',
                    'message' => 'A transfer is already pending payment for this admission.',
                    'pending_transfer' => $pending,
                    'voucher_created' => !empty($pending['invoice_id']),
                    'voucher_print_url' => $pending['voucher_print_url'] ?? null,
                    'invoice_id' => $pending['invoice_id'] ?? null,
                    'consumer_number' => $pending['consumer_number'] ?? null,
                ];
            }

            $feeOverrideService = new AdmissionTransferFeeOverrideService($this->conn, $this->institutionId);
            $feeResolution = $feeOverrideService->resolveFee($admissionId, 'technology', $userId, $data, $configuredFee);
            if (empty($feeResolution['success'])) {
                $this->conn->rollback();
                return $feeResolution;
            }
            $feeToCharge = (float)$feeResolution['fee'];
            $feeOverrideApplied = !empty($feeResolution['overridden']);

            $packageChanges = $this->resolveTechnologyPackageChanges($currentAdm, $newTechId, $newDeptId);
            $packageDifference = round(array_sum(array_map(
                static fn(array $change): float => (float)($change['difference'] ?? 0),
                $packageChanges
            )), 2);
            $packageUpgradeCharge = max(0.0, $packageDifference);
            $totalVoucherAmount = round($feeToCharge + $packageUpgradeCharge, 2);
            $packageSnapshot = $packageChanges
                ? json_encode($packageChanges, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                : null;
            if ($packageChanges && $packageSnapshot === false) {
                throw new RuntimeException('Unable to preserve the fee-package transfer snapshot.');
            }

            if ($remarks === '') {
                $remarks = "Requested technology transfer. Payment voucher must be collected before applying transfer.";
                if ($newRollNumber !== $oldRollNumber) {
                    $remarks .= " Requested roll change from {$oldRollNumber} to {$newRollNumber}.";
                }
            }

            $voucherData = null;
            if ($totalVoucherAmount > 0) {
                require_once __DIR__ . '/FeeInvoiceService.php';
                $invoiceService = new FeeInvoiceService($this->conn, $this->institutionId, (int)$currentAdm['academic_session_id']);
                $voucherTitle = $packageUpgradeCharge > 0
                    ? 'Technology Transfer & Package Upgrade'
                    : 'Technology Transfer Fee';
                $invRes = $invoiceService->createLifecycleTransferInvoice(
                    $studentId,
                    (int)$currentAdm['academic_session_id'],
                    $voucherTitle,
                    $totalVoucherAmount,
                    $userId,
                    $userEmail,
                    true,
                    !empty($data['due_date']) ? (string)$data['due_date'] : null
                );
                if (($invRes['status'] ?? '') !== 'success') {
                    throw new Exception("Failed to create transfer fee voucher: " . ($invRes['message'] ?? 'Unknown error'));
                }
                $voucherData = $invRes;
                if ($packageUpgradeCharge > 0 && $packageChanges) {
                    $this->attachPackageDifferenceToTransferInvoice((int)$invRes['invoice_id'], $packageChanges[0], $feeToCharge);
                }
            }

            $invoiceId = $voucherData !== null ? (int)$voucherData['invoice_id'] : null;
            $requestStmt = $this->conn->prepare("
                INSERT INTO student_transfer_requests (
                    institution_id, student_id, admission_id, invoice_id, transfer_type,
                    old_department_id, new_department_id, old_technology_id, new_technology_id,
                    fee_package_change_snapshot, package_difference_amount,
                    old_roll_number, new_roll_number,
                    effective_date, reason, remarks, status, requested_by_user_id
                ) VALUES (?, ?, ?, ?, 'technology', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_payment', ?)
            ");
            if (!$requestStmt) {
                throw new Exception("Failed to prepare technology transfer request: " . $this->conn->error);
            }
            $requestStmt->bind_param(
                "iiiiiiiisdsssssi",
                $this->institutionId,
                $studentId,
                $admissionId,
                $invoiceId,
                $oldDeptId,
                $newDeptId,
                $oldTechId,
                $newTechId,
                $packageSnapshot,
                $packageDifference,
                $oldRollNumber,
                $newRollNumber,
                $effectiveDate,
                $reason,
                $remarks,
                $userId
            );
            if (!$requestStmt->execute()) {
                throw new Exception("Failed to create technology transfer request: " . $requestStmt->error);
            }
            $requestId = (int)$requestStmt->insert_id;
            $requestStmt->close();

            $histStmt = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `old_roll_number`, `new_roll_number`,
                    `old_department_id`, `new_department_id`,
                    `old_technology_id`, `new_technology_id`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'transfer_technology_request', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $curStatus = $currentAdm['status'];
            $histStmt->bind_param(
                "iiisssssssiiiii",
                $this->institutionId, $studentId, $admissionId,
                $curStatus, $curStatus,
                $effectiveDate, $reason, $remarks,
                $oldRollNumber, $newRollNumber,
                $oldDeptId, $newDeptId,
                $oldTechId, $newTechId,
                $userId
            );
            if (!$histStmt->execute()) {
                throw new Exception("Failed to record technology transfer request history: " . $histStmt->error);
            }
            $histStmt->close();

            $this->recordTransferAudit([
                'actor_user_id' => $userId,
                'actor_email' => $userEmail,
                'action_code' => 'ADMISSION_TECHNOLOGY_TRANSFER_REQUESTED',
                'target_type' => 'student_transfer_request',
                'target_id' => (string)$requestId,
                'severity' => 'notice',
                'summary' => 'Admission technology transfer requested.',
                'details' => "Created technology transfer request {$requestId} for admission {$admissionId}.",
                'changes' => [
                    'department_id' => ['before' => $oldDeptId, 'after' => $newDeptId],
                    'technology_id' => ['before' => $oldTechId, 'after' => $newTechId],
                    'roll_number' => ['before' => $oldRollNumber, 'after' => $newRollNumber],
                    'transfer_fee' => ['before' => $configuredFee, 'after' => $feeToCharge, 'otp_authorized' => $feeOverrideApplied],
                    'fee_packages' => $packageChanges,
                ],
                'metadata' => [
                    'admission_id' => $admissionId,
                    'student_id' => $studentId,
                    'invoice_id' => $invoiceId,
                    'administrative_fee' => $feeToCharge,
                    'package_difference_amount' => $packageDifference,
                    'voucher_total' => $totalVoucherAmount,
                    'reason' => $reason,
                ],
                'idempotency_key' => "admission-technology-transfer-requested:{$requestId}",
            ]);

            if ($totalVoucherAmount <= 0) {
                $this->completeTechnologyTransferRequest($requestId, $userId, $userEmail);
            }

            $this->conn->commit();
            if ($feeOverrideApplied) $feeOverrideService->consume();
            $isPending = $totalVoucherAmount > 0;
            $res = [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'new_technology_id' => $newTechId,
                'new_roll_number' => $newRollNumber,
                'voucher_created' => ($voucherData !== null),
                'transfer_pending' => $isPending,
                'request_id' => $requestId,
                'administrative_fee' => $feeToCharge,
                'package_difference_amount' => $packageDifference,
                'voucher_total' => $totalVoucherAmount,
                'message' => $isPending
                    ? 'Technology transfer request recorded. Collect the generated voucher before the technology is applied.'
                    : 'Technology transfer completed successfully.'
            ];
            if ($voucherData !== null) {
                $res['voucher_token'] = $voucherData['token'];
                $res['voucher_print_url'] = $voucherData['print_url'];
                $res['invoice_id'] = $voucherData['invoice_id'];
                $res['consumer_number'] = $voucherData['consumer_number'];
            }
            return $res;
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Transfer Shift (Morning <-> Evening)
     */
    public function transferShift(int $admissionId, array $data, int $userId): array {
        $userEmail = $this->resolveUserEmail($userId, $data['user_email'] ?? '');
        $newShift = trim($data['new_shift'] ?? '');
        if (!in_array(strtolower($newShift), ['morning', 'evening', 'weekend'])) {
            return ['success' => false, 'error' => 'INVALID_SHIFT', 'message' => 'Invalid shift specified.'];
        }

        // A transfer becomes effective only when its voucher is fully paid. This
        // request date is informational until completion and is never user supplied.
        $effectiveDate = $this->currentDatabaseDate();
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Shift Transfer';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';
        $newRollNumber = !empty($data['new_roll_number']) ? trim($data['new_roll_number']) : '';

        $this->conn->begin_transaction();
        try {
            // Get current admission with exclusive row lock for race safety
            $admStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ? FOR UPDATE");
            $admStmt->bind_param("ii", $admissionId, $this->institutionId);
            $admStmt->execute();
            $currentAdm = $admStmt->get_result()->fetch_assoc();
            $admStmt->close();

            if (!$currentAdm) {
                $this->conn->rollback();
                return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
            }

            if (($currentAdm['status'] ?? '') !== 'active') {
                $this->conn->rollback();
                return ['success' => false, 'error' => 'INVALID_STATE', 'message' => 'Only an active admission can be transferred.'];
            }

            $studentId = (int)$currentAdm['student_id'];
            $oldShift = $currentAdm['shift'];
            $oldRollNumber = $currentAdm['roll_number'];

            // Guard against same-shift no-op transfer (evaluated on locked row)
            if ($this->normalizeShiftName($newShift) === $this->normalizeShiftName((string)$oldShift)) {
                $this->conn->rollback();
                return [
                    'success' => false,
                    'error' => 'SAME_SHIFT',
                    'message' => 'The student is already enrolled in the ' . ucfirst($this->normalizeShiftName((string)$oldShift)) . ' shift.'
                ];
            }

            $pending = $this->getAnyPendingTransferForAdmission($admissionId, true);
            if ($pending) {
                $this->conn->rollback();
                $pendingType = (string)($pending['transfer_type'] ?? '');
                return [
                    'success' => false,
                    'error' => $pendingType === 'shift' ? 'PENDING_SHIFT_TRANSFER' : 'PENDING_TRANSFER',
                    'message' => 'A transfer is already pending payment for this admission.',
                    'pending_transfer' => $pending,
                    'voucher_created' => !empty($pending['invoice_id']),
                    'voucher_print_url' => $pending['voucher_print_url'] ?? null,
                    'invoice_id' => $pending['invoice_id'] ?? null,
                    'consumer_number' => $pending['consumer_number'] ?? null,
                ];
            }

            // Authoritative fee calculation and override permission verification
            $instStmt = $this->conn->prepare("SELECT lifecycle_shift_transfer_fee FROM institutions WHERE id = ?");
            $configuredFee = 3000.0;
            if ($instStmt) {
                $instStmt->bind_param("i", $this->institutionId);
                $instStmt->execute();
                $instRow = $instStmt->get_result()->fetch_assoc();
                $instStmt->close();
                $configuredFee = isset($instRow['lifecycle_shift_transfer_fee']) ? floatval($instRow['lifecycle_shift_transfer_fee']) : 3000.0;
            }
            $configuredFee = $this->getTransferTemplateAmount('shift', $configuredFee);

            $feeToCharge = $configuredFee;

            if ($newRollNumber === '') {
                $newRollNumber = $oldRollNumber;
            }
            if ($remarks === '') {
                $remarks = "Requested shift transfer from {$oldShift} to {$newShift}. Payment voucher must be collected before applying transfer.";
                if ($newRollNumber !== $oldRollNumber) {
                    $remarks .= " Requested roll change from {$oldRollNumber} to {$newRollNumber}.";
                }
            }

            if ($newRollNumber !== $oldRollNumber) {
                if ($this->isRollCollision($newRollNumber, $studentId, (int)$currentAdm['academic_session_id'], $admissionId)) {
                    $this->conn->rollback();
                    return ['success' => false, 'error' => 'ROLL_COLLISION', 'message' => "Roll number '$newRollNumber' is already assigned."];
                }
            }

            $feeOverrideService = new AdmissionTransferFeeOverrideService($this->conn, $this->institutionId);
            $feeResolution = $feeOverrideService->resolveFee($admissionId, 'shift', $userId, $data, $configuredFee);
            if (empty($feeResolution['success'])) {
                $this->conn->rollback();
                return $feeResolution;
            }
            $feeToCharge = (float)$feeResolution['fee'];
            $feeOverrideApplied = !empty($feeResolution['overridden']);

            $voucherData = null;
            if ($feeToCharge > 0) {
                require_once __DIR__ . '/FeeInvoiceService.php';
                $invoiceService = new FeeInvoiceService($this->conn, $this->institutionId, (int)$currentAdm['academic_session_id']);
                $invRes = $invoiceService->createLifecycleTransferInvoice(
                    $studentId,
                    (int)$currentAdm['academic_session_id'],
                    'Shift Transfer Fee',
                    $feeToCharge,
                    $userId,
                    $userEmail,
                    true,
                    !empty($data['due_date']) ? (string)$data['due_date'] : null
                );
                if (($invRes['status'] ?? '') !== 'success') {
                    throw new Exception("Failed to create transfer fee voucher: " . ($invRes['message'] ?? 'Unknown error'));
                }
                $voucherData = $invRes;
            }

            $invoiceId = $voucherData !== null ? (int)$voucherData['invoice_id'] : null;
            $requestStmt = $this->conn->prepare("
                INSERT INTO student_transfer_requests (
                    institution_id, student_id, admission_id, invoice_id, transfer_type,
                    old_shift, new_shift, old_roll_number, new_roll_number,
                    effective_date, reason, remarks, status, requested_by_user_id
                ) VALUES (?, ?, ?, ?, 'shift', ?, ?, ?, ?, ?, ?, ?, 'pending_payment', ?)
            ");
            if (!$requestStmt) {
                throw new Exception("Failed to prepare shift transfer request: " . $this->conn->error);
            }
            $requestStmt->bind_param(
                "iiiisssssssi",
                $this->institutionId,
                $studentId,
                $admissionId,
                $invoiceId,
                $oldShift,
                $newShift,
                $oldRollNumber,
                $newRollNumber,
                $effectiveDate,
                $reason,
                $remarks,
                $userId
            );
            if (!$requestStmt->execute()) {
                throw new Exception("Failed to create shift transfer request: " . $requestStmt->error);
            }
            $requestId = (int)$requestStmt->insert_id;
            $requestStmt->close();

            $histStmt = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `old_roll_number`, `new_roll_number`,
                    `old_shift`, `new_shift`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'transfer_shift_request', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $curStatus = $currentAdm['status'];
            $histStmt->bind_param(
                "iiisssssssssi",
                $this->institutionId, $studentId, $admissionId,
                $curStatus, $curStatus,
                $effectiveDate, $reason, $remarks,
                $oldRollNumber, $newRollNumber,
                $oldShift, $newShift,
                $userId
            );
            if (!$histStmt->execute()) {
                throw new Exception("Failed to record shift transfer request history: " . $histStmt->error);
            }
            $histStmt->close();

            $this->recordTransferAudit([
                'actor_user_id' => $userId,
                'actor_email' => $userEmail,
                'action_code' => 'ADMISSION_SHIFT_TRANSFER_REQUESTED',
                'target_type' => 'student_transfer_request',
                'target_id' => (string)$requestId,
                'severity' => 'notice',
                'summary' => 'Admission shift transfer requested.',
                'details' => "Created shift transfer request {$requestId} for admission {$admissionId}.",
                'changes' => [
                    'shift' => ['before' => $oldShift, 'after' => $newShift],
                    'roll_number' => ['before' => $oldRollNumber, 'after' => $newRollNumber],
                    'transfer_fee' => ['before' => $configuredFee, 'after' => $feeToCharge, 'otp_authorized' => $feeOverrideApplied],
                ],
                'metadata' => ['admission_id' => $admissionId, 'student_id' => $studentId, 'invoice_id' => $invoiceId, 'fee' => $feeToCharge, 'reason' => $reason],
                'idempotency_key' => "admission-shift-transfer-requested:{$requestId}",
            ]);

            if ($feeToCharge <= 0) {
                $this->completeShiftTransferRequest($requestId, $userId, $userEmail);
            }

            $this->conn->commit();
            if ($feeOverrideApplied) $feeOverrideService->consume();
            $isPending = $feeToCharge > 0;
            $res = [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'new_shift' => $newShift,
                'new_roll_number' => $newRollNumber,
                'voucher_created' => ($voucherData !== null),
                'transfer_pending' => $isPending,
                'request_id' => $requestId,
                'message' => $isPending
                    ? 'Shift transfer request recorded. Collect the generated voucher before the shift is applied.'
                    : 'Shift transfer completed successfully.'
            ];
            if ($voucherData !== null) {
                $res['voucher_token'] = $voucherData['token'];
                $res['voucher_print_url'] = $voucherData['print_url'];
                $res['invoice_id'] = $voucherData['invoice_id'];
                $res['consumer_number'] = $voucherData['consumer_number'];
            }
            return $res;
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Direct 2nd Year -> Regular Conversion
     * Creates new regular admission record while archiving direct entry admission
     */
    public function directToRegular(int $admissionId, array $data, int $userId): array {
        $effectiveDate = !empty($data['effective_date']) ? trim($data['effective_date']) : date('Y-m-d');
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Conversion from Direct 2nd Year to Regular';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';
        $newRollNumber = !empty($data['new_roll_number']) ? trim($data['new_roll_number']) : '';
        $newClassName = !empty($data['class_name']) ? trim($data['class_name']) : '';

        $admStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ?");
        $admStmt->bind_param("ii", $admissionId, $this->institutionId);
        $admStmt->execute();
        $oldAdm = $admStmt->get_result()->fetch_assoc();
        $admStmt->close();

        if (!$oldAdm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        $classResolution = (new AcademicClassService($this->conn, $this->institutionId))->resolveForWrite($newClassName);
        if (!$classResolution['valid']) {
            return ['success' => false, 'error' => 'INVALID_CLASS', 'message' => $classResolution['message']];
        }
        $newClassName = $classResolution['class_name'];

        $studentId = (int)$oldAdm['student_id'];
        $oldRollNumber = $oldAdm['roll_number'];

        $this->conn->begin_transaction();
        try {
            $lockAdmission = $this->conn->prepare("
                SELECT sa.*
                FROM student_admissions sa
                WHERE sa.id = ? AND sa.institution_id = ?
                  AND sa.status = 'active'
                  AND sa.admission_type = 'direct_2nd_year'
                  AND NOT EXISTS (
                      SELECT 1
                      FROM student_admissions newer
                      WHERE newer.institution_id = sa.institution_id
                        AND newer.student_id = sa.student_id
                        AND newer.id > sa.id
                  )
                FOR UPDATE
            ");
            if (!$lockAdmission) {
                throw new Exception('Failed to prepare the Direct-to-Regular admission lock.');
            }
            $lockAdmission->bind_param('ii', $admissionId, $this->institutionId);
            $lockAdmission->execute();
            $lockedAdmission = $lockAdmission->get_result()->fetch_assoc() ?: null;
            $lockAdmission->close();
            if (!$lockedAdmission) {
                throw new DomainException('Only the current active Direct 2nd Year admission can be converted to Regular.');
            }
            $oldAdm = $lockedAdmission;
            $studentId = (int)$oldAdm['student_id'];
            $oldRollNumber = (string)$oldAdm['roll_number'];

            if ($newRollNumber === '') {
                $rollService = new RollNumberService($this->conn, $this->institutionId);
                $genResult = $rollService->generateRollNumber([
                    'session_id' => $oldAdm['academic_session_id'],
                    'technology_id' => $oldAdm['technology_id'],
                    'shift' => $oldAdm['shift'],
                    'admission_type' => 'regular',
                    'class_name' => $newClassName,
                    'section' => $oldAdm['section']
                ]);
                if (empty($genResult['success']) || empty($genResult['roll_no'])) {
                    throw new DomainException($genResult['message'] ?? 'Unable to generate the Regular admission roll number.');
                }
                $newRollNumber = (string)$genResult['roll_no'];
            }

            if ($newRollNumber !== $oldRollNumber
                && $this->isRollCollision($newRollNumber, $studentId, (int)$oldAdm['academic_session_id'], $admissionId)) {
                $this->conn->rollback();
                return ['success' => false, 'error' => 'ROLL_COLLISION', 'message' => "Roll number '$newRollNumber' is already assigned."];
            }

            // 1. Mark old admission as 'transferred'
            $closeOld = $this->conn->prepare("
                UPDATE student_admissions 
                SET status = 'transferred', remarks = CONCAT(COALESCE(remarks, ''), '\nConverted to Regular on ', ?), updated_by_user_id = ?
                WHERE id = ? AND institution_id = ?
            ");
            $closeOld->bind_param("siii", $effectiveDate, $userId, $admissionId, $this->institutionId);
            if (!$closeOld->execute()) {
                throw new Exception("Failed to close old admission: " . $closeOld->error);
            }
            $closeOld->close();

            // 2. Insert new student_admissions row
            $legacyImportKey = "sa_inst_{$this->institutionId}_std_{$studentId}_regconv_" . time() . '_' . bin2hex(random_bytes(4));
            $newAdmStmt = $this->conn->prepare("
                INSERT INTO `student_admissions` (
                    `institution_id`, `student_id`, `roll_number`, `admission_form_no`,
                    `academic_session_id`, `department_id`, `technology_id`, `academic_class_id`,
                    `class_name`, `section`, `admission_type`, `shift`, `status`,
                    `admission_date`, `previous_admission_id`, `legacy_import_key`, `remarks`, `created_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'regular', ?, 'active', ?, ?, ?, ?, ?)
            ");

            $prevAdmId = $admissionId;
            $newShift = $oldAdm['shift'];
            $newRemarks = 'Direct 2nd Year converted to Regular: ' . $reason;
            $formNo = $oldAdm['admission_form_no'];
            $sessionId = $oldAdm['academic_session_id'];
            $deptId = $oldAdm['department_id'];
            $techId = $oldAdm['technology_id'];
            $section = $oldAdm['section'];
            $academicClassId = $classResolution['academic_class_id'];

            $newAdmStmt->bind_param(
                "iissiiiissssissi",
                $this->institutionId, $studentId, $newRollNumber, $formNo,
                $sessionId, $deptId, $techId, $academicClassId,
                $newClassName, $section, $newShift,
                $effectiveDate, $prevAdmId, $legacyImportKey, $newRemarks, $userId
            );
            if (!$newAdmStmt->execute()) {
                throw new Exception("Failed to create new regular admission: " . $newAdmStmt->error);
            }
            $newAdmissionId = $newAdmStmt->insert_id;
            $newAdmStmt->close();

            // 3. Update student profile
            $updStu = $this->conn->prepare("
                UPDATE students 
                SET roll_no = ?, admission_type = 'regular', class_name = ?
                WHERE id = ? AND institution_id = ?
            ");
            $updStu->bind_param("ssii", $newRollNumber, $newClassName, $studentId, $this->institutionId);
            if (!$updStu->execute()) {
                throw new Exception("Failed to update student profile: " . $updStu->error);
            }
            $updStu->close();

            // 4. Status history for old admission
            $histOld = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `old_admission_type`, `new_admission_type`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'direct_to_regular', 'active', 'transferred', ?, ?, ?, 'direct_2nd_year', 'regular', ?)
            ");
            $histOld->bind_param(
                "iiisssi",
                $this->institutionId, $studentId, $admissionId,
                $effectiveDate, $reason, $remarks,
                $userId
            );
            if (!$histOld->execute()) {
                throw new Exception("Failed to record old admission conversion history: " . $histOld->error);
            }
            $histOld->close();

            // 5. Status history for new admission
            $histNew = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `new_roll_number`, `new_admission_type`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'direct_to_regular', 'transferred', 'active', ?, ?, ?, ?, 'regular', ?)
            ");
            $histNew->bind_param(
                "iiissssi",
                $this->institutionId, $studentId, $newAdmissionId,
                $effectiveDate, $reason, $remarks,
                $newRollNumber, $userId
            );
            if (!$histNew->execute()) {
                throw new Exception("Failed to record new admission conversion history: " . $histNew->error);
            }
            $histNew->close();

            // 6. Roll history
            $rollHist = $this->conn->prepare("
                INSERT INTO `student_admission_roll_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `old_roll_number`, `new_roll_number`, `change_type`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, 'program transfer', ?, ?, ?, ?)
            ");
            $rollHist->bind_param(
                "iiisssssi",
                $this->institutionId, $studentId, $newAdmissionId,
                $oldRollNumber, $newRollNumber,
                $effectiveDate, $reason, $remarks,
                $userId
            );
            if (!$rollHist->execute()) {
                throw new Exception("Failed to record conversion roll history: " . $rollHist->error);
            }
            $rollHist->close();

            $this->recordTransferAudit([
                'actor_user_id' => $userId,
                'action_code' => 'ADMISSION_DIRECT_TO_REGULAR_COMPLETED',
                'target_type' => 'student_admission',
                'target_id' => (string)$newAdmissionId,
                'severity' => 'notice',
                'summary' => 'Direct admission converted to regular.',
                'details' => "Converted admission {$admissionId} to regular admission {$newAdmissionId}.",
                'changes' => [
                    'admission_type' => ['before' => $oldAdm['admission_type'], 'after' => 'regular'],
                    'class_name' => ['before' => $oldAdm['class_name'], 'after' => $newClassName],
                    'roll_number' => ['before' => $oldRollNumber, 'after' => $newRollNumber],
                ],
                'metadata' => ['previous_admission_id' => $admissionId, 'student_id' => $studentId, 'reason' => $reason],
                'idempotency_key' => "admission-direct-to-regular:{$newAdmissionId}",
            ]);

            $this->conn->commit();
            return [
                'success' => true,
                'old_admission_id' => $admissionId,
                'new_admission_id' => $newAdmissionId,
                'student_id' => $studentId,
                'new_roll_number' => $newRollNumber,
                'message' => 'Direct to Regular conversion completed successfully.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Change / Correct Roll Number for an admission
     */
    public function changeRollNumber(int $admissionId, string $newRoll, string $reason, string $changeType = 'roll correction', int $userId = 0): array {
        $newRoll = trim($newRoll);
        if ($newRoll === '') {
            return ['success' => false, 'error' => 'INVALID_ROLL', 'message' => 'Roll number cannot be empty.'];
        }

        $admStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ?");
        $admStmt->bind_param("ii", $admissionId, $this->institutionId);
        $admStmt->execute();
        $adm = $admStmt->get_result()->fetch_assoc();
        $admStmt->close();

        if (!$adm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        $studentId = (int)$adm['student_id'];
        $oldRoll = $adm['roll_number'];

        $this->conn->begin_transaction();
        try {
            $admissionLock = $this->conn->prepare("
                SELECT sa.*
                FROM student_admissions sa
                WHERE sa.id = ? AND sa.institution_id = ?
                  AND sa.status IN ('active', 'pending_payment', 'pending_confirmation', 'frozen')
                  AND NOT EXISTS (
                      SELECT 1
                      FROM student_admissions newer
                      WHERE newer.institution_id = sa.institution_id
                        AND newer.student_id = sa.student_id
                        AND newer.id > sa.id
                  )
                FOR UPDATE
            ");
            if (!$admissionLock) {
                throw new Exception('Failed to prepare the current admission lock.');
            }
            $admissionLock->bind_param('ii', $admissionId, $this->institutionId);
            $admissionLock->execute();
            $lockedAdmission = $admissionLock->get_result()->fetch_assoc() ?: null;
            $admissionLock->close();
            if (!$lockedAdmission) {
                throw new DomainException('Roll numbers can only be changed on the current open admission.');
            }
            $adm = $lockedAdmission;
            $studentId = (int)$adm['student_id'];
            $oldRoll = (string)$adm['roll_number'];
            if ($oldRoll === $newRoll) {
                $this->conn->commit();
                return ['success' => true, 'message' => 'Roll number unchanged.'];
            }
            if ($this->isRollCollision($newRoll, $studentId, (int)$adm['academic_session_id'], $admissionId)) {
                $this->conn->rollback();
                return ['success' => false, 'error' => 'ROLL_COLLISION', 'message' => "Roll number '$newRoll' is already assigned."];
            }

            $studentStmt = $this->conn->prepare("
                SELECT s.name, s.username, s.roll_no, s.session_id, s.technology_id, s.class_name, s.section,
                       u.id AS account_user_id, u.username AS account_username
                FROM students s
                LEFT JOIN users u
                  ON u.institution_id = s.institution_id
                 AND u.role = 'student'
                 AND (u.username = s.username OR ((s.username IS NULL OR s.username = '') AND u.username = s.roll_no))
                WHERE s.id = ? AND s.institution_id = ?
                LIMIT 1
                FOR UPDATE
            ");
            if (!$studentStmt) {
                throw new Exception('Failed to prepare the student account lookup.');
            }
            $studentStmt->bind_param('ii', $studentId, $this->institutionId);
            $studentStmt->execute();
            $student = $studentStmt->get_result()->fetch_assoc();
            $studentStmt->close();
            if (!$student) {
                throw new Exception('Student record not found for the roll-number change.');
            }

            $oldUsername = trim((string)($student['account_username'] ?? $student['username'] ?? ''));
            $newUsername = $oldUsername;
            $accountUserId = (int)($student['account_user_id'] ?? 0);
            if ($accountUserId > 0) {
                $credentialService = new StudentCredentialService($this->conn, $this->institutionId);
                $newUsername = $credentialService->generateUsername($newRoll, (string)$student['name'], null, [
                    'exclude_user_id' => $accountUserId,
                    'session_id' => (int)$adm['academic_session_id'],
                    'technology_id' => (int)($adm['technology_id'] ?? $student['technology_id'] ?? 0),
                    'class_name' => (string)($adm['class_name'] ?? $student['class_name'] ?? ''),
                    'section' => (string)($adm['section'] ?? $student['section'] ?? ''),
                ]);
                if ($newUsername !== $oldUsername) {
                    $updUser = $this->conn->prepare("UPDATE users SET username = ? WHERE id = ? AND institution_id = ? AND role = 'student'");
                    if (!$updUser) {
                        throw new Exception('Failed to prepare the student username update.');
                    }
                    $updUser->bind_param('sii', $newUsername, $accountUserId, $this->institutionId);
                    if (!$updUser->execute() || $updUser->affected_rows !== 1) {
                        $error = $updUser->error;
                        $updUser->close();
                        throw new Exception('Failed to update the student username' . ($error !== '' ? ': ' . $error : '.'));
                    }
                    $updUser->close();
                }
            }

            // Update admission
            $updAdm = $this->conn->prepare("UPDATE student_admissions SET roll_number = ?, updated_by_user_id = ? WHERE id = ? AND institution_id = ?");
            $updAdm->bind_param("siii", $newRoll, $userId, $admissionId, $this->institutionId);
            if (!$updAdm->execute()) {
                throw new Exception("Failed to update admission roll number: " . $updAdm->error);
            }
            $updAdm->close();

            // Update student
            $updStu = $this->conn->prepare("UPDATE students SET roll_no = ?, username = ? WHERE id = ? AND institution_id = ?");
            $updStu->bind_param("ssii", $newRoll, $newUsername, $studentId, $this->institutionId);
            if (!$updStu->execute()) {
                throw new Exception("Failed to update student roll number: " . $updStu->error);
            }
            $updStu->close();

            $today = date('Y-m-d');

            // Record roll history
            $rollHist = $this->conn->prepare("
                INSERT INTO `student_admission_roll_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `old_roll_number`, `new_roll_number`, `change_type`,
                    `effective_date`, `reason`, `changed_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $rollHist->bind_param(
                "iiisssssi",
                $this->institutionId, $studentId, $admissionId,
                $oldRoll, $newRoll, $changeType,
                $today, $reason, $userId
            );
            if (!$rollHist->execute()) {
                throw new Exception("Failed to record roll history: " . $rollHist->error);
            }
            $rollHistoryId = (int)$rollHist->insert_id;
            $rollHist->close();

            // Record status history
            $statHist = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`,
                    `old_roll_number`, `new_roll_number`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'roll_change', ?, ?, ?, ?, ?, ?, ?)
            ");
            $curStatus = $adm['status'];
            $statHist->bind_param(
                "iiissssssi",
                $this->institutionId, $studentId, $admissionId,
                $curStatus, $curStatus,
                $today, $reason,
                $oldRoll, $newRoll,
                $userId
            );
            if (!$statHist->execute()) {
                throw new Exception("Failed to record roll change history: " . $statHist->error);
            }
            $statHist->close();

            $sequenceReconciliation = (new RollNumberService($this->conn, $this->institutionId, $userId))
                ->reconcileSequenceAfterRollCorrection([
                    'session_id' => (int)$adm['academic_session_id'],
                    'technology_id' => (int)($adm['technology_id'] ?? 0),
                    'class_name' => (string)($adm['class_name'] ?? ''),
                    'section' => (string)($adm['section'] ?? ''),
                    'shift' => (string)($adm['shift'] ?? 'Morning'),
                    'admission_type' => (string)($adm['admission_type'] ?? 'regular'),
                ], $oldRoll);
            if (empty($sequenceReconciliation['success'])) {
                throw new Exception($sequenceReconciliation['message'] ?? 'Failed to reconcile the roll-number sequence.');
            }

            $this->recordTransferAudit([
                'actor_user_id' => $userId,
                'action_code' => 'ADMISSION_ROLL_NUMBER_CHANGED',
                'target_type' => 'student_admission',
                'target_id' => (string)$admissionId,
                'severity' => 'notice',
                'summary' => 'Admission roll number changed.',
                'details' => "Changed the roll number for admission {$admissionId}.",
                'changes' => [
                    'roll_number' => ['before' => $oldRoll, 'after' => $newRoll],
                    'username' => ['before' => $oldUsername, 'after' => $newUsername],
                ],
                'metadata' => [
                    'student_id' => $studentId,
                    'change_type' => $changeType,
                    'reason' => $reason,
                    'sequence_reconciliation' => $sequenceReconciliation,
                ],
                'idempotency_key' => "admission-roll-history:{$rollHistoryId}",
            ]);

            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'old_roll' => $oldRoll,
                'new_roll' => $newRoll,
                'old_username' => $oldUsername,
                'new_username' => $newUsername,
                'message' => $accountUserId > 0
                    ? 'Roll number and student username updated and archived in roll history.'
                    : 'Roll number updated and archived in roll history.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }
}
