<?php
require_once __DIR__ . '/AcademicShiftService.php';

require_once __DIR__ . '/AcademicClassService.php';
require_once __DIR__ . '/ProgramCapacityService.php';

final class AdmissionPlacementValidationService {
    public const ADMISSION_TYPES = ['regular', 'direct_2nd_year'];

    public function __construct(
        private mysqli $conn,
        private int $institutionId
    ) {}

    public function validate(array $input): array {
        $sessionId = (int)($input['session_id'] ?? 0);
        $technologyId = (int)($input['technology_id'] ?? 0);
        $className = substr(trim((string)($input['class_name'] ?? '')), 0, 50);
        $section = substr(trim((string)($input['section'] ?? '')), 0, 10);
        $shift = trim((string)($input['shift'] ?? ''));
        $admissionType = trim((string)($input['admission_type'] ?? 'regular'));
        $errors = [];

        if ($sessionId <= 0) $errors['session_id'] = 'Select a valid academic session.';
        if ($technologyId <= 0) $errors['technology_id'] = 'Select a Technology / Program.';
        if ($className === '') $errors['class_name'] = 'Select a Class / Grade.';
        if ($section === '') $errors['section'] = 'Select a Section.';
        if (!in_array($shift, AcademicShiftService::names($this->conn, $this->institutionId), true)) $errors['shift'] = 'Select an active shift.';
        if (!in_array($admissionType, self::ADMISSION_TYPES, true)) {
            $errors['admission_type'] = 'Select Regular or Direct 2nd Year admission.';
        }
        if ($errors) return $this->failure($errors);

        $sessionStmt = $this->conn->prepare('SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? AND is_active = 1 LIMIT 1');
        if (!$sessionStmt) throw new RuntimeException('Unable to validate the academic session.');
        $sessionStmt->bind_param('ii', $sessionId, $this->institutionId);
        $sessionStmt->execute();
        $sessionValid = (bool)$sessionStmt->get_result()->fetch_assoc();
        $sessionStmt->close();
        if (!$sessionValid) $errors['session_id'] = 'Selected academic session is inactive or is not valid for this institution.';

        $technologyStmt = $this->conn->prepare('SELECT t.id, t.name, t.dept_id FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ? LIMIT 1');
        if (!$technologyStmt) throw new RuntimeException('Unable to validate the selected program.');
        $technologyStmt->bind_param('ii', $technologyId, $this->institutionId);
        $technologyStmt->execute();
        $technology = $technologyStmt->get_result()->fetch_assoc() ?: null;
        $technologyStmt->close();
        if (!$technology) $errors['technology_id'] = 'Selected technology/program is not valid for this institution.';

        $classService = new AcademicClassService($this->conn, $this->institutionId);
        $class = $classService->resolveForWrite($className);
        if (empty($class['valid'])) {
            $errors['class_name'] = (string)($class['message'] ?? 'Select a valid active class.');
        } else {
            $className = (string)$class['class_name'];
            $sectionResult = $classService->resolveSectionForWrite($className, $section);
            if (empty($sectionResult['valid'])) {
                $errors['section'] = (string)($sectionResult['message'] ?? 'Select a valid active section.');
            } else {
                $section = (string)$sectionResult['section'];
            }

            if ($admissionType === 'direct_2nd_year') {
                $classId = (int)($class['academic_class_id'] ?? 0);
                $yearStmt = $this->conn->prepare('SELECT academic_year_no FROM academic_classes WHERE id = ? AND institution_id = ? LIMIT 1');
                if (!$yearStmt) throw new RuntimeException('Unable to validate the admission class year.');
                $yearStmt->bind_param('ii', $classId, $this->institutionId);
                $yearStmt->execute();
                $yearNo = (int)($yearStmt->get_result()->fetch_assoc()['academic_year_no'] ?? 0);
                $yearStmt->close();
                if ($yearNo !== 2) $errors['class_name'] = 'Direct 2nd Year admission must use a class configured as academic year 2.';
            }
        }

        if ($errors) return $this->failure($errors);

        return [
            'valid' => true,
            'errors' => [],
            'placement' => [
                'session_id' => $sessionId,
                'technology_id' => $technologyId,
                'technology_name' => (string)$technology['name'],
                'department_id' => (int)$technology['dept_id'],
                'class_name' => $className,
                'academic_class_id' => (int)$class['academic_class_id'],
                'section' => $section,
                'shift' => $shift,
                'admission_type' => $admissionType,
            ],
        ];
    }

    public function assertCapacity(array $placement, bool $override, string $reason, string $actorEmail, ?int $studentId = null): array {
        return (new ProgramCapacityService($this->conn, $this->institutionId, (int)$placement['session_id']))
            ->assertAndLockSeat(
                (int)$placement['technology_id'],
                (int)$placement['session_id'],
                null,
                $override,
                $reason,
                $actorEmail,
                $studentId,
                (string)($placement['class_name'] ?? '')
            );
    }

    private function failure(array $errors): array {
        return [
            'valid' => false,
            'errors' => $errors,
            'message' => (string)reset($errors),
        ];
    }
}
