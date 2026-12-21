<?php
declare(strict_types=1);
// CPU-only calibration. No database, HTTP, release or roster timings are implied.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/ExamPolicyReadinessService.php';
require_once __DIR__.'/../includes/ExamPolicyService.php';
$policy=ExamPolicyReadinessService::scoringDraft(ExamPolicyService::getPresets()['sessional_board_20_80']);
$policy['grace']['limit']=0;
$policy['components']=[];
foreach (['a','b','c','d','e'] as $key) $policy['components'][]=['key'=>$key,'max'=>100,'weight_bps'=>2000];
foreach ([2000,10000] as $count) {
    $start=hrtime(true);
    $batches=[];
    $t=$start;
    for ($i=0;$i<$count*10;$i++) {
        $raw=$i%101;
        $points=['a'=>$raw,'b'=>100-$raw,'c'=>$raw,'d'=>$raw,'e'=>$raw];
        $out=ExamEvaluator::evaluateScore($policy,$points);
        $sum=100+3*$raw;
        if ($out['status']!==($sum>=200?'pass':'fail') || $out['final_percentage']!==number_format($sum/5,2,'.','')) {
            throw new RuntimeException("Scoring mismatch at $i");
        }
        if (($i+1)%100===0) {
            $now=hrtime(true);
            $batches[]=($now-$t)/1e6;
            $t=$now;
        }
    }
    $cold=array_shift($batches);
    sort($batches);
    printf("%d attempts, %.3fs, first 100 %.2fms, warm 100 p95 %.2fms, peak %.1f MiB\n",
        $count*10,($t-$start)/1e9,$cold,$batches[(int)ceil(count($batches)*0.95)-1],memory_get_peak_usage(true)/1048576);
}
