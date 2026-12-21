<?php
declare(strict_types=1);

require_once __DIR__.'/ExamPolicyReadinessService.php';

trait AcademicExamConversion
{
    private function conversionAccess(): void
    {
        foreach (['academic_policy_assign','exam_results','academic_policy_edit','exam_policy_convert'] as $permission) {
            $this->authorize($permission);
        }
    }

    public function conversionInventory(): array
    {
        $this->conversionAccess();
        $sources=$this->query('SELECT id,name,is_active,is_default FROM exam_policies WHERE institution_id=? ORDER BY id',
            'i',$this->tenant)->get_result()->fetch_all(MYSQLI_ASSOC);
        $inventory=(new ExamPolicyReadinessService($this->conn,$this->tenant))->inventory();
        $sessions=$this->query('SELECT r.academic_session_id AS id,s.name,COUNT(*) AS total
            FROM examination_results r LEFT JOIN academic_sessions s ON s.institution_id=r.institution_id AND s.id=r.academic_session_id
            WHERE r.institution_id=? GROUP BY r.academic_session_id,s.name ORDER BY r.academic_session_id DESC',
            'i',$this->tenant)->get_result()->fetch_all(MYSQLI_ASSOC);
        return compact('sources','inventory','sessions');
    }

    /** Preserve the original row and its exact stored fields. No inferred exam date or grade. */
    public function legacyResults(int $session,int $page,string $expected=''): array
    {
        if ($session<=0 || $page<1 || $page>10000000 || ($page>1 && !$expected)) throw new InvalidArgumentException('Choose a valid session page.');
        $result=[];
        $this->policyChange(function() use($session,$page,$expected,&$result) {
            $this->conversionAccess();
            $this->authorize('exam_audit_view');
            $hash=hash_init('sha256');
            $total=0;
            $rows=[];
            $offset=($page-1)*25;
            $cursor=0;
            do {
                $batch=$this->query('SELECT r.* FROM examination_results r WHERE r.institution_id=? AND r.academic_session_id=?
                    AND r.id>? ORDER BY r.id LIMIT 250','iii',$this->tenant,$session,$cursor)->get_result();
                while ($row=$batch->fetch_assoc()) {
                    $cursor=$row['id'];
                    hash_update($hash,self::canonical($row)."\n");
                    if ($total++<$offset || count($rows)>=25) continue;
                    $flags=[];
                    if (($row['status']==='absent')!==(bool)$row['is_absent'] ||
                        ($row['status']==='withheld')!==(bool)$row['is_withheld']) $flags[]='Status flag mismatch';
                    if (in_array($row['status'],['fail','pass','grace'],true) &&
                        (!$row['grade'] || $row['final_percentage']===null || ($row['status']==='fail')!==($row['grade']==='F'))) {
                        $flags[]='Grade or percentage mismatch';
                    }
                    if ($row['component_marks']!==null && !is_array(json_decode($row['component_marks'],true))) $flags[]='Invalid component data';
                    $display=array_intersect_key($row,array_flip(['id','policy_id','subject_id','status','is_absent','is_withheld','created_at','updated_at']));
                    if (!$row['is_withheld'] && $row['status']!=='withheld') {
                        $display+=array_intersect_key($row,array_flip(['sessional_marks','board_marks','theory_marks','practical_marks',
                            'component_marks','raw_percentage','weighted_percentage','grace_marks','final_percentage','grade']));
                    }
                    $rows[]=$display+['flags'=>$flags];
                }
            } while ($batch->num_rows===250);
            $digest=hash_final($hash);
            if (!$rows || ($expected!=='' && !hash_equals($digest,$expected))) throw new DomainException('Legacy records changed or unavailable. Reload the inventory.');
            $result=compact('rows','session','page','total','digest')+['pages'=>(int)ceil($total/25)];
            return ['id'=>$session,'change'=>'legacy evidence reviewed','count'=>$total,'digest'=>$digest,'page'=>$page];
        },'EXAM_LEGACY_REVIEWED','academic_session');
        return $result;
    }

    private function legacySource(int $source,bool $lock): array
    {
        $suffix=$lock?' FOR UPDATE':'';
        $policy=$this->query('SELECT id,name,board_label,result_label,pass_percentage,grace_marks_limit,is_default,is_active
            FROM exam_policies WHERE institution_id=? AND id=?'.$suffix,'ii',$this->tenant,$source)->get_result()->fetch_assoc();
        if (!$policy) throw new DomainException('Legacy policy unavailable.');
        $policy['components']=$this->query('SELECT id,component_key,label,weight_percentage,max_marks,sort_order
            FROM exam_policy_components WHERE institution_id=? AND policy_id=? ORDER BY sort_order,id'.$suffix,
            'ii',$this->tenant,$source)->get_result()->fetch_all(MYSQLI_ASSOC);
        $policy['rules']=$this->query('SELECT id,rule_group,fee_head_label,fee_plan_item_id,required_status,is_active
            FROM admit_card_clearance_rules WHERE institution_id=? AND policy_id=? ORDER BY id'.$suffix,
            'ii',$this->tenant,$source)->get_result()->fetch_all(MYSQLI_ASSOC);
        return $policy;
    }

    private function conversionData(int $source,array $input,bool $lock): array
    {
        $this->conversionAccess();
        $policy=$this->legacySource($source,$lock);
        $digest=hash('sha256',self::canonical($policy));
        $existing=$this->query('SELECT version_id,mapping_digest FROM exam_policy_conversions
            WHERE institution_id=? AND source_id=? AND source_digest=?'.($lock?' FOR UPDATE':''),
            'iis',$this->tenant,$source,$digest)->get_result()->fetch_assoc();
        $issues=[];
        $definition=null;
        try {
            $definition=ExamPolicyReadinessService::scoringDraft($policy,$input['grades'] ?? null);
        } catch (InvalidArgumentException $e) { $issues[]=$e->getMessage(); }
        $fees=[];
        $links=[];
        $available=array_column($this->entryItems(),null,'id');
        foreach ($policy['rules'] as $rule) {
            if (!$rule['is_active']) continue;
            $id=$rule['id'];
            $item=$rule['fee_plan_item_id'];
            if (!$item || !isset($available[$item])) $item=$input['fees'][$id] ?? null;
            if (!is_int($item) || !isset($available[$item])) {
                $issues[]='Choose an active fee item for rule #'.$id.'.';
                continue;
            }
            $links[$id]=$available[$item];
            $fees[]=['item'=>$item,'mode'=>$rule['required_status']];
        }
        if ($definition && $fees) {
            $definition['eligibility']=['version'=>'entry-v1','attendance_bps'=>null,'fees'=>$fees];
            try { ExamEligibility::scoring($definition); }
            catch (InvalidArgumentException $e) { $issues[]=$e->getMessage(); }
        }
        $session=$input['session_id'] ?? 0;
        $program=$input['technology_id'] ?? 0;
        if (!is_int($session) || !is_int($program)) throw new InvalidArgumentException('Select the target session and program.');
        $scope=$this->query('SELECT s.id AS session_id,s.name AS session_name,t.id AS technology_id,t.name AS program
            FROM academic_sessions s JOIN departments d ON d.institution_id=s.institution_id AND d.archived_at IS NULL
            JOIN technologies t ON t.dept_id=d.id AND t.archived_at IS NULL
            WHERE s.institution_id=? AND s.id=? AND t.id=?'.($lock?' FOR UPDATE':''),
            'iii',$this->tenant,$session,$program)->get_result()->fetch_assoc();
        if (!$scope) $issues[]='Select an available session and program.';
        $mapping=compact('policy','digest','scope','links','definition');
        $manifest=hash('sha256',self::canonical($mapping));
        return compact('mapping','manifest','existing','issues');
    }

    public function previewConversion(int $source,array $input): array
    {
        if (!$this->conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException('Snapshot unavailable.');
        }
        try { return $this->conversionData($source,$input,false); }
        finally { $this->conn->rollback(); }
    }

    public function convertLegacy(int $source,array $input,string $manifest): array
    {
        return $this->policyChange(function() use($source,$input,$manifest) {
            $view=$this->conversionData($source,$input,true);
            if ($view['issues'] || !hash_equals($view['manifest'],$manifest)) throw new DomainException('Review the current source, mappings and scope again.');
            $mapping=$view['mapping'];
            $digest=$mapping['digest'];
            if ($view['existing']) {
                if (!hash_equals($view['existing']['mapping_digest'],$manifest)) throw new DomainException('This source was already mapped. Open its existing draft.');
                $version=$view['existing']['version_id'];
                $this->read($version,true);
                $change='conversion retrieved';
            } else {
                $code='LEGACY_'.$source.'_'.strtoupper(substr($digest,0,16));
                $version=$this->appendDraft($code,0,$mapping['definition'])['id'];
                $this->query('INSERT INTO exam_policy_conversions (institution_id,source_id,source_digest,version_id,mapping_json,mapping_digest)
                    VALUES(?,?,?,?,?,?)','iisiss',$this->tenant,$source,$digest,$version,self::canonical($mapping),$manifest);
                $change='converted to draft';
            }
            return ['id'=>$version,'change'=>$change,'source_id'=>$source,'digest'=>$digest,'manifest'=>$manifest];
        },'EXAM_POLICY_CONVERTED','academic_policy_version');
    }

    private function conversionOrigin(int $policy): ?array
    {
        $row=$this->query('SELECT m.* FROM exam_policy_conversions m JOIN academic_policy_versions v
            ON v.institution_id=m.institution_id AND v.id=m.version_id WHERE m.institution_id=? AND v.policy_id=?',
            'ii',$this->tenant,$policy)->get_result()->fetch_assoc();
        if (!$row) return null;
        if (!hash_equals($row['mapping_digest'],hash('sha256',$row['mapping_json']))) throw new DomainException('Source mapping could not be verified.');
        $mapping=json_decode($row['mapping_json'],true,24,JSON_THROW_ON_ERROR);
        if (!hash_equals($row['source_digest'],hash('sha256',self::canonical($mapping['policy']))) ||
            $row['source_id']!==$mapping['policy']['id']) throw new DomainException('Source policy could not be verified.');
        return $mapping+['manifest'=>$row['mapping_digest']];
    }
}
