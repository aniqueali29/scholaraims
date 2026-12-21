<?php
declare(strict_types=1);
require_once __DIR__.'/AcademicPolicyScope.php';

/** Planned assignments only. All writes serialize on the institution before reading the plan. */
trait AcademicPolicyAssignments
{
    private function assignmentRows(): array
    {
        return $this->query("SELECT a.id,a.technology_id,a.session_id,a.subject_id,a.starts_on,a.ends_before,
            a.version_id,a.created_at,v.version_no,p.code
            FROM academic_policy_assignments a
            JOIN academic_policy_versions v ON v.id=a.version_id AND v.institution_id=a.institution_id
            JOIN academic_policies p ON p.id=v.policy_id AND p.institution_id=v.institution_id
            WHERE a.institution_id=? AND a.withdrawn_at IS NULL AND p.family='examination'
            ORDER BY a.id DESC",'i',$this->tenant)->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    public function assignments(): array
    {
        $this->authorize('academic_policy_assign');
        $list = fn(string $sql)=>$this->query($sql,'i',$this->tenant)->get_result()->fetch_all(MYSQLI_ASSOC);
        return [
            'categories'=>$list("SELECT c.id,c.name,c.scheme_id,c.aggregation_method,s.name AS scheme FROM grading_categories c
                JOIN grading_schemes s ON s.id=c.scheme_id WHERE s.institution_id=? AND s.status='Active' ORDER BY s.name,c.name,c.id"),
            'programs'=>$list("SELECT t.id,t.name,t.code FROM technologies t JOIN departments d ON d.id=t.dept_id
                WHERE d.institution_id=? AND d.archived_at IS NULL AND t.archived_at IS NULL ORDER BY t.name"),
            'sessions'=>$list("SELECT id,COALESCE(NULLIF(session_name,''),name) AS name,start_date,end_date
                FROM academic_sessions WHERE institution_id=? ORDER BY start_date DESC,id DESC"),
            'subjects'=>$list("SELECT s.id,s.subject_name AS name,s.class_name,s.section,s.code,s.credit_hours,COALESCE(s.technology_id,0) AS technology_id
                FROM subjects s WHERE s.institution_id=? AND s.is_archived=0 AND (COALESCE(s.technology_id,0)=0 OR EXISTS
                    (SELECT 1 FROM technologies t JOIN departments d ON d.id=t.dept_id WHERE t.id=s.technology_id
                     AND d.institution_id=s.institution_id AND d.archived_at IS NULL AND t.archived_at IS NULL))
                ORDER BY s.subject_name,s.class_name,s.section"),
            'versions'=>$list("SELECT v.id,v.version_no,p.code FROM academic_policy_versions v
                JOIN academic_policies p ON p.id=v.policy_id AND p.institution_id=v.institution_id
                WHERE v.institution_id=? AND v.state='approved' AND p.family='examination' ORDER BY p.code,v.version_no DESC"),
            'rows'=>$this->assignmentRows(),
        ];
    }

    private static function policyDay(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D',$value)
            || !checkdate((int)substr($value,5,2),(int)substr($value,8,2),(int)substr($value,0,4))) {
            throw new InvalidArgumentException('Choose a valid date.');
        }
        return $value;
    }

    private function scopeInput(array $data, bool $lookup, bool $lock): array
    {
        $scope=[];
        foreach (AcademicPolicyScope::FIELDS as $key) {
            if (!isset($data[$key]) || !is_int($data[$key]) || $data[$key]<0) {
                throw new InvalidArgumentException('Select a valid program, session and subject scope.');
            }
            $scope[$key]=$data[$key];
        }
        $start=self::policyDay($data['starts_on'] ?? null);
        $end=($lookup || ($data['ends_before'] ?? '')==='') ? null : self::policyDay($data['ends_before']);
        if ($end!==null && $end<=$start) throw new InvalidArgumentException('The end date must follow the start date.');
        $suffix=$lock ? ' FOR UPDATE' : '';
        if ($scope['subject_id']) {
            $mapping=$this->query("SELECT technology_id FROM subjects WHERE institution_id=? AND id=? AND is_archived=0".$suffix,
                'ii',$this->tenant,$scope['subject_id'])->get_result()->fetch_assoc();
            if (!$mapping) throw new DomainException('Subject mapping unavailable.');
            $bound=(int)$mapping['technology_id'];
            if ($bound && $scope['technology_id']!==$bound) throw new DomainException('Select the program that owns this subject mapping.');
        }
        if ($scope['technology_id'] && !$this->query("SELECT t.id FROM technologies t JOIN departments d ON d.id=t.dept_id
            WHERE d.institution_id=? AND t.id=? AND t.archived_at IS NULL AND d.archived_at IS NULL".$suffix,
            'ii',$this->tenant,$scope['technology_id'])->get_result()->num_rows) {
            throw new DomainException('Program unavailable.');
        }
        if ($scope['session_id']) {
            $session=$this->query("SELECT start_date,DATE_ADD(end_date, INTERVAL 1 DAY) AS until_day
                FROM academic_sessions WHERE institution_id=? AND id=?".$suffix,
                'ii',$this->tenant,$scope['session_id'])->get_result()->fetch_assoc();
            if (!$session) throw new DomainException('Session unavailable.');
            $until=$session['until_day'];
            if (($session['start_date'] && $start<$session['start_date']) || ($until && ($start>=$until || ($end && $end>$until)))) {
                throw new DomainException('Choose dates inside the selected academic session.');
            }
            $end ??= $until;
        }
        if ($lookup && in_array(0,$scope,true)) throw new InvalidArgumentException('Select a specific program, session and subject for the lookup.');
        if (!$lookup && !array_filter($scope) && ($data['institution_default'] ?? false)!==true) {
            throw new InvalidArgumentException('Confirm the institution-wide default or select a narrower scope.');
        }
        return $scope+['starts_on'=>$start,'ends_before'=>$end];
    }

    public function resolveAssignment(array $data): ?array
    {
        $this->authorize('academic_policy_assign');
        $context=$this->scopeInput($data,true,false);
        $winner=AcademicPolicyScope::resolve($this->assignmentRows(),$context,$context['starts_on']);
        if ($winner) $this->approvedTemplate((int)$winner['version_id']);
        return $winner;
    }

    private function approvedTemplate(int $versionId): array
    {
        $version=$this->read($versionId);
        if ($version['state']!=='approved' || $version['evaluator']!==ExamEvaluator::VERSION) {
            throw new DomainException('Choose an approved scoring version.');
        }
        return $version;
    }

    private function proposedAssignment(int $versionId,array $data,bool $lock): array
    {
        $version=$this->approvedTemplate($versionId);
        $origin=$this->conversionOrigin($version['policy_id']);
        if ($origin && (($data['technology_id'] ?? 0)!==$origin['scope']['technology_id']
            || ($data['session_id'] ?? 0)!==$origin['scope']['session_id'])) {
            throw new DomainException('Use the reviewed conversion session and program.');
        }
        $candidate=$this->scopeInput($data,false,$lock)+[
            'version_id'=>$versionId,'code'=>$version['code'],'version_no'=>$version['version_no']
        ];
        AcademicPolicyScope::check([...$this->assignmentRows(),$candidate]);
        return $candidate;
    }

    public function previewAssignment(int $versionId,array $data): array
    {
        $this->authorize('academic_policy_assign');
        return $this->proposedAssignment($versionId,$data,false);
    }

    public function planAssignment(int $versionId,array $data): array
    {
        return $this->assignmentChange(function () use ($versionId,$data) {
            $a=$this->proposedAssignment($versionId,$data,true);
            $stmt=$this->query("INSERT INTO academic_policy_assignments
                (institution_id,version_id,technology_id,session_id,subject_id,starts_on,ends_before,created_by)
                VALUES (?,?,?,?,?,?,?,?)",'iiiiissi',$this->tenant,$versionId,$a['technology_id'],$a['session_id'],
                $a['subject_id'],$a['starts_on'],$a['ends_before'],$this->actor);
            return $a+['id'=>$stmt->insert_id,'change'=>'planned'];
        });
    }

    public function withdrawAssignment(int $id): array
    {
        return $this->assignmentChange(function () use ($id) {
            $rows=array_column($this->assignmentRows(),null,'id');
            $old=$rows[$id] ?? throw new DomainException('Assignment unavailable. Refresh the list.');
            unset($rows[$id]);
            AcademicPolicyScope::check(array_values($rows));
            $this->query("UPDATE academic_policy_assignments SET withdrawn_at=UTC_TIMESTAMP(),withdrawn_by=?
                WHERE institution_id=? AND id=? AND withdrawn_at IS NULL",'iii',$this->actor,$this->tenant,$id);
            return $old+['change'=>'withdrawn'];
        });
    }

    private function assignmentChange(callable $operation, bool $pilot=false): array
    {
        return $this->policyChange($operation,$pilot?'ACADEMIC_POLICY_PILOT_CHANGED':'ACADEMIC_POLICY_ASSIGNMENT_CHANGED',
            $pilot?'academic_policy_pilot':'academic_policy_assignment');
    }

    private function policyChange(callable $operation,string $action,string $target): array
    {
        return $this->examTransaction(function() use ($operation) {
            $this->authorize('academic_policy_assign');
            return $operation();
        },$action,$target);
    }

    private function examTransaction(callable $operation,string $action,string $target): array
    {
        if (!$this->conn->begin_transaction()) throw new RuntimeException('Transaction unavailable.');
        try {
            $this->query('SELECT id FROM institutions WHERE id=? FOR UPDATE','i',$this->tenant)->get_result();
            $row=$operation();
            if (!$this->audit->record([
                'institution_id'=>$this->tenant,'actor_user_id'=>$this->actor,
                'action_code'=>$action,'module'=>'exam',
                'target_type'=>$target,'target_id'=>$row['id'],
                'summary'=>ucfirst(str_replace('_',' ',$target)).' '.$row['change'].'.','metadata'=>$row,
            ])) throw new RuntimeException('Required audit record unavailable.');
            if (!$this->conn->commit()) throw new RuntimeException('Commit failed.');
            return $row;
        } catch (Throwable $error) {
            $this->conn->rollback();
            throw $error;
        }
    }
}
