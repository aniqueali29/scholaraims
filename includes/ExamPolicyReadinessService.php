<?php
declare(strict_types=1);

require_once __DIR__.'/ExamEvaluator.php';

/** Read-only migration checks. Never calls ensureDefaultPolicy or changes existing grades. */
final class ExamPolicyReadinessService
{
    public function __construct(private mysqli $conn, private int $institutionId)
    {
        if ($institutionId < 1) throw new InvalidArgumentException('Institution required.');
    }

    /** Existing data uses two-place DECIMAL columns. Only the scoring section is converted. */
    public static function scoringDraft(array $legacy,?array $grades=null): array
    {
        $components = [];
        foreach ($legacy['components'] as $component) {
            $weight = (string)$component['weight_percentage'];
            if (!preg_match('/^([0-9]{1,3})(?:\.([0-9]{1,2}))?$/D', $weight, $parts)) {
                throw new InvalidArgumentException('Unsupported legacy weight.');
            }
            $components[] = [
                'key'=>$component['component_key'], 'max'=>(string)$component['max_marks'],
                'weight_bps'=>(int)$parts[1]*100 + (int)str_pad($parts[2] ?? '', 2, '0'),
            ];
        }
        $draft = [
            'schema'=>1, 'components'=>$components, 'pass_pct'=>(string)$legacy['pass_percentage'],
            'grace'=>['limit'=>(string)$legacy['grace_marks_limit'],'unit'=>'percentage_point','respect_minima'=>true],
            'rounding'=>['comparison'=>'exact','mode'=>'half_up','display_places'=>2],
            'grades'=>[],
        ];
        // Flag inconsistent scales for review instead of inventing a new grade boundary.
        foreach ([0=>'F',40=>'D',50=>'C',60=>'B',70=>'A',80=>'A+'] as $floor=>$label) {
            $draft['grades'][] = ['from'=>$floor, 'label'=>$label];
        }
        if ($grades!==null) $draft['grades']=$grades;
        ExamEvaluator::evaluateScore($draft, []);
        return $draft;
    }

    private function rows(string $sql): array
    {
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    public function inventory(): array
    {
        $policies = $this->rows('SELECT id, pass_percentage, grace_marks_limit, is_active, is_default
            FROM exam_policies WHERE institution_id = ? ORDER BY id');
        $components = [];
        foreach ($this->rows('SELECT policy_id, component_key, weight_percentage, max_marks
            FROM exam_policy_components WHERE institution_id = ? ORDER BY policy_id, sort_order, id') as $component) {
            $components[$component['policy_id']][] = $component;
        }
        $review = [];
        $defaults = $active = 0;
        foreach ($policies as $policy) {
            if ($policy['is_active']) {
                ++$active;
                $defaults += (int)$policy['is_default'];
            }
            $policy['components'] = $components[$policy['id']] ?? [];
            try {
                self::scoringDraft($policy);
            } catch (InvalidArgumentException $error) {
                $review[] = ['policy_id'=>(int)$policy['id'], 'reason'=>$error->getMessage()];
            }
        }
        $results = $this->rows("SELECT COUNT(*) AS result_count,
            COUNT(CASE WHEN p.id IS NULL THEN 1 END) AS unresolved_policy,
            COUNT(CASE WHEN p.is_active=0 THEN 1 END) AS inactive_policy,
            COUNT(CASE WHEN (r.status IN ('pass','grace') AND r.grade='F')
                OR (r.status IN ('pass','grace','fail') AND r.final_percentage IS NULL)
                OR (r.status='absent')<>r.is_absent OR (r.status='withheld')<>r.is_withheld THEN 1 END) AS inconsistent_results
            FROM examination_results r LEFT JOIN exam_policies p ON p.institution_id=r.institution_id AND p.id=r.policy_id
            WHERE r.institution_id=?")[0];
        $rules = $this->rows('SELECT COUNT(*) AS label_only_clearance_rules FROM admit_card_clearance_rules
            WHERE institution_id=? AND is_active=1 AND COALESCE(fee_plan_item_id,0)=0')[0];
        return [
            'policies'=>count($policies), 'active'=>$active, 'active_defaults'=>$defaults,
            'needs_default_review'=>$defaults !== 1, 'scoring_review'=>$review,
        ] + array_map('intval', $results + $rules);
    }
}
