<?php

final class AlumniService
{
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId)
    {
        if ($institutionId <= 0) {
            throw new InvalidArgumentException('A valid institution is required.');
        }
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    public function getDirectory(array $filters, array $userTechIds = [], bool $isRestrictedRole = false): array
    {
        if ($isRestrictedRole && !$userTechIds) {
            return $this->emptyResult($filters);
        }

        [$where, $types, $params] = $this->buildFilters($filters, $userTechIds, $isRestrictedRole);
        $base = $this->baseQuery();

        $baseParams = [$this->institutionId, $this->institutionId];
        $summaryStmt = $this->conn->prepare("SELECT
                    COUNT(*) AS total,
                    SUM(entry_route = 'direct_2nd_year') AS direct_entry,
                    SUM(current_relationship = 'current_student') AS readmitted,
                    SUM(data_quality = 'needs_review') AS needs_review
                FROM ({$base}) alumni {$where}");
        $this->bind($summaryStmt, 'ii' . $types, array_merge($baseParams, $params));
        $summaryStmt->execute();
        $summary = $summaryStmt->get_result()->fetch_assoc() ?: [];
        $summaryStmt->close();
        $total = (int)($summary['total'] ?? 0);

        $showAll = ($filters['limit'] ?? 24) === 'all';
        $limit = $showAll ? max(1, $total) : (int)($filters['limit'] ?? 24);
        if (!$showAll && !in_array($limit, [12, 24, 48, 96], true)) {
            $limit = 24;
        }
        $page = $showAll ? 1 : max(1, (int)($filters['page'] ?? 1));
        $totalPages = $showAll ? 1 : max(1, (int)ceil($total / $limit));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $limit;

        $sql = "SELECT * FROM ({$base}) alumni {$where}
                ORDER BY completion_date DESC, award_id DESC, student_name ASC
                LIMIT ? OFFSET ?";
        $stmt = $this->conn->prepare($sql);
        $pageParams = array_merge($baseParams, $params, [$limit, $offset]);
        $this->bind($stmt, 'ii' . $types . 'ii', $pageParams);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($rows as &$row) {
            $classes = array_filter(array_map('trim', explode('||', (string)($row['attended_classes'] ?? ''))));
            $row['attended_classes'] = implode(' → ', array_values(array_unique($classes)));
            $row['award_id'] = (int)$row['award_id'];
            $row['student_id'] = (int)$row['student_id'];
            $row['technology_id'] = $row['technology_id'] !== null ? (int)$row['technology_id'] : null;
            $row['graduation_year'] = !empty($row['completion_date']) ? substr((string)$row['completion_date'], 0, 4) : '';
        }
        unset($row);

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
            'limit' => $showAll ? 'all' : $limit,
            'offset' => $offset,
            'kpis' => [
                'total' => $total,
                'direct_entry' => (int)($summary['direct_entry'] ?? 0),
                'readmitted' => (int)($summary['readmitted'] ?? 0),
                'needs_review' => (int)($summary['needs_review'] ?? 0),
            ],
        ];
    }

    public function getFilterOptions(array $userTechIds = [], bool $isRestrictedRole = false): array
    {
        if ($isRestrictedRole && !$userTechIds) {
            return ['years' => [], 'technologies' => [], 'departments' => [], 'classes' => [], 'sessions' => []];
        }

        $techWhere = '';
        $types = 'i';
        $params = [$this->institutionId];
        if ($isRestrictedRole) {
            $techWhere = ' AND t.id IN (' . implode(',', array_fill(0, count($userTechIds), '?')) . ')';
            $types .= str_repeat('i', count($userTechIds));
            $params = array_merge($params, array_map('intval', $userTechIds));
        }
        $techStmt = $this->conn->prepare("SELECT t.id, t.name, d.id AS department_id, d.name AS department_name
            FROM technologies t JOIN departments d ON d.id = t.dept_id
            WHERE d.institution_id = ? {$techWhere} ORDER BY d.name, t.name");
        $this->bind($techStmt, $types, $params);
        $techStmt->execute();
        $technologies = $techStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $techStmt->close();

        $scope = $isRestrictedRole
            ? ' WHERE technology_id IN (' . implode(',', array_fill(0, count($userTechIds), '?')) . ')'
            : '';
        $scopeTypes = 'ii' . ($isRestrictedRole ? str_repeat('i', count($userTechIds)) : '');
        $scopeParams = array_merge([$this->institutionId, $this->institutionId], $isRestrictedRole ? array_map('intval', $userTechIds) : []);
        $base = $this->filterOptionsBaseQuery();
        $optionStmt = $this->conn->prepare("SELECT
                GROUP_CONCAT(DISTINCT YEAR(completion_date) ORDER BY YEAR(completion_date) DESC) AS years,
                GROUP_CONCAT(DISTINCT final_class ORDER BY final_class SEPARATOR '||') AS classes,
                GROUP_CONCAT(DISTINCT academic_session_id, ':', session_name ORDER BY academic_session_id DESC SEPARATOR '||') AS sessions
            FROM ({$base}) alumni {$scope}");
        $this->bind($optionStmt, $scopeTypes, $scopeParams);
        $optionStmt->execute();
        $options = $optionStmt->get_result()->fetch_assoc() ?: [];
        $optionStmt->close();

        $departments = [];
        foreach ($technologies as $technology) {
            $departments[(int)$technology['department_id']] = [
                'id' => (int)$technology['department_id'],
                'name' => $technology['department_name'],
            ];
        }

        $sessions = [];
        foreach (array_filter(explode('||', (string)($options['sessions'] ?? ''))) as $encoded) {
            [$id, $name] = array_pad(explode(':', $encoded, 2), 2, '');
            if ((int)$id > 0) $sessions[] = ['id' => (int)$id, 'name' => $name];
        }

        return [
            'years' => array_values(array_filter(explode(',', (string)($options['years'] ?? '')))),
            'technologies' => $technologies,
            'departments' => array_values($departments),
            'classes' => array_values(array_filter(explode('||', (string)($options['classes'] ?? '')))),
            'sessions' => $sessions,
        ];
    }

    private function baseQuery(): string
    {
        return "
            SELECT
                ca.id AS award_id, s.id AS student_id, s.name AS student_name,
                s.student_image, s.email, s.phone, s.gender, s.username,
                ca.roll_number AS final_roll_no, ca.department_id, ca.technology_id,
                d.name AS department_name, t.name AS technology_name,
                ca.class_name AS final_class, ca.section AS final_section,
                ca.academic_session_id, ses.name AS session_name, ca.shift,
                COALESCE((SELECT first_sa.admission_type FROM student_admissions first_sa
                    WHERE first_sa.institution_id = ca.institution_id AND first_sa.student_id = ca.student_id
                    ORDER BY first_sa.admission_date, first_sa.id LIMIT 1), ca.admission_type) AS entry_route,
                COALESCE(ch.effective_date, DATE(ca.updated_at)) AS completion_date,
                CASE WHEN ch.id IS NULL THEN 'needs_review' ELSE 'verified' END AS data_quality,
                (SELECT GROUP_CONCAT(hist.class_name ORDER BY hist.admission_date, hist.id SEPARATOR '||')
                    FROM student_admissions hist WHERE hist.institution_id = ca.institution_id AND hist.student_id = ca.student_id) AS attended_classes,
                CASE WHEN EXISTS (SELECT 1 FROM student_admissions current_sa
                    WHERE current_sa.institution_id = ca.institution_id AND current_sa.student_id = ca.student_id
                      AND current_sa.status = 'active' AND current_sa.id > ca.id)
                    THEN 'current_student' ELSE 'alumni_only' END AS current_relationship
            FROM student_admission_status_history ch
            JOIN student_admissions ca ON ca.id = ch.admission_id AND ca.institution_id = ch.institution_id
            JOIN students s ON s.id = ca.student_id AND s.institution_id = ca.institution_id
            LEFT JOIN departments d ON d.id = ca.department_id AND d.institution_id = ca.institution_id
            LEFT JOIN technologies t ON t.id = ca.technology_id AND t.dept_id = d.id
            LEFT JOIN academic_sessions ses ON ses.id = ca.academic_session_id AND ses.institution_id = ca.institution_id
            WHERE ch.institution_id = ? AND ch.action_type = 'complete'
              AND ch.id = (SELECT ch2.id FROM student_admission_status_history ch2
                  WHERE ch2.institution_id = ch.institution_id AND ch2.admission_id = ch.admission_id AND ch2.action_type = 'complete'
                  ORDER BY ch2.effective_date DESC, ch2.id DESC LIMIT 1)
            UNION ALL
            SELECT
                0 AS award_id, s.id AS student_id, s.name AS student_name,
                s.student_image, s.email, s.phone, s.gender, s.username,
                COALESCE(ca.roll_number, s.roll_no) AS final_roll_no,
                COALESCE(ca.department_id, s.department_id) AS department_id,
                COALESCE(ca.technology_id, s.technology_id) AS technology_id,
                d.name AS department_name, t.name AS technology_name,
                COALESCE(ca.class_name, s.class_name) AS final_class,
                COALESCE(ca.section, s.section) AS final_section,
                COALESCE(ca.academic_session_id, s.session_id) AS academic_session_id,
                ses.name AS session_name, COALESCE(ca.shift, s.shift) AS shift,
                COALESCE((SELECT first_sa.admission_type FROM student_admissions first_sa
                    WHERE first_sa.institution_id = s.institution_id AND first_sa.student_id = s.id
                    ORDER BY first_sa.admission_date, first_sa.id LIMIT 1), s.admission_type) AS entry_route,
                COALESCE(DATE(ph.promotion_date), DATE(ca.updated_at)) AS completion_date,
                'needs_review' AS data_quality,
                COALESCE((SELECT GROUP_CONCAT(hist.class_name ORDER BY hist.admission_date, hist.id SEPARATOR '||')
                    FROM student_admissions hist WHERE hist.institution_id = s.institution_id AND hist.student_id = s.id), s.class_name) AS attended_classes,
                CASE WHEN s.status = 'active' THEN 'current_student' ELSE 'alumni_only' END AS current_relationship
            FROM students s
            LEFT JOIN student_admissions ca ON ca.id = (
                SELECT ca2.id FROM student_admissions ca2
                WHERE ca2.institution_id = s.institution_id AND ca2.student_id = s.id AND ca2.status = 'completed'
                ORDER BY ca2.academic_session_id DESC, ca2.id DESC LIMIT 1)
            LEFT JOIN student_promotion_history ph ON ph.id = (
                SELECT ph2.id FROM student_promotion_history ph2
                WHERE ph2.institution_id = s.institution_id AND ph2.student_id = s.id AND ph2.action_type = 'graduate'
                ORDER BY ph2.promotion_date DESC, ph2.id DESC LIMIT 1)
            LEFT JOIN departments d ON d.id = COALESCE(ca.department_id, s.department_id) AND d.institution_id = s.institution_id
            LEFT JOIN technologies t ON t.id = COALESCE(ca.technology_id, s.technology_id) AND t.dept_id = d.id
            LEFT JOIN academic_sessions ses ON ses.id = COALESCE(ca.academic_session_id, s.session_id) AND ses.institution_id = s.institution_id
            WHERE s.institution_id = ? AND (s.status = 'graduated' OR ph.id IS NOT NULL)
              AND NOT EXISTS (SELECT 1 FROM student_admission_status_history done
                  WHERE done.institution_id = s.institution_id AND done.student_id = s.id AND done.action_type = 'complete')
        ";
    }

    private function filterOptionsBaseQuery(): string
    {
        return "
            SELECT ca.technology_id, ca.class_name AS final_class,
                ca.academic_session_id, ses.name AS session_name,
                COALESCE(ch.effective_date, DATE(ca.updated_at)) AS completion_date
            FROM student_admission_status_history ch
            JOIN student_admissions ca ON ca.id = ch.admission_id AND ca.institution_id = ch.institution_id
            LEFT JOIN academic_sessions ses ON ses.id = ca.academic_session_id AND ses.institution_id = ca.institution_id
            WHERE ch.institution_id = ? AND ch.action_type = 'complete'
              AND ch.id = (SELECT ch2.id FROM student_admission_status_history ch2
                  WHERE ch2.institution_id = ch.institution_id AND ch2.admission_id = ch.admission_id AND ch2.action_type = 'complete'
                  ORDER BY ch2.effective_date DESC, ch2.id DESC LIMIT 1)
            UNION ALL
            SELECT COALESCE(ca.technology_id, s.technology_id) AS technology_id,
                COALESCE(ca.class_name, s.class_name) AS final_class,
                COALESCE(ca.academic_session_id, s.session_id) AS academic_session_id,
                ses.name AS session_name,
                COALESCE(DATE(ph.promotion_date), DATE(ca.updated_at)) AS completion_date
            FROM students s
            LEFT JOIN student_admissions ca ON ca.id = (
                SELECT ca2.id FROM student_admissions ca2
                WHERE ca2.institution_id = s.institution_id AND ca2.student_id = s.id AND ca2.status = 'completed'
                ORDER BY ca2.academic_session_id DESC, ca2.id DESC LIMIT 1)
            LEFT JOIN student_promotion_history ph ON ph.id = (
                SELECT ph2.id FROM student_promotion_history ph2
                WHERE ph2.institution_id = s.institution_id AND ph2.student_id = s.id AND ph2.action_type = 'graduate'
                ORDER BY ph2.promotion_date DESC, ph2.id DESC LIMIT 1)
            LEFT JOIN academic_sessions ses ON ses.id = COALESCE(ca.academic_session_id, s.session_id) AND ses.institution_id = s.institution_id
            WHERE s.institution_id = ? AND (s.status = 'graduated' OR ph.id IS NOT NULL)
              AND NOT EXISTS (SELECT 1 FROM student_admission_status_history done
                  WHERE done.institution_id = s.institution_id AND done.student_id = s.id AND done.action_type = 'complete')
        ";
    }

    private function buildFilters(array $filters, array $userTechIds, bool $isRestrictedRole): array
    {
        $clauses = [];
        $types = '';
        $params = [];
        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $clauses[] = '(student_name LIKE ? OR final_roll_no LIKE ? OR username LIKE ?)';
            array_push($params, $like, $like, $like);
            $types .= 'sss';
        }
        $map = [
            'year' => ['YEAR(completion_date)', 'i'],
            'technology' => ['technology_id', 'i'],
            'department' => ['department_id', 'i'],
            'class' => ['final_class', 's'],
            'session' => ['academic_session_id', 'i'],
            'entry_route' => ['entry_route', 's'],
            'shift' => ['shift', 's'],
            'gender' => ['gender', 's'],
            'relationship' => ['current_relationship', 's'],
            'quality' => ['data_quality', 's'],
        ];
        foreach ($map as $key => [$column, $type]) {
            $value = trim((string)($filters[$key] ?? ''));
            if ($value !== '' && $value !== 'all') {
                $clauses[] = "{$column} = ?";
                $params[] = $type === 'i' ? (int)$value : $value;
                $types .= $type;
            }
        }
        if ($isRestrictedRole) {
            $clauses[] = 'technology_id IN (' . implode(',', array_fill(0, count($userTechIds), '?')) . ')';
            foreach ($userTechIds as $technologyId) {
                $params[] = (int)$technologyId;
                $types .= 'i';
            }
        }
        return [$clauses ? 'WHERE ' . implode(' AND ', $clauses) : '', $types, $params];
    }

    private function bind(mysqli_stmt $stmt, string $types, array $params): void
    {
        if ($types !== '') $stmt->bind_param($types, ...$params);
    }

    private function emptyResult(array $filters): array
    {
        return ['rows' => [], 'total' => 0, 'page' => 1, 'totalPages' => 1,
            'limit' => $filters['limit'] ?? 24, 'offset' => 0,
            'kpis' => ['total' => 0, 'direct_entry' => 0, 'readmitted' => 0, 'needs_review' => 0]];
    }
}
