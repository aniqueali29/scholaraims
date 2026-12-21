<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../connection/db_config.php';
require_once __DIR__.'/../includes/ExamResultService.php';
require_once __DIR__.'/../includes/ExamPolicyReadinessService.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function readinessCheck(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}

// Connection-local test tables shadow all domain reads and writes and vanish at disconnect.
foreach (['exam_policies','exam_policy_components','admit_card_clearance_rules','examination_results'] as $table) {
    $conn->query("CREATE TEMPORARY TABLE $table AS SELECT * FROM $table original WHERE 0");
}
$inventory = new ExamPolicyReadinessService($conn,1);
$policyService = new ExamPolicyService($conn,1);
$resultService = new ExamResultService($conn,1);
readinessCheck($inventory->inventory()['policies'] === 0,'Empty inventory created a policy');

$putPolicy = $conn->prepare("INSERT INTO exam_policies(id,institution_id,name,pass_percentage,grace_marks_limit,is_default)
    VALUES (?,1,?,?,?,?)");
$putComponent = $conn->prepare("INSERT INTO exam_policy_components(id,policy_id,institution_id,component_key,label,weight_percentage,max_marks,sort_order)
    VALUES (?,?,1,?,?,?,?,?)");
$id = $componentId = $count = 0;
foreach (ExamPolicyService::getPresets() as $preset) {
    ++$id;
    $default = (int)($id===1);
    $name = 'DEV_TEST_'.$id;
    $putPolicy->bind_param('isddi',$id,$name,$preset['pass_percentage'],$preset['grace_marks_limit'],$default);
    $putPolicy->execute();
    foreach ($preset['components'] as $component) {
        ++$componentId;
        $putComponent->bind_param('iissddi',$componentId,$id,$component['component_key'],$component['label'],
            $component['weight_percentage'],$component['max_marks'],$component['sort_order']);
        $putComponent->execute();
    }
    $policy = $policyService->getPolicyById($id);
    $draft = ExamPolicyReadinessService::scoringDraft($policy);
    $keys = array_column($policy['components'],'component_key');
    foreach ([[0,0],[100,100],[35,35],[39,39],[40,40],[80,20],[68,72],[94,81]] as $values) {
        $marks = array_combine($keys,$values);
        $compiled = $policyService->compileMarks($marks,$id);
        $saved = $resultService->calculateComponentScore($marks,$policy);
        $new = ExamEvaluator::evaluateScore($draft,$marks);
        foreach (['weighted_percentage','grace_awarded','final_percentage'] as $key) {
            readinessCheck((float)$new[$key] === $compiled[$key] && (float)$new[$key] === $saved[$key],"$name $key mismatch");
        }
        readinessCheck($new['grade']===ExamResultService::resolveGrade($saved['final_percentage']),"$name grade");
        readinessCheck(($new['status']==='grace'?'pass':$new['status'])===$compiled['status'],"$name status");
        ++$count;
    }
}
$conn->query("INSERT INTO exam_policies(id,institution_id,name,pass_percentage) VALUES (77,2,'DEV_TEST_foreign',33)");
$conn->query("INSERT INTO examination_results(id,institution_id,academic_session_id,student_id,subject_id,policy_id,status,grade,final_percentage)
    VALUES (1,1,1,1,1,77,'pass','F',35),(2,2,1,2,1,77,'pass','F',35)");
$conn->query("INSERT INTO admit_card_clearance_rules(id,institution_id,fee_head_label) VALUES(1,2,'DEV_TEST_other')");
$a = $inventory->inventory();
$b = (new ExamPolicyReadinessService($conn,2))->inventory();
readinessCheck($a['policies']===3 && !$a['needs_default_review'] && !$a['scoring_review'],'Preset readiness');
readinessCheck($a['result_count']===1 && $a['unresolved_policy']===1 && $a['inconsistent_results']===1,'Foreign policy reference');
readinessCheck(count($b['scoring_review'])===1 && $b['unresolved_policy']===0,'Missing components');
readinessCheck($a['label_only_clearance_rules']===0 && $b['label_only_clearance_rules']===1,'Clearance isolation');
$conn->query('UPDATE exam_policies SET pass_percentage=33,is_default=1 WHERE institution_id=1 AND id=2');
$a = $inventory->inventory();
readinessCheck($a['needs_default_review'] && $a['scoring_review'][0]['policy_id']===2,'Grade conflict or duplicate default missed');
echo "Inventory isolation and $count preset comparisons passed\n";
