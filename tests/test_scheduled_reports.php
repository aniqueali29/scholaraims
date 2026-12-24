<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('DEV_TEST_REPORT_PORT') !== '33548') exit(2);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('127.0.0.1','root','','DEV_TEST_reports',33548);
if (!str_contains($conn->query('SELECT @@datadir')->fetch_row()[0],'DEV_TEST_reports_348')) exit(3);
require_once __DIR__.'/../includes/ScheduledReportService.php';
function verifyReport(bool $ok,string $what): void {
    if (!$ok) throw new RuntimeException($what);
    echo "OK $what\n";
}
function deniedReport(callable $fn): void {
    try { $fn(); } catch (DomainException|InvalidArgumentException $e) {return;}
    throw new RuntimeException('Expected denied operation');
}
$tz='Asia/Karachi';
$_ENV = ['APP_ENV'=>'test','SMTP_ENABLED'=>'true','SMTP_STAFF_MGMT'=>'true','MAIL_CONFIG_LOCKED'=>'true','MAIL_MODE'=>'log',
    'APP_URL'=>'http://127.0.0.1:18548','MAIL_HOST'=>'127.0.0.1','MAIL_PORT'=>'587','MAIL_FROM'=>'sender@example.test',
    'MAIL_USER'=>'DEV_TEST_mail','MAIL_PASS'=>'DEV_TEST_mail'];
if (($argv[1] ?? '')==='--worker') {
    $_ENV['MAIL_MODE']='queue';
    $conn->query('SET SESSION innodb_lock_wait_timeout=15');
    echo ScheduledReportService::tick($conn);
    exit;
}

