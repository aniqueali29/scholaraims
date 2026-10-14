<?php
declare(strict_types=1);
require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/FoxPro2026IncrementalContractService.php';

$o=getopt('',['institution-id:','session-id:','source::','expected-count::','expected-hash::','backup-file::','execute']);
$institution=(int)($o['institution-id']??0);$session=(int)($o['session-id']??0);
$config=require __DIR__.'/migration_config.php';
$source=(string)($o['source']??(rtrim((string)$config['source_directory'],'\\/').DIRECTORY_SEPARATOR.'addmition.dbf'));
if($institution<=0||$session<=0||!is_file($source)){fwrite(STDERR,"Valid --institution-id, --session-id, and --source are required.\n");exit(2);}
$service=new FoxPro2026IncrementalContractService($conn,$institution,$session,$source);
try{$preview=$service->preview();}catch(Throwable $e){fwrite(STDERR,"Preview failed: {$e->getMessage()}\n");exit(1);}
echo "FoxPro 2026-2027 incremental contract reconciliation\nMode: ".(isset($o['execute'])?'EXECUTE':'DRY-RUN')."\n";
foreach(['candidate_count','installment_count','deferred_count','review_count','issued_total_before','issued_total_after','preserved_paid_total','unbilled_total','preview_hash'] as $key)echo "$key: {$preview[$key]}\n";
foreach(array_slice($preview['candidates'],0,20) as $r)echo "SAFE {$r['roll_no']} | {$r['mode']} | paid {$r['paid_total']} | unbilled {$r['unbilled_net']} | next ".($r['next_due_date']??'April settlement')."\n";
foreach(array_slice($preview['manual_review'],0,20) as $r)echo "REVIEW {$r['roll_no']} | {$r['reason']}\n";
if(!isset($o['execute'])){echo "Dry-run only. No records changed.\n";exit(0);}
$count=(int)($o['expected-count']??-1);$hash=trim((string)($o['expected-hash']??''));$backup=trim((string)($o['backup-file']??''));
if($count<0||!preg_match('/^[a-f0-9]{64}$/i',$hash)||!is_file($backup)||filesize($backup)<1024*1024){fwrite(STDERR,"Execute requires exact --expected-count, --expected-hash, and an existing SQL --backup-file of at least 1 MB.\n");exit(2);}
$manifest=['created_at'=>date(DATE_ATOM),'database'=>$conn->query('SELECT DATABASE()')->fetch_row()[0]??'','backup_file'=>realpath($backup),'backup_sha256'=>hash_file('sha256',$backup),'preview'=>$preview];
$dir=dirname(__DIR__).'/storage/backups';if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))throw new RuntimeException('Could not create manifest directory.');
$path=$dir.'/foxpro_2026_incremental_contracts_'.date('Ymd_His').'.json';if(file_put_contents($path,json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX)===false)throw new RuntimeException('Could not write manifest.');
$result=$service->apply($hash,$count,'system-cli');if(($result['status']??'')!=='success'){fwrite(STDERR,"Reconciliation failed: ".($result['message']??'unknown')."\n");exit(1);}echo "Committed. Manifest: $path\nCaptured cash unchanged: {$result['captured_cash_after']}\n";
