<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !isset($poolRef,$tenant,$student,$session)) exit(1);
$database=$conn->query('SELECT DATABASE()')->fetch_row()[0];
if (!in_array($servername,['localhost','127.0.0.1'],true) ||
    !preg_match('/^DEV_TEST_exam_[a-z0-9]+$/i',$database) || strcasecmp($database,(string)getenv('DB_NAME'))!==0) {
    throw new RuntimeException('A local exam fixture database is required.');
}
$passwordForTest=(string)getenv('E2E_EXAM_FIXTURE_PASSWORD');
if (strlen($passwordForTest)<32) throw new RuntimeException('An ephemeral test password is required.');
$hash=password_hash($passwordForTest,PASSWORD_DEFAULT);
$staffRights='academic_policy_view,academic_policy_assign,exam_results,exam_cycle_manage,exam_audit_view';
if (in_array('--workspace-check',$argv,true)) {
    $staffRights.=',exam_institution_wide,dashboard_examinations,exam_students,exam_students_manage,admit_card_builder';
    $staffRights.=',academic_policy_edit,academic_policy_activate,exam_roster_review,exam_eligibility,exam_marks_enter,exam_marks_verify,exam_publish,promotion_management';
    $limited = implode(',',array_diff(explode(',',$staffRights),['exam_institution_wide']));
    $insertFixture("INSERT INTO users(institution_id,name,username,email,password,role,permissions,is_verified)
        VALUES (?,'DEV_TEST_limited','DEV_TEST_limited','DEV_TEST_limited@example.invalid',?,'staff',?,1)",
        'iss',$tenant,$hash,$limited);
}
$officerRole=in_array('--workspace-check',$argv,true) ? 'staff' : 'admin';
foreach ([$officerRole,'student'] as $testRole) {
    $login='DEV_TEST_A03_'.$testRole;
    $testEmail=$login.'@example.invalid';
    $permissions=$testRole===$officerRole ? $staffRights : '';
    $insertFixture("INSERT INTO users(institution_id,name,username,email,password,role,permissions,is_verified)
        VALUES(?,?,?,?,?,?,?,1)",'issssss',$tenant,$login,$login,$testEmail,$hash,$testRole,$permissions);
    if ($testRole==='student') {
        $insertFixture('UPDATE students SET username=?,email=? WHERE institution_id=? AND id=?','ssii',$login,$testEmail,$tenant,$student);
    }
}
$insertFixture('UPDATE academic_sessions SET is_active=1 WHERE institution_id=? AND id=?','ii',$tenant,$session);
echo "DEV_TEST_A03_READY\n";
// The parent closes its pipe when both browsers finish. Always run the suite teardown.
fgets(STDIN);
