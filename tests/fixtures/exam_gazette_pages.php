<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !isset($insertFixture)) exit;
$concurrent=in_array('--concurrency',$argv,true);
if ($concurrent) require __DIR__.'/exam_concurrent.php';
$group=[$admission];
for ($n=1;$n<=25;$n++) {
    $roll="DEV_TEST_G_{$tenant}_$n";
    $learner=$insertFixture("INSERT INTO students(institution_id,session_id,roll_no,name,class_name,technology_id)
        VALUES (?,?,?,'DEV_TEST_Pupil','DEV_TEST_Year1',?)",'iisi',$tenant,$session,$roll,$tech);
    $group[]=$insertFixture("INSERT INTO student_admissions(institution_id,student_id,roll_number,academic_session_id,department_id,
        technology_id,academic_class_id,class_name,section,admission_date,legacy_import_key)
        VALUES (?,?,?,?,?,?,?,'DEV_TEST_Year1','C',?,?)",'iisiiiiss',$tenant,$learner,$roll,$session,$department,$tech,$class,$today,$roll);
}
$gazettePapers=[];
foreach (['DEV_TEST_GAZ1','DEV_TEST_GAZ2'] as $name) {
    $mappingId=$insertFixture("INSERT INTO subjects(institution_id,technology_id,subject_name,code,class_name,academic_class_id)
        VALUES (?,?,?,?,'DEV_TEST_Year1',?)",'iissi',$tenant,$tech,$name,$name,$class);
    $editor->planAssignment($poolDraft['id'],['subject_id'=>$mappingId]+$window);
    $paramsPage=['code'=>'DEV_TEST_GAZETTE','subject_id'=>$mappingId]+$gate;
    $registration=$registrar->submitPaper($paramsPage,$registrar->previewPaper($paramsPage)['digest'],array_slice($group,1));
    $gazettePapers[]=$pidPage=$registration['id'];
    $signer->reviewPaper($pidPage,$registration['digest'],'frozen','DEV_TEST pagination');
    policyDenied(fn()=>$alien->rosterOptions($pidPage));
    $assessor->recordEntry($pidPage,$assessor->previewEntry($pidPage)['digest']);
    $marker->writeMarks($pidPage,'draft',[$poolRef($pidPage)+['kind'=>'marks','marks'=>['sessional'=>'70','board'=>'80']]]);
    $priorMark=$marker->markSheet($pidPage,false)['members'][0];
    $scopeBefore=$publisher->publication($registrar->paper($pidPage,false)['cycle_id']);
    $candidate=$registrar->rosterOptions($pidPage)[0];
    policyExpect($candidate['admission_id']===$admission,'Unexpected candidate');
    $requestAddition=fn()=>$registrar->changeRoster($pidPage,$admission,0,'pending',$candidate['digest'],'DEV_TEST omitted');
    $requestAddition();
    policyDenied(fn()=>$publisher->activateCycle($scopeBefore['cycle']['id'],0,$scopeBefore['digest'],'pending','DEV_TEST pending',$today));
    policyDenied($requestAddition);
    $pendingRoster=$signer->paper($pidPage,true);
    policyExpect(count($pendingRoster['binding']['roster'])===25,'Premature addition');
    $decideAddition=fn($actor,$requestRow,$state)=>$actor->changeRoster($pidPage,$admission,$requestRow['id'],$state,$requestRow['digest'],'DEV_TEST review');
    $pending=$pendingRoster['additions'][0];
    policyDenied(fn()=>$decideAddition($registrar,$pending,'approved'));
    policyDenied(fn()=>$decideAddition($alien,$pending,'approved'));
    $insertFixture("UPDATE student_admissions SET section='F' WHERE institution_id=? AND id=?",'ii',$tenant,$admission);
    policyDenied(fn()=>$decideAddition($signer,$pending,'approved'));
    $decideAddition($signer,$pending,'rejected');
    $insertFixture("UPDATE student_admissions SET section='C' WHERE institution_id=? AND id=?",'ii',$tenant,$admission);
    $requestAddition();
    $pending=$signer->paper($pidPage,true)['additions'][1];
    try {
        $decideAddition(new AcademicPolicyService($conn,$tenant,$signerId,$failAudit),$pending,'approved');
        throw new RuntimeException('Missing audit accepted');
    } catch (RuntimeException $e) { policyExpect(str_contains($e->getMessage(),'audit record'),'Roster audit failure'); }
    policyExpect(count($signer->paper($pidPage,true)['binding']['roster'])===25,'Partial addition after audit failure');
    $fullSlot=$registrar->changeSchedule($pidPage,0,['capacity'=>25]+$booking,$session)['slot_id'];
    policyDenied(fn()=>$decideAddition($signer,$pending,'approved'));
    policyDenied(fn()=>$marker->writeMarks($pidPage,'submitted',[$poolRef($pidPage)+['kind'=>'marks','marks'=>['sessional'=>'70','board'=>'80']]]));
    $splitPlan=['rooms'=>[['room'=>'DEV_TEST East','capacity'=>12,'staff'=>[$signerId]],
        ['room'=>'DEV_TEST West','capacity'=>14,'staff'=>[$secondStaff,$thirdStaff]]]]+$booking;
    $split=$registrar->changeSchedule($pidPage,$fullSlot,$splitPlan,$session)['slot_id'];
    if ($concurrent && count($gazettePapers)===1) {
        $race('schedule',[$signerId,$addActor($tenant,$cycleRights)],
            array_fill(0,2,[$pidPage,$split,$splitPlan,$session]),'Schedule changed. Reopen the calendar.');
        $split=$registrar->scheduleOptions($pidPage)['slot']['id'];
    }
    $beforeSeats=$registrar->scheduleOptions($pidPage)['roster'];
    $duplicates=array_map(fn($person)=>[$person['id'],1,1],$beforeSeats);
    policyDenied(fn()=>$registrar->changeSchedule($pidPage,$split,['seats'=>$duplicates]+$splitPlan,$session));
    $decideAddition($signer,$pending,'approved');
    $afterSeats=$registrar->scheduleOptions($pidPage)['roster'];
    $byId=array_column($afterSeats,null,'id');
    foreach ($beforeSeats as $savedSeat) policyExpect($savedSeat===$byId[$savedSeat['id']],'Late admission displaced a seat');
    policyExpect(count($afterSeats)===26 && array_count_values(array_column($afterSeats,'position'))[2]===14,'Two-room seating');
    $registrar->changeSchedule($pidPage,$split,null,$session);
    policyDenied(fn()=>$registrar->changeSchedule($pidPage,0,['capacity'=>25]+$booking,$session));
    policyDenied(fn()=>$decideAddition($signer,$pending,'approved'));
    $supplemented=$signer->paper($pidPage,true);
    policyExpect(count($supplemented['binding']['roster'])===26 && $supplemented['digest']===$registration['digest'],'Original binding changed');
    policyExpect(!$registrar->rosterOptions($pidPage),'Repeated student');
    $afterMarks=$marker->markSheet($pidPage,false)['members'];
    policyExpect($afterMarks[0]['entry']==='reassess' && $afterMarks[1]===$priorMark,'Stale eligibility or changed draft');
    policyExpect($publisher->publication($supplemented['cycle_id'])['digest']!==$scopeBefore['digest'],'Activation missed roster change');
    $assessor->recordEntry($pidPage,$assessor->previewEntry($pidPage)['digest']);
    if (count($gazettePapers)===1) {
        $registerPage=$officer->permitRegister($pidPage);
        $officer->controlPermits($pidPage,0,$registerPage['paper_digest'],'pending','DEV_TEST two candidates');
        $controller->controlPermits($pidPage,1,$registerPage['paper_digest'],'active','DEV_TEST approved');
        $issueRows=array_map(static fn($row)=>array_intersect_key($row,array_flip(['candidate_id','entry_id','revision'])),
            array_slice($registerPage['members'],0,2));
        $serialPair=array_values($officer->changePermits($pidPage,2,'issue',$issueRows,'DEV_TEST batch',md5('DEV_TEST serial check'))['serials']);
        $setSerial=fn($serial)=>$insertFixture('UPDATE exam_permits SET serial=? WHERE institution_id=? AND paper_id=? AND candidate_id=? AND revision=1',
            'siii',$serial,$tenant,$pidPage,$issueRows[1]['candidate_id']);
        $setSerial($serialPair[0]);
        try {
            policyDenied(fn()=>$monitor->entryHealth($pidPage,true));
            policyDenied(fn()=>$officer->permitRegister($pidPage));
        } finally {
            $setSerial($serialPair[1]);
        }
        $summaryPage=$monitor->entryHealth($pidPage,true);
        policyExpect($summaryPage['total']===26 && $summaryPage['permits']['counts']['valid']===2
            && $summaryPage['permits']['counts']['unissued']===24,'Reconciled permit register');
        echo "Duplicate active serial blocked and reconciled register confirmed\n";
    }
    foreach ([false,true] as $reviewing) {
        if ($concurrent && !$reviewing && count($gazettePapers)===1) {
            $freshMember=$marker->markSheet($pidPage,false)['members'][0];
            $baseMark=array_intersect_key($freshMember,array_flip(['candidate_id','revision','digest','entry_id']))+['kind'=>'marks'];
            $race('draft',[$markerId,$addActor($tenant,$markRights)],[
                [$pidPage,$baseMark+['marks'=>['sessional'=>'70','board'=>'80']]],
                [$pidPage,$baseMark+['marks'=>['sessional'=>'72','board'=>'85']]],
            ],'The mark sheet changed. Reopen it before saving.');
            policyExpect($marker->markSheet($pidPage,false)['members'][0]['revision']===1,'Concurrent draft revision');
        }
        $actor=$reviewing?$verifier:$marker;
        $inputRows=[];
        foreach ($actor->markSheet($pidPage,$reviewing)['members'] as $member) {
            $inputRows[]=array_intersect_key($member,array_flip(['candidate_id','revision','digest','entry_id']))+
                ($reviewing?['reason'=>'DEV_TEST checked']:['kind'=>'marks','marks'=>['sessional'=>'70','board'=>'80']]);
        }
        $actor->writeMarks($pidPage,$reviewing?'verified':'submitted',$inputRows);
    }
}
$pageCycle=$registrar->paper($pidPage,false)['cycle_id'];
$scopeHash=$publisher->publication($pageCycle)['digest'];
$publisher->activateCycle($pageCycle,0,$scopeHash,'pending','DEV_TEST pages',$today);
if ($concurrent) {
    $race('activate',[$releaseId,$addActor($tenant,$pubRights)],array_fill(0,2,[$pageCycle,$scopeHash]),'Refresh the cycle review.');
} else $releaser->activateCycle($pageCycle,1,$scopeHash,'managed','DEV_TEST pages');
$releaseHash=$publisher->publication($pageCycle)['manifest'];
$panel=$publisher->publicationPanel($pageCycle);
policyExpect($panel['manifest']===$releaseHash && count($panel['items'])===52 && count($panel['paper_components'])===2
    && isset($panel['paper_components'][$panel['items'][0]['paper_id']][0]['key'])
    && !isset($panel['items'][0]['components']) && !isset($panel['items'][0]['student_id']),'Publication projection');
policyDenied(fn()=>$registrar->publicationPanel($pageCycle));
$pendingPage=$publisher->publish($pageCycle,'pending',0,$releaseHash,'DEV_TEST pages',0)['publication_id'];
$flipHeld=fn()=>$insertFixture('UPDATE exam_publication_items SET held=1-held WHERE institution_id=? AND publication_id=? AND paper_id=? ORDER BY candidate_id DESC LIMIT 1',
    'iii',$tenant,$pendingPage,$pidPage);
$flipHeld();
try {
    policyDenied(fn()=>$releaser->publish($pageCycle,'published',1,$releaseHash,'DEV_TEST approved',0));
} finally {
    $flipHeld();
}
if ($concurrent) {
    $race('publish',[$releaseId,$addActor($tenant,$pubRights)],array_fill(0,2,[$pageCycle,$releaseHash]),
        'This release is no longer awaiting approval. Refresh the cycle.');
} else $releaser->publish($pageCycle,'published',1,$releaseHash,'DEV_TEST approved',0);
$firstPage=$auditor->gazette($pageCycle);
policyDenied(fn()=>$registrar->rosterOptions($pidPage));
$publicationPage=$firstPage['release']['id'];
$lastPage=$auditor->gazette($pageCycle,$publicationPage,0,3);
$selectedPage=$auditor->gazette($pageCycle,$publicationPage,$gazettePapers[0],2);
policyExpect($firstPage['performance']===$lastPage['performance'] && $firstPage['performance']['groups'][0]['results']===52
    && $selectedPage['performance']['groups'][0]['results']===26,'Performance pagination and filter');
policyExpect(array_is_list($firstPage['performance']['groups']) && count($firstPage['performance']['groups'])===4,'One program, two paper summaries');
policyExpect(array_sum($firstPage['outcomes'])===52 && $firstPage['outcomes']===$lastPage['outcomes']
    && array_sum($selectedPage['outcomes'])===26,'Verified analytics across gazette pages');
policyDenied(fn()=>$registrar->changeSchedule($pidPage,0,['capacity'=>26]+$booking,$session));
$filteredCsv=$exporter->gazette($pageCycle,$publicationPage,$pidPage,1,true);
policyExpect($firstPage['total']===52 && count($firstPage['rows'])===25 && $lastPage['pages']===3 && count($lastPage['rows'])===2,'All pages');
policyExpect($selectedPage['total']===26 && count($selectedPage['rows'])===1 && $selectedPage['rows'][0]['Roll']===$roll,'Filtered page');
policyExpect($filteredCsv['total']===26 && !str_contains($filteredCsv['csv'],'DEV_TEST_GAZ1') &&
    substr_count($filteredCsv['csv'],'DEV_TEST_GAZ2')===26,'Filtered export scope');
policyDenied(fn()=>$auditor->gazette($pageCycle,$publicationPage,$pidPage,3));
$alterDigest=fn($expr)=>$insertFixture("UPDATE exam_publication_items SET digest=$expr WHERE institution_id=? AND publication_id=? AND paper_id=?",
    'iii',$tenant,$publicationPage,$gazettePapers[0]);
$alterDigest("REPEAT('0',64)");
try {
    policyDenied(fn()=>$auditor->gazette($pageCycle,$publicationPage,$pidPage,1));
    policyDenied(fn()=>$exporter->gazette($pageCycle,$publicationPage,$pidPage,1,true));
} finally {
    $alterDigest('SHA2(snapshot_json,256)');
}
policyExpect($auditor->gazette($pageCycle,$publicationPage,$pidPage,1)['total']===26,'Recovery after out-of-filter mismatch');
echo "Gazette pagination and filtered export across two papers and 52 entries passed\n";
