<?php
declare(strict_types=1);

require_once __DIR__.'/ExamEvaluator.php';

/** Allocate one candidate's cycle budget from all verified papers in one deterministic pass. */
final class ExamGracePool
{
    public static function validate(mixed $rule): void
    {
        if (!is_array($rule) || count($rule)!==3 || ($rule['version'] ?? null)!=='pool-v1'
            || !is_int($rule['max_subjects'] ?? null) || $rule['max_subjects']<1 || $rule['max_subjects']>50
            || !isset($rule['points']) || ExamEvaluator::units($rule['points'],'cycle grace budget')===0) {
            throw new InvalidArgumentException('Set a cycle budget above zero through 100 points and a limit of 1–50 subjects.');
        }
    }

    private static function reduce(string $n,string $d): array
    {
        $a=$n;
        $b=$d;
        while ($b!=='0') [$a,$b]=[$b,bcmod($a,$b,0)];
        return [bcdiv($n,$a,0),bcdiv($d,$a,0)];
    }

    public static function simulate(array $policy,array $cases): array
    {
        $papers=[];
        foreach ($cases as $i=>$case) $papers[$i]=['code'=>sprintf('P%02d',$i+1),'score'=>$case['score']];
        $decisions=self::allocate($policy['grace_pool'],$papers);
        $individual=ExamEligibility::scoring($policy);
        $individual['grace']['limit']=0;
        foreach ($cases as $i=>$case) {
            $cases[$i]['pool']=$decisions[$i]+['code'=>$papers[$i]['code']];
            if ($case['score']['status']==='grace' && !$decisions[$i]['awarded']) {
                $cases[$i]['score']=ExamEvaluator::evaluateScore($individual,$case['marks']);
            }
        }
        return $cases;
    }

    /** Inputs are keyed by stable subject mapping IDs. Each score is calculated with its own paper limit. */
    public static function allocate(array $rule,array $papers): array
    {
        self::validate($rule);
        $remaining=(string)ExamEvaluator::units($rule['points'],'cycle grace budget');
        $denominator='1';
        $eligible=[];
        $decisions=[];
        foreach ($papers as $id=>$paper) {
            $score=$paper['score'];
            if ($score['status']==='incomplete') throw new DomainException('Complete the entire cycle before sharing grace.');
            $decisions[$id]=['reason'=>match($score['status']) {
                'absent'=>'Absent',
                'fail_component'=>'Below component minimum',
                'pass'=>'Passed without grace',
                'fail'=>'Outside paper limit',
                'grace'=>'Eligible',
                default=>throw new DomainException('Unknown result state for shared grace.'),
            },'awarded'=>false];
            if ($score['status']!=='grace') continue;
            $exact=$score['exact'];
            [$n,$d]=self::reduce($exact['grace_units'],$exact['denominator']);
            $eligible[]=['id'=>$id,'code'=>strtoupper(trim($paper['code'])),'n'=>$n,'d'=>$d];
        }
        usort($eligible,static function($a,$b) {
            return bccomp(bcmul($a['n'],$b['d'],0),bcmul($b['n'],$a['d'],0),0)
                ?: strcmp($a['code'],$b['code']) ?: ($a['id']<=>$b['id']);
        });
        $awarded=0;
        foreach ($eligible as $rank=>$row) {
            $next=bcsub(bcmul($remaining,$row['d'],0),bcmul($row['n'],$denominator,0),0);
            $reason=match(true) {
                $awarded>=$rule['max_subjects']=>'Subject limit reached',
                bccomp($next,'0',0)<0=>'Insufficient cycle budget',
                default=>'Awarded',
            };
            if ($reason==='Awarded') {
                ++$awarded;
                [$remaining,$denominator]=self::reduce($next,bcmul($denominator,$row['d'],0));
            }
            $decisions[$row['id']]=['reason'=>$reason,'awarded'=>$reason==='Awarded','rank'=>$rank+1,
                'gap_units'=>$row['n'],'denominator'=>$row['d']];
        }
        ksort($decisions,SORT_NUMERIC);
        return $decisions;
    }
}
