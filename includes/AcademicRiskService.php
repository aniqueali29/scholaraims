<?php
/**
 * AcademicRiskService.php
 * ScholarAIMS Service-Layer Architecture
 * 
 * Centralizes Academic Risk Policy Configuration, Threshold Resolution,
 * Evidence Sufficiency Guards, Deterministic Student Risk Evaluation, and Audit Trails.
 */

require_once __DIR__ . '/app_context.php';

class AcademicRiskService {

    const SCHOLARAIMS_BASELINE_PASS_MARK = 50.00;
    const SCHOLARAIMS_BASELINE_ATTENDANCE = 70.00;
    const DEFAULT_FAILED_SUBJECTS_THRESHOLD = 2;
    const DEFAULT_DECLINE_THRESHOLD = 10.00;
    const DEFAULT_MISSING_ASSESSMENTS_THRESHOLD = 3;

    /**
     * Get default settings template.
     */
    public static function getDefaultSettings(int $institutionId, ?int $sessionId = null): array {
        return [
            'institution_id'                => $institutionId,
            'session_id'                    => $sessionId,
            'enable_min_average'            => 1,
            'min_average_source'            => 'baseline',
            'custom_min_average'            => null,
            'enable_failed_subjects'        => 1,
            'failed_subjects_threshold'     => self::DEFAULT_FAILED_SUBJECTS_THRESHOLD,
            'enable_min_attendance'         => 1,
            'min_attendance_source'         => 'institutional',
            'custom_min_attendance'         => null,
            'enable_decline'                => 0,
            'decline_threshold'             => self::DEFAULT_DECLINE_THRESHOLD,
            'enable_missing_assessments'    => 0,
            'missing_assessments_threshold' => self::DEFAULT_MISSING_ASSESSMENTS_THRESHOLD,
            'trigger_mode'                  => 'any'
        ];
    }

    private static function sessionBelongsToInstitution(mysqli $conn, int $institutionId, ?int $sessionId): bool {
        if ($sessionId === null || $sessionId <= 0) {
            return true;
        }
        $stmt = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("ii", $sessionId, $institutionId);
        $stmt->execute();
        $stmt->store_result();
        $ok = $stmt->num_rows > 0;
        $stmt->close();
        return $ok;
    }

    /**
     * Fetch raw configuration from database or fallback to defaults.
     */
    public static function getSettings(mysqli $conn, int $institutionId, ?int $sessionId = null): array {
        $defaults = self::getDefaultSettings($institutionId, $sessionId);

        $sql = "SELECT * FROM academic_risk_settings WHERE institution_id = ? AND " . 
               ($sessionId !== null && $sessionId > 0 ? "session_id = ?" : "session_id IS NULL");
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) return $defaults;

        if ($sessionId !== null && $sessionId > 0) {
            $stmt->bind_param("ii", $institutionId, $sessionId);
        } else {
            $stmt->bind_param("i", $institutionId);
        }

        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $stmt->close();

        if ($row) {
            return array_merge($defaults, $row);
        }

        // If specific session requested but not found, fallback to institution-wide setting
        if ($sessionId !== null && $sessionId > 0) {
            return self::getSettings($conn, $institutionId, null);
        }

