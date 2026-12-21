<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !isset($insertFixture)) exit;
$learningSubject=$insertFixture("INSERT INTO subjects(institution_id,technology_id,subject_name,code,class_name,academic_class_id)
    VALUES (?,?,'DEV_TEST_LEARN','LEARN','DEV_TEST_Year1',?)",'iii',$tenant,$tech,$class);
$scheme=$insertFixture("INSERT INTO grading_schemes(institution_id,name,status) VALUES (?,'DEV_TEST_LEARN','Active')",'i',$tenant);
$category=$insertFixture("INSERT INTO grading_categories(scheme_id,name) VALUES (?,'DEV_TEST_Quiz')",'i',$scheme);
$course=$policy;
$course['learning']=['sessional'=>['id'=>$category,'name'=>'DEV_TEST_Quiz','scheme_id'=>$scheme,'aggregation_method'=>'Simple Average']];
try {
    $duplicate=$course;
    $duplicate['learning']['board']=$course['learning']['sessional'];
    $editor->draft('DEV_TEST_DUPLICATE',0,$duplicate);
    throw new RuntimeException('Duplicate category accepted');
} catch (InvalidArgumentException $e) {policyExpect(str_contains($e->getMessage(),'twice'),'Duplicate rejection');}
$learningDraft=$editor->draft('DEV_TEST_LEARN',0,$course);
$submittedLearning=$editor->submit($learningDraft['id'],$learningDraft['digest'],$examples);
$reviewer->review($learningDraft['id'],$submittedLearning['review_digest'],'approved','DEV_TEST approved');
$editor->planAssignment($learningDraft['id'],['subject_id'=>$learningSubject]+$window);
$learningExam=['code'=>'DEV_TEST_LEARN','subject_id'=>$learningSubject]+$gate;
$event=$insertFixture("INSERT INTO assessment_events(institution_id,category_id,title,academic_session_id,subject_id,max_marks,date_conducted)
    VALUES (?,?,'DEV_TEST_Quiz',?,?,20,?)",'iiiis',$tenant,$category,$session,$learningSubject,$today);
$quiz=$insertFixture("INSERT INTO quizzes(institution_id,token,session_id,technology_id,class_name,subject_id,assessment_event_id,title,start_time,end_time,total_marks)
    VALUES (?,?,?,?,'DEV_TEST_Year1',?,?,'DEV_TEST Quiz',?,?,20)",
    'isiiiiss',$tenant,'DEV_TEST_'.bin2hex(random_bytes(8)),$session,$tech,$learningSubject,$event,date('Y-m-d H:i:s',time()-7200),date('Y-m-d H:i:s',time()-3600));
$attempt=$insertFixture("INSERT INTO quiz_attempts(quiz_id,student_id,score,status) VALUES (?,?,15,'ongoing')",'ii',$quiz,$student);
$rightsLearning=$cycleRights.',performance,quizzes';
$teacherA=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$rightsLearning));
$teacherB=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$rightsLearning));
policyDenied(fn()=>$registrar->previewPaper($learningExam));
policyDenied(fn()=>$teacherA->previewPaper($learningExam));
$setQuiz=fn($score)=>$insertFixture("UPDATE quiz_attempts a JOIN quizzes q ON q.id=a.quiz_id SET a.score=?,a.status='completed',a.completion_reason='manual'
    WHERE q.institution_id=? AND a.id=?",'iii',$score,$tenant,$attempt);
$setQuiz(15);
$insertFixture("UPDATE institutions SET enabled_modules='exam_results,performance' WHERE id=?",'i',$tenant);
policyDenied(fn()=>$teacherA->previewPaper($learningExam));
$insertFixture("UPDATE institutions SET enabled_modules='' WHERE id=?",'i',$tenant);
$learnPreview=$teacherA->previewPaper($learningExam);
$learningPaper=$teacherA->submitPaper($learningExam,$learnPreview['digest'],[$admission]);
$learnId=$learningPaper['id'];
policyDenied(fn()=>$marker->markSheet($learnId,false));
$approveLearning=fn()=>$teacherB->reviewPaper($learnId,$learningPaper['digest'],'frozen','DEV_TEST learning review');
$setQuiz(16);
policyDenied($approveLearning);
$setQuiz(15);
$approveLearning();
$setQuiz(1);
$assessor->recordEntry($learnId,$assessor->previewEntry($learnId)['digest']);
policyExpect($marker->markSheet($learnId,false)['members'][0]['learning']['sessional']==='75.0000','Changed quiz altered approved score');
$recordLearning=fn($value)=>$marker->writeMarks($learnId,'submitted',[$poolRef($learnId)+['kind'=>'marks','marks'=>['sessional'=>$value,'board'=>'50']]]);
policyDenied(fn()=>$recordLearning('5'));
$recordLearning('75.0000');
$verifier->writeMarks($learnId,'verified',[$poolRef($learnId)+['reason'=>'DEV_TEST reviewed']]);
echo "Independent learning approval, duplicate rejection, drift and frozen score replay passed\n";
