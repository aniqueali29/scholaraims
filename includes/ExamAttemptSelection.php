<?php
declare(strict_types=1);

/** Apply a frozen, ordered list of cycle codes. Publication time never determines attempt order. */
final class ExamAttemptSelection
{
    public static function validate(mixed $rule): void
    {
        if (!is_array($rule) || count($rule)!==3 || ($rule['version'] ?? null)!=='attempt-v1'
            || !in_array($rule['method'] ?? null,['latest','best'],true)
            || !is_array($rule['cycles'] ?? null) || !array_is_list($rule['cycles'])
            || count($rule['cycles'])<2 || count($rule['cycles'])>10) {
            throw new InvalidArgumentException('Choose best or latest and provide a final and up to nine resit cycles.');
        }
        foreach ($rule['cycles'] as $code) {
            if (!is_string($code) || !preg_match('/^[A-Z0-9][A-Z0-9_-]{0,39}$/D',$code)) {
                throw new InvalidArgumentException('Use uppercase cycle codes of up to 40 letters, digits, underscores or hyphens.');
            }
        }
        if (count(array_unique($rule['cycles']))!==count($rule['cycles'])) {
            throw new InvalidArgumentException('Each attempt must use a different cycle code.');
        }
    }

    public static function position(array $rule,string $cycle,string $type): ?int
    {
        self::validate($rule);
        $position=array_search($cycle,$rule['cycles'],true);
        if ($position===false && $type==='midterm') return null;
        if ($position===false || ($position===0 ? $type!=='final' : !in_array($type,['resit','supplementary'],true))) {
            throw new DomainException('The attempt policy requires the first cycle to be the final and subsequent cycles to be resits or supplementary exams.');
        }
        return $position;
    }

    private static function better(array $left,array $right): bool
    {
        $rank=['absent'=>0,'fail'=>1,'fail_component'=>1,'pass'=>2,'grace'=>2];
        $a=$rank[$left['status']] ?? throw new DomainException('Incomplete attempt.');
        $b=$rank[$right['status']] ?? throw new DomainException('Incomplete attempt.');
        if ($a!==$b) return $a>$b;
        if (!$a) return false;
        $x=$left['exact'];
        $y=$right['exact'];
        $scaled=static fn($score,$other)=>bcmul(bcadd($score['weighted_units'],$score['grace_units'],0),$other['denominator'],0);
        return bccomp($scaled($x,$y),$scaled($y,$x),0)>0;
    }

    /** Preview the first examples as consecutive attempts of one fictional candidate. */
    public static function simulate(array $rule,array $cases): array
    {
        self::validate($rule);
        $series=[];
        foreach ($rule['cycles'] as $i=>$cycle) {
            if (!isset($cases[$i])) break;
            $series[]=['student_id'=>0,'subject_id'=>0,'paper_id'=>$i+1,'revision_id'=>0,'result_digest'=>'',
                'attempt'=>['rule'=>$rule],'cycle'=>$cycle,'type'=>$i?'resit':'final','score'=>$cases[$i]['score'],'hold'=>''];
        }
        $result=self::decide($series);
        return ['cycles'=>array_column($series,'cycle'),'official'=>$result['official'],'method'=>$rule['method']];
    }

    /** A hold or a missing original prevents fallback to a potentially misleading older score. */
    public static function decide(array $series): array
    {
        if (!$series) throw new DomainException('No published attempts.');
        $first=reset($series);
        $binding=$first['attempt'];
        $ordered=[];
        $held=false;
        foreach ($series as $entry) {
            if ($entry['attempt']!=$binding || $entry['subject_id']!==$first['subject_id']
                || $entry['student_id']!==$first['student_id']) {
                throw new DomainException('The attempts use different policies or enrollments.');
            }
            $pos=self::position($binding['rule'],$entry['cycle'],$entry['type']);
            if ($pos===null || isset($ordered[$pos])) throw new DomainException('A candidate can have only one result per attempt cycle.');
            $ordered[$pos]=$entry;
            if ($entry['hold']!=='') $held=true;
        }
        if (!isset($ordered[0])) throw new DomainException('Publish the original final before releasing a resit.');
        ksort($ordered,SORT_NUMERIC);
        $sources=[];
        $winner=null;
        foreach ($ordered as $entry) {
            $sources[]=['cycle'=>$entry['cycle'],'paper'=>$entry['paper_id'],'revision'=>$entry['revision_id'],'digest'=>$entry['result_digest']];
            if (!$held && ($winner===null || $binding['rule']['method']==='latest' || self::better($entry['score'],$winner['score']))) {
                $winner=$entry;
            }
        }
        return ['method'=>$binding['rule']['method'],'official'=>$winner['cycle'] ?? null,'sources'=>$sources];
    }
}
