<?php
declare(strict_types=1);

/** Import the Batch-2025 Year-2 package, assignments, invoices, and captured payments. */
require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../includes/EnvLoader.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

$appEnv = EnvLoader::getEnvPath(__DIR__ . '/../.env');
if ($appEnv) EnvLoader::load($appEnv);

const B25P_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const B25P_DIR = __DIR__ . '/../outputs/batch-2025-import-package';

function pFail(string $message, ?mysqli $db = null): never {
    if ($db) { try { $db->rollback(); } catch (Throwable) {} }
    fwrite(STDERR, $message . PHP_EOL); exit(1);
}
function pCsv(string $path): array {
    $h = fopen($path, 'rb'); if (!$h) pFail("Cannot read {$path}");
    $head = fgetcsv($h); if (!$head) pFail("No header in {$path}");
    $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$head[0]); $rows = [];
    while (($v = fgetcsv($h)) !== false) { if (count($v) !== count($head)) pFail("Malformed row in {$path}"); $rows[] = array_combine($head, $v); }
    fclose($h); return $rows;
}
function pEnv(string $path): array {
    $env = []; foreach (@file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line); if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2); $env[trim($k)] = trim(trim($v), "\"'");
    }
    foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'] as $key) if (empty($env[$key])) pFail("Missing {$key}");
    return $env;
}
function pTableExists(mysqli $db, string $schema, string $table): bool {
    $stmt = $db->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
    $stmt->bind_param('ss', $schema, $table); $stmt->execute(); $ok = (bool)$stmt->get_result()->fetch_assoc(); $stmt->close(); return $ok;
}
function pColumnExists(mysqli $db, string $schema, string $table, string $column): bool {
    $stmt = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_NAME=?');
    $stmt->bind_param('sss', $schema, $table, $column); $stmt->execute(); $ok = (bool)$stmt->get_result()->fetch_assoc(); $stmt->close(); return $ok;
}
function pReferenceKey(string $value): string { return mb_substr(mb_strtolower((string)preg_replace('/[^A-Za-z0-9]/u', '', trim($value))), 0, 150); }

