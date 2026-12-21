<?php
declare(strict_types=1);
require_once __DIR__.'/GradingEngine.php';

trait AcademicExamLearning
{
    private function checkCategories(array $policy,bool $lock): void
    {
        foreach ($policy['learning'] ?? [] as $category) {
            $row=$this->query("SELECT c.id,c.scheme_id,c.name,c.aggregation_method FROM grading_categories c
                JOIN grading_schemes s ON s.id=c.scheme_id WHERE s.institution_id=? AND s.status='Active' AND c.id=?".
                ($lock?' FOR UPDATE':''),'ii',$this->tenant,$category['id'])->get_result()->fetch_assoc();
            if (!$row || self::canonical($row)!==self::canonical($category)) {
                throw new DomainException('Grading category unavailable or changed. Review the component mapping.');
            }
        }
    }

    private function learningAccess(array $roster): void
    {
        $this->authorize('performance');
        $seen=[];
        foreach ($roster as $person) {
            foreach ($person['learning'] as $source) {
                foreach ($source['events'] as $event) $seen[$event['source']]=true;
            }
        }
        if (isset($seen['quiz'])) $this->authorize('quizzes');
        if (isset($seen['homework'])) $this->authorize('homework');
    }

    private function learningRoster(array $binding,array $people,bool $lock): array
    {
        $this->authorize('performance');
        $this->checkCategories($binding['policy'],$lock);
        $cycle=$binding['cycle'];
        $session=$cycle['session_id'];
        $subject=$binding['subject_id'];
        $scheme=GradingEngine::resolveAudienceScheme($this->conn,$this->tenant,$session,
            $binding['mapping']['class_name'],$binding['technology_id']);
        $maxima=array_column($binding['policy']['components'],'max','key');
        $students=array_column($people,'student_id');
        $in=implode(',',array_fill(0,count($students),'?'));
        $suffix=$lock?' FOR UPDATE':'';
        $checked=[];
        foreach ($binding['policy']['learning'] as $key=>$category) {
            if ($scheme!==$category['scheme_id']) throw new DomainException('This category does not belong to the active scheme for the paper.');
            $events=$this->query("SELECT e.id,e.title,e.date_conducted,e.max_marks,e.source_type,e.source_id,
                q.id AS quiz,q.total_marks,q.end_time,h.id AS homework,
                COALESCE(q.technology_id,h.technology_id) AS program,COALESCE(q.section,h.section) AS section,
                COALESCE(q.class_name,h.class_name) AS class_name
                FROM assessment_events e
                LEFT JOIN quizzes q ON q.assessment_event_id=e.id AND q.institution_id=e.institution_id AND q.session_id=e.academic_session_id AND q.subject_id=e.subject_id
                LEFT JOIN homework h ON h.assessment_event_id=e.id AND h.institution_id=e.institution_id AND h.session_id=e.academic_session_id AND h.subject_id=e.subject_id
                WHERE e.institution_id=? AND e.academic_session_id=? AND e.subject_id=? AND e.category_id=?
                AND (e.date_conducted IS NULL OR e.date_conducted<=?) ORDER BY e.id LIMIT 101".$suffix,
                'iiiis',$this->tenant,$session,$subject,$category['id'],$cycle['evidence_cutoff'])->get_result()->fetch_all(MYSQLI_ASSOC);
            if (!$events || count($events)>100) throw new DomainException('Check the date and count of assessments for '.$category['name'].'.');
            $ids=[];
            $scores=[];
            foreach ($events as $event) {
                $id=$event['id'];
                $kind=$event['quiz']?'quiz':($event['homework']?'homework':'manual');
                if (isset($ids[$id]) || !$event['date_conducted'] || $event['date_conducted']>date('Y-m-d') ||
                    ($event['quiz'] && $event['homework']) || ($event['source_type']!=='manual' &&
                    ($kind!==$event['source_type'] || $event['source_id']!==$event[$kind]))) {
                    throw new DomainException('Check the date and unique source for assessment #'.$id.'.');
                }
                $ids[$id]=$event['section'];
                if ($kind==='quiz') {
                    if (!isset($checked[$kind])) $this->authorize('quizzes');
                    if ($event['end_time']>date('Y-m-d H:i:s') || substr($event['end_time'],0,10)>$cycle['evidence_cutoff']
                        || bccomp($event['max_marks'],(string)$event['total_marks'],2)!==0) {
                        throw new DomainException('Quiz #'.$event['quiz'].' must be finished with a matching maximum.');
                    }
                }
                if ($kind==='homework' && !isset($checked[$kind])) $this->authorize('homework');
                $checked[$kind]=true;
                if (($event['program'] && $event['program']!==$binding['technology_id']) ||
                    ($event['class_name'] && strcasecmp(trim($event['class_name']),trim($binding['mapping']['class_name'])))) {
                    throw new DomainException('Check the program and class for assessment #'.$id.'.');
                }
                $sql=match($kind) {
                    'quiz'=>"SELECT a.student_id,a.id,a.score AS points,a.status,a.completion_reason FROM quiz_attempts a
                        JOIN quizzes q ON q.id=a.quiz_id WHERE q.institution_id=? AND q.id=?",
                    'homework'=>"SELECT a.student_id,a.id,a.grade AS points,a.status FROM homework_submissions a
                        JOIN homework h ON h.id=a.homework_id WHERE h.institution_id=? AND h.id=?",
                    'manual'=>"SELECT a.student_id,a.id,a.marks AS points,a.max_marks,a.subject_id,a.category_id FROM performance a
                        WHERE a.institution_id=? AND a.assessment_event_id=?"
                };
                $source=$event[$kind] ?? $id;
                $rows=$this->query($sql." AND a.student_id IN ($in) ORDER BY a.id".$suffix,'ii'.str_repeat('i',count($students)),
                    $this->tenant,$source,...$students)->get_result();
                while ($row=$rows->fetch_assoc()) {
                    $student=$row['student_id'];
                    if (isset($scores[$student][$id]) || $row['points']===null ||
                        ($kind==='quiz' && ($row['status']!=='completed' || $row['completion_reason']==='disqualified')) ||
                        ($kind==='homework' && $row['status']!=='approved') ||
                        ($kind==='manual' && ($row['max_marks']!==$event['max_marks'] || $row['subject_id']!==$subject || $row['category_id']!==$category['id']))) {
                        throw new DomainException('Resolve duplicate, unfinished or inconsistent results for assessment #'.$id.'.');
                    }
                    $scores[$student][$id]=['event'=>$id,'title'=>$event['title'],'date'=>$event['date_conducted'],
                        'source'=>$kind,'source_id'=>$source,'row'=>$row['id'],'points'=>$row['points'],'maximum'=>$event['max_marks']];
                }
            }
            foreach ($people as &$person) {
                $required=array_filter($ids,static fn($section)=>!$section || !strcasecmp(trim($section),trim((string)$person['section'])));
                $items=array_values(array_intersect_key($scores[$person['student_id']] ?? [],$required));
                if (!$items || count($items)!==count($required)) {
                    $person['missing_learning'][]=$key;
                    continue;
                }
                $person['learning'][$key]=['events'=>$items,'mark'=>ExamLearning::mark($items,$category['aggregation_method'],$maxima[$key])];
            }
            unset($person);
        }
        return $people;
    }
}
