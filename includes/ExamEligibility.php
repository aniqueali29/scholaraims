<?php
declare(strict_types=1);
require_once __DIR__.'/ExamAttemptSelection.php';
require_once __DIR__.'/ExamProgression.php';
require_once __DIR__.'/ExamGracePool.php';
require_once __DIR__.'/ExamLearning.php';
require_once __DIR__.'/ExamEntryConditions.php';

/** Pure exam-entry decisions. Evidence must be resolved on the server for the frozen candidate. */
final class ExamEligibility
{
    public const VERSION='entry-v1';
    public const FEE_MODES=['paid','zero_balance','not_overdue'];

    public static function scoring(array $package): array
    {
        if (array_key_exists('learning',$package)) {
            ExamLearning::validate($package['learning'],$package['components'] ?? null);
            unset($package['learning']);
        }
        if (array_key_exists('grace_pool',$package)) {
            ExamGracePool::validate($package['grace_pool']);
            if (ExamEvaluator::units($package['grace']['limit'] ?? null,'paper grace limit')===0) {
                throw new InvalidArgumentException('Set a positive paper grace limit before sharing grace.');
            }
            unset($package['grace_pool']);
        }
        if (array_key_exists('progression',$package)) {
            if (!isset($package['attempts'])) throw new InvalidArgumentException('Choose the official result rule for promotion.');
            ExamProgression::validate($package['progression']);
            if (isset($package['progression']['gpa'])) {
                ExamGpa::validate($package['progression']['gpa'],$package['progression']['subjects'],$package['grades'] ?? []);
            }
            unset($package['progression']);
        }
        if (array_key_exists('attempts',$package)) {
            ExamAttemptSelection::validate($package['attempts']);
            unset($package['attempts']);
        }
        if (array_key_exists('eligibility',$package)) {
            self::validate($package['eligibility']);
            unset($package['eligibility']);
        }
        return $package;
    }

    public static function validate(mixed $rules): void
    {
        $advanced=is_array($rules) && ($rules['version'] ?? null)===ExamEntryConditions::VERSION;
        if (!is_array($rules) || count($rules)!==3+(int)array_key_exists('waivable',$rules)+(int)$advanced
            || (!$advanced && ($rules['version'] ?? null)!==self::VERSION)
            || !array_key_exists('attendance_bps',$rules) || !is_array($rules['fees'] ?? null)
            || !array_is_list($rules['fees']) || count($rules['fees'])>20) {
            throw new InvalidArgumentException('Use a supported entry policy with up to 20 fee requirements.');
        }
        $min=$rules['attendance_bps'];
        if ($min!==null && (!is_int($min) || $min<1 || $min>10000)) {
            throw new InvalidArgumentException('Enter an attendance minimum above zero and up to 100%.');
        }
        $seen=[];
        foreach ($rules['fees'] as $fee) {
            if (!is_array($fee) || count($fee)!==2 || !is_int($fee['item'] ?? null) || $fee['item']<=0
                || isset($seen[$fee['item']]) || !in_array($fee['mode'] ?? null,self::FEE_MODES,true)) {
                throw new InvalidArgumentException('Select a distinct fee item and valid clearance method for each requirement.');
            }
            $seen[$fee['item']]=true;
        }
        if ($min===null && !$seen) throw new InvalidArgumentException('Select an entry requirement or remove the entry policy.');
        if ($advanced) ExamEntryConditions::validate($rules);
        if (array_key_exists('waivable',$rules)) {
            $keys=$rules['waivable'];
            if (!is_array($keys) || !array_is_list($keys) || !$keys || count($keys)>21) {
                throw new InvalidArgumentException('Choose specific internal requirements for exceptions.');
            }
            $available=$min===null?[]:['attendance'];
            foreach ($seen as $item=>$_) $available[]='fee-'.$item;
            foreach ($keys as $key) {
                $i=array_search($key,$available,true);
                if ($i===false) throw new InvalidArgumentException('Unknown or repeated exception rule.');
                unset($available[$i]);
            }
        }
    }

    /** Expected lectures and marks have already been restricted to one roster, subject and interval. */
    public static function attendance(?array $expected,array $marks): array
    {
        $counts=['present'=>0,'late'=>0,'absent'=>0,'excused'=>0,'leave'=>0,'cancelled'=>0,'pending_late'=>0];
        $issues=$slots=$seen=[];
        if ($expected===null) $issues[]='UNKNOWN_ROSTER';
        foreach ($expected ?? [] as $lecture) {
            $key=self::slot($lecture);
            if (!$key || isset($slots[$key]) || !in_array($lecture['state'] ?? '',['held','cancelled'],true)) {
                $issues[]='UNRESOLVED_LECTURE';
                continue;
            }
            $slots[$key]=$lecture['state'];
            if ($lecture['state']==='cancelled') ++$counts['cancelled'];
        }
        foreach ($marks as $mark) {
            $key=self::slot($mark);
            if (!$key || ($slots[$key] ?? '')!=='held' || isset($seen[$key])) {
                $issues[]='AMBIGUOUS_MARK';
                continue;
            }
            $status=$mark['status'] ?? '';
            if (!in_array($status,['present','late','absent','excused','leave'],true)
                || (in_array($status,['leave','excused'],true) && ($mark['approved'] ?? false)!==true)) {
                $issues[]='UNVERIFIED_MARK';
                continue;
            }
            $seen[$key]=true;
            if (!empty($mark['late_requested_at'])) {
                ++$counts['pending_late'];
                $status='absent';
            }
            ++$counts[$status];
        }
        $missing=count($slots)-$counts['cancelled']-count($seen);
        if ($missing) $issues[]='MISSING_MARKS';
        $attended=$counts['present']+$counts['late'];
        $denominator=$attended+$counts['absent'];
        if (!$denominator) $issues[]='NO_COUNTABLE_LECTURES';
        return $counts+['attended'=>$attended,'denominator'=>$denominator,'missing'=>$missing,
            'issues'=>array_values(array_unique($issues))];
    }

