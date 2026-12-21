<?php

declare(strict_types=1);

require_once __DIR__ . '/PaymentMethodService.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/FeePaymentService.php';
require_once __DIR__ . '/PaymentChannelPolicyService.php';

/** Operator-presented bank evidence that is not money until a bank row verifies it. */
final class BankDepositClaimService
{
    public function __construct(
        private mysqli $conn,
        private int $institutionId,
        private ?int $activeSessionId = null,
        private ?DateTimeZone $timezone = null
    ) {
        if ($institutionId <= 0) throw new InvalidArgumentException('A valid institution scope is required.');
        $this->timezone ??= new DateTimeZone('Asia/Karachi');
    }

    public function create(array $input, int $actorId, string $actorEmail): array
    {
        $invoiceId = (int)($input['invoice_id'] ?? 0);
        $amount = round((float)($input['amount'] ?? 0), 2);
        $method = PaymentMethodService::normalize((string)($input['method'] ?? ''));
        $reference = mb_substr(trim((string)($input['reference'] ?? '')), 0, 100);
        $date = trim((string)($input['claim_date'] ?? ''));
        $requestKey = mb_substr(trim((string)($input['request_key'] ?? '')), 0, 96);
        $notes = mb_substr(trim((string)($input['notes'] ?? '')), 0, 500);
        if ($invoiceId <= 0 || $amount <= 0 || $amount > 10000000) return ['status'=>'error','message'=>'Enter a valid invoice and claimed amount.'];
        if (!PaymentMethodService::isAllowed($method) || !PaymentMethodService::isBankMethod($method)) return ['status'=>'error','message'=>'Deposit claims are only used for voucher and bank payment methods.'];
        if ($reference === '') return ['status'=>'error','message'=>'Enter the bank transaction, voucher, or deposit-slip reference.'];
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) return ['status'=>'error','message'=>'Enter a valid deposit date.'];
        if ($date > (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d')) return ['status'=>'error','message'=>'A deposit claim cannot use a future date.'];
        $referenceKey = mb_substr(mb_strtolower((string)preg_replace('/[^A-Za-z0-9]/u', '', $reference)), 0, 100);

        try {
            $this->conn->begin_transaction();
            $invoiceStmt = $this->conn->prepare("SELECT id,session_id,student_id,total_amount,paid_amount,status FROM fee_invoices WHERE id=? AND institution_id=? AND status<>'cancelled' FOR UPDATE");
            $invoiceStmt->bind_param('ii', $invoiceId, $this->institutionId);
            $invoiceStmt->execute();
            $invoice = $invoiceStmt->get_result()->fetch_assoc();
            $invoiceStmt->close();
            if (!$invoice) throw new DomainException('Invoice not found or access denied.');
            if ((float)$invoice['total_amount'] - (float)$invoice['paid_amount'] <= 0.004) throw new DomainException('This invoice is already fully paid. Review the bank credit in reconciliation instead.');

            if ($requestKey !== '') {
                $existing = $this->conn->prepare('SELECT id,status,invoice_id,student_id,claimed_amount,payment_method,deposit_reference,claim_date FROM fee_bank_deposit_claims WHERE institution_id=? AND request_key=? LIMIT 1');
                $existing->bind_param('is', $this->institutionId, $requestKey);
                $existing->execute();
                $prior = $existing->get_result()->fetch_assoc();
                $existing->close();
                if ($prior) {
                    if ((int)$prior['invoice_id'] !== $invoiceId || (int)$prior['student_id'] !== (int)$invoice['student_id']
                        || round((float)$prior['claimed_amount'], 2) !== $amount
                        || $prior['payment_method'] !== $method || $prior['deposit_reference'] !== $reference
                        || $prior['claim_date'] !== $date) {
                        throw new DomainException('This submission was already used for another deposit. Check bank reconciliation and reopen the correct invoice.');
                    }
                    $this->conn->rollback();
                    return ['status'=>'success','message'=>'This bank deposit claim was already submitted.','claim_id'=>(int)$prior['id'],'claim_status'=>(string)$prior['status']];
                }
            }

            $sessionId = (int)($invoice['session_id'] ?? $this->activeSessionId ?? 0);
            $studentId = (int)$invoice['student_id'];
            $insert = $this->conn->prepare("INSERT INTO fee_bank_deposit_claims
                (institution_id,session_id,invoice_id,student_id,claimed_amount,payment_method,deposit_reference,reference_key,claim_date,request_key,notes,created_by)
                VALUES (?,NULLIF(?,0),?,?,?,?,?,?,?,?,NULLIF(?,''),?)");
            $insert->bind_param('iiiidssssssi', $this->institutionId, $sessionId, $invoiceId, $studentId, $amount, $method, $reference, $referenceKey, $date, $requestKey, $notes, $actorId);
            if (!$insert->execute()) throw new RuntimeException('Unable to save the bank deposit claim.');
            $claimId = (int)$this->conn->insert_id;
            $insert->close();
            if (!logAdminAction($this->conn, $this->institutionId, $actorEmail, 'BANK_DEPOSIT_CLAIM_CREATED', "Created pending bank deposit claim #{$claimId} for invoice #{$invoiceId}; amount {$amount}; reference {$reference}")) {
                throw new RuntimeException('The bank deposit claim audit could not be recorded.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to confirm the bank deposit claim.');
            return ['status'=>'success','message'=>'Deposit claim saved as Verification Pending. The invoice remains unpaid until bank confirmation.','claim_id'=>$claimId,'claim_status'=>'pending'];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status'=>'error','message'=>$e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('[BankDepositClaimService::create] ' . $e->getMessage());
            return ['status'=>'error','message'=>'The bank deposit claim could not be saved.'];
        }
    }

    public function list(?string $status = null, int $limit = 25, int $offset = 0, ?string $search = null): array
    {
        $allowed = ['pending','verified','short','excess','rejected'];
        $status = in_array($status, $allowed, true) ? $status : null;
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $search = mb_substr(trim((string)$search), 0, 100);
        $where = ' WHERE c.institution_id=?'; $types='i'; $params=[$this->institutionId];
        if ($status !== null) { $where .= ' AND c.status=?'; $types .= 's'; $params[]=$status; }
        if ($search !== '') { $where .= ' AND (c.deposit_reference LIKE ? OR s.name LIKE ? OR s.roll_no LIKE ? OR i.consumer_number LIKE ?)'; $like='%'.$search.'%'; $types.='ssss'; array_push($params,$like,$like,$like,$like); }
        $from = ' FROM fee_bank_deposit_claims c JOIN fee_invoices i ON i.id=c.invoice_id AND i.institution_id=c.institution_id JOIN students s ON s.id=c.student_id AND s.institution_id=c.institution_id';
        $count=$this->conn->prepare('SELECT COUNT(*)'.$from.$where); $count->bind_param($types,...$params); $count->execute(); $total=(int)$count->get_result()->fetch_column(); $count->close();
        $stmt=$this->conn->prepare('SELECT c.*,i.consumer_number,i.title AS invoice_title,i.total_amount,i.paid_amount,i.status AS invoice_status,s.name AS student_name,s.roll_no'.$from.$where.' ORDER BY (c.status=\'pending\') DESC,c.created_at DESC LIMIT ? OFFSET ?');
        $queryTypes=$types.'ii'; $queryParams=array_merge($params,[$limit,$offset]); $stmt->bind_param($queryTypes,...$queryParams); $stmt->execute(); $rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return ['rows'=>$rows,'total'=>$total,'limit'=>$limit,'offset'=>$offset];
    }

    public function reject(int $claimId, string $reason, int $actorId, string $actorEmail): array
    {
        $reason=trim($reason);
        if ($claimId<=0 || mb_strlen($reason)<10 || mb_strlen($reason)>500) return ['status'=>'error','message'=>'Enter a rejection reason between 10 and 500 characters.'];
        try {
            $this->conn->begin_transaction();
            $stmt=$this->conn->prepare("UPDATE fee_bank_deposit_claims SET status='rejected',resolution_reason=?,resolved_by=?,resolved_at=NOW() WHERE id=? AND institution_id=? AND status='pending' AND bank_scroll_row_id IS NULL");
            $stmt->bind_param('siii',$reason,$actorId,$claimId,$this->institutionId); $stmt->execute(); $changed=$stmt->affected_rows===1; $stmt->close();
            if (!$changed) throw new DomainException('Only a pending claim without linked bank evidence can be rejected.');
            if (!logAdminAction($this->conn,$this->institutionId,$actorEmail,'BANK_DEPOSIT_CLAIM_REJECTED',"Rejected bank deposit claim #{$claimId}. Reason: {$reason}")) {
                throw new RuntimeException('The claim rejection audit could not be recorded.');
            }
            $this->conn->commit();
            return ['status'=>'success','message'=>'Deposit claim rejected. The invoice remains outstanding.'];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status'=>'error','message'=>$e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('[BankDepositClaimService::reject] '.$e->getMessage());
            return ['status'=>'error','message'=>'The deposit claim could not be rejected.'];
        }
    }

    /** Captured legacy bank payments that have no bank statement evidence in ScholarAIMS. */
    public function listUnverifiedCapturedPayments(?string $search = null, int $limit = 25, int $offset = 0): array
    {
        $search=mb_substr(trim((string)$search),0,100); $limit=max(1,min(100,$limit)); $offset=max(0,$offset);
        $where=" WHERE p.institution_id=? AND p.status='captured' AND p.payment_method IN ('voucher','bank_transfer') AND p.verification_source<>'direct_staff_confirmation' AND br.id IS NULL AND c.id IS NULL";
        $types='i'; $params=[$this->institutionId];
        if($search!==''){$where.=' AND (p.transaction_ref LIKE ? OR p.external_reference LIKE ? OR s.name LIKE ? OR s.roll_no LIKE ? OR i.consumer_number LIKE ?)';$like='%'.$search.'%';$types.='sssss';array_push($params,$like,$like,$like,$like,$like);}
        $from=' FROM fee_payments p JOIN fee_invoices i ON i.id=p.invoice_id AND i.institution_id=p.institution_id JOIN students s ON s.id=p.student_id AND s.institution_id=p.institution_id LEFT JOIN fee_bank_scroll_rows br ON br.institution_id=p.institution_id AND br.posted_payment_id=p.id LEFT JOIN fee_bank_deposit_claims c ON c.institution_id=p.institution_id AND c.posted_payment_id=p.id';
        $count=$this->conn->prepare('SELECT COUNT(*)'.$from.$where);$count->bind_param($types,...$params);$count->execute();$total=(int)$count->get_result()->fetch_column();$count->close();
        $stmt=$this->conn->prepare('SELECT p.id AS payment_id,p.invoice_id,p.student_id,p.amount,p.payment_method,p.transaction_ref,p.external_reference,p.payment_date,p.created_at,i.consumer_number,i.title AS invoice_title,s.name AS student_name,s.roll_no'.$from.$where.' ORDER BY p.payment_date DESC,p.id DESC LIMIT ? OFFSET ?');
        $queryTypes=$types.'ii';$queryParams=array_merge($params,[$limit,$offset]);$stmt->bind_param($queryTypes,...$queryParams);$stmt->execute();$rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
        return ['rows'=>$rows,'total'=>$total];
    }

    public function reverseUnverifiedCapturedPayment(int $paymentId, string $reason, int $actorId, string $actorEmail): array
    {
        $reason=trim($reason);
        if($paymentId<=0 || mb_strlen($reason)<10 || mb_strlen($reason)>500) return ['status'=>'error','message'=>'Enter a bank-confirmed reversal reason between 10 and 500 characters.'];
        $stmt=$this->conn->prepare("SELECT p.id FROM fee_payments p
            LEFT JOIN fee_bank_scroll_rows br ON br.institution_id=p.institution_id AND br.posted_payment_id=p.id
            LEFT JOIN fee_bank_deposit_claims c ON c.institution_id=p.institution_id AND c.posted_payment_id=p.id
            WHERE p.id=? AND p.institution_id=? AND p.status='captured' AND p.payment_method IN ('voucher','bank_transfer') AND br.id IS NULL AND c.id IS NULL LIMIT 1");
        $stmt->bind_param('ii',$paymentId,$this->institutionId);$stmt->execute();$eligible=(bool)$stmt->get_result()->fetch_assoc();$stmt->close();
        if(!$eligible) return ['status'=>'error','message'=>'Only an unverified captured bank payment with no statement link can be reversed here.'];
        return (new FeePaymentService($this->conn,$this->institutionId,$this->activeSessionId))->voidPayment($paymentId,$actorEmail,$actorId,'Bank reconciliation correction: '.$reason);
    }
}
