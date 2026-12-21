<?php
declare(strict_types=1);

trait AcademicExamAllocation
{
    private function roomPlan(array $input): array
    {
        // Older single-room clients submit the three original fields.
        $rooms=$input['rooms'] ?? [['room'=>$input['room'] ?? '', 'capacity'=>$input['capacity'] ?? null,
            'staff'=>[$input['staff'] ?? null]]];
        if (!is_array($rooms) || !array_is_list($rooms) || !$rooms || count($rooms)>100) {
            throw new InvalidArgumentException('Choose 1 to 100 rooms.');
        }
        $used=[];
        $names=[];
        foreach ($rooms as &$r) {
            $room=trim(preg_replace('/\s+/u',' ',$r['room'] ?? ''));
            $capacity=$r['capacity'] ?? null;
            $staff=$r['staff'] ?? null;
            if ($room==='' || mb_strlen($room)>50 || !is_int($capacity) || $capacity<1 || $capacity>100000
                || !is_array($staff) || !array_is_list($staff) || !$staff) {
                throw new InvalidArgumentException('Each room needs a name, capacity from 1 to 100000 and an invigilator.');
            }
            $key=mb_strtolower($room);
            if (isset($names[$key])) throw new DomainException('Room listed twice. Use one entry per room.');
            $names[$key]=true;
            foreach ($staff as $person) {
                if (!is_int($person) || $person<=0 || isset($used[$person])) {
                    throw new DomainException('Choose a different active invigilator for each duty.');
                }
                $used[$person]=true;
            }
            $r=compact('room','capacity','staff');
        }
        return $rooms;
    }

