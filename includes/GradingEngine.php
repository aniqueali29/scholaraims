<?php
/**
 * ScholarAIMS - Configurable Grading Engine
 */

class GradingEngine {
    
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
        $pStmt = $conn->prepare("SELECT assessment_event_id, category_id, marks, max_marks FROM performance WHERE student_id = ? AND category_id IS NOT NULL");
        $pStmt->bind_param("i", $studentId);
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
                                 WHERE qa.student_id = ? AND q.assessment_event_id IS NOT NULL");
        $qStmt->bind_param("i", $studentId);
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
                                 WHERE hs.student_id = ? AND h.assessment_event_id IS NOT NULL AND hs.grade IS NOT NULL");
        $hStmt->bind_param("i", $studentId);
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
        
        // Optimize by fetching all schemes for these students
        $idList = implode(',', array_map('intval', $studentIds));
        
        // Simple fallback: one scheme per session for the whole institution for now. 
        $schemeId = self::resolveScheme($conn, 0, $institutionId, $sessionId);
        if (!$schemeId) return $metrics;
        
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
        if (empty($categoriesTemplate)) return $metrics;
        $categoryIdList = implode(',', array_map('intval', array_keys($categoriesTemplate)));
        
        // Initialize student specific categories
        $studentCategories = [];
        foreach ($studentIds as $sid) {
            $studentCategories[$sid] = $categoriesTemplate; // Copy by value
        }
        
        // Fetch bulk performance
        $q = "SELECT student_id, assessment_event_id, category_id, marks, max_marks
              FROM performance
              WHERE institution_id = " . intval($institutionId) . "
                AND student_id IN ($idList)
                AND category_id IN ($categoryIdList)";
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
                AND q.session_id = " . intval($sessionId) . "
                AND qa.student_id IN ($idList)
                AND q.assessment_event_id IS NOT NULL
                AND ae.institution_id = q.institution_id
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
        
        // Compute for each student
        foreach ($studentIds as $sid) {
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
            
            $academicAverage = ($totalCoverage > 0) ? ($totalEarnedWeightedPoints / $totalCoverage) * 100 : 0.0;
            
            $metrics[$sid] = [
                'academic_average' => round($academicAverage, 2),
                'assessment_coverage' => round($totalCoverage, 2),
                'earned_points' => round($totalEarnedWeightedPoints, 2),
                'categories' => $studentCategories[$sid]
            ];
        }
        
        return $metrics;
    }

    public static function computeBulkSubjectMetrics(mysqli $conn, array $studentIds, int $institutionId, int $sessionId): array {
        if (empty($studentIds)) return [];
        
        $metrics = [];
        $idList = implode(',', array_map('intval', $studentIds));
        
        $schemeId = self::resolveScheme($conn, 0, $institutionId, $sessionId);
        if (!$schemeId) return $metrics;
        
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
        if (empty($categoriesTemplate)) return $metrics;
        $categoryIdList = implode(',', array_map('intval', array_keys($categoriesTemplate)));
        
        $studentSubjectCategories = [];
        
        // Fetch bulk performance
        $q = "SELECT student_id, subject_id, assessment_event_id, category_id, marks, max_marks
              FROM performance
              WHERE institution_id = " . intval($institutionId) . "
                AND student_id IN ($idList)
                AND category_id IN ($categoryIdList)
                AND subject_id IS NOT NULL";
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
                AND q.session_id = " . intval($sessionId) . "
                AND qa.student_id IN ($idList)
                AND q.assessment_event_id IS NOT NULL
                AND q.subject_id IS NOT NULL
                AND ae.institution_id = q.institution_id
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
        
        foreach ($studentIds as $sid) {
            $metrics[$sid] = [];
            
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
        
        return $metrics;
    }

    private static function resolveScheme(mysqli $conn, int $studentId, int $institutionId, int $sessionId): ?int {
        // Fallback scope resolution
        $stmt = $conn->prepare("SELECT scheme_id FROM grading_scheme_assignments a JOIN grading_schemes s ON a.scheme_id = s.id WHERE a.academic_session_id = ? AND s.institution_id = ? AND s.status = 'Active' LIMIT 1");
        $stmt->bind_param("ii", $sessionId, $institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $res ? (int)$res['scheme_id'] : null;
    }
}
