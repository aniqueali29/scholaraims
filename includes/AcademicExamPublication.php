<?php
declare(strict_types=1);

require_once __DIR__.'/ExamPerformance.php';

trait AcademicExamPublication
{
    private function cycleAuthority(int $cycle): array
    {
        $r=$this->query("SELECT *,effective_at<=UTC_TIMESTAMP() AS effective FROM exam_cycle_authority
            WHERE institution_id=? AND cycle_id=? ORDER BY revision DESC LIMIT 1",'ii',$this->tenant,$cycle)
            ->get_result()->fetch_assoc();
        if (!$r) return ['mode'=>'shadow','revision'=>0];
        if ($r['mode']==='managed' && !$r['effective']) $r['mode']='scheduled';
        return $r;
    }

    private function releaseScope(int $cycle,bool $lock): array
    {
        $this->authorize('academic_policy_assign');
        $this->authorize('exam_results');
        return $this->releaseBinding($cycle,$lock);
    }

    private function releaseBinding(int $cycle,bool $lock): array
    {
        $suffix=$lock?' FOR UPDATE':'';
        $c=$this->query('SELECT * FROM exam_cycles WHERE institution_id=? AND id=?'.$suffix,'ii',$this->tenant,$cycle)
            ->get_result()->fetch_assoc();
        if (!$c) throw new DomainException('Exam cycle unavailable.');
        $papers=$this->query("SELECT id,digest,state FROM exam_papers WHERE institution_id=? AND cycle_id=?
            AND state<>'rejected' ORDER BY id".$suffix,'ii',$this->tenant,$cycle)->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$papers || in_array('pending',array_column($papers,'state'),true)) {
            throw new DomainException('Finish reviewing all rosters before activation.');
        }
        $legacy=$this->query("SELECT er.* FROM examination_results er WHERE er.institution_id=? AND er.academic_session_id=?
            AND EXISTS(SELECT 1 FROM exam_papers p WHERE p.institution_id=er.institution_id AND p.cycle_id=?
                AND p.state='frozen' AND p.subject_id=er.subject_id) ORDER BY er.id".$suffix,
            'iii',$this->tenant,$c['session_id'],$cycle)->get_result();
        $hash=hash_init('sha256');
        hash_update($hash,self::canonical([$c,$papers]));
        $changes=$this->query("SELECT paper_id,id,digest FROM exam_roster_additions
            WHERE institution_id=? AND cycle_id=? AND state='approved' ORDER BY id".$suffix,'ii',$this->tenant,$cycle)->get_result();
        while ($change=$changes->fetch_assoc()) hash_update($hash,self::canonical(['addition'=>$change]));
        while ($row=$legacy->fetch_assoc()) hash_update($hash,self::canonical($row));
        return ['cycle'=>$c,'papers'=>$papers,'legacy_count'=>$legacy->num_rows,'digest'=>hash_final($hash),
            'authority'=>$this->cycleAuthority($cycle)];
    }

    public function activateCycle(int $cycle,int $expected,string $digest,string $action,string $reason,string $date=''): array
    {
        return $this->policyChange(function() use($cycle,$expected,$digest,$action,$reason,$date) {
            $this->authorize('academic_policy_activate');
            $scope=$this->releaseScope($cycle,true);
            $a=$scope['authority'];
            $note=trim($reason);
            if (!$note || mb_strlen($note)>500) throw new InvalidArgumentException('Enter a reason up to 500 characters.');
            if ($a['revision']!==$expected || !hash_equals($scope['digest'],$digest)) throw new DomainException('Refresh the cycle review.');
            $mode=$a['mode'];
            $reviewer=null;
            $reviewReason=null;
            $maker=$this->actor;
            if ($action==='pending' && in_array($mode,['shadow','cancelled','paused'],true)) {
                if ($this->query("SELECT 1 FROM exam_roster_additions WHERE institution_id=? AND cycle_id=? AND state='pending' LIMIT 1",
                    'ii',$this->tenant,$cycle)->get_result()->num_rows) throw new DomainException('Resolve pending roster additions before activation.');
                $zone=new DateTimeZone($scope['cycle']['timezone']);
                $start=new DateTimeImmutable(self::policyDay($date),$zone);
                if ($start<new DateTimeImmutable('today',$zone)) throw new DomainException('Choose today or a future activation day.');
                $effective=$start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            } else {
                $effective=$a['effective_at'] ?? '';
                $maker=$a['requested_by'] ?? 0;
                $reviewReason=$note;
                $note=$a['reason'] ?? '';
                $reviewer=$this->actor;
                if ($action==='managed' && $mode==='pending') {
                    if ($maker===$reviewer || !hash_equals($a['scope_digest'],$digest)) {
                        throw new DomainException('An independent approver must review an unchanged scope.');
                    }
                    $this->checkReleaseRequester($maker,'academic_policy_activate');
                    foreach ($scope['papers'] as $p) $this->boundPaper($p['id'],true);
                } elseif ($action==='paused' && $mode==='managed') {
                    // Keep the legacy write boundary intact during recovery.
                } elseif ($action==='cancelled' && in_array($mode,['pending','scheduled'],true)) {
                    $prior=$this->query("SELECT 1 FROM exam_cycle_authority WHERE institution_id=? AND cycle_id=?
                        AND mode='paused' LIMIT 1",'ii',$this->tenant,$cycle)->get_result()->num_rows;
                    if ($prior) $action='paused';
                } else throw new DomainException('Invalid activation transition.');
            }
            $this->query('INSERT INTO exam_cycle_authority(institution_id,cycle_id,revision,mode,effective_at,
                scope_digest,requested_by,reason,approved_by,review_reason) VALUES(?,?,?,?,?,?,?,?,?,?)',
                'iiisssisis',$this->tenant,$cycle,$expected+1,$action,$effective,$digest,$maker,$note,$reviewer,$reviewReason);
            return ['id'=>$cycle,'change'=>$action,'revision'=>$expected+1,'digest'=>$digest];
        },'EXAM_RELEASE_CHANGED','exam_cycle');
    }

    private function releasePreview(array $scope,bool $lock,bool $verifyStored=false): array
    {
        $cycle=$scope['cycle']['id'];
        $a=$scope['authority'];
        $issues=[];
        if ($a['mode']!=='managed') $issues[]='The cycle is not active.';
        elseif ($scope['digest']!==$a['scope_digest']) $issues[]='The approved scope changed. Pause and review the cycle.';
        $items=[];
        $independent=true;
        $poolPolicies=[];
        $stats=['total'=>0,'evaluated'=>0,'passed'=>0,'absent'=>0,'held'=>0,'pending'=>0];
        foreach ($scope['papers'] as $p) {
            if ($this->examPending($p['id'])) $issues[]='A scheduled exam has not ended yet.';
            $paper=$this->boundPaper($p['id'],$lock);
            $b=$paper['binding'];
            $sheet=$this->sheetContext($p['id'],true,$lock,'exam_publish',[],$paper);
            if (isset($b['policy']['grace_pool'])) {
                $poolPolicies[$p['id']]=['rule'=>$b['policy']['grace_pool'],'code'=>(string)$b['mapping']['code'],
                    'scoring'=>ExamEligibility::scoring($b['policy'])];
            }
            foreach ($b['roster'] as $student) {
                ++$stats['total'];
                $m=$sheet['members'][$student['candidate_id']];
                $r=$m['result'];
                $problem=match(true) {
                    $m['state']!=='verified'=>'Awaiting verified marks',
                    $m['entry']!=='eligible' || $r['entry_decision_id']!==$m['entry_id']=>'Eligibility requires review',
                    self::canonical(self::gradeEntry($sheet['policy'],$r,true)['score'])!==self::canonical($r['score'])=>'Score mismatch',
                    default=>'',
                };
                if ($problem) ++$stats['pending'];
                else {
                    if ($m['contributed'] || $this->actor===$r['actor_id']) $independent=false;
                    if ($r['hold']!=='') ++$stats['held'];
                    if ($r['kind']==='absent') ++$stats['absent'];
                    else {
                        ++$stats['evaluated'];
                        if (in_array($r['score']['status'],['pass','grace'],true)) ++$stats['passed'];
                    }
                }
                $items[]=['paper_id'=>$p['id'],'candidate_id'=>$student['candidate_id'],'student_id'=>$student['student_id'],
                    'name'=>$student['name'],'roll_number'=>$student['roll_number'],'session'=>$b['session_name'],
                    'cycle'=>$b['cycle']['code'],'term'=>$b['cycle']['term'],'type'=>$b['cycle']['exam_type'],
                    'program'=>$b['mapping']['program'],'subject'=>$b['mapping']['subject_name'],'subject_id'=>$b['subject_id'],
                    'sitting'=>$b['sitting'],'policy'=>$b['label'],'paper_digest'=>$p['digest'],'problem'=>$problem,
                    'revision_id'=>$m['revision_id'],'result_digest'=>$m['digest'],'entry_id'=>$m['entry_id'],
                    'verified_by'=>$r['actor_id'] ?? null,'hold'=>$r['hold'] ?? '','score'=>$r['score'] ?? null,
                    'marks'=>$r['marks'] ?? [],'components'=>$sheet['policy']['components']];
                $rule=$b['policy']['attempts'] ?? null;
                if ($rule && $b['cycle']['exam_type']!=='midterm') {
                    $items[array_key_last($items)]['attempt']=['rule'=>$rule,'session'=>$b['cycle']['session_id'],
                        'admission'=>$student['admission_id'],'program'=>$b['technology_id'],'version'=>$b['version_digest'],
                        'version_id'=>$b['version_id'],'class'=>$student['academic_class_id'],'section'=>$student['section']];
                    if (isset($b['policy']['progression'])) {
                        $items[array_key_last($items)]['progression']=$b['policy']['progression'];
                    }
                }
            }
        }
        if ($stats['pending']) $issues[]='Resolve all pending results and entry checks.';
        else {
            try {
                if ($poolPolicies) {
                    $items=self::allocateReleaseGrace($items,$poolPolicies);
                    foreach ($items as $item) if ($item['pool']['awarded'] ?? false) ++$stats['passed'];
                }
                if (array_column($items,'attempt')) $this->selectOfficialAttempts($items,$scope['cycle']['session_id'],$cycle);
            }
            catch (DomainException $error) { $issues[]=$error->getMessage(); }
        }
        $current=$this->query('SELECT publication_id FROM exam_current_publications WHERE institution_id=? AND cycle_id=?',
            'ii',$this->tenant,$cycle)->get_result()->fetch_column() ?: null;
        $last=$this->query('SELECT id,revision,state,manifest_digest,requested_by,reason,decided_by,decision_reason,decided_at
            FROM exam_publications WHERE institution_id=? AND cycle_id=? ORDER BY revision DESC LIMIT 1',
            'ii',$this->tenant,$cycle)->get_result()->fetch_assoc();
        $changes=[];
        if ($current) {
            // Keep the prior gazette unbuffered. Only changed scores need to survive the comparison.
            $remaining=[];
            foreach ($items as $index=>$item) $remaining[$item['paper_id'].':'.$item['candidate_id']]=$index;
            $existing=$this->query('SELECT paper_id,candidate_id,snapshot_json,digest FROM exam_publication_items
                WHERE institution_id=? AND cycle_id=? AND publication_id=?','iii',$this->tenant,$cycle,$current);
            $existing->bind_result($pid,$cid,$json,$hash);
            try {
                while ($existing->fetch()) {
                    $key=$pid.':'.$cid;
                    if (!isset($remaining[$key]) || !hash_equals($hash,hash('sha256',$json))) {
                        throw new DomainException('Previous gazette is inconsistent.');
                    }
                    $index=$remaining[$key];
                    unset($remaining[$key]);
                    $item=$items[$index];
                    $prior=json_decode($json,true,64,JSON_THROW_ON_ERROR);
                    if ($prior['paper_id']!==$pid || $prior['candidate_id']!==$cid) {
                        throw new DomainException('Previous gazette binding changed.');
                    }
                    if ($prior['revision_id']!==$item['revision_id'] || (!$stats['pending'] && self::canonical($prior['score'])!==self::canonical($item['score'] ?? []))) {
                        $changes[$index]=['candidate_id'=>$item['candidate_id'],'paper_id'=>$item['paper_id'],'before'=>$prior['score'],
                            'was_held'=>$prior['hold']!=='','name'=>$item['name'],'subject'=>$item['subject'],'after'=>$item['score'],
                            'held'=>$item['hold']!=='','roll_number'=>$item['roll_number']];
                    }
                }
            } finally { $existing->close(); }
            if ($remaining) throw new DomainException('Previous publication is incomplete.');
            ksort($changes);
            $changes=array_values($changes);
        }
        $reviews=$this->query("SELECT r.id,r.publication_id,r.candidate_id,p.revision,MIN(JSON_UNQUOTE(JSON_EXTRACT(i.snapshot_json,'$.roll_number'))) AS roll_number
            ,EXISTS(SELECT 1 FROM exam_enrollment_reviews er WHERE er.institution_id=r.institution_id AND er.review_id=r.id) AS enrollment
            FROM exam_release_reviews r JOIN exam_publications p ON p.institution_id=r.institution_id AND p.cycle_id=r.cycle_id AND p.id=r.publication_id
            JOIN exam_publication_items i ON i.institution_id=r.institution_id AND i.cycle_id=r.cycle_id AND i.publication_id=r.publication_id
                AND i.candidate_id=r.candidate_id WHERE r.institution_id=? AND r.cycle_id=? AND r.reviewed_at IS NULL
            GROUP BY r.id,r.publication_id,r.candidate_id,p.revision ORDER BY r.id",'ii',$this->tenant,$cycle)->get_result()->fetch_all(MYSQLI_ASSOC);
        // Match gazette verification without making a second full copy of the manifest.
        $ctx=hash_init('sha256');
        $header=self::canonical([$scope['digest'],$a['revision'],$current]);
        hash_update($ctx,substr($header,0,-1).',[');
        foreach ($items as $index=>$item) {
            $json=self::canonical($item);
            hash_update($ctx,($index?',':'').$json);
            if ($verifyStored) {
                $scope['proofs'][$item['paper_id'].':'.$item['candidate_id']]=[
                    $item['revision_id'],(int)($item['hold']!==''),hash('sha256',$json)];
            }
        }
        hash_update($ctx,']]');
        $digest=hash_final($ctx);
        return $scope+compact('stats','issues','independent','items','current','last','changes','reviews')+['manifest'=>$digest];
    }

    private static function allocateReleaseGrace(array $items,array $policies): array
    {
        $groups=[];
        foreach ($items as $i=>$item) $groups[$item['candidate_id']][]=$i;
        foreach ($groups as $indices) {
            $papers=[];
            $pool=null;
            $individual=false;
            foreach ($indices as $i) {
                $item=$items[$i];
                $policy=$policies[$item['paper_id']] ?? null;
                if (!$policy) { $individual=true; continue; }
                $rule=$policy['rule'];
                $rule['points']=ExamEvaluator::units($rule['points'],'cycle budget');
                if ($pool && $pool!==$rule) throw new DomainException('Resolve conflicting grace budgets for this candidate.');
                $pool=$rule;
                $subject=$item['subject_id'];
                if (isset($papers[$subject])) throw new DomainException('Shared grace requires one sitting per subject in this cycle.');
                $score=$item['score']['status']==='absent' ? $item['score'] :
                    ExamEvaluator::evaluateScore($policy['scoring'],$item['marks']);
                $papers[$subject]=['index'=>$i,'code'=>$policy['code'],'score'=>$score];
            }
            if (!$pool) continue;
            if ($individual) throw new DomainException('A candidate cannot mix shared and individual grace in one cycle.');
            $rule=$policies[$items[$indices[0]]['paper_id']]['rule'];
            foreach (ExamGracePool::allocate($rule,$papers) as $subject=>$decision) {
                $paper=$papers[$subject];
                $i=$paper['index'];
                $items[$i]['pool']=$decision+['code'=>$paper['code'],'rule'=>$rule];
                if ($decision['awarded']) $items[$i]['score']=$paper['score'];
            }
        }
        return $items;
    }

    private function selectOfficialAttempts(array &$items,int $session,int $cycle): void
    {
        $groups=[];
        foreach ($items as $index=>$item) {
            if (!isset($item['attempt'])) continue;
            $key=$item['subject_id'].':'.$item['student_id'];
            if (isset($groups[$key])) throw new DomainException('Two sittings include the same candidate and subject in this cycle.');
            $groups[$key]=['index'=>$index,'series'=>[$item]];
        }
        $published=$this->query("SELECT i.snapshot_json,i.digest,i.held,c.code,e.student_id,p.subject_id
            FROM exam_current_publications cp
            JOIN exam_cycles c ON c.institution_id=cp.institution_id AND c.id=cp.cycle_id
            JOIN exam_publications pub ON pub.institution_id=cp.institution_id AND pub.cycle_id=cp.cycle_id
                AND pub.id=cp.publication_id AND pub.state='published'
            JOIN exam_publication_items i ON i.institution_id=cp.institution_id AND i.cycle_id=cp.cycle_id AND i.publication_id=cp.publication_id
            JOIN exam_candidates e ON e.institution_id=i.institution_id AND e.cycle_id=i.cycle_id AND e.id=i.candidate_id
            JOIN exam_papers p ON p.institution_id=i.institution_id AND p.cycle_id=i.cycle_id AND p.id=i.paper_id
            WHERE cp.institution_id=? AND c.session_id=? AND c.id<>? AND c.exam_type<>'midterm'
            AND EXISTS(SELECT 1 FROM exam_papers t WHERE t.institution_id=cp.institution_id AND t.cycle_id=? AND t.subject_id=p.subject_id)",
            'iiii',$this->tenant,$session,$cycle,$cycle);
        $published->bind_result($snapshot,$digest,$held,$code,$studentId,$subjectId);
        $fields=array_flip(['attempt','subject_id','student_id','cycle','type','hold','paper_id','revision_id','result_digest','score']);
        try {
            while ($published->fetch()) {
                $key=$subjectId.':'.$studentId;
                if (!isset($groups[$key])) continue;
                $codes=$groups[$key]['series'][0]['attempt']['rule']['cycles'];
                if (!in_array($code,$codes,true)) continue;
                $prior=json_decode($snapshot,true,32,JSON_THROW_ON_ERROR);
                if (!hash_equals($digest,hash('sha256',$snapshot)) || !isset($prior['attempt'])
                    || $prior['cycle']!==$code || ($prior['hold']!=='')!==(bool)$held) {
                    throw new DomainException('An earlier publication has incompatible or incomplete attempt evidence.');
                }
                $groups[$key]['series'][]=array_intersect_key($prior,$fields);
            }
        } finally { $published->close(); }
        foreach ($groups as $group) {
            $items[$group['index']]['selection']=ExamAttemptSelection::decide($group['series']);
        }
    }

    public function resolveReleaseReview(int $cycle,int $review,string $reason): array
    {
        return $this->policyChange(function() use($cycle,$review,$reason) {
            $this->authorize('exam_results');
            $this->authorize('exam_publish');
            $reason=trim($reason);
            if (!$reason || mb_strlen($reason)>500) throw new InvalidArgumentException('Describe the downstream checks completed.');
            if ($this->query('SELECT id FROM exam_enrollment_reviews WHERE institution_id=? AND review_id=?',
                'ii',$this->tenant,$review)->get_result()->num_rows) throw new DomainException('Use Enrollment reviews for this correction.');
            $update=$this->query('UPDATE exam_release_reviews SET reviewed_by=?,reviewed_at=UTC_TIMESTAMP(),resolution=?
                WHERE institution_id=? AND cycle_id=? AND id=? AND reviewed_at IS NULL','isiii',$this->actor,$reason,$this->tenant,$cycle,$review);
            if ($update->affected_rows!==1) throw new DomainException('Review unavailable or already resolved.');
            return ['id'=>$cycle,'change'=>'reconciled','review_id'=>$review];
        },'EXAM_RELEASE_CHANGED','exam_cycle');
    }

    public function gazette(int $cycle,int $publication=0,int $paper=0,int $page=1,bool $export=false): array
    {
        if ($page<1 || $paper<0 || $publication<0 || ($export && !$publication)) {
            throw new DomainException('Select a published revision and valid scope.');
        }
        $result=[];
        $this->policyChange(function() use($cycle,$publication,$paper,$page,$export,&$result) {
            $this->authorize('exam_results');
            $this->authorize('exam_audit_view');
            if ($export) $this->authorize('exam_export');
            $history=$this->query("SELECT p.id,p.revision,p.previous_id,p.decided_at,p.manifest_digest,
                (p.id=c.publication_id) AS current_release FROM exam_publications p
                JOIN exam_current_publications c ON c.institution_id=p.institution_id AND c.cycle_id=p.cycle_id
                WHERE p.institution_id=? AND p.cycle_id=? AND p.state='published' ORDER BY p.revision DESC",
                'ii',$this->tenant,$cycle)->get_result()->fetch_all(MYSQLI_ASSOC);
            $release=null;
            foreach ($history as $h) {
                if ($publication ? $publication===$h['id'] : $h['current_release']) $release=$h;
            }
            if (!$release) throw new DomainException('No matching published revision.');
            $id=$release['id'];
            // Reconstruct the exact signed-off input from the immutable authority history.
            $authorities=$this->query("SELECT scope_digest,revision FROM exam_cycle_authority
                WHERE institution_id=? AND cycle_id=? AND mode='managed' ORDER BY revision DESC",
                'ii',$this->tenant,$cycle)->get_result();
            // Hash the canonical list incrementally, including papers outside the requested filter.
            $contexts=[];
            while ($a=$authorities->fetch_assoc()) {
                $ctx=hash_init('sha256');
                $header=self::canonical([$a['scope_digest'],$a['revision'],$release['previous_id']]);
                hash_update($ctx,substr($header,0,-1).',[');
                $contexts[]=$ctx;
            }
            $stored=$this->query('SELECT i.snapshot_json,i.digest,i.paper_id,i.candidate_id,c.student_id,i.result_revision_id,i.held
                FROM exam_publication_items i
                JOIN exam_candidates c ON c.institution_id=i.institution_id AND c.cycle_id=i.cycle_id AND c.id=i.candidate_id
                WHERE i.institution_id=? AND i.cycle_id=? AND i.publication_id=? ORDER BY i.paper_id,c.admission_id',
                'iii',$this->tenant,$cycle,$id);
            $r=[];
            $stored->bind_result($r['snapshot_json'],$r['digest'],$r['paper_id'],$r['candidate_id'],$r['student_id'],$r['result_revision_id'],$r['held']);
            $papers=[];
            $rows=[];
            $total=0;
            $outcomes=[];
            $performance=new ExamPerformance();
            $separator='';
            try {
                if ($export) {
                    require_once __DIR__.'/student_security_helpers.php';
                    $stream=fopen('php://memory','w+');
                    if (!$stream) throw new RuntimeException('CSV unavailable.');
                }
                while ($stored->fetch()) {
                    $entry=json_decode($r['snapshot_json'],true,64,JSON_THROW_ON_ERROR);
                    if (!hash_equals($r['digest'],hash('sha256',$r['snapshot_json']))
                        || $entry['paper_id']!==$r['paper_id'] || $entry['candidate_id']!==$r['candidate_id']
                        || $entry['student_id']!==$r['student_id'] || $entry['revision_id']!==$r['result_revision_id']
                        || ($entry['hold']!=='')!==(bool)$r['held']) throw new DomainException('Invalid gazette entry.');
                    foreach ($contexts as $ctx) hash_update($ctx,$separator.$r['snapshot_json']);
                    $separator=',';
                    $papers[$r['paper_id']]=$entry['program'].' · '.$entry['subject'].' · '.$entry['sitting'].' (#'.$r['paper_id'].')';
                    if ($paper && $paper!==$r['paper_id']) continue;
                    ++$total;
                    $score=$r['held'] ? ['status'=>'held'] : $entry['score'];
                    $status=$score['status'];
                    $outcomes[$status]=($outcomes[$status] ?? 0)+1;
                    if (!$export) $performance->add($score,$entry['program'],$r['paper_id'],$papers[$r['paper_id']]);
                    if (!$export && ($total<=($page-1)*25 || $total>$page*25)) continue;
                    $rounding=$score['rounding_note'] ?? '';
                    if ($score['status']==='grace' && ($score['grace_awarded'] ?? null)==='0.00') {
                        $rounding='Grace awarded under 0.005 percentage points.';
                    }
                    $components=[];
                    if (!$r['held'] && $entry['marks']) {
                        foreach ($entry['components'] as $part) {
                            $key=$part['key'];
                            $components[]=$key.' '.$entry['marks'][$key].'/'.$part['max'].' ('.($part['weight_bps']/100).'% weight)'.
                                (in_array($key,$score['failed_minima'],true)?' below minimum':'');
                        }
                    }
                    $row=['Revision'=>$release['revision'],'Release'=>$release['current_release']?'Current':'Superseded',
                        'Session'=>$entry['session'],'Cycle'=>$entry['cycle'],'Paper'=>$r['paper_id'],'Program'=>$entry['program'],
                        'Subject'=>$entry['subject'],'Sitting'=>$entry['sitting'],'Roll'=>$entry['roll_number'],'Student'=>$entry['name'],
                        'Policy'=>$entry['policy'],'Official at release'=>isset($entry['selection'])?($entry['selection']['official'] ?? 'Pending review'):'',
                        'Selection rule'=>$entry['selection']['method'] ?? '',
                        'Shared grace'=>$r['held']?'':($entry['pool']['reason'] ?? ''),'Components'=>implode(' | ',$components),'Grace'=>$score['grace_awarded'] ?? '',
                        'Rounding'=>$rounding,'Status'=>$score['status'],'Percentage'=>$score['final_percentage'] ?? '', 'Grade'=>$score['grade'] ?? ''];
                    if (!$export) {
                        $rows[]=$row;
                        continue;
                    }
                    if ($total===1 && fputcsv($stream,array_keys($row),',','"','')===false) {
                        throw new RuntimeException('CSV header unavailable.');
                    }
                    $cells=array_map(static function($cell) {
                        $value=trim((string)$cell);
                        return $value==='0' ? '0' : sanitizeCSVValue($value,true);
                    },$row);
                    if (fputcsv($stream,$cells,',','"','')===false) throw new RuntimeException('CSV unavailable.');
                }
            } finally { $stored->close(); }
            $verified=false;
            foreach ($contexts as $ctx) {
                hash_update($ctx,']]');
                if (hash_equals($release['manifest_digest'],hash_final($ctx))) { $verified=true; break; }
            }
            if (!$verified || !$total) throw new DomainException('Gazette integrity or paper selection failed.');
            $pages=(int)ceil($total/25);
            if ($page>$pages) throw new DomainException('Page outside the selected gazette.');
            if ($export) {
                // The private buffer is returned only after complete verification and a successful audit.
                rewind($stream);
                $csv=stream_get_contents($stream);
                fclose($stream);
                if ($csv===false) throw new RuntimeException('CSV unavailable.');
                $result=compact('csv','total');
            } else {
                $result=compact('history','release','papers','page','pages','total','paper','rows','outcomes');
                $result['performance']=$performance->report();
            }
            return ['id'=>$cycle,'change'=>$export?'exported':'viewed','publication_id'=>$id,
                'paper_id'=>$paper,'count'=>$total,'revision'=>$release['revision']];
        },'EXAM_GAZETTE_ACCESSED','exam_cycle');
        return $result;
    }

    /** Project display fields only after the full manifest has been computed. */
    public function publicationPanel(int $cycle): array
    {
        $view=$this->publication($cycle);
        $view['paper_components']=[];
        $fields=array_flip(['paper_id','subject_id','name','roll_number','subject','sitting','program',
            'policy','problem','hold','score','marks','pool','selection']);
        foreach ($view['items'] as &$item) {
            $view['paper_components'][$item['paper_id']] ??= $item['components'];
            $item=array_intersect_key($item,$fields);
        }
        unset($item);
        return $view;
    }

    public function publication(int $cycle): array
    {
        $this->authorize('exam_publish');
        if (!$this->conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException('Release preview unavailable.');
        }
        try { return $this->releasePreview($this->releaseScope($cycle,false),false); }
        finally { $this->conn->rollback(); }
    }

    public function publish(int $cycle,string $action,int $expected,string $digest,string $reason,int $holds): array
    {
        return $this->policyChange(function() use($cycle,$action,$expected,$digest,$reason,$holds) {
            $this->authorize('exam_publish');
            $note=trim($reason);
            if (!$note || mb_strlen($note)>500) throw new InvalidArgumentException('Enter a publication reason up to 500 characters.');
            $view=$this->releasePreview($this->releaseScope($cycle,true),true,$action==='published');
            $last=$view['last'];
            $pending=($last['state'] ?? null)==='pending';
            $revision=$last['revision'] ?? 0;
            $response=static fn($id)=>['id'=>$cycle,'change'=>$action,'publication_id'=>$id,'manifest'=>$digest];
            if ($last && $last['state']===$action && $last['manifest_digest']===$digest
                && ($pending?$last['requested_by']:$last['decided_by'])===$this->actor
                && ($pending?$last['reason']:$last['decision_reason'])===$note && $revision===$expected+(int)$pending) {
                return $response($last['id']);
            }
            if ($revision!==$expected) throw new DomainException('The release changed. Refresh and check the manifest.');
            if (!$pending && in_array($action,['published','rejected'],true)) {
                throw new DomainException('This release is no longer awaiting approval. Refresh the cycle.');
            }
            if ($action!=='rejected' && ($view['issues'] || $holds!==$view['stats']['held'] || !hash_equals($view['manifest'],$digest))) {
                throw new DomainException('Release blocked. Refresh and reconcile all results and holds.');
            }
            if ($action==='pending' && !$pending) {
                if ($view['current'] && !$view['changes']) throw new DomainException('No corrected results to release.');
                $id=$this->query('INSERT INTO exam_publications(institution_id,cycle_id,revision,previous_id,
                    manifest_digest,requested_by,reason) VALUES(?,?,?,?,?,?,?)','iiiisis',$this->tenant,$cycle,
                    $revision+1,$view['current'],$digest,$this->actor,$note)->insert_id;
                foreach (array_chunk($view['items'],100) as $chunk) {
                    $rows=[];
                    foreach ($chunk as $item) {
                        $json=self::canonical($item);
                        array_push($rows,$this->tenant,$cycle,$id,$item['paper_id'],$item['candidate_id'],$item['revision_id'],
                            (int)($item['hold']!==''),$json,hash('sha256',$json));
                    }
                    $values=implode(',',array_fill(0,count($chunk),'(?,?,?,?,?,?,?,?,?)'));
                    $this->query('INSERT INTO exam_publication_items(institution_id,cycle_id,publication_id,paper_id,
                        candidate_id,result_revision_id,held,snapshot_json,digest) VALUES '.$values,
                        str_repeat('iiiiiiiss',count($chunk)),...$rows);
                }
                return $response($id);
            }
            if (!$pending || !in_array($action,['published','rejected'],true) || $last['manifest_digest']!==$digest
                || ($action==='published' && (!$view['independent'] || $last['requested_by']===$this->actor))) {
                throw new DomainException('The approved release requires an unchanged manifest and an independent controller.');
            }
            $id=$last['id'];
            if ($action==='published') {
                $this->checkReleaseRequester($last['requested_by'],'exam_publish');
                $stored=$this->query('SELECT paper_id,candidate_id,result_revision_id,held,snapshot_json,digest
                    FROM exam_publication_items WHERE institution_id=? AND cycle_id=? AND publication_id=? FOR UPDATE',
                    'iii',$this->tenant,$cycle,$id);
                $stored->bind_result($pid,$cid,$revisionId,$held,$snapshot,$hash);
                try {
                    while ($stored->fetch()) {
                        $key=$pid.':'.$cid;
                        $expectedItem=$view['proofs'][$key] ?? null;
                        if (!$expectedItem || $expectedItem[0]!==$revisionId || $expectedItem[1]!==$held
                            || !hash_equals($expectedItem[2],$hash) || !hash_equals($hash,hash('sha256',$snapshot))) {
                            throw new DomainException('Publication integrity check failed.');
                        }
                        unset($view['proofs'][$key]);
                    }
                } finally { $stored->close(); }
                if ($view['proofs']) throw new DomainException('Incomplete publication.');
                if (!$view['current']) {
                    $this->query('INSERT INTO exam_current_publications(institution_id,cycle_id,publication_id) VALUES(?,?,?)',
                        'iii',$this->tenant,$cycle,$id);
                } else {
                    $pointer=$this->query('UPDATE exam_current_publications SET publication_id=? WHERE institution_id=? AND cycle_id=? AND publication_id=?',
                        'iiii',$id,$this->tenant,$cycle,$view['current']);
                    if ($pointer->affected_rows!==1) throw new DomainException('Another release was published.');
                    foreach (array_chunk(array_unique(array_column($view['changes'],'candidate_id')),100) as $batch) {
                        $values=implode(',',array_fill(0,count($batch),'(?,?,?,?)'));
                        $params=[];
                        foreach ($batch as $cid) array_push($params,$this->tenant,$cycle,$id,$cid);
                        $this->query('INSERT INTO exam_release_reviews(institution_id,cycle_id,publication_id,candidate_id)
                            VALUES '.$values,str_repeat('iiii',count($batch)),...$params);
                    }
                    $this->openEnrollmentReviews($id,$view['changes']);
                }
            }
            $updated=$this->query("UPDATE exam_publications SET state=?,decided_by=?,decision_reason=?,decided_at=UTC_TIMESTAMP()
                WHERE institution_id=? AND cycle_id=? AND id=? AND state='pending'",'sisiii',$action,$this->actor,$note,
                $this->tenant,$cycle,$id);
            if ($updated->affected_rows!==1) throw new DomainException('Publication changed.');
            return $response($id);
        },'EXAM_RELEASE_CHANGED','exam_cycle');
    }
}
