<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/ExamGpa.php';

$check=static function(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);};
$subjects=[84,92];
$rule=['version'=>'gpa-v1','minimum'=>'2','credits'=>[1,3],'bands'=>[
    ['label'=>'F','points'=>'0'],['label'=>'D','points'=>'1.995'],['label'=>'C','points'=>'2'],['label'=>'A','points'=>'4']
]];
$first=['subject_id'=>84,'grade'=>'F','reason'=>'fail_component'];
$second=['subject_id'=>92,'grade'=>'A','reason'=>'pass'];
$calc=static fn($a,$b)=>ExamGpa::calculate($rule,$subjects,[$a,$b]);
$g=$calc($first,$second);
$check($g['value']==='3.00' && $g['credits']===4 && $g['met'],'Failing credits must count');
$low=['reason'=>'grace','grade'=>'D'];
$g=$calc($low+$first,$low+$second);
$check($g['value']==='2.00' && !$g['met'],'Compare minimum before rounding');
$check($calc(['reason'=>'pass','grade'=>'C']+$first,['grade'=>'C']+$second)['met'],'Minimum boundary');
$check($calc($second,$second)===null && ExamGpa::calculate($rule,$subjects,[$first])===null,'Missing subject or duplicate credits');
$check($calc($first,['reason'=>'absent']+$second)===null && $calc($first,['reason'=>'Result on hold']+$second)===null,'Held or absent score');
$check($calc($first,['grade'=>'UNKNOWN']+$second)===null,'Unknown grade');
foreach ([['minimum'=>'4.001'],['credits'=>[0,1]],['credits'=>[2]],['credits'=>[2,1.5]],['bands'=>[]],
          ['bands'=>[['label'=>'F','points'=>1],['label'=>'A','points'=>4]]],
          ['bands'=>[['label'=>'F','points'=>0],['label'=>'C','points'=>4],['label'=>'A','points'=>2]]]] as $invalid) {
    try {ExamGpa::validate($invalid+$rule,$subjects);}
    catch (InvalidArgumentException $e) {continue;}
    throw new RuntimeException('Invalid scale accepted');
}
echo "Weighted GPA, failure credits, minimum precision, grade scale and incomplete results passed\n";
