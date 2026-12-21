<?php
declare(strict_types=1);

/** All facts belong to one frozen sitting. No financial amounts leave this service. */
trait AcademicExamEvidence
{
    private function scheduleSnapshot(array $scope,string $start,string $cutoff,bool $lock): array
    {
        $suffix=$lock?' FOR UPDATE':'';
        $slots=$this->query("SELECT id,class_name,section,schedule_shift,day_of_week,LEFT(start_time,5) AS lecture_start
            FROM timetables WHERE institution_id=? AND session_id=? AND technology_id=? AND subject_id=? AND is_break=0
            ORDER BY id".$suffix,'iiii',$this->tenant,$scope['session_id'],$scope['technology_id'],$scope['subject_id'])
            ->get_result()->fetch_all(MYSQLI_ASSOC);
        $holidays=$this->query('SELECT holiday_date FROM holidays WHERE institution_id IN (0,?) AND holiday_date BETWEEN ? AND ?
            ORDER BY holiday_date'.$suffix,'iss',$this->tenant,$start,$cutoff)->get_result()->fetch_all(MYSQLI_ASSOC);
        return ['start'=>$start,'slots'=>$slots,'holidays'=>array_values(array_unique(array_column($holidays,'holiday_date')))];
    }

    private static function expectedLectures(array $b,array $a): ?array
    {
        if (!isset($b['schedule']) || !$a['admission_date'] || !$a['section']) return null;
        $schedule=$b['schedule'];
        $from=max($a['admission_date'],$schedule['start']);
        $until=$b['cycle']['evidence_cutoff'];
        $byDay=$expected=[];
        foreach ($schedule['slots'] as $slot) {
            if (strcasecmp(trim($slot['section']),trim($a['section'])) || strcasecmp(trim($slot['class_name']),trim($a['class_name']))
                || ($slot['schedule_shift']!=='' && $slot['schedule_shift']!==$a['shift'])) continue;
            $byDay[$slot['day_of_week']][]=$slot['lecture_start'];
        }
        if (!$byDay) return null;
        $day=new DateTimeImmutable($from,new DateTimeZone($b['cycle']['timezone']));
        for ($n=0;$day->format('Y-m-d')<=$until;++$n,$day=$day->modify('+1 day')) {
            if ($n>1095) throw new DomainException('Attendance interval exceeds three years. Choose a shorter interval.');
            $date=$day->format('Y-m-d');
            $state=in_array($date,$schedule['holidays'],true)?'cancelled':'held';
            foreach ($byDay[$day->format('l')] ?? [] as $start) {
                $expected[]=['date'=>$date,'lecture_start'=>$start,'state'=>$state];
            }
        }
        return $expected;
    }

    private function lectureFacts(array $b,bool $lock): array
    {
        if (!isset($b['schedule'])) return [];
        $students=array_column($b['roster'],'student_id');
        $in=implode(',',array_fill(0,count($students),'?'));
        $rows=$this->query("SELECT student_id,date,lecture_start,status,late_requested_at,marked_by,eligible_count,section,
                technology_id,academic_class_id,class_name
            FROM attendance WHERE institution_id=? AND session_id=? AND subject_id=? AND date BETWEEN ? AND ? AND student_id IN ($in)
            ORDER BY student_id,date,lecture_start,id".($lock?' FOR UPDATE':''),
            'iiiss'.str_repeat('i',count($students)),$this->tenant,$b['cycle']['session_id'],$b['subject_id'],
            $b['schedule']['start'],$b['cycle']['evidence_cutoff'],...$students)->get_result();
        $facts=[];
        while ($row=$rows->fetch_assoc()) $facts[$row['student_id']][]=$row;
        return $facts;
    }

    // A complete, staff-marked register is historical evidence of a moved lecture.
    // Never infer a cancellation, move a lecture across days or discard missing marks.
    private function completedRegisters(array $b, bool $lock): array
    {
        if (!isset($b['schedule'])) return [];
        $rows=$this->query("SELECT date,lecture_start,technology_id,class_name,section
            FROM attendance WHERE institution_id=? AND session_id=? AND subject_id=? AND date BETWEEN ? AND ?
            AND lecture_start<>'' GROUP BY date,lecture_start,technology_id,class_name,section
            HAVING COUNT(DISTINCT student_id)=MAX(eligible_count) AND COUNT(*)=MAX(eligible_count)
            AND MIN(eligible_count)=MAX(eligible_count) AND COUNT(eligible_count)=COUNT(*)
            AND MIN(COALESCE(marked_by,0))>0".($lock?' FOR UPDATE':''),
            'iiiss',$this->tenant,$b['cycle']['session_id'],$b['subject_id'],$b['schedule']['start'],$b['cycle']['evidence_cutoff'])->get_result();
        $registers=[];
        while ($r=$rows->fetch_assoc()) {
            $registers[$r['technology_id']][strtolower(trim($r['class_name']))][strtolower(trim((string)$r['section']))][$r['date']][]=$r['lecture_start'];
        }
        return $registers;
    }

    private static function reconcileTimes(?array $expected,array $registers,array $a): ?array
    {
        if (!$expected) return $expected;
        $days=$registers[$a['technology_id']][strtolower(trim($a['class_name']))][strtolower(trim($a['section']))] ?? [];
        $byDay=[];
        foreach ($expected as $i=>$slot) {
            if ($slot['state']==='held') $byDay[$slot['date']][$i]=$slot['lecture_start'];
        }
        foreach ($byDay as $date=>$planned) {
            $held=$days[$date] ?? [];
            if (count($held)!==count($planned)) continue;
            $missing=array_diff($planned,$held);
            $moved=array_diff($held,$planned);
            if (count($missing)===1 && count($moved)===1) {
                $expected[array_key_first($missing)]['lecture_start']=reset($moved);
            }
        }
        return $expected;
    }

    private static function candidateMarks(array $a,array $marks): array
    {
        $out=[];
        foreach ($marks as $m) {
            if ($m['date']<$a['admission_date']) continue;
            $sameClass=$m['academic_class_id'] ? (int)$m['academic_class_id']===$a['academic_class_id']
                : trim((string)$m['class_name'])!=='' && strcasecmp(trim($m['class_name']),trim($a['class_name']))===0;
            if ((int)$m['technology_id']!==$a['technology_id'] || !$sameClass
                || strcasecmp(trim((string)$m['section']),trim((string)$a['section'])) || !$m['eligible_count']) {
                $m['status']='unverified';
            }
            $out[]=['date'=>$m['date'],'lecture_start'=>$m['lecture_start'],'status'=>$m['status'],
                'approved'=>(int)$m['marked_by']>0 && $m['status']==='excused','late_requested_at'=>$m['late_requested_at']];
        }
        return $out;
    }

    private function chargeFacts(array $b,bool $lock): array
    {
        $ids=array_column($b['policy']['eligibility']['fees'] ?? [],'item');
        if (!$ids) return [];
        $in=implode(',',array_fill(0,count($ids),'?'));
        $students=array_column($b['roster'],'student_id');
        $people=implode(',',array_fill(0,count($students),'?'));
        $cutoff=$b['cycle']['evidence_cutoff'];
        $session=$b['cycle']['session_id'];
        $suffix=$lock?' FOR UPDATE':'';
        $rows=$this->query("SELECT i.student_id,i.id,i.status,i.due_date,i.paid_amount AS collected,i.total_amount,
                x.fee_plan_item_id AS item,x.amount,x.discount_amount,x.paid_amount,
                DATE(x.updated_at) AS item_changed,DATE(COALESCE(i.issued_at,i.created_at)) AS issued,
                p.session_id AS plan_session,p.technology_id AS plan_program,
                (SELECT COALESCE(SUM(li.paid_amount),0) FROM fee_invoice_items li WHERE li.institution_id=i.institution_id
                    AND li.invoice_id=i.id".$suffix.") AS allocated,
                (SELECT COALESCE(SUM(pay.amount),0) FROM fee_payments pay WHERE pay.institution_id=i.institution_id
                    AND pay.invoice_id=i.id AND pay.session_id=i.session_id AND pay.student_id=i.student_id
                    AND pay.status='captured' AND pay.payment_date<=?".$suffix.") AS captured
            FROM fee_invoices i JOIN fee_invoice_items x ON x.institution_id=i.institution_id AND x.invoice_id=i.id
            JOIN fee_plan_items pi ON pi.id=x.fee_plan_item_id
            JOIN fee_plans p ON p.id=pi.plan_id AND p.institution_id=i.institution_id
            WHERE i.institution_id=? AND i.session_id=? AND x.fee_plan_item_id IN ($in) AND i.student_id IN ($people)
            ORDER BY i.id,x.id".$suffix,'sii'.str_repeat('i',count($ids)+count($students)),$cutoff,$this->tenant,$session,...$ids,...$students)->get_result();
        $facts=[];
        while ($r=$rows->fetch_assoc()) {
            if ($r['issued']>$cutoff) continue;
            $facts[$r['student_id']][$r['item']][]=$r;
        }
        return $facts;
    }

    private static function feeFacts(array $b,array $items): array
    {
        $out=[];
        foreach ($b['policy']['eligibility']['fees'] ?? [] as $rule) {
            $id=$rule['item'];
            $rows=$items[$id] ?? [];
            $valid=array_filter($rows,static fn($row)=>$row['status']!=='cancelled');
            if (!$valid) {
                $out[$id]=['state'=>$rows?'cancelled':'missing'];
                continue;
            }
            $fact=['state'=>'assessed','paid'=>true,'zero_balance'=>true,'not_overdue'=>true];
            $exempt=true;
            foreach ($valid as $r) {
                if (!$r['status'] || ($r['plan_session'] && $r['plan_session']!==$b['cycle']['session_id'])
                    || ($r['plan_program'] && $r['plan_program']!==$b['technology_id'])
                    || $r['item_changed']>$b['cycle']['evidence_cutoff']
                    || $r['collected']===null || bccomp($r['captured'],$r['collected'],2)!==0
                    || bccomp($r['allocated'],$r['collected'],2)!==0
                    || bccomp($r['discount_amount'],$r['amount'],2)>0 || $r['paid_amount']<0 || $r['discount_amount']<0) {
                    $fact=['state'=>'unknown'];
                    break;
                }
                if ($r['status']==='exempted') {
                    if (bccomp($r['total_amount'],'0',2)!==0) { $fact=['state'=>'unknown']; break; }
                    continue;
                }
                $exempt=false;
                $net=bcsub($r['amount'],$r['discount_amount'],2);
                $balance=bcsub($net,$r['paid_amount'],2);
                if (bccomp($balance,'0',2)<0 || bccomp($r['paid_amount'],$r['captured'],2)>0) {
                    $fact=['state'=>'unknown'];
                    break;
                }
                if (bccomp($net,'0',2)===0) $fact['paid']=false;
                if (bccomp($balance,'0',2)>0) {
                    $fact['paid']=$fact['zero_balance']=false;
                    if ($r['due_date']<$b['cycle']['evidence_cutoff']) $fact['not_overdue']=false;
                }
            }
            $out[$id]=$exempt && $fact['state']==='assessed'?['state'=>'exempt']:$fact;
        }
        return $out;
    }

    private function assessPaper(int $id,bool $lock,string $permission='exam_eligibility',?array $paper=null): array
    {
        $this->authorize('academic_policy_assign');
        $this->authorize('exam_results');
        $this->authorize($permission);
        return $this->calculateEvidence($id,$lock,$paper ?? $this->boundPaper($id,$lock));
    }

    private function calculateEvidence(int $id,bool $lock,array $paper,bool $forMarks=false): array
    {
        if ($paper['state']!=='frozen') throw new DomainException('Freeze the roster before assessing entry.');
        $b=$paper['binding'];
        $cycle=$b['cycle'];
        $today=(new DateTimeImmutable('now',new DateTimeZone($cycle['timezone'])))->format('Y-m-d');
        $rules=$b['policy']['eligibility'] ?? null;
        $attendance=$this->lectureFacts($b,$lock);
        $registers=$this->completedRegisters($b,$lock);
        $requests=empty($rules['waivable'])?[]:$this->exceptionRows($id,$lock);
        $charges=$this->chargeFacts($b,$lock);
        // A promotion closes the source admission. Only corrections to an already released
        // paper may use that admission, and all other evidence must still match.
        $promoted=$forMarks ? "EXISTS (
            SELECT 1 FROM student_admission_status_history h
            JOIN exam_current_publications cp ON cp.institution_id=h.institution_id AND cp.cycle_id=c.cycle_id
            JOIN exam_publications pub ON pub.institution_id=cp.institution_id AND pub.cycle_id=cp.cycle_id
                AND pub.id=cp.publication_id AND pub.state='published'
            JOIN exam_publication_items pi ON pi.institution_id=cp.institution_id AND pi.cycle_id=cp.cycle_id
                AND pi.publication_id=cp.publication_id AND pi.paper_id=r.paper_id AND pi.candidate_id=c.id
            WHERE h.institution_id=a.institution_id AND h.student_id=a.student_id AND h.admission_id=a.id
                AND h.action_type='promote' AND h.status_before='active' AND h.status_after='transferred'
                AND h.new_session_id<>a.academic_session_id
                AND h.id=(SELECT MAX(last_event.id) FROM student_admission_status_history last_event
                    WHERE last_event.institution_id=a.institution_id AND last_event.admission_id=a.id)
        )" : '0';
        $admissions=$this->query("SELECT $promoted AS promoted,a.id,a.student_id,a.status,a.technology_id,a.academic_class_id,a.section,a.shift,
            a.roll_number,a.admission_date,a.cancellation_date FROM exam_paper_roster r
            JOIN exam_candidates c ON c.institution_id=r.institution_id AND c.cycle_id=r.cycle_id AND c.id=r.candidate_id
            JOIN student_admissions a ON a.institution_id=c.institution_id AND a.id=c.admission_id AND a.student_id=c.student_id
            WHERE r.institution_id=? AND r.paper_id=? AND r.revision=1 AND a.academic_session_id=?".($lock?' FOR UPDATE':''),
            'iii',$this->tenant,$id,$cycle['session_id'])->get_result()->fetch_all(MYSQLI_ASSOC);
        $admissions=array_column($admissions,null,'id');
        $rows=[];
        foreach ($b['roster'] as $a) {
            $sid=$a['student_id'];
            $current=$admissions[$a['admission_id']] ?? null;
            $same=$current && ($current['status']==='active' || ($current['status']==='transferred' && $current['promoted']))
                && !$current['cancellation_date']
                && !array_diff_assoc(array_intersect_key($a,$current),$current);
            $marks=self::candidateMarks($a,$attendance[$sid] ?? []);
            $fees=self::feeFacts($b,$charges[$sid] ?? []);
            $expected=self::reconcileTimes(self::expectedLectures($b,$a),$registers,$a);
            $decision=$rules ? ExamEligibility::decide($rules,$expected,$marks,$fees)
                : ['status'=>'eligible','checks'=>[],'attendance'=>null,'version'=>ExamEligibility::VERSION];
            foreach (['ADMISSION_CHANGED'=>!$same,'CUTOFF_PENDING'=>$today<$cycle['evidence_cutoff']] as $reason=>$issue) {
                if (!$issue) continue;
                $decision['checks'][]=['gate'=>'roster','outcome'=>'review','reason'=>$reason];
                if ($decision['status']!=='blocked') $decision['status']='review';
            }
            $rows[$a['candidate_id']]=['paper_digest'=>$paper['digest'],'candidate_id'=>$a['candidate_id'],
                'cutoff'=>$cycle['evidence_cutoff'],'facts'=>['admission_verified'=>$same,'marks'=>$marks,'fees'=>$fees],
                'decision'=>$decision];
            if (isset($requests[$a['candidate_id']])) {
                $rows[$a['candidate_id']]=self::applyExceptions($rows[$a['candidate_id']],$rules['waivable'],$requests[$a['candidate_id']],$today);
            }
        }
        return ['rows'=>$rows,'digest'=>hash('sha256',self::canonical($rows)),'ready'=>$today>=$cycle['evidence_cutoff']];
    }

    private function currentEntries(int $id,array $evidence,bool $lock,array $selected=[]): array
    {
        $filter=$selected?' AND d.candidate_id IN ('.implode(',',array_fill(0,count($selected),'?')).')':'';
        $suffix=$lock?' FOR UPDATE':'';
        $entries=$this->query("SELECT d.id,d.candidate_id,d.digest,d.status,d.snapshot_json
            FROM academic_decisions d WHERE d.institution_id=? AND d.paper_id=? AND d.roster_revision=1
            AND d.stage='entry'".$filter." ORDER BY d.candidate_id,d.revision DESC".$suffix,
            'ii'.str_repeat('i',count($selected)),$this->tenant,$id,...$selected)->get_result();
        $latest=[];
        while ($entry=$entries->fetch_assoc()) $latest[$entry['candidate_id']] ??= $entry;
        $out=[];
        foreach ($evidence['rows'] as $cid=>$live) {
            $entry=$latest[$cid] ?? null;
            $current=$entry && hash_equals($entry['digest'],hash('sha256',$entry['snapshot_json']))
                && hash_equals($entry['digest'],hash('sha256',self::canonical($live))) && $entry['status']===$live['decision']['status'];
            $access=$current ? $entry['status'] : 'reassess';
            $out[$cid]=['entry'=>$access,'entry_id'=>$entry['id'] ?? null];
        }
        return $out;
    }

    private function entryHistory(int $id,bool $lock): array
    {
        $history=$this->query("SELECT candidate_id,revision,status,digest,recorded_at FROM academic_decisions
            WHERE institution_id=? AND paper_id=? AND roster_revision=1 AND stage='entry' ORDER BY candidate_id,revision DESC".
            ($lock?' FOR UPDATE':''),'ii',$this->tenant,$id)->get_result();
        $latest=[];
        while ($record=$history->fetch_assoc()) $latest[$record['candidate_id']] ??= $record;
        return $latest;
    }

    /** Compare current evidence with recorded decisions without returning student identifiers or writing decisions. */
    public function entryHealth(int $id,bool $includePermits): array
    {
        if (!$this->conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException('Entry review unavailable.');
        }
        try {
            $this->authorize('academic_policy_assign');
            $this->authorize('exam_results');
            $this->authorize('exam_eligibility');
            if ($includePermits) $this->authorize('exam_permit_issue');
            $paper=$this->boundPaper($id);
            $live=$this->calculateEvidence($id,false,$paper);
            $entries=$this->currentEntries($id,$live,false);
            $decisions=['eligible'=>0,'blocked'=>0,'review'=>0];
            $sources=['attendance'=>0,'fee'=>0,'roster'=>0];
            $missing=$changed=0;
            foreach ($entries as $cid=>$record) {
                if (!$record['entry_id']) ++$missing;
                elseif ($record['entry']==='reassess') ++$changed;
                $decision=$live['rows'][$cid]['decision'];
                ++$decisions[$decision['status']];
                $issues=[];
                foreach ($decision['checks'] as $check) {
                    if (in_array($check['outcome'],['review','block'],true)) $issues[$check['gate']]=true;
                }
                foreach ($issues as $source=>$_) $sources[$source]=($sources[$source] ?? 0)+1;
            }
            $permits=null;
            if ($includePermits) {
                $register=$this->permitStates($paper,$entries,false);
                $permits=['control'=>$register['control']['state'],'counts'=>array_count_values(array_column($register['members'],'state'))];
            }
            return ['total'=>count($entries),'missing'=>$missing,'changed'=>$changed,'decisions'=>$decisions,
                'sources'=>$sources,'permits'=>$permits,'checked_utc'=>gmdate('Y-m-d H:i:s')];
        } finally { $this->conn->rollback(); }
    }

    public function previewEntry(int $id): array
    {
        if (!$this->conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException('Cannot preview entry decisions.');
        }
        try {
            $report=$this->assessPaper($id,false);
            $latest=$this->entryHistory($id,false);
            foreach ($report['rows'] as &$row) {
                $prior=$latest[$row['candidate_id']] ?? null;
                $same=$prior && hash_equals($prior['digest'],hash('sha256',self::canonical($row)));
                unset($row['facts'],$prior['digest']);
                $row['recorded']=$prior;
                $row['changed']=!$same;
            }
            unset($row);
            $report['rows']=array_values($report['rows']);
            return $report;
        } finally { $this->conn->rollback(); }
    }

    private function saveDecisions(array $batch): void
    {
        $values=implode(',',array_fill(0,count($batch),"(?,?,?,'entry',?,?,?,?,?)"));
        $this->query("INSERT INTO academic_decisions(institution_id,paper_id,candidate_id,stage,revision,status,actor_id,snapshot_json,digest)
            VALUES ".$values,str_repeat('iiiisiss',count($batch)),...array_merge(...$batch));
    }

    public function recordEntry(int $id,string $digest): array
    {
        return $this->policyChange(function() use ($id,$digest) {
            $report=$this->assessPaper($id,true);
            if (!$report['ready']) throw new DomainException('The evidence cutoff has not arrived.');
            if (!hash_equals($report['digest'],$digest)) throw new DomainException('Evidence changed. Refresh the assessment before recording.');
            $latest=$this->entryHistory($id,true);
            $written=0;
            $batch=[];
            foreach ($report['rows'] as $candidate=>$row) {
                $json=self::canonical($row);
                $hash=hash('sha256',$json);
                $prior=$latest[$candidate] ?? null;
                if ($prior && hash_equals($prior['digest'],$hash)) continue;
                $batch[]=[$this->tenant,$id,$candidate,($prior['revision'] ?? 0)+1,$row['decision']['status'],$this->actor,$json,$hash];
                ++$written;
                if (count($batch)===100) {
                    $this->saveDecisions($batch);
                    $batch=[];
                }
            }
            if ($batch) $this->saveDecisions($batch);
            return ['id'=>$id,'change'=>'assessed','digest'=>$digest,'written'=>$written];
        },'EXAM_PAPER_CHANGED','exam_paper');
    }
}
