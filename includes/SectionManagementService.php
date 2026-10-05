<?php

class SectionManagementService {
    private mysqli $conn;
    private int $institutionId;
    private int $activeSessionId;

    public function __construct(mysqli $conn, int $institutionId, int $activeSessionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
    }

    private function isUnrestricted(string $role): bool {
        return in_array(strtolower(trim($role)), ['super_admin', 'admin'], true);
    }

    private function getPermittedTechnologies(int $userId, string $role): array {
        if ($this->isUnrestricted($role)) {
            $stmt = $this->conn->prepare("
                SELECT t.id, t.name
                FROM technologies t
                JOIN departments d ON d.id = t.dept_id
                WHERE d.institution_id = ?
                ORDER BY t.name, t.id
            ");
            $stmt->bind_param('i', $this->institutionId);
        } else {
            if ($userId <= 0) return [];
            $stmt = $this->conn->prepare("
                SELECT DISTINCT t.id, t.name
                FROM user_technologies ut
                JOIN users u ON u.id = ut.user_id AND u.institution_id = ? AND u.blocked = 0
                JOIN technologies t ON t.id = ut.technology_id
                JOIN departments d ON d.id = t.dept_id AND d.institution_id = u.institution_id
                WHERE ut.user_id = ?
                ORDER BY t.name, t.id
            ");
            $stmt->bind_param('ii', $this->institutionId, $userId);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return array_map(static fn(array $row): array => [
            'id' => (int)$row['id'],
            'name' => (string)$row['name'],
        ], $rows);
    }

    private function getConfiguredSections(string $className): array {
        $stmt = $this->conn->prepare("
            SELECT section
            FROM academic_class_sections
            WHERE institution_id = ? AND class_name = ? AND is_active = 1 AND section != ''
            ORDER BY section
        ");
        $stmt->bind_param('is', $this->institutionId, $className);
        $stmt->execute();
        $sections = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'section');
        $stmt->close();
        natsort($sections);
        return array_values(array_unique(array_map('trim', $sections)));
    }

    private function classExists(string $className): bool {
        $stmt = $this->conn->prepare("
            SELECT 1
            FROM academic_classes
            WHERE institution_id = ? AND class_name = ? AND is_active = 1
            UNION ALL
            SELECT 1
            FROM academic_class_sections
            WHERE institution_id = ? AND class_name = ? AND is_active = 1
            LIMIT 1
        ");
        $stmt->bind_param('isis', $this->institutionId, $className, $this->institutionId, $className);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    }

    private function normalizeTechnologyIds(array $technologyIds, array $permitted): ?array {
        $requested = array_values(array_unique(array_filter(array_map('intval', $technologyIds), static fn(int $id): bool => $id > 0)));
        $allowed = array_map(static fn(array $technology): int => (int)$technology['id'], $permitted);
        if (!$requested || array_diff($requested, $allowed)) return null;
        return $requested;
    }

    public function getScope(string $className, int $userId, string $role): array {
        $className = substr(trim($className), 0, 50);
        if ($this->activeSessionId <= 0) {
            return ['status' => 'error', 'message' => 'An active academic session is required.'];
        }
        if ($className === '' || !$this->classExists($className)) {
            return ['status' => 'error', 'message' => 'Select a valid active class.'];
        }

        $sections = $this->getConfiguredSections($className);
        if (!$sections) {
            return ['status' => 'error', 'message' => 'Add at least one active section to this class first.'];
        }

        $technologies = $this->getPermittedTechnologies($userId, $role);
        return [
            'status' => 'success',
            'class_name' => $className,
            'sections' => $sections,
            'technologies' => $technologies,
            'can_select_all' => count($technologies) > 1,
        ];
    }

    public function getStudents(string $className, array $technologyIds, int $userId, string $role): array {
        $scope = $this->getScope($className, $userId, $role);
        if (($scope['status'] ?? '') !== 'success') return $scope;

        $selected = $this->normalizeTechnologyIds($technologyIds, $scope['technologies']);
        if ($selected === null) {
            return ['status' => 'error', 'message' => 'Select at least one permitted technology.'];
        }

        $placeholders = implode(',', array_fill(0, count($selected), '?'));
        $sql = "
            SELECT s.id, s.name, COALESCE(sa.roll_number, s.roll_no) AS roll_no,
                   sa.technology_id, t.name AS technology_name, COALESCE(sa.section, '') AS section
            FROM student_admissions sa
            JOIN (
                SELECT student_id, MAX(id) AS admission_id
                FROM student_admissions
                WHERE institution_id = ? AND academic_session_id = ? AND status = 'active'
                GROUP BY student_id
            ) latest ON latest.admission_id = sa.id
            JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
            JOIN technologies t ON t.id = sa.technology_id
            JOIN departments d ON d.id = t.dept_id AND d.institution_id = sa.institution_id
            WHERE sa.institution_id = ? AND sa.academic_session_id = ? AND sa.status = 'active'
              AND sa.class_name = ? AND sa.technology_id IN ($placeholders)
            UNION ALL
            SELECT s.id, s.name, s.roll_no, s.technology_id, t.name AS technology_name,
                   COALESCE(s.section, '') AS section
            FROM students s
            JOIN technologies t ON t.id = s.technology_id
            JOIN departments d ON d.id = t.dept_id AND d.institution_id = s.institution_id
            WHERE s.institution_id = ? AND s.session_id = ? AND s.status = 'active'
              AND s.class_name = ? AND s.technology_id IN ($placeholders)
              AND NOT EXISTS (
                  SELECT 1 FROM student_admissions sa
                  WHERE sa.institution_id = s.institution_id
                    AND sa.student_id = s.id
                    AND sa.academic_session_id = ?
              )
            ORDER BY technology_name, roll_no, name
        ";
        $params = [$this->institutionId, $this->activeSessionId, $this->institutionId, $this->activeSessionId, $className, ...$selected,
            $this->institutionId, $this->activeSessionId, $className, ...$selected, $this->activeSessionId];
        $types = 'iiiis' . str_repeat('i', count($selected)) . 'iis' . str_repeat('i', count($selected)) . 'i';
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($students as &$student) {
            $student['id'] = (int)$student['id'];
            $student['technology_id'] = (int)$student['technology_id'];
        }
        unset($student);

        return [
            'status' => 'success',
            'class_name' => $className,
            'sections' => $scope['sections'],
            'students' => $students,
            'selected_technology_ids' => $selected,
        ];
    }

    public function assignSections(string $className, array $assignments, int $userId, string $role, string $userEmail): array {
        $scope = $this->getScope($className, $userId, $role);
        if (($scope['status'] ?? '') !== 'success') return $scope;
        if (!$assignments || count($assignments) > 1000) {
            return ['status' => 'error', 'message' => 'Submit between 1 and 1,000 student assignments.'];
        }

        $validSections = array_flip($scope['sections']);
        $normalized = [];
        foreach ($assignments as $assignment) {
            if (!is_array($assignment)) {
                return ['status' => 'error', 'message' => 'Invalid assignment data.'];
            }
            $studentId = (int)($assignment['student_id'] ?? 0);
            $section = substr(trim((string)($assignment['section'] ?? '')), 0, 10);
            if ($studentId <= 0 || !isset($validSections[$section]) || isset($normalized[$studentId])) {
                return ['status' => 'error', 'message' => 'Every student must have one valid destination section.'];
            }
            $normalized[$studentId] = $section;
        }

        $permittedTechnologyIds = array_flip(array_map(
            static fn(array $technology): int => (int)$technology['id'],
            $scope['technologies']
        ));
        if (!$permittedTechnologyIds) {
            return ['status' => 'error', 'message' => 'No permitted technology scope is available.'];
        }

        $this->conn->begin_transaction();
        try {
            $admissionStmt = $this->conn->prepare("
                SELECT id, technology_id, class_name, COALESCE(section, '') AS section
                FROM student_admissions
                WHERE institution_id = ? AND student_id = ? AND academic_session_id = ? AND status = 'active'
                ORDER BY id DESC LIMIT 1 FOR UPDATE
            ");
            $legacyStmt = $this->conn->prepare("
                SELECT technology_id, class_name, COALESCE(section, '') AS section
                FROM students
                WHERE institution_id = ? AND id = ? AND session_id = ? AND status = 'active'
                LIMIT 1 FOR UPDATE
            ");
            $updateAdmission = $this->conn->prepare("
                UPDATE student_admissions
                SET section = ?, updated_by_user_id = ?
                WHERE id = ? AND institution_id = ?
            ");
            $updateStudent = $this->conn->prepare("
                UPDATE students SET section = ? WHERE id = ? AND institution_id = ?
            ");
            if (!$admissionStmt || !$legacyStmt || !$updateAdmission || !$updateStudent) {
                throw new RuntimeException('Section assignment could not be prepared.');
            }

            $updated = 0;
            $summary = [];
            foreach ($normalized as $studentId => $newSection) {
                $admissionStmt->bind_param('iii', $this->institutionId, $studentId, $this->activeSessionId);
                $admissionStmt->execute();
                $admission = $admissionStmt->get_result()->fetch_assoc();
                $admissionId = (int)($admission['id'] ?? 0);

                if ($admissionId > 0) {
                    $row = $admission;
                } else {
                    $legacyStmt->bind_param('iii', $this->institutionId, $studentId, $this->activeSessionId);
                    $legacyStmt->execute();
                    $row = $legacyStmt->get_result()->fetch_assoc();
                }

                $technologyId = (int)($row['technology_id'] ?? 0);
                if (!$row || (string)$row['class_name'] !== $className || !isset($permittedTechnologyIds[$technologyId])) {
                    throw new RuntimeException('A selected student is outside your active class or technology scope.');
                }

                $oldSection = trim((string)($row['section'] ?? ''));
                if ($oldSection === $newSection) continue;

                if ($admissionId > 0) {
                    $updateAdmission->bind_param('siii', $newSection, $userId, $admissionId, $this->institutionId);
                    if (!$updateAdmission->execute() || $updateAdmission->affected_rows !== 1) {
                        throw new RuntimeException('An active admission changed while sections were being assigned.');
                    }
                }
                $updateStudent->bind_param('sii', $newSection, $studentId, $this->institutionId);
                if (!$updateStudent->execute()) {
                    throw new RuntimeException('Student section synchronization failed.');
                }

                $updated++;
                $key = ($oldSection !== '' ? $oldSection : 'Unassigned') . ' -> ' . $newSection;
                $summary[$key] = ($summary[$key] ?? 0) + 1;
            }

            $admissionStmt->close();
            $legacyStmt->close();
            $updateAdmission->close();
            $updateStudent->close();

            if ($updated < 1) {
                throw new RuntimeException('No student section changes were required.');
            }

            $details = "Updated {$updated} student(s) in {$className}: " . implode(', ', array_map(
                static fn(string $move, int $count): string => "{$move} ({$count})",
                array_keys($summary),
                array_values($summary)
            ));
            $ipAddress = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
            $auditStmt = $this->conn->prepare("
                INSERT INTO admin_logs (institution_id, admin_email, action, details, ip_address)
                VALUES (?, ?, 'STUDENT_SECTION_BULK_ASSIGN', ?, ?)
            ");
            if (!$auditStmt) {
                throw new RuntimeException('The section update could not be audited.');
            }
            $auditStmt->bind_param('isss', $this->institutionId, $userEmail, $details, $ipAddress);
            if (!$auditStmt->execute() || $auditStmt->affected_rows !== 1) {
                $auditStmt->close();
                throw new RuntimeException('The section update could not be audited.');
            }
            $auditStmt->close();

            $this->conn->commit();
            return [
                'status' => 'success',
                'message' => "Updated sections for {$updated} student" . ($updated === 1 ? '.' : 's.'),
                'updated' => $updated,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ($e instanceof mysqli_sql_exception) {
                error_log('SectionManagementService::assignSections database failure: ' . $e->getMessage());
                return ['status' => 'error', 'message' => 'Student sections could not be updated. Please try again.'];
            }
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }
}
