<?php
declare(strict_types=1);

trait AcademicExamProgression
{
    public function progression(int $cycle): array
    {
        $result=[];
        $this->policyChange(function() use($cycle,&$result) {
            foreach (['exam_results','exam_audit_view','promotion_management'] as $right) $this->authorize($right);
            $source=$this->query("SELECT c.session_id,c.code,cp.publication_id FROM exam_cycles c
                JOIN exam_current_publications cp ON cp.institution_id=c.institution_id AND cp.cycle_id=c.id
                WHERE c.institution_id=? AND c.id=? AND c.exam_type='final'",'ii',$this->tenant,$cycle)
                ->get_result()->fetch_assoc();
            if (!$source) throw new DomainException('Choose a published final cycle.');
            $records=$this->query("SELECT c.code,c.id AS cycle_id,i.snapshot_json,i.digest,i.result_revision_id,i.held,
                e.admission_id,e.student_id,p.subject_id,p.technology_id,a.status AS admission_status,
                a.technology_id AS current_program,a.academic_session_id AS current_session,
                a.academic_class_id AS current_class,a.section AS current_section
                FROM exam_current_publications cp
                JOIN exam_cycles c ON c.institution_id=cp.institution_id AND c.id=cp.cycle_id
                JOIN exam_publications pub ON pub.institution_id=cp.institution_id AND pub.cycle_id=cp.cycle_id
                    AND pub.id=cp.publication_id AND pub.state='published'
                JOIN exam_publication_items i ON i.institution_id=cp.institution_id AND i.cycle_id=cp.cycle_id AND i.publication_id=cp.publication_id
                JOIN exam_candidates e ON e.institution_id=i.institution_id AND e.cycle_id=i.cycle_id AND e.id=i.candidate_id
                JOIN exam_papers p ON p.institution_id=i.institution_id AND p.cycle_id=i.cycle_id AND p.id=i.paper_id
                LEFT JOIN student_admissions a ON a.institution_id=e.institution_id AND a.student_id=e.student_id AND a.id=e.admission_id
                WHERE cp.institution_id=? AND c.session_id=? AND (c.id=? OR c.exam_type IN ('resit','supplementary'))
                AND EXISTS (SELECT 1 FROM exam_candidates f WHERE f.institution_id=e.institution_id AND f.cycle_id=? AND f.student_id=e.student_id)
                ORDER BY e.student_id,p.id",'iiii',$this->tenant,$source['session_id'],$cycle,$cycle)->get_result();
            $entries=[];
            $finals=[];
            $moved=[];
            $labels=[];
            while ($row=$records->fetch_assoc()) {
                $item=json_decode($row['snapshot_json'],true,32,JSON_THROW_ON_ERROR);
                $student=$row['student_id'];
                if (!hash_equals($row['digest'],hash('sha256',$row['snapshot_json'])) || $item['student_id']!==$student
                    || $item['subject_id']!==$row['subject_id'] || $item['cycle']!==$row['code']
                    || $item['revision_id']!==$row['result_revision_id'] || ($item['hold']!=='')!==(bool)$row['held']) {
                    throw new DomainException('Published result evidence is inconsistent.');
                }
                $entries[$student][]=$item;
                if ($row['cycle_id']!==$cycle || !isset($item['progression'])) continue;
                if (isset($finals[$student]) && $finals[$student]['attempt']!=$item['attempt']) {
                    throw new DomainException('Resolve competing progression policies for this final.');
                }
                $labels[$item['subject_id']]=$item['subject'];
                $finals[$student]=$item;
                if ($row['admission_status']!=='active' || $row['current_program']!==$row['technology_id']
                    || $row['current_class']!==$item['attempt']['class'] || $row['current_section']!==$item['attempt']['section']
                    || $row['current_session']!==$source['session_id'] || $item['attempt']['admission']!==$row['admission_id']) {
                    $moved[$student]=true;
                }
            }
            if (!$finals) throw new DomainException('No published final includes a promotion policy.');
            $rows=[];
            foreach ($finals as $student=>$final) {
                $decision=ExamProgression::recommend($final,$entries[$student]);
                if (isset($moved[$student])) {
                    $decision['academic_recommendation']=$decision['recommendation'];
                    $decision['recommendation']='Review enrollment';
                }
                $rows[]=array_intersect_key($final,array_flip(['name','roll_number','program','session','policy']))+$decision;
            }
            $result=['cycle'=>$source['code'],'publication'=>$source['publication_id'],'rows'=>$rows,'labels'=>$labels];
            return ['id'=>$cycle,'change'=>'progression reviewed','publication_id'=>$source['publication_id'],'count'=>count($rows)];
        },'EXAM_GAZETTE_ACCESSED','exam_cycle');
        return $result;
    }
}
