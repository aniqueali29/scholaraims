<?php
/**
 * StudentService - Core Business Logic & Data Operations for Student Management
 * Part of the ScholarAIMS ERP Modularization Architecture
 */

require_once(__DIR__ . '/student_security_helpers.php');
require_once(__DIR__ . '/audit_helpers.php');
require_once(__DIR__ . '/GradingEngine.php');
require_once(__DIR__ . '/RollNumberService.php');
require_once(__DIR__ . '/StudentFeePlanService.php');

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
    public function createStudentUserAccount(string $studentName, ?string $studentEmail, string $hashedPassword, string $rollNo, bool $hasActiveTransaction = false, ?int $forceChange = null): array {
        if (!empty($studentEmail)) {
            $emailValidation = validateEmailSecure($studentEmail);
            if (!$emailValidation['valid']) {
                return ['error' => 'EMAIL_INVALID', 'message' => $emailValidation['error']];
            }
            
            $e_chk = $this->conn->prepare("SELECT id FROM users WHERE email = ?");
            $e_chk->bind_param("s", $studentEmail);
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

        $pattern = $credSettings['username_pattern'] ?? 'prefix_year_roll';
        $prefix  = $credSettings['username_prefix'] ?? 'std';
        $curr_year = date('Y');
        $clean_roll = preg_replace("/[^a-z0-9]/", "", strtolower(trim($rollNo)));

        if ($pattern === 'roll_only' && !empty($clean_roll)) {
            $base_username = $clean_roll;
        } else {
            $base_username = $prefix . $curr_year . $clean_roll;
        }

        if (empty($base_username)) {
            $clean_name = preg_replace("/[^a-z0-9]/", "", strtolower(explode(' ', trim($studentName))[0] ?? ''));
            $base_username = $prefix . $curr_year . ($clean_name ?: 'user' . random_int(100, 999));
        }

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
                    $ins_u->close();
                    if (!$hasActiveTransaction) {
                        $this->conn->commit();
                    }
                    return ['success' => true, 'username' => $gen_username];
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
        $student_email = trim($postData['email'] ?? '');
        $phone = substr(trim($postData['phone'] ?? ''), 0, 20);
        $parent_phone = substr(trim($postData['parent_phone'] ?? ''), 0, 20);
        $class_name = substr(trim($postData['class_name'] ?? ''), 0, 50);
        $section = trim($postData['section'] ?? '');
        $gender = trim($postData['gender'] ?? '');
        $dob = !empty($postData['dob']) ? $postData['dob'] : null;
        $address = trim($postData['address'] ?? '');
        $cnic = substr(trim($postData['cnic'] ?? ''), 0, 20);
        $technology_id = !empty($postData['technology_id']) ? intval($postData['technology_id']) : null;
        
        if ($isRestrictedRole && $userTechId > 0) {
            $technology_id = $userTechId;
        }
        
        $feePlanService = new StudentFeePlanService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
        $rawAssignments = $postData['fee_plan_assignments'] ?? null;
        $legacyPlanId = !empty($postData['fee_plan_id']) ? intval($postData['fee_plan_id']) : null;
        $assignments = $feePlanService->normalizeAssignments($rawAssignments, $legacyPlanId);

        // Strictly validate all selected fee plans belong to this institution (cross-tenant fail-closed)
        $valPlans = $feePlanService->validateAssignments($assignments);
        if (!$valPlans['valid']) {
            return ['status' => 'error', 'message' => $valPlans['message']];
        }
        $sanitizedAssignments = $valPlans['assignments'];
        $fee_plan_id = $feePlanService->pickPrimaryPlanId($sanitizedAssignments);
        $emailGeneratedInvoices = !empty($postData['email_generated_invoices']);
        $enrollment_date = !empty($postData['enrollment_date']) ? $postData['enrollment_date'] : date('Y-m-d');
        $student_image = 'student_default.png';
        $initialStatus = !empty($sanitizedAssignments) ? 'pending_payment' : 'active';

        if (!in_array($shift, ['Morning', 'Evening', 'Weekend'], true)) {
            $shift = 'Morning';
        }
        if (!preg_match('/^[a-z0-9_-]{1,50}$/', $admission_type)) {
            $admission_type = 'regular';
        }

        if (empty($student_name) || mb_strlen($student_name) > 100 || !preg_match('/^[a-zA-Z\s\.\'\-]+$/', $student_name)) {
            return ['status' => 'error', 'message' => 'Valid Student Name required (letters, spaces, dots, hyphens only).'];
        }
        if (strlen($student_email) > 100 || strlen($section) > 10) {
            return ['status' => 'error', 'message' => 'Student email or section exceeds the allowed length.'];
        }
        if ($gender === '') {
            $gender = null;
        } elseif (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
            return ['status' => 'error', 'message' => 'Invalid gender selected.'];
        }

        // Image Upload
        if (!empty($fileData['student_image']['name']) && $fileData['student_image']['error'] === UPLOAD_ERR_OK) {
            $imgValidation = validateImageUploadSecure($fileData['student_image']);
            if (!$imgValidation['valid']) {
                return ['status' => 'error', 'message' => $imgValidation['error']];
            }
            $student_image = $imgValidation['filename'];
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

        if (!empty($roll_no) && (strlen($roll_no) > 20 || !preg_match('/^[a-zA-Z0-9\s\-]+$/', $roll_no))) {
            return ['status' => 'error', 'message' => 'Valid Roll Number required (alphanumeric, spaces, hyphens only, max 20 chars).'];
        }
        
        $this->conn->begin_transaction();
        try {
            if (!empty($postData['roll_auto']) || (!isset($postData['roll_no']) && empty($roll_no))) {
                $rollService = new RollNumberService($this->conn, $this->institutionId);
                $rollGen = $rollService->generateRollNumber([
                    'technology_id'  => $technology_id ?? 0,
                    'class_name'     => $class_name,
                    'section'        => $section,
                    'session_id'     => $this->activeSessionId,
                    'shift'          => $shift,
                    'admission_type' => $admission_type,
                ], null, true);

                if (empty($rollGen['success'])) {
                    throw new Exception($rollGen['message'] ?? 'Unable to generate roll number.');
                }

                $roll_no = $rollGen['roll_no'];
                $old_roll_no = $rollGen['old_roll_no'] ?? $old_roll_no;
            }

            if (empty($roll_no) || strlen($roll_no) > 20 || !preg_match('/^[a-zA-Z0-9\s\-]+$/', $roll_no)) {
                throw new Exception('Valid Roll Number required (alphanumeric, spaces, hyphens only).');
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

            $user_created = $this->createStudentUserAccount($student_name, $student_email, $hashed_password, $roll_no, true, $forceChange);
            if (isset($user_created['error'])) {
                throw new Exception('Account creation failed: ' . ($user_created['message'] ?? 'Error'));
            }
            $gen_username = $user_created['username'];

            $sql = "INSERT INTO students (institution_id, session_id, name, father_name, father_cnic, father_profession, religion, admission_form_no, email, phone, parent_phone, class_name, section, roll_no, old_roll_no, gender, dob, address, cnic, technology_id, fee_plan_id, enrollment_date, admission_type, shift, student_image, status, username)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("iisssssssssssssssssiissssss",
                $this->institutionId, 
                $this->activeSessionId, 
                $student_name, 
                $father_name, 
                $father_cnic,
                $father_profession,
                $religion,
                $admission_form_no,
                $student_email, 
                $phone, 
                $parent_phone, 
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

            if ($initialStatus === 'pending_payment') {
                $blockReason = 'Admission pending first fee payment.';
                $blockUser = $this->conn->prepare("UPDATE users SET blocked = 1, suspension_reason = ? WHERE username = ? AND institution_id = ?");
                $blockUser->bind_param("ssi", $blockReason, $gen_username, $this->institutionId);
                $blockUser->execute();
                $blockUser->close();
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
                    $this->activeSessionId,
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
                    $feePlanService->dispatchInvoiceNotifications($createdInvoiceIds, $institutionData);
                } catch (Throwable $t) {
                    error_log("Deferred invoice notification dispatch error for student {$student_id}: " . $t->getMessage());
                }
            }

            $statusNote = ($initialStatus === 'pending_payment') ? ' | Status: Pending Payment' : '';
            return [
                'status' => 'success',
                'message' => "Student registered successfully! Username: $gen_username | Password: $initial_password{$statusNote}",
                'student_id' => $student_id,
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
            return ['status' => 'error', 'message' => 'Registration failed: ' . $e->getMessage()];
        }
    }

    /**
     * Update Student Details
     */
    public function updateStudent(array $postData, array $fileData, ?int $userTechId, bool $isRestrictedRole, string $userEmail): array {
        $student_id = intval($postData['student_id'] ?? 0);
        if ($student_id <= 0) return ['status' => 'error', 'message' => 'Invalid student record.'];

        $roll_no = trim($postData['roll_no'] ?? '');
        $student_name = trim($postData['name'] ?? '');
        $father_name = substr(trim($postData['father_name'] ?? ''), 0, 255);
        $father_cnic = substr(trim($postData['father_cnic'] ?? ''), 0, 20);
        $father_profession = substr(trim($postData['father_profession'] ?? ''), 0, 100);
        $religion = substr(trim($postData['religion'] ?? ''), 0, 50);
        $admission_form_no = substr(trim($postData['admission_form_no'] ?? ''), 0, 50);
        $student_email = trim($postData['email'] ?? '');
        $phone = substr(trim($postData['phone'] ?? ''), 0, 20);
        $parent_phone = substr(trim($postData['parent_phone'] ?? ''), 0, 20);
        $class_name = substr(trim($postData['class_name'] ?? ''), 0, 50);
        $section = trim($postData['section'] ?? '');
        $gender = trim($postData['gender'] ?? '');
        $dob = !empty($postData['dob']) ? $postData['dob'] : null;
        $address = trim($postData['address'] ?? '');
        $cnic = substr(trim($postData['cnic'] ?? ''), 0, 20);
        $technology_id = !empty($postData['technology_id']) ? intval($postData['technology_id']) : null;
        
        if ($isRestrictedRole && $userTechId > 0) {
            $technology_id = $userTechId;
        }
        $feePlanService = new StudentFeePlanService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
        $rawAssignments = $postData['fee_plan_assignments'] ?? null;
        $legacyPlanId = !empty($postData['fee_plan_id']) ? intval($postData['fee_plan_id']) : null;
        $assignments = $feePlanService->normalizeAssignments($rawAssignments, $legacyPlanId);

        $valPlans = $feePlanService->validateAssignments($assignments);
        if (!$valPlans['valid']) {
            return ['status' => 'error', 'message' => $valPlans['message']];
        }
        $sanitizedAssignments = $valPlans['assignments'];
        $fee_plan_id = $feePlanService->pickPrimaryPlanId($sanitizedAssignments);

        if (empty($roll_no) || strlen($roll_no) > 20 || !preg_match('/^[a-zA-Z0-9\s\-]+$/', $roll_no)) {
            return ['status' => 'error', 'message' => 'Valid Roll Number required (alphanumeric, spaces, hyphens only).'];
        }
        if (empty($student_name) || mb_strlen($student_name) > 100 || !preg_match('/^[a-zA-Z\s\.\'\-]+$/', $student_name)) {
            return ['status' => 'error', 'message' => 'Valid Student Name required (letters, spaces, dots, hyphens only).'];
        }
        if (strlen($student_email) > 100 || strlen($section) > 10) {
            return ['status' => 'error', 'message' => 'Student email or section exceeds the allowed length.'];
        }
        if ($gender === '') {
            $gender = null;
        } elseif (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
            return ['status' => 'error', 'message' => 'Invalid gender selected.'];
        }

        // Check duplicate roll
        $chk = $this->conn->prepare("SELECT id, student_image, username FROM students WHERE roll_no = ? AND institution_id = ? AND id != ?");
        $chk->bind_param("sii", $roll_no, $this->institutionId, $student_id);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $chk->close();
            return ['status' => 'error', 'message' => "Another student already has Roll No '$roll_no'."];
        }
        $chk->close();

        // Get current image & username
        $curr = $this->conn->prepare("SELECT student_image, username FROM students WHERE id = ? AND institution_id = ?");
        $curr->bind_param("ii", $student_id, $this->institutionId);
        $curr->execute();
        $currData = $curr->get_result()->fetch_assoc();
        $curr->close();
        if (!$currData) return ['status' => 'error', 'message' => 'Student record not found.'];

        $student_image = $currData['student_image'];
        $username = $currData['username'];

        if (!empty($fileData['student_image']['name']) && $fileData['student_image']['error'] === UPLOAD_ERR_OK) {
            $imgValidation = validateImageUploadSecure($fileData['student_image']);
            if ($imgValidation['valid']) {
                $student_image = $imgValidation['filename'];
            }
        }

        $this->conn->begin_transaction();
        try {
            $sql = "UPDATE students SET name=?, father_name=?, father_cnic=?, father_profession=?, religion=?, admission_form_no=?, email=?, phone=?, parent_phone=?, class_name=?, section=?, roll_no=?, gender=?, dob=?, address=?, cnic=?, technology_id=?, fee_plan_id=?, student_image=? WHERE id=? AND institution_id=?";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("ssssssssssssssssiisii", 
                $student_name, $father_name, $father_cnic, $father_profession, $religion, $admission_form_no,
                $student_email, $phone, $parent_phone, $class_name, $section, $roll_no, $gender, $dob, $address, $cnic, 
                $technology_id, $fee_plan_id, $student_image, $student_id, $this->institutionId
            );
            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }
            $stmt->close();

            if (!$this->syncUserAccountInfo($username, $roll_no, ['name' => $student_name, 'email' => $student_email !== '' ? $student_email : null])) {
                throw new Exception('Unable to synchronize the student login account.');
            }

            if (isset($postData['fee_plan_assignments']) || isset($postData['fee_plan_id'])) {
                $syncRes = $feePlanService->updateStudentAssignments(
                    $student_id,
                    $sanitizedAssignments,
                    $userEmail,
                    $this->activeSessionId,
                    true // hasActiveTransaction = true
                );
                if (($syncRes['status'] ?? '') !== 'success') {
                    throw new Exception($syncRes['message'] ?? 'Failed to update student fee package assignments.');
                }
            }

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_UPDATE", "Updated student ID $student_id: $student_name ($roll_no)");
            $this->conn->commit();

            return ['status' => 'success', 'message' => 'Student updated successfully!'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Update failed: ' . $e->getMessage()];
        }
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
    public function getStudentFeePlanAssignments(int $studentId): array {
        $feePlanService = new StudentFeePlanService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
        return $feePlanService->getStudentAssignments($studentId);
    }

    /**
     * Delete Student
     */
    public function deleteStudent(int $studentId, string $userEmail): array {
        if ($studentId <= 0) return ['status' => 'error', 'message' => 'Invalid student ID'];

        $this->conn->begin_transaction();
        try {
            $get = $this->conn->prepare("SELECT name, roll_no, username FROM students WHERE id = ? AND institution_id = ?");
            $get->bind_param("ii", $studentId, $this->institutionId);
            $get->execute();
            $student = $get->get_result()->fetch_assoc();
            $get->close();

            if (!$student) throw new Exception("Student not found.");

            $del_s = $this->conn->prepare("DELETE FROM students WHERE id = ? AND institution_id = ?");
            $del_s->bind_param("ii", $studentId, $this->institutionId);
            $del_s->execute();
            $del_s->close();

            if (!empty($student['username'])) {
                $del_u = $this->conn->prepare("DELETE FROM users WHERE username = ? AND institution_id = ?");
                $del_u->bind_param("si", $student['username'], $this->institutionId);
                $del_u->execute();
                $del_u->close();
            }

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_DELETE", "Deleted student: " . $student['name'] . " (ID: $studentId, Roll: " . $student['roll_no'] . ")");
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Student deleted successfully'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Delete failed: ' . $e->getMessage()];
        }
    }

    /**
     * Bulk Status Update
     */
    public function bulkStatusUpdate(array $selectedIds, string $statusVal, string $reason, string $userEmail): array {
        $validStatuses = ['active', 'pending_payment', 'suspended', 'graduated'];
        if (!in_array($statusVal, $validStatuses)) return ['status' => 'error', 'message' => 'Invalid status'];
        if (empty($selectedIds)) return ['status' => 'error', 'message' => 'No students selected'];

        $cleanIds = array_filter(array_map('intval', $selectedIds), fn($id) => $id > 0);
        if (empty($cleanIds)) return ['status' => 'error', 'message' => 'No valid IDs'];

        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $types = str_repeat('i', count($cleanIds));

        $this->conn->begin_transaction();
        try {
            $sql = "UPDATE students SET status = ? WHERE id IN ($placeholders) AND institution_id = ?";
            $stmt = $this->conn->prepare($sql);
            $bindParams = array_merge([$statusVal], $cleanIds, [$this->institutionId]);
            $stmt->bind_param('s' . $types . 'i', ...$bindParams);
            $stmt->execute();
            $stmt->close();

            // Sync user accounts blocked status
            $isBlocked = in_array($statusVal, ['pending_payment', 'suspended'], true) ? 1 : 0;
            if ($statusVal === 'pending_payment' && trim($reason) === '') {
                $reason = 'Admission pending first fee payment.';
            }
            $u_sql = "UPDATE users u JOIN students s ON u.username = s.username 
                      SET u.blocked = ?, u.suspension_reason = ? 
                      WHERE s.id IN ($placeholders) AND s.institution_id = ?";
            $u_stmt = $this->conn->prepare($u_sql);
            $u_params = array_merge([$isBlocked, $reason], $cleanIds, [$this->institutionId]);
            $u_stmt->bind_param('is' . $types . 'i', ...$u_params);
            $u_stmt->execute();
            $u_stmt->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_BULK_STATUS", "Updated status to '$statusVal' for " . count($cleanIds) . " students");
            $this->conn->commit();
            return ['status' => 'success', 'message' => "Updated status for " . count($cleanIds) . " students."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Bulk update failed: ' . $e->getMessage()];
        }
    }

    /**
     * Bulk Delete
     */
    public function bulkDelete(array $selectedIds, string $userEmail): array {
        $cleanIds = array_filter(array_map('intval', $selectedIds), fn($id) => $id > 0);
        if (empty($cleanIds)) return ['status' => 'error', 'message' => 'No valid IDs provided'];

        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $types = str_repeat('i', count($cleanIds));

        $this->conn->begin_transaction();
        try {
            // Delete users first
            $u_sql = "DELETE u FROM users u JOIN students s ON u.username = s.username WHERE s.id IN ($placeholders) AND s.institution_id = ?";
            $u_stmt = $this->conn->prepare($u_sql);
            $u_params = array_merge($cleanIds, [$this->institutionId]);
            $u_stmt->bind_param($types . 'i', ...$u_params);
            $u_stmt->execute();
            $u_stmt->close();

            // Delete students
            $s_sql = "DELETE FROM students WHERE id IN ($placeholders) AND institution_id = ?";
            $s_stmt = $this->conn->prepare($s_sql);
            $s_stmt->bind_param($types . 'i', ...$u_params);
            $s_stmt->execute();
            $count = $s_stmt->affected_rows;
            $s_stmt->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_BULK_DELETE", "Permanently deleted $count students");
            $this->conn->commit();
            return ['status' => 'success', 'message' => "Permanently deleted $count students."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Bulk delete failed: ' . $e->getMessage()];
        }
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
            return ['status' => 'error', 'message' => 'Password reset failed: ' . $e->getMessage()];
        }
    }

    /**
     * Bulk Promotion
     */
    public function bulkPromote(array $selectedIds, string $promoteType, ?string $targetClass, ?string $targetSection, ?int $targetSessionId, string $userEmail): array {
        $cleanIds = array_filter(array_map('intval', $selectedIds), fn($id) => $id > 0);
        if (empty($cleanIds)) return ['status' => 'error', 'message' => 'No students selected'];

        // Strict tenant-scoping: target academic session must belong to this institution
        if ($promoteType !== 'graduate') {
            if (!$targetSessionId) {
                return ['status' => 'error', 'message' => 'Target academic session is required.'];
            }
            $sessStmt = $this->conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
            $sessStmt->bind_param("ii", $targetSessionId, $this->institutionId);
            $sessStmt->execute();
            $validSession = $sessStmt->get_result()->num_rows === 1;
            $sessStmt->close();

            if (!$validSession) {
                return ['status' => 'error', 'message' => 'Invalid target academic session.'];
            }
        }

        $promotedBy = null;
        if (!empty($userEmail)) {
            $uStmt = $this->conn->prepare("SELECT id FROM users WHERE email = ? AND institution_id = ? LIMIT 1");
            if ($uStmt) {
                $uStmt->bind_param("si", $userEmail, $this->institutionId);
                $uStmt->execute();
                $uRow = $uStmt->get_result()->fetch_assoc();
                if ($uRow) $promotedBy = (int)$uRow['id'];
                $uStmt->close();
            }
        }

        $this->conn->begin_transaction();
        try {
            $ins_log = $this->conn->prepare("INSERT INTO student_promotion_history (institution_id, student_id, from_class, from_section, to_class, to_section, action_type, session_id, promoted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$ins_log) {
                throw new RuntimeException("Failed to prepare promotion log query: " . $this->conn->error);
            }
            $successCount = 0;

            foreach ($cleanIds as $sId) {
                $cur = $this->conn->prepare("SELECT class_name, section, status FROM students WHERE id = ? AND institution_id = ? FOR UPDATE");
                $cur->bind_param("ii", $sId, $this->institutionId);
                $cur->execute();
                $sData = $cur->get_result()->fetch_assoc();
                $cur->close();

                if (!$sData) continue;

                $fromClass = $sData['class_name'];
                $fromSection = $sData['section'];
                $promoSessionId = $targetSessionId;

                if ($promoteType === 'graduate') {
                    $upd = $this->conn->prepare("UPDATE students SET status = 'graduated' WHERE id = ? AND institution_id = ?");
                    $upd->bind_param("ii", $sId, $this->institutionId);
                    $upd->execute();
                    $upd->close();

                    $act = 'graduate';
                    $toC = 'Alumni';
                    $toS = '';
                    $promoSessionId = null;
                } elseif ($promoteType === 'readmit') {
                    $upd = $this->conn->prepare("UPDATE students SET status = 'active', class_name = ?, section = ?, session_id = ? WHERE id = ? AND institution_id = ?");
                    $upd->bind_param("ssiii", $targetClass, $targetSection, $targetSessionId, $sId, $this->institutionId);
                    $upd->execute();
                    $upd->close();

                    $act = 'readmit';
                    $toC = $targetClass;
                    $toS = $targetSection;
                } elseif ($promoteType === 'demo') {
                    $upd = $this->conn->prepare("UPDATE students SET class_name = ?, section = ?, session_id = ? WHERE id = ? AND institution_id = ?");
                    $upd->bind_param("ssiii", $targetClass, $targetSection, $targetSessionId, $sId, $this->institutionId);
                    $upd->execute();
                    $upd->close();

                    $act = 'demo';
                    $toC = $targetClass;
                    $toS = $targetSection;
                } else {
                    $upd = $this->conn->prepare("UPDATE students SET status = 'active', class_name = ?, section = ?, session_id = ? WHERE id = ? AND institution_id = ?");
                    $upd->bind_param("ssiii", $targetClass, $targetSection, $targetSessionId, $sId, $this->institutionId);
                    $upd->execute();
                    $upd->close();

                    $act = 'promote';
                    $toC = $targetClass;
                    $toS = $targetSection;
                }

                $ins_log->bind_param("iisssssii", $this->institutionId, $sId, $fromClass, $fromSection, $toC, $toS, $act, $promoSessionId, $promotedBy);
                $ins_log->execute();
                $successCount++;
            }
            $ins_log->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_BULK_PROMOTE", "Processed promotion/graduation for $successCount students");
            $this->conn->commit();
            return ['status' => 'success', 'message' => "Successfully processed $successCount students."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Promotion failed: ' . $e->getMessage()];
        }
    }

    /**
     * Change Password
     */
    public function changePassword(int $studentId, string $newPassword, string $userEmail): array {
        if ($studentId <= 0 || strlen($newPassword) < 4) {
            return ['status' => 'error', 'message' => 'Password must be at least 4 characters'];
        }

        $s_stmt = $this->conn->prepare("SELECT name, roll_no, username, email FROM students WHERE id = ? AND institution_id = ?");
        $s_stmt->bind_param("ii", $studentId, $this->institutionId);
        $s_stmt->execute();
        $student = $s_stmt->get_result()->fetch_assoc();
        $s_stmt->close();
        if (!$student) return ['status' => 'error', 'message' => 'Student record not found'];

        require_once(__DIR__ . '/StudentCredentialService.php');
        $credSvc = new StudentCredentialService($this->conn, $this->institutionId);
        $credSettings = $credSvc->getSettings();
        $forceChange = !empty($credSettings['force_password_change']) ? 1 : 0;

        $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
        $this->conn->begin_transaction();
        try {
            $studentUsername = trim((string)($student['username'] ?? ''));
            $studentRollNo = trim((string)($student['roll_no'] ?? ''));
            $studentEmail = trim((string)($student['email'] ?? ''));

            $u_find = $this->conn->prepare("
                SELECT id FROM users
                WHERE institution_id = ?
                  AND role = 'student'
                  AND (
                    (username = ? AND ? <> '')
                    OR (username = ? AND ? <> '')
                    OR (email = ? AND ? <> '')
                  )
            ");
            if (!$u_find) {
                throw new Exception('Unable to prepare portal account lookup.');
            }
            $u_find->bind_param("issssss", $this->institutionId, $studentUsername, $studentUsername, $studentRollNo, $studentRollNo, $studentEmail, $studentEmail);
            $u_find->execute();
            $existingUsers = $u_find->get_result()->fetch_all(MYSQLI_ASSOC);
            $u_find->close();

            if (!empty($existingUsers)) {
                $u_stmt = $this->conn->prepare("
                    UPDATE users
                    SET password = ?, name = ?, blocked = 0, suspension_reason = NULL, is_verified = 1,
                        force_password_change = ?, last_password_change = CURRENT_TIMESTAMP
                    WHERE institution_id = ?
                      AND role = 'student'
                      AND (
                        (username = ? AND ? <> '')
                        OR (username = ? AND ? <> '')
                        OR (email = ? AND ? <> '')
                      )
                ");
                if (!$u_stmt) {
                    throw new Exception('Unable to prepare portal account update.');
                }
                $u_stmt->bind_param("ssiissssss", $hashed, $student['name'], $forceChange, $this->institutionId, $studentUsername, $studentUsername, $studentRollNo, $studentRollNo, $studentEmail, $studentEmail);
                $u_stmt->execute();
                $u_stmt->close();
            } else {
                if ($studentUsername !== '') {
                    $portalEmail = !empty($studentEmail) ? $studentEmail : null;
                    $ins_stmt = $this->conn->prepare("
                        INSERT INTO users (name, email, institution_id, password, username, role, is_verified, force_password_change, last_password_change)
                        VALUES (?, ?, ?, ?, ?, 'student', 1, ?, CURRENT_TIMESTAMP)
                    ");
                    if (!$ins_stmt) {
                        throw new Exception('Unable to prepare portal account creation.');
                    }
                    $ins_stmt->bind_param("ssissi", $student['name'], $portalEmail, $this->institutionId, $hashed, $studentUsername, $forceChange);
                    $ins_stmt->execute();
                    $ins_stmt->close();
                } else {
                    $created = $this->createStudentUserAccount($student['name'], null, $hashed, $studentRollNo, true, $forceChange);
                    if (isset($created['error'])) {
                        throw new Exception('Portal account creation failed: ' . ($created['message'] ?? 'Error'));
                    }
                    $studentUsername = $created['username'];

                    $syncStudent = $this->conn->prepare("UPDATE students SET username = ? WHERE id = ? AND institution_id = ?");
                    if (!$syncStudent) {
                        throw new Exception('Unable to sync generated portal username.');
                    }
                    $syncStudent->bind_param("sii", $studentUsername, $studentId, $this->institutionId);
                    $syncStudent->execute();
                    $syncStudent->close();
                }
            }

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_PASSWORD_CHANGE", "Changed password for student " . $student['name'] . " (Roll: " . $student['roll_no'] . ")");
            $this->conn->commit();
            return ['status' => 'success', 'message' => "Password updated successfully for " . $student['name']];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Password update failed: ' . $e->getMessage()];
        }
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
            $s_stmt = $this->conn->prepare("UPDATE students SET status = ? WHERE id = ? AND institution_id = ?");
            $s_stmt->bind_param("sii", $newStatus, $studentId, $this->institutionId);
            $s_stmt->execute();
            $s_stmt->close();

            $get = $this->conn->prepare("SELECT name, roll_no, username FROM students WHERE id = ?");
            $get->bind_param("i", $studentId);
            $get->execute();
            $student = $get->get_result()->fetch_assoc();
            $get->close();

            if ($student && !empty($student['username'])) {
                $u_stmt = $this->conn->prepare("UPDATE users SET blocked = ?, suspension_reason = ? WHERE username = ? AND institution_id = ?");
                $u_stmt->bind_param("issi", $isBlocked, $reason, $student['username'], $this->institutionId);
                $u_stmt->execute();
                $u_stmt->close();
            }

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_SUSPENSION_TOGGLE", "Set account status to '$newStatus' for student " . ($student['name'] ?? $studentId));
            $this->conn->commit();
            return ['status' => 'success', 'message' => "Account is now $newStatus."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Status update failed: ' . $e->getMessage()];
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
            'father_cnic' => -1, 'father_profession' => -1, 'religion' => -1, 'admission_form_no' => -1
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
                elseif (strpos($col, 'tech') !== false || strpos($col, 'program') !== false) $col_map['technology'] = $idx;
                elseif (strpos($col, 'dept') !== false || strpos($col, 'department') !== false) $col_map['department'] = $idx;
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

        $stmt = $this->conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, father_name, father_cnic, father_profession, religion, admission_form_no, gender, dob, address, cnic, phone, parent_phone, class_name, section, email, department_id, technology_id, fee_plan_id, enrollment_date, status, username) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            fclose($handle);
            return ['status' => 'error', 'message' => 'Unable to prepare student import statement.'];
        }
        $feePlanService = new StudentFeePlanService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
        $institutionData = $this->getInstitutionData();

        $imported = 0;
        $errors = 0;
        $details = [];
        $detailLimit = 50;
        $rowNumber = 1;
        require_once(__DIR__ . '/StudentCredentialService.php');
        $credSvc = new StudentCredentialService($this->conn, $this->institutionId);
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
            $en_date = $parseDate($cell($data, $col_map['enrollment'], 30), date('Y-m-d'));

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

            $phone_val = preg_replace('/[^0-9\+\-\s]/', '', $raw_phone);
            $parent_phone_val = preg_replace('/[^0-9\+\-\s]/', '', $raw_parent_phone);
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
                    'installment_count' => $mode === 'installments' ? (int)($cell($data, $installmentColumns[$slot] ?? -1, 4) ?: 8) : null,
                    'first_due_date' => $parseDate($cell($data, $firstDueDateColumns[$slot] ?? -1, 30), $en_date),
                ];
            }
            $valPlans = $feePlanService->validateAssignments($assignments);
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
                $userRes = $this->createStudentUserAccount($name, $email, $hashed, $roll, true, $forceChange);
                if (isset($userRes['error'])) throw new Exception($userRes['message'] ?? 'Account error');

                $gen_username = $userRes['username'];
                $stmt->bind_param("iissssssssssssssssiiisss",
                    $this->institutionId,
                    $this->activeSessionId,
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
                    if (!empty($sanitizedAssignments) && $studentId > 0) {
                        $blockReason = 'Admission pending first fee payment.';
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

        $this->conn->begin_transaction();
        try {
            foreach ($scores as $sid => $score) {
                $sid = intval($sid);
                if ($sid <= 0 || trim((string)$score) === '' || !is_numeric($score)) continue;

                $marks = floatval($score);
                if ($marks > $max_marks || $marks < 0) continue; // Skip invalid scores

                $studentScopeStmt->bind_param('iiissssii', $sid, $this->institutionId, $eventSessionId,
                    $eventClass, $eventClass, $eventSection, $eventSection, $eventTechnologyId, $eventTechnologyId);
                $studentScopeStmt->execute();
                if (!$studentScopeStmt->get_result()->fetch_assoc()) continue;

                $percentage = ($max_marks > 0) ? ($marks / $max_marks * 100) : 0;

                // Check if result already exists for this event and student
                $chk_stmt->bind_param("iii", $eventId, $sid, $this->institutionId);
                $chk_stmt->execute();
                $exists = $chk_stmt->get_result()->num_rows > 0;
                
                if ($exists) {
                    $upd_stmt->bind_param("ddiii", $marks, $percentage, $eventId, $sid, $this->institutionId);
                    if ($upd_stmt->execute()) {
                        $updatedCount++;
                    }
                } else {
                    $ins_stmt->bind_param("iiidssddii", $this->institutionId, $sid, $subjectId, $percentage, $examDate, $examType, $marks, $max_marks, $eventId, $catId);
                    if ($ins_stmt->execute()) {
                        $insertedCount++;
                    }
                }
            }
            $ins_stmt->close();
            $upd_stmt->close();
            $chk_stmt->close();
            $studentScopeStmt->close();

            $total = $insertedCount + $updatedCount;
            logAdminAction($this->conn, $this->institutionId, $userEmail, "ASSESSMENT_MARKS_SAVED", "Recorded marks for Assessment Event ID: $eventId (Inserted: $insertedCount, Updated: $updatedCount)");
            $this->conn->commit();
            return ['status' => 'success', 'message' => "Performance records saved. New: $insertedCount, Updated: $updatedCount."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Failed to save performance: ' . $e->getMessage()];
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
    public function getStudentsPaginated(array $filters, array $userTechIds, bool $isRestrictedRole): array {
        $class_filter = $filters['class'] ?? '';
        $section_filter = $filters['section'] ?? '';
        $status_filter = $filters['status'] ?? 'active';
        $technology_filter = !empty($filters['technology']) ? intval($filters['technology']) : '';
        $search_roll = trim($filters['search_roll'] ?? '');
        $page = max(1, intval($filters['page'] ?? 1));
        $limit = intval($filters['limit'] ?? 24);
        if (!in_array($limit, [12, 24, 48, 96], true)) $limit = 24;
        $offset = ($page - 1) * $limit;

        $use_multi_tech = false;
        if ($isRestrictedRole && !empty($userTechIds)) {
            if (empty($technology_filter) || !in_array($technology_filter, $userTechIds)) {
                $technology_filter = '';
                $use_multi_tech = true;
            }
        }

        $where = " FROM students WHERE institution_id = ?";
        $params = [$this->institutionId];
        $types = 'i';

        if ($this->activeSessionId !== null && $this->activeSessionId != -1) {
            $where .= " AND session_id = ?";
            $params[] = $this->activeSessionId;
            $types .= 'i';
        }

        if ($status_filter !== 'all') {
            $where .= " AND status = ?";
            $params[] = $status_filter;
            $types .= 's';
        }

        if (!empty($class_filter)) {
            $where .= " AND class_name = ?";
            $params[] = $class_filter;
            $types .= 's';
        }

        if (!empty($section_filter)) {
            $where .= " AND section = ?";
            $params[] = $section_filter;
            $types .= 's';
        }

        if ($use_multi_tech) {
            $tech_ph = implode(',', array_fill(0, count($userTechIds), '?'));
            $where .= " AND technology_id IN ($tech_ph)";
            $params = array_merge($params, $userTechIds);
            $types .= str_repeat('i', count($userTechIds));
        } elseif (!empty($technology_filter)) {
            $where .= " AND technology_id = ?";
            $params[] = $technology_filter;
            $types .= 'i';
        }

        if (!empty($search_roll)) {
            $where .= " AND (roll_no LIKE ? OR name LIKE ? OR username LIKE ?)";
            $search_like = '%' . $search_roll . '%';
            array_push($params, $search_like, $search_like, $search_like);
            $types .= 'sss';
        }

        // Count Total
        $count_query = "SELECT COUNT(*) AS total" . $where;
        $count_stmt = $this->conn->prepare($count_query);
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total = intval($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $count_stmt->close();

        $totalPages = max(1, intval(ceil($total / $limit)));
        if ($page > $totalPages) {
            $page = $totalPages;
            $offset = ($page - 1) * $limit;
        }

        // Fetch Records
        $query = "SELECT *" . $where . " ORDER BY class_name, section, roll_no LIMIT ? OFFSET ?";
        $page_params = array_merge($params, [$limit, $offset]);
        $page_types = $types . 'ii';
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param($page_types, ...$page_params);
        $stmt->execute();
        $result = $stmt->get_result();

        $students = [];
        while ($row = $result->fetch_assoc()) $students[] = $row;
        $stmt->close();

        return [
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

    /**
     * Get Filter Dropdown Lists (Classes, Sections, Technologies, Sessions, Subjects)
     */
    public function getFilterOptions(array $userTechIds, bool $isRestrictedRole): array {
        static $staticCache = [];
        $cacheKey = "fo_v2_" . $this->institutionId . "_" . $this->activeSessionId . "_" . ($isRestrictedRole ? '1' : '0') . "_" . implode(',', $userTechIds);
        
        if (isset($staticCache[$cacheKey])) {
            return $staticCache[$cacheKey];
        }

        if (session_status() !== PHP_SESSION_NONE && isset($_SESSION['filter_cache'][$cacheKey]) && ($_SESSION['filter_cache'][$cacheKey]['expires'] ?? 0) > time()) {
            $staticCache[$cacheKey] = $_SESSION['filter_cache'][$cacheKey]['data'];
            return $staticCache[$cacheKey];
        }

        // Classes
        $classes = [];
        $c_sql = "
            SELECT class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
            UNION
            SELECT class_name FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
            UNION
            SELECT DISTINCT class_name FROM students WHERE status = 'active' AND institution_id = ? AND class_name != '' AND class_name IS NOT NULL
        ";
        $c_params = [$this->institutionId, $this->institutionId, $this->institutionId];
        $c_types = "iii";
        if ($isRestrictedRole && !empty($userTechIds)) {
            $tech_ph = implode(',', array_fill(0, count($userTechIds), '?'));
            $c_sql .= " AND technology_id IN ($tech_ph)";
            $c_params = array_merge($c_params, $userTechIds);
            $c_types .= str_repeat('i', count($userTechIds));
        }
        if ($this->activeSessionId !== null && $this->activeSessionId != -1) {
            $c_sql .= " AND session_id = ?";
            $c_params[] = $this->activeSessionId;
            $c_types .= "i";
        }
        $c_sql .= " ORDER BY class_name";
        $c_stmt = $this->conn->prepare($c_sql);
        if ($c_stmt) {
            $c_stmt->bind_param($c_types, ...$c_params);
            $c_stmt->execute();
            $c_res = $c_stmt->get_result();
            while ($r = $c_res->fetch_assoc()) $classes[] = $r['class_name'];
            $c_stmt->close();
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
                                  JOIN departments d ON t.dept_id = d.id 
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
        $d_stmt = $this->conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name");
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
            SELECT fp.id, fp.name, fp.short_code, fp.plan_type, fp.total_amount
            FROM fee_plans fp
            WHERE fp.institution_id = ?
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
                $all_fee_plans[] = $r;
            }
            $p_stmt->close();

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
                                         ORDER BY created_at DESC LIMIT 3");
        if ($annStmt) {
            $annStmt->bind_param("i", $this->institutionId);
            $annStmt->execute();
            $aRes = $annStmt->get_result();
            while ($row = $aRes->fetch_assoc()) {
                $announcements[] = $row;
            }
            $annStmt->close();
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
            'announcements' => $announcements
        ];
    }
}
