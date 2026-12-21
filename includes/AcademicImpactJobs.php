<?php
declare(strict_types=1);
require_once __DIR__.'/SecurityHelper.php';

/** Owner-scoped aggregate comparisons. Checkpoints never authorize activation or publication. */
trait AcademicImpactJobs
{
    private const IMPACT_BATCH=2000;
    private const IMPACT_ACTIVE=['queued','running','checking'];

    private function impactBinding(array $row): array
    {
        return ['exam-impact-v1',$this->tenant,$this->actor,$row['id'],$row['version_id'],
            $row['scope_json'],$row['state'],$row['revision'],$row['processed']];
    }

    private function sealImpact(array $row,array $data): string
    {
        $sealed=SecurityHelper::encrypt(self::canonical([$this->impactBinding($row),$data]));
        return self::canonical(['sealed'=>$sealed]);
    }

    private function openImpact(array $row): array
    {
        $value=$row['state']==='complete'?$row['summary_json']:$row['checkpoint_json'];
        $sealed=json_decode((string)$value,true,4)['sealed'] ?? null;
        // Never accept the helper's legacy unauthenticated formats for job data.
        if (is_string($sealed) && str_starts_with($sealed,base64_encode('SEC_V1'))) {
            $decoded=json_decode(SecurityHelper::decrypt($sealed),true,16);
            if (($decoded[0] ?? null)===$this->impactBinding($row) && is_array($decoded[1] ?? null)) {
                return $decoded[1];
            }
        }
        throw new DomainException('Comparison integrity check failed. Queue a new summary.');
    }

    private function impactJobRow(bool $lock=false): ?array
    {
        $this->authorize('academic_policy_assign');
        $this->authorize('exam_results');
        return $this->query('SELECT * FROM exam_impact_jobs WHERE institution_id=? AND actor_id=?
            ORDER BY id DESC LIMIT 1'.($lock?' FOR UPDATE':''),'ii',$this->tenant,$this->actor)
            ->get_result()->fetch_assoc();
    }

    public function impactJob(): ?array
    {
        $row=$this->impactJobRow();
        if (!$row) return null;
        return ['id'=>$row['id'],'state'=>$row['state'],'revision'=>$row['revision'],'processed'=>$row['processed'],
            'updated'=>$row['updated_utc'],'version'=>$row['version_id'],
            'scope'=>json_decode($row['scope_json'],true,8,JSON_THROW_ON_ERROR),
            'summary'=>$row['state']==='complete'?$this->openImpact($row):null];
    }

    private static function impactRulesDigest(array $context): string
    {
        [$plans,$versions,$unavailable]=$context;
        return hash('sha256',self::canonical([ExamEvaluator::VERSION,self::IMPACT_BATCH,$plans,$versions,$unavailable]));
    }

    public function queueImpact(int $version,array $input): array
    {
        if ($version<0 || empty($input['session_id'])) throw new InvalidArgumentException('Select an academic session.');
        return $this->policyChange(function() use ($version,$input) {
            $previous=$this->impactJobRow(true);
            if ($previous && in_array($previous['state'],self::IMPACT_ACTIVE,true)) {
                throw new DomainException('Finish or cancel your current comparison first.');
            }
            $scope=$this->scopeInput(['ends_before'=>'']+$input,false,false);
            $digest=self::impactRulesDigest($this->impactContext($version,$scope));
            $checkpoint=['rules'=>$digest,'cursor'=>0,'hashes'=>[],'summary'=>['total'=>0,'excluded'=>[]]];
            $id=$this->query("INSERT INTO exam_impact_jobs(institution_id,actor_id,version_id,scope_json,state,
                created_utc,updated_utc) VALUES (?,?,?,?,'queued',UTC_TIMESTAMP(),UTC_TIMESTAMP())",
                'iiis',$this->tenant,$this->actor,$version,self::canonical($scope))->insert_id;
            $row=$this->impactJobRow(true);
            if (!$row || $row['id']!==$id || $this->query('UPDATE exam_impact_jobs SET checkpoint_json=?
                WHERE institution_id=? AND actor_id=? AND id=?','siii',$this->sealImpact($row,$checkpoint),
                $this->tenant,$this->actor,$id)->affected_rows!==1) {
                throw new RuntimeException('Comparison checkpoint unavailable.');
            }
            return ['id'=>$id,'change'=>'queued','digest'=>$digest,'version_id'=>$version,'scope'=>$scope];
        },'EXAM_IMPACT_JOB_CHANGED','exam_impact_job');
    }

    public function cancelImpact(int $id,int $revision): array
    {
        return $this->saveImpactProgress($id,$revision,'cancelled',null,null);
    }

