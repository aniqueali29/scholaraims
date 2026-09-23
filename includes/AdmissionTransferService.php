<?php
/**
 * AdmissionTransferService - Domain Service for Academic Transfers & Roll Number Reallocations
 * ScholarAIMS Enterprise Admission Lifecycle Architecture
 */

require_once __DIR__ . '/student_security_helpers.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/RollNumberService.php';

class AdmissionTransferService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
    }

    /**
     * Check whether a roll number collides with an active student in the institution or session
     */
    private function isRollCollision(string $roll, int $studentId, int $sessionId, int $admissionId): bool {
        if ($roll === '') return false;

        // 1. Check students table
        $chk1 = $this->conn->prepare("SELECT id FROM students WHERE roll_no = ? AND institution_id = ? AND id != ? LIMIT 1");
        if ($chk1) {
            $chk1->bind_param("sii", $roll, $this->institutionId, $studentId);
            $chk1->execute();
            $hasStu = ($chk1->get_result()->num_rows > 0);
            $chk1->close();
            if ($hasStu) return true;
        }

        // 2. Check active student_admissions table in same session
        $chk2 = $this->conn->prepare("SELECT id FROM student_admissions WHERE roll_number = ? AND institution_id = ? AND academic_session_id = ? AND status = 'active' AND id != ? LIMIT 1");
        if ($chk2) {
            $chk2->bind_param("siii", $roll, $this->institutionId, $sessionId, $admissionId);
            $chk2->execute();
            $hasAdm = ($chk2->get_result()->num_rows > 0);
            $chk2->close();
            if ($hasAdm) return true;
        }

        return false;
    }

    /**
     * Transfer Technology within the same intake
     */
    public function transferTechnology(int $admissionId, array $data, int $userId): array {
        $newTechId = (int)($data['new_technology_id'] ?? 0);
        if ($newTechId <= 0) {
            return ['success' => false, 'error' => 'INVALID_TECHNOLOGY', 'message' => 'Please select a valid target technology.'];
        }

        $effectiveDate = !empty($data['effective_date']) ? trim($data['effective_date']) : date('Y-m-d');
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Technology Transfer';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';
        $newRollNumber = !empty($data['new_roll_number']) ? trim($data['new_roll_number']) : '';

        // Verify target technology exists and get its department
        $techStmt = $this->conn->prepare("
            SELECT t.id, t.name, t.code, t.dept_id, d.name AS dept_name
            FROM technologies t
            JOIN departments d ON t.dept_id = d.id
            WHERE t.id = ? AND d.institution_id = ?
            LIMIT 1
        ");
        $techStmt->bind_param("ii", $newTechId, $this->institutionId);
        $techStmt->execute();
        $targetTech = $techStmt->get_result()->fetch_assoc();
        $techStmt->close();

        if (!$targetTech) {
            return ['success' => false, 'error' => 'TECH_NOT_FOUND', 'message' => 'Target technology does not exist.'];
        }

        $newDeptId = (int)$targetTech['dept_id'];

        // Get current admission
        $admStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ?");
        $admStmt->bind_param("ii", $admissionId, $this->institutionId);
        $admStmt->execute();
        $currentAdm = $admStmt->get_result()->fetch_assoc();
        $admStmt->close();

        if (!$currentAdm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        $studentId = (int)$currentAdm['student_id'];
        $oldTechId = (int)$currentAdm['technology_id'];
        $oldDeptId = (int)$currentAdm['department_id'];
        $oldRollNumber = $currentAdm['roll_number'];

        // If new roll number is not explicitly supplied, generate one using RollNumberService if policy dictates
        if ($newRollNumber === '') {
            $rollService = new RollNumberService($this->conn, $this->institutionId);
            $genResult = $rollService->generateRollNumber([
                'session_id' => $currentAdm['academic_session_id'],
                'technology_id' => $newTechId,
                'shift' => $currentAdm['shift'],
                'admission_type' => $currentAdm['admission_type'],
                'class_name' => $currentAdm['class_name'],
                'section' => $currentAdm['section']
            ]);
            if (!empty($genResult['roll_no'])) {
                $newRollNumber = $genResult['roll_no'];
            } else {
                $newRollNumber = $oldRollNumber; // Keep existing if generation not available
            }
        }

        // Check if new roll conflicts with someone else
        if ($newRollNumber !== $oldRollNumber) {
            if ($this->isRollCollision($newRollNumber, $studentId, (int)$currentAdm['academic_session_id'], $admissionId)) {
                return ['success' => false, 'error' => 'ROLL_COLLISION', 'message' => "Roll number '$newRollNumber' is already assigned."];
            }
        }

        $this->conn->begin_transaction();
        try {
            // 1. Update student_admissions
            $updAdm = $this->conn->prepare("
                UPDATE student_admissions 
                SET technology_id = ?, department_id = ?, roll_number = ?, updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?
            ");
            $updAdm->bind_param("iisiii", $newTechId, $newDeptId, $newRollNumber, $userId, $admissionId, $this->institutionId);
            if (!$updAdm->execute()) {
                throw new Exception("Failed to update admission technology: " . $updAdm->error);
            }
            $updAdm->close();

            // 2. Sync profile in students table
            $updStu = $this->conn->prepare("
                UPDATE students 
                SET technology_id = ?, department_id = ?, roll_no = ?
                WHERE id = ? AND institution_id = ?
            ");
            $updStu->bind_param("iisii", $newTechId, $newDeptId, $newRollNumber, $studentId, $this->institutionId);
            if (!$updStu->execute()) {
                throw new Exception("Failed to sync student technology: " . $updStu->error);
            }
            $updStu->close();

            // 3. Record status history
            $histStmt = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `old_roll_number`, `new_roll_number`,
                    `old_department_id`, `new_department_id`,
                    `old_technology_id`, `new_technology_id`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'transfer_technology', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $curStatus = $currentAdm['status'];
            $histStmt->bind_param(
                "iiisssssssiiiii",
                $this->institutionId, $studentId, $admissionId,
                $curStatus, $curStatus,
                $effectiveDate, $reason, $remarks,
                $oldRollNumber, $newRollNumber,
                $oldDeptId, $newDeptId,
                $oldTechId, $newTechId,
                $userId
            );
            if (!$histStmt->execute()) {
                throw new Exception("Failed to record status history: " . $histStmt->error);
            }
            $histStmt->close();

            // 4. Record roll history if roll changed
            if ($newRollNumber !== $oldRollNumber) {
                $rollHistStmt = $this->conn->prepare("
                    INSERT INTO `student_admission_roll_history` (
                        `institution_id`, `student_id`, `admission_id`,
                        `old_roll_number`, `new_roll_number`, `change_type`,
                        `effective_date`, `reason`, `remarks`,
                        `changed_by_user_id`
                    ) VALUES (?, ?, ?, ?, ?, 'technology transfer', ?, ?, ?, ?)
                ");
                $rollHistStmt->bind_param(
                    "iiisssssi",
                    $this->institutionId, $studentId, $admissionId,
                    $oldRollNumber, $newRollNumber,
                    $effectiveDate, $reason, $remarks,
                    $userId
                );
                if (!$rollHistStmt->execute()) {
                    throw new Exception("Failed to record roll history: " . $rollHistStmt->error);
                }
                $rollHistStmt->close();
            }

            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'new_technology_id' => $newTechId,
                'new_roll_number' => $newRollNumber,
                'message' => 'Technology transfer completed successfully.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Transfer Shift (Morning <-> Evening)
     */
    public function transferShift(int $admissionId, array $data, int $userId): array {
        $newShift = trim($data['new_shift'] ?? '');
        if (!in_array(strtolower($newShift), ['morning', 'evening', 'weekend'])) {
            return ['success' => false, 'error' => 'INVALID_SHIFT', 'message' => 'Invalid shift specified.'];
        }

        $effectiveDate = !empty($data['effective_date']) ? trim($data['effective_date']) : date('Y-m-d');
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Shift Transfer';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';
        $newRollNumber = !empty($data['new_roll_number']) ? trim($data['new_roll_number']) : '';

        // Get current admission
        $admStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ?");
        $admStmt->bind_param("ii", $admissionId, $this->institutionId);
        $admStmt->execute();
        $currentAdm = $admStmt->get_result()->fetch_assoc();
        $admStmt->close();

        if (!$currentAdm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        $studentId = (int)$currentAdm['student_id'];
        $oldShift = $currentAdm['shift'];
        $oldRollNumber = $currentAdm['roll_number'];

        if ($newRollNumber === '') {
            $newRollNumber = $oldRollNumber;
        }

        if ($newRollNumber !== $oldRollNumber) {
            if ($this->isRollCollision($newRollNumber, $studentId, (int)$currentAdm['academic_session_id'], $admissionId)) {
                return ['success' => false, 'error' => 'ROLL_COLLISION', 'message' => "Roll number '$newRollNumber' is already assigned."];
            }
        }

        $this->conn->begin_transaction();
        try {
            $updAdm = $this->conn->prepare("
                UPDATE student_admissions 
                SET shift = ?, roll_number = ?, updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?
            ");
            $updAdm->bind_param("ssiii", $newShift, $newRollNumber, $userId, $admissionId, $this->institutionId);
            if (!$updAdm->execute()) {
                throw new Exception("Failed to update admission shift: " . $updAdm->error);
            }
            $updAdm->close();

            $updStu = $this->conn->prepare("
                UPDATE students 
                SET shift = ?, roll_no = ?
                WHERE id = ? AND institution_id = ?
            ");
            $updStu->bind_param("ssii", $newShift, $newRollNumber, $studentId, $this->institutionId);
            if (!$updStu->execute()) {
                throw new Exception("Failed to sync student shift: " . $updStu->error);
            }
            $updStu->close();

            $histStmt = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `old_roll_number`, `new_roll_number`,
                    `old_shift`, `new_shift`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'transfer_shift', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $curStatus = $currentAdm['status'];
            $histStmt->bind_param(
                "iiisssssssssi",
                $this->institutionId, $studentId, $admissionId,
                $curStatus, $curStatus,
                $effectiveDate, $reason, $remarks,
                $oldRollNumber, $newRollNumber,
                $oldShift, $newShift,
                $userId
            );
            if (!$histStmt->execute()) {
                throw new Exception("Failed to record shift history: " . $histStmt->error);
            }
            $histStmt->close();

            if ($newRollNumber !== $oldRollNumber) {
                $rollHistStmt = $this->conn->prepare("
                    INSERT INTO `student_admission_roll_history` (
                        `institution_id`, `student_id`, `admission_id`,
                        `old_roll_number`, `new_roll_number`, `change_type`,
                        `effective_date`, `reason`, `remarks`,
                        `changed_by_user_id`
                    ) VALUES (?, ?, ?, ?, ?, 'shift transfer', ?, ?, ?, ?)
                ");
                $rollHistStmt->bind_param(
                    "iiisssssi",
                    $this->institutionId, $studentId, $admissionId,
                    $oldRollNumber, $newRollNumber,
                    $effectiveDate, $reason, $remarks,
                    $userId
                );
                if (!$rollHistStmt->execute()) {
                    throw new Exception("Failed to record roll history: " . $rollHistStmt->error);
                }
                $rollHistStmt->close();
            }

            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'new_shift' => $newShift,
                'new_roll_number' => $newRollNumber,
                'message' => 'Shift transfer completed successfully.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Direct 2nd Year -> Regular Conversion
     * Creates new regular admission record while archiving direct entry admission
     */
    public function directToRegular(int $admissionId, array $data, int $userId): array {
        $effectiveDate = !empty($data['effective_date']) ? trim($data['effective_date']) : date('Y-m-d');
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Conversion from Direct 2nd Year to Regular';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';
        $newRollNumber = !empty($data['new_roll_number']) ? trim($data['new_roll_number']) : '';
        $newClassName = !empty($data['class_name']) ? trim($data['class_name']) : 'First Year';

        $admStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ?");
        $admStmt->bind_param("ii", $admissionId, $this->institutionId);
        $admStmt->execute();
        $oldAdm = $admStmt->get_result()->fetch_assoc();
        $admStmt->close();

        if (!$oldAdm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        $studentId = (int)$oldAdm['student_id'];
        $oldRollNumber = $oldAdm['roll_number'];

        if ($newRollNumber === '') {
            $rollService = new RollNumberService($this->conn, $this->institutionId);
            $genResult = $rollService->generateRollNumber([
                'session_id' => $oldAdm['academic_session_id'],
                'technology_id' => $oldAdm['technology_id'],
                'shift' => $oldAdm['shift'],
                'admission_type' => 'regular',
                'class_name' => $newClassName,
                'section' => $oldAdm['section']
            ]);
            $newRollNumber = !empty($genResult['roll_no']) ? $genResult['roll_no'] : $oldRollNumber . '-REG';
        }

        if ($newRollNumber !== $oldRollNumber) {
            if ($this->isRollCollision($newRollNumber, $studentId, (int)$oldAdm['academic_session_id'], $admissionId)) {
                return ['success' => false, 'error' => 'ROLL_COLLISION', 'message' => "Roll number '$newRollNumber' is already assigned."];
            }
        }

        $this->conn->begin_transaction();
        try {
            // 1. Mark old admission as 'transferred'
            $closeOld = $this->conn->prepare("
                UPDATE student_admissions 
                SET status = 'transferred', remarks = CONCAT(COALESCE(remarks, ''), '\nConverted to Regular on ', ?), updated_by_user_id = ?
                WHERE id = ? AND institution_id = ?
            ");
            $closeOld->bind_param("siii", $effectiveDate, $userId, $admissionId, $this->institutionId);
            if (!$closeOld->execute()) {
                throw new Exception("Failed to close old admission: " . $closeOld->error);
            }
            $closeOld->close();

            // 2. Insert new student_admissions row
            $legacyImportKey = "sa_inst_{$this->institutionId}_std_{$studentId}_regconv_" . time() . '_' . bin2hex(random_bytes(4));
            $newAdmStmt = $this->conn->prepare("
                INSERT INTO `student_admissions` (
                    `institution_id`, `student_id`, `roll_number`, `admission_form_no`,
                    `academic_session_id`, `department_id`, `technology_id`,
                    `class_name`, `section`, `admission_type`, `shift`, `status`,
                    `admission_date`, `previous_admission_id`, `legacy_import_key`, `remarks`, `created_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'regular', ?, 'active', ?, ?, ?, ?, ?)
            ");

            $prevAdmId = $admissionId;
            $newShift = $oldAdm['shift'];
            $newRemarks = 'Direct 2nd Year converted to Regular: ' . $reason;
            $formNo = $oldAdm['admission_form_no'];
            $sessionId = $oldAdm['academic_session_id'];
            $deptId = $oldAdm['department_id'];
            $techId = $oldAdm['technology_id'];
            $section = $oldAdm['section'];

            $newAdmStmt->bind_param(
                "iissiiissssissi",
                $this->institutionId, $studentId, $newRollNumber, $formNo,
                $sessionId, $deptId, $techId,
                $newClassName, $section, $newShift,
                $effectiveDate, $prevAdmId, $legacyImportKey, $newRemarks, $userId
            );
            if (!$newAdmStmt->execute()) {
                throw new Exception("Failed to create new regular admission: " . $newAdmStmt->error);
            }
            $newAdmissionId = $newAdmStmt->insert_id;
            $newAdmStmt->close();

            // 3. Update student profile
            $updStu = $this->conn->prepare("
                UPDATE students 
                SET roll_no = ?, admission_type = 'regular', class_name = ?
                WHERE id = ? AND institution_id = ?
            ");
            $updStu->bind_param("ssii", $newRollNumber, $newClassName, $studentId, $this->institutionId);
            if (!$updStu->execute()) {
                throw new Exception("Failed to update student profile: " . $updStu->error);
            }
            $updStu->close();

            // 4. Status history for old admission
            $histOld = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `old_admission_type`, `new_admission_type`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'direct_to_regular', 'active', 'transferred', ?, ?, ?, 'direct_2nd_year', 'regular', ?)
            ");
            $histOld->bind_param(
                "iiisssi",
                $this->institutionId, $studentId, $admissionId,
                $effectiveDate, $reason, $remarks,
                $userId
            );
            $histOld->execute();
            $histOld->close();

            // 5. Status history for new admission
            $histNew = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `new_roll_number`, `new_admission_type`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'direct_to_regular', 'transferred', 'active', ?, ?, ?, ?, 'regular', ?)
            ");
            $histNew->bind_param(
                "iiissssi",
                $this->institutionId, $studentId, $newAdmissionId,
                $effectiveDate, $reason, $remarks,
                $newRollNumber, $userId
            );
            $histNew->execute();
            $histNew->close();

            // 6. Roll history
            $rollHist = $this->conn->prepare("
                INSERT INTO `student_admission_roll_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `old_roll_number`, `new_roll_number`, `change_type`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, 'program transfer', ?, ?, ?, ?)
            ");
            $rollHist->bind_param(
                "iiisssssi",
                $this->institutionId, $studentId, $newAdmissionId,
                $oldRollNumber, $newRollNumber,
                $effectiveDate, $reason, $remarks,
                $userId
            );
            $rollHist->execute();
            $rollHist->close();

            $this->conn->commit();
            return [
                'success' => true,
                'old_admission_id' => $admissionId,
                'new_admission_id' => $newAdmissionId,
                'student_id' => $studentId,
                'new_roll_number' => $newRollNumber,
                'message' => 'Direct to Regular conversion completed successfully.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Change / Correct Roll Number for an admission
     */
    public function changeRollNumber(int $admissionId, string $newRoll, string $reason, string $changeType = 'roll correction', int $userId = 0): array {
        $newRoll = trim($newRoll);
        if ($newRoll === '') {
            return ['success' => false, 'error' => 'INVALID_ROLL', 'message' => 'Roll number cannot be empty.'];
        }

        $admStmt = $this->conn->prepare("SELECT * FROM student_admissions WHERE id = ? AND institution_id = ?");
        $admStmt->bind_param("ii", $admissionId, $this->institutionId);
        $admStmt->execute();
        $adm = $admStmt->get_result()->fetch_assoc();
        $admStmt->close();

        if (!$adm) {
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        $studentId = (int)$adm['student_id'];
        $oldRoll = $adm['roll_number'];

        if ($oldRoll === $newRoll) {
            return ['success' => true, 'message' => 'Roll number unchanged.'];
        }

        // Check roll collisions
        if ($this->isRollCollision($newRoll, $studentId, (int)$adm['academic_session_id'], $admissionId)) {
            return ['success' => false, 'error' => 'ROLL_COLLISION', 'message' => "Roll number '$newRoll' is already assigned."];
        }

        $this->conn->begin_transaction();
        try {
            // Update admission
            $updAdm = $this->conn->prepare("UPDATE student_admissions SET roll_number = ?, updated_by_user_id = ? WHERE id = ? AND institution_id = ?");
            $updAdm->bind_param("siii", $newRoll, $userId, $admissionId, $this->institutionId);
            $updAdm->execute();
            $updAdm->close();

            // Update student
            $updStu = $this->conn->prepare("UPDATE students SET roll_no = ? WHERE id = ? AND institution_id = ?");
            $updStu->bind_param("sii", $newRoll, $studentId, $this->institutionId);
            $updStu->execute();
            $updStu->close();

            $today = date('Y-m-d');

            // Record roll history
            $rollHist = $this->conn->prepare("
                INSERT INTO `student_admission_roll_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `old_roll_number`, `new_roll_number`, `change_type`,
                    `effective_date`, `reason`, `changed_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $rollHist->bind_param(
                "iiisssssi",
                $this->institutionId, $studentId, $admissionId,
                $oldRoll, $newRoll, $changeType,
                $today, $reason, $userId
            );
            $rollHist->execute();
            $rollHist->close();

            // Record status history
            $statHist = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`,
                    `old_roll_number`, `new_roll_number`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'roll_change', ?, ?, ?, ?, ?, ?, ?)
            ");
            $curStatus = $adm['status'];
            $statHist->bind_param(
                "iiissssssi",
                $this->institutionId, $studentId, $admissionId,
                $curStatus, $curStatus,
                $today, $reason,
                $oldRoll, $newRoll,
                $userId
            );
            $statHist->execute();
            $statHist->close();

            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => $studentId,
                'old_roll' => $oldRoll,
                'new_roll' => $newRoll,
                'message' => 'Roll number updated and archived in roll history.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }
}
