<?php
declare(strict_types=1);

/** Scheduled comparisons only. No writes to marks, results or published decisions. */
trait AcademicPolicyPilots
{
    private function pilotSnapshot(array $scope,array $report,bool $review=false): array
    {
        $plans=$this->assignmentRows();
        $winner=AcademicPolicyScope::resolve($plans,$scope,$scope['starts_on']);
        if (!$winner || !$report['compared'] || !$scope['ends_before'] || (!$review && $scope['starts_on']<date('Y-m-d'))) {
            throw new DomainException('Run a new comparison for today or a future date with matching results and a session end.');
        }
        // Stop before the next matching plan boundary, including future overrides.
        foreach ($plans as $row) {
            foreach (AcademicPolicyScope::FIELDS as $key) {
                if ($row[$key] && (int)$row[$key]!==$scope[$key]) continue 2;
            }
            foreach (['starts_on','ends_before'] as $field) {
                if ($row[$field]>$scope['starts_on'] && $row[$field]<$scope['ends_before']) $scope['ends_before']=$row[$field];
            }
        }
        $v=$this->approvedTemplate($winner['version_id']);
        unset($report['details'],$report['paging']);
        return ['institution'=>$this->tenant,'scope'=>$scope,'assignment'=>$winner['id'],'version'=>$v['id'],
            'label'=>$v['code'].' v'.$v['version_no'],'evaluator'=>$v['evaluator'],'timezone'=>date_default_timezone_get(),
            'policy'=>json_decode($v['definition_json'],true,16,JSON_THROW_ON_ERROR),'summary'=>$report];
    }

    private function pilotRows(int $id=0): array
    {
        $result=$this->query("SELECT p.*, maker.name AS requester_name, reviewer.name AS reviewer_name, stopper.name AS stopper_name
            FROM academic_policy_pilots p
            LEFT JOIN users maker ON maker.institution_id=p.institution_id AND maker.id=p.requested_by
            LEFT JOIN users reviewer ON reviewer.institution_id=p.institution_id AND reviewer.id=p.reviewed_by
            LEFT JOIN users stopper ON stopper.institution_id=p.institution_id AND stopper.id=p.stopped_by
            WHERE p.institution_id=? AND (?=0 OR p.id=?) ORDER BY p.id DESC",
            'iii',$this->tenant,$id,$id)->get_result();
        $rows=[];
        while ($row=$result->fetch_assoc()) {
            $snap=json_decode($row['snapshot_json'],true,32,JSON_THROW_ON_ERROR);
            if (!hash_equals($row['digest'],hash('sha256',$row['snapshot_json'])) || $snap['institution']!==$this->tenant
                || $snap['version']!==$row['version_id'] || array_diff_assoc($snap['scope'],$row)) {
                throw new DomainException('Pilot snapshot mismatch.');
            }
            $today=(new DateTimeImmutable('now',new DateTimeZone($snap['timezone'])))->format('Y-m-d');
            $row['phase']=$row['state']==='approved'
                ? ($today<$row['starts_on']?'scheduled':($today>=$row['ends_before']?'ended':'active')) :($row['state']==='pending' && $today>=$row['ends_before']?'expired':$row['state']);
            unset($row['snapshot_json'],$snap['summary']['evidence']);
            $rows[]=$row+['snapshot'=>$snap];
        }
        return $rows;
    }

    public function pilots(): array
    {
        $this->authorize('academic_policy_assign');
        $this->authorize('exam_results');
        return $this->pilotRows();
    }

    private function checkedPilot(array $scope,string $digest,bool $review=false): array
    {
        $scope=$this->scopeInput($scope,true,true);
        $snap=$this->pilotSnapshot($scope,$this->compareResults(0,$scope),$review);
        if (!hash_equals(hash('sha256',self::canonical($snap)),$digest)) {
            throw new DomainException('Results or assignments changed. Run a fresh comparison and submit it for review.');
        }
        return $snap;
    }

