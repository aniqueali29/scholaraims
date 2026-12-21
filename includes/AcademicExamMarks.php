<?php
declare(strict_types=1);

/** Private per-sitting marks. No result is published by this service. */
trait AcademicExamMarks
{
    private function sheetContext(int $id,bool $verify,bool $lock,?string $permission=null,array $selected=[],?array $paper=null): array
    {
        $permission ??= $verify?'exam_marks_verify':'exam_marks_enter';
        $this->authorize('academic_policy_assign');
        $this->authorize('exam_results');
        $this->authorize($permission);
        return $this->loadSheet($id,$lock,$permission,$selected,$paper ?? $this->boundPaper($id,$lock));
    }

    private function loadSheet(int $id,bool $lock,string $permission,array $selected,array $paper): array
    {
        $filter='';
        if ($selected) {
            $wanted=array_fill_keys($selected,true);
            $paper['binding']['roster']=array_values(array_filter($paper['binding']['roster'],
                static fn($member)=>isset($wanted[$member['candidate_id']])));
            if (count($paper['binding']['roster'])!==count($selected)) throw new DomainException('Select distinct candidates on this roster.');
            $filter=' AND a.candidate_id IN ('.implode(',',array_fill(0,count($selected),'?')).')';
        }
        $evidence=$this->calculateEvidence($id,$lock,$paper,true);
        if ($lock && $permission!=='exam_publish') {
            $authority=$this->cycleAuthority($paper['cycle_id']);
            if (in_array($authority['mode'],['paused','pending','scheduled'],true)) {
                throw new DomainException('This cycle is paused or awaiting activation.');
            }
            if ($authority['mode']==='managed' && !hash_equals($authority['scope_digest'],
                $this->releaseBinding($paper['cycle_id'],true)['digest'])) {
                throw new DomainException('The approved cycle changed. Pause and review it before editing.');
            }
        }
        $b=$paper['binding'];
        if ($b['evaluator']!==ExamEvaluator::VERSION) throw new DomainException('The pinned evaluator is unavailable.');
        $suffix=$lock?' FOR UPDATE':'';
        $latest=$this->currentEntries($id,$evidence,$lock,$selected);
        $attempts=$this->query("SELECT a.id AS attempt_id,a.candidate_id,a.current_revision,r.id AS revision_id,
            r.result_json,r.digest,r.state,r.marker_id,r.actor_id,r.entry_decision_id,r.previous_digest,
            EXISTS(SELECT 1 FROM exam_result_revisions prior WHERE prior.institution_id=a.institution_id
                AND prior.attempt_id=a.id AND prior.marker_id=?) AS contributed
            FROM exam_attempts a LEFT JOIN exam_result_revisions r ON r.institution_id=a.institution_id
            AND r.attempt_id=a.id AND r.revision=a.current_revision
            WHERE a.institution_id=? AND a.paper_id=? AND a.roster_revision=1 AND a.attempt_no=1".$filter.$suffix,
            'iii'.str_repeat('i',count($selected)),$this->actor,$this->tenant,$id,...$selected)->get_result()->fetch_all(MYSQLI_ASSOC);
        $attempts=array_column($attempts,null,'candidate_id');
        $members=[];
        foreach ($b['roster'] as $person) {
            $cid=$person['candidate_id'];
            $a=$attempts[$cid] ?? null;
            $result=null;
            if ($a) {
                if (!$a['result_json'] || !hash_equals($a['digest'],hash('sha256',$a['result_json']))) {
                    throw new DomainException('The current result revision could not be verified.');
                }
                $result=json_decode($a['result_json'],true,24,JSON_THROW_ON_ERROR);
                $metadata=['paper_digest'=>$paper['digest'],'candidate_id'=>$cid,'revision'=>$a['current_revision'],
                    'state'=>$a['state'],'actor_id'=>$a['actor_id'],'marker_id'=>$a['marker_id'],
                    'entry_decision_id'=>$a['entry_decision_id'],'previous_digest'=>$a['previous_digest']];
                if (array_diff_assoc($metadata,$result)) throw new DomainException('The result binding is inconsistent.');
            }
            $members[$cid]=['candidate_id'=>$cid,...$latest[$cid],
                'learning'=>array_map(static fn($item)=>$item['mark'],$person['learning'] ?? []),
                'revision'=>$a['current_revision'] ?? 0,'revision_id'=>$a['revision_id'] ?? null,
                'attempt_id'=>$a['attempt_id'] ?? null,'digest'=>$a['digest'] ?? '',
                'contributed'=>(bool)($a['contributed'] ?? false),'state'=>$a['state'] ?? 'empty','result'=>$result];
        }
        $scoring=ExamEligibility::scoring($b['policy']);
        if (isset($b['policy']['grace_pool'])) $scoring['grace']['limit']=0;
        return ['paper_digest'=>$paper['digest'],'policy'=>$scoring,'members'=>$members];
    }

