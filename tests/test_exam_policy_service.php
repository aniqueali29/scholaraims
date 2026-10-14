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
$noRulesPolicy = 0;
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

    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, gender, status) VALUES (?, ?, ?, 'Other', 'active')");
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

    $fixtureCheck = $conn->prepare('SELECT id FROM students WHERE id = ? AND institution_id = ?');
    $fixtureCheck->bind_param('ii', $studentA, $tenantA);
    $fixtureCheck->execute();
    $studentAFixtureExists = (bool)$fixtureCheck->get_result()->fetch_assoc();
    $fixtureCheck->close();
    exam_policy_assert($studentA > 0 && $studentB > 0 && $studentAFixtureExists, 'Created tenant-scoped exam-policy student fixtures');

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
    $boardInvoiceA = (int)$conn->insert_id;

    $title = 'Semester fee balance';
    $total = 750.00;
    $paid = 0.00;
    $status = 'unpaid';
    $invStmt->bind_param('iissddss', $tenantB, $studentB, $title, $futureDue, $total, $paid, $status, $token3);
    $invStmt->execute();
    $invStmt->close();

    // The board rule must resolve the stored item even when the combined invoice title does not contain the rule label.
    $combinedTitle = 'Combined Final Exam Charges';
    $combinedUpdate = $conn->prepare('UPDATE fee_invoices SET title = ? WHERE id = ? AND institution_id = ?');
    $combinedUpdate->bind_param('sii', $combinedTitle, $boardInvoiceA, $tenantA);
    $combinedUpdate->execute();
    $combinedUpdate->close();
    $boardItem = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'Board clearance fee', 'sbte_board', 500.00, 0.00, 0.00, 1)");
    $boardItem->bind_param('ii', $tenantA, $boardInvoiceA);
    $boardItem->execute();
    $boardItemId = (int)$conn->insert_id;
    $boardItem->close();

    $eligA = $serviceA->checkAdmitCardEligibility($studentA);
    exam_policy_assert(
        ($eligA['success'] ?? false) === true,
        'Checked Tenant A admit-card eligibility' . (!empty($eligA['message']) ? ': ' . $eligA['message'] : '')
    );
    exam_policy_assert(($eligA['eligible'] ?? true) === false, 'Tenant A is blocked by unpaid configured board fee');
    exam_policy_assert(count($eligA['blocked_reasons']) === 1 && str_contains($eligA['blocked_reasons'][0], 'Board clearance fee'), 'Tenant A block reason names the configured fee head');

    $blockedReport = $serviceA->getAdmitCardClearanceReport(null, ['clearance_status' => 'blocked']);
    exam_policy_assert($blockedReport['total_students'] === 1 && $blockedReport['blocked_count'] === 1, 'Clearance report returns the blocked Tenant A student');
    exam_policy_assert(abs((float)$blockedReport['rows'][0]['blocking_balance'] - 500.00) < 0.01, 'Clearance report uses the stored item balance from a combined invoice');
    exam_policy_assert($blockedReport['rows'][0]['rules_passed'] === 1 && $blockedReport['rows'][0]['rules_total'] === 2, 'Clearance report exposes per-rule pass counts');

    $conn->query("UPDATE fee_invoices SET paid_amount = total_amount, status = 'paid' WHERE id = {$boardInvoiceA} AND institution_id = {$tenantA}");
    $conn->query("UPDATE fee_invoice_items SET paid_amount = amount - discount_amount WHERE id = {$boardItemId} AND institution_id = {$tenantA}");
    $eligACleared = $serviceA->checkAdmitCardEligibility($studentA);
    exam_policy_assert(($eligACleared['eligible'] ?? false) === true, 'Tenant A becomes eligible after configured fee clearance');

    $conn->query("UPDATE fee_invoices SET paid_amount = 0, status = 'exempted' WHERE id = {$boardInvoiceA} AND institution_id = {$tenantA}");
    $conn->query("UPDATE fee_invoice_items SET paid_amount = 0 WHERE id = {$boardItemId} AND institution_id = {$tenantA}");
    $eligAExempted = $serviceA->checkAdmitCardEligibility($studentA);
    exam_policy_assert(($eligAExempted['eligible'] ?? false) === true, 'Exempted issued charges satisfy admit-card clearance without pretending money was paid');

    $conn->query("UPDATE fee_invoices SET status = 'cancelled' WHERE id = {$boardInvoiceA} AND institution_id = {$tenantA}");
    $eligACancelled = $serviceA->checkAdmitCardEligibility($studentA);
    exam_policy_assert(($eligACancelled['eligible'] ?? true) === false, 'Cancelled charges do not satisfy a required admit-card fee rule');

    $conn->query("UPDATE fee_invoices SET paid_amount = total_amount, status = 'paid' WHERE id = {$boardInvoiceA} AND institution_id = {$tenantA}");
    $conn->query("UPDATE fee_invoice_items SET paid_amount = amount - discount_amount WHERE id = {$boardItemId} AND institution_id = {$tenantA}");

    $eligibleReport = $serviceA->getAdmitCardClearanceReport(null, ['clearance_status' => 'eligible', 'search' => $rollA]);
    exam_policy_assert($eligibleReport['total_students'] === 1 && $eligibleReport['eligible_count'] === 1, 'Clearance report status and roll-number filters return the cleared student');

    $eligB = $serviceB->checkAdmitCardEligibility($studentB);
    exam_policy_assert(($eligB['success'] ?? false) === true, 'Checked Tenant B admit-card eligibility');
    exam_policy_assert(($eligB['eligible'] ?? false) === true, 'Tenant B not-overdue rule allows future unpaid invoice');

    $crossTenant = $serviceA->checkAdmitCardEligibility($studentB);
    exam_policy_assert(($crossTenant['success'] ?? true) === false, 'Tenant A service cannot check Tenant B student');

    $noRules = $serviceA->savePolicy([
        'name' => 'DEV_TEST No Clearance Rules',
        'board_label' => 'SBTE',
        'result_label' => 'Board Result',
        'components' => [
            ['component_key' => 'sessional', 'label' => 'Sessional', 'weight_percentage' => 20, 'max_marks' => 100],
            ['component_key' => 'board', 'label' => 'Board', 'weight_percentage' => 80, 'max_marks' => 100],
        ],
        'clearance_rules' => [],
    ]);
    $noRulesPolicy = (int)$noRules['id'];
    $noRulesEligibility = $serviceA->checkAdmitCardEligibility($studentA, $noRulesPolicy);
    exam_policy_assert(($noRulesEligibility['success'] ?? true) === false && ($noRulesEligibility['eligible'] ?? true) === false, 'Admit-card eligibility fails closed when a policy has no active clearance rules');
    $noRulesReport = $serviceA->getAdmitCardClearanceReport(null, ['policy_id' => $noRulesPolicy]);
    exam_policy_assert($noRulesReport['configuration_status'] === 'no_rules' && $noRulesReport['not_configured_count'] === 1, 'Clearance report marks students not configured when the selected policy has no rules');

    $tmpCsv = __DIR__ . '/tmp_exam_clearance_' . bin2hex(random_bytes(4)) . '.php';
    $runner = "<?php\n"
        . "\$_SERVER['PHP_SELF'] = '/install/test';\n"
        . "require_once " . var_export(__DIR__ . '/../connection/db_config.php', true) . ";\n"
        . "require_once " . var_export(__DIR__ . '/../includes/ExamPolicyService.php', true) . ";\n"
        . "(new ExamPolicyService(\$conn, {$tenantA}))->exportAdmitCardClearanceCsv(null, ['policy_id' => {$policyA}]);\n";
    file_put_contents($tmpCsv, $runner);
    try {
        $csvOutput = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpCsv));
    } finally {
        if (file_exists($tmpCsv)) @unlink($tmpCsv);
    }
    $csvLines = array_values(array_filter(array_map('trim', explode("\n", (string)$csvOutput))));
    $csvRows = array_map('str_getcsv', $csvLines);
    exam_policy_assert(count($csvRows) >= 3 && count($csvRows[0]) === 15 && count($csvRows[1]) === 15 && count(end($csvRows)) === 15, 'Clearance CSV preserves an exact 15-column header, data, and summary shape');

    $invalid = $serviceA->savePolicy([
        'name' => 'Broken Policy',
        'components' => [
            ['component_key' => 'a', 'label' => 'A', 'weight_percentage' => 60, 'max_marks' => 100],
            ['component_key' => 'b', 'label' => 'B', 'weight_percentage' => 60, 'max_marks' => 100],
        ],
    ]);
    exam_policy_assert(($invalid['success'] ?? true) === false, 'Rejects policies whose component weights do not total 100%');

    $invalidLinkedRule = $serviceA->savePolicy([
        'name' => 'Broken Linked Clearance Policy',
        'components' => [
            ['component_key' => 'internal', 'label' => 'Internal', 'weight_percentage' => 50, 'max_marks' => 100],
            ['component_key' => 'external', 'label' => 'External', 'weight_percentage' => 50, 'max_marks' => 100],
        ],
        'clearance_rules' => [
            ['fee_head_label' => 'Foreign fee item', 'fee_plan_item_id' => 999999999, 'required_status' => 'zero_balance'],
        ],
    ]);
    exam_policy_assert(($invalidLinkedRule['success'] ?? true) === false, 'Rejects clearance rules linked outside the institution fee-plan boundary');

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
    if ($noRulesPolicy > 0) {
        $conn->query("DELETE FROM admit_card_clearance_rules WHERE policy_id = {$noRulesPolicy}");
        $conn->query("DELETE FROM exam_policy_components WHERE policy_id = {$noRulesPolicy}");
        $conn->query("DELETE FROM exam_policies WHERE id = {$noRulesPolicy}");
    }
    if ($tenantA > 0) {
        $conn->query("DELETE FROM institutions WHERE id = {$tenantA}");
    }
    if ($tenantB > 0) {
        $conn->query("DELETE FROM institutions WHERE id = {$tenantB}");
    }
    echo "Teardown complete.\n";
}