    private static function slot(array $row): ?string
    {
        $date=$row['date'] ?? '';
        $time=$row['lecture_start'] ?? '';
        if (!is_string($date) || !preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D',$date,$m)
            || !checkdate((int)$m[2],(int)$m[3],(int)$m[1]) || !is_string($time)
            || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time)) return null;
        return $date.' '.$time;
    }

    /** Deterministic synthetic evidence included in the signed review content. */
    public static function examples(array $rules): array
    {
        self::validate($rules);
        $expected=$marks=$clear=$debt=[];
        foreach (['present','present','present','present','present','present','present','late','late','absent','absent','absent','excused','leave'] as $i=>$status) {
            $slot=['date'=>sprintf('2026-01-%02d',1+intdiv($i,2)),'lecture_start'=>$i%2?'10:00':'09:00'];
            $expected[]=$slot+['state'=>'held'];
            $marks[]=$slot+['status'=>$status,'approved'=>true];
        }
        foreach ($rules['fees'] as $fee) {
            $clear[$fee['item']]=['state'=>'assessed']+array_fill_keys(self::FEE_MODES,true);
            $debt[$fee['item']]=['state'=>'assessed']+array_fill_keys(self::FEE_MODES,false);
        }
        $cases=[];
        if ($rules['attendance_bps']!==null) {
            $cases['9 of 12 attended, 2 approved exclusions, fees clear']=self::decide($rules,$expected,$marks,$clear);
            $cases['One lecture mark missing, fees clear']=self::decide($rules,$expected,array_slice($marks,1),$clear);
        }
        foreach ($marks as &$mark) $mark['status']='present';
        unset($mark);
        $cases[isset($rules['conditions'])?'Full attendance, fees clear':'All requirements met']=self::decide($rules,$expected,$marks,$clear);
        if ($clear) {
            $cases['Full attendance, fee requirements unmet']=self::decide($rules,$expected,$marks,$debt);
            $cases['Full attendance, fee evidence unavailable']=self::decide($rules,$expected,$marks,[]);
        }
        return $cases;
    }

    /** Normalized fee facts are per item and cutoff, without balances or receipt details. */
    public static function decide(array $rules,?array $expected,array $marks,array $fees): array
    {
        self::validate($rules);
        $checks=[];
        $attendance=null;
        if ($rules['attendance_bps']!==null) {
            $attendance=self::attendance($expected,$marks);
            $meets=$attendance['attended']*10000 >= $rules['attendance_bps']*$attendance['denominator'];
            $checks[]=['gate'=>'attendance','minimum_bps'=>$rules['attendance_bps'],
                'outcome'=>$attendance['issues']?'review':($meets?'pass':'block'),
                'reason'=>$attendance['issues']?'INCOMPLETE_ATTENDANCE':($meets?'ATTENDANCE_MET':'ATTENDANCE_SHORT')];
        }
        foreach ($rules['fees'] as $rule) {
            $fact=$fees[$rule['item']] ?? [];
            $state=$fact['state'] ?? 'unknown';
            $value=$fact[$rule['mode']] ?? null;
            [$outcome,$reason]=match(true) {
                $state==='exempt'=>['pass','APPROVED_EXEMPTION'],
                $state==='cancelled'=>['review','CANCELLED_CHARGE'],
                $state==='missing'=>['review','MISSING_CHARGE'],
                $state!=='assessed' || !is_bool($value)=>['review','UNVERIFIED_CLEARANCE'],
                $value=>['pass','FEE_CLEARED'],
                default=>['block','FEE_NOT_CLEARED'],
            };
            $checks[]=['gate'=>'fee','item'=>$rule['item'],'mode'=>$rule['mode'],'outcome'=>$outcome,'reason'=>$reason];
        }
        if (isset($rules['conditions'])) {
            array_push($checks,...ExamEntryConditions::evaluate($rules,$attendance,$fees));
        }
        $states=array_column($checks,'outcome');
        return ['version'=>$rules['version'],'status'=>in_array('block',$states,true)?'blocked':
            (in_array('review',$states,true)?'review':'eligible'),'checks'=>$checks,'attendance'=>$attendance];
    }
}
