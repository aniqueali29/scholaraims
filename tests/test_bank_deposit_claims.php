<?php
declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require __DIR__ . '/../connection/db_config.php';
require __DIR__ . '/../includes/BankDepositClaimService.php';
require __DIR__ . '/../includes/BankReconciliationService.php';
require __DIR__ . '/../includes/FeeReportService.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';

$suffix = strtoupper(bin2hex(random_bytes(4)));
$prefix = "DEV_TEST_BANK_CLAIM_{$suffix}";
$failures = [];
$institutionId = $sessionId = $studentId = $userId = $feePlanId = $assignmentId = 0;
$expect = static function (bool $ok, string $message) use (&$failures): void { echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL; if (!$ok) $failures[]=$message; };

try {
    (require __DIR__ . '/../includes/migrations/list/m296_bank_deposit_claims.php')($conn);
    (require __DIR__ . '/../includes/migrations/list/m297_bank_scroll_allocations.php')($conn);
    (require __DIR__ . '/../includes/migrations/list/m303_bank_claim_relational_integrity.php')($conn);
    $email=strtolower($prefix).'@example.invalid';
    $stmt=$conn->prepare("INSERT INTO institutions (institution_name,email,approval_status) VALUES (?,?,'approved')"); $stmt->bind_param('ss',$prefix,$email); $stmt->execute(); $institutionId=(int)$conn->insert_id; $stmt->close();
    $sessionName=$prefix.'_SESSION'; $stmt=$conn->prepare('INSERT INTO academic_sessions (institution_id,name,session_name,is_active) VALUES (?,?,?,1)'); $stmt->bind_param('iss',$institutionId,$sessionName,$sessionName); $stmt->execute(); $sessionId=(int)$conn->insert_id; $stmt->close();
    $conn->query("UPDATE institutions SET active_session_id={$sessionId} WHERE id={$institutionId}");
    $username=strtolower($prefix); $password=password_hash('DEV_TEST_password',PASSWORD_DEFAULT); $stmt=$conn->prepare("INSERT INTO users (name,email,institution_id,password,username,role,permissions,is_verified) VALUES (?,?,?,?,?,'admin','all',1)"); $stmt->bind_param('ssiss',$prefix,$email,$institutionId,$password,$username); $stmt->execute(); $userId=(int)$conn->insert_id; $stmt->close();
    $conn->query("INSERT INTO academic_classes (institution_id,class_name,academic_year_no,sequence_no,is_active) VALUES ({$institutionId},'1st Year',1,1,1)");
    $roll=$prefix.'_ROLL'; $stmt=$conn->prepare("INSERT INTO students (institution_id,session_id,roll_no,name,class_name,section,status) VALUES (?,?,?,?,'1st Year','A','active')"); $stmt->bind_param('iiss',$institutionId,$sessionId,$roll,$prefix); $stmt->execute(); $studentId=(int)$conn->insert_id; $stmt->close();

    $invoiceIds=[]; $consumers=[];
    foreach (['EXACT','FAKE','SHORT','EXCESS','EXCESS_SLIP'] as $kind) {
        $consumer=$prefix.'_'.$kind; $stmt=$conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,title,due_date,issued_at,total_amount,paid_amount,status,consumer_number,created_at) VALUES (?,?,?,?,'2026-12-31','2026-11-01 09:00:00',2000,0,'unpaid',?,'2026-11-01 09:00:00')"); $title='Bank Claim Test '.$kind; $stmt->bind_param('iiiss',$institutionId,$sessionId,$studentId,$title,$consumer); if(!$stmt->execute()) throw new RuntimeException('Invoice fixture failed: '.$stmt->error); $invoiceIds[$kind]=(int)$conn->insert_id; $consumers[$kind]=$consumer; $stmt->close();
    }
    $orphanClaimAccepted=false;
    try {
        $stmt=$conn->prepare("INSERT INTO fee_bank_deposit_claims (institution_id,session_id,invoice_id,student_id,claimed_amount,payment_method,deposit_reference,reference_key,claim_date,status) VALUES (?,?,999999999,?,100,'voucher','DEV_TEST_ORPHAN','devtestorphan','2026-11-20','pending')");
        $stmt->bind_param('iii',$institutionId,$sessionId,$studentId); $orphanClaimAccepted=$stmt->execute(); $stmt->close();
    } catch (mysqli_sql_exception) {}
    $expect(!$orphanClaimAccepted,'Database constraints reject a bank claim whose invoice is outside the institution-owned graph.');
    $planName=$prefix.'_PLAN'; $stmt=$conn->prepare("INSERT INTO fee_plans (institution_id,name,plan_type,total_amount,session_id,is_active) VALUES (?,?,'tuition',4000,?,1)"); $stmt->bind_param('isi',$institutionId,$planName,$sessionId); $stmt->execute(); $feePlanId=(int)$conn->insert_id; $stmt->close();
    $stmt=$conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id,session_id,student_id,fee_plan_id,financial_purpose,billing_mode,installment_count,status) VALUES (?,?,?,?,'tuition','installment',2,'active')"); $stmt->bind_param('iiii',$institutionId,$sessionId,$studentId,$feePlanId); $stmt->execute(); $assignmentId=(int)$conn->insert_id; $stmt->close();
    $carryRun=$prefix.'_RUN';
    $conn->query("UPDATE fee_invoices SET fee_plan_id={$feePlanId},fee_assignment_id={$assignmentId},installment_no=1,installment_count=2,billing_period_key='installment:1',billing_run_key='{$carryRun}' WHERE id=".(int)$invoiceIds['SHORT']." AND institution_id={$institutionId}");
    $conn->query("UPDATE fee_invoices SET fee_plan_id={$feePlanId},fee_assignment_id={$assignmentId},installment_no=2,installment_count=2,billing_period_key='installment:2',billing_run_key='{$carryRun}' WHERE id=".(int)$invoiceIds['EXCESS']." AND institution_id={$institutionId}");
    $claims=new BankDepositClaimService($conn,$institutionId,$sessionId);
    $bank=new BankReconciliationService($conn,$institutionId,$sessionId,new DateTimeZone('Asia/Karachi'));
    $latestBankRow=static function(BankReconciliationService $service,int $batchId): array { $rows=$service->getRows($batchId); return $rows ? $rows[array_key_last($rows)] : []; };
    $makeClaim=static function(string $kind) use ($claims,$invoiceIds,$consumers,$userId,$email,$prefix): array { return $claims->create(['invoice_id'=>$invoiceIds[$kind],'amount'=>2000,'method'=>'voucher','reference'=>$consumers[$kind],'claim_date'=>'2026-11-20','request_key'=>$prefix.'_'.$kind,'notes'=>'DEV_TEST presented stamped deposit slip'],$userId,$email); };

    $exact=$makeClaim('EXACT');
    $retry=$makeClaim('EXACT');
    $expect(!empty($exact['claim_id']) && ($retry['claim_id'] ?? null) === $exact['claim_id'], 'Identical submission returns its original claim.');
    $changed=$claims->create(['invoice_id'=>$invoiceIds['FAKE'],'amount'=>2000,'method'=>'voucher','reference'=>$consumers['EXACT'],'claim_date'=>'2026-11-20','request_key'=>$prefix.'_EXACT'],$userId,$email);
    $expect(($changed['status']??'')==='error' && empty($changed['claim_id']), 'A different invoice cannot inherit a successful claim response.');
    $exactInvoice=$conn->query('SELECT paid_amount,status FROM fee_invoices WHERE id='.(int)$invoiceIds['EXACT'])->fetch_assoc();
    $expect(($exact['claim_status']??'')==='pending' && (float)$exactInvoice['paid_amount']===0.0 && $exactInvoice['status']!=='paid','A presented bank slip creates a pending claim and does not mark the invoice paid.');
    $batch=$bank->stageManual(['reference'=>$consumers['EXACT'],'amount'=>'2000','date'=>'2026-11-20','transaction_id'=>$prefix.'_TX_EXACT'],$userId,$email,'DEV_TEST_BANK'); $row=$latestBankRow($bank,(int)$batch['batch_id']);
    $linkedReject=$claims->reject((int)$exact['claim_id'],'DEV_TEST must not reject a claim after bank evidence is linked',$userId,$email);
    $expect(($linkedReject['status']??'')==='error','A claim with linked bank evidence cannot be rejected as a fake deposit.');
    $posted=$bank->post((int)$batch['batch_id'],[(int)$row['id']],$userId,$email,['id'=>$institutionId,'institution_name'=>$prefix]);
    $exactState=$conn->query('SELECT status,verified_amount,difference_amount,posted_payment_id FROM fee_bank_deposit_claims WHERE id='.(int)$exact['claim_id'])->fetch_assoc();
    $expect(($posted['status']??'')==='success' && ($exactState['status']??'')==='verified' && (float)$exactState['difference_amount']===0.0 && (int)$exactState['posted_payment_id']>0,'Exact bank evidence converts the claim into one captured payment.');

    $fake=$makeClaim('FAKE'); $rejected=$claims->reject((int)$fake['claim_id'],'DEV_TEST bank confirmed that no deposit exists',$userId,$email); $fakeInvoice=$conn->query('SELECT paid_amount FROM fee_invoices WHERE id='.(int)$invoiceIds['FAKE'])->fetch_column();
    $expect(($rejected['status']??'')==='success' && (float)$fakeInvoice===0.0,'A fake claim can be rejected while the invoice remains fully outstanding.');
    $bulkBank=(new FeeInvoiceService($conn,$institutionId,$sessionId,new DateTimeZone('Asia/Karachi')))->bulkMarkPaid([$invoiceIds['FAKE']],$userId,$email,['id'=>$institutionId,'institution_name'=>$prefix],'voucher','2026-11-20','DEV_TEST must remain pending',$prefix.'_BULK_BANK',['name'=>$prefix,'relationship'=>'student']);
    $expect(($bulkBank['status']??'')==='error' && str_contains((string)($bulkBank['message']??''),'verification'),'Bulk collection cannot capture a voucher or bank payment before reconciliation.');

    $short=$makeClaim('SHORT'); $batch=$bank->stageManual(['reference'=>$consumers['SHORT'],'amount'=>'1000','date'=>'2026-11-20','transaction_id'=>$prefix.'_TX_SHORT'],$userId,$email,'DEV_TEST_BANK'); $row=$latestBankRow($bank,(int)$batch['batch_id']); $bank->post((int)$batch['batch_id'],[(int)$row['id']],$userId,$email,['id'=>$institutionId,'institution_name'=>$prefix]); $shortState=$conn->query('SELECT status,verified_amount,difference_amount FROM fee_bank_deposit_claims WHERE id='.(int)$short['claim_id'])->fetch_assoc(); $shortInvoice=$conn->query('SELECT paid_amount,status FROM fee_invoices WHERE id='.(int)$invoiceIds['SHORT'])->fetch_assoc();
    $expect(($shortState['status']??'')==='short' && (float)$shortState['verified_amount']===1000.0 && (float)$shortInvoice['paid_amount']===1000.0 && $shortInvoice['status']==='partial','A short bank deposit posts only the verified amount and leaves the remaining invoice balance due.');

    $excess=$claims->create(['invoice_id'=>$invoiceIds['EXCESS'],'amount'=>4000,'method'=>'voucher','reference'=>$consumers['EXCESS'],'claim_date'=>'2026-11-20','request_key'=>$prefix.'_EXCESS','notes'=>'DEV_TEST carry-forward excess claim'],$userId,$email); $batch=$bank->stageManual(['reference'=>$consumers['EXCESS'],'amount'=>'4000','date'=>'2026-11-20','transaction_id'=>$prefix.'_TX_EXCESS'],$userId,$email,'DEV_TEST_BANK'); $row=$latestBankRow($bank,(int)$batch['batch_id']); $excessState=$conn->query('SELECT status,verified_amount,difference_amount FROM fee_bank_deposit_claims WHERE id='.(int)$excess['claim_id'])->fetch_assoc();
    $expect(($row['match_status']??'')==='unmatched' && !empty($row['suspense_id']) && ($excessState['status']??'')==='excess' && (float)$excessState['difference_amount']===1000.0,'An excess bank deposit is compared with the full carry-forward payable and its PKR 1,000 difference is explicit.');
    $split=$bank->resolveSuspenseSplit((int)$row['suspense_id'],$consumers['EXCESS'],'2026-11-20','DEV_TEST apply invoice amount and retain only excess credit',$userId,$email,['id'=>$institutionId,'institution_name'=>$prefix]);
    $allocations=$conn->query('SELECT allocation_type,amount FROM fee_bank_scroll_allocations WHERE institution_id='.$institutionId.' AND bank_scroll_row_id='.(int)$row['id'].' ORDER BY allocation_type')->fetch_all(MYSQLI_ASSOC);
    $excessInvoice=$conn->query('SELECT paid_amount,status FROM fee_invoices WHERE id='.(int)$invoiceIds['EXCESS'])->fetch_assoc();
    $shortAfterSplit=$conn->query('SELECT paid_amount,status FROM fee_invoices WHERE id='.(int)$invoiceIds['SHORT'])->fetch_assoc();
    $expect(($split['status']??'')==='success' && (float)$shortAfterSplit['paid_amount']===2000.0 && $shortAfterSplit['status']==='paid' && (float)$excessInvoice['paid_amount']===2000.0 && $excessInvoice['status']==='paid' && (float)($split['applied_amount']??0)===3000.0 && (float)($split['credit_amount']??0)===1000.0 && count($allocations)===2,'The PKR 4,000 bank row pays the PKR 3,000 carry-forward balance and retains only PKR 1,000 as student credit.');
    $splitPaymentId=(int)($split['payment_id']??0); $paymentService=new FeePaymentService($conn,$institutionId,$sessionId,new DateTimeZone('Asia/Karachi'));
    $blockedSplitVoid=$paymentService->voidPayment($splitPaymentId,$email,$userId,'DEV_TEST must preserve split reconciliation');
    $blockedSplitDate=$paymentService->adjustPaymentDate($splitPaymentId,'2026-11-19','DEV_TEST must preserve split reconciliation date',$userId,$email);
    $expect(($blockedSplitVoid['status']??'')==='error' && ($blockedSplitDate['status']??'')==='error','A split-resolved bank payment cannot be voided or date-edited through generic payment controls.');
    $report=FeeReportService::getBankReconciliationReport($conn,$institutionId,'2026-11-20','2026-11-20');
    $expect(abs((float)$report['difference_amount'])<0.005,'Bank reconciliation reporting counts split payment and credit allocations without leaving a false difference.');
    $excessSlip=$claims->create(['invoice_id'=>$invoiceIds['EXCESS_SLIP'],'amount'=>3000,'method'=>'voucher','reference'=>$consumers['EXCESS_SLIP'],'claim_date'=>'2026-11-20','request_key'=>$prefix.'_EXCESS_SLIP','notes'=>'DEV_TEST presented slip itself exceeds invoice'], $userId, $email);
    $batch=$bank->stageManual(['reference'=>$consumers['EXCESS_SLIP'],'amount'=>'3000','date'=>'2026-11-20','transaction_id'=>$prefix.'_TX_EXCESS_SLIP'],$userId,$email,'DEV_TEST_BANK');
    $excessSlipState=$conn->query('SELECT status,verified_amount,difference_amount FROM fee_bank_deposit_claims WHERE id='.(int)$excessSlip['claim_id'])->fetch_assoc();
    $expect(($excessSlipState['status']??'')==='excess' && (float)$excessSlipState['verified_amount']===3000.0 && (float)$excessSlipState['difference_amount']===1000.0,'A PKR 3,000 presented slip against a PKR 2,000 invoice is still classified as PKR 1,000 excess after bank verification.');

    $legacyPayment=(new FeePaymentService($conn,$institutionId,$sessionId,new DateTimeZone('Asia/Karachi')))->recordPayment($invoiceIds['FAKE'],500,'bank_transfer',$userId,$email,['id'=>$institutionId,'institution_name'=>$prefix],'2026-11-20','DEV_TEST legacy captured bank payment',false,$prefix.'_LEGACY_BANK_A');
    $legacyPaymentTwo=(new FeePaymentService($conn,$institutionId,$sessionId,new DateTimeZone('Asia/Karachi')))->recordPayment($invoiceIds['EXCESS_SLIP'],100,'bank_transfer',$userId,$email,['id'=>$institutionId,'institution_name'=>$prefix],'2026-11-20','DEV_TEST second legacy captured bank payment',false,$prefix.'_LEGACY_BANK_B');
    $legacyIds=[(int)($legacyPayment['payment_id']??0),(int)($legacyPaymentTwo['payment_id']??0)];
    $conn->query("UPDATE fee_payments SET verification_source='manual_collection' WHERE institution_id={$institutionId} AND id IN (".implode(',',$legacyIds).')');
    $legacy=$claims->listUnverifiedCapturedPayments($prefix.'_LEGACY_BANK',1,0); $legacySecondPage=$claims->listUnverifiedCapturedPayments($prefix.'_LEGACY_BANK',1,1);
    $expect(($legacyPayment['status']??'')==='success' && ($legacyPaymentTwo['status']??'')==='success' && (int)$legacy['total']===2 && count($legacy['rows'])===1 && count($legacySecondPage['rows'])===1 && (int)$legacy['rows'][0]['payment_id']!==(int)$legacySecondPage['rows'][0]['payment_id'],'Legacy unverified payments expose stable LIMIT/OFFSET pages without losing older rows.');
    $legacyReverse=$claims->reverseUnverifiedCapturedPayment((int)$legacyPayment['payment_id'],'DEV_TEST bank confirmed the stamped slip was false',$userId,$email);
    $legacyState=$conn->query('SELECT p.status,i.paid_amount FROM fee_payments p JOIN fee_invoices i ON i.id=p.invoice_id AND i.institution_id=p.institution_id WHERE p.id='.(int)$legacyPayment['payment_id'])->fetch_assoc();
    $legacyAudit=$conn->query("SELECT details FROM admin_logs WHERE institution_id={$institutionId} AND action='FEE_PAYMENT_VOID' AND details LIKE '%Bank reconciliation correction:%' ORDER BY id DESC LIMIT 1")->fetch_column();
    $expect(($legacyReverse['status']??'')==='success' && ($legacyState['status']??'')==='voided' && (float)$legacyState['paid_amount']===0.0 && str_contains((string)$legacyAudit,'bank confirmed the stamped slip was false'),'An authorized audited correction reverses a false legacy payment, preserves its reason, and reopens the invoice without deleting history.');
} finally {
    if ($institutionId>0) {
        foreach (['student_fee_credit_applications','student_fee_credits','fee_bank_scroll_allocations','fee_bank_deposit_claims','fee_payment_suspense','fee_bank_scroll_rows','fee_bank_scroll_batches','accounting_ledger_entries','accounting_vouchers','accounting_voucher_sequences','accounting_voucher_types','fee_payments','fee_invoices','student_fee_plan_assignments','fee_plans','students','audit_events','admin_logs','users','academic_classes','academic_sessions'] as $table) $conn->query("DELETE FROM {$table} WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id={$institutionId}");
    }
}
if ($failures) exit(1);
echo 'Bank deposit claim checks passed.'.PHP_EOL;
