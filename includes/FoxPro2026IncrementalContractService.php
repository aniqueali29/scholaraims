<?php
declare(strict_types=1);

require_once __DIR__ . '/audit_helpers.php';
require_once dirname(__DIR__) . '/tools/StreamingDbfReader.php';

/**
 * Repairs the 2026-2027 FoxPro "full annual invoice, partial payment" import
 * into the incremental contract model. Ambiguous ledgers are review-only.
 */
final class FoxPro2026IncrementalContractService {
    public function __construct(
        private mysqli $conn,
        private int $institutionId,
        private int $sessionId,
        private string $sourcePath
    ) {}

    public function preview(): array {
        $this->assertScope();
        $records = $this->readSourceRecords();
        $students = $this->loadStudents();
        $candidates = [];
        $reviews = [];
        foreach ($students as $student) {
            $result = $this->buildCandidate($student, $records[(int)$student['legacy_record_no']] ?? null);
            if (isset($result['candidate'])) $candidates[] = $result['candidate'];
            elseif (isset($result['review'])) $reviews[] = $result['review'];
        }
        usort($candidates, static fn(array $a, array $b): int => strnatcasecmp($a['roll_no'], $b['roll_no']));
        usort($reviews, static fn(array $a, array $b): int => strnatcasecmp($a['roll_no'], $b['roll_no']));
        $fingerprint = array_map(static fn(array $r): array => [
            $r['student_id'], $r['invoice_id'], $r['tuition_assignment_id'], $r['target_tuition_plan_id'],
            $r['mode'], $r['contract_net'], $r['issued_net'], $r['recurring_amount'],
            $r['installment_count'], $r['next_installment_no'], $r['first_due_date'], $r['next_due_date'],
        ], $candidates);
        return [
            'institution_id' => $this->institutionId,
            'session_id' => $this->sessionId,
            'source_sha256' => hash_file('sha256', $this->sourcePath),
            'candidate_count' => count($candidates),
            'installment_count' => count(array_filter($candidates, static fn(array $r): bool => $r['mode'] === 'installments')),
            'deferred_count' => count(array_filter($candidates, static fn(array $r): bool => $r['mode'] === 'deferred')),
            'review_count' => count($reviews),
            'issued_total_before' => round(array_sum(array_column($candidates, 'current_invoice_total')), 2),
            'issued_total_after' => round(array_sum(array_column($candidates, 'issued_net')), 2),
            'preserved_paid_total' => round(array_sum(array_column($candidates, 'paid_total')), 2),
            'unbilled_total' => round(array_sum(array_column($candidates, 'unbilled_net')), 2),
            'preview_hash' => hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)),
            'candidates' => $candidates,
            'manual_review' => $reviews,
        ];
    }

    public function apply(string $expectedHash, int $expectedCount, string $actor): array {
        $cashBefore = $this->capturedCashTotal();
        $this->conn->begin_transaction();
        try {
            $preview = $this->preview();
            if ($preview['candidate_count'] !== $expectedCount || !hash_equals($preview['preview_hash'], trim($expectedHash))) {
                throw new DomainException('Preview changed. Run a fresh dry-run; nothing was written.');
            }
            $lockInvoice = $this->conn->prepare("SELECT total_amount, paid_amount, discount_amount, status FROM fee_invoices WHERE institution_id=? AND id=? FOR UPDATE");
            $updateInvoice = $this->conn->prepare("UPDATE fee_invoices SET fee_plan_id=?, due_date=?, total_amount=?, discount_amount=?, status='paid', updated_at=NOW() WHERE institution_id=? AND id=?");
            $updateAssignment = $this->conn->prepare("UPDATE student_fee_plan_assignments SET fee_plan_id=?, billing_mode=?, installment_count=?, first_installment_amount=?, recurring_amount=?, interval_months=1, first_due_date=?, promise_due_date=?, arrangement_notes=?, contract_gross_amount=?, contract_discount_amount=?, contract_net_amount=?, next_installment_no=?, next_due_date=?, updated_at=NOW() WHERE institution_id=? AND id=? AND student_id=? AND status='active'");
            $updateAdmission = $this->conn->prepare("UPDATE student_fee_plan_assignments SET billing_mode='one_time', installment_count=NULL, first_installment_amount=?, recurring_amount=NULL, contract_gross_amount=?, contract_discount_amount=0, contract_net_amount=?, next_installment_no=NULL, next_due_date=NULL, updated_at=NOW() WHERE institution_id=? AND id=? AND student_id=? AND status='active'");
            $deleteItems = $this->conn->prepare('DELETE FROM fee_invoice_items WHERE institution_id=? AND invoice_id=?');
            $insertItem = $this->conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_plan_item_id,fee_assignment_id,fee_head_code,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order) VALUES (?,?,?,?,?,?,'tuition_academic',?,?,?,?)");
            if (!$lockInvoice || !$updateInvoice || !$updateAssignment || !$updateAdmission || !$deleteItems || !$insertItem) {
                throw new RuntimeException('Could not prepare reconciliation writes.');
            }
            foreach ($preview['candidates'] as $row) {
                $invoiceId = (int)$row['invoice_id'];
                $lockInvoice->bind_param('ii', $this->institutionId, $invoiceId);
                $lockInvoice->execute();
                $current = $lockInvoice->get_result()->fetch_assoc();
                if (!$current || abs((float)$current['total_amount'] - (float)$row['current_invoice_total']) > 0.009
                    || abs((float)$current['paid_amount'] - (float)$row['paid_total']) > 0.009
                    || (string)$current['status'] !== (string)$row['current_status']) {
                    throw new DomainException("Invoice {$invoiceId} changed after preview.");
                }

                $admissionAmount = (float)$row['admission_net'];
                $admissionAssignment = (int)$row['admission_assignment_id'];
                $studentId = (int)$row['student_id'];
                $updateAdmission->bind_param('dddiii', $admissionAmount, $admissionAmount, $admissionAmount, $this->institutionId, $admissionAssignment, $studentId);
                $updateAdmission->execute();

                $targetPlan = (int)$row['target_tuition_plan_id'];
                $mode = (string)$row['mode'];
                $count = (int)$row['installment_count'];
                $first = (float)$row['first_tuition_net'];
                $recurring = $row['recurring_amount'] === null ? null : (float)$row['recurring_amount'];
                $firstDue = (string)$row['first_due_date'];
                $promiseDue = $row['promise_due_date'];
                $notes = (string)$row['arrangement_notes'];
                $gross = (float)$row['tuition_gross'];
                $discount = (float)$row['tuition_discount'];
                $net = (float)$row['tuition_net'];
                $nextNo = (int)$row['next_installment_no'];
                $nextDue = $row['next_due_date'];
                $assignmentId = (int)$row['tuition_assignment_id'];
                $updateAssignment->bind_param('isiddsssdddisiii', $targetPlan, $mode, $count, $first, $recurring, $firstDue, $promiseDue, $notes, $gross, $discount, $net, $nextNo, $nextDue, $this->institutionId, $assignmentId, $studentId);
                $updateAssignment->execute();

                $invoiceDiscount = (float)$row['invoice_discount'];
                $invoiceDue = (string)$row['first_due_date'];
                $issuedNet = (float)$row['issued_net'];
                $updateInvoice->bind_param('isddii', $targetPlan, $invoiceDue, $issuedNet, $invoiceDiscount, $this->institutionId, $invoiceId);
                $updateInvoice->execute();

                $deleteItems->bind_param('ii', $this->institutionId, $invoiceId);
                $deleteItems->execute();
                foreach ($row['items'] as $sort => $item) {
                    $planItem = (int)$item['fee_plan_item_id'];
                    $assignment = (int)$item['fee_assignment_id'];
                    $code = (string)$item['fee_head_code'];
                    $title = (string)$item['fee_head_title'];
                    $amount = (float)$item['amount'];
                    $itemDiscount = (float)$item['discount_amount'];
                    $paid = (float)$item['paid_amount'];
                    $order = $sort + 1;
                    $insertItem->bind_param('iiiissdddi', $this->institutionId, $invoiceId, $planItem, $assignment, $code, $title, $amount, $itemDiscount, $paid, $order);
                    $insertItem->execute();
                }
            }
            if (!logAdminAction($this->conn, $this->institutionId, $actor, 'FOXPRO_2026_INCREMENTAL_CONTRACT_RECONCILIATION',
                "Reconciled {$preview['candidate_count']} 2026-2027 incremental contracts; preview {$preview['preview_hash']}; source {$preview['source_sha256']}")) {
                throw new RuntimeException('Audit event could not be recorded.');
            }
            $cashAfter = $this->capturedCashTotal();
            if (abs($cashAfter - $cashBefore) > 0.009) throw new RuntimeException('Captured cash changed; transaction rolled back.');
            $this->conn->commit();
            return ['status' => 'success', 'captured_cash_before' => $cashBefore, 'captured_cash_after' => $cashAfter] + $preview;
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function buildCandidate(array $student, ?array $source): array {
        $identity = ['student_id' => (int)$student['student_id'], 'roll_no' => (string)$student['roll_no'], 'student_name' => (string)$student['student_name']];
        $review = static fn(string $reason): array => ['review' => $identity + ['reason' => $reason]];
        if (!$source) return $review('Linked FoxPro record is missing.');
        if ($this->normal((string)($source['NAME'] ?? '')) !== $this->normal((string)$student['student_name'])) return $review('FoxPro identity does not match.');
        if (count($student['admission_assignments']) !== 1 || count($student['tuition_assignments']) !== 1) return $review('Expected one active admission and one active tuition assignment.');
        if (count($student['invoices']) !== 1) return $review('Expected one active imported package invoice.');
        $invoice = $student['invoices'][0];
        if (count($invoice['items']) !== 2) return $review('Imported package invoice must have exactly two reconciled lines.');
        $itemNet = round(array_sum(array_map(static fn(array $item): float => (float)$item['amount'] - (float)$item['discount_amount'], $invoice['items'])), 2);
        $itemPaid = round(array_sum(array_map(static fn(array $item): float => (float)$item['paid_amount'], $invoice['items'])), 2);
        if (abs($itemNet - (float)$invoice['total_amount']) > 0.009 || abs($itemPaid - (float)$invoice['paid_amount']) > 0.009) return $review('Invoice lines do not reconcile with the header.');
        if (abs((float)$invoice['captured_total'] - (float)$invoice['paid_amount']) > 0.009) return $review('Captured payments do not reconcile with the invoice header.');

        $sourceSlots = $this->paidSlots($source);
        if (!$sourceSlots) return $review('FoxPro has no paid installment evidence.');
        $sourcePaid = round(array_sum(array_column($sourceSlots, 'amount')), 2);
        if ($sourcePaid > (float)$invoice['paid_amount'] + 0.009) {
            return $review('FoxPro now contains additional paid installment slots; import them with the controlled delta-payment workflow before advancing this arrangement.');
        }
        if (abs($sourcePaid - (float)$invoice['paid_amount']) > 0.009) return $review('FoxPro paid slots do not match captured ScholarAIMS payments.');
        $matchedPaymentIds = [];
        foreach ($sourceSlots as $slot => $sourceSlot) {
            $matches = array_values(array_filter($invoice['payments'], static fn(array $payment): bool =>
                preg_match('/^ADM-P-' . preg_quote((string)$student['legacy_record_no'], '/') . '-INS' . $slot . '(?:-|$)/i', (string)$payment['transaction_ref']) === 1
            ));
            if (count($matches) !== 1 || (string)$matches[0]['status'] !== 'captured'
                || abs((float)$matches[0]['amount'] - (float)$sourceSlot['amount']) > 0.009) {
                return $review("FoxPro installment {$slot} does not have one exact captured payment match.");
            }
            $matchedPaymentIds[(int)$matches[0]['id']] = true;
        }
        if (count($matchedPaymentIds) !== count($invoice['payments'])) return $review('The invoice has captured payments not represented by FoxPro paid slots.');
        $admission = $student['admission_assignments'][0];
        $tuition = $student['tuition_assignments'][0];
        $targetPlan = $this->resolveTuitionPlan((int)$student['technology_id'], $tuition);
        if (!$targetPlan) return $review('A unique session/technology tuition plan could not be resolved.');
        $admissionNet = round((float)$admission['plan_total'], 2);
        $firstPaid = round((float)reset($sourceSlots)['amount'], 2);
        $firstTuition = round($firstPaid - $admissionNet, 2);
        if ($firstTuition <= 0) return $review('First payment does not cover admission plus a tuition component.');

        $concession = trim((string)($source['CONCESSION'] ?? ''));
        $remark = preg_replace('/\s+/', ' ', trim((string)($source['REM'] ?? '')));
        $hasRemarkDiscount = preg_match('/10\s*%/i', $remark) === 1
            && preg_match('/discount|scholarship|\boff\b/i', $remark) === 1
            && preg_match('/tuition/i', $remark) === 1;
        $hasConcession = ($concession !== '' && strcasecmp($concession, 'none') !== 0) || $hasRemarkDiscount;
        $contractGross = round($admissionNet + (float)$targetPlan['total_amount'], 2);
        $sourceContract = round((float)($source['AMOUNTA1'] ?? 0), 2);
        $contractNet = $hasRemarkDiscount
            ? round($contractGross - ((float)$targetPlan['total_amount'] * 0.10), 2)
            : ($hasConcession ? $sourceContract : $contractGross);
        if ($contractNet < $sourcePaid - 0.009 || $contractNet > $contractGross + 0.009) return $review('FoxPro contract/concession amount is outside the session fee structure.');
        $tuitionGross = round((float)$targetPlan['total_amount'], 2);
        $tuitionNet = round($contractNet - $admissionNet, 2);
        $tuitionDiscount = round($tuitionGross - $tuitionNet, 2);

        $laterAmounts = array_values(array_map(static fn(array $s): float => (float)$s['amount'], array_slice($sourceSlots, 1, null, true)));
        $recurring = null;
        if ($laterAmounts && count(array_unique(array_map(static fn(float $v): string => number_format($v, 2, '.', ''), $laterAmounts))) === 1) $recurring = $laterAmounts[0];
        elseif (!$hasConcession && in_array(number_format($firstTuition, 2, '.', ''), ['5000.00', '6000.00'], true)) $recurring = $firstTuition;
        $mode = $recurring !== null ? 'installments' : 'deferred';
        $installmentCount = $mode === 'installments' ? (int)ceil($tuitionNet / $recurring) : 2;
        $paidTuition = round($sourcePaid - $admissionNet, 2);
        if ($paidTuition <= 0 || $paidTuition > $tuitionNet + 0.009) return $review('Paid tuition cannot be reconciled to the contract.');
        if ($mode === 'installments' && abs($paidTuition - $recurring * count($sourceSlots)) > 0.009) return $review('Paid FoxPro slots do not match the inferred recurring amount.');

        $firstSlot = reset($sourceSlots);
        $lastSlot = end($sourceSlots);
        $firstDue = $firstSlot['due_date'] ?: $firstSlot['paid_date'];
        $lastDue = $lastSlot['due_date'] ?: $lastSlot['paid_date'];
        if (!$firstDue || !$lastDue) return $review('A verified first/last installment date is required.');
        $nextNo = $mode === 'installments' ? count($sourceSlots) + 1 : 2;
        $nextDue = $mode === 'installments' ? (new DateTimeImmutable($lastDue))->modify('+1 month')->format('Y-m-d') : null;
        $promiseDue = null;
        $issuedNet = $sourcePaid;
        $unbilled = round($contractNet - $issuedNet, 2);
        if ($unbilled <= 0.009) return ['skip' => true];
        $invoiceDiscount = $tuitionDiscount;
        $tuitionIssuedGross = round($paidTuition + $tuitionDiscount, 2);
        $targetItemId = (int)$targetPlan['item_id'];
        $items = [
            ['fee_plan_item_id' => (int)$admission['item_id'], 'fee_assignment_id' => (int)$admission['id'], 'fee_head_code' => 'ADMISSION-LEGACY', 'fee_head_title' => $admission['plan_name'] . ' (legacy allocation)', 'amount' => $admissionNet, 'discount_amount' => 0.0, 'paid_amount' => $admissionNet],
            ['fee_plan_item_id' => $targetItemId, 'fee_assignment_id' => (int)$tuition['id'], 'fee_head_code' => 'TUITION-LEGACY', 'fee_head_title' => $targetPlan['name'] . ' (legacy allocation)', 'amount' => $tuitionIssuedGross, 'discount_amount' => $tuitionDiscount, 'paid_amount' => $paidTuition],
        ];
        $notes = $mode === 'installments'
            ? "FoxPro-verified {$recurring} monthly arrangement; first paid {$firstDue}; remaining terms close by the configured final-settlement month."
            : 'FoxPro-verified paid amount; remaining balance deferred to the configurable final-settlement month. ' . ($remark !== '' ? 'Source remark: ' . $remark : '');
        $moneyMatches = static fn(mixed $actual, mixed $expected): bool =>
            abs((float)$actual - (float)$expected) <= 0.009;
        $itemsByAssignment = [];
        foreach ($invoice['items'] as $item) $itemsByAssignment[(int)$item['fee_assignment_id']] = $item;
        $admissionItem = $itemsByAssignment[(int)$admission['id']] ?? null;
        $tuitionItem = $itemsByAssignment[(int)$tuition['id']] ?? null;
        $alreadyReconciled = (string)$admission['billing_mode'] === 'one_time'
            && $moneyMatches($admission['contract_gross_amount'], $admissionNet)
            && $moneyMatches($admission['contract_discount_amount'], 0)
            && $moneyMatches($admission['contract_net_amount'], $admissionNet)
            && (int)$tuition['fee_plan_id'] === (int)$targetPlan['id']
            && (string)$tuition['billing_mode'] === $mode
            && (int)$tuition['installment_count'] === $installmentCount
            && $moneyMatches($tuition['first_installment_amount'], $firstTuition)
            && $moneyMatches($tuition['recurring_amount'], $recurring)
            && (string)$tuition['first_due_date'] === $firstDue
            && $moneyMatches($tuition['contract_gross_amount'], $tuitionGross)
            && $moneyMatches($tuition['contract_discount_amount'], $tuitionDiscount)
            && $moneyMatches($tuition['contract_net_amount'], $tuitionNet)
            && (int)$tuition['next_installment_no'] === $nextNo
            && (string)($tuition['next_due_date'] ?? '') === (string)($nextDue ?? '')
            && (int)$invoice['fee_plan_id'] === (int)$targetPlan['id']
            && (string)$invoice['due_date'] === $firstDue
            && $moneyMatches($invoice['total_amount'], $issuedNet)
            && $moneyMatches($invoice['discount_amount'], $invoiceDiscount)
            && (string)$invoice['status'] === 'paid'
            && count($invoice['items']) === 2
            && $admissionItem && $tuitionItem
            && $moneyMatches($admissionItem['amount'], $admissionNet)
            && $moneyMatches($admissionItem['discount_amount'], 0)
            && $moneyMatches($admissionItem['paid_amount'], $admissionNet)
            && $moneyMatches($tuitionItem['amount'], $tuitionIssuedGross)
            && $moneyMatches($tuitionItem['discount_amount'], $tuitionDiscount)
            && $moneyMatches($tuitionItem['paid_amount'], $paidTuition);
        if ($alreadyReconciled) return ['skip' => true];
        return ['candidate' => $identity + [
            'legacy_record_no' => (int)$student['legacy_record_no'], 'invoice_id' => (int)$invoice['id'],
            'current_invoice_total' => (float)$invoice['total_amount'], 'current_status' => (string)$invoice['status'],
            'paid_total' => $sourcePaid, 'issued_net' => $issuedNet, 'unbilled_net' => $unbilled,
            'admission_assignment_id' => (int)$admission['id'], 'tuition_assignment_id' => (int)$tuition['id'],
            'target_tuition_plan_id' => (int)$targetPlan['id'], 'admission_net' => $admissionNet,
            'tuition_gross' => $tuitionGross, 'tuition_discount' => $tuitionDiscount, 'tuition_net' => $tuitionNet,
            'contract_net' => $contractNet, 'mode' => $mode, 'installment_count' => $installmentCount,
            'first_tuition_net' => $firstTuition, 'recurring_amount' => $recurring,
            'next_installment_no' => $nextNo, 'first_due_date' => $firstDue, 'next_due_date' => $nextDue,
            'promise_due_date' => $promiseDue, 'invoice_discount' => $invoiceDiscount,
            'arrangement_notes' => $notes, 'items' => $items,
        ]];
    }

    private function assertScope(): void {
        if ($this->institutionId <= 0 || $this->sessionId <= 0 || !is_file($this->sourcePath)) throw new InvalidArgumentException('Valid institution, session, and FoxPro source are required.');
        $stmt = $this->conn->prepare('SELECT session_name FROM academic_sessions WHERE institution_id=? AND id=?');
        $stmt->bind_param('ii', $this->institutionId, $this->sessionId); $stmt->execute();
        $name = (string)($stmt->get_result()->fetch_assoc()['session_name'] ?? ''); $stmt->close();
        if (!preg_match('/2026\D+2027/', $name)) throw new DomainException('This repair is intentionally limited to session 2026-2027.');
    }

    private function readSourceRecords(): array {
        $wanted = [];
        $stmt = $this->conn->prepare("SELECT DISTINCT legacy_record_no FROM student_admissions WHERE institution_id=? AND academic_session_id=? AND legacy_source='addmition.dbf' AND legacy_record_no IS NOT NULL");
        $stmt->bind_param('ii', $this->institutionId, $this->sessionId); $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) $wanted[(int)$row['legacy_record_no']] = true;
        $records = []; $reader = new StreamingDbfReader($this->sourcePath);
        $reader->readRecords(function(array $row, int $no, bool $deleted) use (&$records, $wanted): void { if (!$deleted && isset($wanted[$no])) $records[$no] = $row; }, true);
        $reader->close(); return $records;
    }

    private function loadStudents(): array {
        $stmt = $this->conn->prepare("SELECT s.id student_id,s.roll_no,s.name student_name,s.technology_id,sa.legacy_record_no FROM students s JOIN student_admissions sa ON sa.student_id=s.id AND sa.institution_id=s.institution_id AND sa.academic_session_id=s.session_id WHERE s.institution_id=? AND s.session_id=? AND sa.legacy_source='addmition.dbf' AND sa.legacy_record_no IS NOT NULL AND s.status='active' ORDER BY s.id");
        $stmt->bind_param('ii', $this->institutionId, $this->sessionId); $stmt->execute(); $rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        $students=[];
        foreach($rows as $row){$id=(int)$row['student_id'];$students[$id]=$row+['admission_assignments'=>[],'tuition_assignments'=>[],'invoices'=>[]];}
        if(!$students)return [];
        $ids=implode(',',array_map('intval',array_keys($students)));
        $q=$this->conn->query("SELECT a.*,fp.name plan_name,fp.plan_type,fp.total_amount plan_total,(SELECT pi.id FROM fee_plan_items pi WHERE pi.plan_id=fp.id ORDER BY pi.sort_order,pi.id LIMIT 1) item_id FROM student_fee_plan_assignments a JOIN fee_plans fp ON fp.id=a.fee_plan_id AND fp.institution_id=a.institution_id WHERE a.institution_id={$this->institutionId} AND a.session_id={$this->sessionId} AND a.status='active' AND a.student_id IN ($ids) ORDER BY a.id");
        while($a=$q->fetch_assoc()){if($a['plan_type']==='admission')$students[(int)$a['student_id']]['admission_assignments'][]=$a;elseif(in_array($a['plan_type'],['tuition','scholarship'],true))$students[(int)$a['student_id']]['tuition_assignments'][]=$a;}
        $q=$this->conn->query("SELECT i.*,COALESCE((SELECT SUM(p.amount) FROM fee_payments p WHERE p.institution_id=i.institution_id AND p.invoice_id=i.id AND p.status='captured'),0) captured_total FROM fee_invoices i WHERE i.institution_id={$this->institutionId} AND i.session_id={$this->sessionId} AND i.student_id IN ($ids) AND i.status NOT IN ('cancelled','exempted') AND i.fee_assignment_id IS NULL AND i.title IN ('1st Year - Fee Package','1st Year - Admission & Tuition') ORDER BY i.id");
        $invoiceIds=[];while($i=$q->fetch_assoc()){$invoiceIds[]=(int)$i['id'];$i['items']=[];$students[(int)$i['student_id']]['invoices'][]=$i;}
        if($invoiceIds){$map=[];foreach($students as $sid=>&$s){foreach($s['invoices'] as $k=>&$i){$i['payments']=[];$map[(int)$i['id']]=[&$i];}}unset($s,$i);$list=implode(',',$invoiceIds);$q=$this->conn->query("SELECT * FROM fee_invoice_items WHERE institution_id={$this->institutionId} AND invoice_id IN ($list) ORDER BY sort_order,id");while($item=$q->fetch_assoc()){$id=(int)$item['invoice_id'];if(isset($map[$id]))$map[$id][0]['items'][]=$item;}$q=$this->conn->query("SELECT id,invoice_id,amount,status,transaction_ref FROM fee_payments WHERE institution_id={$this->institutionId} AND invoice_id IN ($list) AND status='captured' ORDER BY id");while($payment=$q->fetch_assoc()){$id=(int)$payment['invoice_id'];if(isset($map[$id]))$map[$id][0]['payments'][]=$payment;}}
        return $students;
    }

    private function resolveTuitionPlan(int $technologyId, array $current): ?array {
        $stmt=$this->conn->prepare("SELECT fp.id,fp.name,fp.total_amount,(SELECT pi.id FROM fee_plan_items pi WHERE pi.plan_id=fp.id ORDER BY pi.sort_order,pi.id LIMIT 1) item_id FROM fee_plans fp WHERE fp.institution_id=? AND fp.session_id=? AND fp.plan_type='tuition' AND fp.is_active=1 AND fp.technology_id=? ORDER BY fp.id");
        $stmt->bind_param('iii',$this->institutionId,$this->sessionId,$technologyId);$stmt->execute();$rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
        if(count($rows)===1)return $rows[0];
        return ['id'=>(int)$current['fee_plan_id'],'name'=>(string)$current['plan_name'],'total_amount'=>(float)$current['plan_total'],'item_id'=>(int)$current['item_id']];
    }

    private function paidSlots(array $record): array {
        $slots=[];foreach([1,2,3,10,13,14] as $slot){$amount=round((float)($record["AMOUNT{$slot}"]??0),2);$voucher=trim((string)($record["V_NO{$slot}"]??''));$paid=in_array(strtoupper(trim((string)($record["AM{$slot}"]??''))),['T','Y','1','.T.'],true);if($amount<=0||(!$paid&&$voucher===''))continue;$slots[$slot]=['amount'=>$amount,'due_date'=>$this->dateValue($record["DATE{$slot}"]??''),'paid_date'=>$this->dateValue($record["DA{$slot}"]??'')];}return $slots;
    }
    private function dateValue(mixed $v): ?string {$v=preg_replace('/\D/','',trim((string)$v));return strlen($v)===8&&$v!=='00000000'?substr($v,0,4).'-'.substr($v,4,2).'-'.substr($v,6,2):null;}
    private function normal(string $v): string {return preg_replace('/[^A-Z0-9]/','',strtoupper(trim($v)));}
    private function capturedCashTotal(): float {$q=$this->conn->prepare("SELECT COALESCE(SUM(amount),0) total FROM fee_payments WHERE institution_id=? AND status='captured'");$q->bind_param('i',$this->institutionId);$q->execute();$v=(float)$q->get_result()->fetch_assoc()['total'];$q->close();return round($v,2);}
}
