<?php
if (PHP_SAPI!=='cli'||getenv('DEV_TEST_REPORT_PORT')!=='33548') exit(2);
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$conn=new mysqli('127.0.0.1','root','','DEV_TEST_reports',33548);
if (!str_contains($conn->query('SELECT @@datadir')->fetch_row()[0],'DEV_TEST_reports_348')) exit(3);
require __DIR__.'/../../includes/ScheduledReportService.php';
define('CSP_NONCE','DEV_TEST_nonce');
$_SESSION=['user_id'=>1,'institution_id'=>1,'role'=>'super_admin'];
$_ENV=['APP_ENV'=>'test','SMTP_ENABLED'=>'true','SMTP_STAFF_MGMT'=>'true','MAIL_CONFIG_LOCKED'=>'true','MAIL_MODE'=>'log','APP_URL'=>'http://localhost'];
$zone='Asia/Karachi';
$sessionId=1;
$reports=ScheduledReportService::current($conn,1);
$root=__DIR__.'/../../student_management';
$input=json_decode(stream_get_contents(STDIN),true);
switch($argv[1]) {
    case 'cleanup':
        foreach (['staff_report_runs','staff_report_schedules','staff_report_groups','staff_workspace_preferences'] as $table) $conn->query("DELETE FROM $table WHERE institution_id=1 AND user_id=1");
        break;
    case 'action':
        if ($input['action']==='preview') {
            echo json_encode(['success'=>true,'report'=>$reports->preview($input,1,$zone)]);
            break;
        }
        $reports->change($input,1,$zone);
        echo '{"success":true}';
        break;
    case 'preference':
        require_once __DIR__.'/../../includes/StaffWorkspaceService.php';
        echo json_encode(['success'=>(new StaffWorkspaceService($conn,1))->save($input)]);
        break;
    case 'tasks':
        $actor=$_SESSION;
        session_start();
        $_SESSION=$actor;
        register_shutdown_function('session_destroy');
        require_once __DIR__.'/../../includes/StaffActivityService.php';
        require_once __DIR__.'/../../includes/StaffWorkspaceService.php';
        $feed=StaffActivityService::workspaceFeed($conn,['id'=>1,'active_session_id'=>1],new StaffWorkspaceService($conn,1));
        echo json_encode($feed,JSON_THROW_ON_ERROR);
        break;
    case 'xlsx':
        require __DIR__.'/../../includes/StudentFeePositionXlsxExportService.php';
        StudentFeePositionXlsxExportService::downloadScheduledSummary($reports->snapshot($input['id']));
    case 'preview':
        $report=$reports->snapshot($input['id']);
        require $root.'/views/scheduled_report_print.php';
        break;
    case 'page':
        $runId=(int)($input['run_id']??0);
        $historyTab=$runId||isset($input['tab']);
        $page=$reports->page(1);
        require $root.'/views/scheduled_reports.php';
}
