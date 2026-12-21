<?php
/**
 * ScholarAIMS - Configurable Grading Engine
 */

class GradingEngine {
    private static array $tableExistsCache = [];

    private static function tableExists(mysqli $conn, string $table): bool {
        if (isset(self::$tableExistsCache[$table])) {
            return self::$tableExistsCache[$table];
        }
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1");
        if (!$stmt) {
            return self::$tableExistsCache[$table] = false;
        }
        $stmt->bind_param("s", $table);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return self::$tableExistsCache[$table] = $exists;
    }
    
    /**
     * Fetch all raw academic data for a student and compute the canonical average and coverage.
     */
    public static function computeAcademicMetrics(mysqli $conn, int $studentId, int $institutionId, int $sessionId): array {
        // 1. Fetch active grading scheme mapping for this student
        // Simplified fallback: if student has no specific class/subject scheme, fallback to session global
        $schemeId = self::resolveScheme($conn, $studentId, $institutionId, $sessionId);
        if (!$schemeId) {
            return ['academic_average' => 0.0, 'assessment_coverage' => 0.0, 'categories' => []];
        }

        // 2. Fetch configured categories and weights
        $categories = [];
        $catStmt = $conn->prepare("SELECT id, name, weight_percentage, aggregation_method FROM grading_categories WHERE scheme_id = ?");
        $catStmt->bind_param("i", $schemeId);
        $catStmt->execute();
        $res = $catStmt->get_result();
        while ($c = $res->fetch_assoc()) {
            $c['weight_percentage'] = floatval($c['weight_percentage']);
            $c['events'] = [];
            $categories[$c['id']] = $c;
        }
        $catStmt->close();

        // 3. Fetch all marks (Performance table, Quizzes, Homework)
        // A. Performance records
        $pStmt = $conn->prepare("SELECT p.assessment_event_id, p.category_id, p.marks, p.max_marks
                                 FROM performance p
                                 JOIN assessment_events ae ON p.assessment_event_id = ae.id AND ae.institution_id = p.institution_id
                                 WHERE p.student_id = ? AND p.institution_id = ? AND ae.academic_session_id = ? AND p.category_id IS NOT NULL");
        $pStmt->bind_param("iii", $studentId, $institutionId, $sessionId);
        $pStmt->execute();
        $pRes = $pStmt->get_result();
        while ($row = $pRes->fetch_assoc()) {
            if (isset($categories[$row['category_id']])) {
                $categories[$row['category_id']]['events'][] = [
                    'obtained' => floatval($row['marks']),
                    'max' => floatval($row['max_marks'])
                ];
            }
        }
        $pStmt->close();

        // B. Quizzes (Mapped to assessment events)
        $qStmt = $conn->prepare("SELECT q.assessment_event_id, ae.category_id, qa.score as marks, ae.max_marks 
                                 FROM quiz_attempts qa 
                                 JOIN quizzes q ON qa.quiz_id = q.id 
                                 JOIN assessment_events ae ON q.assessment_event_id = ae.id
                                 WHERE qa.student_id = ?
                                   AND q.institution_id = ?
                                   AND ae.institution_id = q.institution_id
                                   AND ae.academic_session_id = ?
                                   AND q.assessment_event_id IS NOT NULL
                                   AND qa.status = 'completed'
                                   AND COALESCE(qa.completion_reason, 'manual') <> 'disqualified'");
        $qStmt->bind_param("iii", $studentId, $institutionId, $sessionId);
        $qStmt->execute();
        $qRes = $qStmt->get_result();
        while ($row = $qRes->fetch_assoc()) {
            if (isset($categories[$row['category_id']])) {
                $categories[$row['category_id']]['events'][] = [
                    'obtained' => floatval($row['marks']),
                    'max' => floatval($row['max_marks'])
                ];
            }
        }
        $qStmt->close();

        // C. Homework (Mapped, ignoring null grades)
        $hStmt = $conn->prepare("SELECT h.assessment_event_id, ae.category_id, hs.grade as marks, ae.max_marks 
                                 FROM homework_submissions hs 
                                 JOIN homework h ON hs.homework_id = h.id 
                                 JOIN assessment_events ae ON h.assessment_event_id = ae.id
                                 WHERE hs.student_id = ? AND h.institution_id = ? AND h.session_id = ?
                                   AND ae.institution_id = h.institution_id AND ae.academic_session_id = h.session_id
                                   AND h.assessment_event_id IS NOT NULL AND hs.grade IS NOT NULL");
        $hStmt->bind_param("iii", $studentId, $institutionId, $sessionId);
        $hStmt->execute();
        $hRes = $hStmt->get_result();
        while ($row = $hRes->fetch_assoc()) {
            if (isset($categories[$row['category_id']]) && is_numeric($row['marks'])) {
                $categories[$row['category_id']]['events'][] = [
                    'obtained' => floatval($row['marks']),
                    'max' => floatval($row['max_marks'])
                ];
            }
        }
        $hStmt->close();

        // 4. Compute Metrics
        $totalEarnedWeightedPoints = 0.0;
        $totalCoverage = 0.0;

        foreach ($categories as $cid => &$cat) {
            if (count($cat['events']) > 0) {
                // Determine Category Average
                $catPercentage = 0.0;
                
                if ($cat['aggregation_method'] === 'Marks-Weighted Average') {
                    $sumObtained = 0.0;
                    $sumMax = 0.0;
                    foreach ($cat['events'] as $e) {
                        $sumObtained += $e['obtained'];
                        $sumMax += $e['max'];
                    }
                    $catPercentage = ($sumMax > 0) ? ($sumObtained / $sumMax) * 100 : 0;
                } else {
                    // Simple Average
                    $sumPercentages = 0.0;
                    foreach ($cat['events'] as $e) {
                        $sumPercentages += ($e['max'] > 0) ? ($e['obtained'] / $e['max']) * 100 : 0;
                    }
                    $catPercentage = $sumPercentages / count($cat['events']);
                }

                $cat['calculated_percentage'] = $catPercentage;
                $weightedContribution = ($catPercentage / 100) * $cat['weight_percentage'];
                $cat['earned_weight'] = $weightedContribution;

                $totalEarnedWeightedPoints += $weightedContribution;
                $totalCoverage += $cat['weight_percentage'];
            } else {
                $cat['calculated_percentage'] = null;
                $cat['earned_weight'] = 0.0;
            }
        }

        $academicAverage = ($totalCoverage > 0) ? ($totalEarnedWeightedPoints / $totalCoverage) * 100 : 0.0;

        return [
            'academic_average' => round($academicAverage, 2),
            'assessment_coverage' => round($totalCoverage, 2),
            'earned_points' => round($totalEarnedWeightedPoints, 2),
            'categories' => $categories
        ];
    }

    public static function computeBulkAcademicMetrics(mysqli $conn, array $studentIds, int $institutionId, int $sessionId): array {
        if (empty($studentIds)) return [];

        $metrics = [];
        foreach ($studentIds as $sid) {
            $metrics[$sid] = ['academic_average' => 0.0, 'assessment_coverage' => 0.0, 'earned_points' => 0.0, 'categories' => []];
        }

        // Group students by their resolved grading scheme to handle mixed cohorts properly
        $studentsByScheme = [];
        foreach ($studentIds as $sid) {
            $sid = (int)$sid;
            $schemeId = self::resolveScheme($conn, $sid, $institutionId, $sessionId);
            if ($schemeId) {
                $studentsByScheme[$schemeId][] = $sid;
            }
        }

        if (empty($studentsByScheme)) return $metrics;

        foreach ($studentsByScheme as $schemeId => $cohortIds) {
            $idList = implode(',', array_map('intval', $cohortIds));

            // Fetch categories
            $categoriesTemplate = [];
            $catStmt = $conn->prepare("SELECT id, name, weight_percentage, aggregation_method FROM grading_categories WHERE scheme_id = ?");
            $catStmt->bind_param("i", $schemeId);
            $catStmt->execute();
            $res = $catStmt->get_result();
            while ($c = $res->fetch_assoc()) {
                $c['weight_percentage'] = floatval($c['weight_percentage']);
                $c['events'] = [];
                $categoriesTemplate[$c['id']] = $c;
            }
            $catStmt->close();
            if (empty($categoriesTemplate)) continue;
            $categoryIdList = implode(',', array_map('intval', array_keys($categoriesTemplate)));

            // Initialize student specific categories
            $studentCategories = [];
            foreach ($cohortIds as $sid) {
                $studentCategories[$sid] = $categoriesTemplate;
            }

            // Fetch bulk performance
            $q = "SELECT p.student_id, p.assessment_event_id, p.category_id, p.marks, p.max_marks
                  FROM performance p
                  JOIN assessment_events ae ON p.assessment_event_id = ae.id AND ae.institution_id = p.institution_id
                  WHERE p.institution_id = " . intval($institutionId) . "
                    AND ae.academic_session_id = " . intval($sessionId) . "
                    AND p.student_id IN ($idList)
                    AND p.category_id IN ($categoryIdList)";
            $res = $conn->query($q);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $sid = $row['student_id'];
                    $cid = $row['category_id'];
                    if (isset($studentCategories[$sid][$cid])) {
                        $studentCategories[$sid][$cid]['events'][] = ['obtained' => floatval($row['marks']), 'max' => floatval($row['max_marks'])];
                    }
                }
            }

            // Fetch bulk quizzes
            $q = "SELECT qa.student_id, q.assessment_event_id, ae.category_id, qa.score as marks, ae.max_marks
                  FROM quiz_attempts qa
                  JOIN quizzes q ON qa.quiz_id = q.id
                  JOIN assessment_events ae ON q.assessment_event_id = ae.id
                  WHERE q.institution_id = " . intval($institutionId) . "
                    AND ae.academic_session_id = " . intval($sessionId) . "
                    AND qa.student_id IN ($idList)
                    AND q.assessment_event_id IS NOT NULL
                    AND ae.institution_id = q.institution_id
                    AND qa.status = 'completed'
                    AND COALESCE(qa.completion_reason, 'manual') <> 'disqualified'
                    AND ae.category_id IN ($categoryIdList)";
            $res = $conn->query($q);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $sid = $row['student_id'];
                    $cid = $row['category_id'];
                    if (isset($studentCategories[$sid][$cid])) {
                        $studentCategories[$sid][$cid]['events'][] = ['obtained' => floatval($row['marks']), 'max' => floatval($row['max_marks'])];
                    }
                }
            }

            // Fetch bulk homework
            $q = "SELECT hs.student_id, h.assessment_event_id, ae.category_id, hs.grade as marks, ae.max_marks
                  FROM homework_submissions hs
                  JOIN homework h ON hs.homework_id = h.id
                  JOIN assessment_events ae ON h.assessment_event_id = ae.id
                  WHERE h.institution_id = " . intval($institutionId) . "
                    AND h.session_id = " . intval($sessionId) . "
                    AND hs.student_id IN ($idList)
                    AND h.assessment_event_id IS NOT NULL
                    AND hs.grade IS NOT NULL
                    AND ae.institution_id = h.institution_id
                    AND ae.academic_session_id = h.session_id
                    AND ae.category_id IN ($categoryIdList)";
            $res = $conn->query($q);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $sid = $row['student_id'];
                    $cid = $row['category_id'];
                    if (isset($studentCategories[$sid][$cid]) && is_numeric($row['marks'])) {
                        $studentCategories[$sid][$cid]['events'][] = ['obtained' => floatval($row['marks']), 'max' => floatval($row['max_marks'])];
                    }
                }
            }

            // Compute for each student in this cohort
            foreach ($cohortIds as $sid) {
                $totalEarnedWeightedPoints = 0.0;
                $totalCoverage = 0.0;

                foreach ($studentCategories[$sid] as $cid => &$cat) {
                    if (count($cat['events']) > 0) {
                        $catPercentage = 0.0;
                        if ($cat['aggregation_method'] === 'Marks-Weighted Average') {
                            $sumObtained = 0.0;
                            $sumMax = 0.0;
                            foreach ($cat['events'] as $e) { $sumObtained += $e['obtained']; $sumMax += $e['max']; }
                            $catPercentage = ($sumMax > 0) ? ($sumObtained / $sumMax) * 100 : 0;
                        } else {
                            $sumPercentages = 0.0;
                            foreach ($cat['events'] as $e) { $sumPercentages += ($e['max'] > 0) ? ($e['obtained'] / $e['max']) * 100 : 0; }
                            $catPercentage = $sumPercentages / count($cat['events']);
                        }

                        $cat['calculated_percentage'] = $catPercentage;
                        $weightedContribution = ($catPercentage / 100) * $cat['weight_percentage'];
                        $cat['earned_weight'] = $weightedContribution;

                        $totalEarnedWeightedPoints += $weightedContribution;
                        $totalCoverage += $cat['weight_percentage'];
                    } else {
                        $cat['calculated_percentage'] = null;
                        $cat['earned_weight'] = 0.0;
                    }
                }
                unset($cat);

                $academicAverage = ($totalCoverage > 0) ? ($totalEarnedWeightedPoints / $totalCoverage) * 100 : 0.0;

                $metrics[$sid] = [
                    'academic_average' => round($academicAverage, 2),
                    'assessment_coverage' => round($totalCoverage, 2),
                    'earned_points' => round($totalEarnedWeightedPoints, 2),
                    'categories' => $studentCategories[$sid]
                ];
            }
        }

        return $metrics;
    }

    public static function computeBulkSubjectMetrics(mysqli $conn, array $studentIds, int $institutionId, int $sessionId): array {
        if (empty($studentIds)) return [];

        $metrics = [];
        foreach ($studentIds as $sid) {
            $metrics[$sid] = [];
        }

        // Group students by their resolved grading scheme to handle mixed cohorts properly
        $studentsByScheme = [];
        foreach ($studentIds as $sid) {
            $sid = (int)$sid;
            $schemeId = self::resolveScheme($conn, $sid, $institutionId, $sessionId);
            if ($schemeId) {
                $studentsByScheme[$schemeId][] = $sid;
            }
        }

        if (empty($studentsByScheme)) return $metrics;

        foreach ($studentsByScheme as $schemeId => $cohortIds) {
            $idList = implode(',', array_map('intval', $cohortIds));

            $categoriesTemplate = [];
            $catStmt = $conn->prepare("SELECT id, name, weight_percentage, aggregation_method FROM grading_categories WHERE scheme_id = ?");
            $catStmt->bind_param("i", $schemeId);
            $catStmt->execute();
            $res = $catStmt->get_result();
            while ($c = $res->fetch_assoc()) {
                $c['weight_percentage'] = floatval($c['weight_percentage']);
                $c['events'] = [];
                $categoriesTemplate[$c['id']] = $c;
            }
            $catStmt->close();
            if (empty($categoriesTemplate)) continue;
            $categoryIdList = implode(',', array_map('intval', array_keys($categoriesTemplate)));

            $studentSubjectCategories = [];

            // Fetch bulk performance
            $q = "SELECT p.student_id, p.subject_id, p.assessment_event_id, p.category_id, p.marks, p.max_marks
                  FROM performance p
                  JOIN assessment_events ae ON p.assessment_event_id = ae.id AND ae.institution_id = p.institution_id
                  WHERE p.institution_id = " . intval($institutionId) . "
                    AND ae.academic_session_id = " . intval($sessionId) . "
                    AND p.student_id IN ($idList)
                    AND p.category_id IN ($categoryIdList)
                    AND p.subject_id IS NOT NULL";
            $res = $conn->query($q);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $sid = $row['student_id'];
                    $sub = $row['subject_id'];
                    $cid = $row['category_id'];

                    if (!isset($studentSubjectCategories[$sid])) $studentSubjectCategories[$sid] = [];
                    if (!isset($studentSubjectCategories[$sid][$sub])) $studentSubjectCategories[$sid][$sub] = $categoriesTemplate;

                    if (isset($studentSubjectCategories[$sid][$sub][$cid])) {
                        $studentSubjectCategories[$sid][$sub][$cid]['events'][] = ['obtained' => floatval($row['marks']), 'max' => floatval($row['max_marks'])];
                    }
                }
            }

            // Fetch bulk quizzes
            $q = "SELECT qa.student_id, q.subject_id, q.assessment_event_id, ae.category_id, qa.score as marks, ae.max_marks
                  FROM quiz_attempts qa
                  JOIN quizzes q ON qa.quiz_id = q.id
                  JOIN assessment_events ae ON q.assessment_event_id = ae.id
                  WHERE q.institution_id = " . intval($institutionId) . "
                    AND ae.academic_session_id = " . intval($sessionId) . "
                    AND qa.student_id IN ($idList)
                    AND q.assessment_event_id IS NOT NULL
                    AND q.subject_id IS NOT NULL
                    AND ae.institution_id = q.institution_id
                    AND qa.status = 'completed'
                    AND COALESCE(qa.completion_reason, 'manual') <> 'disqualified'
                    AND ae.category_id IN ($categoryIdList)";
            $res = $conn->query($q);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $sid = $row['student_id'];
                    $sub = $row['subject_id'];
                    $cid = $row['category_id'];

                    if (!isset($studentSubjectCategories[$sid])) $studentSubjectCategories[$sid] = [];
                    if (!isset($studentSubjectCategories[$sid][$sub])) $studentSubjectCategories[$sid][$sub] = $categoriesTemplate;

                    if (isset($studentSubjectCategories[$sid][$sub][$cid])) {
                        $studentSubjectCategories[$sid][$sub][$cid]['events'][] = ['obtained' => floatval($row['marks']), 'max' => floatval($row['max_marks'])];
                    }
                }
            }

            // Fetch bulk homework
            $q = "SELECT hs.student_id, h.subject_id, h.assessment_event_id, ae.category_id, hs.grade as marks, ae.max_marks
                  FROM homework_submissions hs
                  JOIN homework h ON hs.homework_id = h.id
                  JOIN assessment_events ae ON h.assessment_event_id = ae.id
                  WHERE h.institution_id = " . intval($institutionId) . "
                    AND h.session_id = " . intval($sessionId) . "
                    AND hs.student_id IN ($idList)
                    AND h.assessment_event_id IS NOT NULL
                    AND h.subject_id IS NOT NULL
                    AND hs.grade IS NOT NULL
                    AND ae.institution_id = h.institution_id
                    AND ae.academic_session_id = h.session_id
                    AND ae.category_id IN ($categoryIdList)";
            $res = $conn->query($q);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $sid = $row['student_id'];
                    $sub = $row['subject_id'];
                    $cid = $row['category_id'];

                    if (!isset($studentSubjectCategories[$sid])) $studentSubjectCategories[$sid] = [];
                    if (!isset($studentSubjectCategories[$sid][$sub])) $studentSubjectCategories[$sid][$sub] = $categoriesTemplate;

                    if (isset($studentSubjectCategories[$sid][$sub][$cid]) && is_numeric($row['marks'])) {
                        $studentSubjectCategories[$sid][$sub][$cid]['events'][] = ['obtained' => floatval($row['marks']), 'max' => floatval($row['max_marks'])];
                    }
                }
            }

            foreach ($cohortIds as $sid) {
                if (isset($studentSubjectCategories[$sid])) {
                    foreach ($studentSubjectCategories[$sid] as $sub => $categories) {
                        $totalEarnedWeightedPoints = 0.0;
                        $totalCoverage = 0.0;
                        $gradedAssessmentCount = 0;

                        foreach ($categories as $cid => &$cat) {
                            $evCount = count($cat['events']);
                            if ($evCount > 0) {
                                $gradedAssessmentCount += $evCount;
                                $catPercentage = 0.0;
                                if ($cat['aggregation_method'] === 'Marks-Weighted Average') {
                                    $sumObtained = 0.0;
                                    $sumMax = 0.0;
                                    foreach ($cat['events'] as $e) { $sumObtained += $e['obtained']; $sumMax += $e['max']; }
                                    $catPercentage = ($sumMax > 0) ? ($sumObtained / $sumMax) * 100 : 0;
                                } else {
                                    $sumPercentages = 0.0;
                                    foreach ($cat['events'] as $e) { $sumPercentages += ($e['max'] > 0) ? ($e['obtained'] / $e['max']) * 100 : 0; }
                                    $catPercentage = $sumPercentages / $evCount;
                                }

                                $cat['calculated_percentage'] = $catPercentage;
                                $weightedContribution = ($catPercentage / 100) * $cat['weight_percentage'];
                                $cat['earned_weight'] = $weightedContribution;

                                $totalEarnedWeightedPoints += $weightedContribution;
                                $totalCoverage += $cat['weight_percentage'];
                            } else {
                                $cat['calculated_percentage'] = null;
                                $cat['earned_weight'] = 0.0;
                            }
                        }
                        unset($cat);

                        $subjectAcademicAverage = ($totalCoverage > 0) ? ($totalEarnedWeightedPoints / $totalCoverage) * 100 : null;

                        $metrics[$sid][$sub] = [
                            'subject_academic_average' => $subjectAcademicAverage !== null ? round($subjectAcademicAverage, 2) : null,
                            'subject_coverage' => round($totalCoverage, 2),
                            'subject_weighted_contribution' => round($totalEarnedWeightedPoints, 2),
                            'graded_assessment_count' => $gradedAssessmentCount,
                            'evidence_status' => $totalCoverage > 0 ? ($totalCoverage >= 100 ? 'Complete' : 'Partial') : 'None',
                            'category_breakdown' => $categories
                        ];
                    }
                }
            }
        }

        return $metrics;
    }

    public static function resolveScheme(mysqli $conn, int $studentId, int $institutionId, int $sessionId): ?int {
        $studentClass = '';
        $studentTech = 0;

        // 1. If student ID provided, resolve their class and technology with strict tenant fail-closed scoping
        if ($studentId > 0) {
            if ($institutionId > 0) {
                if (self::tableExists($conn, 'student_admissions')) {
                    $s_stmt = $conn->prepare("
                        SELECT COALESCE(sa.class_name, s.class_name) AS class_name,
                               COALESCE(sa.technology_id, s.technology_id) AS technology_id,
                               COALESCE(sa.academic_session_id, s.session_id) AS session_id
                        FROM students s
                        LEFT JOIN student_admissions sa ON sa.id = (
                            SELECT sa2.id
                            FROM student_admissions sa2
                            WHERE sa2.student_id = s.id
                              AND sa2.institution_id = s.institution_id
                            ORDER BY (sa2.status = 'active') DESC,
                                     (sa2.academic_session_id = s.session_id) DESC,
                                     sa2.id DESC
                            LIMIT 1
                        )
                        WHERE s.id = ? AND s.institution_id = ?
                        LIMIT 1
                    ");
                } else {
                    $s_stmt = $conn->prepare("SELECT class_name, technology_id, session_id FROM students WHERE id = ? AND institution_id = ? LIMIT 1");
                }
                if ($s_stmt) {
                    $s_stmt->bind_param("ii", $studentId, $institutionId);
                    $s_stmt->execute();
                    $s_row = $s_stmt->get_result()->fetch_assoc();
                    $s_stmt->close();
                    if (!$s_row) {
                        return null; // Tenant mismatch or student not found -> fail-closed
                    }
                    $studentClass = trim((string)($s_row['class_name'] ?? ''));
                    $studentTech = (int)($s_row['technology_id'] ?? 0);
                    if ($sessionId <= 0 && !empty($s_row['session_id'])) {
                        $sessionId = (int)$s_row['session_id'];
                    }
                }
            } else {
                if (self::tableExists($conn, 'student_admissions')) {
                    $s_stmt = $conn->prepare("
                        SELECT COALESCE(sa.class_name, s.class_name) AS class_name,
                               COALESCE(sa.technology_id, s.technology_id) AS technology_id,
                               s.institution_id,
                               COALESCE(sa.academic_session_id, s.session_id) AS session_id
                        FROM students s
                        LEFT JOIN student_admissions sa ON sa.id = (
                            SELECT sa2.id
                            FROM student_admissions sa2
                            WHERE sa2.student_id = s.id
                              AND sa2.institution_id = s.institution_id
                            ORDER BY (sa2.status = 'active') DESC,
                                     (sa2.academic_session_id = s.session_id) DESC,
                                     sa2.id DESC
                            LIMIT 1
                        )
                        WHERE s.id = ?
                        LIMIT 1
                    ");
                } else {
                    $s_stmt = $conn->prepare("SELECT class_name, technology_id, institution_id, session_id FROM students WHERE id = ? LIMIT 1");
                }
                if ($s_stmt) {
                    $s_stmt->bind_param("i", $studentId);
                    $s_stmt->execute();
                    $s_row = $s_stmt->get_result()->fetch_assoc();
                    $s_stmt->close();
                    if (!$s_row) {
                        return null;
                    }
                    $studentClass = trim((string)($s_row['class_name'] ?? ''));
                    $studentTech = (int)($s_row['technology_id'] ?? 0);
                    $institutionId = (int)($s_row['institution_id'] ?? 0);
                    if ($sessionId <= 0 && !empty($s_row['session_id'])) {
                        $sessionId = (int)$s_row['session_id'];
                    }
                }
            }
        }

        return self::resolveAudienceScheme($conn,$institutionId,$sessionId,$studentClass,$studentTech);
    }

    public static function resolveAudienceScheme(mysqli $conn,int $institutionId,int $sessionId,string $studentClass,int $studentTech): ?int
    {
        // Query explicit scheme assignments prioritized by class, technology, and session scope
        if ($institutionId > 0) {
            $sql = "SELECT a.scheme_id,
                           (CASE
                               WHEN a.class_name = ? AND a.class_name != '' AND a.technology_id = ? AND a.technology_id > 0 THEN 4
                               WHEN a.class_name = ? AND a.class_name != '' AND (a.technology_id IS NULL OR a.technology_id = 0) THEN 3
                               WHEN (a.class_name IS NULL OR a.class_name = '') AND a.technology_id = ? AND a.technology_id > 0 THEN 2
                               WHEN (a.class_name IS NULL OR a.class_name = '') AND (a.technology_id IS NULL OR a.technology_id = 0) THEN 1
                               ELSE 0
                           END) AS priority
                    FROM grading_scheme_assignments a
                    JOIN grading_schemes s ON a.scheme_id = s.id
                    WHERE (a.academic_session_id = ? OR a.academic_session_id = -1)
                      AND s.institution_id = ?
                      AND s.status = 'Active'
                      AND (a.class_name IS NULL OR a.class_name = '' OR a.class_name = ?)
                      AND (a.technology_id IS NULL OR a.technology_id = 0 OR a.technology_id = ?)
                    ORDER BY priority DESC, a.id DESC
                    LIMIT 1";

            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param(
                    "sisiiisi",
                    $studentClass,
                    $studentTech,
                    $studentClass,
                    $studentTech,
                    $sessionId,
                    $institutionId,
                    $studentClass,
                    $studentTech
                );
                $stmt->execute();
                $res = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($res && !empty($res['scheme_id'])) {
                    return (int)$res['scheme_id'];
                }
            }

            // 3. Fallback to active institution scheme
            $stmt2 = $conn->prepare("SELECT id FROM grading_schemes WHERE institution_id = ? AND status = 'Active' ORDER BY id DESC LIMIT 1");
            if ($stmt2) {
                $stmt2->bind_param("i", $institutionId);
                $stmt2->execute();
                $res2 = $stmt2->get_result()->fetch_assoc();
                $stmt2->close();
                if ($res2 && !empty($res2['id'])) {
                    return (int)$res2['id'];
                }
            }
        }

        return null;
    }
}
