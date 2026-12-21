<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../includes/EnvLoader.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

$applicationEnv = EnvLoader::getEnvPath(__DIR__ . '/../.env');
if ($applicationEnv) EnvLoader::load($applicationEnv);

const B24I_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const B24I_DIR = __DIR__ . '/../outputs/batch-2024-import-package';
const B24I_STUDENTS = 722;
const B24I_PAYMENTS = 225;
const B24I_FEE = 16431900.00;
const B24I_PAID = 4369950.00;
const B24I_BALANCE = 12061950.00;
const B24I_PACKAGE_GROSS = 24500.00;
const B24I_REASON = 'Not present in management-confirmed Batch-2024 active roster';

function b24iFail(string $message, ?mysqli $db = null): never {
    if ($db) { try { $db->rollback(); } catch (Throwable) {} }
    fwrite(STDERR, $message . PHP_EOL); exit(1);
}
function b24iCsv(string $path): array {
    $h = fopen($path, 'rb'); if (!$h) b24iFail("Cannot read {$path}");
    $head = fgetcsv($h); if (!$head) b24iFail("Missing header in {$path}");
    $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$head[0]); $rows = [];
    while (($values = fgetcsv($h)) !== false) {
        if (count($values) !== count($head)) b24iFail("Malformed row in {$path}");
        $rows[] = array_combine($head, $values);
    }
    fclose($h); return $rows;
}
function b24iEnv(string $path): array {
    $env = [];
    foreach (@file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line); if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2); $env[trim($key)] = trim(trim($value), "\"'");
    }
    foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'] as $key) if (empty($env[$key])) b24iFail("Missing {$key}");
    return $env;
}
function b24iRows(mysqli $db, string $sql, string $types = '', array $params = []): array {
    $stmt = $db->prepare($sql); if ($types !== '') $stmt->bind_param($types, ...$params); $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close(); return $rows;
}
function b24iIds(mysqli $db, string $sql, array $ids, int $institutionId): array {
    $rows = [];
    foreach (array_chunk(array_values($ids), 150) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?')); $types = 'i' . str_repeat('i', count($chunk)); $params = array_merge([$institutionId], $chunk);
        $stmt = $db->prepare(str_replace('{IN}', $marks, $sql)); $stmt->bind_param($types, ...$params); $stmt->execute();
        $rows = array_merge($rows, $stmt->get_result()->fetch_all(MYSQLI_ASSOC)); $stmt->close();
    }
    return $rows;
}
function b24iStrings(mysqli $db, string $sql, array $values, int $institutionId): array {
    $rows = [];
    foreach (array_chunk(array_values($values), 100) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?')); $types = 'i' . str_repeat('s', count($chunk)); $params = array_merge([$institutionId], $chunk);
        $stmt = $db->prepare(str_replace('{IN}', $marks, $sql)); $stmt->bind_param($types, ...$params); $stmt->execute();
        $rows = array_merge($rows, $stmt->get_result()->fetch_all(MYSQLI_ASSOC)); $stmt->close();
    }
    return $rows;
}
function b24iMoney(float $value): string { return number_format($value, 2, '.', ''); }
function b24iPaymentKey(int $studentId, string $date, float $amount): string { return $studentId . '|' . $date . '|' . b24iMoney($amount); }
function b24iFinance(mysqli $db, int $institutionId): array {
    return [
        'invoices'=>b24iRows($db, 'SELECT COUNT(*) c,COALESCE(SUM(total_amount),0) total,COALESCE(SUM(paid_amount),0) paid FROM fee_invoices WHERE institution_id=?', 'i', [$institutionId])[0],
        'payments'=>b24iRows($db, "SELECT COUNT(*) c,COALESCE(SUM(amount),0) total FROM fee_payments WHERE institution_id=? AND status='captured'", 'i', [$institutionId])[0],
    ];
}

