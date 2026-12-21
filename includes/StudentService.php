<?php
require_once __DIR__ . '/AcademicShiftService.php';
/**
 * StudentService - Core Business Logic & Data Operations for Student Management
 * Part of the ScholarAIMS ERP Modularization Architecture
 */

require_once(__DIR__ . '/student_security_helpers.php');
require_once(__DIR__ . '/audit_helpers.php');
require_once(__DIR__ . '/GradingEngine.php');
require_once(__DIR__ . '/RollNumberService.php');
require_once(__DIR__ . '/StudentFeePlanService.php');
require_once(__DIR__ . '/AdmissionPaymentGateService.php');
require_once(__DIR__ . '/StaffPasswordTokenService.php');
require_once(__DIR__ . '/email_service.php');
require_once(__DIR__ . '/AcademicClassService.php');
require_once(__DIR__ . '/AdmissionPlacementValidationService.php');

class StudentService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $instTz;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $instTz = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->instTz = $instTz ?? new DateTimeZone('Asia/Karachi');
    }

    /**
     * Centrally manages student account creation with uniqueness checks & retries
     */
    public function createStudentUserAccount(string $studentName, ?string $studentEmail, string $hashedPassword, string $rollNo, bool $hasActiveTransaction = false, ?int $forceChange = null, array $studentData = []): array {
        if (!empty($studentEmail)) {
            $emailValidation = validateEmailSecure($studentEmail);
            if (!$emailValidation['valid']) {
                return ['error' => 'EMAIL_INVALID', 'message' => $emailValidation['error']];
            }

            $e_chk = $this->conn->prepare("SELECT id FROM users WHERE email = ? AND institution_id = ?");
            $e_chk->bind_param("si", $studentEmail, $this->institutionId);
            $e_chk->execute();
            if ($e_chk->get_result()->num_rows > 0) {
                $e_chk->close();
                return ['error' => 'EMAIL_EXISTS', 'message' => 'Email is already registered'];
            }
            $e_chk->close();
        }

        require_once(__DIR__ . '/StudentCredentialService.php');
        $credSvc = new StudentCredentialService($this->conn, $this->institutionId);
        $credSettings = $credSvc->getSettings();

        if ($forceChange === null) {
            $forceChange = !empty($credSettings['force_password_change']) ? 1 : 0;
        }

        $base_username = $credSvc->generateUsername($rollNo, $studentName, $credSettings, $studentData + [
            'roll_no' => $rollNo,
        ]);

        $attempt = 0;
        $maxRetries = 15;

        do {
            $attempt++;
            $gen_username = ($attempt === 1) ? $base_username : $base_username . ($attempt - 1);
            $user_email = !empty($studentEmail) ? $studentEmail : NULL;

            if (!$hasActiveTransaction) {
                $this->conn->begin_transaction();
            }

            try {
                $ins_u = $this->conn->prepare("INSERT INTO users (name, email, institution_id, password, username, role, is_verified, force_password_change, last_password_change) VALUES (?, ?, ?, ?, ?, 'student', 1, ?, CURRENT_TIMESTAMP)");
                $ins_u->bind_param("ssissi", $studentName, $user_email, $this->institutionId, $hashedPassword, $gen_username, $forceChange);

                if ($ins_u->execute()) {
                    $userId = (int)$ins_u->insert_id;
                    $ins_u->close();
                    if (!$hasActiveTransaction) {
                        $this->conn->commit();
                    }
                    return ['success' => true, 'username' => $gen_username, 'user_id' => $userId];
                }

                $ins_u->close();
                if (!$hasActiveTransaction) {
                    safeRollback($this->conn);
                }
            } catch (mysqli_sql_exception $e) {
                if (!$hasActiveTransaction) safeRollback($this->conn);
                if ($e->getCode() === 1062) {
                     if (stripos($e->getMessage(), 'email') !== false) {
                        return ['error' => 'EMAIL_EXISTS', 'message' => 'Email is already registered'];
                     }
                } else {
                     error_log("User account creation error: " . $e->getMessage());
                     return ['error' => 'DB_ERROR', 'message' => 'Database error occurred'];
                }
            } catch (Throwable $e) {
                if (!$hasActiveTransaction) safeRollback($this->conn);
                error_log("User account creation unexpected error: " . $e->getMessage());
            }

            usleep(random_int(1000, 5000) * $attempt);
        } while ($attempt < $maxRetries);

        return ['error' => 'USERNAME_GENERATION_FAILED', 'message' => 'System failed to generate unique username after multiple attempts'];
    }

    public function checkPortalEmailAvailability(string $email, int $studentId = 0): array {
        $email = trim($email);
        if ($email === '') {
            return [
                'status' => 'success',
                'available' => true,
                'message' => 'Optional. No account setup email will be sent.',
            ];
        }

        $validation = validateEmailSecure($email);
        if (!$validation['valid']) {
            return [
                'status' => 'error',
                'available' => false,
                'message' => $validation['error'],
            ];
        }

        $currentUsername = '';
        if ($studentId > 0) {
            $studentStmt = $this->conn->prepare("SELECT username FROM students WHERE id = ? AND institution_id = ? LIMIT 1");
            $studentStmt->bind_param('ii', $studentId, $this->institutionId);
            $studentStmt->execute();
            $currentUsername = trim((string)($studentStmt->get_result()->fetch_assoc()['username'] ?? ''));
            $studentStmt->close();

            $duplicateStudent = $this->conn->prepare("SELECT id FROM students WHERE institution_id = ? AND email = ? AND id != ? AND status != 'inactive' LIMIT 1");
            $duplicateStudent->bind_param('isi', $this->institutionId, $email, $studentId);
            $duplicateStudent->execute();
            $emailUsedByStudent = $duplicateStudent->get_result()->num_rows > 0;
            $duplicateStudent->close();
            if ($emailUsedByStudent) {
                return [
                    'status' => 'success',
                    'available' => false,
                    'message' => 'Already used by another student record.',
                ];
            }
        }

        $accountStmt = $this->conn->prepare("SELECT username FROM users WHERE email = ? AND institution_id = ? LIMIT 1");
        $accountStmt->bind_param('si', $email, $this->institutionId);
        $accountStmt->execute();
        $account = $accountStmt->get_result()->fetch_assoc();
        $accountStmt->close();

        if ($account && ($currentUsername === '' || !hash_equals($currentUsername, (string)($account['username'] ?? '')))) {
            return [
                'status' => 'success',
                'available' => false,
                'message' => 'Already used by another portal account.',
            ];
        }

        return [
            'status' => 'success',
            'available' => true,
            'message' => $account ? 'Current student portal email.' : 'Email is available.',
        ];
    }

    public function assertStudentAccess(int $studentId, array $allowedTechnologyIds = [], bool $restricted = false): array {
        if ($studentId <= 0) {
            return ['status' => 'error', 'message' => 'Student record not found or access denied.'];
        }
        $allowedTechnologyIds = array_values(array_unique(array_filter(
            array_map('intval', $allowedTechnologyIds),
            static fn(int $id): bool => $id > 0
        )));
        if ($restricted && !$allowedTechnologyIds) {
            return ['status' => 'error', 'message' => 'Student record not found or access denied.'];
        }

        $sql = "SELECT s.id,
                    COALESCE((SELECT sa.technology_id
                        FROM student_admissions sa
                        WHERE sa.institution_id = s.institution_id AND sa.student_id = s.id
                          AND sa.status IN ('active','pending_confirmation','pending_payment')
                        ORDER BY FIELD(sa.status, 'active','pending_confirmation','pending_payment'), sa.id DESC
                        LIMIT 1), s.technology_id, 0) AS technology_id
                FROM students s
                WHERE s.id = ? AND s.institution_id = ?";
        $types = 'ii';
        $params = [$studentId, $this->institutionId];
        if ($restricted) {
            $sql .= ' HAVING technology_id IN (' . implode(',', array_fill(0, count($allowedTechnologyIds), '?')) . ')';
            $types .= str_repeat('i', count($allowedTechnologyIds));
            $params = array_merge($params, $allowedTechnologyIds);
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return ['status' => 'error', 'message' => 'Student record not found or access denied.'];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $student
            ? ['status' => 'success', 'student' => $student]
            : ['status' => 'error', 'message' => 'Student record not found or access denied.'];
    }

    public function getStudentEditorData(int $studentId, int $admissionId, array $allowedTechnologyIds = [], bool $restricted = false): array {
        $access = $this->assertStudentAccess($studentId, $allowedTechnologyIds, $restricted);
        if (($access['status'] ?? '') !== 'success') return $access;

        $stmt = $this->conn->prepare('SELECT id, roll_no, name, father_name, father_cnic, father_profession,
                                             email, phone, parent_phone, parent_email, gender, dob, address, nationality,
                                             place_of_birth, permanent_address, domicile_province, domicile_city,
                                             domicile_district, domicile_town, cnic, religion, admission_form_no,
                                             session_id, enrollment_date, class_name, section, shift, admission_type,
                                             technology_id, department_id, student_image, fee_plan_id, status,
                                             ssc_exam_passed, ssc_board, ssc_roll_no, ssc_passing_year,
                                             ssc_marks_obtained, ssc_total_marks, ssc_grade, ssc_letter_grade,
                                             previous_academic_record_status, docs_provisional_certificate,
                                             docs_marks_sheet, docs_photographs, docs_cnic_bform,
                                             docs_migration_certificate, created_at, updated_at
                                      FROM students WHERE id = ? AND institution_id = ? LIMIT 1');
        if (!$stmt) return ['status' => 'error', 'message' => 'Unable to load the student record.'];
        $stmt->bind_param('ii', $studentId, $this->institutionId);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$student) return ['status' => 'error', 'message' => 'Student record not found or access denied.'];

        $admissionSql = 'SELECT id, academic_session_id, technology_id, class_name, section, shift,
                                admission_type, concession_type, remarks
                         FROM student_admissions
                         WHERE student_id = ? AND institution_id = ?';
        $params = [$studentId, $this->institutionId];
        $types = 'ii';
        if ($admissionId > 0) {
            $admissionSql .= ' AND id = ?';
            $params[] = $admissionId;
            $types .= 'i';
        }
        $admissionSql .= " ORDER BY FIELD(status, 'active', 'pending_confirmation', 'pending_payment'), id DESC LIMIT 1";
        $admissionStmt = $this->conn->prepare($admissionSql);
        if ($admissionStmt) {
            $admissionStmt->bind_param($types, ...$params);
            $admissionStmt->execute();
            $admission = $admissionStmt->get_result()->fetch_assoc();
            $admissionStmt->close();
            if ($admission) {
                $student['admission_id'] = $admission['id'];
                $student['admission_session_id'] = $admission['academic_session_id'];
                $student['admission_technology_id'] = $admission['technology_id'];
                $student['admission_class_name'] = $admission['class_name'];
                $student['admission_section'] = $admission['section'];
                $student['admission_shift'] = $admission['shift'];
                $student['admission_type_name'] = $admission['admission_type'];
                $student['concession_type'] = $admission['concession_type'];
                $student['admission_remarks'] = $admission['remarks'];
            }
        }

        return ['status' => 'success', 'student' => $student];
    }

    /**
     * Synchronize user account details
     */
    public function syncUserAccountInfo(?string $username, string $rollNo, array $data): bool {
        $username = (string)($username ?? '');
        if (empty($username) && empty($rollNo)) return false;

        $update_fields = [];
        $types = "";
        $params = [];

        if (isset($data['name'])) {
            $update_fields[] = "name = ?";
            $types .= "s";
            $params[] = $data['name'];
        }
        if (isset($data['blocked'])) {
            $update_fields[] = "blocked = ?";
            $types .= "i";
            $params[] = $data['blocked'];
        }
        if (array_key_exists('email', $data)) {
            $update_fields[] = "email = ?";
            $types .= "s";
            $params[] = $data['email'];
        }
        if (isset($data['password'])) {
            $update_fields[] = "password = ?";
            $types .= "s";
            $params[] = $data['password'];
        }
        if (isset($data['suspension_reason'])) {
            $update_fields[] = "suspension_reason = ?";
            $types .= "s";
            $params[] = $data['suspension_reason'];
        }

        if (empty($update_fields)) return true;

        $sql = "UPDATE users SET " . implode(', ', $update_fields) . " WHERE (username = ? OR (username = ? AND username != '')) AND institution_id = ?";
        $types .= "ssi";
        $params[] = $username;
        $params[] = $rollNo;
        $params[] = $this->institutionId;

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return false;
        $stmt->bind_param($types, ...$params);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    /**
     * Add New Student
     */
    /**
     * Normalizes phone numbers to standard E.164 format (+923001234567)
     */
    public static function normalizePhoneNumber(string $phone): string {
        $phone = trim($phone);
        if ($phone === '') {
            return '';
        }
        $hasPlus = str_starts_with($phone, '+');
        $digits = preg_replace('/[^\d]/', '', $phone);
        if ($digits === '') {
            return '';
        }

        // Already international E.164 with plus: +923001234567 or other country code (10-15 digits)
        if ($hasPlus && strlen($digits) >= 10 && strlen($digits) <= 15) {
            return '+' . $digits;
        }

        // International with 00 prefix (e.g. 00923001234567)
        if (str_starts_with($digits, '00') && strlen($digits) >= 12 && strlen($digits) <= 16) {
            return '+' . substr($digits, 2);
        }

        // Pakistani mobile: 03001234567 -> +923001234567
        if (str_starts_with($digits, '03') && strlen($digits) === 11) {
            return '+92' . substr($digits, 1);
        }

        // Pakistani mobile with country code without plus: 923001234567 -> +923001234567
        if (str_starts_with($digits, '923') && strlen($digits) === 12) {
            return '+' . $digits;
        }

        // Pakistani mobile missing leading 0 or 92: 3001234567 -> +923001234567
        if (str_starts_with($digits, '3') && strlen($digits) === 10) {
            return '+92' . $digits;
        }

        // Return sanitized digits for non-standard or local numbers without prepending invalid '+'
        return $digits;
    }

    private function validateIdentityFields(array $fields, int $excludeStudentId = 0): array {
        $errors = [];
        $cnic = preg_replace('/[\s-]+/', '', trim((string)($fields['cnic'] ?? '')));
        $fatherCnic = preg_replace('/[\s-]+/', '', trim((string)($fields['father_cnic'] ?? '')));
        $dob = trim((string)($fields['dob'] ?? ''));
        $fatherName = trim((string)($fields['father_name'] ?? ''));
        $phone = self::normalizePhoneNumber((string)($fields['phone'] ?? ''));
        $parentPhone = self::normalizePhoneNumber((string)($fields['parent_phone'] ?? ''));

        if ($cnic !== '' && !preg_match('/^\d{13}$/', $cnic)) {
            $errors['cnic'] = 'Student CNIC / B-Form must contain exactly 13 digits.';
        }
        if ($fatherCnic !== '' && !preg_match('/^\d{13}$/', $fatherCnic)) {
            $errors['father_cnic'] = 'Father CNIC must contain exactly 13 digits.';
        }
        if ($fatherName !== '' && (mb_strlen($fatherName) > 255 || preg_match('/[\x00-\x1F\x7F]/u', $fatherName))) {
            $errors['father_name'] = 'Father / guardian name contains invalid characters or is too long.';
        }
        foreach (['phone' => $phone, 'parent_phone' => $parentPhone] as $field => $value) {
            $digits = preg_replace('/\D+/', '', $value);
            if ($value !== '' && (strlen($digits) < 10 || strlen($digits) > 15)) {
                $errors[$field] = $field === 'phone'
                    ? 'Student phone must contain 10 to 15 digits.'
                    : 'Parent / guardian phone must contain 10 to 15 digits.';
            }
        }
        if ($dob !== '') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dob, $this->instTz);
            $today = new DateTimeImmutable('today', $this->instTz);
            if (!$date || $date->format('Y-m-d') !== $dob || $date > $today || (int)$date->format('Y') < 1920 || $date > $today->modify('-2 years')) {
                $errors['dob'] = 'Please provide a valid, realistic Date of Birth.';
            }
        }

        if (!$errors && $cnic !== '') {
            $duplicate = $this->conn->prepare("SELECT id FROM students
                WHERE institution_id = ? AND id <> ?
                  AND REPLACE(REPLACE(TRIM(cnic), '-', ''), ' ', '') = ?
                LIMIT 1");
            if (!$duplicate) {
                return ['valid' => false, 'message' => 'Unable to validate student identity.', 'errors' => ['cnic' => 'Unable to validate CNIC / B-Form.']];
            }
            $duplicate->bind_param('iis', $this->institutionId, $excludeStudentId, $cnic);
            $duplicate->execute();
            $exists = (bool)$duplicate->get_result()->fetch_assoc();
            $duplicate->close();
            if ($exists) $errors['cnic'] = 'This CNIC / B-Form is already assigned to another student.';
        }

        return [
            'valid' => !$errors,
            'message' => $errors ? (string)reset($errors) : '',
            'errors' => $errors,
            'values' => [
                'cnic' => $cnic === '' ? '' : substr($cnic, 0, 5) . '-' . substr($cnic, 5, 7) . '-' . substr($cnic, 12, 1),
                'father_cnic' => $fatherCnic === '' ? '' : substr($fatherCnic, 0, 5) . '-' . substr($fatherCnic, 5, 7) . '-' . substr($fatherCnic, 12, 1),
                'dob' => $dob === '' ? null : $dob,
                'father_name' => $fatherName,
                'phone' => $phone,
                'parent_phone' => $parentPhone,
            ],
        ];
    }

    public function addStudent(array $postData, array $fileData, ?int $userTechId, bool $isRestrictedRole, string $userEmail): array {
        $roll_no = trim($postData['roll_no'] ?? '');
        $old_roll_no = trim($postData['old_roll_no'] ?? '');
        $shift = trim($postData['shift'] ?? 'Morning');
        $admission_type = trim($postData['admission_type'] ?? 'regular');
        $student_name = trim($postData['name'] ?? '');
        $father_name = substr(trim($postData['father_name'] ?? ''), 0, 255);
        $father_cnic = substr(trim($postData['father_cnic'] ?? ''), 0, 20);
        $father_profession = substr(trim($postData['father_profession'] ?? ''), 0, 100);
        $religion = substr(trim($postData['religion'] ?? ''), 0, 50);
        $admission_form_no = substr(trim($postData['admission_form_no'] ?? ''), 0, 50);
        $admission_remarks = mb_substr(str_replace("\0", '', trim((string)($postData['admission_remarks'] ?? ''))), 0, 2000);
        $requirePlacement = !empty($postData['require_placement']);
        $student_email = trim((string)($postData['email'] ?? ''));
        $phone = self::normalizePhoneNumber((string)($postData['phone'] ?? ''));
        $parent_phone = self::normalizePhoneNumber((string)($postData['parent_phone'] ?? ''));
        $parent_email = strtolower(trim((string)($postData['parent_email'] ?? '')));
        $class_name = substr(trim($postData['class_name'] ?? ''), 0, 50);
        $section = trim((string)($postData['section'] ?? ''));
        $shift = trim($postData['shift'] ?? 'Morning');
        $gender = trim($postData['gender'] ?? '');
        $dob = !empty($postData['dob']) ? $postData['dob'] : null;
        $address = trim($postData['address'] ?? '');
        $cnic = substr(trim($postData['cnic'] ?? ''), 0, 20);
        $technology_id = !empty($postData['technology_id']) ? intval($postData['technology_id']) : null;

        if ($isRestrictedRole && $userTechId > 0) {
            $technology_id = $userTechId;
        }

        $studentSessionId = $this->activeSessionId;
        $postedSessionId = !empty($postData['session_id']) ? (int)$postData['session_id'] : 0;
        if ($postedSessionId > 0 && $this->sessionBelongsToInstitution($postedSessionId)) {
            $studentSessionId = $postedSessionId;
        } elseif ($requirePlacement && $postedSessionId > 0) {
            return ['status' => 'error', 'message' => 'Selected academic session is not valid for this institution.', 'errors' => ['session_id' => 'Selected academic session is not valid for this institution.']];
        }

        $rawAssignments = $postData['fee_plan_assignments'] ?? null;
        $legacyPlanId = !empty($postData['fee_plan_id']) ? intval($postData['fee_plan_id']) : null;
        $emailGeneratedInvoices = !empty($postData['email_generated_invoices']);
        $printGeneratedInvoices = !empty($postData['print_generated_invoices']);
        $enrollment_date = !empty($postData['enrollment_date'])
            ? $postData['enrollment_date']
            : (new DateTimeImmutable('today', $this->instTz))->format('Y-m-d');
        $student_image = 'student_default.png';
        $uploadedStudentImage = null;

        if (!in_array($shift, AcademicShiftService::names($this->conn, $this->institutionId), true)) {
            return ['status' => 'error', 'message' => 'Select an active shift.'];
        }
        if (!preg_match('/^[a-z0-9_-]{1,50}$/', $admission_type)) {
            $admission_type = 'regular';
        }

        $validConcessions = ['None', 'Half', 'Quarter', 'Full', 'Exempted'];
        $concession_type = trim((string)($postData['concession_type'] ?? 'None'));
        if ($concession_type === 'Re - Adm') {
            $concession_type = 'Re-Adm';
        }
        if (!in_array($concession_type, $validConcessions, true)) {
            $concession_type = 'None';
        }

        $admissionVoucher = null;
        if ($requirePlacement && $admission_form_no === '') {
            return ['status' => 'error', 'message' => 'A paid Admission Form Voucher is required before generating admission fee challans.'];
        }
        if ($admission_form_no !== '') {
            $voucherCheck = $this->validateAdmissionFormVoucher($admission_form_no, null, true);
            if (($voucherCheck['status'] ?? '') !== 'success') {
                return ['status' => 'error', 'message' => $voucherCheck['message'] ?? 'Admission form voucher is not valid.'];
            }
            $admissionVoucher = $voucherCheck['voucher'];
            $student_name = trim((string)($admissionVoucher['candidate_name'] ?? $student_name));
            $father_name = substr(trim((string)($admissionVoucher['father_name'] ?? $father_name)), 0, 255);
            $voucherPhone = trim((string)($admissionVoucher['phone'] ?? ''));
            if ($voucherPhone !== '') {
                $phone = self::normalizePhoneNumber($voucherPhone);
            }
            if (empty($technology_id) && !empty($admissionVoucher['technology_id'])) {
                $technology_id = (int)$admissionVoucher['technology_id'];
            }
            $voucherSessionId = !empty($admissionVoucher['session_id']) ? (int)$admissionVoucher['session_id'] : 0;
            if ($voucherSessionId > 0 && $this->sessionBelongsToInstitution($voucherSessionId)) {
                $studentSessionId = $voucherSessionId;
            }
        }

        if (empty($student_name) || mb_strlen($student_name) > 100 || !preg_match('/^[a-zA-Z\s\.\'\-]+$/', $student_name)) {
            return ['status' => 'error', 'message' => 'Valid Student Name required (letters, spaces, dots, hyphens only).'];
        }

        $feePlanService = new StudentFeePlanService($this->conn, $this->institutionId, $studentSessionId, $this->instTz);
        $assignments = $feePlanService->normalizeAssignments($rawAssignments, $legacyPlanId);

        // Strictly validate all selected fee plans belong to this institution (cross-tenant fail-closed)
        $planDepartmentId = $technology_id ? $this->technologyDepartmentId((int)$technology_id) : null;
        $valPlans = $feePlanService->validateAssignments(
            $assignments,
            $studentSessionId,
            $planDepartmentId,
            $technology_id,
            $class_name
        );
        if (!$valPlans['valid']) {
            return ['status' => 'error', 'message' => $valPlans['message']];
        }
        $sanitizedAssignments = $valPlans['assignments'];

        // Fee Package Guard: Validate required packages if institution has fee packages configured
        $actStmt = $this->conn->prepare("SELECT plan_type, LOWER(name) AS lower_name FROM fee_plans WHERE institution_id = ? AND is_active = 1");
        $hasInstPlans = false;
        $instHasAdmission = false;
        $instHasTuition = false;
        if ($actStmt) {
            $actStmt->bind_param("i", $this->institutionId);
            $actStmt->execute();
            $actRes = $actStmt->get_result();
            while ($pRow = $actRes->fetch_assoc()) {
                $hasInstPlans = true;
                $pt = strtolower((string)$pRow['plan_type']);
                $pn = (string)$pRow['lower_name'];
                if ($pt === 'admission' || str_contains($pn, 'admission')) {
                    $instHasAdmission = true;
                }
                if (in_array($pt, ['tuition', 'monthly', 'regular', 'scholarship'], true) || str_contains($pn, 'tuition')) {
                    $instHasTuition = true;
                }
            }
            $actStmt->close();
        }

        if ($hasInstPlans) {
            if ($requirePlacement && empty($sanitizedAssignments)) {
                return ['status' => 'error', 'message' => 'Fee package assignment is required for student admission.'];
            }

            if ($requirePlacement && !empty($sanitizedAssignments) && $instHasAdmission && $instHasTuition) {
                $assignedHasAdmission = false;
                $assignedHasTuition = false;
                foreach ($sanitizedAssignments as $assign) {
                    $assignedType = strtolower((string)($assign['plan_type'] ?? ''));
                    $assignedName = strtolower((string)($assign['plan_name'] ?? ''));
                    if ($assignedType === 'admission' || str_contains($assignedName, 'admission')) {
                        $assignedHasAdmission = true;
                        if (($assign['billing_mode'] ?? '') !== 'one_time') {
                            return ['status' => 'error', 'message' => 'Admission fee package must use one-time billing.'];
                        }
                    }
                    if (in_array($assignedType, ['tuition', 'monthly', 'regular', 'scholarship'], true) || str_contains($assignedName, 'tuition')) {
                        $assignedHasTuition = true;
                        if (($assign['billing_mode'] ?? '') !== 'installments') {
                            return ['status' => 'error', 'message' => 'Tuition fee package must use installment billing for provisional admission.'];
                        }
                    }
                }

                if (!$assignedHasAdmission && !$assignedHasTuition) {
                    return ['status' => 'error', 'message' => 'Admission requires at least one admission fee package and one tuition fee package.'];
                }
                if (!$assignedHasAdmission) {
                    return ['status' => 'error', 'message' => 'Admission package is required. Please assign an admission fee package.'];
                }
                if (!$assignedHasTuition) {
                    return ['status' => 'error', 'message' => 'Tuition package is required. Please assign a tuition fee package.'];
                }
            }
        }

        $validatedPlacement = null;
        // Admission Placement Validation (Required for admission form)
        if ($requirePlacement) {
            $placementResult = (new AdmissionPlacementValidationService($this->conn, $this->institutionId))->validate([
                'session_id' => $studentSessionId,
                'technology_id' => $technology_id,
                'class_name' => $class_name,
                'section' => $section,
                'shift' => $shift,
                'admission_type' => $admission_type,
            ]);
            if (empty($placementResult['valid'])) {
                return ['status' => 'error', 'message' => $placementResult['message'], 'errors' => $placementResult['errors']];
            }
            $validatedPlacement = $placementResult['placement'];
            $studentSessionId = (int)$validatedPlacement['session_id'];
            $technology_id = (int)$validatedPlacement['technology_id'];
            $class_name = (string)$validatedPlacement['class_name'];
            $section = (string)$validatedPlacement['section'];
            $shift = (string)$validatedPlacement['shift'];
            $admission_type = (string)$validatedPlacement['admission_type'];
        } elseif (!empty($technology_id) && !$this->technologyBelongsToInstitution((int)$technology_id)) {
            return ['status' => 'error', 'message' => 'Selected technology/program is not valid for this institution.'];
        }

        $fee_plan_id = $feePlanService->pickPrimaryPlanId($sanitizedAssignments);
        $initialStatus = !empty($sanitizedAssignments) ? 'pending_payment' : 'active';



        $identity = $this->validateIdentityFields(compact('cnic', 'father_cnic', 'dob', 'father_name', 'phone', 'parent_phone'));
        if (empty($identity['valid'])) {
            return ['status' => 'error', 'message' => $identity['message'], 'errors' => $identity['errors']];
        }
        $cnic = $identity['values']['cnic'];
        $father_cnic = $identity['values']['father_cnic'];
        $dob = $identity['values']['dob'];
        $father_name = $identity['values']['father_name'];
        $phone = $identity['values']['phone'];
        $parent_phone = $identity['values']['parent_phone'];

        $isAdmissionFormSubmission = $this->hasAdmissionFormFieldInput($postData) || array_key_exists('previous_academic_record_status', $postData) || !empty($postData['require_placement']);
        if ($isAdmissionFormSubmission) {
            $academicValidation = $this->validatePreviousAcademicRecordStatus($postData, "Previous academic record is required unless marked pending. Please fill the required record fields or select 'Skip for now / Mark pending'.");
            if ($academicValidation !== null) {
                return $academicValidation;
            }
        }
        $sscPassingYear = trim((string)($postData['ssc_passing_year'] ?? ''));
        if ($isAdmissionFormSubmission && $sscPassingYear !== '') {
            $currentYear = (int)date('Y');
            if (!preg_match('/^\d{4}$/', $sscPassingYear) || (int)$sscPassingYear < 1950 || (int)$sscPassingYear > ($currentYear + 1)) {
                return ['status' => 'error', 'message' => 'Passing year must be a 4-digit valid year (e.g. 2024).'];
            }
        }

        $sscMarksObt = trim((string)($postData['ssc_marks_obtained'] ?? ''));
        $sscMarksTot = trim((string)($postData['ssc_total_marks'] ?? ''));
        if ($isAdmissionFormSubmission && $sscMarksObt !== '') {
            if (!is_numeric($sscMarksObt) || (float)$sscMarksObt < 0) {
                return ['status' => 'error', 'message' => 'Marks obtained must be a positive number.'];
            }
        }
        if ($isAdmissionFormSubmission && $sscMarksTot !== '') {
            if (!is_numeric($sscMarksTot) || (float)$sscMarksTot <= 0) {
                return ['status' => 'error', 'message' => 'Total marks must be a positive number.'];
            }
        }
        if ($isAdmissionFormSubmission && $sscMarksObt !== '' && $sscMarksTot !== '') {
            if ((float)$sscMarksObt > (float)$sscMarksTot) {
                return ['status' => 'error', 'message' => 'Marks obtained cannot exceed total marks.'];
            }
        }
        if (strlen($student_email) > 100 || strlen($parent_email) > 255 || strlen($section) > 10) {
            return ['status' => 'error', 'message' => 'Student email or section exceeds the allowed length.'];
        }
        if ($parent_email !== '' && !filter_var($parent_email, FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'error', 'message' => 'Enter a valid parent / guardian email address.', 'errors' => ['parent_email' => 'Enter a valid parent / guardian email address.']];
        }
        if ($gender === '') {
            $gender = null;
        } elseif (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
            return ['status' => 'error', 'message' => 'Invalid gender selected.'];
        }



        // Prepare Credential Policy
        require_once(__DIR__ . '/StudentCredentialService.php');
        $credSvc = new StudentCredentialService($this->conn, $this->institutionId);
        $credSettings = $credSvc->getSettings();
        $customInitialPass = trim((string)($postData['initial_password'] ?? ''));
        $forceChange = !empty($credSettings['force_password_change']) ? 1 : 0;

        if (!empty($customInitialPass)) {
            $minLen = (int)($credSettings['min_password_length'] ?? 6);
            if (mb_strlen($customInitialPass) < $minLen) {
                return ['status' => 'error', 'message' => "Initial password must be at least {$minLen} characters."];
            }
        }

        if (!empty($roll_no) && (!preg_match('~^[a-zA-Z0-9 _./-]{1,50}$~D', $roll_no))) {
            return ['status' => 'error', 'message' => 'Use up to 50 letters, digits, spaces or separators (- _ / .) for the roll number.'];
        }

        if (!empty($fileData['student_image']['name']) && $fileData['student_image']['error'] === UPLOAD_ERR_OK) {
            $imgValidation = validateImageUploadSecure($fileData['student_image']);
            if (!$imgValidation['valid']) {
                return ['status' => 'error', 'message' => $imgValidation['error']];
            }
            $student_image = $imgValidation['filename'];
            $uploadedStudentImage = $student_image;
        }

        $this->conn->begin_transaction();
        try {
            // Program Seat Capacity & Quota Enforcement (Pessimistic concurrency lock)
            if (!empty($technology_id) && (int)$technology_id > 0) {
                $overrideQuota = !empty($postData['override_quota']);
                $overrideReason = trim((string)($postData['override_quota_reason'] ?? ($postData['reason'] ?? '')));
                if ($validatedPlacement !== null) {
                    (new AdmissionPlacementValidationService($this->conn, $this->institutionId))
                        ->assertCapacity($validatedPlacement, $overrideQuota, $overrideReason, $userEmail);
                } else {
                    (new ProgramCapacityService($this->conn, $this->institutionId, $studentSessionId))->assertAndLockSeat(
                        (int)$technology_id, (int)$studentSessionId, null, $overrideQuota, $overrideReason, $userEmail
                    );
                }
            }

            if (!empty($postData['roll_auto']) || (!isset($postData['roll_no']) && empty($roll_no))) {
                $rollService = new RollNumberService($this->conn, $this->institutionId);
                $rollGen = $rollService->generateRollNumber([
                    'technology_id'  => $technology_id ?? 0,
                    'class_name'     => $class_name,
                    'section'        => $section,
                    'session_id'     => $studentSessionId,
                    'shift'          => $shift,
                    'admission_type' => $admission_type,
                ], null, true);

                if (empty($rollGen['success'])) {
                    throw new Exception($rollGen['message'] ?? 'Unable to generate roll number.');
                }

                $roll_no = $rollGen['roll_no'];
                $old_roll_no = $rollGen['old_roll_no'] ?? $old_roll_no;
            }

            if (empty($roll_no) || !preg_match('~^[a-zA-Z0-9 _./-]{1,50}$~D', $roll_no)) {
                throw new Exception('Use up to 50 letters, digits, spaces or separators (- _ / .) for the roll number.');
            }

            $stmt_check = $this->conn->prepare("SELECT id FROM students WHERE roll_no = ? AND institution_id = ?");
            $stmt_check->bind_param("si", $roll_no, $this->institutionId);
            $stmt_check->execute();
            if ($stmt_check->get_result()->num_rows > 0) {
                $stmt_check->close();
                throw new Exception("A student with Roll No '$roll_no' already exists.");
            }
            $stmt_check->close();

            $initial_password = !empty($customInitialPass)
                ? $customInitialPass
                : $credSvc->generateDefaultPassword(['roll_no' => $roll_no, 'dob' => $dob, 'name' => $student_name], $credSettings);
            $hashed_password = password_hash($initial_password, PASSWORD_DEFAULT);

            $user_created = $this->createStudentUserAccount($student_name, $student_email, $hashed_password, $roll_no, true, $forceChange, [
                'session_id' => $studentSessionId,
                'technology_id' => $technology_id,
                'class_name' => $class_name,
                'section' => $section,
            ]);
            if (isset($user_created['error'])) {
                throw new Exception('Account creation failed: ' . ($user_created['message'] ?? 'Error'));
            }
            $gen_username = $user_created['username'];

            $sql = "INSERT INTO students (institution_id, session_id, name, father_name, father_cnic, father_profession, religion, admission_form_no, email, phone, parent_phone, parent_email, class_name, section, roll_no, old_roll_no, gender, dob, address, cnic, technology_id, fee_plan_id, enrollment_date, admission_type, shift, student_image, status, username)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("iissssssssssssssssssiissssss",
                $this->institutionId,
                $studentSessionId,
                $student_name,
                $father_name,
                $father_cnic,
                $father_profession,
                $religion,
                $admission_form_no,
                $student_email,
                $phone,
                $parent_phone,
                $parent_email,
                $class_name,
                $section,
                $roll_no,
                $old_roll_no,
                $gender,
                $dob,
                $address,
                $cnic,
                $technology_id,
                $fee_plan_id,
                $enrollment_date,
                $admission_type,
                $shift,
                $student_image,
                $initialStatus,
                $gen_username
            );

            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }
            $student_id = (int)$this->conn->insert_id;
            $stmt->close();

            if ($this->hasAdmissionFormFieldInput($postData)) {
                $this->saveAdmissionFormFields($student_id, $this->normalizeAdmissionFormFields($postData));
            }

            if ($admissionVoucher) {
                $this->linkAdmissionFormVoucher((int)$admissionVoucher['id'], $student_id, $technology_id, $studentSessionId);
            }

            if ($initialStatus === 'pending_payment') {
                $blockReason = 'Admission pending the admission fee and tuition installment #1.';
                $blockUser = $this->conn->prepare("UPDATE users SET blocked = 1, suspension_reason = ? WHERE username = ? AND institution_id = ?");
                $blockUser->bind_param("ssi", $blockReason, $gen_username, $this->institutionId);
                $blockUser->execute();
                $blockUser->close();
            }

            // Normalized Admission Lifecycle Row Insertion (Safely guarded)
            require_once(__DIR__ . '/LifecycleFeature.php');
            if (LifecycleFeature::isAvailable($this->conn) && $studentSessionId !== null && $studentSessionId > 0) {
                $dept_id = !empty($postData['department_id']) ? intval($postData['department_id']) : 0;
                if ($dept_id <= 0 && !empty($technology_id)) {
                    $dLookup = $this->conn->prepare("
                        SELECT t.dept_id
                        FROM technologies t
                        INNER JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL
                        WHERE t.id = ? AND d.institution_id = ?
                        LIMIT 1
                    ");
                    if ($dLookup) {
                        $dLookup->bind_param("ii", $technology_id, $this->institutionId);
                        $dLookup->execute();
                        $dept_id = (int)($dLookup->get_result()->fetch_assoc()['dept_id'] ?? 0);
                        $dLookup->close();
                    }
                }
                if ($dept_id <= 0) {
                    $firstDept = $this->conn->query("SELECT id FROM departments WHERE archived_at IS NULL AND institution_id = {$this->institutionId} ORDER BY id ASC LIMIT 1");
                    if ($firstDept && ($fdRow = $firstDept->fetch_assoc())) {
                        $dept_id = (int)$fdRow['id'];
                    }
                }

                $academic_class_id = null;
                $acStmt = $this->conn->prepare("SELECT id FROM academic_classes WHERE institution_id = ? AND class_name = ? LIMIT 1");
                if ($acStmt) {
                    $acStmt->bind_param("is", $this->institutionId, $class_name);
                    $acStmt->execute();
                    $acRes = $acStmt->get_result()->fetch_assoc();
                    if ($acRes) {
                        $academic_class_id = (int)$acRes['id'];
                    }
                    $acStmt->close();
                }

                $admKey = 'direct:' . $student_id;
                $admRemarks = $admission_remarks !== '' ? $admission_remarks : 'Direct student registration';
                $saStmt = $this->conn->prepare("
                    INSERT INTO student_admissions (
                        institution_id, student_id, roll_number, admission_form_no,
                        academic_session_id, department_id, technology_id, academic_class_id,
                        class_name, section, admission_type, shift, status,
                        admission_date, concession_type, legacy_source, legacy_import_key,
                        remarks
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'direct_registration', ?, ?)
                ");
                if (!$saStmt) {
                    throw new Exception('Unable to prepare student admission record: ' . $this->conn->error);
                }
                $saStmt->bind_param(
                    "iissiiiisssssssss",
                    $this->institutionId,
                    $student_id,
                    $roll_no,
                    $admission_form_no,
                    $studentSessionId,
                    $dept_id,
                    $technology_id,
                    $academic_class_id,
                    $class_name,
                    $section,
                    $admission_type,
                    $shift,
                    $initialStatus,
                    $enrollment_date,
                    $concession_type,
                    $admKey,
                    $admRemarks
                );
                if (!$saStmt->execute()) {
                    throw new Exception('Unable to create student admission record: ' . $saStmt->error);
                }
                $newAdmissionId = (int)$this->conn->insert_id;
                $saStmt->close();

                // Status history record
                $shStmt = $this->conn->prepare("
                    INSERT INTO student_admission_status_history (
                        institution_id, student_id, admission_id, action_type,
                        status_before, status_after, effective_date, reason, remarks,
                        new_roll_number, new_session_id, new_department_id, new_technology_id,
                        new_shift, new_admission_type, legacy_source
                    ) VALUES (?, ?, ?, 'enroll', 'new', ?, ?, 'Direct Student Registration', ?, ?, ?, ?, ?, ?, ?, 'direct_registration')
                ");
                if ($shStmt) {
                    $histRemarks = "Concession: {$concession_type}";
                    $shStmt->bind_param(
                        "iiissssiiiss",
                        $this->institutionId,
                        $student_id,
                        $newAdmissionId,
                        $initialStatus,
                        $enrollment_date,
                        $histRemarks,
                        $roll_no,
                        $studentSessionId,
                        $dept_id,
                        $technology_id,
                        $shift,
                        $admission_type
                    );
                    $shStmt->execute();
                    $shStmt->close();
                }
            }

            // Generate fee plan assignments and invoices inside transaction (fail-closed)
            $createdInvoiceIds = [];
            $institutionData = $this->getInstitutionData();
            if (!empty($sanitizedAssignments) && $student_id > 0) {
                $feeRes = $feePlanService->saveAssignmentsAndGenerateInvoices(
                    $student_id,
                    $sanitizedAssignments,
                    $userEmail,
                    $institutionData,
                    $studentSessionId,
                    $enrollment_date,
                    true // hasActiveTransaction = true
                );
                if (($feeRes['status'] ?? '') !== 'success') {
                    throw new Exception($feeRes['message'] ?? 'Failed to configure fee package assignments and invoices.');
                }
                $createdInvoiceIds = $feeRes['invoice_ids'] ?? [];
            }

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_ADD", "Added student: $student_name (Roll: $roll_no, User: $gen_username)");
            $this->conn->commit();

            // Deferred notifications: dispatch only AFTER commit has succeeded and admin opted in.
            if ($emailGeneratedInvoices && !empty($createdInvoiceIds)) {
                try {
                    $feePlanService->dispatchInvoiceNotifications($createdInvoiceIds, $institutionData, false);
                } catch (Throwable $t) {
                    error_log("Deferred invoice notification dispatch error for student {$student_id}: " . $t->getMessage());
                }
            }

            $printUrl = null;
            if ($printGeneratedInvoices && !empty($createdInvoiceIds)) {
                $tokens = [];
                $ids = array_values(array_unique(array_map('intval', $createdInvoiceIds)));
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $types = str_repeat('i', count($ids)) . 'i';
                $params = array_merge($ids, [$this->institutionId]);
                $tokStmt = $this->conn->prepare("SELECT token FROM fee_invoices WHERE id IN ($placeholders) AND institution_id = ? ORDER BY id ASC");
                if ($tokStmt) {
                    $tokStmt->bind_param($types, ...$params);
                    $tokStmt->execute();
                    $tokRes = $tokStmt->get_result();
                    while ($tokRow = $tokRes->fetch_assoc()) {
                        if (!empty($tokRow['token'])) {
                            $tokens[] = (string)$tokRow['token'];
                        }
                    }
                    $tokStmt->close();
                }

                if (!empty($tokens)) {
                    require_once __DIR__ . '/url_helpers.php';
                    $printUrl = count($tokens) > 1
                        ? getAppBaseUrl() . 'print-bulk-challans?tokens=' . rawurlencode(implode(',', $tokens))
                        : getAppBaseUrl() . 'print-challan?token=' . rawurlencode($tokens[0]);
                }
            }

            $statusNote = ($initialStatus === 'pending_payment')
                ? ' Required admission and tuition challans generated; admission remains pending payment.'
                : '';
            return [
                'status' => 'success',
                'message' => "Provisional admission created.{$statusNote}",
                'student_id' => $student_id,
                'print_url' => $printUrl,
                'credentials' => [
                    'student_id' => $student_id,
                    'username' => $gen_username,
                    'password' => $initial_password,
                    'roll_no' => $roll_no,
                    'name' => $student_name,
                    'class_name' => $class_name,
                    'section' => $section,
                    'force_password_change' => ($forceChange === 1)
                ]
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if (!empty($uploadedStudentImage)) {
                $uploadedPath = dirname(__DIR__) . '/uploads/student_images/' . basename((string)$uploadedStudentImage);
                if (is_file($uploadedPath)) {
                    @unlink($uploadedPath);
                }
            }
            $msg = $e->getMessage();
            if (
                str_starts_with($msg, 'Program ') ||
                str_starts_with($msg, 'Access Denied:') ||
                str_starts_with($msg, 'An override reason') ||
                str_starts_with($msg, 'Academic session') ||
                str_starts_with($msg, 'Invalid program')
            ) {
                return ['status' => 'error', 'message' => $msg];
            }
            return ['status' => 'error', 'message' => 'Registration failed: ' . $msg];
        }
    }

    /**
     * Update Student Details
     */
    public function updateStudentPhoto(int $studentId, array $file, string $userEmail, ?int $userTechId = null, bool $isRestrictedRole = false): array {
        if ($studentId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid student record.'];
        }
        if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['status' => 'error', 'message' => 'Capture or select a student photo first.'];
        }

        if ($isRestrictedRole) {
            if (!$userTechId) {
                return ['status' => 'error', 'message' => 'Your account is not assigned to a program.'];
            }
            $stmt = $this->conn->prepare('SELECT student_image, name, roll_no FROM students WHERE id = ? AND institution_id = ? AND technology_id = ? LIMIT 1');
            $stmt->bind_param('iii', $studentId, $this->institutionId, $userTechId);
        } else {
            $stmt = $this->conn->prepare('SELECT student_image, name, roll_no FROM students WHERE id = ? AND institution_id = ? LIMIT 1');
            $stmt->bind_param('ii', $studentId, $this->institutionId);
        }
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$student) {
            return ['status' => 'error', 'message' => 'Student record not found or access denied.'];
        }

        $validation = validateImageUploadSecure($file);
        if (!$validation['valid']) {
            return ['status' => 'error', 'message' => $validation['error']];
        }

        $newImage = (string)$validation['filename'];
        $oldImage = (string)($student['student_image'] ?? '');
        try {
            $this->conn->begin_transaction();
            $update = $this->conn->prepare('UPDATE students SET student_image = ? WHERE id = ? AND institution_id = ?');
            $update->bind_param('sii', $newImage, $studentId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) {
                throw new RuntimeException('Unable to update student photo.');
            }
            $update->close();
            logAdminAction($this->conn, $this->institutionId, $userEmail, 'STUDENT_PHOTO_UPDATE', "Updated student photo for ID $studentId: {$student['name']} ({$student['roll_no']})");
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            $this->deleteStudentImageFile($newImage);
            error_log('Student photo update failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to save the student photo. Please try again.'];
        }

        if ($oldImage !== $newImage) {
            $this->deleteStudentImageFile($oldImage);
        }
        return ['status' => 'success', 'message' => 'Student photo saved successfully.', 'filename' => $newImage];
    }

    public function updateStudent(array $postData, array $fileData, array|int|null $userTechnologyScope, bool $isRestrictedRole, string $userEmail, bool $canEditAdmissionForm = true, bool $canEditFinancialContract = true): array {
        $student_id = intval($postData['student_id'] ?? 0);
        if ($student_id <= 0) return ['status' => 'error', 'message' => 'Invalid student record.'];
        if (!$canEditFinancialContract && (array_key_exists('fee_plan_id', $postData) || array_key_exists('fee_plan_assignments', $postData))) {
            return ['status' => 'error', 'message' => 'Fee-plan configuration permission is required to change a student financial contract.'];
        }

        $allowedTechnologyIds = is_array($userTechnologyScope)
            ? $userTechnologyScope
            : ($userTechnologyScope !== null ? [$userTechnologyScope] : []);
        $allowedTechnologyIds = array_values(array_unique(array_filter(
            array_map('intval', $allowedTechnologyIds),
            static fn(int $id): bool => $id > 0
        )));
        if ($isRestrictedRole && !$allowedTechnologyIds) {
            return ['status' => 'error', 'message' => 'Your account is not assigned to a permitted program.'];
        }

        $roll_no = trim($postData['roll_no'] ?? '');
        $student_name = trim($postData['name'] ?? '');
        $father_name = substr(trim($postData['father_name'] ?? ''), 0, 255);
        $father_cnic = substr(trim($postData['father_cnic'] ?? ''), 0, 20);
        $father_profession = substr(trim($postData['father_profession'] ?? ''), 0, 100);
        $religion = substr(trim($postData['religion'] ?? ''), 0, 50);
        $admission_form_no = substr(trim($postData['admission_form_no'] ?? ''), 0, 50);
        $admission_remarks = mb_substr(str_replace("\0", '', trim((string)($postData['admission_remarks'] ?? ''))), 0, 2000);
        $emailWasPosted = array_key_exists('email', $postData);
        $student_email = trim((string)($postData['email'] ?? ''));
        $phone = self::normalizePhoneNumber((string)($postData['phone'] ?? ''));
        $parent_phone = self::normalizePhoneNumber((string)($postData['parent_phone'] ?? ''));
        $parent_email = strtolower(trim((string)($postData['parent_email'] ?? '')));
        $class_name = substr(trim($postData['class_name'] ?? ''), 0, 50);
        $section = trim((string)($postData['section'] ?? ''));
        $shift = trim((string)($postData['shift'] ?? ''));
        $gender = trim($postData['gender'] ?? '');
        $dob = !empty($postData['dob']) ? $postData['dob'] : null;
        $address = trim($postData['address'] ?? '');
        $cnic = substr(trim($postData['cnic'] ?? ''), 0, 20);
        $technology_id = !empty($postData['technology_id']) ? intval($postData['technology_id']) : null;
        $studentSessionId = $this->activeSessionId;
        $postedSessionId = !empty($postData['session_id']) ? (int)$postData['session_id'] : 0;
        if ($postedSessionId > 0 && $this->sessionBelongsToInstitution($postedSessionId)) {
            $studentSessionId = $postedSessionId;
        } elseif ($postedSessionId > 0) {
            return ['status' => 'error', 'message' => 'Selected academic session is not valid for this institution.', 'errors' => ['session_id' => 'Selected academic session is not valid for this institution.']];
        }
        $enrollment_date = !empty($postData['enrollment_date'])
            ? $postData['enrollment_date']
            : (new DateTimeImmutable('today', $this->instTz))->format('Y-m-d');

        if (empty($roll_no) || !preg_match('~^[a-zA-Z0-9 _./-]{1,50}$~D', $roll_no)) {
            return ['status' => 'error', 'message' => 'Use up to 50 letters, digits, spaces or separators (- _ / .) for the roll number.'];
        }
        if (empty($student_name) || mb_strlen($student_name) > 100 || !preg_match('/^[a-zA-Z\s\.\'\-]+$/', $student_name)) {
            return ['status' => 'error', 'message' => 'Valid Student Name required (letters, spaces, dots, hyphens only).'];
        }
        if (strlen($student_email) > 100 || strlen($parent_email) > 255 || strlen($section) > 10) {
            return ['status' => 'error', 'message' => 'Student email or section exceeds the allowed length.'];
        }
        if ($parent_email !== '' && !filter_var($parent_email, FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'error', 'message' => 'Enter a valid parent / guardian email address.', 'errors' => ['parent_email' => 'Enter a valid parent / guardian email address.']];
        }
        if ($gender === '') {
            $gender = null;
        } elseif (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
            return ['status' => 'error', 'message' => 'Invalid gender selected.'];
        }

        // Get current image & username
        $identity = $this->validateIdentityFields(compact('cnic', 'father_cnic', 'dob', 'father_name', 'phone', 'parent_phone'), $student_id);
        if (empty($identity['valid'])) {
            return ['status' => 'error', 'message' => $identity['message'], 'errors' => $identity['errors']];
        }
        $cnic = $identity['values']['cnic'];
        $father_cnic = $identity['values']['father_cnic'];
        $dob = $identity['values']['dob'];
        $father_name = $identity['values']['father_name'];
        $phone = $identity['values']['phone'];
        $parent_phone = $identity['values']['parent_phone'];

        $curr = $this->conn->prepare("SELECT student_image, username, roll_no, old_roll_no, session_id, class_name, section, shift, technology_id, fee_plan_id, admission_form_no, enrollment_date, admission_type, status, email, previous_academic_record_status, ssc_exam_passed, ssc_board, ssc_roll_no, ssc_passing_year, ssc_marks_obtained, ssc_total_marks, ssc_grade, ssc_letter_grade FROM students WHERE id = ? AND institution_id = ?");
        $curr->bind_param("ii", $student_id, $this->institutionId);
        $curr->execute();
        $currData = $curr->get_result()->fetch_assoc();
        $curr->close();
        if (!$currData) return ['status' => 'error', 'message' => 'Student record not found.'];
        if ($isRestrictedRole) {
            $currentTechnologyId = (int)($currData['technology_id'] ?? 0);
            if ($currentTechnologyId <= 0 || !in_array($currentTechnologyId, $allowedTechnologyIds, true)) {
                return ['status' => 'error', 'message' => 'Student record not found or access denied.'];
            }
            if ($technology_id === null) {
                $technology_id = $currentTechnologyId;
            } elseif (!in_array($technology_id, $allowedTechnologyIds, true)) {
                return ['status' => 'error', 'message' => 'Selected technology/program is outside your permitted scope.'];
            }
        }
        if (!$emailWasPosted) {
            $student_email = trim((string)($currData['email'] ?? ''));
        }

        $postedAdmissionId = (int)($postData['admission_id'] ?? 0);
        require_once __DIR__ . '/LifecycleFeature.php';
        $currentAdmission = null;
        if (LifecycleFeature::isAvailable($this->conn)) {
            $currentAdmissionStmt = $this->conn->prepare("
                SELECT id, concession_type, status, academic_session_id, technology_id, department_id,
                       class_name, section, shift, roll_number
                FROM student_admissions
                WHERE institution_id = ? AND student_id = ?
                  AND status IN ('active', 'pending_payment', 'pending_confirmation')
                ORDER BY id DESC
                LIMIT 1
            ");
            if (!$currentAdmissionStmt) {
                return ['status' => 'error', 'message' => 'Unable to verify the current admission record.'];
            }
            $currentAdmissionStmt->bind_param('ii', $this->institutionId, $student_id);
            if (!$currentAdmissionStmt->execute()) {
                $currentAdmissionStmt->close();
                return ['status' => 'error', 'message' => 'Unable to verify the current admission record.'];
            }
            $currentAdmission = $currentAdmissionStmt->get_result()->fetch_assoc() ?: null;
            $currentAdmissionStmt->close();
            if ($postedAdmissionId > 0) {
                $currentAdmissionId = (int)($currentAdmission['id'] ?? 0);
                if ($currentAdmissionId === 0 || $postedAdmissionId !== $currentAdmissionId) {
                    return ['status' => 'error', 'message' => 'Historical admission records are read-only. Open the current session to edit this student.'];
                }
            }
            if (array_key_exists('concession_type', $postData)) {
                $postedConcession = trim((string)$postData['concession_type']);
                $storedConcession = trim((string)($currentAdmission['concession_type'] ?? 'None')) ?: 'None';
                if ($postedConcession === 'Re - Adm') $postedConcession = 'Re-Adm';
                if ($postedConcession !== $storedConcession) {
                    return ['status' => 'error', 'message' => 'Approved concessions cannot be changed from Edit Student. Use the concession request and approval workflow.'];
                }
                unset($postData['concession_type']);
            }
        }
        $targetAdmissionId = (int)($currentAdmission['id'] ?? 0);
        $isProvisional = empty($currData['username'])
            && in_array((string)($currData['status'] ?? ''), ['pending_payment', 'pending_confirmation'], true);
        $regeneratePlacementRoll = $isProvisional
            && (string)($currData['status'] ?? '') === 'pending_confirmation'
            && (
                $studentSessionId !== (int)($currData['session_id'] ?? 0)
                || $technology_id !== (!empty($currData['technology_id']) ? (int)$currData['technology_id'] : null)
                || $class_name !== (string)($currData['class_name'] ?? '')
                || $section !== (string)($currData['section'] ?? '')
                || $shift !== (string)($currData['shift'] ?? '')
            );

        $emailAvailability = $this->checkPortalEmailAvailability($student_email, $student_id);
        if (empty($emailAvailability['available'])) {
            return [
                'status' => 'error',
                'message' => (string)($emailAvailability['message'] ?? 'Student email is not available.'),
            ];
        }

        $fee_plan_id = !empty($currData['fee_plan_id']) ? (int)$currData['fee_plan_id'] : null;

        if ($isProvisional) {
            $roll_no = (string)$currData['roll_no'];
            foreach (['fee_plan_id', 'fee_plan_assignments', 'concession_type'] as $field) {
                unset($postData[$field]);
            }
        }

        if (!$canEditAdmissionForm) {
            $roll_no = (string)($currData['roll_no'] ?? $roll_no);
            $studentSessionId = !empty($currData['session_id']) ? (int)$currData['session_id'] : $studentSessionId;
            $class_name = (string)($currData['class_name'] ?? $class_name);
            $section = (string)($currData['section'] ?? $section);
            $shift = (string)($currData['shift'] ?? $shift);
            $technology_id = !empty($currData['technology_id']) ? (int)$currData['technology_id'] : null;
            $enrollment_date = !empty($currData['enrollment_date']) ? (string)$currData['enrollment_date'] : $enrollment_date;
            foreach (['fee_plan_id', 'fee_plan_assignments', 'concession_type'] as $field) {
                unset($postData[$field]);
            }
        }

        $placementChanged = $studentSessionId !== (int)($currData['session_id'] ?? 0)
            || $technology_id !== (!empty($currData['technology_id']) ? (int)$currData['technology_id'] : null)
            || $class_name !== (string)($currData['class_name'] ?? '')
            || $section !== (string)($currData['section'] ?? '')
            || $shift !== (string)($currData['shift'] ?? '');
        if (($currentAdmission['status'] ?? '') === 'active') {
            $activePlacementChanged = $studentSessionId !== (int)($currentAdmission['academic_session_id'] ?? 0)
                || $technology_id !== (!empty($currentAdmission['technology_id']) ? (int)$currentAdmission['technology_id'] : null)
                || $class_name !== (string)($currentAdmission['class_name'] ?? '')
                || $section !== (string)($currentAdmission['section'] ?? '')
                || $shift !== (string)($currentAdmission['shift'] ?? '')
                || $roll_no !== (string)($currentAdmission['roll_number'] ?? '');
            if ($activePlacementChanged) {
                return [
                    'status' => 'error',
                    'message' => 'Active admission placement and roll number cannot be changed from Edit Student. Use Admission Lifecycle for transfer, promotion, readmission, or roll correction.',
                    'errors' => ['placement' => 'Use the controlled Admission Lifecycle workflow for this change.'],
                ];
            }
        }
        $validatedPlacement = null;
        if ($canEditAdmissionForm && $placementChanged) {
            $currentAdmissionType = (string)($currData['admission_type'] ?? 'regular');
            $validationAdmissionType = in_array($currentAdmissionType, AdmissionPlacementValidationService::ADMISSION_TYPES, true)
                ? $currentAdmissionType
                : 'regular';
            $placementResult = (new AdmissionPlacementValidationService($this->conn, $this->institutionId))->validate([
                'session_id' => $studentSessionId,
                'technology_id' => $technology_id,
                'class_name' => $class_name,
                'section' => $section,
                'shift' => $shift,
                'admission_type' => $validationAdmissionType,
            ]);
            if (empty($placementResult['valid'])) {
                return ['status' => 'error', 'message' => $placementResult['message'], 'errors' => $placementResult['errors']];
            }
            $validatedPlacement = $placementResult['placement'];
            $studentSessionId = (int)$validatedPlacement['session_id'];
            $technology_id = (int)$validatedPlacement['technology_id'];
            $class_name = (string)$validatedPlacement['class_name'];
            $section = (string)$validatedPlacement['section'];
            $shift = (string)$validatedPlacement['shift'];
        }

        $classService = new AcademicClassService($this->conn, $this->institutionId);
        $classResolution = $classService->resolveForWrite($class_name);
        if (!$classResolution['valid']) {
            return ['status' => 'error', 'message' => $classResolution['message']];
        }
        $class_name = $classResolution['class_name'];
        $sectionResolution = $classService->resolveSectionForWrite($class_name, $section);
        if (!$sectionResolution['valid']) {
            return ['status' => 'error', 'message' => $sectionResolution['message'], 'available_sections' => $sectionResolution['available_sections']];
        }
        $section = $sectionResolution['section'];

        // An existing admission can have a department without a program mapping.
        $department_id = $technology_id
            ? $this->technologyDepartmentId($technology_id)
            : ($currentAdmission['department_id'] ?? null);
        if ($technology_id && $department_id === null) {
            return ['status' => 'error', 'message' => 'Selected technology/program is not valid for this institution.'];
        }

        $feePlanService = new StudentFeePlanService($this->conn, $this->institutionId, $studentSessionId, $this->instTz);
        $rawAssignments = $postData['fee_plan_assignments'] ?? null;
        $legacyPlanId = !empty($postData['fee_plan_id']) ? intval($postData['fee_plan_id']) : null;
        $assignments = $feePlanService->normalizeAssignments($rawAssignments, $legacyPlanId);
        $existingFeeAssignments = $feePlanService->getStudentAssignments($student_id, $studentSessionId);
        $initializeFeeContract = empty($existingFeeAssignments) && !empty($assignments);

        // updateStudentAssignments() performs the authoritative edit validation.
        // Do not normalize an existing custom schedule a second time here: doing so
        // makes an unchanged invoice-backed contract look like a financial edit.
        $sanitizedAssignments = $assignments;
        if ($initializeFeeContract) {
            $initialValidation = $feePlanService->validateAssignments(
                $assignments,
                $studentSessionId,
                $department_id,
                $technology_id,
                $class_name
            );
            if (empty($initialValidation['valid'])) {
                return ['status' => 'error', 'message' => $initialValidation['message'] ?? 'Invalid fee-package assignment.'];
            }
            $sanitizedAssignments = $initialValidation['assignments'];
            foreach ($sanitizedAssignments as $assignment) {
                if (strtolower((string)($assignment['plan_type'] ?? '')) === 'scholarship') {
                    return ['status' => 'error', 'message' => 'Assign the regular tuition package and use the approved concession policy instead of a scholarship package.'];
                }
            }
        }
        $fee_plan_id = ($canEditAdmissionForm && $canEditFinancialContract && !$isProvisional) ? $feePlanService->pickPrimaryPlanId($sanitizedAssignments) : $fee_plan_id;

        // Check duplicate roll after context-sensitive preservation.
        $chk = $this->conn->prepare("SELECT id, student_image, username FROM students WHERE roll_no = ? AND institution_id = ? AND id != ?");
        $chk->bind_param("sii", $roll_no, $this->institutionId, $student_id);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $chk->close();
            return ['status' => 'error', 'message' => "Another student already has Roll No '$roll_no'."];
        }
        $chk->close();

        $student_image = $currData['student_image'];
        $username = $currData['username'];
        if ($shift === '') {
            $shift = trim((string)($currData['shift'] ?? 'Morning'));
        }
        if ($shift !== ($currData['shift'] ?? '') && !in_array($shift, AcademicShiftService::names($this->conn, $this->institutionId), true)) {
            return ['status' => 'error', 'message' => 'Select an active shift.'];
        }

        if (!$canEditAdmissionForm) {
            $admission_form_no = substr(trim((string)($currData['admission_form_no'] ?? '')), 0, 50);
            foreach (array_merge(['previous_academic_record_status', 'skip_previous_academic'], $this->admissionFormProtectedFields()) as $field) {
                unset($postData[$field]);
            }
        }
        $uploadedStudentImage = null;

        if (!empty($fileData['student_image']['name']) && $fileData['student_image']['error'] === UPLOAD_ERR_OK) {
            $imgValidation = validateImageUploadSecure($fileData['student_image']);
            if (!$imgValidation['valid']) {
                return ['status' => 'error', 'message' => $imgValidation['error']];
            }
            $student_image = $imgValidation['filename'];
            $uploadedStudentImage = $student_image;
        }

        $academicRecordChanged = $this->hasPreviousAcademicRecordChanges($postData, $currData);
        $isAdmissionFormSubmission = $this->hasAdmissionFormFieldInput($postData) || array_key_exists('previous_academic_record_status', $postData);
        if ($isAdmissionFormSubmission && $academicRecordChanged) {
            $academicValidation = $this->validatePreviousAcademicRecordStatus($postData, "Previous academic record cannot be marked complete unless the required fields are filled. Please provide academic details or mark as pending.");
            if ($academicValidation !== null) {
                return $academicValidation;
            }
        }
        if ($canEditAdmissionForm && $isAdmissionFormSubmission) {
            foreach ($this->requiredPreviousAcademicRecordFields() as $field) {
                if (!array_key_exists($field, $postData)) {
                    $postData[$field] = $currData[$field] ?? '';
                }
            }
        }

        $sscPassingYear = trim((string)($postData['ssc_passing_year'] ?? ''));
        if ($sscPassingYear !== '') {
            $currentYear = (int)date('Y');
            if (!preg_match('/^\d{4}$/', $sscPassingYear) || (int)$sscPassingYear < 1950 || (int)$sscPassingYear > ($currentYear + 1)) {
                return ['status' => 'error', 'message' => 'Passing year must be a 4-digit valid year (e.g. 2024).'];
            }
        }

        $sscMarksObt = trim((string)($postData['ssc_marks_obtained'] ?? ''));
        $sscMarksTot = trim((string)($postData['ssc_total_marks'] ?? ''));
        if ($sscMarksObt !== '') {
            if (!is_numeric($sscMarksObt) || (float)$sscMarksObt < 0) {
                return ['status' => 'error', 'message' => 'Marks obtained must be a positive number.'];
            }
        }
        if ($sscMarksTot !== '') {
            if (!is_numeric($sscMarksTot) || (float)$sscMarksTot <= 0) {
                return ['status' => 'error', 'message' => 'Total marks must be a positive number.'];
            }
        }
        if ($sscMarksObt !== '' && $sscMarksTot !== '') {
            if ((float)$sscMarksObt > (float)$sscMarksTot) {
                return ['status' => 'error', 'message' => 'Marks obtained cannot exceed total marks.'];
            }
        }

        $this->conn->begin_transaction();
        try {
            if ($validatedPlacement !== null) {
                (new AdmissionPlacementValidationService($this->conn, $this->institutionId))->assertCapacity(
                    $validatedPlacement,
                    !empty($postData['override_quota']),
                    trim((string)($postData['override_quota_reason'] ?? ($postData['reason'] ?? ''))),
                    $userEmail,
                    $student_id
                );
            }
            if ($targetAdmissionId > 0) {
                $admissionLock = $this->conn->prepare("SELECT id FROM student_admissions WHERE id = ? AND institution_id = ? AND student_id = ? AND status IN ('active', 'pending_payment', 'pending_confirmation') FOR UPDATE");
                if (!$admissionLock) throw new RuntimeException('Unable to prepare the current admission lock.');
                $admissionLock->bind_param('iii', $targetAdmissionId, $this->institutionId, $student_id);
                if (!$admissionLock->execute() || !$admissionLock->get_result()->fetch_assoc()) {
                    $admissionLock->close();
                    throw new DomainException('The current admission changed before the student update could be saved. Reload and try again.');
                }
                $admissionLock->close();
            }
            $previousRoll = (string)($currData['roll_no'] ?? '');
            $old_roll_no = (string)($currData['old_roll_no'] ?? '');
            if ($regeneratePlacementRoll) {
                $rollResult = (new RollNumberService($this->conn, $this->institutionId))->generateRollNumber([
                    'technology_id' => (int)$technology_id,
                    'class_name' => $class_name,
                    'section' => $section,
                    'session_id' => $studentSessionId,
                    'shift' => $shift,
                    'admission_type' => (string)($currData['admission_type'] ?? 'regular'),
                ], null, true);
                if (empty($rollResult['success'])) {
                    throw new DomainException($rollResult['message'] ?? 'Unable to generate the updated roll number.');
                }
                $roll_no = (string)$rollResult['roll_no'];
                $old_roll_no = (string)($rollResult['old_roll_no'] ?? '');
            }

            $currFormNo = substr(trim((string)($this->getStudentAdmissionFormNo($student_id) ?? '')), 0, 50);
            $admissionVoucher = null;
            if ($admission_form_no !== '' && $admission_form_no !== $currFormNo) {
                $voucherCheck = $this->validateAdmissionFormVoucher($admission_form_no, $student_id, true);
                if (($voucherCheck['status'] ?? '') !== 'success') {
                    throw new DomainException($voucherCheck['message'] ?? 'Admission form voucher is not valid.');
                }
                $admissionVoucher = $voucherCheck['voucher'];
            }

            $sql = "UPDATE students SET name=?, father_name=?, father_cnic=?, father_profession=?, religion=?, admission_form_no=?, session_id=?, email=?, phone=?, parent_phone=?, parent_email=?, class_name=?, section=?, roll_no=?, old_roll_no=?, gender=?, dob=?, address=?, cnic=?, department_id=?, technology_id=?, shift=?, fee_plan_id=?, enrollment_date=?, student_image=? WHERE id=? AND institution_id=?";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("ssssssissssssssssssiisissii",
                $student_name, $father_name, $father_cnic, $father_profession, $religion, $admission_form_no,
                $studentSessionId, $student_email, $phone, $parent_phone, $parent_email, $class_name, $section, $roll_no, $old_roll_no, $gender, $dob, $address, $cnic,
                $department_id, $technology_id, $shift, $fee_plan_id, $enrollment_date, $student_image, $student_id, $this->institutionId
            );
            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }
            $stmt->close();

            if ($this->hasAdmissionFormFieldInput($postData)) {
                $this->saveAdmissionFormFields($student_id, $this->normalizeAdmissionFormFields($postData));
            }

            if ($currFormNo !== $admission_form_no) {
                if ($currFormNo !== '') {
                    $this->unlinkAdmissionFormVoucher($currFormNo, $student_id);
                }
                if ($admissionVoucher) {
                    $this->linkAdmissionFormVoucher((int)$admissionVoucher['id'], $student_id, $technology_id, null);
                }
            } elseif ($admissionVoucher && empty($admissionVoucher['student_id'])) {
                $this->linkAdmissionFormVoucher((int)$admissionVoucher['id'], $student_id, $technology_id, null);
            }

            if (!$isProvisional && !$this->syncUserAccountInfo($username, $roll_no, ['name' => $student_name, 'email' => $student_email !== '' ? $student_email : null])) {
                throw new Exception('Unable to synchronize the student login account.');
            }

            if (!$isProvisional && (isset($postData['fee_plan_assignments']) || isset($postData['fee_plan_id']))) {
                $syncRes = $initializeFeeContract
                    ? $feePlanService->saveAssignmentsAndGenerateInvoices(
                        $student_id,
                        $sanitizedAssignments,
                        $userEmail,
                        $this->getInstitutionData(),
                        $studentSessionId,
                        $enrollment_date,
                        true
                    )
                    : $feePlanService->updateStudentAssignments(
                        $student_id,
                        $sanitizedAssignments,
                        $userEmail,
                        $studentSessionId,
                        true, // hasActiveTransaction = true
                        $targetAdmissionId
                    );
                if (($syncRes['status'] ?? '') !== 'success') {
                    throw new DomainException($syncRes['message'] ?? 'Failed to update student fee package assignments.');
                }
            }

            require_once(__DIR__ . '/LifecycleFeature.php');
            if (LifecycleFeature::isAvailable($this->conn) && $targetAdmissionId > 0) {
                $currentClassResolution = (new AcademicClassService($this->conn, $this->institutionId))->resolveForWrite($class_name);
                if (!$currentClassResolution['valid']) {
                    throw new DomainException($currentClassResolution['message']);
                }
                $academicClassId = $currentClassResolution['academic_class_id'];
                $updAdmForm = $this->conn->prepare("
                    UPDATE student_admissions
                    SET admission_form_no = ?, roll_number = ?, academic_class_id = ?, class_name = ?, section = ?, shift = ?, department_id = ?, technology_id = ?, academic_session_id = ?, remarks = IF(?, ?, remarks), updated_at = NOW()
                    WHERE id = ? AND institution_id = ? AND student_id = ?
                      AND status IN ('active', 'pending_payment', 'pending_confirmation')
                ");
                if (!$updAdmForm) throw new RuntimeException('Unable to prepare the admission update.');
                $canUpdateAdmissionRemarks = $canEditAdmissionForm ? 1 : 0;
                $updAdmForm->bind_param("ssisssiiiisiii", $admission_form_no, $roll_no, $academicClassId, $class_name, $section, $shift, $department_id, $technology_id, $studentSessionId, $canUpdateAdmissionRemarks, $admission_remarks, $targetAdmissionId, $this->institutionId, $student_id);
                if (!$updAdmForm->execute()) {
                    $error = $updAdmForm->error;
                    $updAdmForm->close();
                    throw new RuntimeException('Unable to update the current admission. ' . $error);
                }
                if ($updAdmForm->affected_rows !== 1) {
                    $unchanged = $this->conn->prepare("SELECT id FROM student_admissions WHERE id = ? AND institution_id = ? AND student_id = ? AND status IN ('active', 'pending_payment', 'pending_confirmation') LIMIT 1");
                    if (!$unchanged) {
                        $updAdmForm->close();
                        throw new RuntimeException('Unable to verify the unchanged admission update.');
                    }
                    $unchanged->bind_param('iii', $targetAdmissionId, $this->institutionId, $student_id);
                    if (!$unchanged->execute() || !$unchanged->get_result()->fetch_assoc()) {
                        $unchanged->close();
                        $updAdmForm->close();
                        throw new RuntimeException('The current admission was not updated.');
                    }
                    $unchanged->close();
                }
                $updAdmForm->close();

                if ($regeneratePlacementRoll && $previousRoll !== $roll_no) {
                    if (($currentAdmission['status'] ?? '') !== 'pending_confirmation') {
                        throw new DomainException('Unable to locate the pending admission for roll assignment.');
                    }
                    $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
                    $rollHistory = $this->conn->prepare("
                        INSERT INTO student_admission_roll_history (
                            institution_id, student_id, admission_id, old_roll_number, new_roll_number,
                            change_type, effective_date, reason, remarks, changed_by_user_id
                        ) VALUES (?, ?, ?, ?, ?, 'placement_change', ?,
                            'Roll regenerated after admission placement update',
                            'Session, technology, class, section, or shift changed before final confirmation', NULL)
                    ");
                    $rollHistory->bind_param('iiisss', $this->institutionId, $student_id, $targetAdmissionId, $previousRoll, $roll_no, $today);
                    if (!$rollHistory->execute()) {
                        throw new Exception('Unable to record the updated roll assignment.');
                    }
                    $rollHistory->close();
                }
            }

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_UPDATE", "Updated student ID $student_id: $student_name ($roll_no)");
            $this->conn->commit();

            if (!empty($uploadedStudentImage) && (string)($currData['student_image'] ?? '') !== $uploadedStudentImage) {
                $this->deleteStudentImageFile((string)($currData['student_image'] ?? ''));
            }

            return ['status' => 'success', 'message' => 'Student updated successfully!'];
        } catch (DomainException $e) {
            $this->conn->rollback();
            if (!empty($uploadedStudentImage)) {
                $uploadedPath = dirname(__DIR__) . '/uploads/student_images/' . basename((string)$uploadedStudentImage);
                if (is_file($uploadedPath)) {
                    @unlink($uploadedPath);
                }
            }
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if (!empty($uploadedStudentImage)) {
                $uploadedPath = dirname(__DIR__) . '/uploads/student_images/' . basename((string)$uploadedStudentImage);
                if (is_file($uploadedPath)) {
                    @unlink($uploadedPath);
                }
            }
            error_log('Student update failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to update the student. Please try again or contact an administrator.'];
        }
    }

    private function deleteStudentImageFile(string $filename): void {
        $basename = basename(trim($filename));
        if (!preg_match('/^student_\d{8}_\d{6}_[a-f0-9]{12}\.[a-z0-9]+$/i', $basename)) {
            return;
        }
        $path = dirname(__DIR__) . '/uploads/student_images/' . $basename;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function normalizeAdmissionFormFields(array $postData): array {
        $acadStatus = strtolower(trim((string)($postData['previous_academic_record_status'] ?? '')));
        if (!empty($postData['skip_previous_academic'])) {
            $acadStatus = 'pending';
        }
        if (!in_array($acadStatus, ['complete', 'pending'], true)) {
            $acadStatus = 'complete';
        }
        return [
            'nationality' => substr(trim((string)($postData['nationality'] ?? '')), 0, 50),
            'place_of_birth' => substr(trim((string)($postData['place_of_birth'] ?? '')), 0, 100),
            'permanent_address' => trim((string)($postData['permanent_address'] ?? '')),
            'domicile_province' => substr(trim((string)($postData['domicile_province'] ?? '')), 0, 100),
            'domicile_city' => substr(trim((string)($postData['domicile_city'] ?? '')), 0, 100),
            'domicile_district' => substr(trim((string)($postData['domicile_district'] ?? '')), 0, 100),
            'domicile_town' => substr(trim((string)($postData['domicile_town'] ?? '')), 0, 100),
            'ssc_exam_passed' => substr(trim((string)($postData['ssc_exam_passed'] ?? '')), 0, 50),
            'ssc_board' => substr(trim((string)($postData['ssc_board'] ?? '')), 0, 100),
            'ssc_roll_no' => substr(trim((string)($postData['ssc_roll_no'] ?? '')), 0, 50),
            'ssc_passing_year' => substr(trim((string)($postData['ssc_passing_year'] ?? '')), 0, 10),
            'ssc_marks_obtained' => substr(trim((string)($postData['ssc_marks_obtained'] ?? '')), 0, 20),
            'ssc_total_marks' => substr(trim((string)($postData['ssc_total_marks'] ?? '')), 0, 20),
            'ssc_grade' => substr(trim((string)($postData['ssc_grade'] ?? '')), 0, 50),
            'ssc_letter_grade' => $this->normalizePreviousAcademicGrade($postData['ssc_letter_grade'] ?? ''),
            'previous_academic_record_status' => $acadStatus,
            'docs_provisional_certificate' => !empty($postData['docs_provisional_certificate']) ? 1 : 0,
            'docs_marks_sheet' => !empty($postData['docs_marks_sheet']) ? 1 : 0,
            'docs_photographs' => !empty($postData['docs_photographs']) ? 1 : 0,
            'docs_cnic_bform' => !empty($postData['docs_cnic_bform']) ? 1 : 0,
            'docs_migration_certificate' => !empty($postData['docs_migration_certificate']) ? 1 : 0,
        ];
    }

    private function normalizePreviousAcademicGrade($value): string {
        $grade = strtoupper(trim((string)$value));
        $allowed = ['A++', 'A+', 'A', 'B+', 'B', 'C+', 'C', 'D+', 'D', 'E', 'F', 'U'];
        return in_array($grade, $allowed, true) ? $grade : '';
    }

    private function validatePreviousAcademicRecordStatus(array $postData, string $message): ?array {
        $acadStatusInput = strtolower(trim((string)($postData['previous_academic_record_status'] ?? '')));
        $isSkippedPending = (!empty($postData['skip_previous_academic']) || $acadStatusInput === 'pending');
        if ($isSkippedPending) {
            return null;
        }

        $grade = trim((string)($postData['ssc_letter_grade'] ?? ''));
        if ($grade !== '' && $this->normalizePreviousAcademicGrade($grade) === '') {
            return ['status' => 'error', 'message' => 'Please select a valid previous academic grade.'];
        }

        foreach ($this->requiredPreviousAcademicRecordFields() as $field) {
            if (trim((string)($postData[$field] ?? '')) === '') {
                return ['status' => 'error', 'message' => $message];
            }
        }

        return null;
    }

    private function requiredPreviousAcademicRecordFields(): array {
        return [
            'ssc_exam_passed',
            'ssc_board',
            'ssc_roll_no',
            'ssc_passing_year',
            'ssc_marks_obtained',
            'ssc_total_marks',
            'ssc_grade',
            'ssc_letter_grade',
        ];
    }

    private function hasPreviousAcademicRecordChanges(array $postData, array $current): bool {
        foreach ($this->requiredPreviousAcademicRecordFields() as $field) {
            if (array_key_exists($field, $postData)
                && trim((string)$postData[$field]) !== trim((string)($current[$field] ?? ''))) {
                return true;
            }
        }

        $postedStatus = !empty($postData['skip_previous_academic'])
            ? 'pending'
            : strtolower(trim((string)($postData['previous_academic_record_status'] ?? '')));
        $currentStatus = strtolower(trim((string)($current['previous_academic_record_status'] ?? ''))) ?: 'complete';
        return $postedStatus !== '' && $postedStatus !== $currentStatus;
    }

    private function admissionFormProtectedFields(): array {
        return [
            'nationality', 'place_of_birth', 'permanent_address',
            'domicile_province', 'domicile_city', 'domicile_district', 'domicile_town',
            'ssc_exam_passed', 'ssc_board', 'ssc_roll_no', 'ssc_passing_year',
            'ssc_marks_obtained', 'ssc_total_marks', 'ssc_grade', 'ssc_letter_grade',
            'docs_provisional_certificate', 'docs_marks_sheet', 'docs_photographs',
            'docs_cnic_bform', 'docs_migration_certificate',
        ];
    }

    private function hasAdmissionFormFieldInput(array $postData): bool {
        foreach (array_merge($this->admissionFormProtectedFields(), ['previous_academic_record_status', 'skip_previous_academic']) as $field) {
            if (array_key_exists($field, $postData)) {
                return true;
            }
        }
        return false;
    }

    private function saveAdmissionFormFields(int $studentId, array $fields): void {
        $stmt = $this->conn->prepare("
            UPDATE students SET
                nationality = ?, place_of_birth = ?, permanent_address = ?,
                domicile_province = ?, domicile_city = ?, domicile_district = ?, domicile_town = ?,
                ssc_exam_passed = ?, ssc_board = ?, ssc_roll_no = ?, ssc_passing_year = ?,
                ssc_marks_obtained = ?, ssc_total_marks = ?, ssc_grade = ?, ssc_letter_grade = ?,
                previous_academic_record_status = ?,
                docs_provisional_certificate = ?, docs_marks_sheet = ?, docs_photographs = ?,
                docs_cnic_bform = ?, docs_migration_certificate = ?
            WHERE id = ? AND institution_id = ?
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare admission form fields: ' . $this->conn->error);
        }
        $stmt->bind_param(
            "ssssssssssssssssiiiiiii",
            $fields['nationality'],
            $fields['place_of_birth'],
            $fields['permanent_address'],
            $fields['domicile_province'],
            $fields['domicile_city'],
            $fields['domicile_district'],
            $fields['domicile_town'],
            $fields['ssc_exam_passed'],
            $fields['ssc_board'],
            $fields['ssc_roll_no'],
            $fields['ssc_passing_year'],
            $fields['ssc_marks_obtained'],
            $fields['ssc_total_marks'],
            $fields['ssc_grade'],
            $fields['ssc_letter_grade'],
            $fields['previous_academic_record_status'],
            $fields['docs_provisional_certificate'],
            $fields['docs_marks_sheet'],
            $fields['docs_photographs'],
            $fields['docs_cnic_bform'],
            $fields['docs_migration_certificate'],
            $studentId,
            $this->institutionId
        );
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to save admission form fields: ' . $err);
        }
        $stmt->close();
    }

    private function sessionBelongsToInstitution(int $sessionId): bool {
        if ($sessionId <= 0) {
            return false;
        }
        $stmt = $this->conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("ii", $sessionId, $this->institutionId);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $exists;
    }

    private function technologyBelongsToInstitution(int $technologyId): bool {
        return $this->technologyDepartmentId($technologyId) !== null;
    }

    private function technologyDepartmentId(int $technologyId): ?int {
        if ($technologyId <= 0) {
            return null;
        }
        $stmt = $this->conn->prepare("
            SELECT t.dept_id
            FROM technologies t
            INNER JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL
            WHERE t.id = ? AND d.institution_id = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ii", $technologyId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int)$row['dept_id'] : null;
    }

    private function validateAdmissionFormVoucher(string $voucherNo, ?int $currentStudentId = null, bool $requirePaid = true): array {
        $voucherNo = substr(trim($voucherNo), 0, 50);
        if ($voucherNo === '') {
            return ['status' => 'success', 'voucher' => null];
        }

        $stmt = $this->conn->prepare("
            SELECT id, voucher_no, status, student_id, candidate_name, father_name, phone, technology_id, session_id, amount, paid_amount
            FROM admission_form_vouchers
            WHERE institution_id = ? AND voucher_no = ?
            LIMIT 1
            FOR UPDATE
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to validate admission form voucher: ' . $this->conn->error);
        }
        $stmt->bind_param("is", $this->institutionId, $voucherNo);
        $stmt->execute();
        $voucher = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$voucher) {
            return ['status' => 'error', 'message' => "Admission/Form No {$voucherNo} was not found in Form Vouchers."];
        }

        $status = strtolower((string)($voucher['status'] ?? ''));
        if ($status === 'cancelled') {
            return ['status' => 'error', 'message' => "Admission/Form No {$voucherNo} is cancelled."];
        }
        if ($requirePaid && $status !== 'paid') {
            return ['status' => 'error', 'message' => "Admission/Form No {$voucherNo} is not paid yet."];
        }

        $linkedStudentId = (int)($voucher['student_id'] ?? 0);
        if ($linkedStudentId > 0 && $linkedStudentId !== (int)$currentStudentId) {
            return ['status' => 'error', 'message' => "Admission/Form No {$voucherNo} is already linked to another student."];
        }

        return ['status' => 'success', 'voucher' => $voucher];
    }

    private function linkAdmissionFormVoucher(int $voucherId, int $studentId, ?int $technologyId = null, ?int $sessionId = null): void {
        $setParts = ['student_id = ?', "workflow_status = 'provisional'", 'waitlisted_at = NULL'];
        $types = 'i';
        $params = [$studentId];
        if ($technologyId !== null) {
            $setParts[] = 'technology_id = ?';
            $types .= 'i';
            $params[] = $technologyId;
        }
        if ($sessionId !== null) {
            $setParts[] = 'session_id = ?';
            $types .= 'i';
            $params[] = $sessionId;
        }
        $setParts[] = 'updated_at = CURRENT_TIMESTAMP';
        $types .= 'iii';
        $params[] = $voucherId;
        $params[] = $this->institutionId;
        $params[] = $studentId;

        $stmt = $this->conn->prepare("
            UPDATE admission_form_vouchers
            SET " . implode(', ', $setParts) . "
            WHERE id = ? AND institution_id = ? AND (student_id IS NULL OR student_id = ?)
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to link admission form voucher: ' . $this->conn->error);
        }
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to link admission form voucher: ' . $err);
        }
        if ($stmt->affected_rows < 1) {
            $stmt->close();
            $check = $this->conn->prepare("SELECT student_id FROM admission_form_vouchers WHERE id = ? AND institution_id = ? LIMIT 1");
            if ($check) {
                $check->bind_param("ii", $voucherId, $this->institutionId);
                $check->execute();
                $linkedId = (int)($check->get_result()->fetch_assoc()['student_id'] ?? 0);
                $check->close();
                if ($linkedId === $studentId) {
                    return;
                }
            }
            throw new RuntimeException('Admission form voucher is already linked to another student.');
        }
        $stmt->close();
    }

    private function unlinkAdmissionFormVoucher(string $voucherNo, int $studentId): void {
        $voucherNo = substr(trim($voucherNo), 0, 50);
        if ($voucherNo === '') {
            return;
        }

        $stmt = $this->conn->prepare("
            UPDATE admission_form_vouchers
            SET student_id = NULL, updated_at = CURRENT_TIMESTAMP
            WHERE institution_id = ? AND voucher_no = ? AND student_id = ?
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to unlink admission form voucher: ' . $this->conn->error);
        }
        $stmt->bind_param("isi", $this->institutionId, $voucherNo, $studentId);
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to unlink admission form voucher: ' . $err);
        }
        $stmt->close();
    }

    private function getStudentAdmissionFormNo(int $studentId): ?string {
        $stmt = $this->conn->prepare("SELECT admission_form_no FROM students WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$stmt) {
            throw new RuntimeException('Unable to read current admission form no: ' . $this->conn->error);
        }
        $stmt->bind_param("ii", $studentId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (string)($row['admission_form_no'] ?? '') : null;
    }

    /**
     * Retrieves current institution details (fail-safe)
     */
    private function getInstitutionData(): array {
        $stmt = $this->conn->prepare("SELECT id, institution_name, email, phone, currency_symbol FROM institutions WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $this->institutionId);
            $stmt->execute();
            $data = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($data) {
                return $data;
            }
        }
        return ['institution_name' => 'ScholarAIMS'];
    }

    /**
     * Retrieve active fee plan assignments for a student
     */
    public function getStudentFeePlanAssignments(int $studentId, array $allowedTechnologyIds = [], bool $restricted = false): array {
        $access = $this->assertStudentAccess($studentId, $allowedTechnologyIds, $restricted);
        if (($access['status'] ?? '') !== 'success') return $access;
        $feePlanService = new StudentFeePlanService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
        return $feePlanService->getStudentAssignments($studentId);
    }

    /**
     * Return the current contract together with only the fee packages that are
     * eligible for the student's authoritative admission context.
     */
    public function getStudentFeePlanEditorData(int $studentId, array $allowedTechnologyIds = [], bool $restricted = false): array {
        $access = $this->assertStudentAccess($studentId, $allowedTechnologyIds, $restricted);
        if (($access['status'] ?? '') !== 'success') return $access;

        $feePlanService = new StudentFeePlanService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
        $assignments = $feePlanService->getStudentAssignments($studentId);

        $preferredSessionId = max(0, (int)($this->activeSessionId ?? 0));
        $contextStmt = $this->conn->prepare("SELECT sa.id AS admission_id, sa.academic_session_id AS session_id,
                    sa.department_id, sa.technology_id, sa.class_name,
                    COALESCE(ac.academic_year_no, (
                        SELECT ac2.academic_year_no
                        FROM academic_classes ac2
                        WHERE ac2.institution_id = sa.institution_id
                          AND ac2.class_name = sa.class_name
                          AND ac2.is_active = 1
                        ORDER BY ac2.id DESC LIMIT 1
                    )) AS academic_year_no
                FROM student_admissions sa
                LEFT JOIN academic_classes ac
                  ON ac.id = sa.academic_class_id
                 AND ac.institution_id = sa.institution_id
                WHERE sa.institution_id = ? AND sa.student_id = ?
                  AND sa.status IN ('active','pending_confirmation','pending_payment')
                ORDER BY (sa.academic_session_id = ?) DESC,
                         FIELD(sa.status, 'active','pending_confirmation','pending_payment'), sa.id DESC
                LIMIT 1");
        if (!$contextStmt) {
            return ['status' => 'error', 'message' => 'Unable to load the student fee-package catalogue.'];
        }
        $contextStmt->bind_param('iii', $this->institutionId, $studentId, $preferredSessionId);
        $contextStmt->execute();
        $context = $contextStmt->get_result()->fetch_assoc();
        $contextStmt->close();
        if (!$context) {
            return ['status' => 'error', 'message' => 'No active admission context was found for this student.'];
        }

        $sessionId = (int)$context['session_id'];
        $departmentId = (int)$context['department_id'];
        $technologyId = (int)($context['technology_id'] ?? 0);
        $className = trim((string)$context['class_name']);
        try {
            $plans = $feePlanService->getEligiblePlansForAdmissionContext(
                $sessionId,
                $departmentId,
                $technologyId,
                $className,
                (int)($context['academic_year_no'] ?? 0)
            );
        } catch (Throwable $e) {
            error_log('Unable to load Edit Student package catalogue: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to load the student fee-package catalogue.'];
        }

        $catalogueById = [];
        foreach ($plans as $plan) {
            $plan['current_only'] = false;
            $catalogueById[(int)$plan['id']] = $plan;
        }

        // Preserve an existing contract in the editor even if its plan was
        // later archived or its configuration scope changed. It cannot be
        // selected for a new row.
        $assignedPlanIds = array_values(array_unique(array_filter(array_map(
            static fn(array $row): int => (int)($row['fee_plan_id'] ?? 0),
            $assignments
        ))));
        $catalogueById = array_filter($catalogueById, static fn(array $plan): bool =>
            strtolower((string)($plan['plan_type'] ?? '')) !== 'scholarship'
            || in_array((int)$plan['id'], $assignedPlanIds, true)
        );
        $missingPlanIds = array_values(array_filter($assignedPlanIds, static fn(int $id): bool => !isset($catalogueById[$id])));
        if ($missingPlanIds) {
            $placeholders = implode(',', array_fill(0, count($missingPlanIds), '?'));
            $types = str_repeat('i', count($missingPlanIds)) . 'i';
            $params = array_merge($missingPlanIds, [$this->institutionId]);
            $existingStmt = $this->conn->prepare("SELECT id, name, short_code, plan_type, total_amount,
                    applies_to_class, department_id, technology_id, session_id, 0 AS tuition_amount
                FROM fee_plans WHERE id IN ({$placeholders}) AND institution_id = ?");
            if ($existingStmt) {
                $existingStmt->bind_param($types, ...$params);
                $existingStmt->execute();
                foreach ($existingStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $plan) {
                    $plan['current_only'] = true;
                    $catalogueById[(int)$plan['id']] = $plan;
                }
                $existingStmt->close();
            }
        }

        $catalogue = array_values($catalogueById);
        foreach ($catalogue as &$plan) {
            if (empty($plan['formatted_label'])) {
                $shortCode = self::derivePlanShortCode($plan);
                $plan['short_code'] = $shortCode;
                $cleanName = preg_replace('/\s*\(' . preg_quote($shortCode, '/') . '\)\s*/i', ' ', (string)$plan['name']);
                $cleanName = trim((string)preg_replace('/\s+/', ' ', (string)$cleanName));
                $plan['clean_name'] = $cleanName ?: (string)$plan['name'];
                $plan['formatted_label'] = '[' . $shortCode . '] - ' . $plan['clean_name'] . ' (' . ucfirst((string)$plan['plan_type']) . ')';
            }
            $plan['discount_policies'] ??= [];
        }
        unset($plan);

        usort($catalogue, static fn(array $left, array $right): int => strcasecmp((string)$left['formatted_label'], (string)$right['formatted_label']));
        return [
            'status' => 'success',
            'assignments' => $assignments,
            'plans' => $catalogue,
            'context' => [
                'admission_id' => (int)$context['admission_id'],
                'session_id' => $sessionId,
                'department_id' => $departmentId,
                'technology_id' => $technologyId,
                'class_name' => $className,
            ],
        ];
    }

    /** Bounded tenant-scoped student picker for the fee structure workspace. */
    public function listStudentsForFeeStructure(string $query = ''): array {
        $query = mb_substr(trim($query), 0, 80);
        $sql = "SELECT s.id, s.name, s.roll_no,
                (SELECT COUNT(*) FROM student_fee_plan_assignments a
                 WHERE a.institution_id = s.institution_id AND a.student_id = s.id
                   AND a.session_id = s.session_id AND a.status = 'active') AS package_count
            FROM students s WHERE s.institution_id = ? AND s.session_id = ?";
        if ($query !== '') {
            $sql .= ' AND (s.name LIKE ? OR s.roll_no LIKE ?)';
        } else {
            $sql .= " AND EXISTS (SELECT 1 FROM student_fee_plan_assignments active
                WHERE active.institution_id = s.institution_id AND active.student_id = s.id
                  AND active.session_id = s.session_id AND active.status = 'active')";
        }
        $sql .= ' ORDER BY s.id DESC LIMIT ' . ($query === '' ? '8' : '30');
        $stmt = $this->conn->prepare($sql);
        $sessionId = (int)$this->activeSessionId;
        if ($query === '') {
            $stmt->bind_param('ii', $this->institutionId, $sessionId);
        } else {
            $term = '%' . $query . '%';
            $stmt->bind_param('iiss', $this->institutionId, $sessionId, $term, $term);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /** Current-session fee contract and recorded invoices for the official structure page. */
    public function getStudentFeeStructureData(int $studentId = 0, string $roll = ''): array {
        $roll = trim($roll);
        if ($studentId <= 0 && $roll === '') return ['status' => 'error', 'message' => 'Enter a roll number or select a student.'];
        if ($studentId > 0) {
            $stmt = $this->conn->prepare('SELECT id, name, roll_no, session_id FROM students WHERE institution_id = ? AND id = ? LIMIT 1');
            $stmt->bind_param('ii', $this->institutionId, $studentId);
        } else {
            $stmt = $this->conn->prepare('SELECT id, name, roll_no, session_id FROM students WHERE institution_id = ? AND session_id = ? AND roll_no = ? LIMIT 1');
            $sessionId = (int)$this->activeSessionId;
            $stmt->bind_param('iis', $this->institutionId, $sessionId, $roll);
        }
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$student || (int)$student['session_id'] !== (int)$this->activeSessionId) {
            return ['status' => 'error', 'message' => 'Student not found in the active session.'];
        }
        $editor = $this->getStudentFeePlanEditorData((int)$student['id']);
        if (($editor['status'] ?? '') !== 'success') return $editor;
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS invoice_count,
                COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','exempted') THEN total_amount ELSE 0 END),0) AS issued,
                COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','exempted') THEN paid_amount ELSE 0 END),0) AS paid
            FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND (session_id = ? OR session_id IS NULL)");
        $id = (int)$student['id'];
        $sessionId = (int)$student['session_id'];
        $stmt->bind_param('iii', $this->institutionId, $id, $sessionId);
        $stmt->execute();
        $ledger = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $hasContractCorrection = false;
        foreach ($editor['assignments'] as $assignment) {
            if ((float)($assignment['contract_discount_amount'] ?? 0) > 0.009
                || abs((float)($assignment['contract_net_amount'] ?? 0) - (float)($assignment['total_amount'] ?? 0)) > 0.009) {
                $hasContractCorrection = true;
                break;
            }
        }
        return ['status' => 'success', 'student' => $student, 'editor' => $editor, 'ledger' => $ledger,
            'can_change_packages' => (int)$ledger['invoice_count'] === 0 && !$hasContractCorrection,
            'change_block_reason' => (int)$ledger['invoice_count'] > 0
                ? 'Issued invoice history exists. Package removal or replacement needs a separate audited finance correction.'
                : ($hasContractCorrection ? 'An approved concession or adjusted contract exists. Use an audited finance correction.' : '')];
    }

    /** Add/remove an unbilled package while holding the student row lock. */
    public function changeStudentFeePackage(int $studentId, string $action, int $planId, int $assignmentId,
        string $billingMode, int $installmentCount, string $dueDate, string $reason, string $userEmail,
        string $expectedAssignmentIds): array {
        $reason = trim($reason);
        if (!in_array($action, ['add', 'remove'], true) || mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Choose an action and enter a reason of 5–500 characters.'];
        }
        if (!in_array($billingMode, ['one_time', 'annual', 'installments'], true)) {
            return ['status' => 'error', 'message' => 'Invalid billing mode.'];
        }
        try {
            $this->conn->begin_transaction();
            $lock = $this->conn->prepare('SELECT id FROM students WHERE id = ? AND institution_id = ? AND session_id = ? FOR UPDATE');
            $sessionId = (int)$this->activeSessionId;
            $lock->bind_param('iii', $studentId, $this->institutionId, $sessionId);
            $lock->execute();
            $found = (bool)$lock->get_result()->fetch_row();
            $lock->close();
            if (!$found) throw new DomainException('Student not found in the active session.');
            $account = $this->getStudentFeeStructureData($studentId);
            if (($account['status'] ?? '') !== 'success') throw new DomainException($account['message'] ?? 'Unable to load fee structure.');
            if (!$account['can_change_packages']) throw new DomainException($account['change_block_reason']);
            $assignments = $account['editor']['assignments'];
            $ids = array_map(static fn(array $row): int => (int)$row['id'], $assignments);
            sort($ids);
            if (implode(',', $ids) !== $expectedAssignmentIds) throw new DomainException('The fee structure changed. Reload and review it before saving.');
            if ($action === 'add') {
                $eligible = false;
                foreach ($account['editor']['plans'] as $plan) {
                    if ((int)$plan['id'] === $planId && empty($plan['current_only'])) $eligible = true;
                }
                if (!$eligible) throw new DomainException('This package is not eligible for the student.');
                foreach ($assignments as $row) {
                    if ((int)$row['fee_plan_id'] === $planId) throw new DomainException('This package is already assigned.');
                }
                $assignments[] = ['fee_plan_id' => $planId, 'billing_mode' => $billingMode,
                    'installment_count' => $billingMode === 'installments' ? $installmentCount : null,
                    'interval_months' => 1, 'first_due_date' => $dueDate];
            } else {
                $before = count($assignments);
                $assignments = array_values(array_filter($assignments,
                    static fn(array $row): bool => (int)$row['id'] !== $assignmentId));
                if (count($assignments) === $before) throw new DomainException('Assigned package not found.');
            }
            $service = new StudentFeePlanService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
            $result = $service->updateStudentAssignments($studentId, $service->normalizeAssignments($assignments),
                $userEmail, $sessionId, true, (int)$account['editor']['context']['admission_id']);
            if (($result['status'] ?? '') !== 'success') throw new DomainException($result['message'] ?? 'Unable to save fee structure.');
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'STUDENT_FEE_STRUCTURE_CHANGE',
                strtoupper($action) . " student {$studentId}; plan {$planId}; assignment {$assignmentId}; reason: {$reason}")) {
                throw new RuntimeException('Unable to audit the fee structure change.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the fee structure change.');
            return ['status' => 'success', 'message' => 'Fee structure updated.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Delete Student
     */
    public function deleteStudent(int $studentId, string $userEmail): array {
        return ['status' => 'error', 'message' => 'Direct deletion is retired. Use the OTP-protected permanent removal workflow.'];
    }

    /**
     * Bulk Status Update
     */
    public function bulkStatusUpdate(array $selectedIds, string $statusVal, string $reason, string $userEmail): array {
        $validStatuses = ['active', 'pending_payment', 'pending_confirmation', 'suspended', 'graduated'];
        if (!in_array($statusVal, $validStatuses)) return ['status' => 'error', 'message' => 'Invalid status'];
        if (empty($selectedIds)) return ['status' => 'error', 'message' => 'No students selected'];

        require_once __DIR__ . '/LifecycleFeature.php';
        if (LifecycleFeature::isAvailable($this->conn)) {
            return [
                'status' => 'error',
                'message' => 'Bulk status rewriting is disabled when Admission Lifecycle is enabled. Use the dedicated lifecycle action so the current admission, history, capacity, and account state remain synchronized.',
            ];
        }

        $cleanIds = array_filter(array_map('intval', $selectedIds), fn($id) => $id > 0);
        if (empty($cleanIds)) return ['status' => 'error', 'message' => 'No valid IDs'];

        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $types = str_repeat('i', count($cleanIds));

        $this->conn->begin_transaction();
        try {
            $scopeSql = "SELECT COUNT(*) AS matched_count FROM students WHERE id IN ($placeholders) AND institution_id = ?";
            $scopeStmt = $this->conn->prepare($scopeSql);
            $scopeParams = array_merge($cleanIds, [$this->institutionId]);
            $scopeStmt->bind_param($types . 'i', ...$scopeParams);
            $scopeStmt->execute();
            $matchedCount = (int)($scopeStmt->get_result()->fetch_assoc()['matched_count'] ?? 0);
            $scopeStmt->close();
            if ($matchedCount < 1) {
                throw new DomainException('No matching students found for this institution.');
            }

            if (in_array($statusVal, ['active', 'suspended'], true)) {
                $guardSql = "SELECT COUNT(*) AS blocked_count
                             FROM students s
                             WHERE s.id IN ($placeholders)
                               AND s.institution_id = ?
                               AND (
                                   s.status IN ('pending_payment', 'pending_confirmation')
                                   OR EXISTS (
                                       SELECT 1
                                       FROM student_admissions sa
                                       WHERE sa.student_id = s.id
                                         AND sa.institution_id = s.institution_id
                                         AND sa.status IN ('pending_payment', 'pending_confirmation')
                                   )
                               )";
                $guard = $this->conn->prepare($guardSql);
                $guardParams = array_merge($cleanIds, [$this->institutionId]);
                $guard->bind_param($types . 'i', ...$guardParams);
                $guard->execute();
                $blockedCount = (int)($guard->get_result()->fetch_assoc()['blocked_count'] ?? 0);
                $guard->close();
                if ($blockedCount > 0) {
                    throw new DomainException('Pending admission students cannot be activated or suspended before fee collection and final confirmation.');
                }
            }

            $sql = "UPDATE students SET status = ? WHERE id IN ($placeholders) AND institution_id = ?";
            $stmt = $this->conn->prepare($sql);
            $bindParams = array_merge([$statusVal], $cleanIds, [$this->institutionId]);
            $stmt->bind_param('s' . $types . 'i', ...$bindParams);
            $stmt->execute();
            $stmt->close();

            // Sync user accounts blocked status
            $isBlocked = in_array($statusVal, ['pending_payment', 'pending_confirmation', 'suspended'], true) ? 1 : 0;
            if ($statusVal === 'pending_payment' && trim($reason) === '') {
                $reason = 'Admission pending the admission fee and tuition installment #1.';
            } elseif ($statusVal === 'pending_confirmation' && trim($reason) === '') {
                $reason = 'Admission payment received. Awaiting final admission confirmation.';
            }
            $u_sql = "UPDATE users u JOIN students s ON u.username = s.username
                      SET u.blocked = ?, u.suspension_reason = ?
                      WHERE s.id IN ($placeholders) AND s.institution_id = ?";
            $u_stmt = $this->conn->prepare($u_sql);
            $u_params = array_merge([$isBlocked, $reason], $cleanIds, [$this->institutionId]);
            $u_stmt->bind_param('is' . $types . 'i', ...$u_params);
            $u_stmt->execute();
            $u_stmt->close();

            if (in_array($statusVal, ['active', 'pending_payment', 'pending_confirmation', 'suspended'], true)) {
                $sa_sql = "UPDATE student_admissions
                           SET status = ?
                           WHERE student_id IN ($placeholders)
                              AND institution_id = ?
                              AND status IN ('active', 'pending_payment', 'pending_confirmation', 'suspended')";
                $sa_stmt = $this->conn->prepare($sa_sql);
                $sa_params = array_merge([$statusVal], $cleanIds, [$this->institutionId]);
                $sa_stmt->bind_param('s' . $types . 'i', ...$sa_params);
                $sa_stmt->execute();
                $sa_stmt->close();
            }

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_BULK_STATUS", "Updated status to '$statusVal' for $matchedCount students");
            $this->conn->commit();
            return ['status' => 'success', 'message' => "Updated status for $matchedCount students."];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Student bulk status update failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to update student statuses. Please try again or contact an administrator.'];
        }
    }

    public function confirmAdmission(int $studentId, int $userId, string $userEmail): array {
        if ($studentId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid student.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("
                SELECT s.*, sa.id AS admission_id, sa.status AS admission_status,
                       sa.provisional_reference, sa.seat_reserved_until
                FROM students s
                LEFT JOIN student_admissions sa ON sa.id = (
                    SELECT sa2.id
                    FROM student_admissions sa2
                    WHERE sa2.student_id = s.id
                      AND sa2.institution_id = s.institution_id
                    ORDER BY (sa2.status = 'pending_confirmation') DESC, (sa2.status = 'active') DESC, sa2.id DESC
                    LIMIT 1
                )
                WHERE s.id = ? AND s.institution_id = ?
                FOR UPDATE
            ");
            $stmt->bind_param('ii', $studentId, $this->institutionId);
            $stmt->execute();
            $student = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$student) {
                throw new DomainException('Student not found.');
            }
            if (($student['status'] ?? '') !== 'pending_confirmation') {
                throw new DomainException('Only students awaiting final admission confirmation can be confirmed.');
            }
            if (empty($student['admission_id']) || ($student['admission_status'] ?? '') !== 'pending_confirmation') {
                throw new DomainException('Admission lifecycle is not ready for final confirmation.');
            }

            $paymentGate = new AdmissionPaymentGateService($this->conn, $this->institutionId, $this->instTz);
            $eligibility = $paymentGate->getEligibility($studentId);
            if (empty($eligibility['eligible'])) {
                throw new DomainException($eligibility['message'] ?? 'Required admission payments are incomplete.');
            }

            $profileReadiness = $this->getAdmissionProfileReadiness($student);
            $missingProfileFields = $profileReadiness['missing_fields'];
            if ($missingProfileFields) {
                $this->conn->rollback();
                return [
                    'status' => 'error',
                    'message' => 'Complete required student details before confirmation: ' . implode(', ', $missingProfileFields) . '.',
                    'missing_fields' => $missingProfileFields,
                ];
            }

            $isProvisional = trim((string)($student['provisional_reference'] ?? '')) !== '';
            $officialRoll = (string)$student['roll_no'];
            $officialOldRoll = (string)($student['old_roll_no'] ?? '');
            $username = (string)($student['username'] ?? '');
            $initialPassword = null;
            $accountUserId = 0;
            $assignedOfficialRoll = false;

            if ($isProvisional) {
                require_once __DIR__ . '/ProgramCapacityService.php';
                $capacity = new ProgramCapacityService($this->conn, $this->institutionId, (int)$student['session_id']);
                $capacity->assertAndLockSeat(
                    (int)$student['technology_id'],
                    (int)$student['session_id'],
                    null,
                    false,
                    null,
                    $userEmail,
                    $studentId,
                    (string)$student['class_name']
                );

                if ($officialRoll === '' || str_starts_with($officialRoll, 'PA-')) {
                    $rollService = new RollNumberService($this->conn, $this->institutionId);
                    $rollResult = $rollService->generateRollNumber([
                        'technology_id' => (int)$student['technology_id'],
                        'class_name' => (string)$student['class_name'],
                        'section' => (string)$student['section'],
                        'session_id' => (int)$student['session_id'],
                        'shift' => (string)$student['shift'],
                        'admission_type' => (string)$student['admission_type'],
                    ], null, true);
                    if (empty($rollResult['success'])) {
                        throw new DomainException($rollResult['message'] ?? 'Unable to generate the official roll number.');
                    }
                    $officialRoll = (string)$rollResult['roll_no'];
                    $officialOldRoll = (string)($rollResult['old_roll_no'] ?? '');
                    $assignedOfficialRoll = true;
                }

                require_once __DIR__ . '/StudentCredentialService.php';
                $credentialService = new StudentCredentialService($this->conn, $this->institutionId);
                $credentialSettings = $credentialService->getSettings();
                $initialPassword = $credentialService->generateDefaultPassword([
                    'roll_no' => $officialRoll,
                    'dob' => (string)($student['dob'] ?? ''),
                    'name' => (string)$student['name'],
                ], $credentialSettings);
                $account = $this->createStudentUserAccount(
                    (string)$student['name'],
                    !empty($student['email']) ? (string)$student['email'] : null,
                    password_hash($initialPassword, PASSWORD_DEFAULT),
                    $officialRoll,
                    true,
                    !empty($credentialSettings['force_password_change']) ? 1 : 0,
                    $student
                );
                if (!empty($account['error'])) {
                    if (($account['error'] ?? '') === 'EMAIL_EXISTS') {
                        throw new DomainException(
                            'This student email is already used by another portal account. '
                            . 'Edit the student details and enter a different email, then confirm again.'
                        );
                    }
                    if (($account['error'] ?? '') === 'EMAIL_INVALID') {
                        throw new DomainException(
                            'This student email is invalid. Edit the student details and enter a valid email, then confirm again.'
                        );
                    }
                    throw new Exception('Account creation failed: ' . ($account['message'] ?? 'Unknown error'));
                }
                $username = (string)$account['username'];
                $accountUserId = (int)($account['user_id'] ?? 0);
            }

            $upd = $this->conn->prepare("UPDATE students SET roll_no = ?, old_roll_no = ?, username = ?, status = 'active' WHERE id = ? AND institution_id = ? AND status = 'pending_confirmation'");
            $upd->bind_param('sssii', $officialRoll, $officialOldRoll, $username, $studentId, $this->institutionId);
            $upd->execute();
            if ($upd->affected_rows !== 1) {
                throw new DomainException('Student confirmation failed. Please refresh and try again.');
            }
            $upd->close();

            $admId = (int)$student['admission_id'];
            $adm = $this->conn->prepare("UPDATE student_admissions SET roll_number = ?, status = 'active', confirmed_at = CURRENT_TIMESTAMP, updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ? AND status = 'pending_confirmation'");
            $adm->bind_param('siii', $officialRoll, $userId, $admId, $this->institutionId);
            $adm->execute();
            if ($adm->affected_rows !== 1) {
                throw new DomainException('Admission confirmation failed. Please refresh and try again.');
            }
            $adm->close();

            $voucher = $this->conn->prepare("UPDATE admission_form_vouchers SET workflow_status = 'converted', updated_at = CURRENT_TIMESTAMP WHERE institution_id = ? AND student_id = ? AND status = 'paid'");
            if (!$voucher) {
                throw new Exception('Unable to prepare admission form voucher confirmation.');
            }
            $voucher->bind_param('ii', $this->institutionId, $studentId);
            if (!$voucher->execute()) {
                throw new Exception('Unable to finalize admission form voucher workflow.');
            }
            $voucher->close();

            if (!$isProvisional && !empty($student['username'])) {
                $blocked = 0;
                $reason = null;
                $userStmt = $this->conn->prepare("UPDATE users SET blocked = ?, suspension_reason = ? WHERE username = ? AND institution_id = ?");
                $userStmt->bind_param('issi', $blocked, $reason, $student['username'], $this->institutionId);
                $userStmt->execute();
                $userStmt->close();
            }

            $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
            $hist = $this->conn->prepare("
                INSERT INTO student_admission_status_history (
                    institution_id, student_id, admission_id, action_type,
                    status_before, status_after, effective_date, reason, remarks,
                    changed_by_user_id
                ) VALUES (?, ?, ?, 'confirm_admission', 'pending_confirmation', 'active', ?, 'Final admission confirmation after fee collection', 'Confirmed from admission desk', ?)
            ");
            $hist->bind_param('iiisi', $this->institutionId, $studentId, $admId, $today, $userId);
            $hist->execute();
            $hist->close();

            if ($assignedOfficialRoll) {
                $rollHistory = $this->conn->prepare("
                    INSERT INTO student_admission_roll_history (
                        institution_id, student_id, admission_id, old_roll_number,
                        new_roll_number, change_type, effective_date, reason, remarks,
                        changed_by_user_id
                    ) VALUES (?, ?, ?, ?, ?, 'initial_assignment', ?,
                        'Official roll assigned at final admission confirmation',
                        'Replaced provisional admission reference', ?)
                ");
                if (!$rollHistory) {
                    throw new Exception('Unable to prepare official roll history.');
                }
                $provisionalReference = (string)$student['provisional_reference'];
                $rollHistory->bind_param('iiisssi', $this->institutionId, $studentId, $admId, $provisionalReference, $officialRoll, $today, $userId);
                if (!$rollHistory->execute()) {
                    throw new Exception('Unable to record official roll assignment.');
                }
                $rollHistory->close();
            }

            $emailDelivery = ['status' => 'skipped', 'accepted' => false, 'message' => 'No student email address.'];
            if ($isProvisional && $accountUserId > 0 && !empty($student['email'])) {
                $emailDelivery = EmailService::stageSecureIntentResult(
                    $this->institutionId,
                    (string)$student['email'],
                    'admission_confirmed',
                    $accountUserId
                );
                if (($emailDelivery['status'] ?? '') === 'failed') {
                    throw new RuntimeException('Admission setup email could not be staged for delivery.');
                }
            }
            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_ADMISSION_CONFIRMED", "Final admission confirmed: " . ($student['name'] ?? $studentId));
            $this->conn->commit();
            try {
                $emailDelivery = EmailService::dispatchStagedResult($this->institutionId, $emailDelivery);
            } catch (Throwable $e) {
                error_log('Admission setup intent dispatch failed after commit: ' . $e->getMessage());
            }

            $response = [
                'status' => 'success',
                'message' => 'Admission confirmed successfully.',
                'student_id' => $studentId,
                'roll_no' => $officialRoll,
                'username' => $username,
                'email_delivery' => $emailDelivery,
            ];
            return $response;
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Final admission confirmation failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to confirm the admission. Please try again or contact an administrator.'];
        }
    }

    public function getAdmissionProfileReadiness(array $student): array {
        $requirements = $this->admissionProfileRequirements();

        $missingByGroup = [
            'personal' => [],
            'placement' => [],
            'academic' => [],
            'documents' => [],
        ];
        foreach (['personal', 'placement'] as $group) {
            $fields = $requirements[$group];
            foreach ($fields as $field => $label) {
                $value = trim((string)($student[$field] ?? ''));
                $missing = $value === '';
                if ($field === 'student_image') {
                    $missing = in_array(strtolower(basename($value)), ['', 'student_default.png', 'placeholder.png', 'user-placeholder.png'], true);
                }
                if ($missing) {
                    $missingByGroup[$group][] = $label;
                }
            }
        }

        $academicStatus = strtolower(trim((string)($student['previous_academic_record_status'] ?? '')));
        $academicDeferred = $academicStatus === 'pending';
        if (!$academicDeferred && $academicStatus !== 'complete') {
            $missingByGroup['academic'][] = 'Previous academic record';
        } elseif ($academicStatus === 'complete') {
            foreach ($requirements['academic'] as $field => $label) {
                if (trim((string)($student[$field] ?? '')) === '') {
                    $missingByGroup['academic'][] = $label;
                }
            }
        }

        foreach ($requirements['documents'] as $field => $label) {
            if (empty($student[$field])) {
                $missingByGroup['documents'][] = $label;
            }
        }

        return [
            'complete' => !array_filter($missingByGroup),
            'personal_complete' => !$missingByGroup['personal'],
            'placement_complete' => !$missingByGroup['placement'],
            'academic_complete' => $academicStatus === 'complete' && !$missingByGroup['academic'],
            'academic_deferred' => $academicDeferred,
            'documents_complete' => !$missingByGroup['documents'],
            'missing_fields' => array_merge(...array_values($missingByGroup)),
        ];
    }

    private function admissionProfileRequirements(): array {
        // Keep final confirmation lean; optional profile enrichment must not block admission.
        return [
            'personal' => [
                'name' => 'Student name',
                'father_name' => 'Father/guardian name',
                'gender' => 'Gender',
                'dob' => 'Date of birth',
                'phone' => 'Student phone',
                'parent_phone' => 'Parent/guardian phone',
                'nationality' => 'Nationality',
                'place_of_birth' => 'Place of birth',
                'permanent_address' => 'Permanent address',
            ],
            'placement' => [
                'admission_form_no' => 'Admission form number',
                'session_id' => 'Academic session',
                'technology_id' => 'Technology/program',
                'class_name' => 'Class/grade',
                'section' => 'Section',
                'roll_no' => 'Roll number',
                'shift' => 'Shift',
                'enrollment_date' => 'Enrollment date',
            ],
            'academic' => [
                'ssc_exam_passed' => 'Previous exam passed',
                'ssc_board' => 'Previous exam level/board',
                'ssc_roll_no' => 'Previous exam roll number',
                'ssc_passing_year' => 'Previous exam passing year',
                'ssc_marks_obtained' => 'Previous exam marks obtained',
                'ssc_total_marks' => 'Previous exam total marks',
                'ssc_grade' => 'Previous exam percentage',
                'ssc_letter_grade' => 'Previous exam grade',
            ],
            'documents' => [],
        ];
    }

    private function admissionProfileCompleteSql(string $alias = 'students'): string {
        $requirements = $this->admissionProfileRequirements();
        $textFields = array_merge(array_keys($requirements['personal']), array_keys($requirements['placement']));
        $checks = array_map(static function(string $field) use ($alias): string {
            if ($field === 'student_image') {
                return "LOWER(COALESCE(TRIM({$alias}.student_image), '')) NOT IN ('', 'student_default.png', 'placeholder.png', 'user-placeholder.png')";
            }
            return "COALESCE(TRIM({$alias}.{$field}), '') <> ''";
        }, $textFields);
        $academicChecks = array_map(
            static fn(string $field): string => "COALESCE(TRIM({$alias}.{$field}), '') <> ''",
            array_keys($requirements['academic'])
        );
        $checks[] = "({$alias}.previous_academic_record_status = 'pending' OR ({$alias}.previous_academic_record_status = 'complete' AND " . implode(' AND ', $academicChecks) . '))';
        foreach (array_keys($requirements['documents']) as $field) {
            $checks[] = "{$alias}.{$field} = 1";
        }
        return '(' . implode(' AND ', $checks) . ')';
    }

    /**
     * Bulk Delete
     */
    public function bulkDelete(array $selectedIds, string $userEmail): array {
        return ['status' => 'error', 'message' => 'Bulk deletion is retired. Permanently remove students individually with OTP verification.'];
    }

    /**
     * Bulk Reset & Export Credentials
     */
    public function bulkResetExport(array $selectedIds, ?string $customPassword, string $userEmail): array {
        $cleanIds = array_filter(array_map('intval', $selectedIds), fn($id) => $id > 0);
        if (empty($cleanIds)) return ['status' => 'error', 'message' => 'No valid IDs provided'];

        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $types = str_repeat('i', count($cleanIds));

        $sql = "SELECT id, name, roll_no, class_name, section, email, username FROM students WHERE id IN ($placeholders) AND institution_id = ?";
        $stmt = $this->conn->prepare($sql);
        $params = array_merge($cleanIds, [$this->institutionId]);
        $stmt->bind_param($types . 'i', ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $csvRows = [];
        $csvRows[] = ['Roll No', 'Student Name', 'Class', 'Section', 'Username', 'Temporary Password'];

        require_once(__DIR__ . '/StudentCredentialService.php');
        $credSvc = new StudentCredentialService($this->conn, $this->institutionId);
        $credSettings = $credSvc->getSettings();
        $forceChange = !empty($credSettings['force_password_change']) ? 1 : 0;

        $this->conn->begin_transaction();
        try {
            while ($row = $res->fetch_assoc()) {
                $raw_pass = !empty($customPassword) ? $customPassword : substr(bin2hex(random_bytes(8)), 0, 10);
                $hashed = password_hash($raw_pass, PASSWORD_DEFAULT);

                $u_upd = $this->conn->prepare("UPDATE users SET password = ?, blocked = 0, suspension_reason = NULL, is_verified = 1, force_password_change = ?, last_password_change = CURRENT_TIMESTAMP WHERE username = ? AND institution_id = ?");
                $u_upd->bind_param("sisi", $hashed, $forceChange, $row['username'], $this->institutionId);
                $u_upd->execute();
                $u_upd->close();

                $csvRows[] = [
                    $row['roll_no'],
                    $row['name'],
                    $row['class_name'],
                    $row['section'],
                    $row['username'],
                    $raw_pass
                ];
            }
            $stmt->close();

            $auditService = new AuditEventService($this->conn);
            $auditService->record([
                'institution_id' => $this->institutionId,
                'actor_email' => $userEmail,
                'action_code' => 'STUDENT_CREDENTIALS_EXPORTED',
                'module' => 'students',
                'target_type' => 'students',
                'target_id' => (string)count($cleanIds),
                'outcome' => 'success',
                'severity' => 'warning',
                'retention_class' => 'critical',
                'summary' => 'Reset and exported credentials for ' . count($cleanIds) . ' students',
                'metadata' => [
                    'student_count' => count($cleanIds),
                    'student_ids' => array_slice($cleanIds, 0, 50),
                ],
            ]);
            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_BULK_CREDENTIALS", "Reset credentials for " . count($cleanIds) . " students");
            $this->conn->commit();

            // Convert to CSV String
            $output = fopen('php://temp', 'r+');
            foreach ($csvRows as $csvRow) {
                fputcsv($output, $csvRow);
            }
            rewind($output);
            $csvString = stream_get_contents($output);
            fclose($output);

            return ['status' => 'success', 'csv' => $csvString, 'count' => count($cleanIds)];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Student bulk credential reset failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to reset the selected credentials. Please try again or contact an administrator.'];
        }
    }

    /**
     * Bulk Promotion (Delegated to PromotionService for authoritative validation & history)
     */
    public function bulkPromote(
        array $selectedIds,
        string $promoteType,
        ?string $targetClass,
        ?string $targetSection,
        ?int $targetSessionId,
        string $userEmail,
        ?array $userTechIds = [],
        bool $isRestrictedRole = false
    ): array {
        require_once __DIR__ . '/PromotionService.php';
        $promoSvc = new PromotionService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
        return $promoSvc->applyPromotion($selectedIds, $promoteType, $targetClass, $targetSection, $targetSessionId, $userEmail, $userTechIds, $isRestrictedRole);
    }

    /**
     * Change Password
     */
    public function changePassword(int $studentId, string $newPassword, string $userEmail): array {
        if ($studentId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid student record.'];
        }
        $newPassword = trim($newPassword);
        if ($newPassword === '') {
            return ['status' => 'error', 'message' => 'Password is required.'];
        }

        require_once __DIR__ . '/StudentCredentialService.php';
        $credentialService = new StudentCredentialService($this->conn, $this->institutionId);
        return $credentialService->resetStudentPassword($studentId, $newPassword, false, $userEmail);
    }

    /**
     * Suspend / Activate Student Account
     */
    public function suspendAccount(int $studentId, string $suspensionType, string $reason, string $userEmail): array {
        if ($studentId <= 0) return ['status' => 'error', 'message' => 'Invalid student record'];

        $newStatus = ($suspensionType === 'activate') ? 'active' : 'suspended';
        $isBlocked = ($suspensionType === 'activate') ? 0 : 1;

        $this->conn->begin_transaction();
        try {
            $get = $this->conn->prepare("
                SELECT s.name, s.roll_no, s.username, s.status,
                       (
                           SELECT sa.status
                           FROM student_admissions sa
                           WHERE sa.student_id = s.id
                             AND sa.institution_id = s.institution_id
                           ORDER BY (sa.status IN ('active', 'pending_payment', 'pending_confirmation')) DESC, sa.id DESC
                           LIMIT 1
                       ) AS admission_status
                FROM students s
                WHERE s.id = ? AND s.institution_id = ?
                FOR UPDATE
            ");
            $get->bind_param("ii", $studentId, $this->institutionId);
            $get->execute();
            $student = $get->get_result()->fetch_assoc();
            $get->close();

            if (!$student) {
                throw new DomainException('Student record not found.');
            }

            $currentStatus = (string)($student['status'] ?? '');
            $admissionStatus = (string)($student['admission_status'] ?? '');
            if ($suspensionType === 'activate' && in_array($admissionStatus, ['pending_payment', 'pending_confirmation'], true)) {
                throw new DomainException('Cannot activate this student before the admission payment/confirmation workflow is complete.');
            }
            if ($suspensionType !== 'activate' && (
                in_array($currentStatus, ['pending_payment', 'pending_confirmation'], true)
                || in_array($admissionStatus, ['pending_payment', 'pending_confirmation'], true)
            )) {
                throw new DomainException('Pending admission students cannot be suspended from this tool. Complete or cancel the admission workflow first.');
            }

            $s_stmt = $this->conn->prepare("UPDATE students SET status = ? WHERE id = ? AND institution_id = ?");
            $s_stmt->bind_param("sii", $newStatus, $studentId, $this->institutionId);
            $s_stmt->execute();
            if ($s_stmt->affected_rows !== 1) {
                throw new DomainException('Student status was not updated. Please refresh and try again.');
            }
            $s_stmt->close();

            if (!empty($student['username'])) {
                $u_stmt = $this->conn->prepare("UPDATE users SET blocked = ?, suspension_reason = ? WHERE username = ? AND institution_id = ?");
                $u_stmt->bind_param("issi", $isBlocked, $reason, $student['username'], $this->institutionId);
                $u_stmt->execute();
                $u_stmt->close();
            }

            if ($newStatus === 'active') {
                $sa_stmt = $this->conn->prepare("
                    UPDATE student_admissions
                    SET status = 'active', updated_at = NOW()
                    WHERE student_id = ? AND institution_id = ? AND status = 'suspended'
                    ORDER BY id DESC LIMIT 1
                ");
            } else {
                $sa_stmt = $this->conn->prepare("
                    UPDATE student_admissions
                    SET status = 'suspended', updated_at = NOW()
                    WHERE student_id = ? AND institution_id = ? AND status = 'active'
                    ORDER BY id DESC LIMIT 1
                ");
            }
            if ($sa_stmt) {
                $sa_stmt->bind_param("ii", $studentId, $this->institutionId);
                $sa_stmt->execute();
                $sa_stmt->close();
            }

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_SUSPENSION_TOGGLE", "Set account status to '$newStatus' for student " . ($student['name'] ?? $studentId));
            $this->conn->commit();
            return ['status' => 'success', 'message' => "Account is now $newStatus."];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Student status update failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to update the student status. Please try again or contact an administrator.'];
        }
    }

    /**
     * Import Students from CSV
     */
    public function importCsv(array $fileInfo, ?int $userTechId, bool $isRestrictedRole, string $userEmail, array $allTechs = [], array $allDepts = []): array {
        if (empty($fileInfo) || ($fileInfo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['status' => 'error', 'message' => 'No CSV file uploaded.'];
        }

        require_once(__DIR__ . '/security.php');
        $val = validateUploadedFile($fileInfo, ['csv', 'txt'], 10 * 1024 * 1024);
        if (!$val['valid']) {
            return ['status' => 'error', 'message' => $val['error']];
        }

        $handle = fopen($fileInfo['tmp_name'], "r");
        if ($handle === false) {
            return ['status' => 'error', 'message' => 'Unable to read uploaded CSV file'];
        }

        $header = fgetcsv($handle);
        $col_map = [
            'roll' => -1, 'name' => -1, 'father' => -1, 'phone' => -1, 'parent_phone' => -1,
            'class' => -1, 'section' => -1, 'email' => -1, 'technology' => -1, 'department' => -1,
            'gender' => -1, 'dob' => -1, 'address' => -1, 'cnic' => -1, 'enrollment' => -1,
            'father_cnic' => -1, 'father_profession' => -1, 'religion' => -1, 'admission_form_no' => -1,
            'concession' => -1
        ];
        $feePlanColumns = [];
        $billingModeColumns = [];
        $installmentColumns = [];
        $firstDueDateColumns = [];

        $tech_map = [];
        foreach ($allTechs as $tech) {
            $tech_map[strtolower(trim($tech['tech_name'] ?? $tech['name'] ?? ''))] = $tech['id'];
        }
        $dept_map = [];
        foreach ($allDepts as $dept) {
            $dept_map[strtolower(trim($dept['name'] ?? ''))] = $dept['id'];
        }

        if ($header) {
            foreach ($header as $idx => $col) {
                $col = strtolower(trim((string)$col));
                $normalizedCol = preg_replace('/[^a-z0-9]+/', ' ', $col);
                if (preg_match('/^fee (?:plan|package)(?: ([0-9]+))?$/', $normalizedCol, $m)) {
                    $feePlanColumns[(int)($m[1] ?? 1)] = $idx;
                    continue;
                }
                if (preg_match('/^billing mode(?: ([0-9]+))?$/', $normalizedCol, $m)) {
                    $billingModeColumns[(int)($m[1] ?? 1)] = $idx;
                    continue;
                }
                if (preg_match('/^installments?(?: ([0-9]+))?$/', $normalizedCol, $m)) {
                    $installmentColumns[(int)($m[1] ?? 1)] = $idx;
                    continue;
                }
                if (preg_match('/^(first )?due date(?: ([0-9]+))?$/', $normalizedCol, $m)) {
                    $firstDueDateColumns[(int)($m[2] ?? 1)] = $idx;
                    continue;
                }
                if (strpos($col, 'roll') !== false && strpos($col, 'enroll') === false) $col_map['roll'] = $idx;
                elseif (strpos($col, 'father') !== false && strpos($col, 'cnic') !== false) $col_map['father_cnic'] = $idx;
                elseif (strpos($col, 'father') !== false && (strpos($col, 'profession') !== false || strpos($col, 'occupation') !== false)) $col_map['father_profession'] = $idx;
                elseif (strpos($col, 'admission') !== false && (strpos($col, 'form') !== false || strpos($col, 'no') !== false || strpos($col, 'number') !== false)) $col_map['admission_form_no'] = $idx;
                elseif (strpos($col, 'form no') !== false || strpos($col, 'form number') !== false || strpos($col, 'application') !== false) $col_map['admission_form_no'] = $idx;
                elseif (strpos($col, 'concession') !== false || strpos($col, 'scholarship') !== false || strpos($col, 'freeship') !== false) $col_map['concession'] = $idx;
                elseif (strpos($col, 'religion') !== false) $col_map['religion'] = $idx;
                elseif (strpos($col, 'father') !== false) $col_map['father'] = $idx;
                elseif (strpos($col, 'name') !== false && strpos($col, 'father') === false) $col_map['name'] = $idx;
                elseif (strpos($col, 'parent') !== false) $col_map['parent_phone'] = $idx;
                elseif (strpos($col, 'phone') !== false || strpos($col, 'mobile') !== false) {
                    if ($col_map['phone'] === -1) $col_map['phone'] = $idx;
                }
                elseif (strpos($col, 'class') !== false) $col_map['class'] = $idx;
                elseif (strpos($col, 'section') !== false) $col_map['section'] = $idx;
                elseif (strpos($col, 'email') !== false) $col_map['email'] = $idx;
                elseif (strpos($col, 'program group') !== false || strpos($col, 'department') !== false || strpos($col, 'dept') !== false) $col_map['department'] = $idx;
                elseif (strpos($col, 'tech') !== false || (strpos($col, 'program') !== false && strpos($col, 'group') === false)) $col_map['technology'] = $idx;
                elseif (strpos($col, 'gender') !== false) $col_map['gender'] = $idx;
                elseif (strpos($col, 'dob') !== false || strpos($col, 'birth') !== false) $col_map['dob'] = $idx;
                elseif (strpos($col, 'address') !== false) $col_map['address'] = $idx;
                elseif (strpos($col, 'cnic') !== false || strpos($col, 'id card') !== false) $col_map['cnic'] = $idx;
                elseif (strpos($col, 'enroll') !== false || strpos($col, 'joining') !== false) $col_map['enrollment'] = $idx;
            }
        }

        if ($col_map['roll'] === -1) {
            $col_map = array_merge($col_map, ['roll'=>0, 'name'=>1, 'father'=>2, 'phone'=>3, 'class'=>4, 'section'=>5, 'email'=>6, 'technology'=>7]);
        }

        $feePlanMap = [];
        $planStmt = $this->conn->prepare("SELECT id, name, short_code, plan_type, total_amount FROM fee_plans WHERE institution_id = ? AND is_active = 1");
        if ($planStmt) {
            $planStmt->bind_param('i', $this->institutionId);
            $planStmt->execute();
            $planRes = $planStmt->get_result();
            while ($plan = $planRes->fetch_assoc()) {
                $pid = (int)$plan['id'];
                $keys = [$pid, $plan['name'] ?? '', $plan['short_code'] ?? '', self::derivePlanShortCode($plan)];
                foreach ($keys as $key) {
                    $key = strtolower(trim((string)$key));
                    if ($key !== '') $feePlanMap[$key] = $plan;
                }
            }
            $planStmt->close();
        }

        $cell = static function(array $row, int $idx, int $max = 255): string {
            return ($idx >= 0 && isset($row[$idx])) ? substr(trim((string)$row[$idx]), 0, $max) : '';
        };
        $parseDate = static function(?string $value, ?string $fallback = null): ?string {
            $value = trim((string)$value);
            if ($value === '') return $fallback;
            $ts = strtotime($value);
            return $ts ? date('Y-m-d', $ts) : $fallback;
        };
        $resolvePlan = static function(string $value) use ($feePlanMap): ?array {
            $key = strtolower(trim($value));
            if ($key === '') return null;
            if (isset($feePlanMap[$key])) return $feePlanMap[$key];
            if (preg_match('/^\[?([a-z0-9_-]+)\]?/i', $key, $m) && isset($feePlanMap[strtolower($m[1])])) {
                return $feePlanMap[strtolower($m[1])];
            }
            foreach ($feePlanMap as $mapKey => $plan) {
                if ($mapKey !== '' && (str_contains($mapKey, $key) || str_contains($key, $mapKey))) {
                    return $plan;
                }
            }
            return null;
        };

        $existing_rolls = [];
        $pre_stmt = $this->conn->prepare("SELECT roll_no FROM students WHERE institution_id = ?");
        $pre_stmt->bind_param("i", $this->institutionId);
        $pre_stmt->execute();
        $pre_res = $pre_stmt->get_result();
        while ($row = $pre_res->fetch_assoc()) {
            $existing_rolls[strtolower($row['roll_no'])] = true;
        }
        $pre_stmt->close();

        $shift = AcademicShiftService::names($this->conn, $this->institutionId)[0];
        $stmt = $this->conn->prepare("INSERT INTO students (institution_id, session_id, shift, roll_no, name, father_name, father_cnic, father_profession, religion, admission_form_no, gender, dob, address, cnic, phone, parent_phone, class_name, section, email, department_id, technology_id, fee_plan_id, enrollment_date, status, username) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            fclose($handle);
            return ['status' => 'error', 'message' => 'Unable to prepare student import statement.'];
        }
        $feePlanService = new StudentFeePlanService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
        $institutionData = $this->getInstitutionData();
        require_once(__DIR__ . '/LifecycleFeature.php');
        $hasLifecycle = LifecycleFeature::isAvailable($this->conn) && $this->activeSessionId !== null && $this->activeSessionId > 0;

        $imported = 0;
        $errors = 0;
        $details = [];
        $detailLimit = 50;
        $rowNumber = 1;
        require_once(__DIR__ . '/StudentCredentialService.php');
        require_once(__DIR__ . '/ProgramCapacityService.php');
        $credSvc = new StudentCredentialService($this->conn, $this->institutionId);
        $capacityService = new ProgramCapacityService($this->conn, $this->institutionId, $this->activeSessionId);
        $classService = new AcademicClassService($this->conn, $this->institutionId);
        $credSettings = $credSvc->getSettings();
        $forceChange = !empty($credSettings['force_password_change']) ? 1 : 0;

        $csv_rows = [];
        $csv_rows[] = ['Roll No', 'Student Name', 'Class', 'Section', 'Username', 'Initial Password'];

        while (($data = fgetcsv($handle, 0, ",")) !== FALSE) {
            $rowNumber++;
            $roll = $cell($data, $col_map['roll'], 50);
            $name = $cell($data, $col_map['name'], 255);
            $father = $cell($data, $col_map['father'], 255);
            $father_cnic = $cell($data, $col_map['father_cnic'], 20);
            $father_profession = $cell($data, $col_map['father_profession'], 100);
            $religion = $cell($data, $col_map['religion'], 50);
            $admission_form_no = $cell($data, $col_map['admission_form_no'], 50);
            $raw_phone = $cell($data, $col_map['phone'], 40);
            $raw_parent_phone = $cell($data, $col_map['parent_phone'], 40);
            $cls = $cell($data, $col_map['class'], 50);
            $sec = $cell($data, $col_map['section'], 50);
            $email = $cell($data, $col_map['email'], 255);
            $concession_type = self::normalizeAdmissionConcession($cell($data, $col_map['concession'], 80));

            $tech_name = ($col_map['technology'] != -1 && isset($data[$col_map['technology']])) ? strtolower(trim($data[$col_map['technology']])) : '';
            $tech_id = $tech_map[$tech_name] ?? null;

            $dept_name = ($col_map['department'] != -1 && isset($data[$col_map['department']])) ? strtolower(trim($data[$col_map['department']])) : '';
            $dept_id = $dept_map[$dept_name] ?? null;

            if ($isRestrictedRole && $userTechId > 0) {
                $tech_id = $userTechId;
            }

            $gen = ($col_map['gender'] != -1 && isset($data[$col_map['gender']])) ? ucfirst(strtolower(trim($data[$col_map['gender']]))) : null;
            if ($gen === 'M') $gen = 'Male';
            if ($gen === 'F') $gen = 'Female';
            if (!in_array($gen, ['Male', 'Female', 'Other'], true)) $gen = null;

            $date_of_birth = $parseDate($cell($data, $col_map['dob'], 30));

            $addr = ($col_map['address'] != -1 && isset($data[$col_map['address']])) ? trim($data[$col_map['address']]) : null;
            $nic = ($col_map['cnic'] != -1 && isset($data[$col_map['cnic']])) ? trim($data[$col_map['cnic']]) : null;
            $en_date = $parseDate(
                $cell($data, $col_map['enrollment'], 30),
                (new DateTimeImmutable('today', $this->instTz))->format('Y-m-d')
            );

            if (empty($roll) || empty($name)) {
                $errors++;
                if (count($details) < $detailLimit) $details[] = "Row {$rowNumber} skipped: Roll No and Name are required.";
                continue;
            }
            if (isset($existing_rolls[strtolower($roll)])) {
                $errors++;
                if (count($details) < $detailLimit) $details[] = "Row {$rowNumber} skipped: duplicate Roll No {$roll}.";
                continue;
            }
            $identity = $this->validateIdentityFields([
                'cnic' => $nic,
                'father_cnic' => $father_cnic,
                'dob' => $date_of_birth,
                'father_name' => $father,
                'phone' => $raw_phone,
                'parent_phone' => $raw_parent_phone,
            ]);
            if (empty($identity['valid'])) {
                $errors++;
                if (count($details) < $detailLimit) $details[] = "Row {$rowNumber} skipped: " . $identity['message'];
                continue;
            }
            $nic = $identity['values']['cnic'];
            $father_cnic = $identity['values']['father_cnic'];
            $date_of_birth = $identity['values']['dob'];
            $father = $identity['values']['father_name'];
            $phone_val = $identity['values']['phone'];
            $parent_phone_val = $identity['values']['parent_phone'];
            $classResolution = $classService->resolveForWrite($cls);
            if (!$classResolution['valid']) {
                $errors++;
                if (count($details) < $detailLimit) $details[] = "Row {$rowNumber} skipped: " . $classResolution['message'];
                continue;
            }
            $cls = $classResolution['class_name'];
            $sectionResolution = $classService->resolveSectionForWrite($cls, $sec);
            if (!$sectionResolution['valid']) {
                $errors++;
                if (count($details) < $detailLimit) $details[] = "Row {$rowNumber} skipped: " . $sectionResolution['message'];
                continue;
            }
            $sec = $sectionResolution['section'];

            $assignments = [];
            foreach ($feePlanColumns as $slot => $idx) {
                $planValue = $cell($data, $idx, 255);
                if ($planValue === '') continue;
                $plan = $resolvePlan($planValue);
                if (!$plan) {
                    $errors++;
                    if (count($details) < $detailLimit) $details[] = "Row {$rowNumber} skipped: fee package \"{$planValue}\" was not found.";
                    continue 2;
                }
                $mode = strtolower(str_replace([' ', '-'], '_', $cell($data, $billingModeColumns[$slot] ?? -1, 30)));
                if ($mode === 'onetime') $mode = 'one_time';
                if (!in_array($mode, ['one_time', 'annual', 'installments'], true)) $mode = 'annual';
                $assignments[] = [
                    'fee_plan_id' => (int)$plan['id'],
                    'billing_mode' => $mode,
                    'installment_count' => $mode === 'installments'
                        ? (($rawCount = $cell($data, $installmentColumns[$slot] ?? -1, 4)) !== '' ? (int)$rawCount : null)
                        : null,
                    'first_due_date' => $parseDate($cell($data, $firstDueDateColumns[$slot] ?? -1, 30), $en_date),
                ];
            }
            $valPlans = $feePlanService->validateAssignments(
                $assignments,
                $this->activeSessionId,
                $dept_id,
                $tech_id,
                $cls
            );
            if (!$valPlans['valid']) {
                $errors++;
                if (count($details) < $detailLimit) $details[] = "Row {$rowNumber} skipped: " . ($valPlans['message'] ?? 'invalid fee package assignment.');
                continue;
            }
            $sanitizedAssignments = $valPlans['assignments'];
            $fee_plan_id = $feePlanService->pickPrimaryPlanId($sanitizedAssignments);
            $initialStatus = !empty($sanitizedAssignments) ? 'pending_payment' : 'active';

            $gen_pass = $credSvc->generateDefaultPassword(['roll_no' => $roll, 'dob' => $date_of_birth, 'name' => $name], $credSettings);
            $hashed = password_hash($gen_pass, PASSWORD_DEFAULT);

            $this->conn->begin_transaction();
            try {
                if (!empty($tech_id)) {
                    if (empty($this->activeSessionId)) {
                        throw new DomainException('An active academic session is required to import students into a program.');
                    }
                    $capacityService->assertAndLockSeat(
                        (int)$tech_id,
                        (int)$this->activeSessionId,
                        null,
                        false,
                        null,
                        $userEmail,
                        null,
                        $cls
                    );
                }
                $userRes = $this->createStudentUserAccount($name, $email, $hashed, $roll, true, $forceChange);
                if (isset($userRes['error'])) throw new Exception($userRes['message'] ?? 'Account error');

                $gen_username = $userRes['username'];
                $stmt->bind_param("iissssssssssssssssiiissss",
                    $this->institutionId,
                    $this->activeSessionId,
                    $shift,
                    $roll,
                    $name,
                    $father,
                    $father_cnic,
                    $father_profession,
                    $religion,
                    $admission_form_no,
                    $gen,
                    $date_of_birth,
                    $addr,
                    $nic,
                    $phone_val,
                    $parent_phone_val,
                    $cls,
                    $sec,
                    $email,
                    $dept_id,
                    $tech_id,
                    $fee_plan_id,
                    $en_date,
                    $initialStatus,
                    $gen_username
                );

                if ($stmt->execute()) {
                    $studentId = (int)$this->conn->insert_id;
                    if ($hasLifecycle) {
                        $resolvedDeptId = (int)($dept_id ?? 0);
                        if ($resolvedDeptId <= 0 && !empty($tech_id)) {
                            $dLookup = $this->conn->prepare("
                                SELECT t.dept_id
                                FROM technologies t
                                JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL
                                WHERE t.id = ? AND d.institution_id = ?
                                LIMIT 1
                            ");
                            if ($dLookup) {
                                $dLookup->bind_param("ii", $tech_id, $this->institutionId);
                                $dLookup->execute();
                                $resolvedDeptId = (int)($dLookup->get_result()->fetch_assoc()['dept_id'] ?? 0);
                                $dLookup->close();
                            }
                        }
                        if ($resolvedDeptId <= 0) {
                            $firstDept = $this->conn->query("SELECT id FROM departments WHERE archived_at IS NULL AND institution_id = {$this->institutionId} ORDER BY id ASC LIMIT 1");
                            if ($firstDept && ($fdRow = $firstDept->fetch_assoc())) {
                                $resolvedDeptId = (int)$fdRow['id'];
                            }
                        }

                        $academic_class_id = null;
                        $acStmt = $this->conn->prepare("SELECT id FROM academic_classes WHERE institution_id = ? AND class_name = ? LIMIT 1");
                        if ($acStmt) {
                            $acStmt->bind_param("is", $this->institutionId, $cls);
                            $acStmt->execute();
                            $acRes = $acStmt->get_result()->fetch_assoc();
                            if ($acRes) {
                                $academic_class_id = (int)$acRes['id'];
                            }
                            $acStmt->close();
                        }

                        $admissionType = 'regular';
                        $admKey = 'csv_import:' . $studentId;
                        $admRemarks = 'CSV student import';
                        $saStmt = $this->conn->prepare("
                            INSERT INTO student_admissions (
                                institution_id, student_id, roll_number, admission_form_no,
                                academic_session_id, department_id, technology_id, academic_class_id,
                                class_name, section, admission_type, shift, status,
                                admission_date, concession_type, legacy_source, legacy_import_key,
                                remarks
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'csv_import', ?, ?)
                        ");
                        if (!$saStmt) {
                            throw new Exception('Unable to prepare imported admission record: ' . $this->conn->error);
                        }
                        $saStmt->bind_param(
                            "iissiiiisssssssss",
                            $this->institutionId,
                            $studentId,
                            $roll,
                            $admission_form_no,
                            $this->activeSessionId,
                            $resolvedDeptId,
                            $tech_id,
                            $academic_class_id,
                            $cls,
                            $sec,
                            $admissionType,
                            $shift,
                            $initialStatus,
                            $en_date,
                            $concession_type,
                            $admKey,
                            $admRemarks
                        );
                        if (!$saStmt->execute()) {
                            throw new Exception('Unable to create imported admission record: ' . $saStmt->error);
                        }
                        $newAdmissionId = (int)$this->conn->insert_id;
                        $saStmt->close();

                        $shStmt = $this->conn->prepare("
                            INSERT INTO student_admission_status_history (
                                institution_id, student_id, admission_id, action_type,
                                status_before, status_after, effective_date, reason, remarks,
                                new_roll_number, new_session_id, new_department_id, new_technology_id,
                                new_shift, new_admission_type, legacy_source
                            ) VALUES (?, ?, ?, 'enroll', 'new', ?, ?, 'CSV Student Import', ?, ?, ?, ?, ?, ?, ?, 'csv_import')
                        ");
                        if ($shStmt) {
                            $histRemarks = "Concession: {$concession_type}";
                            $shStmt->bind_param(
                                "iiissssiiiss",
                                $this->institutionId,
                                $studentId,
                                $newAdmissionId,
                                $initialStatus,
                                $en_date,
                                $histRemarks,
                                $roll,
                                $this->activeSessionId,
                                $resolvedDeptId,
                                $tech_id,
                                $shift,
                                $admissionType
                            );
                            $shStmt->execute();
                            $shStmt->close();
                        }
                    }

                    if (!empty($sanitizedAssignments) && $studentId > 0) {
                        $blockReason = 'Admission pending the admission fee and tuition installment #1.';
                        $blockUser = $this->conn->prepare("UPDATE users SET blocked = 1, suspension_reason = ? WHERE username = ? AND institution_id = ?");
                        $blockUser->bind_param("ssi", $blockReason, $gen_username, $this->institutionId);
                        $blockUser->execute();
                        $blockUser->close();

                        $feeRes = $feePlanService->saveAssignmentsAndGenerateInvoices(
                            $studentId,
                            $sanitizedAssignments,
                            $userEmail,
                            $institutionData,
                            $this->activeSessionId,
                            $en_date,
                            true
                        );
                        if (($feeRes['status'] ?? '') !== 'success') {
                            throw new Exception($feeRes['message'] ?? 'Failed to configure fee package assignments.');
                        }
                    }
                    $this->conn->commit();
                    $imported++;
                    if (count($details) < $detailLimit) $details[] = "Row {$rowNumber} imported: {$roll} ({$name}).";
                    $csv_rows[] = [$roll, $name, $cls, $sec, $gen_username, $gen_pass];
                    $existing_rolls[strtolower($roll)] = true;
                } else {
                    throw new Exception("Student insert failed: " . $stmt->error);
                }
            } catch (Throwable $e) {
                $this->conn->rollback();
                $errors++;
                if (count($details) < $detailLimit) $details[] = "Row {$rowNumber} skipped: " . $e->getMessage();
            }
        }
        fclose($handle);
        $stmt->close();

        // Generate download CSV
        $output = fopen('php://temp', 'r+');
        foreach ($csv_rows as $csvRow) {
            fputcsv($output, $csvRow);
        }
        rewind($output);
        $csvString = stream_get_contents($output);
        fclose($output);

        logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_CSV_IMPORT", "Imported $imported students ($errors errors/skipped)");

        return [
            'status' => 'success',
            'imported' => $imported,
            'errors' => $errors,
            'details' => $details,
            'csv' => ($imported > 0) ? $csvString : null,
            'message' => "Successfully imported $imported students." . ($errors > 0 ? " ($errors skipped/errors)" : "")
        ];
    }

    /**
     * Save Bulk Performance Marks
     */
    public function saveBulkPerformanceConfigurable(int $eventId, array $scores, string $userEmail, array $user_tech_ids = [], bool $is_restricted_role = false): array {
        if ($eventId <= 0 || empty($scores)) {
            return ['status' => 'error', 'message' => 'Invalid assessment event or empty scores list.'];
        }

        // Fetch event details and verify scope
        $q = "SELECT e.category_id, e.max_marks, e.date_conducted, e.title, e.subject_id, e.academic_session_id,
                     subj.technology_id, subj.class_name, subj.section
              FROM assessment_events e
              JOIN subjects subj ON e.subject_id = subj.id AND subj.institution_id = e.institution_id
              WHERE e.id = ? AND e.institution_id = ? AND e.status = 'Active'";

        if ($is_restricted_role && !empty($user_tech_ids)) {
            $ids = implode(',', array_map('intval', $user_tech_ids));
            $q .= " AND subj.technology_id IN ($ids)";
        }

        $evtStmt = $this->conn->prepare($q);
        if (!$evtStmt) return ['status' => 'error', 'message' => 'Failed to prepare event query.'];

        $evtStmt->bind_param("ii", $eventId, $this->institutionId);
        $evtStmt->execute();
        $evtRes = $evtStmt->get_result();
        if ($evtRes->num_rows === 0) {
            $evtStmt->close();
            return ['status' => 'error', 'message' => 'Assessment event not found, is closed, or you lack permission.'];
        }
        $event = $evtRes->fetch_assoc();
        $evtStmt->close();

        $catId = $event['category_id'];
        $subjectId = $event['subject_id'];
        $max_marks = floatval($event['max_marks']);
        if ($max_marks <= 0 || $max_marks > 999.99) {
            return ['status' => 'error', 'message' => 'Check the assessment maximum before saving marks.'];
        }
        $examDate = $event['date_conducted'] ?: date('Y-m-d');
        $examType = $event['title']; // Fallback for legacy displays
        $eventSessionId = (int)$event['academic_session_id'];
        $eventClass = (string)($event['class_name'] ?? '');
        $eventSection = (string)($event['section'] ?? '');
        $eventTechnologyId = (int)($event['technology_id'] ?? 0);

        $ins_stmt = $this->conn->prepare("INSERT INTO performance (institution_id, student_id, subject_id, percentage, exam_date, exam_type, marks, max_marks, assessment_event_id, category_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $upd_stmt = $this->conn->prepare("UPDATE performance SET marks = ?, percentage = ?, updated_at = NOW() WHERE assessment_event_id = ? AND student_id = ? AND institution_id = ?");
        $chk_stmt = $this->conn->prepare("SELECT id FROM performance WHERE assessment_event_id = ? AND student_id = ? AND institution_id = ?");
        $studentScopeStmt = $this->conn->prepare("SELECT id FROM students
            WHERE id = ? AND institution_id = ? AND status = 'active' AND session_id = ?
              AND (? = '' OR class_name = ?)
              AND (? = '' OR section = ?)
              AND (? = 0 OR technology_id = ?)");
        if (!$ins_stmt || !$upd_stmt || !$chk_stmt || !$studentScopeStmt) {
            foreach ([$ins_stmt, $upd_stmt, $chk_stmt, $studentScopeStmt] as $stmt) {
                if ($stmt) $stmt->close();
            }
            return ['status' => 'error', 'message' => 'Failed to prepare performance queries.'];
        }

        $insertedCount = 0;
        $updatedCount = 0;

        if (!$this->conn->begin_transaction()) return ['status'=>'error','message'=>'Transaction unavailable.'];
        try {
            foreach ($scores as $sid => $score) {
                if ($score === null || (is_string($score) && trim($score) === '')) continue;
                if (!is_int($sid) || $sid <= 0) {
                    throw new InvalidArgumentException('Invalid student identifier. Reload the roster and try again.');
                }

                $studentScopeStmt->bind_param('iiissssii', $sid, $this->institutionId, $eventSessionId,
                    $eventClass, $eventClass, $eventSection, $eventSection, $eventTechnologyId, $eventTechnologyId);
                $studentScopeStmt->execute();
                if (!$studentScopeStmt->get_result()->fetch_assoc()) continue;

                if ((!is_string($score) && !is_int($score) && !is_float($score))
                    || !preg_match('/^(?:[0-9]+(?:\.[0-9]{0,2})?|\.[0-9]{1,2})$/D', trim((string)$score))
                    || (float)$score > $max_marks) {
                    throw new InvalidArgumentException("Enter marks from 0 to $max_marks with up to two decimal places. No marks were saved.");
                }
                $marks = (float)$score;
                $percentage = $marks / $max_marks * 100;

                // Check if result already exists for this event and student
                $chk_stmt->bind_param("iii", $eventId, $sid, $this->institutionId);
                $chk_stmt->execute();
                $exists = $chk_stmt->get_result()->num_rows > 0;

                if ($exists) {
                    $upd_stmt->bind_param("ddiii", $marks, $percentage, $eventId, $sid, $this->institutionId);
                    if (!$upd_stmt->execute()) throw new RuntimeException('Performance write failed.');
                    $updatedCount++;
                } else {
                    $ins_stmt->bind_param("iiidssddii", $this->institutionId, $sid, $subjectId, $percentage, $examDate, $examType, $marks, $max_marks, $eventId, $catId);
                    if (!$ins_stmt->execute()) throw new RuntimeException('Performance write failed.');
                    $insertedCount++;
                }
            }
            $ins_stmt->close();
            $upd_stmt->close();
            $chk_stmt->close();
            $studentScopeStmt->close();

            $total = $insertedCount + $updatedCount;
            if (!$total) throw new InvalidArgumentException('No eligible marks to save.');
            $audited = logAdminAction($this->conn, $this->institutionId, $userEmail, "ASSESSMENT_MARKS_SAVED", "Recorded marks for Assessment Event ID: $eventId (Inserted: $insertedCount, Updated: $updatedCount)");
            if (!$audited || !$this->conn->commit()) throw new RuntimeException('Performance audit or commit failed.');
            return ['status' => 'success', 'message' => "Performance records saved. New: $insertedCount, Updated: $updatedCount."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ($e instanceof InvalidArgumentException) return ['status'=>'error','message'=>$e->getMessage()];
            error_log('Student performance save failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to save performance records. Please try again or contact an administrator.'];
        }
    }

    /**
     * Get Promotion History (JSON Fetch)
     */
    public function getPromotionHistory(bool $isRestrictedRole, ?int $userTechId): array {
        $sql = "SELECT h.*, s.name as student_name, s.roll_no
                FROM student_promotion_history h
                JOIN students s ON h.student_id = s.id
                WHERE h.institution_id = ?";

        if ($isRestrictedRole && $userTechId > 0) {
            $sql .= " AND s.technology_id = ?";
        }
        $sql .= " ORDER BY h.promotion_date DESC LIMIT 100";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];

        if ($isRestrictedRole && $userTechId > 0) {
            $stmt->bind_param("ii", $this->institutionId, $userTechId);
        } else {
            $stmt->bind_param("i", $this->institutionId);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($r = $res->fetch_assoc()) $out[] = $r;
        $stmt->close();
        return $out;
    }

    /**
     * Get Students by Class (JSON Fetch)
     */
    public function getStudentsByClass(string $className, bool $isRestrictedRole, ?int $userTechId): array {
        $sql = "SELECT id, name, roll_no FROM students WHERE institution_id = ? AND class_name = ? AND status = 'active'";
        if ($isRestrictedRole && $userTechId > 0) {
            $sql .= " AND technology_id = ?";
        }
        $sql .= " ORDER BY roll_no";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];

        if ($isRestrictedRole && $userTechId > 0) {
            $stmt->bind_param("isi", $this->institutionId, $className, $userTechId);
        } else {
            $stmt->bind_param("is", $this->institutionId, $className);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($r = $res->fetch_assoc()) $out[] = $r;
        $stmt->close();
        return $out;
    }

    /**
     * Get Paginated Students with Dynamic Filtering
     */
    public function getAdmissionQueueCounts(?int $sessionId, array $userTechIds, bool $isRestrictedRole, ?int $technologyId = null): array {
        $readySql = $this->admissionProfileCompleteSql('s');
        require_once __DIR__ . '/LifecycleFeature.php';
        $sessionScopedLifecycle = $sessionId !== null
            && $sessionId > 0
            && LifecycleFeature::isAvailable($this->conn);
        $from = 'FROM students s';
        $params = [];
        $types = '';
        $technologyAlias = 's';

        if ($sessionScopedLifecycle) {
            $from .= ' JOIN student_admissions sa_scope
                         ON sa_scope.student_id = s.id
                        AND sa_scope.institution_id = s.institution_id
                        AND sa_scope.academic_session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
            $technologyAlias = 'sa_scope';
        }

        $where = 'WHERE s.institution_id = ?';
        $params[] = $this->institutionId;
        $types .= 'i';
        if (!$sessionScopedLifecycle && $sessionId !== null && $sessionId > 0) {
            $where .= ' AND s.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        $queueClassAlias = $sessionScopedLifecycle ? 'sa_scope' : 's';
        $where .= " AND EXISTS (
            SELECT 1
            FROM academic_classes ac_admission_queue
            WHERE ac_admission_queue.institution_id = {$queueClassAlias}.institution_id
              AND ac_admission_queue.class_name = {$queueClassAlias}.class_name
              AND ac_admission_queue.academic_year_no = 1
        )";
        $allowedTechIds = array_values(array_filter(array_map('intval', $userTechIds), static fn(int $id): bool => $id > 0));
        if ($isRestrictedRole && $technologyId !== null && $technologyId > 0 && !in_array($technologyId, $allowedTechIds, true)) {
            $technologyId = null;
        }
        if ($technologyId !== null && $technologyId > 0) {
            $where .= " AND {$technologyAlias}.technology_id = ?";
            $params[] = $technologyId;
            $types .= 'i';
        } elseif ($isRestrictedRole) {
            if (!$allowedTechIds) {
                return ['awaiting_payment' => 0, 'details_missing' => 0, 'ready' => 0, 'confirmed' => 0];
            }
            $where .= " AND {$technologyAlias}.technology_id IN (" . implode(',', array_fill(0, count($allowedTechIds), '?')) . ')';
            $params = array_merge($params, $allowedTechIds);
            $types .= str_repeat('i', count($allowedTechIds));
        }

        $stmt = $this->conn->prepare("
            SELECT
                COUNT(DISTINCT CASE WHEN s.status = 'pending_payment' THEN s.id END) AS awaiting_payment,
                COUNT(DISTINCT CASE WHEN s.status = 'pending_confirmation' AND NOT {$readySql} THEN s.id END) AS details_missing,
                COUNT(DISTINCT CASE WHEN s.status = 'pending_confirmation' AND {$readySql} THEN s.id END) AS ready,
                COUNT(DISTINCT CASE WHEN s.status = 'active' THEN s.id END) AS confirmed
            {$from}
            {$where}
        ");
        if (!$stmt) {
            return ['awaiting_payment' => 0, 'details_missing' => 0, 'ready' => 0, 'confirmed' => 0];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        return [
            'awaiting_payment' => (int)($row['awaiting_payment'] ?? 0),
            'details_missing' => (int)($row['details_missing'] ?? 0),
            'ready' => (int)($row['ready'] ?? 0),
            'confirmed' => (int)($row['confirmed'] ?? 0),
        ];
    }

    public function getStudentsPaginated(array $filters, array $userTechIds, bool $isRestrictedRole): array {
        $class_filter = $filters['class'] ?? '';
        $section_filter = $filters['section'] ?? '';
        $shift_filter = trim((string)($filters['shift'] ?? ''));
        if (!in_array($shift_filter, array_merge([''], AcademicShiftService::names($this->conn, $this->institutionId, true)), true)) {
            $shift_filter = '';
        }
        $status_filter = $filters['status'] ?? 'active';
        $session_filter = ($filters['session'] ?? null) === 'all' ? -1 : (!empty($filters['session']) ? (int)$filters['session'] : null);
        $technology_filter = !empty($filters['technology']) ? intval($filters['technology']) : '';
        $search_roll = trim($filters['search_roll'] ?? '');
        $photoStatus = strtolower(trim((string)($filters['photo_status'] ?? 'all')));
        if (!in_array($photoStatus, ['all', 'has', 'missing'], true)) {
            $photoStatus = 'all';
        }
        $studentsContext = strtolower(trim((string)($filters['context'] ?? 'academic')));
        $isAdmissionContext = $studentsContext === 'admission';
        $isAcademicContext = $studentsContext === 'academic';
        $isExaminationContext = $studentsContext === 'examination';
        $sbteStatus = strtolower(trim((string)($filters['sbte_status'] ?? 'all')));
        $allowedSbteStatuses = $isExaminationContext
            ? ['all', 'not_issued', 'awaiting_return', 'received', 'sent']
            : ($isAcademicContext ? ['all', 'not_issued', 'awaiting_return', 'received'] : ['all']);
        if (!in_array($sbteStatus, $allowedSbteStatuses, true)) {
            $sbteStatus = 'all';
        }
        $admissionQueue = strtolower(trim((string)($filters['admission_queue'] ?? '')));
        if (!$isAdmissionContext || !in_array($admissionQueue, ['awaiting_payment', 'details_missing', 'ready', 'confirmed'], true)) {
            $admissionQueue = '';
        } elseif ($admissionQueue !== '') {
            $status_filter = 'all';
        }
        if (!$isAdmissionContext && in_array($status_filter, ['pending_payment', 'pending_confirmation'], true)) {
            $status_filter = 'active';
        }
        $page = max(1, intval($filters['page'] ?? 1));
        $showAll = (($filters['limit'] ?? 24) === 'all');
        $limit = $showAll ? 1 : intval($filters['limit'] ?? 24);
        if (!$showAll && !in_array($limit, [12, 24, 48, 96], true)) $limit = 24;
        $offset = ($page - 1) * $limit;

        $use_multi_tech = false;
        if ($isRestrictedRole && !empty($userTechIds)) {
            if (empty($technology_filter) || !in_array($technology_filter, $userTechIds)) {
                $technology_filter = '';
                $use_multi_tech = true;
            }
        }

        require_once __DIR__ . '/LifecycleFeature.php';
        $hasLifecycle = LifecycleFeature::isAvailable($this->conn);
        $querySessionId = $session_filter ?: $this->activeSessionId;
        $sessionScopedLifecycle = $hasLifecycle && $querySessionId !== null && $querySessionId > 0;

        $selectedSessionIsActive = false;
        if ($sessionScopedLifecycle) {
            $sessStmt = $this->conn->prepare("SELECT is_active FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
            if ($sessStmt) {
                $sessId = (int)$querySessionId;
                $sessStmt->bind_param("ii", $sessId, $this->institutionId);
                $sessStmt->execute();
                $selectedSessionIsActive = !empty($sessStmt->get_result()->fetch_assoc()['is_active']);
                $sessStmt->close();
            }
        }

        $sbteJoinSql = ($isExaminationContext || $isAcademicContext)
            ? " LEFT JOIN student_sbte_registrations sbte_scope
                  ON sbte_scope.student_id = students.id
                 AND sbte_scope.institution_id = students.institution_id
                 AND sbte_scope.academic_session_id = sa_scope.academic_session_id
                LEFT JOIN (
                    SELECT institution_id, registration_id, SUM(COALESCE(amount, 0)) AS total_amount,
                           SUM(CASE WHEN sequence_no > 1 THEN COALESCE(amount, 0) ELSE 0 END) AS late_fee_total,
                           COUNT(*) AS payment_rounds, MAX(bank_submission_date) AS latest_bank_date,
                           SUBSTRING_INDEX(GROUP_CONCAT(NULLIF(challan_number, '') ORDER BY sequence_no DESC SEPARATOR '||'), '||', 1) AS latest_challan
                    FROM student_sbte_fee_entries GROUP BY institution_id, registration_id
                ) sbte_fee_scope ON sbte_fee_scope.institution_id = sbte_scope.institution_id AND sbte_fee_scope.registration_id = sbte_scope.id"
            : '';
        if ($sessionScopedLifecycle) {
            $where = " FROM students
                       JOIN student_admissions sa_scope
                         ON sa_scope.student_id = students.id
                        AND sa_scope.institution_id = students.institution_id
                        AND sa_scope.academic_session_id = ?
                       {$sbteJoinSql}
                       WHERE students.institution_id = ?";
            $params = [(int)$querySessionId, $this->institutionId];
            $types = 'ii';
        } else {
            $registrationJoin = ($isExaminationContext || $isAcademicContext)
                ? " LEFT JOIN student_sbte_registrations sbte_scope
                      ON sbte_scope.institution_id = students.institution_id
                     AND sbte_scope.student_id = students.id
                     AND sbte_scope.academic_session_id = students.session_id"
                : '';
            $where = " FROM students {$registrationJoin} WHERE students.institution_id = ?";
            $params = [$this->institutionId];
            $types = 'i';
        }

        // Restricted academic users without an explicit program assignment have
        // no student scope. Keep list access consistent with update/read guards.
        if ($isRestrictedRole && empty($userTechIds)) {
            $where .= " AND 1 = 0";
        }

        if (!$sessionScopedLifecycle && $querySessionId !== null && $querySessionId != -1) {
            $where .= " AND students.session_id = ?";
            $params[] = $querySessionId;
            $types .= 'i';
        }

        if ($isAdmissionContext) {
            $admissionClassAlias = $sessionScopedLifecycle ? 'sa_scope' : 'students';
            $where .= " AND EXISTS (
                SELECT 1
                FROM academic_classes ac_admission_queue
                WHERE ac_admission_queue.institution_id = {$admissionClassAlias}.institution_id
                  AND ac_admission_queue.class_name = {$admissionClassAlias}.class_name
                  AND ac_admission_queue.academic_year_no = 1
            )";
        }

        if (!$isAdmissionContext) {
            $where .= " AND students.status NOT IN ('pending_payment', 'pending_confirmation')";
        }

        if ($admissionQueue === 'awaiting_payment') {
            $where .= " AND students.status = 'pending_payment'";
        } elseif ($admissionQueue === 'details_missing') {
            $where .= " AND students.status = 'pending_confirmation' AND NOT " . $this->admissionProfileCompleteSql('students');
        } elseif ($admissionQueue === 'ready') {
            $where .= " AND students.status = 'pending_confirmation' AND " . $this->admissionProfileCompleteSql('students');
        } elseif ($admissionQueue === 'confirmed') {
            $where .= " AND students.status = 'active'";
        }

        if ($status_filter !== 'all') {
            if ($sessionScopedLifecycle && $status_filter === 'active') {
                if ($selectedSessionIsActive) {
                    $where .= " AND sa_scope.status = 'active'";
                }
            } elseif ($sessionScopedLifecycle && in_array($status_filter, ['pending_payment', 'pending_confirmation'], true)) {
                $where .= " AND (students.status = ? OR sa_scope.status = ?)";
                array_push($params, $status_filter, $status_filter);
                $types .= 'ss';
            } else {
                $where .= " AND students.status = ?";
                $params[] = $status_filter;
                $types .= 's';
            }
        }

        if (!empty($class_filter)) {
            $where .= $sessionScopedLifecycle ? " AND sa_scope.class_name = ?" : " AND students.class_name = ?";
            $params[] = $class_filter;
            $types .= 's';
        }

        if (!empty($section_filter)) {
            $where .= $sessionScopedLifecycle ? " AND sa_scope.section = ?" : " AND students.section = ?";
            $params[] = $section_filter;
            $types .= 's';
        }

        if ($shift_filter !== '') {
            $where .= $sessionScopedLifecycle ? " AND sa_scope.shift = ?" : " AND students.shift = ?";
            $params[] = $shift_filter;
            $types .= 's';
        }

        // Concession filter (uses student_admissions.concession_type when lifecycle schema available)
        $concession_filter = trim($filters['concession'] ?? '');
        if ($concession_filter !== '' && $concession_filter !== 'all') {
            $validConcessionFilterValues = ['None', 'Half', 'Quarter', 'Full', 'Re-Adm', 'Custom/Legacy', 'Exempted'];
            if ($concession_filter === 'any') {
                // Any student with a non-None concession
                if ($sessionScopedLifecycle) {
                    $where .= " AND sa_scope.concession_type NOT IN ('None', '')";
                } elseif ($hasLifecycle) {
                    $where .= " AND EXISTS (SELECT 1 FROM student_admissions sa_c WHERE sa_c.student_id = students.id AND sa_c.institution_id = students.institution_id AND sa_c.concession_type NOT IN ('None', '') ORDER BY sa_c.id DESC LIMIT 1)";
                }
            } elseif (in_array($concession_filter, $validConcessionFilterValues, true)) {
                if ($sessionScopedLifecycle) {
                    $where .= " AND sa_scope.concession_type = ?";
                    $params[] = $concession_filter;
                    $types .= 's';
                } elseif ($hasLifecycle) {
                    $where .= " AND EXISTS (SELECT 1 FROM student_admissions sa_c WHERE sa_c.student_id = students.id AND sa_c.institution_id = students.institution_id AND sa_c.concession_type = ? ORDER BY sa_c.id DESC LIMIT 1)";
                    $params[] = $concession_filter;
                    $types .= 's';
                }
            }
        }

        // Previous Academic Record status filter (complete vs pending)
        $academic_record_filter = strtolower(trim((string)($filters['academic_record'] ?? 'all')));
        if ($academic_record_filter === 'pending') {
            $where .= " AND students.previous_academic_record_status = 'pending'";
        } elseif ($academic_record_filter === 'complete') {
            $where .= " AND (students.previous_academic_record_status = 'complete' OR students.previous_academic_record_status IS NULL)";
        }

        if ($photoStatus === 'has') {
            $where .= " AND LOWER(COALESCE(TRIM(students.student_image), '')) NOT IN ('', 'student_default.png', 'placeholder.png', 'user-placeholder.png')";
        } elseif ($photoStatus === 'missing') {
            $where .= " AND LOWER(COALESCE(TRIM(students.student_image), '')) IN ('', 'student_default.png', 'placeholder.png', 'user-placeholder.png')";
        }

        if ($use_multi_tech) {
            $tech_ph = implode(',', array_fill(0, count($userTechIds), '?'));
            $technologyColumn = $sessionScopedLifecycle ? 'sa_scope.technology_id' : 'students.technology_id';
            $where .= " AND {$technologyColumn} IN ($tech_ph)";
            $params = array_merge($params, $userTechIds);
            $types .= str_repeat('i', count($userTechIds));
        } elseif (!empty($technology_filter)) {
            $technologyColumn = $sessionScopedLifecycle ? 'sa_scope.technology_id' : 'students.technology_id';
            $where .= " AND {$technologyColumn} = ?";
            $params[] = $technology_filter;
            $types .= 'i';
        }

        if (!empty($search_roll)) {
            if ($hasLifecycle) {
                $admissionRollSearch = $sessionScopedLifecycle ? " OR sa_scope.roll_number LIKE ?" : "";
                $where .= " AND (students.roll_no LIKE ? OR students.old_roll_no LIKE ? OR students.name LIKE ? OR students.username LIKE ?{$admissionRollSearch} OR EXISTS (SELECT 1 FROM student_admission_roll_history rh WHERE rh.student_id = students.id AND rh.institution_id = ? AND (rh.old_roll_number LIKE ? OR rh.new_roll_number LIKE ?)))";
                $search_like = '%' . $search_roll . '%';
                array_push($params, $search_like, $search_like, $search_like, $search_like);
                $types .= 'ssss';
                if ($sessionScopedLifecycle) {
                    $params[] = $search_like;
                    $types .= 's';
                }
                array_push($params, $this->institutionId, $search_like, $search_like);
                $types .= 'iss';
            } else {
                $where .= " AND (students.roll_no LIKE ? OR students.old_roll_no LIKE ? OR students.name LIKE ? OR students.username LIKE ?)";
                $search_like = '%' . $search_roll . '%';
                array_push($params, $search_like, $search_like, $search_like, $search_like);
                $types .= 'ssss';
            }
        }

        // Count the full filtered roster once, before applying the selected SBTE card or pagination.
        $sbteCounts = [];
        if ($isExaminationContext || $isAcademicContext) {
            $sentStatus = $isAcademicContext ? 'received' : 'sent';
            $stage = "CASE WHEN sbte_scope.sbte_forward_date IS NOT NULL THEN '{$sentStatus}'
                           WHEN sbte_scope.form_returned_date IS NOT NULL THEN 'received'
                           WHEN sbte_scope.form_issue_date IS NOT NULL THEN 'awaiting_return'
                           ELSE 'not_issued' END";
            $count_query = "SELECT {$stage} AS registration_stage, COUNT(*) AS total {$where} GROUP BY registration_stage";
            $sbteCounts = array_fill_keys($allowedSbteStatuses, 0);
        } else {
            $count_query = "SELECT COUNT(*) AS total" . $where;
        }
        $count_stmt = $this->conn->prepare($count_query);
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $counts = $count_stmt->get_result();
        if ($sbteCounts) {
            while ($row = $counts->fetch_assoc()) {
                $sbteCounts[$row['registration_stage']] = (int)$row['total'];
                $sbteCounts['all'] += (int)$row['total'];
            }
            $total = $sbteCounts[$sbteStatus];
            if ($sbteStatus !== 'all') {
                $where .= " AND ({$stage}) = ?";
                $params[] = $sbteStatus;
                $types .= 's';
            }
        } else {
            $total = (int)($counts->fetch_assoc()['total'] ?? 0);
        }
        $count_stmt->close();

        if ($showAll) {
            $limit = max(1, $total);
            $page = 1;
            $offset = 0;
            $totalPages = 1;
        } else {
            $totalPages = max(1, intval(ceil($total / $limit)));
            if ($page > $totalPages) {
                $page = $totalPages;
                $offset = ($page - 1) * $limit;
            }
        }

        $transferredMatchSql = "'' AS transferred_roll_match";
        $selectParams = [];
        $selectTypes = '';
        if ($hasLifecycle && $search_roll !== '') {
            $transferredMatchSql = "COALESCE((
                SELECT rh_transferred.old_roll_number
                FROM student_admission_roll_history rh_transferred
                WHERE rh_transferred.student_id = students.id
                  AND rh_transferred.institution_id = students.institution_id
                  AND LOWER(rh_transferred.change_type) LIKE '%transfer%'
                  AND rh_transferred.old_roll_number LIKE ?
                ORDER BY rh_transferred.id DESC
                LIMIT 1
            ), '') AS transferred_roll_match";
            $selectParams[] = '%' . $search_roll . '%';
            $selectTypes = 's';
        }

        $transferFromRollSql = static function (string $admissionAlias, string $actionType, string $columnAlias): string {
            return "COALESCE((
                SELECT sh_transfer.old_roll_number
                FROM student_admission_status_history sh_transfer
                WHERE sh_transfer.student_id = students.id
                  AND sh_transfer.institution_id = students.institution_id
                  AND sh_transfer.admission_id = {$admissionAlias}.id
                  AND sh_transfer.action_type = '{$actionType}'
                ORDER BY sh_transfer.id DESC
                LIMIT 1
            ), '') AS {$columnAlias}";
        };
        $sessionTechnologyTransferSql = $transferFromRollSql('sa_scope', 'transfer_technology', 'technology_transfer_from_roll');
        $currentTechnologyTransferSql = $transferFromRollSql('sa', 'transfer_technology', 'technology_transfer_from_roll');
        $sessionShiftTransferSql = $transferFromRollSql('sa_scope', 'transfer_shift', 'shift_transfer_from_roll');
        $currentShiftTransferSql = $transferFromRollSql('sa', 'transfer_shift', 'shift_transfer_from_roll');

        $sbteSelectSql = !($isExaminationContext || $isAcademicContext)
            ? "NULL AS sbte_registration_form_number,
               NULL AS sbte_total_fees,
               NULL AS sbte_late_fee_total,
               NULL AS sbte_payment_rounds,
               NULL AS sbte_bank_date,
               NULL AS sbte_challan_number,
               NULL AS sbte_form_issue_date,
               NULL AS sbte_form_returned_date,
               NULL AS sbte_forward_date,
               NULL AS sbte_lifecycle_status"
            : ($sessionScopedLifecycle
            ? "sbte_scope.registration_form_number AS sbte_registration_form_number,
               COALESCE(sbte_fee_scope.total_amount, sbte_scope.total_fees) AS sbte_total_fees,
               COALESCE(sbte_fee_scope.late_fee_total, 0) AS sbte_late_fee_total,
               COALESCE(sbte_fee_scope.payment_rounds, 0) AS sbte_payment_rounds,
               COALESCE(sbte_fee_scope.latest_bank_date, sbte_scope.received_date) AS sbte_bank_date,
               COALESCE(sbte_fee_scope.latest_challan, sbte_scope.challan_number) AS sbte_challan_number,
               sbte_scope.form_issue_date AS sbte_form_issue_date,
               sbte_scope.form_returned_date AS sbte_form_returned_date,
               sbte_scope.sbte_forward_date AS sbte_forward_date,
               CASE
                   WHEN sbte_scope.sbte_forward_date IS NOT NULL THEN 'sent'
                   WHEN sbte_scope.form_returned_date IS NOT NULL THEN 'received'
                   WHEN sbte_scope.form_issue_date IS NOT NULL THEN 'awaiting_return'
                   ELSE 'not_issued'
               END AS sbte_lifecycle_status"
            : "(SELECT r.registration_form_number FROM student_sbte_registrations r WHERE r.institution_id = students.institution_id AND r.student_id = students.id AND r.academic_session_id = students.session_id LIMIT 1) AS sbte_registration_form_number,
               (SELECT COALESCE(SUM(sfe.amount), r.total_fees) FROM student_sbte_registrations r LEFT JOIN student_sbte_fee_entries sfe ON sfe.institution_id = r.institution_id AND sfe.registration_id = r.id WHERE r.institution_id = students.institution_id AND r.student_id = students.id AND r.academic_session_id = students.session_id GROUP BY r.id LIMIT 1) AS sbte_total_fees,
               (SELECT COALESCE(SUM(CASE WHEN sfe.sequence_no > 1 THEN sfe.amount ELSE 0 END), 0) FROM student_sbte_registrations r LEFT JOIN student_sbte_fee_entries sfe ON sfe.institution_id = r.institution_id AND sfe.registration_id = r.id WHERE r.institution_id = students.institution_id AND r.student_id = students.id AND r.academic_session_id = students.session_id GROUP BY r.id LIMIT 1) AS sbte_late_fee_total,
               (SELECT COUNT(sfe.id) FROM student_sbte_registrations r LEFT JOIN student_sbte_fee_entries sfe ON sfe.institution_id = r.institution_id AND sfe.registration_id = r.id WHERE r.institution_id = students.institution_id AND r.student_id = students.id AND r.academic_session_id = students.session_id GROUP BY r.id LIMIT 1) AS sbte_payment_rounds,
               (SELECT COALESCE(MAX(sfe.bank_submission_date), r.received_date) FROM student_sbte_registrations r LEFT JOIN student_sbte_fee_entries sfe ON sfe.institution_id = r.institution_id AND sfe.registration_id = r.id WHERE r.institution_id = students.institution_id AND r.student_id = students.id AND r.academic_session_id = students.session_id GROUP BY r.id LIMIT 1) AS sbte_bank_date,
               (SELECT COALESCE(SUBSTRING_INDEX(GROUP_CONCAT(NULLIF(sfe.challan_number, '') ORDER BY sfe.sequence_no DESC SEPARATOR '||'), '||', 1), r.challan_number) FROM student_sbte_registrations r LEFT JOIN student_sbte_fee_entries sfe ON sfe.institution_id = r.institution_id AND sfe.registration_id = r.id WHERE r.institution_id = students.institution_id AND r.student_id = students.id AND r.academic_session_id = students.session_id GROUP BY r.id LIMIT 1) AS sbte_challan_number,
               (SELECT r.form_issue_date FROM student_sbte_registrations r WHERE r.institution_id = students.institution_id AND r.student_id = students.id AND r.academic_session_id = students.session_id LIMIT 1) AS sbte_form_issue_date,
               (SELECT r.form_returned_date FROM student_sbte_registrations r WHERE r.institution_id = students.institution_id AND r.student_id = students.id AND r.academic_session_id = students.session_id LIMIT 1) AS sbte_form_returned_date,
               (SELECT r.sbte_forward_date FROM student_sbte_registrations r WHERE r.institution_id = students.institution_id AND r.student_id = students.id AND r.academic_session_id = students.session_id LIMIT 1) AS sbte_forward_date,
               COALESCE((SELECT CASE
                   WHEN r.sbte_forward_date IS NOT NULL THEN 'sent'
                   WHEN r.form_returned_date IS NOT NULL THEN 'received'
                   WHEN r.form_issue_date IS NOT NULL THEN 'awaiting_return'
                   ELSE 'not_issued'
               END FROM student_sbte_registrations r WHERE r.institution_id = students.institution_id AND r.student_id = students.id AND r.academic_session_id = students.session_id LIMIT 1), 'not_issued') AS sbte_lifecycle_status");

        // Fetch Records (Admission Domain Data when available, otherwise clean legacy students query)
        if ($sessionScopedLifecycle) {
            $historicalAdmissionSql = "CASE WHEN sa_scope.id = (
                SELECT sa_current.id
                FROM student_admissions sa_current
                WHERE sa_current.student_id = students.id
                  AND sa_current.institution_id = students.institution_id
                  AND sa_current.status IN ('active', 'pending_payment', 'pending_confirmation')
                ORDER BY sa_current.id DESC
                LIMIT 1
            ) THEN 0 ELSE 1 END";
            $query = "SELECT students.*,
                             sa_scope.id AS admission_id,
                             sa_scope.academic_session_id AS admission_session_id,
                             {$historicalAdmissionSql} AS historical_admission,
                             {$transferredMatchSql},
                             {$sessionTechnologyTransferSql},
                             {$sessionShiftTransferSql},
                             sa_scope.status AS admission_status,
                             sa_scope.roll_number AS admission_roll,
                             sa_scope.class_name AS session_class_name,
                             sa_scope.section AS session_section,
                             sa_scope.admission_type AS admission_type_name,
                             sa_scope.shift AS admission_shift,
                             sa_scope.concession_type AS concession_type,
                             sa_scope.remarks AS admission_remarks,
                             sa_scope.provisional_reference,
                             sa_scope.seat_reserved_at,
                             sa_scope.seat_reserved_until,
                             sa_scope.confirmed_at,
                             sa_scope.freeze_date,
                             sa_scope.cancellation_date,
                             {$sbteSelectSql}
                      " . $where . " ORDER BY sa_scope.class_name, sa_scope.section, LENGTH(sa_scope.roll_number), sa_scope.roll_number LIMIT ? OFFSET ?";
        } elseif ($hasLifecycle) {
            $query = "SELECT students.*,
                             sa.id AS admission_id,
                             sa.academic_session_id AS admission_session_id,
                             0 AS historical_admission,
                             {$transferredMatchSql},
                             {$currentTechnologyTransferSql},
                             {$currentShiftTransferSql},
                             sa.status AS admission_status,
                             sa.roll_number AS admission_roll,
                             sa.admission_type AS admission_type_name,
                             sa.shift AS admission_shift,
                             sa.concession_type AS concession_type,
                             sa.remarks AS admission_remarks,
                             sa.provisional_reference,
                             sa.seat_reserved_at,
                             sa.seat_reserved_until,
                             sa.confirmed_at,
                             sa.freeze_date,
                             sa.cancellation_date,
                             {$sbteSelectSql}
                      FROM students
                      LEFT JOIN student_admissions sa ON sa.id = (
                          SELECT sa2.id FROM student_admissions sa2
                          WHERE sa2.student_id = students.id AND sa2.institution_id = students.institution_id
                          ORDER BY (sa2.academic_session_id = students.session_id) DESC, (sa2.status = 'active') DESC, sa2.id DESC
                          LIMIT 1
                      ) {$registrationJoin} " . strstr($where, 'WHERE') . " ORDER BY students.class_name, students.section, LENGTH(students.roll_no), students.roll_no LIMIT ? OFFSET ?";
        } else {
            $query = "SELECT students.*, {$sbteSelectSql} " . $where . " ORDER BY students.class_name, students.section, LENGTH(students.roll_no), students.roll_no LIMIT ? OFFSET ?";
        }
        $page_params = array_merge($selectParams, $params, [$limit, $offset]);
        $page_types = $selectTypes . $types . 'ii';
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param($page_types, ...$page_params);
        $stmt->execute();
        $result = $stmt->get_result();

        $studentRows = $result->fetch_all(MYSQLI_ASSOC);
        $paymentProgress = [];
        if ($isAdmissionContext && $studentRows) {
            $paymentGate = new AdmissionPaymentGateService($this->conn, $this->institutionId, $this->instTz);
            $paymentProgress = $paymentGate->getEligibilityForStudents(array_column($studentRows, 'id'));
        }

        $students = [];
        foreach ($studentRows as $row) {
            $currentRollMatch = $search_roll !== '' && (
                stripos((string)($row['roll_no'] ?? ''), $search_roll) !== false
                || (
                    in_array((string)($row['admission_status'] ?? ''), ['active', 'pending_payment', 'pending_confirmation', 'frozen'], true)
                    && stripos((string)($row['admission_roll'] ?? ''), $search_roll) !== false
                )
            );
            $row['roll_search_match_type'] = !$currentRollMatch && !empty($row['transferred_roll_match'])
                ? 'transferred_roll'
                : ($currentRollMatch ? 'active_roll' : '');
            if ($isAdmissionContext) {
                $row['admission_payment_progress'] = $paymentProgress[(int)$row['id']] ?? [];
            }
            if ($isAdmissionContext && ($row['status'] ?? '') === 'pending_confirmation') {
                $row['admission_readiness'] = $this->getAdmissionProfileReadiness($row);
            }
            $students[] = $row;
        }
        $stmt->close();

        return [
            'sbte_counts' => $sbteCounts,
            'students' => $students,
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
            'limit' => $limit,
            'offset' => $offset
        ];
    }

    /**
     * Extracts or derives a concise short code for a fee plan or attached concession policy
     */
    public static function derivePlanShortCode(array $plan): string {
        // 0. Explicit short code property takes highest priority
        $explicitCode = trim((string)($plan['short_code'] ?? $plan['code'] ?? ''));
        if ($explicitCode !== '' && strlen($explicitCode) <= 12) {
            return $explicitCode;
        }

        $concName = $plan['concession_name'] ?? '';
        $planName = $plan['name'] ?? '';

        // 1. Strict canonical parenthesized tokens only (HF, QF, FF, Re-Adm, RADM, Sibling, Staff, KIN, HUFZ)
        // Eliminates generic parentheticals like (Monthly), (Per Year), (Merit), (SBTE Registered)
        $canonicalPattern = '/\((HF|QF|FF|Re-Adm|RADM|Sibling|Staff|KIN|HUFZ)\)/i';
        if (!empty($concName) && preg_match($canonicalPattern, $concName, $m)) {
            return self::normalizeCanonicalToken($m[1]);
        }
        if (preg_match($canonicalPattern, $planName, $m)) {
            return self::normalizeCanonicalToken($m[1]);
        }

        // 2. Canonical FoxPro & institutional concession keyword matching
        $combined = $concName . ' ' . $planName;
        if (stripos($combined, 'Half Freeship') !== false || stripos($combined, 'Half Free') !== false) {
            return 'HF';
        }
        if (stripos($combined, 'Quarter Freeship') !== false || stripos($combined, 'Quarter Free') !== false) {
            return 'QF';
        }
        if (stripos($combined, 'Full Freeship') !== false || stripos($combined, 'Full Free') !== false) {
            return 'FF';
        }
        if (stripos($combined, 'Re-Admission') !== false || stripos($combined, 'Re-Adm') !== false || stripos($combined, 'Readmission') !== false) {
            return 'Re-Adm';
        }
        if (stripos($combined, 'Sibling') !== false) {
            return 'Sibling';
        }
        if (stripos($combined, 'Staff') !== false) {
            return 'Staff';
        }
        if (stripos($combined, 'Hafiz') !== false || stripos($combined, 'Huffaz') !== false) {
            return 'HUFZ';
        }
        if (stripos($combined, 'Kinship') !== false) {
            return 'KIN';
        }

        // 3. Fallback based strictly on standardized plan type
        $type = strtolower($plan['plan_type'] ?? 'regular');
        switch ($type) {
            case 'admission': return 'ADM';
            case 'tuition': return 'REG';
            case 'supplementary': return 'SUPP';
            case 'scholarship': return 'SCHOL';
            case 'custom': return 'CUST';
            case 'monthly': return 'MON';
            default: return strtoupper(substr($type, 0, 4));
        }
    }

    private static function normalizeCanonicalToken(string $token): string {
        $upper = strtoupper($token);
        if ($upper === 'HF' || $upper === 'QF' || $upper === 'FF' || $upper === 'RADM' || $upper === 'KIN' || $upper === 'HUFZ') {
            return $upper;
        }
        if (strcasecmp($token, 'Re-Adm') === 0) {
            return 'Re-Adm';
        }
        if (strcasecmp($token, 'Sibling') === 0) {
            return 'Sibling';
        }
        if (strcasecmp($token, 'Staff') === 0) {
            return 'Staff';
        }
        return $token;
    }

    private static function normalizeAdmissionConcession(string $value): string {
        $raw = strtolower(trim($value));
        if ($raw === '' || $raw === 'none' || $raw === 'full fee' || $raw === 'regular') {
            return 'None';
        }
        if ($raw === 'hf' || str_contains($raw, 'half')) {
            return 'Half';
        }
        if ($raw === 'qf' || str_contains($raw, 'quarter')) {
            return 'Quarter';
        }
        if ($raw === 'ff' || str_contains($raw, 'full free') || str_contains($raw, '100')) {
            return 'Full';
        }
        if (str_contains($raw, 're-adm') || str_contains($raw, 're adm') || str_contains($raw, 'readmission') || str_contains($raw, 're-admission')) {
            return 'Re-Adm';
        }
        if (str_contains($raw, 'custom') || str_contains($raw, 'legacy')) {
            return 'Custom/Legacy';
        }
        return 'None';
    }

    /**
     * Get Filter Dropdown Lists (Classes, Sections, Technologies, Sessions, Subjects)
     */
    public function getFilterOptions(array $userTechIds, bool $isRestrictedRole): array {
        static $staticCache = [];
        $cacheKey = "fo_v5_" . $this->institutionId . "_" . $this->activeSessionId . "_" . ($isRestrictedRole ? '1' : '0') . "_" . implode(',', $userTechIds);

        if (isset($staticCache[$cacheKey])) {
            return $staticCache[$cacheKey];
        }

        if (session_status() !== PHP_SESSION_NONE && isset($_SESSION['filter_cache'][$cacheKey]) && ($_SESSION['filter_cache'][$cacheKey]['expires'] ?? 0) > time()) {
            $staticCache[$cacheKey] = $_SESSION['filter_cache'][$cacheKey]['data'];
            return $staticCache[$cacheKey];
        }

        // Configured classes are authoritative. Legacy student data is a fallback
        // only for installations that have not configured a class master yet.
        $classRows = (new AcademicClassService($this->conn, $this->institutionId))->getActiveClasses();
        $classes = array_column($classRows, 'class_name');
        $class_years = [];
        foreach ($classRows as $classRow) {
            $class_years[(string)$classRow['class_name']] = (int)($classRow['academic_year_no'] ?? 0);
        }
        if (!$classes) {
            $c_sql = "SELECT DISTINCT class_name FROM students WHERE status = 'active' AND institution_id = ? AND class_name != '' AND class_name IS NOT NULL";
            $c_params = [$this->institutionId];
            $c_types = 'i';
            if ($isRestrictedRole && !empty($userTechIds)) {
                $tech_ph = implode(',', array_fill(0, count($userTechIds), '?'));
                $c_sql .= " AND technology_id IN ($tech_ph)";
                $c_params = array_merge($c_params, $userTechIds);
                $c_types .= str_repeat('i', count($userTechIds));
            }
            if ($this->activeSessionId !== null && $this->activeSessionId != -1) {
                $c_sql .= " AND session_id = ?";
                $c_params[] = $this->activeSessionId;
                $c_types .= 'i';
            }
            $c_sql .= ' ORDER BY class_name';
            $c_stmt = $this->conn->prepare($c_sql);
            if ($c_stmt) {
                $c_stmt->bind_param($c_types, ...$c_params);
                $c_stmt->execute();
                $classes = array_column($c_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name');
                $c_stmt->close();
            }
        }
        require_once __DIR__ . '/LifecycleFeature.php';
        if (!$classRows && LifecycleFeature::isAvailable($this->conn) && $this->activeSessionId !== null && $this->activeSessionId > 0) {
            $admClassSql = "
                SELECT DISTINCT sa.class_name
                FROM student_admissions sa
                JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
                WHERE sa.institution_id = ? AND sa.academic_session_id = ?
                  AND sa.class_name != '' AND sa.class_name IS NOT NULL
            ";
            $admClassParams = [$this->institutionId, (int)$this->activeSessionId];
            $admClassTypes = "ii";
            if ($isRestrictedRole && !empty($userTechIds)) {
                $tech_ph = implode(',', array_fill(0, count($userTechIds), '?'));
                $admClassSql .= " AND s.technology_id IN ($tech_ph)";
                $admClassParams = array_merge($admClassParams, $userTechIds);
                $admClassTypes .= str_repeat('i', count($userTechIds));
            }
            $admClassStmt = $this->conn->prepare($admClassSql);
            if ($admClassStmt) {
                $admClassStmt->bind_param($admClassTypes, ...$admClassParams);
                $admClassStmt->execute();
                $admClassRes = $admClassStmt->get_result();
                while ($r = $admClassRes->fetch_assoc()) $classes[] = $r['class_name'];
                $admClassStmt->close();
            }
            $classes = array_values(array_unique(array_filter($classes, fn($v) => trim((string)$v) !== '')));
            sort($classes, SORT_NATURAL | SORT_FLAG_CASE);
        }

        // Sections
        $sections = [];
        $s_sql = "
            SELECT section FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND section != '' AND section IS NOT NULL
            UNION
            SELECT DISTINCT section FROM students WHERE status = 'active' AND institution_id = ? AND section != '' AND section IS NOT NULL
        ";
        $s_params = [$this->institutionId, $this->institutionId];
        $s_types = "ii";
        if ($isRestrictedRole && !empty($userTechIds)) {
            $tech_ph = implode(',', array_fill(0, count($userTechIds), '?'));
            $s_sql .= " AND technology_id IN ($tech_ph)";
            $s_params = array_merge($s_params, $userTechIds);
            $s_types .= str_repeat('i', count($userTechIds));
        }
        if ($this->activeSessionId !== null && $this->activeSessionId != -1) {
            $s_sql .= " AND session_id = ?";
            $s_params[] = $this->activeSessionId;
            $s_types .= "i";
        }
        $s_sql .= " ORDER BY section";
        $s_stmt = $this->conn->prepare($s_sql);
        if ($s_stmt) {
            $s_stmt->bind_param($s_types, ...$s_params);
            $s_stmt->execute();
            $s_res = $s_stmt->get_result();
            while ($r = $s_res->fetch_assoc()) $sections[] = $r['section'];
            $s_stmt->close();
        }
        if (LifecycleFeature::isAvailable($this->conn) && $this->activeSessionId !== null && $this->activeSessionId > 0) {
            $admSectionSql = "
                SELECT DISTINCT sa.section
                FROM student_admissions sa
                JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
                WHERE sa.institution_id = ? AND sa.academic_session_id = ?
                  AND sa.section != '' AND sa.section IS NOT NULL
            ";
            $admSectionParams = [$this->institutionId, (int)$this->activeSessionId];
            $admSectionTypes = "ii";
            if ($isRestrictedRole && !empty($userTechIds)) {
                $tech_ph = implode(',', array_fill(0, count($userTechIds), '?'));
                $admSectionSql .= " AND s.technology_id IN ($tech_ph)";
                $admSectionParams = array_merge($admSectionParams, $userTechIds);
                $admSectionTypes .= str_repeat('i', count($userTechIds));
            }
            $admSectionStmt = $this->conn->prepare($admSectionSql);
            if ($admSectionStmt) {
                $admSectionStmt->bind_param($admSectionTypes, ...$admSectionParams);
                $admSectionStmt->execute();
                $admSectionRes = $admSectionStmt->get_result();
                while ($r = $admSectionRes->fetch_assoc()) $sections[] = $r['section'];
                $admSectionStmt->close();
            }
            $sections = array_values(array_unique(array_filter($sections, fn($v) => trim((string)$v) !== '')));
            sort($sections, SORT_NATURAL | SORT_FLAG_CASE);
        }

        $class_sections = [];
        $cs_sql = "
            SELECT class_name, section
            FROM academic_class_sections
            WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL AND section != '' AND section IS NOT NULL
            UNION
            SELECT DISTINCT class_name, section
            FROM students
            WHERE status = 'active' AND institution_id = ? AND class_name != '' AND class_name IS NOT NULL AND section != '' AND section IS NOT NULL
        ";
        $cs_params = [$this->institutionId, $this->institutionId];
        $cs_types = "ii";
        if ($isRestrictedRole && !empty($userTechIds)) {
            $tech_ph = implode(',', array_fill(0, count($userTechIds), '?'));
            $cs_sql .= " AND technology_id IN ($tech_ph)";
            $cs_params = array_merge($cs_params, $userTechIds);
            $cs_types .= str_repeat('i', count($userTechIds));
        }
        if ($this->activeSessionId !== null && $this->activeSessionId != -1) {
            $cs_sql .= " AND session_id = ?";
            $cs_params[] = $this->activeSessionId;
            $cs_types .= "i";
        }
        $cs_sql .= " ORDER BY class_name, section";
        $cs_stmt = $this->conn->prepare($cs_sql);
        if ($cs_stmt) {
            $cs_stmt->bind_param($cs_types, ...$cs_params);
            $cs_stmt->execute();
            $cs_res = $cs_stmt->get_result();
            while ($r = $cs_res->fetch_assoc()) {
                $className = trim((string)$r['class_name']);
                $sectionName = trim((string)$r['section']);
                if ($className === '' || $sectionName === '') {
                    continue;
                }
                $class_sections[$className][] = $sectionName;
            }
            $cs_stmt->close();
        }

        // Technologies & Departments
        $all_technologies = [];
        $t_stmt = $this->conn->prepare("SELECT t.id, t.name as tech_name, d.id as dept_id, d.name as dept_name
                                  FROM technologies t
                                  JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL
                                  WHERE d.institution_id = ?
                                  ORDER BY d.name, t.name");
        if ($t_stmt) {
            $t_stmt->bind_param("i", $this->institutionId);
            $t_stmt->execute();
            $t_res = $t_stmt->get_result();
            while ($r = $t_res->fetch_assoc()) $all_technologies[] = $r;
            $t_stmt->close();
        }

        $all_departments = [];
        $d_stmt = $this->conn->prepare("SELECT id, name FROM departments WHERE archived_at IS NULL AND institution_id = ? ORDER BY name");
        if ($d_stmt) {
            $d_stmt->bind_param("i", $this->institutionId);
            $d_stmt->execute();
            $d_res = $d_stmt->get_result();
            while ($r = $d_res->fetch_assoc()) $all_departments[] = $r;
            $d_stmt->close();
        }

        // Fee Plans for student assignment. Archived concession policies are
        // not shown or auto-applied; fee plans define the payable package.
        $all_fee_plans = [];
        $p_stmt = $this->conn->prepare("
            SELECT fp.id, fp.name, fp.short_code, fp.plan_type, fp.total_amount,
                   fp.applies_to_class, fp.department_id, fp.technology_id, fp.session_id,
                   COALESCE((
                       SELECT SUM(CASE
                           WHEN fh.category_type = 'tuition_academic'
                             OR LOWER(COALESCE(fpi.label, '')) LIKE '%tuition%'
                           THEN fpi.amount ELSE 0 END)
                       FROM fee_plan_items fpi
                       LEFT JOIN fee_heads fh
                         ON fh.id = fpi.fee_head_id
                        AND fh.institution_id = fp.institution_id
                       WHERE fpi.plan_id = fp.id
                   ), 0) AS tuition_amount
            FROM fee_plans fp
            WHERE fp.institution_id = ?
              AND fp.is_active = 1
            ORDER BY fp.name ASC
        ");
        if ($p_stmt) {
            $p_stmt->bind_param("i", $this->institutionId);
            $p_stmt->execute();
            $p_res = $p_stmt->get_result();
            $seenPlanIds = [];
            while ($r = $p_res->fetch_assoc()) {
                $planId = (int)$r['id'];
                if (isset($seenPlanIds[$planId])) {
                    continue; // Strict guarantee: 1 dropdown option per fee plan ID
                }
                $seenPlanIds[$planId] = true;

                $shortCode = self::derivePlanShortCode($r);
                $r['short_code'] = $shortCode;

                // Strip redundant parenthesized short code from name for clean display
                $cleanName = preg_replace('/\s*\(' . preg_quote($shortCode, '/') . '\)\s*/i', ' ', $r['name']);
                $cleanName = trim(preg_replace('/\s+/', ' ', $cleanName));
                $r['clean_name'] = $cleanName ?: $r['name'];

                $r['formatted_label'] = '[' . $shortCode . '] - ' . $r['clean_name'] . ' (' . ucfirst($r['plan_type']) . ')';
                $r['discount_policies'] = [];
                $all_fee_plans[] = $r;
            }
            $p_stmt->close();

            if ($all_fee_plans) {
                $planIndexes = [];
                foreach ($all_fee_plans as $index => $plan) $planIndexes[(int)$plan['id']] = $index;
                $policyStmt = $this->conn->prepare("SELECT id, fee_plan_id, name, discount_type, discount_value,
                        discount_scope, payment_condition, academic_year_no, session_id, reason
                    FROM fee_concession_policies
                    WHERE institution_id = ? AND is_active = 1
                    ORDER BY fee_plan_id, discount_value, name");
                if ($policyStmt) {
                    $policyStmt->bind_param('i', $this->institutionId);
                    $policyStmt->execute();
                    foreach ($policyStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $policy) {
                        $planId = (int)$policy['fee_plan_id'];
                        if (isset($planIndexes[$planId])) {
                            $all_fee_plans[$planIndexes[$planId]]['discount_policies'][] = $policy;
                        }
                    }
                    $policyStmt->close();
                }
            }

            // Sort fee plans so short codes appear in an intuitive ERP order
            usort($all_fee_plans, function ($a, $b) {
                $order = [
                    'REG' => 1,
                    'ADM' => 2,
                    'HF' => 10,
                    'QF' => 11,
                    'FF' => 12,
                    'RE-ADM' => 13,
                    'SIBLING' => 14,
                    'STAFF' => 15,
                    'SCHOL' => 20,
                    'SUPP' => 30,
                    'CUST' => 40
                ];
                $weightA = $order[strtoupper($a['short_code'])] ?? 50;
                $weightB = $order[strtoupper($b['short_code'])] ?? 50;
                if ($weightA !== $weightB) {
                    return $weightA <=> $weightB;
                }
                return strcasecmp($a['formatted_label'], $b['formatted_label']);
            });
        }

        // Sessions
        $sessions = [];
        $sess_stmt = $this->conn->prepare("SELECT * FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        if ($sess_stmt) {
            $sess_stmt->bind_param("i", $this->institutionId);
            $sess_stmt->execute();
            $sess_res = $sess_stmt->get_result();
            while ($r = $sess_res->fetch_assoc()) $sessions[] = $r;
            $sess_stmt->close();
        }

        // Subjects
        $subjects = [];
        $sub_stmt = $this->conn->prepare("SELECT id, subject_name FROM subjects WHERE institution_id = ? ORDER BY subject_name ASC");
        if ($sub_stmt) {
            $sub_stmt->bind_param("i", $this->institutionId);
            $sub_stmt->execute();
            $sub_res = $sub_stmt->get_result();
            while ($r = $sub_res->fetch_assoc()) $subjects[] = $r;
            $sub_stmt->close();
        }

        $resultData = [
            'classes' => $classes,
            'class_years' => $class_years,
            'sections' => $sections,
            'class_sections' => $class_sections,
            'technologies' => $all_technologies,
            'departments' => $all_departments,
            'fee_plans' => $all_fee_plans,
            'sessions' => $sessions,
            'subjects' => $subjects
        ];

        $staticCache[$cacheKey] = $resultData;
        if (session_status() !== PHP_SESSION_NONE) {
            $_SESSION['filter_cache'][$cacheKey] = [
                'data' => $resultData,
                'expires' => time() + 60
            ];
        }

        return $resultData;
    }

    /**
     * Retrieve Comprehensive 360-Degree Profile for a Student
     * Encapsulates student details, attendance stats/history, exam performance, homework, and announcements.
     */
    public function getStudent360Profile(int $studentId): array {
        if ($studentId <= 0) {
            return ['found' => false, 'error' => 'Invalid Student ID.'];
        }

        // 1. Fetch Student Profile with Institution Scoping
        $stmt = $this->conn->prepare("SELECT s.*, d.name as dept_name, t.name as tech_name, asess.name as session_name
                                       FROM students s
                                       LEFT JOIN departments d ON s.department_id = d.id AND d.institution_id = s.institution_id
                                       LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
                                       LEFT JOIN academic_sessions asess ON s.session_id = asess.id AND asess.institution_id = s.institution_id
                                       WHERE s.id = ? AND s.institution_id = ?");
        if (!$stmt) {
            throw new Exception("Failed to prepare student query: " . $this->conn->error);
        }
        $stmt->bind_param("ii", $studentId, $this->institutionId);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$student) {
            return ['found' => false, 'error' => 'Student not found.'];
        }

        // 2. Attendance Statistics
        $attStmt = $this->conn->prepare("SELECT
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused
            FROM attendance
            WHERE student_id = ?");
        $attStmt->bind_param("i", $studentId);
        $attStmt->execute();
        $attendance_stats = $attStmt->get_result()->fetch_assoc() ?: [
            'total_days' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0
        ];
        $attStmt->close();

        $totalDays = (int)($attendance_stats['total_days'] ?? 0);
        $presentDays = (int)($attendance_stats['present'] ?? 0);
        $attendance_percentage = $totalDays > 0 ? round(($presentDays / $totalDays) * 100, 2) : 0.0;

        // 3. Recent Attendance Records (Last 30 Days)
        $recent_attendance = [];
        $recAttStmt = $this->conn->prepare("SELECT * FROM attendance WHERE student_id = ? ORDER BY date DESC LIMIT 30");
        $recAttStmt->bind_param("i", $studentId);
        $recAttStmt->execute();
        $recAttRes = $recAttStmt->get_result();
        while ($row = $recAttRes->fetch_assoc()) {
            $recent_attendance[] = $row;
        }
        $recAttStmt->close();

        // 4. Performance Statistics & Subject-Wise Performance
        $student_session = (int)($student['session_id'] ?? 1);
        $gradingMetrics = GradingEngine::computeAcademicMetrics($this->conn, $studentId, $this->institutionId, $student_session);

        $perf_stats = [
            'total_exams' => 0, // Fallback
            'avg_percentage' => $gradingMetrics['academic_average'],
            'max_percentage' => $gradingMetrics['academic_average'], // Fallback max/min to avg
            'min_percentage' => $gradingMetrics['academic_average']
        ];

        // 5. Subject-Wise Performance
        $subject_perf = [];
        $subjectMetrics = GradingEngine::computeBulkSubjectMetrics($this->conn, [$studentId], $this->institutionId, $student_session);
        $studentSubjMetrics = $subjectMetrics[$studentId] ?? [];

        if (!empty($studentSubjMetrics)) {
            $subjIds = array_keys($studentSubjMetrics);
            $idList = implode(',', array_map('intval', $subjIds));
            $s_res = $this->conn->query("SELECT id, subject_name FROM subjects WHERE id IN ($idList)");
            $subjectNames = [];
            if ($s_res) {
                while ($row = $s_res->fetch_assoc()) $subjectNames[$row['id']] = $row['subject_name'];
            }

            foreach ($studentSubjMetrics as $sub_id => $metrics) {
                if ($metrics['subject_academic_average'] === null) continue;

                $max_pct = null;
                $min_pct = null;

                foreach ($metrics['category_breakdown'] as $cat) {
                    foreach ($cat['events'] as $ev) {
                        $pct = ($ev['max'] > 0) ? ($ev['obtained'] / $ev['max']) * 100 : 0;
                        if ($max_pct === null || $pct > $max_pct) $max_pct = $pct;
                        if ($min_pct === null || $pct < $min_pct) $min_pct = $pct;
                    }
                }

                $subject_perf[] = [
                    'subject_name' => $subjectNames[$sub_id] ?? 'Unknown',
                    'avg_percentage' => $metrics['subject_academic_average'], // Legacy compatibility alias
                    'subject_academic_average' => $metrics['subject_academic_average'],
                    'coverage' => $metrics['subject_coverage'],
                    'evidence_status' => $metrics['evidence_status'],
                    'category_breakdown' => $metrics['category_breakdown'],
                    'exam_count' => $metrics['graded_assessment_count'],
                    'max_percentage' => $max_pct ?? 0,
                    'min_percentage' => $min_pct ?? 0
                ];
            }

            usort($subject_perf, function($a, $b) {
                return $b['avg_percentage'] <=> $a['avg_percentage'];
            });

            // Re-evaluate global min/max from subject metrics if available
            if (count($subject_perf) > 0) {
                $perf_stats['max_percentage'] = max(array_column($subject_perf, 'max_percentage'));
                $perf_stats['min_percentage'] = min(array_column($subject_perf, 'min_percentage'));
            }
        }

        // 6. Recent Performance Records (Last 10 Exams)
        $recent_performance = [];
        $recPerfStmt = $this->conn->prepare("SELECT p.*, s.subject_name
                                             FROM performance p
                                             JOIN subjects s ON p.subject_id = s.id AND s.institution_id = p.institution_id
                                             WHERE p.student_id = ? AND p.institution_id = ?
                                             ORDER BY p.exam_date DESC, p.created_at DESC
                                             LIMIT 10");
        $recPerfStmt->bind_param("ii", $studentId, $this->institutionId);
        $recPerfStmt->execute();
        $recPerfRes = $recPerfStmt->get_result();
        while ($row = $recPerfRes->fetch_assoc()) {
            $recent_performance[] = $row;
        }
        $recPerfStmt->close();

        // 7. Recent / Due Homework
        $homework_list = [];
        $cls = $student['class_name'] ?? '';
        if (!empty($cls)) {
            $hwStmt = $this->conn->prepare("SELECT h.*, s.subject_name FROM homework h
                                            LEFT JOIN subjects s ON h.subject_id = s.id AND s.institution_id = h.institution_id
                                            WHERE h.institution_id = ? AND h.class_name = ?
                                            ORDER BY h.due_date DESC LIMIT 5");
            if ($hwStmt) {
                $hwStmt->bind_param("is", $this->institutionId, $cls);
                $hwStmt->execute();
                $hRes = $hwStmt->get_result();
                while ($row = $hRes->fetch_assoc()) {
                    $homework_list[] = $row;
                }
                $hwStmt->close();
            }
        }

        // 8. Announcements
        $announcements = [];
        $annStmt = $this->conn->prepare("SELECT * FROM announcements
                                         WHERE institution_id = ? AND (audience = 'all' OR audience = 'students')
                                           AND (target_class = 'all' OR target_class = ?)
                                           AND (session_id IS NULL OR session_id = ?)
                                         ORDER BY created_at DESC LIMIT 3");
        if ($annStmt) {
            $studentClass = (string)($student['class_name'] ?? '');
            $studentSessionId = (int)($student['session_id'] ?? 0);
            $annStmt->bind_param("isi", $this->institutionId, $studentClass, $studentSessionId);
            $annStmt->execute();
            $aRes = $annStmt->get_result();
            while ($row = $aRes->fetch_assoc()) {
                $announcements[] = $row;
            }
            $annStmt->close();
        }
        // 9. Admissions History & Lifecycle Timeline (when lifecycle schema installed)
        $admissions_history = [];
        if (LifecycleFeature::isAvailable($this->conn)) {
            require_once __DIR__ . '/StudentAdmissionService.php';
            $admSvc = new StudentAdmissionService($this->conn, $this->institutionId, $this->activeSessionId);
            $admissions_history = $admSvc->getAdmissionsForStudent($studentId);
        }

        return [
            'found' => true,
            'student' => $student,
            'attendance_stats' => $attendance_stats,
            'attendance_percentage' => $attendance_percentage,
            'recent_attendance' => $recent_attendance,
            'perf_stats' => $perf_stats,
            'subject_perf' => $subject_perf,
            'recent_performance' => $recent_performance,
            'homework_list' => $homework_list,
            'announcements' => $announcements,
            'admissions_history' => $admissions_history
        ];
    }

    public function getUniformFormData(int $studentId): ?array {
        if ($studentId <= 0) return null;
        $stmt = $this->conn->prepare("
            SELECT s.id, s.name, s.father_name, s.phone, s.parent_phone, s.class_name, s.section,
                   s.roll_no, s.admission_form_no, s.shift, s.status AS student_status,
                   COALESCE(sa.roll_number, s.roll_no) AS admission_roll,
                   COALESCE(sa.class_name, s.class_name) AS admission_class,
                   COALESCE(sa.section, s.section) AS admission_section,
                   COALESCE(sa.shift, s.shift) AS admission_shift,
                   t.name AS technology_name, fi.consumer_number AS voucher_no,
                   COALESCE(fp.payment_date, DATE(fi.created_at)) AS order_date
            FROM students s
            LEFT JOIN student_admissions sa ON sa.id = (
                SELECT sa2.id FROM student_admissions sa2
                WHERE sa2.student_id = s.id AND sa2.institution_id = s.institution_id
                ORDER BY (sa2.status = 'active') DESC, sa2.id DESC LIMIT 1
            )
            LEFT JOIN technologies t ON t.id = COALESCE(sa.technology_id, s.technology_id)
                AND EXISTS (SELECT 1 FROM departments d WHERE d.id = t.dept_id AND d.institution_id = s.institution_id)
            LEFT JOIN fee_invoices fi ON fi.id = (
                SELECT fi2.id FROM fee_invoices fi2
                WHERE fi2.student_id = s.id AND fi2.institution_id = s.institution_id AND fi2.status = 'paid'
                ORDER BY fi2.id ASC LIMIT 1
            )
            LEFT JOIN fee_payments fp ON fp.id = (
                SELECT fp2.id FROM fee_payments fp2
                WHERE fp2.invoice_id = fi.id AND fp2.institution_id = s.institution_id AND fp2.status = 'captured'
                ORDER BY fp2.payment_date ASC, fp2.id ASC LIMIT 1
            )
            WHERE s.id = ? AND s.institution_id = ? LIMIT 1
        ");
        if (!$stmt) return null;
        $stmt->bind_param('ii', $studentId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}
