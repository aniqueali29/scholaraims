<?php
declare(strict_types=1);

require_once __DIR__.'/ExamEvaluator.php';
require_once __DIR__.'/ExamEligibility.php';
require_once __DIR__.'/AuditEventService.php';
require_once __DIR__.'/RolePermissionCatalog.php';
require_once __DIR__.'/ModuleService.php';

require_once __DIR__.'/AcademicPolicyAssignments.php';
require_once __DIR__.'/AcademicPolicyImpact.php';
require_once __DIR__.'/AcademicImpactJobs.php';
require_once __DIR__.'/AcademicPolicyPilots.php';
require_once __DIR__.'/AcademicExamCycles.php';
require_once __DIR__.'/AcademicExamScheduling.php';
require_once __DIR__.'/AcademicExamAllocation.php';
require_once __DIR__.'/AcademicExamRoster.php';
require_once __DIR__.'/AcademicExamLearning.php';
require_once __DIR__.'/AcademicExamEvidence.php';
require_once __DIR__.'/AcademicExamMarks.php';
require_once __DIR__.'/AcademicExamWindows.php';
require_once __DIR__.'/AcademicExamPermits.php';
require_once __DIR__.'/AcademicExamPublication.php';
require_once __DIR__.'/AcademicExamProgression.php';
require_once __DIR__.'/AcademicExamEnrollment.php';
require_once __DIR__.'/AcademicExamConversion.php';
require_once __DIR__.'/AcademicExamExceptions.php';

/** Tenant-scoped academic policies and opt-in examination operations. */
final class AcademicPolicyService
{
    use AcademicPolicyAssignments;
    use AcademicPolicyImpact;
    use AcademicImpactJobs;
    use AcademicPolicyPilots;
    use AcademicExamCycles;
    use AcademicExamScheduling;
    use AcademicExamAllocation;
    use AcademicExamRoster;
    use AcademicExamLearning;
    use AcademicExamEvidence;
    use AcademicExamMarks;
    use AcademicExamWindows;
    use AcademicExamPermits;
    use AcademicExamPublication;
    use AcademicExamProgression;
    use AcademicExamEnrollment;
    use AcademicExamConversion;
    use AcademicExamExceptions;
    private AuditEventWriterInterface $audit;

    public function __construct(
        private mysqli $conn,
        private int $tenant,
        private int $actor,
        ?AuditEventWriterInterface $audit = null
    ) {
        $this->audit = $audit ?? new AuditEventService($conn);
    }

    private function query(string $sql, string $types, ...$args): mysqli_stmt
    {
        $stmt = $this->conn->prepare($sql);
        if (!$stmt || !$stmt->bind_param($types, ...$args) || !$stmt->execute()) {
            throw new RuntimeException('Policy operation failed.');
        }
        return $stmt;
    }

    private function authorize(string $permission): void
    {
        $this->requireExamRights($permission,true);
    }

    private function requireExamRights(string $permission,bool $policyView): void
    {
        if ($this->tenant <= 0 || $this->actor <= 0 || !empty($_SESSION['impersonation']) || !empty($_SESSION['is_demo'])) {
            throw new DomainException('Policy access denied.');
        }
        $user = $this->query("SELECT u.role, u.permissions, i.enabled_modules FROM users u
            JOIN institutions i ON u.institution_id=i.id
            WHERE u.institution_id=? AND u.id=? AND u.blocked=0 AND i.approval_status='approved'",
            'ii', $this->tenant, $this->actor)->get_result()->fetch_assoc();
        if (!$user || $user['role']==='student' || !in_array('exam_results', ModuleService::getEnabledModules($user), true)) {
            throw new DomainException('Policy access denied.');
        }
        if (in_array($permission,['performance','quizzes','homework'],true)
            && !in_array(ModuleService::getParentModuleMap()[$permission] ?? $permission,ModuleService::getEnabledModules($user),true)) {
            throw new DomainException('The required learning module is disabled.');
        }
        $permissions = RolePermissionCatalog::resolveEffectivePermissions(
            $this->conn, $this->tenant, $user['role'], $user['permissions']);
        if ($permission === 'academic_policy_assign') {
            require_once __DIR__.'/app_context.php';
            if (!hasInstitutionWideExamScopeFor($user['role'], $permissions)) {
                throw new DomainException('Institution-wide academic scope is required to plan assignments.');
            }
        }
        foreach ($policyView ? ['academic_policy_view', $permission] : [$permission] as $needed) {
            if (!RolePermissionCatalog::hasPermission($permissions, $needed)) throw new DomainException('Policy access denied.');
        }
    }

