<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
if (in_array('--optional-tools-fixture',$argv,true) || in_array('--workspace-check',$argv,true) || in_array('--publication-fixture',$argv,true)) {
    if (!preg_match('/^DEV_TEST_exam_[a-z0-9]+$/i',(string)getenv('DB_NAME'))
        || !in_array(getenv('DB_HOST'),['127.0.0.1','localhost'],true)
        || strlen((string)getenv('E2E_EXAM_FIXTURE_PASSWORD'))<32) {
        throw new RuntimeException('Local fixture settings required.');
    }
    foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'] as $key) $_ENV[$key]=(string)getenv($key);
}
require_once __DIR__.'/../connection/db_config.php';
if (in_array('--publication-fixture',$argv,true)) {
    require_once __DIR__.'/../includes/app_context.php';
    syncInstitutionTimezone($conn);
}
require_once __DIR__.'/../includes/AcademicPolicyService.php';
require_once __DIR__.'/../includes/ExamPublicationReader.php';
require_once __DIR__.'/../includes/ExamResultService.php';
require_once __DIR__.'/../includes/ExamPolicyReadinessService.php';
require_once __DIR__.'/../includes/ExamPolicyService.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if (in_array('--print-fixture',$argv,true) && (!in_array($servername,['localhost','127.0.0.1'],true)
    || !preg_match('/^DEV_TEST_exam_[a-z0-9]+$/i',(string)getenv('DB_NAME'))
    || strcasecmp((string)getenv('DB_NAME'),$conn->query('SELECT DATABASE()')->fetch_row()[0])!==0)) {
    throw new RuntimeException('Print fixtures require an explicitly selected isolated local exam database.');
}
if (!preg_match('/^(DEV_TEST_|RELEASE_TEST_)/i',$conn->query('SELECT DATABASE()')->fetch_row()[0])) {
    throw new RuntimeException('Isolated test database required.');
}
function policyExpect(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function policyDenied(callable $op): void {
    try { $op(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Unexpected permission or state transition.');
}
$tenants = [];
try {
    foreach ([1,2,3] as $index) {
        $name='DEV_TEST_policy_'.bin2hex(random_bytes(6));
        $email=$name.'@example.invalid';
        $insert=$conn->prepare("INSERT INTO institutions (institution_name,email,approval_status) VALUES (?,?,'approved')");
        $insert->bind_param('ss',$name,$email);
        $insert->execute();
        $tenants[$index]=$insert->insert_id;
    }
    $tenant=$tenants[1];
    $withoutRight=static function(int $who,string $original,string $right,callable $approve) use($conn,$tenant):void {
        $reduced=implode(',',array_diff(explode(',',$original),[$right]));
        $stmt=$conn->prepare('UPDATE users SET permissions=? WHERE institution_id=? AND id=?');
        $stmt->bind_param('sii',$reduced,$tenant,$who);
        $stmt->execute();
        policyExpect($stmt->affected_rows===1,'Expected a test permission change');
        try { policyDenied($approve); }
        finally { $reduced=$original; $stmt->execute(); }
    };
    $addActor=static function(int $institution,string $permissions) use ($conn): int {
        $name='DEV_TEST_'.bin2hex(random_bytes(6));
        $email=$name.'@example.invalid';
        $stmt=$conn->prepare("INSERT INTO users(institution_id,name,email,password,role,permissions) VALUES (?,?,?,'!','admin',?)");
        $stmt->bind_param('isss',$institution,$name,$email,$permissions);
        $stmt->execute();
        return $stmt->insert_id;
    };
    $rights='academic_policy_view,academic_policy_edit,academic_policy_approve,academic_policy_assign';
    $author=$addActor($tenant,$rights);
    $peer=$addActor($tenant,'academic_policy_view,academic_policy_approve');
    $legacy=$addActor($tenant,'exam_results');
    $editor=new AcademicPolicyService($conn,$tenant,$author);
    $reviewer=new AcademicPolicyService($conn,$tenant,$peer);
    $other=new AcademicPolicyService($conn,$tenants[2],$addActor($tenants[2],$rights));
    $policy=ExamPolicyReadinessService::scoringDraft(ExamPolicyService::getPresets()['sessional_board_20_80']);
    $code='DEV_TEST_ANNUAL';
    $examples=[['sessional'=>35,'board'=>35]];
    policyExpect($editor->dashboard()===[], 'Empty dashboard');
    policyDenied(fn()=>$reviewer->simulate($policy,$examples));
    policyExpect($editor->simulate($policy,$examples)[0]['score']['status']==='grace','Draft preview');
    $draft=$editor->draft($code,0,$policy);
    $id=$draft['id'];
    policyDenied(fn()=>$other->version($id));
    policyDenied(fn()=>(new AcademicPolicyService($conn,$tenant,$legacy))->version($id));
    policyDenied(fn()=>$reviewer->draft($code,1,$policy));
    policyDenied(fn()=>$editor->draft($code,0,$policy));
    policyDenied(fn()=>$editor->submit($id,'stale',$examples));
    $submitted=$editor->submit($id,$draft['digest'],$examples);
    $digest=$submitted['review_digest'];
    $withoutRight($author,$rights,'academic_policy_edit',fn()=>$reviewer->review($id,$digest,'approved','Revoked editor'));
    policyExpect(json_decode($submitted['simulation_json'],true)[0]['score']['status']==='grace','Simulation mismatch');
    policyDenied(fn()=>$editor->draft($code,1,$policy));
    policyDenied(fn()=>$editor->review($id,$digest,'approved','Self approval'));
    require_once __DIR__.'/../includes/app_context.php';
    require_once __DIR__.'/../includes/ExaminationNavigation.php';
    if (session_status() === PHP_SESSION_NONE) session_start();
    $savedSession = $_SESSION;
    $grant = $conn->prepare('UPDATE users SET role=?, permissions=? WHERE institution_id=? AND id=?');
    $scopeRole = 'staff';
    $scopeRights = $rights.',exam_results,exam_cycle_manage,exam_eligibility,exam_marks_enter,exam_publish,exam_policy_convert';
    $grant->bind_param('ssii',$scopeRole,$scopeRights,$tenant,$author);
    $staffPages = static function () use ($grant,$tenant,$author): array {
        $grant->execute();
        unset($GLOBALS['request_perms_refreshed']);
        $_SESSION = ['user_id'=>$author,'institution_id'=>$tenant,'role'=>'staff'];
        return array_keys(ExaminationNavigation::pages());
    };
    try {
        $limited = ['overview','policies','teaching'];
        $full = ['overview','policies','calendar','eligibility','marks','results','analytics','impact','pilots','legacy'];
        policyExpect($staffPages()===$limited,'Staff without exam scope saw institution-wide pages');
        policyDenied(fn()=>$editor->assignments());
        $scopeRights .= ',exam_institution_wide';
        policyExpect($staffPages()===$full,'Scoped staff lost exam pages');
        policyExpect(!hasInstitutionWideAcademicScope(),'Exam scope leaked to other modules');
        $editor->assignments();
        policyDenied(fn()=>$editor->review($id,$digest,'approved','Scoped self approval'));
        $withoutRight($author,$scopeRights,'academic_policy_assign',fn()=>$editor->assignments());
        $scopeRights = 'all';
        $withGrading = $full;
        array_splice($withGrading, array_search('impact', $full, true), 0, ['assessments']);
        policyExpect($staffPages()===$withGrading,'All permissions did not include exam scope');
        policyDenied(fn()=>$editor->review($id,$digest,'approved','Wildcard self approval'));
        $_SESSION['impersonation'] = true;
        policyExpect(ExaminationNavigation::pages()===[],'Impersonation exposed exam pages');
        policyDenied(fn()=>$editor->assignments());
        $scopeRights = $rights.',exam_results,exam_cycle_manage,exam_marks_enter';
        policyExpect($staffPages()===$limited,'Revoked exam scope retained access');
        policyDenied(fn()=>$editor->assignments());
    } finally {
        $scopeRole = 'admin';
        $scopeRights = $rights;
        $grant->execute();
        $grant->close();
        $_SESSION = $savedSession;
        unset($GLOBALS['request_perms_refreshed'],$GLOBALS['institution']);
    }
    policyDenied(fn()=>$reviewer->review($id,'stale','approved','Old digest'));
    $failAudit=new class implements AuditEventWriterInterface {
        public function record(array $event): bool {return false;}
    };
    try {
        (new AcademicPolicyService($conn,$tenant,$peer,$failAudit))->review($id,$digest,'approved','Audit failure test');
        throw new RuntimeException('Unexpected approval.');
    } catch (RuntimeException $e) {
        policyExpect(str_contains($e->getMessage(),'audit record'),'Expected audit failure');
    }
    policyExpect($editor->version($id)['state']==='submitted','Approval did not roll back');
    $approved=$reviewer->review($id,$digest,'approved','Validated scoring');
    policyDenied(fn()=>$reviewer->review($id,$digest,'rejected','Duplicate'));
    $policy['grace']['limit']=0;
    $next=$editor->draft($code,1,$policy);
    $last=$editor->draft($code,2,$policy);
    policyDenied(fn()=>$editor->submit($next['id'],$next['digest'],$examples));
    $again=$editor->submit($last['id'],$last['digest'],$examples);
    $reviewer->review($last['id'],$again['review_digest'],'rejected','Revise grace');
    policyExpect($editor->version($id)===$approved,'Original approval changed');
    policyExpect(array_column($editor->history($code),'state')===['rejected','superseded','approved'],'History mismatch');
    policyExpect($other->history($code)===[],'Foreign history');
    $listing=$editor->dashboard();
    policyExpect(count($listing)===1 && (int)$listing[0]['last_approved']===1 && $listing[0]['state']==='rejected','Latest dashboard version');
    policyExpect($other->dashboard()===[],'Foreign dashboard');
    $stmt=$conn->prepare("SELECT COUNT(*) FROM audit_events WHERE institution_id=? AND action_code='ACADEMIC_POLICY_TRANSITION'");
    $stmt->bind_param('i',$tenant);
    $stmt->execute();
    policyExpect((int)$stmt->get_result()->fetch_row()[0]===7,'Incorrect event count');
    policyDenied(fn()=>$reviewer->assignments());
    $insertFixture = static function (string $sql, string $types, ...$args) use ($conn): int {
        $s=$conn->prepare($sql);
        $s->bind_param($types,...$args);
        $s->execute();
        return $s->insert_id;
    };
    $department=$insertFixture("INSERT INTO departments(institution_id,name) VALUES (?,'DEV_TEST_dept')",'i',$tenant);
    $tech=$insertFixture("INSERT INTO technologies(dept_id,name) VALUES (?,'DEV_TEST_CIT')",'i',$department);
    $session=$insertFixture("INSERT INTO academic_sessions(institution_id,name,session_name,start_date,end_date)
        VALUES (?,'DEV_TEST_year','DEV_TEST_year','2026-01-01','2026-12-31')",'i',$tenant);
    $class=$insertFixture("INSERT INTO academic_classes(institution_id,class_name,academic_year_no,sequence_no,is_active)
        VALUES (?,'DEV_TEST_Year1',1,1,1)",'i',$tenant);
    $subject=$insertFixture("INSERT INTO subjects(institution_id,technology_id,subject_name,class_name,academic_class_id)
        VALUES (?,?,'DEV_TEST_Math','DEV_TEST_Year1',?)",'iii',$tenant,$tech,$class);
    if (in_array('--publication-fixture',$argv,true)) {
        require __DIR__.'/fixtures/exam_publication_staff.php';
        return;
    }
    $default=['technology_id'=>0,'session_id'=>0,'subject_id'=>0,'starts_on'=>'2026-01-01','institution_default'=>true];
    $program=['technology_id'=>$tech]+$default;
    $year=['session_id'=>$session]+$default;
    $both=['session_id'=>$session]+$program;
    $paper=['subject_id'=>$subject]+$both;
    $analystId=$addActor($tenant,$rights.',exam_results');
    $analyst=new AcademicPolicyService($conn,$tenant,$analystId);
    policyDenied(fn()=>$editor->impact($id,$paper));
    policyDenied(fn()=>$analyst->impact($last['id'],$paper));
    policyExpect($analyst->impact($id,$paper)['total']===0,'Empty impact scope');
    $old=(new ExamPolicyService($conn,$tenant,$author))->ensureDefaultPolicy()['id'];
    foreach (['fail','pass','absent','withheld','not_entered','pass','fail','pass'] as $i=>$state) {
        $student=$insertFixture("INSERT INTO students(institution_id,session_id,roll_no,name,class_name,technology_id)
            VALUES (?,?,?,'DEV_TEST_Pupil','DEV_TEST_Year1',?)",'iisi',$tenant,$session,'DEV_TEST_'. $tenant.'_'.$i,$tech);
        $marks=match($i){0=>'{"sessional":35,"board":35}',1=>'{"sessional":20,"board":20}',
            5=>'{"board":30}',6=>'{bad',default=>'{"board":60.5,"sessional":60.5}'};
        $pass=$state==='pass';
        $insertFixture("INSERT INTO examination_results(institution_id,academic_session_id,subject_id,student_id,policy_id,
            component_marks,status,grade,final_percentage) VALUES(?,?,?,?,?,?,?,?,?)",'iiiiissss',
            $tenant,$session,$subject,$student,$old,$marks,$state,$pass?'B':'F',$pass?'60.50':'35.00');
    }
    $none=$analyst->impact(0,$paper);
    policyExpect($none['excluded']['No planned assignment']===5,'Missing assignment');
    $report=$analyst->impact($id,$paper);
    policyExpect($report['total']===8 && $report['compared']===3 && $report['before']===2 && $report['after']===2
        && $report['lost']===1 && $report['gained']===1 && $report['grades']===2 && $report['students']===2
        && $report['changed']===2 && count($report['excluded'])===5 && count($report['details'])===7,'Impact comparison');
    policyExpect($editor->resolveAssignment($paper)===null,'Missing policy fabricated');
    policyDenied(fn()=>$editor->planAssignment($last['id'],$paper));
    policyDenied(fn()=>$editor->planAssignment($id,['technology_id'=>0]+$paper));
    policyDenied(fn()=>$other->resolveAssignment($paper));
    policyDenied(fn()=>$other->planAssignment($id,$program));
    policyDenied(fn()=>$editor->planAssignment($id,['starts_on'=>'2025-12-31']+$year));
    foreach ([['starts_on'=>'2026-02-29']+$year,['institution_default'=>false]+$default] as $invalid) {
        try {
            $editor->planAssignment($id,$invalid);
            throw new RuntimeException('Invalid date or unconfirmed default accepted.');
        } catch (InvalidArgumentException $expected) {}
    }
    policyDenied(fn()=>$editor->planAssignment($id,['ends_before'=>'2027-01-02']+$year));
    policyExpect($editor->previewAssignment($id,$both)['ends_before']==='2027-01-01','Session end not bounded');
    policyExpect(!$editor->assignments()['rows'],'Preview changed assignment plan');
    $fallback=$editor->planAssignment($id,$default);
    $prog=$editor->planAssignment($id,$program);
    policyDenied(fn()=>$editor->planAssignment($id,$program));
    policyDenied(fn()=>$editor->previewAssignment($id,$year));
    $first=$editor->planAssignment($id,['ends_before'=>'2026-07-01']+$both);
    policyDenied(fn()=>$editor->planAssignment($id,$year));
    $gap=$editor->planAssignment($id,['starts_on'=>'2026-07-02']+$both);
    policyDenied(fn()=>$editor->planAssignment($id,$year));
    $editor->withdrawAssignment($gap['id']);
    $second=$editor->planAssignment($id,['starts_on'=>'2026-07-01']+$both);
    $yr=$editor->planAssignment($id,$year);
    policyDenied(fn()=>$editor->withdrawAssignment($first['id']));
    policyDenied(fn()=>$other->withdrawAssignment($first['id']));
    policyExpect($editor->resolveAssignment($paper)['id']===$first['id'],'Combined rule precedence');
    policyExpect($editor->resolveAssignment(['starts_on'=>'2026-07-01']+$paper)['id']===$second['id'],'End boundary');
    $specific=$editor->planAssignment($id,$paper);
    policyExpect(array_diff_key($analyst->impact(0,$paper),['pilot'=>1])===$report,'Planned impact or stored results changed');
    $outsider=new AcademicPolicyService($conn,$tenants[2],$addActor($tenants[2],$rights.',exam_results'));
    policyDenied(fn()=>$outsider->impact(0,$paper));
    $update=$conn->prepare('UPDATE examination_results SET board_marks=60.50,sessional_marks=60.50,component_marks=?
        WHERE institution_id=? AND student_id=?');
    $stored=null;
    $update->bind_param('sii',$stored,$tenant,$student);
    $update->execute();
    policyExpect(array_diff_key($analyst->impact(0,$paper),['pilot'=>1])===$report,'Legacy column fallback');
    $stored='{"board":50,"sessional":60.5}';
    $update->execute();
    policyExpect($analyst->impact(0,$paper)['excluded']['Conflicting stored marks']===1,'Conflicting marks');
    $update=$conn->prepare("UPDATE exam_policy_components SET max_marks=50 WHERE institution_id=? AND policy_id=? AND component_key='board'");
    $update->bind_param('ii',$tenant,$old);
    $update->execute();
    policyExpect($analyst->impact(0,$paper)['excluded']['Different maximum marks']===5,'Changed exam scale');
    policyExpect($editor->resolveAssignment($paper)['id']===$specific['id'],'Subject precedence');
    policyExpect(count($editor->assignments()['rows'])===6 && !$other->assignments()['rows'],'Assignment scope leaked');
    $editor->withdrawAssignment($specific['id']);
    try {
        (new AcademicPolicyService($conn,$tenant,$author,$failAudit))->withdrawAssignment($yr['id']);
        throw new RuntimeException('Unexpected withdrawal');
    } catch (RuntimeException $e) {
        policyExpect(str_contains($e->getMessage(),'audit record'),'Required assignment audit');
    }
    $editor->withdrawAssignment($yr['id']);
    $editor->withdrawAssignment($first['id']);
    policyExpect($editor->resolveAssignment($paper)['id']===$prog['id'],'Program fallback');
    $editor->withdrawAssignment($prog['id']);
    policyExpect($editor->resolveAssignment($paper)['id']===$fallback['id'],'Institution fallback');
    $pilotRights=$rights.',exam_results,academic_policy_activate';
    $makerId=$addActor($tenant,$pilotRights);
    $maker=new AcademicPolicyService($conn,$tenant,$makerId);
    $checker=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$pilotRights));
    $today=date('Y-m-d');
    $future=date('Y-m-d',strtotime('+10 days'));
    $insertFixture("UPDATE academic_sessions SET start_date=?,end_date=? WHERE institution_id=? AND id=?",'ssii',$today,$future,$tenant,$session);
    $insertFixture("UPDATE exam_policy_components SET max_marks=100 WHERE institution_id=? AND policy_id=?",'ii',$tenant,$old);
    $window=['starts_on'=>$today]+$paper;
    if (in_array('--optional-tools-fixture',$argv,true)) {
        require __DIR__.'/fixtures/exam_optional_tools.php';
        return;
    }
    $snap=$maker->impact(0,$window)['pilot'];
    $hash=$snap['digest'];
    $pid=$maker->requestPilot($window,$hash)['id'];
    $withoutRight($makerId,$pilotRights,'exam_results',fn()=>$checker->decidePilot($pid,$hash,'approved','Revoked pilot requester'));
    policyDenied(fn()=>$maker->requestPilot($window,$hash));
    policyDenied(fn()=>$maker->decidePilot($pid,$hash,'approved','Self'));
    policyDenied(fn()=>$analyst->decidePilot($pid,$hash,'approved','No rights'));
    policyDenied(fn()=>$outsider->runPilot($pid));
    policyDenied(fn()=>$maker->runPilot($pid));
    $insertFixture("UPDATE examination_results SET board_marks=55 WHERE institution_id=? AND student_id=?",'ii',$tenant,$student);
    policyDenied(fn()=>$checker->decidePilot($pid,$hash,'approved','Changed evidence'));
    $insertFixture("UPDATE examination_results SET board_marks=60.50 WHERE institution_id=? AND student_id=?",'ii',$tenant,$student);
    // Simulate a request submitted yesterday, still inside the approved assignment window.
    $yesterday=date('Y-m-d',strtotime('-1 day'));
    $insertFixture("UPDATE academic_sessions SET start_date=? WHERE institution_id=? AND id=?",'sii',$yesterday,$tenant,$session);
    $readPilot=$conn->prepare("SELECT snapshot_json FROM academic_policy_pilots WHERE institution_id=? AND id=?");
    $readPilot->bind_param('ii',$tenant,$pid);
    $readPilot->execute();
    $snapshot=json_decode($readPilot->get_result()->fetch_row()[0],true,32,JSON_THROW_ON_ERROR);
    $snapshot['scope']['starts_on']=$yesterday;
    $json=json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    $hash=hash('sha256',$json);
    $insertFixture("UPDATE academic_policy_pilots SET starts_on=?,snapshot_json=?,digest=? WHERE institution_id=? AND id=?",'sssii',$yesterday,$json,$hash,$tenant,$pid);
    policyDenied(fn()=>$maker->requestPilot(['starts_on'=>$yesterday]+$window,$hash));
    $checker->decidePilot($pid,$hash,'approved','DEV_TEST reviewed');
    $reviewed=$maker->pilots()[0];
    policyExpect(str_starts_with($reviewed['requester_name'],'DEV_TEST_') && str_starts_with($reviewed['reviewer_name'],'DEV_TEST_'),'Pilot staff names');
    policyExpect($maker->pilots()[0]['phase']==='active','Pilot activation');
    $editor->withdrawAssignment($fallback['id']);
    policyExpect($maker->runPilot($pid)['compared']===2,'Frozen pilot comparison');
    $checker->decidePilot($pid,$hash,'stopped','DEV_TEST rollback');
    policyDenied(fn()=>$maker->runPilot($pid));
    policyExpect($maker->pilots()[0]['phase']==='stopped','Pilot rollback');
    // Expired pending requests cannot be approved and do not reserve today's window.
    $hash=$maker->impact(0,$window)['pilot']['digest'];
    $pid=$maker->requestPilot($window,$hash)['id'];
    $readPilot->execute();
    $snapshot=json_decode($readPilot->get_result()->fetch_row()[0],true,32,JSON_THROW_ON_ERROR);
    $snapshot['scope']['starts_on']=$yesterday;
    $snapshot['scope']['ends_before']=$today;
    $json=json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    $expiredHash=hash('sha256',$json);
    $insertFixture("UPDATE academic_policy_pilots SET starts_on=?,ends_before=?,snapshot_json=?,digest=? WHERE institution_id=? AND id=?",'ssssii',$yesterday,$today,$json,$expiredHash,$tenant,$pid);
    policyExpect($maker->pilots()[0]['phase']==='expired','Pending pilot expiry');
    policyDenied(fn()=>$checker->decidePilot($pid,$expiredHash,'approved','DEV_TEST expired'));
    $replacement=$maker->requestPilot($window,$hash)['id'];
    $checker->decidePilot($replacement,$hash,'rejected','DEV_TEST replacement');
    $later=['starts_on'=>$future]+$window;
    $editor->planAssignment($id,$later);
    $hash=$maker->impact(0,$later)['pilot']['digest'];
    $pid=$maker->requestPilot($later,$hash)['id'];
    $checker->decidePilot($pid,$hash,'approved','DEV_TEST scheduled');
    policyExpect($maker->pilots()[0]['phase']==='scheduled','Future schedule');
    policyDenied(fn()=>$maker->runPilot($pid));
    $checker->decidePilot($pid,$hash,'stopped','DEV_TEST cancel');
    $pid=$maker->requestPilot($later,$hash)['id'];
    $checker->decidePilot($pid,$hash,'rejected','DEV_TEST rejected');
    policyDenied(fn()=>$checker->decidePilot($pid,$hash,'approved','DEV_TEST retry'));
    echo "Pilot review, timing, stale evidence, frozen replay and stop checks passed\n";
    $cycleRights=$pilotRights.',exam_cycle_manage,exam_roster_review';
    $registrar=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$cycleRights));
    $signerId=$addActor($tenant,$cycleRights);
    $signer=new AcademicPolicyService($conn,$tenant,$signerId);
    $alien=new AcademicPolicyService($conn,$tenants[2],$addActor($tenants[2],$cycleRights));
    $admission=$insertFixture("INSERT INTO student_admissions(institution_id,student_id,roll_number,academic_session_id,department_id,
        technology_id,academic_class_id,class_name,section,admission_date,legacy_import_key)
        VALUES (?,?,'DEV_TEST_101',?,?,?,?,'DEV_TEST_Year1','A',?,?)",'iiiiiiss',$tenant,$student,$session,$department,$tech,$class,$today,'DEV_TEST_'.$tenant);
    $exam=['code'=>'DEV_TEST_ANNUAL','sitting'=>'MAIN','term'=>'First','exam_type'=>'final',
        'registration_from'=>$today,'registration_until'=>$today,'reference_day'=>$future,'evidence_cutoff'=>$future]+$paper;
    policyDenied(fn()=>$maker->previewPaper($exam));
    policyDenied(fn()=>$alien->previewPaper($exam));
    $view=$registrar->previewPaper($exam);
    policyExpect(array_column($view['people'],'admission_id')===[$admission],'Admission roster mismatch');
    policyDenied(fn()=>$registrar->submitPaper($exam,$view['digest'],[$admission+1]));
    policyDenied(fn()=>$registrar->submitPaper($exam,'stale',[$admission]));
    $submission=$registrar->submitPaper($exam,$view['digest'],[$admission]);
    $paperId=$submission['id'];
    $signature=$submission['digest'];
    policyDenied(fn()=>$registrar->submitPaper($exam,$view['digest'],[$admission]));
    policyDenied(fn()=>$registrar->reviewPaper($paperId,$signature,'frozen','Own'));
    policyDenied(fn()=>$alien->paper($paperId,true));
    $insertFixture("UPDATE student_admissions SET section='B' WHERE institution_id=? AND id=?",'ii',$tenant,$admission);
    policyDenied(fn()=>$signer->reviewPaper($paperId,$signature,'frozen','Stale'));
    $signer->reviewPaper($paperId,$signature,'rejected','Placement changed');
    $submission=$registrar->submitPaper($exam,$registrar->previewPaper($exam)['digest'],[$admission]);
    $paperId=$submission['id'];
    $signature=$submission['digest'];
    try {
        (new AcademicPolicyService($conn,$tenant,$signerId,$failAudit))->reviewPaper($paperId,$signature,'frozen','DEV_TEST');
        throw new RuntimeException('Audit rollback missing');
    } catch (RuntimeException $e) {policyExpect(str_contains($e->getMessage(),'audit record'),'Roster audit');}
    policyExpect($signer->paper($paperId,true)['state']==='pending','Failed audit changed state');
    $signer->reviewPaper($paperId,$signature,'frozen','Checked admissions');
    policyDenied(fn()=>$signer->reviewPaper($paperId,$signature,'frozen','Repeated'));
    foreach (['resit','midterm'] as $kind) {
        $variant=['code'=>'DEV_TEST_'.strtoupper($kind),'exam_type'=>$kind]+$exam;
        $s=$registrar->submitPaper($variant,$registrar->previewPaper($variant)['digest'],[$admission]);
        $signer->reviewPaper($s['id'],$s['digest'],'frozen','Independent sitting');
    }
    $booking=['date'=>$future,'start'=>'09:00','end'=>'10:00','staff'=>$signerId,'room'=>'DEV_TEST Hall','capacity'=>1];
    $secondStaff=$addActor($tenant,$cycleRights);
    $otherBooking=['room'=>'DEV_TEST Lab','staff'=>$secondStaff]+$booking;
    policyDenied(fn()=>$alien->scheduleOptions($paperId));
    policyDenied(fn()=>$registrar->changeSchedule($paperId,0,$booking,$session+1));
    policyDenied(fn()=>$registrar->changeSchedule($paperId,0,['staff'=>-1]+$booking,$session));
    policyDenied(fn()=>$registrar->changeSchedule($paperId,0,['end'=>'08:50']+$booking,$session));
    $insertFixture("INSERT INTO academic_class_sections(institution_id,class_name,section,is_active) VALUES (?,'DEV_TEST_Year1','B',1)",'i',$tenant);
    $insertFixture("INSERT INTO user_technologies(user_id,technology_id) VALUES (?,?)",'ii',$signerId,$tech);
    $classSlot=$insertFixture("INSERT INTO timetables(institution_id,session_id,technology_id,subject_id,class_name,section,day_of_week,start_time,end_time,room_number,staff_id)
        VALUES (?,?,?,?,'DEV_TEST_Year1','B',?,'09:30','10:30','DEV_TEST  Hall',?)",'iiiisi',$tenant,$session,$tech,$subject,date('l',strtotime($future)),$signerId);
    policyDenied(fn()=>$registrar->changeSchedule($paperId,0,['staff'=>$secondStaff]+$booking,$session));
    policyDenied(fn()=>$registrar->changeSchedule($paperId,0,['room'=>'DEV_TEST Other']+$booking,$session));
    $insertFixture("DELETE FROM timetables WHERE institution_id=? AND id=?",'ii',$tenant,$classSlot);
    $slot=$registrar->changeSchedule($paperId,0,$booking,$session)['slot_id'];
    require_once __DIR__.'/../includes/TimetableService.php';
    $calendarService=new TimetableService($conn,$tenant,$session);
    $preview=$calendarService->checkSlotConflicts(['class_name'=>'DEV_TEST_Year1','section'=>'B','technology_id'=>$tech,
        'day'=>date('l',strtotime($future)),'start_time'=>'09:15','end_time'=>'10:15','room_number'=>'DEV_TEST Hall']);
    policyExpect(str_contains(implode(' ',$preview['conflicts']),'Room or teacher reserved for an examination.'),'Reverse timetable conflict: '.json_encode($preview));
    $classAttempt=$calendarService->saveSlot($signerId,'DEV_TEST_calendar@example.invalid',[
        'class_name'=>'DEV_TEST_Year1','section'=>'B','technology_id'=>$tech,'subject_id'=>$subject,
        'day'=>date('l',strtotime($future)),'start_time'=>'09:15','end_time'=>'10:15','room_number'=>'DEV_TEST Hall']);
    policyExpect($classAttempt['status']==='error' && str_contains($classAttempt['message'],'reserved for an examination'),
        'Timetable write must respect a scheduled exam: '.json_encode($classAttempt));
    // Recreate an m336 booking and verify m337 backfill on the isolated CLI fixture.
    $insertFixture('DELETE FROM exam_slot_rooms WHERE institution_id=? AND slot_id=?','ii',$tenant,$slot);
    $upgrade=require __DIR__.'/../includes/migrations/list/m337_exam_room_allocations.php';
    policyExpect($upgrade($conn) && $upgrade($conn),'Repeat slot migration');
    $legacyPlan=$registrar->scheduleOptions($paperId);
    policyExpect(count($legacyPlan['rooms'])===1 && $legacyPlan['roster'][0]['seat']===1,'Single-room booking upgrade');
    $scheduled=array_column($registrar->papers(false),null,'id')[$paperId];
    policyExpect($scheduled['exam_day']===$future && $scheduled['exam_start']==='09:00','Schedule timezone roundtrip');
    policyExpect($registrar->scheduleOptions($paperId)['count']===1,'Scheduled roster size');
    policyDenied(fn()=>$registrar->changeSchedule($paperId,0,$booking,$session));
    foreach ([['room'=>'dev_test  hall']+$otherBooking,['staff'=>$signerId]+$otherBooking,$otherBooking] as $i=>$attempt) {
        try {
            $registrar->changeSchedule($s['id'],0,$attempt,$session);
            throw new RuntimeException('Schedule conflict not caught');
        } catch (DomainException $e) {
            policyExpect(str_contains($e->getMessage(),['Room','Invigilator','student'][$i]),'Wrong conflict: '.$e->getMessage());
        }
    }
    $adjacent=$registrar->changeSchedule($s['id'],0,['start'=>'10:00','end'=>'11:00']+$booking,$session)['slot_id'];
    policyDenied(fn()=>$registrar->changeSchedule($paperId,$slot,['end'=>'10:01']+$booking,$session));
    policyExpect($registrar->scheduleOptions($paperId)['slot']['id']===$slot,'Failed move lost the original slot');
    try {
        (new AcademicPolicyService($conn,$tenant,$signerId,$failAudit))->changeSchedule($paperId,$slot,null,$session);
        throw new RuntimeException('Schedule audit rollback missing');
    } catch (RuntimeException $e) {policyExpect(str_contains($e->getMessage(),'audit record'),'Schedule audit');}
    $registrar->changeSchedule($s['id'],$adjacent,null,$session);
    $thirdStaff=$addActor($tenant,$cycleRights);
    $multi=['rooms'=>[['room'=>'North','capacity'=>5,'staff'=>[$signerId,$secondStaff]],
        ['room'=>'South','capacity'=>8,'staff'=>[$thirdStaff]]]]+$booking;
    $multiId=$registrar->changeSchedule($paperId,$slot,$multi,$session)['slot_id'];
    $allocation=$registrar->scheduleOptions($paperId);
    $secondary=$calendarService->checkSlotConflicts(['class_name'=>'DEV_TEST_Year1','section'=>'B','technology_id'=>$tech,
        'day'=>date('l',strtotime($future)),'start_time'=>'09:15','end_time'=>'10:15','room_number'=>'South']);
    policyExpect(str_contains(implode(' ',$secondary['conflicts']),'reserved for an examination'),'Secondary room timetable overlap');
    policyExpect(count($allocation['rooms'])===2 && count($allocation['rooms'][0]['staff'])===2,'Multiple rooms and duties');
    policyDenied(fn()=>$registrar->changeSchedule($s['id'],0,['room'=>'SOUTH']+$booking,$session));
    policyDenied(fn()=>$registrar->changeSchedule($s['id'],0,$otherBooking,$session));
    $duplicate=$multi;
    $duplicate['rooms'][1]['staff']=[$secondStaff];
    policyDenied(fn()=>$registrar->changeSchedule($paperId,$multiId,$duplicate,$session));
    $duplicate=$multi;
    $duplicate['rooms'][1]['room']='north';
    policyDenied(fn()=>$registrar->changeSchedule($paperId,$multiId,$duplicate,$session));
    $cid=$allocation['roster'][0]['id'];
    foreach ([[[$cid,2,9]],[[0,2,1]],[]] as $wrong) {
        policyDenied(fn()=>$registrar->changeSchedule($paperId,$multiId,['seats'=>$wrong]+$multi,$session));
    }
    $move=$registrar->changeSchedule($paperId,$multiId,['seats'=>[[$cid,2,7]]]+$multi,$session);
    $seated=$registrar->scheduleOptions($paperId)['roster'][0];
    policyExpect($seated['position']===2 && $seated['seat']===7,'Individual seating persisted');
    $registrar->changeSchedule($paperId,$move['slot_id'],null,$session);
    echo "Schedule conflict, adjacency, isolation and rollback checks passed\n";
    $insertFixture("UPDATE student_admissions SET section='C' WHERE institution_id=? AND id=?",'ii',$tenant,$admission);
    policyExpect($registrar->paper($paperId,false)['binding']['roster'][0]['section']==='B','Frozen roster moved');
    policyExpect(count($signer->papers(true))===4 && !$alien->papers(true),'Cycle listing and isolation');
    $conn->begin_transaction();
    try {
        $insertFixture("UPDATE exam_paper_roster SET enrollment_json='{}' WHERE institution_id=? AND paper_id=?",'ii',$tenant,$paperId);
        policyDenied(fn()=>$signer->paper($paperId,true));
    } finally { $conn->rollback(); }
    policyExpect($signer->paper($paperId,true)['binding']['roster'][0]['candidate_id']>0,'Candidate binding missing');
    echo "Exam roster isolation, multiple sittings, approval, stale data and rollback passed\n";
    $plan=$insertFixture("INSERT INTO fee_plans(institution_id,name) VALUES (?,'DEV_TEST_fees')",'i',$tenant);
    $item=$insertFixture("INSERT INTO fee_plan_items(plan_id,label) VALUES (?,'DEV_TEST_item')",'i',$plan);
    $insertFixture("UPDATE subjects SET credit_hours=3 WHERE institution_id=? AND id=?",'ii',$tenant,$subject);
    $gpa=['version'=>'gpa-v1','minimum'=>'2.0','credits'=>[3],
        'bands'=>array_map(static fn($band,$points)=>['label'=>$band['label'],'points'=>$points],$policy['grades'],['0','1','2','3','3.5','4'])];
    $entry=$policy+['attempts'=>['version'=>'attempt-v1','method'=>'best','cycles'=>['DEV_TEST_ENTRY','DEV_TEST_REPEAT']],
        'progression'=>['version'=>'progression-v1','subjects'=>[$subject],'max_failures'=>0,'gpa'=>$gpa],
        'eligibility'=>['version'=>'entry-v1','attendance_bps'=>7500,'waivable'=>['fee-'.$item],'fees'=>[['item'=>$item,'mode'=>'paid']]]];
    $useConditions=in_array('--conditions',$argv,true);
    if ($useConditions) {
        $entry['eligibility']['version']='entry-v2';
        $lateRule=['fact'=>'late','op'=>'gte','value'=>2,'not'=>false];
        for ($level=0;$level<4;$level++) {
            $lateRule=['group'=>'any','children'=>[$lateRule],'not'=>false];
        }
        $entry['eligibility']['conditions']=[['label'=>'Repeated lateness','when'=>$lateRule]];
    }
    policyExpect(count($editor->entryItems())===1 && !$other->entryItems(),'Fee item scope');
    policyDenied(fn()=>$other->draft('DEV_TEST_GATE',0,$entry));
    $v=$editor->draft('DEV_TEST_GATE',0,$entry);
    $sub=$editor->submit($v['id'],$v['digest'],$examples);
    $insertFixture("UPDATE subjects SET credit_hours=4 WHERE institution_id=? AND id=?",'ii',$tenant,$subject);
    policyDenied(fn()=>$reviewer->review($v['id'],$sub['review_digest'],'approved','Changed credits'));
    $insertFixture("UPDATE subjects SET credit_hours=3 WHERE institution_id=? AND id=?",'ii',$tenant,$subject);
    $checks=json_decode($sub['simulation_json'],true,16,JSON_THROW_ON_ERROR)[0]['entry_checks'];
    policyExpect(count($checks)===5,'Entry examples missing');
    if ($useConditions) policyExpect(reset($checks)['status']==='blocked','Nested block missing from signed review');
    policyExpect(json_decode($sub['simulation_json'],true,16,JSON_THROW_ON_ERROR)[0]['attempt_preview']['official']==='DEV_TEST_ENTRY','Attempt simulation missing');
    $insertFixture('UPDATE fee_plans SET is_active=0 WHERE id=? AND institution_id=?','ii',$plan,$tenant);
    policyDenied(fn()=>$reviewer->review($v['id'],$sub['review_digest'],'approved','Inactive plan'));
    $insertFixture('UPDATE fee_plans SET is_active=1 WHERE id=? AND institution_id=?','ii',$plan,$tenant);
    $insertFixture("UPDATE subjects SET subject_name='DEV_TEST_changed' WHERE institution_id=? AND id=?",'ii',$tenant,$subject);
    policyDenied(fn()=>$reviewer->review($v['id'],$sub['review_digest'],'approved','Changed subject'));
    $insertFixture("UPDATE subjects SET subject_name='DEV_TEST_Math' WHERE institution_id=? AND id=?",'ii',$tenant,$subject);
    $reviewer->review($v['id'],$sub['review_digest'],'approved','Reviewed gates');
    policyExpect($analyst->impact($v['id'],$window)['compared']===2,'Scoring preview with entry rules');
    $assessor=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$cycleRights.',exam_eligibility'));
    $editor->planAssignment($v['id'],['ends_before'=>$future]+$window);
    $gate=['code'=>'DEV_TEST_ENTRY','reference_day'=>$today,'evidence_cutoff'=>$today]+$exam;
    $insertFixture("INSERT INTO academic_class_sections(institution_id,class_name,section,is_active) VALUES (?,'DEV_TEST_Year1','C',1)",'i',$tenant);
    foreach (['08:00','10:00'] as $time) {
        $insertFixture("INSERT INTO timetables(institution_id,session_id,technology_id,subject_id,class_name,section,day_of_week,start_time,end_time)
            VALUES (?,?,?,?,'DEV_TEST_Year1','C',?,?,?)",'iiiisss',$tenant,$session,$tech,$subject,date('l'),$time,$time==='08:00'?'09:00':'11:00');
    }
    $insertFixture("UPDATE subjects SET subject_name='DEV_TEST_changed' WHERE institution_id=? AND id=?",'ii',$tenant,$subject);
    $changedPreview=$registrar->previewPaper($gate);
    policyDenied(fn()=>$registrar->submitPaper($gate,$changedPreview['digest'],[$admission]));
    $insertFixture("UPDATE subjects SET subject_name='DEV_TEST_Math' WHERE institution_id=? AND id=?",'ii',$tenant,$subject);
    $s=$registrar->submitPaper($gate,$registrar->previewPaper($gate)['digest'],[$admission]);
    $eid=$s['id'];
    policyDenied(fn()=>$assessor->previewEntry($eid));
    $signer->reviewPaper($eid,$s['digest'],'frozen','DEV_TEST schedule approved');
    $repeat=['code'=>'DEV_TEST_REPEAT','exam_type'=>'resit']+$gate;
    policyDenied(fn()=>$registrar->previewPaper(['exam_type'=>'final']+$repeat));
    $resit=$registrar->submitPaper($repeat,$registrar->previewPaper($repeat)['digest'],[$admission]);
    $rid=$resit['id'];
    $signer->reviewPaper($rid,$resit['digest'],'frozen','DEV_TEST resit approved');
    $mid=['code'=>'DEV_TEST_MID_ONLY','exam_type'=>'midterm']+$gate;
    $midPaper=$registrar->submitPaper($mid,$registrar->previewPaper($mid)['digest'],[$admission]);
    $midId=$midPaper['id'];
    $signer->reviewPaper($midId,$midPaper['digest'],'frozen','DEV_TEST midterm approved');
    policyDenied(fn()=>$registrar->previewEntry($eid));
    policyDenied(fn()=>$assessor->previewEntry($paperId+90000));
    $insertFixture("DELETE FROM timetables WHERE institution_id=?",'i',$tenant);
    $assess=fn()=>$assessor->previewEntry($eid)['rows'][0]['decision'];
    policyDenied(fn()=>$assessor->recordEntry($paperId,$assessor->previewEntry($paperId)['digest']));
    policyExpect($assess()['status']==='review' && $assess()['attendance']['missing']===2,'Missing timetable marks');
    foreach (['08:00','10:00'] as $time) {
        $insertFixture("INSERT INTO attendance (institution_id,session_id,technology_id,subject_id,academic_class_id,student_id,
            class_name,section,status,date,lecture_start,eligible_count,marked_by)
            VALUES (?,?,?,?,?,?,'DEV_TEST_Year1','C','present',?,?,1,?)",'iiiiiissi',$tenant,$session,$tech,$subject,$class,$student,$today,$time,$author);
    }
    $invoice=$insertFixture("INSERT INTO fee_invoices(institution_id,student_id,session_id,title,total_amount,paid_amount,due_date,status,issued_at)
        VALUES(?,?,?,'DEV_TEST_fee',100,100,?,'paid',?)",'iiiss',$tenant,$student,$session,$today,$today);
    $insertFixture("INSERT INTO fee_invoice_items(institution_id,invoice_id,fee_plan_item_id,fee_head_title,amount,paid_amount,updated_at)
        VALUES (?,?,?,'DEV_TEST_charge',100,100,?)",'iiis',$tenant,$invoice,$item,$today);
    policyExpect($assess()['status']==='review','Unverified payment credited');
    $payment=$insertFixture("INSERT INTO fee_payments(institution_id,session_id,student_id,invoice_id,amount,payment_date)
        VALUES (?,?,?,?,100,?)",'iiiis',$tenant,$session,$student,$invoice,$today);
    if ($useConditions) {
        $changeLate=static fn($status)=>$insertFixture('UPDATE attendance SET status=? WHERE institution_id=? AND session_id=? AND subject_id=? AND student_id=? AND date=?',
            'siiiis',$status,$tenant,$session,$subject,$student,$today);
        $changeLate('late');
        $blocked=$assess();
        policyExpect($blocked['status']==='blocked' && $blocked['checks'][2]['label']==='Repeated lateness'
            && $assessor->entryHealth($eid,false)['sources']['condition']===1,'Frozen nested block missing');
        $changeLate('present');
        echo "Nested rule approved, frozen and exercised against live synthetic lectures\n";
    }
    $moveLecture=fn($time,$size)=>$insertFixture("UPDATE attendance SET lecture_start=?,eligible_count=?
        WHERE institution_id=? AND session_id=? AND student_id=? AND subject_id=? AND lecture_start<'09:00'",
        'siiiii',$time,$size,$tenant,$session,$student,$subject);
    $moveLecture('08:30',1);
    policyExpect($assess()['status']==='eligible','Moved complete register must count');
    $moveLecture('08:30',2);
    policyExpect($assess()['status']==='review','Incomplete register cannot prove a move');
    $moveLecture('08:00',1);
    $ok=$assessor->previewEntry($eid);
    policyExpect($ok['rows'][0]['decision']['status']==='eligible' && !isset($ok['rows'][0]['facts']),'Paid and attended');
    policyExpect($assessor->recordEntry($eid,$ok['digest'])['written']===1,'Decision creation');
    policyExpect($assessor->recordEntry($eid,$ok['digest'])['written']===0,'Repeated decision');
    $markRights=$cycleRights.',exam_marks_enter,exam_marks_verify';
    $markerId=$addActor($tenant,$markRights);
    $contributor=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$markRights));
    $marker=new AcademicPolicyService($conn,$tenant,$markerId);
    $verifier=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$cycleRights.',exam_marks_verify'));
    $foreignMarker=new AcademicPolicyService($conn,$tenants[2],$addActor($tenants[2],$markRights));
    policyDenied(fn()=>$foreignMarker->markSheet($eid,false));
    policyDenied(fn()=>$assessor->markSheet($eid,false));
    $readMark=fn()=>$marker->markSheet($eid,false)['members'][0];
    $ref=fn()=>array_intersect_key($readMark(),array_flip(['candidate_id','revision','digest','entry_id']));
    $draftMark=$ref()+['kind'=>'marks','marks'=>['sessional'=>'0','board'=>''],'hold'=>''];
    $futureSlot=$registrar->changeSchedule($eid,0,['start'=>'15:00','end'=>'16:00','room'=>'DEV_TEST timing']+$otherBooking,$session)['slot_id'];
    policyDenied(fn()=>$marker->writeMarks($eid,'draft',[$draftMark]));
    $registrar->changeSchedule($eid,$futureSlot,null,$session);
    policyDenied(fn()=>$verifier->writeMarks($eid,'draft',[$draftMark]));
    foreach ([$draftMark,['marks'=>['board'=>'101']]+$draftMark,['kind'=>'absent']+$draftMark] as $bad) {
        try {
            $marker->writeMarks($eid,'submitted',[$bad]);
            throw new RuntimeException('Accepted invalid marks');
        } catch (InvalidArgumentException $expected) {}
    }
    policyDenied(fn()=>$marker->writeMarks($eid,'draft',[$draftMark,['candidate_id'=>-1]+$draftMark]));
    try {
        (new AcademicPolicyService($conn,$tenant,$markerId,$failAudit))->writeMarks($eid,'draft',[$draftMark]);
        throw new RuntimeException('Expected rollback');
    } catch (RuntimeException $e) { policyExpect(str_contains($e->getMessage(),'audit record'),'Audit failure'); }
    policyExpect($readMark()['revision']===0,'Partial marks');
    $receipt=$contributor->writeMarks($eid,'draft',[$draftMark])['drafts'];
    $savedDraft=$ref();
    policyExpect($receipt[0]['digest']===$savedDraft['digest'] && $receipt[0]['result']['revision']===$savedDraft['revision']
        && $receipt[0]['candidate_id']===$draftMark['candidate_id'],'Committed draft receipt');
    policyExpect($contributor->writeMarks($eid,'draft',[$draftMark])['drafts']==$receipt,'Draft receipt on retry');
    policyExpect($readMark()['result']['score']['missing']===['board'],'Zero score is valid');
    policyExpect($contributor->writeMarks($eid,'draft',[$draftMark])['count']===0,'Mark replay');
    policyDenied(fn()=>$marker->writeMarks($eid,'draft',[['hold'=>'changed']+$draftMark]));
    require __DIR__.'/fixtures/exam_teacher_windows.php';
    $marker->writeMarks($eid,'submitted',[$ref()+['kind'=>'absent','marks'=>[]]]);
    $check=$ref()+['reason'=>'DEV_TEST check register'];
    policyDenied(fn()=>$marker->writeMarks($eid,'verified',[$check]));
    policyDenied(fn()=>$contributor->writeMarks($eid,'verified',[$check]));
    $verifier->writeMarks($eid,'returned',[$check]);
    $marker->writeMarks($eid,'submitted',[$ref()+['marks'=>['sessional'=>'90','board'=>'80']]+$draftMark]);
    policyDenied(fn()=>$verifier->writeMarks($eid,'verified',[$check]));
    $verifier->writeMarks($eid,'verified',[$ref()+['reason'=>'DEV_TEST checked']]);
    $final=$readMark();
    policyExpect($final['revision']===8 && $final['state']==='verified' && $final['result']['score']['status']==='pass','Verified revision');
    policyDenied(fn()=>$marker->writeMarks($eid,'draft',[$ref()+$draftMark]));
    $trace=$verifier->markHistory($eid,$final['candidate_id'],true);
    policyExpect(array_column($trace,'state')===['verified','submitted','returned','submitted','returned','submitted','draft','draft'],'Revision order');
    policyDenied(fn()=>$foreignMarker->markHistory($eid,$final['candidate_id'],false));
    policyDenied(fn()=>$marker->markHistory($eid,-1,false));
    $cycleId=$registrar->paper($eid,false)['cycle_id'];
    $pubRights=$cycleRights.',exam_publish';
    $publisherId=$addActor($tenant,$pubRights);
    $publisher=new AcademicPolicyService($conn,$tenant,$publisherId);
    $blockPublisher=static function(int $blocked) use ($conn,$tenant,$publisherId) {
        $stmt=$conn->prepare('UPDATE users SET blocked=? WHERE institution_id=? AND id=?');
        $stmt->bind_param('iii',$blocked,$tenant,$publisherId);
        policyExpect($stmt->execute() && $stmt->affected_rows===1,'Publisher fixture');
    };
    $releaseId=$addActor($tenant,$pubRights);
    $releaser=new AcademicPolicyService($conn,$tenant,$releaseId);
    $release=fn()=>$publisher->publication($cycleId);
    $readTranscript=fn()=>ExamPublicationReader::transcript($conn,$tenant,$student);
    policyDenied(fn()=>$registrar->publication($cycleId));
    $shadow=$release();
    policyExpect($shadow['authority']['mode']==='shadow' && !$readTranscript(),'Unreleased results exposed');
    $digestScope=$shadow['digest'];
    $control=fn($actor,$rev,$state,$day='')=>$actor->activateCycle($cycleId,$rev,$digestScope,$state,'DEV_TEST activation',$day);
    $control($publisher,0,'pending',$future);
    policyDenied(fn()=>$control($publisher,1,'managed'));
    $blockPublisher(1);
    policyDenied(fn()=>$control($releaser,1,'managed'));
    $blockPublisher(0);
    $control($releaser,1,'managed');
    policyExpect($release()['authority']['mode']==='scheduled','Scheduled activation');
    $scheduled=$release()['authority'];
    $cycleZone=new DateTimeZone($registrar->paper($eid,false)['binding']['cycle']['timezone']);
    $activation=(new DateTimeImmutable($scheduled['effective_at'],new DateTimeZone('UTC')))->setTimezone($cycleZone);
    policyExpect($activation->format('Y-m-d H:i:s')===$future.' 00:00:00','A09 activation is not local midnight');
    $control($releaser,2,'cancelled');
    $control($publisher,3,'pending',$today);
    $control($releaser,4,'managed');
    $legacyService=new ExamResultService($conn,$tenant);
    // Preserve score compatibility coverage independently of the retired browser grid.
    foreach (ExamPolicyService::getPresets() as $presetKey=>$preset) {
        $converted=ExamPolicyReadinessService::scoringDraft($preset);
        $componentKeys=array_column($preset['components'],'component_key');
        foreach ([[0,0],[100,100],[35,35],[39,39],[40,40],[80,20],[68,72],[94,81]] as $pair) {
            $sampleMarks=array_combine($componentKeys,$pair);
            $original=$legacyService->calculateComponentScore($sampleMarks,$preset);
            $currentScore=ExamEvaluator::evaluateScore($converted,$sampleMarks);
            foreach (['weighted_percentage','final_percentage'] as $metric) {
                policyExpect($original[$metric]===(float)$currentScore[$metric],"$presetKey $metric changed");
            }
            $expectedStatus=$original['grace_awarded']>0?'grace':($original['final_percentage']>=$preset['pass_percentage']?'pass':'fail');
            policyExpect($currentScore['status']===$expectedStatus && $currentScore['grade']===ExamResultService::resolveGrade($original['final_percentage']),
                "$presetKey grade or status changed");
        }
    }
    $findLegacy=$conn->prepare('SELECT id FROM examination_results WHERE institution_id=? AND subject_id=? AND student_id=?');
    $findLegacy->bind_param('iii',$tenant,$subject,$student);
    $findLegacy->execute();
    $legacyId=$findLegacy->get_result()->fetch_column();
    policyExpect($legacyId>0 && !$legacyService->setResultStatus($legacyId,'withheld','DEV_TEST lock')['success'] &&
        !$legacyService->deleteResult($legacyId)['success'],'Legacy result protection');
    $managed=$release();
    policyExpect(!$managed['issues'] && $managed['stats']['passed']===1,'Managed readiness');
    $publish=fn($actor,$state,$rev)=>$actor->publish($cycleId,$state,$rev,$managed['manifest'],'DEV_TEST release',0);
    // Simulate a future booking left by a pre-upgrade installation with verified marks.
    $legacySlot=$insertFixture("INSERT INTO exam_schedule_slots
        (institution_id,cycle_id,paper_id,starts_utc,ends_utc,room,capacity,invigilator_id,created_by,created_utc)
        VALUES (?,?,?,UTC_TIMESTAMP()+INTERVAL 1 DAY,UTC_TIMESTAMP()+INTERVAL 2 DAY,'DEV_TEST timing',40,?,?,UTC_TIMESTAMP())",
        'iiiii',$tenant,$cycleId,$eid,$signerId,$signerId);
    policyExpect(in_array('A scheduled exam has not ended yet.',$release()['issues'],true),'Future booking must block publication');
    policyDenied(fn()=>$publish($publisher,'pending',0));
    $insertFixture('DELETE FROM exam_schedule_slots WHERE institution_id=? AND id=?','ii',$tenant,$legacySlot);
    $request=$publish($publisher,'pending',0);
    policyExpect($publish($publisher,'pending',0)===$request && !$readTranscript(),'Release request retry');
    policyDenied(fn()=>$publish($publisher,'published',1));
    $blockPublisher(1);
    policyDenied(fn()=>$publish($releaser,'published',1));
    $blockPublisher(0);
    try {
        $publish(new AcademicPolicyService($conn,$tenant,$releaseId,$failAudit),'published',1);
        throw new RuntimeException('Missing audit');
    } catch(RuntimeException $e) {policyExpect(str_contains($e->getMessage(),'audit record'),'Release audit rollback');}
    policyExpect(!$readTranscript(),'Failed publication visible');
    $released=$publish($releaser,'published',1);
    policyExpect($released===$publish($releaser,'published',1),'Release retry');
    $transcript=$readTranscript();
    policyExpect(count($transcript)===1 && $transcript[0]['score']['status']==='pass' && !isset($transcript[0]['hold'])
        && !ExamPublicationReader::transcript($conn,$tenants[2],$student),'Candidate transcript isolation');
    $amender=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$markRights.',exam_amend,exam_hold_manage'));
    $correct=fn($hold,$board)=>$ref()+['reason'=>'DEV_TEST checked script','kind'=>'marks','hold'=>$hold,
        'marks'=>['sessional'=>'90','board'=>$board]];
    policyDenied(fn()=>$marker->writeMarks($eid,'amend',[$correct('DEV_TEST hold','80')]));
    $amender->writeMarks($eid,'amend',[$correct('DEV_TEST hold','80')]);
    policyDenied(fn()=>$amender->writeMarks($eid,'verified',[$ref()+['reason'=>'DEV_TEST self']]));
    policyExpect($release()['stats']['pending']===1 && $readTranscript()===$transcript,'Private correction');
    $verifier->writeMarks($eid,'verified',[$ref()+['reason'=>'DEV_TEST hold verified']]);
    $replaceRelease=static function($held) use($release,$cycleId,$publisher,$releaser,$readTranscript) {
        $view=$release();
        policyExpect(count($view['changes'])===1 && $view['stats']['held']===$held,'Impact preview');
        $prior=$readTranscript();
        $revision=$view['last']['revision'];
        $publisher->publish($cycleId,'pending',$revision,$view['manifest'],'DEV_TEST replace',$held);
        policyExpect($readTranscript()===$prior,'Previous transcript must remain until approval');
        $releaser->publish($cycleId,'published',$revision+1,$view['manifest'],'DEV_TEST approve',$held);
    };
    $replaceRelease(1);
    policyExpect(!$readTranscript(),'Held result visible');
    $amender->writeMarks($eid,'amend',[$correct('','95')]);
    $verifier->writeMarks($eid,'verified',[$ref()+['reason'=>'DEV_TEST correction verified']]);
    $replaceRelease(0);
    $transcript=$readTranscript();
    $final=$readMark();
    policyExpect(count($transcript)===1 && $transcript[0]['publication_revision']===3 && $transcript[0]['marks']['board']==='95','Corrected release');
    $openReviews=$release()['reviews'];
    policyExpect($transcript[0]['attempt_status']==='Official result','Original final selection');
    policyExpect($transcript[0]['cycle_gpa']['value']==='4.00' && $transcript[0]['cycle_gpa']['credits']===3,'Cycle GPA');
    $insertFixture("UPDATE subjects SET credit_hours=5 WHERE institution_id=? AND id=?",'ii',$tenant,$subject);
    policyExpect($readTranscript()===$transcript,'Recomputed from live credits');
    $insertFixture("UPDATE subjects SET credit_hours=3 WHERE institution_id=? AND id=?",'ii',$tenant,$subject);
    $auditActor=$addActor($tenant,$cycleRights.',exam_audit_view');
    $auditor=new AcademicPolicyService($conn,$tenant,$auditActor);
    $progress=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$cycleRights.',exam_audit_view,promotion_management'));
    policyDenied(fn()=>$auditor->progression($cycleId));
    policyDenied(fn()=>$alien->progression($cycleId));
    policyExpect($progress->progression($cycleId)['rows'][0]['recommendation']==='Recommend promotion','Final recommendation');
    $nextYear=$insertFixture("INSERT INTO academic_sessions(institution_id,name,session_name)
        VALUES (?,'DEV_TEST_Next','DEV_TEST_Next')",'i',$tenant);
    $insertFixture("UPDATE student_admissions SET status='transferred' WHERE institution_id=? AND id=?",'ii',$tenant,$admission);
    try {
        policyExpect($readMark()['entry']==='reassess','Unexplained transfer permitted a correction');
        $promotionId=$insertFixture("INSERT INTO student_admission_status_history
            (institution_id,student_id,admission_id,action_type,status_before,status_after,effective_date,reason,new_session_id,changed_by_user_id)
            SELECT institution_id,student_id,id,'promote','active','transferred',CURDATE(),'DEV_TEST promotion',?,?
            FROM student_admissions WHERE institution_id=? AND id=?",'iiii',$nextYear,$signerId,$tenant,$admission);
        policyExpect($readMark()['entry']==='eligible','Promotion blocked a published correction');
        policyExpect($assessor->previewEntry($eid)['rows'][0]['decision']['status']!=='eligible',
            'Historical correction reopened eligibility for a transferred admission');
        $movedAdvice=$progress->progression($cycleId)['rows'][0];
        policyExpect($movedAdvice['recommendation']==='Review enrollment'
            && $movedAdvice['academic_recommendation']==='Recommend promotion','Missing historical academic outcome');
        policyExpect($marker->markSheet($rid,false)['members'][0]['entry']!=='eligible','Promotion enabled unpublished marks');
        $insertFixture("UPDATE student_admissions SET section='D' WHERE institution_id=? AND id=?",'ii',$tenant,$admission);
        policyExpect($readMark()['entry']==='reassess','Promotion concealed a changed section');
    } finally {
        if (isset($promotionId)) $insertFixture('DELETE FROM student_admission_status_history WHERE institution_id=? AND id=?','ii',$tenant,$promotionId);
        $insertFixture("UPDATE student_admissions SET status='active',section='C' WHERE institution_id=? AND id=?",'ii',$tenant,$admission);
        $insertFixture('DELETE FROM academic_sessions WHERE institution_id=? AND id=?','ii',$tenant,$nextYear);
    }
    $insertFixture("UPDATE student_admissions SET section='D' WHERE institution_id=? AND id=?",'ii',$tenant,$admission);
    policyExpect($progress->progression($cycleId)['rows'][0]['recommendation']==='Review enrollment','Transferred section');
    $insertFixture("UPDATE student_admissions SET section='C' WHERE institution_id=? AND id=?",'ii',$tenant,$admission);
    $exporter=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$cycleRights.',exam_audit_view,exam_export'));
    policyDenied(fn()=>$publisher->gazette($cycleId));
    $gazette=$auditor->gazette($cycleId);
    policyExpect(count($gazette['history'])===3 && $gazette['release']['revision']===3,'Publication history');
    $oldId=$gazette['history'][2]['id'];
    $csv=$exporter->gazette($cycleId,$gazette['release']['id'],0,1,true);
    policyExpect(str_contains($csv['csv'],'board 95/') && str_contains($gazette['rows'][0]['Components'],'board 95/'),'Missing published component');
    $heldId=$gazette['history'][1]['id'];
    policyDenied(fn()=>$auditor->gazette($cycleId,$oldId,0,1,true));
    policyDenied(fn()=>$exporter->gazette($cycleId,$oldId,PHP_INT_MAX));
    policyDenied(fn()=>$exporter->gazette($cycleId,$oldId,0,2));
    $historic=$auditor->gazette($cycleId,$oldId);
    policyExpect($historic['rows'][0]['Release']==='Superseded' && $historic['rows'][0]['Percentage']!==$gazette['rows'][0]['Percentage'],'Old scores preserved');
    $protected=$auditor->gazette($cycleId,$heldId,$eid)['performance'];
    policyExpect($protected['groups'][0]['mean']===null && $protected['groups'][0]['held']===1 && !$protected['grades'],'Held analytics leaked');
    $heldCsv=$exporter->gazette($cycleId,$heldId,$eid,1,true);
    policyExpect($heldCsv['total']===1 && str_ends_with(trim($heldCsv['csv']),',held,,'),'Held CSV must hide scores');

    policyExpect(count($openReviews)===2,'Downstream review missing');
    $releaser->resolveReleaseReview($cycleId,$openReviews[0]['id'],'DEV_TEST checked');
    policyExpect(count($release()['reviews'])===1,'Downstream review resolution');
    $control($releaser,5,'paused');
    policyExpect($readTranscript()===$transcript && !$legacyService->deleteResult($legacyId)['success'],'Rollback preserves release');
    $assessor->recordEntry($rid,$assessor->previewEntry($rid)['digest']);
    $repeatRef=fn()=>array_intersect_key($marker->markSheet($rid,false)['members'][0],array_flip(['candidate_id','revision','digest','entry_id']));
    $marker->writeMarks($rid,'submitted',[$repeatRef()+['kind'=>'marks','marks'=>['sessional'=>'0','board'=>'22'],'hold'=>'']]);
    $verifier->writeMarks($rid,'verified',[$repeatRef()+['reason'=>'DEV_TEST checked resit']]);
    $repeatCycle=$registrar->paper($rid,false)['cycle_id'];
    $repeatScope=$publisher->publication($repeatCycle);
    $publisher->activateCycle($repeatCycle,0,$repeatScope['digest'],'pending','DEV_TEST repeat',$today);
    $releaser->activateCycle($repeatCycle,1,$repeatScope['digest'],'managed','DEV_TEST repeat');
    $repeatView=$publisher->publication($repeatCycle);
    policyExpect(!$repeatView['issues'] && $repeatView['items'][0]['selection']['official']==='DEV_TEST_ENTRY','Best attempt preview');
    $publisher->publish($repeatCycle,'pending',0,$repeatView['manifest'],'DEV_TEST submit resit',0);
    $releaser->publish($repeatCycle,'published',1,$repeatView['manifest'],'DEV_TEST approve resit',0);
    $both=$readTranscript();
    policyExpect(count($both)===2 && $both[0]['attempt_status']==='Other attempt' && $both[1]===$transcript[0],'Resit replaced the best grade');
    policyExpect($auditor->gazette($repeatCycle)['rows'][0]['Official at release']==='DEV_TEST_ENTRY','Resit gazette selection');
    foreach (['DEV_TEST review',''] as $hold) {
        $amender->writeMarks($rid,'amend',[$repeatRef()+['kind'=>'marks','marks'=>['sessional'=>'100','board'=>'100'],
            'hold'=>$hold,'reason'=>'DEV_TEST recheck']]);
        $verifier->writeMarks($rid,'verified',[$repeatRef()+['reason'=>'DEV_TEST independently verified']]);
        $checkRepeat=$publisher->publication($repeatCycle);
        $revision=$checkRepeat['last']['revision'];
        $publisher->publish($repeatCycle,'pending',$revision,$checkRepeat['manifest'],'DEV_TEST submit',(int)($hold!==''));
        $releaser->publish($repeatCycle,'published',$revision+1,$checkRepeat['manifest'],'DEV_TEST release',(int)($hold!==''));
        $visible=$readTranscript();
        $advice=$progress->progression($cycleId)['rows'][0];
        policyExpect($hold!=='' ? ($advice['gpa']===null && $visible[0]['cycle_gpa']===null) :
            ($advice['gpa']['credits']===3 && $visible[1]['cycle_gpa']===$advice['gpa']),'Resit counted twice or held GPA leaked');
        policyExpect($advice['recommendation']===($hold!==''?'Review required':'Recommend promotion'),'Resit recommendation');
        if ($hold==='') policyExpect($advice['details'][0]['official']==='DEV_TEST_REPEAT','Progression source');
        if ($hold!=='') policyExpect(count($visible)===1 && $visible[0]['attempt_status']==='Pending review','Held resit fallback');
        else policyExpect(array_column($visible,'attempt_status')===['Official result','Other attempt'],'Regraded resit selection');
    }
    $assessor->recordEntry($midId,$assessor->previewEntry($midId)['digest']);
    $midRef=fn()=>array_intersect_key($marker->markSheet($midId,false)['members'][0],array_flip(['candidate_id','revision','digest','entry_id']));
    $marker->writeMarks($midId,'submitted',[$midRef()+['kind'=>'marks','marks'=>['sessional'=>'45','board'=>'45'],'hold'=>'']]);
    $verifier->writeMarks($midId,'verified',[$midRef()+['reason'=>'DEV_TEST midterm review']]);
    $midCycle=$registrar->paper($midId,false)['cycle_id'];
    $midScope=$publisher->publication($midCycle);
    $publisher->activateCycle($midCycle,0,$midScope['digest'],'pending','DEV_TEST midterm',$today);
    $releaser->activateCycle($midCycle,1,$midScope['digest'],'managed','DEV_TEST midterm');
    $midView=$publisher->publication($midCycle);
    $publisher->publish($midCycle,'pending',0,$midView['manifest'],'DEV_TEST midterm',0);
    $releaser->publish($midCycle,'published',1,$midView['manifest'],'DEV_TEST midterm approved',0);
    $allSittings=$readTranscript();
    policyExpect(count($allSittings)===3 && $allSittings[0]['type']==='midterm' && !isset($allSittings[0]['attempt_status'])
        && array_slice($allSittings,1)===$visible,'Midterm affected the final and resit');
    echo "Published resit, original preservation and best selection passed\n";
    echo "Cycle activation, legacy lock, release audit and transcript isolation passed\n";
    $permitRights=$cycleRights.',exam_permit_issue';
    $officerId=$addActor($tenant,$permitRights);
    $officer=new AcademicPolicyService($conn,$tenant,$officerId);
    $controller=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$permitRights));
    $outside=new AcademicPolicyService($conn,$tenants[2],$addActor($tenants[2],$permitRights));
    policyDenied(fn()=>$outside->permitRegister($eid));
    policyDenied(fn()=>$assessor->permitRegister($eid));
    $reg=fn()=>$officer->permitRegister($eid);
    $pd=$reg()['paper_digest'];
    $batch=fn()=>[array_intersect_key($reg()['members'][0],array_flip(['candidate_id','entry_id','revision']))];
    $initial=$batch();
    $issue=fn($op,$rows,$key,$ver=2)=>$officer->changePermits($eid,$ver,$op,$rows,'DEV_TEST issue',md5($key));
    policyDenied(fn()=>$issue('issue',$initial,'disabled',0));
    $officer->controlPermits($eid,0,$pd,'pending','DEV_TEST enable');
    $withoutRight($officerId,$permitRights,'exam_permit_issue',fn()=>$controller->controlPermits($eid,1,$pd,'active','Revoked officer'));
    policyDenied(fn()=>$officer->controlPermits($eid,1,$pd,'active','DEV_TEST self'));
    $controller->controlPermits($eid,1,$pd,'active','DEV_TEST approve');
    policyDenied(fn()=>$issue('issue',[...$initial,['candidate_id'=>-1]],'mixed'));
    try {
        (new AcademicPolicyService($conn,$tenant,$officerId,$failAudit))->changePermits($eid,2,'issue',$initial,'DEV_TEST',md5('failure'));
        throw new RuntimeException('Expected audit rollback');
    } catch (RuntimeException $e) {policyExpect(str_contains($e->getMessage(),'audit record'),'Permit audit failure');}
    policyExpect($reg()['members'][0]['state']==='unissued','Permit rollback');
    $issued=$issue('issue',$initial,'first');
    policyExpect($issued===$issue('issue',$initial,'first'),'Permit retry');
    policyDenied(fn()=>$issue('issue',$initial,'duplicate'));
    policyDenied(fn()=>$issue('replace',$batch(),'first'));
    policyExpect($issue('reprint',$batch(),'print')['serials']===$issued['serials'],'Reprint number');
    $controller->controlPermits($eid,2,$pd,'stopped','DEV_TEST pause');
    policyExpect($reg()['members'][0]['state']==='suspended','Suspension');
    policyDenied(fn()=>$issue('reprint',$batch(),'stopped',3));
    $officer->controlPermits($eid,3,$pd,'pending','DEV_TEST resume');
    $controller->controlPermits($eid,4,$pd,'active','DEV_TEST resume');
    policyExpect($reg()['members'][0]['state']==='review','Fresh review after restart');
    $replacement=$issue('replace',$batch(),'new',5);
    policyExpect($replacement['serials']!==$issued['serials'],'New serial required');
    $insertFixture("UPDATE exam_result_revisions SET previous_digest='broken' WHERE institution_id=? AND attempt_id=? AND revision=1",'ii',$tenant,$final['attempt_id']);
    policyDenied(fn()=>$marker->markHistory($eid,$final['candidate_id'],false));
    $insertFixture("UPDATE exam_result_revisions SET previous_digest='' WHERE institution_id=? AND attempt_id=? AND revision=1",'ii',$tenant,$final['attempt_id']);
    $insertFixture("UPDATE fee_payments SET status='voided' WHERE institution_id=? AND id=?",'ii',$tenant,$payment);
    policyDenied(fn()=>$assessor->recordEntry($eid,$ok['digest']));
    policyExpect($readMark()['entry']==='reassess' && $readMark()['digest']===$final['digest'],'Changed eligibility');
    policyExpect($reg()['members'][0]['state']==='review','Reversal requires permit review');
    $monitor=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$permitRights.',exam_eligibility'));
    policyDenied(fn()=>$officer->entryHealth($eid,true));
    policyDenied(fn()=>$assessor->entryHealth($eid,true));
    policyDenied(fn()=>$monitor->entryHealth(-1,true));
    $health=$monitor->entryHealth($eid,true);
    policyExpect($health['changed']===1 && $health['missing']===0 && $health['sources']===['attendance'=>0,'fee'=>1,'roster'=>0]
        && $health['decisions']['review']===1 && $health['permits']['counts']===['review'=>1],'Reversal missing from entry review');
    policyExpect($assessor->entryHealth($eid,false)['permits']===null && !str_contains(json_encode($health),'candidate_id'),'Scoped entry totals');
    policyDenied(fn()=>$issue('reprint',$batch(),'invalid',5));
    policyDenied(fn()=>$issue('replace',$batch(),'invalid',5));
    $issue('revoke',$batch(),'void',5);
    policyExpect($reg()['members'][0]['state']==='revoked' && count($reg()['members'][0]['history'])===4,'Revocation history');
    echo "Permit control, retries, reversal, stop, reprint and replacement passed\n";
    echo "Private marks, eligibility, verification, retries and audit rollback passed\n";
    policyExpect($assess()['status']==='review','Payment reversal mismatch');
    $insertFixture("UPDATE fee_invoices SET status='unpaid',paid_amount=0 WHERE institution_id=? AND id=?",'ii',$tenant,$invoice);
    $insertFixture("UPDATE fee_invoice_items SET paid_amount=0,updated_at=? WHERE institution_id=? AND invoice_id=?",'sii',$today,$tenant,$invoice);
    policyExpect($assess()['status']==='blocked','Outstanding charge');
    policyExpect($assessor->recordEntry($eid,$assessor->previewEntry($eid)['digest'])['written']===1,'Decision revision');
    if (in_array('--applicant-print',$argv,true)) require __DIR__.'/fixtures/exam_applicant_print.php';
    $moderatorRights=$cycleRights.',exam_eligibility,exam_exception_approve';
    $requesterId=$addActor($tenant,$moderatorRights);
    $requester=new AcademicPolicyService($conn,$tenant,$requesterId);
    $moderator=new AcademicPolicyService($conn,$tenant,$addActor($tenant,$moderatorRights));
    $cid=$final['candidate_id'];
    $exception=fn()=>$requester->exceptions($eid,$cid);
    $params=static function() use($exception,$today):array {
        $info=$exception();
        return ['digest'=>$info['digest'],'expected'=>$info['items'][0]['request']['id'] ?? 0,'entry_id'=>$info['entry_id'],
            'reason'=>'DEV_TEST emergency','reference'=>'DEV_TEST file','expires_on'=>$today];
    };
    $key='fee-'.$item;
    policyDenied(fn()=>$requester->changeException($eid,$cid,'attendance','request',$params()));
    policyDenied(fn()=>$outside->exceptions($eid,$cid));
    $requester->changeException($eid,$cid,$key,'request',$params());
    $withoutRight($requesterId,$moderatorRights,'exam_eligibility',fn()=>$moderator->changeException($eid,$cid,$key,'approved',$params()));
    policyDenied(fn()=>$requester->changeException($eid,$cid,$key,'approved',$params()));
    policyDenied(fn()=>$assessor->changeException($eid,$cid,$key,'approved',$params()));
    $moderator->changeException($eid,$cid,$key,'approved',$params());
    policyExpect($assess()['status']==='eligible' && $assess()['checks'][1]['outcome']==='waived','Approved exception');
    policyExpect($readMark()['entry']==='reassess','Waiver requires new decision');
    $assessor->recordEntry($eid,$assessor->previewEntry($eid)['digest']);
    policyExpect($readMark()['entry']==='eligible','Applied decision');
    $moderator->changeException($eid,$cid,$key,'revoke',$params());
    policyExpect($assess()['status']==='blocked','Revoked exception');
    $assessor->recordEntry($eid,$assessor->previewEntry($eid)['digest']);
    $requester->changeException($eid,$cid,$key,'request',$params());
    $moderator->changeException($eid,$cid,$key,'approved',$params());
    $insertFixture("UPDATE exam_entry_exceptions SET expires_on=DATE_SUB(?,INTERVAL 1 DAY) WHERE institution_id=? AND candidate_id=?",'sii',$today,$tenant,$cid);
    policyExpect($assess()['status']==='blocked' && $exception()['items'][0]['state']==='expired','Expired exception');
    $requester->changeException($eid,$cid,$key,'request',$params());
    $oldApproval=$params();
    $insertFixture("UPDATE attendance SET status='absent' WHERE institution_id=? AND student_id=? AND subject_id=?",'iii',$tenant,$student,$subject);
    policyDenied(fn()=>$moderator->changeException($eid,$cid,$key,'approved',$oldApproval));
    policyExpect($exception()['items'][0]['state']==='stale','Evidence change invalidates request');
    $insertFixture("UPDATE attendance SET status='present' WHERE institution_id=? AND student_id=? AND subject_id=?",'iii',$tenant,$student,$subject);
    $moderator->changeException($eid,$cid,$key,'rejected',$params());
    policyExpect($assess()['status']==='blocked','Rejected exception');
    echo "Exception scope, independent approval, revocation and expiry passed\n";
    $insertFixture("UPDATE fee_invoices SET status='cancelled' WHERE institution_id=? AND id=?",'ii',$tenant,$invoice);
    policyExpect($assess()['status']==='review','Cancelled charge');
    $insertFixture("UPDATE fee_invoices SET total_amount=0,status='exempted' WHERE institution_id=? AND id=?",'ii',$tenant,$invoice);
    policyExpect($assess()['checks'][1]['reason']==='APPROVED_EXEMPTION','Exemption distinction');
    $insertFixture("UPDATE student_admissions SET section='D' WHERE institution_id=? AND id=?",'ii',$tenant,$admission);
    policyExpect($assess()['status']==='review','Transfer must require review');
    policyExpect($assessor->entryHealth($eid,false)['sources']['roster']===1,'Changed roster missing from review');
    $insertFixture("UPDATE student_admissions SET section='C' WHERE institution_id=? AND id=?",'ii',$tenant,$admission);
    $oldSession=$insertFixture("INSERT INTO academic_sessions(institution_id,name,session_name,start_date,end_date)
        VALUES (?,'DEV_TEST_old','DEV_TEST_old','2020-01-01','2020-12-31')",'i',$tenant);
    $debt=$insertFixture("INSERT INTO fee_invoices(institution_id,student_id,session_id,title,total_amount,paid_amount,due_date,status,issued_at)
        VALUES (?,?,?,'DEV_TEST_old',100,0,'2020-12-01','unpaid','2020-01-01')",'iii',$tenant,$student,$oldSession);
    $insertFixture("INSERT INTO fee_invoice_items(institution_id,invoice_id,fee_plan_item_id,fee_head_title,amount,paid_amount)
        VALUES (?,?,?,'DEV_TEST_old_charge',100,0)",'iii',$tenant,$debt,$item);
    policyExpect($assess()['status']==='eligible','Prior session fee leakage');
    echo "Roster attendance, charges, reversal and decision revisions passed\n";
    $poolPolicy=$policy;
    $poolPolicy['grace']['limit']='3';
    $poolPolicy['grace_pool']=['version'=>'pool-v1','points'=>'3','max_subjects'=>2];
    $tinyPool=in_array('--tiny-pool',$argv,true);
    if ($tinyPool) $poolPolicy['grace_pool']['max_subjects']=1;
    $poolMark=static fn($gap)=>array_fill_keys(['sessional','board'],(string)((int)$poolPolicy['pass_pct']-$gap));
    $poolDraft=$editor->draft('DEV_TEST_POOL',0,$poolPolicy);
    $poolSub=$editor->submit($poolDraft['id'],$poolDraft['digest'],[$poolMark(2),$poolMark(2)]);
    $simulation=json_decode($poolSub['simulation_json'],true,24,JSON_THROW_ON_ERROR);
    policyExpect(array_column(array_column($simulation,'score'),'status')===['grace','fail'],'Shared grace sample');
    $reviewer->review($poolDraft['id'],$poolSub['review_digest'],'approved','DEV_TEST shared grace');
    $poolRef=fn($pid)=>array_intersect_key($marker->markSheet($pid,false)['members'][0],array_flip(['candidate_id','revision','digest','entry_id']));
    $poolPapers=[];
    foreach (['Z9','A2'] as $subjectCode) {
        $poolSubject=$insertFixture("INSERT INTO subjects(institution_id,technology_id,subject_name,code,class_name,academic_class_id)
            VALUES (?,?,?,?,'DEV_TEST_Year1',?)",'iissi',$tenant,$tech,'DEV_TEST_'.$subjectCode,$subjectCode,$class);
        $editor->planAssignment($poolDraft['id'],['subject_id'=>$poolSubject]+$window);
        $poolExam=['code'=>'DEV_TEST_SHARED','subject_id'=>$poolSubject]+$gate;
        $poolPaper=$registrar->submitPaper($poolExam,$registrar->previewPaper($poolExam)['digest'],[$admission]);
        $pid=$poolPapers[$subjectCode]=$poolPaper['id'];
        $signer->reviewPaper($pid,$poolPaper['digest'],'frozen','DEV_TEST pool');
        $assessor->recordEntry($pid,$assessor->previewEntry($pid)['digest']);
        $marker->writeMarks($pid,'submitted',[$poolRef($pid)+['kind'=>'marks','marks'=>$poolMark($tinyPool?0.001:2)]]);
        $verifier->writeMarks($pid,'verified',[$poolRef($pid)+['reason'=>'DEV_TEST checked']]);
        policyExpect($marker->markSheet($pid,false)['members'][0]['result']['score']['status']==='fail','Grace spent before publication');
    }
    $poolCycle=$registrar->paper($pid,false)['cycle_id'];
    $poolView=fn()=>$publisher->publication($poolCycle);
    $authority=$poolView()['digest'];
    $publisher->activateCycle($poolCycle,0,$authority,'pending','DEV_TEST pool',$today);
    $releaser->activateCycle($poolCycle,1,$authority,'managed','DEV_TEST pool');
    $releasePool=static function($rev,$expected) use($publisher,$releaser,$poolView,$poolCycle) {
        $view=$poolView();
        policyExpect(!$view['issues'] && $view['stats']['passed']===1 &&
            array_column(array_column($view['items'],'score'),'status')===$expected,'Incorrect pool ranking');
        if ($rev) policyExpect(count($view['changes'])===2,'Grace redistribution omitted from amendment');
        $publisher->publish($poolCycle,'pending',$rev,$view['manifest'],'DEV_TEST pool',0);
        $releaser->publish($poolCycle,'published',$rev+1,$view['manifest'],'DEV_TEST pool approved',0);
    };
    $releasePool(0,['fail','grace']);
    $oldPool=$auditor->gazette($poolCycle);
    if ($tinyPool) {
        $poolRows=$oldPool['rows'];
        $note='Grace awarded under 0.005 percentage points.';
        policyExpect(str_contains($poolRows[0]['Rounding'],'below the pass mark') &&
            $poolRows[1]['Rounding']===$note && $poolRows[1]['Grace']==='0.00','Wrong exact-score explanation in gazette');
        $poolCsv=$exporter->gazette($poolCycle,$oldPool['release']['id'],0,1,true)['csv'];
        policyExpect(substr_count($poolCsv,$note)===1 && substr_count($poolCsv,'below the pass mark')===1,'Missing CSV rounding explanations');
    }
    $amender->writeMarks($pid,'amend',[$poolRef($pid)+['kind'=>'marks','marks'=>$poolMark(3),'reason'=>'DEV_TEST change deficit']]);
    $verifier->writeMarks($pid,'verified',[$poolRef($pid)+['reason'=>'DEV_TEST correction']]);
    $releasePool(1,['grace','fail']);
    policyExpect(array_column($auditor->gazette($poolCycle)['rows'],'Status')===['grace','fail'] &&
        array_column($auditor->gazette($poolCycle,$oldPool['release']['id'])['rows'],'Status')===['fail','grace'],'Shared grace history');
    echo "Shared cycle grace allocation and correction replay passed\n";
    require __DIR__.'/fixtures/exam_learning.php';
    require __DIR__.'/fixtures/exam_three_components.php';
    if (in_array('--portal-fixture',$argv,true)) {
        require __DIR__.'/fixtures/exam_portal_accounts.php';
        return;
    }
    require __DIR__.'/fixtures/exam_gazette_pages.php';
    if (in_array('--cycle-load',$argv,true)) require __DIR__.'/fixtures/exam_cycle_load.php';
    $conversionRights=$rights.',exam_results,exam_policy_convert,exam_audit_view';
    $converterId=$addActor($tenant,$conversionRights);
    $converter=new AcademicPolicyService($conn,$tenant,$converterId);
    $otherConverter=new AcademicPolicyService($conn,$tenants[2],$addActor($tenants[2],$conversionRights));
    policyDenied(fn()=>$editor->conversionInventory());
    $target=['session_id'=>$session,'technology_id'=>$tech];
    policyDenied(fn()=>$otherConverter->previewConversion($old,$target));
    $sourceStats=$converter->conversionInventory();
    policyExpect($sourceStats['sessions'][0]['total']===8,'Legacy session totals');
    $sourceHash=static function() use($tenant,$conn) {
        $stmt=$conn->prepare('SELECT * FROM examination_results WHERE institution_id=? ORDER BY id');
        $stmt->bind_param('i',$tenant);
        $stmt->execute();
        return hash('sha256',json_encode($stmt->get_result()->fetch_all(MYSQLI_ASSOC)));
    };
    $beforeConversion=$sourceHash();
    $evidence=$converter->legacyResults($session,1);
    policyExpect($evidence['total']===8 && !isset($evidence['rows'][3]['grade']) && !isset($evidence['rows'][0]['student_id'])
        && in_array('Invalid component data',$evidence['rows'][6]['flags'],true),'Historical projection');
    policyDenied(fn()=>$otherConverter->legacyResults($session,1));
    policyDenied(fn()=>$converter->legacyResults($session,1,'stale'));
    $insertFixture('DELETE FROM admit_card_clearance_rules WHERE institution_id=?','i',$tenant);
    $unresolved=$insertFixture("INSERT INTO admit_card_clearance_rules(institution_id,policy_id,fee_head_label,required_status)
        VALUES (?,?,'DEV_TEST fee','paid')",'ii',$tenant,$old);
    $mapping=$converter->previewConversion($old,$target);
    policyExpect(count($mapping['issues'])===1,'Label-only fee silently mapped');
    policyDenied(fn()=>$converter->convertLegacy($old,$target,$mapping['manifest']));
    $target['fees']=[$unresolved=>$item];
    $prepared=$converter->previewConversion($old,$target);
    policyExpect(!$prepared['issues'],'Prepared definition rejected');
    $insertFixture("UPDATE exam_policies SET board_label='DEV_TEST_BOARD' WHERE institution_id=? AND id=?",'ii',$tenant,$old);
    policyDenied(fn()=>$converter->convertLegacy($old,$target,$prepared['manifest']));
    $prepared=$converter->previewConversion($old,$target);
    try {
        (new AcademicPolicyService($conn,$tenant,$converterId,$failAudit))->convertLegacy($old,$target,$prepared['manifest']);
        throw new RuntimeException('Conversion audit missing');
    } catch (RuntimeException $e) {policyExpect(str_contains($e->getMessage(),'audit record'),'Failed conversion audit');}
    policyExpect(!$converter->previewConversion($old,$target)['existing'],'Failed conversion left a mapping');
    $converted=$converter->convertLegacy($old,$target,$prepared['manifest']);
    policyExpect($converter->convertLegacy($old,$target,$prepared['manifest'])['id']===$converted['id'],'Duplicate conversion');
    $draftView=$converter->version($converted['id']);
    policyExpect($draftView['state']==='draft' && $draftView['origin']['policy']['board_label']==='DEV_TEST_BOARD' &&
        $draftView['origin']['definition']['eligibility']['fees'][0]===['item'=>$item,'mode'=>'paid'],'Conversion mapping lost');
    $pendingConversion=$converter->submit($converted['id'],$draftView['digest'],$examples);
    policyDenied(fn()=>$converter->review($converted['id'],$pendingConversion['review_digest'],'approved','Self'));
    $reviewer->review($converted['id'],$pendingConversion['review_digest'],'approved','DEV_TEST converted');
    policyDenied(fn()=>$converter->previewAssignment($converted['id'],['starts_on'=>$today]+$program));
    policyExpect($beforeConversion===$sourceHash(),'Conversion altered legacy results');
    policyExpect($evidence===$converter->legacyResults($session,1,$evidence['digest']),'Legacy digest changed');
    if (in_array('--restore-drill',$argv,true)) require __DIR__.'/fixtures/exam_restore_drill.php';
    echo "Conversion scope, mapping review, audit rollback, stale input, retry and legacy preservation passed\n";
    if (in_array('--impact-load',$argv,true)) require __DIR__.'/fixtures/exam_impact_load.php';
    $conn->query("UPDATE subjects SET is_archived=1 WHERE institution_id=$tenant AND id=$subject");
    policyDenied(fn()=>$editor->resolveAssignment($paper));
    echo "Assignment isolation, effective dates, conflict and withdrawal checks passed\n";
    $otherReviewer=new AcademicPolicyService($conn,$tenants[2],$addActor($tenants[2],'academic_policy_view,academic_policy_approve'));
    foreach ([[$editor,$reviewer,$other,40,'fail','F'],[$other,$otherReviewer,$editor,33,'pass','D']] as [$writer,$checker,$outside,$minimum,$outcome,$grade]) {
        $boundaryPolicy=$policy;
        $boundaryPolicy['components']=[['key'=>'written','max'=>100,'weight_bps'=>10000]];
        $boundaryPolicy['pass_pct']=$minimum;
        $boundaryPolicy['grades'][1]['from']=$minimum;
        $boundaryPolicy['grace']['limit']=0;
        $boundary=$writer->draft('DEV_TEST_BOUNDARY',0,$boundaryPolicy);
        $sent=$writer->submit($boundary['id'],$boundary['digest'],[['written'=>35]]);
        $checker->review($boundary['id'],$sent['review_digest'],'approved','DEV_TEST threshold');
        $record=$writer->version($boundary['id']);
        $score=json_decode($record['simulation_json'],true,32,JSON_THROW_ON_ERROR)[0]['score'];
        policyExpect($record['state']==='approved' && $score['status']===$outcome && $score['grade']===$grade,'Institution-specific threshold');
        policyDenied(fn()=>$outside->version($boundary['id']));
    }
    echo "Identical policy codes and 35 marks at two institutions produced distinct approved outcomes\n";
    $stmt=$conn->prepare("UPDATE users SET permissions='academic_policy_view' WHERE institution_id=? AND id=?");
    policyDenied(fn()=>$editor->setupCoverage());
    $setupId=$addActor($tenants[3],'all');
    $setup=new AcademicPolicyService($conn,$tenants[3],$setupId);
    $coverage=static fn()=>array_column($setup->setupCoverage()['checks'],null,'label');
    $releaseCheck='Mark verification and independent release';
    $one=$coverage();
    policyExpect(!$one[$releaseCheck]['covered'] && $one[$releaseCheck]['counts']['marker']===1
        && !$one['Cycle activation']['covered'],'Staffing must exclude other institutions');
    $second=$addActor($tenants[3],'all');
    $two=$coverage();
    policyExpect($two['Cycle activation']['covered'] && $two['Release request and approval']['covered']
        && !$two[$releaseCheck]['covered'],'Do not count one person twice');
    $third=$addActor($tenants[3],$markRights);
    policyExpect($coverage()[$releaseCheck]['covered'],'Independent marker, verifier and publisher');
    $insertFixture("UPDATE users SET blocked=1 WHERE id=? AND institution_id=?",'ii',$third,$tenants[3]);
    policyExpect(!$coverage()[$releaseCheck]['covered'],'Blocked staff cannot provide coverage');
    echo "Independent staffing checks for one, two and three active officers passed\n";
    $stmt->bind_param('ii',$tenant,$author);
    $stmt->execute();
    policyDenied(fn()=>$editor->draft($code,3,$policy));
    $stmt=$conn->prepare("UPDATE academic_policy_versions SET simulation_json='[]' WHERE institution_id=? AND id=?");
    $stmt->bind_param('ii',$tenant,$id);
    $stmt->execute();
    try {
        $editor->version($id);
        throw new RuntimeException('Accepted changed evidence');
    } catch (RuntimeException $e) {
        policyExpect(str_contains($e->getMessage(),'evidence mismatch'),'Expected changed evidence detection');
    }
    $stmt=$conn->prepare("UPDATE institutions SET enabled_modules='students' WHERE id=?");
    $stmt->bind_param('i',$tenant);
    $stmt->execute();
    policyDenied(fn()=>$reviewer->history($code));
    echo "Policy version, approval, simulation, audit and isolation checks passed\n";
} finally {
    foreach ($tenants as $tid) {
        $cleanupScope=$conn->prepare('DELETE ut FROM user_technologies ut JOIN users u ON u.id=ut.user_id WHERE u.institution_id=?');
        $cleanupScope->bind_param('i',$tid);
        $cleanupScope->execute();
        $cleanupLearning=$conn->prepare('DELETE a FROM quiz_attempts a JOIN quizzes q ON q.id=a.quiz_id WHERE q.institution_id=?');
        $cleanupLearning->bind_param('i',$tid);
        $cleanupLearning->execute();
        if (in_array('--publication-fixture',$argv,true)) {
            foreach (['student_admission_status_history','student_promotion_history'] as $historyTable) {
                $historyCleanup=$conn->prepare("DELETE FROM $historyTable WHERE institution_id=?");
                $historyCleanup->bind_param('i',$tid);
                $historyCleanup->execute();
                $historyCleanup->close();
            }
        }
        foreach (['exam_schedule_slots','exam_mark_windows','exam_roster_additions','quizzes','assessment_events','grading_schemes','admit_card_clearance_rules','exam_enrollment_reviews','exam_release_reviews','exam_current_publications','exam_publication_items','exam_publications','exam_cycle_authority','exam_entry_exceptions','exam_permits','exam_permit_controls','exam_result_revisions','exam_attempts','academic_decisions','fee_payments','fee_invoice_items','fee_invoices','attendance','timetables','academic_class_sections','exam_paper_roster','exam_candidates','exam_papers','exam_cycles','student_admissions'] as $table) {
            $stmt=$conn->prepare("DELETE FROM $table WHERE institution_id=?".($table==='exam_publications'?' ORDER BY revision DESC':''));
            $stmt->bind_param('i',$tid);
            $stmt->execute();
        }
        $stmt=$conn->prepare('DELETE i FROM fee_plan_items i JOIN fee_plans p ON p.id=i.plan_id WHERE p.institution_id=?');
        $stmt->bind_param('i',$tid);
        $stmt->execute();
        $stmt=$conn->prepare('DELETE FROM fee_plans WHERE institution_id=?');
        $stmt->bind_param('i',$tid);
        $stmt->execute();
        foreach (['exam_impact_jobs','academic_policy_pilots','examination_results','students','exam_policy_components','exam_policies'] as $table) {
            $stmt=$conn->prepare("DELETE FROM $table WHERE institution_id=?");
            $stmt->bind_param('i',$tid);
            $stmt->execute();
        }
        $stmt=$conn->prepare('DELETE FROM subjects WHERE institution_id=?');
        $stmt->bind_param('i',$tid);
        $stmt->execute();
        $stmt=$conn->prepare('DELETE t FROM technologies t JOIN departments d ON d.id=t.dept_id WHERE d.institution_id=?');
        $stmt->bind_param('i',$tid);
        $stmt->execute();
        foreach (['audit_events','academic_policy_assignments','academic_policy_reviews','academic_policy_versions','academic_policies','academic_classes','academic_sessions','departments','users','institutions'] as $table) {
            $field=$table==='institutions'?'id':'institution_id';
            $stmt=$conn->prepare("DELETE FROM $table WHERE $field=?");
            $stmt->bind_param('i',$tid);
            $stmt->execute();
        }
    }
}
