<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/bootstrap.php';
require_once __DIR__.'/../includes/ScheduledReportService.php';
requireLogin($_SERVER['REQUEST_URI'] ?? null,true);
$institution = requireInstitutionApproval($conn);
header('Cache-Control: private, no-store');
$sessionId = (int)($institution['active_session_id'] ?? 0);
$zone = $institution['timezone'] ?? 'Asia/Karachi';
$post = $_SERVER['REQUEST_METHOD']==='POST';
try {
    $reports = ScheduledReportService::current($conn,(int)$institution['id']);
    if ($post) {
        header('Content-Type: application/json');
        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'],$_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) throw new DomainException();
        $limit = new DatabaseRateLimiter($conn);
        if (!$limit->check($institution['id'].':'.$_SESSION['user_id'],'scheduled_reports',20,60)['allowed']) {
            http_response_code(429);
            exit(json_encode(['message'=>'Please wait a minute before trying again.']));
        }
        $action=$_POST['action'] ?? '';
        if (($action==='create' || ($action==='preview' && empty($_POST['id']))) && (int)($_POST['session_id'] ?? 0)!==$sessionId) {
            throw new InvalidArgumentException('The session changed. Refresh the page.');
        }
        if ($action==='preview') {
            exit(json_encode(['success'=>true,'report'=>$reports->preview($_POST,$sessionId,$zone)],JSON_THROW_ON_ERROR));
        }
        $reports->change($_POST,$sessionId,$zone);
        exit('{"success":true}');
    }
    $runId = (int)($_GET['run_id'] ?? 0);
    $page = $reports->page($sessionId,$runId);
    $historyTab = $runId || ($_GET['tab'] ?? '')==='history';
    require __DIR__.'/views/scheduled_reports.php';
} catch (ScheduledReportRunFailed $e) {
    http_response_code(500);
    echo json_encode(['run_failed'=>true,'message'=>'Report generation failed. Check the schedule and try again.']);
} catch (Throwable $e) {
    $validation = $e instanceof InvalidArgumentException;
    http_response_code($validation ? 422 : ($e instanceof DomainException ? 403 : 500));
    if (!$validation && !($e instanceof DomainException)) error_log('Scheduled reports unavailable: '.get_class($e));
    $message = $validation ? $e->getMessage() : 'Scheduled reports are unavailable. Check your access or try again later.';
    echo $post ? json_encode(['message'=>$message]) : '<p role="alert">'.htmlspecialchars($message).'</p>';
}
