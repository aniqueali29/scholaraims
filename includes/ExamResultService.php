<?php

require_once __DIR__ . '/AuditEventService.php';
/**
 * ScholarAIMS - Examination Results & Sessional Marks Domain Service
 *
 * Handles continuous sessional assessment, board exam marks entry,
 * weighted result compilation (e.g. 20% sessional + 80% board, or 40/60 practical/theory),
 * grace mark evaluation, withheld/absent flags, and gazette generation.
 *
 * All database operations are strictly multi-tenant isolated by institution_id.
 */

require_once __DIR__ . '/ExamPolicyService.php';

class ExamResultService {
    private mysqli $conn;
    private int $institutionId;

    // Serialize with cycle activation. Legacy rows remain readable after cutover.
    private function legacyWritable(int $session=0,int $subject=0,int $result=0): bool
    {
        $lock=$this->conn->prepare('SELECT id FROM institutions WHERE id=? FOR UPDATE');
        $lock->bind_param('i',$this->institutionId);
        $lock->execute();
        if (!$lock->get_result()->fetch_row()) return false;
        if ($result) {
            $row=$this->conn->prepare('SELECT academic_session_id,subject_id FROM examination_results WHERE institution_id=? AND id=? FOR UPDATE');
            $row->bind_param('ii',$this->institutionId,$result);
            $row->execute();
            [$session,$subject]=$row->get_result()->fetch_row() ?: [0,0];
        }
        if (!$session || !$subject) return false;
        $guard=$this->conn->prepare("SELECT 1 FROM exam_cycle_authority a
            JOIN exam_cycles c ON c.institution_id=a.institution_id AND c.id=a.cycle_id
            JOIN exam_papers p ON p.institution_id=c.institution_id AND p.cycle_id=c.id
            WHERE a.institution_id=? AND c.session_id=? AND p.subject_id=? AND p.state='frozen'
            AND a.mode='managed' AND a.effective_at<=UTC_TIMESTAMP()
            AND NOT EXISTS (SELECT 1 FROM exam_cycle_authority x WHERE x.institution_id=a.institution_id
                AND x.cycle_id=a.cycle_id AND x.revision>a.revision AND x.mode='cancelled')
            LIMIT 1 FOR UPDATE");
        $guard->bind_param('iii',$this->institutionId,$session,$subject);
        if (!$guard->execute()) return false;
        return !$guard->get_result()->num_rows;
    }

    private function startLegacyWrite(int $session=0,int $subject=0,int $result=0): bool
    {
        if (!$this->conn->begin_transaction()) return false;
        try {
            if ($this->legacyWritable($session,$subject,$result)) return true;
        } catch (Throwable $e) {
            error_log('Cannot establish examination write authority.');
        }
        $this->conn->rollback();
        return false;
    }

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    /**
     * Standard academic letter grade resolution
     */
    public static function resolveGrade(float $percentage): string {
        if ($percentage >= 80.0) return 'A+';
        if ($percentage >= 70.0) return 'A';
        if ($percentage >= 60.0) return 'B';
        if ($percentage >= 50.0) return 'C';
        if ($percentage >= 40.0) return 'D';
        return 'F';
    }

    public function getExamResultFilters(): array {
        $sessions = [];
        $activeSessionId = 0;
        $stmt = $this->conn->prepare("SELECT id, name, session_name, is_active, start_date, end_date FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, start_date DESC");
        if ($stmt) {
            $stmt->bind_param('i', $this->institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                if (!empty($row['is_active']) && $activeSessionId === 0) {
                    $activeSessionId = (int)$row['id'];
                }
                $sessions[] = $row;
            }
            $stmt->close();
        }

        if ($activeSessionId === 0 && !empty($sessions)) {
            $activeSessionId = (int)$sessions[0]['id'];
        }

        $subjects = [];
        $stmt = $this->conn->prepare("SELECT id, subject_name, code, class_name, section, technology_id, subject_type FROM subjects WHERE institution_id = ? AND is_archived = 0 ORDER BY class_name ASC, subject_name ASC");
        if ($stmt) {
            $stmt->bind_param('i', $this->institutionId);
            $stmt->execute();
            $subjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
            $stmt->close();
        }

        return ['sessions' => $sessions, 'active_session_id' => $activeSessionId, 'subjects' => $subjects];
    }

    /**
     * Fetch active students and existing marks for a subject and session
     */
    public function getSubjectRoster(int $sessionId, int $subjectId, ?int $policyId = null): array {
        if ($sessionId <= 0 || $subjectId <= 0) {
            return ['success' => false, 'message' => 'Invalid session or subject selected.'];
        }

        // 1. Verify academic session belongs to this institution
        $sessStmt = $this->conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
        $sessStmt->bind_param('ii', $sessionId, $this->institutionId);
        $sessStmt->execute();
        $validSession = (bool)$sessStmt->get_result()->fetch_assoc();
        $sessStmt->close();

        if (!$validSession) {
            return ['success' => false, 'message' => 'Academic session not found for this institution.'];
        }

        // 2. Verify subject belongs to this institution
        $subjStmt = $this->conn->prepare("SELECT id, subject_name, code, class_name, section, technology_id, subject_type FROM subjects WHERE id = ? AND institution_id = ? LIMIT 1");
        $subjStmt->bind_param('ii', $subjectId, $this->institutionId);
        $subjStmt->execute();
        $subject = $subjStmt->get_result()->fetch_assoc();
        $subjStmt->close();

        if (!$subject) {
            return ['success' => false, 'message' => 'Subject not found for this institution.'];
        }

        // 3. Resolve policy
        $policyService = new ExamPolicyService($this->conn, $this->institutionId, (int)($userId ?? 0));
        $policy = null;
        if ($policyId > 0) {
            $policy = $policyService->getPolicyById($policyId);
        }
        if (!$policy) {
            $policy = $policyService->ensureDefaultPolicy();
        }

        // 4. Query enrolled active students matching class/session/section/technology
        $className = trim((string)($subject['class_name'] ?? ''));
        $section = trim((string)($subject['section'] ?? ''));
        $techId = (int)($subject['technology_id'] ?? 0);

        $q = "SELECT s.id AS student_id, s.roll_no, s.name AS student_name, s.father_name, s.gender, s.class_name, s.section, s.technology_id,
                     er.id AS result_id, er.policy_id, er.sessional_marks, er.board_marks, er.theory_marks, er.practical_marks,
                     er.component_marks, er.raw_percentage, er.weighted_percentage, er.grace_marks, er.final_percentage,
                     er.grade, er.status, er.is_absent, er.is_withheld, er.withheld_reason, er.remarks, er.updated_at
              FROM students s
              LEFT JOIN examination_results er ON (
                  er.student_id = s.id 
                  AND er.subject_id = ? 
                  AND er.academic_session_id = ? 
                  AND er.institution_id = ?
              )
              WHERE s.institution_id = ? 
                AND s.session_id = ? 
                AND s.status = 'active'";
        
        require_once __DIR__ . '/LifecycleFeature.php';
        if (LifecycleFeature::isAvailable($this->conn)) {
            $q .= " AND (
                        NOT EXISTS (SELECT 1 FROM student_admissions sa_chk WHERE sa_chk.institution_id=s.institution_id AND sa_chk.student_id = s.id)
                        OR EXISTS (SELECT 1 FROM student_admissions sa_act WHERE sa_act.institution_id=s.institution_id AND sa_act.student_id = s.id AND sa_act.academic_session_id = ? AND sa_act.status = 'active')
                    )";
            $params = [$subjectId, $sessionId, $this->institutionId, $this->institutionId, $sessionId, $sessionId];
            $types = 'iiiiii';
        } else {
            $params = [$subjectId, $sessionId, $this->institutionId, $this->institutionId, $sessionId];
            $types = 'iiiii';
        }

        if ($className !== '') {
            $q .= " AND s.class_name = ?";
            $params[] = $className;
            $types .= 's';
        }

        if ($section !== '') {
            $q .= " AND s.section = ?";
            $params[] = $section;
            $types .= 's';
        }

        if ($techId > 0) {
            $q .= " AND s.technology_id = ?";
            $params[] = $techId;
            $types .= 'i';
        }

        $q .= " ORDER BY s.roll_no ASC, s.name ASC";

        $stmt = $this->conn->prepare($q);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $students = [];

        while ($row = $res->fetch_assoc()) {
            $row['revision'] = $row['result_id'] ? self::resultRevision($row) : '';
            // Decode component marks JSON
            $components = [];
            if (!empty($row['component_marks'])) {
                $decoded = json_decode((string)$row['component_marks'], true);
                if (is_array($decoded)) {
                    $components = $decoded;
                }
            }
            // Populate fallback component fields if JSON was empty
            if (empty($components)) {
                if ($row['sessional_marks'] !== null) $components['sessional'] = (float)$row['sessional_marks'];
                if ($row['board_marks'] !== null) $components['board'] = (float)$row['board_marks'];
                if ($row['theory_marks'] !== null) $components['theory'] = (float)$row['theory_marks'];
                if ($row['practical_marks'] !== null) $components['practical'] = (float)$row['practical_marks'];
            }
            $row['component_marks_decoded'] = $components;
            $row['status'] = $row['status'] ?: 'not_entered';
            $students[] = $row;
        }
        $stmt->close();

        return [
            'success' => true,
            'subject' => $subject,
            'policy' => $policy,
            'students' => $students
        ];
    }

