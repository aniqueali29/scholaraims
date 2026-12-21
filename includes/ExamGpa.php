<?php
declare(strict_types=1);

require_once __DIR__.'/ExamEvaluator.php';

/** Grade points are ten-thousandths. Compare the weighted sum before rounding. */
final class ExamGpa
{
    public static function validate(mixed $rule,array $subjects,?array $grades=null): void
    {
        if (!is_array($rule) || count($rule)!==4 || ($rule['version'] ?? null)!=='gpa-v1'
            || !is_array($rule['credits'] ?? null) || !array_is_list($rule['credits'])
            || count($rule['credits'])!==count($subjects) || !is_array($rule['bands'] ?? null)
            || !array_is_list($rule['bands']) || count($rule['bands'])<2 || count($rule['bands'])>32
            || !array_key_exists('minimum',$rule)) {
            throw new InvalidArgumentException('Supply a GPA scale and credits for every required subject.');
        }
        foreach ($rule['credits'] as $credits) {
            if (!is_int($credits) || $credits<1 || $credits>255) throw new InvalidArgumentException('Each GPA subject needs positive credit hours.');
        }
        $last=-1;
        $labels=[];
        foreach ($rule['bands'] as $i=>$band) {
            if (!is_array($band) || count($band)!==2 || !is_string($band['label'] ?? null)
                || !isset($band['points']) || isset($labels[$band['label']])) {
                throw new InvalidArgumentException('Provide one point value for each grade.');
            }
            $points=ExamEvaluator::units($band['points'],'grade points');
            if (($i===0 && ($band['label']!=='F' || $points!==0)) || $points<$last || ($i>0 && !$points)) {
                throw new InvalidArgumentException('Set F to zero and use positive, nondecreasing points for passing grades.');
            }
            $labels[$band['label']]=true;
            $last=$points;
        }
        if ($grades!==null && array_column($rule['bands'],'label')!==array_column($grades,'label')) {
            throw new InvalidArgumentException('Match the GPA scale to the approved grade bands.');
        }
        if ($rule['minimum']!==null) ExamEvaluator::units($rule['minimum'],'minimum GPA',$last);
    }

    public static function calculate(array $rule,array $subjects,array $details): ?array
    {
        self::validate($rule,$subjects);
        if (!$subjects || count($details)!==count($subjects)) return null;
        $points=array_column($rule['bands'],'points','label');
        $total=0;
        $credits=0;
        foreach ($subjects as $i=>$subject) {
            $row=$details[$i] ?? [];
            $grade=$row['grade'] ?? null;
            if (($row['subject_id'] ?? null)!==$subject || !isset($points[$grade])
                || !in_array($row['reason'] ?? null,['pass','grace','fail','fail_component'],true)
                || ($grade==='F')!==in_array($row['reason'],['fail','fail_component'],true)) return null;
            $total+=ExamEvaluator::units($points[$grade],'grade points')*$rule['credits'][$i];
            $credits+=$rule['credits'][$i];
        }
        if (!$credits) return null;
        $met=$rule['minimum']===null || $total>=ExamEvaluator::units($rule['minimum'],'minimum GPA')*$credits;
        $hundredths=intdiv($total+50*$credits,100*$credits);
        return ['value'=>sprintf('%d.%02d',intdiv($hundredths,100),$hundredths%100),'credits'=>$credits,
            'weighted_units'=>$total,'minimum'=>$rule['minimum'],'met'=>$met,'maximum'=>end($rule['bands'])['points']];
    }
}
