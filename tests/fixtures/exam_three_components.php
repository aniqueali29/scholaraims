<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !isset($insertFixture,$poolRef)) exit(1);

// A03. The independent expected value is 40 + 25.2 + 17 = 82.20.
$triple=$policy;
$triple['components']=[
    ['key'=>'written','max'=>'100','weight_bps'=>5000],
    ['key'=>'practical','max'=>'50','weight_bps'=>3000],
    ['key'=>'oral','max'=>'20','weight_bps'=>2000],
];
$points=['written'=>'80','practical'=>'42','oral'=>'17'];
$previewScore=$editor->simulate($triple,[$points])[0]['score'];
$tripleDraft=$editor->draft('DEV_TEST_TRIPLE',0,$triple);
$tripleSub=$editor->submit($tripleDraft['id'],$tripleDraft['digest'],[$points]);
$reviewer->review($tripleDraft['id'],$tripleSub['review_digest'],'approved','DEV_TEST three components');
$tripleSubject=$insertFixture("INSERT INTO subjects(institution_id,technology_id,subject_name,code,class_name,academic_class_id)
    VALUES (?,?,'DEV_TEST Composite','DEV_TEST_A03','DEV_TEST_Year1',?)",'iii',$tenant,$tech,$class);
$replayDefault=in_array('--replay-default',$argv,true);
$tripleScope=['subject_id'=>$tripleSubject]+$window;
$defaultScope=['starts_on'=>$today]+$default;
if ($replayDefault) {
    // The earlier A09 session/program intersection takes precedence over a default.
    $editor->withdrawAssignment($second['id']);
    policyExpect($editor->resolveAssignment($tripleScope)===null,'A16 needs an unassigned subject');
}
$tripleAssignment=$editor->planAssignment($tripleDraft['id'],$replayDefault?$defaultScope:$tripleScope);
policyExpect($editor->resolveAssignment($tripleScope)['id']===$tripleAssignment['id'],'Unexpected A03 assignment');
$paramsTriple=['code'=>'DEV_TEST_A03','subject_id'=>$tripleSubject]+$gate;
$registrationTriple=$registrar->submitPaper($paramsTriple,$registrar->previewPaper($paramsTriple)['digest'],[$admission]);
$paperTriple=$registrationTriple['id'];
$signer->reviewPaper($paperTriple,$registrationTriple['digest'],'frozen','DEV_TEST three components');
$assessor->recordEntry($paperTriple,$assessor->previewEntry($paperTriple)['digest']);
$marker->writeMarks($paperTriple,'submitted',[$poolRef($paperTriple)+['kind'=>'marks','marks'=>$points]]);
$verifier->writeMarks($paperTriple,'verified',[$poolRef($paperTriple)+['reason'=>'DEV_TEST checked']]);
$storedTriple=$marker->markSheet($paperTriple,false)['members'][0]['result'];
$cycleTriple=$registrar->paper($paperTriple,false)['cycle_id'];
$authorityTriple=$publisher->publication($cycleTriple)['digest'];
$publisher->activateCycle($cycleTriple,0,$authorityTriple,'pending','DEV_TEST three components',$today);
$releaser->activateCycle($cycleTriple,1,$authorityTriple,'managed','DEV_TEST approved');
$panelTriple=$publisher->publicationPanel($cycleTriple);
$publisher->publish($cycleTriple,'pending',0,$panelTriple['manifest'],'DEV_TEST three components',0);
$releaser->publish($cycleTriple,'published',1,$panelTriple['manifest'],'DEV_TEST approved',0);
$traces=array_values(array_filter($readTranscript(),static fn($r)=>$r['cycle']==='DEV_TEST_A03'));
policyExpect(count($traces)===1,'Three component transcript missing');
foreach ([$storedTriple,$panelTriple['items'][0],$traces[0]] as $record) {
    policyExpect($record['marks']==$points,'Lost component during publication');
    foreach (['final_percentage'=>'82.20','grade'=>'A+','status'=>'pass'] as $key=>$value) {
        policyExpect($previewScore[$key]===$value && $record['score'][$key]===$value,'Three component mismatch in '.$key);
    }
}
$releaseTriple=$auditor->gazette($cycleTriple);
$gazetteTriple=$releaseTriple['rows'][0];
$csvTriple=$exporter->gazette($cycleTriple,$releaseTriple['release']['id'],0,1,true)['csv'];
$lines=preg_split('/\R/',trim($csvTriple));
policyExpect(count($lines)===2,'Unexpected three component CSV rows');
$parseCsv=static fn($line)=>str_getcsv($line,',','"','');
$exportTriple=array_combine($parseCsv($lines[0]),$parseCsv($lines[1]));
foreach ([$gazetteTriple,$exportTriple] as $report) {
    policyExpect($report['Percentage']==='82.20' && $report['Grade']==='A+' && $report['Status']==='pass','Gazette grade changed');
    policyExpect($report['Components']==='written 80/100 (50% weight) | practical 42/50 (30% weight) | oral 17/20 (20% weight)','Gazette components changed');
}
if (in_array('--print-fixture',$argv,true)) {
    echo 'DEV_TEST_A03_JSON='.json_encode($traces,JSON_THROW_ON_ERROR)."\n";
    $paperList=array_values(array_filter($registrar->papers(false),static fn($p)=>$p['id']===$paperTriple));
    echo 'DEV_TEST_A03_GAZETTE='.json_encode(['papers'=>$paperList,'report'=>$releaseTriple],JSON_THROW_ON_ERROR)."\n";
}
echo "Three-component preview, verified revision, publication panel, transcript, gazette and CSV agree\n";

if ($replayDefault) {
    $editor->withdrawAssignment($tripleAssignment['id']);
    $replacement=$editor->planAssignment($id,$defaultScope);
    policyExpect($editor->resolveAssignment($tripleScope)['id']===$replacement['id'],'Default did not change');
    $insertFixture("UPDATE subjects SET subject_name='DEV_TEST_ARCHIVED',is_archived=1 WHERE institution_id=? AND id=?",
        'ii',$tenant,$tripleSubject);
    try {
        $snapshot=$registrar->paper($paperTriple,false)['binding'];
        $replayed=ExamEvaluator::evaluateScore(ExamEligibility::scoring($snapshot['policy']),$traces[0]['marks']);
        policyExpect((int)$snapshot['version_id']===(int)$tripleDraft['id'] &&
            $snapshot['label']===$traces[0]['policy'] && $replayed===$previewScore,'A16 source or exact score changed');
        $after=array_values(array_filter($readTranscript(),static fn($r)=>$r['cycle']==='DEV_TEST_A03'));
        policyExpect($after===$traces && $auditor->gazette($cycleTriple)['rows']===$releaseTriple['rows'],
            'A11 or A16 historical transcript or gazette drift');
    } finally {
        $insertFixture("UPDATE subjects SET subject_name='DEV_TEST Composite',is_archived=0 WHERE institution_id=? AND id=?",
            'ii',$tenant,$tripleSubject);
        $editor->withdrawAssignment($replacement['id']);
    }
    echo "A11 and A16 frozen version, score, transcript and gazette survived default change and archival\n";
}