    private function checkResources(array $rooms,int $session,DateTimeImmutable $start,DateTimeImmutable $end): void
    {
        $from=gmdate('Y-m-d H:i:s',$start->getTimestamp());
        $until=gmdate('Y-m-d H:i:s',$end->getTimestamp());
        foreach ($rooms as $resource) {
            $room=$resource['room'];
            foreach ($resource['staff'] as $staff) {
                if (!$this->query("SELECT id FROM users WHERE institution_id=? AND id=? AND role NOT IN ('student','parent')
                    AND blocked=0 AND staff_status='active' FOR UPDATE",'ii',$this->tenant,$staff)->get_result()->num_rows) {
                    throw new DomainException('Choose active staff from this institution.');
                }
                $other=$this->query('SELECT r.room=? AS same_room FROM exam_schedule_slots s
                    JOIN exam_slot_rooms r ON r.institution_id=s.institution_id AND r.slot_id=s.id
                    JOIN exam_slot_duties d ON d.institution_id=r.institution_id AND d.slot_id=r.slot_id AND d.position_no=r.position_no
                    WHERE s.institution_id=? AND s.revoked_utc IS NULL AND s.starts_utc<? AND s.ends_utc>?
                    AND (r.room=? OR d.staff_id=?) LIMIT 1','sisssi',$room,$this->tenant,$until,$from,$room,$staff)
                    ->get_result()->fetch_assoc();
                if ($other) throw new DomainException($other['same_room']?'Room already booked for another exam.':'Invigilator already assigned to another exam.');
                if ($this->query("SELECT 1 FROM timetables WHERE institution_id=? AND session_id=? AND day_of_week=?
                    AND start_time<? AND end_time>? AND (TRIM(REGEXP_REPLACE(room_number,'[[:space:]]+',' '))=? OR staff_id=?) AND is_break=0 LIMIT 1 FOR UPDATE",
                    'iissssi',$this->tenant,$session,$start->format('l'),$end->format('H:i:s'),$start->format('H:i:s'),$room,$staff)
                    ->get_result()->num_rows) throw new DomainException('Room or invigilator conflicts with the class timetable.');
            }
        }
    }

    private function allocateSeats(int $paper,int $slot,?array $seats): void
    {
        $rooms=$this->query('SELECT position_no,capacity FROM exam_slot_rooms WHERE institution_id=? AND slot_id=? ORDER BY position_no',
            'ii',$this->tenant,$slot)->get_result()->fetch_all(MYSQLI_ASSOC);
        $limits=array_column($rooms,'capacity','position_no');
        $members=$this->query('SELECT candidate_id FROM exam_paper_roster WHERE institution_id=? AND paper_id=? ORDER BY candidate_id',
            'ii',$this->tenant,$paper)->get_result()->fetch_all(MYSQLI_ASSOC);
        $remaining=array_fill_keys(array_column($members,'candidate_id'),true);
        $used=[];
        if ($seats===null) {
            $saved=$this->query('SELECT candidate_id,position_no,seat_no FROM exam_slot_seats WHERE institution_id=? AND slot_id=?',
                'ii',$this->tenant,$slot)->get_result();
            foreach ($saved as $row) {
                unset($remaining[$row['candidate_id']]);
                $used[$row['position_no']][$row['seat_no']]=true;
            }
            $seats=[];
            $waiting=array_reverse(array_keys($remaining));
            foreach ($limits as $position=>$limit) {
                for ($n=1;$waiting && $n<=$limit;$n++) {
                    if (!isset($used[$position][$n])) $seats[]=[array_pop($waiting),$position,$n];
                }
            }
        }
        if (count($remaining)!==count($seats)) throw new DomainException('Roster or capacity changed. Reopen the seating plan.');
        foreach (array_chunk($seats,100) as $chunk) {
            $args=[];
            foreach ($chunk as $tuple) {
                if (!is_array($tuple) || !array_is_list($tuple) || count($tuple)!==3 || count(array_filter($tuple,'is_int'))!==3) {
                    throw new InvalidArgumentException('Invalid seat assignment.');
                }
                [$candidate,$position,$seat]=$tuple;
                if (!isset($remaining[$candidate]) || $seat<1 || $seat>($limits[$position] ?? 0) || isset($used[$position][$seat])) {
                    throw new DomainException('Each roster member needs a unique seat within room capacity.');
                }
                unset($remaining[$candidate]);
                $used[$position][$seat]=true;
                array_push($args,$this->tenant,$slot,$position,$seat,$candidate);
            }
            $this->query('INSERT INTO exam_slot_seats (institution_id,slot_id,position_no,seat_no,candidate_id) VALUES '.
                implode(',',array_fill(0,count($chunk),'(?,?,?,?,?)')),str_repeat('iiiii',count($chunk)),...$args);
        }
    }

    private function saveAllocation(int $paper,int $slot,array $rooms,?array $seats): void
    {
        foreach ($rooms as $index=>$r) {
            $this->query('INSERT INTO exam_slot_rooms (institution_id,slot_id,position_no,room,capacity) VALUES (?,?,?,?,?)',
                'iiisi',$this->tenant,$slot,$index+1,$r['room'],$r['capacity']);
            foreach ($r['staff'] as $staff) {
                $this->query('INSERT INTO exam_slot_duties (institution_id,slot_id,position_no,staff_id) VALUES (?,?,?,?)',
                    'iiii',$this->tenant,$slot,$index+1,$staff);
            }
        }
        $this->allocateSeats($paper,$slot,$seats);
    }

    private function allocationDetails(int $slot,array $people): array
    {
        $rooms=[];
        $allocations=[];
        if ($slot) {
            $rows=$this->query("SELECT r.position_no,r.room,r.capacity,d.staff_id,u.name FROM exam_slot_rooms r
                JOIN exam_slot_duties d ON d.institution_id=r.institution_id AND d.slot_id=r.slot_id AND d.position_no=r.position_no
                LEFT JOIN users u ON u.institution_id=d.institution_id AND u.id=d.staff_id AND u.staff_status='active' AND u.blocked=0
                WHERE r.institution_id=? AND r.slot_id=? ORDER BY r.position_no,d.staff_id",'ii',$this->tenant,$slot)->get_result();
            foreach ($rows as $row) {
                $i=$row['position_no'];
                $rooms[$i] ??= ['room'=>$row['room'],'capacity'=>$row['capacity'],'staff'=>[],'names'=>[]];
                $rooms[$i]['staff'][]=$row['staff_id'];
                $rooms[$i]['names'][]=$row['name'] ?? 'Unavailable staff';
            }
            $allocations=array_column($this->query('SELECT candidate_id,position_no,seat_no FROM exam_slot_seats WHERE institution_id=? AND slot_id=?',
                'ii',$this->tenant,$slot)->get_result()->fetch_all(MYSQLI_ASSOC),null,'candidate_id');
        }
        $roster=[];
        foreach ($people as $member) {
            $id=$member['candidate_id'];
            $roster[]=['id'=>$id,'roll'=>$member['roll_number'],'name'=>$member['name'],
                'position'=>$allocations[$id]['position_no'] ?? null,'seat'=>$allocations[$id]['seat_no'] ?? null];
        }
        return ['rooms'=>array_values($rooms),'roster'=>$roster];
    }
}
