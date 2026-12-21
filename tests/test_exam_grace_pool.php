<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/ExamEligibility.php';

$rule=['version'=>'pool-v1','points'=>'1','max_subjects'=>4];
$paper=static fn(string $code,string $n,string $d)=>['code'=>$code,'score'=>['status'=>'grace',
    'exact'=>['grace_units'=>$n,'denominator'=>$d]]];
$expect=static function(bool $test,string $reason): void {
    if (!$test) throw new RuntimeException($reason);
};
$entries=[
    4=>$paper('D','10000','3'), 2=>$paper('B','10000','3'), 3=>$paper('C','20000','6'),
    1=>$paper('A','10000','3'), 5=>['score'=>['status'=>'fail_component']],
    6=>['score'=>['status'=>'absent']], 7=>['score'=>['status'=>'pass']],
];
$decisions=ExamGracePool::allocate($rule,$entries);
$expect($decisions===ExamGracePool::allocate($rule,array_reverse($entries,true)),'Order dependency');
$expect(array_keys(array_filter($decisions,fn($d)=>$d['awarded']))===[1,2,3],'Three recurring thirds should use one point exactly');
$expect($decisions[4]['reason']==='Insufficient cycle budget','Budget overspent');
$ordered=ExamGracePool::allocate(['max_subjects'=>1]+$rule,[
    1=>$paper('A','10000','3'),9=>$paper('Z','9999','3'),2=>$paper('Z','9999','3')]);
$expect($ordered[2]['awarded'] && $ordered[1]['reason']==='Subject limit reached' && !$ordered[9]['awarded'],'Exact ranking and stable mapping tie');
$tiny=ExamGracePool::allocate(['points'=>'0.0001']+$rule,[1=>$paper('A','1','2'),2=>$paper('B','2','3')]);
$expect($tiny[1]['awarded'] && !$tiny[2]['awarded'],'Rounded overspend');
foreach ([['version'=>'pool-v2'],['points'=>'0'],['points'=>'101'],['points'=>'0.00001'],['max_subjects'=>51],
          ['max_subjects'=>0],['max_subjects'=>'1'],['unknown'=>true]] as $invalid) {
    try { ExamGracePool::validate($invalid+$rule); }
    catch (InvalidArgumentException $e) {continue;}
    throw new RuntimeException('Invalid grace pool accepted');
}
try {
    ExamGracePool::allocate($rule,[['score'=>['status'=>'incomplete']]]);
    throw new RuntimeException('Incomplete grace allocation');
} catch (DomainException $e) {}
echo "Shared grace order, exact recurring fractions, caps, tie breaks and validation passed\n";
