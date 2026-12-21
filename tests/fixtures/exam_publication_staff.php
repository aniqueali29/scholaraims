<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !isset($tenant,$insertFixture,$subject)) exit(1);
policyExpect(strcasecmp($conn->query('SELECT DATABASE()')->fetch_row()[0],getenv('DB_NAME'))===0,'Wrong fixture schema');
$today=date('Y-m-d');
$insertFixture('UPDATE academic_sessions SET is_active=1,start_date=?,end_date=? WHERE institution_id=? AND id=?',
    'ssii',date('Y-m-d',strtotime('-30 days')),date('Y-m-d',strtotime('+30 days')),$tenant,$session);
$base='exam_institution_wide,academic_policy_view,academic_policy_assign,exam_results,dashboard_examinations,exam_roster_review,';
$nextSession=$insertFixture("INSERT INTO academic_sessions(institution_id,name,session_name,start_date,end_date,is_active)
    VALUES (?,'DEV_TEST_next','DEV_TEST_next',?,?,0)",'iss',$tenant,date('Y-m-d',strtotime('+31 days')),date('Y-m-d',strtotime('+395 days')));
$insertFixture("INSERT INTO academic_classes(institution_id,class_name,academic_year_no,sequence_no,is_active)
    VALUES (?,'DEV_TEST_Year2',2,2,1)",'i',$tenant);
$insertFixture("INSERT INTO academic_class_sections(institution_id,class_name,section,is_active)
    VALUES (?,'DEV_TEST_Year2','A',1)",'i',$tenant);
$insertFixture("INSERT INTO academic_class_sections(institution_id,class_name,section,is_active)
    VALUES (?,'DEV_TEST_Year1','A',1)",'i',$tenant);
$roles=[
    'sessionAdmin'=>'',
    'author'=>'academic_policy_edit,academic_policy_approve,exam_cycle_manage,exam_eligibility,exam_permit_issue',
    'reviewer'=>'academic_policy_approve,exam_permit_issue,academic_policy_activate',
    'marker'=>'exam_marks_enter,exam_marks_verify',
    'amender'=>'exam_marks_enter,exam_marks_verify,exam_amend',
    'registrar'=>'exam_audit_view,promotion_management,exam_enrollment_approve',
    'verifier'=>'exam_marks_verify',
    'publisher'=>'exam_publish,academic_policy_activate,exam_audit_view,exam_export',
    'approver'=>'exam_publish,academic_policy_activate,exam_audit_view,promotion_management,exam_enrollment_approve'
];
$prefix='DEV_TEST_flow_'.$tenant.'_';
$hash=password_hash(getenv('E2E_EXAM_FIXTURE_PASSWORD'),PASSWORD_DEFAULT);
foreach ($roles as $role=>$rights) {
    $name=$prefix.$role;
    $accountRole=$role==='sessionAdmin' ? 'admin' : 'staff';
    $officer=$insertFixture("INSERT INTO users(institution_id,name,username,email,password,role,permissions,is_verified)
        VALUES (?,?,?,?,?,?,?,1)",'issssss',$tenant,$name,$name,$name.'@example.invalid',$hash,$accountRole,$base.$rights);
    if (in_array($role,['registrar','approver'],true)) {
        $insertFixture('INSERT INTO user_technologies(user_id,technology_id) VALUES (?,?)','ii',$officer,$tech);
    }
}
$students=[];
foreach (['101','102','103'] as $roll) {
    $name=$prefix.$roll;
    $sid=$insertFixture("INSERT INTO students(institution_id,session_id,roll_no,name,class_name,section,technology_id)
        VALUES (?,?,?,?,'DEV_TEST_Year1','A',?)",'iissi',$tenant,$session,$name,$name,$tech);
    $students[]=$sid;
    $insertFixture("INSERT INTO student_admissions(institution_id,student_id,roll_number,academic_session_id,department_id,
        technology_id,academic_class_id,class_name,section,admission_date,legacy_import_key)
        VALUES (?,?,?,?,?,?,?,'DEV_TEST_Year1','A',?,?)",'iisiiiiss',$tenant,$sid,$name,$session,$department,$tech,$class,$today,$name);
}
echo 'DEV_TEST_READY '.json_encode(compact('tenant','session','tech','subject','prefix','today','students','nextSession'),JSON_THROW_ON_ERROR)."\n";
flush();
while (($command=fgets(STDIN))!==false) {
    if (trim($command)==='audit') {
        $stmt=$conn->prepare("SELECT e.action_code,e.target_type,e.target_id,e.metadata_json,u.username
            FROM audit_events e JOIN users u ON u.id=e.actor_user_id AND u.institution_id=e.institution_id
            WHERE e.institution_id=? AND e.action_code IN ('EXAM_MARKS_CHANGED','EXAM_RELEASE_CHANGED','EXAM_ENROLLMENT_REVIEW') ORDER BY e.id");
        $stmt->bind_param('i',$tenant);
        $stmt->execute();
        $events=[];
        foreach ($stmt->get_result() as $e) {
            $meta=json_decode($e['metadata_json'],true,512,JSON_THROW_ON_ERROR);
            $events[]=[$e['action_code'],$e['target_type'],(int)$e['target_id'],substr($e['username'],strlen($prefix)),$meta['change']];
        }
        echo json_encode($events,JSON_THROW_ON_ERROR)."\n";
        flush();
        continue;
    }
    if (trim($command)!=='transcripts') throw new RuntimeException('Unknown fixture command');
    $scores=[];
    foreach ($students as $sid) {
        $rows=ExamPublicationReader::transcript($conn,$tenant,$sid);
        policyExpect(!ExamPublicationReader::transcript($conn,$tenants[2],$sid),'Transcript leaked across institutions');
        $scores[]=array_column($rows,'score');
    }
    echo json_encode($scores,JSON_THROW_ON_ERROR)."\n";
    flush();
}
