<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/ExamAttemptSelection.php';

$rule=['version'=>'attempt-v1','cycles'=>['FINAL','SUPP','RESIT'],'method'=>'best'];
$make=static fn(string $cycle,string $status,int $mark,int $denominator=1,int $grace=0)=>[
    'subject_id'=>1,'student_id'=>2,'paper_id'=>4,'revision_id'=>5,'result_digest'=>'DEV_TEST_digest',
    'cycle'=>$cycle,'type'=>['FINAL'=>'final','SUPP'=>'supplementary','RESIT'=>'resit'][$cycle],
    'attempt'=>['rule'=>$rule,'session'=>3,'version'=>'DEV_TEST_version','admission'=>8,'program'=>9],
    'hold'=>'','score'=>['status'=>$status,'exact'=>['weighted_units'=>(string)$mark,'denominator'=>(string)$denominator,
        'grace_units'=>(string)$grace,'units_per_point'=>10000]]];
$expect=static function(bool $ok): void { if (!$ok) throw new RuntimeException('Unexpected attempt decision'); };
$reject=static function(callable $fn): void {
    try { $fn(); } catch (InvalidArgumentException|DomainException $e) {return;}
    throw new RuntimeException('Unexpected attempt acceptance');
};
$winner=static fn(array $entries)=>ExamAttemptSelection::decide($entries)['official'];
$original=$make('FINAL','pass',700001);
$repeat=$make('RESIT','pass',1400004,2);
$expect($winner([$repeat,$original])==='RESIT');
$expect($winner([$original,$repeat])==='RESIT');
$expect(ExamAttemptSelection::simulate($rule,[$original,$repeat])['official']==='SUPP');
$expect($winner([$make('RESIT','pass',1400002,2),$original])==='FINAL');
$expect($winner([$make('RESIT','fail_component',900000),$original])==='FINAL');
$expect($winner([$make('FINAL','fail',399900),$make('SUPP','grace',380000,1,20000)])==='SUPP');
$expect($winner([$original,['hold'=>'review']+$repeat])===null);
$absent=$make('RESIT','absent',0);
$expect($winner([$original,$absent])==='FINAL');
$latest=[$absent,$original];
foreach ($latest as $idx=>$item) $latest[$idx]['attempt']['rule']['method']='latest';
$expect($winner($latest)==='RESIT');
$expect(ExamAttemptSelection::position($rule,'MID','midterm')===null);
$reject(fn()=>ExamAttemptSelection::position($rule,'FINAL','midterm'));
$reject(fn()=>ExamAttemptSelection::validate(['cycles'=>['A','A']]+$rule));
$reject(fn()=>ExamAttemptSelection::validate(['method'=>'unknown']+$rule));
$reject(fn()=>ExamAttemptSelection::validate(['unexpected'=>1]+$rule));
$reject(fn()=>$winner([$repeat]));
$reject(fn()=>$winner([$original,$original]));
$reject(fn()=>$winner([$original,$latest[0]]));
$reject(fn()=>$winner([$original,['student_id'=>3]+$repeat]));
foreach (['admission','version','session','program'] as $field) {
    $wrong=$repeat;
    $wrong['attempt'][$field]=1234;
    $reject(fn()=>$winner([$original,$wrong]));
}
echo "Exact ranking, ties, holds, absence, component failure, latest and scope isolation passed\n";
