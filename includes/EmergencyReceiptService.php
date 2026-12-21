<?php

require_once __DIR__ . '/AuditEventService.php';
require_once __DIR__ . '/DaybookService.php';
require_once __DIR__ . '/FeeInvoiceService.php';
require_once __DIR__ . '/FeePaymentService.php';
require_once __DIR__ . '/FinancePeriodService.php';

final class EmergencyReceiptService {
    private static function newVerificationCode(): string {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $code = '';
        for ($i = 0; $i < 8; $i++) $code .= $alphabet[random_int(0, 31)];
        return $code;
    }

    public function __construct(
        private mysqli $conn,
        private int $institutionId,
        private ?int $sessionId,
        private int $actorUserId,
        private DateTimeZone $timezone
    ) {}

    public function dashboard(int $recentPage = 1, int $batchPage = 1, int $limit = 25): array {
        $limit = in_array($limit, [10, 25, 50, 100], true) ? $limit : 25;
        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM emergency_receipt_batches WHERE institution_id=?");
        $stmt->bind_param('i', $this->institutionId); $stmt->execute(); $batchTotal = (int)$stmt->get_result()->fetch_column(); $stmt->close();
        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM emergency_receipts WHERE institution_id=? AND status='reconciled'");
        $stmt->bind_param('i', $this->institutionId); $stmt->execute(); $recentTotal = (int)$stmt->get_result()->fetch_column(); $stmt->close();
        $recentPages = max(1, (int)ceil($recentTotal / $limit));
        $batchPages = max(1, (int)ceil($batchTotal / $limit));
        $recentPage = min(max(1, $recentPage), $recentPages);
        $batchPage = min(max(1, $batchPage), $batchPages);
        $recentOffset = ($recentPage - 1) * $limit;
        $batchOffset = ($batchPage - 1) * $limit;
        $batches = [];
        $stmt = $this->conn->prepare("SELECT b.*,
            SUM(r.status='available') available_count,
            SUM(r.status='reconciled') reconciled_count,
            SUM(r.status IN ('void','lost')) exception_count
            FROM emergency_receipt_batches b
            JOIN emergency_receipts r ON r.batch_id=b.id AND r.institution_id=b.institution_id
            WHERE b.institution_id=? GROUP BY b.id ORDER BY b.id DESC LIMIT ? OFFSET ?");
        $stmt->bind_param('iii', $this->institutionId, $limit, $batchOffset);
        $stmt->execute();
        $batches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $recent = [];
        $stmt = $this->conn->prepare("SELECT r.*, COALESCE(s.name, fv.candidate_name) student_name, COALESCE(s.roll_no, fv.voucher_no) roll_no, c.id credit_id,c.available_amount,c.status credit_status,c.allocation_state,c.allocation_message,
                EXISTS(SELECT 1 FROM fee_collection_reconciliations fcr WHERE fcr.institution_id=r.institution_id AND fcr.emergency_receipt_id=r.id AND fcr.status='active') has_source_correction,
                (SELECT a.id FROM student_admissions a WHERE a.institution_id=r.institution_id AND a.student_id=r.student_id AND a.academic_session_id=c.session_id ORDER BY a.id DESC LIMIT 1) admission_id
            FROM emergency_receipts r
            LEFT JOIN students s ON s.id=r.student_id AND s.institution_id=r.institution_id
            LEFT JOIN admission_form_vouchers fv ON fv.id=r.target_id AND fv.institution_id=r.institution_id AND r.target_kind='form_voucher'
            LEFT JOIN student_fee_credits c ON c.emergency_receipt_id=r.id AND c.institution_id=r.institution_id
            WHERE r.institution_id=? AND r.status='reconciled' ORDER BY r.reconciled_at DESC LIMIT ? OFFSET ?");
        $stmt->bind_param('iii', $this->institutionId, $limit, $recentOffset);
        $stmt->execute();
        $recent = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $stmt=$this->conn->prepare("SELECT id,name,designation FROM users WHERE institution_id=? AND blocked=0 AND role NOT IN ('student','parent') AND COALESCE(staff_status,'active')<>'left' ORDER BY name");
        $stmt->bind_param('i',$this->institutionId); $stmt->execute(); $custodians=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        $stmt = $this->conn->prepare("SELECT COUNT(DISTINCT b.id) batch_count,
                COALESCE(SUM(r.status='available'),0) available_count,
                COALESCE(SUM(r.status='reconciled'),0) reconciled_count,
                COALESCE(SUM(r.status IN ('void','lost')),0) exception_count
            FROM emergency_receipt_batches b
            JOIN emergency_receipts r ON r.batch_id=b.id AND r.institution_id=b.institution_id
            WHERE b.institution_id=?");
        $stmt->bind_param('i', $this->institutionId); $stmt->execute(); $metrics=$stmt->get_result()->fetch_assoc() ?: []; $stmt->close();
        return [
            'batches'=>$batches, 'recent'=>$recent, 'custodians'=>$custodians, 'metrics'=>$metrics,
            'recent_pagination'=>['page'=>$recentPage,'total_pages'=>$recentPages,'total'=>$recentTotal,'offset'=>$recentOffset,'limit'=>$limit],
            'batch_pagination'=>['page'=>$batchPage,'total_pages'=>$batchPages,'total'=>$batchTotal,'offset'=>$batchOffset,'limit'=>$limit],
        ];
    }

    public function createBatch(int $quantity, int $assignedToUserId, string $notes): array {
        if ($quantity < 1 || $quantity > 100) return $this->error('Batch size must be between 1 and 100 receipts.');
        $custodian=$this->findCustodian($assignedToUserId);
        if (!$custodian) return $this->error('Assign the controlled voucher batch to an active institution staff account.');
        $assignedTo=mb_substr((string)$custodian['name'],0,120);
        $notes = mb_substr(trim($notes), 0, 500);
        $sequenceScope = 0;
        try {
            $this->conn->begin_transaction();
            $stmt = $this->conn->prepare("INSERT INTO emergency_receipt_sequences (institution_id,sequence_year,next_sequence) VALUES (?,?,1) ON DUPLICATE KEY UPDATE next_sequence=next_sequence");
            $stmt->bind_param('ii', $this->institutionId, $sequenceScope);
            $stmt->execute(); $stmt->close();
            $stmt = $this->conn->prepare("SELECT next_sequence FROM emergency_receipt_sequences WHERE institution_id=? AND sequence_year=? FOR UPDATE");
            $stmt->bind_param('ii', $this->institutionId, $sequenceScope);
            $stmt->execute(); $start = (int)$stmt->get_result()->fetch_column(); $stmt->close();
            $end = $start + $quantity - 1;
            $next = $end + 1;
            $stmt = $this->conn->prepare("UPDATE emergency_receipt_sequences SET next_sequence=? WHERE institution_id=? AND sequence_year=?");
            $stmt->bind_param('iii', $next, $this->institutionId, $sequenceScope);
            $stmt->execute(); $stmt->close();

            $batchCode = sprintf('FB-%05d-%05d', $start, $end);
            $stmt = $this->conn->prepare("INSERT INTO emergency_receipt_batches (institution_id,session_id,batch_code,serial_start,serial_end,quantity,assigned_to,assigned_to_user_id,notes,issued_by) VALUES (?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param('iisiiisisi', $this->institutionId, $this->sessionId, $batchCode, $start, $end, $quantity, $assignedTo, $assignedToUserId, $notes, $this->actorUserId);
            $stmt->execute(); $batchId = (int)$this->conn->insert_id; $stmt->close();
            $reason='Initial controlled-stock issue';
            $stmt=$this->conn->prepare("INSERT INTO emergency_receipt_batch_custody (institution_id,batch_id,from_user_id,to_user_id,transferred_by,reason) VALUES (?,?,NULL,?,?,?)");
            $stmt->bind_param('iiiis',$this->institutionId,$batchId,$assignedToUserId,$this->actorUserId,$reason); $stmt->execute(); $stmt->close();
            $stmt = $this->conn->prepare("INSERT INTO emergency_receipts (institution_id,batch_id,receipt_code,verification_code) VALUES (?,?,?,?)");
            for ($seq=$start; $seq<=$end; $seq++) {
                $code = sprintf('F-%05d', $seq);
                $verification = self::newVerificationCode();
                $stmt->bind_param('iiss', $this->institutionId, $batchId, $code, $verification);
                $stmt->execute();
            }
            $stmt->close();
            if (!$this->audit('EMERGENCY_RECEIPT_BATCH_CREATED', 'emergency_receipt_batch', $batchId, 'Emergency receipt batch reserved.', ['batch_code'=>$batchCode,'quantity'=>$quantity])) {
                throw new RuntimeException('Batch was not created because audit evidence was unavailable.');
            }
            $this->conn->commit();
            return ['status'=>'success','message'=>"Reserved {$quantity} emergency receipts.",'batch_id'=>$batchId];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return $this->error($e->getMessage());
        }
    }

    public function transferBatchCustody(int $batchId, int $toUserId, string $reason): array {
        $reason=mb_substr(trim($reason),0,500);
        if (mb_strlen($reason)<5) return $this->error('Enter a custody transfer reason of at least 5 characters.');
        $custodian=$this->findCustodian($toUserId);
        if (!$custodian) return $this->error('Select an active institution staff account.');
        try {
            $this->conn->begin_transaction();
            $stmt=$this->conn->prepare("SELECT assigned_to_user_id,batch_code FROM emergency_receipt_batches WHERE id=? AND institution_id=? FOR UPDATE");
            $stmt->bind_param('ii',$batchId,$this->institutionId); $stmt->execute(); $batch=$stmt->get_result()->fetch_assoc(); $stmt->close();
            if (!$batch) throw new DomainException('Controlled batch not found.');
            $fromUserId=(int)($batch['assigned_to_user_id'] ?? 0);
            if ($fromUserId === $toUserId) throw new DomainException('This staff account already holds the batch.');
            $name=mb_substr((string)$custodian['name'],0,120);
            $stmt=$this->conn->prepare("UPDATE emergency_receipt_batches SET assigned_to=?,assigned_to_user_id=? WHERE id=? AND institution_id=?");
            $stmt->bind_param('siii',$name,$toUserId,$batchId,$this->institutionId); $stmt->execute(); if ($stmt->affected_rows!==1) throw new RuntimeException('Unable to transfer controlled stock.'); $stmt->close();
            $nullableFrom=$fromUserId ?: null;
            $stmt=$this->conn->prepare("INSERT INTO emergency_receipt_batch_custody (institution_id,batch_id,from_user_id,to_user_id,transferred_by,reason) VALUES (?,?,?,?,?,?)");
            $stmt->bind_param('iiiiis',$this->institutionId,$batchId,$nullableFrom,$toUserId,$this->actorUserId,$reason); $stmt->execute(); $stmt->close();
            if (!$this->audit('EMERGENCY_RECEIPT_CUSTODY_TRANSFERRED','emergency_receipt_batch',$batchId,'Controlled emergency receipt stock transferred.',['batch_code'=>$batch['batch_code'],'from_user_id'=>$fromUserId,'to_user_id'=>$toUserId,'reason'=>$reason])) throw new RuntimeException('Transfer was blocked because audit evidence was unavailable.');
            $this->conn->commit(); return ['status'=>'success','message'=>'Controlled batch custody transferred to '.$name.'.'];
        } catch (Throwable $e) { $this->conn->rollback(); return $this->error($e->getMessage()); }
    }

    public function markUnavailable(string $receiptCode, string $status, string $reason): array {
        $receiptCode = strtoupper(trim($receiptCode));
        $status = strtolower(trim($status));
        $reason = mb_substr(trim($reason), 0, 500);
        if (!preg_match('/^F-\d{5,}$/', $receiptCode)) return $this->error('Enter a valid emergency voucher number.');
        if (!in_array($status, ['void', 'lost'], true)) return $this->error('Select Lost/Stolen or Spoiled/Void.');
        if (mb_strlen($reason) < 5) return $this->error('Enter a clear control reason of at least 5 characters.');
        try {
            $this->conn->begin_transaction();
            $stmt = $this->conn->prepare("SELECT id,status,batch_id FROM emergency_receipts WHERE institution_id=? AND receipt_code=? FOR UPDATE");
            $stmt->bind_param('is', $this->institutionId, $receiptCode);
            $stmt->execute(); $receipt = $stmt->get_result()->fetch_assoc(); $stmt->close();
            if (!$receipt) throw new DomainException('Emergency voucher was not found.');
            if ((string)$receipt['status'] !== 'available') throw new DomainException('Only an available emergency voucher can be marked unavailable.');
            $receiptId = (int)$receipt['id'];
            $stmt = $this->conn->prepare("UPDATE emergency_receipts SET status=?,voided_by=?,void_reason=? WHERE id=? AND institution_id=? AND status='available'");
            $stmt->bind_param('sisii', $status, $this->actorUserId, $reason, $receiptId, $this->institutionId);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) throw new RuntimeException('The voucher state changed. Reload and retry.');
            $stmt->close();
            if (!$this->audit('EMERGENCY_RECEIPT_STATUS_CHANGED', 'emergency_receipt', $receiptId, 'Controlled emergency voucher marked ' . $status . '.', ['receipt_code'=>$receiptCode,'status'=>$status,'reason'=>$reason])) {
                throw new RuntimeException('The voucher was not changed because audit evidence was unavailable.');
            }
            $this->conn->commit();
            return ['status'=>'success','message'=>"{$receiptCode} is now {$status} and cannot be collected."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return $this->error($e->getMessage());
        }
    }

    public function lookup(string $receiptCode, string $verificationCode, string $rollNo): array {
        $receiptCode = strtoupper(trim($receiptCode));
        $verificationCode = strtoupper(trim($verificationCode));
        $rollNo = trim($rollNo);
        $stmt = $this->conn->prepare("SELECT id,receipt_code,status FROM emergency_receipts WHERE institution_id=? AND receipt_code=? AND verification_code=? LIMIT 1");
        $stmt->bind_param('iss', $this->institutionId, $receiptCode, $verificationCode);
        $stmt->execute(); $receipt = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$receipt) return $this->error('Receipt code or validation code is invalid.');
        if ($receipt['status'] !== 'available') return $this->error('This receipt is already reconciled or unavailable.');
        $student = $this->findStudent($rollNo);
        if (!$student) return $this->error('No current admission was found with that roll number, provisional reference, form number, or official voucher number.');
        return ['status'=>'success','receipt'=>$receipt,'student'=>$student,'fee_targets'=>$this->feeTargets((int)$student['id']),'matched_invoice_id'=>(int)($student['matched_invoice_id'] ?? 0)];
    }

    private function feeTargets(int $studentId): array {
        $targets=[];
        $stmt=$this->conn->prepare("SELECT i.id,i.fee_assignment_id,i.consumer_number,i.title,i.due_date,(i.total_amount-i.paid_amount) available_amount
            FROM fee_invoices i WHERE i.institution_id=? AND i.student_id=? AND i.session_id=?
              AND i.status IN ('unpaid','partial','overdue') AND i.total_amount>i.paid_amount ORDER BY i.due_date,i.id");
        $stmt->bind_param('iii',$this->institutionId,$studentId,$this->sessionId); $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) $targets[]=['kind'=>'invoice','id'=>(int)$row['id'],'assignment_id'=>(int)$row['fee_assignment_id'],'label'=>$row['consumer_number'].' — '.$row['title'],'available_amount'=>(float)$row['available_amount']];
        $stmt->close();
        $stmt=$this->conn->prepare("SELECT a.id,fp.name,a.billing_mode,a.next_installment_no,a.next_due_date,a.first_installment_amount,a.second_installment_amount,a.recurring_amount,
                GREATEST(0,a.contract_net_amount
                    - COALESCE((SELECT SUM(i.total_amount) FROM fee_invoices i WHERE i.institution_id=a.institution_id AND i.fee_assignment_id=a.id AND i.status NOT IN ('cancelled','exempted')),0)
                    - COALESCE((SELECT SUM(fii.amount-fii.discount_amount)
                        FROM fee_invoice_items fii
                        JOIN fee_invoices legacy ON legacy.id=fii.invoice_id AND legacy.institution_id=fii.institution_id
                        WHERE fii.institution_id=a.institution_id AND fii.fee_assignment_id=a.id
                          AND legacy.fee_assignment_id IS NULL AND legacy.status NOT IN ('cancelled','exempted')),0)
                ) available_amount,
                COALESCE((SELECT SUM(GREATEST(0,i.total_amount-i.paid_amount)) FROM fee_invoices i
                    WHERE i.institution_id=a.institution_id AND i.fee_assignment_id=a.id
                      AND i.status IN ('unpaid','partial','overdue')),0) open_amount
            FROM student_fee_plan_assignments a JOIN fee_plans fp ON fp.id=a.fee_plan_id AND fp.institution_id=a.institution_id
            WHERE a.institution_id=? AND a.student_id=? AND a.session_id=? AND a.status='active' AND a.contract_net_amount IS NOT NULL
            HAVING available_amount>0 ORDER BY a.id");
        $stmt->bind_param('iii',$this->institutionId,$studentId,$this->sessionId); $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $unbilled=(float)$row['available_amount'];
            $nextAmount=$row['billing_mode']==='installments'
                ? (float)((int)$row['next_installment_no']===1 ? $row['first_installment_amount']
                    : ((int)$row['next_installment_no']===2 && $row['second_installment_amount']!==null
                        ? $row['second_installment_amount'] : $row['recurring_amount']))
                : $unbilled;
            $targets[]=['kind'=>'assignment','id'=>(int)$row['id'],'label'=>$row['name'],
                'available_amount'=>round($unbilled+(float)$row['open_amount'],2),
                'suggested_amount'=>round((float)$row['open_amount']>0 ? (float)$row['open_amount'] : min($unbilled,max(0,$nextAmount)),2),
                'open_amount'=>(float)$row['open_amount']];
        }
        $stmt->close();
        $targets[]=['kind'=>'unapplied','id'=>0,'label'=>'Keep as unapplied advance for later resolution','available_amount'=>null];
        return $targets;
    }

    public function prepareCollection(string $receiptCode): array {
        $receiptCode = strtoupper(trim($receiptCode));
        if (!preg_match('/^F-\d{5,}$/', $receiptCode)) return $this->error('Enter a valid emergency voucher number, for example F-00038.');
        $stmt = $this->conn->prepare("SELECT r.status,b.session_id FROM emergency_receipts r JOIN emergency_receipt_batches b ON b.id=r.batch_id AND b.institution_id=r.institution_id WHERE r.institution_id=? AND r.receipt_code=? LIMIT 1");
        $stmt->bind_param('is', $this->institutionId, $receiptCode);
        $stmt->execute(); $receipt = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$receipt) return $this->error('Emergency voucher number was not found.');
        if ($receipt['status'] !== 'available') return $this->error('This emergency voucher is already reconciled or unavailable.');
        if (!empty($receipt['session_id']) && (int)$receipt['session_id'] !== (int)$this->sessionId) return $this->error('This emergency voucher belongs to a different academic session. Switch to that session before collecting it.');
        return ['status'=>'success','type'=>'emergency_voucher','emergency_voucher'=>['receipt_code'=>$receiptCode]];
    }

    public function lookupForCollection(string $receiptCode, string $verificationCode, string $rollNo): array {
        return $this->lookup($receiptCode, $verificationCode, $rollNo);
    }

    public function collectForCollection(string $receiptCode, string $verificationCode, string $rollNo, float $amount, string $receivedDate, string $notes, array $institution, string $actorEmail, string $targetKind = '', int $targetId = 0, string|array $feePurpose = '', string $feeDescription = '', array $targetIds = []): array {
        $result = $this->reconcile($receiptCode, $verificationCode, $rollNo, $amount, $receivedDate, $notes, $institution, $actorEmail,$targetKind,$targetId,$feePurpose,$feeDescription,$targetIds);
        if (($result['status'] ?? '') === 'success' && !empty($result['application']['payment_ids'][0])) {
            $paymentIds = array_values(array_unique(array_map('intval',$result['application']['payment_ids'])));
            $paymentId = $paymentIds[0];
            $result['payment_id'] = $paymentId;
            $result['receipt_url'] = count($paymentIds) > 1
                ? 'print-fee-payment-receipt?payment_ids=' . implode(',',$paymentIds)
                : 'print-fee-payment-receipt?payment_id=' . $paymentId;
        }
        return $result;
    }

    public function reconcile(string $receiptCode, string $verificationCode, string $rollNo, float $amount, string $receivedDate, string $notes, array $institution = [], string $actorEmail = '', string $targetKind = '', int $targetId = 0, string|array $feePurpose = '', string $feeDescription = '', array $targetIds = []): array {
        $amount = round($amount, 2);
        if ($amount <= 0 || $amount > 999999999.99) return $this->error('Enter a valid received amount.');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $receivedDate, $this->timezone);
        $today = new DateTimeImmutable('today', $this->timezone);
        if (!$date || $date->format('Y-m-d') !== $receivedDate || $date > $today) return $this->error('Received date is invalid or in the future.');
        try { (new FinancePeriodService($this->conn, $this->institutionId))->assertDateOpen($receivedDate); }
        catch (Throwable $e) { return $this->error($e->getMessage()); }
        $student = $this->findStudent(trim($rollNo));
        if (!$student) return $this->error('No current admission was found with that roll number, provisional reference, form number, or official voucher number.');
        $targetKind=strtolower(trim($targetKind));
        if (!in_array($targetKind,['invoice','assignment','unapplied'],true)) return $this->error('Select the official invoice/package written on the paper voucher, or explicitly retain it as unapplied credit.');
        $targetIds=array_values(array_unique(array_filter(array_map('intval',$targetIds),static fn(int $id): bool => $id > 0)));
        if ($targetKind === 'invoice') {
            if (!$targetIds && $targetId > 0) $targetIds=[$targetId];
            if (!$targetIds) return $this->error('Select at least one official fee voucher.');
            $validInvoiceIds=[];
            foreach ($this->feeTargets((int)$student['id']) as $target) {
                if (($target['kind'] ?? '') === 'invoice') $validInvoiceIds[]=(int)$target['id'];
            }
            if (array_diff($targetIds,$validInvoiceIds)) return $this->error('One or more selected vouchers are no longer payable for this student and session.');
            $targetId=$targetIds[0];
        }
        if ($targetKind === 'assignment') {
            $validAssignment=false;
            foreach ($this->feeTargets((int)$student['id']) as $target) {
                if (($target['kind'] ?? '') === 'assignment' && (int)$target['id'] === $targetId) { $validAssignment=true; break; }
            }
            if (!$validAssignment) return $this->error('The selected fee plan has no approved payable balance for this student and session.');
        }
        if ($targetKind !== 'unapplied' && $targetId <= 0) return $this->error('Select a valid official fee target.');
        try { $feePurpose=implode(',',self::normalizeFeePurposes($feePurpose)); }
        catch (DomainException $e) { return $this->error($e->getMessage()); }
        $feeDescription=mb_substr(trim($feeDescription),0,255);
        if ($feeDescription === '') return $this->error('Enter the fee description written on the paper voucher.');
        $payerName=null;
        $payerRelationship=null;
        $payerCnic=null;
        $payerPhone=null;
        $payerSignatureRef=null;

        $daybook = new DaybookService($this->conn, $this->institutionId, $this->actorUserId);
        $cash = $daybook->resolveSystemAccount('fee_cash') ?: $daybook->resolveSystemAccount('cash');
        if (!$cash) return $this->error('Cash account is not configured in the accounting daybook.');
        $advance = $this->findAccount('STUDENT-ADV');
        if (!$advance) {
            $created = $daybook->saveAccount(['account_code'=>'STUDENT-ADV','account_name'=>'Student Unapplied Advances','account_type'=>'liability','normal_balance'=>'credit']);
            if (empty($created['success'])) return $this->error($created['message'] ?? 'Unable to configure the student advance account.');
            $advance = $this->findAccount('STUDENT-ADV');
        }
        $daybook->ensureDefaultVoucherTypes();
        $code = strtoupper(trim($receiptCode));
        $verification = strtoupper(trim($verificationCode));
        $notes = mb_substr(trim($notes), 0, 500);
        try {
            $this->conn->begin_transaction();
            $stmt = $this->conn->prepare("SELECT r.id,r.status,r.created_at,b.session_id,b.created_at AS batch_created_at FROM emergency_receipts r JOIN emergency_receipt_batches b ON b.id=r.batch_id AND b.institution_id=r.institution_id WHERE r.institution_id=? AND r.receipt_code=? AND r.verification_code=? LIMIT 1 FOR UPDATE");
            $stmt->bind_param('iss', $this->institutionId, $code, $verification);
            $stmt->execute(); $receipt = $stmt->get_result()->fetch_assoc(); $stmt->close();
            if (!$receipt || $receipt['status'] !== 'available') throw new RuntimeException('Receipt is invalid, already reconciled, or unavailable.');
            $voucherCreatedDate = substr((string)($receipt['created_at'] ?: $receipt['batch_created_at']), 0, 10);
            if ($voucherCreatedDate !== '' && $receivedDate < $voucherCreatedDate) throw new DomainException('Received date cannot be earlier than the controlled voucher issue date.');
            $receiptSessionId = !empty($receipt['session_id']) ? (int)$receipt['session_id'] : (int)$this->sessionId;
            if ($receiptSessionId <= 0 || $receiptSessionId !== (int)$this->sessionId) throw new DomainException('This emergency voucher belongs to a different academic session. Switch to that session before reconciling it.');
            $receiptId = (int)$receipt['id']; $studentId = (int)$student['id']; $roll = (string)$student['roll_no'];
            $stmt = $this->conn->prepare("UPDATE emergency_receipts SET status='reconciled',student_id=?,handwritten_roll_no=?,amount=?,received_date=?,notes=?,fee_purpose=?,handwritten_fee_description=?,target_kind=?,target_id=NULLIF(?,0),payer_name=?,payer_relationship=?,payer_cnic=?,payer_phone=?,payer_signature_ref=?,reconciled_by=?,reconciled_at=NOW() WHERE id=? AND institution_id=? AND status='available'");
            $stmt->bind_param('isdsssssisssssiii', $studentId, $roll, $amount, $receivedDate, $notes, $feePurpose, $feeDescription, $targetKind, $targetId,$payerName,$payerRelationship,$payerCnic,$payerPhone,$payerSignatureRef,$this->actorUserId, $receiptId, $this->institutionId);
            $stmt->execute(); if ($stmt->affected_rows !== 1) throw new RuntimeException('Receipt was changed by another user. Reload and retry.'); $stmt->close();
            $sourceType = 'emergency_receipt';
            $stmt = $this->conn->prepare("INSERT INTO student_fee_credits
                (institution_id,session_id,student_id,emergency_receipt_id,source_type,source_id,source_reference,original_amount,available_amount,created_by)
                VALUES (?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param('iiiisisddi', $this->institutionId, $receiptSessionId, $studentId, $receiptId, $sourceType, $receiptId, $code, $amount, $amount, $this->actorUserId);
            $stmt->execute(); $creditId=(int)$this->conn->insert_id; $stmt->close();
            $posting = $daybook->postVoucher('CRV',$receivedDate,[
                ['account_id'=>(int)$cash['id'],'debit'=>$amount,'credit'=>0,'description'=>"Emergency receipt {$code}"],
                ['account_id'=>(int)$advance['id'],'debit'=>0,'credit'=>$amount,'description'=>"Student advance {$roll} / {$code}"]
            ],"Emergency cash receipt {$code} for {$student['name']} ({$roll})",$this->actorUserId,'emergency_receipt',$receiptId,false);
            if (empty($posting['success'])) throw new RuntimeException($posting['message'] ?? 'Unable to post receipt to the accounting daybook.');
            if (!$this->audit('EMERGENCY_RECEIPT_RECONCILED','emergency_receipt',$receiptId,'Emergency receipt reconciled to a student advance.',['receipt_code'=>$code,'student_id'=>$studentId,'amount'=>$amount,'credit_id'=>$creditId])) throw new RuntimeException('Receipt was not reconciled because audit evidence was unavailable.');
            $this->conn->commit();
            try {
                $application = $targetKind === 'unapplied'
                    ? ['status'=>'retained','message'=>'Operator explicitly retained this payment as unapplied credit.']
                    : (count($targetIds) > 1
                        ? $this->autoApplyCreditToInvoices($creditId,$receivedDate,$institution,$actorEmail,$targetIds)
                        : $this->autoApplyCredit($creditId, $receivedDate, $institution, $actorEmail,$targetKind,$targetId));
            } catch (Throwable $applicationError) {
                error_log('Emergency receipt credit auto-application deferred: ' . $applicationError->getMessage());
                $application = ['status'=>'retained','message'=>'The verified cash is safe as student credit, but automatic fee linking could not be completed.'];
            }
            $this->recordAllocationOutcome($creditId,(string)($application['message'] ?? ''));
            if (($application['status'] ?? '') === 'success') {
                $allocationCount=count($application['allocations'] ?? []);
                $message=$allocationCount > 1
                    ? "Receipt reconciled and applied across {$allocationCount} official vouchers."
                    : "Receipt reconciled and connected to official voucher {$application['consumer_number']}.";
                return ['status'=>'success','message'=>$message,'credit_id'=>$creditId,'application'=>$application];
            }
            $reason=trim((string)($application['message'] ?? 'Automatic fee linking was not completed.'));
            return ['status'=>'success','message'=>'Receipt reconciled and the cash is safe as unapplied student credit. '.$reason,'credit_id'=>$creditId,'application'=>$application];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return $this->error($e->getMessage());
        }
    }

    public function creditOptions(int $creditId): array {
        $stmt = $this->conn->prepare("SELECT c.id,c.student_id,c.session_id,c.available_amount,c.status,c.source_type,
                COALESCE(r.receipt_code,sp.external_reference,c.source_reference) receipt_code,
                COALESCE(r.received_date,sp.original_paid_date,DATE(c.created_at)) received_date,
                COALESCE(NULLIF(r.payer_name,''),s.name) payer_name,
                COALESCE(NULLIF(r.payer_relationship,''),'student') payer_relationship,
                r.payer_cnic,r.payer_phone,r.payer_signature_ref,s.name student_name,s.roll_no
            FROM student_fee_credits c
            LEFT JOIN emergency_receipts r ON r.id=c.emergency_receipt_id AND r.institution_id=c.institution_id
            LEFT JOIN fee_payment_suspense sp ON c.source_type='bank_suspense' AND sp.id=c.source_id AND sp.institution_id=c.institution_id
            JOIN students s ON s.id=c.student_id AND s.institution_id=c.institution_id
            WHERE c.id=? AND c.institution_id=? LIMIT 1");
        $stmt->bind_param('ii', $creditId, $this->institutionId);
        $stmt->execute(); $credit = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$credit || !in_array((string)$credit['status'], ['open','partial'], true) || (float)$credit['available_amount'] <= 0) return $this->error('Student credit is unavailable.');
        $stmt = $this->conn->prepare("SELECT id,consumer_number,title,due_date,total_amount,paid_amount,(total_amount-paid_amount) outstanding
            FROM fee_invoices WHERE institution_id=? AND student_id=? AND session_id=?
              AND status IN ('unpaid','partial','overdue') AND total_amount>paid_amount
            ORDER BY due_date,id");
        $studentId=(int)$credit['student_id']; $sessionId=(int)$credit['session_id'];
        $stmt->bind_param('iii',$this->institutionId,$studentId,$sessionId);
        $stmt->execute(); $invoices=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return ['status'=>'success','credit'=>$credit,'invoices'=>$invoices];
    }

    public function applyCreditToInvoice(int $creditId, int $invoiceId, float $amount, array $institution, string $actorEmail): array {
        $options=$this->creditOptions($creditId);
        if (($options['status'] ?? '') !== 'success') return $options;
        $selected=null;
        foreach ($options['invoices'] as $invoice) if ((int)$invoice['id'] === $invoiceId) { $selected=$invoice; break; }
        if (!$selected) return $this->error('Select an outstanding invoice belonging to this student and session.');
        $maximum=min((float)$options['credit']['available_amount'],(float)$selected['outstanding']);
        $amount=round($amount,2);
        if ($amount <= 0 || $amount > $maximum + 0.009) return $this->error('Amount exceeds the selected invoice or available credit balance.');
        $result=(new FeePaymentService($this->conn,$this->institutionId,$this->sessionId,$this->timezone))->recordPayment(
            $invoiceId,$amount,'student_credit',$this->actorUserId,$actorEmail,$institution,
            (string)$options['credit']['received_date'],'Manually allocated from student credit '.$options['credit']['receipt_code'],false,null,$creditId,
            ['name'=>$options['credit']['payer_name'],'relationship'=>$options['credit']['payer_relationship'],'cnic'=>$options['credit']['payer_cnic'],'phone'=>$options['credit']['payer_phone'],'signature_ref'=>$options['credit']['payer_signature_ref']]
        );
        if (($result['status'] ?? '') !== 'success') return $result;
        $this->recordAllocationOutcome($creditId,'Credit was manually allocated to an official invoice.');
        $result['message']='Student credit was allocated to the selected official invoice.';
        return $result;
    }

    public function retryCredit(int $creditId, array $institution, string $actorEmail): array {
        $options=$this->creditOptions($creditId);
        if (($options['status'] ?? '') !== 'success') return $options;
        $result=$this->autoApplyCredit($creditId,(string)$options['credit']['received_date'],$institution,$actorEmail);
        $this->recordAllocationOutcome($creditId,(string)($result['message'] ?? ''));
        if (($result['status'] ?? '') === 'success') $result['message']='Student credit was linked to an official fee invoice.';
        return $result;
    }

    public function retryCreditByReceiptCode(string $receiptCode, array $institution, string $actorEmail): array {
        $receiptCode=strtoupper(trim($receiptCode));
        if (!preg_match('/^F-\d{5,}$/',$receiptCode)) return $this->error('Enter a valid emergency voucher number.');
        $stmt=$this->conn->prepare("SELECT r.status receipt_status,c.id credit_id,c.session_id,c.status credit_status,c.available_amount
            FROM emergency_receipts r
            LEFT JOIN student_fee_credits c ON c.emergency_receipt_id=r.id AND c.institution_id=r.institution_id
            WHERE r.institution_id=? AND r.receipt_code=? LIMIT 1");
        $stmt->bind_param('is',$this->institutionId,$receiptCode); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$row) return $this->error('Emergency voucher was not found.');
        if (($row['receipt_status'] ?? '') !== 'reconciled') return $this->error('Reconcile this emergency voucher first using its validation code and student roll number.');
        if ((int)($row['session_id'] ?? 0) !== (int)$this->sessionId) return $this->error('Switch to the emergency voucher academic session before linking it.');
        if ((int)($row['credit_id'] ?? 0) <= 0 || !in_array((string)($row['credit_status'] ?? ''),['open','partial'],true) || (float)($row['available_amount'] ?? 0) <= 0) {
            return $this->error('This emergency voucher has no unapplied credit available.');
        }
        return $this->retryCredit((int)$row['credit_id'],$institution,$actorEmail);
    }

    public function reassignCredit(int $creditId, string $rollNo, string $actorEmail): array {
        $student=$this->findStudent(trim($rollNo));
        if (!$student) return $this->error('No active student admission matches this roll number in the voucher session.');
        try {
            $this->conn->begin_transaction();
            $stmt=$this->conn->prepare("SELECT c.student_id,c.session_id,c.status,c.available_amount,c.emergency_receipt_id,r.receipt_code
                FROM student_fee_credits c JOIN emergency_receipts r ON r.id=c.emergency_receipt_id AND r.institution_id=c.institution_id
                WHERE c.id=? AND c.institution_id=? FOR UPDATE");
            $stmt->bind_param('ii',$creditId,$this->institutionId); $stmt->execute(); $credit=$stmt->get_result()->fetch_assoc(); $stmt->close();
            if (!$credit || !in_array((string)$credit['status'],['open','partial'],true) || (float)$credit['available_amount'] <= 0) throw new DomainException('Student credit is unavailable.');
            if ((int)$credit['session_id'] !== (int)$this->sessionId) throw new DomainException('Switch to the voucher academic session before reassigning it.');
            $stmt=$this->conn->prepare("SELECT COUNT(*) FROM student_fee_credit_applications WHERE institution_id=? AND credit_id=? AND reversed_at IS NULL");
            $stmt->bind_param('ii',$this->institutionId,$creditId); $stmt->execute(); $applied=(int)$stmt->get_result()->fetch_column(); $stmt->close();
            if ($applied > 0) throw new DomainException('This credit already has active invoice applications. Void those payments before changing the student.');
            $newStudentId=(int)$student['id']; $receiptId=(int)$credit['emergency_receipt_id']; $newRoll=(string)$student['roll_no'];
            $stmt=$this->conn->prepare("UPDATE student_fee_credits SET student_id=?,allocation_state='pending',allocation_message='Student corrected; fee allocation must be retried.',allocation_attempted_at=NOW() WHERE id=? AND institution_id=?");
            $stmt->bind_param('iii',$newStudentId,$creditId,$this->institutionId); $stmt->execute(); if ($stmt->affected_rows !== 1) throw new RuntimeException('Unable to reassign the student credit.'); $stmt->close();
            $stmt=$this->conn->prepare("UPDATE emergency_receipts SET student_id=?,handwritten_roll_no=? WHERE id=? AND institution_id=? AND status='reconciled'");
            $stmt->bind_param('isii',$newStudentId,$newRoll,$receiptId,$this->institutionId); $stmt->execute(); if ($stmt->affected_rows !== 1) throw new RuntimeException('Unable to reassign the emergency receipt.'); $stmt->close();
            if (!$this->audit('STUDENT_FEE_CREDIT_REASSIGNED','student_fee_credit',$creditId,'Unapplied emergency credit reassigned to the correct student.',['receipt_code'=>$credit['receipt_code'],'old_student_id'=>(int)$credit['student_id'],'new_student_id'=>$newStudentId,'actor'=>$actorEmail])) throw new RuntimeException('Reassignment was blocked because audit evidence was unavailable.');
            $this->conn->commit();
            return ['status'=>'success','message'=>'Emergency voucher credit was reassigned to '.$student['name'].' ('.$newRoll.').'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return $this->error($e->getMessage());
        }
    }

    private function autoApplyCredit(int $creditId, string $receivedDate, array $institution, string $actorEmail, string $targetKind = '', int $targetId = 0, bool $continueAutomatically = true): array {
        $stmt = $this->conn->prepare("SELECT c.*,
                COALESCE(r.receipt_code,sp.external_reference,c.source_reference) receipt_code,
                COALESCE(NULLIF(r.payer_name,''),s.name) payer_name,
                COALESCE(NULLIF(r.payer_relationship,''),'student') payer_relationship,
                r.payer_cnic,r.payer_phone,r.payer_signature_ref
            FROM student_fee_credits c
            LEFT JOIN emergency_receipts r ON r.id=c.emergency_receipt_id AND r.institution_id=c.institution_id
            LEFT JOIN fee_payment_suspense sp ON c.source_type='bank_suspense' AND sp.id=c.source_id AND sp.institution_id=c.institution_id
            JOIN students s ON s.id=c.student_id AND s.institution_id=c.institution_id
            WHERE c.id=? AND c.institution_id=? LIMIT 1");
        $stmt->bind_param('ii', $creditId, $this->institutionId);
        $stmt->execute(); $credit=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$credit || (float)$credit['available_amount'] <= 0) return $this->error('Student credit is unavailable.');
        $studentId=(int)$credit['student_id']; $sessionId=(int)$credit['session_id'];

        if ($targetKind === 'invoice' && $targetId > 0) {
            $stmt=$this->conn->prepare("SELECT id,fee_assignment_id,consumer_number FROM fee_invoices WHERE id=? AND institution_id=? AND student_id=? AND session_id=? AND status IN ('unpaid','partial','overdue') AND total_amount>paid_amount LIMIT 1");
            $stmt->bind_param('iiii',$targetId,$this->institutionId,$studentId,$sessionId);
        } elseif ($targetKind === 'assignment' && $targetId > 0) {
            $stmt=$this->conn->prepare("SELECT id,fee_assignment_id,consumer_number FROM fee_invoices WHERE institution_id=? AND student_id=? AND session_id=? AND fee_assignment_id=? AND status IN ('unpaid','partial','overdue') AND total_amount>paid_amount ORDER BY due_date,id LIMIT 1");
            $stmt->bind_param('iiii',$this->institutionId,$studentId,$sessionId,$targetId);
        } else {
            $stmt=$this->conn->prepare("SELECT id,fee_assignment_id,consumer_number FROM fee_invoices WHERE institution_id=? AND student_id=? AND session_id=? AND status IN ('unpaid','partial','overdue') AND total_amount>paid_amount ORDER BY (fee_assignment_id IS NOT NULL) DESC,due_date,id LIMIT 1");
            $stmt->bind_param('iii',$this->institutionId,$studentId,$sessionId);
        }
        $stmt->execute(); $invoice=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if ($targetKind === 'invoice' && !$invoice) return ['status'=>'retained','message'=>'The selected official invoice is no longer payable. Choose another target.'];

        $assignmentId=(int)($invoice['fee_assignment_id'] ?? 0);
        if ($targetKind === 'assignment') $assignmentId=$targetId;
        if (!$invoice) {
            $assignmentFilter=$targetKind === 'assignment' ? ' AND a.id=?' : '';
            $stmt=$this->conn->prepare("SELECT a.id,a.billing_mode,a.next_due_date
                FROM student_fee_plan_assignments a
                WHERE a.institution_id=? AND a.student_id=? AND a.session_id=? AND a.status='active'
                  AND a.contract_net_amount IS NOT NULL
                  AND a.contract_net_amount > (
                      COALESCE((SELECT SUM(i.total_amount) FROM fee_invoices i WHERE i.institution_id=a.institution_id AND i.fee_assignment_id=a.id AND i.status NOT IN ('cancelled','exempted')),0)
                      + COALESCE((SELECT SUM(fii.amount-fii.discount_amount)
                          FROM fee_invoice_items fii
                          JOIN fee_invoices legacy ON legacy.id=fii.invoice_id AND legacy.institution_id=fii.institution_id
                          WHERE fii.institution_id=a.institution_id AND fii.fee_assignment_id=a.id
                            AND legacy.fee_assignment_id IS NULL AND legacy.status NOT IN ('cancelled','exempted')),0)
                  )
                  {$assignmentFilter} ORDER BY a.id LIMIT 1");
            if ($targetKind === 'assignment') $stmt->bind_param('iiii',$this->institutionId,$studentId,$sessionId,$targetId);
            else $stmt->bind_param('iii',$this->institutionId,$studentId,$sessionId);
            $stmt->execute(); $assignment=$stmt->get_result()->fetch_assoc(); $stmt->close();
            if ($assignment) {
                $assignmentId=(int)$assignment['id'];
                $dueDate=(string)($assignment['next_due_date'] ?? '');
                if ($dueDate==='') $dueDate=$receivedDate;
                $mode=(string)$assignment['billing_mode']==='installments' ? 'scheduled' : 'remaining';
                $created=(new FeeInvoiceService($this->conn,$this->institutionId,$this->sessionId,$this->timezone))->createAssignmentCharge($studentId,$assignmentId,$mode,0.0,$dueDate,$this->actorUserId,$actorEmail,$institution,null,false);
                if (($created['status'] ?? '')!=='success') return ['status'=>'retained','message'=>$created['message'] ?? 'Approved fee could not be issued.'];
                $createdInvoiceId = (int)$created['invoice_id'];
                $issuedAt = $receivedDate . ' 00:00:00';
                $issueStmt = $this->conn->prepare("UPDATE fee_invoices SET issued_at=? WHERE id=? AND institution_id=?");
                if (!$issueStmt) throw new RuntimeException('Unable to preserve the emergency voucher issue date.');
                $issueStmt->bind_param('sii', $issuedAt, $createdInvoiceId, $this->institutionId);
                if (!$issueStmt->execute() || $issueStmt->affected_rows !== 1) {
                    $issueStmt->close();
                    throw new RuntimeException('Unable to preserve the emergency voucher issue date.');
                }
                $issueStmt->close();
                $invoice=['id'=>$createdInvoiceId,'fee_assignment_id'=>$assignmentId,'consumer_number'=>$created['consumer_number'] ?? null];
            }
        }
        if (!$invoice) return ['status'=>'retained','message'=>'No approved payable fee exists.'];

        if ($targetKind !== '') {
            $stmt=$this->conn->prepare("SELECT GREATEST(0,total_amount-paid_amount) FROM fee_invoices WHERE id=? AND institution_id=? AND student_id=? LIMIT 1");
            $selectedInvoiceId=(int)$invoice['id']; $stmt->bind_param('iii',$selectedInvoiceId,$this->institutionId,$studentId);
        } else {
            $stmt=$this->conn->prepare("SELECT COALESCE(SUM(total_amount-paid_amount),0) FROM fee_invoices WHERE institution_id=? AND student_id=? AND session_id=? AND status IN ('unpaid','partial','overdue') AND total_amount>paid_amount");
            $stmt->bind_param('iii',$this->institutionId,$studentId,$sessionId);
        }
        $stmt->execute(); $outstanding=(float)$stmt->get_result()->fetch_column(); $stmt->close();
        $unbilled=0.0;
        if ($assignmentId>0 && $targetKind === '') {
            $stmt=$this->conn->prepare("SELECT GREATEST(0,a.contract_net_amount
                - COALESCE((SELECT SUM(i.total_amount) FROM fee_invoices i WHERE i.institution_id=a.institution_id AND i.fee_assignment_id=a.id AND i.status NOT IN ('cancelled','exempted')),0)
                - COALESCE((SELECT SUM(fii.amount-fii.discount_amount)
                    FROM fee_invoice_items fii
                    JOIN fee_invoices legacy ON legacy.id=fii.invoice_id AND legacy.institution_id=fii.institution_id
                    WHERE fii.institution_id=a.institution_id AND fii.fee_assignment_id=a.id
                      AND legacy.fee_assignment_id IS NULL AND legacy.status NOT IN ('cancelled','exempted')),0)
            ) unbilled FROM student_fee_plan_assignments a WHERE a.id=? AND a.institution_id=? AND a.student_id=? LIMIT 1");
            $stmt->bind_param('iii',$assignmentId,$this->institutionId,$studentId); $stmt->execute(); $unbilled=(float)($stmt->get_result()->fetch_column() ?: 0); $stmt->close();
        }
        $applyAmount=round(min((float)$credit['available_amount'],$outstanding+$unbilled),2);
        if ($applyAmount<=0) return ['status'=>'retained','message'=>'No approved payable fee exists.'];
        $payment=(new FeePaymentService($this->conn,$this->institutionId,$this->sessionId,$this->timezone))->recordPayment((int)$invoice['id'],$applyAmount,'student_credit',$this->actorUserId,$actorEmail,$institution,$receivedDate,'Applied from student credit '.$credit['receipt_code'],$targetKind === '',null,$creditId,['name'=>$credit['payer_name'],'relationship'=>$credit['payer_relationship'],'cnic'=>$credit['payer_cnic'],'phone'=>$credit['payer_phone'],'signature_ref'=>$credit['payer_signature_ref']]);
        if (($payment['status'] ?? '')!=='success') return ['status'=>'retained','message'=>$payment['message'] ?? 'Credit remains unapplied.'];
        $stmt=$this->conn->prepare("SELECT consumer_number FROM fee_invoices WHERE id=? AND institution_id=? LIMIT 1");
        $invoiceId=(int)$invoice['id']; $stmt->bind_param('ii',$invoiceId,$this->institutionId); $stmt->execute(); $consumer=(string)($stmt->get_result()->fetch_column() ?: ('#'.$invoiceId)); $stmt->close();
        $paymentIds=array_values(array_unique(array_map('intval',$payment['payment_ids'] ?? [])));
        $allocations=$payment['allocations'] ?? [];
        if ($continueAutomatically && in_array($targetKind,['','invoice','assignment'],true)) {
            $stmt=$this->conn->prepare("SELECT available_amount FROM student_fee_credits WHERE id=? AND institution_id=? LIMIT 1");
            $stmt->bind_param('ii',$creditId,$this->institutionId); $stmt->execute(); $remaining=(float)$stmt->get_result()->fetch_column(); $stmt->close();
            if ($remaining > 0.009) {
                $continueKind=$targetKind === 'assignment' || ($targetKind === 'invoice' && $assignmentId>0) ? 'assignment' : ($targetKind === '' ? '' : 'unapplied');
                $continued=$continueKind === 'unapplied' ? ['status'=>'retained']
                    : $this->autoApplyCredit($creditId,$receivedDate,$institution,$actorEmail,$continueKind,$continueKind === 'assignment' ? $assignmentId : 0);
                if (($continued['status'] ?? '') === 'success') {
                    $paymentIds=array_values(array_unique(array_merge($paymentIds,array_map('intval',$continued['payment_ids'] ?? []))));
                    $allocations=array_merge($allocations,$continued['allocations'] ?? []);
                }
            }
        }
        return ['status'=>'success','consumer_number'=>$consumer,'invoice_id'=>$invoiceId,'payment_ids'=>$paymentIds,'allocations'=>$allocations];
    }

    private function autoApplyCreditToInvoices(int $creditId, string $receivedDate, array $institution, string $actorEmail, array $invoiceIds): array {
        $combined=null;
        foreach ($invoiceIds as $invoiceId) {
            $stmt=$this->conn->prepare("SELECT available_amount FROM student_fee_credits WHERE id=? AND institution_id=? LIMIT 1");
            $stmt->bind_param('ii',$creditId,$this->institutionId); $stmt->execute(); $remaining=(float)$stmt->get_result()->fetch_column(); $stmt->close();
            if ($remaining <= 0.009) break;
            $result=$this->autoApplyCredit($creditId,$receivedDate,$institution,$actorEmail,'invoice',(int)$invoiceId,false);
            if (($result['status'] ?? '') !== 'success') {
                if ($combined === null) return $result;
                $combined['status']='retained';
                $combined['message']='Some selected vouchers were paid, but the remaining credit was retained. '.trim((string)($result['message'] ?? 'A selected voucher could not accept the payment.'));
                return $combined;
            }
            if ($combined === null) $combined=$result;
            else {
                $combined['payment_ids']=array_values(array_unique(array_merge($combined['payment_ids'] ?? [],$result['payment_ids'] ?? [])));
                $combined['allocations']=array_merge($combined['allocations'] ?? [],$result['allocations'] ?? []);
            }
        }
        if ($combined === null) return ['status'=>'retained','message'=>'No selected voucher could accept this credit.'];
        $continued=$this->autoApplyCredit($creditId,$receivedDate,$institution,$actorEmail);
        if (($continued['status'] ?? '') === 'success') {
            $combined['payment_ids']=array_values(array_unique(array_merge($combined['payment_ids'] ?? [],$continued['payment_ids'] ?? [])));
            $combined['allocations']=array_merge($combined['allocations'] ?? [],$continued['allocations'] ?? []);
        }
        return $combined;
    }

    private function recordAllocationOutcome(int $creditId, string $message): void {
        $message=mb_substr(trim($message),0,500);
        $stmt=$this->conn->prepare("UPDATE student_fee_credits
            SET allocation_state=CASE WHEN available_amount<=0.009 THEN 'applied' ELSE ? END,
                allocation_message=?,allocation_attempted_at=NOW()
            WHERE id=? AND institution_id=?");
        if (!$stmt) { error_log('Unable to prepare emergency-credit allocation state update.'); return; }
        $state='attention';
        $stmt->bind_param('ssii',$state,$message,$creditId,$this->institutionId);
        if (!$stmt->execute() || $stmt->affected_rows !== 1) error_log('Unable to preserve emergency-credit allocation state for credit #'.$creditId.'.');
        $stmt->close();
    }

    public function batchForPrint(int $batchId): ?array {
        $stmt=$this->conn->prepare("SELECT b.*,s.name session_name FROM emergency_receipt_batches b LEFT JOIN academic_sessions s ON s.id=b.session_id AND s.institution_id=b.institution_id WHERE b.id=? AND b.institution_id=? LIMIT 1");
        $stmt->bind_param('ii',$batchId,$this->institutionId); $stmt->execute(); $batch=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$batch) return null;
        $stmt=$this->conn->prepare("SELECT receipt_code,verification_code,status FROM emergency_receipts WHERE batch_id=? AND institution_id=? AND status='available' ORDER BY id");
        $stmt->bind_param('ii',$batchId,$this->institutionId); $stmt->execute(); $batch['receipts']=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $batch;
    }

    public function authorizeBatchPrint(int $batchId): array {
        if ($batchId <= 0) return $this->error('Batch not found.');
        try {
            $this->conn->begin_transaction();
            $stmt = $this->conn->prepare("SELECT id,batch_code,printed_at FROM emergency_receipt_batches WHERE id=? AND institution_id=? FOR UPDATE");
            $stmt->bind_param('ii', $batchId, $this->institutionId);
            $stmt->execute(); $batch = $stmt->get_result()->fetch_assoc(); $stmt->close();
            if (!$batch) throw new DomainException('Batch not found.');
            $stmt = $this->conn->prepare("SELECT COUNT(*) FROM emergency_receipts WHERE batch_id=? AND institution_id=? AND status='available'");
            $stmt->bind_param('ii', $batchId, $this->institutionId);
            $stmt->execute(); $availableCount = (int)$stmt->get_result()->fetch_column(); $stmt->close();
            if ($availableCount < 1) throw new DomainException('No available vouchers remain in this batch. Reconciled, lost, and void vouchers cannot be reprinted.');
            $isReprint = !empty($batch['printed_at']);
            if (!$isReprint) {
                $stmt = $this->conn->prepare("UPDATE emergency_receipt_batches SET printed_at=NOW() WHERE id=? AND institution_id=? AND printed_at IS NULL");
                $stmt->bind_param('ii', $batchId, $this->institutionId);
                $stmt->execute();
                if ($stmt->affected_rows !== 1) throw new RuntimeException('The batch print state changed. Reload and retry.');
                $stmt->close();
            }
            $summary = $isReprint
                ? 'Controlled emergency receipt batch reprinted from batch history.'
                : 'Controlled emergency receipt batch printed for the first time.';
            if (!$this->audit('EMERGENCY_RECEIPT_BATCH_PRINTED', 'emergency_receipt_batch', $batchId, $summary, [
                'batch_code'=>(string)$batch['batch_code'],
                'print_type'=>$isReprint ? 'reprint' : 'initial',
                'original_printed_at'=>$batch['printed_at'] ?: null,
            ])) {
                throw new RuntimeException('Printing was blocked because audit evidence was unavailable.');
            }
            $this->conn->commit();
            return ['status'=>'success','reprint'=>$isReprint];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return $this->error($e->getMessage());
        }
    }

    private function findStudent(string $reference): ?array {
        $reference=trim($reference);
        if ($reference === '' || !$this->sessionId) return null;
        $stmt=$this->conn->prepare("SELECT s.id,s.name,s.roll_no,s.father_name,s.class_name,s.shift,i.id matched_invoice_id
            FROM fee_invoices i
            JOIN students s ON s.id=i.student_id AND s.institution_id=i.institution_id
            JOIN student_admissions a ON a.institution_id=s.institution_id AND a.student_id=s.id AND a.academic_session_id=s.session_id
            WHERE i.institution_id=? AND i.session_id=? AND i.consumer_number=?
              AND i.status IN ('unpaid','partial','overdue') AND i.total_amount>i.paid_amount
              AND s.status IN ('pending_payment','pending_confirmation','active')
              AND a.status IN ('pending_payment','pending_confirmation','active') LIMIT 1");
        $stmt->bind_param('iis',$this->institutionId,$this->sessionId,$reference); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if ($row) return $row;
        $stmt=$this->conn->prepare("SELECT s.id,s.name,s.roll_no,s.father_name,s.class_name,s.shift,0 matched_invoice_id
            FROM students s JOIN student_admissions a ON a.institution_id=s.institution_id AND a.student_id=s.id AND a.academic_session_id=s.session_id
            WHERE s.institution_id=? AND s.session_id=?
              AND s.status IN ('pending_payment','pending_confirmation','active')
              AND a.status IN ('pending_payment','pending_confirmation','active')
              AND (s.roll_no=? OR a.provisional_reference=? OR a.admission_form_no=?)
            ORDER BY a.id DESC LIMIT 1");
        $stmt->bind_param('iisss',$this->institutionId,$this->sessionId,$reference,$reference,$reference); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
        return $row ?: null;
    }

    private function findCustodian(int $userId): ?array {
        if ($userId<=0) return null;
        $stmt=$this->conn->prepare("SELECT id,name,designation FROM users WHERE id=? AND institution_id=? AND blocked=0 AND role NOT IN ('student','parent') AND COALESCE(staff_status,'active')<>'left' LIMIT 1");
        $stmt->bind_param('ii',$userId,$this->institutionId); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
        return $row ?: null;
    }

    private function findAccount(string $code): ?array {
        $stmt=$this->conn->prepare("SELECT * FROM accounting_accounts WHERE institution_id=? AND account_code=? AND is_active=1 LIMIT 1");
        $stmt->bind_param('is',$this->institutionId,$code); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close(); return $row ?: null;
    }

    private static function normalizeFeePurposes(string|array $value): array {
        $allowed=['admission','tuition','examination','transport','library','other'];
        $values=is_array($value) ? $value : explode(',',$value);
        $purposes=[];
        foreach ($values as $purpose) {
            $purpose=strtolower(trim((string)$purpose));
            if ($purpose === '') continue;
            if (!in_array($purpose,$allowed,true)) throw new DomainException('Select valid handwritten fee purposes.');
            if (!in_array($purpose,$purposes,true)) $purposes[]=$purpose;
        }
        if (!$purposes) throw new DomainException('Select at least one handwritten fee purpose.');
        return $purposes;
    }

    private function audit(string $action, string $targetType, int $targetId, string $summary, array $metadata): bool {
        return (new AuditEventService($this->conn))->record(['institution_id'=>$this->institutionId,'actor_user_id'=>$this->actorUserId,'action_code'=>$action,'module'=>'finance','target_type'=>$targetType,'target_id'=>$targetId,'summary'=>$summary,'details'=>$summary,'metadata'=>$metadata,'severity'=>'warning','retention_class'=>'critical']);
    }

    private function error(string $message): array { return ['status'=>'error','message'=>$message]; }
}
