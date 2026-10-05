<?php
/**
 * Dry-run and narrowly apply a technology-scoped annual fee package.
 *
 * Example:
 *   php tools/reconcile_technology_fee_package.php
 *   php tools/reconcile_technology_fee_package.php --apply --student-id=20808
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeCatalogService.php';
require_once __DIR__ . '/../includes/FeePlanService.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn->set_charset('utf8mb4');

$options = getopt('', ['apply', 'institution::', 'session::', 'technology::', 'class::', 'target::', 'student-id::']);
$apply = array_key_exists('apply', $options);
$institutionId = max(1, (int)($options['institution'] ?? 1));
$sessionId = max(1, (int)($options['session'] ?? 3));
$technologyId = max(1, (int)($options['technology'] ?? 1000));
$className = trim((string)($options['class'] ?? '1st Year'));
$targetTotal = (float)($options['target'] ?? 68000);
$studentId = (int)($options['student-id'] ?? 0);
$actor = 'system-technology-fee-reconciliation';

if ($className === '' || $targetTotal <= 0) {
    fwrite(STDERR, "Class and a positive target are required.\n");
    exit(1);
}

$scopeStmt = $conn->prepare(
    "SELECT t.id, t.name AS technology_name, t.code, t.dept_id, d.name AS department_name,
            s.name AS session_name
       FROM technologies t
       JOIN departments d ON d.id = t.dept_id AND d.institution_id = ?
       JOIN academic_sessions s ON s.id = ? AND s.institution_id = ?
      WHERE t.id = ?"
);
$scopeStmt->bind_param('iiii', $institutionId, $sessionId, $institutionId, $technologyId);
$scopeStmt->execute();
$scope = $scopeStmt->get_result()->fetch_assoc();
$scopeStmt->close();
if (!$scope) {
    fwrite(STDERR, "Technology/session scope was not found for this institution.\n");
    exit(1);
}

$genericStmt = $conn->prepare(
    "SELECT id, name, short_code, plan_type, total_amount
       FROM fee_plans
      WHERE institution_id = ? AND is_active = 1 AND technology_id IS NULL
        AND plan_type IN ('admission', 'tuition')
        AND (session_id IS NULL OR session_id = ?)
        AND (applies_to_class IS NULL OR applies_to_class = '' OR applies_to_class = ?)
      ORDER BY plan_type, session_id IS NOT NULL DESC, id
    "
);
$genericStmt->bind_param('iis', $institutionId, $sessionId, $className);
$genericStmt->execute();
$genericPlans = [];
foreach ($genericStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $plan) {
    $genericPlans[$plan['plan_type']] ??= $plan;
}
$genericStmt->close();
if (!isset($genericPlans['admission'], $genericPlans['tuition'])) {
    fwrite(STDERR, "Active generic admission and tuition plans are required as the package baseline.\n");
    exit(1);
}

$admissionAmount = (float)$genericPlans['admission']['total_amount'];
$technologyTuitionAmount = $targetTotal - $admissionAmount;
if ($technologyTuitionAmount <= 0) {
    fwrite(STDERR, "Target total must exceed the admission package amount.\n");
    exit(1);
}

$specificStmt = $conn->prepare(
    "SELECT id, name, total_amount
       FROM fee_plans
      WHERE institution_id = ? AND session_id = ? AND department_id = ? AND technology_id = ?
        AND applies_to_class = ? AND plan_type = 'tuition' AND is_active = 1
      ORDER BY id LIMIT 1"
);
$departmentId = (int)$scope['dept_id'];
$specificStmt->bind_param('iiiis', $institutionId, $sessionId, $departmentId, $technologyId, $className);
$specificStmt->execute();
$specificPlan = $specificStmt->get_result()->fetch_assoc();
$specificStmt->close();

echo "Scope: {$scope['session_name']} / {$scope['technology_name']} / {$className}\n";
echo 'Required package: Rs ' . number_format($targetTotal, 2) . "\n";
echo 'Package model: admission Rs ' . number_format($admissionAmount, 2)
    . ' + technology tuition Rs ' . number_format($technologyTuitionAmount, 2) . "\n";
if ($specificPlan) {
    $state = abs((float)$specificPlan['total_amount'] - $technologyTuitionAmount) < 0.01 ? 'READY' : 'MISMATCH';
    echo "Scoped tuition plan: {$state} #{$specificPlan['id']} {$specificPlan['name']} (Rs "
        . number_format((float)$specificPlan['total_amount'], 2) . ")\n";
} else {
    echo "Scoped tuition plan: MISSING (will be created only with --apply)\n";
}

$studentsStmt = $conn->prepare(
    "SELECT s.id, s.roll_no, s.name, s.status, s.section,
            COALESCE(SUM(CASE WHEN fi.status <> 'cancelled' THEN fi.total_amount ELSE 0 END), 0) AS gross,
            COALESCE(SUM(CASE WHEN fi.status <> 'cancelled' THEN fi.discount_amount ELSE 0 END), 0) AS discount,
            COALESCE(SUM(CASE WHEN fi.status <> 'cancelled' THEN fi.paid_amount ELSE 0 END), 0) AS paid,
            COALESCE(SUM(CASE WHEN fi.status <> 'cancelled' THEN fi.total_amount - fi.discount_amount - fi.paid_amount ELSE 0 END), 0) AS balance,
            SUM(CASE WHEN fi.status IN ('unpaid', 'overdue') AND fi.paid_amount = 0 THEN 1 ELSE 0 END) AS open_invoices
       FROM students s
       LEFT JOIN fee_invoices fi ON fi.institution_id = s.institution_id AND fi.student_id = s.id
      WHERE s.institution_id = ? AND s.session_id = ? AND s.technology_id = ? AND s.class_name = ?
      GROUP BY s.id
      ORDER BY s.roll_no"
);
$studentsStmt->bind_param('iiis', $institutionId, $sessionId, $technologyId, $className);
$studentsStmt->execute();
$students = $studentsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$studentsStmt->close();

echo "\nStudent reconciliation (" . count($students) . "):\n";
foreach ($students as $student) {
    $gross = (float)$student['gross'];
    $discount = (float)$student['discount'];
    $openInvoices = (int)$student['open_invoices'];
    if (abs($gross - $targetTotal) < 0.01 && $discount === 0.0) {
        $classification = 'OK';
    } elseif ($discount > 0) {
        $classification = 'MANUAL_REVIEW_DISCOUNT';
    } elseif ($gross < $targetTotal && $openInvoices === 1) {
        $classification = 'CORRECTABLE_BALANCE_GAP';
    } elseif ($gross > $targetTotal) {
        $classification = 'MANUAL_REVIEW_OVER_TARGET';
    } else {
        $classification = 'MANUAL_REVIEW_INCOMPLETE';
    }
    printf(
        "%-9s %-28s gross=%9.2f discount=%8.2f paid=%9.2f balance=%9.2f open=%d %s\n",
        $student['roll_no'],
        substr((string)$student['name'], 0, 28),
        $gross,
        $discount,
        (float)$student['paid'],
        (float)$student['balance'],
        $openInvoices,
        $classification
    );
}

if (!$apply) {
    echo "\nDry run only. Use --apply to create the scoped plan; add --student-id=<id> to repair one confirmed balance gap.\n";
    exit(0);
}

if ($specificPlan && abs((float)$specificPlan['total_amount'] - $technologyTuitionAmount) >= 0.01) {
    fwrite(STDERR, "Refusing to overwrite an existing scoped plan with a different amount. Review it manually.\n");
    exit(1);
}

if (!$specificPlan) {
    $itemStmt = $conn->prepare("SELECT label, amount, installment_no, academic_year_no, skip_for_direct_entry, notes, is_mandatory, fee_head_id FROM fee_plan_items WHERE plan_id = ? ORDER BY sort_order");
    $genericTuitionId = (int)$genericPlans['tuition']['id'];
    $itemStmt->bind_param('i', $genericTuitionId);
    $itemStmt->execute();
    $items = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itemStmt->close();
    $genericTuitionAmount = array_sum(array_map(static fn(array $item): float => (float)$item['amount'], $items));
    $premium = $technologyTuitionAmount - $genericTuitionAmount;
    if (!$items || $premium < 0) {
        fwrite(STDERR, "Generic tuition items cannot be safely extended to the target amount.\n");
        exit(1);
    }
    if ($premium > 0) {
        $items[] = [
            'label' => $scope['technology_name'] . ' Technology Charges',
            'amount' => $premium,
            'installment_no' => null,
            'academic_year_no' => 1,
            'skip_for_direct_entry' => 0,
            'notes' => 'Technology-specific annual package adjustment.',
            'is_mandatory' => 1,
            'fee_head_id' => null,
        ];
    }
    $planName = $scope['session_name'] . ' ' . $scope['technology_name'] . ' ' . $className . ' Tuition Package';
    $shortCode = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper((string)$scope['code'])), 0, 5) . $sessionId . 'T';
    $service = new FeePlanService($conn, $institutionId, new FeeCatalogService($conn, $institutionId));
    $result = $service->savePlan(
        0,
        $planName,
        'tuition',
        'Technology-scoped annual package. Combined with the active admission plan, the gross package is Rs ' . number_format($targetTotal, 2, '.', '') . '.',
        $className,
        $departmentId,
        $technologyId,
        $sessionId,
        array_column($items, 'label'),
        array_column($items, 'amount'),
        array_column($items, 'installment_no'),
        array_column($items, 'academic_year_no'),
        array_column($items, 'skip_for_direct_entry'),
        array_column($items, 'notes'),
        array_column($items, 'is_mandatory'),
        $actor,
        array_column($items, 'fee_head_id'),
        $shortCode
    );
    if (($result['status'] ?? '') !== 'success') {
        fwrite(STDERR, 'Scoped plan creation failed: ' . ($result['message'] ?? 'Unknown error') . "\n");
        exit(1);
    }
    echo "Created scoped tuition plan: {$planName} (Rs " . number_format($technologyTuitionAmount, 2) . ")\n";

    $specificStmt = $conn->prepare(
        "SELECT id, name, total_amount
           FROM fee_plans
          WHERE institution_id = ? AND session_id = ? AND department_id = ? AND technology_id = ?
            AND applies_to_class = ? AND plan_type = 'tuition' AND is_active = 1
          ORDER BY id DESC LIMIT 1"
    );
    $specificStmt->bind_param('iiiis', $institutionId, $sessionId, $departmentId, $technologyId, $className);
    $specificStmt->execute();
    $specificPlan = $specificStmt->get_result()->fetch_assoc();
    $specificStmt->close();
}

if (!$specificPlan) {
    fwrite(STDERR, "Scoped tuition plan could not be resolved after creation.\n");
    exit(1);
}

$genericTuitionId = (int)$genericPlans['tuition']['id'];
$specificTuitionId = (int)$specificPlan['id'];
$conn->begin_transaction();
try {
    $assignmentStmt = $conn->prepare(
        "UPDATE student_fee_plan_assignments a
           JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id
            SET a.fee_plan_id = ?
          WHERE a.institution_id = ? AND a.session_id = ? AND a.fee_plan_id = ? AND a.status = 'active'
            AND s.session_id = ? AND s.technology_id = ? AND s.class_name = ?"
    );
    $assignmentStmt->bind_param('iiiiiis', $specificTuitionId, $institutionId, $sessionId, $genericTuitionId, $sessionId, $technologyId, $className);
    $assignmentStmt->execute();
    $assignmentCount = $assignmentStmt->affected_rows;
    $assignmentStmt->close();

    $studentPlanStmt = $conn->prepare(
        "UPDATE students
            SET fee_plan_id = ?
          WHERE institution_id = ? AND session_id = ? AND technology_id = ? AND class_name = ? AND fee_plan_id = ?"
    );
    $studentPlanStmt->bind_param('iiiisi', $specificTuitionId, $institutionId, $sessionId, $technologyId, $className, $genericTuitionId);
    $studentPlanStmt->execute();
    $studentPlanCount = $studentPlanStmt->affected_rows;
    $studentPlanStmt->close();

    if ($assignmentCount > 0 || $studentPlanCount > 0) {
        logAdminAction(
            $conn,
            $institutionId,
            $actor,
            'TECHNOLOGY_FEE_PLAN_ASSIGNMENT_REMAP',
            "Scope session={$sessionId}, technology={$technologyId}, class={$className}; plan {$genericTuitionId} -> {$specificTuitionId}; assignments={$assignmentCount}; students={$studentPlanCount}"
        );
    }
    $conn->commit();
    echo "Scoped tuition pointers: {$assignmentCount} assignments and {$studentPlanCount} student defaults updated.\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, 'Scoped assignment remap failed: ' . $e->getMessage() . "\n");
    exit(1);
}

if ($studentId <= 0) {
    echo "No student balance changed. Pass --student-id=<id> only after reviewing the dry-run classification.\n";
    exit(0);
}

$conn->begin_transaction();
try {
    $studentStmt = $conn->prepare(
        "SELECT s.id, s.roll_no, s.name,
                COALESCE(SUM(CASE WHEN fi.status <> 'cancelled' THEN fi.total_amount ELSE 0 END), 0) AS gross,
                COALESCE(SUM(CASE WHEN fi.status <> 'cancelled' THEN fi.discount_amount ELSE 0 END), 0) AS discount,
                COALESCE(SUM(CASE WHEN fi.status <> 'cancelled' THEN fi.paid_amount ELSE 0 END), 0) AS paid
           FROM students s
           LEFT JOIN fee_invoices fi ON fi.institution_id = s.institution_id AND fi.student_id = s.id
          WHERE s.id = ? AND s.institution_id = ? AND s.session_id = ? AND s.technology_id = ? AND s.class_name = ?
          GROUP BY s.id FOR UPDATE"
    );
    $studentStmt->bind_param('iiiis', $studentId, $institutionId, $sessionId, $technologyId, $className);
    $studentStmt->execute();
    $student = $studentStmt->get_result()->fetch_assoc();
    $studentStmt->close();
    if (!$student) {
        throw new RuntimeException('Student does not belong to the requested academic scope.');
    }
    $gross = (float)$student['gross'];
    $discount = (float)$student['discount'];
    $delta = $targetTotal - $gross;
    if ($discount !== 0.0 || $delta <= 0) {
        throw new RuntimeException('Automatic repair requires a positive package gap and zero recorded discount.');
    }

    $invoiceStmt = $conn->prepare(
        "SELECT id, title, total_amount, discount_amount, paid_amount
           FROM fee_invoices
          WHERE institution_id = ? AND student_id = ? AND status IN ('unpaid', 'overdue') AND paid_amount = 0
          FOR UPDATE"
    );
    $invoiceStmt->bind_param('ii', $institutionId, $studentId);
    $invoiceStmt->execute();
    $openInvoices = $invoiceStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $invoiceStmt->close();
    if (count($openInvoices) !== 1 || stripos((string)$openInvoices[0]['title'], 'Outstanding Package Balance') === false) {
        throw new RuntimeException('Automatic repair requires exactly one untouched outstanding-package invoice.');
    }

    $invoiceId = (int)$openInvoices[0]['id'];
    $newInvoiceTotal = (float)$openInvoices[0]['total_amount'] + $delta;
    $updateStmt = $conn->prepare("UPDATE fee_invoices SET total_amount = ? WHERE id = ? AND institution_id = ? AND paid_amount = 0");
    $updateStmt->bind_param('dii', $newInvoiceTotal, $invoiceId, $institutionId);
    $updateStmt->execute();
    if ($updateStmt->affected_rows !== 1) {
        throw new RuntimeException('The outstanding invoice changed during reconciliation.');
    }
    $updateStmt->close();

    logAdminAction(
        $conn,
        $institutionId,
        $actor,
        'TECHNOLOGY_FEE_PACKAGE_RECONCILIATION',
        "Student {$student['roll_no']} (#{$studentId}); invoice #{$invoiceId}; package "
        . number_format($gross, 2, '.', '') . ' -> ' . number_format($targetTotal, 2, '.', '')
        . '; captured payments preserved at ' . number_format((float)$student['paid'], 2, '.', '')
    );
    $conn->commit();
    echo "Repaired {$student['roll_no']}: invoice #{$invoiceId} increased by Rs " . number_format($delta, 2) . ". Captured payments were not changed.\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, 'Student reconciliation failed: ' . $e->getMessage() . "\n");
    exit(1);
}
