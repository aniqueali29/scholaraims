<?php
/**
 * RegistrationPortalService - Online Admissions & Registration Portal Service Layer
 * ScholarAIMS ERP Architectural Modularization
 */

if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__));
}

require_once(__DIR__ . '/registration_context.php');
require_once(__DIR__ . '/AdmissionApplicantIdentity.php');
require_once(__DIR__ . '/email_service.php');

class RegistrationPortalService {
    private const MAX_UPLOAD_BYTES = 5242880;

    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Resolve registration portal configuration and context data
     */
    public function getPortalContext(): array {
        $instData = resolveOnlineAdmissionInstitution($this->conn) ?? [];
        if (!empty($instData['id'])) {
            $_SESSION['registration_institution_id'] = (int)$instData['id'];
        }

        $supportLink = '#';
        if (!empty($instData['support_link'])) {
            $rawLink = $instData['support_link'];
            if (preg_match('/^https?:\/\//i', $rawLink)) {
                $supportLink = $rawLink;
            }
        }

        $isRegActive = isset($instData['is_registration_active']) ? (int)$instData['is_registration_active'] : 1;
        $institutionName = !empty($instData['institution_name']) ? $instData['institution_name'] : 'ScholarAims';

        $logoPath = null;
        if (!empty($instData['logo_path'])) {
            $cleanLogoPath = ltrim(str_replace(['..', '\\'], ['', '/'], $instData['logo_path']), './');
            $logoPath = '../' . $cleanLogoPath;
        }

        return [
            'instData'        => $instData,
            'supportLink'     => $supportLink,
            'isRegActive'     => $isRegActive,
            'institutionName' => $institutionName,
            'logoPath'        => $logoPath
        ];
    }

    /**
     * Fetch admit card submission data, applicant fields, and institution profile
     */
    public function getAdmitCardData(string $refId, int $institutionId): ?array {
        if (empty($refId) || $institutionId <= 0) return null;

        if ($refId === 'PREVIEW') {
            $inst = null;
            $data = [
                'id'               => 0,
                'reference_id'     => 'SA-PREVIEW',
                'institution_name' => 'Sample Institution',
                'address'          => '',
                'phone'            => '+123 456 7890',
                'logo_path'        => '',
                'session_name'     => '2024-25',
                'created_at'       => date('Y-m-d H:i:s'),
                'status'           => 'approved'
            ];
            $fieldData = [
                'full_name'     => 'John Doe (Preview)',
                'father_name'   => 'Father Name Sample',
                'course'        => 'Computer Science',
                'phone'         => '+92301000000',
                'profile_photo' => 'N/A',
            ];
            $instRes = $this->conn->prepare("SELECT id, institution_name, address, phone, logo_path, logo_small_path FROM institutions WHERE id = ?");
            if ($instRes) {
                $instRes->bind_param('i', $institutionId);
                $instRes->execute();
                $inst = $instRes->get_result()->fetch_assoc();
                $instRes->close();
            }
            if (!empty($inst)) {
                $data['institution_id']   = (int)($inst['id'] ?? 1);
                $data['institution_name'] = $inst['institution_name'];
                $data['address']   = $inst['address'];
                $data['phone']     = $inst['phone'];
                $data['logo_path'] = $inst['logo_path'];
                $data['logo_small_path'] = $inst['logo_small_path'];
            }
            return [
                'data'      => $data,
                'fieldData' => $fieldData
            ];
        }

        $stmt = $this->conn->prepare("SELECT s.*, inst.id as institution_id, inst.institution_name, inst.address, inst.phone, inst.logo_path, inst.logo_small_path, ses.name as session_name
                              FROM reg_submissions s
                              JOIN academic_sessions ses ON s.session_id = ses.id AND ses.institution_id = ?
                              JOIN institutions inst ON ses.institution_id = inst.id
                              WHERE s.reference_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("is", $institutionId, $refId);
        $stmt->execute();
        $data = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$data) return null;

        $fieldData = [];
        $subId = (int)$data['id'];
        $stmtFields = $this->conn->prepare("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ?");
        if ($stmtFields) {
            $stmtFields->bind_param("i", $subId);
            $stmtFields->execute();
            $fieldsRes = $stmtFields->get_result();
            if ($fieldsRes) {
                while ($f = $fieldsRes->fetch_assoc()) {
                    $fieldData[$f['field_name']] = $f['field_value'];
                }
            }
            $stmtFields->close();
        }

        return [
            'data'      => $data,
            'fieldData' => $fieldData
        ];
    }

