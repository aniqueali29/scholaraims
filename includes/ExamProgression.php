<?php
declare(strict_types=1);

require_once __DIR__.'/ExamAttemptSelection.php';
require_once __DIR__.'/ExamGpa.php';

final class ExamProgression
{
    public static function validate(mixed $rule): void
    {
        $ids=$rule['subjects'] ?? null;
        if (!is_array($rule) || count($rule)!==(array_key_exists('gpa',$rule)?4:3) || ($rule['version'] ?? null)!=='progression-v1'
            || !is_array($ids) || !array_is_list($ids) || !$ids || count($ids)>50
            || !is_int($rule['max_failures'] ?? null) || $rule['max_failures']<0 || $rule['max_failures']>=count($ids)) {
            throw new InvalidArgumentException('Select 1–50 required subjects and allow fewer failures than the number of subjects.');
        }
        foreach ($ids as $id) {
            if (!is_int($id) || $id<=0) throw new InvalidArgumentException('Select valid subject mappings.');
        }
        if (count(array_unique($ids))!==count($ids)) throw new InvalidArgumentException('Remove repeated subject mappings.');
        if (array_key_exists('gpa',$rule)) ExamGpa::validate($rule['gpa'],$ids);
    }

    /** Only reviewed final-series results qualify. A missing paper is never a zero or a pass. */
    public static function recommend(array $final,array $entries): array
    {
        $rule=$final['progression'];
        self::validate($rule);
        $binding=$final['attempt'];
        $series=[];
        foreach ($entries as $item) {
            if ($item['student_id']!==$final['student_id'] || !in_array($item['subject_id'],$rule['subjects'],true)
                || !in_array($item['cycle'],$binding['rule']['cycles'],true)) continue;
            $series[$item['subject_id']][]=$item;
        }
        $failed=0;
        $details=[];
        $review=false;
        foreach ($rule['subjects'] as $id) {
            $rows=$series[$id] ?? [];
            $reason='Missing published final';
            $official=null;
            if ($rows) {
                $reason='Incompatible enrollment or policy';
                foreach ($rows as $r) {
                    if (($r['attempt'] ?? null)!=$binding || ($r['progression'] ?? null)!=$rule) {
                        $rows=[];
                        break;
                    }
                }
            }
            if ($rows) {
                try {
                    $official=ExamAttemptSelection::decide($rows)['official'];
                    $reason='Result on hold';
                } catch (DomainException $e) { $reason=$e->getMessage(); }
            }
            $detail=['subject_id'=>$id,'official'=>$official,'reason'=>$reason];
            if ($official===null) $review=true;
            else {
                foreach ($rows as $r) {
                    if ($r['cycle']!==$official) continue;
                    $status=$r['score']['status'];
                    $detail['reason']=$status;
                    $detail['revision_id']=$r['revision_id'];
                    $detail['grade']=$r['score']['grade'] ?? null;
                    if (in_array($status,['fail','fail_component'],true)) ++$failed;
                    elseif (!in_array($status,['pass','grace'],true)) $review=true;
                }
            }
            $details[]=$detail;
        }
        $extra=[];
        $qualified=$failed<=$rule['max_failures'];
        if (isset($rule['gpa'])) {
            $gpa=ExamGpa::calculate($rule['gpa'],$rule['subjects'],$details);
            $extra=['gpa'=>$gpa];
            if (!$gpa) $review=true;
            elseif (!$gpa['met']) $qualified=false;
        }
        return $extra+['recommendation'=>$review?'Review required':($qualified?'Recommend promotion':'Do not promote'),
            'failed'=>$failed,'max_failures'=>$rule['max_failures'],'details'=>$details];
    }
}
