<?php
declare(strict_types=1);

require_once __DIR__.'/ProgramCapacityService.php';

trait AcademicExamEnrollment
{
    private const ENROLLMENT_RIGHTS=['academic_policy_assign','exam_results','exam_audit_view','promotion_management'];

    private function openEnrollmentReviews(int $publication,array $changes): void
    {
        $seen=[];
        foreach ($changes as $change) {
            $candidate=$change['candidate_id'];
            if (isset($seen[$candidate]) || $change['held'] || $change['was_held']
                || !in_array($change['before']['status'],['pass','grace'],true)
                || !in_array($change['after']['status'],['fail','fail_component'],true)) continue;
            $seen[$candidate]=true;
            $this->query("INSERT INTO exam_enrollment_reviews(institution_id,review_id,target_id,history_json)
                SELECT r.institution_id,r.id,t.id,'[]' FROM exam_release_reviews r
                JOIN exam_candidates e ON e.institution_id=r.institution_id AND e.id=r.candidate_id AND e.cycle_id=r.cycle_id
                JOIN student_admission_status_history h ON h.institution_id=e.institution_id AND h.student_id=e.student_id
                    AND h.admission_id=e.admission_id AND h.action_type='promote'
                JOIN student_admissions t ON t.institution_id=e.institution_id AND t.student_id=e.student_id
                    AND t.academic_session_id=h.new_session_id AND t.admission_type='promotion'
                    AND t.legacy_import_key=CONCAT('promote:',e.student_id,':',h.new_session_id) AND t.status='active'
                WHERE r.institution_id=? AND r.publication_id=? AND r.candidate_id=? LIMIT 1",
                'iii',$this->tenant,$publication,$candidate);
        }
    }