    private static function resultRevision(array $row): string
    {
        $values = [(int)($row['result_id'] ?? $row['id'])];
        foreach (['policy_id','component_marks','sessional_marks','board_marks','practical_marks','theory_marks',
                  'status','is_absent','is_withheld','withheld_reason','remarks','updated_at'] as $key) {
            $values[] = $row[$key] === null ? null : (string)$row[$key];
        }
        return hash('sha256', serialize($values));
    }

    private static function validateMarks(array $marks, array $policy): void
    {
        $limits = array_column($policy['components'], 'max_marks', 'component_key');
        foreach ($marks as $key => $value) {
            if (!isset($limits[$key]) || !is_numeric($value) || !is_finite((float)$value)
                || $value < 0 || $value > $limits[$key]) {
                throw new DomainException('Enter marks between zero and the maximum for each assessment.');
            }
        }
    }

    /**
     * Save student marks and compile weighted results in bulk
     *
     * @param int $sessionId
     * @param int $subjectId
     * @param array $entries List of student mark rows
     * @param int|null $policyId
     * @param int|null $userId Staff/admin user making the entry
     * @return array
     */
    public function saveMarks(int $sessionId, int $subjectId, array $entries, ?int $policyId = null, ?int $userId = null): array {
        if ($sessionId <= 0 || $subjectId <= 0) {
            return ['success' => false, 'message' => 'Invalid session or subject selected.'];
        }

        // 1. Verify academic session belongs to this institution
        $sessStmt = $this->conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
        $sessStmt->bind_param('ii', $sessionId, $this->institutionId);
        $sessStmt->execute();
        $validSession = (bool)$sessStmt->get_result()->fetch_assoc();
        $sessStmt->close();

        if (!$validSession) {
            return ['success' => false, 'message' => 'Academic session not found for this institution.'];
        }

        // 2. Verify subject belongs to this institution
        $subjStmt = $this->conn->prepare("SELECT id, subject_name FROM subjects WHERE id = ? AND institution_id = ? LIMIT 1");
        $subjStmt->bind_param('ii', $subjectId, $this->institutionId);
        $subjStmt->execute();
        $subject = $subjStmt->get_result()->fetch_assoc();
        $subjStmt->close();

        if (!$subject) {
            return ['success' => false, 'message' => 'Subject not found for this institution.'];
        }

        // 2. Resolve policy
        $policyService = new ExamPolicyService($this->conn, $this->institutionId, (int)($userId ?? 0));
        $policy = null;
        if ($policyId > 0) {
            $policy = $policyService->getPolicyById($policyId);
        }
        if (!$policy) {
            $policy = $policyService->ensureDefaultPolicy();
        }
        if (!$policy || empty($policy['components'])) {
            return ['success' => false, 'message' => 'Active exam policy with components is required.'];
        }

        $resolvedPolicyId = (int)$policy['id'];
        $passPercentage = (float)$policy['pass_percentage'];
        $graceMarksLimit = (float)$policy['grace_marks_limit'];

        if (!$this->startLegacyWrite($sessionId,$subjectId)) return ['success'=>false,'message'=>'Legacy editing unavailable. Check the managed exam cycle.'];
        try {
            $upsertSql = "INSERT INTO examination_results (
                institution_id, academic_session_id, student_id, subject_id, policy_id,
                sessional_marks, board_marks, theory_marks, practical_marks,
                component_marks, raw_percentage, weighted_percentage, grace_marks, final_percentage,
                grade, status, is_absent, is_withheld, withheld_reason, remarks, entered_by
            ) VALUES (
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?, ?
            ) ON DUPLICATE KEY UPDATE
                policy_id = VALUES(policy_id),
                sessional_marks = VALUES(sessional_marks),
                board_marks = VALUES(board_marks),
                theory_marks = VALUES(theory_marks),
                practical_marks = VALUES(practical_marks),
                component_marks = VALUES(component_marks),
                raw_percentage = VALUES(raw_percentage),
                weighted_percentage = VALUES(weighted_percentage),
                grace_marks = VALUES(grace_marks),
                final_percentage = VALUES(final_percentage),
                grade = VALUES(grade),
                status = VALUES(status),
                is_absent = VALUES(is_absent),
                is_withheld = VALUES(is_withheld),
                withheld_reason = VALUES(withheld_reason),
                remarks = VALUES(remarks),
                entered_by = VALUES(entered_by),
                updated_at = CURRENT_TIMESTAMP";

            $stmt = $this->conn->prepare($upsertSql);
            if (!$stmt) {
                throw new RuntimeException("Failed to prepare upsert query: " . $this->conn->error);
            }

            $existing = $this->conn->prepare('SELECT * FROM examination_results WHERE institution_id=? AND academic_session_id=? AND subject_id=? AND student_id=? FOR UPDATE');
            $savedCount = 0;
            foreach ($entries as $entry) {
                $studentId = (int)($entry['student_id'] ?? 0);
                if ($studentId <= 0) continue;

                // Validate student belongs to this institution
                $checkStmt = $this->conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ? LIMIT 1");
                $checkStmt->bind_param('ii', $studentId, $this->institutionId);
                $checkStmt->execute();
                $validStudent = (bool)$checkStmt->get_result()->fetch_assoc();
                $checkStmt->close();
                if (!$validStudent) throw new DomainException('The roster changed. Reload before saving.');

                $existing->bind_param('iiii', $this->institutionId, $sessionId, $subjectId, $studentId);
                $existing->execute();
                $previous = $existing->get_result()->fetch_assoc();
                if (($entry['revision'] ?? '') !== ($previous ? self::resultRevision($previous) : '')) {
                    throw new DomainException('Marks changed since you loaded this roster. Reload and compare before saving.');
                }
                $isAbsent = !empty($entry['is_absent']) ? 1 : 0;
                $isWithheld = !empty($entry['is_withheld']) ? 1 : 0;
                $withheldReason = !empty($entry['withheld_reason']) ? trim((string)$entry['withheld_reason']) : null;
                if ($previous && $previous['is_withheld'] && !$isWithheld) {
                    throw new DomainException('Release the held result before changing its status.');
                }
                if ($isWithheld) {
                    $withheldReason = $withheldReason ?: ($previous['withheld_reason'] ?? null);
                    if (!$withheldReason || $isAbsent) throw new DomainException('A held result requires a reason and cannot be marked absent.');
                } else {
                    $withheldReason = null;
                }
                $remarks = !empty($entry['remarks']) ? trim((string)$entry['remarks']) : null;

                // Parse component marks
                $componentMarks = [];
                if (isset($entry['components']) && is_array($entry['components'])) {
                    $componentMarks = $entry['components'];
                }

                // Support direct keys
                if (array_key_exists('sessional_marks', $entry) && $entry['sessional_marks'] !== null && $entry['sessional_marks'] !== '') {
                    $componentMarks['sessional'] = $entry['sessional_marks'];
                }
                if (array_key_exists('board_marks', $entry) && $entry['board_marks'] !== null && $entry['board_marks'] !== '') {
                    $componentMarks['board'] = $entry['board_marks'];
                }
                if (array_key_exists('theory_marks', $entry) && $entry['theory_marks'] !== null && $entry['theory_marks'] !== '') {
                    $componentMarks['theory'] = $entry['theory_marks'];
                }
                if (array_key_exists('practical_marks', $entry) && $entry['practical_marks'] !== null && $entry['practical_marks'] !== '') {
                    $componentMarks['practical'] = $entry['practical_marks'];
                }

                self::validateMarks($componentMarks, $policy);
                $componentMarks = array_map('floatval', $componentMarks);
                $sessionalVal = array_key_exists('sessional', $componentMarks) ? (float)$componentMarks['sessional'] : null;
                $boardVal = array_key_exists('board', $componentMarks) ? (float)$componentMarks['board'] : null;
                $theoryVal = array_key_exists('theory', $componentMarks) ? (float)$componentMarks['theory'] : null;
                $practicalVal = array_key_exists('practical', $componentMarks) ? (float)$componentMarks['practical'] : null;

                $rawPercentage = null;
                $weightedPercentage = null;
                $graceMarks = 0.00;
                $finalPercentage = null;
                $grade = null;
                $status = 'not_entered';

                if ($isAbsent) {
                    $status = 'absent';
                    $finalPercentage = 0.00;
                    $graceMarks = 0.00;
                    $grade = 'F';
                } elseif ($isWithheld) {
                    $status = 'withheld';
                    // We can still compute percentage if components exist
                    $eval = $this->calculateComponentScore($componentMarks, $policy);
                    if ($eval['is_complete']) {
                        $rawPercentage = $eval['raw_percentage'];
                        $weightedPercentage = $eval['weighted_percentage'];
                        $graceMarks = $eval['grace_awarded'];
                        $finalPercentage = $eval['final_percentage'];
                        $grade = self::resolveGrade($finalPercentage);
                    }
                } else {
                    $eval = $this->calculateComponentScore($componentMarks, $policy);
                    if ($eval['is_complete']) {
                        $rawPercentage = $eval['raw_percentage'];
                        $weightedPercentage = $eval['weighted_percentage'];
                        $graceMarks = $eval['grace_awarded'];
                        $finalPercentage = $eval['final_percentage'];
                        $grade = self::resolveGrade($finalPercentage);

                        if ($graceMarks > 0.0) {
                            $status = 'grace';
                        } elseif ($finalPercentage + 0.0001 >= $passPercentage) {
                            $status = 'pass';
                        } else {
                            $status = 'fail';
                        }
                    } else {
                        // Some components present but incomplete
                        if (!empty($componentMarks)) {
                            $status = 'not_entered';
                        }
                    }
                }

                $jsonMarks = !empty($componentMarks) ? json_encode($componentMarks) : null;

                $stmt->bind_param(
                    'iiiiiddddsddddssiissi',
                    $this->institutionId,
                    $sessionId,
                    $studentId,
                    $subjectId,
                    $resolvedPolicyId,
                    $sessionalVal,
                    $boardVal,
                    $theoryVal,
                    $practicalVal,
                    $jsonMarks,
                    $rawPercentage,
                    $weightedPercentage,
                    $graceMarks,
                    $finalPercentage,
                    $grade,
                    $status,
                    $isAbsent,
                    $isWithheld,
                    $withheldReason,
                    $remarks,
                    $userId
                );
                $stmt->execute();
                $savedCount++;
            }
            $stmt->close();

            $auditRecorded = (new AuditEventService($this->conn))->record([
                'institution_id' => $this->institutionId,
                'actor_user_id' => (int)($userId ?? 0),
                'action_code' => 'EXAM_RESULTS_SAVED',
                'module' => 'examination',
                'target_type' => 'subject_results',
                'target_id' => $sessionId . ':' . $subjectId,
                'target_label' => (string)$subject['subject_name'],
                'severity' => 'notice',
                'summary' => 'Examination results saved.',
                'metadata' => [
                    'academic_session_id' => $sessionId,
                    'subject_id' => $subjectId,
                    'policy_id' => $resolvedPolicyId,
                    'submitted_count' => count($entries),
                    'saved_count' => $savedCount,
                ],
            ]);
            if (!$auditRecorded) throw new RuntimeException('Results were not saved because audit evidence was unavailable.');
            $this->conn->commit();
            return ['success' => true, 'updated_count' => $savedCount];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Compute weighted score, raw percentage, and grace marks according to policy
     */
    public function calculateComponentScore(array $componentMarks, array $policy): array {
        $components = $policy['components'] ?? [];
        if (empty($components)) {
            return ['is_complete' => false, 'raw_percentage' => null, 'weighted_percentage' => null, 'grace_awarded' => 0.0, 'final_percentage' => null];
        }

        $weightedTotal = 0.0;
        $rawSum = 0.0;
        $maxSum = 0.0;
        $allPresent = true;

        foreach ($components as $comp) {
            $key = (string)$comp['component_key'];
            if (!array_key_exists($key, $componentMarks) || $componentMarks[$key] === null || $componentMarks[$key] === '') {
                $allPresent = false;
                break;
            }

            $val = max(0.0, min((float)$comp['max_marks'], (float)$componentMarks[$key]));
            $maxMarks = max(0.01, (float)$comp['max_marks']);
            $weight = (float)$comp['weight_percentage'];

            $compPct = ($val / $maxMarks) * 100.0;
            $weightedTotal += $compPct * ($weight / 100.0);

            $rawSum += $val;
            $maxSum += $maxMarks;
        }

        if (!$allPresent) {
            return [
                'is_complete' => false,
                'raw_percentage' => null,
                'weighted_percentage' => null,
                'grace_awarded' => 0.0,
                'final_percentage' => null
            ];
        }

        $rawPercentage = ($maxSum > 0) ? round(($rawSum / $maxSum) * 100.0, 2) : 0.0;
        $passPercentage = (float)($policy['pass_percentage'] ?? 40.0);
        $graceLimit = (float)($policy['grace_marks_limit'] ?? 0.0);

        $neededGrace = max(0.0, $passPercentage - $weightedTotal);
        $graceAwarded = ($neededGrace > 0.0 && $neededGrace <= $graceLimit) ? $neededGrace : 0.0;
        $finalPercentage = min(100.0, $weightedTotal + $graceAwarded);

        return [
            'is_complete' => true,
            'raw_percentage' => $rawPercentage,
            'weighted_percentage' => round($weightedTotal, 2),
            'grace_awarded' => round($graceAwarded, 2),
            'final_percentage' => round($finalPercentage, 2),
        ];
    }

    /**
     * Update individual result status (e.g. withhold or mark absent)
     */
    public function setResultStatus(int $resultId, string $status, ?string $reason = null, ?int $userId = null, ?string $revision = null): array {
        if (!in_array($status, ['withheld','release'], true) || ($status === 'withheld' && !trim((string)$reason))) {
            return ['success'=>false,'message'=>'Choose release or provide a reason for withholding.'];
        }
        if (!$this->startLegacyWrite(0,0,$resultId)) return ['success'=>false,'message'=>'Legacy editing unavailable. Check the managed exam cycle.'];
        try {
            $read = $this->conn->prepare('SELECT * FROM examination_results WHERE institution_id=? AND id=? FOR UPDATE');
            $read->bind_param('ii', $this->institutionId, $resultId);
            $read->execute();
            $row = $read->get_result()->fetch_assoc();
            if (!$row || ($revision !== null && $revision !== self::resultRevision($row))) {
                throw new DomainException('The result changed. Reload the roster first.');
            }
            if ($status === 'release') {
                if (!$row['is_withheld']) throw new DomainException('This result is not on hold.');
                $policy = (new ExamPolicyService($this->conn,$this->institutionId,(int)$userId))->getPolicyById((int)$row['policy_id']);
                if (empty($policy['components'])) throw new DomainException('Original grading policy unavailable.');
                $marks = json_decode($row['component_marks'] ?? '[]', true) ?: [];
                if (!$marks) {
                    foreach (['sessional','board','theory','practical'] as $key) {
                        if ($row[$key.'_marks'] !== null) $marks[$key]=$row[$key.'_marks'];
                    }
                }
                self::validateMarks($marks,$policy);
                $score = $this->calculateComponentScore($marks,$policy);
                $final = $score['final_percentage'];
                $grade = $final === null ? null : self::resolveGrade($final);
                $status = !$score['is_complete'] ? 'not_entered' : ($score['grace_awarded'] > 0 ? 'grace'
                    : ($final >= $policy['pass_percentage'] ? 'pass' : 'fail'));
                $reason = null;
                $stmt = $this->conn->prepare('UPDATE examination_results SET status=?,is_absent=0,is_withheld=0,withheld_reason=NULL,
                    raw_percentage=?,weighted_percentage=?,grace_marks=?,final_percentage=?,grade=? WHERE id=? AND institution_id=?');
                $stmt->bind_param('sddddsii',$status,$score['raw_percentage'],$score['weighted_percentage'],$score['grace_awarded'],$final,$grade,$resultId,$this->institutionId);
            } else {
                if ($row['is_absent']) throw new DomainException('Clear absence before withholding.');
                $stmt = $this->conn->prepare("UPDATE examination_results SET status='withheld',is_withheld=1,withheld_reason=? WHERE id=? AND institution_id=?");
                $stmt->bind_param('sii',$reason,$resultId,$this->institutionId);
            }
            $stmt->execute();
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success'=>false,'message'=>$e instanceof DomainException ? $e->getMessage() : 'Unable to update the result.'];
        }
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected <= 0) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Record not found or already in specified status.'];
        }

        $auditRecorded = (new AuditEventService($this->conn))->record([
            'institution_id' => $this->institutionId,
            'actor_user_id' => (int)($userId ?? 0),
            'action_code' => 'EXAM_RESULT_STATUS_UPDATED',
            'module' => 'examination',
            'target_type' => 'examination_result',
            'target_id' => (string)$resultId,
            'severity' => in_array($status, ['withheld', 'absent'], true) ? 'warning' : 'notice',
            'summary' => 'Examination result status updated.',
            'metadata' => ['status' => $status, 'reason_supplied' => $reason !== null && trim($reason) !== ''],
        ]);
        if (!$auditRecorded) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Status was not changed because audit evidence was unavailable.'];
        }
        $this->conn->commit();

