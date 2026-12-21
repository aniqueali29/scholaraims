<?php
declare(strict_types=1);

/** Additional non-waivable entry blocks over evidence already authorized by the base requirements. */
final class ExamEntryConditions
{
    public const VERSION='entry-v2';
    public const COUNTS=['attended','denominator','absent','late'];

    public static function validate(array $rules): void
    {
        $list=$rules['conditions'] ?? null;
        if (!is_array($list) || !array_is_list($list) || !$list || count($list)>20) {
            throw new InvalidArgumentException('Choose 1–20 additional entry blocks.');
        }
        $budget=100;
        $seen=[];
        foreach ($list as $i=>$rule) {
            $path='Entry block '.($i+1);
            $label=$rule['label'] ?? null;
            if (!is_array($rule) || count($rule)!==2 || !is_string($label)
                || !preg_match('/^[\p{L}\p{N}][\p{L}\p{N} .(),%+&\/-]{0,79}$/uD',$label)
                || trim($label)!==$label || isset($seen[mb_strtolower($label)])) {
                throw new InvalidArgumentException("$path needs a distinct reason of up to 80 characters.");
            }
            $seen[mb_strtolower($label)]=true;
            self::check($rule['when'] ?? null,$rules,$budget,0,$path);
        }
    }

    private static function check(mixed $node,array $rules,int &$budget,int $depth,string $path): void
    {
        if (--$budget<0 || $depth>4 || !is_array($node) || !is_bool($node['not'] ?? null)) {
            throw new InvalidArgumentException("$path is invalid. Use at most 4 group levels and 100 total groups and checks.");
        }
        if (isset($node['group'])) {
            $children=$node['children'] ?? null;
            if (count($node)!==3 || !in_array($node['group'],['all','any'],true)
                || !is_array($children) || !array_is_list($children) || !$children) {
                throw new InvalidArgumentException("$path needs an All or Any group with at least one check.");
            }
            foreach ($children as $i=>$child) self::check($child,$rules,$budget,$depth+1,$path.'.'.($i+1));
            return;
        }
        $fact=$node['fact'] ?? null;
        $value=$node['value'] ?? null;
        $op=$node['op'] ?? null;
        if (!$depth) throw new InvalidArgumentException("$path needs a group.");
        if (in_array($fact,ExamEligibility::FEE_MODES,true)) {
            if (count($node)!==5 || !in_array($node['item'] ?? null,array_column($rules['fees'],'item'),true)
                || !is_bool($value) || $op!=='eq') {
                throw new InvalidArgumentException("$path needs a required fee item and a yes or no comparison.");
            }
            return;
        }
        if ($rules['attendance_bps']===null || count($node)!==4
            || ($fact!=='attendance_bps' && !in_array($fact,self::COUNTS,true))
            || !in_array($op,['lt','lte','eq','gte','gt'],true) || !is_int($value)
            || $value<0 || $value>($fact==='attendance_bps'?10000:99999)) {
            throw new InvalidArgumentException("$path needs an attendance requirement, supported comparison and valid threshold.");
        }
    }

    private static function matches(array $node,?array $attendance,array $fees): ?bool
    {
        if (isset($node['group'])) {
            $all=$node['group']==='all';
            $matched=$all;
            foreach ($node['children'] as $child) {
                $value=self::matches($child,$attendance,$fees);
                if ($value===!$all) { $matched=$value; break; }
                if ($value===null) $matched=null;
            }
        } elseif (isset($node['item'])) {
            $fee=$fees[$node['item']] ?? [];
            $value=match($fee['state'] ?? null) {
                'assessed'=>$fee[$node['fact']] ?? null,
                'exempt'=>true,
                default=>null,
            };
            $matched=is_bool($value)?$value===$node['value']:null;
        } elseif (!$attendance || $attendance['issues']) {
            $matched=null;
        } else {
            $diff=$node['fact']==='attendance_bps'
                ? $attendance['attended']*10000-$node['value']*$attendance['denominator']
                : $attendance[$node['fact']]-$node['value'];
            $matched=match($node['op']) {
                'lt'=>$diff<0,'lte'=>$diff<=0,'eq'=>$diff===0,'gte'=>$diff>=0,'gt'=>$diff>0,
            };
        }
        return $matched===null ? null : ($node['not']?!$matched:$matched);
    }

    /** Called only after the complete entry package has passed validation. */
    public static function evaluate(array $rules,?array $attendance,array $fees): array
    {
        $checks=[];
        foreach ($rules['conditions'] as $rule) {
            $matched=self::matches($rule['when'],$attendance,$fees);
            $checks[]=['gate'=>'condition','label'=>$rule['label'],
                'outcome'=>match($matched){true=>'block',false=>'pass',null=>'review'},
                'reason'=>match($matched){true=>'CONDITION_MET_BLOCKED',false=>'CONDITION_NOT_MET',null=>'INCOMPLETE_EVIDENCE'}];
        }
        return $checks;
    }
}
