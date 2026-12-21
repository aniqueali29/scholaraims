<?php
declare(strict_types=1);

/** Applies only to frozen papers. Applicant registration cards have a separate lifecycle. */
trait AcademicExamPermits
{
    private function permitControl(array $paper,bool $lock): array
    {
        $row=$this->query('SELECT revision,state,actor_id,reason,paper_digest,recorded_at FROM exam_permit_controls
            WHERE institution_id=? AND paper_id=? ORDER BY revision DESC LIMIT 1'.($lock?' FOR UPDATE':''),
            'ii',$this->tenant,$paper['id'])->get_result()->fetch_assoc();
        if ($paper['state']!=='frozen' || ($row && !hash_equals($row['paper_digest'],$paper['digest']))) {
            throw new DomainException('Permits require the original frozen paper.');
        }
        return $row ?: ['revision'=>0,'state'=>'off'];
    }

    public function controlPermits(int $id,int $revision,string $digest,string $state,string $reason): array
    {
        return $this->policyChange(function() use($id,$revision,$digest,$state,$reason) {
            $this->authorize('exam_results');
            $this->authorize('exam_permit_issue');
            if ($state!=='pending') $this->authorize('academic_policy_activate');
            $paper=$this->boundPaper($id,true);
            $current=$this->permitControl($paper,true);
            $reason=trim($reason);
            if (!$reason || mb_strlen($reason)>500) throw new InvalidArgumentException('Give a reason of up to 500 characters.');
            if (!hash_equals($paper['digest'],$digest)) throw new DomainException('The paper has changed.');
            if ($revision+1===$current['revision'] && $current['actor_id']===$this->actor
                && $current['state']===$state && $current['reason']===$reason) return ['id'=>$id,'change'=>$state,'revision'=>$revision+1];
            $allowed=match($current['state']) {
                'pending'=>['active','stopped'],
                'active'=>['stopped'],
                default=>['pending'],
            };
            if ($current['revision']!==$revision || !in_array($state,$allowed,true)
                || ($state==='active' && $current['actor_id']===$this->actor)) {
                throw new DomainException('Refresh the register. Activation requires a different approver.');
            }
            if ($state==='active') $this->checkReleaseRequester($current['actor_id'],'exam_permit_issue');
            $this->query('INSERT INTO exam_permit_controls(institution_id,cycle_id,paper_id,revision,state,actor_id,reason,paper_digest)
                VALUES(?,?,?,?,?,?,?,?)','iiiisiss',$this->tenant,$paper['cycle_id'],$id,$revision+1,$state,$this->actor,$reason,$digest);
            return ['id'=>$id,'change'=>$state,'revision'=>$revision+1];
        },'EXAM_PERMIT_CHANGED','exam_paper');
    }

    private function permitContext(int $id,bool $lock): array
    {
        $paper=$this->boundPaper($id,$lock);
        $evidence=$this->assessPaper($id,$lock,'exam_permit_issue',$paper);
        return $this->permitStates($paper,$this->currentEntries($id,$evidence,$lock),$lock);
    }

    private function permitStates(array $paper,array $entries,bool $lock): array
    {
        $id=$paper['id'];
        $control=$this->permitControl($paper,$lock);
        $events=$this->query('SELECT candidate_id,control_revision,revision,entry_decision_id,serial,action,actor_id,reason,recorded_at
            FROM exam_permits WHERE institution_id=? AND paper_id=? ORDER BY candidate_id,revision DESC'.($lock?' FOR UPDATE':''),
            'ii',$this->tenant,$id)->get_result();
        $history=[];
        while ($event=$events->fetch_assoc()) $history[$event['candidate_id']][]=$event;
        $members=[];
        $validSerials=[];
        foreach ($entries as $cid=>$entry) {
            $last=$history[$cid][0] ?? null;
            $state=match(true) {
                !$last=>'unissued',
                $last['action']==='revoke'=>'revoked',
                $control['state']!=='active'=>'suspended',
                $entry['entry']!=='eligible' || $last['entry_decision_id']!==$entry['entry_id']
                    || $last['control_revision']!==$control['revision']=>'review',
                default=>'valid',
            };
            if ($state==='valid') {
                if (!$last['serial'] || isset($validSerials[$last['serial']])) {
                    throw new DomainException('Permit serial conflict. Stop issuance and reconcile the register.');
                }
                $validSerials[$last['serial']]=true;
            }
            $members[$cid]=$entry+['candidate_id'=>$cid,'state'=>$state,'revision'=>$last['revision'] ?? 0,
                'serial'=>$last['serial'] ?? null,'history'=>$history[$cid] ?? []];
        }
        return ['control'=>$control,'members'=>$members,'paper_digest'=>$paper['digest']];
    }

    public function permitRegister(int $id): array
    {
        if (!$this->conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException('Permit register unavailable.');
        }
        try {
            $report=$this->permitContext($id,false);
            $report['members']=array_values($report['members']);
            return $report;
        } finally { $this->conn->rollback(); }
    }

    public function changePermits(int $id,int $control,string $action,array $rows,string $reason,string $key): array
    {
        $reason=trim($reason);
        if (!in_array($action,['issue','reprint','revoke','replace'],true) || !$rows || !array_is_list($rows)
            || count($rows)>100 || !$reason || mb_strlen($reason)>500 || !preg_match('/^[a-f0-9]{32}$/D',$key)) {
            throw new InvalidArgumentException('Select 1–100 candidates and provide a reason for the permit action.');
        }
        $serials=[];
        $event=$this->policyChange(function() use(&$serials,$id,$control,$action,$rows,$reason,$key) {
            $context=$this->permitContext($id,true);
            if ($context['control']['revision']!==$control || ($context['control']['state']!=='active' && $action!=='revoke')) {
                throw new DomainException('Permit issuance is inactive or has changed.');
            }
            $hash=hash('sha256',self::canonical([$this->actor,$id,$control,$action,$rows,$reason]));
            $prior=$this->query('SELECT candidate_id,revision,request_hash FROM exam_permits WHERE institution_id=? AND request_key=? FOR UPDATE',
                'is',$this->tenant,$key)->get_result()->fetch_all(MYSQLI_ASSOC);
            if ($prior && (count($prior)!==count($rows) || !hash_equals($prior[0]['request_hash'],$hash))) {
                throw new DomainException('The permit request key was already used.');
            }
            $saved=array_column($prior,'revision','candidate_id');
            foreach ($rows as $row) {
                $cid=$row['candidate_id'] ?? null;
                if (!is_int($cid) || !isset($context['members'][$cid]) || isset($serials[$cid])) {
                    throw new DomainException('Choose distinct candidates from this paper.');
                }
                $member=$context['members'][$cid];
                $rev=$member['revision'];
                if ($prior) {
                    if (($saved[$cid] ?? null)!==$rev || ($action!=='revoke' && $member['state']!=='valid')) {
                        throw new DomainException('Permit no longer current. Refresh the register.');
                    }
                    $serials[$cid]=$member['serial'];
                    continue;
                }
                $allowed=match($action) {
                    'issue'=>['unissued'],
                    'reprint'=>['valid'],
                    'revoke'=>['valid','review','suspended'],
                    'replace'=>['revoked','review','valid'],
                };
                if (!in_array($member['state'],$allowed,true) || ($row['revision'] ?? null)!==$rev
                    || ($action!=='revoke' && ($member['entry']!=='eligible' || ($row['entry_id'] ?? null)!==$member['entry_id']))) {
                    throw new DomainException('Permit or eligibility changed. Review the register before continuing.');
                }
                $serial=in_array($action,['issue','replace'],true)
                    ? "EP-$this->tenant-$id-$cid-".($rev+1) : $member['serial'];
                $entry=$action==='revoke'?$member['history'][0]['entry_decision_id']:$member['entry_id'];
                $this->query('INSERT INTO exam_permits(institution_id,paper_id,candidate_id,control_revision,entry_decision_id,
                    revision,serial,action,actor_id,reason,request_key,request_hash) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',
                    'iiiiiississs',$this->tenant,$id,$cid,$control,$entry,$rev+1,$serial,$action,$this->actor,$reason,$key,$hash);
                $serials[$cid]=$serial;
            }
            return ['id'=>$id,'change'=>$action,'count'=>count($serials),'request_hash'=>$hash];
        },'EXAM_PERMIT_CHANGED','exam_paper');
        return $event+['serials'=>$serials];
    }
}
