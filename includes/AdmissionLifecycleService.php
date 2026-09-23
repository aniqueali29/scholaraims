<?php
/**
 * AdmissionLifecycleService - Domain Service for Managing Admission State Transitions & Auditing
 * ScholarAIMS Enterprise Admission Lifecycle Architecture
 */

require_once __DIR__ . '/student_security_helpers.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/AdmissionRefundService.php';
require_once __DIR__ . '/RollNumberService.php';

class AdmissionLifecycleService {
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
     * Helper to fetch admission record for transition validation
     */
    private function getAdmissionForUpdate(int $admissionId): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $admissionId, $this->institutionId);
        $stmt->execute();
        $adm = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $adm ?: null;
    }

    /**
     * Phase 8: Freeze Admission
     * Allowed status: 'active'
     */
    public function freezeAdmission(int $admissionId, array $data, int $userId): array {
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if ($adm['status'] !== 'active') {
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot freeze admission in '{$adm['status']}' state. Must be 'active'."];
        }

        $effectiveDate = !empty($data['effective_date']) ? trim($data['effective_date']) : date('Y-m-d');
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Student Requested Freeze';
        $expectedResumeDate = !empty($data['expected_resume_date']) ? trim($data['expected_resume_date']) : null;
        $feeTreatment = !empty($data['fee_treatment']) ? trim($data['fee_treatment']) : 'pause_future_billing';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';

        $studentId = (int)$adm['student_id'];

        $this->conn->begin_transaction();
        try {
            // 1. Update student_admissions
            $stmt = $this->conn->prepare("
                UPDATE student_admissions 
                SET status = 'frozen', 
                    freeze_date = ?, 
                    expected_resume_date = ?, 
                    remarks = CONCAT(COALESCE(remarks, ''), '\n[FROZEN ', ?, ']: ', ?, ' (Fee treatment: ', ?, ')'),
                    updated_by_user_id = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?
            ");
            $stmt->bind_param("sssssiii", $effectiveDate, $expectedResumeDate, $effectiveDate, $reason, $feeTreatment, $userId, $admissionId, $this->institutionId);
            if (!$stmt->execute()) {
                throw new Exception("Failed to update admission status to frozen: " . $stmt->error);
            }
            $stmt->close();

            // 2. Status history
            $hist = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'freeze', 'active', 'frozen', ?, ?, ?, ?)
            ");
            $histRemarks = "Fee treatment: $feeTreatment" . ($remarks ? " | $remarks" : "");
            $hist->bind_param("iiisssi", $this->institutionId, $studentId, $admissionId, $effectiveDate, $reason, $histRemarks, $userId);
            if (!$hist->execute()) {
                throw new Exception("Failed to insert status history: " . $hist->error);
            }
            $hist->close();

            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'status' => 'frozen',
                'fee_treatment' => $feeTreatment,
                'message' => 'Admission successfully frozen.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Phase 8: Resume Admission
     * Allowed status: 'frozen'
     */
    public function resumeAdmission(int $admissionId, array $data, int $userId): array {
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if ($adm['status'] !== 'frozen') {
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot resume admission in '{$adm['status']}' state. Must be 'frozen'."];
        }

        $resumeDate = !empty($data['resume_date']) ? trim($data['resume_date']) : date('Y-m-d');
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Resumed Studies';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';
        $className = !empty($data['class_name']) ? trim($data['class_name']) : $adm['class_name'];
        $section = !empty($data['section']) ? trim($data['section']) : $adm['section'];

        $studentId = (int)$adm['student_id'];

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("
                UPDATE student_admissions 
                SET status = 'active', 
                    resume_date = ?, 
                    class_name = ?,
                    section = ?,
                    remarks = CONCAT(COALESCE(remarks, ''), '\n[RESUMED ', ?, ']: ', ?),
                    updated_by_user_id = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?
            ");
            $stmt->bind_param("sssssiii", $resumeDate, $className, $section, $resumeDate, $reason, $userId, $admissionId, $this->institutionId);
            if (!$stmt->execute()) {
                throw new Exception("Failed to resume admission: " . $stmt->error);
            }
            $stmt->close();

            $hist = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'resume', 'frozen', 'active', ?, ?, ?, ?)
            ");
            $hist->bind_param("iiisssi", $this->institutionId, $studentId, $admissionId, $resumeDate, $reason, $remarks, $userId);
            if (!$hist->execute()) {
                throw new Exception("Failed to insert resume status history: " . $hist->error);
            }
            $hist->close();

            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'status' => 'active',
                'message' => 'Admission successfully resumed to active.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Phase 9: Cancel Admission
     * Allowed statuses: 'active', 'frozen'
     * Irreversible through normal workflow. No normal "Undo Cancel" button.
     */
    public function cancelAdmission(int $admissionId, array $data, int $userId): array {
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if (!in_array($adm['status'], ['active', 'frozen'])) {
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot cancel admission in '{$adm['status']}' state."];
        }

        $cancelDate = !empty($data['cancellation_date']) ? trim($data['cancellation_date']) : date('Y-m-d');
        $reason = !empty($data['cancellation_reason']) ? trim($data['cancellation_reason']) : '';
        if ($reason === '') {
            return ['success' => false, 'error' => 'REASON_REQUIRED', 'message' => 'Cancellation reason is mandatory.'];
        }

        $studentId = (int)$adm['student_id'];
        $oldStatus = $adm['status'];

        $this->conn->begin_transaction();
        try {
            // 1. Update admission to cancelled
            $stmt = $this->conn->prepare("
                UPDATE student_admissions 
                SET status = 'cancelled', 
                    cancellation_date = ?, 
                    cancellation_reason = ?, 
                    remarks = CONCAT(COALESCE(remarks, ''), '\n[CANCELLED ', ?, ']: ', ?),
                    updated_by_user_id = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?
            ");
            $stmt->bind_param("ssssiii", $cancelDate, $reason, $cancelDate, $reason, $userId, $admissionId, $this->institutionId);
            if (!$stmt->execute()) {
                throw new Exception("Failed to update admission status: " . $stmt->error);
            }
            $stmt->close();

            // 2. Status history
            $hist = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'cancel', ?, 'cancelled', ?, ?, ?, ?)
            ");
            $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';
            $hist->bind_param("iiissssi", $this->institutionId, $studentId, $admissionId, $oldStatus, $cancelDate, $reason, $remarks, $userId);
            if (!$hist->execute()) {
                throw new Exception("Failed to insert cancellation history: " . $hist->error);
            }
            $hist->close();

            // 3. Process refund if requested
            $refundAmount = (float)($data['refund_amount'] ?? 0);
            $refundInfo = null;
            if ($refundAmount > 0) {
                $refundService = new AdmissionRefundService($this->conn, $this->institutionId);
                $refRes = $refundService->issueRefund($admissionId, [
                    'amount' => $refundAmount,
                    'refund_date' => $cancelDate,
                    'refund_method' => $data['refund_method'] ?? 'cheque',
                    'reference_no' => $data['refund_reference_no'] ?? null,
                    'reason' => 'Refund on admission cancellation: ' . $reason
                ], $userId, true);

                if (!$refRes['success']) {
                    throw new Exception("Refund processing failed: " . ($refRes['message'] ?? 'Unknown error'));
                }
                $refundInfo = $refRes;
            }

            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'status' => 'cancelled',
                'refund' => $refundInfo,
                'message' => 'Admission successfully cancelled.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Phase 9: Administrative Reinstatement (Super Admin Only)
     * Rescinds erroneous cancellation with mandatory justification and permanent audit preservation
     */
    public function administrativeReinstate(int $admissionId, array $data, int $userId, string $userRole): array {
        if ($userRole !== 'super_admin') {
            return ['success' => false, 'error' => 'UNAUTHORIZED', 'message' => 'Administrative reinstatement strictly requires Super Admin authority.'];
        }

        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if ($adm['status'] !== 'cancelled') {
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Admission is not cancelled (current state: '{$adm['status']}')."];
        }

        $justification = trim($data['justification'] ?? '');
        if (strlen($justification) < 10) {
            return ['success' => false, 'error' => 'JUSTIFICATION_REQUIRED', 'message' => 'A mandatory detailed justification (min 10 characters) is required for reinstatement.'];
        }

        $effectiveDate = !empty($data['effective_date']) ? trim($data['effective_date']) : date('Y-m-d');
        $studentId = (int)$adm['student_id'];

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("
                UPDATE student_admissions 
                SET status = 'active', 
                    remarks = CONCAT(COALESCE(remarks, ''), '\n[ADMIN REINSTATED ', ?, ' by UID ', ?, ']: ', ?),
                    updated_by_user_id = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?
            ");
            $stmt->bind_param("sisiii", $effectiveDate, $userId, $justification, $userId, $admissionId, $this->institutionId);
            if (!$stmt->execute()) {
                throw new Exception("Failed to reinstate admission: " . $stmt->error);
            }
            $stmt->close();

            $hist = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'administrative_reinstate', 'cancelled', 'active', ?, ?, ?, ?)
            ");
            $auditRemarks = "Prior cancellation rescinded under Super Admin override";
            $hist->bind_param("iiisssi", $this->institutionId, $studentId, $admissionId, $effectiveDate, $justification, $auditRemarks, $userId);
            if (!$hist->execute()) {
                throw new Exception("Failed to record reinstatement history: " . $hist->error);
            }
            $hist->close();

            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'status' => 'active',
                'message' => 'Admission successfully administratively reinstated.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Phase 10: Dropout
     * Allowed statuses: 'active', 'frozen'
     */
    public function dropoutAdmission(int $admissionId, array $data, int $userId): array {
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if (!in_array($adm['status'], ['active', 'frozen'])) {
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot drop out admission in '{$adm['status']}' state."];
        }

        $effectiveDate = !empty($data['effective_date']) ? trim($data['effective_date']) : date('Y-m-d');
        $reason = trim($data['reason'] ?? '');
        if ($reason === '') {
            return ['success' => false, 'error' => 'REASON_REQUIRED', 'message' => 'Dropout reason is required.'];
        }
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';

        $studentId = (int)$adm['student_id'];
        $oldStatus = $adm['status'];

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("
                UPDATE student_admissions 
                SET status = 'dropped_out', 
                    remarks = CONCAT(COALESCE(remarks, ''), '\n[DROPOUT ', ?, ']: ', ?),
                    updated_by_user_id = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?
            ");
            $stmt->bind_param("ssiii", $effectiveDate, $reason, $userId, $admissionId, $this->institutionId);
            if (!$stmt->execute()) {
                throw new Exception("Failed to update admission status to dropped_out: " . $stmt->error);
            }
            $stmt->close();

            $hist = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'dropout', ?, 'dropped_out', ?, ?, ?, ?)
            ");
            $hist->bind_param("iiissssi", $this->institutionId, $studentId, $admissionId, $oldStatus, $effectiveDate, $reason, $remarks, $userId);
            if (!$hist->execute()) {
                throw new Exception("Failed to insert dropout history: " . $hist->error);
            }
            $hist->close();

            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'status' => 'dropped_out',
                'message' => 'Student successfully recorded as dropped out.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Phase 10: Rejoin Admission (within same intake/session)
     * Allowed status: 'dropped_out'
     */
    public function rejoinAdmission(int $admissionId, array $data, int $userId): array {
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if ($adm['status'] !== 'dropped_out') {
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot rejoin admission in '{$adm['status']}' state. Must be 'dropped_out'."];
        }

        $effectiveDate = !empty($data['effective_date']) ? trim($data['effective_date']) : date('Y-m-d');
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Student Rejoined Study';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';

        $studentId = (int)$adm['student_id'];

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("
                UPDATE student_admissions 
                SET status = 'active', 
                    remarks = CONCAT(COALESCE(remarks, ''), '\n[REJOINED ', ?, ']: ', ?),
                    updated_by_user_id = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?
            ");
            $stmt->bind_param("ssiii", $effectiveDate, $reason, $userId, $admissionId, $this->institutionId);
            if (!$stmt->execute()) {
                throw new Exception("Failed to rejoin admission: " . $stmt->error);
            }
            $stmt->close();

            $hist = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'rejoin', 'dropped_out', 'active', ?, ?, ?, ?)
            ");
            $hist->bind_param("iiisssi", $this->institutionId, $studentId, $admissionId, $effectiveDate, $reason, $remarks, $userId);
            if (!$hist->execute()) {
                throw new Exception("Failed to insert rejoin history: " . $hist->error);
            }
            $hist->close();

            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'status' => 'active',
                'message' => 'Student successfully rejoined same admission.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Phase 11: Re-Admission into a new session
     * Keeps same students.id, creates new student_admissions row, preserves old admission
     */
    public function readmitStudent(int $studentId, array $data, int $userId): array {
        // Verify student exists
        $stuStmt = $this->conn->prepare("SELECT * FROM students WHERE id = ? AND institution_id = ?");
        $stuStmt->bind_param("ii", $studentId, $this->institutionId);
        $stuStmt->execute();
        $student = $stuStmt->get_result()->fetch_assoc();
        $stuStmt->close();

        if (!$student) {
            return ['success' => false, 'error' => 'STUDENT_NOT_FOUND', 'message' => 'Student not found.'];
        }

        $newSessionId = (int)($data['academic_session_id'] ?? 0);
        if ($newSessionId <= 0) {
            return ['success' => false, 'error' => 'SESSION_REQUIRED', 'message' => 'Target academic session is required for re-admission.'];
        }

        // Verify target session belongs to institution
        $sessCheck = $this->conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?");
        $sessCheck->bind_param("ii", $newSessionId, $this->institutionId);
        $sessCheck->execute();
        if ($sessCheck->get_result()->num_rows === 0) {
            $sessCheck->close();
            return ['success' => false, 'error' => 'SESSION_NOT_FOUND', 'message' => 'Target academic session not found.'];
        }
        $sessCheck->close();

        // Get latest previous admission
        $prevAdmStmt = $this->conn->prepare("
            SELECT * FROM student_admissions 
            WHERE student_id = ? AND institution_id = ? 
            ORDER BY id DESC LIMIT 1
        ");
        $prevAdmStmt->bind_param("ii", $studentId, $this->institutionId);
        $prevAdmStmt->execute();
        $prevAdm = $prevAdmStmt->get_result()->fetch_assoc();
        $prevAdmStmt->close();

        $prevAdmId = $prevAdm ? (int)$prevAdm['id'] : null;
        $effectiveDate = !empty($data['effective_date']) ? trim($data['effective_date']) : date('Y-m-d');
        $deptId = (int)($data['department_id'] ?? ($prevAdm['department_id'] ?? $student['department_id']));
        $techId = !empty($data['technology_id']) ? (int)$data['technology_id'] : ($prevAdm['technology_id'] ?? $student['technology_id']);
        $className = !empty($data['class_name']) ? trim($data['class_name']) : 'First Year';
        $section = !empty($data['section']) ? trim($data['section']) : ($prevAdm['section'] ?? $student['section']);
        $shift = !empty($data['shift']) ? trim($data['shift']) : ($prevAdm['shift'] ?? $student['shift'] ?? 'Morning');
        $admType = !empty($data['admission_type']) ? trim($data['admission_type']) : 'readmission';
        $formNo = !empty($data['admission_form_no']) ? trim($data['admission_form_no']) : ($prevAdm['admission_form_no'] ?? null);
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Re-admission into session';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : 'Re-admitted into later session';

        // Generate or accept new roll number
        $newRoll = !empty($data['roll_number']) ? trim($data['roll_number']) : '';
        if ($newRoll === '') {
            $rollService = new RollNumberService($this->conn, $this->institutionId);
            $genResult = $rollService->generateRollNumber([
                'session_id' => $newSessionId,
                'technology_id' => $techId,
                'shift' => $shift,
                'admission_type' => 'readmission',
                'class_name' => $className,
                'section' => $section
            ]);
            $newRoll = !empty($genResult['roll_no']) ? $genResult['roll_no'] : ($prevAdm['roll_number'] ?? $student['roll_no']) . '-RA';
        }

        $this->conn->begin_transaction();
        try {
            // 1. If previous admission exists, mark its status as 're_admitted'
            if ($prevAdmId) {
                $closeStmt = $this->conn->prepare("
                    UPDATE student_admissions 
                    SET status = 're_admitted', 
                        remarks = CONCAT(COALESCE(remarks, ''), '\n[RE-ADMITTED on ', ?, ']: Re-enrolled under new admission'),
                        updated_by_user_id = ?
                    WHERE id = ? AND institution_id = ?
                ");
                $closeStmt->bind_param("siii", $effectiveDate, $userId, $prevAdmId, $this->institutionId);
                $closeStmt->execute();
                $closeStmt->close();

                // History on old admission
                $histOld = $this->conn->prepare("
                    INSERT INTO `student_admission_status_history` (
                        `institution_id`, `student_id`, `admission_id`,
                        `action_type`, `status_before`, `status_after`,
                        `effective_date`, `reason`, `remarks`,
                        `new_session_id`, `changed_by_user_id`
                    ) VALUES (?, ?, ?, 're_admit', ?, 're_admitted', ?, ?, 'Closed in favor of new session admission', ?, ?)
                ");
                $oldStatus = $prevAdm['status'];
                $histOld->bind_param("iiisssii", $this->institutionId, $studentId, $prevAdmId, $oldStatus, $effectiveDate, $reason, $newSessionId, $userId);
                $histOld->execute();
                $histOld->close();
            }

            // 2. Create NEW student_admissions row
            $legacyImportKey = "sa_inst_{$this->institutionId}_std_{$studentId}_readmit_" . time() . '_' . bin2hex(random_bytes(4));
            $stmtNew = $this->conn->prepare("
                INSERT INTO `student_admissions` (
                    `institution_id`, `student_id`, `roll_number`, `admission_form_no`,
                    `academic_session_id`, `department_id`, `technology_id`,
                    `class_name`, `section`, `admission_type`, `shift`, `status`,
                    `admission_date`, `previous_admission_id`, `legacy_import_key`, `remarks`, `created_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?, ?, ?)
            ");
            $stmtNew->bind_param(
                "iissiiisssssissi",
                $this->institutionId, $studentId, $newRoll, $formNo,
                $newSessionId, $deptId, $techId,
                $className, $section, $admType, $shift,
                $effectiveDate, $prevAdmId, $legacyImportKey, $remarks, $userId
            );
            if (!$stmtNew->execute()) {
                throw new Exception("Failed to create new admission: " . $stmtNew->error);
            }
            $newAdmissionId = $stmtNew->insert_id;
            $stmtNew->close();

            // 3. Update student profile with latest current enrollment
            $updStu = $this->conn->prepare("
                UPDATE students 
                SET roll_no = ?, session_id = ?, department_id = ?, technology_id = ?, class_name = ?, section = ?, shift = ?
                WHERE id = ? AND institution_id = ?
            ");
            $updStu->bind_param("siiisssii", $newRoll, $newSessionId, $deptId, $techId, $className, $section, $shift, $studentId, $this->institutionId);
            if (!$updStu->execute()) {
                throw new Exception("Failed to sync student table: " . $updStu->error);
            }
            $updStu->close();

            // 4. Status history for new admission
            $histNew = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `new_roll_number`, `new_session_id`, `new_department_id`, `new_technology_id`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 're_admit', 'new', 'active', ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $histNew->bind_param(
                "iiissssiiii",
                $this->institutionId, $studentId, $newAdmissionId,
                $effectiveDate, $reason, $remarks,
                $newRoll, $newSessionId, $deptId, $techId,
                $userId
            );
            $histNew->execute();
            $histNew->close();

            // 5. Roll history for new admission
            $oldRoll = $prevAdm['roll_number'] ?? '';
            $rollHist = $this->conn->prepare("
                INSERT INTO `student_admission_roll_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `old_roll_number`, `new_roll_number`, `change_type`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, 're-admission', ?, ?, ?, ?)
            ");
            $rollHist->bind_param(
                "iiisssssi",
                $this->institutionId, $studentId, $newAdmissionId,
                $oldRoll, $newRoll,
                $effectiveDate, $reason, $remarks,
                $userId
            );
            $rollHist->execute();
            $rollHist->close();

            $this->conn->commit();
            return [
                'success' => true,
                'old_admission_id' => $prevAdmId,
                'new_admission_id' => $newAdmissionId,
                'student_id' => $studentId,
                'new_roll_number' => $newRoll,
                'message' => 'Student successfully re-admitted into new session.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Phase 6/7: Complete Admission (Graduated / Passed Out)
     */
    public function completeAdmission(int $admissionId, array $data, int $userId): array {
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if ($adm['status'] !== 'active') {
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot complete admission in '{$adm['status']}' state. Must be 'active'."];
        }

        $completionDate = !empty($data['completion_date']) ? trim($data['completion_date']) : date('Y-m-d');
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : 'Course Completed / Graduated';
        $studentId = (int)$adm['student_id'];

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("
                UPDATE student_admissions 
                SET status = 'completed', 
                    remarks = CONCAT(COALESCE(remarks, ''), '\n[COMPLETED ', ?, ']: ', ?),
                    updated_by_user_id = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?
            ");
            $stmt->bind_param("ssiii", $completionDate, $remarks, $userId, $admissionId, $this->institutionId);
            $stmt->execute();
            $stmt->close();

            $hist = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'complete', 'active', 'completed', ?, 'Graduated', ?, ?)
            ");
            $hist->bind_param("iiissi", $this->institutionId, $studentId, $admissionId, $completionDate, $remarks, $userId);
            $hist->execute();
            $hist->close();

            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'status' => 'completed',
                'message' => 'Admission marked as completed.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }
}
