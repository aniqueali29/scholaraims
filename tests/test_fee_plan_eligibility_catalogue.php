<?php
declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentFeePlanService.php';

function eligibilityAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$conn->begin_transaction();
try {
    $name = 'DEV_TEST Eligibility ' . $suffix;
    $email = strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $name, $email);
    $stmt->execute();
    $institutionId = (int)$conn->insert_id;
    $stmt->close();

    $sessionName = '2026-' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionId = (int)$conn->insert_id;
    $otherSessionName = '2025-' . $suffix;
    $stmt->bind_param('iss', $institutionId, $otherSessionName, $otherSessionName);
    $stmt->execute();
    $otherSessionId = (int)$conn->insert_id;
    $stmt->close();

    $departmentName = 'DEV_TEST Dept ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionId, $departmentName);
    $stmt->execute();
    $departmentId = (int)$conn->insert_id;
    $stmt->close();
    $technologyName = 'DEV_TEST Tech ' . $suffix;
    $otherTechnologyName = 'DEV_TEST Other Tech ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO technologies (dept_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $departmentId, $technologyName);
    $stmt->execute();
    $technologyId = (int)$conn->insert_id;
    $stmt->bind_param('is', $departmentId, $otherTechnologyName);
    $stmt->execute();
    $otherTechnologyId = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '1st Year', 1, 1, 1)");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $stmt->close();

    $plans = [];
    $stmt = $conn->prepare('INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, applies_to_class, department_id, technology_id, session_id, is_active) VALUES (?, ?, ?, 10000, ?, ?, ?, ?, ?)');
    $addPlan = static function (string $key, string $type, ?int $session, ?int $department, ?int $technology, int $active = 1) use ($stmt, $institutionId, $suffix, &$plans): void {
        $planName = 'DEV_TEST ' . $key . ' ' . $suffix;
        $class = '1st Year';
        $stmt->bind_param('isssiiii', $institutionId, $planName, $type, $class, $department, $technology, $session, $active);
        $stmt->execute();
        $plans[$key] = (int)$stmt->insert_id;
    };
    $addPlan('global_admission', 'admission', $sessionId, null, null);
    $addPlan('global_tuition', 'tuition', $sessionId, null, null);
    $addPlan('technology_tuition', 'tuition', $sessionId, $departmentId, $technologyId);
    $addPlan('technology_monthly', 'monthly', $sessionId, $departmentId, $technologyId);
    $addPlan('technology_scholarship', 'scholarship', $sessionId, $departmentId, $technologyId);
    $addPlan('other_technology', 'custom', $sessionId, $departmentId, $otherTechnologyId);
    $addPlan('other_session', 'custom', $otherSessionId, null, null);
    $addPlan('inactive', 'custom', $sessionId, null, null, 0);
    $stmt->close();

    $policyStmt = $conn->prepare("INSERT INTO fee_concession_policies
        (institution_id, fee_plan_id, name, discount_type, discount_value, discount_scope, payment_condition, academic_year_no, session_id, is_active)
        VALUES (?, ?, ?, 'percent', ?, 'tuition', 'none', 1, ?, 1)");
    foreach ([5 => 'QF', 10 => 'HF', 15 => 'FF'] as $rate => $policyName) {
        $nameValue = $policyName . ' ' . $suffix;
        $rateValue = (float)$rate;
        $policyStmt->bind_param('iisdi', $institutionId, $plans['technology_tuition'], $nameValue, $rateValue, $sessionId);
        $policyStmt->execute();
    }
    $policyStmt->close();

    $service = new StudentFeePlanService($conn, $institutionId, $sessionId);
    $catalogue = $service->getEligiblePlansForAdmissionContext($sessionId, $departmentId, $technologyId, '1st Year', 1);
    $catalogueIds = array_map(static fn(array $plan): int => (int)$plan['id'], $catalogue);

    foreach (['global_admission', 'technology_tuition', 'technology_monthly', 'technology_scholarship'] as $key) {
        eligibilityAssert(in_array($plans[$key], $catalogueIds, true), "Eligible {$key} package is missing.");
    }
    foreach (['global_tuition', 'other_technology', 'other_session', 'inactive'] as $key) {
        eligibilityAssert(!in_array($plans[$key], $catalogueIds, true), "Ineligible {$key} package leaked into the catalogue.");
    }
    $tuition = current(array_filter($catalogue, static fn(array $plan): bool => (int)$plan['id'] === $plans['technology_tuition']));
    $scholarship = current(array_filter($catalogue, static fn(array $plan): bool => (int)$plan['id'] === $plans['technology_scholarship']));
    eligibilityAssert(is_array($tuition) && count($tuition['discount_policies'] ?? []) === 3, 'QF/HF/FF policies are not visible on the regular tuition package.');
    eligibilityAssert(is_array($scholarship) && count($scholarship['discount_policies'] ?? []) === 0, 'A reduced-value scholarship package must not expose a second stacked concession.');

    $accepted = $service->validateAssignments([
        ['fee_plan_id' => $plans['technology_scholarship'], 'billing_mode' => 'installments', 'installment_count' => 8],
    ], $sessionId, $departmentId, $technologyId, '1st Year');
    eligibilityAssert(($accepted['valid'] ?? false) === true, 'A visible scholarship package was rejected by server validation.');

    $genericRejected = $service->validateAssignments([
        ['fee_plan_id' => $plans['global_tuition'], 'billing_mode' => 'installments', 'installment_count' => 8],
    ], $sessionId, $departmentId, $technologyId, '1st Year');
    eligibilityAssert(($genericRejected['valid'] ?? true) === false, 'A superseded generic tuition package passed server validation.');

    $foreignProgramRejected = $service->validateAssignments([
        ['fee_plan_id' => $plans['other_technology'], 'billing_mode' => 'one_time'],
    ], $sessionId, $departmentId, $technologyId, '1st Year');
    eligibilityAssert(($foreignProgramRejected['valid'] ?? true) === false, 'A different-program package passed server validation.');

    $schema = file_get_contents(__DIR__ . '/../install/schema.sql');
    eligibilityAssert($schema !== false && str_contains($schema, "'monthly'") && str_contains($schema, "'scholarship'"), 'Fresh-install schema does not preserve monthly and scholarship plan types.');

    echo "Fee plan eligibility catalogue test passed.\n";
} finally {
    $conn->rollback();
}
