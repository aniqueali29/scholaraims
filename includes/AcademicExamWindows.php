<?php
declare(strict_types=1);

/** Each delegation covers one frozen paper and the currently assigned subject teacher. */
trait AcademicExamWindows
{
    private function paperTeacher(array $paper,bool $lock): array
    {
        $b=$paper['binding'];
        $m=$b['mapping'];
        $teacher=$this->query("SELECT u.id,u.name FROM subjects s
            JOIN users u ON u.institution_id=s.institution_id AND u.id=s.teacher_id AND u.blocked=0
            JOIN academic_classes a ON a.institution_id=s.institution_id AND a.id=s.academic_class_id AND a.is_active=1
            JOIN departments d ON d.institution_id=s.institution_id AND d.id=? AND d.archived_at IS NULL
            JOIN technologies t ON t.dept_id=d.id AND t.id=? AND t.archived_at IS NULL
            JOIN exam_cycles c ON c.institution_id=s.institution_id AND c.id=? AND c.session_id=?
            WHERE s.institution_id=? AND s.id=? AND s.is_archived=0 AND s.academic_class_id=?
            AND (s.technology_id IS NULL OR s.technology_id=0 OR s.technology_id=t.id)
            AND TRIM(COALESCE(s.section,''))=? AND a.academic_year_no <=> ?
            AND u.role IN ('teacher','staff','hod','coordinator')".($lock?' FOR UPDATE':''),
            'iiiiiiisi',$m['dept_id'],$b['technology_id'],$paper['cycle_id'],$b['cycle']['session_id'],
            $this->tenant,$paper['subject_id'],$m['academic_class_id'],trim((string)$m['section']),$m['academic_year_no'])
            ->get_result()->fetch_assoc();
        if (!$teacher || $paper['state']!=='frozen') throw new DomainException('Check the frozen paper and active subject teacher.');
        return $teacher;
    }

