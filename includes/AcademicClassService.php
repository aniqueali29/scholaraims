<?php

class AcademicClassService {
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    public function getActiveClasses(): array {
        $stmt = $this->conn->prepare("
            SELECT id, class_name, academic_year_no, sequence_no
            FROM academic_classes
            WHERE institution_id = ? AND is_active = 1 AND class_name != ''
            ORDER BY COALESCE(academic_year_no, 255), COALESCE(sequence_no, 65535), class_name
        ");
        if (!$stmt) return [];
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public function getClassChoicesWithLegacy(?int $sessionId = null, bool $includeSubjects = false): array {
        $choices = [];
        $seen = [];

        foreach ($this->getActiveClasses() as $class) {
            $name = trim((string)$class['class_name']);
            $key = strtolower($name);
            $seen[$key] = true;
            $choices[] = [
                'class_name' => $name,
                'academic_class_id' => (int)$class['id'],
                'repair_required' => false,
            ];
        }

        $legacy = [];
        $studentSql = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active' AND class_name IS NOT NULL AND class_name != ''";
        $types = 'i';
        $params = [$this->institutionId];
        if ($sessionId !== null && $sessionId > 0) {
            $studentSql .= ' AND session_id = ?';
            $types .= 'i';
            $params[] = $sessionId;
        }
        $studentStmt = $this->conn->prepare($studentSql);
        if ($studentStmt) {
            $studentStmt->bind_param($types, ...$params);
            $studentStmt->execute();
            $legacy = array_merge($legacy, array_column($studentStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name'));
            $studentStmt->close();
        }

        $admissionSql = "SELECT DISTINCT class_name FROM student_admissions WHERE institution_id = ? AND status IN ('active', 'frozen') AND class_name IS NOT NULL AND class_name != ''";
        $types = 'i';
        $params = [$this->institutionId];
        if ($sessionId !== null && $sessionId > 0) {
            $admissionSql .= ' AND academic_session_id = ?';
            $types .= 'i';
            $params[] = $sessionId;
        }
        $admissionStmt = $this->conn->prepare($admissionSql);
        if ($admissionStmt) {
            $admissionStmt->bind_param($types, ...$params);
            $admissionStmt->execute();
            $legacy = array_merge($legacy, array_column($admissionStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name'));
            $admissionStmt->close();
        }

        if ($includeSubjects) {
            $subjectStmt = $this->conn->prepare("SELECT DISTINCT class_name FROM subjects WHERE institution_id = ? AND is_archived = 0 AND class_name IS NOT NULL AND class_name != ''");
            if ($subjectStmt) {
                $subjectStmt->bind_param('i', $this->institutionId);
                $subjectStmt->execute();
                $legacy = array_merge($legacy, array_column($subjectStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name'));
                $subjectStmt->close();
            }
        }

        natcasesort($legacy);
        foreach ($legacy as $legacyName) {
            $name = trim((string)$legacyName);
            $key = strtolower($name);
            if ($name === '' || isset($seen[$key])) continue;
            $seen[$key] = true;
            $choices[] = [
                'class_name' => $name,
                'academic_class_id' => null,
                'repair_required' => true,
            ];
        }

        return $choices;
    }

    public function getActiveSections(string $className): array {
        $stmt = $this->conn->prepare("
            SELECT section
            FROM academic_class_sections
            WHERE institution_id = ?
              AND class_name = ?
              AND is_active = 1
              AND section IS NOT NULL
              AND section != ''
            ORDER BY section
        ");
        if (!$stmt) return [];
        $stmt->bind_param('is', $this->institutionId, $className);
        $stmt->execute();
        $sections = array_map(
            static fn(array $row): string => trim((string)$row['section']),
            $stmt->get_result()->fetch_all(MYSQLI_ASSOC)
        );
        $stmt->close();
        return array_values(array_unique(array_filter($sections, static fn(string $section): bool => $section !== '')));
    }

    public static function filterSectionOptions(
        array $classSections,
        string $className = '',
        ?int $departmentId = null,
        ?int $technologyId = null,
        array $allowedTechnologyIds = [],
        bool $isRestricted = false
    ): array {
        $allowedTechnologyIds = array_values(array_unique(array_filter(array_map('intval', $allowedTechnologyIds))));
        if ($isRestricted && !$allowedTechnologyIds) return [];

        $sections = [];
        foreach ($classSections as $row) {
            $section = trim((string)($row['section'] ?? ''));
            $rowClass = trim((string)($row['class_name'] ?? ''));
            $rowDepartmentId = (int)($row['department_id'] ?? 0);
            $rowTechnologyId = (int)($row['technology_id'] ?? 0);

            if ($section === '' || ($className !== '' && strcasecmp($rowClass, $className) !== 0)) continue;
            if ($departmentId && $rowDepartmentId !== $departmentId) continue;
            if ($technologyId && $rowTechnologyId !== $technologyId) continue;
            if ($isRestricted && $rowTechnologyId > 0 && !in_array($rowTechnologyId, $allowedTechnologyIds, true)) continue;

            $sections[strtolower($section)] = $section;
        }

        natcasesort($sections);
        return array_values($sections);
    }

    public function resolveSectionForWrite(string $className, string $section): array {
        $section = trim($section);
        $configured = $this->getActiveSections($className);

        if (!$configured && $section !== '') {
            return ['valid' => true, 'section' => $section, 'available_sections' => []];
        }

        foreach ($configured as $allowed) {
            if (strcasecmp($allowed, $section) === 0) {
                return ['valid' => true, 'section' => $allowed, 'available_sections' => $configured];
            }
        }

        $available = $configured ? implode(', ', $configured) : 'none configured';
        return [
            'valid' => false,
            'message' => "Select a valid active section for {$className}. Available: {$available}.",
            'available_sections' => $configured,
        ];
    }

    /** Resolve a submitted class name or registered alias to an active canonical record. */
    public function resolveForWrite(string $className): array {
        $className = substr(trim($className), 0, 50);
        if ($className === '') {
            return ['valid' => false, 'message' => 'Select a class.'];
        }

        $classes = $this->getActiveClasses();
        if (!$classes) {
            return ['valid' => false, 'message' => 'Configure an active class in Classes & Sections before saving academic records.'];
        }

        foreach ($classes as $class) {
            if (strcasecmp((string)$class['class_name'], $className) === 0) {
                return [
                    'valid' => true,
                    'class_name' => (string)$class['class_name'],
                    'academic_class_id' => (int)$class['id'],
                ];
            }
        }

        $aliasTable = $this->conn->query("SHOW TABLES LIKE 'academic_class_aliases'");
        if ($aliasTable && $aliasTable->num_rows > 0) {
            $aliasStmt = $this->conn->prepare("
                SELECT ac.id, ac.class_name
                FROM academic_class_aliases alias
                JOIN academic_classes ac
                  ON ac.institution_id = alias.institution_id
                 AND ac.id = alias.academic_class_id
                 AND ac.is_active = 1
                WHERE alias.institution_id = ? AND alias.alias_name = ?
                LIMIT 1
            ");
            if ($aliasStmt) {
                $aliasStmt->bind_param('is', $this->institutionId, $className);
                $aliasStmt->execute();
                $alias = $aliasStmt->get_result()->fetch_assoc();
                $aliasStmt->close();
                if ($alias) {
                    return [
                        'valid' => true,
                        'class_name' => (string)$alias['class_name'],
                        'academic_class_id' => (int)$alias['id'],
                    ];
                }
            }
        }

        return ['valid' => false, 'message' => 'Select a valid active class from Classes & Sections.'];
    }
}