$options = getopt('', ['env::','institution-id::','expected-hash::','backup-file::','backup-sha256::','execute']);
$execute = array_key_exists('execute', $options); $env = b24iEnv((string)($options['env'] ?? B24I_ENV));
$institutionId = max(1, (int)($options['institution-id'] ?? ($env['DB_INSTITUTION_ID'] ?? 1)));
$manifest = json_decode((string)file_get_contents(B24I_DIR . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$sourceHash = strtolower((string)($manifest['source_sha256'] ?? ''));
if (!preg_match('/^[a-f0-9]{64}$/', $sourceHash) || (int)$manifest['student_count'] !== B24I_STUDENTS || (int)$manifest['payment_count'] !== B24I_PAYMENTS || (float)$manifest['year3_fee'] !== B24I_FEE || (float)$manifest['year3_paid'] !== B24I_PAID || (float)$manifest['year3_balance'] !== B24I_BALANCE) b24iFail('Manifest control totals failed.');

$auditRows = b24iCsv(B24I_DIR . '/third_year_portal_audit.csv'); $paymentRows = b24iCsv(B24I_DIR . '/batch_2024_year3_payments.csv');
$students = []; $sourceToStudent = [];
foreach ($auditRows as $row) {
    $sid = (int)$row['student_id']; $index = (int)$row['source_record_index'];
    if ($sid <= 0 || (int)$row['candidate_count'] !== 1 || isset($students[$sid]) || isset($sourceToStudent[$index])) b24iFail("Unsafe student mapping at source {$index}");
    $students[$sid] = ['source_record_index'=>$index,'roll_no'=>(string)$row['roll_no'],'name'=>(string)$row['student_name'],'fee'=>(float)$row['year3_fee'],'paid'=>(float)$row['year3_paid'],'balance'=>(float)$row['year3_balance']];
    $sourceToStudent[$index] = $sid;
}
if (count($students) !== B24I_STUDENTS) b24iFail('Expected 722 unique students.');
$payments = []; $vouchers = []; $workbookByEvidence = [];
foreach ($paymentRows as $row) {
    $index=(int)$row['source_record_index']; if (!isset($sourceToStudent[$index])) b24iFail("Unmapped payment source {$index}"); $sid=$sourceToStudent[$index];
    $voucher=trim((string)$row['voucher_no']); $date=trim((string)$row['payment_date']); $amount=(float)$row['amount'];
    if ($voucher==='' || isset($vouchers[strtolower($voucher)]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$date) || $amount<=0) b24iFail("Invalid/duplicate receipt at source {$index}");
    $key=b24iPaymentKey($sid,$date,$amount); if(isset($workbookByEvidence[$key]))b24iFail("Ambiguous receipt evidence {$key}");
    $payment=['student_id'=>$sid,'source_record_index'=>$index,'sequence'=>(int)$row['payment_sequence'],'voucher'=>$voucher,'date'=>$date,'amount'=>$amount,'source_row'=>(int)$row['source_row'],'date_raw'=>(string)$row['payment_date_raw'],'date_corrected'=>(int)$row['date_corrected']];
    $payments[]=$payment; $vouchers[strtolower($voucher)]=true; $workbookByEvidence[$key]=$payment;
}
if(count($payments)!==B24I_PAYMENTS || abs(array_sum(array_column($payments,'amount'))-B24I_PAID)>=.005 || abs(array_sum(array_column($students,'fee'))-B24I_FEE)>=.005 || abs(array_sum(array_column($students,'paid'))-B24I_PAID)>=.005) b24iFail('Workbook control totals failed.');

mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT); $db=mysqli_init(); $db->options(MYSQLI_OPT_CONNECT_TIMEOUT,15);
$db->real_connect($env['DB_HOST'],$env['DB_USER'],$env['DB_PASS'],$env['DB_NAME'],(int)$env['DB_PORT']); $db->set_charset('utf8mb4');
if(!$execute)$db->query('SET SESSION TRANSACTION READ ONLY'); $db->begin_transaction($execute?0:MYSQLI_TRANS_START_READ_ONLY);
try {
    $sessionId=(int)(b24iRows($db,'SELECT active_session_id FROM institutions WHERE id=?','i',[$institutionId])[0]['active_session_id']??0); if($sessionId<=0)b24iFail('No active session.',$db);
    $session=b24iRows($db,'SELECT name,start_date,is_active FROM academic_sessions WHERE institution_id=? AND id=?','ii',[$institutionId,$sessionId])[0]??null;
    if(!$session||!(int)$session['is_active']||!preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)$session['start_date']))b24iFail('Active session is invalid.',$db); $dueDate=(string)$session['start_date'];
    $classRows=b24iRows($db,"SELECT id FROM academic_classes WHERE institution_id=? AND academic_year_no=3 AND class_name='3rd Year' AND is_active=1",'i',[$institutionId]); if(count($classRows)!==1)b24iFail('Expected one active 3rd Year class.',$db); $classId=(int)$classRows[0]['id'];
    $headRows=b24iRows($db,"SELECT id,head_code,title FROM fee_heads WHERE institution_id=? AND is_active=1 AND (head_code='TUITION' OR title LIKE '%Tuition%') ORDER BY (head_code='TUITION') DESC,id LIMIT 1",'i',[$institutionId]); if(!$headRows)b24iFail('No active tuition fee head.',$db); $feeHead=$headRows[0];
    $packages=b24iRows($db,"SELECT * FROM fee_plans WHERE institution_id=? AND (short_code='B24Y3' OR name='Batch 2024 3rd Year Tuition Package')",'i',[$institutionId]); if($packages)b24iFail('B24Y3 package already exists; refusing duplicate import.',$db);

    $ids=array_keys($students); $profiles=[]; foreach(b24iIds($db,'SELECT * FROM students WHERE institution_id=? AND id IN ({IN})',$ids,$institutionId)as$row)$profiles[(int)$row['id']]=$row;
    $admissions=[]; foreach(b24iIds($db,'SELECT sa.* FROM student_admissions sa JOIN (SELECT student_id,MAX(id) id FROM student_admissions WHERE institution_id=? AND student_id IN ({IN}) GROUP BY student_id)x ON x.id=sa.id',$ids,$institutionId)as$row)$admissions[(int)$row['student_id']]=$row;
    if(count($profiles)!==B24I_STUDENTS||count($admissions)!==B24I_STUDENTS)b24iFail('Roster profile/admission count mismatch.',$db);
    foreach($students as$sid=>$row)if(!isset($profiles[$sid],$admissions[$sid]))b24iFail("Missing live identity {$sid}",$db);

    $existingAssignments=b24iIds($db,"SELECT * FROM student_fee_plan_assignments WHERE institution_id=? AND student_id IN ({IN}) AND academic_year_no=3 AND status='active'",$ids,$institutionId); if($existingAssignments)b24iFail('Active Year-3 fee assignments already exist.',$db);
    $existingInvoices=b24iIds($db,'SELECT * FROM fee_invoices WHERE institution_id=? AND student_id IN ({IN}) AND academic_year_no=3 ORDER BY student_id,id',$ids,$institutionId);
    $invoiceIds=array_map(static fn(array$r):int=>(int)$r['id'],$existingInvoices); $existingItems=$invoiceIds?b24iIds($db,'SELECT * FROM fee_invoice_items WHERE institution_id=? AND invoice_id IN ({IN})',$invoiceIds,$institutionId):[];
    $existingPayments=$invoiceIds?b24iIds($db,"SELECT * FROM fee_payments WHERE institution_id=? AND invoice_id IN ({IN}) AND status='captured' ORDER BY id",$invoiceIds,$institutionId):[];
    if(count($existingInvoices)!==37||count($existingItems)!==37||count($existingPayments)!==37||abs(array_sum(array_map(static fn(array$r):float=>(float)$r['amount'],$existingPayments))-721450.00)>=.005)b24iFail('Existing Year-3 finance baseline changed.',$db);
    $existingPaymentByEvidence=[];
    foreach($existingPayments as$row){$key=b24iPaymentKey((int)$row['student_id'],(string)$row['payment_date'],(float)$row['amount']);if(!isset($workbookByEvidence[$key])||isset($existingPaymentByEvidence[$key]))b24iFail("Existing payment cannot be reconciled: {$key}",$db);$existingPaymentByEvidence[$key]=$row;}
    $referenceConflicts=b24iStrings($db,'SELECT id,student_id,transaction_ref,payment_date,amount FROM fee_payments WHERE institution_id=? AND transaction_ref IN ({IN})',array_column($payments,'voucher'),$institutionId);
    $workbookByVoucher=[];foreach($payments as$p)$workbookByVoucher[strtolower($p['voucher'])]=$p;
    foreach($referenceConflicts as$conflict){$source=$workbookByVoucher[strtolower((string)$conflict['transaction_ref'])]??null;if($source&&(string)$conflict['payment_date']===$source['date'])b24iFail('An Excel challan number/date pair already exists in fee_payments.',$db);}
    $conflictedVouchers=array_fill_keys(array_map(static fn(array$row):string=>strtolower((string)$row['transaction_ref']),$referenceConflicts),true);$referenceAliases=[];
    foreach($payments as&$paymentRow){$paymentRow['portal_ref']=isset($conflictedVouchers[strtolower($paymentRow['voucher'])])?$paymentRow['voucher'].'-B24':$paymentRow['voucher'];if($paymentRow['portal_ref']!==$paymentRow['voucher'])$referenceAliases[$paymentRow['voucher']]=$paymentRow['portal_ref'];}unset($paymentRow);
    $aliasConflicts=b24iStrings($db,'SELECT id,transaction_ref FROM fee_payments WHERE institution_id=? AND transaction_ref IN ({IN})',array_values($referenceAliases),$institutionId);if($aliasConflicts)b24iFail('A Batch-2024 aliased challan reference already exists.',$db);
    $consumerConflicts=b24iRows($db,"SELECT id FROM fee_invoices WHERE institution_id=? AND consumer_number LIKE 'B24Y3-%' LIMIT 1",'i',[$institutionId]); if($consumerConflicts)b24iFail('A B24Y3 consumer number already exists.',$db);

    $outside=b24iRows($db,"SELECT s.*,sa.id admission_id,sa.status admission_status,sa.class_name admission_class,sa.academic_session_id FROM students s LEFT JOIN student_admissions sa ON sa.id=(SELECT MAX(x.id) FROM student_admissions x WHERE x.institution_id=s.institution_id AND x.student_id=s.id) WHERE s.institution_id=? AND s.session_id=? AND s.class_name='3rd Year' AND s.status='active' ORDER BY s.id",'ii',[$institutionId,$sessionId]);
    $idSet=array_fill_keys($ids,true); $outside=array_values(array_filter($outside,static fn(array$row):bool=>!isset($idSet[(int)$row['id']])));
    $misplaced=[];foreach($ids as$sid){$p=$profiles[$sid];$a=$admissions[$sid];if((int)$p['session_id']!==$sessionId||strcasecmp((string)$p['class_name'],'3rd Year')!==0||$p['status']!=='active'||(int)$a['academic_session_id']!==$sessionId||strcasecmp((string)$a['class_name'],'3rd Year')!==0||$a['status']!=='active')$misplaced[]=$sid;}
    if(count($outside)!==48||count($misplaced)!==1)b24iFail('Live roster delta changed; expected 48 outside and 1 misplaced.',$db);

    $plan=['institution_id'=>$institutionId,'session_id'=>$sessionId,'source_sha256'=>$sourceHash,'class_id'=>$classId,'roster_ids'=>$ids,'outside_ids'=>array_map(static fn(array$r):int=>(int)$r['id'],$outside),'misplaced_ids'=>$misplaced,'existing_invoice_ids'=>$invoiceIds,'existing_payment_ids'=>array_map(static fn(array$r):int=>(int)$r['id'],$existingPayments),'reference_aliases'=>$referenceAliases,'package'=>['code'=>'B24Y3','gross'=>B24I_PACKAGE_GROSS],'control'=>['students'=>B24I_STUDENTS,'payments'=>B24I_PAYMENTS,'fee'=>B24I_FEE,'paid'=>B24I_PAID,'balance'=>B24I_BALANCE]];
    $previewHash=hash('sha256',json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR));
    $backup=['created_at_utc'=>gmdate('c'),'plan'=>$plan,'fee_head'=>$feeHead,'profiles'=>array_values($profiles),'latest_admissions'=>array_values($admissions),'outside_active_third_year'=>$outside,'existing_year3_invoices'=>$existingInvoices,'existing_year3_invoice_items'=>$existingItems,'existing_year3_payments'=>$existingPayments,'existing_assignments'=>$existingAssignments,'reference_conflicts'=>$referenceConflicts];
    $backupPath=B24I_DIR.'/batch_2024_year3_pre_import.json'; if(!$execute&&file_put_contents($backupPath,json_encode($backup,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR))===false)b24iFail('Cannot write backup.',$db);
    echo "Batch-2024 live Year-3 reconciliation\nMode: ".($execute?'EXECUTE':'DRY RUN')."\nActive roster: 722\nSuspend outside roster: 48\nRestore/move to 3rd Year: 1\nFee package/assignments/invoices: 1/722/722\nWorkbook challans: 225\nReused existing payment rows: 37\nNew payment rows: 188\nContract total: 16431900.00\nPaid total: 4369950.00\nBalance total: 12061950.00\nPreview hash: {$previewHash}\n";
    if(!$execute){$db->rollback();echo"Backup: {$backupPath}\nBackup SHA-256: ".hash_file('sha256',$backupPath)."\nDry run complete; no database data changed.\n";exit(0);}
    $expectedHash=strtolower(trim((string)($options['expected-hash']??'')));$backupFile=(string)($options['backup-file']??'');$backupSha=strtolower(trim((string)($options['backup-sha256']??'')));
    if(!hash_equals($previewHash,$expectedHash)||!is_file($backupFile)||!hash_equals($backupSha,hash_file('sha256',$backupFile)))b24iFail('Verified dry-run hash and backup are required.',$db);

    $financeBefore=b24iFinance($db,$institutionId); $packageName='Batch 2024 3rd Year Tuition Package';$packageCode='B24Y3';$description='Management-approved Batch-2024 active third-year fee contracts and challan history.';
    $package=$db->prepare("INSERT INTO fee_plans (institution_id,name,short_code,plan_type,total_amount,description,applies_to_class,session_id,is_active,sort_order) VALUES (?,?,?,'tuition',24500.00,?,'3rd Year',?,1,0)");$package->bind_param('isssi',$institutionId,$packageName,$packageCode,$description,$sessionId);$package->execute();$packageId=(int)$db->insert_id;$package->close();if($packageId<=0)b24iFail('Package insert failed.',$db);
    $headId=(int)$feeHead['id'];$label='3rd Year Annual Tuition';$notes='Batch-2024 Year-3 annual tuition';$packageItem=$db->prepare("INSERT INTO fee_plan_items (plan_id,fee_head_id,label,amount,installment_no,academic_year_no,skip_for_direct_entry,notes,is_mandatory,sort_order) VALUES (?,?,?,24500.00,1,3,0,?,1,1)");$packageItem->bind_param('iiss',$packageId,$headId,$label,$notes);$packageItem->execute();$packageItemId=(int)$db->insert_id;$packageItem->close();if($packageItemId<=0)b24iFail('Package item insert failed.',$db);

    $assignmentStmt=$db->prepare("INSERT INTO student_fee_plan_assignments (institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,installment_count,interval_months,academic_year_no,start_date,first_due_date,arrangement_notes,contract_gross_amount,contract_discount_amount,contract_net_amount,defer_tuition_until_admission_paid,status) VALUES (?,?,?,?,?,'tuition','annual',1,1,3,?,?,?,?,?,?,0,'active')");
    $invoiceInsert=$db->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,fee_plan_id,fee_assignment_id,charge_scope,installment_no,installment_count,academic_year_no,title,due_date,total_amount,discount_amount,paid_amount,status,consumer_number,token,created_at,updated_at) VALUES (?,?,?,?,?,'plan',1,1,3,?,?,?,?,?,?,?, ?,NOW(),NOW())");
    $invoiceUpdate=$db->prepare("UPDATE fee_invoices SET session_id=?,fee_plan_id=?,fee_assignment_id=?,charge_scope='plan',installment_no=1,installment_count=1,academic_year_no=3,title=?,due_date=?,total_amount=?,discount_amount=?,paid_amount=?,status=?,consumer_number=?,updated_at=NOW() WHERE institution_id=? AND id=?");
    $itemInsert=$db->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_plan_item_id,fee_assignment_id,fee_head_id,fee_head_code,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,'tuition_academic',?,?,?,1,NOW(),NOW())");
    $itemUpdate=$db->prepare("UPDATE fee_invoice_items SET fee_plan_item_id=?,fee_assignment_id=?,fee_head_id=?,fee_head_code=?,fee_head_title=?,category_type='tuition_academic',amount=?,discount_amount=?,paid_amount=?,sort_order=1,updated_at=NOW() WHERE institution_id=? AND id=?");
    $existingInvoicesByStudent=[];foreach($existingInvoices as$row)$existingInvoicesByStudent[(int)$row['student_id']][]=$row;$existingItemsByInvoice=[];foreach($existingItems as$row)$existingItemsByInvoice[(int)$row['invoice_id']][]=$row;
    $invoiceByStudent=[];$assignmentByStudent=[];$headCode=(string)($feeHead['head_code']?:'TUITION');$headTitle=(string)$feeHead['title'];$title='3rd Year Annual Fee (Batch 2024)';
    foreach($students as$sid=>$row){$admissionId=(int)$admissions[$sid]['id'];$fee=$row['fee'];$paid=$row['paid'];$discount=B24I_PACKAGE_GROSS-$fee;if($discount<-.005||$discount>B24I_PACKAGE_GROSS+.005)b24iFail("Invalid contract discount for {$sid}",$db);$arrangement="Management-approved Batch-2024 Year-3 fee; source index {$row['source_record_index']}";$gross=B24I_PACKAGE_GROSS;
        $assignmentStmt->bind_param('iiiiisssddd',$institutionId,$sessionId,$admissionId,$sid,$packageId,$dueDate,$dueDate,$arrangement,$gross,$discount,$fee);$assignmentStmt->execute();if($assignmentStmt->affected_rows!==1)b24iFail("Assignment failed for {$sid}",$db);$assignmentId=(int)$db->insert_id;$assignmentByStudent[$sid]=$assignmentId;
        $status=$fee<=.005&&$paid<=.005?'exempted':($paid+.005>=$fee?'paid':($paid>0?'overdue':'overdue'));$consumer='B24Y3-'.$sid;$token=bin2hex(random_bytes(32));$prior=$existingInvoicesByStudent[$sid]??[];
        if($prior){$canonical=(int)$prior[0]['id'];$priorIds=array_map(static fn(array$r):int=>(int)$r['id'],$prior);if(count($priorIds)>1){$marks=implode(',',array_fill(0,count($priorIds),'?'));$types=str_repeat('i',count($priorIds));$move=$db->prepare("UPDATE fee_payments SET invoice_id=? WHERE institution_id=? AND invoice_id IN ({$marks})");$move->bind_param('ii'.$types,...array_merge([$canonical,$institutionId],$priorIds));$move->execute();$move->close();foreach(array_slice($prior,1)as$extra){$extraId=(int)$extra['id'];$zeroItems=$db->prepare('UPDATE fee_invoice_items SET amount=0,discount_amount=0,paid_amount=0,updated_at=NOW() WHERE institution_id=? AND invoice_id=?');$zeroItems->bind_param('ii',$institutionId,$extraId);$zeroItems->execute();$zeroItems->close();$cancel=$db->prepare("UPDATE fee_invoices SET total_amount=0,discount_amount=0,paid_amount=0,status='cancelled',title='Superseded by Batch-2024 canonical Year-3 invoice',updated_at=NOW() WHERE institution_id=? AND id=?");$cancel->bind_param('ii',$institutionId,$extraId);$cancel->execute();$cancel->close();}}
            $invoiceUpdate->bind_param('iiissdddssii',$sessionId,$packageId,$assignmentId,$title,$dueDate,$fee,$discount,$paid,$status,$consumer,$institutionId,$canonical);$invoiceUpdate->execute();if($invoiceUpdate->affected_rows!==1)b24iFail("Invoice consolidation failed for {$sid}",$db);$invoiceId=$canonical;$items=$existingItemsByInvoice[$canonical]??[];if(count($items)!==1)b24iFail("Canonical invoice item mismatch for {$sid}",$db);$itemId=(int)$items[0]['id'];$itemUpdate->bind_param('iiissdddii',$packageItemId,$assignmentId,$headId,$headCode,$headTitle,$gross,$discount,$paid,$institutionId,$itemId);$itemUpdate->execute();if($itemUpdate->affected_rows!==1)b24iFail("Invoice item consolidation failed for {$sid}",$db);
        }else{$invoiceInsert->bind_param('iiiiissdddsss',$institutionId,$sessionId,$sid,$packageId,$assignmentId,$title,$dueDate,$fee,$discount,$paid,$status,$consumer,$token);$invoiceInsert->execute();if($invoiceInsert->affected_rows!==1)b24iFail("Invoice insert failed for {$sid}",$db);$invoiceId=(int)$db->insert_id;$itemInsert->bind_param('iiiiissddd',$institutionId,$invoiceId,$packageItemId,$assignmentId,$headId,$headCode,$headTitle,$gross,$discount,$paid);$itemInsert->execute();if($itemInsert->affected_rows!==1)b24iFail("Invoice item insert failed for {$sid}",$db);}
        $invoiceByStudent[$sid]=$invoiceId;
    }
    $assignmentStmt->close();$invoiceInsert->close();$invoiceUpdate->close();$itemInsert->close();$itemUpdate->close();

    $paymentInsert=$db->prepare("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,transaction_ref,payment_date,status,notes,created_at,updated_at) VALUES (?,?,?,?,?,'cash',?,?,'captured',?,NOW(),NOW())");
    $paymentUpdate=$db->prepare("UPDATE fee_payments SET session_id=?,invoice_id=?,transaction_ref=?,payment_date=?,notes=CONCAT(COALESCE(notes,''),'\n',?),updated_at=NOW() WHERE institution_id=? AND id=? AND status='captured'");
    foreach($payments as$p){$sid=$p['student_id'];$invoiceId=$invoiceByStudent[$sid];$key=b24iPaymentKey($sid,$p['date'],$p['amount']);$note="Batch-2024 Year-3 Excel challan; source row {$p['source_row']}";if($p['date_corrected'])$note.="; normalized {$p['date_raw']} to {$p['date']}";
        if(isset($existingPaymentByEvidence[$key])){$paymentId=(int)$existingPaymentByEvidence[$key]['id'];$paymentUpdate->bind_param('iisssii',$sessionId,$invoiceId,$p['portal_ref'],$p['date'],$note,$institutionId,$paymentId);$paymentUpdate->execute();if($paymentUpdate->affected_rows!==1)b24iFail("Existing payment update failed for {$p['voucher']}",$db);}
        else{$amount=$p['amount'];$paymentInsert->bind_param('iiiidsss',$institutionId,$sessionId,$invoiceId,$sid,$amount,$p['portal_ref'],$p['date'],$note);$paymentInsert->execute();if($paymentInsert->affected_rows!==1)b24iFail("Payment insert failed for {$p['voucher']}",$db);}
    }
    $paymentInsert->close();$paymentUpdate->close();

    foreach(array_chunk($ids,150)as$chunk){$marks=implode(',',array_fill(0,count($chunk),'?'));$types='iii'.str_repeat('i',count($chunk));$params=array_merge([$sessionId,$classId,$institutionId],$chunk);$profileUpdate=$db->prepare("UPDATE students SET session_id=?,class_name='3rd Year',academic_class_id=?,status='active',suspension_reason=NULL,updated_at=NOW() WHERE institution_id=? AND id IN ({$marks})");$profileUpdate->bind_param($types,...$params);$profileUpdate->execute();$profileUpdate->close();}
    $admissionIds=array_map(static fn(array$row):int=>(int)$row['id'],array_values($admissions));
    foreach(array_chunk($admissionIds,150)as$chunk){$marks=implode(',',array_fill(0,count($chunk),'?'));$types='iii'.str_repeat('i',count($chunk));$params=array_merge([$sessionId,$classId,$institutionId],$chunk);$admissionUpdate=$db->prepare("UPDATE student_admissions SET academic_session_id=?,class_name='3rd Year',academic_class_id=?,status='active',remarks=CONCAT(COALESCE(remarks,''),'\n[MANAGEMENT ROSTER]: Confirmed active in Batch-2024 third-year roster.'),updated_at=NOW() WHERE institution_id=? AND id IN ({$marks})");$admissionUpdate->bind_param($types,...$params);$admissionUpdate->execute();$admissionUpdate->close();}

    $suspendStudent=$db->prepare("UPDATE students SET status='suspended',suspension_reason=?,updated_at=NOW() WHERE institution_id=? AND id=? AND status='active'");
    $suspendAdmission=$db->prepare("UPDATE student_admissions SET status='suspended',remarks=CONCAT(COALESCE(remarks,''),'\n[MANAGEMENT ROSTER]: ',?),updated_at=NOW() WHERE institution_id=? AND id=? AND status='active'");
    $blockUser=$db->prepare("UPDATE users u JOIN students s ON s.institution_id=u.institution_id AND s.username=u.username SET u.blocked=1,u.suspension_reason=? WHERE s.institution_id=? AND s.id=?");
    $history=$db->prepare("INSERT INTO student_admission_status_history (institution_id,student_id,admission_id,action_type,status_before,status_after,effective_date,reason,remarks,legacy_source) VALUES (?,?,?,'management_roster_reconcile','active','suspended',CURDATE(),?,'Excluded from management-confirmed Batch-2024 active roster; exact historical exit subtype was not inferred. Fees and payments preserved.','Batch-2024 management roster')");
    foreach($outside as$row){$sid=(int)$row['id'];$admissionId=(int)$row['admission_id'];$reason=B24I_REASON;$suspendStudent->bind_param('sii',$reason,$institutionId,$sid);$suspendStudent->execute();if($suspendStudent->affected_rows!==1)b24iFail("Student suspension failed for {$sid}",$db);if($admissionId>0){$suspendAdmission->bind_param('sii',$reason,$institutionId,$admissionId);$suspendAdmission->execute();if($suspendAdmission->affected_rows!==1)b24iFail("Admission suspension failed for {$sid}",$db);}$blockUser->bind_param('sii',$reason,$institutionId,$sid);$blockUser->execute();$history->bind_param('iiis',$institutionId,$sid,$admissionId,$reason);$history->execute();}
    $suspendStudent->close();$suspendAdmission->close();$blockUser->close();$history->close();

    $active3=(int)b24iRows($db,"SELECT COUNT(*) c FROM students WHERE institution_id=? AND session_id=? AND class_name='3rd Year' AND status='active'",'ii',[$institutionId,$sessionId])[0]['c'];
    $contract=b24iRows($db,"SELECT COUNT(*) c,COALESCE(SUM(contract_gross_amount),0) gross,COALESCE(SUM(contract_discount_amount),0) discount,COALESCE(SUM(contract_net_amount),0) net FROM student_fee_plan_assignments WHERE institution_id=? AND fee_plan_id=? AND status='active'",'ii',[$institutionId,$packageId])[0];
    $invoiceControl=b24iRows($db,'SELECT COUNT(*) c,COALESCE(SUM(total_amount),0) total,COALESCE(SUM(paid_amount),0) paid FROM fee_invoices WHERE institution_id=? AND fee_plan_id=?','ii',[$institutionId,$packageId])[0];
    $paymentControl=b24iRows($db,"SELECT COUNT(*) c,COALESCE(SUM(p.amount),0) paid FROM fee_payments p JOIN fee_invoices i ON i.id=p.invoice_id AND i.institution_id=p.institution_id WHERE p.institution_id=? AND i.fee_plan_id=? AND p.status='captured'",'ii',[$institutionId,$packageId])[0];
    if($active3!==B24I_STUDENTS||(int)$contract['c']!==B24I_STUDENTS||abs((float)$contract['gross']-(B24I_STUDENTS*B24I_PACKAGE_GROSS))>=.005||abs((float)$contract['net']-B24I_FEE)>=.005||(int)$invoiceControl['c']!==B24I_STUDENTS||abs((float)$invoiceControl['total']-B24I_FEE)>=.005||abs((float)$invoiceControl['paid']-B24I_PAID)>=.005||(int)$paymentControl['c']!==B24I_PAYMENTS||abs((float)$paymentControl['paid']-B24I_PAID)>=.005)b24iFail('Post-import financial/headcount control failed.',$db);
    $outsideActive=(int)b24iRows($db,"SELECT COUNT(*) c FROM students WHERE institution_id=? AND session_id=? AND class_name='3rd Year' AND status='active' AND id NOT IN (SELECT student_id FROM student_fee_plan_assignments WHERE institution_id=? AND fee_plan_id=? AND status='active')",'iiii',[$institutionId,$sessionId,$institutionId,$packageId])[0]['c'];if($outsideActive!==0)b24iFail('Non-roster active third-year students remain.',$db);

    $audit=new AuditEventService($db);if(!$audit->record(['institution_id'=>$institutionId,'actor_category'=>'admin','actor_name'=>'Management Excel Import','actor_email'=>'management-import@local','action_code'=>'FEE_HISTORY_IMPORTED','target_type'=>'import','target_id'=>substr($sourceHash,0,16).'-Y3','summary'=>'Imported Batch-2024 Year-3 roster, fee package, and challans','details'=>"Confirmed 722 active third-year students, suspended 48 outside the roster, created 722 assignments/invoices, and reconciled 225 challans totaling 4369950.00; preview {$previewHash}",'changes'=>['active_third_year'=>722,'suspended_outside_roster'=>48,'restored_to_third_year'=>1,'assignments'=>722,'invoices'=>722,'payments'=>225,'reused_payments'=>37,'new_payments'=>188],'ip_address'=>'127.0.0.1','user_agent'=>'ScholarAIMS CLI','idempotency_key'=>'batch2024-live-y3-'.substr($previewHash,0,32)]))b24iFail('Canonical audit event failed.',$db);
    $log=$db->prepare('INSERT INTO admin_logs (institution_id,admin_email,action,details,ip_address) VALUES (?,?,?,?,?)');$email='management-import@local';$action='FEE_HISTORY_IMPORTED';$details="Batch-2024 Year-3: package {$packageId}, 722 active, 48 suspended, 225 challans, preview {$previewHash}";$ip='127.0.0.1';$log->bind_param('issss',$institutionId,$email,$action,$details,$ip);$log->execute();$log->close();
    $db->commit();echo"Import committed. Package ID {$packageId}. Active third-year students: 722. Challans: 225.\n";
} catch(Throwable $e){b24iFail('Batch-2024 Year-3 import failed: '.$e->getMessage(),$db);}
