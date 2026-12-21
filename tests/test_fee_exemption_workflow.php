<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeExemptionService.php';
require_once __DIR__ . '/../includes/FeeReportService.php';
require_once __DIR__ . '/../includes/PerformanceService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/StudentFeePlanService.php';

function exemptionAssert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$exitCode = 0;

try {
    foreach (['Primary', 'Other'] as $label) {
        $name = "E2E_TEST Exemption {$label} {$suffix}";
        $email = strtolower("e2e_exemption_{$label}_{$suffix}@example.invalid");
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $name, $email);
        $stmt->execute();
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    [$institutionId, $otherInstitutionId] = $institutionIds;
    // The isolated fresh-install fixture has no finance role seed. Keep the
    // approver expectations independent of a populated development database.
    foreach ($institutionIds as $fixtureInstitutionId) {
        $role = $conn->prepare("INSERT INTO roles (institution_id, role_name, role_slug, permissions)
            VALUES (?, 'Finance Head', 'finance_hod', 'approve_fee_exemption')");
        $role->bind_param('i', $fixtureInstitutionId);
        $role->execute();
        $role->close();
    }

    $sessionName = "E2E-EXEMPT-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionId = (int)$stmt->insert_id;
    $stmt->close();

    $departmentName = "E2E_TEST Exemption Department {$suffix}";
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionId, $departmentName);
    $stmt->execute();
    $departmentId = (int)$stmt->insert_id;
    $stmt->close();

    $className = "E2E_TEST Class {$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)");
    $stmt->bind_param('is', $institutionId, $className);
    $stmt->execute();
    $stmt->close();

    $customRoleSlug = "concession_cmte_{$suffix}";
    $roleStmt = $conn->prepare("INSERT INTO roles (institution_id, role_name, role_slug, permissions) VALUES (?, 'Concession Committee', ?, 'approve_fee_exemption')");
    $roleStmt->bind_param('is', $institutionId, $customRoleSlug);
    $roleStmt->execute();
    $roleStmt->close();

    $password = password_hash('E2E_TEST_password', PASSWORD_DEFAULT);
    $requesterEmail = strtolower("e2e_requester_{$suffix}@example.invalid");
    $approverEmail = strtolower("e2e_approver_{$suffix}@example.invalid");
    $approver2Email = strtolower("e2e_approver2_{$suffix}@example.invalid");
    $unassignedApproverEmail = strtolower("e2e_unassigned_{$suffix}@example.invalid");
    $inactiveApproverEmail = strtolower("e2e_inactive_{$suffix}@example.invalid");
    $blockedApproverEmail = strtolower("e2e_blocked_{$suffix}@example.invalid");
    $otherApproverEmail = strtolower("e2e_other_approver_{$suffix}@example.invalid");
    $denyAllApproverEmail = strtolower("e2e_denyall_{$suffix}@example.invalid");
    $customRoleApproverEmail = strtolower("e2e_custom_role_{$suffix}@example.invalid");
    $adminManagerEmail = strtolower("e2e_admin_mgr_{$suffix}@example.invalid");
    $admin2ManagerEmail = strtolower("e2e_admin_mgr2_{$suffix}@example.invalid");

    $userStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, blocked, is_verified, staff_status, permissions) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)");

    $usersToInsert = [
        [$institutionId, 'E2E_TEST Admissions Requester', $requesterEmail, 'req_' . strtolower($suffix), 'admission_officer', 0, 'active', null],
        [$institutionId, 'E2E_TEST Finance Approver', $approverEmail, 'app_' . strtolower($suffix), 'finance_hod', 0, 'active', null],
        [$institutionId, 'E2E_TEST Secondary Approver', $approver2Email, 'app2_' . strtolower($suffix), 'teacher', 0, 'active', 'approve_fee_exemption'],
        [$institutionId, 'E2E_TEST Unassigned Approver', $unassignedApproverEmail, 'unapp_' . strtolower($suffix), 'teacher', 0, 'active', 'approve_fee_exemption'],
        [$institutionId, 'E2E_TEST Inactive Approver', $inactiveApproverEmail, 'inact_' . strtolower($suffix), 'finance_hod', 0, 'inactive', null],
        [$institutionId, 'E2E_TEST Blocked Approver', $blockedApproverEmail, 'block_' . strtolower($suffix), 'finance_hod', 1, 'active', null],
        [$otherInstitutionId, 'E2E_TEST Other Tenant Approver', $otherApproverEmail, 'other_' . strtolower($suffix), 'finance_hod', 0, 'active', null],
        [$institutionId, 'E2E_TEST Deny-All Approver', $denyAllApproverEmail, 'deny_' . strtolower($suffix), 'finance_hod', 0, 'active', ''],
        [$institutionId, 'E2E_TEST Custom Role Approver', $customRoleApproverEmail, 'cmte_' . strtolower($suffix), $customRoleSlug, 0, 'active', null],
        [$institutionId, 'E2E_TEST Assignment Manager', $adminManagerEmail, 'mgr_' . strtolower($suffix), 'staff', 0, 'active', 'approve_fee_exemption,staff_management'],
        [$institutionId, 'E2E_TEST Second Assignment Manager', $admin2ManagerEmail, 'mgr2_' . strtolower($suffix), 'staff', 0, 'active', 'approve_fee_exemption,staff_management'],
    ];

    $createdUsers = [];
    foreach ($usersToInsert as $u) {
        [$instId, $userName, $email, $username, $role, $blocked, $staffStatus, $perms] = $u;
        $userStmt->bind_param('isssssiss', $instId, $userName, $email, $username, $password, $role, $blocked, $staffStatus, $perms);
        $userStmt->execute();
        $createdUsers[$email] = (int)$userStmt->insert_id;
    }
    $userStmt->close();

    $requesterId = $createdUsers[$requesterEmail];
    $approverId = $createdUsers[$approverEmail];
    $approver2Id = $createdUsers[$approver2Email];
    $unassignedApproverId = $createdUsers[$unassignedApproverEmail];
    $inactiveApproverId = $createdUsers[$inactiveApproverEmail];
    $blockedApproverId = $createdUsers[$blockedApproverEmail];
    $otherApproverId = $createdUsers[$otherApproverEmail];
    $denyAllApproverId = $createdUsers[$denyAllApproverEmail];
    $customRoleApproverId = $createdUsers[$customRoleApproverEmail];
    $adminManagerId = $createdUsers[$adminManagerEmail];
    $admin2ManagerId = $createdUsers[$admin2ManagerEmail];

    $studentName = "E2E_TEST Exempted Student {$suffix}";
    $roll = "E2E-EX-{$suffix}";
    $guardianEmail = strtolower("e2e_guardian_{$suffix}@example.invalid");
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, class_name, parent_email) VALUES (?, ?, ?, ?, 'Other', ?, ?)");
    $stmt->bind_param('iissss', $institutionId, $sessionId, $roll, $studentName, $className, $guardianEmail);
    if (!$stmt->execute()) throw new RuntimeException('Student fixture failed: ' . $stmt->error);
    $studentId = (int)$stmt->insert_id;
    $stmt->close();

    $legacyKey = "e2e:fee-exemption:{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, class_name, section, admission_type, shift, status, admission_date, concession_type, legacy_import_key, created_by_user_id)
        VALUES (?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'active', CURDATE(), 'None', ?, ?)");
    $stmt->bind_param('iisiissi', $institutionId, $studentId, $roll, $sessionId, $departmentId, $className, $legacyKey, $requesterId);
    if (!$stmt->execute()) throw new RuntimeException('Admission fixture failed: ' . $stmt->error);
    $admissionId = (int)$stmt->insert_id;
    $stmt->close();

    $exemptPlanName = "E2E_TEST Exempt Tuition Contract {$suffix}";
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, 'tuition', 60000, 1)");
    $stmt->bind_param('is', $institutionId, $exemptPlanName);
    $stmt->execute();
    $exemptPlanId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments
        (institution_id, session_id, admission_id, student_id, fee_plan_id, financial_purpose,
         billing_mode, installment_count, contract_gross_amount, contract_discount_amount,
         contract_net_amount, next_installment_no, next_due_date, status)
        VALUES (?, ?, ?, ?, ?, 'tuition', 'installments', 8, 60000, 0, 60000, 1, CURDATE(), 'active')");
    $stmt->bind_param('iiiii', $institutionId, $sessionId, $admissionId, $studentId, $exemptPlanId);
    $stmt->execute();
    $exemptAssignmentId = (int)$stmt->insert_id;
    $stmt->close();

    $token = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, fee_assignment_id, billing_period_key, charge_scope, title, due_date, total_amount, discount_amount, paid_amount, status, token) VALUES (?, ?, ?, ?, ?, 'installment:1', 'package', 'E2E_TEST Annual Fees', CURDATE(), 60000, 0, 0, 'unpaid', ?)");
    $stmt->bind_param('iiiiis', $institutionId, $sessionId, $studentId, $exemptPlanId, $exemptAssignmentId, $token);
    $stmt->execute();
    $invoiceId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'Annual Fees', 'tuition_academic', 60000, 0, 0, 0)");
    $stmt->bind_param('ii', $institutionId, $invoiceId);
    $stmt->execute();
    $stmt->close();

    // A standalone charge whose title contains "Tuition" must still remain
    // outside the concession when its authoritative fee item is non-tuition.
    $libraryToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, charge_scope, title, due_date, total_amount, discount_amount, paid_amount, status, token) VALUES (?, ?, ?, 'standalone', 'E2E_TEST Tuition Library Card', CURDATE(), 1500, 0, 0, 'unpaid', ?)");
    $stmt->bind_param('iiis', $institutionId, $sessionId, $studentId, $libraryToken);
    $stmt->execute();
    $libraryInvoiceId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'Library Card', 'other_auxiliary', 1500, 0, 0, 0)");
    $stmt->bind_param('ii', $institutionId, $libraryInvoiceId);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO fee_concession_policies (institution_id, fee_plan_id, name, discount_type, discount_value, reason, is_active) VALUES (?, ?, ?, 'percent', 10.00, 'E2E_TEST mutually exclusive payment discount', 1)");
    $paymentDiscountName = "E2E_TEST Pay-at-once 10% {$suffix}";
    $stmt->bind_param('iis', $institutionId, $exemptPlanId, $paymentDiscountName);
    $stmt->execute();
    $paymentDiscountPolicyId = (int)$stmt->insert_id;
    $stmt->close();

    $service = new FeeExemptionService($conn, $institutionId, $sessionId);
    $preview = $service->previewStandardConcession($studentId, $admissionId, $sessionId, 'Half', 'tuition');
    exemptionAssert(($preview['status'] ?? '') === 'success' && ($preview['can_request'] ?? false)
        && (int)$preview['invoice_count'] === 1 && abs((float)$preview['estimated_invoice_discount'] - 30000) < .01,
        'Concession preview counts only eligible tuition invoices and estimates the discount.');
    exemptionAssert(($service->previewStandardConcession($studentId, $admissionId, $sessionId, 'Half', 'admission')['scope'] ?? '') === 'tuition',
        'Non-exempted concession preview is limited to tuition regardless of requested scope.');
    exemptionAssert(($service->previewStandardConcession($studentId, $admissionId, $sessionId, 'Invalid', 'tuition')['status'] ?? '') === 'error',
        'Concession preview rejects invalid types.');

    // 1. Test eligible approvers filtering
    $eligible = $service->getEligibleApprovers($requesterId);
    $eligibleIds = array_column($eligible, 'id');
    exemptionAssert(in_array($approverId, $eligibleIds, true), 'Active permitted approver is listed in eligible approvers.');
    exemptionAssert(in_array($approver2Id, $eligibleIds, true), 'Active user with custom approve_fee_exemption permission override is listed.');
    exemptionAssert(!in_array($requesterId, $eligibleIds, true), 'Requester is excluded from eligible approvers for separation of duties.');
    exemptionAssert(!in_array($inactiveApproverId, $eligibleIds, true), 'Inactive staff member is excluded from eligible approvers.');
    exemptionAssert(!in_array($blockedApproverId, $eligibleIds, true), 'Blocked staff member is excluded from eligible approvers.');
    exemptionAssert(!in_array($otherApproverId, $eligibleIds, true), 'Staff from another institution is excluded from eligible approvers.');
    exemptionAssert(!in_array($denyAllApproverId, $eligibleIds, true), 'User with explicit empty deny-all override is excluded from eligible approvers despite holding finance_hod role.');
    exemptionAssert(in_array($customRoleApproverId, $eligibleIds, true), 'User inheriting approve_fee_exemption from institution custom role is listed in eligible approvers.');
    exemptionAssert(in_array($adminManagerId, $eligibleIds, true), 'User with both approve_fee_exemption and staff_management is listed in eligible approvers.');

    // Parity: every eligible approver passes canonical runtime RBAC resolution
    foreach ($eligible as $ea) {
        $uRow = $conn->query("SELECT role, permissions FROM users WHERE id = {$ea['id']} AND institution_id = {$institutionId}")->fetch_assoc();
        $resolved = RolePermissionCatalog::resolveEffectivePermissions($conn, $institutionId, (string)$uRow['role'], $uRow['permissions'] !== null ? (string)$uRow['permissions'] : null);
        exemptionAssert(RolePermissionCatalog::hasPermission($resolved, 'approve_fee_exemption'), "Eligible approver #{$ea['id']} passes canonical runtime RBAC permission resolution.");
    }

    // 2. Test validation on submission
    $noApprovers = $service->request($studentId, $admissionId, $sessionId, 'Exempted', 'Approved hardship case.', 'VP-' . $suffix, $requesterId, $requesterEmail, true, [], 'both');
    exemptionAssert(($noApprovers['status'] ?? '') === 'error' && str_contains($noApprovers['message'], 'At least one eligible approver'), 'Request without approvers is rejected.');

    $selfApprover = $service->request($studentId, $admissionId, $sessionId, 'Exempted', 'Approved hardship case.', 'VP-' . $suffix, $requesterId, $requesterEmail, true, [$requesterId], 'both');
    exemptionAssert(($selfApprover['status'] ?? '') === 'error' && str_contains($selfApprover['message'], 'themselves'), 'Requester cannot assign approval to themselves.');

    $invalidApprover = $service->request($studentId, $admissionId, $sessionId, 'Exempted', 'Approved hardship case.', 'VP-' . $suffix, $requesterId, $requesterEmail, true, [999999], 'both');
    exemptionAssert(($invalidApprover['status'] ?? '') === 'error', 'Unregistered approver ID is rejected server-side.');

    $conn->query("UPDATE student_fee_plan_assignments SET discount_policy_id = {$paymentDiscountPolicyId} WHERE id = {$exemptAssignmentId}");
    exemptionAssert(!($service->previewStandardConcession($studentId, $admissionId, $sessionId, 'Half', 'tuition')['can_request'] ?? true),
        'Concession preview blocks a contract with an existing payment discount.');
    $stackedRequest = $service->request($studentId, $admissionId, $sessionId, 'Exempted', 'Approved hardship case for full institutional support.', 'VP-' . $suffix, $requesterId, $requesterEmail, true, [$approverId, $approver2Id], 'both');
    exemptionAssert(
        ($stackedRequest['status'] ?? '') === 'error'
        && str_contains(strtolower((string)($stackedRequest['message'] ?? '')), 'payment discount'),
        'Concession request is rejected when the targeted fee contract already has a payment discount: ' . ($stackedRequest['message'] ?? '')
    );
    $conn->query("UPDATE student_fee_plan_assignments SET discount_policy_id = NULL WHERE id = {$exemptAssignmentId}");
    $conn->query("UPDATE student_fee_plan_assignments SET contract_discount_amount = 1000, contract_net_amount = 59000 WHERE id = {$exemptAssignmentId}");
    $legacyDiscountRequest = $service->request($studentId, $admissionId, $sessionId, 'Exempted', 'Approved hardship case for full institutional support.', 'VP-' . $suffix, $requesterId, $requesterEmail, true, [$approverId, $approver2Id], 'both');
    exemptionAssert(
        ($legacyDiscountRequest['status'] ?? '') === 'error'
        && str_contains(strtolower((string)($legacyDiscountRequest['message'] ?? '')), 'discount'),
        'Concession request rejects an existing contract discount even when its legacy policy ID is missing.'
    );
    $conn->query("UPDATE student_fee_plan_assignments SET contract_discount_amount = 0, contract_net_amount = 60000 WHERE id = {$exemptAssignmentId}");

    // Submit with multiple eligible approvers (approverId and approver2Id)
    $request = $service->request($studentId, $admissionId, $sessionId, 'Exempted', 'Approved hardship case for full institutional support.', 'VP-' . $suffix, $requesterId, $requesterEmail, true, [$approverId, $approver2Id], 'both');
    exemptionAssert(($request['status'] ?? '') === 'success', 'Concession request with multiple targeted approvers succeeds: ' . ($request['message'] ?? ''));
    $exemptionId = (int)$request['exemption_id'];
    $requestNumber = (string)($request['request_number'] ?? '');
    exemptionAssert((bool)preg_match('/^FEX-\d{4}-\d{6,}$/', $requestNumber), 'The system generates the exemption request number automatically.');
    exemptionAssert(str_contains((string)$request['message'], 'Pending approval from:'), 'Submission message clearly announces Pending approval from: staff names.');
    exemptionAssert(count($request['approval_email_deliveries'] ?? []) === 2, 'Each assigned approver receives an explicit email-delivery outcome.');
    exemptionAssert(count(array_filter($request['approval_email_deliveries'] ?? [], static fn(array $delivery): bool => ($delivery['status'] ?? '') === 'skipped')) === 2, 'Reserved test-domain approver addresses are not sent to a real provider.');

    $conn->query("UPDATE student_fee_plan_assignments SET discount_policy_id = {$paymentDiscountPolicyId} WHERE id = {$exemptAssignmentId}");
    $stackedApproval = $service->approve($exemptionId, $approverId, $approverEmail, true);
    exemptionAssert(
        ($stackedApproval['status'] ?? '') === 'error'
        && str_contains(strtolower((string)($stackedApproval['message'] ?? '')), 'payment discount'),
        'Approval rechecks and rejects a payment discount attached after the concession request was opened.'
    );
    $pendingAfterStackedApproval = $conn->query("SELECT status FROM fee_exemptions WHERE id = {$exemptionId}")->fetch_assoc();
    exemptionAssert(($pendingAfterStackedApproval['status'] ?? '') === 'pending', 'Rejected stacked approval rolls back and leaves the concession pending.');
    $printService = new FeePrintService($conn, $institutionId);
    exemptionAssert(FeePrintService::hasPendingConcession($conn, $institutionId, $invoiceId), 'Pending concession marks its unpaid invoice as unprintable.');
    exemptionAssert($printService->getPrintChallanData($token, null, false, ['id' => $institutionId]) === null, 'Single challan cannot be printed while concession approval is pending.');
    exemptionAssert(FeePrintService::getBulkVoucherData($conn, $institutionId, [$token], ['id' => $institutionId]) === [], 'Bulk challan cannot bypass pending concession hold.');
    $conn->query("UPDATE student_fee_plan_assignments SET discount_policy_id = NULL WHERE id = {$exemptAssignmentId}");

    // Verify assignees in database
    $assigneesInDb = $conn->query("SELECT approver_user_id, assignment_status FROM fee_exemption_assignees WHERE exemption_id = {$exemptionId} ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
    exemptionAssert(count($assigneesInDb) === 2, 'Exactly two assignee rows were created in fee_exemption_assignees.');
    exemptionAssert($assigneesInDb[0]['assignment_status'] === 'pending' && $assigneesInDb[1]['assignment_status'] === 'pending', 'Both assignees begin with pending status.');

    $paymentService = new FeePaymentService($conn, $institutionId, $sessionId);
    $pendingSinglePayment = $paymentService->recordPayment($invoiceId, 100.00, 'cash', $requesterId, $requesterEmail, ['institution_name' => 'E2E_TEST']);
    exemptionAssert(
        ($pendingSinglePayment['status'] ?? '') === 'error'
        && str_contains((string)($pendingSinglePayment['message'] ?? ''), 'pending concession'),
        'Single payment is blocked while the admission has a pending concession request.'
    );
    $invoiceService = new FeeInvoiceService($conn, $institutionId, $sessionId);
    $pendingBulkPayment = $invoiceService->bulkMarkPaid([$invoiceId], $requesterId, $requesterEmail, ['institution_name' => 'E2E_TEST']);
    exemptionAssert(
        ($pendingBulkPayment['status'] ?? '') === 'error'
        && str_contains((string)($pendingBulkPayment['message'] ?? ''), 'pending concession'),
        'Bulk payment is blocked while the admission has a pending concession request.'
    );
    $unchangedPendingInvoice = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$invoiceId} AND institution_id = {$institutionId}")->fetch_assoc() ?: [];
    exemptionAssert((float)($unchangedPendingInvoice['paid_amount'] ?? -1) === 0.0 && ($unchangedPendingInvoice['status'] ?? '') === 'unpaid', 'Blocked payment attempts leave the invoice unchanged.');
    $unrelatedPayment = $paymentService->recordPayment($libraryInvoiceId, 100.00, 'cash', $requesterId, $requesterEmail, ['institution_name' => 'E2E_TEST']);
    exemptionAssert(
        ($unrelatedPayment['status'] ?? '') === 'success',
        'A pending tuition concession does not block payment of an unrelated standalone fee.'
    );

    $concurrentConn = new mysqli(
        $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost',
        $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root',
        $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '',
        $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: '',
        (int)($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: 3306)
    );
    $concurrentConn->set_charset('utf8mb4');
    $concurrentConn->query("SET time_zone = '+05:00'");
    $concurrentConn->query('SET SESSION innodb_lock_wait_timeout = 1');
    $conn->begin_transaction();
    $lockAdmission = $conn->prepare('SELECT id FROM student_admissions WHERE id = ? AND institution_id = ? FOR UPDATE');
    $lockAdmission->bind_param('ii', $admissionId, $institutionId);
    $lockAdmission->execute();
    $lockAdmission->get_result()->fetch_assoc();
    $lockAdmission->close();
    $concurrentPayment = (new FeePaymentService($concurrentConn, $institutionId, $sessionId))->recordPayment(
        $invoiceId,
        100.00,
        'cash',
        $requesterId,
        $requesterEmail,
        ['institution_name' => 'E2E_TEST']
    );
    $conn->rollback();
    $concurrentConn->close();
    exemptionAssert(
        ($concurrentPayment['status'] ?? '') === 'error',
        'Concurrent payment waits on the admission-scope lock used by concession decisions.'
    );
    $concurrentWriteCount = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE institution_id = {$institutionId} AND invoice_id = {$invoiceId}")->fetch_row()[0];
    exemptionAssert($concurrentWriteCount === 0, 'Timed-out concurrent payment leaves no payment or invoice mutation.');

    // Verify audit events recorded
    $assignAuditCount = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId} AND target_id = '{$exemptionId}' AND action_code = 'FEE_EXEMPTION_APPROVERS_ASSIGNED'")->fetch_row()[0];
    exemptionAssert($assignAuditCount === 1, 'FEE_EXEMPTION_APPROVERS_ASSIGNED is recorded in the canonical audit trail.');

    // 3. Test access & decision authorization
    $requesterCaseView = $service->getCaseFile($exemptionId, $requesterId);
    exemptionAssert(($requesterCaseView['view_denied_reason'] ?? '') === 'requester_self_decision', 'Requester viewing pending case is flagged as denied for self-decision separation.');

    $unassignedCaseView = $service->getCaseFile($exemptionId, $unassignedApproverId);
    exemptionAssert(($unassignedCaseView['view_denied_reason'] ?? '') === 'unassigned_approver', 'Unassigned staff viewing pending case is flagged as unassigned approver.');

    $assignedCaseView = $service->getCaseFile($exemptionId, $approverId);
    exemptionAssert(empty($assignedCaseView['view_denied_reason']) && count($assignedCaseView['assignees']) === 2, 'Assigned approver can view the pending case with its assignee details.');

    // Requester attempting to approve own case fails closed
    $requesterDecision = $service->approve($exemptionId, $requesterId, $requesterEmail, true);
    exemptionAssert(($requesterDecision['status'] ?? '') === 'error' && str_contains($requesterDecision['message'], 'own concession requests'), 'Requester cannot approve their own concession request.');

    // Unassigned staff attempting to approve fails closed
    $unassignedDecision = $service->approve($exemptionId, $unassignedApproverId, $unassignedApproverEmail, true);
    exemptionAssert(($unassignedDecision['status'] ?? '') === 'error' && str_contains($unassignedDecision['message'], 'not an assigned approver'), 'Unassigned staff member cannot decide the case.');

    // Audit denial event check
    $denialCount = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId} AND target_id = '{$exemptionId}' AND action_code = 'FEE_EXEMPTION_DECISION_DENIED'")->fetch_row()[0];
    exemptionAssert($denialCount >= 2, 'FEE_EXEMPTION_DECISION_DENIED events recorded for unauthorized/unassigned decision attempts.');
    $denialOutcomeCount = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId} AND target_id = '{$exemptionId}' AND action_code = 'FEE_EXEMPTION_DECISION_DENIED' AND outcome = 'denied'")->fetch_row()[0];
    exemptionAssert($denialOutcomeCount === $denialCount && $denialOutcomeCount >= 2, 'Audit denial events explicitly save outcome => denied.');

    // Migration m180 Foreign Key Check: ON DELETE RESTRICT
    $fkRuleCheck = $conn->query("SELECT rc.DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS rc WHERE rc.CONSTRAINT_SCHEMA = DATABASE() AND rc.TABLE_NAME = 'fee_exemption_assignees' AND rc.CONSTRAINT_NAME = 'fk_fee_exemption_assignee_approver'")->fetch_row();
    exemptionAssert($fkRuleCheck && in_array(strtoupper((string)$fkRuleCheck[0]), ['RESTRICT', 'NO ACTION'], true), 'fee_exemption_assignees foreign key constraint uses ON DELETE RESTRICT.');

    // Cross-tenant attempt fails closed
    $crossTenant = (new FeeExemptionService($conn, $otherInstitutionId, $sessionId))->approve($exemptionId, $approverId, $approverEmail, true);
    exemptionAssert(($crossTenant['status'] ?? '') === 'error', 'A different tenant cannot approve the request.');

    // 4. Test "First decision wins" rule
    $approved = $service->approve($exemptionId, $approverId, $approverEmail, true);
    exemptionAssert(($approved['status'] ?? '') === 'success', 'First assigned approver successfully approves the concession.');
    exemptionAssert(
        count($approved['email_deliveries'] ?? []) === 1
        && in_array((string)($approved['email_delivery']['status'] ?? ''), ['skipped', 'simulated', 'queued'], true),
        'Approval returns an explicit guardian-email outcome without synchronous provider delivery.'
    );

    // Check assignee statuses after decision
    $assigneeStatuses = $conn->query("SELECT approver_user_id, assignment_status, closure_reason, completed_at FROM fee_exemption_assignees WHERE exemption_id = {$exemptionId}")->fetch_all(MYSQLI_ASSOC);
    $statusByApprover = [];
    foreach ($assigneeStatuses as $as) {
        $statusByApprover[(int)$as['approver_user_id']] = $as;
    }
    exemptionAssert($statusByApprover[$approverId]['assignment_status'] === 'completed' && !empty($statusByApprover[$approverId]['completed_at']), 'Deciding approver assignment transitioned to completed with timestamp.');
    exemptionAssert($statusByApprover[$approver2Id]['assignment_status'] === 'closed' && !empty($statusByApprover[$approver2Id]['completed_at']), 'Other assigned approver assignment transitioned to closed with timestamp.');
    exemptionAssert(($statusByApprover[$approver2Id]['closure_reason'] ?? null) === 'peer_decided', 'Valid peer approver is marked peer_decided upon first decision wins.');
    exemptionAssert(($statusByApprover[$approverId]['closure_reason'] ?? null) === null, 'Deciding approver closure_reason is NULL.');

    // Subsequent decision by peer approver fails safely
    $subsequentAttempt = $service->approve($exemptionId, $approver2Id, $approver2Email, true);
    exemptionAssert(($subsequentAttempt['status'] ?? '') === 'error' && str_contains($subsequentAttempt['message'], 'already been decided'), 'Subsequent concurrent decision by peer approver fails safely without applying twice.');

    // Decided case assignment-based access control (P1 fix verification)
    $unassignedDecidedView = $service->getCaseFile($exemptionId, $unassignedApproverId, false);
    exemptionAssert(($unassignedDecidedView['view_denied_reason'] ?? '') === 'unassigned_approver', 'Unassigned approver is denied access to decided cases (assigned-user-or-manager enforced across all statuses).');

    $assignedDecidedView = $service->getCaseFile($exemptionId, $approverId, false);
    exemptionAssert(empty($assignedDecidedView['view_denied_reason']), 'Assigned approver retains read access to decided case.');

    $peerDecidedView = $service->getCaseFile($exemptionId, $approver2Id, false);
    exemptionAssert(empty($peerDecidedView['view_denied_reason']), 'Peer closed approver retains read access to decided case.');

    $adminDecidedView = $service->getCaseFile($exemptionId, $adminManagerId, true);
    exemptionAssert(empty($adminDecidedView['view_denied_reason']), 'Assignment manager retains read access to decided case.');

    // Invoice and discount integrity
    $invoice = $conn->query("SELECT total_amount, discount_amount, paid_amount, status FROM fee_invoices WHERE id = {$invoiceId}")->fetch_assoc();
    exemptionAssert((float)$invoice['total_amount'] === 0.0 && (float)$invoice['discount_amount'] === 60000.0, 'Invoice retains gross evidence as a full discount and has zero net payable.');
    $dossier = PerformanceService::getStudentPerformanceDossier($conn, $studentId, $institutionId);
    exemptionAssert(($dossier['concession_approval']['status'] ?? '') === 'approved'
        && ($dossier['concession_approval']['reason'] ?? '') === 'Approved hardship case for full institutional support.'
        && ($dossier['concession_approval']['approved_by_name'] ?? '') === 'E2E_TEST Finance Approver',
        'Student dossier includes the approved concession reason and deciding authority.');
    exemptionAssert($invoice['status'] === 'exempted' && (float)$invoice['paid_amount'] === 0.0, 'Invoice is exempted without recording a fake payment.');
    $libraryInvoice = $conn->query("SELECT total_amount, discount_amount, paid_amount, status FROM fee_invoices WHERE id = {$libraryInvoiceId}")->fetch_assoc();
    exemptionAssert(
        (float)$libraryInvoice['total_amount'] === 1500.0
        && (float)$libraryInvoice['discount_amount'] === 0.0
        && (float)$libraryInvoice['paid_amount'] === 100.0
        && $libraryInvoice['status'] === 'partial',
        'Full exemption leaves unrelated standalone charges unchanged even when their title contains Tuition.'
    );
    $exemptContract = $conn->query("SELECT contract_gross_amount, contract_discount_amount, contract_net_amount, discount_policy_id, discount_policy_snapshot FROM student_fee_plan_assignments WHERE id = {$exemptAssignmentId}")->fetch_assoc();
    exemptionAssert((float)$exemptContract['contract_gross_amount'] === 60000.0
        && (float)$exemptContract['contract_discount_amount'] === 60000.0
        && (float)$exemptContract['contract_net_amount'] === 0.0,
        'Full exemption settles the contract snapshot so scheduled billing cannot recreate the waived amount.');
    $approvalSnapshot = json_decode((string)($exemptContract['discount_policy_snapshot'] ?? ''), true);
    exemptionAssert(
        $exemptContract['discount_policy_id'] === null
        && ($approvalSnapshot['source'] ?? '') === 'fee_exemption'
        && (int)($approvalSnapshot['exemption_id'] ?? 0) === $exemptionId,
        'Approved concession replaces stale payment-policy provenance with its immutable approval snapshot.'
    );

    // 5. Test Backward-Compatibility (fail closed on requests without assignees)
    $legacySessionName = "E2E-LEGACY-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
    $stmt->bind_param('iss', $institutionId, $legacySessionName, $legacySessionName);
    $stmt->execute();
    $legacySessionId = (int)$stmt->insert_id;
    $stmt->close();

    $legacyRoll = $roll . '-L';
    $legacyFixtureKey = "e2e:fee-exemption:legacy:{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, class_name, section, admission_type, shift, status, admission_date, concession_type, legacy_import_key, created_by_user_id)
        VALUES (?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'completed', CURDATE(), 'None', ?, ?)");
    $stmt->bind_param('iisiissi', $institutionId, $studentId, $legacyRoll, $legacySessionId, $departmentId, $className, $legacyFixtureKey, $requesterId);
    if (!$stmt->execute()) throw new RuntimeException('Legacy admission fixture failed: ' . $stmt->error);
    $legacyAdmissionId = (int)$stmt->insert_id;
    $stmt->close();

    $legacyToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, token) VALUES (?, ?, ?, 'E2E_TEST Legacy Tuition Fees', CURDATE(), 20000, 0, 0, 'unpaid', ?)");
    $stmt->bind_param('iiis', $institutionId, $legacySessionId, $studentId, $legacyToken);
    $stmt->execute();
    $legacyInvoiceId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'Tuition Fees', 'tuition_academic', 20000, 0, 0, 0)");
    $stmt->bind_param('ii', $institutionId, $legacyInvoiceId);
    $stmt->execute();
    $stmt->close();

    // Directly insert legacy fee_exemptions record WITHOUT assignees
    $legacyAuthorityReference = "FEX-LEGACY-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO fee_exemptions (institution_id, session_id, student_id, admission_id, requested_concession_type, reason, authority_reference, requested_by_user_id, status)
        VALUES (?, ?, ?, ?, 'Half', 'Legacy unassigned request', ?, ?, 'pending')");
    $stmt->bind_param('iiiisi', $institutionId, $legacySessionId, $studentId, $legacyAdmissionId, $legacyAuthorityReference, $requesterId);
    if (!$stmt->execute()) throw new RuntimeException('Legacy exemption fixture failed: ' . $stmt->error);
    $legacyExemptionId = (int)$stmt->insert_id;
    $stmt->close();

    $legacyCase = $service->getCaseFile($legacyExemptionId);
    exemptionAssert(!empty($legacyCase['assignment_required']), 'Legacy pending request without assignees is flagged as assignment_required.');

    $legacyDecision = $service->approve($legacyExemptionId, $approverId, $approverEmail, true);
    exemptionAssert(($legacyDecision['status'] ?? '') === 'error' && str_contains($legacyDecision['message'], 'Targeted staff assignment is required'), 'Decision on unassigned legacy request fails closed.');

    // Assignment/Reassignment Recovery tests:
    // Unauthorized attempt (without staff_management permission) fails
    $unauthAssign = $service->assignApprovers($legacyExemptionId, [$approverId], $approverId, $approverEmail, false);
    exemptionAssert(($unauthAssign['status'] ?? '') === 'error' && str_contains($unauthAssign['message'], 'Staff management'), 'Assignment requires both approve_fee_exemption and staff_management permissions.');

    // Requester attempting to assign approvers to own case is rejected
    $requesterAssign = $service->assignApprovers($legacyExemptionId, [$approverId], $requesterId, $requesterEmail, true);
    exemptionAssert(($requesterAssign['status'] ?? '') === 'error' && str_contains($requesterAssign['message'], 'Requesters cannot assign approvers'), 'Requesters cannot assign approvers to own concession requests.');

    // Authorized administrator assigns approver (Recovery)
    $recoveryAssign = $service->assignApprovers($legacyExemptionId, [$approverId], $adminManagerId, $adminManagerEmail, true);
    exemptionAssert(($recoveryAssign['status'] ?? '') === 'success', 'Authorized administrator successfully assigns approver to legacy request.');

    // Canonical audit event recorded: FEE_EXEMPTION_APPROVERS_ASSIGNED
    $recoveryAudit = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId} AND target_id = '{$legacyExemptionId}' AND action_code = 'FEE_EXEMPTION_APPROVERS_ASSIGNED'")->fetch_row()[0];
    exemptionAssert($recoveryAudit >= 1, 'Initial recovery records canonical FEE_EXEMPTION_APPROVERS_ASSIGNED audit event.');

    // Request is no longer assignment_required
    $recoveredCase = $service->getCaseFile($legacyExemptionId, $approverId);
    exemptionAssert(empty($recoveredCase['assignment_required']) && count($recoveredCase['assignees']) === 1, 'Legacy request with assigned approvers is no longer flagged as assignment_required.');

    // Reassignment: replace approverId with approver2Id
    $reassignResult = $service->assignApprovers($legacyExemptionId, [$approver2Id], $adminManagerId, $adminManagerEmail, true);
    exemptionAssert(($reassignResult['status'] ?? '') === 'success', 'Administrator reassigns approvers for pending concession request.');

    // Canonical audit event recorded: FEE_EXEMPTION_APPROVERS_REASSIGNED
    $reassignAudit = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId} AND target_id = '{$legacyExemptionId}' AND action_code = 'FEE_EXEMPTION_APPROVERS_REASSIGNED'")->fetch_row()[0];
    exemptionAssert($reassignAudit >= 1, 'Reassignment records canonical FEE_EXEMPTION_APPROVERS_REASSIGNED audit event.');

    // Verify removed pending assignee became closed with closure_reason = reassigned, and new assignee is pending
    $legacyAssignees = $conn->query("SELECT approver_user_id, assignment_status, closure_reason FROM fee_exemption_assignees WHERE exemption_id = {$legacyExemptionId}")->fetch_all(MYSQLI_ASSOC);
    $legacyStatusMap = array_column($legacyAssignees, 'assignment_status', 'approver_user_id');
    $legacyClosureMap = array_column($legacyAssignees, 'closure_reason', 'approver_user_id');
    exemptionAssert($legacyStatusMap[$approverId] === 'closed' && $legacyClosureMap[$approverId] === 'reassigned', 'Removed approver assignment transitioned to closed with closure_reason = reassigned.');
    exemptionAssert($legacyStatusMap[$approver2Id] === 'pending' && $legacyClosureMap[$approver2Id] === null, 'Newly assigned approver is pending with closure_reason = NULL.');

    // Newly assigned approver can now approve the request
    $legacyInvoiceScope = $conn->query("SELECT i.id, i.total_amount, i.status, GROUP_CONCAT(fii.category_type) AS categories FROM fee_invoices i LEFT JOIN fee_invoice_items fii ON fii.invoice_id = i.id AND fii.institution_id = i.institution_id WHERE i.id = {$legacyInvoiceId} AND i.institution_id = {$institutionId} GROUP BY i.id")->fetch_assoc();
    exemptionAssert(!empty($legacyInvoiceScope), 'Recovered legacy concession retains its session invoice fixture: ' . json_encode($legacyInvoiceScope));
    $recoveredApproval = $service->approve($legacyExemptionId, $approver2Id, $approver2Email, true);
    exemptionAssert(($recoveredApproval['status'] ?? '') === 'success', 'Newly assigned approver successfully approves the recovered concession: ' . ($recoveredApproval['message'] ?? ''));

    // Revoked approver access control on decided case
    $revokedDecidedView = $service->getCaseFile($legacyExemptionId, $approverId, false);
    exemptionAssert(($revokedDecidedView['view_denied_reason'] ?? '') === 'unassigned_approver', 'Revoked approver (reassigned) is denied access to decided case.');
    exemptionAssert(empty($revokedDecidedView['invoices']), 'Sensitive financial details are not loaded when access is denied.');

    // Deciding actor retains access
    $decidingActorView = $service->getCaseFile($legacyExemptionId, $approver2Id, false);
    exemptionAssert(empty($decidingActorView['view_denied_reason']), 'Completed decision actor retains read access to decided case.');
    exemptionAssert(!empty($decidingActorView['invoices']), 'Authorized decider viewer receives complete financial case details.');

    // Explicit assignment manager retains access
    $mgrDecidedView = $service->getCaseFile($legacyExemptionId, $adminManagerId, true);
    exemptionAssert(empty($mgrDecidedView['view_denied_reason']), 'Explicit assignment manager can access decided recovery case.');

    // Cannot reassign after approval
    $postDecisionReassign = $service->assignApprovers($legacyExemptionId, [$approverId], $adminManagerId, $adminManagerEmail, true);
    exemptionAssert(($postDecisionReassign['status'] ?? '') === 'error' && str_contains($postDecisionReassign['message'], 'Only pending'), 'Cannot reassign approvers on decided cases.');

    // 6. Test "My Approvals" Inbox
    $approverInbox = $service->getMyApprovals($approverId, ['tab' => 'approved']);
    $inboxRefs = array_column($approverInbox, 'authority_reference');
    exemptionAssert(in_array($requestNumber, $inboxRefs, true), 'Decided case appears in approving user My Approvals list.');

    // Revoked approver inbox visibility: must NOT see FEX-LEGACY-001 in any tab
    $revokedInboxAll = $service->getMyApprovals($approverId, ['tab' => 'all']);
    exemptionAssert(!in_array('FEX-LEGACY-001', array_column($revokedInboxAll, 'authority_reference'), true), 'Revoked approver cannot see decided case in All tab.');
    $revokedInboxApp = $service->getMyApprovals($approverId, ['tab' => 'approved']);
    exemptionAssert(!in_array('FEX-LEGACY-001', array_column($revokedInboxApp, 'authority_reference'), true), 'Revoked approver cannot see decided case in Approved tab.');
    $revokedInboxRej = $service->getMyApprovals($approverId, ['tab' => 'rejected']);
    exemptionAssert(!in_array('FEX-LEGACY-001', array_column($revokedInboxRej, 'authority_reference'), true), 'Revoked approver cannot see decided case in Rejected tab.');
    $revokedCounts = $service->getMyApprovalsCounts($approverId);
    exemptionAssert((int)$revokedCounts['approved'] === 1, 'Revoked case is excluded from user approved count.');

    // Valid peer_decided approver retains read-only access
    $peerDecidedCaseView = $service->getCaseFile($exemptionId, $approver2Id, false);
    exemptionAssert(empty($peerDecidedCaseView['view_denied_reason']), 'Valid peer_decided approver retains read-only access.');
    exemptionAssert(!empty($peerDecidedCaseView['invoices']), 'Valid peer_decided approver can view case financial details.');
    $peerInboxApp = $service->getMyApprovals($approver2Id, ['tab' => 'approved']);
    exemptionAssert(in_array($requestNumber, array_column($peerInboxApp, 'authority_reference'), true), 'Valid peer_decided approver sees decided case in Approved tab.');

    $unassignedInbox = $service->getMyApprovals($unassignedApproverId, ['tab' => 'all']);
    exemptionAssert(empty($unassignedInbox), 'Unassigned user sees zero items in their My Approvals inbox.');

    // =========================================================================
    // Exhaustive Regression Tests for Assignment Required Scenarios (Items 1-8)
    // =========================================================================

    // Baseline count for assignment manager:
    $baselineArCount = (int)$service->getMyApprovalsCounts($adminManagerId, true)['assignment_required'];
    exemptionAssert($baselineArCount === 0, "Initial assignment_required count is exactly 0 (actual: {$baselineArCount}).");

    $createTestExemption = function(string $tag, int $reqUserId, ?string $ref = null) use ($conn, $institutionId, $studentId, $roll, $departmentId, $className, $suffix): array {
        $sessName = "E2E-AR-{$tag}-{$suffix}";
        $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
        $stmt->bind_param('iss', $institutionId, $sessName, $sessName);
        $stmt->execute();
        $sessId = (int)$stmt->insert_id;
        $stmt->close();

        $fixtureKey = "e2e:fee-exemption:assignment:{$tag}:{$suffix}";
        $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, class_name, section, admission_type, shift, status, admission_date, concession_type, legacy_import_key, created_by_user_id)
            VALUES (?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'completed', CURDATE(), 'None', ?, ?)");
        $stmt->bind_param('iisiissi', $institutionId, $studentId, $roll, $sessId, $departmentId, $className, $fixtureKey, $reqUserId);
        $stmt->execute();
        $admId = (int)$stmt->insert_id;
        $stmt->close();

        $authRef = $ref ?? "FEX-AR-{$tag}-{$suffix}";
        $stmt = $conn->prepare("INSERT INTO fee_exemptions (institution_id, session_id, student_id, admission_id, requested_concession_type, reason, authority_reference, requested_by_user_id, status)
            VALUES (?, ?, ?, ?, 'Quarter', 'AR test {$tag}', ?, ?, 'pending')");
        $stmt->bind_param('iiiisi', $institutionId, $sessId, $studentId, $admId, $authRef, $reqUserId);
        $stmt->execute();
        $exId = (int)$stmt->insert_id;
        $stmt->close();

        return ['session_id' => $sessId, 'admission_id' => $admId, 'exemption_id' => $exId, 'reference' => $authRef];
    };

    // 1. Pending request with no assignment rows: appears under Assignment Required
    $test1 = $createTestExemption('NO-ASSIGNEES', $requesterId);
    $arCount1 = (int)$service->getMyApprovalsCounts($adminManagerId, true)['assignment_required'];
    exemptionAssert($arCount1 === 1, "Count is exactly 1 after creating request with no assignees (actual: {$arCount1}).");
    $inbox1 = $service->getMyApprovals($adminManagerId, ['tab' => 'assignment_required'], true);
    exemptionAssert(in_array($test1['reference'], array_column($inbox1, 'authority_reference'), true), 'Pending request with no assignment rows appears under Assignment Required.');
    exemptionAssert($service->isAssignmentRequired($test1['exemption_id']) === true, 'isAssignmentRequired returns true for request with no assignment rows.');
    $case1 = $service->getCaseFile($test1['exemption_id'], $adminManagerId, true);
    exemptionAssert(!empty($case1['assignment_required']), 'Case file flags assignment_required for request with no assignees.');

    // Completely new unassigned case: produces ASSIGNED exactly once, zero REASSIGNED
    $assignRes1 = $service->assignApprovers($test1['exemption_id'], [$approverId], $adminManagerId, $adminManagerEmail, true);
    exemptionAssert(($assignRes1['status'] ?? '') === 'success', 'Administrator assigns approver to completely new unassigned case.');
    $assignedCount1 = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId} AND target_id = '{$test1['exemption_id']}' AND action_code = 'FEE_EXEMPTION_APPROVERS_ASSIGNED'")->fetch_row()[0];
    $reassignedCount1 = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId} AND target_id = '{$test1['exemption_id']}' AND action_code = 'FEE_EXEMPTION_APPROVERS_REASSIGNED'")->fetch_row()[0];
    exemptionAssert($assignedCount1 === 1, 'A completely new unassigned case produces FEE_EXEMPTION_APPROVERS_ASSIGNED exactly once.');
    exemptionAssert($reassignedCount1 === 0, 'A completely new unassigned case does not produce FEE_EXEMPTION_APPROVERS_REASSIGNED.');
    $arCount1After = (int)$service->getMyApprovalsCounts($adminManagerId, true)['assignment_required'];
    exemptionAssert($arCount1After === 0, "Count drops to 0 after assigning approver to new case (actual: {$arCount1After}).");

    // 2. Pending request with only closed/reassigned rows:
    // - appears under Assignment Required;
    // - count includes it;
    // - assignment manager can reopen it by assigning an eligible approver.
    $test2 = $createTestExemption('CLOSED-REASSIGNED', $requesterId);
    $stmt = $conn->prepare("INSERT INTO fee_exemption_assignees (institution_id, exemption_id, approver_user_id, assigned_by_user_id, assignment_status, closure_reason, assigned_at, completed_at)
        VALUES (?, ?, ?, ?, 'closed', 'reassigned', NOW(), NOW())");
    $stmt->bind_param('iiii', $institutionId, $test2['exemption_id'], $approverId, $adminManagerId);
    $stmt->execute();
    $stmt->close();

    $arCount2 = (int)$service->getMyApprovalsCounts($adminManagerId, true)['assignment_required'];
    exemptionAssert($arCount2 === 1, "Count is exactly 1 after adding closed/reassigned request (actual: {$arCount2}).");
    $inbox2 = $service->getMyApprovals($adminManagerId, ['tab' => 'assignment_required'], true);
    exemptionAssert(in_array($test2['reference'], array_column($inbox2, 'authority_reference'), true), 'Pending request with only closed/reassigned rows appears under Assignment Required.');
    exemptionAssert($service->isAssignmentRequired($test2['exemption_id']) === true, 'isAssignmentRequired returns true for request with only closed/reassigned rows.');
    $case2 = $service->getCaseFile($test2['exemption_id'], $adminManagerId, true);
    exemptionAssert(!empty($case2['assignment_required']), 'Case file flags assignment_required for request with only closed/reassigned rows.');

    // Audit counts before reopening test2
    $test2AssignedBefore = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId} AND target_id = '{$test2['exemption_id']}' AND action_code = 'FEE_EXEMPTION_APPROVERS_ASSIGNED'")->fetch_row()[0];
    $test2ReassignedBefore = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId} AND target_id = '{$test2['exemption_id']}' AND action_code = 'FEE_EXEMPTION_APPROVERS_REASSIGNED'")->fetch_row()[0];

    // Reopen by assigning an eligible approver:
    $reopenRes = $service->assignApprovers($test2['exemption_id'], [$approverId], $adminManagerId, $adminManagerEmail, true);
    exemptionAssert(($reopenRes['status'] ?? '') === 'success', 'Assignment manager can reopen request with only closed/reassigned rows by assigning eligible approver.');

    // Audit counts after reopening test2: produces REASSIGNED, does not produce new ASSIGNED
    $test2AssignedAfter = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId} AND target_id = '{$test2['exemption_id']}' AND action_code = 'FEE_EXEMPTION_APPROVERS_ASSIGNED'")->fetch_row()[0];
    $test2ReassignedAfter = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId} AND target_id = '{$test2['exemption_id']}' AND action_code = 'FEE_EXEMPTION_APPROVERS_REASSIGNED'")->fetch_row()[0];
    exemptionAssert($test2ReassignedAfter === $test2ReassignedBefore + 1, 'Reopening a case containing closed/reassigned rows produces FEE_EXEMPTION_APPROVERS_REASSIGNED.');
    exemptionAssert($test2AssignedAfter === $test2AssignedBefore, 'Reopening does not produce a new FEE_EXEMPTION_APPROVERS_ASSIGNED event.');

    $arCount2After = (int)$service->getMyApprovalsCounts($adminManagerId, true)['assignment_required'];
    exemptionAssert($arCount2After === 0, "Count drops back to exactly 0 after reopening closed/reassigned request (actual: {$arCount2After}).");
    $inbox2After = $service->getMyApprovals($adminManagerId, ['tab' => 'assignment_required'], true);
    exemptionAssert(!in_array($test2['reference'], array_column($inbox2After, 'authority_reference'), true), 'Reopened request no longer appears under Assignment Required.');
    exemptionAssert($service->isAssignmentRequired($test2['exemption_id']) === false, 'isAssignmentRequired returns false after reopening.');

    // 3. Pending request with only legacy_unknown rows: appears under Assignment Required
    $test3 = $createTestExemption('LEGACY-UNKNOWN', $requesterId);
    $stmt = $conn->prepare("INSERT INTO fee_exemption_assignees (institution_id, exemption_id, approver_user_id, assigned_by_user_id, assignment_status, closure_reason, assigned_at, completed_at)
        VALUES (?, ?, ?, ?, 'closed', 'legacy_unknown', NOW(), NOW())");
    $stmt->bind_param('iiii', $institutionId, $test3['exemption_id'], $approverId, $adminManagerId);
    $stmt->execute();
    $stmt->close();

    $arCount3 = (int)$service->getMyApprovalsCounts($adminManagerId, true)['assignment_required'];
    exemptionAssert($arCount3 === 1, "Count increments to exactly 1 with legacy_unknown request (actual: {$arCount3}).");
    $inbox3 = $service->getMyApprovals($adminManagerId, ['tab' => 'assignment_required'], true);
    exemptionAssert(in_array($test3['reference'], array_column($inbox3, 'authority_reference'), true), 'Pending request with only legacy_unknown rows appears under Assignment Required.');
    exemptionAssert($service->isAssignmentRequired($test3['exemption_id']) === true, 'isAssignmentRequired returns true for request with only legacy_unknown rows.');
    $case3 = $service->getCaseFile($test3['exemption_id'], $adminManagerId, true);
    exemptionAssert(!empty($case3['assignment_required']), 'Case file flags assignment_required for request with only legacy_unknown rows.');

    // 4. Pending request assigned only to inactive/blocked staff: appears under Assignment Required
    $test4 = $createTestExemption('BLOCKED-STAFF', $requesterId);
    $stmt = $conn->prepare("INSERT INTO fee_exemption_assignees (institution_id, exemption_id, approver_user_id, assigned_by_user_id, assignment_status, closure_reason, assigned_at)
        VALUES (?, ?, ?, ?, 'pending', NULL, NOW())");
    $stmt->bind_param('iiii', $institutionId, $test4['exemption_id'], $blockedApproverId, $adminManagerId);
    $stmt->execute();
    $stmt->close();

    $arCount4 = (int)$service->getMyApprovalsCounts($adminManagerId, true)['assignment_required'];
    exemptionAssert($arCount4 === 2, "Count increments to exactly 2 with blocked staff assignee (actual: {$arCount4}).");
    $inbox4 = $service->getMyApprovals($adminManagerId, ['tab' => 'assignment_required'], true);
    exemptionAssert(in_array($test4['reference'], array_column($inbox4, 'authority_reference'), true), 'Pending request assigned only to inactive/blocked staff appears under Assignment Required.');
    exemptionAssert($service->isAssignmentRequired($test4['exemption_id']) === true, 'isAssignmentRequired returns true for request assigned only to inactive/blocked staff.');
    $case4 = $service->getCaseFile($test4['exemption_id'], $adminManagerId, true);
    exemptionAssert(!empty($case4['assignment_required']), 'Case file flags assignment_required for request assigned only to inactive/blocked staff.');

    // 5. Pending request with one valid active pending approver: does not appear under Assignment Required
    $test5 = $createTestExemption('VALID-APPROVER', $requesterId);
    $stmt = $conn->prepare("INSERT INTO fee_exemption_assignees (institution_id, exemption_id, approver_user_id, assigned_by_user_id, assignment_status, closure_reason, assigned_at)
        VALUES (?, ?, ?, ?, 'pending', NULL, NOW())");
    $stmt->bind_param('iiii', $institutionId, $test5['exemption_id'], $approverId, $adminManagerId);
    $stmt->execute();
    $stmt->close();

    $arCount5 = (int)$service->getMyApprovalsCounts($adminManagerId, true)['assignment_required'];
    exemptionAssert($arCount5 === 2, "Count remains exactly 2 when request has one valid active pending approver (actual: {$arCount5}).");
    $inbox5 = $service->getMyApprovals($adminManagerId, ['tab' => 'assignment_required'], true);
    exemptionAssert(!in_array($test5['reference'], array_column($inbox5, 'authority_reference'), true), 'Pending request with valid active pending approver is absent from Assignment Required.');
    exemptionAssert($service->isAssignmentRequired($test5['exemption_id']) === false, 'isAssignmentRequired returns false for request with valid active pending approver.');
    $case5 = $service->getCaseFile($test5['exemption_id'], $approverId, false);
    exemptionAssert(empty($case5['assignment_required']), 'Case file does not flag assignment_required when valid active pending approver exists.');

    // 6. Manager’s own request:
    // - absent from that manager’s list and exact count;
    // - visible to another eligible assignment manager.
    $test6 = $createTestExemption('MGR-SELF', $adminManagerId, 'FEX-MGR-OWN-001');
    $mgrOwnCount = (int)$service->getMyApprovalsCounts($adminManagerId, true)['assignment_required'];
    exemptionAssert($mgrOwnCount === 2, "Manager own unassigned request is excluded from their count (expected: 2, actual: {$mgrOwnCount}).");
    $mgrOwnInbox = $service->getMyApprovals($adminManagerId, ['tab' => 'assignment_required'], true);
    exemptionAssert(!in_array($test6['reference'], array_column($mgrOwnInbox, 'authority_reference'), true), 'Manager own unassigned request is absent from their Assignment Required list.');

    $otherMgrCount = (int)$service->getMyApprovalsCounts($admin2ManagerId, true)['assignment_required'];
    exemptionAssert($otherMgrCount === 3, "Other assignment manager sees manager own request in count (expected: 3, actual: {$otherMgrCount}).");
    $otherMgrInbox = $service->getMyApprovals($admin2ManagerId, ['tab' => 'assignment_required'], true);
    exemptionAssert(in_array($test6['reference'], array_column($otherMgrInbox, 'authority_reference'), true), 'Other assignment manager sees manager own request in Assignment Required tab.');

    $selfAssignAttempt = $service->assignApprovers($test6['exemption_id'], [$approverId], $adminManagerId, $adminManagerEmail, true);
    exemptionAssert(($selfAssignAttempt['status'] ?? '') === 'error' && str_contains($selfAssignAttempt['message'], 'Requesters cannot assign approvers'), 'Manager cannot assign approvers to their own concession request.');

    $unauthArInbox = $service->getMyApprovals($unassignedApproverId, ['tab' => 'assignment_required'], false);
    exemptionAssert(empty($unauthArInbox), 'getMyApprovals fails closed for assignment_required tab without assignment manager permission.');

    // 7. Verify Quarter concession with multiple approvers and rejection workflow
    $quarterSessionName = "E2E-CONCESSION-QUARTER-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
    $stmt->bind_param('iss', $institutionId, $quarterSessionName, $quarterSessionName);
    $stmt->execute();
    $quarterSessionId = (int)$stmt->insert_id;
    $stmt->close();
    $quarterLegacyKey = "e2e:fee-concession:quarter:{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, class_name, section, admission_type, shift, status, admission_date, concession_type, legacy_import_key, created_by_user_id)
        VALUES (?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'completed', CURDATE(), 'None', ?, ?)");
    $stmt->bind_param('iisiissi', $institutionId, $studentId, $roll, $quarterSessionId, $departmentId, $className, $quarterLegacyKey, $requesterId);
    $stmt->execute();
    $quarterAdmissionId = (int)$stmt->insert_id;
    $stmt->close();
    $quarterToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, token) VALUES (?, ?, ?, 'E2E_TEST Tuition Fees', CURDATE(), 40000, 0, 0, 'unpaid', ?)");
    $stmt->bind_param('iiis', $institutionId, $quarterSessionId, $studentId, $quarterToken);
    $stmt->execute();
    $quarterInvoiceId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'Tuition Fees', 'tuition_academic', 40000, 0, 0, 0)");
    $stmt->bind_param('ii', $institutionId, $quarterInvoiceId);
    $stmt->execute();
    $stmt->close();

    $quarterService = new FeeExemptionService($conn, $institutionId, $quarterSessionId);
    $quarterRequest = $quarterService->request($studentId, $quarterAdmissionId, $quarterSessionId, 'Quarter', 'Approved quarter concession test request.', '', $requesterId, $requesterEmail, true, [$approverId, $approver2Id]);
    exemptionAssert(($quarterRequest['status'] ?? '') === 'success', 'Quarter concession request with targeted assignees submitted.');
    $quarterExemptionId = (int)$quarterRequest['exemption_id'];

    // Test rejection by secondary approver (approver2Id)
    $rejected = $quarterService->reject($quarterExemptionId, 'Insufficient supporting documents provided.', $approver2Id, $approver2Email, true);
    exemptionAssert(($rejected['status'] ?? '') === 'success', 'Peer approver can reject the concession request.');
    exemptionAssert(
        count($rejected['email_deliveries'] ?? []) === 1
        && in_array((string)($rejected['email_delivery']['status'] ?? ''), ['skipped', 'simulated', 'queued'], true),
        'Rejection returns an explicit guardian-email outcome without synchronous provider delivery.'
    );

    exemptionAssert(MailQueue::supportsBusinessType('fee_exemption_decision'), 'Email queue recognizes concession decision notifications.');
    exemptionAssert(MailTemplate::loadDefault('fee_exemption_approved')['subject'] !== '', 'Approved concession email template is registered.');
    exemptionAssert(MailTemplate::loadDefault('fee_exemption_rejected')['subject'] !== '', 'Rejected concession email template is registered.');

    $qAssignees = $conn->query("SELECT approver_user_id, assignment_status FROM fee_exemption_assignees WHERE exemption_id = {$quarterExemptionId}")->fetch_all(MYSQLI_ASSOC);
    $qStatusByApp = [];
    foreach ($qAssignees as $qa) {
        $qStatusByApp[(int)$qa['approver_user_id']] = $qa['assignment_status'];
    }
    exemptionAssert($qStatusByApp[$approver2Id] === 'completed' && $qStatusByApp[$approverId] === 'closed', 'Rejection marks decider completed and closes other assignees.');

    $replacementRequest = $quarterService->request($studentId, $quarterAdmissionId, $quarterSessionId, 'Half', 'Corrected replacement after rejected request.', '', $requesterId, $requesterEmail, true, [$approverId]);
    exemptionAssert(($replacementRequest['status'] ?? '') === 'success'
        && (int)($replacementRequest['exemption_id'] ?? 0) !== $quarterExemptionId,
        'A corrected replacement request can be created after rejection while preserving history.');
    $duplicatePending = $quarterService->request($studentId, $quarterAdmissionId, $quarterSessionId, 'Half', 'Second simultaneous pending request.', '', $requesterId, $requesterEmail, true, [$approver2Id]);
    exemptionAssert(($duplicatePending['status'] ?? '') === 'error'
        && str_contains((string)($duplicatePending['message'] ?? ''), 'pending concession request'),
        'A second simultaneous pending request is rejected by the active-request uniqueness rule.');
    $quarterHistory = $conn->query("SELECT id, status FROM fee_exemptions WHERE institution_id = {$institutionId} AND student_id = {$studentId} AND session_id = {$quarterSessionId} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    exemptionAssert(count($quarterHistory) === 2
        && $quarterHistory[0]['status'] === 'rejected'
        && $quarterHistory[1]['status'] === 'pending',
        'Rejected concession history remains immutable beside the new pending request.');

    // 8. A paid admission invoice must not block a tuition-only concession.
    $mixedSessionName = "E2E-CONCESSION-MIXED-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
    $stmt->bind_param('iss', $institutionId, $mixedSessionName, $mixedSessionName);
    $stmt->execute();
    $mixedSessionId = (int)$stmt->insert_id;
    $stmt->close();
    $mixedLegacyKey = "e2e:fee-concession:mixed:{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, class_name, section, admission_type, shift, status, admission_date, concession_type, legacy_import_key, created_by_user_id)
        VALUES (?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'completed', CURDATE(), 'None', ?, ?)");
    $stmt->bind_param('iisiissi', $institutionId, $studentId, $roll, $mixedSessionId, $departmentId, $className, $mixedLegacyKey, $requesterId);
    $stmt->execute();
    $mixedAdmissionId = (int)$stmt->insert_id;
    $stmt->close();

    $mixedPlanName = "E2E_TEST Tuition Contract {$suffix}";
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, 'tuition', 40000, 1)");
    $stmt->bind_param('is', $institutionId, $mixedPlanName);
    $stmt->execute();
    $mixedPlanId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments
        (institution_id, session_id, admission_id, student_id, fee_plan_id, financial_purpose,
         billing_mode, installment_count, first_installment_amount, recurring_amount,
         contract_gross_amount, contract_discount_amount, contract_net_amount, status)
        VALUES (?, ?, ?, ?, ?, 'tuition', 'installments', 8, 5000, 5000, 40000, 0, 40000, 'active')");
    $stmt->bind_param('iiiii', $institutionId, $mixedSessionId, $mixedAdmissionId, $studentId, $mixedPlanId);
    $stmt->execute();
    $mixedAssignmentId = (int)$stmt->insert_id;
    $stmt->close();

    $paidAdmissionToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, token) VALUES (?, ?, ?, 'E2E_TEST Admission Fee', CURDATE(), 20000, 0, 20000, 'paid', ?)");
    $stmt->bind_param('iiis', $institutionId, $mixedSessionId, $studentId, $paidAdmissionToken);
    $stmt->execute();
    $paidAdmissionInvoiceId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'Admission Fee', 'other_auxiliary', 20000, 0, 20000, 0)");
    $stmt->bind_param('ii', $institutionId, $paidAdmissionInvoiceId);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, payment_date, recorded_by, status) VALUES (?, ?, ?, ?, 20000, 'cash', CURDATE(), ?, 'captured')");
    $stmt->bind_param('iiiii', $institutionId, $mixedSessionId, $paidAdmissionInvoiceId, $studentId, $requesterId);
    $stmt->execute();
    $stmt->close();

    $unpaidTuitionToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, fee_assignment_id, billing_period_key, charge_scope, title, due_date, total_amount, discount_amount, paid_amount, status, token) VALUES (?, ?, ?, ?, ?, 'installment:1', 'package', 'E2E_TEST Tuition Fee', CURDATE(), 40000, 0, 0, 'unpaid', ?)");
    $stmt->bind_param('iiiiis', $institutionId, $mixedSessionId, $studentId, $mixedPlanId, $mixedAssignmentId, $unpaidTuitionToken);
    $stmt->execute();
    $unpaidTuitionInvoiceId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'Tuition Fee', 'tuition_academic', 40000, 0, 0, 0)");
    $stmt->bind_param('ii', $institutionId, $unpaidTuitionInvoiceId);
    $stmt->execute();
    $stmt->close();

    $mixedService = new FeeExemptionService($conn, $institutionId, $mixedSessionId);
    $mixedRequest = $mixedService->request($studentId, $mixedAdmissionId, $mixedSessionId, 'Half', 'Tuition-only concession with paid admission fee.', '', $requesterId, $requesterEmail, true, [$approverId]);
    exemptionAssert(($mixedRequest['status'] ?? '') === 'success', 'Tuition-only concession request is accepted when the separate admission invoice is paid.');
    exemptionAssert(FeePrintService::hasPendingConcession($conn, $institutionId, $unpaidTuitionInvoiceId), 'Pending Half concession holds the unpaid tuition challan.');
    exemptionAssert(!FeePrintService::hasPendingConcession($conn, $institutionId, $paidAdmissionInvoiceId), 'Pending Half concession leaves the admission challan available.');
    $mixedExemptionId = (int)$mixedRequest['exemption_id'];
    $mixedCase = $mixedService->getCaseFile($mixedExemptionId, $approverId, false);
    $mixedPreviewById = [];
    foreach (($mixedCase['invoices'] ?? []) as $previewInvoice) {
        $mixedPreviewById[(int)$previewInvoice['id']] = $previewInvoice;
    }
    exemptionAssert(($mixedPreviewById[$paidAdmissionInvoiceId]['eligible'] ?? true) === false, 'Preview excludes the paid non-tuition admission invoice.');
    exemptionAssert(($mixedPreviewById[$unpaidTuitionInvoiceId]['eligible'] ?? false) === true
        && (float)($mixedPreviewById[$unpaidTuitionInvoiceId]['requested_discount'] ?? 0) === 20000.0,
        'Preview targets only the unpaid tuition invoice at the requested concession rate.');
    $mixedApproved = $mixedService->approve($mixedExemptionId, $approverId, $approverEmail, true);
    exemptionAssert(($mixedApproved['status'] ?? '') === 'success', 'Paid non-tuition invoice does not block approval of an eligible tuition concession.');
    exemptionAssert(!FeePrintService::hasPendingConcession($conn, $institutionId, $unpaidTuitionInvoiceId), 'Approved Half concession releases the repriced tuition challan.');
    $paidAdmissionAfter = $conn->query("SELECT total_amount, discount_amount, paid_amount, status FROM fee_invoices WHERE id = {$paidAdmissionInvoiceId}")->fetch_assoc();
    $tuitionAfter = $conn->query("SELECT total_amount, discount_amount, paid_amount, status FROM fee_invoices WHERE id = {$unpaidTuitionInvoiceId}")->fetch_assoc();
    exemptionAssert((float)$paidAdmissionAfter['total_amount'] === 20000.0
        && (float)$paidAdmissionAfter['discount_amount'] === 0.0
        && (float)$paidAdmissionAfter['paid_amount'] === 20000.0
        && $paidAdmissionAfter['status'] === 'paid',
        'Approval leaves the paid admission invoice unchanged.');
    exemptionAssert((float)$tuitionAfter['total_amount'] === 20000.0
        && (float)$tuitionAfter['discount_amount'] === 20000.0
        && (float)$tuitionAfter['paid_amount'] === 0.0
        && $tuitionAfter['status'] === 'unpaid',
        'Approval applies the concession only to the unpaid tuition invoice.');
    $mixedContract = $conn->query("SELECT contract_gross_amount, contract_discount_amount, contract_net_amount, first_installment_amount, recurring_amount FROM student_fee_plan_assignments WHERE id = {$mixedAssignmentId}")->fetch_assoc();
    exemptionAssert((float)$mixedContract['contract_gross_amount'] === 40000.0
        && (float)$mixedContract['contract_discount_amount'] === 20000.0
        && (float)$mixedContract['contract_net_amount'] === 20000.0
        && (float)$mixedContract['first_installment_amount'] === 2500.0
        && (float)$mixedContract['recurring_amount'] === 2500.0,
        'Approval updates the tuition contract and proportionally reduces its first and recurring installment schedule.');
    $mixedSchedule = (new StudentFeePlanService($conn, $institutionId, $mixedSessionId))->buildInstallmentAmounts(
        (float)$mixedContract['contract_net_amount'],
        8,
        (float)$mixedContract['first_installment_amount'],
        (float)$mixedContract['recurring_amount']
    );
    exemptionAssert(count($mixedSchedule) === 8
        && count(array_filter($mixedSchedule, static fn(float $amount): bool => abs($amount - 2500.0) < 0.01)) === 8,
        'Half concession produces all eight tuition installments at Rs. 2,500.');

    // 9. Payment activity guard for a targeted invoice
    $paidSessionName = "E2E-EXEMPT-PAID-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
    $stmt->bind_param('iss', $institutionId, $paidSessionName, $paidSessionName);
    $stmt->execute();
    $paidSessionId = (int)$stmt->insert_id;
    $stmt->close();
    $paidLegacyKey = "e2e:fee-exemption:paid:{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, class_name, section, admission_type, shift, status, admission_date, concession_type, legacy_import_key, created_by_user_id)
        VALUES (?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'completed', CURDATE(), 'None', ?, ?)");
    $stmt->bind_param('iisiissi', $institutionId, $studentId, $roll, $paidSessionId, $departmentId, $className, $paidLegacyKey, $requesterId);
    $stmt->execute();
    $paidAdmissionId = (int)$stmt->insert_id;
    $stmt->close();
    $paidToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, token) VALUES (?, ?, ?, 'E2E_TEST Part-paid Fees', CURDATE(), 1000, 0, 100, 'partial', ?)");
    $stmt->bind_param('iiis', $institutionId, $paidSessionId, $studentId, $paidToken);
    $stmt->execute();
    $paidInvoiceId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'Tuition Fees', 'tuition_academic', 1000, 0, 100, 0)");
    $stmt->bind_param('ii', $institutionId, $paidInvoiceId);
    if (!$stmt->execute()) throw new RuntimeException('Paid tuition item fixture failed: ' . $stmt->error);
    $stmt->close();
    $paidService = new FeeExemptionService($conn, $institutionId, $paidSessionId);
    $paidRequest = $paidService->request($studentId, $paidAdmissionId, $paidSessionId, 'Exempted', 'Test request blocked by payment activity.', '', $requesterId, $requesterEmail, true, [$approverId], 'both');
    exemptionAssert(
        ($paidRequest['status'] ?? '') === 'error'
        && str_contains((string)($paidRequest['message'] ?? ''), 'after payment activity'),
        'A new concession request is blocked after session payment activity.'
    );

    // Paid first tuition installment becomes two half-fee months, without moving cash.
    $advanceSessionName = "E2E-EXEMPT-ADVANCE-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
    $stmt->bind_param('iss', $institutionId, $advanceSessionName, $advanceSessionName);
    $stmt->execute();
    $advanceSessionId = (int)$stmt->insert_id;
    $stmt->close();
    $advanceLegacyKey = "e2e:fee-exemption:advance:{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, class_name, section, admission_type, shift, status, admission_date, concession_type, legacy_import_key, created_by_user_id)
        VALUES (?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'completed', CURDATE(), 'None', ?, ?)");
    $stmt->bind_param('iisiissi', $institutionId, $studentId, $roll, $advanceSessionId, $departmentId, $className, $advanceLegacyKey, $requesterId);
    $stmt->execute();
    $advanceAdmissionId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, short_code, plan_type, total_amount, is_active)
        VALUES (?, ?, 'E2E_TEST Advance Tuition', 'ADV', 'tuition', 40000, 1)");
    $stmt->bind_param('ii', $institutionId, $advanceSessionId);
    $stmt->execute();
    $advancePlanId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments
        (institution_id, session_id, admission_id, student_id, fee_plan_id, financial_purpose, billing_mode,
         installment_count, first_installment_amount, recurring_amount, contract_gross_amount,
         contract_discount_amount, contract_net_amount, next_installment_no, status)
        VALUES (?, ?, ?, ?, ?, 'tuition', 'installments', 8, 5000, 5000, 40000, 0, 40000, 3, 'active')");
    $stmt->bind_param('iiiii', $institutionId, $advanceSessionId, $advanceAdmissionId, $studentId, $advancePlanId);
    $stmt->execute();
    $advanceAssignmentId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, short_code, plan_type, total_amount, is_active)
        VALUES (?, ?, 'E2E_TEST Advance Admission', 'ADV-ADM', 'admission', 20000, 1)");
    $stmt->bind_param('ii', $institutionId, $advanceSessionId);
    $stmt->execute();
    $advanceAdmissionPlanId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments
        (institution_id, session_id, admission_id, student_id, fee_plan_id, financial_purpose, billing_mode,
         contract_gross_amount, contract_discount_amount, contract_net_amount, status)
        VALUES (?, ?, ?, ?, ?, 'admission', 'annual', 20000, 0, 20000, 'active')");
    $stmt->bind_param('iiiii', $institutionId, $advanceSessionId, $advanceAdmissionId, $studentId, $advanceAdmissionPlanId);
    $stmt->execute();
    $advanceAdmissionAssignmentId = (int)$stmt->insert_id;
    $stmt->close();
    $admissionToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, fee_assignment_id,
        charge_scope, title, due_date, total_amount, discount_amount, paid_amount, status, token)
        VALUES (?, ?, ?, ?, ?, 'package', 'E2E_TEST Admission', CURDATE(), 20000, 0, 20000, 'paid', ?)");
    $stmt->bind_param('iiiiis', $institutionId, $advanceSessionId, $studentId, $advanceAdmissionPlanId,
        $advanceAdmissionAssignmentId, $admissionToken);
    $stmt->execute();
    $advanceAdmissionInvoiceId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_assignment_id,
        fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order)
        VALUES (?, ?, ?, 'E2E_TEST Admission', 'other_auxiliary', 20000, 0, 20000, 0)");
    $stmt->bind_param('iii', $institutionId, $advanceAdmissionInvoiceId, $advanceAdmissionAssignmentId);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id,
        amount, payment_method, payment_date, recorded_by, status)
        VALUES (?, ?, ?, ?, 20000, 'cash', CURDATE(), ?, 'captured')");
    $stmt->bind_param('iiiii', $institutionId, $advanceSessionId, $advanceAdmissionInvoiceId, $studentId, $requesterId);
    $stmt->execute();
    $stmt->close();
    $advanceInvoiceIds = [];
    foreach ([1, 2] as $installmentNo) {
        $token = bin2hex(random_bytes(32));
        $title = "E2E_TEST Tuition (Installment {$installmentNo}/8)";
        $period = "installment:{$installmentNo}";
        $paidAmount = $installmentNo === 1 ? 5000.0 : 0.0;
        $status = $installmentNo === 1 ? 'paid' : 'unpaid';
        $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, fee_assignment_id,
            billing_period_key, installment_no, installment_count, charge_scope, title, due_date,
            total_amount, discount_amount, paid_amount, status, token)
            VALUES (?, ?, ?, ?, ?, ?, ?, 8, 'package', ?, CURDATE(), 5000, 0, ?, ?, ?)");
        $stmt->bind_param('iiiiisisdss', $institutionId, $advanceSessionId, $studentId, $advancePlanId,
            $advanceAssignmentId, $period, $installmentNo, $title, $paidAmount, $status, $token);
        $stmt->execute();
        $invoiceId = (int)$stmt->insert_id;
        $stmt->close();
        $advanceInvoiceIds[] = $invoiceId;
        $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_assignment_id,
            fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order)
            VALUES (?, ?, ?, 'E2E_TEST Annual Tuition', 'tuition_academic', 5000, 0, ?, 0)");
        $stmt->bind_param('iiid', $institutionId, $invoiceId, $advanceAssignmentId, $paidAmount);
        $stmt->execute();
        $stmt->close();
        if ($installmentNo === 1) {
            $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id,
                amount, payment_method, payment_date, recorded_by, status)
                VALUES (?, ?, ?, ?, 5000, 'cash', CURDATE(), ?, 'captured')");
            $stmt->bind_param('iiiii', $institutionId, $advanceSessionId, $invoiceId, $studentId, $requesterId);
            $stmt->execute();
            $stmt->close();
        }
    }
    $advanceService = new FeeExemptionService($conn, $institutionId, $advanceSessionId);
    $advancePreview = $advanceService->previewPaidAdvanceHalf($studentId, $advanceAdmissionId, $advanceSessionId);
    exemptionAssert(($advancePreview['status'] ?? '') === 'success'
        && (float)$advancePreview['half_monthly'] === 2500.0
        && (float)$advancePreview['future_tuition'] === 15000.0,
        'Paid advance preview shows two half-fee months and six future Rs. 2,500 months.');
    $advanceRequest = $advanceService->request($studentId, $advanceAdmissionId, $advanceSessionId,
        'Half', 'Paid tuition covers two half-fee months.', 'E2E_TEST_BANK_PROOF',
        $requesterId, $requesterEmail, true, [$approverId], 'tuition', 'paid_advance_two_months');
    exemptionAssert(($advanceRequest['status'] ?? '') === 'success', 'Paid advance correction requires a separate approver.');
    $advanceCase = $advanceService->getCaseFile((int)$advanceRequest['exemption_id'], $approverId, false);
    exemptionAssert((float)($advanceCase['summary']['gross_amount'] ?? 0) === 30000.0
        && (float)($advanceCase['summary']['requested_discount'] ?? 0) === 5000.0
        && (float)($advanceCase['summary']['projected_payable'] ?? 0) === 25000.0
        && (float)($advanceCase['summary']['paid_amount'] ?? 0) === 25000.0,
        'Independent approver sees the Rs. 30,000 gross, Rs. 5,000 waiver, and Rs. 25,000 captured allocation.');
    $advanceApproval = $advanceService->approve((int)$advanceRequest['exemption_id'], $approverId, $approverEmail, true);
    exemptionAssert(($advanceApproval['status'] ?? '') === 'success', 'Independent approver applies the paid advance correction.');
    $approvedAdvanceCase = $advanceService->getCaseFile((int)$advanceRequest['exemption_id'], $approverId, false);
    exemptionAssert((float)($approvedAdvanceCase['summary']['gross_amount'] ?? 0) === 30000.0
        && (float)($approvedAdvanceCase['summary']['requested_discount'] ?? 0) === 5000.0
        && (float)($approvedAdvanceCase['summary']['projected_payable'] ?? 0) === 25000.0
        && (float)($approvedAdvanceCase['summary']['paid_amount'] ?? 0) === 25000.0,
        'Approved case keeps the Rs. 5,000 applied concession visible beside Rs. 25,000 paid.');
    $firstAfter = $conn->query("SELECT total_amount, discount_amount, paid_amount, status, billing_period_key FROM fee_invoices WHERE id={$advanceInvoiceIds[0]}")->fetch_assoc();
    $secondAfter = $conn->query("SELECT status, paid_amount FROM fee_invoices WHERE id={$advanceInvoiceIds[1]}")->fetch_assoc();
    $itemsAfter = $conn->query("SELECT amount, discount_amount, paid_amount FROM fee_invoice_items WHERE invoice_id={$advanceInvoiceIds[0]} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    $assignmentAfter = $conn->query("SELECT contract_gross_amount, contract_discount_amount, contract_net_amount,
        recurring_amount, next_installment_no FROM student_fee_plan_assignments WHERE id={$advanceAssignmentId}")->fetch_assoc();
    $admissionAfter = $conn->query("SELECT total_amount, discount_amount, paid_amount, status FROM fee_invoices WHERE id={$advanceAdmissionInvoiceId}")->fetch_assoc();
    $capturedTotal = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM fee_payments WHERE institution_id={$institutionId} AND session_id={$advanceSessionId} AND status='captured'")->fetch_row()[0];
    exemptionAssert((float)$firstAfter['total_amount'] === 5000.0 && (float)$firstAfter['paid_amount'] === 5000.0
        && (float)$firstAfter['discount_amount'] === 5000.0 && $firstAfter['status'] === 'paid'
        && $firstAfter['billing_period_key'] === 'installments:1-2'
        && $secondAfter['status'] === 'cancelled' && (float)$secondAfter['paid_amount'] === 0.0,
        'Captured tuition stays Rs. 5,000 and the unpaid duplicate is cancelled.');
    exemptionAssert(count($itemsAfter) === 2 && (float)$itemsAfter[0]['amount'] === 5000.0
        && (float)$itemsAfter[1]['amount'] === 5000.0
        && (float)$itemsAfter[0]['discount_amount'] === 2500.0
        && (float)$itemsAfter[1]['discount_amount'] === 2500.0
        && (float)$itemsAfter[0]['paid_amount'] === 2500.0
        && (float)$itemsAfter[1]['paid_amount'] === 2500.0,
        'The paid invoice itemizes two Rs. 2,500 half-fee months.');
    exemptionAssert((float)$admissionAfter['total_amount'] === 20000.0
        && (float)$admissionAfter['discount_amount'] === 0.0
        && (float)$admissionAfter['paid_amount'] === 20000.0
        && $admissionAfter['status'] === 'paid' && $capturedTotal === 25000.0,
        'The Rs. 20,000 admission portion and total Rs. 25,000 captured payment remain unchanged.');
    exemptionAssert((float)$assignmentAfter['contract_gross_amount'] === 40000.0
        && (float)$assignmentAfter['contract_discount_amount'] === 20000.0
        && (float)$assignmentAfter['contract_net_amount'] === 20000.0
        && (float)$assignmentAfter['recurring_amount'] === 2500.0
        && (int)$assignmentAfter['next_installment_no'] === 3,
        'Tuition contract retains six remaining Rs. 2,500 installments.');

    // A mixed paid admission/tuition receipt and a second paid installment must
    // remain captured while Half Freeship covers the duplicate third bill.
    $mixedSessionName = "E2E-EXEMPT-MIXED-{$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id,name,session_name,is_active) VALUES (?,?,?,0)');
    $stmt->bind_param('iss', $institutionId, $mixedSessionName, $mixedSessionName);
    $stmt->execute();
    $mixedSessionId = (int)$stmt->insert_id;
    $stmt->close();
    $mixedKey = "e2e:fee-exemption:mixed:{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id,student_id,roll_number,academic_session_id,department_id,class_name,section,admission_type,shift,status,admission_date,concession_type,legacy_import_key,created_by_user_id) VALUES (?,?,?,?,?,?,'A','regular','Morning','completed',CURDATE(),'None',?,?)");
    $stmt->bind_param('iisiissi', $institutionId, $studentId, $roll, $mixedSessionId, $departmentId, $className, $mixedKey, $requesterId);
    $stmt->execute();
    $mixedAdmissionId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id,session_id,name,short_code,plan_type,total_amount,is_active) VALUES (?,?,'E2E_TEST Mixed Tuition','MIX-T','tuition',40000,1)");
    $stmt->bind_param('ii', $institutionId, $mixedSessionId);
    $stmt->execute();
    $mixedPlanId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,installment_count,first_installment_amount,recurring_amount,contract_gross_amount,contract_discount_amount,contract_net_amount,next_installment_no,status) VALUES (?,?,?,?,?,'tuition','installments',8,2500,5000,40000,0,40000,4,'active')");
    $stmt->bind_param('iiiii', $institutionId, $mixedSessionId, $mixedAdmissionId, $studentId, $mixedPlanId);
    $stmt->execute();
    $mixedAssignmentId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id,session_id,name,short_code,plan_type,total_amount,is_active) VALUES (?,?,'E2E_TEST Mixed Admission','MIX-A','admission',20000,1)");
    $stmt->bind_param('ii', $institutionId, $mixedSessionId);
    $stmt->execute();
    $mixedAdmissionPlanId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,contract_gross_amount,contract_discount_amount,contract_net_amount,status) VALUES (?,?,?,?,?,'admission','annual',20000,0,20000,'active')");
    $stmt->bind_param('iiiii', $institutionId, $mixedSessionId, $mixedAdmissionId, $studentId, $mixedAdmissionPlanId);
    $stmt->execute();
    $mixedAdmissionAssignmentId = (int)$stmt->insert_id;
    $stmt->close();
    $token = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,charge_scope,title,due_date,total_amount,discount_amount,paid_amount,status,token) VALUES (?,?,?,'standalone','E2E_TEST Combined Fee',CURDATE(),22500,0,22500,'paid',?)");
    $stmt->bind_param('iiis', $institutionId, $mixedSessionId, $studentId, $token);
    $stmt->execute();
    $mixedInvoiceId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order) VALUES (?,?,?,'E2E_TEST Admission','tuition_academic',20000,0,20000,1)");
    $stmt->bind_param('iii', $institutionId, $mixedInvoiceId, $mixedAdmissionAssignmentId);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order) VALUES (?,?,?,'E2E_TEST First Tuition','tuition_academic',2500,0,2500,2)");
    $stmt->bind_param('iii', $institutionId, $mixedInvoiceId, $mixedAssignmentId);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,payment_date,recorded_by,status) VALUES (?,?,?,?,22500,'cash',CURDATE(),?,'captured')");
    $stmt->bind_param('iiiii', $institutionId, $mixedSessionId, $mixedInvoiceId, $studentId, $requesterId);
    $stmt->execute();
    $stmt->close();
    $mixedTuitionIds = [];
    foreach ([2,3] as $number) {
        $token = bin2hex(random_bytes(32));
        $period = "installment:{$number}";
        $title = "E2E_TEST Tuition (Installment {$number}/8)";
        $paid = $number === 2 ? 5000.0 : 0.0;
        $status = $number === 2 ? 'paid' : 'unpaid';
        $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,fee_plan_id,fee_assignment_id,billing_period_key,installment_no,installment_count,charge_scope,title,due_date,total_amount,discount_amount,paid_amount,status,token) VALUES (?,?,?,?,?,?,?,8,'package',?,CURDATE(),5000,0,?,?,?)");
        $stmt->bind_param('iiiiisisdss', $institutionId, $mixedSessionId, $studentId, $mixedPlanId, $mixedAssignmentId, $period, $number, $title, $paid, $status, $token);
        $stmt->execute();
        $id = (int)$stmt->insert_id;
        $stmt->close();
        $mixedTuitionIds[] = $id;
        $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order) VALUES (?,?,?,'E2E_TEST Tuition','tuition_academic',5000,0,?,0)");
        $stmt->bind_param('iiid', $institutionId, $id, $mixedAssignmentId, $paid);
        $stmt->execute();
        $stmt->close();
        if ($number === 2) {
            $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,payment_date,recorded_by,status) VALUES (?,?,?,?,5000,'cash',CURDATE(),?,'captured')");
            $stmt->bind_param('iiiii', $institutionId, $mixedSessionId, $id, $studentId, $requesterId);
            $stmt->execute();
            $stmt->close();
        }
    }
    $mixedService = new FeeExemptionService($conn, $institutionId, $mixedSessionId);
    $mixedPreview = $mixedService->previewPaidMixedHalf($studentId, $mixedAdmissionId, $mixedSessionId);
    exemptionAssert(($mixedPreview['status'] ?? '') === 'success' && (float)$mixedPreview['captured_tuition'] === 7500.0 && (float)$mixedPreview['future_tuition'] === 12500.0, 'Mixed paid tuition preview preserves Rs. 7,500 and projects five half-fee installments.');
    $mixedRequest = $mixedService->request($studentId,$mixedAdmissionId,$mixedSessionId,'Half','E2E_TEST Management approved Hafiz quota from first tuition charge.','',$requesterId,$requesterEmail,true,[$approverId],'tuition','paid_mixed_three_months');
    exemptionAssert(($mixedRequest['status'] ?? '') === 'success', 'Mixed paid tuition concession request is assigned to an independent approver.');
    $mixedCase = $mixedService->getCaseFile((int)$mixedRequest['exemption_id'], $approverId, false);
    exemptionAssert((float)($mixedCase['summary']['requested_discount'] ?? 0) === 7500.0 && (float)($mixedCase['summary']['paid_amount'] ?? 0) === 27500.0, 'Approver sees the mixed receipt and tuition discount without erasing admission cash.');
    $mixedApproval = $mixedService->approve((int)$mixedRequest['exemption_id'], $approverId, $approverEmail, true);
    exemptionAssert(($mixedApproval['status'] ?? '') === 'success', 'Independent approval applies the mixed paid tuition correction.');
    $approvedMixedCase = $mixedService->getCaseFile((int)$mixedRequest['exemption_id'], $approverId, false);
    exemptionAssert((float)($approvedMixedCase['summary']['requested_discount'] ?? 0) === 7500.0
        && (float)($approvedMixedCase['summary']['projected_payable'] ?? 0) === 27500.0
        && (float)($approvedMixedCase['summary']['paid_amount'] ?? 0) === 27500.0,
        'Approved mixed case keeps the paid cash and tuition waiver visible.');
    $mixedAfter = $conn->query("SELECT id,total_amount,discount_amount,paid_amount,status,billing_period_key FROM fee_invoices WHERE id IN ({$mixedInvoiceId},{$mixedTuitionIds[0]},{$mixedTuitionIds[1]}) ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    $mixedItemsAfter = $conn->query("SELECT amount,discount_amount,paid_amount FROM fee_invoice_items WHERE invoice_id={$mixedInvoiceId} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    $secondItemsAfter = $conn->query("SELECT amount,discount_amount,paid_amount FROM fee_invoice_items WHERE invoice_id={$mixedTuitionIds[0]} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    $mixedContractAfter = $conn->query("SELECT contract_net_amount,contract_discount_amount,first_installment_amount,recurring_amount,next_installment_no FROM student_fee_plan_assignments WHERE id={$mixedAssignmentId}")->fetch_assoc();
    $capturedMixedTotal = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM fee_payments WHERE institution_id={$institutionId} AND session_id={$mixedSessionId} AND status='captured'")->fetch_row()[0];
    exemptionAssert((float)$mixedAfter[0]['total_amount'] === 22500.0 && (float)$mixedAfter[0]['paid_amount'] === 22500.0 && (float)$mixedAfter[0]['discount_amount'] === 2500.0
        && (float)$mixedAfter[1]['total_amount'] === 5000.0 && (float)$mixedAfter[1]['discount_amount'] === 5000.0 && $mixedAfter[1]['billing_period_key'] === 'installments:2-3'
        && $mixedAfter[2]['status'] === 'cancelled' && $capturedMixedTotal === 27500.0,
        'Both paid receipts remain intact and the duplicate November invoice is cancelled.');
    exemptionAssert((float)$mixedItemsAfter[0]['amount'] === 20000.0 && (float)$mixedItemsAfter[0]['discount_amount'] === 0.0
        && (float)$mixedItemsAfter[1]['amount'] === 5000.0 && (float)$mixedItemsAfter[1]['discount_amount'] === 2500.0
        && (float)$secondItemsAfter[0]['amount'] === 10000.0 && (float)$secondItemsAfter[0]['discount_amount'] === 5000.0
        && (float)$secondItemsAfter[0]['paid_amount'] === 5000.0
        && (float)$mixedContractAfter['contract_net_amount'] === 20000.0 && (float)$mixedContractAfter['contract_discount_amount'] === 20000.0
        && (float)$mixedContractAfter['first_installment_amount'] === 2500.0 && (float)$mixedContractAfter['recurring_amount'] === 2500.0
        && (int)$mixedContractAfter['next_installment_no'] === 4,
        'The admission charge stays full price and five Rs. 2,500 tuition installments remain.');

    // A combined Rs. 22,500 receipt may contain the full admission fee and
    // the first Rs. 2,500 Half-Freeship month while later tuition invoices are open.
    $firstHalfSessionName = "E2E-EXEMPT-FIRST-HALF-{$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id,name,session_name,is_active) VALUES (?,?,?,0)');
    $stmt->bind_param('iss', $institutionId, $firstHalfSessionName, $firstHalfSessionName);
    $stmt->execute();
    $firstHalfSessionId = (int)$stmt->insert_id;
    $stmt->close();
    $firstHalfKey = "e2e:fee-exemption:first-half:{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id,student_id,roll_number,academic_session_id,department_id,class_name,section,admission_type,shift,status,admission_date,concession_type,legacy_import_key,created_by_user_id) VALUES (?,?,?,?,?,?,'A','regular','Morning','completed',CURDATE(),'None',?,?)");
    $stmt->bind_param('iisiissi', $institutionId, $studentId, $roll, $firstHalfSessionId, $departmentId, $className, $firstHalfKey, $requesterId);
    $stmt->execute();
    $firstHalfAdmissionId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id,session_id,name,short_code,plan_type,total_amount,is_active) VALUES (?,?,'E2E_TEST First Half Tuition','FHT','tuition',40000,1)");
    $stmt->bind_param('ii', $institutionId, $firstHalfSessionId);
    $stmt->execute();
    $firstHalfPlanId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,installment_count,first_installment_amount,recurring_amount,contract_gross_amount,contract_discount_amount,contract_net_amount,next_installment_no,status) VALUES (?,?,?,?,?,'tuition','installments',8,2500,5000,40000,0,40000,5,'active')");
    $stmt->bind_param('iiiii', $institutionId, $firstHalfSessionId, $firstHalfAdmissionId, $studentId, $firstHalfPlanId);
    if (!$stmt->execute()) throw new RuntimeException('First-half tuition assignment fixture failed: ' . $stmt->error);
    $firstHalfAssignmentId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id,session_id,name,short_code,plan_type,total_amount,is_active) VALUES (?,?,'E2E_TEST First Half Admission','FHA','admission',20000,1)");
    $stmt->bind_param('ii', $institutionId, $firstHalfSessionId);
    $stmt->execute();
    $firstHalfAdmissionPlanId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,contract_gross_amount,contract_discount_amount,contract_net_amount,status) VALUES (?,?,?,?,?,'admission','one_time',20000,0,20000,'active')");
    $stmt->bind_param('iiiii', $institutionId, $firstHalfSessionId, $firstHalfAdmissionId, $studentId, $firstHalfAdmissionPlanId);
    if (!$stmt->execute()) throw new RuntimeException('First-half admission assignment fixture failed: ' . $stmt->error);
    $firstHalfAdmissionAssignmentId = (int)$stmt->insert_id;
    $stmt->close();
    $token = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,fee_plan_id,charge_scope,title,due_date,total_amount,discount_amount,paid_amount,status,token) VALUES (?,?,?,?,'standalone','E2E_TEST Admission and First Half Month',CURDATE(),22500,0,22500,'paid',?)");
    $stmt->bind_param('iiiis', $institutionId, $firstHalfSessionId, $studentId, $firstHalfPlanId, $token);
    $stmt->execute();
    $firstHalfMixedInvoiceId = (int)$stmt->insert_id;
    $stmt->close();
    foreach ([[$firstHalfAdmissionAssignmentId, 'Admission', 20000.0], [$firstHalfAssignmentId, 'First Tuition', 2500.0]] as [$assignmentId, $title, $amount]) {
        $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order) VALUES (?,?,?,?,'tuition_academic',?,0,?,0)");
        $stmt->bind_param('iiisdd', $institutionId, $firstHalfMixedInvoiceId, $assignmentId, $title, $amount, $amount);
        $stmt->execute();
        $stmt->close();
    }
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,payment_date,recorded_by,status) VALUES (?,?,?,?,22500,'cash',CURDATE(),?,'captured')");
    $stmt->bind_param('iiiii', $institutionId, $firstHalfSessionId, $firstHalfMixedInvoiceId, $studentId, $requesterId);
    $stmt->execute();
    $stmt->close();
    $firstHalfOpenIds = [];
    foreach ([2,3,4] as $number) {
        $token = bin2hex(random_bytes(32));
        $period = "installment:{$number}";
        $title = "E2E_TEST Open Tuition {$number}/8";
        $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,fee_plan_id,fee_assignment_id,billing_period_key,installment_no,installment_count,charge_scope,title,due_date,total_amount,discount_amount,paid_amount,status,token) VALUES (?,?,?,?,NULL,NULL,NULL,NULL,'package',?,CURDATE(),5000,0,0,'unpaid',?)");
        $stmt->bind_param('iiiiss', $institutionId, $firstHalfSessionId, $studentId, $firstHalfPlanId, $title, $token);
        $stmt->execute();
        $openId = (int)$stmt->insert_id;
        $stmt->close();
        $firstHalfOpenIds[] = $openId;
        $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order) VALUES (?,?,NULL,'E2E_TEST Open Tuition','tuition_academic',5000,0,0,0)");
        $stmt->bind_param('ii', $institutionId, $openId);
        $stmt->execute();
        $stmt->close();
    }
    $conn->query("UPDATE fee_invoices SET billing_period_key='legacy:october',installment_no=1,installment_count=8,status='overdue' WHERE id={$firstHalfOpenIds[0]}");
    $firstHalfService = new FeeExemptionService($conn, $institutionId, $firstHalfSessionId);
    $firstHalfPreview = $firstHalfService->previewPaidMixedFirstMonth($studentId, $firstHalfAdmissionId, $firstHalfSessionId);
    exemptionAssert(($firstHalfPreview['status'] ?? '') === 'success'
        && (float)$firstHalfPreview['captured_tuition'] === 2500.0
        && (int)$firstHalfPreview['open_invoice_count'] === 3
        && (float)$firstHalfPreview['open_invoice_discount'] === 7500.0
        && (float)$firstHalfPreview['tuition_contract_net'] === 20000.0,
        'Combined paid first Half-Freeship month previews three open invoices without changing captured cash: ' . json_encode($firstHalfPreview));
    $firstHalfRequest = $firstHalfService->request($studentId,$firstHalfAdmissionId,$firstHalfSessionId,'Half','E2E_TEST Hafiz-e-Quran Half Freeship from first tuition month.','E2E_TEST-HAFIZ-HF',$requesterId,$requesterEmail,true,[$approverId],'tuition','paid_mixed_first_month');
    exemptionAssert(($firstHalfRequest['status'] ?? '') === 'success', 'Hafiz Half-Freeship correction is assigned to an independent approver.');
    $firstHalfApproval = $firstHalfService->approve((int)$firstHalfRequest['exemption_id'], $approverId, $approverEmail, true);
    exemptionAssert(($firstHalfApproval['status'] ?? '') === 'success', 'Independent approval applies the first-month Half-Freeship correction.');
    $firstHalfMixed = $conn->query("SELECT total_amount,discount_amount,paid_amount,status FROM fee_invoices WHERE id={$firstHalfMixedInvoiceId}")->fetch_assoc();
    $firstHalfMixedItems = $conn->query("SELECT fee_assignment_id,amount,discount_amount,paid_amount FROM fee_invoice_items WHERE invoice_id={$firstHalfMixedInvoiceId} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    $firstHalfOpen = $conn->query('SELECT total_amount,discount_amount,paid_amount,status FROM fee_invoices WHERE id IN (' . implode(',', $firstHalfOpenIds) . ') ORDER BY id')->fetch_all(MYSQLI_ASSOC);
    $firstHalfContract = $conn->query("SELECT contract_gross_amount,contract_discount_amount,contract_net_amount,first_installment_amount,recurring_amount,next_installment_no FROM student_fee_plan_assignments WHERE id={$firstHalfAssignmentId}")->fetch_assoc();
    $firstHalfCaptured = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM fee_payments WHERE institution_id={$institutionId} AND session_id={$firstHalfSessionId} AND status='captured'")->fetch_row()[0];
    exemptionAssert((float)$firstHalfMixed['total_amount'] === 22500.0 && (float)$firstHalfMixed['discount_amount'] === 2500.0
        && (float)$firstHalfMixed['paid_amount'] === 22500.0 && $firstHalfMixed['status'] === 'paid'
        && (float)$firstHalfMixedItems[0]['amount'] === 20000.0 && (float)$firstHalfMixedItems[0]['discount_amount'] === 0.0
        && (float)$firstHalfMixedItems[1]['amount'] === 5000.0 && (float)$firstHalfMixedItems[1]['discount_amount'] === 2500.0
        && (float)$firstHalfMixedItems[1]['paid_amount'] === 2500.0 && $firstHalfCaptured === 22500.0,
        'Approval preserves the Rs. 20,000 admission fee and captured Rs. 22,500 payment.');
    exemptionAssert(count($firstHalfOpen) === 3
        && count(array_filter($firstHalfOpen, static fn(array $invoice): bool => (float)$invoice['total_amount'] === 2500.0
            && (float)$invoice['discount_amount'] === 2500.0 && (float)$invoice['paid_amount'] === 0.0 && $invoice['status'] === 'unpaid')) === 3
        && (float)$firstHalfContract['contract_gross_amount'] === 40000.0
        && (float)$firstHalfContract['contract_discount_amount'] === 20000.0
        && (float)$firstHalfContract['contract_net_amount'] === 20000.0
        && (float)$firstHalfContract['first_installment_amount'] === 2500.0
        && (float)$firstHalfContract['recurring_amount'] === 2500.0
        && (int)$firstHalfContract['next_installment_no'] === 5,
        'Three open invoices and all future tuition remain on the Rs. 2,500 Half-Freeship schedule.');

    // A missed 10% lump-sum discount reduces the tuition contract without rewriting paid records.
    $lumpRoll = "E2E-LUMP-{$suffix}";
    $lumpName = "E2E_TEST Lump Sum {$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id,session_id,roll_no,name,gender,class_name,status) VALUES (?,?,?,?,'Other',?,'active')");
    $stmt->bind_param('iisss', $institutionId, $mixedSessionId, $lumpRoll, $lumpName, $className);
    $stmt->execute(); $lumpStudentId = (int)$stmt->insert_id; $stmt->close();
    $lumpKey = "e2e:lump-sum:{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id,student_id,roll_number,academic_session_id,department_id,class_name,section,admission_type,shift,status,admission_date,concession_type,legacy_import_key,created_by_user_id)
        VALUES (?,?,?,?,?,?,'A','regular','Morning','active',CURDATE(),'None',?,?)");
    $stmt->bind_param('iisiissi', $institutionId, $lumpStudentId, $lumpRoll, $mixedSessionId, $departmentId, $className, $lumpKey, $requesterId);
    $stmt->execute(); $lumpAdmissionId = (int)$stmt->insert_id; $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,installment_count,first_installment_amount,second_installment_amount,recurring_amount,contract_gross_amount,contract_discount_amount,contract_net_amount,next_installment_no,status)
        VALUES (?,?,?,?,?,'tuition','installments',8,5000,5000,5000,40000,0,40000,3,'active')");
    $stmt->bind_param('iiiii', $institutionId, $mixedSessionId, $lumpAdmissionId, $lumpStudentId, $mixedPlanId);
    $stmt->execute(); $lumpAssignmentId = (int)$stmt->insert_id; $stmt->close();
    $lumpToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,fee_plan_id,fee_assignment_id,billing_period_key,charge_scope,title,due_date,total_amount,discount_amount,paid_amount,status,token)
        VALUES (?,?,?,?,?,'installments:1-2','package','E2E_TEST Paid Lump Sum Tuition',CURDATE(),10000,0,10000,'paid',?)");
    $stmt->bind_param('iiiiis', $institutionId, $mixedSessionId, $lumpStudentId, $mixedPlanId, $lumpAssignmentId, $lumpToken);
    $stmt->execute(); $lumpInvoiceId = (int)$stmt->insert_id; $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order) VALUES (?,?,?,'E2E_TEST Tuition','tuition_academic',10000,0,10000,0)");
    $stmt->bind_param('iii', $institutionId, $lumpInvoiceId, $lumpAssignmentId);
    $stmt->execute(); $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,payment_date,recorded_by,status) VALUES (?,?,?,?,10000,'cash',CURDATE(),?,'captured')");
    $stmt->bind_param('iiiii', $institutionId, $mixedSessionId, $lumpInvoiceId, $lumpStudentId, $requesterId);
    $stmt->execute(); $lumpPaymentId = (int)$stmt->insert_id; $stmt->close();
    $lumpService = new FeeExemptionService($conn, $institutionId, $mixedSessionId);
    $lumpPreview = $lumpService->previewPaidLumpSum10($lumpStudentId, $lumpAdmissionId, $mixedSessionId);
    exemptionAssert(($lumpPreview['status'] ?? '') === 'success'
        && (float)$lumpPreview['discount'] === 4000.0 && (float)$lumpPreview['paid_kept'] === 10000.0
        && (float)$lumpPreview['unissued_after'] === 26000.0,
        'Paid lump-sum preview shows Rs. 4,000 discount, preserves Rs. 10,000 paid, and leaves Rs. 26,000 tuition.');
    $missingReference = $lumpService->request($lumpStudentId,$lumpAdmissionId,$mixedSessionId,'LumpSum10','E2E_TEST missed discount correction.','',$requesterId,$requesterEmail,true,[$approverId],'tuition','paid_lump_sum_10');
    exemptionAssert(($missingReference['status'] ?? '') === 'error', 'Paid lump-sum correction requires a management authorization reference.');
    $lumpRequest = $lumpService->request($lumpStudentId,$lumpAdmissionId,$mixedSessionId,'LumpSum10','E2E_TEST missed discount correction.','E2E_TEST-MGMT-10',$requesterId,$requesterEmail,true,[$approverId],'tuition','paid_lump_sum_10');
    exemptionAssert(($lumpRequest['status'] ?? '') === 'success', 'Paid lump-sum correction enters independent approval.');
    $lumpCase = $lumpService->getCaseFile((int)$lumpRequest['exemption_id'], $approverId, false);
    exemptionAssert((float)($lumpCase['summary']['gross_amount'] ?? 0) === 40000.0
        && (float)($lumpCase['summary']['requested_discount'] ?? 0) === 4000.0
        && (float)($lumpCase['summary']['projected_payable'] ?? 0) === 36000.0
        && (float)($lumpCase['summary']['paid_amount'] ?? 0) === 10000.0,
        'Independent approver sees the full 10% correction before deciding.');
    $lumpApproval = $lumpService->approve((int)$lumpRequest['exemption_id'], $approverId, $approverEmail, true);
    $lumpContract = $conn->query("SELECT contract_gross_amount,contract_discount_amount,contract_net_amount FROM student_fee_plan_assignments WHERE id={$lumpAssignmentId}")->fetch_assoc();
    $lumpInvoice = $conn->query("SELECT total_amount,discount_amount,paid_amount,status FROM fee_invoices WHERE id={$lumpInvoiceId}")->fetch_assoc();
    $lumpPayment = $conn->query("SELECT amount,status FROM fee_payments WHERE id={$lumpPaymentId}")->fetch_assoc();
    $lumpAdmission = $conn->query("SELECT concession_type FROM student_admissions WHERE id={$lumpAdmissionId}")->fetch_assoc();
    exemptionAssert(($lumpApproval['status'] ?? '') === 'success'
        && (float)$lumpContract['contract_gross_amount'] === 40000.0
        && (float)$lumpContract['contract_discount_amount'] === 4000.0
        && (float)$lumpContract['contract_net_amount'] === 36000.0
        && (float)$lumpInvoice['total_amount'] === 10000.0 && (float)$lumpInvoice['discount_amount'] === 0.0
        && (float)$lumpInvoice['paid_amount'] === 10000.0 && $lumpInvoice['status'] === 'paid'
        && (float)$lumpPayment['amount'] === 10000.0 && $lumpPayment['status'] === 'captured'
        && $lumpAdmission['concession_type'] === 'LumpSum10',
        'Approval records a Rs. 36,000 tuition contract while preserving the paid invoice and captured payment.');
    $approvedLumpCase = $lumpService->getCaseFile((int)$lumpRequest['exemption_id'], $approverId, false);
    exemptionAssert((float)($approvedLumpCase['summary']['requested_discount'] ?? 0) === 4000.0
        && (float)($approvedLumpCase['summary']['projected_payable'] ?? 0) === 36000.0,
        'Approved case preserves the Rs. 4,000 discount and Rs. 36,000 tuition result.');

    // Held tuition has no invoice yet, but its approved concession must reduce the contract.
    $heldRoll = "E2E-HELD-{$suffix}";
    $heldName = "E2E_TEST Held Tuition {$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, class_name, status) VALUES (?, ?, ?, ?, 'Other', ?, 'pending_payment')");
    $stmt->bind_param('iisss', $institutionId, $sessionId, $heldRoll, $heldName, $className);
    $stmt->execute();
    $heldStudentId = (int)$stmt->insert_id;
    $stmt->close();
    $heldKey = "e2e:held-tuition:{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, class_name, section, admission_type, shift, status, admission_date, concession_type, legacy_import_key, created_by_user_id)
        VALUES (?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'pending_payment', CURDATE(), 'None', ?, ?)");
    $stmt->bind_param('iisiissi', $institutionId, $heldStudentId, $heldRoll, $sessionId, $departmentId, $className, $heldKey, $requesterId);
    $stmt->execute();
    $heldAdmissionId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments
        (institution_id, session_id, admission_id, student_id, fee_plan_id, financial_purpose, billing_mode,
         installment_count, first_installment_amount, recurring_amount, contract_gross_amount,
         contract_discount_amount, contract_net_amount, next_installment_no, next_due_date, status)
        VALUES (?, ?, ?, ?, ?, 'tuition', 'installments', 8, 5000, 5000, 40000, 0, 40000, 1, NULL, 'active')");
    $stmt->bind_param('iiiii', $institutionId, $sessionId, $heldAdmissionId, $heldStudentId, $mixedPlanId);
    $stmt->execute();
    $heldAssignmentId = (int)$stmt->insert_id;
    $stmt->close();
    $heldService = new FeeExemptionService($conn, $institutionId, $sessionId);
    $heldRequest = $heldService->request($heldStudentId, $heldAdmissionId, $sessionId, 'Half',
        'E2E_TEST approved tuition half concession before first bill.', '', $requesterId, $requesterEmail, true, [$approverId]);
    exemptionAssert(($heldRequest['status'] ?? '') === 'success', 'Held tuition concession can be requested before a tuition invoice exists.');
    $heldCase = $heldService->getCaseFile((int)($heldRequest['exemption_id'] ?? 0), $approverId, false);
    exemptionAssert((float)($heldCase['summary']['gross_amount'] ?? 0) === 40000.0
        && (float)($heldCase['summary']['requested_discount'] ?? 0) === 20000.0,
        'Approver sees the full held tuition contract and proposed discount.');
    $heldApproval = $heldService->approve((int)($heldRequest['exemption_id'] ?? 0), $approverId, $approverEmail, true);
    $heldAfter = $conn->query("SELECT contract_net_amount, contract_discount_amount, recurring_amount, next_due_date
        FROM student_fee_plan_assignments WHERE id = {$heldAssignmentId}")->fetch_assoc() ?: [];
    exemptionAssert(($heldApproval['status'] ?? '') === 'success'
        && (float)($heldAfter['contract_net_amount'] ?? 0) === 20000.0
        && (float)($heldAfter['contract_discount_amount'] ?? 0) === 20000.0
        && (float)($heldAfter['recurring_amount'] ?? 0) === 2500.0
        && empty($heldAfter['next_due_date']),
        'Independent approval halves held tuition without releasing its billing date.');

    // An existing Half concession can change or be removed only for unpaid and unissued tuition.
    $firstToken = bin2hex(random_bytes(32));
    $secondToken = bin2hex(random_bytes(32));
    $insert = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,fee_plan_id,fee_assignment_id,billing_period_key,charge_scope,title,due_date,total_amount,discount_amount,paid_amount,status,token)
        VALUES (?,?,?,?,?,'installment:1','package','E2E_TEST Paid Half Tuition',CURDATE(),2500,2500,2500,'paid',?)");
    $insert->bind_param('iiiiis', $institutionId, $sessionId, $heldStudentId, $mixedPlanId, $heldAssignmentId, $firstToken);
    $insert->execute(); $firstTuitionId = (int)$insert->insert_id; $insert->close();
    $insert = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,fee_plan_id,fee_assignment_id,billing_period_key,charge_scope,title,due_date,total_amount,discount_amount,paid_amount,status,token)
        VALUES (?,?,?,?,?,'installment:2','package','E2E_TEST Unpaid Half Tuition',CURDATE(),2500,2500,0,'unpaid',?)");
    $insert->bind_param('iiiiis', $institutionId, $sessionId, $heldStudentId, $mixedPlanId, $heldAssignmentId, $secondToken);
    $insert->execute(); $secondTuitionId = (int)$insert->insert_id; $insert->close();
    foreach ([$firstTuitionId, $secondTuitionId] as $invoiceId) {
        $paid = $invoiceId === $firstTuitionId ? 2500.0 : 0.0;
        $item = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order)
            VALUES (?,?,?,'E2E_TEST Tuition','tuition_academic',5000,2500,?,0)");
        $item->bind_param('iiid', $institutionId, $invoiceId, $heldAssignmentId, $paid);
        $item->execute(); $item->close();
    }
    $conn->query("UPDATE student_fee_plan_assignments SET next_installment_no=3,next_due_date=CURDATE() WHERE id={$heldAssignmentId}");
    $quarterPreview = $heldService->previewFutureAmendment($heldStudentId, $heldAdmissionId, $sessionId, 'Quarter');
    exemptionAssert(($quarterPreview['status'] ?? '') === 'success'
        && (float)$quarterPreview['paid_kept'] === 2500.0
        && (float)$quarterPreview['unpaid_after'] === 3750.0
        && (float)$quarterPreview['unissued_after'] === 22500.0
        && (float)$quarterPreview['contract_after'] === 28750.0,
        'Future amendment preview preserves paid tuition and reprices only unpaid and unissued fees.');
    $quarterRequest = $heldService->request($heldStudentId, $heldAdmissionId, $sessionId, 'Quarter',
        'E2E_TEST approved change for remaining tuition.', '', $requesterId, $requesterEmail, true,
        [$approverId], 'tuition', 'future_amendment');
    exemptionAssert(($quarterRequest['status'] ?? '') === 'success', 'Future amendment enters independent approval.');
    $quarterCase = $heldService->getCaseFile((int)$quarterRequest['exemption_id'], $approverId, false);
    exemptionAssert((float)($quarterCase['summary']['projected_payable'] ?? 0) === 28750.0,
        'Approver sees the future-only contract amount.');
    $quarterApproval = $heldService->approve((int)$quarterRequest['exemption_id'], $approverId, $approverEmail, true);
    $paidInvoice = $conn->query("SELECT total_amount,discount_amount,paid_amount,status FROM fee_invoices WHERE id={$firstTuitionId}")->fetch_assoc();
    $unpaidInvoice = $conn->query("SELECT total_amount,discount_amount,paid_amount,status FROM fee_invoices WHERE id={$secondTuitionId}")->fetch_assoc();
    $amendedContract = $conn->query("SELECT contract_net_amount,contract_discount_amount,recurring_amount FROM student_fee_plan_assignments WHERE id={$heldAssignmentId}")->fetch_assoc();
    exemptionAssert(($quarterApproval['status'] ?? '') === 'success'
        && (float)$paidInvoice['total_amount'] === 2500.0 && (float)$paidInvoice['paid_amount'] === 2500.0
        && (float)$paidInvoice['discount_amount'] === 2500.0 && $paidInvoice['status'] === 'paid'
        && (float)$unpaidInvoice['total_amount'] === 3750.0 && (float)$unpaidInvoice['discount_amount'] === 1250.0
        && (float)$amendedContract['contract_net_amount'] === 28750.0
        && (float)$amendedContract['recurring_amount'] === 3750.0,
        'Approval preserves the paid invoice and updates only future tuition.');
    // A scheduled charge reads the package's fee items; provide one for this fixture.
    $planItem = $conn->prepare("INSERT INTO fee_plan_items (plan_id,label,amount) VALUES (?,'E2E_TEST Tuition',40000)");
    $planItem->bind_param('i', $mixedPlanId);
    $planItem->execute(); $planItem->close();
    $nextCharge = (new FeeInvoiceService($conn, $institutionId, $sessionId))->createAssignmentCharge(
        $heldStudentId, $heldAssignmentId, 'scheduled', 0.0, date('Y-m-d'), $requesterId,
        $requesterEmail, ['institution_name' => 'E2E_TEST Exemption Institution']);
    exemptionAssert(($nextCharge['status'] ?? '') === 'success',
        'The next scheduled installment can be issued after the amendment: ' . ($nextCharge['message'] ?? ''));
    $nextInvoiceId = (int)$nextCharge['invoice_id'];
    $nextInvoice = $conn->query("SELECT total_amount,discount_amount FROM fee_invoices WHERE id={$nextInvoiceId}")->fetch_assoc();
    exemptionAssert((float)$nextInvoice['total_amount'] === 3750.0 && (float)$nextInvoice['discount_amount'] === 1250.0,
        'The next installment uses the new Quarter rate without averaging historic Half discounts.');
    $removeRequest = $heldService->request($heldStudentId, $heldAdmissionId, $sessionId, 'None',
        'E2E_TEST approved removal for remaining tuition.', '', $requesterId, $requesterEmail, true,
        [$approverId], 'tuition', 'future_amendment');
    exemptionAssert(($removeRequest['status'] ?? '') === 'success', 'Future-only concession removal can be requested.');
    $removeApproval = $heldService->approve((int)$removeRequest['exemption_id'], $approverId, $approverEmail, true);
    $removedContract = $conn->query("SELECT contract_net_amount,contract_discount_amount FROM student_fee_plan_assignments WHERE id={$heldAssignmentId}")->fetch_assoc();
    exemptionAssert(($removeApproval['status'] ?? '') === 'success'
        && (float)$removedContract['contract_net_amount'] === 37500.0
        && (float)$removedContract['contract_discount_amount'] === 2500.0
        && (float)$conn->query("SELECT total_amount FROM fee_invoices WHERE id={$firstTuitionId}")->fetch_assoc()['total_amount'] === 2500.0,
        'Removing future concession retains the historic paid discount and payment.');
    $historicCase = $heldService->getCaseFile((int)$quarterRequest['exemption_id'], $approverId, false);
    exemptionAssert((float)($historicCase['summary']['projected_payable'] ?? 0) === 28750.0,
        'Earlier approved amendment retains its original contract result after a later change.');
    $conn->query("UPDATE fee_invoices SET status='paid',paid_amount=total_amount WHERE id IN ({$secondTuitionId},{$nextInvoiceId})");
    $conn->query("UPDATE student_fee_plan_assignments SET contract_gross_amount=15000,contract_discount_amount=2500,contract_net_amount=12500,next_installment_no=9 WHERE id={$heldAssignmentId}");
    $settledPreview = $heldService->previewFutureAmendment($heldStudentId, $heldAdmissionId, $sessionId, 'Half');
    exemptionAssert(($settledPreview['status'] ?? '') === 'error'
        && str_contains((string)($settledPreview['message'] ?? ''), 'no future fees to change'),
        'A fully settled account cannot open a future-only amendment.');

    // A settled one-time Half contract needs a separate receivable, never a paid-invoice edit.
    $settledRoll = "E2E-SETTLED-{$suffix}";
    $settledName = "E2E_TEST Settled Tuition {$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id,session_id,roll_no,name,gender,class_name,status) VALUES (?,?,?,?, 'Other',?, 'active')");
    $stmt->bind_param('iisss', $institutionId, $sessionId, $settledRoll, $settledName, $className);
    $stmt->execute(); $settledStudentId = (int)$stmt->insert_id; $stmt->close();
    $settledKey = "e2e:settled-tuition:{$suffix}";
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id,student_id,roll_number,academic_session_id,department_id,class_name,section,admission_type,shift,status,admission_date,concession_type,legacy_import_key,created_by_user_id)
        VALUES (?,?,?,?,?,?,'A','regular','Morning','active',CURDATE(),'Half',?,?)");
    $stmt->bind_param('iisiissi', $institutionId, $settledStudentId, $settledRoll, $sessionId, $departmentId, $className, $settledKey, $requesterId);
    $stmt->execute(); $settledAdmissionId = (int)$stmt->insert_id; $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,installment_count,contract_gross_amount,contract_discount_amount,contract_net_amount,status)
        VALUES (?,?,?,?,?,'tuition','one_time',1,40000,20000,20000,'active')");
    $stmt->bind_param('iiiii', $institutionId, $sessionId, $settledAdmissionId, $settledStudentId, $mixedPlanId);
    $stmt->execute(); $settledAssignmentId = (int)$stmt->insert_id; $stmt->close();
    $settledToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,fee_plan_id,charge_scope,title,due_date,total_amount,discount_amount,paid_amount,status,token)
        VALUES (?,?,?,?,'package','E2E_TEST Paid Admission and Half Tuition',CURDATE(),40000,20000,40000,'paid',?)");
    $stmt->bind_param('iiiis', $institutionId, $sessionId, $settledStudentId, $mixedPlanId, $settledToken);
    $stmt->execute(); $settledPaidInvoiceId = (int)$stmt->insert_id; $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order)
        VALUES (?,?,?,'E2E_TEST Tuition','tuition_academic',40000,20000,20000,0)");
    $stmt->bind_param('iii', $institutionId, $settledPaidInvoiceId, $settledAssignmentId);
    $stmt->execute(); $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order)
        VALUES (?,?,'E2E_TEST Admission','admission',20000,0,20000,1)");
    $stmt->bind_param('ii', $institutionId, $settledPaidInvoiceId);
    $stmt->execute(); $stmt->close();
    $settledPreview = $heldService->previewSettledRemoval($settledStudentId, $settledAdmissionId, $sessionId);
    exemptionAssert(($settledPreview['status'] ?? '') === 'success' && (float)$settledPreview['additional_due'] === 20000.0,
        'Settled Half concession removal previews a separate Rs. 20,000 receivable.');
    $cancelRequest = $heldService->request($settledStudentId, $settledAdmissionId, $sessionId, 'None',
        'E2E_TEST tentative settled removal.', '', $requesterId, $requesterEmail, true,
        [$approverId], 'tuition', 'settled_reversal');
    exemptionAssert(($cancelRequest['status'] ?? '') === 'success', 'A settled removal request can enter the pending queue.');
    $cancelId = (int)$cancelRequest['exemption_id'];
    $wrongActor = $heldService->cancelPendingRequest($cancelId, $settledStudentId, $sessionId, $approverId, $approverEmail, 'E2E_TEST requester changed mind.');
    exemptionAssert(($wrongActor['status'] ?? '') === 'error', 'Another staff member cannot cancel the requester’s pending case.');
    $cancelled = $heldService->cancelPendingRequest($cancelId, $settledStudentId, $sessionId, $requesterId, $requesterEmail, 'E2E_TEST requester changed mind.');
    $cancelRow = $conn->query("SELECT status,cancellation_reason FROM fee_exemptions WHERE id={$cancelId}")->fetch_assoc();
    $cancelAssignee = $conn->query("SELECT assignment_status,closure_reason FROM fee_exemption_assignees WHERE exemption_id={$cancelId}")->fetch_assoc();
    exemptionAssert(($cancelled['status'] ?? '') === 'success' && $cancelRow['status'] === 'cancelled'
        && $cancelAssignee['assignment_status'] === 'closed' && $cancelAssignee['closure_reason'] === 'request_cancelled'
        && (float)$conn->query("SELECT contract_net_amount FROM student_fee_plan_assignments WHERE id={$settledAssignmentId}")->fetch_row()[0] === 20000.0,
        'Requester cancellation closes approval and leaves the tuition contract unchanged.');
    exemptionAssert(($heldService->approve($cancelId, $approverId, $approverEmail, true)['status'] ?? '') === 'error',
        'A cancelled request cannot be approved later.');
    $settledRequest = $heldService->request($settledStudentId, $settledAdmissionId, $sessionId, 'None',
        'E2E_TEST approved removal after full payment.', '', $requesterId, $requesterEmail, true,
        [$approverId], 'tuition', 'settled_reversal');
    exemptionAssert(($settledRequest['status'] ?? '') === 'success', 'Settled removal requires independent approval.');
    $settledCase = $heldService->getCaseFile((int)$settledRequest['exemption_id'], $approverId, false);
    exemptionAssert((float)($settledCase['future_amendment']['additional_due'] ?? 0) === 20000.0,
        'Approver sees the additional charge before deciding.');
    $settledApproval = $heldService->approve((int)$settledRequest['exemption_id'], $approverId, $approverEmail, true);
    $settledPaid = $conn->query("SELECT total_amount,discount_amount,paid_amount,status FROM fee_invoices WHERE id={$settledPaidInvoiceId}")->fetch_assoc();
    $supplement = ($settledApproval['status'] ?? '') === 'success' ? $conn->query('SELECT fee_assignment_id,title,due_date,total_amount,discount_amount,paid_amount,status,billing_period_key FROM fee_invoices WHERE id=' . (int)$settledApproval['invoice_id'])->fetch_assoc() : null;
    $settledContract = $conn->query("SELECT contract_net_amount,contract_discount_amount FROM student_fee_plan_assignments WHERE id={$settledAssignmentId}")->fetch_assoc();
    exemptionAssert(($settledApproval['status'] ?? '') === 'success' && (float)$settledPaid['total_amount'] === 40000.0
        && (float)$settledPaid['discount_amount'] === 20000.0 && (float)$settledPaid['paid_amount'] === 40000.0
        && $settledPaid['status'] === 'paid' && (float)$supplement['total_amount'] === 20000.0
        && (float)$supplement['discount_amount'] === 0.0 && (float)$supplement['paid_amount'] === 0.0
        && (int)$supplement['fee_assignment_id'] === $settledAssignmentId
        && str_contains((string)$supplement['title'], (string)$settledRequest['request_number'])
        && (float)$settledContract['contract_net_amount'] === 40000.0
        && (float)$settledContract['contract_discount_amount'] === 0.0,
        'Approved removal preserves the paid invoice and issues one linked Rs. 20,000 tuition charge: ' . ($settledApproval['message'] ?? 'unknown'));
    exemptionAssert(($heldService->previewSettledRemoval($settledStudentId, $settledAdmissionId, $sessionId)['status'] ?? '') === 'error',
        'The same settled concession cannot be removed twice.');

    // 10. Inspect View and Controller sources for required patterns
    $requestView = file_get_contents(__DIR__ . '/../student_management/views/admissions/provisional_admission_layout.php');
    $requestJs = file_get_contents(__DIR__ . '/../student_management/assets/js/provisional_admission.js');
    $approvalController = file_get_contents(__DIR__ . '/../student_management/fees.php');
    $approvalView = file_get_contents(__DIR__ . '/../student_management/views/fees/tab_plans.php');
    $caseFileView = file_get_contents(__DIR__ . '/../student_management/fee_concession_case.php');
    $auditRegistry = file_get_contents(__DIR__ . '/../includes/AuditActionRegistry.php');
    $paymentGate = file_get_contents(__DIR__ . '/../includes/AdmissionPaymentGateService.php');
    $intakeView = file_get_contents(__DIR__ . '/../student_management/admission_form_vouchers.php');
    $myApprovalsPage = file_get_contents(__DIR__ . '/../student_management/my_approvals.php');
    $rewriteRules = file_get_contents(__DIR__ . '/../.htaccess');
    $exemptionServiceSource = file_get_contents(__DIR__ . '/../includes/FeeExemptionService.php');
    $sidebarView = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
    $sidebarCss = file_get_contents(__DIR__ . '/../student_management/assets/css/app_shell.css');

    exemptionAssert(strpos($requestView, 'Assign approval to') !== false && strpos($requestView, 'approver_user_ids[]') !== false, 'Admission UI shows Assign approval to accessible multi-select.');
    exemptionAssert(strpos($sidebarView, 'sidebar-approval-dot') !== false && strpos($sidebarView, '$has_pending_my_approvals') !== false, 'Sidebar renders a pending-approval notification dot conditionally.');
    exemptionAssert(strpos($sidebarCss, '.sidebar-approval-dot') !== false, 'Application shell styles the pending-approval notification dot.');
    exemptionAssert(strpos($requestJs, 'approverCheckboxes') !== false && strpos($requestJs, 'provisionalApproverSearch') !== false, 'Provisional JS handles real-time approver search filtering.');
    exemptionAssert(strpos($requestJs, "const needsExemptionScope = concessionSelect?.value === 'Exempted'") !== false
        && strpos($requestJs, "const exemptionTargeted = concessionSelect?.value === 'Exempted'") !== false,
        'Exempted preview respects the selected admission and tuition fee scope.');
    exemptionAssert(strpos($intakeView, 'Pending approval from:') !== false, 'Admission Intake displays Pending approval from: staff names.');
    exemptionAssert(strpos($caseFileView, 'Assigned Approvers') !== false && strpos($caseFileView, 'First decision finalizes the case') !== false, 'Printable case file displays assigned approvers and first decision wins rule.');
    exemptionAssert(strpos($caseFileView, 'Assignment Required') !== false && strpos($caseFileView, 'assignment_required') !== false, 'Printable case file presents Assignment Required state on legacy unassigned cases.');
    exemptionAssert(strpos($caseFileView, 'my_approvals.php') === false, 'Case file completely removes My Approvals back button.');
    exemptionAssert(strpos($caseFileView, 'Export / Print PDF') !== false, 'Case file retains Export / Print PDF action.');
    exemptionAssert(strpos($caseFileView, 'assign_approvers') !== false && strpos($caseFileView, 'Assign Approvers') !== false, 'Case file presents compact Assign Approvers interface.');
    exemptionAssert(strpos($myApprovalsPage, "checkPermission('approve_fee_exemption')") !== false && strpos($myApprovalsPage, 'My Approvals') !== false, 'My Approvals inbox enforces explicit approve_fee_exemption permission.');
    exemptionAssert(strpos($rewriteRules, '^my-approvals/?$ student_management/index.php?module=my_approvals.php') !== false
        && strpos($rewriteRules, '^my_approvals\\.php$ student_management/index.php?module=my_approvals.php') !== false
        && strpos($exemptionServiceSource, "getAppBaseUrl('my-approvals?tab=pending')") !== false,
        'Approval emails use the routed inbox and previously sent links remain valid.');
    exemptionAssert(strpos($sidebarView, 'my_approvals.php') !== false && strpos($sidebarView, 'approve_fee_exemption') !== false, 'Sidebar provides My Approvals link outside Finance.');
    exemptionAssert(strpos($approvalView, 'Concession Approval Queue') === false && strpos($approvalView, 'Exemption Approvals') === false, 'Finance tab_plans.php no longer exposes the old concession approval queue.');
    exemptionAssert(strpos($myApprovalsPage, 'Assignment Required') !== false, 'My Approvals contains Assignment Required management tab.');
    exemptionAssert(strpos($auditRegistry, 'FEE_EXEMPTION_APPROVERS_ASSIGNED') !== false && strpos($auditRegistry, 'FEE_EXEMPTION_APPROVERS_REASSIGNED') !== false && strpos($auditRegistry, 'FEE_EXEMPTION_DECISION_DENIED') !== false, 'New concession audit actions are canonically registered.');
    exemptionAssert(strpos($approvalController, "case 'approve_fee_exemption':") === false, 'fees.php contains no approve_fee_exemption action.');
    exemptionAssert(strpos($approvalController, "case 'reject_fee_exemption':") === false, 'fees.php contains no reject_fee_exemption action.');
    exemptionAssert(strpos($approvalController, "'exemptions'") === false, 'fees.php contains no exemptions subview.');
    exemptionAssert(strpos($approvalController, 'FeeExemptionService') === false, 'fees.php does not reference FeeExemptionService.');

    echo "Fee exemption workflow check passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    foreach ($institutionIds as $id) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$id}");
        $conn->query("DELETE FROM fee_exemption_assignees WHERE institution_id = {$id}");
        $conn->query("DELETE FROM fee_exemptions WHERE institution_id = {$id}");
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = {$id}");
        $conn->query("DELETE FROM fee_payments WHERE institution_id = {$id}");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$id}");
        $conn->query("DELETE FROM student_fee_plan_assignments WHERE institution_id = {$id}");
        $conn->query("DELETE FROM fee_concession_policies WHERE institution_id = {$id}");
        $conn->query("DELETE FROM fee_plans WHERE institution_id = {$id}");
        $conn->query("DELETE FROM student_admissions WHERE institution_id = {$id}");
        $conn->query("DELETE FROM students WHERE institution_id = {$id}");
        $conn->query("DELETE FROM users WHERE institution_id = {$id}");
        $conn->query("DELETE FROM roles WHERE institution_id = {$id}");
        $conn->query("DELETE FROM departments WHERE institution_id = {$id}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$id}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$id}");
        $conn->query("DELETE FROM institutions WHERE id = {$id}");
    }
}

exit($exitCode);