    public function requestPilot(array $input,string $digest): array
    {
        return $this->assignmentChange(function() use($input,$digest) {
            $this->authorize('exam_results');
            $snap=$this->checkedPilot($input,$digest);
            $s=$snap['scope'];
            $existing=$this->query("SELECT id FROM academic_policy_pilots WHERE institution_id=? AND technology_id=?
                AND session_id=? AND subject_id=? AND state IN ('pending','approved') AND starts_on<? AND ends_before>?",
                'iiiiss',$this->tenant,$s['technology_id'],$s['session_id'],$s['subject_id'],$s['ends_before'],$s['starts_on']);
            if ($existing->get_result()->num_rows) throw new DomainException('An overlapping pilot already exists. Review it in Policy pilots.');
            $stmt=$this->query('INSERT INTO academic_policy_pilots
                (institution_id,version_id,technology_id,session_id,subject_id,starts_on,ends_before,snapshot_json,digest,requested_by)
                VALUES(?,?,?,?,?,?,?,?,?,?)','iiiiissssi',$this->tenant,$snap['version'],$s['technology_id'],$s['session_id'],
                $s['subject_id'],$s['starts_on'],$s['ends_before'],self::canonical($snap),$digest,$this->actor);
            return ['id'=>$stmt->insert_id,'change'=>'requested','digest'=>$digest];
        },true);
    }

    public function decidePilot(int $id,string $digest,string $decision,string $reason): array
    {
        return $this->assignmentChange(function() use($id,$digest,$decision,$reason) {
            $this->authorize('exam_results');
            $this->authorize('academic_policy_activate');
            $reason=trim($reason);
            if ($id<1 || $reason==='' || mb_strlen($reason)>500) throw new InvalidArgumentException('Enter a reason of up to 500 characters.');
            $row=$this->pilotRows($id)[0] ?? throw new DomainException('Pilot unavailable.');
            if (!hash_equals($row['digest'],$digest)) throw new DomainException('Refresh the pilot list.');
            if ($decision==='stopped' && in_array($row['phase'],['active','scheduled'],true)) {
                $this->query("UPDATE academic_policy_pilots SET state='stopped',stopped_by=?,stopped_at=UTC_TIMESTAMP(),stop_reason=?
                    WHERE institution_id=? AND id=? AND state='approved'",'isii',$this->actor,$reason,$this->tenant,$id);
            } else {
                if ($row['requested_by']==$this->actor || $row['state']!=='pending' || !in_array($decision,['approved','rejected'],true)) {
                    throw new DomainException('A different reviewer must decide a pending pilot.');
                }
                if ($decision==='approved') {
                    if ($row['phase']==='expired') throw new DomainException('The pilot window has ended. Request a new comparison.');
                    $this->checkReleaseRequester($row['requested_by'],'exam_results');
                    $this->checkedPilot($row['snapshot']['scope'],$digest,true);
                }
                $this->query("UPDATE academic_policy_pilots SET state=?,reviewed_by=?,reviewed_at=UTC_TIMESTAMP(),reason=?
                    WHERE institution_id=? AND id=? AND state='pending'",'sisii',$decision,$this->actor,$reason,$this->tenant,$id);
            }
            return ['id'=>$id,'change'=>$decision,'digest'=>$digest];
        },true);
    }

    public function runPilot(int $id,array $view=[]): array
    {
        if (!$this->conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException('Snapshot unavailable.');
        }
        try { return $this->comparePilot($id,$view); }
        finally { $this->conn->rollback(); }
    }

    private function comparePilot(int $id,array $view): array
    {
        $this->authorize('academic_policy_assign');
        $this->authorize('exam_results');
        if ($id<1) throw new DomainException('Select a pilot.');
        $row=$this->pilotRows($id)[0] ?? throw new DomainException('Pilot unavailable.');
        $snap=$row['snapshot'];
        if ($row['phase']!=='active' || $snap['evaluator']!==ExamEvaluator::VERSION) throw new DomainException('Pilot unavailable on this date.');
        $scope=$this->scopeInput($snap['scope'],true,false);
        $out=$this->compareResults($snap['version'],$scope,$snap,$view);
        unset($out['evidence']);
        return $out;
    }
}
