<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';

const V24_DIR = __DIR__ . '/../outputs/batch-2024-import-package';
const V24_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';

function v24Fail(string $message): never { fwrite(STDERR, $message . PHP_EOL); exit(1); }
function v24Csv(string $path): array {
    $h=fopen($path,'rb');if(!$h)v24Fail("Cannot read {$path}");$head=fgetcsv($h);$head[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$head[0]);$rows=[];
    while(($values=fgetcsv($h))!==false)$rows[]=array_combine($head,$values);fclose($h);return$rows;
}
function v24Rows(mysqli $db,string $sql,string $types='',array $params=[]):array{$s=$db->prepare($sql);if($types!=='')$s->bind_param($types,...$params);$s->execute();$rows=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();return$rows;}

$env=[];foreach(@file(V24_ENV,FILE_IGNORE_NEW_LINES)?:[]as$line){$line=trim($line);if($line===''||str_starts_with($line,'#')||!str_contains($line,'='))continue;[$key,$value]=explode('=',$line,2);$env[trim($key)]=trim(trim($value),"\"'");}
foreach(['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS']as$key)if(empty($env[$key]))v24Fail("Missing {$key}");
$audit=v24Csv(V24_DIR.'/third_year_portal_audit.csv');$sourcePayments=v24Csv(V24_DIR.'/batch_2024_year3_payments.csv');$sourceToStudent=[];foreach($audit as$row)$sourceToStudent[(int)$row['source_record_index']]=(int)$row['student_id'];
$expected=[];foreach($sourcePayments as$row){$voucher=(string)$row['voucher_no'];$reference=in_array($voucher,['7432','7451'],true)?$voucher.'-B24':$voucher;$expected[$sourceToStudent[(int)$row['source_record_index']].'|'.$row['payment_date'].'|'.number_format((float)$row['amount'],2,'.','').'|'.$reference]=true;}

mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);$db=new mysqli($env['DB_HOST'],$env['DB_USER'],$env['DB_PASS'],$env['DB_NAME'],(int)$env['DB_PORT']);$db->set_charset('utf8mb4');$db->query('SET SESSION TRANSACTION READ ONLY');$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
$institutionId=max(1,(int)($env['DB_INSTITUTION_ID']??1));$sessionId=(int)v24Rows($db,'SELECT active_session_id FROM institutions WHERE id=?','i',[$institutionId])[0]['active_session_id'];
$plans=v24Rows($db,"SELECT id,name,total_amount,is_active FROM fee_plans WHERE institution_id=? AND session_id=? AND short_code='B24Y3'",'ii',[$institutionId,$sessionId]);if(count($plans)!==1)v24Fail('Expected one B24Y3 package.');$packageId=(int)$plans[0]['id'];
$active=v24Rows($db,"SELECT COUNT(*) c FROM students s JOIN student_fee_plan_assignments a ON a.institution_id=s.institution_id AND a.student_id=s.id AND a.fee_plan_id=? AND a.status='active' WHERE s.institution_id=? AND s.session_id=? AND s.class_name='3rd Year' AND s.status='active'",'iii',[$packageId,$institutionId,$sessionId])[0];
$outside=v24Rows($db,"SELECT COUNT(*) c FROM students s WHERE s.institution_id=? AND s.session_id=? AND s.class_name='3rd Year' AND s.status='active' AND NOT EXISTS(SELECT 1 FROM student_fee_plan_assignments a WHERE a.institution_id=s.institution_id AND a.student_id=s.id AND a.fee_plan_id=? AND a.status='active')",'iii',[$institutionId,$sessionId,$packageId])[0];
$assignments=v24Rows($db,"SELECT COUNT(*) c,COALESCE(SUM(contract_gross_amount),0) gross,COALESCE(SUM(contract_discount_amount),0) discount,COALESCE(SUM(contract_net_amount),0) net FROM student_fee_plan_assignments WHERE institution_id=? AND fee_plan_id=? AND status='active'",'ii',[$institutionId,$packageId])[0];
$invoices=v24Rows($db,'SELECT COUNT(*) c,COALESCE(SUM(total_amount),0) total,COALESCE(SUM(paid_amount),0) paid,COALESCE(SUM(total_amount-paid_amount),0) balance FROM fee_invoices WHERE institution_id=? AND fee_plan_id=?','ii',[$institutionId,$packageId])[0];
$statuses=v24Rows($db,'SELECT status,COUNT(*) c FROM fee_invoices WHERE institution_id=? AND fee_plan_id=? GROUP BY status ORDER BY status','ii',[$institutionId,$packageId]);
$payments=v24Rows($db,"SELECT p.student_id,p.payment_date,p.amount,p.transaction_ref FROM fee_payments p JOIN fee_invoices i ON i.institution_id=p.institution_id AND i.id=p.invoice_id WHERE p.institution_id=? AND i.fee_plan_id=? AND p.status='captured' ORDER BY p.id",'ii',[$institutionId,$packageId]);
$actual=[];foreach($payments as$row)$actual[(int)$row['student_id'].'|'.$row['payment_date'].'|'.number_format((float)$row['amount'],2,'.','').'|'.$row['transaction_ref']]=true;
$suspended=v24Rows($db,"SELECT COUNT(DISTINCT student_id) c FROM student_admission_status_history WHERE institution_id=? AND action_type='management_roster_reconcile' AND status_after='suspended' AND reason='Not present in management-confirmed Batch-2024 active roster'",'i',[$institutionId])[0];
$restored=v24Rows($db,"SELECT s.id,s.class_name,s.status,sa.class_name admission_class,sa.status admission_status FROM students s JOIN student_admissions sa ON sa.id=(SELECT MAX(x.id) FROM student_admissions x WHERE x.institution_id=s.institution_id AND x.student_id=s.id) WHERE s.institution_id=? AND s.id=19814",'i',[$institutionId])[0]??[];
$auditEvents=v24Rows($db,"SELECT COUNT(*) c FROM audit_events WHERE institution_id=? AND action_code='FEE_HISTORY_IMPORTED' AND target_id LIKE '%-Y3'",'i',[$institutionId])[0];
$db->rollback();
$missing=array_keys(array_diff_key($expected,$actual));$extra=array_keys(array_diff_key($actual,$expected));$exactPayments=!$missing&&!$extra&&count($actual)===count($expected);
$result=['package_id'=>$packageId,'active_roster_students'=>(int)$active['c'],'active_outside_roster'=>(int)$outside['c'],'suspended_outside_roster'=>(int)$suspended['c'],'assignments'=>$assignments,'invoices'=>$invoices,'invoice_statuses'=>$statuses,'payments'=>['count'=>count($payments),'total'=>number_format(array_sum(array_column($payments,'amount')),2,'.',''),'exact_workbook_match'=>$exactPayments,'missing_count'=>count($missing),'extra_count'=>count($extra),'missing_examples'=>array_slice($missing,0,5),'extra_examples'=>array_slice($extra,0,5)],'restored_student'=>$restored,'audit_events'=>(int)$auditEvents['c']];
$ok=(int)$active['c']===722&&(int)$outside['c']===0&&(int)$suspended['c']===48&&(int)$assignments['c']===722&&abs((float)$assignments['net']-16431900)<.005&&(int)$invoices['c']===722&&abs((float)$invoices['total']-16431900)<.005&&abs((float)$invoices['paid']-4369950)<.005&&count($payments)===225&&$exactPayments&&($restored['class_name']??'')==='3rd Year'&&($restored['status']??'')==='active'&&($restored['admission_class']??'')==='3rd Year'&&($restored['admission_status']??'')==='active'&&(int)$auditEvents['c']>=1;
$result['verified']=$ok;echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;if(!$ok)exit(1);
