<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';

function scopeAssert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtolower(bin2hex(random_bytes(4)));
$institutionId = 0;
$departmentId = 0;
$technologyIds = [];
$studentId = 0;
$duplicateIdentityStudentId = 0;

try {
    $institution = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $institutionName = 'DEV_TEST_UpdateScope_' . $suffix;
    $institutionEmail = 'dev_test_update_scope_' . $suffix . '@example.invalid';
    $institution->bind_param('ss', $institutionName, $institutionEmail);
    $institution->execute();
    $institutionId = (int)$conn->insert_id;
    $institution->close();

    $department = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $departmentName = 'DEV_TEST_Scope_Department_' . $suffix;
    $department->bind_param('is', $institutionId, $departmentName);
    $department->execute();
    $departmentId = (int)$conn->insert_id;
    $department->close();

    $technology = $conn->prepare('INSERT INTO technologies (dept_id, name, code) VALUES (?, ?, ?)');
    foreach (['HOME', 'OTHER'] as $index => $label) {
        $name = 'DEV_TEST_' . $label . '_' . $suffix;
        $code = 'D' . $index . strtoupper($suffix);
        $technology->bind_param('iss', $departmentId, $name, $code);
        $technology->execute();
        $technologyIds[] = (int)$conn->insert_id;
    }
    $technology->close();

    $student = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, technology_id, status) VALUES (?, ?, ?, ?, 'active')");
    $roll = 'DEV-SCOPE-' . strtoupper($suffix);
    $studentName = 'DEV TEST Scope Student';
    $student->bind_param('issi', $institutionId, $roll, $studentName, $technologyIds[0]);
    $student->execute();
    $studentId = (int)$conn->insert_id;
    $student->close();

    $duplicateIdentity = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, technology_id, cnic, status) VALUES (?, ?, ?, ?, '42101-1234567-1', 'active')");
    $duplicateRoll = 'DEV-SCOPE-DUP-' . strtoupper($suffix);
    $duplicateName = 'DEV TEST Duplicate Identity';
    $duplicateIdentity->bind_param('issi', $institutionId, $duplicateRoll, $duplicateName, $technologyIds[0]);
    $duplicateIdentity->execute();
    $duplicateIdentityStudentId = (int)$conn->insert_id;
    $duplicateIdentity->close();

    $service = new StudentService($conn, $institutionId);
    $optionalEmail = $service->checkPortalEmailAvailability('', $studentId);
    scopeAssert(
        ($optionalEmail['status'] ?? '') === 'success' && !empty($optionalEmail['available']),
        'Blank student email is not accepted as optional by the service.'
    );
    $allowedRead = $service->assertStudentAccess($studentId, [$technologyIds[0]], true);
    scopeAssert(($allowedRead['status'] ?? '') === 'success', 'Restricted staff cannot read a student inside their assigned program scope.');
    $deniedRead = $service->assertStudentAccess($studentId, [$technologyIds[1]], true);
    scopeAssert(
        ($deniedRead['status'] ?? '') === 'error'
        && ($deniedRead['message'] ?? '') === 'Student record not found or access denied.',
        'Restricted staff could resolve a student outside their assigned program scope.'
    );
    $missingReadScope = $service->assertStudentAccess($studentId, [], true);
    scopeAssert(($missingReadScope['status'] ?? '') === 'error', 'Restricted student reads did not fail closed without assigned programs.');
    $missingListScope = $service->getStudentsPaginated([
        'status' => 'all',
        'session' => 'all',
        'limit' => 24,
        'page' => 1,
    ], [], true);
    scopeAssert(
        (int)($missingListScope['total'] ?? -1) === 0 && empty($missingListScope['students']),
        'Restricted student listing did not fail closed without assigned programs.'
    );
    $deniedFeePlans = $service->getStudentFeePlanAssignments($studentId, [$technologyIds[1]], true);
    scopeAssert(($deniedFeePlans['status'] ?? '') === 'error', 'Direct fee-plan service call exposed an out-of-scope student.');

    $invalidCnic = $service->updateStudent([
        'student_id' => $studentId,
        'roll_no' => $roll,
        'name' => $studentName,
        'cnic' => '12345',
    ], [], null, false, $institutionEmail, false, false);
    scopeAssert(
        ($invalidCnic['status'] ?? '') === 'error'
        && isset($invalidCnic['errors']['cnic']),
        'Edit Student accepted a malformed CNIC/B-Form or failed to return a field error.'
    );
    $futureDob = $service->updateStudent([
        'student_id' => $studentId,
        'roll_no' => $roll,
        'name' => $studentName,
        'dob' => '2999-01-01',
    ], [], null, false, $institutionEmail, false, false);
    scopeAssert(
        ($futureDob['status'] ?? '') === 'error'
        && isset($futureDob['errors']['dob']),
        'Edit Student accepted a future date of birth or failed to return a field error.'
    );
    $invalidPhone = $service->updateStudent([
        'student_id' => $studentId,
        'roll_no' => $roll,
        'name' => $studentName,
        'phone' => '123',
    ], [], null, false, $institutionEmail, false, false);
    scopeAssert(
        ($invalidPhone['status'] ?? '') === 'error'
        && isset($invalidPhone['errors']['phone']),
        'Edit Student accepted a malformed phone number or failed to return a field error.'
    );
    $duplicateCnic = $service->updateStudent([
        'student_id' => $studentId,
        'roll_no' => $roll,
        'name' => $studentName,
        'cnic' => '4210112345671',
    ], [], null, false, $institutionEmail, false, false);
    scopeAssert(
        ($duplicateCnic['status'] ?? '') === 'error'
        && isset($duplicateCnic['errors']['cnic'])
        && str_contains(strtolower((string)$duplicateCnic['errors']['cnic']), 'another student'),
        'Edit Student accepted a duplicate canonical CNIC/B-Form.'
    );
    $basePost = [
        'student_id' => $studentId,
        'roll_no' => $roll,
        'name' => 'Unauthorized Program Mutation',
        'technology_id' => $technologyIds[1],
    ];

    $financialDenied = $service->updateStudent([
        'student_id' => $studentId,
        'roll_no' => $roll,
        'name' => 'Unauthorized Financial Mutation',
        'fee_plan_id' => 999999,
    ], [], null, false, $institutionEmail, true, false);
    scopeAssert(
        ($financialDenied['status'] ?? '') === 'error'
        && str_contains((string)($financialDenied['message'] ?? ''), 'configuration permission'),
        'Finance-view-only access could submit a student fee-contract mutation.'
    );

    $outsideCurrentScope = $service->updateStudent($basePost, [], [$technologyIds[1]], true, $institutionEmail, false);
    scopeAssert(
        ($outsideCurrentScope['status'] ?? '') === 'error'
        && str_contains((string)($outsideCurrentScope['message'] ?? ''), 'access denied'),
        'Restricted staff could update a student outside their current program scope.'
    );

    $outsideRequestedScope = $service->updateStudent($basePost, [], [$technologyIds[0]], true, $institutionEmail, false);
    scopeAssert(
        ($outsideRequestedScope['status'] ?? '') === 'error'
        && str_contains((string)($outsideRequestedScope['message'] ?? ''), 'outside your permitted scope'),
        'Restricted staff could move a student to a program outside their scope.'
    );

    $missingScope = $service->updateStudent($basePost, [], [], true, $institutionEmail, false);
    scopeAssert(
        ($missingScope['status'] ?? '') === 'error'
        && str_contains((string)($missingScope['message'] ?? ''), 'not assigned'),
        'Restricted student update did not fail closed without an assigned program.'
    );

    $check = $conn->prepare('SELECT name, technology_id FROM students WHERE institution_id = ? AND id = ?');
    $check->bind_param('ii', $institutionId, $studentId);
    $check->execute();
    $unchanged = $check->get_result()->fetch_assoc();
    $check->close();
    scopeAssert(($unchanged['name'] ?? '') === $studentName, 'Rejected update changed the student name.');
    scopeAssert((int)($unchanged['technology_id'] ?? 0) === $technologyIds[0], 'Rejected update changed the student program.');

    $controller = file_get_contents(__DIR__ . '/../student_management/students.php');
    scopeAssert(
        str_contains($controller, '$student_scope_restricted = $is_restricted_role')
        && str_contains($controller, '!($students_context === \'admission\' && $can_view_admission_students)'),
        'Controller does not derive admission-authorized student scope from the dedicated directory permission.'
    );
    scopeAssert(str_contains($controller, 'updateStudent($_POST, $_FILES, $user_tech_ids, $student_scope_restricted'), 'Controller does not pass the effective permitted program scope.');
    scopeAssert(str_contains($controller, '$can_edit_student_financial_contract)'), 'Controller does not pass the dedicated fee-plan configuration capability.');
    scopeAssert(substr_count($controller, 'assertStudentAccess($sid, $user_tech_ids, $student_scope_restricted)') >= 2, 'Student ledger and email AJAX endpoints do not enforce the shared student-program guard.');
    scopeAssert(str_contains($controller, '], $user_tech_ids, $student_scope_restricted);'), 'Student listing does not use the effective admission scope.');
    scopeAssert(str_contains($controller, 'saveBulkPerformanceConfigurable($eventId, $scores, $email, $user_tech_ids, $is_restricted_role)'), 'Academic performance writes no longer preserve base-role program restrictions.');
    scopeAssert(str_contains($controller, "hash_equals((string)\$_SESSION['csrf_token']"), 'Student AJAX fetch endpoints do not enforce CSRF.');
    $studentsJs = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
    scopeAssert(
        substr_count((string)$studentsJs, "append('csrf_token', window.currentCsrfToken || '')") >= 2,
        'Student email and roll-preview AJAX requests do not send CSRF tokens.'
    );
    $blankEmailGuard = strpos((string)$studentsJs, "if (email === '')");
    $emailAvailabilityRequest = strpos((string)$studentsJs, "body.append('action_fetch', 'student_email_availability')");
    scopeAssert(
        $blankEmailGuard !== false
        && $emailAvailabilityRequest !== false
        && $blankEmailGuard < $emailAvailabilityRequest,
        'Blank optional student email is not handled before the availability request.'
    );
    scopeAssert(
        str_contains((string)$studentsJs, 'Email is optional. No account setup email will be sent.'),
        'Student edit form does not explain the blank optional-email behavior.'
    );

    echo "Student update technology-scope test passed.\n";
} finally {
    foreach ([$studentId, $duplicateIdentityStudentId] as $cleanupStudentId) {
        if ($cleanupStudentId <= 0) continue;
        $stmt = $conn->prepare('DELETE FROM students WHERE institution_id = ? AND id = ?');
        $stmt->bind_param('ii', $institutionId, $cleanupStudentId);
        $stmt->execute();
        $stmt->close();
    }
    foreach (array_reverse($technologyIds) as $technologyId) {
        $stmt = $conn->prepare('DELETE FROM technologies WHERE id = ? AND dept_id = ?');
        $stmt->bind_param('ii', $technologyId, $departmentId);
        $stmt->execute();
        $stmt->close();
    }
    if ($departmentId > 0) {
        $stmt = $conn->prepare('DELETE FROM departments WHERE id = ? AND institution_id = ?');
        $stmt->bind_param('ii', $departmentId, $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    if ($institutionId > 0) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}