    private static function validateUpload(array $file): array {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['valid' => true, 'ext' => '', 'mime' => '', 'error' => null];
        }
        
        require_once(__DIR__ . '/security.php');
        return validateUploadedFile($file, ['jpg', 'jpeg', 'png', 'pdf'], self::MAX_UPLOAD_BYTES);
    }

    /**
     * Return the active fields that define this institution's public form.
     */
    private static function getActiveFormFields(mysqli $conn, int $institutionId): array {
        $stmt = $conn->prepare(
            "SELECT f.field_name, f.field_type, f.is_required, f.field_options
             FROM reg_form_fields f
             JOIN reg_form_steps s ON s.id = f.step_id
             WHERE s.inst_id = ? AND s.is_active = 1 AND f.is_active = 1"
        );
        if (!$stmt) {
            throw new Exception('Database error loading registration form.');
        }

        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $result = $stmt->get_result();
        $fields = [];
        while ($row = $result->fetch_assoc()) {
            $fieldName = trim((string)$row['field_name']);
            if ($fieldName !== '') {
                $fields[$fieldName] = $row;
            }
        }
        $stmt->close();

        return $fields;
    }

    private static function validateSubmissionFields(array $post, array $files, array $fields): array {
        foreach ($post as $key => $value) {
            if ($key === 'csrf_token') {
                continue;
            }
            if (!isset($fields[$key]) || $fields[$key]['field_type'] === 'file') {
                throw new Exception('Invalid registration form data.');
            }
        }

        foreach ($files as $key => $file) {
            if (!isset($fields[$key]) || $fields[$key]['field_type'] !== 'file') {
                throw new Exception('Invalid registration document.');
            }
        }

        foreach ($fields as $fieldName => $field) {
            $isFile = $field['field_type'] === 'file';
            $value = $post[$fieldName] ?? null;
            $hasValue = $isFile
                ? (($files[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)
                : (is_array($value) ? count(array_filter($value, static fn($item) => trim((string)$item) !== '')) > 0 : trim((string)$value) !== '');

            if ((int)$field['is_required'] === 1 && !$hasValue) {
                throw new Exception('Please complete all required registration fields.');
            }
            if (!$hasValue || $isFile) {
                continue;
            }

            if ($field['field_type'] === 'email' && !filter_var((string)$value, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Please enter a valid email address.');
            }
            if ($field['field_type'] === 'dropdown') {
                $options = array_filter(array_map('trim', explode(',', (string)$field['field_options'])), static fn($option) => $option !== '');
                if ($options && !in_array((string)$value, $options, true)) {
                    throw new Exception('Please select a valid option.');
                }
            }
        }

        return $fields;
    }

    /**
     * Submit online student registration application form
     */
    public static function submitRegistrationForm(mysqli $conn, array $post, array $files): array {
        $inst = resolveOnlineAdmissionInstitution($conn);
        if (!$inst) {
            return ['status_code' => 404, 'response' => ['success' => false, 'message' => 'Registration portal not found']];
        }
        $resolvedInstId = (int)$inst['id'];
        $_SESSION['registration_institution_id'] = $resolvedInstId;

        $sessionId = getRegistrationActiveSessionId($conn, $resolvedInstId);
        if ($sessionId <= 0) {
            return ['status_code' => 200, 'response' => ['success' => false, 'message' => 'No active registration session found']];
        }

        $openStmt = $conn->prepare('SELECT is_registration_open FROM reg_session_configs WHERE session_id = ? LIMIT 1');
        if (!$openStmt) {
            return ['status_code' => 500, 'response' => ['success' => false, 'message' => 'Database error loading registration settings']];
        }
        $openStmt->bind_param('i', $sessionId);
        $openStmt->execute();
        $registrationConfig = $openStmt->get_result()->fetch_assoc();
        $openStmt->close();
        if (!$registrationConfig || (int)$registrationConfig['is_registration_open'] !== 1) {
            return ['status_code' => 200, 'response' => ['success' => false, 'message' => 'Registration is currently closed.']];
        }

        try {
            $activeFields = self::validateSubmissionFields($post, $files, self::getActiveFormFields($conn, $resolvedInstId));
        } catch (Exception $e) {
            return ['status_code' => 200, 'response' => ['success' => false, 'message' => $e->getMessage()]];
        }

        $identity = AdmissionApplicantIdentity::resolve($post, $activeFields);
        $isPayEnabled = (int)($inst['enable_registration_payment'] ?? 1);
        $fee = ($isPayEnabled) ? ($inst['registration_fee'] ?? 0) : 0;

        $email = $identity['email'];
        if ($email !== '') {
                $checkStmt = $conn->prepare("SELECT d.submission_id FROM reg_submission_data d 
                                            JOIN reg_submissions s ON d.submission_id = s.id
                                            JOIN reg_form_fields f ON f.field_name = d.field_name AND f.field_type = 'email'
                                            JOIN reg_form_steps step ON step.id = f.step_id AND step.inst_id = ?
                                            WHERE LOWER(TRIM(d.field_value)) = LOWER(TRIM(?))
                                              AND s.session_id = ? 
                                              AND s.status != 'rejected'
                                            LIMIT 1");
                if ($checkStmt) {
                    $checkStmt->bind_param("isi", $resolvedInstId, $email, $sessionId);
                    $checkStmt->execute();
                    $dupCheck = $checkStmt->get_result();
                    if ($dupCheck->num_rows > 0) {
                        $checkStmt->close();
                        return ['status_code' => 200, 'response' => ['success' => false, 'message' => 'An application with this email address has already been submitted for the current active session.']];
                    }
                    $checkStmt->close();
                }

                $stuStmt = $conn->prepare("SELECT id FROM students WHERE LOWER(TRIM(email)) = LOWER(TRIM(?)) AND session_id = ? AND institution_id = ? LIMIT 1");
                if ($stuStmt) {
                    $stuStmt->bind_param("sii", $email, $sessionId, $resolvedInstId);
                    $stuStmt->execute();
                    if ($stuStmt->get_result()->num_rows > 0) {
                        $stuStmt->close();
                        return ['status_code' => 200, 'response' => ['success' => false, 'message' => 'A student with this email address is already enrolled in the current active session.']];
                    }
                    $stuStmt->close();
                }
        }

        $refId = 'REG-' . strtoupper(bin2hex(random_bytes(8)));
        $paymentProofPath = null;
        $uploadDir = __DIR__ . '/../uploads/registration/payment_proofs/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $movedFiles = [];

        $conn->begin_transaction();
        try {
            if (isset($files['payment_proof']) && ($files['payment_proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $val = self::validateUpload($files['payment_proof']);
                if (!$val['valid']) {
                    throw new Exception($val['error']);
                }
                $fileExt = $val['ext'];
                $newFileName = 'proof_' . $refId . '_' . bin2hex(random_bytes(8)) . '.' . $fileExt;
                $destPath = $uploadDir . $newFileName;
                if (!move_uploaded_file($files['payment_proof']['tmp_name'], $destPath)) {
                    throw new Exception('Failed to save payment proof attachment.');
                }
                $movedFiles[] = $destPath;
                $paymentProofPath = 'uploads/registration/payment_proofs/' . $newFileName;
            }

            $initialStatus = 'pending';
            $stmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, status, amount, payment_proof) VALUES (?, ?, ?, ?, ?)");
            if (!$stmt) throw new Exception("Database error creating submission.");
            $stmt->bind_param("issds", $sessionId, $refId, $initialStatus, $fee, $paymentProofPath);
            $stmt->execute();
            $submissionId = $stmt->insert_id;
            $stmt->close();

            $dataStmt = $conn->prepare("INSERT INTO reg_submission_data (submission_id, field_name, field_value) VALUES (?, ?, ?)");
            if (!$dataStmt) throw new Exception("Database error preparing field data.");

            foreach ($post as $key => $value) {
                if ($key === 'csrf_token' || !isset($activeFields[$key]) || $activeFields[$key]['field_type'] === 'file') continue;
                if (is_array($value)) {
                    $value = implode(', ', array_map('trim', $value));
                } else {
                    $value = trim($value);
                }
                $dataStmt->bind_param("iss", $submissionId, $key, $value);
                $dataStmt->execute();
            }

            foreach ($files as $key => $file) {
                if (!isset($activeFields[$key]) || $activeFields[$key]['field_type'] !== 'file' || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                $val = self::validateUpload($file);
                if (!$val['valid']) {
                    throw new Exception($val['error']);
                }
                $fileExt = $val['ext'];

                $safeKey = preg_replace('/[^a-zA-Z0-9_-]/', '_', $key);
                $newFileName = 'doc_' . $safeKey . '_' . $refId . '_' . bin2hex(random_bytes(8)) . '.' . $fileExt;
                $destPath = $uploadDir . $newFileName;
                if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                    throw new Exception("Failed to save uploaded document for '{$key}'.");
                }
                $movedFiles[] = $destPath;
                $savedVal = $newFileName;
                $dataStmt->bind_param("iss", $submissionId, $key, $savedVal);
                $dataStmt->execute();
            }
            $dataStmt->close();

            $emailDelivery = ['status' => 'skipped', 'accepted' => false, 'message' => 'No applicant email address.'];
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emailDelivery = EmailService::sendRegistrationConfirmation(
                    $resolvedInstId,
                    $email,
                    $identity['name'] !== '' ? $identity['name'] : 'Applicant',
                    $refId,
                    $identity['program'],
                    [
                        'business_type' => 'registration_submission',
                        'business_id' => (string)$submissionId,
                        'recipient_owner_type' => 'external',
                        'recipient_owner_id' => 0,
                        'transactional_outbox' => true,
                    ]
                );
                if (($emailDelivery['status'] ?? '') === 'failed') {
                    throw new RuntimeException('Registration confirmation could not be staged for delivery.');
                }
            }
            require_once __DIR__ . '/AuditEventService.php';
            (new AuditEventService($conn))->record([
                'institution_id' => $resolvedInstId,
                'actor_category' => 'unknown',
                'action_code' => 'ONLINE_REGISTRATION_SUBMITTED',
                'module' => 'admission',
                'target_type' => 'admission_registration',
                'target_id' => $refId,
                'target_label' => $refId,
                'outcome' => 'success',
                'severity' => 'info',
                'retention_class' => 'operational',
                'summary' => "Online registration submitted (Ref: {$refId})",
                'details' => "Online registration form submitted for program '{$identity['program']}'. Reference ID: {$refId}.",
                'metadata' => [
                    'reference_id' => $refId,
                    'submission_id' => $submissionId,
                    'program' => $identity['program'],
                    'session_id' => $sessionId,
                ],
            ]);
            $conn->commit();
            try {
                $emailDelivery = EmailService::dispatchStagedResult($resolvedInstId, $emailDelivery);
            } catch (Throwable $e) {
                error_log('Registration confirmation dispatch failed after commit: ' . $e->getMessage());
            }

            return [
                'status_code' => 200,
                'response' => [
                    'success' => true,
                    'message' => 'Registration submitted successfully!',
                    'reference_id' => $refId,
                    'redirect' => 'print_admit_card.php?ref_id=' . urlencode($refId)
                ]
            ];
        } catch (Exception $e) {
            $conn->rollback();
            // Clean up any files that were moved to storage during this failed transaction
            foreach ($movedFiles as $orphanPath) {
                if (file_exists($orphanPath) && is_file($orphanPath)) {
                    @unlink($orphanPath);
                }
            }
            return ['status_code' => 200, 'response' => ['success' => false, 'message' => $e->getMessage()]];
        }
    }

    /**
     * Fetch registration portal form steps, fields, payment config, and session state
     */
    public static function getPortalConfig(mysqli $conn, array $inst, ?int $requestedSessionId): array {
        $institutionId = (int)$inst['id'];

        if (!$requestedSessionId) {
            $sessionId = getRegistrationActiveSessionId($conn, $institutionId);
        } else {
            $sessionId = (int)$requestedSessionId;
            $stmt = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("ii", $sessionId, $institutionId);
                $stmt->execute();
                if ($stmt->get_result()->num_rows === 0) {
                    $sessionId = 0;
                }
                $stmt->close();
            }
        }

        $isOpen = false;
        if ($sessionId) {
            $stmt = $conn->prepare("SELECT is_registration_open FROM reg_session_configs WHERE session_id = ?");
            if ($stmt) {
                $sess_id = (int)$sessionId;
                $stmt->bind_param("i", $sess_id);
                $stmt->execute();
                $configRes = $stmt->get_result();
                if ($configRes && $configRes->num_rows > 0) {
                    $isOpen = (bool)$configRes->fetch_assoc()['is_registration_open'];
                }
                $stmt->close();
            }
        }

        $stepsMap = [];
        $stmt_steps = $conn->prepare("SELECT * FROM reg_form_steps WHERE inst_id = ? AND is_active = 1 ORDER BY step_number ASC");
        if ($stmt_steps) {
            $stmt_steps->bind_param("i", $institutionId);
            $stmt_steps->execute();
            $stepsRes = $stmt_steps->get_result();

            if ($stepsRes) {
                while ($step = $stepsRes->fetch_assoc()) {
                    $step['fields'] = [];
                    $stepsMap[(int)$step['id']] = $step;
                }
            }
            $stmt_steps->close();
        }

        if (!empty($stepsMap)) {
            $stmt_f = $conn->prepare("SELECT f.* FROM reg_form_fields f JOIN reg_form_steps s ON f.step_id = s.id WHERE s.inst_id = ? AND s.is_active = 1 AND f.is_active = 1 ORDER BY s.step_number ASC, f.sort_order ASC");
            if ($stmt_f) {
                $stmt_f->bind_param("i", $institutionId);
                $stmt_f->execute();
                $fieldsRes = $stmt_f->get_result();
                if ($fieldsRes) {
                    while ($field = $fieldsRes->fetch_assoc()) {
                        $field['is_required'] = (int)$field['is_required'];
                        $field['id'] = (int)$field['id'];
                        if ($field['field_options']) {
                            $field['field_options'] = explode(',', $field['field_options']);
                        }
                        $field['is_conditional'] = (int)$field['is_conditional'];
                        $field['logic_rules'] = $field['logic_rules'] ? json_decode($field['logic_rules'], true) : null;
                        $stepId = (int)$field['step_id'];
                        if (isset($stepsMap[$stepId])) {
                            $stepsMap[$stepId]['fields'][] = $field;
                        }
                    }
                }
                $stmt_f->close();
            }
        }
        $steps = array_values($stepsMap);

        $fee = $inst['registration_fee'] ?? 0;
        $bank = $inst['bank_details'] ?? '';
        $isPayEnabled = (int)($inst['enable_registration_payment'] ?? 1);

        return [
            'success' => true,
            'session_id' => $sessionId,
            'is_open' => $isOpen,
            'steps' => $steps,
            'payment' => [
                'enabled' => $isPayEnabled,
                'fee' => (float)$fee,
                'bank_details' => $bank
            ]
        ];
    }

    /**
     * Check applicant admission status by Reference ID
     */
    public static function checkApplicantStatus(mysqli $conn, string $refId, int $institutionId): array {
        if (empty($refId) || $institutionId <= 0) {
            return ['success' => false, 'message' => 'Reference ID is required'];
        }

        $stmt = $conn->prepare("SELECT s.id, s.status, s.payment_status, s.reference_id, s.session_id, ash.name as session_name 
                              FROM reg_submissions s 
                              JOIN academic_sessions ash ON s.session_id = ash.id AND ash.institution_id = ?
                              WHERE s.reference_id = ?");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error'];
        }
        $stmt->bind_param("is", $institutionId, $refId);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($res->num_rows === 0) {
            $stmt->close();
            return ['success' => false, 'message' => 'Invalid Reference ID'];
        }

        $data = $res->fetch_assoc();
        $submissionId = (int)$data['id'];
        $stmt->close();

        $values = [];
        $fields = [];
        $nameStmt = $conn->prepare(
            "SELECT d.field_name, d.field_value,
                    (SELECT f.field_type
                     FROM reg_form_fields f
                     JOIN reg_form_steps step ON step.id = f.step_id
                     WHERE step.inst_id = ? AND f.field_name = d.field_name
                     LIMIT 1) AS field_type
             FROM reg_submission_data d
             WHERE d.submission_id = ?"
        );
        if ($nameStmt) {
            $nameStmt->bind_param('ii', $institutionId, $submissionId);
            $nameStmt->execute();
            $nameRes = $nameStmt->get_result();
            while ($row = $nameRes->fetch_assoc()) {
                $fieldName = (string)$row['field_name'];
                $values[$fieldName] = (string)$row['field_value'];
                if ($row['field_type'] !== null) {
                    $fields[$fieldName] = ['field_type' => (string)$row['field_type']];
                }
            }
            $nameStmt->close();
        }
        $identity = AdmissionApplicantIdentity::resolve($values, $fields);
        $studentName = $identity['name'] !== '' ? $identity['name'] : 'Applicant';
        $studentEmail = $identity['email'];

        $statusColors = [
            'pending' => '#f59e0b',
            'Pending' => '#f59e0b',
            'approved' => '#10b981',
            'Approved' => '#10b981',
            'rejected' => '#ef4444',
            'Rejected' => '#ef4444',
            'interviewing' => '#3b82f6',
            'Interviewing' => '#3b82f6'
        ];

        $statusLabel = ucfirst($data['status'] ?: 'Pending');
        $paymentStatus = $data['payment_status'] ?: 'Unpaid';
        $color = $statusColors[$data['status']] ?? '#64748b';

        return [
            'success' => true,
            'status' => $statusLabel,
            'student_name' => $studentName,
            'student_email' => $studentEmail,
            'reference_id' => $data['reference_id'],
            'session_name' => $data['session_name'],
            'payment_status' => $paymentStatus,
            'status_color' => $color,
            'data' => [
                'refId' => $data['reference_id'],
                'reference_id' => $data['reference_id'],
                'studentName' => $studentName,
                'student_name' => $studentName,
                'studentEmail' => $studentEmail,
                'student_email' => $studentEmail,
                'status' => $statusLabel,
                'paymentStatus' => $paymentStatus,
                'payment_status' => $paymentStatus,
                'session' => $data['session_name'],
                'session_name' => $data['session_name'],
                'statusColor' => $color,
                'status_color' => $color
            ]
        ];
    }

    /**
     * Check if applicant email is available for registration
     */
    public static function checkEmailAvailability(mysqli $conn, string $email, int $resolvedInstId, int $sessionId): bool {
        if ($email === '') {
            return true;
        }

        if ($sessionId > 0) {
            $stmt = $conn->prepare("SELECT d.submission_id
                                    FROM reg_submission_data d
                                    JOIN reg_submissions s ON d.submission_id = s.id
                                    JOIN academic_sessions ses ON ses.id = s.session_id AND ses.institution_id = ?
                                    JOIN reg_form_fields f ON f.field_name = d.field_name AND f.field_type = 'email'
                                    JOIN reg_form_steps step ON step.id = f.step_id AND step.inst_id = ses.institution_id
                                    WHERE LOWER(TRIM(d.field_value)) = LOWER(TRIM(?))
                                      AND s.session_id = ?
                                      AND s.status != 'rejected'
                                    LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("isi", $resolvedInstId, $email, $sessionId);
            }
        } else {
            $stmt = $conn->prepare("SELECT d.submission_id
                                    FROM reg_submission_data d
                                    JOIN reg_submissions s ON d.submission_id = s.id
                                    JOIN academic_sessions ses ON s.session_id = ses.id
                                    JOIN reg_form_fields f ON f.field_name = d.field_name AND f.field_type = 'email'
                                    JOIN reg_form_steps step ON step.id = f.step_id AND step.inst_id = ses.institution_id
                                    WHERE LOWER(TRIM(d.field_value)) = LOWER(TRIM(?))
                                      AND s.status != 'rejected' " . ($resolvedInstId > 0 ? "AND ses.institution_id = ?" : "") . "
                                    LIMIT 1");
            if ($stmt) {
                if ($resolvedInstId > 0) {
                    $stmt->bind_param("si", $email, $resolvedInstId);
                } else {
                    $stmt->bind_param("s", $email);
                }
            }
        }

        if (!$stmt) return false;
        $stmt->execute();
        $subResult = $stmt->get_result();
        $hasActiveSub = ($subResult && $subResult->num_rows > 0);
        $stmt->close();

        $isStudent = false;
        if ($resolvedInstId > 0) {
            $stuStmt = $conn->prepare("SELECT id FROM students WHERE email = ? AND institution_id = ? AND status != 'inactive' LIMIT 1");
            if ($stuStmt) {
                $stuStmt->bind_param("si", $email, $resolvedInstId);
                $stuStmt->execute();
                $isStudent = $stuStmt->get_result()->num_rows > 0;
                $stuStmt->close();
            }
        }

        return !($hasActiveSub || $isStudent);
    }
}
