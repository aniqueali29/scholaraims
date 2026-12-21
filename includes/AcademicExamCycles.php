<?php
declare(strict_types=1);

/** Enrollment is selected explicitly from dated admissions. No marks are written here. */
trait AcademicExamCycles
{
    private function paperAccess(bool $review): void
    {
        $this->authorize('academic_policy_assign');
        $this->authorize('exam_results');
        $this->authorize($review?'exam_roster_review':'exam_cycle_manage');
    }

    private static function paperCode(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[A-Z0-9][A-Z0-9_-]{0,39}$/D',$value)) {
            throw new InvalidArgumentException('Use 1–40 uppercase letters, numbers, underscores or hyphens for cycle and sitting codes.');
        }
        return $value;
    }

    private static function paperDate(array $input, string $key, string $label): string
    {
        try {
            return self::policyDay($input[$key] ?? null);
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException("Choose a valid date for $label.");
        }
    }

    private static function validatePaperDates(array $cycle, array $dates, string $today, bool $review): void
    {
        $start=$dates['start_date'];
        $end=$dates['end_date'];
        $from=$cycle['registration_from'];
        $until=$cycle['registration_until'];
        $cutoff=$cycle['evidence_cutoff'];
        $day=$cycle['reference_day'];
        if (!$start || !$end || $start>$end) throw new DomainException('Set valid session start and end dates first.');
        if ($from<$start || $from>$end) throw new InvalidArgumentException("Choose a registration opening date from $start through $end.");
        if ($until<$from || $until>$end) throw new InvalidArgumentException("Choose a registration closing date from $from through $end.");
        if ($cutoff<$until || $cutoff>$end) throw new InvalidArgumentException("Choose an evidence cutoff from $until through $end.");
        if ($day<$cutoff || $day>$end) throw new InvalidArgumentException("Choose a policy reference date from $cutoff through $end.");
        if (!$review && $today<$from) throw new DomainException("Registration must open on or before $today.");
        if (!$review && $today>$until) throw new DomainException("Registration must close on or after $today.");
        if ($review && $today>$day) throw new DomainException('The paper reference date has passed.');
    }

    private function paperPreview(array $input,bool $lock,bool $review=false): array
    {
        $this->paperAccess($review);
        $day=self::paperDate($input,'reference_day','Policy reference date');
        $scope=$this->scopeInput(['starts_on'=>$day]+$input,true,$lock);
        $session=$scope['session_id'];
        $program=$scope['technology_id'];
        $subject=$scope['subject_id'];
        $cycle=['session_id'=>$session,'code'=>self::paperCode($input['code'] ?? null),
            'exam_type'=>$input['exam_type'] ?? null,'term'=>trim($input['term'] ?? ''),
            'timezone'=>date_default_timezone_get(),'registration_from'=>self::paperDate($input,'registration_from','Registration opens'),
            'registration_until'=>self::paperDate($input,'registration_until','Registration closes'),
            'evidence_cutoff'=>self::paperDate($input,'evidence_cutoff','Evidence cutoff'),'reference_day'=>$day];
        $sitting=self::paperCode($input['sitting'] ?? null);
        if (!in_array($cycle['exam_type'],['midterm','final','resit','supplementary'],true)
            || $cycle['term']==='' || mb_strlen($cycle['term'])>60) throw new InvalidArgumentException('Choose an examination type and a term.');
        $until=$cycle['registration_until'];
        $today=date('Y-m-d');
        $dates=$this->query("SELECT name,start_date,end_date FROM academic_sessions WHERE institution_id=? AND id=?",
            'ii',$this->tenant,$session)->get_result()->fetch_assoc();
        self::validatePaperDates($cycle,$dates,$today,$review);
        $existing=$this->query('SELECT * FROM exam_cycles WHERE institution_id=? AND session_id=? AND code=?',
            'iis',$this->tenant,$session,$cycle['code'])->get_result()->fetch_assoc();
        if ($existing && array_diff_assoc($cycle,$existing)) throw new DomainException('The existing cycle has different dates, type or term. Load its settings or choose a new code.');
        if ($existing && !in_array($this->cycleAuthority($existing['id'])['mode'],['shadow','cancelled'],true)) {
            throw new DomainException('This cycle is sealed for activation. Choose a separate cycle.');
        }
        $assignment=AcademicPolicyScope::resolve($this->assignmentRows(),$scope,$day);
        if (!$assignment) throw new DomainException('No approved assignment covers this paper on its reference date.');
        $v=$this->approvedTemplate($assignment['version_id']);
        $definition=json_decode($v['definition_json'],true,16,JSON_THROW_ON_ERROR);
        if (isset($definition['attempts'])) {
            ExamAttemptSelection::position($definition['attempts'],$cycle['code'],$cycle['exam_type']);
            if (isset($definition['progression']) && $cycle['exam_type']!=='midterm'
                && !in_array($subject,$definition['progression']['subjects'],true)) {
                throw new DomainException('This subject is outside the approved promotion curriculum.');
            }
        }
        if ($lock) {
            $labels=$this->validatePackage($definition);
            if ($labels && self::canonical($labels)!==self::canonical(json_decode($v['simulation_json'],true,24,JSON_THROW_ON_ERROR)[0]['curriculum'] ?? [])) {
                throw new DomainException('Promotion subjects changed after approval. Review a new policy version.');
            }
        }
        $suffix=$lock?' FOR UPDATE':'';
        $mapping=$this->query("SELECT s.subject_name,s.code,s.class_name,s.academic_class_id,s.section,t.name AS program,
            t.dept_id,a.academic_year_no FROM subjects s
            JOIN academic_classes a ON a.institution_id=s.institution_id AND a.id=s.academic_class_id AND a.is_active=1
            JOIN departments d ON d.institution_id=s.institution_id AND d.archived_at IS NULL
            JOIN technologies t ON t.dept_id=d.id AND t.id=? AND t.archived_at IS NULL
            WHERE s.institution_id=? AND s.id=? AND s.is_archived=0".$suffix,
            'iii',$program,$this->tenant,$subject)->get_result()->fetch_assoc();
        if (!$mapping) throw new DomainException('Resolve the active class and subject mapping before registration.');
        $people=$this->matchingAdmissions($session,$program,$mapping,min($today,$until),$lock);
        if (!$people) throw new DomainException('No active admissions match the session, program, class and section.');
        if (count(array_unique(array_column($people,'student_id')))!==count($people)) throw new DomainException('Resolve duplicate student admissions before registration.');
        $binding=['institution_id'=>$this->tenant,'cycle'=>$cycle,'session_name'=>$dates['name'],'technology_id'=>$program,
            'subject_id'=>$subject,'sitting'=>$sitting,'mapping'=>$mapping,'assignment_id'=>$assignment['id'],
            'version_id'=>$v['id'],'label'=>$v['code'].' v'.$v['version_no'],'evaluator'=>$v['evaluator'],
            'policy'=>$definition,'version_digest'=>$v['digest']];
        if (isset($definition['eligibility']['attendance_bps'])) {
            $start=self::policyDay($input['attendance_from'] ?? $dates['start_date']);
            if ($start<$dates['start_date'] || $start>$cycle['evidence_cutoff']) throw new DomainException('Select an attendance start inside the session through the evidence cutoff.');
            $binding['attendance_from']=$start;
            $binding['schedule']=$this->scheduleSnapshot($scope,$start,$cycle['evidence_cutoff'],$lock);
        }
        if (isset($definition['learning'])) $people=$this->learningRoster($binding,$people,$lock);
        return ['binding'=>$binding,'people'=>$people,'digest'=>hash('sha256',self::canonical([$binding,$people])),'cycle_id'=>$existing['id'] ?? null];
    }

    private function matchingAdmissions(int $session,int $program,array $mapping,string $through,bool $lock): array
    {
        $suffix=$lock?' FOR UPDATE':'';
        $section=trim((string)$mapping['section']);
        return $this->query("SELECT a.id AS admission_id,a.student_id,a.roll_number,a.section,a.shift,a.admission_date,
            a.academic_class_id,a.class_name,a.technology_id,a.department_id,s.name
            FROM student_admissions a JOIN students s ON s.institution_id=a.institution_id AND s.id=a.student_id
            WHERE a.institution_id=? AND a.academic_session_id=? AND a.technology_id=? AND a.department_id=?
            AND a.academic_class_id=? AND a.status='active' AND a.admission_date<=? AND a.cancellation_date IS NULL
            AND (?='' OR TRIM(a.section)=?) ORDER BY a.id".$suffix,
            'iiiiisss',$this->tenant,$session,$program,$mapping['dept_id'],$mapping['academic_class_id'],$through,
            $section,$section)->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    private function registerCandidates(int $cycle,int $id,array $people): void
    {
        foreach (array_chunk($people,100) as $chunk) {
            $values=implode(',',array_fill(0,count($chunk),'(?,?,?,?)'));
            $keys=[];
            foreach ($chunk as $a) array_push($keys,$this->tenant,$cycle,$a['student_id'],$a['admission_id']);
            $this->query('INSERT INTO exam_candidates(institution_id,cycle_id,student_id,admission_id) VALUES '.
                $values.' ON DUPLICATE KEY UPDATE id=id',str_repeat('iiii',count($chunk)),...$keys);
            $in=implode(',',array_fill(0,count($chunk),'?'));
            $records=$this->query("SELECT id,student_id,admission_id FROM exam_candidates
                WHERE institution_id=? AND cycle_id=? AND admission_id IN ($in) FOR UPDATE",
                'ii'.str_repeat('i',count($chunk)),$this->tenant,$cycle,...array_column($chunk,'admission_id'))->get_result();
            $candidates=array_column($records->fetch_all(MYSQLI_ASSOC),null,'admission_id');
            $rows=[];
            foreach ($chunk as $a) {
                $candidate=$candidates[$a['admission_id']] ?? null;
                if (!$candidate || $candidate['student_id']!==$a['student_id']) {
                    throw new DomainException('The student already has another enrollment in this cycle.');
                }
                array_push($rows,$this->tenant,$cycle,$id,$candidate['id'],self::canonical($a));
            }
            $entries=implode(',',array_fill(0,count($chunk),'(?,?,?,?,?)'));
            $this->query('INSERT INTO exam_paper_roster(institution_id,cycle_id,paper_id,candidate_id,enrollment_json) VALUES '.
                $entries,str_repeat('iiiis',count($chunk)),...$rows);
        }
    }

    public function previewPaper(array $input): array
    {
        return $this->paperPreview($input,false);
    }

    public function submitPaper(array $input,string $digest,array $admissions): array
    {
        return $this->policyChange(function() use($input,$digest,$admissions) {
            $preview=$this->paperPreview($input,true);
            if (!hash_equals($preview['digest'],$digest)) throw new DomainException('The policy or class list changed. Preview the paper again.');
            $selected=[];
            if (!$admissions || !array_is_list($admissions)) throw new InvalidArgumentException('Select at least one admission.');
            foreach ($admissions as $admission) {
                if (!is_int($admission) || isset($selected[$admission])) throw new InvalidArgumentException('Invalid or repeated admission.');
                $selected[$admission]=true;
            }
            $roster=array_values(array_filter($preview['people'],fn($a)=>isset($selected[$a['admission_id']])));
            if (count($roster)!==count($selected)) throw new DomainException('One or more admissions are outside this paper.');
            if (array_column($roster,'missing_learning')) throw new DomainException('Resolve incomplete learning scores for selected candidates.');
            $binding=$preview['binding'];
            $cycle=$binding['cycle'];
            $cycleId=$preview['cycle_id'] ?? $this->query('INSERT INTO exam_cycles
                (institution_id,session_id,code,exam_type,term,timezone,registration_from,registration_until,evidence_cutoff,reference_day,created_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,?)','iissssssssi',$this->tenant,$cycle['session_id'],$cycle['code'],$cycle['exam_type'],
                $cycle['term'],$cycle['timezone'],$cycle['registration_from'],$cycle['registration_until'],$cycle['evidence_cutoff'],
                $cycle['reference_day'],$this->actor)->insert_id;
            if ($this->query('SELECT id FROM exam_papers WHERE institution_id=? AND cycle_id=? AND subject_id=? AND technology_id=? AND current_sitting=?',
                'iiiis',$this->tenant,$cycleId,$binding['subject_id'],$binding['technology_id'],$binding['sitting'])->get_result()->num_rows) {
                throw new DomainException('This sitting already has a pending or frozen roster.');
            }
            $binding['roster']=$roster;
            $binding['preview_digest']=$digest;
            $json=self::canonical($binding);
            $hash=hash('sha256',$json);
            $paper=$this->query('INSERT INTO exam_papers(institution_id,cycle_id,subject_id,technology_id,sitting,version_id,binding_json,digest,created_by)
                VALUES (?,?,?,?,?,?,?,?,?)','iiiisissi',$this->tenant,$cycleId,$binding['subject_id'],$binding['technology_id'],
                $binding['sitting'],$binding['version_id'],$json,$hash,$this->actor)->insert_id;
            return ['id'=>$paper,'change'=>'submitted','digest'=>$hash,'count'=>count($roster)];
        },'EXAM_PAPER_CHANGED','exam_paper');
    }

    public function papers(bool $review): array
    {
        $this->paperAccess($review);
        $papers=$this->query("SELECT p.id,p.cycle_id,p.sitting,p.created_by,p.state,p.digest,p.reviewer_id,p.reason,
            EXISTS(SELECT 1 FROM exam_publications pub WHERE pub.institution_id=p.institution_id
                AND pub.cycle_id=p.cycle_id AND pub.state IN ('pending','published')) AS schedule_closed,
            EXISTS(SELECT 1 FROM exam_current_publications cur WHERE cur.institution_id=p.institution_id
                AND cur.cycle_id=p.cycle_id) AS published,
            s.id AS slot_id,s.starts_utc,s.ends_utc,s.room,s.capacity,u.name AS invigilator,c.timezone,
            (SELECT COUNT(*) FROM exam_slot_rooms rooms WHERE rooms.institution_id=p.institution_id AND rooms.slot_id=s.id) AS room_count,
            (SELECT COUNT(*) FROM exam_slot_duties duties WHERE duties.institution_id=p.institution_id AND duties.slot_id=s.id) AS duty_count,
            c.session_id,c.code,c.exam_type,c.term,c.reference_day,c.registration_from,c.registration_until,c.evidence_cutoff,
            JSON_UNQUOTE(JSON_EXTRACT(p.binding_json,'$.mapping.subject_name')) AS subject_name,
            JSON_UNQUOTE(JSON_EXTRACT(p.binding_json,'$.mapping.program')) AS program
            FROM exam_papers p JOIN exam_cycles c ON c.id=p.cycle_id AND c.institution_id=p.institution_id
            LEFT JOIN exam_schedule_slots s ON s.institution_id=p.institution_id AND s.active_paper=p.id
            LEFT JOIN users u ON u.institution_id=s.institution_id AND u.id=s.invigilator_id AND u.blocked=0 AND u.staff_status='active'
            WHERE p.institution_id=? ORDER BY p.id DESC",'i',$this->tenant)->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($papers as &$paper) {
            if (!$paper['slot_id']) continue;
            $zone=new DateTimeZone($paper['timezone']);
            $start=(new DateTimeImmutable($paper['starts_utc'].' UTC'))->setTimezone($zone);
            $end=(new DateTimeImmutable($paper['ends_utc'].' UTC'))->setTimezone($zone);
            $paper['exam_day']=$start->format('Y-m-d');
            $paper['exam_start']=$start->format('H:i');
            $paper['exam_end']=$end->format('H:i');
            $paper['started']=$start->getTimestamp()<=time();
        }
        return $papers;
    }

    private function boundPaper(int $id,bool $lock=false): array
    {
        $row=$this->query('SELECT * FROM exam_papers WHERE institution_id=? AND id=?'.($lock?' FOR UPDATE':''),
            'ii',$this->tenant,$id)->get_result()->fetch_assoc();
        if (!$row || !hash_equals($row['digest'],hash('sha256',$row['binding_json']))) throw new DomainException('Paper unavailable or snapshot mismatch.');
        $row['binding']=json_decode($row['binding_json'],true,32,JSON_THROW_ON_ERROR);
        $b=$row['binding'];
        if (array_diff_assoc(array_intersect_key($b,array_flip(['institution_id','version_id','subject_id','technology_id','sitting'])),$row)
            || !hash_equals($b['version_digest'],hash('sha256',self::canonical($b['policy'])))) {
            throw new DomainException('The paper no longer matches its reviewed policy.');
        }
        if ($row['state']==='frozen') {
            $additions=$this->additionRows($row,true,$lock);
            if ($additions) {
                foreach ($additions as $addition) $b['roster'][]=$addition['person'];
                usort($b['roster'],static fn($x,$y)=>$x['admission_id']<=>$y['admission_id']);
                $row['binding']['roster']=$b['roster'];
            }
            $members=$this->query('SELECT c.id,c.student_id,c.admission_id,r.enrollment_json FROM exam_paper_roster r
                JOIN exam_candidates c ON c.institution_id=r.institution_id AND c.cycle_id=r.cycle_id AND c.id=r.candidate_id
                WHERE r.institution_id=? AND r.cycle_id=? AND r.paper_id=? AND r.revision=1 ORDER BY c.admission_id',
                'iii',$this->tenant,$row['cycle_id'],$id)->get_result()->fetch_all(MYSQLI_ASSOC);
            if (count($members)!==count($b['roster'])) throw new DomainException('Frozen roster count mismatch.');
            foreach ($members as $i=>$member) {
                $original=$b['roster'][$i];
                if ($member['student_id']!==$original['student_id'] || $member['admission_id']!==$original['admission_id']
                    || $member['enrollment_json']!==self::canonical($original)) throw new DomainException('Frozen enrollment mismatch.');
                $row['binding']['roster'][$i]['candidate_id']=$member['id'];
            }
        }
        unset($row['binding_json']);
        return $row;
    }

    public function paper(int $id,bool $review): array
    {
        $this->paperAccess($review);
        $row=$this->boundPaper($id);
        if ($row['state']==='frozen') {
            $row['additions']=$this->additionRows($row,false,false);
            $row['addition_barrier']=$this->rosterBarrier($row);
            if ($row['additions'] && isset($row['binding']['policy']['learning'])) {
                $this->learningAccess(array_column($row['additions'],'person'));
            }
        }
        if (isset($row['binding']['policy']['learning'])) {
            $this->learningAccess($row['binding']['roster']);
        }
        return $row;
    }

    public function reviewPaper(int $id,string $digest,string $decision,string $reason): array
    {
        return $this->policyChange(function() use($id,$digest,$decision,$reason) {
            $this->paperAccess(true);
            $row=$this->boundPaper($id,true);
            $reason=trim($reason);
            if ($row['state']!=='pending' || $row['created_by']==$this->actor || !hash_equals($row['digest'],$digest)
                || !in_array($decision,['frozen','rejected'],true)) throw new DomainException('A different reviewer must decide the current submission.');
            if (!$reason || mb_strlen($reason)>500) throw new InvalidArgumentException('Provide a review reason of up to 500 characters.');
            $b=$row['binding'];
            if ($decision==='frozen') {
                if (isset($b['policy']['learning'])) {
                    $this->checkReleaseRequester($row['created_by'],'exam_cycle_manage');
                    (new self($this->conn,$this->tenant,$row['created_by']))->learningAccess($b['roster']);
                }
                $preview=$this->paperPreview($b['cycle']+$b,true,true);
                if (!hash_equals($b['preview_digest'],$preview['digest']) || $preview['cycle_id']!==$row['cycle_id']) {
                    throw new DomainException('Enrollment or policy changed. Reject this roster and request a new preview.');
                }
                $this->registerCandidates($row['cycle_id'],$id,$b['roster']);
            }
            $this->query("UPDATE exam_papers SET state=?,reviewer_id=?,reviewed_at=UTC_TIMESTAMP(),reason=?
                WHERE institution_id=? AND id=? AND state='pending'",'sisii',$decision,$this->actor,$reason,$this->tenant,$id);
            return ['id'=>$id,'change'=>$decision,'digest'=>$digest,'count'=>count($b['roster'])];
        },'EXAM_PAPER_CHANGED','exam_paper');
    }
}
