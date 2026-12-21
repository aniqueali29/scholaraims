<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !isset($insertFixture,$tenant,$session,$old,$pilotRights)) exit(1);
$database=$conn->query('SELECT DATABASE()')->fetch_row()[0];
$passwordForTest=(string)getenv('E2E_EXAM_FIXTURE_PASSWORD');
if (!in_array($servername,['localhost','127.0.0.1'],true) || !preg_match('/^DEV_TEST_exam_[a-z0-9]+$/i',$database)
    || strcasecmp($database,(string)getenv('DB_NAME'))!==0 || strlen($passwordForTest)<32) {
    throw new RuntimeException('Use an isolated local exam database and an ephemeral password.');
}
$plan=$insertFixture("INSERT INTO fee_plans(institution_id,name) VALUES (?,'DEV_TEST_fees')",'i',$tenant);
$item=$insertFixture("INSERT INTO fee_plan_items(plan_id,label) VALUES (?,'DEV_TEST_item')",'i',$plan);
$insertFixture('DELETE FROM admit_card_clearance_rules WHERE institution_id=?','i',$tenant);
$insertFixture("INSERT INTO admit_card_clearance_rules(institution_id,policy_id,fee_head_label,required_status)
    VALUES (?,?,'DEV_TEST fee','paid')",'ii',$tenant,$old);
$insertFixture('UPDATE academic_sessions SET is_active=1 WHERE institution_id=? AND id=?','ii',$tenant,$session);
foreach(['maker','reviewer','resultsOnly','policiesOnly'] as $role){
    $name='DEV_TEST_tools_'.$role;
    $perms=match ($role) {
        'resultsOnly'=>'exam_results',
        'policiesOnly'=>'academic_policy_view',
        'maker'=>$pilotRights.',exam_institution_wide,exam_policy_convert,exam_audit_view',
        default=>$pilotRights.',exam_institution_wide',
    };
    $insertFixture("INSERT INTO users(institution_id,name,username,email,password,role,permissions,is_verified)
     VALUES(?,?,?,?,?,'staff',?,1)",'isssss',$tenant,$name,$name,$name.'@example.invalid',password_hash($passwordForTest,PASSWORD_DEFAULT),$perms);
}

$recordDigest=static function() use ($conn,$tenant):string {
    $read=$conn->prepare('SELECT * FROM examination_results WHERE institution_id=? ORDER BY id');
    $read->bind_param('i',$tenant);
    $read->execute();
    return hash('sha256',json_encode($read->get_result()->fetch_all(MYSQLI_ASSOC),JSON_THROW_ON_ERROR));
};
$before=$recordDigest();
echo 'DEV_TEST_TOOLS_READY '.json_encode(compact('tenant','tech','session','subject','old','item'),JSON_THROW_ON_ERROR).PHP_EOL;
if (trim((string)fgets(STDIN))==='verify') {
    policyExpect($before===$recordDigest(),'The optional tools changed recorded results.');
    $check=$conn->prepare("SELECT actor_user_id,action_code FROM audit_events WHERE institution_id=?
        AND action_code IN ('ACADEMIC_POLICY_PILOT_CHANGED','EXAM_POLICY_CONVERTED','EXAM_IMPACT_JOB_CHANGED')
        ORDER BY id");
    $check->bind_param('i',$tenant);
    $check->execute();
    $events=[];
    foreach ($check->get_result() as $event) $events[$event['action_code']][]=(int)$event['actor_user_id'];
    $actors=$events['ACADEMIC_POLICY_PILOT_CHANGED']??[];
    policyExpect(count($actors)===3 && $actors[0]!==$actors[1] && $actors[1]===$actors[2],'Pilot audit actor mismatch.');
    policyExpect(($events['EXAM_POLICY_CONVERTED']??[])===[$actors[0]],'Expected one audited conversion.');
    policyExpect(($events['EXAM_IMPACT_JOB_CHANGED']??[])===array_fill(0,3,$actors[0]),'Expected queue, check and completion audit.');
}
