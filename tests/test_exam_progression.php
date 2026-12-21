<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/ExamProgression.php';

$base=['progression'=>['version'=>'progression-v1','subjects'=>[11,12],'max_failures'=>0],
    'attempt'=>['rule'=>['version'=>'attempt-v1','method'=>'latest','cycles'=>['F','R']],'program'=>1,'session'=>4,'admission'=>6],
    'student_id'=>8,'hold'=>'','cycle'=>'F','type'=>'final','score'=>['status'=>'pass'],
    'revision_id'=>8,'paper_id'=>5,'result_digest'=>'DEV_TEST'];
$math=['subject_id'=>11]+$base;
$english=['subject_id'=>12]+$base;
$check=static function(string $expected,array $results) use($math): void {
    $advice=ExamProgression::recommend($results[0],$results);
    if ($advice['recommendation']!==$expected || count($advice['details'])!==2) throw new RuntimeException(json_encode($advice));
};
$check('Recommend promotion',[$math,$english]);
$check('Review required',[$math]);
$check('Review required',[$math,['student_id'=>9]+$english]);
$check('Review required',[$math,['hold'=>'DEV_TEST']+$english]);
$check('Review required',[$math,['score'=>['status'=>'absent']]+$english]);
$fail=['score'=>['status'=>'fail_component']]+$english;
$check('Do not promote',[$math,$fail]);
$check('Recommend promotion',[$math,$fail,['cycle'=>'R','type'=>'resit','score'=>['status'=>'grace']]+$english]);
$math['progression']['max_failures']=1;
$check('Review required',[$math,$fail]);
$fail['progression']['max_failures']=1;
$check('Recommend promotion',[$math,$fail]);
foreach ([['subjects'=>[4,4]],['max_failures'=>2],['subjects'=>[]],['version'=>'unknown'],['subjects'=>['2']]] as $invalid) {
    try { ExamProgression::validate($invalid+$base['progression']); }
    catch (InvalidArgumentException $e) { continue; }
    throw new RuntimeException('Invalid progression rule accepted');
}
echo "Promotion coverage, holds, thresholds, absence, grace, conflicting policies and validation passed\n";
