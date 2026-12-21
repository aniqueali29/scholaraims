<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../includes/ExamPolicyReadinessService.php';
require_once __DIR__.'/../includes/ExamPolicyService.php';

function scoreCheck(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
}
function rejectScore(array $policy, array $marks): void {
    try {
        ExamEvaluator::evaluateScore($policy, $marks);
    } catch (InvalidArgumentException $e) {
        return;
    }
    throw new RuntimeException('Expected invalid scoring input');
}

$preset = ExamPolicyService::getPresets()['sessional_board_20_80'];
$p = ExamPolicyReadinessService::scoringDraft($preset);
$p['components'] = [['key'=>'written','max'=>100,'weight_bps'=>10000]];
$p['grace']['limit'] = 0;
$school = $p;
$school['pass_pct'] = 33;
rejectScore($school, ['written'=>35]);
$school['grades'][1]['from'] = 33;
scoreCheck(ExamEvaluator::evaluateScore($school,['written'=>35])['grade']==='D', 'A01 school');
scoreCheck(ExamEvaluator::evaluateScore($p,['written'=>35])['status']==='fail', 'A01 college');
foreach ([110,-1,'1e2',false,'NaN',[],1.5,'40.00001',' 10'] as $invalid) rejectScore($p, ['written'=>$invalid]);
rejectScore($p,['unlisted'=>100]);
foreach ([null,''] as $blank) scoreCheck(ExamEvaluator::evaluateScore($p,['written'=>$blank])['status']==='incomplete', 'A02 missing');
scoreCheck(ExamEvaluator::evaluateScore($p,['written'=>0])['status']==='fail','A02 zero');
$multi = $p;
$multi['components'] = [
    ['key'=>'a','max'=>3,'weight_bps'=>3000],
    ['key'=>'b','max'=>6,'weight_bps'=>3000],
    ['key'=>'c','max'=>20,'weight_bps'=>4000],
];
$marks = ['a'=>1,'b'=>2,'c'=>10];
$r = ExamEvaluator::evaluateScore($multi, $marks);
scoreCheck($r['final_percentage']==='40.00' && $r['status']==='pass' && $r['raw_percentage']==='44.83','A03 exact fraction');
$multi['components'] = array_reverse($multi['components']);
scoreCheck($r===ExamEvaluator::evaluateScore($multi,$marks),'Component order');
$multi['components'][1]['key']='c';
rejectScore($multi,$marks);
$lab = ExamPolicyReadinessService::scoringDraft($preset);
$lab['components'][0]['max']=20;
$lab['components'][1]['max']=80;
$lab['grace']['limit']=2;
$marks=['sessional'=>14,'board'=>24];
$r=ExamEvaluator::evaluateScore($lab,$marks);
scoreCheck($r['status']==='grace' && $r['grace_awarded']==='2.00' && $r['final_percentage']==='40.00','A04 grace');
$lab['components'][1]['minimum_pct']=35;
$r=ExamEvaluator::evaluateScore($lab,$marks);
scoreCheck($r['status']==='fail_component' && $r['failed_minima']===['board'] && $r['grace_awarded']==='0.00','A04 floor');
$r=ExamEvaluator::evaluateScore($p,['written'=>'39.995']);
scoreCheck($r['status']==='fail' && $r['final_percentage']==='40.00' && $r['grade']==='F','A05 exact comparison');
foreach ([['max'=>0],['weight_bps'=>9999],['minimum_pct'=>101],['formula'=>'unknown']] as $bad) {
    $wrong=$p;
    $wrong['components'][0]=array_replace($p['components'][0],$bad);
    rejectScore($wrong,[]);
}
rejectScore($p+['eligibility'=>[]],[]);
foreach ([0,3,8] as $scale) {
    bcscale($scale);
    foreach (range(0,100) as $mark) {
        $r=ExamEvaluator::evaluateScore($p,['written'=>$mark]);
        scoreCheck($r['final_percentage']==="$mark.00" && ($r['status']==='pass')===($mark>=40),'Scale independence');
    }
}
$tinyGrace=$p;
$tinyGrace['grace']['limit']=1;
$tinyMarks=['written'=>'39.999'];
$tinyScore=ExamEvaluator::evaluateScore($tinyGrace,$tinyMarks);
scoreCheck($tinyScore['status']==='grace' && $tinyScore['grace_awarded']==='0.00','Sub-display grace award');
$released=[[
    'score'=>$tinyScore,'marks'=>$tinyMarks,'components'=>$tinyGrace['components'],
    'name'=>'DEV_TEST_Pupil','session'=>'DEV_TEST_Session','program'=>'DEV_TEST_Program','roll_number'=>'DEV_TEST_1',
    'subject'=>'DEV_TEST_Subject','cycle'=>'DEV_TEST_A05','term'=>'Annual','type'=>'Exam','sitting'=>'First',
    'policy'=>'DEV_TEST_GRACE','publication_revision'=>1,'released_utc'=>'2026-01-01 00:00:00',
]];
ob_start();
require __DIR__.'/../student_management/views/performance/published_exams.php';
$html=ob_get_clean();
scoreCheck(substr_count($html,'Under 0.005 percentage points')===2,'Student screen and print must disclose sub-display grace');
echo "Exam scoring checks passed\n";
