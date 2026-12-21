<?php
declare(strict_types=1);

/** Read-only comparison with recorded decisions, never a publication or eligibility decision. */
trait AcademicPolicyImpact
{
    public function impact(int $versionId, array $input,array $view=[]): array
    {
        if ($versionId < 0 || empty($input['session_id'])) throw new InvalidArgumentException('Select an academic session.');
        if (!$this->conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException('Snapshot unavailable.');
        }
        try {
            $this->authorize('academic_policy_assign');
            $this->authorize('exam_results');
            $scope=$this->scopeInput(['ends_before'=>'']+$input,false,false);
            $report=$this->compareResults($versionId,$scope,null,$view);
            if (!$versionId && $scope['technology_id'] && $scope['subject_id'] && $report['compared']
                && $scope['starts_on']>=date('Y-m-d') && $scope['ends_before']) {
                $snapshot=$this->pilotSnapshot($scope,$report);
                $report['pilot']=['digest'=>hash('sha256',self::canonical($snapshot)),
                    'ends_before'=>$snapshot['scope']['ends_before'],'label'=>$snapshot['label']];
            }
            unset($report['evidence']);
            return $report;
        } finally {
            $this->conn->rollback();
        }
    }

    private static function replayMarks(array $row,array $scale,array $policy): array
    {
        $target=array_column($policy['components'],'max','key');
        if (!$scale) throw new DomainException('Original marking scale unavailable');
        if (array_diff_key($target,$scale) || array_diff_key($scale,$target)) {
            throw new DomainException('Different assessment components');
        }
        foreach ($target as $key=>$max) {
            if (bccomp((string)$max,(string)$scale[$key],4)!==0) throw new DomainException('Different maximum marks');
        }
        $raw=$row['component_marks'];
        $marks=($raw===null || $raw==='') ? [] : json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        if (!is_array($marks)) throw new DomainException('Invalid component data');
        foreach ($marks as $key=>$value) {
            if (is_float($value)) $marks[$key]=(string)$value;
        }
        foreach (['sessional','board','theory','practical'] as $key) {
            $value=$row[$key.'_marks'];
            if ($value===null || !isset($target[$key])) continue;
            if (array_key_exists($key,$marks) && (!is_numeric($marks[$key])
                || !preg_match('/^[0-9]+(?:\.[0-9]{1,4})?$/D',(string)$marks[$key])
                || bccomp((string)$marks[$key],$value,4)!==0)) {
                throw new DomainException('Conflicting stored marks');
            }
            $marks[$key]=$value;
        }
        $score=ExamEvaluator::evaluateScore(ExamEligibility::scoring($policy),$marks);
        if ($score['status']==='incomplete') throw new DomainException('Missing component marks');
        return $score;
    }

    /** Read one buffered row at a time. All policy queries must finish before the cursor opens. */
    private static function impactCursor(mysqli_stmt $statement): Generator
    {
        try {
            $fields=$statement->result_metadata()->fetch_fields();
            $values=array_fill(0,count($fields),null);
            $statement->bind_result(...$values);
            while (($found=$statement->fetch())===true) {
                $row=[];
                foreach ($fields as $i=>$field) $row[$field->name]=$values[$i];
                yield $row;
            }
            if ($found===false) throw new RuntimeException('Comparison interrupted. Run the comparison again.');
        } finally { $statement->close(); }
    }

