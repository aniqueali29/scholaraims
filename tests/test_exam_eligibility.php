<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/ExamEligibility.php';
function entryAssert(bool $condition,string $why): void {
    if (!$condition) throw new RuntimeException($why);
}
$rules=['version'=>'entry-v1','attendance_bps'=>7500,'fees'=>[]];
$expected=$marks=[];
foreach (['present','present','present','present','present','present','present','late','late','absent','absent','absent','excused','leave'] as $i=>$status) {
    $key=['date'=>sprintf('2026-02-%02d',1+intdiv($i,2)),'lecture_start'=>$i%2?'12:00':'10:00'];
    $expected[]=$key+['state'=>'held'];
    $marks[]=$key+['status'=>$status,'approved'=>true];
}
$expected[]=['date'=>'2026-02-16','lecture_start'=>'10:00','state'=>'cancelled'];
$marks[11]['late_requested_at']='2026-02-06 12:05:00';
$result=ExamEligibility::decide($rules,$expected,$marks,[]);
$a=$result['attendance'];
entryAssert($result['status']==='eligible' && $a['attended']===9 && $a['denominator']===12
    && $a['pending_late']===1 && $a['absent']===3 && $a['cancelled']===1 && $a['excused']===1 && $a['leave']===1,'A06 lecture counts');
$strict=['attendance_bps'=>7501]+$rules;
entryAssert(ExamEligibility::decide($strict,$expected,$marks,[])['status']==='blocked','Threshold must be exact');
foreach ([[null,$marks],[[],[]],[$expected,array_slice($marks,1)],[$expected,[...$marks,$marks[0]]],
    [$expected,[...$marks,['date'=>'2026-02-01','lecture_start'=>'','status'=>'present']]],
    [$expected,[12=>['approved'=>false]+$marks[12]]+$marks]] as [$slots,$data]) {
    entryAssert(ExamEligibility::decide($rules,$slots,$data,[])['status']==='review','A07 unknown evidence');
}
foreach (ExamEligibility::FEE_MODES as $mode) {
    $policy=['fees'=>[['item'=>8,'mode'=>$mode]]]+$rules;
    $cases=ExamEligibility::examples($policy);
    entryAssert(array_column($cases,'status')===['eligible','review','eligible','blocked','review'],'Expected examples');
    foreach (['exempt'=>'eligible','cancelled'=>'review','missing'=>'review','unknown'=>'review'] as $state=>$status) {
        entryAssert(ExamEligibility::decide($policy,$expected,$marks,[8=>['state'=>$state]])['status']===$status,'Fee state '.$state);
    }
    $r=ExamEligibility::decide($policy,null,[],[8=>['state'=>'assessed',$mode=>false]]);
    entryAssert($r['status']==='blocked' && count($r['checks'])===2,'Block wins while keeping review reason');
}
foreach ([['waivable'=>['attendance','attendance']],['waivable'=>['fee-999']],['waivable'=>['roster']],
    ['waivable'=>null],['waivable'=>[]],['unknown'=>true],['attendance_bps'=>10001],['attendance_bps'=>75.5],['fees'=>[['item'=>1,'mode'=>'custom']]],
    ['fees'=>array_fill(0,2,['item'=>1,'mode'=>'paid'])],['version'=>'unsupported']] as $case) {
    try { ExamEligibility::validate($case+$rules); throw new RuntimeException('Unexpected rule accepted'); }
    catch (InvalidArgumentException $e) {}
}
echo "Lecture evidence, exact thresholds, fee requirements and validation passed\n";

$group=static fn(array $children,string $group='all',bool $not=false)=>compact('children','group','not');
$low=['fact'=>'attendance_bps','op'=>'lt','value'=>7501,'not'=>false];
$late=['fact'=>'late','op'=>'gte','value'=>2,'not'=>false];
$owed=['fact'=>'paid','op'=>'eq','value'=>true,'not'=>true,'item'=>8];
$advanced=static fn(array $when)=>['version'=>'entry-v2','attendance_bps'=>7500,
    'fees'=>[['item'=>8,'mode'=>'not_overdue']],'conditions'=>[['label'=>'Extra clearance','when'=>$when]]];
$pending=[8=>['state'=>'assessed','not_overdue'=>true]];
$evaluate=static fn($when,$facts)=>ExamEligibility::decide($advanced($when),$expected,$marks,$facts);
$false=['value'=>7500]+$low;
foreach ([
    [$group([$low,$group([$late,$owed],'any')]),'blocked'],
    [$group([$low,$owed]),'review'],
    [$group([$owed,$false]),'eligible'],
    [$group([$owed,$low],'any'),'blocked'],
    [$group([$owed,$low],'all',true),'review'],
    [$group([$owed,$false],'any',true),'review'],
    [$group([$owed,$low],'any',true),'eligible'],
    [$group([['op'=>'eq']+$false]),'blocked'],
] as [$tree,$status]) {
    entryAssert($evaluate($tree,$pending)['status']===$status,'Nested condition mismatch for '.json_encode($tree));
}
entryAssert($evaluate($group([$owed]),[8=>['state'=>'exempt']])['status']==='eligible','Exempt fee handling');
entryAssert($evaluate($group([$owed]),[8=>['state'=>'assessed','not_overdue'=>true,'paid'=>false]])['status']==='blocked','Conditional fee');
$deep=$low;
for ($i=0;$i<5;$i++) $deep=$group([$deep]);
foreach ([$deep,$group([]),$group([$low],'eval'),$group([['fact'=>'unknown']+$low]),
    $group([['op'=>'php']+$low]),$group([['value'=>'75']+$low]),$group([['item'=>9]+$owed]),
    $group([['not'=>1]+$low]),$group([['script'=>'noop']+$low]),$group(array_fill(0,100,$low))] as $invalid) {
    try { ExamEligibility::validate($advanced($invalid)); throw new RuntimeException('Malformed condition accepted'); }
    catch (InvalidArgumentException $error) {}
}
echo "Nested all, any, inversion, exact percentages, unknown evidence and expression limits passed\n";