    // Score outside the tenant write lock. A competing worker or cancellation invalidates this revision.
    private function saveImpactProgress(int $id,int $revision,string $state,?array $checkpoint,?array $summary): array
    {
        return $this->policyChange(function() use ($id,$revision,$state,$checkpoint,$summary) {
            $row=$this->impactJobRow(true);
            if (!$row || $row['id']!==$id || $row['revision']!==$revision || !in_array($row['state'],self::IMPACT_ACTIVE,true)) {
                throw new DomainException('Comparison already changed. Refresh the status.');
            }
            $processed=$checkpoint['summary']['total'] ?? $row['processed'];
            $next=['revision'=>$revision+1,'state'=>$state,'processed'=>$processed]+$row;
            $payload=$summary===null?null:$this->sealImpact($next,$summary);
            $update=$this->query('UPDATE exam_impact_jobs SET state=?,revision=revision+1,processed=?,checkpoint_json=?,
                summary_json=?,updated_utc=UTC_TIMESTAMP() WHERE institution_id=? AND actor_id=? AND id=? AND revision=?',
                'sissiiii',$state,$processed,$checkpoint===null?null:$this->sealImpact($next,$checkpoint),$payload,
                $this->tenant,$this->actor,$id,$revision);
            if ($update->affected_rows!==1) throw new RuntimeException('Comparison checkpoint failed.');
            return ['id'=>$id,'change'=>$state,'revision'=>$revision+1,'processed'=>$processed,
                'digest'=>$summary===null?null:hash('sha256',self::canonical($summary))];
        },'EXAM_IMPACT_JOB_CHANGED','exam_impact_job');
    }

    private function scoreImpactBatch(int $version,array $scope,array $context,array &$checkpoint): string
    {
        $tracking=[];
        $rows=$this->impactRows($scope,$checkpoint['cursor'],true);
        $part=$this->scoreImpactRows($version,$scope,$context,$rows,static function(array $entry): void {},$tracking);
        $summary=&$checkpoint['summary'];
        foreach (['total','compared','before','after','gained','lost','grades','changed'] as $key) {
            $summary[$key]=($summary[$key] ?? 0)+$part[$key];
        }
        foreach ($part['excluded'] as $reason=>$number) {
            $summary['excluded'][$reason]=($summary['excluded'][$reason] ?? 0)+$number;
        }
        foreach (['students','subjects','programs'] as $key) {
            $checkpoint[$key]=($checkpoint[$key] ?? [])+$tracking[$key];
            $summary[$key]=count($checkpoint[$key]);
        }
        if ($part['total']) {
            $checkpoint['cursor']=$tracking['cursor'];
            $checkpoint['hashes'][]=$part['evidence'];
        }
        return $part['total']===self::IMPACT_BATCH?'running':'checking';
    }

    // One consistent streaming read reconciles all blocks, including additions, deletions and scale changes.
    private function verifyImpactBatches(array $scope,array $scales,array $checkpoint): bool
    {
        $hashes=[];
        $count=0;
        $hash=hash_init('sha256');
        foreach (self::impactCursor($this->impactRows($scope,0)) as $row) {
            hash_update($hash,self::canonical([$row,$scales[$row['policy_id']] ?? []]));
            if (++$count%self::IMPACT_BATCH===0) {
                $hashes[]=hash_final($hash);
                $hash=hash_init('sha256');
            }
        }
        if ($count%self::IMPACT_BATCH) $hashes[]=hash_final($hash);
        return $count===$checkpoint['summary']['total'] && $hashes===$checkpoint['hashes'];
    }

    public function advanceImpact(int $id,int $revision): array
    {
        if (!$this->conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException('Comparison snapshot unavailable.');
        }
        try {
            $row=$this->impactJobRow();
            if (!$row || $row['id']!==$id || $row['revision']!==$revision || !in_array($row['state'],self::IMPACT_ACTIVE,true)) {
                throw new DomainException('Comparison already changed. Refresh the status.');
            }
            $version=$row['version_id'];
            $scope=json_decode($row['scope_json'],true,8,JSON_THROW_ON_ERROR);
            $state='stale';
            try {
                $checkpoint=$this->openImpact($row);
                $current=$this->scopeInput(['ends_before'=>'']+$scope,false,false);
                $context=$this->impactContext($version,$scope);
                $valid=self::canonical($current)===$row['scope_json']
                    && hash_equals($checkpoint['rules'],self::impactRulesDigest($context));
            } catch (DomainException|InvalidArgumentException $e) {
                $valid=false;
            }
            if ($valid) {
                $state=$row['state']==='checking'
                    ? ($this->verifyImpactBatches($scope,$context[3],$checkpoint)?'complete':'stale')
                    : $this->scoreImpactBatch($version,$scope,$context,$checkpoint);
            }
        } finally {
            $this->conn->rollback();
        }
        return $this->saveImpactProgress($id,$revision,$state,
            in_array($state,self::IMPACT_ACTIVE,true)?$checkpoint:null,$state==='complete'?$checkpoint['summary']:null);
    }
}
