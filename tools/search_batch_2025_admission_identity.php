<?php
declare(strict_types=1);
require_once __DIR__ . '/cli_only.php';

const ID_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const ID_DIR = __DIR__ . '/../outputs/batch-2025-import-package';
function idNorm(string $v): string { return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($v))) ?? ''; }
function idCsv(string $path): array {
    $h=fopen($path,'rb'); $head=fgetcsv($h); $head[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$head[0]); $rows=[];
    while(($v=fgetcsv($h))!==false) $rows[]=array_combine($head,$v); fclose($h); return $rows;
}
function idEnv(string $path): array {
    $out=[]; foreach(file($path,FILE_IGNORE_NEW_LINES) as $line){$line=trim($line);if($line===''||str_starts_with($line,'#')||!str_contains($line,'='))continue;[$k,$v]=explode('=',$line,2);$out[trim($k)]=trim(trim($v),'"\'');}return $out;
}
$env=idEnv($argv[1]??ID_ENV); $institutionId=max(1,(int)($env['DB_INSTITUTION_ID']??1));
$rec=idCsv(ID_DIR.'/live_reconciliation.csv'); $missing=[];
foreach($rec as $r) if($r['reconciliation_status']==='MISSING_STUDENT' && trim($r['excel_student_name'])!=='') $missing[(int)$r['source_record_index']]=$r;
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT); $db=mysqli_init(); $db->options(MYSQLI_OPT_CONNECT_TIMEOUT,12);
$db->real_connect($env['DB_HOST'],$env['DB_USER'],$env['DB_PASS'],$env['DB_NAME'],(int)$env['DB_PORT']); $db->set_charset('utf8mb4');
$db->query('SET SESSION TRANSACTION READ ONLY'); $db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
$schema=$db->real_escape_string($env['DB_NAME']);
$columns=$db->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='{$schema}' AND COLUMN_NAME IN ('name','student_name','candidate_name','candidate_name_at_issue','applicant_name','full_name','father_name') ORDER BY TABLE_NAME,COLUMN_NAME")->fetch_all(MYSQLI_ASSOC);
$byTable=[]; foreach($columns as $c)$byTable[$c['TABLE_NAME']][]=$c['COLUMN_NAME'];
$safeTables=[];
foreach($byTable as $table=>$cols){
    $colRes=$db->query("SHOW COLUMNS FROM `".$db->real_escape_string($table)."`")->fetch_all(MYSQLI_ASSOC);
    $names=array_column($colRes,'Field'); if(!in_array('institution_id',$names,true))continue;
    $nameCols=array_values(array_intersect($cols,['name','student_name','candidate_name','candidate_name_at_issue','applicant_name','full_name']));
    if(!$nameCols)continue; $safeTables[$table]=['names'=>$nameCols,'father'=>in_array('father_name',$cols,true)];
}
$out=[];
foreach($safeTables as $table=>$meta){
    $select=array_unique(array_merge(['id','institution_id'],$meta['names'],$meta['father']?['father_name']:[]));
    $available=array_column($db->query("SHOW COLUMNS FROM `{$table}`")->fetch_all(MYSQLI_ASSOC),'Field'); $select=array_values(array_intersect($select,$available));
    $sql='SELECT '.implode(',',array_map(fn($c)=>"`{$c}`",$select))." FROM `{$table}` WHERE institution_id=?";
    $stmt=$db->prepare($sql); $stmt->bind_param('i',$institutionId); $stmt->execute();
    foreach($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $live){
        foreach($meta['names'] as $nc){$liveName=(string)($live[$nc]??'');if($liveName==='')continue;
            foreach($missing as $idx=>$excel){if(idNorm($liveName)!==idNorm($excel['excel_student_name']))continue;
                $liveFather=(string)($live['father_name']??''); $fatherExact=$liveFather!==''&&idNorm($liveFather)===idNorm($excel['excel_father_name']);
                $out[]=['source_record_index'=>$idx,'excel_roll_no'=>$excel['roll_no'],'excel_student_name'=>$excel['excel_student_name'],'excel_father_name'=>$excel['excel_father_name'],'table_name'=>$table,'record_id'=>$live['id']??'','matched_column'=>$nc,'live_name'=>$liveName,'live_father_name'=>$liveFather,'father_exact'=>$fatherExact?'YES':'NO','decision'=>$fatherExact?'STRONG_EVIDENCE':'REVIEW'];
            }
        }
    } $stmt->close();
}
$db->rollback();
$path=ID_DIR.'/admission_identity_matches.csv';$h=fopen($path,'wb');fwrite($h,"\xEF\xBB\xBF");if($out){fputcsv($h,array_keys($out[0]));foreach($out as $r)fputcsv($h,$r);}fclose($h);
echo 'Identity-bearing tables checked: '.count($safeTables).PHP_EOL; echo 'Exact-name evidence rows: '.count($out).PHP_EOL; echo 'Exact name+father rows: '.count(array_filter($out,fn($r)=>$r['father_exact']==='YES')).PHP_EOL; echo "Output: {$path}".PHP_EOL;