// Hold a due schedule until both independent CLI workers have reached the locking read.
function raceReportWorkers(mysqli $conn, int $scheduleId, bool $pause): array {
    $where="institution_id=1 AND user_id=1 AND id=$scheduleId";
    $conn->query("UPDATE staff_report_schedules SET next_utc=UTC_TIMESTAMP() WHERE $where");
    $workers=[];
    $results=[];
    $conn->begin_transaction();
    try {
        $conn->query("SELECT id FROM staff_report_schedules WHERE $where FOR UPDATE")->free();
        for ($i=0;$i<2;$i++) {
            $process=proc_open([PHP_BINARY,__FILE__,'--worker'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if (!is_resource($process)) throw new RuntimeException('Could not start test worker');
            $workers[]=[$process,$pipes];
        }
        $deadline=microtime(true)+10;
        do {
            $waiting=$conn->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST
                WHERE DB=DATABASE() AND ID<>CONNECTION_ID() AND INFO LIKE 'SELECT * FROM staff_report_schedules%FOR UPDATE%'")->fetch_row()[0];
            if ((int)$waiting===2) break;
            usleep(50000);
        } while (microtime(true)<$deadline);
        if ((int)$waiting!==2) throw new RuntimeException('Both workers must contend for the same schedule');
        if ($pause) $conn->query("UPDATE staff_report_schedules SET enabled=0 WHERE $where");
        $conn->commit();
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    } finally {
        foreach ($workers as [$process,$pipes]) {
            $result=stream_get_contents($pipes[1]);
            $error=stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $results[]=proc_close($process)===0 && $error==='' ? $result : 'error';
        }
    }
    sort($results);
    return $results;
}
$_SESSION=['institution_id'=>1,'user_id'=>1,'role'=>'super_admin'];
$service = ScheduledReportService::current($conn,1);
$migrate=require __DIR__.'/../includes/migrations/list/m348_scheduled_reports.php';
verifyReport($migrate($conn) && $migrate($conn),'repeat migration');
$settings=['frequency'=>'weekly','day_number'=>1,'local_time'=>'09:00','timezone'=>$tz];
$now=new DateTimeImmutable('2026-12-28 04:00 UTC');
foreach (['daily'=>'2026-12-29','weekly'=>'2027-01-04','monthly'=>'2027-01-01'] as $freq=>$date) {
    $settings['frequency']=$freq;
    verifyReport(ScheduledReportService::next($settings,$now)===$date.' 04:00:00',$freq.' rollover');
}
$settings['action']='create';
$settings['report_type']='attendance';
deniedReport(fn()=>$service->change($settings,2,$tz));
deniedReport(fn()=>$service->change(['local_time'=>'25:40']+$settings,1,$tz));
deniedReport(fn()=>ScheduledReportService::current($conn,2));
try {
    foreach (ScheduledReportService::TYPES as $type=>$title) {
        $settings['report_type']=$type;
        $settings['notify_email']=$type==='attendance';
        $service->change($settings,1,$tz);
        deniedReport(fn()=>$service->change($settings,1,$tz));
        $row=array_values(array_filter($service->page(1)['schedules'],fn($s)=>$s['report_type']===$type))[0];
        $ids[$type]=$row['id'];
    }
    $change=fn($action,$type)=>$service->change(['id'=>$ids[$type],'action'=>$action],1,$tz);
    $service->change(['action'=>'edit','id'=>$ids['collections'],'report_type'=>'collections','local_time'=>'10:30']+$settings,2,$tz);
    $edited=array_values(array_filter($service->page(1)['schedules'],fn($row)=>$row['id']===$ids['collections']))[0];
    verifyReport((int)$edited['session_id']===1 && $edited['local_time']==='10:30','edit keeps original session');
    $change('pause','collections');
    $due=fn()=>$conn->query("UPDATE staff_report_schedules SET next_utc=UTC_TIMESTAMP()-INTERVAL 1 DAY WHERE institution_id=1 AND user_id=1");
    $due();
    verifyReport(ScheduledReportService::tick($conn)===3 && ScheduledReportService::tick($conn)===0,'paused and duplicate runs');
    $change('resume','collections');
    $change('run','collections');
    $history=$service->page(1)['history'];
    verifyReport(count($history)===4 && count($service->tasks())===4,'Task Center history');
    verifyReport(str_contains($service->tasks()[0]['summary'],'DEV_TEST_2026'),'Task Center identifies the academic session');
    foreach ($history as $run) {
        $r=$service->snapshot((int)$run['id']);
        $total=end($r['rows']);
        $expected=['attendance'=>1,'admissions'=>1,'collections'=>250,'dues'=>750];
        verifyReport(end($total)==$expected[$run['report_type']],$run['report_type'].' scoped total');
        if ($run['report_type']==='attendance') verifyReport($run['email_status']==='simulated','simulated email');
    }
    $_SESSION['user_id']=2;
    $other=ScheduledReportService::current($conn,1);
    deniedReport(fn()=>$other->snapshot((int)$history[0]['id']));
    deniedReport(fn()=>$other->change(['action'=>'delete','id'=>$ids['attendance']],1,$tz));
    deniedReport(fn()=>$other->change($settings,1,$tz));
    verifyReport(!$other->tasks(),'restricted staff');
    $_SESSION['user_id']=1;
    $_ENV['MAIL_MODE']='queue';
    $change('run','attendance');
    $email=$conn->query("SELECT * FROM email_queue WHERE institution_id=1 AND template_key='scheduled_report_ready'")->fetch_assoc();
    verifyReport($email && $email['recipient']==='admin@example.test' && str_contains($email['body_html'],'scheduled-reports?run_id=') &&
        !str_contains($email['body_html'],'DEV_TEST_Student'),'transactional email outbox');
    $fake=new class extends SmtpClient {
        public int $count=0;
        public function __construct() {}
        public function setFrom($email,$name='') {}
        public function setPersistent(bool $persistent):void {}
        public function disconnect(bool $sendQuit=true):void {}
        public function send($to,$subject,$message,$isHtml=true,?string $messageId=null):array {
            $this->count++;
            return ['success'=>true,'status'=>'provider_accepted','response_code'=>'250','provider_message_id'=>'DEV_TEST_report'];
        }
    };
    for ($i=0;$i<2;$i++) MailQueue::processPending($conn,1,1,$email['message_id'],false,$fake);
    verifyReport($fake->count===1,'mock worker sends only once');
    $noticeCount=fn()=>(int)$conn->query("SELECT COUNT(*) FROM email_queue WHERE institution_id=1 AND template_key='scheduled_report_ready'")->fetch_row()[0];
    $beforeNotices=$noticeCount();
    $beforeRuns=count($service->page(1)['history']);
    $workers=raceReportWorkers($conn,(int)$ids['attendance'],false);
    verifyReport($workers===['0','1'] && $noticeCount()===$beforeNotices+1 &&
        count($service->page(1)['history'])===$beforeRuns+1,'two competing workers produce one report and one queued notice');
    $workers=raceReportWorkers($conn,(int)$ids['attendance'],true);
    verifyReport($workers===['0','0'] && $noticeCount()===$beforeNotices+1 &&
        count($service->page(1)['history'])===$beforeRuns+1,'pause before claim prevents generation and notices');
    $change('resume','attendance');
    // Force a failure only after the notification has entered the transactional outbox.
    $conn->query("CREATE TRIGGER DEV_TEST_report_after_queue BEFORE UPDATE ON staff_report_runs FOR EACH ROW
        BEGIN IF NEW.institution_id=1 AND NEW.user_id=1 AND NEW.mail_id IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='DEV_TEST_rollback_notice'; END IF; END");
    try {
        try {
            $change('run','attendance');
            throw new RuntimeException('Expected a failure after queueing');
        } catch (ScheduledReportRunFailed $expectedFailure) {}
        $afterFailure=$service->page(1)['history'];
        verifyReport($noticeCount()===$beforeNotices+1 && count($afterFailure)===$beforeRuns+2 &&
            $afterFailure[0]['state']==='failed' && !$afterFailure[0]['email_status'],
            'late failure rolls back both snapshot and queued notice');
    } finally {
        $conn->query('DROP TRIGGER DEV_TEST_report_after_queue');
    }
    $_ENV['SMTP_ENABLED']='false';
    $change('run','attendance');
    verifyReport($service->page(1)['history'][0]['email_status']==='skipped','disabled channel');
    $scheduledId=(int)$ids['collections'];
    $scheduleWhere="institution_id=1 AND user_id=1 AND id=$scheduledId";
    $conn->query("CREATE TRIGGER DEV_TEST_report_failure BEFORE INSERT ON staff_report_runs FOR EACH ROW
        BEGIN IF NEW.institution_id=1 AND NEW.user_id=1 AND NEW.state='generated' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='DEV_TEST_private_error'; END IF; END");
    try {
        try {
            $change('run','collections');
            throw new RuntimeException('Expected manual run failure');
        } catch (ScheduledReportRunFailed $expectedFailure) {}
        $failed=$service->tasks()[0];
        verifyReport($failed['status']==='failed' && !str_contains($failed['summary'],'DEV_TEST_private_error'),'manual failure in Task Center without internal details');
        deniedReport(fn()=>$service->snapshot((int)$service->page(1)['history'][0]['id']));
        $conn->query("UPDATE staff_report_schedules SET next_utc=UTC_TIMESTAMP() WHERE $scheduleWhere");
        ScheduledReportService::tick($conn);
        $retry=$conn->query("SELECT TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(),next_utc) FROM staff_report_schedules WHERE $scheduleWhere")->fetch_row()[0];
        verifyReport($retry>870 && $retry<=900 && ScheduledReportService::tick($conn)===0,'scheduled failure backs off for 15 minutes');
    } finally {
        $conn->query('DROP TRIGGER DEV_TEST_report_failure');
    }
    $conn->query("UPDATE staff_report_schedules SET next_utc=UTC_TIMESTAMP() WHERE $scheduleWhere");
    verifyReport(ScheduledReportService::tick($conn)===1,'retry succeeds after recovery');
    $savedId=(int)$service->page(1)['history'][0]['id'];
    $change('delete','collections');
    verifyReport($service->snapshot($savedId)['title']==='Fee collections','deletion preserves generated reports');
    deniedReport(fn()=>$change('run','collections'));
    $conn->query("UPDATE users SET permissions='fee_reports,fee_report_export' WHERE institution_id=1 AND id=1");
    for ($i=0;$i<51;$i++) {
        $conn->query("INSERT INTO staff_report_runs(institution_id,user_id,schedule_id,report_type,created_utc,state,details)
            VALUES (1,1,1,'attendance',UTC_TIMESTAMP(),'failed','DEV_TEST_inaccessible')");
    }
    verifyReport($service->page(1)['history'][0]['id']==$savedId && $service->tasks()[0]['title']==='Fee collections','revoked types excluded before history limits');
    $conn->query("UPDATE users SET permissions='' WHERE institution_id=1 AND id=1");
    $due();
    ScheduledReportService::tick($conn);
    deniedReport(fn()=>$service->snapshot((int)$history[0]['id']));
    verifyReport(!$service->tasks() && !array_filter($service->page(1)['schedules'],fn($s)=>$s['enabled']),'revoked permissions');
} finally {
    $conn->query("UPDATE users SET permissions='all' WHERE institution_id=1 AND id=1");
    foreach (['email_queue','email_logs','staff_report_runs','staff_report_schedules'] as $table) {
        $scope=str_starts_with($table,'email_')?"template_key='scheduled_report_ready'":"user_id=1";
        $conn->query("DELETE FROM $table WHERE institution_id=1 AND $scope");
    }
}
