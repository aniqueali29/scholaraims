<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('DEV_TEST_REPORT_PORT') !== '33548') exit(2);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('127.0.0.1','root','','DEV_TEST_reports',33548);
if (!str_contains($conn->query('SELECT @@datadir')->fetch_row()[0],'DEV_TEST_reports_348')) exit(3);
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['HTTP_USER_AGENT']='DEV_TEST_Reports';
$_ENV=['APP_ENV'=>'test','APP_KEY'=>bin2hex(random_bytes(32)),'SMTP_ENABLED'=>'false','MAIL_CONFIG_LOCKED'=>'true','MAIL_MODE'=>'log'];
require_once __DIR__.'/../includes/security.php';
require_once __DIR__.'/../includes/AuthSessionService.php';
require_once __DIR__.'/../includes/ScheduledReportService.php';
require_once __DIR__.'/../includes/StaffActivityService.php';
require_once __DIR__.'/../includes/StaffWorkspaceService.php';

session_start();
$security=new SecurityHelper($conn);
$auth=new AuthSessionService($conn);
$original=$conn->query("SELECT email,password,permissions FROM users WHERE institution_id=1 AND id=2 AND name='DEV_TEST_Restricted'")->fetch_assoc();
if (!$original) throw new RuntimeException('Expected DEV_TEST_Restricted');
$update=$conn->prepare('UPDATE users SET password=?,permissions=? WHERE institution_id=1 AND id=2');
try {
    $password=bin2hex(random_bytes(18));
    $update->execute([password_hash($password,PASSWORD_DEFAULT),'attendance_scan_records,scanner_institution_wide,staff_library']);
    $_SESSION['captcha_answer']=7;
    $login=(new AuthService($conn))->attemptLogin($original['email'],$password,'7',$security);
    if (!$login['success'] || $login['require_2fa'] || $login['force_2fa_setup'] ||
        !$auth->establish($login,$security)['success'] || !$auth->enforceCurrent()) {
        throw new RuntimeException('Staff login failed');
    }
    $service=ScheduledReportService::current($conn,1);
    $service->change(['action'=>'create','report_type'=>'attendance','frequency'=>'daily','local_time'=>'09:00'],1,'Asia/Karachi');
    $schedule=$service->page(1)['schedules'][0];
    $service->change(['action'=>'run','id'=>$schedule['id']],1,'Asia/Karachi');
    $conn->query("INSERT INTO staff_transfer_tasks (institution_id,user_id,direction,label,state,created_utc,updated_utc)
        VALUES (1,2,'import','DEV_TEST_Import','completed',UTC_TIMESTAMP(),UTC_TIMESTAMP()-INTERVAL 1 HOUR)");
    $feed=StaffActivityService::feed($conn,['id'=>1,'active_session_id'=>1]);
    $workspace=new StaffWorkspaceService($conn,1);
    $getFeed=fn()=>StaffActivityService::workspaceFeed($conn,['id'=>1,'active_session_id'=>1],$workspace);
    if ($getFeed()['alerts']) throw new RuntimeException('Unexpected notification before opt-in');
    $workspace->save(['key'=>'alertTopics','value'=>['library','generated'],'version'=>0]);
    $alerts=$getFeed()['alerts'];
    if (count($alerts)!==2 || $alerts[0]['title']!=='Library loan due today' ||
        $alerts[1]['module']!==$service->tasks()[0]['module']) throw new RuntimeException('Staff notification scope');
    $workspace->save(['key'=>'read','value'=>array_column($alerts,'key'),'version'=>0]);
    $workspace->save(['key'=>'alertTopics','value'=>[],'version'=>1]);
    if ($getFeed()['alerts']) throw new RuntimeException('Muted alerts leaked');
    echo "Notification subscriptions, personal loan scope and read state passed\n";
    $tasks=$workspace->taskCenter($feed['tasks']);
    $exports=array_values(array_filter($tasks,fn($t)=>($t['direction']??'')==='export'));
    if (count($exports)!==1 || !str_contains(end($tasks)['title'],'DEV_TEST_Import')) throw new RuntimeException('Task feed incomplete');
    parse_str(parse_url($exports[0]['module'],PHP_URL_QUERY),$query);
    $run=(int)$query['run_id'];
    if (!$service->snapshot($run)['rows']) throw new RuntimeException('Empty snapshot');
    $conn->query('UPDATE staff_report_runs SET created_utc=UTC_TIMESTAMP()-INTERVAL 91 DAY WHERE institution_id=1 AND user_id=2');
    try {
        $service->snapshot($run);
        throw new RuntimeException('Expired report accessible');
    } catch (DomainException $expected) {}
    if (count($workspace->taskCenter([]))!==1) throw new RuntimeException('Expired task in feed');
    echo "Staff sign-in, session enforcement, mixed Task Center feed, deep link and expiry passed\n";
} finally {
    $update->execute([$original['password'],$original['permissions']]);
    foreach (['staff_workspace_preferences','staff_transfer_tasks','staff_report_runs','staff_report_schedules'] as $table)
        $conn->query("DELETE FROM $table WHERE institution_id=1 AND user_id=2");
    if (!empty($_SESSION['auth_session_key'])) $auth->endCurrent();
    if (session_status()===PHP_SESSION_ACTIVE) session_destroy();
}
