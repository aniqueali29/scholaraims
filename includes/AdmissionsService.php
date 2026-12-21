<?php
require_once __DIR__ . '/AcademicShiftService.php';
/**
 * ScholarAIMS - Admissions & Registration Management Service
 * Encapsulates online application review, document inspection, fuzzy department matching,
 * automated student enrollment, and sanitized CSV exports.
 */

if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution if constants aren't defined
}

require_once(__DIR__ . '/email_service.php');
require_once(__DIR__ . '/StaffPasswordTokenService.php');
require_once(__DIR__ . '/student_security_helpers.php');
require_once(__DIR__ . '/audit_helpers.php');
require_once(__DIR__ . '/AdmissionApplicantIdentity.php');
require_once(__DIR__ . '/AcademicClassService.php');
require_once(__DIR__ . '/ProgramCapacityService.php');

class AdmissionsService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private int $currentUserId;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, int $currentUserId = 0) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->currentUserId = $currentUserId;
    }

    /**
     * Retrieve paginated admissions submissions with filters and global stats
     */
    public function getOverview(array $filters = [], int $page = 1, int $perPage = 100): array {
        $search = trim($filters['search'] ?? '');
        $status_filter = trim($filters['status'] ?? '');
        $archive_filter = ($filters['archive'] ?? '') === 'archived' ? 'archived' : 'active';
        $assigneeFilter = trim((string)($filters['assignee'] ?? ''));
        $unassignedOnly = $assigneeFilter === 'unassigned' ? 1 : 0;
        $assigneeId = $assigneeFilter === 'mine' ? $this->currentUserId : (ctype_digit($assigneeFilter) ? (int)$assigneeFilter : 0);
        $documentFilter = trim((string)($filters['document_status'] ?? ''));
        if (!in_array($documentFilter, ['', 'pending', 'complete', 'verified', 'failed'], true)) $documentFilter = '';
        $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($filters['date_from'] ?? '')) ? (string)$filters['date_from'] : '';
        $dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($filters['date_to'] ?? '')) ? (string)$filters['date_to'] : '';
        $scoreMin = is_numeric($filters['score_min'] ?? null) ? max(0, min(100, (float)$filters['score_min'])) : null;
        $scoreMax = is_numeric($filters['score_max'] ?? null) ? max(0, min(100, (float)$filters['score_max'])) : null;
        $session_filter = filter_var($filters['session_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        if (!in_array($status_filter, ['', 'pending', 'under_review', 'approved', 'enrolled', 'rejected', 'withdrawn', 'duplicate'], true)) {
            $status_filter = '';
        }

        $clauses = ['sess.institution_id = ?', $archive_filter === 'archived' ? 's.archived_at IS NOT NULL' : 's.archived_at IS NULL'];
        $types = 'i';
        $values = [$this->institutionId];
        if ($search !== '') { $clauses[] = "(s.reference_id LIKE ? OR EXISTS (SELECT 1 FROM reg_submission_data rd WHERE rd.submission_id = s.id AND rd.field_value LIKE ?))"; $types .= 'ss'; $values[] = "%$search%"; $values[] = "%$search%"; }
        if ($status_filter !== '') { $clauses[] = 's.status = ?'; $types .= 's'; $values[] = $status_filter; }
        if ($session_filter > 0) { $clauses[] = 's.session_id = ?'; $types .= 'i'; $values[] = $session_filter; }
        if ($assigneeId > 0) { $clauses[] = 's.assigned_to_user_id = ?'; $types .= 'i'; $values[] = $assigneeId; }
        if ($unassignedOnly) $clauses[] = 's.assigned_to_user_id IS NULL';
        if ($documentFilter !== '') { $clauses[] = 's.document_status = ?'; $types .= 's'; $values[] = $documentFilter; }
        if ($dateFrom !== '') { $clauses[] = 'DATE(s.created_at) >= ?'; $types .= 's'; $values[] = $dateFrom; }
        if ($dateTo !== '') { $clauses[] = 'DATE(s.created_at) <= ?'; $types .= 's'; $values[] = $dateTo; }
        if ($scoreMin !== null) { $clauses[] = 's.evaluation_score >= ?'; $types .= 'd'; $values[] = $scoreMin; }
        if ($scoreMax !== null) { $clauses[] = 's.evaluation_score <= ?'; $types .= 'd'; $values[] = $scoreMax; }
        $where_sql = ' WHERE ' . implode(' AND ', $clauses);
        $bind = static function (mysqli_stmt $stmt, string $bindTypes, array $bindValues): void {
            $refs = [];
            foreach ($bindValues as $key => $value) $refs[$key] = &$bindValues[$key];
            $stmt->bind_param($bindTypes, ...$refs);
        };

        // Count Total
        $count_stmt = $this->conn->prepare("SELECT COUNT(*) AS total FROM reg_submissions s JOIN academic_sessions sess ON s.session_id = sess.id $where_sql");
        $bind($count_stmt, $types, $values);
        $count_stmt->execute();
        $total_records = (int)($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $count_stmt->close();
        $total_pages = max(1, ceil($total_records / $perPage));
        $page = min($page, $total_pages);
        $offset = ($page - 1) * $perPage;

        // Read the applicant name in the listing query instead of once per row.
        $sql = "SELECT s.*, sess.name AS session_name, st.roll_no AS enrolled_roll_no, reviewer.name AS reviewer_name,
                    t.name AS technology_name, t.seat_capacity AS technology_seat_capacity,
                    COALESCE((
                        SELECT rd.field_value
                        FROM reg_submission_data rd
                        WHERE rd.submission_id = s.id AND rd.field_name LIKE '%name%'
                        ORDER BY CASE LOWER(rd.field_name)
                            WHEN 'full_name' THEN 0
                            WHEN 'name' THEN 1
                            ELSE 2
                        END, rd.id ASC
                        LIMIT 1
                    ), 'Unknown Applicant') AS applicant_name
                FROM reg_submissions s
                JOIN academic_sessions sess ON s.session_id = sess.id
                LEFT JOIN students st ON st.id = s.student_id AND st.institution_id = sess.institution_id
                LEFT JOIN users reviewer ON reviewer.id = s.assigned_to_user_id AND reviewer.institution_id = sess.institution_id
                LEFT JOIN (technologies t JOIN departments dt ON t.dept_id = dt.id) ON t.id = s.technology_id AND dt.institution_id = sess.institution_id
                $where_sql
                ORDER BY s.created_at DESC
                LIMIT ? OFFSET ?";
        $submissions_stmt = $this->conn->prepare($sql);
        $bind($submissions_stmt, $types . 'ii', array_merge($values, [$perPage, $offset]));
        $submissions_stmt->execute();
        $submissions = $submissions_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $submissions_stmt->close();

        // Global KPI Stats (unpaginated with current filters)
        $stats_sql = "SELECT
            COUNT(CASE WHEN s.status = 'pending' THEN 1 END) as pending_count,
            COUNT(CASE WHEN s.status = 'under_review' THEN 1 END) as under_review_count,
            COUNT(CASE WHEN s.status = 'approved' THEN 1 END) as approved_count,
            COUNT(CASE WHEN s.status = 'enrolled' THEN 1 END) as enrolled_count,
            AVG(s.evaluation_score) as avg_score,
            COUNT(*) as total
            FROM reg_submissions s
            JOIN academic_sessions sess ON s.session_id = sess.id
            $where_sql";
        $stats_stmt = $this->conn->prepare($stats_sql);
        $bind($stats_stmt, $types, $values);
        $stats_stmt->execute();
        $stats_res = $stats_stmt->get_result()->fetch_assoc() ?: [];
        $stats_stmt->close();

        // Available Academic Sessions
        $available_sessions = [];
        $sess_stmt = $this->conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        if ($sess_stmt) {
            $sess_stmt->bind_param("i", $this->institutionId);
            $sess_stmt->execute();
            $sess_res = $sess_stmt->get_result();
            while ($sr = $sess_res->fetch_assoc()) $available_sessions[] = $sr;
            $sess_stmt->close();
        }

        $reviewers = [];
        $reviewerStmt = $this->conn->prepare("SELECT id, name, email FROM users WHERE institution_id = ? AND role NOT IN ('student','parent') AND blocked = 0 ORDER BY name");
        if ($reviewerStmt) {
            $reviewerStmt->bind_param('i', $this->institutionId);
            $reviewerStmt->execute();
            $reviewers = $reviewerStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $reviewerStmt->close();
        }

        return [
            'submissions'        => $submissions,
            'total_records'      => $total_records,
            'total_pages'        => $total_pages,
            'page'               => $page,
            'per_page'           => $perPage,
            'offset'             => $offset,
            'total_overall'      => intval($stats_res['total'] ?? 0),
            'pending_count'      => intval($stats_res['pending_count'] ?? 0),
            'under_review_count' => intval($stats_res['under_review_count'] ?? 0),
            'approved_count'     => intval($stats_res['approved_count'] ?? 0),
            'enrolled_count'     => intval($stats_res['enrolled_count'] ?? 0),
            'avg_score'          => floatval($stats_res['avg_score'] ?? 0),
            'available_sessions' => $available_sessions,
            'search'             => $search,
            'status_filter'      => $status_filter,
            'archive_filter'     => $archive_filter,
            'assignee_filter'    => $assigneeFilter,
            'reviewers'          => $reviewers,
            'document_filter'    => $documentFilter,
            'date_from'          => $dateFrom,
            'date_to'            => $dateTo,
            'score_min'          => $scoreMin,
            'score_max'          => $scoreMax,
            'session_filter'     => $session_filter,
            'funnel'             => $this->getAdmissionsFunnel($filters),
            'seat_quotas'        => $this->getProgramSeatQuotas($session_filter)
        ];
    }

    /**
     * Update application status (approve / reject) with real-time seat quota verification
     */
    public function updateStatus(int $submissionId, string $status, ?string $reason, string $userEmail, ?int $targetTechId = null, bool $overrideQuota = false): array {
        $status = strtolower(trim($status));
        if (!in_array($status, ['pending', 'under_review', 'approved', 'rejected', 'withdrawn', 'duplicate'], true)) {
            return ['success' => false, 'message' => 'Invalid admission status.'];
        }

        $this->conn->begin_transaction();
        try {
            // Ownership Check & Lock
            $check = $this->conn->prepare("
                SELECT s.id, s.status, s.document_status, s.session_id, s.technology_id
                FROM reg_submissions s
                JOIN academic_sessions sess ON s.session_id = sess.id
                WHERE s.id = ? AND sess.institution_id = ?
                FOR UPDATE
            ");
            $check->bind_param("ii", $submissionId, $this->institutionId);
            $check->execute();
            $submission = $check->get_result()->fetch_assoc();
            if (!$submission) {
                $check->close();
                throw new Exception('Unauthorized or application not found.');
            }
            $check->close();

            $transitions = [
                'pending' => ['under_review', 'rejected', 'withdrawn', 'duplicate'],
                'under_review' => ['pending', 'approved', 'rejected', 'withdrawn', 'duplicate'],
            ];
            $currentStatus = $submission['status'];
            if ($status !== $currentStatus && !in_array($status, $transitions[$currentStatus] ?? [], true)) {
                throw new DomainException("Applications cannot move from {$currentStatus} to {$status}.");
            }
            if ($status === 'approved' && $submission['document_status'] !== 'verified') {
                throw new DomainException('Verify the applicant documents before approval.');
            }

            // Resolve and check program seat capacity when approving
            $techId = null;
            if ($status === 'approved') {
                $techId = $this->resolveSubmissionTechnology($submissionId, $targetTechId ?: (int)($submission['technology_id'] ?? 0));
                if ($techId && $techId > 0) {
                    require_once __DIR__ . '/ProgramCapacityService.php';
                    $capSvc = new ProgramCapacityService($this->conn, $this->institutionId, (int)$submission['session_id']);
                    $capSvc->assertAndLockSeat(
                        $techId,
                        (int)$submission['session_id'],
                        $submissionId,
                        $overrideQuota,
                        $reason,
                        $userEmail
                    );
                }
            }

            if ($status === 'approved') {
                if ($techId && $techId > 0) {
                    $stmt = $this->conn->prepare("UPDATE reg_submissions SET status = ?, technology_id = ? WHERE id = ?");
                    $stmt->bind_param("sii", $status, $techId, $submissionId);
                } else {
                    $stmt = $this->conn->prepare("UPDATE reg_submissions SET status = ?, technology_id = NULL WHERE id = ?");
                    $stmt->bind_param("si", $status, $submissionId);
                }
            } else {
                $stmt = $this->conn->prepare("UPDATE reg_submissions SET status = ? WHERE id = ?");
                $stmt->bind_param("si", $status, $submissionId);
            }
            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }
            $stmt->close();

            $identity = $this->loadApplicantIdentity($submissionId);
            $email = $identity['email'];
            $name = $identity['name'] !== '' ? $identity['name'] : 'Applicant';
            $reasonText = $reason ?: 'Not specified';

            if ($status === 'rejected') {
                logAdminAction($this->conn, $this->institutionId, $userEmail, "ADMISSION_STATUS_UPDATE", "Rejected admission application ID: $submissionId (Applicant: $name) for reason: $reasonText");
            } else {
                logAdminAction($this->conn, $this->institutionId, $userEmail, "ADMISSION_STATUS_UPDATE", "Updated admission application ID: $submissionId status to: $status");
            }
            $activityMessage = 'Status changed from ' . str_replace('_', ' ', $currentStatus) . ' to ' . str_replace('_', ' ', $status) . '.';
            if ($status === 'rejected' && $reasonText !== 'Not specified') $activityMessage .= ' Reason: ' . $reasonText;
            $this->recordActivity($submissionId, 'status', $activityMessage, $userEmail);

            $emailDelivery = ['status' => 'skipped', 'accepted' => false, 'message' => 'No rejection email was required.'];
            if ($status === 'rejected' && !empty($email)) {
                $emailDelivery = EmailService::sendApplicationRejected(
                    $this->institutionId,
                    $email,
                    $name,
                    $reasonText,
                    [
                        'transactional_outbox' => true,
                        'business_type' => 'snapshot',
                        'business_id' => 'admission-rejection-' . $submissionId,
                    ]
                );
                if (($emailDelivery['status'] ?? '') === 'failed') {
                    throw new RuntimeException('Rejection email could not be staged for delivery.');
                }
            }

            $this->conn->commit();
            $emailDelivery = EmailService::dispatchStagedResult($this->institutionId, $emailDelivery);

            return ['success' => true, 'email_delivery' => $emailDelivery];
        } catch (DomainException | InvalidArgumentException $e) {
            $this->conn->rollback();
            $validationMsg = $e->getMessage();
            return ['success' => false, 'message' => $validationMsg];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Admission status update failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Unable to update admission status. Please try again.'];
        }
    }

    /**
     * Admissions Funnel Aggregation & Stage Yield Analytics
     */
    public function getAdmissionsFunnel(array $filters = []): array {
        $sessionId = filter_var($filters['session_id'] ?? ($this->activeSessionId ?? 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($filters['date_from'] ?? '')) ? (string)$filters['date_from'] : '';
        $dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($filters['date_to'] ?? '')) ? (string)$filters['date_to'] : '';

        $clauses = ['sess.institution_id = ?', 's.archived_at IS NULL'];
        $types = 'i';
        $values = [$this->institutionId];

        if ($sessionId > 0) {
            $clauses[] = 's.session_id = ?';
            $types .= 'i';
            $values[] = $sessionId;
        }
        if ($dateFrom !== '') {
            $clauses[] = 'DATE(s.created_at) >= ?';
            $types .= 's';
            $values[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $clauses[] = 'DATE(s.created_at) <= ?';
            $types .= 's';
            $values[] = $dateTo;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $clauses);

        $sql = "SELECT
            COUNT(s.id) as total_submitted,
            COUNT(CASE WHEN s.status = 'under_review' OR (s.assigned_to_user_id IS NOT NULL AND s.status = 'pending') THEN 1 END) as stage_under_review,
            COUNT(CASE WHEN s.document_status = 'verified' THEN 1 END) as stage_docs_verified,
            COUNT(CASE WHEN s.status IN ('approved', 'enrolled') THEN 1 END) as stage_approved,
            COUNT(CASE WHEN s.status = 'enrolled' OR s.student_id IS NOT NULL THEN 1 END) as stage_enrolled,
            COUNT(CASE WHEN s.status = 'rejected' THEN 1 END) as drop_rejected,
            COUNT(CASE WHEN s.status = 'withdrawn' THEN 1 END) as drop_withdrawn,
            COUNT(CASE WHEN s.status = 'duplicate' THEN 1 END) as drop_duplicate
            FROM reg_submissions s
            JOIN academic_sessions sess ON s.session_id = sess.id
            $whereSql";

        $stmt = $this->conn->prepare($sql);
        $refs = [];
        foreach ($values as $k => $v) $refs[$k] = &$values[$k];
        $stmt->bind_param($types, ...$refs);
        $stmt->execute();
        $funnel = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $submitted = (int)($funnel['total_submitted'] ?? 0);
        $underReview = (int)($funnel['stage_under_review'] ?? 0);
        $docsVerified = (int)($funnel['stage_docs_verified'] ?? 0);
        $approved = (int)($funnel['stage_approved'] ?? 0);
        $enrolled = (int)($funnel['stage_enrolled'] ?? 0);
        $rejected = (int)($funnel['drop_rejected'] ?? 0);
        $withdrawn = (int)($funnel['drop_withdrawn'] ?? 0);
        $duplicate = (int)($funnel['drop_duplicate'] ?? 0);

        // Stage conversion calculations (strictly bounded to 0-100%)
        $submittedToReviewPct = $submitted > 0 ? min(100.0, round(($underReview / $submitted) * 100, 1)) : 0.0;
        $reviewToVerifiedPct = $submitted > 0 ? min(100.0, round(($docsVerified / $submitted) * 100, 1)) : 0.0;
        $verifiedToApprovedPct = $docsVerified > 0 ? min(100.0, round(($approved / $docsVerified) * 100, 1)) : ($submitted > 0 ? min(100.0, round(($approved / $submitted) * 100, 1)) : 0.0);
        $approvedToEnrolledPct = $approved > 0 ? min(100.0, round(($enrolled / $approved) * 100, 1)) : 0.0;
        $overallYieldPct = $submitted > 0 ? min(100.0, round(($enrolled / $submitted) * 100, 1)) : 0.0;

        // Program breakdown
        $programSql = "SELECT
            COALESCE(t.name, 'General / Unassigned') as program_name,
            COALESCE(t.id, 0) as technology_id,
            COALESCE(t.seat_capacity, 0) as seat_capacity,
            COUNT(s.id) as total_applications,
            COUNT(CASE WHEN s.status = 'approved' THEN 1 END) as approved_count,
            COUNT(CASE WHEN s.status = 'enrolled' OR s.student_id IS NOT NULL THEN 1 END) as enrolled_count
            FROM reg_submissions s
            JOIN academic_sessions sess ON s.session_id = sess.id
            LEFT JOIN (technologies t JOIN departments dt ON t.dept_id = dt.id) ON s.technology_id = t.id AND dt.institution_id = sess.institution_id
            $whereSql
            GROUP BY COALESCE(t.id, 0), COALESCE(t.name, 'General / Unassigned'), COALESCE(t.seat_capacity, 0)
            ORDER BY total_applications DESC";
        $progStmt = $this->conn->prepare($programSql);
        $progStmt->bind_param($types, ...$refs);
        $progStmt->execute();
        $programBreakdown = $progStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $progStmt->close();
        $capacityService = new ProgramCapacityService($this->conn, $this->institutionId, $this->activeSessionId);
        $capacitySessionId = !empty($filters['session_id']) ? (int)$filters['session_id'] : $this->activeSessionId;
        foreach ($programBreakdown as &$programRow) {
            $technologyId = (int)($programRow['technology_id'] ?? 0);
            if ($technologyId <= 0) {
                continue;
            }
            $capacity = $capacityService->getProgramCapacity($technologyId, $capacitySessionId);
            foreach (['seat_capacity', 'enrolled_count', 'reserved_count', 'occupancy', 'available_seats', 'is_unlimited', 'is_full', 'is_near_full', 'occupancy_pct', 'can_register'] as $field) {
                $programRow[$field] = $capacity[$field];
            }
        }
        unset($programRow);

        return [
            'stages' => [
                'submitted'     => $submitted,
                'under_review'  => $underReview,
                'docs_verified' => $docsVerified,
                'approved'      => $approved,
                'enrolled'      => $enrolled,
            ],
            'dropoffs' => [
                'rejected'  => $rejected,
                'withdrawn' => $withdrawn,
                'duplicate' => $duplicate,
            ],
            'conversions' => [
                'submitted_to_review'   => $submittedToReviewPct,
                'review_to_verified'    => $reviewToVerifiedPct,
                'verified_to_approved'  => $verifiedToApprovedPct,
                'approved_to_enrolled'  => $approvedToEnrolledPct,
                'overall_yield'         => $overallYieldPct,
            ],
            'program_breakdown' => $programBreakdown,
        ];
    }

    /**
     * Program Seat Capacity & Real-Time Admissions Quota Allocation
     */
    public function getProgramSeatQuotas(?int $sessionId = null): array {
        require_once __DIR__ . '/ProgramCapacityService.php';
        $capSvc = new ProgramCapacityService($this->conn, $this->institutionId, $this->activeSessionId);
        return $capSvc->getProgramSeatQuotas($sessionId);
    }

    /**
     * Resolve technology for a submission from data or explicit ID
     */
    public function resolveSubmissionTechnology(int $submissionId, ?int $techId = null): ?int {
        if ($techId && $techId > 0) {
            $chk = $this->conn->prepare("SELECT t.id FROM technologies t JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ?");
            $chk->bind_param("ii", $techId, $this->institutionId);
            $chk->execute();
            $valid = (bool)$chk->get_result()->fetch_assoc();
            $chk->close();
            if ($valid) return $techId;
        }

        // Check if submission already has valid technology_id belonging to this institution
        $chkSub = $this->conn->prepare("
            SELECT s.technology_id
            FROM reg_submissions s
            JOIN academic_sessions sess ON s.session_id = sess.id
            JOIN technologies t ON s.technology_id = t.id
            JOIN departments d ON t.dept_id = d.id
            WHERE s.id = ? AND sess.institution_id = ? AND d.institution_id = ?
        ");
        $chkSub->bind_param("iii", $submissionId, $this->institutionId, $this->institutionId);
        $chkSub->execute();
        $subRow = $chkSub->get_result()->fetch_assoc();
        $chkSub->close();
        if (!empty($subRow['technology_id'])) {
            return (int)$subRow['technology_id'];
        }

        // Try fuzzy match from reg_submission_data
        $dataStmt = $this->conn->prepare("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ?");
        $dataStmt->bind_param("i", $submissionId);
        $dataStmt->execute();
        $res = $dataStmt->get_result();
        $tname = '';
        while ($r = $res->fetch_assoc()) {
            $k = strtolower($r['field_name']);
            if (strpos($k, 'tech') !== false || strpos($k, 'course') !== false ||
                strpos($k, 'program') !== false || strpos($k, 'interest') !== false ||
                strpos($k, 'select') !== false || strpos($k, 'major') !== false) {
                $tname = trim($r['field_value']);
                break;
            }
        }
        $dataStmt->close();

        if ($tname !== '') {
            $allTechs = $this->conn->query("SELECT t.id, t.name FROM technologies t JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE d.institution_id = {$this->institutionId}");
            if ($allTechs) {
                $bestId = null;
                $bestScore = 0;
                while ($at = $allTechs->fetch_assoc()) {
                    if (strtolower($at['name']) === strtolower($tname)) {
                        return (int)$at['id'];
                    }
                    if (stripos($at['name'], $tname) !== false || stripos($tname, $at['name']) !== false) {
                        if (90 > $bestScore) { $bestScore = 90; $bestId = (int)$at['id']; }
                        continue;
                    }
                    similar_text(strtolower($tname), strtolower($at['name']), $pct);
                    if ($pct >= 50 && $pct > $bestScore) {
                        $bestScore = $pct;
                        $bestId = (int)$at['id'];
                    }
                }
                if ($bestId) return $bestId;
            }
        }

        return null;
    }

    public function setArchived(int $submissionId, bool $archived, string $userEmail): array {
        $stmt = $this->conn->prepare("
            UPDATE reg_submissions s
            JOIN academic_sessions sess ON sess.id = s.session_id
            SET s.archived_at = IF(? = 1, CURRENT_TIMESTAMP, NULL)
            WHERE s.id = ? AND sess.institution_id = ? AND s.status <> 'enrolled'
        ");
        if (!$stmt) return ['success' => false, 'message' => 'Unable to prepare the archive update.'];
        $archiveValue = $archived ? 1 : 0;
        $stmt->bind_param('iii', $archiveValue, $submissionId, $this->institutionId);
        $ok = $stmt->execute();
        $changed = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$ok || !$changed) {
            return ['success' => false, 'message' => 'Application not found, unchanged, or protected from archiving.'];
        }
        $action = $archived ? 'ADMISSION_ARCHIVE' : 'ADMISSION_RESTORE';
        logAdminAction($this->conn, $this->institutionId, $userEmail, $action, ($archived ? 'Archived' : 'Restored') . " admission application ID: $submissionId");
        $this->recordActivity($submissionId, $archived ? 'archived' : 'restored', $archived ? 'Application archived.' : 'Application restored.', $userEmail);
        return ['success' => true];
    }

    public function updateDocumentStatus(int $submissionId, string $status, string $userEmail): array {
        $status = strtolower(trim($status));
        if (!in_array($status, ['pending', 'complete', 'verified', 'failed'], true)) {
            return ['success' => false, 'message' => 'Invalid document status.'];
        }
        $stmt = $this->conn->prepare("
            UPDATE reg_submissions s
            JOIN academic_sessions sess ON sess.id = s.session_id
            SET s.document_status = ?
            WHERE s.id = ? AND sess.institution_id = ? AND s.archived_at IS NULL
        ");
        if (!$stmt) return ['success' => false, 'message' => 'Unable to prepare the document update.'];
        $stmt->bind_param('sii', $status, $submissionId, $this->institutionId);
        $ok = $stmt->execute();
        $stmt->close();
        $found = $this->submissionBelongsToInstitution($submissionId, true);
        if (!$ok || !$found) return ['success' => false, 'message' => 'Application not found or access denied.'];
        logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_DOCUMENT_STATUS', "Set admission application ID: $submissionId document status to: $status");
        $this->recordActivity($submissionId, 'documents', 'Document status changed to ' . str_replace('_', ' ', $status) . '.', $userEmail);
        return ['success' => true];
    }

    public function addInternalNote(int $submissionId, string $note, string $userEmail): array {
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 2000) {
            return ['success' => false, 'message' => 'Internal notes must contain between 1 and 2000 characters.'];
        }
        if (!$this->submissionBelongsToInstitution($submissionId)) {
            return ['success' => false, 'message' => 'Application not found or access denied.'];
        }
        if (!$this->recordActivity($submissionId, 'note', $note, $userEmail)) {
            return ['success' => false, 'message' => 'Unable to save the internal note.'];
        }
        return ['success' => true];
    }

    public function assignReviewer(int $submissionId, int $reviewerId, string $userEmail): array {
        $reviewerName = 'Unassigned';
        if ($reviewerId > 0) {
            $reviewerStmt = $this->conn->prepare("SELECT name FROM users WHERE id = ? AND institution_id = ? AND role NOT IN ('student','parent') AND blocked = 0");
            $reviewerStmt->bind_param('ii', $reviewerId, $this->institutionId);
            $reviewerStmt->execute();
            $reviewer = $reviewerStmt->get_result()->fetch_assoc();
            $reviewerStmt->close();
            if (!$reviewer) return ['success' => false, 'message' => 'The selected reviewer is invalid.'];
            $reviewerName = $reviewer['name'];
        }

        $stmt = $this->conn->prepare("
            UPDATE reg_submissions s
            JOIN academic_sessions sess ON sess.id = s.session_id
            SET s.assigned_to_user_id = NULLIF(?, 0), s.assigned_at = IF(? > 0, CURRENT_TIMESTAMP, NULL)
            WHERE s.id = ? AND sess.institution_id = ? AND s.archived_at IS NULL
        ");
        $stmt->bind_param('iiii', $reviewerId, $reviewerId, $submissionId, $this->institutionId);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok || !$this->submissionBelongsToInstitution($submissionId, true)) {
            return ['success' => false, 'message' => 'Application not found or access denied.'];
        }
        $this->recordActivity($submissionId, 'assignment', $reviewerId > 0 ? "Assigned to $reviewerName." : 'Reviewer assignment removed.', $userEmail);
        return ['success' => true];
    }

    /**
     * Get dynamic submission fields for review modal
     */
    public function getSubmissionDetails(int $submissionId): array {
        if (!$this->submissionBelongsToInstitution($submissionId)) {
            return ['success' => false, 'message' => 'Application not found or access denied.'];
        }

        $data = [];
        $stmt = $this->conn->prepare("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ?");
        $stmt->bind_param("i", $submissionId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) $data[] = $row;
        $stmt->close();

        $metaStmt = $this->conn->prepare("
            SELECT s.status, s.document_status, s.archived_at, s.student_id, s.assigned_to_user_id,
                   s.session_id, s.technology_id, s.payment_proof, s.payment_status, s.amount,
                   u.name AS reviewer_name, t.name AS technology_name, t.seat_capacity
            FROM reg_submissions s
            JOIN academic_sessions sess ON sess.id = s.session_id
            LEFT JOIN users u ON u.id = s.assigned_to_user_id AND u.institution_id = sess.institution_id
            LEFT JOIN (technologies t JOIN departments dt ON t.dept_id = dt.id) ON t.id = s.technology_id AND dt.institution_id = sess.institution_id
            WHERE s.id = ? AND sess.institution_id = ?
        ");
        $metaStmt->bind_param('ii', $submissionId, $this->institutionId);
        $metaStmt->execute();
        $submission = $metaStmt->get_result()->fetch_assoc() ?: [];
        $metaStmt->close();

        // Extract and format uploaded documents
        $documents = [];
        foreach ($data as $d) {
            $fn = strtolower($d['field_name']);
            $fv = trim($d['field_value']);
            if ($fv === '') continue;
            $isDocKeyword = (strpos($fn, 'file') !== false || strpos($fn, 'doc') !== false ||
                             strpos($fn, 'upload') !== false || strpos($fn, 'proof') !== false ||
                             strpos($fn, 'image') !== false || strpos($fn, 'photo') !== false ||
                             strpos($fn, 'cnic') !== false || strpos($fn, 'marksheet') !== false ||
                             strpos($fn, 'certificate') !== false);
            $hasExt = preg_match('/\.(jpg|jpeg|png|gif|webp|pdf|doc|docx)$/i', $fv);
            if ($isDocKeyword || $hasExt) {
                $ext = strtolower(pathinfo($fv, PATHINFO_EXTENSION));
                $documents[] = [
                    'field_name' => $d['field_name'],
                    'label'      => ucwords(str_replace(['_', '-'], ' ', $d['field_name'])),
                    'file_path'  => $fv,
                    'is_image'   => in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true),
                    'is_pdf'     => ($ext === 'pdf'),
                    'extension'  => $ext,
                ];
            }
        }
        if (!empty($submission['payment_proof'])) {
            $pp = $submission['payment_proof'];
            $ext = strtolower(pathinfo($pp, PATHINFO_EXTENSION));
            $documents[] = [
                'field_name' => 'payment_proof',
                'label'      => 'Payment Proof / Deposit Slip',
                'file_path'  => $pp,
                'is_image'   => in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true),
                'is_pdf'     => ($ext === 'pdf'),
                'extension'  => $ext,
            ];
        }

        // Program seat quota metrics for this applicant
        $programQuota = null;
        $rawTechId = (int)($submission['technology_id'] ?? 0);
        $techId = $this->resolveSubmissionTechnology($submissionId, $rawTechId > 0 ? $rawTechId : null);
        if ($techId && $techId > 0) {
            $sessId = (int)($submission['session_id'] ?? 0);
            $capacity = (new ProgramCapacityService($this->conn, $this->institutionId, $sessId > 0 ? $sessId : $this->activeSessionId))
                ->getProgramCapacity($techId, $sessId > 0 ? $sessId : null);
            $programQuota = $capacity;
            $programQuota['allocated_seats'] = $capacity['occupancy'];
            $programQuota['is_at_capacity'] = $capacity['is_full'];
        }

        $activity = [];
        $activityStmt = $this->conn->prepare("SELECT event_type, message, actor_email, created_at FROM admission_activity WHERE institution_id = ? AND submission_id = ? ORDER BY created_at DESC, id DESC LIMIT 100");
        $activityStmt->bind_param('ii', $this->institutionId, $submissionId);
        $activityStmt->execute();
        $activity = $activityStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $activityStmt->close();

        return [
            'success'       => true,
            'data'          => $data,
            'submission'    => $submission,
            'documents'     => $documents,
            'program_quota' => $programQuota,
            'activity'      => $activity,
            'duplicates'    => $this->findDuplicateMatches($submissionId, $data)
        ];
    }

    /**
     * Prepare enrollment conversion modal data with fuzzy department/course matching
     */
    public function prepareEnrollment(int $submissionId, ?int $activeSessionId = null): array {
        // Fetch submission basic info
        $sub_stmt = $this->conn->prepare("
            SELECT s.*
            FROM reg_submissions s
            JOIN academic_sessions sess ON s.session_id = sess.id
            WHERE s.id = ? AND sess.institution_id = ?
        ");
        $sub_stmt->bind_param("ii", $submissionId, $this->institutionId);
        $sub_stmt->execute();
        $sub = $sub_stmt->get_result()->fetch_assoc();
        $sub_stmt->close();

        if (!$sub) {
            return ['success' => false, 'message' => 'Application not found'];
        }
        if (!empty($sub['student_id']) || $sub['status'] === 'enrolled') {
            return ['success' => false, 'message' => 'This application has already been enrolled.'];
        }
        if ($sub['status'] !== 'approved') {
            return ['success' => false, 'message' => 'Approve this application before enrollment.'];
        }

        // Fetch submission data for prepopulation
        $data = [];
        $data_stmt = $this->conn->prepare("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ?");
        $data_stmt->bind_param("i", $submissionId);
        $data_stmt->execute();
        $res = $data_stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $key = strtolower(trim($r['field_name']));
            $data[$key] = $r['field_value'];
        }
        $data_stmt->close();
        $identity = $this->loadApplicantIdentity($submissionId);

        // Match Department explicitly if provided
        $dept_id = 0;
        $dept_matched_key = '';
        foreach ($data as $k => $v) {
            if (strpos($k, 'dept') !== false || strpos($k, 'department') !== false) {
                $dname = trim($v);
                $dept_matched_key = $k;
                $dchk = $this->conn->prepare("SELECT id FROM departments WHERE archived_at IS NULL AND (name = ? OR name LIKE ?) AND institution_id = ?");
                $like_dname = '%' . $dname . '%';
                $dchk->bind_param("ssi", $dname, $like_dname, $this->institutionId);
                $dchk->execute();
                $dr = $dchk->get_result()->fetch_assoc();
                if ($dr) {
                    $dept_id = $dr['id'];
                }
                $dchk->close();
                break;
            }
        }

        $tech_id = 0;
        if (!empty($sub['technology_id'])) {
            $candidateTechId = (int)$sub['technology_id'];
            $tDeptStmt = $this->conn->prepare("
                SELECT t.id, t.dept_id
                FROM technologies t
                JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL
                WHERE t.id = ? AND d.institution_id = ?
            ");
            $tDeptStmt->bind_param("ii", $candidateTechId, $this->institutionId);
            $tDeptStmt->execute();
            $tDeptRow = $tDeptStmt->get_result()->fetch_assoc();
            $tDeptStmt->close();
            if ($tDeptRow) {
                $tech_id = (int)$tDeptRow['id'];
                $dept_id = (int)$tDeptRow['dept_id'];
            }
        }

        $tname = '';
        $matched_key = '';

        if ($tech_id <= 0) {
            foreach ($data as $k => $v) {
            if (strpos($k, 'tech') !== false || strpos($k, 'course') !== false ||
                strpos($k, 'program') !== false || strpos($k, 'interest') !== false ||
                strpos($k, 'select') !== false || strpos($k, 'major') !== false) {
                $tname = trim($v);
                $matched_key = $k;
                break;
            }
        }

        if (!empty($tname)) {
            $all_techs_res = $this->conn->query("SELECT t.id, t.name, t.dept_id FROM technologies t JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE d.institution_id = {$this->institutionId}");
            $best_match_id = 0;
            $best_match_dept = 0;
            $best_score = 0;
            if ($all_techs_res) {
                while ($at = $all_techs_res->fetch_assoc()) {
                    if (strtolower($at['name']) === strtolower($tname)) {
                        $best_match_id = $at['id'];
                        $best_match_dept = $at['dept_id'];
                        $best_score = 100;
                        break;
                    }
                    if (stripos($at['name'], $tname) !== false || stripos($tname, $at['name']) !== false) {
                        if (90 > $best_score) {
                            $best_score = 90;
                            $best_match_id = $at['id'];
                            $best_match_dept = $at['dept_id'];
                        }
                        continue;
                    }
                    similar_text(strtolower($tname), strtolower($at['name']), $pct);
                    if ($pct >= 50 && $pct > $best_score) {
                        $best_score = $pct;
                        $best_match_id = $at['id'];
                        $best_match_dept = $at['dept_id'];
                    }
                }
            }
            if ($best_match_id > 0) {
                $tech_id = $best_match_id;
                $dept_id = $best_match_dept;
            }
        }
        }

        if ($dept_id == 0) {
            $dept_count_stmt = $this->conn->prepare("SELECT id FROM departments WHERE archived_at IS NULL AND institution_id = ? LIMIT 2");
            if ($dept_count_stmt) {
                $dept_count_stmt->bind_param("i", $this->institutionId);
                $dept_count_stmt->execute();
                $dept_count_res = $dept_count_stmt->get_result();
                $dept_rows = $dept_count_res ? $dept_count_res->fetch_all(MYSQLI_ASSOC) : [];
                if (count($dept_rows) === 1) {
                    $dept_id = (int)$dept_rows[0]['id'];
                }
                $dept_count_stmt->close();
            }
        }

        // Dropdown options
        $sessions = [];
        $s_stmt = $this->conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        if ($s_stmt) {
            $s_stmt->bind_param("i", $this->institutionId);
            $s_stmt->execute();
            $res = $s_stmt->get_result();
            while ($r = $res->fetch_assoc()) $sessions[] = $r;
            $s_stmt->close();
        }

        $depts = [];
        $d_stmt = $this->conn->prepare("SELECT id, name FROM departments WHERE archived_at IS NULL AND institution_id = ? ORDER BY name");
        if ($d_stmt) {
            $d_stmt->bind_param("i", $this->institutionId);
            $d_stmt->execute();
            $res = $d_stmt->get_result();
            while ($r = $res->fetch_assoc()) $depts[] = $r;
            $d_stmt->close();
        }

        $techs = [];
        $t_stmt = $this->conn->prepare("SELECT t.id, t.name, t.dept_id FROM technologies t JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE d.institution_id = ? ORDER BY t.name");
        if ($t_stmt) {
            $t_stmt->bind_param("i", $this->institutionId);
            $t_stmt->execute();
            $res = $t_stmt->get_result();
            while ($r = $res->fetch_assoc()) $techs[] = $r;
            $t_stmt->close();
        }

        $classChoices = (new AcademicClassService($this->conn, $this->institutionId))->getClassChoicesWithLegacy($activeSessionId, true);
        $classes = array_column($classChoices, 'class_name');

        // Suggested Roll No: Year + Count
        $year = date('Y');
        $roll_q = $this->conn->prepare("SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND roll_no LIKE ?");
        $year_like = $year . '%';
        $roll_q->bind_param("is", $this->institutionId, $year_like);
        $roll_q->execute();
        $count = $roll_q->get_result()->fetch_assoc()['total'] + 1;
        $suggested_roll = $year . str_pad($count, 3, '0', STR_PAD_LEFT);
        $roll_q->close();

        return [
            'success'           => true,
            'submission'        => $sub,
            'data'              => $data,
            'applicant_identity'=> $identity,
            'tech_id'           => $tech_id,
            'dept_id'           => $dept_id,
            'sessions'          => $sessions,
            'depts'             => $depts,
            'techs'             => $techs,
            'classes'           => $classes,
            'class_choices'     => $classChoices,
            'suggested_roll'    => $suggested_roll,
            'active_session_id' => $activeSessionId ?: ($this->activeSessionId ?? 0),
            'tech_matched_key'  => $matched_key,
            'dept_matched_key'  => $dept_matched_key,
            'concession_options'=> ['None', 'Half', 'Quarter', 'Full', 'Exempted'],
            'default_concession'=> 'None'
        ];
    }

    /**
     * Complete enrollment: Create student, create user, approve submission, and send credentials
     */
    public function completeEnrollment(array $data, string $userEmail, array $institution): array {
        $sub_id         = intval($data['submission_id'] ?? 0);
        $roll_no        = sanitizeRollNumber($data['roll_no'] ?? '');
        $old_roll_no    = sanitizeRollNumber($data['old_roll_no'] ?? '');
        $admission_type = strtolower(trim((string)($data['admission_type'] ?? 'regular')));
        if (!preg_match('/^[a-z0-9_-]{1,50}$/', $admission_type)) {
            $admission_type = 'regular';
        }
        $shift = trim($data['shift'] ?? '');
        if (!in_array($shift, AcademicShiftService::names($this->conn, $this->institutionId), true)) return ['status' => 'error', 'message' => 'Select an active shift.'];
        $name           = sanitizeStudentName($data['full_name'] ?? '');
        $email          = trim($data['email'] ?? '');
        $phone          = trim($data['phone'] ?? '');
        $parent_phone   = trim($data['parent_phone'] ?? '');
        $dept_id        = intval($data['department_id'] ?? 0);
        $tech_id        = intval($data['technology_id'] ?? 0);
        $sess_id        = intval($data['session_id'] ?? 0);
        $class_name     = trim($data['class_name'] ?? 'N/A');
        $classService = new AcademicClassService($this->conn, $this->institutionId);
        $classResolution = $classService->resolveForWrite($class_name);
        if (!$classResolution['valid']) {
            return ['success' => false, 'message' => $classResolution['message']];
        }
        $class_name = $classResolution['class_name'];
        $sectionResolution = $classService->resolveSectionForWrite($class_name, (string)($data['section'] ?? ''));
        if (!$sectionResolution['valid']) {
            return ['success' => false, 'message' => $sectionResolution['message'], 'available_sections' => $sectionResolution['available_sections']];
        }
        $section = $sectionResolution['section'];
        $gender         = in_array($data['gender'] ?? '', ['male', 'female', 'other']) ? $data['gender'] : 'male';
        $dob            = !empty($data['dob']) ? $data['dob'] : date('Y-m-d');
        $father_name    = trim($data['father_name'] ?? '');
        $address        = trim($data['address'] ?? '');
        $cnic           = trim($data['cnic'] ?? '');
        $student_image  = $data['student_image'] ?? 'placeholder.png';

        $validConcessions = ['None', 'Half', 'Quarter', 'Full', 'Exempted'];
        $concession_type = trim((string)($data['concession_type'] ?? 'None'));
        if ($concession_type === 'Re - Adm') {
            $concession_type = 'Re-Adm';
        }
        if (!in_array($concession_type, $validConcessions, true)) {
            $concession_type = 'None';
        }

        if (empty($name)) {
            return ['success' => false, 'message' => 'Full name is required.'];
        }

        if (!empty($roll_no) && rollNumberExists($this->conn, $this->institutionId, $roll_no)) {
            $safe_roll = htmlspecialchars($roll_no, ENT_QUOTES, 'UTF-8');
            return ['success' => false, 'message' => "Roll Number $safe_roll is already taken."];
        }

        $this->conn->begin_transaction();
        try {
            $check = $this->conn->prepare("
                SELECT s.id, s.status, s.student_id
                FROM reg_submissions s
                JOIN academic_sessions sess ON s.session_id = sess.id
                WHERE s.id = ? AND sess.institution_id = ?
                FOR UPDATE
            ");
            $check->bind_param("ii", $sub_id, $this->institutionId);
            $check->execute();
            $lockedSubmission = $check->get_result()->fetch_assoc();
            if (!$lockedSubmission) {
                $check->close();
                throw new Exception('Application not found or access denied.');
            }
            $check->close();
            if (!empty($lockedSubmission['student_id']) || $lockedSubmission['status'] === 'enrolled') {
                throw new Exception('This application has already been enrolled.');
            }
            if ($lockedSubmission['status'] !== 'approved') {
                throw new Exception('Approve this application before enrollment.');
            }

            if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid email format provided.");
            }
            if (!empty($phone) && !preg_match('/^[0-9+ ]{7,20}$/', $phone)) {
                throw new Exception("Invalid phone number format.");
            }

            $scopeCheck = $this->conn->prepare("
                SELECT 1
                FROM academic_sessions sess
                JOIN departments d ON d.id = ? AND d.institution_id = sess.institution_id
                JOIN technologies t ON t.id = ? AND t.dept_id = d.id
                WHERE sess.id = ? AND sess.institution_id = ? AND sess.is_active = 1
                LIMIT 1
                FOR UPDATE
            ");
            $scopeCheck->bind_param('iiii', $dept_id, $tech_id, $sess_id, $this->institutionId);
            $scopeCheck->execute();
            $scopeValid = $scopeCheck->get_result()->num_rows === 1;
            $scopeCheck->close();
            if (!$scopeValid) {
                throw new Exception('The selected active session, department, or program is invalid.');
            }

            // Seat capacity verification
            require_once __DIR__ . '/ProgramCapacityService.php';
            $capSvc = new ProgramCapacityService($this->conn, $this->institutionId, $sess_id);
            $overrideQuota = !empty($data['override_quota']);
            $overrideReason = trim((string)($data['override_quota_reason'] ?? ($data['reason'] ?? '')));
            $capSvc->assertAndLockSeat(
                $tech_id,
                $sess_id,
                $sub_id,
                $overrideQuota,
                $overrideReason,
                $userEmail,
                null,
                $class_name
            );

            require_once(__DIR__ . '/RollNumberService.php');
            $rollService = new RollNumberService($this->conn, $this->institutionId);
            $rollConfig = $rollService->getDefaultConfiguration();
            if (!empty($roll_no) && $rollConfig && empty($rollConfig['allow_manual_override'])) {
                throw new Exception('Manual roll number override is disabled for this institution.');
            }

            if (empty($roll_no)) {
                $genResult = $rollService->generateRollNumber([
                    'session_id'     => $sess_id,
                    'department_id'  => $dept_id,
                    'technology_id'  => $tech_id,
                    'class_name'     => $class_name,
                    'section'        => $section,
                    'admission_type' => $admission_type,
                    'shift'          => $shift
                ], null, true);
                if (empty($genResult['success'])) {
                    throw new Exception($genResult['message'] ?? 'Failed to generate roll number.');
                }
                $roll_no = $genResult['roll_no'];
                if (empty($old_roll_no)) {
                    $old_roll_no = $genResult['old_roll_no'] ?? '';
                }
            }

            if (empty($roll_no)) {
                throw new Exception('Roll number is required.');
            }
            if (rollNumberExists($this->conn, $this->institutionId, $roll_no)) {
                $safe_roll = htmlspecialchars($roll_no, ENT_QUOTES, 'UTF-8');
                throw new Exception("Roll Number $safe_roll is already taken.");
            }

            require_once(__DIR__ . '/StudentCredentialService.php');
            $credSvc = new StudentCredentialService($this->conn, $this->institutionId);
            $credSettings = $credSvc->getSettings();
            $username = $credSvc->generateUsername($roll_no, $name, $credSettings, [
                'session_id' => $sess_id,
                'technology_id' => $tech_id,
                'class_name' => $class_name,
                'section' => $section,
            ]);
            $defaultPassword = $credSvc->generateDefaultPassword(['roll_no' => $roll_no, 'dob' => $dob, 'name' => $name], $credSettings);
            $hashed_pass = password_hash($defaultPassword, PASSWORD_DEFAULT);
            $user_email = $email !== '' ? $email : null;
            $forceChange = !empty($credSettings['force_password_change']) ? 1 : 0;

            // 1. Create User
            $u_stmt = $this->conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, force_password_change, last_password_change) VALUES (?, ?, ?, ?, ?, 'student', 1, ?, CURRENT_TIMESTAMP)");
            if (!$u_stmt) {
                throw new Exception('Unable to prepare the student user record.');
            }
            $u_stmt->bind_param("issssi", $this->institutionId, $name, $user_email, $username, $hashed_pass, $forceChange);
            if (!$u_stmt->execute()) {
                throw new Exception('Unable to create the student user record.');
            }
            $user_id = $this->conn->insert_id;
            $u_stmt->close();

            // 2. Create Student
            $s_stmt = $this->conn->prepare("INSERT INTO students (institution_id, session_id, department_id, technology_id, roll_no, old_roll_no, name, father_name, gender, dob, address, cnic, email, phone, parent_phone, class_name, section, username, student_image, admission_type, shift)
                                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$s_stmt) {
                throw new Exception('Unable to prepare the student enrollment record: ' . $this->conn->error);
            }
            $s_stmt->bind_param("iiiisssssssssssssssss", $this->institutionId, $sess_id, $dept_id, $tech_id, $roll_no, $old_roll_no, $name, $father_name, $gender, $dob, $address, $cnic, $email, $phone, $parent_phone, $class_name, $section, $username, $student_image, $admission_type, $shift);
            if (!$s_stmt->execute()) {
                throw new Exception('Unable to create the student enrollment record: ' . $s_stmt->error);
            }
            $student_id = (int)$this->conn->insert_id;
            $s_stmt->close();

            // 3. Link the student, save program, and close the admission lifecycle.
            $appr_stmt = $this->conn->prepare("
                UPDATE reg_submissions s
                JOIN academic_sessions sess ON s.session_id = sess.id
                SET s.status = 'enrolled', s.student_id = ?, s.technology_id = ?, s.enrolled_at = CURRENT_TIMESTAMP
                WHERE s.id = ? AND sess.institution_id = ? AND s.status = 'approved' AND s.student_id IS NULL
            ");
            if (!$appr_stmt) {
                throw new Exception('Unable to prepare the application approval update.');
            }
            $appr_stmt->bind_param("iiii", $student_id, $tech_id, $sub_id, $this->institutionId);
            if (!$appr_stmt->execute() || $appr_stmt->affected_rows !== 1) {
                throw new Exception('Unable to finalize the application enrollment.');
            }
            $appr_stmt->close();

            // 4. Create normalized student_admissions lifecycle row if lifecycle schema is available
            require_once(__DIR__ . '/LifecycleFeature.php');
            if (LifecycleFeature::isAvailable($this->conn)) {
                $academic_class_id = null;
                $acStmt = $this->conn->prepare("SELECT id FROM academic_classes WHERE institution_id = ? AND class_name = ? LIMIT 1");
                if ($acStmt) {
                    $acStmt->bind_param("is", $this->institutionId, $class_name);
                    $acStmt->execute();
                    $acRes = $acStmt->get_result()->fetch_assoc();
                    if ($acRes) {
                        $academic_class_id = (int)$acRes['id'];
                    }
                    $acStmt->close();
                }

                $enrollDate = date('Y-m-d');
                $admKey = 'registration:' . $sub_id;
                $admRemarks = "Enrolled via Online Registration #{$sub_id}";
                $saStmt = $this->conn->prepare("
                    INSERT INTO student_admissions (
                        institution_id, student_id, roll_number, admission_form_no,
                        academic_session_id, department_id, technology_id, academic_class_id,
                        class_name, section, admission_type, shift, status,
                        admission_date, concession_type, legacy_source, legacy_import_key,
                        remarks, created_by_user_id
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, 'online_admissions', ?, ?, ?)
                ");
                if (!$saStmt) {
                    throw new Exception('Unable to prepare the student admission lifecycle record: ' . $this->conn->error);
                }
                $saFormNo = (string)$sub_id;
                $saStmt->bind_param(
                    "iissiiiissssssssi",
                    $this->institutionId,
                    $student_id,
                    $roll_no,
                    $saFormNo,
                    $sess_id,
                    $dept_id,
                    $tech_id,
                    $academic_class_id,
                    $class_name,
                    $section,
                    $admission_type,
                    $shift,
                    $enrollDate,
                    $concession_type,
                    $admKey,
                    $admRemarks,
                    $user_id
                );
                if (!$saStmt->execute()) {
                    throw new Exception('Unable to create the student admission lifecycle record: ' . $saStmt->error);
                }
                $newAdmissionId = (int)$this->conn->insert_id;
                $saStmt->close();

                // Log status history
                $shStmt = $this->conn->prepare("
                    INSERT INTO student_admission_status_history (
                        institution_id, student_id, admission_id, action_type,
                        status_before, status_after, effective_date, reason, remarks,
                        new_roll_number, new_session_id, new_department_id, new_technology_id,
                        new_shift, new_admission_type, legacy_source, changed_by_user_id
                    ) VALUES (?, ?, ?, 'enroll', 'new', 'active', ?, 'Initial Online Enrollment', ?, ?, ?, ?, ?, ?, ?, 'online_admissions', ?)
                ");
                if ($shStmt) {
                    $histRemarks = "Concession: {$concession_type} | Online Registration #{$sub_id}";
                    $shStmt->bind_param(
                        "iiisssiiissi",
                        $this->institutionId,
                        $student_id,
                        $newAdmissionId,
                        $enrollDate,
                        $histRemarks,
                        $roll_no,
                        $sess_id,
                        $dept_id,
                        $tech_id,
                        $shift,
                        $admission_type,
                        $user_id
                    );
                    $shStmt->execute();
                    $shStmt->close();
                }
            }

            $this->recordActivity($sub_id, 'enrolled', "Student record created with roll number: $roll_no.", $userEmail);
            $emailDelivery = ['status' => 'skipped', 'accepted' => false, 'message' => 'No applicant email address.'];
            if (!empty($email)) {
                $emailDelivery = EmailService::stageSecureIntentResult(
                    $this->institutionId,
                    $email,
                    'admission_approved',
                    $user_id
                );
                if (($emailDelivery['status'] ?? '') === 'failed') {
                    throw new RuntimeException('Admission approval email could not be staged for delivery.');
                }
            }
            $this->conn->commit();
            try {
                $emailDelivery = EmailService::dispatchStagedResult($this->institutionId, $emailDelivery);
            } catch (Throwable $e) {
                error_log('Admission approval intent dispatch failed after commit: ' . $e->getMessage());
            }

            logAdminAction($this->conn, $this->institutionId, $userEmail, "ADMISSION_ENROLL_COMPLETE", "Completed enrollment for applicant: $name (Roll: $roll_no) (Username: $username)");

            return [
                'success'    => true,
                'student_id' => $student_id,
                'user_id'    => $user_id,
                'username'   => $username,
                'email_sent' => in_array(($emailDelivery['status'] ?? ''), ['provider_accepted', 'delivered'], true),
                'email_delivery' => $emailDelivery,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => "Enrollment Error: " . $e->getMessage()];
        }
    }

    private function submissionBelongsToInstitution(int $submissionId, bool $activeOnly = false): bool {
        $activeSql = $activeOnly ? ' AND s.archived_at IS NULL' : '';
        $stmt = $this->conn->prepare("
            SELECT s.id
            FROM reg_submissions s
            JOIN academic_sessions sess ON s.session_id = sess.id
            WHERE s.id = ? AND sess.institution_id = ?
            $activeSql
            LIMIT 1
        ");
        if (!$stmt) return false;
        $stmt->bind_param("ii", $submissionId, $this->institutionId);
        $stmt->execute();
        $found = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $found;
    }

    private function loadApplicantIdentity(int $submissionId): array
    {
        $values = [];
        $stmt = $this->conn->prepare("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ?");
        if ($stmt) {
            $stmt->bind_param('i', $submissionId);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $values[$row['field_name']] = $row['field_value'];
            }
            $stmt->close();
        }

        $fields = [];
        $stmt = $this->conn->prepare("SELECT f.field_name, f.field_type FROM reg_form_fields f JOIN reg_form_steps s ON s.id = f.step_id WHERE s.inst_id = ?");
        if ($stmt) {
            $stmt->bind_param('i', $this->institutionId);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $fields[$row['field_name']] = $row;
            }
            $stmt->close();
        }

        return AdmissionApplicantIdentity::resolve($values, $fields);
    }

    private function recordActivity(int $submissionId, string $type, string $message, string $actorEmail): bool {
        $stmt = $this->conn->prepare("INSERT INTO admission_activity (institution_id, submission_id, event_type, message, actor_email) VALUES (?, ?, ?, ?, ?)");
        if (!$stmt) return false;
        $stmt->bind_param('iisss', $this->institutionId, $submissionId, $type, $message, $actorEmail);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    private function findDuplicateMatches(int $submissionId, array $data): array {
        $identity = ['email' => '', 'phone' => '', 'cnic' => ''];
        foreach ($data as $field) {
            $name = strtolower(trim((string)($field['field_name'] ?? '')));
            $value = trim((string)($field['field_value'] ?? ''));
            if ($value === '') continue;
            if ($identity['email'] === '' && str_contains($name, 'email') && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $identity['email'] = strtolower($value);
            } elseif ($identity['phone'] === '' && (str_contains($name, 'phone') || str_contains($name, 'mobile') || str_contains($name, 'contact'))) {
                $identity['phone'] = preg_replace('/\D+/', '', $value);
            } elseif ($identity['cnic'] === '' && (str_contains($name, 'cnic') || str_contains($name, 'identity'))) {
                $identity['cnic'] = preg_replace('/\D+/', '', $value);
            }
        }
        if ($identity['email'] === '' && $identity['phone'] === '' && $identity['cnic'] === '') return [];

        $matches = [];
        $normalizeSql = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(%s, ' ', ''), '-', ''), '(', ''), ')', ''), '+', '')";
        $studentSql = "SELECT id, name, roll_no, email, phone, cnic FROM students WHERE institution_id = ? AND (
            (? <> '' AND LOWER(TRIM(email)) = ?) OR
            (? <> '' AND " . sprintf($normalizeSql, 'phone') . " = ?) OR
            (? <> '' AND " . sprintf($normalizeSql, 'cnic') . " = ?)
        ) LIMIT 25";
        $stmt = $this->conn->prepare($studentSql);
        $stmt->bind_param('issssss', $this->institutionId, $identity['email'], $identity['email'], $identity['phone'], $identity['phone'], $identity['cnic'], $identity['cnic']);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $fields = [];
            if ($identity['email'] !== '' && strtolower(trim((string)$row['email'])) === $identity['email']) $fields[] = 'email';
            if ($identity['phone'] !== '' && preg_replace('/\D+/', '', (string)$row['phone']) === $identity['phone']) $fields[] = 'phone';
            if ($identity['cnic'] !== '' && preg_replace('/\D+/', '', (string)$row['cnic']) === $identity['cnic']) $fields[] = 'CNIC';
            $matches[] = ['source' => 'student', 'id' => (int)$row['id'], 'label' => $row['name'], 'reference' => $row['roll_no'], 'status' => 'enrolled', 'fields' => $fields];
        }
        $stmt->close();

        $applicationSql = "SELECT s.id, s.reference_id, s.status, rd.field_name, rd.field_value,
            COALESCE((SELECT n.field_value FROM reg_submission_data n WHERE n.submission_id = s.id AND LOWER(n.field_name) IN ('full_name','name') ORDER BY n.id LIMIT 1), 'Unknown Applicant') applicant_name
            FROM reg_submissions s
            JOIN academic_sessions sess ON sess.id = s.session_id
            JOIN reg_submission_data rd ON rd.submission_id = s.id
            WHERE s.id <> ? AND sess.institution_id = ? AND (
                (? <> '' AND LOWER(rd.field_name) LIKE '%email%' AND LOWER(TRIM(rd.field_value)) = ?) OR
                (? <> '' AND (LOWER(rd.field_name) LIKE '%phone%' OR LOWER(rd.field_name) LIKE '%mobile%' OR LOWER(rd.field_name) LIKE '%contact%') AND " . sprintf($normalizeSql, 'rd.field_value') . " = ?) OR
                (? <> '' AND (LOWER(rd.field_name) LIKE '%cnic%' OR LOWER(rd.field_name) LIKE '%identity%') AND " . sprintf($normalizeSql, 'rd.field_value') . " = ?)
            ) LIMIT 100";
        $stmt = $this->conn->prepare($applicationSql);
        $stmt->bind_param('iissssss', $submissionId, $this->institutionId, $identity['email'], $identity['email'], $identity['phone'], $identity['phone'], $identity['cnic'], $identity['cnic']);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $id = (int)$row['id'];
            if (!isset($matches['application-' . $id])) {
                $matches['application-' . $id] = ['source' => 'application', 'id' => $id, 'label' => $row['applicant_name'], 'reference' => $row['reference_id'], 'status' => $row['status'], 'fields' => []];
            }
            $fieldName = strtolower($row['field_name']);
            $matchField = str_contains($fieldName, 'email') ? 'email' : ((str_contains($fieldName, 'cnic') || str_contains($fieldName, 'identity')) ? 'CNIC' : 'phone');
            if (!in_array($matchField, $matches['application-' . $id]['fields'], true)) $matches['application-' . $id]['fields'][] = $matchField;
        }
        $stmt->close();

        return array_values($matches);
    }

    /**
     * Export all uploaded attachments for a registration submission as a ZIP package
     */
    public function exportAttachments(int $submissionId): array {
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'code' => 500, 'message' => 'ZipArchive extension is not enabled on this server.'];
        }

        // Fetch submission details and verify institution ownership
        $refStmt = $this->conn->prepare("
            SELECT s.id, s.reference_id, s.payment_proof, sess.institution_id
            FROM reg_submissions s
            JOIN academic_sessions sess ON s.session_id = sess.id
            WHERE s.id = ? AND sess.institution_id = ?
        ");
        if (!$refStmt) {
            return ['success' => false, 'code' => 500, 'message' => 'Database query preparation failed.'];
        }

        $refStmt->bind_param("ii", $submissionId, $this->institutionId);
        $refStmt->execute();
        $refResult = $refStmt->get_result();

        if ($refResult->num_rows === 0) {
            $refStmt->close();
            return ['success' => false, 'code' => 404, 'message' => 'Application record not found or access denied.'];
        }
        $subData = $refResult->fetch_assoc();
        $refId = $subData['reference_id'] ?: ('SUB_' . $submissionId);
        $refStmt->close();

        $filename = "Attachments_" . preg_replace('/[^\w.-]/', '_', $refId) . "_" . date('Y-m-d') . ".zip";
        $filepath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('sa_zip_') . ".zip";

        $zip = new ZipArchive();
        if ($zip->open($filepath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
            return ['success' => false, 'code' => 500, 'message' => 'Failed to create temporary ZIP storage on server.'];
        }

        $uploadDirs = [
            dirname(__DIR__) . "/uploads/registration/payment_proofs/",
            dirname(__DIR__) . "/uploads/registration/legacy/",
            dirname(__DIR__) . "/registration-portal/uploads/",
            dirname(__DIR__) . "/storage/registration_uploads/",
            dirname(__DIR__) . "/uploads/",
            dirname(__DIR__) . "/uploads/submissions/",
            dirname(__DIR__) . "/uploads/students/",
        ];

        $filesAdded = 0;
        $addedFileNames = [];

        // 1. Fetch submission data fields
        $stmt = $this->conn->prepare("
            SELECT d.field_name, d.field_value
            FROM reg_submission_data d
            WHERE d.submission_id = ?
        ");
        if ($stmt) {
            $stmt->bind_param("i", $submissionId);
            $stmt->execute();
            $res = $stmt->get_result();

            while ($row = $res->fetch_assoc()) {
                $fieldValue = $row['field_value'];
                if (empty($fieldValue)) continue;

                $sourcePath = $this->resolveRegistrationAttachmentPath($fieldValue, $uploadDirs);
                if ($sourcePath) {
                    $entryName = basename($sourcePath);
                    if (!isset($addedFileNames[$entryName])) {
                        $zip->addFile($sourcePath, $refId . "/" . $entryName);
                        $addedFileNames[$entryName] = true;
                        $filesAdded++;
                    }
                }
            }
            $stmt->close();
        }

        // 2. Include payment proof if present
        if (!empty($subData['payment_proof'])) {
            $sourcePath = $this->resolveRegistrationAttachmentPath($subData['payment_proof'], $uploadDirs);
            if ($sourcePath) {
                $entryName = basename($sourcePath);
                if (!isset($addedFileNames[$entryName])) {
                    $zip->addFile($sourcePath, $refId . "/payment_proof_" . $entryName);
                    $addedFileNames[$entryName] = true;
                    $filesAdded++;
                }
            }
        }

        $zip->close();
        $tempDir = sys_get_temp_dir();

        if ($filesAdded === 0) {
            if (file_exists($filepath) && strpos(realpath($filepath) ?: '', realpath($tempDir)) === 0) {
                @unlink($filepath);
            }
            return ['success' => false, 'code' => 404, 'message' => "No uploaded attachments found for application {$refId}."];
        }

        if (!file_exists($filepath)) {
            return ['success' => false, 'code' => 500, 'message' => 'Failed to locate generated ZIP file.'];
        }

        return [
            'success'  => true,
            'filepath' => $filepath,
            'filename' => $filename,
            'files_added' => $filesAdded
        ];
    }

    /**
     * Resolve safe attachment path ensuring non-traversal within upload roots
     */
    public function resolveRegistrationAttachmentPath($filename, array $uploadDirs): ?string {
        if (empty($filename) || !is_string($filename)) return null;
        $safeName = basename(trim($filename));
        if (empty($safeName) || in_array($safeName, ['.', '..', 'placeholder.png', 'student_default.png', 'default_staff.png'])) {
            return null;
        }
        foreach ($uploadDirs as $dir) {
            $fullPath = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $safeName;
            if (is_file($fullPath)) {
                $realBase = realpath($dir);
                $realPath = realpath($fullPath);
                if ($realBase && $realPath && strpos($realPath, $realBase) === 0) {
                    return $realPath;
                }
            }
        }
        return null;
    }
}
