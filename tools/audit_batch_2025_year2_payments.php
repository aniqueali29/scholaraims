<?php
declare(strict_types=1);

/** Independently reconcile every Batch-2025 Year-2 Excel payment to live finance rows. */
require_once __DIR__ . '/cli_only.php';

const AY2_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const AY2_DIR = __DIR__ . '/../outputs/batch-2025-import-package';

function ay2Fail(string $message): never { fwrite(STDERR, $message . PHP_EOL); exit(1); }
function ay2Csv(string $path): array {
    $handle = fopen($path, 'rb'); if (!$handle) ay2Fail("Cannot read {$path}");
    $header = fgetcsv($handle); if (!$header) ay2Fail("Missing header in {$path}");
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]); $rows = [];
    while (($values = fgetcsv($handle)) !== false) {
        if (count($values) !== count($header)) ay2Fail("Malformed row in {$path}");
        $rows[] = array_combine($header, $values);
    }
    fclose($handle); return $rows;
}
function ay2Env(string $path): array {
    $env=[]; foreach (@file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line=trim($line); if($line===''||str_starts_with($line,'#')||!str_contains($line,'='))continue;
        [$key,$value]=explode('=',$line,2);$env[trim($key)]=trim(trim($value),"\"'");
    }
    foreach(['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'] as $key)if(empty($env[$key]))ay2Fail("Missing {$key}");
    return $env;
}

$env=ay2Env(AY2_ENV);$auditRows=ay2Csv(AY2_DIR.'/second_year_portal_audit.csv');$sourcePayments=ay2Csv(AY2_DIR.'/batch_2025_payments.csv');
$studentBySource=[];foreach($auditRows as $row)$studentBySource[(int)$row['source_record_index']]=(int)$row['student_id'];
$expected=[];$expectedByStudent=[];
foreach($sourcePayments as $row){
    if((int)$row['academic_year_no']!==2)continue;$source=(int)$row['source_record_index'];if(!isset($studentBySource[$source]))ay2Fail("Unmapped source {$source}");
    $voucher=trim((string)$row['voucher_no']);$date=trim((string)$row['payment_date']);
    if((int)$row['date_issue']===1&&trim((string)$row['payment_date_raw'])==='27/10/226'&&$voucher==='F-00066')$date='2026-10-27';
    $item=['source_record_index'=>$source,'student_id'=>$studentBySource[$source],'roll_no'=>(string)$row['roll_no'],'voucher'=>$voucher,'payment_date'=>$date,'amount'=>round((float)$row['amount'],2),'source_row'=>(int)$row['source_row']];
    if(isset($expected[strtolower($voucher)]))ay2Fail("Duplicate source voucher {$voucher}");$expected[strtolower($voucher)]=$item;
    $expectedByStudent[$item['student_id']]=round(($expectedByStudent[$item['student_id']]??0)+$item['amount'],2);
}
if(count($expected)!==215||abs(array_sum(array_column($expected,'amount'))-4249000)>=.005)ay2Fail('Source control failed.');

mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);$db=mysqli_init();$db->options(MYSQLI_OPT_CONNECT_TIMEOUT,15);$db->real_connect($env['DB_HOST'],$env['DB_USER'],$env['DB_PASS'],$env['DB_NAME'],(int)$env['DB_PORT']);$db->set_charset('utf8mb4');
$sql="SELECT p.id payment_id,p.student_id,p.invoice_id,p.transaction_ref voucher,p.payment_date,p.amount,p.status,
             i.fee_plan_id,i.academic_year_no,i.total_amount invoice_total,i.paid_amount invoice_paid,i.status invoice_status,
             COALESCE((SELECT SUM(ii.paid_amount) FROM fee_invoice_items ii WHERE ii.institution_id=i.institution_id AND ii.invoice_id=i.id),0) item_paid
      FROM fee_payments p JOIN fee_invoices i ON i.institution_id=p.institution_id AND i.id=p.invoice_id
      WHERE p.institution_id=1 AND i.fee_plan_id=3899 AND i.academic_year_no=2 ORDER BY p.id";