    public function markSheet(int $id,bool $verify): array
    {
        if (!$this->conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException('Mark sheet unavailable.');
        }
        try {
            $sheet=$this->sheetContext($id,$verify,false);
            $sheet['members']=array_values($sheet['members']);
            return $sheet;
        } finally { $this->conn->rollback(); }
    }

    public function markHistory(int $id,int $candidate,bool $verify): array
    {
        $this->authorize('academic_policy_assign');
        $this->authorize('exam_results');
        $this->authorize($verify?'exam_marks_verify':'exam_marks_enter');
        $paper=$this->boundPaper($id);
        if ($paper['state']!=='frozen' || !in_array($candidate,array_column($paper['binding']['roster'],'candidate_id'),true)) {
            throw new DomainException('Candidate unavailable.');
        }
        $rows=$this->query('SELECT r.*,a.current_revision FROM exam_attempts a
            JOIN exam_result_revisions r ON r.institution_id=a.institution_id AND r.attempt_id=a.id
            WHERE a.institution_id=? AND a.paper_id=? AND a.candidate_id=? AND a.roster_revision=1 AND a.attempt_no=1
            ORDER BY r.revision','iii',$this->tenant,$id,$candidate)->get_result();
        $history=[];
        $previous='';
        while ($row=$rows->fetch_assoc()) {
            $result=json_decode($row['result_json'],true,24,JSON_THROW_ON_ERROR);
            if (!hash_equals($row['digest'],hash('sha256',$row['result_json'])) || $previous!==$row['previous_digest']
                || $row['revision']!==count($history)+1 || $result['paper_digest']!==$paper['digest']
                || $result['candidate_id']!==$candidate || $result['previous_digest']!==$previous
                || $result['revision']!==$row['revision'] || $result['actor_id']!==$row['actor_id']
                || $result['state']!==$row['state'] || $result['marker_id']!==$row['marker_id']
                || $result['entry_decision_id']!==$row['entry_decision_id']) {
                throw new DomainException('The mark history could not be verified.');
            }
            $previous=$row['digest'];
            $current=$row['current_revision'];
            $history[]=$result+['recorded_at'=>$row['recorded_at']];
        }
        if (!$history || count($history)!==$current) throw new DomainException('Incomplete mark history.');
        return array_reverse($history);
    }

    private static function gradeEntry(array $policy,array $input,bool $submit): array
    {
        $marks=$input['marks'] ?? null;
        $kind=$input['kind'] ?? '';
        $hold=trim($input['hold'] ?? '');
        if (!is_array($marks) || !in_array($kind,['marks','absent'],true) || mb_strlen($hold)>500) {
            throw new InvalidArgumentException('Choose marks or absent and use at most 500 characters for a hold.');
        }
        if ($kind==='absent') {
            if ($marks) throw new InvalidArgumentException('Absent candidates cannot have marks.');
            $score=['status'=>'absent','grade'=>null,'final_percentage'=>null,'grace_awarded'=>'0.00',
                'missing'=>[],'failed_minima'=>[]];
        } else {
            $score=ExamEvaluator::evaluateScore($policy,$marks);
            if ($submit && $score['missing']) throw new InvalidArgumentException('Complete all components before submission.');
            if ($score['status']==='fail' && bccomp($score['final_percentage'],(string)$policy['pass_pct'],4)>=0) {
                $score['rounding_note']='The exact score is below the pass mark. The displayed percentage is rounded.';
            }
        }
        return ['kind'=>$kind,'marks'=>$marks,'hold'=>$hold,'score'=>$score];
    }

    private function prepareMarkChange(array $sheet,array $input,string $action): array
    {
        $cid=$input['candidate_id'] ?? null;
        if (!is_int($cid) || !isset($sheet['members'][$cid])) throw new DomainException('Select a candidate on this roster.');
        $m=$sheet['members'][$cid];
        $verify=in_array($action,['verified','returned'],true);
        $allowed=['candidate_id','revision','entry_id','digest',...($verify?['reason']:($action==='amend'?['reason','kind','marks','hold']:['kind','marks','hold']))];
        if (array_diff(array_keys($input),$allowed)) throw new InvalidArgumentException('Unexpected mark fields.');
        $request=hash('sha256',self::canonical([$this->actor,$action,$input,$sheet['paper_digest']]));
        if (($m['result']['request'] ?? null)===$request) return [];
        if (($input['revision'] ?? null)!==$m['revision'] || ($input['digest'] ?? null)!==$m['digest']) {
            throw new DomainException('The mark sheet changed. Reopen it before saving.');
        }
        if ($action!=='returned' && ($m['entry']!=='eligible' || ($input['entry_id'] ?? null)!==$m['entry_id'])) {
            throw new DomainException('Eligibility is missing, changed or blocked. Reassess the candidate first.');
        }
        $reason='';
        $amendment=$m['result']['amendment'] ?? null;
        if ($action==='amend') {
            $this->authorize('exam_amend');
            if ($m['state']!=='verified' && !($m['state']==='returned' && $amendment)) {
                throw new DomainException('Only verified marks or returned corrections can be amended.');
            }
            $reason=trim($input['reason'] ?? '');
            if (!$reason || mb_strlen($reason)>500) throw new InvalidArgumentException('Enter a correction reason.');
            $amendment=['source_revision'=>$m['revision_id'],'reason'=>$reason,'requested_by'=>$this->actor];
        } elseif (!$verify && $amendment) throw new DomainException('Resubmit through corrections.');
        if ($verify) {
            $old=$m['result'];
            if ($m['state']!=='submitted' || $m['contributed']) throw new DomainException('A different reviewer must check submitted marks.');
            if ($action==='verified' && $old['entry_decision_id']!==$m['entry_id']) throw new DomainException('Return this submission for a new eligibility check.');
            $reason=trim($input['reason'] ?? '');
            if (!$reason || mb_strlen($reason)>500) throw new InvalidArgumentException('Enter a review reason of up to 500 characters.');
            $graded=self::gradeEntry($sheet['policy'],$old,true);
            if (self::canonical($graded['score'])!==self::canonical($old['score'])) throw new DomainException('Stored score cannot be reproduced.');
        } else {
            if (!$amendment && !in_array($m['state'],['empty','draft','returned'],true)) throw new DomainException('Submitted or verified marks are locked.');
            $graded=self::gradeEntry($sheet['policy'],$input,$action!=='draft');
            if ($graded['hold']!==($m['result']['hold'] ?? '')) $this->authorize('exam_hold_manage');
            if ($action==='amend' && $m['state']==='verified' && $m['entry_id']===$m['result']['entry_decision_id']
                && self::canonical($graded)===self::canonical(array_intersect_key($m['result'],$graded))) {
                throw new DomainException('Change a score, attendance or hold before submitting a correction.');
            }
        }
        if ($graded['kind']==='marks') {
            foreach ($m['learning'] as $key=>$points) {
                if ((string)($graded['marks'][$key] ?? '')!==$points) throw new DomainException('Use the approved learning mark for '.$key.'.');
            }
        }
        return $graded+['candidate_id'=>$cid,'revision'=>$m['revision']+1,'previous_digest'=>$m['digest'],
            'entry_decision_id'=>$verify?$old['entry_decision_id']:$m['entry_id'],'paper_digest'=>$sheet['paper_digest'],
            'state'=>$action==='amend'?'submitted':$action,'amendment'=>$amendment,'reason'=>$reason,'actor_id'=>$this->actor,'marker_id'=>$verify?$old['marker_id']:$this->actor,
            'request'=>$request];
    }

    public function writeMarks(int $id,string $action,array $entries): array
    {
        return $this->saveMarkBatch($id,$action,$entries,null);
    }

    private function saveMarkBatch(int $id,string $action,array $entries,?int $window): array
    {
        if (!in_array($action,['draft','submitted','verified','returned','amend'],true) || !array_is_list($entries)
            || !$entries || count($entries)>100) throw new InvalidArgumentException('Choose a valid action and 1–100 candidates.');
        $drafts=[];
        $summary=$this->examTransaction(function() use($id,$action,$entries,$window,&$drafts) {
            $selected=[];
            foreach ($entries as $entry) {
                if (!is_int($entry['candidate_id'] ?? null)) throw new DomainException('Select a candidate on this roster.');
                $selected[]=$entry['candidate_id'];
            }
            if (count(array_unique($selected))!==count($selected)) throw new InvalidArgumentException('A candidate was entered twice.');
            if ($window===null) {
                $sheet=$this->sheetContext($id,in_array($action,['verified','returned'],true),true,null,$selected);
            } else {
                if (!in_array($action,['draft','submitted'],true)) throw new DomainException('Only entry and submission are available.');
                $paper=$this->assignedPaper($id,$window,true);
                $sheet=$this->loadSheet($id,true,'exam_marks_enter',$selected,$paper);
            }
            if ($this->examPending($id)) throw new DomainException('Wait until the scheduled exam ends before recording or verifying marks.');
            $pending=[];
            foreach ($entries as $input) {
                if ($window!==null) {
                    if (array_key_exists('hold',$input)) throw new DomainException('Hold changes require review.');
                    $input['hold']=$sheet['members'][$input['candidate_id']]['result']['hold'] ?? '';
                }
                $row=$this->prepareMarkChange($sheet,$input,$action);
                $cid=$input['candidate_id'];
                $pending[$cid]=$row;
                if ($action==='draft' && $window===null) {
                    $member=$sheet['members'][$cid];
                    $drafts[]=['candidate_id'=>$cid,'result'=>$row ?: $member['result'],
                        'digest'=>$row ? hash('sha256',self::canonical($row)) : $member['digest']];
                }
            }
            $changed=[];
            $pending=array_filter($pending);
            if ($pending) {
                $new=[];
                foreach ($pending as $cid=>$row) {
                    if (!$sheet['members'][$cid]['attempt_id']) array_push($new,$this->tenant,$id,$cid);
                }
                if ($new) {
                    $values=implode(',',array_fill(0,intdiv(count($new),3),'(?,?,?)'));
                    $this->query('INSERT INTO exam_attempts(institution_id,paper_id,candidate_id) VALUES '.$values,
                        str_repeat('i',count($new)),...$new);
                }
                $in=implode(',',array_fill(0,count($pending),'?'));
                $attempts=$this->query("SELECT id,candidate_id,current_revision FROM exam_attempts
                    WHERE institution_id=? AND paper_id=? AND roster_revision=1 AND attempt_no=1
                    AND candidate_id IN ($in) FOR UPDATE",'ii'.str_repeat('i',count($pending)),
                    $this->tenant,$id,...array_keys($pending))->get_result()->fetch_all(MYSQLI_ASSOC);
                if (count($attempts)!==count($pending)) throw new DomainException('One or more attempts are unavailable.');
                $revisions=[];
                $expected=[];
                foreach ($attempts as $attempt) {
                    $cid=$attempt['candidate_id'];
                    $row=$pending[$cid];
                    if ($attempt['current_revision']!==$row['revision']-1) throw new DomainException('A newer revision already exists.');
                    $json=self::canonical($row);
                    $changed[$cid]=hash('sha256',$json);
                    array_push($revisions,$this->tenant,$attempt['id'],$row['revision'],$row['entry_decision_id'],$row['previous_digest'],
                        $row['state'],$this->actor,$row['marker_id'],$json,$changed[$cid]);
                    array_push($expected,$attempt['id'],$attempt['current_revision']);
                }
                $values=implode(',',array_fill(0,count($pending),'(?,?,?,?,?,?,?,?,?,?)'));
                $this->query('INSERT INTO exam_result_revisions(institution_id,attempt_id,revision,entry_decision_id,previous_digest,
                    state,actor_id,marker_id,result_json,digest) VALUES '.$values,str_repeat('iiiissiiss',count($pending)),...$revisions);
                $pairs=implode(',',array_fill(0,count($pending),'(?,?)'));
                $updated=$this->query("UPDATE exam_attempts SET current_revision=current_revision+1
                    WHERE institution_id=? AND paper_id=? AND (id,current_revision) IN ($pairs)",
                    'ii'.str_repeat('ii',count($pending)),$this->tenant,$id,...$expected);
                if ($updated->affected_rows!==count($pending)) throw new DomainException('A newer revision already exists.');
            }
            if ($window!==null) $this->checkOpenWindow($id,$window,true);
            return ($window===null ? [] : ['window_id'=>$window])+['id'=>$id,'change'=>$action,'count'=>count($changed),'batch_digest'=>hash('sha256',self::canonical($changed))];
        },'EXAM_MARKS_CHANGED','exam_paper');
        // Return the committed revisions only to the marker. Keep marks out of audit metadata.
        return $window===null && $action==='draft' ? $summary+['drafts'=>$drafts] : $summary;
    }
}