    private function compareResults(int $versionId,array $scope,?array $frozen=null,array $view=[]): array
    {
        $page=$view['page'] ?? 0;
        $kind=$view['kind'] ?? '';
        $term=$view['term'] ?? '';
        $expected=$view['snapshot'] ?? '';
        if (!is_int($page) || $page<0 || $page>100000000 || !is_string($term) || mb_strlen($term)>120
            || !in_array($kind,['','changed','excluded','gained','lost'],true)
            || !is_string($expected) || ($view && !preg_match('/^[a-f0-9]{64}$/D',$expected))) {
            throw new InvalidArgumentException('Choose a valid comparison page and filter.');
        }
        $term=trim($term);
        $matched=0;
        $details=[];
        $retain=static function(array $item) use ($term,$kind,$page,&$matched,&$details) {
            if ($kind!=='' && (isset($item['reason']) ? $kind!=='excluded'
                : !($kind==='changed' || ($kind==='lost' && $item['before'][0]!=='fail' && $item['after'][0]!=='pass' && $item['after'][0]!=='grace')
                    || ($kind==='gained' && $item['before'][0]==='fail' && in_array($item['after'][0],['pass','grace'],true))))) return;
            if ($term!=='' && mb_stripos(implode(' ',[$item['roll'],$item['program'],$item['subject'],$item['reason'] ?? '',$item['version'] ?? '']),$term)===false) return;
            if (intdiv($matched++,50)===$page) $details[]=$item;
        };
        $context=$this->impactContext($versionId,$scope,$frozen);
        $results=$this->impactRows($scope);
        $tracking=[];
        $out=$this->scoreImpactRows($versionId,$scope,$context,$results,$retain,$tracking);
        [, $versions,$unavailable]=$context;
        $matches=$tracking['matches'];
        if ($matched>50 || $view) {
            $snapshot=hash('sha256',self::canonical([$this->tenant,$scope,$versionId,$out,$matches,$versions,$unavailable]));
            if ($view && !hash_equals($expected,$snapshot)) throw new DomainException('Comparison changed. Run it again before reviewing more results.');
            if ($page && !$details) throw new DomainException('Page outside the comparison.');
            $out['paging']=['snapshot'=>$snapshot,'page'=>$page,'matched'=>$matched,'size'=>50];
        }
        $out['details']=$details;
        return $out;
    }

