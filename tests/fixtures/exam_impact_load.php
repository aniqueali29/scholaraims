<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !isset($insertFixture) || !in_array($servername,['127.0.0.1','localhost'],true)
    || !preg_match('/^dev_test_exam_[a-z0-9]+$/iD',$conn->query('SELECT DATABASE()')->fetch_row()[0])) exit(1);

$impactProgram=$insertFixture("INSERT INTO technologies(dept_id,name) VALUES (?,'DEV_TEST_Impact')",'i',$department);
$baseline=$insertFixture("INSERT INTO exam_policies(institution_id,name,is_default) VALUES (?,'DEV_TEST_Impact',0)",'i',$tenant);
$package=$policy;
$package['components']=[];
$submittedMarks=[];
foreach (['written','lab','oral','project','quiz'] as $key) {
    $package['components'][]=['key'=>$key,'max'=>'100','weight_bps'=>2000];
    $submittedMarks[$key]='65';
    $insertFixture("INSERT INTO exam_policy_components(institution_id,policy_id,component_key,label,weight_percentage)
        VALUES (?,?,?,?,20)",'iiss',$tenant,$baseline,$key,$key);
}
$impactDraft=$editor->draft('DEV_TEST_IMPACT',0,$package);
$proposal=$editor->submit($impactDraft['id'],$impactDraft['digest'],[$submittedMarks]);
$reviewer->review($impactDraft['id'],$proposal['review_digest'],'approved','DEV_TEST large comparison');
$stress=in_array('--stress',$argv,true);
$candidates=$stress ? 10000 : 2000;
$attempts=$candidates*10;
for ($offset=0;$offset<$candidates;$offset+=100) {
    $args=[];
    for ($i=1;$i<=100;$i++) array_push($args,$tenant,$session,'DEV_TEST_IMPACT_'.sprintf('%05d',$offset+$i),$impactProgram);
    $insertFixture("INSERT INTO students(institution_id,session_id,roll_no,name,class_name,technology_id) VALUES ".
        implode(',',array_fill(0,100,"(?,?,?,'DEV_TEST_Impact','DEV_TEST_Year1',?)")),str_repeat('iisi',100),...$args);
}
$scenario=['session_id'=>$session,'technology_id'=>$impactProgram,'subject_id'=>0,'starts_on'=>$today];
for ($i=1;$i<=10;$i++) {
    $label='DEV_TEST_SUBJECT_'.$i;
    $mapping=$insertFixture("INSERT INTO subjects(institution_id,technology_id,subject_name,code,class_name,academic_class_id)
        VALUES (?,?,?,?,'DEV_TEST_Year1',?)",'iissi',$tenant,$impactProgram,$label,$label,$class);
    $editor->planAssignment($impactDraft['id'],['subject_id'=>$mapping]+$scenario);
    $insertFixture("INSERT INTO examination_results(institution_id,academic_session_id,student_id,subject_id,
        policy_id,component_marks,status,grade,final_percentage)
        SELECT institution_id,session_id,id,?,?,?,'fail','F',25 FROM students
        WHERE institution_id=? AND technology_id=? AND session_id=?",'iisiii',
        $mapping,$baseline,json_encode($submittedMarks),$tenant,$impactProgram,$session);
}
$measureImpact=static function() use ($conn,$analyst,$scenario): array {
    $questions=static fn()=>(int)$conn->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch_row()[1];
    $previous=$questions();
    memory_reset_peak_usage();
    $start=hrtime(true);
    $result=$analyst->impact(0,$scenario);
    $elapsed=(hrtime(true)-$start)/1e9;
    return [$result,$elapsed,$questions()-$previous-1,memory_get_peak_usage(true)/1048576];
};
[$summaryImpact,$first,$queries,$peak]=$measureImpact();
printf("%d comparisons, first run %.3fs, %d DB questions, %.1f MiB client peak, %s\n",
    $attempts,$first,$queries,$peak,$conn->server_info);
policyExpect($summaryImpact['total']===$attempts && $summaryImpact['compared']===$attempts && $summaryImpact['gained']===$attempts
    && $summaryImpact['students']===$candidates && $summaryImpact['subjects']===10 && count($summaryImpact['details'])===50
    && $summaryImpact['paging']['matched']===$attempts,'Large impact summary');
$cursor=['snapshot'=>$summaryImpact['paging']['snapshot']];
$lastImpact=$analyst->impact(0,$scenario,['page'=>intdiv($attempts,50)-1]+$cursor);
policyExpect($lastImpact['details'][49]['roll']==='DEV_TEST_IMPACT_'.sprintf('%05d',$candidates) && $lastImpact['details'][49]['subject_id']===$mapping,'Last impact row');
$searchImpact=$analyst->impact(0,$scenario,['term'=>'impact_01599','kind'=>'gained']+$cursor);
policyExpect(count($searchImpact['details'])===10 && $searchImpact['paging']['matched']===10 && $searchImpact['total']===$attempts,'Global impact search');
if (in_array('--benchmark',$argv,true)) {
    $times=[];
    for ($run=1;$run<=20;$run++) {
        [$repeat,$seconds,$count,$memory]=$measureImpact();
        policyExpect($summaryImpact===$repeat && $queries===$count,'Warm comparison drift');
        $times[]=$seconds;
        $peak=max($peak,$memory);
        if ($run%5===0) echo "Completed $run warm comparisons\n";
    }
    sort($times,SORT_NUMERIC);
    printf("20 warm runs p50 %.3fs, p95 %.3fs, max %.3fs, peak %.1f MiB\n",$times[9],$times[18],$times[19],$peak);
}
$singleImpact=['subject_id'=>$mapping]+$scenario;
$pilotImpact=$analyst->impact(0,$singleImpact);
$maker->requestPilot($singleImpact,$pilotImpact['pilot']['digest']);
$insertFixture("UPDATE examination_results SET final_percentage=24 WHERE institution_id=? AND academic_session_id=? AND subject_id=? ORDER BY id LIMIT 1",
    'iii',$tenant,$session,$mapping);
policyDenied(fn()=>$analyst->impact(0,$scenario,['page'=>1]+$cursor));
echo "Impact pagination, search, pilot request and snapshot drift passed\n";
if (in_array('--impact-worker',$argv,true)) require __DIR__.'/exam_impact_jobs.php';