    private function activeWindow(int $id,bool $lock): ?array
    {
        return $this->query('SELECT id,marker_id,starts_utc,ends_utc,opened_by FROM exam_mark_windows
            WHERE institution_id=? AND active_paper=?'.($lock?' FOR UPDATE':''),'ii',$this->tenant,$id)
            ->get_result()->fetch_assoc();
    }

    public function markingWindow(int $id): array
    {
        $this->paperAccess(false);
        $paper=$this->boundPaper($id);
        $teacher=null;
        try { $teacher=$this->paperTeacher($paper,false); } catch (DomainException $ignored) {}
        return ['teacher'=>$teacher,'window'=>$this->activeWindow($id,false),'timezone'=>$paper['binding']['cycle']['timezone']];
    }

    public function changeMarkingWindow(int $id,int $expected,int $teacher,string $start,string $end): array
    {
        return $this->policyChange(function() use($id,$expected,$teacher,$start,$end) {
            $this->paperAccess(false);
            $paper=$this->boundPaper($id,true);
            $current=$this->activeWindow($id,true);
            if (($current['id'] ?? 0)!==$expected) throw new DomainException('The window changed. Refresh the paper.');
            if ($teacher===0 && !$current) throw new DomainException('No window to revoke.');
            if ($current) {
                $this->query('UPDATE exam_mark_windows SET revoked_by=?,revoked_utc=UTC_TIMESTAMP()
                    WHERE institution_id=? AND id=? AND revoked_utc IS NULL','iii',$this->actor,$this->tenant,$expected);
            }
            if ($teacher===0) return ['id'=>$id,'change'=>'revoked','window_id'=>$expected];
            if ($teacher===$this->actor || $teacher!==$this->paperTeacher($paper,true)['id']) {
                throw new DomainException('Select the current subject teacher. Self-assignment is unavailable.');
            }
            (new self($this->conn,$this->tenant,$teacher))->requireExamRights('exam_marks_enter',false);
            foreach ([$start,$end] as $date) {
                $parsed=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$date,new DateTimeZone('UTC'));
                if (!$parsed || $parsed->format('Y-m-d H:i:s')!==$date) throw new InvalidArgumentException('Enter valid UTC dates.');
            }
            if ($end<=$start || $end<=gmdate('Y-m-d H:i:s')) throw new DomainException('Choose a future close after opening.');
            $this->query('INSERT INTO exam_mark_windows(institution_id,paper_id,marker_id,opened_by,starts_utc,ends_utc)
                VALUES (?,?,?,?,?,?)','iiiiss',$this->tenant,$id,$teacher,$this->actor,$start,$end);
            return ['id'=>$id,'change'=>'assigned','window_id'=>$this->conn->insert_id,'previous_window'=>$expected];
        },'EXAM_WINDOW_CHANGED','exam_paper');
    }

    private function checkOpenWindow(int $id,int $window,bool $lock): int
    {
        $row=$this->query('SELECT opened_by FROM exam_mark_windows WHERE institution_id=? AND active_paper=?
            AND id=? AND marker_id=? AND starts_utc<=UTC_TIMESTAMP() AND ends_utc>UTC_TIMESTAMP()'.($lock?' FOR UPDATE':''),
            'iiii',$this->tenant,$id,$window,$this->actor)->get_result()->fetch_row();
        if (!$row) throw new DomainException('Marking window unavailable.');
        return $row[0];
    }

    private function assignedPaper(int $id,int $window,bool $lock): array
    {
        $issuer=$this->checkOpenWindow($id,$window,$lock);
        $paper=$this->boundPaper($id,$lock);
        if ($this->paperTeacher($paper,$lock)['id']!==$this->actor || $issuer===$this->actor
            || !in_array($this->cycleAuthority($paper['cycle_id'])['mode'],['shadow','managed'],true)) {
            throw new DomainException('Marking assignment unavailable.');
        }
        $this->requireExamRights('exam_marks_enter',false);
        (new self($this->conn,$this->tenant,$issuer))->paperAccess(false);
        return $paper;
    }

    public function teachingPapers(): array
    {
        $this->requireExamRights('exam_marks_enter',false);
        $windows=$this->query('SELECT id,paper_id,ends_utc FROM exam_mark_windows WHERE institution_id=? AND marker_id=?
            AND revoked_utc IS NULL AND starts_utc<=UTC_TIMESTAMP() AND ends_utc>UTC_TIMESTAMP() ORDER BY ends_utc,id',
            'ii',$this->tenant,$this->actor)->get_result();
        $papers=[];
        while ($row=$windows->fetch_assoc()) {
            try { $b=$this->assignedPaper($row['paper_id'],$row['id'],false)['binding']; }
            catch (DomainException $ignored) { continue; }
            $m=$b['mapping'];
            $papers[]=$row+['session_name'=>$b['session_name']??'','subject'=>$m['subject_name'],'program'=>$m['program'],'class_name'=>$m['class_name'],
                'section'=>$m['section'],'cycle'=>$b['cycle']['code'],'sitting'=>$b['sitting']];
        }
        return $papers;
    }

    public function teacherSheet(int $id,int $window): array
    {
        if (!$this->conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException('Mark sheet unavailable.');
        }
        try {
            $paper=$this->assignedPaper($id,$window,false);
            $sheet=$this->loadSheet($id,false,'exam_marks_enter',[],$paper);
            $rows=[];
            foreach ($paper['binding']['roster'] as $person) {
                $m=$sheet['members'][$person['candidate_id']];
                if ($m['entry']!=='eligible' || !empty($m['result']['amendment'])) continue;
                $rows[]=array_intersect_key($m,array_flip(['candidate_id','entry_id','revision','digest','learning','state']))
                    +['name'=>$person['name'],'roll_number'=>$person['roll_number'],
                      'kind'=>$m['result']['kind'] ?? 'marks','marks'=>$m['result']['marks'] ?? []];
            }
            $this->checkOpenWindow($id,$window,false);
            return ['components'=>$sheet['policy']['components'],'members'=>$rows];
        } finally { $this->conn->rollback(); }
    }

    public function teacherMarks(int $id,int $window,string $action,array $entries): array
    {
        return $this->saveMarkBatch($id,$action,$entries,$window);
    }
}