        return ['success' => true];
    }

    /**
     * Get aggregate statistics for a subject's examination results
     */
    public function getSubjectSummary(int $sessionId, int $subjectId): array {
        $stmt = $this->conn->prepare("
            SELECT 
                COUNT(*) AS total_records,
                SUM(CASE WHEN status = 'pass' THEN 1 ELSE 0 END) AS pass_count,
                SUM(CASE WHEN status = 'grace' THEN 1 ELSE 0 END) AS grace_count,
                SUM(CASE WHEN status = 'fail' THEN 1 ELSE 0 END) AS fail_count,
                SUM(CASE WHEN status = 'absent' OR is_absent = 1 THEN 1 ELSE 0 END) AS absent_count,
                SUM(CASE WHEN status = 'withheld' OR is_withheld = 1 THEN 1 ELSE 0 END) AS withheld_count,
                SUM(CASE WHEN status = 'not_entered' THEN 1 ELSE 0 END) AS not_entered_count,
                AVG(CASE WHEN status IN ('pass', 'grace', 'fail') THEN final_percentage ELSE NULL END) AS average_score,
                MAX(CASE WHEN status IN ('pass', 'grace', 'fail') THEN final_percentage ELSE NULL END) AS highest_score,
                MIN(CASE WHEN status IN ('pass', 'grace', 'fail') THEN final_percentage ELSE NULL END) AS lowest_score
            FROM examination_results
            WHERE institution_id = ? AND academic_session_id = ? AND subject_id = ?
        ");
        $stmt->bind_param('iii', $this->institutionId, $sessionId, $subjectId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $totalRecords = (int)($row['total_records'] ?? 0);
        $passCount = (int)($row['pass_count'] ?? 0);
        $graceCount = (int)($row['grace_count'] ?? 0);
        $failCount = (int)($row['fail_count'] ?? 0);
        $absentCount = (int)($row['absent_count'] ?? 0);
        $withheldCount = (int)($row['withheld_count'] ?? 0);
        $notEnteredCount = (int)($row['not_entered_count'] ?? 0);

        $evaluatedTotal = $passCount + $graceCount + $failCount;
        $passPercentage = ($evaluatedTotal > 0) ? round((($passCount + $graceCount) / $evaluatedTotal) * 100.0, 2) : 0.0;

        return [
            'total_records' => $totalRecords,
            'pass_count' => $passCount,
            'grace_count' => $graceCount,
            'total_passed' => $passCount + $graceCount,
            'fail_count' => $failCount,
            'absent_count' => $absentCount,
            'withheld_count' => $withheldCount,
            'not_entered_count' => $notEnteredCount,
            'pass_percentage' => $passPercentage,
            'average_score' => round((float)($row['average_score'] ?? 0.0), 2),
            'highest_score' => round((float)($row['highest_score'] ?? 0.0), 2),
            'lowest_score' => round((float)($row['lowest_score'] ?? 0.0), 2),
        ];
    }

    public function getDashboardSummary(int $sessionId, array $technologyIds = [], bool $restricted = false): array {
        $empty = [
            'subjects' => 0, 'records' => 0, 'passed' => 0, 'failed' => 0,
            'absent' => 0, 'withheld' => 0, 'not_entered' => 0, 'pass_rate' => 0.0,
        ];
        if ($sessionId <= 0) return $empty;

        $technologyIds = array_values(array_unique(array_filter(array_map('intval', $technologyIds))));
        if ($restricted && !$technologyIds) return $empty;

        // Match the active subject roster even before its first saved mark.
        require_once __DIR__ . '/LifecycleFeature.php';
        $where = ['subj.institution_id = ?', 'subj.is_archived = 0'];
        $params = [$sessionId, $this->institutionId];
        if (LifecycleFeature::isAvailable($this->conn)) {
            $where[] = "(NOT EXISTS (SELECT 1 FROM student_admissions sa WHERE sa.institution_id=s.institution_id AND sa.student_id=s.id)
                OR EXISTS (SELECT 1 FROM student_admissions sa WHERE sa.institution_id=s.institution_id AND sa.student_id=s.id
                AND sa.academic_session_id=s.session_id AND sa.status='active'))";
        }
        $types = 'ii';
        if ($restricted) {
            $where[] = 'subj.technology_id IN (' . implode(',', array_fill(0, count($technologyIds), '?')) . ')';
            array_push($params, ...$technologyIds);
            $types .= str_repeat('i', count($technologyIds));
        }

        $stmt = $this->conn->prepare("SELECT
                COUNT(DISTINCT er.subject_id) AS subjects,
                COUNT(er.id) AS records,
                SUM(er.status IN ('pass', 'grace')) AS passed,
                SUM(er.status = 'fail') AS failed,
                SUM(er.status = 'absent' OR er.is_absent = 1) AS absent,
                SUM(er.status = 'withheld' OR er.is_withheld = 1) AS withheld,
                SUM(er.id IS NULL OR er.status = 'not_entered') AS not_entered
            FROM subjects subj
            JOIN students s ON s.institution_id=subj.institution_id AND s.session_id=? AND s.status='active'
                AND (COALESCE(TRIM(subj.class_name),'')='' OR s.class_name=TRIM(subj.class_name))
                AND (COALESCE(TRIM(subj.section),'')='' OR s.section=TRIM(subj.section))
                AND (COALESCE(subj.technology_id,0)=0 OR subj.technology_id=s.technology_id)
            LEFT JOIN examination_results er ON er.institution_id=subj.institution_id AND er.subject_id=subj.id
                AND er.student_id=s.id AND er.academic_session_id=s.session_id
            WHERE " . implode(' AND ', $where));
        if (!$stmt) return $empty;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $passed = (int)($row['passed'] ?? 0);
        $failed = (int)($row['failed'] ?? 0);
        return [
            'subjects' => (int)($row['subjects'] ?? 0),
            'records' => (int)($row['records'] ?? 0),
            'passed' => $passed,
            'failed' => $failed,
            'absent' => (int)($row['absent'] ?? 0),
            'withheld' => (int)($row['withheld'] ?? 0),
            'not_entered' => (int)($row['not_entered'] ?? 0),
            'pass_rate' => ($passed + $failed) > 0 ? round(($passed / ($passed + $failed)) * 100, 1) : 0.0,
        ];
    }

    /**
     * Record access to an exported examination gazette after its roster is authorized.
     */
    public function recordExport(int $sessionId, int $subjectId, ?int $policyId, int $rowCount, ?int $userId = null): bool {
        $stmt = $this->conn->prepare(
            'SELECT s.subject_name
             FROM subjects s
             INNER JOIN academic_sessions a ON a.id = ? AND a.institution_id = s.institution_id
             WHERE s.id = ? AND s.institution_id = ?
             LIMIT 1'
        );
        if (!$stmt) return false;
        $stmt->bind_param('iii', $sessionId, $subjectId, $this->institutionId);
        $stmt->execute();
        $subject = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$subject) return false;

        return (new AuditEventService($this->conn))->record([
            'institution_id' => $this->institutionId,
            'actor_user_id' => (int)($userId ?? 0),
            'action_code' => 'EXAM_RESULTS_EXPORTED',
            'module' => 'examination',
            'target_type' => 'subject_results',
            'target_id' => $sessionId . ':' . $subjectId,
            'target_label' => (string)$subject['subject_name'],
            'severity' => 'notice',
            'summary' => 'Examination results exported.',
            'metadata' => [
                'academic_session_id' => $sessionId,
                'subject_id' => $subjectId,
                'policy_id' => $policyId,
                'row_count' => max(0, $rowCount),
                'format' => 'csv',
            ],
        ]);
    }

    /**
     * Delete an examination result record
     */
    public function deleteResult(int $resultId, ?int $userId = null): array {
        if (!$this->startLegacyWrite(0,0,$resultId)) return ['success'=>false,'message'=>'Legacy editing unavailable. Check the managed exam cycle.'];
        $stmt = $this->conn->prepare("DELETE FROM examination_results WHERE id = ? AND institution_id = ?");
        $stmt->bind_param('ii', $resultId, $this->institutionId);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected <= 0) {
            $this->conn->rollback();
            return ['success' => false];
        }
        $auditRecorded = (new AuditEventService($this->conn))->record([
            'institution_id' => $this->institutionId,
            'actor_user_id' => (int)($userId ?? 0),
            'action_code' => 'EXAM_RESULT_DELETED',
            'module' => 'examination',
            'target_type' => 'examination_result',
            'target_id' => (string)$resultId,
            'severity' => 'warning',
            'retention_class' => 'critical',
            'summary' => 'Examination result deleted.',
        ]);
        if (!$auditRecorded) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Result was not deleted because audit evidence was unavailable.'];
        }
        $this->conn->commit();
        return ['success' => true];
    }
}
