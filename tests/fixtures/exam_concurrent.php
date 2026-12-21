<?php
declare(strict_types=1);

// Run with --concurrency against a disposable local exam fixture only.
if (PHP_SAPI!=='cli') exit(1);
if (realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__) {
    require_once __DIR__.'/../../connection/db_config.php';
    require_once __DIR__.'/../../includes/AcademicPolicyService.php';
    [$db,$tenant,$actor,$action,$args]=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
    if (!in_array($servername,['localhost','127.0.0.1'],true) || !preg_match('/^dev_test_exam_[a-z0-9]+$/iD',$db)
        || $conn->query('SELECT DATABASE()')->fetch_row()[0]!==$db) exit(2);
    $check=$conn->prepare('SELECT i.institution_name,u.name FROM institutions i JOIN users u ON u.institution_id=i.id
        WHERE i.id=? AND u.id=?');
    $check->bind_param('ii',$tenant,$actor);
    $check->execute();
    [$name,$user]=$check->get_result()->fetch_row();
    if (!str_starts_with($name,'DEV_TEST_policy_') || !str_starts_with($user,'DEV_TEST_')) exit(3);
    $service=new AcademicPolicyService($conn,$tenant,$actor);
    echo "READY\n";
    fflush(STDOUT);
    if (trim(fgets(STDIN))!=='GO') exit(4);
    try {
        match ($action) {
            'schedule'=>$service->changeSchedule($args[0],$args[1],$args[2],$args[3]),
            'impact'=>$service->advanceImpact($args[0],$args[1]),
            'draft'=>$service->writeMarks($args[0],'draft',[$args[1]]),
            'activate'=>$service->activateCycle($args[0],1,$args[1],'managed','DEV_TEST simultaneous approval'),
            'publish'=>$service->publish($args[0],'published',1,$args[1],'DEV_TEST simultaneous release',0),
        };
        echo "committed\n";
    } catch (DomainException $error) {
        echo $error->getMessage()."\n";
    }
    exit;
}

$race=static function(string $action,array $actors,array $args,string $conflict) use($conn,$tenant,$servername):void {
    $db=$conn->query('SELECT DATABASE()')->fetch_row()[0];
    policyExpect(in_array($servername,['localhost','127.0.0.1'],true) && preg_match('/^dev_test_exam_[a-z0-9]+$/iD',$db),'Concurrent fixture scope');
    $children=[];
    $outcomes=[];
    try {
        foreach ($actors as $i=>$actor) {
            $process=proc_open([PHP_BINARY,__FILE__],[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
            policyExpect(is_resource($process),'Could not start worker');
            $children[]=[$process,$pipes];
            fwrite($pipes[0],json_encode([$db,$tenant,$actor,$action,$args[$i]],JSON_THROW_ON_ERROR)."\n");
            fflush($pipes[0]);
            policyExpect(trim((string)fgets($pipes[1]))==='READY','Worker initialization failed');
        }
        $conn->begin_transaction();
        try {
            $lock=$conn->prepare('SELECT id FROM institutions WHERE id=? FOR UPDATE');
            $lock->bind_param('i',$tenant);
            $lock->execute();
            $lock->get_result()->free();
            foreach ($children as [, $pipes]) {
                fwrite($pipes[0],"GO\n");
                fflush($pipes[0]);
            }
            usleep(150000);
        } finally { $conn->rollback(); }
        foreach ($children as [, $pipes]) $outcomes[]=trim((string)fgets($pipes[1]));
    } finally {
        foreach ($children as [$process,$pipes]) {
            fclose($pipes[0]);
            fclose($pipes[1]);
            proc_close($process);
        }
    }
    sort($outcomes);
    $expected=['committed',$conflict];
    sort($expected);
    policyExpect($outcomes===$expected,'Concurrent '.$action.' outcomes '.json_encode($outcomes));
    echo "Concurrent $action committed once and refused the stale writer\n";
};
