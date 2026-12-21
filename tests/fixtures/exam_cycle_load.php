<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !isset($insertFixture) || !in_array($servername,['127.0.0.1','localhost'],true)
    || !preg_match('/^dev_test_exam_[a-z0-9]+$/iD',$conn->query('SELECT DATABASE()')->fetch_row()[0])) exit(1);

$size=in_array('--stress',$argv,true)?10000:2000;
$stress=$size===10000;
$papersPerCycle=10;
$perPaper=$stress?1000:$size;
$script=$policy;
$script['components']=[];
$sample=[];
foreach (['written','lab','oral','quiz','project'] as $part) {
    $script['components'][]=['key'=>$part,'max'=>100,'weight_bps'=>2000];
    $sample[$part]='80';
}
$versionLoad=$editor->draft('DEV_TEST_LOAD',0,$script);
$sendLoad=$editor->submit($versionLoad['id'],$versionLoad['digest'],[$sample]);
$reviewer->review($versionLoad['id'],$sendLoad['review_digest'],'approved','DEV_TEST load');
$classLoad=$insertFixture("INSERT INTO academic_classes(institution_id,class_name,academic_year_no,sequence_no,is_active)
    VALUES (?,'DEV_TEST_Load',2,2,1)",'i',$tenant);
for ($offset=0;$offset<$size;$offset+=100) {
    $data=[];
    for ($n=1;$n<=100;$n++) array_push($data,$tenant,$session,'DEV_TEST_L_'.$tenant.'_'.($offset+$n),$tech);
    $insertFixture("INSERT INTO students(institution_id,session_id,roll_no,name,class_name,technology_id) VALUES ".
        implode(',',array_fill(0,100,"(?,?,?,'DEV_TEST_Load','DEV_TEST_Load',?)")),str_repeat('iisi',100),...$data);
}
$insertFixture("INSERT INTO student_admissions(institution_id,student_id,roll_number,academic_session_id,department_id,
    technology_id,academic_class_id,class_name,section,admission_date,legacy_import_key)
    SELECT institution_id,id,roll_no,session_id,?,?,?,'DEV_TEST_Load',IF(?=1,CONCAT('G',MOD(id,10)),'C'),?,roll_no FROM students
    WHERE institution_id=? AND class_name='DEV_TEST_Load' AND session_id=?",'iiiisii',$department,$tech,$classLoad,(int)$stress,$today,$tenant,$session);
$measurements=[];
$measure=static function(string $stage,callable $call) use (&$measurements,$conn) {
    $before=mysqli_get_connection_stats($conn)['com_stmt_execute'];
    $start=hrtime(true);
    $out=$call();
    $ms=(hrtime(true)-$start)/1e6;
    $measurements[$stage][]=[$ms,mysqli_get_connection_stats($conn)['com_stmt_execute']-$before];
    return $out;
};
$loadStart=hrtime(true);
for ($paperIndex=1;$paperIndex<=$papersPerCycle;$paperIndex++) {
    $codeLoad='LOAD'.$paperIndex;
    $subjectLoad=$insertFixture("INSERT INTO subjects(institution_id,technology_id,subject_name,code,class_name,academic_class_id,section)
        VALUES (?,?,?,?,'DEV_TEST_Load',?,?)",'iissis',$tenant,$tech,'DEV_TEST_'.$codeLoad,$codeLoad,$classLoad,$stress?'G'.($paperIndex-1):null);
    $editor->planAssignment($versionLoad['id'],['subject_id'=>$subjectLoad]+$window);
    $paramsLoad=['code'=>'DEV_TEST_LOAD','subject_id'=>$subjectLoad]+$gate;
    $previewLoad=$registrar->previewPaper($paramsLoad);
    policyExpect(count($previewLoad['people'])===$perPaper,'Load fixture count');
    $registrationLoad=$registrar->submitPaper($paramsLoad,$previewLoad['digest'],array_column($previewLoad['people'],'admission_id'));
    $paperLoad=$registrationLoad['id'];
    $measure('freeze',fn()=>$signer->reviewPaper($paperLoad,$registrationLoad['digest'],'frozen','DEV_TEST load'));
    $entryHash=$assessor->previewEntry($paperLoad)['digest'];
    $written=$measure('entry',fn()=>$assessor->recordEntry($paperLoad,$entryHash));
    policyExpect($written['written']===$perPaper,'Missing entry decisions');
    foreach ([false,true] as $checking) {
        $officer=$checking?$verifier:$marker;
        $loadMembers=$measure('sheet',fn()=>$officer->markSheet($paperLoad,$checking))['members'];
        foreach (array_chunk($loadMembers,100) as $chunk) {
            $entries=[];
            foreach ($chunk as $m) {
                $entries[]=array_intersect_key($m,array_flip(['candidate_id','revision','digest','entry_id']))+
                    ($checking?['reason'=>'DEV_TEST independent check']:['kind'=>'marks','marks'=>$sample]);
            }
            $operation=$checking?'verified':'submitted';
            $summaryLoad=$measure($operation,fn()=>$officer->writeMarks($paperLoad,$operation,$entries));
            policyExpect($summaryLoad['count']===100,'Incomplete batch');
        }
    }
    unset($previewLoad,$loadMembers);
    printf("Paper %d verified %d entries after %.2fs\n",$paperIndex,$perPaper,(hrtime(true)-$loadStart)/1e9);
}
$loadCycle=$registrar->paper($paperLoad,false)['cycle_id'];
$loadDigest=$publisher->publication($loadCycle)['digest'];
$publisher->activateCycle($loadCycle,0,$loadDigest,'pending','DEV_TEST load',$today);
$releaser->activateCycle($loadCycle,1,$loadDigest,'managed','DEV_TEST load');
$loadManifest=$measure('release preview',fn()=>$publisher->publication($loadCycle))['manifest'];
$measure('request',fn()=>$publisher->publish($loadCycle,'pending',0,$loadManifest,'DEV_TEST request',0));
$measure('publish',fn()=>$releaser->publish($loadCycle,'published',1,$loadManifest,'DEV_TEST approved',0));
for ($i=0;$i<3;$i++) {
    $loadRows=$measure('gazette',fn()=>$auditor->gazette($loadCycle,0,0,$i+1));
    policyExpect($loadRows['total']===$perPaper*$papersPerCycle && count($loadRows['rows'])===25,'Gazette mismatch');
}
$loadCsv=$measure('full CSV',fn()=>$exporter->gazette($loadCycle,$loadRows['release']['id'],0,1,true));
policyExpect($loadCsv['total']===$loadRows['total'] && substr_count($loadCsv['csv'],"\n")===$loadRows['total']+1,'Incomplete load export');
unset($loadCsv);
foreach ($measurements as $key=>$series) {
    $times=array_column($series,0);
    $cold=array_shift($times);
    sort($times);
    printf("%s first %.1f ms, warm p95 %s ms, max statements %d, n=%d\n",$key,$cold,
        $times?round($times[(int)ceil(count($times)*.95)-1],1):'n/a',max(array_column($series,1)),count($series));
}
printf("Full workload %.2fs peak %.2f MiB\n",(hrtime(true)-$loadStart)/1e9,memory_get_peak_usage(true)/1048576);