$options = getopt('', ['env::','institution-id::','expected-count::','expected-hash::','backup-file::','backup-sha256::','execute']);
$execute = array_key_exists('execute', $options); $env = pEnv((string)($options['env'] ?? B25P_ENV));
$institutionId = (int)($options['institution-id'] ?? ($env['DB_INSTITUTION_ID'] ?? 1)); if ($institutionId <= 0) pFail('Institution ID must be positive.');
$auditRows = pCsv(B25P_DIR . '/second_year_portal_audit.csv'); $paymentRows = pCsv(B25P_DIR . '/batch_2025_payments.csv');
$manifest = json_decode((string)file_get_contents(B25P_DIR . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR); $sourceHash = strtolower((string)$manifest['source_sha256']);
if (!preg_match('/^[a-f0-9]{64}$/', $sourceHash)) pFail('Invalid source hash.');

$students = [];
foreach ($auditRows as $row) {
    $sid = (int)$row['student_id']; if ($sid <= 0 || isset($students[$sid])) pFail("Invalid/duplicate student {$sid}.");
    $students[$sid] = [
        'source_record_index'=>(int)$row['source_record_index'], 'student_id'=>$sid, 'roll_no'=>(string)$row['current_roll_no'],
        'name'=>(string)$row['current_name'], 'fee'=>round((float)$row['year2_fee'],2),
        'paid'=>round((float)$row['year2_paid'],2), 'balance'=>round((float)$row['year2_balance'],2),
        'profile_action'=>(string)$row['profile_action'], 'admission_action'=>(string)$row['admission_action'],
    ];
}
if (count($students) !== 725) pFail('Expected 725 students.');
$sourceIndexToStudent = []; foreach ($students as $row) $sourceIndexToStudent[$row['source_record_index']] = $row['student_id'];
$payments = []; $voucherSeen = [];
foreach ($paymentRows as $row) {
    if ((int)$row['academic_year_no'] !== 2) continue; $index = (int)$row['source_record_index'];
    if (!isset($sourceIndexToStudent[$index])) pFail("Unmapped payment source row {$index}.");
    $voucher = trim((string)$row['voucher_no']); if ($voucher === '' || isset($voucherSeen[strtolower($voucher)])) pFail("Missing/duplicate voucher {$voucher}.");
    $voucherSeen[strtolower($voucher)] = true; $date = trim((string)$row['payment_date']); $corrected = false;
    if ((int)$row['date_issue'] === 1 && trim((string)$row['payment_date_raw']) === '27/10/226' && $voucher === 'F-00066') { $date = '2026-10-27'; $corrected = true; }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) pFail("Unresolved payment date for voucher {$voucher}.");
    $payments[] = ['student_id'=>$sourceIndexToStudent[$index], 'source_record_index'=>$index, 'sequence'=>(int)$row['payment_sequence'],
        'voucher'=>$voucher, 'amount'=>round((float)$row['amount'],2), 'payment_date'=>$date, 'source_row'=>(int)$row['source_row'],
        'date_corrected'=>$corrected, 'date_raw'=>(string)$row['payment_date_raw']];
}
if (count($payments) !== 215 || abs(array_sum(array_column($payments,'amount')) - 4249000.0) >= .005) pFail('Year-2 payment control total failed.');
$paidByStudent = []; foreach ($payments as $p) $paidByStudent[$p['student_id']] = round(($paidByStudent[$p['student_id']] ?? 0) + $p['amount'], 2);
foreach ($students as $sid=>$row) if (abs(($paidByStudent[$sid] ?? 0) - $row['paid']) >= .005) pFail("Payment total mismatch for student {$sid}.");
if (abs(array_sum(array_column($students,'fee')) - 19972500.0) >= .005 || abs(array_sum(array_column($students,'paid')) - 4249000.0) >= .005) pFail('Student fee control totals failed.');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); $db = mysqli_init(); $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 15);
$db->real_connect($env['DB_HOST'],$env['DB_USER'],$env['DB_PASS'],$env['DB_NAME'],(int)$env['DB_PORT']); $db->set_charset('utf8mb4');
if (!$execute) $db->query('SET SESSION TRANSACTION READ ONLY'); $db->begin_transaction($execute ? 0 : MYSQLI_TRANS_START_READ_ONLY);
try {
    $schema = (string)$env['DB_NAME']; $inst = $db->prepare('SELECT active_session_id FROM institutions WHERE id=?'); $inst->bind_param('i',$institutionId); $inst->execute();
    $activeSessionId=(int)($inst->get_result()->fetch_assoc()['active_session_id']??0);$inst->close();if($activeSessionId<=0)pFail('No active session.',$db);
    $sess=$db->prepare('SELECT name,start_date,is_active FROM academic_sessions WHERE institution_id=? AND id=?');$sess->bind_param('ii',$institutionId,$activeSessionId);$sess->execute();$session=$sess->get_result()->fetch_assoc();$sess->close();
    if(!$session||!(int)$session['is_active']||!preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)$session['start_date']))pFail('Active session is invalid.',$db);$dueDate=(string)$session['start_date'];

    $requiredColumns = [
        'student_fee_plan_assignments' => ['admission_id','financial_purpose','academic_year_no','contract_gross_amount','contract_discount_amount','contract_net_amount'],
        'fee_invoices' => ['fee_plan_id','fee_assignment_id','academic_year_no','discount_amount'],
        'fee_invoice_items' => ['fee_plan_item_id','fee_assignment_id','fee_head_id','discount_amount'],
    ];
    foreach ($requiredColumns as $table => $columns) {
        if (!pTableExists($db, $schema, $table)) pFail("Required table {$table} is missing.", $db);
        foreach ($columns as $column) if (!pColumnExists($db, $schema, $table, $column)) pFail("Required column {$table}.{$column} is missing.", $db);
    }
    $headStmt=$db->prepare("SELECT id,head_code,title,category_type FROM fee_heads WHERE institution_id=? AND is_active=1 AND (head_code='TUITION' OR title LIKE '%Tuition%') ORDER BY (head_code='TUITION') DESC,id LIMIT 1");
    $headStmt->bind_param('i',$institutionId);$headStmt->execute();$feeHead=$headStmt->get_result()->fetch_assoc();$headStmt->close();if(!$feeHead)pFail('No active tuition fee head exists.',$db);
    $packageCode='B25Y2';$packageName='Batch 2025 2nd Year Tuition Package';
    $packageStmt=$db->prepare('SELECT * FROM fee_plans WHERE institution_id=? AND (short_code=? OR name=?)');$packageStmt->bind_param('iss',$institutionId,$packageCode,$packageName);$packageStmt->execute();$existingPackages=$packageStmt->get_result()->fetch_all(MYSQLI_ASSOC);$packageStmt->close();
    if($existingPackages)pFail('The Batch-2025 Year-2 fee package already exists; refusing a duplicate import.',$db);

    $existingInvoices=[];$existingAssignments=[];$existingPayments=[];$profileBackup=[];$admissionBackup=[];$ids=array_keys($students);
    foreach(array_chunk($ids,150)as$chunk){$marks=implode(',',array_fill(0,count($chunk),'?'));$types='i'.str_repeat('i',count($chunk));$params=array_merge([$institutionId],$chunk);
        $stmt=$db->prepare("SELECT id AS student_id,class_name,session_id,status FROM students WHERE institution_id=? AND id IN ({$marks})");$stmt->bind_param($types,...$params);$stmt->execute();foreach($stmt->get_result()->fetch_all(MYSQLI_ASSOC)as$r)$profileBackup[(int)$r['student_id']]=$r;$stmt->close();
        $stmt=$db->prepare("SELECT sa.* FROM student_admissions sa JOIN (SELECT student_id,MAX(id) id FROM student_admissions WHERE institution_id=? AND student_id IN ({$marks}) GROUP BY student_id)x ON x.id=sa.id");$stmt->bind_param($types,...$params);$stmt->execute();foreach($stmt->get_result()->fetch_all(MYSQLI_ASSOC)as$r)$admissionBackup[(int)$r['student_id']]=$r;$stmt->close();
        $stmt=$db->prepare("SELECT * FROM fee_invoices WHERE institution_id=? AND student_id IN ({$marks}) AND session_id={$activeSessionId} AND academic_year_no=2");$stmt->bind_param($types,...$params);$stmt->execute();$existingInvoices=array_merge($existingInvoices,$stmt->get_result()->fetch_all(MYSQLI_ASSOC));$stmt->close();
        $stmt=$db->prepare("SELECT * FROM student_fee_plan_assignments WHERE institution_id=? AND student_id IN ({$marks}) AND session_id={$activeSessionId} AND academic_year_no=2 AND status='active'");$stmt->bind_param($types,...$params);$stmt->execute();$existingAssignments=array_merge($existingAssignments,$stmt->get_result()->fetch_all(MYSQLI_ASSOC));$stmt->close();
    }
    foreach($students as$sid=>$row){$p=$profileBackup[$sid]??null;$a=$admissionBackup[$sid]??null;if(!$p||!$a||(int)$p['session_id']!==$activeSessionId||strcasecmp((string)$p['class_name'],'2nd Year')!==0||$p['status']!=='active'||(int)$a['academic_session_id']!==$activeSessionId||strcasecmp((string)$a['class_name'],'2nd Year')!==0||$a['status']!=='active')pFail("Student {$sid} is not safely placed in active 2nd Year.",$db);}
    if($existingInvoices)pFail('Year-2 invoices already exist; refusing duplicate billing.',$db);
    if($existingAssignments)pFail('Active Year-2 fee assignments already exist; refusing duplicate contracts.',$db);

    $voucherList=array_column($payments,'voucher');foreach(array_chunk($voucherList,100)as$chunk){$marks=implode(',',array_fill(0,count($chunk),'?'));$types='i'.str_repeat('s',count($chunk));$params=array_merge([$institutionId],$chunk);$stmt=$db->prepare("SELECT id,transaction_ref FROM fee_payments WHERE institution_id=? AND transaction_ref IN ({$marks})");$stmt->bind_param($types,...$params);$stmt->execute();$existingPayments=array_merge($existingPayments,$stmt->get_result()->fetch_all(MYSQLI_ASSOC));$stmt->close();}
    if($existingPayments)pFail('One or more Excel voucher numbers already exist in fee_payments.',$db);
    $hasRegistry=pTableExists($db,$schema,'payment_reference_registry');if($hasRegistry){foreach(array_chunk(array_map('pReferenceKey',$voucherList),100)as$chunk){$marks=implode(',',array_fill(0,count($chunk),'?'));$types='i'.str_repeat('s',count($chunk));$params=array_merge([$institutionId],$chunk);$stmt=$db->prepare("SELECT reference_key FROM payment_reference_registry WHERE institution_id=? AND reference_key IN ({$marks})");$stmt->bind_param($types,...$params);$stmt->execute();if($stmt->get_result()->fetch_assoc())pFail('One or more payment references already exist in the canonical registry.',$db);$stmt->close();}}
    $consumerPrefix='B25Y2-%';$stmt=$db->prepare('SELECT id FROM fee_invoices WHERE institution_id=? AND consumer_number LIKE ? LIMIT 1');$stmt->bind_param('is',$institutionId,$consumerPrefix);$stmt->execute();if($stmt->get_result()->fetch_assoc())pFail('A B25Y2 consumer number already exists.',$db);$stmt->close();

    $backup=['created_at_utc'=>gmdate('c'),'institution_id'=>$institutionId,'active_session_id'=>$activeSessionId,'source_sha256'=>$sourceHash,'fee_head'=>$feeHead,'existing_packages'=>$existingPackages,'profiles'=>array_values($profileBackup),'latest_admissions'=>array_values($admissionBackup),'existing_year2_assignments'=>$existingAssignments,'existing_year2_invoices'=>$existingInvoices,'existing_matching_payments'=>$existingPayments];
    $backupPath=B25P_DIR.'/batch_2025_year2_portal_pre_import.json';if(!$execute&&file_put_contents($backupPath,json_encode($backup,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR))===false)pFail('Cannot write backup.',$db);
    $plan=['institution_id'=>$institutionId,'active_session_id'=>$activeSessionId,'session_name'=>$session['name'],'due_date'=>$dueDate,'source_sha256'=>$sourceHash,'package'=>['code'=>$packageCode,'name'=>$packageName,'gross_amount'=>30000.0,'class'=>'2nd Year','academic_year_no'=>2,'fee_head_id'=>(int)$feeHead['id']],'students'=>array_values($students),'payments'=>$payments];
    $previewHash=hash('sha256',json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR));$changeCount=2+count($students)*3+count($payments);
    echo "Batch-2025 live Year-2 package import\nMode: ".($execute?'EXECUTE':'DRY RUN')."\nFee packages/items: 1/1\nStudent assignments: ".count($students)."\nStudents/invoices: ".count($students)."\nInvoice items: ".count($students)."\nCaptured payments: ".count($payments)."\nContract/invoice total: 19972500.00\nPaid total: 4249000.00\nTotal financial rows: {$changeCount}\nPreview hash: {$previewHash}\n";
    if(!$execute){$db->rollback();echo"Backup: {$backupPath}\nBackup SHA-256: ".hash_file('sha256',$backupPath)."\nDry run complete; no database data changed.\n";exit(0);}
    $expectedCount=(int)($options['expected-count']??-1);$expectedHash=strtolower(trim((string)($options['expected-hash']??'')));$backupFile=(string)($options['backup-file']??'');$backupHash=strtolower(trim((string)($options['backup-sha256']??'')));
    if($expectedCount!==$changeCount||!hash_equals($previewHash,$expectedHash))pFail('Preview count/hash mismatch.',$db);if(!is_file($backupFile)||!hash_equals($backupHash,hash_file('sha256',$backupFile)))pFail('Verified backup required.',$db);

    $description='Annual Year-2 tuition package imported from the management-approved Batch-2025 Excel workbook.';
    $package=$db->prepare("INSERT INTO fee_plans (institution_id,name,short_code,plan_type,total_amount,description,applies_to_class,session_id,is_active,sort_order) VALUES (?,?,?,'tuition',30000.00,?,'2nd Year',?,1,0)");
    $package->bind_param('isssi',$institutionId,$packageName,$packageCode,$description,$activeSessionId);$package->execute();if($package->affected_rows!==1)pFail('Fee package insert failed.',$db);$packageId=(int)$db->insert_id;
    $packageItem=$db->prepare("INSERT INTO fee_plan_items (plan_id,fee_head_id,label,amount,installment_no,academic_year_no,skip_for_direct_entry,notes,is_mandatory,sort_order) VALUES (?,?,?,30000.00,1,2,0,?,1,1)");
    $itemLabel='2nd Year Annual Tuition';$itemNotes='Batch-2025 Year-2 annual tuition';$headId=(int)$feeHead['id'];$packageItem->bind_param('iiss',$packageId,$headId,$itemLabel,$itemNotes);$packageItem->execute();if($packageItem->affected_rows!==1)pFail('Fee package item insert failed.',$db);$packageItemId=(int)$db->insert_id;
    $assignment=$db->prepare("INSERT INTO student_fee_plan_assignments (institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,installment_count,interval_months,academic_year_no,start_date,first_due_date,arrangement_notes,contract_gross_amount,contract_discount_amount,contract_net_amount,defer_tuition_until_admission_paid,status) VALUES (?,?,?,?,?,'tuition','annual',1,1,2,?,?,?,?,?,?,0,'active')");
    $invoice=$db->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,fee_plan_id,fee_assignment_id,installment_no,installment_count,academic_year_no,title,due_date,total_amount,discount_amount,paid_amount,status,consumer_number,token,created_at,updated_at) VALUES (?,?,?,?,?,1,1,2,?,?,?,?,?,?,?,?,NOW(),NOW())");
    $item=$db->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_plan_item_id,fee_assignment_id,fee_head_id,fee_head_code,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,'tuition_academic',?,?,?,1,NOW(),NOW())");
    $payment=$db->prepare("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,transaction_ref,payment_date,status,notes,created_at,updated_at) VALUES (?,?,?,?,?,'cash',?,?,'captured',?,NOW(),NOW())");
    $registry=$hasRegistry?$db->prepare("INSERT INTO payment_reference_registry (institution_id,reference_key,reference_display,source_type,source_id) VALUES (?,?,?,'fee_payment',NULL)"):null;$registryAttach=$hasRegistry?$db->prepare("UPDATE payment_reference_registry SET source_id=? WHERE institution_id=? AND reference_key=? AND source_type='fee_payment' AND source_id IS NULL"):null;
    $invoiceIds=[];$assignmentIds=[];$title='2nd Year Annual Fee (Batch 2025)';$headCode=(string)($feeHead['head_code']?:'TUITION');$headTitle=(string)$feeHead['title'];
    foreach($students as$sid=>$row){$fee=$row['fee'];$paid=$row['paid'];$discount=round(30000.0-$fee,2);if($discount<-.009||$discount>30000.009)pFail("Invalid package discount for {$sid}.",$db);$admissionId=(int)$admissionBackup[$sid]['id'];$arrangement="Management-approved Batch-2025 Year-2 fee; source index {$row['source_record_index']}";$gross=30000.0;$assignment->bind_param('iiiiisssddd',$institutionId,$activeSessionId,$admissionId,$sid,$packageId,$dueDate,$dueDate,$arrangement,$gross,$discount,$fee);$assignment->execute();if($assignment->affected_rows!==1)pFail("Assignment insert failed for {$sid}.",$db);$assignmentId=(int)$db->insert_id;$assignmentIds[$sid]=$assignmentId;$status=$fee<=.009?'exempted':($paid+0.009>=$fee?'paid':($dueDate<(new DateTimeImmutable('now',new DateTimeZone('Asia/Karachi')))->format('Y-m-d')?'overdue':($paid>0?'partial':'unpaid')));$consumer='B25Y2-'.$sid;$token=bin2hex(random_bytes(32));$invoice->bind_param('iiiiissdddsss',$institutionId,$activeSessionId,$sid,$packageId,$assignmentId,$title,$dueDate,$fee,$discount,$paid,$status,$consumer,$token);$invoice->execute();if($invoice->affected_rows!==1)pFail("Invoice insert failed for {$sid}.",$db);$iid=(int)$db->insert_id;$invoiceIds[$sid]=$iid;$item->bind_param('iiiiissddd',$institutionId,$iid,$packageItemId,$assignmentId,$headId,$headCode,$headTitle,$gross,$discount,$paid);$item->execute();if($item->affected_rows!==1)pFail("Invoice item insert failed for {$sid}.",$db);}
    foreach($payments as$p){$sid=$p['student_id'];$iid=$invoiceIds[$sid];$voucher=$p['voucher'];$key=pReferenceKey($voucher);if($registry){$registry->bind_param('iss',$institutionId,$key,$voucher);$registry->execute();}$note="Batch-2025 Year-2 Excel import; source row {$p['source_row']}";if($p['date_corrected'])$note.="; payment date normalized from {$p['date_raw']} to {$p['payment_date']}";$amount=$p['amount'];$date=$p['payment_date'];$payment->bind_param('iiiidsss',$institutionId,$activeSessionId,$iid,$sid,$amount,$voucher,$date,$note);$payment->execute();if($payment->affected_rows!==1)pFail("Payment insert failed for {$voucher}.",$db);$pid=(int)$db->insert_id;if($registryAttach){$registryAttach->bind_param('iis',$pid,$institutionId,$key);$registryAttach->execute();if($registryAttach->affected_rows!==1)pFail("Payment reference attach failed for {$voucher}.",$db);}}

    $marks=implode(',',array_fill(0,count($invoiceIds),'?'));$idsToCheck=array_values($invoiceIds);$types='i'.str_repeat('i',count($idsToCheck));$params=array_merge([$institutionId],$idsToCheck);$check=$db->prepare("SELECT COUNT(*) c,COALESCE(SUM(total_amount),0) total,COALESCE(SUM(discount_amount),0) discount,COALESCE(SUM(paid_amount),0) paid FROM fee_invoices WHERE institution_id=? AND id IN ({$marks})");$check->bind_param($types,...$params);$check->execute();$control=$check->get_result()->fetch_assoc();$check->close();if((int)$control['c']!==725||abs((float)$control['total']-19972500)>=.005||abs((float)$control['discount']-1777500)>=.005||abs((float)$control['paid']-4249000)>=.005)pFail('Invoice post-insert control failed.',$db);
    $assignmentCheck=$db->prepare('SELECT COUNT(*) c,COALESCE(SUM(contract_gross_amount),0) gross,COALESCE(SUM(contract_discount_amount),0) discount,COALESCE(SUM(contract_net_amount),0) net FROM student_fee_plan_assignments WHERE institution_id=? AND fee_plan_id=? AND status=\'active\'');$assignmentCheck->bind_param('ii',$institutionId,$packageId);$assignmentCheck->execute();$ac=$assignmentCheck->get_result()->fetch_assoc();$assignmentCheck->close();if((int)$ac['c']!==725||abs((float)$ac['gross']-21750000)>=.005||abs((float)$ac['discount']-1777500)>=.005||abs((float)$ac['net']-19972500)>=.005)pFail('Assignment post-insert control failed.',$db);
    $payControl=$db->prepare("SELECT COUNT(*) c,COALESCE(SUM(amount),0) total FROM fee_payments WHERE institution_id=? AND session_id=? AND invoice_id IN ({$marks}) AND status='captured'");$payTypes='ii'.str_repeat('i',count($idsToCheck));$payParams=array_merge([$institutionId,$activeSessionId],$idsToCheck);$payControl->bind_param($payTypes,...$payParams);$payControl->execute();$pc=$payControl->get_result()->fetch_assoc();$payControl->close();if((int)$pc['c']!==215||abs((float)$pc['total']-4249000)>=.005)pFail('Payment post-insert control failed.',$db);
    $audit=new AuditEventService($db);$ok=$audit->record(['institution_id'=>$institutionId,'actor_category'=>'admin','actor_name'=>'Management Excel Import','actor_email'=>'management-import@local','action_code'=>'FEE_HISTORY_IMPORTED','target_type'=>'import','target_id'=>substr($sourceHash,0,16).'-Y2','summary'=>'Imported Batch-2025 Year-2 fee package and history','details'=>"Created one package, 725 assignments, 725 Year-2 invoices, and 215 captured payments; invoice total 19972500.00; paid total 4249000.00; preview {$previewHash}",'changes'=>['fee_packages'=>1,'fee_plan_items'=>1,'assignments'=>725,'invoices'=>725,'invoice_items'=>725,'payments'=>215,'zero_fee_exempted'=>3],'ip_address'=>'127.0.0.1','user_agent'=>'ScholarAIMS CLI','idempotency_key'=>'batch2025-live-y2-'.substr($previewHash,0,32)]);if(!$ok)pFail('Canonical audit event failed.',$db);
    $log=$db->prepare('INSERT INTO admin_logs (institution_id,admin_email,action,details,ip_address) VALUES (?,?,?,?,?)');$email='management-import@local';$action='FEE_HISTORY_IMPORTED';$details="Batch-2025 live Year-2: package {$packageId}, 725 assignments/invoices, 215 payments, preview {$previewHash}";$ip='127.0.0.1';$log->bind_param('issss',$institutionId,$email,$action,$details,$ip);$log->execute();
    $db->commit();echo"Import committed. Package ID {$packageId}. Student placement and Year-1/Year-3 finance records were unchanged.\n";
}catch(Throwable $e){pFail('Year-2 portal import failed: '.$e->getMessage(),$db);}

