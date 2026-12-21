<?php
declare(strict_types=1);

/** A supplement never rewrites the original signed paper or the marks attached to it. */
trait AcademicExamRoster
{
    private function additionRows(array $paper,bool $approved,bool $lock): array
    {
        $rows=$this->query('SELECT * FROM exam_roster_additions WHERE institution_id=? AND cycle_id=? AND paper_id=?'.
            ($approved?" AND state='approved'":'').' ORDER BY id'.($lock?' FOR UPDATE':''),
            'iii',$this->tenant,$paper['cycle_id'],$paper['id'])->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as &$row) {
            $snapshot=json_decode($row['snapshot_json'],true,32,JSON_THROW_ON_ERROR);
            if (!hash_equals($row['digest'],hash('sha256',$row['snapshot_json'])) ||
                $snapshot['paper']!==$paper['id'] || $snapshot['digest']!==$paper['digest'] ||
                $snapshot['person']['admission_id']!==$row['admission_id'] || $snapshot['actor']!==$row['requested_by']
                || $snapshot['reason']!==$row['reason'] || ($row['state']==='approved' &&
                    (!$row['decided_by'] || $row['decided_by']===$row['requested_by']))) {
                throw new DomainException('The approved roster supplement could not be verified.');
            }
            $row['person']=$snapshot['person'];
            unset($row['snapshot_json']);
        }
        return $rows;
    }

    private function rosterBarrier(array $paper): string
    {
        if ($paper['state']!=='frozen') return 'Freeze the original roster first.';
        $cycle=$paper['cycle_id'];
        if (!in_array($this->cycleAuthority($cycle)['mode'],['shadow','cancelled','paused'],true)) {
            return 'Pause the cycle or cancel scheduled activation before adding candidates.';
        }
        if ($this->query("SELECT 1 FROM exam_publications WHERE institution_id=? AND cycle_id=? AND state IN ('pending','published') LIMIT 1",
            'ii',$this->tenant,$cycle)->get_result()->num_rows) return 'Publication review has started. This roster is closed.';
        $b=$paper['binding'];
        if ((new DateTimeImmutable('now',new DateTimeZone($b['cycle']['timezone'])))->format('Y-m-d')>$b['cycle']['reference_day']) {
            return 'The paper reference date has passed.';
        }
        return '';
    }

    private function additionalPeople(array $paper,bool $lock): array
    {
        if ($blocked=$this->rosterBarrier($paper)) throw new DomainException($blocked);
        $b=$paper['binding'];
        $c=$b['cycle'];
        $this->scopeInput(['session_id'=>$c['session_id'],'technology_id'=>$b['technology_id'],
            'subject_id'=>$b['subject_id'],'starts_on'=>$c['reference_day']],true,$lock);
        $today=(new DateTimeImmutable('now',new DateTimeZone($c['timezone'])))->format('Y-m-d');
        $people=$this->matchingAdmissions($c['session_id'],$b['technology_id'],$b['mapping'],min($today,$c['evidence_cutoff']),$lock);
        $excluded=array_fill_keys(array_column($b['roster'],'student_id'),true);
        $seen=[];
        $result=[];
        foreach ($people as $a) {
            $student=$a['student_id'];
            if (isset($excluded[$student])) continue;
            if (isset($seen[$student])) throw new DomainException('Resolve duplicate admissions before adding candidates.');
            $seen[$student]=true;
            $result[]=$a;
        }
        if ($result && isset($b['policy']['learning'])) $result=$this->learningRoster($b,$result,$lock);
        return $result;
    }

    public function rosterOptions(int $id): array
    {
        $this->paperAccess(false);
        $paper=$this->boundPaper($id);
        $pending=array_column(array_filter($this->additionRows($paper,false,false),fn($r)=>$r['state']==='pending'),'admission_id');
        $options=[];
        foreach ($this->additionalPeople($paper,false) as $person) {
            if (in_array($person['admission_id'],$pending,true)) continue;
            $options[]=$person+['digest'=>hash('sha256',self::canonical([$paper['digest'],$person]))];
        }
        return $options;
    }

    public function changeRoster(int $id,int $admission,int $request,string $action,string $digest,string $reason): array
    {
        return $this->policyChange(function() use($id,$admission,$request,$action,$digest,$reason) {
            $review=$action!=='pending';
            $this->paperAccess($review);
            $note=trim($reason);
            if (!$note || mb_strlen($note)>500 || $admission<=0 || ($review?$request<=0:$request!==0)
                || !in_array($action,['pending','approved','rejected'],true)) {
                throw new InvalidArgumentException('Choose an admission and provide a reason up to 500 characters.');
            }
            $paper=$this->boundPaper($id,true);
            if ($paper['state']!=='frozen') throw new DomainException('Freeze the original roster first.');
            $rows=$this->additionRows($paper,false,true);
            $current=null;
            foreach ($rows as $row) {
                if ($row['admission_id']!==$admission) continue;
                if ($review && $row['id']===$request) $current=$row;
                if (!$review && $row['state']!=='rejected') throw new DomainException('This admission has already been requested.');
            }
            if ($review && (!$current || $current['state']!=='pending' || $current['requested_by']===$this->actor ||
                !hash_equals($current['digest'],$digest))) throw new DomainException('An independent reviewer must decide the current request.');
            if ($action!=='rejected') {
                $people=array_column($this->additionalPeople($paper,true),null,'admission_id');
                $person=$people[$admission] ?? null;
                if (!$person || isset($person['missing_learning'])) throw new DomainException('Check admission scope, cutoff and learning scores.');
                if (!$review) {
                    if (!hash_equals(hash('sha256',self::canonical([$paper['digest'],$person])),$digest)) {
                        throw new DomainException('Admission details changed. Refresh the candidates.');
                    }
                    $json=self::canonical(['paper'=>$id,'digest'=>$paper['digest'],'person'=>$person,'actor'=>$this->actor,'reason'=>$note]);
                    $requestId=$this->query('INSERT INTO exam_roster_additions
                        (institution_id,cycle_id,paper_id,admission_id,snapshot_json,digest,requested_by,reason) VALUES(?,?,?,?,?,?,?,?)',
                        'iiiissis',$this->tenant,$paper['cycle_id'],$id,$admission,$json,hash('sha256',$json),$this->actor,$note)->insert_id;
                    return ['id'=>$id,'change'=>'addition requested','request_id'=>$requestId];
                }
                $this->checkReleaseRequester($current['requested_by'],'exam_cycle_manage');
                if (isset($person['learning'])) {
                    (new self($this->conn,$this->tenant,$current['requested_by']))->learningAccess([$person]);
                }
                if (self::canonical($person)!==self::canonical($current['person'])) {
                    throw new DomainException('Admission or marks changed. Reject and request again.');
                }
                $this->registerCandidates($paper['cycle_id'],$id,[$person]);
                $slot=$this->scheduledSlot($id);
                if ($slot) {
                    if ($slot['starts_utc']<=gmdate('Y-m-d H:i:s')) throw new DomainException('This exam has already started.');
                    $this->checkScheduledRoster($id,$slot);
                    $this->allocateSeats($id,$slot['id'],null);
                }
            }
            $this->query("UPDATE exam_roster_additions SET state=?,decided_by=?,decision_reason=?,decided_at=UTC_TIMESTAMP()
                WHERE institution_id=? AND paper_id=? AND id=? AND state='pending'",'sisiii',
                $action,$this->actor,$note,$this->tenant,$id,$request);
            return ['id'=>$id,'change'=>'addition '.$action,'request_id'=>$request];
        },'EXAM_PAPER_CHANGED','exam_paper');
    }
}
