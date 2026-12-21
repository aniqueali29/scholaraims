<?php
declare(strict_types=1);

/** Accumulate one verified gazette scope before pagination. Never consume hidden marks. */
final class ExamPerformance
{
    private array $groups=[];
    private array $grades=[];
    private array $minima=[];

    public function add(array $score,string $program,int $paper,string $label): void
    {
        $status=$score['status'];
        $scored=in_array($status,['pass','grace','fail','fail_component'],true)
            && is_numeric($score['final_percentage'] ?? null);
        if ($scored) {
            $grade=trim((string)($score['grade'] ?? '')) ?: 'Ungraded';
            $this->grades[$grade]=($this->grades[$grade] ?? 0)+1;
            foreach (array_unique($score['failed_minima'] ?? []) as $key) {
                $this->minima[$key]=($this->minima[$key] ?? 0)+1;
            }
        }
        foreach (['all'=>['Overall','Overall'],'program:'.$program=>['Program',$program],'paper:'.$paper=>['Paper',$label]] as $key=>[$type,$name]) {
            $this->groups[$key] ??= ['type'=>$type,'label'=>$name,'results'=>0,'passed'=>0,'grace'=>0,
                'absent'=>0,'held'=>0,'scores'=>[]];
            $group=&$this->groups[$key];
            ++$group['results'];
            if ($status==='absent' || $status==='held') ++$group[$status];
            if ($scored) {
                if ($status==='pass' || $status==='grace') ++$group['passed'];
                if ($status==='grace') ++$group['grace'];
                $group['scores'][]=(float)$score['final_percentage'];
            }
            unset($group);
        }
    }

    public function report(): array
    {
        $rows=[];
        foreach ($this->groups as $group) {
            $scores=$group['scores'];
            unset($group['scores']);
            sort($scores,SORT_NUMERIC);
            $n=count($scores);
            $rows[]=$group+[
                'scored'=>$n,
                'rate'=>$n?round(100*$group['passed']/$n,2):null,
                'mean'=>$n?round(array_sum($scores)/$n,2):null,
                'median'=>$n?round(($scores[intdiv($n-1,2)]+$scores[intdiv($n,2)])/2,2):null,
                'low'=>$scores[0] ?? null,'high'=>$scores[$n-1] ?? null,
            ];
        }
        arsort($this->grades);
        arsort($this->minima);
        return ['groups'=>$rows,'grades'=>$this->grades,'minima'=>$this->minima];
    }
}
