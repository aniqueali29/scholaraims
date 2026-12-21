<?php
declare(strict_types=1);

trait AcademicExamScheduling
{
    private function scheduledSlot(int $paper): ?array
    {
        return $this->query('SELECT * FROM exam_schedule_slots WHERE institution_id=? AND active_paper=?',
            'ii',$this->tenant,$paper)->get_result()->fetch_assoc();
    }

    private function examPending(int $paper): bool
    {
        return (bool)$this->query('SELECT 1 FROM exam_schedule_slots WHERE institution_id=? AND active_paper=?
            AND ends_utc>UTC_TIMESTAMP()', 'ii', $this->tenant, $paper)->get_result()->num_rows;
    }

    public function scheduleOptions(int $paper): array
    {
        $this->paperAccess(false);
        $row=$this->boundPaper($paper);
        if ($row['state']!=='frozen') throw new DomainException('Freeze this roster before scheduling.');
        $staff=$this->query("SELECT id,name FROM users WHERE institution_id=? AND role NOT IN ('student','parent')
            AND staff_status='active' AND blocked=0 ORDER BY name,id",'i',$this->tenant)->get_result()->fetch_all(MYSQLI_ASSOC);
        $slot=$this->scheduledSlot($paper);
        $people=$row['binding']['roster'];
        return ['staff'=>$staff,'count'=>count($people),'slot'=>$slot]+$this->allocationDetails($slot['id'] ?? 0,$people);
    }

    private static function examLocalTime(string $day,string $time,DateTimeZone $zone): DateTimeImmutable
    {
        $value=$day.' '.$time;
        $local=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$value,$zone);
        if (!$local || $local->format('Y-m-d H:i')!==$value) throw new InvalidArgumentException('Enter a valid local exam date and time.');
        // A repeated wall-clock time during a backward clock change has two possible UTC values.
        $ts=$local->getTimestamp();
        foreach ($zone->getTransitions($ts-86400,$ts+86400) ?: [] as $transition) {
            $delta=$local->getOffset()-$transition['offset'];
            if ($delta && $local->setTimestamp($ts+$delta)->format('Y-m-d H:i')===$value) {
                throw new InvalidArgumentException('This local time occurs twice. Choose an unambiguous time.');
            }
        }
        return $local;
    }

    // Called inside the institution transaction, including after a late roster insertion.
    private function checkScheduledRoster(int $paper,array $slot): void
    {
        $size=$this->query('SELECT COUNT(*) FROM exam_paper_roster WHERE institution_id=? AND paper_id=?',
            'ii',$this->tenant,$paper)->get_result()->fetch_row()[0];
        if ($size>$slot['capacity']) throw new DomainException("The room needs at least $size seats for this roster.");
        // Candidate IDs are cycle-specific. Compare the underlying student across all cycles.
        $collision=$this->query('SELECT 1 FROM exam_paper_roster r
            JOIN exam_candidates c ON c.institution_id=r.institution_id AND c.id=r.candidate_id
            JOIN exam_candidates other ON other.institution_id=c.institution_id AND other.student_id=c.student_id
            JOIN exam_paper_roster r2 ON r2.institution_id=other.institution_id AND r2.candidate_id=other.id
            JOIN exam_schedule_slots s ON s.institution_id=r2.institution_id AND s.active_paper=r2.paper_id
            WHERE r.institution_id=? AND r.paper_id=? AND r2.paper_id<>r.paper_id
            AND s.starts_utc<? AND s.ends_utc>? LIMIT 1',
            'iiss',$this->tenant,$paper,$slot['ends_utc'],$slot['starts_utc'])->get_result()->num_rows;
        if ($collision) throw new DomainException('A student on this roster has another exam at that time.');
    }

    public function changeSchedule(int $id,int $expected,?array $input,int $session): array
    {
        return $this->policyChange(function() use ($id,$expected,$input,$session) {
            $this->paperAccess(false);
            $paper=$this->boundPaper($id,true);
            $cycle=$paper['binding']['cycle'];
            if ($paper['state']!=='frozen' || $session<=0 || (int)$cycle['session_id']!==$session) {
                throw new DomainException('Select the current session and a frozen roster.');
            }
            if ($this->query("SELECT 1 FROM exam_publications WHERE institution_id=? AND cycle_id=?
                AND state IN ('pending','published') LIMIT 1",'ii',$this->tenant,$paper['cycle_id'])->get_result()->num_rows) {
                throw new DomainException('Scheduling is closed for cycles under publication review or already published.');
            }
            if ($input!==null && $this->query( "SELECT 1 FROM exam_attempts a JOIN exam_result_revisions r
                ON r.institution_id=a.institution_id AND r.attempt_id=a.id AND r.revision=a.current_revision
                WHERE a.institution_id=? AND a.paper_id=? AND r.state<>'draft' LIMIT 1 FOR UPDATE" ,'ii',$this->tenant,$id)->get_result()->num_rows) {
                throw new DomainException('This paper already has marks. Schedule a separate sitting.');
            }
            $old=$this->scheduledSlot($id);
            if ((int)($old['id'] ?? 0)!==$expected) throw new DomainException('Schedule changed. Reopen the calendar.');
            if ($old && $old['starts_utc']<=gmdate('Y-m-d H:i:s')) throw new DomainException('This exam has already started.');
            if ($old) {
                $this->query('UPDATE exam_schedule_slots SET revoked_by=?,revoked_utc=UTC_TIMESTAMP()
                    WHERE institution_id=? AND id=? AND revoked_utc IS NULL','iii',$this->actor,$this->tenant,$expected);
            }
            if ($input===null) {
                if (!$old) throw new DomainException('No scheduled exam to cancel.');
                return ['id'=>$id,'change'=>'schedule cancelled','previous_slot'=>$expected];
            }
            $rooms=$this->roomPlan($input);
            $room=$rooms[0]['room'];
            $staff=$rooms[0]['staff'][0];
            $capacity=array_sum(array_column($rooms,'capacity'));
            if (!isset($input['rooms']) && $old && $this->query('SELECT COUNT(*) FROM exam_slot_duties WHERE institution_id=? AND slot_id=?',
                'ii',$this->tenant,$expected)->get_result()->fetch_row()[0]>1) {
                throw new DomainException('Refresh the calendar to edit all rooms and duties.');
            }
            $zone=new DateTimeZone($cycle['timezone']);
            $day=$input['date'] ?? '';
            $start=self::examLocalTime($day,$input['start'] ?? '',$zone);
            $end=self::examLocalTime($day,$input['end'] ?? '',$zone);
            $dates=$this->query('SELECT start_date,end_date FROM academic_sessions WHERE institution_id=? AND id=? FOR UPDATE',
                'ii',$this->tenant,$session)->get_result()->fetch_assoc();
            if (!$dates || $day<$dates['start_date'] || $day>$dates['end_date'] || $day<$cycle['evidence_cutoff']
                || $start->getTimestamp()<=time() || $end<=$start) {
                throw new DomainException('Choose a future exam within the session, on or after the evidence cutoff, with end after start.');
            }
            $this->checkResources($rooms,$session,$start,$end);
            $from=gmdate('Y-m-d H:i:s',$start->getTimestamp());
            $until=gmdate('Y-m-d H:i:s',$end->getTimestamp());
            $this->checkScheduledRoster($id,['capacity'=>$capacity,'starts_utc'=>$from,'ends_utc'=>$until]);
            $this->query('INSERT INTO exam_schedule_slots
                (institution_id,cycle_id,paper_id,starts_utc,ends_utc,room,capacity,invigilator_id,created_by,created_utc)
                VALUES (?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())','iiisssiii',$this->tenant,$paper['cycle_id'],$id,$from,$until,
                $room,$capacity,$staff,$this->actor);
            $slot=$this->conn->insert_id;
            $this->saveAllocation($id,$slot,$rooms,$input['seats'] ?? null);
            return ['id'=>$id,'change'=>$old?'rescheduled':'scheduled','slot_id'=>$slot,'previous_slot'=>$expected];
        },'EXAM_PAPER_CHANGED','exam_paper');
    }
}