        return $defaults;
    }

    /**
     * Resolve effective policy thresholds, labels, and inheritance at runtime.
     */
    public static function getEffectiveSettings(mysqli $conn, int $institutionId, ?int $sessionId = null): array {
        $raw = self::getSettings($conn, $institutionId, $sessionId);
        return self::resolveSettings($raw);
    }

    /**
     * Resolve raw settings array into effective values and human-readable labels.
     */
    public static function resolveSettings(array $raw): array {
        $effective = $raw;

        // 1. Academic Average Resolution
        $basePass = self::SCHOLARAIMS_BASELINE_PASS_MARK;
        if (($raw['min_average_source'] ?? 'baseline') === 'baseline') {
            $effective['effective_min_average'] = $basePass;
            $effective['min_average_label'] = "ScholarAIMS Baseline ({$basePass}%)";
        } else {
            $custom = isset($raw['custom_min_average']) && $raw['custom_min_average'] !== '' ? floatval($raw['custom_min_average']) : $basePass;
            $effective['effective_min_average'] = $custom;
            $effective['min_average_label'] = "Custom ({$custom}%)";
        }

        // 2. Attendance Requirement Resolution
        $baseAtt = self::SCHOLARAIMS_BASELINE_ATTENDANCE;
        if (($raw['min_attendance_source'] ?? 'institutional') === 'institutional') {
            $effective['effective_min_attendance'] = $baseAtt;
            $effective['min_attendance_label'] = "Institutional Baseline ({$baseAtt}%)";
        } else {
            $customAtt = isset($raw['custom_min_attendance']) && $raw['custom_min_attendance'] !== '' ? floatval($raw['custom_min_attendance']) : $baseAtt;
            $effective['effective_min_attendance'] = $customAtt;
            $effective['min_attendance_label'] = "Custom ({$customAtt}%)";
        }

        // 3. Failed Subjects Threshold
        $effective['effective_failed_subjects'] = max(1, intval($raw['failed_subjects_threshold'] ?? self::DEFAULT_FAILED_SUBJECTS_THRESHOLD));

        // 4. Decline Threshold
        $effective['effective_decline'] = max(1.0, floatval($raw['decline_threshold'] ?? self::DEFAULT_DECLINE_THRESHOLD));

        // 5. Missing Assessments Threshold
        $effective['effective_missing_assessments'] = max(1, intval($raw['missing_assessments_threshold'] ?? self::DEFAULT_MISSING_ASSESSMENTS_THRESHOLD));

        // 6. Trigger Mode
        $mode = $raw['trigger_mode'] ?? 'any';
        if (!in_array($mode, ['any', 'min_2', 'all'], true)) $mode = 'any';
        $effective['trigger_mode'] = $mode;

        return $effective;
    }

    /**
     * Validate settings payload server-side.
     */
    public static function validateSettings(array $data): array {
        $errors = [];

        // Average
        $avgSource = $data['min_average_source'] ?? 'baseline';
        if (!in_array($avgSource, ['baseline', 'custom'], true)) {
            $errors[] = "Invalid academic average source.";
        }
        if ($avgSource === 'custom') {
            $cAvg = floatval($data['custom_min_average'] ?? 0);
            if ($cAvg < 0 || $cAvg > 100) {
                $errors[] = "Custom academic average must be between 0% and 100%.";
            }
        }

        // Attendance
        $attSource = $data['min_attendance_source'] ?? 'institutional';
        if (!in_array($attSource, ['institutional', 'custom'], true)) {
            $errors[] = "Invalid attendance threshold source.";
        }
        if ($attSource === 'custom') {
            $cAtt = floatval($data['custom_min_attendance'] ?? 0);
            if ($cAtt < 0 || $cAtt > 100) {
                $errors[] = "Custom attendance must be between 0% and 100%.";
            }
        }

        // Failed Subjects
        $fSub = intval($data['failed_subjects_threshold'] ?? self::DEFAULT_FAILED_SUBJECTS_THRESHOLD);
        if ($fSub < 1 || $fSub > 20) {
            $errors[] = "Failed subjects threshold must be between 1 and 20.";
        }

        // Decline
        $decline = floatval($data['decline_threshold'] ?? self::DEFAULT_DECLINE_THRESHOLD);
        if ($decline < 1 || $decline > 50) {
            $errors[] = "Performance decline threshold must be between 1% and 50%.";
        }

        // Missing Assessments
        $missing = intval($data['missing_assessments_threshold'] ?? self::DEFAULT_MISSING_ASSESSMENTS_THRESHOLD);
        if ($missing < 1 || $missing > 50) {
            $errors[] = "Missing assessments threshold must be between 1 and 50.";
        }

        // Trigger Mode
        $mode = $data['trigger_mode'] ?? 'any';
        if (!in_array($mode, ['any', 'min_2', 'all'], true)) {
            $errors[] = "Invalid risk trigger mode.";
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }

    /**
     * Save Academic Risk Settings with Audit Trail.
     */
    public static function saveSettings(mysqli $conn, int $institutionId, array $data, string $userEmail, ?int $sessionId = null): array {
        if (!self::sessionBelongsToInstitution($conn, $institutionId, $sessionId)) {
            return ['success' => false, 'message' => 'Session not found or access denied.'];
        }

        $validation = self::validateSettings($data);
        if (!$validation['valid']) {
            return ['success' => false, 'message' => implode(' ', $validation['errors'])];
        }

        $oldSettings = self::getEffectiveSettings($conn, $institutionId, $sessionId);

        $enableAvg      = !empty($data['enable_min_average']) ? 1 : 0;
        $avgSource      = ($data['min_average_source'] ?? 'baseline') === 'custom' ? 'custom' : 'baseline';
        $customAvg      = $avgSource === 'custom' ? floatval($data['custom_min_average'] ?? 50) : null;

        $enableFailed   = !empty($data['enable_failed_subjects']) ? 1 : 0;
        $failedSubj     = max(1, intval($data['failed_subjects_threshold'] ?? self::DEFAULT_FAILED_SUBJECTS_THRESHOLD));

        $enableAtt      = !empty($data['enable_min_attendance']) ? 1 : 0;
        $attSource      = ($data['min_attendance_source'] ?? 'institutional') === 'custom' ? 'custom' : 'institutional';
        $customAtt      = $attSource === 'custom' ? floatval($data['custom_min_attendance'] ?? 70) : null;

        $enableDecline  = !empty($data['enable_decline']) ? 1 : 0;
        $decline        = max(1.0, floatval($data['decline_threshold'] ?? self::DEFAULT_DECLINE_THRESHOLD));

        $enableMissing  = !empty($data['enable_missing_assessments']) ? 1 : 0;
        $missing        = max(1, intval($data['missing_assessments_threshold'] ?? self::DEFAULT_MISSING_ASSESSMENTS_THRESHOLD));

        $triggerMode    = in_array($data['trigger_mode'] ?? 'any', ['any', 'min_2', 'all'], true) ? $data['trigger_mode'] : 'any';

        // Check if existing record
        $checkSql = "SELECT id FROM academic_risk_settings WHERE institution_id = ? AND " . 
                    ($sessionId !== null && $sessionId > 0 ? "session_id = ?" : "session_id IS NULL");
        $chkStmt = $conn->prepare($checkSql);
        if ($sessionId !== null && $sessionId > 0) {
            $chkStmt->bind_param("ii", $institutionId, $sessionId);
        } else {
            $chkStmt->bind_param("i", $institutionId);
        }
        $chkStmt->execute();
        $existing = $chkStmt->get_result()->fetch_assoc();
        $chkStmt->close();

        if ($existing) {
            $sql = "UPDATE academic_risk_settings SET 
                        enable_min_average = ?,
                        min_average_source = ?,
                        custom_min_average = ?,
                        enable_failed_subjects = ?,
                        failed_subjects_threshold = ?,
                        enable_min_attendance = ?,
                        min_attendance_source = ?,
                        custom_min_attendance = ?,
                        enable_decline = ?,
                        decline_threshold = ?,
                        enable_missing_assessments = ?,
                        missing_assessments_threshold = ?,
                        trigger_mode = ?,
                        updated_at = NOW()
                    WHERE id = ? AND institution_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "isdiiisdidiisii",
                $enableAvg, $avgSource, $customAvg,
                $enableFailed, $failedSubj,
                $enableAtt, $attSource, $customAtt,
                $enableDecline, $decline,
                $enableMissing, $missing,
                $triggerMode,
                $existing['id'], $institutionId
            );
        } else {
            $sql = "INSERT INTO academic_risk_settings (
                        institution_id, session_id,
                        enable_min_average, min_average_source, custom_min_average,
                        enable_failed_subjects, failed_subjects_threshold,
                        enable_min_attendance, min_attendance_source, custom_min_attendance,
                        enable_decline, decline_threshold,
                        enable_missing_assessments, missing_assessments_threshold,
                        trigger_mode
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "iiisdiiisdidiss",
                $institutionId, $sessionId,
                $enableAvg, $avgSource, $customAvg,
                $enableFailed, $failedSubj,
                $enableAtt, $attSource, $customAtt,
                $enableDecline, $decline,
                $enableMissing, $missing,
                $triggerMode
            );
        }

        if (!$stmt || !$stmt->execute()) {
            $err = $stmt ? $stmt->error : $conn->error;
            if ($stmt) $stmt->close();
            return ['success' => false, 'message' => "Database update failed: $err"];
        }
        $stmt->close();

        // Audit Trail
        $newEffective = self::getEffectiveSettings($conn, $institutionId, $sessionId);
        $auditDetails = "Academic Risk Policy Updated:\n" .
                        "• Academic Average: " . ($enableAvg ? "ON ({$newEffective['min_average_label']})" : "OFF") . "\n" .
                        "• Failed Subjects: " . ($enableFailed ? "ON (Threshold: {$newEffective['effective_failed_subjects']})" : "OFF") . "\n" .
                        "• Attendance: " . ($enableAtt ? "ON ({$newEffective['min_attendance_label']})" : "OFF") . "\n" .
                        "• Trigger Strategy: " . strtoupper($triggerMode);

        logAdminAction($conn, $institutionId, $userEmail, "ACADEMIC_RISK_POLICY_UPDATED", $auditDetails);

        return [
            'success'   => true,
            'message'   => 'Academic Risk Policy updated successfully.',
            'settings'  => $newEffective
        ];
    }

    /**
     * Reset Academic Risk Settings to baseline defaults.
     */
    public static function resetSettings(mysqli $conn, int $institutionId, string $userEmail, ?int $sessionId = null): array {
        if (!self::sessionBelongsToInstitution($conn, $institutionId, $sessionId)) {
            return ['success' => false, 'message' => 'Session not found or access denied.'];
        }

        $sql = "DELETE FROM academic_risk_settings WHERE institution_id = ? AND " .
               ($sessionId !== null && $sessionId > 0 ? "session_id = ?" : "session_id IS NULL");
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            if ($sessionId !== null && $sessionId > 0) {
                $stmt->bind_param("ii", $institutionId, $sessionId);
            } else {
                $stmt->bind_param("i", $institutionId);
            }
            $stmt->execute();
            $stmt->close();
        }

        $effective = self::getEffectiveSettings($conn, $institutionId, $sessionId);
        logAdminAction($conn, $institutionId, $userEmail, "ACADEMIC_RISK_POLICY_RESET", "Restored Academic Risk policy to ScholarAIMS baseline defaults.");

        return [
            'success'  => true,
            'message'  => 'Academic Risk Policy restored to baseline defaults.',
            'settings' => $effective
        ];
    }

    /**
     * Deterministically evaluate student academic risk based on valid evidence.
     */
    public static function evaluateStudentRisk(array $studentStats, array $riskSettings): array {
        $academicAvg       = $studentStats['academic_average'] ?? null;
        $academicAvailable = !empty($studentStats['academic_data_available']);
        $gradedCount       = intval($studentStats['graded_assessment_count'] ?? 0);

        $attRate           = isset($studentStats['attendance_rate']) && is_numeric($studentStats['attendance_rate']) ? floatval($studentStats['attendance_rate']) : null;
        $attAvailable      = !empty($studentStats['attendance_data_available']);
        $attComplete       = !empty($studentStats['attendance_data_complete']);

        // 1. Missing Data Guard
        if (!$academicAvailable && !$attAvailable) {
            return [
                'status'                => 'Insufficient Data',
                'is_at_risk'            => false,
                'status_badge_class'    => 'status-insufficient',
                'matched_rules_count'   => 0,
                'applicable_rules_count'=> 0,
                'matched_rules'         => [],
                'unavailable_rules'     => ['Academic Average (No graded assessments)', 'Attendance (No finalized records)'],
                'reasons'               => ['Insufficient academic and attendance evidence in filtered scope']
            ];
        }

        $matchedRules = [];
        $unavailableRules = [];
        $reasons = [];
        $applicableCount = 0;

        // 2. Rule 1: Minimum Academic Average
        if (!empty($riskSettings['enable_min_average'])) {
            if ($academicAvailable && $academicAvg !== null) {
                $applicableCount++;
                $minAvg = (float)($riskSettings['effective_min_average'] ?? self::SCHOLARAIMS_BASELINE_PASS_MARK);
                if ($academicAvg < $minAvg) {
                    $matchedRules[] = 'academic_average';
                    $reasons[] = "Academic average (" . round($academicAvg, 1) . "%) is below required threshold (" . round($minAvg, 1) . "%)";
                }
            } else {
                $unavailableRules[] = 'Academic Average (No graded assessments)';
            }
        }

        // 3. Rule 2: Failed Subjects Threshold
        if (!empty($riskSettings['enable_failed_subjects'])) {
            $subjectRecordsCount = intval($studentStats['assessed_subjects_count'] ?? 0);
            if ($subjectRecordsCount > 0) {
                $applicableCount++;
                $failThreshold = intval($riskSettings['effective_failed_subjects'] ?? self::DEFAULT_FAILED_SUBJECTS_THRESHOLD);
                $failedCount = intval($studentStats['failed_subjects_count'] ?? 0);
                if ($failedCount >= $failThreshold) {
                    $matchedRules[] = 'failed_subjects';
                    $reasons[] = "Failed in $failedCount subjects (threshold: $failThreshold)";
                }
            } else {
                $unavailableRules[] = 'Failed Subjects (No subject marks recorded)';
            }
        }

        // 4. Rule 3: Minimum Attendance Rate
        if (!empty($riskSettings['enable_min_attendance'])) {
            if ($attAvailable && $attComplete && $attRate !== null) {
                $applicableCount++;
                $minAtt = (float)($riskSettings['effective_min_attendance'] ?? self::SCHOLARAIMS_BASELINE_ATTENDANCE);
                if ($attRate < $minAtt) {
                    $matchedRules[] = 'attendance';
                    $reasons[] = "Attendance rate (" . round($attRate, 1) . "%) is below required minimum (" . round($minAtt, 1) . "%)";
                }
            } else {
                $unavailableRules[] = 'Attendance (Incomplete or unrecorded sessions)';
            }
        }

        // 5. Rule 4: Performance Decline (Optional / Disabled by default)
        if (!empty($riskSettings['enable_decline'])) {
            if (!empty($studentStats['decline_data_available'])) {
                $applicableCount++;
                $declineThreshold = (float)($riskSettings['effective_decline'] ?? self::DEFAULT_DECLINE_THRESHOLD);
                $actualDecline = floatval($studentStats['performance_decline'] ?? 0);
                if ($actualDecline >= $declineThreshold) {
                    $matchedRules[] = 'decline';
                    $reasons[] = "Academic performance declined by " . round($actualDecline, 1) . "% compared to previous term (threshold: $declineThreshold%)";
                }
            } else {
                $unavailableRules[] = 'Performance Decline (No comparable historical period)';
            }
        }

        // 6. Rule 5: Missing Assessments (Optional / Disabled by default)
        if (!empty($riskSettings['enable_missing_assessments'])) {
            if (!empty($studentStats['expected_assessments_available'])) {
                $applicableCount++;
                $missingThreshold = intval($riskSettings['effective_missing_assessments'] ?? self::DEFAULT_MISSING_ASSESSMENTS_THRESHOLD);
                $missingCount = intval($studentStats['missing_assessments_count'] ?? 0);
                if ($missingCount >= $missingThreshold) {
                    $matchedRules[] = 'missing_assessments';
                    $reasons[] = "Missing $missingCount scheduled assessments (threshold: $missingThreshold)";
                }
            } else {
                $unavailableRules[] = 'Missing Assessments (Assessment schedule incomplete)';
            }
        }

        // 7. No Applicable Rules Guard
        if ($applicableCount === 0) {
            return [
                'status'                => 'Insufficient Data',
                'is_at_risk'            => false,
                'status_badge_class'    => 'status-insufficient',
                'matched_rules_count'   => 0,
                'applicable_rules_count'=> 0,
                'matched_rules'         => [],
                'unavailable_rules'     => $unavailableRules,
                'reasons'               => ['No active risk rules have sufficient evidence to evaluate']
            ];
        }

        // 8. Trigger Mode Evaluation
        $triggerMode = $riskSettings['trigger_mode'] ?? 'any';
        $matchedCount = count($matchedRules);
        $isAtRisk = false;

        if ($triggerMode === 'any') {
            $isAtRisk = ($matchedCount >= 1);
        } elseif ($triggerMode === 'min_2') {
            $isAtRisk = ($matchedCount >= 2);
        } elseif ($triggerMode === 'all') {
            $isAtRisk = ($matchedCount === $applicableCount);
        }

        return [
            'status'                => $isAtRisk ? 'At Risk' : 'Good Standing',
            'is_at_risk'            => $isAtRisk,
            'status_badge_class'    => $isAtRisk ? 'status-at-risk' : 'status-good',
            'matched_rules_count'   => $matchedCount,
            'applicable_rules_count'=> $applicableCount,
            'matched_rules'         => $matchedRules,
            'unavailable_rules'     => $unavailableRules,
            'reasons'               => $reasons
        ];
    }
}
