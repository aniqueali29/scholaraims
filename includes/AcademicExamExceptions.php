<?php
declare(strict_types=1);

trait AcademicExamExceptions
{
    private function exceptionRows(int $id,bool $lock): array
    {
        $rows=$this->query("SELECT e.*,d.actor_id AS entry_actor FROM exam_entry_exceptions e
            JOIN academic_decisions d ON d.institution_id=e.institution_id AND d.id=e.source_decision_id
                AND d.paper_id=e.paper_id AND d.candidate_id=e.candidate_id AND d.stage='entry'
            WHERE e.institution_id=? AND e.paper_id=? AND e.roster_revision=1 ORDER BY e.id DESC".($lock?' FOR UPDATE':''),
            'ii',$this->tenant,$id)->get_result();
        $all=[];
        while ($row=$rows->fetch_assoc()) $all[$row['candidate_id']][$row['rule_key']] ??= $row;
        return $all;
    }

    private static function applyExceptions(array $raw,array $keys,array $requests,string $today): array
    {
        $digest=hash('sha256',self::canonical($raw));
        $decision=$raw['decision'];
        $applied=[];
        foreach ($decision['checks'] as &$check) {
            $key=$check['gate']==='fee'?'fee-'.$check['item']:$check['gate'];
            $e=$requests[$key] ?? null;
            if ($check['outcome']!=='block' || !in_array($key,$keys,true) || !$e || $e['state']!=='approved'
                || $e['revoked_by'] || $e['expires_on']<$today || !hash_equals($e['evidence_digest'],$digest)
                || !$e['reviewed_by'] || in_array($e['reviewed_by'],[$e['requested_by'],$e['entry_actor']],true)) continue;
            $check['outcome']='waived';
            $check['exception_id']=$e['id'];
            $check['expires_on']=$e['expires_on'];
            $applied[]=$e['id'];
        }
        unset($check);
        if (!$applied) return $raw;
        $raw['underlying']=$raw['decision'];
        $states=array_column($decision['checks'],'outcome');
        $decision['status']=in_array('block',$states,true)?'blocked':(in_array('review',$states,true)?'review':'eligible');
        $raw['decision']=$decision;
        return $raw;
    }

    public function exceptions(int $id,int $candidate,bool $lock=false): array
    {
        $report=$this->assessPaper($id,$lock);
        $raw=$report['rows'][$candidate] ?? null;
        if (!$raw) throw new DomainException('Candidate unavailable.');
        $current=$this->currentEntries($id,$report,$lock)[$candidate];
        if (isset($raw['underlying'])) {
            $raw['decision']=$raw['underlying'];
            unset($raw['underlying']);
        }
        $digest=hash('sha256',self::canonical($raw));
        $paper=$this->boundPaper($id,$lock);
        $keys=$paper['binding']['policy']['eligibility']['waivable'] ?? [];
        $today=(new DateTimeImmutable('now',new DateTimeZone($paper['binding']['cycle']['timezone'])))->format('Y-m-d');
        $requests=$this->exceptionRows($id,$lock)[$candidate] ?? [];
        $items=[];
        foreach ($raw['decision']['checks'] as $check) {
            $key=$check['gate']==='fee'?'fee-'.$check['item']:$check['gate'];
            if (!in_array($key,$keys,true)) continue;
            $e=$requests[$key] ?? null;
            $state=match(true) {
                !$e=>'none',
                $e['revoked_by']!==null=>'revoked',
                $e['state']==='rejected'=>'rejected',
                $e['expires_on']<$today=>'expired',
                !hash_equals($e['evidence_digest'],$digest)=>'stale',
                $e['state']==='pending' && $e['source_decision_id']!==$current['entry_id']=>'stale',
                default=>$e['state'],
            };
            $items[]=['key'=>$key,'reason'=>$check['reason'],'state'=>$state,'request'=>$e,
                'can_request'=>$report['ready'] && $current['entry']==='blocked' && $check['outcome']==='block'
                    && $raw['facts']['admission_verified'] && !in_array($state,['pending','approved'],true)];
        }
        return ['items'=>$items,'digest'=>$digest,'entry_id'=>$current['entry_id'],'today'=>$today];
    }

    public function changeException(int $id,int $candidate,string $key,string $action,array $input): array
    {
        return $this->policyChange(function() use($id,$candidate,$key,$action,$input) {
            if ($action!=='request') $this->authorize('exam_exception_approve');
            $details=$this->exceptions($id,$candidate,true);
            $item=array_column($details['items'],null,'key')[$key] ?? null;
            $e=$item['request'] ?? null;
            if (!$item || ($input['expected'] ?? null)!==($e['id'] ?? 0)
                || ($input['digest'] ?? null)!==$details['digest'] || ($input['entry_id'] ?? null)!==$details['entry_id']) {
                throw new DomainException('Evidence or request changed. Reopen exceptions.');
            }
            $reason=trim($input['reason'] ?? '');
            if (!$reason || mb_strlen($reason)>500) throw new InvalidArgumentException('Provide a reason of up to 500 characters.');
            if ($action==='request') {
                if (!$item['can_request']) throw new DomainException('Record the current blocked decision for a waivable requirement first.');
                $expires=self::policyDay($input['expires_on'] ?? null);
                $reference=trim($input['reference'] ?? '');
                if (!$reference || mb_strlen($reference)>120 || $expires<$details['today']) {
                    throw new InvalidArgumentException('Provide a supporting document reference and an expiry date from today onward.');
                }
                $request=$this->query('INSERT INTO exam_entry_exceptions(institution_id,paper_id,candidate_id,rule_key,
                    evidence_digest,source_decision_id,expires_on,requested_by,justification,evidence_reference)
                    VALUES(?,?,?,?,?,?,?,?,?,?)','iiissisiss',$this->tenant,$id,$candidate,$key,$details['digest'],
                    $details['entry_id'],$expires,$this->actor,$reason,$reference)->insert_id;
            } elseif ($action==='revoke' && $item['state']==='approved') {
                $request=$e['id'];
                $this->query('UPDATE exam_entry_exceptions SET revoked_by=?,revoked_at=NOW(),revoke_reason=?
                    WHERE institution_id=? AND id=? AND revoked_by IS NULL','isii',$this->actor,$reason,$this->tenant,$request);
            } elseif (in_array($action,['approved','rejected'],true) && $item['state']==='pending') {
                $request=$e['id'];
                if (in_array($this->actor,[$e['requested_by'],$e['entry_actor']],true)
                    || $this->query('SELECT 1 FROM exam_attempts a JOIN exam_result_revisions r
                        ON r.institution_id=a.institution_id AND r.attempt_id=a.id WHERE a.institution_id=? AND a.paper_id=?
                        AND a.candidate_id=? AND r.marker_id=? LIMIT 1','iiii',$this->tenant,$id,$candidate,$this->actor)->get_result()->num_rows) {
                    throw new DomainException('An independent reviewer must decide this request.');
                }
                if ($action==='approved') $this->checkReleaseRequester($e['requested_by'],'exam_eligibility');
                $this->query("UPDATE exam_entry_exceptions SET state=?,reviewed_by=?,reviewed_at=NOW(),review_reason=?
                    WHERE institution_id=? AND id=? AND state='pending'",'sisii',$action,$this->actor,$reason,$this->tenant,$request);
            } else throw new DomainException('This exception action is unavailable.');
            return ['id'=>$id,'change'=>$action,'request_id'=>$request,'digest'=>$details['digest']];
        },'EXAM_EXCEPTION_CHANGED','exam_paper');
    }
}
