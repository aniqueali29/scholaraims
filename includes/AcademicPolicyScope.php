<?php
declare(strict_types=1);

/** A zero scope dimension means all. Windows are local calendar days [start,end). */
final class AcademicPolicyScope
{
    public const FIELDS = ['technology_id','session_id','subject_id'];

    private static function constraints(array $row): array
    {
        return array_filter(array_intersect_key($row, array_flip(self::FIELDS)));
    }

    private static function key(array $scope): string
    {
        return implode('/',array_map(static fn($k)=>(int)($scope[$k] ?? 0),self::FIELDS));
    }

    private static function label(array $row): string
    {
        return $row['code'].' v'.$row['version_no'].(isset($row['id']) ? ' (#'.$row['id'].')' : ' (proposed)');
    }

    /** Incomparable assignments require full coverage by their exact intersection.
     * Adjacent versions may jointly provide that coverage. Never break ties by insertion order.
     */
    public static function check(array $rows): void
    {
        $groups = [];
        foreach ($rows as $row) $groups[self::key($row)][] = $row;
        foreach ($groups as &$group) {
            usort($group,static fn($a,$b)=>strcmp($a['starts_on'],$b['starts_on']));
            foreach ($group as $i=>$row) {
                if ($i && ($group[$i-1]['ends_before'] ?? 'infinity') > $row['starts_on']) {
                    throw new DomainException('Same scope overlaps on '.$row['starts_on'].' for '.
                        self::label($group[$i-1]).' and '.self::label($row).'. Shorten one window or withdraw the old assignment.');
                }
            }
        }
        unset($group);
        $sets = array_values($groups);
        foreach ($sets as $i=>$left) {
            $a = self::constraints($left[0]);
            for ($j=$i+1;$j<count($sets);++$j) {
                $right=$sets[$j];
                $b=self::constraints($right[0]);
                if (!array_diff_key($a,$b) || !array_diff_key($b,$a)) continue;
                if (array_diff_assoc(array_intersect_key($a,$b),$b)) continue;
                $intersection=$a+$b;
                $covers=$groups[self::key($intersection)] ?? [];
                $l=$r=$c=0;
                while (isset($left[$l],$right[$r])) {
                    $x=$left[$l];
                    $y=$right[$r];
                    $cursor=max($x['starts_on'],$y['starts_on']);
                    $endX=$x['ends_before'] ?? 'infinity';
                    $endY=$y['ends_before'] ?? 'infinity';
                    $end=min($endX,$endY);
                    while ($cursor<$end) {
                        while (isset($covers[$c]) && ($covers[$c]['ends_before'] ?? 'infinity') <= $cursor) ++$c;
                        if (!isset($covers[$c]) || $covers[$c]['starts_on']>$cursor) {
                            $parts=[];
                            foreach (['technology_id'=>'program','session_id'=>'session','subject_id'=>'subject mapping'] as $field=>$name) {
                                if (isset($intersection[$field])) $parts[]=$name.' #'.$intersection[$field];
                            }
                            throw new DomainException('Ambiguous assignment on '.$cursor.' between '.self::label($x).
                                ' and '.self::label($y).'. First cover the overlap with '.implode(' + ',$parts).'.');
                        }
                        $cursor=$covers[$c]['ends_before'] ?? 'infinity';
                    }
                    if ($endX<=$endY) ++$l;
                    if ($endY<=$endX) ++$r;
                }
            }
        }
    }

    public static function resolve(array $rows, array $context, string $date): ?array
    {
        $matches=[];
        foreach ($rows as $row) {
            if ($date<$row['starts_on'] || ($row['ends_before']!==null && $date>=$row['ends_before'])) continue;
            $constraints=self::constraints($row);
            if (!array_diff_assoc($constraints,$context)) $matches[]=$row;
        }
        if (!$matches) return null;
        $required=[];
        foreach ($matches as $row) $required+=self::constraints($row);
        $winners=array_filter($matches,static fn($row)=>!array_diff_key($required,self::constraints($row)));
        if (count($winners)!==1) throw new DomainException('Ambiguous assignment. Review the matching scopes.');
        return reset($winners);
    }
}