$live=[];foreach($db->query($sql)->fetch_all(MYSQLI_ASSOC) as $row){$key=strtolower(trim((string)$row['voucher']));if(isset($live[$key]))ay2Fail("Duplicate live voucher {$row['voucher']}");$live[$key]=$row;}
$missing=[];$mismatched=[];$unexpected=[];
foreach($expected as $key=>$source){
    $row=$live[$key]??null;if(!$row){$missing[]=$source;continue;}
    $issues=[];if((int)$row['student_id']!==$source['student_id'])$issues[]='student';if((string)$row['payment_date']!==$source['payment_date'])$issues[]='date';if(abs((float)$row['amount']-$source['amount'])>=.005)$issues[]='amount';if($row['status']!=='captured')$issues[]='status';if((int)$row['fee_plan_id']!==3899)$issues[]='package';if((int)$row['academic_year_no']!==2)$issues[]='year';
    if($issues)$mismatched[]=['source'=>$source,'live'=>$row,'issues'=>$issues];
}
foreach($live as $key=>$row)if(!isset($expected[$key]))$unexpected[]=$row;

$invoiceSql="SELECT i.student_id,i.id invoice_id,i.total_amount,i.paid_amount invoice_paid,i.status,
    COALESCE(SUM(ii.paid_amount),0) item_paid,
    COALESCE((SELECT SUM(p.amount) FROM fee_payments p WHERE p.institution_id=i.institution_id AND p.invoice_id=i.id AND p.status='captured'),0) payment_total
    FROM fee_invoices i LEFT JOIN fee_invoice_items ii ON ii.institution_id=i.institution_id AND ii.invoice_id=i.id
    WHERE i.institution_id=1 AND i.fee_plan_id=3899 AND i.academic_year_no=2 GROUP BY i.id ORDER BY i.student_id";
$invoiceMismatch=[];$invoiceCount=0;$invoiceTotal=0.0;$invoicePaid=0.0;$capturedTotal=0.0;
foreach($db->query($invoiceSql)->fetch_all(MYSQLI_ASSOC) as $row){$invoiceCount++;$invoiceTotal+=(float)$row['total_amount'];$invoicePaid+=(float)$row['invoice_paid'];$capturedTotal+=(float)$row['payment_total'];$expectedPaid=$expectedByStudent[(int)$row['student_id']]??0.0;$issues=[];if(abs((float)$row['invoice_paid']-$expectedPaid)>=.005)$issues[]='invoice_paid';if(abs((float)$row['item_paid']-$expectedPaid)>=.005)$issues[]='item_paid';if(abs((float)$row['payment_total']-$expectedPaid)>=.005)$issues[]='captured_total';if($issues)$invoiceMismatch[]=['student_id'=>(int)$row['student_id'],'expected_paid'=>$expectedPaid,'live'=>$row,'issues'=>$issues];}

$example=$expected['f-00239']??null;$exampleLive=$live['f-00239']??null;$firstExample=$expected['7373']??null;$firstExampleLive=$live['7373']??null;
$report=['generated_at_utc'=>gmdate('c'),'source_payment_count'=>count($expected),'source_payment_total'=>array_sum(array_column($expected,'amount')),'live_payment_count'=>count($live),'live_payment_total'=>array_sum(array_map(static fn(array $r):float=>(float)$r['amount'],$live)),'missing_count'=>count($missing),'mismatch_count'=>count($mismatched),'unexpected_count'=>count($unexpected),'invoice_count'=>$invoiceCount,'invoice_total'=>round($invoiceTotal,2),'invoice_paid_total'=>round($invoicePaid,2),'captured_payment_total'=>round($capturedTotal,2),'invoice_mismatch_count'=>count($invoiceMismatch),'highlighted_student'=>['roll_no'=>'25-DAE-ELT-M-R-111','expected_payments'=>[$firstExample,$example],'live_payments'=>[$firstExampleLive,$exampleLive]],'missing'=>$missing,'mismatched'=>$mismatched,'unexpected'=>$unexpected,'invoice_mismatches'=>$invoiceMismatch];
$output=AY2_DIR.'/year2_payment_rescan.json';file_put_contents($output,json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));echo json_encode(array_diff_key($report,array_flip(['missing','mismatched','unexpected','invoice_mismatches'])),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;echo "Report: {$output}\n";