    private function checkReleaseRequester(int $requester,string $permission): void
    {
        $this->checkRequester($requester,'academic_policy_assign','exam_results',$permission);
    }

    private function checkRequester(int $requester,string ...$rights): void
    {
        $user=$this->query('SELECT id FROM users WHERE institution_id=? AND id=? AND blocked=0 FOR UPDATE',
            'ii',$this->tenant,$requester)->get_result()->fetch_row();
        if (!$user) throw new DomainException('The requester is no longer active.');
        $maker=new self($this->conn,$this->tenant,$requester,$this->audit);
        foreach (array_unique($rights) as $right) $maker->authorize($right);
    }

    private static function sortedDefinition(array $values): array
    {
        if (!array_is_list($values)) ksort($values,SORT_STRING);
        foreach ($values as $key=>$value) {
            if (is_array($value)) $values[$key]=self::sortedDefinition($value);
        }
        return $values;
    }

    private static function canonical(array $data): string
    {
        return json_encode(self::sortedDefinition($data),JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function mutate(string $permission, callable $operation): array
    {
        if (!$this->conn->begin_transaction()) throw new RuntimeException('Transaction unavailable.');
        try {
            $this->authorize($permission);
            $row = $operation();
            if (!$this->audit->record([
                'institution_id'=>$this->tenant, 'actor_user_id'=>$this->actor,
                'action_code'=>'ACADEMIC_POLICY_TRANSITION', 'module'=>'exam',
                'target_type'=>'academic_policy_version', 'target_id'=>$row['id'],
                'summary'=>'Exam policy version '.$row['version_no'].' entered state '.$row['state'].'.',
                'metadata'=>['policy_id'=>$row['policy_id'], 'state'=>$row['state'],
                    'digest'=>$row['digest'], 'review_digest'=>$row['review_digest']],
            ])) throw new RuntimeException('Required audit record unavailable.');
            if (!$this->conn->commit()) throw new RuntimeException('Commit failed.');
            return $row;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    public function entryItems(): array
    {
        $this->authorize('academic_policy_view');
        return $this->query('SELECT i.id,i.label,p.name AS plan FROM fee_plan_items i
            JOIN fee_plans p ON p.id=i.plan_id WHERE p.institution_id=? AND p.is_active=1
            ORDER BY p.name,i.sort_order,i.id','i',$this->tenant)->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    private function validatePackage(array $policy): array
    {
        ExamEvaluator::evaluateScore(ExamEligibility::scoring($policy),[]);
        $this->checkCategories($policy,true);
        $cohort=null;
        $labels=[];
        foreach ($policy['progression']['subjects'] ?? [] as $index=>$subject) {
            $mapping=$this->query("SELECT s.technology_id,s.academic_class_id,COALESCE(s.section,'') AS section,
                s.subject_name,s.code,s.credit_hours,t.name AS program,a.class_name FROM subjects s
                JOIN academic_classes a ON a.institution_id=s.institution_id AND a.id=s.academic_class_id AND a.is_active=1
                JOIN technologies t ON t.id=s.technology_id AND t.archived_at IS NULL
                JOIN departments d ON d.id=t.dept_id AND d.institution_id=s.institution_id AND d.archived_at IS NULL
                WHERE s.institution_id=? AND s.id=? AND s.is_archived=0 FOR UPDATE",'ii',$this->tenant,$subject)
                ->get_result()->fetch_assoc();
            if ($mapping) {
                if (isset($policy['progression']['gpa']) && $mapping['credit_hours']!==$policy['progression']['gpa']['credits'][$index]) {
                    throw new DomainException('Subject credits changed or are missing. Refresh and review the curriculum.');
                }
                $labels[$subject]=implode(' · ',array_filter([$mapping['program'],$mapping['class_name'],$mapping['section'],
                    $mapping['subject_name'],$mapping['code'],'#'.$subject],static fn($x)=>$x!==null && $x!==''));
                $mapping=array_intersect_key($mapping,array_flip(['technology_id','academic_class_id','section']));
            }
            if (!$mapping || ($cohort && $mapping!==$cohort)) {
                throw new DomainException('Choose active promotion subjects for the same program, class and section.');
            }
            $cohort=$mapping;
        }
        foreach ($policy['eligibility']['fees'] ?? [] as $fee) {
            if (!$this->query('SELECT i.id FROM fee_plan_items i JOIN fee_plans p ON p.id=i.plan_id
                WHERE p.institution_id=? AND p.is_active=1 AND i.id=? FOR UPDATE','ii',$this->tenant,$fee['item'])
                ->get_result()->num_rows) throw new DomainException('A required fee item is inactive or unavailable.');
        }
        return $labels;
    }

    /** Serialize edits on the parent. Each edit creates a new immutable definition. */
    public function draft(string $code, int $expectedVersion, array $definition): array
    {
        return $this->mutate('academic_policy_edit',fn()=>$this->appendDraft($code,$expectedVersion,$definition));
    }

    private function appendDraft(string $code,int $expectedVersion,array $definition): array
    {
        if (!preg_match('/^[A-Z][A-Z0-9_-]{0,39}$/D', $code)) throw new InvalidArgumentException('Invalid policy code.');
        $this->validatePackage($definition);
        $json = self::canonical($definition);
        $this->query("INSERT INTO academic_policies(institution_id,code) VALUES (?,?)
            ON DUPLICATE KEY UPDATE id=id", 'is', $this->tenant, $code);
        $parent = $this->query("SELECT id FROM academic_policies WHERE institution_id=? AND family='examination'
            AND code=? FOR UPDATE", 'is', $this->tenant, $code)->get_result()->fetch_assoc();
        $id = (int)$parent['id'];
        $last = $this->query('SELECT id,version_no,state FROM academic_policy_versions
            WHERE institution_id=? AND policy_id=? ORDER BY version_no DESC LIMIT 1 FOR UPDATE',
            'ii', $this->tenant, $id)->get_result()->fetch_assoc();
        if ((int)($last['version_no'] ?? 0) !== $expectedVersion) throw new DomainException('Stale policy version.');
        if ($last && $last['state']==='submitted') throw new DomainException('Complete the pending review first.');
        if ($last && $last['state']==='draft') {
            $this->query("UPDATE academic_policy_versions SET state='superseded' WHERE institution_id=? AND id=?",
                'ii', $this->tenant, $last['id']);
        }
        $stmt = $this->query('INSERT INTO academic_policy_versions
            (institution_id,policy_id,version_no,author_id,evaluator,definition_json,digest) VALUES (?,?,?,?,?,?,?)',
            'iiiisss', $this->tenant, $id, $expectedVersion+1, $this->actor, ExamEvaluator::VERSION, $json, hash('sha256',$json));
        return $this->read((int)$stmt->insert_id);
    }

    private function read(int $id, bool $lock=false): array
    {
        $row = $this->query('SELECT v.*, p.code FROM academic_policy_versions v
            JOIN academic_policies p ON p.institution_id=v.institution_id AND p.id=v.policy_id
            WHERE v.institution_id=? AND v.id=?'.($lock ? ' FOR UPDATE' : ''),
            'ii', $this->tenant, $id)->get_result()->fetch_assoc();
        if (!$row) throw new DomainException('Policy version unavailable.');
        if (!hash_equals($row['digest'],hash('sha256',$row['definition_json']))) {
            throw new RuntimeException('Policy content mismatch.');
        }
        if (in_array($row['state'], ['submitted','approved','rejected'], true)
            && (!isset($row['simulation_json'], $row['review_digest'])
                || !hash_equals($row['review_digest'], self::reviewDigest($row, $row['simulation_json'])))) {
            throw new RuntimeException('Policy review evidence mismatch.');
        }
        return $row;
    }

    public function version(int $id): array
    {
        $this->authorize('academic_policy_view');
        $row=$this->read($id);
        $origin=$this->conversionOrigin($row['policy_id']);
        if ($origin) $row['origin']=$origin;
        return $row;
    }

    /** Report staffing coverage without returning user identities or changing anyone's rights. */
    public function setupCoverage(): array
    {
        $this->authorize('academic_policy_assign');
        $this->authorize('exam_results');
        $this->authorize('academic_policy_activate');
        $staff=$this->query("SELECT u.id,u.role,COALESCE(u.permissions,r.permissions,'') AS granted
            FROM users u LEFT JOIN roles r ON r.institution_id=u.institution_id AND r.role_slug=LOWER(TRIM(u.role))
            WHERE u.institution_id=? AND u.blocked=0 AND u.role<>'student'",'i',$this->tenant)->get_result();
        $eligible=[];
        while ($user=$staff->fetch_assoc()) {
            $rights=RolePermissionCatalog::resolveEffectivePermissions($this->conn,$this->tenant,$user['role'],$user['granted']);
            $can=static fn(string $permission)=>RolePermissionCatalog::hasPermission($rights,$permission);
            if (!$can('academic_policy_view')) continue;
            $id=$user['id'];
            if ($can('academic_policy_edit')) $eligible['author'][$id]=true;
            if ($can('academic_policy_approve')) $eligible['reviewer'][$id]=true;
            if (!hasInstitutionWideExamScopeFor($user['role'], $rights) || !$can('academic_policy_assign') || !$can('exam_results')) continue;
            if ($can('exam_cycle_manage')) $eligible['registrar'][$id]=true;
            if ($can('exam_roster_review')) $eligible['roster reviewer'][$id]=true;
            if (!$can('exam_cycle_manage') && !$can('exam_roster_review')) continue;
            if ($can('exam_eligibility')) $eligible['assessor'][$id]=true;
            if ($can('exam_eligibility') && $can('exam_exception_approve')) $eligible['exception reviewer'][$id]=true;
            if ($can('exam_permit_issue')) $eligible['issuer'][$id]=true;
            if ($can('exam_permit_issue') && $can('academic_policy_activate')) $eligible['permit approver'][$id]=true;
            if ($can('exam_marks_enter')) $eligible['marker'][$id]=true;
            if ($can('exam_marks_verify')) $eligible['verifier'][$id]=true;
            if ($can('exam_publish')) $eligible['publisher'][$id]=true;
            if ($can('exam_publish') && $can('academic_policy_activate')) $eligible['activation officer'][$id]=true;
        }
        $checks=[];
        foreach ([
            'Policy approval'=>['author','reviewer'],
            'Roster approval'=>['registrar','roster reviewer'],
            'Eligibility'=>['assessor'],
            'Cycle activation'=>['activation officer','activation officer'],
            'Mark verification and independent release'=>['marker','verifier','publisher'],
            'Release request and approval'=>['publisher','publisher'],
            'Permit activation'=>['issuer','permit approver'],
            'Eligibility exceptions'=>['assessor','exception reviewer'],
        ] as $label=>$roles) {
            // Each subset must have at least as many distinct people as positions, including repeated roles.
            $covered=true;
            for ($mask=1;$mask<(1<<count($roles));$mask++) {
                $pool=[];
                $required=0;
                foreach ($roles as $i=>$role) {
                    if (($mask & (1<<$i))===0) continue;
                    $pool+=$eligible[$role] ?? [];
                    ++$required;
                }
                if (count($pool)<$required) { $covered=false; break; }
            }
            $counts=[];
            foreach ($roles as $role) $counts[$role]=count($eligible[$role] ?? []);
            $checks[]=['label'=>$label,'required'=>count($roles),'counts'=>$counts,'covered'=>$covered,
                'optional'=>in_array($label,['Permit activation','Eligibility exceptions'],true)];
        }
        return ['checks'=>$checks];
    }

    public function dashboard(): array
    {
        $this->authorize('academic_policy_view');
        return $this->query("SELECT p.code,v.id,v.version_no,v.state,v.created_at,
            (SELECT MAX(a.version_no) FROM academic_policy_versions a WHERE a.institution_id=p.institution_id
             AND a.policy_id=p.id AND a.state='approved') AS last_approved
            FROM academic_policies p JOIN academic_policy_versions v
            ON v.institution_id=p.institution_id AND v.policy_id=p.id
            WHERE p.institution_id=? AND p.family='examination'
              AND v.version_no=(SELECT MAX(b.version_no) FROM academic_policy_versions b
                WHERE b.institution_id=p.institution_id AND b.policy_id=p.id)
            ORDER BY v.id DESC", 'i', $this->tenant)->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    public function simulate(array $policy, array $examples): array
    {
        $this->authorize('academic_policy_edit');
        return self::examples($policy, $examples);
    }

    private static function examples(array $policy, array $examples): array
    {
        if (!array_is_list($examples) || !$examples || count($examples)>50) throw new InvalidArgumentException('Supply 1–50 examples.');
        $scoring=ExamEligibility::scoring($policy);
        $cases = [];
        foreach ($examples as $marks) {
            if (!is_array($marks)) throw new InvalidArgumentException('Invalid example.');
            $score = ExamEvaluator::evaluateScore($scoring,$marks);
            if ($score['missing']) throw new InvalidArgumentException('Missing marks for '.implode(', ', $score['missing']).'.');
            $cases[] = ['marks'=>$marks,'score'=>$score];
        }
        if (isset($policy['eligibility'])) $cases[0]['entry_checks']=ExamEligibility::examples($policy['eligibility']);
        if (isset($policy['attempts'])) $cases[0]['attempt_preview']=ExamAttemptSelection::simulate($policy['attempts'],$cases);
        if (isset($policy['grace_pool'])) $cases=ExamGracePool::simulate($policy,$cases);
        return $cases;
    }

    public function history(string $code): array
    {
        $this->authorize('academic_policy_view');
        return $this->query("SELECT v.id,v.version_no,v.state,v.digest,v.author_id,v.created_at,
            r.reviewer_id,r.decision,r.reason,r.created_at AS reviewed_at
            FROM academic_policies p JOIN academic_policy_versions v ON v.policy_id=p.id AND v.institution_id=p.institution_id
            LEFT JOIN academic_policy_reviews r ON r.institution_id=v.institution_id AND r.version_id=v.id
            WHERE p.institution_id=? AND p.code=? AND p.family='examination' ORDER BY v.version_no DESC",
            'is', $this->tenant, $code)->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    private static function reviewDigest(array $row, string $simulation): string
    {
        return hash('sha256', self::canonical([$row['institution_id'],$row['code'],$row['id'],$row['version_no'],
            $row['author_id'],$row['evaluator'],$row['digest'],hash('sha256',$simulation)]));
    }

    /** Synthetic scoring examples only. Never accept calculated grades from the caller. */
    public function submit(int $id, string $digest, array $examples): array
    {
        return $this->mutate('academic_policy_edit', function () use ($id,$digest,$examples) {
            $row = $this->read($id,true);
            if ($row['state']!=='draft' || $this->actor !== (int)$row['author_id']
                || $row['evaluator']!==ExamEvaluator::VERSION || !hash_equals($row['digest'],$digest)) {
                throw new DomainException('Only the author can submit the current draft.');
            }
            $policy = json_decode($row['definition_json'],true,16,JSON_THROW_ON_ERROR);
            $subjects=$this->validatePackage($policy);
            $cases=self::examples($policy,$examples);
            $origin=$this->conversionOrigin($row['policy_id']);
            if ($origin) $cases[0]['source_manifest']=$origin['manifest'];
            if ($subjects) $cases[0]['curriculum']=$subjects;
            $json = self::canonical($cases);
            $this->query("UPDATE academic_policy_versions SET state='submitted',simulation_json=?,review_digest=?,
                submitted_at=UTC_TIMESTAMP() WHERE institution_id=? AND id=?", 'ssii',
                $json, self::reviewDigest($row,$json), $this->tenant, $id);
            return $this->read($id);
        });
    }

    public function review(int $id, string $digest, string $decision, string $reason): array
    {
        return $this->mutate('academic_policy_approve', function () use ($id,$digest,$decision,$reason) {
            $row = $this->read($id,true);
            if ($row['state']!=='submitted' || $this->actor===(int)$row['author_id']
                || $row['evaluator']!==ExamEvaluator::VERSION || !hash_equals($row['review_digest'],$digest)) {
                throw new DomainException('Independent review of the submitted revision is required.');
            }
            $reason = trim($reason);
            if ($decision==='approved') {
                $this->checkRequester($row['author_id'],'academic_policy_edit');
                $labels=$this->validatePackage(json_decode($row['definition_json'],true,16,JSON_THROW_ON_ERROR));
                $submitted=json_decode($row['simulation_json'],true,24,JSON_THROW_ON_ERROR);
                $origin=$this->conversionOrigin($row['policy_id']);
                if (($origin['manifest'] ?? null)!==($submitted[0]['source_manifest'] ?? null)) {
                    throw new DomainException('Source mapping changed after submission.');
                }
                if (self::canonical($labels)!==self::canonical($submitted[0]['curriculum'] ?? [])) {
                    throw new DomainException('The curriculum changed. Reject the submission and review a new version.');
                }
            }
            if (!in_array($decision,['approved','rejected'],true) || !$reason || mb_strlen($reason)>500) {
                throw new InvalidArgumentException('Decision and review reason required.');
            }
            $this->query('INSERT INTO academic_policy_reviews
                (institution_id,version_id,reviewer_id,decision,reason,review_digest) VALUES (?,?,?,?,?,?)',
                'iiisss', $this->tenant,$id,$this->actor,$decision,$reason,$digest);
            $this->query('UPDATE academic_policy_versions SET state=? WHERE institution_id=? AND id=?',
                'sii', $decision,$this->tenant,$id);
            return $this->read($id);
        });
    }
}
