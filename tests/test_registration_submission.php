<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/RegistrationPortalService.php';

function registration_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionId = 0;
$sessionId = 0;
$submissionIds = [];
$exitCode = 0;
$previousSmtpEnabled = $_ENV['SMTP_ENABLED'] ?? null;

try {
    $_ENV['SMTP_ENABLED'] = 'false';
    $institutionName = 'E2E_TEST Registration ' . $suffix;
    $institutionEmail = 'e2e-registration-' . strtolower($suffix) . '@example.invalid';
    $fee = 250.00;
    $institutionStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, registration_fee, enable_registration_payment, approval_status) VALUES (?, ?, ?, 1, 'approved')");
    $institutionStmt->bind_param('ssd', $institutionName, $institutionEmail, $fee);
    registration_assert($institutionStmt->execute(), 'Could not create test institution.');
    $institutionId = (int)$institutionStmt->insert_id;
    $institutionStmt->close();

    $sessionName = 'E2E_TEST_REG_' . $suffix;
    $sessionStmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $sessionStmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    registration_assert($sessionStmt->execute(), 'Could not create test session.');
    $sessionId = (int)$sessionStmt->insert_id;
    $sessionStmt->close();

    $configStmt = $conn->prepare('INSERT INTO reg_session_configs (session_id, is_registration_open) VALUES (?, 0)');
    $configStmt->bind_param('i', $sessionId);
    registration_assert($configStmt->execute(), 'Could not create registration configuration.');
    $configStmt->close();

    $stepStmt = $conn->prepare("INSERT INTO reg_form_steps (inst_id, step_number, title, is_active) VALUES (?, 1, 'E2E_TEST Details', 1)");
    $stepStmt->bind_param('i', $institutionId);
    registration_assert($stepStmt->execute(), 'Could not create test form step.');
    $stepId = (int)$stepStmt->insert_id;
    $stepStmt->close();

    $fields = [
        ['Full name', 'full_name', 'text', 1, null],
        ['Contact email', 'contact_email', 'email', 1, null],
        ['Program', 'program', 'dropdown', 1, 'Engineering,Science'],
    ];
    $fieldStmt = $conn->prepare('INSERT INTO reg_form_fields (step_id, field_label, field_name, field_type, is_required, field_options) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($fields as [$label, $name, $type, $required, $options]) {
        $fieldStmt->bind_param('isssis', $stepId, $label, $name, $type, $required, $options);
        registration_assert($fieldStmt->execute(), 'Could not create test form field.');
    }
    $fieldStmt->close();

    $_SESSION['institution_id'] = $institutionId;
    $post = ['full_name' => 'E2E Test Applicant', 'contact_email' => 'e2e@example.invalid', 'program' => 'Engineering'];

    $closed = RegistrationPortalService::submitRegistrationForm($conn, $post, []);
    registration_assert(($closed['response']['success'] ?? true) === false && ($closed['response']['message'] ?? '') === 'Registration is currently closed.', 'Closed registration accepted a submission.');

    $openStmt = $conn->prepare('UPDATE reg_session_configs SET is_registration_open = 1 WHERE session_id = ?');
    $openStmt->bind_param('i', $sessionId);
    registration_assert($openStmt->execute(), 'Could not open test registration.');
    $openStmt->close();

    $missing = RegistrationPortalService::submitRegistrationForm($conn, ['full_name' => 'E2E Test Applicant'], []);
    registration_assert(($missing['response']['success'] ?? true) === false, 'Missing required fields were accepted.');

    $invalidEmail = RegistrationPortalService::submitRegistrationForm($conn, ['full_name' => 'E2E Test Applicant', 'contact_email' => 'not-an-email', 'program' => 'Engineering'], []);
    registration_assert(($invalidEmail['response']['success'] ?? true) === false, 'Invalid email was accepted.');

    $invalidOption = RegistrationPortalService::submitRegistrationForm($conn, ['full_name' => 'E2E Test Applicant', 'contact_email' => 'e2e@example.invalid', 'program' => 'Unlisted'], []);
    registration_assert(($invalidOption['response']['success'] ?? true) === false, 'Invalid dropdown option was accepted.');

    $tampered = RegistrationPortalService::submitRegistrationForm($conn, $post + ['admin_override' => '1'], []);
    registration_assert(($tampered['response']['success'] ?? true) === false, 'Unknown form field was persisted.');

    $submitted = RegistrationPortalService::submitRegistrationForm($conn, $post, []);
    registration_assert(($submitted['response']['success'] ?? false) === true, 'Valid registration failed: ' . ($submitted['response']['message'] ?? 'Unknown error'));
    $referenceId = (string)$submitted['response']['reference_id'];
    $submissionStmt = $conn->prepare('SELECT id, amount FROM reg_submissions WHERE reference_id = ?');
    $submissionStmt->bind_param('s', $referenceId);
    $submissionStmt->execute();
    $submission = $submissionStmt->get_result()->fetch_assoc();
    $submissionStmt->close();
    registration_assert(is_array($submission) && (float)$submission['amount'] === $fee, 'Registration did not persist the configured fee in reg_submissions.amount.');
    $submissionIds[] = (int)$submission['id'];

    $dataStmt = $conn->prepare('SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ? ORDER BY field_name');
    $dataStmt->bind_param('i', $submissionIds[0]);
    $dataStmt->execute();
    $stored = $dataStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $dataStmt->close();
    registration_assert($stored === [
        ['field_name' => 'contact_email', 'field_value' => 'e2e@example.invalid'],
        ['field_name' => 'full_name', 'field_value' => 'E2E Test Applicant'],
        ['field_name' => 'program', 'field_value' => 'Engineering'],
    ], 'Registration persisted unexpected form data.');

    $mailStmt = $conn->prepare(
        "SELECT institution_id, recipient, template_key, status
         FROM email_logs
         WHERE institution_id = ? AND recipient = ? AND template_key = 'registration_received'
         ORDER BY id DESC LIMIT 1"
    );
    $mailStmt->bind_param('is', $institutionId, $post['contact_email']);
    $mailStmt->execute();
    $mail = $mailStmt->get_result()->fetch_assoc();
    $mailStmt->close();
    registration_assert((int)($mail['institution_id'] ?? 0) === $institutionId, 'Registration receipt was not tenant scoped.');
    registration_assert(($mail['recipient'] ?? '') === $post['contact_email'], 'Dynamic contact_email did not receive the registration receipt.');
    registration_assert(($mail['status'] ?? '') === 'skipped', 'Disabled registration mail did not report the skipped state.');

    $tracking = RegistrationPortalService::checkApplicantStatus($conn, $referenceId, $institutionId);
    registration_assert(($tracking['student_email'] ?? '') === $post['contact_email'], 'Tracking did not resolve the dynamic applicant email.');
    registration_assert(!RegistrationPortalService::checkEmailAvailability($conn, $post['contact_email'], $institutionId, $sessionId), 'Email availability ignored the dynamic applicant email field.');

    $duplicate = RegistrationPortalService::submitRegistrationForm($conn, $post, []);
    registration_assert(($duplicate['response']['success'] ?? true) === false, 'Duplicate dynamic applicant email was accepted.');

    echo "Registration submission checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($previousSmtpEnabled === null) {
        unset($_ENV['SMTP_ENABLED']);
    } else {
        $_ENV['SMTP_ENABLED'] = $previousSmtpEnabled;
    }
    unset($_SESSION['institution_id']);
    if ($submissionIds) {
        $placeholders = implode(',', array_fill(0, count($submissionIds), '?'));
        $types = str_repeat('i', count($submissionIds));
        $deleteData = $conn->prepare("DELETE FROM reg_submission_data WHERE submission_id IN ($placeholders)");
        $deleteData->bind_param($types, ...$submissionIds);
        $deleteData->execute();
        $deleteData->close();
        $deleteSubmissions = $conn->prepare("DELETE FROM reg_submissions WHERE id IN ($placeholders)");
        $deleteSubmissions->bind_param($types, ...$submissionIds);
        $deleteSubmissions->execute();
        $deleteSubmissions->close();
    }
    if ($sessionId > 0) {
        $deleteConfig = $conn->prepare('DELETE FROM reg_session_configs WHERE session_id = ?');
        $deleteConfig->bind_param('i', $sessionId);
        $deleteConfig->execute();
        $deleteConfig->close();
        $deleteSession = $conn->prepare('DELETE FROM academic_sessions WHERE id = ?');
        $deleteSession->bind_param('i', $sessionId);
        $deleteSession->execute();
        $deleteSession->close();
    }
    if ($institutionId > 0) {
        $deleteMail = $conn->prepare("DELETE FROM email_logs WHERE institution_id = ? AND recipient = 'e2e@example.invalid'");
        $deleteMail->bind_param('i', $institutionId);
        $deleteMail->execute();
        $deleteMail->close();
        $deleteInstitution = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $deleteInstitution->bind_param('i', $institutionId);
        $deleteInstitution->execute();
        $deleteInstitution->close();
    }
}

exit($exitCode);
