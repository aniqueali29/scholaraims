<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !isset($summaryImpact,$analystId)) exit(1);

$runWorker=static function(int $steps) use ($tenant,$analystId) {
    $process=proc_open([PHP_BINARY,__DIR__.'/../../tools/run_exam_impact_worker.php',
        "--institution=$tenant","--actor=$analystId","--batches=$steps"],[0=>STDIN,1=>['pipe','w'],2=>STDERR],$pipes);
    $output=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    policyExpect(proc_close($process)===0,'Impact CLI failed: '.$output);
};
$jobId=$analyst->queueImpact(0,$scenario)['id'];
$readPayload=static function(int $id) use ($tenant,$analystId,$conn):array {
    $stmt=$conn->prepare('SELECT checkpoint_json,summary_json FROM exam_impact_jobs WHERE institution_id=? AND actor_id=? AND id=?');
    $stmt->bind_param('iii',$tenant,$analystId,$id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
};
$firstPayload=$readPayload($jobId)['checkpoint_json'];
policyExpect(isset(json_decode($firstPayload,true)['sealed']),'Unprotected initial checkpoint');
policyDenied(fn()=>$analyst->queueImpact(0,$scenario));
policyDenied(fn()=>$maker->advanceImpact($jobId,0));
policyDenied(fn()=>$outside->cancelImpact($jobId,0));
$withoutRight($analystId,$rights.',exam_results','exam_results',fn()=>$analyst->advanceImpact($jobId,0));
$brokenWorker=new AcademicPolicyService($conn,$tenant,$analystId,$failAudit);
try {
    $brokenWorker->advanceImpact($jobId,0);
    throw new RuntimeException('Missing checkpoint audit');
} catch (RuntimeException $error) {
    policyExpect(str_contains($error->getMessage(),'audit record'),'Unexpected checkpoint failure');
}
policyExpect($analyst->impactJob()['revision']===0,'Checkpoint survived failed audit');
$runWorker(1);
$progress=$analyst->impactJob();
policyExpect($progress['processed']===2000 && $progress['summary']===null && $progress['revision']===1,'Intermediate results visible');
policyDenied(fn()=>$analyst->advanceImpact($jobId,0));
if (isset($race)) {
    $race('impact',[$analystId,$analystId],[[$jobId,1],[$jobId,1]],'Comparison already changed. Refresh the status.');
    policyExpect($analyst->impactJob()['processed']===4000,'Competing checkpoints double counted results');
}
$runWorker(100);
$finished=$analyst->impactJob();
$expected=array_diff_key($summaryImpact,['details'=>true,'paging'=>true]);
policyExpect($finished['state']==='complete' && $finished['summary']==$expected,'Background and synchronous summaries disagree');
$stored=$readPayload($jobId);
policyExpect($stored['checkpoint_json']===null && !str_contains($stored['summary_json'],'compared'),'Unprotected completed summary');
$insertFixture('UPDATE exam_impact_jobs SET summary_json=? WHERE institution_id=? AND actor_id=? AND id=?',
    'siii',$firstPayload,$tenant,$analystId,$jobId);
policyDenied(fn()=>$analyst->impactJob());
$insertFixture('UPDATE exam_impact_jobs SET summary_json=? WHERE institution_id=? AND actor_id=? AND id=?',
    'siii',$stored['summary_json'],$tenant,$analystId,$jobId);
$auditQuery=$conn->prepare("SELECT COUNT(*) FROM audit_events WHERE institution_id=? AND actor_user_id=? AND target_id=?
    AND target_type='exam_impact_job' AND action_code='EXAM_IMPACT_JOB_CHANGED'");
$auditQuery->bind_param('iii',$tenant,$analystId,$jobId);
$auditQuery->execute();
policyExpect((int)$auditQuery->get_result()->fetch_row()[0]===$finished['revision']+1,'Missing or duplicate job audit records');
policyDenied(fn()=>$analyst->advanceImpact($jobId,$finished['revision']));
$cancelId=$analyst->queueImpact($impactDraft['id'],$scenario)['id'];
$analyst->cancelImpact($cancelId,0);
policyDenied(fn()=>$analyst->advanceImpact($cancelId,0));
$replay=$analyst->queueImpact(0,$scenario)['id'];
$insertFixture('UPDATE exam_impact_jobs SET checkpoint_json=? WHERE institution_id=? AND actor_id=? AND id=?',
    'siii',$firstPayload,$tenant,$analystId,$replay);
policyExpect($analyst->advanceImpact($replay,0)['change']==='stale' && $readPayload($replay)['checkpoint_json']===null,
    'Checkpoint from a different job accepted');
$older=$analyst->queueImpact(0,$scenario)['id'];
$oldCheckpoint=$readPayload($older)['checkpoint_json'];
$analyst->advanceImpact($older,0);
$insertFixture('UPDATE exam_impact_jobs SET checkpoint_json=? WHERE institution_id=? AND actor_id=? AND id=?',
    'siii',$oldCheckpoint,$tenant,$analystId,$older);
policyExpect($analyst->advanceImpact($older,1)['change']==='stale','Outdated checkpoint replayed');
echo "Protected summary, job binding, older checkpoint rejection and cleanup passed\n";
$driftId=$analyst->queueImpact(0,$singleImpact)['id'];
$analyst->advanceImpact($driftId,0);
$insertFixture('UPDATE examination_results SET final_percentage=23 WHERE institution_id=? AND academic_session_id=? AND subject_id=? ORDER BY id LIMIT 1',
    'iii',$tenant,$session,$mapping);
for ($step=1;$step<10;$step++) {
    $change=$analyst->advanceImpact($driftId,$step);
    if ($change['change']==='stale') break;
}
policyExpect($analyst->impactJob()['state']==='stale' && $analyst->impactJob()['summary']===null,'Mixed snapshot released');
echo "Worker resume, report parity, ownership, revocation, audit rollback, cancellation and stale evidence passed\n";
