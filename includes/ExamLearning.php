<?php
declare(strict_types=1);
require_once __DIR__.'/ExamEvaluator.php';

/** Category weights are replaced by the exam component weight, never applied twice. */
final class ExamLearning
{
    public static function validate(mixed $mapping,mixed $components): void
    {
        if (!is_array($mapping) || !$mapping || !is_array($components)) throw new InvalidArgumentException('Choose learning components.');
        $keys=array_column($components,'key');
        $seen=[];
        foreach ($mapping as $key=>$category) {
            if (!in_array($key,$keys,true) || !is_array($category) || count($category)!==4 ||
                !is_int($category['id']??null) || $category['id']<1 || !is_int($category['scheme_id']??null) ||
                $category['scheme_id']<1 || !is_string($category['name']??null) || !trim($category['name']) ||
                mb_strlen($category['name'])>100 || !in_array($category['aggregation_method']??null,['Simple Average','Marks-Weighted Average'],true)) {
                throw new InvalidArgumentException('Select a valid grading category for each linked component.');
            }
            if (isset($seen[$category['id']])) throw new InvalidArgumentException('A learning category cannot count twice.');
            $seen[$category['id']]=true;
        }
    }

    public static function mark(array $events,string $method,mixed $maximum): string
    {
        if (!$events || count($events)>100) throw new DomainException('A category needs 1 to 100 completed events per candidate.');
        $weighted=$method==='Marks-Weighted Average';
        if (!$weighted && $method!=='Simple Average') throw new DomainException('Unsupported category calculation.');
        $n='0';
        $d=$weighted?'0':'1';
        $seen=[];
        foreach ($events as $e) {
            if (isset($seen[$e['event']])) throw new DomainException('A learning event has more than one result.');
            $seen[$e['event']]=true;
            $max=ExamEvaluator::units($e['maximum'],'event maximum',9999999900);
            if (!$max) throw new DomainException('Check the assessment maximum.');
            $points=ExamEvaluator::units($e['points'],'assessment score',$max);
            if ($weighted) {
                $n=bcadd($n,(string)$points,0);
                $d=bcadd($d,(string)$max,0);
            } else {
                $n=bcadd(bcmul($n,(string)$max,0),bcmul($d,(string)$points,0),0);
                $d=bcmul($d,(string)$max,0);
            }
        }
        if (!$weighted) $d=bcmul($d,(string)count($events),0);
        $units=ExamEvaluator::units($maximum,'component maximum',9999999900);
        $rounded=bcdiv(bcadd(bcmul($n,(string)$units,0),bcdiv($d,'2',0),0),$d,0);
        return bcdiv($rounded,'10000',4);
    }
}
