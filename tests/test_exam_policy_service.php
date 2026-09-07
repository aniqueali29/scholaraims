<?php
/**
 * Module E productization test: configurable board exam policies.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/ExamPolicyService.php';

function exam_policy_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "  [PASS] $message\n";
}

$tenantA = 0;
$tenantB = 0;
$policyA = 0;
$policyB = 0;
$studentA = 0;
$studentB = 0;

echo "=== Running Module E Exam Policy Service Test Suite ===\n\n";

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));

    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $nameA = "DEV_TEST_Exam_A_{$suffix}";
    $emailA = strtolower($nameA) . '@example.invalid';
    $stmt->bind_param('ss', $nameA, $emailA);
    $stmt->execute();
    $tenantA = (int)$conn->insert_id;

    $nameB = "DEV_TEST_Exam_B_{$suffix}";
    $emailB = strtolower($nameB) . '@example.invalid';
    $stmt->bind_param('ss', $nameB, $emailB);
    $stmt->execute();
    $tenantB = (int)$conn->insert_id;
    $stmt->close();

    $serviceA = new ExamPolicyService($conn, $tenantA);
    $serviceB = new ExamPolicyService($conn, $tenantB);

    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, gender, class_name, status) VALUES (?, ?, ?, 'Other', 'Grade 10', 'active')");
    $rollA = "EXAM-A-{$suffix}";
    $studentNameA = "Exam Student A {$suffix}";
    $studentStmt->bind_param('iss', $tenantA, $rollA, $studentNameA);
    $studentStmt->execute();
    $studentA = (int)$conn->insert_id;

    $rollB = "EXAM-B-{$suffix}";
    $studentNameB = "Exam Student B {$suffix}";
    $studentStmt->bind_param('iss', $tenantB, $rollB, $studentNameB);
    $studentStmt->execute();
    $studentB = (int)$conn->insert_id;
    $studentStmt->close();

    $savedA = $serviceA->savePolicy([
        'name' => 'DEV_TEST SBTE-style policy',
        'board_label' => 'SBTE',
        'result_label' => 'Board Result',
        'pass_percentage' => 40,
        'grace_marks_limit' => 5,
        'is_default' => 1,
        'components' => [
            ['component_key' => 'sessional', 'label' => 'Sessional', 'weight_percentage' => 20, 'max_marks' => 100],
            ['component_key' => 'board', 'label' => 'Board Exam', 'weight_percentage' => 80, 'max_marks' => 100],
        ],
        'clearance_rules' => [
            ['rule_group' => 'final_exam', 'fee_head_label' => 'All tuition installments', 'required_status' => 'zero_balance'],
            ['rule_group' => 'final_exam', 'fee_head_label' => 'Board clearance fee', 'required_status' => 'paid'],
        ],
    ]);
    exam_policy_assert(($savedA['success'] ?? false) === true, 'Saved SBTE-style exam policy');
    $policyA = (int)$savedA['id'];

    $savedB = $serviceB->savePolicy([
        'name' => 'DEV_TEST Generic semester policy',
        'board_label' => 'Institution Exam Board',
        'result_label' => 'Semester Result',
        'pass_percentage' => 50,
        'grace_marks_limit' => 0,
        'is_default' => 1,
        'components' => [
            ['component_key' => 'coursework', 'label' => 'Coursework', 'weight_percentage' => 50, 'max_marks' => 50],
            ['component_key' => 'final', 'label' => 'Final Exam', 'weight_percentage' => 50, 'max_marks' => 150],
        ],
        'clearance_rules' => [
            ['rule_group' => 'semester_exam', 'fee_head_label' => 'Semester fee balance', 'required_status' => 'not_overdue'],
        ],
    ]);
    exam_policy_assert(($savedB['success'] ?? false) === true, 'Saved generic institution exam policy');
    $policyB = (int)$savedB['id'];

    $defaultA = $serviceA->getDefaultPolicy();
    exam_policy_assert($defaultA !== null && $defaultA['board_label'] === 'SBTE', 'Tenant A default policy keeps its board label');
    exam_policy_assert(count($defaultA['components']) === 2, 'Tenant A policy has two weighted components');
    exam_policy_assert(count($defaultA['clearance_rules']) === 2, 'Tenant A policy has configurable admit-card clearance rules');

    $defaultB = $serviceB->getDefaultPolicy();
    exam_policy_assert($defaultB !== null && $defaultB['board_label'] === 'Institution Exam Board', 'Tenant B default policy is isolated');
    exam_policy_assert(count($defaultB['clearance_rules']) === 1, 'Tenant B clearance rules are isolated');
    exam_policy_assert($serviceA->getBoardLabel() === 'SBTE', 'Tenant A getBoardLabel returns configured SBTE');
    exam_policy_assert($serviceB->getBoardLabel() === 'Institution Exam Board', 'Tenant B getBoardLabel returns configured Institution Exam Board');
    exam_policy_assert(ExamPolicyService::resolveBoardLabel($conn, $tenantA) === 'SBTE', 'Tenant A resolveBoardLabel returns configured SBTE');
    exam_policy_assert(ExamPolicyService::resolveBoardLabel($conn, $tenantB) === 'Institution Exam Board', 'Tenant B resolveBoardLabel returns configured Institution Exam Board');
    exam_policy_assert(ExamPolicyService::resolveBoardLabel($conn, 999999) === 'Board', 'Non-configured tenant falls back to Board');

    $compiledA = $serviceA->compileMarks(['sessional' => 80, 'board' => 28]);
    exam_policy_assert(($compiledA['success'] ?? false) === true, 'Compiled Tenant A weighted marks');
    exam_policy_assert(abs((float)$compiledA['weighted_percentage'] - 38.4) < 0.01, 'Tenant A uses 20/80 weighted calculation');
    exam_policy_assert(abs((float)$compiledA['grace_awarded'] - 1.6) < 0.01, 'Tenant A applies configurable grace marks');
    exam_policy_assert($compiledA['status'] === 'pass', 'Tenant A passes after allowed grace marks');

    $compiledB = $serviceB->compileMarks(['coursework' => 20, 'final' => 75]);
    exam_policy_assert(($compiledB['success'] ?? false) === true, 'Compiled Tenant B weighted marks');
    exam_policy_assert(abs((float)$compiledB['final_percentage'] - 45.0) < 0.01, 'Tenant B uses its own max marks and 50/50 ratio');
    exam_policy_assert((float)$compiledB['grace_awarded'] === 0.0, 'Tenant B does not apply grace marks');
    exam_policy_assert($compiledB['status'] === 'fail', 'Tenant B fail threshold is independent');

    $pastDue = date('Y-m-d', strtotime('-10 days'));
    $futureDue = date('Y-m-d', strtotime('+10 days'));
    $token1 = bin2hex(random_bytes(16));
    $token2 = bin2hex(random_bytes(16));
    $token3 = bin2hex(random_bytes(16));
    $invStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, student_id, title, due_date, total_amount, paid_amount, status, token) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

    $title = 'All tuition installments';
    $total = 1000.00;
    $paid = 1000.00;
    $status = 'paid';
    $invStmt->bind_param('iissddss', $tenantA, $studentA, $title, $pastDue, $total, $paid, $status, $token1);
    $invStmt->execute();

    $title = 'Board clearance fee';
    $total = 500.00;
    $paid = 0.00;
    $status = 'unpaid';
    $invStmt->bind_param('iissddss', $tenantA, $studentA, $title, $pastDue, $total, $paid, $status, $token2);
    $invStmt->execute();

    $title = 'Semester fee balance';
    $total = 750.00;
    $paid = 0.00;
    $status = 'unpaid';
    $invStmt->bind_param('iissddss', $tenantB, $studentB, $title, $futureDue, $total, $paid, $status, $token3);
    $invStmt->execute();
    $invStmt->close();

    $eligA = $serviceA->checkAdmitCardEligibility($studentA);
    exam_policy_assert(($eligA['success'] ?? false) === true, 'Checked Tenant A admit-card eligibility');
    exam_policy_assert(($eligA['eligible'] ?? true) === false, 'Tenant A is blocked by unpaid configured board fee');
    exam_policy_assert(count($eligA['blocked_reasons']) === 1 && str_contains($eligA['blocked_reasons'][0], 'Board clearance fee'), 'Tenant A block reason names the configured fee head');

    $conn->query("UPDATE fee_invoices SET paid_amount = total_amount, status = 'paid' WHERE institution_id = {$tenantA} AND student_id = {$studentA} AND title = 'Board clearance fee'");
    $eligACleared = $serviceA->checkAdmitCardEligibility($studentA);
    exam_policy_assert(($eligACleared['eligible'] ?? false) === true, 'Tenant A becomes eligible after configured fee clearance');

    $eligB = $serviceB->checkAdmitCardEligibility($studentB);
    exam_policy_assert(($eligB['success'] ?? false) === true, 'Checked Tenant B admit-card eligibility');
    exam_policy_assert(($eligB['eligible'] ?? false) === true, 'Tenant B not-overdue rule allows future unpaid invoice');

    $crossTenant = $serviceA->checkAdmitCardEligibility($studentB);
    exam_policy_assert(($crossTenant['success'] ?? true) === false, 'Tenant A service cannot check Tenant B student');

    $invalid = $serviceA->savePolicy([
        'name' => 'Broken Policy',
        'components' => [
            ['component_key' => 'a', 'label' => 'A', 'weight_percentage' => 60, 'max_marks' => 100],
            ['component_key' => 'b', 'label' => 'B', 'weight_percentage' => 60, 'max_marks' => 100],
        ],
    ]);
    exam_policy_assert(($invalid['success'] ?? true) === false, 'Rejects policies whose component weights do not total 100%');

    echo "\n>>> ALL MODULE E EXAM POLICY TESTS PASSED <<<\n\n";
} catch (Throwable $e) {
    echo "\n[ERROR]: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
} finally {
    echo "Cleaning up test artifacts...\n";
    if ($studentA > 0) {
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$tenantA} AND student_id = {$studentA}");
        $conn->query("DELETE FROM students WHERE id = {$studentA}");
    }
    if ($studentB > 0) {
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$tenantB} AND student_id = {$studentB}");
        $conn->query("DELETE FROM students WHERE id = {$studentB}");
    }
    if ($policyA > 0) {
        $conn->query("DELETE FROM admit_card_clearance_rules WHERE policy_id = {$policyA}");
        $conn->query("DELETE FROM exam_policy_components WHERE policy_id = {$policyA}");
        $conn->query("DELETE FROM exam_policies WHERE id = {$policyA}");
    }
    if ($policyB > 0) {
        $conn->query("DELETE FROM admit_card_clearance_rules WHERE policy_id = {$policyB}");
        $conn->query("DELETE FROM exam_policy_components WHERE policy_id = {$policyB}");
        $conn->query("DELETE FROM exam_policies WHERE id = {$policyB}");
    }
    if ($tenantA > 0) {
        $conn->query("DELETE FROM institutions WHERE id = {$tenantA}");
    }
    if ($tenantB > 0) {
        $conn->query("DELETE FROM institutions WHERE id = {$tenantB}");
    }
    echo "Teardown complete.\n";
}
