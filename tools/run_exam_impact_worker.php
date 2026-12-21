<?php
declare(strict_types=1);
require_once __DIR__.'/cli_only.php';

$options=getopt('',['institution:','actor:','batches:']);
$positive=static fn($value)=>filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$tenant=$positive($options['institution'] ?? 0);
$actor=$positive($options['actor'] ?? 0);
$limit=$positive($options['batches'] ?? 5);
if (!$tenant || !$actor || !$limit || $limit>100) {
    fwrite(STDERR,"Usage: php tools/run_exam_impact_worker.php --institution=N --actor=N [--batches=1..100]\n");
    exit(2);
}
require_once __DIR__.'/../connection/db_config.php';
require_once __DIR__.'/../includes/AcademicPolicyService.php';
try {
    $service=new AcademicPolicyService($conn,$tenant,$actor);
    $job=$service->impactJob();
    if (!$job || !in_array($job['state'],['queued','running','checking'],true)) {
        echo "No pending comparison.\n";
        exit;
    }
    $revision=$job['revision'];
    for ($step=0;$step<$limit;$step++) {
        $result=$service->advanceImpact($job['id'],$revision);
        $revision=$result['revision'];
        printf("Comparison %d revision %d: %s (%d processed)\n",$job['id'],$revision,$result['change'],$result['processed']);
        if ($result['change']==='stale') exit(3);
        if ($result['change']==='complete') break;
    }
} catch (Throwable $error) {
    fwrite(STDERR,"Comparison stopped. Check the owner permissions, job revision and database availability before retrying.\n");
    exit(1);
}