    private function enrollmentCase(int $id,bool $lock): array
    {
        $row=$this->query("SELECT v.*,r.cycle_id,r.publication_id,e.student_id,e.admission_id,c.code,c.session_id,
            s.name,s.roll_no,s.class_name,s.section,s.status,s.session_id AS enrolled_session,s.technology_id,
            a.academic_class_id AS prior_id,a.class_name AS prior_class,a.section AS prior_section,
            t.academic_class_id,t.academic_session_id,t.class_name AS target_class,t.section AS target_section,
            (s.status='active' AND s.session_id=t.academic_session_id AND t.status='active' AND t.admission_type='promotion'
                AND s.technology_id=t.technology_id AND t.technology_id=a.technology_id AND s.class_name=t.class_name
                AND s.section=t.section AND a.status='transferred' AND a.academic_session_id=c.session_id AND y.is_active=1) AS aligned
            FROM exam_enrollment_reviews v
            JOIN exam_release_reviews r ON r.institution_id=v.institution_id AND r.id=v.review_id
            JOIN exam_candidates e ON e.institution_id=r.institution_id AND e.id=r.candidate_id AND e.cycle_id=r.cycle_id
            JOIN exam_cycles c ON c.institution_id=e.institution_id AND c.id=e.cycle_id
            JOIN students s ON s.institution_id=e.institution_id AND s.id=e.student_id
            JOIN student_admissions a ON a.institution_id=s.institution_id AND a.student_id=s.id AND a.id=e.admission_id
            JOIN student_admissions t ON t.institution_id=s.institution_id AND t.student_id=s.id AND t.id=v.target_id
            JOIN academic_sessions y ON y.institution_id=t.institution_id AND y.id=t.academic_session_id
            WHERE v.institution_id=? AND v.id=?".($lock?' FOR UPDATE':''),'ii',$this->tenant,$id)->get_result()->fetch_assoc();
        if (!$row) throw new DomainException('Enrollment review unavailable.');
        $changes=$this->query("SELECT i.snapshot_json AS corrected,b.snapshot_json AS previous
            FROM exam_release_reviews r
            JOIN exam_publications p ON p.institution_id=r.institution_id AND p.cycle_id=r.cycle_id AND p.id=r.publication_id
            JOIN exam_publication_items i ON i.institution_id=r.institution_id AND i.cycle_id=r.cycle_id
                AND i.publication_id=p.id AND i.candidate_id=r.candidate_id
            JOIN exam_publication_items b ON b.institution_id=i.institution_id AND b.cycle_id=i.cycle_id
                AND b.publication_id=p.previous_id AND b.candidate_id=i.candidate_id AND b.paper_id=i.paper_id
            WHERE r.institution_id=? AND r.id=? ORDER BY i.paper_id",'ii',$this->tenant,$row['review_id'])->get_result();
        $row['corrections']=[];
        $failedSubjects=[];
        foreach ($changes as $change) {
            $before=json_decode($change['previous'],true,32,JSON_THROW_ON_ERROR);
            $after=json_decode($change['corrected'],true,32,JSON_THROW_ON_ERROR);
            if ($before['score']===$after['score']) continue;
            if ($before['hold']==='' && $after['hold']==='' && in_array($before['score']['status'],['pass','grace'],true)
                && in_array($after['score']['status'],['fail','fail_component'],true)) {
                $failedSubjects[$after['subject_id']]=true;
            }
            $label=static fn($s)=>$s['status'].' '.($s['final_percentage'] ?? '');
            $row['corrections'][]=$after['subject'].' · '.$label($before['score']).' → '.$label($after['score']);
        }
        $results=$this->query("SELECT i.snapshot_json,i.digest,i.publication_id,c.exam_type FROM exam_current_publications cp
            JOIN exam_cycles c ON c.institution_id=cp.institution_id AND c.id=cp.cycle_id
            JOIN exam_publication_items i ON i.institution_id=c.institution_id AND i.cycle_id=c.id AND i.publication_id=cp.publication_id
            JOIN exam_candidates e ON e.institution_id=c.institution_id AND e.cycle_id=c.id AND e.id=i.candidate_id
            WHERE cp.institution_id=? AND c.session_id=? AND e.student_id=? AND e.admission_id=? ORDER BY i.publication_id,i.paper_id",
            'iiii',$this->tenant,$row['session_id'],$row['student_id'],$row['admission_id'])->get_result();
        $entries=$finals=$proof=$scores=[];
        foreach ($results as $record) {
            if (!hash_equals($record['digest'],hash('sha256',$record['snapshot_json']))) throw new DomainException('Invalid result evidence.');
            $item=json_decode($record['snapshot_json'],true,32,JSON_THROW_ON_ERROR);
            $entries[]=$item;
            $proof[]=[$record['publication_id'],$record['digest']];
            if ($item['cycle']===$row['code']) $scores[]=$item['subject'].' · '.($item['hold']!==''?'held':$item['score']['status']);
            if ($record['exam_type']==='final' && isset($item['progression'])
                && in_array($row['code'],$item['attempt']['rule']['cycles'] ?? [],true)) $finals[]=$item;
        }
        $outcomes=[];
        $officialFailure=false;
        foreach ($finals as $final) {
            $advice=ExamProgression::recommend($final,$entries);
            $outcomes[]=$advice['recommendation'];
            foreach ($advice['details'] as $detail) {
                if (isset($failedSubjects[$detail['subject_id']]) && $detail['official']===$row['code']
                    && in_array($detail['reason'],['fail','fail_component'],true)) $officialFailure=true;
            }
        }
        $row['outcome']=count(array_unique($outcomes))===1?$outcomes[0]:'Review required';
        $row['scores']=$scores;
        $row['can_reverse']=$row['aligned'] && $officialFailure && $row['outcome']==='Do not promote'
            && $row['academic_class_id']!==$row['prior_id'];
        $row['history']=json_decode($row['history_json'],true,32,JSON_THROW_ON_ERROR);
        unset($row['history_json']);
        $row['digest']=hash('sha256',self::canonical([$proof,$row['student_id'],$row['target_id'],$row['academic_session_id'],
            $row['technology_id'],$row['target_class'],$row['target_section'],$row['prior_class'],$row['prior_section'],$row['aligned']]));
        return $row;
    }

    public function enrollmentReviews(int $id): array
    {
        foreach (self::ENROLLMENT_RIGHTS as $right) $this->authorize($right);
        if ($id) return $this->enrollmentCase($id,false);
        return ['rows'=>$this->query("SELECT v.id,v.state,v.decision,s.name,s.roll_no,c.code,y.session_name
            FROM exam_enrollment_reviews v
            JOIN exam_release_reviews r ON r.institution_id=v.institution_id AND r.id=v.review_id
            JOIN exam_cycles c ON c.institution_id=r.institution_id AND c.id=r.cycle_id
            JOIN student_admissions t ON t.institution_id=v.institution_id AND t.id=v.target_id
            JOIN academic_sessions y ON y.institution_id=t.institution_id AND y.id=t.academic_session_id
            JOIN students s ON s.institution_id=t.institution_id AND s.id=t.student_id
            WHERE v.institution_id=? ORDER BY v.state='approved',v.id DESC",'i',$this->tenant)->get_result()->fetch_all(MYSQLI_ASSOC)];
    }

    public function decideEnrollment(int $id,int $version,string $decision,string $reason,string $evidence): array
    {
        $reason=trim($reason);
        if ($reason==='' || mb_strlen($reason)>500) throw new InvalidArgumentException('Give a reason of up to 500 characters.');
        return $this->policyChange(function() use($id,$version,$decision,$reason,$evidence) {
            foreach (self::ENROLLMENT_RIGHTS as $right) $this->authorize($right);
            $r=$this->enrollmentCase($id,true);
            if ($r['version']!==$version || $r['state']==='approved' || !hash_equals($r['digest'],$evidence)) {
                throw new DomainException('Review changed. Refresh before continuing.');
            }
            $pending=$r['state']==='pending';
            if ($pending) {
                $this->authorize('exam_enrollment_approve');
                if ($r['requested_by']===$this->actor) throw new DomainException('A different reviewer must decide.');
                if (!in_array($decision,['approve','reject'],true)) throw new DomainException('Approve or reject this proposal.');
                $maker=$r['requested_by'];
                $checker=$this->actor;
                $choice=$r['decision'];
                $state=$decision==='approve'?'approved':'rejected';
                if ($state==='approved') {
                    $this->checkRequester($maker,...self::ENROLLMENT_RIGHTS);
                    if (!hash_equals($r['evidence'],$evidence)) throw new DomainException('Evidence changed. Reject and request again.');
                }
            } else {
                if (!in_array($decision,['retain','reverse'],true)) throw new DomainException('Request retention or reversal.');
                $maker=$this->actor;
                $checker=null;
                $choice=$decision;
                $state='pending';
            }
            if ($state!=='rejected' && (!$r['aligned'] || ($choice==='reverse' && !$r['can_reverse']))) {
                throw new DomainException('Check the active placement and current promotion recommendation.');
            }
            $event=['action'=>$decision,'actor'=>$this->actor,'reason'=>$reason,'utc'=>gmdate('Y-m-d H:i:s'),
                'decision'=>$choice,'session_id'=>$r['academic_session_id'],'publication_id'=>$r['publication_id'],
                'placement'=>$r['target_class'].' '.$r['target_section'],'prior'=>$r['prior_class'].' '.$r['prior_section'],
                'evidence'=>$evidence,'outcome'=>$r['outcome']];
            $history=$r['history'];
            $history[]=$event;
            if ($state==='approved') {
                if ($choice==='reverse') $this->reversePlacement($r);
                $this->query("INSERT INTO student_admission_status_history
                    (institution_id,student_id,admission_id,action_type,status_before,status_after,effective_date,reason,remarks,changed_by_user_id)
                    VALUES (?,?,?,?,'active','active',CURDATE(),?,?,?)",'iiisssi',$this->tenant,$r['student_id'],$r['target_id'],
                    $choice==='reverse'?'promotion_reversed':'promotion_retained',"Enrollment review #".$id,
                    $event['placement'].' → '.($choice==='reverse'?$event['prior']:$event['placement']).' · '.$reason,$checker);
                $closed=$this->query("UPDATE exam_release_reviews SET reviewed_by=?,reviewed_at=UTC_TIMESTAMP(),resolution=?
                    WHERE institution_id=? AND id=? AND reviewed_at IS NULL",'isii',$checker,"Enrollment review #$id approved ($choice)",
                    $this->tenant,$r['review_id']);
                if ($closed->affected_rows!==1) throw new DomainException('Release review already closed.');
            }
            $updated=$this->query("UPDATE exam_enrollment_reviews SET state=?,decision=?,requested_by=?,decided_by=?,history_json=?,
                evidence=?,version=version+1 WHERE institution_id=? AND id=? AND version=?",'ssiissiii',
                $state,$choice,$maker,$checker,self::canonical($history),$evidence,$this->tenant,$id,$version);
            if ($updated->affected_rows!==1) throw new DomainException('Review changed.');
            return ['id'=>$id,'change'=>$state,'decision'=>$choice,'version'=>$version+1,'review_id'=>$r['review_id'],
                'publication_id'=>$r['publication_id'],'admission_id'=>$r['target_id'],'requested_by'=>$maker];
        },'EXAM_ENROLLMENT_REVIEW','exam_enrollment_review');
    }

    private function reversePlacement(array $r): void
    {
        if (!$this->query("SELECT id FROM student_promotion_history WHERE institution_id=? AND student_id=?
            AND session_id=? AND technology_id=? AND action_type='promote' AND from_class=? AND from_section=?
            AND to_class=? AND to_section=? FOR UPDATE",'iiiissss',$this->tenant,$r['student_id'],$r['academic_session_id'],
            $r['technology_id'],$r['prior_class'],$r['prior_section'],$r['target_class'],$r['target_section'])->get_result()->num_rows) {
            throw new DomainException('Current placement does not match the recorded promotion.');
        }
        if (!$this->query("SELECT c.id FROM academic_classes c JOIN academic_class_sections s
            ON s.institution_id=c.institution_id AND s.class_name=c.class_name AND s.is_active=1
            WHERE c.institution_id=? AND c.id=? AND c.class_name=? AND c.is_active=1 AND s.section=? FOR UPDATE",
            'iiss',$this->tenant,$r['prior_id'],$r['prior_class'],$r['prior_section'])->get_result()->num_rows) {
            throw new DomainException('The previous class or section is unavailable.');
        }
        if ($this->query('SELECT id FROM exam_candidates WHERE institution_id=? AND admission_id=? LIMIT 1 FOR UPDATE',
            'ii',$this->tenant,$r['target_id'])->get_result()->num_rows) {
            throw new DomainException('Resolve exam registrations in the promoted class before reversal.');
        }
        (new ProgramCapacityService($this->conn,$this->tenant,$r['academic_session_id']))->assertAndLockSeat(
            $r['technology_id'],$r['academic_session_id'],null,false,null,'',$r['student_id'],$r['prior_class']);
        $admission=$this->query("UPDATE student_admissions SET academic_class_id=?,class_name=?,section=?,updated_by_user_id=?
            WHERE institution_id=? AND id=? AND student_id=? AND status='active'",'issiiii',$r['prior_id'],$r['prior_class'],
            $r['prior_section'],$this->actor,$this->tenant,$r['target_id'],$r['student_id']);
        $student=$this->query("UPDATE students SET class_name=?,section=? WHERE institution_id=? AND id=? AND session_id=?",
            'ssiii',$r['prior_class'],$r['prior_section'],$this->tenant,$r['student_id'],$r['academic_session_id']);
        if ($admission->affected_rows!==1 || $student->affected_rows!==1) throw new DomainException('Placement changed.');
    }
}
