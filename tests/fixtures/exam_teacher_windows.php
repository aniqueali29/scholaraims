<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !isset($registrar,$draftMark)) exit(1);
$teacherId=$addActor($tenant,'exam_marks_enter');
$insertFixture("UPDATE users SET role='teacher' WHERE institution_id=? AND id=?",'ii',$tenant,$teacherId);
$teacherService=new AcademicPolicyService($conn,$tenant,$teacherId);
$assignTeacher=fn($who)=>$insertFixture('UPDATE subjects SET teacher_id=? WHERE institution_id=? AND id=?','iii',$who,$tenant,$subject);
$assignTeacher($teacherId);
$opens=gmdate('Y-m-d H:i:s',time()-600);
$closes=gmdate('Y-m-d H:i:s',time()+600);
policyDenied(fn()=>$teacherService->markSheet($eid,false));
policyDenied(fn()=>$teacherService->changeMarkingWindow($eid,0,$teacherId,$opens,$closes));
policyDenied(fn()=>$registrar->changeMarkingWindow($eid,0,$markerId,$opens,$closes));
$futureGrant=$registrar->changeMarkingWindow($eid,0,$teacherId,gmdate('Y-m-d H:i:s',time()+300),$closes)['window_id'];
policyDenied(fn()=>$teacherService->teacherSheet($eid,$futureGrant));
$grant=$registrar->changeMarkingWindow($eid,$futureGrant,$teacherId,$opens,$closes)['window_id'];
policyDenied(fn()=>$registrar->changeMarkingWindow($eid,$futureGrant,0,'',''));
policyDenied(fn()=>$foreignMarker->teacherSheet($eid,$grant));
policyDenied(fn()=>$teacherService->teacherSheet($eid,$futureGrant));
policyExpect($registrar->markingWindow($eid)['window']['id']===$grant,'Wrong current window');
$teacherSheet=$teacherService->teacherSheet($eid,$grant);
policyExpect(array_column($teacherService->teachingPapers(),'id')===[$grant],'Missing teacher assignment');
policyExpect(count($teacherSheet['members'])===1 && !array_diff(array_keys($teacherSheet['members'][0]),
    ['name','roll_number','candidate_id','marks','kind','learning','entry_id','digest','state','revision']),'Teacher projection');
$teacherDraft=$ref()+['kind'=>'marks','marks'=>['sessional'=>'50','board'=>'']];
foreach (['verified','returned','amend'] as $forbidden) {
    policyDenied(fn()=>$teacherService->teacherMarks($eid,$grant,$forbidden,[$teacherDraft]));
}
policyDenied(fn()=>$teacherService->teacherMarks($eid,$grant,'draft',[$teacherDraft+['hold'=>'private']]));
$assignTeacher(null);
policyDenied(fn()=>$teacherService->teacherMarks($eid,$grant,'draft',[$teacherDraft]));
$assignTeacher($teacherId);
$insertFixture('UPDATE users SET blocked=1 WHERE institution_id=? AND id=?','ii',$tenant,$teacherId);
policyDenied(fn()=>$teacherService->teacherSheet($eid,$grant));
$insertFixture('UPDATE users SET blocked=0 WHERE institution_id=? AND id=?','ii',$tenant,$teacherId);
$saved=$teacherService->teacherMarks($eid,$grant,'draft',[$teacherDraft]);
policyExpect($saved['count']===1 && !isset($saved['drafts']) && $readMark()['result']['marker_id']===$teacherId,'Scoped teacher draft');
$teacherSubmit=$ref()+['kind'=>'marks','marks'=>['sessional'=>'50','board'=>'80']];
policyExpect($teacherService->teacherMarks($eid,$grant,'submitted',[$teacherSubmit])['count']===1,'Teacher submission');
policyExpect($teacherService->teacherMarks($eid,$grant,'submitted',[$teacherSubmit])['count']===0,'Teacher submission retry');
policyDenied(fn()=>$teacherService->teacherMarks($eid,$grant,'draft',[$ref()+$teacherDraft]));
$verifier->writeMarks($eid,'returned',[$ref()+['reason'=>'DEV_TEST return for independent register check']]);
$insertFixture('UPDATE exam_mark_windows SET ends_utc=UTC_TIMESTAMP() WHERE institution_id=? AND id=?','ii',$tenant,$grant);
policyDenied(fn()=>$teacherService->teacherSheet($eid,$grant));
$registrar->changeMarkingWindow($eid,$grant,0,'','');
policyDenied(fn()=>$teacherService->teacherMarks($eid,$grant,'draft',[$teacherDraft]));
$assignTeacher(null);
echo "Scoped teacher, reassignment, expiry, revocation and restricted mark actions passed\n";