    private function impactContext(int $versionId,array $scope,?array $frozen=null): array
    {
        $plans=$versionId ? [] : $this->assignmentRows();
        $versions=[];
        if ($frozen) $versions[$versionId]=$frozen;
        $load=function(int $id) use (&$versions): array {
            if (!isset($versions[$id])) {
                $v=$this->approvedTemplate($id);
                $versions[$id]=['label'=>$v['code'].' v'.$v['version_no'],
                    'policy'=>json_decode($v['definition_json'],true,16,JSON_THROW_ON_ERROR)];
            }
            return $versions[$id];
        };
        if ($versionId) $load($versionId);
        $unavailable=[];
        $applicable=[];
        foreach ($plans as $plan) {
            if ($scope['starts_on']<$plan['starts_on'] || ($plan['ends_before']!==null && $scope['starts_on']>=$plan['ends_before'])) continue;
            foreach (AcademicPolicyScope::FIELDS as $field) {
                if ($plan[$field] && $scope[$field] && $plan[$field]!==$scope[$field]) continue 2;
            }
            $applicable[]=$plan;
            try { $load($plan['version_id']); }
            catch (DomainException $e) { $unavailable[$plan['version_id']]=$e->getMessage(); }
        }
        $scales=[];
        $components=$this->query('SELECT c.policy_id,c.component_key,c.max_marks FROM exam_policy_components c
            JOIN exam_policies p ON p.institution_id=c.institution_id AND p.id=c.policy_id
            WHERE c.institution_id=?','i',$this->tenant)->get_result();
        while ($c=$components->fetch_assoc()) $scales[$c['policy_id']][$c['component_key']]=$c['max_marks'];
        return [$applicable,$versions,$unavailable,$scales];
    }

    private function impactRows(array $scope,?int $after=null,bool $bounded=false): mysqli_stmt
    {
        // For shared subjects, only use a student's program within the recorded session.
        $program='COALESCE(NULLIF(s.technology_id,0),IF(st.session_id=r.academic_session_id,st.technology_id,NULL),0)';
        $order=$after===null ? 'ORDER BY r.subject_id,st.roll_no,r.id' : 'AND r.id>? ORDER BY r.id'.($bounded?' LIMIT '.self::IMPACT_BATCH:'');
        $idColumn=$after===null ? '' : 'r.id AS result_id,';
        return $this->query("SELECT {$idColumn}r.subject_id,r.student_id,r.status,r.grade,r.final_percentage,r.policy_id,
            r.is_absent,r.is_withheld,r.component_marks,r.sessional_marks,r.board_marks,r.theory_marks,r.practical_marks,
            s.subject_name,s.is_archived,st.roll_no,$program AS program_id,d.id AS department,
            IF(d.id IS NULL,NULL,t.name) AS program_name
            FROM examination_results r
            LEFT JOIN subjects s ON s.institution_id=r.institution_id AND s.id=r.subject_id
            LEFT JOIN students st ON st.institution_id=r.institution_id AND st.id=r.student_id
            LEFT JOIN technologies t ON t.id=$program AND t.archived_at IS NULL
            LEFT JOIN departments d ON d.id=t.dept_id AND d.institution_id=r.institution_id AND d.archived_at IS NULL
            WHERE r.institution_id=? AND r.academic_session_id=? AND (?=0 OR r.subject_id=?)
            AND (?=0 OR $program=?) $order",
            'iiiiii'.($after===null?'':'i'),$this->tenant,$scope['session_id'],$scope['subject_id'],$scope['subject_id'],
            $scope['technology_id'],$scope['technology_id'],...($after===null?[]:[$after]));
    }

    private function scoreImpactRows(int $versionId,array $scope,array $context,mysqli_stmt $results,
        callable $retain,array &$tracking): array
    {
        [$plans,$versions,$unavailable,$scales]=$context;
        $out=['total'=>0,'compared'=>0,'before'=>0,'after'=>0,'gained'=>0,'lost'=>0,
            'grades'=>0,'changed'=>0,'excluded'=>[],'details'=>[]];
        $matches=$students=$subjects=$programs=[];
        $evidence=hash_init('sha256');
        foreach (self::impactCursor($results) as $row) {
            if (isset($row['result_id'])) $tracking['cursor']=$row['result_id'];
            ++$out['total'];
            hash_update($evidence,self::canonical([$row,$scales[$row['policy_id']] ?? []]));
            $entry=['roll'=>$row['roll_no'],'subject'=>$row['subject_name'],'subject_id'=>$row['subject_id'],
                'program'=>$row['program_name']];
            try {
                if ($row['is_withheld'] || $row['status']==='withheld') throw new DomainException('Withheld');
                if ($row['is_absent'] || $row['status']==='absent') throw new DomainException('Absent');
                if ($row['status']==='not_entered') throw new DomainException('Not entered');
                if (!$row['department'] || !$row['roll_no'] || !$row['subject_name'] || $row['is_archived']) {
                    throw new DomainException('Program, student or subject unavailable');
                }
                if (!$row['grade'] || $row['final_percentage']===null || $row['final_percentage']<0 || $row['final_percentage']>100
                    || (($row['status']==='fail')!==($row['grade']==='F'))) throw new DomainException('Inconsistent recorded result');
                $key=$row['program_id'].'/'.$row['subject_id'];
                if (!isset($matches[$key])) {
                    $context=['technology_id'=>$row['program_id'],'subject_id'=>$row['subject_id'],'session_id'=>$scope['session_id']];
                    $matches[$key]=$versionId ?: (AcademicPolicyScope::resolve($plans,$context,$scope['starts_on'])['version_id'] ?? 0);
                }
                if (!$matches[$key]) throw new DomainException('No planned assignment');
                $v=$versions[$matches[$key]] ?? throw new DomainException($unavailable[$matches[$key]] ?? 'Policy version unavailable.');
                $entry['version']=$v['label'];
                if (isset($v['policy']['learning'])) throw new DomainException('Learning imports require independently approved evidence');
                if (isset($v['policy']['grace_pool'])) throw new DomainException('Shared grace requires a complete frozen cycle');
                $score=self::replayMarks($row,$scales[$row['policy_id']] ?? [],$v['policy']);
            } catch (DomainException|InvalidArgumentException|JsonException $e) {
                $reason=$e instanceof DomainException ? $e->getMessage() : 'Invalid component data';
                $out['excluded'][$reason]=($out['excluded'][$reason] ?? 0)+1;
                $retain($entry+['reason'=>$reason]);
                continue;
            }
            ++$out['compared'];
            $was=$row['status']!=='fail';
            $now=in_array($score['status'],['pass','grace'],true);
            $out['before']+=(int)$was;
            $out['after']+=(int)$now;
            $out['gained']+=(int)(!$was && $now);
            $out['lost']+=(int)($was && !$now);
            $out['grades']+=(int)($row['grade']!==$score['grade']);
            if ($row['status']===$score['status'] && $row['grade']===$score['grade']
                && $row['final_percentage']===$score['final_percentage']) continue;
            ++$out['changed'];
            $students[$row['student_id']]=true;
            $subjects[$row['subject_id']]=true;
            $programs[$row['program_id']]=true;
            $retain($entry+['before'=>[$row['status'],$row['grade'],$row['final_percentage']],
                'after'=>[$score['status'],$score['grade'],$score['final_percentage']],'minima'=>$score['failed_minima']]);
        }
        $out+=['students'=>count($students),'subjects'=>count($subjects),'programs'=>count($programs),
            'evidence'=>hash_final($evidence)];
        $tracking+=compact('matches','students','subjects','programs');
        return $out;
    }
}
