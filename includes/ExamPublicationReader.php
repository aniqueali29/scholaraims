<?php
declare(strict_types=1);
require_once __DIR__.'/ExamAttemptSelection.php';
require_once __DIR__.'/ExamProgression.php';

final class ExamPublicationReader
{
    /** The caller resolves the signed-in student's identity. Return only candidate-visible fields. */
    public static function transcript(mysqli $conn,int $tenant,int $student): array
    {
        if ($tenant<=0 || $student<=0) return [];
        $stmt=$conn->prepare("SELECT i.held,i.snapshot_json,i.digest,i.paper_id,i.candidate_id,i.result_revision_id,p.revision,p.decided_at
            FROM exam_current_publications cp
            JOIN exam_publications p ON p.institution_id=cp.institution_id AND p.cycle_id=cp.cycle_id
                AND p.id=cp.publication_id AND p.state='published'
            JOIN exam_publication_items i ON i.institution_id=p.institution_id AND i.cycle_id=p.cycle_id AND i.publication_id=p.id
            JOIN exam_candidates c ON c.institution_id=i.institution_id AND c.cycle_id=i.cycle_id AND c.id=i.candidate_id
            JOIN students s ON s.institution_id=c.institution_id AND s.id=c.student_id
            WHERE cp.institution_id=? AND c.student_id=?
            ORDER BY p.decided_at DESC,p.id DESC,i.paper_id");
        if (!$stmt || !$stmt->bind_param('ii',$tenant,$student) || !$stmt->execute()) throw new RuntimeException('Transcript unavailable.');
        $rows=$stmt->get_result();
        $out=[];
        $groups=[];
        $positions=[];
        $cohorts=[];
        while ($row=$rows->fetch_assoc()) {
            $item=json_decode($row['snapshot_json'],true,24,JSON_THROW_ON_ERROR);
            if (!hash_equals($row['digest'],hash('sha256',$row['snapshot_json'])) || $item['student_id']!==$student
                || $item['paper_id']!==$row['paper_id'] || $item['candidate_id']!==$row['candidate_id']
                || $item['revision_id']!==$row['result_revision_id'] || ($item['hold']!=='')!==(bool)$row['held'] || $item['problem']!=='') {
                throw new RuntimeException('Transcript integrity check failed.');
            }
            if (isset($item['attempt'])) {
                $key=$item['attempt']['session'].':'.$item['subject_id'].':'.$item['attempt']['rule']['cycles'][0];
                $groups[$key][]=$item;
                if (!$row['held']) $positions[count($out)]=$key;
            }
            if (isset($item['progression']['gpa'])) {
                $cohort=$item['attempt']['session'].':'.$item['attempt']['admission'].':'.$item['attempt']['rule']['cycles'][0].':'.$item['attempt']['version_id'];
                $cohorts[$cohort]['entries'][]=$item;
                if (!$row['held'] && $item['type']==='final' && !isset($cohorts[$cohort]['anchor'])) {
                    $cohorts[$cohort]['anchor']=count($out);
                    $cohorts[$cohort]['final']=$item;
                }
            }
            if ($row['held']) continue;
            $out[]= (isset($item['pool']) ? ['grace_decision'=>$item['pool']['reason']] : [])+array_intersect_key($item,array_flip(['name','roll_number','session','cycle','term','type','program',
                'subject','sitting','policy','marks','components']))+['publication_revision'=>$row['revision'],
                'released_utc'=>$row['decided_at'],'score'=>array_intersect_key($item['score'],
                    array_flip(['final_percentage','grade','status','grace_awarded','failed_minima','rounding_note']))];
        }
        foreach ($groups as $key=>$series) $groups[$key]=ExamAttemptSelection::decide($series);
        foreach ($positions as $index=>$key) {
            $decision=$groups[$key];
            $out[$index]['attempt_status']=$decision['official']===null?'Pending review':
                ($decision['official']===$out[$index]['cycle']?'Official result':'Other attempt');
            $out[$index]['selection_method']=$decision['method'];
        }
        foreach ($cohorts as $group) {
            if (!isset($group['anchor'])) continue;
            $decision=ExamProgression::recommend($group['final'],$group['entries']);
            $out[$group['anchor']]['cycle_gpa']=$decision['gpa'];
        }
        return $out;
    }
}
