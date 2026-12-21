<?php
require_once __DIR__ . '/AcademicShiftService.php';
/**
 * AdmissionLifecycleService - Domain Service for Managing Admission State Transitions & Auditing
 * ScholarAIMS Enterprise Admission Lifecycle Architecture
 */

require_once __DIR__ . '/student_security_helpers.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/AdmissionRefundService.php';
require_once __DIR__ . '/RollNumberService.php';
require_once __DIR__ . '/AcademicClassService.php';
require_once __DIR__ . '/ProgramCapacityService.php';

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

    private function recordLifecycleAudit(
        int $userId,
        string $actionCode,
        int $admissionId,
        int $studentId,
        string $before,
        string $after,
        string $reason,
        string $effectiveDate,
        int $historyId,
        string $severity = 'notice'
    ): void {
        $recorded = (new AuditEventService($this->conn))->record([
            'institution_id' => $this->institutionId,
            'actor_user_id' => $userId,
            'action_code' => $actionCode,
            'module' => 'admission',
            'target_type' => 'admission',
            'target_id' => (string)$admissionId,
            'target_label' => 'Student ID ' . $studentId,
            'severity' => $severity,
            'summary' => str_replace('_', ' ', $actionCode),
            'details' => $reason,
            'changes' => ['status' => ['before' => $before, 'after' => $after]],
            'metadata' => ['effective_date' => $effectiveDate, 'history_id' => $historyId],
            'idempotency_key' => 'admission-history:' . $historyId,
        ]);
        if (!$recorded) throw new RuntimeException('Admission lifecycle audit event could not be recorded.');
    }

    private function assertCapacityForActivation(int $technologyId, int $sessionId, int $studentId, string $targetClass): void {
        if ($technologyId <= 0 || $sessionId <= 0) {
            return;
        }

        $capacityService = new ProgramCapacityService($this->conn, $this->institutionId, $sessionId);
        $capacityService->assertAndLockSeat(
            $technologyId,
            $sessionId,
            null,
            false,
            null,
            '',
            $studentId,
            $targetClass
        );
    }

    private function syncStudentCompatibilityStatus(int $studentId): void {
        $statusStmt = $this->conn->prepare("
            SELECT status
            FROM student_admissions
            WHERE student_id = ? AND institution_id = ?
            ORDER BY id DESC
            LIMIT 1
        ");
        $statusStmt->bind_param('ii', $studentId, $this->institutionId);
        $statusStmt->execute();
        $latestStatus = (string)($statusStmt->get_result()->fetch_assoc()['status'] ?? '');
        $statusStmt->close();

        if ($latestStatus === '') {
            return;
        }

        $studentStatus = match ($latestStatus) {
            'active' => 'active',
            'frozen' => 'suspended',
            'pending_payment' => 'pending_payment',
            'pending_confirmation' => 'pending_confirmation',
            'completed' => 'graduated',
            default => 'inactive',
        };

        $studentStmt = $this->conn->prepare('UPDATE students SET status = ? WHERE id = ? AND institution_id = ?');
        $studentStmt->bind_param('sii', $studentStatus, $studentId, $this->institutionId);
        if (!$studentStmt->execute()) {
            throw new RuntimeException('Failed to synchronize the student lifecycle status.');
        }
        $studentStmt->close();
    }

    private function assertActiveSessionForUpdate(int $sessionId): void {
        $sessionStmt = $this->conn->prepare("
            SELECT id
            FROM academic_sessions
            WHERE id = ? AND institution_id = ? AND is_active = 1
            FOR UPDATE
        ");
        $sessionStmt->bind_param('ii', $sessionId, $this->institutionId);
        $sessionStmt->execute();
        $active = (bool)$sessionStmt->get_result()->fetch_assoc();
        $sessionStmt->close();

        if (!$active) {
            throw new DomainException('The target academic session is inactive or unavailable.');
        }
    }

    private function resolveLifecycleDate(
        mixed $rawValue,
        string $label,
        ?array $admission = null,
        bool $allowFuture = false,
        ?string $minimumDate = null
    ): array {
        $value = trim((string)$rawValue);
        if ($value === '') {
            $value = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->instTz);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
            return ['valid' => false, 'error' => 'INVALID_DATE', 'message' => "{$label} must be a valid date in YYYY-MM-DD format."];
        }

        $minimums = [];
        if ($minimumDate !== null && $minimumDate !== '') {
            $minimums[] = $minimumDate;
        }
        if ($admission) {
            if (!empty($admission['admission_date'])) {
                $minimums[] = (string)$admission['admission_date'];
            }
            $admissionId = (int)($admission['id'] ?? 0);
            if ($admissionId > 0) {
                $historyStmt = $this->conn->prepare("SELECT MAX(effective_date) AS latest_date FROM student_admission_status_history WHERE institution_id = ? AND admission_id = ?");
                if ($historyStmt) {
                    $historyStmt->bind_param('ii', $this->institutionId, $admissionId);
                    $historyStmt->execute();
                    $latest = (string)($historyStmt->get_result()->fetch_assoc()['latest_date'] ?? '');
                    $historyStmt->close();
                    if ($latest !== '') {
                        $minimums[] = $latest;
                    }
                }
            }
        }

        $minimums = array_values(array_filter($minimums, static fn(string $candidate): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidate) === 1));
        if ($minimums !== []) {
            rsort($minimums, SORT_STRING);
            if ($value < $minimums[0]) {
                return ['valid' => false, 'error' => 'INVALID_DATE_CHRONOLOGY', 'message' => "{$label} cannot be earlier than {$minimums[0]}."];
            }
        }

        $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
        if (!$allowFuture && $value > $today) {
            return ['valid' => false, 'error' => 'FUTURE_DATE_NOT_ALLOWED', 'message' => "{$label} cannot be in the future."];
        }

        return ['valid' => true, 'date' => $value];
    }

    public function getConcessionUsageCounts(): array {
        $counts = ['Half' => 0, 'Quarter' => 0, 'Full' => 0, 'Re-Adm' => 0, 'Custom/Legacy' => 0, 'Exempted' => 0];
        $stmt = $this->conn->prepare("SELECT concession_type, COUNT(*) AS total FROM student_admissions WHERE institution_id = ? AND concession_type IN ('Half', 'Quarter', 'Full', 'Re-Adm', 'Custom/Legacy', 'Exempted') GROUP BY concession_type");
        if (!$stmt) return $counts;
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $counts[$row['concession_type']] = (int)$row['total'];
        }
        $stmt->close();
        return $counts;
    }

    public function previewTechnologyTransferRoll(int $admissionId, int $technologyId): array {
        if ($admissionId <= 0 || $technologyId <= 0) {
            return ['success' => false, 'error' => 'INVALID_REQUEST', 'message' => 'Please select a valid target technology.'];
        }
        $stmt = $this->conn->prepare("SELECT roll_number, academic_session_id, technology_id, shift, admission_type, class_name, section FROM student_admissions WHERE id = ? AND institution_id = ? LIMIT 1");
        $stmt->bind_param('ii', $admissionId, $this->institutionId);
        $stmt->execute();
        $admission = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$admission) return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        if ((int)$admission['technology_id'] === $technologyId) return ['success' => false, 'error' => 'SAME_TECHNOLOGY', 'message' => 'Please select a different technology than current technology.'];

        $tech = $this->conn->prepare('SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ? LIMIT 1');
        $tech->bind_param('ii', $technologyId, $this->institutionId);
        $tech->execute();
        $exists = (bool)$tech->get_result()->fetch_assoc();
        $tech->close();
        if (!$exists) return ['success' => false, 'error' => 'TECH_NOT_FOUND', 'message' => 'Target technology does not exist.'];

        $result = (new RollNumberService($this->conn, $this->institutionId))->generateRollNumber([
            'session_id' => $admission['academic_session_id'],
            'technology_id' => $technologyId,
            'shift' => $admission['shift'],
            'admission_type' => $admission['admission_type'],
            'class_name' => $admission['class_name'],
            'section' => $admission['section'],
        ], null, false);
        if (empty($result['success']) || empty($result['roll_no'])) {
            return ['success' => false, 'error' => 'ROLL_GENERATION_FAILED', 'message' => $result['message'] ?? 'Unable to generate roll number for the selected technology.'];
        }
        return ['success' => true] + $result;
    }

    public function previewShiftTransferRoll(int $admissionId, string $shift): array {
        $targetShift = strtolower(trim((string)preg_replace('/^shift\s+/i', '', $shift)));
        if ($admissionId <= 0 || !in_array($targetShift, array_map('strtolower', AcademicShiftService::names($this->conn, $this->institutionId)), true)) {
            return ['success' => false, 'error' => 'INVALID_REQUEST', 'message' => 'Please select a valid target shift.'];
        }

        $stmt = $this->conn->prepare("SELECT academic_session_id, technology_id, shift, admission_type, class_name, section FROM student_admissions WHERE id = ? AND institution_id = ? LIMIT 1");
        $stmt->bind_param('ii', $admissionId, $this->institutionId);
        $stmt->execute();
        $admission = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$admission) return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];

        $currentShift = strtolower(trim((string)preg_replace('/^shift\s+/i', '', (string)$admission['shift'])));
        if ($currentShift === $targetShift) {
            return ['success' => false, 'error' => 'SAME_SHIFT', 'message' => 'Please select a different shift than the current shift.'];
        }

        $result = (new RollNumberService($this->conn, $this->institutionId))->generateRollNumber([
            'session_id' => $admission['academic_session_id'],
            'technology_id' => $admission['technology_id'],
            'shift' => ucfirst($targetShift),
            'admission_type' => $admission['admission_type'],
            'class_name' => $admission['class_name'],
            'section' => $admission['section'],
        ], null, false);
        if (empty($result['success']) || empty($result['roll_no'])) {
            return ['success' => false, 'error' => 'ROLL_GENERATION_FAILED', 'message' => $result['message'] ?? 'Unable to generate roll number for the selected shift.'];
        }
        return ['success' => true] + $result;
    }

    public function previewHistoricalReadmissionRoll(array $data): array {
        $sessionId = (int)($data['academic_session_id'] ?? 0);
        $departmentId = (int)($data['department_id'] ?? 0);
        $technologyId = (int)($data['technology_id'] ?? 0);
        $className = trim((string)($data['class_name'] ?? ''));
        $section = trim((string)($data['section'] ?? ''));
        $shift = trim((string)($data['shift'] ?? ''));
        if ($sessionId <= 0 || $departmentId <= 0 || !in_array($shift, AcademicShiftService::names($this->conn, $this->institutionId), true)) {
            return ['success' => false, 'error' => 'INVALID_REQUEST', 'message' => 'Select an active session, department, and shift.'];
        }

        $session = $this->conn->prepare('SELECT 1 FROM academic_sessions WHERE id=? AND institution_id=? AND is_active=1 LIMIT 1');
        $session->bind_param('ii', $sessionId, $this->institutionId);
        $session->execute();
        $sessionValid = (bool)$session->get_result()->fetch_row();
        $session->close();
        if (!$sessionValid) return ['success' => false, 'error' => 'SESSION_NOT_FOUND', 'message' => 'Select an active session.'];

        $department = $this->conn->prepare('SELECT 1 FROM departments WHERE archived_at IS NULL AND id=? AND institution_id=? LIMIT 1');
        $department->bind_param('ii', $departmentId, $this->institutionId);
        $department->execute();
        $departmentValid = (bool)$department->get_result()->fetch_row();
        $department->close();
        if (!$departmentValid) return ['success' => false, 'error' => 'DEPARTMENT_NOT_FOUND', 'message' => 'Select a valid department.'];

        if ($technologyId > 0) {
            $technology = $this->conn->prepare('SELECT 1 FROM technologies t JOIN departments d ON d.id=t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id=? AND t.dept_id=? AND d.institution_id=? LIMIT 1');
            $technology->bind_param('iii', $technologyId, $departmentId, $this->institutionId);
            $technology->execute();
            $technologyValid = (bool)$technology->get_result()->fetch_row();
            $technology->close();
            if (!$technologyValid) return ['success' => false, 'error' => 'TECH_NOT_FOUND', 'message' => 'Select a program from the chosen department.'];
        }

        $classService = new AcademicClassService($this->conn, $this->institutionId);
        $class = $classService->resolveForWrite($className);
        if (empty($class['valid'])) return ['success' => false, 'error' => 'INVALID_CLASS', 'message' => $class['message'] ?? 'Select a valid class.'];
        $resolvedSection = $classService->resolveSectionForWrite((string)$class['class_name'], $section);
        if (empty($resolvedSection['valid'])) return ['success' => false, 'error' => 'INVALID_SECTION', 'message' => $resolvedSection['message'] ?? 'Select a valid section.'];

        $result = (new RollNumberService($this->conn, $this->institutionId))->generateRollNumber([
            'session_id' => $sessionId,
            'technology_id' => $technologyId ?: null,
            'shift' => $shift,
            'admission_type' => 'readmission',
            'class_name' => (string)$class['class_name'],
            'section' => (string)$resolvedSection['section'],
        ], null, false);
        if (empty($result['success']) || empty($result['roll_no'])) {
            return ['success' => false, 'error' => 'ROLL_GENERATION_FAILED', 'message' => $result['message'] ?? 'Unable to preview the readmission roll number.'];
        }
        return ['success' => true] + $result;
    }

    /**
     * Helper to fetch admission record for transition validation
     */
    private function getAdmissionForUpdate(int $admissionId): ?array {
        $stmt = $this->conn->prepare("
            SELECT sa.*
            FROM student_admissions sa
            WHERE sa.id = ? AND sa.institution_id = ?
              AND NOT EXISTS (
                  SELECT 1
                  FROM student_admissions newer
                  WHERE newer.institution_id = sa.institution_id
                    AND newer.student_id = sa.student_id
                    AND newer.id > sa.id
              )
            FOR UPDATE
        ");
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
        $this->conn->begin_transaction();
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if ($adm['status'] !== 'active') {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot freeze admission in '{$adm['status']}' state. Must be 'active'."];
        }

        $effectiveDateCheck = $this->resolveLifecycleDate($data['effective_date'] ?? null, 'Freeze date', $adm);
        if (!$effectiveDateCheck['valid']) {
            $this->conn->rollback();
            return ['success' => false] + $effectiveDateCheck;
        }
        $effectiveDate = $effectiveDateCheck['date'];
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Student Requested Freeze';
        $expectedResumeDate = null;
        if (!empty($data['expected_resume_date'])) {
            $resumeDateCheck = $this->resolveLifecycleDate($data['expected_resume_date'], 'Expected resume date', null, true, $effectiveDate);
            if (!$resumeDateCheck['valid']) {
                $this->conn->rollback();
                return ['success' => false] + $resumeDateCheck;
            }
            $expectedResumeDate = $resumeDateCheck['date'];
        }
        $feeTreatment = !empty($data['fee_treatment']) ? trim($data['fee_treatment']) : 'pause_future_billing';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';

        $studentId = (int)$adm['student_id'];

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

            $this->syncStudentCompatibilityStatus($studentId);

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
            $historyId = (int)$hist->insert_id;
            $hist->close();

            $this->recordLifecycleAudit($userId, 'ADMISSION_FROZEN', $admissionId, $studentId, 'active', 'frozen', $reason, $effectiveDate, $historyId);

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
        $this->conn->begin_transaction();
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if ($adm['status'] !== 'frozen') {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot resume admission in '{$adm['status']}' state. Must be 'frozen'."];
        }

        $resumeDateCheck = $this->resolveLifecycleDate($data['resume_date'] ?? null, 'Resume date', $adm);
        if (!$resumeDateCheck['valid']) {
            $this->conn->rollback();
            return ['success' => false] + $resumeDateCheck;
        }
        $resumeDate = $resumeDateCheck['date'];
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Resumed Studies';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';
        $className = !empty($data['class_name']) ? trim($data['class_name']) : $adm['class_name'];
        $classService = new AcademicClassService($this->conn, $this->institutionId);
        $classResolution = $classService->resolveForWrite($className);
        if (!$classResolution['valid']) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'INVALID_CLASS', 'message' => $classResolution['message']];
        }
        $className = $classResolution['class_name'];
        $section = !empty($data['section']) ? trim($data['section']) : $adm['section'];
        $sectionResolution = $classService->resolveSectionForWrite($className, $section);
        if (!$sectionResolution['valid']) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'INVALID_SECTION', 'message' => $sectionResolution['message'], 'available_sections' => $sectionResolution['available_sections']];
        }
        $section = $sectionResolution['section'];

        $studentId = (int)$adm['student_id'];

        try {
            $this->assertActiveSessionForUpdate((int)$adm['academic_session_id']);
            $this->assertCapacityForActivation(
                (int)($adm['technology_id'] ?? 0),
                (int)($adm['academic_session_id'] ?? 0),
                $studentId,
                $className
            );

            $stmt = $this->conn->prepare("
                UPDATE student_admissions 
                SET status = 'active', 
                    resume_date = ?, 
                    class_name = ?,
                    academic_class_id = ?,
                    section = ?,
                    remarks = CONCAT(COALESCE(remarks, ''), '\n[RESUMED ', ?, ']: ', ?),
                    updated_by_user_id = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ?
            ");
            $academicClassId = $classResolution['academic_class_id'];
            $stmt->bind_param("ssisssiii", $resumeDate, $className, $academicClassId, $section, $resumeDate, $reason, $userId, $admissionId, $this->institutionId);
            if (!$stmt->execute()) {
                throw new Exception("Failed to resume admission: " . $stmt->error);
            }
            $stmt->close();

            $studentStmt = $this->conn->prepare("UPDATE students SET class_name = ?, section = ? WHERE id = ? AND institution_id = ?");
            $studentStmt->bind_param('ssii', $className, $section, $studentId, $this->institutionId);
            if (!$studentStmt->execute()) {
                throw new Exception('Failed to synchronize the resumed student class.');
            }
            $studentStmt->close();

            $this->syncStudentCompatibilityStatus($studentId);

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
            $historyId = (int)$hist->insert_id;
            $hist->close();

            $this->recordLifecycleAudit($userId, 'ADMISSION_RESUMED', $admissionId, $studentId, 'frozen', 'active', $reason, $resumeDate, $historyId);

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
        $this->conn->begin_transaction();
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if (!in_array($adm['status'], ['active', 'frozen'])) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot cancel admission in '{$adm['status']}' state."];
        }

        $cancelDateCheck = $this->resolveLifecycleDate($data['cancellation_date'] ?? null, 'Cancellation date', $adm);
        if (!$cancelDateCheck['valid']) {
            $this->conn->rollback();
            return ['success' => false] + $cancelDateCheck;
        }
        $cancelDate = $cancelDateCheck['date'];
        $reason = !empty($data['cancellation_reason']) ? trim($data['cancellation_reason']) : '';
        if ($reason === '') {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'REASON_REQUIRED', 'message' => 'Cancellation reason is mandatory.'];
        }

        $studentId = (int)$adm['student_id'];
        $oldStatus = $adm['status'];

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

            $this->syncStudentCompatibilityStatus($studentId);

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
            $historyId = (int)$hist->insert_id;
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

            $this->recordLifecycleAudit($userId, 'ADMISSION_CANCELLED', $admissionId, $studentId, $oldStatus, 'cancelled', $reason, $cancelDate, $historyId, 'warning');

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

        $this->conn->begin_transaction();
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if ($adm['status'] !== 'cancelled') {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Admission is not cancelled (current state: '{$adm['status']}')."];
        }

        $justification = trim($data['justification'] ?? '');
        if (strlen($justification) < 10) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'JUSTIFICATION_REQUIRED', 'message' => 'A mandatory detailed justification (min 10 characters) is required for reinstatement.'];
        }

        $effectiveDateCheck = $this->resolveLifecycleDate($data['effective_date'] ?? null, 'Reinstatement date', $adm);
        if (!$effectiveDateCheck['valid']) {
            $this->conn->rollback();
            return ['success' => false] + $effectiveDateCheck;
        }
        $effectiveDate = $effectiveDateCheck['date'];
        $studentId = (int)$adm['student_id'];

        try {
            $this->assertActiveSessionForUpdate((int)$adm['academic_session_id']);
            $this->assertCapacityForActivation(
                (int)($adm['technology_id'] ?? 0),
                (int)($adm['academic_session_id'] ?? 0),
                $studentId,
                (string)$adm['class_name']
            );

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

            $this->syncStudentCompatibilityStatus($studentId);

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
            $historyId = (int)$hist->insert_id;
            $hist->close();

            $this->recordLifecycleAudit($userId, 'ADMISSION_REINSTATED', $admissionId, $studentId, 'cancelled', 'active', $justification, $effectiveDate, $historyId, 'warning');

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
        $this->conn->begin_transaction();
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if (!in_array($adm['status'], ['active', 'frozen'])) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot drop out admission in '{$adm['status']}' state."];
        }

        $effectiveDateCheck = $this->resolveLifecycleDate($data['effective_date'] ?? null, 'Dropout date', $adm);
        if (!$effectiveDateCheck['valid']) {
            $this->conn->rollback();
            return ['success' => false] + $effectiveDateCheck;
        }
        $effectiveDate = $effectiveDateCheck['date'];
        $reason = trim($data['reason'] ?? '');
        if ($reason === '') {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'REASON_REQUIRED', 'message' => 'Dropout reason is required.'];
        }
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';

        $studentId = (int)$adm['student_id'];
        $oldStatus = $adm['status'];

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

            $this->syncStudentCompatibilityStatus($studentId);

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
            $historyId = (int)$hist->insert_id;
            $hist->close();

            $this->recordLifecycleAudit($userId, 'ADMISSION_DROPPED_OUT', $admissionId, $studentId, $oldStatus, 'dropped_out', $reason, $effectiveDate, $historyId, 'warning');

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
        $this->conn->begin_transaction();
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if ($adm['status'] !== 'dropped_out') {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot rejoin admission in '{$adm['status']}' state. Must be 'dropped_out'."];
        }

        $effectiveDateCheck = $this->resolveLifecycleDate($data['effective_date'] ?? null, 'Rejoin date', $adm);
        if (!$effectiveDateCheck['valid']) {
            $this->conn->rollback();
            return ['success' => false] + $effectiveDateCheck;
        }
        $effectiveDate = $effectiveDateCheck['date'];
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Student Rejoined Study';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : '';

        $studentId = (int)$adm['student_id'];

        try {
            $this->assertActiveSessionForUpdate((int)$adm['academic_session_id']);
            $this->assertCapacityForActivation(
                (int)($adm['technology_id'] ?? 0),
                (int)($adm['academic_session_id'] ?? 0),
                $studentId,
                (string)$adm['class_name']
            );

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

            $this->syncStudentCompatibilityStatus($studentId);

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
            $historyId = (int)$hist->insert_id;
            $hist->close();

            $this->recordLifecycleAudit($userId, 'ADMISSION_REJOINED', $admissionId, $studentId, 'dropped_out', 'active', $reason, $effectiveDate, $historyId);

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
        $sessCheck = $this->conn->prepare("SELECT id, is_active FROM academic_sessions WHERE id = ? AND institution_id = ?");
        $sessCheck->bind_param("ii", $newSessionId, $this->institutionId);
        $sessCheck->execute();
        $targetSession = $sessCheck->get_result()->fetch_assoc();
        if (!$targetSession) {
            $sessCheck->close();
            return ['success' => false, 'error' => 'SESSION_NOT_FOUND', 'message' => 'Target academic session not found.'];
        }
        $sessCheck->close();
        if ((int)$targetSession['is_active'] !== 1) {
            return ['success' => false, 'error' => 'SESSION_INACTIVE', 'message' => 'Target academic session is inactive.'];
        }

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
        $effectiveDateCheck = $this->resolveLifecycleDate($data['effective_date'] ?? null, 'Re-admission date', $prevAdm);
        if (!$effectiveDateCheck['valid']) {
            return ['success' => false] + $effectiveDateCheck;
        }
        $effectiveDate = $effectiveDateCheck['date'];
        $deptId = (int)($data['department_id'] ?? ($prevAdm['department_id'] ?? $student['department_id']));
        $techId = !empty($data['technology_id']) ? (int)$data['technology_id'] : ($prevAdm['technology_id'] ?? $student['technology_id']);
        if ($deptId <= 0) {
            return ['success' => false, 'error' => 'DEPARTMENT_REQUIRED', 'message' => 'Target department is required.'];
        }
        $deptCheck = $this->conn->prepare("SELECT id FROM departments WHERE archived_at IS NULL AND id = ? AND institution_id = ? LIMIT 1");
        $deptCheck->bind_param("ii", $deptId, $this->institutionId);
        $deptCheck->execute();
        $deptOk = (bool)$deptCheck->get_result()->fetch_assoc();
        $deptCheck->close();
        if (!$deptOk) {
            return ['success' => false, 'error' => 'DEPARTMENT_NOT_FOUND', 'message' => 'Target department not found for this institution.'];
        }
        if (!empty($techId)) {
            $techCheck = $this->conn->prepare("
                SELECT t.id
                FROM technologies t
                JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL
                WHERE t.id = ? AND t.dept_id = ? AND d.institution_id = ?
                LIMIT 1
            ");
            $techCheck->bind_param("iii", $techId, $deptId, $this->institutionId);
            $techCheck->execute();
            $techOk = (bool)$techCheck->get_result()->fetch_assoc();
            $techCheck->close();
            if (!$techOk) {
                return ['success' => false, 'error' => 'TECHNOLOGY_NOT_FOUND', 'message' => 'Target technology not found for this institution and department.'];
            }
        }
        $className = !empty($data['class_name'])
            ? trim($data['class_name'])
            : trim((string)($prevAdm['class_name'] ?? $student['class_name'] ?? ''));
        $classService = new AcademicClassService($this->conn, $this->institutionId);
        $classResolution = $classService->resolveForWrite($className);
        if (!$classResolution['valid']) {
            return ['success' => false, 'error' => 'INVALID_CLASS', 'message' => $classResolution['message']];
        }
        $className = $classResolution['class_name'];
        $section = !empty($data['section']) ? trim($data['section']) : ($prevAdm['section'] ?? $student['section']);
        $sectionResolution = $classService->resolveSectionForWrite($className, (string)$section);
        if (!$sectionResolution['valid']) {
            return ['success' => false, 'error' => 'INVALID_SECTION', 'message' => $sectionResolution['message'], 'available_sections' => $sectionResolution['available_sections']];
        }
        $section = $sectionResolution['section'];
        $shift = !empty($data['shift']) ? trim($data['shift']) : ($prevAdm['shift'] ?? $student['shift'] ?? 'Morning');
        if (!in_array($shift, AcademicShiftService::names($this->conn, $this->institutionId), true)) {
            return ['success' => false, 'error' => 'INVALID_SHIFT', 'message' => 'Choose an active shift.'];
        }
        $admType = !empty($data['admission_type']) ? trim($data['admission_type']) : 'readmission';
        $formNo = !empty($data['admission_form_no']) ? trim($data['admission_form_no']) : ($prevAdm['admission_form_no'] ?? null);
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Re-admission into session';
        $remarks = !empty($data['remarks']) ? trim($data['remarks']) : 'Re-admitted into later session';

        // Generate or accept new roll number inside the admission transaction.
        $newRoll = !empty($data['roll_number']) ? trim($data['roll_number']) : '';

        $this->conn->begin_transaction();
        try {
            $studentLock = $this->conn->prepare('SELECT * FROM students WHERE id = ? AND institution_id = ? FOR UPDATE');
            $studentLock->bind_param('ii', $studentId, $this->institutionId);
            $studentLock->execute();
            $lockedStudent = $studentLock->get_result()->fetch_assoc() ?: null;
            $studentLock->close();
            if (!$lockedStudent) {
                throw new DomainException('Student record changed before re-admission could be completed.');
            }
            foreach (['department_id', 'technology_id', 'class_name', 'section', 'shift'] as $field) {
                if ((string)($lockedStudent[$field] ?? '') !== (string)($student[$field] ?? '')) {
                    throw new DomainException('The student profile changed before re-admission could be completed. Refresh and try again.');
                }
            }

            $latestStmt = $this->conn->prepare("
                SELECT *
                FROM student_admissions
                WHERE student_id = ? AND institution_id = ?
                ORDER BY id DESC
                LIMIT 1
                FOR UPDATE
            ");
            $latestStmt->bind_param('ii', $studentId, $this->institutionId);
            $latestStmt->execute();
            $lockedPrevious = $latestStmt->get_result()->fetch_assoc() ?: null;
            $latestStmt->close();
            if (!$lockedPrevious || (int)$lockedPrevious['id'] !== (int)$prevAdmId) {
                throw new DomainException('The student admission changed before re-admission could be completed. Refresh and try again.');
            }
            foreach (['academic_session_id', 'department_id', 'technology_id', 'class_name', 'section', 'shift', 'admission_form_no'] as $field) {
                if ((string)($lockedPrevious[$field] ?? '') !== (string)($prevAdm[$field] ?? '')) {
                    throw new DomainException('The student admission changed before re-admission could be completed. Refresh and try again.');
                }
            }
            if ((int)$lockedPrevious['academic_session_id'] === $newSessionId) {
                throw new DomainException('Re-admission must use a different academic session.');
            }
            if (in_array((string)$lockedPrevious['status'], ['active', 'pending_payment', 'pending_confirmation', 'frozen'], true)) {
                throw new DomainException("Cannot re-admit a student whose current admission is '{$lockedPrevious['status']}'. Close the current lifecycle first.");
            }
            $prevAdm = $lockedPrevious;

            $this->assertActiveSessionForUpdate($newSessionId);
            $this->assertCapacityForActivation((int)$techId, $newSessionId, $studentId, $className);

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
                if (empty($genResult['success']) || empty($genResult['roll_no'])) {
                    throw new DomainException($genResult['message'] ?? 'Unable to generate a roll number for re-admission.');
                }
                $newRoll = (string)$genResult['roll_no'];
            }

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
                    `academic_session_id`, `department_id`, `technology_id`, `academic_class_id`,
                    `class_name`, `section`, `admission_type`, `shift`, `status`,
                    `admission_date`, `previous_admission_id`, `legacy_import_key`, `remarks`, `created_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?, ?, ?)
            ");
            $academicClassId = $classResolution['academic_class_id'];
            $stmtNew->bind_param(
                "iissiiiisssssissi",
                $this->institutionId, $studentId, $newRoll, $formNo,
                $newSessionId, $deptId, $techId, $academicClassId,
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

            $this->syncStudentCompatibilityStatus($studentId);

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
            if (!$histNew->execute()) {
                throw new Exception("Failed to insert re-admission history: " . $histNew->error);
            }
            $historyId = (int)$histNew->insert_id;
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
            if (!$rollHist->execute()) {
                throw new Exception("Failed to insert re-admission roll history: " . $rollHist->error);
            }
            $rollHist->close();

            $this->recordLifecycleAudit($userId, 'ADMISSION_READMITTED', $newAdmissionId, $studentId, 'new', 'active', $reason, $effectiveDate, $historyId);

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
     * Repair an explicitly reviewed historical chain and create one linked readmission.
     * No rows are deleted, and financially active successor admissions fail closed.
     */
    public function correctHistoryAndReadmit(int $studentId, array $data, int $userId): array {
        $sourceAdmissionId = (int)($data['source_admission_id'] ?? 0);
        $targetSessionId = (int)($data['academic_session_id'] ?? 0);
        $successorIds = array_values(array_unique(array_filter(
            array_map('intval', (array)($data['successor_admission_ids'] ?? [])),
            static fn(int $id): bool => $id > 0
        )));
        $dropoutDate = trim((string)($data['dropout_date'] ?? ''));
        $readmissionDate = trim((string)($data['effective_date'] ?? ''));
        $reason = trim((string)($data['reason'] ?? ''));
        $remarks = trim((string)($data['remarks'] ?? ''));

        if ($studentId <= 0 || $sourceAdmissionId <= 0 || $targetSessionId <= 0 || !$successorIds) {
            return ['success' => false, 'error' => 'CORRECTION_SCOPE_REQUIRED', 'message' => 'Select the genuine source admission, every erroneous successor, and the target session.'];
        }
        foreach (['dropout_date' => $dropoutDate, 'effective_date' => $readmissionDate] as $field => $value) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->instTz);
            if (!$parsed || $parsed->format('Y-m-d') !== $value) {
                return ['success' => false, 'error' => 'INVALID_DATE', 'message' => str_replace('_', ' ', ucfirst($field)) . ' is invalid.'];
            }
        }
        if ($dropoutDate > $readmissionDate) {
            return ['success' => false, 'error' => 'INVALID_DATE_ORDER', 'message' => 'The dropout date cannot be later than the readmission date.'];
        }
        if (mb_strlen($reason) < 10) {
            return ['success' => false, 'error' => 'REASON_REQUIRED', 'message' => 'Enter a clear correction reason of at least 10 characters.'];
        }

        $deptId = (int)($data['department_id'] ?? 0);
        $techId = !empty($data['technology_id']) ? (int)$data['technology_id'] : 0;
        $className = trim((string)($data['class_name'] ?? ''));
        $section = trim((string)($data['section'] ?? ''));
        $shift = trim((string)($data['shift'] ?? 'Morning')) ?: 'Morning';
        if (!in_array($shift, AcademicShiftService::names($this->conn, $this->institutionId), true)) {
            return ['success' => false, 'error' => 'INVALID_SHIFT', 'message' => 'Choose an active shift.'];
        }
        $newRoll = trim((string)($data['roll_number'] ?? ''));

        $classService = new AcademicClassService($this->conn, $this->institutionId);
        $classResolution = $classService->resolveForWrite($className);
        if (!$classResolution['valid']) {
            return ['success' => false, 'error' => 'INVALID_CLASS', 'message' => $classResolution['message']];
        }
        $className = $classResolution['class_name'];
        $sectionResolution = $classService->resolveSectionForWrite($className, $section);
        if (!$sectionResolution['valid']) {
            return ['success' => false, 'error' => 'INVALID_SECTION', 'message' => $sectionResolution['message'], 'available_sections' => $sectionResolution['available_sections']];
        }
        $section = $sectionResolution['section'];

        $this->conn->begin_transaction();
        try {
            $studentStmt = $this->conn->prepare('SELECT * FROM students WHERE id = ? AND institution_id = ? FOR UPDATE');
            $studentStmt->bind_param('ii', $studentId, $this->institutionId);
            $studentStmt->execute();
            $student = $studentStmt->get_result()->fetch_assoc() ?: null;
            $studentStmt->close();
            if (!$student) throw new DomainException('Student not found in this institution.');

            $admissionStmt = $this->conn->prepare('SELECT * FROM student_admissions WHERE student_id = ? AND institution_id = ? ORDER BY admission_date, id FOR UPDATE');
            $admissionStmt->bind_param('ii', $studentId, $this->institutionId);
            $admissionStmt->execute();
            $admissions = $admissionStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $admissionStmt->close();
            $byId = [];
            foreach ($admissions as $admission) $byId[(int)$admission['id']] = $admission;
            $source = $byId[$sourceAdmissionId] ?? null;
            if (!$source) throw new DomainException('The selected source admission does not belong to this student.');
            if ($dropoutDate < (string)$source['admission_date']) throw new DomainException('Dropout date cannot be earlier than the genuine source admission date.');
            if ((int)$source['academic_session_id'] === $targetSessionId) throw new DomainException('Readmission must use a different academic session from the source admission.');

            $expectedSuccessors = [];
            foreach ($admissions as $admission) {
                $isLater = (string)$admission['admission_date'] > (string)$source['admission_date']
                    || ((string)$admission['admission_date'] === (string)$source['admission_date'] && (int)$admission['id'] > $sourceAdmissionId);
                if ($isLater) $expectedSuccessors[] = (int)$admission['id'];
            }
            sort($expectedSuccessors);
            sort($successorIds);
            if ($successorIds !== $expectedSuccessors) {
                throw new DomainException('Select every admission after the genuine source. The correction cannot leave an ambiguous successor chain.');
            }

            $paymentCheck = $this->conn->prepare("SELECT COUNT(DISTINCT payment.id)
                FROM fee_payments payment
                JOIN fee_invoices invoice ON invoice.id = payment.invoice_id AND invoice.institution_id = payment.institution_id
                WHERE payment.institution_id = ? AND payment.student_id = ? AND payment.status = 'captured'
                  AND EXISTS (
                      SELECT 1 FROM student_fee_plan_assignments assignment
                      WHERE assignment.institution_id = payment.institution_id
                        AND assignment.admission_id = ?
                        AND (
                            assignment.id = invoice.fee_assignment_id
                            OR EXISTS (
                                SELECT 1 FROM fee_invoice_items item
                                WHERE item.institution_id = invoice.institution_id
                                  AND item.invoice_id = invoice.id
                                  AND item.fee_assignment_id = assignment.id
                            )
                        )
                  )");
            foreach ($successorIds as $successorId) {
                $paymentCheck->bind_param('iii', $this->institutionId, $studentId, $successorId);
                $paymentCheck->execute();
                if ((int)$paymentCheck->get_result()->fetch_column() > 0) {
                    throw new DomainException('A selected successor has captured payments. Reverse or reallocate those payments before correcting the lifecycle.');
                }
            }
            $paymentCheck->close();

            $this->assertActiveSessionForUpdate($targetSessionId);
            if ($deptId <= 0) throw new DomainException('Target department is required.');
            $deptStmt = $this->conn->prepare('SELECT id FROM departments WHERE archived_at IS NULL AND id = ? AND institution_id = ?');
            $deptStmt->bind_param('ii', $deptId, $this->institutionId);
            $deptStmt->execute();
            $deptValid = (bool)$deptStmt->get_result()->fetch_assoc();
            $deptStmt->close();
            if (!$deptValid) throw new DomainException('Target department is invalid for this institution.');
            if ($techId > 0) {
                $techStmt = $this->conn->prepare('SELECT t.id FROM technologies t JOIN departments d ON d.id=t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id=? AND t.dept_id=? AND d.institution_id=?');
                $techStmt->bind_param('iii', $techId, $deptId, $this->institutionId);
                $techStmt->execute();
                $techValid = (bool)$techStmt->get_result()->fetch_assoc();
                $techStmt->close();
                if (!$techValid) throw new DomainException('Target program is invalid for the selected department.');
            }

            $successorUpdate = $this->conn->prepare("UPDATE student_admissions SET status='cancelled', cancellation_date=?, cancellation_reason=?, remarks=CONCAT(COALESCE(remarks,''), '\n[HISTORICAL CORRECTION]: ', ?), updated_by_user_id=? WHERE id=? AND institution_id=?");
            $historyInsert = $this->conn->prepare("INSERT INTO student_admission_status_history (institution_id,student_id,admission_id,action_type,status_before,status_after,effective_date,reason,remarks,changed_by_user_id) VALUES (?,?,?,'historical_correction',?,?,?,?,?,?)");
            foreach ($successorIds as $successorId) {
                $successor = $byId[$successorId];
                $successorUpdate->bind_param('sssiii', $readmissionDate, $reason, $reason, $userId, $successorId, $this->institutionId);
                if (!$successorUpdate->execute()) throw new RuntimeException('Unable to supersede an erroneous successor admission.');
                $before = (string)$successor['status'];
                $after = 'cancelled';
                $historyRemarks = 'Superseded during reviewed historical lifecycle correction.';
                $historyInsert->bind_param('iiisssssi', $this->institutionId, $studentId, $successorId, $before, $after, $readmissionDate, $reason, $historyRemarks, $userId);
                if (!$historyInsert->execute()) throw new RuntimeException('Unable to record successor correction history.');
                $this->recordLifecycleAudit($userId, 'ADMISSION_CANCELLED', $successorId, $studentId, $before, $after, $reason, $readmissionDate, (int)$historyInsert->insert_id, 'warning');
            }
            $successorUpdate->close();

            $sourceBefore = (string)$source['status'];
            $sourceUpdate = $this->conn->prepare("UPDATE student_admissions SET status='re_admitted', cancellation_date=?, cancellation_reason=?, remarks=CONCAT(COALESCE(remarks,''), '\n[HISTORICAL DROPOUT ', ?, ']: ', ?), updated_by_user_id=? WHERE id=? AND institution_id=?");
            $sourceUpdate->bind_param('ssssiii', $dropoutDate, $reason, $dropoutDate, $reason, $userId, $sourceAdmissionId, $this->institutionId);
            if (!$sourceUpdate->execute()) throw new RuntimeException('Unable to close the genuine source admission.');
            $sourceUpdate->close();

            $dropped = 'dropped_out';
            $dropRemarks = 'Historical dropout established during reviewed correction.';
            $historyInsert->bind_param('iiisssssi', $this->institutionId, $studentId, $sourceAdmissionId, $sourceBefore, $dropped, $dropoutDate, $reason, $dropRemarks, $userId);
            if (!$historyInsert->execute()) throw new RuntimeException('Unable to record the corrected dropout history.');
            $this->recordLifecycleAudit($userId, 'ADMISSION_DROPPED_OUT', $sourceAdmissionId, $studentId, $sourceBefore, $dropped, $reason, $dropoutDate, (int)$historyInsert->insert_id, 'warning');
            $readmitted = 're_admitted';
            $readmitRemarks = 'Closed in favor of the corrected linked readmission.';
            $historyInsert->bind_param('iiisssssi', $this->institutionId, $studentId, $sourceAdmissionId, $dropped, $readmitted, $readmissionDate, $reason, $readmitRemarks, $userId);
            if (!$historyInsert->execute()) throw new RuntimeException('Unable to record source readmission history.');
            $historyInsert->close();

            $replaceAssignment = $this->conn->prepare("UPDATE student_fee_plan_assignments SET status='replaced' WHERE institution_id=? AND admission_id=? AND status='active'");
            foreach (array_merge([$sourceAdmissionId], $successorIds) as $closedAdmissionId) {
                $replaceAssignment->bind_param('ii', $this->institutionId, $closedAdmissionId);
                if (!$replaceAssignment->execute()) throw new RuntimeException('Unable to close a superseded fee contract.');
            }
            $replaceAssignment->close();

            $this->assertCapacityForActivation($techId, $targetSessionId, $studentId, $className);
            if ($newRoll === '') {
                $rollResult = (new RollNumberService($this->conn, $this->institutionId))->generateRollNumber([
                    'session_id' => $targetSessionId,
                    'technology_id' => $techId ?: null,
                    'shift' => $shift,
                    'admission_type' => 'readmission',
                    'class_name' => $className,
                    'section' => $section,
                ]);
                if (empty($rollResult['success']) || empty($rollResult['roll_no'])) throw new DomainException($rollResult['message'] ?? 'Unable to allocate the readmission roll number.');
                $newRoll = (string)$rollResult['roll_no'];
            }

            $legacyKey = "sa_inst_{$this->institutionId}_std_{$studentId}_corrected_readmit_" . time() . '_' . bin2hex(random_bytes(4));
            $newAdmission = $this->conn->prepare("INSERT INTO student_admissions (institution_id,student_id,roll_number,academic_session_id,department_id,technology_id,academic_class_id,class_name,section,admission_type,shift,status,admission_date,previous_admission_id,legacy_import_key,remarks,created_by_user_id) VALUES (?,?,?,?,?,?,?,?,?,'readmission',?,'active',?,?,?,?,?)");
            $academicClassId = $classResolution['academic_class_id'];
            $newRemarks = $remarks !== '' ? $remarks : 'Corrected historical readmission';
            $technologyId = $techId > 0 ? $techId : null;
            $newAdmission->bind_param('iisiiiissssissi', $this->institutionId, $studentId, $newRoll, $targetSessionId, $deptId, $technologyId, $academicClassId, $className, $section, $shift, $readmissionDate, $sourceAdmissionId, $legacyKey, $newRemarks, $userId);
            if (!$newAdmission->execute()) throw new RuntimeException('Unable to create the corrected readmission: ' . $newAdmission->error);
            $newAdmissionId = (int)$newAdmission->insert_id;
            $newAdmission->close();

            $studentUpdate = $this->conn->prepare("UPDATE students SET roll_no=?,session_id=?,department_id=?,technology_id=?,class_name=?,section=?,shift=?,status='active' WHERE id=? AND institution_id=?");
            $studentUpdate->bind_param('siiisssii', $newRoll, $targetSessionId, $deptId, $technologyId, $className, $section, $shift, $studentId, $this->institutionId);
            if (!$studentUpdate->execute()) throw new RuntimeException('Unable to synchronize the corrected student profile.');
            $studentUpdate->close();

            $newStatusHistory = $this->conn->prepare("INSERT INTO student_admission_status_history (institution_id,student_id,admission_id,action_type,status_before,status_after,effective_date,reason,remarks,new_roll_number,new_session_id,new_department_id,new_technology_id,changed_by_user_id) VALUES (?,?,?,'historical_correction_readmit','new','active',?,?,?,?,?,?,?,?)");
            $newStatusHistory->bind_param('iiissssiiii', $this->institutionId, $studentId, $newAdmissionId, $readmissionDate, $reason, $newRemarks, $newRoll, $targetSessionId, $deptId, $technologyId, $userId);
            if (!$newStatusHistory->execute()) throw new RuntimeException('Unable to record the corrected readmission history.');
            $newHistoryId = (int)$newStatusHistory->insert_id;
            $newStatusHistory->close();

            $rollHistory = $this->conn->prepare("INSERT INTO student_admission_roll_history (institution_id,student_id,admission_id,old_roll_number,new_roll_number,change_type,effective_date,reason,remarks,changed_by_user_id) VALUES (?,?,?,?,?,'historical correction readmission',?,?,?,?)");
            $oldRoll = (string)$source['roll_number'];
            $rollHistory->bind_param('iiisssssi', $this->institutionId, $studentId, $newAdmissionId, $oldRoll, $newRoll, $readmissionDate, $reason, $newRemarks, $userId);
            if (!$rollHistory->execute()) throw new RuntimeException('Unable to record the corrected roll history.');
            $rollHistory->close();

            $this->recordLifecycleAudit($userId, 'ADMISSION_READMITTED', $newAdmissionId, $studentId, 'new', 'active', $reason, $readmissionDate, $newHistoryId, 'warning');
            $this->conn->commit();
            return ['success' => true, 'source_admission_id' => $sourceAdmissionId, 'new_admission_id' => $newAdmissionId, 'new_roll_number' => $newRoll, 'message' => "Historical lifecycle corrected. New readmission roll number: {$newRoll}."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'CORRECTION_FAILED', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to complete the historical correction. No changes were saved.'];
        }
    }

    /**
     * Phase 6/7: Complete Admission (Graduated / Passed Out)
     */
    public function completeAdmission(int $admissionId, array $data, int $userId): array {
        $this->conn->begin_transaction();
        $adm = $this->getAdmissionForUpdate($admissionId);
        if (!$adm) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.'];
        }

        if ($adm['status'] !== 'active') {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'INVALID_STATE', 'message' => "Cannot complete admission in '{$adm['status']}' state. Must be 'active'."];
        }

        try {
            $completed = $this->completeAdmissionRecord($adm, $data, $userId, false);
            $this->conn->commit();
            return [
                'success' => true,
                'admission_id' => $admissionId,
                'student_id' => (int)$adm['student_id'],
                'status' => 'completed',
                'history_id' => $completed['history_id'],
                'message' => 'Admission marked as completed.'
            ];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'INVALID_DATE', 'message' => $e->getMessage()];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    public function completeStudents(array $studentIds, array $data, int $userId, array $allowedTechnologyIds = [], bool $restricted = false): array
    {
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn(int $id): bool => $id > 0)));
        if (!$studentIds) return ['success' => false, 'message' => 'No students selected.'];
        if ($restricted && !$allowedTechnologyIds) return ['success' => false, 'message' => 'No assigned program access for graduation.'];

        $this->conn->begin_transaction();
        $completed = 0;
        $noOp = 0;
        try {
            foreach ($studentIds as $studentId) {
                $sql = "SELECT sa.* FROM student_admissions sa
                        JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
                        WHERE sa.institution_id = ? AND sa.student_id = ?";
                $types = 'ii';
                $params = [$this->institutionId, $studentId];
                if ($restricted) {
                    $sql .= ' AND s.technology_id IN (' . implode(',', array_fill(0, count($allowedTechnologyIds), '?')) . ')';
                    $types .= str_repeat('i', count($allowedTechnologyIds));
                    $params = array_merge($params, array_map('intval', $allowedTechnologyIds));
                }
                $sql .= " ORDER BY (sa.status = 'active') DESC, sa.id DESC LIMIT 1 FOR UPDATE";
                $stmt = $this->conn->prepare($sql);
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $admission = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$admission) throw new DomainException('A selected student has no accessible admission record.');
                if ($admission['status'] === 'completed') {
                    $noOp++;
                    continue;
                }
                if ($admission['status'] !== 'active') {
                    throw new DomainException("Cannot complete admission in '{$admission['status']}' state. Must be 'active'.");
                }
                $this->completeAdmissionRecord($admission, $data, $userId, true);
                $completed++;
            }
            $this->conn->commit();
            return [
                'success' => true, 'status' => 'success', 'count' => $completed, 'no_op_count' => $noOp,
                'message' => $completed > 0 ? "Successfully graduated {$completed} student(s)." : 'No changes needed. Selected student(s) were already graduated.',
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function completeAdmissionRecord(array $adm, array $data, int $userId, bool $writePromotionHistory): array
    {
        $dateCheck = $this->resolveLifecycleDate($data['completion_date'] ?? null, 'Completion date', $adm);
        if (!$dateCheck['valid']) throw new DomainException($dateCheck['message']);
        $completionDate = $dateCheck['date'];
        $remarks = trim((string)($data['remarks'] ?? '')) ?: 'Course Completed / Graduated';
        $admissionId = (int)$adm['id'];
        $studentId = (int)$adm['student_id'];

        $stmt = $this->conn->prepare("UPDATE student_admissions SET status = 'completed', remarks = CONCAT(COALESCE(remarks, ''), '\n[COMPLETED ', ?, ']: ', ?), updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ? AND status = 'active'");
        $stmt->bind_param('ssiii', $completionDate, $remarks, $userId, $admissionId, $this->institutionId);
        if (!$stmt->execute() || $stmt->affected_rows !== 1) throw new RuntimeException('Failed to complete the admission safely.');
        $stmt->close();

        $hist = $this->conn->prepare("INSERT INTO student_admission_status_history (institution_id, student_id, admission_id, action_type, status_before, status_after, effective_date, reason, remarks, changed_by_user_id) VALUES (?, ?, ?, 'complete', 'active', 'completed', ?, 'Graduated', ?, ?)");
        $hist->bind_param('iiissi', $this->institutionId, $studentId, $admissionId, $completionDate, $remarks, $userId);
        if (!$hist->execute()) throw new RuntimeException('Failed to record completion history.');
        $historyId = (int)$hist->insert_id;
        $hist->close();

        if ($writePromotionHistory) {
            $promotion = $this->conn->prepare("INSERT INTO student_promotion_history (institution_id, student_id, from_class, from_section, to_class, to_section, action_type, session_id, technology_id, promoted_by) VALUES (?, ?, ?, ?, 'Alumni', '', 'graduate', NULL, ?, ?)");
            $fromClass = (string)$adm['class_name'];
            $fromSection = (string)($adm['section'] ?? '');
            $technologyId = $adm['technology_id'] !== null ? (int)$adm['technology_id'] : null;
            $promotion->bind_param('iissii', $this->institutionId, $studentId, $fromClass, $fromSection, $technologyId, $userId);
            if (!$promotion->execute()) throw new RuntimeException('Failed to record graduation history.');
            $promotion->close();
        }

        $this->syncStudentCompatibilityStatus($studentId);
        $this->recordLifecycleAudit($userId, 'ADMISSION_COMPLETED', $admissionId, $studentId, 'active', 'completed', $remarks, $completionDate, $historyId);
        return ['history_id' => $historyId, 'completion_date' => $completionDate];
    }
}
