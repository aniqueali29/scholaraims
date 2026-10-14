<?php
declare(strict_types=1);

require_once __DIR__ . '/audit_helpers.php';
require_once dirname(__DIR__) . '/tools/StreamingDbfReader.php';

/** Reconciles explicit 10% FoxPro admission remarks into real contract policies. */
final class FoxProPercentageDiscountReconciliationService
{
    public function __construct(
        private mysqli $conn,
        private int $institutionId,
        private string $admissionSource,
        private string $feeSource
    ) {}

    public function preview(): array
    {
        $targets = $this->readTargets();
        $feeRows = $this->readFeeRows();
        $sessionIds = $this->sessionIds();
        $correct = [];
        $repairs = [];
        $blockers = [];

        foreach ($targets as $recordNo => $source) {
            $sessionId = $sessionIds[$source['term']] ?? 0;
            if ($sessionId <= 0) {
                $blockers[] = $source + ['record_no' => $recordNo, 'reason' => 'Session is missing.'];
                continue;
            }
            $student = $this->loadStudent($sessionId, $recordNo);
            if (!$student || $this->normal($student['roll_no']) !== $this->normal($source['roll_no'])) {
                $blockers[] = $source + ['record_no' => $recordNo, 'reason' => 'Unique linked student/roll match is missing.'];
                continue;
            }
            $result = $source['term'] === '2025-2026'
                ? $this->build2025($student, $source, $feeRows, $recordNo)
                : $this->build2026($student, $source, $recordNo);
            if (isset($result['blocker'])) $blockers[] = $result['blocker'];
            elseif (isset($result['repair'])) $repairs[] = $result['repair'];
            else $correct[] = $result['correct'];
        }

        usort($repairs, static fn(array $a, array $b): int => strnatcasecmp($a['roll_no'], $b['roll_no']));
        usort($correct, static fn(array $a, array $b): int => strnatcasecmp($a['roll_no'], $b['roll_no']));
        $fingerprint = array_map(static fn(array $r): array => [
            $r['student_id'], $r['session_id'], $r['source_record_no'], $r['academic_year_no'],
            $r['admission_assignment_id'], $r['tuition_assignment_id'], $r['policy']['name'],
            $r['admission_gross'], $r['tuition_gross'], $r['discount'], $r['tuition_net'],
            array_map(static fn(array $i): array => [$i['invoice_id'], $i['total'], $i['discount'], $i['paid']], $r['invoices']),
        ], $repairs);

        return [
            'institution_id' => $this->institutionId,
            'source_sha256' => hash_file('sha256', $this->admissionSource),
            'fee_source_sha256' => hash_file('sha256', $this->feeSource),
            'target_count' => count($targets),
            'session_counts' => array_count_values(array_column($targets, 'term')),
            'already_correct_count' => count($correct),
            'repair_count' => count($repairs),
            'blocker_count' => count($blockers),
            'discount_to_record' => round(array_sum(array_column($repairs, 'discount')), 2),
            'preview_hash' => hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) ?: '[]'),
            'already_correct' => $correct,
            'repairs' => $repairs,
            'blockers' => $blockers,
        ];
    }

    public function apply(string $expectedHash, int $expectedCount, string $actor): array
    {
        $cashBefore = $this->capturedCash();
        $this->conn->begin_transaction();
        try {
            $preview = $this->preview();
            if ($preview['blocker_count'] !== 0 || $preview['repair_count'] !== $expectedCount
                || !hash_equals((string)$preview['preview_hash'], trim($expectedHash))) {
                throw new DomainException('Preview changed or contains blockers. Nothing was written.');
            }
            foreach ($preview['repairs'] as $repair) $this->applyRepair($repair);
            if (!logAdminAction(
                $this->conn,
                $this->institutionId,
                $actor,
                'FOXPRO_PERCENTAGE_DISCOUNT_RECONCILIATION',
                json_encode([
                    'targets_verified' => $preview['target_count'],
                    'already_correct' => $preview['already_correct_count'],
                    'contracts_repaired' => $preview['repair_count'],
                    'preview_hash' => $preview['preview_hash'],
                    'source_sha256' => $preview['source_sha256'],
                    'fee_source_sha256' => $preview['fee_source_sha256'],
                    'payments_changed' => 0,
                ], JSON_UNESCAPED_SLASHES)
            )) throw new RuntimeException('The audit event could not be recorded.');
            $cashAfter = $this->capturedCash();
            if (abs($cashAfter - $cashBefore) > 0.009) throw new RuntimeException('Captured cash changed.');
            $this->conn->commit();
            return ['status' => 'success', 'captured_cash_before' => $cashBefore, 'captured_cash_after' => $cashAfter] + $preview;
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function build2025(array $student, array $source, array $feeRows, int $recordNo): array
    {
        $year = str_contains(strtolower($source['remark']), 'second year') ? 2 : 1;
        $catalogueKey = $year === 2 ? '2025-II' : '2025';
        $fee = $feeRows[$catalogueKey] ?? null;
        if (!$fee) return ['blocker' => $this->identity($student, $source, $recordNo) + ['reason' => 'The 2025 FoxPro fee structure is missing.']];
        $assignments = $this->assignments((int)$student['student_id'], (int)$student['session_id'], $year);
        $tuition = array_values(array_filter($assignments, static fn(array $a): bool => $a['financial_purpose'] === 'tuition'));
        $admission = array_values(array_filter($assignments, static fn(array $a): bool => $a['financial_purpose'] === 'admission'));
        if (count($tuition) !== 1 || ($year === 1 && count($admission) !== 1) || ($year === 2 && count($admission) !== 0)) {
            return ['blocker' => $this->identity($student, $source, $recordNo) + ['reason' => 'Expected 2025 admission/tuition assignment shape is missing.']];
        }

        $admissionGross = $year === 1 ? round((float)$fee['SUB_TOTAL1'], 2) : 0.0;
        $totalGross = round((float)($year === 1 ? $fee['FIR_FEE'] : $fee['SEC_FEE']), 2);
        $tuitionGross = round($totalGross - $admissionGross, 2);
        $discount = round($totalGross * 0.10, 2);
        $tuitionNet = round($tuitionGross - $discount, 2);
        $policy = $this->policyDefinition((int)$tuition[0]['fee_plan_id'], (int)$student['session_id'], $year, 'Open House Scholarship', (string)$source['term']);
        $invoices = $year === 1
            ? $this->expected2025Invoices($student, $admission[0], $tuition[0], $admissionGross, $tuitionGross, $discount)
            : [];
        if (isset($invoices['blocker'])) return ['blocker' => $this->identity($student, $source, $recordNo) + ['reason' => $invoices['blocker']]];

        $repair = $this->identity($student, $source, $recordNo) + [
            'academic_year_no' => $year,
            'admission_assignment_id' => $year === 1 ? (int)$admission[0]['id'] : 0,
            'tuition_assignment_id' => (int)$tuition[0]['id'],
            'policy' => $policy,
            'admission_gross' => $admissionGross,
            'tuition_gross' => $tuitionGross,
            'discount' => $discount,
            'tuition_net' => $tuitionNet,
            'billing_mode' => (string)$tuition[0]['billing_mode'],
            'source_remark' => $source['remark'],
            'invoices' => $invoices,
        ];
        return $this->isCorrect($repair, $admission[0] ?? null, $tuition[0])
            ? ['correct' => $this->identity($student, $source, $recordNo)]
            : ['repair' => $repair];
    }

    private function build2026(array $student, array $source, int $recordNo): array
    {
        $assignments = $this->assignments((int)$student['student_id'], (int)$student['session_id'], 1);
        $tuition = array_values(array_filter($assignments, static fn(array $a): bool => $a['financial_purpose'] === 'tuition'));
        $admission = array_values(array_filter($assignments, static fn(array $a): bool => $a['financial_purpose'] === 'admission'));
        if (count($tuition) !== 1 || count($admission) !== 1) {
            return ['blocker' => $this->identity($student, $source, $recordNo) + ['reason' => 'Expected 2026 admission/tuition assignment shape is missing.']];
        }
        $admissionGross = round((float)$admission[0]['plan_total'], 2);
        $tuitionGross = round((float)$tuition[0]['plan_total'], 2);
        $discount = round($tuitionGross * 0.10, 2);
        $tuitionNet = round($tuitionGross - $discount, 2);
        $policy = $this->policyDefinition((int)$tuition[0]['fee_plan_id'], (int)$student['session_id'], 1, 'Lump-sum Payment', (string)$source['term']);
        $invoices = $this->expected2026Invoices($student, $admission[0], $tuition[0], $admissionGross, $tuitionGross, $discount);
        if (isset($invoices['blocker'])) return ['blocker' => $this->identity($student, $source, $recordNo) + ['reason' => $invoices['blocker']]];
        $repair = $this->identity($student, $source, $recordNo) + [
            'academic_year_no' => 1,
            'admission_assignment_id' => (int)$admission[0]['id'],
            'tuition_assignment_id' => (int)$tuition[0]['id'],
            'policy' => $policy,
            'admission_gross' => $admissionGross,
            'tuition_gross' => $tuitionGross,
            'discount' => $discount,
            'tuition_net' => $tuitionNet,
            'billing_mode' => 'one_time',
            'source_remark' => $source['remark'],
            'invoices' => $invoices,
        ];
        return $this->isCorrect($repair, $admission[0], $tuition[0])
            ? ['correct' => $this->identity($student, $source, $recordNo)]
            : ['repair' => $repair];
    }

    private function expected2025Invoices(array $student, array $admission, array $tuition, float $admissionGross, float $tuitionGross, float $discount): array
    {
        $invoices = $this->linkedInvoices((int)$student['student_id'], (int)$student['session_id'], [(int)$admission['id'], (int)$tuition['id']]);
        if (!$invoices) return ['blocker' => 'No linked 2025 package invoice exists.'];
        $expectedNet = round($admissionGross + $tuitionGross - $discount, 2);
        if (abs(array_sum(array_column($invoices, 'total_amount')) - $expectedNet) > 0.009
            || abs(array_sum(array_column($invoices, 'paid_amount')) - $expectedNet) > 0.009) {
            return ['blocker' => 'The 2025 package invoices do not reconcile to the source discounted contract.'];
        }
        $admissionRemaining = $admissionGross;
        $tuitionNetRemaining = round($tuitionGross - $discount, 2);
        $discountRemaining = $discount;
        $result = [];
        foreach ($invoices as $invoice) {
            $net = round((float)$invoice['total_amount'], 2);
            $items = [];
            $admissionNet = min($admissionRemaining, $net);
            if ($admissionNet > 0.009) {
                $items[] = $this->itemFromAssignment($admission, $admissionNet, 0.0, $admissionNet, 'ADMISSION-LEGACY');
                $admissionRemaining = round($admissionRemaining - $admissionNet, 2);
                $net = round($net - $admissionNet, 2);
            }
            if ($net > 0.009) {
                $itemDiscount = $discountRemaining;
                $items[] = $this->itemFromAssignment($tuition, $net + $itemDiscount, $itemDiscount, $net, 'TUITION-LEGACY');
                $tuitionNetRemaining = round($tuitionNetRemaining - $net, 2);
                $discountRemaining = 0.0;
            }
            $result[] = [
                'invoice_id' => (int)$invoice['id'], 'total' => (float)$invoice['total_amount'],
                'discount' => round(array_sum(array_column($items, 'discount_amount')), 2),
                'paid' => (float)$invoice['paid_amount'], 'items' => $items,
            ];
        }
        if (abs($admissionRemaining) > 0.009 || abs($tuitionNetRemaining) > 0.009 || abs($discountRemaining) > 0.009) {
            return ['blocker' => 'The 2025 package allocation could not be reconstructed exactly.'];
        }
        return $result;
    }

    private function expected2026Invoices(array $student, array $admission, array $tuition, float $admissionGross, float $tuitionGross, float $discount): array
    {
        $invoices = $this->linkedInvoices((int)$student['student_id'], (int)$student['session_id'], [(int)$admission['id'], (int)$tuition['id']]);
        if (count($invoices) !== 1) return ['blocker' => 'Expected one linked 2026 package invoice.'];
        $invoice = $invoices[0];
        $net = round($admissionGross + $tuitionGross - $discount, 2);
        if (abs((float)$invoice['total_amount'] - $net) > 0.009 || abs((float)$invoice['paid_amount'] - $net) > 0.009) {
            return ['blocker' => 'The 2026 invoice does not reconcile to the source discounted contract.'];
        }
        return [[
            'invoice_id' => (int)$invoice['id'], 'total' => $net, 'discount' => $discount,
            'paid' => (float)$invoice['paid_amount'],
            'items' => [
                $this->itemFromAssignment($admission, $admissionGross, 0.0, $admissionGross, 'ADMISSION-LEGACY'),
                $this->itemFromAssignment($tuition, $tuitionGross, $discount, $tuitionGross - $discount, 'TUITION-LEGACY'),
            ],
        ]];
    }

    private function isCorrect(array $repair, ?array $admission, array $tuition): bool
    {
        if ($admission && (abs((float)$admission['contract_gross_amount'] - $repair['admission_gross']) > 0.009
            || abs((float)$admission['contract_net_amount'] - $repair['admission_gross']) > 0.009)) return false;
        if (abs((float)$tuition['contract_gross_amount'] - $repair['tuition_gross']) > 0.009
            || abs((float)$tuition['contract_discount_amount'] - $repair['discount']) > 0.009
            || abs((float)$tuition['contract_net_amount'] - $repair['tuition_net']) > 0.009
            || empty($tuition['discount_policy_id'])) return false;
        $snapshot = json_decode((string)($tuition['discount_policy_snapshot'] ?? ''), true);
        if (!is_array($snapshot) || ($snapshot['discount_type'] ?? '') !== 'percent'
            || abs((float)($snapshot['discount_value'] ?? 0) - 10.0) > 0.009
            || (string)($snapshot['name'] ?? '') !== (string)$repair['policy']['name']) return false;
        foreach ($repair['invoices'] as $expected) {
            $actual = $this->invoiceState((int)$expected['invoice_id']);
            if (!$actual || abs((float)$actual['discount_amount'] - $expected['discount']) > 0.009) return false;
            if (!$this->sameItems($actual['items'], $expected['items'])) return false;
        }
        return true;
    }

    private function applyRepair(array $repair): void
    {
        $policyId = $this->ensurePolicy($repair['policy']);
        $snapshot = json_encode($repair['policy'] + [
            'id' => $policyId,
            'source' => 'legacy_foxpro_remark',
            'source_record_no' => $repair['source_record_no'],
            'source_remark' => $repair['source_remark'],
        ], JSON_UNESCAPED_SLASHES);
        if ($snapshot === false) throw new RuntimeException('Could not encode the discount snapshot.');

        if ((int)$repair['admission_assignment_id'] > 0) {
            $stmt = $this->conn->prepare('UPDATE student_fee_plan_assignments SET contract_gross_amount=?, contract_discount_amount=0, contract_net_amount=?, updated_at=NOW() WHERE institution_id=? AND id=?');
            $stmt->bind_param('ddii', $repair['admission_gross'], $repair['admission_gross'], $this->institutionId, $repair['admission_assignment_id']);
            $stmt->execute(); $stmt->close();
        }
        $stmt = $this->conn->prepare("UPDATE student_fee_plan_assignments SET billing_mode=?, discount_policy_id=?, discount_policy_snapshot=?, contract_gross_amount=?, contract_discount_amount=?, contract_net_amount=?, promise_due_date=NULL, next_installment_no=CASE WHEN ?='one_time' THEN NULL ELSE next_installment_no END, next_due_date=CASE WHEN ?='one_time' THEN NULL ELSE next_due_date END, updated_at=NOW() WHERE institution_id=? AND id=?");
        $stmt->bind_param('sisdddssii', $repair['billing_mode'], $policyId, $snapshot, $repair['tuition_gross'], $repair['discount'], $repair['tuition_net'], $repair['billing_mode'], $repair['billing_mode'], $this->institutionId, $repair['tuition_assignment_id']);
        $stmt->execute(); $stmt->close();

        foreach ($repair['invoices'] as $invoice) {
            $state = $this->invoiceState((int)$invoice['invoice_id'], true);
            if (!$state || abs((float)$state['total_amount'] - $invoice['total']) > 0.009 || abs((float)$state['paid_amount'] - $invoice['paid']) > 0.009) {
                throw new RuntimeException("Invoice {$invoice['invoice_id']} changed before repair.");
            }
            $allowedAssignments = array_values(array_filter([(int)$repair['admission_assignment_id'], (int)$repair['tuition_assignment_id']]));
            foreach ($state['items'] as $item) {
                if (!in_array((int)$item['fee_assignment_id'], $allowedAssignments, true)) {
                    throw new RuntimeException("Invoice {$invoice['invoice_id']} contains an unrelated fee line.");
                }
            }
            $reason = $repair['policy']['reason'];
            $stmt = $this->conn->prepare('UPDATE fee_invoices SET discount_amount=?, discount_reason=?, updated_at=NOW() WHERE institution_id=? AND id=?');
            $stmt->bind_param('dsii', $invoice['discount'], $reason, $this->institutionId, $invoice['invoice_id']);
            $stmt->execute(); $stmt->close();
            $stmt = $this->conn->prepare('DELETE FROM fee_invoice_items WHERE institution_id=? AND invoice_id=?');
            $stmt->bind_param('ii', $this->institutionId, $invoice['invoice_id']); $stmt->execute(); $stmt->close();
            $insert = $this->conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_plan_item_id,fee_assignment_id,fee_head_code,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order) VALUES (?,?,?,?,?,?,?, ?,?,?,?)");
            foreach ($invoice['items'] as $sort => $item) {
                $order = $sort + 1;
                $insert->bind_param('iiiisssdddi', $this->institutionId, $invoice['invoice_id'], $item['fee_plan_item_id'], $item['fee_assignment_id'], $item['fee_head_code'], $item['fee_head_title'], $item['category_type'], $item['amount'], $item['discount_amount'], $item['paid_amount'], $order);
                $insert->execute();
            }
            $insert->close();
            $verified = $this->invoiceState((int)$invoice['invoice_id']);
            $itemNet = round(array_sum(array_map(static fn(array $item): float => (float)$item['amount'] - (float)$item['discount_amount'], $verified['items'] ?? [])), 2);
            $itemPaid = round(array_sum(array_map(static fn(array $item): float => (float)$item['paid_amount'], $verified['items'] ?? [])), 2);
            if (!$verified || abs($itemNet - (float)$invoice['total']) > 0.009 || abs($itemPaid - (float)$invoice['paid']) > 0.009) {
                throw new RuntimeException("Invoice {$invoice['invoice_id']} failed its post-write ledger check.");
            }
        }
    }

    private function assignments(int $studentId, int $sessionId, int $year): array
    {
        $stmt = $this->conn->prepare("SELECT a.*,fp.name plan_name,fp.total_amount plan_total,(SELECT pi.id FROM fee_plan_items pi WHERE pi.plan_id=a.fee_plan_id AND (pi.academic_year_no IS NULL OR pi.academic_year_no=a.academic_year_no) ORDER BY pi.id LIMIT 1) item_id FROM student_fee_plan_assignments a JOIN fee_plans fp ON fp.id=a.fee_plan_id AND fp.institution_id=a.institution_id WHERE a.institution_id=? AND a.student_id=? AND a.session_id=? AND a.academic_year_no=? AND a.status='active'");
        $stmt->bind_param('iiii', $this->institutionId, $studentId, $sessionId, $year); $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close(); return $rows;
    }

    private function linkedInvoices(int $studentId, int $sessionId, array $assignmentIds): array
    {
        $ids = array_map('intval', $assignmentIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT DISTINCT i.id,i.total_amount,i.discount_amount,i.paid_amount,i.status,i.due_date FROM fee_invoices i JOIN fee_invoice_items fii ON fii.invoice_id=i.id AND fii.institution_id=i.institution_id WHERE i.institution_id=? AND i.student_id=? AND i.session_id=? AND i.status NOT IN ('cancelled','exempted') AND fii.fee_assignment_id IN ($placeholders) ORDER BY i.due_date,i.id";
        $stmt = $this->conn->prepare($sql); $params = [$this->institutionId, $studentId, $sessionId, ...$ids]; $types = str_repeat('i', count($params));
        $stmt->bind_param($types, ...$params); $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        foreach ($rows as $row) {
            if (abs($this->capturedForInvoice((int)$row['id']) - (float)$row['paid_amount']) > 0.009) return [];
        }
        return $rows;
    }

    private function invoiceState(int $invoiceId, bool $lock = false): ?array
    {
        $stmt = $this->conn->prepare('SELECT id,total_amount,discount_amount,paid_amount,status FROM fee_invoices WHERE institution_id=? AND id=?' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->bind_param('ii', $this->institutionId, $invoiceId); $stmt->execute(); $row = $stmt->get_result()->fetch_assoc() ?: null; $stmt->close();
        if (!$row) return null;
        $stmt = $this->conn->prepare('SELECT fee_plan_item_id,fee_assignment_id,fee_head_code,fee_head_title,category_type,amount,discount_amount,paid_amount FROM fee_invoice_items WHERE institution_id=? AND invoice_id=? ORDER BY sort_order,id');
        $stmt->bind_param('ii', $this->institutionId, $invoiceId); $stmt->execute(); $row['items'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close(); return $row;
    }

    private function sameItems(array $actual, array $expected): bool
    {
        if (count($actual) !== count($expected)) return false;
        foreach ($actual as $i => $item) {
            foreach (['fee_assignment_id','fee_plan_item_id'] as $field) if ((int)$item[$field] !== (int)$expected[$i][$field]) return false;
            foreach (['amount','discount_amount','paid_amount'] as $field) if (abs((float)$item[$field] - (float)$expected[$i][$field]) > 0.009) return false;
        }
        return true;
    }

    private function itemFromAssignment(array $assignment, float $amount, float $discount, float $paid, string $code): array
    {
        if ((int)$assignment['item_id'] <= 0) throw new RuntimeException('The assigned fee package has no usable fee item.');
        return [
            'fee_plan_item_id' => (int)$assignment['item_id'], 'fee_assignment_id' => (int)$assignment['id'],
            'fee_head_code' => $code, 'fee_head_title' => $assignment['plan_name'] . ' (legacy allocation)',
            'category_type' => $assignment['financial_purpose'] === 'admission' ? 'admission' : 'tuition_academic',
            'amount' => round($amount, 2), 'discount_amount' => round($discount, 2), 'paid_amount' => round($paid, 2),
        ];
    }

    private function policyDefinition(int $planId, int $sessionId, int $year, string $kind, string $session): array
    {
        $name = $kind === 'Lump-sum Payment' && $year === 1
            ? "$kind 10% ($session)"
            : "$kind 10% ($session, Year $year)";
        return [
            'fee_plan_id' => $planId, 'session_id' => $sessionId, 'academic_year_no' => $year,
            'name' => $name, 'discount_type' => 'percent',
            'discount_value' => 10.0, 'discount_scope' => 'package',
            'payment_condition' => $kind === 'Lump-sum Payment' ? 'lump_sum' : 'none',
            'reason' => "$kind 10% verified from FoxPro admission remarks.",
        ];
    }

    private function ensurePolicy(array $policy): int
    {
        $stmt = $this->conn->prepare('SELECT id,discount_type,discount_value,discount_scope,payment_condition,academic_year_no,session_id FROM fee_concession_policies WHERE institution_id=? AND fee_plan_id=? AND name=?');
        $stmt->bind_param('iis', $this->institutionId, $policy['fee_plan_id'], $policy['name']); $stmt->execute(); $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if ($row) {
            if ($row['discount_type'] !== 'percent' || abs((float)$row['discount_value'] - 10.0) > 0.009 || (int)$row['session_id'] !== (int)$policy['session_id'] || (int)$row['academic_year_no'] !== (int)$policy['academic_year_no']) throw new RuntimeException('Existing discount policy conflicts with the required source policy.');
            return (int)$row['id'];
        }
        $stmt = $this->conn->prepare("INSERT INTO fee_concession_policies (institution_id,fee_plan_id,name,discount_type,discount_value,discount_scope,payment_condition,academic_year_no,session_id,reason,is_active) VALUES (?,?,?,'percent',10.00,?,?,?,?,?,1)");
        $stmt->bind_param('iisssiis', $this->institutionId, $policy['fee_plan_id'], $policy['name'], $policy['discount_scope'], $policy['payment_condition'], $policy['academic_year_no'], $policy['session_id'], $policy['reason']);
        $stmt->execute(); $id = (int)$this->conn->insert_id; $stmt->close(); return $id;
    }

    private function loadStudent(int $sessionId, int $recordNo): ?array
    {
        $stmt = $this->conn->prepare("SELECT s.id student_id,s.session_id,s.roll_no,s.name FROM student_admissions sa JOIN students s ON s.id=sa.student_id AND s.institution_id=sa.institution_id AND s.session_id=sa.academic_session_id WHERE sa.institution_id=? AND sa.academic_session_id=? AND sa.legacy_source='addmition.dbf' AND sa.legacy_record_no=?");
        $stmt->bind_param('iii', $this->institutionId, $sessionId, $recordNo); $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close(); return count($rows) === 1 ? $rows[0] : null;
    }

    private function readTargets(): array
    {
        $targets = []; $reader = new StreamingDbfReader($this->admissionSource);
        $reader->readRecords(function(array $row, int $no, bool $deleted) use (&$targets): void {
            if ($deleted) return;
            $term = preg_replace('/\s+/', '', trim((string)($row['TERM'] ?? '')));
            $remark = preg_replace('/\s+/', ' ', trim((string)($row['REM'] ?? '')));
            if (!in_array($term, ['2025-2026','2026-2027'], true) || !preg_match('/10\s*%/i', $remark) || !preg_match('/discount|scholarship|\boff\b/i', $remark)) return;
            $targets[$no] = [
                'term' => $term, 'roll_no' => trim((string)($row['OLD_ROLL_N'] ?? $row['ROLL_NO'] ?? '')),
                'student_name' => trim((string)($row['NAME'] ?? '')), 'remark' => $remark,
            ];
        }, true); $reader->close(); return $targets;
    }

    private function readFeeRows(): array
    {
        $rows = []; $reader = new StreamingDbfReader($this->feeSource);
        $reader->readRecords(function(array $row, int $no, bool $deleted) use (&$rows): void {
            if ($deleted) return; $year = trim((string)($row['YEAR_AD'] ?? ''));
            if (in_array($year, ['2025','2025-II'], true)) $rows[$year] = $row;
        }, true); $reader->close(); return $rows;
    }

    private function sessionIds(): array
    {
        $stmt = $this->conn->prepare("SELECT id,COALESCE(NULLIF(name,''),session_name) label FROM academic_sessions WHERE institution_id=? AND COALESCE(NULLIF(name,''),session_name) IN ('2025-2026','2026-2027')");
        $stmt->bind_param('i', $this->institutionId); $stmt->execute(); $map = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) $map[$row['label']] = (int)$row['id'];
        $stmt->close(); return $map;
    }

    private function capturedForInvoice(int $invoiceId): float
    {
        $stmt = $this->conn->prepare("SELECT COALESCE(SUM(amount),0) total FROM fee_payments WHERE institution_id=? AND invoice_id=? AND status='captured'");
        $stmt->bind_param('ii', $this->institutionId, $invoiceId); $stmt->execute(); $value = (float)($stmt->get_result()->fetch_assoc()['total'] ?? 0); $stmt->close(); return round($value, 2);
    }

    private function capturedCash(): float
    {
        $stmt = $this->conn->prepare("SELECT COALESCE(SUM(amount),0) total FROM fee_payments WHERE institution_id=? AND status='captured'");
        $stmt->bind_param('i', $this->institutionId); $stmt->execute(); $value = (float)($stmt->get_result()->fetch_assoc()['total'] ?? 0); $stmt->close(); return round($value, 2);
    }

    private function identity(array $student, array $source, int $recordNo): array
    {
        return ['student_id' => (int)$student['student_id'], 'session_id' => (int)$student['session_id'], 'roll_no' => (string)$student['roll_no'], 'student_name' => (string)$student['name'], 'source_record_no' => $recordNo, 'source_term' => $source['term']];
    }

    private function normal(string $value): string { return preg_replace('/[^A-Z0-9]/', '', strtoupper($value)); }
}
